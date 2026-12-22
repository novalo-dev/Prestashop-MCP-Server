<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to obtain
 * it through the world-wide-web, please send an email to
 * contact@novalo.fr so we can send you a copy immediately.
 *
 * @author    Novalo <contact@novalo.fr>
 * @copyright 2026 Novalo
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License v3.0 (AFL-3.0)
 */
declare(strict_types=1);

/*
 * SomcpHistory - what every call of a tool leaves behind, and the way back.
 *
 * Two things rest on one mechanism. PrestaShop tells a module about every
 * object it adds, updates or deletes; while a tool runs, those are noted with
 * the values they replace. From there:
 *
 * - the journal of calls: one line per call of a tool, whoever asked;
 * - the history: the values a call replaced, kept for a while, so that the
 *   call can be undone.
 *
 * It sees a change two ways. What goes through PrestaShop's objects is told
 * by their hooks. What is written beside them - a tool, the core or another
 * module sending its own statement - is read row by row by SomcpRows, from the
 * connection SomcpWatchedDb puts in place for the call. A statement neither
 * can read is kept as seen, and the call it belongs to is not undone: the
 * history says so rather than pretend.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpHistory
{
    /** @var int How long a call and the values it replaced are kept. */
    public const KEEP_DAYS = 30;

    /**
     * @var int The changes kept for one call. What a call writes past them is
     *          not kept, and the call says so on a line of its own
     *          (SomcpRows::BEYOND): an undo takes back what was kept and
     *          leaves that line.
     */
    public const MAX_KEPT = 1000;

    /** @var string[] The hooks the watching rests on. */
    public const HOOKS = [
        'actionObjectAddAfter',
        'actionObjectUpdateBefore',
        'actionObjectDeleteBefore',
    ];

    public const OUTCOME_DONE = 'done';
    public const OUTCOME_ERROR = 'error';
    public const OUTCOME_INPUT = 'input';

    /** How the answer of a tool says that it changed the shop. */
    private const SAYS_CHANGED = '/"(changed|created|deleted|removed|added|generated|written)": true/';

    /** What a trace says of itself in the history. */
    public const STAYS = 'the record of something that happened (an e-mail sent, a line of the log): an undo leaves it';

    public const ADDED = 'add';
    public const UPDATED = 'update';
    public const DELETED = 'delete';

    /** @var string Raised by setReady(): what a shop updated in place still lacks is added once. */
    private const READY = 'SOMCP_HISTORY_READY';
    private const READY_VALUE = '4';
    private const PURGED_AT = 'SOMCP_HISTORY_PURGED_AT';

    /** The classes of other modules the history holds objects of, with the file each is declared in. */
    private const MODULE_CLASSES = 'SOMCP_HISTORY_CLASSES';

    /**
     * @var string[] Objects that are the record of something that happened,
     *               not a state of the shop: an e-mail that left, a line of
     *               the log, a visit. Taking the line away would not take the
     *               e-mail back, so an undo leaves them where they are, says
     *               so, and is never stopped by them. Whole class names.
     */
    private const TRACES = ['Mail', 'PrestaShopLogger', 'Connection', 'ConnectionsSource', 'Guest', 'Referrer'];

    /**
     * @var string[] Objects a deletion of which is put back through the
     *               object itself: one row and its texts, which PrestaShop
     *               writes again as it wrote them. Any other is put back row
     *               by row, from the rows the call removed (ownRows()).
     */
    private const RESTORED = ['Manufacturer', 'Supplier', 'CMS', 'Address', 'Tag', 'Alias', 'Contact', 'Tax'];

    /**
     * @var string[] Objects whose values go back straight to their row: saving
     *               one does more than save it. PrestaShop 8.0 copies a tax
     *               rules group that orders use each time it is saved.
     */
    private const STRAIGHT = ['TaxRulesGroup'];

    /** @var string[] Fields never kept, whatever the object: read as a part of the name. */
    private const SECRET = ['passw', 'secure_key', 'token', 'secret', 'hash', 'api_key'];

    /**
     * @var string[] Fields PrestaShop works out by itself when an object is
     *               saved (the place of a category in its tree, the date of
     *               the save): never a change of their own, never put back by hand
     */
    public const DERIVED = ['date_upd', 'indexed', 'nleft', 'nright', 'level_depth'];

    /** @var array<string, mixed>|null the call being watched */
    private static $open;

    /** @var string[] the tools that said they changed the shop while the history saw nothing, in this request */
    private static $blind = [];

    /**
     * The tools whose call, in this request, said it changed the shop and
     * left nothing in the history.
     *
     * @return string[]
     */
    public static function blind(): array
    {
        return self::$blind;
    }

    /**
     * Starts watching a call.
     *
     * @param array<string, mixed> $context
     */
    public static function open(SomcpTool $tool, array $context, bool $writes): void
    {
        if (self::$open !== null) {
            // A tool run from inside another belongs to the call that is open.
            ++self::$open['depth'];

            return;
        }
        // The log's daily purge leaves a setting of its own when it runs:
        // done before the watching starts, it is not taken for a change of
        // the first call of the day.
        SomcpLogger::purgeIfDue();

        self::$open = [
            'depth' => 0,
            'tool' => $tool->getName(),
            'writes' => $writes,
            'id_shop' => (int) ($context['id_shop'] ?? Somcp::currentShopId()),
            'id_employee' => (int) ($context['id_employee'] ?? 0),
            'id_client' => (int) ($context['id_client'] ?? 0),
            'started' => microtime(true),
            'changes' => [],
            'classes' => [],
            'undoes' => 0,
            'undid' => [],
        ];
        if (!$writes) {
            return;
        }
        if (!SomcpConfig::isOn(SomcpConfig::HISTORY_ENABLED, (int) self::$open['id_shop'])) {
            // The merchant keeps no history: nothing is read and nothing is
            // written for this call.
            self::$open = null;

            return;
        }

        try {
            self::setReady();
            // From here every statement that writes is read with its rows,
            // and every file is read before it is written or removed.
            SomcpWatchedDb::install();
            SomcpFiles::reset();
            SomcpWatchedFiles::install();
            self::watchDoctrine();
        } catch (Throwable $e) {
            // A journal that cannot be prepared must not stop the tool.
        }
    }

    /**
     * Ends the watching: writes the line of the journal and what the call
     * replaced.
     *
     * @param array<string, mixed> $result the tool's own answer
     *
     * @return array<string, mixed> the answer to give
     */
    public static function close(array $result): array
    {
        if (self::$open === null) {
            return $result;
        }
        if (self::$open['depth'] > 0) {
            --self::$open['depth'];

            return $result;
        }

        self::readAdded();
        $open = self::$open;
        $outcome = SomcpTool::isInputRequired($result)
            ? self::OUTCOME_INPUT
            : (!empty($result['isError']) ? self::OUTCOME_ERROR : self::OUTCOME_DONE);

        try {
            // The values after, read while the watching is still on: what a
            // later undo compares the shop with.
            foreach ($open['changes'] as $key => $change) {
                if (SomcpFiles::is($change['class'])) {
                    continue;
                }
                if (SomcpRows::is($change['class'])) {
                    // A row was read again right after its statement: one
                    // written back to what it was is no change of the call.
                    if (is_array($change['before']) && $change['before'] === ($change['after'] ?? null)) {
                        unset($open['changes'][$key]);
                    }
                } elseif ($change['action'] !== self::DELETED) {
                    $after = self::stateOf($change['class'], $change['id']);
                    if ($after !== null) {
                        $open['changes'][$key]['after'] = $after;
                    } elseif ($change['action'] === self::ADDED) {
                        // Added through the object, removed by a statement
                        // before the call ended: nothing is left of it.
                        unset($open['changes'][$key]);
                    } else {
                        // Changed, then removed by a statement the object
                        // was not told about: for the shop, a deletion.
                        $open['changes'][$key]['action'] = self::DELETED;
                    }
                }
            }
            $open['changes'] = SomcpRows::withoutObjects($open['changes']);
            if (!empty($open['beyond'])) {
                // One line that stands for all that was not kept: an undo
                // leaves it, and it says what is not put back.
                $open['changes'][SomcpRows::BEYOND] = [
                    'class' => SomcpRows::BEYOND,
                    'id' => 0,
                    'action' => self::UPDATED,
                    'before' => null,
                    'after' => null,
                ];
            }
        } catch (Throwable $e) {
        }
        // Local files go back to PHP whatever happened above.
        SomcpWatchedFiles::remove();
        self::$open = null;
        if ($open['writes']) {
            // A file written again with the bytes it held is no change, and
            // is not a change the history missed either.
            $wrote = SomcpFiles::touched();
            try {
                // The files the call touched that are no longer what they
                // were. Once the watching is over: their copies are written
                // to the history's own table, which is no change of the call.
                $open['changes'] += SomcpFiles::changes();
            } catch (Throwable $e) {
            }
            if ($open['changes'] === [] && !$wrote && $outcome === self::OUTCOME_DONE
                && preg_match(self::SAYS_CHANGED, SomcpTool::resultText($result)) === 1) {
                // The tool says it changed the shop and the history saw
                // nothing: a change no one could undo. The tests of a shop
                // read this list and fail on it.
                self::$blind[] = (string) $open['tool'];
            }
        }

        try {
            self::record($open, $outcome);
        } catch (Throwable $e) {
            // The tool did its work: a journal that fails must not turn its
            // answer into an error.
        }

        return $result;
    }

    /**
     * Writes the line of a call and the values it replaced.
     *
     * @param array<string, mixed> $open
     *
     * @return int the identifier of the call
     */
    private static function record(array $open, string $outcome): int
    {
        if (!$open['writes']) {
            // A reading leaves its line only, and only while the merchant
            // keeps the journal on: nothing to undo.
            if (!SomcpConfig::isOn(SomcpConfig::LOG_ENABLED)) {
                return 0;
            }
            $open['changes'] = [];
        }
        self::purgeIfDue();
        self::keepClasses((array) ($open['classes'] ?? []));

        $db = Db::getInstance();
        $db->insert('somcp_call', [
            'id_shop' => (int) $open['id_shop'],
            'id_employee' => (int) $open['id_employee'],
            'id_client' => (int) $open['id_client'],
            'tool' => pSQL(Tools::substr((string) $open['tool'], 0, 190)),
            'writes' => (int) $open['writes'],
            'outcome' => pSQL($outcome),
            'changes' => self::counted($open['changes']),
            'duration_ms' => (int) round((microtime(true) - (float) $open['started']) * 1000),
            'undoes' => (int) $open['undoes'],
        ]);
        $idCall = (int) $db->Insert_ID();
        if ($open['undid'] !== [] && $idCall > 0) {
            // The changes this call undid carry its number: undoing it puts
            // those back, and no other change of the call they belong to.
            $db->execute(
                'UPDATE `' . _DB_PREFIX_ . 'somcp_change` SET `undone_by` = ' . $idCall
                . ' WHERE `id_change` IN (' . implode(',', array_map('intval', $open['undid'])) . ')'
            );
        }

        foreach (array_values($open['changes']) as $change) {
            $db->insert('somcp_change', [
                'id_call' => $idCall,
                'id_shop' => (int) $open['id_shop'],
                'id_employee' => (int) $open['id_employee'],
                'object_class' => pSQL(Tools::substr($change['class'], 0, 190)),
                'id_object' => (int) $change['id'],
                'action' => pSQL($change['action']),
                'state_before' => $change['before'] === null ? null : pSQL((string) json_encode($change['before']), true),
                'state_after' => ($change['after'] ?? null) === null ? null : pSQL((string) json_encode($change['after']), true),
            ], true);
        }

        return $idCall;
    }

    /**
     * Whether a writing call is open: what SomcpWatchedDb asks before it
     * reads a statement.
     */
    public static function watching(): bool
    {
        return self::$open !== null && self::$open['writes'];
    }

    /**
     * Whether the open call already holds all the changes kept for one call.
     * Asked when one more is about to be kept: a yes is remembered, so the
     * call is not taken for one whose every change is there to put back.
     */
    private static function full(): bool
    {
        if (count(self::$open['changes']) < self::MAX_KEPT) {
            return false;
        }
        self::$open['beyond'] = true;

        return true;
    }

    /**
     * A statement that wrote and whose rows could not be read: kept as seen,
     * so that the call does not pass for one that can be undone whole.
     */
    public static function noteStatement(string $shape): void
    {
        if (self::$open === null || !self::$open['writes'] || $shape === '') {
            return;
        }
        $key = SomcpRows::STATEMENT . md5($shape);
        if (!isset(self::$open['changes'][$key]) && !self::full()) {
            self::$open['changes'][$key] = [
                'class' => SomcpRows::STATEMENT . Tools::substr($shape, 0, 170),
                'id' => 0,
                'action' => self::UPDATED,
                'before' => null,
                'after' => null,
            ];
        }
    }

    /**
     * A row a statement wrote, as it was before and as it is now.
     *
     * @param string $table with the prefix of the shop
     * @param array<string, mixed> $where the key of the row
     * @param array<string, mixed>|null $before null when the row did not exist
     * @param array<string, mixed>|null $after null when it no longer does
     */
    public static function noteRow(string $table, array $where, ?array $before, ?array $after): void
    {
        if (self::$open === null || !self::$open['writes'] || ($before === null && $after === null)) {
            return;
        }
        $name = strpos($table, _DB_PREFIX_) === 0 ? substr($table, strlen(_DB_PREFIX_)) : $table;
        $key = SomcpRows::ROW . $name . '#' . json_encode($where);
        $before = SomcpRows::kept($before);
        $after = SomcpRows::kept($after);
        if (isset(self::$open['changes'][$key])) {
            // Written twice by the same call: the values before the call
            // stay, the values after are the last ones.
            $first = self::$open['changes'][$key]['before'];
            if ($first === null && $after === null) {
                unset(self::$open['changes'][$key]);

                return;
            }
            self::$open['changes'][$key]['after'] = $after;
            self::$open['changes'][$key]['action'] = $first === null ? self::ADDED : ($after === null ? self::DELETED : self::UPDATED);

            return;
        }
        if (self::full()) {
            return;
        }
        self::$open['changes'][$key] = [
            'class' => SomcpRows::ROW . $name,
            'id' => 0,
            'action' => $before === null ? self::ADDED : ($after === null ? self::DELETED : self::UPDATED),
            'before' => $before,
            'after' => $after,
        ];
    }

    /**
     * An object was added while a tool runs.
     */
    public static function added(ObjectModel $object): void
    {
        if (self::$open === null || !self::$open['writes'] || (int) $object->id <= 0) {
            return;
        }
        self::noteClass($object);
        $class = get_class($object);
        $key = $class . '#' . (int) $object->id;
        if (!isset(self::$open['changes'][$key]) && !self::full()) {
            self::$open['changes'][$key] = ['class' => $class, 'id' => (int) $object->id, 'action' => self::ADDED, 'before' => null];
        }
    }

    /**
     * An object is about to be updated: its values are read before they go.
     */
    public static function updating(ObjectModel $object): void
    {
        if (self::$open === null || !self::$open['writes'] || (int) $object->id <= 0) {
            return;
        }
        self::noteClass($object);
        $class = get_class($object);
        $key = $class . '#' . (int) $object->id;
        // Only the first time: the values before the call, not between two
        // writes of the same call. An object the call added stays an addition.
        if (isset(self::$open['changes'][$key]) || self::full()) {
            return;
        }
        self::$open['changes'][$key] = [
            'class' => $class,
            'id' => (int) $object->id,
            'action' => self::UPDATED,
            'before' => self::stateOf($class, (int) $object->id),
        ];
    }

    /**
     * An object is about to be deleted: its values are read before they go.
     */
    public static function deleting(ObjectModel $object): void
    {
        if ($object instanceof Customer && (int) $object->id > 0) {
            // Whoever deletes a customer, what the history kept of them goes.
            self::forgetCustomer((int) $object->id, (string) $object->email);
        }
        if (self::$open === null || !self::$open['writes'] || (int) $object->id <= 0) {
            return;
        }
        self::noteClass($object);
        $class = get_class($object);
        $key = $class . '#' . (int) $object->id;
        $before = self::stateOf($class, (int) $object->id);
        if (isset(self::$open['changes'][$key]) && self::$open['changes'][$key]['action'] === self::ADDED) {
            // Added then deleted by the same call: nothing is left of it.
            unset(self::$open['changes'][$key]);

            return;
        }
        self::$open['changes'][$key] = [
            'class' => $class,
            'id' => (int) $object->id,
            'action' => self::DELETED,
            'before' => self::$open['changes'][$key]['before'] ?? $before,
        ];
    }

    /**
     * The values of an object as the shop holds them, texts in every
     * language, without what must never be copied.
     *
     * @return array<string, mixed>|null
     */
    public static function stateOf(string $class, int $id): ?array
    {
        try {
            if (!self::known($class) || !is_subclass_of($class, 'ObjectModel')) {
                return null;
            }
            $definition = ObjectModel::getDefinition($class);
            // A copy read again from the database, in every language.
            Cache::clean('objectmodel_' . ($definition['classname'] ?? $class) . '_' . $id . '_*');
            $object = new $class($id);
            if (!Validate::isLoadedObject($object)) {
                return null;
            }
            $state = [];
            foreach ($definition['fields'] ?? [] as $name => $field) {
                if (self::isSecret((string) $name) || !property_exists($object, (string) $name)) {
                    continue;
                }
                $state[(string) $name] = self::plain($object->{$name}, (int) ($field['type'] ?? 0));
            }

            return $state;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function isSecret(string $field): bool
    {
        foreach (self::SECRET as $part) {
            if (stripos($field, $part) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * One value in a shape two readings of the same row always agree on.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function plain($value, int $type)
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $one) {
                $out[(string) $key] = self::plain($one, $type);
            }
            ksort($out);

            return $out;
        }
        if ($value === null) {
            return null;
        }
        if ($type === ObjectModel::TYPE_INT || $type === ObjectModel::TYPE_BOOL) {
            return (int) $value;
        }
        if ($type === ObjectModel::TYPE_FLOAT) {
            return (string) round((float) $value, 6);
        }

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * A change as an assistant or a merchant reads it: the fields that moved,
     * from what to what.
     *
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    public static function described(array $change): array
    {
        if (SomcpFiles::is((string) $change['class'])) {
            return SomcpFiles::described($change);
        }
        if (SomcpRows::is((string) $change['class'])) {
            return SomcpRows::described($change);
        }
        $before = is_array($change['before'] ?? null) ? $change['before'] : [];
        $after = is_array($change['after'] ?? null) ? $change['after'] : [];
        $line = [
            'object' => (string) $change['class'],
            'id' => (int) $change['id'],
            'action' => (string) $change['action'],
            'name' => self::nameIn($change['action'] === self::DELETED ? $before : ($after ?: $before)),
        ];
        if ($change['action'] === self::UPDATED) {
            $fields = [];
            foreach (self::moved($before, $after) as $field) {
                $fields[$field] = ['from' => self::shown($before[$field] ?? null), 'to' => self::shown($after[$field] ?? null)];
            }
            $line['fields'] = $fields;
        }

        return $line;
    }

    /**
     * The fields that differ between two readings of an object. The dates
     * PrestaShop moves on its own at every save are not a change of the call.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return string[]
     */
    private static function moved(array $before, array $after): array
    {
        $moved = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
            if (in_array($field, self::DERIVED, true)) {
                continue;
            }
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $moved[] = (string) $field;
            }
        }

        return $moved;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    private static function shown($value)
    {
        if (is_array($value)) {
            return array_map([self::class, 'shown'], $value);
        }

        return is_string($value) && Tools::strlen($value) > 200 ? Tools::substr($value, 0, 200) . '...' : $value;
    }

    /**
     * @param array<string, mixed> $state
     */
    private static function nameIn(array $state): string
    {
        foreach (['name', 'meta_title', 'title', 'reference', 'email', 'alias', 'code'] as $field) {
            $value = $state[$field] ?? null;
            if (is_array($value)) {
                $value = reset($value);
            }
            if (is_string($value) && $value !== '') {
                return Tools::substr($value, 0, 80);
            }
        }

        return '';
    }

    /**
     * Whether a change is a line of the count of its call. An object that
     * was deleted and is put back from its rows is told by those rows, kept
     * beside it: counted with them, a deletion showed more changes than the
     * undo that puts the same rows back.
     *
     * @param array<string, mixed> $change
     * @param array<int|string, array<string, mixed>> $changes the changes of the same call
     */
    public static function countsApart(array $change, array $changes): bool
    {
        $class = (string) $change['class'];
        if ($change['action'] !== self::DELETED || SomcpRows::is($class) || SomcpFiles::is($class) || !self::putBackByRows($class)) {
            return true;
        }
        if (!class_exists($class) || !is_subclass_of($class, 'ObjectModel')) {
            return true;
        }
        $table = SomcpRows::ROW . ObjectModel::getDefinition($class)['table'];
        foreach ($changes as $other) {
            if ((string) $other['class'] === $table && $other['action'] === self::DELETED) {
                return false;
            }
        }

        return true;
    }

    /**
     * How many changes a call counts.
     *
     * @param array<int|string, array<string, mixed>> $changes
     */
    public static function counted(array $changes): int
    {
        return count(array_filter($changes, static function (array $change) use ($changes): bool {
            return self::countsApart($change, $changes);
        }));
    }

    /**
     * The calls of the journal, the most recent first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function calls(int $idShop, int $idEmployee, bool $everyone, bool $writesOnly, int $limit, int $offset): array
    {
        $rows = Db::getInstance()->executeS(
            // A deleted object put back from its rows is not counted beside
            // them (counted()): the same here, and never more than the call.
            'SELECT c.*, LEAST(c.`changes`, (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_change` x
                           WHERE x.`id_call` = c.`id_call` AND x.`undone_at` IS NOT NULL
                             AND NOT (x.`action` = \'' . pSQL(self::DELETED) . '\'
                                      AND x.`object_class` NOT LIKE \'%:%\'
                                      AND x.`object_class` NOT IN (\'' . implode("', '", array_map('pSQL', self::RESTORED)) . '\')))) AS undone
             FROM `' . _DB_PREFIX_ . 'somcp_call` c
             WHERE c.`id_shop` = ' . $idShop . ''
            . ($everyone ? '' : ' AND c.`id_employee` = ' . $idEmployee)
            . ($writesOnly ? ' AND c.`writes` = 1' : '') . '
             ORDER BY c.`id_call` DESC LIMIT ' . max(0, $offset) . ', ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many calls the list above has in all.
     */
    public static function countCalls(int $idShop, int $idEmployee, bool $everyone, bool $writesOnly): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_call` c
             WHERE c.`id_shop` = ' . $idShop . ''
            . ($everyone ? '' : ' AND c.`id_employee` = ' . $idEmployee)
            . ($writesOnly ? ' AND c.`writes` = 1' : '')
        );
    }

    /**
     * The changes of one call, as kept.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function changesOf(int $idCall, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'somcp_change`
             WHERE `id_call` = ' . $idCall . ' AND `id_shop` = ' . $idShop . ' ORDER BY `id_change` ASC'
        );
        $changes = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $changes[] = [
                'id_change' => (int) $row['id_change'],
                'class' => (string) $row['object_class'],
                'id' => (int) $row['id_object'],
                'action' => (string) $row['action'],
                'before' => $row['state_before'] === null ? null : json_decode((string) $row['state_before'], true),
                'after' => $row['state_after'] === null ? null : json_decode((string) $row['state_after'], true),
                'undone_at' => $row['undone_at'],
                'undone_by' => (int) ($row['undone_by'] ?? 0),
            ];
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function call(int $idCall, int $idShop): ?array
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'somcp_call`
             WHERE `id_call` = ' . $idCall . ' AND `id_shop` = ' . $idShop . ''
        );

        return is_array($row) ? $row : null;
    }

    /**
     * The call that is running undid changes of another: kept on its line
     * and on each of those changes, so that undoing this call puts back
     * exactly what it undid.
     *
     * @param int[] $idChanges the changes it undid
     */
    public static function undoing(int $idCall, array $idChanges): void
    {
        if (self::$open !== null) {
            self::$open['undoes'] = $idCall;
            self::$open['undid'] = array_values(array_unique(array_merge(self::$open['undid'], array_map('intval', $idChanges))));
        }
    }

    /**
     * The undo that took changes of a call back, the latest when several
     * did, or 0: what is undone in its turn to put them in place again.
     */
    public static function undoneBy(int $idCall): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT MAX(`undone_by`) FROM `' . _DB_PREFIX_ . 'somcp_change`
             WHERE `id_call` = ' . $idCall . ' AND `undone_at` IS NOT NULL'
        );
    }

    /**
     * An undo was itself undone: the changes it had taken back are in place
     * again, and can be undone again.
     */
    public static function restored(int $idUndo): void
    {
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'somcp_change` SET `undone_at` = NULL, `undone_by` = 0 WHERE `undone_by` = ' . $idUndo
        );
    }

    /**
     * Whether a change is still as its call left it: the object or the row
     * is there, with the values the call gave to what it moved.
     *
     * @param array<string, mixed> $change
     */
    public static function inPlace(array $change): bool
    {
        if (SomcpFiles::is((string) $change['class'])) {
            return SomcpFiles::inPlace($change);
        }
        $row = SomcpRows::is((string) $change['class']);
        $now = $row ? SomcpRows::current($change) : self::stateOf((string) $change['class'], (int) $change['id']);
        if ($change['action'] === self::DELETED) {
            return $now === null;
        }
        if ($now === null || !is_array($change['after'])) {
            return false;
        }
        $fields = $change['action'] === self::ADDED
            ? array_keys($change['after'])
            : self::moved((array) $change['before'], $change['after']);
        foreach ($fields as $field) {
            if (!in_array($field, self::DERIVED, true) && ($now[$field] ?? null) !== ($change['after'][$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The calls that changed something on the shops of the back office's
     * context, the most recent first: what the page of the log lists.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 50): array
    {
        try {
            // The page may be opened before any tool ran on a shop updated
            // in place: its tables are brought up to date here too.
            self::setReady();
            $rows = Db::getInstance()->executeS(
                'SELECT c.*, s.`name` AS `shop_name`, a.`client_id`,
                        (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_change` x
                          WHERE x.`id_call` = c.`id_call` AND x.`undone_at` IS NOT NULL) AS undone
                 FROM `' . _DB_PREFIX_ . 'somcp_call` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'shop` s ON s.`id_shop` = c.`id_shop`
                 LEFT JOIN `' . _DB_PREFIX_ . 'somcp_oauth_client` a ON a.`id_client` = c.`id_client`
                 WHERE c.`writes` = 1 AND c.`changes` > 0 AND c.`id_shop` ' . SomcpLogger::contextShopCondition() . '
                 ORDER BY c.`id_call` DESC LIMIT ' . max(1, min(200, $limit))
            );
        } catch (Throwable $e) {
            // A shop updated in place whose tables are not there yet.
            $rows = [];
        }

        return is_array($rows) ? $rows : [];
    }

    /**
     * A call, when it belongs to a shop of the back office's context.
     *
     * @return array<string, mixed>|null
     */
    public static function inContext(int $idCall): ?array
    {
        try {
            $row = Db::getInstance()->getRow(
                'SELECT * FROM `' . _DB_PREFIX_ . 'somcp_call`
                 WHERE `id_call` = ' . $idCall . ' AND `id_shop` ' . SomcpLogger::contextShopCondition()
            );
        } catch (Throwable $e) {
            $row = null;
        }

        return is_array($row) ? $row : null;
    }

    /**
     * What one call changed and whether it can be undone, for the tool that
     * reads the history and for the page that shows it.
     *
     * @param array<string, mixed> $call a row of the journal
     *
     * @return array{changes: array<int, array<string, mixed>>, can_undo: bool, cannot_undo_because: string[]}
     */
    public static function detail(array $call): array
    {
        $changes = [];
        $obstacles = [];
        $kind = self::undoable($call);
        $kept = self::changesOf((int) $call['id_call'], (int) $call['id_shop']);
        foreach ($kept as $change) {
            // Each change says for itself what stands in the way: the call
            // is undone whole, and the page shows the reason on its line.
            $line = ['id_change' => (int) $change['id_change']] + self::described($change);
            $line['undone'] = $change['undone_at'] !== null;
            if (!self::countsApart($change, $kept)) {
                $line['with_rows'] = true;
            }
            if (self::isTrace($change)) {
                // Neither undone nor to undo: it is not a line of the count.
                $line['can_undo'] = false;
                if ((string) $change['class'] === SomcpRows::BEYOND) {
                    // Not something that happened: something not kept.
                    $line['not_kept'] = SomcpRows::NOT_KEPT;
                } else {
                    $line['stays'] = self::STAYS;
                }
            } elseif ($line['undone']) {
                $line['undone_by'] = (int) $change['undone_by'];
            } else {
                $obstacle = self::obstacle($change);
                $line['can_undo'] = $kind && $obstacle === '';
                if ($obstacle !== '') {
                    $line['cannot_undo_because'] = $obstacle;
                    $obstacles[] = $obstacle;
                }
            }
            $changes[] = $line;
        }
        $left = array_filter($changes, static function (array $line): bool {
            return !$line['undone'] && !isset($line['stays']) && !isset($line['not_kept']);
        });

        return [
            'changes' => $changes,
            'can_undo' => $left !== [] && $obstacles === [] && $kind,
            'cannot_undo_because' => $obstacles,
        ];
    }

    /**
     * Whether a call is of the kind that is undone: one that changed the
     * shop, whether it ended well or failed on the way.
     *
     * @param array<string, mixed> $call
     */
    public static function undoable(array $call): bool
    {
        return (int) $call['writes'] === 1
            && in_array((string) $call['outcome'], [self::OUTCOME_DONE, self::OUTCOME_ERROR], true);
    }

    /**
     * Why a change cannot be undone, or '' when it can. Read before anything
     * is touched, for every change of a call: a call is undone whole or not.
     *
     * @param array<string, mixed> $change
     */
    public static function obstacle(array $change): string
    {
        $class = (string) $change['class'];
        if (self::isTrace($change)) {
            return '';
        }
        if (SomcpFiles::is($class)) {
            return SomcpFiles::obstacle($change);
        }
        if (SomcpRows::is($class)) {
            return SomcpRows::obstacle($change);
        }
        $label = $class . ' ' . (int) $change['id'];
        if ($change['undone_at'] !== null) {
            return $label . ': already undone';
        }
        if (!self::known($class) || !is_subclass_of($class, 'ObjectModel')) {
            return $label . ': this kind of object is no longer known to the shop';
        }
        $current = self::stateOf($class, (int) $change['id']);

        if ($change['action'] === self::DELETED) {
            if ($current !== null) {
                return $label . ': an object with this identifier exists again';
            }
            if (in_array($class, self::RESTORED, true)) {
                return is_array($change['before']) ? '' : $label . ': its values were not kept';
            }
            // Put back by its rows: each of them says for itself whether it
            // can be, and without one there is nothing to put back from.
            $rows = self::ownRows($change);
            if ($rows === []) {
                return $label . ': the rows it was made of were not kept';
            }
            foreach ($rows as $row) {
                $obstacle = SomcpRows::obstacle($row);
                if ($obstacle !== '') {
                    return $label . ': ' . $obstacle;
                }
            }

            return '';
        }
        if ($current === null) {
            return $label . ': it no longer exists';
        }
        if (!is_array($change['after'])) {
            return $label . ': its values were not kept';
        }
        // Only the fields the call moved: a later change of another field of
        // the same object does not stand in the way.
        $fields = $change['action'] === self::ADDED
            ? self::moved($change['after'], $current)
            : array_values(array_filter(
                self::moved((array) $change['before'], $change['after']),
                static function (string $field) use ($current, $change): bool {
                    return ($current[$field] ?? null) !== ($change['after'][$field] ?? null);
                }
            ));

        return $fields === [] ? '' : $label . ': changed since (' . implode(', ', array_slice($fields, 0, 5)) . ')';
    }

    /**
     * Puts one change back. obstacle() was asked first.
     *
     * @param array<string, mixed> $change
     */
    public static function undo(array $change): bool
    {
        $class = (string) $change['class'];
        $id = (int) $change['id'];

        // Put back since the caller read it: the rows of a deleted object
        // go back with the object, and come up again further in the list.
        if (self::undoneSince($change)) {
            return true;
        }
        if (self::isTrace($change)) {
            // Left where it is: nothing was put back, so nothing is marked.
            return true;
        }

        if (SomcpFiles::is($class)) {
            $done = SomcpFiles::undo($change);
        } elseif (SomcpRows::is($class)) {
            $done = SomcpRows::undo($change);
        } elseif ($change['action'] === self::ADDED) {
            $object = new $class($id);
            // From every shop it was given to: PrestaShop only removes an
            // object from the shop of the request while another still has
            // it, and an object the call made is the call's on all of them.
            $context = Shop::isFeatureActive() ? [Shop::getContext(), Shop::getContextShopID(true), Shop::getContextShopGroupID(true)] : null;
            if ($context !== null) {
                Shop::setContext(Shop::CONTEXT_ALL);
            }
            try {
                $done = Validate::isLoadedObject($object) && (bool) $object->delete();
            } finally {
                if ($context !== null) {
                    Shop::setContext($context[0], $context[0] === Shop::CONTEXT_SHOP ? $context[1] : ($context[0] === Shop::CONTEXT_GROUP ? $context[2] : null));
                }
            }
        } elseif ($change['action'] === self::DELETED && self::putBackByRows($class)) {
            // Row by row, as the call removed them: saving the object again
            // would have PrestaShop work out a place in a tree, a stock or
            // an index of its own, over the rows that are put back as well.
            $done = true;
            foreach (self::ownRows($change) as $row) {
                if (!SomcpRows::undo($row)) {
                    $done = false;

                    break;
                }
                Db::getInstance()->update('somcp_change', ['undone_at' => date('Y-m-d H:i:s')], '`id_change` = ' . (int) $row['id_change']);
            }
            // What PrestaShop keeps of the object in memory is from before.
            Cache::clean('*');
            // The rows are as the call removed them. When the call had
            // changed the object first, its values from before that go
            // back over them.
            $now = $done ? self::stateOf($class, $id) : null;
            if (is_array($now) && is_array($change['before'])) {
                $done = self::writeBack($class, $id, $change['before'], self::moved($change['before'], $now));
            }
        } elseif ($change['action'] === self::DELETED) {
            $object = new $class();
            foreach ((array) $change['before'] as $field => $value) {
                if (property_exists($object, (string) $field)) {
                    $object->{$field} = $value;
                }
            }
            // The same identifier: what pointed to the object finds it again.
            $object->force_id = true;
            $object->id = $id;
            $done = (bool) $object->add(false);
        } else {
            $object = new $class($id);
            if (!Validate::isLoadedObject($object)) {
                return false;
            }
            $done = self::writeBack($class, $id, (array) $change['before'], self::moved((array) $change['before'], (array) $change['after']));
        }

        if ($done) {
            Db::getInstance()->update('somcp_change', ['undone_at' => date('Y-m-d H:i:s')], '`id_change` = ' . (int) $change['id_change']);
        }

        return $done;
    }

    /**
     * Whether a class the history names exists, once its module is loaded.
     *
     * The object of a module (a slide, a reassurance block) is known while
     * its module runs, which is not the case of the request that undoes the
     * call: the file the class was declared in is kept when the object is
     * first seen, and loaded from here.
     */
    public static function known(string $class): bool
    {
        if (class_exists($class)) {
            return true;
        }
        $kept = json_decode((string) Configuration::getGlobalValue(self::MODULE_CLASSES), true);
        $entry = is_array($kept) ? ($kept[$class] ?? null) : null;
        if (!is_array($entry) || !preg_match('/^[a-zA-Z0-9_-]+$/', (string) ($entry['module'] ?? ''))) {
            return false;
        }
        try {
            // The module first: its main file usually loads its classes.
            Module::getInstanceByName((string) $entry['module']);
            $file = _PS_MODULE_DIR_ . $entry['module'] . '/' . ltrim((string) ($entry['file'] ?? ''), '/');
            if (!class_exists($class, false) && strpos((string) $entry['file'], '..') === false
                && substr($file, -4) === '.php' && is_file($file)) {
                require_once $file;
            }
        } catch (Throwable $e) {
        }

        return class_exists($class, false);
    }

    /**
     * Notes where the class of an object is declared when it is a module's.
     */
    private static function noteClass(ObjectModel $object): void
    {
        $class = get_class($object);
        if (isset(self::$open['classes'][$class])) {
            return;
        }
        self::$open['classes'][$class] = null;
        try {
            $file = str_replace('\\', '/', (string) (new ReflectionClass($object))->getFileName());
            $modules = str_replace('\\', '/', _PS_MODULE_DIR_);
            if (strpos($file, $modules) === 0) {
                $relative = substr($file, strlen($modules));
                $module = (string) strstr($relative, '/', true);
                self::$open['classes'][$class] = ['module' => $module, 'file' => substr($relative, strlen($module) + 1)];
            }
        } catch (Throwable $e) {
        }
    }

    /**
     * Keeps the classes of modules a call touched, for the request that
     * will undo it.
     *
     * @param array<string, array<string, string>|null> $classes
     */
    private static function keepClasses(array $classes): void
    {
        $classes = array_filter($classes);
        if ($classes === []) {
            return;
        }
        $kept = json_decode((string) Configuration::getGlobalValue(self::MODULE_CLASSES), true);
        $kept = is_array($kept) ? $kept : [];
        if (array_diff_key($classes, $kept) === [] && array_intersect_key($kept, $classes) == $classes) {
            return;
        }
        Configuration::updateGlobalValue(self::MODULE_CLASSES, (string) json_encode($classes + $kept));
    }

    /**
     * Listens to the connection of Doctrine, when PrestaShop has one built.
     *
     * Asked when a call opens, and again by whoever boots PrestaShop's
     * kernel in the middle of a call (SomcpBackOffice::asBackOffice()): the
     * connection does not exist before.
     */
    public static function watchDoctrine(): void
    {
        if (!self::watching() || !class_exists('SomcpWatchedDoctrine', false)) {
            return;
        }
        try {
            $container = PrestaShop\PrestaShop\Adapter\SymfonyContainer::getInstance();
            if ($container !== null && $container->has('doctrine.dbal.default_connection')) {
                SomcpWatchedDoctrine::install($container->get('doctrine.dbal.default_connection'));
            }
        } catch (Throwable $e) {
            // Without it the history sees what goes through Db, as before.
        }
    }

    /**
     * The rows Doctrine added and that wait to be read: before another write,
     * and before the call ends.
     */
    public static function readAdded(): void
    {
        if (class_exists('SomcpWatchedDoctrine', false)) {
            SomcpWatchedDoctrine::readAdded();
        }
    }

    /**
     * Puts a value back a second time when undoing the rest of the call
     * moved it again.
     *
     * PrestaShop works some values out from others: the stock of a product
     * is the sum of its combinations, so removing the combination a call
     * added writes the stock once more, over the figure the undo had just
     * put back. Asked for each change once every one of them is undone.
     *
     * @param array<string, mixed> $change a change that was just undone
     */
    public static function settle(array $change): void
    {
        $class = (string) $change['class'];
        if ($change['action'] !== self::UPDATED || self::isTrace($change) || SomcpFiles::is($class) || !is_array($change['before'])) {
            return;
        }
        if (SomcpRows::is($class)) {
            if (strpos($class, SomcpRows::ROW) === 0 && SomcpRows::current($change) !== null) {
                SomcpRows::undo($change);
            }

            return;
        }
        $now = self::stateOf($class, (int) $change['id']);
        if (!is_array($now)) {
            return;
        }
        $before = $change['before'];
        $fields = array_values(array_filter(
            self::moved($before, (array) $change['after']),
            static function (string $field) use ($now, $before): bool {
                return ($now[$field] ?? null) !== ($before[$field] ?? null);
            }
        ));
        if ($fields !== []) {
            self::writeBack($class, (int) $change['id'], $before, $fields);
        }
    }

    /**
     * Gives an object the values it had, for the fields named and no other.
     *
     * Only those are written: a whole save would also turn every empty
     * field kept as NULL into an empty text.
     *
     * @param array<string, mixed> $before
     * @param string[] $fields
     */
    private static function writeBack(string $class, int $id, array $before, array $fields): bool
    {
        $object = new $class($id);
        if (!Validate::isLoadedObject($object)) {
            return false;
        }
        $written = [];
        foreach ($fields as $field) {
            if (in_array($field, self::DERIVED, true)) {
                continue;
            }
            if (property_exists($object, $field) && array_key_exists($field, $before)) {
                $object->{$field} = $before[$field];
                $written[$field] = is_array($before[$field]) ? array_fill_keys(array_keys($before[$field]), true) : true;
            }
        }
        if ($written === []) {
            return true;
        }
        if (in_array($class, self::STRAIGHT, true)) {
            $done = self::exactAsBefore($class, $id, $before, array_keys($written));
            Cache::clean('*');

            return $done;
        }
        $object->setFieldsToUpdate($written);

        return (bool) $object->update() && self::emptyAsBefore($class, $id, $before, array_keys($written))
            && self::exactAsBefore($class, $id, $before, array_keys($written));
    }

    /**
     * Writes straight to its row a value the object did not save as it was.
     *
     * An object of PrestaShop does not always store what it is given: the
     * text of a page is cleaned again on its way in, a module's object works
     * one field out from another. The value the call replaced is the one
     * that was in the row, so that is where it goes back.
     *
     * @param array<string, mixed> $before
     * @param string[] $fields the fields the undo wrote
     */
    private static function exactAsBefore(string $class, int $id, array $before, array $fields): bool
    {
        $definition = ObjectModel::getDefinition($class);
        $now = self::stateOf($class, $id) ?? [];
        $table = _DB_PREFIX_ . bqSQL((string) $definition['table']);
        $where = ' WHERE `' . bqSQL((string) $definition['primary']) . '` = ' . $id;
        $idShop = Somcp::currentShopId();
        $quoted = static function ($value): string {
            if ($value === null) {
                return 'NULL';
            }
            if (is_bool($value)) {
                return $value ? '1' : '0';
            }

            return "'" . pSQL((string) $value, true) . "'";
        };
        $db = Db::getInstance();
        $done = true;
        foreach ($fields as $field) {
            $was = $before[$field] ?? null;
            $is = $now[$field] ?? null;
            $kind = $definition['fields'][$field] ?? null;
            if ($was === $is || !is_array($kind)) {
                continue;
            }
            $column = '`' . bqSQL($field) . '`';
            if (!empty($kind['lang'])) {
                if (!is_array($was)) {
                    continue;
                }
                // The texts of the shop of the call, where the object keeps
                // one text per shop.
                $ofShop = !empty($definition['multilang_shop']) ? ' AND `id_shop` = ' . $idShop : '';
                foreach ($was as $idLang => $value) {
                    if ((is_array($is) ? ($is[$idLang] ?? null) : null) !== $value) {
                        $done = $db->execute('UPDATE `' . $table . '_lang` SET ' . $column . ' = ' . $quoted($value) . $where . ' AND `id_lang` = ' . (int) $idLang . $ofShop) && $done;
                    }
                }
            } elseif (is_scalar($was) || $was === null) {
                $done = $db->execute(
                    'UPDATE `' . $table . (!empty($kind['shop']) ? '_shop' : '') . '` SET ' . $column . ' = ' . $quoted($was) . $where
                    . (!empty($kind['shop']) ? ' AND `id_shop` = ' . $idShop : '')
                ) && $done;
            }
        }
        if (!$done) {
            return false;
        }
        Cache::clean('objectmodel_' . ($definition['classname'] ?? $class) . '_' . $id . '_*');

        return true;
    }

    /**
     * Whether a change is the record of something that happened, which an
     * undo leaves in place: an e-mail that left, a line of the log.
     *
     * @param array<string, mixed> $change
     */
    public static function isTrace(array $change): bool
    {
        $class = (string) $change['class'];

        if (SomcpFiles::is($class)) {
            return false;
        }

        // The line that stands for what a call did not keep is left by an
        // undo as a trace is: there is nothing behind it to put back.
        if ($class === SomcpRows::BEYOND) {
            return true;
        }

        return SomcpRows::is($class) ? SomcpRows::isTrace($class) : in_array($class, self::TRACES, true);
    }

    /**
     * Whether a change was undone since the copy at hand was read.
     *
     * @param array<string, mixed> $change
     */
    private static function undoneSince(array $change): bool
    {
        return $change['undone_at'] === null && (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_change` WHERE `id_change` = ' . (int) $change['id_change'] . ' AND `undone_at` IS NOT NULL',
            false
        );
    }

    /**
     * The rows of its own tables a call removed with an object it deleted:
     * the row of the object, its texts and its shops. What the object is
     * put back from when PrestaShop cannot simply save it again.
     *
     * @param array<string, mixed> $change the deletion of an object
     *
     * @return array<int, array<string, mixed>> those not undone yet
     */
    private static function ownRows(array $change): array
    {
        $class = (string) $change['class'];
        if (!self::known($class) || !is_subclass_of($class, 'ObjectModel')) {
            return [];
        }
        $definition = ObjectModel::getDefinition($class);
        $tables = [];
        foreach (['', '_lang', '_shop'] as $suffix) {
            $tables[] = "'" . pSQL(SomcpRows::ROW . $definition['table'] . $suffix) . "'";
        }
        $rows = Db::getInstance()->executeS(
            'SELECT r.* FROM `' . _DB_PREFIX_ . 'somcp_change` c
             INNER JOIN `' . _DB_PREFIX_ . 'somcp_change` r ON r.`id_call` = c.`id_call`
             WHERE c.`id_change` = ' . (int) $change['id_change'] . ' AND r.`object_class` IN (' . implode(', ', $tables) . ")
               AND r.`action` = '" . pSQL(self::DELETED) . "' AND r.`undone_at` IS NULL
             ORDER BY r.`id_change` DESC",
            true,
            false
        );
        $own = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $before = $row['state_before'] === null ? null : json_decode((string) $row['state_before'], true);
            if (is_array($before) && (int) ($before[$definition['primary']] ?? 0) === (int) $change['id']) {
                $own[] = [
                    'id_change' => (int) $row['id_change'],
                    'class' => (string) $row['object_class'],
                    'id' => (int) $row['id_object'],
                    'action' => self::DELETED,
                    'before' => $before,
                    'after' => null,
                    'undone_at' => null,
                    'undone_by' => 0,
                ];
            }
        }

        return $own;
    }

    /**
     * Whether a deleted object of this class is put back from its rows, and
     * not by saving it again: its rows are then kept beside it.
     */
    public static function putBackByRows(string $class): bool
    {
        return !in_array($class, self::RESTORED, true);
    }

    /**
     * Puts NULL back where a field held NULL, and an empty text where it
     * held one.
     *
     * An object of PrestaShop saves the two as it pleases: a customer turns
     * every empty text into NULL, most other objects every NULL into an empty
     * text. Written straight to the row of the object, after its save.
     *
     * @param array<string, mixed> $before
     * @param string[] $fields the fields the undo wrote
     */
    private static function emptyAsBefore(string $class, int $id, array $before, array $fields): bool
    {
        $definition = ObjectModel::getDefinition($class);
        $now = self::stateOf($class, $id) ?? [];
        $set = [];
        foreach ($fields as $field) {
            $was = $before[$field] ?? null;
            $is = $now[$field] ?? null;
            $ownRow = empty($definition['fields'][$field]['lang']) && empty($definition['fields'][$field]['shop']);
            if ($ownRow && $was !== $is && ($was === null || $was === '') && ($is === null || $is === '')) {
                $set[] = '`' . bqSQL($field) . '` = ' . ($was === null ? 'NULL' : "''");
            }
        }
        if ($set === []) {
            return true;
        }

        return (bool) Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . bqSQL((string) $definition['table']) . '` SET ' . implode(', ', $set)
            . ' WHERE `' . bqSQL((string) $definition['primary']) . '` = ' . $id
        );
    }

    /**
     * Removes what the history kept of a customer and of their addresses,
     * and what names them by their e-mail address: the record of an e-mail
     * sent to them holds it.
     */
    public static function forgetCustomer(int $idCustomer, string $email = ''): void
    {
        $email = Tools::strtolower(trim($email));
        try {
            $db = Db::getInstance();
            $table = _DB_PREFIX_ . 'somcp_change';
            $db->execute('DELETE FROM `' . $table . '` WHERE `object_class` = "Customer" AND `id_object` = ' . $idCustomer);
            // An address of theirs, and any row written beside the objects
            // that names them.
            $rows = $db->executeS('SELECT `id_change`, `state_before`, `state_after` FROM `' . $table . '`
                WHERE `object_class` IN ("Address", "Mail") OR `object_class` LIKE "' . pSQL(SomcpRows::ROW) . '%"');
            foreach (is_array($rows) ? $rows : [] as $row) {
                foreach (['state_before', 'state_after'] as $column) {
                    $state = $row[$column] === null ? null : json_decode((string) $row[$column], true);
                    if (!is_array($state)) {
                        continue;
                    }
                    $named = $email !== '' && in_array($email, [
                        Tools::strtolower((string) ($state['recipient'] ?? '')),
                        Tools::strtolower((string) ($state['email'] ?? '')),
                    ], true);
                    if ($named || (int) ($state['id_customer'] ?? 0) === $idCustomer) {
                        $db->execute('DELETE FROM `' . $table . '` WHERE `id_change` = ' . (int) $row['id_change']);
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            // The table of a shop not yet brought up to date: nothing is kept.
        }
    }

    /**
     * Brings a shop updated in place to what the history needs: its two
     * tables and its hooks. Once, then one configuration read per call.
     */
    private static function setReady(): void
    {
        if (Configuration::getGlobalValue(self::READY) === self::READY_VALUE) {
            return;
        }
        $module = Module::getInstanceByName('somcp');
        if (!$module instanceof Somcp) {
            return;
        }
        $shops = Shop::getCompleteListOfShopsID();
        foreach (self::HOOKS as $hook) {
            $module->registerHook($hook, $shops);
        }
        if ($module->installDatabase()) {
            Configuration::updateGlobalValue(self::READY, self::READY_VALUE);
        }
    }

    /**
     * Whether the hooks and tables are in place, for the diagnostic and the tests.
     */
    public static function ready(): bool
    {
        return Configuration::getGlobalValue(self::READY) === self::READY_VALUE;
    }

    private static function purgeIfDue(): void
    {
        if ((int) Configuration::getGlobalValue(self::PURGED_AT) > time() - 86400) {
            return;
        }
        Configuration::updateGlobalValue(self::PURGED_AT, (string) time());
        $limit = date('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400);
        $db = Db::getInstance();
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_change` WHERE `date_add` < "' . pSQL($limit) . '"');
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_call` WHERE `date_add` < "' . pSQL($limit) . '"');
        SomcpFiles::purge(self::KEEP_DAYS);
    }

    /**
     * Removes the settings the history keeps, when the module is uninstalled.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::READY);
        Configuration::deleteByName(self::PURGED_AT);
        Configuration::deleteByName(self::MODULE_CLASSES);
    }

    /**
     * Empties the journal and the history of a shop, or of all of them.
     */
    public static function clear(?int $idShop = null): void
    {
        $where = $idShop === null ? '' : ' WHERE `id_shop` = ' . $idShop;
        $db = Db::getInstance();
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_change`' . $where);
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_call`' . $where);
        if ((int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_change`', false) === 0) {
            // No change of any shop is left to need a copy of a file.
            SomcpFiles::clear();
        }
    }
}

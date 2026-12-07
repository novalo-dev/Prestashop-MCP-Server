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
 * Three things rest on one mechanism. PrestaShop tells a module about every
 * object it adds, updates or deletes; while a tool runs, those are noted with
 * the values they replace. From there:
 *
 * - the journal of calls: one line per call of a tool, whoever asked;
 * - the history: the values a call replaced, kept for a while, so that the
 *   call can be undone;
 * - the simulation: the same call run inside a database transaction that is
 *   rolled back, answered with what it would have changed.
 *
 * What it sees is what goes through PrestaShop's objects. A tool that writes
 * another way is listed in the journal with no change beside it, and cannot be
 * undone: the history says so rather than pretend.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpHistory
{
    /** @var int How long a call and the values it replaced are kept. */
    public const KEEP_DAYS = 30;

    /** @var int Above this many changes a call is listed but not undone as a whole. */
    public const MAX_CHANGES = 500;

    /** @var string[] The hooks the watching rests on, and the one that holds an e-mail back. */
    public const HOOKS = [
        'actionObjectAddAfter',
        'actionObjectUpdateBefore',
        'actionObjectDeleteBefore',
        'actionEmailSendBefore',
    ];

    public const OUTCOME_DONE = 'done';
    public const OUTCOME_ERROR = 'error';
    public const OUTCOME_INPUT = 'input';
    public const OUTCOME_SIMULATED = 'simulated';

    public const ADDED = 'add';
    public const UPDATED = 'update';
    public const DELETED = 'delete';

    /** @var string Raised by setReady(): what a shop updated in place still lacks is added once. */
    private const READY = 'SOMCP_HISTORY_READY';
    private const READY_VALUE = '1';
    private const PURGED_AT = 'SOMCP_HISTORY_PURGED_AT';

    /**
     * @var string[] Objects whose change is never undone: an order, a payment,
     *               a message sent or a sign-in is a fact, not a setting. Read
     *               as the start of a class name.
     */
    private const FACTS = [
        'Order', 'Cart', 'Message', 'CustomerThread', 'CustomerMessage', 'Mail', 'Connection',
        'Guest', 'StockMvt', 'Employee', 'PrestaShopLogger', 'Referrer',
    ];

    /**
     * @var string[] Objects a deletion of which is put back: one row and its
     *               texts, nothing PrestaShop removes along with it that the
     *               history did not see. Their pictures are not kept.
     */
    private const RESTORED = ['Manufacturer', 'Supplier', 'CMS', 'Address', 'Tag', 'Alias', 'Contact', 'Tax'];

    /** @var string[] Fields never kept, whatever the object: read as a part of the name. */
    private const SECRET = ['passw', 'secure_key', 'token', 'secret', 'hash', 'api_key'];

    /**
     * @var string[] Scopes whose tools are not simulated: what they do leaves
     *               the database (files of a theme or a module, a cache), or
     *               changes its structure, which no transaction takes back.
     */
    private const NOT_SIMULATED_SCOPES = [
        SomcpScope::MODULES_WRITE,
        SomcpScope::MODULES_UPLOAD,
        SomcpScope::SYSTEM_WRITE,
    ];

    /** @var string[] Tools not simulated although their scope is: filled from dev/shop-tests/history.php. */
    private const NOT_SIMULATED = [];

    /** @var array<string, mixed>|null the call being watched */
    private static $open;

    /** @var array<string, bool> non-transactional tables found, by request */
    private static $engines;

    /**
     * Whether a tool can be asked for a simulation.
     *
     * Decided from what the tool declares, never from its answer: the
     * `simulate` argument is only offered where this says yes.
     */
    public static function simulable(string $name, array $scopes, array $files, bool $readOnly): bool
    {
        if ($readOnly || $files !== [] || strpos($name, '-') !== false) {
            // A tool of another module does what its author decided: nothing
            // says it stays inside the database.
            return false;
        }
        if (in_array($name, self::NOT_SIMULATED, true)) {
            return false;
        }

        return array_intersect($scopes, self::NOT_SIMULATED_SCOPES) === [];
    }

    /**
     * Starts watching a call. Answers a refusal when a simulation was asked
     * for and cannot be given: the tool then does not run at all.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>|null a tool result that refuses, or null
     */
    public static function open(SomcpTool $tool, array $context, bool $writes, bool $simulate): ?array
    {
        if (self::$open !== null) {
            // A tool run from inside another belongs to the call that is open.
            ++self::$open['depth'];

            return null;
        }

        self::$open = [
            'depth' => 0,
            'tool' => $tool->getName(),
            'writes' => $writes,
            'simulate' => false,
            'id_shop' => (int) ($context['id_shop'] ?? Somcp::currentShopId()),
            'id_employee' => (int) ($context['id_employee'] ?? 0),
            'id_client' => (int) ($context['id_client'] ?? 0),
            'started' => microtime(true),
            'changes' => [],
            'emails' => 0,
            'halted' => '',
            'marker' => 0,
        ];
        if (!$writes) {
            return null;
        }

        try {
            self::setReady();
        } catch (Throwable $e) {
            // A journal that cannot be prepared must not stop the tool.
        }

        if (!$simulate) {
            return null;
        }

        $problem = self::simulationProblem($tool);
        if ($problem !== '') {
            self::$open = null;

            return SomcpTool::text('Nothing was run. ' . $problem, true);
        }

        $db = Db::getInstance();
        $db->execute('START TRANSACTION');
        // A row of its own inside the transaction: if it is still there after
        // the rollback, something committed on the way and the changes stayed.
        $db->insert('somcp_call', [
            'id_shop' => (int) self::$open['id_shop'],
            'id_employee' => (int) self::$open['id_employee'],
            'id_client' => (int) self::$open['id_client'],
            'tool' => pSQL(Tools::substr(self::$open['tool'], 0, 190)),
            'writes' => 1,
            'outcome' => 'marker',
        ]);
        self::$open['marker'] = (int) $db->Insert_ID();
        if (self::$open['marker'] <= 0) {
            // Without its row the rollback could not be checked afterwards.
            $db->execute('ROLLBACK');
            self::$open = null;

            return SomcpTool::text('Nothing was run. The simulation could not be prepared on this shop.', true);
        }
        self::$open['simulate'] = true;

        return null;
    }

    /**
     * Why this tool cannot be simulated on this shop, or '' when it can.
     */
    private static function simulationProblem(SomcpTool $tool): string
    {
        $described = $tool->describe();
        $readOnly = ($described['annotations']['readOnlyHint'] ?? false) === true;
        if (!self::simulable($tool->getName(), $tool->getRequiredScopes(), $tool->getFiles(), $readOnly)) {
            return 'This tool cannot be simulated: part of what it does is outside the database '
                . '(files, a cache, a module or a theme), and could not be taken back.';
        }
        if (defined('_PS_USE_SQL_SLAVE_') && _PS_USE_SQL_SLAVE_) {
            return 'A simulation is not available on a shop that reads from a replica of its database.';
        }
        $other = self::nonTransactionalTables();
        if ($other !== []) {
            return 'A simulation is not available on this shop: ' . count($other) . ' of its tables ('
                . implode(', ', array_slice($other, 0, 3)) . (count($other) > 3 ? '...' : '')
                . ') use a storage engine without transactions, so a change could not be taken back.';
        }

        return '';
    }

    /**
     * The tables of the shop a rollback would not reach.
     *
     * @return string[]
     */
    private static function nonTransactionalTables(): array
    {
        if (self::$engines === null) {
            self::$engines = [];
            $rows = Db::getInstance()->executeS(
                'SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = "BASE TABLE" AND ENGINE <> "InnoDB"
                   AND TABLE_NAME LIKE "' . pSQL(str_replace('_', '\\_', _DB_PREFIX_)) . '%"'
            );
            foreach (is_array($rows) ? $rows : [] as $row) {
                self::$engines[(string) $row['TABLE_NAME']] = true;
            }
        }

        return array_keys(self::$engines);
    }

    /**
     * Ends the watching: writes the line of the journal and what the call
     * replaced, or takes a simulation back and answers what it would have done.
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

        $open = self::$open;
        $outcome = SomcpTool::isInputRequired($result)
            ? self::OUTCOME_INPUT
            : (!empty($result['isError']) ? self::OUTCOME_ERROR : self::OUTCOME_DONE);

        try {
            // The values after, read while the watching is still on: what a
            // later undo compares the shop with.
            foreach ($open['changes'] as $key => $change) {
                if ($change['action'] !== self::DELETED) {
                    $open['changes'][$key]['after'] = self::stateOf($change['class'], $change['id']);
                }
            }
        } catch (Throwable $e) {
        }
        self::$open = null;

        if ($open['simulate']) {
            return self::closeSimulation($open, $result, $outcome);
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
     * @param array<string, mixed> $open
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private static function closeSimulation(array $open, array $result, string $outcome): array
    {
        $db = Db::getInstance();
        $db->execute('ROLLBACK');
        self::forgetWhatWasRead();

        $stayed = (bool) $db->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_call` WHERE `id_call` = ' . (int) $open['marker']
        );
        if ($stayed) {
            // Something committed on the way: the changes are in the shop.
            // Said plainly, and kept in the history so they can be undone.
            $db->delete('somcp_call', '`id_call` = ' . (int) $open['marker']);
            $idCall = 0;
            try {
                $idCall = self::record($open, $outcome);
            } catch (Throwable $e) {
            }
            SomcpLogger::log('simulation_failed', SomcpLogger::OUTCOME_FAILURE, $open['tool'], '', (int) $open['id_employee']);

            return SomcpTool::text(
                'The simulation could not be taken back: this call WAS applied to the shop. '
                . ($idCall > 0 ? 'It is call ' . $idCall . ' of the history, where it can be undone. ' : '')
                . 'The answer of the tool: ' . Tools::substr(SomcpTool::resultText($result), 0, 1500),
                true
            );
        }

        try {
            self::record(['changes' => []] + $open, self::OUTCOME_SIMULATED);
        } catch (Throwable $e) {
        }

        if ($outcome === self::OUTCOME_INPUT) {
            return SomcpTool::text('Nothing was changed. The tool asks for something before it can go on, '
                . 'which a simulation does not answer: run it without simulate.', true);
        }

        $would = [];
        foreach ($open['changes'] as $change) {
            $would[] = self::described($change);
        }
        $answer = [
            'simulated' => true,
            'note' => 'Nothing was changed. This is what the call would do; run it again without simulate to do it.',
            'would_succeed' => $outcome === self::OUTCOME_DONE && $open['halted'] === '',
            'changes' => $would,
            'emails_held_back' => (int) $open['emails'],
        ];
        if ($open['halted'] !== '') {
            $answer['stopped_at'] = $open['halted'];
            $answer['note'] .= ' The simulation stops at the first deletion: what a deletion removes besides the row '
                . '(pictures, files) cannot be taken back.';
        }
        if ($would === [] && $open['halted'] === '' && $outcome === self::OUTCOME_DONE) {
            $answer['note'] .= ' No change of an object was seen: this tool writes in a way the simulation '
                . 'does not describe, or the call changes nothing.';
        }
        $answer['tool_answer'] = Tools::substr(SomcpTool::resultText($result), 0, 3000);

        return SomcpTool::json($answer);
    }

    /**
     * After a rollback PHP still holds what it read inside the transaction.
     * Dropped, so that a later tool of the same request (the built-in
     * assistant runs several) reads the shop as it is.
     */
    private static function forgetWhatWasRead(): void
    {
        try {
            Cache::clean('*');
            if (method_exists('Cache', 'clear')) {
                Cache::clear();
            }
            if (defined('_PS_CACHE_ENABLED_') && _PS_CACHE_ENABLED_) {
                Cache::getInstance()->flush();
            }
            Configuration::loadConfiguration();
        } catch (Throwable $e) {
        }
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

        $db = Db::getInstance();
        $db->insert('somcp_call', [
            'id_shop' => (int) $open['id_shop'],
            'id_employee' => (int) $open['id_employee'],
            'id_client' => (int) $open['id_client'],
            'tool' => pSQL(Tools::substr((string) $open['tool'], 0, 190)),
            'writes' => (int) $open['writes'],
            'outcome' => pSQL($outcome),
            'changes' => count($open['changes']),
            'duration_ms' => (int) round((microtime(true) - (float) $open['started']) * 1000),
        ]);
        $idCall = (int) $db->Insert_ID();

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
     * An object was added while a tool runs.
     */
    public static function added(ObjectModel $object): void
    {
        if (self::$open === null || !self::$open['writes'] || (int) $object->id <= 0) {
            return;
        }
        $class = get_class($object);
        $key = $class . '#' . (int) $object->id;
        if (!isset(self::$open['changes'][$key]) && count(self::$open['changes']) < self::MAX_CHANGES * 2) {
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
        $class = get_class($object);
        $key = $class . '#' . (int) $object->id;
        // Only the first time: the values before the call, not between two
        // writes of the same call. An object the call added stays an addition.
        if (isset(self::$open['changes'][$key]) || count(self::$open['changes']) >= self::MAX_CHANGES * 2) {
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
     * An object is about to be deleted. In a simulation the deletion is
     * stopped here, before PrestaShop removes the files that go with the row.
     */
    public static function deleting(ObjectModel $object): void
    {
        if ($object instanceof Customer && (int) $object->id > 0) {
            // Whoever deletes a customer, what the history kept of them goes.
            self::forgetCustomer((int) $object->id);
        }
        if (self::$open === null || !self::$open['writes'] || (int) $object->id <= 0) {
            return;
        }
        $class = get_class($object);
        $key = $class . '#' . (int) $object->id;
        $before = self::stateOf($class, (int) $object->id);
        if (isset(self::$open['changes'][$key]) && self::$open['changes'][$key]['action'] === self::ADDED) {
            // Added then deleted by the same call: nothing is left of it.
            if (!self::$open['simulate']) {
                unset(self::$open['changes'][$key]);

                return;
            }
        } else {
            self::$open['changes'][$key] = [
                'class' => $class,
                'id' => (int) $object->id,
                'action' => self::DELETED,
                'before' => self::$open['changes'][$key]['before'] ?? $before,
            ];
        }
        if (self::$open['simulate']) {
            self::$open['halted'] = self::label($class, (int) $object->id, $before);

            throw new SomcpSimulationHalt('simulation stops at a deletion');
        }
    }

    /**
     * An e-mail is about to leave. Held back during a simulation.
     *
     * @return bool|null false to hold it back
     */
    public static function mailing(): ?bool
    {
        if (self::$open === null || !self::$open['simulate']) {
            return null;
        }
        ++self::$open['emails'];

        return false;
    }

    /**
     * Whether a simulation is running: what a tool reads to leave alone the
     * part of its work no rollback takes back.
     */
    public static function simulating(): bool
    {
        return self::$open !== null && self::$open['simulate'];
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
            if (!class_exists($class) || !is_subclass_of($class, 'ObjectModel')) {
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

    private static function isSecret(string $field): bool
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
            if ($field === 'date_upd' || $field === 'indexed') {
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
     * @param array<string, mixed>|null $state
     */
    private static function label(string $class, int $id, ?array $state): string
    {
        $name = self::nameIn($state ?? []);

        return $class . ' ' . $id . ($name !== '' ? ' (' . $name . ')' : '');
    }

    /**
     * The calls of the journal, the most recent first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function calls(int $idShop, int $idEmployee, bool $everyone, bool $writesOnly, int $limit, int $offset): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.*, (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_change` x
                           WHERE x.`id_call` = c.`id_call` AND x.`undone_at` IS NOT NULL) AS undone
             FROM `' . _DB_PREFIX_ . 'somcp_call` c
             WHERE c.`id_shop` = ' . $idShop . ' AND c.`outcome` <> "marker"'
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
             WHERE c.`id_shop` = ' . $idShop . ' AND c.`outcome` <> "marker"'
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
             WHERE `id_call` = ' . $idCall . ' AND `id_shop` = ' . $idShop . ' AND `outcome` <> "marker"'
        );

        return is_array($row) ? $row : null;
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
        $label = $class . ' ' . (int) $change['id'];
        if ($change['undone_at'] !== null) {
            return $label . ': already undone';
        }
        foreach (self::FACTS as $fact) {
            if (strpos($class, $fact) === 0) {
                return $label . ': an order, a payment, a message or a movement is not undone';
            }
        }
        if (!class_exists($class) || !is_subclass_of($class, 'ObjectModel')) {
            return $label . ': this kind of object is no longer known to the shop';
        }
        $current = self::stateOf($class, (int) $change['id']);

        if ($change['action'] === self::DELETED) {
            if (!in_array($class, self::RESTORED, true)) {
                return $label . ': a deletion of this kind removes more than the history kept, and is not put back';
            }
            if (!is_array($change['before'])) {
                return $label . ': its values were not kept';
            }

            return $current === null ? '' : $label . ': an object with this identifier exists again';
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

        if ($change['action'] === self::ADDED) {
            $object = new $class($id);
            $done = Validate::isLoadedObject($object) && (bool) $object->delete();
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
            foreach (self::moved((array) $change['before'], (array) $change['after']) as $field) {
                if (property_exists($object, $field) && array_key_exists($field, (array) $change['before'])) {
                    $object->{$field} = $change['before'][$field];
                }
            }
            $done = (bool) $object->update();
        }

        if ($done) {
            Db::getInstance()->update('somcp_change', ['undone_at' => date('Y-m-d H:i:s')], '`id_change` = ' . (int) $change['id_change']);
        }

        return $done;
    }

    /**
     * Removes what the history kept of a customer and of their addresses.
     */
    public static function forgetCustomer(int $idCustomer): void
    {
        try {
            $db = Db::getInstance();
            $table = _DB_PREFIX_ . 'somcp_change';
            $db->execute('DELETE FROM `' . $table . '` WHERE `object_class` = "Customer" AND `id_object` = ' . $idCustomer);
            $rows = $db->executeS('SELECT `id_change`, `state_before`, `state_after` FROM `' . $table . '` WHERE `object_class` = "Address"');
            foreach (is_array($rows) ? $rows : [] as $row) {
                foreach (['state_before', 'state_after'] as $column) {
                    $state = $row[$column] === null ? null : json_decode((string) $row[$column], true);
                    if (is_array($state) && (int) ($state['id_customer'] ?? 0) === $idCustomer) {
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
    }

    /**
     * Removes the settings the history keeps, when the module is uninstalled.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::READY);
        Configuration::deleteByName(self::PURGED_AT);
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
    }
}

/**
 * Stops a simulation at the first deletion. Not an error of the tool.
 */
class SomcpSimulationHalt extends RuntimeException
{
}

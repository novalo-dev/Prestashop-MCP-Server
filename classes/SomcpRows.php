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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The rows a call writes without an object of PrestaShop: a tool, the core
 * or another module that sends its own INSERT, UPDATE or DELETE.
 *
 * The object hooks see what goes through ObjectModel and nothing else, and
 * half of what a shop stores is written beside it: the shops of a feature,
 * the groups of a category, a line of configuration of a module. This class
 * reads each write statement SomcpWatchedDb hands it, finds the rows it is
 * about to touch and hands them to the history, which can then show them
 * and put them back like the rest.
 *
 * It reads statements, it never rewrites one: what it cannot read for sure
 * (several tables, a row built from another query) is kept as a statement
 * the history saw and cannot undo, and the call says so.
 */
class SomcpRows
{
    /** The start of the class name a row is kept under in the history. */
    public const ROW = 'row:';

    /** The same for a statement that was seen and could not be read row by row. */
    public const STATEMENT = 'statement:';

    /**
     * What a call wrote past the changes the history keeps for one call:
     * seen, not kept. An undo leaves this line as it leaves a trace, and it
     * says what is not put back.
     */
    public const BEYOND = 'statement:beyond';

    /** @var string What the line of BEYOND says, to the assistant and, translated, on the page. */
    public const NOT_KEPT = 'the call changed more than the history keeps for one call: what it wrote past that was not kept, and an undo does not put it back. Put it back by hand or from a backup';

    /** Rows read for one statement, at most: beyond, the statement is kept whole. */
    private const MAX_ROWS = 200;

    /** Rows of a table read whole around a statement that is not read row by row, at most. */
    private const MAX_SNAPSHOT = 2000;

    /**
     * @var string[] Tables PrestaShop fills by itself from the others (an
     *               index, a cache, the visits): never a change of a call.
     *               Without the prefix, read as the start of the name
     */
    private const DERIVED = [
        'search_index', 'search_word', 'layered_price_index', 'layered_product_attribute', 'layered_filter_block',
        'smarty_', 'connections', 'page_viewed', 'pagenotfound', 'statssearch', 'log', 'guest', 'somcp_',
        'tag_count',
    ];

    /**
     * @var string[] Tables that hold the record of something that happened,
     *               as SomcpHistory::TRACES does for the objects: an e-mail
     *               that left, a sign-in. Seen, shown, left where they are by
     *               an undo and never in its way. Whole names
     */
    private const TRACES = ['mail', 'employee_session', 'customer_session'];

    /** What the name of a setting says when its value is one the history never keeps. */
    private const SECRET_NAME = '/pass|pwd|secret|token|key|salt|hash|sign|credential|auth|iban|bic/i';

    /** @var array<string, array{key: string[], auto: string, columns: string[], whole: bool}> the key of each table read so far */
    private static $keys = [];

    /**
     * Whether a class name of the history is a row or a statement of this class.
     */
    public static function is(string $class): bool
    {
        return strpos($class, self::ROW) === 0 || strpos($class, self::STATEMENT) === 0;
    }

    /**
     * A statement without what it carries: the words of its texts go, its
     * shape stays. What is kept of a statement the history could not read,
     * so that no name or address is copied with it.
     */
    public static function shape(string $sql): string
    {
        $shape = (string) preg_replace('/\b\d+\b/', 'N', (string) preg_replace('/\s+/', ' ', trim(self::mask($sql))));

        return Tools::substr($shape, 0, 300);
    }

    /**
     * Reads a write statement before it runs.
     *
     * @return array<string, mixed>|null what after() needs, or null when the
     *                                   statement is not a write to watch
     */
    public static function before(Db $db, string $sql): ?array
    {
        $verb = self::verb($sql);
        if (!in_array($verb, ['INSERT', 'REPLACE', 'UPDATE', 'DELETE', 'TRUNCATE', 'ALTER', 'DROP', 'RENAME'], true)) {
            return null;
        }
        $masked = self::mask($sql);
        try {
            if ($verb === 'UPDATE') {
                $watch = self::beforeUpdate($db, $sql, $masked);
            } elseif ($verb === 'DELETE') {
                $watch = self::beforeDelete($db, $sql, $masked);
            } elseif ($verb === 'INSERT' || $verb === 'REPLACE') {
                $watch = self::beforeInsert($db, $sql, $masked);
            } elseif ($verb !== 'TRUNCATE') {
                // The shape of a table changed: nothing a row tells.
                return ['kind' => 'statement', 'sql' => $sql];
            } else {
                $watch = null;
            }

            // Not read row by row: the tables it names are read whole, when
            // they are small enough for that.
            $watch = $watch ?? self::snapshot($db, $sql, self::tablesIn($masked));
        } catch (Throwable $e) {
            // The statement is the tool's: reading it must never stop it.
            $watch = ['kind' => 'statement', 'sql' => $sql];
        }
        // Not read, because it writes the rows of a table the shop does not
        // have: it writes nothing. PrestaShop 9.2 empties the `_extra` table
        // of every object it deletes, whether a module ever created it or not.
        if ($watch['kind'] === 'statement' && self::missing($db, self::tablesIn($masked))) {
            return ['kind' => 'skip'];
        }

        return $watch;
    }

    /**
     * Whether one of the tables a statement writes is not in the database.
     *
     * @param string[] $tables
     */
    private static function missing(Db $db, array $tables): bool
    {
        try {
            foreach ($tables as $table) {
                // Asked of the catalogue: LIKE would read the _ of a name as any letter.
                if (!$db->getValue(
                    'SELECT 1 FROM `information_schema`.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'' . pSQL($table) . '\'',
                    false
                )) {
                    return true;
                }
            }
        } catch (Throwable $e) {
        }

        return false;
    }

    /**
     * Reads the rows again once the statement ran, and hands them over.
     *
     * @param array<string, mixed> $watch
     */
    public static function after(Db $db, array $watch, int $insertId, int $affected): void
    {
        try {
            if ($watch['kind'] === 'skip') {
                return;
            }
            if ($watch['kind'] === 'statement') {
                SomcpHistory::noteStatement(self::shape((string) $watch['sql']));

                return;
            }
            if ($watch['kind'] === 'rows') {
                foreach ($watch['targets'] as $target) {
                    $key = self::keyOf($db, $target['table'])['key'];
                    foreach ($target['rows'] as $row) {
                        $where = self::pick($row, $key);
                        SomcpHistory::noteRow($target['table'], $where, $row, self::rowAt($db, $target['table'], $where));
                    }
                }

                return;
            }
            if ($watch['kind'] === 'snapshot') {
                foreach ($watch['tables'] as $table => $before) {
                    $after = self::allRows($db, $table);
                    if ($after === null) {
                        SomcpHistory::noteStatement(self::shape((string) $watch['sql']));
                        continue;
                    }
                    $key = self::keyOf($db, $table)['key'];
                    foreach ($before + $after as $name => $row) {
                        if (($before[$name] ?? null) !== ($after[$name] ?? null)) {
                            SomcpHistory::noteRow($table, self::pick($row, $key), $before[$name] ?? null, $after[$name] ?? null);
                        }
                    }
                }

                return;
            }
            // An insertion: by the keys the statement gave, or by the
            // identifiers MySQL just handed out.
            $table = (string) $watch['table'];
            $key = self::keyOf($db, $table);
            if ($watch['keys'] !== null) {
                foreach ($watch['keys'] as $i => $where) {
                    SomcpHistory::noteRow($table, $where, $watch['rows'][$i], self::rowAt($db, $table, $where));
                }

                return;
            }
            if ($key['auto'] !== '' && $insertId > 0 && $affected > 0 && $affected <= self::MAX_ROWS) {
                for ($id = $insertId; $id < $insertId + $affected; ++$id) {
                    $where = [$key['auto'] => (string) $id];
                    $row = self::rowAt($db, $table, $where);
                    if ($row !== null) {
                        SomcpHistory::noteRow($table, $where, null, $row);
                    }
                }

                return;
            }
            if ($affected > 0) {
                SomcpHistory::noteStatement(self::shape((string) $watch['sql']));
            }
        } catch (Throwable $e) {
            SomcpHistory::noteStatement(self::shape((string) ($watch['sql'] ?? '')));
        }
    }

    /**
     * UPDATE over one table or several joined: the rows of each table the
     * SET names, read with the statement's own tables and conditions.
     *
     * @return array<string, mixed>|null null when it is not read row by row
     */
    private static function beforeUpdate(Db $db, string $sql, string $masked): ?array
    {
        if (!preg_match('/^\s*UPDATE\s+(?:LOW_PRIORITY\s+|IGNORE\s+)*/i', $masked, $m)) {
            return null;
        }
        $from = strlen($m[0]);
        $set = self::topLevel($masked, 'SET', $from);
        if ($set < 0) {
            return null;
        }
        $where = self::topLevel($masked, 'WHERE', $set);
        $end = $where < 0 ? self::firstOf($masked, ['ORDER', 'LIMIT'], $set) : $where;
        $tables = self::aliases(substr($masked, $from, $set - $from));
        if ($tables === []) {
            return null;
        }
        // The tables written: the ones a column of the SET is named under.
        $written = [];
        foreach (self::split(substr($masked, $set + 3, ($end < 0 ? strlen($masked) : $end) - $set - 3)) as $assignment) {
            if (!preg_match('/^\s*(?:`?(\w+)`?\s*\.\s*)?`?\w+`?\s*=/', $assignment, $a)) {
                return null;
            }
            $alias = $a[1] ?? '';
            if ($alias === '') {
                if (count($tables) > 1) {
                    return null;
                }
                $alias = (string) array_key_first($tables);
            }
            if (!isset($tables[$alias])) {
                return null;
            }
            $written[$alias] = $tables[$alias];
        }

        foreach ($written as $table) {
            if (self::keyOf($db, $table)['whole']) {
                // Without a key an updated row cannot be found again.
                return null;
            }
        }

        return self::rowsBefore($db, $sql, $written, substr($sql, $from, $set - $from), $end < 0 ? '' : substr($sql, $end), count($tables) === 1);
    }

    /**
     * DELETE from one table, or from the tables named before FROM.
     *
     * @return array<string, mixed>|null
     */
    private static function beforeDelete(Db $db, string $sql, string $masked): ?array
    {
        if (!preg_match('/^\s*DELETE\s+(?:LOW_PRIORITY\s+|QUICK\s+|IGNORE\s+)*/i', $masked, $m)) {
            return null;
        }
        $start = strlen($m[0]);
        $from = self::topLevel($masked, 'FROM', $start);
        if ($from < 0) {
            return null;
        }
        $end = self::firstOf($masked, ['WHERE', 'ORDER', 'LIMIT'], $from);
        $expression = substr($sql, $from + 4, ($end < 0 ? strlen($sql) : $end) - $from - 4);
        $tables = self::aliases(substr($masked, $from + 4, ($end < 0 ? strlen($masked) : $end) - $from - 4));
        if ($tables === []) {
            return null;
        }
        $named = trim(substr($masked, $start, $from - $start));
        $deleted = [];
        if ($named === '') {
            if (count($tables) > 1) {
                return null;
            }
            $deleted = $tables;
        } else {
            foreach (explode(',', $named) as $alias) {
                $alias = trim(str_replace('.*', '', $alias), " \t\n\r`");
                if (!isset($tables[$alias])) {
                    return null;
                }
                $deleted[$alias] = $tables[$alias];
            }
        }

        return self::rowsBefore($db, $sql, $deleted, $expression, $end < 0 ? '' : rtrim(substr($sql, $end), "; \t\n\r"), count($tables) === 1);
    }

    /**
     * The rows an UPDATE or a DELETE is about to touch, table by table.
     *
     * @param array<string, string> $targets alias => table
     * @param string $expression the tables of the statement, as it joins them
     * @param string $tail its conditions, from WHERE on
     *
     * @return array<string, mixed>|null
     */
    private static function rowsBefore(Db $db, string $sql, array $targets, string $expression, string $tail, bool $alone): ?array
    {
        $tail = rtrim(trim($tail), ';');
        // PrestaShop ends most of its updates with LIMIT 1. Which rows a
        // LIMIT keeps is MySQL's choice: the rows are only known for sure
        // when no more of them match than the limit allows.
        $most = self::MAX_ROWS;
        $limit = self::topLevel(self::mask($tail), 'LIMIT', 0);
        if ($limit >= 0) {
            if (!$alone || !preg_match('/^LIMIT\s+(\d+)\s*$/i', substr($tail, $limit), $m)) {
                return null;
            }
            $most = min($most, (int) $m[1]);
            $tail = substr($tail, 0, $limit);
        }

        $read = [];
        foreach ($targets as $alias => $table) {
            if (self::derived($table)) {
                continue;
            }
            $rows = $db->executeS(
                'SELECT DISTINCT `' . bqSQL((string) $alias) . '`.* FROM ' . $expression . ' ' . $tail . ' LIMIT ' . ($most + 1),
                true,
                false
            );
            if (!is_array($rows) || count($rows) > $most) {
                return null;
            }
            $read[] = ['table' => $table, 'rows' => $rows];
        }

        return $read === [] ? ['kind' => 'skip'] : ['kind' => 'rows', 'sql' => $sql, 'targets' => $read];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function beforeInsert(Db $db, string $sql, string $masked): ?array
    {
        if (!preg_match('/^\s*(?:INSERT|REPLACE)\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+|IGNORE\s+)*(?:INTO\s+)?`?(\w+)`?\s*/i', $masked, $m)) {
            return null;
        }
        $table = $m[1];
        if (self::derived($table)) {
            return ['kind' => 'skip'];
        }
        $rest = strlen($m[0]);
        $tuples = null;
        if (preg_match('/\G\(([^()]*)\)\s*VALUES?\s*(?=\()/i', $masked, $list, 0, $rest)) {
            $columns = array_map(static function (string $column): string {
                return trim($column, " \t\n\r`");
            }, explode(',', $list[1]));
            $tuples = self::tuples($sql, $masked, $rest + strlen($list[0]));
        } elseif (preg_match('/\GSET\s/i', $masked, $list, 0, $rest)) {
            // INSERT INTO t SET a = 1, b = 2: one row, written another way.
            $columns = [];
            $tuple = [];
            $end = self::topLevel($masked, 'ON', $rest);
            $length = ($end < 0 ? strlen($sql) : $end) - $rest - 3;
            foreach (self::split(substr($masked, $rest + 3, $length), substr($sql, $rest + 3, $length)) as $assignment) {
                if (!preg_match('/^\s*`?(\w+)`?\s*=(.*)$/s', $assignment, $a)) {
                    return null;
                }
                $columns[] = $a[1];
                $tuple[] = self::literal(trim($a[2], "; \t\n\r"));
            }
            $tuples = [$tuple];
        } else {
            // Rows that come from another query.
            return null;
        }

        $key = self::keyOf($db, $table);
        $keys = null;
        if (array_diff($key['key'], $columns) === []) {
            $keys = [];
            foreach ($tuples as $tuple) {
                $where = [];
                foreach ($key['key'] as $column) {
                    $at = array_search($column, $columns, true);
                    // NULL is a value here: only a missing one is unknown.
                    $value = $at !== false && array_key_exists($at, $tuple) ? $tuple[$at] : false;
                    if ($value === false || ($value === null && !$key['whole']) || ($column === $key['auto'] && (int) $value === 0)) {
                        // An expression, or the identifier left to MySQL.
                        $keys = null;
                        break 2;
                    }
                    $where[$column] = $value === null ? null : (string) $value;
                }
                $keys[] = $where;
                if (count($keys) > self::MAX_ROWS) {
                    return null;
                }
            }
        }
        if ($keys === null && $key['auto'] === '') {
            return null;
        }
        $rows = [];
        foreach ($keys ?? [] as $where) {
            // The row is there already when the statement replaces it. In a
            // table without a key a row like it is another row.
            $rows[] = $key['whole'] ? null : self::rowAt($db, $table, $where);
        }

        return ['kind' => 'insert', 'sql' => $sql, 'table' => $table, 'keys' => $keys, 'rows' => $rows];
    }

    /**
     * The tables a statement names, read whole before it runs.
     *
     * @param string[] $tables
     *
     * @return array<string, mixed>
     */
    private static function snapshot(Db $db, string $sql, array $tables): array
    {
        if ($tables === []) {
            return ['kind' => 'statement', 'sql' => $sql];
        }
        $read = [];
        foreach ($tables as $table) {
            if (self::derived($table)) {
                continue;
            }
            $rows = self::allRows($db, $table);
            if ($rows === null) {
                return ['kind' => 'statement', 'sql' => $sql];
            }
            $read[$table] = $rows;
        }

        return $read === [] ? ['kind' => 'skip'] : ['kind' => 'snapshot', 'sql' => $sql, 'tables' => $read];
    }

    /**
     * Every row of a small table, by its key.
     *
     * @return array<string, array<string, mixed>>|null null when the table is too large to read whole
     */
    private static function allRows(Db $db, string $table): ?array
    {
        $rows = $db->executeS('SELECT * FROM `' . bqSQL($table) . '` LIMIT ' . (self::MAX_SNAPSHOT + 1), true, false);
        if (!is_array($rows) || count($rows) > self::MAX_SNAPSHOT) {
            return null;
        }
        $key = self::keyOf($db, $table)['key'];
        $named = [];
        foreach ($rows as $row) {
            $name = (string) json_encode(self::pick($row, $key));
            if (isset($named[$name])) {
                // Two rows alike in a table without a key: not told apart.
                return null;
            }
            $named[$name] = $row;
        }

        return $named;
    }

    /**
     * The tables of the shop a statement names, in the order it names them.
     *
     * @return string[]
     */
    private static function tablesIn(string $masked): array
    {
        preg_match_all('/(?<![\w.])`?(' . preg_quote(_DB_PREFIX_, '/') . '\w+)`?/', $masked, $m);
        $verb = self::verb($masked);
        $tables = array_values(array_unique($m[1]));

        // Only the first is written by an INSERT, a REPLACE or a TRUNCATE:
        // the others are where its rows come from.
        return in_array($verb, ['UPDATE', 'DELETE'], true) ? $tables : array_slice($tables, 0, 1);
    }

    /**
     * The tables of a FROM or of an UPDATE, each under the name the
     * statement calls it by.
     *
     * @return array<string, string> alias => table
     */
    private static function aliases(string $expression): array
    {
        if (preg_match('/\(\s*SELECT\b/i', $expression)) {
            // A table built from a query has no rows of its own to read.
            return [];
        }
        // What stands between parentheses is a condition, never a table.
        do {
            $expression = (string) preg_replace('/\([^()]*\)/', ' ', $expression, -1, $removed);
        } while ($removed > 0);
        $words = 'ON|USING|INNER|LEFT|RIGHT|JOIN|CROSS|STRAIGHT_JOIN|NATURAL|OUTER|SET|WHERE';
        preg_match_all(
            '/(?:^|\bJOIN\b|,)\s*`?(\w+)`?(?:\s+(?:AS\s+)?`?(?!(?:' . $words . ')\b)(\w+)`?)?/i',
            $expression,
            $m,
            PREG_SET_ORDER
        );
        $tables = [];
        foreach ($m as $found) {
            $tables[$found[2] ?? $found[1]] = $found[1];
        }

        return $tables;
    }

    /**
     * The parts of a list separated by commas outside every parenthesis.
     *
     * @param string|null $original the same text with its values, cut at the same places
     *
     * @return string[]
     */
    private static function split(string $masked, ?string $original = null): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        $length = strlen($masked);
        for ($i = 0; $i <= $length; ++$i) {
            $char = $i < $length ? $masked[$i] : ',';
            if ($char === '(') {
                ++$depth;
            } elseif ($char === ')') {
                --$depth;
            } elseif ($char === ',' && ($depth === 0 || $i === $length)) {
                $parts[] = substr($original ?? $masked, $start, $i - $start);
                $start = $i + 1;
            }
        }

        return $parts;
    }

    /**
     * Where the first of several words of SQL stands outside every parenthesis, or -1.
     *
     * @param string[] $words
     */
    private static function firstOf(string $masked, array $words, int $from): int
    {
        $first = -1;
        foreach ($words as $word) {
            $at = self::topLevel($masked, $word, $from);
            if ($at >= 0 && ($first < 0 || $at < $first)) {
                $first = $at;
            }
        }

        return $first;
    }

    /**
     * The rows of a VALUES list, value by value: a text, a number, null for
     * NULL and false for anything worked out by MySQL.
     *
     * @return array<int, array<int, string|false|null>>
     */
    private static function tuples(string $sql, string $masked, int $from): array
    {
        $tuples = [];
        $length = strlen($masked);
        $depth = 0;
        $start = 0;
        $tuple = [];
        for ($i = $from; $i < $length; ++$i) {
            $char = $masked[$i];
            if ($char === '(') {
                if (++$depth === 1) {
                    $start = $i + 1;
                    $tuple = [];
                }
            } elseif ($char === ')' || ($char === ',' && $depth === 1)) {
                if ($depth === 1) {
                    $tuple[] = self::literal(trim(substr($sql, $start, $i - $start)));
                    $start = $i + 1;
                }
                if ($char === ')' && --$depth === 0) {
                    $tuples[] = $tuple;
                }
            } elseif ($depth === 0 && $char !== ',' && trim($char) !== '') {
                // ON DUPLICATE KEY UPDATE, or anything else after the list.
                break;
            }
        }

        return $tuples;
    }

    /**
     * @return string|false|null
     */
    private static function literal(string $value)
    {
        if (strcasecmp($value, 'NULL') === 0) {
            return null;
        }
        if (is_numeric($value)) {
            return $value;
        }
        $quote = $value[0] ?? '';
        if (($quote === "'" || $quote === '"') && strlen($value) >= 2 && substr($value, -1) === $quote
            && trim(self::mask($value), $quote . ' ') === '') {
            return strtr(str_replace($quote . $quote, $quote, substr($value, 1, -1)), [
                '\\\\' => '\\', "\\'" => "'", '\\"' => '"', '\\n' => "\n", '\\r' => "\r", '\\0' => "\0", '\\Z' => "\x1a",
            ]);
        }

        return false;
    }

    /**
     * Whether the rows of this table are the record of something that
     * happened, which an undo leaves in place.
     */
    public static function isTrace(string $class): bool
    {
        return strpos($class, self::ROW) === 0 && in_array(substr($class, strlen(self::ROW)), self::TRACES, true);
    }

    /**
     * Why a row or a statement of a call cannot be undone, or ''.
     *
     * @param array<string, mixed> $change
     */
    public static function obstacle(array $change): string
    {
        $class = (string) $change['class'];
        if ($class === self::BEYOND) {
            // Nothing to undo and nothing in the way: an undo leaves it.
            return '';
        }
        if (strpos($class, self::STATEMENT) === 0) {
            return 'a statement the history saw without its rows, and cannot put back: ' . substr($class, strlen(self::STATEMENT));
        }
        $table = substr($class, strlen(self::ROW));
        $before = is_array($change['before']) ? $change['before'] : null;
        $after = is_array($change['after']) ? $change['after'] : null;
        $state = $after ?? $before ?? [];
        $db = Db::getInstance();
        $key = self::keyOf($db, _DB_PREFIX_ . $table);
        $where = self::pick($state, $key['key']);
        $label = 'row of ' . $table . ' ' . json_encode($where);

        if ($change['undone_at'] !== null) {
            return $label . ': already undone';
        }
        if ($key['key'] === [] || count($where) !== count($key['key'])) {
            return $label . ': its table has no key to find it again by';
        }
        if ($key['whole']) {
            $label = 'row of ' . $table;
        }
        $current = self::kept(self::rowAt($db, _DB_PREFIX_ . $table, $where));

        if ($change['action'] === SomcpHistory::DELETED) {
            if ($current !== null && !$key['whole']) {
                return $label . ': a row with this key exists again';
            }
            foreach (self::columns($db, _DB_PREFIX_ . $table) as $column) {
                if (!array_key_exists($column, (array) $before)) {
                    return $label . ': it held a value the history never keeps (' . $column . ')';
                }
            }

            return '';
        }
        if ($current === null) {
            return $label . ': it no longer exists';
        }
        $moved = [];
        foreach ((array) $after as $column => $value) {
            if (in_array($column, SomcpHistory::DERIVED, true)) {
                continue;
            }
            $changedByCall = $change['action'] === SomcpHistory::ADDED || !array_key_exists($column, (array) $before) || $before[$column] !== $value;
            if ($changedByCall && array_key_exists($column, $current) && $current[$column] !== $value) {
                $moved[] = (string) $column;
            }
        }

        return $moved === [] ? '' : $label . ': changed since (' . implode(', ', array_slice($moved, 0, 5)) . ')';
    }

    /**
     * The row of a change as the shop holds it now, or null when it is gone.
     *
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>|null
     */
    public static function current(array $change): ?array
    {
        // A statement kept without its rows has no row to read: taken for a
        // table, its text raised an error that failed the undo of any other
        // change of the same call.
        if (strpos((string) $change['class'], self::ROW) !== 0) {
            return null;
        }
        $table = _DB_PREFIX_ . substr((string) $change['class'], strlen(self::ROW));
        $db = Db::getInstance();
        $state = (array) ($change['after'] ?? $change['before']);

        return self::kept(self::rowAt($db, $table, self::pick($state, self::keyOf($db, $table)['key'])));
    }

    /**
     * Puts one row back. obstacle() was asked first.
     *
     * @param array<string, mixed> $change
     */
    public static function undo(array $change): bool
    {
        $table = _DB_PREFIX_ . substr((string) $change['class'], strlen(self::ROW));
        $before = (array) $change['before'];
        $after = (array) $change['after'];
        $db = Db::getInstance();
        $key = self::keyOf($db, $table);

        $insert = 'INSERT INTO `' . bqSQL($table) . '` (`' . implode('`, `', array_map('bqSQL', array_keys($before))) . '`) VALUES ('
            . implode(', ', array_map([self::class, 'quoted'], $before)) . ')';
        if ($change['action'] === SomcpHistory::DELETED) {
            return (bool) $db->execute($insert);
        }
        $where = self::where(self::pick($after, $key['key']));
        if ($change['action'] === SomcpHistory::UPDATED && self::rowAt($db, $table, self::pick($after, $key['key'])) === null) {
            // Gone since obstacle() saw it: putting an object of the same
            // call back made PrestaShop or a module drop its rows. A row
            // that held a value the history never keeps is not written
            // again without it.
            return count($before) === count(self::columns($db, $table)) && (bool) $db->execute($insert);
        }
        if ($change['action'] === SomcpHistory::ADDED) {
            return (bool) $db->execute('DELETE FROM `' . bqSQL($table) . '` WHERE ' . $where . ' LIMIT 1');
        }
        $set = [];
        foreach ($before as $column => $value) {
            if (array_key_exists($column, $after) && $after[$column] !== $value) {
                $set[] = '`' . bqSQL((string) $column) . '` = ' . self::quoted($value);
            }
        }

        return $set === [] || (bool) $db->execute('UPDATE `' . bqSQL($table) . '` SET ' . implode(', ', $set) . ' WHERE ' . $where);
    }

    /**
     * A row or a statement as the history shows it.
     *
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    public static function described(array $change): array
    {
        $class = (string) $change['class'];
        if ($class === self::BEYOND) {
            return ['statement' => 'more changes than the history keeps for one call', 'action' => 'not kept', 'not_kept' => self::NOT_KEPT];
        }
        if (strpos($class, self::STATEMENT) === 0) {
            return ['statement' => substr($class, strlen(self::STATEMENT)), 'action' => 'not read row by row'];
        }
        $table = substr($class, strlen(self::ROW));
        $before = is_array($change['before'] ?? null) ? $change['before'] : [];
        $after = is_array($change['after'] ?? null) ? $change['after'] : [];
        $key = self::keyOf(Db::getInstance(), _DB_PREFIX_ . $table);
        $line = [
            'row_of' => $table,
            'key' => $key['whole'] ? [] : self::pick($after ?: $before, $key['key']),
            'action' => (string) $change['action'],
        ];
        $name = ($after ?: $before)['name'] ?? null;
        if (is_string($name) && $name !== '') {
            $line['name'] = self::shown($name);
        }
        if ($change['action'] === SomcpHistory::UPDATED) {
            $fields = [];
            foreach ($after as $column => $value) {
                if (in_array($column, SomcpHistory::DERIVED, true)) {
                    continue;
                }
                if (array_key_exists($column, $before) && $before[$column] !== $value) {
                    $fields[$column] = ['from' => self::shown($before[$column]), 'to' => self::shown($value)];
                }
            }
            $line['fields'] = $fields;
        } else {
            $line['values'] = array_map([self::class, 'shown'], $key['whole'] ? ($after ?: $before) : array_diff_key($after ?: $before, array_flip($key['key'])));
        }

        return $line;
    }

    /**
     * The rows a call wrote that one of its objects already tells: the row
     * of a product, of its texts and of its shops is the product.
     *
     * @param array<string, array<string, mixed>> $changes
     *
     * @return array<string, array<string, mixed>>
     */
    public static function withoutObjects(array $changes): array
    {
        $told = [];
        foreach ($changes as $change) {
            $class = (string) $change['class'];
            if (self::is($class) || !class_exists($class) || !is_subclass_of($class, 'ObjectModel')) {
                continue;
            }
            // The rows of an object that was deleted are what it is put
            // back from: they stay beside it.
            if ($change['action'] === SomcpHistory::DELETED && SomcpHistory::putBackByRows($class)) {
                continue;
            }
            $definition = ObjectModel::getDefinition($class);
            foreach (['', '_lang', '_shop'] as $suffix) {
                $told[(string) $definition['table'] . $suffix][(string) $definition['primary']][(int) $change['id']] = true;
            }
        }
        foreach ($changes as $name => $change) {
            if (strpos((string) $change['class'], self::ROW) !== 0) {
                continue;
            }
            $table = substr((string) $change['class'], strlen(self::ROW));
            $row = (array) ($change['after'] ?? $change['before']);
            foreach ($told[$table] ?? [] as $primary => $ids) {
                if (isset($row[$primary], $ids[(int) $row[$primary]])) {
                    // The row of the object itself, written before the
                    // object was saved: PrestaShop copies an object with a
                    // statement of its own (a tax rules group in use is
                    // copied when it is edited), then saves the copy. The
                    // call made that object, whatever its hook said.
                    foreach ($changes as $object => $told_by) {
                        if ($change['action'] === SomcpHistory::ADDED && $told_by['action'] === SomcpHistory::UPDATED
                            && (int) $told_by['id'] === (int) $row[$primary] && !self::is((string) $told_by['class'])
                            && class_exists((string) $told_by['class'])
                            && (string) ObjectModel::getDefinition((string) $told_by['class'])['table'] === $table) {
                            $changes[$object]['action'] = SomcpHistory::ADDED;
                            $changes[$object]['before'] = null;
                        }
                    }
                    unset($changes[$name]);
                    break;
                }
            }
        }

        return $changes;
    }

    /**
     * A row without the values the history never keeps, its numbers as
     * texts.
     *
     * @param array<string, mixed>|null $row
     *
     * @return array<string, mixed>|null
     */
    public static function kept(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        foreach (array_keys($row) as $column) {
            if (SomcpHistory::isSecret((string) $column)) {
                unset($row[$column]);
            } elseif (is_int($row[$column]) || is_float($row[$column])) {
                // A number is read as a number or as a text, by the version
                // of PrestaShop and by the connection (its own, Doctrine's):
                // kept as a text, a row reads the same wherever it is read
                // again, and 7 is never a change of "7".
                $row[$column] = (string) $row[$column];
            } elseif (is_bool($row[$column])) {
                $row[$column] = $row[$column] ? '1' : '0';
            }
        }
        // A setting is a name and its value: the value of a password, a key
        // or a token is no more kept than a column that holds one.
        if (isset($row['name'], $row['value']) && preg_match(self::SECRET_NAME, (string) $row['name'])) {
            unset($row['value']);
        }

        return $row;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    private static function shown($value)
    {
        return is_string($value) && Tools::strlen($value) > 200 ? Tools::substr($value, 0, 200) . '...' : $value;
    }

    /**
     * @param mixed $value
     */
    private static function quoted($value): string
    {
        return $value === null ? 'NULL' : "'" . pSQL((string) $value, true) . "'";
    }

    /**
     * @param array<string, mixed> $where
     */
    private static function where(array $where): string
    {
        $parts = [];
        foreach ($where as $column => $value) {
            $parts[] = '`' . bqSQL((string) $column) . '` ' . ($value === null ? 'IS NULL' : '= ' . self::quoted($value));
        }

        return implode(' AND ', $parts);
    }

    /**
     * @param array<string, mixed> $where
     *
     * @return array<string, mixed>|null
     */
    private static function rowAt(Db $db, string $table, array $where): ?array
    {
        if ($where === []) {
            return null;
        }
        $row = $db->getRow('SELECT * FROM `' . bqSQL($table) . '` WHERE ' . self::where($where), false);
        // getRow() adds its own LIMIT 1.

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $row
     * @param string[] $columns
     *
     * @return array<string, mixed>
     */
    private static function pick(array $row, array $columns): array
    {
        $picked = [];
        foreach ($columns as $column) {
            if (array_key_exists($column, $row)) {
                $picked[$column] = $row[$column] === null ? null : (string) $row[$column];
            }
        }

        return $picked;
    }

    /**
     * The key of a table, and its column MySQL numbers by itself.
     *
     * @return array{key: string[], auto: string, columns: string[], whole: bool}
     */
    private static function keyOf(Db $db, string $table): array
    {
        if (!isset(self::$keys[$table])) {
            $key = [];
            $auto = '';
            $columns = $db->executeS('SHOW COLUMNS FROM `' . bqSQL($table) . '`', true, false);
            foreach (is_array($columns) ? $columns : [] as $column) {
                if ((string) $column['Key'] === 'PRI') {
                    $key[] = (string) $column['Field'];
                }
                if (stripos((string) $column['Extra'], 'auto_increment') !== false) {
                    $auto = (string) $column['Field'];
                }
            }
            $all = array_column(is_array($columns) ? $columns : [], 'Field');
            // A table without a key: a row is then known by all it holds.
            self::$keys[$table] = ['key' => $key ?: $all, 'auto' => $auto, 'columns' => $all, 'whole' => $key === []];
        }

        return self::$keys[$table];
    }

    /**
     * @return string[]
     */
    private static function columns(Db $db, string $table): array
    {
        self::keyOf($db, $table);

        return self::$keys[$table]['columns'] ?? [];
    }

    private static function derived(string $table): bool
    {
        $name = strpos($table, _DB_PREFIX_) === 0 ? substr($table, strlen(_DB_PREFIX_)) : $table;
        foreach (self::DERIVED as $start) {
            if (strpos($name, $start) === 0) {
                return true;
            }
        }

        return false;
    }

    private static function verb(string $sql): string
    {
        return preg_match('/^[\s(]*([A-Za-z]+)/', $sql, $m) ? Tools::strtoupper($m[1]) : '';
    }

    /**
     * The statement with every text it carries blanked, at the same length:
     * a word of SQL found in it is a word of the statement, never of a value.
     */
    private static function mask(string $sql): string
    {
        $length = strlen($sql);
        $masked = $sql;
        $quote = '';
        for ($i = 0; $i < $length; ++$i) {
            $char = $sql[$i];
            if ($quote === '') {
                if ($char === "'" || $char === '"') {
                    $quote = $char;
                }
                continue;
            }
            if ($char === '\\' && $i + 1 < $length) {
                $masked[$i] = ' ';
                $masked[++$i] = ' ';
                continue;
            }
            if ($char === $quote) {
                if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                    $masked[$i] = ' ';
                    $masked[++$i] = ' ';
                    continue;
                }
                $quote = '';
                continue;
            }
            $masked[$i] = ' ';
        }

        return $masked;
    }

    /**
     * Where a word of SQL stands outside every parenthesis, or -1.
     */
    private static function topLevel(string $masked, string $word, int $from): int
    {
        $length = strlen($masked);
        $size = strlen($word);
        $depth = 0;
        for ($i = $from; $i < $length; ++$i) {
            $char = $masked[$i];
            if ($char === '(') {
                ++$depth;
            } elseif ($char === ')') {
                --$depth;
            } elseif ($depth === 0 && ($char === $word[0] || $char === Tools::strtolower($word[0]))
                && strcasecmp(substr($masked, $i, $size), $word) === 0
                && ($i === 0 || !preg_match('/\w/', $masked[$i - 1]))
                && ($i + $size >= $length || !preg_match('/\w/', $masked[$i + $size]))) {
                return $i;
            }
        }

        return -1;
    }
}

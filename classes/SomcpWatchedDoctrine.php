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

// Declared only where Doctrine still has the interface it listens through:
// without it the history sees what goes through Db and the objects, as before.
if (interface_exists('Doctrine\DBAL\Logging\SQLLogger')) {
    /**
     * The statements PrestaShop sends through Doctrine, watched while a tool
     * that writes runs.
     *
     * The newer half of PrestaShop does not write through Db: a translation,
     * a stock movement, most of what the pages of PrestaShop 9 save go
     * through Doctrine's own connection, which SomcpWatchedDb never sees.
     * Doctrine tells a listener about each statement right before and right
     * after it runs; this one hands the statement, with its values put in
     * place, to SomcpRows, which reads the rows as for any other. The rows
     * are read on Doctrine's own link, so a statement inside a transaction is
     * read with what that transaction wrote.
     *
     * A row that was added is read a little later than the others: Doctrine
     * asks the link for its number right after the statement, and any read
     * in between makes MySQL answer 0. PrestaShop then took 0 for the number
     * of what it had just created, and Doctrine, told of several objects of
     * the same number, could later leave a new one out without a word. So the
     * read waits for the next statement of the link, for the next write that
     * goes through Db, or for the end of the call.
     *
     * It listens and never changes a statement. A listener already in place
     * (the profiler of debug mode) keeps hearing everything.
     */
    class SomcpWatchedDoctrine implements Doctrine\DBAL\Logging\SQLLogger
    {
        /** @var array<int, true> the connections already listened to, by object */
        private static $listening = [];

        /** @var Doctrine\DBAL\Logging\SQLLogger|null the listener that was there before */
        private $previous;

        /** @var PDO the link of the connection */
        private $link;

        /** @var SomcpWatchedDb reads on that link, itself unwatched */
        private $reader;

        /** @var array<string, mixed>|null what SomcpRows read before the statement running now */
        private $watch;

        /** @var array{0: array<string, mixed>, 1: int}|null a row added and not read yet, with its number */
        private $added;

        /** @var array<int, self> the listeners in place */
        private static $listeners = [];

        /**
         * Reads the rows added that still wait to be: asked before anything
         * else is written, and when the call ends.
         */
        public static function readAdded(): void
        {
            foreach (self::$listeners as $listener) {
                $listener->readLast();
            }
        }

        private function readLast(): void
        {
            if ($this->added === null) {
                return;
            }
            [$watch, $id] = $this->added;
            $this->added = null;
            $this->read($watch, $id);
        }

        /**
         * Hands a statement that ran to SomcpRows. Nothing ran on the link
         * since, so MySQL still answers for that one.
         *
         * @param array<string, mixed> $watch
         */
        private function read(array $watch, int $id): void
        {
            try {
                // Doctrine does not say how many rows the statement wrote:
                // MySQL does, for the last statement of the link.
                $counted = $this->link->query('SELECT ROW_COUNT()');
                $affected = $counted === false ? 0 : (int) $counted->fetchColumn();
                SomcpRows::after($this->reader, $watch, $id, max(0, $affected));
            } catch (Throwable $e) {
            }
        }

        /**
         * Starts listening to a connection of Doctrine. A second call for
         * the same connection changes nothing.
         *
         * @param object $connection a Doctrine\DBAL\Connection
         */
        public static function install($connection): void
        {
            $id = spl_object_id($connection);
            if (isset(self::$listening[$id]) || !method_exists($connection, 'getConfiguration')) {
                return;
            }
            $link = null;
            if (method_exists($connection, 'getNativeConnection')) {
                $link = $connection->getNativeConnection();
            } elseif (method_exists($connection, 'getWrappedConnection')) {
                $link = $connection->getWrappedConnection();
                if (!$link instanceof PDO && is_object($link) && method_exists($link, 'getWrappedConnection')) {
                    $link = $link->getWrappedConnection();
                }
            }
            $configuration = $connection->getConfiguration();
            if (!$link instanceof PDO || !method_exists($configuration, 'setSQLLogger')) {
                return;
            }
            $listener = new self();
            $listener->link = $link;
            $listener->reader = SomcpWatchedDb::readingOn($link);
            $listener->previous = method_exists($configuration, 'getSQLLogger') ? $configuration->getSQLLogger() : null;
            $configuration->setSQLLogger($listener);
            self::$listening[$id] = true;
            self::$listeners[] = $listener;
        }

        /**
         * @param string $sql
         * @param array<int|string, mixed>|null $params
         * @param array<int|string, mixed>|null $types
         */
        public function startQuery($sql, ?array $params = null, ?array $types = null): void
        {
            $this->readLast();
            if ($this->previous !== null) {
                $this->previous->startQuery($sql, $params, $types);
            }
            $this->watch = null;
            if (!SomcpHistory::watching()) {
                return;
            }
            try {
                $this->watch = SomcpRows::before($this->reader, $this->bound((string) $sql, $params ?? []));
            } catch (Throwable $e) {
                // The statement is PrestaShop's: reading it never stops it.
            }
        }

        public function stopQuery(): void
        {
            if ($this->previous !== null) {
                $this->previous->stopQuery();
            }
            if ($this->watch === null) {
                return;
            }
            $watch = $this->watch;
            $this->watch = null;
            try {
                $id = (int) $this->link->lastInsertId();
            } catch (Throwable $e) {
                $id = 0;
            }
            if ($id > 0) {
                $this->added = [$watch, $id];

                return;
            }
            $this->read($watch, 0);
        }

        /**
         * A statement with its values written where its marks stand, as Db
         * would have received it: what SomcpRows knows how to read.
         *
         * @param array<int|string, mixed> $params
         */
        private function bound(string $sql, array $params): string
        {
            if ($params === []) {
                return $sql;
            }
            $next = 0;
            // A text between quotes is passed over whole: a question mark
            // in a value is not a mark.
            $bound = preg_replace_callback(
                '/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|`[^`]*`|\?|:[A-Za-z_][A-Za-z0-9_]*/',
                function (array $match) use ($params, &$next): string {
                    $mark = $match[0];
                    if ($mark === '?') {
                        // Doctrine counts from 0, PDO from 1: whichever the
                        // caller used, the marks follow in order.
                        $keys = array_values(array_filter(array_keys($params), 'is_int'));
                        $key = $keys[$next] ?? null;
                        ++$next;

                        return $key === null ? $mark : $this->written($params[$key]);
                    }
                    if ($mark[0] === ':') {
                        $name = substr($mark, 1);
                        foreach ([$name, $mark] as $key) {
                            if (array_key_exists($key, $params)) {
                                return $this->written($params[$key]);
                            }
                        }
                    }

                    return $mark;
                },
                $sql
            );

            return is_string($bound) ? $bound : $sql;
        }

        /**
         * One value as it is written in a statement.
         *
         * @param mixed $value
         */
        private function written($value): string
        {
            if ($value === null) {
                return 'NULL';
            }
            if (is_bool($value)) {
                return $value ? '1' : '0';
            }
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
            if (is_array($value)) {
                // A list given for IN (...): Doctrine spreads it after it
                // told its listener.
                return $value === [] ? 'NULL' : implode(', ', array_map([$this, 'written'], $value));
            }
            if ($value instanceof DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }

            return (string) $this->link->quote(is_scalar($value) || (is_object($value) && method_exists($value, '__toString')) ? (string) $value : '');
        }
    }
}

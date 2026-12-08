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
 * PrestaShop's connection to the database, with one thing added: while a
 * tool runs, every statement that writes is shown to SomcpRows before and
 * after it runs.
 *
 * It takes the place of the connection PrestaShop already opened, on the
 * same link, for the request of a call and nothing else: no override, no
 * file of the core changed. It sends every statement on as it came. Where
 * the shop does not use DbPDO there is nothing to put it in place of, and
 * the history then sees the objects only.
 */
class SomcpWatchedDb extends DbPDO
{
    /** @var bool one of this class's own readings is running */
    private $reading = false;

    /**
     * @var bool Doctrine's link gives a number as a number where PrestaShop's
     *           gives its text: read through this class, a row is the same
     *           whichever link it came by
     */
    private $asTexts = false;

    /** @var int|null the identifier MySQL gave to the last write, which a reading after it would hide */
    private $writtenId;

    /**
     * Puts a watched connection in the place of each connection of the request.
     *
     * @return bool false when the shop's connection is not one this class can stand for
     */
    public static function install(): bool
    {
        // The first use opens the connection this one stands for.
        $installed = Db::getInstance() instanceof self;
        foreach (Db::$instance as $server => $db) {
            if ($db instanceof self || get_class($db) !== 'DbPDO') {
                continue;
            }
            $watched = new self($db->server, $db->user, $db->password, $db->database, false);
            $watched->link = $db->link;
            $watched->is_cache_enabled = $db->is_cache_enabled;
            Db::$instance[$server] = $watched;
            $installed = true;
        }

        return $installed;
    }

    /**
     * A connection that only reads, on a link opened by someone else:
     * Doctrine's, whose rows SomcpRows reads through it. Nothing it sends is
     * watched.
     */
    public static function readingOn(PDO $link): self
    {
        $reader = new self(_DB_SERVER_, _DB_USER_, _DB_PASSWD_, _DB_NAME_, false);
        $reader->link = $link;
        $reader->is_cache_enabled = false;
        $reader->reading = true;
        $reader->asTexts = true;

        return $reader;
    }

    /**
     * @param bool|PDOStatement $result
     *
     * @return array<string, mixed>|false|null
     */
    public function nextRow($result = false)
    {
        $row = parent::nextRow($result);

        return $this->asTexts && is_array($row) ? self::texts($row) : $row;
    }

    /**
     * @param bool|PDOStatement $result
     *
     * @return array<int, array<string, mixed>>|false|null
     */
    protected function getAll($result = false)
    {
        $rows = parent::getAll($result);

        return $this->asTexts && is_array($rows) ? array_map([self::class, 'texts'], $rows) : $rows;
    }

    /**
     * A row as PrestaShop's own connection reads it: every value a text.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function texts(array $row): array
    {
        foreach ($row as $column => $value) {
            if (is_int($value) || is_float($value)) {
                $row[$column] = (string) $value;
            } elseif (is_bool($value)) {
                $row[$column] = $value ? '1' : '0';
            }
        }

        return $row;
    }

    /**
     * @param string|DbQuery $sql
     *
     * @return bool|mysqli_result|PDOStatement|resource
     */
    public function query($sql)
    {
        if ($this->reading) {
            return parent::query($sql);
        }
        if (!SomcpHistory::watching()) {
            // The identifier kept for the last watched write is no longer the
            // last one MySQL gave: the journal's own line, written once the
            // watching ended, read it back as its number.
            $this->writtenId = null;

            return parent::query($sql);
        }
        $text = $sql instanceof DbQuery ? $sql->build() : (string) $sql;

        $this->reading = true;
        try {
            $watch = SomcpRows::before($this, $text);
        } finally {
            $this->reading = false;
        }
        $result = parent::query($sql);
        if ($watch === null) {
            $this->writtenId = null;

            return $result;
        }
        $id = (int) $this->link->lastInsertId();
        if ($result !== false) {
            $affected = $result instanceof PDOStatement ? (int) $result->rowCount() : 0;
            $this->reading = true;
            try {
                SomcpRows::after($this, $watch, $id, $affected);
            } finally {
                $this->reading = false;
            }
        }
        $this->writtenId = $id;

        return $result;
    }

    /**
     * @return string|int
     */
    public function Insert_ID()
    {
        return $this->writtenId ?? parent::Insert_ID();
    }

    /**
     * The link is the shop's: it is closed by the connection it was taken from.
     */
    public function __destruct()
    {
    }
}

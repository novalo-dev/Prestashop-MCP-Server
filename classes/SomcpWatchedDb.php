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

    /** @var bool the tool being simulated opened a transaction of its own */
    private $inToolTransaction = false;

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
     * @param string|DbQuery $sql
     *
     * @return bool|mysqli_result|PDOStatement|resource
     */
    public function query($sql)
    {
        if ($this->reading || !SomcpHistory::watching()) {
            return parent::query($sql);
        }
        $text = $sql instanceof DbQuery ? $sql->build() : (string) $sql;
        if (SomcpHistory::simulating()) {
            $own = $this->ownTransaction($text);
            if ($own !== null) {
                return parent::query($own);
            }
        } else {
            $this->inToolTransaction = false;
        }
        if (SomcpHistory::simulating() && SomcpRows::commits($text)) {
            // MySQL would end the simulation's transaction here and keep
            // everything written so far.
            $instead = SomcpRows::inSimulation($text);
            if ($instead === null) {
                // Left out, and said in the report.
                SomcpHistory::leftOut(SomcpRows::shape($text));

                return parent::query('DO 0');
            }
            $sql = $text = $instead;
        }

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
     * What a simulation runs when the tool opens or ends a transaction of
     * its own, or null for any other statement.
     *
     * A tool that wraps its writes in START TRANSACTION and COMMIT would end
     * the simulation's transaction twice over: MySQL commits what is open
     * when another starts, and the tool's COMMIT keeps the rest. Its
     * transaction becomes a savepoint inside the simulation's, which still
     * takes everything back.
     */
    private function ownTransaction(string $sql): ?string
    {
        if (!preg_match('/^\s*(START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b\s*(\S*)/i', $sql, $m)) {
            return null;
        }
        $word = Tools::strtoupper((string) preg_replace('/\s+/', ' ', $m[1]));
        if ($word === 'ROLLBACK' && strcasecmp($m[2], 'TO') === 0) {
            // A savepoint of the tool's own.
            return null;
        }
        if ($word === 'START TRANSACTION' || $word === 'BEGIN') {
            $this->inToolTransaction = true;

            return 'SAVEPOINT somcp_tool';
        }
        if (!$this->inToolTransaction) {
            return 'DO 0';
        }
        $this->inToolTransaction = false;

        return $word === 'COMMIT' ? 'RELEASE SAVEPOINT somcp_tool' : 'ROLLBACK TO SAVEPOINT somcp_tool';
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

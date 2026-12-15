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
 * The marketing e-mails the assistant sends for the shop, one customer per
 * call: who may receive one, what was already sent, and how many left in the
 * last hour.
 *
 * One table, somcp_mailing_send, holds a row per message sent or tried. It
 * keeps no name and no address: the address is read from the account at the
 * time of a send, so a row says nothing about a customer once his account is
 * gone, and goes with it.
 */
class SomcpMailing
{
    /** The messages a shop sends in an hour at most, by shop. */
    public const HOURLY_CAP = 'SOMCP_MAILING_HOURLY_CAP';

    /** The cap of a shop that set none. */
    public const DEFAULT_HOURLY_CAP = 100;

    /** The longest event key and the longest subject the table holds. */
    private const EVENT_KEY_MAX = 128;
    private const SUBJECT_MAX = 255;

    /**
     * The messages this shop may send in an hour: its own setting, the
     * default when it set none or something that is not a number above 0.
     *
     * @param int $idShop
     *
     * @return int
     */
    public static function hourlyCap(int $idShop): int
    {
        $stored = Configuration::get(self::HOURLY_CAP, null, (int) Shop::getGroupFromShop($idShop), $idShop);
        $cap = is_string($stored) && ctype_digit($stored) ? (int) $stored : 0;

        return $cap > 0 ? $cap : self::DEFAULT_HOURLY_CAP;
    }

    /**
     * Why a customer may not receive a marketing message, in English for the
     * assistant, or null when he may.
     *
     * Newsletter is the one consent read: the switch of the customer form and
     * the box the customer ticks in his account. Partner offers (optin) is
     * about third parties and is never read.
     *
     * @param int $idCustomer
     * @param int $idShop
     *
     * @return string|null
     */
    public static function mayReceive(int $idCustomer, int $idShop): ?string
    {
        if ($idCustomer <= 0) {
            return 'no customer account';
        }
        // A customer of a group that shares its customers is reached from
        // each of its shops; any other shop's is not this shop's customer.
        $shops = array_map('intval', Shop::getSharedShops($idShop, Shop::SHARE_CUSTOMER) ?: [$idShop]);
        $row = Db::getInstance()->getRow(
            'SELECT `id_shop`, `active`, `deleted`, `newsletter` FROM `' . _DB_PREFIX_ . 'customer`'
            . ' WHERE `id_customer` = ' . (int) $idCustomer
        );
        if (!is_array($row) || !in_array((int) $row['id_shop'], $shops, true)) {
            return 'no customer account';
        }
        if ((int) $row['deleted'] === 1) {
            return 'account deleted';
        }
        if ((int) $row['active'] !== 1) {
            return 'account disabled';
        }
        if ((int) $row['newsletter'] !== 1) {
            return 'Newsletter is not ticked on this account';
        }

        return null;
    }

    /**
     * Whether a text is an event key: <kind>:<id or name>, such as
     * abandoned_cart:42 or campaign:spring-sale.
     *
     * @param string $key
     *
     * @return bool
     */
    public static function isValidEventKey(string $key): bool
    {
        return strlen($key) <= self::EVENT_KEY_MAX && preg_match('/^[a-z0-9_-]+:[a-z0-9_.-]+$/D', $key) === 1;
    }

    /**
     * Whether this event was already sent to the customer from this shop. A
     * send the mail server refused is not one: it can be tried again.
     *
     * @param int $idCustomer
     * @param int $idShop
     * @param string $eventKey
     *
     * @return bool
     */
    public static function alreadySent(int $idCustomer, int $idShop, string $eventKey): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `id_customer` = ' . (int) $idCustomer
            . ' AND `event_key` = \'' . pSQL($eventKey) . '\' AND `status` = \'sent\''
        );
    }

    /**
     * The messages of this shop in the last 60 minutes, sent or refused by
     * the mail server: both went to it, so both count against the cap.
     *
     * @param int $idShop
     *
     * @return int
     */
    public static function sentLastHour(int $idShop): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `date_add` > DATE_SUB(NOW(), INTERVAL 60 MINUTE)'
        );
    }

    /**
     * Writes the row of a message sent or tried, and answers its id. A send
     * tried again after the mail server refused it updates that row, which
     * the unique key of the table would not let be written twice.
     *
     * @param int $idCustomer never 0
     * @param int $idShop
     * @param string $eventKey a key isValidEventKey() accepts
     * @param string $subject as sent
     * @param int $idLang the language of the customer
     * @param bool $sent false when the mail server refused it
     *
     * @return int 0 when nothing was written: the event was already sent, or the
     *             customer or the key is not one
     */
    public static function record(int $idCustomer, int $idShop, string $eventKey, string $subject, int $idLang, bool $sent): int
    {
        if ($idCustomer <= 0 || !self::isValidEventKey($eventKey)) {
            return 0;
        }
        $db = Db::getInstance();
        $where = '`id_shop` = ' . (int) $idShop . ' AND `id_customer` = ' . (int) $idCustomer
            . ' AND `event_key` = \'' . pSQL($eventKey) . '\'';
        $row = [
            'subject' => pSQL(Tools::substr($subject, 0, self::SUBJECT_MAX)),
            'id_lang' => (int) $idLang,
            'status' => $sent ? 'sent' : 'failed',
            'date_add' => date('Y-m-d H:i:s'),
        ];
        $kept = $db->getRow('SELECT `id_send`, `status` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE ' . $where);
        if (is_array($kept)) {
            // Only a failed row is written again: one sent stays as it left.
            if ((string) $kept['status'] !== 'failed') {
                return 0;
            }

            return $db->update('somcp_mailing_send', $row, '`id_send` = ' . (int) $kept['id_send']) ? (int) $kept['id_send'] : 0;
        }
        $inserted = $db->insert('somcp_mailing_send', $row + [
            'id_shop' => (int) $idShop,
            'id_customer' => (int) $idCustomer,
            'event_key' => pSQL($eventKey),
        ]);

        return $inserted ? (int) $db->Insert_ID() : 0;
    }

    /**
     * Deletes the rows of a customer, on every shop: his account is gone, or
     * the GDPR module erases him.
     *
     * @param int $idCustomer
     */
    public static function eraseCustomer(int $idCustomer): void
    {
        // 0 names no customer: nothing to erase.
        if ($idCustomer <= 0) {
            return;
        }
        Db::getInstance()->delete('somcp_mailing_send', '`id_customer` = ' . (int) $idCustomer);
    }

    /**
     * Removes what the module stored outside its tables, on uninstall.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::HOURLY_CAP);
    }
}

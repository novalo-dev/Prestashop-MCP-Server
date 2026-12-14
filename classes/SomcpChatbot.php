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
 * SomcpChatbot - the conversations of the chatbot of the storefront.
 *
 * A conversation is a row of somcp_chatbot_conversation, its messages rows of
 * somcp_chatbot_message. They hold what a customer wrote, sometimes an
 * e-mail, so they are kept for a fixed delay and no longer, and a customer's
 * own can be erased at once.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpChatbot
{
    /**
     * @var int Months a conversation is kept after its last message. They
     *          hold personal data, which is not kept longer than needed, but
     *          a merchant answering a claim about an order must still read what
     *          the chatbot told the customer, and a claim can come months later.
     */
    public const KEEP_MONTHS = 12;

    /** @var string When the last purge ran, global to the installation. */
    private const PURGED_AT = 'SOMCP_CHATBOT_PURGED_AT';

    /**
     * Removes the conversations past KEEP_MONTHS, with their messages, at most
     * once a day.
     *
     * Asked when a conversation starts and when the page Chatbot opens, so a
     * shop where the chatbot is no longer used still sees its old
     * conversations go once someone opens the page.
     */
    public static function purgeIfDue(): void
    {
        if ((int) Configuration::getGlobalValue(self::PURGED_AT) > time() - 86400) {
            return;
        }
        Configuration::updateGlobalValue(self::PURGED_AT, (string) time());
        self::deleteWhere('`date_upd` < DATE_SUB(NOW(), INTERVAL ' . (int) self::KEEP_MONTHS . ' MONTH)');
    }

    /**
     * Deletes every conversation of a customer, with its messages.
     *
     * For the hooks of the GDPR module, which ask a module to erase what it
     * keeps about a customer.
     */
    public static function eraseCustomer(int $idCustomer): void
    {
        // 0 marks a visitor, never a customer to erase.
        if ($idCustomer <= 0) {
            return;
        }
        self::deleteWhere('`id_customer` = ' . (int) $idCustomer);
    }

    /**
     * Removes what the module stored outside its tables, on uninstall.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::PURGED_AT);
    }

    /**
     * Deletes the conversations a condition names, and their messages.
     *
     * The messages go first: a message left without its conversation would
     * keep what a customer wrote with nothing left to find it by.
     */
    private static function deleteWhere(string $where): void
    {
        $db = Db::getInstance();
        $db->execute(
            'DELETE m FROM `' . _DB_PREFIX_ . 'somcp_chatbot_message` m
             INNER JOIN `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` c ON c.`id_conversation` = m.`id_conversation`
             WHERE c.' . $where
        );
        $db->delete('somcp_chatbot_conversation', $where);
    }
}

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
 * SomcpLogger - the security journal of the module.
 *
 * It records what happened, never what was handed out. Tokens, codes and client
 * secrets are scrubbed on the way in rather than at display time: a value that
 * never reaches the table cannot leak from a database export, a support dump or
 * a screenshot.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpLogger
{
    public const OUTCOME_INFO = 'info';
    public const OUTCOME_SUCCESS = 'success';
    public const OUTCOME_FAILURE = 'failure';

    /** @var int Days a log line is kept. */
    private const RETENTION_DAYS = 30;

    /** @var string When the old lines were last removed, as a Unix time, for the whole installation. */
    private const PURGED_AT = 'SOMCP_LOG_PURGED_AT';

    /**
     * Records an event.
     *
     * @param string $event short machine-readable name, e.g. token_issued
     * @param string $outcome one of the OUTCOME_* constants
     * @param string $message free text, already scrubbed of secrets by the caller
     * @param string $clientId OAuth client the event belongs to, if any
     * @param int $idEmployee employee the event belongs to, if any
     * @param array<int, mixed> $object PrestaShop object the event is about, as a class name and an
     *                                  identifier (['Order', 12]), for the Object type and Object ID columns
     *                                  of PrestaShop's logs only: an order, a customer or a
     *                                  product. An OAuth client is never one: it is no ObjectModel,
     *                                  and its client_id is a text where Object ID takes a number,
     *                                  so its lines carry no object.
     */
    public static function log(
        string $event,
        string $outcome = self::OUTCOME_INFO,
        string $message = '',
        string $clientId = '',
        int $idEmployee = 0,
        array $object = [],
    ): void {
        try {
            // Before the switch: lines written while the journal was on
            // still leave on time once it is off.
            self::purgeIfDue();

            // Two switches, two places: each writes only where it was asked to.
            if (SomcpConfig::isOn(SomcpConfig::LOG_SHOP)) {
                self::toShopLog($event, $outcome, $idEmployee, $object);
            }
            if (!SomcpConfig::isOn(SomcpConfig::LOG_ENABLED)) {
                return;
            }

            Db::getInstance()->execute(
                'INSERT INTO `' . _DB_PREFIX_ . 'somcp_log`
                 (`id_shop`, `event`, `outcome`, `client_id`, `id_employee`, `message`, `ip_address`)
                 VALUES (' . Somcp::currentShopId() . ", '"
                 . pSQL(Tools::substr($event, 0, 50)) . "', '"
                 . pSQL($outcome) . "', '"
                 . pSQL(Tools::substr(self::scrub($clientId), 0, 255)) . "', "
                 . (int) $idEmployee . ", '"
                 . pSQL(Tools::substr(self::scrub($message), 0, 2000)) . "', '"
                 . pSQL(Tools::substr((string) Tools::getRemoteAddr(), 0, 45)) . "')"
            );
        } catch (Throwable $e) {
            // A journal that cannot be written must not break the flow it
            // was watching: an OAuth exchange is more useful than its trace.
        }
    }

    /**
     * The same event in PrestaShop's own logs (Advanced Parameters > Logs).
     *
     * The event and its outcome, the employee as PrestaShop records one and,
     * for an event about one object, its class and number, nothing else:
     * PrestaShop never empties these logs and its GDPR erase
     * does not reach them, while the message of a line may name what an
     * employee typed, and the address is a visitor's. PrestaShop 9 keeps only
     * the levels its minimum severity lets through, a setting of that page.
     *
     * @param string $event
     * @param string $outcome
     * @param int $idEmployee
     * @param array<int, mixed> $object
     */
    private static function toShopLog(string $event, string $outcome, int $idEmployee, array $object): void
    {
        // A number and a class name only: they let the merchant find the lines
        // of one order, customer or product on the Logs page, and carry nothing
        // anyone typed. What PrestaShop would not take is dropped rather than
        // refused, since a journal that cannot be written must not break the
        // flow it watches.
        $objectType = 'somcp';
        $objectId = null;
        $class = isset($object[0]) && is_string($object[0]) ? $object[0] : '';
        $id = isset($object[1]) && is_int($object[1]) ? $object[1] : 0;
        // Letters only, 32 at most: what PrestaShop 8 (isName, no digit or
        // underscore) and 9 (isValidObjectClassName, 32 characters) both take.
        if ($id > 0 && preg_match('/^[A-Za-z]{1,32}$/', $class)) {
            $objectType = $class;
            $objectId = $id;
        }

        PrestaShopLogger::addLog(
            'O\'So MCP Server: ' . Tools::substr($event, 0, 50) . ' (' . $outcome . ')',
            $outcome === self::OUTCOME_FAILURE ? 2 : 1,
            null,
            $objectType,
            $objectId,
            true,
            $idEmployee > 0 ? $idEmployee : null
        );
    }

    /**
     * Last log lines, most recent first.
     *
     * @param int $limit
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 50): array
    {
        self::purgeIfDue();

        // The multistore selector decides the scope: all shops, the shops of a
        // group, or one shop. An event still belongs to the shop it happened
        // on - the context only filters what is shown.
        return Db::getInstance()->executeS(
            'SELECT l.*, s.`name` AS `shop_name`
             FROM `' . _DB_PREFIX_ . 'somcp_log` l
             LEFT JOIN `' . _DB_PREFIX_ . 'shop` s ON s.`id_shop` = l.`id_shop`
             WHERE l.`id_shop` ' . self::contextShopCondition() . '
             ORDER BY l.`id_log` DESC
             LIMIT ' . (int) $limit
        ) ?: [];
    }

    /**
     * Empties the journal for the current shop.
     *
     * DELETE rather than TRUNCATE: the latter needs a privilege that shared
     * hosting often withholds, and fails without a word.
     */
    public static function clear(): void
    {
        Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'somcp_log` WHERE `id_shop` ' . self::contextShopCondition()
        );
    }

    /**
     * SQL condition restricting rows to the shops of the current context.
     *
     * Shop::getContextListShopID() is the native answer to "which shops is the
     * administrator working on", and returns the one shop, the shops of the
     * group, or all of them.
     *
     * @return string an SQL fragment starting with IN
     */
    public static function contextShopCondition(): string
    {
        $ids = array_map('intval', Shop::getContextListShopID());
        if ($ids === []) {
            $ids = [Somcp::currentShopId()];
        }

        return 'IN (' . implode(', ', $ids) . ')';
    }

    /**
     * Masks anything that looks like a secret.
     *
     * The callers are not supposed to pass one, but a message built from an
     * exception can carry a query string or a header without anyone noticing.
     * This is the last net, not the first.
     *
     * @param string $text
     *
     * @return string
     */
    public static function scrub(string $text): string
    {
        $patterns = [
            '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i',
            '/((?:access_token|refresh_token|client_secret|code|code_verifier|token)=)[^&\s"\']+/i',
        ];

        return (string) preg_replace($patterns, '$1[redacted]', $text);
    }

    /**
     * Removes the lines past the retention delay, at most once a day.
     *
     * Asked on every event, whether the journal is on or not, when the
     * journal is shown and when a page of the back office opens. A purge
     * that only came with a write, one time in a hundred, kept lines and the
     * addresses in them for months on a quiet shop, and for good once the
     * journal was switched off.
     */
    public static function purgeIfDue(): void
    {
        if ((int) Configuration::getGlobalValue(self::PURGED_AT) > time() - 86400) {
            return;
        }
        Configuration::updateGlobalValue(self::PURGED_AT, (string) time());
        Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'somcp_log`
             WHERE `date_add` < DATE_SUB(NOW(), INTERVAL ' . (int) self::RETENTION_DAYS . ' DAY)'
        );
    }

    /**
     * Removes what the module stored outside its table, on uninstall.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::PURGED_AT);
    }
}

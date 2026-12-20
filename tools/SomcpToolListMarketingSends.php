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
 * somcp_list_marketing_sends - what became of the marketing e-mails: sent,
 * refused by the mail server, the customers who unsubscribed after one, and
 * the orders placed in the days that followed.
 *
 * Only what the shop knows for sure. Nothing in a message records that it was
 * opened or clicked, so neither is counted, and an order that followed a
 * message is never said to come from it. It reads, and contacts nobody.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListMarketingSends
{
    /** @var int Lines returned when the caller asks for no particular number. */
    private const DEFAULT_LIMIT = 20;

    /** @var int Most a single call will return. */
    private const MAX_LIMIT = 100;

    /** @var array<int, string> what one line stands for, the default first */
    private const GROUPS = ['event', 'kind', 'customer'];

    /** @var array<int, string> */
    private const STATUSES = ['sent', 'failed'];

    /** @var array<int, string> every field of the call */
    private const FIELDS = ['group_by', 'event_key', 'kind', 'id_customer', 'status', 'date_from', 'date_to', 'limit', 'offset'];

    /** The part of an event key before its colon, on the alias m of the sends. */
    private const KIND = 'SUBSTRING_INDEX(m.`event_key`, \':\', 1)';

    /** The figures of the messages of a line, on the alias m and their orders f. */
    private const FIGURES = 'SUM(m.`status` = \'sent\') AS `sent`, SUM(m.`status` = \'failed\') AS `failed`,'
        . ' SUM(m.`date_unsubscribed` IS NOT NULL) AS `unsubscribed`, SUM(IFNULL(f.`orders`, 0)) AS `orders`,'
        . ' SUM(IFNULL(f.`sales_tax_incl`, 0)) AS `sales_tax_incl`';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_marketing_sends',
            Somcp::t('Read the results of the marketing e-mails'),
            'Says what became of the messages of somcp_send_marketing_email: sent, refused by the mail server, customers '
                . 'who unsubscribed after one, and the orders placed in the 7 days that followed. Those orders came after '
                . 'a message, not because of it; each counts once, for the last message before it. No opening and no '
                . 'click is recorded: never give a rate of either. Figures can go down, since a deleted customer takes '
                . 'his messages with him. Not for the other e-mails of the shop. To try again those refused, call '
                . 'somcp_send_marketing_email with the same event_key.',
            [
                'type' => 'object',
                'properties' => [
                    'group_by' => [
                        'type' => 'string',
                        'enum' => self::GROUPS,
                        'description' => 'One line per message (event, the default), per kind (kind: every abandoned_cart '
                            . 'together) or per customer written to (customer).',
                    ],
                    'event_key' => [
                        'type' => 'string',
                        'description' => 'One message, the event_key it was sent with, as campaign:spring-sale.',
                    ],
                    'kind' => [
                        'type' => 'string',
                        'description' => 'The messages of one kind, the part of event_key before the colon, as abandoned_cart. Not with event_key.',
                    ],
                    'id_customer' => [
                        'type' => 'integer',
                        'description' => 'The messages of one customer (somcp_search_customers).',
                    ],
                    'status' => [
                        'type' => 'string',
                        'enum' => self::STATUSES,
                        'description' => 'sent, or failed for those the mail server refused.',
                    ],
                    'date_from' => ['type' => 'string', 'description' => 'Sent or tried on or after this date, YYYY-MM-DD.'],
                    'date_to' => ['type' => 'string', 'description' => 'Sent or tried on or before this date, YYYY-MM-DD.'],
                    'limit' => ['type' => 'integer', 'description' => 'How many lines to return, 20 by default and 100 at most.'],
                    'offset' => ['type' => 'integer', 'description' => 'How many to skip, to read the next page.'],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_READ],
            [self::class, 'handle'],
            // Who was written to and what he ordered: the page of the customers.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminCustomers')
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        // null is a filter left out, whichever it is.
        $arguments = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });
        $idShop = Somcp::currentShopId();
        $errors = SomcpTool::unknownFields($arguments, self::FIELDS);
        [$limit, $offset] = SomcpTool::page($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT, $errors);
        $groupBy = $arguments['group_by'] ?? self::GROUPS[0];
        if (!in_array($groupBy, self::GROUPS, true)) {
            $errors[] = SomcpTool::oneOf('group_by', self::GROUPS);
        }
        $where = ' WHERE ' . implode(' AND ', self::conditions($arguments, $idShop, $errors));
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        $from = ' FROM ' . SomcpMailing::resultsSql($idShop);
        $lines = $groupBy === 'customer' ? 'COUNT(*)' : 'COUNT(DISTINCT ' . ($groupBy === 'kind' ? self::KIND : 'm.`event_key`') . ')';
        // Over all the matches, whatever the page.
        $all = Db::getInstance()->getRow('SELECT ' . $lines . ' AS `lines`, ' . self::FIGURES . $from . $where) ?: [];
        $messages = $groupBy === 'customer'
            ? self::byCustomer($from, $where, $limit, $offset)
            : self::grouped($groupBy, $from, $where, $limit, $offset);
        $currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, $idShop));
        $cap = SomcpMailing::hourlyCap($idShop);

        return SomcpTool::json([
            'messages' => $messages,
            'returned' => count($messages),
            'total_count' => (int) ($all['lines'] ?? 0),
            'offset' => $offset,
            'totals' => self::figures($all),
            'sales_currency' => Validate::isLoadedObject($currency) ? (string) $currency->iso_code : '',
            'order_days' => SomcpMailing::ORDER_DAYS,
            'hourly_cap' => $cap,
            'left_this_hour' => max(0, $cap - SomcpMailing::sentLastHour($idShop)),
        ]);
    }

    /**
     * The filters of the call as conditions on the alias m of the sends, every
     * mistake added to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array<int, string> never empty: the shop is always one
     */
    private static function conditions(array $arguments, int $idShop, array &$errors): array
    {
        $where = ['m.`id_shop` = ' . $idShop];

        if (array_key_exists('event_key', $arguments)) {
            $eventKey = $arguments['event_key'];
            if (!is_string($eventKey) || !SomcpMailing::isValidEventKey($eventKey)) {
                $errors[] = 'event_key: <kind>:<name or id>, lower-case letters, digits, _, - and . only';
            } else {
                $where[] = 'm.`event_key` = \'' . pSQL($eventKey) . '\'';
            }
        }
        if (array_key_exists('kind', $arguments)) {
            $kind = $arguments['kind'];
            if (array_key_exists('event_key', $arguments)) {
                $errors[] = 'kind: give kind or event_key, not both';
            } elseif (!is_string($kind) || preg_match('/^[a-z0-9_-]+$/D', $kind) !== 1) {
                $errors[] = 'kind: the part of an event_key before the colon, lower-case letters, digits, _ and - only';
            } else {
                // Compared whole: LIKE would read the _ of a kind as any letter.
                $where[] = self::KIND . ' = \'' . pSQL($kind) . '\'';
            }
        }
        if (array_key_exists('id_customer', $arguments)) {
            $idCustomer = SomcpTool::id($arguments, 'id_customer');
            if ($idCustomer === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_customer');
            } else {
                $where[] = 'm.`id_customer` = ' . $idCustomer;
            }
        }
        if (array_key_exists('status', $arguments)) {
            if (!in_array($arguments['status'], self::STATUSES, true)) {
                $errors[] = SomcpTool::oneOf('status', self::STATUSES);
            } else {
                $where[] = 'm.`status` = \'' . pSQL($arguments['status']) . '\'';
            }
        }
        SomcpToolListCartRules::checkPeriod($arguments, 'date_from', 'date_to', $errors);
        foreach (['date_from' => [' >= ', ' 00:00:00'], 'date_to' => [' <= ', ' 23:59:59']] as $field => [$sign, $hour]) {
            $day = SomcpTool::day($arguments[$field] ?? null);
            if ($day !== null) {
                $where[] = 'm.`date_add`' . $sign . '\'' . pSQL($day) . $hour . '\'';
            }
        }

        return $where;
    }

    /**
     * One line per event or per kind, the one written to last first.
     *
     * @param string $groupBy event or kind
     * @param string $from
     * @param string $where
     * @param int $limit
     * @param int $offset
     *
     * @return array<int, array<string, mixed>>
     */
    private static function grouped(string $groupBy, string $from, string $where, int $limit, int $offset): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT ' . ($groupBy === 'kind' ? self::KIND : 'm.`event_key`') . ' AS `line`, COUNT(DISTINCT m.`event_key`) AS `events`,'
            // The days it left: one the mail server refused never did.
            . ' MIN(IF(m.`status` = \'sent\', m.`date_add`, NULL)) AS `first_sent`, MAX(IF(m.`status` = \'sent\', m.`date_add`, NULL)) AS `last_sent`,'
            // The identifier of the latest row, read behind its date (19
            // characters): a message tried again keeps its older identifier.
            . ' SUBSTRING(MAX(CONCAT(m.`date_add`, LPAD(m.`id_send`, 11, \'0\'))), 20) AS `latest`, '
            . self::FIGURES . $from . $where
            . ' GROUP BY `line` ORDER BY MAX(m.`date_add`) DESC, `line` ASC LIMIT ' . $offset . ', ' . $limit
        ) ?: [];
        $subjects = $groupBy === 'event' ? SomcpMailing::subjectsOf(array_map('intval', array_column($rows, 'latest'))) : [];

        return array_map(static function (array $row) use ($groupBy, $subjects): array {
            $line = $groupBy === 'kind'
                ? ['kind' => (string) $row['line'], 'events' => (int) $row['events']]
                : ['event_key' => (string) $row['line'], 'subject' => $subjects[(int) $row['latest']] ?? ''];

            return $line + [
                'first_sent' => SomcpTool::isoDate($row['first_sent']),
                'last_sent' => SomcpTool::isoDate($row['last_sent']),
            ] + self::figures($row);
        }, $rows);
    }

    /**
     * One line per message sent or tried, newest first.
     *
     * @param string $from
     * @param string $where
     * @param int $limit
     * @param int $offset
     *
     * @return array<int, array<string, mixed>>
     */
    private static function byCustomer(string $from, string $where, int $limit, int $offset): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT m.`id_send`, m.`id_customer`, m.`event_key`, m.`subject`, m.`id_lang`, m.`status`, m.`date_add`, m.`date_unsubscribed`,'
            . ' c.`firstname`, c.`lastname`, f.`orders`, f.`sales_tax_incl`' . $from
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = m.`id_customer`' . $where
            . ' ORDER BY m.`date_add` DESC, m.`id_send` DESC LIMIT ' . $offset . ', ' . $limit
        ) ?: [];

        return array_map(static function (array $row): array {
            return [
                'id_send' => (int) $row['id_send'],
                'id_customer' => (int) $row['id_customer'],
                // The name only, as the other lists of this section.
                'customer_name' => trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
                'event_key' => (string) $row['event_key'],
                'subject' => (string) $row['subject'],
                'language' => (string) Language::getIsoById((int) $row['id_lang']),
                'status' => (string) $row['status'],
                'date' => SomcpTool::isoDate($row['date_add']),
                'unsubscribed' => SomcpTool::isoDate($row['date_unsubscribed']),
                'orders' => (int) $row['orders'],
                'sales_tax_incl' => round((float) $row['sales_tax_incl'], 2),
            ];
        }, $rows);
    }

    /**
     * FIGURES as the answer gives them, for a line as for the totals.
     *
     * @param array<string, mixed> $row empty or of nulls when nothing matches
     *
     * @return array{sent: int, failed: int, unsubscribed: int, orders: int, sales_tax_incl: float}
     */
    private static function figures(array $row): array
    {
        return [
            'sent' => (int) ($row['sent'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'unsubscribed' => (int) ($row['unsubscribed'] ?? 0),
            'orders' => (int) ($row['orders'] ?? 0),
            'sales_tax_incl' => round((float) ($row['sales_tax_incl'] ?? 0), 2),
        ];
    }
}

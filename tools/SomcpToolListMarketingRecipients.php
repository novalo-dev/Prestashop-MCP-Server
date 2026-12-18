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
 * somcp_list_marketing_recipients - the customers a marketing message can be
 * sent to, picked by what they bought, what they spent, when they last
 * ordered, their group, country and language.
 *
 * The back office lists no such thing: Customers > Customers has no column for
 * the orders, the country nor the language. Who may receive a message and the
 * language he reads are the rules of the send (SomcpMailing), so a customer
 * listed here is never refused there for either. It reads, and contacts nobody.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListMarketingRecipients
{
    /** @var int what one batch of writes takes, so a page is a batch */
    private const DEFAULT_LIMIT = 30;

    /** @var int Most a single call will return. */
    private const MAX_LIMIT = 100;

    /** @var array<int, string> every field of the call */
    private const FIELDS = [
        'event_key', 'language', 'id_group', 'id_country', 'date_from', 'date_to', 'id_product', 'id_category',
        'orders_min', 'orders_max', 'sales_min', 'sales_max', 'last_order_from', 'last_order_to', 'limit', 'offset',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_marketing_recipients',
            Somcp::t('List the customers a marketing e-mail can go to'),
            'Lists the customers somcp_send_marketing_email can write to, picked by what they bought, what they spent, '
                . 'when they last ordered, their group, country or language; filters add up. Only customers with an '
                . 'account who ticked Newsletter. Tell the merchant total_count and by_language before writing: one text '
                . 'per language. Next page with offset, except with event_key once sends have started: those served leave '
                . 'the list, so read again from the start. To find one customer, use somcp_search_customers.',
            [
                'type' => 'object',
                'properties' => [
                    'event_key' => [
                        'type' => 'string',
                        'description' => 'Leaves out the customers who already got this message: the event_key of '
                            . 'somcp_send_marketing_email, as campaign:spring-sale.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code: only the customers who read this language, the one the send asks for.',
                    ],
                    'id_group' => [
                        'type' => 'integer',
                        'description' => 'Members of a group (somcp_list_customer_groups), any default group.',
                    ],
                    'id_country' => [
                        'type' => 'integer',
                        'description' => 'Customers with an address in this country (somcp_list_countries).',
                    ],
                    'date_from' => ['type' => 'string', 'description' => 'Registered on or after this date, YYYY-MM-DD.'],
                    'date_to' => ['type' => 'string', 'description' => 'Registered on or before this date, YYYY-MM-DD.'],
                    'id_product' => [
                        'type' => 'integer',
                        'description' => 'Bought this product (somcp_search_products) in a valid order.',
                    ],
                    'id_category' => [
                        'type' => 'integer',
                        'description' => 'Bought a product of this category (somcp_list_categories) in a valid order.',
                    ],
                    'orders_min' => ['type' => 'integer', 'description' => 'Valid orders, at least.'],
                    'orders_max' => ['type' => 'integer', 'description' => 'Valid orders, at most: 0 for those who never ordered.'],
                    'sales_min' => [
                        'type' => 'number',
                        'description' => 'Spent at least, tax included, in the default currency: sales_tax_incl of the answer.',
                    ],
                    'sales_max' => ['type' => 'number', 'description' => 'Spent at most, as sales_min.'],
                    'last_order_from' => ['type' => 'string', 'description' => 'Last valid order on or after this date, YYYY-MM-DD.'],
                    'last_order_to' => [
                        'type' => 'string',
                        'description' => 'Last valid order on or before this date, YYYY-MM-DD. Alone: those who have not '
                            . 'ordered since.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many customers to return, 30 by default (what one batch of sends takes) and 100 at most.',
                    ],
                    'offset' => ['type' => 'integer', 'description' => 'How many to skip, to read the next page.'],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_READ],
            [self::class, 'handle'],
            // Customers and what they spent: the page a merchant reads them on.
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
        $conditions = self::conditions($arguments, $idShop, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        $db = Db::getInstance();
        $languages = SomcpTool::activeLanguages($idShop);
        $language = SomcpMailing::languageSql($idShop);

        // Over all the matches, whatever the page: one message to write per
        // language, and their sum is the total.
        $count = self::query($conditions, $idShop);
        $count->select($language . ' AS `reads`, COUNT(*) AS `customers`');
        $count->groupBy('`reads`');
        $count->orderBy('`customers` DESC, `reads` ASC');
        $byLanguage = [];
        foreach ($db->executeS($count) ?: [] as $row) {
            $byLanguage[self::iso((int) $row['reads'], $languages)] = (int) $row['customers'];
        }

        $page = self::query($conditions, $idShop);
        $page->select('c.`id_customer`, c.`firstname`, c.`lastname`, ' . $language . ' AS `reads`');
        $page->select(self::ordersExpression($idShop) . ' AS `orders_count`');
        $page->select(SomcpToolSearchCustomers::salesExpression($idShop) . ' AS `sales`');
        $page->select(self::lastOrderExpression($idShop) . ' AS `last_order`');
        // By identifier, so a page never repeats nor skips anyone.
        $page->orderBy('c.`id_customer` ASC');
        $page->limit($limit, $offset);
        $recipients = [];
        foreach ($db->executeS($page) ?: [] as $row) {
            $recipients[] = [
                'id_customer' => (int) $row['id_customer'],
                'customer_name' => trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
                'language' => self::iso((int) $row['reads'], $languages),
                'orders_count' => (int) $row['orders_count'],
                'sales_tax_incl' => round((float) $row['sales'], 2),
                'last_order' => SomcpTool::isoDate($row['last_order']),
            ];
        }
        $currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, $idShop));

        return SomcpTool::json([
            'recipients' => $recipients,
            'returned' => count($recipients),
            'total_count' => array_sum($byLanguage),
            'offset' => $offset,
            // A map, even when empty: an empty list would say another shape.
            'by_language' => (object) $byLanguage,
            'sales_currency' => Validate::isLoadedObject($currency) ? (string) $currency->iso_code : '',
            'left_this_hour' => max(0, SomcpMailing::hourlyCap($idShop) - SomcpMailing::sentLastHour($idShop)),
        ]);
    }

    /**
     * The filters of the call as conditions on the alias c of customer, every
     * mistake added to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array<int, string>
     */
    private static function conditions(array $arguments, int $idShop, array &$errors): array
    {
        $where = [];

        if (array_key_exists('event_key', $arguments)) {
            $eventKey = $arguments['event_key'];
            if (!is_string($eventKey) || !SomcpMailing::isValidEventKey($eventKey)) {
                $errors[] = 'event_key: <kind>:<name or id>, lower-case letters, digits, _, - and . only';
            } else {
                $where[] = SomcpMailing::notSentSql($idShop, $eventKey);
            }
        }
        if (array_key_exists('language', $arguments) && $arguments['language'] !== '') {
            $language = SomcpTool::readLanguage($arguments, $idShop);
            if ($language === null) {
                $errors[] = SomcpTool::languageProblem($idShop);
            } else {
                $where[] = SomcpMailing::languageSql($idShop) . ' = ' . (int) $language[0];
            }
        }

        // Each identifier with what says the shop has it, and its condition.
        $bought = 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'orders` ob'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'order_detail` od ON od.`id_order` = ob.`id_order`';
        $valid = ' WHERE ob.`id_customer` = c.`id_customer` AND ob.`valid` = 1 AND ob.`id_shop` = ' . $idShop;
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        $identifiers = [
            'id_group' => ['customer group', 'somcp_list_customer_groups', static function (int $id) use ($idShop): bool {
                return SomcpToolListCatalogPriceRules::groupOfShop($id, $idShop);
            }, 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'customer_group` cg WHERE cg.`id_customer` = c.`id_customer` AND cg.`id_group` = %d)'],
            // The country and the rule of somcp_export_newsletter_addresses.
            'id_country' => ['country', 'somcp_list_countries', static function (int $id) use ($idShop): bool {
                return (bool) Db::getInstance()->getValue(
                    'SELECT 1 FROM `' . _DB_PREFIX_ . 'country_shop` WHERE `id_country` = ' . (int) $id . ' AND `id_shop` = ' . (int) $idShop
                );
            }, 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'address` a WHERE a.`deleted` = 0 AND a.`id_customer` = c.`id_customer` AND a.`id_country` = %d)'],
            'id_product' => ['product', 'somcp_search_products', static function (int $id) use ($idLang, $idShop): bool {
                return SomcpToolGetProduct::locate($id, $idLang, $idShop) !== null;
            }, $bought . $valid . ' AND od.`product_id` = %d)'],
            'id_category' => ['category', 'somcp_list_categories', static function (int $id) use ($idShop): bool {
                return SomcpToolUpdateCategory::existingCategory($id, $idShop) !== null;
            }, $bought . ' INNER JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_product` = od.`product_id`'
                . $valid . ' AND cp.`id_category` = %d)'],
        ];
        foreach ($identifiers as $field => [$thing, $tool, $exists, $condition]) {
            if (!array_key_exists($field, $arguments)) {
                continue;
            }
            $id = SomcpTool::id($arguments, $field);
            if ($id === 0) {
                $errors[] = SomcpTool::notAnIdentifier($field);
            } elseif (!$exists($id)) {
                $errors[] = SomcpTool::notFound($field, $thing, $id, $tool);
            } else {
                $where[] = sprintf($condition, $id);
            }
        }

        SomcpToolListCartRules::checkPeriod($arguments, 'date_from', 'date_to', $errors);
        SomcpToolListCartRules::checkPeriod($arguments, 'last_order_from', 'last_order_to', $errors);
        $lastOrder = self::lastOrderExpression($idShop);
        foreach (['date_from' => 'c.`date_add`', 'date_to' => 'c.`date_add`', 'last_order_from' => $lastOrder, 'last_order_to' => $lastOrder] as $field => $column) {
            $day = SomcpTool::day($arguments[$field] ?? null);
            if ($day !== null) {
                // Both days included, from the first to the last second.
                $where[] = $column . (substr($field, -5) === '_from' ? ' >= \'' . pSQL($day) . ' 00:00:00\'' : ' <= \'' . pSQL($day) . ' 23:59:59\'');
            }
        }

        // Rounded as the answer gives it, so a figure read there finds the
        // same customers when it is given back.
        $sales = 'ROUND(' . SomcpToolSearchCustomers::salesExpression($idShop) . ', 2)';
        foreach (['orders' => self::ordersExpression($idShop), 'sales' => $sales] as $figure => $expression) {
            $bounds = [];
            foreach (['min' => '>=', 'max' => '<='] as $end => $sign) {
                $field = $figure . '_' . $end;
                if (!array_key_exists($field, $arguments)) {
                    continue;
                }
                $value = $figure === 'orders' ? SomcpTool::wholeNumber($arguments[$field]) : self::amount($arguments[$field]);
                if ($value === null) {
                    $errors[] = $field . ($figure === 'orders' ? ': a whole number, 0 at least' : ': a number, 0 at least');
                    continue;
                }
                $bounds[$end] = $value;
                // Written with a point whatever the locale of the server.
                $where[] = $expression . ' ' . $sign . ' ' . number_format((float) $value, $figure === 'orders' ? 0 : 2, '.', '');
            }
            if (count($bounds) === 2 && $bounds['max'] < $bounds['min']) {
                $errors[] = $figure . '_max: not below ' . $figure . '_min';
            }
        }

        return $where;
    }

    /**
     * An amount of 0 or more, or null. A number written as text is taken, as
     * some clients send it.
     *
     * @param mixed $value
     *
     * @return float|null
     */
    private static function amount($value): ?float
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
            return null;
        }
        $amount = (float) $value;

        return is_finite($amount) && $amount >= 0 ? $amount : null;
    }

    /**
     * The query both the counts and the page are built on, without what is
     * selected.
     *
     * @param array<int, string> $conditions
     * @param int $idShop
     *
     * @return DbQuery
     */
    private static function query(array $conditions, int $idShop): DbQuery
    {
        $query = new DbQuery();
        $query->from('customer', 'c');
        $query->where(SomcpMailing::audience($idShop));
        foreach ($conditions as $condition) {
            $query->where($condition);
        }

        return $query;
    }

    /**
     * The valid orders of the customer in this shop.
     *
     * @param int $idShop
     *
     * @return string
     */
    private static function ordersExpression(int $idShop): string
    {
        return '(SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` oc'
            . ' WHERE oc.`id_customer` = c.`id_customer` AND oc.`valid` = 1 AND oc.`id_shop` = ' . $idShop . ')';
    }

    /**
     * The date of his last valid order in this shop, NULL without one.
     *
     * @param int $idShop
     *
     * @return string
     */
    private static function lastOrderExpression(int $idShop): string
    {
        return '(SELECT MAX(ol.`date_add`) FROM `' . _DB_PREFIX_ . 'orders` ol'
            . ' WHERE ol.`id_customer` = c.`id_customer` AND ol.`valid` = 1 AND ol.`id_shop` = ' . $idShop . ')';
    }

    /**
     * The ISO code of a language a customer reads: one the shop serves, or
     * its default. Public: the other lists of people to write to name it so.
     *
     * @param int $idLang
     * @param array<int, string> $languages the active ones of the shop
     *
     * @return string
     */
    public static function iso(int $idLang, array $languages): string
    {
        return $languages[$idLang] ?? (string) Language::getIsoById($idLang);
    }
}

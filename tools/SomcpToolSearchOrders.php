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
 * somcp_search_orders - the way into the orders of a shop.
 *
 * A list, deliberately: reference, who placed it, how much, how they paid and
 * where it stands. Everything else is one call away with somcp_get_order, and
 * sending it here would mean shipping the address book of a shop to an
 * assistant's vendor every time someone asks what came in yesterday.
 *
 * Read through a query rather than through Order objects: a page of twenty
 * orders would otherwise load twenty orders, their customers and their
 * addresses, and a merchant asking for last month would wait for it. Nothing is
 * written here, so no hook is missed by going this way.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolSearchOrders
{
    /** @var int Orders returned when the caller asks for no particular number. */
    private const DEFAULT_LIMIT = 20;

    /** @var int Most a single call will return, whatever it asks for. */
    private const MAX_LIMIT = 100;

    /**
     * Every column the order list of the back office sorts on, each way, and
     * the ORDER BY it stands for. Read by the schema, the check of the call
     * and the query alike, so a key offered is always a key sorted on; the
     * query never takes the caller's string. Delivery and Status sort on the
     * names in the language read, as the columns show them.
     *
     * @var array<string, string>
     */
    private const SORTS = [
        'date_desc' => 'o.`date_add` DESC',
        'date_asc' => 'o.`date_add` ASC',
        'total_desc' => 'o.`total_paid_tax_incl` DESC',
        'total_asc' => 'o.`total_paid_tax_incl` ASC',
        'id_desc' => 'o.`id_order` DESC',
        'id_asc' => 'o.`id_order` ASC',
        'reference_asc' => 'o.`reference` ASC',
        'reference_desc' => 'o.`reference` DESC',
        'delivery_country_asc' => 'ctryl.`name` ASC',
        'delivery_country_desc' => 'ctryl.`name` DESC',
        'customer_name_asc' => 'c.`lastname` ASC, c.`firstname` ASC',
        'customer_name_desc' => 'c.`lastname` DESC, c.`firstname` DESC',
        'company_asc' => 'c.`company` ASC',
        'company_desc' => 'c.`company` DESC',
        'payment_method_asc' => 'o.`payment` ASC',
        'payment_method_desc' => 'o.`payment` DESC',
        'status_asc' => 'osl.`name` ASC',
        'status_desc' => 'osl.`name` DESC',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_search_orders',
            Somcp::t('Search orders'),
            'Finds orders of this shop by reference, customer, date, status, amount, payment method, '
                . 'delivery country, company or first order, and returns a short line for each. Use it for '
                . 'questions about several orders, or to find the reference of one. To read one order already '
                . 'identified, use somcp_get_order. Carts never paid for are not orders. Status identifiers '
                . 'differ from one shop to the next: take them from somcp_list_order_statuses, never guess one.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order' => [
                        'type' => 'integer',
                        'description' => 'Exact order identifier.',
                    ],
                    'reference' => [
                        'type' => 'string',
                        'description' => 'Order reference, whole or partial, for example XKBKNABJ.',
                    ],
                    'customer_name' => [
                        'type' => 'string',
                        'description' => 'First name, last name, or both, of the customer who placed the order.',
                    ],
                    'customer_email' => [
                        'type' => 'string',
                        'description' => 'Email address of the customer. More reliable than the name.',
                    ],
                    'date_from' => [
                        'type' => 'string',
                        'description' => 'Earliest order date, YYYY-MM-DD. Given alone, covers that whole day onwards.',
                    ],
                    'date_to' => [
                        'type' => 'string',
                        'description' => 'Latest order date, YYYY-MM-DD, that day included.',
                    ],
                    'status_id' => [
                        'type' => 'integer',
                        'description' => 'Current order status, an identifier from somcp_list_order_statuses: '
                            . 'they are specific to this shop.',
                    ],
                    'total_min' => [
                        'type' => 'number',
                        'description' => 'Smallest amount paid, tax included.',
                    ],
                    'total_max' => [
                        'type' => 'number',
                        'description' => 'Largest amount paid, tax included.',
                    ],
                    'payment_method' => [
                        'type' => 'string',
                        'description' => 'Payment method as the shop records it, whole or partial.',
                    ],
                    'new_client' => [
                        'type' => 'boolean',
                        'description' => 'True for orders placed by a customer with no earlier order in any '
                            . 'status, false for returning customers. The New client column of the back office.',
                    ],
                    'delivery_country' => [
                        'type' => 'string',
                        'description' => 'ISO code of the country of the delivery address, for example FR.',
                    ],
                    'company' => [
                        'type' => 'string',
                        'description' => 'Company of the customer, whole or partial.',
                    ],
                    'only_valid' => [
                        'type' => 'boolean',
                        'description' => 'Keep only orders the shop considers valid, meaning paid for.',
                    ],
                    'sort' => [
                        'type' => 'string',
                        'enum' => array_keys(self::SORTS),
                        'description' => 'Order of the results, on any column of the Orders list, each way. '
                            . 'Most recent first by default; equal values keep the order of id_order.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, '
                            . 'for the country and status names; a code the shop does not have is refused. '
                            . 'The shop default language when left out.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many orders to return, 20 by default and 100 at most.',
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'description' => 'How many to skip, to read the next page.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminOrders')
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
        // A misspelt filter, or a value of the wrong kind, used to be dropped
        // or the whole list returned in date order, and the assistant reported
        // it as the orders asked for: refused instead, every problem at once.
        $errors = self::problems($arguments);
        // A page out of range is refused with the other mistakes of the call:
        // read as another, it would answer a page the assistant did not ask for.
        [$limit, $offset] = SomcpTool::page($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT, $errors);

        $idShop = Somcp::currentShopId();
        // The shop default rather than the context language, which on an MCP
        // call follows the client's browser header (#149).
        $language = SomcpTool::readLanguage($arguments, $idShop);
        // A language given and unknown is one more mistake of the same answer.
        $asked = array_key_exists('language', $arguments) && $arguments['language'] !== null && $arguments['language'] !== '';
        if ($asked && $language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        // Joins the same list, so an unknown country and any other mistake
        // are answered together, as somcp_get_sales_summary answers them.
        $idCountry = self::deliveryCountry($arguments, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }
        // Left out, null means a shop whose default language cannot be read.
        if ($language === null) {
            return SomcpTool::languageRefused($idShop);
        }
        [$idLang, $languageIso] = $language;
        $where = self::conditions($arguments, $idShop, $idCountry);

        // The count joins the same tables as the list, so a filter on the
        // delivery country or the company counts what the list shows.
        $from = '`' . _DB_PREFIX_ . 'orders` o
             LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = o.`id_customer`
             LEFT JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = o.`id_address_delivery`';

        $total = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM ' . $from . '
             WHERE ' . $where
        );

        $rows = Db::getInstance()->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`date_add`, o.`payment`,
                    o.`total_paid_tax_incl`, o.`current_state`,
                    c.`firstname`, c.`lastname`, c.`company`,
                    a.`phone`, a.`phone_mobile`,
                    ctry.`iso_code` AS `country_iso`, ctryl.`name` AS `country_name`,
                    os.`color` AS `status_color`,
                    osl.`name` AS `status`,
                    cur.`iso_code` AS `currency`,
                    ' . self::newClientSql() . ' AS `new_client`
             FROM ' . $from . '
             LEFT JOIN `' . _DB_PREFIX_ . 'country` ctry ON ctry.`id_country` = a.`id_country`
             LEFT JOIN `' . _DB_PREFIX_ . 'country_lang` ctryl
                    ON ctryl.`id_country` = a.`id_country` AND ctryl.`id_lang` = ' . $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = o.`current_state`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl
                    ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'currency` cur ON cur.`id_currency` = o.`id_currency`
             WHERE ' . $where . '
             ORDER BY ' . self::sort($arguments) . '
             LIMIT ' . $offset . ', ' . $limit
        ) ?: [];

        $orders = [];
        foreach ($rows as $row) {
            $orders[] = [
                'id_order' => (int) $row['id_order'],
                'reference' => (string) $row['reference'],
                // date is the name of 1.0.0, kept for the clients built on it;
                // date_add is the name somcp_get_order and somcp_get_customer use.
                'date' => SomcpTool::isoDate($row['date_add']),
                'date_add' => SomcpTool::isoDate($row['date_add']),
                'customer_name' => trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
                'new_client' => (bool) $row['new_client'],
                // What the Company column shows, whether B2B is on or not:
                // the field exists either way and an empty one costs nothing.
                'company' => (string) $row['company'],
                // The delivery address is the one a merchant calls about a
                // parcel. The mobile number when there is one, since that is
                // what the carriers use.
                'phone' => (string) ($row['phone_mobile'] ?: $row['phone']),
                // The ISO code its own delivery_country filter takes, so one
                // order's country finds the others; delivery_country_iso is
                // the name of the first releases, kept for the clients built
                // on it.
                'delivery_country' => (string) $row['country_iso'],
                'delivery_country_name' => (string) $row['country_name'],
                'delivery_country_iso' => (string) $row['country_iso'],
                // The Total column of the back office, named so the assistant
                // never has to guess whether tax is in it.
                'total_paid_tax_incl' => (float) $row['total_paid_tax_incl'],
                'currency' => (string) $row['currency'],
                'payment_method' => (string) $row['payment'],
                'status' => (string) $row['status'],
                'status_id' => (int) $row['current_state'],
                'status_color' => (string) $row['status_color'],
            ];
        }

        return SomcpTool::json([
            'orders' => $orders,
            'returned' => count($orders),
            // So the assistant knows there is more instead of concluding from
            // one page that it has seen everything.
            'total_count' => $total,
            'offset' => $offset,
            // The language of the country and status names.
            'language' => $languageIso,
        ]);
    }

    /**
     * Every problem of the call, before anything is read.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<int, string>
     */
    private static function problems(array $arguments): array
    {
        $errors = SomcpTool::unknownFields($arguments, [
            'id_order', 'reference', 'customer_name', 'customer_email', 'date_from', 'date_to',
            'status_id', 'total_min', 'total_max', 'payment_method', 'new_client', 'delivery_country',
            'company', 'only_valid', 'sort', 'language', 'limit', 'offset',
        ]);
        // A filter that is not a text is named with the other mistakes instead
        // of being dropped; the query reads the text again, checked by then.
        foreach (['reference', 'customer_email', 'customer_name', 'company', 'payment_method'] as $key) {
            SomcpTool::textFilter($arguments, $key, $errors);
        }
        foreach (['date_from', 'date_to'] as $key) {
            if (array_key_exists($key, $arguments) && SomcpTool::day($arguments[$key]) === null) {
                $errors[] = $key . ': a date, YYYY-MM-DD';
            }
        }
        // As every other list reads its identifier filters: 0 or a value that
        // is not a whole number is a mistake to name, not a filter to drop.
        if (array_key_exists('id_order', $arguments) && SomcpTool::id($arguments, 'id_order') === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order');
        }
        if (array_key_exists('status_id', $arguments)) {
            $idStatus = SomcpTool::id($arguments, 'status_id');
            if ($idStatus === 0) {
                $errors[] = SomcpTool::notAnIdentifier('status_id');
            } else {
                // A deleted status still loads: Delete on the Statuses page only
                // flags it, and the order grid never filters on one, so neither
                // does this tool.
                $state = new OrderState($idStatus);
                if (!Validate::isLoadedObject($state) || (bool) $state->deleted) {
                    $errors[] = SomcpTool::notFound('status_id', 'order status', $idStatus, 'somcp_list_order_statuses');
                }
            }
        }
        foreach (['total_min', 'total_max'] as $key) {
            if (array_key_exists($key, $arguments) && !is_numeric($arguments[$key])) {
                $errors[] = $key . ': a number';
            }
        }
        if (array_key_exists('new_client', $arguments) && !is_bool($arguments['new_client'])) {
            $errors[] = 'new_client: true or false';
        }
        if (array_key_exists('sort', $arguments) && (!is_string($arguments['sort']) || !isset(self::SORTS[$arguments['sort']]))) {
            $errors[] = SomcpTool::oneOf('sort', array_keys(self::SORTS));
        }

        return $errors;
    }

    /**
     * The delivery country filter, read once for every tool that takes it.
     *
     * Shared so a code is read and refused the same way wherever the
     * assistant gives it: a sales summary and the orders behind it must
     * keep the same orders for the same code.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $problems a line is added for a code no country has
     *
     * @return int the country, 0 when the filter is left out or refused
     */
    public static function deliveryCountry(array $arguments, array &$problems): int
    {
        $value = $arguments['delivery_country'] ?? null;
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return 0;
        }
        // A list or an object is no code: refused rather than cast.
        if (!is_scalar($value)) {
            $problems[] = 'delivery_country: an ISO code of 2 letters, for example FR';

            return 0;
        }
        $iso = Tools::strtoupper(trim((string) $value));
        // Country::getByIso() stops the request on a malformed code
        // rather than answering false, so the code is checked first.
        $idCountry = Validate::isLanguageIsoCode($iso) ? (int) Country::getByIso($iso) : 0;
        if ($idCountry <= 0) {
            // The line of every other country refused by its code, with the
            // code given and the tool that lists the right ones, so the
            // assistant looks the code up instead of guessing another.
            $problems[] = SomcpTool::notFound('delivery_country', 'country', $iso, 'somcp_list_countries', 'ISO code');

            return 0;
        }

        return $idCountry;
    }

    /**
     * The WHERE clause, from the filters the caller gave.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param int $idCountry delivery country already resolved from its ISO code, 0 for any
     *
     * @return string
     */
    private static function conditions(array $arguments, int $idShop, int $idCountry): string
    {
        // The shop comes from the token, never from the caller: an assistant
        // connected to one shop has no business reading another's orders.
        $conditions = ['o.`id_shop` = ' . $idShop];

        if (array_key_exists('id_order', $arguments)) {
            // Only a whole number above 0 reaches this point: problems() refuses
            // the rest. One the shop has not answers an empty list, as the ID
            // filter of the back office list does.
            $conditions[] = 'o.`id_order` = ' . SomcpTool::id($arguments, 'id_order');
        }
        $reference = SomcpTool::textFilter($arguments, 'reference');
        if ($reference !== '') {
            $conditions[] = "o.`reference` LIKE '%" . pSQL($reference) . "%'";
        }
        $email = SomcpTool::textFilter($arguments, 'customer_email');
        if ($email !== '') {
            $conditions[] = "c.`email` = '" . pSQL($email) . "'";
        }
        // Each word has to appear somewhere in the name, so "Jean Dupont"
        // finds the customer whichever way round the caller typed it.
        foreach (preg_split('/\s+/', SomcpTool::textFilter($arguments, 'customer_name')) ?: [] as $word) {
            if ($word === '') {
                continue;
            }
            $escaped = pSQL($word);
            $conditions[] = "(c.`firstname` LIKE '%" . $escaped . "%' OR c.`lastname` LIKE '%" . $escaped . "%')";
        }
        // Read as a day only, as the other tools that take a period do: a date
        // with a time would otherwise be glued to the bound's own time.
        $from = SomcpTool::day($arguments['date_from'] ?? null);
        if ($from !== null) {
            $conditions[] = "o.`date_add` >= '" . pSQL($from) . " 00:00:00'";
        }
        $to = SomcpTool::day($arguments['date_to'] ?? null);
        if ($to !== null) {
            // The whole day, not up to midnight of it.
            $conditions[] = "o.`date_add` <= '" . pSQL($to) . " 23:59:59'";
        }
        if (!empty($arguments['status_id'])) {
            $conditions[] = 'o.`current_state` = ' . SomcpTool::id($arguments, 'status_id');
        }
        if (isset($arguments['total_min']) && is_numeric($arguments['total_min'])) {
            $conditions[] = 'o.`total_paid_tax_incl` >= ' . (float) $arguments['total_min'];
        }
        if (isset($arguments['total_max']) && is_numeric($arguments['total_max'])) {
            $conditions[] = 'o.`total_paid_tax_incl` <= ' . (float) $arguments['total_max'];
        }
        if (isset($arguments['new_client']) && is_bool($arguments['new_client'])) {
            $conditions[] = self::newClientSql() . ' = ' . ($arguments['new_client'] ? 1 : 0);
        }
        if ($idCountry > 0) {
            $conditions[] = 'a.`id_country` = ' . $idCountry;
        }
        $company = SomcpTool::textFilter($arguments, 'company');
        if ($company !== '') {
            $conditions[] = "c.`company` LIKE '%" . pSQL($company) . "%'";
        }
        $payment = SomcpTool::textFilter($arguments, 'payment_method');
        if ($payment !== '') {
            $conditions[] = "o.`payment` LIKE '%" . pSQL($payment) . "%'";
        }
        if (!empty($arguments['only_valid'])) {
            $conditions[] = 'o.`valid` = 1';
        }

        return implode(' AND ', $conditions);
    }

    /**
     * 1 when the customer had no earlier order, 0 otherwise.
     *
     * The subquery of the core's order grid (OrderQueryBuilder), any status and
     * any shop, so the answer matches the New client column on screen.
     *
     * @return string
     */
    private static function newClientSql(): string
    {
        return '(SELECT IF(COUNT(so.`id_order`) > 0, 0, 1) FROM `' . _DB_PREFIX_ . 'orders` so
                 WHERE so.`id_customer` = o.`id_customer` AND so.`id_order` < o.`id_order`)';
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return string
     */
    private static function sort(array $arguments): string
    {
        // An allowed list, not the caller's string: this goes into an ORDER BY.
        $sort = isset($arguments['sort']) && is_string($arguments['sort']) && isset(self::SORTS[$arguments['sort']])
            ? $arguments['sort'] : 'date_desc';
        if ($sort === 'id_desc' || $sort === 'id_asc') {
            return self::SORTS[$sort];
        }
        // Equal values (orders of one day, one customer, one status) end on
        // the identifier the same way, so a page read twice holds the same
        // rows and the next page never repeats one.
        $way = substr($sort, -4) === 'desc' ? 'DESC' : 'ASC';

        return self::SORTS[$sort] . ', o.`id_order` ' . $way;
    }
}

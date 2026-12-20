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
 * somcp_search_customers - the list of Customers > Customers, with its filters.
 *
 * Built with DbQuery on the same tables and conditions as the back office grid
 * (CustomerQueryBuilder): the customers of the token's shop, deleted ones kept
 * in the database left out. Customer::searchByName() is not called: it does not
 * leave deleted customers out, and its signature differs between PrestaShop 8
 * and 9. Its word-by-word condition is reproduced instead, so the same words
 * find the same people as the header search of the back office.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolSearchCustomers
{
    /** @var int Customers returned when the caller asks for no particular number. */
    private const DEFAULT_LIMIT = 20;

    /** @var int Most a single call will return, whatever it asks for. */
    private const MAX_LIMIT = 100;

    /** @var array<int, string> Sort keys offered, as on the columns of the list. */
    private const SORTS = ['date_add', 'last_visit', 'sales', 'lastname', 'id_customer'];

    /** @var array<int, string> Directions offered, read by the schema and the check of the call alike. */
    private const ORDERS = ['desc', 'asc'];

    /** @var array<int, string> The yes/no filters of the list. */
    private const FLAGS = ['active', 'newsletter', 'partner_offers', 'is_guest'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_search_customers',
            Somcp::t('Search customers'),
            'Finds customers of this shop, as the list of Customers > Customers with its filters, '
                . 'newest registration first: one short line each with name, email, company, default '
                . 'group, sales, status, registration and last visit. Only the customers registered on '
                . 'this shop, even in a multistore that shares them. total_count gives all the matches: '
                . 'read the next page with offset rather than concluding from one page. No address, phone '
                . 'or birthday here: read one customer with somcp_get_customer, their orders with '
                . 'somcp_search_orders and customer_email.',
            [
                'type' => 'object',
                'properties' => [
                    'query' => [
                        'type' => 'string',
                        'description' => 'Words matched against the first name, last name, email and, in B2B mode, company; each '
                            . 'word must be found in one of them: "doe pub@" finds John DOE.',
                    ],
                    'email' => [
                        'type' => 'string',
                        'description' => 'Exact email address of the customer.',
                    ],
                    'ip_address' => [
                        'type' => 'string',
                        'description' => 'An IPv4 address, as last_connections[].ip_address of somcp_get_customer: the accounts that visited '
                            . 'from it, as Customers by IP address. A shared address can match several people.',
                    ],
                    'id_customer' => [
                        'type' => 'integer',
                        'description' => 'Only this customer, as the ID filter of the list (id_customer of an earlier '
                            . 'answer); another shop\'s, deleted or unknown gives an empty list. To read one in full, '
                            . 'use somcp_get_customer.',
                    ],
                    'id_default_group' => [
                        'type' => 'integer',
                        'description' => 'Default group of the customer, as the Group filter of the list '
                            . '(id_default_group of an earlier answer).',
                    ],
                    'id_group' => [
                        'type' => 'integer',
                        'description' => 'Members of a group (somcp_list_customer_groups), any default group, as '
                            . 'its View page. Its members_count also counts the shops sharing customers.',
                    ],
                    'id_gender' => [
                        'type' => 'integer',
                        'description' => 'Social title, by its id_gender from somcp_list_titles, as the Social title '
                            . 'filter of the list.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true for enabled accounts only, false for disabled ones only. '
                            . 'Both when left out.',
                    ],
                    'newsletter' => [
                        'type' => 'boolean',
                        'description' => 'true for the customers subscribed to the newsletter, false for '
                            . 'the others. Both when left out.',
                    ],
                    'partner_offers' => [
                        'type' => 'boolean',
                        'description' => 'true for the customers who accepted partner offers, false for '
                            . 'the others. Both when left out.',
                    ],
                    'is_guest' => [
                        'type' => 'boolean',
                        'description' => 'false for registered accounts only, true for guest accounts '
                            . 'only. Both when left out.',
                    ],
                    'date_from' => [
                        'type' => 'string',
                        'description' => 'Registered on or after this date, YYYY-MM-DD.',
                    ],
                    'date_to' => [
                        'type' => 'string',
                        'description' => 'Registered on or before this date, YYYY-MM-DD.',
                    ],
                    'sort' => [
                        'type' => 'string',
                        'enum' => self::SORTS,
                        'description' => 'What to order by: date_add (registration, the default), '
                            . 'last_visit, sales, lastname or id_customer.',
                    ],
                    'order' => [
                        'type' => 'string',
                        'enum' => self::ORDERS,
                        'description' => 'desc (the default) or asc.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, '
                            . 'for the social title and group names; a code the shop does not have is '
                            . 'refused. The shop default language when left out.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many customers to return, 20 by default and 100 at most.',
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'description' => 'How many to skip, to read the next page.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_READ],
            [self::class, 'handle'],
            // The customer list of the back office is where a merchant looks
            // for one by hand.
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
        // A misspelt filter, or a value of the wrong kind, used to be dropped
        // or replaced by the default order, and the assistant described the
        // whole list as the customers asked for: refused instead.
        $errors = self::problems($arguments);
        // A page out of range is refused with the other mistakes of the call:
        // read as another, it would answer a page the assistant did not ask for.
        [$limit, $offset] = SomcpTool::page($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT, $errors);

        $idShop = (int) Somcp::currentShop()->id;
        $language = SomcpTool::readLanguage($arguments, $idShop);
        // A language given and unknown is one more mistake of the same answer.
        $asked = array_key_exists('language', $arguments) && $arguments['language'] !== null && $arguments['language'] !== '';
        if ($asked && $language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        // A group or a title the shop does not have used to answer an empty
        // list, which the assistant read as "no such customer".
        foreach (['id_default_group', 'id_group'] as $key) {
            $idGroup = SomcpTool::id($arguments, $key);
            if ($idGroup > 0 && !SomcpToolListCatalogPriceRules::groupOfShop($idGroup, $idShop)) {
                $errors[] = SomcpTool::notFound($key, 'customer group', $idGroup, 'somcp_list_customer_groups');
            }
        }
        $idGender = SomcpTool::id($arguments, 'id_gender');
        if ($idGender > 0) {
            // Named in the language asked, or the shop default when it is not one of the shop's.
            $genders = SomcpToolCreateCustomer::genders($language !== null ? (int) $language[0]
                : (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop));
            if (!isset($genders[$idGender])) {
                $errors[] = SomcpToolCreateCustomer::genderProblem($genders);
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }
        // Left out, null means a shop whose default language cannot be read.
        if ($language === null) {
            return SomcpTool::languageRefused($idShop);
        }
        [$idLang, $iso] = $language;

        $count = self::query($arguments, $idShop);
        $count->select('COUNT(*)');
        $total = (int) Db::getInstance()->getValue($count);

        $page = self::query($arguments, $idShop);
        $page->select('c.`id_customer`, c.`firstname`, c.`lastname`, c.`email`, c.`company`');
        $page->select('c.`id_gender`, gl.`name` AS `social_title`, c.`id_default_group`, grl.`name` AS `default_group`');
        $page->select('c.`active`, c.`newsletter`, c.`optin`, c.`date_add`, c.`is_guest`');
        $page->select(self::salesExpression($idShop) . ' AS `sales`');
        $page->select(self::lastVisitExpression() . ' AS `last_visit`');
        $page->leftJoin('gender_lang', 'gl', 'gl.`id_gender` = c.`id_gender` AND gl.`id_lang` = ' . (int) $idLang);
        $page->leftJoin('group_lang', 'grl', 'grl.`id_group` = c.`id_default_group` AND grl.`id_lang` = ' . (int) $idLang);
        $page->orderBy(self::sort($arguments));
        $page->limit($limit, $offset);

        $currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, $idShop));
        $currencyIso = Validate::isLoadedObject($currency) ? (string) $currency->iso_code : '';

        $customers = [];
        foreach (Db::getInstance()->executeS($page) ?: [] as $row) {
            $customers[] = [
                'id_customer' => (int) $row['id_customer'],
                // What the id_gender filter takes, as somcp_get_customer
                // answers it: 0 when the customer has no title.
                'id_gender' => (int) $row['id_gender'],
                'social_title' => (string) ($row['social_title'] ?? ''),
                'firstname' => (string) $row['firstname'],
                'lastname' => (string) $row['lastname'],
                'email' => (string) $row['email'],
                'company' => (string) ($row['company'] ?? ''),
                'id_default_group' => (int) $row['id_default_group'],
                'default_group' => (string) ($row['default_group'] ?? ''),
                'sales_tax_incl' => round((float) $row['sales'], 2),
                'sales_currency' => $currencyIso,
                'active' => (bool) $row['active'],
                'newsletter' => (bool) $row['newsletter'],
                'partner_offers' => (bool) $row['optin'],
                'date_add' => SomcpTool::isoDate($row['date_add']),
                'last_visit' => SomcpTool::isoDate($row['last_visit']),
                'is_guest' => (bool) $row['is_guest'],
            ];
        }

        return SomcpTool::json([
            'customers' => $customers,
            'returned' => count($customers),
            // So the assistant knows there is more instead of concluding from
            // one page that it has seen everything.
            'total_count' => $total,
            'offset' => $offset,
            'language' => $iso,
        ]);
    }

    /**
     * The query both the count and the page are built on: the customers of the
     * shop and the filters, without what is selected.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     *
     * @return DbQuery
     */
    private static function query(array $arguments, int $idShop): DbQuery
    {
        $query = new DbQuery();
        $query->from('customer', 'c');
        // The shop comes from the token, never from the caller, and the grid
        // lists the shop's own customers even when customers are shared.
        $query->where('c.`id_shop` = ' . $idShop);
        // Deleting a customer while keeping their data only sets this flag;
        // the back office no longer lists them, and neither does this tool.
        $query->where('c.`deleted` = 0');

        $words = preg_split('/\s+/', SomcpTool::textFilter($arguments, 'query')) ?: [];
        // The company is only searched when B2B mode shows it, as the core
        // search does.
        $columns = ['c.`firstname`', 'c.`lastname`', 'c.`email`'];
        if (Configuration::get('PS_B2B_ENABLE', null, null, $idShop)) {
            $columns[] = 'c.`company`';
        }
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            $like = " LIKE '%" . pSQL($word) . "%'";
            $query->where('(' . implode(' OR ', array_map(static function (string $column) use ($like): string {
                return $column . $like;
            }, $columns)) . ')');
        }

        $email = SomcpTool::textFilter($arguments, 'email');
        if ($email !== '') {
            $query->where("c.`email` = '" . pSQL($email) . "'");
        }
        // The visits of an account, as Customer::searchByIp() reads them for the
        // search box, but within this tool's shop, paging and deleted rule.
        if (($ip = self::ipv4($arguments['ip_address'] ?? null)) !== null) {
            $query->where('EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'guest` gi'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'connections` ci ON ci.`id_guest` = gi.`id_guest`'
                . ' WHERE gi.`id_customer` = c.`id_customer` AND ci.`ip_address` = ' . $ip . ')');
        }
        foreach (['id_customer', 'id_default_group', 'id_gender'] as $key) {
            if (SomcpTool::id($arguments, $key) > 0) {
                $query->where('c.`' . $key . '` = ' . SomcpTool::id($arguments, $key));
            }
        }
        // A member of a group is a row of customer_group, as the View page of
        // the group lists them: a customer may belong to groups other than its
        // default one. One row per customer and group, so no duplicate.
        if (SomcpTool::id($arguments, 'id_group') > 0) {
            $query->innerJoin('customer_group', 'cg', 'cg.`id_customer` = c.`id_customer` AND cg.`id_group` = '
                . SomcpTool::id($arguments, 'id_group'));
        }
        // Each flag left out means "All", as on the list; the column is fixed
        // here, never taken from the caller.
        foreach (['active' => 'active', 'newsletter' => 'newsletter', 'partner_offers' => 'optin', 'is_guest' => 'is_guest'] as $key => $column) {
            if (isset($arguments[$key]) && is_bool($arguments[$key])) {
                $query->where('c.`' . $column . '` = ' . ($arguments[$key] ? 1 : 0));
            }
        }
        // Both dates included, from the first to the last second of the day,
        // as the Registration filter of the grid.
        if (($from = SomcpTool::day($arguments['date_from'] ?? null)) !== null) {
            $query->where("c.`date_add` >= '" . pSQL($from) . " 00:00:00'");
        }
        if (($to = SomcpTool::day($arguments['date_to'] ?? null)) !== null) {
            $query->where("c.`date_add` <= '" . pSQL($to) . " 23:59:59'");
        }

        return $query;
    }

    /**
     * What the customer spent in the shop's valid orders, tax included, in the
     * default currency.
     *
     * PrestaShop 8.0 sums the amount paid on its Sales column and 9.0 the tax
     * included total; one figure is returned on both so the answer does not
     * depend on the version, at the cost of differing from the 8.0 screen for
     * an order not fully paid. Public: the list of the customers a marketing
     * e-mail can go to gives and filters on the same figure.
     *
     * @param int $idShop
     *
     * @return string
     */
    public static function salesExpression(int $idShop): string
    {
        return 'IFNULL((SELECT SUM(o.`total_paid_tax_incl` / o.`conversion_rate`) FROM `' . _DB_PREFIX_ . 'orders` o'
            . ' WHERE o.`id_customer` = c.`id_customer` AND o.`valid` = 1 AND o.`id_shop` = ' . $idShop . '), 0)';
    }

    /**
     * The latest connection of any visitor tied to the customer, as the Last
     * visit column of the grid.
     *
     * @return string
     */
    private static function lastVisitExpression(): string
    {
        return '(SELECT MAX(co.`date_add`) FROM `' . _DB_PREFIX_ . 'connections` co'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'guest` g ON g.`id_guest` = co.`id_guest`'
            . ' WHERE g.`id_customer` = c.`id_customer`)';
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
        $errors = SomcpTool::unknownFields($arguments, array_merge(
            ['query', 'email', 'ip_address', 'id_customer', 'id_default_group', 'id_group', 'id_gender', 'date_from', 'date_to', 'sort', 'order', 'language', 'limit', 'offset'],
            self::FLAGS
        ));
        // A filter that is not a text is named with the other mistakes instead
        // of being dropped; the query reads the text again, checked by then.
        foreach (['query', 'email'] as $key) {
            SomcpTool::textFilter($arguments, $key, $errors);
        }
        foreach (['id_customer', 'id_default_group', 'id_group', 'id_gender'] as $key) {
            if (array_key_exists($key, $arguments) && SomcpTool::id($arguments, $key) === 0) {
                $errors[] = SomcpTool::notAnIdentifier($key);
            }
        }
        if (array_key_exists('ip_address', $arguments) && self::ipv4($arguments['ip_address']) === null) {
            $errors[] = 'ip_address: an IPv4 address, for example 192.0.2.10 - PrestaShop stores visits by IPv4 only';
        }
        foreach (self::FLAGS as $key) {
            if (array_key_exists($key, $arguments) && !is_bool($arguments[$key])) {
                $errors[] = $key . ': true or false';
            }
        }
        foreach (['date_from', 'date_to'] as $key) {
            if (array_key_exists($key, $arguments) && SomcpTool::day($arguments[$key]) === null) {
                $errors[] = $key . ': a date, YYYY-MM-DD';
            }
        }
        if (array_key_exists('sort', $arguments) && !in_array($arguments['sort'], self::SORTS, true)) {
            $errors[] = SomcpTool::oneOf('sort', self::SORTS);
        }
        if (array_key_exists('order', $arguments) && !in_array($arguments['order'], self::ORDERS, true)) {
            $errors[] = SomcpTool::oneOf('order', self::ORDERS);
        }

        return $errors;
    }

    /**
     * An IPv4 address as PrestaShop stores it in connections, or null.
     *
     * Connection::setNewConnection() keeps ip2long() of the visitor's address,
     * so an IPv6 address was never stored and could only match the 0 it is
     * read as: refused rather than answered with the wrong visitors.
     *
     * @param mixed $value
     *
     * @return int|null
     */
    private static function ipv4($value): ?int
    {
        if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return null;
        }
        $long = ip2long(trim($value));

        return $long === false ? null : (int) $long;
    }

    /**
     * The ORDER BY clause, from a fixed list only.
     *
     * @param array<string, mixed> $arguments
     *
     * @return string
     */
    private static function sort(array $arguments): string
    {
        $direction = isset($arguments['order']) && $arguments['order'] === 'asc' ? 'ASC' : 'DESC';
        // Each column is a literal chosen by a fixed key, so nothing the caller
        // sends reaches the clause. The identifier breaks ties, so a page never
        // repeats or skips a customer registered in the same second as another.
        switch ((string) ($arguments['sort'] ?? '')) {
            case 'last_visit':
                return '`last_visit` ' . $direction . ', c.`id_customer` ' . $direction;
            case 'sales':
                return '`sales` ' . $direction . ', c.`id_customer` ' . $direction;
            case 'lastname':
                return 'c.`lastname` ' . $direction . ', c.`id_customer` ' . $direction;
            case 'id_customer':
                return 'c.`id_customer` ' . $direction;
            default:
                return 'c.`date_add` ' . $direction . ', c.`id_customer` ' . $direction;
        }
    }
}

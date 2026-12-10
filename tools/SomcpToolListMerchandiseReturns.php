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
 * somcp_list_merchandise_returns - the list of Customer Service > Merchandise
 * Returns: the return requests customers sent from their account, with the
 * columns ID, Order ID, Status and Date issued.
 *
 * somcp_return_order_products refunds products from the order page, but the
 * requests customers make never showed: without this list an assistant asked
 * which returns are waiting has nothing to read.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListMerchandiseReturns
{
    /** @var int Returns given when the caller asks for no particular number. */
    private const DEFAULT_LIMIT = 20;

    /** @var int Most a single call will return, whatever it asks for. */
    private const MAX_LIMIT = 100;

    /**
     * Every column the list of the back office sorts on, each way, and the
     * ORDER BY it stands for. Read by the schema, the check of the call and
     * the query alike, so the query never takes the caller's string. Status
     * sorts on the name in the language read, as the column shows it.
     *
     * @var array<string, string>
     */
    private const SORTS = [
        'id_desc' => 'r.`id_order_return` DESC',
        'id_asc' => 'r.`id_order_return` ASC',
        'order_desc' => 'r.`id_order` DESC',
        'order_asc' => 'r.`id_order` ASC',
        'status_asc' => 'rsl.`name` ASC',
        'status_desc' => 'rsl.`name` DESC',
        'date_desc' => 'r.`date_add` DESC',
        'date_asc' => 'r.`date_add` ASC',
    ];

    /** @var array<int, string> */
    private const FIELDS = ['id_order_return', 'id_order', 'status_id', 'date_from', 'date_to', 'sort', 'language', 'limit', 'offset'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_merchandise_returns',
            Somcp::t('List the merchandise returns'),
            'Lists the merchandise returns of Customer Service > Merchandise Returns, the return requests '
                . 'customers sent from their account: identifier, order, status and date issued, newest first. '
                . 'Filters on the return, the order, the status (from somcp_list_return_statuses: they differ '
                . 'from one shop to the next) and the period. Products sent back by the merchant from an order are '
                . 'refunded with somcp_return_order_products, not listed here.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order_return' => [
                        'type' => 'integer',
                        'description' => 'Exact identifier of a return, the ID column.',
                    ],
                    'id_order' => [
                        'type' => 'integer',
                        'description' => 'Exact identifier of an order, from somcp_search_orders or somcp_get_order: '
                            . 'the returns asked for it.',
                    ],
                    'status_id' => [
                        'type' => 'integer',
                        'description' => 'A return status, an identifier from somcp_list_return_statuses: they are '
                            . 'specific to this shop.',
                    ],
                    'date_from' => [
                        'type' => 'string',
                        'description' => 'Earliest date issued, YYYY-MM-DD. Given alone, covers that whole day onwards.',
                    ],
                    'date_to' => [
                        'type' => 'string',
                        'description' => 'Latest date issued, YYYY-MM-DD, that day included.',
                    ],
                    'sort' => [
                        'type' => 'string',
                        'enum' => array_keys(self::SORTS),
                        'description' => 'Order of the results, on any column of the list, each way. Newest first '
                            . 'by default; equal values keep the order of id_order_return.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the '
                            . 'status names; a code the shop does not have is refused. The shop default language '
                            . 'when left out.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many returns to give, 20 by default and 100 at most.',
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'description' => 'How many to skip, to read the next page.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            // The scope of the return statuses, which the list filters on.
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminReturn')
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
        $idShop = Somcp::currentShopId();
        $errors = self::problems($arguments);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        // The count joins the same tables as the list, so total_count follows
        // every filter. The shop is the one of the order, as the back office
        // list restricts it, and comes from the token, never from the caller.
        $from = '`' . _DB_PREFIX_ . 'order_return` r
             INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = r.`id_order`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_return_state` rs ON rs.`id_order_return_state` = r.`state`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_return_state_lang` rsl
                    ON rsl.`id_order_return_state` = r.`state` AND rsl.`id_lang` = ' . (int) $idLang;
        $where = self::conditions($arguments, $idShop);

        $total = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM ' . $from . ' WHERE ' . $where);
        $limit = self::limit($arguments);
        $offset = max(0, (int) ($arguments['offset'] ?? 0));

        $rows = Db::getInstance()->executeS(
            'SELECT r.`id_order_return`, r.`id_order`, r.`id_customer`, r.`state`, r.`date_add`,
                    o.`reference`, rs.`color`, rsl.`name`
             FROM ' . $from . '
             WHERE ' . $where . '
             ORDER BY ' . self::sort($arguments) . '
             LIMIT ' . $offset . ', ' . $limit
        ) ?: [];

        $returns = [];
        foreach ($rows as $row) {
            $returns[] = [
                'id_order_return' => (int) $row['id_order_return'],
                'id_order' => (int) $row['id_order'],
                'order_reference' => (string) $row['reference'],
                'id_customer' => (int) $row['id_customer'],
                'status_id' => (int) $row['state'],
                'status' => (string) $row['name'],
                'status_color' => (string) $row['color'],
                'date_add' => SomcpTool::isoDate($row['date_add']),
            ];
        }

        return SomcpTool::json([
            'returns' => $returns,
            'returned' => count($returns),
            // So the assistant knows there is more instead of concluding from
            // one page that it has seen everything.
            'total_count' => $total,
            'offset' => $offset,
            // The language of the status names, as the write tools key texts.
            'language' => $iso,
            'next' => 'Read one with somcp_get_merchandise_return.',
        ]);
    }

    /**
     * Every problem of the call but the language, before anything is read.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<int, string>
     */
    private static function problems(array $arguments): array
    {
        $errors = SomcpTool::unknownFields($arguments, self::FIELDS);
        // A value that is not a whole number above 0 is a mistake to name, not
        // a filter to drop, as every other list reads its identifiers.
        foreach (['id_order_return', 'id_order'] as $key) {
            if (array_key_exists($key, $arguments) && SomcpTool::id($arguments, $key) === 0) {
                $errors[] = SomcpTool::notAnIdentifier($key);
            }
        }
        if (array_key_exists('status_id', $arguments)) {
            $idStatus = SomcpTool::id($arguments, 'status_id');
            if ($idStatus === 0) {
                $errors[] = SomcpTool::notAnIdentifier('status_id');
            } elseif (!Validate::isLoadedObject(new OrderReturnState($idStatus))) {
                $errors[] = SomcpTool::notFound('status_id', 'return status', $idStatus, 'somcp_list_return_statuses');
            }
        }
        // The rule and the wording of somcp_search_orders, so the same bounds
        // can be passed from one list to the other.
        foreach (['date_from', 'date_to'] as $key) {
            if (array_key_exists($key, $arguments) && SomcpTool::day($arguments[$key]) === null) {
                $errors[] = $key . ': a date, YYYY-MM-DD';
            }
        }
        if (array_key_exists('sort', $arguments) && (!is_string($arguments['sort']) || !isset(self::SORTS[$arguments['sort']]))) {
            $errors[] = SomcpTool::oneOf('sort', array_keys(self::SORTS));
        }

        return $errors;
    }

    /**
     * The WHERE clause, from the filters the caller gave once checked.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     *
     * @return string
     */
    private static function conditions(array $arguments, int $idShop): string
    {
        $conditions = ['o.`id_shop` = ' . $idShop];
        // Only whole numbers above 0 reach this point: problems() refuses the
        // rest. One no return has answers an empty list, as the filter of the
        // back office list does.
        foreach (['id_order_return' => 'r.`id_order_return`', 'id_order' => 'r.`id_order`', 'status_id' => 'r.`state`'] as $key => $column) {
            if (array_key_exists($key, $arguments)) {
                $conditions[] = $column . ' = ' . SomcpTool::id($arguments, $key);
            }
        }
        $from = SomcpTool::day($arguments['date_from'] ?? null);
        if ($from !== null) {
            $conditions[] = "r.`date_add` >= '" . pSQL($from) . " 00:00:00'";
        }
        $to = SomcpTool::day($arguments['date_to'] ?? null);
        if ($to !== null) {
            // The whole day, not up to midnight of it.
            $conditions[] = "r.`date_add` <= '" . pSQL($to) . " 23:59:59'";
        }

        return implode(' AND ', $conditions);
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
            ? $arguments['sort'] : 'id_desc';
        if ($sort === 'id_desc' || $sort === 'id_asc') {
            return self::SORTS[$sort];
        }
        // Equal values end on the identifier the same way, so a page read
        // twice holds the same rows and the next page never repeats one.
        $way = substr($sort, -4) === 'desc' ? 'DESC' : 'ASC';

        return self::SORTS[$sort] . ', r.`id_order_return` ' . $way;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return int
     */
    private static function limit(array $arguments): int
    {
        $limit = (int) ($arguments['limit'] ?? self::DEFAULT_LIMIT);

        return max(1, min(self::MAX_LIMIT, $limit));
    }
}

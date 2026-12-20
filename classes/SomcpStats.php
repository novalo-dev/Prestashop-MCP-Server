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
 * SomcpStats - the SQL fragments the statistics tools share.
 *
 * Several stats tools count a product's page views and read its stock the
 * exact same way the back office does. The queries used to live inside
 * somcp_list_best_sellers; they are here so every tool that needs them calls
 * one function rather than keeping its own copy, which is how the same figure
 * ends up computed two different ways.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpStats
{
    /**
     * The product page views statsdata recorded inside a period.
     *
     * statsdata stores page views per saved day range; the back office keeps
     * the ranges that lie inside the period, both ends included, and sums
     * their counters. $start and $end are SQL date-time literals already
     * quoted by the caller (for example "'2026-01-01 00:00:00'"), or both null
     * for every view ever recorded, as Stats > Catalog statistics counts them
     * without a period. The product
     * column is an outer-query reference such as p.`id_product`, so the
     * subquery stays correlated to the row being read.
     *
     * @param int $idShop shop the views are counted for
     * @param string|null $start quoted start literal, inclusive; null with $end for no period
     * @param string|null $end quoted end literal, inclusive; null with $start for no period
     * @param string $productColumn outer reference to the product id column
     *
     * @return string a scalar subquery, parentheses included
     */
    public static function pageViewsSubquery(int $idShop, ?string $start, ?string $end, string $productColumn): string
    {
        $period = $start !== null && $end !== null;

        return '(SELECT IFNULL(SUM(pv.`counter`), 0)
                FROM `' . _DB_PREFIX_ . 'page` pa
                INNER JOIN `' . _DB_PREFIX_ . 'page_type` pt ON pt.`id_page_type` = pa.`id_page_type`
                INNER JOIN `' . _DB_PREFIX_ . 'page_viewed` pv ON pv.`id_page` = pa.`id_page` AND pv.`id_shop` = ' . $idShop
                . ($period ? '
                INNER JOIN `' . _DB_PREFIX_ . 'date_range` dr ON dr.`id_date_range` = pv.`id_date_range`' : '') . '
                WHERE pa.`id_object` = ' . $productColumn . ' AND pt.`name` = \'product\''
                . ($period ? '
                    AND dr.`time_start` BETWEEN ' . $start . ' AND ' . $end . '
                    AND dr.`time_end` BETWEEN ' . $start . ' AND ' . $end : '') . ')';
    }

    /**
     * Whether page views are being recorded for a shop now.
     *
     * Save global page views (PS_STATSDATA_PAGESVIEWS) is off by default:
     * without it page_viewed stays empty and every count is a true 0, so the
     * tools that count views say so rather than read 0 as "never seen".
     *
     * @param int $idShop shop the setting is read for
     *
     * @return bool
     */
    public static function pageViewsRecorded(int $idShop): bool
    {
        return self::statsdataActive() && (bool) Configuration::get('PS_STATSDATA_PAGESVIEWS', null, null, $idShop);
    }

    /**
     * Whether statsdata records anything now.
     *
     * Its hook writes every visit and its origin (connections,
     * connections_source) with no setting of its own: uninstalled or disabled,
     * nothing new is written, and the tools say so rather than read 0 as
     * "nobody came".
     *
     * @return bool
     */
    public static function statsdataActive(): bool
    {
        return Module::isInstalled(SomcpNativeModules::STATSDATA) && Module::isEnabled(SomcpNativeModules::STATSDATA);
    }

    /**
     * The period compare_previous reads: the same number of days, ending the
     * day before the period asked, so a month is compared with the days just
     * before it. One place, so every tool that compares two periods compares
     * the same ones.
     *
     * @param string $dateFrom YYYY-MM-DD, already checked
     * @param string $dateTo YYYY-MM-DD, already checked, not before $dateFrom
     *
     * @return array{0: string, 1: string} the first and the last day, YYYY-MM-DD
     */
    public static function previousPeriod(string $dateFrom, string $dateTo): array
    {
        $days = (int) (new DateTime($dateFrom))->diff(new DateTime($dateTo))->days;
        $previousTo = (new DateTime($dateFrom))->modify('-1 day');
        $previousFrom = (clone $previousTo)->modify('-' . $days . ' day');

        return [$previousFrom->format('Y-m-d'), $previousTo->format('Y-m-d')];
    }

    /**
     * The quantity available for sale of a product, shop sharing applied.
     *
     * The total sits on the stock_available row without a combination; whether
     * it is read for the shop or for its group is decided by the core, through
     * addSqlShopRestriction, exactly as the back office reads it. The product
     * column is an outer-query reference such as p.`id_product`.
     *
     * @param Shop $shop shop the stock is read for
     * @param string $productColumn outer reference to the product id column
     *
     * @return string a scalar subquery, parentheses included
     */
    public static function productStockSubquery(Shop $shop, string $productColumn): string
    {
        return '(SELECT sa.`quantity` FROM `' . _DB_PREFIX_ . 'stock_available` sa
                WHERE sa.`id_product` = ' . $productColumn . ' AND sa.`id_product_attribute` = 0'
                . (string) StockAvailable::addSqlShopRestriction(null, $shop, 'sa') . ' LIMIT 1)';
    }
}

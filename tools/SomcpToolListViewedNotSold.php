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
 * somcp_list_viewed_not_sold - the products seen but not bought over a period.
 *
 * Reads the figures Stats > Product details shows one product at a time, for
 * every saved product of the shop at once: Total Viewed, Total bought and the
 * Conversion rate, most viewed first and lowest conversion first among equals,
 * so the products that get looked at and not bought stand out.
 *
 * Counted the way that screen counts: sales are valid orders dated by their
 * order date (not the invoice date best sellers uses), page views come from
 * the ranges statsdata saved inside the period. Page views are off by default,
 * so the answer says when none are recorded rather than reading as "unseen".
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListViewedNotSold
{
    /** @var int Products returned when the caller asks for no particular number. */
    private const DEFAULT_LIMIT = 20;

    /** @var int Most a single call will return. */
    private const MAX_LIMIT = 100;

    /** @var int A product nobody opened is list_unsold_products territory, not this one. */
    private const DEFAULT_MIN_PAGE_VIEWS = 1;

    /** @var string The module that records page views. */
    private const MODULE = SomcpNativeModules::STATSDATA;

    /** @var array<int, string> */
    private const FIELDS = ['date_from', 'date_to', 'id_category', 'id_product', 'min_page_views', 'language', 'limit', 'offset'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_list_viewed_not_sold',
            Somcp::t('List products viewed but not sold'),
            'Lists the products with their page views and sales over a period, most viewed first, so the ones '
                . 'seen but not bought stand out, as Stats > Product details shows one product at a time. page_views '
                . 'is Total Viewed, quantity_sold Total bought, conversion_rate units bought per view, '
                . 'revenue_tax_excl Sales tax excluded in the default currency, quantity what is available for sale. '
                . 'Page views need Save global page views on; while off none are added, so page_views covers only '
                . 'the time it was on, the answer saying so. Read '
                . 'only. Best sellers: somcp_list_best_sellers; a product\'s stock: somcp_get_stock.',
            [
                'type' => 'object',
                'properties' => [
                    'date_from' => [
                        'type' => 'string',
                        'description' => 'First day of the period (From:), YYYY-MM-DD, that day included.',
                    ],
                    'date_to' => [
                        'type' => 'string',
                        'description' => 'Last day of the period (To:), YYYY-MM-DD, that day included. Not before date_from.',
                    ],
                    'id_category' => [
                        'type' => 'integer',
                        'description' => 'Only the products of that category (Choose a category), from '
                            . 'somcp_list_categories. Every category when left out.',
                    ],
                    'id_product' => [
                        'type' => 'integer',
                        'description' => 'Only that product, the one clicked in Products available, from '
                            . 'somcp_search_products: its Details over the period, even with no view. Every '
                            . 'product when left out.',
                    ],
                    'min_page_views' => [
                        'type' => 'integer',
                        'description' => 'Fewest page views a product needs to be listed: 1 by default, so a '
                            . 'product nobody opened is left out, and 0 by default with id_product; 0 lists '
                            . 'every product.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, for '
                            . 'the product names; a code the shop does not have is refused. The shop default '
                            . 'language when left out.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many products to return, 20 by default and 100 at most.',
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'description' => 'How many to skip, to read the next page.',
                    ],
                ],
                'required' => ['date_from', 'date_to'],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminStats')
        ))->onModule(SomcpNativeModules::STATSDATA);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        // The shop comes from the token, never from the caller: sales, views
        // and products are all read for it.
        $shop = Somcp::currentShop();
        $idShop = (int) $shop->id;

        // Every mistake is reported in one answer, so the call is corrected
        // in one go (the shape of #169).
        $problems = SomcpTool::unknownFields($arguments, self::FIELDS);

        // The texts of somcp_list_best_sellers, which takes the period the same way.
        $dateFrom = SomcpTool::day($arguments['date_from'] ?? null);
        if ($dateFrom === null) {
            $problems[] = 'date_from: a date, YYYY-MM-DD';
        }
        $dateTo = SomcpTool::day($arguments['date_to'] ?? null);
        if ($dateTo === null) {
            $problems[] = 'date_to: a date, YYYY-MM-DD';
        }
        if ($dateFrom !== null && $dateTo !== null && $dateTo < $dateFrom) {
            $problems[] = 'date_to: a date not before date_from';
        }

        // The page of one product shows its Details even when nobody viewed
        // it, so asked for one product the tool answers it rather than nothing.
        $minPageViews = array_key_exists('id_product', $arguments) && $arguments['id_product'] !== null
            ? 0
            : self::DEFAULT_MIN_PAGE_VIEWS;
        if (array_key_exists('min_page_views', $arguments) && $arguments['min_page_views'] !== null) {
            if (!is_int($arguments['min_page_views']) || $arguments['min_page_views'] < 0) {
                $problems[] = 'min_page_views: a whole number, 0 at least';
            } else {
                $minPageViews = (int) $arguments['min_page_views'];
            }
        }

        $idCategory = 0;
        if (array_key_exists('id_category', $arguments) && $arguments['id_category'] !== null) {
            // Read as every tool reads an identifier: "3" is the category 3,
            // while an array or a word is never one, so no cast filters on a
            // category nobody asked for.
            $value = SomcpTool::id($arguments, 'id_category');
            if ($value <= 0) {
                $problems[] = SomcpTool::notAnIdentifier('id_category');
            } elseif (SomcpToolUpdateCategory::existingCategory($value, $idShop) === null) {
                $problems[] = SomcpTool::notFound('id_category', 'category', $value, 'somcp_list_categories');
            } else {
                $idCategory = $value;
            }
        }

        $idProduct = 0;
        if (array_key_exists('id_product', $arguments) && $arguments['id_product'] !== null) {
            $idProduct = SomcpTool::id($arguments, 'id_product');
            if ($idProduct <= 0) {
                $problems[] = SomcpTool::notAnIdentifier('id_product');
            }
        }

        $limit = self::DEFAULT_LIMIT;
        if (array_key_exists('limit', $arguments) && $arguments['limit'] !== null) {
            if (!is_int($arguments['limit']) || $arguments['limit'] < 1 || $arguments['limit'] > self::MAX_LIMIT) {
                $problems[] = 'limit: a whole number from 1 to ' . self::MAX_LIMIT;
            } else {
                // Cast although checked: the value goes into the LIMIT clause.
                $limit = (int) $arguments['limit'];
            }
        }
        $offset = 0;
        if (array_key_exists('offset', $arguments) && $arguments['offset'] !== null) {
            if (!is_int($arguments['offset']) || $arguments['offset'] < 0) {
                $problems[] = 'offset: a whole number, 0 at least';
            } else {
                $offset = (int) $arguments['offset'];
            }
        }

        $language = SomcpTool::readLanguage($arguments, $idShop);
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $problems[] = SomcpTool::languageProblem($idShop);
        }

        // Found as somcp_audit_product_schema finds it: a product of another
        // shop, or one the back office is still creating, is not this shop's.
        $idLangFound = $language !== null ? (int) $language[0] : (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        if ($idProduct > 0 && SomcpToolGetProduct::locate($idProduct, $idLangFound, $idShop) === null) {
            $problems[] = SomcpTool::notFound('id_product', 'product', $idProduct, 'somcp_search_products');
        }

        if ($problems !== [] || $dateFrom === null || $dateTo === null || $language === null) {
            return SomcpTool::refused('read', $problems);
        }

        [$idLang, $iso] = $language;

        // Save global page views (PS_STATSDATA_PAGESVIEWS) is off by default:
        // without it page_viewed stays empty and every count is a true 0.
        $pageViewsRecorded = Module::isInstalled(self::MODULE) && Module::isEnabled(self::MODULE)
            && (bool) Configuration::get('PS_STATSDATA_PAGESVIEWS', null, null, $idShop);

        $db = Db::getInstance();
        // Whole days: an order placed at 18:00 on the last day counts.
        $start = "'" . pSQL($dateFrom) . " 00:00:00'";
        $end = "'" . pSQL($dateTo) . " 23:59:59'";

        $pageViews = SomcpStats::pageViewsSubquery($idShop, $start, $end, 'p.`id_product`');
        $stock = SomcpStats::productStockSubquery($shop, 'p.`id_product`');

        // Sales dated by the order date, as Stats > Product details does, not
        // by the invoice date somcp_list_best_sellers uses; amounts divided by
        // the order's conversion rate so the total is in the default currency.
        $sales = 'SELECT od.`product_id` AS `id_product`,
                    SUM(od.`product_quantity`) AS `quantity_sold`,
                    SUM(od.`total_price_tax_excl` / o.`conversion_rate`) AS `revenue_tax_excl`
                FROM `' . _DB_PREFIX_ . 'order_detail` od
                INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = od.`id_order`
                WHERE o.`valid` = 1 AND o.`id_shop` = ' . $idShop . '
                    AND o.`date_add` BETWEEN ' . $start . ' AND ' . $end . '
                GROUP BY od.`product_id`';

        // Every saved product of the shop, its sales left-joined so a product
        // seen and never bought still appears.
        $computed = 'SELECT p.`id_product`, p.`reference`,
                    (SELECT pl.`name` FROM `' . _DB_PREFIX_ . 'product_lang` pl
                        WHERE pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . $idShop . ') AS `name`,
                    IFNULL(s.`quantity_sold`, 0) AS `quantity_sold`,
                    IFNULL(s.`revenue_tax_excl`, 0) AS `revenue_tax_excl`,
                    ' . $pageViews . ' AS `page_views`,
                    ' . $stock . ' AS `quantity`,
                    ps.`active`
                FROM `' . _DB_PREFIX_ . 'product` p
                INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . '
                LEFT JOIN (' . $sales . ') s ON s.`id_product` = p.`id_product`
                WHERE p.`state` = ' . (int) Product::STATE_SAVED
                . ($idCategory > 0
                    ? ' AND p.`id_product` IN (SELECT cp.`id_product` FROM `' . _DB_PREFIX_ . 'category_product` cp WHERE cp.`id_category` = ' . $idCategory . ')'
                    : '')
                . ($idProduct > 0 ? ' AND p.`id_product` = ' . (int) $idProduct : '');

        // The page-view filter is on a computed column, so it is applied
        // around the computed rows rather than in a HAVING without a group.
        $filtered = 'SELECT t.* FROM (' . $computed . ') t WHERE t.`page_views` >= ' . (int) $minPageViews;

        $total = (int) $db->getValue('SELECT COUNT(*) FROM (' . $filtered . ') u');

        // Most viewed first, then the lowest conversion (seen and not bought)
        // first among equals; a product with no view sorts last on both.
        $rows = $db->executeS(
            $filtered . '
             ORDER BY t.`page_views` DESC,
                      IF(t.`page_views` = 0, NULL, t.`quantity_sold` / t.`page_views`) ASC,
                      t.`id_product` ASC
             LIMIT ' . (int) $offset . ', ' . (int) $limit
        ) ?: [];

        $products = [];
        foreach ($rows as $row) {
            $views = (int) $row['page_views'];
            $sold = (int) $row['quantity_sold'];
            $products[] = [
                'id_product' => (int) $row['id_product'],
                'reference' => (string) $row['reference'],
                'name' => (string) ($row['name'] ?? ''),
                'page_views' => $views,
                'quantity_sold' => $sold,
                'revenue_tax_excl' => round((float) $row['revenue_tax_excl'], 2),
                // Units bought per view, as the screen; undefined with no view.
                'conversion_rate' => $views > 0 ? round($sold / $views, 2) : null,
                'quantity' => (int) ($row['quantity'] ?? 0),
                'active' => (bool) $row['active'],
            ];
        }

        $answer = [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'language' => $iso,
            'page_views_recorded' => $pageViewsRecorded,
            'products' => $products,
            'returned' => count($products),
            'total_count' => $total,
            'offset' => $offset,
        ];
        if (!$pageViewsRecorded) {
            $answer['note'] = 'Page views are not being recorded now: Save global page views is off (Modules > '
                . 'Module Manager > Data mining for statistics > Configure), so page_views counts only the time it '
                . 'was on in the period, if any. The sales figures are real.';
        }

        return SomcpTool::json($answer);
    }
}

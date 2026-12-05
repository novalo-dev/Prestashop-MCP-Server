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

namespace Novalo\Somcp\PsMcpServer;

use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpSchema;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpToolAnnotations;

if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * The stats tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Stats extends Tools
{
    #[PsMcpTool(
        name: 'somcp_get_sales_summary',
        title: 'Get a sales summary',
        description: 'Returns the sales of a period as Stats Dashboard and Sales and orders count them: valid orders dated by invoice date, tax excluded, in the default currency. revenue_tax_excl is Revenue, sales_tax_excl is Sales (credit slips taken off). Also orders, products bought, average basket, new customers, and orders_by_status: every order placed in the period, dated by order date, per latest status. previous with compare_previous. The orders behind the figures are somcp_search_orders; the products that sold most are somcp_list_best_sellers.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'stats']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'date_from' => [
                'type' => 'string',
                'description' => 'First day of the period, YYYY-MM-DD, that day included, in the shop\'s time zone.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Last day of the period, YYYY-MM-DD, that day included. Not before date_from.',
            ],
            'compare_previous' => [
                'type' => 'boolean',
                'description' => 'Also return, in previous, the same figures for the period of the same length that ends the day before date_from.',
            ],
            'delivery_country' => [
                'type' => 'string',
                'description' => 'ISO code of a country, for example FR: only the orders delivered there, as the All countries filter of Sales and orders. Every country when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the status names; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'date_from',
            'date_to',
        ],
        'additionalProperties' => false,
    ])]
    public function getSalesSummary($date_from = null, $date_to = null, $compare_previous = null, $delivery_country = null, $language = null): string
    {
        return $this->call('somcp_get_sales_summary', [
            'date_from' => $date_from,
            'date_to' => $date_to,
            'compare_previous' => $compare_previous,
            'delivery_country' => $delivery_country,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_best_sellers',
        title: 'List best-selling products',
        description: 'Lists the products that sold most over a period, like Stats > Best-selling products: valid orders dated by invoice date, combinations merged, tax excluded, in the default currency. average_price_tax_excl is Price sold, revenue_tax_excl is Sales (credit slips not taken off), page_views is 0 when not recorded, quantity is what is available for sale. A product deleted since is not listed. Totals are somcp_get_sales_summary, the orders behind a product somcp_search_orders (dated by order date), the stock of each combination somcp_get_stock.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'stats']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'date_from' => [
                'type' => 'string',
                'description' => 'First day of the period (From:), YYYY-MM-DD, that day included, in the shop\'s time zone.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Last day of the period (To:), YYYY-MM-DD, that day included. Not before date_from.',
            ],
            'sort' => [
                'type' => 'string',
                'enum' => [
                    'sales',
                    'quantity_sold',
                    'quantity_sold_per_day',
                    'average_price_tax_excl',
                    'page_views',
                ],
                'description' => 'Column to sort on, always highest first: sales (default, as the screen), quantity_sold, quantity_sold_per_day, average_price_tax_excl or page_views.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the product names; a code the shop does not have is refused. The shop default language when left out.',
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
        'required' => [
            'date_from',
            'date_to',
        ],
        'additionalProperties' => false,
    ])]
    public function listBestSellers($date_from = null, $date_to = null, $sort = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_best_sellers', [
            'date_from' => $date_from,
            'date_to' => $date_to,
            'sort' => $sort,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }
}

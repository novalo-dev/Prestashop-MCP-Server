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
 * The stock tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Stock extends Tools
{
    #[PsMcpTool(
        name: 'somcp_get_stock',
        title: 'Get the stock of a product',
        description: 'Returns the stock of one product, like the Stock page of the catalogue: quantity is what the storefront can sell, physical_quantity what is on the shelves, reserved_quantity what orders not shipped yet hold, and reserved_by lists those orders. A product with combinations gives its total and one line per combination with its attributes (Size: M). low_stock_threshold is the alert level, null when none is set. To find what runs low across the catalogue, use somcp_list_low_stock.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'stock']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'Identifier of the product, from somcp_search_products.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_product',
        ],
        'additionalProperties' => false,
    ])]
    public function getStock($id_product = null, $language = null): string
    {
        return $this->call('somcp_get_stock', [
            'id_product' => $id_product,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_low_stock',
        title: 'List low stock',
        description: 'Lists what runs low, like the Stock page: one line per product without combinations and per combination whose sellable quantity is at or under a threshold, lowest first. Without threshold, each line uses its own low stock level, or 0 when none is set; threshold on each line is the level used. For the attributes and the physical and reserved quantities of a line, or the stock of one known product, use somcp_get_stock. total_count counts every match: read the next page with offset rather than concluding from one page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'stock']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'threshold' => [
                'type' => 'integer',
                'description' => 'Quantity at or under which a line counts as low. When absent, each line uses its own low stock level, and 0 when none is set.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true (the default) for enabled products only, false for disabled ones only, the Status filter of the product list.',
            ],
            'id_category' => [
                'type' => 'integer',
                'description' => 'Keep the products associated with this category, its default one or not. From somcp_list_categories, never guessed.',
            ],
            'id_supplier' => [
                'type' => 'integer',
                'description' => 'Keep the products whose default supplier this is. From somcp_list_suppliers, never guessed.',
            ],
            'search' => [
                'type' => 'string',
                'description' => 'Part of a product name, product or combination reference, combination attribute (Black, Size - M) or supplier name, as the Catalog > Stock search box; on PrestaShop 9 also EAN-13, ISBN, UPC or MPN.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the product names and the search; a code the shop does not have is refused. The shop default language when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many lines to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listLowStock($threshold = null, $active = null, $id_category = null, $id_supplier = null, $search = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_low_stock', [
            'threshold' => $threshold,
            'active' => $active,
            'id_category' => $id_category,
            'id_supplier' => $id_supplier,
            'search' => $search,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_stock_movements',
        title: 'List stock movements',
        description: 'Lists the stock movements of the shop, newest first, like the Movements tab of the Stock page: who changed a quantity, when, by how much (signed) and why, with the order when there is one. types and employees list the values the filters take. For the current quantities use somcp_get_stock, for what runs low somcp_list_low_stock, to change one somcp_set_stock_quantity. total_count counts every match: read the next page with offset.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'stock']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'Movements of this product only. From somcp_search_products, never guessed.',
            ],
            'id_product_attribute' => [
                'type' => 'integer',
                'description' => 'Movements of this combination of id_product only, which it requires. From somcp_get_stock.',
            ],
            'search' => [
                'type' => 'string',
                'description' => 'Part of a product name, product or combination reference, combination attribute (Black, Size - M) or supplier name, as the Catalog > Stock search box; on PrestaShop 9 also EAN-13, ISBN, UPC or MPN.',
            ],
            'id_stock_mvt_reason' => [
                'type' => 'integer',
                'description' => 'One movement type, from types of a previous answer: the identifiers differ from one shop to another.',
            ],
            'id_employee' => [
                'type' => 'integer',
                'description' => 'Movements made by this employee, from employees of a previous answer.',
            ],
            'date_from' => [
                'type' => 'string',
                'description' => 'First day of the period, YYYY-MM-DD, included.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Last day of the period, YYYY-MM-DD, included up to 23:59:59.',
            ],
            'id_category' => [
                'type' => 'integer',
                'description' => 'Products filed under this category. From somcp_list_categories, never guessed.',
            ],
            'id_supplier' => [
                'type' => 'integer',
                'description' => 'Products whose default supplier this is. From somcp_list_suppliers, never guessed.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled products only, false for disabled ones only; both when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the product, attribute and type names; a code the shop does not have is refused. The shop default language when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many movements to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listStockMovements($id_product = null, $id_product_attribute = null, $search = null, $id_stock_mvt_reason = null, $id_employee = null, $date_from = null, $date_to = null, $id_category = null, $id_supplier = null, $active = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_stock_movements', [
            'id_product' => $id_product,
            'id_product_attribute' => $id_product_attribute,
            'search' => $search,
            'id_stock_mvt_reason' => $id_stock_mvt_reason,
            'id_employee' => $id_employee,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'id_category' => $id_category,
            'id_supplier' => $id_supplier,
            'active' => $active,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_stock_quantity',
        title: 'Set the stock of a product',
        description: 'Changes the sellable quantity of one product without combinations or of one combination, like the quantity field of the Stock page, recorded as a stock movement. Give quantity (preferred) or delta, never both. A product with combinations needs id_product_attribute, from somcp_get_stock. A pack whose stock is worked out from its products cannot be set. Find the product with somcp_search_products, never guess an identifier; anything else about it is somcp_update_product. One per call. Not to be retried on a lost answer, above all with delta: check with somcp_get_stock.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'stock']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'Identifier of the product, from somcp_search_products.',
            ],
            'id_product_attribute' => [
                'type' => 'integer',
                'description' => 'Identifier of the combination, from somcp_get_stock. Required for a product with combinations, refused for one without.',
            ],
            'quantity' => [
                'type' => 'integer',
                'description' => 'The new quantity the storefront can sell. Give this or delta.',
            ],
            'delta' => [
                'type' => 'integer',
                'description' => 'A movement: positive to add stock, negative to remove some. Give this or quantity. Never retried.',
            ],
        ],
        'required' => [
            'id_product',
        ],
        'additionalProperties' => false,
    ])]
    public function setStockQuantity($id_product = null, $id_product_attribute = null, $quantity = null, $delta = null): string
    {
        return $this->call('somcp_set_stock_quantity', [
            'id_product' => $id_product,
            'id_product_attribute' => $id_product_attribute,
            'quantity' => $quantity,
            'delta' => $delta,
        ]);
    }
}

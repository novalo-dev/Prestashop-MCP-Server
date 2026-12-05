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
 * The sales tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Sales extends Tools
{
    #[PsMcpTool(
        name: 'somcp_create_cart_rule',
        title: 'Create a cart rule',
        description: 'Creates one cart rule, a voucher with a code or a discount applied on its own, as Catalog > Discounts > Cart Rules > Add new. Fields have the names and shapes of somcp_get_cart_rule. Created off unless active is true: confirm with the merchant first. restrictions: countries, carriers, groups, product selection and other rules it combines with; shops stay in the back office. Not for changing a rule, nor for catalogue price rules. Not to be retried: if the answer is lost, look for the rule with somcp_list_cart_rules first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. The name must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. Required. Name shown to the customer, one per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. 254 characters at most.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'description' => [
                'type' => 'string',
                'description' => 'For the merchant only, never shown to customers.',
            ],
            'code' => [
                'type' => 'string',
                'description' => 'Merchant. The code the customer types. Empty: the rule applies on its own to every cart that meets its conditions. A code another rule has is refused.',
            ],
            'highlight' => [
                'type' => 'boolean',
                'description' => 'Show the voucher in the cart when it is not added yet. False by default.',
            ],
            'partial_use' => [
                'type' => 'boolean',
                'description' => 'Keep what is left of an amount for later. True by default.',
            ],
            'priority' => [
                'type' => 'integer',
                'description' => 'Order the rules apply in, 1 first. 1 by default.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Status. False by default, so the merchant reads the rule before customers see it.',
            ],
            'id_customer' => [
                'type' => [
                    'integer',
                    'null',
                ],
                'description' => 'Limit to a single customer, from somcp_search_customers. Null: everyone.',
            ],
            'date_from' => [
                'type' => 'string',
                'description' => 'Valid from, ISO 8601, converted to the shop\'s time zone; without an offset, the shop\'s time. Now by default.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Valid to, same format. One month after now by default.',
            ],
            'minimum_amount' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Minimum amount of the cart: {"value": 50, "currency": "EUR", "tax_included": false, "shipping_included": false}; currency defaults to the shop\'s. Null: none.',
            ],
            'quantity' => [
                'type' => 'integer',
                'description' => 'Total available. 1 by default.',
            ],
            'quantity_per_user' => [
                'type' => 'integer',
                'description' => 'Total available for each user. 1 by default.',
            ],
            'free_shipping' => [
                'type' => 'boolean',
                'description' => 'Free shipping. False by default.',
            ],
            'reduction' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Apply a discount: {"type": "percent", "value": 10} or {"type": "amount", "value": 5, "currency": "EUR", "tax_included": true}. Null: none. A rule needs a discount, free shipping or a gift.',
            ],
            'reduction_applies_to' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Apply a discount to: order (default), specific_product (with id_product in reduction, or {"type": "specific_product", "id_product": 12}), and for a percent only cheapest_product or selected_products.',
            ],
            'reduction_exclude_special' => [
                'type' => 'boolean',
                'description' => 'Exclude discounted products, for a percent. False by default.',
            ],
            'gift' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Send a free gift: {"id_product": 3, "id_product_attribute": 13}, the combination from somcp_get_product, required when the product has some. Null: none.',
            ],
            'restrictions' => [
                'type' => 'object',
                'description' => 'As somcp_get_cart_rule gives it; null: none; cart_rule []: combines with none. product: [{"quantity", "rules": [{"type", "values"}]}], type: products, attributes, categories, manufacturers, suppliers.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createCartRule($languages = null, $name = null, $description = null, $code = null, $highlight = null, $partial_use = null, $priority = null, $active = null, $id_customer = null, $date_from = null, $date_to = null, $minimum_amount = null, $quantity = null, $quantity_per_user = null, $free_shipping = null, $reduction = null, $reduction_applies_to = null, $reduction_exclude_special = null, $gift = null, $restrictions = null): string
    {
        return $this->call('somcp_create_cart_rule', [
            'languages' => $languages,
            'name' => $name,
            'description' => $description,
            'code' => $code,
            'highlight' => $highlight,
            'partial_use' => $partial_use,
            'priority' => $priority,
            'active' => $active,
            'id_customer' => $id_customer,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'minimum_amount' => $minimum_amount,
            'quantity' => $quantity,
            'quantity_per_user' => $quantity_per_user,
            'free_shipping' => $free_shipping,
            'reduction' => $reduction,
            'reduction_applies_to' => $reduction_applies_to,
            'reduction_exclude_special' => $reduction_exclude_special,
            'gift' => $gift,
            'restrictions' => $restrictions,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_catalog_price_rule',
        title: 'Create a catalogue price rule',
        description: 'Creates one catalogue price rule, as Catalog > Discounts > Catalog Price Rules > Add new, and applies it to its products at once: confirm with the merchant first. Fields have the names of somcp_list_catalog_price_rules. In condition_groups, a product must meet every condition of one group, and one group is enough; none means every product. Not for a voucher, nor one product\'s own price. Not to be retried: if the answer is lost, look with somcp_list_catalog_price_rules.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Name, 255 characters at most.',
            ],
            'currency' => [
                'type' => 'string',
                'description' => 'ISO code of a currency of the shop. All currencies when left out.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'ISO code of a country. All countries when left out.',
            ],
            'id_group' => [
                'type' => 'integer',
                'description' => 'A customer group from somcp_list_customer_groups, 0 (the default) for all.',
            ],
            'from_quantity' => [
                'type' => 'integer',
                'description' => 'From quantity, 1 by default.',
            ],
            'price' => [
                'type' => 'number',
                'description' => 'A fixed price tax excluded, or -1 (the default) to leave each product\'s price.',
            ],
            'reduction_type' => [
                'type' => 'string',
                'enum' => [
                    'amount',
                    'percentage',
                ],
                'description' => 'amount (the default) or percentage.',
            ],
            'reduction' => [
                'type' => 'number',
                'description' => 'An amount, or for a percentage the fraction (0.1 for 10 %).',
            ],
            'reduction_tax' => [
                'type' => 'boolean',
                'description' => 'True (the default) for an amount tax included, false for tax excluded.',
            ],
            'from' => [
                'type' => 'string',
                'description' => 'Start, ISO 8601 as somcp_list_catalog_price_rules gives it, converted to the shop\'s time zone; without an offset, the shop\'s time. No start when left out.',
            ],
            'to' => [
                'type' => 'string',
                'description' => 'End, ISO 8601, read as from, not before from. No end when left out.',
            ],
            'condition_groups' => [
                'type' => 'array',
                'description' => 'Groups of conditions, each a list of {"type": "category", "id_category": 4}; types category, manufacturer, supplier, attribute, feature (id_feature_value).',
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                    ],
                ],
            ],
        ],
        'required' => [
            'name',
            'reduction',
        ],
        'additionalProperties' => false,
    ])]
    public function createCatalogPriceRule($name = null, $currency = null, $country = null, $id_group = null, $from_quantity = null, $price = null, $reduction_type = null, $reduction = null, $reduction_tax = null, $from = null, $to = null, $condition_groups = null): string
    {
        return $this->call('somcp_create_catalog_price_rule', [
            'name' => $name,
            'currency' => $currency,
            'country' => $country,
            'id_group' => $id_group,
            'from_quantity' => $from_quantity,
            'price' => $price,
            'reduction_type' => $reduction_type,
            'reduction' => $reduction,
            'reduction_tax' => $reduction_tax,
            'from' => $from,
            'to' => $to,
            'condition_groups' => $condition_groups,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_cart_rule',
        title: 'Delete a cart rule',
        description: 'Deletes one cart rule of Catalog > Discounts > Cart Rules, as its Delete, with every condition and action: it leaves the carts in progress, and orders that used it keep their discount. Cannot be undone: ask first, and to stop a promotion without losing it use somcp_set_cart_rule_active. id_cart_rule from somcp_list_cart_rules. The answer holds the rule as it was. Not to be retried: if the answer is lost, read somcp_get_cart_rule first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cart_rule' => [
                'type' => 'integer',
                'description' => 'The rule to delete, the ID column of somcp_list_cart_rules.',
            ],
        ],
        'required' => [
            'id_cart_rule',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCartRule($id_cart_rule = null): string
    {
        return $this->call('somcp_delete_cart_rule', [
            'id_cart_rule' => $id_cart_rule,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_cart_rule',
        title: 'Get a cart rule',
        description: 'Returns every field of one cart rule, as the three tabs Information, Conditions and Actions of Catalog > Discounts > Cart Rules > Edit show it: name in every language, code, dates, minimum amount, quantities, each restriction as a list of identifiers and names, and what the rule gives. Read only. To find a rule use somcp_list_cart_rules. Catalogue price rules are not cart rules.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cart_rule' => [
                'type' => 'integer',
                'description' => 'The rule\'s identifier, the ID column of somcp_list_cart_rules.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of an active language of the shop, for example fr, for the names of the restrictions and the gift. The shop default when left out. The rule\'s name comes in every language.',
            ],
        ],
        'required' => [
            'id_cart_rule',
        ],
        'additionalProperties' => false,
    ])]
    public function getCartRule($id_cart_rule = null, $language = null): string
    {
        return $this->call('somcp_get_cart_rule', [
            'id_cart_rule' => $id_cart_rule,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_abandoned_carts',
        title: 'List abandoned carts',
        description: 'Lists the carts of this shop that hold products and never became an order, newest first, as the Abandoned cart rows of Orders > Shopping Carts: a cart counts as abandoned when it has no order and was created more than 24 hours ago. Gives the customer, whether they are online, the carrier, the products total tax excluded and included, and the three most expensive lines. Read only: nobody is contacted. For placed orders use somcp_search_orders, for one customer\'s history somcp_get_customer, for sales figures somcp_get_sales_summary.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'older_than_hours' => [
                'type' => 'integer',
                'description' => 'Age a cart without an order must have, in hours since it was created. 24 by default, the back office rule; 1 at least.',
            ],
            'date_from' => [
                'type' => 'string',
                'description' => 'Earliest creation date of the cart (the Date column), YYYY-MM-DD.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Latest creation date of the cart, YYYY-MM-DD, that day included. Not before date_from.',
            ],
            'with_customer' => [
                'type' => 'boolean',
                'description' => 'True for the carts linked to a customer account, guest accounts included; false for the carts without one.',
            ],
            'customer_name' => [
                'type' => 'string',
                'description' => 'First name, last name, or both, of the customer, whole or partial.',
            ],
            'online' => [
                'type' => 'boolean',
                'description' => 'True for the carts whose visitor was on the shop in the last 30 minutes (the Online column), false for the others.',
            ],
            'id_cart' => [
                'type' => 'integer',
                'description' => 'The cart, from the ID column of Orders > Shopping Carts. A cart that is not abandoned (it has an order, is empty or is too recent) gives an empty list.',
            ],
            'id_carrier' => [
                'type' => 'integer',
                'description' => 'The carrier chosen in the cart, from somcp_list_carriers. Carts saved before the carrier was edited are found too.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for the product names. The shop default when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many carts to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listAbandonedCarts($older_than_hours = null, $date_from = null, $date_to = null, $with_customer = null, $customer_name = null, $online = null, $id_cart = null, $id_carrier = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_abandoned_carts', [
            'older_than_hours' => $older_than_hours,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'with_customer' => $with_customer,
            'customer_name' => $customer_name,
            'online' => $online,
            'id_cart' => $id_cart,
            'id_carrier' => $id_carrier,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_cart_rules',
        title: 'List cart rules',
        description: 'Lists the cart rules of this shop - vouchers the customer types a code for, and discounts applied on their own - newest first unless sorted otherwise, as the list Catalog > Discounts > Cart Rules shows them, with what each one gives in one line. Read only: this is the list, not one rule\'s full conditions and restrictions. For the vouchers used on one order use somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'active' => [
                'type' => 'boolean',
                'description' => 'True for the rules that are on (the Status column), false for the ones that are off.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the rule\'s name, without case, as the Name filter of the list.',
            ],
            'code' => [
                'type' => 'string',
                'description' => 'Part of the code, without case, as the Code filter. To split the rules that have a code from the ones applied on their own, use has_code rather than an empty code.',
            ],
            'has_code' => [
                'type' => 'boolean',
                'description' => 'True for the rules with a code (vouchers the customer types), false for the rules applied on their own, with no code.',
            ],
            'current' => [
                'type' => 'boolean',
                'description' => 'True keeps only the rules valid right now: their Valid From/To period holds the shop\'s current time and they have uses left (Quantity above 0).',
            ],
            'priority' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'The rules of exactly this Priority, 1 at least.',
            ],
            'quantity_min' => [
                'type' => 'integer',
                'minimum' => 0,
                'description' => 'Lowest Quantity, the uses left, included.',
            ],
            'quantity_max' => [
                'type' => 'integer',
                'minimum' => 0,
                'description' => 'Highest Quantity, the uses left, included: 0 lists the rules with no use left.',
            ],
            'expiration_date_from' => [
                'type' => 'string',
                'description' => 'Earliest Expiration date (date_to of each rule), YYYY-MM-DD in the shop\'s time zone, that day included.',
            ],
            'expiration_date_to' => [
                'type' => 'string',
                'description' => 'Latest Expiration date, YYYY-MM-DD, that day included. Not before expiration_date_from.',
            ],
            'sort' => [
                'type' => 'string',
                'enum' => [
                    'id_desc',
                    'id_asc',
                    'name_asc',
                    'name_desc',
                    'priority_asc',
                    'priority_desc',
                    'code_asc',
                    'code_desc',
                    'quantity_asc',
                    'quantity_desc',
                    'expiration_date_asc',
                    'expiration_date_desc',
                ],
                'description' => 'Order of the results: the sortable columns of the back office list (ID, Name, Priority, Code, Quantity, Expiration date), each way. Newest first (id_desc) by default; ties newest first.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for the rule name. The shop default when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many rules to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCartRules($active = null, $name = null, $code = null, $has_code = null, $current = null, $priority = null, $quantity_min = null, $quantity_max = null, $expiration_date_from = null, $expiration_date_to = null, $sort = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_cart_rules', [
            'active' => $active,
            'name' => $name,
            'code' => $code,
            'has_code' => $has_code,
            'current' => $current,
            'priority' => $priority,
            'quantity_min' => $quantity_min,
            'quantity_max' => $quantity_max,
            'expiration_date_from' => $expiration_date_from,
            'expiration_date_to' => $expiration_date_to,
            'sort' => $sort,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_catalog_price_rules',
        title: 'List catalogue price rules',
        description: 'Lists the catalogue price rules of this shop - discounts applied to products before the cart - as the list Catalog > Discounts > Catalog Price Rules shows them, with the conditions that pick each rule\'s products. In condition_groups, a product must meet every condition of one group, and one group is enough; none means every product. Read only. For cart rules and the vouchers a customer types use somcp_list_cart_rules; for one product\'s own specific prices use somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Part of the rule\'s name, without case, as the Name filter of the list.',
            ],
            'currency' => [
                'type' => 'string',
                'description' => 'ISO code of a currency, as the Currency filter. Keeps the rules for that currency and those for all currencies.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'ISO code of a country, as the Country filter. Keeps the rules for that country and those for all countries.',
            ],
            'id_group' => [
                'type' => 'integer',
                'description' => 'A customer group, from somcp_list_customer_groups, as the Group filter. Keeps the rules for that group and those for all groups.',
            ],
            'reduction_type' => [
                'type' => 'string',
                'description' => 'amount or percentage, as the Reduction type filter.',
            ],
            'current' => [
                'type' => 'boolean',
                'description' => 'True keeps only the rules whose Beginning/End period holds the shop\'s current time. An empty Beginning or End is open on that side.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for the names of currencies, countries, groups and conditions. The shop default when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many rules to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCatalogPriceRules($name = null, $currency = null, $country = null, $id_group = null, $reduction_type = null, $current = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_catalog_price_rules', [
            'name' => $name,
            'currency' => $currency,
            'country' => $country,
            'id_group' => $id_group,
            'reduction_type' => $reduction_type,
            'current' => $current,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_search_terms',
        title: 'List shop search terms',
        description: 'Lists what visitors typed in the shop\'s own search box over a period, as Stats > Shop search: per term, how many times it was searched and the most products it found (results). By default only the terms searched more than once are listed, as the screen; no_results_only gives what visitors looked for and the catalogue does not have. Refused when the Shop search module (statssearch) is not active, since nothing is recorded without it. Not for search engine queries from outside the shop (Search Console); the products that sold are somcp_list_best_sellers.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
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
            'min_searches' => [
                'type' => 'integer',
                'description' => 'Fewest searches a term needs to be listed: 2 by default, as the screen; 1 to include the terms searched once.',
            ],
            'no_results_only' => [
                'type' => 'boolean',
                'description' => 'True for the terms that found no product at all in the period.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many terms to return, 20 by default and 100 at most.',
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
    public function listSearchTerms($date_from = null, $date_to = null, $min_searches = null, $no_results_only = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_search_terms', [
            'date_from' => $date_from,
            'date_to' => $date_to,
            'min_searches' => $min_searches,
            'no_results_only' => $no_results_only,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_unsold_products',
        title: 'List products never purchased',
        description: 'Lists the active products no valid order bought, with their stock and its value at cost price, the costliest stock first: Products never purchased of Stats > Catalog statistics. The period is optional: left out, never bought at all, as the screen; given, not bought in it. Orders of this shop only. Read only. Low stock is somcp_list_low_stock, products seen but not bought somcp_list_viewed_not_sold, best sellers somcp_list_best_sellers.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'date_from' => [
                'type' => 'string',
                'description' => 'First day of the period, YYYY-MM-DD, that day included. With date_to, or neither: no period means no valid order ever.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Last day of the period, YYYY-MM-DD, that day included. Not before date_from.',
            ],
            'id_category' => [
                'type' => 'integer',
                'description' => 'Only the products of that category (Choose a category), from somcp_list_categories. Every category when left out.',
            ],
            'min_quantity' => [
                'type' => 'integer',
                'description' => 'Fewest units available for sale a product needs to be listed: 1 by default, so the stock that does not move; 0 lists every product, as the screen.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the product names; a code the shop does not have is refused. The shop default language when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many products to return, 20 by default, 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listUnsoldProducts($date_from = null, $date_to = null, $id_category = null, $min_quantity = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_unsold_products', [
            'date_from' => $date_from,
            'date_to' => $date_to,
            'id_category' => $id_category,
            'min_quantity' => $min_quantity,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_viewed_not_sold',
        title: 'List products viewed but not sold',
        description: 'Lists the products with their page views and sales over a period, most viewed first, so the ones seen but not bought stand out, as Stats > Product details shows one product at a time. page_views is Total Viewed, quantity_sold Total bought, conversion_rate units bought per view, revenue_tax_excl Sales tax excluded in the default currency, quantity what is available for sale. Page views need Save global page views on; while off none are added, so page_views covers only the time it was on, the answer saying so. Read only. Best sellers: somcp_list_best_sellers; a product\'s stock: somcp_get_stock.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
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
                'description' => 'Only the products of that category (Choose a category), from somcp_list_categories. Every category when left out.',
            ],
            'min_page_views' => [
                'type' => 'integer',
                'description' => 'Fewest page views a product needs to be listed: 1 by default, so a product nobody opened is left out; 0 lists every product.',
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
    public function listViewedNotSold($date_from = null, $date_to = null, $id_category = null, $min_page_views = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_viewed_not_sold', [
            'date_from' => $date_from,
            'date_to' => $date_to,
            'id_category' => $id_category,
            'min_page_views' => $min_page_views,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_cart_rule_active',
        title: 'Switch a cart rule on or off',
        description: 'Switches one cart rule on or off, like the Status switch of Catalog > Discounts > Cart Rules, and changes nothing else. Reversible: switching off stops a promotion early, orders that used it keep their discount. A rule with no code applies to every cart at once: tell the merchant before switching it on. id_cart_rule from somcp_list_cart_rules: never guess one. To change anything else use somcp_update_cart_rule. Not to be retried: if the answer is lost, read somcp_get_cart_rule first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cart_rule' => [
                'type' => 'integer',
                'description' => 'The rule to switch, the ID column of somcp_list_cart_rules.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Status: true to switch the rule on, false to switch it off.',
            ],
        ],
        'required' => [
            'id_cart_rule',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setCartRuleActive($id_cart_rule = null, $active = null): string
    {
        return $this->call('somcp_set_cart_rule_active', [
            'id_cart_rule' => $id_cart_rule,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_cart_rule',
        title: 'Change a cart rule',
        description: 'Changes one cart rule, as Catalog > Discounts > Cart Rules > Edit, under the names of somcp_create_cart_rule; what somcp_get_cart_rule returns can be given back. id_cart_rule from somcp_list_cart_rules. Only what is given changes. quantity is what is left. Placed orders keep their amount. Status: somcp_set_cart_rule_active. restrictions: countries, carriers, groups, product selection and other rules it combines with; shops stay in the back office. Show the merchant the change and call once they agree. Not to be retried: if the answer is lost, read somcp_get_cart_rule first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'sales']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cart_rule' => [
                'type' => 'integer',
                'description' => 'The rule to change, the ID column of somcp_list_cart_rules.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages the name is given in, among the active languages of the shop. All of them by default.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. Name shown to the customer, keyed by ISO code: {"fr": "..."}. Changes in the languages given and keeps the others. 254 characters at most. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'description' => [
                'type' => 'string',
                'description' => 'For the merchant only, never shown to customers. Left out: unchanged.',
            ],
            'code' => [
                'type' => 'string',
                'description' => 'Merchant. The code the customer types; its own code is accepted, a code another rule has is refused. Empty: the rule applies on its own. Left out: unchanged.',
            ],
            'highlight' => [
                'type' => 'boolean',
                'description' => 'Show the voucher in the cart when it is not added yet. False by default. Left out: unchanged.',
            ],
            'partial_use' => [
                'type' => 'boolean',
                'description' => 'Keep what is left of an amount for later. True by default. Left out: unchanged.',
            ],
            'priority' => [
                'type' => 'integer',
                'description' => 'Order the rules apply in, 1 first. 1 by default. Left out: unchanged.',
            ],
            'id_customer' => [
                'type' => [
                    'integer',
                    'null',
                ],
                'description' => 'Limit to a single customer, from somcp_search_customers. Null: everyone. Left out: unchanged.',
            ],
            'date_from' => [
                'type' => 'string',
                'description' => 'Valid from, ISO 8601, converted to the shop\'s time zone; without an offset, the shop\'s time. Now by default. Left out: unchanged.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Valid to, same format. One month after now by default. Left out: unchanged.',
            ],
            'minimum_amount' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Minimum amount of the cart: {"value": 50, "currency": "EUR", "tax_included": false, "shipping_included": false}; currency defaults to the shop\'s. Null: none. Left out: unchanged.',
            ],
            'quantity' => [
                'type' => 'integer',
                'description' => 'Total available: what is left, every order using the rule has lowered it already. Left out: unchanged.',
            ],
            'quantity_per_user' => [
                'type' => 'integer',
                'description' => 'Total available for each user. 1 by default. Left out: unchanged.',
            ],
            'free_shipping' => [
                'type' => 'boolean',
                'description' => 'Free shipping. False by default. Left out: unchanged.',
            ],
            'reduction' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Apply a discount: {"type": "percent", "value": 10} or {"type": "amount", "value": 5, "currency": "EUR", "tax_included": true}. Null: none. A rule needs a discount, free shipping or a gift.',
            ],
            'reduction_applies_to' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Apply a discount to: order (default), specific_product (with id_product in reduction, or {"type": "specific_product", "id_product": 12}), and for a percent only cheapest_product or selected_products.',
            ],
            'reduction_exclude_special' => [
                'type' => 'boolean',
                'description' => 'Exclude discounted products, for a percent. False by default. Left out: unchanged.',
            ],
            'gift' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Send a free gift: {"id_product": 3, "id_product_attribute": 13}, the combination from somcp_get_product, required when the product has some. Null: none. Left out: unchanged.',
            ],
            'restrictions' => [
                'type' => 'object',
                'description' => 'As somcp_get_cart_rule gives it; null: none; cart_rule []: combines with none. product: [{"quantity", "rules": [{"type", "values"}]}], type: products, attributes, categories, manufacturers, suppliers.',
            ],
            'active' => [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: switched with somcp_set_cart_rule_active.',
            ],
            'customer' => [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: worked out by the shop.',
            ],
            'summary' => [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: worked out by the shop.',
            ],
            'times_used' => [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: worked out by the shop.',
            ],
            'date_add' => [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: worked out by the shop.',
            ],
            'date_upd' => [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'required' => [
            'id_cart_rule',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCartRule($id_cart_rule = null, $languages = null, $name = null, $description = null, $code = null, $highlight = null, $partial_use = null, $priority = null, $id_customer = null, $date_from = null, $date_to = null, $minimum_amount = null, $quantity = null, $quantity_per_user = null, $free_shipping = null, $reduction = null, $reduction_applies_to = null, $reduction_exclude_special = null, $gift = null, $restrictions = null, $active = null, $customer = null, $summary = null, $times_used = null, $date_add = null, $date_upd = null): string
    {
        return $this->call('somcp_update_cart_rule', [
            'id_cart_rule' => $id_cart_rule,
            'languages' => $languages,
            'name' => $name,
            'description' => $description,
            'code' => $code,
            'highlight' => $highlight,
            'partial_use' => $partial_use,
            'priority' => $priority,
            'id_customer' => $id_customer,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'minimum_amount' => $minimum_amount,
            'quantity' => $quantity,
            'quantity_per_user' => $quantity_per_user,
            'free_shipping' => $free_shipping,
            'reduction' => $reduction,
            'reduction_applies_to' => $reduction_applies_to,
            'reduction_exclude_special' => $reduction_exclude_special,
            'gift' => $gift,
            'restrictions' => $restrictions,
            'active' => $active,
            'customer' => $customer,
            'summary' => $summary,
            'times_used' => $times_used,
            'date_add' => $date_add,
            'date_upd' => $date_upd,
        ]);
    }
}

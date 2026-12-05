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
 * The orders tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Orders extends Tools
{
    #[PsMcpTool(
        name: 'somcp_add_order_discount',
        title: 'Add a discount to an order',
        description: 'Adds one discount to one order - a percentage, an amount tax included or free shipping - like Add a discount on the order page, and recomputes the order totals. It changes what the customer owes: say the new total before adding it. One discount per call. Not to be retried on a lost answer - two identical discounts are both applied; check discounts with somcp_get_order. Not for a voucher a customer types at checkout (somcp_create_cart_rule) or for removing a discount already on the order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'The discount name the customer reads on the invoice. One plain text, not an object per language: the screen has one field and the shop stores it in its default language.',
            ],
            'type' => [
                'type' => 'string',
                'enum' => [
                    'percent',
                    'amount_tax_incl',
                    'free_shipping',
                ],
                'description' => 'percent, amount_tax_incl (the amount includes taxes, as the screen says) or free_shipping.',
            ],
            'value' => [
                'type' => 'number',
                'description' => 'The percentage (1 to 100) or the amount tax included. Required for percent and amount_tax_incl, refused for free_shipping.',
            ],
            'id_order_invoice' => [
                'type' => 'integer',
                'description' => 'Which invoice the discount is for, from documents.invoices[].id_order_invoice of somcp_get_order. Only when the order has invoices, and it must be one of this order\'s.',
            ],
        ],
        'required' => [
            'name',
            'type',
        ],
        'additionalProperties' => false,
    ])]
    public function addOrderDiscount($id_order = null, $reference = null, $name = null, $type = null, $value = null, $id_order_invoice = null): string
    {
        return $this->call('somcp_add_order_discount', [
            'id_order' => $id_order,
            'reference' => $reference,
            'name' => $name,
            'type' => $type,
            'value' => $value,
            'id_order_invoice' => $id_order_invoice,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_add_order_message',
        title: 'Add a message to an order',
        description: 'Adds one message to one order, like the Messages block of the order page. display_to_customer has no default, decide it with the merchant: true shows it in the customer\'s account and emails them, so tell the merchant first; false keeps it private to the shop. The status is not touched (somcp_set_order_status), and the private order note is somcp_set_order_note. One message per call. Not to be retried on a lost answer: it would add and email the message twice - check the messages of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'message' => [
                'type' => 'string',
                'description' => 'The message, plain text, 1200 characters at most.',
            ],
            'display_to_customer' => [
                'type' => 'boolean',
                'description' => 'The Display to customer? checkbox. true: the customer sees the message and is emailed it. false: private to the shop, no email.',
            ],
        ],
        'required' => [
            'message',
            'display_to_customer',
        ],
        'additionalProperties' => false,
    ])]
    public function addOrderMessage($id_order = null, $reference = null, $message = null, $display_to_customer = null): string
    {
        return $this->call('somcp_add_order_message', [
            'id_order' => $id_order,
            'reference' => $reference,
            'message' => $message,
            'display_to_customer' => $display_to_customer,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_add_order_payment',
        title: 'Record a payment for an order',
        description: 'Records one payment received for one order (a bank wire, a cheque, a part payment), like the Payment block of the order page. It does not change the status: marking the order paid is somcp_set_order_status, only if the merchant wants it. The answer gives what is still due. For an order with an invoice, give id_order_invoice from documents.invoices of somcp_get_order, never guessed. Not for refunds. One payment per call. Never to be retried on a lost answer: a payment recorded twice is money counted twice - check the payments of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'amount' => [
                'type' => 'number',
                'description' => 'The amount received, greater than 0, in currency.',
            ],
            'payment_method' => [
                'type' => 'string',
                'description' => 'The payment method, as the Payment block suggests it: the name of a payment module of the shop, for example "Bank transfer" or "Payments by check". 255 characters at most, without < > = { }.',
            ],
            'currency' => [
                'type' => 'string',
                'description' => 'ISO code of the currency of the amount, for example EUR. The order\'s currency when left out.',
            ],
            'payment_date' => [
                'type' => 'string',
                'description' => 'When the payment was received, ISO 8601 (2026-10-29 or 2026-10-29T14:30:00+01:00). Now when left out.',
            ],
            'transaction_id' => [
                'type' => 'string',
                'description' => 'The reference of the bank or of the payment processor, 254 characters at most.',
            ],
            'id_order_invoice' => [
                'type' => 'integer',
                'description' => 'The invoice the payment is for, from documents.invoices of somcp_get_order. Required when the order has an invoice, ignored when it has none.',
            ],
        ],
        'required' => [
            'amount',
            'payment_method',
        ],
        'additionalProperties' => false,
    ])]
    public function addOrderPayment($id_order = null, $reference = null, $amount = null, $payment_method = null, $currency = null, $payment_date = null, $transaction_id = null, $id_order_invoice = null): string
    {
        return $this->call('somcp_add_order_payment', [
            'id_order' => $id_order,
            'reference' => $reference,
            'amount' => $amount,
            'payment_method' => $payment_method,
            'currency' => $currency,
            'payment_date' => $payment_date,
            'transaction_id' => $transaction_id,
            'id_order_invoice' => $id_order_invoice,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_add_order_product',
        title: 'Add a product to an order',
        description: 'Adds one product or combination to one order not shipped yet, like Add a product in the Products block of the order page, and recomputes the totals (id_product from somcp_search_products). A product already there is refused: change it with somcp_update_order_product, remove a line with somcp_delete_order_product. Say the new total and wait for the go-ahead. Never to be retried on a lost answer: check products of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_product' => [
                'type' => 'integer',
                'description' => 'The product, from somcp_search_products.',
            ],
            'id_product_attribute' => [
                'type' => 'integer',
                'description' => 'The combination, from combinations[].id_product_attribute of somcp_get_product. Required when the product has combinations.',
            ],
            'quantity' => [
                'type' => 'integer',
                'description' => 'Quantity, at least 1.',
            ],
            'unit_price_tax_excl' => [
                'type' => 'number',
                'description' => 'Unit price tax excl., in the order currency. Left out: the price of the product for this customer.',
            ],
            'unit_price_tax_incl' => [
                'type' => 'number',
                'description' => 'Unit price tax incl., in the order currency. Given alone, the price tax excl. is worked out with the tax rate of the line.',
            ],
            'id_order_invoice' => [
                'type' => 'integer',
                'description' => 'Existing invoice to add the line to, from documents.invoices of somcp_get_order. Left out on an invoiced order, a new invoice is made.',
            ],
            'free_shipping' => [
                'type' => 'boolean',
                'description' => 'Free shipping on the new invoice. Only when a new invoice is made.',
            ],
        ],
        'required' => [
            'id_product',
            'quantity',
        ],
        'additionalProperties' => false,
    ])]
    public function addOrderProduct($id_order = null, $reference = null, $id_product = null, $id_product_attribute = null, $quantity = null, $unit_price_tax_excl = null, $unit_price_tax_incl = null, $id_order_invoice = null, $free_shipping = null): string
    {
        return $this->call('somcp_add_order_product', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_product' => $id_product,
            'id_product_attribute' => $id_product_attribute,
            'quantity' => $quantity,
            'unit_price_tax_excl' => $unit_price_tax_excl,
            'unit_price_tax_incl' => $unit_price_tax_incl,
            'id_order_invoice' => $id_order_invoice,
            'free_shipping' => $free_shipping,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_cancel_order_products',
        title: 'Cancel products of an order',
        description: 'Takes quantities of some lines off one order not paid yet, like the Cancel products button of the order page (id_order_detail from somcp_get_order); the order is cancelled and the customer emailed when no line is left. Needs merchandise returns on. A paid order goes to somcp_issue_standard_refund, a delivered one to somcp_return_order_products. Say the lines and wait for the go-ahead. Never to be retried on a lost answer: check products[].quantity of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'lines' => [
                'type' => 'array',
                'description' => 'The lines to take quantities off, one entry per line.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_order_detail' => [
                            'type' => 'integer',
                            'description' => 'The line, from products[].id_order_detail of somcp_get_order.',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                            'description' => 'How many units to cancel, at least 1 and at most what is left on the line.',
                        ],
                    ],
                    'required' => [
                        'id_order_detail',
                        'quantity',
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => [
            'lines',
        ],
        'additionalProperties' => false,
    ])]
    public function cancelOrderProducts($id_order = null, $reference = null, $lines = null): string
    {
        return $this->call('somcp_cancel_order_products', [
            'id_order' => $id_order,
            'reference' => $reference,
            'lines' => $lines,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_carrier',
        title: 'Create a carrier',
        description: 'Creates a carrier of Shipping > Carriers: Carrier name and Transit time, and in the same call Speed grade, Logo, Tracking URL, Active, Group access, Zones (from somcp_list_zones), ranges and prices per zone, Free shipping, handling costs, billing, Tax, Out-of-range behavior, size and weight limits. Off until active is given. To change a carrier, somcp_update_carrier. Not replayable: a second call creates a second carrier, so read somcp_list_carriers first when an answer is lost.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes of the languages delay is given in; every active language when left out.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Carrier name, 64 characters at most.',
            ],
            'delay' => [
                'type' => 'object',
                'description' => 'Transit time, keyed by ISO code, for example {"en": "2 to 3 days"}; 512 characters at most. A language left out of languages takes the text of the default language.',
            ],
            'grade' => [
                'type' => 'integer',
                'description' => 'Speed grade, from 0 (slow) to 9 (fast); 0 when left out.',
            ],
            'tracking_url' => [
                'type' => 'string',
                'description' => 'Tracking URL, @ where the tracking number goes; an empty text removes it.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Whether customers can choose the carrier; false when left out, so it is offered once its zones and prices are set.',
            ],
            'group_access' => [
                'type' => 'array',
                'description' => 'Every customer group allowed to use the carrier, as id_group integers from somcp_list_customer_groups; every group of the shop when left out.',
            ],
            'zones' => [
                'type' => 'array',
                'description' => 'Every zone the carrier delivers to, as id_zone from somcp_list_zones.',
            ],
            'ranges' => [
                'type' => 'array',
                'description' => 'The ranges of the billing: {from, to, prices: [{id_zone, price_tax_excl}]}, from included, to excluded, each id_zone among zones; null for no price.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Merchant. The place among the carriers, from 0 as somcp_list_carriers gives it (the back office list shows it plus 1); the others shift.',
            ],
            'is_free' => [
                'type' => 'boolean',
                'description' => 'Free shipping. Turned on alone, it turns the handling costs off.',
            ],
            'handling_costs' => [
                'type' => 'boolean',
                'description' => 'Whether the carrier adds the handling costs of Shipping > Preferences. Turned on alone, it turns Free shipping off.',
            ],
            'billing' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Billing: "price" or "weight", by the total price or the total weight of the order.',
            ],
            'id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'Tax: a tax rule from somcp_list_tax_rules, or 0 for No tax. For the shop of the token.',
            ],
            'out_of_range' => [
                'type' => 'string',
                'enum' => [
                    'highest_range',
                    'disable_carrier',
                ],
                'description' => 'Out-of-range behavior: charge the highest range, or disable the carrier.',
            ],
            'max_width' => [
                'type' => 'integer',
                'description' => 'Largest package width the carrier takes, a whole number in the dimension_unit of the shop; 0 for no limit.',
            ],
            'max_height' => [
                'type' => 'integer',
                'description' => 'Largest package height, as max_width.',
            ],
            'max_depth' => [
                'type' => 'integer',
                'description' => 'Largest package depth, as max_width.',
            ],
            'max_weight' => [
                'type' => 'number',
                'description' => 'Heaviest package the carrier takes, in the weight_unit of the shop; 0 for no limit.',
            ],
            'logo' => [
                'type' => 'object',
                'description' => 'Merchant. The logo of the carrier. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the logo. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the logo on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the logo: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'required' => [
            'name',
            'delay',
        ],
    ])]
    public function createCarrier($languages = null, $name = null, $delay = null, $grade = null, $tracking_url = null, $active = null, $group_access = null, $zones = null, $ranges = null, $position = null, $is_free = null, $handling_costs = null, $billing = null, $id_tax_rules_group = null, $out_of_range = null, $max_width = null, $max_height = null, $max_depth = null, $max_weight = null, $logo = null): string
    {
        return $this->call('somcp_create_carrier', [
            'languages' => $languages,
            'name' => $name,
            'delay' => $delay,
            'grade' => $grade,
            'tracking_url' => $tracking_url,
            'active' => $active,
            'group_access' => $group_access,
            'zones' => $zones,
            'ranges' => $ranges,
            'position' => $position,
            'is_free' => $is_free,
            'handling_costs' => $handling_costs,
            'billing' => $billing,
            'id_tax_rules_group' => $id_tax_rules_group,
            'out_of_range' => $out_of_range,
            'max_width' => $max_width,
            'max_height' => $max_height,
            'max_depth' => $max_depth,
            'max_weight' => $max_weight,
            'logo' => $logo,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_order',
        title: 'Create an order',
        description: 'Creates one order for an existing customer, like Add new order then Create order: lines, addresses, carrier, Shipping options, currency, language, message, Payment and Order status, at the prices the cart computes or a price given per line. It sends the new-order emails of that status: show the lines, carrier, total and status and wait for a yes. Not replayable: on a lost answer look with somcp_search_orders (this customer, today), then somcp_get_order. For an existing order: somcp_add_order_product, somcp_set_order_status, somcp_add_order_payment. A new customer: somcp_create_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_customer' => [
                'type' => 'integer',
                'description' => 'The customer, from somcp_search_customers.',
            ],
            'products' => [
                'type' => 'array',
                'minItems' => 1,
                'description' => 'The cart lines, each product and combination once.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_product' => [
                            'type' => 'integer',
                            'description' => 'From somcp_search_products.',
                        ],
                        'id_product_attribute' => [
                            'type' => 'integer',
                            'description' => 'The combination, from combinations[].id_product_attribute of somcp_get_product; required when the product has combinations.',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'description' => 'At least the minimal quantity of the product.',
                        ],
                        'unit_price_tax_excl' => [
                            'type' => 'number',
                            'minimum' => 0,
                            'description' => 'Price of the line, tax excl., in the order currency, as the Price of the Cart block. Left out: the price the shop computes.',
                        ],
                    ],
                    'required' => [
                        'id_product',
                        'quantity',
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'id_address_delivery' => [
                'type' => 'integer',
                'description' => 'Delivery address, from addresses[].id_address of somcp_get_customer.',
            ],
            'id_address_invoice' => [
                'type' => 'integer',
                'description' => 'Invoice address, same source; the delivery address when left out.',
            ],
            'id_carrier' => [
                'type' => 'integer',
                'description' => 'Delivery option, required unless every product is virtual. A carrier the address is not offered is refused with those it is.',
            ],
            'free_shipping' => [
                'type' => 'boolean',
                'description' => 'Free shipping. Default false.',
            ],
            'recycled_packaging' => [
                'type' => 'boolean',
                'description' => 'Recycled packaging. Default false.',
            ],
            'gift' => [
                'type' => 'boolean',
                'description' => 'Gift. Default false.',
            ],
            'gift_message' => [
                'type' => 'string',
                'description' => 'Gift message, only with gift true. Plain text.',
            ],
            'currency' => [
                'type' => 'string',
                'description' => 'ISO code of an active currency, the shop default when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out. The order emails go out in it.',
            ],
            'message' => [
                'type' => 'string',
                'description' => 'Order message. Plain text.',
            ],
            'payment_module' => [
                'type' => 'string',
                'description' => 'Payment: technical name of an active payment module. A wrong one is refused with the choices.',
            ],
            'status_id' => [
                'type' => 'integer',
                'description' => 'Order status, from somcp_list_order_statuses.',
            ],
            'cart_rules' => [
                'type' => 'array',
                'description' => 'Vouchers: id_cart_rule of each, from somcp_list_cart_rules. Checked on the built cart as the screen does; one that does not apply is refused with the shop\'s reason.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
        ],
        'required' => [
            'id_customer',
            'products',
            'id_address_delivery',
            'payment_module',
            'status_id',
        ],
        'additionalProperties' => false,
    ])]
    public function createOrder($id_customer = null, $products = null, $id_address_delivery = null, $id_address_invoice = null, $id_carrier = null, $free_shipping = null, $recycled_packaging = null, $gift = null, $gift_message = null, $currency = null, $language = null, $message = null, $payment_module = null, $status_id = null, $cart_rules = null): string
    {
        return $this->call('somcp_create_order', [
            'id_customer' => $id_customer,
            'products' => $products,
            'id_address_delivery' => $id_address_delivery,
            'id_address_invoice' => $id_address_invoice,
            'id_carrier' => $id_carrier,
            'free_shipping' => $free_shipping,
            'recycled_packaging' => $recycled_packaging,
            'gift' => $gift,
            'gift_message' => $gift_message,
            'currency' => $currency,
            'language' => $language,
            'message' => $message,
            'payment_module' => $payment_module,
            'status_id' => $status_id,
            'cart_rules' => $cart_rules,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_order_status',
        title: 'Create an order status',
        description: 'Creates one order status, as the Add new order status form of Shop Parameters > Order Settings > Statuses: name, colour, GIF icon, the nine boxes and the email templates. Not for return statuses (somcp_create_return_status), nor to give an order a status (somcp_set_order_status). Read somcp_list_order_statuses first: create one only when none plays the role; a name another status has in the same language is refused. Each field says who fills it: Merchant - ask and never invent. One status per call. Not to be retried: if the answer is lost, look for the name in somcp_list_order_statuses first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. Required. Shown wherever an order is followed, 64 characters at most, without < > = { }. One per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'color' => [
                'type' => 'string',
                'description' => 'Merchant. The colour the status is highlighted in, as a hex code #RRGGBB, for example #E84C3D. Optional, as in the form: left out, the status is stored without one.',
            ],
            'icon' => [
                'type' => 'object',
                'description' => 'Merchant. A 16x16 GIF; one refused leaves no icon. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the icon. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the icon on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the icon: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'counts_as_valid' => [
                'type' => 'boolean',
                'description' => 'Merchant. Consider the associated order as validated. false by default, as in the form.',
            ],
            'invoice' => [
                'type' => 'boolean',
                'description' => 'Merchant. Allow a customer to download and view PDF versions of their invoices. false by default, as in the form.',
            ],
            'hidden_from_customer' => [
                'type' => 'boolean',
                'description' => 'Merchant. Hide this status in all customer orders. false by default, as in the form.',
            ],
            'sends_email' => [
                'type' => 'boolean',
                'description' => 'Merchant. Send an email to the customer when their order status has changed. false by default, as in the form.',
            ],
            'attaches_invoice_pdf' => [
                'type' => 'boolean',
                'description' => 'Merchant. Attach invoice PDF to the email the status sends. false by default, as in the form.',
            ],
            'attaches_delivery_slip_pdf' => [
                'type' => 'boolean',
                'description' => 'Merchant. Attach delivery slip PDF to the email the status sends. false by default, as in the form.',
            ],
            'shipped' => [
                'type' => 'boolean',
                'description' => 'Merchant. Set the order as shipped. false by default, as in the form.',
            ],
            'paid' => [
                'type' => 'boolean',
                'description' => 'Merchant. Set the order as paid. false by default, as in the form.',
            ],
            'in_transit' => [
                'type' => 'boolean',
                'description' => 'Merchant. Set the order as in transit - the box the 8.0.1 form labels "Show delivery PDF". false by default, as in the form.',
            ],
            'email_template' => [
                'type' => 'object',
                'description' => 'Merchant. The email sent, by ISO code: one of the shop\'s own emails (mails/ or the theme\'s), never a module\'s. Only with sends_email: without it, stored empty.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'logable' => [
                'type' => 'boolean',
                'description' => 'Former name of counts_as_valid, still accepted. Give counts_as_valid instead.',
            ],
            'hidden' => [
                'type' => 'boolean',
                'description' => 'Former name of hidden_from_customer, still accepted. Give hidden_from_customer instead.',
            ],
            'send_email' => [
                'type' => 'boolean',
                'description' => 'Former name of sends_email, still accepted. Give sends_email instead.',
            ],
            'pdf_invoice' => [
                'type' => 'boolean',
                'description' => 'Former name of attaches_invoice_pdf, still accepted. Give attaches_invoice_pdf instead.',
            ],
            'pdf_delivery' => [
                'type' => 'boolean',
                'description' => 'Former name of attaches_delivery_slip_pdf, still accepted. Give attaches_delivery_slip_pdf instead.',
            ],
            'template' => [
                'type' => 'object',
                'description' => 'Former name of email_template, still accepted. Give email_template instead.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createOrderStatus($languages = null, $name = null, $color = null, $icon = null, $counts_as_valid = null, $invoice = null, $hidden_from_customer = null, $sends_email = null, $attaches_invoice_pdf = null, $attaches_delivery_slip_pdf = null, $shipped = null, $paid = null, $in_transit = null, $email_template = null, $logable = null, $hidden = null, $send_email = null, $pdf_invoice = null, $pdf_delivery = null, $template = null): string
    {
        return $this->call('somcp_create_order_status', [
            'languages' => $languages,
            'name' => $name,
            'color' => $color,
            'icon' => $icon,
            'counts_as_valid' => $counts_as_valid,
            'invoice' => $invoice,
            'hidden_from_customer' => $hidden_from_customer,
            'sends_email' => $sends_email,
            'attaches_invoice_pdf' => $attaches_invoice_pdf,
            'attaches_delivery_slip_pdf' => $attaches_delivery_slip_pdf,
            'shipped' => $shipped,
            'paid' => $paid,
            'in_transit' => $in_transit,
            'email_template' => $email_template,
            'logable' => $logable,
            'hidden' => $hidden,
            'send_email' => $send_email,
            'pdf_invoice' => $pdf_invoice,
            'pdf_delivery' => $pdf_delivery,
            'template' => $template,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_return_status',
        title: 'Create a return status',
        description: 'Creates one return status, a step of a merchandise return, as the Add new return status form of Shop Parameters > Order Settings > Statuses: name and color. Not for order statuses. Read somcp_list_return_statuses first: a name another return status has in the same language is refused. Each field says who fills it: Merchant - ask and never invent. Nothing is written unless the whole call is valid. To change a status use somcp_update_return_status. One status per call. Not to be retried: if the answer is lost, look for the name in somcp_list_return_statuses before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. Required. The name of the step, 64 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'color' => [
                'type' => 'string',
                'description' => 'Merchant. The colour the status is highlighted in, as a hex code #RRGGBB, for example #E84C3D. Optional, as in the form: left out, the status is stored without one.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createReturnStatus($languages = null, $name = null, $color = null): string
    {
        return $this->call('somcp_create_return_status', [
            'languages' => $languages,
            'name' => $name,
            'color' => $color,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_state',
        title: 'Create a state',
        description: 'Creates one state of International > Locations > States, as Add new state then Save: Name, ISO code, Country, Zone, Status. Only for a country that uses states. Read somcp_list_states first: an ISO code another state of the country has is refused. The zone is the merchant\'s choice: read the zone of the country with somcp_list_countries and propose it, never pick one silently. For the tax of a state use somcp_add_country_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Country, its ISO code as somcp_list_countries gives it, for example US; the country must use states.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Name, as shown in addresses and on invoices, 80 characters at most, without < > = { }.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'Merchant. Required. ISO code: 1 to 4 letters or digits, optionally a dash and 1 to 4 more, for example CA or US-CA; stored upper case.',
            ],
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Merchant. Required. Zone, an id_zone from somcp_list_zones: the zone the carrier prices read for the addresses of this state.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Status: true by default, as in the form.',
            ],
        ],
        'required' => [
            'country',
            'name',
            'iso_code',
            'id_zone',
        ],
        'additionalProperties' => false,
    ])]
    public function createState($country = null, $name = null, $iso_code = null, $id_zone = null, $active = null): string
    {
        return $this->call('somcp_create_state', [
            'country' => $country,
            'name' => $name,
            'iso_code' => $iso_code,
            'id_zone' => $id_zone,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_zone',
        title: 'Create a zone',
        description: 'Creates one zone of International > Locations > Zones, as Add new zone then Save: Name and Active. A zone groups countries for the carriers and their prices per zone. Read somcp_list_zones first: the same call twice creates two zones. The name is the merchant\'s - ask, never invent. A new zone holds no country. To give zones to a carrier use somcp_update_carrier; to rename or disable a zone, somcp_update_zone.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Name, as the merchant sees it in the carrier form (e.g. Neighboring Countries), 64 characters at most, without < > = { }.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Active: true allows shipping to this zone. true by default, as in the form.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createZone($name = null, $active = null): string
    {
        return $this->call('somcp_create_zone', [
            'name' => $name,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_carrier',
        title: 'Delete a carrier',
        description: 'Deletes one carrier of Shipping > Carriers, as the Delete of its row. Irreversible: confirm with the merchant by name first. id_carrier from somcp_list_carriers. A carrier orders use is kept hidden for them. Refused for the default carrier and for a carrier a module manages. To turn a carrier off instead, so it can come back, use somcp_update_carrier with active false. One carrier per call. Not to be retried: if the answer is lost, look with somcp_list_carriers.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_carrier' => [
                'type' => 'integer',
                'description' => 'The carrier to delete, from somcp_list_carriers.',
            ],
        ],
        'required' => [
            'id_carrier',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCarrier($id_carrier = null): string
    {
        return $this->call('somcp_delete_carrier', [
            'id_carrier' => $id_carrier,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_order_discount',
        title: 'Remove a discount from an order',
        description: 'Removes one discount from one order, like the delete action of the discounts table on the order page, and recomputes the order totals. It raises what the customer owes: say the new total before removing it. One discount per call. Not to be retried on a lost answer - check discounts with somcp_get_order: a discount no longer listed was removed. Not for switching off a voucher for every customer (somcp_set_cart_rule_active).',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_order_cart_rule' => [
                'type' => 'integer',
                'description' => 'The discount to remove, from discounts[].id_order_cart_rule of somcp_get_order or from the answer of somcp_add_order_discount. Never guessed.',
            ],
        ],
        'required' => [
            'id_order_cart_rule',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteOrderDiscount($id_order = null, $reference = null, $id_order_cart_rule = null): string
    {
        return $this->call('somcp_delete_order_discount', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_order_cart_rule' => $id_order_cart_rule,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_order_product',
        title: 'Remove a product line from an order',
        description: 'Removes one product line from one order not delivered, like Delete on a line in the Products block of the order page, and recomputes the totals (id_order_detail from products of somcp_get_order). Nothing is refunded: for units the customer paid use somcp_cancel_order_products or somcp_issue_partial_refund, to change a quantity somcp_update_order_product. The last line is refused. Say the new total and wait for the go-ahead. Never to be retried on a lost answer: check somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_order_detail' => [
                'type' => 'integer',
                'description' => 'The line to remove, from products[].id_order_detail of somcp_get_order.',
            ],
        ],
        'required' => [
            'id_order_detail',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteOrderProduct($id_order = null, $reference = null, $id_order_detail = null): string
    {
        return $this->call('somcp_delete_order_product', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_order_detail' => $id_order_detail,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_order_status',
        title: 'Delete an order status',
        description: 'Deletes one order status the merchant created, as the Delete action of Shop Parameters > Order Settings > Statuses. The orders that have it keep it; it leaves the list and the choices of somcp_set_order_status. status_id from somcp_list_order_statuses, never guessed; have the merchant confirm it by name. Built-in statuses (built_in) are refused. Not for return statuses (somcp_delete_return_status) or hiding a status from customers (somcp_update_order_status, hidden_from_customer). One status per call. On a lost answer, read somcp_list_order_statuses rather than retry.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'status_id' => [
                'type' => 'integer',
                'description' => 'Identifier of the order status, from somcp_list_order_statuses.',
            ],
        ],
        'required' => [
            'status_id',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteOrderStatus($status_id = null): string
    {
        return $this->call('somcp_delete_order_status', [
            'status_id' => $status_id,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_return_status',
        title: 'Delete a return status',
        description: 'Deletes one return status the merchant created, as the Delete action of the return status list of Shop Parameters > Order Settings > Statuses. Irreversible: read it with somcp_list_return_statuses, take its identifier from there, never guessed, and have the merchant confirm it by name. The five statuses every shop starts with (1 to 5) are refused, and so is a status a return still stands on. Not for order statuses; use somcp_update_return_status to change one. One status per call. Do not retry on a lost answer: read somcp_list_return_statuses to see whether it is gone.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order_return_state' => [
                'type' => 'integer',
                'description' => 'Identifier of the return status, from somcp_list_return_statuses.',
            ],
        ],
        'required' => [
            'id_order_return_state',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteReturnStatus($id_order_return_state = null): string
    {
        return $this->call('somcp_delete_return_status', [
            'id_order_return_state' => $id_order_return_state,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_state',
        title: 'Delete a state',
        description: 'Deletes one state of International > Locations > States, as the Delete of its row. Only a state no address and no tax rule row uses: delete its rows with somcp_delete_country_rule first. The answer holds the state as it was, to recreate it with somcp_create_state. To stop offering a state for a while use somcp_update_state with active false.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_state' => [
                'type' => 'integer',
                'description' => 'Required. The state to delete (ID), from somcp_list_states.',
            ],
        ],
        'required' => [
            'id_state',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteState($id_state = null): string
    {
        return $this->call('somcp_delete_state', [
            'id_state' => $id_state,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_zone',
        title: 'Delete a zone',
        description: 'Deletes one zone of International > Locations > Zones, as the Delete of its row. Only a zone with no country and no state: read its countries in somcp_list_zones, and the carriers that serve it in somcp_get_carrier, first. The carriers lose the zone and their prices for it, which cannot be undone. To remove a zone from one carrier use somcp_update_carrier; to stop shipping to it for a while, somcp_update_zone.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Required. The zone to delete (ID), from somcp_list_zones.',
            ],
        ],
        'required' => [
            'id_zone',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteZone($id_zone = null): string
    {
        return $this->call('somcp_delete_zone', [
            'id_zone' => $id_zone,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_generate_order_invoice',
        title: 'Generate the invoice of an order',
        description: 'Generates the invoice of one order that has none yet, like the Generate invoice button of the Documents tab of the order page; nothing is emailed. Needs invoices on (Orders > Invoices). Reading invoices goes to somcp_get_order, sending one to the customer to somcp_set_order_status. Never to be retried on a lost answer: check documents.invoices of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function generateOrderInvoice($id_order = null, $reference = null): string
    {
        return $this->call('somcp_generate_order_invoice', [
            'id_order' => $id_order,
            'reference' => $reference,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_carrier',
        title: 'Read a carrier',
        description: 'Reads one carrier of Shipping > Carriers as its edit page shows it: name, Transit time, Speed grade, logo, Tracking URL, Group access, Zones, Free shipping, Tax, handling costs, billing by price or weight, the ranges with the price of each in every zone, Out-of-range behavior and the size and weight limits. Take id_carrier from somcp_list_carriers, which lists them all; for the carrier of one order use somcp_get_order. The ranges are not what one cart pays, the shop adding handling costs, free shipping thresholds and the carrier tax.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_carrier' => [
                'type' => 'integer',
                'description' => 'Identifier of the carrier, from somcp_list_carriers.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the transit time and the group names; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_carrier',
        ],
        'additionalProperties' => false,
    ])]
    public function getCarrier($id_carrier = null, $language = null): string
    {
        return $this->call('somcp_get_carrier', [
            'id_carrier' => $id_carrier,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_country',
        title: 'Read a country',
        description: 'Reads one country of International > Locations > Countries as its Edit page shows it: the fields of somcp_list_countries, plus the default currency, the address format (as stored and as the storefront applies it), Display tax label and the number of states. Take id_country from somcp_list_countries. For many countries use somcp_list_countries; for the states of a country, somcp_list_states.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_country' => [
                'type' => 'integer',
                'description' => 'Required. The country (ID), from somcp_list_countries.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the name; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_country',
        ],
        'additionalProperties' => false,
    ])]
    public function getCountry($id_country = null, $language = null): string
    {
        return $this->call('somcp_get_country', [
            'id_country' => $id_country,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_country_options',
        title: 'Read the country options',
        description: 'Reads the Country options of International > Locations > Countries: Restrict country selections in front office to those covered by active carriers (restrict_to_carriers). When it is true, a customer can only pick a country an active carrier delivers. Read it before enabling a country. For the countries themselves, somcp_list_countries. To change it, somcp_update_country_options.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getCountryOptions(): string
    {
        return $this->call('somcp_get_country_options', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_order',
        title: 'Get an order',
        description: 'Returns everything about one order, as its page in the back office shows it: note, customer, addresses, product lines with stock and refunded or returned quantities, discounts, shipments with their tracking number, payments, status history, invoices and slips, messages and totals, each with its identifier. Identify the order by its identifier or its reference. Not for looking for orders: somcp_search_orders finds them.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order to read, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getOrder($id_order = null, $reference = null): string
    {
        return $this->call('somcp_get_order', [
            'id_order' => $id_order,
            'reference' => $reference,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_order_document',
        title: 'Get a document of an order',
        description: 'Finds one PDF of an order - invoice, delivery slip or credit slip - as View invoice, View delivery slip and the Documents tab of the order page open it, and gives its download_ref: pass it to somcp_download_file to get the file itself, attached to its answer. The reference expires after 15 minutes (ask again after that). The documents and their identifiers are in documents of somcp_get_order. Not for making an invoice that does not exist: somcp_generate_order_invoice.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders or somcp_get_order.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'document' => [
                'type' => 'string',
                'enum' => [
                    'invoice',
                    'delivery_slip',
                    'credit_slip',
                ],
                'description' => 'Which kind of document.',
            ],
            'id_order_invoice' => [
                'type' => 'integer',
                'description' => 'Which invoice or delivery slip, from documents.invoices or documents.delivery_slips of somcp_get_order; may be left out when the order has only one.',
            ],
            'id_order_slip' => [
                'type' => 'integer',
                'description' => 'Which credit slip, from documents.credit_slips of somcp_get_order; may be left out when the order has only one.',
            ],
        ],
        'required' => [
            'document',
        ],
        'additionalProperties' => false,
    ])]
    public function getOrderDocument($id_order = null, $reference = null, $document = null, $id_order_invoice = null, $id_order_slip = null): string
    {
        return $this->call('somcp_get_order_document', [
            'id_order' => $id_order,
            'reference' => $reference,
            'document' => $document,
            'id_order_invoice' => $id_order_invoice,
            'id_order_slip' => $id_order_slip,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_order_settings',
        title: 'Read the order settings',
        description: 'Reads Shop Parameters > Order Settings, the General and Gift options cards: final summary, guest checkout, reordering, minimum purchase total, shipping recalculation, delayed shipping, terms of service and their page, backorder status (PrestaShop 9), gift wrapping with its price and tax, and recycled packaging. Read only; change them with somcp_update_order_settings. For the order statuses use somcp_list_order_statuses; for shipping costs, somcp_get_shipping_preferences.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getOrderSettings(): string
    {
        return $this->call('somcp_get_order_settings', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_payment_preferences',
        title: 'Read the payment preferences',
        description: 'Reads Payment > Preferences: for each payment module, the currencies, customer groups, countries and carriers it is offered to, with the identifiers of somcp_list_currencies, somcp_list_customer_groups, somcp_list_countries and somcp_list_carriers. Read it before saying a shop can take payments in a country or currency. Read only. To change these lists of a module use somcp_update_payment_restrictions; to install, enable or configure a payment module use somcp_get_module or somcp_set_module_active; for the payment of an order, somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of one payment module, as somcp_list_modules gives it, for example ps_checkpayment. Every payment module when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the names of the groups and carriers. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getPaymentPreferences($name = null, $language = null): string
    {
        return $this->call('somcp_get_payment_preferences', [
            'name' => $name,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_shipping_preferences',
        title: 'Read the shipping preferences',
        description: 'Reads Shipping > Preferences: Handling charges, Free shipping starts at a price and at a weight (0 means off), the Default carrier (best price, best grade or one carrier, with its id_carrier from somcp_list_carriers), and how carriers are sorted on the storefront. Read only. For the ranges and costs of one carrier use somcp_get_carrier; for the free shipping of a cart rule, somcp_get_cart_rule; to change them, somcp_update_shipping_preferences.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the transit time of the default carrier. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getShippingPreferences($language = null): string
    {
        return $this->call('somcp_get_shipping_preferences', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_issue_partial_refund',
        title: 'Issue a partial refund on an order',
        description: 'Issues a partial refund on one paid order, like the Partial refund button of the order page: chosen quantities and amounts of some lines (id_order_detail from products of somcp_get_order) and part of the shipping, with a credit slip, a voucher or both. Say the amounts and what will be generated, and wait for the merchant\'s go-ahead. Not for money received (somcp_add_order_payment). Never to be retried on a lost answer: a refund issued twice is money paid back twice - check products[].quantity_refunded and documents.credit_slips of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'lines' => [
                'type' => 'array',
                'description' => 'The lines to refund, one entry per line. Required unless only shipping is refunded.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_order_detail' => [
                            'type' => 'integer',
                            'description' => 'The line, from products[].id_order_detail of somcp_get_order.',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                            'description' => 'How many units to refund, at least 1 and at most what is left to refund on the line.',
                        ],
                        'amount_tax_excl' => [
                            'type' => 'number',
                            'description' => 'The amount to refund, tax excluded, greater than 0, at most quantity times the unit price. For orders whose customer group shows prices tax excluded; the answer names the right field otherwise.',
                        ],
                        'amount_tax_incl' => [
                            'type' => 'number',
                            'description' => 'The amount to refund, tax included, greater than 0, at most quantity times the unit price. For orders whose customer group shows prices tax included; the answer names the right field otherwise.',
                        ],
                    ],
                    'required' => [
                        'id_order_detail',
                        'quantity',
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'shipping_amount_tax_excl' => [
                'type' => 'number',
                'description' => 'The part of the shipping to refund, tax excluded, at most what is left of it. For orders whose customer group shows prices tax excluded; the answer names the right field otherwise. 0 when left out.',
            ],
            'shipping_amount_tax_incl' => [
                'type' => 'number',
                'description' => 'The part of the shipping to refund, tax included, at most what is left of it. For orders whose customer group shows prices tax included; the answer names the right field otherwise. 0 when left out.',
            ],
            'restock' => [
                'type' => 'boolean',
                'description' => 'Re-stock products. Only matters once the order is delivered: before that the quantities always go back to stock. False when left out.',
            ],
            'credit_slip' => [
                'type' => 'boolean',
                'description' => 'Generate a credit slip. True when left out, as the box is ticked when the form opens.',
            ],
            'voucher' => [
                'type' => 'boolean',
                'description' => 'Generate a voucher for the refunded amount. False when left out. At least one of credit_slip and voucher must be true.',
            ],
            'voucher_refund_type' => [
                'type' => 'string',
                'enum' => [
                    'product_prices',
                    'product_prices_excluding_voucher',
                ],
                'description' => 'Only for an order partly paid with a voucher: refund the product prices, or take the initial voucher off them (the default, as on screen).',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function issuePartialRefund($id_order = null, $reference = null, $lines = null, $shipping_amount_tax_excl = null, $shipping_amount_tax_incl = null, $restock = null, $credit_slip = null, $voucher = null, $voucher_refund_type = null): string
    {
        return $this->call('somcp_issue_partial_refund', [
            'id_order' => $id_order,
            'reference' => $reference,
            'lines' => $lines,
            'shipping_amount_tax_excl' => $shipping_amount_tax_excl,
            'shipping_amount_tax_incl' => $shipping_amount_tax_incl,
            'restock' => $restock,
            'credit_slip' => $credit_slip,
            'voucher' => $voucher,
            'voucher_refund_type' => $voucher_refund_type,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_issue_standard_refund',
        title: 'Issue a standard refund on an order',
        description: 'Issues a standard refund on one paid order not delivered yet, like the Standard refund button of the order page: whole quantities of some lines (id_order_detail from somcp_get_order), put back in stock, and the shipping if asked. Needs merchandise returns on. Say the lines and what will be generated, and wait for the merchant\'s go-ahead. Chosen amounts: somcp_issue_partial_refund. Unpaid order: somcp_cancel_order_products. Delivered: somcp_return_order_products. Never to be retried on a lost answer: check products[].quantity_refunded and documents.credit_slips of somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'lines' => [
                'type' => 'array',
                'description' => 'The lines to refund, one entry per line; each line\'s price is refunded.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_order_detail' => [
                            'type' => 'integer',
                            'description' => 'The line, from products[].id_order_detail of somcp_get_order.',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                            'description' => 'How many units to refund, at least 1 and at most what is left to refund on the line.',
                        ],
                    ],
                    'required' => [
                        'id_order_detail',
                        'quantity',
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'refund_shipping' => [
                'type' => 'boolean',
                'description' => 'Refund the shipping, what is left of it. False when left out.',
            ],
            'credit_slip' => [
                'type' => 'boolean',
                'description' => 'Generate a credit slip. True when left out, as the box is ticked when the form opens.',
            ],
            'voucher' => [
                'type' => 'boolean',
                'description' => 'Generate a voucher for the refunded amount. False when left out. At least one of credit_slip and voucher must be true.',
            ],
            'voucher_refund_type' => [
                'type' => 'string',
                'enum' => [
                    'product_prices',
                    'product_prices_excluding_voucher',
                ],
                'description' => 'Only for an order partly paid with a voucher: refund the product prices, or take the initial voucher off them (the default, as on screen).',
            ],
        ],
        'required' => [
            'lines',
        ],
        'additionalProperties' => false,
    ])]
    public function issueStandardRefund($id_order = null, $reference = null, $lines = null, $refund_shipping = null, $credit_slip = null, $voucher = null, $voucher_refund_type = null): string
    {
        return $this->call('somcp_issue_standard_refund', [
            'id_order' => $id_order,
            'reference' => $reference,
            'lines' => $lines,
            'refund_shipping' => $refund_shipping,
            'credit_slip' => $credit_slip,
            'voucher' => $voucher,
            'voucher_refund_type' => $voucher_refund_type,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_carriers',
        title: 'List carriers',
        description: 'Lists the carriers as Shipping > Carriers shows them, enabled or not, in its order, with the tracking URL (@ where the tracking number goes). Take id_carrier from here for shipping.carriers of somcp_create_product and somcp_update_product: never guess one. PrestaShop gives a carrier a new id_carrier at each edit; id_reference stays the same and matches the orders placed before. For the carrier and tracking number of one order use somcp_get_order; to change a tracking number, somcp_set_order_tracking.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'active' => [
                'type' => 'boolean',
                'description' => 'The Status filter: true for enabled carriers only, false for disabled ones only. Left out, every carrier, since a disabled one can still be tied to a product.',
            ],
            'is_free' => [
                'type' => 'boolean',
                'description' => 'The Free shipping filter: true for free carriers only, false for paying ones only. Left out, both.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the carrier name (Name), case-insensitive. Left out, every carrier.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the delay, which is translated; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCarriers($active = null, $is_free = null, $name = null, $language = null): string
    {
        return $this->call('somcp_list_carriers', [
            'active' => $active,
            'is_free' => $is_free,
            'name' => $name,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_countries',
        title: 'List countries',
        description: 'Lists the countries of International > Locations > Countries: id_country, name, iso_code, call prefix, zone, Enabled, and what an address there must hold (states, postcode and its format, tax identification number). Take iso_code from here before giving a country to another tool: never guess one. total_count gives all the matches: read the next page with offset. For the zones themselves use somcp_list_zones.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_country' => [
                'type' => 'integer',
                'description' => 'Keep the country with this identifier (ID), as the filter of the list: an identifier no country of the shop has gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the country name (Country), case-insensitive, read in the language of the answer. Left out, every country.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'The ISO code of one country (ISO code), exact and case-insensitive, for example fr.',
            ],
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Keep the countries of this zone (Zone), an id_zone from somcp_list_zones; a zone the shop does not have is refused.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled countries only, false for disabled ones only. Left out, all of them.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the names; a code the shop does not have is refused. The shop default language when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many countries to return, 50 by default and 300 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCountries($id_country = null, $name = null, $iso_code = null, $id_zone = null, $active = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_countries', [
            'id_country' => $id_country,
            'name' => $name,
            'iso_code' => $iso_code,
            'id_zone' => $id_zone,
            'active' => $active,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_order_statuses',
        title: 'List order statuses',
        description: 'Lists the order statuses of this shop with their identifiers and what each sets off: whether it counts the order as paid or shipped, whether reaching it emails the customer and with what. Call it before filtering orders by status or changing one. Identifiers differ from shop to shop: never assume one. Each status lists its roles (shipped, delivered, refunded, payment_accepted...): match on a role, not on the name, which is translated and the merchant can change; no role means the merchant or a module created it. To read orders use somcp_search_orders.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listOrderStatuses($language = null): string
    {
        return $this->call('somcp_list_order_statuses', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_return_statuses',
        title: 'List return statuses',
        description: 'Lists the return statuses of this shop with their identifiers: the steps a merchandise return goes through, from waiting for confirmation to return completed or denied, with the colour each one is shown in and whether the merchant can remove it. Status identifiers are specific to each shop - a merchant renames them and adds their own - so never assume one. Call it before reasoning about the state of a return. Do not use it for the statuses of an order: somcp_list_order_statuses lists those, and a return status is not an order status.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the names; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listReturnStatuses($language = null): string
    {
        return $this->call('somcp_list_return_statuses', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_states',
        title: 'List states',
        description: 'Lists the states of International > Locations > States: id_state, name, iso_code, country, zone, Enabled. The iso_code, within its country, is what state and states of every other tool take: take it from here, never guess one. Filter by country with its ISO code, as the other tools take it. total_count gives all the matches: read the next page with offset. For the countries use somcp_list_countries, for the zones somcp_list_zones.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_state' => [
                'type' => 'integer',
                'description' => 'Keep the state with this identifier (ID), as the filter of the list: an identifier no state of the shop has gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the state name (Name), case-insensitive. Left out, every state.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'The ISO code of the state (ISO code), exact and case-insensitive, for example CA; states of other countries may share it.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Keep the states of this country (Country), its ISO code as somcp_list_countries gives it, for example US; a country the shop does not have is refused.',
            ],
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Keep the states of this zone (Zone), an id_zone from somcp_list_zones; a zone the shop does not have is refused.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled states only, false for disabled ones only. Left out, all of them.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many states to return, 50 by default and 300 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listStates($id_state = null, $name = null, $iso_code = null, $country = null, $id_zone = null, $active = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_states', [
            'id_state' => $id_state,
            'name' => $name,
            'iso_code' => $iso_code,
            'country' => $country,
            'id_zone' => $id_zone,
            'active' => $active,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_zones',
        title: 'List zones',
        description: 'Lists the zones of International > Locations > Zones, by identifier as that list: id_zone, name, Enabled, and the number of countries in each. Take id_zone from here before giving a zone to a carrier: never guess one. For the zones one carrier already serves and its prices per zone, use somcp_get_carrier.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Keep the zone with this identifier (ID), as the filter of the list: an identifier no zone of the shop has gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the zone name (Zone), case-insensitive. Left out, every zone.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled zones only, false for disabled ones only. Left out, all of them.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listZones($id_zone = null, $name = null, $active = null): string
    {
        return $this->call('somcp_list_zones', [
            'id_zone' => $id_zone,
            'name' => $name,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_resend_order_status_email',
        title: 'Resend the email of an order status',
        description: 'Sends again the email of one past status of an order, like Resend email on a line of the Status tab of the order page. Take the status line from history of somcp_get_order. A status the shop does not email is refused. This does not change the status (that is somcp_set_order_status) and does not write to the customer (that is somcp_add_order_message). Every call emails the customer and nothing on the order records it: call it once and do not retry on a lost answer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_order_history' => [
                'type' => 'integer',
                'description' => 'Which status line to resend, from history[].id_order_history of somcp_get_order. Never guessed.',
            ],
        ],
        'required' => [
            'id_order_history',
        ],
        'additionalProperties' => false,
    ])]
    public function resendOrderStatusEmail($id_order = null, $reference = null, $id_order_history = null): string
    {
        return $this->call('somcp_resend_order_status_email', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_order_history' => $id_order_history,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_return_order_products',
        title: 'Return products of an order',
        description: 'Records products the customer sent back on one delivered order and refunds them, like the Return products button of the order page: whole quantities of some lines (id_order_detail from somcp_get_order), the shipping if asked. Needs merchandise returns on. Ask whether the goods go back in stock, say the lines and what will be generated, and wait for the go-ahead. Never to be retried on a lost answer: check products[].quantity_refunded of somcp_get_order. Not delivered yet: somcp_issue_standard_refund. Chosen amounts: somcp_issue_partial_refund.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'lines' => [
                'type' => 'array',
                'description' => 'The lines sent back, one entry per line; each line\'s price is refunded.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_order_detail' => [
                            'type' => 'integer',
                            'description' => 'The line, from products[].id_order_detail of somcp_get_order.',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                            'description' => 'How many units came back, at least 1 and at most what is left to refund on the line.',
                        ],
                    ],
                    'required' => [
                        'id_order_detail',
                        'quantity',
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'restock' => [
                'type' => 'boolean',
                'description' => 'Re-stock products: put the returned units back in stock. No default: ask the merchant whether the goods can be sold again.',
            ],
            'refund_shipping' => [
                'type' => 'boolean',
                'description' => 'Refund the shipping, what is left of it. False when left out.',
            ],
            'credit_slip' => [
                'type' => 'boolean',
                'description' => 'Generate a credit slip. True when left out, as the box is ticked when the form opens.',
            ],
            'voucher' => [
                'type' => 'boolean',
                'description' => 'Generate a voucher for the refunded amount. False when left out. At least one of credit_slip and voucher must be true.',
            ],
            'voucher_refund_type' => [
                'type' => 'string',
                'enum' => [
                    'product_prices',
                    'product_prices_excluding_voucher',
                ],
                'description' => 'Only for an order partly paid with a voucher: refund the product prices, or take the initial voucher off them (the default, as on screen).',
            ],
        ],
        'required' => [
            'lines',
            'restock',
        ],
        'additionalProperties' => false,
    ])]
    public function returnOrderProducts($id_order = null, $reference = null, $lines = null, $restock = null, $refund_shipping = null, $credit_slip = null, $voucher = null, $voucher_refund_type = null): string
    {
        return $this->call('somcp_return_order_products', [
            'id_order' => $id_order,
            'reference' => $reference,
            'lines' => $lines,
            'restock' => $restock,
            'refund_shipping' => $refund_shipping,
            'credit_slip' => $credit_slip,
            'voucher' => $voucher,
            'voucher_refund_type' => $voucher_refund_type,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_search_orders',
        title: 'Search orders',
        description: 'Finds orders of this shop by reference, customer, date, status, amount, payment method, delivery country, company or first order, and returns a short line for each. Use it for questions about several orders, or to find the reference of one. To read one order already identified, use somcp_get_order. Carts never paid for are not orders. Status identifiers differ from one shop to the next: take them from somcp_list_order_statuses, never guess one.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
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
                'description' => 'Current order status, an identifier from somcp_list_order_statuses: they are specific to this shop.',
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
                'description' => 'True for orders placed by a customer with no earlier order in any status, false for returning customers. The New client column of the back office.',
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
                'enum' => [
                    'date_desc',
                    'date_asc',
                    'total_desc',
                    'total_asc',
                    'id_desc',
                    'id_asc',
                    'reference_asc',
                    'reference_desc',
                    'delivery_country_asc',
                    'delivery_country_desc',
                    'customer_name_asc',
                    'customer_name_desc',
                    'company_asc',
                    'company_desc',
                    'payment_method_asc',
                    'payment_method_desc',
                    'status_asc',
                    'status_desc',
                ],
                'description' => 'Order of the results, on any column of the Orders list, each way. Most recent first by default; equal values keep the order of id_order.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the country and status names; a code the shop does not have is refused. The shop default language when left out.',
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
    ])]
    public function searchOrders($id_order = null, $reference = null, $customer_name = null, $customer_email = null, $date_from = null, $date_to = null, $status_id = null, $total_min = null, $total_max = null, $payment_method = null, $new_client = null, $delivery_country = null, $company = null, $only_valid = null, $sort = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_search_orders', [
            'id_order' => $id_order,
            'reference' => $reference,
            'customer_name' => $customer_name,
            'customer_email' => $customer_email,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'status_id' => $status_id,
            'total_min' => $total_min,
            'total_max' => $total_max,
            'payment_method' => $payment_method,
            'new_client' => $new_client,
            'delivery_country' => $delivery_country,
            'company' => $company,
            'only_valid' => $only_valid,
            'sort' => $sort,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_invoice_note',
        title: 'Set the note on an invoice',
        description: 'Sets the note printed on one invoice of an order, like Add note / Edit note on an invoice line of the Documents tab of the order page (id_order_invoice from documents.invoices of somcp_get_order). The note is on the PDF the customer receives: for a note the shop alone reads use somcp_set_order_note, for a message to the customer somcp_add_order_message. An empty note clears it, only if the merchant asked. One invoice per call. On a lost answer do not retry: read documents.invoices[].note with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_order_invoice' => [
                'type' => 'integer',
                'description' => 'Which invoice, from documents.invoices[].id_order_invoice of somcp_get_order.',
            ],
            'note' => [
                'type' => 'string',
                'description' => 'The whole note, trimmed; an empty string clears it. No HTML.',
            ],
        ],
        'required' => [
            'id_order_invoice',
            'note',
        ],
        'additionalProperties' => false,
    ])]
    public function setInvoiceNote($id_order = null, $reference = null, $id_order_invoice = null, $note = null): string
    {
        return $this->call('somcp_set_invoice_note', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_order_invoice' => $id_order_invoice,
            'note' => $note,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_order_address',
        title: 'Change an address of an order',
        description: 'Points the delivery or the invoice address of one order to another address of the same customer, like Select another address on the order page; PrestaShop recomputes the taxes and the total. Before the change, warn of it and give the current total from somcp_get_order; after it, give previous_totals and totals from the answer. Not for the content of an address nor the carrier. One order per call. Not to be retried on a lost answer: check addresses with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'address_type' => [
                'type' => 'string',
                'enum' => [
                    'delivery',
                    'invoice',
                ],
                'description' => 'delivery (the Shipping address block) or invoice (the Invoice address block), the two keys of addresses in somcp_get_order.',
            ],
            'id_address' => [
                'type' => 'integer',
                'description' => 'An address of the order\'s customer, from addresses[].id_address of somcp_get_customer, or from the list a refused call returns. Never guessed.',
            ],
        ],
        'required' => [
            'address_type',
            'id_address',
        ],
        'additionalProperties' => false,
    ])]
    public function setOrderAddress($id_order = null, $reference = null, $address_type = null, $id_address = null): string
    {
        return $this->call('somcp_set_order_address', [
            'id_order' => $id_order,
            'reference' => $reference,
            'address_type' => $address_type,
            'id_address' => $id_address,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_order_carrier',
        title: 'Change the carrier of an order',
        description: 'Changes the carrier of one shipment of an order, like the Carrier field of Edit shipping details on the order page; PrestaShop recomputes the shipping cost and the total. Before the change, warn that they will be recomputed and give the current total from somcp_get_order; after it, give previous_totals and totals from the answer. Only the carriers the order may use are taken. The tracking number is somcp_set_order_tracking, the address somcp_set_order_address. One shipment per call. Not to be retried on a lost answer: check shipping.shipments with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_carrier' => [
                'type' => 'integer',
                'description' => 'A carrier the order may use, from somcp_list_carriers or the list a refused call returns. Never guessed.',
            ],
            'id_order_carrier' => [
                'type' => 'integer',
                'description' => 'Which shipment, from shipping.shipments of somcp_get_order. Required only when the order has more than one.',
            ],
        ],
        'required' => [
            'id_carrier',
        ],
        'additionalProperties' => false,
    ])]
    public function setOrderCarrier($id_order = null, $reference = null, $id_carrier = null, $id_order_carrier = null): string
    {
        return $this->call('somcp_set_order_carrier', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_carrier' => $id_carrier,
            'id_order_carrier' => $id_order_carrier,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_order_currency',
        title: 'Change the currency of an order',
        description: 'Changes the currency of one order that is not validated yet, like Change currency in the Payment block of the order page: every amount of the order, its lines, its shipping and its invoices is converted at the exchange rates the shop has today. A validated order is refused, as the back office refuses it; the exchange rates themselves are not set here. One order per call. On a lost answer do not retry: read currency and totals with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'currency' => [
                'type' => 'string',
                'description' => 'ISO code of an active currency of the shop (EUR, USD), as somcp_get_order returns currency. The currency the order already has changes nothing.',
            ],
        ],
        'required' => [
            'currency',
        ],
        'additionalProperties' => false,
    ])]
    public function setOrderCurrency($id_order = null, $reference = null, $currency = null): string
    {
        return $this->call('somcp_set_order_currency', [
            'id_order' => $id_order,
            'reference' => $reference,
            'currency' => $currency,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_order_note',
        title: 'Set the private note of an order',
        description: 'Sets the private note of one order, the Order note (Order private note on PrestaShop 9) of the Status tab of the order page, which only the shop sees: nobody is emailed. The text REPLACES the current note: to add to it, read order.note with somcp_get_order and send the whole text. An empty note clears it, only if the merchant asked. One order per call. To write to the customer, use somcp_add_order_message. Not to be retried on a lost answer: check order.note with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'note' => [
                'type' => 'string',
                'description' => 'The whole new note, which replaces the current one. Plain text, line breaks allowed. An empty string clears the note.',
            ],
        ],
        'required' => [
            'note',
        ],
        'additionalProperties' => false,
    ])]
    public function setOrderNote($id_order = null, $reference = null, $note = null): string
    {
        return $this->call('somcp_set_order_note', [
            'id_order' => $id_order,
            'reference' => $reference,
            'note' => $note,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_order_status',
        title: 'Change the status of an order',
        description: 'Changes the status of one order, as the merchant does on the order page. Depending on the status this emails the customer, moves stock, issues an invoice or records a refund: calling again does not undo it. Take the identifier from somcp_list_order_statuses, never guess it, and pick the status by its role (shipped, delivered, refunded, canceled), not by its name. One order per call; report each result. Not to be retried on a lost answer: a second call can email the customer again - check the status with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order to change, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'status_id' => [
                'type' => 'integer',
                'description' => 'Identifier of the status to set, taken from somcp_list_order_statuses. A deleted status is refused.',
            ],
        ],
        'required' => [
            'status_id',
        ],
        'additionalProperties' => false,
    ])]
    public function setOrderStatus($id_order = null, $reference = null, $status_id = null): string
    {
        return $this->call('somcp_set_order_status', [
            'id_order' => $id_order,
            'reference' => $reference,
            'status_id' => $status_id,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_order_tracking',
        title: 'Set the tracking number of an order',
        description: 'Sets the tracking number of one shipment, like the Tracking number field of Edit shipping details on the Carriers tab of the order page. A new number emails the customer and tells the carrier modules: tell the merchant first. An empty number clears it without email, only if the merchant asked. The carrier and the status are not changed (shipped is somcp_set_order_status). One shipment per call. Not to be retried on a lost answer: a second call could email the customer twice - check shipping.shipments with somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'tracking_number' => [
                'type' => 'string',
                'description' => 'The tracking number, 64 characters at most: letters, digits, spaces and ~ : # , % & _ = ( ) [ ] . ? + - @ /. An empty string clears the number without emailing anyone.',
            ],
            'id_order_carrier' => [
                'type' => 'integer',
                'description' => 'Which shipment, from shipping.shipments of somcp_get_order. Required only when the order has more than one.',
            ],
        ],
        'required' => [
            'tracking_number',
        ],
        'additionalProperties' => false,
    ])]
    public function setOrderTracking($id_order = null, $reference = null, $tracking_number = null, $id_order_carrier = null): string
    {
        return $this->call('somcp_set_order_tracking', [
            'id_order' => $id_order,
            'reference' => $reference,
            'tracking_number' => $tracking_number,
            'id_order_carrier' => $id_order_carrier,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_carrier',
        title: 'Change a carrier',
        description: 'Changes a carrier of Shipping > Carriers: Carrier name, Transit time, Speed grade, Logo, Tracking URL, Active, Group access, Zones (from somcp_list_zones), ranges and prices per zone, the place in the list, Free shipping, handling costs, billing by price or weight, Tax, Out-of-range behavior, size and weight limits. Only what is given changes; the answer of somcp_get_carrier can be given back. A carrier an order uses gets a new id_carrier, which the answer gives. Not for the carrier of one order (somcp_set_order_carrier). Replayable: the same call twice changes nothing the second time.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_carrier' => [
                'type' => 'integer',
                'description' => 'The carrier to change, from somcp_list_carriers or somcp_get_carrier.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes of the languages delay is given in; every active language when left out. A language left out keeps its text.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Carrier name, 64 characters at most.',
            ],
            'delay' => [
                'type' => 'object',
                'description' => 'Transit time, keyed by ISO code, for example {"en": "2 to 3 days"}; 512 characters at most.',
            ],
            'grade' => [
                'type' => 'integer',
                'description' => 'Speed grade, from 0 (slow) to 9 (fast).',
            ],
            'tracking_url' => [
                'type' => 'string',
                'description' => 'Tracking URL, @ where the tracking number goes; an empty text removes it.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Whether customers can choose the carrier.',
            ],
            'group_access' => [
                'type' => 'array',
                'description' => 'Every customer group allowed to use the carrier after the change, as id_group integers from somcp_list_customer_groups or the objects somcp_get_carrier answers.',
            ],
            'zones' => [
                'type' => 'array',
                'description' => 'Every zone the carrier delivers to after the change, as the objects somcp_get_carrier answers or id_zone from somcp_list_zones. An added zone has no price until its ranges get one.',
            ],
            'ranges' => [
                'type' => 'array',
                'description' => 'Every range after the change, as somcp_get_carrier answers them: {from, to, prices: [{id_zone, price_tax_excl}]}, from included, to excluded; null for no price.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Merchant. The place among the carriers, from 0 as somcp_list_carriers gives it (the back office list shows it plus 1); the others shift.',
            ],
            'is_free' => [
                'type' => 'boolean',
                'description' => 'Free shipping. Turned on alone, it turns the handling costs off.',
            ],
            'handling_costs' => [
                'type' => 'boolean',
                'description' => 'Whether the carrier adds the handling costs of Shipping > Preferences. Turned on alone, it turns Free shipping off.',
            ],
            'billing' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Billing: "price" or "weight", by the total price or the total weight of the order.',
            ],
            'id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'Tax: a tax rule from somcp_list_tax_rules, or 0 for No tax. For the shop of the token.',
            ],
            'out_of_range' => [
                'type' => 'string',
                'enum' => [
                    'highest_range',
                    'disable_carrier',
                ],
                'description' => 'Out-of-range behavior: charge the highest range, or disable the carrier.',
            ],
            'max_width' => [
                'type' => 'integer',
                'description' => 'Largest package width the carrier takes, a whole number in the dimension_unit of the shop; 0 for no limit.',
            ],
            'max_height' => [
                'type' => 'integer',
                'description' => 'Largest package height, as max_width.',
            ],
            'max_depth' => [
                'type' => 'integer',
                'description' => 'Largest package depth, as max_width.',
            ],
            'max_weight' => [
                'type' => 'number',
                'description' => 'Heaviest package the carrier takes, in the weight_unit of the shop; 0 for no limit.',
            ],
            'logo' => [
                'type' => 'object',
                'description' => 'Merchant. A new logo, which replaces the current one. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the logo. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the logo on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the logo: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'remove_logo' => [
                'type' => 'boolean',
                'description' => 'Merchant. true removes the logo. Not with logo, which already replaces it.',
            ],
        ],
        'required' => [
            'id_carrier',
        ],
    ])]
    public function updateCarrier($id_carrier = null, $languages = null, $name = null, $delay = null, $grade = null, $tracking_url = null, $active = null, $group_access = null, $zones = null, $ranges = null, $position = null, $is_free = null, $handling_costs = null, $billing = null, $id_tax_rules_group = null, $out_of_range = null, $max_width = null, $max_height = null, $max_depth = null, $max_weight = null, $logo = null, $remove_logo = null): string
    {
        return $this->call('somcp_update_carrier', [
            'id_carrier' => $id_carrier,
            'languages' => $languages,
            'name' => $name,
            'delay' => $delay,
            'grade' => $grade,
            'tracking_url' => $tracking_url,
            'active' => $active,
            'group_access' => $group_access,
            'zones' => $zones,
            'ranges' => $ranges,
            'position' => $position,
            'is_free' => $is_free,
            'handling_costs' => $handling_costs,
            'billing' => $billing,
            'id_tax_rules_group' => $id_tax_rules_group,
            'out_of_range' => $out_of_range,
            'max_width' => $max_width,
            'max_height' => $max_height,
            'max_depth' => $max_depth,
            'max_weight' => $max_weight,
            'logo' => $logo,
            'remove_logo' => $remove_logo,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_country',
        title: 'Change a country',
        description: 'Changes one country of International > Locations > Countries, as Edit then Save or the Enabled switch: name, ISO code, call prefix, default currency, zone, zip code rule and format, address format, active, contains states, tax identification number, tax label. Take id_country from somcp_list_countries; a row of somcp_get_country can be given back whole, and only what differs is written. A new zone takes along the states that were in the old one. For one state use somcp_update_state, for its tax somcp_add_country_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_country' => [
                'type' => 'integer',
                'description' => 'Required. The country to change (ID), from somcp_list_countries.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes of the languages the name is given in, for example ["fr"]; every active language of the shop when left out.',
            ],
            'name' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. Country: one text per language keyed by ISO code, for example {"en": "France"}, 64 characters at most, without < > = { }; a stored name given back is no change. Left out, kept.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code: 2 or 3 letters, for example FR, stored upper case, that no other country has. Left out, kept.',
            ],
            'call_prefix' => [
                'type' => 'integer',
                'description' => 'Merchant. Call prefix: the international dialling code without +, for example 33; 0 for none. Left out, kept.',
            ],
            'id_currency' => [
                'type' => 'integer',
                'description' => 'Merchant. Default currency: 0 for Default store currency, or an id_currency from somcp_list_currencies. Left out, kept.',
            ],
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Merchant. Zone, an id_zone from somcp_list_zones: the zone the carrier prices read for the addresses of this country. Left out, kept.',
            ],
            'need_zip_code' => [
                'type' => 'boolean',
                'description' => 'Merchant. Does it need Zip/Postal code?: whether a new address must give a zip code. Left out, kept.',
            ],
            'zip_code_format' => [
                'type' => 'string',
                'description' => 'Merchant. Zip/Postal code format: L for a letter, N for a digit, C for the ISO code, digits, spaces, dashes, for example NNNNN; "" for no check. Left out, kept.',
            ],
            'address_format' => [
                'type' => [
                    'array',
                    'null',
                ],
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'Merchant. Address format: the lines as somcp_get_country gives them, such as "firstname lastname", "postcode city" or "Country:name"; 255 characters in all. Left out, kept.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Active: false stops offering the country to customers. Left out, kept.',
            ],
            'contains_states' => [
                'type' => 'boolean',
                'description' => 'Merchant. Contains states: whether the address form asks for a state. Left out, kept.',
            ],
            'need_identification_number' => [
                'type' => 'boolean',
                'description' => 'Merchant. Do you need a tax identification number?: whether a new address must give one. Left out, kept.',
            ],
            'display_tax_label' => [
                'type' => 'boolean',
                'description' => 'Merchant. Display tax label (e.g. "Tax incl."): whether its customers see the tax label beside prices. Left out, kept.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_get_country gives it, so a row of that read can be given back whole.',
            ],
            'zone' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_get_country gives it, so a row of that read can be given back whole.',
            ],
            'currency' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Worked out by the shop: taken only as somcp_get_country gives it, so a row of that read can be given back whole.',
            ],
            'states' => [
                'type' => 'integer',
                'description' => 'Worked out by the shop: taken only as somcp_get_country gives it, so a row of that read can be given back whole.',
            ],
            'address_format_used' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'Worked out by the shop: taken only as somcp_get_country gives it, so a row of that read can be given back whole.',
            ],
        ],
        'required' => [
            'id_country',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCountry($id_country = null, $languages = null, $name = null, $iso_code = null, $call_prefix = null, $id_currency = null, $id_zone = null, $need_zip_code = null, $zip_code_format = null, $address_format = null, $active = null, $contains_states = null, $need_identification_number = null, $display_tax_label = null, $language = null, $zone = null, $currency = null, $states = null, $address_format_used = null): string
    {
        return $this->call('somcp_update_country', [
            'id_country' => $id_country,
            'languages' => $languages,
            'name' => $name,
            'iso_code' => $iso_code,
            'call_prefix' => $call_prefix,
            'id_currency' => $id_currency,
            'id_zone' => $id_zone,
            'need_zip_code' => $need_zip_code,
            'zip_code_format' => $zip_code_format,
            'address_format' => $address_format,
            'active' => $active,
            'contains_states' => $contains_states,
            'need_identification_number' => $need_identification_number,
            'display_tax_label' => $display_tax_label,
            'language' => $language,
            'zone' => $zone,
            'currency' => $currency,
            'states' => $states,
            'address_format_used' => $address_format_used,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_country_options',
        title: 'Change the country options',
        description: 'Changes the Country options of International > Locations > Countries, as their Save: Restrict country selections in front office to those covered by active carriers (restrict_to_carriers). When it is true, a customer can only pick in an address a country an active carrier delivers. The answer of somcp_get_country_options can be given back. To switch a country on or off use somcp_update_country, for the zones a carrier serves somcp_update_carrier.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'restrict_to_carriers' => [
                'type' => 'boolean',
                'description' => 'Restrict country selections in front office to those covered by active carriers.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateCountryOptions($restrict_to_carriers = null): string
    {
        return $this->call('somcp_update_country_options', [
            'restrict_to_carriers' => $restrict_to_carriers,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_order_product',
        title: 'Edit a product line of an order',
        description: 'Changes the unit price, the quantity or the invoice of one product line of an order not delivered, like Edit on a line in the Products block of the order page, and recomputes the totals (id_order_detail from products of somcp_get_order). To add a product use somcp_add_order_product, to remove a line somcp_delete_order_product; units the customer will not get go through somcp_cancel_order_products or somcp_issue_partial_refund. Say the new total and wait for the go-ahead. Never to be retried on a lost answer: check somcp_get_order.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order' => [
                'type' => 'integer',
                'description' => 'Identifier of the order, from somcp_search_orders.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Reference of the order, used when no identifier is known. A reference shared by several orders (a split cart) is refused with their identifiers.',
            ],
            'id_order_detail' => [
                'type' => 'integer',
                'description' => 'The line to edit, from products[].id_order_detail of somcp_get_order.',
            ],
            'quantity' => [
                'type' => 'integer',
                'description' => 'New quantity, at least 1. Left out: unchanged. A quantity of 0 is refused: remove the line with somcp_delete_order_product.',
            ],
            'unit_price_tax_excl' => [
                'type' => 'number',
                'description' => 'New unit price tax excl., in the order currency. Left out: unchanged.',
            ],
            'unit_price_tax_incl' => [
                'type' => 'number',
                'description' => 'New unit price tax incl., in the order currency. Given alone, the price tax excl. is worked out with the tax rate of the line.',
            ],
            'id_order_invoice' => [
                'type' => 'integer',
                'description' => 'Move the line to another invoice of the order, from documents.invoices[].id_order_invoice of somcp_get_order. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_order_detail',
        ],
        'additionalProperties' => false,
    ])]
    public function updateOrderProduct($id_order = null, $reference = null, $id_order_detail = null, $quantity = null, $unit_price_tax_excl = null, $unit_price_tax_incl = null, $id_order_invoice = null): string
    {
        return $this->call('somcp_update_order_product', [
            'id_order' => $id_order,
            'reference' => $reference,
            'id_order_detail' => $id_order_detail,
            'quantity' => $quantity,
            'unit_price_tax_excl' => $unit_price_tax_excl,
            'unit_price_tax_incl' => $unit_price_tax_incl,
            'id_order_invoice' => $id_order_invoice,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_order_settings',
        title: 'Change the order settings',
        description: 'Changes Shop Parameters > Order Settings, as the Save of its General and Gift options cards: final summary, guest checkout, reordering, minimum purchase total (0 turns it off), shipping recalculation, delayed shipping, terms of service and their page (an id_cms from somcp_list_cms_pages, 0 for none), backorder status (PrestaShop 9), gift wrapping with its price and tax, recycled packaging. Only the fields given change; the answer of somcp_get_order_settings can be given back.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'final_summary' => [
                'type' => 'boolean',
                'description' => 'Enable final summary: the summary shown before the order is placed.',
            ],
            'guest_checkout' => [
                'type' => 'boolean',
                'description' => 'Enable guest checkout: customers may order without an account.',
            ],
            'disable_reordering' => [
                'type' => 'boolean',
                'description' => 'Disable reordering option in the order history of a customer.',
            ],
            'minimum_purchase_tax_excl' => [
                'type' => 'number',
                'description' => 'Minimum purchase total required in order to validate the order, tax excluded, in the default currency, 0 or more. 0 turns it off.',
            ],
            'recalculate_shipping' => [
                'type' => 'boolean',
                'description' => 'Recalculate shipping costs after editing the order.',
            ],
            'delayed_shipping' => [
                'type' => 'boolean',
                'description' => 'Delayed shipping: customers may have the products in stock shipped first.',
            ],
            'terms_of_service' => [
                'type' => 'boolean',
                'description' => 'Terms of service: customers accept them before they order.',
            ],
            'terms_id_cms' => [
                'type' => 'integer',
                'description' => 'Page for terms and conditions, by its id_cms from somcp_list_cms_pages. 0 for None.',
            ],
            'backorder_status' => [
                'type' => 'boolean',
                'description' => 'Set backorder status. PrestaShop 9 only.',
            ],
            'gift_wrapping' => [
                'type' => 'boolean',
                'description' => 'Offer gift wrapping.',
            ],
            'gift_wrapping_price_tax_excl' => [
                'type' => 'number',
                'description' => 'Gift-wrapping price, tax excluded, in the default currency, 0 or more.',
            ],
            'gift_wrapping_id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'Gift-wrapping tax, by its id_tax_rules_group from somcp_list_tax_rules. 0 for None.',
            ],
            'recycled_packaging' => [
                'type' => 'boolean',
                'description' => 'Offer recycled packaging.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateOrderSettings($final_summary = null, $guest_checkout = null, $disable_reordering = null, $minimum_purchase_tax_excl = null, $recalculate_shipping = null, $delayed_shipping = null, $terms_of_service = null, $terms_id_cms = null, $backorder_status = null, $gift_wrapping = null, $gift_wrapping_price_tax_excl = null, $gift_wrapping_id_tax_rules_group = null, $recycled_packaging = null): string
    {
        return $this->call('somcp_update_order_settings', [
            'final_summary' => $final_summary,
            'guest_checkout' => $guest_checkout,
            'disable_reordering' => $disable_reordering,
            'minimum_purchase_tax_excl' => $minimum_purchase_tax_excl,
            'recalculate_shipping' => $recalculate_shipping,
            'delayed_shipping' => $delayed_shipping,
            'terms_of_service' => $terms_of_service,
            'terms_id_cms' => $terms_id_cms,
            'backorder_status' => $backorder_status,
            'gift_wrapping' => $gift_wrapping,
            'gift_wrapping_price_tax_excl' => $gift_wrapping_price_tax_excl,
            'gift_wrapping_id_tax_rules_group' => $gift_wrapping_id_tax_rules_group,
            'recycled_packaging' => $recycled_packaging,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_order_status',
        title: 'Edit an order status',
        description: 'Changes one order status, as its Edit form of Shop Parameters > Order Settings > Statuses, under the rules of somcp_create_order_status. status_id from somcp_list_order_statuses. Only what is given changes; a status read there can be given back unchanged. A change to what a status sets off (email, invoice, paid, shipped) applies to orders reaching it from now on: tell the merchant first. Not for an order\'s status (somcp_set_order_status), a new status, a deletion (somcp_create_order_status, somcp_delete_order_status) or a return status. Not to be retried: if lost, read the list first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'status_id' => [
                'type' => 'integer',
                'description' => 'The status to change, from somcp_list_order_statuses. Never guessed.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages whose texts are given, among the active languages of the shop. All of them by default. A language left out keeps its texts.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. Shown wherever an order is followed, 64 characters at most, without < > = { }. One per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'color' => [
                'type' => 'string',
                'description' => 'Merchant. The colour the status is highlighted in, as a hex code #RRGGBB, for example #E84C3D. Left out: unchanged.',
            ],
            'icon' => [
                'type' => 'object',
                'description' => 'Merchant. A new 16x16 GIF; not with remove_icon. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the icon. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the icon on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the icon: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'counts_as_valid' => [
                'type' => 'boolean',
                'description' => 'Merchant. Consider the associated order as validated. Left out: unchanged.',
            ],
            'invoice' => [
                'type' => 'boolean',
                'description' => 'Merchant. Allow a customer to download and view PDF versions of their invoices. Left out: unchanged.',
            ],
            'hidden_from_customer' => [
                'type' => 'boolean',
                'description' => 'Merchant. Hide this status in all customer orders. Left out: unchanged.',
            ],
            'sends_email' => [
                'type' => 'boolean',
                'description' => 'Merchant. Send an email to the customer when their order status has changed. Left out: unchanged.',
            ],
            'attaches_invoice_pdf' => [
                'type' => 'boolean',
                'description' => 'Merchant. Attach invoice PDF to the email the status sends. Left out: unchanged.',
            ],
            'attaches_delivery_slip_pdf' => [
                'type' => 'boolean',
                'description' => 'Merchant. Attach delivery slip PDF to the email the status sends. Left out: unchanged.',
            ],
            'shipped' => [
                'type' => 'boolean',
                'description' => 'Merchant. Set the order as shipped. Left out: unchanged.',
            ],
            'paid' => [
                'type' => 'boolean',
                'description' => 'Merchant. Set the order as paid. Left out: unchanged.',
            ],
            'in_transit' => [
                'type' => 'boolean',
                'description' => 'Merchant. Set the order as in transit - the box the 8.0.1 form labels "Show delivery PDF". Left out: unchanged.',
            ],
            'email_template' => [
                'type' => 'object',
                'description' => 'Merchant. The email sent, by ISO code: one of the shop\'s own emails, never a module\'s. Only when sends_email is or becomes true; turning it off empties them. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'logable' => [
                'type' => 'boolean',
                'description' => 'Former name of counts_as_valid, still accepted. Give counts_as_valid instead.',
            ],
            'hidden' => [
                'type' => 'boolean',
                'description' => 'Former name of hidden_from_customer, still accepted. Give hidden_from_customer instead.',
            ],
            'send_email' => [
                'type' => 'boolean',
                'description' => 'Former name of sends_email, still accepted. Give sends_email instead.',
            ],
            'pdf_invoice' => [
                'type' => 'boolean',
                'description' => 'Former name of attaches_invoice_pdf, still accepted. Give attaches_invoice_pdf instead.',
            ],
            'pdf_delivery' => [
                'type' => 'boolean',
                'description' => 'Former name of attaches_delivery_slip_pdf, still accepted. Give attaches_delivery_slip_pdf instead.',
            ],
            'template' => [
                'type' => 'object',
                'description' => 'Former name of email_template, still accepted. Give email_template instead.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'remove_icon' => [
                'type' => 'boolean',
                'description' => 'Merchant. true deletes the icon of the status. Not with icon.',
            ],
        ],
        'required' => [
            'status_id',
        ],
        'additionalProperties' => false,
    ])]
    public function updateOrderStatus($status_id = null, $languages = null, $name = null, $color = null, $icon = null, $counts_as_valid = null, $invoice = null, $hidden_from_customer = null, $sends_email = null, $attaches_invoice_pdf = null, $attaches_delivery_slip_pdf = null, $shipped = null, $paid = null, $in_transit = null, $email_template = null, $logable = null, $hidden = null, $send_email = null, $pdf_invoice = null, $pdf_delivery = null, $template = null, $remove_icon = null): string
    {
        return $this->call('somcp_update_order_status', [
            'status_id' => $status_id,
            'languages' => $languages,
            'name' => $name,
            'color' => $color,
            'icon' => $icon,
            'counts_as_valid' => $counts_as_valid,
            'invoice' => $invoice,
            'hidden_from_customer' => $hidden_from_customer,
            'sends_email' => $sends_email,
            'attaches_invoice_pdf' => $attaches_invoice_pdf,
            'attaches_delivery_slip_pdf' => $attaches_delivery_slip_pdf,
            'shipped' => $shipped,
            'paid' => $paid,
            'in_transit' => $in_transit,
            'email_template' => $email_template,
            'logable' => $logable,
            'hidden' => $hidden,
            'send_email' => $send_email,
            'pdf_invoice' => $pdf_invoice,
            'pdf_delivery' => $pdf_delivery,
            'template' => $template,
            'remove_icon' => $remove_icon,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_payment_restrictions',
        title: 'Change the payment restrictions',
        description: 'Changes Payment > Preferences for one payment module, as the Save of its Currency, Group, Country and Carrier restrictions cards: each list given replaces the stored one, a list left out is kept. One module of the answer of somcp_get_payment_preferences can be given back as it is. To install, enable or configure a payment module use somcp_install_module or somcp_set_module_active.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of the payment module, as somcp_get_payment_preferences gives it, for example ps_checkpayment.',
            ],
            'currencies' => [
                'type' => 'array',
                'description' => 'Full list after the call, replacing the stored one: each item an id_currency from somcp_list_currencies or the object of the read. One item, -1 or -2 when the module takes one.',
            ],
            'groups' => [
                'type' => 'array',
                'description' => 'Full list after the call, replacing the stored one: each item a id_group from somcp_list_customer_groups or the object of the read. [] offers the module to none.',
            ],
            'countries' => [
                'type' => 'array',
                'description' => 'Full list after the call, replacing the stored one: each item a id_country from somcp_list_countries or the object of the read. [] offers the module to none.',
            ],
            'carriers' => [
                'type' => 'array',
                'description' => 'Full list after the call, replacing the stored one: each item a id_carrier from somcp_list_carriers or the object of the read. [] offers the module to none.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for the names in the answer. The shop default language when left out.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function updatePaymentRestrictions($name = null, $currencies = null, $groups = null, $countries = null, $carriers = null, $language = null): string
    {
        return $this->call('somcp_update_payment_restrictions', [
            'name' => $name,
            'currencies' => $currencies,
            'groups' => $groups,
            'countries' => $countries,
            'carriers' => $carriers,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_return_status',
        title: 'Change a return status',
        description: 'Changes one return status, a step of a merchandise return, with the fields and rules of somcp_create_return_status: name and color. Take id_order_return_state from somcp_list_return_statuses, never guessed; the five the shop starts with can be changed too. Only what is given changes; with languages left out every language is filled, so pass languages to change one. Nothing is written unless the whole call is valid. Not for order statuses; use somcp_create_return_status to add one. One status per call. Do not retry on a lost answer: read somcp_list_return_statuses first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_order_return_state' => [
                'type' => 'integer',
                'description' => 'The return status to change, from somcp_list_return_statuses.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. The name of the step, 64 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'color' => [
                'type' => 'string',
                'description' => 'Merchant. The colour the status is highlighted in, as a hex code #RRGGBB, for example #E84C3D. Left out, or "" on a status without one: unchanged.',
            ],
            'removable' => [
                'type' => 'boolean',
                'description' => 'As somcp_list_return_statuses returns it, accepted unchanged only: worked out by the shop, the five statuses every shop starts with cannot be deleted.',
            ],
        ],
        'required' => [
            'id_order_return_state',
        ],
        'additionalProperties' => false,
    ])]
    public function updateReturnStatus($id_order_return_state = null, $languages = null, $name = null, $color = null, $removable = null): string
    {
        return $this->call('somcp_update_return_status', [
            'id_order_return_state' => $id_order_return_state,
            'languages' => $languages,
            'name' => $name,
            'color' => $color,
            'removable' => $removable,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_shipping_preferences',
        title: 'Change the shipping preferences',
        description: 'Changes Shipping > Preferences, as the Save of its Handling and Carrier options cards: Handling charges, Free shipping starts at a price and at a weight (0 turns it off), the Default carrier (best_price, best_grade, or one carrier by its id_carrier from somcp_list_carriers), and how carriers are sorted. Only the fields given change; the answer of somcp_get_shipping_preferences can be given back. For the ranges of one carrier use somcp_update_carrier.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'handling_cost_tax_excl' => [
                'type' => 'number',
                'description' => 'Handling charges, tax excluded, in the default currency, 0 or more. Added only by the carriers whose handling costs are on.',
            ],
            'free_shipping_from_price' => [
                'type' => 'number',
                'description' => 'Free shipping starts at this order amount, 0 or more. 0 turns it off.',
            ],
            'free_shipping_from_weight' => [
                'type' => 'number',
                'description' => 'Free shipping starts at this weight, in the shop weight unit, 0 or more. 0 turns it off.',
            ],
            'default_carrier' => [
                'type' => 'string',
                'enum' => [
                    'best_price',
                    'best_grade',
                    'carrier',
                ],
                'description' => 'Default carrier: the best price, the best grade, or the carrier of default_id_carrier.',
            ],
            'default_id_carrier' => [
                'type' => 'integer',
                'description' => 'The default carrier, by its id_carrier from somcp_list_carriers. Implies default_carrier carrier.',
            ],
            'carrier_sort' => [
                'type' => 'string',
                'enum' => [
                    'price',
                    'position',
                ],
                'description' => 'Sort by: how the storefront orders the carriers offered.',
            ],
            'carrier_order' => [
                'type' => 'string',
                'enum' => [
                    'ascending',
                    'descending',
                ],
                'description' => 'Order by: ascending or descending.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateShippingPreferences($handling_cost_tax_excl = null, $free_shipping_from_price = null, $free_shipping_from_weight = null, $default_carrier = null, $default_id_carrier = null, $carrier_sort = null, $carrier_order = null): string
    {
        return $this->call('somcp_update_shipping_preferences', [
            'handling_cost_tax_excl' => $handling_cost_tax_excl,
            'free_shipping_from_price' => $free_shipping_from_price,
            'free_shipping_from_weight' => $free_shipping_from_weight,
            'default_carrier' => $default_carrier,
            'default_id_carrier' => $default_id_carrier,
            'carrier_sort' => $carrier_sort,
            'carrier_order' => $carrier_order,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_state',
        title: 'Change a state',
        description: 'Changes one state of International > Locations > States, as Edit then Save or the Enabled switch: Name, ISO code, Country, Zone, Status. Take id_state from somcp_list_states; a row of it can be given back whole, and only what differs is written. A state used by addresses or tax rule rows keeps its country. The zone is the merchant\'s choice. To create a state use somcp_create_state, to delete one somcp_delete_state, for its tax somcp_update_country_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_state' => [
                'type' => 'integer',
                'description' => 'Required. The state to change (ID), from somcp_list_states.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Name, as shown in addresses and on invoices, 80 characters at most, without < > = { }. Left out, kept.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code: 1 to 4 letters or digits, optionally a dash and 1 to 4 more, for example CA or US-CA; stored upper case. Left out, kept.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. Country, its ISO code as somcp_list_countries gives it, for example US; the country must use states. Left out, kept.',
            ],
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Merchant. Zone, an id_zone from somcp_list_zones: the zone the carrier prices read for the addresses of this state. Left out, kept.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Status: false stops offering the state in the address form. Left out, kept.',
            ],
            'id_country' => [
                'type' => 'integer',
                'description' => 'Worked out by the shop: taken only as somcp_list_states gives it, so a row of that list can be given back whole.',
            ],
            'country_name' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_list_states gives it.',
            ],
            'zone' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_list_states gives it.',
            ],
        ],
        'required' => [
            'id_state',
        ],
        'additionalProperties' => false,
    ])]
    public function updateState($id_state = null, $name = null, $iso_code = null, $country = null, $id_zone = null, $active = null, $id_country = null, $country_name = null, $zone = null): string
    {
        return $this->call('somcp_update_state', [
            'id_state' => $id_state,
            'name' => $name,
            'iso_code' => $iso_code,
            'country' => $country,
            'id_zone' => $id_zone,
            'active' => $active,
            'id_country' => $id_country,
            'country_name' => $country_name,
            'zone' => $zone,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_zone',
        title: 'Change a zone',
        description: 'Changes one zone of International > Locations > Zones, as its edit form then Save or the Enabled switch of the list: Name and Active. Take id_zone from somcp_list_zones; a row of it can be given back whole, and only what differs is written. Disabling a zone stops every carrier that serves it for the addresses of its countries: say so first. For the zones a carrier serves use somcp_update_carrier; to create a zone, somcp_create_zone.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'orders']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_zone' => [
                'type' => 'integer',
                'description' => 'Required. The zone to change (ID), from somcp_list_zones.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Name, 64 characters at most, without < > = { }. Left out, kept.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Active: true allows shipping to this zone, false stops it. Left out, kept.',
            ],
            'countries' => [
                'type' => 'integer',
                'description' => 'Worked out by the shop: taken only as somcp_list_zones gives it, so a row of that list can be given back whole.',
            ],
        ],
        'required' => [
            'id_zone',
        ],
        'additionalProperties' => false,
    ])]
    public function updateZone($id_zone = null, $name = null, $active = null, $countries = null): string
    {
        return $this->call('somcp_update_zone', [
            'id_zone' => $id_zone,
            'name' => $name,
            'active' => $active,
            'countries' => $countries,
        ]);
    }
}

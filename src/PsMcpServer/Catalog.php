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
 * The catalog tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Catalog extends Tools
{
    #[PsMcpTool(
        name: 'somcp_add_country_rule',
        title: 'Add a country to a tax rule',
        description: 'Adds a row to one tax rule of International > Taxes > Tax Rules, as the New tax rule panel of its edit page: Country, State, Zip/Postal code range, Behavior, Tax, Description. A rule charges nothing without one. Read the rule with somcp_get_tax_rule first; the same call twice adds it twice. id_tax comes from somcp_list_taxes. A rule used by past orders gets a new id_tax_rules_group, given in the answer. A row read with somcp_get_tax_rule or deleted with somcp_delete_country_rule can be given back without id_tax_rule, country_name, state_name, tax_name and rate. New rule: somcp_create_tax_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'The rule to add to, from somcp_list_tax_rules.',
            ],
            'country' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. ISO code of the Country, for example US, or null for All: one row for each country of the shop, active or not.',
            ],
            'state' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. One state, as somcp_get_tax_rule gives it: the ISO code of one of the country\'s states, or null for the whole country (All); states for several.',
            ],
            'states' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'Merchant. The list for several states: ISO codes of the country\'s states, for example ["AL", "FL"], one row each. Left out or empty: the whole country (All). Only for a country with states.',
            ],
            'zipcode_from' => [
                'type' => 'string',
                'description' => 'Merchant. First bound of the Zip/Postal code range, in the format of the country. Left out: every zip code.',
            ],
            'zipcode_to' => [
                'type' => 'string',
                'description' => 'Merchant. Second bound of the range, only with zipcode_from; the two are put in order.',
            ],
            'behavior' => [
                'type' => 'string',
                'enum' => [
                    'this_tax_only',
                    'combine',
                    'one_after_another',
                ],
                'description' => 'Merchant. Behavior: this_tax_only (the default), combine or one_after_another, as somcp_get_tax_rule gives it.',
            ],
            'id_tax' => [
                'type' => 'integer',
                'description' => 'Merchant. The Tax, from somcp_list_taxes; 0 is No Tax.',
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Merchant. Description of the row, 100 characters at most.',
            ],
        ],
        'required' => [
            'id_tax_rules_group',
            'country',
            'id_tax',
        ],
        'additionalProperties' => false,
    ])]
    public function addCountryRule($id_tax_rules_group = null, $country = null, $state = null, $states = null, $zipcode_from = null, $zipcode_to = null, $behavior = null, $id_tax = null, $description = null): string
    {
        return $this->call('somcp_add_country_rule', [
            'id_tax_rules_group' => $id_tax_rules_group,
            'country' => $country,
            'state' => $state,
            'states' => $states,
            'zipcode_from' => $zipcode_from,
            'zipcode_to' => $zipcode_to,
            'behavior' => $behavior,
            'id_tax' => $id_tax,
            'description' => $description,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_attribute_group',
        title: 'Create an attribute group',
        description: 'Creates one attribute group (Size, Colour...), as the attribute form of Catalog > Attributes & Features > Attributes, placed last and without values: add them with somcp_create_attribute_value. Read somcp_list_attributes first: PrestaShop accepts two groups of the same name. Each field says who fills it: Merchant - ask and never invent; Assistant - write it in every language being filled and show it before the call. To change a group use somcp_update_attribute_group. One group per call. Not to be retried: if the answer is lost, look for the name in somcp_list_attributes before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'description' => 'Merchant. Required. The name the back office lists the group under, 128 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'public_name' => [
                'type' => 'object',
                'description' => 'Merchant. Required. The name customers see on the product page, 64 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'group_type' => [
                'type' => 'string',
                'enum' => [
                    'select',
                    'radio',
                    'color',
                ],
                'description' => 'Merchant. Required. How customers pick a value on the product page: select (a drop-down list), radio (radio buttons) or color (colour swatches, each value then carrying a colour or a texture).',
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens ("size"); empty: the name. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'indexable' => [
                'type' => [
                    'boolean',
                    'null',
                ],
                'description' => 'Merchant. Faceted search: whether filtered pages on this group are open to search engines. false by default, as in the form.',
            ],
        ],
        'required' => [
            'name',
            'public_name',
            'group_type',
        ],
        'additionalProperties' => false,
    ])]
    public function createAttributeGroup($languages = null, $name = null, $public_name = null, $group_type = null, $url_name = null, $meta_title = null, $indexable = null): string
    {
        return $this->call('somcp_create_attribute_group', [
            'languages' => $languages,
            'name' => $name,
            'public_name' => $public_name,
            'group_type' => $group_type,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
            'indexable' => $indexable,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_attribute_value',
        title: 'Create an attribute value',
        description: 'Adds one value (M under Size, Red under Colour...) to an attribute group, placed last, as the value form of Catalog > Attributes & Features > Attributes. id_attribute_group comes from somcp_list_attributes: never guess one; read it first, a name the group already holds is refused. Each field says who fills it: Merchant - ask and never invent; Assistant - write it in every language being filled and show it before the call. One value per call. Not to be retried: if the answer is lost, look for the value in somcp_list_attributes before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute_group' => [
                'type' => 'integer',
                'description' => 'Merchant. Required. Identifier of the attribute group the value belongs to, from somcp_list_attributes.',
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
                'description' => 'Merchant. Required. The value shown on the product page, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens ("blue"); empty: the name. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'color' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. Groups of type color only: the colour of the swatch, as a hex code such as #E84C3D.',
            ],
            'texture' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Merchant. Color groups only: the swatch image. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the texture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the texture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the texture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'required' => [
            'id_attribute_group',
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createAttributeValue($id_attribute_group = null, $languages = null, $name = null, $url_name = null, $meta_title = null, $color = null, $texture = null): string
    {
        return $this->call('somcp_create_attribute_value', [
            'id_attribute_group' => $id_attribute_group,
            'languages' => $languages,
            'name' => $name,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
            'color' => $color,
            'texture' => $texture,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_category',
        title: 'Create a category',
        description: 'Creates one category, as Catalog > Categories > Add new category: name, parent, Displayed, descriptions, groups, SEO fields and images. Only name is required; it goes under Home. Each field says who fills it: Merchant - ask and never invent; from the shop - let the merchant pick from the list read; Assistant - write it in every language being filled and show it before the call. An image that cannot be fetched is reported in images. To change one use somcp_update_category. One category per call. Not to be retried: if the answer is lost, look for the name in somcp_list_categories first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'description' => 'Merchant. Required, 128 characters at most, without < > { } (nor ; = # before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'id_parent' => [
                'type' => 'integer',
                'description' => 'Merchant, from the shop: the parent category, from somcp_list_categories. Home when left out; never the root category.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Displayed on the storefront; true by default.',
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Assistant. Shown at the top of the category page, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'additional_description' => [
                'type' => 'object',
                'description' => 'Assistant. Additional information shown below the products, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'groups' => [
                'type' => 'array',
                'description' => 'Merchant, from the shop: the customer groups that can see the category, by id_group from somcp_list_customer_groups or as somcp_get_category returns them. Every group when left out.',
                'items' => [
                    'anyOf' => [
                        [
                            'type' => 'integer',
                        ],
                        [
                            'type' => 'object',
                            'properties' => [
                                'id_group' => [
                                    'type' => 'integer',
                                ],
                                'name' => [
                                    'type' => 'string',
                                    'description' => 'Ignored: the group is taken by its id_group.',
                                ],
                            ],
                            'required' => [
                                'id_group',
                            ],
                        ],
                    ],
                ],
            ],
            'link_rewrite' => [
                'type' => 'object',
                'description' => 'Assistant. The friendly URL, 128 characters at most; made from the name when left out. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant. PrestaShop 8 only, refused on 9. 5 keywords at most, comma separated, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'redirect_type' => [
                'type' => 'string',
                'description' => 'Assistant. PrestaShop 9 only: what the category page does while it is not displayed - 301 or 302 (redirect), 404 or 410. Left out: the shop default.',
            ],
            'id_type_redirected' => [
                'type' => 'integer',
                'description' => 'Assistant. PrestaShop 9 only: the category a 301 or 302 redirects to, from somcp_list_categories; 0 or left out for the closest parent.',
            ],
            'cover_image' => [
                'type' => 'object',
                'description' => 'Merchant. The cover image. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the cover image. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the cover image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the cover image: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'thumbnail_image' => [
                'type' => 'object',
                'description' => 'Merchant. The Category thumbnail. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the category thumbnail. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the category thumbnail on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the category thumbnail: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'menu_thumbnails' => [
                'type' => 'array',
                'description' => 'Merchant. PrestaShop 8 only, refused on 9, which dropped them: up to 3 images the main menu shows, each given like the cover image.',
                'items' => [
                    'type' => 'object',
                    'description' => 'Merchant. One menu thumbnail. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                    'properties' => [
                        'url' => [
                            'type' => 'string',
                            'description' => 'Public https address of a menu thumbnail. Give url or upload_ref, not both.',
                        ],
                        'upload_ref' => [
                            'type' => 'string',
                            'description' => 'Reference of a menu thumbnail on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                        ],
                        'download_ref' => [
                            'type' => 'string',
                            'description' => 'The download_ref the matching get gave for a menu thumbnail: given back alone, it keeps the file as it is.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createCategory($languages = null, $name = null, $id_parent = null, $active = null, $description = null, $additional_description = null, $groups = null, $link_rewrite = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $redirect_type = null, $id_type_redirected = null, $cover_image = null, $thumbnail_image = null, $menu_thumbnails = null): string
    {
        return $this->call('somcp_create_category', [
            'languages' => $languages,
            'name' => $name,
            'id_parent' => $id_parent,
            'active' => $active,
            'description' => $description,
            'additional_description' => $additional_description,
            'groups' => $groups,
            'link_rewrite' => $link_rewrite,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'redirect_type' => $redirect_type,
            'id_type_redirected' => $id_type_redirected,
            'cover_image' => $cover_image,
            'thumbnail_image' => $thumbnail_image,
            'menu_thumbnails' => $menu_thumbnails,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_currency',
        title: 'Add a currency',
        description: 'Adds one currency to International > Localization > Currencies, as Add new currency: an official one (Select a currency) or, with alternative, one PrestaShop does not know (Create an alternative currency). ISO code, Exchange rate, Decimals, Status, and optionally the names and symbols, otherwise filled from CLDR. Read somcp_list_currencies first. The rate is the merchant\'s - ask, never invent. For a currency the shop already has, somcp_update_currency; payment modules accepting it are set in Payment > Preferences (somcp_update_payment_restrictions).',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'iso_code' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Select a currency: the ISO 4217 code of an official currency (e.g. CHF, GBP); with alternative, three letters no official currency has.',
            ],
            'alternative' => [
                'type' => 'boolean',
                'description' => 'Merchant. Create an alternative currency: true for a currency PrestaShop does not know (a local or loyalty currency), named by the merchant. Left out, an official one.',
            ],
            'conversion_rate' => [
                'type' => 'number',
                'description' => 'Merchant. Required. Exchange rate: the value of 1 unit of the default currency in this one, above 0, 6 decimals kept.',
            ],
            'precision' => [
                'type' => 'integer',
                'description' => 'Merchant. Decimals: the number of decimals prices show, 0 or more. Left out, the decimals of the currency in CLDR, 2 for an alternative one.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Status: true offers the currency. true by default, as the page.',
            ],
            'name' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Merchant. Currency name, an object keyed by ISO code of language (a text alone on a shop with one language). Left out or empty, the CLDR name (the ISO code for an alternative currency).',
            ],
            'symbol' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Merchant. Symbol, keyed as name. Left out or empty, the CLDR symbol.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'The ISO codes of the languages name and symbol fill; every active language when left out.',
            ],
        ],
        'required' => [
            'iso_code',
            'conversion_rate',
        ],
        'additionalProperties' => false,
    ])]
    public function createCurrency($iso_code = null, $alternative = null, $conversion_rate = null, $precision = null, $active = null, $name = null, $symbol = null, $languages = null): string
    {
        return $this->call('somcp_create_currency', [
            'iso_code' => $iso_code,
            'alternative' => $alternative,
            'conversion_rate' => $conversion_rate,
            'precision' => $precision,
            'active' => $active,
            'name' => $name,
            'symbol' => $symbol,
            'languages' => $languages,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_feature',
        title: 'Create a feature',
        description: 'Creates one feature (Composition, Material...), as the feature form of Catalog > Attributes & Features > Features, without values: add them with somcp_create_feature_value. Read somcp_list_features first: PrestaShop accepts two features of the same name. Each field says who fills it: Merchant - ask and never invent; Assistant - write it in every language being filled and show it before the call. To change a feature use somcp_update_feature. One feature per call. Not to be retried: if the answer is lost, look for the name in somcp_list_features before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'description' => 'Merchant. Required. The name shown on the product page, 128 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens; empty: the name. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'indexable' => [
                'type' => [
                    'boolean',
                    'null',
                ],
                'description' => 'Merchant. Faceted search: whether filtered pages on this feature are open to search engines. false by default, as in the form.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createFeature($languages = null, $name = null, $url_name = null, $meta_title = null, $indexable = null): string
    {
        return $this->call('somcp_create_feature', [
            'languages' => $languages,
            'name' => $name,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
            'indexable' => $indexable,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_feature_value',
        title: 'Create a feature value',
        description: 'Adds one predefined value (Cotton, Linen...) to a feature, as the value form of Catalog > Attributes & Features > Features. id_feature comes from somcp_list_features: never guess one; read it first, a text the feature already holds is refused. Each field says who fills it: Merchant - ask and never invent; Assistant - write it in every language being filled and show it before the call. For a value of one product only use somcp_update_product. One value per call. Not to be retried: if the answer is lost, look for the value in somcp_list_features before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature' => [
                'type' => 'integer',
                'description' => 'Merchant. Required. Identifier of the feature the value belongs to, from somcp_list_features.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'value' => [
                'type' => 'object',
                'description' => 'Merchant. Required. The value shown on the product page, 255 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens; empty: the value. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
        ],
        'required' => [
            'id_feature',
            'value',
        ],
        'additionalProperties' => false,
    ])]
    public function createFeatureValue($id_feature = null, $languages = null, $value = null, $url_name = null, $meta_title = null): string
    {
        return $this->call('somcp_create_feature_value', [
            'id_feature' => $id_feature,
            'languages' => $languages,
            'value' => $value,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_language',
        title: 'Add a language',
        description: 'Adds one language to International > Localization > Languages, as Add new language: Name, ISO code, Language code, Date format, Date format (full), Flag, "No-picture" image, RTL language and Status. Read somcp_list_languages first. Every text of the shop is copied from the default language into it, to translate. To change a language, somcp_update_language.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Name, 32 characters at most, without < > = { }.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'Merchant. Required. ISO code: two letters no language of the shop has, for example fr, stored lower case.',
            ],
            'language_code' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Language code: the IETF language tag, for example en-us or pt-br, stored lower case.',
            ],
            'date_format' => [
                'type' => 'string',
                'description' => 'Merchant. Date format: the short PHP date format, 32 characters at most. Left out, Y-m-d.',
            ],
            'date_format_full' => [
                'type' => 'string',
                'description' => 'Merchant. Date format (full): the PHP date and time format. Left out, Y-m-d H:i:s.',
            ],
            'flag' => [
                'type' => 'object',
                'description' => 'Merchant. Required. Flag: the picture shown beside the language. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the flag. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the flag on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the flag: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'no_picture' => [
                'type' => 'object',
                'description' => 'Merchant. Required. Shown in it where a product has no picture. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the image. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the image: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'is_rtl' => [
                'type' => 'boolean',
                'description' => 'Merchant. RTL language: true for a language written right to left. Left out, false.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Status: true offers the language. true by default, as the page.',
            ],
        ],
        'required' => [
            'name',
            'iso_code',
            'language_code',
            'flag',
            'no_picture',
        ],
        'additionalProperties' => false,
    ])]
    public function createLanguage($name = null, $iso_code = null, $language_code = null, $date_format = null, $date_format_full = null, $flag = null, $no_picture = null, $is_rtl = null, $active = null): string
    {
        return $this->call('somcp_create_language', [
            'name' => $name,
            'iso_code' => $iso_code,
            'language_code' => $language_code,
            'date_format' => $date_format,
            'date_format_full' => $date_format_full,
            'flag' => $flag,
            'no_picture' => $no_picture,
            'is_rtl' => $is_rtl,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_manufacturer',
        title: 'Create a brand',
        description: 'Creates one brand, as the brand form of Catalog > Brands & Suppliers > Brands, enabled unless told otherwise. Read somcp_list_manufacturers first: PrestaShop accepts two brands of the same name. Each field says who fills it: Merchant - ask and never invent; Assistant - write it in every language being filled and show it before the call. A logo that cannot be had does not stop the creation. To change a brand use somcp_update_manufacturer. One brand per call. Not to be retried: if the answer is lost, look for the name in somcp_list_manufacturers before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'type' => 'string',
                'description' => 'Merchant. Required, one text for every language: a brand name is not translated. 64 characters at most, without < > { } (nor ; = # before PrestaShop 9.1).',
            ],
            'short_description' => [
                'type' => 'object',
                'description' => 'Assistant. Shown at the top of the brand page, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Assistant. The full presentation of the brand, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant. PrestaShop 8, refused on 9. Up to 5 keywords, comma separated, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'logo' => [
                'type' => 'object',
                'description' => 'Merchant. The logo. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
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
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enabled on the storefront; true by default.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createManufacturer($languages = null, $name = null, $short_description = null, $description = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $logo = null, $active = null): string
    {
        return $this->call('somcp_create_manufacturer', [
            'languages' => $languages,
            'name' => $name,
            'short_description' => $short_description,
            'description' => $description,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'logo' => $logo,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_manufacturer_address',
        title: 'Add a brand address',
        description: 'Adds one address to a brand, as the brand address form of Catalog > Brands & Suppliers > Brands. id_manufacturer comes from somcp_list_manufacturers: never guess one. Read somcp_list_manufacturer_addresses for that brand first: PrestaShop accepts the same address twice. Every field is the merchant\'s: ask and never invent. To change an address use somcp_update_manufacturer_address. One address per call. Not to be retried: if the answer is lost, read somcp_list_manufacturer_addresses for the brand before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_manufacturer' => [
                'type' => 'integer',
                'description' => 'Merchant. Required. Identifier of the brand, from somcp_list_manufacturers.',
            ],
            'lastname' => [
                'type' => 'string',
                'description' => 'Merchant. Last name of the contact: required, 255 characters at most, without digits nor ! < > , ; ? = + ( ) / @ # " ° * { } _ $ % :.',
            ],
            'firstname' => [
                'type' => 'string',
                'description' => 'Merchant. First name of the contact: required, 255 characters at most, without digits nor ! < > , ; ? = + ( ) / @ # " ° * { } _ $ % :.',
            ],
            'address1' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Street and number, 128 characters at most.',
            ],
            'address2' => [
                'type' => 'string',
                'description' => 'Merchant. Address line 2, 128 characters at most.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Merchant. Postal code, 12 characters at most, in the format of the country when it has one.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'Merchant. Required. 64 characters at most.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. Required. ISO code of the country, for example FR, among the countries of this shop.',
            ],
            'state' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the state, for example CA: required when the country has states, refused when it has none.',
            ],
            'dni' => [
                'type' => 'string',
                'description' => 'Merchant. National identification number, 16 characters at most: required when the country asks for one.',
            ],
            'phone' => [
                'type' => 'string',
                'description' => 'Merchant. Phone number: digits, spaces and + - . ( ) / only, 32 characters at most.',
            ],
            'phone_mobile' => [
                'type' => 'string',
                'description' => 'Merchant. Mobile phone number, same rules as phone.',
            ],
            'other' => [
                'type' => 'string',
                'description' => 'Merchant. Other information, 300 characters at most, without < > { }.',
            ],
        ],
        'required' => [
            'id_manufacturer',
            'lastname',
            'firstname',
            'address1',
            'city',
            'country',
        ],
        'additionalProperties' => false,
    ])]
    public function createManufacturerAddress($id_manufacturer = null, $lastname = null, $firstname = null, $address1 = null, $address2 = null, $postcode = null, $city = null, $country = null, $state = null, $dni = null, $phone = null, $phone_mobile = null, $other = null): string
    {
        return $this->call('somcp_create_manufacturer_address', [
            'id_manufacturer' => $id_manufacturer,
            'lastname' => $lastname,
            'firstname' => $firstname,
            'address1' => $address1,
            'address2' => $address2,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'state' => $state,
            'dni' => $dni,
            'phone' => $phone,
            'phone_mobile' => $phone_mobile,
            'other' => $other,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_product',
        title: 'Create a product',
        description: 'Creates one product in this shop, inactive unless options.active is set. Takes everything somcp_get_product reads, in the same groups and under the same names; only basics.name and pricing.price_tax_excl are required. Identifiers come from the somcp_list_* tools; who fills each field, and how texts and languages work, is set out in the Managing products prompt. One product per call. To change an existing product use somcp_update_product. Not to be retried: if the answer is lost, find the product with somcp_search_products first, because a second call creates a second product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
            'basics' => [
                'type' => 'object',
                'properties' => [
                    'product_type' => [
                        'type' => 'string',
                        'enum' => [
                            'standard',
                            'combinations',
                            'pack',
                            'virtual',
                        ],
                        'description' => 'Merchant. combinations when combinations are given, standard otherwise. A pack takes its products in pack, a virtual product its file in virtual_file.',
                    ],
                    'name' => [
                        'type' => 'object',
                        'description' => 'Merchant. Required, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'description_short' => [
                        'type' => 'object',
                        'description' => 'Assistant. The summary, at most the shop\'s Max size of short description; 100 to 200 characters reads best. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'description' => [
                        'type' => 'object',
                        'description' => 'Assistant. The description, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                ],
                'required' => [
                    'name',
                ],
                'additionalProperties' => false,
            ],
            'categories' => [
                'type' => 'object',
                'properties' => [
                    'categories' => [
                        'type' => 'array',
                        'description' => 'Merchant, from the shop: category identifiers from somcp_list_categories.',
                        'items' => [
                            'type' => 'integer',
                        ],
                    ],
                    'id_category_default' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: the main category, one of categories (added to them if missing). The first category given otherwise, the home category when none is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'brand' => [
                'type' => 'object',
                'properties' => [
                    'id_manufacturer' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: brand identifier from somcp_list_manufacturers.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'related_products' => [
                'type' => 'array',
                'description' => 'Merchant: identifiers of related products. Find candidates with somcp_search_products and let the merchant pick.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'references' => [
                'type' => 'object',
                'properties' => [
                    'reference' => [
                        'type' => 'string',
                        'description' => 'Merchant. 50 characters at most, used by no other product or combination.',
                    ],
                    'mpn' => [
                        'type' => 'string',
                        'description' => 'Merchant. Manufacturer part number.',
                    ],
                    'upc' => [
                        'type' => 'string',
                        'description' => 'Merchant. UPC barcode.',
                    ],
                    'ean13' => [
                        'type' => 'string',
                        'description' => 'Merchant. EAN-13 or JAN barcode.',
                    ],
                    'isbn' => [
                        'type' => 'string',
                        'description' => 'Merchant. ISBN.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'features' => [
                'type' => 'array',
                'description' => 'Merchant, from the shop: features from somcp_list_features, each with an existing value or a custom value for this product only.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_feature' => [
                            'type' => 'integer',
                            'description' => 'Feature identifier.',
                        ],
                        'id_feature_value' => [
                            'type' => 'integer',
                            'description' => 'One of its values. Leave out to give value instead.',
                        ],
                        'value' => [
                            'type' => 'object',
                            'description' => 'A custom value, instead of id_feature_value. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                    ],
                    'required' => [
                        'id_feature',
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'attachments' => [
                'type' => 'array',
                'description' => 'Merchant, from the shop: document identifiers from somcp_list_attachments. Files do not travel through the call.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'condition' => [
                'type' => 'object',
                'properties' => [
                    'condition' => [
                        'type' => 'string',
                        'description' => 'Merchant. new, used or refurbished; PrestaShop 9 adds open_box, damaged and new_with_defects.',
                    ],
                    'show_condition' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Show it on the product page.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'customization' => [
                'type' => 'object',
                'properties' => [
                    'fields' => [
                        'type' => 'array',
                        'description' => 'Merchant: what the customer fills in when ordering.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'type' => [
                                    'type' => 'string',
                                    'enum' => [
                                        'file',
                                        'text',
                                    ],
                                ],
                                'name' => [
                                    'type' => 'object',
                                    'description' => 'The label the customer reads. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                                    'additionalProperties' => [
                                        'type' => 'string',
                                    ],
                                ],
                                'required' => [
                                    'type' => 'boolean',
                                ],
                            ],
                            'required' => [
                                'type',
                                'name',
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'stock' => [
                'type' => 'object',
                'properties' => [
                    'quantity' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Quantity in stock; with combinations, give each one its own instead.',
                    ],
                    'location' => [
                        'type' => 'string',
                        'description' => 'Merchant. Where it is stored.',
                    ],
                    'out_of_stock' => [
                        'type' => 'string',
                        'enum' => [
                            'deny',
                            'allow',
                            'default',
                        ],
                        'description' => 'Merchant. Orders when out of stock: refused, accepted, or the shop default.',
                    ],
                    'available_now' => [
                        'type' => 'object',
                        'description' => 'Merchant. Label when in stock; left out, the shop default label shows. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'available_later' => [
                        'type' => 'object',
                        'description' => 'Merchant. Label when out of stock and orders are accepted. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'available_date' => [
                        'type' => 'string',
                        'description' => 'Merchant. Availability date, YYYY-MM-DD.',
                    ],
                    'minimal_quantity' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Minimum quantity for sale, 1 or more; 1 by default.',
                    ],
                    'low_stock_threshold' => [
                        'type' => [
                            'integer',
                            'null',
                        ],
                        'description' => 'Merchant. Low stock level; null for none.',
                    ],
                    'low_stock_alert' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Send an email when the quantity reaches the low stock level.',
                    ],
                    'pack_stock_type' => [
                        'type' => 'string',
                        'enum' => [
                            'pack',
                            'products',
                            'both',
                            'default',
                        ],
                        'description' => 'Merchant. Pack stock behaviour: decrement the pack only, the products only, both, or the shop default. A pack only.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'pack' => [
                'type' => 'object',
                'description' => 'A pack only (product_type pack).',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'description' => 'Merchant, from the shop: the products of the pack, found with somcp_search_products. A pack cannot hold a pack.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id_product' => [
                                    'type' => 'integer',
                                    'description' => 'From somcp_search_products.',
                                ],
                                'id_product_attribute' => [
                                    'type' => 'integer',
                                    'description' => 'A combination of that product, from somcp_get_product; 0 or left out for a product without combinations.',
                                ],
                                'quantity' => [
                                    'type' => 'integer',
                                    'description' => '1 or more; 1 by default.',
                                ],
                            ],
                            'required' => [
                                'id_product',
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'virtual_file' => [
                'type' => 'object',
                'description' => 'A virtual product only (product_type virtual): the file customers download.',
                'properties' => [
                    'file' => [
                        'type' => 'object',
                        'description' => 'Merchant. Required. url: a public https address the shop downloads (no redirect); upload_ref: from somcp_upload_file or the chat. One of the two; within the shop\'s maximum attachment size.',
                        'properties' => [
                            'url' => [
                                'type' => 'string',
                            ],
                            'upload_ref' => [
                                'type' => 'string',
                            ],
                        ],
                        'additionalProperties' => false,
                    ],
                    'display_filename' => [
                        'type' => 'string',
                        'description' => 'Merchant. Required. The file name customers see.',
                    ],
                    'nb_downloadable' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Number of allowed downloads, 0 for unlimited.',
                    ],
                    'date_expiration' => [
                        'type' => [
                            'string',
                            'null',
                        ],
                        'description' => 'Merchant. Expiration date, YYYY-MM-DD; null for none.',
                    ],
                    'nb_days_accessible' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Number of days the link works after the order, 0 for unlimited.',
                    ],
                ],
                'required' => [
                    'file',
                    'display_filename',
                ],
                'additionalProperties' => false,
            ],
            'shipping' => [
                'type' => 'object',
                'properties' => [
                    'width' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop dimension unit.',
                    ],
                    'height' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop dimension unit.',
                    ],
                    'depth' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop dimension unit.',
                    ],
                    'weight' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop weight unit.',
                    ],
                    'additional_delivery_times' => [
                        'type' => 'string',
                        'enum' => [
                            'none',
                            'default',
                            'product',
                        ],
                        'description' => 'Merchant. Delivery time shown: none, the shop default, or this product\'s.',
                    ],
                    'delivery_in_stock' => [
                        'type' => 'object',
                        'description' => 'Merchant. Delivery time of this product when in stock. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'delivery_out_stock' => [
                        'type' => 'object',
                        'description' => 'Merchant. Delivery time of this product when out of stock. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'additional_shipping_cost' => [
                        'type' => 'number',
                        'description' => 'Merchant. Tax excluded.',
                    ],
                    'carriers' => [
                        'type' => 'array',
                        'description' => 'Merchant, from the shop: carrier identifiers from somcp_list_carriers. None means every carrier, as in the back office.',
                        'items' => [
                            'type' => 'integer',
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'pricing' => [
                'type' => 'object',
                'properties' => [
                    'price_tax_excl' => [
                        'type' => 'number',
                        'description' => 'Merchant. Required. Selling price, tax excluded.',
                    ],
                    'id_tax_rules_group' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: tax rule from somcp_list_tax_rules, 0 for no tax. Left out, the rule the back office preselects for a new product.',
                    ],
                    'wholesale_price' => [
                        'type' => 'number',
                        'description' => 'Merchant. Purchase price, tax excluded.',
                    ],
                    'unit_price_tax_excl' => [
                        'type' => 'number',
                        'description' => 'Merchant. Price per unit, tax excluded.',
                    ],
                    'unity' => [
                        'type' => 'string',
                        'description' => 'Merchant. The unit, for example per kilo.',
                    ],
                    'on_sale' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Show the "on sale" flag.',
                    ],
                    'ecotax_tax_excl' => [
                        'type' => 'number',
                        'description' => 'Merchant. Ecotax, tax excluded. Refused on PrestaShop 9 while the ecotax is switched off in the shop\'s tax settings, unless it is the value already stored, given back unchanged.',
                    ],
                ],
                'required' => [
                    'price_tax_excl',
                ],
                'additionalProperties' => false,
            ],
            'specific_prices' => [
                'type' => 'object',
                'properties' => [
                    'rules' => [
                        'type' => 'array',
                        'description' => 'Merchant: specific prices, each for this shop.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'combination' => [
                                    'type' => 'integer',
                                    'description' => 'Position in combinations, from 0. Left out: the whole product.',
                                ],
                                'currency' => [
                                    'type' => 'string',
                                    'description' => 'ISO code, left out for all currencies.',
                                ],
                                'country' => [
                                    'type' => 'string',
                                    'description' => 'ISO code, left out for all countries.',
                                ],
                                'id_group' => [
                                    'type' => 'integer',
                                    'description' => 'From somcp_list_customer_groups, 0 for all; ask the merchant.',
                                ],
                                'id_customer' => [
                                    'type' => 'integer',
                                    'description' => 'From somcp_search_customers, 0 for all customers.',
                                ],
                                'from_quantity' => [
                                    'type' => 'integer',
                                    'description' => '1 by default.',
                                ],
                                'price' => [
                                    'type' => 'number',
                                    'description' => 'A fixed price tax excluded, or -1 (the default) to keep the product price.',
                                ],
                                'reduction' => [
                                    'type' => 'number',
                                    'description' => 'An amount, or for a percentage the fraction PrestaShop stores: 0.2 for 20 %.',
                                ],
                                'reduction_type' => [
                                    'type' => 'string',
                                    'enum' => [
                                        'amount',
                                        'percentage',
                                    ],
                                ],
                                'reduction_tax' => [
                                    'type' => 'boolean',
                                    'description' => 'Whether an amount is tax included; true by default.',
                                ],
                                'from' => [
                                    'type' => 'string',
                                    'description' => 'Start, ISO 8601 as somcp_get_product gives it, converted to the shop\'s time zone; without an offset, the shop\'s time. Left out: no start.',
                                ],
                                'to' => [
                                    'type' => 'string',
                                    'description' => 'End, ISO 8601, read as from. Left out: no end.',
                                ],
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                    'priorities' => [
                        'type' => 'array',
                        'description' => 'Merchant: the order used to pick between rules, the four of id_shop, id_currency, id_country, id_group.',
                        'items' => [
                            'type' => 'string',
                        ],
                    ],
                    'use_default_priorities' => [
                        'type' => 'boolean',
                        'description' => 'Merchant: true for Use default order (the shop default), false for Set a specific order for this product, given in priorities.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'seo' => [
                'type' => 'object',
                'properties' => [
                    'meta_title' => [
                        'type' => 'object',
                        'description' => 'Assistant. 128 at most; over 70 cut in search. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'meta_description' => [
                        'type' => 'object',
                        'description' => 'Assistant. 512 at most; over 160 cut in search. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'link_rewrite' => [
                        'type' => 'object',
                        'description' => 'Assistant. The friendly URL; generated from the name when left out. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'redirect_type' => [
                        'type' => 'string',
                        'description' => 'Assistant. Product page while inactive: 404, 410, 301-product, 302-product, 301-category, 302-category; PrestaShop 9 adds default, 200-displayed, 404-displayed, 410-displayed. Left out: shop default.',
                    ],
                    'id_type_redirected' => [
                        'type' => 'integer',
                        'description' => 'Assistant. The product or category a 301 or 302 redirects to.',
                    ],
                    'meta_keywords' => [
                        'type' => 'object',
                        'description' => 'Assistant. PrestaShop 8 only; refused on 9, which dropped them. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'tags' => [
                        'type' => 'object',
                        'description' => 'Assistant and merchant. Tags (Étiquettes), comma separated, not meta_keywords; 32 characters each, no < > = # { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'options' => [
                'type' => 'object',
                'properties' => [
                    'visibility' => [
                        'type' => 'string',
                        'enum' => [
                            'both',
                            'catalog',
                            'search',
                            'none',
                        ],
                        'description' => 'Merchant. Where the product shows.',
                    ],
                    'available_for_order' => [
                        'type' => 'boolean',
                        'description' => 'Merchant.',
                    ],
                    'show_price' => [
                        'type' => 'boolean',
                        'description' => 'Merchant.',
                    ],
                    'online_only' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Web exclusive, not sold in store.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. false by default: the product is created offline.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'suppliers' => [
                'type' => 'object',
                'properties' => [
                    'id_supplier_default' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: default supplier from somcp_list_suppliers. The first supplier given otherwise.',
                    ],
                    'suppliers' => [
                        'type' => 'array',
                        'description' => 'Merchant: per supplier, and per combination when it differs.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id_supplier' => [
                                    'type' => 'integer',
                                ],
                                'combination' => [
                                    'type' => 'integer',
                                    'description' => 'Position in combinations, from 0. Left out: the product.',
                                ],
                                'product_supplier_reference' => [
                                    'type' => 'string',
                                    'description' => 'The supplier\'s own reference.',
                                ],
                                'product_supplier_price_te' => [
                                    'type' => 'number',
                                    'description' => 'Purchase price at this supplier, tax excluded.',
                                ],
                                'currency' => [
                                    'type' => 'string',
                                    'description' => 'ISO code among the shop currencies; the shop default otherwise.',
                                ],
                            ],
                            'required' => [
                                'id_supplier',
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'images' => [
                'type' => 'array',
                'description' => 'Merchant and assistant: the merchant gives the images, the assistant writes the legends. Each by url (public https, no redirect, 10 MB at most) or upload_ref: JPEG, PNG, GIF, WebP, never file content.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'url' => [
                            'type' => 'string',
                            'description' => 'Public https address of the image. Give url or upload_ref, not both.',
                        ],
                        'upload_ref' => [
                            'type' => 'string',
                            'description' => 'Reference of an image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                        ],
                        'legend' => [
                            'type' => 'object',
                            'description' => 'Alternative text of the image. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                        'cover' => [
                            'type' => 'boolean',
                            'description' => 'The main image; the first one otherwise.',
                        ],
                        'position' => [
                            'type' => 'integer',
                            'description' => 'Order of the images, from 1; the order given otherwise.',
                        ],
                        'combinations' => [
                            'type' => 'array',
                            'description' => 'Positions in combinations, from 0, of the combinations this image illustrates.',
                            'items' => [
                                'type' => 'integer',
                            ],
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'combinations' => [
                'type' => 'array',
                'description' => 'Merchant and assistant: the merchant gives the attributes (sizes, colours), the assistant prepares codes and shows them first. One is the default.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'attributes' => [
                            'type' => 'array',
                            'description' => 'Merchant, from the shop: attribute values from somcp_list_attributes, one per attribute group. Two combinations cannot have the same ones.',
                            'items' => [
                                'type' => 'integer',
                            ],
                        ],
                        'default_on' => [
                            'type' => 'boolean',
                            'description' => 'The default combination; the first one otherwise.',
                        ],
                        'reference' => [
                            'type' => 'string',
                            'description' => '50 characters at most, used nowhere else.',
                        ],
                        'mpn' => [
                            'type' => 'string',
                        ],
                        'upc' => [
                            'type' => 'string',
                        ],
                        'ean13' => [
                            'type' => 'string',
                        ],
                        'isbn' => [
                            'type' => 'string',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                        ],
                        'location' => [
                            'type' => 'string',
                        ],
                        'available_date' => [
                            'type' => 'string',
                            'description' => 'YYYY-MM-DD.',
                        ],
                        'available_now' => [
                            'type' => 'object',
                            'description' => 'Label when in stock. From PrestaShop 8.1. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                        'available_later' => [
                            'type' => 'object',
                            'description' => 'Label when out of stock. From PrestaShop 8.1. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                        'price_impact_tax_excl' => [
                            'type' => 'number',
                            'description' => 'Added to the product price, tax excluded; negative to lower it.',
                        ],
                        'unit_price_impact_tax_excl' => [
                            'type' => 'number',
                        ],
                        'weight_impact' => [
                            'type' => 'number',
                        ],
                        'wholesale_price' => [
                            'type' => 'number',
                        ],
                        'ecotax_tax_excl' => [
                            'type' => 'number',
                            'description' => 'Ecotax of this combination, tax excluded; 0 to use the product\'s. On PrestaShop 9 with the ecotax switched off in the tax settings, only the stored value, given back unchanged.',
                        ],
                        'minimal_quantity' => [
                            'type' => 'integer',
                            'description' => '1 by default.',
                        ],
                        'low_stock_threshold' => [
                            'type' => [
                                'integer',
                                'null',
                            ],
                            'description' => 'Low stock level; null for none.',
                        ],
                        'low_stock_alert' => [
                            'type' => 'boolean',
                            'description' => 'Email at the low stock level.',
                        ],
                    ],
                    'required' => [
                        'attributes',
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => [
            'basics',
            'pricing',
        ],
        'additionalProperties' => false,
    ])]
    public function createProduct($languages = null, $basics = null, $categories = null, $brand = null, $related_products = null, $references = null, $features = null, $attachments = null, $condition = null, $customization = null, $stock = null, $pack = null, $virtual_file = null, $shipping = null, $pricing = null, $specific_prices = null, $seo = null, $options = null, $suppliers = null, $images = null, $combinations = null): string
    {
        return $this->call('somcp_create_product', [
            'languages' => $languages,
            'basics' => $basics,
            'categories' => $categories,
            'brand' => $brand,
            'related_products' => $related_products,
            'references' => $references,
            'features' => $features,
            'attachments' => $attachments,
            'condition' => $condition,
            'customization' => $customization,
            'stock' => $stock,
            'pack' => $pack,
            'virtual_file' => $virtual_file,
            'shipping' => $shipping,
            'pricing' => $pricing,
            'specific_prices' => $specific_prices,
            'seo' => $seo,
            'options' => $options,
            'suppliers' => $suppliers,
            'images' => $images,
            'combinations' => $combinations,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_supplier',
        title: 'Create a supplier',
        description: 'Creates one supplier, as the supplier form of Catalog > Brands & Suppliers > Suppliers, enabled unless told otherwise. Read somcp_list_suppliers first: PrestaShop accepts two suppliers of the same name. Each field says who fills it: Merchant - ask and never invent; Assistant - write it in every language being filled and show it before the call. A logo that cannot be had does not stop the creation. To change a supplier use somcp_update_supplier. One supplier per call. Not to be retried: if the answer is lost, look for the name in somcp_list_suppliers before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'type' => 'string',
                'description' => 'Merchant. Required, one text for every language: a supplier name is not translated. 64 characters at most, without < > { } (nor ; = # before PrestaShop 9.1).',
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Assistant. The presentation of the supplier, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'phone' => [
                'type' => 'string',
                'description' => 'Merchant. Phone number: digits, spaces and + - . ( ) / only, 32 characters at most.',
            ],
            'phone_mobile' => [
                'type' => 'string',
                'description' => 'Merchant. Mobile phone number, same rules as phone.',
            ],
            'address1' => [
                'type' => 'string',
                'description' => 'Merchant. Required. Street and number, 128 characters at most.',
            ],
            'address2' => [
                'type' => 'string',
                'description' => 'Merchant. Address line 2, 128 characters at most.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Merchant. Postal code, 12 characters at most, in the format of the country when it has one.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'Merchant. Required. 64 characters at most.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. Required. ISO code of the country, for example FR, among the countries of this shop.',
            ],
            'state' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the state, for example CA: required when the country has states, refused when it has none.',
            ],
            'dni' => [
                'type' => 'string',
                'description' => 'Merchant. National identification number, 16 characters at most: required when the country asks for one.',
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant. PrestaShop 8, refused on 9. Up to 5 keywords, comma separated, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'logo' => [
                'type' => 'object',
                'description' => 'Merchant. The logo. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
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
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enabled on the storefront; true by default.',
            ],
        ],
        'required' => [
            'name',
            'address1',
            'city',
            'country',
        ],
        'additionalProperties' => false,
    ])]
    public function createSupplier($languages = null, $name = null, $description = null, $phone = null, $phone_mobile = null, $address1 = null, $address2 = null, $postcode = null, $city = null, $country = null, $state = null, $dni = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $logo = null, $active = null): string
    {
        return $this->call('somcp_create_supplier', [
            'languages' => $languages,
            'name' => $name,
            'description' => $description,
            'phone' => $phone,
            'phone_mobile' => $phone_mobile,
            'address1' => $address1,
            'address2' => $address2,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'state' => $state,
            'dni' => $dni,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'logo' => $logo,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_tax',
        title: 'Create a tax',
        description: 'Creates one tax of International > Taxes > Taxes, as Add new tax then Save: a Name per language, a Rate and Enable. A tax rule charges a tax per country: a product takes a tax rule (somcp_create_tax_rule, somcp_add_country_rule with this id_tax), never a tax. Read somcp_list_taxes first: create one only when no tax holds the rate. The name is the merchant\'s - ask, never invent. Left out, Enable is No, as in the form. One tax per call. Not to be retried: if the answer is lost, look for the rate in somcp_list_taxes first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'description' => 'Merchant. Required. The tax name shown in carts and on invoices (e.g. VAT), 32 characters at most, without < > = { }. One per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'rate' => [
                'type' => 'number',
                'description' => 'Merchant. Required. The rate as a percentage from 0 to 100, at most three decimals, for example 20 or 5.5. Stored as given: 5.5 is kept as 5.500.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enable: true makes the tax available to tax rules. false by default, as in the form.',
            ],
        ],
        'required' => [
            'name',
            'rate',
        ],
        'additionalProperties' => false,
    ])]
    public function createTax($languages = null, $name = null, $rate = null, $active = null): string
    {
        return $this->call('somcp_create_tax', [
            'languages' => $languages,
            'name' => $name,
            'rate' => $rate,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_tax_rule',
        title: 'Create a tax rule',
        description: 'Creates one tax rule of International > Taxes > Tax Rules with its Name and Enable, without countries: products then take its id_tax_rules_group. Read somcp_list_tax_rules first: PrestaShop accepts two rules of the same name. The name is the merchant\'s - ask, never invent. Left out, Enable is No, as in the form. One rule per call. Not to be retried: if the answer is lost, look for the name in somcp_list_tax_rules, with active true and with active false, before anything else. To give a rule to a product use somcp_update_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Required. The Name of the rule, at most the size of the Name column (64 characters on PrestaShop 9, 50 on some 8.0 shops), without < > = { }.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enable: true offers the rule on the product page. false by default, as in the form.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createTaxRule($name = null, $active = null): string
    {
        return $this->call('somcp_create_tax_rule', [
            'name' => $name,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_attribute_group',
        title: 'Delete an attribute group',
        description: 'Deletes one attribute group (Size, Color...) with all its values, as Catalog > Attributes & Features > Attributes does. Irreversible: combinations built only on it go with their stock, the others lose one value. Read it with somcp_get_attribute_group, show the merchant its products, combinations_count and combinations_only_on_it, confirm by name. Price rules left on its values are listed in catalog_price_rules. id_attribute_group from somcp_list_attributes. On multistore it leaves this shop only. One group per call. Not to be retried: if the answer is lost, look with somcp_get_attribute_group.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute_group' => [
                'type' => 'integer',
                'description' => 'Identifier of the attribute group, from somcp_list_attributes or somcp_get_attribute_group.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages for the name in the answer, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_attribute_group',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteAttributeGroup($id_attribute_group = null, $language = null): string
    {
        return $this->call('somcp_delete_attribute_group', [
            'id_attribute_group' => $id_attribute_group,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_attribute_value',
        title: 'Delete an attribute value',
        description: 'Deletes one value of an attribute (M, Red...), as the Delete action of Catalog > Attributes & Features > Attributes does. Irreversible: the combinations using it go with their stock and images, a product that loses its default gets a new one. Read it with somcp_get_attribute_value first, where combinations_count and products say what goes, and confirm by name. Price rules left on it are listed in catalog_price_rules. id_attribute from somcp_list_attributes. On multistore it leaves this shop only. One value per call. If the answer is lost, look with somcp_get_attribute_value.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute' => [
                'type' => 'integer',
                'description' => 'Identifier of the attribute value, from somcp_list_attributes or somcp_get_attribute_value.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages for the name in the answer, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_attribute',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteAttributeValue($id_attribute = null, $language = null): string
    {
        return $this->call('somcp_delete_attribute_value', [
            'id_attribute' => $id_attribute,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_category',
        title: 'Delete a category',
        description: 'Deletes one category with all its subcategories, as Catalog > Categories does. Irreversible: read it with somcp_get_category, tell the merchant how many subcategories go with it and what the chosen mode does to products, then confirm by name. Only products left in no category are touched. Root and Home refused. id_category from somcp_list_categories. To hide one use somcp_set_category_active. One category per call. Not to be retried: if the answer is lost, look with somcp_list_categories.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_category' => [
                'type' => 'integer',
                'description' => 'Identifier of the category, taken from somcp_list_categories.',
            ],
            'products' => [
                'type' => 'string',
                'enum' => [
                    'associate_and_disable',
                    'associate_only',
                    'remove_associated',
                ],
                'description' => 'Products left in no category: moved to the parent and switched off (associate_and_disable, recommended by the back office), moved only (associate_only), or deleted (remove_associated).',
            ],
        ],
        'required' => [
            'id_category',
            'products',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCategory($id_category = null, $products = null): string
    {
        return $this->call('somcp_delete_category', [
            'id_category' => $id_category,
            'products' => $products,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_country_rule',
        title: 'Delete a country from a tax rule',
        description: 'Deletes one row of a tax rule of International > Taxes > Tax Rules (a country, state and zip range with its tax), as the row Delete of its edit page. Irreversible. id_tax_rule comes from somcp_get_tax_rule: read the rule and confirm the row with the merchant first; a rule left without rows charges no tax. One row per call. A rule used by orders already placed gets a new id_tax_rules_group, given in the answer. To delete the whole rule use somcp_delete_tax_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax_rule' => [
                'type' => 'integer',
                'description' => 'The row to delete, the id_tax_rule of a country_rules entry of somcp_get_tax_rule.',
            ],
        ],
        'required' => [
            'id_tax_rule',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCountryRule($id_tax_rule = null): string
    {
        return $this->call('somcp_delete_country_rule', [
            'id_tax_rule' => $id_tax_rule,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_currency',
        title: 'Delete a currency',
        description: 'Deletes one currency of International > Localization > Currencies, as the Delete of its row. Never the default currency of a shop, nor one a country uses as its default currency: set the country back with somcp_update_country first. Orders placed in it keep it. The answer holds the currency as it was. To stop offering a currency for a while use somcp_update_currency with active false.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_currency' => [
                'type' => 'integer',
                'description' => 'Required. The currency to delete (ID), from somcp_list_currencies.',
            ],
        ],
        'required' => [
            'id_currency',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCurrency($id_currency = null): string
    {
        return $this->call('somcp_delete_currency', [
            'id_currency' => $id_currency,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_feature',
        title: 'Delete a feature',
        description: 'Deletes one feature (Composition, Material...) with all its values, as Catalog > Attributes & Features > Features does. Irreversible: every product that shows it loses it. Read products_count with somcp_get_feature, tell the merchant, confirm by name. Price rules left on its values are listed in catalog_price_rules. id_feature from somcp_list_features. A feature shared with other shops is refused. One feature per call. Not to be retried: if the answer is lost, look with somcp_get_feature.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature' => [
                'type' => 'integer',
                'description' => 'Identifier of the feature, from somcp_list_features or somcp_get_feature.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages for the name in the answer, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_feature',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteFeature($id_feature = null, $language = null): string
    {
        return $this->call('somcp_delete_feature', [
            'id_feature' => $id_feature,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_feature_value',
        title: 'Delete a feature value',
        description: 'Deletes one predefined value of a feature (Cotton under Composition...), as Catalog > Attributes & Features > Features does. Irreversible: every product that has it loses it. Read products_count with somcp_get_feature_value, tell the merchant, confirm by name. Price rules left on it are listed in catalog_price_rules. id_feature_value from somcp_list_features. A custom value: somcp_update_product; the whole feature: somcp_delete_feature. A value of a shared feature is refused. One value per call. Not to be retried: if the answer is lost, look with somcp_get_feature_value.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature_value' => [
                'type' => 'integer',
                'description' => 'Identifier of the value, from values of somcp_list_features.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages for the names in the answer, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_feature_value',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteFeatureValue($id_feature_value = null, $language = null): string
    {
        return $this->call('somcp_delete_feature_value', [
            'id_feature_value' => $id_feature_value,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_language',
        title: 'Delete a language',
        description: 'Deletes one language of International > Localization > Languages, as the Delete of its row: every text of the shop in it goes too (products, categories, pages, e-mails), which cannot be undone. Take id_lang from somcp_list_languages. The default language and the one you use in the back office are refused. To keep the texts and stop offering the language, somcp_update_language with active false instead.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_lang' => [
                'type' => 'integer',
                'description' => 'Required. The language to delete (ID), from somcp_list_languages.',
            ],
        ],
        'required' => [
            'id_lang',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteLanguage($id_lang = null): string
    {
        return $this->call('somcp_delete_language', [
            'id_lang' => $id_lang,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_manufacturer_address',
        title: 'Delete a brand address',
        description: 'Deletes one brand address, as the Brand addresses list of Catalog > Brands & Suppliers > Brands does; the brand is kept. Irreversible: read it with somcp_get_manufacturer_address and have the merchant confirm, naming the brand and the city. Customer and supplier addresses are refused. id_address comes from somcp_list_manufacturer_addresses: never guess one. To change an address use somcp_update_manufacturer_address. One address per call. Not to be retried: if the answer is lost, read somcp_list_manufacturer_addresses for the brand to see whether it is gone.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_address' => [
                'type' => 'integer',
                'description' => 'Identifier of the brand address, from somcp_list_manufacturer_addresses.',
            ],
        ],
        'required' => [
            'id_address',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteManufacturerAddress($id_address = null): string
    {
        return $this->call('somcp_delete_manufacturer_address', [
            'id_address' => $id_address,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_product',
        title: 'Delete a product',
        description: 'Deletes one product with its combinations, images and stock, as Catalog > Products does. Irreversible: read it with somcp_get_product, have the merchant confirm it by name and reference, and offer somcp_set_product_active instead, which can be undone. id_product from somcp_search_products: never guess one. Orders keep their lines. On multistore it leaves this shop only; still_in_shops says how many others carry it. One product per call. Not to be retried: if the answer is lost, look with somcp_search_products first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'Identifier of the product, taken from somcp_search_products.',
            ],
        ],
        'required' => [
            'id_product',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteProduct($id_product = null): string
    {
        return $this->call('somcp_delete_product', [
            'id_product' => $id_product,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_tax',
        title: 'Delete a tax',
        description: 'Deletes one tax of International > Taxes > Taxes, as the Delete of its row. Irreversible: confirm with the merchant by name first. id_tax from somcp_list_taxes. Refused while tax rule rows still charge it: give those countries another tax with somcp_update_country_rule, or delete the rows with somcp_delete_country_rule first. To turn a tax off instead of deleting it, use somcp_update_tax with active false. One tax per call. Not to be retried: if the answer is lost, look with somcp_list_taxes.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax' => [
                'type' => 'integer',
                'description' => 'The tax to delete, from somcp_list_taxes.',
            ],
        ],
        'required' => [
            'id_tax',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteTax($id_tax = null): string
    {
        return $this->call('somcp_delete_tax', [
            'id_tax' => $id_tax,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_tax_rule',
        title: 'Delete a tax rule',
        description: 'Deletes one tax rule of International > Taxes > Tax Rules with its rows per country, as the Delete action of the list. Irreversible. Read it with somcp_get_tax_rule and confirm with the merchant by name first. id_tax_rules_group from somcp_list_tax_rules. Refused while products or carriers still take it, or another shop has it. To keep it for later, switch it off with somcp_update_tax_rule instead. One rule per call. Not to be retried: if the answer is lost, look with somcp_get_tax_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'The rule to delete, from somcp_list_tax_rules.',
            ],
        ],
        'required' => [
            'id_tax_rules_group',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteTaxRule($id_tax_rules_group = null): string
    {
        return $this->call('somcp_delete_tax_rule', [
            'id_tax_rules_group' => $id_tax_rules_group,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_export_translations',
        title: 'Export the translations of a language',
        description: 'Builds the translation pack of one language as a zip of XLF files, as the card Export a language of International > Translations does: the core parts, a theme and a module, any of them together. Answers a download_ref to hand to somcp_download_file, kept 15 minutes. Nothing of the shop is changed. The pack is what Add / Update a language of another shop imports; to install a language from PrestaShop, somcp_install_language_pack.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'Required. Language: the ISO code of an installed language of the shop, as somcp_list_languages answers iso_code, for example en or fr.',
            ],
            'core' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                    'enum' => [
                        'back_office',
                        'front_office',
                        'email',
                        'other',
                    ],
                ],
                'description' => 'PrestaShop translations: any of back_office, front_office, email, other (the boxes Back office, Front office, Email, Other). email also exports the bodies of the e-mails, as the screen does.',
            ],
            'theme' => [
                'type' => 'string',
                'description' => 'Theme translations: the name of an installed theme other than classic, as somcp_get_theme answers name. The wordings of classic are the core\'s Front office.',
            ],
            'module' => [
                'type' => 'string',
                'description' => 'Installed module translations: the technical name of an installed module, as somcp_list_modules answers name.',
            ],
        ],
        'required' => [
            'language',
        ],
        'additionalProperties' => false,
    ])]
    public function exportTranslations($language = null, $core = null, $theme = null, $module = null): string
    {
        return $this->call('somcp_export_translations', [
            'language' => $language,
            'core' => $core,
            'theme' => $theme,
            'module' => $module,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_attribute_group',
        title: 'Get an attribute group',
        description: 'Returns what the attribute form of Catalog > Attributes & Features > Attributes shows for one group (Size, Color...): name (back office), public_name (product page), group_type, position (0 for the first), the number of its values, the faceted search fields (null without the faceted search module), and what a delete takes: combinations_count, combinations_only_on_it (deleted with their stock) and products, to show the merchant before somcp_delete_attribute_group. id_attribute_group from somcp_list_attributes: never guess one. Values: somcp_list_attributes; one: somcp_get_attribute_value.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute_group' => [
                'type' => 'integer',
                'description' => 'Identifier of the attribute group, from somcp_list_attributes.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_attribute_group',
        ],
        'additionalProperties' => false,
    ])]
    public function getAttributeGroup($id_attribute_group = null, $language = null): string
    {
        return $this->call('somcp_get_attribute_group', [
            'id_attribute_group' => $id_attribute_group,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_attribute_value',
        title: 'Get an attribute value',
        description: 'Returns what the value form of Catalog > Attributes & Features > Attributes shows for one value (M under Size, Red under Colour...): name, its group, position (0 for the first), and for a colour group its colour and texture (a download_ref for somcp_download_file), null otherwise, and the faceted search fields, null without the faceted search module. id_attribute comes from somcp_list_attributes: never guess one. For the list use somcp_list_attributes; for the group somcp_get_attribute_group.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute' => [
                'type' => 'integer',
                'description' => 'Identifier of the attribute value, from somcp_list_attributes.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_attribute',
        ],
        'additionalProperties' => false,
    ])]
    public function getAttributeValue($id_attribute = null, $language = null): string
    {
        return $this->call('somcp_get_attribute_value', [
            'id_attribute' => $id_attribute,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_category',
        title: 'Get a category',
        description: 'Returns what the form of Catalog > Categories > Edit shows for one category: names, Displayed, parent, position, descriptions, customer groups, friendly and full URL, meta fields, images (download_ref for somcp_download_file), product and subcategory counts, and what the page does while hidden; a field this PrestaShop version lacks is null. Same names as somcp_create_category and somcp_update_category, so a value read here can be given back. id_category from somcp_list_categories: never guess one. Read only. For the list use somcp_list_categories, for its products somcp_search_products.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_category' => [
                'type' => 'integer',
                'description' => 'Identifier of the category, from somcp_list_categories.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_category',
        ],
        'additionalProperties' => false,
    ])]
    public function getCategory($id_category = null, $language = null): string
    {
        return $this->call('somcp_get_category', [
            'id_category' => $id_category,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_category_kpis',
        title: 'Category KPIs',
        description: 'Returns the four figures shown above the category list in Catalog > Categories: how many categories are disabled, how many hold no product, the best selling category of the last month and the average number of products per category. Computed as the back office counts them, for this shop. The best category counts every invoiced order line of the period whatever its current status, as the back office does. For the list of categories use somcp_list_categories, and for one category and its product count use somcp_get_category.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of the language to read the top category name in, for example fr. The shop default is used otherwise.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getCategoryKpis($language = null): string
    {
        return $this->call('somcp_get_category_kpis', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_currency',
        title: 'Read a currency',
        description: 'Reads one currency of International > Localization > Currencies as its Edit page shows it: the fields of somcp_list_currencies, plus Decimals (precision), the numeric ISO code, whether it is an alternative currency, the price format of the language and whether its names or symbols were customized. Take id_currency from somcp_list_currencies. For many currencies use somcp_list_currencies; for the currency of a country, somcp_get_country.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_currency' => [
                'type' => 'integer',
                'description' => 'Required. The currency (ID), from somcp_list_currencies.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the name, the symbol and the format; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_currency',
        ],
        'additionalProperties' => false,
    ])]
    public function getCurrency($id_currency = null, $language = null): string
    {
        return $this->call('somcp_get_currency', [
            'id_currency' => $id_currency,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_feature',
        title: 'Get a feature',
        description: 'Returns what the feature form of Catalog > Attributes & Features > Features shows for one feature (Composition, Material...): name, position (0 for the first), the number of its predefined values, products_count (the products that show it) and the faceted search fields, null without the faceted search module. id_feature comes from somcp_list_features: never guess one. For the list and the names of the values use somcp_list_features; for one value somcp_get_feature_value.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature' => [
                'type' => 'integer',
                'description' => 'Identifier of the feature, from somcp_list_features.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_feature',
        ],
        'additionalProperties' => false,
    ])]
    public function getFeature($id_feature = null, $language = null): string
    {
        return $this->call('somcp_get_feature', [
            'id_feature' => $id_feature,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_feature_value',
        title: 'Get a feature value',
        description: 'Returns what the value form of Catalog > Attributes & Features > Features shows for one predefined value (Cotton under Composition...): its text, its feature with that feature\'s name, the faceted search fields (null without the faceted search module) and, from PrestaShop 9 on, its position (0 for the first), and products_count, the products that have it. id_feature_value comes from somcp_list_features: never guess one. A value typed on one product only is refused: read it with somcp_get_product. For the feature itself use somcp_get_feature.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature_value' => [
                'type' => 'integer',
                'description' => 'Identifier of the value, from somcp_list_features.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_feature_value',
        ],
        'additionalProperties' => false,
    ])]
    public function getFeatureValue($id_feature_value = null, $language = null): string
    {
        return $this->call('somcp_get_feature_value', [
            'id_feature_value' => $id_feature_value,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_general_settings',
        title: 'Read the general settings',
        description: 'Reads the price rounding and storefront pages of Shop Parameters > General: Round mode (half_up, half_down, half_even, half_odd, up, down), Round type (item, line, total), and whether the suppliers, brands and best sellers pages are shown. Change them with somcp_update_general_settings. For the tax options use somcp_get_tax_options, for the default language, country, currency and units somcp_get_localization_settings, for one product\'s price somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getGeneralSettings(): string
    {
        return $this->call('somcp_get_general_settings', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_localization_settings',
        title: 'Read the localization settings',
        description: 'Reads International > Localization > Localization: the default language, country and currency (their ID with ISO code and name), browser detection, the time zone, the weight, distance, volume and dimension units every product and carrier range is read in, and the server language and country identifiers. For the lists of languages, countries or currencies use somcp_list_languages, somcp_list_countries, somcp_list_currencies. To change them, somcp_update_localization_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the names of the default country and currency; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getLocalizationSettings($language = null): string
    {
        return $this->call('somcp_get_localization_settings', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_maintenance_settings',
        title: 'Read the maintenance settings',
        description: 'Reads the Maintenance tab of Shop Parameters > General: whether the store is enabled (store_enabled; false means visitors see the maintenance page), whether logged-in employees still see it (PrestaShop 9 only, null on 8), and the Custom maintenance text in each language. Read it before telling a merchant the shop is open. To change them use somcp_update_maintenance_settings, to check that the shop answers at all somcp_ping, for the price rounding and storefront pages somcp_get_general_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes among the shop\'s active languages for the maintenance text, for example ["en", "fr"]; every active language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getMaintenanceSettings($languages = null): string
    {
        return $this->call('somcp_get_maintenance_settings', [
            'languages' => $languages,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_manufacturer',
        title: 'Get a brand',
        description: 'Returns what the brand form of Catalog > Brands & Suppliers > Brands shows for one brand: name, Enabled, the descriptions, the meta texts (keywords null on PrestaShop 9), the logo (a download_ref for somcp_download_file, null without one) and the number of products of this shop attached to it. id_manufacturer comes from somcp_list_manufacturers: never guess one. For the list use somcp_list_manufacturers; somcp_search_products has no brand filter. For its addresses use somcp_list_manufacturer_addresses.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_manufacturer' => [
                'type' => 'integer',
                'description' => 'Identifier of the brand, from somcp_list_manufacturers.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_manufacturer',
        ],
        'additionalProperties' => false,
    ])]
    public function getManufacturer($id_manufacturer = null, $language = null): string
    {
        return $this->call('somcp_get_manufacturer', [
            'id_manufacturer' => $id_manufacturer,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_manufacturer_address',
        title: 'Get a brand address',
        description: 'Returns every field of one brand address, like the brand address form of Catalog > Brands & Suppliers > Brands: brand, names, address lines, postal code, city, country and state as ISO codes (state null without one), DNI, phones and other information. id_address comes from somcp_list_manufacturer_addresses: never guess one. For the brand itself use somcp_get_manufacturer. Customer and supplier addresses are refused.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_address' => [
                'type' => 'integer',
                'description' => 'Identifier of the brand address, from somcp_list_manufacturer_addresses.',
            ],
        ],
        'required' => [
            'id_address',
        ],
        'additionalProperties' => false,
    ])]
    public function getManufacturerAddress($id_address = null): string
    {
        return $this->call('somcp_get_manufacturer_address', [
            'id_address' => $id_address,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_product',
        title: 'Get a product',
        description: 'Returns everything Catalog > Products > Edit shows for one product, grouped like its tabs: basics, categories, brand, references, features, attachments, stock, pack, virtual file, shipping, pricing and tax, specific prices, SEO, options, suppliers, images and every combination. Prices are the product\'s own: promotions are apart in specific_prices, never mistaken for the price. The images and the virtual file come as download_ref, for somcp_download_file. id_product from somcp_search_products: never guess one. To find products from a name, a reference or an EAN13 use somcp_search_products.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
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
                'description' => 'Identifier of one combination of that product: combinations then holds that one only. Refused if it belongs to another product.',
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
    public function getProduct($id_product = null, $id_product_attribute = null, $language = null): string
    {
        return $this->call('somcp_get_product', [
            'id_product' => $id_product,
            'id_product_attribute' => $id_product_attribute,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_product_settings',
        title: 'Read the product settings',
        description: 'Reads Shop Parameters > Product Settings: catalog mode, new product days, short description size, specific price priorities, the product page options, stock management, out-of-stock ordering and its labels per language, pack stock, and products per page with their order. Read only; change them with somcp_update_product_settings. For the stock or the out-of-stock behavior of one product use somcp_get_stock or somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes among the shop\'s active languages for the stock labels, for example ["en", "fr"]; every active language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getProductSettings($languages = null): string
    {
        return $this->call('somcp_get_product_settings', [
            'languages' => $languages,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_supplier',
        title: 'Get a supplier',
        description: 'Returns what the supplier form of Catalog > Brands & Suppliers > Suppliers shows for one supplier: name, Enabled, description, the contact details of its address with country and state as ISO codes, the meta texts (keywords null on PrestaShop 9), the logo (a download_ref for somcp_download_file, null without one) and the number of products of this shop it supplies. id_supplier comes from somcp_list_suppliers: never guess one. For the list use somcp_list_suppliers; somcp_search_products has no supplier filter.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_supplier' => [
                'type' => 'integer',
                'description' => 'Identifier of the supplier, from somcp_list_suppliers.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_supplier',
        ],
        'additionalProperties' => false,
    ])]
    public function getSupplier($id_supplier = null, $language = null): string
    {
        return $this->call('somcp_get_supplier', [
            'id_supplier' => $id_supplier,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_tax_options',
        title: 'Read the tax options',
        description: 'Reads the Tax options of International > Taxes > Taxes: Enable tax (taxes_enabled), Display tax in the shopping cart, Based on (invoice or delivery address), Use ecotax and the Ecotax tax rule with the rate it charges. Read it before creating taxes or tax rules: when taxes_enabled is false no rate is charged at all. For the taxes and their rates use somcp_list_taxes, for the rate a country charges somcp_get_tax_rule, for a product\'s ecotax somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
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
    public function getTaxOptions($language = null): string
    {
        return $this->call('somcp_get_tax_options', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_tax_rule',
        title: 'Get a tax rule',
        description: 'Reads one tax rule of International > Taxes > Tax Rules as its edit page shows it: Name, Enable and every row, the tax it applies per Country, State and Zip/Postal code with its Behavior, plus the rate in the shop default country. Use it to tell what a customer delivered abroad pays. To list the rules or find an id_tax_rules_group use somcp_list_tax_rules; for the tax of one product use somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'Identifier of the tax rule, from somcp_list_tax_rules (active: false lists the disabled ones).',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'ISO code of a country, for example DE: only the rows of that country. Left out, every row.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the country, state and tax names; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_tax_rules_group',
        ],
        'additionalProperties' => false,
    ])]
    public function getTaxRule($id_tax_rules_group = null, $country = null, $language = null): string
    {
        return $this->call('somcp_get_tax_rule', [
            'id_tax_rules_group' => $id_tax_rules_group,
            'country' => $country,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_import_localization_pack',
        title: 'Import a localization pack',
        description: 'Imports a country\'s localization pack from the shop\'s own file, as Import a localization pack in International > Localization > Localization: states, taxes and tax rules, currencies (created on every connection) and languages (fetched from PrestaShop\'s servers, up to two minutes), units, and the price display of the default groups. Creates what is missing, never changes what exists; units are overwritten. Not undone by a second call, which creates nothing. For one state or tax, somcp_create_state or somcp_create_tax.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'country' => [
                'type' => 'string',
                'description' => 'ISO code of the country whose pack is imported, two letters, for example fr.',
            ],
            'content' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                    'enum' => [
                        'states',
                        'taxes',
                        'currencies',
                        'languages',
                        'units',
                        'groups',
                    ],
                ],
                'description' => 'What to import: states, taxes, currencies, languages, units, groups (price display of the default groups).',
            ],
        ],
        'required' => [
            'country',
            'content',
        ],
        'additionalProperties' => false,
    ])]
    public function importLocalizationPack($country = null, $content = null): string
    {
        return $this->call('somcp_import_localization_pack', [
            'country' => $country,
            'content' => $content,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_install_language_pack',
        title: 'Add or update a language from PrestaShop',
        description: 'Adds a language with its translations, or updates the translations of an installed one, from PrestaShop\'s translation server, as Add / Update a language in International > Translations. The call can take up to two minutes. Every shop of the installation is reached. Do not retry a success: read the languages with somcp_list_languages. To add a language without translations, somcp_create_language; to change one, somcp_update_language.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'iso_code' => [
                'type' => 'string',
                'description' => 'Required. Please select the language you want to add or update: the two letter ISO code of the language, for example fr or de. An installed language is updated, another one added.',
            ],
        ],
        'required' => [
            'iso_code',
        ],
        'additionalProperties' => false,
    ])]
    public function installLanguagePack($iso_code = null): string
    {
        return $this->call('somcp_install_language_pack', [
            'iso_code' => $iso_code,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_attachments',
        title: 'List files',
        description: 'Lists the files of Catalog > Files (manuals, data sheets) that a product can carry, with the columns of that list, filtered by part of the name or of the file name. Take id_attachment from here before creating or changing a product: never guess one. Each file comes as a download_ref for somcp_download_file. For the files of one product use somcp_get_product. It cannot add a file.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Part of the file name shown in the back office (Name), case-insensitive, read in the language of the answer.',
            ],
            'file_name' => [
                'type' => 'string',
                'description' => 'Part of the name the file was uploaded under (File), case-insensitive.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listAttachments($name = null, $file_name = null, $language = null): string
    {
        return $this->call('somcp_list_attachments', [
            'name' => $name,
            'file_name' => $file_name,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_attributes',
        title: 'List attributes',
        description: 'Lists the attribute groups of Catalog > Attributes & Features > Attributes (Size, Colour...) and, under each, its values, with identifier, name and position, the type of each group and the colour of each value of a colour group. Call it before creating or changing combinations and take id_attribute from here: never guess one. Two groups can hold a value of the same name: check which group, and ask when it is in more than one. Give id_attribute_group for one group. For the combinations of a product use somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute_group' => [
                'type' => 'integer',
                'description' => 'Identifier of one attribute group, to list that group only. Every group is listed otherwise.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listAttributes($id_attribute_group = null, $language = null): string
    {
        return $this->call('somcp_list_attributes', [
            'id_attribute_group' => $id_attribute_group,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_categories',
        title: 'List categories',
        description: 'Lists the categories of this shop, as Catalog > Categories: identifier and name only. Take the identifier of a category from here before any call that takes one: identifiers differ in each shop, never assume one. Two categories can share a name in different branches (Men > T-shirts, Women > T-shirts): ask the merchant, or read each with somcp_get_category, before writing. The root category is left out, Home is listed. For the products of a category use somcp_search_products with id_category.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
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
    public function listCategories($language = null): string
    {
        return $this->call('somcp_list_categories', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_currencies',
        title: 'List currencies',
        description: 'Lists the currencies of International > Localization > Currencies, by identifier as that list: id_currency, name, symbol, iso_code, exchange rate of the shop, Enabled, and the shop default. The iso_code is what the currency of every other tool takes, and only an enabled currency is accepted there; rates are against the default currency.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_currency' => [
                'type' => 'integer',
                'description' => 'Keep the currency with this identifier (ID), as the filter of the list: an identifier no currency of the shop has gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the currency name (Currency), case-insensitive, read in the language asked. Left out, every currency.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'The ISO code of one currency (ISO code), exact and case-insensitive, for example EUR.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled currencies only, false for disabled ones only. Left out, all of them.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the names and symbols; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCurrencies($id_currency = null, $name = null, $iso_code = null, $active = null, $language = null): string
    {
        return $this->call('somcp_list_currencies', [
            'id_currency' => $id_currency,
            'name' => $name,
            'iso_code' => $iso_code,
            'active' => $active,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_features',
        title: 'List features',
        description: 'Lists the features of Catalog > Attributes & Features > Features (Composition, Material...) and, under each, its predefined values, with identifier, name and position (0 for the first; values only from PrestaShop 9 on). Call it before creating or changing a product with features and take id_feature and id_feature_value from here: never guess one. Values typed on one product only are not listed. Give id_feature for one feature. For the features of a product use somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature' => [
                'type' => 'integer',
                'description' => 'Identifier of one feature, to list that feature only. Every feature is listed otherwise.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listFeatures($id_feature = null, $language = null): string
    {
        return $this->call('somcp_list_features', [
            'id_feature' => $id_feature,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_languages',
        title: 'List languages',
        description: 'Lists the languages of International > Localization > Languages, by identifier as that list: id_lang, name, iso_code, language code, locale, date formats, Enabled, the shop default and the flag, a download_ref for somcp_download_file. The iso_code is what the language and languages of every other tool take, and only an enabled language is accepted there; a tool reads in the default when language is left out.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_lang' => [
                'type' => 'integer',
                'description' => 'Keep the language with this identifier (ID), as the filter of the list: an identifier no language of the shop has gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the language name (Name), case-insensitive. Left out, every language.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'The ISO code of one language (ISO code), exact and case-insensitive, for example fr.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled languages only, false for disabled ones only. Left out, all of them.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listLanguages($id_lang = null, $name = null, $iso_code = null, $active = null): string
    {
        return $this->call('somcp_list_languages', [
            'id_lang' => $id_lang,
            'name' => $name,
            'iso_code' => $iso_code,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_manufacturer_addresses',
        title: 'List brand addresses',
        description: 'Lists the brand addresses of this shop, like the Brand addresses list of Catalog > Brands & Suppliers > Brands: identifier, brand, names, postal code, city and country. The filters follow the columns of that list. Take an address identifier from here rather than guess one, and read one address in full with somcp_get_manufacturer_address. For the brands themselves use somcp_list_manufacturers; customer and supplier addresses are not listed.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_manufacturer' => [
                'type' => 'integer',
                'description' => 'Identifier of one brand, from somcp_list_manufacturers, to list its addresses only. The addresses of every brand are listed otherwise.',
            ],
            'lastname' => [
                'type' => 'string',
                'description' => 'Part of the last name (Last name), case-insensitive.',
            ],
            'firstname' => [
                'type' => 'string',
                'description' => 'Part of the first name (First name), case-insensitive.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Part of the postal code (Zip/Postal code).',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'Part of the city (City), case-insensitive.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'ISO code of the country (Country), for example FR: the code the answer gives in country.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for country_name, which is translated; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listManufacturerAddresses($id_manufacturer = null, $lastname = null, $firstname = null, $postcode = null, $city = null, $country = null, $language = null): string
    {
        return $this->call('somcp_list_manufacturer_addresses', [
            'id_manufacturer' => $id_manufacturer,
            'lastname' => $lastname,
            'firstname' => $firstname,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_manufacturers',
        title: 'List brands',
        description: 'Lists the brands of this shop, as Catalog > Brands & Suppliers > Brands: identifier, name, Enabled, number of addresses and number of products, sorted by name, disabled ones included unless active is given. Take an id_manufacturer from here before any call that needs one: brand identifiers are specific to each shop, so never assume one. For everything else about one brand, its logo included, use somcp_get_manufacturer. It does not list the products of a brand.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled brands only, false for disabled ones only. Left out, all of them.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the brand name, case-insensitive.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listManufacturers($active = null, $name = null): string
    {
        return $this->call('somcp_list_manufacturers', [
            'active' => $active,
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_shops',
        title: 'List shops',
        description: 'Lists the shop groups and shops of Advanced Parameters > Multistore that the connected employee may manage: per group its name and the Share customers, Share available quantities and Share orders switches, per shop id_shop, name, active, root category, theme and the main storefront URL, the one this connection reaches marked current. multistore says whether Enable Multistore is on. The id_shop is what the tools taking a shop expect. Reads only.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, for the names of the root categories. Left out, the shop default.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listShops($language = null): string
    {
        return $this->call('somcp_list_shops', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_suppliers',
        title: 'List suppliers',
        description: 'Lists the suppliers of this shop, as Catalog > Brands & Suppliers > Suppliers: identifier, name, Enabled and number of products, sorted by name, disabled ones included unless active is given. Take an id_supplier from here before any call that needs one: supplier identifiers are specific to each shop, so never assume one. For everything else about one supplier, its logo included, use somcp_get_supplier. It does not list the products of a supplier.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled suppliers only, false for disabled ones only. Left out, all of them.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the supplier name, case-insensitive.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listSuppliers($active = null, $name = null): string
    {
        return $this->call('somcp_list_suppliers', [
            'active' => $active,
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_tax_rules',
        title: 'List tax rules',
        description: 'Lists the tax rules, in the order of International > Taxes > Tax Rules, with the rate each applies in the shop default country, the rate the product page shows; a customer delivered elsewhere may pay another one. Take id_tax_rules_group from here before creating or changing a product: never guess one, and 0 means no tax. When taxes_enabled is false the shop applies no tax at all. For the tax of one product use somcp_get_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'active' => [
                'type' => 'boolean',
                'description' => 'true (the default) for enabled rules only, false for disabled ones only, the Enabled filter of Tax Rules.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the rule name (Name), case-insensitive. Left out, every rule.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listTaxRules($active = null, $name = null): string
    {
        return $this->call('somcp_list_tax_rules', [
            'active' => $active,
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_taxes',
        title: 'List taxes',
        description: 'Lists the taxes of International > Taxes > Taxes, by identifier as that list: id_tax, name, rate and Enabled. Take id_tax from here before setting what a tax rule applies: never guess one. When taxes_enabled is false the shop charges no tax at all. A product takes a tax rule, never a tax: for those use somcp_list_tax_rules, and for what one rule applies per country somcp_get_tax_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax' => [
                'type' => 'integer',
                'description' => 'Keep the tax with this identifier (ID), as the filter of the list: an identifier no tax has gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the tax name (Name), case-insensitive, read in the language of the answer. Left out, every tax.',
            ],
            'rate' => [
                'type' => 'number',
                'description' => 'Keep the taxes whose Rate is exactly this number, for example 20 or 5.5, compared at the three decimals the shop stores.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled taxes only, false for disabled ones only. Left out, all of them.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listTaxes($id_tax = null, $name = null, $rate = null, $active = null, $language = null): string
    {
        return $this->call('somcp_list_taxes', [
            'id_tax' => $id_tax,
            'name' => $name,
            'rate' => $rate,
            'active' => $active,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_translations',
        title: 'List the translations of a language',
        description: 'Reads the translations of a language as the card Modify translations of International > Translations shows them. Without domain: the domains of that type of wordings with their counts, as the tree of the editor. With domain: its wordings, each with source, file_translation (the translation of the files), shop_translation (the shop\'s own, null when none) and shown (what the shop uses).',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'Required. Select your language: the ISO code of an installed language, as somcp_list_languages answers iso_code.',
            ],
            'type' => [
                'type' => 'string',
                'enum' => [
                    'back_office',
                    'front_office',
                    'module',
                    'email_subject',
                    'email_body',
                    'other',
                ],
                'description' => 'Required. Type of translation: back_office, front_office, module, other, or the e-mails by Select the type of email content: email_subject, email_body.',
            ],
            'theme' => [
                'type' => 'string',
                'description' => 'Select your theme, with type front_office only: the name of an installed theme (somcp_get_theme, name). Left out or classic: the core\'s front office wordings.',
            ],
            'module' => [
                'type' => 'string',
                'description' => 'Select your module, required with type module: the technical name of an installed module (somcp_list_modules, name).',
            ],
            'domain' => [
                'type' => 'string',
                'description' => 'A domain this tool answers without it, for example AdminGlobal. Left out: the domains are listed.',
            ],
            'search' => [
                'type' => 'string',
                'description' => 'Search translations: words that must all be found, without case, in the source, the translation of the files or the shop\'s.',
            ],
            'missing_only' => [
                'type' => 'boolean',
                'description' => 'Only the wordings with no translation at all. Default false.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'With domain: how many wordings, 20 by default, 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'With domain: how many wordings to skip, 0 by default.',
            ],
        ],
        'required' => [
            'language',
            'type',
        ],
        'additionalProperties' => false,
    ])]
    public function listTranslations($language = null, $type = null, $theme = null, $module = null, $domain = null, $search = null, $missing_only = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_translations', [
            'language' => $language,
            'type' => $type,
            'theme' => $theme,
            'module' => $module,
            'domain' => $domain,
            'search' => $search,
            'missing_only' => $missing_only,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_search_products',
        title: 'Search products',
        description: 'Finds products of this shop with the filters of the Catalog > Products list, all optional and combined, and returns a short line for each: reference, name, base price without and with tax, quantity, status, default category and cover image. A reference or an EAN13 also finds a product through its combinations and says which matched. Prices are before specific prices and combination impacts. To read one product use somcp_get_product; for stock levels across the catalogue, somcp_list_low_stock. id_category from somcp_list_categories: never guess one.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'Exact product identifier.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the product name, in the language of the call.',
            ],
            'reference' => [
                'type' => 'string',
                'description' => 'Part of the reference of the product or of one of its combinations.',
            ],
            'id_category' => [
                'type' => 'integer',
                'description' => 'Keep the products associated with this category, its default one or not. From somcp_list_categories, never guessed.',
            ],
            'price_tax_excl_min' => [
                'type' => 'number',
                'description' => 'Lowest base price without tax, included.',
            ],
            'price_tax_excl_max' => [
                'type' => 'number',
                'description' => 'Highest base price without tax, included.',
            ],
            'price_tax_incl_min' => [
                'type' => 'number',
                'description' => 'Lowest base price with tax, included.',
            ],
            'price_tax_incl_max' => [
                'type' => 'number',
                'description' => 'Highest base price with tax, included.',
            ],
            'quantity_min' => [
                'type' => 'integer',
                'description' => 'Lowest total quantity, combinations included, included.',
            ],
            'quantity_max' => [
                'type' => 'integer',
                'description' => 'Highest total quantity, combinations included, included.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for active products only, false for inactive ones only.',
            ],
            'ean13' => [
                'type' => 'string',
                'description' => 'Part of the EAN13 of the product or of one of its combinations.',
            ],
            'mpn' => [
                'type' => 'string',
                'description' => 'Part of the MPN of the product.',
            ],
            'upc' => [
                'type' => 'string',
                'description' => 'Part of the UPC barcode of the product.',
            ],
            'isbn' => [
                'type' => 'string',
                'description' => 'Part of the ISBN of the product.',
            ],
            'sort' => [
                'type' => 'string',
                'enum' => [
                    'date_add_desc',
                    'id_asc',
                    'id_desc',
                    'name_asc',
                    'name_desc',
                    'reference_asc',
                    'reference_desc',
                    'category_asc',
                    'category_desc',
                    'price_asc',
                    'price_desc',
                    'quantity_asc',
                    'quantity_desc',
                    'active_asc',
                    'active_desc',
                ],
                'description' => 'Order of the results: the columns of the back office product list (ID, Name, Reference, Category, Price (tax excl.), Quantity, Status), each way. Most recently created first by default.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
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
        'additionalProperties' => false,
    ])]
    public function searchProducts($id_product = null, $name = null, $reference = null, $id_category = null, $price_tax_excl_min = null, $price_tax_excl_max = null, $price_tax_incl_min = null, $price_tax_incl_max = null, $quantity_min = null, $quantity_max = null, $active = null, $ean13 = null, $mpn = null, $upc = null, $isbn = null, $sort = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_search_products', [
            'id_product' => $id_product,
            'name' => $name,
            'reference' => $reference,
            'id_category' => $id_category,
            'price_tax_excl_min' => $price_tax_excl_min,
            'price_tax_excl_max' => $price_tax_excl_max,
            'price_tax_incl_min' => $price_tax_incl_min,
            'price_tax_incl_max' => $price_tax_incl_max,
            'quantity_min' => $quantity_min,
            'quantity_max' => $quantity_max,
            'active' => $active,
            'ean13' => $ean13,
            'mpn' => $mpn,
            'upc' => $upc,
            'isbn' => $isbn,
            'sort' => $sort,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_category_active',
        title: 'Show or hide a category',
        description: 'Shows or hides one category on the storefront, like the Displayed toggle of Catalog > Categories, and changes nothing else. Its products stay online, reachable through search and their other categories: tell the merchant. Reversible, not a deletion. The root category and Home cannot be hidden. On multistore, Displayed is shared by every shop of the category. id_category from somcp_list_categories: never guess one. To change anything else use somcp_update_category. One category per call. Not to be retried: if the answer is lost, read somcp_get_category first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_category' => [
                'type' => 'integer',
                'description' => 'Identifier of the category, taken from somcp_list_categories.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to show the category on the storefront, false to hide it.',
            ],
        ],
        'required' => [
            'id_category',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setCategoryActive($id_category = null, $active = null): string
    {
        return $this->call('somcp_set_category_active', [
            'id_category' => $id_category,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_manufacturer_active',
        title: 'Enable or disable a brand',
        description: 'Enables or disables one brand, like the Enabled toggle of Catalog > Brands & Suppliers > Brands, and changes nothing else. Disabling hides its storefront page; its products stay on sale and keep their brand, so tell the merchant. It is not a deletion. id_manufacturer comes from somcp_list_manufacturers: never guess one. On multistore, Enabled is shared by every shop of the brand. To change anything else use somcp_update_manufacturer. One brand per call. Not to be retried: if the answer is lost, read somcp_get_manufacturer before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_manufacturer' => [
                'type' => 'integer',
                'description' => 'Identifier of the brand, taken from somcp_list_manufacturers.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to enable the brand, false to disable it.',
            ],
        ],
        'required' => [
            'id_manufacturer',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setManufacturerActive($id_manufacturer = null, $active = null): string
    {
        return $this->call('somcp_set_manufacturer_active', [
            'id_manufacturer' => $id_manufacturer,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_product_active',
        title: 'Switch a product on or off',
        description: 'Switches one product on or off on the storefront, like the Status toggle of Catalog > Products, and changes nothing else. Off hides it from customers and can be undone: not a deletion. Already in that state: nothing written, changed false. A product without a name in the default language cannot be switched on. id_product from somcp_search_products: never guess one. For other changes use somcp_update_product, to delete somcp_delete_product. One product per call. Not to be retried: if the answer is lost, read somcp_get_product first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'Identifier of the product, taken from somcp_search_products.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to put the product online, false to take it offline.',
            ],
        ],
        'required' => [
            'id_product',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setProductActive($id_product = null, $active = null): string
    {
        return $this->call('somcp_set_product_active', [
            'id_product' => $id_product,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_supplier_active',
        title: 'Enable or disable a supplier',
        description: 'Enables or disables one supplier, like the Enabled toggle of Catalog > Brands & Suppliers > Suppliers, and changes nothing else. Disabling hides its storefront page; it stays on its products with their supplier references and purchase prices, so tell the merchant. It is not a deletion. id_supplier comes from somcp_list_suppliers: never guess one. On multistore, Enabled is shared by every shop of the supplier. To change anything else use somcp_update_supplier. One supplier per call. Not to be retried: if the answer is lost, read somcp_get_supplier before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_supplier' => [
                'type' => 'integer',
                'description' => 'Identifier of the supplier, taken from somcp_list_suppliers.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to enable the supplier, false to disable it.',
            ],
        ],
        'required' => [
            'id_supplier',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setSupplierActive($id_supplier = null, $active = null): string
    {
        return $this->call('somcp_set_supplier_active', [
            'id_supplier' => $id_supplier,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_attribute_group',
        title: 'Change an attribute group',
        description: 'Changes one attribute group, as the attribute form of Catalog > Attributes & Features > Attributes, under the names and rules of somcp_create_attribute_group. id_attribute_group comes from somcp_list_attributes: never guess one; read it first with somcp_get_attribute_group. Only what is given changes. A new public name or type shows on every product page with the group: tell the merchant, show what will change and call once they agree. For a value use somcp_update_attribute_value. One group per call. Not to be retried: if the answer is lost, read somcp_get_attribute_group before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute_group' => [
                'type' => 'integer',
                'description' => 'The attribute group to change, from somcp_list_attributes.',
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
                'description' => 'Merchant. The name the back office lists the group under, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'public_name' => [
                'type' => 'object',
                'description' => 'Merchant. The name customers see on the product page, 64 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'group_type' => [
                'type' => 'string',
                'enum' => [
                    'select',
                    'radio',
                    'color',
                ],
                'description' => 'Merchant. How the product page offers the values: a list, radio buttons or swatches. Away from color, their colours and textures are kept, not shown. Left out: unchanged.',
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens ("size"); empty: the name. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'indexable' => [
                'type' => [
                    'boolean',
                    'null',
                ],
                'description' => 'Merchant. Faceted search: whether filtered pages on this group are open to search engines. Left out: unchanged.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Merchant. The place among the attribute groups, from 0 as somcp_get_attribute_group gives it (the back office list shows it plus 1); the others shift. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_attribute_group',
        ],
        'additionalProperties' => false,
    ])]
    public function updateAttributeGroup($id_attribute_group = null, $languages = null, $name = null, $public_name = null, $group_type = null, $url_name = null, $meta_title = null, $indexable = null, $position = null): string
    {
        return $this->call('somcp_update_attribute_group', [
            'id_attribute_group' => $id_attribute_group,
            'languages' => $languages,
            'name' => $name,
            'public_name' => $public_name,
            'group_type' => $group_type,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
            'indexable' => $indexable,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_attribute_value',
        title: 'Change an attribute value',
        description: 'Changes one attribute value, as the value form of Catalog > Attributes & Features > Attributes, under the names and rules of somcp_create_attribute_value. id_attribute comes from somcp_list_attributes: never guess one; read it first with somcp_get_attribute_value. Only what is given changes. A new name or colour shows on every combination using it: tell the merchant, show what will change and call once they agree. Moving it to another group is refused while a combination uses it. One value per call. Not to be retried: if the answer is lost, read somcp_get_attribute_value before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_attribute' => [
                'type' => 'integer',
                'description' => 'The attribute value to change, from somcp_list_attributes.',
            ],
            'id_attribute_group' => [
                'type' => 'integer',
                'description' => 'Merchant. Moves the value to this attribute group, from somcp_list_attributes; it is placed last there, or at position when given. Refused while a combination uses the value. Left out: unchanged.',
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
                'description' => 'Merchant. The value on the product page, changed on every combination using it. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens ("blue"); empty: the name. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'color' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. Groups of type color only: the colour of the swatch, as a hex code such as #E84C3D. Left out: unchanged.',
            ],
            'texture' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Merchant. Color groups only: replaces the swatch image. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the texture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the texture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the texture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'remove_texture' => [
                'type' => 'boolean',
                'description' => 'Merchant. Groups of type color only: true removes the texture, so the colour shows again. Not with texture in the same call.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Merchant. The place in its group, or in id_attribute_group, from 0 as somcp_get_attribute_value gives it; the others shift. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_attribute',
        ],
        'additionalProperties' => false,
    ])]
    public function updateAttributeValue($id_attribute = null, $id_attribute_group = null, $languages = null, $name = null, $url_name = null, $meta_title = null, $color = null, $texture = null, $remove_texture = null, $position = null): string
    {
        return $this->call('somcp_update_attribute_value', [
            'id_attribute' => $id_attribute,
            'id_attribute_group' => $id_attribute_group,
            'languages' => $languages,
            'name' => $name,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
            'color' => $color,
            'texture' => $texture,
            'remove_texture' => $remove_texture,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_category',
        title: 'Change a category',
        description: 'Changes one category, as Catalog > Categories > Edit, under the names and rules of somcp_create_category; what somcp_get_category returns can be given back. id_category from somcp_list_categories: never guess one. Only what is given changes, a text in the languages given. The root category cannot be changed, Home cannot be moved. An image that cannot be fetched is reported in images. To show or hide one only, use somcp_set_category_active. Show the merchant the change and call once they agree. One category per call. Not to be retried: if the answer is lost, read somcp_get_category first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_category' => [
                'type' => 'integer',
                'description' => 'The category to change, from somcp_list_categories.',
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
                'description' => 'Merchant. 128 characters at most, never empty, without < > { } (nor ; = # before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'id_parent' => [
                'type' => 'integer',
                'description' => 'Merchant, from the shop: moves the category under this one, from somcp_list_categories; never the root category, the category itself or one of its subcategories. Refused on Home. Left out: unchanged.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Displayed on the storefront. Left out: unchanged.',
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Assistant. Shown at the top of the category page, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'additional_description' => [
                'type' => 'object',
                'description' => 'Assistant. Additional information shown below the products, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'groups' => [
                'type' => 'array',
                'description' => 'Merchant, from the shop: the customer groups that can see the category, their id_group from somcp_list_customer_groups. Given, it replaces the current set entirely. Left out: unchanged.',
                'items' => [
                    'anyOf' => [
                        [
                            'type' => 'integer',
                        ],
                        [
                            'type' => 'object',
                            'properties' => [
                                'id_group' => [
                                    'type' => 'integer',
                                ],
                                'name' => [
                                    'type' => 'string',
                                    'description' => 'Ignored: the group is taken by its id_group.',
                                ],
                            ],
                            'required' => [
                                'id_group',
                            ],
                        ],
                    ],
                ],
            ],
            'link_rewrite' => [
                'type' => 'object',
                'description' => 'Assistant. The friendly URL, 128 characters at most, keyed by ISO code; never made again from a new name. On a displayed category the old address stops working: tell the merchant first.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant. PrestaShop 8 only, refused on 9. 5 keywords at most, comma separated, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'redirect_type' => [
                'type' => 'string',
                'description' => 'Assistant. PrestaShop 9 only: what the category page does while it is not displayed - 301 or 302 (redirect), 404 or 410. Left out: unchanged.',
            ],
            'id_type_redirected' => [
                'type' => 'integer',
                'description' => 'Assistant. PrestaShop 9 only: the category a 301 or 302 redirects to, from somcp_list_categories; 0 for the closest parent. Left out: unchanged.',
            ],
            'cover_image' => [
                'type' => 'object',
                'description' => 'Merchant. A new cover image, which replaces the current one. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the cover image. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the cover image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the cover image: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'thumbnail_image' => [
                'type' => 'object',
                'description' => 'Merchant. A new Category thumbnail, which replaces the current one. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the category thumbnail. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the category thumbnail on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the category thumbnail: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'menu_thumbnails' => [
                'type' => 'array',
                'description' => 'Merchant. PrestaShop 8 only, refused on 9: up to 3 images replacing the current menu thumbnails, each by url or upload_ref like the cover. As somcp_get_category returns them: no change.',
                'items' => [
                    'type' => 'object',
                    'description' => 'Merchant. One menu thumbnail. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                    'properties' => [
                        'url' => [
                            'type' => 'string',
                            'description' => 'Public https address of a menu thumbnail. Give url or upload_ref, not both.',
                        ],
                        'upload_ref' => [
                            'type' => 'string',
                            'description' => 'Reference of a menu thumbnail on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                        ],
                        'download_ref' => [
                            'type' => 'string',
                            'description' => 'The download_ref the matching get gave for a menu thumbnail: given back alone, it keeps the file as it is.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Merchant. Place among the categories of its parent, from 0 as in somcp_get_category (the list shows it plus 1); others shift. With id_parent, under the new one. Refused on Home. Left out: unchanged.',
            ],
            'remove_cover_image' => [
                'type' => 'boolean',
                'description' => 'Merchant. true removes the cover image. Not with cover_image, which already replaces it.',
            ],
            'remove_thumbnail_image' => [
                'type' => 'boolean',
                'description' => 'Merchant. PrestaShop 9 only, refused on 8, which has no Delete button for it: true removes the category thumbnail. Not with thumbnail_image, which already replaces it.',
            ],
            'remove_menu_thumbnails' => [
                'type' => 'boolean',
                'description' => 'Merchant. PrestaShop 8 only: true removes every menu thumbnail. Not with menu_thumbnails, which already replaces them.',
            ],
        ],
        'required' => [
            'id_category',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCategory($id_category = null, $languages = null, $name = null, $id_parent = null, $active = null, $description = null, $additional_description = null, $groups = null, $link_rewrite = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $redirect_type = null, $id_type_redirected = null, $cover_image = null, $thumbnail_image = null, $menu_thumbnails = null, $position = null, $remove_cover_image = null, $remove_thumbnail_image = null, $remove_menu_thumbnails = null): string
    {
        return $this->call('somcp_update_category', [
            'id_category' => $id_category,
            'languages' => $languages,
            'name' => $name,
            'id_parent' => $id_parent,
            'active' => $active,
            'description' => $description,
            'additional_description' => $additional_description,
            'groups' => $groups,
            'link_rewrite' => $link_rewrite,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'redirect_type' => $redirect_type,
            'id_type_redirected' => $id_type_redirected,
            'cover_image' => $cover_image,
            'thumbnail_image' => $thumbnail_image,
            'menu_thumbnails' => $menu_thumbnails,
            'position' => $position,
            'remove_cover_image' => $remove_cover_image,
            'remove_thumbnail_image' => $remove_thumbnail_image,
            'remove_menu_thumbnails' => $remove_menu_thumbnails,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_country_rule',
        title: 'Change a country of a tax rule',
        description: 'Changes one row of a tax rule of International > Taxes > Tax Rules in place, as the row Edit of its edit page: Country, State, Zip/Postal code range, Behavior, Tax, Description. id_tax_rule comes from somcp_get_tax_rule; only what is given changes. A rule used by orders already placed gets a new id_tax_rules_group, given in the answer. To add a state or a country use somcp_add_country_rule, to delete a row somcp_delete_country_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax_rule' => [
                'type' => 'integer',
                'description' => 'The row to change, the id_tax_rule of a country_rules entry of somcp_get_tax_rule.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the Country, for example US. Left out: unchanged.',
            ],
            'state' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. ISO code of one of the country\'s states, as somcp_get_tax_rule gives it; null for the whole country (All). Left out: unchanged.',
            ],
            'zipcode_from' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. First bound of the Zip/Postal code range, in the format of the country; null removes the range. Left out: unchanged.',
            ],
            'zipcode_to' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Merchant. Second bound of the range; the two are put in order. Left out: unchanged.',
            ],
            'behavior' => [
                'type' => 'string',
                'enum' => [
                    'this_tax_only',
                    'combine',
                    'one_after_another',
                ],
                'description' => 'Merchant. Behavior: this_tax_only, combine or one_after_another, as somcp_get_tax_rule gives it. Left out: unchanged.',
            ],
            'id_tax' => [
                'type' => 'integer',
                'description' => 'Merchant. The Tax, from somcp_list_taxes; 0 is No Tax. Left out: unchanged.',
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Merchant. Description of the row, 100 characters at most. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_tax_rule',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCountryRule($id_tax_rule = null, $country = null, $state = null, $zipcode_from = null, $zipcode_to = null, $behavior = null, $id_tax = null, $description = null): string
    {
        return $this->call('somcp_update_country_rule', [
            'id_tax_rule' => $id_tax_rule,
            'country' => $country,
            'state' => $state,
            'zipcode_from' => $zipcode_from,
            'zipcode_to' => $zipcode_to,
            'behavior' => $behavior,
            'id_tax' => $id_tax,
            'description' => $description,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_currency',
        title: 'Change a currency',
        description: 'Changes one currency of International > Localization > Currencies, as its Edit page: Exchange rate, Decimals, Status, Currency name, Symbol, the symbol position (format) or Restore default settings. Take id_currency from somcp_list_currencies; a row of somcp_get_currency can be given back whole, only what differs is written. The default currency keeps rate 1 and stays enabled. To delete one, somcp_delete_currency; the currency of a country, somcp_update_country.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_currency' => [
                'type' => 'integer',
                'description' => 'Required. The currency to change (ID), from somcp_list_currencies.',
            ],
            'conversion_rate' => [
                'type' => 'number',
                'description' => 'Merchant. Exchange rate of this shop: the value of 1 unit of the default currency in this one, above 0, 6 decimals kept. Left out, kept.',
            ],
            'precision' => [
                'type' => 'integer',
                'description' => 'Merchant. Decimals: the number of decimals prices show, 0 or more. Left out, kept.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Status: true offers the currency, false stops offering it. Left out, kept.',
            ],
            'name' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Merchant. Currency name, an object keyed by ISO code of language (a text alone on a shop with one language). A language left out keeps its name; "" takes the CLDR name back.',
            ],
            'symbol' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Merchant. Symbol, keyed as name. "" takes the CLDR symbol back.',
            ],
            'format' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Merchant. Customize symbol and format: leftWithSpace, leftWithoutSpace, rightWithSpace or rightWithoutSpace, or default for the CLDR format; one word for every language, or keyed as name.',
            ],
            'restore_defaults' => [
                'type' => 'boolean',
                'description' => 'Merchant. Restore default settings: true puts back the CLDR names, symbols and format in every language. Alone, without name, symbol or format.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'The ISO codes of the languages name, symbol and format change; every active language when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
            'default' => [
                'type' => 'boolean',
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
            'numeric_iso_code' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
            'alternative' => [
                'type' => 'boolean',
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
            'pattern' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
            'modified' => [
                'type' => 'boolean',
                'description' => 'Worked out by the shop: taken only as somcp_get_currency gives it, so a row of that read can be given back whole.',
            ],
        ],
        'required' => [
            'id_currency',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCurrency($id_currency = null, $conversion_rate = null, $precision = null, $active = null, $name = null, $symbol = null, $format = null, $restore_defaults = null, $languages = null, $language = null, $iso_code = null, $default = null, $numeric_iso_code = null, $alternative = null, $pattern = null, $modified = null): string
    {
        return $this->call('somcp_update_currency', [
            'id_currency' => $id_currency,
            'conversion_rate' => $conversion_rate,
            'precision' => $precision,
            'active' => $active,
            'name' => $name,
            'symbol' => $symbol,
            'format' => $format,
            'restore_defaults' => $restore_defaults,
            'languages' => $languages,
            'language' => $language,
            'iso_code' => $iso_code,
            'default' => $default,
            'numeric_iso_code' => $numeric_iso_code,
            'alternative' => $alternative,
            'pattern' => $pattern,
            'modified' => $modified,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_exchange_rates',
        title: 'Update the exchange rates',
        description: 'Updates the exchange rates of every currency of the shop from PrestaShop\'s exchange rate server, as the Update button of Update exchange rates in International > Localization > Currencies. Takes no argument; waits up to 20 seconds for PrestaShop\'s server. Answers the rates that moved, old and new. Do not retry a success: read the rates with somcp_list_currencies. To set one rate by hand, somcp_update_currency.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function updateExchangeRates(): string
    {
        return $this->call('somcp_update_exchange_rates', []);
    }

    #[PsMcpTool(
        name: 'somcp_update_feature',
        title: 'Change a feature',
        description: 'Changes one feature, as the feature form of Catalog > Attributes & Features > Features, under the names and rules of somcp_create_feature, plus position. id_feature comes from somcp_list_features: never guess one; read it first with somcp_get_feature. Only what is given changes, a text only in the languages filled. A new name shows on every product carrying it: tell the merchant, show what will change and call once they agree. For a value use somcp_update_feature_value. One feature per call. Not to be retried: if the answer is lost, read somcp_get_feature before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature' => [
                'type' => 'integer',
                'description' => 'The feature to change, from somcp_list_features.',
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
                'description' => 'Merchant. The name on product pages, 128 characters at most; renamed on every product using it. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens; empty: the name. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'indexable' => [
                'type' => [
                    'boolean',
                    'null',
                ],
                'description' => 'Merchant. Faceted search: whether filtered pages on this feature are open to search engines. Left out: unchanged.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Merchant. The place among the features, from 0 as somcp_get_feature gives it (the back office list shows it plus 1); the others shift. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_feature',
        ],
        'additionalProperties' => false,
    ])]
    public function updateFeature($id_feature = null, $languages = null, $name = null, $url_name = null, $meta_title = null, $indexable = null, $position = null): string
    {
        return $this->call('somcp_update_feature', [
            'id_feature' => $id_feature,
            'languages' => $languages,
            'name' => $name,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
            'indexable' => $indexable,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_feature_value',
        title: 'Change a feature value',
        description: 'Changes one predefined value, as the value form of Catalog > Attributes & Features > Features, under the names and rules of somcp_create_feature_value. id_feature_value comes from somcp_list_features: never guess one; read it first with somcp_get_feature_value. Only what is given changes. A new text shows on every product carrying it: tell the merchant, show what will change and call once they agree. For a value typed on one product use somcp_update_product. One value per call. Not to be retried: if the answer is lost, read somcp_get_feature_value before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_feature_value' => [
                'type' => 'integer',
                'description' => 'The value to change, from somcp_list_features.',
            ],
            'id_feature' => [
                'type' => 'integer',
                'description' => 'Merchant. Moves the value to this feature, from somcp_list_features. Refused while a product carries the value. Left out: unchanged.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'value' => [
                'type' => 'object',
                'description' => 'Merchant. The value on product pages, 255 characters at most; changed on every product using it. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'url_name' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the URL word of filters, a-z, 0-9, hyphens; empty: the value. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'null',
                ],
                'description' => 'Assistant. Faceted search: the title tag of filtered pages, 128 characters at most. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
        ],
        'required' => [
            'id_feature_value',
        ],
        'additionalProperties' => false,
    ])]
    public function updateFeatureValue($id_feature_value = null, $id_feature = null, $languages = null, $value = null, $url_name = null, $meta_title = null): string
    {
        return $this->call('somcp_update_feature_value', [
            'id_feature_value' => $id_feature_value,
            'id_feature' => $id_feature,
            'languages' => $languages,
            'value' => $value,
            'url_name' => $url_name,
            'meta_title' => $meta_title,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_general_settings',
        title: 'Change the general settings',
        description: 'Changes the price rounding and storefront pages of Shop Parameters > General, as its Save: round_mode, round_type, display_suppliers, display_brands, display_best_sellers. Only the fields given change; the answer of somcp_get_general_settings can be given back. New carts and orders use a new rounding, orders already made keep their totals. For the tax options use somcp_update_tax_options, for the language, country, currency and units somcp_update_localization_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'round_mode' => [
                'type' => 'string',
                'enum' => [
                    'half_up',
                    'half_down',
                    'half_even',
                    'half_odd',
                    'up',
                    'down',
                ],
                'description' => 'Round mode: half_up (recommended) rounds away from zero when half way, half_down towards zero, half_even and half_odd to the next even or odd value, up and down to the nearest value above or below.',
            ],
            'round_type' => [
                'type' => 'string',
                'enum' => [
                    'item',
                    'line',
                    'total',
                ],
                'description' => 'Round type: round on each item, each line or the total.',
            ],
            'display_suppliers' => [
                'type' => 'boolean',
                'description' => 'Display suppliers: the suppliers page of the storefront, even when its module is disabled.',
            ],
            'display_brands' => [
                'type' => 'boolean',
                'description' => 'Display brands: the brands page of the storefront, even when its module is disabled.',
            ],
            'display_best_sellers' => [
                'type' => 'boolean',
                'description' => 'Display best sellers: the best sellers page of the storefront, even when its module is disabled.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateGeneralSettings($round_mode = null, $round_type = null, $display_suppliers = null, $display_brands = null, $display_best_sellers = null): string
    {
        return $this->call('somcp_update_general_settings', [
            'round_mode' => $round_mode,
            'round_type' => $round_type,
            'display_suppliers' => $display_suppliers,
            'display_brands' => $display_brands,
            'display_best_sellers' => $display_best_sellers,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_language',
        title: 'Change a language',
        description: 'Changes one language of International > Localization > Languages, as its Edit page: Name, ISO code, Language code, Date format, Date format (full), RTL language, Status, Flag and "No-picture" image. Take id_lang from somcp_list_languages; a row of that list can be given back whole, only what differs is written. The default language stays enabled. Not for the texts of a product or a page in that language: the update tool of that object. To delete one, somcp_delete_language.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_lang' => [
                'type' => 'integer',
                'description' => 'Required. The language to change (ID), from somcp_list_languages.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. Name, 32 characters at most, without < > = { }. Left out, kept.',
            ],
            'language_code' => [
                'type' => 'string',
                'description' => 'Merchant. Language code: the IETF language tag, for example en-us or pt-br, stored lower case. Left out, kept.',
            ],
            'date_format' => [
                'type' => 'string',
                'description' => 'Merchant. Date format: the short PHP date format, for example Y-m-d, 32 characters at most. Left out, kept.',
            ],
            'date_format_full' => [
                'type' => 'string',
                'description' => 'Merchant. Date format (full): the PHP date and time format, for example Y-m-d H:i:s. Left out, kept.',
            ],
            'is_rtl' => [
                'type' => 'boolean',
                'description' => 'Merchant. RTL language: true for a language written right to left. Left out, kept.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Status: false stops offering the language; the employees who use it move to the default language. Left out, kept.',
            ],
            'flag' => [
                'type' => 'object',
                'description' => 'Merchant. Flag: a new picture, which replaces the current one. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the flag. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the flag on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the flag: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'no_picture' => [
                'type' => 'object',
                'description' => 'Merchant. Shown in this language where a product has no picture. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the image. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the image: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'iso_code' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code: two letters, for example fr, stored lower case; the translation files and e-mail templates of the language move with it. Left out, kept.',
            ],
            'locale' => [
                'type' => 'string',
                'description' => 'Worked out by the shop: taken only as somcp_list_languages gives it, so a row of that list can be given back whole.',
            ],
            'default' => [
                'type' => 'boolean',
                'description' => 'Worked out by the shop: taken only as somcp_list_languages gives it, so a row of that list can be given back whole.',
            ],
        ],
        'required' => [
            'id_lang',
        ],
        'additionalProperties' => false,
    ])]
    public function updateLanguage($id_lang = null, $name = null, $language_code = null, $date_format = null, $date_format_full = null, $is_rtl = null, $active = null, $flag = null, $no_picture = null, $iso_code = null, $locale = null, $default = null): string
    {
        return $this->call('somcp_update_language', [
            'id_lang' => $id_lang,
            'name' => $name,
            'language_code' => $language_code,
            'date_format' => $date_format,
            'date_format_full' => $date_format_full,
            'is_rtl' => $is_rtl,
            'active' => $active,
            'flag' => $flag,
            'no_picture' => $no_picture,
            'iso_code' => $iso_code,
            'locale' => $locale,
            'default' => $default,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_localization_settings',
        title: 'Change the localization settings',
        description: 'Changes International > Localization > Localization, as its Save buttons: the default language and country, browser detection, the time zone, the weight, distance, volume and dimension units and the server identifiers. Only the fields given change; the answer of somcp_get_localization_settings can be given back. Units are labels: values already typed are not converted. A new default currency resets every exchange rate from PrestaShop\'s server (up to 20 seconds) and converts no price. To enable a language or a country, somcp_update_language or somcp_update_country.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'default_id_lang' => [
                'type' => 'integer',
                'description' => 'Default language: an enabled language (ID), from somcp_list_languages.',
            ],
            'detect_language_from_browser' => [
                'type' => 'boolean',
                'description' => 'Set language from browser.',
            ],
            'default_id_country' => [
                'type' => 'integer',
                'description' => 'Default country (ID), from somcp_list_countries.',
            ],
            'detect_country_from_browser' => [
                'type' => 'boolean',
                'description' => 'Set default country from browser language.',
            ],
            'default_id_currency' => [
                'type' => 'integer',
                'description' => 'Default currency: an enabled currency (ID), from somcp_list_currencies.',
            ],
            'timezone' => [
                'type' => 'string',
                'description' => 'Time zone, a name of the list, for example Europe/Paris.',
            ],
            'weight_unit' => [
                'type' => 'string',
                'description' => 'Weight unit, for example kg.',
            ],
            'distance_unit' => [
                'type' => 'string',
                'description' => 'Distance unit, for example km.',
            ],
            'volume_unit' => [
                'type' => 'string',
                'description' => 'Volume unit, for example L.',
            ],
            'dimension_unit' => [
                'type' => 'string',
                'description' => 'Dimension unit, for example cm.',
            ],
            'language_identifier' => [
                'type' => 'string',
                'description' => 'Language identifier of the server, ISO 639-1, for example en.',
            ],
            'country_identifier' => [
                'type' => 'string',
                'description' => 'Country identifier of the server, ISO 3166-1 alpha-2, for example us.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateLocalizationSettings($default_id_lang = null, $detect_language_from_browser = null, $default_id_country = null, $detect_country_from_browser = null, $default_id_currency = null, $timezone = null, $weight_unit = null, $distance_unit = null, $volume_unit = null, $dimension_unit = null, $language_identifier = null, $country_identifier = null): string
    {
        return $this->call('somcp_update_localization_settings', [
            'default_id_lang' => $default_id_lang,
            'detect_language_from_browser' => $detect_language_from_browser,
            'default_id_country' => $default_id_country,
            'detect_country_from_browser' => $detect_country_from_browser,
            'default_id_currency' => $default_id_currency,
            'timezone' => $timezone,
            'weight_unit' => $weight_unit,
            'distance_unit' => $distance_unit,
            'volume_unit' => $volume_unit,
            'dimension_unit' => $dimension_unit,
            'language_identifier' => $language_identifier,
            'country_identifier' => $country_identifier,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_maintenance_settings',
        title: 'Change the maintenance settings',
        description: 'Opens or closes the storefront and changes the Custom maintenance text of Shop Parameters > General > Maintenance: store_enabled, open_for_logged_in_employees (PrestaShop 9 only) and maintenance_text per language. Only the fields given change; the answer of somcp_get_maintenance_settings can be given back. Close or open the storefront only when the merchant asks. Maintenance IP is never written. For the rounding and storefront pages use somcp_update_general_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'store_enabled' => [
                'type' => 'boolean',
                'description' => 'Enable store: false closes the storefront, visitors see the maintenance text.',
            ],
            'open_for_logged_in_employees' => [
                'type' => [
                    'boolean',
                    'null',
                ],
                'description' => 'Enable store for logged-in employees: a closed shop stays visible to the employees logged in to the back office. PrestaShop 9 only; null or left out on 8.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes among the shop\'s active languages whose maintenance text is given, for example ["fr"]; every active language when left out. A language left out keeps its text.',
            ],
            'maintenance_text' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Custom maintenance text, HTML, keyed by ISO code, for example {"en": "Back soon"}; one text alone when one language is given. Never empty, 21844 characters at most.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateMaintenanceSettings($store_enabled = null, $open_for_logged_in_employees = null, $languages = null, $maintenance_text = null): string
    {
        return $this->call('somcp_update_maintenance_settings', [
            'store_enabled' => $store_enabled,
            'open_for_logged_in_employees' => $open_for_logged_in_employees,
            'languages' => $languages,
            'maintenance_text' => $maintenance_text,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_manufacturer',
        title: 'Change a brand',
        description: 'Changes one brand, as the brand form of Catalog > Brands & Suppliers > Brands, under the names and rules of somcp_create_manufacturer. id_manufacturer comes from somcp_list_manufacturers: never guess one; read it first with somcp_get_manufacturer. Only what is given changes, a text only in the languages filled. Show the merchant the change and call once they agree. The answer gives the old and new value of each field changed. To enable or disable only: somcp_set_manufacturer_active. One brand per call. Not to be retried: if the answer is lost, read somcp_get_manufacturer before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_manufacturer' => [
                'type' => 'integer',
                'description' => 'The brand to change, from somcp_list_manufacturers.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. One text for every language: a brand name is not translated. 64 characters at most, never empty, without < > { } (nor ; = # before PrestaShop 9.1). Left out: unchanged.',
            ],
            'short_description' => [
                'type' => 'object',
                'description' => 'Assistant. Shown at the top of the brand page, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Assistant. The full presentation of the brand, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant. PrestaShop 8, refused on 9. Up to 5 keywords, comma separated, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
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
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enabled on the storefront. Left out: unchanged.',
            ],
            'remove_logo' => [
                'type' => 'boolean',
                'description' => 'Merchant. true removes the logo. Not with logo, which already replaces it.',
            ],
        ],
        'required' => [
            'id_manufacturer',
        ],
        'additionalProperties' => false,
    ])]
    public function updateManufacturer($id_manufacturer = null, $languages = null, $name = null, $short_description = null, $description = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $logo = null, $active = null, $remove_logo = null): string
    {
        return $this->call('somcp_update_manufacturer', [
            'id_manufacturer' => $id_manufacturer,
            'languages' => $languages,
            'name' => $name,
            'short_description' => $short_description,
            'description' => $description,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'logo' => $logo,
            'active' => $active,
            'remove_logo' => $remove_logo,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_manufacturer_address',
        title: 'Change a brand address',
        description: 'Changes one brand address, as the brand address form of Catalog > Brands & Suppliers > Brands, under the names and rules of somcp_create_manufacturer_address. id_address comes from somcp_list_manufacturer_addresses: never guess one; read it first with somcp_get_manufacturer_address. Only what is given changes. Customer and supplier addresses are refused. Show the merchant the change and call once they agree. The answer gives the old and new value of each field changed. One address per call. Not to be retried: if the answer is lost, read somcp_get_manufacturer_address before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_address' => [
                'type' => 'integer',
                'description' => 'The brand address to change, from somcp_list_manufacturer_addresses.',
            ],
            'id_manufacturer' => [
                'type' => 'integer',
                'description' => 'Merchant. Identifier of the brand the address moves to, from somcp_list_manufacturers. Left out: unchanged.',
            ],
            'lastname' => [
                'type' => 'string',
                'description' => 'Merchant. Last name of the contact: required, 255 characters at most, without digits nor ! < > , ; ? = + ( ) / @ # " ° * { } _ $ % :. Left out: unchanged.',
            ],
            'firstname' => [
                'type' => 'string',
                'description' => 'Merchant. First name of the contact: required, 255 characters at most, without digits nor ! < > , ; ? = + ( ) / @ # " ° * { } _ $ % :. Left out: unchanged.',
            ],
            'address1' => [
                'type' => 'string',
                'description' => 'Merchant. Street and number, 128 characters at most. Left out: unchanged.',
            ],
            'address2' => [
                'type' => 'string',
                'description' => 'Merchant. Address line 2, 128 characters at most. Left out: unchanged.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Merchant. Postal code, 12 characters at most, in the format of the country when it has one. Left out: unchanged.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'Merchant. 64 characters at most. Left out: unchanged.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the country, for example FR, among the countries of this shop. A new country takes the state given with it, none otherwise. Left out: unchanged.',
            ],
            'state' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the state, for example CA: required when the country has states, refused when it has none. Left out: unchanged.',
            ],
            'dni' => [
                'type' => 'string',
                'description' => 'Merchant. National identification number, 16 characters at most: required when the country asks for one. Left out: unchanged.',
            ],
            'phone' => [
                'type' => 'string',
                'description' => 'Merchant. Phone number: digits, spaces and + - . ( ) / only, 32 characters at most. Left out: unchanged.',
            ],
            'phone_mobile' => [
                'type' => 'string',
                'description' => 'Merchant. Mobile phone number, same rules as phone. Left out: unchanged.',
            ],
            'other' => [
                'type' => 'string',
                'description' => 'Merchant. Other information, 300 characters at most, without < > { }. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_address',
        ],
        'additionalProperties' => false,
    ])]
    public function updateManufacturerAddress($id_address = null, $id_manufacturer = null, $lastname = null, $firstname = null, $address1 = null, $address2 = null, $postcode = null, $city = null, $country = null, $state = null, $dni = null, $phone = null, $phone_mobile = null, $other = null): string
    {
        return $this->call('somcp_update_manufacturer_address', [
            'id_address' => $id_address,
            'id_manufacturer' => $id_manufacturer,
            'lastname' => $lastname,
            'firstname' => $firstname,
            'address1' => $address1,
            'address2' => $address2,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'state' => $state,
            'dni' => $dni,
            'phone' => $phone,
            'phone_mobile' => $phone_mobile,
            'other' => $other,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_product',
        title: 'Change a product',
        description: 'Changes one existing product, with the fields and rules of somcp_create_product. Only what is given changes; a list that is a set replaces the current one. Removing is only through the remove_* fields and is final: name each to the merchant. Read it with somcp_get_product, show what changes, and call once the merchant agrees. Who fills each field and how languages work is in the Managing products prompt. Not for creating, switching active (somcp_set_product_active) or deleting (somcp_delete_product). Not to be retried blindly: re-read with somcp_get_product, or a url image is added twice.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_product' => [
                'type' => 'integer',
                'description' => 'The product to change, from somcp_search_products.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'basics' => [
                'type' => 'object',
                'properties' => [
                    'product_type' => [
                        'type' => 'string',
                        'enum' => [
                            'standard',
                            'combinations',
                            'pack',
                            'virtual',
                        ],
                        'description' => 'Merchant. Changes as in the back office: combinations stay combinations until they are removed, a pack or a virtual product keeps its type while it has contents or a file.',
                    ],
                    'name' => [
                        'type' => 'object',
                        'description' => 'Merchant. 128 characters at most, never empty. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'description_short' => [
                        'type' => 'object',
                        'description' => 'Assistant. The summary, at most the shop\'s Max size of short description; 100 to 200 characters reads best. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'description' => [
                        'type' => 'object',
                        'description' => 'Assistant. The description, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'categories' => [
                'type' => 'object',
                'properties' => [
                    'categories' => [
                        'type' => 'array',
                        'description' => 'Merchant, from the shop: category identifiers from somcp_list_categories. Leave it out to keep the current one; given, it replaces it entirely.',
                        'items' => [
                            'type' => 'integer',
                        ],
                    ],
                    'id_category_default' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: the main category, one of the product\'s categories (added to them if missing).',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'brand' => [
                'type' => 'object',
                'properties' => [
                    'id_manufacturer' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: brand identifier from somcp_list_manufacturers.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'related_products' => [
                'type' => 'array',
                'description' => 'Merchant: identifiers of related products. Find candidates with somcp_search_products and let the merchant pick. Leave it out to keep the current one; given, it replaces it entirely.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'references' => [
                'type' => 'object',
                'properties' => [
                    'reference' => [
                        'type' => 'string',
                        'description' => 'Merchant. 50 characters at most, used by no other product or combination.',
                    ],
                    'mpn' => [
                        'type' => 'string',
                        'description' => 'Merchant. Manufacturer part number.',
                    ],
                    'upc' => [
                        'type' => 'string',
                        'description' => 'Merchant. UPC barcode.',
                    ],
                    'ean13' => [
                        'type' => 'string',
                        'description' => 'Merchant. EAN-13 or JAN barcode.',
                    ],
                    'isbn' => [
                        'type' => 'string',
                        'description' => 'Merchant. ISBN.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'features' => [
                'type' => 'array',
                'description' => 'Merchant, from the shop: features from somcp_list_features, each with an existing value or a custom value for this product only. Leave it out to keep the current one; given, it replaces it entirely.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_feature' => [
                            'type' => 'integer',
                            'description' => 'Feature identifier.',
                        ],
                        'id_feature_value' => [
                            'type' => 'integer',
                            'description' => 'One of its values. Leave out to give value instead.',
                        ],
                        'value' => [
                            'type' => 'object',
                            'description' => 'A custom value, instead of id_feature_value. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                    ],
                    'required' => [
                        'id_feature',
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'attachments' => [
                'type' => 'array',
                'description' => 'Merchant, from the shop: document identifiers from somcp_list_attachments. Files do not travel through the call. Leave it out to keep the current one; given, it replaces it entirely.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'condition' => [
                'type' => 'object',
                'properties' => [
                    'condition' => [
                        'type' => 'string',
                        'description' => 'Merchant. new, used or refurbished; PrestaShop 9 adds open_box, damaged and new_with_defects.',
                    ],
                    'show_condition' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Show it on the product page.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'customization' => [
                'type' => 'object',
                'properties' => [
                    'fields' => [
                        'type' => 'array',
                        'description' => 'Merchant: what the customer fills in when ordering. Leave it out to keep the current one; given, it replaces it entirely.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'type' => [
                                    'type' => 'string',
                                    'enum' => [
                                        'file',
                                        'text',
                                    ],
                                ],
                                'name' => [
                                    'type' => 'object',
                                    'description' => 'The label the customer reads. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                                    'additionalProperties' => [
                                        'type' => 'string',
                                    ],
                                ],
                                'required' => [
                                    'type' => 'boolean',
                                ],
                            ],
                            'required' => [
                                'type',
                                'name',
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'stock' => [
                'type' => 'object',
                'properties' => [
                    'quantity' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Quantity in stock; refused while the product has combinations, each of which has its own.',
                    ],
                    'location' => [
                        'type' => 'string',
                        'description' => 'Merchant. Where it is stored; refused while the product has combinations, each of which has its own.',
                    ],
                    'out_of_stock' => [
                        'type' => 'string',
                        'enum' => [
                            'deny',
                            'allow',
                            'default',
                        ],
                        'description' => 'Merchant. Orders when out of stock: refused, accepted, or the shop default.',
                    ],
                    'available_now' => [
                        'type' => 'object',
                        'description' => 'Merchant. Label when in stock; left out, the shop default label shows. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'available_later' => [
                        'type' => 'object',
                        'description' => 'Merchant. Label when out of stock and orders are accepted. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'available_date' => [
                        'type' => 'string',
                        'description' => 'Merchant. Availability date, YYYY-MM-DD.',
                    ],
                    'minimal_quantity' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Minimum quantity for sale, 1 or more; 1 by default.',
                    ],
                    'low_stock_threshold' => [
                        'type' => [
                            'integer',
                            'null',
                        ],
                        'description' => 'Merchant. Low stock level; null for none.',
                    ],
                    'low_stock_alert' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Send an email when the quantity reaches the low stock level.',
                    ],
                    'pack_stock_type' => [
                        'type' => 'string',
                        'enum' => [
                            'pack',
                            'products',
                            'both',
                            'default',
                        ],
                        'description' => 'Merchant. Pack stock behaviour: decrement the pack only, the products only, both, or the shop default. A pack only.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'pack' => [
                'type' => 'object',
                'description' => 'A pack only (product_type pack).',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'description' => 'Merchant, from the shop: the products of the pack, found with somcp_search_products. A pack cannot hold a pack. Given, it replaces the pack\'s contents; to take some out alone, use remove_pack_items.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id_product' => [
                                    'type' => 'integer',
                                    'description' => 'From somcp_search_products.',
                                ],
                                'id_product_attribute' => [
                                    'type' => 'integer',
                                    'description' => 'A combination of that product, from somcp_get_product; 0 or left out for a product without combinations.',
                                ],
                                'quantity' => [
                                    'type' => 'integer',
                                    'description' => '1 or more; 1 by default.',
                                ],
                            ],
                            'required' => [
                                'id_product',
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'virtual_file' => [
                'type' => 'object',
                'description' => 'A virtual product only: the file customers download. Only the fields given change. A file given replaces the current one; file and display_filename are required when the product has no file yet.',
                'properties' => [
                    'file' => [
                        'type' => 'object',
                        'description' => 'Merchant. Required. url: a public https address the shop downloads (no redirect); upload_ref: from somcp_upload_file or the chat. One of the two; within the shop\'s maximum attachment size.',
                        'properties' => [
                            'url' => [
                                'type' => 'string',
                            ],
                            'upload_ref' => [
                                'type' => 'string',
                            ],
                            'download_ref' => [
                                'type' => 'string',
                                'description' => 'The download_ref somcp_get_product gave for the stored file: given back, it keeps it.',
                            ],
                        ],
                        'additionalProperties' => false,
                    ],
                    'display_filename' => [
                        'type' => 'string',
                        'description' => 'Merchant. Required. The file name customers see.',
                    ],
                    'nb_downloadable' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Number of allowed downloads, 0 for unlimited.',
                    ],
                    'date_expiration' => [
                        'type' => [
                            'string',
                            'null',
                        ],
                        'description' => 'Merchant. Expiration date, YYYY-MM-DD; null for none.',
                    ],
                    'nb_days_accessible' => [
                        'type' => 'integer',
                        'description' => 'Merchant. Number of days the link works after the order, 0 for unlimited.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'shipping' => [
                'type' => 'object',
                'properties' => [
                    'width' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop dimension unit.',
                    ],
                    'height' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop dimension unit.',
                    ],
                    'depth' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop dimension unit.',
                    ],
                    'weight' => [
                        'type' => 'number',
                        'description' => 'Merchant. In the shop weight unit.',
                    ],
                    'additional_delivery_times' => [
                        'type' => 'string',
                        'enum' => [
                            'none',
                            'default',
                            'product',
                        ],
                        'description' => 'Merchant. Delivery time shown: none, the shop default, or this product\'s.',
                    ],
                    'delivery_in_stock' => [
                        'type' => 'object',
                        'description' => 'Merchant. Delivery time of this product when in stock. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'delivery_out_stock' => [
                        'type' => 'object',
                        'description' => 'Merchant. Delivery time of this product when out of stock. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'additional_shipping_cost' => [
                        'type' => 'number',
                        'description' => 'Merchant. Tax excluded.',
                    ],
                    'carriers' => [
                        'type' => 'array',
                        'description' => 'Merchant, from the shop: carrier identifiers from somcp_list_carriers. None means every carrier, as in the back office. Leave it out to keep the current one; given, it replaces it entirely.',
                        'items' => [
                            'type' => 'integer',
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'pricing' => [
                'type' => 'object',
                'properties' => [
                    'price_tax_excl' => [
                        'type' => 'number',
                        'description' => 'Merchant. Selling price, tax excluded.',
                    ],
                    'id_tax_rules_group' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: tax rule from somcp_list_tax_rules, 0 for no tax.',
                    ],
                    'wholesale_price' => [
                        'type' => 'number',
                        'description' => 'Merchant. Purchase price, tax excluded.',
                    ],
                    'unit_price_tax_excl' => [
                        'type' => 'number',
                        'description' => 'Merchant. Price per unit, tax excluded.',
                    ],
                    'unity' => [
                        'type' => 'string',
                        'description' => 'Merchant. The unit, for example per kilo.',
                    ],
                    'on_sale' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Show the "on sale" flag.',
                    ],
                    'ecotax_tax_excl' => [
                        'type' => 'number',
                        'description' => 'Merchant. Ecotax, tax excluded. Refused on PrestaShop 9 while the ecotax is switched off in the shop\'s tax settings, unless it is the value already stored, given back unchanged.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'specific_prices' => [
                'type' => 'object',
                'properties' => [
                    'rules' => [
                        'type' => 'array',
                        'description' => 'Merchant: specific prices of this shop. With id_specific_price, that rule has the values given replaced; without, a rule is added.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id_specific_price' => [
                                    'type' => 'integer',
                                    'description' => 'A rule of this product, from somcp_get_product.',
                                ],
                                'combination' => [
                                    'type' => 'integer',
                                    'description' => 'Position in combinations of this call, from 0. An existing combination left unchanged is listed there with its id_product_attribute alone. Left out: unchanged, or the whole product for a new rule.',
                                ],
                                'currency' => [
                                    'type' => 'string',
                                    'description' => 'ISO code, left out for all currencies.',
                                ],
                                'country' => [
                                    'type' => 'string',
                                    'description' => 'ISO code, left out for all countries.',
                                ],
                                'id_group' => [
                                    'type' => 'integer',
                                    'description' => 'From somcp_list_customer_groups, 0 for all; ask the merchant.',
                                ],
                                'id_customer' => [
                                    'type' => 'integer',
                                    'description' => 'From somcp_search_customers, 0 for all customers.',
                                ],
                                'from_quantity' => [
                                    'type' => 'integer',
                                    'description' => '1 by default.',
                                ],
                                'price' => [
                                    'type' => 'number',
                                    'description' => 'A fixed price tax excluded, or -1 (the default) to keep the product price.',
                                ],
                                'reduction' => [
                                    'type' => 'number',
                                    'description' => 'An amount, or for a percentage the fraction PrestaShop stores: 0.2 for 20 %.',
                                ],
                                'reduction_type' => [
                                    'type' => 'string',
                                    'enum' => [
                                        'amount',
                                        'percentage',
                                    ],
                                ],
                                'reduction_tax' => [
                                    'type' => 'boolean',
                                    'description' => 'Whether an amount is tax included; true by default.',
                                ],
                                'from' => [
                                    'type' => 'string',
                                    'description' => 'Start, ISO 8601 as somcp_get_product gives it, converted to the shop\'s time zone; without an offset, the shop\'s time. Left out: no start.',
                                ],
                                'to' => [
                                    'type' => 'string',
                                    'description' => 'End, ISO 8601, read as from. Left out: no end.',
                                ],
                                'id_product_attribute' => [
                                    'type' => 'integer',
                                    'description' => 'Instead of combination: an existing combination of this product, from somcp_get_product. Not both.',
                                ],
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                    'priorities' => [
                        'type' => 'array',
                        'description' => 'Merchant: the order used to pick between rules, the four of id_shop, id_currency, id_country, id_group.',
                        'items' => [
                            'type' => 'string',
                        ],
                    ],
                    'use_default_priorities' => [
                        'type' => 'boolean',
                        'description' => 'Merchant: true for Use default order (the shop default), false for Set a specific order for this product, given in priorities.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'seo' => [
                'type' => 'object',
                'properties' => [
                    'meta_title' => [
                        'type' => 'object',
                        'description' => 'Assistant. 128 at most; over 70 cut in search. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'meta_description' => [
                        'type' => 'object',
                        'description' => 'Assistant. 512 at most; over 160 cut in search. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'link_rewrite' => [
                        'type' => 'object',
                        'description' => 'Assistant. The friendly URL, only in the languages given; on an active product the old address stops working: tell the merchant first. Keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'redirect_type' => [
                        'type' => 'string',
                        'description' => 'Assistant. Product page while inactive: 404, 410, 301-product, 302-product, 301-category, 302-category; PrestaShop 9 adds default, 200-displayed, 404-displayed, 410-displayed. Left out: shop default.',
                    ],
                    'id_type_redirected' => [
                        'type' => 'integer',
                        'description' => 'Assistant. The product or category a 301 or 302 redirects to.',
                    ],
                    'meta_keywords' => [
                        'type' => 'object',
                        'description' => 'Assistant. PrestaShop 8 only; refused on 9, which dropped them. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                    'tags' => [
                        'type' => 'object',
                        'description' => 'Assistant and merchant. Tags (Étiquettes), comma separated, not meta_keywords; 32 characters each, no < > = # { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                        'additionalProperties' => [
                            'type' => 'string',
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'options' => [
                'type' => 'object',
                'properties' => [
                    'visibility' => [
                        'type' => 'string',
                        'enum' => [
                            'both',
                            'catalog',
                            'search',
                            'none',
                        ],
                        'description' => 'Merchant. Where the product shows.',
                    ],
                    'available_for_order' => [
                        'type' => 'boolean',
                        'description' => 'Merchant.',
                    ],
                    'show_price' => [
                        'type' => 'boolean',
                        'description' => 'Merchant.',
                    ],
                    'online_only' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Web exclusive, not sold in store.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'Merchant. Online or offline.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'suppliers' => [
                'type' => 'object',
                'properties' => [
                    'id_supplier_default' => [
                        'type' => 'integer',
                        'description' => 'Merchant, from the shop: default supplier, one already associated or given in suppliers.',
                    ],
                    'suppliers' => [
                        'type' => 'array',
                        'description' => 'Merchant: per supplier, and per combination when it differs. A row already there has the values given replaced, the others kept.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id_supplier' => [
                                    'type' => 'integer',
                                ],
                                'combination' => [
                                    'type' => 'integer',
                                    'description' => 'Position in combinations of this call, from 0. An existing combination left unchanged is listed there with its id_product_attribute alone. Left out: the product.',
                                ],
                                'product_supplier_reference' => [
                                    'type' => 'string',
                                    'description' => 'The supplier\'s own reference.',
                                ],
                                'product_supplier_price_te' => [
                                    'type' => 'number',
                                    'description' => 'Purchase price at this supplier, tax excluded.',
                                ],
                                'currency' => [
                                    'type' => 'string',
                                    'description' => 'ISO code among the shop currencies; the shop default otherwise.',
                                ],
                                'id_product_attribute' => [
                                    'type' => 'integer',
                                    'description' => 'Instead of combination: an existing combination of this product, from somcp_get_product. Not both.',
                                ],
                            ],
                            'required' => [
                                'id_supplier',
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'images' => [
                'type' => 'array',
                'description' => 'Merchant and assistant. id_image: edits that image (legend, cover, position, combinations). url (public https, no redirect, 10 MB max) or upload_ref: adds one: JPEG, PNG, GIF, WebP, no file content.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_image' => [
                            'type' => 'integer',
                            'description' => 'An image of this product, from somcp_get_product.',
                        ],
                        'url' => [
                            'type' => 'string',
                            'description' => 'Public https address of the image. Give url or upload_ref, not both.',
                        ],
                        'upload_ref' => [
                            'type' => 'string',
                            'description' => 'Reference of an image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                        ],
                        'legend' => [
                            'type' => 'object',
                            'description' => 'Alternative text of the image. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                        'cover' => [
                            'type' => 'boolean',
                            'description' => 'The main image; the first one otherwise.',
                        ],
                        'position' => [
                            'type' => 'integer',
                            'description' => 'Order of the images, from 1; the order given otherwise.',
                        ],
                        'combinations' => [
                            'type' => 'array',
                            'description' => 'Position in combinations of this call, from 0. An existing combination left unchanged is listed there with its id_product_attribute alone. Given, replaces the combinations this image illustrates.',
                            'items' => [
                                'type' => 'integer',
                            ],
                        ],
                        'id_product_attributes' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'integer',
                            ],
                            'description' => 'Instead of combinations: existing combinations of this product, from somcp_get_product. Given, replaces the combinations this image illustrates. Not both.',
                        ],
                        'download_ref' => [
                            'type' => 'string',
                            'description' => 'Beside an id_image, the download_ref somcp_get_product gave for that image, which is ignored.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'combinations' => [
                'type' => 'array',
                'description' => 'Merchant and assistant. With id_product_attribute, the values given replace that combination\'s, its attributes unchanged. Without, one is added: attributes required, never those of another.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_product_attribute' => [
                            'type' => 'integer',
                            'description' => 'A combination of this product, from somcp_get_product.',
                        ],
                        'attributes' => [
                            'type' => 'array',
                            'description' => 'Merchant, from the shop: attribute values from somcp_list_attributes, one per attribute group. Two combinations cannot have the same ones.',
                            'items' => [
                                'type' => 'integer',
                            ],
                        ],
                        'default_on' => [
                            'type' => 'boolean',
                            'description' => 'The default combination; the first one otherwise.',
                        ],
                        'reference' => [
                            'type' => 'string',
                            'description' => '50 characters at most, used nowhere else.',
                        ],
                        'mpn' => [
                            'type' => 'string',
                        ],
                        'upc' => [
                            'type' => 'string',
                        ],
                        'ean13' => [
                            'type' => 'string',
                        ],
                        'isbn' => [
                            'type' => 'string',
                        ],
                        'quantity' => [
                            'type' => 'integer',
                        ],
                        'location' => [
                            'type' => 'string',
                        ],
                        'available_date' => [
                            'type' => 'string',
                            'description' => 'YYYY-MM-DD.',
                        ],
                        'available_now' => [
                            'type' => 'object',
                            'description' => 'Label when in stock. From PrestaShop 8.1. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                        'available_later' => [
                            'type' => 'object',
                            'description' => 'Label when out of stock. From PrestaShop 8.1. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                            'additionalProperties' => [
                                'type' => 'string',
                            ],
                        ],
                        'price_impact_tax_excl' => [
                            'type' => 'number',
                            'description' => 'Added to the product price, tax excluded; negative to lower it.',
                        ],
                        'unit_price_impact_tax_excl' => [
                            'type' => 'number',
                        ],
                        'weight_impact' => [
                            'type' => 'number',
                        ],
                        'wholesale_price' => [
                            'type' => 'number',
                        ],
                        'ecotax_tax_excl' => [
                            'type' => 'number',
                            'description' => 'Ecotax of this combination, tax excluded; 0 to use the product\'s. On PrestaShop 9 with the ecotax switched off in the tax settings, only the stored value, given back unchanged.',
                        ],
                        'minimal_quantity' => [
                            'type' => 'integer',
                            'description' => '1 by default.',
                        ],
                        'low_stock_threshold' => [
                            'type' => [
                                'integer',
                                'null',
                            ],
                            'description' => 'Low stock level; null for none.',
                        ],
                        'low_stock_alert' => [
                            'type' => 'boolean',
                            'description' => 'Email at the low stock level.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'remove_combinations' => [
                'type' => 'array',
                'description' => 'Merchant: combinations to delete, with their stock, by id_product_attribute.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'remove_images' => [
                'type' => 'array',
                'description' => 'Merchant: images to delete, by id_image.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'remove_specific_prices' => [
                'type' => 'array',
                'description' => 'Merchant: specific prices to delete, by id_specific_price.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'remove_suppliers' => [
                'type' => 'array',
                'description' => 'Merchant: suppliers to dissociate from the product and its combinations, by id_supplier.',
                'items' => [
                    'type' => 'integer',
                ],
            ],
            'remove_pack_items' => [
                'type' => 'array',
                'description' => 'Merchant: products to take out of the pack, as pack.items of somcp_get_product names them. Name each one to the merchant before the call. Not next to pack.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_product' => [
                            'type' => 'integer',
                        ],
                        'id_product_attribute' => [
                            'type' => 'integer',
                            'description' => '0 or left out for none.',
                        ],
                    ],
                    'required' => [
                        'id_product',
                    ],
                ],
            ],
            'remove_virtual_file' => [
                'type' => 'boolean',
                'description' => 'Merchant: true deletes the downloadable file of the virtual product and its settings; buyers can no longer download it, so tell the merchant first. Not next to virtual_file.',
            ],
        ],
        'required' => [
            'id_product',
        ],
        'additionalProperties' => false,
    ])]
    public function updateProduct($id_product = null, $languages = null, $basics = null, $categories = null, $brand = null, $related_products = null, $references = null, $features = null, $attachments = null, $condition = null, $customization = null, $stock = null, $pack = null, $virtual_file = null, $shipping = null, $pricing = null, $specific_prices = null, $seo = null, $options = null, $suppliers = null, $images = null, $combinations = null, $remove_combinations = null, $remove_images = null, $remove_specific_prices = null, $remove_suppliers = null, $remove_pack_items = null, $remove_virtual_file = null): string
    {
        return $this->call('somcp_update_product', [
            'id_product' => $id_product,
            'languages' => $languages,
            'basics' => $basics,
            'categories' => $categories,
            'brand' => $brand,
            'related_products' => $related_products,
            'references' => $references,
            'features' => $features,
            'attachments' => $attachments,
            'condition' => $condition,
            'customization' => $customization,
            'stock' => $stock,
            'pack' => $pack,
            'virtual_file' => $virtual_file,
            'shipping' => $shipping,
            'pricing' => $pricing,
            'specific_prices' => $specific_prices,
            'seo' => $seo,
            'options' => $options,
            'suppliers' => $suppliers,
            'images' => $images,
            'combinations' => $combinations,
            'remove_combinations' => $remove_combinations,
            'remove_images' => $remove_images,
            'remove_specific_prices' => $remove_specific_prices,
            'remove_suppliers' => $remove_suppliers,
            'remove_pack_items' => $remove_pack_items,
            'remove_virtual_file' => $remove_virtual_file,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_product_settings',
        title: 'Change the product settings',
        description: 'Changes Shop Parameters > Product Settings, as the Save of its four cards: catalog mode, new product days, short description size, specific price priorities, product page options, stock management, out-of-stock ordering, pack stock, default stock labels and delivery times per language, products per page and their order. Only the fields given change; the answer of somcp_get_product_settings can be given back. One product\'s stock or labels: somcp_update_product, somcp_set_stock_quantity. Show the merchant the change first; never turn catalog mode on or stock management off unasked.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'catalog_mode' => [
                'type' => 'boolean',
                'description' => 'Catalog mode: visitors browse the products but cannot order.',
            ],
            'catalog_mode_show_prices' => [
                'type' => 'boolean',
                'description' => 'Show prices in catalog mode; only with catalog_mode on.',
            ],
            'new_product_days' => [
                'type' => 'integer',
                'description' => 'Number of days for which the product is considered new, 0 or more.',
            ],
            'short_description_limit' => [
                'type' => 'integer',
                'description' => 'Max size of short description, in characters, 1 or more.',
            ],
            'quantity_discounts_based_on' => [
                'type' => 'string',
                'enum' => [
                    'products',
                    'combinations',
                ],
                'description' => 'Quantity discounts based on.',
            ],
            'force_friendly_url' => [
                'type' => 'boolean',
                'description' => 'Force update of friendly URL.',
            ],
            'breadcrumb_category' => [
                'type' => 'string',
                'enum' => [
                    'default',
                    'current',
                ],
                'description' => 'Category used in breadcrumbs: the default one, or the one the product was accessed from. PrestaShop 9 only.',
            ],
            'activate_new_products' => [
                'type' => 'boolean',
                'description' => 'Activate new products by default.',
            ],
            'specific_price_priorities' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                    'enum' => [
                        'store',
                        'currency',
                        'country',
                        'group',
                    ],
                ],
                'description' => 'Default order of priority for specific prices: store, currency, country and group, each once, in the order wanted.',
            ],
            'disabled_product_behavior' => [
                'type' => 'string',
                'enum' => [
                    '404',
                    '410',
                    '200-displayed',
                    '404-displayed',
                    '410-displayed',
                ],
                'description' => 'Default behavior for disabled products: an error page (404, 410) or the product shown as discontinued. PrestaShop 8.1 and later.',
            ],
            'display_available_quantities' => [
                'type' => 'boolean',
                'description' => 'Display available quantities on the product page.',
            ],
            'add_to_cart_with_combinations' => [
                'type' => 'boolean',
                'description' => 'Display the Add to cart button when a product has combinations.',
            ],
            'combination_image_in_listings' => [
                'type' => 'boolean',
                'description' => 'Use combination image in listings. PrestaShop 9 only.',
            ],
            'attribute_anchor_separator' => [
                'type' => 'string',
                'enum' => [
                    '-',
                    ',',
                ],
                'description' => 'Separator of attribute anchor on the product links.',
            ],
            'display_discounted_unit_price' => [
                'type' => 'boolean',
                'description' => 'Display the discounted unit price.',
            ],
            'notify_product_in_cart' => [
                'type' => 'boolean',
                'description' => 'Display notifications if the product is already in the cart. PrestaShop 9 only.',
            ],
            'feature_values_order' => [
                'type' => 'string',
                'enum' => [
                    'alphabetical',
                    'position',
                ],
                'description' => 'Order of feature values. PrestaShop 9 only.',
            ],
            'stock_management' => [
                'type' => 'boolean',
                'description' => 'Enable stock management; off, quantities are not counted and every product can be ordered.',
            ],
            'pack_stock_type' => [
                'type' => 'string',
                'enum' => [
                    'pack',
                    'products',
                    'both',
                ],
                'description' => 'Default pack stock behavior: the stock of the pack, of the products in it, or both.',
            ],
            'display_unavailable_attributes' => [
                'type' => 'boolean',
                'description' => 'Display unavailable attributes on the product page.',
            ],
            'remaining_quantities_below' => [
                'type' => 'integer',
                'description' => 'Display remaining quantities when the quantity is lower than this, 0 or more; 0 turns it off.',
            ],
            'allow_out_of_stock_ordering' => [
                'type' => 'boolean',
                'description' => 'Allow ordering of out-of-stock products, for the products that follow the default.',
            ],
            'label_in_stock' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'Label of in-stock products, one text per language keyed by ISO code, for example {"en": "In stock"}.',
            ],
            'label_backorders_allowed' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'Label of out-of-stock products with allowed backorders, one text per language keyed by ISO code, for example {"en": "In stock"}.',
            ],
            'label_backorders_denied' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'Label of out-of-stock products with denied backorders, one text per language keyed by ISO code, for example {"en": "In stock"}.',
            ],
            'delivery_time_in_stock' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'Delivery time of in-stock products; empty shows none, one text per language keyed by ISO code, for example {"en": "In stock"}.',
            ],
            'delivery_time_backorders' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'Delivery time of out-of-stock products with allowed backorders; empty shows none, one text per language keyed by ISO code, for example {"en": "In stock"}.',
            ],
            'out_of_stock_label_in_listings' => [
                'type' => 'boolean',
                'description' => 'Display out-of-stock label on product listing pages.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes among the shop\'s active languages of the texts given, for example ["en", "fr"]; every active language when left out. A language left out keeps its texts.',
            ],
            'products_per_page' => [
                'type' => 'integer',
                'description' => 'Products per page, 1 or more.',
            ],
            'default_order_by' => [
                'type' => 'string',
                'enum' => [
                    'name',
                    'price',
                    'date_add',
                    'date_upd',
                    'position',
                    'brand',
                    'quantity',
                    'reference',
                    'sales',
                ],
                'description' => 'Default order by of the product lists; sales on PrestaShop 9 only.',
            ],
            'default_order_way' => [
                'type' => 'string',
                'enum' => [
                    'asc',
                    'desc',
                ],
                'description' => 'Default order method.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateProductSettings($catalog_mode = null, $catalog_mode_show_prices = null, $new_product_days = null, $short_description_limit = null, $quantity_discounts_based_on = null, $force_friendly_url = null, $breadcrumb_category = null, $activate_new_products = null, $specific_price_priorities = null, $disabled_product_behavior = null, $display_available_quantities = null, $add_to_cart_with_combinations = null, $combination_image_in_listings = null, $attribute_anchor_separator = null, $display_discounted_unit_price = null, $notify_product_in_cart = null, $feature_values_order = null, $stock_management = null, $pack_stock_type = null, $display_unavailable_attributes = null, $remaining_quantities_below = null, $allow_out_of_stock_ordering = null, $label_in_stock = null, $label_backorders_allowed = null, $label_backorders_denied = null, $delivery_time_in_stock = null, $delivery_time_backorders = null, $out_of_stock_label_in_listings = null, $languages = null, $products_per_page = null, $default_order_by = null, $default_order_way = null): string
    {
        return $this->call('somcp_update_product_settings', [
            'catalog_mode' => $catalog_mode,
            'catalog_mode_show_prices' => $catalog_mode_show_prices,
            'new_product_days' => $new_product_days,
            'short_description_limit' => $short_description_limit,
            'quantity_discounts_based_on' => $quantity_discounts_based_on,
            'force_friendly_url' => $force_friendly_url,
            'breadcrumb_category' => $breadcrumb_category,
            'activate_new_products' => $activate_new_products,
            'specific_price_priorities' => $specific_price_priorities,
            'disabled_product_behavior' => $disabled_product_behavior,
            'display_available_quantities' => $display_available_quantities,
            'add_to_cart_with_combinations' => $add_to_cart_with_combinations,
            'combination_image_in_listings' => $combination_image_in_listings,
            'attribute_anchor_separator' => $attribute_anchor_separator,
            'display_discounted_unit_price' => $display_discounted_unit_price,
            'notify_product_in_cart' => $notify_product_in_cart,
            'feature_values_order' => $feature_values_order,
            'stock_management' => $stock_management,
            'pack_stock_type' => $pack_stock_type,
            'display_unavailable_attributes' => $display_unavailable_attributes,
            'remaining_quantities_below' => $remaining_quantities_below,
            'allow_out_of_stock_ordering' => $allow_out_of_stock_ordering,
            'label_in_stock' => $label_in_stock,
            'label_backorders_allowed' => $label_backorders_allowed,
            'label_backorders_denied' => $label_backorders_denied,
            'delivery_time_in_stock' => $delivery_time_in_stock,
            'delivery_time_backorders' => $delivery_time_backorders,
            'out_of_stock_label_in_listings' => $out_of_stock_label_in_listings,
            'languages' => $languages,
            'products_per_page' => $products_per_page,
            'default_order_by' => $default_order_by,
            'default_order_way' => $default_order_way,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_supplier',
        title: 'Change a supplier',
        description: 'Changes one supplier, as the supplier form of Catalog > Brands & Suppliers > Suppliers, under the names and rules of somcp_create_supplier. id_supplier comes from somcp_list_suppliers: never guess one; read it first with somcp_get_supplier. Only what is given changes, a text only in the languages filled. Show the merchant what will change and call once they agree. The answer gives each field changed with its old and new value. Only to enable or disable, use somcp_set_supplier_active. One supplier per call. Not to be retried: if the answer is lost, read somcp_get_supplier before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_supplier' => [
                'type' => 'integer',
                'description' => 'The supplier to change, from somcp_list_suppliers.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. One text for every language: a supplier name is not translated. 64 characters at most, never empty, without < > { } (nor ; = # before PrestaShop 9.1). Left out: unchanged.',
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Assistant. The presentation of the supplier, HTML allowed. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'phone' => [
                'type' => 'string',
                'description' => 'Merchant. Phone number: digits, spaces and + - . ( ) / only, 32 characters at most. Left out: unchanged.',
            ],
            'phone_mobile' => [
                'type' => 'string',
                'description' => 'Merchant. Mobile phone number, same rules as phone. Left out: unchanged.',
            ],
            'address1' => [
                'type' => 'string',
                'description' => 'Merchant. Street and number, 128 characters at most. Left out: unchanged.',
            ],
            'address2' => [
                'type' => 'string',
                'description' => 'Merchant. Address line 2, 128 characters at most. Left out: unchanged.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Merchant. Postal code, 12 characters at most, in the format of the country when it has one. Left out: unchanged.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'Merchant. 64 characters at most. Left out: unchanged.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the country, for example FR, among the countries of this shop. A new country takes the state given with it, none otherwise. Left out: unchanged.',
            ],
            'state' => [
                'type' => 'string',
                'description' => 'Merchant. ISO code of the state, for example CA: required when the country has states, refused when it has none. Left out: unchanged.',
            ],
            'dni' => [
                'type' => 'string',
                'description' => 'Merchant. National identification number, 16 characters at most: required when the country asks for one. Left out: unchanged.',
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1). One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant. PrestaShop 8, refused on 9. Up to 5 keywords, comma separated, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}. Left out: unchanged.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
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
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enabled on the storefront. Left out: unchanged.',
            ],
            'remove_logo' => [
                'type' => 'boolean',
                'description' => 'Merchant. true removes the logo. Not with logo, which already replaces it.',
            ],
        ],
        'required' => [
            'id_supplier',
        ],
        'additionalProperties' => false,
    ])]
    public function updateSupplier($id_supplier = null, $languages = null, $name = null, $description = null, $phone = null, $phone_mobile = null, $address1 = null, $address2 = null, $postcode = null, $city = null, $country = null, $state = null, $dni = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $logo = null, $active = null, $remove_logo = null): string
    {
        return $this->call('somcp_update_supplier', [
            'id_supplier' => $id_supplier,
            'languages' => $languages,
            'name' => $name,
            'description' => $description,
            'phone' => $phone,
            'phone_mobile' => $phone_mobile,
            'address1' => $address1,
            'address2' => $address2,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'state' => $state,
            'dni' => $dni,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'logo' => $logo,
            'active' => $active,
            'remove_logo' => $remove_logo,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_tax',
        title: 'Change a tax',
        description: 'Changes one tax of International > Taxes > Taxes, as its Edit then Save or the Enabled switch of its row: Name, Rate, Enable. Only the fields given change; the rest stay. id_tax from somcp_list_taxes. Changing a rate changes it for every tax rule that charges the tax, without touching the rules. Not for the tax one country charges in a rule (somcp_update_country_rule), nor to delete a tax (somcp_delete_tax). Replayable: the same call twice changes nothing the second time.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax' => [
                'type' => 'integer',
                'description' => 'The tax to change, from somcp_list_taxes.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. The name must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Merchant. Required. The tax name shown in carts and on invoices (e.g. VAT), 32 characters at most, without < > = { }. One per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'rate' => [
                'type' => 'number',
                'description' => 'Merchant. Required. The rate as a percentage from 0 to 100, at most three decimals, for example 20 or 5.5. Stored as given: 5.5 is kept as 5.500.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enable: true makes the tax available to tax rules. false by default, as in the form.',
            ],
        ],
        'required' => [
            'id_tax',
        ],
        'additionalProperties' => false,
    ])]
    public function updateTax($id_tax = null, $languages = null, $name = null, $rate = null, $active = null): string
    {
        return $this->call('somcp_update_tax', [
            'id_tax' => $id_tax,
            'languages' => $languages,
            'name' => $name,
            'rate' => $rate,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_tax_options',
        title: 'Change the tax options',
        description: 'Changes the Tax options of International > Taxes > Taxes, as their Save: taxes_enabled, display_tax_in_cart, based_on, use_ecotax, ecotax_id_tax_rules_group. Only the fields given change; the answer of somcp_get_tax_options can be given back. Turning the ecotax off sets the ecotax of every product to 0, so it needs reset_product_ecotax when a product has one. Prices of carts not yet ordered follow; placed orders keep theirs. For the rates use somcp_update_tax or somcp_update_country_rule, for one product\'s ecotax somcp_update_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'taxes_enabled' => [
                'type' => 'boolean',
                'description' => 'Enable tax. Off, no rate is charged and the cart shows no tax line.',
            ],
            'display_tax_in_cart' => [
                'type' => 'boolean',
                'description' => 'Display tax in the shopping cart. Needs Enable tax on.',
            ],
            'based_on' => [
                'type' => 'string',
                'enum' => [
                    'invoice_address',
                    'delivery_address',
                ],
                'description' => 'Based on: the address whose country picks the rate.',
            ],
            'use_ecotax' => [
                'type' => 'boolean',
                'description' => 'Use ecotax.',
            ],
            'ecotax_id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'Ecotax: the enabled tax rule charged on the ecotax, from somcp_list_tax_rules, 0 for No tax. Needs Use ecotax on.',
            ],
            'reset_product_ecotax' => [
                'type' => 'boolean',
                'description' => 'true confirms use_ecotax false when products carry an ecotax: it sets their ecotax to 0, and nothing gives it back.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateTaxOptions($taxes_enabled = null, $display_tax_in_cart = null, $based_on = null, $use_ecotax = null, $ecotax_id_tax_rules_group = null, $reset_product_ecotax = null): string
    {
        return $this->call('somcp_update_tax_options', [
            'taxes_enabled' => $taxes_enabled,
            'display_tax_in_cart' => $display_tax_in_cart,
            'based_on' => $based_on,
            'use_ecotax' => $use_ecotax,
            'ecotax_id_tax_rules_group' => $ecotax_id_tax_rules_group,
            'reset_product_ecotax' => $reset_product_ecotax,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_tax_rule',
        title: 'Update a tax rule',
        description: 'Changes the Name and Enable of one tax rule of International > Taxes > Tax Rules, as its edit page does; Enable also switches the rule on or off as the Enabled column of the list. id_tax_rules_group comes from somcp_list_tax_rules: never guess one. Only what is given changes. Show the merchant the change and call once they agree. A rule used by orders already placed keeps its old version for them: the change gets a new id_tax_rules_group, given in the answer, to use from then on. Not for its country rows. To delete a rule use somcp_delete_tax_rule.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_tax_rules_group' => [
                'type' => 'integer',
                'description' => 'The rule to change, from somcp_list_tax_rules.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Merchant. The Name of the rule, at most the size of the Name column (64 characters on PrestaShop 9, 50 on some 8.0 shops), without < > = { }. Left out: unchanged.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Enable: true offers the rule on the product page. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_tax_rules_group',
        ],
        'additionalProperties' => false,
    ])]
    public function updateTaxRule($id_tax_rules_group = null, $name = null, $active = null): string
    {
        return $this->call('somcp_update_tax_rule', [
            'id_tax_rules_group' => $id_tax_rules_group,
            'name' => $name,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_translation',
        title: 'Change a translation of a language',
        description: 'Saves the shop\'s own translation of one wording, or removes it (reset) so the translation of the files shows again, as Save and Reset of the card Modify translations of International > Translations. language, type, theme, module, domain and source are those somcp_list_translations answers. The change reaches every shop.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'catalog']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'Required. The ISO code of an installed language, as somcp_list_languages answers iso_code.',
            ],
            'type' => [
                'type' => 'string',
                'enum' => [
                    'back_office',
                    'front_office',
                    'module',
                    'email_subject',
                    'email_body',
                    'other',
                ],
                'description' => 'Required. Type of translation, as somcp_list_translations takes it.',
            ],
            'theme' => [
                'type' => 'string',
                'description' => 'With type front_office only: the name of an installed theme. Left out or classic: the core\'s front office wordings.',
            ],
            'module' => [
                'type' => 'string',
                'description' => 'Required with type module: the technical name of an installed module.',
            ],
            'domain' => [
                'type' => 'string',
                'description' => 'Required. The domain of the wording, as somcp_list_translations answers it.',
            ],
            'source' => [
                'type' => 'string',
                'description' => 'Required. The source of the wording, as somcp_list_translations answers it.',
            ],
            'translation' => [
                'type' => 'string',
                'description' => 'The shop\'s translation, 4000 characters at most, with the same placeholders (%s, %d...) as the source. Required unless reset is true.',
            ],
            'reset' => [
                'type' => 'boolean',
                'description' => 'true: the shop\'s translation is removed and the translation of the files shows again. Not with translation.',
            ],
            'file_translation' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Read only: accepted when equal to what somcp_list_translations answers.',
            ],
            'shop_translation' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Read only: accepted when equal to what somcp_list_translations answers.',
            ],
            'shown' => [
                'type' => 'string',
                'description' => 'Read only: accepted when equal to what somcp_list_translations answers.',
            ],
        ],
        'required' => [
            'language',
            'type',
            'domain',
            'source',
        ],
        'additionalProperties' => false,
    ])]
    public function updateTranslation($language = null, $type = null, $theme = null, $module = null, $domain = null, $source = null, $translation = null, $reset = null, $file_translation = null, $shop_translation = null, $shown = null): string
    {
        return $this->call('somcp_update_translation', [
            'language' => $language,
            'type' => $type,
            'theme' => $theme,
            'module' => $module,
            'domain' => $domain,
            'source' => $source,
            'translation' => $translation,
            'reset' => $reset,
            'file_translation' => $file_translation,
            'shop_translation' => $shop_translation,
            'shown' => $shown,
        ]);
    }
}

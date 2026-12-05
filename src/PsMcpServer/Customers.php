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
 * The customers tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Customers extends Tools
{
    #[PsMcpTool(
        name: 'somcp_create_contact',
        title: 'Create a contact',
        description: 'Creates a contact of Shop Parameters > Contact, as Add new contact: a title per language, the address that receives its messages, whether they are kept in Customer Service, a description. The contact form of the storefront offers it, and somcp_update_email_settings can make it the receiver of the messages (send_emails_to). Read somcp_list_contacts first: two contacts may share a title. One contact per call, not to be retried. To change one use somcp_update_contact.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Title, the name the contact form of the storefront shows, 255 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Email address: the messages sent to this contact go there. Empty: none.',
            ],
            'customer_service' => [
                'type' => 'boolean',
                'description' => 'Save messages?: whether its messages are kept in Customer Service. false by default, as in the form.',
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Description shown on the contact form, without HTML tags. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'id_contact' => [
                'type' => 'integer',
                'description' => 'Comes with an item of somcp_list_contacts: ignored by a creation, which gets an identifier of its own.',
            ],
            'used_for_customer_messages' => [
                'type' => 'boolean',
                'description' => 'Comes with an item of somcp_list_contacts: ignored by a creation. To choose the contact that receives the customers\' messages use somcp_update_email_settings (send_emails_to).',
            ],
        ],
        'additionalProperties' => false,
        'required' => [
            'name',
        ],
    ])]
    public function createContact($languages = null, $name = null, $email = null, $customer_service = null, $description = null, $id_contact = null, $used_for_customer_messages = null): string
    {
        return $this->call('somcp_create_contact', [
            'languages' => $languages,
            'name' => $name,
            'email' => $email,
            'customer_service' => $customer_service,
            'description' => $description,
            'id_contact' => $id_contact,
            'used_for_customer_messages' => $used_for_customer_messages,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_customer',
        title: 'Create a customer',
        description: 'Creates one customer account, as Customers > Customers > Add new customer, with the B2B fields when B2B mode is on; fields take the names somcp_get_customer returns. Every value is the merchant\'s: ask for it, never invent it. A registered email is used by one account only. No password goes through the conversation: the customer chooses theirs with "Forgot your password?"; tell the merchant. No email is sent to the customer. To change an account use somcp_update_customer. One account per call. Not to be retried: if the answer is lost, read somcp_search_customers with the email first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'firstname' => [
                'type' => 'string',
                'description' => 'First name. Required: letters, spaces and dots only.',
            ],
            'lastname' => [
                'type' => 'string',
                'description' => 'Last name. Required: letters, spaces and dots only.',
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Email. Required. Refused when a registered account of this shop already uses it.',
            ],
            'is_guest' => [
                'type' => 'boolean',
                'description' => 'Guest account: an account without a password, which may share its email with other guests. false by default.',
            ],
            'id_gender' => [
                'type' => 'integer',
                'description' => 'Social title, by its id_gender from somcp_list_titles (an identifier the shop does not have is refused with the list of its social titles). None by default.',
            ],
            'birthday' => [
                'type' => 'string',
                'description' => 'Birthday, YYYY-MM-DD, in the past.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Enabled: the customer can log in. true by default.',
            ],
            'partner_offers' => [
                'type' => 'boolean',
                'description' => 'Partner offers. false by default.',
            ],
            'newsletter' => [
                'type' => 'boolean',
                'description' => 'Newsletter subscription. false by default.',
            ],
            'group_ids' => [
                'type' => 'array',
                'items' => [
                    'type' => 'integer',
                ],
                'description' => 'Group access: the id_group of each group of the customer, from somcp_list_customer_groups. Every group of the shop by default, as the form preselects them.',
            ],
            'id_default_group' => [
                'type' => 'integer',
                'description' => 'Default customer group (an id_group from somcp_list_customer_groups), which must be one of group_ids. The shop\'s Customer group by default.',
            ],
            'company' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. Company.',
            ],
            'siret' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. SIRET number, 14 digits.',
            ],
            'ape' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. APE code, for example 4711D.',
            ],
            'website' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. Website address.',
            ],
            'allowed_outstanding_amount' => [
                'type' => 'number',
                'description' => 'B2B, only when B2B mode is on. Allowed outstanding amount, in the shop\'s default currency.',
            ],
            'max_payment_days' => [
                'type' => 'integer',
                'description' => 'B2B, only when B2B mode is on. Maximum number of payment days.',
            ],
            'id_risk' => [
                'type' => 'integer',
                'description' => 'B2B, only when B2B mode is on. Risk rating: 1 None, 2 Low, 3 Medium, 4 High on a standard shop.',
            ],
        ],
        'required' => [
            'firstname',
            'lastname',
            'email',
        ],
        'additionalProperties' => false,
    ])]
    public function createCustomer($firstname = null, $lastname = null, $email = null, $is_guest = null, $id_gender = null, $birthday = null, $active = null, $partner_offers = null, $newsletter = null, $group_ids = null, $id_default_group = null, $company = null, $siret = null, $ape = null, $website = null, $allowed_outstanding_amount = null, $max_payment_days = null, $id_risk = null): string
    {
        return $this->call('somcp_create_customer', [
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
            'is_guest' => $is_guest,
            'id_gender' => $id_gender,
            'birthday' => $birthday,
            'active' => $active,
            'partner_offers' => $partner_offers,
            'newsletter' => $newsletter,
            'group_ids' => $group_ids,
            'id_default_group' => $id_default_group,
            'company' => $company,
            'siret' => $siret,
            'ape' => $ape,
            'website' => $website,
            'allowed_outstanding_amount' => $allowed_outstanding_amount,
            'max_payment_days' => $max_payment_days,
            'id_risk' => $id_risk,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_customer_group',
        title: 'Create a customer group',
        description: 'Creates a customer group of Shop Parameters > Customer Settings > Groups, as Add new group then Save: name per language, Discount, Price display method, Show prices, Category discount and the modules authorized (every installed one by default). The new group sees the home category and the categories given a discount only: give it the others with somcp_update_category. Not replayable: read somcp_list_customer_groups when an answer is lost. To change a group use somcp_update_customer_group; to put a customer in it, somcp_update_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default; the others take the text of the default language.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Name, required, 32 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'reduction' => [
                'type' => 'number',
                'description' => 'Discount, in percent as shown (5 for 5 %), from 0 to 100, 2 decimals at most: applied to every product for the members of the group. 0 by default.',
            ],
            'price_display_method' => [
                'type' => 'string',
                'enum' => [
                    'tax_excluded',
                    'tax_included',
                ],
                'description' => 'Price display method: how prices are shown in the order summary for this group. The default of the shop when left out, as the form presets it.',
            ],
            'show_prices' => [
                'type' => 'boolean',
                'description' => 'Show prices: whether the members of the group see prices. true by default.',
            ],
            'category_discounts' => [
                'type' => 'array',
                'description' => 'Category discount: the list of {id_category, reduction}, none by default. id_category from somcp_list_categories, reduction in percent (0 to 100), as somcp_get_customer_group reads it.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_category' => [
                            'type' => 'integer',
                        ],
                        'reduction' => [
                            'type' => 'number',
                        ],
                        'category' => [
                            'type' => [
                                'string',
                                'null',
                            ],
                        ],
                    ],
                    'required' => [
                        'id_category',
                        'reduction',
                    ],
                ],
            ],
            'authorized_modules' => [
                'type' => 'array',
                'description' => 'Modules authorization: the modules set to Yes, by technical name of somcp_list_modules; every installed module by default, every one left out set to No.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'unauthorized_modules' => [
                'type' => 'array',
                'description' => 'Read by somcp_get_customer_group: taken only when it is exactly the installed modules left out of authorized_modules, so a group read can be given to create a copy.',
                'items' => [
                    'type' => 'string',
                ],
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createCustomerGroup($languages = null, $name = null, $reduction = null, $price_display_method = null, $show_prices = null, $category_discounts = null, $authorized_modules = null, $unauthorized_modules = null): string
    {
        return $this->call('somcp_create_customer_group', [
            'languages' => $languages,
            'name' => $name,
            'reduction' => $reduction,
            'price_display_method' => $price_display_method,
            'show_prices' => $show_prices,
            'category_discounts' => $category_discounts,
            'authorized_modules' => $authorized_modules,
            'unauthorized_modules' => $unauthorized_modules,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_store',
        title: 'Create a store',
        description: 'Creates a store of Shop Parameters > Contact > Stores, as Add new store: name, address, country and state by ISO code, latitude and longitude, phone, e-mail, note, opening hours and whether it is shown on the storefront page of the stores, and its picture. One store per call, not to be retried: read somcp_list_stores first. For the address of the shop itself use somcp_update_contact_details.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Name, 255 characters at most. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'address1' => [
                'type' => 'object',
                'description' => 'Address, 255 characters at most. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'address2' => [
                'type' => 'object',
                'description' => 'Address (2), may be empty. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'note' => [
                'type' => 'object',
                'description' => 'Note, may be empty. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'hours' => [
                'type' => 'object',
                'description' => 'Opening hours as somcp_list_stores answers them: monday to sunday, each a list of texts; a day left out is closed. For every language filled, or one week per ISO code.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Zip/Postal code, in the format of the country, 12 characters at most.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'City, 64 characters at most.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Country, its ISO code of 2 letters (for example US), as somcp_list_countries gives it.',
            ],
            'state' => [
                'type' => 'string',
                'description' => 'State, its ISO code (for example FL), as somcp_list_states gives it; required when the country has states, refused when it has none.',
            ],
            'latitude' => [
                'type' => 'number',
                'description' => 'Latitude, required and not 0, kept to 8 decimals.',
            ],
            'longitude' => [
                'type' => 'number',
                'description' => 'Longitude, required and not 0, kept to 8 decimals.',
            ],
            'phone' => [
                'type' => 'string',
                'description' => 'Phone, may be empty.',
            ],
            'fax' => [
                'type' => 'string',
                'description' => 'Fax, may be empty.',
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Email address, may be empty.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Active: whether the storefront page of the stores shows it. true by default, as the form.',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Picture: the storefront picture of the store. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the picture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the picture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the picture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'additionalProperties' => false,
        'required' => [
            'name',
            'address1',
            'city',
            'country',
            'latitude',
            'longitude',
        ],
    ])]
    public function createStore($languages = null, $name = null, $address1 = null, $address2 = null, $note = null, $hours = null, $postcode = null, $city = null, $country = null, $state = null, $latitude = null, $longitude = null, $phone = null, $fax = null, $email = null, $active = null, $image = null): string
    {
        return $this->call('somcp_create_store', [
            'languages' => $languages,
            'name' => $name,
            'address1' => $address1,
            'address2' => $address2,
            'note' => $note,
            'hours' => $hours,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'state' => $state,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'phone' => $phone,
            'fax' => $fax,
            'email' => $email,
            'active' => $active,
            'image' => $image,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_title',
        title: 'Create a social title',
        description: 'Creates a social title of Shop Parameters > Customer Settings, tab Titles, as Add new title: its name per language, the gender it stands for (male, female or other) and an optional image. The id_gender it answers is the one somcp_create_customer and somcp_update_customer take. Read somcp_list_titles first: two titles may share a name. One title per call, not to be retried. For the title of one customer use somcp_update_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Social title, for example Dr., 20 characters at most, without < > ; = # { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'gender' => [
                'type' => 'string',
                'enum' => [
                    'male',
                    'female',
                    'other',
                ],
                'description' => 'Gender the title stands for: male, female or other (Neutral on 8.0).',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Image shown beside the title. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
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
            'image_width' => [
                'type' => 'integer',
                'description' => 'Image width in pixels, 0 or more, only with image. 16 when left out, as the form shows. The image is resized only when width and height are both above 0, otherwise kept at its own size.',
            ],
            'image_height' => [
                'type' => 'integer',
                'description' => 'Image height in pixels, 0 or more, only with image. 16 when left out, as the form shows. The image is resized only when width and height are both above 0, otherwise kept at its own size.',
            ],
        ],
        'additionalProperties' => false,
        'required' => [
            'name',
            'gender',
        ],
    ])]
    public function createTitle($languages = null, $name = null, $gender = null, $image = null, $image_width = null, $image_height = null): string
    {
        return $this->call('somcp_create_title', [
            'languages' => $languages,
            'name' => $name,
            'gender' => $gender,
            'image' => $image,
            'image_width' => $image_width,
            'image_height' => $image_height,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_contact',
        title: 'Delete a contact',
        description: 'Deletes a contact of Shop Parameters > Contact, as its Delete action: one contact per call, Delete selected being the same call repeated. Answers the contact as it was, in every language, so it can be created again. Refused for the contact that receives the customers\' messages (Send emails to). Cannot be undone: ask first. To change a contact use somcp_update_contact; for the id_contact use somcp_list_contacts.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_contact' => [
                'type' => 'integer',
                'description' => 'The contact to delete, from somcp_list_contacts.',
            ],
        ],
        'required' => [
            'id_contact',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteContact($id_contact = null): string
    {
        return $this->call('somcp_delete_contact', [
            'id_contact' => $id_contact,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_customer_group',
        title: 'Delete a customer group',
        description: 'Deletes one customer group of Shop Parameters > Customer Settings > Groups, as its Delete: its members keep their other groups, those left in none go to the Customers group. The groups of visitors, guests and customers cannot be deleted. Cannot be undone: ask first, naming the members. id_group from somcp_list_customer_groups. The answer holds the group as it was. Not to be retried: if the answer is lost, read somcp_list_customer_groups first. To take one customer out of a group use somcp_update_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_group' => [
                'type' => 'integer',
                'description' => 'The group to delete, from somcp_list_customer_groups.',
            ],
        ],
        'required' => [
            'id_group',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCustomerGroup($id_group = null): string
    {
        return $this->call('somcp_delete_customer_group', [
            'id_group' => $id_group,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_store',
        title: 'Delete a store',
        description: 'Deletes a store of Shop Parameters > Contact > Stores, as its Delete action: one store per call, Delete selected being the same call repeated, its picture with it. Answers the store as it was. Cannot be undone: ask first. To hide a store without losing it use somcp_update_store with active false; for the id_store use somcp_list_stores.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_store' => [
                'type' => 'integer',
                'description' => 'The store to delete, from somcp_list_stores.',
            ],
        ],
        'required' => [
            'id_store',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteStore($id_store = null): string
    {
        return $this->call('somcp_delete_store', [
            'id_store' => $id_store,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_title',
        title: 'Delete a social title',
        description: 'Deletes a social title of Shop Parameters > Customer Settings, tab Titles, as its Delete action: one title per call, Delete selected being the same call repeated. Answers the title as it was, in every language, so it can be created again, and how many customers held it: their accounts then show none. Cannot be undone: ask first. To change a title use somcp_update_title; for the id_gender use somcp_list_titles.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_gender' => [
                'type' => 'integer',
                'description' => 'The title to delete, from somcp_list_titles.',
            ],
        ],
        'required' => [
            'id_gender',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteTitle($id_gender = null): string
    {
        return $this->call('somcp_delete_title', [
            'id_gender' => $id_gender,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_contact_details',
        title: 'Get the contact details of the shop',
        description: 'Reads the card Contact details of Shop Parameters > Contact > Stores: the shop\'s own name, e-mail address, registration number, address, country, state, phone and fax, which the e-mails, the invoices and the page titles print. Read only. For the stores shown on the storefront use somcp_list_stores, for the addresses of the contact form somcp_list_contacts.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getContactDetails(): string
    {
        return $this->call('somcp_get_contact_details', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_customer',
        title: 'Get a customer',
        description: 'Returns the page of one customer, Customers > Customers > View: the account with its B2B fields, the groups, the addresses, the orders with the 10 newest, the 10 newest carts, purchased and viewed products, reserved vouchers, the number of messages, the last emails and the last connections. Identify the customer by id_customer or an exact email; never guess either. Never gives a password or a reset token. To look for customers use somcp_search_customers; for one of their orders somcp_get_order, for more orders somcp_search_orders with customer_email.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_customer' => [
                'type' => 'integer',
                'description' => 'Identifier of the customer, from somcp_search_customers or somcp_get_order.',
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Exact email address of the customer, used when no identifier is known.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the social title, group, country, order status and product names; another code is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getCustomer($id_customer = null, $email = null, $language = null): string
    {
        return $this->call('somcp_get_customer', [
            'id_customer' => $id_customer,
            'email' => $email,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_customer_group',
        title: 'Get a customer group',
        description: 'Reads one customer group of Shop Parameters > Customer Settings > Groups, as its Edit form: the fields of somcp_list_customer_groups, plus the name in every language, the Category discount rows (category and percent) and the Authorized modules, by technical name. Read only. For the list of groups use somcp_list_customer_groups, for the members of a group somcp_search_customers with id_group, to change a group somcp_update_customer_group.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_group' => [
                'type' => 'integer',
                'description' => 'The group to read, from somcp_list_customer_groups.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for name and the category names; names holds every language. Refused when the shop lacks it. The shop default when left out.',
            ],
        ],
        'required' => [
            'id_group',
        ],
        'additionalProperties' => false,
    ])]
    public function getCustomerGroup($id_group = null, $language = null): string
    {
        return $this->call('somcp_get_customer_group', [
            'id_group' => $id_group,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_customer_settings',
        title: 'Read the customer settings',
        description: 'Reads Shop Parameters > Customer Settings, the General card: re-display of the cart at login, the e-mail after registration, the password reset delay, B2B mode, the birth date field and partner offers. Read only; change them with somcp_update_customer_settings. This is where the merchant\'s choice of B2B mode is read. For the customer groups use somcp_list_customer_groups; for one customer, somcp_get_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getCustomerSettings(): string
    {
        return $this->call('somcp_get_customer_settings', []);
    }

    #[PsMcpTool(
        name: 'somcp_list_contacts',
        title: 'List the contacts',
        description: 'Lists the contacts of Shop Parameters > Contact: the addresses the contact form of the storefront offers, with their title, e-mail address, description, whether their messages are kept in Customer Service, and which one receives the customers\' messages (Send emails to). The id_contact is the one somcp_update_email_settings takes as send_emails_to. Read only. For the e-mail settings themselves use somcp_get_email_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the texts, which are translated; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listContacts($language = null): string
    {
        return $this->call('somcp_list_contacts', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_customer_groups',
        title: 'List customer groups',
        description: 'Lists the customer groups of this shop, as the Groups tab of Customer Settings: id_group, name, discount, price display method, whether prices are shown, members, and the groups the shop uses by default for visitors, guests and registered customers. Read only. Group identifiers differ from shop to shop: take id_group from here for the customer and category tools and the specific prices of products. When customer_groups_enabled is false, prices ignore groups. For the members of a group use somcp_search_customers with id_group; for the groups of one customer somcp_get_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_group' => [
                'type' => 'integer',
                'description' => 'Keep the group with this identifier (ID), as the filter of the list: a group this shop does not have gives an empty list.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the group name, case-insensitive.',
            ],
            'show_prices' => [
                'type' => 'boolean',
                'description' => 'true for the groups that show prices, false for those that hide them (Show prices). Left out, every group.',
            ],
            'reduction_min' => [
                'type' => 'number',
                'description' => 'Lowest Discount (%), included, 0 to 100: 0.01 lists the groups that give a discount.',
            ],
            'reduction_max' => [
                'type' => 'number',
                'description' => 'Highest Discount (%), included, 0 to 100, not below reduction_min.',
            ],
            'members_min' => [
                'type' => 'integer',
                'description' => 'Fewest Members, included, as members_count counts them.',
            ],
            'members_max' => [
                'type' => 'integer',
                'description' => 'Most Members, included, not below members_min: 0 lists the empty groups.',
            ],
            'date_from' => [
                'type' => 'string',
                'description' => 'Earliest Creation date, YYYY-MM-DD, included.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Latest Creation date, YYYY-MM-DD, included, not before date_from.',
            ],
            'sort' => [
                'type' => 'string',
                'enum' => [
                    'id_asc',
                    'id_desc',
                    'name_asc',
                    'name_desc',
                    'reduction_asc',
                    'reduction_desc',
                    'members_asc',
                    'members_desc',
                    'date_add_asc',
                    'date_add_desc',
                ],
                'description' => 'Order of the list, as its columns sort it; ties by id_group. id_asc by default.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCustomerGroups($id_group = null, $name = null, $show_prices = null, $reduction_min = null, $reduction_max = null, $members_min = null, $members_max = null, $date_from = null, $date_to = null, $sort = null, $language = null): string
    {
        return $this->call('somcp_list_customer_groups', [
            'id_group' => $id_group,
            'name' => $name,
            'show_prices' => $show_prices,
            'reduction_min' => $reduction_min,
            'reduction_max' => $reduction_max,
            'members_min' => $members_min,
            'members_max' => $members_max,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'sort' => $sort,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_email_logs',
        title: 'List the sent e-mails',
        description: 'Lists the e-mails the shop sent, newest first, as the list of Advanced Parameters > E-mail: recipient, template, language, subject, when. Use it to check that order and account e-mails really go out. Only kept while Log Emails is on (log_emails). For the e-mail settings use somcp_get_email_settings, to remove a line somcp_delete_email_log. total_count counts every match: read the next page with offset.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'recipient' => [
                'type' => 'string',
                'description' => 'Lines whose Recipient contains this text.',
            ],
            'template' => [
                'type' => 'string',
                'description' => 'Lines whose Template contains this text, for example order_conf.',
            ],
            'subject' => [
                'type' => 'string',
                'description' => 'Lines whose Subject contains this text.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr: the e-mails sent in it only. A code the shop does not have is refused.',
            ],
            'date_from' => [
                'type' => 'string',
                'description' => 'First day the e-mail was sent, YYYY-MM-DD, included.',
            ],
            'date_to' => [
                'type' => 'string',
                'description' => 'Last day the e-mail was sent, YYYY-MM-DD, included up to 23:59:59.',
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
    public function listEmailLogs($recipient = null, $template = null, $subject = null, $language = null, $date_from = null, $date_to = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_email_logs', [
            'recipient' => $recipient,
            'template' => $template,
            'subject' => $subject,
            'language' => $language,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_stores',
        title: 'List the stores',
        description: 'Lists the stores of Shop Parameters > Contact > Stores, the ones the storefront page of the stores shows, each with every field of its Edit form: name, address, postcode, city, country, state, latitude and longitude, phone, fax, e-mail address, note, whether it is shown, the opening hours of each day and the picture (a download_ref for somcp_download_file). Read only. For the contact addresses of the contact form use somcp_list_contacts.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the translated texts; a code the shop does not have is refused. The shop default language when left out.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Part of the store name, without case, as the Name filter of the list.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'Part of the city, without case, as the City filter of the list.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Part of the Zip/Postal code, without case, as the filter of the list.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Only the stores of this country, its ISO code of 2 letters (for example US), as somcp_list_countries gives it.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'True for the stores shown on the storefront (Enabled), false for the hidden ones.',
            ],
            'sort' => [
                'type' => 'string',
                'enum' => [
                    'id_asc',
                    'id_desc',
                    'name_asc',
                    'name_desc',
                    'city_asc',
                    'city_desc',
                ],
                'description' => 'Order of the results: the sortable columns of the back office list (ID, Name, City), each way. By ID (id_asc) by default, as the screen.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many stores to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listStores($language = null, $name = null, $city = null, $postcode = null, $country = null, $active = null, $sort = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_stores', [
            'language' => $language,
            'name' => $name,
            'city' => $city,
            'postcode' => $postcode,
            'country' => $country,
            'active' => $active,
            'sort' => $sort,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_titles',
        title: 'List the social titles',
        description: 'Lists the social titles of Shop Parameters > Customer Settings, tab Titles: the name in each language, the gender it stands for (male, female or other) and its image. The id_gender is the one somcp_create_customer and somcp_update_customer take. Read only. For the title of one customer use somcp_get_customer, for the customer settings somcp_get_customer_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for name; names holds every language. A code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listTitles($language = null): string
    {
        return $this->call('somcp_list_titles', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_search_customers',
        title: 'Search customers',
        description: 'Finds customers of this shop, as the list of Customers > Customers with its filters, newest registration first: one short line each with name, email, company, default group, sales, status, registration and last visit. Only the customers registered on this shop, even in a multistore that shares them. total_count gives all the matches: read the next page with offset rather than concluding from one page. No address, phone or birthday here: read one customer with somcp_get_customer, their orders with somcp_search_orders and customer_email.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'query' => [
                'type' => 'string',
                'description' => 'Words matched against the first name, last name, email and, in B2B mode, company; each word must be found in one of them: "doe pub@" finds John DOE.',
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Exact email address of the customer.',
            ],
            'id_default_group' => [
                'type' => 'integer',
                'description' => 'Default group of the customer, as the Group filter of the list (id_default_group of an earlier answer).',
            ],
            'id_group' => [
                'type' => 'integer',
                'description' => 'Members of a group (somcp_list_customer_groups), any default group, as its View page. Its members_count also counts the shops sharing customers.',
            ],
            'id_gender' => [
                'type' => 'integer',
                'description' => 'Social title, as the Social title filter of the list.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for enabled accounts only, false for disabled ones only. Both when left out.',
            ],
            'newsletter' => [
                'type' => 'boolean',
                'description' => 'true for the customers subscribed to the newsletter, false for the others. Both when left out.',
            ],
            'partner_offers' => [
                'type' => 'boolean',
                'description' => 'true for the customers who accepted partner offers, false for the others. Both when left out.',
            ],
            'is_guest' => [
                'type' => 'boolean',
                'description' => 'false for registered accounts only, true for guest accounts only. Both when left out.',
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
                'enum' => [
                    'date_add',
                    'last_visit',
                    'sales',
                    'lastname',
                    'id_customer',
                ],
                'description' => 'What to order by: date_add (registration, the default), last_visit, sales, lastname or id_customer.',
            ],
            'order' => [
                'type' => 'string',
                'enum' => [
                    'desc',
                    'asc',
                ],
                'description' => 'desc (the default) or asc.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the social title and group names; a code the shop does not have is refused. The shop default language when left out.',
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
    ])]
    public function searchCustomers($query = null, $email = null, $id_default_group = null, $id_group = null, $id_gender = null, $active = null, $newsletter = null, $partner_offers = null, $is_guest = null, $date_from = null, $date_to = null, $sort = null, $order = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_search_customers', [
            'query' => $query,
            'email' => $email,
            'id_default_group' => $id_default_group,
            'id_group' => $id_group,
            'id_gender' => $id_gender,
            'active' => $active,
            'newsletter' => $newsletter,
            'partner_offers' => $partner_offers,
            'is_guest' => $is_guest,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'sort' => $sort,
            'order' => $order,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_contact',
        title: 'Change a contact',
        description: 'Changes a contact of Shop Parameters > Contact, as Edit then Save: its title per language, its address, whether its messages are kept in Customer Service, its description. Only the fields given change, a language left out keeping its text; an item of somcp_list_contacts given back as it is changes nothing. To choose which contact receives the customers\' messages use somcp_update_email_settings (send_emails_to); to add one use somcp_create_contact.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_contact' => [
                'type' => 'integer',
                'description' => 'The contact to change, from somcp_list_contacts.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Title, the name the contact form of the storefront shows, 255 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Email address: the messages sent to this contact go there. Empty: none.',
            ],
            'customer_service' => [
                'type' => 'boolean',
                'description' => 'Save messages?: whether its messages are kept in Customer Service. false by default, as in the form.',
            ],
            'description' => [
                'type' => 'object',
                'description' => 'Description shown on the contact form, without HTML tags. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'used_for_customer_messages' => [
                'type' => 'boolean',
                'description' => 'Read by somcp_list_contacts: taken only as the list gives it, so an item can be given back whole. To choose the receiver of the messages use somcp_update_email_settings (send_emails_to).',
            ],
        ],
        'additionalProperties' => false,
        'required' => [
            'id_contact',
        ],
    ])]
    public function updateContact($id_contact = null, $languages = null, $name = null, $email = null, $customer_service = null, $description = null, $used_for_customer_messages = null): string
    {
        return $this->call('somcp_update_contact', [
            'id_contact' => $id_contact,
            'languages' => $languages,
            'name' => $name,
            'email' => $email,
            'customer_service' => $customer_service,
            'description' => $description,
            'used_for_customer_messages' => $used_for_customer_messages,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_contact_details',
        title: 'Change the contact details of the shop',
        description: 'Changes the card Contact details of Shop Parameters > Contact > Stores, as its Save: the shop\'s own name, e-mail address, registration number, address, country, state, phone and fax, which the e-mails, the invoices and the page titles print. Only the fields given change; the contact_details of somcp_get_contact_details can be given back whole. The shop e-mail is the sender of the shop\'s e-mails. A saved country or state cannot be emptied, as on the screen.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'contact_details' => [
                'type' => 'object',
                'description' => 'The fields of somcp_get_contact_details, every one optional.',
                'properties' => [
                    'shop_name' => [
                        'type' => 'string',
                        'description' => 'Store name, required: up to 255 characters, without < > = { }.',
                    ],
                    'shop_email' => [
                        'type' => 'string',
                        'description' => 'Shop email, required: the sender of the shop\'s e-mails.',
                    ],
                    'registration_number' => [
                        'type' => 'string',
                        'description' => 'Registration number, may be empty.',
                    ],
                    'address1' => [
                        'type' => 'string',
                        'description' => 'Shop address line 1, may be empty.',
                    ],
                    'address2' => [
                        'type' => 'string',
                        'description' => 'Shop address line 2, may be empty.',
                    ],
                    'postcode' => [
                        'type' => 'string',
                        'description' => 'Zip/Postal code, may be empty.',
                    ],
                    'city' => [
                        'type' => 'string',
                        'description' => 'City, may be empty.',
                    ],
                    'country' => [
                        'type' => [
                            'string',
                            'null',
                        ],
                        'description' => 'Country, its ISO code of 2 letters (for example US), as somcp_list_countries gives it.',
                    ],
                    'state' => [
                        'type' => [
                            'string',
                            'null',
                        ],
                        'description' => 'State, the ISO code of an enabled state of the country (for example FL), as somcp_list_states gives it; required when the country has states.',
                    ],
                    'id_country' => [
                        'type' => [
                            'integer',
                            'null',
                        ],
                        'description' => 'Read only: the identifier of country, accepted as read.',
                    ],
                    'country_name' => [
                        'type' => [
                            'string',
                            'null',
                        ],
                        'description' => 'Read only: the name of country, accepted as read.',
                    ],
                    'id_state' => [
                        'type' => [
                            'integer',
                            'null',
                        ],
                        'description' => 'Read only: the identifier of state, accepted as read.',
                    ],
                    'state_name' => [
                        'type' => [
                            'string',
                            'null',
                        ],
                        'description' => 'Read only: the name of state, accepted as read.',
                    ],
                    'phone' => [
                        'type' => 'string',
                        'description' => 'Phone, may be empty.',
                    ],
                    'fax' => [
                        'type' => 'string',
                        'description' => 'Fax, may be empty.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'required' => [
            'contact_details',
        ],
        'additionalProperties' => false,
    ])]
    public function updateContactDetails($contact_details = null): string
    {
        return $this->call('somcp_update_contact_details', [
            'contact_details' => $contact_details,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_customer',
        title: 'Change a customer',
        description: 'Changes one customer account, as Customers > Customers > Edit, with the private note and, when B2B mode is on, the B2B fields. id_customer comes from somcp_search_customers; fields take the names somcp_get_customer returns. Every value is the merchant\'s: ask for it, never invent it. The password is never written, and a guest account stays a guest. The answer gives each field changed with its old and new value. To create an account use somcp_create_customer. One customer per call. Not to be retried: if the answer is lost, read somcp_get_customer before anything else.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_customer' => [
                'type' => 'integer',
                'description' => 'Identifier of the customer, from somcp_search_customers.',
            ],
            'firstname' => [
                'type' => 'string',
                'description' => 'First name: letters, spaces and dots only. Left out: unchanged.',
            ],
            'lastname' => [
                'type' => 'string',
                'description' => 'Last name: letters, spaces and dots only. Left out: unchanged.',
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Email. Refused when another registered account of this shop already uses it. Left out: unchanged.',
            ],
            'id_gender' => [
                'type' => 'integer',
                'description' => 'Social title, by its id_gender from somcp_list_titles; 0 clears it (an identifier the shop does not have is refused with the list of its social titles). Left out: unchanged.',
            ],
            'birthday' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'Birthday, YYYY-MM-DD, in the past; null clears it. Left out: unchanged.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Enabled: the customer can log in. Left out: unchanged.',
            ],
            'partner_offers' => [
                'type' => 'boolean',
                'description' => 'Partner offers. Left out: unchanged.',
            ],
            'newsletter' => [
                'type' => 'boolean',
                'description' => 'Newsletter subscription. Left out: unchanged.',
            ],
            'group_ids' => [
                'type' => 'array',
                'items' => [
                    'type' => 'integer',
                ],
                'description' => 'Group access: the full list of the customer\'s id_group after the change, not the groups to add, each from somcp_list_customer_groups. Left out: unchanged.',
            ],
            'id_default_group' => [
                'type' => 'integer',
                'description' => 'Default customer group (an id_group from somcp_list_customer_groups), which must be one of the customer\'s groups after the change. Left out: unchanged.',
            ],
            'private_note' => [
                'type' => 'string',
                'description' => 'The private note of the customer page, only seen in the back office; an empty string clears it. Left out: unchanged.',
            ],
            'company' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. Company. Left out: unchanged.',
            ],
            'siret' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. SIRET number, 14 digits. Left out: unchanged.',
            ],
            'ape' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. APE code, for example 4711D. Left out: unchanged.',
            ],
            'website' => [
                'type' => 'string',
                'description' => 'B2B, only when B2B mode is on. Website address. Left out: unchanged.',
            ],
            'allowed_outstanding_amount' => [
                'type' => 'number',
                'description' => 'B2B, only when B2B mode is on. Allowed outstanding amount, in the shop\'s default currency. Left out: unchanged.',
            ],
            'max_payment_days' => [
                'type' => 'integer',
                'description' => 'B2B, only when B2B mode is on. Maximum number of payment days. Left out: unchanged.',
            ],
            'id_risk' => [
                'type' => 'integer',
                'description' => 'B2B, only when B2B mode is on. Risk rating: 1 None, 2 Low, 3 Medium, 4 High on a standard shop. Left out: unchanged.',
            ],
        ],
        'required' => [
            'id_customer',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCustomer($id_customer = null, $firstname = null, $lastname = null, $email = null, $id_gender = null, $birthday = null, $active = null, $partner_offers = null, $newsletter = null, $group_ids = null, $id_default_group = null, $private_note = null, $company = null, $siret = null, $ape = null, $website = null, $allowed_outstanding_amount = null, $max_payment_days = null, $id_risk = null): string
    {
        return $this->call('somcp_update_customer', [
            'id_customer' => $id_customer,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
            'id_gender' => $id_gender,
            'birthday' => $birthday,
            'active' => $active,
            'partner_offers' => $partner_offers,
            'newsletter' => $newsletter,
            'group_ids' => $group_ids,
            'id_default_group' => $id_default_group,
            'private_note' => $private_note,
            'company' => $company,
            'siret' => $siret,
            'ape' => $ape,
            'website' => $website,
            'allowed_outstanding_amount' => $allowed_outstanding_amount,
            'max_payment_days' => $max_payment_days,
            'id_risk' => $id_risk,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_customer_group',
        title: 'Change a customer group',
        description: 'Changes a customer group of Shop Parameters > Customer Settings > Groups, as Edit then Save: its name per language, its Discount, its Price display method and Show prices. Only the fields given change, a language left out keeping its text; the group of somcp_get_customer_group given back as it is changes nothing. Category discount takes the whole list, as the form saves it. Authorized modules take the whole list of the modules set to Yes, as the form saves it. For the groups of one customer use somcp_update_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_group' => [
                'type' => 'integer',
                'description' => 'The group to change, from somcp_list_customer_groups.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. A name given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Name, 32 characters at most, without < > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'names' => [
                'type' => 'object',
                'description' => 'The name in every language, as somcp_get_customer_group answers it: taken as name for the languages being filled.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'reduction' => [
                'type' => 'number',
                'description' => 'Discount, in percent as shown (5 for 5 %), from 0 to 100, 2 decimals at most: applied to every product for the members of the group.',
            ],
            'price_display_method' => [
                'type' => 'string',
                'enum' => [
                    'tax_excluded',
                    'tax_included',
                ],
                'description' => 'Price display method: how prices are shown in the order summary for this group.',
            ],
            'show_prices' => [
                'type' => 'boolean',
                'description' => 'Show prices: whether the members of the group see prices.',
            ],
            'members_count' => [
                'type' => 'integer',
                'description' => 'Read by somcp_get_customer_group: taken only as the read gives it, so the group can be given back whole. Read only.',
            ],
            'date_add' => [
                'type' => 'string',
                'description' => 'Read by somcp_get_customer_group: taken only as the read gives it, so the group can be given back whole. Read only.',
            ],
            'default_for' => [
                'type' => 'array',
                'description' => 'Read by somcp_get_customer_group: taken only as the read gives it, so the group can be given back whole. Chosen in Default groups options.',
            ],
            'category_discounts' => [
                'type' => 'array',
                'description' => 'Category discount: the whole list, replacing the rows; [] removes them. id_category from somcp_list_categories, reduction in percent (0 to 100), as somcp_get_customer_group reads it.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id_category' => [
                            'type' => 'integer',
                        ],
                        'reduction' => [
                            'type' => 'number',
                        ],
                        'category' => [
                            'type' => [
                                'string',
                                'null',
                            ],
                        ],
                    ],
                    'required' => [
                        'id_category',
                        'reduction',
                    ],
                ],
            ],
            'authorized_modules' => [
                'type' => 'array',
                'description' => 'Authorized modules: the whole list set to Yes, by technical name of somcp_list_modules, as somcp_get_customer_group reads it; every installed module left out is set to No.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'unauthorized_modules' => [
                'type' => 'array',
                'description' => 'Read by somcp_get_customer_group: taken only when it is exactly the installed modules left out of authorized_modules, so the group can be given back whole.',
                'items' => [
                    'type' => 'string',
                ],
            ],
        ],
        'required' => [
            'id_group',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCustomerGroup($id_group = null, $languages = null, $name = null, $names = null, $reduction = null, $price_display_method = null, $show_prices = null, $members_count = null, $date_add = null, $default_for = null, $category_discounts = null, $authorized_modules = null, $unauthorized_modules = null): string
    {
        return $this->call('somcp_update_customer_group', [
            'id_group' => $id_group,
            'languages' => $languages,
            'name' => $name,
            'names' => $names,
            'reduction' => $reduction,
            'price_display_method' => $price_display_method,
            'show_prices' => $show_prices,
            'members_count' => $members_count,
            'date_add' => $date_add,
            'default_for' => $default_for,
            'category_discounts' => $category_discounts,
            'authorized_modules' => $authorized_modules,
            'unauthorized_modules' => $unauthorized_modules,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_customer_settings',
        title: 'Change the customer settings',
        description: 'Changes Shop Parameters > Customer Settings, as the Save of its General card: re-display of the cart at login, the e-mail after registration, the password reset delay, B2B mode, the birth date field and partner offers. Only the fields given change; the answer of somcp_get_customer_settings can be given back. B2B mode also shows or hides the page of B2B outstanding amounts. For one customer use somcp_update_customer. Show the merchant the change first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'redisplay_cart_at_login' => [
                'type' => 'boolean',
                'description' => 'Re-display cart at login: a customer who logs in finds the content of their last cart.',
            ],
            'send_email_after_registration' => [
                'type' => 'boolean',
                'description' => 'Send an email with a summary of the account information after registration.',
            ],
            'password_reset_delay_minutes' => [
                'type' => 'integer',
                'description' => 'Minimum time between two requests for a password reset, in minutes, 0 or more.',
            ],
            'b2b_mode' => [
                'type' => 'boolean',
                'description' => 'Enable B2B mode: the company fields of an account and the page of B2B outstanding amounts.',
            ],
            'ask_for_birth_date' => [
                'type' => 'boolean',
                'description' => 'Display the birth date field.',
            ],
            'partner_offers' => [
                'type' => 'boolean',
                'description' => 'Display the optional check box for partner offers.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateCustomerSettings($redisplay_cart_at_login = null, $send_email_after_registration = null, $password_reset_delay_minutes = null, $b2b_mode = null, $ask_for_birth_date = null, $partner_offers = null): string
    {
        return $this->call('somcp_update_customer_settings', [
            'redisplay_cart_at_login' => $redisplay_cart_at_login,
            'send_email_after_registration' => $send_email_after_registration,
            'password_reset_delay_minutes' => $password_reset_delay_minutes,
            'b2b_mode' => $b2b_mode,
            'ask_for_birth_date' => $ask_for_birth_date,
            'partner_offers' => $partner_offers,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_default_groups',
        title: 'Change the default customer groups',
        description: 'Changes the Default groups options of Shop Parameters > Customer Settings > Groups, as its Save: visitors_group, guests_group, customers_group, each an id_group of somcp_list_customer_groups, which answers default_for. Only the fields given change; one group may hold several roles. The prices and discounts a visitor, a guest or a new customer sees follow the group chosen. To change a group itself use somcp_update_customer_group.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'visitors_group' => [
                'type' => 'integer',
                'description' => 'Visitors group: the group of the visitors who are not logged in, an id_group of somcp_list_customer_groups.',
            ],
            'guests_group' => [
                'type' => 'integer',
                'description' => 'Guests group: the group of the customers who order as guests, an id_group of somcp_list_customer_groups.',
            ],
            'customers_group' => [
                'type' => 'integer',
                'description' => 'Customers group: the group of the customers who register, an id_group of somcp_list_customer_groups.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateDefaultGroups($visitors_group = null, $guests_group = null, $customers_group = null): string
    {
        return $this->call('somcp_update_default_groups', [
            'visitors_group' => $visitors_group,
            'guests_group' => $guests_group,
            'customers_group' => $customers_group,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_store',
        title: 'Change a store',
        description: 'Changes a store of Shop Parameters > Contact > Stores, as Edit then Save, or switches it on or off as the Enabled switch: name, address, country and state by ISO code, coordinates, phone, e-mail, note, opening hours, picture. Only the fields given change; an item of somcp_list_stores given back whole changes nothing. To add a store use somcp_create_store; for the address of the shop itself somcp_update_contact_details.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_store' => [
                'type' => 'integer',
                'description' => 'The store to change, from somcp_list_stores.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Name, 255 characters at most. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'address1' => [
                'type' => 'object',
                'description' => 'Address, 255 characters at most. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'address2' => [
                'type' => 'object',
                'description' => 'Address (2), may be empty. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'note' => [
                'type' => 'object',
                'description' => 'Note, may be empty. One text per language being filled, keyed by ISO code: {"en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'hours' => [
                'type' => 'object',
                'description' => 'Opening hours as somcp_list_stores answers them: monday to sunday, each a list of texts; a day left out is closed. For every language filled, or one week per ISO code.',
            ],
            'postcode' => [
                'type' => 'string',
                'description' => 'Zip/Postal code, in the format of the country, 12 characters at most.',
            ],
            'city' => [
                'type' => 'string',
                'description' => 'City, 64 characters at most.',
            ],
            'country' => [
                'type' => 'string',
                'description' => 'Country, its ISO code of 2 letters (for example US), as somcp_list_countries gives it.',
            ],
            'state' => [
                'type' => 'string',
                'description' => 'State, its ISO code (for example FL), as somcp_list_states gives it; required when the country has states, refused when it has none.',
            ],
            'latitude' => [
                'type' => 'number',
                'description' => 'Latitude, required and not 0, kept to 8 decimals.',
            ],
            'longitude' => [
                'type' => 'number',
                'description' => 'Longitude, required and not 0, kept to 8 decimals.',
            ],
            'phone' => [
                'type' => 'string',
                'description' => 'Phone, may be empty.',
            ],
            'fax' => [
                'type' => 'string',
                'description' => 'Fax, may be empty.',
            ],
            'email' => [
                'type' => 'string',
                'description' => 'Email address, may be empty.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Active: whether the storefront page of the stores shows it, as the Enabled switch of the list.',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Picture: the storefront picture of the store. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the picture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the picture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the picture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'id_country' => [
                'description' => 'Read by somcp_list_stores: taken only as the list gives it, so an item can be given back whole.',
            ],
            'id_state' => [
                'description' => 'Read by somcp_list_stores: taken only as the list gives it, so an item can be given back whole.',
            ],
            'country_name' => [
                'description' => 'Read by somcp_list_stores: taken only as the list gives it, so an item can be given back whole.',
            ],
            'state_name' => [
                'description' => 'Read by somcp_list_stores: taken only as the list gives it, so an item can be given back whole.',
            ],
            'date_add' => [
                'description' => 'Read by somcp_list_stores: taken only as the list gives it, so an item can be given back whole.',
            ],
            'date_upd' => [
                'description' => 'Read by somcp_list_stores: taken only as the list gives it, so an item can be given back whole.',
            ],
        ],
        'additionalProperties' => false,
        'required' => [
            'id_store',
        ],
    ])]
    public function updateStore($id_store = null, $languages = null, $name = null, $address1 = null, $address2 = null, $note = null, $hours = null, $postcode = null, $city = null, $country = null, $state = null, $latitude = null, $longitude = null, $phone = null, $fax = null, $email = null, $active = null, $image = null, $id_country = null, $id_state = null, $country_name = null, $state_name = null, $date_add = null, $date_upd = null): string
    {
        return $this->call('somcp_update_store', [
            'id_store' => $id_store,
            'languages' => $languages,
            'name' => $name,
            'address1' => $address1,
            'address2' => $address2,
            'note' => $note,
            'hours' => $hours,
            'postcode' => $postcode,
            'city' => $city,
            'country' => $country,
            'state' => $state,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'phone' => $phone,
            'fax' => $fax,
            'email' => $email,
            'active' => $active,
            'image' => $image,
            'id_country' => $id_country,
            'id_state' => $id_state,
            'country_name' => $country_name,
            'state_name' => $state_name,
            'date_add' => $date_add,
            'date_upd' => $date_upd,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_title',
        title: 'Change a social title',
        description: 'Changes a social title of Shop Parameters > Customer Settings, tab Titles, as Edit then Save: its name per language, the gender it stands for, its image. Only the fields given change, a language left out keeping its name; an item of somcp_list_titles given back as it is changes nothing. An image can be replaced, not removed. To add a title use somcp_create_title, for the title of one customer somcp_update_customer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'customers']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_gender' => [
                'type' => 'integer',
                'description' => 'The social title to change, from somcp_list_titles.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'name' => [
                'type' => 'object',
                'description' => 'Social title, for example Dr., 20 characters at most, without < > ; = # { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'gender' => [
                'type' => 'string',
                'enum' => [
                    'male',
                    'female',
                    'other',
                ],
                'description' => 'Gender the title stands for: male, female or other (Neutral on 8.0).',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Image shown beside the title: a new picture, which replaces the current one. The download_ref somcp_list_titles answered is no change. Cannot be removed, only replaced.',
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
            'image_width' => [
                'type' => 'integer',
                'description' => 'Image width in pixels, 0 or more, only with image. 16 when left out, as the form shows. The image is resized only when width and height are both above 0, otherwise kept at its own size.',
            ],
            'image_height' => [
                'type' => 'integer',
                'description' => 'Image height in pixels, 0 or more, only with image. 16 when left out, as the form shows. The image is resized only when width and height are both above 0, otherwise kept at its own size.',
            ],
            'names' => [
                'type' => 'object',
                'description' => 'The name in every language, as somcp_list_titles answers it: taken as name.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
        ],
        'additionalProperties' => false,
        'required' => [
            'id_gender',
        ],
    ])]
    public function updateTitle($id_gender = null, $languages = null, $name = null, $gender = null, $image = null, $image_width = null, $image_height = null, $names = null): string
    {
        return $this->call('somcp_update_title', [
            'id_gender' => $id_gender,
            'languages' => $languages,
            'name' => $name,
            'gender' => $gender,
            'image' => $image,
            'image_width' => $image_width,
            'image_height' => $image_height,
            'names' => $names,
        ]);
    }
}

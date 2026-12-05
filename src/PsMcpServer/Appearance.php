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
 * The appearance tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Appearance extends Tools
{
    #[PsMcpTool(
        name: 'somcp_add_menu_link',
        title: 'Add a main menu entry',
        description: 'Adds one entry to the storefront\'s main menu, as Add then Save in the Menu Top Link panel of the Main menu module (ps_mainmenu), at the end or at a given position. type says what it points to; give the matching id_* from the list tool its field names, none for all_brands and all_suppliers. For type link without id_link it creates the custom link from label and url. An entry already in the menu is refused; a custom link once created is changed with somcp_update_menu_link, the menu read with somcp_list_menu_links. One entry per call. Do not retry on a lost answer: read somcp_list_menu_links.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'type' => [
                'type' => 'string',
                'enum' => [
                    'category',
                    'product',
                    'cms_page',
                    'cms_category',
                    'all_brands',
                    'brand',
                    'all_suppliers',
                    'supplier',
                    'link',
                    'shop',
                ],
                'description' => 'What the entry points to, the type of entries[] of somcp_list_menu_links.',
            ],
            'id_category' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type category: the category, from somcp_list_categories.',
            ],
            'id_product' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type product: the product, from somcp_search_products.',
            ],
            'id_cms' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type cms_page: the CMS page, from somcp_list_cms_pages.',
            ],
            'id_cms_category' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type cms_category: the CMS category, from somcp_list_cms_pages.',
            ],
            'id_manufacturer' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type brand: the brand, from somcp_list_manufacturers.',
            ],
            'id_supplier' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type supplier: the supplier, from somcp_list_suppliers.',
            ],
            'id_link' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type link: an existing custom link, id_link of custom_links of somcp_list_menu_links. Leave out to create a new one from label and url.',
            ],
            'id_shop' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'type shop: the shop, on a multistore installation, from somcp_list_shops.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'New custom link only: ISO codes of the languages filled, among the shop\'s active languages; all of them when left out. A language left out takes the text of the default one.',
            ],
            'label' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'New custom link only, required: the text of the menu entry, keyed by ISO code, for example {"en": "Sale", "fr": "Soldes"}. 128 characters at most.',
            ],
            'url' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'New custom link only, required: the address, keyed by ISO code like label; an absolute http or https address, or a path starting with /. 128 characters at most.',
            ],
            'new_window' => [
                'type' => 'boolean',
                'description' => 'New custom link only: true to open it in a new window. false when left out.',
            ],
            'position' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'Where the entry goes, 1 for the first, as position in somcp_list_menu_links. At the end when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages: the language a plain label and url are written in, and of the answer. The shop default language when left out.',
            ],
        ],
        'required' => [
            'type',
        ],
        'additionalProperties' => false,
    ])]
    public function addMenuLink($type = null, $id_category = null, $id_product = null, $id_cms = null, $id_cms_category = null, $id_manufacturer = null, $id_supplier = null, $id_link = null, $id_shop = null, $languages = null, $label = null, $url = null, $new_window = null, $position = null, $language = null): string
    {
        return $this->call('somcp_add_menu_link', [
            'type' => $type,
            'id_category' => $id_category,
            'id_product' => $id_product,
            'id_cms' => $id_cms,
            'id_cms_category' => $id_cms_category,
            'id_manufacturer' => $id_manufacturer,
            'id_supplier' => $id_supplier,
            'id_link' => $id_link,
            'id_shop' => $id_shop,
            'languages' => $languages,
            'label' => $label,
            'url' => $url,
            'new_window' => $new_window,
            'position' => $position,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_child_theme',
        title: 'Create a child theme',
        description: 'Creates a child theme of Classic or Hummingbird: it takes every template, image and script of its parent, and its own stylesheet is loaded over the parent\'s. The child is created, not used: the shop keeps its theme until somcp_use_theme puts it in place. parent comes from somcp_get_theme. Say which theme is copied and under which name before calling. Not to be retried: a second call answers that the name exists, and somcp_get_theme lists the child. No other theme is ever written.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'parent' => [
                'type' => 'string',
                'description' => 'The theme to extend, classic or hummingbird, its name as somcp_get_theme gives it; it must be installed on the shop.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'The technical name of the child, also its folder: lower-case letters, digits, - and _, 64 characters at most, for example classic-child. A name an installed theme has is refused.',
            ],
            'display_name' => [
                'type' => 'string',
                'description' => 'The name shown on the card of Design > Theme & Logo, 1 to 64 characters. The parent\'s name followed by " child" when left out.',
            ],
        ],
        'required' => [
            'parent',
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createChildTheme($parent = null, $name = null, $display_name = null): string
    {
        return $this->call('somcp_create_child_theme', [
            'parent' => $parent,
            'name' => $name,
            'display_name' => $display_name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_link_block',
        title: 'Add a link block',
        description: 'Adds a link block to Design > Link List (ps_linklist, the footer links of Classic and Hummingbird), as New block then Save: name per language, hook by name, CMS pages, product pages, static pages, categories and custom links (title and URL per language). A language left out takes the default language\'s. A block of somcp_list_link_blocks is taken as it is. Changes the storefront at once: show the merchant the block and ask before calling. Not replayable: each call adds a block; to change a block use somcp_update_link_block.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. Name of the block, 40 characters at most, per ISO code, or one text with language. A language left out takes the default language\'s.',
            ],
            'hook' => [
                'type' => 'string',
                'description' => 'Hook: a display hook by name, such as displayFooter, as somcp_list_link_blocks answers it.',
            ],
            'cms' => [
                'type' => 'array',
                'description' => 'Content pages: id_cms values from somcp_list_cms_pages, or the cms entries of the read.',
                'items' => [
                    'type' => [
                        'integer',
                        'object',
                    ],
                ],
            ],
            'product_pages' => [
                'type' => 'array',
                'description' => 'Product pages: among prices-drop, new-products, best-sales, or the entries of the read.',
                'items' => [
                    'type' => [
                        'string',
                        'object',
                    ],
                ],
            ],
            'static_pages' => [
                'type' => 'array',
                'description' => 'Static content: among contact, sitemap, stores, authentication, my-account, and registration on PrestaShop 9, or the entries of the read.',
                'items' => [
                    'type' => [
                        'string',
                        'object',
                    ],
                ],
            ],
            'categories' => [
                'type' => 'array',
                'description' => 'Categories: id_category values from somcp_list_categories, or the entries of the read.',
                'items' => [
                    'type' => [
                        'integer',
                        'object',
                    ],
                ],
            ],
            'custom_links' => [
                'type' => 'array',
                'description' => 'Merchant. Custom content: each {"title", "url"}, each a text per ISO code or one text with language, both required in the default language.',
                'items' => [
                    'type' => 'object',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in. The shop default when left out.',
            ],
            'id_link_block' => [
                'description' => 'As somcp_list_link_blocks returns it: not taken here, the shop gives it.',
            ],
            'id_hook' => [
                'description' => 'As somcp_list_link_blocks returns it: not taken here, the shop gives it.',
            ],
            'position' => [
                'description' => 'As somcp_list_link_blocks returns it: not taken here, the shop gives it.',
            ],
        ],
        'required' => [
            'name',
            'hook',
        ],
        'additionalProperties' => false,
    ])]
    public function createLinkBlock($name = null, $hook = null, $cms = null, $product_pages = null, $static_pages = null, $categories = null, $custom_links = null, $language = null, $id_link_block = null, $id_hook = null, $position = null): string
    {
        return $this->call('somcp_create_link_block', [
            'name' => $name,
            'hook' => $hook,
            'cms' => $cms,
            'product_pages' => $product_pages,
            'static_pages' => $static_pages,
            'categories' => $categories,
            'custom_links' => $custom_links,
            'language' => $language,
            'id_link_block' => $id_link_block,
            'id_hook' => $id_hook,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_reassurance_block',
        title: 'Add a reassurance block',
        description: 'Adds a block to the Customer Reassurance module (blockreassurance), shown on product and cart pages, as its Block Content form: an icon of the module or an Image by url or upload_ref (JPEG, PNG or GIF), Title and Description per language, Redirection (none, cms or url), deactivated unless active is true, after the other blocks. Show the merchant the texts and the picture and ask before calling. Not replayable: each call adds a block.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'icon' => [
                'type' => 'string',
                'description' => 'An icon of the module, one of icons in somcp_list_reassurance_blocks, such as pack2/carrier. Give icon or image, not both.',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Merchant. Own picture, not with icon. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the block picture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the block picture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the block picture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Title, plain text of 100 characters at most, required in the shop default language, per ISO code, or one text with language.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Description, plain text of 100 characters at most, per ISO code, or one text with language.',
            ],
            'link_type' => [
                'type' => 'string',
                'enum' => [
                    'none',
                    'cms',
                    'url',
                ],
                'description' => 'Redirection: none (default), cms (a CMS page, id_cms) or url (an address, url).',
            ],
            'id_cms' => [
                'type' => 'integer',
                'description' => 'With link_type cms: the CMS page, the id_cms of somcp_list_cms_pages.',
            ],
            'url' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. With link_type url: the URL, 255 characters at most, per ISO code, or one text with language.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to show it on the storefront. false when left out, as the module adds a block.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others get empty texts.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in, written alone when languages is left out.',
            ],
            'id_block' => [
                'description' => 'As somcp_list_reassurance_blocks returns it: not taken here, the shop gives it.',
            ],
            'position' => [
                'description' => 'As somcp_list_reassurance_blocks returns it: not taken here, the shop gives it.',
            ],
            'image_width' => [
                'description' => 'As somcp_list_reassurance_blocks returns it: not taken here, the shop gives it.',
            ],
            'image_height' => [
                'description' => 'As somcp_list_reassurance_blocks returns it: not taken here, the shop gives it.',
            ],
        ],
        'required' => [
            'title',
        ],
        'additionalProperties' => false,
    ])]
    public function createReassuranceBlock($icon = null, $image = null, $title = null, $description = null, $link_type = null, $id_cms = null, $url = null, $active = null, $languages = null, $language = null, $id_block = null, $position = null, $image_width = null, $image_height = null): string
    {
        return $this->call('somcp_create_reassurance_block', [
            'icon' => $icon,
            'image' => $image,
            'title' => $title,
            'description' => $description,
            'link_type' => $link_type,
            'id_cms' => $id_cms,
            'url' => $url,
            'active' => $active,
            'languages' => $languages,
            'language' => $language,
            'id_block' => $id_block,
            'position' => $position,
            'image_width' => $image_width,
            'image_height' => $image_height,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_slide',
        title: 'Add a home page slide',
        description: 'Adds a slide to the Image slider module (ps_imageslider), the home page carousel, as Add new then Save on its configuration page: Image by url or upload_ref (JPEG, PNG or GIF), Title, Target URL, Caption, Description per language, and Enabled (false by default), after the other slides. A picture per language: somcp_update_slide after. Show the merchant the picture and the texts and ask before calling. Not replayable: each call adds a slide.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'image' => [
                'type' => 'object',
                'description' => 'Merchant. The Image, one picture for every language written. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the slide picture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the slide picture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the slide picture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Title, plain text of 255 characters at most, per ISO code, or one text with language.',
            ],
            'url' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Target URL, 255 characters at most, per ISO code, or one text with language.',
            ],
            'legend' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Caption, plain text of 255 characters at most, per ISO code, or one text with language.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Description, rich text of 4000 characters at most, per ISO code, or one text with language.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Enabled: true to show it on the home page. false when left out, as Add new shows it.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others get empty texts and no picture.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in, written alone when languages is left out.',
            ],
            'id_slide' => [
                'description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.',
            ],
            'position' => [
                'description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.',
            ],
            'url_used' => [
                'description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.',
            ],
            'image_width' => [
                'description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.',
            ],
            'image_height' => [
                'description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.',
            ],
            'shared' => [
                'description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.',
            ],
        ],
        'required' => [
            'image',
        ],
        'additionalProperties' => false,
    ])]
    public function createSlide($image = null, $title = null, $url = null, $legend = null, $description = null, $active = null, $languages = null, $language = null, $id_slide = null, $position = null, $url_used = null, $image_width = null, $image_height = null, $shared = null): string
    {
        return $this->call('somcp_create_slide', [
            'image' => $image,
            'title' => $title,
            'url' => $url,
            'legend' => $legend,
            'description' => $description,
            'active' => $active,
            'languages' => $languages,
            'language' => $language,
            'id_slide' => $id_slide,
            'position' => $position,
            'url_used' => $url_used,
            'image_width' => $image_width,
            'image_height' => $image_height,
            'shared' => $shared,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_link_block',
        title: 'Delete a link block',
        description: 'Deletes one link block of Design > Link List (the ps_linklist module, the footer link columns), as Delete on its row: the block and its names. id_link_block comes from somcp_list_link_blocks: never guess one. A block other shops show too is only removed from this shop, and still_shown_by_shops says how many keep it. Cannot be undone: show the merchant the block and ask before calling. Not replayable: called again, the block is unknown.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_link_block' => [
                'type' => 'integer',
                'description' => 'The block, the id_link_block of somcp_list_link_blocks.',
            ],
        ],
        'required' => [
            'id_link_block',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteLinkBlock($id_link_block = null): string
    {
        return $this->call('somcp_delete_link_block', [
            'id_link_block' => $id_link_block,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_reassurance_block',
        title: 'Delete a reassurance block',
        description: 'Deletes one block of the Customer Reassurance module (blockreassurance), the blocks of the product and cart pages, as Delete on its Block Content panel: the block, its texts and its uploaded picture; the other blocks keep their positions. id_block comes from somcp_list_reassurance_blocks: never guess one. Refused when the installation has several shops, which all show the same blocks. Cannot be undone: show the merchant the block and ask before calling. Not replayable: called again, the block is unknown.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_block' => [
                'type' => 'integer',
                'description' => 'The block, the id_block of somcp_list_reassurance_blocks.',
            ],
        ],
        'required' => [
            'id_block',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteReassuranceBlock($id_block = null): string
    {
        return $this->call('somcp_delete_reassurance_block', [
            'id_block' => $id_block,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_slide',
        title: 'Delete a home page slide',
        description: 'Deletes one slide of the Image slider module (ps_imageslider), the carousel at the top of the home page, as Delete on its Slides list: the slide, its texts and its uploaded pictures; the slides after it move up one position. id_slide comes from somcp_list_slides: never guess one. A slide another shop shows too is refused. Cannot be undone: show the merchant the slide and ask before calling. Not replayable: called again, the slide is unknown.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_slide' => [
                'type' => 'integer',
                'description' => 'The slide, the id_slide of somcp_list_slides.',
            ],
        ],
        'required' => [
            'id_slide',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteSlide($id_slide = null): string
    {
        return $this->call('somcp_delete_slide', [
            'id_slide' => $id_slide,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_theme',
        title: 'Delete a child theme',
        description: 'Deletes a child theme of Classic or Hummingbird that no shop uses, as the delete button of its card in Design > Theme & Logo: its whole folder goes, stylesheet included. Classic, Hummingbird, other themes and a theme any shop uses are refused. name comes from somcp_get_theme. Cannot be undone: name the theme, say its stylesheet goes with it and ask before calling. Not replayable: a second call answers the theme unknown.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of an installed child theme of Classic or Hummingbird, the name field of somcp_get_theme (other_themes).',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteTheme($name = null): string
    {
        return $this->call('somcp_delete_theme', [
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_banner',
        title: 'Get the home page banner',
        description: 'Reads the Banner module (ps_banner), the picture with a link Classic and Hummingbird show on the home page, as its configuration page shows it, in one language (the shop default when left out): Banner image (a download_ref for somcp_download_file, with its size), Banner Link, the address the storefront opens, and Banner description. Tells when the module is not installed or not enabled. Read only; changed with somcp_update_banner.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, such as en or fr. The shop default when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getBanner($language = null): string
    {
        return $this->call('somcp_get_banner', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_custom_text',
        title: 'Get the custom text block',
        description: 'Reads the Text block of the Custom text block module (ps_customtext), the free text Classic and Hummingbird show on the home page, as its configuration page shows it: the stored HTML in one language (the shop default when left out), the block of this shop and the languages whose text is empty. Tells when the module is not installed or not enabled. Read only; change it with somcp_update_custom_text.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, such as en or fr. The shop default when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getCustomText($language = null): string
    {
        return $this->call('somcp_get_custom_text', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_featured_products_block',
        title: 'Get the featured products block',
        description: 'Reads the Featured products module (ps_featuredproducts), the products of one category Classic and Hummingbird show on the home page, as its configuration page shows it: Number of products to be displayed, Category from which to pick products to be displayed (its id, and whether it is still a category of the shop: the block shows nothing otherwise) and Randomly display featured products. Tells when the module is not installed or not enabled. Read only; changed with somcp_update_featured_products_block.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getFeaturedProductsBlock(): string
    {
        return $this->call('somcp_get_featured_products_block', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_new_products_block',
        title: 'Get the new products block',
        description: 'Reads the New products module (ps_newproducts), the latest products Classic and Hummingbird show on the home page, as its configuration page shows it: Products to display, and Number of days for which the product is considered new, the core product setting the page also shows. Tells when the module is not installed or not enabled. Read only; changed with somcp_update_new_products_block, and the number of days with somcp_update_product_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getNewProductsBlock(): string
    {
        return $this->call('somcp_get_new_products_block', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_newsletter_settings',
        title: 'Read the newsletter settings',
        description: 'Reads the Settings panel of the Newsletter subscription module (ps_emailsubscription), the newsletter block of the footer, as its configuration page shows it: the verification and confirmation e-mails, the Welcome voucher code (and whether a cart rule of the shop has that code) and the Newsletter conditions in one language (the shop default when left out). The subscribers are not read. Tells when the module is not installed or not enabled. Read only.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, such as en or fr, for the Newsletter conditions. The shop default when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getNewsletterSettings($language = null): string
    {
        return $this->call('somcp_get_newsletter_settings', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_social_links',
        title: 'Get the social media links',
        description: 'Reads the links of the Social media follow links module (ps_socialfollow), the network icons Classic and Hummingbird show in the footer (Facebook URL, Instagram URL...), as its configuration page shows them: one address per network of the installed module in one language (the shop default when left out), and the networks the footer shows. Tells when the module is not installed or not enabled. Read only; change them with somcp_update_social_links.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, such as en or fr. The shop default when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getSocialLinks($language = null): string
    {
        return $this->call('somcp_get_social_links', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_specials_block',
        title: 'Get the specials block',
        description: 'Reads the Specials block module (ps_specials), the products on sale (with a specific price) Classic and Hummingbird show on the home page, as its configuration page shows it: Products to display. Tells when the module is not installed or not enabled. Read only. To change it use somcp_update_specials_block.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getSpecialsBlock(): string
    {
        return $this->call('somcp_get_specials_block', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_theme',
        title: 'Get the theme and page layouts',
        description: 'Returns the theme as Design > Theme & Logo shows it: the theme in use and the other installed ones, the four logos as download_ref for somcp_download_file (mail and invoice null when the header logo stands in for them), the layouts the theme offers, the default layout and the layout of every page of Choose layouts. Read only. For the meta titles and URLs of the pages use somcp_list_meta_pages; for the main menu, somcp_list_menu_links.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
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
    public function getTheme($language = null): string
    {
        return $this->call('somcp_get_theme', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_theme_css',
        title: 'Read the stylesheet of a child theme',
        description: 'Reads the stylesheet assets/css/custom.css of a child theme of Classic or Hummingbird, the one the storefront loads over the theme\'s own: its content, its size and the largest size the module writes, whether a previous version is kept, whether the theme is in use and the shops using it. Read only. The stylesheet of any other theme and the other files of a theme are never read. Take the theme from somcp_get_theme; a child is made with somcp_create_child_theme, and its stylesheet written with somcp_update_theme_css.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'theme' => [
                'type' => 'string',
                'description' => 'Technical name of a child theme of Classic or Hummingbird, the name field of somcp_get_theme. The theme of this shop when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function getThemeCss($theme = null): string
    {
        return $this->call('somcp_get_theme_css', [
            'theme' => $theme,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_top_sellers_block',
        title: 'Get the top-sellers block',
        description: 'Reads the Top-sellers block module (ps_bestsellers), the best-selling products Classic and Hummingbird show on the home page, as its configuration page shows it: Products to display. Tells when the module is not installed or not enabled. Read only. The products themselves and their sales: somcp_list_best_sellers. To change it use somcp_update_top_sellers_block.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getTopSellersBlock(): string
    {
        return $this->call('somcp_get_top_sellers_block', []);
    }

    #[PsMcpTool(
        name: 'somcp_hook_module',
        title: 'Hook a module',
        description: 'Hooks one module on one hook of Design > Positions, as Transplant a module: its block shows at that place of the storefront, last of the hook, except on the pages in exceptions. module is the name somcp_list_modules answers, hook the name somcp_list_module_positions answers; positionable hooks only, this shop only. Answers its position and the hook\'s modules. Changes the storefront at once: tell the merchant where the block will show and ask before calling.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'module' => [
                'type' => 'string',
                'description' => 'The module, its technical name as somcp_list_modules answers name.',
            ],
            'hook' => [
                'type' => 'string',
                'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
            ],
            'exceptions' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'Exceptions: the pages the block is hidden on, as somcp_list_module_positions answers exceptions (for example index, category, module-ps_emailsubscription-verification).',
            ],
        ],
        'required' => [
            'module',
            'hook',
        ],
        'additionalProperties' => false,
    ])]
    public function hookModule($module = null, $hook = null, $exceptions = null): string
    {
        return $this->call('somcp_hook_module', [
            'module' => $module,
            'hook' => $hook,
            'exceptions' => $exceptions,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_link_blocks',
        title: 'List the link blocks',
        description: 'Lists the link blocks of Design > Link List (the ps_linklist module, the footer links of the theme), as the list shows them: each block with its name, hook, position and what it links to - CMS pages, product pages, static pages, categories and custom links - as its Edit form shows them. A page or category the block names that no longer exists is answered with missing. module_active is false when ps_linklist is not installed or enabled. Read only; to add, change, reorder or delete a block use somcp_create_link_block, somcp_update_link_block, somcp_move_link_block or somcp_delete_link_block.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the names and custom links, which are translated; a code the shop does not have is refused. The shop default when left out.',
            ],
            'hook' => [
                'type' => 'string',
                'description' => 'A hook name, such as displayFooter, to list the blocks of that hook only; a hook with no block answers an empty list. A name that is no display hook is refused. Left out, every hook.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listLinkBlocks($language = null, $hook = null): string
    {
        return $this->call('somcp_list_link_blocks', [
            'language' => $language,
            'hook' => $hook,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_menu_links',
        title: 'List main menu entries',
        description: 'Lists the entries of the storefront\'s main menu, the Selected items of the Menu Top Link panel of the Main menu module (ps_mainmenu), in menu order, each with its position, code, type, the identifier its list tool gives, its label, and for a custom link its url and new_window. Entries whose object no longer exists are in skipped[]. Also returns every custom link of the shop in custom_links[], with the id_link the menu tools take. module_active is false when ps_mainmenu is not installed or enabled here. Use somcp_list_categories and somcp_list_cms_pages for its categories and CMS pages.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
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
    public function listMenuLinks($language = null): string
    {
        return $this->call('somcp_list_menu_links', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_module_positions',
        title: 'List module positions',
        description: 'Lists the hooks of Design > Positions with the modules hooked on each, in their order, for this shop: per hook its name, title, description and status, per module its technical and display name, version, position and the pages it is hidden on (exceptions). Only the positionable hooks unless all_hooks is true, as the switch Display non-positionable hooks. Filter by module (Show) or by part of the hook name. Reads only.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'module' => [
                'type' => 'string',
                'description' => 'Show: the technical name of a module, the name somcp_list_modules answers. Only the hooks holding it, and only it in each.',
            ],
            'hook' => [
                'type' => 'string',
                'description' => 'Search for a hook: part of the hook name, case-insensitive.',
            ],
            'all_hooks' => [
                'type' => 'boolean',
                'description' => 'Display non-positionable hooks: true lists every hook; false, the default, only the hooks whose name starts with display.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listModulePositions($module = null, $hook = null, $all_hooks = null): string
    {
        return $this->call('somcp_list_module_positions', [
            'module' => $module,
            'hook' => $hook,
            'all_hooks' => $all_hooks,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_reassurance_blocks',
        title: 'List the reassurance blocks',
        description: 'Reads the Customer Reassurance module (blockreassurance), the blocks of product and cart pages, in one language (shop default if none): each block by position with id_block, switch, Title, Description, Redirection, icon and image (a download_ref), the Display positions, colours and icons. Read only; to add use somcp_create_reassurance_block, to change one somcp_update_reassurance_block, to change the order somcp_move_reassurance_block, to show or hide somcp_set_reassurance_block_active, to delete somcp_delete_reassurance_block, for positions or colours somcp_update_reassurance_settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, such as en or fr, for the texts, which are per language. The shop default when left out.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for the activated blocks only, what the storefront shows; false for the deactivated ones. Every block when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listReassuranceBlocks($language = null, $active = null): string
    {
        return $this->call('somcp_list_reassurance_blocks', [
            'language' => $language,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_slides',
        title: 'List the home page slides',
        description: 'Reads the Image slider module (ps_imageslider), the home page carousel, as its configuration page does, in one language (the shop default if none): settings (Speed, Pause on hover, Loop forever) and every slide by position, with id_slide, Enabled, Title, Target URL and where it opens, Caption, Description and Image (a download_ref for somcp_download_file, with its size). Tells when the module is off. Read only; somcp_create_slide, somcp_update_slide, somcp_move_slide, somcp_set_slide_active and somcp_delete_slide write slides, somcp_update_slider_settings the settings.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s languages, such as en or fr, for the texts and images, which are per language. The shop default when left out.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true for the enabled slides only, what the storefront shows; false for the disabled ones. Every slide when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listSlides($language = null, $active = null): string
    {
        return $this->call('somcp_list_slides', [
            'language' => $language,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_move_link_block',
        title: 'Move a link block',
        description: 'Moves one link block of Design > Link List (the ps_linklist module) to another place within its hook, as the drag and drop of the hook\'s table: the order of the footer columns. position is numbered as somcp_list_link_blocks answers it, 0 for the first block of the hook. id_link_block comes from somcp_list_link_blocks: never guess one. Answers the new order. Tell the merchant the new order and ask before calling. Replayable: the same place again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_link_block' => [
                'type' => 'integer',
                'description' => 'The block to move, the id_link_block of somcp_list_link_blocks.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Its new place in its hook, as somcp_list_link_blocks answers position: 0 for the first, up to the number of blocks of the hook minus one.',
            ],
        ],
        'required' => [
            'id_link_block',
            'position',
        ],
        'additionalProperties' => false,
    ])]
    public function moveLinkBlock($id_link_block = null, $position = null): string
    {
        return $this->call('somcp_move_link_block', [
            'id_link_block' => $id_link_block,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_move_module_position',
        title: 'Move a module in a hook',
        description: 'Moves one module within a hook of Design > Positions, as the drag and drop of the hook\'s list: the order of the blocks of that hook on the storefront. hook and module are the name and modules[].name somcp_list_module_positions answers; position is numbered as it answers it, 1 for the first. Answers the new order. Changes the storefront at once: tell the merchant the new order and ask before calling. Replayable: the same place again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'hook' => [
                'type' => 'string',
                'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
            ],
            'module' => [
                'type' => 'string',
                'description' => 'The module to move, its technical name as somcp_list_module_positions answers modules[].name.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Its new place in the hook, as somcp_list_module_positions answers position: 1 for the first, up to the number of modules of the hook.',
            ],
        ],
        'required' => [
            'hook',
            'module',
            'position',
        ],
        'additionalProperties' => false,
    ])]
    public function moveModulePosition($hook = null, $module = null, $position = null): string
    {
        return $this->call('somcp_move_module_position', [
            'hook' => $hook,
            'module' => $module,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_move_reassurance_block',
        title: 'Move a reassurance block',
        description: 'Moves one block of the Customer Reassurance module (blockreassurance), the blocks of the product and cart pages, to another place in the row, as the drag and drop of its Block Content panel: position 1 is the first block shown. id_block comes from somcp_list_reassurance_blocks: never guess one. Answers the blocks in their new order. Tell the merchant the new order and ask before calling. Replayable: the same place again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_block' => [
                'type' => 'integer',
                'description' => 'The block to move, the id_block of somcp_list_reassurance_blocks.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Its new place, 1 for the first, up to the number of blocks of the module.',
            ],
        ],
        'required' => [
            'id_block',
            'position',
        ],
        'additionalProperties' => false,
    ])]
    public function moveReassuranceBlock($id_block = null, $position = null): string
    {
        return $this->call('somcp_move_reassurance_block', [
            'id_block' => $id_block,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_move_slide',
        title: 'Move a home page slide',
        description: 'Moves one slide of the Image slider module (ps_imageslider) to another place in the home page carousel, as the drag and drop of its Slides list: position 1 is the first slide shown. id_slide comes from somcp_list_slides: never guess one. Answers the new order. Tell the merchant the new order and ask before calling. Replayable: the same place again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_slide' => [
                'type' => 'integer',
                'description' => 'The slide to move, the id_slide of somcp_list_slides.',
            ],
            'position' => [
                'type' => 'integer',
                'description' => 'Its new place, 1 for the first, up to the number of slides of the shop.',
            ],
        ],
        'required' => [
            'id_slide',
            'position',
        ],
        'additionalProperties' => false,
    ])]
    public function moveSlide($id_slide = null, $position = null): string
    {
        return $this->call('somcp_move_slide', [
            'id_slide' => $id_slide,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_reassurance_block_active',
        title: 'Show or hide a reassurance block',
        description: 'Shows or hides one block of the Customer Reassurance module (blockreassurance), the blocks of the product and cart pages, as the switch Activated / Deactivated of its Block Content panel, and changes nothing else: a deactivated block stays in the list and leaves the storefront. id_block comes from somcp_list_reassurance_blocks: never guess one. Tell the merchant which block and ask before calling. Replayable: the same state again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_block' => [
                'type' => 'integer',
                'description' => 'The block, the id_block of somcp_list_reassurance_blocks.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to show it on the storefront (Activated), false to hide it (Deactivated).',
            ],
        ],
        'required' => [
            'id_block',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setReassuranceBlockActive($id_block = null, $active = null): string
    {
        return $this->call('somcp_set_reassurance_block_active', [
            'id_block' => $id_block,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_slide_active',
        title: 'Enable or disable a home page slide',
        description: 'Enables or disables one slide of the Image slider module (ps_imageslider), the carousel at the top of the home page, as the status button of its Slides list, and changes nothing else: a disabled slide stays in the list and leaves the home page. id_slide comes from somcp_list_slides: never guess one. A slide another shop shows too changes there as well. Tell the merchant which slide and ask before calling. Replayable: the same state again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_slide' => [
                'type' => 'integer',
                'description' => 'The slide, the id_slide of somcp_list_slides.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to show it on the home page, false to hide it.',
            ],
        ],
        'required' => [
            'id_slide',
            'active',
        ],
        'additionalProperties' => false,
    ])]
    public function setSlideActive($id_slide = null, $active = null): string
    {
        return $this->call('somcp_set_slide_active', [
            'id_slide' => $id_slide,
            'active' => $active,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_unhook_module',
        title: 'Unhook a module',
        description: 'Takes one module off one hook of Design > Positions, as Unhook of its row: its block no longer shows at that place of the storefront, the module stays installed and enabled. hook and module are the name and modules[].name somcp_list_module_positions answers; positionable hooks only, this shop only. Answers the modules left on the hook. Changes the storefront at once: tell the merchant what disappears and ask before calling. Put it back with somcp_hook_module.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'hook' => [
                'type' => 'string',
                'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
            ],
            'module' => [
                'type' => 'string',
                'description' => 'The module to take off, its technical name as somcp_list_module_positions answers modules[].name.',
            ],
        ],
        'required' => [
            'hook',
            'module',
        ],
        'additionalProperties' => false,
    ])]
    public function unhookModule($hook = null, $module = null): string
    {
        return $this->call('somcp_unhook_module', [
            'hook' => $hook,
            'module' => $module,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_banner',
        title: 'Change the home page banner',
        description: 'Changes the Banner module (ps_banner), the picture with a link Classic and Hummingbird show on the home page, as Save on its configuration page: Banner image by url or upload_ref (4 MB at most), Banner Link and Banner description, per language. What somcp_get_banner returns can be given back. Show the merchant the new banner and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'image' => [
                'type' => 'object',
                'description' => 'Merchant. The Banner image, for every language written. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the banner image. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the banner image on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the banner image: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'link' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Banner Link, a full address starting with https:// or http:// per ISO code, or one with language; empty sends the banner to the home page.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Banner description, plain text of 255 characters at most per ISO code, or one with language.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others keep their values.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_banner returns it: the language plain values are in, written alone when languages is left out.',
            ],
            'module_active' => [
                'description' => 'As somcp_get_banner returns it, accepted unchanged only: worked out by the shop.',
            ],
            'image_width' => [
                'description' => 'As somcp_get_banner returns it, accepted unchanged only: worked out by the shop.',
            ],
            'image_height' => [
                'description' => 'As somcp_get_banner returns it, accepted unchanged only: worked out by the shop.',
            ],
            'link_used' => [
                'description' => 'As somcp_get_banner returns it, accepted unchanged only: worked out by the shop.',
            ],
            'next' => [
                'description' => 'As somcp_get_banner returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateBanner($image = null, $link = null, $description = null, $languages = null, $language = null, $module_active = null, $image_width = null, $image_height = null, $link_used = null, $next = null): string
    {
        return $this->call('somcp_update_banner', [
            'image' => $image,
            'link' => $link,
            'description' => $description,
            'languages' => $languages,
            'language' => $language,
            'module_active' => $module_active,
            'image_width' => $image_width,
            'image_height' => $image_height,
            'link_used' => $link_used,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_custom_text',
        title: 'Change the custom text block',
        description: 'Changes the Text block of the Custom text block module (ps_customtext), the free text Classic and Hummingbird show on the home page, as Save on its configuration page: HTML per language, cleaned as a page content is, never empty in the shop default language. What somcp_get_custom_text returns can be given back. Show the merchant the new text and ask before calling. Replayable: the same text again changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'text' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Text block, HTML per ISO code, or one text with language as somcp_get_custom_text returns it.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others keep their text.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_custom_text returns it: the language a plain text is in, written alone when languages is left out.',
            ],
            'module_active' => [
                'description' => 'As somcp_get_custom_text returns it, accepted unchanged only: worked out by the shop.',
            ],
            'id_info' => [
                'description' => 'As somcp_get_custom_text returns it, accepted unchanged only: worked out by the shop.',
            ],
            'empty_languages' => [
                'description' => 'As somcp_get_custom_text returns it, accepted unchanged only: worked out by the shop.',
            ],
            'next' => [
                'description' => 'As somcp_get_custom_text returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'required' => [
            'text',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCustomText($text = null, $languages = null, $language = null, $module_active = null, $id_info = null, $empty_languages = null, $next = null): string
    {
        return $this->call('somcp_update_custom_text', [
            'text' => $text,
            'languages' => $languages,
            'language' => $language,
            'module_active' => $module_active,
            'id_info' => $id_info,
            'empty_languages' => $empty_languages,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_featured_products_block',
        title: 'Change the featured products block',
        description: 'Changes the Settings panel of the Featured products module (ps_featuredproducts), the products of one category the home page shows, as Save on its configuration page, for the fields given only: products_to_display (Number of products to be displayed), id_category (Category from which to pick products) and random (Randomly display featured products). The answer of somcp_get_featured_products_block can be given back as it is. Tell the merchant what will change and ask before calling. Replayable.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'products_to_display' => [
                'type' => 'integer',
                'description' => 'Number of products to be displayed on the home page, 1 or more.',
            ],
            'id_category' => [
                'type' => 'integer',
                'description' => 'Category from which to pick products to be displayed: a category of the shop, from somcp_list_categories.',
            ],
            'random' => [
                'type' => 'boolean',
                'description' => 'Randomly display featured products: true shows them in a random order, false in their position order in the category.',
            ],
            'module_active' => [
                'type' => 'boolean',
                'description' => 'As somcp_get_featured_products_block returns it, accepted unchanged only.',
            ],
            'category_found' => [
                'type' => 'boolean',
                'description' => 'As somcp_get_featured_products_block returns it, accepted unchanged only.',
            ],
            'next' => [
                'type' => 'string',
                'description' => 'As somcp_get_featured_products_block returns it, accepted unchanged only.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateFeaturedProductsBlock($products_to_display = null, $id_category = null, $random = null, $module_active = null, $category_found = null, $next = null): string
    {
        return $this->call('somcp_update_featured_products_block', [
            'products_to_display' => $products_to_display,
            'id_category' => $id_category,
            'random' => $random,
            'module_active' => $module_active,
            'category_found' => $category_found,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_link_block',
        title: 'Change a link block',
        description: 'Changes one link block of Design > Link List (ps_linklist, the footer links), as Edit then Save: the fields of somcp_create_link_block, each kept when left out; a list given replaces its group, [] empties it. A block of somcp_list_link_blocks is taken back as it is. The position never moves. Changes the storefront at once: show the merchant the change and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_link_block' => [
                'type' => 'integer',
                'description' => 'The block, the id_link_block of somcp_list_link_blocks.',
            ],
            'name' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. Name of the block, 40 characters at most, per ISO code, or one text with language. A language left out takes the default language\'s.',
            ],
            'hook' => [
                'type' => 'string',
                'description' => 'Hook: a display hook by name, such as displayFooter, as somcp_list_link_blocks answers it.',
            ],
            'cms' => [
                'type' => 'array',
                'description' => 'Content pages: id_cms values from somcp_list_cms_pages, or the cms entries of the read.',
                'items' => [
                    'type' => [
                        'integer',
                        'object',
                    ],
                ],
            ],
            'product_pages' => [
                'type' => 'array',
                'description' => 'Product pages: among prices-drop, new-products, best-sales, or the entries of the read.',
                'items' => [
                    'type' => [
                        'string',
                        'object',
                    ],
                ],
            ],
            'static_pages' => [
                'type' => 'array',
                'description' => 'Static content: among contact, sitemap, stores, authentication, my-account, and registration on PrestaShop 9, or the entries of the read.',
                'items' => [
                    'type' => [
                        'string',
                        'object',
                    ],
                ],
            ],
            'categories' => [
                'type' => 'array',
                'description' => 'Categories: id_category values from somcp_list_categories, or the entries of the read.',
                'items' => [
                    'type' => [
                        'integer',
                        'object',
                    ],
                ],
            ],
            'custom_links' => [
                'type' => 'array',
                'description' => 'Merchant. Custom content: each {"title", "url"}, each a text per ISO code or one text with language, both required in the default language.',
                'items' => [
                    'type' => 'object',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in. The shop default when left out.',
            ],
            'id_hook' => [
                'description' => 'As somcp_list_link_blocks returns it, accepted unchanged only: give hook by name.',
            ],
            'position' => [
                'description' => 'As somcp_list_link_blocks returns it, accepted unchanged only: somcp_move_link_block changes it.',
            ],
        ],
        'required' => [
            'id_link_block',
        ],
        'additionalProperties' => false,
    ])]
    public function updateLinkBlock($id_link_block = null, $name = null, $hook = null, $cms = null, $product_pages = null, $static_pages = null, $categories = null, $custom_links = null, $language = null, $id_hook = null, $position = null): string
    {
        return $this->call('somcp_update_link_block', [
            'id_link_block' => $id_link_block,
            'name' => $name,
            'hook' => $hook,
            'cms' => $cms,
            'product_pages' => $product_pages,
            'static_pages' => $static_pages,
            'categories' => $categories,
            'custom_links' => $custom_links,
            'language' => $language,
            'id_hook' => $id_hook,
            'position' => $position,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_logos',
        title: 'Change the shop logos',
        description: 'Changes the Header logo, the Mail logo, the Invoice logo and the Favicon of Design > Theme & Logo, as choosing a file then Save does: each by url or upload_ref, only the ones given. The logos of somcp_get_theme can be given back as read, which changes nothing. Show the image to the merchant and confirm before calling. The Favicon takes an .ico file. Not for the logo of a carrier (somcp_update_carrier), a brand or a supplier.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'header' => [
                'type' => 'object',
                'description' => 'Merchant. The header logo of the shop, at the top of every page. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the header logo. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the header logo on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the header logo: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'mail' => [
                'type' => 'object',
                'description' => 'Merchant. The logo of the e-mails. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the mail logo. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the mail logo on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the mail logo: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'invoice' => [
                'type' => 'object',
                'description' => 'Merchant. The logo of the invoices. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the invoice logo. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the invoice logo on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the invoice logo: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'favicon' => [
                'type' => 'object',
                'description' => 'Merchant. The favicon of the browser tabs: an .ico file. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the favicon. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the favicon on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the favicon: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'mail_uses_header' => [
                'type' => 'boolean',
                'description' => 'Comes with the logos of somcp_get_theme: worked out by the shop, passes given back as read.',
            ],
            'invoice_uses_header' => [
                'type' => 'boolean',
                'description' => 'Comes with the logos of somcp_get_theme: worked out by the shop, passes given back as read.',
            ],
        ],
    ])]
    public function updateLogos($header = null, $mail = null, $invoice = null, $favicon = null, $mail_uses_header = null, $invoice_uses_header = null): string
    {
        return $this->call('somcp_update_logos', [
            'header' => $header,
            'mail' => $mail,
            'invoice' => $invoice,
            'favicon' => $favicon,
            'mail_uses_header' => $mail_uses_header,
            'invoice_uses_header' => $invoice_uses_header,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_menu_link',
        title: 'Change a main menu custom link',
        description: 'Changes one custom link of the storefront\'s main menu, as Edit then Update in the Link list of the Main menu module (ps_mainmenu): its label, url and new_window. Take id_link from custom_links of somcp_list_menu_links, never guessed. Only what is given changes; with languages and language left out every language is filled; language alone fills that one. Nothing is written unless the whole call is valid. It never moves the entry. Use somcp_add_menu_link to add an entry, somcp_list_menu_links to read. One link per call. Do not retry on a lost answer: read somcp_list_menu_links first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_link' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'The custom link to change, id_link of custom_links of somcp_list_menu_links.',
            ],
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'ISO codes of the languages filled, among the shop\'s active languages; all of them when left out. The other languages keep their texts.',
            ],
            'label' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'The text of the menu entry, keyed by ISO code, for example {"en": "Sale", "fr": "Soldes"}; a plain string when one language is filled. Never empty, 128 characters at most. Left out: unchanged.',
            ],
            'url' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'string',
                ],
                'description' => 'The address, keyed by ISO code like label; an absolute http or https address, or a path starting with /. Never empty, 128 characters at most. Left out: unchanged.',
            ],
            'new_window' => [
                'type' => 'boolean',
                'description' => 'true to open the link in a new window, false in the same one. Left out: unchanged.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages: the language a plain label and url are written in, and of the answer. The shop default language when left out.',
            ],
            'in_menu' => [
                'type' => 'boolean',
                'description' => 'As custom_links of somcp_list_menu_links returns it, accepted unchanged only: somcp_add_menu_link puts a link in the menu; taking it out is done in Modules > Module Manager > Main menu > Configure.',
            ],
            'translated' => [
                'type' => 'boolean',
                'description' => 'As custom_links of somcp_list_menu_links returns it, accepted unchanged only. false: the default-language label and url given back leave this language empty.',
            ],
        ],
        'required' => [
            'id_link',
        ],
        'additionalProperties' => false,
    ])]
    public function updateMenuLink($id_link = null, $languages = null, $label = null, $url = null, $new_window = null, $language = null, $in_menu = null, $translated = null): string
    {
        return $this->call('somcp_update_menu_link', [
            'id_link' => $id_link,
            'languages' => $languages,
            'label' => $label,
            'url' => $url,
            'new_window' => $new_window,
            'language' => $language,
            'in_menu' => $in_menu,
            'translated' => $translated,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_module_exceptions',
        title: 'Change the pages a module is hidden on',
        description: 'Changes the pages a hooked module is hidden on, as Exceptions of the edit of its row on Design > Positions: for example the slider kept on the home page only. hook and module are the name and modules[].name somcp_list_module_positions answers; exceptions is the whole new list, as the read answers it, [] for none. This shop only. Answers the pages added and removed. Changes the storefront at once: tell the merchant and ask before calling. Replayable.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'hook' => [
                'type' => 'string',
                'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
            ],
            'module' => [
                'type' => 'string',
                'description' => 'The module, its technical name as somcp_list_module_positions answers modules[].name.',
            ],
            'exceptions' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'Exceptions: the whole list of the pages the block is hidden on, as somcp_list_module_positions answers exceptions (for example index, category); [] shows it on every page.',
            ],
        ],
        'required' => [
            'hook',
            'module',
            'exceptions',
        ],
        'additionalProperties' => false,
    ])]
    public function updateModuleExceptions($hook = null, $module = null, $exceptions = null): string
    {
        return $this->call('somcp_update_module_exceptions', [
            'hook' => $hook,
            'module' => $module,
            'exceptions' => $exceptions,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_new_products_block',
        title: 'Change the new products block',
        description: 'Changes the Settings panel of the New products module (ps_newproducts), the latest products the home page shows, as Save on its configuration page: products_to_display (Products to display). The number of days a product counts as new is changed with somcp_update_product_settings. The answer of somcp_get_new_products_block can be given back as it is. Tell the merchant what will change and ask before calling. Replayable.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'products_to_display' => [
                'type' => 'integer',
                'description' => 'Products to display on the home page, 1 or more.',
            ],
            'new_product_days' => [
                'type' => 'integer',
                'description' => 'As somcp_get_new_products_block returns it, accepted unchanged only: the number of days is changed with somcp_update_product_settings.',
            ],
            'module_active' => [
                'type' => 'boolean',
                'description' => 'As somcp_get_new_products_block returns it, accepted unchanged only.',
            ],
            'next' => [
                'type' => 'string',
                'description' => 'As somcp_get_new_products_block returns it, accepted unchanged only.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateNewProductsBlock($products_to_display = null, $new_product_days = null, $module_active = null, $next = null): string
    {
        return $this->call('somcp_update_new_products_block', [
            'products_to_display' => $products_to_display,
            'new_product_days' => $new_product_days,
            'module_active' => $module_active,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_newsletter_settings',
        title: 'Change the newsletter settings',
        description: 'Changes the Settings panel of the Newsletter subscription module (ps_emailsubscription), the newsletter block of the footer, as Save on its configuration page, for the fields given only: the verification and confirmation e-mails, the Welcome voucher code and the Newsletter conditions per language. What somcp_get_newsletter_settings returns can be given back. Show the merchant the change and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'verification_email' => [
                'type' => 'boolean',
                'description' => 'Would you like to send a verification email after subscription? true or false.',
            ],
            'confirmation_email' => [
                'type' => 'boolean',
                'description' => 'Would you like to send a confirmation email after subscription? true or false.',
            ],
            'voucher_code' => [
                'type' => 'string',
                'description' => 'Merchant. The Welcome voucher code e-mailed to new subscribers, 3 to 32 characters, the code of a cart rule (somcp_list_cart_rules); empty removes it.',
            ],
            'conditions' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Newsletter conditions shown under the field, plain text per ISO code, or one with language; empty empties a language.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write the conditions in, among the active languages of the shop. All of them by default; the others keep their values.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_newsletter_settings returns it: the language plain conditions are in, written alone when languages is left out.',
            ],
            'module_active' => [
                'description' => 'As somcp_get_newsletter_settings returns it, accepted unchanged only: worked out by the shop.',
            ],
            'voucher_exists' => [
                'description' => 'As somcp_get_newsletter_settings returns it, accepted unchanged only: worked out by the shop.',
            ],
            'next' => [
                'description' => 'As somcp_get_newsletter_settings returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateNewsletterSettings($verification_email = null, $confirmation_email = null, $voucher_code = null, $conditions = null, $languages = null, $language = null, $module_active = null, $voucher_exists = null, $next = null): string
    {
        return $this->call('somcp_update_newsletter_settings', [
            'verification_email' => $verification_email,
            'confirmation_email' => $confirmation_email,
            'voucher_code' => $voucher_code,
            'conditions' => $conditions,
            'languages' => $languages,
            'language' => $language,
            'module_active' => $module_active,
            'voucher_exists' => $voucher_exists,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_reassurance_block',
        title: 'Change a reassurance block',
        description: 'Changes one block of the Customer Reassurance module (blockreassurance), as Edit then save on its Block Content panel: icon of the module or Image by url or upload_ref, Title and Description per language, Redirection; what is not given keeps its value, icon null removes the picture. id_block comes from somcp_list_reassurance_blocks, whose block can be given back. Show the merchant what changes and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_block' => [
                'type' => 'integer',
                'description' => 'The block, the id_block of somcp_list_reassurance_blocks.',
            ],
            'icon' => [
                'type' => [
                    'string',
                    'null',
                ],
                'description' => 'An icon of the module, one of icons in somcp_list_reassurance_blocks; null with no image removes the picture.',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Merchant. Own picture, not with icon. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the block picture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the block picture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the block picture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Title, plain text of 100 characters at most, per ISO code, or one text with language.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Description, plain text of 100 characters at most, per ISO code, or one text with language.',
            ],
            'link_type' => [
                'type' => 'string',
                'enum' => [
                    'none',
                    'cms',
                    'url',
                ],
                'description' => 'Redirection: none, cms (a CMS page, id_cms) or url (an address, url).',
            ],
            'id_cms' => [
                'type' => [
                    'integer',
                    'null',
                ],
                'description' => 'With link_type cms: the CMS page, the id_cms of somcp_list_cms_pages.',
            ],
            'url' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. With link_type url: the URL, 255 characters at most, per ISO code, or one text with language.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others keep their texts.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in, written alone when languages is left out.',
            ],
            'active' => [
                'description' => 'As somcp_list_reassurance_blocks returns it, accepted unchanged only.',
            ],
            'position' => [
                'description' => 'As somcp_list_reassurance_blocks returns it, accepted unchanged only.',
            ],
            'image_width' => [
                'description' => 'As somcp_list_reassurance_blocks returns it, accepted unchanged only.',
            ],
            'image_height' => [
                'description' => 'As somcp_list_reassurance_blocks returns it, accepted unchanged only.',
            ],
        ],
        'required' => [
            'id_block',
        ],
        'additionalProperties' => false,
    ])]
    public function updateReassuranceBlock($id_block = null, $icon = null, $image = null, $title = null, $description = null, $link_type = null, $id_cms = null, $url = null, $languages = null, $language = null, $active = null, $position = null, $image_width = null, $image_height = null): string
    {
        return $this->call('somcp_update_reassurance_block', [
            'id_block' => $id_block,
            'icon' => $icon,
            'image' => $image,
            'title' => $title,
            'description' => $description,
            'link_type' => $link_type,
            'id_cms' => $id_cms,
            'url' => $url,
            'languages' => $languages,
            'language' => $language,
            'active' => $active,
            'position' => $position,
            'image_width' => $image_width,
            'image_height' => $image_height,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_reassurance_settings',
        title: 'Change the reassurance display',
        description: 'Changes the Display and Appearance tabs of the Customer Reassurance module (blockreassurance), for the fields given only: header and footer (where the blocks show on every page), product_page and cart_page (main_column or none), icon_color and text_color (hex codes). settings of somcp_list_reassurance_blocks can be given back as it is. Tell the merchant what will change and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'header' => [
                'type' => 'string',
                'enum' => [
                    'above_header',
                    'below_header',
                    'none',
                ],
                'description' => 'Header position on all pages: above_header, below_header or none.',
            ],
            'footer' => [
                'type' => 'string',
                'enum' => [
                    'above_footer',
                    'below_footer',
                    'none',
                ],
                'description' => 'Footer position on all pages: above_footer, below_footer or none.',
            ],
            'product_page' => [
                'type' => 'string',
                'enum' => [
                    'main_column',
                    'none',
                ],
                'description' => 'Specific position for product page: main_column or none.',
            ],
            'cart_page' => [
                'type' => 'string',
                'enum' => [
                    'main_column',
                    'none',
                ],
                'description' => 'Specific position for cart page: main_column or none.',
            ],
            'icon_color' => [
                'type' => 'string',
                'description' => 'Icon color: a hex code such as #F19D76.',
            ],
            'text_color' => [
                'type' => 'string',
                'description' => 'Text color: a hex code such as #000000.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateReassuranceSettings($header = null, $footer = null, $product_page = null, $cart_page = null, $icon_color = null, $text_color = null): string
    {
        return $this->call('somcp_update_reassurance_settings', [
            'header' => $header,
            'footer' => $footer,
            'product_page' => $product_page,
            'cart_page' => $cart_page,
            'icon_color' => $icon_color,
            'text_color' => $text_color,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_slide',
        title: 'Change a home page slide',
        description: 'Changes one slide of the Image slider module (ps_imageslider), the home page carousel, as Edit then Save on its Slides list: Image by url or upload_ref (JPEG, PNG or GIF), Title, Target URL, Caption and Description, per language; what is not given keeps its value. id_slide comes from somcp_list_slides, whose slide can be given back. Enabled: somcp_set_slide_active. Show the merchant what changes and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_slide' => [
                'type' => 'integer',
                'description' => 'The slide, the id_slide of somcp_list_slides.',
            ],
            'image' => [
                'type' => 'object',
                'description' => 'Merchant. The Image, for every language written. Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public https address of the slide picture. Give url or upload_ref, not both.',
                    ],
                    'upload_ref' => [
                        'type' => 'string',
                        'description' => 'Reference of the slide picture on the shop, from somcp_upload_file or the chat, exactly as given. Give url or upload_ref, not both.',
                    ],
                    'download_ref' => [
                        'type' => 'string',
                        'description' => 'The download_ref the matching get gave for the slide picture: given back alone, it keeps the file as it is.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            'title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Title, plain text of 255 characters at most, per ISO code, or one text with language.',
            ],
            'url' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Target URL, 255 characters at most, per ISO code, or one text with language.',
            ],
            'legend' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Caption, plain text of 255 characters at most, per ISO code, or one text with language.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Description, rich text of 4000 characters at most, per ISO code, or one text with language.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others keep their values.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in, written alone when languages is left out.',
            ],
            'active' => [
                'description' => 'As somcp_list_slides returns it, accepted unchanged only.',
            ],
            'position' => [
                'description' => 'As somcp_list_slides returns it, accepted unchanged only.',
            ],
            'url_used' => [
                'description' => 'As somcp_list_slides returns it, accepted unchanged only.',
            ],
            'image_width' => [
                'description' => 'As somcp_list_slides returns it, accepted unchanged only.',
            ],
            'image_height' => [
                'description' => 'As somcp_list_slides returns it, accepted unchanged only.',
            ],
            'shared' => [
                'description' => 'As somcp_list_slides returns it, accepted unchanged only.',
            ],
        ],
        'required' => [
            'id_slide',
        ],
        'additionalProperties' => false,
    ])]
    public function updateSlide($id_slide = null, $image = null, $title = null, $url = null, $legend = null, $description = null, $languages = null, $language = null, $active = null, $position = null, $url_used = null, $image_width = null, $image_height = null, $shared = null): string
    {
        return $this->call('somcp_update_slide', [
            'id_slide' => $id_slide,
            'image' => $image,
            'title' => $title,
            'url' => $url,
            'legend' => $legend,
            'description' => $description,
            'languages' => $languages,
            'language' => $language,
            'active' => $active,
            'position' => $position,
            'url_used' => $url_used,
            'image_width' => $image_width,
            'image_height' => $image_height,
            'shared' => $shared,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_slider_settings',
        title: 'Change the home page slider settings',
        description: 'Changes the Settings panel of the Image slider module (ps_imageslider), the carousel at the top of the home page, as Save on its configuration page, for the fields given only: speed (Speed, milliseconds), pause_on_hover (Pause on hover) and loop (Loop forever). settings of somcp_list_slides can be given back as it is. Tell the merchant what will change and ask before calling. Replayable: the same values again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'speed' => [
                'type' => 'integer',
                'description' => 'Speed: the duration of the transition between two slides, in milliseconds, 0 or more.',
            ],
            'pause_on_hover' => [
                'type' => 'boolean',
                'description' => 'Pause on hover: true stops sliding while the mouse is over the slideshow.',
            ],
            'loop' => [
                'type' => 'boolean',
                'description' => 'Loop forever: true starts again after the last slide, false stops there.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateSliderSettings($speed = null, $pause_on_hover = null, $loop = null): string
    {
        return $this->call('somcp_update_slider_settings', [
            'speed' => $speed,
            'pause_on_hover' => $pause_on_hover,
            'loop' => $loop,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_social_links',
        title: 'Change the social media links',
        description: 'Changes the links of the Social media follow links module (ps_socialfollow), the network icons of the footer, as Save on its configuration page: for each network given only, the address per language, checked as the module checks it; an empty address hides the network in that language. What somcp_get_social_links returns can be given back. Show the merchant the addresses and ask before calling. Replayable: the same addresses again change nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'links' => [
                'type' => 'object',
                'description' => 'Merchant. One key per network to change, as links of somcp_get_social_links: the full address per ISO code, or one address with language; empty removes it.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All of them by default; the others keep their address.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_social_links returns it: the language plain addresses are in, written alone when languages is left out.',
            ],
            'module_active' => [
                'description' => 'As somcp_get_social_links returns it, accepted unchanged only: worked out by the shop.',
            ],
            'shown' => [
                'description' => 'As somcp_get_social_links returns it, accepted unchanged only: worked out by the shop.',
            ],
            'next' => [
                'description' => 'As somcp_get_social_links returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'required' => [
            'links',
        ],
        'additionalProperties' => false,
    ])]
    public function updateSocialLinks($links = null, $languages = null, $language = null, $module_active = null, $shown = null, $next = null): string
    {
        return $this->call('somcp_update_social_links', [
            'links' => $links,
            'languages' => $languages,
            'language' => $language,
            'module_active' => $module_active,
            'shown' => $shown,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_specials_block',
        title: 'Change the specials block',
        description: 'Changes the Settings panel of the Specials block module (ps_specials), the products on sale the home page shows, as Save on its configuration page: products_to_display (Products to display). The answer of somcp_get_specials_block can be given back as it is. To hide the block, disable the module with somcp_set_module_active. Tell the merchant what will change and ask before calling. Replayable.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'products_to_display' => [
                'type' => 'integer',
                'description' => 'Products to display on the home page, 1 or more.',
            ],
            'module_active' => [
                'type' => 'boolean',
                'description' => 'As somcp_get_specials_block returns it, accepted unchanged only.',
            ],
            'next' => [
                'type' => 'string',
                'description' => 'As somcp_get_specials_block returns it, accepted unchanged only.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateSpecialsBlock($products_to_display = null, $module_active = null, $next = null): string
    {
        return $this->call('somcp_update_specials_block', [
            'products_to_display' => $products_to_display,
            'module_active' => $module_active,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_theme_css',
        title: 'Change the stylesheet of a child theme',
        description: 'Writes the whole stylesheet custom.css of a child theme of Classic or Hummingbird, loaded by the storefront over the parent\'s styles; the version it replaces is kept and restore_previous puts it back. Read it first with somcp_get_theme_css, whose answer can be given back. Show the rules and ask before calling. No @import, no address outside the theme. Replayable: the same css again changes nothing. No other file or theme is ever written.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'theme' => [
                'type' => [
                    'string',
                    'object',
                ],
                'description' => 'Technical name of a child theme of Classic or Hummingbird, the name field of somcp_get_theme, or the theme object somcp_get_theme_css returns.',
            ],
            'css' => [
                'type' => 'string',
                'description' => 'The whole new content of the stylesheet, 100000 bytes at most, UTF-8; every url() relative to the theme, such as url(../img/x.png). Left out with restore_previous.',
            ],
            'restore_previous' => [
                'type' => 'boolean',
                'description' => 'true puts back the version kept before the last write, and keeps the current one in its place, so a second call undoes the first. Not with css.',
            ],
            'bytes' => [
                'description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.',
            ],
            'max_bytes' => [
                'description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.',
            ],
            'previous_kept' => [
                'description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.',
            ],
            'in_use' => [
                'description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.',
            ],
            'shops' => [
                'description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.',
            ],
            'warning' => [
                'description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'required' => [
            'theme',
        ],
        'additionalProperties' => false,
    ])]
    public function updateThemeCss($theme = null, $css = null, $restore_previous = null, $bytes = null, $max_bytes = null, $previous_kept = null, $in_use = null, $shops = null, $warning = null): string
    {
        return $this->call('somcp_update_theme_css', [
            'theme' => $theme,
            'css' => $css,
            'restore_previous' => $restore_previous,
            'bytes' => $bytes,
            'max_bytes' => $max_bytes,
            'previous_kept' => $previous_kept,
            'in_use' => $in_use,
            'shops' => $shops,
            'warning' => $warning,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_theme_setting',
        title: 'Change the layout of a page',
        description: 'Sets the layout of one page of the theme, as one row of Design > Theme & Logo > Choose layouts then Save. page and layout come from pages[].page and available_layouts[].layout of somcp_get_theme: never guess them. Confirm the new layout with the merchant before calling. Every other page keeps its setting. Not to be retried: if the answer is lost, read somcp_get_theme before anything else. Do not use it to switch themes; for a logo use somcp_update_logos, for the title or URL of a page somcp_update_meta_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'page' => [
                'type' => 'string',
                'description' => 'The page to change, its name as somcp_get_theme gives it in pages[].page and somcp_list_meta_pages in page, for example index or product.',
            ],
            'layout' => [
                'type' => 'string',
                'description' => 'The layout to set, a key of available_layouts[].layout of somcp_get_theme, for example layout-full-width; a key the theme does not offer is refused.',
            ],
        ],
        'required' => [
            'page',
            'layout',
        ],
        'additionalProperties' => false,
    ])]
    public function updateThemeSetting($page = null, $layout = null): string
    {
        return $this->call('somcp_update_theme_setting', [
            'page' => $page,
            'layout' => $layout,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_top_sellers_block',
        title: 'Change the top-sellers block',
        description: 'Changes the Settings panel of the Top-sellers block module (ps_bestsellers), the best-selling products the home page shows, as Save on its configuration page: products_to_display (Products to display). The answer of somcp_get_top_sellers_block can be given back as it is. To hide the block, disable the module with somcp_set_module_active. Tell the merchant what will change and ask before calling. Replayable.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'products_to_display' => [
                'type' => 'integer',
                'description' => 'Products to display on the home page, 1 or more.',
            ],
            'module_active' => [
                'type' => 'boolean',
                'description' => 'As somcp_get_top_sellers_block returns it, accepted unchanged only.',
            ],
            'next' => [
                'type' => 'string',
                'description' => 'As somcp_get_top_sellers_block returns it, accepted unchanged only.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateTopSellersBlock($products_to_display = null, $module_active = null, $next = null): string
    {
        return $this->call('somcp_update_top_sellers_block', [
            'products_to_display' => $products_to_display,
            'module_active' => $module_active,
            'next' => $next,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_use_theme',
        title: 'Use a theme',
        description: 'Puts a theme in place on this shop, as Use this theme on its card of Design > Theme & Logo: the storefront changes, and the modules, hooks and image sizes of the theme are applied. Only Classic, Hummingbird and their child themes; name comes from somcp_get_theme. Name the theme that leaves and the one that comes and ask before calling, then read the warning back. Replayable: the theme already in use answers changed false.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'appearance']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of an installed theme, the name field of somcp_get_theme (theme or other_themes): Classic, Hummingbird or one of their child themes.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function useTheme($name = null): string
    {
        return $this->call('somcp_use_theme', [
            'name' => $name,
        ]);
    }
}

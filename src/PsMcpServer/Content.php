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
 * The content tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Content extends Tools
{
    #[PsMcpTool(
        name: 'somcp_create_cms_category',
        title: 'Create a CMS page category',
        description: 'Creates a page category of Design > Pages, as Add new page category then Save: Name, Displayed, Parent category, Description, Meta title, Meta description, Meta keywords (PrestaShop 8 only) and Friendly URL, per language for the texts. Only the Name is needed: the Friendly URL is then made from it, the category goes under Home and is displayed. Show the merchant the name and the parent before calling. Not replayable: a second call creates a second category, so when an answer is lost, look for it in somcp_list_cms_pages first; somcp_get_cms_category reads it.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'content']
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
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Name of the category, per ISO code, without ; = # { }, never empty.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Description, HTML per ISO code, cleaned as the back office cleans it.',
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Meta title, per ISO code, 255 characters at most.',
            ],
            'meta_description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Meta description, per ISO code, 512 characters at most.',
            ],
            'meta_keywords' => [
                'type' => [
                    'object',
                    'string',
                    'null',
                ],
                'description' => 'Merchant. The Meta keywords, per ISO code, PrestaShop 8 only.',
            ],
            'link_rewrite' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Friendly URL, per ISO code, made lower case and joined by hyphens.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Displayed: whether the category is shown on the storefront.',
            ],
            'id_parent' => [
                'type' => 'integer',
                'description' => 'Merchant. The Parent category, an id_cms_category of somcp_list_cms_pages; 1 is Home.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_cms_category returns it: the language its plain texts are in, filled alone when languages is left out.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function createCmsCategory($languages = null, $name = null, $description = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $link_rewrite = null, $active = null, $id_parent = null, $language = null): string
    {
        return $this->call('somcp_create_cms_category', [
            'languages' => $languages,
            'name' => $name,
            'description' => $description,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'link_rewrite' => $link_rewrite,
            'active' => $active,
            'id_parent' => $id_parent,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_cms_page',
        title: 'Create a CMS page',
        description: 'Creates a page of Design > Pages, as Add new page then Save: Title (required), Page content, Page category, Displayed (off by default), and its Meta title, meta description, Friendly URL (made from the Title when left out) and Indexation, per language for the texts. Show the merchant the title and the content and wait for their yes. Not replayable: a second call creates a second page; on a lost answer, read somcp_list_cms_pages first. To change a page: somcp_update_cms_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them; the other languages take the text of the default one.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Title of the page, per ISO code: 255 characters at most, without < > = { }, never empty.',
            ],
            'content' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Page content, HTML per ISO code, cleaned as the back office cleans it. Empty when left out.',
            ],
            'id_cms_category' => [
                'type' => 'integer',
                'description' => 'Merchant. The Page category, an id_cms_category of somcp_list_cms_pages. The root category (1) when left out.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Displayed: whether the page is shown on the storefront. False when left out, as the form opens.',
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Meta title, per ISO code: 255 at most; over 70 cut in search. Without < > = { }.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. Per ISO code: 512 at most; over 160 cut in search. Without < > = { }.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'link_rewrite' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Friendly URL, per ISO code: lower case words joined by hyphens, 128 characters at most. Made from the Title when left out.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. Meta keywords, per ISO code, comma separated; PrestaShop 8 only.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'indexation' => [
                'type' => 'boolean',
                'description' => 'Merchant. Indexation by search engines: whether the page may appear in search results. False when left out, as the form opens.',
            ],
        ],
        'required' => [
            'title',
        ],
        'additionalProperties' => false,
    ])]
    public function createCmsPage($languages = null, $title = null, $content = null, $id_cms_category = null, $active = null, $meta_title = null, $meta_description = null, $link_rewrite = null, $meta_keywords = null, $indexation = null): string
    {
        return $this->call('somcp_create_cms_page', [
            'languages' => $languages,
            'title' => $title,
            'content' => $content,
            'id_cms_category' => $id_cms_category,
            'active' => $active,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'link_rewrite' => $link_rewrite,
            'meta_keywords' => $meta_keywords,
            'indexation' => $indexation,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_cms_category',
        title: 'Delete a CMS page category',
        description: 'Deletes a page category of Design > Pages, as Delete, by the id_cms_category of somcp_list_cms_pages, one per call. Every category under it and every page they hold are deleted with it: the answer names them. Home (1) and a category holding the page customers accept at checkout are refused. Changes the shop and cannot be undone: ask first, naming the category and the pages and categories that go with it (somcp_get_cms_category, somcp_list_cms_pages). To hide it instead, use somcp_update_cms_category (active false).',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cms_category' => [
                'type' => 'integer',
                'description' => 'The page category to delete, from categories of somcp_list_cms_pages; 1 (Home) cannot be deleted.',
            ],
        ],
        'required' => [
            'id_cms_category',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCmsCategory($id_cms_category = null): string
    {
        return $this->call('somcp_delete_cms_category', [
            'id_cms_category' => $id_cms_category,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_cms_page',
        title: 'Delete a CMS page',
        description: 'Deletes a page of Design > Pages, as Delete, by the id_cms of somcp_list_cms_pages, one page per call: its texts go with it and the pages after it in its category move up one place. Answers the page it was. The page customers accept at checkout is refused. Changes the shop and cannot be undone: ask first, naming the page and its Title. To hide a page instead, use somcp_update_cms_page (active false).',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cms' => [
                'type' => 'integer',
                'description' => 'The CMS page to delete, from somcp_list_cms_pages.',
            ],
        ],
        'required' => [
            'id_cms',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteCmsPage($id_cms = null): string
    {
        return $this->call('somcp_delete_cms_page', [
            'id_cms' => $id_cms,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_cms_category',
        title: 'Read a CMS page category',
        description: 'Returns one page category of Design > Pages as its edit form shows it: Name, Displayed, Parent category, Description, Meta title, Meta description, Meta keywords (PrestaShop 8 only) and Friendly URL, with its level, position and how many pages and categories it holds. Take id_cms_category from categories of somcp_list_cms_pages, never guess one. For the pages of a category, use somcp_list_cms_pages.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cms_category' => [
                'type' => 'integer',
                'description' => 'Identifier of the page category, from categories of somcp_list_cms_pages.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the texts, which are translated; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_cms_category',
        ],
        'additionalProperties' => false,
    ])]
    public function getCmsCategory($id_cms_category = null, $language = null): string
    {
        return $this->call('somcp_get_cms_category', [
            'id_cms_category' => $id_cms_category,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_get_cms_page',
        title: 'Get a content page',
        description: 'Returns one CMS page as its edit form of Design > Pages shows it: page category, Title, Meta title, the title search engines read (seo_title), meta description, Friendly URL, the content as stored HTML, Indexation, Displayed, position and its storefront address. The SEO fields are named as somcp_update_cms_seo takes them. Take id_cms from somcp_list_cms_pages, never guess one. For the SEO checks of every page, use somcp_audit_cms_seo.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cms' => [
                'type' => 'integer',
                'description' => 'Identifier of the page, from somcp_list_cms_pages.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the texts, which are translated; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'required' => [
            'id_cms',
        ],
        'additionalProperties' => false,
    ])]
    public function getCmsPage($id_cms = null, $language = null): string
    {
        return $this->call('somcp_get_cms_page', [
            'id_cms' => $id_cms,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_cms_pages',
        title: 'List content pages',
        description: 'Lists the CMS pages of this shop as Design > Pages shows them, displayed or not, by category then position: id_cms, URL, Title, Meta title, Displayed and storefront address, without the content (somcp_get_cms_page). Also gives every page category with its id_cms_category. Identifiers are specific to each shop: take id_cms from here, never assume one. For the SEO checks, use somcp_audit_cms_seo; to change the SEO fields, somcp_update_cms_seo.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cms_category' => [
                'type' => 'integer',
                'description' => 'Only the pages of this page category, from categories[] of a previous call, not those of its sub-categories, as the screen shows one category at a time. Left out, the pages of every category.',
            ],
            'id_cms' => [
                'type' => 'integer',
                'description' => 'The ID filter: exactly this page, from pages[] of a previous call. A page the shop does not have gives an empty list.',
            ],
            'link_rewrite' => [
                'type' => 'string',
                'description' => 'The URL filter: part of the page URL alias, case-insensitive, as pages[].link_rewrite gives it. Left out, every page.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'The Displayed filter: true for displayed pages only, false for hidden ones only. Left out, both.',
            ],
            'title' => [
                'type' => 'string',
                'description' => 'Part of the page Title, case-insensitive. Left out, every page.',
            ],
            'meta_title' => [
                'type' => 'string',
                'description' => 'The Meta title filter: part of the page Meta title, case-insensitive, as pages[].meta_title gives it. Left out, every page.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the texts, which are translated; a code the shop does not have is refused. The shop default language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listCmsPages($id_cms_category = null, $id_cms = null, $link_rewrite = null, $active = null, $title = null, $meta_title = null, $language = null): string
    {
        return $this->call('somcp_list_cms_pages', [
            'id_cms_category' => $id_cms_category,
            'id_cms' => $id_cms,
            'link_rewrite' => $link_rewrite,
            'active' => $active,
            'title' => $title,
            'meta_title' => $meta_title,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_cms_category',
        title: 'Update a CMS page category',
        description: 'Changes one page category of Design > Pages, as Edit then Save: Name, Displayed, Parent category, Description, Meta title, Meta description, Meta keywords (PrestaShop 8 only) and Friendly URL, per language for the texts; only what is given. What somcp_get_cms_category returns can be given back. Read the category first and show the merchant what changes before calling. Not its pages (somcp_update_cms_page). Replayable: the same call twice changes nothing the second time.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'content']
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
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Name of the category, per ISO code, without ; = # { }, never empty.',
            ],
            'description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Description, HTML per ISO code, cleaned as the back office cleans it.',
            ],
            'meta_title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Meta title, per ISO code, 255 characters at most.',
            ],
            'meta_description' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Meta description, per ISO code, 512 characters at most.',
            ],
            'meta_keywords' => [
                'type' => [
                    'object',
                    'string',
                    'null',
                ],
                'description' => 'Merchant. The Meta keywords, per ISO code, PrestaShop 8 only.',
            ],
            'link_rewrite' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Friendly URL, per ISO code, made lower case and joined by hyphens.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Displayed: whether the category is shown on the storefront.',
            ],
            'id_parent' => [
                'type' => 'integer',
                'description' => 'Merchant. The Parent category, an id_cms_category of somcp_list_cms_pages; 1 is Home.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_cms_category returns it: the language its plain texts are in, filled alone when languages is left out.',
            ],
            'id_cms_category' => [
                'type' => 'integer',
                'description' => 'The page category to change, from categories of somcp_list_cms_pages.',
            ],
            'parent_name' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
            'level_depth' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
            'position' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
            'pages_count' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
            'categories_count' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
            'date_add' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
            'date_upd' => [
                'description' => 'As somcp_get_cms_category returns it, accepted unchanged only: worked out by the shop.',
            ],
        ],
        'required' => [
            'id_cms_category',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCmsCategory($languages = null, $name = null, $description = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $link_rewrite = null, $active = null, $id_parent = null, $language = null, $id_cms_category = null, $parent_name = null, $level_depth = null, $position = null, $pages_count = null, $categories_count = null, $date_add = null, $date_upd = null): string
    {
        return $this->call('somcp_update_cms_category', [
            'languages' => $languages,
            'name' => $name,
            'description' => $description,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'link_rewrite' => $link_rewrite,
            'active' => $active,
            'id_parent' => $id_parent,
            'language' => $language,
            'id_cms_category' => $id_cms_category,
            'parent_name' => $parent_name,
            'level_depth' => $level_depth,
            'position' => $position,
            'pages_count' => $pages_count,
            'categories_count' => $categories_count,
            'date_add' => $date_add,
            'date_upd' => $date_upd,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_cms_page',
        title: 'Change a CMS page',
        description: 'Changes the Title, Page content, Page category and Displayed of one page of Design > Pages, as Edit then Save, in the languages filled; only what is given. What somcp_get_cms_page returns can be given back. Read the page first and show the merchant the new text before calling. Not the Meta title, meta description, Friendly URL or Indexation (somcp_update_cms_seo). Replayable: the same call twice changes nothing the second time.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'content']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_cms' => [
                'type' => 'integer',
                'description' => 'The CMS page to change, from somcp_list_cms_pages.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'title' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Title of the page, per ISO code: 255 characters at most, without < > = { }, never empty.',
            ],
            'content' => [
                'type' => [
                    'object',
                    'string',
                ],
                'description' => 'Merchant. The Page content, HTML per ISO code, cleaned as the back office cleans it; an empty text empties the page in that language.',
            ],
            'id_cms_category' => [
                'type' => 'integer',
                'description' => 'Merchant. The Page category, an id_cms_category of somcp_list_cms_pages.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'Merchant. Displayed: whether the page is shown on the storefront.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_cms_page returns it: the language its plain texts are in, filled alone when languages is left out.',
            ],
            'meta_title' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_seo.',
            ],
            'meta_description' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_seo.',
            ],
            'link_rewrite' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_seo.',
            ],
            'meta_keywords' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_seo.',
            ],
            'indexation' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_seo.',
            ],
            'position' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - the merchant changes it in Design > Pages.',
            ],
            'seo_title' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: worked out by the shop from the Meta title and the Title.',
            ],
            'url' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: worked out by the shop from the Friendly URL.',
            ],
        ],
        'required' => [
            'id_cms',
        ],
        'additionalProperties' => false,
    ])]
    public function updateCmsPage($id_cms = null, $languages = null, $title = null, $content = null, $id_cms_category = null, $active = null, $language = null, $meta_title = null, $meta_description = null, $link_rewrite = null, $meta_keywords = null, $indexation = null, $position = null, $seo_title = null, $url = null): string
    {
        return $this->call('somcp_update_cms_page', [
            'id_cms' => $id_cms,
            'languages' => $languages,
            'title' => $title,
            'content' => $content,
            'id_cms_category' => $id_cms_category,
            'active' => $active,
            'language' => $language,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'link_rewrite' => $link_rewrite,
            'meta_keywords' => $meta_keywords,
            'indexation' => $indexation,
            'position' => $position,
            'seo_title' => $seo_title,
            'url' => $url,
        ]);
    }
}

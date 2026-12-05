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
 * The seo tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Seo extends Tools
{
    #[PsMcpTool(
        name: 'somcp_audit_brand_seo',
        title: 'Audit the SEO of brands',
        description: 'Lists the brands whose search engine fields or descriptions have a problem, one entry per brand and language, each issue with its check and the value at fault: meta_title_missing, meta_title_too_long (over 70 characters), meta_description_missing, meta_description_short (under 70 characters), meta_description_long (over 160), description_missing, no_logo, inactive_with_products (a disabled brand still on products of the shop, value is their number). Every brand is listed with active; counts gives the entries per check. Read only. To fix a brand use somcp_update_manufacturer.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one language of the shop, for example en. Every language of the shop when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function auditBrandSeo($language = null): string
    {
        return $this->call('somcp_audit_brand_seo', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_category_seo',
        title: 'Audit the SEO of categories',
        description: 'Lists the categories of this shop whose search engine fields of Catalog > Categories > Edit have a problem, one entry per category and language, each with the checks that failed and the value at fault (empty for a missing one). Root and Home are left out; displayed categories only by default. counts gives the entries per check over every category audited, total_count those with an issue: read the next page with offset rather than conclude from one page. Read only. To fix a category use somcp_update_category.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one language of the shop, for example en. Every language of the shop when left out.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true (the default) for displayed categories only - hidden categories rank for nothing - false for hidden categories only.',
            ],
            'checks' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                    'enum' => [
                        'meta_title_missing',
                        'meta_title_too_long',
                        'meta_title_duplicate',
                        'meta_description_missing',
                        'meta_description_short',
                        'meta_description_long',
                        'description_missing',
                        'link_rewrite_duplicate',
                        'empty_category',
                        'no_cover_image',
                    ],
                ],
                'description' => 'Only these checks, all of them when left out. Meta title over 70 characters, meta description under 70 or over 160; empty_category and no_cover_image are per category.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many entries to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many entries to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function auditCategorySeo($language = null, $active = null, $checks = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_audit_category_seo', [
            'language' => $language,
            'active' => $active,
            'checks' => $checks,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_cms_seo',
        title: 'Audit the SEO of CMS pages',
        description: 'Lists the CMS pages of this shop, displayed or not, whose search engine fields fail a check: one entry per page and language with the failed checks and the value at fault, and counts per check. title, meta_title and seo_title are named as in somcp_get_cms_page; seo_title is the one checked. Checks: meta_title_too_long (over 70 characters), meta_title_duplicate, meta_description_missing, meta_description_short (under 70), meta_description_long (over 160), content_short (under 150 words), link_rewrite_duplicate, not_indexable. Read only. To fix them use somcp_update_cms_seo.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one language of the shop, for example en. Every language of the shop when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function auditCmsSeo($language = null): string
    {
        return $this->call('somcp_audit_cms_seo', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_page',
        title: 'Audit a public page of the shop',
        description: 'Fetches one public page of this shop as a visitor without an account, and returns what a search engine reads there: status and redirects, title, meta tags, canonical, hreflang, headings, images without alt, links, JSON-LD, Open Graph and warnings (each a code and why; a title over 70 characters, a description over 160, a page over 2 seconds). url is a full address on one of the shop\'s domains or a path such as /en/3-clothes; anything else is refused. Use it after a change to check what the theme prints. For the stored SEO fields, use somcp_audit_product_seo and the other audits.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'url' => [
                'type' => 'string',
                'description' => 'An address of this shop, for example https://shop.example/en/3-clothes, or a path from the root of its domain such as /en/3-clothes. / is the home page.',
            ],
        ],
        'required' => [
            'url',
        ],
        'additionalProperties' => false,
    ])]
    public function auditPage($url = null): string
    {
        return $this->call('somcp_audit_page', [
            'url' => $url,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_product_entities',
        title: 'Audit how complete products are for answer engines',
        description: 'Scores how complete each product is for an assistant answering a buyer, least complete first, naming what is missing with the labels of the product page. Eleven criteria of equal weight, score 100 x filled / 11: brand, GTIN (EAN-13, UPC or ISBN), MPN, 3 or more features, a description of 150 words or more, summary, 3 or more images each with a caption, weight, condition shown, a category below Home, meta description. Texts in one language. Read only. To fill the gaps use somcp_update_product; what the page prints: somcp_audit_product_schema; meta texts in detail: somcp_audit_product_seo.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'active' => [
                'type' => 'boolean',
                'description' => 'true (the default) for active products only, false for disabled products only. The same Status filter as somcp_search_products.',
            ],
            'max_score' => [
                'type' => 'integer',
                'description' => 'Only products scoring at or under this, from 0 to 100. All of them when left out.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one language of the shop, for example en. The shop default language when left out.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many products to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many products to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function auditProductEntities($active = null, $max_score = null, $language = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_audit_product_entities', [
            'active' => $active,
            'max_score' => $max_score,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_product_schema',
        title: 'Compare a product page with its structured data',
        description: 'Fetches the public page of one product, as a visitor, and compares its JSON-LD Product with the product page of the back office: name, brand, Reference, MPN, barcodes, condition, price with tax, currency and stock. Gives what is printed, mismatches and missing fields. Never guess id_product: take it from somcp_search_products. For the stored fields alone use somcp_get_product; for the meta tags somcp_audit_product_seo; for any other page somcp_audit_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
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
                'description' => 'One combination of that product, from somcp_get_product combinations[].id_product_attribute: the page of that combination. Refused if it belongs to another product.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of the page\'s language, for example fr: one of the shop\'s active languages, refused otherwise. The shop default is used when left out.',
            ],
        ],
        'required' => [
            'id_product',
        ],
        'additionalProperties' => false,
    ])]
    public function auditProductSchema($id_product = null, $id_product_attribute = null, $language = null): string
    {
        return $this->call('somcp_audit_product_schema', [
            'id_product' => $id_product,
            'id_product_attribute' => $id_product_attribute,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_product_seo',
        title: 'Audit the SEO of products',
        description: 'Lists the products of this shop whose search engine fields of Catalog > Products > SEO have a problem, one entry per product and language, each with the checks that failed and the value at fault. Product-wide checks (no_image, no_brand, no_gtin, inactive_without_redirect) repeat on each language entry. Active products only by default. counts gives the entries per check over the catalogue, total_count those with an issue: read the next page with offset rather than conclude from one page. Read only. To read or fix a product use somcp_get_product or somcp_update_product.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one language of the shop, for example en. Every language of the shop when left out.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true (the default) for active products only - hidden products rank for nothing - false for disabled products only, the Status filter of somcp_search_products.',
            ],
            'checks' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                    'enum' => [
                        'meta_title_missing',
                        'meta_title_too_long',
                        'meta_title_duplicate',
                        'meta_description_missing',
                        'meta_description_short',
                        'meta_description_long',
                        'link_rewrite_duplicate',
                        'description_short',
                        'image_legend_missing',
                        'no_image',
                        'no_brand',
                        'no_gtin',
                        'inactive_without_redirect',
                    ],
                ],
                'description' => 'Only these checks, all when left out. Meta title over 70 characters, meta description under 70 or over 160, description_short under 150 words; inactive_without_redirect needs active false.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many entries to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many entries to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function auditProductSeo($language = null, $active = null, $checks = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_audit_product_seo', [
            'language' => $language,
            'active' => $active,
            'checks' => $checks,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_sitemap',
        title: 'Audit the shop\'s sitemaps',
        description: 'Reads the XML sitemaps the Google sitemap module generated for this shop: files and address counts, frequency, excluded pages and image-file check of its screen, whether robots.txt announces the index, active products missing, disabled products still listed, and a sample of addresses fetched as a visitor. Read only; never generates the sitemap. For robots.txt itself, use somcp_get_robots_txt; for the links of the pages, somcp_check_links.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'sample' => [
                'type' => 'integer',
                'minimum' => 0,
                'maximum' => 100,
                'description' => 'Listed addresses to fetch and check, 20 by default, 0 to 100.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of a shop language: only its sitemap files. Every language when left out.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function auditSitemap($sample = null, $language = null): string
    {
        return $this->call('somcp_audit_sitemap', [
            'sample' => $sample,
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_audit_store_policies',
        title: 'Audit the store policy pages',
        description: 'Checks the pages buyers and answer engines look for before trusting a shop - legal notice, terms, shipping, returns, privacy, about us, contact: found or not and how, Displayed, Indexation by search engines, word count, linked from the home page - plus the terms, returns and delivery time settings. Read only; what the pages say stays the merchant\'s responsibility. Use somcp_get_cms_page for one page, somcp_audit_cms_seo for their SEO fields.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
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
    public function auditStorePolicies($language = null): string
    {
        return $this->call('somcp_audit_store_policies', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_check_ai_crawler_access',
        title: 'Check whether AI crawlers can read the shop',
        description: 'Says whether the main AI crawlers (GPTBot, ClaudeBot, PerplexityBot, Google-Extended, Bingbot and more) may read the shop: for each, whether its robots.txt lets it fetch the home, a product and a category page, with the rule deciding it, and whether those pages tell it not to index them (robots meta or header). Reads the file and the pages the way somcp_get_robots_txt and somcp_audit_page do. Read only; reporting only, opening the shop to a crawler stays the merchant\'s choice. Use somcp_get_robots_txt for the whole file, somcp_generate_robots_txt to write it, somcp_audit_page for a page\'s SEO.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function checkAiCrawlerAccess(): string
    {
        return $this->call('somcp_check_ai_crawler_access', []);
    }

    #[PsMcpTool(
        name: 'somcp_check_links',
        title: 'Check the links of the shop\'s public pages',
        description: 'Follows the internal links of this shop\'s public pages from a starting page, breadth first, as a visitor without an account, and reports broken links (with the pages linking to them), redirect chains, pages slower than 2 seconds and the number of external links, which are never fetched. url takes the same forms as somcp_audit_page (a full address on one of the shop\'s domains or a path such as /en/3-clothes; / by default). At most max_pages pages and 60 seconds per call. For one page in detail, use somcp_audit_page; for the SEO texts stored in the database, the audit tools of this section.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'url' => [
                'type' => 'string',
                'description' => 'The starting page: an address of this shop, for example https://shop.example/en/3-clothes, or a path from the root of its domain such as /en/3-clothes. / is the home page, used when left out.',
            ],
            'max_pages' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 200,
                'description' => 'Pages fetched at most, 50 by default, 1 to 200.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function checkLinks($url = null, $max_pages = null): string
    {
        return $this->call('somcp_check_links', [
            'url' => $url,
            'max_pages' => $max_pages,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_meta_page',
        title: 'Add a shop page to SEO & URLs',
        description: 'Adds a page to Shop Parameters > Traffic & SEO > SEO & URLs, as Add new page: a page name taken from addable_pages of somcp_list_meta_pages, never guessed, with its Page title, Meta description and Rewritten URL per ISO code; the Rewritten URL is required in the default language. Same rules as somcp_update_meta_page. One page per call. Changes the shop: ask first. A page already there is refused: change it with somcp_update_meta_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'page' => [
                'type' => 'string',
                'description' => 'The Page name, one of addable_pages of somcp_list_meta_pages, for example order-return or module-productcomments-listcomments.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text given must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_list_meta_pages returns it: the language its plain texts are in, filled alone when languages is left out.',
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Page title, per ISO code: 128 at most; over 70 cut in search. Without < > = { }.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Meta description, per ISO code: 255 at most; over 160 cut in search. Without < > = { }.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Meta keywords, per ISO code, separated by commas: 255 characters at most. PrestaShop 8 only.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'link_rewrite' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Rewritten URL, per ISO code: letters, digits and hyphens, required in the default language, unique; an empty language takes the default one.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
        ],
        'required' => [
            'page',
        ],
        'additionalProperties' => false,
    ])]
    public function createMetaPage($page = null, $languages = null, $language = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $link_rewrite = null): string
    {
        return $this->call('somcp_create_meta_page', [
            'page' => $page,
            'languages' => $languages,
            'language' => $language,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'link_rewrite' => $link_rewrite,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_create_search_engine',
        title: 'Create a search engine',
        description: 'Adds a search engine to Shop Parameters > Traffic & SEO > Search Engines, as Add new search engine: its Server (a host name or part of one, such as google) and its GET variable (the part of the address that holds the words a visitor typed), so the keyword statistics read them. One row per call. Changes the shop: ask first. A server already listed is refused: change that row with somcp_update_search_engine; read the rows with somcp_list_search_engines.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'server' => [
                'type' => 'string',
                'description' => 'The Server: a host name or a part of one, such as google or search.yahoo, 64 characters at most, kept in lower case. Not one another row already has.',
            ],
            'get_variable' => [
                'type' => 'string',
                'description' => 'The $_GET variable of the search engine\'s address that holds the words typed, such as q: letters, digits, _ and - only, 16 characters at most.',
            ],
        ],
        'required' => [
            'server',
            'get_variable',
        ],
        'additionalProperties' => false,
    ])]
    public function createSearchEngine($server = null, $get_variable = null): string
    {
        return $this->call('somcp_create_search_engine', [
            'server' => $server,
            'get_variable' => $get_variable,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_meta_page',
        title: 'Delete a shop page from SEO & URLs',
        description: 'Deletes a page of Shop Parameters > Traffic & SEO > SEO & URLs, as its Delete action: one page per call, its Page title, Meta description and Rewritten URL in every language with it. Answers the texts it had, to create it again. Cannot be undone: ask first, naming the page and its Rewritten URL. Take id_meta from somcp_list_meta_pages; to empty a text use somcp_update_meta_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_meta' => [
                'type' => 'integer',
                'description' => 'The page to delete, from somcp_list_meta_pages.',
            ],
        ],
        'required' => [
            'id_meta',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteMetaPage($id_meta = null): string
    {
        return $this->call('somcp_delete_meta_page', [
            'id_meta' => $id_meta,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_delete_search_engine',
        title: 'Delete a search engine',
        description: 'Deletes a search engine of Shop Parameters > Traffic & SEO > Search Engines, as Delete, by the id_search_engine of somcp_list_search_engines, one row per call. Answers the row it was, so it can be added again with somcp_create_search_engine. The keywords of its visitors stop being read; those already read stay. Changes the shop and cannot be undone: ask first, naming the Server. To correct a row, use somcp_update_search_engine.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_search_engine' => [
                'type' => 'integer',
                'description' => 'The ID of the row, from somcp_list_search_engines.',
            ],
        ],
        'required' => [
            'id_search_engine',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteSearchEngine($id_search_engine = null): string
    {
        return $this->call('somcp_delete_search_engine', [
            'id_search_engine' => $id_search_engine,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_generate_llms_txt',
        title: 'Generate the llms.txt file',
        description: 'Writes llms.txt at the shop root, a plain text summary for AI tools, from the shop\'s own data: name, summary, main categories, policy and information pages, contact page. A proposed convention, not a standard: no crawler is bound to read it. A file written by hand is replaced only with overwrite: read it first with somcp_get_llms_txt, show the merchant what will go, and call once they agree. One language per file; on a multistore installation every shop shares it. Not to be retried: if the answer is lost, read the file with somcp_get_llms_txt. For robots.txt use somcp_generate_robots_txt.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'language' => [
                'type' => 'string',
                'description' => 'ISO code of one of the shop\'s active languages, for example fr, the language of the file and of its links; the shop default when left out; a code the shop does not have is refused.',
            ],
            'summary' => [
                'type' => 'string',
                'description' => 'The paragraph describing the shop, written with the merchant; the home page meta description when left out; 1000 characters at most.',
            ],
            'max_categories' => [
                'type' => 'integer',
                'description' => 'How many of the first categories under Home, in their Position order, to list: 20 by default, 100 at most.',
            ],
            'overwrite' => [
                'type' => 'boolean',
                'description' => 'Required to replace a file somcp did not write, that is one without its marker. A file somcp wrote is always replaced.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function generateLlmsTxt($language = null, $summary = null, $max_categories = null, $overwrite = null): string
    {
        return $this->call('somcp_generate_llms_txt', [
            'language' => $language,
            'summary' => $summary,
            'max_categories' => $max_categories,
            'overwrite' => $overwrite,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_generate_robots_txt',
        title: 'Generate the robots.txt file',
        description: 'Writes robots.txt again from PrestaShop\'s rules, as the Generate robots.txt file button of Shop Parameters > Traffic & SEO does. Lines written by hand are lost: read the file first with somcp_get_robots_txt, show the merchant what will go, and call only once they agree. On a multistore installation the file is shared by every shop and its Sitemap line is this shop\'s. Not to be retried: if the answer is lost, read the file with somcp_get_robots_txt to see whether it was written.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function generateRobotsTxt(): string
    {
        return $this->call('somcp_generate_robots_txt', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_llms_txt',
        title: 'Read the llms.txt file',
        description: 'Reads the shop\'s llms.txt, the plain text summary some AI tools look for at the root of a site, if it has one, and says whether somcp wrote it. llms.txt is a proposed convention, not a standard: no crawler or assistant is bound to read it. On a multistore installation the file is shared by every shop. Read only, it never writes the file. For robots.txt use somcp_get_robots_txt; to know whether AI crawlers may read the shop use somcp_check_ai_crawler_access.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getLlmsTxt(): string
    {
        return $this->call('somcp_get_llms_txt', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_robots_txt',
        title: 'Read the robots.txt file',
        description: 'Reads the shop\'s robots.txt, the file that tells search engines which addresses not to crawl, and says what it blocks: its groups of rules in order, its Sitemap lines, and warnings such as a group blocking the whole site, a rule blocking a real product or category, no sitemap, or a shop in a folder where search engines never read the file. On a multistore installation the file is shared by every shop. Read only. To write it again, use somcp_generate_robots_txt.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getRobotsTxt(): string
    {
        return $this->call('somcp_get_robots_txt', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_seo_settings',
        title: 'Read the SEO and URL settings',
        description: 'Reads the shop\'s SEO and URL settings and says which ones cost rankings: friendly and accented URLs, the canonical redirect, HTTPS, the shop domains, the URL patterns of each page type and whether they were changed, robots.txt, the sitemap module, the languages in the addresses, and warnings. A setting the version lacks is null. Change the patterns with somcp_update_url_schema, accented URLs, the canonical redirect and attributes in titles with somcp_update_seo_settings; the rest stays in the back office. For the shop\'s own pages, use somcp_list_meta_pages.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getSeoSettings(): string
    {
        return $this->call('somcp_get_seo_settings', []);
    }

    #[PsMcpTool(
        name: 'somcp_list_meta_pages',
        title: 'List the shop pages and their SEO',
        description: 'Lists the shop\'s own pages of Shop Parameters > Traffic & SEO - home, contact, new products, best sales, search, account, checkout and module pages - with id_meta, the page name and, in one language, the Page title, Meta description, Meta keywords (PrestaShop 8, null on 9), Rewritten URL and public address. configurable is false for the product, category and CMS templates: their texts come from each product, category or page, and they have no address. addable_pages: the page names somcp_create_meta_page takes. Read only. To change a page, use somcp_update_meta_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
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
    public function listMetaPages($language = null): string
    {
        return $this->call('somcp_list_meta_pages', [
            'language' => $language,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_search_engines',
        title: 'List the search engines',
        description: 'Lists the search engines of Shop Parameters > Traffic & SEO > Search Engines: each id_search_engine, Server and GET variable, the part of a referrer\'s address that holds the words a visitor typed, which the keyword statistics are built from. Filters, sort and paging of that list. Read only. Not for the keywords visitors typed (the statistics) nor the shop\'s own search (Shop Parameters > Search).',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_search_engine' => [
                'type' => 'integer',
                'description' => 'Keep the row with this identifier (ID), as the filter of the list: an identifier no row has gives an empty list.',
            ],
            'server' => [
                'type' => 'string',
                'description' => 'Part of the Server, without case, as the Server filter of the list.',
            ],
            'get_variable' => [
                'type' => 'string',
                'description' => 'Part of the GET variable, without case, as the filter of the list.',
            ],
            'sort' => [
                'type' => 'string',
                'enum' => [
                    'id_asc',
                    'id_desc',
                    'server_asc',
                    'server_desc',
                    'get_variable_asc',
                    'get_variable_desc',
                ],
                'description' => 'Order of the results: the sortable columns of the back office list (ID, Server, GET variable), each way. By ID (id_asc) by default, as the screen.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many rows to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listSearchEngines($id_search_engine = null, $server = null, $get_variable = null, $sort = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_search_engines', [
            'id_search_engine' => $id_search_engine,
            'server' => $server,
            'get_variable' => $get_variable,
            'sort' => $sort,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_cms_seo',
        title: 'Change the SEO of a CMS page',
        description: 'Changes the Meta title, meta description, Friendly URL and Indexation of one CMS page, like its form in Design > Pages, in the languages filled. Not the Title or the content; what somcp_get_cms_page returns can be given back. Any page, from somcp_list_cms_pages; somcp_audit_cms_seo finds those to fix. Read the page with somcp_get_cms_page first and show the merchant the new values; warn that a new friendly URL breaks the old address of a displayed page. Nothing is written until the whole call is valid. One page per call. Not to be retried on a lost answer: check with somcp_get_cms_page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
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
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Meta title of the page form, per ISO code: 255 at most; over 70 cut in search. Without < > = { }; an empty text removes it.',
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
                'description' => 'Assistant, approved by the merchant. The friendly URL, per ISO code: lower case words joined by hyphens, 128 characters at most, never empty.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. Meta keywords of the page form, per ISO code, comma separated; PrestaShop 8 only.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'indexation' => [
                'type' => 'boolean',
                'description' => 'Merchant. Indexation by search engines: whether the page may appear in search results. Legal pages are often kept out on purpose: ask before changing it.',
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_get_cms_page returns it: the language its plain texts are in, filled alone when languages is left out.',
            ],
            'title' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_page.',
            ],
            'content' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_page.',
            ],
            'id_cms_category' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_page.',
            ],
            'active' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - change it with somcp_update_cms_page.',
            ],
            'position' => [
                'description' => 'As somcp_get_cms_page returns it, accepted unchanged only: not changed by this tool - the merchant changes it in Design > Pages > Edit.',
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
    public function updateCmsSeo($id_cms = null, $languages = null, $meta_title = null, $meta_description = null, $link_rewrite = null, $meta_keywords = null, $indexation = null, $language = null, $title = null, $content = null, $id_cms_category = null, $active = null, $position = null, $seo_title = null, $url = null): string
    {
        return $this->call('somcp_update_cms_seo', [
            'id_cms' => $id_cms,
            'languages' => $languages,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'link_rewrite' => $link_rewrite,
            'meta_keywords' => $meta_keywords,
            'indexation' => $indexation,
            'language' => $language,
            'title' => $title,
            'content' => $content,
            'id_cms_category' => $id_cms_category,
            'active' => $active,
            'position' => $position,
            'seo_title' => $seo_title,
            'url' => $url,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_meta_page',
        title: 'Change the SEO of a shop page',
        description: 'Changes the Page title, Meta description and Rewritten URL of one of the shop\'s own pages, in the languages filled, as the page form of Shop Parameters > Traffic & SEO does. Meta keywords exist on PrestaShop 8 only. Take id_meta from somcp_list_meta_pages, never guess one, and show the merchant the new values first: a new Rewritten URL breaks the old address. Pages whose configurable is false are refused; for a CMS page, use somcp_update_cms_seo. One page per call. Not to be retried: if the answer is lost, read it with somcp_list_meta_pages, whose item given back whole changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_meta' => [
                'type' => 'integer',
                'description' => 'The page to change, from somcp_list_meta_pages.',
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to fill, among the active languages of the shop. All of them by default. Every text must then be given in each of them.',
                'items' => [
                    'type' => 'string',
                ],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'As somcp_list_meta_pages returns it: the language its plain texts are in, filled alone when languages is left out.',
            ],
            'meta_title' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Page title, per ISO code: 128 at most; over 70 cut in search. Without < > = { }; an empty text removes it.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_description' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Meta description, per ISO code: 255 at most; over 160 cut in search. Without < > = { }.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'meta_keywords' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Meta keywords, per ISO code, separated by commas: 255 characters at most; an empty text removes them. PrestaShop 8 only.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'link_rewrite' => [
                'type' => 'object',
                'description' => 'Assistant, approved by the merchant. The Rewritten URL, per ISO code: letters, digits and hyphens, 254 characters at most, required in the default language, unique in the shop. The home page has none.',
                'additionalProperties' => [
                    'type' => 'string',
                ],
            ],
            'page' => [
                'description' => 'Read by somcp_list_meta_pages: taken only as the list gives it, so an item can be given back whole.',
            ],
            'url' => [
                'description' => 'Read by somcp_list_meta_pages: taken only as the list gives it, so an item can be given back whole.',
            ],
            'configurable' => [
                'description' => 'Read by somcp_list_meta_pages: taken only as the list gives it, so an item can be given back whole.',
            ],
        ],
        'required' => [
            'id_meta',
        ],
        'additionalProperties' => false,
    ])]
    public function updateMetaPage($id_meta = null, $languages = null, $language = null, $meta_title = null, $meta_description = null, $meta_keywords = null, $link_rewrite = null, $page = null, $url = null, $configurable = null): string
    {
        return $this->call('somcp_update_meta_page', [
            'id_meta' => $id_meta,
            'languages' => $languages,
            'language' => $language,
            'meta_title' => $meta_title,
            'meta_description' => $meta_description,
            'meta_keywords' => $meta_keywords,
            'link_rewrite' => $link_rewrite,
            'page' => $page,
            'url' => $url,
            'configurable' => $configurable,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_search_engine',
        title: 'Change a search engine',
        description: 'Changes a search engine of Shop Parameters > Traffic & SEO > Search Engines, as Edit: its Server and its GET variable, by the id_search_engine of somcp_list_search_engines. Only the fields given change, under the rules of somcp_create_search_engine; the row given back as read changes nothing. One row per call. Changes the shop: ask first. To add a row, use somcp_create_search_engine.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_search_engine' => [
                'type' => 'integer',
                'description' => 'The ID of the row, from somcp_list_search_engines.',
            ],
            'server' => [
                'type' => 'string',
                'description' => 'The new Server: a host name or a part of one, such as google or search.yahoo, 64 characters at most, kept in lower case. Not one another row has.',
            ],
            'get_variable' => [
                'type' => 'string',
                'description' => 'The new $_GET variable that holds the words typed, such as q: letters, digits, _ and - only, 16 characters at most.',
            ],
        ],
        'required' => [
            'id_search_engine',
        ],
        'additionalProperties' => false,
    ])]
    public function updateSearchEngine($id_search_engine = null, $server = null, $get_variable = null): string
    {
        return $this->call('somcp_update_search_engine', [
            'id_search_engine' => $id_search_engine,
            'server' => $server,
            'get_variable' => $get_variable,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_seo_settings',
        title: 'Change the SEO and URL settings',
        description: 'Changes three settings of Shop Parameters > Traffic & SEO > SEO & URLs, as Save: Accented URL, Redirect to the canonical URL and Display attributes in the product meta title. Only the fields given change; the read of somcp_get_seo_settings given back whole changes nothing. Friendly URL, the language prefix, the Apache options and the shop URL stay with the back office; the URL patterns are changed with somcp_update_url_schema. Changes the shop: ask first.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'accented_urls' => [
                'type' => 'boolean',
                'description' => 'Accented URL: whether a Friendly URL may hold accented letters.',
            ],
            'canonical_redirect' => [
                'type' => 'string',
                'enum' => [
                    'none',
                    '302',
                    '301',
                ],
                'description' => 'Redirect to the canonical URL: none, 302 (while setting up the shop) or 301 (once it is live).',
            ],
            'product_attributes_in_title' => [
                'type' => 'boolean',
                'description' => 'Display attributes in the product meta title of a product page with a combination.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateSeoSettings($accented_urls = null, $canonical_redirect = null, $product_attributes_in_title = null): string
    {
        return $this->call('somcp_update_seo_settings', [
            'accented_urls' => $accented_urls,
            'canonical_redirect' => $canonical_redirect,
            'product_attributes_in_title' => $product_attributes_in_title,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_url_schema',
        title: 'Change the schema of URLs',
        description: 'Changes the Schema of URLs of Shop Parameters > Traffic & SEO > SEO & URLs, as Save: the pattern of the addresses of the products, categories, suppliers, brands, pages and page categories, the routes of somcp_get_seo_settings given back with a new pattern. The default pattern of the version restores the default. The route to modules stays with the back office. Every address of a route changed moves: ask first, showing the old and new pattern.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'seo']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'routes' => [
                'type' => 'object',
                'description' => 'The routes to change, by the names of somcp_get_seo_settings: product, category, supplier, brand, cms, cms_category. Each {pattern}, as the read gives it.',
                'properties' => [
                    'product' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => [
                                'type' => 'string',
                                'description' => 'The pattern, with the keywords of the route in braces, such as {id}-{rewrite}; {id} is always required.',
                            ],
                            'customized' => [
                                'type' => 'boolean',
                                'description' => 'As the read gives it; worked out by the shop.',
                            ],
                        ],
                        'required' => [
                            'pattern',
                        ],
                        'additionalProperties' => false,
                    ],
                    'category' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => [
                                'type' => 'string',
                                'description' => 'The pattern, with the keywords of the route in braces, such as {id}-{rewrite}; {id} is always required.',
                            ],
                            'customized' => [
                                'type' => 'boolean',
                                'description' => 'As the read gives it; worked out by the shop.',
                            ],
                        ],
                        'required' => [
                            'pattern',
                        ],
                        'additionalProperties' => false,
                    ],
                    'brand' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => [
                                'type' => 'string',
                                'description' => 'The pattern, with the keywords of the route in braces, such as {id}-{rewrite}; {id} is always required.',
                            ],
                            'customized' => [
                                'type' => 'boolean',
                                'description' => 'As the read gives it; worked out by the shop.',
                            ],
                        ],
                        'required' => [
                            'pattern',
                        ],
                        'additionalProperties' => false,
                    ],
                    'supplier' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => [
                                'type' => 'string',
                                'description' => 'The pattern, with the keywords of the route in braces, such as {id}-{rewrite}; {id} is always required.',
                            ],
                            'customized' => [
                                'type' => 'boolean',
                                'description' => 'As the read gives it; worked out by the shop.',
                            ],
                        ],
                        'required' => [
                            'pattern',
                        ],
                        'additionalProperties' => false,
                    ],
                    'cms' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => [
                                'type' => 'string',
                                'description' => 'The pattern, with the keywords of the route in braces, such as {id}-{rewrite}; {id} is always required.',
                            ],
                            'customized' => [
                                'type' => 'boolean',
                                'description' => 'As the read gives it; worked out by the shop.',
                            ],
                        ],
                        'required' => [
                            'pattern',
                        ],
                        'additionalProperties' => false,
                    ],
                    'cms_category' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => [
                                'type' => 'string',
                                'description' => 'The pattern, with the keywords of the route in braces, such as {id}-{rewrite}; {id} is always required.',
                            ],
                            'customized' => [
                                'type' => 'boolean',
                                'description' => 'As the read gives it; worked out by the shop.',
                            ],
                        ],
                        'required' => [
                            'pattern',
                        ],
                        'additionalProperties' => false,
                    ],
                    'module' => [
                        'type' => 'object',
                        'description' => 'Only as somcp_get_seo_settings reads it: the route to modules stays with the back office.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'required' => [
            'routes',
        ],
        'additionalProperties' => false,
    ])]
    public function updateUrlSchema($routes = null): string
    {
        return $this->call('somcp_update_url_schema', [
            'routes' => $routes,
        ]);
    }
}

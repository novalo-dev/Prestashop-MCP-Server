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
 * somcp_list_meta_pages - the shop's own pages (home, contact, new products,
 * search...) with the title, description and friendly URL search engines read.
 *
 * These are the rows of Shop Parameters > Traffic & SEO, which the back office
 * reads from meta and meta_lang of the current shop and language. The same
 * tables are read here, on the shop of the token. The back office hides the
 * pages that are not configurable - the product, category and CMS templates,
 * whose texts come from each object, and a few payment module pages. They are
 * returned too, with configurable saying which is which, so an assistant knows
 * why a page it found has no title rather than concluding the shop forgot it.
 *
 * The pages that can be added are answered too, as addable_pages: the Page
 * name list of Add new page, so somcp_create_meta_page is never given a
 * guessed name.
 *
 * Nothing is ever written: somcp_update_meta_page changes a page,
 * somcp_create_meta_page adds one.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/SomcpToolUpdateMetaPage.php';

class SomcpToolListMetaPages
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_meta_pages',
            Somcp::t('List the shop pages and their SEO'),
            'Lists the shop\'s own pages of Shop Parameters > Traffic & SEO - home, contact, new products, '
                . 'best sales, search, account, checkout and module pages - with id_meta, the page name and, in one '
                . 'language, the Page title, Meta description, Meta keywords (PrestaShop 8, null on 9), Rewritten '
                . 'URL and public address. configurable is false for the product, category and CMS templates: their '
                . 'texts come from each product, category or page, and they have no address. addable_pages: the page '
                . 'names somcp_create_meta_page takes. Read only. To change a page, use somcp_update_meta_page.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr; a code '
                            . 'the shop does not have is refused. The shop default language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SEO_READ],
            [self::class, 'handle'],
            // The pages are listed under Shop Parameters > Traffic & SEO, and
            // reading them takes the view right there.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminMeta')
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idShop = Somcp::currentShopId();

        // The shop default when left out, never the context language, which
        // follows the client's Accept-Language header.
        $language = SomcpTool::readLanguage($arguments, $idShop);

        // A misspelt field was silently ignored: the shared check so every
        // SEO tool refuses it alike, with a language given and unknown among
        // the same mistakes.
        $errors = SomcpTool::unknownFields($arguments, ['language']);
        $asked = array_key_exists('language', $arguments) && $arguments['language'] !== null && $arguments['language'] !== '';
        if ($asked && $language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }
        // Left out, null means a shop whose default language cannot be read.
        if ($language === null) {
            return SomcpTool::languageRefused($idShop);
        }
        [$idLang, $iso] = $language;

        $link = Somcp::legacyContext()->link ?? new Link();

        // PrestaShop 9 dropped the Meta keywords field and its column.
        $keywords = SomcpToolUpdateMetaPage::hasKeywords();

        $pages = [];
        foreach (self::rows($idShop, $idLang, $keywords) as $row) {
            $page = (string) $row['page'];
            $configurable = (bool) $row['configurable'];
            $pages[] = [
                'id_meta' => (int) $row['id_meta'],
                'page' => $page,
                // The language on each item as well as on the answer, so one
                // item given back to somcp_update_meta_page as it is carries
                // the language of its plain texts and changes nothing.
                'language' => $iso,
                // Named as every other SEO tool names them, for the same reason.
                'meta_title' => (string) ($row['title'] ?? ''),
                'meta_description' => (string) ($row['description'] ?? ''),
                'meta_keywords' => $keywords ? (string) ($row['keywords'] ?? '') : null,
                'link_rewrite' => (string) ($row['url_rewrite'] ?? ''),
                'url' => $configurable ? self::url($link, $page, $idLang, $idShop) : null,
                'configurable' => $configurable,
            ];
        }

        return SomcpTool::json([
            'pages' => $pages,
            'count' => count($pages),
            'language' => $iso,
            'addable_pages' => self::addable(),
        ]);
    }

    /**
     * The pages Add new page offers: the core and module front controllers
     * without a row of meta, each with the label the Page name list shows.
     *
     * @return array<int, array{page: string, label: string}>
     */
    private static function addable(): array
    {
        $addable = [];
        foreach (Meta::getPages(true) as $label => $page) {
            $addable[] = ['page' => (string) $page, 'label' => (string) $label];
        }
        usort($addable, static function (array $a, array $b): int {
            return strcmp($a['page'], $b['page']);
        });

        return $addable;
    }

    /**
     * Every page of the shop, with its texts in one language.
     *
     * @param int $idShop
     * @param int $idLang
     * @param bool $keywords
     *
     * @return array<int, array<string, mixed>>
     */
    private static function rows(int $idShop, int $idLang, bool $keywords): array
    {
        $query = new DbQuery();
        $query->select('m.`id_meta`, m.`page`, m.`configurable`');
        $query->select('ml.`title`, ml.`description`, ml.`url_rewrite`' . ($keywords ? ', ml.`keywords`' : ''));
        $query->from('meta', 'm');
        // meta_lang is per shop as well as per language, and the shop comes
        // from the token. A page without a row in it, such as the product
        // template, is still listed, with empty texts.
        $query->leftJoin(
            'meta_lang',
            'ml',
            'ml.`id_meta` = m.`id_meta` AND ml.`id_lang` = ' . $idLang . ' AND ml.`id_shop` = ' . $idShop
        );
        $query->orderBy('m.`id_meta` ASC');

        return Db::getInstance()->executeS($query) ?: [];
    }

    /**
     * The public address of one page, as the storefront builds it. Public:
     * somcp_create_meta_page answers the address of the page it adds.
     *
     * @param Link $link
     * @param string $page
     * @param int $idLang
     * @param int $idShop
     *
     * @return string
     */
    public static function url(Link $link, string $page, int $idLang, int $idShop): string
    {
        // A module page is named module-<module>-<controller>, the pattern
        // Meta::getPages() writes, and is reached through the module's own
        // link: getPageLink() would send it to a core controller that does
        // not exist.
        if (preg_match('#^module-([a-z0-9_-]+)-([a-z0-9]+)$#i', $page, $match)) {
            return (string) $link->getModuleLink($match[1], $match[2], [], null, $idLang, $idShop);
        }

        return (string) $link->getPageLink($page, null, $idLang, null, false, $idShop);
    }
}

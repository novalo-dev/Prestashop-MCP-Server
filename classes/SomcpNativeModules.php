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
 * SomcpNativeModules - the modules of PrestaShop this module's tools reach
 * into, and what they need to find there.
 *
 * Some tools do not act on the core but on a module shipped with PrestaShop:
 * the slider, the main menu, the reassurance blocks... They read its tables,
 * build its objects and write its settings, none of which that module ever
 * promised to keep. And it moves on its own: a merchant updates it from the
 * back office without changing PrestaShop, so a shop can run a version of it
 * no test here has seen.
 *
 * One place names those modules, and three things read it:
 *
 * - the watch (.github/workflows/dependencies.yml) opens an issue when a
 *   module publishes a version above the one written here as tested;
 * - the gate (refusal(), which SomcpTool::call() asks before a tool that
 *   declared a module with onModule() runs) refuses with a sentence, naming
 *   the module and its version, when a table, a column or a file the tools
 *   need is gone - rather than a tool failing on a query, or writing half of
 *   what it was asked;
 * - the tests (dev/shop-tests/native-modules.php, on every shop Integration
 *   builds) hold the list against the modules of each PrestaShop, and one
 *   pair of Integration puts the newest release of each module on its shop
 *   before every tool is called.
 *
 * A module the tools start reaching into is added here first:
 * .github/scripts/check-native-modules.php refuses a tool that names a module of
 * PrestaShop or one of these tables without going through this class.
 *
 * The file has no dependency on PrestaShop outside its methods, so the
 * scripts of the repository read the list without a shop (describe()).
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpNativeModules
{
    public const PS_MAINMENU = 'ps_mainmenu';
    public const PS_LINKLIST = 'ps_linklist';
    public const PS_IMAGESLIDER = 'ps_imageslider';
    public const PS_BANNER = 'ps_banner';
    public const PS_CUSTOMTEXT = 'ps_customtext';
    public const BLOCKREASSURANCE = 'blockreassurance';
    public const PS_FEATUREDPRODUCTS = 'ps_featuredproducts';
    public const PS_NEWPRODUCTS = 'ps_newproducts';
    public const PS_BESTSELLERS = 'ps_bestsellers';
    public const PS_SPECIALS = 'ps_specials';
    public const PS_SOCIALFOLLOW = 'ps_socialfollow';
    public const PS_EMAILSUBSCRIPTION = 'ps_emailsubscription';
    public const PS_FACETEDSEARCH = 'ps_facetedsearch';
    public const GSITEMAP = 'gsitemap';
    public const STATSSEARCH = 'statssearch';
    public const STATSDATA = 'statsdata';
    public const PRODUCTCOMMENTS = 'productcomments';
    public const BLOCKWISHLIST = 'blockwishlist';

    /**
     * Each module, by its technical name:
     *
     * - what: what it is to a merchant, for the sentences that name it;
     * - tested: the highest version the tools were run against, raised once
     *   Integration has passed on a newer one;
     * - source: the GitHub repository its releases are published in, which
     *   the watch and the tests read;
     * - tables: the tables the tools read or write, without the prefix, each
     *   with the columns they name. Only what a tool names: a column the
     *   module adds is none of the tools' business;
     * - files: the files of the module the tools load a class from, from the
     *   module's folder.
     *
     * A module the tools only reach through the shop's configuration has no
     * table and no file: it is listed to be watched and tested.
     */
    private const MODULES = [
        self::PS_MAINMENU => [
            'what' => 'the main menu of the storefront',
            'tested' => '2.3.6',
            'source' => 'PrestaShop/ps_mainmenu',
            'tables' => [
                'linksmenutop' => ['id_linksmenutop', 'id_shop', 'new_window'],
                'linksmenutop_lang' => ['id_linksmenutop', 'id_lang', 'id_shop', 'label', 'link'],
            ],
            'files' => [],
        ],
        self::PS_LINKLIST => [
            'what' => 'the blocks of links, in the footer and elsewhere',
            'tested' => '7.0.1',
            'source' => 'PrestaShop/ps_linklist',
            'tables' => [
                'link_block' => ['id_link_block', 'id_hook', 'position', 'content'],
                'link_block_lang' => ['id_link_block', 'id_lang', 'name', 'custom_content'],
                'link_block_shop' => ['id_link_block', 'id_shop', 'position'],
            ],
            'files' => [],
        ],
        self::PS_IMAGESLIDER => [
            'what' => 'the slider of the home page',
            'tested' => '3.2.2',
            'source' => 'PrestaShop/ps_imageslider',
            'tables' => [
                'homeslider' => ['id_homeslider_slides', 'id_shop'],
                'homeslider_slides' => ['id_homeslider_slides', 'position', 'active'],
                'homeslider_slides_lang' => ['id_homeslider_slides', 'id_lang', 'title', 'description', 'legend', 'url', 'image'],
            ],
            'files' => ['Ps_HomeSlide.php'],
        ],
        self::PS_BANNER => [
            'what' => 'the banner',
            'tested' => '3.0.0',
            'source' => 'PrestaShop/ps_banner',
            'tables' => [],
            'files' => [],
        ],
        self::PS_CUSTOMTEXT => [
            'what' => 'the text block of the home page',
            'tested' => '4.2.2',
            'source' => 'PrestaShop/ps_customtext',
            'tables' => [],
            'files' => ['classes/CustomText.php'],
        ],
        self::BLOCKREASSURANCE => [
            'what' => 'the reassurance blocks',
            'tested' => '6.0.0',
            'source' => 'PrestaShop/blockreassurance',
            'tables' => [
                'psreassurance' => ['id_psreassurance', 'icon', 'custom_icon', 'status', 'position', 'type_link', 'id_cms', 'date_add', 'date_upd'],
                'psreassurance_lang' => ['id_psreassurance', 'id_lang', 'title', 'description', 'link'],
            ],
            'files' => ['classes/ReassuranceActivity.php'],
        ],
        self::PS_FEATUREDPRODUCTS => [
            'what' => 'the featured products of the home page',
            'tested' => '3.0.0',
            'source' => 'PrestaShop/ps_featuredproducts',
            'tables' => [],
            'files' => [],
        ],
        self::PS_NEWPRODUCTS => [
            'what' => 'the new products block',
            'tested' => '2.0.1',
            'source' => 'PrestaShop/ps_newproducts',
            'tables' => [],
            'files' => [],
        ],
        self::PS_BESTSELLERS => [
            'what' => 'the best sellers block',
            'tested' => '2.0.0',
            'source' => 'PrestaShop/ps_bestsellers',
            'tables' => [],
            'files' => [],
        ],
        self::PS_SPECIALS => [
            'what' => 'the specials block',
            'tested' => '2.0.0',
            'source' => 'PrestaShop/ps_specials',
            'tables' => [],
            'files' => [],
        ],
        self::PS_SOCIALFOLLOW => [
            'what' => 'the links to social networks',
            'tested' => '3.0.0',
            'source' => 'PrestaShop/ps_socialfollow',
            'tables' => [],
            'files' => [],
        ],
        self::PS_EMAILSUBSCRIPTION => [
            'what' => 'the newsletter form',
            'tested' => '3.0.2',
            'source' => 'PrestaShop/ps_emailsubscription',
            'tables' => [
                'emailsubscription' => ['id', 'id_shop', 'email', 'newsletter_date_add', 'active', 'id_lang'],
            ],
            'files' => [],
        ],
        self::PS_FACETEDSEARCH => [
            'what' => 'the faceted search, for the fields it adds to features and attributes',
            'tested' => '5.1.0',
            'source' => 'PrestaShop/ps_facetedsearch',
            'tables' => [
                'layered_indexable_attribute_group' => ['id_attribute_group', 'indexable'],
                'layered_indexable_attribute_group_lang_value' => ['id_attribute_group', 'id_lang', 'url_name', 'meta_title'],
                'layered_indexable_attribute_lang_value' => ['id_attribute', 'id_lang', 'url_name', 'meta_title'],
                'layered_indexable_feature' => ['id_feature', 'indexable'],
                'layered_indexable_feature_lang_value' => ['id_feature', 'id_lang', 'url_name', 'meta_title'],
                'layered_indexable_feature_value_lang_value' => ['id_feature_value', 'id_lang', 'url_name', 'meta_title'],
            ],
            'files' => [],
        ],
        self::GSITEMAP => [
            'what' => 'the XML sitemaps',
            'tested' => '5.0.0',
            'source' => 'PrestaShop/gsitemap',
            'tables' => [
                'gsitemap_sitemap' => ['link', 'id_shop'],
            ],
            'files' => [],
        ],
        self::STATSSEARCH => [
            'what' => 'the searches visitors made',
            'tested' => '3.0.0',
            'source' => 'PrestaShop/statssearch',
            'tables' => [
                'statssearch' => ['id_statssearch', 'id_shop', 'keywords', 'results', 'date_add'],
            ],
            'files' => [],
        ],
        self::STATSDATA => [
            'what' => 'the pages visitors opened',
            'tested' => '2.1.2',
            'source' => 'PrestaShop/statsdata',
            'tables' => [],
            'files' => [],
        ],
        self::PRODUCTCOMMENTS => [
            'what' => 'the reviews customers write on products',
            'tested' => '7.0.0',
            'source' => 'PrestaShop/productcomments',
            'tables' => [
                'product_comment' => ['id_product', 'id_customer'],
            ],
            'files' => [],
        ],
        self::BLOCKWISHLIST => [
            'what' => 'the wishlists of the customers',
            'tested' => '3.0.2',
            'source' => 'PrestaShop/blockwishlist',
            'tables' => [
                'wishlist' => ['id_wishlist', 'id_customer', 'id_shop'],
                'wishlist_product' => ['id_wishlist', 'id_product', 'id_product_attribute'],
            ],
            'files' => [],
        ],
    ];

    /** @var array<string, string|null> What problem() found, by module, for the request. */
    private static $problems = [];

    /**
     * Whether a module is one the tools reach into.
     */
    public static function knows(string $name): bool
    {
        return isset(self::MODULES[$name]);
    }

    /**
     * The list, for the scripts of the repository: the watch, the tests and
     * the check of the tools read it from here and from nowhere else.
     *
     * @return array<string, array{what: string, tested: string, source: string, tables: array<string, array<int, string>>, files: array<int, string>}>
     */
    public static function describe(): array
    {
        return self::MODULES;
    }

    /**
     * The version of a module on this shop, as PrestaShop recorded it; empty
     * when it is not installed.
     */
    public static function version(string $name): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT `version` FROM `' . _DB_PREFIX_ . 'module` WHERE `name` = \'' . pSQL($name) . '\''
        );
    }

    /**
     * What a module of this shop lacks that the tools need, or null.
     *
     * Null as well for a module that is not installed: a tool says that
     * itself, with how to install it, and nothing here can be missing from a
     * module that is not there. The version is never the reason: a version
     * above the tested one that still holds everything the tools name works,
     * and refusing it would stop every shop the day a module is published.
     *
     * @return string|null a sentence for the assistant, in English like every text of a tool
     */
    public static function problem(string $name): ?string
    {
        if (!isset(self::MODULES[$name])) {
            return null;
        }
        if (array_key_exists($name, self::$problems)) {
            return self::$problems[$name];
        }

        return self::$problems[$name] = self::missing($name);
    }

    /**
     * Whether the tools can read a module of this shop: installed, with
     * everything they need. For a tool of the core that looks into a module
     * on the way - which pages a block of links names, the picture of a
     * slide - and goes on without it rather than refusing.
     */
    public static function usable(string $name): bool
    {
        return self::version($name) !== '' && self::problem($name) === null;
    }

    /**
     * The answer of a tool that cannot run on the module the shop has, or
     * null when it can.
     *
     * @param array<int, string> $names the modules the tool declared
     *
     * @return array<string, mixed>|null a CallToolResult
     */
    public static function refusal(array $names): ?array
    {
        foreach ($names as $name) {
            $problem = self::problem($name);
            if ($problem !== null) {
                return SomcpTool::text($problem, true);
            }
        }

        return null;
    }

    /**
     * Forgets what problem() found: for a test that changes a module between
     * two calls of the same process.
     */
    public static function forget(): void
    {
        self::$problems = [];
    }

    /**
     * Looks for each table, column and file of a module, and stops at the
     * first one missing: one is enough to refuse, and the merchant reads one
     * sentence.
     */
    private static function missing(string $name): ?string
    {
        $version = self::version($name);
        if ($version === '') {
            return null;
        }
        $module = self::MODULES[$name];

        $lacks = null;
        foreach ($module['tables'] as $table => $columns) {
            $found = self::columns($table);
            if ($found === []) {
                $lacks = 'its table ' . $table . ' is not there';
                break;
            }
            $gone = array_values(array_diff($columns, $found));
            if ($gone !== []) {
                $lacks = 'its table ' . $table . ' has no column ' . implode(', ', $gone);
                break;
            }
        }
        if ($lacks === null) {
            foreach ($module['files'] as $file) {
                if (!is_file(_PS_MODULE_DIR_ . $name . '/' . $file)) {
                    $lacks = 'its file ' . $file . ' is not there';
                    break;
                }
            }
        }
        if ($lacks === null) {
            return null;
        }

        return 'Not done: this tool works on ' . $module['what'] . ', which the module ' . $name . ' holds, and the '
            . 'version this shop runs (' . $name . ' ' . $version . ') is not one it can work on: ' . $lacks
            . '. The tools were tested up to ' . $name . ' ' . $module['tested'] . '. Nothing was read or changed. '
            . 'Tell the merchant: an update of O\'So MCP Server that knows this version is needed, and this is done '
            . 'from the back office in the meantime.';
    }

    /**
     * The columns of a table of the shop; none when it does not exist.
     *
     * @param string $table without the prefix: one of MODULES, never a caller's value
     *
     * @return array<int, string>
     */
    private static function columns(string $table): array
    {
        try {
            $rows = Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . bqSQL($table) . '`');
        } catch (Throwable $e) {
            // PrestaShop throws on a table that does not exist when the
            // shop runs in debug mode, and answers false otherwise.
            return [];
        }

        return is_array($rows) ? array_map('strval', array_column($rows, 'Field')) : [];
    }
}

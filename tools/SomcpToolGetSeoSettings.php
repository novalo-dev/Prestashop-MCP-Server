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
 * somcp_get_seo_settings - the shop settings that decide what its addresses
 * look like to a search engine: friendly URLs, canonical redirection, HTTPS,
 * domains, URL patterns, robots.txt and the sitemap module.
 *
 * These are the settings of Shop Parameters > Traffic & SEO and > General.
 * They are read by their configuration keys for the shop of the token, not
 * through the back office forms, which take the shop from the global context.
 * A key the running version no longer has is returned as null rather than
 * guessed from another one.
 *
 * The URL patterns are changed by somcp_update_url_schema, which reads them
 * through routes(), and Accented URL, the canonical redirect and the
 * attributes in the product meta title by somcp_update_seo_settings; both
 * answer settings(). The rest is never written by the module: a wrong value
 * breaks every address of the shop at once, so it stays in the back office.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetSeoSettings
{
    /**
     * The URL patterns returned, by the name the merchant reads, with the
     * route identifier the core stores them under. Public because
     * somcp_update_url_schema takes the routes under the same names.
     */
    public const ROUTES = [
        'product' => 'product_rule',
        'category' => 'category_rule',
        'brand' => 'manufacturer_rule',
        'supplier' => 'supplier_rule',
        'cms' => 'cms_rule',
        'cms_category' => 'cms_category_rule',
        // The route id has no "_rule" suffix in Dispatcher::$default_routes,
        // and its setting is PS_ROUTE_module, as for the pages above.
        'module' => 'module',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_seo_settings',
            Somcp::t('Read the SEO and URL settings'),
            'Reads the shop\'s SEO and URL settings and says which ones cost rankings: friendly and accented '
                . 'URLs, the canonical redirect, HTTPS, the shop domains, the URL patterns of each page type and '
                . 'whether they were changed, robots.txt, the sitemap module, the languages in the addresses, and '
                . 'warnings. A setting the version lacks is null. Change the patterns with somcp_update_url_schema, '
                . 'accented URLs, the canonical redirect and attributes in titles with somcp_update_seo_settings; '
                . 'the rest stays in the back office. For the shop\'s own pages, use somcp_list_meta_pages.',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::SEO_READ],
            [self::class, 'handle'],
            // These settings live under Shop Parameters > Traffic & SEO, and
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
        // This tool takes nothing: every unexpected field is reported in one
        // answer, so the call is corrected in one go (the shape of #169), as
        // somcp_check_ai_crawler_access does.
        $problems = SomcpTool::unknownFields($arguments, []);
        if ($problems !== []) {
            return SomcpTool::refused('read', $problems);
        }

        return SomcpTool::json(self::settings(Somcp::currentShopId()));
    }

    /**
     * The whole read, for the shop given.
     *
     * Public so somcp_update_url_schema and somcp_update_seo_settings compare
     * what they are given back with it and answer it after their write, in
     * the very shape of this read.
     *
     * @param int $idShop
     *
     * @return array<string, mixed>
     */
    public static function settings(int $idShop): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);

        $friendlyUrls = self::flag('PS_REWRITING_SETTINGS', $idShopGroup, $idShop);
        $https = self::flag('PS_SSL_ENABLED', $idShopGroup, $idShop);
        // PrestaShop 9 serves the whole shop in HTTPS once it is enabled and
        // dropped this key; an upgraded shop may still hold it, unread.
        $httpsEverywhere = version_compare(_PS_VERSION_, '9.0.0', '>=')
            ? null
            : self::flag('PS_SSL_ENABLED_EVERYWHERE', $idShopGroup, $idShop);
        $canonical = self::canonicalRedirect($idShopGroup, $idShop);
        $robots = is_file(_PS_ROOT_DIR_ . '/robots.txt');
        $sitemap = self::sitemapModule($idShop);

        $warnings = [];
        if ($friendlyUrls === false) {
            $warnings[] = [
                'code' => 'friendly_urls_off',
                'why' => 'Addresses carry identifiers instead of words, and URL patterns do not apply.',
            ];
        }
        if ($canonical === 'none') {
            $warnings[] = [
                'code' => 'no_canonical_redirect',
                'why' => 'A page reached through another address is not sent to its own, so search engines may '
                    . 'index the same page several times.',
            ];
        }
        if ($https === false) {
            $warnings[] = [
                'code' => 'not_https',
                'why' => 'The shop is not served in HTTPS: browsers mark it as not secure and search engines rank '
                    . 'it lower.',
            ];
        } elseif ($httpsEverywhere === false) {
            $warnings[] = [
                'code' => 'https_not_everywhere',
                'why' => 'HTTPS is enabled but not on every page: only the account and checkout pages are served '
                    . 'in HTTPS, the rest over plain HTTP.',
            ];
        }
        if (!$robots) {
            $warnings[] = [
                'code' => 'no_robots_txt',
                'why' => 'No robots.txt at the root of the shop: search engines crawl the cart, account and search '
                    . 'pages as well.',
            ];
        }
        if (!$sitemap['installed'] || !$sitemap['active']) {
            $warnings[] = [
                'code' => 'no_sitemap_module',
                'why' => 'The sitemap module (gsitemap) is not installed and active, so no sitemap lists the pages '
                    . 'for search engines.',
            ];
        }

        return [
            'friendly_urls' => $friendlyUrls,
            'accented_urls' => self::flag('PS_ALLOW_ACCENTED_CHARS_URL', $idShopGroup, $idShop),
            // Use prefix for default language: PrestaShop 9 only, null on 8
            // which has no such option, as https_everywhere is null on 9.
            'default_language_url_prefix' => version_compare(_PS_VERSION_, '9.0.0', '>=')
                ? self::flag('PS_DEFAULT_LANGUAGE_URL_PREFIX', $idShopGroup, $idShop)
                : null,
            'canonical_redirect' => $canonical,
            // The two Apache options of the Set up URLs card.
            'disable_apache_multiviews' => self::flag('PS_HTACCESS_DISABLE_MULTIVIEWS', $idShopGroup, $idShop),
            'disable_apache_mod_security' => self::flag('PS_HTACCESS_DISABLE_MODSEC', $idShopGroup, $idShop),
            'https' => $https,
            'https_everywhere' => $httpsEverywhere,
            'domains' => self::domains($idShop),
            'routes' => self::routes($idShopGroup, $idShop),
            // Display attributes in the product meta title, the SEO options card.
            'product_attributes_in_title' => self::flag('PS_PRODUCT_ATTRIBUTES_IN_TITLE', $idShopGroup, $idShop),
            'robots_txt_present' => $robots,
            'sitemap_module' => $sitemap,
            'languages' => self::languages($idShopGroup, $idShop),
            'warnings' => $warnings,
        ];
    }

    /**
     * Whether a value given back is the one this read answered.
     *
     * The keys of an object may come back in another order, the items of a
     * list may not; a scalar is compared strictly, so true and 1 differ as
     * they do in the answer. Public so the tools that take this read back
     * whole tell the same fields unchanged.
     *
     * @param mixed $given
     * @param mixed $read
     *
     * @return bool
     */
    public static function sameAsRead($given, $read): bool
    {
        if (!is_array($given) || !is_array($read)) {
            return $given === $read;
        }
        if (count($given) !== count($read)) {
            return false;
        }
        $list = array_keys($read) === range(0, count($read) - 1);
        if ($list && array_keys($given) !== array_keys($read)) {
            return false;
        }
        foreach ($read as $key => $value) {
            if (!array_key_exists($key, $given) || !self::sameAsRead($given[$key], $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * One yes or no setting of the shop, read as the core reads it.
     * somcp_get_cache_status reads its settings through it too, for the
     * token's shop.
     *
     * A shop holds no row for a switch nobody ever saved, and the back office
     * shows it as No, since the core reads these keys as
     * (bool) get(<key>, false) or getBoolean(<key>): a missing row is off
     * here too. Whether a version has a setting at all is decided by the
     * caller from the version, never from a missing row.
     *
     * @param string $key
     * @param int $idShopGroup
     * @param int $idShop
     *
     * @return bool
     */
    public static function flag(string $key, int $idShopGroup, int $idShop): bool
    {
        return (bool) Configuration::get($key, null, $idShopGroup, $idShop);
    }

    /**
     * The canonical redirection, in the terms of the back office option.
     *
     * @param int $idShopGroup
     * @param int $idShop
     *
     * @return string|null
     */
    private static function canonicalRedirect(int $idShopGroup, int $idShop): ?string
    {
        $value = Configuration::get('PS_CANONICAL_REDIRECT', null, $idShopGroup, $idShop);
        if ($value === false) {
            return null;
        }

        // FrontController redirects with a 301 for 2 and a 302 for any other
        // value that is not empty.
        if (!$value) {
            return 'none';
        }

        return (int) $value === 2 ? '301' : '302';
    }

    /**
     * Whether gsitemap is installed, and enabled on the shop of the token.
     *
     * @param int $idShop
     *
     * @return array{installed: bool, active: bool}
     */
    private static function sitemapModule(int $idShop): array
    {
        $idModule = (int) Module::getModuleIdByName(SomcpNativeModules::GSITEMAP);
        $installed = $idModule > 0 && Module::isInstalled(SomcpNativeModules::GSITEMAP);

        // module_shop is read for the shop of the token: Module::isEnabled()
        // answers for the shop of the global context.
        $active = $installed && (bool) Db::getInstance()->getValue(
            'SELECT `id_module` FROM `' . _DB_PREFIX_ . 'module_shop`'
            . ' WHERE `id_module` = ' . $idModule . ' AND `id_shop` = ' . (int) $idShop
        );

        return ['installed' => $installed, 'active' => $active];
    }

    /**
     * The addresses of the shop, main one first. somcp_audit_page reads them
     * too: they are the only hosts it may fetch.
     *
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    public static function domains(int $idShop): array
    {
        $query = new DbQuery();
        $query->select('`domain`, `domain_ssl`, `physical_uri`, `virtual_uri`, `main`, `active`');
        $query->from('shop_url');
        $query->where('`id_shop` = ' . (int) $idShop);
        $query->orderBy('`main` DESC, `id_shop_url` ASC');

        $domains = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $domains[] = [
                'domain' => (string) $row['domain'],
                'domain_ssl' => (string) $row['domain_ssl'],
                'uri' => (string) $row['physical_uri'] . (string) $row['virtual_uri'],
                'main' => (bool) $row['main'],
                'active' => (bool) $row['active'],
            ];
        }

        return $domains;
    }

    /**
     * The URL pattern of each page type, as the storefront applies it.
     * Public because somcp_update_url_schema compares the patterns it is
     * given with these and reads them back after its write.
     *
     * @param int $idShopGroup
     * @param int $idShop
     *
     * @return array<string, array{pattern: string|null, customized: bool}>
     */
    public static function routes(int $idShopGroup, int $idShop): array
    {
        // The defaults are read from the class rather than written here: they
        // differ between versions (PrestaShop 8 puts the category and the
        // EAN-13 in the product address). No instance is needed, which keeps
        // the dispatcher of the request untouched.
        $vars = get_class_vars('Dispatcher');
        $defaults = is_array($vars['default_routes'] ?? null) ? $vars['default_routes'] : [];

        $routes = [];
        foreach (self::ROUTES as $name => $routeId) {
            $default = isset($defaults[$routeId]['rule']) ? (string) $defaults[$routeId]['rule'] : null;
            // The same key and test as Dispatcher::loadRoutes(): an empty
            // value leaves the default in place.
            $custom = Configuration::get('PS_ROUTE_' . $routeId, null, $idShopGroup, $idShop);
            $customized = is_string($custom) && $custom !== '' && $custom !== $default;
            $routes[$name] = [
                'pattern' => $customized ? $custom : $default,
                'customized' => $customized,
            ];
        }

        return $routes;
    }

    /**
     * The languages of the shop, each one a prefix of the addresses when the
     * shop has several active.
     *
     * @param int $idShopGroup
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    private static function languages(int $idShopGroup, int $idShop): array
    {
        $default = (int) Configuration::get('PS_LANG_DEFAULT', null, $idShopGroup, $idShop);

        $all = Language::getLanguages(false, $idShop);
        // The ISO code prefixes the addresses only when the shop serves more
        // than one active language, the test Language::isMultiLanguageActivated()
        // makes; with a single active language no address carries it.
        $active = 0;
        foreach ($all as $language) {
            if ((bool) $language['active']) {
                ++$active;
            }
        }
        $multi = $active > 1;
        // PrestaShop 9 can leave the default language's addresses without the
        // prefix through PS_DEFAULT_LANGUAGE_URL_PREFIX; PrestaShop 8 has no
        // such option and prefixes the default language too when multilingual.
        $defaultPrefixed = version_compare(_PS_VERSION_, '9.0.0', '>=')
            ? self::flag('PS_DEFAULT_LANGUAGE_URL_PREFIX', $idShopGroup, $idShop) === true
            : true;

        $languages = [];
        foreach ($all as $language) {
            $isDefault = (int) $language['id_lang'] === $default;
            $languages[] = [
                'iso_code' => (string) $language['iso_code'],
                'name' => (string) $language['name'],
                'active' => (bool) $language['active'],
                'default' => $isDefault,
                'url_prefix' => $multi && !($isDefault && !$defaultPrefixed),
            ];
        }

        return $languages;
    }
}

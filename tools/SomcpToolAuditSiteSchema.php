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
 * somcp_audit_site_schema - the structured data that says who the shop is.
 *
 * Assistants read Organization, WebSite with its SearchAction and the
 * BreadcrumbList of a page to say who sells, how to search the shop and where
 * a page sits. somcp_audit_product_schema only reads Product, and
 * somcp_audit_page lists the JSON-LD of one page without judging it. This
 * tool fetches the home page, a category, a brand and a CMS page as a visitor,
 * through the code of somcp_audit_page, and compares what they print with
 * what the shop holds, under the labels of the screens where each value is
 * changed. What a page prints is the theme's: the tool writes nothing.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolAuditSiteSchema
{
    /** @var array<int, string> */
    private const FIELDS = ['language', 'id_category', 'id_manufacturer', 'id_cms'];

    /**
     * The values of Organization a shop holds, by schema.org property: the
     * field of somcp_get_contact_details and the label of Contact details.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CONTACT = [
        'address' => ['address1', 'Address line 1'],
        'telephone' => ['phone', 'Phone'],
        'email' => ['shop_email', 'Shop email'],
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_audit_site_schema',
            Somcp::t('Check the structured data of the shop\'s pages'),
            'Fetches the home page, a category, a brand and a CMS page as a visitor and checks the structured data '
                . 'that says who the shop is: Organization (name, url, logo, address, telephone, email, sameAs) against '
                . 'Contact details, Header logo and Social media follow links, WebSite with its SearchAction on home, '
                . 'BreadcrumbList on the others, FAQPage on the CMS page. Each issue: code, what the page prints, what '
                . 'the shop holds, the label on screen; types: every type found. What a page prints comes from the '
                . 'theme. Read only. A product page: somcp_audit_product_schema; one page in detail: '
                . 'somcp_audit_page.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, the '
                            . 'language of the pages; a code the shop does not have is refused. The shop default '
                            . 'language when left out.',
                    ],
                    'id_category' => [
                        'type' => 'integer',
                        'description' => 'The category page to check, from somcp_list_categories. The first '
                            . 'displayed category below Home when left out.',
                    ],
                    'id_manufacturer' => [
                        'type' => 'integer',
                        'description' => 'The brand page to check, from somcp_list_manufacturers. The active brand '
                            . 'with the smallest identifier when left out; skipped when the shop has none.',
                    ],
                    'id_cms' => [
                        'type' => 'integer',
                        'description' => 'The CMS page to check, from somcp_list_cms_pages. The active page with the '
                            . 'smallest identifier when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SEO_READ],
            [self::class, 'handle'],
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
        // The shop comes from the token, never from the caller.
        $idShop = Somcp::currentShopId();
        $problems = SomcpTool::unknownFields($arguments, self::FIELDS);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $problems[] = SomcpTool::languageProblem($idShop);
        }

        $idCategory = self::chosen($arguments, 'id_category', $problems, static function (int $id) use ($idShop): bool {
            $category = SomcpToolUpdateCategory::existingCategory($id, $idShop);

            // Root (id_parent 0) and Home have no page of their own on the
            // storefront, as somcp_get_robots_txt leaves them out.
            return $category !== null && (bool) $category->active && !$category->is_root_category
                && (int) $category->id_parent > 0;
        }, 'category', 'somcp_list_categories');
        $idManufacturer = self::chosen($arguments, 'id_manufacturer', $problems, static function (int $id) use ($idShop): bool {
            $manufacturer = SomcpToolGetManufacturer::existingManufacturer($id, $idShop);

            return $manufacturer !== null && (bool) $manufacturer->active;
        }, 'brand', 'somcp_list_manufacturers');
        $idCms = self::chosen($arguments, 'id_cms', $problems, static function (int $id) use ($idShop): bool {
            $cms = SomcpToolUpdateCmsSeo::page($id, $idShop);

            return $cms !== null && (bool) $cms->active;
        }, 'CMS page', 'somcp_list_cms_pages');

        if ($problems !== [] || $language === null) {
            return SomcpTool::refused('read', $problems);
        }
        [$idLang, $iso] = $language;

        // The defaults: the category somcp_get_robots_txt and
        // somcp_check_ai_crawler_access check, and the first brand and page.
        if ($idCategory === null) {
            $idCategory = SomcpToolGetRobotsTxt::sampleCategory($idShop);
        }
        if ($idManufacturer === null) {
            $idManufacturer = self::firstActive('manufacturer', $idShop);
        }
        if ($idCms === null) {
            $idCms = self::firstActive('cms', $idShop);
        }

        $link = Somcp::legacyContext()->link ?? new Link();
        $home = (string) $link->getPageLink('index', null, $idLang, null, false, $idShop);
        $expected = self::expected($idShop, $idLang, $home);
        $hosts = SomcpToolAuditPage::hosts($idShop);

        $pages = [];
        $pages[] = self::audit('home', null, $home, $hosts, $expected);
        $pages[] = $idCategory > 0
            ? self::audit('category', $idCategory, (string) $link->getCategoryLink($idCategory, null, $idLang, null, $idShop), $hosts, $expected + [
                'trail' => self::categoryTrail($idCategory, $idLang),
            ])
            : self::skipped('category', 'This shop has no displayed category below Home.');
        $pages[] = $idManufacturer > 0
            ? self::audit('brand', $idManufacturer, (string) $link->getManufacturerLink($idManufacturer, null, $idLang, $idShop), $hosts, $expected + [
                'last' => [(string) Manufacturer::getNameById($idManufacturer), 'Name'],
            ])
            : self::skipped('brand', 'This shop has no active brand, so it has no brand page.');
        if ($idCms > 0) {
            $cms = new CMS($idCms, $idLang, $idShop);
            $pages[] = self::audit('cms', $idCms, (string) $link->getCMSLink($cms, null, null, $idLang, $idShop), $hosts, $expected + [
                'last' => [(string) $cms->meta_title, 'Meta title'],
            ]);
        } else {
            $pages[] = self::skipped('cms', 'This shop has no active CMS page.');
        }

        $theme = SomcpToolGetTheme::shopTheme();
        $parent = $theme !== null ? (string) $theme->get('parent', '') : '';

        $types = [];
        foreach ($pages as $page) {
            foreach ($page['types'] as $name) {
                $types[$name] = true;
            }
        }

        return SomcpTool::json([
            'theme' => [
                'name' => $theme !== null ? (string) $theme->getName() : (string) Somcp::legacyContext()->shop->theme_name,
                'parent' => $parent !== '' ? $parent : null,
            ],
            'language' => $iso,
            'types' => array_keys($types),
            'pages' => $pages,
        ]);
    }

    /**
     * What every page should print about the shop, read where the screens
     * keep it: Contact details through somcp_get_contact_details, the header
     * logo by its file name (the tool never builds the address of a file).
     *
     * @param int $idShop
     * @param int $idLang
     * @param string $home the home page of the language
     *
     * @return array<string, mixed>
     */
    private static function expected(int $idShop, int $idLang, string $home): array
    {
        $link = Somcp::legacyContext()->link ?? new Link();

        return [
            'details' => SomcpToolGetContactDetails::details($idShop, $idLang),
            'home' => $home,
            'logo' => basename((string) Configuration::get('PS_LOGO', null, null, $idShop)),
            'social' => self::social($idShop, $idLang),
            'search' => (string) $link->getPageLink('search', null, $idLang, null, false, $idShop),
        ];
    }

    /**
     * The profiles the shop holds in Social media follow links, read as
     * somcp_get_social_links reads them, empty when the module is not there
     * or holds none. Its RSS field is left out: a feed is not a profile of
     * the business.
     *
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<int, string>
     */
    private static function social(int $idShop, int $idLang): array
    {
        if (!Module::isInstalled(SomcpToolGetSocialLinks::MODULE)) {
            return [];
        }
        $links = [];
        foreach (SomcpToolGetSocialLinks::networks() as $network) {
            $link = $network === 'rss' ? '' : trim(SomcpToolGetSocialLinks::stored($network, $idLang, $idShop));
            if ($link !== '') {
                $links[] = $link;
            }
        }

        return $links;
    }

    /**
     * Fetches one page and checks what it prints.
     *
     * @param string $type home, category, brand or cms
     * @param int|null $id the object of the page
     * @param string $url
     * @param array<int, string> $hosts the shop's active domains
     * @param array<string, mixed> $expected
     *
     * @return array<string, mixed>
     */
    private static function audit(string $type, ?int $id, string $url, array $hosts, array $expected): array
    {
        $page = ['type' => $type, 'id' => $id, 'url' => $url, 'fetched' => false];
        $error = null;
        if ($hosts === []) {
            $error = 'This shop has no active domain to fetch its pages from.';
        } elseif (!in_array(SomcpHttp::authority($url), $hosts, true)) {
            $error = 'This page is not on one of the shop\'s domains.';
        } else {
            $fetched = SomcpToolAuditPage::follow($url, $hosts, SomcpToolAuditPage::TIMEOUT);
            $response = $fetched['response'];
            if ($fetched['outside'] !== null) {
                $error = 'The page redirects to an address outside the shop, which was not fetched.';
            } elseif ($response === null || $response['status'] === 0) {
                $error = SomcpToolAuditPage::notAnswered('page', $response, $fetched['final_url']);
            } elseif ($response['status'] !== 200) {
                $error = 'The page answers ' . $response['status'] . ' instead of 200.';
            } else {
                $dom = SomcpToolAuditPage::load($response['body']);
                $items = $dom === null ? [] : SomcpToolAuditPage::jsonLd(new DOMXPath($dom));
                $page['fetched'] = true;

                return $page + self::check($type, $items, $expected + ['url' => $fetched['final_url']]);
            }
        }

        return $page + ['error' => $error, 'types' => [], 'issues' => []];
    }

    /**
     * The answer for a page the shop does not have.
     *
     * @return array<string, mixed>
     */
    private static function skipped(string $type, string $note): array
    {
        return ['type' => $type, 'id' => null, 'url' => null, 'fetched' => false, 'types' => [], 'issues' => [], 'note' => $note];
    }

    /**
     * What a page prints set against what the shop holds. Public so the shop
     * test checks the rules on blocks it writes itself: the test shop has no
     * web server to fetch from.
     *
     * @param string $type home, category, brand or cms
     * @param array<int, array<mixed>|null> $items the JSON-LD objects of the page, null for a block that is not JSON
     * @param array<string, mixed> $expected details, home, logo, search, url, and trail or last for the page
     *
     * @return array{types: array<int, string>, issues: array<int, array<string, mixed>>, note?: string}
     */
    public static function check(string $type, array $items, array $expected): array
    {
        $types = [];
        $issues = [];
        $found = [];
        foreach ($items as $item) {
            if ($item === null) {
                $issues[] = self::issue('invalid_block', null, null, null, null, null);
                continue;
            }
            foreach (self::types($item) as $name) {
                $types[] = $name;
                $found[Tools::strtolower($name)] = $found[Tools::strtolower($name)] ?? $item;
            }
        }

        $issues = array_merge($issues, self::organization($found['organization'] ?? null, $expected));
        if ($type === 'home') {
            $issues = array_merge($issues, self::website($found['website'] ?? null, (string) $expected['search']));
        } else {
            $issues = array_merge($issues, self::breadcrumb($found['breadcrumblist'] ?? null, $type, $expected));
        }
        $answer = ['types' => $types, 'issues' => $issues];
        if ($type === 'cms' && !isset($found['faqpage'])) {
            $answer['issues'][] = self::issue('missing_type', 'FAQPage', null, null, null, null);
            $answer['note'] = 'Neither Classic nor Hummingbird prints FAQPage: a theme or a module would have to, '
                . 'the tool writes nothing.';
        }
        if ($issues !== [] && !isset($answer['note'])) {
            $answer['note'] = 'What the page prints comes from the theme: the tool writes nothing. A value the shop '
                . 'holds is changed on the screen of its label.';
        }

        return $answer;
    }

    /**
     * @param array<mixed>|null $organization
     * @param array<string, mixed> $expected
     *
     * @return array<int, array<string, mixed>>
     */
    private static function organization(?array $organization, array $expected): array
    {
        if ($organization === null) {
            return [self::issue('missing_type', 'Organization', null, null, null, null)];
        }
        $issues = [];
        $details = (array) $expected['details'];
        $name = self::text($organization['name'] ?? null);
        $shopName = (string) ($details['shop_name'] ?? '');
        if ($name !== $shopName) {
            $issues[] = self::issue($name === null ? 'missing_property' : 'different', 'Organization', 'name', $name, $shopName, 'Shop name');
        }
        $url = self::text($organization['url'] ?? null);
        if ($url === null || rtrim($url, '/') !== rtrim((string) $expected['home'], '/')) {
            $issues[] = self::issue($url === null ? 'missing_property' : 'different', 'Organization', 'url', $url, (string) $expected['home'], null);
        }
        $logoFile = (string) $expected['logo'];
        if ($logoFile !== '') {
            $logo = $organization['logo'] ?? null;
            $logoUrl = is_array($logo) ? self::text($logo['url'] ?? ($logo['contentUrl'] ?? null)) : self::text($logo);
            $printedFile = $logoUrl === null ? null : basename((string) parse_url($logoUrl, PHP_URL_PATH));
            if ($printedFile !== $logoFile) {
                $issues[] = self::issue($logoUrl === null ? 'missing_property' : 'different', 'Organization', 'logo', $logoUrl, $logoFile, 'Header logo');
            }
        }
        foreach (self::CONTACT as $property => [$field, $label]) {
            $held = trim((string) ($details[$field] ?? ''));
            if ($held !== '' && !isset($organization[$property])) {
                $issues[] = self::issue('missing_property', 'Organization', $property, null, $held, $label);
            }
        }

        // sameAs: without it nothing ties the shop to its profiles elsewhere.
        // Reported even when the shop holds no profile, since the page then
        // gives an assistant no way to confirm who the business is; with
        // profiles, each one the page leaves out is what differs.
        $sameAs = $organization['sameAs'] ?? [];
        $printed = [];
        foreach (is_array($sameAs) ? $sameAs : [$sameAs] as $profile) {
            $profile = self::text($profile);
            if ($profile !== null && $profile !== '') {
                $printed[] = $profile;
            }
        }
        $held = array_values(array_filter(array_map('strval', (array) ($expected['social'] ?? []))));
        $bare = static function (string $address): string {
            return Tools::strtolower(rtrim($address, '/'));
        };
        $left = array_diff(array_map($bare, $held), array_map($bare, $printed));
        if ($printed === [] || $left !== []) {
            $issues[] = self::issue(
                $printed === [] ? 'missing_property' : 'different',
                'Organization',
                'sameAs',
                $printed === [] ? null : implode(', ', $printed),
                $held === [] ? null : implode(', ', $held),
                $held === [] ? null : 'Social media follow links'
            );
        }

        return $issues;
    }

    /**
     * WebSite with a SearchAction that opens the shop's own search page.
     *
     * @param array<mixed>|null $website
     *
     * @return array<int, array<string, mixed>>
     */
    private static function website(?array $website, string $search): array
    {
        if ($website === null) {
            return [self::issue('missing_type', 'WebSite', null, null, null, null)];
        }
        $action = $website['potentialAction'] ?? null;
        if (is_array($action) && array_is_list($action)) {
            $action = $action[0] ?? null;
        }
        if (!is_array($action) || !in_array('searchaction', array_map('strtolower', self::types($action)), true)) {
            return [self::issue('missing_property', 'WebSite', 'potentialAction', null, 'SearchAction', null)];
        }
        $issues = [];
        $target = $action['target'] ?? null;
        $target = is_array($target) ? self::text($target['urlTemplate'] ?? null) : self::text($target);
        if ($target === null || strpos($target, '{search_term_string}') === false
            || self::withoutQuery($target) !== self::withoutQuery($search)) {
            $issues[] = self::issue($target === null ? 'missing_property' : 'different', 'WebSite', 'potentialAction.target', $target, self::withoutQuery($search) . '?...{search_term_string}', null);
        }
        if (!isset($action['query-input'])) {
            $issues[] = self::issue('missing_property', 'WebSite', 'potentialAction.query-input', null, 'required name=search_term_string', null);
        }

        return $issues;
    }

    /**
     * BreadcrumbList with its positions in order and the last item this page.
     *
     * @param array<mixed>|null $breadcrumb
     * @param string $type category, brand or cms
     * @param array<string, mixed> $expected
     *
     * @return array<int, array<string, mixed>>
     */
    private static function breadcrumb(?array $breadcrumb, string $type, array $expected): array
    {
        if ($breadcrumb === null) {
            return [self::issue('missing_type', 'BreadcrumbList', null, null, null, null)];
        }
        $items = is_array($breadcrumb['itemListElement'] ?? null) ? array_values(array_filter($breadcrumb['itemListElement'], 'is_array')) : [];
        $issues = [];
        $names = [];
        foreach ($items as $index => $item) {
            if ((int) ($item['position'] ?? 0) !== $index + 1) {
                $issues[] = self::issue('different', 'BreadcrumbList', 'itemListElement.' . $index . '.position', self::text($item['position'] ?? null), (string) ($index + 1), null);
            }
            $inner = is_array($item['item'] ?? null) ? $item['item'] : [];
            $names[] = self::text($item['name'] ?? ($inner['name'] ?? null));
        }
        if ($items === []) {
            return [self::issue('missing_property', 'BreadcrumbList', 'itemListElement', null, null, null)];
        }
        $lastName = $names[count($names) - 1];
        if ($type === 'category' && isset($expected['trail'])) {
            // The first link is the home page, named by the theme: the path
            // below Home is the shop's own.
            $printed = array_slice($names, 1);
            if ($printed !== $expected['trail']) {
                $issues[] = self::issue('different', 'BreadcrumbList', 'itemListElement.name', implode(' > ', array_map('strval', $printed)), implode(' > ', (array) $expected['trail']), 'Name');
            }
            $last = end($items);
            $lastItem = $last['item'] ?? null;
            $lastUrl = is_array($lastItem) ? self::text($lastItem['@id'] ?? ($lastItem['url'] ?? null)) : self::text($lastItem);
            if ($lastUrl === null || rtrim($lastUrl, '/') !== rtrim((string) $expected['url'], '/')) {
                $issues[] = self::issue($lastUrl === null ? 'missing_property' : 'different', 'BreadcrumbList', 'itemListElement.item', $lastUrl, (string) $expected['url'], null);
            }
        } elseif (isset($expected['last'])) {
            [$held, $label] = $expected['last'];
            if ($lastName !== $held) {
                $issues[] = self::issue('different', 'BreadcrumbList', 'itemListElement.name', $lastName, $held, $label);
            }
        }

        return $issues;
    }

    /**
     * The names of a category and its parents below Home, Home first left out,
     * in the language of the page.
     *
     * @return array<int, string>
     */
    private static function categoryTrail(int $idCategory, int $idLang): array
    {
        $trail = [];
        foreach (array_reverse((array) (new Category($idCategory, $idLang))->getParentsCategories($idLang)) as $category) {
            if (!is_array($category) || (int) ($category['level_depth'] ?? 0) <= 1 || !empty($category['is_root_category'])) {
                continue;
            }
            $trail[] = (string) $category['name'];
        }

        return $trail;
    }

    /**
     * The identifier given for a page, null when none was given, after its
     * checks; a mistake goes with the others of the call.
     *
     * @param array<string, mixed> $arguments
     * @param string $key
     * @param array<int, string> $problems
     * @param callable $displayed whether the identifier is a displayed object of the shop
     * @param string $thing
     * @param string $tool the list tool that gives the identifier
     *
     * @return int|null
     */
    private static function chosen(array $arguments, string $key, array &$problems, callable $displayed, string $thing, string $tool): ?int
    {
        if (!array_key_exists($key, $arguments) || $arguments[$key] === null) {
            return null;
        }
        $id = SomcpTool::id($arguments, $key);
        if ($id <= 0) {
            $problems[] = SomcpTool::notAnIdentifier($key);

            return 0;
        }
        // An inactive object has no public page: refused like one the shop
        // does not have, naming the tool that lists the others.
        if (!$displayed($id)) {
            $problems[] = SomcpTool::notFound($key, $thing, $id, $tool);
        }

        return $id;
    }

    /**
     * The active brand or CMS page of the shop with the smallest identifier.
     */
    private static function firstActive(string $table, int $idShop): int
    {
        $key = $table === 'cms' ? 'id_cms' : 'id_manufacturer';

        return (int) Db::getInstance()->getValue(
            'SELECT t.`' . $key . '` FROM `' . _DB_PREFIX_ . bqSQL($table) . '` t
             INNER JOIN `' . _DB_PREFIX_ . bqSQL($table) . '_shop` s ON s.`' . $key . '` = t.`' . $key . '`
             WHERE s.`id_shop` = ' . (int) $idShop . ' AND t.`active` = 1
             ORDER BY t.`' . $key . '` ASC'
        );
    }

    /**
     * The schema.org types of a JSON-LD object, one or several.
     *
     * @param array<mixed> $item
     *
     * @return array<int, string>
     */
    private static function types(array $item): array
    {
        $type = $item['@type'] ?? null;
        if (is_string($type)) {
            return [$type];
        }

        return is_array($type) ? array_values(array_filter($type, 'is_string')) : [];
    }

    /**
     * A printed value as text, null when absent or not a plain value.
     *
     * @param mixed $value
     */
    private static function text($value): ?string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return null;
    }

    private static function withoutQuery(string $url): string
    {
        $cut = strpos($url, '?');

        return rtrim($cut === false ? $url : substr($url, 0, $cut), '/');
    }

    /**
     * @return array<string, mixed>
     */
    private static function issue(string $code, ?string $type, ?string $property, ?string $printed, ?string $inShop, ?string $onScreen): array
    {
        // The names of somcp_audit_product_schema and
        // somcp_audit_product_entities for the same three things.
        return [
            'code' => $code,
            'type' => $type,
            'property' => $property,
            'printed' => $printed,
            'in_shop' => $inShop,
            'on_screen' => $onScreen,
        ];
    }
}

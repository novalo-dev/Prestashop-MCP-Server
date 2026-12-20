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
 * somcp_get_theme - the theme of the token's shop as Design > Theme & Logo
 * shows it: the theme in use and the other installed ones, the four logos of
 * the Logo panel, and the layout of every page of Choose layouts.
 *
 * The theme is read through the core ThemeRepository, built for the token's
 * shop, so its own config/themes/<theme>/shop<id>.json is the one read, the
 * way the back office reads it - never by parsing the file here. The pages are
 * Meta::getAllMeta(), the list Choose layouts draws its rows from, and a page
 * without its own setting takes the default layout, as the form does.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetTheme
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme',
            Somcp::t('Get the theme and page layouts'),
            'Returns the theme as Design > Theme & Logo shows it: the theme in use and the other installed ones, '
                . 'the four logos as download_ref for somcp_download_file (mail and invoice null when the header logo stands in for them), the layouts the '
                . 'theme offers, the default layout and the layout of every page of Choose layouts. Read only. For '
                . 'the meta titles and URLs of the pages use somcp_list_meta_pages; for the main menu, '
                . 'somcp_list_menu_links; for the modules that build each page, somcp_get_pages_configuration.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, '
                            . 'for the texts, which are translated; a code the shop does not have is refused. '
                            . 'The shop default language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo and Choose layouts open with the view right on the
            // themes page.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminThemes')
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

        // A misspelt argument would otherwise be ignored and the default
        // language answered, which the assistant would take for the one it
        // asked for.
        $errors = SomcpTool::unknownFields($arguments, ['language']);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        $theme = self::shopTheme();
        if ($theme === null) {
            return self::themeMissing();
        }
        $themeName = (string) $theme->getName();
        $repository = self::repository();

        $otherThemes = [];
        try {
            foreach ($repository->getListExcluding([$themeName]) as $other) {
                $otherThemes[] = self::describe($other);
            }
        } catch (Exception $e) {
            // A broken theme folder elsewhere must not hide the theme in use:
            // the list is information only.
            $otherThemes = [];
        }

        $defaultLayout = (string) $theme->get('theme_settings.default_layout');
        $ownLayouts = (array) $theme->getPageLayouts();

        $pages = [];
        // The rows of Choose layouts, in its order.
        foreach (Meta::getAllMeta($idLang) ?: [] as $meta) {
            $page = (string) $meta['page'];
            $title = (string) ($meta['title'] ?? '');
            $own = isset($ownLayouts[$page]) && $ownLayouts[$page] !== '' ? (string) $ownLayouts[$page] : null;
            $pages[] = [
                'page' => $page,
                // The screen shows the page name when the page has no title.
                'title' => $title !== '' ? $title : $page,
                'description' => (string) ($meta['description'] ?? ''),
                'layout' => $own ?? $defaultLayout,
                'uses_default' => $own === null,
            ];
        }

        return SomcpTool::json([
            'theme' => self::describe($theme),
            'other_themes' => $otherThemes,
            'logos' => self::logos($idShop),
            'default_layout' => $defaultLayout,
            'available_layouts' => self::layouts($theme),
            'pages' => $pages,
            'language' => $iso,
        ]);
    }

    /**
     * The layouts a theme offers its pages, as Choose layouts lists them.
     * Shared with somcp_update_theme_layout, which changes that list.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<int, array{layout: string, name: string, description: string}>
     */
    public static function layouts(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $available = [];
        foreach ((array) $theme->getAvailableLayouts() as $key => $layout) {
            $available[] = self::layout((string) $key, (array) $layout);
        }

        return $available;
    }

    /**
     * One entry of layouts().
     *
     * @param string $key
     * @param array<int|string, mixed> $layout what the configuration holds for it
     *
     * @return array{layout: string, name: string, description: string}
     */
    public static function layout(string $key, array $layout): array
    {
        return [
            'layout' => $key,
            'name' => (string) ($layout['name'] ?? $key),
            'description' => (string) ($layout['description'] ?? ''),
        ];
    }

    /**
     * The theme repository built for the token's shop, so each theme is read
     * with this shop's own configuration, as the back office reads it.
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\ThemeRepository
     */
    public static function repository(): PrestaShop\PrestaShop\Core\Addon\Theme\ThemeRepository
    {
        $legacy = Somcp::legacyContext();
        $builder = new PrestaShop\PrestaShop\Core\Addon\Theme\ThemeManagerBuilder($legacy, Db::getInstance());

        return $builder->buildRepository($legacy->shop);
    }

    /**
     * The theme the token's shop uses, or null when its folder or its
     * configuration is missing from the server. Shared with
     * somcp_update_theme_setting, which writes what this tool reads.
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null
     */
    public static function shopTheme(): ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme
    {
        try {
            return self::repository()->getInstanceByName((string) Somcp::legacyContext()->shop->theme_name);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * The answer when shopTheme() finds no theme.
     *
     * @return array<string, mixed>
     */
    public static function themeMissing(): array
    {
        return SomcpTool::text(
            'The theme of this shop (' . (string) Somcp::legacyContext()->shop->theme_name . ') cannot be read: '
                . 'its folder or its configuration is missing from the server.',
            true
        );
    }

    /**
     * The fields of a theme card of My theme for ... shop.
     *
     * The parent is on every card, not only on the theme in use, so a child
     * theme can be told apart from the theme it extends wherever it is
     * listed: the tools that put a theme in place or edit its stylesheet
     * pick it from this list. Public because somcp_create_child_theme
     * answers the theme it made in this same shape.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<string, string|null>
     */
    public static function describe(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $parent = (string) $theme->get('parent', '');

        return [
            'name' => (string) $theme->getName(),
            'display_name' => (string) $theme->get('display_name', $theme->getName()),
            'version' => (string) $theme->get('version', ''),
            'author' => (string) $theme->get('author.name', ''),
            'parent' => $parent !== '' ? $parent : null,
        ];
    }

    /**
     * The four logos of the Logo panel, as a download_ref each for
     * somcp_download_file, under the names of SomcpDownload::SHOP_LOGOS.
     *
     * The mail and invoice logos are optional: the shop prints the header logo
     * in their place, which the answer says rather than repeating it.
     * Public because somcp_update_logos compares what is given back with
     * them and answers with them once it has written.
     *
     * @param int $idShop
     *
     * @return array<string, array{download_ref:string}|bool|null>
     */
    public static function logos(int $idShop): array
    {
        $logos = [];
        foreach (array_keys(SomcpDownload::SHOP_LOGOS) as $field) {
            $logos[$field] = SomcpDownload::offer('shop_logo', $field, $idShop);
        }

        $logos['mail_uses_header'] = $logos['mail'] === null;
        $logos['invoice_uses_header'] = $logos['invoice'] === null;

        return $logos;
    }
}

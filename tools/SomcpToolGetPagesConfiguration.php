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
 * somcp_get_pages_configuration - Design > Theme & Logo > Pages
 * Configuration: for the home page, the category page and the product page,
 * the showcase modules that build it, under the headings of the screen, with
 * their state on the token's shop and the tools that configure each one.
 *
 * The screen belongs to ps_themecusto, but its lists are written in its
 * controller, not read from the theme: they are the same for Classic and
 * Hummingbird, and hold without the module. So they are copied here once
 * (PAGES) rather than read from it, and only the states of the modules are
 * read from the shop.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetPagesConfiguration
{
    /**
     * The pages, headings and modules of the screen, in its order, copied
     * from AdminPsThemeCustoConfiguration (ps_themecusto 1.2.1 on PrestaShop
     * 8.0.1 and 1.2.5 on 9.0.0, the same lists): getHomepageListConfiguration(),
     * getCategoryListConfiguration(), getProductListConfiguration() and the
     * labels of $categoryList. The headings that only link to other pages of
     * the back office (Categories, content, Product management) are left out:
     * a tool never answers an address of the back office. The Slider keeps
     * ps_imageslider where a PrestaShop Ready shop would show pshomeslider,
     * since the tools work on ps_imageslider.
     *
     * @var array<string, array{label: string, groups: array<string, array{label: string, modules: array<int, string>}>}>
     */
    public const PAGES = [
        'homepage' => [
            'label' => 'Homepage',
            'groups' => [
                'menu' => ['label' => 'Menu', 'modules' => [SomcpNativeModules::PS_MAINMENU]],
                'slider' => ['label' => 'Slider', 'modules' => [SomcpNativeModules::PS_IMAGESLIDER]],
                'home_products' => ['label' => 'Home Products', 'modules' => [
                    SomcpNativeModules::PS_FEATUREDPRODUCTS,
                    SomcpNativeModules::PS_BESTSELLERS,
                    SomcpNativeModules::PS_NEWPRODUCTS,
                    SomcpNativeModules::PS_SPECIALS,
                ]],
                'block_text' => ['label' => 'Text block', 'modules' => [SomcpNativeModules::PS_CUSTOMTEXT]],
                'banner' => ['label' => 'Banner', 'modules' => [SomcpNativeModules::PS_BANNER]],
                'social_newsletter' => ['label' => 'Social & Newsletter', 'modules' => [
                    SomcpNativeModules::PS_EMAILSUBSCRIPTION,
                    SomcpNativeModules::PS_SOCIALFOLLOW,
                ]],
                'footer' => ['label' => 'Footer', 'modules' => [
                    SomcpNativeModules::BLOCKREASSURANCE,
                    SomcpNativeModules::PS_LINKLIST,
                ]],
            ],
        ],
        'category_page' => [
            'label' => 'Category page',
            'groups' => [
                'menu' => ['label' => 'Menu', 'modules' => [SomcpNativeModules::PS_MAINMENU]],
                'navigation_column' => ['label' => 'Navigation column', 'modules' => [
                    'ps_categorytree',
                    SomcpNativeModules::PS_FACETEDSEARCH,
                ]],
                'social_newsletter' => ['label' => 'Social & Newsletter', 'modules' => [
                    SomcpNativeModules::PS_EMAILSUBSCRIPTION,
                    SomcpNativeModules::PS_SOCIALFOLLOW,
                ]],
                'footer' => ['label' => 'Footer', 'modules' => [
                    SomcpNativeModules::BLOCKREASSURANCE,
                    SomcpNativeModules::PS_LINKLIST,
                ]],
            ],
        ],
        'product_page' => [
            'label' => 'Product page',
            'groups' => [
                'menu' => ['label' => 'Menu', 'modules' => [SomcpNativeModules::PS_MAINMENU]],
                'product_detail' => ['label' => 'Product detail', 'modules' => [
                    SomcpNativeModules::BLOCKREASSURANCE,
                    'ps_sharebuttons',
                    'productcomments',
                ]],
                'product_block' => ['label' => 'Product block', 'modules' => [
                    'ps_categoryproducts',
                    'ps_viewedproduct',
                    'ps_crossselling',
                ]],
                'social_newsletter' => ['label' => 'Social & Newsletter', 'modules' => [
                    SomcpNativeModules::PS_EMAILSUBSCRIPTION,
                    SomcpNativeModules::PS_SOCIALFOLLOW,
                ]],
                'footer' => ['label' => 'Footer', 'modules' => [SomcpNativeModules::PS_LINKLIST]],
            ],
        ],
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_pages_configuration',
            Somcp::t('Get the pages configuration'),
            'Reads Design > Theme & Logo > Pages Configuration: for the Homepage, the Category page and the Product '
                . 'page, the showcase modules that build it under the headings of the screen (Menu, Slider, Home '
                . 'Products...), installed first, each with installed, active and active_on_mobile as '
                . 'somcp_list_modules answers them, and the tools that configure it. A module not on disk is left '
                . 'out. Read only; takes no argument.',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Pages Configuration is a tab of Theme & Logo, which opens with
            // the view right on the themes page, as somcp_get_theme.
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
        // A misspelt argument would otherwise be ignored, and the assistant
        // would take the whole map for the part it asked for.
        $problems = SomcpTool::unknownFields($arguments, []);
        if ($problems !== []) {
            return SomcpTool::refused('read', $problems);
        }

        $idShop = Somcp::currentShopId();

        // Read once for the whole map: a module shows on several pages, and
        // each read of the disk loads every module's config.xml.
        $onDisk = [];
        foreach (SomcpModules::onDisk() as $item) {
            $onDisk[Tools::strtolower((string) ($item->name ?? ''))] = $item;
        }
        $states = SomcpModules::states($idShop);
        $tools = self::toolsByModule();

        $rows = [];
        $pages = [];
        foreach (self::PAGES as $page => $definition) {
            $groups = [];
            foreach ($definition['groups'] as $group => $heading) {
                $installed = [];
                $others = [];
                foreach ($heading['modules'] as $name) {
                    // The screen leaves out a module whose folder is gone,
                    // and would download it on a PrestaShop Ready shop only.
                    if (!isset($onDisk[$name])) {
                        continue;
                    }
                    if (!isset($rows[$name])) {
                        // The row somcp_list_modules answers, so the states
                        // read the same in both tools.
                        $row = SomcpModules::row($onDisk[$name], $states[$name] ?? null);
                        $rows[$name] = [
                            'name' => $row['name'],
                            'display_name' => $row['display_name'],
                            'installed' => $row['installed'],
                            'active' => $row['active'],
                            'active_on_mobile' => $row['active_on_mobile'],
                            'tools' => $tools[$name] ?? [],
                        ];
                    }
                    // Installed first, as sortArrayInstalledModulesFirst()
                    // orders a heading, each part keeping the screen's order.
                    if ($rows[$name]['installed']) {
                        $installed[] = $rows[$name];
                    } else {
                        $others[] = $rows[$name];
                    }
                }
                $groups[] = [
                    'group' => $group,
                    'label' => $heading['label'],
                    'modules' => array_merge($installed, $others),
                ];
            }
            $pages[] = [
                'page' => $page,
                'label' => $definition['label'],
                'groups' => $groups,
            ];
        }

        return SomcpTool::json([
            'pages' => $pages,
            'next' => 'Enable, disable or switch a module for mobiles with somcp_set_module_active; install one with '
                . 'somcp_install_module; change where a block shows with somcp_list_module_positions; configure a '
                . 'block with the tools listed under it.',
        ]);
    }

    /**
     * The registered tools of each module of PrestaShop, read from what each
     * tool declares with onModule(), so a tool added later shows here with
     * no list to keep.
     *
     * @return array<string, array<int, string>> module name => sorted tool names
     */
    private static function toolsByModule(): array
    {
        $byModule = [];
        foreach (SomcpToolRegistry::getInstance()->all() as $name => $tool) {
            foreach ($tool->getNativeModules() as $module) {
                $byModule[$module][] = (string) $name;
            }
        }
        foreach ($byModule as $module => $names) {
            sort($names);
            $byModule[$module] = array_values(array_unique($names));
        }

        return $byModule;
    }
}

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
 * somcp_update_theme_configuration - sets the display settings a child theme
 * of Classic or Hummingbird brings when it is enabled: the block
 * global_settings.configuration of its config/theme.yml.
 *
 * The back office has no screen for what a theme declares: an integrator
 * edits theme.yml by hand. A closed list of display settings, under the names
 * and the rules of somcp_update_product_settings: a theme decides how the
 * shop looks, and no configuration key is ever taken by its name. The
 * settings of the shop now are changed with that tool, not here.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of a child theme, the reading and the writing of its configuration,
// the answers of a write of a theme and the rules of each setting are theirs.
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolGetProductSettings.php';
require_once __DIR__ . '/SomcpToolUpdateProductSettings.php';

class SomcpToolUpdateThemeConfiguration
{
    /** @var array<int, string> the path of the block in a theme's configuration */
    private const BLOCK = ['global_settings', 'configuration'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_configuration',
            Somcp::t('Set the display settings of a child theme'),
            'Sets the display settings a child theme of Classic or Hummingbird brings when it is enabled, such as '
                . 'the products per page and their order, under the names of somcp_update_product_settings. They '
                . 'replace the shop\'s own when the theme is enabled, and stay after another theme is enabled. Read '
                . 'settings first with somcp_get_theme_config, and show differs_from_shop to the merchant before '
                . 'somcp_use_theme. Nothing changes on the shop now: its settings are changed with '
                . 'somcp_update_product_settings.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_config returns.',
                    ],
                    'settings' => [
                        'type' => 'object',
                        'description' => 'The settings to set, as somcp_get_theme_config answers settings: a key '
                            . 'left out is kept, null takes it out of the theme, which then no longer sets it.',
                        'properties' => [
                            'products_per_page' => ['type' => ['integer', 'null'], 'description' => 'Products per page, 1 or more.'],
                            'default_order_by' => [
                                'type' => ['string', 'null'],
                                'description' => 'Default order by: name, price, date_add, date_upd, position, brand, quantity, reference; sales from PrestaShop 9.',
                            ],
                            'default_order_way' => ['type' => ['string', 'null'], 'description' => 'Default order method: asc or desc.'],
                            'new_product_days' => ['type' => ['integer', 'null'], 'description' => 'Days a product is considered new, 0 or more.'],
                            'display_available_quantities' => ['type' => ['boolean', 'null'], 'description' => 'Display available quantities on the product page.'],
                            'remaining_quantities_below' => ['type' => ['integer', 'null'], 'description' => 'Display remaining quantities when lower than this, 0 or more.'],
                            'display_unavailable_attributes' => ['type' => ['boolean', 'null'], 'description' => 'Display unavailable attributes on the product page.'],
                            'add_to_cart_with_combinations' => ['type' => ['boolean', 'null'], 'description' => 'Display the Add to cart button when a product has combinations.'],
                            'display_discounted_unit_price' => ['type' => ['boolean', 'null'], 'description' => 'Display the discounted unit price.'],
                            'out_of_stock_label_in_listings' => ['type' => ['boolean', 'null'], 'description' => 'Display out-of-stock label on product listing pages.'],
                            'combination_image_in_listings' => ['type' => ['boolean', 'null'], 'description' => 'Use combination image in listings. PrestaShop 9 and later.'],
                            'image_base_format' => [
                                'type' => ['string', 'null'],
                                'description' => 'Base format of Design > Image Settings: jpg, png (only when the image is a PNG) or png_all.',
                            ],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
                'required' => ['theme', 'settings'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as somcp_update_theme_css:
            // the edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'settings']);

        $theme = null;
        if (!array_key_exists('theme', $arguments) || $arguments['theme'] === null) {
            // Required, as every write of a theme: never the shop's theme
            // without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            // By name, or as the theme object the read answers.
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        // The file as enabling reads it, which is also the one written.
        $declared = $theme !== null ? SomcpToolGetThemeConfig::declared($theme) : null;
        if ($theme !== null && $declared === null) {
            $errors[] = 'theme: the configuration of ' . (string) $theme->getName() . ' (config/theme.yml) cannot be read';
        }
        $map = $declared !== null ? $declared->get(implode('.', self::BLOCK), []) : [];
        $map = is_array($map) ? $map : [];
        $before = SomcpToolGetThemeConfig::settings($map);

        $fields = array_merge(SomcpToolGetThemeConfig::SETTINGS, [SomcpToolGetThemeConfig::IMAGE_FORMAT]);
        $given = $arguments['settings'] ?? null;
        $changes = [];
        $previous = [];
        if (!is_array($given) || $given === [] || array_is_list($given)) {
            $errors[] = 'settings: required - at least one display setting, as somcp_get_theme_config answers settings';
        } else {
            // The list is closed: no configuration key is taken by its name.
            $errors = array_merge($errors, SomcpTool::unknownFields($given, $fields, [], 'settings.'));
            foreach ($fields as $field) {
                if (!array_key_exists($field, $given)) {
                    continue;
                }
                $key = $field === SomcpToolGetThemeConfig::IMAGE_FORMAT
                    ? SomcpToolGetThemeConfig::IMAGE_FORMAT_KEY
                    : SomcpToolUpdateProductSettings::configurationKey($field);
                $old = $before[$field] ?? null;
                $value = $given[$field];
                $previous[$field] = $old;
                if ($value === $old) {
                    // The read given back, or a setting the theme does not
                    // set taken out again: no change.
                    continue;
                }
                if ($value === null) {
                    unset($map[$key]);
                } elseif ($field === SomcpToolGetThemeConfig::IMAGE_FORMAT) {
                    if (!in_array($value, SomcpToolGetThemeConfig::IMAGE_FORMATS, true)) {
                        $errors[] = SomcpTool::oneOf('settings.' . $field, SomcpToolGetThemeConfig::IMAGE_FORMATS);
                        continue;
                    }
                    $map[$key] = $value;
                } else {
                    // The rule and the refusal of the tool that sets it on
                    // the shop, then the code the core stores for it.
                    $value = SomcpToolUpdateProductSettings::checked($field, $value, 'settings.' . $field, $errors);
                    if ($value === null) {
                        continue;
                    }
                    $map[$key] = SomcpToolUpdateProductSettings::stored($field, $value);
                }
                $changes[] = ['field' => $field, 'old' => $old, 'new' => $value];
            }
        }

        if ($errors !== [] || $theme === null || $declared === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $base = ['theme' => SomcpToolUpdateThemeCss::card($theme)];
        if ($changes === []) {
            return SomcpTool::json(['updated' => false] + $base + [
                'settings' => (object) $before,
                'reason' => 'The theme already sets these values.',
            ]);
        }

        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path. A
        // key the tool does not know stays in the map untouched; an empty
        // map removes the block.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        if (!SomcpToolGetThemeConfig::writeBlock($dir, $name, self::BLOCK, $map === [] ? null : $map)) {
            return SomcpToolUpdateThemeCss::failed($idEmployee);
        }
        // The theme and the names of the settings, never their values.
        SomcpLogger::log('theme_configuration_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' '
            . implode(', ', array_column($changes, 'field')), '', $idEmployee);

        $settings = SomcpToolGetThemeConfig::settings($map);
        $answer = ['updated' => true] + $base + [
            'changes' => $changes,
            'settings' => (object) $settings,
            'previous' => (object) $previous,
            'differs_from_shop' => self::differsFromShop($settings, $idShop),
            'applies' => SomcpToolGetThemeConfig::APPLIES,
        ];
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The settings of the theme whose value is not the shop's own now: what
     * enabling the theme will change, to show the merchant before.
     *
     * @param array<string, bool|int|string> $settings as the theme sets them
     * @param int $idShop
     *
     * @return array<int, array{field: string, theme: mixed, shop: mixed}>
     */
    private static function differsFromShop(array $settings, int $idShop): array
    {
        $shop = SomcpToolGetProductSettings::settings($idShop, []);
        $shop[SomcpToolGetThemeConfig::IMAGE_FORMAT] = (string) Configuration::get(
            SomcpToolGetThemeConfig::IMAGE_FORMAT_KEY,
            null,
            (int) Shop::getGroupFromShop($idShop),
            $idShop
        );
        $differs = [];
        foreach ($settings as $field => $value) {
            if (($shop[$field] ?? null) !== $value) {
                $differs[] = ['field' => $field, 'theme' => $value, 'shop' => $shop[$field] ?? null];
            }
        }

        return $differs;
    }
}

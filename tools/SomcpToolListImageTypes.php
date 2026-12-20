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
 * somcp_list_image_types - the image sizes of the shop, as Design > Image
 * Settings shows them: the name, the width, the height and the pictures each
 * is made for.
 *
 * somcp_get_theme_config reads the sizes a theme brings the day it is enabled;
 * this one reads those the shop makes its pictures in now, and gives the
 * id_image_type a change of one needs. The rows are in the words of the theme
 * tools, so a size read in one place is compared with the other as it is.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme of the shop, its configuration as enabling reads it and the words for
// the pictures of a size are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeImageType.php';

class SomcpToolListImageTypes
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_image_types',
            Somcp::t('List the image sizes'),
            'Lists the image sizes the shop makes its pictures in, as Design > Image Settings: id_image_type, name, '
                . 'width and height in pixels, and scope, the pictures each is made for. in_theme says the theme of '
                . 'this shop declares the size, so its templates draw it: never rename or delete that one. '
                . 'missing_from_shop names the sizes the theme declares and the shop lacks. Read only. The sizes a '
                . 'theme brings when it is enabled: somcp_get_theme_config; add, change or delete one: '
                . 'somcp_create_image_type, somcp_update_image_type, somcp_delete_image_type.',
            [
                'type' => 'object',
                'properties' => [
                    'scope' => [
                        'type' => ['string', 'null'],
                        'enum' => array_merge(SomcpToolUpdateThemeImageType::SCOPES, [null]),
                        'description' => 'Only the sizes made for these pictures. Left out, every size.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The sizes have their own page, and that is the one a merchant
            // would open to look at them.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminImages')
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
        $errors = SomcpTool::unknownFields($arguments, ['scope']);
        $scope = $arguments['scope'] ?? null;
        if ($scope !== null && !in_array($scope, SomcpToolUpdateThemeImageType::SCOPES, true)) {
            $errors[] = SomcpTool::oneOf('scope', SomcpToolUpdateThemeImageType::SCOPES);
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        $all = self::sizes();
        $types = $scope === null ? $all : array_values(array_filter($all, static function (array $type) use ($scope): bool {
            return in_array($scope, $type['scope'], true);
        }));

        return SomcpTool::json([
            'image_types' => $types,
            'returned' => count($types),
            'themed' => SomcpToolUpdateThemeImageType::themed(),
            // Against every size, whatever the filter: one the filter left
            // out is not missing.
            'missing_from_shop' => array_values(array_diff(self::declaredNames(), array_column($all, 'name'))),
        ]);
    }

    /**
     * Every size of the shop, by identifier as the page lists them.
     *
     * The table has no shop: the sizes are the same for every one. Where they
     * are kept by theme, those of every theme are read, as the page does.
     *
     * @return array<int, array{id_image_type: int, name: string, width: int, height: int, scope: array<int, string>, image_fitment: string|null, theme: string|null, in_theme: bool}>
     */
    public static function sizes(): array
    {
        $declared = self::declaredNames();
        $sizes = [];
        // Every column, since two of them depend on the version.
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'image_type` ORDER BY `id_image_type` ASC');
        foreach ($rows ?: [] as $row) {
            $theme = (string) ($row['theme_name'] ?? '');
            $sizes[] = [
                'id_image_type' => (int) $row['id_image_type'],
                'name' => (string) $row['name'],
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'scope' => array_values(array_filter(
                    SomcpToolUpdateThemeImageType::SCOPES,
                    static function (string $kind) use ($row): bool {
                        return (bool) $row[$kind];
                    }
                )),
                'image_fitment' => isset($row['image_fitment']) ? (string) $row['image_fitment'] : null,
                'theme' => $theme !== '' ? $theme : null,
                'in_theme' => in_array((string) $row['name'], $declared, true),
            ];
        }

        return $sizes;
    }

    /**
     * One size as a row of this list, or null when the shop does not have it.
     *
     * Public so the tools that write a size answer it read back under the
     * same keys as this list.
     *
     * @param int $idImageType
     *
     * @return array{id_image_type: int, name: string, width: int, height: int, scope: array<int, string>, image_fitment: string|null, theme: string|null, in_theme: bool}|null
     */
    public static function size(int $idImageType): ?array
    {
        foreach (self::sizes() as $size) {
            if ($size['id_image_type'] === $idImageType) {
                return $size;
            }
        }

        return null;
    }

    /**
     * The names of the sizes the theme of this shop declares, none when the
     * theme cannot be read: the sizes of the shop are listed all the same.
     *
     * @return array<int, string>
     */
    public static function declaredNames(): array
    {
        $theme = SomcpToolGetTheme::shopTheme();
        if ($theme === null) {
            return [];
        }
        // A child theme as its file says now, the copy the core keeps being
        // older than an edit by hand; any other as the core reads it.
        $theme = SomcpToolGetThemeConfig::declared($theme) ?? $theme;
        $types = $theme->get('global_settings.image_types', []);

        return is_array($types) ? array_map('strval', array_keys($types)) : [];
    }
}

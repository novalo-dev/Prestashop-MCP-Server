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
 * somcp_use_theme - what Use this theme then Yes does on a card of
 * Design > Theme & Logo, for the token's shop.
 *
 * Only Classic, Hummingbird and their child themes are put in place: the
 * module knows what they bring (the modules, hooks and image sizes of their
 * theme.yml), and its main use is the child an assistant made. The switch
 * goes through the core's ThemeManager::enable(), as the back office's
 * EnableThemeHandler does, so the core's own right check and validator apply.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme repository, the shape of a theme card and the rule of the themes an
// assistant may work on are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';

class SomcpToolUseTheme
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_use_theme',
            Somcp::t('Use a theme'),
            'Puts a theme in place on this shop, as Use this theme on its card of Design > Theme & Logo: the '
                . 'storefront changes, and the modules, hooks and image sizes of the theme are applied. Only '
                . 'Classic, Hummingbird and their child themes; name comes from somcp_get_theme. Name the theme '
                . 'that leaves and the one that comes and ask before calling, then read the warning back. '
                . 'Replayable: the theme already in use answers changed false.',
            [
                'type' => 'object',
                'properties' => [
                    'name' => [
                        'type' => 'string',
                        'description' => 'Technical name of an installed theme, the name field of somcp_get_theme '
                            . '(theme or other_themes): Classic, Hummingbird or one of their child themes.',
                    ],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Yes of Use this theme takes the edit right on the themes page,
            // the right ThemeManager::enable() checks itself.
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

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['name']);
        $theme = null;
        $given = $arguments['name'] ?? null;
        $wanted = is_string($given) ? trim($given) : '';
        if ($wanted === '') {
            $errors[] = 'name: required - find it with somcp_get_theme';
        } else {
            // The name is only compared with the installed themes: the theme
            // enabled is the repository's, never a folder the call builds.
            try {
                foreach (SomcpToolGetTheme::repository()->getList() as $installed) {
                    if ($installed instanceof PrestaShop\PrestaShop\Core\Addon\Theme\Theme
                        && (string) $installed->getName() === $wanted
                    ) {
                        $theme = $installed;
                        break;
                    }
                }
            } catch (Exception $e) {
                $theme = null;
            }
            if ($theme === null) {
                $errors[] = SomcpTool::notFound('name', 'theme', $wanted, 'somcp_get_theme', 'name');
            } elseif (!SomcpToolCreateChildTheme::official($theme)) {
                $errors[] = 'name: only Classic, Hummingbird and their child themes are put in place through the '
                    . 'module - use the back office for this one';
                $theme = null;
            } else {
                $from = (string) $theme->get('meta.compatibility.from', '');
                if ($from !== '' && version_compare(_PS_VERSION_, $from, '<')) {
                    $errors[] = 'name: ' . (string) $theme->get('display_name', $wanted) . ' needs PrestaShop '
                        . $from . ' or later';
                    $theme = null;
                }
            }
        }

        // EnableThemeHandler refuses outside a single shop: the theme is a
        // column of one shop.
        if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
            $errors[] = 'Themes can be changed only in single shop context';
        }

        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $name = (string) $theme->getName();
        $displayName = (string) $theme->get('display_name', $name);
        if ($name === (string) Somcp::currentShop()->theme_name) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => SomcpToolGetTheme::describe($theme),
                'reason' => $displayName . ' is already the theme of this shop.',
            ]);
        }

        $previous = SomcpToolGetTheme::shopTheme();

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($name, $displayName, $theme, $previous): array {
            $legacy = Somcp::legacyContext();
            // The module manager enable() builds reads services of the back
            // office's container, which the MCP endpoint does not have.
            $restore = SomcpBackOffice::asBackOffice();
            $problem = null;
            try {
                // build() takes the employee of the context, the token's, so
                // the core checks the edit right of Theme & Logo itself.
                $manager = (new PrestaShop\PrestaShop\Core\Addon\Theme\ThemeManagerBuilder($legacy, Db::getInstance()))->build();
                if (!$manager->enable($name)) {
                    // The validator keeps a list or a sentence, false for none.
                    $found = $manager->getErrors($name);
                    if (is_array($found) && $found !== []) {
                        $problem = (string) reset($found);
                    } elseif (is_string($found) && $found !== '') {
                        $problem = $found;
                    } else {
                        $problem = 'the theme could not be enabled';
                    }
                }
            } catch (Throwable $e) {
                // A message of the core may name a folder of the server.
                $problem = trim(str_replace(_PS_ROOT_DIR_, '', $e->getMessage()));
            } finally {
                $restore();
            }

            if ($problem !== null) {
                return SomcpTool::refused('changed', ['name: ' . $displayName . ' - ' . $problem]);
            }

            // As EnableThemeHandler: the storefront's rendered pages and the
            // combined files of Performance belong to the theme that left.
            Tools::clearSmartyCache();
            Media::clearCache();

            $warnings = ['The modules and hooks of ' . $displayName . ' were applied: check the storefront and '
                . 'the positions of Design > Positions.'];
            if ($previous !== null
                && (array) $previous->get('global_settings.image_types', []) != (array) $theme->get('global_settings.image_types', [])
            ) {
                $warnings[] = 'The image sizes changed: regenerate the thumbnails on Design > Image Settings.';
            }

            return SomcpTool::json([
                'changed' => true,
                'previous' => $previous !== null ? SomcpToolGetTheme::describe($previous) : null,
                'theme' => SomcpToolGetTheme::describe($theme),
                'warning' => implode(' ', $warnings),
            ]);
        });
    }
}

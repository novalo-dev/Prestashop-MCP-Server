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
 * somcp_create_child_theme - a child theme of Classic or Hummingbird, the
 * step the tab Advanced Customization of Design > Theme & Logo explains how
 * to do by hand.
 *
 * The child holds three files: its config/theme.yml, an empty
 * assets/css/custom.css and the parent's preview.png. Everything else - the
 * templates, images and scripts - is looked for in the parent by the core
 * (ThemeValidator::hasRequiredFiles(), AbstractAssetManager::getFullPath()),
 * and the storefront loads the child's custom.css over the parent's
 * theme.css. Only these two parents are taken: a theme bought or made by the
 * merchant is never copied nor written by the module. The answer sends to
 * the tool that puts the child in place, the step that follows.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme repository and the shape of a theme card are its.
require_once __DIR__ . '/SomcpToolGetTheme.php';

class SomcpToolCreateChildTheme
{
    /**
     * The themes the module lets an assistant dress, through a child.
     */
    public const PARENTS = ['classic', 'hummingbird'];

    /**
     * Folder names a child may not take, whatever the case: the two parents
     * and the folder of the core's shared theme libraries.
     */
    private const RESERVED = ['classic', 'hummingbird', '_libraries'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_create_child_theme',
            Somcp::t('Create a child theme'),
            'Creates a child theme of Classic or Hummingbird: it takes every template, image and script of its '
                . 'parent, and its own stylesheet is loaded over the parent\'s. The child is created, not used: the '
                . 'shop keeps its theme until somcp_use_theme puts it in place. parent comes from somcp_get_theme. Say which theme is copied and under which '
                . 'name before calling. Not to be retried: a second call answers that the name exists, and '
                . 'somcp_get_theme lists the child. To copy a child: somcp_duplicate_theme. No other theme is ever written.',
            [
                'type' => 'object',
                'properties' => [
                    'parent' => [
                        'type' => 'string',
                        'description' => 'The theme to extend, classic or hummingbird, its name as somcp_get_theme '
                            . 'gives it; it must be installed on the shop.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'The technical name of the child, also its folder: lower-case letters, '
                            . 'digits, - and _, 64 characters at most, for example classic-child. A name an '
                            . 'installed theme has is refused.',
                    ],
                    'display_name' => [
                        'type' => 'string',
                        'description' => 'The name shown on the card of Design > Theme & Logo, 1 to 64 characters. '
                            . 'The parent\'s name followed by " child" when left out.',
                    ],
                ],
                'required' => ['parent', 'name'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Adding a theme takes the add right on the themes page, as Add
            // new theme does.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminThemes')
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

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was created.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['parent', 'name', 'display_name']);
        $themesDir = (string) _PS_ALL_THEMES_DIR_;

        $parent = is_string($arguments['parent'] ?? null) ? trim($arguments['parent']) : '';
        $parentConfig = null;
        if ($parent === '') {
            $errors[] = 'parent: required - classic or hummingbird';
        } else {
            // basename() keeps the value to a folder of themes/ before it
            // names any file.
            $parent = basename($parent);
            $installed = is_file($themesDir . $parent . '/config/theme.yml');
            if (!in_array($parent, self::PARENTS, true)) {
                $errors[] = $installed
                    ? 'parent: only Classic and Hummingbird take a child theme through the module'
                    : SomcpTool::notFound('parent', 'theme', $parent, 'somcp_get_theme', 'name');
            } elseif (!$installed) {
                $errors[] = SomcpTool::notFound('parent', 'theme', $parent, 'somcp_get_theme', 'name');
            } else {
                $parentConfig = self::readConfig($themesDir . $parent . '/config/theme.yml');
                if ($parentConfig === null || (string) ($parentConfig['parent'] ?? '') !== '') {
                    $errors[] = 'parent: the configuration of the theme ' . $parent . ' cannot be read as a parent theme';
                    $parentConfig = null;
                } else {
                    $from = (string) ($parentConfig['meta']['compatibility']['from'] ?? '');
                    if ($from !== '' && version_compare(_PS_VERSION_, $from, '<')) {
                        $errors[] = 'parent: ' . (string) ($parentConfig['display_name'] ?? $parent)
                            . ' needs PrestaShop ' . $from . ' or later';
                        $parentConfig = null;
                    }
                }
            }
        }

        $name = basename(self::nameOf($arguments, $errors));
        $displayName = self::displayNameOf($arguments, $errors);

        if ($errors !== [] || $parentConfig === null) {
            return SomcpTool::refused('created', $errors);
        }

        if ($displayName === null) {
            $displayName = (string) ($parentConfig['display_name'] ?? $parent) . ' child';
        }

        // The parent's own keys are kept - meta, global_settings,
        // theme_settings, dependencies - so the child enabled applies the
        // parent's modules, hooks, image types and layouts.
        $config = $parentConfig;
        $config['name'] = $name;
        $config['display_name'] = $displayName;
        $config['version'] = '1.0.0';
        $config['author'] = ['name' => (string) Configuration::get('PS_SHOP_NAME', null, null, $idShop)];
        $config['parent'] = $parent;
        // The parent's templates find their images, styles and scripts in the
        // parent's folder (FrontController::getTemplateVarUrls()).
        $config['assets'] = ['use_parent_assets' => true];

        $dir = $themesDir . $name . '/';
        if (!self::write($dir, $themesDir . $parent . '/', $config)) {
            Tools::deleteDirectory($dir);

            return SomcpTool::text('The child theme could not be written on the server. Nothing was created.', true);
        }

        [$theme, $problems] = self::readBack($name);
        if ($theme === null || $problems !== []) {
            // Nothing half made is left in themes/: the back office would
            // list a theme it cannot enable.
            Tools::deleteDirectory($dir);

            return SomcpTool::refused('created', array_map(static function ($problem): string {
                return 'theme: ' . (string) $problem;
            }, $problems));
        }

        return SomcpTool::json([
            'created' => true,
            'theme' => SomcpToolGetTheme::describe($theme),
            'in_use' => false,
            'next' => 'Use it with somcp_use_theme, then write its stylesheet with somcp_update_theme_css.',
        ]);
    }

    /**
     * The name a call gives a new theme, which is its folder too, with what
     * is wrong in $errors. Public: somcp_duplicate_theme names one the same way.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return string
     */
    public static function nameOf(array $arguments, array &$errors): string
    {
        $name = is_string($arguments['name'] ?? null) ? trim($arguments['name']) : '';
        if ($name === '') {
            $errors[] = 'name: required, lower-case letters, digits, - and _ only, 64 characters at most';
        } elseif (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $name)) {
            $errors[] = 'name: lower-case letters, digits, - and _ only, 64 characters at most';
        } elseif (self::taken((string) _PS_ALL_THEMES_DIR_, $name)) {
            $errors[] = 'name: a theme named ' . $name . ' already exists - pick another name';
        }

        return $name;
    }

    /**
     * The name a call gives the card of a new theme, null when left out, with
     * what is wrong in $errors. Public, as nameOf().
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    public static function displayNameOf(array $arguments, array &$errors): ?string
    {
        if (($arguments['display_name'] ?? null) === null) {
            return null;
        }
        $given = is_string($arguments['display_name']) ? trim($arguments['display_name']) : '';
        if ($given === '' || Tools::strlen($given) > 64 || preg_match('/[<>]/', $given)) {
            $errors[] = 'display_name: 1 to 64 characters, without < or >';

            return null;
        }

        return $given;
    }

    /**
     * A theme just written, read by the repository and checked as the back
     * office checks one added: null or the reasons when it cannot be used.
     * Public, as nameOf().
     *
     * @param string $name
     *
     * @return array{0: PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null, 1: array<int, string>}
     */
    public static function readBack(string $name): array
    {
        try {
            $theme = SomcpToolGetTheme::repository()->getInstanceByName($name);
            $validator = new PrestaShop\PrestaShop\Core\Addon\Theme\ThemeValidator(
                Somcp::legacyContext()->getTranslator(),
                new PrestaShop\PrestaShop\Adapter\Configuration()
            );
            // getErrors() answers false for a valid theme.
            $problems = $validator->isValid($theme) ? [] : (array) $validator->getErrors($name);
        } catch (Exception $e) {
            return [null, ['the child theme cannot be read back']];
        }

        return [$theme, array_values(array_map('strval', $problems))];
    }

    /**
     * Whether a theme is one the module lets an assistant work on: Classic,
     * Hummingbird or a child of one of them. Shared with the tools that put
     * a theme in place or write its stylesheet, so the rule reads once.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return bool
     */
    public static function official(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): bool
    {
        $parent = (string) $theme->get('parent', '');
        if ($parent === '') {
            return in_array((string) $theme->getName(), self::PARENTS, true);
        }

        return in_array($parent, self::PARENTS, true);
    }

    /**
     * Whether a folder of themes/ already has the name, whatever its case:
     * on a case-insensitive file system the two would be one folder.
     *
     * @param string $themesDir
     * @param string $name
     *
     * @return bool
     */
    private static function taken(string $themesDir, string $name): bool
    {
        $lower = Tools::strtolower($name);
        if (in_array($lower, self::RESERVED, true)) {
            return true;
        }
        foreach (scandir($themesDir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && Tools::strtolower($entry) === $lower) {
                return true;
            }
        }

        return false;
    }

    /**
     * A theme's configuration, read the way ThemeRepository reads it: the
     * parent's here, the child's by somcp_get_theme_css for its stylesheets.
     *
     * @param string $file
     *
     * @return array<string, mixed>|null
     */
    public static function readConfig(string $file): ?array
    {
        try {
            $data = Symfony\Component\Yaml\Yaml::parseFile($file);
        } catch (Exception $e) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    /**
     * Writes the three files of the child, nothing outside its folder.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $parentDir the parent's folder, with its trailing slash
     * @param array<string, mixed> $config
     *
     * @return bool false as soon as one write fails
     */
    private static function write(string $dir, string $parentDir, array $config): bool
    {
        if (!@mkdir($dir . 'config', 0755, true) || !@mkdir($dir . 'assets/css', 0755, true)) {
            return false;
        }
        if (file_put_contents($dir . 'config/theme.yml', Symfony\Component\Yaml\Yaml::dump($config, 6, 2)) === false) {
            return false;
        }
        if (file_put_contents($dir . 'assets/css/custom.css', '') === false) {
            return false;
        }
        // The card of Theme & Logo shows this picture; a parent without one
        // still gives a valid child, the validator says what is missing.
        if (is_file($parentDir . 'preview.png') && !@copy($parentDir . 'preview.png', $dir . 'preview.png')) {
            return false;
        }

        return true;
    }
}

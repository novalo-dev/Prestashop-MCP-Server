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
 * somcp_get_theme_config - what the configuration of a child theme of Classic
 * or Hummingbird sets when the theme is enabled: the modules it enables,
 * disables, resets and hooks, the hooks it creates, its image types and its
 * settings, with the blocks that differ from its parent.
 *
 * The back office has no screen for it: an integrator reads config/theme.yml
 * by hand. The blocks are read from that file, as enabling the theme reads
 * it, not from the copy the core keeps of it while the theme is in place. The
 * layouts and the stylesheets have their own tools.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme card, the reading of a parent's file and the rule of the themes an
// assistant may work on are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
// The names and the words of the display settings are those of the tool that
// changes them on the shop.
require_once __DIR__ . '/SomcpToolUpdateProductSettings.php';
// The renames of a write and the answer of a failed one are theirs.
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';
require_once __DIR__ . '/SomcpToolUpdateGeneralSettings.php';

class SomcpToolGetThemeConfig
{
    /** When the blocks answered take effect: none does when the file changes. */
    public const APPLIES = 'when the theme is enabled with somcp_use_theme';

    /** What a file is called beside its place while the configuration is written: the new one, the one replaced. */
    private const NEW_SUFFIX = '.somcp-new';
    private const OLD_SUFFIX = '.somcp-old';

    /**
     * @var array<int, string> the display settings a theme may bring, under the names of
     *                         somcp_update_product_settings. A closed list: a theme decides how the shop
     *                         looks, what decides how it sells stays with that tool. Public: the tool that
     *                         writes them takes the same ones.
     */
    public const SETTINGS = [
        'products_per_page', 'default_order_by', 'default_order_way', 'new_product_days',
        'display_available_quantities', 'remaining_quantities_below', 'display_unavailable_attributes',
        'add_to_cart_with_combinations', 'display_discounted_unit_price', 'out_of_stock_label_in_listings',
        'combination_image_in_listings',
    ];

    /** The one display setting of Design > Image Settings, and its configuration key. */
    public const IMAGE_FORMAT = 'image_base_format';
    public const IMAGE_FORMAT_KEY = 'PS_IMAGE_QUALITY';

    /** @var array<int, string> the base formats every version offers */
    public const IMAGE_FORMATS = ['jpg', 'png', 'png_all'];

    /** The keys of global_settings a block of the answer holds. */
    private const GLOBAL_KEYS = ['configuration', 'modules', 'hooks', 'image_types'];

    /** The keys of theme_settings that are layouts, read by somcp_get_theme. */
    private const LAYOUT_KEYS = ['default_layout', 'layouts'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme_config',
            Somcp::t('Read the configuration of a child theme'),
            'Reads what a child theme of Classic or Hummingbird sets when it is enabled (config/theme.yml): modules '
                . 'enabled, disabled, reset (somcp_update_theme_modules), hooked (somcp_update_theme_hooks), unhooked '
                . '(somcp_update_theme_unhooked_modules), hooks created (somcp_update_theme_custom_hook), image_types '
                . '(somcp_update_theme_image_type), settings (somcp_update_theme_configuration). differs_from_parent '
                . 'names the blocks unlike the parent\'s, missing_required the keys it needs, malformed the '
                . 'blocks written wrong. Not what the shop has now. Layouts: somcp_get_theme; stylesheets: '
                . 'somcp_get_theme_css.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_get_theme_css.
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
        $errors = SomcpTool::unknownFields($arguments, ['theme']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        $name = (string) $theme->getName();
        $declared = self::declared($theme);
        if ($declared === null) {
            return SomcpTool::refused('read', ['theme: the configuration of ' . $name . ' (config/theme.yml) cannot be read']);
        }
        $config = self::config($declared);
        $blocks = $config['blocks'];
        $differs = self::differs($theme);
        $settings = self::settings($blocks['configuration']);
        // Maps, even when empty: an empty list would say another shape.
        $blocks['configuration'] = (object) $blocks['configuration'];
        $blocks['other_settings'] = (object) $blocks['other_settings'];

        return SomcpTool::json([
            'theme' => SomcpToolGetTheme::describe($theme),
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
            'parent_found' => $differs !== null,
        ] + $blocks + [
            'settings' => (object) $settings,
            'missing_required' => self::missing($declared),
            'malformed' => $config['malformed'],
            'differs_from_parent' => $differs,
            'applies' => self::APPLIES,
        ]);
    }

    /**
     * The blocks of a child's configuration that are not those of its parent,
     * null when the file of either cannot be read. Public:
     * somcp_list_theme_changes names them beside the files.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array<int, string>|null
     */
    public static function differs(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): ?array
    {
        // The folder is the bare name the theme's own file gives, one of the
        // two parents theme() lets through.
        $parent = SomcpToolCreateChildTheme::readConfig(
            SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', ''))) . 'config/theme.yml'
        );
        $declared = self::declared($theme);
        if ($parent === null || $declared === null) {
            return null;
        }
        $blocks = self::config($declared)['blocks'];
        $differs = [];
        foreach (self::blocks($parent)['blocks'] as $block => $value) {
            // Compared as written out: the child may come from the JSON
            // the core keeps and the parent from its YAML, where a whole
            // number is not always of the same type.
            if (json_encode($value) !== json_encode($blocks[$block])) {
                $differs[] = $block;
            }
        }

        return $differs;
    }

    /**
     * A child theme as its config/theme.yml declares it now, or null when the
     * file cannot be read. Public: the tools that write a block read it here.
     *
     * ThemeManager::enable() deletes the JSON the core keeps of a theme
     * (config/themes/<theme>/shop<id>.json) and reads theme.yml again, while
     * the repository answers that JSON as long as it exists: for a file
     * edited since, the repository's theme describes what enabling will not
     * do. Built as ThemeRepository::getInstanceByName() builds it from the
     * file, so the core's own constructor lays it over the parent's.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child, as the repository gives it
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null
     */
    public static function declared(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme
    {
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
        $data = SomcpToolCreateChildTheme::readConfig($dir . 'config/theme.yml');
        // The constructor reads the name and, for a child, its parent's file.
        if ($data === null || !is_string($data['name'] ?? null) || !is_string($data['parent'] ?? null)) {
            return null;
        }
        $data['directory'] = rtrim($dir, '/');
        try {
            return new PrestaShop\PrestaShop\Core\Addon\Theme\Theme($data);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Replaces one value of a child theme's configuration: writeBlocks() with
     * one entry. Public: every tool that writes a block of the configuration
     * writes it through here or through writeBlocks().
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $name the theme's name, as the repository gave it
     * @param array<int, string> $keys the path of the value, for example global_settings, image_types, <name>
     * @param mixed $value null removes the key
     *
     * @return bool false when it could not be written, every file as it was
     */
    public static function writeBlock(string $dir, string $name, array $keys, $value): bool
    {
        return self::writeBlocks($dir, $name, [[$keys, $value]]);
    }

    /**
     * Replaces values of a child theme's configuration, every other key kept:
     * in its config/theme.yml and in the copies the core keeps of it
     * (config/themes/<theme>/theme.json and shop<id>.json), which the shop
     * reads instead of theme.yml while they exist.
     *
     * All the files or none: a theme.yml cut by a full disk could not be
     * enabled any more, and copies that no longer say what it says would
     * have the shop and the read disagree. Each text is first written whole
     * beside its file, then the files are put in place by renames that are
     * undone when one fails.
     *
     * A file without the first key of a path has its parent's whole value
     * for it (Theme::__construct() lays the child over the parent key by key
     * at the first level only), and would lose it the day it gets its own:
     * the parent's value is copied into the file first. Nothing is written
     * when the parent's file is then needed and cannot be read.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $name the theme's name, as the repository gave it
     * @param array<int, array{0: array<int, string>, 1: mixed}> $blocks the path of each value and the value, null removes the key
     *
     * @return bool false when they could not all be written, every file as it was
     */
    public static function writeBlocks(string $dir, string $name, array $blocks): bool
    {
        $ymlFile = $dir . 'config/theme.yml';
        $config = SomcpToolCreateChildTheme::readConfig($ymlFile);
        if ($config === null || $blocks === [] || in_array([], array_column($blocks, 0), true)) {
            return false;
        }
        // The paths apart from what the files hold: the value written comes
        // from the call, the paths never do.
        $paths = [$ymlFile];
        $contents = [$config];
        $confDir = rtrim((string) _PS_CONFIG_DIR_, '/') . '/themes/' . basename($name) . '/';
        foreach (is_dir($confDir) ? (scandir($confDir) ?: []) : [] as $entry) {
            if ($entry !== 'theme.json' && !preg_match('/^shop\d+\.json$/', $entry)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($confDir . $entry), true);
            if (is_array($data)) {
                $paths[] = $confDir . $entry;
                $contents[] = $data;
            }
        }

        $parent = null;
        $texts = [];
        // Every file is worked out before the first is written, so a parent
        // that cannot be read leaves them all as they were.
        foreach ($contents as $i => $data) {
            foreach ($blocks as [$keys, $value]) {
                $first = (string) $keys[0];
                if (!array_key_exists($first, $data)) {
                    // The folder is the bare name the child's own file gives.
                    $parent = $parent ?? SomcpToolCreateChildTheme::readConfig(
                        SomcpToolGetThemeCss::directory(basename((string) ($config['parent'] ?? ''))) . 'config/theme.yml'
                    );
                    if ($parent === null) {
                        return false;
                    }
                    $data[$first] = $parent[$first] ?? [];
                }
                $at = &$data;
                foreach (array_slice($keys, 0, -1) as $key) {
                    if (!isset($at[$key]) || !is_array($at[$key])) {
                        $at[$key] = [];
                    }
                    $at = &$at[$key];
                }
                $last = $keys[count($keys) - 1];
                if ($value === null) {
                    unset($at[$last]);
                } else {
                    $at[$last] = $value;
                }
                unset($at);
            }
            // The YAML as the other tools of the child write it, the JSON as
            // ThemeRepository does.
            $text = $i === 0 ? Symfony\Component\Yaml\Yaml::dump($data, 6, 2) : json_encode($data);
            if (!is_string($text)) {
                return false;
            }
            $texts[$i] = $text;
        }

        return self::putInPlace($paths, $texts);
    }

    /**
     * Replaces files by new texts, all of them or none.
     *
     * @param array<int, string> $paths existing files
     * @param array<int, string> $texts the text of each, under the same index
     *
     * @return bool false when one could not be written, every file as it was
     */
    private static function putInPlace(array $paths, array $texts): bool
    {
        $steps = [];
        try {
            foreach ($paths as $i => $path) {
                // A full disk writes part of a text and answers its length.
                if (@file_put_contents($path . self::NEW_SUFFIX, $texts[$i]) !== strlen($texts[$i])) {
                    return false;
                }
                // The file keeps the rights it had, whatever the server
                // gives a new one.
                $rights = fileperms($path);
                if ($rights !== false) {
                    @chmod($path . self::NEW_SUFFIX, $rights & 0777);
                }
                $steps[] = [$path, $path . self::OLD_SUFFIX];
                $steps[] = [$path . self::NEW_SUFFIX, $path];
            }
            if (!SomcpToolUpdateThemeFile::moves($steps)) {
                return false;
            }
            foreach ($paths as $path) {
                @unlink($path . self::OLD_SUFFIX);
            }

            return true;
        } finally {
            foreach ($paths as $path) {
                if (is_file($path . self::NEW_SUFFIX)) {
                    @unlink($path . self::NEW_SUFFIX);
                }
            }
        }
    }

    /**
     * The answer when the configuration could not be written, every file as
     * it was. Public: the tools that write a block of it stop on the same
     * answer, which names the tool that reads it.
     *
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    public static function failed(int $idEmployee): array
    {
        return SomcpToolUpdateGeneralSettings::failed(
            [],
            'the files could not be written on the server, they were left as they were',
            $idEmployee,
            'The configuration of the theme',
            'somcp_get_theme_config',
            'theme_config_update_failed'
        );
    }

    /**
     * The blocks of a theme's configuration as the shop applies them. Public:
     * the tools that write one block read it here.
     *
     * The core reads a child's theme.yml over its parent's, key by key at the
     * first level only: a child without global_settings has its parent's
     * whole, one with them has nothing of its parent's.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array{blocks: array<string, mixed>, malformed: array<int, string>}
     */
    public static function config(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $attributes = [];
        foreach (['meta', 'global_settings', 'theme_settings', 'dependencies'] as $key) {
            $attributes[$key] = $theme->get($key);
        }

        return self::blocks($attributes);
    }

    /**
     * The blocks of a configuration, whichever file it was read from. A block
     * of the wrong shape is empty and named in malformed, and so is an entry
     * the core could not apply, so the rest can still be read.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array{blocks: array<string, mixed>, malformed: array<int, string>}
     */
    private static function blocks(array $attributes): array
    {
        $malformed = [];
        // The array under a key, empty when the key is absent or null, as ~
        // is written in a theme.yml.
        $under = static function ($from, string $key, array $blocks) use (&$malformed): array {
            $value = is_array($from) ? ($from[$key] ?? []) : [];
            if (!is_array($value)) {
                $malformed = array_merge($malformed, $blocks);

                return [];
            }

            return $value;
        };
        $moduleBlocks = ['modules_to_enable', 'modules_to_disable', 'modules_to_reset'];
        $hookBlocks = ['hooks', 'modules_unhooked', 'custom_hooks'];

        $compatibility = $under($under($attributes, 'meta', ['compatibility']), 'compatibility', ['compatibility']);
        $global = $under($attributes, 'global_settings', array_merge($moduleBlocks, $hookBlocks, ['image_types', 'configuration', 'other_settings']));
        $settings = $under($attributes, 'theme_settings', ['other_settings']);
        $modules = $under($global, 'modules', $moduleBlocks);
        $hooks = $under($global, 'hooks', $hookBlocks);

        $blocks = [
            'compatibility' => [
                'from' => $compatibility['from'] ?? null,
                'to' => $compatibility['to'] ?? null,
                'framework' => $compatibility['framework'] ?? null,
            ],
            'modules_to_enable' => self::names($under($modules, 'to_enable', ['modules_to_enable']), 'modules_to_enable', $malformed),
            'modules_to_disable' => self::names($under($modules, 'to_disable', ['modules_to_disable']), 'modules_to_disable', $malformed),
            'modules_to_reset' => self::names($under($modules, 'to_reset', ['modules_to_reset']), 'modules_to_reset', $malformed),
            'modules_disabled_on_leave' => self::names(
                $under($under($attributes, 'dependencies', ['modules_disabled_on_leave']), 'modules', ['modules_disabled_on_leave']),
                'modules_disabled_on_leave',
                $malformed
            ),
            'hooks' => self::hooks($under($hooks, 'modules_to_hook', ['hooks']), $malformed),
            'modules_unhooked' => self::unhooked($under($hooks, 'modules_to_unhook', ['modules_unhooked']), $malformed),
            'custom_hooks' => self::customHooks($under($hooks, 'custom_hooks', ['custom_hooks']), $malformed),
            'image_types' => self::imageTypes($under($global, 'image_types', ['image_types']), $malformed),
            'configuration' => self::map($under($global, 'configuration', ['configuration']), 'configuration', $malformed),
            'other_settings' => array_diff_key(self::map($global, 'other_settings', $malformed), array_flip(self::GLOBAL_KEYS))
                + array_diff_key(self::map($settings, 'other_settings', $malformed), array_flip(self::LAYOUT_KEYS)),
        ];

        return ['blocks' => $blocks, 'malformed' => array_values(array_unique($malformed))];
    }

    /**
     * The modules a configuration puts on each hook, from the content of a
     * theme.yml. Public: the tools that read the parent of a child, which no
     * Theme object stands for, read its hooks here.
     *
     * @param array<string, mixed> $attributes the file, as SomcpToolCreateChildTheme::readConfig() reads it
     *
     * @return array<int, array{hook: string, modules: array<int, array{module: string, exceptions: array<int, string>}>, keeps_other_modules: bool}>
     */
    public static function hooksOf(array $attributes): array
    {
        return self::blocks($attributes)['blocks']['hooks'];
    }

    /**
     * The display settings a configuration block sets, in the words of
     * somcp_update_product_settings: what somcp_update_theme_configuration
     * takes back. A key the list does not hold, or a stored value outside the
     * words of its setting, is left out: it stays readable in configuration.
     * Public: the tool that writes them reads them here.
     *
     * @param array<string, mixed> $configuration global_settings.configuration, {KEY: value}
     *
     * @return array<string, bool|int|string>
     */
    public static function settings(array $configuration): array
    {
        $settings = [];
        foreach (self::SETTINGS as $field) {
            $key = SomcpToolUpdateProductSettings::configurationKey($field);
            $word = array_key_exists($key, $configuration) ? SomcpToolUpdateProductSettings::worded($field, $configuration[$key]) : null;
            if ($word !== null) {
                $settings[$field] = $word;
            }
        }
        if (in_array($configuration[self::IMAGE_FORMAT_KEY] ?? null, self::IMAGE_FORMATS, true)) {
            $settings[self::IMAGE_FORMAT] = $configuration[self::IMAGE_FORMAT_KEY];
        }

        return $settings;
    }

    /**
     * A list of module names.
     *
     * @param array<int|string, mixed> $list
     * @param string $block
     * @param array<int, string> $malformed
     *
     * @return array<int, string>
     */
    private static function names(array $list, string $block, array &$malformed): array
    {
        $names = [];
        foreach ($list as $key => $name) {
            if (is_int($key) && is_string($name) && $name !== '') {
                $names[] = $name;
            } else {
                $malformed[] = $block;
            }
        }

        return $names;
    }

    /**
     * A map of keys to values: a list where the file should hold one is
     * malformed.
     *
     * @param array<int|string, mixed> $map
     * @param string $block
     * @param array<int, string> $malformed
     *
     * @return array<string, mixed>
     */
    private static function map(array $map, string $block, array &$malformed): array
    {
        $read = [];
        foreach ($map as $key => $value) {
            if (is_int($key)) {
                $malformed[] = $block;
            } else {
                $read[$key] = $value;
            }
        }

        return $read;
    }

    /**
     * The modules by hook, in the order of the file. An entry is a module
     * name, {module: {except_pages: [...]}}, or null, which keeps at that
     * place the modules already on the hook the theme does not name
     * (HookConfigurator::getThemeHooksConfiguration()).
     *
     * @param array<int|string, mixed> $hooks
     * @param array<int, string> $malformed
     *
     * @return array<int, array{hook: string, modules: array<int, array{module: string, exceptions: array<int, string>}>, keeps_other_modules: bool}>
     */
    private static function hooks(array $hooks, array &$malformed): array
    {
        $read = [];
        foreach (self::map($hooks, 'hooks', $malformed) as $hook => $entries) {
            // The core leaves out a hook whose value is not a list.
            if (!is_array($entries)) {
                $malformed[] = 'hooks';
                continue;
            }
            $modules = [];
            $keeps = false;
            foreach ($entries as $key => $entry) {
                if ($entry === null) {
                    $keeps = true;
                    continue;
                }
                $module = is_array($entry) ? key($entry) : $entry;
                $options = is_array($entry) ? current($entry) : [];
                $pages = is_array($options) ? ($options['except_pages'] ?? []) : [];
                if (!is_int($key) || !is_string($module) || $module === '' || !is_array($pages)) {
                    $malformed[] = 'hooks';
                    continue;
                }
                $modules[] = ['module' => $module, 'exceptions' => self::names(array_values($pages), 'hooks', $malformed)];
            }
            $read[] = ['hook' => $hook, 'modules' => $modules, 'keeps_other_modules' => $keeps];
        }

        return $read;
    }

    /**
     * The modules the theme takes off a hook, read from PrestaShop 9.1.0 and
     * ignored before. A null entry (~) takes every module off the hook
     * (HookRepository::unHookModules()), so it is answered apart, in
     * all_modules, and is not malformed.
     *
     * @param array<int|string, mixed> $hooks
     * @param array<int, string> $malformed
     *
     * @return array<int, array{hook: string, modules: array<int, string>, all_modules: bool}>
     */
    private static function unhooked(array $hooks, array &$malformed): array
    {
        $read = [];
        foreach (self::map($hooks, 'modules_unhooked', $malformed) as $hook => $modules) {
            if (!is_array($modules)) {
                $malformed[] = 'modules_unhooked';
                continue;
            }
            $named = array_values(array_filter($modules, static function ($module): bool {
                return $module !== null;
            }));
            $read[] = [
                'hook' => $hook,
                'modules' => self::names($named, 'modules_unhooked', $malformed),
                'all_modules' => count($named) !== count($modules),
            ];
        }

        return $read;
    }

    /**
     * @param array<int|string, mixed> $hooks
     * @param array<int, string> $malformed
     *
     * @return array<int, array{name: string, title: mixed, description: mixed}>
     */
    private static function customHooks(array $hooks, array &$malformed): array
    {
        $read = [];
        foreach ($hooks as $hook) {
            if (!is_array($hook) || !is_string($hook['name'] ?? null)) {
                $malformed[] = 'custom_hooks';
                continue;
            }
            $read[] = ['name' => $hook['name'], 'title' => $hook['title'] ?? null, 'description' => $hook['description'] ?? null];
        }

        return $read;
    }

    /**
     * @param array<int|string, mixed> $types
     * @param array<int, string> $malformed
     *
     * @return array<int, array{name: string, width: mixed, height: mixed, scope: array<int, string>, image_fitment: mixed}>
     */
    private static function imageTypes(array $types, array &$malformed): array
    {
        $read = [];
        foreach (self::map($types, 'image_types', $malformed) as $name => $type) {
            $scope = is_array($type) ? ($type['scope'] ?? []) : null;
            if (!is_array($type) || !is_array($scope)) {
                $malformed[] = 'image_types';
                continue;
            }
            $read[] = [
                'name' => $name,
                'width' => $type['width'] ?? null,
                'height' => $type['height'] ?? null,
                'scope' => self::names($scope, 'image_types', $malformed),
                // How a picture fits the size, read by PrestaShop 9.2 and
                // later; null for a size that does not say.
                'image_fitment' => $type['image_fitment'] ?? null,
            ];
        }

        return $read;
    }

    /**
     * The keys the core requires to enable a theme that this one lacks, by
     * the core's own list and its own test.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<int, string>
     */
    private static function missing(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        return array_values(array_filter(self::requiredProperties(), static function (string $key) use ($theme): bool {
            return !$theme->has($key);
        }));
    }

    /**
     * The keys without which the core does not enable a theme, by its own
     * list. Public: a tool that takes an entry out of a block asks it which
     * ones must stay.
     *
     * @return array<int, string>
     */
    public static function requiredProperties(): array
    {
        $validator = new PrestaShop\PrestaShop\Core\Addon\Theme\ThemeValidator(
            Somcp::legacyContext()->getTranslator(),
            new PrestaShop\PrestaShop\Adapter\Configuration()
        );

        return array_values($validator->getRequiredProperties());
    }
}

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
 * somcp_update_theme_hooks - sets the modules a child theme of Classic or
 * Hummingbird puts on one hook when it is enabled: one entry of
 * global_settings.hooks.modules_to_hook of its config/theme.yml.
 *
 * The back office has no screen for it: an integrator edits theme.yml by
 * hand. Nothing changes on the shop until the theme is enabled; the modules
 * hooked now are changed with somcp_hook_module and its companions.
 *
 * Only plain module names are written. The core does not apply an entry
 * carrying pages reliably: on 8.0 and 9.0 it hooks the module twice, and
 * from 9.1 the module loses its place in the list and its pages. The pages a
 * module is hidden on are set on the shop, once the theme is enabled.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of a child theme, the reading and the writing of its configuration
// and the answers of a write of a theme are theirs.
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolHookModule.php';

class SomcpToolUpdateThemeHooks
{
    /** The modules one hook takes at most. */
    private const MAX_MODULES = 50;

    /** @var array<int, string> the path of the block in a theme's configuration */
    private const BLOCK = ['global_settings', 'hooks', 'modules_to_hook'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_hooks',
            Somcp::t('Set the modules a child theme hooks'),
            'Sets the modules a child theme of Classic or Hummingbird puts on one hook when it is enabled, in their '
                . 'order: the list replaces the modules of that hook, and a module named here leaves the other places '
                . 'it is on unless the theme lists it there too (unhooked_elsewhere). keeps_other_modules keeps the '
                . 'merchant\'s other blocks on the hook, and stays as it is when left out. Read the list first with '
                . 'somcp_get_theme_config and have the merchant confirm before emptying a hook. Nothing changes on '
                . 'the shop now: the hooks of the shop are changed with somcp_hook_module.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_config returns.',
                    ],
                    'hook' => [
                        'type' => 'string',
                        'description' => 'The hook, as somcp_list_module_positions answers name or as '
                            . 'somcp_get_theme_config answers hooks[].hook or custom_hooks[].name. A place of the '
                            . 'storefront only.',
                    ],
                    'modules' => [
                        'type' => 'array',
                        'description' => 'The modules of the hook in their order, 50 at most; an empty list empties '
                            . 'the hook when the theme is enabled. As somcp_get_theme_config answers hooks[].modules.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'module' => [
                                    'type' => 'string',
                                    'description' => 'Technical name of the module, as somcp_list_modules answers name.',
                                ],
                                'exceptions' => [
                                    'type' => 'array',
                                    'items' => ['type' => 'string'],
                                    'description' => 'Only as read: the pages are set with '
                                        . 'somcp_update_module_exceptions once the theme is enabled.',
                                ],
                            ],
                            'required' => ['module'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'keeps_other_modules' => [
                        'type' => 'boolean',
                        'description' => 'true: the modules already on the hook that the theme does not name stay, '
                            . 'after the theme\'s. Left out: kept as the theme has it. Alone, changes only this.',
                    ],
                    'remove' => [
                        'type' => 'boolean',
                        'description' => 'true takes the hook out of the list: the theme no longer touches it. Not with modules.',
                    ],
                ],
                'required' => ['theme', 'hook'],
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'hook', 'modules', 'keeps_other_modules', 'remove']);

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
        $list = $declared !== null ? $declared->get(implode('.', self::BLOCK), []) : [];
        $list = is_array($list) ? $list : [];

        // The hooks the theme creates: the shop has them once it is enabled,
        // which is when this list is read.
        $created = $declared !== null ? array_column(SomcpToolGetThemeConfig::config($declared)['blocks']['custom_hooks'], 'name') : [];

        $hook = self::hookOf($arguments, $list, $created, $errors);
        // The entry of the file, as written, when the theme sets the hook.
        $current = $hook !== null && is_array($list[$hook] ?? null) ? $list[$hook] : null;

        $remove = self::flag($arguments, 'remove', $errors) === true;
        $keeps = self::flag($arguments, 'keeps_other_modules', $errors);
        $hasModules = array_key_exists('modules', $arguments) && $arguments['modules'] !== null;
        if ($remove && $hasModules) {
            $errors[] = 'modules: give modules or remove, not both';
        }
        if ($remove && $keeps !== null) {
            $errors[] = 'keeps_other_modules: give keeps_other_modules or remove, not both';
        }
        if (!$remove && !$hasModules && $keeps === null) {
            $errors[] = 'modules: required - the list of modules, keeps_other_modules, or remove: true';
        }
        if ($hook !== null && $current === null) {
            if ($remove) {
                $errors[] = 'remove: the theme does not set ' . $hook;
            } elseif (!$hasModules && $keeps !== null) {
                $errors[] = 'modules: required - the theme does not set ' . $hook;
            }
        }

        // The entry to write: the modules given, or those of the file when
        // only keeps_other_modules changes, then ~ last.
        $entry = [];
        if ($hasModules) {
            $entry = self::modules($arguments['modules'], $hook, $current ?? [], $errors);
        } elseif ($current !== null) {
            $entry = array_values(array_filter($current, static function ($module): bool {
                return $module !== null;
            }));
        }
        if ($keeps ?? ($current !== null && in_array(null, $current, true))) {
            $entry[] = null;
        }

        if ($errors !== [] || $theme === null || $declared === null || $hook === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        $previous = self::entryOf($declared, $hook);
        $base = [
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'hook' => $hook,
        ];

        // Compared as the read answers them, so an entry of the read given
        // back as it was writes nothing, wherever the file has its ~.
        if (!$remove && $previous !== null && self::read($hook, $entry) === $previous) {
            return SomcpTool::json(['updated' => false] + $base + [
                'entry' => $previous,
                'reason' => 'The theme already sets these modules on ' . $hook . '.',
            ]);
        }

        if (!SomcpToolGetThemeConfig::writeBlock($dir, $name, array_merge(self::BLOCK, [$hook]), $remove ? null : $entry)) {
            return SomcpToolGetThemeConfig::failed($idEmployee);
        }
        // The theme and the hook only: the journal does not list the modules.
        SomcpLogger::log('theme_hooks_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $hook . ' '
            . ($remove ? 'removed' : count(array_filter($entry)) . ' modules'), '', $idEmployee);

        // The list as it was just written: the entry answered is the one the
        // read answers for it, compared with it above.
        unset($list[$hook]);
        if (!$remove) {
            $list[$hook] = $entry;
        }
        $answer = ['updated' => true] + $base + [
            'previous' => $previous,
            'entry' => $remove ? null : self::read($hook, $entry),
            'unhooked_elsewhere' => self::unhookedElsewhere($remove ? [] : $entry, $list, $idShop),
            'applies' => SomcpToolGetThemeConfig::APPLIES,
        ];
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The hook a call names: one the shop has, under the exact name the
     * positions answer, or one the theme already sets or creates, which the
     * core creates when the theme is enabled. A place of the storefront only,
     * as somcp_hook_module. Public: the tool of the modules a theme takes off a
     * hook names one by the same rule.
     *
     * @param array<string, mixed> $arguments
     * @param array<int|string, mixed> $list the block of the theme written, keyed by hook
     * @param array<int, string> $created the hooks the theme creates
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    public static function hookOf(array $arguments, array $list, array $created, array &$errors): ?string
    {
        if (!array_key_exists('hook', $arguments) || $arguments['hook'] === null) {
            $errors[] = 'hook: required - the name somcp_list_module_positions answers';

            return null;
        }
        $name = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
        $id = $name !== '' && Validate::isHookName($name) ? (int) Hook::getIdByName($name, false) : 0;
        $stored = $id > 0 ? (string) Db::getInstance()->getValue(
            'SELECT `name` FROM `' . _DB_PREFIX_ . 'hook` WHERE `id_hook` = ' . (int) $id
        ) : '';
        $set = $name !== '' && Validate::isHookName($name)
            && (array_key_exists($name, $list) || in_array($name, $created, true));
        if (!$set && ($stored === '' || $stored !== $name)) {
            $errors[] = SomcpTool::notFound('hook', 'hook', is_scalar($arguments['hook']) ? (string) $arguments['hook'] : '', 'somcp_list_module_positions', 'name');

            return null;
        }
        if (!Hook::isDisplayHookName($name)) {
            $errors[] = 'hook: ' . $name . ' is not a place of the storefront - only the positionable hooks are changed here';

            return null;
        }

        return $name;
    }

    /**
     * A boolean argument, null when left out. Public, as hookOf().
     *
     * @param array<string, mixed> $arguments
     * @param string $field
     * @param array<int, string> $errors
     *
     * @return bool|null
     */
    public static function flag(array $arguments, string $field, array &$errors): ?bool
    {
        if (!array_key_exists($field, $arguments) || $arguments[$field] === null) {
            return null;
        }
        if (!is_bool($arguments[$field])) {
            $errors[] = $field . ': true or false';

            return null;
        }

        return $arguments[$field];
    }

    /**
     * The modules given, as the core reads them in the file: each a plain
     * name. A module whose pages are given back as the file has them keeps
     * its entry of the file as it is; any other pages are refused.
     *
     * @param mixed $given
     * @param string|null $hook null when the hook was refused: the modules are still checked
     * @param array<int|string, mixed> $current the entry of the file for this hook
     * @param array<int, string> $errors
     *
     * @return array<int, mixed>
     */
    private static function modules($given, ?string $hook, array $current, array &$errors): array
    {
        if (!is_array($given) || !array_is_list($given)) {
            $errors[] = 'modules: a list of {module}, in the order of the hook';

            return [];
        }
        if (count($given) > self::MAX_MODULES) {
            $errors[] = 'modules: ' . self::MAX_MODULES . ' at most';

            return [];
        }
        // The entries of the file that carry pages, by module.
        $withPages = [];
        foreach ($current as $stored) {
            if (is_array($stored) && is_string(key($stored))) {
                $options = current($stored);
                $pages = is_array($options) ? ($options['except_pages'] ?? []) : [];
                $withPages[(string) key($stored)] = [is_array($pages) ? array_values($pages) : [], $stored];
            }
        }

        $entry = [];
        $seen = [];
        foreach ($given as $i => $item) {
            $path = 'modules[' . $i . ']';
            if (!is_array($item) || array_is_list($item)) {
                $errors[] = $path . ': an object {module}';
                continue;
            }
            foreach (array_keys($item) as $key) {
                if (!in_array($key, ['module', 'exceptions'], true)) {
                    $errors[] = $path . '.' . $key . ': not a field of this tool';
                }
            }
            $name = is_string($item['module'] ?? null) ? trim($item['module']) : '';
            // Present in modules/, installed or not: enabling the theme
            // installs the modules it hooks.
            $instance = $name !== '' && Validate::isModuleName($name) ? Module::getInstanceByName($name) : false;
            if (!$instance instanceof Module) {
                $errors[] = SomcpTool::notFound($path . '.module', 'module', is_scalar($item['module'] ?? null) ? (string) $item['module'] : '', 'somcp_list_modules', 'name');
                continue;
            }
            if (isset($seen[$name])) {
                $errors[] = $path . '.module: ' . $name . ' is already in the list';
                continue;
            }
            $seen[$name] = true;
            if ($hook !== null && !$instance->isHookableOn($hook)) {
                $errors[] = $path . '.module: This module cannot be transplanted to this hook.';
                continue;
            }
            $pages = $item['exceptions'] ?? [];
            if ($pages === []) {
                $entry[] = $name;
            } elseif (isset($withPages[$name]) && $pages === $withPages[$name][0]) {
                $entry[] = $withPages[$name][1];
            } else {
                $errors[] = $path . '.exceptions: set the pages with somcp_update_module_exceptions once the theme is enabled';
            }
        }

        return $entry;
    }

    /**
     * The entry of one hook as somcp_get_theme_config answers it, null when
     * the theme does not set the hook. Public: the tool of the hooks a theme
     * creates and that of the modules it takes off one read what the theme puts
     * there.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param string $hook
     *
     * @return array<string, mixed>|null
     */
    public static function entryOf(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $hook): ?array
    {
        foreach (SomcpToolGetThemeConfig::config($theme)['blocks']['hooks'] as $entry) {
            if ($entry['hook'] === $hook) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * An entry about to be written, in the shape entryOf() answers one, to
     * compare the two.
     *
     * @param string $hook
     * @param array<int, mixed> $entry
     *
     * @return array<string, mixed>
     */
    private static function read(string $hook, array $entry): array
    {
        $modules = [];
        foreach ($entry as $module) {
            if (is_string($module)) {
                $modules[] = ['module' => $module, 'exceptions' => []];
            } elseif (is_array($module)) {
                $options = current($module);
                $pages = is_array($options) ? ($options['except_pages'] ?? []) : [];
                $modules[] = ['module' => (string) key($module), 'exceptions' => is_array($pages) ? array_values($pages) : []];
            }
        }

        return ['hook' => $hook, 'modules' => $modules, 'keeps_other_modules' => in_array(null, $entry, true)];
    }

    /**
     * What enabling the theme takes each module of the list off: the display
     * hooks of this shop the module is on now and that the theme does not
     * list it on. The core removes a module the theme names from every
     * display hook, then only puts it where the theme lists it.
     *
     * @param array<int, mixed> $entry the entry written
     * @param array<int|string, mixed> $list modules_to_hook of the theme, once written
     * @param int $idShop
     *
     * @return array<int, array{module: string, hooks: array<int, string>}>
     */
    private static function unhookedElsewhere(array $entry, array $list, int $idShop): array
    {
        // Where the theme lists each module, hook names in lower case: the
        // core finds a hook whatever the case of its name.
        $listed = [];
        foreach ($list as $hook => $modules) {
            foreach (is_array($modules) ? $modules : [] as $module) {
                $name = is_array($module) ? (string) key($module) : $module;
                if (is_string($name)) {
                    $listed[$name][strtolower((string) $hook)] = true;
                }
            }
        }
        $elsewhere = [];
        foreach ($entry as $module) {
            $name = is_array($module) ? (string) key($module) : $module;
            if (!is_string($name)) {
                continue;
            }
            $rows = Db::getInstance()->executeS(
                'SELECT h.`name` FROM `' . _DB_PREFIX_ . 'hook_module` hm'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'module` m ON m.`id_module` = hm.`id_module`'
                . ' WHERE hm.`id_shop` = ' . $idShop . ' AND m.`name` = \'' . pSQL($name) . '\''
                . ' ORDER BY h.`name` ASC'
            ) ?: [];
            $hooks = [];
            foreach ($rows as $row) {
                $hook = (string) $row['name'];
                if (Hook::isDisplayHookName($hook) && !isset($listed[$name][strtolower($hook)])) {
                    $hooks[] = $hook;
                }
            }
            if ($hooks !== []) {
                $elsewhere[] = ['module' => $name, 'hooks' => $hooks];
            }
        }

        return $elsewhere;
    }
}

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
 * somcp_update_theme_unhooked_modules - sets the modules a child theme of
 * Classic or Hummingbird takes off one hook when it is enabled: one entry of
 * global_settings.hooks.modules_to_unhook of its config/theme.yml.
 *
 * somcp_update_theme_hooks says what a theme puts somewhere, this one what it
 * takes away: the Classic shipped from 9.1.0 keeps the merchant's other blocks
 * on every hook, so a module left out of a list there stays on the shop. The
 * back office has no screen for it: an integrator edits theme.yml by hand.
 *
 * PrestaShop reads the block from 9.1.0 only. Before, an entry would be
 * written and never applied, so nothing but taking one out is accepted.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of a child theme, the reading and the writing of its configuration,
// the hook a call names and the answers of a write of a theme are theirs.
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeHooks.php';

class SomcpToolUpdateThemeUnhookedModules
{
    /** The modules one entry takes at most, as a hook of the theme. */
    private const MAX_MODULES = 50;

    /** @var array<int, string> the path of the block in a theme's configuration */
    private const BLOCK = ['global_settings', 'hooks', 'modules_to_unhook'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_unhooked_modules',
            Somcp::t('Set the modules a child theme takes off a hook'),
            'Sets the modules a child theme of Classic or Hummingbird takes off one hook when it is enabled. PrestaShop '
                . '9.1 and later. The list replaces the one of that hook. Nothing changes on the shop until '
                . 'somcp_use_theme, and leaving the theme does not put the modules back: show the merchant on_hook_now '
                . 'and have him confirm, above all for all_modules. A module the theme puts there itself is first taken '
                . 'out with somcp_update_theme_hooks. Read the entry with somcp_get_theme_config (modules_unhooked). '
                . 'For the shop now, use somcp_unhook_module.',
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
                            . 'somcp_get_theme_config answers modules_unhooked[].hook. A place of the storefront only.',
                    ],
                    'modules' => [
                        'type' => ['array', 'null'],
                        'description' => 'Technical names of the modules taken off, as somcp_list_modules answers name, '
                            . '50 at most. Kept when left out.',
                        'items' => ['type' => 'string'],
                    ],
                    'all_modules' => [
                        'type' => ['boolean', 'null'],
                        'description' => 'true takes every module off the hook, the merchant\'s own blocks included. '
                            . 'Left out: kept as the theme has it, false for a new entry.',
                    ],
                    'remove' => [
                        'type' => 'boolean',
                        'description' => 'true takes the entry out: the theme takes nothing off this hook any more. Not '
                            . 'with modules nor all_modules.',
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'hook', 'modules', 'all_modules', 'remove']);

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

        // No hook the theme creates: it is new on the shop, with nothing on it
        // but what the theme puts there.
        $hook = SomcpToolUpdateThemeHooks::hookOf($arguments, $list, [], $errors);
        $current = $hook !== null && is_array($list[$hook] ?? null) ? $list[$hook] : [];

        $remove = SomcpToolUpdateThemeHooks::flag($arguments, 'remove', $errors) === true;
        $all = SomcpToolUpdateThemeHooks::flag($arguments, 'all_modules', $errors);
        $hasModules = array_key_exists('modules', $arguments) && $arguments['modules'] !== null;
        $sets = $hasModules || $all !== null;
        if ($remove && $sets) {
            $errors[] = 'remove: give the modules or remove, not both';
        } elseif ($remove) {
            if ($hook !== null && $declared !== null && !array_key_exists($hook, $list)) {
                $errors[] = 'remove: the theme takes nothing off ' . $hook;
            }
        } elseif (!$sets) {
            $errors[] = 'modules: required - the list of modules, all_modules, or remove: true';
        } elseif (!self::isRead()) {
            $errors[] = 'theme: PrestaShop ' . _PS_VERSION_ . ' does not read the modules a theme takes off a hook, 9.1.0 and '
                . 'later do - use somcp_unhook_module on the shop once the theme is enabled';
        }

        // The entry to write: the modules given, or those of the file when
        // only all_modules changes, then ~ last.
        $held = array_values(array_filter($current, 'is_string'));
        $puts = $declared !== null && $hook !== null ? SomcpToolUpdateThemeHooks::entryOf($declared, $hook) : null;
        $before = count($errors);
        $entry = $hasModules
            ? self::modules($arguments['modules'], $held, array_column($puts['modules'] ?? [], 'module'), (string) $hook, $errors)
            : $held;
        if ($all ?? in_array(null, $current, true)) {
            $entry[] = null;
        }
        if ($sets && !$remove && $entry === [] && $hook !== null && count($errors) === $before) {
            $errors[] = 'modules: nothing would be taken off ' . $hook . ' - give modules, all_modules: true, or remove: true';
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
                'reason' => 'The theme already takes these modules off ' . $hook . '.',
            ]);
        }

        // The last entry goes with its block, as a file that never had one.
        $written = $remove && count($list) === 1
            ? SomcpToolGetThemeConfig::writeBlock($dir, $name, self::BLOCK, null)
            : SomcpToolGetThemeConfig::writeBlock($dir, $name, array_merge(self::BLOCK, [$hook]), $remove ? null : $entry);
        if (!$written) {
            return SomcpToolGetThemeConfig::failed($idEmployee);
        }
        // The theme and the hook only: the journal does not list the modules.
        SomcpLogger::log('theme_unhooked_modules_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $hook . ' '
            . ($remove ? 'removed' : 'set'), '', $idEmployee);

        $answer = ['updated' => true] + $base + [
            'previous' => $previous,
            'entry' => $remove ? null : self::read($hook, $entry),
            'on_hook_now' => $remove ? [] : self::onHookNow($hook, $entry, array_column($puts['modules'] ?? [], 'module'), $idShop),
            'applies' => SomcpToolGetThemeConfig::APPLIES,
        ];
        $warnings = array_filter([
            SomcpToolUpdateThemeCss::warning($theme),
            !$remove && in_array(null, $entry, true) && ($puts['keeps_other_modules'] ?? false)
                ? 'keeps_other_modules keeps nothing on ' . $hook . ': every module is taken off it first.' : null,
        ]);
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * Whether this PrestaShop applies the block when a theme is enabled. Asked
     * to the class that does it, not to the number of the version.
     *
     * @return bool
     */
    private static function isRead(): bool
    {
        $class = 'PrestaShop\PrestaShop\Core\Module\HookConfigurator';

        // Reflection rather than method_exists(), whose answer is settled on
        // any one version of PrestaShop: PHPStan reads one at a time and
        // reports the check the other versions need as useless.
        return class_exists($class) && (new ReflectionClass($class))->hasMethod('unhookModules');
    }

    /**
     * The modules given, each a plain technical name.
     *
     * One the file already holds is taken as it is, its files gone or the
     * theme putting it on the same hook: an entry of the read given back must
     * change nothing.
     *
     * @param mixed $given
     * @param array<int, string> $held the modules the file holds for this hook
     * @param array<int, string> $put the modules the theme puts on this hook
     * @param string $hook
     * @param array<int, string> $errors
     *
     * @return array<int, string|null>
     */
    private static function modules($given, array $held, array $put, string $hook, array &$errors): array
    {
        if (!is_array($given) || !array_is_list($given)) {
            $errors[] = 'modules: a list of technical names';

            return [];
        }
        if (count($given) > self::MAX_MODULES) {
            $errors[] = 'modules: ' . self::MAX_MODULES . ' at most';

            return [];
        }
        $entry = [];
        foreach ($given as $i => $value) {
            $path = 'modules[' . $i . ']';
            $name = is_string($value) ? trim($value) : '';
            if (in_array($name, $entry, true)) {
                $errors[] = $path . ': ' . $name . ' is already in the list';
                continue;
            }
            if (!in_array($name, $held, true)) {
                // Present in modules/, installed or not: the theme may go to a
                // shop that has it.
                if ($name === '' || !Validate::isModuleName($name) || !Module::getInstanceByName($name) instanceof Module) {
                    $errors[] = SomcpTool::notFound($path, 'module', is_scalar($value) ? (string) $value : '', 'somcp_list_modules', 'name');
                    continue;
                }
                // The core takes the modules off first, then hooks the theme's.
                if (in_array($name, $put, true)) {
                    $errors[] = $path . ': the theme puts ' . $name . ' on ' . $hook . ', and it would stay there - take it out '
                        . 'with somcp_update_theme_hooks';
                    continue;
                }
            }
            $entry[] = $name;
        }

        return $entry;
    }

    /**
     * The entry of one hook as somcp_get_theme_config answers it in
     * modules_unhooked, null when the theme takes nothing off the hook.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param string $hook
     *
     * @return array{hook: string, modules: array<int, string>, all_modules: bool}|null
     */
    private static function entryOf(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $hook): ?array
    {
        foreach (SomcpToolGetThemeConfig::config($theme)['blocks']['modules_unhooked'] as $entry) {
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
     * @param array<int, string|null> $entry
     *
     * @return array{hook: string, modules: array<int, string>, all_modules: bool}
     */
    private static function read(string $hook, array $entry): array
    {
        return [
            'hook' => $hook,
            'modules' => array_values(array_filter($entry, 'is_string')),
            'all_modules' => in_array(null, $entry, true),
        ];
    }

    /**
     * The modules of this shop on the hook today that enabling the theme would
     * take off it, in the order of the hook: what the merchant confirms. Those
     * the theme puts there itself come back, so they are not among them.
     *
     * @param string $hook
     * @param array<int, string|null> $entry the entry written
     * @param array<int, string> $put the modules the theme puts on this hook
     * @param int $idShop
     *
     * @return array<int, string>
     */
    private static function onHookNow(string $hook, array $entry, array $put, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT m.`name` FROM `' . _DB_PREFIX_ . 'hook_module` hm'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'module` m ON m.`id_module` = hm.`id_module`'
            . ' WHERE hm.`id_shop` = ' . (int) $idShop . ' AND h.`name` = \'' . pSQL($hook) . '\''
            . ' ORDER BY hm.`position` ASC'
        ) ?: [];
        $all = in_array(null, $entry, true);

        return array_values(array_filter(array_column($rows, 'name'), static function (string $name) use ($entry, $put, $all): bool {
            return ($all || in_array($name, $entry, true)) && !in_array($name, $put, true);
        }));
    }
}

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
 * somcp_update_theme_modules - sets the modules a child theme of Classic or
 * Hummingbird enables, disables and resets when it is enabled, and those it
 * disables when the shop leaves it: four lists of its config/theme.yml.
 *
 * The back office has no screen for what a theme declares: an integrator
 * edits theme.yml by hand. Nothing changes on the shop until the theme is
 * enabled; the modules of the shop now are changed with
 * somcp_set_module_active and somcp_install_module.
 *
 * A reset uninstalls a module and installs it again: its settings and what
 * it stored are lost, which the answer says before the theme is enabled.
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

class SomcpToolUpdateThemeModules
{
    /** The modules one list takes at most. */
    private const MAX_MODULES = 50;

    /**
     * @var array<string, array<int, string>> the four lists, under the names somcp_get_theme_config answers
     *                                        them, each with its path in a theme's configuration
     */
    private const LISTS = [
        'modules_to_enable' => ['global_settings', 'modules', 'to_enable'],
        'modules_to_disable' => ['global_settings', 'modules', 'to_disable'],
        'modules_to_reset' => ['global_settings', 'modules', 'to_reset'],
        'modules_disabled_on_leave' => ['dependencies', 'modules'],
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $list = static function (string $what): array {
            return [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => $what . ' The whole list in its order, names as somcp_list_modules answers name; '
                    . 'empty removes it, left out keeps it.',
            ];
        };

        return new SomcpTool(
            'somcp_update_theme_modules',
            Somcp::t('Set the modules a child theme enables'),
            'Sets the modules a child theme of Classic or Hummingbird enables, disables and resets when it is '
                . 'enabled, and those it disables when the shop leaves it. A reset uninstalls a module and installs it '
                . 'again, losing its settings and what it stored: only when the merchant asks for it in so many words. '
                . 'Read the lists first with somcp_get_theme_config, and show on_this_shop to the merchant before '
                . 'somcp_use_theme. Nothing changes on the shop now: its modules are changed with '
                . 'somcp_set_module_active.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_config returns.',
                    ],
                    'modules_to_enable' => $list('Installed when they are not, then enabled.'),
                    'modules_to_disable' => $list('Disabled. Not a module the theme enables or hooks.'),
                    'modules_to_reset' => $list('Uninstalled and installed again: their settings are lost.'),
                    'modules_disabled_on_leave' => $list('Disabled when the shop leaves the theme.'),
                ],
                'required' => ['theme'],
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
        $errors = SomcpTool::unknownFields($arguments, array_merge(['theme'], array_keys(self::LISTS)));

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
        $blocks = $declared !== null ? SomcpToolGetThemeConfig::config($declared)['blocks'] : [];

        // The four lists as they will be: those given, the others as read.
        $lists = [];
        $before = [];
        $given = [];
        foreach (array_keys(self::LISTS) as $field) {
            $before[$field] = $blocks[$field] ?? [];
            $lists[$field] = $before[$field];
            if (array_key_exists($field, $arguments) && $arguments[$field] !== null) {
                $given[] = $field;
                $lists[$field] = self::names($field, $arguments[$field], $before[$field], $errors);
            }
        }
        if ($given === []) {
            $errors[] = 'modules_to_enable: required - give at least one of the four lists';
        }
        // A module the theme also enables or hooks ends enabled: disabling
        // it there would have no effect, and say the opposite of what happens.
        $ends = array_merge($lists['modules_to_enable'], self::hooked($blocks['hooks'] ?? []));
        foreach ($lists['modules_to_disable'] as $i => $name) {
            if (in_array($name, $ends, true) && array_intersect(['modules_to_disable', 'modules_to_enable'], $given) !== []) {
                $errors[] = 'modules_to_disable[' . $i . ']: ' . $name . ' is enabled or hooked by the theme too, it would end enabled';
            }
        }

        if ($errors !== [] || $theme === null || $declared === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $changes = [];
        $previous = [];
        foreach ($given as $field) {
            $previous[$field] = $before[$field];
            if ($lists[$field] !== $before[$field]) {
                $changes[] = ['field' => $field, 'old' => $before[$field], 'new' => $lists[$field]];
            }
        }
        $base = ['theme' => SomcpToolUpdateThemeCss::card($theme)];
        if ($changes === []) {
            return SomcpTool::json(['changed' => false] + $base + $lists + [
                'reason' => 'The theme already holds these lists.',
            ]);
        }

        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        // One write for every list: they all change or none does. An empty
        // list removes the key.
        $written = array_map(static function (array $change): array {
            return [self::LISTS[$change['field']], $change['new'] === [] ? null : $change['new']];
        }, $changes);
        if (!SomcpToolGetThemeConfig::writeBlocks($dir, $name, $written)) {
            return SomcpToolGetThemeConfig::failed($idEmployee);
        }
        // The theme and the names of the lists, never the modules.
        SomcpLogger::log('theme_modules_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' '
            . implode(', ', array_column($changes, 'field')), '', $idEmployee);

        $onShop = self::onThisShop($lists, $ends, $idShop);
        $answer = ['changed' => true] + $base + ['changes' => $changes] + $lists + [
            'previous' => $previous,
            'on_this_shop' => $onShop,
            'applies' => SomcpToolGetThemeConfig::APPLIES,
        ];
        $warnings = array_filter([SomcpToolUpdateThemeCss::warning($theme)]);
        if ($onShop['resets'] !== []) {
            $warnings[] = implode(', ', $onShop['resets']) . ' will be reset: their settings and what they stored are lost.';
        }
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * One list given, checked, as module names in their order; the mistakes
     * go to $errors, each naming its place in the list.
     *
     * @param string $field a key of LISTS
     * @param mixed $given
     * @param array<int, string> $current the list the theme holds now
     * @param array<int, string> $errors
     *
     * @return array<int, string>
     */
    private static function names(string $field, $given, array $current, array &$errors): array
    {
        if (!is_array($given) || !array_is_list($given)) {
            $errors[] = $field . ': a list of module names, as somcp_list_modules answers name';

            return [];
        }
        if (count($given) > self::MAX_MODULES) {
            $errors[] = $field . ': ' . self::MAX_MODULES . ' at most';

            return [];
        }
        $names = [];
        foreach ($given as $i => $name) {
            $path = $field . '[' . $i . ']';
            $name = is_string($name) ? trim($name) : $name;
            // Present in modules/, installed or not: enabling the theme
            // installs what it enables. A name the child's list already
            // holds is taken even when its folder is gone, so a list read
            // can be given back.
            $instance = is_string($name) && $name !== '' && Validate::isModuleName($name) ? Module::getInstanceByName($name) : false;
            if (!is_string($name) || (!$instance instanceof Module && !in_array($name, $current, true))) {
                $errors[] = SomcpTool::notFound($path, 'module', is_scalar($name) ? (string) $name : '', 'somcp_list_modules', 'name');
                continue;
            }
            if (in_array($name, $names, true)) {
                $errors[] = $path . ': ' . $name . ' is already in the list';
                continue;
            }
            if ($name === 'somcp' && $field !== 'modules_to_enable') {
                $errors[] = $path . ': every connected assistant would lose its access';
                continue;
            }
            if ($instance instanceof PaymentModule) {
                $errors[] = $path . ': a theme does not decide how the shop is paid - ' . $name . ' is managed on Modules > Module Manager';
                continue;
            }
            $names[] = $name;
        }

        return $names;
    }

    /**
     * The modules the theme hooks, which enabling it installs and enables
     * with those of modules_to_enable (Theme::getModulesToEnable()). Public:
     * the list of the templates finds there the modules a theme shows.
     *
     * @param array<int, array{hook: string, modules: array<int, array{module: string}>}> $hooks as config() answers them
     *
     * @return array<int, string>
     */
    public static function hooked(array $hooks): array
    {
        $names = [];
        foreach ($hooks as $hook) {
            foreach ($hook['modules'] as $module) {
                $names[$module['module']] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }

    /**
     * What enabling the theme would do to the modules of this shop now, in
     * the order ThemeManager::enable() goes through the lists.
     *
     * @param array<string, array<int, string>> $lists the four lists of the theme
     * @param array<int, string> $ends the modules the theme enables or hooks
     * @param int $idShop
     *
     * @return array{installs: array<int, string>, enables: array<int, string>, disables: array<int, string>, resets: array<int, string>}
     */
    private static function onThisShop(array $lists, array $ends, int $idShop): array
    {
        // Each module named, with whether it is installed and enabled here.
        $state = static function (string $name) use ($idShop): array {
            $row = Db::getInstance()->getRow(
                'SELECT m.`id_module`, ms.`id_shop` FROM `' . _DB_PREFIX_ . 'module` m'
                . ' LEFT JOIN `' . _DB_PREFIX_ . 'module_shop` ms ON ms.`id_module` = m.`id_module` AND ms.`id_shop` = ' . $idShop
                . ' WHERE m.`name` = \'' . pSQL($name) . '\''
            );

            return [is_array($row), is_array($row) && $row['id_shop'] !== null];
        };
        $onShop = ['installs' => [], 'enables' => [], 'disables' => [], 'resets' => []];
        foreach (array_values(array_unique($ends)) as $name) {
            [$installed, $enabled] = $state($name);
            if (!$installed) {
                $onShop['installs'][] = $name;
            } elseif (!$enabled) {
                $onShop['enables'][] = $name;
            }
        }
        foreach ($lists['modules_to_disable'] as $name) {
            // Disabled first, then enabled again when the theme enables it.
            if ($state($name)[1] && !in_array($name, $ends, true)) {
                $onShop['disables'][] = $name;
            }
        }
        foreach ($lists['modules_to_reset'] as $name) {
            if ($state($name)[0]) {
                $onShop['resets'][] = $name;
            }
        }

        return $onShop;
    }
}

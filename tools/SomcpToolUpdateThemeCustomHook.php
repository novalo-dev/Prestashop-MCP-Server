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
 * somcp_update_theme_custom_hook - adds, changes or takes out one hook a
 * child theme of Classic or Hummingbird creates when it is enabled: one entry
 * of global_settings.hooks.custom_hooks of its config/theme.yml.
 *
 * It gives the theme a place of its own, where its templates draw the modules
 * put there. The back office has no screen for it: an integrator edits
 * theme.yml by hand. The core creates the hook when the theme is enabled and
 * never removes it: a hook the shop already has is left as it is.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of a child theme, the reading and the writing of its configuration,
// the modules it puts on a hook and the answers of a write of a theme are
// theirs.
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeHooks.php';

class SomcpToolUpdateThemeCustomHook
{
    /** @var array<int, string> the path of the block in a theme's configuration */
    private const BLOCK = ['global_settings', 'hooks', 'custom_hooks'];

    /** The length of the columns name and title of the table hook. */
    private const NAME_MAX = 191;
    private const TITLE_MAX = 255;

    /** Long enough to say what a place is for. */
    private const DESCRIPTION_MAX = 1000;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_custom_hook',
            Somcp::t('Set a hook a child theme creates'),
            'Adds, changes or takes out a hook a child theme of Classic or Hummingbird creates when it is enabled: a '
                . 'place of its own, where the parent has none. The hook exists once the theme is enabled with '
                . 'somcp_use_theme, and nothing shows there until a template of the child draws it (in_template). Put '
                . 'modules on it with somcp_update_theme_hooks. Taking it out of the theme does not remove it from a '
                . 'shop that already has it. To put a module on a hook of the shop now, use somcp_hook_module.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_config returns.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'The hook, as somcp_get_theme_config answers custom_hooks[].name, or a new '
                            . 'name: letters, digits, - and _ only, starting with display, 191 at most.',
                    ],
                    'title' => [
                        'type' => ['string', 'null'],
                        'description' => 'What Design > Positions shows: one line of plain text, 255 characters at '
                            . 'most. Required for a new hook, kept when left out.',
                    ],
                    'description' => [
                        'type' => ['string', 'null'],
                        'description' => 'What the place is for: plain text, 1000 characters at most. Empty for a '
                            . 'new hook and kept otherwise when left out.',
                    ],
                    'remove' => [
                        'type' => 'boolean',
                        'description' => 'true takes the hook out of the theme. Not with title nor description.',
                    ],
                ],
                'required' => ['theme', 'name'],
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

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'name', 'title', 'description', 'remove']);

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
        $list = is_array($list) ? array_values($list) : [];

        $hook = self::nameOf($arguments, $errors);
        // Where the file holds the hook, null when the theme does not create it.
        $place = null;
        foreach ($list as $i => $entry) {
            if ($hook !== null && is_array($entry) && ($entry['name'] ?? null) === $hook) {
                $place = $i;
                break;
            }
        }
        $current = $place !== null ? $list[$place] : null;

        $remove = false;
        if (array_key_exists('remove', $arguments) && $arguments['remove'] !== null) {
            if (!is_bool($arguments['remove'])) {
                $errors[] = 'remove: true or false';
            } else {
                $remove = $arguments['remove'];
            }
        }
        // null is a value left out: the read answers it for a hook without a
        // title or a description, and it is given back as read.
        $given = array_filter(
            array_intersect_key($arguments, ['title' => true, 'description' => true]),
            static function ($value): bool {
                return $value !== null;
            }
        );
        if ($remove) {
            if ($given !== []) {
                $errors[] = 'remove: give the hook or remove, not both';
            }
            if ($hook !== null && $declared !== null && $current === null) {
                $errors[] = 'remove: the theme does not create ' . $hook;
            }
        } else {
            self::check($given, $errors);
            if (!isset($given['title'])) {
                if ($hook !== null && $declared !== null && ($current['title'] ?? '') === '') {
                    $errors[] = 'title: required - the theme has none for ' . $hook . ', and Design > Positions shows it';
                } elseif ($given === []) {
                    $errors[] = 'title: required - give title, description or remove';
                }
            }
        }

        if ($errors !== [] || $theme === null || $declared === null || $hook === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        $previous = $current !== null ? self::read($hook, $current) : null;
        $base = [
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'name' => $hook,
        ];
        // Only what is given is compared: an entry of the read given back as
        // it was writes nothing, a description the file lacks included.
        $same = !$remove && $previous !== null;
        foreach ($given as $field => $text) {
            $same = $same && $previous[$field] === $text;
        }
        if ($same) {
            return SomcpTool::json(['changed' => false] + $base + [
                'entry' => $previous,
                'reason' => 'The theme already creates this hook with these texts.',
            ]);
        }

        $entry = null;
        if ($remove) {
            unset($list[(int) $place]);
        } else {
            // The three keys always: the core reads them without a check, and
            // one missing raises a warning in the middle of the enabling.
            $entry = array_merge(['name' => $hook, 'title' => '', 'description' => ''], array_filter($current ?? [], static function ($value): bool {
                return $value !== null;
            }), $given);
            $list[$place ?? count($list)] = $entry;
        }
        // A list without a gap, or the file would hold a map.
        $list = array_values($list);
        if (!SomcpToolGetThemeConfig::writeBlock($dir, $name, self::BLOCK, $list !== [] ? $list : null)) {
            return SomcpToolGetThemeConfig::failed($idEmployee);
        }
        SomcpLogger::log('theme_custom_hook_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $hook . ' '
            . ($remove ? 'removed' : 'set'), '', $idEmployee);

        $modules = SomcpToolUpdateThemeHooks::entryOf($declared, $hook);
        $answer = ['changed' => true] + $base + [
            'previous' => $previous,
            'entry' => $entry !== null ? self::read($hook, $entry) : null,
            'exists_on_shop' => self::onShop($hook),
            'modules' => $modules,
            'in_template' => '{hook h=\'' . $hook . '\'}',
            'applies' => SomcpToolGetThemeConfig::APPLIES,
        ];
        $warnings = array_filter([
            $remove && $modules !== null ? $hook . ' still has modules in the theme: take it out with '
                . 'somcp_update_theme_hooks, or the core creates it without a title.' : null,
            SomcpToolUpdateThemeCss::warning($theme),
        ]);
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * The name given, or null with the reason in $errors: a place of the
     * storefront, as somcp_update_theme_hooks takes.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    private static function nameOf(array $arguments, array &$errors): ?string
    {
        $name = $arguments['name'] ?? null;
        if ($name === null) {
            $errors[] = 'name: required - the hook, as somcp_get_theme_config answers custom_hooks[].name, or a new name';

            return null;
        }
        if (!is_string($name) || $name === '' || strlen($name) > self::NAME_MAX || !Validate::isHookName($name) || !Hook::isDisplayHookName($name)) {
            $errors[] = 'name: letters, digits, - and _ only, starting with display, ' . self::NAME_MAX . ' characters at most';

            return null;
        }

        return $name;
    }

    /**
     * The rules of the two texts. Both are read by the merchant on Design >
     * Positions, where a tag would be shown as it is typed.
     *
     * @param array<string, mixed> $given
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function check(array $given, array &$errors): void
    {
        if (isset($given['title'])) {
            $title = $given['title'];
            if (!is_string($title) || trim($title) === '' || Tools::strlen($title) > self::TITLE_MAX || preg_match('/[<>\x00-\x1F\x7F]/', $title)) {
                $errors[] = 'title: plain text on one line, ' . self::TITLE_MAX . ' characters at most, without < nor >';
            }
        }
        if (isset($given['description'])) {
            $description = $given['description'];
            if (!is_string($description) || Tools::strlen($description) > self::DESCRIPTION_MAX || preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $description)) {
                $errors[] = 'description: plain text, ' . self::DESCRIPTION_MAX . ' characters at most, without < nor >';
            }
        }
    }

    /**
     * An entry of the file in the shape somcp_get_theme_config answers one in
     * custom_hooks.
     *
     * @param string $hook
     * @param array<int|string, mixed> $entry
     *
     * @return array{name: string, title: mixed, description: mixed}
     */
    private static function read(string $hook, array $entry): array
    {
        return ['name' => $hook, 'title' => $entry['title'] ?? null, 'description' => $entry['description'] ?? null];
    }

    /**
     * Whether the shop already has the hook: the core then keeps the title
     * and the description it has (HookRepository::createHook()). Asked to the
     * table, as the core does, not to the names PrestaShop keeps in cache.
     *
     * @param string $hook
     *
     * @return bool
     */
    private static function onShop(string $hook): bool
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `id_hook` FROM `' . _DB_PREFIX_ . 'hook` WHERE `name` = \'' . pSQL($hook) . '\''
        ) > 0;
    }
}

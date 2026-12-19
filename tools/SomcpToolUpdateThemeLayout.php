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
 * somcp_update_theme_layout - adds, renames or takes out one layout a child
 * theme of Classic or Hummingbird offers its pages: one entry of
 * meta.available_layouts of its config/theme.yml.
 *
 * Design > Theme & Logo > Choose layouts only offers what that list holds, and
 * the back office has no screen for it: an integrator edits theme.yml by hand.
 *
 * A page given a layout whose template is not there answers an error 500,
 * empty. So the template comes first, and neither the entry nor the template
 * goes while something still needs it: uses() says what does, for this tool
 * and for the two that write and take out the templates.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of a child theme, its layouts, its templates, the reading and the
// writing of its configuration are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';

class SomcpToolUpdateThemeLayout
{
    /** @var array<int, string> the path of the list in a theme's configuration */
    private const BLOCK = ['meta', 'available_layouts'];

    /** The layout of the error and maintenance pages, which no page is given. */
    private const ERROR_LAYOUT = 'layout-error';

    /** The two texts are shown on one line of Choose layouts. */
    private const TEXT_MAX = 255;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_layout',
            Somcp::t('Set a layout a child theme offers'),
            'Adds, renames or takes out a layout a child theme of Classic or Hummingbird offers its pages, such as a '
                . 'page without the menu. Write its template first with somcp_update_theme_template, '
                . 'layouts/<layout>.tpl: one that extends layouts/layout-full-width.tpl and changes a block follows '
                . 'the parent. Then give it to a page with somcp_update_theme_setting. The parent\'s layouts stay '
                . 'as they are, and one a page has is not taken out. Its template stays in the child. '
                . 'Replayable. Not for the layout of a page (somcp_update_theme_setting) nor how a layout is drawn '
                . '(somcp_update_theme_template).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_config returns.',
                    ],
                    'layout' => [
                        'type' => 'string',
                        'description' => 'The name of its template in layouts/, without .tpl: layout-landing for '
                            . 'layouts/layout-landing.tpl. One the child already offers is in '
                            . 'available_layouts[].layout of somcp_get_theme.',
                    ],
                    'name' => [
                        'type' => ['string', 'null'],
                        'description' => 'What Choose layouts shows: one line of plain text, 255 characters at most. '
                            . 'Required for a new layout, kept when left out.',
                    ],
                    'description' => [
                        'type' => ['string', 'null'],
                        'description' => 'Shown after the name: one line of plain text, 255 characters at most. '
                            . 'Empty for a new layout and kept otherwise when left out.',
                    ],
                    'remove' => [
                        'type' => 'boolean',
                        'description' => 'true takes the layout out of the list. Not with name nor description.',
                    ],
                ],
                'required' => ['theme', 'layout'],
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'layout', 'name', 'description', 'remove']);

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

        $layout = self::nameOf($arguments, $errors);
        // Asked of the parent first: nothing else is said of one that is its.
        $ofParent = $layout !== null && $declared !== null && array_key_exists($layout, self::ofParent($declared));
        if ($ofParent) {
            $errors[] = 'layout: ' . $layout . ' is one of the parent\'s and stays as it is - change how it is drawn '
                . 'with somcp_update_theme_template';
        }
        // Null when the theme does not offer it.
        $current = null;
        if ($layout !== null && $declared !== null) {
            $listed = self::listed($declared);
            $current = array_key_exists($layout, $listed) ? (array) $listed[$layout] : null;
        }
        // The theme whose own layout is asked for, null for one of its parent.
        $own = $ofParent ? null : $declared;

        $remove = false;
        if (array_key_exists('remove', $arguments) && $arguments['remove'] !== null) {
            if (!is_bool($arguments['remove'])) {
                $errors[] = 'remove: true or false';
            } else {
                $remove = $arguments['remove'];
            }
        }
        // null is a value left out, as in the other tools of a child theme.
        $given = array_filter(
            array_intersect_key($arguments, ['name' => true, 'description' => true]),
            static function ($value): bool {
                return $value !== null;
            }
        );
        if ($remove) {
            if ($given !== []) {
                $errors[] = 'remove: give the layout or remove, not both';
            }
            if ($layout !== null && $own !== null && $current === null) {
                $errors[] = 'remove: the theme does not offer ' . $layout;
            } elseif ($layout !== null && $own !== null) {
                $pages = self::uses($own, $layout)['pages'];
                if ($pages !== []) {
                    $errors[] = 'layout: still used by ' . implode(', ', $pages)
                        . ' - give them another with somcp_update_theme_setting first';
                }
            }
        } else {
            self::check($given, $errors);
            if ($layout !== null && $own !== null && $current === null) {
                // Looked for in the list of the templates on the disk, never
                // by a path made of the name given.
                $template = SomcpToolListThemeTemplates::entry($own, 'layouts/' . $layout . '.tpl');
                if (($template['state'] ?? null) === null) {
                    $errors[] = 'layout: no template layouts/' . $layout . '.tpl in the theme nor its parent - write it '
                        . 'first with somcp_update_theme_template';
                }
            }
            if (!isset($given['name'])) {
                if ($layout !== null && $own !== null && $current === null) {
                    $errors[] = 'name: required for a new layout - Choose layouts shows it';
                } elseif ($given === []) {
                    $errors[] = 'name: required - give name, description or remove';
                }
            }
        }

        if ($errors !== [] || $theme === null || $declared === null || $layout === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $name = (string) $theme->getName();
        $previous = $current !== null ? SomcpToolGetTheme::layout($layout, $current) : null;
        $base = [
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'layout' => $layout,
        ];
        // Only what is given is compared, so the same call again writes nothing.
        $same = !$remove && $previous !== null;
        foreach ($given as $field => $text) {
            $same = $same && $previous[$field] === $text;
        }
        if ($same) {
            return SomcpTool::json(['changed' => false] + $base + [
                'entry' => $previous,
                'available_layouts' => SomcpToolGetTheme::layouts($declared),
                'reason' => 'The theme already offers this layout with these texts.',
            ]);
        }

        // Both keys always, as the themes of PrestaShop: Choose layouts shows
        // the two.
        $entry = $remove ? null : array_merge(['name' => '', 'description' => ''], array_filter($current ?? [], static function ($value): bool {
            return $value !== null;
        }), $given);
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        if (!SomcpToolGetThemeConfig::writeBlock($dir, $name, array_merge(self::BLOCK, [$layout]), $entry)) {
            return SomcpToolGetThemeConfig::failed($idEmployee);
        }
        SomcpLogger::log('theme_layout_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $layout . ' '
            . ($remove ? 'removed' : 'set'), '', $idEmployee);

        $answer = ['changed' => true] + $base + [
            'previous' => $previous,
            'entry' => $entry !== null ? SomcpToolGetTheme::layout($layout, $entry) : null,
            // Read again: what the theme offers now, not what was meant.
            'available_layouts' => self::offered($theme),
        ];
        if (!$remove) {
            $answer['next'] = 'Give it to a page with somcp_update_theme_setting, once the theme is the one of the shop.';
        }
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * Whether a child theme offers a layout, and what has it. Public:
     * somcp_delete_theme_template keeps the template of one that is needed,
     * and somcp_update_theme_template says what a new one still lacks.
     *
     * Each shop has its own choice of layouts, in the copy the core keeps of
     * the configuration, and theme.yml has the one a shop without a copy
     * starts from: a page is named with the shop, or the file, it is read in,
     * the shop of the call apart.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child
     * @param string $layout
     *
     * @return array{offered: bool, pages: array<int, string>}
     */
    public static function uses(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $layout): array
    {
        $declared = SomcpToolGetThemeConfig::declared($theme);
        $pages = [];
        $confDir = rtrim((string) _PS_CONFIG_DIR_, '/') . '/themes/' . basename((string) $theme->getName()) . '/';
        foreach (is_dir($confDir) ? (scandir($confDir) ?: []) : [] as $file) {
            if (preg_match('/^shop(\d+)\.json$/D', $file, $match) !== 1) {
                continue;
            }
            $data = json_decode((string) file_get_contents($confDir . $file), true);
            foreach (self::pagesWith(is_array($data) ? ($data['theme_settings'] ?? null) : null, $layout) as $page) {
                $pages[$page][] = (int) $match[1] === Somcp::currentShopId() ? $page : $page . ' (shop ' . (int) $match[1] . ')';
            }
        }
        foreach (self::pagesWith($declared !== null ? $declared->get('theme_settings') : null, $layout) as $page) {
            $pages[$page] = $pages[$page] ?? [$page . ' (theme.yml)'];
        }

        return [
            'offered' => $declared !== null && array_key_exists($layout, self::listed($declared)),
            'pages' => array_merge([], ...array_values($pages)),
        ];
    }

    /**
     * The layout a template draws, layout-landing for
     * layouts/layout-landing.tpl, or null for any other template.
     *
     * @param string $template its path under templates/
     *
     * @return string|null
     */
    public static function drawnBy(string $template): ?string
    {
        return preg_match('#^layouts/([^/]+)\.tpl$#D', $template, $match) === 1 ? $match[1] : null;
    }

    /**
     * The pages theme_settings gives a layout to, default_layout for the one
     * every other page has.
     *
     * @param mixed $settings
     * @param string $layout
     *
     * @return array<int, string>
     */
    private static function pagesWith($settings, string $layout): array
    {
        $settings = is_array($settings) ? $settings : [];
        $pages = ($settings['default_layout'] ?? null) === $layout ? ['default_layout'] : [];
        foreach (is_array($settings['layouts'] ?? null) ? $settings['layouts'] : [] as $page => $has) {
            if ($has === $layout) {
                $pages[] = (string) $page;
            }
        }

        return $pages;
    }

    /**
     * The layouts a child offers now, read in its file.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme the child
     *
     * @return array<int, array{layout: string, name: string, description: string}>|null null when it cannot be read
     */
    private static function offered(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): ?array
    {
        $declared = SomcpToolGetThemeConfig::declared($theme);

        return $declared !== null ? SomcpToolGetTheme::layouts($declared) : null;
    }

    /**
     * The layouts a theme offers, as its configuration holds them.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<int|string, mixed>
     */
    private static function listed(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $listed = $theme->get(implode('.', self::BLOCK), []);

        return is_array($listed) ? $listed : [];
    }

    /**
     * The layouts the parent of a child offers, read in its own file: a child
     * starts from a copy of that list, where nothing tells them apart.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme the child
     *
     * @return array<int|string, mixed>
     */
    private static function ofParent(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $config = SomcpToolCreateChildTheme::readConfig(
            SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', ''))) . 'config/theme.yml'
        );
        $listed = $config['meta']['available_layouts'] ?? [];

        return is_array($listed) ? $listed : [];
    }

    /**
     * The layout given, or null with the reason in $errors: the name of a
     * template somcp_update_theme_template can write.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    private static function nameOf(array $arguments, array &$errors): ?string
    {
        $layout = $arguments['layout'] ?? null;
        if ($layout === null || $layout === '') {
            $errors[] = 'layout: required - the name of its template in layouts/, without .tpl';

            return null;
        }
        if (!is_string($layout) || preg_match(SomcpToolListThemeTemplates::NAME_PATTERN, $layout . '.tpl') !== 1) {
            $errors[] = 'layout: letters, digits, - and _ only, 128 at most - the name of its template in layouts/, without .tpl';

            return null;
        }
        if ($layout === self::ERROR_LAYOUT) {
            $errors[] = 'layout: ' . self::ERROR_LAYOUT . ' is for the error pages, no page can take it';

            return null;
        }

        return $layout;
    }

    /**
     * The rules of the two texts. Both are read by the merchant in Choose
     * layouts, where a tag would be shown as it is typed.
     *
     * @param array<string, mixed> $given
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function check(array $given, array &$errors): void
    {
        foreach ($given as $field => $text) {
            if (!is_string($text) || ($field === 'name' && trim($text) === '') || Tools::strlen($text) > self::TEXT_MAX
                || preg_match('/[<>\x00-\x1F\x7F]/', $text) === 1) {
                $errors[] = $field . ': plain text on one line, ' . self::TEXT_MAX . ' characters at most, without < nor >';
            }
        }
    }
}

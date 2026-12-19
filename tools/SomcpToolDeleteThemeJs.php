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
 * somcp_delete_theme_js - takes a script out of a child theme of Classic or
 * Hummingbird: what an integrator does by hand in the child's folder, as the
 * back office has no screen for it.
 *
 * The declarations go first, since a declared file that is missing is looked
 * for in the parent and at the root of the shop: removing them is what stops
 * it loading. The file is then kept as its previous version, so
 * somcp_update_theme_js puts it back with the text and pages this answers. The
 * file is the entry of the list somcp_get_theme_js reads, never a path built
 * from the value given.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the list of its scripts and the writing of their
// declarations are those of the tools that read and write them.
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolGetThemeJs.php';
require_once __DIR__ . '/SomcpToolUpdateThemeJs.php';

class SomcpToolDeleteThemeJs
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_theme_js',
            Somcp::t('Delete a script of a child theme'),
            'Takes one script out of a child theme of Classic or Hummingbird: its pages stop loading it and its text '
                . 'is kept. Read it first with somcp_get_theme_js, name the script and its pages, and have the '
                . 'merchant confirm. To put it back: somcp_update_theme_js with the script, js and pages this '
                . 'answers. Not replayable: a second call answers it unknown. Not for a stylesheet '
                . '(somcp_delete_theme_css), a script of a module, nor loading one on fewer pages (pages of '
                . 'somcp_update_theme_js).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_js returns.',
                    ],
                    'script' => [
                        'type' => 'string',
                        'description' => 'The name of the script to take out, as somcp_get_theme_js answers '
                            . 'scripts[].file, never a path.',
                    ],
                ],
                'required' => ['theme', 'script'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // A file of the theme removed, as somcp_delete_theme_css: the
            // delete right.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminThemes')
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
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was deleted.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['theme', 'script']);
        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            // Required, unlike the read: a removal never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }

        // The folder is the bare name the repository gave, never a path.
        $dir = $theme !== null ? SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) : '';
        $wanted = $arguments['script'] ?? null;
        $entry = null;
        if ($wanted === null) {
            $errors[] = 'script: required - find it with somcp_get_theme_js (scripts[].file)';
        } else {
            $named = is_string($wanted) && SomcpToolGetThemeJs::ownName($wanted);
            if ($named && $theme !== null) {
                $entry = SomcpToolUpdateThemeJs::entryOf(SomcpToolGetThemeJs::scripts($dir)['scripts'], $wanted);
            }
            // A name no list could hold, a path included, is refused whether
            // or not the theme was found, as the read refuses it.
            if (!$named || ($theme !== null && $entry === null)) {
                $errors[] = SomcpTool::notFound('script', 'script', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_get_theme_js', 'scripts[].file');
            }
            $link = $entry !== null ? SomcpToolUpdateThemeJs::linkOn($dir, $entry['file']) : null;
            if ($link !== null) {
                $errors[] = 'script: ' . $link . ' is a symbolic link in the child theme, which the module never follows';
            }
        }
        if ($errors !== [] || $theme === null || $entry === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        $file = $entry['file'];
        $name = (string) $theme->getName();
        // Answered as it was, so it can be put back with these values.
        $js = SomcpToolGetThemeJs::text($dir, $file);
        if (!self::takeOut($dir, $name, $file)) {
            return SomcpToolUpdateThemeJs::failed($idEmployee, 'theme_js_delete_failed');
        }
        // The templates keep the list of a page's scripts until they are
        // compiled again.
        Tools::clearSmartyCache();

        SomcpLogger::log('theme_js_deleted', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $file, '', $idEmployee);

        $answer = [
            'deleted' => true,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'script' => $file,
            // A text left in another encoding would break the JSON answered.
            'js' => mb_check_encoding($js, 'UTF-8') ? $js : null,
            'pages' => $entry['pages'],
            'previous_kept' => $entry['bytes'] !== null || $entry['previous_kept'],
        ];
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * Removes the declarations of a script, then keeps its file as the
     * previous version, over an older one: both done, or the declarations
     * back as they were written. One declared but missing has its
     * declarations alone.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $name the theme's name
     * @param string $file a name of SomcpToolGetThemeJs::scripts()
     *
     * @return bool
     */
    private static function takeOut(string $dir, string $name, string $file): bool
    {
        // As written, by hand perhaps: put back from the pages alone they
        // would come back in the words of the module.
        $before = SomcpToolCreateChildTheme::readConfig($dir . 'config/theme.yml')['assets']['js'] ?? null;
        if (!SomcpToolUpdateThemeJs::writeDeclarations($dir, $name, $file, [], '')) {
            return false;
        }
        $jsDir = $dir . SomcpToolGetThemeJs::JS_DIR;
        $path = $jsDir . basename($file);
        if (is_file($path) && !@rename($path, $jsDir . basename(SomcpToolGetThemeJs::previousOf($file)))) {
            SomcpToolGetThemeConfig::writeBlock($dir, $name, ['assets', 'js'], $before);

            return false;
        }

        return true;
    }
}

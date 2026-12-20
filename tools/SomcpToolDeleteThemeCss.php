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
 * somcp_delete_theme_css - removes one stylesheet of a child theme of
 * Classic or Hummingbird, other than custom.css: what an integrator does by
 * hand in the child's folder, as the back office has no screen for it.
 *
 * The declarations go first, since a declared file that is missing is looked
 * for in the parent and at the root of the shop: removing them is what stops
 * it loading. The file is then kept as its previous version, so
 * somcp_update_theme_css puts it back with the text and pages this answers.
 * The file is the entry of the list somcp_get_theme_css reads, never a path
 * built from the value given.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the list of its stylesheets and the writing of their
// declarations are those of the tools that read and write them.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';

class SomcpToolDeleteThemeCss
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_theme_css',
            Somcp::t('Delete a stylesheet of a child theme'),
            'Removes one stylesheet of a child theme of Classic or Hummingbird: its declarations in theme.yml and '
                . 'in the configuration the storefront reads, so it stops loading on its pages, then the file, kept '
                . 'as its previous version. Never custom.css (write an empty css with somcp_update_theme_css). Read '
                . 'the stylesheets with somcp_get_theme_css, and have the merchant confirm the file and its pages '
                . 'first. To put it back: somcp_update_theme_css with the stylesheet, css and pages this answers. Not '
                . 'replayable: a second call answers it unknown.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_css returns.',
                    ],
                    'stylesheet' => [
                        'type' => 'string',
                        'description' => 'The name of the stylesheet to remove, as somcp_get_theme_css answers '
                            . 'stylesheets[].file, never a path. Only a declared stylesheet: not custom.css.',
                    ],
                ],
                'required' => ['theme', 'stylesheet'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // A file of the theme removed, as Delete this theme? of Theme &
            // Logo removes the whole folder: the delete right.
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

        $errors = SomcpTool::unknownFields($arguments, ['theme', 'stylesheet']);

        $theme = null;
        if (!array_key_exists('theme', $arguments) || $arguments['theme'] === null) {
            // Required, unlike the read: a removal never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            // By name, or as the theme object a read answers.
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }

        $wanted = $arguments['stylesheet'] ?? null;
        $file = null;
        $pages = [];
        $dir = null;
        if ($wanted === null) {
            $errors[] = 'stylesheet: required - find it with somcp_get_theme_css (stylesheets[].file)';
        } elseif ($wanted === SomcpToolGetThemeCss::CUSTOM) {
            $errors[] = 'stylesheet: custom.css is loaded on every page and cannot be removed - write an empty css with somcp_update_theme_css instead';
        } else {
            if ($theme !== null) {
                // The folder is the bare name the repository gave, never a path.
                $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
                foreach (SomcpToolGetThemeCss::stylesheets($dir)['stylesheets'] as $listed) {
                    if ($listed['declared'] && $listed['file'] === $wanted) {
                        $file = (string) $listed['file'];
                        $pages = $listed['pages'];
                    }
                }
            }
            // A name the list does not hold, a path included, is refused
            // whether or not the theme was found, as the read refuses it.
            if ($file === null) {
                $errors[] = SomcpTool::notFound('stylesheet', 'stylesheet', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_get_theme_css', 'stylesheets[].file');
            }
        }
        if ($errors !== [] || $theme === null || $dir === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        // Answered as it was, so it can be put back with these values.
        $read = SomcpToolGetThemeCss::answer($theme, $file);
        $name = (string) $theme->getName();

        if (!SomcpToolUpdateThemeCss::writeDeclarations($dir, $name, $file, [])) {
            return SomcpToolUpdateThemeCss::failed($idEmployee);
        }
        // The name comes from the list, which holds names the module writes
        // only, so the paths stay in assets/css/ of the child.
        $path = $dir . SomcpToolGetThemeCss::CSS_DIR . basename($file);
        $previous = $dir . SomcpToolGetThemeCss::CSS_DIR . basename(SomcpToolGetThemeCss::previousOf($file));
        // Declared but missing: only the declarations go.
        $kept = false;
        if (is_file($path)) {
            if (!@rename($path, $previous)) {
                return SomcpToolUpdateThemeCss::failed($idEmployee);
            }
            $kept = true;
        }

        // The combined files of Performance keep the old rules until they are
        // built again, and the templates the list of a page's stylesheets.
        if (Configuration::get('PS_CSS_THEME_CACHE')) {
            Media::clearCache();
        }
        Tools::clearSmartyCache();

        foreach (SomcpToolGetThemeCss::stylesheets($dir)['stylesheets'] as $listed) {
            if ($listed['file'] === $file) {
                return SomcpToolUpdateThemeCss::failed($idEmployee);
            }
        }

        SomcpLogger::log('theme_css_deleted', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $file, '', $idEmployee);

        $answer = [
            'deleted' => true,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'stylesheet' => $file,
            'css' => $read['css'],
            'pages' => $pages,
        ];
        if ($kept) {
            $answer['previous_kept'] = true;
        }
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }
}

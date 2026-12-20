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
 * somcp_delete_theme_template - gives a template of a child theme of Classic
 * or Hummingbird back to its parent: the file of the child is taken out, so
 * the shop draws the parent's again and follows its updates. One only the
 * child has is simply removed. The back office has no screen for it.
 *
 * One of a storefront module is given back the same way, to the parent theme
 * or to the module itself, whichever the shop draws without the child.
 *
 * The file is kept as its previous version, so somcp_update_theme_template
 * puts it back. A page that draws a template that is not there stops, so one
 * the parent does not have stays as long as another of the child names it,
 * and one of a layout as long as the theme offers that layout.
 *
 * The template given is compared with those of the child, and the one found
 * on the disk is the one taken out.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its templates and the answer of a step that fails are
// those of the tools that read and write them.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';
require_once __DIR__ . '/SomcpToolGetThemeTemplate.php';
require_once __DIR__ . '/SomcpToolUpdateThemeLayout.php';

class SomcpToolDeleteThemeTemplate
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_theme_template',
            Somcp::t('Give a template back to the parent theme'),
            'Takes one template out of a child theme of Classic or Hummingbird: the shop draws the parent\'s again, '
                . 'or for a module the theme\'s or its own; one only the child has is removed, refused while another draws it or the theme offers it as a layout. Read it first with '
                . 'somcp_get_theme_template, name it and what comes back, and ask before calling. Kept: '
                . 'somcp_update_theme_template with restore_previous: true puts it back. Not replayable. '
                . 'Not for a stylesheet (somcp_delete_theme_css), an image or a '
                . 'font (somcp_delete_theme_file) nor the theme (somcp_delete_theme).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_template returns.',
                    ],
                    'template' => [
                        'type' => 'string',
                        'description' => 'A template the child has a file for, as templates[].template of '
                            . 'somcp_list_theme_templates gives it with in_child true: catalog/product.tpl, '
                            . 'module:ps_banner/ps_banner.tpl.',
                    ],
                ],
                'required' => ['theme', 'template'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // A file of the theme removed, as somcp_delete_theme_file: the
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

        $errors = SomcpTool::unknownFields($arguments, ['theme', 'template']);
        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            // Required, unlike the read: a removal never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }

        $wanted = $arguments['template'] ?? null;
        $entry = null;
        if ($wanted === null || $wanted === '') {
            $errors[] = 'template: required - find it with somcp_list_theme_templates (templates[].template)';
        } else {
            $entry = $theme !== null && is_string($wanted)
                ? SomcpToolListThemeTemplates::entry($theme, $wanted) ?? SomcpToolListThemeTemplates::moduleEntry($theme, $wanted)
                : null;
            if (($entry['state'] ?? null) === null) {
                // Unknown, or only its kept version is left: nothing to take
                // out. A path is refused whether or not the theme was found.
                $entry = null;
                if ($theme !== null || !is_string($wanted)
                    || (!SomcpToolListThemeTemplates::wellNamed($wanted) && SomcpToolListThemeTemplates::ofModule($wanted) === null)) {
                    $errors[] = SomcpTool::notFound('template', 'template', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_list_theme_templates', 'templates[].template');
                }
            } elseif ($entry['state'] === 'parent') {
                $errors[] = 'template: the child has no file for ' . $entry['template']
                    . ' - it already shows ' . (!array_key_exists('base', $entry) ? 'the parent\'s'
                        : 'the one of the ' . ($entry['base'] === 'module' ? 'module' : 'parent theme'));
            }
        }

        // The path read on the disk that equals the one given, never the given
        // value: a file is renamed from it.
        $template = null;
        if ($theme !== null && $entry !== null) {
            $childDir = SomcpToolListThemeTemplates::directories($theme)['child'];
            $ofChild = SomcpToolListThemeTemplates::ofChild($theme);
            foreach ($ofChild as $path) {
                if ($path === $wanted) {
                    $template = $path;
                }
            }
            // One the parent has too is drawn in its place: nothing to refuse.
            $by = $template !== null && $entry['state'] === 'new' ? SomcpThemeTemplate::drawnBy($template, $childDir, $ofChild) : [];
            if ($by !== []) {
                $errors[] = 'template: ' . $template . ' is still drawn by ' . implode(', ', $by)
                    . ' - change them first with somcp_update_theme_template';
            }
            // A page with a layout whose template is gone answers an empty
            // error 500, and a layout offered can be given to a page.
            $layout = $template !== null && $entry['state'] === 'new' ? SomcpToolUpdateThemeLayout::drawnBy($template) : null;
            $uses = $layout !== null ? SomcpToolUpdateThemeLayout::uses($theme, $layout) : null;
            if ($uses !== null && ($uses['offered'] || $uses['pages'] !== [])) {
                $errors[] = 'template: ' . $template . ' is a layout the theme offers - take it out with somcp_update_theme_layout first';
            }
        }
        if ($errors !== [] || $theme === null || $entry === null || $template === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        ['child' => $dir, 'path' => $path] = SomcpToolListThemeTemplates::place($theme, ['template' => $template] + $entry);
        $tpl = SomcpToolGetThemeTemplate::text($dir, $path);
        // Resolved, and only inside the folder of the child, as the read.
        $root = realpath($dir);
        $folder = realpath($dir . dirname($path));
        $file = basename($path);
        if ($root === false || $folder === false || strpos($folder . '/', $root . '/') !== 0
            || !@rename($folder . '/' . $file, $folder . '/' . SomcpToolListThemeFiles::previousOf($file))) {
            return SomcpToolUpdateThemeFile::failed($idEmployee, 'The template', 'somcp_list_theme_templates', 'theme_template_update_failed');
        }
        // The compiled templates still name the file of the child.
        Tools::clearSmartyCache();

        SomcpLogger::log('theme_template_deleted', SomcpLogger::OUTCOME_SUCCESS, $theme->getName() . ' ' . $template, '', $idEmployee);

        $answer = [
            'deleted' => true,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'template' => $template,
            // A text left in another encoding would break the JSON answered.
            'tpl' => mb_check_encoding($tpl, 'UTF-8') ? $tpl : null,
            'state' => $entry['state'] === 'new' ? 'gone' : 'parent',
            'previous_kept' => true,
        ];
        // Of a template of a module alone: whose the shop draws now.
        if (array_key_exists('base', $entry)) {
            $answer['base'] = $entry['base'];
        }
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }
}

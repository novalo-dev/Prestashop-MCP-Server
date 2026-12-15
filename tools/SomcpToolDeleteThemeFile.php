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
 * somcp_delete_theme_file - removes one image or one font of a child theme
 * of Classic or Hummingbird: what an integrator does by hand in the child's
 * folder, as the back office has no screen for it.
 *
 * The file is kept as its previous version, so somcp_update_theme_file puts
 * it back, and the stylesheets that still name it are said: nothing else in
 * the theme declares an image or a font, so nothing else has to follow. The
 * file is an entry of the list somcp_list_theme_files reads, never a path
 * built from the value given.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the list of its files and the answer of a step that
// fails are those of the tools that read and write them.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';

class SomcpToolDeleteThemeFile
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_theme_file',
            Somcp::t('Delete a file of a child theme'),
            'Removes one image (assets/img/) or font (assets/fonts/) of a child theme of Classic or Hummingbird, kept '
                . 'as its previous version. List the files with somcp_list_theme_files first, and have the merchant '
                . 'confirm the file. still_used_in names the stylesheets of the child that still use it: change them '
                . 'with somcp_update_theme_css. To put it back: '
                . 'somcp_update_theme_file with the same theme and file, and restore_previous: true. Not replayable: a '
                . 'second call answers it unknown. Not for a stylesheet (somcp_delete_theme_css) nor the shop logos '
                . '(somcp_update_logos).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_css returns.',
                    ],
                    'folder' => [
                        'type' => 'string',
                        'enum' => array_keys(SomcpToolListThemeFiles::FOLDERS),
                        'description' => 'The folder of the file, as somcp_list_theme_files gives it: img for an image, fonts for a font.',
                    ],
                    'file' => [
                        'type' => 'string',
                        'description' => 'The file to remove, as the file field of files of somcp_list_theme_files '
                            . 'gives it, never a path.',
                    ],
                ],
                'required' => ['theme', 'folder', 'file'],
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
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was deleted.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['theme', 'folder', 'file']);

        $theme = null;
        if (!array_key_exists('theme', $arguments) || $arguments['theme'] === null) {
            // Required, unlike the read: a removal never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            // By name, or as the theme object a read answers.
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }

        // The folder is the key of FOLDERS that equals the one given, never
        // the given value: a path is built from it.
        $given = $arguments['folder'] ?? null;
        $folder = null;
        foreach (array_keys(SomcpToolListThemeFiles::FOLDERS) as $known) {
            if ($known === $given) {
                $folder = $known;
            }
        }
        if ($given === null) {
            $errors[] = 'folder: required - img or fonts';
        } elseif ($folder === null) {
            $errors[] = 'folder: ' . (is_scalar($given) ? (string) $given : 'given') . ' - img or fonts';
        }

        $wanted = $arguments['file'] ?? null;
        $entry = null;
        if ($wanted === null) {
            $errors[] = 'file: required - find it with somcp_list_theme_files (files[].file)';
        } else {
            if ($theme !== null && $folder !== null) {
                foreach (SomcpToolListThemeFiles::files(basename((string) $theme->getName()), $idShop, [$folder])['files'] as $listed) {
                    if ($listed['file'] === $wanted) {
                        $entry = $listed;
                    }
                }
            }
            // A name the list does not hold, a path included, is refused
            // whether or not the theme was found, as the stylesheets are.
            if ($entry === null) {
                $errors[] = SomcpTool::notFound('file', 'file', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_list_theme_files', 'files[].file');
            }
        }
        if ($errors !== [] || $theme === null || $folder === null || $entry === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        // The theme's name comes from the repository and the file's from the
        // list, so the paths stay in the folder of the child.
        $name = (string) $theme->getName();
        $child = SomcpToolGetThemeCss::directory(basename($name));
        $file = basename((string) $entry['file']);
        $dir = $child . 'assets/' . $folder . '/';
        if (!@rename($dir . $file, $dir . SomcpToolListThemeFiles::previousOf($file))) {
            return SomcpToolUpdateThemeFile::failed($idEmployee, 'The file');
        }

        SomcpLogger::log('theme_file_deleted', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $folder . '/' . $file, '', $idEmployee);

        $answer = [
            'deleted' => true,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'folder' => $folder,
            'file' => $file,
            'entry' => $entry,
            'previous_kept' => true,
            'still_used_in' => self::stillUsedIn($child, $folder, $file),
        ];
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The stylesheets of the child that still name the file, by their file
     * name only. A stylesheet sits in assets/css/, so it reaches the file by
     * ../<folder>/<file>.
     *
     * @param string $child the child's folder, with its trailing slash
     * @param string $folder a key of SomcpToolListThemeFiles::FOLDERS
     * @param string $file a name of the list
     *
     * @return array<int, string>
     */
    private static function stillUsedIn(string $child, string $folder, string $file): array
    {
        $using = [];
        foreach (SomcpToolGetThemeCss::stylesheets($child)['stylesheets'] as $sheet) {
            $path = $child . SomcpToolGetThemeCss::CSS_DIR . basename((string) $sheet['file']);
            $css = is_file($path) ? file_get_contents($path) : false;
            if (is_string($css) && strpos($css, '../' . $folder . '/' . $file) !== false) {
                $using[] = (string) $sheet['file'];
            }
        }

        return $using;
    }
}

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
 * somcp_export_theme - a child theme of Classic or Hummingbird as a zip, to
 * keep before a big change, or to install on another shop with Design > Theme
 * & Logo > Add new theme.
 *
 * Export current theme of the back office takes the theme in use alone, with
 * the folders of its modules, and leaves its archive in themes/. This one
 * takes any child and only what the module writes in it, by the rule of
 * somcp_duplicate_theme, and nothing stays on the server past the download.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme and the files that are the module's are those of the
// other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolDuplicateTheme.php';

class SomcpToolExportTheme
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_export_theme',
            Somcp::t('Export a child theme'),
            'Makes a zip of a child theme of Classic or Hummingbird, in use or not: to keep a copy before a big change, '
                . 'or to install it on another shop with Design > Theme & Logo > Add new theme. Answers a download_ref '
                . 'to hand to somcp_download_file, kept 15 minutes. Nothing of the shop is changed. left_out names the '
                . 'files put there by hand, not in the zip. To try a change on this shop, somcp_duplicate_theme. Not '
                . 'for its translations (somcp_export_translations) nor one image (somcp_list_theme_files).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object a tool of a child theme returns.',
                    ],
                ],
                'required' => ['theme'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Export current theme asks the add right on the themes page.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminThemes')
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

        // The back office refuses to export a theme in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be exported. Nothing was exported.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['theme']);
        $theme = null;
        $dir = '';
        $found = null;
        if (($arguments['theme'] ?? null) === null) {
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        if ($theme !== null) {
            // The folder is the bare name the repository gave, never a path.
            $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
            $found = SomcpToolDuplicateTheme::files($dir);
            $large = SomcpToolDuplicateTheme::tooLarge($found);
            if ($large !== null) {
                $errors[] = $large;
            }
        }
        if ($errors !== [] || $theme === null || $found === null) {
            return SomcpTool::refused('exported', $errors);
        }
        if (!class_exists('ZipArchive')) {
            return SomcpTool::text('This server cannot make an archive (the zip extension of PHP is missing). Nothing was exported.', true);
        }

        $name = (string) $theme->getName();
        $id = self::archive($dir, $found['files']);
        if ($id === '') {
            SomcpLogger::log('theme_export_failed', SomcpLogger::OUTCOME_FAILURE, $name, '', $idEmployee);

            return SomcpTool::text('The theme could not be exported. Nothing was exported.', true);
        }
        $reference = SomcpDownload::reference('theme_export', $id, $idEmployee, Somcp::currentShopId());
        SomcpLogger::log('theme_exported', SomcpLogger::OUTCOME_SUCCESS, $name, '', $idEmployee);

        $wordings = SomcpToolDuplicateTheme::wordings($name);

        return SomcpTool::json([
            'exported' => true,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'files' => count($found['files']),
            'file' => [SomcpDownload::ARG_REF => $reference[SomcpDownload::ARG_REF]],
            'bytes' => (int) @filesize(rtrim((string) _PS_ROOT_DIR_, '/\\') . '/' . SomcpDownload::EXPORTS . $id . '.zip'),
            'expires_at' => $reference['expires_at'],
        ] + SomcpToolDuplicateTheme::leftOut($found) + [
            'then' => 'somcp_download_file with this download_ref',
            'warning' => 'To install it, Design > Theme & Logo > Add new theme, on a shop that has ' . (string) $theme->get('parent', '')
                . ': a child draws what it does not change from its parent.'
                . ($wordings > 0 ? ' ' . $wordings . ($wordings === 1 ? ' wording translated for it is' : ' wordings translated for it are')
                    . ' not in the archive: somcp_export_translations with theme gives them.' : ''),
        ]);
    }

    /**
     * Makes the archive of some files of a theme, and keeps it for one
     * download: its identifier, empty when it could not be made. The files are
     * at its root, as ThemeManager::installFromZip() reads them.
     *
     * @param string $dir the folder of the child, with its slash at the end
     * @param array<int, string> $files paths from there, as SomcpToolDuplicateTheme::files() gives them
     *
     * @return string
     */
    private static function archive(string $dir, array $files): string
    {
        $temporary = @tempnam((string) _PS_CACHE_DIR_, 'somcp');
        if ($temporary === false) {
            return '';
        }
        try {
            $zip = new ZipArchive();
            // The file is there already, empty.
            $ok = $zip->open($temporary, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
            if ($ok) {
                // The core looks for the configuration: it comes first.
                foreach (array_unique(array_merge([SomcpToolDuplicateTheme::CONFIG], $files)) as $path) {
                    $ok = $ok && $zip->addFile($dir . $path, $path);
                }
                // The files are read here, whatever was added before.
                $ok = @$zip->close() && $ok;
            }

            return $ok ? SomcpDownload::keepExport($temporary) : '';
        } finally {
            clearstatcache();
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}

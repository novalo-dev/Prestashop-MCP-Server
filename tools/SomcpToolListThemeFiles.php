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
 * somcp_list_theme_files - lists the images and fonts a child theme of
 * Classic or Hummingbird keeps in its own assets/img/ and assets/fonts/,
 * with what its stylesheets and templates write to use each one. The back
 * office has no screen for these files: an integrator puts them there by
 * hand.
 *
 * The folders are built from the child's folder, never from a value given,
 * and only the names of the two patterns are read: anything else in them is
 * named, never opened.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme and its folder are those of the stylesheet tools.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';

class SomcpToolListThemeFiles
{
    /**
     * @var string the images of a child: one pattern, read by every tool of
     *             its files, so a name the list gives is one the write takes
     */
    public const IMAGE_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}\.(png|jpg|jpeg|gif|webp)$/';

    /** @var string The fonts of a child, as IMAGE_PATTERN. */
    public const FONT_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}\.(woff2|woff|ttf|otf)$/';

    /** @var array<string, string> the folders of assets/ read, with the pattern of each */
    public const FOLDERS = ['img' => self::IMAGE_PATTERN, 'fonts' => self::FONT_PATTERN];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_theme_files',
            Somcp::t('List the files of a child theme'),
            'Lists the images (assets/img/) and fonts (assets/fonts/) of a child theme of Classic or Hummingbird, '
                . 'its own only: size, width and height, previous_kept, a download_ref to see it, in_stylesheet and '
                . 'in_template - what a stylesheet or template of the child writes to use it. '
                . 'deleted_kept names the files removed that restore_previous of somcp_update_theme_file puts back; '
                . 'other_files what is there under another name, never read. Read only. Theme from somcp_get_theme. '
                . 'To write an image or a font: somcp_update_theme_file; to remove a file: somcp_delete_theme_file. Not for the '
                . 'shop logos.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'folder' => [
                        'type' => 'string',
                        'enum' => array_keys(self::FOLDERS),
                        'description' => 'img for the images, fonts for the fonts. Both when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_get_theme_css.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminThemes')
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'folder']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $folder = $arguments['folder'] ?? null;
        if ($folder !== null && (!is_string($folder) || !isset(self::FOLDERS[$folder]))) {
            $errors[] = 'folder: ' . (is_scalar($folder) ? (string) $folder : 'given') . ' - img or fonts, or leave it out for both';
        }
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        // The folder read is the key of FOLDERS that equals the one given,
        // never the given value: a path is built from it.
        $folders = array_keys(self::FOLDERS);
        foreach (array_keys(self::FOLDERS) as $known) {
            if ($known === $folder) {
                $folders = [$known];
            }
        }
        $name = (string) $theme->getName();
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());
        $listed = self::files(basename($name), $idShop, $folders);

        return SomcpTool::json([
            'theme' => SomcpToolGetTheme::describe($theme),
            'max_bytes' => SomcpUpload::IMAGE_MAX_BYTES,
            'font_max_bytes' => SomcpUpload::FONT_MAX_BYTES,
            'files' => $listed['files'],
            'deleted_kept' => $listed['deleted_kept'],
            'other_files' => $listed['other'],
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
        ]);
    }

    /**
     * The files of a child in the folders asked, sorted by folder then name,
     * the files removed whose previous version is still there, and the names
     * off the patterns apart.
     *
     * @param string $child the bare name of the child's folder
     * @param int $idShop the shop the download_ref is made for
     * @param array<int, string> $folders keys of FOLDERS
     *
     * @return array{files: array<int, array<string, mixed>>, deleted_kept: array<int, array{folder: string, file: string}>, other: array<int, array{folder: string, file: string}>}
     */
    public static function files(string $child, int $idShop, array $folders): array
    {
        $files = [];
        $deleted = [];
        $other = [];
        // fonts before img: sorted by folder, then by name.
        sort($folders, SORT_STRING);
        foreach ($folders as $folder) {
            $dir = SomcpToolGetThemeCss::directory($child) . 'assets/' . $folder . '/';
            $names = is_dir($dir) ? scandir($dir) : [];
            $names = is_array($names) ? $names : [];
            sort($names, SORT_STRING);
            foreach ($names as $file) {
                if ($file === '.' || $file === '..' || $file === 'index.php' || !is_file($dir . $file)) {
                    continue;
                }
                $keptOf = self::keptOf($folder, $file);
                if ($keptOf !== null) {
                    if (!is_file($dir . $keptOf)) {
                        $deleted[] = ['folder' => $folder, 'file' => $keptOf];
                    }
                    continue;
                }
                $entry = preg_match(self::FOLDERS[$folder], $file) === 1 ? self::entry($child, $folder, $file, $idShop) : null;
                if ($entry === null) {
                    $other[] = ['folder' => $folder, 'file' => $file];
                } else {
                    $files[] = $entry;
                }
            }
        }

        return ['files' => $files, 'deleted_kept' => $deleted, 'other' => $other];
    }

    /**
     * One file of a child as the list gives it. Public: the tool that writes
     * a file answers the same entry.
     *
     * @param string $child the bare name of the child's folder
     * @param string $folder a key of FOLDERS
     * @param string $file a name matching the pattern of the folder
     * @param int $idShop
     *
     * @return array<string, mixed>|null null when the file is not there
     */
    public static function entry(string $child, string $folder, string $file, int $idShop): ?array
    {
        $dir = SomcpToolGetThemeCss::directory($child) . 'assets/' . $folder . '/';
        $path = $dir . $file;
        if (!isset(self::FOLDERS[$folder]) || preg_match(self::FOLDERS[$folder], $file) !== 1 || !is_file($path)) {
            return null;
        }
        $size = $folder === 'img' ? @getimagesize($path) : false;
        $time = filemtime($path);

        return [
            'file' => $file,
            'folder' => $folder,
            'bytes' => (int) filesize($path),
            'width' => is_array($size) ? (int) $size[0] : null,
            'height' => is_array($size) ? (int) $size[1] : null,
            'updated_at' => $time !== false ? SomcpTool::isoDate(date('Y-m-d H:i:s', $time)) : null,
            // A stylesheet of the child sits in assets/css/; a template
            // reaches the child's own folder, never the parent's, through
            // these two variables of FrontController.
            'in_stylesheet' => 'url("../' . $folder . '/' . $file . '")',
            'in_template' => $folder === 'img' ? '{$urls.child_img_url}' . $file : '{$urls.child_theme_assets}' . $folder . '/' . $file,
            'previous_kept' => is_file($dir . self::previousOf($file)),
            'download_ref' => SomcpDownload::offer('theme_file', self::fileId($child, $folder, $file), $idShop)[SomcpDownload::ARG_REF] ?? null,
        ];
    }

    /**
     * The file that keeps the version a write replaced: pin.previous.png for
     * pin.png, the rule of SomcpToolGetThemeCss::previousOf().
     */
    public static function previousOf(string $file): string
    {
        $dot = strrpos($file, '.');

        return $dot === false ? $file . '.previous' : substr($file, 0, $dot) . '.previous' . substr($file, $dot);
    }

    /**
     * The identifier of a file in a download_ref: a reference is split on
     * its dots, so the path is given in base64url, which has none.
     */
    public static function fileId(string $child, string $folder, string $file): string
    {
        return rtrim(strtr(base64_encode($child . '/' . $folder . '/' . $file), '+/', '-_'), '=');
    }

    /**
     * The file a download_ref names, checked as the tool reads it: a child
     * made by the module, a folder of FOLDERS, a name of its pattern and the
     * file there. The path is built from the child's folder, never taken
     * from the reference.
     *
     * @return array{path: string, name: string}|null
     */
    public static function stored(string $id): ?array
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,400}$/', $id) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($id, '-_', '+/'), true);
        $parts = is_string($decoded) ? explode('/', $decoded) : [];
        if (count($parts) !== 3 || !isset(self::FOLDERS[$parts[1]]) || preg_match(self::FOLDERS[$parts[1]], $parts[2]) !== 1) {
            return null;
        }
        $errors = [];
        $theme = SomcpToolGetThemeCss::theme(['theme' => $parts[0]], $errors);
        if ($theme === null) {
            return null;
        }
        $path = SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . 'assets/' . $parts[1] . '/' . $parts[2];

        return is_file($path) ? ['path' => $path, 'name' => $parts[2]] : null;
    }

    /**
     * The file of the folder a name keeps the previous version of, or null
     * when it is not one. The list gives it as previous_kept of that file, or
     * in deleted_kept once the file is gone, never on its own.
     */
    private static function keptOf(string $folder, string $file): ?string
    {
        if (preg_match('/^(.+)\.previous(\.[a-z0-9]+)$/', $file, $match) !== 1) {
            return null;
        }
        $name = $match[1] . $match[2];

        return preg_match(self::FOLDERS[$folder], $name) === 1 ? $name : null;
    }
}

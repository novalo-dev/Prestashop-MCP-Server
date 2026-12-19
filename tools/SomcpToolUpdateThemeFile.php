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
 * somcp_update_theme_file - adds or replaces one image in assets/img/ or one
 * font in assets/fonts/ of a child theme of Classic or Hummingbird, for its
 * stylesheets and templates to use, and keeps the file it replaces so one
 * call puts it back. A file somcp_delete_theme_file removed is put back the
 * same way. The back office has no screen for it: an integrator puts these
 * files there by hand.
 *
 * The path is built from the child's folder and a name checked against the
 * patterns of somcp_list_theme_files, never from a path of the request, and
 * the file comes in through SomcpUpload as every file of the module.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the names of the files and the answer of a file are
// those of the tools that read them.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';

class SomcpToolUpdateThemeFile
{
    /** @var string The folder of assets/ an image is written to. */
    private const FOLDER = 'img';

    /** @var string The folder of assets/ a font is written to. */
    private const FONTS = 'fonts';

    /** @var array<string, int> the image type each extension of IMAGE_PATTERN names */
    private const TYPES = [
        'png' => IMAGETYPE_PNG,
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'gif' => IMAGETYPE_GIF,
        'webp' => IMAGETYPE_WEBP,
    ];

    /** @var array<int, array{0: string, 1: string}> the name of each type in a message, and the extension to suggest */
    private const NAMES = [
        IMAGETYPE_PNG => ['PNG', 'png'],
        IMAGETYPE_JPEG => ['JPEG', 'jpg'],
        IMAGETYPE_GIF => ['GIF', 'gif'],
        IMAGETYPE_WEBP => ['WebP', 'webp'],
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_update_theme_file',
            Somcp::t('Write an image or a font of a child theme'),
            'Adds or replaces one image (assets/img/) or font (assets/fonts/) of a child theme of Classic or '
                . 'Hummingbird, for its stylesheets and templates to use; the file replaced is kept and '
                . 'restore_previous puts it back. List the files with somcp_list_theme_files first, and have the '
                . 'merchant confirm the name before replacing one. Use the in_stylesheet or in_template of the answer '
                . 'as given: a font goes in an @font-face, with somcp_update_theme_css. Browsers show a replaced file '
                . 'once they read it again. Replayable. Not for the shop logos (somcp_update_logos) nor the banner '
                . '(somcp_update_banner).',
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
                        'description' => 'Optional: the folder of the file as somcp_list_theme_files answers folder, '
                            . 'img or fonts. The extension decides; another folder than its own is refused.',
                    ],
                    'file' => [
                        'type' => 'string',
                        'description' => 'File name, never a path: a-z, 0-9, - and _, then .png, .jpg, .jpeg, .gif, '
                            . '.webp, .woff2, .woff, .ttf or .otf, the format of the file. New: created; as '
                            . 'somcp_list_theme_files answers file: replaced.',
                    ],
                    'image' => SomcpUpload::schema('The image to write in the child theme.', 'the image'),
                    'font' => SomcpUpload::schema('The font to write in the child theme.', 'the font', SomcpUpload::fonts()),
                    'restore_previous' => [
                        'type' => 'boolean',
                        'description' => 'true swaps the file with the version kept before the last write, or '
                            . 'brings back a file of deleted_kept of somcp_list_theme_files. A second call undoes a swap. Not with image or font.',
                    ],
                ],
                'required' => ['theme', 'file'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as somcp_update_theme_css:
            // the edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes'),
            files: ['image' => SomcpUpload::images(), 'font' => SomcpUpload::fonts()]
        ))->reachesOutside();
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'folder', 'file', 'image', 'font', 'restore_previous']);

        $theme = null;
        if (!array_key_exists('theme', $arguments) || $arguments['theme'] === null) {
            // Required, as every write of a theme: never the shop's theme
            // without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            // By name, or as the theme object the list answers.
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }

        $restore = false;
        if (array_key_exists('restore_previous', $arguments) && $arguments['restore_previous'] !== null) {
            if (!is_bool($arguments['restore_previous'])) {
                $errors[] = 'restore_previous: true or false';
            } else {
                $restore = $arguments['restore_previous'];
            }
        }
        $hasImage = array_key_exists('image', $arguments) && $arguments['image'] !== null;
        $hasFont = array_key_exists('font', $arguments) && $arguments['font'] !== null;
        if ($restore && $hasImage) {
            $errors[] = 'image: give image or restore_previous, not both';
        }
        if ($restore && $hasFont) {
            $errors[] = 'font: give font or restore_previous, not both';
        }
        if ($hasImage && $hasFont) {
            $errors[] = 'font: give image or font, not both';
        } elseif (!$restore && !$hasImage && !$hasFont) {
            $errors[] = 'image: required - the image, the font, or restore_previous: true';
        }

        // The two patterns share no extension, so the name says the folder.
        $file = null;
        $folder = self::FOLDER;
        $given = $arguments['file'] ?? null;
        if ($given === null) {
            $errors[] = 'file: required - the name of the file, such as pin.png or brand.woff2';
        } elseif (is_string($given) && preg_match(SomcpToolListThemeFiles::IMAGE_PATTERN, $given) === 1) {
            // The pattern already allows a bare name only; basename() keeps
            // every path below built from a name that cannot leave its folder.
            $file = basename($given);
            if ($hasFont && !$hasImage) {
                $errors[] = 'font: ' . $file . ' is an image - give it as image';
            }
        } elseif (is_string($given) && preg_match(SomcpToolListThemeFiles::FONT_PATTERN, $given) === 1) {
            $file = basename($given);
            $folder = self::FONTS;
            if ($hasImage && !$hasFont) {
                $errors[] = 'image: ' . $file . ' is a font - give it as font';
            }
        } else {
            $errors[] = 'file: lowercase letters, digits, - and _, then .png, .jpg, .jpeg, .gif, .webp, .woff2, .woff, .ttf or .otf - never a path';
        }
        // The field the file comes in by, which is also what it is called.
        $field = $folder === self::FONTS ? 'font' : 'image';
        // An entry of the list is given back with its folder: accepted when
        // it is the one the extension names, which still decides.
        if (array_key_exists('folder', $arguments) && $arguments['folder'] !== null) {
            if ($file !== null && $arguments['folder'] !== $folder) {
                $errors[] = 'folder: ' . $file . ' goes in ' . $folder;
            } elseif ($file === null && (!is_string($arguments['folder']) || !isset(SomcpToolListThemeFiles::FOLDERS[$arguments['folder']]))) {
                $errors[] = 'folder: img or fonts';
            }
        }

        $child = $theme !== null ? basename((string) $theme->getName()) : null;
        $dir = $child !== null ? SomcpToolGetThemeCss::directory($child) . 'assets/' . $folder . '/' : null;
        if ($restore && $dir !== null && $file !== null && !is_file($dir . SomcpToolListThemeFiles::previousOf($file))) {
            $errors[] = 'restore_previous: no earlier version is kept for this file';
        }

        // The download_ref the list gave for this very file, given back
        // alone, is no change. Anything else is read as a file whatever the
        // other mistakes are, so its own join them in the same refusal; only
        // a download_ref cannot be judged before the theme and the name it
        // would stand for are known.
        $source = null;
        $same = false;
        foreach (['image' => $hasImage, 'font' => $hasFont] as $key => $has) {
            if (!$has || $restore) {
                continue;
            }
            $known = $child !== null && $file !== null && $key === $field;
            if ($known && SomcpUpload::same($arguments[$key], 'theme_file', SomcpToolListThemeFiles::fileId($child, $folder, $file))) {
                $same = true;
            } elseif ($known || !self::isReference($arguments[$key])) {
                $read = SomcpUpload::argument($arguments, $key, $errors, $key);
                if ($key === $field) {
                    $source = $read;
                }
            }
        }

        if ($errors !== [] || $theme === null || $file === null) {
            return SomcpTool::refused('changed', $errors);
        }
        // The folder is the bare name the repository gave, never a path.
        $child = basename((string) $theme->getName());
        $dir = SomcpToolGetThemeCss::directory($child) . 'assets/' . $folder . '/';

        if ($same) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => SomcpToolUpdateThemeCss::card($theme),
                'file' => SomcpToolListThemeFiles::entry($child, $folder, $file, $idShop),
                'reason' => 'The child theme already holds this ' . $field . '.',
            ]);
        }

        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return self::failed($idEmployee, 'The ' . $field);
        }
        $path = $dir . $file;
        $existed = is_file($path);
        $replacedBytes = $existed ? (int) filesize($path) : null;
        $tmp = self::beside($path, 'tmp');

        if ($restore) {
            if (!self::put($path, null)) {
                return self::failed($idEmployee, 'The ' . $field);
            }
        } else {
            if ($source === null) {
                return self::failed($idEmployee, 'The ' . $field);
            }
            try {
                // Fetched as the account behind the token: a file it deposited
                // is only found for the employee who deposited it.
                $received = SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($source, $tmp, $file, $field): array {
                    try {
                        $isFont = $field === 'font';
                        $refusal = SomcpUpload::receive($source, $tmp, $isFont ? SomcpUpload::FONT_MAX_BYTES : SomcpUpload::IMAGE_MAX_BYTES);
                        if ($refusal === '') {
                            $refusal = $isFont ? self::fontProblem($tmp, $file) : SomcpUpload::checkImage($tmp);
                        }
                        if ($refusal === '' && !$isFont) {
                            $refusal = self::formatProblem($tmp, $file);
                        }
                    } catch (Throwable $e) {
                        $refusal = 'the shop could not save it';
                    }

                    return ['refusal' => $refusal];
                });
                $refusal = (string) ($received['refusal'] ?? 'the shop could not save it');
                if ($refusal !== '') {
                    return SomcpTool::refused('changed', [$field . ': ' . $refusal]);
                }
                if (!self::put($path, $tmp)) {
                    return self::failed($idEmployee, 'The ' . $field);
                }
            } finally {
                // Here the temporary file only ever holds the bytes received.
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        $name = (string) $theme->getName();
        // The theme, the file and the size only: what the file holds is not
        // the journal's.
        SomcpLogger::log('theme_file_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $folder . '/' . $file . ' '
            . (int) filesize($path) . ' bytes' . ($restore ? ' restored' : ''), '', $idEmployee);

        $answer = [
            'changed' => true,
            'created' => !$existed,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'file' => SomcpToolListThemeFiles::entry($child, $folder, $file, $idShop),
            'previous_bytes' => $replacedBytes,
            'restored' => $restore,
        ];
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * Puts a file of a child theme in its place and keeps the one it replaces
     * as its previous version, or puts that version back, the current one
     * kept in its place: all done, or every file left under its name. Public:
     * the templates are put in place by the same steps.
     *
     * @param string $path the file, in a folder that exists
     * @param string|null $tmp the new file, beside it and whole, or null to put the kept version back
     *
     * @return bool
     */
    public static function put(string $path, ?string $tmp): bool
    {
        // Holds a file of the merchant for the time of the renames, so it is
        // never removed before they are all done: moves() puts it back.
        $aside = self::beside($path, 'old');
        $previous = dirname($path) . '/' . SomcpToolListThemeFiles::previousOf(basename($path));
        if (!self::moves(self::steps($path, $tmp, $previous, $aside))) {
            return false;
        }
        if (is_file($aside)) {
            @unlink($aside);
        }

        return true;
    }

    /**
     * The renames put() makes, in their order. Public: the two files of an
     * e-mail are put in place by one call of moves(), and the name of their
     * kept version is another.
     *
     * @param string $path the file, in a folder that exists
     * @param string|null $tmp the new file, beside it and whole, or null to put the kept version back
     * @param string $previous the kept version
     * @param string $aside a name nothing has: what is left there once the renames are done is to be removed
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function steps(string $path, ?string $tmp, string $previous, string $aside): array
    {
        $existed = is_file($path);
        if ($tmp === null) {
            return $existed ? [[$path, $aside], [$previous, $path], [$aside, $previous]] : [[$previous, $path]];
        }

        // The order matters: the older kept version steps aside, the file
        // replaced takes its name, then the new one takes the file's. Renamed
        // over directly, the older kept version would be gone before the new
        // file is known to be in place.
        return array_merge(self::keep($path, $previous, $aside), [[$tmp, $path]]);
    }

    /**
     * The renames that take a file out and keep it as its previous version, in
     * order, the older kept one stepping aside first. None when the file is
     * not there. Public: an e-mail given back is two files taken out at once.
     *
     * @param string $path
     * @param string $previous the name of its kept version
     * @param string $aside where the older kept version waits
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function keep(string $path, string $previous, string $aside): array
    {
        if (!is_file($path)) {
            return [];
        }
        $steps = [[$path, $previous]];
        if (is_file($previous)) {
            array_unshift($steps, [$previous, $aside]);
        }

        return $steps;
    }

    /**
     * The first symbolic link on the way to a file of a child theme, null when
     * there is none: no list follows one, and a write would leave the theme
     * through it. Public: the templates and the e-mails ask the same.
     *
     * @param string $root the folder of the child, with its slash at the end
     * @param string $path the file, from there
     *
     * @return string|null its path, from the folder of the child
     */
    public static function linkOn(string $root, string $path): ?string
    {
        $shown = [];
        foreach (explode('/', $path) as $name) {
            $shown[] = $name;
            if (is_link($root . implode('/', $shown))) {
                return implode('/', $shown);
            }
        }

        return null;
    }

    /**
     * Makes the folders missing on the way to a file of a child theme, one by
     * one. Those made are in $made, for unmake() when the write fails.
     *
     * @param string $root the folder of the child, with its slash at the end
     * @param string $path the file, from there
     * @param array<int, string> $made
     *
     * @return bool
     */
    public static function makeFolders(string $root, string $path, array &$made): bool
    {
        $folders = explode('/', $path);
        array_pop($folders);
        $dir = rtrim($root, '/');
        foreach ($folders as $folder) {
            $dir .= '/' . $folder;
            if (is_dir($dir)) {
                continue;
            }
            if (!@mkdir($dir, 0755)) {
                return false;
            }
            $made[] = $dir;
        }

        return true;
    }

    /**
     * Takes out the folders makeFolders() made, the deepest first.
     *
     * @param array<int, string> $made
     *
     * @return void
     */
    public static function unmake(array $made): void
    {
        foreach (array_reverse($made) as $folder) {
            @rmdir($folder);
        }
    }

    /**
     * A temporary name in the folder of a file, hidden and drawn at random.
     *
     * @param string $path
     * @param string $extension
     *
     * @return string
     */
    public static function beside(string $path, string $extension): string
    {
        return dirname($path) . '/.' . pathinfo($path, PATHINFO_FILENAME) . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
    }

    /**
     * Renames in the order given, or none at all: when one fails, those that
     * worked are undone, last first, so every file is back under the name it
     * had. That is what failed() then tells the assistant. Public: the
     * configuration of a theme is put in place by the same renames.
     *
     * @param array<int, array{0: string, 1: string}> $steps from, to
     * @param callable|null $rename rename() unless given
     *
     * @return bool
     */
    public static function moves(array $steps, ?callable $rename = null): bool
    {
        $rename = $rename ?? static function (string $from, string $to): bool {
            return @rename($from, $to);
        };
        $done = [];
        foreach ($steps as $step) {
            if (!$rename($step[0], $step[1])) {
                foreach (array_reverse($done) as $undo) {
                    $rename($undo[1], $undo[0]);
                }

                return false;
            }
            $done[] = $step;
        }

        return true;
    }

    /**
     * Whether a file field holds a download_ref alone, the shape
     * SomcpUpload::same() compares with the stored file.
     *
     * @param mixed $given
     *
     * @return bool
     */
    private static function isReference($given): bool
    {
        return is_string($given) || (is_array($given) && !array_is_list($given)
            && is_string($given[SomcpDownload::ARG_REF] ?? null)
            && !array_key_exists('url', $given) && !array_key_exists(SomcpUpload::ARG_REF, $given));
    }

    /**
     * Why an image cannot take the name given: a file keeps the format its
     * name says, as the browser and the stylesheets read it by that name.
     * jpg and jpeg are one.
     *
     * @param string $path the image received
     * @param string $file the name given, of IMAGE_PATTERN
     *
     * @return string empty when the format is the one named
     */
    private static function formatProblem(string $path, string $file): string
    {
        $info = @getimagesize($path);
        $type = is_array($info) ? (int) $info[2] : 0;
        $extension = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        $named = self::TYPES[$extension] ?? 0;
        if ($type === $named || !isset(self::NAMES[$type], self::NAMES[$named])) {
            return '';
        }

        return $file . ' names a ' . self::NAMES[$named][0] . ' image, this one is a ' . self::NAMES[$type][0]
            . ' - name it ' . pathinfo($file, PATHINFO_FILENAME) . '.' . self::NAMES[$type][1];
    }

    /**
     * Why a font cannot take the name given, as formatProblem() for an image.
     *
     * @param string $path the font received
     * @param string $file the name given, of FONT_PATTERN
     *
     * @return string empty when the format is the one named
     */
    private static function fontProblem(string $path, string $file): string
    {
        $extension = (string) pathinfo($file, PATHINFO_EXTENSION);
        $problem = SomcpUpload::checkFont($path, $extension);
        if (!isset(SomcpUpload::FONT_NAMES[$problem], SomcpUpload::FONT_NAMES[$extension])) {
            return $problem;
        }

        return $file . ' names a ' . SomcpUpload::FONT_NAMES[$extension] . ' font, this one is a ' . SomcpUpload::FONT_NAMES[$problem]
            . ' font - name it ' . pathinfo($file, PATHINFO_FILENAME) . '.' . $problem;
    }

    /**
     * The answer when the file cannot be written, the folder left as it was.
     * Public: somcp_delete_theme_file and the tools that write a template
     * stop on the same answer.
     *
     * @param int $idEmployee
     * @param string $what what could not be changed, as the sentence opens
     * @param string $list the tool that reads them again
     * @param string $event the name of the line of the journal
     *
     * @return array<string, mixed>
     */
    public static function failed(
        int $idEmployee,
        string $what = 'The image',
        string $list = 'somcp_list_theme_files',
        string $event = 'theme_file_update_failed',
    ): array {
        return SomcpToolUpdateGeneralSettings::failed(
            [],
            'the file could not be written on the server, it was left as it was',
            $idEmployee,
            $what,
            $list,
            $event
        );
    }
}

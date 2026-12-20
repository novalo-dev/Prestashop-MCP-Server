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
 * somcp_regenerate_thumbnails - the pictures of the shop made again in its
 * sizes, as Regenerate thumbnails of Design > Image Settings.
 *
 * The page works in one request, up to two hours where the server lets it,
 * and erases every picture of the choice before it makes them again. Neither
 * fits a conversation: each call here works for some seconds, says where it
 * stopped, and the next one goes on from there; and each picture is written
 * beside its place, then put over the old one, so the shop is never without.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// kinds of pictures, the sizes, the settings, the making of one thumbnail and
// the rule of the thumbnail of a category are theirs.
require_once __DIR__ . '/SomcpToolCreateCategory.php';
require_once __DIR__ . '/SomcpToolCreateImageType.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolGetImageSettings.php';
require_once __DIR__ . '/SomcpToolListImageTypes.php';
require_once __DIR__ . '/SomcpToolUpdateThemeImageType.php';

class SomcpToolRegenerateThumbnails
{
    /** How long one call works, in seconds: an assistant does not wait much longer for an answer. */
    private const SECONDS = 20;

    /** What the request may need in all, the last picture and the end of the call included. */
    private const REQUEST_SECONDS = 120;

    /** The pictures that could not be made an answer names at most. */
    private const MAX_FAILED = 50;

    /** @var array<int, string> Every format a thumbnail may be in, whatever the settings say now. */
    private const EXTENSIONS = ['jpg', 'png', 'webp', 'avif'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_regenerate_thumbnails',
            Somcp::t('Regenerate the thumbnails'),
            'Makes the pictures of the shop again, as Regenerate thumbnails of Design > Image Settings: after a '
                . 'size, a format or the theme changed. Name the kind to the merchant and ask once; each call then '
                . 'works about 20 seconds: go on by yourself with the after of the answer until done is true. After '
                . 'a change of theme, products first. The old pictures stay until the new ones are ready; a browser '
                . 'may show them until its cache is emptied. Tell him what failed holds. To replace a picture of a '
                . 'product, use somcp_update_product; to change a size, somcp_update_image_type. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'scope' => [
                        'type' => 'string',
                        'enum' => SomcpToolUpdateThemeImageType::SCOPES,
                        'description' => 'The pictures to make again; manufacturers are the brands.',
                    ],
                    'id_image_type' => [
                        'type' => ['integer', 'null'],
                        'description' => 'One size only, from somcp_list_image_types. Left out, every size made for '
                            . 'these pictures.',
                    ],
                    'missing_only' => [
                        'type' => ['boolean', 'null'],
                        'description' => 'true makes only the files that are not there, enough after a size or a '
                            . 'format was added. false when left out: every file is made again.',
                    ],
                    'after' => [
                        'type' => ['integer', 'null'],
                        'description' => 'The after of the answer before, to go on from there. Left out, from the '
                            . 'start.',
                    ],
                ],
                'required' => ['scope'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The button of the page takes its edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminImages')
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

        $errors = SomcpTool::unknownFields($arguments, ['scope', 'id_image_type', 'missing_only', 'after']);
        // null is a value left out.
        $given = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });

        $scope = is_string($given['scope'] ?? null) ? $given['scope'] : '';
        if (!isset($given['scope'])) {
            $errors[] = 'scope: required - one of ' . implode(', ', SomcpToolUpdateThemeImageType::SCOPES);
        } elseif (!in_array($scope, SomcpToolUpdateThemeImageType::SCOPES, true)) {
            $errors[] = SomcpTool::oneOf('scope', SomcpToolUpdateThemeImageType::SCOPES);
        }

        $size = null;
        if (isset($given['id_image_type'])) {
            $idImageType = SomcpTool::id($given, 'id_image_type');
            $size = $idImageType > 0 ? SomcpToolListImageTypes::size($idImageType) : null;
            if ($idImageType === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_image_type');
            } elseif ($size === null) {
                $errors[] = SomcpTool::notFound('id_image_type', 'image size', $idImageType, 'somcp_list_image_types');
            } elseif (in_array($scope, SomcpToolUpdateThemeImageType::SCOPES, true) && !in_array($scope, $size['scope'], true)) {
                $errors[] = 'id_image_type: ' . $size['name'] . ' is not made for ' . $scope;
            }
        }

        $missingOnly = $given['missing_only'] ?? false;
        if (!is_bool($missingOnly)) {
            $errors[] = 'missing_only: true or false';
        }
        $after = SomcpToolCreateProduct::integer($given['after'] ?? 0);
        if ($after === null || $after < 0) {
            $errors[] = 'after: a whole number, 0 or more - the after of the answer before';
        }

        if ($errors !== []) {
            return SomcpTool::refused('regenerated', $errors);
        }
        $types = $size !== null ? [$size] : array_values(ImageType::getImagesTypes($scope, true) ?: []);
        if ($types === []) {
            return SomcpTool::refused('regenerated', ['scope: the shop has no size made for ' . $scope . ' - see somcp_list_image_types']);
        }

        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < self::REQUEST_SECONDS && function_exists('set_time_limit')) {
            @set_time_limit(self::REQUEST_SECONDS);
        }

        // A module that puts its watermark on a picture may read the employee.
        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($scope, $types, $after, $missingOnly, $idEmployee): array {
            return SomcpTool::json(self::regenerate($scope, $types, (int) $after, (bool) $missingOnly, self::SECONDS, $idEmployee));
        });
    }

    /**
     * Makes the pictures of one kind again for some seconds, and says where
     * it stopped.
     *
     * Public, with the seconds as a parameter, so the test of the shop can
     * stop it after each picture.
     *
     * @param string $scope one of SomcpToolUpdateThemeImageType::SCOPES
     * @param array<int, array<string, mixed>> $types the sizes, with name, width, height and image_fitment
     * @param int $after the identifier to go on from
     * @param bool $missingOnly
     * @param int $seconds at least one picture is made, whatever it says
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    public static function regenerate(string $scope, array $types, int $after, bool $missingOnly, int $seconds, int $idEmployee): array
    {
        $start = microtime(true);
        $formats = SomcpToolCreateProduct::imageFormats();
        $double = SomcpToolGetImageSettings::settings()['high_resolution'] === true;
        $originals = self::originals($scope);
        $waiting = array_filter($originals, static function (int $id) use ($after): bool {
            return $id > $after;
        }, ARRAY_FILTER_USE_KEY);

        $regenerated = 0;
        $files = 0;
        $failed = [];
        $last = $after;
        foreach ($waiting as $id => $idProduct) {
            $reason = '';
            $written = 0;
            foreach (self::sources($scope, $id) as $source => $base) {
                $reason = self::unreadable($source);
                if ($reason === '') {
                    $written += self::make($source, $base, $types, $formats, $double, $missingOnly, $reason);
                }
                if ($reason !== '') {
                    break;
                }
            }
            $files += $written;
            if ($scope === 'products' && $written > 0) {
                try {
                    Hook::exec('actionWatermark', ['id_image' => $id, 'id_product' => $idProduct]);
                } catch (Throwable $e) {
                    $reason = $reason !== '' ? $reason : 'a module could not put its watermark on it';
                }
            }
            if ($reason === '') {
                ++$regenerated;
            } else {
                $failed[] = ($scope === 'products' ? ['id_image' => $id, 'id_product' => $idProduct] : ['id' => $id]) + ['reason' => $reason];
            }
            $last = $id;
            unset($waiting[$id]);
            if (microtime(true) - $start >= $seconds) {
                break;
            }
        }

        $done = $waiting === [];
        if ($done) {
            $files += self::placeholders($scope, $types, $formats, $double, $missingOnly, $failed);
            if ($scope === 'products') {
                // The small pictures of the lists of the back office.
                foreach (glob(_PS_TMP_IMG_DIR_ . 'product_mini_*') ?: [] as $cached) {
                    @unlink($cached);
                }
            }
            SomcpLogger::log('thumbnails_regenerated', SomcpLogger::OUTCOME_SUCCESS, $scope . ', ' . count($originals) . ' pictures', '', $idEmployee);
        }

        $answer = [
            'scope' => $scope,
            'image_types' => array_values(array_unique(array_map(static function (array $type): string {
                return (string) $type['name'];
            }, $types))),
            'regenerated' => $regenerated,
            'files' => $files,
            'done' => $done,
        ];
        if (!$done) {
            $answer += [
                'after' => $last,
                'remaining' => count($waiting),
                'next' => 'Call again with after: ' . $last . ', and the same scope, id_image_type and missing_only, until done is true.',
            ];
        }
        $answer['failed'] = array_slice($failed, 0, self::MAX_FAILED);
        if (count($failed) > self::MAX_FAILED) {
            $answer['failed_count'] = count($failed);
        }
        $warnings = [];
        if ($after === 0 && !$missingOnly) {
            $warnings[] = 'A picture put by hand in place of a thumbnail is replaced.';
        }
        if (SomcpToolCreateImageType::sharedByShops()) {
            $warnings[] = 'The pictures are shared by every shop.';
        }
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return $answer;
    }

    /**
     * The folder of one kind of picture.
     *
     * @param string $scope
     *
     * @return string
     */
    private static function folder(string $scope): string
    {
        $folders = [
            'products' => _PS_PRODUCT_IMG_DIR_,
            'categories' => _PS_CAT_IMG_DIR_,
            'manufacturers' => _PS_MANU_IMG_DIR_,
            'suppliers' => _PS_SUPP_IMG_DIR_,
            'stores' => _PS_STORE_IMG_DIR_,
        ];

        return $folders[$scope];
    }

    /**
     * The pictures of one kind, by identifier: the rows of the images for the
     * products, the files of the folder for the others, which have no table.
     *
     * @param string $scope
     *
     * @return array<int, int> the product of each image, 0 for the other kinds
     */
    private static function originals(string $scope): array
    {
        $originals = [];
        if ($scope === 'products') {
            $rows = Db::getInstance()->executeS('SELECT `id_image`, `id_product` FROM `' . _DB_PREFIX_ . 'image` ORDER BY `id_image` ASC');
            foreach ($rows ?: [] as $row) {
                $originals[(int) $row['id_image']] = (int) $row['id_product'];
            }

            return $originals;
        }

        // A category of PrestaShop 9 may have a thumbnail and no cover.
        $name = $scope === 'categories' && SomcpToolCreateCategory::thumbnailRemovable() ? '/^(\d+)(?:_thumb)?\.jpg$/' : '/^(\d+)\.jpg$/';
        foreach (scandir(self::folder($scope)) ?: [] as $file) {
            if (preg_match($name, $file, $found) === 1 && (int) $found[1] > 0) {
                $originals[(int) $found[1]] = 0;
            }
        }
        ksort($originals);

        return $originals;
    }

    /**
     * The files one picture is made from, each with the path its thumbnails
     * start with.
     *
     * @param string $scope
     * @param int $id
     *
     * @return array<string, string>
     */
    private static function sources(string $scope, int $id): array
    {
        $path = self::folder($scope) . ($scope === 'products' ? Image::getImgFolderStatic($id) : '') . $id;
        if ($scope !== 'categories' || !SomcpToolCreateCategory::thumbnailRemovable()) {
            return [$path . '.jpg' => $path];
        }
        // PrestaShop 9 makes every size of the thumbnail too, under its own name.
        $sources = [];
        foreach ([$path, $path . '_thumb'] as $base) {
            if (is_file($base . '.jpg')) {
                $sources[$base . '.jpg'] = $base;
            }
        }

        return $sources;
    }

    /**
     * Why an original cannot be made into thumbnails, or ''.
     *
     * @param string $source
     *
     * @return string
     */
    private static function unreadable(string $source): string
    {
        if (!is_file($source)) {
            return 'the original is missing';
        }
        if ((int) filesize($source) === 0) {
            return 'the original is empty';
        }

        return is_array(@getimagesize($source)) ? '' : 'the original cannot be read as a picture';
    }

    /**
     * Every thumbnail of one original, then the files of these sizes in a
     * format the shop no longer makes taken out, once the others are there.
     *
     * @param string $source
     * @param string $base the path the thumbnails start with
     * @param array<int, array<string, mixed>> $types
     * @param array<int, string> $formats
     * @param bool $double whether the shop makes the high resolution pictures of PrestaShop 8.0
     * @param bool $missingOnly
     * @param string $reason why a file could not be made, '' otherwise
     *
     * @return int how many files were written
     */
    private static function make(string $source, string $base, array $types, array $formats, bool $double, bool $missingOnly, string &$reason): int
    {
        $written = 0;
        $wanted = [];
        foreach ($types as $type) {
            $name = stripslashes((string) $type['name']);
            $from = self::sourceOf($source, $base, $name);
            foreach ($formats as $format) {
                foreach ($double && $format === 'jpg' ? [1, 2] : [1] as $scale) {
                    $end = '-' . $name . ($scale === 2 ? '2x' : '') . '.';
                    $target = $base . $end . $format;
                    $wanted[$target] = true;
                    if ($missingOnly && is_file($target)) {
                        continue;
                    }
                    // Beside its place, then over the old one: the shop shows
                    // the old picture until the new one is whole. The same
                    // name each time, so a call cut short leaves one file at
                    // most, which the next one writes over.
                    $draft = $base . $end . 'somcp.' . $format;
                    try {
                        $made = SomcpToolCreateProduct::thumbnail($from, $draft, $type, $format, $scale) && is_file($draft) && rename($draft, $target);
                    } catch (Throwable $e) {
                        $made = false;
                    }
                    if ($made) {
                        ++$written;
                        continue;
                    }
                    if (is_file($draft)) {
                        @unlink($draft);
                    }
                    $reason = $reason !== '' ? $reason : 'the shop could not make ' . basename($target);
                }
            }
        }
        if ($missingOnly || $reason !== '') {
            return $written;
        }

        foreach ($types as $type) {
            foreach (['', '2x'] as $scale) {
                foreach (self::EXTENSIONS as $extension) {
                    $old = $base . '-' . stripslashes((string) $type['name']) . $scale . '.' . $extension;
                    if (!isset($wanted[$old]) && is_file($old)) {
                        @unlink($old);
                    }
                }
            }
        }

        return $written;
    }

    /**
     * The file one size is made from: the original, except the medium size
     * of a category of PrestaShop 8, made from its thumbnail when it has one.
     *
     * @param string $source
     * @param string $base
     * @param string $name the name of the size
     *
     * @return string
     */
    private static function sourceOf(string $source, string $base, string $name): string
    {
        $thumbnail = $base . '_thumb.jpg';
        if (strpos($base, _PS_CAT_IMG_DIR_) === 0 && !SomcpToolCreateCategory::thumbnailRemovable()
            && $name === (string) ImageType::getFormattedName('medium') && self::unreadable($thumbnail) === '') {
            return $thumbnail;
        }

        return $source;
    }

    /**
     * The pictures shown when there is none, one for each language.
     *
     * @param string $scope
     * @param array<int, array<string, mixed>> $types
     * @param array<int, string> $formats
     * @param bool $double
     * @param bool $missingOnly
     * @param array<int, array<string, mixed>> $failed what could not be made, added to
     *
     * @return int how many files were written
     */
    private static function placeholders(string $scope, array $types, array $formats, bool $double, bool $missingOnly, array &$failed): int
    {
        $folder = self::folder($scope);
        $default = (string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT'));
        $files = 0;
        foreach (Language::getLanguages(false) as $language) {
            $iso = (string) $language['iso_code'];
            $reason = 'there is no picture to make it from';
            // Those of the folder, then the ones each version falls back on.
            foreach ([$folder . $iso . '.jpg', $folder . $default . '.jpg', _PS_PRODUCT_IMG_DIR_ . $default . '.jpg', _PS_IMG_DIR_ . 'noimageavailable.jpg'] as $source) {
                if (self::unreadable($source) === '') {
                    $reason = '';
                    $files += self::make($source, $folder . $iso . '-default', $types, $formats, $double, $missingOnly, $reason);
                    break;
                }
            }
            if ($reason !== '') {
                $failed[] = ['no_picture' => $iso, 'reason' => $reason];
            }
        }

        return $files;
    }
}

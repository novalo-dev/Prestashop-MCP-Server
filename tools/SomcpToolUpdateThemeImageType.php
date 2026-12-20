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
 * somcp_update_theme_image_type - sets one image size a child theme of
 * Classic or Hummingbird brings when it is enabled: one entry of
 * global_settings.image_types of its config/theme.yml.
 *
 * The back office has no screen for what a theme declares: an integrator
 * edits theme.yml by hand. The sizes the shop uses now are those of
 * Design > Image Settings, which this tool does not change: enabling the
 * theme writes its sizes there, and the thumbnails are then regenerated.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of a child theme, the reading and the writing of its configuration
// and the answers of a write of a theme are theirs.
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';

class SomcpToolUpdateThemeImageType
{
    /** When a size written here reaches the shop, and what is left to do then. */
    private const APPLIES = 'when the theme is enabled with somcp_use_theme, then make the pictures again with somcp_regenerate_thumbnails';

    /** @var array<int, string> the path of the block in a theme's configuration */
    private const BLOCK = ['global_settings', 'image_types'];

    /**
     * @var array<int, string> the kinds of pictures a size is made for, the columns of image_type. Public: the tools
     *                         of the sizes of the shop answer and take the same words.
     */
    public const SCOPES = ['products', 'categories', 'manufacturers', 'suppliers', 'stores'];

    /** @var array<int, string> how a picture fits its size, read by PrestaShop 9.2 and later. Public, as the kinds. */
    public const FITMENTS = ['fit', 'crop', 'bound'];

    /** The bounds of a width or a height, those of the form of Design > Image Settings. */
    private const MIN_PX = 1;
    private const MAX_PX = 9999;

    /** What a width or a height is refused with, public as pixels() is. */
    public const PIXELS = 'a whole number from ' . self::MIN_PX . ' to ' . self::MAX_PX;

    /** What a name is refused with, public as validName() is. */
    public const NAMED = 'letters, digits, spaces, - and _ only';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_image_type',
            Somcp::t('Set an image size of a child theme'),
            'Sets one image size a child theme of Classic or Hummingbird brings when it is enabled: its width, its '
                . 'height and the pictures it is made for; remove takes it out. Applies when the theme is enabled; the '
                . 'pictures are then made again with somcp_regenerate_thumbnails. On PrestaShop 8 and from 9.2, enabling '
                . 'replaces every size of the shop by the theme\'s: one the merchant added there and the theme does not '
                . 'declare is lost (replaces_shop_sizes). Read the list first with somcp_get_theme_config, and have the '
                . 'merchant confirm a removal.',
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
                        'description' => 'The size, as somcp_get_theme_config answers image_types[].name, or a new '
                            . 'name: letters, digits, spaces, - and _, 64 at most.',
                    ],
                    'width' => [
                        'type' => 'integer',
                        'description' => 'Pixels, 1 to 9999. Required for a new size, kept when left out.',
                    ],
                    'height' => [
                        'type' => 'integer',
                        'description' => 'Pixels, 1 to 9999. Required for a new size, kept when left out.',
                    ],
                    'scope' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'enum' => self::SCOPES],
                        'description' => 'The pictures the size is made for, each once. Required for a new size, '
                            . 'kept when left out.',
                    ],
                    'image_fitment' => [
                        'type' => ['string', 'null'],
                        'enum' => array_merge(self::FITMENTS, [null]),
                        'description' => 'How a picture fits the size: fit (fill the rest with empty space), crop or '
                            . 'bound (keep the ratio). Read by PrestaShop 9.2 and later only.',
                    ],
                    'remove' => [
                        'type' => 'boolean',
                        'description' => 'true takes the size out of the theme. Not with a size, and never one of '
                            . 'the six PrestaShop requires.',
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'name', 'width', 'height', 'scope', 'image_fitment', 'remove']);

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
        $types = $declared !== null ? $declared->get(implode('.', self::BLOCK), []) : [];
        $types = is_array($types) ? $types : [];

        $size = null;
        $given = $arguments['name'] ?? null;
        if ($given === null) {
            $errors[] = 'name: required - the name of the size, as somcp_get_theme_config answers image_types[].name';
        } elseif (!self::validName($given)) {
            $errors[] = 'name: ' . self::NAMED;
        } else {
            $size = $given;
        }
        // The entry of the file, as written, when the theme has the size.
        $current = $size !== null && is_array($types[$size] ?? null) ? $types[$size] : null;

        $remove = false;
        if (array_key_exists('remove', $arguments) && $arguments['remove'] !== null) {
            if (!is_bool($arguments['remove'])) {
                $errors[] = 'remove: true or false';
            } else {
                $remove = $arguments['remove'];
            }
        }
        // null is a value left out: the read answers it for a size without
        // image_fitment, and it is given back as read.
        $has = static function (string $field) use ($arguments): bool {
            return array_key_exists($field, $arguments) && $arguments[$field] !== null;
        };
        $sized = $has('width') || $has('height') || $has('scope') || $has('image_fitment');

        $entry = $current ?? [];
        if ($remove) {
            if ($sized) {
                $errors[] = 'remove: give the size or remove, not both';
            }
            if ($size !== null && in_array($size, self::required(), true)) {
                $errors[] = 'remove: ' . $size . ' is required by PrestaShop to enable a theme';
            } elseif ($size !== null && $declared !== null && $current === null) {
                $errors[] = 'remove: the theme has no size ' . $size;
            }
        } else {
            foreach (['width', 'height'] as $side) {
                if ($has($side)) {
                    $pixels = self::pixels($arguments[$side]);
                    if ($pixels === null) {
                        $errors[] = $side . ': ' . self::PIXELS;
                    } else {
                        $entry[$side] = $pixels;
                    }
                } elseif ($current === null) {
                    $errors[] = $side . ': required for a new size - ' . self::PIXELS;
                }
            }
            if ($has('scope')) {
                $scope = self::scope($arguments['scope'], $errors);
                if ($scope !== null) {
                    $entry['scope'] = $scope;
                }
            } elseif ($current === null) {
                $errors[] = 'scope: required for a new size - among ' . implode(', ', self::SCOPES);
            }
            // Written only when given, or when the file already holds one.
            if ($has('image_fitment')) {
                if (!in_array($arguments['image_fitment'], self::FITMENTS, true)) {
                    $errors[] = 'image_fitment: one of ' . implode(', ', self::FITMENTS);
                } else {
                    $entry['image_fitment'] = $arguments['image_fitment'];
                }
            }
        }

        if ($errors !== [] || $theme === null || $declared === null || $size === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        $previous = $current !== null ? self::read($size, $current) : null;
        $base = [
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'name' => $size,
        ];
        // Compared as the read answers them, so an entry of the read given
        // back as it was writes nothing.
        if (!$remove && $previous !== null && self::read($size, $entry) == $previous) {
            return SomcpTool::json(['changed' => false] + $base + [
                'entry' => $previous,
                'reason' => 'The theme already declares this size.',
            ]);
        }

        if (!SomcpToolGetThemeConfig::writeBlock($dir, $name, array_merge(self::BLOCK, [$size]), $remove ? null : $entry)) {
            return SomcpToolGetThemeConfig::failed($idEmployee);
        }
        SomcpLogger::log('theme_image_type_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $size . ' '
            . ($remove ? 'removed' : 'set'), '', $idEmployee);

        $answer = ['changed' => true] + $base + [
            'previous' => $previous,
            'entry' => $remove ? null : self::read($size, $entry),
            'applies' => self::APPLIES,
            'replaces_shop_sizes' => self::replacesShopSizes(),
        ];
        $warning = SomcpToolUpdateThemeCss::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The sizes without which the core does not enable a theme, by its own
     * list (ThemeValidator): they are never taken out here.
     *
     * @return array<int, string>
     */
    private static function required(): array
    {
        $prefix = implode('.', self::BLOCK) . '.';
        $names = [];
        foreach (SomcpToolGetThemeConfig::requiredProperties() as $property) {
            if (strpos($property, $prefix) === 0) {
                $names[] = substr($property, strlen($prefix));
            }
        }

        return $names;
    }

    /**
     * Whether a value can name a size, by the rule of the core and the size
     * of the column. Public: a size of the shop is named by the same rule.
     *
     * @param mixed $given
     *
     * @return bool
     */
    public static function validName($given): bool
    {
        return is_string($given) && $given !== '' && strlen($given) <= 64 && Validate::isImageTypeName($given);
    }

    /**
     * A width or a height, null when it is not a whole number of the form's
     * bounds. A number written as text is taken: a file edited by hand may
     * hold one, and the read gives it back as it is. Public: a size of the
     * shop has the same bounds.
     *
     * @param mixed $value
     *
     * @return int|null
     */
    public static function pixels($value): ?int
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= self::MIN_PX && $value <= self::MAX_PX ? $value : null;
    }

    /**
     * The kinds of pictures given, each once, or null with the reason in
     * $errors. Public: a size of the shop is made for the same kinds.
     *
     * @param mixed $given
     * @param array<int, string> $errors
     *
     * @return array<int, string>|null
     */
    public static function scope($given, array &$errors): ?array
    {
        if (!is_array($given) || !array_is_list($given)) {
            $errors[] = 'scope: a list among ' . implode(', ', self::SCOPES);

            return null;
        }
        $scope = [];
        $valid = true;
        foreach ($given as $i => $kind) {
            if (!is_string($kind) || !in_array($kind, self::SCOPES, true) || in_array($kind, $scope, true)) {
                $errors[] = 'scope[' . $i . ']: one of ' . implode(', ', self::SCOPES) . ', each once';
                $valid = false;
                continue;
            }
            $scope[] = $kind;
        }

        return $valid ? $scope : null;
    }

    /**
     * An entry of the file in the shape somcp_get_theme_config answers one
     * in image_types, to answer it and to compare two of them.
     *
     * @param string $name
     * @param array<string, mixed> $entry
     *
     * @return array{name: string, width: mixed, height: mixed, scope: array<int, mixed>, image_fitment: mixed}
     */
    private static function read(string $name, array $entry): array
    {
        return [
            'name' => $name,
            'width' => $entry['width'] ?? null,
            'height' => $entry['height'] ?? null,
            'scope' => is_array($entry['scope'] ?? null) ? array_values($entry['scope']) : [],
            'image_fitment' => $entry['image_fitment'] ?? null,
        ];
    }

    /**
     * Whether enabling a theme replaces every size of Design > Image
     * Settings by the theme's: the table is emptied first, unless the sizes
     * are kept by theme. Public: a size added to the shop is lost that way.
     *
     * @return bool
     */
    public static function replacesShopSizes(): bool
    {
        return !self::themed();
    }

    /**
     * Whether the shop keeps its image sizes by theme, in a column only some
     * versions of PrestaShop have. Asked of the table, never of the version:
     * the column came and went between two releases.
     *
     * @return bool
     */
    public static function themed(): bool
    {
        return (bool) Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'image_type` LIKE \'theme_name\'');
    }
}

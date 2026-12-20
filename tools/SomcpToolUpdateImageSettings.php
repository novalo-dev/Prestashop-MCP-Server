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
 * somcp_update_image_settings - the card Images generation options of Design >
 * Image Settings, as its Save, for the fields given only.
 *
 * Read, compared and answered with the reading of somcp_get_image_settings.
 * The page leaves one thing unsaid, which is answered: the pictures already
 * on the shop stay as they are until they are made again.
 *
 * The other settings tools write for the shop of the token. Here the pictures
 * are the same files for every shop, and two shops with two formats would
 * make each other's pictures again: a setting is written where it is read
 * from, for all shops unless this shop or its group has a value of its own.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// read compared with, the numbers and the word on the other shops are theirs.
require_once __DIR__ . '/SomcpToolGetImageSettings.php';
require_once __DIR__ . '/SomcpToolCreateImageType.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateImageSettings
{
    /** @var array<string, string> The setting PrestaShop keeps each field in, in the order of the read. */
    private const KEYS = [
        'formats' => 'PS_IMAGE_FORMAT',
        'base_format' => 'PS_IMAGE_QUALITY',
        'jpeg_compression' => 'PS_JPEG_QUALITY',
        'png_compression' => 'PS_PNG_QUALITY',
        'webp_compression' => 'PS_WEBP_QUALITY',
        'avif_compression' => 'PS_AVIF_QUALITY',
        'generation_method' => 'PS_IMAGE_GENERATION_METHOD',
        'customization_max_bytes' => 'PS_PRODUCT_PICTURE_MAX_SIZE',
        'customization_width' => 'PS_PRODUCT_PICTURE_WIDTH',
        'customization_height' => 'PS_PRODUCT_PICTURE_HEIGHT',
        'high_resolution' => 'PS_HIGHT_DPI',
    ];

    /** @var array<int, string> What the server and the shop work out: accepted when given back unchanged. */
    private const COMPUTED = ['avif_available', 'shared_by_shops'];

    /** @var array<int, string> The formats the page offers; the JPEG is made whatever is given. */
    private const FORMATS = ['jpg', 'webp', 'avif'];

    /** @var array<string, int> The compressions, with the highest value the page takes. */
    private const COMPRESSIONS = ['jpeg_compression' => 100, 'png_compression' => 9, 'webp_compression' => 100, 'avif_compression' => 100];

    /** @var array<int, string> The fields of the pictures customers send: no picture of the shop depends on them. */
    private const CUSTOMIZATION = ['customization_max_bytes', 'customization_width', 'customization_height'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $compression = static function (string $label, int $max, string $more = ''): array {
            return [
                'type' => ['integer', 'null'],
                'description' => $label . ': 0 to ' . $max . ', ' . ($max === 9 ? '9 the smallest file, with no loss' : '100 the best quality and the largest file') . '.' . $more,
            ];
        };
        $asRead = [
            'type' => ['boolean', 'null'],
            'description' => 'Only as somcp_get_image_settings answers it, unchanged.',
        ];

        return new SomcpTool(
            'somcp_update_image_settings',
            Somcp::t('Change the image settings'),
            'Changes the card Images generation options of Design > Image Settings, for the fields given only: the '
                . 'formats the shop makes its pictures in, the base format, each compression, the side the '
                . 'thumbnails are worked out from, and the pictures a customer sends to customize a product. Read '
                . 'somcp_get_image_settings first, show the merchant the change and ask before calling; its answer '
                . 'given back changes nothing. The pictures already on the shop stay as they are until they are '
                . 'made again: tell him each sentence of warning. For the sizes, use somcp_update_image_type. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'formats' => [
                        'type' => ['array', 'null'],
                        'items' => ['type' => 'string'],
                        'description' => 'Image formats to generate, PrestaShop 8.1 and later only: any of jpg, webp, avif, '
                            . 'the whole list. jpg is always kept. avif only when avif_available is true.',
                    ],
                    'base_format' => [
                        'type' => ['string', 'null'],
                        'description' => 'Base format: jpg, png (PNG only for a picture that is one) or png_all (PNG for '
                            . 'all). Also webp and webp_all where formats is null.',
                    ],
                    'jpeg_compression' => $compression('JPEG compression', 100),
                    'png_compression' => $compression('PNG compression', 9),
                    'webp_compression' => $compression('WebP compression', 100),
                    'avif_compression' => $compression('AVIF compression', 100, ' PrestaShop 8.1 and later only.'),
                    'generation_method' => [
                        'type' => ['string', 'null'],
                        'description' => 'Generate images based on one side of the source image: automatic (the longest '
                            . 'side), width or height.',
                    ],
                    'customization_max_bytes' => [
                        'type' => ['integer', 'null'],
                        'description' => 'Maximum file size of product customization pictures, in bytes.',
                    ],
                    'customization_width' => [
                        'type' => ['integer', 'null'],
                        'description' => 'Product picture width, in pixels, for the pictures customers send.',
                    ],
                    'customization_height' => [
                        'type' => ['integer', 'null'],
                        'description' => 'Product picture height, in pixels, for the pictures customers send.',
                    ],
                    'high_resolution' => [
                        'type' => ['boolean', 'null'],
                        'description' => 'Generate high resolution images, where formats is null only: true or false.',
                    ],
                    'avif_available' => $asRead,
                    'shared_by_shops' => $asRead,
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save of this card takes the edit right of the page.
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

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(array_keys(self::KEYS), self::COMPUTED));
        // A field the shop does not have is read as null, so null is a value left out.
        $given = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });
        $current = SomcpToolGetImageSettings::settings();
        foreach (self::COMPUTED as $field) {
            if (isset($given[$field]) && $given[$field] !== $current[$field]) {
                $errors[] = $field . ': worked out by the shop, so it is not written here - give it back as read or leave it out';
            }
        }
        if (array_intersect_key($given, self::KEYS) === []) {
            $errors[] = 'give at least one setting to change';
        }

        $changes = [];
        foreach (array_keys(self::KEYS) as $field) {
            if (!isset($given[$field])) {
                continue;
            }
            $new = self::value($field, $given[$field], $current, $errors);
            if ($new !== null && $new !== $current[$field]) {
                $changes[] = ['field' => $field, 'old' => $current[$field], 'new' => $new];
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The image settings already hold every value given. Nothing was written.',
                'settings' => $current,
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($changes, $idEmployee): array {
            return self::apply($changes, $idEmployee);
        });
    }

    /**
     * The value of one field as the read answers it, or null when it is
     * refused, the reason then added to $errors.
     *
     * What the shop has now always passes, even out of the limits of the
     * page: the read is given back whole, and is no change.
     *
     * @param string $field
     * @param mixed $given
     * @param array<string, mixed> $current the read
     * @param array<int, string> $errors
     *
     * @return array<int, string>|string|int|bool|null
     */
    private static function value(string $field, $given, array $current, array &$errors)
    {
        if ($current[$field] === null) {
            $things = [
                'formats' => 'choice of image formats',
                'avif_compression' => 'AVIF compression',
                'high_resolution' => 'high resolution pictures',
            ];
            $errors[] = SomcpTool::notOnThisVersion($field, $things[$field] ?? $field);

            return null;
        }

        if ($field === 'formats') {
            return self::formats($given, $current, $errors);
        }
        if ($field === 'high_resolution') {
            if (!is_bool($given)) {
                $errors[] = 'high_resolution: true or false';

                return null;
            }

            return $given;
        }
        if ($field === 'base_format' || $field === 'generation_method') {
            $accepted = $field === 'base_format'
                ? array_merge(['jpg', 'png', 'png_all'], $current['formats'] === null ? ['webp', 'webp_all'] : [])
                : array_values(SomcpToolGetImageSettings::GENERATION_METHODS);
            if ($given !== $current[$field] && !in_array($given, $accepted, true)) {
                $errors[] = SomcpTool::oneOf($field, $accepted);

                return null;
            }

            return (string) $given;
        }

        $number = SomcpToolCreateProduct::integer($given);
        if ($number !== null && $number === $current[$field]) {
            return $number;
        }
        $max = self::COMPRESSIONS[$field] ?? null;
        if ($max !== null && ($number === null || $number < 0 || $number > $max)) {
            $errors[] = $field . ': a whole number from 0 to ' . $max;

            return null;
        }
        // The page takes 0 for these, which makes a picture with no size.
        if ($max === null && ($number === null || $number < 1)) {
            $errors[] = $field . ': a whole number, 1 or more';

            return null;
        }

        return $number;
    }

    /**
     * The formats given, in the order the shop has them then the one of the
     * page, the JPEG first whether it was given or not, as the page stores it.
     *
     * @param mixed $given
     * @param array<string, mixed> $current the read
     * @param array<int, string> $errors
     *
     * @return array<int, string>|null
     */
    private static function formats($given, array $current, array &$errors): ?array
    {
        $now = (array) $current['formats'];
        // PNG is a format the shop may have kept and the page no longer offers.
        $accepted = array_values(array_unique(array_merge($now, self::FORMATS)));
        $names = is_array($given) ? array_values($given) : [];
        if (!is_array($given) || array_filter($names, 'is_string') !== $names
            || array_diff($names, $accepted) !== [] || count(array_unique($names)) !== count($names)) {
            $errors[] = 'formats: a list of ' . implode(', ', self::FORMATS) . ', each once';

            return null;
        }
        if (in_array('avif', $names, true) && !in_array('avif', $now, true) && $current['avif_available'] !== true) {
            $errors[] = 'formats: this server cannot make AVIF pictures';

            return null;
        }

        return array_values(array_intersect($accepted, array_merge(['jpg'], $names)));
    }

    /**
     * Writes each change where the shop reads it from, and answers with what
     * was stored.
     *
     * @param array<int, array{field: string, old: mixed, new: mixed}> $changes
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(array $changes, int $idEmployee): array
    {
        $fields = implode(', ', array_column($changes, 'field'));
        $forAll = false;
        $done = true;
        try {
            foreach ($changes as $change) {
                $key = self::KEYS[$change['field']];
                [$idShopGroup, $idShop] = self::level($key);
                $forAll = $forAll || ($idShopGroup === 0 && $idShop === 0);
                if (!Configuration::updateValue($key, self::stored($change['field'], $change['new']), false, $idShopGroup, $idShop)) {
                    $done = false;
                }
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('image_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'image settings: ' . $fields, '', $idEmployee);

            return SomcpTool::text(
                'The image settings could not all be changed. Read them with somcp_get_image_settings before calling again.',
                true
            );
        }
        SomcpLogger::log('image_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'image settings: ' . $fields, '', $idEmployee);

        $answer = [
            'changed' => true,
            'changes' => $changes,
            // Read back rather than echoed from the arguments.
            'settings' => SomcpToolGetImageSettings::settings(),
        ];
        $warnings = self::warnings($changes, $forAll);
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * The level a setting is read from: this shop, its group, or all shops.
     * Written for all shops, a value this shop has of its own would go on
     * hiding the new one.
     *
     * @param string $key
     *
     * @return array{0: int, 1: int} the group and the shop, 0 and 0 for all shops
     */
    private static function level(string $key): array
    {
        // Without multistore, PrestaShop reads the value of all shops alone.
        if (!Shop::isFeatureActive()) {
            return [0, 0];
        }
        $idShop = Somcp::currentShopId();
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        if (Configuration::hasKey($key, null, null, $idShop)) {
            return [$idShopGroup, $idShop];
        }

        return Configuration::hasKey($key, null, $idShopGroup) ? [$idShopGroup, 0] : [0, 0];
    }

    /**
     * A value as the page stores it.
     *
     * @param string $field
     * @param mixed $value as the read answers it
     *
     * @return string|int
     */
    private static function stored(string $field, $value)
    {
        if (is_array($value)) {
            return implode(',', $value);
        }
        if ($field === 'generation_method') {
            return (int) array_search($value, SomcpToolGetImageSettings::GENERATION_METHODS, true);
        }

        return is_string($value) ? $value : (int) $value;
    }

    /**
     * What the merchant has to know of a change the page says nothing about.
     *
     * @param array<int, array{field: string, old: mixed, new: mixed}> $changes
     * @param bool $forAll whether a setting was written for all shops
     *
     * @return array<int, string>
     */
    private static function warnings(array $changes, bool $forAll): array
    {
        $new = array_column($changes, 'new', 'field');
        $old = array_column($changes, 'old', 'field');
        $warnings = [];
        if (array_diff(array_keys($new), self::CUSTOMIZATION) !== []) {
            $warnings[] = 'The pictures already on the shop stay as they are: make them again with Regenerate thumbnails on Design > Image Settings.';
        }
        if (array_diff((array) ($new['formats'] ?? []), (array) ($old['formats'] ?? [])) !== []) {
            $warnings[] = 'Each format adds a file for every size of every picture.';
        }
        if (($new['base_format'] ?? null) === 'png_all') {
            $warnings[] = 'Photographs weigh much more as PNG.';
        }
        $most = (int) Tools::getMaxUploadSize();
        if ($most > 0 && (int) ($new['customization_max_bytes'] ?? 0) > $most) {
            $warnings[] = 'The server takes ' . $most . ' bytes at most in one upload.';
        }
        if ($forAll && SomcpToolCreateImageType::sharedByShops()) {
            $warnings[] = 'The settings are shared by every shop.';
        }

        return $warnings;
    }
}

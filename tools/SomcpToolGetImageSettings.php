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
 * somcp_get_image_settings - the card Images generation options of Design >
 * Image Settings: the formats the shop makes its pictures in, their
 * compression, and what a customer may send to customize a product.
 *
 * The page changed in PrestaShop 8.1: the formats are a setting of their own
 * since then, and the high resolution pictures are gone. Which of the two a
 * shop has is asked of the class that came with the formats, never of the
 * version, and a field the page does not have is null rather than left out.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// formats of a picture and the word on the other shops are theirs.
require_once __DIR__ . '/SomcpToolCreateImageType.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolGetImageSettings
{
    /**
     * @var array<int, string> the words of the side the thumbnails are worked out from, by the code
     *                         PS_IMAGE_GENERATION_METHOD keeps
     */
    public const GENERATION_METHODS = [0 => 'automatic', 1 => 'width', 2 => 'height'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_image_settings',
            Somcp::t('Read the image settings'),
            'Reads the card Images generation options of Design > Image Settings: the formats the shop makes its '
                . 'pictures in, the base format, the compression of each format, the side the thumbnails are worked '
                . 'out from, and the weight and size of the pictures a customer sends to customize a product. '
                . 'avif_available says whether this server can make AVIF pictures. A field this version of '
                . 'PrestaShop does not have is null. The sizes are in somcp_list_image_types. Read only.',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminImages')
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
        $problems = SomcpTool::unknownFields($arguments, []);
        if ($problems !== []) {
            return SomcpTool::refused('read', $problems);
        }

        return SomcpTool::json(self::settings());
    }

    /**
     * The card as the shop has it, a field its version does not have null.
     *
     * Public so the tool that changes these options compares with and answers
     * with this very reading, rather than a second shape that could drift.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        $idShop = Somcp::currentShopId();
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $read = static function (string $key, int $unset = 0) use ($idShop, $idShopGroup): int {
            $value = Configuration::get($key, null, $idShopGroup, $idShop);

            // Never saved is not 0: ImageManager then takes a value of its own.
            return $value === false || $value === '' ? $unset : (int) $value;
        };
        // The class the formats came with, as imageFormats() asks it.
        $hasFormats = class_exists('PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration');
        $base = (string) Configuration::get('PS_IMAGE_QUALITY', null, $idShopGroup, $idShop);

        return [
            'formats' => $hasFormats ? SomcpToolCreateProduct::imageFormats() : null,
            'base_format' => $base !== '' ? $base : 'jpg',
            'jpeg_compression' => $read('PS_JPEG_QUALITY', 90),
            'png_compression' => $read('PS_PNG_QUALITY', 7),
            'webp_compression' => $read('PS_WEBP_QUALITY', 80),
            'avif_compression' => $hasFormats ? $read('PS_AVIF_QUALITY', 90) : null,
            'generation_method' => self::GENERATION_METHODS[$read('PS_IMAGE_GENERATION_METHOD')] ?? self::GENERATION_METHODS[0],
            'customization_max_bytes' => $read('PS_PRODUCT_PICTURE_MAX_SIZE'),
            'customization_width' => $read('PS_PRODUCT_PICTURE_WIDTH'),
            'customization_height' => $read('PS_PRODUCT_PICTURE_HEIGHT'),
            'high_resolution' => $hasFormats ? null : $read('PS_HIGHT_DPI') === 1,
            'avif_available' => $hasFormats ? self::avifAvailable() : null,
            'shared_by_shops' => SomcpToolCreateImageType::sharedByShops(),
        ];
    }

    /**
     * Whether this server makes AVIF pictures. The function may be there with
     * a GD built without the encoder, so one picture of a pixel is made, in
     * memory: AvifExtensionChecker writes a file in the current folder to know.
     *
     * @return bool
     */
    private static function avifAvailable(): bool
    {
        if (!function_exists('imageavif') || !function_exists('imagecreatetruecolor')) {
            return false;
        }
        // What GD says of a missing encoder is the answer, not an error of the call.
        set_error_handler(static function (): bool {
            return true;
        });
        ob_start();
        try {
            $picture = imagecreatetruecolor(1, 1);
            $made = $picture !== false && imageavif($picture);
        } catch (Throwable $e) {
            $made = false;
        } finally {
            $written = (string) ob_get_clean();
            restore_error_handler();
        }

        return $made && $written !== '';
    }
}

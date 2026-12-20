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
 * somcp_upload_marketing_image - puts a picture on the shop for the marketing
 * e-mails: a banner, a photo, and answers the address to give to an image
 * block of somcp_send_marketing_email.
 *
 * Mail software loads the pictures of a message when it is opened. From
 * another site, that site would learn who opened the message: a picture of a
 * marketing e-mail is always served by the shop itself. The picture is put
 * there once, and the same address goes in the message of every customer.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in:
// fetching a file as the employee who deposited it is that tool's.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUploadMarketingImage
{
    /** The largest picture taken: an e-mail is read on a phone. */
    private const IMAGE_MAX_BYTES = 2097152;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_upload_marketing_image',
            Somcp::t('Put a picture on the shop for the marketing e-mails'),
            'Puts a picture on the shop for the marketing e-mails - a banner, a photo - from its address or from a '
                . 'file deposited with somcp_upload_file, and answers url: the address to give to an image block of '
                . 'somcp_send_marketing_email. Put it once, then give the same url in the message of every customer. '
                . 'It is kept under img/cms and stays for good, since a message already sent keeps showing it. A '
                . 'picture already on the shop, as the image of a product, needs no call: give its address.',
            [
                'type' => 'object',
                'properties' => [
                    'image' => SomcpUpload::schema('Merchant. The picture.', 'the picture', self::imageRule()),
                ],
                'required' => ['image'],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_WRITE],
            [self::class, 'handle'],
            // The pictures of a message are part of writing to customers:
            // the right somcp_send_marketing_email asks.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminCustomers'),
            files: ['image' => self::imageRule()]
        ))->reachesOutside();
    }

    /**
     * What the picture takes, said by its schema and checked when a file comes in.
     *
     * @return array{accept: string|array<int, string>, bytes: int|callable(): int, url: bool}
     */
    private static function imageRule(): array
    {
        return SomcpUpload::rule(SomcpUpload::IMAGES, self::IMAGE_MAX_BYTES);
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
        $idShop = Somcp::currentShopId();

        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where no file is added. Nothing was created.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['image']);
        $source = null;
        if (!array_key_exists('image', $arguments) || $arguments['image'] === null) {
            $errors[] = 'image: required - the public https address of the picture (url), or the upload_ref of a file on the shop';
        } else {
            $source = SomcpUpload::argument($arguments, 'image', $errors, 'picture');
        }
        if ($errors !== [] || $source === null) {
            return SomcpTool::refused('created', $errors);
        }

        $file = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        if ($file === false) {
            return SomcpTool::refused('created', ['image: the shop has no room to receive it']);
        }
        try {
            // Fetched as the account behind the token: a file it deposited is
            // only found for the employee who deposited it.
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($source, $file, $idShop, $idEmployee): array {
                try {
                    $refusal = SomcpUpload::receive($source, $file, self::IMAGE_MAX_BYTES);
                    if ($refusal === '') {
                        $refusal = SomcpUpload::checkImage($file);
                    }
                } catch (Throwable $e) {
                    $refusal = 'the shop could not save it';
                }
                $held = false;
                $url = $refusal === '' ? SomcpMailing::keepPicture($file, $idShop, $refusal, $held) : null;
                if ($url === null) {
                    return SomcpTool::refused('created', ['image: ' . $refusal]);
                }
                $size = @getimagesize($file);
                if (!$held) {
                    SomcpLogger::log('mailing_picture_added', SomcpLogger::OUTCOME_SUCCESS, basename($url), '', $idEmployee);
                }

                // The same picture put again is the file already there: said
                // so, since nothing was written.
                return SomcpTool::json([
                    'created' => !$held,
                    'url' => $url,
                    'width' => is_array($size) ? (int) $size[0] : 0,
                    'height' => is_array($size) ? (int) $size[1] : 0,
                    'use' => 'give url to an image block of somcp_send_marketing_email, with its alt',
                ]);
            });
        } finally {
            @unlink($file);
        }
    }
}

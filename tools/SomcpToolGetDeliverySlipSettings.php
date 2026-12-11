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
 * somcp_get_delivery_slip_settings - the block Delivery slip options of
 * Orders > Delivery Slips: the prefix, the number to start from, the number
 * the next slip takes and whether product images are printed.
 *
 * An assistant setting up a shop has to check what the delivery slips will
 * carry before the first shipment. Read by their configuration keys for the
 * shop of the token, as SlipOptionsConfiguration reads them for the shop of
 * the context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The languages rule of every tool with texts per language.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolGetDeliverySlipSettings
{
    /**
     * @var string the next step of the read, public so the update accepts it given back unchanged
     */
    public const NEXT = 'Change them with somcp_update_delivery_slip_settings.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_delivery_slip_settings',
            Somcp::t('Read the delivery slip options'),
            'Reads the block Delivery slip options of Orders > Delivery Slips: the Delivery prefix in each '
                . 'language, the Delivery number to start from (0 when none is set; the shop empties it once a '
                . 'slip takes it), next_delivery_number, the number the next delivery slip takes, and Enable '
                . 'product image. Change them with somcp_update_delivery_slip_settings. Read only.',
            [
                'type' => 'object',
                'properties' => [
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes among the shop\'s active languages for delivery_prefix, for '
                            . 'example ["en", "fr"]; every active language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            // The block sits on Orders > Delivery Slips, whose view right lets
            // a merchant read it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminDeliverySlip')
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
        $idShop = Somcp::currentShopId();

        // Every problem in one answer, so the call is corrected in one go.
        $problems = SomcpTool::unknownFields($arguments, ['languages']);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $problems);
        if ($problems !== [] || $languages === null) {
            return SomcpTool::refused('read', $problems);
        }

        $result = self::settings($idShop, $languages['filled']);
        $result['next'] = self::NEXT;

        return SomcpTool::json($result);
    }

    /**
     * The delivery slip options of a shop, under the names the update takes
     * back.
     *
     * Public so the tool that changes them compares with and answers with
     * this very reading, rather than a second shape that could drift.
     *
     * @param int $idShop
     * @param array<int, string> $idLangs ISO codes keyed by id_lang, the
     *                                    languages of the prefix
     *
     * @return array<string, mixed>
     */
    public static function settings(int $idShop, array $idLangs): array
    {
        // The group of the shop too, so a value set for the group of shops is
        // read as the back office of that shop shows it.
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $prefix = [];
        foreach ($idLangs as $idLang => $iso) {
            $prefix[$iso] = (string) Configuration::get('PS_DELIVERY_PREFIX', (int) $idLang, $idShopGroup, $idShop);
        }
        $number = (int) Configuration::get('PS_DELIVERY_NUMBER', null, $idShopGroup, $idShop);

        return [
            // An object even when empty, so the answer keeps one shape.
            'delivery_prefix' => $prefix === [] ? new stdClass() : $prefix,
            // 0 lets the numbering go on from the highest number used.
            'delivery_number' => $number,
            'next_delivery_number' => self::nextNumber($number),
            // The name somcp_get_invoice_settings gives Enable product image
            // of the invoices.
            'product_images' => (bool) Configuration::get('PS_PDF_IMG_DELIVERY', null, $idShopGroup, $idShop),
            'languages' => array_values($idLangs),
        ];
    }

    /**
     * The number the next delivery slip takes, as Order::setDeliveryNumber()
     * works it out: the number set when there is one, otherwise one above the
     * highest number used, over every shop as the core counts.
     *
     * @param int $number the Delivery number set, 0 when none
     *
     * @return int
     */
    public static function nextNumber(int $number): int
    {
        if ($number > 0) {
            return $number;
        }

        return (int) Db::getInstance()->getValue('SELECT MAX(`delivery_number`) FROM `' . _DB_PREFIX_ . 'order_invoice`') + 1;
    }
}

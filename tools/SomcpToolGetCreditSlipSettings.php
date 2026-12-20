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
 * somcp_get_credit_slip_settings - the block Credit slip options of
 * Orders > Credit Slips: the prefix the credit slips carry, per language.
 *
 * An assistant setting up a shop has to check that prefix before the first
 * refund, since every slip printed from then on carries it. Read by its
 * configuration key for the shop of the token, as
 * CreditSlipOptionsConfiguration reads it for the shop of the context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The languages rule of every tool with texts per language.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolGetCreditSlipSettings
{
    /**
     * @var string the next step of the read, public so the update accepts it given back unchanged
     */
    public const NEXT = 'Change them with somcp_update_credit_slip_settings.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_credit_slip_settings',
            Somcp::t('Read the credit slip options'),
            'Reads the block Credit slip options of Orders > Credit Slips: the Credit slip prefix in each '
                . 'language, the text every credit slip number starts with, as somcp_get_order shows the numbers '
                . 'of the slips of an order. Read it before a refund when the merchant cares what the slip will '
                . 'carry. Change it with somcp_update_credit_slip_settings. Read only.',
            [
                'type' => 'object',
                'properties' => [
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes among the shop\'s active languages for credit_slip_prefix, '
                            . 'for example ["en", "fr"]; every active language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            // The block sits on Orders > Credit Slips, whose view right lets
            // a merchant read it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminSlip')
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
     * The credit slip options of a shop, under the names the update takes
     * back.
     *
     * Public so the tool that changes them compares with and answers with
     * this very reading, rather than a second shape that could drift.
     *
     * @param int $idShop
     * @param array<int, string> $idLangs ISO codes keyed by id_lang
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
            // A prefix never stored reads as the empty box the form shows.
            $prefix[$iso] = (string) Configuration::get('PS_CREDIT_SLIP_PREFIX', (int) $idLang, $idShopGroup, $idShop);
        }

        return [
            // An object even when empty, so the answer keeps one shape.
            'credit_slip_prefix' => $prefix === [] ? new stdClass() : $prefix,
            'languages' => array_values($idLangs),
        ];
    }
}

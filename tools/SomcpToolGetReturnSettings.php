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
 * somcp_get_return_settings - the card Merchandise return (RMA) options of
 * Customer Service > Merchandise Returns: Enable returns, Time limit of
 * validity and Returns prefix.
 *
 * somcp_return_order_products refuses an order while returns are off, and a
 * returns page written for a shop that takes none misleads its customers:
 * without this read an assistant cannot tell which. Read by their
 * configuration keys for the shop of the token, as AdminReturnController's
 * options read them for the shop of the context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The languages rule of every tool with texts per language.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolGetReturnSettings
{
    /**
     * @var string the next step of the read, public so the update accepts it given back unchanged
     */
    public const NEXT = 'Change them with somcp_update_return_settings.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_return_settings',
            Somcp::t('Read the merchandise return options'),
            'Reads the card Merchandise return (RMA) options of Customer Service > Merchandise Returns: whether '
                . 'customers may ask for a return (returns_enabled), how many days after delivery they may '
                . '(time_limit_days, 0 for no limit), and the Returns prefix in each language. Read it before '
                . 'writing a returns page or returning products of an order with somcp_return_order_products, '
                . 'which refuses while returns are off. Changed with somcp_update_return_settings; the return '
                . 'statuses: somcp_list_return_statuses.',
            [
                'type' => 'object',
                'properties' => [
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes among the shop\'s active languages for return_prefix, for '
                            . 'example ["en", "fr"]; every active language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            // The card sits on the Merchandise Returns page, AdminReturn, whose
            // view right lets a merchant read it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminReturn')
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
     * The merchandise return options of a shop, under the names the update
     * takes back.
     *
     * Public so the tool that changes them compares with and answers with
     * this very reading, rather than a second shape that could drift.
     *
     * @param int $idShop
     * @param array<int, string> $idLangs ISO codes keyed by id_lang, the
     *                                    languages of the prefix
     *
     * @return array{returns_enabled: bool, time_limit_days: int, return_prefix: array<string, string>|stdClass}
     */
    public static function settings(int $idShop, array $idLangs): array
    {
        // The group of the shop too, so a value set for the group of shops is
        // read as the back office of that shop shows it.
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);

        $prefixes = [];
        foreach ($idLangs as $idLang => $iso) {
            $prefixes[$iso] = (string) Configuration::get('PS_RETURN_PREFIX', (int) $idLang, $idShopGroup, $idShop);
        }

        return [
            'returns_enabled' => (bool) Configuration::get('PS_ORDER_RETURN', null, $idShopGroup, $idShop),
            // 0 is no limit: Order::getNumberOfDays() then keeps every
            // delivered order returnable.
            'time_limit_days' => (int) Configuration::get('PS_ORDER_RETURN_NB_DAYS', null, $idShopGroup, $idShop),
            // An object even when empty, so the answer keeps one shape.
            'return_prefix' => $prefixes === [] ? new stdClass() : $prefixes,
        ];
    }
}

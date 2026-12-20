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
 * somcp_delete_manufacturer - the Delete of a row, or Delete selected, of
 * Catalog > Brands & Suppliers > Brands, one brand per call.
 *
 * The core's DeleteManufacturerHandler, the same on 8.0 and 9.0, only calls
 * Manufacturer::delete(): the brand in every shop, its logo, and the brand
 * taken out of the product restrictions of the cart rules. Its addresses and
 * the id_manufacturer of its products are left as they are, so the tool calls
 * that very method and says what stays, rather than cleaning up by hand what
 * the back office does not.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The employee wrapper, shared with every write tool.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
// The answer is the brand as the read gives it, and the same test of the shop.
require_once __DIR__ . '/SomcpToolGetManufacturer.php';

class SomcpToolDeleteManufacturer
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_manufacturer',
            Somcp::t('Delete a brand'),
            'Deletes one brand of Catalog > Brands & Suppliers > Brands, as its Delete, in every shop, with its '
                . 'logo; its products keep no brand and its addresses stay, both named in the warning. Cannot be '
                . 'undone: read it with somcp_get_manufacturer and somcp_list_manufacturer_addresses, then have the '
                . 'merchant confirm by name, giving the number of products. id_manufacturer from '
                . 'somcp_list_manufacturers. Not to be retried: if the answer is lost, read somcp_list_manufacturers '
                . 'first. To hide a brand use somcp_set_manufacturer_active.',
            [
                'type' => 'object',
                'properties' => [
                    'id_manufacturer' => [
                        'type' => 'integer',
                        'description' => 'The brand to delete, from somcp_list_manufacturers.',
                    ],
                ],
                'required' => ['id_manufacturer'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminManufacturers')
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
        $idShop = (int) Somcp::currentShop()->id;
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake in one answer (#169), so the call is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['id_manufacturer']);

        // A cast would read an array as 1 and delete a brand nobody asked
        // for: only a whole number is an identifier.
        $idManufacturer = SomcpTool::id($arguments, 'id_manufacturer');
        $found = false;
        if (!array_key_exists('id_manufacturer', $arguments)) {
            $errors[] = 'id_manufacturer: required - find it with somcp_list_manufacturers';
        } elseif ($idManufacturer === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_manufacturer');
        } elseif (SomcpToolGetManufacturer::existingManufacturer($idManufacturer, $idShop) === null) {
            // Refused, not ignored: a second call for a brand already deleted
            // must not read as a success.
            $errors[] = SomcpTool::notFound('id_manufacturer', 'brand', $idManufacturer, 'somcp_list_manufacturers');
        } else {
            $found = true;
        }

        if ($errors !== [] || !$found) {
            return SomcpTool::refused('deleted', $errors);
        }

        // Read before it goes: the answer is what it takes to create it again,
        // and what the warnings speak of is gone once the core has deleted it.
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        $before = SomcpToolGetManufacturer::manufacturer($idManufacturer, $idLang, $idShop);
        $products = (int) $before['products_count'];
        $addresses = self::addresses($idManufacturer);
        $cartRules = self::cartRules($idManufacturer);
        $otherShops = self::otherShops($idManufacturer, $idShop);

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idManufacturer, $idShop, $idEmployee, $before, $products, $addresses, $cartRules, $otherShops): array {
            try {
                $done = (bool) (new Manufacturer($idManufacturer))->delete();
                $failure = $done ? '' : 'PrestaShop refused to delete it';
            } catch (Throwable $e) {
                $done = false;
                $failure = $e->getMessage();
            }
            // Asked of the shop rather than inferred from delete(): the same
            // test as the read tools, so "deleted" means the merchant no
            // longer sees it.
            if ($done && SomcpToolGetManufacturer::existingManufacturer($idManufacturer, $idShop) !== null) {
                $done = false;
                $failure = 'it is still in the shop';
            }
            if (!$done) {
                SomcpLogger::log('manufacturer_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'brand ' . $idManufacturer
                    . ': ' . Tools::substr($failure, 0, 500), '', $idEmployee);

                return SomcpTool::text(
                    'The brand could not be deleted: ' . $failure . '. Read it with somcp_get_manufacturer before '
                        . 'calling again.',
                    true
                );
            }
            // The product pages and the brand pages showed it.
            Tools::clearSmartyCache();
            // The identifier and the counts only: the name is the merchant's text.
            SomcpLogger::log('manufacturer_deleted', SomcpLogger::OUTCOME_SUCCESS, 'brand ' . $idManufacturer . ': '
                . $products . ' products, ' . count($addresses) . ' addresses, ' . $cartRules . ' cart rules', '', $idEmployee);

            $warnings = [];
            if ($products > 0) {
                $warnings[] = 'Its ' . $products . ' products have no brand any more on their page - give them another '
                    . 'one with somcp_update_product.';
            }
            if ($addresses !== []) {
                $warnings[] = 'Its ' . count($addresses) . ' addresses are kept, as the Delete of the list keeps them - '
                    . 'delete them with somcp_delete_manufacturer_address.';
            }
            if ($cartRules > 0) {
                $warnings[] = $cartRules . ' cart rules no longer restrict to this brand - check them with '
                    . 'somcp_get_cart_rule.';
            }
            if ($otherShops !== null) {
                $warnings[] = 'This brand also belonged to ' . $otherShops . ': it is deleted for all of them.';
            }

            $result = [
                'deleted' => true,
                'id_manufacturer' => $idManufacturer,
                'manufacturer' => $before,
            ];
            if ($addresses !== []) {
                $result['addresses_kept'] = $addresses;
            }
            if ($warnings !== []) {
                $result['warning'] = implode(' ', $warnings);
            }

            return SomcpTool::json($result);
        });
    }

    /**
     * The addresses of the brand, which Manufacturer::delete() leaves in place.
     *
     * @param int $idManufacturer
     *
     * @return list<int>
     */
    private static function addresses(int $idManufacturer): array
    {
        return array_map('intval', array_column(Db::getInstance()->executeS(
            'SELECT `id_address` FROM `' . _DB_PREFIX_ . 'address` WHERE `id_manufacturer` = ' . $idManufacturer
            . ' AND `deleted` = 0 ORDER BY `id_address`'
        ) ?: [], 'id_address'));
    }

    /**
     * The cart rules whose product restrictions name the brand, which
     * CartRule::cleanProductRuleIntegrity() takes it out of.
     *
     * @param int $idManufacturer
     *
     * @return int
     */
    private static function cartRules(int $idManufacturer): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(DISTINCT g.`id_cart_rule`) FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule_group` g'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule` r ON r.`id_product_rule_group` = g.`id_product_rule_group`'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule_value` v ON v.`id_product_rule` = r.`id_product_rule`'
            . ' WHERE r.`type` = \'manufacturers\' AND v.`id_item` = ' . $idManufacturer
        );
    }

    /**
     * The other shops the brand belongs to, named for the warning, or null
     * when it is kept to this shop or the shop is the only one.
     *
     * Manufacturer::delete() removes the brand from every shop, so the
     * merchant is told which shops lose it.
     *
     * @param int $idManufacturer
     * @param int $idShop
     *
     * @return string|null
     */
    private static function otherShops(int $idManufacturer, int $idShop): ?string
    {
        if (!Shop::isFeatureActive() || count(Shop::getShops(false, null, true)) < 2) {
            return null;
        }
        $names = array_column(Db::getInstance()->executeS(
            'SELECT s.`name` FROM `' . _DB_PREFIX_ . 'manufacturer_shop` ms
             INNER JOIN `' . _DB_PREFIX_ . 'shop` s ON s.`id_shop` = ms.`id_shop`
             WHERE ms.`id_manufacturer` = ' . $idManufacturer . ' AND ms.`id_shop` <> ' . $idShop . ' ORDER BY s.`id_shop`'
        ) ?: [], 'name');

        return $names === [] ? null : 'the shops ' . implode(', ', $names);
    }
}

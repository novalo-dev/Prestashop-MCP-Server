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
 * somcp_delete_supplier - the Delete of a row, or Delete selected, of
 * Catalog > Brands & Suppliers > Suppliers, one supplier per call.
 *
 * The core's DeleteSupplierHandler needs services of the back-office kernel
 * (SupplierAddressProvider, ProductSupplierUpdater) that the MCP endpoint, a
 * front controller, does not have. So the tool takes the same steps, in the
 * same order, with the objects of the core: the product_supplier rows of the
 * supplier, the default supplier of its products moved as
 * ProductSupplierUpdater::resetSupplierAssociations() moves it, its address
 * flagged deleted when it belongs to one shop only, then Supplier::delete().
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The employee wrapper, shared with every write tool.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
// The answer is the supplier as the read gives it, and the same test of the shop.
require_once __DIR__ . '/SomcpToolGetSupplier.php';

class SomcpToolDeleteSupplier
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_supplier',
            Somcp::t('Delete a supplier'),
            'Deletes one supplier of Catalog > Brands & Suppliers > Suppliers, as its Delete, in every shop: it '
                . 'leaves the suppliers of its products with its references and prices, and the products it was '
                . 'the default supplier of take their next supplier, or none. Cannot be undone: read it with '
                . 'somcp_get_supplier and have the merchant confirm it by name, giving the number of products. '
                . 'id_supplier from somcp_list_suppliers. Not to be retried: if the answer is lost, read '
                . 'somcp_list_suppliers first. To hide a supplier use somcp_set_supplier_active.',
            [
                'type' => 'object',
                'properties' => [
                    'id_supplier' => [
                        'type' => 'integer',
                        'description' => 'The supplier to delete, from somcp_list_suppliers.',
                    ],
                ],
                'required' => ['id_supplier'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminSuppliers')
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
        $errors = SomcpTool::unknownFields($arguments, ['id_supplier']);

        // A cast would read an array as 1 and delete a supplier nobody asked
        // for: only a whole number is an identifier.
        $idSupplier = SomcpTool::id($arguments, 'id_supplier');
        $found = false;
        if (!array_key_exists('id_supplier', $arguments)) {
            $errors[] = 'id_supplier: required - find it with somcp_list_suppliers';
        } elseif ($idSupplier === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_supplier');
        } elseif (SomcpToolGetSupplier::existingSupplier($idSupplier, $idShop) === null) {
            // Refused, not ignored: a second call for a supplier already
            // deleted must not read as a success.
            $errors[] = SomcpTool::notFound('id_supplier', 'supplier', $idSupplier, 'somcp_list_suppliers');
        } elseif (version_compare(_PS_VERSION_, '9.0.0', '<') && SupplyOrder::supplierHasPendingOrders($idSupplier)) {
            // PrestaShop 8 refuses the deletion through SupplierOrderValidator;
            // 9 dropped the check along with supply orders.
            $errors[] = 'id_supplier: this supplier has supply orders still pending - PrestaShop does not delete it '
                . 'until they are closed';
        } else {
            $found = true;
        }

        if ($errors !== [] || !$found) {
            return SomcpTool::refused('deleted', $errors);
        }

        // Read before it goes: the answer is what it takes to create it again,
        // and what the warnings speak of is gone once it is deleted.
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        $before = SomcpToolGetSupplier::supplier($idSupplier, $idLang, $idShop);
        $db = Db::getInstance();
        $supplied = (int) $db->getValue('SELECT COUNT(DISTINCT `id_product`) FROM `' . _DB_PREFIX_ . 'product_supplier` WHERE `id_supplier` = ' . $idSupplier);
        $defaultOf = array_map('intval', array_column($db->executeS(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_supplier` = ' . $idSupplier . ' ORDER BY `id_product`'
        ) ?: [], 'id_product'));
        $otherShops = self::otherShops($idSupplier, $idShop);

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idSupplier, $idShop, $idEmployee, $before, $supplied, $defaultOf, $otherShops): array {
            $db = Db::getInstance();
            $step = 'removing it from the suppliers of its products';
            $moved = 0;
            $orphaned = 0;
            try {
                // One by one through the object, as the product page does, so
                // the hooks of each row fire.
                foreach ($db->executeS(
                    'SELECT `id_product_supplier` FROM `' . _DB_PREFIX_ . 'product_supplier` WHERE `id_supplier` = ' . $idSupplier
                ) ?: [] as $row) {
                    if (!(new ProductSupplier((int) $row['id_product_supplier']))->delete()) {
                        throw new RuntimeException('a product row was refused');
                    }
                }

                $step = 'moving the default supplier of its products';
                foreach ($defaultOf as $idProduct) {
                    $next = self::nextSupplier($idProduct);
                    // These two columns are on product alone, not product_shop,
                    // and the core's partialUpdate() writes them for every shop
                    // at once: one row per product, then one per combination
                    // below, nothing else in SQL.
                    if (!$db->update('product', [
                        'id_supplier' => $next === null ? 0 : $next['id_supplier'],
                        'supplier_reference' => pSQL($next === null ? '' : $next['reference']),
                    ], '`id_product` = ' . $idProduct)) {
                        throw new RuntimeException('product ' . $idProduct . ' was not updated');
                    }
                    if ($next === null) {
                        ++$orphaned;
                    } else {
                        // updateDefaultSupplierDataForCombination() gives each
                        // combination its own reference at the new default
                        // supplier; the column is on product_attribute alone,
                        // so one row per combination covers every shop, as the
                        // core's partialUpdate() does.
                        foreach ($next['combinations'] as $idCombination => $reference) {
                            if (!$db->update('product_attribute', ['supplier_reference' => pSQL($reference)], '`id_product_attribute` = ' . (int) $idCombination)) {
                                throw new RuntimeException('combination ' . $idCombination . ' was not updated');
                            }
                        }
                        ++$moved;
                    }
                }

                $supplier = new Supplier($idSupplier);
                // As the core: the address goes with a supplier of one shop,
                // and stays for the others when it is shared.
                $step = 'flagging its address as deleted';
                if (count($supplier->getAssociatedShops()) <= 1) {
                    $address = new Address((int) Address::getAddressIdBySupplierId($idSupplier));
                    if (Validate::isLoadedObject($address)) {
                        $address->deleted = true;
                        if (!$address->update()) {
                            throw new RuntimeException('PrestaShop refused it');
                        }
                    }
                }

                $step = 'deleting the supplier';
                $done = (bool) $supplier->delete();
                $failure = $done ? '' : 'PrestaShop refused it';
            } catch (Throwable $e) {
                $done = false;
                $failure = $e->getMessage();
            }
            // Asked of the shop rather than inferred from delete(): the same
            // test as the read tools, so "deleted" means the merchant no
            // longer sees it.
            if ($done && SomcpToolGetSupplier::existingSupplier($idSupplier, $idShop) !== null) {
                $done = false;
                $failure = 'it is still in the shop';
            }
            if (!$done) {
                SomcpLogger::log('supplier_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'supplier ' . $idSupplier
                    . ' while ' . $step . ': ' . Tools::substr($failure, 0, 500), '', $idEmployee);

                return SomcpTool::text(
                    'The supplier could not be deleted: ' . $failure . ', while ' . $step . '. Read it with '
                        . 'somcp_get_supplier before calling again.',
                    true
                );
            }
            // The product pages showed it.
            Tools::clearSmartyCache();
            // The identifier and the counts only: the name is the merchant's text.
            SomcpLogger::log('supplier_deleted', SomcpLogger::OUTCOME_SUCCESS, 'supplier ' . $idSupplier . ': '
                . $supplied . ' products, ' . $moved . ' moved to another default supplier, ' . $orphaned
                . ' left without one', '', $idEmployee);

            $warnings = [];
            if ($supplied > 0) {
                $warnings[] = 'It was removed from the suppliers of ' . $supplied . ' products, with its references '
                    . 'and prices.';
            }
            if ($moved > 0) {
                $warnings[] = $moved . ' products had it as default supplier: they now have their next supplier as '
                    . 'default.';
            }
            if ($orphaned > 0) {
                $warnings[] = $orphaned . ' products have no supplier any more.';
            }
            if ($otherShops !== null) {
                $warnings[] = 'This supplier also belonged to ' . $otherShops . ': it is deleted for all of them, and '
                    . 'its address is kept for them.';
            }

            $result = [
                'deleted' => true,
                'id_supplier' => $idSupplier,
                'supplier' => $before,
            ];
            if ($warnings !== []) {
                $result['warning'] = implode(' ', $warnings);
            }

            return SomcpTool::json($result);
        });
    }

    /**
     * The supplier a product falls back on, as
     * ProductSupplierUpdater::resetSupplierAssociations() picks it: the first
     * of its remaining suppliers; null when it has none left.
     *
     * The reference is what updateProductDefaultSupplier() writes on the
     * product: for a product with combinations, the row of its default
     * combination in its default shop, otherwise (or when that row is
     * missing) the row without combination. combinations holds, for each
     * combination, its own reference at that supplier, empty when it has none.
     *
     * @param int $idProduct
     *
     * @return array{id_supplier: int, reference: string, combinations: array<int, string>}|null
     */
    private static function nextSupplier(int $idProduct): ?array
    {
        $db = Db::getInstance();
        $idNext = (int) $db->getValue(
            'SELECT MIN(`id_supplier`) FROM `' . _DB_PREFIX_ . 'product_supplier` WHERE `id_product` = ' . $idProduct
        );
        if ($idNext <= 0) {
            return null;
        }

        $references = [];
        foreach ($db->executeS(
            'SELECT `id_product_attribute`, `product_supplier_reference` FROM `' . _DB_PREFIX_ . 'product_supplier`'
            . ' WHERE `id_product` = ' . $idProduct . ' AND `id_supplier` = ' . $idNext
        ) ?: [] as $row) {
            $references[(int) $row['id_product_attribute']] = (string) $row['product_supplier_reference'];
        }

        $combinations = [];
        foreach ($db->executeS(
            'SELECT `id_product_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product` = '
            . $idProduct . ' ORDER BY `id_product_attribute`'
        ) ?: [] as $row) {
            $idCombination = (int) $row['id_product_attribute'];
            $combinations[$idCombination] = $references[$idCombination] ?? '';
        }

        // findDefaultCombinationIdForShop(): the default of the product's own
        // default shop, which is the one product.supplier_reference stands for.
        $idDefault = $combinations === [] ? 0 : (int) $db->getValue(
            'SELECT pas.`id_product_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = pas.`id_product` AND p.`id_shop_default` = pas.`id_shop`'
            . ' WHERE pas.`id_product` = ' . $idProduct . ' AND pas.`default_on` = 1'
        );

        return [
            'id_supplier' => $idNext,
            'reference' => $idDefault > 0 && isset($references[$idDefault]) ? $references[$idDefault] : ($references[0] ?? ''),
            'combinations' => $combinations,
        ];
    }

    /**
     * The other shops the supplier belongs to, named for the warning, or null
     * when it is kept to this shop or the shop is the only one.
     *
     * Supplier::delete() removes the supplier from every shop, so the
     * merchant is told which shops lose it.
     *
     * @param int $idSupplier
     * @param int $idShop
     *
     * @return string|null
     */
    private static function otherShops(int $idSupplier, int $idShop): ?string
    {
        if (!Shop::isFeatureActive() || count(Shop::getShops(false, null, true)) < 2) {
            return null;
        }
        $names = array_column(Db::getInstance()->executeS(
            'SELECT s.`name` FROM `' . _DB_PREFIX_ . 'supplier_shop` ss
             INNER JOIN `' . _DB_PREFIX_ . 'shop` s ON s.`id_shop` = ss.`id_shop`
             WHERE ss.`id_supplier` = ' . $idSupplier . ' AND ss.`id_shop` <> ' . $idShop . ' ORDER BY s.`id_shop`'
        ) ?: [], 'name');

        return $names === [] ? null : 'the shops ' . implode(', ', $names);
    }
}

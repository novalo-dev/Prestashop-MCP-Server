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
 * somcp_list_suppliers - the suppliers of this shop, as the Suppliers list of
 * the back office: identifier, name, enabled, number of products.
 *
 * Kept to the columns of that list, like somcp_list_manufacturers: it is the
 * list an assistant reads before a call that takes a supplier - a product
 * created or changed - so that it never guesses an identifier. Everything else
 * about one supplier, its logo included, is the job of somcp_get_supplier.
 *
 * It takes no language: a supplier name is not translated in PrestaShop, it
 * sits in the supplier table itself, so a language would change nothing.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListSuppliers
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_suppliers',
            Somcp::t('List suppliers'),
            'Lists the suppliers of this shop, as Catalog > Brands & Suppliers > Suppliers: identifier, '
                . 'name, Enabled and number of products, sorted by name, disabled ones included unless active '
                . 'is given. Take an id_supplier from here before any call that needs one: supplier identifiers '
                . 'are specific to each shop, so never assume one. For everything else about one supplier, its '
                . 'logo included, use somcp_get_supplier. It does not list the products of a supplier.',
            [
                'type' => 'object',
                'properties' => [
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true for enabled suppliers only, false for disabled ones only. Left out, all of them.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'Part of the supplier name, case-insensitive.',
                    ],
                    'id_supplier' => [
                        'type' => 'integer',
                        'description' => 'Only this supplier, as the ID filter of the list (id_supplier of an earlier '
                            . 'answer). A supplier of another shop or unknown gives an empty list. To read one '
                            . 'supplier in full, use somcp_get_supplier.',
                    ],
                    'products_count' => [
                        'type' => 'integer',
                        'description' => 'Only the suppliers with exactly this number of products, as the Number of '
                            . 'products filter of the list (products_count of an earlier answer).',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_READ],
            [self::class, 'handle'],
            // Suppliers are managed on their own back office page, and that is
            // the page a merchant would open to look at them.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminSuppliers')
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

        // A misspelt filter, or an Enabled that is not a boolean, would widen
        // the list without a word, and the assistant would describe every
        // supplier as one of those asked for: both are refused instead.
        $errors = SomcpTool::unknownFields($arguments, ['active', 'name', 'id_supplier', 'products_count']);
        if (array_key_exists('active', $arguments) && !is_bool($arguments['active'])) {
            $errors[] = 'active: true or false';
        }
        if (array_key_exists('id_supplier', $arguments) && SomcpTool::id($arguments, 'id_supplier') === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_supplier');
        }
        $productsCount = $arguments['products_count'] ?? null;
        if (array_key_exists('products_count', $arguments) && (!is_int($productsCount) || $productsCount < 0)) {
            $errors[] = 'products_count: a whole number, 0 or more';
        }
        // Read before the refusal is answered, so a filter that is not a text
        // is named with the other mistakes instead of listing everything.
        $name = SomcpTool::textFilter($arguments, 'name', $errors);
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        // A query rather than Supplier::getSuppliers(), which reads the shop
        // from the global context and leaves inactive suppliers out unless
        // asked: here the shop comes from the token, and a supplier switched
        // off must still be listed unless the filter says otherwise. Same
        // order as the core.
        $query = new DbQuery();
        $query->select('s.`id_supplier`, s.`name`, s.`active`');
        $query->from('supplier', 's');
        $query->innerJoin('supplier_shop', 'ss', 'ss.`id_supplier` = s.`id_supplier` AND ss.`id_shop` = ' . $idShop);
        // The filters of the list: ID, Enabled (All / Yes / No) and Name here,
        // Number of products below, once counted. An ID that matches no
        // supplier of the shop lists nothing, as the screen.
        if (SomcpTool::id($arguments, 'id_supplier') > 0) {
            $query->where('s.`id_supplier` = ' . SomcpTool::id($arguments, 'id_supplier'));
        }
        if (isset($arguments['active'])) {
            $query->where('s.`active` = ' . (int) $arguments['active']);
        }
        if ($name !== '') {
            $query->where("s.`name` LIKE '%" . pSQL($name) . "%'");
        }
        $query->orderBy('s.`name` ASC, s.`id_supplier` ASC');

        $suppliers = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $idSupplier = (int) $row['id_supplier'];
            // Counted the way the page of one supplier counts them.
            $count = SomcpToolGetSupplier::productsCount($idSupplier, $idShop);
            // The core filters Number of products as an equality on the count;
            // the figure compared is the one answered, so a value read from an
            // earlier answer finds its supplier again. The list has no paging,
            // so filtering the counted rows loses nothing.
            if (is_int($productsCount) && $count !== $productsCount) {
                continue;
            }
            $suppliers[] = [
                'id_supplier' => $idSupplier,
                'name' => (string) ($row['name'] ?? ''),
                'active' => (bool) $row['active'],
                'products_count' => $count,
            ];
        }

        return SomcpTool::json([
            'suppliers' => $suppliers,
            'count' => count($suppliers),
        ]);
    }
}

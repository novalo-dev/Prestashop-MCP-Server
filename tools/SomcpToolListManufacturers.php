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
 * somcp_list_manufacturers - the brands of this shop, as the Brands list of the
 * back office shows them: identifier, name, Enabled, Addresses and Products.
 *
 * It is the list an assistant reads before a call that takes a brand - a
 * product created or changed - so that it never guesses an identifier, and it
 * carries the columns of the back office list so that a switched-off brand is
 * seen without reading each one. Everything else about one brand is the job of
 * somcp_get_manufacturer.
 *
 * It takes no language: a brand name is not translated in PrestaShop, it sits
 * in the manufacturer table itself, so a language would change nothing.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListManufacturers
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_manufacturers',
            Somcp::t('List brands'),
            'Lists the brands of this shop, as Catalog > Brands & Suppliers > Brands: identifier, name, '
                . 'Enabled, number of addresses and number of products, sorted by name, disabled ones included '
                . 'unless active is given. Take an id_manufacturer from here before any call that needs one: brand '
                . 'identifiers are specific to each shop, so never assume one. For everything else about one brand, '
                . 'its logo included, use somcp_get_manufacturer. It does not list the products of a brand.',
            [
                'type' => 'object',
                'properties' => [
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true for enabled brands only, false for disabled ones only. Left out, all of them.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'Part of the brand name, case-insensitive.',
                    ],
                    'id_manufacturer' => [
                        'type' => 'integer',
                        'description' => 'Only this brand, as the ID filter of the list (id_manufacturer of an earlier '
                            . 'answer). A brand of another shop or unknown gives an empty list. To read one brand in '
                            . 'full, use somcp_get_manufacturer.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_READ],
            [self::class, 'handle'],
            // Brands are managed on their own back office page, and that is
            // the page a merchant would open to look at them.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminManufacturers')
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
        // brand as one of those asked for: both are refused instead.
        $errors = SomcpTool::unknownFields($arguments, ['active', 'name', 'id_manufacturer']);
        if (array_key_exists('active', $arguments) && !is_bool($arguments['active'])) {
            $errors[] = 'active: true or false';
        }
        if (array_key_exists('id_manufacturer', $arguments) && SomcpTool::id($arguments, 'id_manufacturer') === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_manufacturer');
        }
        // Read before the refusal is answered, so a filter that is not a text
        // is named with the other mistakes instead of listing everything.
        $name = SomcpTool::textFilter($arguments, 'name', $errors);
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        // A query rather than Manufacturer::getManufacturers(), which reads the
        // shop from the global context and needs a name in the language asked
        // for: here the shop comes from the token, and a brand with no
        // translated texts must still be listed. Same order as the core.
        $query = new DbQuery();
        // Deleted addresses are kept by PrestaShop for the orders that used
        // them and are left out of the Addresses column, so from here too.
        $query->select('m.`id_manufacturer`, m.`name`, m.`active`, (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'address` a'
            . ' WHERE a.`id_manufacturer` = m.`id_manufacturer` AND a.`deleted` = 0) AS addresses_count');
        $query->from('manufacturer', 'm');
        $query->innerJoin('manufacturer_shop', 'ms', 'ms.`id_manufacturer` = m.`id_manufacturer` AND ms.`id_shop` = ' . $idShop);
        // The same filters as the list: ID, Enabled (All / Yes / No) and Name.
        // An ID that matches no brand of the shop lists nothing, as the screen.
        if (SomcpTool::id($arguments, 'id_manufacturer') > 0) {
            $query->where('m.`id_manufacturer` = ' . SomcpTool::id($arguments, 'id_manufacturer'));
        }
        if (isset($arguments['active'])) {
            $query->where('m.`active` = ' . (int) $arguments['active']);
        }
        if ($name !== '') {
            $query->where("m.`name` LIKE '%" . pSQL($name) . "%'");
        }
        $query->orderBy('m.`name` ASC, m.`id_manufacturer` ASC');

        $manufacturers = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $idManufacturer = (int) $row['id_manufacturer'];
            $manufacturers[] = [
                'id_manufacturer' => $idManufacturer,
                'name' => (string) ($row['name'] ?? ''),
                'active' => (bool) $row['active'],
                'addresses_count' => (int) $row['addresses_count'],
                // Counted the way the page of one brand counts them.
                'products_count' => SomcpToolGetManufacturer::productsCount($idManufacturer, $idShop),
            ];
        }

        return SomcpTool::json([
            'manufacturers' => $manufacturers,
            'count' => count($manufacturers),
        ]);
    }
}

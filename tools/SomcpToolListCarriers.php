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
 * somcp_list_carriers - the carriers of this shop, as Shipping > Carriers
 * lists them, with the tracking URL of each.
 *
 * Carrier identifiers are specific to each shop and, unlike most others, move:
 * PrestaShop gives a carrier a new id_carrier every time it is edited and keeps
 * the old row, flagged deleted, so the orders placed with it keep their
 * history. id_reference is what stays. The product tools take an id_carrier
 * from here and turn it into its reference themselves, which is why both are
 * returned and the description says which one to hand over.
 *
 * In Configuration, under the orders scope: an order uses a carrier without
 * containing one, like a status, and the prompt that changes a status and its
 * tracking number is the one that receives this tool.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListCarriers
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_carriers',
            Somcp::t('List carriers'),
            'Lists the carriers as Shipping > Carriers shows them, enabled or not, in its order, with the '
                . 'tracking URL (@ where the tracking number goes). Take id_carrier from here for shipping.carriers '
                . 'of somcp_create_product and somcp_update_product: never guess one. PrestaShop gives a carrier a '
                . 'new id_carrier at each edit; id_reference stays the same and matches the orders placed before. '
                . 'For the carrier and tracking number of one order use somcp_get_order; to change a tracking '
                . 'number, somcp_set_order_tracking.',
            [
                'type' => 'object',
                'properties' => [
                    'id_carrier' => [
                        'type' => 'integer',
                        'description' => 'Only this carrier, as the ID filter of the list; an unknown one, or the '
                            . 'older version of an edited carrier, gives an empty list. To read one in full, '
                            . 'use somcp_get_carrier.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'The Status filter: true for enabled carriers only, false for '
                            . 'disabled ones only. Left out, every carrier, since a disabled one can '
                            . 'still be tied to a product.',
                    ],
                    'is_free' => [
                        'type' => 'boolean',
                        'description' => 'The Free shipping filter: true for free carriers only, false for '
                            . 'paying ones only. Left out, both.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'Part of the carrier name (Name), case-insensitive. Left out, every carrier.',
                    ],
                    'delay' => [
                        'type' => 'string',
                        'description' => 'Part of the delay (Delay), case-insensitive, matched in language. Left '
                            . 'out, every carrier.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, '
                            . 'for the delay, which is translated; a code the shop does not have is refused. '
                            . 'The shop default language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            // Carriers are managed on their own back office page, and that is
            // the page a merchant would open to look at them.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminCarriers')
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

        $language = SomcpTool::readLanguage($arguments, $idShop);

        // A misspelt filter, or an Enabled or Free shipping that is not a
        // boolean, would widen the list without a word, and the assistant
        // would offer a carrier the merchant had ruled out: all are refused.
        $errors = SomcpTool::unknownFields($arguments, ['id_carrier', 'active', 'is_free', 'name', 'delay', 'language']);
        // A wrong identifier is named rather than dropped, which would answer
        // every carrier as if it were the one asked for.
        if (array_key_exists('id_carrier', $arguments) && SomcpTool::id($arguments, 'id_carrier') === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_carrier');
        }
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        foreach (['active', 'is_free'] as $flag) {
            if (array_key_exists($flag, $arguments) && !is_bool($arguments[$flag])) {
                $errors[] = $flag . ': true or false';
            }
        }
        // Read before the refusal is answered, so a filter that is not a text
        // is named with the other mistakes instead of listing everything.
        $delay = SomcpTool::textFilter($arguments, 'delay', $errors);
        $name = Tools::strtolower(SomcpTool::textFilter($arguments, 'name', $errors));
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        $query = self::query($idShop, (int) $idLang);
        if (SomcpTool::id($arguments, 'id_carrier') > 0) {
            $query->where('c.`id_carrier` = ' . SomcpTool::id($arguments, 'id_carrier'));
        }
        // The delay is read in the language of the answer, as the list filter
        // matches it in the language of the employee.
        if ($delay !== '') {
            $query->where("cl.`delay` LIKE '%" . pSQL($delay) . "%'");
        }
        if (isset($arguments['active'])) {
            $query->where('c.`active` = ' . ($arguments['active'] ? 1 : 0));
        }
        if (isset($arguments['is_free'])) {
            $query->where('c.`is_free` = ' . ($arguments['is_free'] ? 1 : 0));
        }
        // The order of the back office list, so a carrier sits where the
        // merchant sees it.
        $query->orderBy('c.`position` ASC, c.`id_carrier` ASC');

        $carriers = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            // Matched on the name as shown rather than in the query: the carrier
            // the installer creates is stored as 0 and shown under the shop name.
            $shown = SomcpTool::carrierName((string) $row['name']);
            if ($name !== '' && strpos(Tools::strtolower($shown), $name) === false) {
                continue;
            }
            $carriers[] = self::entry($row, $idShop);
        }

        return SomcpTool::json([
            'carriers' => $carriers,
            'count' => count($carriers),
            'language' => $iso,
        ]);
    }

    /**
     * The carriers of the shop of the token, not deleted, with the columns
     * this list answers.
     *
     * Public so somcp_get_carrier reads the same columns from the same
     * query, and the two tools never give two answers for one carrier.
     *
     * @param int $idShop
     * @param int $idLang for the delay
     *
     * @return DbQuery
     */
    public static function query(int $idShop, int $idLang): DbQuery
    {
        // A query rather than Carrier::getCarriers(), which reads the shop
        // from the global context and, asked for every carrier, still drops
        // the disabled ones: here the shop comes from the token, and a
        // disabled carrier is listed as the back office lists it.
        $query = new DbQuery();
        $query->select(
            'c.`id_carrier`, c.`id_reference`, c.`name`, c.`active`, c.`is_free`, c.`position`, '
                . 'c.`url`, c.`is_module`, c.`external_module_name`, cl.`delay`'
        );
        $query->from('carrier', 'c');
        $query->innerJoin(
            'carrier_shop',
            'cs',
            'cs.`id_carrier` = c.`id_carrier` AND cs.`id_shop` = ' . $idShop
        );
        // The delay is translated per shop as well as per language.
        $query->leftJoin(
            'carrier_lang',
            'cl',
            'cl.`id_carrier` = c.`id_carrier` AND cl.`id_lang` = ' . $idLang . ' AND cl.`id_shop` = ' . $idShop
        );
        // An edited carrier leaves its previous row behind, flagged, for the
        // orders placed with it; the back office list does not show those.
        $query->where('c.`deleted` = 0');

        return $query;
    }

    /**
     * One carrier as this list answers it, from a row of query().
     *
     * @param array<string, mixed> $row
     * @param int $idShop
     *
     * @return array<string, mixed>
     */
    public static function entry(array $row, int $idShop): array
    {
        $id = (int) $row['id_carrier'];

        return [
            'id_carrier' => $id,
            'id_reference' => (int) $row['id_reference'],
            'name' => SomcpTool::carrierName((string) $row['name']),
            'delay' => (string) $row['delay'],
            'active' => (bool) $row['active'],
            'is_free' => (bool) $row['is_free'],
            // From 0, as the other tools give a position; the list shows
            // it from 1.
            'position' => (int) $row['position'],
            'logo' => SomcpDownload::offer('carrier_logo', $id, $idShop),
            'tracking_url' => (string) $row['url'],
            // Such a carrier's costs are computed by its module, not by
            // the ranges of the carrier form.
            'external_module' => (bool) $row['is_module'] && (string) $row['external_module_name'] !== ''
                ? (string) $row['external_module_name']
                : null,
        ];
    }
}

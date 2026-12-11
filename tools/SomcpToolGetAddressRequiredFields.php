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
 * somcp_get_address_required_fields - the box Set required fields for
 * this section of Customers > Addresses: which of the optional fields of
 * an address the shop requires.
 *
 * Checked, a field makes the address forms of the storefront and of the
 * back office refuse an address without it: an assistant has to know it
 * before creating or checking an address. Read as the core reads it, from
 * required_field, which has no shop column: the setting is the
 * installation's.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetAddressRequiredFields
{
    /**
     * @var array<int, string> the boxes of the screen, labelled with the
     *                         field names themselves, which are also the
     *                         names somcp_get_customer gives the fields of an
     *                         address (AddressRequiredFieldsChoiceProvider)
     */
    public const FIELDS = ['company', 'address2', 'postcode', 'other', 'phone', 'phone_mobile', 'vat_number', 'dni'];

    /**
     * @var string the next step of the read, public so the update accepts it given back unchanged
     */
    public const NEXT = 'Change them with somcp_update_address_required_fields.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_address_required_fields',
            Somcp::t('Read the required address fields'),
            'Reads Set required fields for this section of Customers > Addresses: which optional fields of an '
                . 'address (company, address2, postcode, other, phone, phone_mobile, vat_number, dni) the shop '
                . 'requires, so the address forms refuse an address without them, and also_required, any other '
                . 'address field stored as required. Names as somcp_get_customer gives them. Shared by every shop. '
                . 'A country still requires the postcode or dni on its own: need_zip_code and '
                . 'need_identification_number of somcp_get_country. The answer can be given back whole to '
                . 'somcp_update_address_required_fields. Read only.',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_READ],
            [self::class, 'handle'],
            // The button sits above the list of Customers > Addresses, whose
            // view right lets a merchant open it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminAddresses')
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

        $result = self::settings();
        $result['next'] = self::NEXT;

        return SomcpTool::json($result);
    }

    /**
     * The required fields of an address, under the names the update takes
     * back.
     *
     * Public so the tool that changes them compares with and answers with
     * this very reading, rather than a second shape that could drift.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        // CustomerAddress, as AbstractCustomerAddressHandler: the rows are
        // stored under that object name, not Address.
        $stored = [];
        foreach ((new CustomerAddress())->getFieldsRequiredDatabase() ?: [] as $row) {
            $stored[] = (string) $row['field_name'];
        }

        $fields = [];
        foreach (self::FIELDS as $field) {
            $fields[$field] = in_array($field, $stored, true);
        }
        // What the screen does not show but the core still enforces, so
        // nothing stored is hidden.
        $others = array_values(array_unique(array_diff($stored, self::FIELDS)));
        sort($others);

        return [
            'required_fields' => $fields,
            'also_required' => $others,
            // required_field has no shop column: one change reaches every shop.
            'shared_by_all_shops' => true,
        ];
    }
}

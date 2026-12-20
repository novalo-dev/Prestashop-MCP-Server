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
 * somcp_update_address_required_fields - sets Set required fields for
 * this section of Customers > Addresses, as its Save does: which of the
 * optional fields of an address every address form requires.
 *
 * Written as SetRequiredFieldsForAddressHandler writes it, through
 * CustomerAddress::addFieldsRequiredDatabase(), in required_field, which
 * has no shop column: one change reaches every shop of the installation.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The read given back and answered.
require_once __DIR__ . '/SomcpToolGetAddressRequiredFields.php';

class SomcpToolUpdateAddressRequiredFields
{
    /**
     * @var array<int, string> what somcp_get_address_required_fields works out itself: accepted when given
     *                         back unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['also_required', 'shared_by_all_shops', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $boxes = [];
        foreach (SomcpToolGetAddressRequiredFields::FIELDS as $field) {
            $boxes[$field] = [
                'type' => 'boolean',
                'description' => 'Whether every address must hold ' . $field . '. true or false.',
            ];
        }

        return new SomcpTool(
            'somcp_update_address_required_fields',
            Somcp::t('Change the required address fields'),
            'Sets Set required fields for this section of Customers > Addresses, as its Save: which optional '
                . 'address fields (company, address2, postcode, other, phone, phone_mobile, vat_number, dni) every '
                . 'address form requires from then on; existing addresses must be completed at their next edit. A '
                . 'field left out keeps its value; also_required is kept. Shared by every shop of the installation. '
                . 'What somcp_get_address_required_fields returns can be given back. Show the merchant the change '
                . 'and ask before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'required_fields' => [
                        'type' => 'object',
                        'properties' => $boxes,
                        'additionalProperties' => false,
                        'description' => 'The boxes of the screen, some or all, as somcp_get_address_required_fields returns them.',
                    ],
                    'also_required' => [
                        'description' => 'As somcp_get_address_required_fields returns it, accepted unchanged only: kept by this tool.',
                    ],
                    'shared_by_all_shops' => [
                        'description' => 'As somcp_get_address_required_fields returns it, accepted unchanged only.',
                    ],
                    'next' => [
                        'description' => 'As somcp_get_address_required_fields returns it, accepted unchanged only.',
                    ],
                ],
                'required' => ['required_fields'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            // Save of the box above the list of Customers > Addresses takes
            // the edit right of AdminAddresses.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminAddresses')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(['required_fields'], self::COMPUTED));
        $current = SomcpToolGetAddressRequiredFields::settings();
        $current['next'] = SomcpToolGetAddressRequiredFields::NEXT;
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments) && $arguments[$field] !== $current[$field]) {
                $errors[] = $field . ': worked out by the shop, so it is not written here - give it back as read or leave it out';
            }
        }

        $given = $arguments['required_fields'] ?? null;
        // A field left out keeps its stored value.
        $wanted = $current['required_fields'];
        if (!is_array($given) || ($given !== [] && array_is_list($given))) {
            $errors[] = 'required_fields: required, an object such as {"phone": true}';
        } else {
            foreach ($given as $name => $value) {
                $name = (string) $name;
                if (!in_array($name, SomcpToolGetAddressRequiredFields::FIELDS, true)) {
                    $errors[] = 'required_fields.' . $name . ': not a field of this section - the screen offers '
                        . implode(', ', SomcpToolGetAddressRequiredFields::FIELDS) . ' only';
                } elseif (!is_bool($value)) {
                    $errors[] = 'required_fields.' . $name . ': true or false';
                } else {
                    $wanted[$name] = $value;
                }
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        $changes = [];
        foreach ($wanted as $name => $value) {
            if ($value !== $current['required_fields'][$name]) {
                $changes[] = ['field' => 'required_fields.' . $name, 'old' => $current['required_fields'][$name], 'new' => $value];
            }
        }
        if ($changes === []) {
            return SomcpTool::json(array_merge([
                'changed' => false,
                'changes' => [],
                'reason' => 'The required address fields already hold every value given. Nothing was written.',
            ], SomcpToolGetAddressRequiredFields::settings()));
        }

        // The rows the screen does not show stay: its Save would drop them,
        // and this tool only changes what the call names.
        $fields = $current['also_required'];
        foreach (SomcpToolGetAddressRequiredFields::FIELDS as $name) {
            if ($wanted[$name]) {
                $fields[] = $name;
            }
        }

        $done = false;
        try {
            // CustomerAddress, as AbstractCustomerAddressHandler: the read
            // looks for the rows under that object name, not Address.
            $done = (bool) (new CustomerAddress())->addFieldsRequiredDatabase($fields);
        } catch (Throwable $e) {
            $done = false;
        }
        $names = implode(', ', array_column($changes, 'field'));
        if (!$done) {
            SomcpLogger::log('address_required_fields_update_failed', SomcpLogger::OUTCOME_FAILURE, 'address required fields: ' . $names, '', $idEmployee);

            return SomcpTool::text(
                'The required fields could not be saved. Read them with somcp_get_address_required_fields before calling again.',
                true
            );
        }
        SomcpLogger::log('address_required_fields_updated', SomcpLogger::OUTCOME_SUCCESS, 'address required fields: ' . $names, '', $idEmployee);

        return SomcpTool::json(array_merge(
            ['changed' => true, 'changes' => $changes],
            SomcpToolGetAddressRequiredFields::settings()
        ));
    }
}

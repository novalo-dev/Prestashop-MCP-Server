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
 * somcp_update_customer_required_fields - sets Set required fields for
 * this section of Customers > Customers, as its Save does: whether Partner
 * offers is required on every account form.
 *
 * Written as SetRequiredFieldsForCustomerHandler writes it, through
 * Customer::addFieldsRequiredDatabase(), in required_field, which has no
 * shop column: one change reaches every shop of the installation.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The read given back and answered.
require_once __DIR__ . '/SomcpToolGetCustomerRequiredFields.php';

class SomcpToolUpdateCustomerRequiredFields
{
    /**
     * @var array<int, string> what somcp_get_customer_required_fields works out itself: accepted when given
     *                         back unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['also_required', 'shared_by_all_shops', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_customer_required_fields',
            Somcp::t('Change the required customer fields'),
            'Sets Set required fields for this section of Customers > Customers, as its Save: whether Partner '
                . 'offers (partner_offers) is required. Required, every account form of the storefront and of the '
                . 'back office refuses an account without partner offers accepted from then on. The setting is '
                . 'shared by every shop of the installation. Other fields stored as required (also_required) are '
                . 'kept. What somcp_get_customer_required_fields returns can be given back. Show the merchant '
                . 'the change and ask before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'required_fields' => [
                        'type' => 'object',
                        'properties' => [
                            'partner_offers' => [
                                'type' => 'boolean',
                                'description' => 'Partner offers: whether an account must accept them. true or false.',
                            ],
                        ],
                        'additionalProperties' => false,
                        'description' => 'The boxes of the screen, as somcp_get_customer_required_fields returns them.',
                    ],
                    'also_required' => [
                        'description' => 'As somcp_get_customer_required_fields returns it, accepted unchanged only: kept by this tool.',
                    ],
                    'shared_by_all_shops' => [
                        'description' => 'As somcp_get_customer_required_fields returns it, accepted unchanged only.',
                    ],
                    'next' => [
                        'description' => 'As somcp_get_customer_required_fields returns it, accepted unchanged only.',
                    ],
                ],
                'required' => ['required_fields'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            // Save of the box above the list of Customers > Customers takes
            // the edit right of AdminCustomers.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminCustomers')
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
        $current = SomcpToolGetCustomerRequiredFields::settings();
        $current['next'] = SomcpToolGetCustomerRequiredFields::NEXT;
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments) && $arguments[$field] !== $current[$field]) {
                $errors[] = $field . ': worked out by the shop, so it is not written here - give it back as read or leave it out';
            }
        }

        $given = $arguments['required_fields'] ?? null;
        $wanted = $current['required_fields'];
        if (!is_array($given) || ($given !== [] && array_is_list($given))) {
            $errors[] = 'required_fields: required, an object such as {"partner_offers": true}';
        } else {
            foreach ($given as $name => $value) {
                $name = (string) $name;
                if (!in_array($name, SomcpToolGetCustomerRequiredFields::FIELDS, true)) {
                    $errors[] = 'required_fields.' . $name . ': not a field of this section - the screen offers '
                        . implode(', ', SomcpToolGetCustomerRequiredFields::FIELDS) . ' only';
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
                'reason' => 'The required customer fields already hold every value given. Nothing was written.',
            ], SomcpToolGetCustomerRequiredFields::settings()));
        }

        // The rows the screen does not show stay: its Save would drop them,
        // and this tool only changes what the call names.
        $fields = $current['also_required'];
        foreach (SomcpToolGetCustomerRequiredFields::FIELDS as $field => $name) {
            if ($wanted[$name]) {
                $fields[] = $field;
            }
        }

        $done = false;
        try {
            $done = (bool) (new Customer())->addFieldsRequiredDatabase($fields);
        } catch (Throwable $e) {
            $done = false;
        }
        $names = implode(', ', array_column($changes, 'field'));
        if (!$done) {
            SomcpLogger::log('customer_required_fields_update_failed', SomcpLogger::OUTCOME_FAILURE, 'customer required fields: ' . $names, '', $idEmployee);

            return SomcpTool::text(
                'The required fields could not be saved. Read them with somcp_get_customer_required_fields before calling again.',
                true
            );
        }
        SomcpLogger::log('customer_required_fields_updated', SomcpLogger::OUTCOME_SUCCESS, 'customer required fields: ' . $names, '', $idEmployee);

        return SomcpTool::json(array_merge(
            ['changed' => true, 'changes' => $changes],
            SomcpToolGetCustomerRequiredFields::settings()
        ));
    }
}

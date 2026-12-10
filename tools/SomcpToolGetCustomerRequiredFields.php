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
 * somcp_get_customer_required_fields - the box Set required fields for
 * this section of Customers > Customers: which fields of the account form
 * the shop requires beyond the core's own.
 *
 * Checked, Partner offers makes the storefront and the back office refuse
 * an account without them: an assistant has to know it before telling a
 * customer a box is optional, or before creating an account without it.
 * Read as the core reads it, from required_field, which has no shop column:
 * the setting is the installation's.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetCustomerRequiredFields
{
    /**
     * @var array<string, string> the boxes of the screen, by field of the
     *                            customer, under the names the customer tools
     *                            give them
     */
    public const FIELDS = ['optin' => 'partner_offers'];

    /**
     * @var string the next step of the read, public so the update accepts it given back unchanged
     */
    public const NEXT = 'Change it with somcp_update_customer_required_fields.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_customer_required_fields',
            Somcp::t('Read the required customer fields'),
            'Reads Set required fields for this section of Customers > Customers: whether Partner offers '
                . '(partner_offers) is required, so the storefront and the back office refuse an account without '
                . 'them, and also_required, any other field of the customer stored as required. The setting is '
                . 'shared by every shop of the installation. Read it before telling a customer a box is optional, '
                . 'or before somcp_create_customer without partner_offers. The answer can be given back whole to '
                . 'somcp_update_customer_required_fields. Read only.',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_READ],
            [self::class, 'handle'],
            // The button sits above the list of Customers > Customers, whose
            // view right lets a merchant open it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminCustomers')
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
     * The required fields of the customer, under the names the update takes
     * back.
     *
     * Public so the tool that changes them compares with and answers with
     * this very reading, rather than a second shape that could drift.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        $stored = [];
        foreach ((new Customer())->getFieldsRequiredDatabase() ?: [] as $row) {
            $stored[] = (string) $row['field_name'];
        }

        $fields = [];
        foreach (self::FIELDS as $field => $name) {
            $fields[$name] = in_array($field, $stored, true);
        }
        // What the screen does not show but the core still enforces (the
        // command allows newsletter), so nothing stored is hidden.
        $others = array_values(array_unique(array_diff($stored, array_keys(self::FIELDS))));
        sort($others);

        return [
            'required_fields' => $fields,
            'also_required' => $others,
            // required_field has no shop column: one change reaches every shop.
            'shared_by_all_shops' => true,
        ];
    }
}

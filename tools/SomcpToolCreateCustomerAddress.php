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
 * somcp_create_customer_address - one address added to a customer, with every
 * field of Customers > Addresses > Add new address.
 *
 * It extends the brand address tool because a customer address is the same
 * Address row: the street lines, postal code, city, phones, DNI, country and
 * state are checked by the supplier's code, and the names and "other" by the
 * brand address rules, so no address tool can come to accept a different
 * address. What a customer address adds is the customer, the alias, the
 * company, the VAT number, and the fields the merchant made required for
 * addresses.
 *
 * The row is written as the core's AddCustomerAddressHandler writes it, the
 * same on 8 and 9: the whole object through validateFields() and
 * validateFieldsLang(), then Address::add() so every hook fires.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends.
require_once __DIR__ . '/SomcpToolCreateManufacturerAddress.php';
require_once __DIR__ . '/SomcpToolGetCustomer.php';
require_once __DIR__ . '/SomcpToolGetAddressRequiredFields.php';

class SomcpToolCreateCustomerAddress extends SomcpToolCreateManufacturerAddress
{
    /** @var array<int, string> Every argument this tool writes. */
    public const CUSTOMER_ADDRESS_ARGUMENTS = [
        'id_customer', 'alias', 'firstname', 'lastname', 'company', 'vat_number', 'address1', 'address2', 'postcode',
        'city', 'country', 'state', 'phone', 'phone_mobile', 'dni', 'other',
    ];

    /**
     * @var array<int, string> keys of an address as somcp_get_customer reads it that the shop works out: accepted
     *                         and ignored, so an address read can be given back to make a copy
     */
    public const CUSTOMER_ADDRESS_READ_ONLY = ['id_address', 'country_name', 'state_name', 'country_iso'];

    /** @var array<string, string> The rules of the fields only a customer address has, told the same in the schema and the errors. */
    private const OWN_RULES = [
        'alias' => 'required, 32 characters at most, without < > = { }',
        'company' => '255 characters at most, without < > = { }',
        'vat_number' => '32 characters at most, letters, digits, spaces and . - only',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_create_customer_address',
            Somcp::t('Create a customer address'),
            'Adds one address to a customer, as Customers > Addresses > Add new address. id_customer comes from '
                . 'somcp_search_customers: never guess one. Every field is the customer\'s: ask the merchant and '
                . 'never invent. somcp_get_address_required_fields says which other fields the merchant made '
                . 'required. To point an order to another address use somcp_set_order_address. One address per '
                . 'call. Not to be retried: if the answer is lost, read somcp_get_customer before anything else, '
                . 'or the address is created twice.',
            self::customerAddressSchema(),
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::ADD, 'AdminAddresses')
        );
    }

    /**
     * The arguments, under the names somcp_get_customer returns in addresses[].
     *
     * @return array<string, mixed>
     */
    public static function customerAddressSchema(): array
    {
        $schema = parent::inputSchema();
        unset($schema['properties']['id_manufacturer']);
        $plain = static function (string $description): array {
            return ['type' => 'string', 'description' => $description];
        };

        $schema['properties'] = [
            'id_customer' => [
                'type' => 'integer',
                'description' => 'Merchant. Required. Identifier of the customer, from somcp_search_customers.',
            ],
            'alias' => $plain('Merchant. Address alias: ' . self::OWN_RULES['alias'] . '.'),
            'company' => $plain('Merchant. Company: ' . self::OWN_RULES['company'] . '.'),
            'vat_number' => $plain('Merchant. VAT number: ' . self::OWN_RULES['vat_number'] . '.'),
        ] + $schema['properties'];
        $schema['properties']['dni']['description'] = 'Merchant. Identification number, 16 characters at most: '
            . 'required when the country asks for one.';
        $schema['properties']['postcode']['description'] = 'Merchant. Postal code, 12 characters at most, in the '
            . 'format of the country: required when the country needs one.';
        $schema['required'] = ['id_customer', 'alias', 'firstname', 'lastname', 'address1', 'city', 'country'];

        return $schema;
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

        $errors = SomcpTool::unknownFields(
            $arguments,
            array_merge(self::CUSTOMER_ADDRESS_ARGUMENTS, self::CUSTOMER_ADDRESS_READ_ONLY)
        );

        // A cast would read an array as 1 and give the address to a customer
        // nobody named: only a whole number is an identifier.
        $idCustomer = SomcpTool::id($arguments, 'id_customer');
        if (!array_key_exists('id_customer', $arguments)) {
            $errors[] = 'id_customer: required - find it with somcp_search_customers';
        } elseif ($idCustomer === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_customer');
        } elseif (is_string($found = SomcpToolGetCustomer::locate(['id_customer' => $idCustomer], $idShop))) {
            $errors[] = $found;
        }

        $fields = self::plan($arguments, $idShop, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('created', $errors);
        }
        $fields['id_customer'] = $idCustomer;

        return self::asEmployee($idEmployee, static function () use ($fields, $idCustomer, $idShop, $idEmployee): array {
            $address = new Address();
            self::fill($address, $fields);
            try {
                $done = (bool) $address->add();
                $failure = $done ? '' : 'PrestaShop refused to save it';
            } catch (Throwable $e) {
                $done = false;
                $failure = $e->getMessage();
            }
            if (!$done) {
                SomcpLogger::log('customer_address_create_failed', SomcpLogger::OUTCOME_FAILURE, 'customer ' . $idCustomer
                    . ': ' . Tools::substr($failure, 0, 500), '', $idEmployee);

                return SomcpTool::text('The address could not be created: ' . $failure . '. Nothing was kept.', true);
            }

            $idAddress = (int) $address->id;
            // The identifiers only: no name, no street.
            SomcpLogger::log('customer_address_created', SomcpLogger::OUTCOME_SUCCESS, 'address ' . $idAddress
                . ' of customer ' . $idCustomer, '', $idEmployee, ['Address', $idAddress]);

            return SomcpTool::json(SomcpTool::created('id_address', $idAddress, [
                'id_customer' => $idCustomer,
                'address' => SomcpToolGetCustomer::address($idCustomer, $idAddress, $idShop),
            ]));
        });
    }

    /**
     * Turns the arguments into the properties of the address row, or says
     * everything that is wrong with them. Nothing is written here.
     *
     * Public for the change of a customer address, which checks the same way.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>
     */
    public static function plan(array $arguments, int $idShop, array &$errors): array
    {
        // Named before the rules of each field, so a call missing several
        // learns every one of them in one answer.
        foreach (['alias', 'firstname', 'lastname', 'address1', 'city'] as $field) {
            if (!array_key_exists($field, $arguments)) {
                $errors[] = $field . ': required';
            }
        }

        // The street lines, postal code, city, phones, DNI, country and state,
        // checked exactly as a supplier's, since they are the same row.
        $fields = self::supplierAddress($arguments, $idShop, $errors);

        $probe = new Address();
        $rules = ['lastname' => self::NAME_RULE, 'firstname' => self::NAME_RULE, 'other' => 'without < > { }'] + self::OWN_RULES;
        foreach ($rules as $field => $rule) {
            $fields[$field] = '';
            if (array_key_exists($field, $arguments)) {
                $text = self::string($arguments[$field]);
                if ($text === null) {
                    $errors[] = $field . ': a text, the same in every language';
                    continue;
                }
                $fields[$field] = trim($text);
            }
            if ($field === 'other' && Tools::strlen((string) $fields['other']) > self::OTHER_MAX_LENGTH) {
                // The form's limit, held the same on both versions.
                $errors[] = 'other: ' . self::OTHER_MAX_LENGTH . ' characters at most';
            } elseif ($fields[$field] !== '' && ($check = $probe->validateField($field, $fields[$field])) !== true) {
                $errors[] = $field . ': ' . $rule . ' - ' . self::reason($check);
            }
        }

        // What the form asks on top of the row's own rules: the country's
        // identification number and postal code, and the fields the merchant
        // made required for addresses.
        $country = (int) $fields['id_country'] > 0 ? new Country((int) $fields['id_country']) : null;
        if ($country !== null && $country->need_identification_number && $fields['dni'] === '') {
            $errors[] = 'dni: required by ' . $country->iso_code;
        }
        if ($country !== null && $country->need_zip_code && $fields['postcode'] === '') {
            $errors[] = 'postcode: required by ' . $country->iso_code;
        }
        foreach (SomcpToolGetAddressRequiredFields::settings()['required_fields'] as $field => $required) {
            if ($required && ($fields[$field] ?? '') === '') {
                $errors[] = $field . ': required - the merchant made it required in Customers > Addresses '
                    . '(somcp_get_address_required_fields)';
            }
        }

        // The checks the core's handler runs before add(), on the whole
        // object, as a last net for a rule of the running version none of the
        // above knew.
        if ($errors === []) {
            $address = new Address();
            self::fill($address, $fields);
            foreach ([$address->validateFields(false, true), $address->validateFieldsLang(false, true)] as $check) {
                if ($check !== true) {
                    $errors[] = 'address: ' . strip_tags((string) $check);
                }
            }
        }

        return $fields;
    }
}

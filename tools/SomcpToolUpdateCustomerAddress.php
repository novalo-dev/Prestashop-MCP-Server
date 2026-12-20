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
 * somcp_update_customer_address - one address of a customer changed, as the
 * Edit form of Customers > Addresses does: only the fields given change.
 *
 * It extends the creation tool rather than copying it: the values given are
 * laid over what the address holds and the whole goes through the creation's
 * plan(), so the two tools cannot come to accept different addresses. The
 * fields are checked together because their rules depend on one another: the
 * country decides whether a state, a postal code or a DNI is required.
 *
 * The write follows the core's EditCustomerAddressHandler, the same on 8 and
 * 9: an address no order uses is updated in place; one an order uses is never
 * changed under that order, so the new values are saved as a new address and
 * the old one is deleted, which PrestaShop turns into a soft delete since
 * orders still point to it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends.
require_once __DIR__ . '/SomcpToolCreateCustomerAddress.php';
require_once __DIR__ . '/SomcpToolGetCustomer.php';

class SomcpToolUpdateCustomerAddress extends SomcpToolCreateCustomerAddress
{
    /** @var array<int, string> The text fields, in the order the answer lists their changes. */
    private const TEXT_FIELDS = [
        'alias', 'company', 'firstname', 'lastname', 'vat_number', 'address1', 'address2', 'postcode', 'city',
        'phone', 'phone_mobile', 'dni', 'other',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_customer_address',
            Somcp::t('Change a customer address'),
            'Changes one customer address, as Customers > Addresses > Edit, with the fields of '
                . 'somcp_create_customer_address. id_address comes from somcp_get_customer: never guess one. Only '
                . 'what is given changes; ask the merchant, never invent. An address used by an order is replaced '
                . '(replaced: true): use the new id_address afterwards. To point an order to another address use '
                . 'somcp_set_order_address. Not to be retried when it replaced: if the answer is lost, read '
                . 'somcp_get_customer first.',
            self::inputSchema(),
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminAddresses')
        );
    }

    /**
     * The creation schema, made to name an existing address and to keep what is left out.
     *
     * Derived rather than written again, so a field added to the creation is
     * offered here too, with the same rules.
     *
     * @return array<string, mixed>
     */
    protected static function inputSchema(): array
    {
        $schema = self::customerAddressSchema();
        $properties = $schema['properties'];
        $kept = ' Left out: unchanged.';
        foreach ($properties as $field => $property) {
            if (!isset($property['description'])) {
                continue;
            }
            // Required at creation, kept here: "Required." would tell the
            // assistant to ask for what the address already holds.
            $properties[$field]['description'] = str_replace(['Merchant. Required. ', 'required, '], ['Merchant. ', ''], (string) $property['description']) . $kept;
        }
        $properties['id_customer']['description'] = 'The customer of the address, as somcp_get_customer gives it: '
            . 'accepted when it is the same, refused otherwise, since an address does not move to another customer.';
        $properties['country']['description'] = 'Merchant. Country, its ISO code of 2 letters (for example US), '
            . 'as somcp_list_countries gives it. A new country takes the state given with it, none otherwise.' . $kept;

        $schema['properties'] = [
            'id_address' => [
                'type' => 'integer',
                'description' => 'The address to change, from the addresses of somcp_get_customer.',
            ],
        ] + $properties;
        $schema['required'] = ['id_address'];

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

        $idAddress = SomcpTool::id($arguments, 'id_address');
        $address = null;
        if (!array_key_exists('id_address', $arguments)) {
            $errors[] = 'id_address: required - find it in the addresses of somcp_get_customer';
        } elseif ($idAddress === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_address');
        } elseif (($address = self::existingAddress($idAddress, $idShop)) === null) {
            $errors[] = SomcpTool::notFound('id_address', 'customer address', $idAddress, 'somcp_get_customer');
        }
        if ($address === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idCustomer = (int) $address->id_customer;
        if (array_key_exists('id_customer', $arguments) && SomcpTool::id($arguments, 'id_customer') !== $idCustomer) {
            $errors[] = 'id_customer: an address cannot move to another customer - create one with somcp_create_customer_address';
        }

        $changes = [];
        $values = $errors === [] ? self::planUpdate($arguments, $address, $idShop, $errors, $changes) : [];
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }
        if ($values === []) {
            return SomcpTool::json([
                'changed' => false,
                'id_address' => $idAddress,
                'reason' => 'The address already holds every value given. Nothing was written.',
            ]);
        }

        return self::asEmployee($idEmployee, static function () use ($address, $values, $changes, $idCustomer, $idShop, $idEmployee): array {
            return self::applyUpdate($address, $values, $changes, $idCustomer, $idShop, $idEmployee);
        });
    }

    /**
     * The address, when it is a live address of a customer of the shop of the token.
     *
     * A brand, supplier or warehouse address, a deleted one and one of a
     * customer of another shop are answered as unknown, by the same test as
     * somcp_get_customer, so this tool never reaches an address that read
     * would not show.
     *
     * @param int $idAddress
     * @param int $idShop
     *
     * @return Address|null
     */
    public static function existingAddress(int $idAddress, int $idShop): ?Address
    {
        $address = new Address($idAddress);
        if (!Validate::isLoadedObject($address) || (int) $address->deleted === 1 || (int) $address->id_customer <= 0) {
            return null;
        }

        return SomcpToolGetCustomer::locate(['id_customer' => (int) $address->id_customer], $idShop) instanceof Customer
            ? $address
            : null;
    }

    /**
     * Works out the properties that will change, or says everything that is wrong with the call.
     *
     * Nothing is written here. The values given are laid over the stored
     * address and the whole goes through the creation's plan(); then only the
     * fields the call named are compared with the shop, so a value the
     * merchant did not touch is never rewritten.
     *
     * @param array<string, mixed> $arguments
     * @param Address $address
     * @param int $idShop
     * @param array<int, string> $errors
     * @param array<int, array<string, mixed>> $changes
     *
     * @return array<string, mixed> the properties to set on the address, empty when nothing changes
     */
    private static function planUpdate(array $arguments, Address $address, int $idShop, array &$errors, array &$changes): array
    {
        $current = SomcpToolGetCustomer::address((int) $address->id_customer, (int) $address->id, $idShop) ?? [];

        $merged = [];
        foreach (self::CUSTOMER_ADDRESS_ARGUMENTS as $field) {
            if (isset($current[$field]) && $current[$field] !== '') {
                $merged[$field] = $current[$field];
            }
        }
        $countryChanges = array_key_exists('country', $arguments)
            && Tools::strtoupper(trim((string) self::string($arguments['country']))) !== Tools::strtoupper((string) ($current['country'] ?? ''));
        if ($countryChanges && !array_key_exists('state', $arguments)) {
            // A stored state belongs to the stored country: the handler keeps
            // none for a country without states, and a country with states
            // needs one of its own.
            unset($merged['state']);
        }
        $given = $arguments;
        unset($given['id_address'], $given['id_customer']);
        foreach (self::CUSTOMER_ADDRESS_READ_ONLY as $key) {
            unset($given[$key]);
        }

        $fields = self::plan(array_merge($merged, $given), $idShop, $errors);
        if ($errors !== []) {
            return [];
        }

        $values = [];
        foreach (self::TEXT_FIELDS as $field) {
            if (!array_key_exists($field, $given)) {
                continue;
            }
            $old = (string) $address->{$field};
            if ($old !== (string) $fields[$field]) {
                $values[$field] = (string) $fields[$field];
                $changes[] = ['field' => $field, 'old' => $old, 'new' => (string) $fields[$field]];
            }
        }

        // Shown as ISO codes, the way the address tools take and return them.
        // The state is compared whenever the country is given, since a new
        // country without states clears it.
        if (array_key_exists('country', $given) && (int) $address->id_country !== (int) $fields['id_country']) {
            $values['id_country'] = (int) $fields['id_country'];
            $changes[] = [
                'field' => 'country',
                'old' => (string) ($current['country'] ?? ''),
                'new' => (string) Country::getIsoById((int) $fields['id_country']),
            ];
        }
        if ((array_key_exists('state', $given) || array_key_exists('country', $given))
            && (int) $address->id_state !== (int) $fields['id_state']) {
            $values['id_state'] = (int) $fields['id_state'];
            $changes[] = [
                'field' => 'state',
                'old' => ($current['state'] ?? '') === '' ? null : (string) $current['state'],
                'new' => (int) $fields['id_state'] > 0 ? Tools::strtoupper(trim((string) self::string($given['state'] ?? ''))) : null,
            ];
        }

        return $values;
    }

    /**
     * Writes the change as the core's handler does and answers with what was stored.
     *
     * @param Address $address
     * @param array<string, mixed> $values
     * @param array<int, array<string, mixed>> $changes
     * @param int $idCustomer
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function applyUpdate(Address $address, array $values, array $changes, int $idCustomer, int $idShop, int $idEmployee): array
    {
        $idAddress = (int) $address->id;
        // The orders keep the address they were placed with: the handler never
        // edits a used address in place.
        $orders = $address->isUsed() ? self::ordersUsing($idAddress) : 0;
        $replacement = null;
        $failure = '';
        try {
            if ($orders > 0) {
                // A copy of every stored field, then the new values: the new
                // row is the address as the merchant sees it after the change.
                $replacement = new Address();
                $copy = [];
                foreach (array_keys(Address::$definition['fields']) as $field) {
                    $copy[$field] = $address->{$field};
                }
                self::fill($replacement, array_merge($copy, $values, ['deleted' => false]));
                $target = $replacement;
            } else {
                self::fill($address, $values);
                $target = $address;
            }
            foreach ([$target->validateFields(false, true), $target->validateFieldsLang(false, true)] as $check) {
                if ($check !== true) {
                    $failure = strip_tags((string) $check);
                    break;
                }
            }
            if ($failure === '' && $replacement !== null) {
                if (!$replacement->add()) {
                    $failure = 'PrestaShop refused to save the new address';
                } elseif (!(new Address($idAddress))->delete()) {
                    $failure = 'the new address ' . (int) $replacement->id . ' was saved but PrestaShop refused to delete the old one';
                }
            } elseif ($failure === '' && !$address->update()) {
                $failure = 'PrestaShop refused to save it';
            }
        } catch (Throwable $e) {
            $failure = $e->getMessage();
        }

        if ($failure !== '') {
            SomcpLogger::log('customer_address_update_failed', SomcpLogger::OUTCOME_FAILURE, 'address ' . $idAddress
                . ': ' . Tools::substr($failure, 0, 500), '', $idEmployee);

            return SomcpTool::text('The address could not be changed: ' . $failure . '. Read the customer again with '
                . 'somcp_get_customer, tell the merchant what it holds now, and do not call again before.', true);
        }

        $idNew = $replacement !== null ? (int) $replacement->id : $idAddress;
        // The identifiers and the names of the fields only: no name, no street.
        SomcpLogger::log('customer_address_updated', SomcpLogger::OUTCOME_SUCCESS, 'address ' . $idAddress
            . ($idNew !== $idAddress ? ' replaced by ' . $idNew : '') . ' of customer ' . $idCustomer . ': '
            . implode(', ', array_column($changes, 'field')), '', $idEmployee, ['Address', $idNew]);

        $answer = [
            'changed' => true,
            'id_address' => $idNew,
            'changes' => $changes,
            // Read back rather than echoed from the arguments: what the
            // assistant shows the merchant is what the shop stored.
            'address' => SomcpToolGetCustomer::address($idCustomer, $idNew, $idShop),
        ];
        if ($idNew !== $idAddress) {
            $answer['replaced'] = true;
            $answer['previous_id_address'] = $idAddress;
            $answer['warning'] = 'This address is used by ' . $orders . ' orders, which keep it as it was: the '
                . 'customer now has it as a new address, id_address ' . $idNew . '.';
        }

        return SomcpTool::json($answer);
    }

    /**
     * How many orders deliver to or invoice the address, which Address::isUsed() only answers yes or no to.
     *
     * Public so the deletion of an address counts the orders the same way.
     *
     * @param int $idAddress
     *
     * @return int
     */
    public static function ordersUsing(int $idAddress): int
    {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_address_delivery` = '
            . $idAddress . ' OR `id_address_invoice` = ' . $idAddress);
    }
}

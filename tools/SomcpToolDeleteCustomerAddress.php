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
 * somcp_delete_customer_address - deletes one address of a customer, as the
 * Delete action of Customers > Addresses does.
 *
 * The address is found by the same test as somcp_update_customer_address, so
 * this tool never reaches a brand or supplier address under the customer
 * permission, nor an address of a customer of another shop.
 *
 * The core's DeleteAddressHandler, the same on 8 and 9, only calls
 * Address::delete(): an address an order still uses is flagged deleted rather
 * than removed, so the order keeps it. Either way the customer no longer has
 * it, which is what the answer is read back from. Which carts lose the address
 * differs: 9 takes it off every cart not yet ordered, 8.0 only when no order
 * uses the address, so the carts are counted before and after, not foretold.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// test of which addresses are customer addresses of the shop lives there.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolGetCustomer.php';
require_once __DIR__ . '/SomcpToolUpdateCustomerAddress.php';

class SomcpToolDeleteCustomerAddress
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_customer_address',
            Somcp::t('Delete a customer address'),
            'Deletes one customer address, as the Delete action of Customers > Addresses does. Irreversible: read '
                . 'it with somcp_get_customer and have the merchant confirm, naming the alias and the city. id_address '
                . 'comes from the addresses of somcp_get_customer: never guess one. Brand and supplier addresses are '
                . 'refused. An address used by orders is kept for them and hidden from the customer. To change an '
                . 'address use somcp_update_customer_address, to point an order to another one '
                . 'somcp_set_order_address. One address per call. Not to be retried: if the answer is lost, read '
                . 'somcp_get_customer first.',
            [
                'type' => 'object',
                'properties' => [
                    'id_address' => [
                        'type' => 'integer',
                        'description' => 'The address to delete, from the addresses of somcp_get_customer.',
                    ],
                ],
                'required' => ['id_address'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            // The right the back office checks on the delete action of the
            // addresses list: edit alone does not allow it.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminAddresses')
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

        $errors = SomcpTool::unknownFields($arguments, ['id_address']);

        // A cast would read an array as 1 and delete an address nobody asked
        // for: only a whole number is an identifier. Refused, not ignored: a
        // second call for an address already deleted must not read as a success.
        $idAddress = SomcpTool::id($arguments, 'id_address');
        $address = null;
        if (!array_key_exists('id_address', $arguments)) {
            $errors[] = 'id_address: required - find it in the addresses of somcp_get_customer';
        } elseif ($idAddress === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_address');
        } elseif (($address = SomcpToolUpdateCustomerAddress::existingAddress($idAddress, $idShop)) === null) {
            $errors[] = SomcpTool::notFound('id_address', 'customer address', $idAddress, 'somcp_get_customer');
        }
        if ($errors !== [] || $address === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($address, $idAddress, $idShop, $idEmployee): array {
            return self::delete($address, $idAddress, $idShop, $idEmployee);
        });
    }

    /**
     * Deletes the address as the core's handler does and answers with what it was.
     *
     * @param Address $address
     * @param int $idAddress
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function delete(Address $address, int $idAddress, int $idShop, int $idEmployee): array
    {
        $idCustomer = (int) $address->id_customer;
        // Read and counted before deleting: afterwards the address is no longer
        // among the customer's, and the carts no longer point to it.
        $before = SomcpToolGetCustomer::address($idCustomer, $idAddress, $idShop);
        $orders = SomcpToolUpdateCustomerAddress::ordersUsing($idAddress);
        $cartsBefore = self::openCartsUsing($idAddress);

        $failure = '';
        try {
            if (!$address->delete()) {
                $failure = 'PrestaShop refused to delete it';
            }
        } catch (Throwable $e) {
            $failure = $e->getMessage();
        }

        // Asked of the shop rather than inferred from delete(): the same test
        // as the other address tools, so "deleted" means the customer no
        // longer has it, whether the row went or was kept for the orders.
        $gone = SomcpToolUpdateCustomerAddress::existingAddress($idAddress, $idShop) === null;
        $carts = max(0, $cartsBefore - self::openCartsUsing($idAddress));
        if ($failure === '' && !$gone) {
            $failure = 'the address is still among the addresses of the customer';
        }

        if ($failure !== '') {
            SomcpLogger::log('customer_address_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'address ' . $idAddress
                . ' of customer ' . $idCustomer . ($gone ? ', removed with a problem' : ', still in the shop'), '', $idEmployee);

            return SomcpTool::text($gone
                ? 'The address was deleted, but PrestaShop reported a problem while doing it: ' . $failure . '. Tell '
                    . 'the merchant; there is nothing to call again.'
                : 'The address could not be deleted: ' . $failure . '. Read the customer again with '
                    . 'somcp_get_customer and tell the merchant before anything else.', true);
        }

        // The identifiers and the counts only: no name, no street.
        SomcpLogger::log('customer_address_deleted', SomcpLogger::OUTCOME_SUCCESS, 'address ' . $idAddress
            . ' of customer ' . $idCustomer . ', used by ' . $orders . ' orders, ' . $carts . ' open carts', '', $idEmployee);

        $answer = [
            'deleted' => true,
            'id_address' => $idAddress,
            'id_customer' => $idCustomer,
            'address' => $before,
        ];
        $warnings = [];
        if ($orders > 0) {
            $warnings[] = $orders . ' orders use this address: it is kept for them, hidden from the customer and '
                . 'from the lists.';
        }
        if ($carts > 0) {
            $warnings[] = $carts . ' carts not yet ordered pointed to it: they have no address any more until the '
                . 'customer picks one.';
        }
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * How many carts not turned into an order deliver to or invoice the address.
     *
     * Asked before and after Address::delete(): the difference is the carts
     * it took the address off, whose customers will have to pick one again.
     *
     * @param int $idAddress
     *
     * @return int
     */
    private static function openCartsUsing(int $idAddress): int
    {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cart` c'
            . ' WHERE (c.`id_address_delivery` = ' . $idAddress . ' OR c.`id_address_invoice` = ' . $idAddress . ')'
            . ' AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'orders` o WHERE o.`id_cart` = c.`id_cart`)');
    }
}

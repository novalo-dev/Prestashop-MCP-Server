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
 * somcp_delete_customer - the Delete of a row, or Delete selected, of
 * Customers > Customers, with the choice of its dialog, one customer per call.
 *
 * The core's DeleteCustomerHandler, the same on 8.0 and 9.0, either calls
 * Customer::delete() (allow_registration_after) or flags the account deleted
 * and calls Customer::update() (deny_registration_after). The tool does
 * exactly that, so what is removed or kept is what the back office removes
 * or keeps, and says it in the warning.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The employee wrapper, shared with every write tool.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
// The same test of the shop as the read, and the account in its shape.
require_once __DIR__ . '/SomcpToolGetCustomer.php';

class SomcpToolDeleteCustomer
{
    /** @var array<int, string> The two values of the dialog How do you want to delete the selected customers? */
    private const METHODS = ['allow_registration_after', 'deny_registration_after'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_customer',
            Somcp::t('Delete a customer'),
            'Deletes one customer of Customers > Customers, as its Delete, by one of the two methods of its '
                . 'dialog (see delete_method); his orders are always kept. Cannot be undone: read him with '
                . 'somcp_get_customer, have the merchant confirm him by name and e-mail and choose the method, '
                . 'quoting what each does. id_customer from somcp_search_customers. Not to be retried: if the '
                . 'answer is lost, read somcp_search_customers first. To disable an account and keep it use '
                . 'somcp_update_customer (active).',
            [
                'type' => 'object',
                'properties' => [
                    'id_customer' => [
                        'type' => 'integer',
                        'description' => 'The customer to delete, from somcp_search_customers.',
                    ],
                    'delete_method' => [
                        'type' => 'string',
                        'enum' => self::METHODS,
                        'description' => 'allow_registration_after: all data removed, the e-mail can register '
                            . 'again. deny_registration_after: kept in the database, the e-mail cannot register '
                            . 'again. Chosen by the merchant, never by default.',
                    ],
                ],
                'required' => ['id_customer', 'delete_method'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminCustomers')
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

        // Every mistake in one answer (#169), so the call is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['id_customer', 'delete_method']);

        // A cast would read an array as 1 and delete a customer nobody asked
        // for: only a whole number is an identifier.
        $idCustomer = SomcpTool::id($arguments, 'id_customer');
        $customer = null;
        if (!array_key_exists('id_customer', $arguments)) {
            $errors[] = 'id_customer: required - find it with somcp_search_customers';
        } elseif ($idCustomer === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_customer');
        } else {
            // Refused, not ignored: a second call for a customer already
            // deleted must not read as a success.
            $found = SomcpToolGetCustomer::locate(['id_customer' => $idCustomer], $idShop);
            if (is_string($found)) {
                $errors[] = $found;
            } else {
                $customer = $found;
            }
        }

        // No default, unlike the dialog: the two methods do opposite things
        // with personal data, and that is the merchant's choice.
        $method = $arguments['delete_method'] ?? null;
        if (!array_key_exists('delete_method', $arguments)) {
            $errors[] = 'delete_method: required - allow_registration_after (all data removed, the e-mail can '
                . 'register again) or deny_registration_after (kept in the database, the e-mail cannot register again)';
        } elseif (!is_string($method) || !in_array($method, self::METHODS, true)) {
            $errors[] = 'delete_method: one of ' . implode(', ', self::METHODS);
        }

        if ($errors !== [] || $customer === null || !is_string($method)) {
            return SomcpTool::refused('deleted', $errors);
        }

        // Read before it goes: the answer names who was deleted, and what the
        // warnings count is gone once the core has deleted it.
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        $account = SomcpToolGetCustomer::account($customer, $idLang, SomcpToolGetCustomer::currencyIso($idShop));
        $before = [
            'firstname' => $account['firstname'],
            'lastname' => $account['lastname'],
            'email' => $account['email'],
        ];
        // The test Customer::delete() makes to keep or delete the addresses.
        $orders = count(Order::getCustomerOrders($idCustomer) ?: []);
        $counts = [
            'addresses' => self::count('address', $idCustomer, ' AND `deleted` = 0'),
            'carts' => self::count('cart', $idCustomer),
            'threads' => self::count('customer_thread', $idCustomer),
            'cart_rules' => self::count('cart_rule', $idCustomer),
        ];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($customer, $idCustomer, $idShop, $idEmployee, $method, $before, $orders, $counts): array {
            try {
                if ($method === 'allow_registration_after') {
                    $done = (bool) $customer->delete();
                } else {
                    // What DeleteCustomerHandler does for this method, and nothing else.
                    $customer->deleted = true;
                    $done = (bool) $customer->update();
                }
                $failure = $done ? '' : 'PrestaShop refused to delete it';
            } catch (Throwable $e) {
                $done = false;
                $failure = $e->getMessage();
            }
            // Asked of the shop rather than inferred from the core's answer:
            // the same test as the read, so "deleted" means the merchant no
            // longer sees him.
            if ($done && !is_string(SomcpToolGetCustomer::locate(['id_customer' => $idCustomer], $idShop))) {
                $done = false;
                $failure = 'he is still in the customer list';
            }
            if (!$done) {
                SomcpLogger::log('customer_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'customer ' . $idCustomer
                    . ' (' . $method . '): ' . Tools::substr($failure, 0, 500), '', $idEmployee);

                return SomcpTool::text(
                    'The customer could not be deleted: ' . $failure . '. Read him with somcp_get_customer before '
                        . 'calling again.',
                    true
                );
            }
            // The identifier, the method and the counts only: no name, no e-mail.
            SomcpLogger::log('customer_deleted', SomcpLogger::OUTCOME_SUCCESS, 'customer ' . $idCustomer . ' ('
                . $method . '): ' . $orders . ' orders, ' . $counts['addresses'] . ' addresses, ' . $counts['carts']
                . ' carts, ' . $counts['threads'] . ' threads, ' . $counts['cart_rules'] . ' cart rules', '', $idEmployee);

            if ($method === 'deny_registration_after') {
                $warning = 'He no longer appears in the customer list and cannot register again with '
                    . $before['email'] . '; his data is kept in the database.';
            } elseif ($orders > 0) {
                $warning = 'His ' . $orders . ' orders are kept, with their addresses; his carts, messages and '
                    . 'vouchers are deleted.';
            } else {
                $warning = 'His addresses, carts, messages and vouchers are deleted.';
            }

            return SomcpTool::json([
                'deleted' => true,
                'id_customer' => $idCustomer,
                'delete_method' => $method,
                'customer' => $before,
                'warning' => $warning,
            ]);
        });
    }

    /**
     * The rows of one table that belong to the customer.
     *
     * @param string $table a table of the core with an id_customer column
     * @param int $idCustomer
     * @param string $more a further condition, written here, never from a request
     *
     * @return int
     */
    private static function count(string $table, int $idCustomer, string $more = ''): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . bqSQL($table) . '` WHERE `id_customer` = ' . $idCustomer . $more
        );
    }
}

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
 * somcp_transform_guest_to_customer - the button Transform to a customer
 * account of the page of a guest in Customers > Customers.
 *
 * The core's TransformGuestToCustomerHandler, the same on 8.0 and 9.0, refuses
 * a guest whose e-mail a registered account already uses, then calls
 * Customer::transformToCustomer() with no password: the customer gets the
 * group of PS_CUSTOMER_GROUP and an e-mail with a link to set his password.
 * The tool does exactly that, so the account and the e-mail are the back
 * office's own.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The employee wrapper, shared with every write tool.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
// The same test of the shop as the read, and the account in its shape.
require_once __DIR__ . '/SomcpToolGetCustomer.php';

class SomcpToolTransformGuestToCustomer
{
    /** The template Customer::transformToCustomer() sends on both versions. */
    private const TEMPLATE = 'guest_to_customer';

    /** PS_MAIL_METHOD when the shop is set to Never send emails. */
    private const MAIL_NEVER = 3;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_transform_guest_to_customer',
            Somcp::t('Transform a guest into a customer account'),
            'Turns a guest of Customers > Customers into a registered account, as the button Transform to a '
                . 'customer account: he joins the default customer group and receives, in his language, an e-mail '
                . 'with a link to set his password; no password goes through here. Read him first with '
                . 'somcp_get_customer and have the merchant confirm him by name and by the e-mail it goes to. '
                . 'id_customer from somcp_search_customers (is_guest). Not to be retried: a second call is refused. '
                . 'New account: somcp_create_customer; groups: somcp_update_customer.',
            [
                'type' => 'object',
                'properties' => [
                    'id_customer' => [
                        'type' => 'integer',
                        'description' => 'The guest to transform, from somcp_search_customers.',
                    ],
                ],
                'required' => ['id_customer'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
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
        $idShop = (int) Somcp::currentShop()->id;
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake in one answer (#169), so the call is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['id_customer']);

        // A cast would read an array as 1 and transform a customer nobody
        // asked for: only a whole number is an identifier.
        $idCustomer = SomcpTool::id($arguments, 'id_customer');
        $customer = null;
        if (!array_key_exists('id_customer', $arguments)) {
            $errors[] = 'id_customer: required - find it with somcp_search_customers';
        } elseif ($idCustomer === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_customer');
        } else {
            $found = SomcpToolGetCustomer::locate(['id_customer' => $idCustomer], $idShop);
            if (is_string($found)) {
                $errors[] = $found;
            } elseif (!$found->is_guest) {
                // Refused, not ignored: a second call must not read as a success.
                $errors[] = 'id_customer: this customer already has an account - nothing to transform';
            } else {
                // The handler's own test, so what is refused here is what the
                // button refuses, shared customers included.
                $taken = (int) Customer::customerExists((string) $found->email, true, true);
                if ($taken > 0) {
                    $errors[] = 'id_customer: a customer account already exists with this e-mail address (id_customer '
                        . $taken . ') - this guest cannot be transformed';
                } else {
                    $customer = $found;
                }
            }
        }

        if ($errors !== [] || $customer === null) {
            return SomcpTool::refused('changed', $errors);
        }

        // The customer's own language: the e-mail is for him. The button uses
        // the employee's, which writes to a French customer in English.
        $idLang = (int) $customer->id_lang;
        if (!in_array($idLang, array_map('intval', Language::getLanguages(true, $idShop, true)), true)) {
            $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        }
        $mailOff = (int) Configuration::get('PS_MAIL_METHOD', null, null, $idShop) === self::MAIL_NEVER;

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($customer, $idCustomer, $idShop, $idLang, $idEmployee, $mailOff): array {
            try {
                $done = (bool) $customer->transformToCustomer($idLang);
            } catch (Throwable $e) {
                $done = false;
            }
            // Read back rather than trusted: the answer and the journal say
            // what the shop stored.
            $stored = new Customer($idCustomer);
            if (!$done || (bool) $stored->is_guest) {
                SomcpLogger::log('guest_transform_failed', SomcpLogger::OUTCOME_FAILURE, 'customer ' . $idCustomer
                    . ((bool) $stored->is_guest ? ', still a guest' : ', no longer a guest'), '', $idEmployee);

                return SomcpTool::text(
                    'The guest could not be transformed: PrestaShop reported an error while updating the account. '
                        . 'Nothing was sent.',
                    true
                );
            }
            // The identifier only: no name, no e-mail.
            SomcpLogger::log('guest_transformed', SomcpLogger::OUTCOME_SUCCESS, 'customer ' . $idCustomer, '', $idEmployee, ['Customer', $idCustomer]);

            $answer = [
                'changed' => true,
                'id_customer' => $idCustomer,
                'customer' => SomcpToolGetCustomer::account($stored, $idLang, SomcpToolGetCustomer::currencyIso($idShop)),
                'email_sent' => !$mailOff,
                'email' => [
                    'template' => self::TEMPLATE,
                    'language' => (string) Language::getIsoById($idLang),
                ],
            ];
            if ($mailOff) {
                $answer['warning'] = 'PrestaShop sends no e-mail: the customer did not receive the link to set his '
                    . 'password - he can use Forgot your password? on the login page.';
            }

            return SomcpTool::json($answer);
        });
    }
}

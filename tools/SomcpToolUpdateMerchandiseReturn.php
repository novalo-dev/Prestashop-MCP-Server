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
 * somcp_update_merchandise_return - changes the status of one merchandise
 * return as Status then Save on Customer Service > Merchandise Returns >
 * Edit: accept it, confirm the package arrived, deny it or close it. The
 * customer is e-mailed, as the back office does.
 *
 * An assistant that read a return and answered the customer could not move
 * it on: the merchant had to open the page for one select.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The return found and read as the read finds it, and the rule that tells a
// field given back unchanged.
require_once __DIR__ . '/SomcpToolGetMerchandiseReturn.php';
require_once __DIR__ . '/SomcpToolGetSeoSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateMerchandiseReturn
{
    /**
     * @var array<int, string> what somcp_get_merchandise_return answers beside the two fields written:
     *                         accepted when given back unchanged, so its answer can be given back whole
     */
    private const COMPUTED = [
        'id_order', 'order_reference', 'order_date', 'id_customer', 'customer_name', 'explanation', 'status',
        'status_color', 'date_add', 'date_upd', 'products', 'returns_form', 'language', 'next',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_merchandise_return',
            Somcp::t('Change the status of a merchandise return'),
            'Changes the status of one merchandise return, as Status then Save on Customer Service > Merchandise '
                . 'Returns > Edit: accept it (Waiting for package), confirm the package arrived, deny it or close '
                . 'it. The customer is e-mailed the new status, as the back office does; unlike Save, the status '
                . 'it already holds changes nothing and sends no mail. What somcp_get_merchandise_return returns '
                . 'can be given back. Show the merchant the new status and ask before calling.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order_return' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the return, from somcp_list_merchandise_returns.',
                    ],
                    'status_id' => [
                        'type' => 'integer',
                        'description' => 'Status: the id_order_return_state of a status of '
                            . 'somcp_list_return_statuses.',
                    ],
                    'id_order' => self::givenBack(),
                    'order_reference' => self::givenBack(),
                    'order_date' => self::givenBack(),
                    'id_customer' => self::givenBack(),
                    'customer_name' => self::givenBack(),
                    'explanation' => self::givenBack(),
                    'status' => self::givenBack(),
                    'status_color' => self::givenBack(),
                    'date_add' => self::givenBack(),
                    'date_upd' => self::givenBack(),
                    'products' => self::givenBack(),
                    'language' => [
                        'type' => 'string',
                        'description' => 'As somcp_get_merchandise_return returns it: the language the fields '
                            . 'given back were read in. The shop default language when left out.',
                    ],
                    'next' => self::givenBack(),
                ],
                'required' => ['id_order_return', 'status_id'],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Save of the form takes the edit right of AdminReturn.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminReturn')
        );
    }

    /**
     * @return array<string, string>
     */
    private static function givenBack(): array
    {
        return ['description' => 'As somcp_get_merchandise_return returns it, accepted unchanged only: worked out by the shop.'];
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(['id_order_return', 'status_id'], self::COMPUTED));

        $idReturn = SomcpTool::id($arguments, 'id_order_return');
        $return = null;
        if (!array_key_exists('id_order_return', $arguments)) {
            $errors[] = 'id_order_return: required - find it with somcp_list_merchandise_returns';
        } elseif ($idReturn === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order_return');
        } else {
            $return = SomcpToolGetMerchandiseReturn::find($idReturn, $idShop);
            if ($return === null) {
                $errors[] = SomcpTool::notFound('id_order_return', 'merchandise return', $idReturn, 'somcp_list_merchandise_returns');
            }
        }

        $idStatus = SomcpTool::id($arguments, 'status_id');
        if (!array_key_exists('status_id', $arguments)) {
            $errors[] = 'status_id: required - find it with somcp_list_return_statuses';
        } elseif ($idStatus === 0) {
            $errors[] = SomcpTool::notAnIdentifier('status_id');
        } elseif (!Validate::isLoadedObject(new OrderReturnState($idStatus))) {
            // The core takes any number; the screen only offers the statuses
            // the shop has, and a return in no status could not be read back.
            $errors[] = SomcpTool::notFound('status_id', 'return status', $idStatus, 'somcp_list_return_statuses');
        }

        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($return !== null && $language !== null) {
            $read = SomcpToolGetMerchandiseReturn::read($return, $language[0], $language[1]);
            foreach (self::COMPUTED as $field) {
                // The language is checked with the read it decides.
                if ($field === 'language' || !array_key_exists($field, $arguments)) {
                    continue;
                }
                // A download_ref is renewed at every read: the one given back
                // is the same form when it names this return.
                $same = $field === 'returns_form'
                    ? ($arguments[$field] === null ? $read[$field] === null
                        : $read[$field] !== null && SomcpUpload::same($arguments[$field], 'return_form', (string) $return->id))
                    : SomcpToolGetSeoSettings::sameAsRead($arguments[$field], $read[$field]);
                if (!$same) {
                    $errors[] = $field . ($field === 'status'
                        ? ': worked out by the shop - change it with status_id'
                        : ': worked out by the shop');
                }
            }
        }
        if ($errors !== [] || $return === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $previous = (int) $return->state;
        $idDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        // The status already held: Save would still e-mail the customer, the
        // read given back must change nothing.
        if ($previous === $idStatus) {
            return SomcpTool::json([
                'id_order_return' => (int) $return->id,
                'changed' => false,
                'status_id' => $idStatus,
                'status' => self::statusName($idStatus, $idDefault),
                'previous_status_id' => $previous,
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($return, $idStatus, $previous, $idDefault, $idEmployee): array {
            return self::apply($return, $idStatus, $previous, $idDefault, $idEmployee);
        });
    }

    /**
     * Saves the status and e-mails the customer, as Save of the form does.
     *
     * @param OrderReturn $return
     * @param int $idStatus
     * @param int $previous
     * @param int $idDefault
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(OrderReturn $return, int $idStatus, int $previous, int $idDefault, int $idEmployee): array
    {
        $idReturn = (int) $return->id;
        $return->state = $idStatus;
        try {
            $done = (bool) $return->save();
        } catch (Throwable $e) {
            $done = false;
        }
        if (!$done) {
            SomcpLogger::log('merchandise_return_update_failed', SomcpLogger::OUTCOME_FAILURE, 'merchandise return ' . $idReturn, '', $idEmployee);

            return SomcpTool::text(
                'The status of the merchandise return could not be changed. Read it with '
                    . 'somcp_get_merchandise_return before calling again.',
                true
            );
        }

        // A mail that does not leave leaves the status saved, as on the page:
        // the answer says so, so the merchant can tell the customer.
        try {
            $sent = self::mail($return, $idStatus);
        } catch (Throwable $e) {
            $sent = false;
        }

        // Numbers only: the journal keeps no customer data.
        SomcpLogger::log(
            'merchandise_return_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'merchandise return ' . $idReturn . ': status ' . $previous . ' to ' . $idStatus . ($sent ? '' : ', mail not sent'),
            '',
            $idEmployee
        );

        return SomcpTool::json([
            'id_order_return' => $idReturn,
            'changed' => true,
            'status_id' => $idStatus,
            'status' => self::statusName($idStatus, $idDefault),
            'previous_status_id' => $previous,
            'email_sent' => $sent,
        ]);
    }

    /**
     * The order_return_state e-mail, with the very arguments of
     * AdminReturnController::postProcess().
     *
     * @param OrderReturn $return
     * @param int $idStatus
     *
     * @return bool
     */
    private static function mail(OrderReturn $return, int $idStatus): bool
    {
        $order = new Order((int) $return->id_order);
        $customer = new Customer((int) $return->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            return false;
        }
        $idLang = (int) $order->id_lang;
        $language = new Language($idLang);
        $state = new OrderReturnState($idStatus);
        $names = is_array($state->name) ? $state->name : [];
        $subject = Somcp::legacyContext()->getTranslator()->trans(
            'Your order return status has changed',
            [],
            'Emails.Subject',
            (string) $language->locale
        );

        return (bool) Mail::send(
            $idLang,
            'order_return_state',
            $subject,
            [
                '{lastname}' => (string) $customer->lastname,
                '{firstname}' => (string) $customer->firstname,
                '{id_order_return}' => (int) $return->id,
                // The order's language, the default one when the status has
                // no name in it, as the back office writes it.
                '{state_order_return}' => (string) ($names[$idLang] ?? $names[(int) Configuration::get('PS_LANG_DEFAULT')] ?? ''),
            ],
            (string) $customer->email,
            (string) $customer->firstname . ' ' . (string) $customer->lastname,
            null,
            null,
            null,
            null,
            _PS_MAIL_DIR_,
            // Never stop the request on a mail error: the answer reports it.
            false,
            (int) $order->id_shop
        );
    }

    /**
     * @param int $idStatus
     * @param int $idLang
     *
     * @return string
     */
    private static function statusName(int $idStatus, int $idLang): string
    {
        $state = new OrderReturnState($idStatus, $idLang);

        return Validate::isLoadedObject($state) ? (string) $state->name : '';
    }
}

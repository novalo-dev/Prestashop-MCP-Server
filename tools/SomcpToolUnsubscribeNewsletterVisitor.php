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
 * somcp_unsubscribe_newsletter_visitor - switches off a visitor row of
 * Newsletter registrations (ps_emailsubscription), as the Subscribed switch
 * of that row on the module's configuration page.
 *
 * somcp_list_newsletter_registrations showed the visitors who subscribed from
 * the block without an account, but nothing could take one off the list. A
 * customer row is the newsletter field of the account, which
 * somcp_update_customer already writes, so this tool takes visitor rows only.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolUnsubscribeNewsletterVisitor
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_unsubscribe_newsletter_visitor',
            Somcp::t('Unsubscribe a newsletter visitor'),
            'Unsubscribes a visitor who subscribed to the newsletter from the newsletter block without an account, '
                . 'as the Subscribed switch of a visitor row in Newsletter registrations (Module Manager > '
                . 'Configure ps_emailsubscription). The row is named by the id_registration '
                . 'somcp_list_newsletter_registrations gives it (kind visitor). The visitor stops receiving the '
                . 'newsletter and leaves the list; only a new subscription in the block puts them back. A customer is unsubscribed with somcp_update_customer (newsletter false). No '
                . 'mail is sent. Tells when the module is not installed or not enabled.',
            [
                'type' => 'object',
                'properties' => [
                    'id_registration' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the visitor row, the id_registration of a kind visitor row '
                            . 'of somcp_list_newsletter_registrations.',
                    ],
                ],
                'required' => ['id_registration'],
                'additionalProperties' => false,
            ],
            // The customers' scope, whose list of addresses this changes, as
            // somcp_update_customer changes the newsletter of an account.
            [SomcpScope::CUSTOMERS_WRITE],
            [self::class, 'handle'],
            // The switch is on the module's configuration page, saved with the
            // edit right of Module Manager, as somcp_update_newsletter_settings.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_EMAILSUBSCRIPTION);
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
        $errors = [];
        foreach (SomcpTool::unknownFields($arguments, ['id_registration']) as $problem) {
            // A customer row is the account's own field: say where it is
            // changed rather than only that the field is unknown.
            $errors[] = str_starts_with($problem, 'id_customer:')
                ? 'id_customer: a customer is unsubscribed with somcp_update_customer (newsletter false)'
                : $problem;
        }

        $idRegistration = SomcpTool::id($arguments, 'id_registration');
        $row = null;
        if (!array_key_exists('id_registration', $arguments)) {
            $errors[] = 'id_registration: required - find it with somcp_list_newsletter_registrations';
        } elseif ($idRegistration === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_registration');
        } else {
            $row = Db::getInstance()->getRow(
                'SELECT `id`, `email`, `active` FROM `' . _DB_PREFIX_ . 'emailsubscription`
                 WHERE `id` = ' . (int) $idRegistration . ' AND `id_shop` = ' . (int) $idShop
            );
            if (!is_array($row)) {
                $row = null;
                $errors[] = SomcpTool::notFound('id_registration', 'newsletter registration', $idRegistration, 'somcp_list_newsletter_registrations');
            }
        }
        if ($errors !== [] || $row === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $answer = [
            'id_registration' => (int) $row['id'],
            'email' => (string) $row['email'],
            'changed' => false,
            'subscribed' => false,
        ];
        if ((int) $row['active'] === 0) {
            return SomcpTool::json($answer);
        }

        // The module has no object for this table: the same update as its
        // switch, the row kept and switched off, for the token's shop only.
        try {
            $done = (bool) Db::getInstance()->update(
                'emailsubscription',
                ['active' => 0],
                '`id` = ' . (int) $row['id'] . ' AND `id_shop` = ' . (int) $idShop
            );
        } catch (Throwable $e) {
            $done = false;
        }
        if (!$done) {
            SomcpLogger::log('newsletter_visitor_unsubscribe_failed', SomcpLogger::OUTCOME_FAILURE, 'newsletter registration ' . (int) $row['id'], '', $idEmployee);

            return SomcpTool::text(
                'The visitor could not be unsubscribed. Read the list with somcp_list_newsletter_registrations '
                    . 'before calling again.',
                true
            );
        }

        // The number only: the journal keeps no e-mail address.
        SomcpLogger::log('newsletter_visitor_unsubscribed', SomcpLogger::OUTCOME_SUCCESS, 'newsletter registration ' . (int) $row['id'], '', $idEmployee);

        $answer['changed'] = true;

        return SomcpTool::json($answer);
    }
}

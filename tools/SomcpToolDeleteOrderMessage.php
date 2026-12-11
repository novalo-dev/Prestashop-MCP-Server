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
 * somcp_delete_order_message - deletes one predefined message of Customer
 * Service > Order Messages, as the Delete action of its row does.
 *
 * DeleteOrderMessageHandler calls OrderMessage::delete() on both versions,
 * which removes the row and its texts in every language; so does the tool.
 * Nothing else points to a predefined message: a message written on an
 * order is a copy kept in the order's own messages, so it stays as it was.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in:
// the write runs with the employee of the token through the product tool.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolDeleteOrderMessage
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_order_message',
            Somcp::t('Delete an order message'),
            'Deletes one predefined message of Customer Service > Order Messages, as the Delete action of its row. '
                . 'Irreversible: read it with somcp_list_order_messages, take id_order_message from there, never '
                . 'guessed, and have the merchant confirm it by name. The messages already written on orders are '
                . 'copies and stay as they are. Use somcp_update_order_message to change one instead. One message '
                . 'per call. Do not retry on a lost answer: read somcp_list_order_messages to see whether it is gone.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order_message' => [
                        'type' => 'integer',
                        'description' => 'The message to delete, from somcp_list_order_messages.',
                    ],
                ],
                'required' => ['id_order_message'],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // The right the back office checks on the Delete action of
            // Customer Service > Order Messages: edit alone does not allow it.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminOrderMessage')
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

        $id = SomcpTool::id($arguments, 'id_order_message');
        $orderMessage = $id > 0 ? new OrderMessage($id) : null;
        $found = $orderMessage !== null && (int) $orderMessage->id === $id;

        // Every problem of the call in one answer, a misspelt field included.
        // An unknown message is refused, not ignored: a second call for a
        // message already deleted must not read as a success.
        $errors = SomcpTool::unknownFields($arguments, ['id_order_message']);
        if ($id === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order_message');
        } elseif (!$found) {
            $errors[] = SomcpTool::notFound('id_order_message', 'order message', $id, 'somcp_list_order_messages');
        }
        if ($errors !== [] || $orderMessage === null || !$found) {
            return SomcpTool::refused('deleted', $errors);
        }

        // Read before deleting: afterwards there is nothing left to read it
        // from, and the merchant needs the name to know which message went.
        [$name, $nameLanguage] = SomcpTool::defaultText($orderMessage, 'name');

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($orderMessage, $id, $name, $nameLanguage, $idEmployee): array {
            try {
                $done = (bool) $orderMessage->delete();
            } catch (Throwable $e) {
                $done = false;
            }

            // Asked of the shop rather than inferred from delete(): "deleted"
            // means the merchant no longer sees it in the list.
            $gone = !Validate::isLoadedObject(new OrderMessage($id));

            if (!$done || !$gone) {
                SomcpLogger::log(
                    'order_message_delete_failed',
                    SomcpLogger::OUTCOME_FAILURE,
                    'order message ' . $id . ($gone ? ' removed, clean-up incomplete' : ' still in the shop'),
                    '',
                    $idEmployee
                );

                return SomcpTool::text(
                    $gone
                        ? 'The order message was deleted, but PrestaShop reported a problem while doing it. Tell '
                            . 'the merchant; there is nothing to call again.'
                        : 'The order message could not be deleted. Read it with somcp_list_order_messages and '
                            . 'tell the merchant before anything else.',
                    true
                );
            }

            SomcpLogger::log(
                'order_message_deleted',
                SomcpLogger::OUTCOME_SUCCESS,
                'order message ' . $id,
                '',
                $idEmployee
            );

            return SomcpTool::json([
                'deleted' => true,
                'id_order_message' => $id,
                'name' => $name,
                'language' => $nameLanguage,
            ]);
        });
    }
}

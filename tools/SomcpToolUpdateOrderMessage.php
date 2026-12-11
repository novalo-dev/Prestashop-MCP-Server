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
 * somcp_update_order_message - one predefined message of Customer Service >
 * Order Messages, changed as its Edit form does.
 *
 * It extends the creation tool rather than copying it: a name or a message
 * accepted at creation is accepted here, checked by the same code, so the
 * two tools cannot come to disagree on what a valid text is.
 *
 * Only what is given changes. Each text is compared with what the shop
 * holds before anything is written, which gives the answer its old and new
 * values and lets a call that would change nothing write nothing: the
 * answer says changed: false. The row of somcp_list_order_messages given
 * back whole is such a call - its date_add is what the shop holds, and its
 * texts, read in one language, are the stored ones. The message's own name
 * is not a duplicate. The write goes through OrderMessage::update(), as
 * EditOrderMessageHandler does on both versions.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends.
require_once __DIR__ . '/SomcpToolCreateOrderMessage.php';

class SomcpToolUpdateOrderMessage extends SomcpToolCreateOrderMessage
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_order_message',
            Somcp::t('Change an order message'),
            'Changes the name or the message of one predefined message of Customer Service > Order Messages, as '
                . 'its Edit form, with the rules of somcp_create_order_message. Take id_order_message from '
                . 'somcp_list_order_messages, never guessed. Only what is given changes; with languages left out '
                . 'every language is filled, so pass languages to change one. The row of the list given back '
                . 'changes nothing. Nothing is written unless the whole call is valid. One message per call.',
            self::inputSchema(),
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Changing a message is the edit right of Customer Service >
            // Order Messages in Team > Permissions; adding one is another.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminOrderMessage')
        );
    }

    /**
     * The creation schema, made to name an existing message and to keep what is left out.
     *
     * Derived rather than written again, so a rule of the creation is
     * offered here with the same words.
     *
     * @return array<string, mixed>
     */
    protected static function inputSchema(): array
    {
        $schema = parent::inputSchema();
        $properties = $schema['properties'];
        foreach (['name', 'message'] as $field) {
            $properties[$field]['description'] = str_replace('Merchant. Required.', 'Merchant. Kept if omitted.', $properties[$field]['description']);
        }
        // Worded again: at creation a language left out takes the default
        // text, here it keeps its own.
        $properties['languages']['description'] = 'ISO codes of the languages to change, among the active languages '
            . 'of the shop. All of them by default. A language left out keeps its texts.';
        $properties['date_add'] = [
            'type' => 'string',
            'description' => 'As somcp_list_order_messages returns it, accepted unchanged only: worked out by the shop.',
        ];

        $schema['properties'] = [
            'id_order_message' => ['type' => 'integer', 'description' => 'The message to change, from somcp_list_order_messages.'],
        ] + $properties;
        $schema['required'] = ['id_order_message'];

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

        $id = SomcpTool::id($arguments, 'id_order_message');
        $orderMessage = $id > 0 ? new OrderMessage($id) : null;
        if ($orderMessage === null || (int) $orderMessage->id !== $id) {
            // Worded as every tool words it, so the assistant fetches the
            // identifier rather than guess another one.
            return SomcpTool::refused('changed', [$id > 0
                ? SomcpTool::notFound('id_order_message', 'order message', $id, 'somcp_list_order_messages')
                : SomcpTool::notAnIdentifier('id_order_message'), ]);
        }

        $errors = SomcpTool::unknownFields($arguments, array_merge(self::ORDER_MESSAGE_ARGUMENTS, ['id_order_message', 'date_add']));
        // The date of the row read in the list changes nothing; another one
        // is refused with why, as a field the shop works out.
        if (array_key_exists('date_add', $arguments)
            && $arguments['date_add'] !== SomcpTool::isoDate((string) $orderMessage->date_add)) {
            $errors[] = 'date_add: worked out by the shop, so it is not written here';
        }

        $languages = self::languages($arguments, $idShop, $errors);
        $changes = [];
        $texts = [];
        if ($languages !== null) {
            foreach (['name', 'message'] as $field) {
                if (!array_key_exists($field, $arguments)) {
                    continue;
                }
                // Loaded without a language, each text is one per language.
                $stored = is_array($orderMessage->{$field}) ? array_map('strval', $orderMessage->{$field}) : [];
                if (SomcpToolCreateProduct::givenBackAsRead($arguments[$field], $stored, $languages)) {
                    // The text of the list, read in one language, given back
                    // on a shop with several: what the shop holds, no change.
                    continue;
                }
                $given = self::texts($arguments, $field, $field, $languages, $errors, true);
                if ($given === null) {
                    continue;
                }
                $given = $field === 'name'
                    ? self::orderMessageNames($given, $languages, $errors, $id)
                    : self::orderMessageTexts($given, $languages, $errors);
                $merged = $stored;
                foreach ($given as $idLang => $text) {
                    $old = (string) ($stored[$idLang] ?? '');
                    // Compared as the checks bring a text, so a stored text
                    // with other line breaks or spaces is not a change.
                    if ($text === trim(str_replace(["\r\n", "\r"], "\n", $old))) {
                        continue;
                    }
                    $merged[$idLang] = $text;
                    $changes[] = ['field' => $field . ' (' . $languages['filled'][$idLang] . ')', 'old' => $old, 'new' => $text];
                }
                if ($merged !== $stored) {
                    $texts[$field] = $merged;
                }
            }
        }
        if ($errors !== [] || $languages === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idLangRead = (int) Configuration::get('PS_LANG_DEFAULT');
        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'id_order_message' => $id,
                'changes' => [],
                'order_message' => SomcpToolListOrderMessages::row($id, $idLangRead),
                'reason' => 'The order message already holds every value given. Nothing was written.',
            ]);
        }

        return self::asEmployee($idEmployee, static function () use ($orderMessage, $texts, $changes, $idLangRead, $idEmployee): array {
            return self::applyUpdate($orderMessage, $texts, $changes, $idLangRead, $idEmployee);
        });
    }

    /**
     * Writes the change and answers with what was stored.
     *
     * @param OrderMessage $orderMessage loaded in every language
     * @param array<string, array<int, string>> $texts the texts to write, whole, by field
     * @param array<int, array<string, mixed>> $changes
     * @param int $idLangRead
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function applyUpdate(OrderMessage $orderMessage, array $texts, array $changes, int $idLangRead, int $idEmployee): array
    {
        $id = (int) $orderMessage->id;
        self::fill($orderMessage, $texts);

        try {
            $done = $orderMessage->update();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }

        if (!$done) {
            SomcpLogger::log(
                'order_message_update_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'order message ' . $id . ': ' . Tools::substr($failure, 0, 500),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The order message could not be changed: ' . $failure . '. It may be changed in some languages '
                    . 'only. Read it again with somcp_list_order_messages, tell the merchant what it holds now, '
                    . 'and do not call again before.',
                true
            );
        }

        SomcpLogger::log(
            'order_message_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'order message ' . $id . ', ' . count($changes) . ' change(s)',
            '',
            $idEmployee
        );

        // Read back rather than echoed from the arguments: what the assistant
        // shows the merchant is what the shop stored.
        return SomcpTool::json([
            'changed' => true,
            'id_order_message' => $id,
            'changes' => $changes,
            'order_message' => SomcpToolListOrderMessages::row($id, $idLangRead),
        ]);
    }
}

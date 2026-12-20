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
 * somcp_create_order_message - one predefined message of Customer Service >
 * Order Messages, with the two fields of its Add new order message form.
 *
 * It extends the feature creation tool for what every translated write
 * shares and must not come to disagree on: the languages being filled,
 * texts keyed by ISO code, a language left out taking the default one's
 * text, and the employee of the token carried on the write.
 *
 * Everything is checked before anything is written, and every problem is
 * reported at once - a name another message already has in that language
 * included, because the merchant picks a message by its name alone in
 * Choose your order message. The checks are public so the update tool
 * applies the very same rules. The message is written through
 * OrderMessage::add(), as AddOrderMessageHandler does, and deleted again if
 * that fails after the row went in.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends.
require_once __DIR__ . '/SomcpToolCreateFeature.php';

class SomcpToolCreateOrderMessage extends SomcpToolCreateFeature
{
    /** @var array<int, string> Every argument this tool takes. */
    protected const ORDER_MESSAGE_ARGUMENTS = ['languages', 'name', 'message'];

    /**
     * @var array<int, string> What somcp_list_order_messages returns and this tool refuses, because the shop
     *                         works it out. Named, so the assistant learns why rather than meeting an "unknown field".
     */
    protected const ORDER_MESSAGE_COMPUTED = ['date_add'];

    /** @var int The size of the name (OrderMessageConstraint::MAX_NAME_LENGTH, OrderMessage::$definition). */
    public const ORDER_MESSAGE_NAME_MAX = 128;

    /**
     * @var int The size of the message on both screens (OrderMessageConstraint::MAX_MESSAGE_LENGTH); the
     *          9.0.0 object allows a mediumtext, the form does not, so the tool keeps to the screens.
     */
    public const ORDER_MESSAGE_TEXT_MAX = 1200;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_create_order_message',
            Somcp::t('Create an order message'),
            'Creates one predefined message of Customer Service > Order Messages, as its Add new order message '
                . 'form: a name and a message in each language, picked by name in Choose your order message on '
                . 'the page of an order. Read somcp_list_order_messages first: a name another message has in the '
                . 'same language is refused. Merchant fields: ask, never invent. Shared by every shop. Nothing is '
                . 'written unless the whole call is valid. Not to be retried: if the answer is lost, look for the '
                . 'name in somcp_list_order_messages.',
            self::inputSchema(),
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Adding a message is what Customer Service > Order Messages asks
            // for in Team > Permissions.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminOrderMessage')
        );
    }

    /**
     * The arguments, under the names somcp_list_order_messages returns.
     *
     * @return array<string, mixed>
     */
    protected static function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'languages' => [
                    'type' => 'array',
                    'description' => 'ISO codes of the languages to fill, among the active languages of the shop. '
                        . 'All of them by default. A language left out takes the default language\'s text.',
                    'items' => ['type' => 'string'],
                ],
                'name' => [
                    'type' => ['object', 'string'],
                    'description' => 'Merchant. Required. The name the message is picked by, 128 characters at '
                        . 'most, without < > = { }. One text per language being filled: {"fr": "...", "en": '
                        . '"..."}; a string when one is filled.',
                    'additionalProperties' => ['type' => 'string'],
                ],
                'message' => [
                    'type' => ['object', 'string'],
                    'description' => 'Merchant. Required. The text of the message, plain text, 1200 characters at '
                        . 'most, line breaks kept. One text per language being filled, keyed by ISO code, as name.',
                    'additionalProperties' => ['type' => 'string'],
                ],
            ],
            'required' => ['name', 'message'],
            'additionalProperties' => false,
        ];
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

        $errors = SomcpTool::unknownFields($arguments, self::ORDER_MESSAGE_ARGUMENTS, self::ORDER_MESSAGE_COMPUTED);
        $languages = self::languages($arguments, $idShop, $errors);
        $texts = [];
        if ($languages !== null) {
            $names = self::texts($arguments, 'name', 'name', $languages, $errors, true);
            if ($names !== null) {
                $texts['name'] = self::orderMessageNames($names, $languages, $errors);
            }
            $messages = self::texts($arguments, 'message', 'message', $languages, $errors, true);
            if ($messages !== null) {
                $texts['message'] = self::orderMessageTexts($messages, $languages, $errors);
            }
        }
        if ($errors !== [] || $languages === null || count($texts) !== 2) {
            return SomcpTool::refused('created', $errors);
        }

        return self::asEmployee($idEmployee, static function () use ($texts, $languages, $idEmployee): array {
            return self::addOrderMessage($texts, $languages, $idEmployee);
        });
    }

    /**
     * The names given in the call, checked with the running version's rules, then against the other messages.
     *
     * A name another message already has in that language is refused: the
     * order page offers the messages by name alone. The message being
     * changed is left out of that check, so keeping its own name is no
     * change. Public so the update tool checks a name the same way.
     *
     * @param array<int, string> $names by language identifier
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param array<int, string> $errors
     * @param int $idSelf the message being changed, 0 at creation
     *
     * @return array<int, string>
     */
    public static function orderMessageNames(array $names, array $languages, array &$errors, int $idSelf = 0): array
    {
        $probe = new OrderMessage();
        foreach ($names as $idLang => $name) {
            $name = trim($name);
            $names[$idLang] = $name;
            if ($name === '') {
                // texts() already said it is missing in this language.
                continue;
            }
            $where = 'name (' . $languages['filled'][$idLang] . ')';
            if (Tools::strlen($name) > self::ORDER_MESSAGE_NAME_MAX) {
                $errors[] = $where . ': ' . self::ORDER_MESSAGE_NAME_MAX . ' characters at most, ' . Tools::strlen($name) . ' given';
                continue;
            }
            if (($check = $probe->validateField('name', $name, $idLang)) !== true) {
                // OrderMessage::$name is checked with isGenericName.
                $errors[] = $where . ': a character PrestaShop refuses in a name (< > = { }) - ' . self::reason($check);
                continue;
            }
            foreach (OrderMessage::getOrderMessages($idLang) ?: [] as $row) {
                if ((int) $row['id_order_message'] !== $idSelf
                    && Tools::strtolower(trim((string) $row['name'])) === Tools::strtolower($name)) {
                    $errors[] = $where . ': another order message is already named "' . $name
                        . '" - find it with somcp_list_order_messages';
                    break;
                }
            }
        }

        return $names;
    }

    /**
     * The messages given in the call, line breaks brought to \n, checked with the running version's rules.
     *
     * Public so the update tool checks a message the same way.
     *
     * @param array<int, string> $messages by language identifier
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param array<int, string> $errors
     *
     * @return array<int, string>
     */
    public static function orderMessageTexts(array $messages, array $languages, array &$errors): array
    {
        $probe = new OrderMessage();
        foreach ($messages as $idLang => $message) {
            // One kind of line break, whatever the client sent: the order page
            // copies the text into its message box as stored.
            $message = trim(str_replace(["\r\n", "\r"], "\n", $message));
            $messages[$idLang] = $message;
            if ($message === '') {
                continue;
            }
            $where = 'message (' . $languages['filled'][$idLang] . ')';
            if (Tools::strlen($message) > self::ORDER_MESSAGE_TEXT_MAX) {
                $errors[] = $where . ': ' . self::ORDER_MESSAGE_TEXT_MAX . ' characters at most, ' . Tools::strlen($message) . ' given';
            } elseif (($check = $probe->validateField('message', $message, $idLang)) !== true) {
                // OrderMessage::$message is checked with isMessage.
                $errors[] = $where . ': a character PrestaShop refuses in a message (< > { }) - ' . self::reason($check);
            }
        }

        return $messages;
    }

    /**
     * Writes the message and answers with what was stored.
     *
     * The messages are not tied to a shop - the tables have no shop column -
     * so there is no shop list to set.
     *
     * @param array<string, array<int, string>> $texts
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function addOrderMessage(array $texts, array $languages, int $idEmployee): array
    {
        $orderMessage = new OrderMessage();
        self::fill($orderMessage, self::completeTexts($texts, $languages));

        try {
            $done = $orderMessage->add();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }

        if (!$done) {
            $kept = false;
            if ((int) $orderMessage->id > 0) {
                try {
                    $kept = !$orderMessage->delete();
                } catch (Throwable $e) {
                    $kept = true;
                }
            }
            SomcpLogger::log(
                'order_message_create_failed',
                SomcpLogger::OUTCOME_FAILURE,
                Tools::substr($failure, 0, 500) . ($kept ? ', order message ' . (int) $orderMessage->id . ' could not be removed' : ''),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The order message could not be created: ' . $failure . '. '
                    . ($kept
                        ? 'It could not be removed either: order message ' . (int) $orderMessage->id . ' exists in '
                            . 'an incomplete state. Tell the merchant to check it in the back office; do not call again.'
                        : 'Nothing was kept.'),
                true
            );
        }

        $id = (int) $orderMessage->id;
        SomcpLogger::log('order_message_created', SomcpLogger::OUTCOME_SUCCESS, 'order message ' . $id, '', $idEmployee);

        // Read back in the list's own shape rather than echoed from the
        // arguments: what the assistant shows is what the shop stored.
        return SomcpTool::json([
            'created' => true,
            'id_order_message' => $id,
            'order_message' => SomcpToolListOrderMessages::row($id, (int) Configuration::get('PS_LANG_DEFAULT')),
        ]);
    }
}

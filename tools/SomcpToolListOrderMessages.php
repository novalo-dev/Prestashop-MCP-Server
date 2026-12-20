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
 * somcp_list_order_messages - the predefined messages of Customer Service >
 * Order Messages, the texts a merchant picks in Choose your order message on
 * the page of an order.
 *
 * An assistant setting up a shop reads them before writing new ones, and an
 * assistant answering a customer reuses their wording with
 * somcp_add_order_message rather than inventing a tone the shop never chose.
 * The messages have no shop column: every shop of the installation shares
 * them, as the back office shows them.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListOrderMessages
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_order_messages',
            Somcp::t('List the order messages'),
            'Lists the predefined messages of Customer Service > Order Messages, the texts a merchant picks in '
                . 'Choose your order message on the page of an order, with their identifiers, as the list of that '
                . 'page and its ID, Name and Message filters. Reuse their wording with somcp_add_order_message. '
                . 'Every shop of the installation shares them. Read only.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, '
                            . 'for the names and messages; a code the shop does not have is refused. The shop '
                            . 'default language when left out.',
                    ],
                    'id_order_message' => [
                        'type' => 'integer',
                        'description' => 'Only this message, as the ID filter of the list; an identifier no '
                            . 'message has gives an empty list.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'Only the messages whose name holds this text, in language, as the Name filter.',
                    ],
                    'message' => [
                        'type' => 'string',
                        'description' => 'Only the messages whose text holds this text, in language, as the Message filter.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            // The list sits on Customer Service > Order Messages, whose view
            // right lets a merchant read it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminOrderMessage')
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
        $idShop = Somcp::currentShopId();
        $language = SomcpTool::readLanguage($arguments, $idShop);

        // A misspelt filter, ignored, would widen the list without a word.
        $errors = SomcpTool::unknownFields($arguments, ['language', 'id_order_message', 'name', 'message']);
        if (array_key_exists('id_order_message', $arguments) && SomcpTool::id($arguments, 'id_order_message') === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order_message');
        }
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        // Read before the refusal is answered, so a filter that is not a text
        // is named with the other mistakes instead of listing everything.
        $texts = [];
        foreach (['name', 'message'] as $field) {
            $texts[$field] = SomcpTool::textFilter($arguments, $field, $errors);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        $query = self::query($idLang);
        // The filters of the back office list, the texts matched in the
        // language the answer is read in.
        if (SomcpTool::id($arguments, 'id_order_message') > 0) {
            $query->where('om.`id_order_message` = ' . SomcpTool::id($arguments, 'id_order_message'));
        }
        // The columns are named here, never taken from what the call filled.
        foreach (['name', 'message'] as $field) {
            if ($texts[$field] !== '') {
                $query->where('oml.`' . $field . "` LIKE '%" . pSQL($texts[$field]) . "%'");
            }
        }
        // Same order as the back office list.
        $query->orderBy('om.`id_order_message` ASC');

        $messages = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $messages[] = self::shape($row);
        }

        return SomcpTool::json([
            'order_messages' => $messages,
            'count' => count($messages),
            // The ISO code, which the write tools key their texts by, rather
            // than a language identifier no tool lists.
            'language' => $iso,
        ]);
    }

    /**
     * One predefined message as this list answers it, or null when none has
     * this identifier.
     *
     * Public so the tools that create and change a message answer with this
     * very row, rather than a second shape that could drift.
     *
     * @param int $id
     * @param int $idLang
     *
     * @return array<string, mixed>|null
     */
    public static function row(int $id, int $idLang): ?array
    {
        $query = self::query($idLang);
        $query->where('om.`id_order_message` = ' . $id);
        $row = Db::getInstance()->getRow($query);

        return is_array($row) ? self::shape($row) : null;
    }

    /**
     * The messages with their texts in one language.
     *
     * A left join, unlike the back office list, so a message with no text in
     * this language is still listed rather than missing from the only list
     * of identifiers.
     *
     * @param int $idLang
     *
     * @return DbQuery
     */
    private static function query(int $idLang): DbQuery
    {
        $query = new DbQuery();
        $query->select('om.`id_order_message`, om.`date_add`, oml.`name`, oml.`message`');
        $query->from('order_message', 'om');
        $query->leftJoin(
            'order_message_lang',
            'oml',
            'oml.`id_order_message` = om.`id_order_message` AND oml.`id_lang` = ' . $idLang
        );

        return $query;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function shape(array $row): array
    {
        return [
            'id_order_message' => (int) $row['id_order_message'],
            'name' => (string) $row['name'],
            // Line breaks kept as stored: the order page copies the text
            // into its message box as it is.
            'message' => (string) $row['message'],
            'date_add' => SomcpTool::isoDate($row['date_add']),
        ];
    }
}

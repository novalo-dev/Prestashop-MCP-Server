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
 * somcp_get_merchandise_return - one merchandise return as Customer Service >
 * Merchandise Returns > Edit shows it: the customer, the order, the
 * explanation the customer wrote, the status and the products in the package.
 *
 * An assistant answering a customer about a return, or about to change its
 * status or remove a line, needs what the customer asked for and why.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetMerchandiseReturn
{
    /**
     * @var string the next step of the read, compared by the update when it is given back
     */
    public const NEXT = 'Change the status with somcp_update_merchandise_return, remove a product with '
        . 'somcp_delete_merchandise_return_product. Return statuses: somcp_list_return_statuses. Returns form: '
        . 'somcp_download_file with its download_ref.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_merchandise_return',
            Somcp::t('Read a merchandise return'),
            'Reads one merchandise return as Customer Service > Merchandise Returns > Edit shows it: the customer, '
                . 'the order and its date, the explanation the customer wrote, the status, and the products in the '
                . 'package with the quantity sent back. id_order_return comes from somcp_list_merchandise_returns: '
                . 'never guess one. A product line is named by the id_order_detail somcp_get_order gives the same '
                . 'line. returns_form is the PDF the customer prints and puts in the parcel, as a download_ref for '
                . 'somcp_download_file: it exists only while the return is Waiting for package (status 2), null '
                . 'otherwise.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order_return' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the return, from somcp_list_merchandise_returns.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the '
                            . 'status name; a code the shop does not have is refused. The shop default language '
                            . 'when left out.',
                    ],
                ],
                'required' => ['id_order_return'],
                'additionalProperties' => false,
            ],
            // The scope of the list it is read from.
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminReturn')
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
        $errors = SomcpTool::unknownFields($arguments, ['id_order_return', 'language']);
        $idReturn = SomcpTool::id($arguments, 'id_order_return');
        $return = null;
        // Missing and malformed are told apart, as in the other tools: the
        // first sends the assistant to the list, the second to its own call.
        if (!array_key_exists('id_order_return', $arguments)) {
            $errors[] = 'id_order_return: required - find it with somcp_list_merchandise_returns';
        } elseif ($idReturn === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order_return');
        } else {
            $return = self::find($idReturn, $idShop);
            if ($return === null) {
                $errors[] = SomcpTool::notFound('id_order_return', 'merchandise return', $idReturn, 'somcp_list_merchandise_returns');
            }
        }
        $language = SomcpTool::readLanguage($arguments, $idShop);
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $return === null || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        return SomcpTool::json(self::read($return, $idLang, $iso));
    }

    /**
     * The return as this tool answers it.
     *
     * Public so the update compares what it is given back with the very
     * reading of this tool: an answer given back whole changes nothing.
     *
     * @param OrderReturn $return
     * @param int $idLang
     * @param string $iso
     *
     * @return array<string, mixed>
     */
    public static function read(OrderReturn $return, int $idLang, string $iso): array
    {
        $order = new Order((int) $return->id_order);
        $customer = new Customer((int) $return->id_customer);
        $state = new OrderReturnState((int) $return->state, $idLang);

        return [
            'id_order_return' => (int) $return->id,
            'id_order' => (int) $order->id,
            'order_reference' => (string) $order->reference,
            // The date the form shows beside the order, which is its last
            // change, not the day it was placed.
            'order_date' => SomcpTool::isoDate((string) $order->date_upd),
            'id_customer' => (int) $return->id_customer,
            'customer_name' => Validate::isLoadedObject($customer)
                ? trim((string) $customer->firstname . ' ' . (string) $customer->lastname) : '',
            'explanation' => self::explanation((string) $return->question),
            'status_id' => (int) $return->state,
            'status' => Validate::isLoadedObject($state) ? (string) $state->name : '',
            'status_color' => Validate::isLoadedObject($state) ? (string) $state->color : '',
            'date_add' => SomcpTool::isoDate((string) $return->date_add),
            'date_upd' => SomcpTool::isoDate((string) $return->date_upd),
            'products' => self::products((int) $return->id, $order),
            // The Returns form of the page, which offers it at Waiting for
            // package only; the shop is the order's, which find() checked.
            'returns_form' => (int) $return->state === SomcpDownload::RETURN_WAITING_FOR_PACKAGE
                ? SomcpDownload::offer('return_form', (int) $return->id, (int) $order->id_shop)
                : null,
            'language' => $iso,
            'next' => self::NEXT,
        ];
    }

    /**
     * The return, when its order belongs to the shop.
     *
     * Public so the tools that change a return or remove one of its lines
     * refuse the same returns as this one: the back office list keeps the
     * returns of the shop of their order, and so does every tool.
     *
     * @param int $idOrderReturn
     * @param int $idShop
     *
     * @return OrderReturn|null
     */
    public static function find(int $idOrderReturn, int $idShop): ?OrderReturn
    {
        if ($idOrderReturn <= 0) {
            return null;
        }
        $return = new OrderReturn($idOrderReturn);
        if (!Validate::isLoadedObject($return)) {
            return null;
        }
        $order = new Order((int) $return->id_order);

        return Validate::isLoadedObject($order) && (int) $order->id_shop === $idShop ? $return : null;
    }

    /**
     * The lines of the package, each matched with its order line.
     *
     * Read from the return's own rows rather than through
     * OrderReturn::getOrdersReturnProducts(), which adds the rows of one
     * order line together and keeps the customization of the last one: a
     * line returned with two customizations would read as one.
     *
     * @param int $idOrderReturn
     * @param Order $order
     *
     * @return array<int, array<string, mixed>>
     */
    private static function products(int $idOrderReturn, Order $order): array
    {
        $ordered = [];
        foreach ($order->getProducts() as $product) {
            $ordered[(int) $product['id_order_detail']] = $product;
        }
        $lines = [];
        foreach (OrderReturn::getOrdersReturnDetail($idOrderReturn) ?: [] as $row) {
            $idDetail = (int) $row['id_order_detail'];
            $product = $ordered[$idDetail] ?? null;
            // The names somcp_get_order gives the same line, so a line read
            // here is found there.
            $lines[] = [
                'id_order_detail' => $idDetail,
                'id_product' => $product === null ? 0 : (int) $product['product_id'],
                'id_product_attribute' => $product === null ? 0 : (int) $product['product_attribute_id'],
                'id_customization' => (int) $row['id_customization'],
                'reference' => $product === null ? '' : (string) $product['product_reference'],
                'name' => $product === null ? '' : (string) $product['product_name'],
                'quantity' => (int) $row['product_quantity'],
            ];
        }

        return $lines;
    }

    /**
     * What the customer wrote, as plain text with its line breaks.
     *
     * The field is kept as clean HTML and the form turns line breaks into
     * tags: the assistant quotes the words, not the markup.
     *
     * @param string $question
     *
     * @return string
     */
    private static function explanation(string $question): string
    {
        $text = (string) preg_replace('/<br\s*\/?>/i', "\n", $question);

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}

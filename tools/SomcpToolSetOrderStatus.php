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
 * somcp_set_order_status - the first tool that writes.
 *
 * One order per call, deliberately. The back office can change a batch of
 * orders at once, and the temptation was to mirror that. Three reasons not to:
 * a batch that half fails leaves an answer nobody can act on; the client asks
 * the merchant before a destructive call, so one order is one question while
 * thirty is one click and thirty mails; and no write here is replayable, so
 * "the answer was lost on the way back" has no safe recovery on a batch. An
 * assistant with ten orders to move loops ten times, and the merchant sees ten
 * confirmations - which is the point.
 *
 * The sequence is the core's own, read from UpdateOrderStatusHandler on 8.0.0
 * and 9.1.5, not reinvented: refuse a status the order already has, build an
 * OrderHistory carrying the employee, changeIdOrderState() so every hook fires
 * and other modules follow, then addWithemail() so the customer mail leaves
 * exactly as it would from the back office.
 *
 * Writing through the core object rather than an UPDATE is what makes stock,
 * invoices, vouchers and every listening module agree with the order. A direct
 * query would change one column and quietly desynchronise the rest of the shop.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolSetOrderStatus
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_set_order_status',
            Somcp::t('Change the status of an order'),
            'Changes the status of one order, as the merchant does on the order page. Depending on the '
                . 'status this emails the customer, moves stock or issues an invoice: calling again does not undo '
                . 'it. No status pays a customer back: refunds are somcp_issue_standard_refund or '
                . 'somcp_issue_partial_refund. Take the identifier from somcp_list_order_statuses, never guess '
                . 'it, and pick the status by its role (shipped, delivered, refunded, canceled), not its name. '
                . 'One order per call; report each result. Not retried on a lost answer: a new call can '
                . 'email the customer again - check the status with somcp_get_order.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the order to change, from somcp_search_orders.',
                    ],
                    'reference' => [
                        'type' => 'string',
                        'description' => 'Reference of the order, used when no identifier is known. A '
                            . 'reference shared by several orders (a split cart) is refused with their '
                            . 'identifiers.',
                    ],
                    'status_id' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the status to set, taken from somcp_list_order_statuses. '
                            . 'A deleted status is refused.',
                    ],
                ],
                'required' => ['status_id'],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // The order page is where a merchant would do this by hand, and
            // editing is what it takes there.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminOrders')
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
        // Every problem in one answer, each named by its field, as the other
        // tools answer: a misspelt field, a wrong status and a wrong order are
        // fixed in one call, and a misspelt status_id is never read as none.
        $problems = SomcpTool::unknownFields($arguments, ['id_order', 'reference', 'status_id']);

        // The lookup every order tool shares: a reference held by several
        // orders (a split cart) is refused with their identifiers, since the
        // status change can email the customer about a parcel nobody chose.
        $order = SomcpToolGetOrder::find($arguments);
        if (!$order instanceof Order) {
            $problems[] = $order;
        }

        // The language of the order when there is one, since the status name
        // given back is the one its customer reads in the email.
        $idLang = $order instanceof Order ? (int) $order->id_lang : (int) Configuration::get('PS_LANG_DEFAULT');
        $idStatus = SomcpTool::id($arguments, 'status_id');
        $target = new OrderState($idStatus, $idLang);
        // A deleted status still loads: Delete on the Statuses page only flags
        // it, since orders may still stand on it. The order page never offers
        // one (OrderState::getOrderStates() filters them out), so neither does
        // this tool.
        if ($idStatus === 0) {
            $problems[] = SomcpTool::notAnIdentifier('status_id');
        } elseif (!Validate::isLoadedObject($target) || (bool) $target->deleted) {
            $problems[] = SomcpTool::notFound('status_id', 'order status', $idStatus, 'somcp_list_order_statuses');
        }

        if ($problems !== [] || !$order instanceof Order) {
            return SomcpTool::refused('changed', $problems);
        }

        $current = $order->getCurrentOrderState();
        $previous = Validate::isLoadedObject($current)
            ? ['status_id' => (int) $current->id, 'name' => (string) (new OrderState((int) $current->id, $idLang))->name]
            : null;

        // The core refuses this too, in UpdateOrderStatusHandler. Refusing it
        // here as well is what keeps a retried call from mailing the customer a
        // second time - the single likeliest way this tool causes harm.
        if ($previous !== null && $previous['status_id'] === (int) $target->id) {
            return SomcpTool::json([
                'changed' => false,
                'reason' => 'The order already has this status. Nothing was changed and no email was sent.',
                'order' => self::identify($order),
                'status' => ['status_id' => (int) $target->id, 'name' => (string) $target->name],
            ]);
        }

        return self::apply($order, $target, $previous, (int) ($context['id_employee'] ?? 0));
    }

    /**
     * Performs the change, following the core's own sequence.
     *
     * @param Order $order
     * @param OrderState $target
     * @param array{status_id:int, name:string}|null $previous
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(Order $order, OrderState $target, ?array $previous, int $idEmployee): array
    {
        // Read before the change: a status of the payment kind marks it paid.
        $paid = $order->hasBeenPaid() > 0;

        $history = new OrderHistory();
        $history->id_order = (int) $order->id;
        // changeIdOrderState() reads this property and only falls back to the
        // context employee when it is empty, so the order history carries the
        // name of the account behind the token rather than an anonymous line.
        $history->id_employee = $idEmployee;

        // An order with no invoice yet has its payments carried over, exactly as
        // the back office does it.
        $history->changeIdOrderState((int) $target->id, $order, !$order->hasInvoice());

        $templateVars = [];
        $shippingNumber = $order->getShippingNumber();
        if ((int) $history->id_order_state === (int) Configuration::get('PS_OS_SHIPPING') && $shippingNumber) {
            $carrier = new Carrier((int) $order->id_carrier, (int) $order->id_lang);
            $templateVars = ['{followup}' => str_replace('@', $shippingNumber, (string) $carrier->url)];
        }

        $done = $history->addWithemail(true, $templateVars);

        // addWithemail() returns false both when nothing was written and when
        // the status changed but the mail did not leave. Those call for opposite
        // reactions from the assistant, so they are never reported as one: the
        // history row having an id is what tells them apart.
        $written = (int) $history->id > 0;

        if (!$done && !$written) {
            SomcpLogger::log(
                'order_status_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'order ' . (int) $order->id . ' to status ' . (int) $target->id,
                '',
                $idEmployee,
                ['Order', (int) $order->id]
            );

            return SomcpTool::text(
                'The status could not be changed. The order is unchanged and no email was sent.',
                true
            );
        }

        self::synchroniseAdvancedStock($order);

        SomcpLogger::log(
            'order_status_changed',
            $done ? SomcpLogger::OUTCOME_SUCCESS : SomcpLogger::OUTCOME_FAILURE,
            'order ' . (int) $order->id . ' to status ' . (int) $target->id . ($done ? '' : ', email failed'),
            '',
            $idEmployee,
            ['Order', (int) $order->id]
        );

        $answer = [
            'changed' => true,
            'order' => self::identify($order),
            'previous_status' => $previous,
            'status' => ['status_id' => (int) $target->id, 'name' => (string) $target->name],
            // What the shop is set to do at this status, and what actually
            // happened to the mail. Reported apart because a status that mails
            // the customer can still fail to send.
            'status_sends_email' => (bool) $target->send_email,
            'email_sent' => (bool) $target->send_email && $done,
            'warning' => $done
                ? null
                : 'The status was changed but the customer email could not be sent. '
                    . 'Do not repeat this call: the change is already recorded.',
            'changed_by_employee_id' => $idEmployee,
        ];
        // As on the order page, cancelling or marking refunded a paid order
        // only changes its status. Said in the answer, so the assistant does
        // not report the customer paid back and goes on to the tool that does.
        if ($paid && in_array((int) $target->id, [(int) Configuration::get('PS_OS_CANCELED'), (int) Configuration::get('PS_OS_REFUND')], true)) {
            $answer['refund'] = 'Not refunded: only the status changed, and the customer has not been paid back. '
                . 'To refund, call somcp_issue_standard_refund for whole lines or somcp_issue_partial_refund for amounts.';
        }

        return SomcpTool::json($answer);
    }

    /**
     * Advanced stock management, which only PrestaShop 8 still has.
     *
     * @param Order $order
     *
     * @return void
     */
    private static function synchroniseAdvancedStock(Order $order): void
    {
        // Held in a variable and called through it: written as a static call,
        // the method has to exist at analysis time, and on PrestaShop 9 it
        // does not - advanced stock management was taken out. The guard was
        // already there; what changes is that the call itself no longer names
        // a method the version being analysed has never heard of.
        $dependsOnStock = ['StockAvailable', 'dependsOnStock'];

        if (!is_callable($dependsOnStock) || !Configuration::get('PS_ADVANCED_STOCK_MANAGEMENT')) {
            return;
        }

        foreach ($order->getProducts() as $product) {
            if ($dependsOnStock((int) $product['product_id'])) {
                StockAvailable::synchronize((int) $product['product_id'], (int) $product['id_shop']);
            }
        }
    }

    /**
     * @param Order $order
     *
     * @return array<string, mixed>
     */
    private static function identify(Order $order): array
    {
        return [
            'id_order' => (int) $order->id,
            'reference' => (string) $order->reference,
        ];
    }
}

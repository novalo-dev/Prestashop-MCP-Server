<?php
/**
 * The tools and the prompt of the example module, declared with attributes.
 *
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License v3.0 (AFL-3.0)
 */
declare(strict_types=1);

namespace Mymcpmodule\Mcp;

use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpPrompt;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpToolAnnotations;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One tool and one prompt about the orders, declared with attributes.
 *
 * Nothing here names a class of O'So MCP Server: the attributes are those
 * of PrestaShop's MCP server, and what an attribute has no place for goes in
 * its meta under the mcp/ keys, which either server may read.
 */
class OrderTools
{
    /**
     * @param int $statusId the identifier of an order status, as the Orders > Statuses page lists them
     */
    #[PsMcpTool(
        name: 'count_orders_by_status',
        // Shown to the merchant: looked up in the domain named below.
        title: 'Count orders by status',
        // Read by the assistant, not shown to the merchant: plain English.
        description: 'Counts the orders of this shop that are in a given status. Use it for "how many orders are '
            . 'waiting for payment". Do not use it to find or read an order. Never guess the status: ask the '
            . 'merchant, or read the statuses first.',
        // The call only reads: a server may let a read-only account run it.
        annotations: new PsMcpToolAnnotations(readOnlyHint: true),
        meta: [
            // The page where a merchant would see the same thing by hand.
            // Without it the tool would ask for the Modules page.
            'mcp/permission' => ['view', 'AdminOrders'],
            // Short name => label read on the consent screen.
            'mcp/scopes' => ['orders.read' => 'Count the orders of this shop by status'],
            'mcp/domain' => 'Modules.Mymcpmodule.Admin',
        ]
    )]
    public function countOrdersByStatus(int $statusId): array
    {
        if ($statusId <= 0) {
            // What a method returns is sent as data: an error is data that
            // says what to do next.
            return ['error' => 'statusId must be the identifier of an order status.'];
        }

        // The shop of the request, set by the server from the connection.
        // Never an argument: the assistant does not choose the shop.
        $idShop = (int) \Context::getContext()->shop->id;

        return [
            'status' => $statusId,
            'orders' => (int) \Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders`
                 WHERE `current_state` = ' . $statusId . ' AND `id_shop` = ' . $idShop
            ),
        ];
    }

    /**
     * How many orders wait in one status.
     *
     * @param string $status the name of the status to look at, as the merchant says it
     */
    #[PsMcpPrompt(
        name: 'order-backlog',
        title: 'Order backlog',
        meta: [
            'mcp/domain' => 'Modules.Mymcpmodule.Admin',
            // A prompt cites the scopes its tools declared, by name.
            'mcp/scopes' => ['orders.read'],
            // Published names: the folder of the module, a dash, the tool.
            'mcp/tools' => ['mymcpmodule-count_orders_by_status'],
            'mcp/permission' => ['view', 'AdminOrders'],
        ]
    )]
    public function orderBacklog(string $status = ''): string
    {
        return "Tell the merchant how many orders wait in one status.\n\n"
            . "1. Find the identifier of the status"
            . ($status === '' ? ': ask the merchant which status they mean, do not pick one yourself.' : ' named "' . $status . '".')
            . "\n2. Call `mymcpmodule-count_orders_by_status` with that identifier.\n"
            . '3. Answer in one line, with the name of the status and the number.';
    }
}

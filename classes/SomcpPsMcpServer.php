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
 * SomcpPsMcpServer - this module's tools and guides, called through
 * PrestaShop's own MCP server (ps_mcp_server).
 *
 * That server publishes the methods a module marks with #[PsMcpTool] or
 * #[PsMcpPrompt] in its src/ folder, which it reads once from the files and
 * keeps. It is given the tools of compact mode, whatever this shop's setting:
 * the pinned tools and the search and the three runners, always the same few,
 * so nothing it keeps goes stale when a tool or a switch changes here. It is
 * given this module's own guides too, those of prompts/. The methods of
 * src/PsMcpServer/ are written by dev/ps-mcp-server.php from what compact mode
 * lists and from prompts/, and only hand their arguments to call() or
 * prompt().
 *
 * That server decides who may call it: its own users, signed in by an address
 * that need not be an employee's, and its roles (a viewer only runs what is
 * marked read-only). What it has no notion of is an employee, which the tools
 * need for their rights and for files: they act as the account the merchant
 * chose in the settings (SomcpConfig::PS_MCP_EMPLOYEE), with its back office
 * rights and the switches of connected assistants, through the same gate as
 * compact mode on this module's own endpoint.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpPsMcpServer
{
    /** @var string The official server. */
    public const OFFICIAL = 'ps_mcp_server';

    /**
     * How long the line that server's page shows under the title of a tool
     * or of a guide may be: enough to tell a merchant what it is for.
     * dev/ps-mcp-server.php refuses a longer one.
     */
    public const PAGE_LINE_MAX = 80;

    /**
     * That line, for a tool or a guide whose own text says more than fits:
     * a description is written for an assistant, at the length it takes to
     * use the tool well, and that page reads it to a merchant. In English,
     * as every text that server is given. One whose first sentence fits
     * needs no line here.
     */
    private const PAGE_LINES = [
        'somcp_ping' => 'Tests that the connection to this shop works.',
        'somcp_upload_file' => 'Puts a file on the shop for another tool.',
        'somcp_download_file' => 'Gives a file another tool found on the shop.',
        'somcp_run_write_batch' => 'Runs the same change on several items of the shop in one call.',
        'somcp-aeo-audit' => "Check that answer engines and assistants can read the shop's product data.",
        'somcp-cache-maintenance' => 'Check how the shop caches and clear the cache when changes do not show.',
        'somcp-catalogue-manage' => 'Find, read and change products and categories, one at a time.',
        'somcp-connection-check' => 'Check that the connection to the shop works and report what it reached.',
        'somcp-customer-lookup' => 'Find a customer, read their account and orders, and update it when asked.',
        'somcp-modules-review' => 'See which modules the shop runs, and install or switch one when asked.',
        'somcp-order-lookup' => 'Find orders in the shop and read one in full.',
        'somcp-order-status-change' => 'Change the status of an order, one at a time, with its checks.',
        'somcp-sales-boost' => "Find where sales are lost and set up promotions with the merchant's approval.",
        'somcp-sales-report' => "Report the shop's sales over a period: revenue, orders, basket, best sellers.",
        'somcp-seo-audit' => 'Find what holds the shop back in search results and fix it with approval.',
        'somcp-stock-check' => 'See what runs low in the shop and set quantities, one product at a time.',
        'somcp-storefront-menu' => 'Read and change the main menu of the storefront and its page layouts.',
        'somcp-undo-change' => 'See what an assistant changed in the shop and take a change back.',
    ];

    /**
     * What that server's page shows under a title.
     *
     * @param string $name of the tool or of the guide
     * @param string $own what its own text would put there
     */
    public static function pageLine(string $name, string $own): string
    {
        return self::PAGE_LINES[$name] ?? $own;
    }

    /**
     * The tools and guides given a line of their own, for the script that
     * refuses one nothing reads any more.
     *
     * @return array<int, string>
     */
    public static function pageLined(): array
    {
        return array_keys(self::PAGE_LINES);
    }

    /**
     * Runs one of the tools of compact mode for the official server.
     *
     * @param string $name a tool of compact mode, somcp_...
     * @param array<string, mixed> $arguments as the official server matched
     *                                        them to the method, null for
     *                                        each one the caller left out
     *
     * @return string the text of the answer; what went wrong is thrown, see fail()
     */
    public static function call(string $name, array $arguments): string
    {
        // A null is a field the caller did not send: the method gives every
        // field a default, and the tool must see it as absent, not as empty.
        $arguments = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });

        $idShop = Somcp::currentShopId();
        $employee = self::account($name, $idShop, false);
        $idEmployee = (int) $employee->id;
        // Everything this account may grant: that server holds its own
        // consent, so no scope of this module narrows it, but the gate and
        // the file tools read the scopes to know what the account may reach.
        $scopes = SomcpScope::toString(SomcpScope::grantableFor($idEmployee, $idShop));

        if (SomcpCompact::owns($name)) {
            // The tool a runner names meets first the refusals that have a
            // reason of their own, as on this module's endpoint; the library
            // then only sees what the gate lets through.
            $runs = SomcpCompact::runs($name, $arguments);
            if ($runs !== '' && !SomcpCompact::owns($runs)) {
                $named = SomcpToolRegistry::getInstance()->get($runs);
                if ($named === null) {
                    self::fail(SomcpCompact::unknown($runs));
                }
                self::refuse($named, $idEmployee, $scopes);
            }

            Somcp::dependencies();
            $gate = new Novalo\Somcp\Discovery\ShopGate(
                $scopes,
                $idEmployee,
                static function (string $tool, array $arguments) use ($employee, $idShop, $scopes): array {
                    $found = SomcpToolRegistry::getInstance()->get($tool);

                    // The gate only runs a tool it has just found visible.
                    return $found === null
                        ? SomcpTool::text('Unknown tool: ' . Tools::substr($tool, 0, 60), true)
                        : self::run($found, $arguments, $employee, $idShop, $scopes);
                }
            );
            $result = SomcpCompact::call($name, $arguments, $gate);
            // A tool that asked a question is kept by the gate, beside the
            // answer the library gave.
            $asked = $gate->asked();
            if ($asked !== null) {
                $result = $asked['result'];
            }
        } else {
            // Only the pinned tools are offered by name: any other is reached
            // through the search and the runners.
            $tool = in_array($name, array_column(SomcpCompact::offered(), 'name'), true)
                ? SomcpToolRegistry::getInstance()->get($name)
                : null;
            if ($tool === null) {
                self::fail(SomcpCompact::unknown($name));
            }
            self::refuse($tool, $idEmployee, $scopes);
            $result = self::run($tool, $arguments, $employee, $idShop, $scopes);
        }

        if (SomcpTool::isInputRequired($result)) {
            self::fail('This step needs the merchant to answer a form, which this connection cannot show. Suggest doing'
                . ' it from an assistant connected to O\'So MCP Server, or in the back office.');
        }

        $text = SomcpTool::resultText($result);
        if (!empty($result['isError'])) {
            self::fail($text !== '' ? $text : 'The tool failed.');
        }

        return $text;
    }

    /**
     * Writes one of this module's guides for the official server.
     *
     * The guide is the one this module's endpoint hands, with the same gates:
     * its switch for connected assistants, and the rights of the account
     * chosen for that server. That server only lists the tools of compact
     * mode, so the block saying how to reach the others always goes first.
     *
     * @param string $name a guide of prompts/, somcp-...
     * @param array<string, mixed> $arguments as the official server matched
     *                                        them to the method, null for
     *                                        each one the caller left out
     *
     * @return array<int, array{role: string, content: string}> the messages; what went wrong is thrown, see fail()
     */
    public static function prompt(string $name, array $arguments): array
    {
        $arguments = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });

        $idShop = Somcp::currentShopId();
        $employee = self::account($name, $idShop, true);
        $idEmployee = (int) $employee->id;
        $scopes = SomcpScope::toString(SomcpScope::grantableFor($idEmployee, $idShop));

        $prompt = SomcpPromptRegistry::getInstance()->locate($name, $scopes, $idEmployee);
        if ($prompt === null) {
            SomcpLogger::log('prompt_refused', SomcpLogger::OUTCOME_FAILURE, self::OFFICIAL . ': ' . Tools::substr($name, 0, 100), '', $idEmployee);

            self::fail('This prompt is not offered on this shop: it is switched off for connected assistants, or the'
                . ' back office account chosen for the MCP server of PrestaShop may not use its tools.', true);
        }

        $missing = $prompt->missingArgument($arguments);
        if ($missing !== '') {
            self::fail('Missing required argument: ' . $missing, true);
        }

        $result = $prompt->render($arguments);
        if ($result === null) {
            SomcpLogger::log('prompt_unreadable', SomcpLogger::OUTCOME_FAILURE, self::OFFICIAL . ': ' . $name, '', $idEmployee);

            self::fail('This prompt could not be read on this shop.', true);
        }

        $messages = [];
        foreach ($result['messages'] as $message) {
            $messages[] = ['role' => (string) $message['role'], 'content' => (string) $message['content']['text']];
        }

        if ($messages !== [] && $prompt->getTools() !== []) {
            // That server shows each tool under the module's name and its
            // own, which the block and the guide do not: said once, here.
            $messages[0]['content'] = SomcpCompact::promptBlock($prompt)
                . "In your list, the tools of this server carry the module's name in front of their own: "
                . SomcpCompact::SEARCH_TOOL . ' is somcp-' . SomcpCompact::SEARCH_TOOL . '. The names handed to a runner'
                . " stay as they are written here.\n\n" . $messages[0]['content'];
        }

        return $messages;
    }

    /**
     * The account the official server's call acts as, or the call ends.
     *
     * @param string $name the tool or the guide, for the log
     * @param int $idShop
     * @param bool $prompt whether a guide is asked for
     *
     * @return Employee
     */
    private static function account(string $name, int $idShop, bool $prompt): Employee
    {
        // Disabled, the module may still be listed there until that server
        // reads its modules again: it answers nothing meanwhile.
        if (!Module::isEnabled('somcp')) {
            self::fail('O\'So MCP Server is disabled on this shop.', $prompt);
        }

        $employee = self::employee($idShop);
        if ($employee === null) {
            SomcpLogger::log('permission_refused', SomcpLogger::OUTCOME_FAILURE, self::OFFICIAL . ': no account chosen for ' . $name);

            self::fail('No back office account is chosen for the MCP server of PrestaShop on this shop, or the one chosen'
                . ' is no longer active here. The merchant chooses one in O\'So MCP Server > Connected assistants >'
                . ' Settings.', $prompt);
        }

        return $employee;
    }

    /**
     * The account chosen for the official server, when it may work on this
     * shop.
     *
     * @param int $idShop
     *
     * @return Employee|null null when none is chosen, or the one chosen is gone,
     *                       inactive or not attached to this shop
     */
    public static function employee(int $idShop): ?Employee
    {
        $idEmployee = SomcpConfig::getInt(SomcpConfig::PS_MCP_EMPLOYEE, $idShop);
        if ($idEmployee <= 0) {
            return null;
        }
        $employee = new Employee($idEmployee);

        return Validate::isLoadedObject($employee) && $employee->active && $employee->hasAuthOnShop($idShop) ? $employee : null;
    }

    /**
     * The accounts the setting offers: every active employee, by name.
     *
     * @return array<int, array{id: int, name: string, email: string}>
     */
    public static function accounts(): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_employee`, `firstname`, `lastname`, `email` FROM `' . _DB_PREFIX_ . 'employee`'
            . ' WHERE `active` = 1 ORDER BY `lastname`, `firstname`, `id_employee`'
        );

        $accounts = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $accounts[] = [
                'id' => (int) $row['id_employee'],
                'name' => trim($row['firstname'] . ' ' . $row['lastname']),
                'email' => (string) $row['email'],
            ];
        }

        return $accounts;
    }

    /**
     * Whether an account may be stored in the setting: 0 for none, or an
     * active employee.
     *
     * @param int $idEmployee
     *
     * @return bool
     */
    public static function mayChoose(int $idEmployee): bool
    {
        return $idEmployee === 0 || in_array($idEmployee, array_column(self::accounts(), 'id'), true);
    }

    /**
     * Stops a call to a tool switched off for connected assistants, or that
     * the account may not use, logged as on this module's endpoint.
     *
     * @param SomcpTool $tool
     * @param int $idEmployee
     * @param string $scopes
     */
    private static function refuse(SomcpTool $tool, int $idEmployee, string $scopes): void
    {
        $name = $tool->getName();
        if (!SomcpToolRegistry::isEnabled($name)) {
            SomcpLogger::log('tool_disabled', SomcpLogger::OUTCOME_FAILURE, self::OFFICIAL . ': tool ' . $name . ' is switched off for this shop', '', $idEmployee);

            self::fail('This tool is switched off for this shop.');
        }
        if (!$tool->isAvailableTo($scopes, $idEmployee)) {
            SomcpLogger::log(
                'permission_refused',
                SomcpLogger::OUTCOME_FAILURE,
                self::OFFICIAL . ': tool ' . $name . ' needs ' . SomcpPermission::describe($tool->getRequiredPermissions()),
                '',
                $idEmployee
            );

            self::fail('This account does not have the back office permission this tool requires.');
        }
    }

    /**
     * Runs a tool as the chosen account.
     *
     * @param SomcpTool $tool
     * @param array<string, mixed> $arguments
     * @param Employee $employee
     * @param int $idShop
     * @param string $scopes
     *
     * @return array<string, mixed> a CallToolResult
     */
    private static function run(SomcpTool $tool, array $arguments, Employee $employee, int $idShop, string $scopes): array
    {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => $idShop,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $employee->id_lang > 0 ? (int) $employee->id_lang : (int) Configuration::get('PS_LANG_DEFAULT'),
            'id_client' => 0,
            'scopes' => $scopes,
            'responses' => [],
            'resumed' => [],
            // No client capability: that server answers a call in one go, and
            // a tool that needs a form is told so through the empty list, as
            // an older MCP client would.
            'capabilities' => [],
            'arguments' => $arguments,
            // It passes on the text of an answer only: a file goes by address.
            'text_only' => true,
        ]);
    }

    /**
     * Ends the call with a message for the assistant.
     *
     * The official classes build the error its server answers for a tool or
     * a guide.
     *
     * @param string $message
     * @param bool $prompt whether a guide was asked for
     */
    private static function fail(string $message, bool $prompt = false): never
    {
        $official = $prompt
            ? PrestaShop\Module\PsMcpServer\Server\Exceptions\PsMcpPromptGetException::class
            : PrestaShop\Module\PsMcpServer\Server\Exceptions\PsMcpToolCallException::class;
        // Called by anything else than the official server, the message is
        // still the one thrown.
        if (!class_exists($official)) {
            throw new RuntimeException($message);
        }

        // The guide's class throws from its constructor, so the throw below
        // is only reached by the tool's.
        throw new $official($message, 0);
    }
}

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
 * SomcpPsMcpServer - the tools of this module, called through the official
 * MCP server of PrestaShop (ps_mcp_server).
 *
 * That server publishes the methods a module marks with #[PsMcpTool] in its
 * src/ folder. The classes of src/PsMcpServer/ are those methods, one per
 * tool, written by dev/ps-mcp-server.php from the tools themselves: each only
 * names its tool and hands its arguments here. Nothing of a tool is written
 * twice, and a call meets the rules it meets from any other door.
 *
 * Who calls decides what may be done. The official server signs a request in
 * by an e-mail address, from its own list of allowed users, and checks the
 * credential before any tool runs: a request it refuses never gets here. The
 * address is read again from that credential, and the tools act as the
 * active employee of this shop who has it, with that employee's back office
 * rights, as they do for an assistant connected to this module. An address
 * that is no such employee's gets nothing.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpPsMcpServer
{
    /** @var string The official server. */
    public const OFFICIAL = 'ps_mcp_server';

    /** @var string Where the classes it reads are, under src/. */
    public const FOLDER = 'PsMcpServer';

    /**
     * Runs one of this module's tools for the official server.
     *
     * @param string $name a tool of this module, somcp_...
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

        $tool = SomcpToolRegistry::getInstance()->get($name);
        // This module's own tools only: another module's go to that server
        // through that module, never through this one.
        if ($tool === null || strpos($name, '-') !== false) {
            self::fail('Unknown tool: ' . Tools::substr($name, 0, 60));
        }

        $idShop = Somcp::currentShopId();
        $employee = self::employee($idShop);
        if ($employee === null) {
            SomcpLogger::log('permission_refused', SomcpLogger::OUTCOME_FAILURE, self::OFFICIAL . ': tool ' . $name . ' asked by no employee of this shop');

            self::fail('The account signed in to the MCP server has the e-mail address of no active employee of this shop.'
                . ' These tools act with the rights of an employee: the merchant adds the address of an employee to the'
                . ' allowed users of the MCP server.');
        }
        $idEmployee = (int) $employee->id;

        if (!SomcpToolRegistry::isEnabled($name)) {
            SomcpLogger::log('tool_disabled', SomcpLogger::OUTCOME_FAILURE, self::OFFICIAL . ': tool ' . $name . ' is switched off for this shop', '', $idEmployee);

            self::fail('This tool is switched off for this shop.');
        }

        // Everything the employee may grant, as the built-in assistant has:
        // the official server holds its own consent, so no scope of this
        // module's narrows it - but the tools that reach a file by its kind
        // read them, and they say what this employee may reach.
        $scopes = SomcpScope::toString(SomcpScope::grantableFor($idEmployee, $idShop));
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

        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => $idShop,
            'id_employee' => $idEmployee,
            'id_lang' => (int) $employee->id_lang > 0 ? (int) $employee->id_lang : (int) Configuration::get('PS_LANG_DEFAULT'),
            'id_client' => 0,
            'scopes' => $scopes,
            'responses' => [],
            'resumed' => [],
            // No client capability: the official server answers a call in
            // one go, and a tool that needs a form is told so through the
            // empty list, as an older MCP client would.
            'capabilities' => [],
            'arguments' => $arguments,
            'text_only' => true,
        ]);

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
     * The employee the official server signed in, on this shop.
     *
     * @param int $idShop
     *
     * @return Employee|null null when it names none who may work here
     */
    private static function employee(int $idShop): ?Employee
    {
        $email = self::signedInEmail();
        if ($email === '') {
            // On the command line the official server takes no credential:
            // whoever runs it already holds the shop, and it signs in an
            // employee of its own, put in the context.
            $current = Somcp::legacyContext()->employee ?? null;

            return PHP_SAPI === 'cli' && $current instanceof Employee && Validate::isLoadedObject($current) ? $current : null;
        }

        // Looked up by hand: Employee::getByEmail() without a password fills
        // the object from a fake row when nobody has the address.
        $idEmployee = (int) Db::getInstance()->getValue(
            'SELECT `id_employee` FROM `' . _DB_PREFIX_ . 'employee`'
            . ' WHERE `email` = \'' . pSQL($email) . '\' AND `active` = 1'
        );
        $employee = new Employee($idEmployee);

        return Validate::isLoadedObject($employee) && $employee->hasAuthOnShop($idShop) ? $employee : null;
    }

    /**
     * The e-mail address the credential of this request names: the user of
     * a token (Basic, the address and the token), or the holder of a
     * PrestaShop Account token (Bearer, a JWT whose claims carry it).
     *
     * Read, not checked: the official server checked it before this request
     * reached any tool, and refuses the request otherwise.
     *
     * @return string empty when no credential names one
     */
    private static function signedInEmail(): string
    {
        foreach (SomcpHttp::authorizations() as $header) {
            $email = '';
            if (preg_match('/^Basic\s+(\S+)$/i', $header, $m)) {
                $decoded = base64_decode($m[1], true);
                $email = is_string($decoded) && strpos($decoded, ':') !== false ? explode(':', $decoded, 2)[0] : '';
            } elseif (preg_match('/^Bearer\s+[A-Za-z0-9_-]+\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]*$/i', $header, $m)) {
                // Base64url, without the padding base64_decode() wants back.
                $payload = strtr($m[1], '-_', '+/');
                $claims = json_decode((string) base64_decode($payload . str_repeat('=', (4 - strlen($payload) % 4) % 4), true), true);
                $email = is_array($claims) && is_string($claims['email'] ?? null) ? $claims['email'] : '';
            }
            if ($email !== '' && Validate::isEmail($email)) {
                return $email;
            }
        }

        return '';
    }

    /**
     * Ends the call with a message for the assistant.
     *
     * The official class builds the error its server answers as a tool
     * error.
     *
     * @param string $message
     */
    private static function fail(string $message): never
    {
        $official = PrestaShop\Module\PsMcpServer\Server\Exceptions\PsMcpToolCallException::class;
        // Called by anything else than the official server, the message is
        // still the one thrown.
        if (!class_exists($official)) {
            throw new RuntimeException($message);
        }

        throw new $official($message, 0);
    }
}

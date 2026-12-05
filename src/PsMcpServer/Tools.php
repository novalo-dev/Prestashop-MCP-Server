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

namespace Novalo\Somcp\PsMcpServer;

if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * The tools and guides of this module for the official MCP server of
 * PrestaShop (ps_mcp_server), which publishes the methods a module marks with
 * #[PsMcpTool] or #[PsMcpPrompt] in its src/ folder: the tools of compact mode
 * and the guides of prompts/ (SomcpPsMcpServer).
 *
 * CompactTools and Prompts are written by dev/ps-mcp-server.php, one method
 * per tool or guide: never edit them, run the script again. Each method only
 * hands its arguments here. Abstract, so the official server, which reads
 * every class of src/, finds nothing to publish in it.
 */
abstract class Tools
{
    /**
     * Runs a tool of this module for the official server (SomcpPsMcpServer).
     *
     * @param string $name somcp_...
     * @param array<string, mixed> $arguments null for each one left out
     *
     * @return string
     */
    protected function call(string $name, array $arguments): string
    {
        self::boot();

        return \SomcpPsMcpServer::call($name, $arguments);
    }

    /**
     * Writes a guide of this module for the official server
     * (SomcpPsMcpServer).
     *
     * @param string $name somcp-...
     * @param array<string, mixed> $arguments null for each one left out
     *
     * @return array<int, array{role: string, content: string}>
     */
    protected function prompt(string $name, array $arguments): array
    {
        self::boot();

        return \SomcpPsMcpServer::prompt($name, $arguments);
    }

    private static function boot(): void
    {
        // The official server builds this class in a request of its own:
        // the module and its classes, which have no autoloader, are loaded
        // here first.
        \Module::getInstanceByName('somcp');
        \Somcp::bootClasses();
    }
}

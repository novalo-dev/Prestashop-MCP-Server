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

namespace PrestaShop\Module\PsMcpServer\Server\Exceptions;

/*
 * Stands in for ps_mcp_server's class on a shop without that module
 * (SomcpPsMcpTools), so a tool that throws it to tell the assistant what went
 * wrong is understood the same way here.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class PsMcpToolCallException extends \RuntimeException
{
    public function __construct(string $message, int $exitCode, ?\Throwable $previous = null)
    {
        parent::__construct($message, $exitCode, $previous);
    }
}

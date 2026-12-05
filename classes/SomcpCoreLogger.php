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

use Psr\Log\AbstractLogger;

/*
 * SomcpCoreLogger - the logger a tool hands to a handler of the core.
 *
 * Some handlers report a failure to their logger only, never to the caller:
 * CancelOrderProductHandler when the customer email of the Canceled status
 * cannot be sent. This one keeps nothing but whether anything was logged, so
 * the tool's answer can say it. A class of its own rather than an anonymous
 * one built inside the tool's static method: the Addons validator reads its
 * $this as $this in a static method.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpCoreLogger extends AbstractLogger
{
    /** @var bool */
    private $warned = false;

    /**
     * @param mixed $level
     * @param string|Stringable $message
     * @param array<mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $this->warned = true;
    }

    /**
     * Whether the handler logged anything.
     *
     * @return bool
     */
    public function warned(): bool
    {
        return $this->warned;
    }
}

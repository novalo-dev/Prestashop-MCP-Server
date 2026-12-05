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

namespace PrestaShop\Module\PsMcpServer\Server\Attributes;

/*
 * Stands in for ps_mcp_server's class on a shop without that module
 * (SomcpPsMcpTools): an icon is only read, never shown here.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class PsMcpIcon
{
    /** @var string */
    public $src;

    /** @var string|null */
    public $mimeType;

    /** @var array<int, string>|null */
    public $sizes;

    /**
     * @param string $src
     * @param string|null $mimeType
     * @param array<int, string>|null $sizes
     */
    public function __construct(string $src, ?string $mimeType = null, ?array $sizes = null)
    {
        $this->src = $src;
        $this->mimeType = $mimeType;
        $this->sizes = $sizes;
    }
}

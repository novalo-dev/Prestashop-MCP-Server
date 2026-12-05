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
 * Stands in for ps_mcp_server's attribute on a shop without that module, for
 * the static analysis of src/PsMcpServer/. Never loaded at run time: this
 * module reads an attribute by its name, without building it, and the
 * official server brings its own class.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS)]
class PsMcpTool
{
    /**
     * @param array<int, mixed>|null $icons
     * @param array<string, mixed>|null $meta
     * @param array<string, mixed>|null $outputSchema
     */
    public function __construct(
        public ?string $name = null,
        public ?string $title = null,
        public ?string $description = null,
        public ?PsMcpToolAnnotations $annotations = null,
        public ?array $icons = null,
        public ?array $meta = null,
        public ?array $outputSchema = null,
    ) {
    }
}

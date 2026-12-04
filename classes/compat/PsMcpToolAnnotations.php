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
 * Stands in for ps_mcp_server's class on a shop without that module, so the
 * #[PsMcpTool] declarations of other modules can still be read
 * (SomcpPsMcpTools). Loaded last in the autoload chain: the real class wins
 * whenever ps_mcp_server is there.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class PsMcpToolAnnotations
{
    /** @var string|null */
    public $title;

    /** @var bool|null */
    public $readOnlyHint;

    /** @var bool|null */
    public $destructiveHint;

    /** @var bool|null */
    public $idempotentHint;

    /** @var bool|null */
    public $openWorldHint;

    public function __construct(
        ?string $title = null,
        ?bool $readOnlyHint = null,
        ?bool $destructiveHint = null,
        ?bool $idempotentHint = null,
        ?bool $openWorldHint = null,
    ) {
        $this->title = $title;
        $this->readOnlyHint = $readOnlyHint;
        $this->destructiveHint = $destructiveHint;
        $this->idempotentHint = $idempotentHint;
        $this->openWorldHint = $openWorldHint;
    }
}

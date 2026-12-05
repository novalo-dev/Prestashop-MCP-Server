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

use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpSchema;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpToolAnnotations;

if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * The modules tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Modules extends Tools
{
    #[PsMcpTool(
        name: 'somcp_get_module',
        title: 'Get a module',
        description: 'Returns one module of this shop, installed or only on disk, with the fields of an entry of somcp_list_modules plus hooks: the hooks it is attached to on this shop (Design > Positions), each with its name and position, empty when it is not installed or not enabled here. name comes from somcp_list_modules: never guess one. It does not install, enable or disable a module, and does not open its Configure page.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'modules']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of the module, its folder, as the name field of somcp_list_modules returns it. Compared without case.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function getModule($name = null): string
    {
        return $this->call('somcp_get_module', [
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_install_module',
        title: 'Install a module',
        description: 'Installs one module whose folder is in the shop\'s modules folder and not installed yet, like the Install button of its card in Modules > Module Manager, with its own install checks, hooks and tabs. name comes from somcp_list_modules, status uninstalled: never guess one. Answers with the module as somcp_get_module reads it. An installed module is refused: upgrade it with somcp_upgrade_module. On multistore, installed for the shops of the current context. Not to be retried on a lost answer: check with somcp_get_module. It does not upload, upgrade, uninstall, reset, enable or disable a module.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'modules']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of the module, its folder, as the name field of somcp_list_modules returns it. Compared without case.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function installModule($name = null): string
    {
        return $this->call('somcp_install_module', [
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_list_modules',
        title: 'List modules',
        description: 'Lists the modules of this shop as Modules > Module Manager shows them, installed or only on disk: name (the folder, the identifier every module tool takes), display_name, version, version_installed (null when not installed), needs_upgrade, author, description, category (its parent category in English), installed, active, active_on_mobile and warning (the Alerts message). Sorted by display name. The marketplace\'s upgrades are not returned. For one module and its hooks use somcp_get_module; to install one somcp_install_module, to enable or disable one somcp_set_module_active.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'modules']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'status' => [
                'type' => 'string',
                'enum' => [
                    'enabled',
                    'disabled',
                    'installed',
                    'uninstalled',
                    'to_configure',
                ],
                'description' => 'The Status filter: enabled, disabled (installed but disabled), installed, uninstalled (on disk only) or to_configure (the tab Alerts). Left out, every module (Show all modules).',
            ],
            'category' => [
                'type' => 'string',
                'description' => 'The Category filter: a parent category in English, such as Administration, Payment, Theme modules or Other, case-insensitive. Left out, every module.',
            ],
            'query' => [
                'type' => 'string',
                'description' => 'Part of the technical name or of the display name, case-insensitive. Left out, every module.',
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'How many modules to return, 20 by default and 100 at most.',
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'How many to skip, to read the next page.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function listModules($status = null, $category = null, $query = null, $limit = null, $offset = null): string
    {
        return $this->call('somcp_list_modules', [
            'status' => $status,
            'category' => $category,
            'query' => $query,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_set_module_active',
        title: 'Enable or disable a module',
        description: 'Enables or disables one installed module on this shop, as the Enable / Disable buttons of its card in Modules > Module Manager; on PrestaShop 8, active_on_mobile is Enable Mobile / Disable Mobile. Name from somcp_list_modules. Enabling again turns mobile back on: pass active_on_mobile false with it to keep it off. Say first that disabling a payment or carrier module stops orders or deliveries. Do not retry on a lost answer: read somcp_get_module. Installing is somcp_install_module.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'modules']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of the module, its folder, as the name field of somcp_list_modules returns it. Compared without case.',
            ],
            'active' => [
                'type' => 'boolean',
                'description' => 'true to enable the module on this shop, false to disable it.',
            ],
            'active_on_mobile' => [
                'type' => 'boolean',
                'description' => 'PrestaShop 8 only: true to enable the module on mobile, false to disable it there. The module must be enabled, or enabled in the same call.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
    ])]
    public function setModuleActive($name = null, $active = null, $active_on_mobile = null): string
    {
        return $this->call('somcp_set_module_active', [
            'name' => $name,
            'active' => $active,
            'active_on_mobile' => $active_on_mobile,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_upgrade_module',
        title: 'Upgrade a module',
        description: 'Upgrades an installed module, like Upgrade in Modules > Module Manager: from a newer .zip deposited on the shop (upload_ref, from somcp_upload_file or the chat; never a url), or from newer files already in its folder (name, when somcp_get_module says needs_upgrade). Refused unless the new version is higher, made for this PrestaShop, with its dependencies installed. The shop is in maintenance meanwhile. Ask the merchant first. Not to be retried on a lost answer: check with somcp_get_module. A new module goes to somcp_upload_module.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'modules']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'upload_ref' => [
                'type' => 'string',
                'description' => 'Reference of the newer .zip on the shop, from somcp_upload_file or attached to the chat. Used once. Give upload_ref or name, not both.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Technical name of a module whose newer files are already in its folder (needs_upgrade in somcp_get_module). Give upload_ref or name, not both.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function upgradeModule($upload_ref = null, $name = null): string
    {
        return $this->call('somcp_upgrade_module', [
            'upload_ref' => $upload_ref,
            'name' => $name,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_upload_module',
        title: 'Upload a module',
        description: 'Puts a module .zip deposited on the shop into the modules folder and installs it, like Upload a module in Modules > Module Manager. upload_ref: a .zip from somcp_upload_file or attached to the chat; never a url. One folder <name>/ with <name>/<name>.php; a module of that name already on the shop is refused, nothing replaced (somcp_upgrade_module upgrades). Answers as somcp_install_module, plus uploaded and file_name. The deposit is used up: not to be retried on a lost answer, check with somcp_get_module. A module already on disk goes to somcp_install_module.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'modules']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'upload_ref' => [
                'type' => 'string',
                'description' => 'Reference of the .zip on the shop, from somcp_upload_file or attached to the chat. Used once.',
            ],
        ],
        'required' => [
            'upload_ref',
        ],
        'additionalProperties' => false,
    ])]
    public function uploadModule($upload_ref = null): string
    {
        return $this->call('somcp_upload_module', [
            'upload_ref' => $upload_ref,
        ]);
    }
}

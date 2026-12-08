<?php
/**
 * Example module for an MCP server that reads PHP attributes.
 *
 * Publishes one tool and one prompt with no hook: the methods of src/ carry
 * the attributes of PrestaShop's MCP server, which O'So MCP Server reads too.
 * Copy this folder to modules/mymcpmodule, install it, then press Find
 * compatible modules on the configuration page of O'So MCP Server.
 *
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License v3.0 (AFL-3.0)
 */
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

// This module has no Composer autoloader, so it loads its own classes: a
// server that reads the attributes asks for them by name, in a request of
// its own.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Mymcpmodule\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

class Mymcpmodule extends Module
{
    public function __construct()
    {
        $this->name = 'mymcpmodule';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'You';
        $this->need_instance = 0;
        // 8.2 is the first version PrestaShop's MCP server installs on, and
        // the first O'So MCP Server reads attributes on.
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = $this->trans('My MCP module', [], 'Modules.Mymcpmodule.Admin');
        $this->description = $this->trans('Example of a module declaring a tool and a prompt with PHP attributes.', [], 'Modules.Mymcpmodule.Admin');
    }

    /**
     * Tells an MCP server that the methods of src/ marked #[PsMcpTool] or
     * #[PsMcpPrompt] are this module's tools and prompts.
     *
     * No hook and no call into a server: the same declaration is read by
     * PrestaShop's MCP server and by O'So MCP Server. A module that also
     * subscribes to the hooks of O'So MCP Server is read there by its hooks
     * alone, which is why this example has none.
     */
    public function isMcpCompliant(): bool
    {
        return true;
    }
}

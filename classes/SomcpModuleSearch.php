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
 * SomcpModuleSearch - the other modules of the shop whose tools and prompts
 * this module offers, found when the merchant asks and only then.
 *
 * A module publishes them in one of two ways: through this module's hooks
 * (actionSomcpRegisterTools, actionSomcpRegisterPrompts), or with the PHP
 * attributes PrestaShop's MCP server reads (SomcpPsMcpTools). The registries
 * read neither until Find compatible modules has named the module: one
 * installed or updated later, or that starts publishing tools, reaches the
 * assistants only once the merchant has searched again and seen it named.
 * The diagnostic says when such a module waits for a search.
 *
 * A module that does not run on this version of PrestaShop is left out,
 * whichever way it publishes and whoever wrote it (runsHere()): when the
 * search names it, and again on every request, in case the module or
 * PrestaShop changed since.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpModuleSearch
{
    /** @var string What the last search found and when, as JSON, for the whole installation. */
    public const FOUND = 'SOMCP_COMPATIBLE_MODULES';

    /** @var string A module subscribed to this module's hooks. */
    public const HOOK = 'hook';

    /** @var string A module declaring PHP attributes, read as PrestaShop's MCP server reads them. */
    public const ATTRIBUTES = 'attributes';

    /** @var string The modules a search left out, as they do not run on this version of PrestaShop. */
    public const LEFT_OUT = 'left_out';

    /**
     * @var string The oldest PrestaShop that PrestaShop's MCP server installs
     *             on: the attributes are written for it, so below it nobody
     *             has run those tools on this version
     */
    public const SERVER_MIN = '8.2.0';

    /**
     * Searches the shop and keeps what it found.
     *
     * @return array{hook: array<int, string>, attributes: array<int, string>, left_out: array<int, string>} the modules found, by way, and those left out
     */
    public static function run(): array
    {
        $found = self::scan();
        Configuration::updateGlobalValue(self::FOUND, (string) json_encode($found + ['at' => time()]));

        return $found;
    }

    /**
     * The modules that publish tools or prompts here right now, found the
     * way the search finds them, without keeping anything.
     *
     * @return array{hook: array<int, string>, attributes: array<int, string>, left_out: array<int, string>}
     */
    public static function scan(): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT DISTINCT m.`name` FROM `' . _DB_PREFIX_ . 'module` m'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'hook_module` hm ON hm.`id_module` = m.`id_module`'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
            . " WHERE m.`active` = 1 AND m.`name` <> 'somcp'"
            . " AND h.`name` IN ('" . pSQL(SomcpToolRegistry::HOOK_REGISTER) . "', '" . pSQL(SomcpPromptRegistry::HOOK_REGISTER) . "')"
            . ' ORDER BY m.`name`'
        );
        $hook = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $hook[] = (string) $row['name'];
        }

        $found = [self::HOOK => [], self::ATTRIBUTES => [], self::LEFT_OUT => []];
        foreach ([self::HOOK => $hook, self::ATTRIBUTES => SomcpPsMcpTools::compliant()] as $way => $names) {
            foreach ($names as $name) {
                $module = Module::getInstanceByName($name);
                if ($module instanceof Module && self::runsHere($module, $way)) {
                    $found[$way][] = $name;
                } elseif (!in_array($name, $found[self::LEFT_OUT], true)) {
                    $found[self::LEFT_OUT][] = $name;
                }
            }
        }

        return $found;
    }

    /**
     * Whether a module runs on this version of PrestaShop, publishing that
     * way: the versions it declares, read as PrestaShop reads them before
     * installing a module, and for the PHP attributes the version PrestaShop's
     * MCP server needs. Asked of every module, this publisher's included.
     *
     * @param Module $module
     * @param string $way HOOK or ATTRIBUTES
     *
     * @return bool
     */
    public static function runsHere(Module $module, string $way): bool
    {
        if (!$module->checkCompliancy()) {
            return false;
        }

        return $way !== self::ATTRIBUTES || version_compare(_PS_VERSION_, self::SERVER_MIN, '>=');
    }

    /**
     * What the last search found, and when.
     *
     * @return array{hook: array<int, string>, attributes: array<int, string>, left_out: array<int, string>, at: int}|null null before the first search
     */
    public static function found(): ?array
    {
        $decoded = json_decode((string) Configuration::getGlobalValue(self::FOUND), true);
        if (!is_array($decoded) || !isset($decoded['at'])) {
            return null;
        }

        // Checked on the way out: the configuration table is not a place
        // this module alone writes to, and the names go into a query.
        $found = ['at' => (int) $decoded['at']];
        foreach ([self::HOOK, self::ATTRIBUTES, self::LEFT_OUT] as $way) {
            $found[$way] = [];
            foreach (is_array($decoded[$way] ?? null) ? $decoded[$way] : [] as $name) {
                if (is_string($name) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $name)) {
                    $found[$way][] = $name;
                }
            }
        }

        return $found;
    }

    /**
     * Whether the last search found this module, publishing that way, and it
     * still runs on this version of PrestaShop: the module may have been
     * updated since, or the shop moved to another version.
     *
     * @param string $module its folder
     * @param string $way HOOK or ATTRIBUTES
     *
     * @return bool
     */
    public static function allows(string $module, string $way): bool
    {
        $found = self::found();
        if ($found === null || !in_array($module, $found[$way], true)) {
            return false;
        }
        $instance = Module::getInstanceByName($module);

        return $instance instanceof Module && self::runsHere($instance, $way);
    }

    /**
     * The modules that publish tools or prompts now and that the last search
     * did not find that way: installed or updated since, they wait for a new
     * search. Compared way by way, since a module the search found through
     * the hooks is not read for its attributes.
     *
     * @return array<int, string>
     */
    public static function waiting(): array
    {
        $found = self::found();
        $now = self::scan();
        $waiting = [];
        foreach ([self::HOOK, self::ATTRIBUTES] as $way) {
            $waiting = array_merge($waiting, array_diff($now[$way], $found === null ? [] : $found[$way]));
        }

        return array_values(array_unique($waiting));
    }

    /**
     * Removes what the module stored, on uninstall.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::FOUND);
    }
}

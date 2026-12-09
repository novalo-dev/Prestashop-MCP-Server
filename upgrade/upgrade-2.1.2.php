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
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_1_2($module)
{
    Somcp::bootClasses();

    // PrestaShop registers a hook for a module by its id. The module manager
    // builds the instance before it updates, but a path that does not hands
    // over one without its id, and every registration below would then be
    // refused without a word.
    if (empty($module->id)) {
        $module->id = (int) Module::getModuleIdByName($module->name);
    }

    // The journal of calls, the history of changes and the copies of files:
    // install.sql creates what a shop lacks and leaves the rest as it is.
    if (!$module->installDatabase()) {
        return false;
    }

    // A list of scopes was cut at 500 characters once other modules declared
    // their own. A fresh install keeps it in TEXT; the shops that update are
    // widened the same way, which keeps every row they hold.
    $db = Db::getInstance();
    foreach (['somcp_oauth_request', 'somcp_oauth_code', 'somcp_oauth_access_token', 'somcp_oauth_refresh_token', 'somcp_oauth_consent'] as $table) {
        $type = $db->getValue(
            'SELECT `DATA_TYPE` FROM `information_schema`.`COLUMNS`'
            . ' WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . $table) . '\''
            . ' AND `COLUMN_NAME` = \'scopes\''
        );
        if ($type === false || strtolower((string) $type) === 'text') {
            continue;
        }
        if (!$db->execute('ALTER TABLE `' . bqSQL(_DB_PREFIX_ . $table) . '` MODIFY `scopes` TEXT NOT NULL')) {
            return false;
        }
    }

    // What the history watches, on every shop, as a fresh install registers
    // it. A shop that refuses one still works: its calls are then not kept.
    foreach (SomcpHistory::HOOKS as $hook) {
        $module->registerHook($hook, Shop::getShops(false, null, true));
    }

    // Keep the history of changes, at its default (on), as a fresh install
    // writes it: a key already there is left alone.
    SomcpConfig::seed();

    if (method_exists('Tools', 'clearSf2Cache')) {
        Tools::clearSf2Cache();
    }

    return true;
}

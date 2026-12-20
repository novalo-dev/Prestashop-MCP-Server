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

function upgrade_module_2_1_3($module)
{
    Somcp::bootClasses();

    // PrestaShop registers a hook for a module by its id. The module manager
    // builds the instance before it updates, but a path that does not hands
    // over one without its id, and every registration below would then be
    // refused without a word.
    if (empty($module->id)) {
        $module->id = (int) Module::getModuleIdByName($module->name);
    }

    // The scheduled tasks of the built-in assistant, the conversations and
    // messages of the chatbot, the marketing e-mails sent, and the mode a
    // conversation keeps for the task it creates: install.sql creates the tables a shop lacks and the column
    // the conversations lack, and leaves the rest as it is.
    if (!$module->installDatabase()) {
        return false;
    }

    // The chat bubble of the storefront, on every shop, as a fresh install
    // registers it. A shop that refuses it still works: the bubble is then
    // not shown.
    $module->registerHook('actionFrontControllerSetMedia', Shop::getShops(false, null, true));

    // The conversations of the chatbot in the erase and the export of the GDPR
    // module, on every shop too.
    $module->registerHook('actionDeleteGDPRCustomer', Shop::getShops(false, null, true));
    $module->registerHook('actionExportGDPRData', Shop::getShops(false, null, true));

    // The unsubscribe headers of the marketing e-mails, on every shop too.
    $module->registerHook('actionMailAlterMessageBeforeSend', Shop::getShops(false, null, true));

    // The marketing e-mail among those Design > Email Theme generates, in the
    // theme the merchant picks.
    $module->registerHook('actionListMailThemes', Shop::getShops(false, null, true));
    $module->registerHook('actionBuildMailLayoutVariables', Shop::getShops(false, null, true));

    // The hook other modules give a product its buttons in the chat through:
    // nothing listens to it yet, it only has to exist.
    $module->declareToolHook();

    // The page Chatbot of the settings, with its label in every language.
    if (!$module->installTabs()) {
        return false;
    }

    if (method_exists('Tools', 'clearSf2Cache')) {
        Tools::clearSf2Cache();
    }

    return true;
}

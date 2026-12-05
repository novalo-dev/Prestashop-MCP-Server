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

function upgrade_module_2_1_1($module)
{
    Somcp::bootClasses();

    // On PrestaShop 9 the head of the settings pages takes the module's name
    // through this hook. The pages register it themselves the first time they
    // open; the update does it at once, on every shop.
    $module->registerHook(Somcp::TITLE_HOOK, Shop::getShops(false, null, true));

    // Access and security is now part of Connected assistants: installTabs()
    // removes the menu entry of the page that is gone, and leaves every other
    // entry as it is.
    if (!$module->installTabs()) {
        return false;
    }

    // The settings added since 2.1.0, at their defaults, as a fresh install
    // writes them: a key already there is left alone.
    SomcpConfig::seed();

    // PrestaShop 9 keeps a compiled copy of the menu until its cache is
    // rebuilt.
    if (method_exists('Tools', 'clearSf2Cache')) {
        Tools::clearSf2Cache();
    }

    return true;
}

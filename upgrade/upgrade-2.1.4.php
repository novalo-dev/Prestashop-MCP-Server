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

function upgrade_module_2_1_4($module)
{
    Somcp::bootClasses();

    // What install.sql names and the shop lacks is added: the first answer of
    // the chatbot, kept beside the one written again without the words to
    // avoid, the time zone of a scheduled task, and the table of the AI
    // providers. The keys of the assistants
    // then move there, and the chatbot gets its own provider.
    if (!$module->installDatabase() || !SomcpProvider::adopt() || !$module->installTabs()) {
        return false;
    }

    // The pages of the shop now have a welcome of their own each: the words a
    // merchant wrote for all of them stay the ones his customers read.
    $module->keepChatbotWelcome();

    // The hooks through which another module gives the chatbot its tools and
    // adds to a product card.
    $module->declareToolHook();

    // PrestaShop 9 keeps a compiled copy of the menu until its cache is
    // rebuilt.
    if (method_exists('Tools', 'clearSf2Cache')) {
        Tools::clearSf2Cache();
    }

    return true;
}

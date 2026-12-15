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
 * Where the host of the shop calls, every few minutes, to run the tasks of the
 * built-in assistant that are due. A shop has no clock of its own: a cron
 * job of its host, or a web cron service, opens this address with the key of
 * the shop.
 *
 * Without the right key it is the shop's "page not found", like the other
 * addresses meant for programs: nothing tells a visitor the module is there.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpCronModuleFrontController extends ModuleFrontController
{
    /** @var Somcp the module instance, narrowed from the generic Module the parent declares */
    public $module;

    /** @var bool */
    public $auth = false;

    /** @var bool */
    public $ssl = true;

    /** @var bool */
    public $display_header = false;

    /** @var bool */
    public $display_footer = false;

    /**
     * Served even while the shop is closed: a task set by the merchant goes
     * on while the storefront is in maintenance.
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * Refuses a missing or wrong key before anything else, as the shop answers
     * an address it does not know. It has to happen before the parent init
     * (see SomcpHttp::notFoundPage()).
     */
    public function init()
    {
        Somcp::bootClasses();

        $idShop = Somcp::currentShopId();
        if (!SomcpAssistantTask::isToken($idShop, (string) Tools::getValue('key', ''))) {
            SomcpHttp::notFoundPage();
        }

        parent::init();
    }

    /**
     * Answers the host at once, then runs what is due: a host waits for the
     * answer and gives up after a while, while a task can take minutes.
     */
    public function initContent()
    {
        $idShop = Somcp::currentShopId();
        SomcpAssistantTask::recordCall($idShop);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        // As every answer of the module: the PHP version tells the host nothing it needs.
        header_remove('X-Powered-By');
        header('Content-Length: 0');
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            header('Connection: close');
            flush();
        }
        ignore_user_abort(true);
        SomcpAssistantChat::allowTime();

        // With the built-in assistant switched off the host is still answered,
        // so its line needs no change the day the assistant comes back, but no
        // task runs: the employees could not see nor stop it.
        if (SomcpAssistant::enabled($idShop) && SomcpAssistantTask::anyDue($idShop)) {
            // A run is a conversation, which needs Neuron AI: a legacy front
            // controller of PrestaShop 8 never loads the module's vendor/.
            Somcp::dependencies();
            SomcpAssistantTask::runDue($idShop);
        }
        exit;
    }
}

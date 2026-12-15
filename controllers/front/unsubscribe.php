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
 * Where a customer stops the marketing e-mails of the shop.
 *
 * The address is at the bottom of every marketing message the module sends,
 * and in the headers mail services read to show their own Unsubscribe
 * button. It is public by necessity: the customer is not signed in when he
 * reads his mail. Everything rests on the token, which names him by his id
 * and a signature made with a key only the shop holds, for this shop alone.
 *
 * Opening the address changes nothing. Mail software opens the links of a
 * message to check them, and that must not unsubscribe anyone: the page asks,
 * and only a POST - its button, or the one-click request of a mail service -
 * unticks Newsletter on the account.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpUnsubscribeModuleFrontController extends ModuleFrontController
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

    /** @var int the customer the token names */
    private $idCustomer = 0;

    /**
     * Served while the shop is closed: a message sent last week is read
     * today, and the way out it promised must still be there.
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * Served whatever the country of the visitor, for the same reason: the
     * customer reads his mail where he is.
     */
    protected function displayRestrictedCountryPage()
    {
    }

    /**
     * A token that is not this shop's, or whose account is gone, gets the
     * shop's "page not found", which can only be produced before the parent
     * init (see SomcpHttp::notFoundPage()).
     */
    public function init()
    {
        Somcp::bootClasses();

        $this->idCustomer = SomcpMailing::customerOfToken((string) Tools::getValue('c', ''), (int) $this->context->shop->id);
        if ($this->idCustomer <= 0) {
            SomcpHttp::notFoundPage();
        }

        parent::init();
    }

    /**
     * Asks on a GET, unsubscribes on a POST that says so, and stops the
     * script.
     */
    public function initContent()
    {
        $idShop = (int) $this->context->shop->id;
        $posted = Tools::strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';

        // The request of a mail service (RFC 8058): no page to show, no
        // cookie and no redirect needed, only the answer that it is done.
        if ($posted && (string) Tools::getValue('List-Unsubscribe', '') === 'One-Click') {
            SomcpMailing::unsubscribe($this->idCustomer, $idShop);
            SomcpHttp::noContent(200, ['X-Robots-Tag' => 'noindex, nofollow']);
        }
        if ($posted && (string) Tools::getValue('confirm', '') === '1') {
            SomcpMailing::unsubscribe($this->idCustomer, $idShop);
            $this->renderPage(true);
        }

        $this->renderPage(false);
    }

    /**
     * Writes the page and stops the script.
     *
     * @param bool $done whether the customer has just been unsubscribed
     *
     * @return never
     */
    private function renderPage(bool $done): void
    {
        $shop = (string) Configuration::get('PS_SHOP_NAME');
        $this->context->smarty->assign([
            'somcp_done' => $done,
            'somcp_shop_name' => $shop,
            'somcp_lang' => (string) $this->context->language->iso_code,
            // The address the page was opened on, built again from the
            // customer the token named rather than copied from the request.
            'somcp_action' => SomcpMailing::unsubscribeUrl($this->idCustomer, (int) $this->context->shop->id, (int) $this->context->language->id),
            'somcp_text' => [
                'ask' => $this->module->l10n('Stop receiving the news and offers of %shop% by e-mail?', ['%shop%' => $shop]),
                'unsubscribe' => $this->module->l10n('Unsubscribe'),
                'done' => $this->module->l10n('You are unsubscribed'),
                'done_detail' => $this->module->l10n('You will no longer receive the news and offers of %shop% by e-mail. The messages about your orders still reach you.', ['%shop%' => $shop]),
            ],
        ]);

        $html = $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'somcp/views/templates/front/unsubscribe.tpl');

        SomcpHttp::pageHeaders();
        if (!headers_sent()) {
            http_response_code(200);
            // A page of words and one form: no script, no file of the shop.
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
            header('Referrer-Policy: no-referrer');
            header('Cache-Control: no-store');
            header('X-Robots-Tag: noindex, nofollow');
            header('Content-Type: text/html; charset=utf-8');
        }
        echo $html;
        exit;
    }
}

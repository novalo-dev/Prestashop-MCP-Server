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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One page of the module settings.
 *
 * The settings are one template split into panes, with the module's buttons
 * beside the title. The menu item opens on one card per page, and a page is
 * the item with the pane asked for (AdminSomcpSettingsController): a page
 * only names its pane, the module does the rest. The controller of each page
 * stays for the addresses already handed out, and sends them to the item.
 */
abstract class SomcpSettingsController extends ModuleAdminController
{
    /**
     * @var Somcp the module instance, narrowed from the generic Module the
     *            parent declares so static analysis can resolve its public API
     */
    public $module;

    /** @var string The pane of the settings template this page shows. */
    protected $somcpPane = 'config';

    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();

        $module = Module::getInstanceByName('somcp');
        if ($module instanceof Somcp) {
            $this->module = $module;
        }
    }

    /**
     * A page reached by its own address is sent to the one address the
     * settings have: the menu item, with the page asked for. Its own address
     * is what a bookmark or a link of an earlier version still holds, and the
     * item is what keeps the menu on the module.
     */
    public function init()
    {
        if (static::class !== Somcp::SETTINGS_ITEM . 'Controller') {
            Somcp::bootClasses();

            // On a shop updated in place the pages are still tabs under the
            // item, and PrestaShop sends the menu to the first of them: the
            // merchant asked for the settings, not for that page. The tabs
            // are put where they now belong and the cards are shown.
            $idItem = (int) Tab::getIdFromClassName(Somcp::SETTINGS_ITEM);
            $own = new Tab((int) Tab::getIdFromClassName(substr(static::class, 0, -strlen('Controller'))));
            $fromMenu = $idItem > 0 && (int) $own->id_parent === $idItem;
            if ($fromMenu) {
                $this->module->installTabs();
            }

            SomcpHttp::redirect($this->context->link->getAdminLink(
                Somcp::SETTINGS_ITEM,
                true,
                [],
                $fromMenu ? [] : ['somcp_pane' => $this->somcpPane]
            ));
        }

        parent::init();
    }

    /**
     * The permission slug of this controller, unchanged from the parent.
     *
     * Declared because PrestaShop 9 works
     * out whether a legacy controller carries its own rules by reflecting on
     * THIS method, not on viewAccess. Without it, viewAccess below is never
     * consulted.
     *
     * @return string
     */
    public function getTabSlug()
    {
        return parent::getTabSlug();
    }

    /**
     * Any signed-in employee reaches the page, as they reached the Configure
     * page before.
     *
     * The module itself decides what they see: the settings for the super
     * administrator, and for anybody else the notice that tells them how to
     * connect an assistant - checked before any form is read.
     *
     * @param bool $disable
     *
     * @return bool
     */
    public function viewAccess($disable = false)
    {
        return true;
    }

    /**
     * The module name as the page title, and its button beside it.
     *
     * The title is set here for PrestaShop 8; PrestaShop 9 takes it from the
     * menu, and the module gives it there (Somcp::TITLE_HOOK).
     * PrestaShop's Help button leads to its documentation of a page it does
     * not have: the style sheet of the settings hides it, on both.
     */
    public function initPageHeaderToolbar()
    {
        Somcp::bootClasses();

        $this->page_header_toolbar_title = $this->module->pageTitle();
        // A shop that updated the module in place never ran the install that
        // registers it: the pages do, on every shop, the first time they open.
        if (!$this->module->isRegisteredInHook(Somcp::TITLE_HOOK)) {
            $this->module->registerHook(Somcp::TITLE_HOOK, Shop::getShops(false, null, true));
        }

        // A plain link to the sponsor page. The settings script turns a click
        // on it into the thank-you window, finding it by this address: since
        // PrestaShop 8.1 the header rebuilds every button and overwrites its
        // imgclass with its class, so neither the id nor an onclick can be
        // relied on, while the href is printed as given on every version.
        $this->page_header_toolbar_btn['somcp_sponsor'] = [
            'href' => SomcpNovalo::link('sponsor'),
            'desc' => $this->module->l10n('Support us'),
            'class' => 'btn-outline-secondary',
            // Printed by the header template itself, in the icon font of the
            // back office, as its own buttons are.
            'icon' => 'icon-heart',
            'target' => true,
        ];

        parent::initPageHeaderToolbar();
    }

    /**
     * The pane, drawn by the module. Forms are handled there too, and
     * redirected back here, before anything is written to the page.
     */
    public function initContent()
    {
        $this->content = $this->module->renderSettings($this->somcpPane);

        parent::initContent();
    }
}

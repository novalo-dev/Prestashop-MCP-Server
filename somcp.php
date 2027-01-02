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
 * O'So MCP Server - turns a PrestaShop shop into an MCP server.
 *
 * An assistant connects to the shop the way any OAuth client connects to any
 * service: it discovers the endpoints, the merchant signs in with their usual
 * PrestaShop account, approves the connection, and the assistant receives a
 * token that carries no more rights than the employee who granted it.
 *
 * This version builds the foundation only - transport, authorization, discovery
 * and the registry tools plug into. The tools that read products, orders or
 * customers come next, one at a time, each with the scope that guards it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class Somcp extends Module
{
    /** @var array<int, string> Hooks without which the module cannot work. */
    private const ESSENTIAL_HOOKS = ['moduleRoutes'];

    /** @var string The hook that gives the settings pages their title on PrestaShop 9. */
    public const TITLE_HOOK = 'actionAdminBreadcrumbModifier';

    /** @var array<int, string> Hooks the module works without, in a reduced way. */
    private const OPTIONAL_HOOKS = [
        'displayBackOfficeHeader',
        'displayBackOfficeTop',
        self::TITLE_HOOK,
        // What the history of calls watches: see SomcpHistory::HOOKS.
        'actionObjectAddAfter',
        'actionObjectUpdateBefore',
        'actionObjectDeleteBefore',
        // The chat bubble of the storefront: see hookActionFrontControllerSetMedia().
        'actionFrontControllerSetMedia',
        // What the chatbot keeps of a customer, for the GDPR module.
        'actionDeleteGDPRCustomer',
        'actionExportGDPRData',
        // The unsubscribe headers of a marketing e-mail: see SomcpMailing::alterMessage().
        'actionMailAlterMessageBeforeSend',
        // The marketing e-mail in the e-mail themes of the shop: see SomcpMailing::addToThemes().
        'actionListMailThemes',
        'actionBuildMailLayoutVariables',
    ];

    /** @var string Key the settings page leaves a message under, for the page after the redirect. */
    private const FLASH_KEY = 'somcp_flash';

    /**
     * The menu entry of development builds, under Configure. No longer
     * installed: kept to remove it from the shops that have it.
     */
    public const LEGACY_PARENT = 'AdminSomcpParent';

    /** The module's item under Shop Parameters; the settings pages are its tabs. */
    public const SETTINGS_ITEM = 'AdminSomcpSettings';

    /**
     * Pages that are gone, to the page that now holds what they showed:
     * Access and security became the settings of Connected assistants. A
     * link written before still lands, and their menu entries are removed.
     */
    public const RETIRED_PAGES = ['access' => ['AdminSomcpAccess', 'assistants']];

    /**
     * The pane the settings open on: one card per page, and no page shown.
     */
    public const HOME_PANE = 'home';

    /** @var array<int, string> Classes loaded together, in dependency order. */
    private const CLASSES = [
        'SomcpConfig',
        'SomcpRandom',
        'SomcpLogger',
        'SomcpHttp',
        'SomcpNovalo',
        'SomcpScope',
        'SomcpPermission',
        'SomcpMetadata',
        'SomcpOAuthClient',
        'SomcpOAuthToken',
        'SomcpOAuthServer',
        'SomcpGuard',
        'SomcpNotify',
        'SomcpBackOffice',
        'SomcpJsonRpc',
        'SomcpProtocol',
        'SomcpRequestState',
        'SomcpElicitation',
        'SomcpUpload',
        'SomcpDownload',
        'SomcpTool',
        'SomcpNativeModules',
        'SomcpStats',
        'SomcpCatalog',
        'SomcpModules',
        'SomcpThemeTemplate',
        'SomcpThemeEmail',
        'SomcpRows',
        'SomcpWatchedDb',
        'SomcpWatchedDoctrine',
        'SomcpFiles',
        'SomcpWatchedFiles',
        'SomcpHistory',
        'SomcpToolRegistry',
        'SomcpPrompt',
        'SomcpPromptRegistry',
        'SomcpCompact',
        'SomcpContract',
        'SomcpPsMcpTools',
        'SomcpModuleSearch',
        'SomcpPsMcpServer',
        'SomcpDiagnostic',
        'SomcpUpdate',
        'SomcpUpgrade',
        'SomcpClock',
        'SomcpContributors',
        'SomcpOtherModules',
        'SomcpProvider',
        'SomcpAssistant',
        'SomcpRelay',
        'SomcpAssistantMemory',
        'SomcpModuleSettings',
        'SomcpAssistantChat',
        'SomcpAssistantTask',
        'SomcpChatbotCustomization',
        'SomcpChatbotModules',
        'SomcpChatbotPage',
        'SomcpChatbot',
        'SomcpMailing',
    ];

    /** @var array<int, string> */
    private $confirmations = [];

    /** @var array<int, string> */
    private $pageErrors = [];

    /** @var string The settings page being drawn, a key of settingsPages(). */
    private $settingsPane = 'config';

    public function __construct()
    {
        $this->name = 'somcp';
        $this->tab = 'administration';
        $this->version = '2.1.3';
        $this->author = 'Novalo';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = $this->trans('O\'So MCP Server', [], 'Modules.Somcp.Admin');
        $this->description = $this->trans(
            'Lets AI assistants such as Claude, ChatGPT or Mistral connect to this shop, with each employee approving what they may do.',
            [],
            'Modules.Somcp.Admin'
        );
        $this->confirmUninstall = $this->trans(
            'Uninstalling deletes every connected assistant, approval and token. Assistants connected right now lose their access immediately. Continue?',
            [],
            'Modules.Somcp.Admin'
        );
    }

    /**
     * Loads the module classes.
     *
     * The classes of classes/ have no autoloader, following the same choice as
     * the other Novalo modules: one require per file, called from the entry
     * points that need them. What Composer brings is loaded by dependencies().
     */
    public static function bootClasses(): void
    {
        foreach (self::CLASSES as $class) {
            if (!class_exists($class, false)) {
                require_once _PS_MODULE_DIR_ . 'somcp/classes/' . $class . '.php';
            }
        }
    }

    /**
     * Loads the module's Composer dependencies when nothing has yet.
     *
     * PrestaShop registers a module's autoloader through its Symfony kernel,
     * which a legacy front controller of PrestaShop 8 never boots: there, the
     * classes of vendor/ and of src/ were simply not found. One place for
     * every entry point that needs them - the sign-in page's limits and
     * anti-robot check, the tool search and compact mode. A shop that
     * installed the module with Composer has them in its own vendor/ already.
     */
    public static function dependencies(): void
    {
        if (class_exists('RateLimit\\Rate') && class_exists('AltchaOrg\\Altcha\\Altcha')
            && class_exists('Novalo\\McpToolDiscovery\\Discovery')
            && class_exists('Novalo\\Somcp\\Security\\DbRateLimiter')) {
            return;
        }
        $autoload = _PS_MODULE_DIR_ . 'somcp/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    /**
     * The block Scheduled tasks of the built-in assistant's page, for the
     * shop the page is on: the address the host calls holds that shop's key.
     *
     * @return array<string, mixed>
     */
    private function scheduledTasksBlock(): array
    {
        $idShop = self::currentShopId();
        $rhythm = SomcpAssistantTask::rhythm($idShop);
        $address = SomcpAssistantTask::address($idShop);
        $last = SomcpAssistantTask::lastCall($idShop);

        return [
            'address' => $address,
            'crontab' => ($rhythm === 60 ? '0 * * * *' : '*/' . $rhythm . ' * * * *') . ' curl -fsS "' . $address . '" >/dev/null',
            'rhythm' => $rhythm,
            'rhythms' => SomcpAssistantTask::RHYTHMS,
            'last_call' => $last !== '' ? Tools::displayDate($last, true) : '',
            'late' => SomcpAssistantTask::isLate($idShop),
        ];
    }

    /**
     * The contributors for the Help tab, each share written the way the
     * employee's language writes numbers (2.1 in English, 2,1 in French).
     *
     * @return array<int, array<string, mixed>>
     */
    private function contributorsShown(): array
    {
        $people = SomcpContributors::all();
        foreach ($people as &$person) {
            try {
                $person['percent_shown'] = $this->context->getCurrentLocale()->formatNumber($person['percent']);
            } catch (Throwable $e) {
                $person['percent_shown'] = (string) $person['percent'];
            }
        }
        unset($person);

        return $people;
    }

    /**
     * The legacy context this module instance was built with.
     *
     * Module already holds it in a protected property, so the module has no
     * reason to ask the core for it a second time - which PrestaShop 9 flags,
     * being in the middle of moving that context behind Symfony services.
     *
     * @return Context
     */
    public function getModuleContext(): Context
    {
        return $this->context;
    }

    /**
     * The legacy context, for the classes and tools around the module.
     *
     * One way in, and it goes through the module instance. The day this has to
     * become a service lookup, there is one method to change rather than every
     * class that needs to know which shop is answering.
     *
     * @return Context
     *
     * @throws PrestaShopException when the module itself cannot be loaded
     */
    public static function legacyContext(): Context
    {
        $module = Module::getInstanceByName('somcp');
        if (!$module instanceof self) {
            throw new PrestaShopException('The somcp module could not be loaded.');
        }

        return $module->getModuleContext();
    }

    /**
     * Translates from a static context.
     *
     * Tools declare themselves in a static define(), with no module instance to
     * hand. Rather than let their titles stay in English in a back office the
     * merchant reads in their own language, they go through here.
     *
     * Falls back to the source string instead of throwing: a missing catalogue
     * must not take the tool listing down with it.
     *
     * @param string $source
     * @param array<string, string> $params
     *
     * @return string
     */
    public static function t(string $source, array $params = []): string
    {
        $module = Module::getInstanceByName('somcp');

        return $module instanceof self ? $module->l10n($source, $params) : $source;
    }

    /**
     * The shop answering the current request.
     *
     * @return Shop
     */
    public static function currentShop(): Shop
    {
        return self::legacyContext()->shop;
    }

    /**
     * Identifier of the shop answering the current request.
     *
     * @return int
     */
    public static function currentShopId(): int
    {
        return (int) self::legacyContext()->shop->id;
    }

    /**
     * A count of tokens, grouped by thousands, for the settings page.
     *
     * @param int $tokens
     *
     * @return string
     */
    public static function formatTokens(int $tokens): string
    {
        return number_format($tokens, 0, '.', ' ');
    }

    /**
     * Makes the rest of the request run as one shop, whatever the back office
     * is set to: the tools, the settings and the assistants all read the shop
     * of the context. Used by the built-in chat, whose conversation belongs to
     * one shop even when the back office shows all of them.
     *
     * @param int $idShop
     *
     * @return void
     */
    public static function actAsShop(int $idShop): void
    {
        if ($idShop <= 0 || (Shop::getContext() === Shop::CONTEXT_SHOP && self::currentShopId() === $idShop)) {
            return;
        }
        Shop::setContext(Shop::CONTEXT_SHOP, $idShop);
        self::legacyContext()->shop = new Shop($idShop);
    }

    /**
     * Translates one of the module's own strings.
     *
     * Module::trans() is protected, so the classes and controllers around the
     * module cannot call it. They come through here, which also keeps the
     * translation domain written in exactly one place.
     *
     * @param string $source English source string, as it appears in the XLF files
     * @param array<string, string> $params placeholders, e.g. ['%status%' => '404']
     *
     * @return string
     */
    public function l10n(string $source, array $params = []): string
    {
        return $this->trans($source, $params, 'Modules.Somcp.Admin');
    }

    /**
     * The title of the settings pages: the module's name, and what it is
     * for, in the employee's language.
     *
     * @return string
     */
    public function pageTitle(): string
    {
        return $this->l10n('%name% for PrestaShop', ['%name%' => $this->displayName]);
    }

    /**
     * The title of the settings pages on PrestaShop 9.
     *
     * There the header is drawn from the menu: its title is the name of the
     * menu item, MCP server, whatever the page sets, and this hook is the one
     * place a module may change it. The item keeps its short name in the menu.
     *
     * @param array<string, mixed> $params
     */
    public function hookActionObjectAddAfter(array $params): void
    {
        // These three run on every object the shop saves, a visitor's cart
        // included: nothing is loaded and nothing is read unless a tool is
        // running, which is the only time SomcpHistory exists.
        if (class_exists('SomcpHistory', false) && ($params['object'] ?? null) instanceof ObjectModel) {
            SomcpHistory::added($params['object']);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionObjectUpdateBefore(array $params): void
    {
        if (class_exists('SomcpHistory', false) && ($params['object'] ?? null) instanceof ObjectModel) {
            SomcpHistory::updating($params['object']);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionObjectDeleteBefore(array $params): void
    {
        $object = $params['object'] ?? null;
        if (!$object instanceof ObjectModel) {
            return;
        }
        if ($object instanceof Customer || $object instanceof Employee) {
            // A customer deleted from anywhere takes what the history, the
            // chatbot and the mailing kept of them, an employee pauses his
            // scheduled tasks:
            // the cases that load the classes outside a tool.
            self::bootClasses();
        }
        if ($object instanceof Customer) {
            // Whether the GDPR module is installed or not.
            SomcpChatbot::eraseCustomer((int) $object->id);
            SomcpMailing::eraseCustomer((int) $object->id);
        }
        if ($object instanceof Employee) {
            SomcpAssistantTask::employeeGone((int) $object->id);
        }
        if (class_exists('SomcpHistory', false)) {
            SomcpHistory::deleting($object);
        }
    }

    /**
     * The GDPR module erases a customer: his conversations with the chatbot
     * go, and those of a visitor who gave the same address.
     *
     * @param array<string, mixed> $customer the fields of the customer, or the e-mail or the phone alone without an account
     *
     * @return string JSON, as the GDPR module expects of every module
     */
    public function hookActionDeleteGDPRCustomer(array $customer): string
    {
        self::bootClasses();
        SomcpChatbot::eraseCustomer((int) ($customer['id'] ?? 0));
        SomcpChatbot::eraseEmail((string) ($customer['email'] ?? ''));
        // The marketing messages sent to him: rows that name his account only.
        SomcpMailing::eraseCustomer((int) ($customer['id'] ?? 0));

        return (string) json_encode(true);
    }

    /**
     * The GDPR module exports what the shop holds on a customer: his messages
     * with the chatbot, then the marketing e-mails sent to him, or a sentence
     * when there are none. It writes each row under its own names, so the two
     * kinds follow one another in one answer.
     *
     * @param array<string, mixed> $customer see hookActionDeleteGDPRCustomer()
     *
     * @return string JSON, as the GDPR module expects of every module
     */
    public function hookActionExportGDPRData(array $customer): string
    {
        self::bootClasses();
        // A marketing e-mail only ever goes to an account: an address alone
        // has none.
        $rows = array_merge(
            SomcpChatbot::exportOf((int) ($customer['id'] ?? 0), (string) ($customer['email'] ?? '')),
            SomcpMailing::exportOf((int) ($customer['id'] ?? 0))
        );

        // A message cut in the middle of a character must not cost the
        // customer the rest of his export.
        return (string) json_encode(
            $rows !== [] ? $rows : $this->l10n('No conversation with the chatbot and no marketing e-mail kept for this customer.'),
            JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * Every e-mail of the shop passes here before it leaves. Only a marketing
     * message the module is sending gets anything: its unsubscribe headers.
     *
     * @param array<string, mixed> $params message, by reference
     */
    public function hookActionMailAlterMessageBeforeSend(array $params): void
    {
        // Not loaded means no message of the module is being sent in this
        // request: an order confirmation must not cost the load of a class.
        if (!class_exists('SomcpMailing', false)) {
            return;
        }
        SomcpMailing::alterMessage($params['message'] ?? null);
    }

    /**
     * Design > Email Theme lists the e-mails it can generate: the marketing
     * e-mail of the module is added to each theme.
     *
     * @param array<string, mixed> $params mailThemes
     */
    public function hookActionListMailThemes(array $params): void
    {
        self::bootClasses();
        SomcpMailing::addToThemes($params['mailThemes'] ?? null, _PS_ROOT_DIR_ . '/mails/themes');
    }

    /**
     * An e-mail is being generated from its layout: ours is told the layout
     * of its theme and the sentences of its foot.
     *
     * @param array<string, mixed> $params mailLayout, and mailLayoutVariables by reference
     */
    public function hookActionBuildMailLayoutVariables(array $params): void
    {
        if (!class_exists('SomcpMailing', false) || !isset($params['mailLayoutVariables']) || !is_array($params['mailLayoutVariables'])) {
            return;
        }
        SomcpMailing::layoutVariables($params['mailLayout'] ?? null, $params['mailLayoutVariables']);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionAdminBreadcrumbModifier(array $params): void
    {
        $tab = $params['breadcrumb']['tab'] ?? null;
        if (!$this->context->controller instanceof SomcpSettingsController || !is_object($tab)
            || !isset($tab->name, $tab->href, $tab->icon, $tab->attributes)) {
            return;
        }

        // The class PrestaShop gave, built again: its fields are read-only.
        $class = get_class($tab);
        $params['breadcrumb']['tab'] = new $class($this->pageTitle(), $tab->href, $tab->icon, $tab->attributes);
    }

    /**
     * Whether the official MCP server of PrestaShop (ps_mcp_server) reads the
     * tools and prompts of this module: the seven tools of compact mode and the
     * prompts of prompts/ in src/PsMcpServer/, which run through
     * SomcpPsMcpServer as the account chosen in the settings. This module
     * never reads its own: SomcpPsMcpTools leaves it out.
     *
     * @return bool
     */
    public function isMcpCompliant(): bool
    {
        return true;
    }

    /**
     * @return bool
     */
    public function install(): bool
    {
        if (!parent::install()) {
            return false;
        }

        self::bootClasses();

        foreach (self::ESSENTIAL_HOOKS as $hook) {
            if (!$this->registerHook($hook)) {
                $this->_errors[] = $this->trans(
                    'The %hook% hook could not be registered, and the module cannot answer without it.',
                    ['%hook%' => $hook],
                    'Modules.Somcp.Admin'
                );

                return false;
            }
        }

        foreach (self::OPTIONAL_HOOKS as $hook) {
            // A shop that refuses one of these still works; it only loses the
            // convenience the hook provides.
            $this->registerHook($hook);
        }

        if (!$this->installDatabase()) {
            $this->_errors[] = $this->trans('The module tables could not be created.', [], 'Modules.Somcp.Admin');

            return false;
        }

        if (!$this->installTabs()) {
            $this->_errors[] = $this->trans('The module pages could not be installed.', [], 'Modules.Somcp.Admin');

            return false;
        }

        $this->declareToolHook();
        SomcpConfig::seed();
        // A new shop has no assistant used to the full list yet, so it starts
        // in compact mode; the default stays off for the shops that update.
        Configuration::updateValue(SomcpConfig::TOOLS_COMPACT, '1', false, 0, 0);
        SomcpBackOffice::rememberAdminDir();
        SomcpUpgrade::done();

        return true;
    }

    /**
     * @return bool
     */
    public function uninstall(): bool
    {
        self::bootClasses();

        // Data first, then PrestaShop's own cleanup: doing it the other way
        // round leaves the module gone and its tables behind.
        $this->uninstallTabs();
        $this->uninstallDatabase();
        $this->undeclareToolHook();
        SomcpUpload::removeStore();
        SomcpDownload::removeExports();
        SomcpFiles::removeCopies();
        SomcpConfig::purge();
        SomcpUpdate::purge();
        SomcpUpgrade::purge();
        SomcpContributors::purge();
        SomcpOtherModules::purge();
        SomcpModuleSearch::purge();
        SomcpAssistant::purge();
        SomcpAssistantMemory::purge();
        SomcpAssistantTask::purge();
        SomcpChatbot::purge();
        SomcpMailing::purge();
        SomcpLogger::purge();
        SomcpHistory::purge();

        return parent::uninstall();
    }

    /**
     * Declares the routes that cannot live under /module/somcp/.
     *
     * Three addresses are in that situation: the authorization server document,
     * which RFC 8414 anchors at the root of the domain, and the two documents
     * that announce the server to an agent that only knows the domain
     * (SomcpMetadata::DOCUMENTS). PrestaShop matches
     * these routes only when friendly URLs are enabled, and a shop installed in
     * a subdirectory cannot reach the domain root at all - the diagnostic in
     * the settings reports both cases by calling the address for real.
     *
     * @return array<string, array<string, mixed>>
     */
    public function hookModuleRoutes(): array
    {
        self::bootClasses();

        $routes = [
            'module-somcp-wellknown-as' => [
                'controller' => 'wellknown',
                'rule' => '.well-known/oauth-authorization-server/' . SomcpConfig::ISSUER_PATH,
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => 'somcp',
                    'controller' => 'wellknown',
                ],
            ],
        ];
        // The Server Card and the AI catalog, at the root of the domain for
        // the same reason. Declared whatever the setting says: the controller
        // answers 404 while the server is not announced, as for a dead link.
        foreach (SomcpMetadata::DOCUMENTS as $document => $path) {
            $routes['module-somcp-wellknown-' . $document] = [
                'controller' => 'wellknown',
                'rule' => $path,
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => 'somcp',
                    'controller' => 'wellknown',
                    'somcp_document' => $document,
                ],
            ];
        }

        return $routes;
    }

    /**
     * Keeps track of the administration folder name, and puts the chat button
     * of the built-in assistant on every back office page.
     *
     * A front controller has no _PS_ADMIN_DIR_, so the authorization endpoint
     * could not build the address of the consent screen without this. The value
     * is refreshed on every back office page because PrestaShop renames that
     * folder by itself the first time a shop is used.
     *
     * The chat is written straight into the page head rather than added through
     * the controller's media list: pages built on Symfony have no such list,
     * and this hook output reaches the head of both kinds of page.
     *
     * @return string
     */
    public function hookDisplayBackOfficeHeader(): string
    {
        self::bootClasses();
        SomcpBackOffice::rememberAdminDir();
        // Before anything of the module reads its tables. The sign-in page
        // draws this hook too: nobody there may start an update.
        $employee = $this->context->employee;
        if (!$employee instanceof Employee || (int) $employee->id <= 0 || !SomcpUpgrade::finish($this)) {
            return '';
        }
        // A shop nothing calls any more still loses its old journal lines.
        SomcpLogger::purgeIfDue();

        $head = '';
        if ($this->threadTalk() !== null) {
            $this->context->smarty->assign('somcp_talk', $this->talkAssets());
            $head = $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'somcp/views/templates/hook/chatbot_thread_head.tpl');
        }
        if (!$this->assistantShown()) {
            return $head;
        }

        $config = [
            'endpoint' => $this->context->link->getAdminLink(SomcpBackOffice::ASSISTANT_CONTROLLER, true, [], ['ajax' => 1]),
            'neuron' => 'https://github.com/neuron-core/neuron-ai',
            // Symfony pages keep their legacy name here too, e.g. AdminOrders.
            'page' => isset($this->context->controller->controller_name) ? (string) $this->context->controller->controller_name : (string) Tools::getValue('controller'),
            'maxFiles' => SomcpAssistantChat::MAX_FILES,
            'maxFileBytes' => SomcpAssistantChat::MAX_FILE_BYTES,
            // The gear in the chat header opens the module settings, in a new
            // tab so the page the employee is on is not lost.
            'settingsUrl' => $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => 'somcp']),
            'text' => [
                'title' => $this->l10n('Built-in assistant'),
                'subtitle' => $this->l10n('Acts with your rights and asks before any change'),
                'open' => $this->l10n('Open the built-in assistant'),
                'button' => $this->l10n('Assistant'),
                'enlarge' => $this->l10n('Enlarge'),
                'reduce' => $this->l10n('Reduce'),
                'mistakes' => $this->l10n('This is an AI and can make mistakes.'),
                'close' => $this->l10n('Close'),
                'settings' => $this->l10n('Module settings'),
                'placeholder' => $this->l10n('Write your message...'),
                'send' => $this->l10n('Send'),
                // The microphone, where the browser can write what is said.
                'dictate' => $this->l10n('Dictate your message'),
                'dictateStop' => $this->l10n('Stop dictating'),
                // Several openings, one drawn at random for each empty
                // conversation, none of them a greeting: a "good morning"
                // shown at eleven at night read as broken.
                'hellos' => [
                    $this->l10n('What can I do for the shop?'),
                    $this->l10n('Where shall we start?'),
                    $this->l10n('How can I help you?'),
                    $this->l10n('Shall we start a new adventure?'),
                    $this->l10n('Your shop is waiting for your instructions.'),
                    $this->l10n('What are we working on?'),
                ],
                'newThread' => $this->l10n('New conversation'),
                'threads' => $this->l10n('Conversations'),
                'deleteThread' => $this->l10n('Delete this conversation'),
                'approvalTitle' => $this->l10n('Confirmation requested'),
                'approve' => $this->l10n('Approve'),
                'refuse' => $this->l10n('Refuse'),
                'approved' => $this->l10n('Approved'),
                'refused' => $this->l10n('Refused'),
                'working' => $this->l10n('Working...'),
                'summarized' => $this->l10n('Earlier messages were summarized to keep the cost down.'),
                'tokens' => $this->l10n('This month: %tokens% tokens'),
                'tokensOf' => $this->l10n('This month: %tokens% of %cap% tokens'),
                'estimate' => $this->l10n('about %cost%, estimated'),
                'failed' => $this->l10n('Something went wrong. Try again.'),
                // Under a message that did not go through, or got no answer.
                'unsent' => $this->l10n('Not sent.'),
                'unanswered' => $this->l10n('No answer.'),
                'retry' => $this->l10n('Retry'),
                'poweredBy' => $this->l10n('Powered by'),
                'attach' => $this->l10n('Attach files from your computer'),
                'removeFile' => $this->l10n('Remove this file'),
                'fileTooBig' => $this->l10n('This file cannot be sent: only images, PDF and text files up to 5 MB are accepted.'),
                'add' => $this->l10n('Add files or a prompt'),
                'addFiles' => $this->l10n('Add files'),
                'filesHint' => $this->l10n('Images, PDF and text'),
                'prompts' => $this->l10n('Prompts'),
                'optional' => $this->l10n('(optional)'),
                'dropPrompt' => $this->l10n('Do not use this prompt'),
                'toStart' => $this->l10n('To get started'),
                'oneChange' => $this->l10n('1 change'),
                'changes' => $this->l10n('%count% changes'),
                'technical' => $this->l10n('See the technical data'),
                'waiting' => $this->l10n('Waiting for your answer...'),
                'search' => $this->l10n('Search a conversation'),
                'noThread' => $this->l10n('No conversation found'),
                'today' => $this->l10n('Today'),
                'yesterday' => $this->l10n('Yesterday'),
                'earlier' => $this->l10n('Earlier'),
                'copy' => $this->l10n('Copy the answer'),
                'copied' => $this->l10n('Copied'),
                'yes' => $this->l10n('Yes'),
                'no' => $this->l10n('No'),
                'chooseAssistant' => $this->l10n('Choose the assistant'),
                'assistants' => $this->l10n('Assistants'),
                'defaultBadge' => $this->l10n('Default'),
                'models' => $this->l10n('Models'),
                'backToAssistants' => $this->l10n('Back to the assistants'),
                'modelNote' => $this->l10n('The model picked applies to this conversation. The default model is changed in the module settings.'),
                // Shown in turn while the assistant works, a few seconds each.
                'verbs' => [
                    $this->l10n('Cogitating...'),
                    $this->l10n('Thinking...'),
                    $this->l10n('Looking it up...'),
                    $this->l10n('Checking...'),
                    $this->l10n('Writing...'),
                ],
                'chooseShop' => $this->l10n('Which shop are we working on?'),
                'chooseShopHint' => $this->l10n('The conversation stays tied to the shop you pick.'),
                'pickShop' => $this->l10n('Choose a shop to start'),
                'conversationFor' => $this->l10n('This conversation is for the shop %shop%'),
                'think' => $this->l10n('Deep thinking'),
                'thinkHint' => $this->l10n('Slower, uses more tokens'),
                'thinkPill' => $this->l10n('Thinking'),
                'web' => $this->l10n('Web search'),
                'webHint' => $this->l10n('Web pages cited as sources'),
                'webPill' => $this->l10n('Web search'),
                'memory' => $this->l10n('Memory'),
                'memoryHint' => $this->l10n('Remember this conversation'),
                'memoryPill' => $this->l10n('No memory'),
                'removeSwitch' => $this->l10n('Remove %name%'),
                'thought' => $this->l10n('Thought it through'),
                'sources' => $this->l10n('Sources'),
                'tasks' => $this->l10n('Scheduled tasks'),
                'noTask' => $this->l10n('No scheduled task yet. Ask the assistant to set one up.'),
                'manual' => $this->l10n('Manual'),
                'auto' => $this->l10n('Auto'),
                'paused' => $this->l10n('Paused'),
                'everyHour' => $this->l10n('Every hour at minute %minute%'),
                'everyDay' => $this->l10n('Every day at %time%'),
                'everyWeek' => $this->l10n('Every week on %days% at %time%'),
                'everyMonth' => $this->l10n('Every month on day %day% at %time%'),
                'runsAs' => $this->l10n('Runs with the rights of %name%'),
                // The card of a scheduled task waiting for approval.
                'seeContent' => $this->l10n('See the content'),
                'cancel' => $this->l10n('Cancel'),
                'create' => $this->l10n('Create'),
                'update' => $this->l10n('Update'),
                'taskName' => $this->l10n('Name'),
                'taskInstruction' => $this->l10n('Instruction'),
                'taskFrequency' => $this->l10n('Frequency'),
                'taskRunsAs' => $this->l10n('Runs with the rights of'),
                'taskMode' => $this->l10n('How it runs'),
                'taskModeHint' => $this->l10n('Manual: each change the task asks for waits for your approval. Auto: the task makes its changes without asking.'),
                'before' => $this->l10n('Before'),
                'after' => $this->l10n('After'),
                'noChange' => $this->l10n('Nothing changes.'),
                'nextRun' => $this->l10n('Next run: %date%'),
                'lastRun' => $this->l10n('Last run: %date%'),
                'never' => $this->l10n('Never'),
                'openConversation' => $this->l10n('Open the conversation'),
                'pause' => $this->l10n('Pause'),
                'resume' => $this->l10n('Resume'),
                'editTask' => $this->l10n('Edit'),
                'deleteTask' => $this->l10n('Delete'),
                'newTask' => $this->l10n('New task'),
                // Put in the message field, then completed and sent by the employee.
                'newTaskRequest' => $this->l10n('Create a scheduled task:'),
                'editTaskRequest' => $this->l10n('Change the scheduled task "%name%" (id_task %id%):'),
                'deleteTaskConfirm' => $this->l10n('Delete the scheduled task %name%?'),
                // By the status SomcpAssistantTask keeps of the last run.
                'taskStatus' => [
                    'done' => $this->l10n('Done'),
                    'failed' => $this->l10n('Failed'),
                    SomcpAssistantTask::WAITING_APPROVAL => $this->l10n('Waiting for your approval'),
                    SomcpAssistantTask::CAP_REACHED => $this->l10n('Monthly cap of tokens reached'),
                    SomcpAssistantTask::EMPLOYEE_UNAVAILABLE => $this->l10n('Paused: its employee can no longer run it'),
                ],
            ],
        ];

        $this->context->smarty->assign([
            // Encoded here, escaped by the template into an attribute.
            'somcp_assistant_config' => (string) json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            'somcp_assistant_css' => $this->viewUrl('css/assistant.css'),
            'somcp_assistant_js' => $this->viewUrl('js/assistant.js'),
            'somcp_chat_text_js' => $this->viewUrl('js/chat-text.js'),
        ]);

        return $head . $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'somcp/views/templates/hook/assistant_head.tpl');
    }

    /**
     * Tells an agent reading a page of the shop where the discovery documents
     * are, in a Link header (RFC 8288), while the merchant announces the
     * server: the AI catalog, the Server Card, and the shop's llms.txt when
     * it has one where it is read. A header rather than a tag in the page:
     * an agent asks for it without downloading the page, and the theme is
     * left as it is. Sent from the hook the chat bubble already uses, which
     * runs on every page of the shop before anything is printed.
     */
    private function announceOnPage(): void
    {
        if (headers_sent() || !SomcpMetadata::announced()) {
            return;
        }
        $links = [
            '<' . SomcpConfig::discoveryUrl(SomcpMetadata::CATALOG) . '>; rel="service-desc"; type="' . SomcpMetadata::CATALOG_TYPE . '"',
            '<' . SomcpConfig::discoveryUrl(SomcpMetadata::CARD) . '>; rel="service-desc"; type="' . SomcpMetadata::CARD_TYPE . '"',
        ];
        // Only at the root of a domain is llms.txt the one that is read:
        // see somcp_get_llms_txt, which warns of the same.
        $shop = self::currentShop();
        if ((string) $shop->physical_uri === '/' && is_file(_PS_ROOT_DIR_ . '/llms.txt')) {
            $links[] = '<' . rtrim(SomcpConfig::shopBaseUrl($shop), '/') . '/llms.txt>; rel="describedby"; type="text/plain"';
        }
        // Added to the Link headers the page may already carry, never in
        // their place.
        header('Link: ' . implode(', ', $links), false);
    }

    /**
     * The chat bubble of the storefront, on every page of the shop but those
     * of SomcpChatbot::HIDDEN_ON, while Chatbot on the shop is on and its
     * provider can answer (SomcpChatbot::silentBecause()).
     *
     * The page only receives the addresses the bubble calls and loads, and
     * its texts: nothing about the customer, whose conversation the script asks for
     * once the bubble is opened. The style sheet is scoped under one class,
     * so the theme is left as it is, Classic or Hummingbird.
     */
    public function hookActionFrontControllerSetMedia(): void
    {
        $controller = $this->context->controller;
        // The module's own pages - the sign-in of an assistant, the address
        // of the bubble - are not pages of the shop.
        if (!$controller instanceof FrontController
            || ($controller instanceof ModuleFrontController && $controller->module->name === $this->name)) {
            return;
        }
        self::bootClasses();
        $this->announceOnPage();
        $page = (string) $controller->php_self;
        // Its texts in the language of the page.
        $settings = SomcpChatbot::settings(self::currentShopId(), (int) $this->context->language->id);
        if (!$settings['on'] || !SomcpChatbot::shownOn($page)
            || SomcpChatbot::silentBecause(self::currentShopId(), $settings['id_provider']) !== '') {
            return;
        }
        // A customer group the merchant keeps the chat from gets no bubble.
        $customer = $this->context->customer;
        if (!SomcpChatbot::offeredTo(self::currentShopId(), $customer instanceof Customer && $customer->isLogged() ? (int) $customer->id : 0)) {
            return;
        }
        // Each file under an address that carries the version of the module
        // and the date the file was written, as the back office loads its
        // own: a host that keeps a script a week (a CDN in front of the shop
        // did) went on serving the chat of the version before, without the
        // product cards or the microphone the server answered for. Declared
        // as addresses rather than as files of the shop, the only way that
        // holds everywhere: PrestaShop 8.0 looks for a file named with its
        // version once scripts are combined, and finds none.
        $controller->registerStylesheet('modules-somcp-chatbot', $this->viewUrl('css/chatbot.css'), [
            'media' => 'all',
            'priority' => 200,
            'server' => 'remote',
        ]);
        // How an answer is read, shared with the built-in assistant of the
        // back office: before the chat, which calls it.
        $controller->registerJavascript('modules-somcp-chat-text', $this->viewUrl('js/chat-text.js'), [
            'position' => 'bottom',
            'priority' => 199,
            'server' => 'remote',
        ]);
        $controller->registerJavascript('modules-somcp-chatbot', $this->viewUrl('js/chatbot.js'), [
            'position' => 'bottom',
            'priority' => 200,
            'server' => 'remote',
        ]);
        $kind = SomcpChatbot::pageKind($page);
        $names = $this->namesOnPage($controller);
        Media::addJsDef(['somcpChatbot' => $this->chatbotConfig($settings, $kind, $names) + ['page' => SomcpChatbotPage::shown($kind, $names['search'] ?? '')]]);
    }

    /**
     * What the texts of the chat may name on a page: see
     * SomcpChatbot::MARKERS. Read from the page itself, which every visitor
     * gets the same, so a page kept by a cache names nothing of anyone.
     *
     * @param FrontController $controller
     *
     * @return array<string, string>
     */
    private function namesOnPage(FrontController $controller): array
    {
        $names = ['shop' => (string) Configuration::get('PS_SHOP_NAME')];
        $idLang = (int) $this->context->language->id;
        // An object of PrestaShop holds its name as a text or, read without
        // a language, as one text per language.
        $named = static function ($object, string $field = 'name') use ($idLang): string {
            $name = is_object($object) && !empty($object->id) ? ($object->{$field} ?? '') : '';

            return trim((string) (is_array($name) ? ($name[$idLang] ?? '') : $name));
        };
        if ($controller instanceof ProductController) {
            $product = $controller->getProduct();
            $names['product'] = $named($product);
            $names['category'] = $named($controller->getCategory());
            $idBrand = (int) $named($product, 'id_manufacturer');
            $names['brand'] = $idBrand > 0 ? (string) Manufacturer::getNameById($idBrand) : '';
        } elseif ($controller instanceof CategoryController) {
            $names['category'] = $named($controller->getCategory());
        } elseif ($controller instanceof ManufacturerController) {
            // By its id: PrestaShop 8.0 has no method that hands over the
            // brand, the supplier or the page its controller shows.
            $brand = new Manufacturer((int) Tools::getValue('id_manufacturer'), $idLang);
            $names['brand'] = $brand->active ? $named($brand) : '';
        } elseif ($controller instanceof SupplierController) {
            $supplier = new Supplier((int) Tools::getValue('id_supplier'), $idLang);
            $names['supplier'] = $supplier->active ? $named($supplier) : '';
        } elseif ($controller instanceof SearchController) {
            $searched = Tools::getValue('s', Tools::getValue('search_query', ''));
            $searched = is_string($searched) ? trim((string) preg_replace('/\s+/u', ' ', strip_tags($searched))) : '';
            $names['search'] = Tools::strlen($searched) <= SomcpChatbot::SEARCH_MAX ? $searched : '';
        } elseif ($controller instanceof CmsController) {
            $page = new CMS((int) Tools::getValue('id_cms'), $idLang);
            $names['page'] = $page->active ? $named($page, 'meta_title') : '';
            // The root of the categories of pages is called Home, as the shop
            // itself: no page of that name.
            $idList = (int) Tools::getValue('id_cms_category');
            if ($names['page'] === '' && $idList > 1) {
                $list = new CMSCategory($idList, $idLang);
                $names['page'] = $list->active ? $named($list) : '';
            }
        }

        return $names;
    }

    /**
     * What the welcome of the chat says on a kind of page: what the merchant
     * wrote for it, else the module's own words for it, else the general
     * welcome.
     *
     * @param array<string, mixed> $settings SomcpChatbot::settings()
     * @param string $kind a key of SomcpChatbot::PAGES, or empty
     * @param array<string, string> $names SomcpChatbot::MARKERS of the page
     *
     * @return array{title: string, text: string, suggestions: array<int, string>}
     */
    private function chatbotWelcome(array $settings, string $kind, array $names): array
    {
        $design = $settings['design'];
        $written = $settings['pages'][$kind][(int) $this->context->language->id] ?? [];
        $own = $this->ownPageWords($kind, (string) $this->context->language->locale);
        $first = static function (string ...$texts) use ($names): string {
            foreach ($texts as $text) {
                $filled = SomcpChatbot::fill($text, $names);
                if ($filled !== '') {
                    return $filled;
                }
            }

            return '';
        };
        $questions = [];
        foreach ([$written['questions'] ?? $own['questions'], $design['questions'], [
            $this->l10n('Where is my order?'),
            $this->l10n('What are the delivery times?'),
            $this->l10n('How do I return a product?'),
        ]] as $list) {
            $questions = $questions !== [] ? $questions : array_values(array_filter(array_map(static function (string $question) use ($names): string {
                return SomcpChatbot::fill($question, $names);
            }, $list)));
        }

        return [
            'title' => $first($written['title'] ?? '', $design['welcome_title'], $this->l10n('Hello! How can I help you?')),
            'text' => $first($written['text'] ?? $own['text'], $design['welcome_text'], $this->l10n('Ask me about our products, the delivery or your order.')),
            'suggestions' => $questions,
        ];
    }

    /**
     * The module's own words for a kind of page, in a language.
     *
     * @param string $kind a key of SomcpChatbot::PAGES
     * @param string $locale
     *
     * @return array{text: string, questions: array<int, string>}
     */
    private function ownPageWords(string $kind, string $locale): array
    {
        $translator = self::legacyContext()->getTranslator();
        $marks = [];
        foreach (array_keys(SomcpChatbot::MARKERS) as $marker) {
            $marks['%' . $marker . '%'] = '{' . $marker . '}';
        }
        $say = static function (string $source) use ($translator, $locale, $marks): string {
            return $source === '' ? '' : $translator->trans($source, $marks, 'Modules.Somcp.Admin', $locale);
        };
        $own = SomcpChatbot::OWN_PAGES[$kind] ?? ['text' => '', 'questions' => []];

        return ['text' => $say($own['text']), 'questions' => array_map($say, $own['questions'])];
    }

    /**
     * Keeps the welcome a merchant wrote before the kinds of page had theirs:
     * his words go on being shown on every page, instead of the module's own
     * for each. Once, when the shop is updated: he then changes them on the
     * page Chatbot.
     */
    public function keepChatbotWelcome(): void
    {
        self::bootClasses();
        $db = Db::getInstance();
        $rows = static function (string $key) use ($db): array {
            $found = $db->executeS('SELECT `value`, `id_shop_group`, `id_shop` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'' . pSQL($key) . '\'', true, false);

            return is_array($found) ? $found : [];
        };
        if ($rows(SomcpChatbot::PAGE_TEXTS) !== []) {
            return;
        }
        $translator = self::legacyContext()->getTranslator();
        foreach ($rows(SomcpChatbot::DESIGN) as $row) {
            $kept = [];
            foreach (Language::getLanguages(false) as $language) {
                $idLang = (int) $language['id_lang'];
                $design = SomcpChatbot::design($row['value'], $idLang, (int) Configuration::get('PS_LANG_DEFAULT'));
                $say = static function (string $source) use ($translator, $language): string {
                    return $translator->trans($source, [], 'Modules.Somcp.Admin', (string) $language['locale']);
                };
                $fields = [];
                if ($design['welcome_text'] !== '' && $design['welcome_text'] !== $say(SomcpChatbot::OWN_TEXTS['welcome_text'])) {
                    $fields['text'] = '';
                }
                if ($design['questions'] !== [] && $design['questions'] !== array_map($say, SomcpChatbot::OWN_QUESTIONS)) {
                    $fields['questions'] = [];
                }
                foreach ($fields !== [] ? array_keys(SomcpChatbot::PAGES) : [] as $kind) {
                    $kept[$kind][$idLang] = $fields;
                }
            }
            // At the level the words were kept: the shop, its group or all.
            $json = (string) json_encode($kept, JSON_FORCE_OBJECT);
            if ((int) $row['id_shop_group'] === 0 && (int) $row['id_shop'] === 0) {
                Configuration::updateGlobalValue(SomcpChatbot::PAGE_TEXTS, $json);
            } else {
                Configuration::updateValue(SomcpChatbot::PAGE_TEXTS, $json, false, (int) $row['id_shop_group'] ?: null, (int) $row['id_shop'] ?: null);
            }
        }
    }

    /**
     * What the fields of the texts of the chat hold, language by language:
     * what the merchant wrote or, where he wrote nothing yet, the module's
     * own words in that language, so the chat is ready in every language of
     * the shop before he types a word, and he changes what he reads.
     *
     * The birthday message has no words of the module: none is shown until
     * he writes one.
     *
     * @param array<string, mixed> $design SomcpChatbot::settings()['design']
     * @param int $idShop
     *
     * @return array{texts: array<string, array<int, string>>, questions: array<int, string>, labels: array<string, array<int, string>>}
     */
    private function chatbotWords(array $design, int $idShop): array
    {
        $translator = self::legacyContext()->getTranslator();
        // The same sources as chatbotConfig() and the address of the chat
        // say to a visitor, each read in the catalogue of the language.
        $own = SomcpChatbot::OWN_TEXTS;
        $questions = SomcpChatbot::OWN_QUESTIONS;
        $form = ['texts' => array_fill_keys(array_keys($design['texts']), []), 'questions' => [], 'labels' => []];
        foreach (Language::getLanguages(false, $idShop) as $language) {
            $idLang = (int) $language['id_lang'];
            $locale = (string) $language['locale'];
            $say = static function (string $source, array $with = []) use ($translator, $locale): string {
                return $translator->trans($source, $with, 'Modules.Somcp.Admin', $locale);
            };
            foreach (array_keys($design['texts']) as $field) {
                $form['texts'][$field][$idLang] = $design['texts'][$field][$idLang]
                    ?? (isset($own[$field]) ? $say($own[$field], ['%firstname%' => SomcpChatbot::FIRSTNAME]) : '');
            }
            $form['questions'][$idLang] = implode("\n", $design['questions_in'][$idLang] ?? array_map($say, $questions));
            foreach ($design['looks'] as $model => $look) {
                $form['labels'][$model][$idLang] = $look['labels'][$idLang] ?? $say($own['label']);
            }
        }

        return $form;
    }

    /**
     * What the script of the chat is given to draw it: who answers, how the
     * chat looks, its words. One place, for the page of the shop and for the
     * preview of the page Chatbot, so the preview shows the chat as it is.
     *
     * @param array<string, mixed> $settings SomcpChatbot::settings()
     * @param string $kind the kind of page it is drawn on, a key of SomcpChatbot::PAGES or empty
     * @param array<string, string> $names what its texts may name there, SomcpChatbot::MARKERS
     *
     * @return array<string, mixed>
     */
    private function chatbotConfig(array $settings, string $kind = '', array $names = []): array
    {
        $design = $settings['design'];
        $names += ['shop' => (string) Configuration::get('PS_SHOP_NAME')];
        foreach (['label', 'subtitle', 'notice'] as $field) {
            $design[$field] = SomcpChatbot::fill($design[$field], $names);
        }

        return [
            // Who answers and how the chat looks, known before the first
            // call so the button and the welcome draw with the page.
            'name' => $settings['name'],
            'design' => [
                'model' => $design['model'],
                'colour' => $design['colour'],
                'side' => $design['side'],
                'label' => $design['label'] !== '' ? $design['label'] : $this->l10n('Need help?'),
                'lift' => $design['lift'],
                'inset' => $design['inset'],
                'icon' => $design['icon'],
                // The face of the chat while he gave none: the one he picked
                // among the module's own.
                'face' => $this->viewUrl(SomcpChatbot::faceFile($design['face'])),
            ],
            // What the merchant typed, else the module's own words in the
            // language of the page.
            'welcome' => $this->chatbotWelcome($settings, $kind, $names),
            // The pages the chatbot sends a customer to: an answer that gives
            // the link of one gets a button under it, in these words.
            'actions' => array_map(null, array_values(SomcpChatbot::actionLinks((int) $this->context->language->id)), [
                $this->l10n('Sign in'),
                $this->l10n('Create my account'),
                $this->l10n('Follow my order'),
                $this->l10n('See my cart'),
                $this->l10n('Order'),
            ]),
            // Where a product card puts a product in the cart, and where its
            // Order button goes once it is in: straight to the checkout.
            'cart' => $this->context->link->getPageLink('cart'),
            'checkout' => $this->context->link->getPageLink('order'),
            'endpoint' => $this->context->link->getModuleLink($this->name, 'chatbot'),
            // The robot check widget, loaded by the script when a new
            // conversation needs it: its own address, as combining the
            // theme's scripts renames the bubble's.
            'widget' => $this->viewUrl('js/altcha/altcha.i18n.min.js'),
            // Where the bubble sends a customer once the chat stops answering
            // for the month.
            'contact' => $this->context->link->getPageLink('contact'),
            'text' => [
                'open' => $this->l10n('Open the chat'),
                'close' => $this->l10n('Close'),
                // What the merchant wrote in this language, else the module's own.
                'subtitle' => $design['subtitle'] !== '' ? $design['subtitle'] : $this->l10n('Automatic assistant'),
                'privacy' => $this->l10n('Privacy policy'),
                'placeholder' => $this->l10n('Write your message...'),
                'send' => $this->l10n('Send'),
                // The microphone, where the browser can write what is said.
                'dictate' => $this->l10n('Dictate your message'),
                'dictate_stop' => $this->l10n('Stop dictating'),
                'typing' => $this->l10n('%name% is writing...', ['%name%' => $settings['name']]),
                'notice' => $design['notice'] !== '' ? $design['notice'] : $this->l10n('Answers are written by an automatic assistant.'),
                'error' => $this->l10n('Sorry, a problem occurred, please excuse the inconvenience.'),
                'limit' => $this->l10n('The chat cannot answer more today. You can write to us through the contact page.'),
                'contact' => $this->l10n('Contact page'),
                'team' => $this->l10n('Answer of the team'),
                // Under a message the team received while it has the conversation.
                'relay' => $this->l10n('Our team has your message and answers you here.'),
                // The requests of who writes, customer or visitor.
                'requests' => $this->l10n('My requests'),
                'new_request' => $this->l10n('New request'),
                'back' => $this->l10n('Back to the chat'),
                'no_request' => $this->l10n('You have no request yet.'),
                'request_sent' => $this->l10n('With our team'),
                'request_answered' => $this->l10n('Our team answered'),
                // Under a message that did not go through, or got no answer.
                'unsent' => $this->l10n('Not sent.'),
                'unanswered' => $this->l10n('No answer.'),
                'retry' => $this->l10n('Retry'),
                // On a product card.
                'add' => $this->l10n('Add to cart'),
                'added' => $this->l10n('Added'),
                'order' => $this->l10n('Order'),
                'view' => $this->l10n('View product'),
                'ask' => $this->l10n('Ask about it'),
                'alert' => $this->l10n('Tell me when it is back'),
                // While a version is to be chosen, and on one that is out of stock.
                'choose' => $this->l10n('Choose yours to order it.'),
                'out' => $this->l10n('Out of stock'),
                // Under a form of a module once it went, when the module says nothing.
                'sent' => $this->l10n('Sent.'),
                // Under a field the customer fills in on a card.
                'refused' => [
                    'required' => $this->l10n('Please fill in this field.'),
                    'long' => $this->l10n('This text is too long.'),
                    'invalid' => $this->l10n('This text holds a sign the shop does not accept.'),
                    'wrong' => $this->l10n('This value is not valid.'),
                    'picture' => $this->l10n('This picture is not accepted: try another one, or a smaller one.'),
                ],
                // On a store card.
                'stores' => $this->l10n('See our stores'),
                'call' => $this->l10n('Call the store'),
                'hours_today' => $this->l10n('Today: %hours%'),
                'closed' => $this->l10n('Closed today'),
            ],
        ];
    }

    /**
     * The buttons of a product card as the page Chatbot lists them: those
     * chosen first, in their order, then the others.
     *
     * @param array<int, string> $chosen
     *
     * @return array<int, array{code: string, label: string, on: bool}>
     */
    private function chatbotCardButtons(array $chosen): array
    {
        $labels = [
            'order' => $this->trans('Order', [], 'Modules.Somcp.Admin'),
            'add' => $this->trans('Add to cart', [], 'Modules.Somcp.Admin'),
            'view' => $this->trans('View product', [], 'Modules.Somcp.Admin'),
            'ask' => $this->trans('Ask about it', [], 'Modules.Somcp.Admin'),
            'alert' => $this->trans('Tell me when it is back', [], 'Modules.Somcp.Admin'),
        ];

        return array_map(static function (string $code) use ($labels, $chosen): array {
            return ['code' => $code, 'label' => $labels[$code] ?? $code, 'on' => in_array($code, $chosen, true)];
        }, array_values(array_unique(array_merge($chosen, array_keys(SomcpChatbot::CARD_BUTTON_CODES)))));
    }

    /**
     * What _style.tpl links: the charte shared by the Novalo modules and the
     * script that places its tips. Every page that includes that template
     * assigns these, the page having no addCSS() on PrestaShop 9.
     *
     * @return array<string, string>
     */
    public function styleAssets(): array
    {
        return [
            'somcp_charte_css' => $this->viewUrl('css/charte.css'),
            'somcp_tip_js' => $this->viewUrl('js/admin-tip.js'),
        ];
    }

    /**
     * The address of a file of views/, with what tells one copy from the next.
     *
     * The file's own date rides along with the module version: builds of one
     * version share its number, and a CDN in front of the shop kept serving
     * the script of the previous build under the same address.
     *
     * @param string $file path inside views/, e.g. css/charte.css
     */
    private function viewUrl(string $file): string
    {
        $path = _PS_MODULE_DIR_ . $this->name . '/views/' . $file;

        return $this->_path . 'views/' . $file . '?v=' . urlencode($this->version) . '-' . (is_file($path) ? (int) filemtime($path) : 0);
    }

    /**
     * The button that opens the built-in assistant, in the back office header.
     *
     * displayBackOfficeTop is printed inside the header bar on legacy pages and
     * on Symfony pages alike, on PrestaShop 8 and 9, so the button is written
     * by the server where the header is built rather than slipped in by a
     * script looking for its place. The hook prints it at the end of the bar;
     * the chat script then sets it right after "View my shop", where the
     * merchant looks for it, and leaves it where it is if that link is absent.
     *
     * @return string
     */
    public function hookDisplayBackOfficeTop(): string
    {
        self::bootClasses();

        $top = '';
        $talk = $this->threadTalk();
        if ($talk !== null) {
            $this->context->smarty->assign('somcp_talk', $talk);
            $top = $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'somcp/views/templates/hook/chatbot_thread.tpl');
        }

        return $this->assistantShown()
            ? $top . $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'somcp/views/templates/hook/assistant_button.tpl')
            : $top;
    }

    /**
     * The Configure button of the module manager.
     *
     * The settings are split into pages, opened from the cards of the MCP
     * server item under Shop Parameters; this only sends the merchant to
     * those cards. A shop whose pages are
     * missing or misplaced - installed from an earlier copy - gets them put
     * right here, and
     * falls back to drawing the cards in place if they still cannot be
     * created, rather than leaving the merchant on an error.
     *
     * @return string
     */
    public function getContent(): string
    {
        self::bootClasses();

        // Puts back any page that is missing or out of place; every step
        // leaves alone what is already right, so this costs a few reads.
        $this->installTabs();
        if (Tab::getIdFromClassName(self::SETTINGS_ITEM)) {
            SomcpHttp::redirect($this->context->link->getAdminLink(self::SETTINGS_ITEM));
        }

        return $this->renderSettings((string) Tools::getValue('somcp_pane', self::HOME_PANE));
    }

    /**
     * The settings pages: pane of the template => controller and the tab label
     * shown in the menu, in the order of the tabs.
     *
     * A method rather than a constant for the reason given on hiddenTabs().
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function settingsPages(): array
    {
        return [
            'config' => ['AdminSomcpConfig', 'Configuration'],
            'tools' => ['AdminSomcpTools', 'Tools and prompts'],
            'assistants' => ['AdminSomcpConnected', 'Connected assistants'],
            'providers' => ['AdminSomcpProviders', 'AI providers'],
            'assistant' => ['AdminSomcpBuiltin', 'Built-in assistant'],
            'chatbot' => ['AdminSomcpChatbot', 'Chatbot'],
            'log' => ['AdminSomcpLog', 'Security log'],
            'help' => ['AdminSomcpHelp', 'Help and updates'],
        ];
    }

    /**
     * The cards the settings open on: one per page, with a line on what is
     * set there. An icon is a class of the back office font, or a drawing of
     * _icon.tpl.
     *
     * @return array<int, array{id: string, name: string, description: string, icon: string, url: string}>
     */
    private function settingsCards(): array
    {
        $lines = [
            'config' => ['icon-cogs', $this->l10n('Turn the server on, copy its address and check your setup.')],
            'tools' => ['icon-wrench', $this->l10n('The tools and prompts an assistant may use on this shop.')],
            'assistants' => ['icon-plug', $this->l10n('The assistants connected to this shop, who may connect one and how they sign in.')],
            'providers' => ['chip', $this->l10n('The AI companies whose key you use, or the AI of your own computer.')],
            'assistant' => ['spark', $this->l10n('The assistant inside your back office and the models it uses.')],
            'chatbot' => ['robot', $this->l10n('The chat bubble that answers your customers on the shop, and where its messages go.')],
            'log' => ['icon-list-alt', $this->l10n('What the assistants did on this shop, and when.')],
            'help' => ['icon-life-ring', $this->l10n('The guide, the updates of the module and how to reach us.')],
        ];
        $cards = [];
        foreach (self::settingsPages() as $pane => [, $label]) {
            $cards[] = [
                'id' => $pane,
                'name' => $this->l10n($label),
                'description' => $lines[$pane][1],
                'icon' => $lines[$pane][0],
                'url' => $this->paneUrl($pane),
            ];
        }

        return $cards;
    }

    /**
     * One settings page.
     *
     * Every pane is drawn on every page and only the asked one is shown: the
     * settings form spans two panes, and a pane left out would post its fields
     * empty. Every action posts back to the page it came from and is
     * redirected there, so a reload never repeats it.
     *
     * @param string $pane a key of settingsPages()
     *
     * @return string
     */
    public function renderSettings(string $pane): string
    {
        self::bootClasses();
        SomcpBackOffice::rememberAdminDir();
        if (!SomcpUpgrade::finish($this)) {
            return $this->displayError($this->trans(
                'The update of the module could not be finished. Open Modules > Module Manager > Updates and click Update. If the message comes back, the reason is in Advanced Parameters > Logs.',
                [],
                'Modules.Somcp.Admin'
            ));
        }

        $pane = self::RETIRED_PAGES[$pane][1] ?? $pane;
        $this->settingsPane = isset(self::settingsPages()[$pane]) ? $pane : self::HOME_PANE;

        // A second chance for the deposits to be cleared. The purge otherwise
        // runs only when a new file request is opened, so a shop where nobody
        // asks again would keep the last expired one on disk for ever.
        SomcpUpload::purge();

        // Before the forms are read, not merely before the page is drawn: an
        // employee who rebuilt the form by hand would otherwise still be able
        // to change the settings, disconnect somebody else's assistant or empty
        // the log. Connecting an assistant is a separate decision and stays
        // open to the profiles the administrator allowed.
        if (!$this->context->employee->isSuperAdmin()) {
            return $this->renderRestrictedNotice();
        }

        $diagnostic = [];

        if (Tools::isSubmit('submitSomcpSettings')) {
            $this->saveSettings();
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpWithdraw')) {
            SomcpOAuthServer::withdrawConsent((int) Tools::getValue('id_consent'));
            $this->flash($this->trans('The assistant has been disconnected.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpClearLog')) {
            SomcpLogger::clear();
            // The calls and what they changed are lines of the same list:
            // left behind, the log read as emptied while a month of values
            // stayed in the database.
            foreach (array_map('intval', Shop::getContextListShopID()) ?: [Somcp::currentShopId()] as $idShop) {
                SomcpHistory::clear($idShop);
            }
            $this->flash($this->trans('The log and the history of changes have been emptied.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        // Undo and Repeat of the log are links: the address carries the
        // token of the page, as every action of a PrestaShop list does.
        if ((int) Tools::getValue('somcp_undo') > 0) {
            $this->undoFromLog((int) Tools::getValue('somcp_undo'));
        }
        if (Tools::isSubmit('submitSomcpAssistant')) {
            $this->saveAssistant();
        }
        if (Tools::isSubmit('submitSomcpProvider')) {
            $this->saveProvider();
        }
        // Link a local AI, or Retry once a code expired: the code is made at
        // once, there is nothing to choose before it.
        if (Tools::getValue('somcp_local_add') === '1') {
            $this->redirectToSelf(['somcp_relay' => SomcpRelay::createPairing()]);
        }
        // What the pairing screen checks every few seconds, so it moves on by
        // itself as the relay links, then reports its models.
        if ((int) Tools::getValue('somcp_relay_status') > 0) {
            $relay = SomcpRelay::edited((int) Tools::getValue('somcp_relay_status'));
            SomcpHttp::json(['stage' => $relay !== null ? SomcpRelay::stage($relay) : 'gone']);
        }
        // What a page with a list of models asks once it is drawn, for each
        // provider whose list is empty or a day old.
        if ((int) Tools::getValue('somcp_models') > 0) {
            $asked = array_filter(SomcpProvider::offered(), static function (array $provider): bool {
                return $provider['id_provider'] === (int) Tools::getValue('somcp_models');
            });
            // A provider may take seconds: the other pages of the employee
            // do not wait for his session meanwhile.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            SomcpHttp::json(['models' => $asked !== [] ? SomcpProvider::models(reset($asked)) : []]);
        }
        if (Tools::isSubmit('submitSomcpLocalProvider')) {
            $this->saveLocalProvider();
        }
        if (Tools::isSubmit('submitSomcpProviderTest')) {
            $tested = SomcpProvider::edited((int) Tools::getValue('id_row'));
            if ($tested !== null) {
                $this->sayTested($tested);
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpProviderDelete')) {
            $idRemoved = (int) Tools::getValue('id_row');
            if (SomcpProvider::delete($idRemoved)) {
                $this->flash($this->trans('The provider has been removed.', [], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('This provider is in use: %uses%. Choose another one there first, then remove it.', ['%uses%' => implode(', ', $this->usesOf($idRemoved))], 'Modules.Somcp.Admin'), true);
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpAssistantOwn')) {
            if (SomcpAssistant::copyHere()) {
                $this->flash($this->trans('The assistants inherited from above were copied to this level, where they can now be changed.', [], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('The assistants could not be copied to this level. Try again, or add them here by hand.', [], 'Modules.Somcp.Admin'), true);
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpAssistantInherit')) {
            SomcpAssistant::inheritHere();
            $this->flash($this->trans('This level uses the assistants inherited from above again.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpAssistantDelete')) {
            SomcpAssistant::delete((int) Tools::getValue('id_row'));
            $this->flash($this->trans('The assistant has been removed.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpAssistantDefault')) {
            SomcpAssistant::makeDefault((int) Tools::getValue('id_row'));
            $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpAssistantSettings')) {
            $own = [];
            foreach ([SomcpAssistant::PROFILE, SomcpAssistant::TOKEN_CAP, SomcpAssistant::INSTRUCTIONS, SomcpAssistant::SEARCH, SomcpAssistantMemory::ON] as $key) {
                $own[$key] = Tools::getValue('somcp_own_' . $key) === '1';
            }
            $errors = [];
            $idProfile = (int) Tools::getValue('SOMCP_ASSISTANT_PROFILE');
            if (!SomcpConfig::profileExists($idProfile)) {
                // The stored value is written back unchanged.
                $errors[] = $this->trans('This profile does not exist: the employees allowed were not changed.', [], 'Modules.Somcp.Admin');
                $idProfile = (int) Configuration::get(SomcpAssistant::PROFILE);
            }
            SomcpAssistant::saveSettings(
                (int) Tools::getValue('SOMCP_ASSISTANT_TOKENS'),
                (string) Tools::getValue('SOMCP_ASSISTANT_INSTRUCTIONS'),
                $idProfile,
                $own
            );
            $memory = SomcpAssistantMemory::save(
                Tools::getValue('SOMCP_EMB_ON') === '1',
                (string) Tools::getValue('SOMCP_EMB_PROVIDER'),
                (string) Tools::getValue('SOMCP_EMB_KEY'),
                $own[SomcpAssistantMemory::ON]
            );
            if ($memory === SomcpAssistantMemory::NEEDS_PROVIDER) {
                $errors[] = $this->trans('Choose an embeddings provider for the memory: without one it stays as it was.', [], 'Modules.Somcp.Admin');
            } elseif ($memory === SomcpAssistantMemory::NEEDS_KEY) {
                $errors[] = $this->trans('The embeddings provider has no key: type the Voyage key, or pick a provider of the chat. The memory stays as it was.', [], 'Modules.Somcp.Admin');
            }
            SomcpAssistant::saveSearch((string) Tools::getValue(SomcpAssistant::SEARCH), $own[SomcpAssistant::SEARCH]);
            if ($errors !== []) {
                $this->flash(implode(' ', $errors) . ' ' . $this->trans('The other settings were saved.', [], 'Modules.Somcp.Admin'), true);
            } else {
                $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpChatbotSettings')) {
            // What is typed under each box: only the settings of the boxes
            // ticked are given, the others follow the level above.
            $own = $this->ownBoxes(SomcpChatbot::BOXES);
            $typed = [
                SomcpChatbot::ON => ['on' => Tools::getValue(SomcpChatbot::ON) === '1'],
                SomcpChatbot::PROVIDER => [
                    'id_provider' => (int) Tools::getValue(SomcpChatbot::PROVIDER),
                    'model' => (string) Tools::getValue(SomcpChatbot::MODEL),
                ],
                SomcpChatbot::NAME => ['name' => (string) Tools::getValue(SomcpChatbot::NAME)],
                // The model and its look have their own forms, below.
                SomcpChatbot::DESIGN => ['design' => [
                    // One text per language, by id_lang.
                    'welcome_title' => Tools::getValue('SOMCP_CHATBOT_WELCOME_TITLE'),
                    'subtitle' => Tools::getValue('SOMCP_CHATBOT_SUBTITLE'),
                    'notice' => Tools::getValue('SOMCP_CHATBOT_NOTICE'),
                    'welcome_text' => Tools::getValue('SOMCP_CHATBOT_WELCOME_TEXT'),
                    'welcome_customer' => Tools::getValue('SOMCP_CHATBOT_WELCOME_CUSTOMER'),
                    'birthday_text' => Tools::getValue('SOMCP_CHATBOT_BIRTHDAY_TEXT'),
                    'questions' => Tools::getValue('SOMCP_CHATBOT_QUESTIONS'),
                    'face' => (string) Tools::getValue('SOMCP_CHATBOT_FACE'),
                    'remove_icon' => Tools::getValue('SOMCP_CHATBOT_ICON_REMOVE') === '1',
                ]],
                SomcpChatbot::SERVICES_ON => ['services' => array_keys(array_filter((array) Tools::getValue(SomcpChatbot::SERVICES_ON, []), static function ($on): bool {
                    return $on === '1';
                }))],
                // The boxes ticked, in the order of the list; none ticked is
                // sent as nothing, and is a choice too.
                SomcpChatbot::CARD_BUTTONS => ['card_buttons' => (array) Tools::getValue(SomcpChatbot::CARD_BUTTONS, [])],
                SomcpChatbot::CARD_CHOICE => ['card_choice' => Tools::getValue(SomcpChatbot::CARD_CHOICE) === '1'],
                SomcpChatbot::CONTACT => ['id_contact' => (int) Tools::getValue(SomcpChatbot::CONTACT)],
                SomcpChatbot::RELAY => ['relay_hours' => (int) Tools::getValue(SomcpChatbot::RELAY)],
                SomcpChatbot::KEEP => ['keep_months' => (int) Tools::getValue(SomcpChatbot::KEEP)],
                SomcpChatbot::PRIVACY_CMS => ['id_cms' => (int) Tools::getValue(SomcpChatbot::PRIVACY_CMS)],
                SomcpChatbot::TOKENS_CONVERSATION => ['tokens_conversation' => (string) Tools::getValue(SomcpChatbot::TOKENS_CONVERSATION)],
                SomcpChatbot::TOKENS_CUSTOMER => ['tokens_customer' => (string) Tools::getValue(SomcpChatbot::TOKENS_CUSTOMER)],
                SomcpChatbot::TOKENS_SHOP => ['tokens_shop' => (string) Tools::getValue(SomcpChatbot::TOKENS_SHOP)],
                SomcpChatbot::TOKENS_MONTH => ['tokens_month' => (string) Tools::getValue(SomcpChatbot::TOKENS_MONTH)],
            ];
            $refused = SomcpChatbot::saveSettings(array_merge([], ...array_values(array_intersect_key($typed, array_flip($own)))));
            $ownDesign = in_array(SomcpChatbot::DESIGN, $own, true);
            $errors = [];
            // The icon, when one was chosen: moved to a path of the module's
            // own making before anything reads it, then checked as a picture.
            $icon = $_FILES['SOMCP_CHATBOT_ICON'] ?? null;
            if ($ownDesign && is_array($icon) && (int) ($icon['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $moved = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
                $kept = 'not received';
                if ($moved !== false && (int) $icon['error'] === UPLOAD_ERR_OK && move_uploaded_file((string) $icon['tmp_name'], $moved)) {
                    $kept = SomcpChatbot::keepIcon($moved, (int) ($icon['size'] ?? 0));
                }
                if ($moved !== false) {
                    @unlink($moved);
                }
                if ($kept !== '') {
                    $errors[] = $this->trans('This icon cannot be used: a JPEG, PNG, GIF or WebP picture of 512 KB at most. The chatbot keeps the one it had.', [], 'Modules.Somcp.Admin');
                }
            }
            if (($ownDesign && !SomcpChatbot::savePageTexts($this->typedPageTexts())) || in_array('design', $refused, true)) {
                $errors[] = $this->trans('A value of the look of the chat could not be used and was put right.', [], 'Modules.Somcp.Admin');
            }
            if (in_array('id_provider', $refused, true)) {
                $errors[] = $this->trans('This provider does not exist: the chatbot keeps the one it had.', [], 'Modules.Somcp.Admin');
            }
            if (in_array('model', $refused, true)) {
                $errors[] = $this->trans('This provider does not list this model: the chatbot answers with one picked for it.', [], 'Modules.Somcp.Admin');
            }
            if (in_array('name', $refused, true)) {
                $errors[] = $this->trans('This name cannot be used: the chatbot keeps the one it had.', [], 'Modules.Somcp.Admin');
            }
            if (array_intersect(array_keys(SomcpChatbot::LIMITS), $refused) !== []) {
                $errors[] = $this->trans('A limit of tokens is a whole number, 0 for no limit: the chatbot keeps the one it had.', [], 'Modules.Somcp.Admin');
            }
            if ($errors !== []) {
                $this->flash(implode(' ', $errors) . ' ' . $this->trans('The other settings were saved.', [], 'Modules.Somcp.Admin'), true);
            } else {
                $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            }
            $this->redirectToSelf();
        }
        // Apply, on the card of a model: that model is the one of the shop,
        // with the look it kept.
        if (Tools::isSubmit('submitSomcpChatbotModel')) {
            $model = (string) Tools::getValue('SOMCP_CHATBOT_MODEL');
            if (SomcpChatbot::saveDesign(['model' => $model])) {
                $this->flash($this->trans('%model% is now the model of the chat on your shop.', ['%model%' => $this->chatbotModels()[$model]['name']], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('This model does not exist: the chat keeps the first one.', [], 'Modules.Somcp.Admin'), true);
            }
            $this->redirectToSelf();
        }
        // The window of a model: its colour, its side and its words, saved
        // for that model whether it is the one in use or not.
        if (Tools::isSubmit('submitSomcpChatbotLook')) {
            $look = ['look_of' => (string) Tools::getValue('SOMCP_CHATBOT_LOOK_OF'), 'colour' => (string) Tools::getValue('SOMCP_CHATBOT_COLOUR'), 'side' => (string) Tools::getValue('SOMCP_CHATBOT_SIDE')];
            if (Tools::getIsset('SOMCP_CHATBOT_LABEL')) {
                $look['label'] = Tools::getValue('SOMCP_CHATBOT_LABEL');
            }
            foreach (['lift' => 'SOMCP_CHATBOT_LIFT', 'inset' => 'SOMCP_CHATBOT_INSET'] as $offset => $field) {
                if (Tools::getIsset($field)) {
                    $look[$offset] = (string) Tools::getValue($field);
                }
            }
            if ($this->ownBoxes([SomcpChatbot::DESIGN => SomcpChatbot::BOXES[SomcpChatbot::DESIGN]]) === []) {
                $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            } elseif (SomcpChatbot::saveDesign($look)) {
                $this->flash($this->trans('The look of the model is saved.', [], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('A value of the look of the chat could not be used and was put right.', [], 'Modules.Somcp.Admin'), true);
            }
            $this->redirectToSelf();
        }
        // The window of a customer group: the chat or not, and its own limit.
        if (Tools::isSubmit('submitSomcpChatbotBlocks')) {
            $own = $this->ownBoxes(SomcpChatbot::BLOCK_BOXES);
            $blocks = [];
            foreach (array_intersect(SomcpChatbot::BLOCKS, $own) as $block => $key) {
                $blocks[$block] = Tools::getValue($key);
            }
            SomcpChatbot::saveBlocks($blocks);
            $rewrite = [];
            if (in_array(SomcpChatbot::REWRITE, $own, true)) {
                $rewrite['rewrite'] = Tools::getValue(SomcpChatbot::REWRITE) === '1';
            }
            if (in_array(SomcpChatbot::REWRITE_PROVIDER, $own, true)) {
                $rewrite['rewrite_provider'] = (int) Tools::getValue(SomcpChatbot::REWRITE_PROVIDER);
                $rewrite['rewrite_model'] = (string) Tools::getValue(SomcpChatbot::REWRITE_MODEL);
            }
            SomcpChatbot::saveRewrite($rewrite);
            $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpChatbotGroup')) {
            $idGroup = (int) Tools::getValue('SOMCP_CHATBOT_GROUP');
            if ($this->ownBoxes([SomcpChatbot::GROUP_BOX . $idGroup => []]) === []) {
                SomcpChatbot::followGroup($idGroup);
                $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            } elseif (SomcpChatbot::saveGroup($idGroup, Tools::getValue('SOMCP_CHATBOT_GROUP_ON') === '1', (string) Tools::getValue('SOMCP_CHATBOT_GROUP_TOKENS'), Tools::getValue('SOMCP_CHATBOT_GROUP_MANY') === '1')) {
                $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('A limit of tokens is a whole number, 0 for no limit: the chatbot keeps the one it had.', [], 'Modules.Somcp.Admin'), true);
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpTaskRhythm')) {
            if ($this->ownBoxes([SomcpAssistantTask::RHYTHM => [SomcpAssistantTask::RHYTHM]]) === []
                || SomcpAssistantTask::setRhythm(null, (int) Tools::getValue('SOMCP_TASK_RHYTHM'))) {
                $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('Choose how often the host calls among the values offered.', [], 'Modules.Somcp.Admin'), true);
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpTaskRegenerate')) {
            SomcpAssistantTask::regenerate(self::currentShopId());
            SomcpLogger::log('settings_changed', SomcpLogger::OUTCOME_SUCCESS, 'scheduled tasks: address regenerated', '', (int) $this->context->employee->id);
            $this->flash($this->trans('A new address was made: the old one no longer works. Give the new one to the host.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpDiscover')) {
            $search = SomcpModuleSearch::run();
            $found = array_unique(array_merge($search[SomcpModuleSearch::HOOK], $search[SomcpModuleSearch::ATTRIBUTES]));
            $said = $found === []
                ? $this->trans('No compatible module found.', [], 'Modules.Somcp.Admin')
                : $this->trans('Compatible modules found: %modules%.', ['%modules%' => implode(', ', array_map([self::class, 'moduleTitle'], $found))], 'Modules.Somcp.Admin');
            $this->flash(trim($said . ' ' . $this->leftOut($search[SomcpModuleSearch::LEFT_OUT])));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpUpdateSwitch')) {
            SomcpUpdate::setOn(Tools::getValue(SomcpUpdate::CHECK) === '1');
            $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin'));
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpUpdateCheck')) {
            $checked = SomcpUpdate::state($this->version, true);
            // The same button refreshes the contributors and the other
            // modules: all come from the publisher's server, and a merchant
            // pressing it expects the page up to date.
            SomcpContributors::all(true);
            SomcpOtherModules::all(true);
            if ($checked['failed']) {
                $this->flash($this->trans('novalo.fr could not be reached. Try again later.', [], 'Modules.Somcp.Admin'));
            } elseif ($checked['available']) {
                $this->flash($this->trans('Version %version% is available.', ['%version%' => $checked['latest']], 'Modules.Somcp.Admin'));
            } else {
                $this->flash($this->trans('You have the latest version.', [], 'Modules.Somcp.Admin'));
            }
            $this->redirectToSelf();
        }
        if (Tools::isSubmit('submitSomcpDiagnostic')) {
            // Redirected like every other action on this page, with the chosen
            // shop carried in the address. Running the checks straight from the
            // posted form left the browser asking to send it again on every
            // reload - and the checks only read, so replaying them costs
            // nothing and the result survives a refresh.
            // The shop picker only exists on a multistore installation that is
            // not already narrowed to one shop, so most of the time nothing is
            // posted here. Read on its own that gave zero, the redirect asked
            // for shop zero, and the page came back with no diagnostic at all -
            // the button appeared to do nothing but reload.
            $asked = (int) Tools::getValue('somcp_diag_shop');
            $this->redirectToSelf([
                'somcp_diag' => $asked > 0 ? $asked : Somcp::currentShopId(),
            ]);
        }

        // Old conversations go once someone opens the page, even on a shop
        // where nobody talks to the chatbot any more.
        if ($this->settingsPane === 'chatbot') {
            SomcpChatbot::purgeIfDue();
        }

        $diagnosticShop = (int) Tools::getValue('somcp_diag');
        if ($diagnosticShop > 0) {
            $diagnostic = SomcpDiagnostic::run($this, $diagnosticShop);
        } else {
            $diagnosticShop = (int) $this->context->shop->id;
        }

        $this->readFlash();

        $update = SomcpUpdate::state($this->version);

        $editing = $this->assistantBeingEdited();
        $assistantState = SomcpAssistant::editedState();
        $assistantSettings = SomcpAssistant::editedSettings();
        $contextShops = array_map('intval', Shop::getContextListShopID());

        // Read once: the lists go to the tables and their counts to the panel
        // headings, and each read walks every tool class.
        $tools = $this->toolList();
        $prompts = $this->promptList();

        $this->context->smarty->assign($this->styleAssets());
        $this->context->smarty->assign([
            'somcp_form_action' => $this->selfUrl(),
            'somcp_pane' => $this->settingsPane,
            // Under the name of every page, as PrestaShop's own module pages
            // carry their own words.
            'somcp_description' => $this->description,
            'somcp_cards' => $this->settingsCards(),
            'somcp_home_url' => $this->paneUrl(self::HOME_PANE),
            'somcp_home_name' => $this->l10n('Menu'),
            'somcp_pane_name' => isset(self::settingsPages()[$this->settingsPane])
                ? $this->l10n(self::settingsPages()[$this->settingsPane][1])
                : '',
            'somcp_sponsor_url' => SomcpNovalo::link('sponsor'),
            'somcp_name' => $this->displayName,
            'somcp_version' => $this->version,
            'somcp_links' => [
                'repository' => SomcpNovalo::link('somcp-repository'),
                'contributors' => SomcpNovalo::link('somcp-contributors'),
                'contributing' => SomcpNovalo::link('somcp-contributing'),
                'issues' => SomcpNovalo::link('somcp-issues'),
                // The documentation of the installed version, as the
                // built-in assistant points to it.
                'documentation' => SomcpNovalo::link('somcp-readme', $this->version),
            ],
            'somcp_ps_version' => _PS_VERSION_,
            'somcp_php_version' => PHP_VERSION,
            'somcp_update' => $update,
            'somcp_contributors' => $this->contributorsShown(),
            // Read only for the cards page, the one place they show.
            'somcp_other_modules' => $this->settingsPane === self::HOME_PANE ? SomcpOtherModules::all() : [],
            // The level the page edits - all shops, a group or a shop - and the
            // spending of every shop of it.
            'somcp_assistants' => array_map(static function (array $assistant): array {
                return $assistant + ['token_cap_label' => self::formatTokens((int) $assistant['token_cap'])];
            }, $assistantState['assistants']),
            'somcp_assistants_own' => $assistantState['own'],
            'somcp_assistants_source' => $assistantState['source'],
            'somcp_assistant_costs' => SomcpAssistant::monthCosts($contextShops),
            // Formatted here: Smarty has no number formatting of its own, and a
            // PHP function used as a modifier is deprecated in recent versions.
            'somcp_assistant_tokens' => array_map([self::class, 'formatTokens'], SomcpAssistant::monthTokens($contextShops)),
            'somcp_assistant_used' => self::formatTokens(array_sum(SomcpAssistant::monthTokens($contextShops))),
            'somcp_assistant_spent' => array_sum(SomcpAssistant::monthCosts($contextShops)),
            'somcp_assistant_cached' => SomcpAssistant::monthCachedTokens($contextShops) > 0 ? self::formatTokens(SomcpAssistant::monthCachedTokens($contextShops)) : '',
            'somcp_assistant_token_cap' => $assistantSettings['token_cap'],
            // Only on the page that shows it: reading the address mints the
            // shop's key the first time.
            'somcp_tasks' => $this->settingsPane === 'assistant' ? $this->scheduledTasksBlock() : [],
            // Only on the page that shows it, as the scheduled tasks.
            'somcp_chatbot' => $this->settingsPane === 'chatbot' ? $this->chatbotBlock() : [],
            'somcp_assistant_instructions' => $assistantSettings['instructions'],
            'somcp_assistant_profile' => $assistantSettings['profile'],
            // Each page that lets the merchant choose a provider draws the
            // same two lists (_provider_model.tpl).
            'somcp_providers' => $this->providersShown(),
            'somcp_provider_kinds' => SomcpProvider::known(),
            'somcp_provider_edit' => $this->providerBeingEdited(),
            'somcp_provider_name_max' => SomcpProvider::NAME_MAX,
            'somcp_providers_url' => $this->paneUrl('providers'),
            'somcp_assistant_image_providers' => implode(' ', SomcpAssistant::IMAGE_PROVIDERS),
            'somcp_assistant_edit' => $editing,
            'somcp_local' => $this->localScreen(),
            'somcp_search_useful' => SomcpAssistant::searchUseful(),
            'somcp_search_lenders' => SomcpAssistant::searchLenders(),
            'somcp_search_provider' => $assistantSettings['search'],
            'somcp_memory_on' => (string) Configuration::get(SomcpAssistantMemory::ON) === '1',
            // A memory saved as on can stop working later - its provider's
            // assistant deleted, its key gone: the page says so rather than
            // show a switch on over a feature that does nothing.
            'somcp_memory_works' => SomcpAssistantMemory::enabled((int) self::currentShopId()),
            'somcp_memory_selectable' => SomcpAssistantMemory::selectable((int) self::currentShopId()),
            'somcp_memory_provider' => (string) Configuration::get(SomcpAssistantMemory::PROVIDER),
            'somcp_memory_has_own_key' => (string) Configuration::get(SomcpAssistantMemory::KEY) !== '',
            'somcp_assistant_ready' => SomcpAssistantChat::available(),
            // Formatted here, in the employee's language, rather than in the
            // template: Smarty's date modifier knows nothing of the back
            // office date formats.
            'somcp_update_checked' => $update['checked'] > 0
                ? date((string) $this->context->language->date_format_full, $update['checked'])
                : '',
            'somcp_compatible' => $this->compatibleModules(),
            'somcp_settings' => $this->currentSettings(),
            'somcp_redirect_suggestions' => SomcpOAuthClient::KNOWN_HOSTS,
            'somcp_profiles' => Profile::getProfiles((int) $this->context->language->id),
            'somcp_ps_mcp_accounts' => SomcpPsMcpServer::accounts(),
            'somcp_diagnostic' => $diagnostic,
            // One shop is diagnosed at a time: the checks are real HTTP calls,
            // and a merchant reads the result of a shop they chose.
            'somcp_diag_shops' => SomcpConfig::contextEndpoints(),
            'somcp_diag_shop' => $diagnosticShop,
            'somcp_diag_pick' => Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP,
            'somcp_endpoints' => SomcpConfig::contextEndpoints(),
            'somcp_issuer' => SomcpConfig::issuer(),
            'somcp_multistore' => Shop::isFeatureActive(),
            'somcp_tools' => $this->scopeGroups($tools),
            'somcp_tool_modules' => $this->moduleCards($tools, SomcpConfig::TOOL_MODULES_OFF),
            'somcp_prompt_modules' => $this->moduleCards($prompts, SomcpConfig::PROMPT_MODULES_OFF),
            // The shop's tools: the three of compact mode only reach them.
            'somcp_tools_count' => count(array_filter($tools, static function (array $row): bool {
                return $row['fixed'] !== 'compact';
            })),
            'somcp_prompts' => $this->scopeGroups($prompts),
            'somcp_prompts_count' => count($prompts),
            'somcp_inheritable' => SomcpConfig::inheritableContext(),
            'somcp_inherit' => $this->inheritanceMap(),
            'somcp_consents' => SomcpOAuthServer::consents(),
            'somcp_logs' => $this->logLines(),
            'somcp_call' => $this->callPreview((int) Tools::getValue('somcp_call')),
            'somcp_log_url' => $this->paneUrl('log'),
            'somcp_confirmations' => $this->confirmations,
            'somcp_errors' => $this->pageErrors,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'somcp/views/templates/admin/somcp/configure.tpl'
        );
    }

    /**
     * Saves the assistant form of the Built-in assistant tab.
     */
    private function saveAssistant(): void
    {
        // A level that inherits its assistants shows them read-only: one saved
        // here would silently replace all of them for this level.
        if (!SomcpAssistant::editedState()['own']) {
            $this->redirectToSelf();
        }
        $idAssistant = SomcpAssistant::save((int) Tools::getValue('id_assistant'), [
            'id_provider' => (int) Tools::getValue('somcp_assistant_provider'),
            'level' => (string) Tools::getValue('somcp_assistant_level'),
            'model' => (string) Tools::getValue('somcp_assistant_model'),
            'role' => (string) Tools::getValue('somcp_assistant_role'),
            'active' => Tools::getValue('somcp_assistant_active') === '1',
            'token_cap' => (int) Tools::getValue('somcp_assistant_token_cap'),
        ]);
        $saved = SomcpAssistant::edited($idAssistant);
        if ($saved === null) {
            $this->flash($this->trans('Choose one of your AI providers for this assistant.', [], 'Modules.Somcp.Admin'), true);
            $this->redirectToSelf();
        }
        $model = SomcpAssistant::model($saved);
        if ($saved['refused']) {
            $this->flash($this->trans('Assistant saved, but it cannot answer: the key of %provider% was refused. Type another one on the page AI providers.', ['%provider%' => $saved['label']], 'Modules.Somcp.Admin'), true);
        } elseif ($model !== '') {
            $this->flash($this->trans('Assistant saved. Model in use: %model%.', ['%model%' => $model], 'Modules.Somcp.Admin'));
        } else {
            $this->flash($this->trans('Assistant saved, but %provider% listed no model for it yet. Test this provider on the page AI providers.', ['%provider%' => $saved['label']], 'Modules.Somcp.Admin'), true);
        }
        $this->redirectToSelf();
    }

    /**
     * Saves the form of an AI provider, and tests it right away: a key pasted
     * with a stray space or for the wrong company is better found here than
     * on the first message.
     */
    private function saveProvider(): void
    {
        $idProvider = (int) Tools::getValue('id_provider');
        $saved = SomcpProvider::edited(SomcpProvider::save(
            $idProvider,
            (string) Tools::getValue('somcp_provider_kind'),
            (string) Tools::getValue('somcp_provider_key'),
            (string) Tools::getValue('somcp_provider_name')
        ));
        if ($saved === null) {
            $this->flash($this->trans('The provider was not saved: choose it and type its key.', [], 'Modules.Somcp.Admin'), true);
            $this->redirectToSelf($idProvider > 0 ? ['somcp_provider_edit' => $idProvider] : ['somcp_provider_add' => '1']);
        }
        $this->sayTested($saved);
        $this->redirectToSelf();
    }

    /**
     * Saves the AI of a computer, once its relay is linked and tested.
     */
    private function saveLocalProvider(): void
    {
        $idRelay = (int) Tools::getValue('id_relay');
        $saved = SomcpProvider::edited(SomcpProvider::saveLocal($idRelay, (string) Tools::getValue('somcp_provider_name')));
        if ($saved === null) {
            // Back to the same screen, which shows where the relay stands.
            $this->flash($this->trans('The relay offers no model able to call tools, or it was unlinked. Start it and test your AI again.', [], 'Modules.Somcp.Admin'), true);
            $this->redirectToSelf(['somcp_relay' => $idRelay]);
        }
        $this->sayTested($saved);
        $this->redirectToSelf();
    }

    /**
     * Tests a provider and says what came back, whether its key was just
     * typed or the merchant asked for the test.
     *
     * @param array<string, mixed> $provider
     */
    private function sayTested(array $provider): void
    {
        $state = SomcpProvider::test($provider);
        $words = ['%provider%' => $provider['label']];
        if ($state === SomcpProvider::STATE_VALID) {
            $now = SomcpProvider::edited($provider['id_provider']) ?? $provider;
            $this->flash($this->trans('%provider% answers. Models you can use: %count%.', $words + ['%count%' => count($now['models'])], 'Modules.Somcp.Admin'));
        } elseif ($state === SomcpProvider::STATE_REFUSED) {
            $this->flash($this->trans('%provider% refused the key. Check it and type it again.', $words, 'Modules.Somcp.Admin'), true);
        } elseif ($provider['local']) {
            $this->flash($this->trans('%provider% is offline. Start O\'So AI Relay on the computer where your AI runs, then test again.', $words, 'Modules.Somcp.Admin'), true);
        } else {
            $this->flash($this->trans('%provider% did not answer. The key is saved: test it again in a moment.', $words, 'Modules.Somcp.Admin'), true);
        }
    }

    /**
     * What uses a provider, in the words of the pages.
     *
     * @param int $idProvider
     *
     * @return array<int, string>
     */
    private function usesOf(int $idProvider): array
    {
        $words = [
            'assistant' => $this->l10n('Built-in assistant'),
            'chatbot' => $this->l10n('Chatbot'),
            'rewrite' => $this->trans('Words to avoid', [], 'Modules.Somcp.Admin'),
            'memory' => $this->trans('Memory', [], 'Modules.Somcp.Admin'),
        ];

        return array_values(array_intersect_key($words, array_flip(SomcpProvider::usedBy($idProvider))));
    }

    /**
     * The providers of the level being edited, for the page of the providers
     * and for the lists of the others.
     *
     * @return array<int, array<string, mixed>>
     */
    private function providersShown(): array
    {
        return array_map(function (array $provider): array {
            return $provider + [
                // Where the script asks for the models of one whose list is
                // empty or a day old.
                'ask_url' => SomcpProvider::toAsk($provider) ? $this->selfUrl(['somcp_models' => $provider['id_provider']]) : '',
                'automatic' => SomcpProvider::automatic($provider),
                'uses' => $this->settingsPane === 'providers' ? $this->usesOf($provider['id_provider']) : [],
            ];
        }, SomcpProvider::offered());
    }

    /**
     * The provider open in the form: one of this level, a blank one when the
     * merchant clicked Add, null when the form is closed.
     *
     * @return array<string, mixed>|null
     */
    private function providerBeingEdited(): ?array
    {
        if (Tools::getValue('somcp_provider_add') === '1') {
            return ['id_provider' => 0, 'provider' => 'anthropic', 'kind' => '', 'name' => '', 'has_key' => false, 'local' => false];
        }

        return SomcpProvider::edited((int) Tools::getValue('somcp_provider_edit'));
    }

    /**
     * What the screen that links the AI of a computer shows, or null when it
     * is closed.
     *
     * Its steps follow the relay: download it, then a code to type in it,
     * then the test of the models it finds.
     *
     * @return array<string, mixed>|null
     */
    private function localScreen(): ?array
    {
        $relay = SomcpRelay::edited((int) Tools::getValue('somcp_relay'));
        if ($relay === null) {
            return null;
        }
        $shop = rtrim((string) $this->context->shop->getBaseURL(true), '/');

        return [
            // code, expired, wait or ready: what the progress shows, and
            // what the page compares with each check to know it moved on.
            'stage' => SomcpRelay::stage($relay),
            'relay' => $relay,
            'online' => $relay['paired'] && SomcpRelay::online($relay),
            'model_count' => count(SomcpRelay::toolModels($relay)),
            'command' => $relay['code'] !== '' ? 'oso pair ' . $shop . ' ' . $relay['code'] : '',
            'status_url' => $this->selfUrl(['somcp_relay_status' => (int) $relay['id_relay']]),
            'download' => SomcpNovalo::link('relay-download'),
        ];
    }

    /**
     * What the page Chatbot shows: its settings and the lists its fields
     * pick from, all for the shop being edited.
     *
     * @return array<string, mixed>
     */
    private function chatbotBlock(): array
    {
        $idShop = (int) self::currentShopId();
        $settings = SomcpChatbot::settings($idShop);

        return [
            'settings' => $settings,
            'silent' => $settings['on'] ? SomcpChatbot::silentBecause($idShop, $settings['id_provider']) : '',
            'card_buttons' => $this->chatbotCardButtons($settings['card_buttons']),
            'contacts' => SomcpChatbot::contacts($idShop),
            'relay_hours' => SomcpChatbot::RELAY_HOURS,
            'keep_choices' => SomcpChatbot::KEEP_CHOICES,
            'offset_max' => SomcpChatbot::OFFSET_MAX,
            // The texts of the chat are written once per language: the
            // languages of the shop, the default one shown first, as in
            // PrestaShop's own forms.
            'languages' => array_map(static function (array $language): array {
                return ['id_lang' => (int) $language['id_lang'], 'iso_code' => (string) $language['iso_code'], 'name' => (string) $language['name']];
            }, Language::getLanguages(false, $idShop)),
            'language_default' => (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop),
            'form' => $this->chatbotWords($settings['design'], $idShop),
            'kinds' => $this->chatbotKinds($settings['pages'], $idShop),
            'markers' => $this->chatbotMarkers(),
            'cms' => SomcpChatbot::cmsPages($idShop),
            'name_max' => SomcpChatbot::NAME_MAX,
            'models' => $this->chatbotModels(),
            // What the preview of a model draws the chat from: the very
            // config of the shop, marked as a preview, with an example of
            // answer and the addresses of the files of the chat.
            'preview' => $this->chatbotConfig($settings) + [
                'preview' => true,
                'label_default' => $this->l10n('Need help?'),
                // An example for each word a text may name.
                'names' => array_map(static function (array $marker): string {
                    return $marker['example'];
                }, $this->chatbotMarkers()),
                'demo' => [
                    'answer' => $this->trans('This is an example of answer, to show how your chat looks. On your shop, the chatbot answers from your pages and your catalogue.', [], 'Modules.Somcp.Admin'),
                    // A card under it where the chatbot shows products, its
                    // buttons those ticked on the page at that moment.
                    'products' => $settings['services']['products'] ? [[
                        'name' => $this->trans('Example product', [], 'Modules.Somcp.Admin'),
                        'price' => $this->context->currency instanceof Currency
                            ? (string) Tools::getContextLocale($this->context)->formatPrice(19.9, $this->context->currency->iso_code)
                            : '',
                        'url' => $this->context->link->getPageLink('index'),
                        'flags' => [['type' => 'new', 'label' => $this->trans('New', [], 'Shop.Theme.Catalog')]],
                        'buy' => true,
                        'buttons' => array_map(static function (string $code): array {
                            return ['code' => $code];
                        }, $settings['card_buttons']),
                    ]] : [],
                    // What Ask about it sends from that card: a box ticked on
                    // the page gives a code alone.
                    'ask' => $this->l10n('Tell me more about %name%.', ['%name%' => $this->trans('Example product', [], 'Modules.Somcp.Admin')]),
                ],
                'files' => [
                    'css' => $this->viewUrl('css/chatbot.css'),
                    'text' => $this->viewUrl('js/chat-text.js'),
                    'chat' => $this->viewUrl('js/chatbot.js'),
                ],
            ],
            'groups' => SomcpChatbot::groups($idShop, (int) $this->context->language->id),
            // Said here, not in the template: the marker is in braces, which
            // a template reads as a tag.
            'customer_tip' => $this->trans('What a signed-in customer reads as title when the chat opens. Write %marker% where his first name goes. Empty: the words of the module, with his first name, in his language.', ['%marker%' => SomcpChatbot::FIRSTNAME], 'Modules.Somcp.Admin'),
            'birthday_tip' => $this->trans('Shown under the title on the day of his birthday, to a signed-in customer who gave his date of birth. Write %marker% where his first name goes. Empty: no message that day.', ['%marker%' => SomcpChatbot::FIRSTNAME], 'Modules.Somcp.Admin'),
            // The faces the merchant picks among while he gave no icon, by
            // name, with the words that say each to a screen reader.
            'faces' => array_map(function (string $face, string $label): array {
                return ['name' => $face, 'label' => $label, 'url' => $this->viewUrl(SomcpChatbot::faceFile($face))];
            }, SomcpChatbot::FACES, array_merge([
                $this->trans('Circle of dots', [], 'Modules.Somcp.Admin'),
                $this->trans('Robot', [], 'Modules.Somcp.Admin'),
                $this->trans('Adviser', [], 'Modules.Somcp.Admin'),
                $this->trans('Speech bubble', [], 'Modules.Somcp.Admin'),
                // The marks of the providers carry their own names, which no
                // language changes.
            ], array_map(static function (string $provider): string {
                return (string) (SomcpProvider::known()[$provider]['label'] ?? $provider);
            }, SomcpChatbot::LOGOS))),
            'label_max' => SomcpChatbot::LABEL_MAX,
            'notice_max' => SomcpChatbot::NOTICE_MAX,
            'welcome_title_max' => SomcpChatbot::WELCOME_TITLE_MAX,
            'welcome_text_max' => SomcpChatbot::WELCOME_TEXT_MAX,
            'questions_max' => SomcpChatbot::QUESTIONS_MAX,
            'instructions_max' => SomcpChatbot::INSTRUCTIONS_MAX,
            'blocks' => $this->chatbotBlocks($settings),
            // What the chatbot of the shop spent over the last 24 hours, shown
            // under each limit so the merchant sets them from what he sees.
            'used' => SomcpChatbot::tokensSince($idShop),
            'month' => ['tokens' => self::formatTokens(SomcpAssistant::monthOfChatbot([$idShop])['tokens']), 'cost' => SomcpAssistant::monthOfChatbot([$idShop])['cost']],
            'conversations' => $this->chatbotConversations($idShop),
            'conversations_total' => SomcpChatbot::conversationCount($idShop),
            'conversations_max' => SomcpChatbot::LIST_MAX,
            'used_month' => SomcpChatbot::tokensSince($idShop, '', SomcpChatbot::USAGE_WINDOW),
            'conversation' => $this->chatbotConversation((int) Tools::getValue('somcp_chatbot_conversation'), $idShop, $settings['name']),
            'talk' => $this->talkAssets(),
            'talk_accent' => (string) $settings['design']['colour'],
            'close_url' => $this->paneUrl('chatbot'),
        ];
    }

    /**
     * The words a text of the chat may name, as the page Chatbot offers
     * them: how each is written, what it stands for, an example.
     *
     * @return array<string, array{mark: string, label: string, example: string}>
     */
    private function chatbotMarkers(): array
    {
        $words = [
            'shop' => [$this->trans('Name of the shop', [], 'Modules.Somcp.Admin'), (string) Configuration::get('PS_SHOP_NAME')],
            'product' => [$this->trans('Name of the product', [], 'Modules.Somcp.Admin'), $this->trans('Example product', [], 'Modules.Somcp.Admin')],
            'category' => [$this->trans('Name of the category', [], 'Modules.Somcp.Admin'), $this->trans('Example category', [], 'Modules.Somcp.Admin')],
            'brand' => [$this->trans('Name of the brand', [], 'Modules.Somcp.Admin'), $this->trans('Example brand', [], 'Modules.Somcp.Admin')],
            'supplier' => [$this->trans('Name of the supplier', [], 'Modules.Somcp.Admin'), $this->trans('Example supplier', [], 'Modules.Somcp.Admin')],
            'search' => [$this->trans('Words searched', [], 'Modules.Somcp.Admin'), $this->trans('blue mug', [], 'Modules.Somcp.Admin')],
            'page' => [$this->trans('Title of the page', [], 'Modules.Somcp.Admin'), $this->trans('Example page', [], 'Modules.Somcp.Admin')],
        ];
        $markers = [];
        foreach (array_keys(SomcpChatbot::MARKERS) as $marker) {
            $markers[$marker] = ['mark' => '{' . $marker . '}', 'label' => $words[$marker][0], 'example' => $words[$marker][1]];
        }

        return $markers;
    }

    /**
     * The kinds of page as the page Chatbot shows them: the name of each,
     * the words its texts may name, and its texts in each language - what the
     * merchant wrote, else the module's own.
     *
     * @param array<string, array<int, array{title?: string, text?: string, questions?: array<int, string>}>> $written SomcpChatbot::settings()['pages']
     * @param int $idShop
     *
     * @return array<string, array{label: string, markers: array<int, string>, title: array<int, string>, text: array<int, string>, questions: array<int, string>}>
     */
    private function chatbotKinds(array $written, int $idShop): array
    {
        $labels = [
            'home' => $this->trans('Home page', [], 'Modules.Somcp.Admin'),
            'category' => $this->trans('Category', [], 'Modules.Somcp.Admin'),
            'product' => $this->trans('Product page', [], 'Modules.Somcp.Admin'),
            'search' => $this->trans('Search results', [], 'Modules.Somcp.Admin'),
            'brand' => $this->trans('Brand', [], 'Modules.Somcp.Admin'),
            'supplier' => $this->trans('Supplier', [], 'Modules.Somcp.Admin'),
            'offers' => $this->trans('Prices drop', [], 'Modules.Somcp.Admin'),
            'new' => $this->trans('New products', [], 'Modules.Somcp.Admin'),
            'best' => $this->trans('Best sales', [], 'Modules.Somcp.Admin'),
            'cart' => $this->trans('Cart', [], 'Modules.Somcp.Admin'),
            'confirmation' => $this->trans('Order confirmed', [], 'Modules.Somcp.Admin'),
            'account' => $this->trans('Customer account', [], 'Modules.Somcp.Admin'),
            'cms' => $this->trans('Content page', [], 'Modules.Somcp.Admin'),
            'contact' => $this->trans('Contact page', [], 'Modules.Somcp.Admin'),
            'stores' => $this->trans('Stores', [], 'Modules.Somcp.Admin'),
            'notfound' => $this->trans('Page not found', [], 'Modules.Somcp.Admin'),
        ];
        $languages = Language::getLanguages(false, $idShop);
        $kinds = [];
        foreach (array_keys(SomcpChatbot::PAGES) as $kind) {
            $kinds[$kind] = ['label' => $labels[$kind], 'markers' => SomcpChatbot::markersOf($kind), 'title' => [], 'text' => [], 'questions' => []];
            foreach ($languages as $language) {
                $idLang = (int) $language['id_lang'];
                $own = $this->ownPageWords($kind, (string) $language['locale']);
                $kinds[$kind]['title'][$idLang] = $written[$kind][$idLang]['title'] ?? '';
                $kinds[$kind]['text'][$idLang] = $written[$kind][$idLang]['text'] ?? $own['text'];
                $kinds[$kind]['questions'][$idLang] = implode("\n", $written[$kind][$idLang]['questions'] ?? $own['questions']);
            }
        }

        return $kinds;
    }

    /**
     * The texts of the kinds of page a form sent, as savePageTexts() takes
     * them. A field that still holds the module's own words is given back to
     * the module, so a correction of its catalogues reaches the shop.
     *
     * @return array<string, array<int, array<string, string|null>>>
     */
    private function typedPageTexts(): array
    {
        $sent = Tools::getValue('SOMCP_CHATBOT_PAGE');
        $languages = Language::getLanguages(false);
        $typed = [];
        foreach (array_keys(SomcpChatbot::PAGES) as $kind) {
            foreach ($languages as $language) {
                $idLang = (int) $language['id_lang'];
                $own = $this->ownPageWords($kind, (string) $language['locale']);
                foreach (['title' => '', 'text' => $own['text'], 'questions' => implode("\n", $own['questions'])] as $field => $words) {
                    $value = $sent[$kind][$field][$idLang] ?? null;
                    if (is_string($value)) {
                        $value = trim(str_replace("\r\n", "\n", $value));
                        $typed[$kind][$idLang][$field] = $value === $words ? null : $value;
                    }
                }
            }
        }

        return $typed;
    }

    /**
     * The blocks of the instructions of the chatbot, for its page: what each
     * is called, what goes in it, an example, and what the merchant typed.
     *
     * @param array<string, mixed> $settings SomcpChatbot::settings()
     *
     * @return array<string, array{key: string, label: string, tip: string, example: string, value: string}>
     */
    private function chatbotBlocks(array $settings): array
    {
        $words = [
            'identity' => [
                $this->trans('Identity', [], 'Modules.Somcp.Admin'),
                $this->trans('Who the chatbot is for your customers: its role, the trade of your shop, whether it speaks of itself as he or she. It never passes for a person, whatever is written here.', [], 'Modules.Somcp.Admin'),
                $this->trans('You are the adviser of our shop, a specialist in repairs. You speak of yourself as she.', [], 'Modules.Somcp.Admin'),
            ],
            'tone' => [
                $this->trans('Tone', [], 'Modules.Somcp.Admin'),
                $this->trans('How it speaks. Say what you want rather than what you do not want.', [], 'Modules.Somcp.Admin'),
                $this->trans('Short sentences, warm and direct. Start with the answer.', [], 'Modules.Somcp.Admin'),
            ],
            'instructions' => [
                $this->trans('What to know', [], 'Modules.Somcp.Admin'),
                $this->trans('What your pages and your products do not say, and how to answer about it.', [], 'Modules.Somcp.Admin'),
                $this->trans('We repair phones in the shop, without an appointment.', [], 'Modules.Somcp.Admin'),
            ],
            'avoid' => [
                $this->trans('What not to do', [], 'Modules.Somcp.Admin'),
                $this->trans('What it must leave to your team or never say.', [], 'Modules.Somcp.Admin'),
                $this->trans('Never estimate the price of a repair: send the customer to the shop.', [], 'Modules.Somcp.Admin'),
            ],
            'words' => [
                $this->trans('Words to avoid', [], 'Modules.Somcp.Admin'),
                $this->trans('Words or phrases, one per line or between commas. The module looks for them in each answer; when it finds one, the answer is written again before the customer sees it, as set below. Write each form: sorry, I apologise.', [], 'Modules.Somcp.Admin'),
                $this->trans('sorry, I apologise', [], 'Modules.Somcp.Admin'),
            ],
        ];
        $blocks = [];
        foreach (SomcpChatbot::BLOCKS as $block => $key) {
            [$label, $tip, $example] = $words[$block];
            $blocks[$block] = ['key' => $key, 'label' => $label, 'tip' => $tip, 'example' => $example, 'value' => trim((string) ($settings[$block] ?? ''))];
        }

        return $blocks;
    }

    /**
     * The models of the chat as the page Chatbot names them, in the order of
     * SomcpChatbot::MODELS.
     *
     * @return array<string, array{name: string, text: string}>
     */
    private function chatbotModels(): array
    {
        return [
            'window' => ['name' => $this->trans('Window', [], 'Modules.Somcp.Admin'), 'text' => $this->trans('A card above a round button.', [], 'Modules.Somcp.Admin')],
            'tab' => ['name' => $this->trans('Tab', [], 'Modules.Somcp.Admin'), 'text' => $this->trans('A tab on the edge of the screen that unfolds.', [], 'Modules.Somcp.Admin')],
            'pill' => ['name' => $this->trans('Pill', [], 'Modules.Somcp.Admin'), 'text' => $this->trans('A light card under a button with words.', [], 'Modules.Somcp.Admin')],
        ];
    }

    /**
     * The list of the conversations of the page Chatbot, each with the
     * address that opens it and, when it went to Customer Service, the one of
     * its thread. That address is only given to an employee who may open the
     * page it leads to: to another it would be a refusal.
     *
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    private function chatbotConversations(int $idShop): array
    {
        $mayRead = SomcpPermission::employeeCan((int) $this->context->employee->id, 'AdminCustomerThreads', SomcpPermission::VIEW);

        return array_map(function (array $row) use ($mayRead): array {
            $row['thread_url'] = $mayRead && $row['id_customer_thread'] > 0
                ? $this->context->link->getAdminLink('AdminCustomerThreads', true, [], [
                    'id_customer_thread' => $row['id_customer_thread'],
                    'viewcustomer_thread' => 1,
                ])
                : '';
            $row['read_url'] = $this->paneUrl('chatbot', ['somcp_chatbot_conversation' => $row['id_conversation']]);

            return $row;
        }, SomcpChatbot::recentConversations($idShop));
    }

    /**
     * One conversation of the chatbot, for the window over the list.
     *
     * @param int $idConversation
     * @param int $idShop
     * @param string $name the name the chatbot answers under
     *
     * @return array<int, array{role: string, from: string, date: string, content: string, products: array<int, array<string, mixed>>, original: string}>|null null when none is asked for or it is not of this shop
     */
    private function chatbotConversation(int $idConversation, int $idShop, string $name): ?array
    {
        $conversation = $idConversation > 0 ? SomcpChatbot::conversation($idConversation) : null;
        if ($conversation === null || $conversation['id_shop'] !== $idShop) {
            return null;
        }

        return $this->talk([$idConversation], $name);
    }

    /**
     * Conversations of the chatbot as _conversation.tpl draws them: each
     * message with who wrote it, when, and the product cards the customer
     * was shown under it.
     *
     * @param array<int, int> $conversations their ids, in the order to read them
     * @param string $name the name the chatbot answers under
     *
     * @return array<int, array{role: string, from: string, date: string, content: string, products: array<int, array<string, mixed>>, original: string}>
     */
    private function talk(array $conversations, string $name): array
    {
        $from = [
            'customer' => $this->trans('Customer', [], 'Modules.Somcp.Admin'),
            'merchant' => $this->trans('Answer of the team', [], 'Modules.Somcp.Admin'),
        ];
        // The employee's own way of writing a date, not the offset the
        // bubble of the shop reads.
        $format = (string) $this->context->language->date_format_full;
        $said = [];
        foreach ($conversations as $idConversation) {
            $originals = SomcpChatbot::originals((int) $idConversation);
            foreach (SomcpChatbot::messages((int) $idConversation, 0, SomcpChatbot::READ_MAX) as $message) {
                $said[] = [
                    'role' => $message['role'],
                    'from' => $from[$message['role']] ?? $name,
                    'date' => $message['date_add'] !== null ? date($format, (int) strtotime($message['date_add'])) : '',
                    'content' => $message['content'],
                    'products' => $message['products'],
                    'original' => (string) ($originals[$message['id_message']] ?? ''),
                ];
            }
        }

        return $said;
    }

    /**
     * The files that draw a conversation of the chatbot in the back office.
     *
     * The Markdown of an answer is read by the script the built-in
     * assistant already loads on every page: it is only named here when
     * that assistant is not shown to this employee.
     *
     * @return array{css: string, js: string, text_js: string}
     */
    private function talkAssets(): array
    {
        return [
            'css' => $this->viewUrl('css/conversation.css'),
            'js' => $this->viewUrl('js/conversation.js'),
            'text_js' => $this->assistantShown() ? '' : $this->viewUrl('js/chat-text.js'),
        ];
    }

    /**
     * The conversation of the chatbot behind the thread of Customer Service
     * the employee is reading, null on any other page and for a thread no
     * conversation was handed over to.
     *
     * PrestaShop gives a module no place on that page, on 8 or on 9: the
     * button is printed by the hooks every back office page has, and the
     * script puts it with the actions of the thread.
     *
     * The page has two forms. The one PrestaShop 8.1 and later draws behind
     * its Customer Service feature flag names the thread in its address; the
     * other one, which the back office of 8.0 links to and which a shop has
     * while that flag is off, as PrestaShop ships it, names it in the query.
     * Read from the first alone, the button was missing on the page most
     * shops have.
     *
     * @return array{messages: array<int, array<string, mixed>>, accent: string}|null
     */
    private function threadTalk(): ?array
    {
        static $talk = false;
        if ($talk !== false) {
            return $talk;
        }
        $talk = null;
        $employee = $this->context->employee;
        $controller = $this->context->controller;
        if (!$employee instanceof Employee || (int) $employee->id <= 0
            || !isset($controller->controller_name) || $controller->controller_name !== 'AdminCustomerThreads'
            || !SomcpPermission::employeeCan((int) $employee->id, 'AdminCustomerThreads', SomcpPermission::VIEW)) {
            return null;
        }
        $stack = SomcpBackOffice::coreService('request_stack');
        $request = $stack instanceof Symfony\Component\HttpFoundation\RequestStack ? $stack->getCurrentRequest() : null;
        $idThread = $request !== null ? (int) $request->attributes->get('customerThreadId') : 0;
        if ($idThread <= 0 && Tools::getIsset('viewcustomer_thread')) {
            $idThread = (int) Tools::getValue('id_customer_thread');
        }
        $conversations = SomcpChatbot::conversationsOfThread($idThread);
        $first = $conversations !== [] ? SomcpChatbot::conversation($conversations[0]) : null;
        if ($first === null) {
            return null;
        }
        $settings = SomcpChatbot::settings($first['id_shop'], (int) $this->context->language->id);
        $messages = $this->talk($conversations, $settings['name']);
        if ($messages !== []) {
            $talk = ['messages' => $messages, 'accent' => (string) $settings['design']['colour']];
        }

        return $talk;
    }

    /**
     * Whether the built-in assistant is shown to the employee of the page:
     * when at least one shop of the back office context has an assistant,
     * since on all shops a merchant may chat about any of them.
     *
     * @return bool
     */
    private function assistantShown(): bool
    {
        $employee = $this->context->employee;

        return $employee instanceof Employee && (int) $employee->id > 0
            && SomcpAssistantChat::available()
            && SomcpAssistantChat::shopsFor($employee) !== []
            && SomcpAssistant::mayUse((int) $employee->id_profile);
    }

    /**
     * The assistant open in the form: an existing one when the merchant clicked
     * Edit, a blank one when they clicked Add, null when the form is closed.
     *
     * @return array<string, mixed>|null
     */
    private function assistantBeingEdited(): ?array
    {
        if (Tools::getValue('somcp_assistant_add') === '1') {
            return ['id_assistant' => 0, 'id_provider' => (int) (SomcpProvider::offered()[0]['id_provider'] ?? 0), 'level' => SomcpAssistant::LEVEL_CUSTOM, 'model' => '', 'resolved_model' => '', 'role' => '', 'active' => true, 'token_cap' => 0];
        }
        $idAssistant = (int) Tools::getValue('somcp_assistant_edit');

        return $idAssistant > 0 ? SomcpAssistant::edited($idAssistant) : null;
    }

    /**
     * Page shown to an employee who is not an administrator of the shop.
     *
     * @return string
     */
    private function renderRestrictedNotice(): string
    {
        $mayGrant = SomcpBackOffice::mayGrant((int) $this->context->employee->id_profile);

        $this->context->smarty->assign([
            'somcp_restricted_title' => $this->l10n('Settings reserved for the shop administrator'),
            // Two messages rather than one covering both cases: an employee who
            // is shown the address has nothing to ask an administrator for, and
            // reading "if the administrator allowed it" under an address they
            // can already use only makes them doubt it.
            'somcp_restricted_message' => $mayGrant
                ? $this->l10n('Only an administrator of this shop can change the O\'So MCP Server settings.')
                : $this->l10n(
                    'Only an administrator of this shop can change the O\'So MCP Server settings,'
                    . ' and your account is not allowed to connect an assistant. Ask an administrator if you need one.'
                ),
            // The address is only shown to an employee who could actually use
            // it. Handing it to someone whose profile is not allowed would
            // only lead them to a refusal at the end of the connection.
            'somcp_may_grant' => $mayGrant,
            // One address per shop of the context, exactly as on the settings
            // page: an employee working on several shops connects an assistant
            // to each of them separately.
            'somcp_endpoints' => $mayGrant ? SomcpConfig::contextEndpoints() : [],
            'somcp_multistore' => Shop::isFeatureActive(),
        ]);

        $this->context->smarty->assign($this->styleAssets());

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'somcp/views/templates/admin/somcp/restricted.tpl'
        );
    }

    /**
     * Where each setting's current value comes from, for the form.
     *
     * @return array<string, array{source:string, own:bool}>
     */
    private function inheritanceMap(): array
    {
        $map = [];
        foreach (array_keys(SomcpConfig::defaults()) as $key) {
            $map[$key] = SomcpConfig::level($key);
        }
        // The settings of the Built-in assistant tab follow the same levels.
        // The memory's switch stands for its provider and key too.
        foreach ([SomcpAssistant::PROFILE, SomcpAssistant::TOKEN_CAP, SomcpAssistant::INSTRUCTIONS, SomcpAssistant::SEARCH, SomcpAssistantMemory::ON] as $key) {
            $map[$key] = SomcpConfig::level($key);
        }
        foreach (array_keys(SomcpChatbot::BOXES + SomcpChatbot::BLOCK_BOXES + [SomcpAssistantTask::RHYTHM => []]) as $key) {
            $map[$key] = SomcpConfig::level($key);
        }
        foreach (Group::getGroups((int) $this->context->language->id, self::currentShopId()) as $group) {
            $map[SomcpChatbot::GROUP_BOX . (int) $group['id_group']] = SomcpChatbot::groupLevel((int) $group['id_group']);
        }

        return $map;
    }

    /**
     * The boxes "Value of its own here" the form sent ticked, among those it
     * draws; the settings of the others go back to the level above.
     *
     * @param array<string, array<int, string>> $boxes as SomcpConfig::ownBoxes() takes them
     *
     * @return array<int, string>
     */
    private function ownBoxes(array $boxes): array
    {
        return SomcpConfig::ownBoxes($boxes, array_values(array_filter(array_keys($boxes), static function (string $box): bool {
            return Tools::getValue('somcp_own_' . $box) === '1';
        })));
    }

    /**
     * Reads the settings form.
     */
    private function saveSettings(): void
    {
        $inheritable = SomcpConfig::inheritableContext();
        $ownFields = [];
        // The built-in assistant's lists sit in the same tables as the others
        // and share their one "value of its own" box.
        $boxOf = [
            SomcpConfig::TOOLS_OFF_CHAT => SomcpConfig::TOOLS_OFF,
            SomcpConfig::PROMPTS_OFF_CHAT => SomcpConfig::PROMPTS_OFF,
            // The group switches sit in the tools list, under its box, and so
            // do the module switches of the cards above each list.
            SomcpConfig::SCOPES_OFF => SomcpConfig::TOOLS_OFF,
            SomcpConfig::SCOPES_OFF_CHAT => SomcpConfig::TOOLS_OFF,
            SomcpConfig::TOOL_MODULES_OFF => SomcpConfig::TOOLS_OFF,
            SomcpConfig::PROMPT_MODULES_OFF => SomcpConfig::PROMPTS_OFF,
        ];
        foreach (array_keys(SomcpConfig::defaults()) as $key) {
            // A field whose "own value" box is unchecked is not saved at all:
            // its row at this level is removed and the value comes from above.
            if ($inheritable && $key !== SomcpConfig::ADMIN_DIR
                && Tools::getValue('somcp_own_' . ($boxOf[$key] ?? $key)) !== '1') {
                SomcpConfig::inherit($key);

                continue;
            }
            $ownFields[$key] = true;
        }

        $switches = [
            SomcpConfig::ENABLED,
            SomcpConfig::CONSENT_PAGE,
            SomcpConfig::CONSENT_CODE,
            SomcpConfig::ANNOUNCE,
            SomcpConfig::REFRESH_ROTATION,
            SomcpConfig::CIMD_ENABLED,
            SomcpConfig::DCR_ENABLED,
            SomcpConfig::LOG_ENABLED,
            SomcpConfig::LOG_SHOP,
            SomcpConfig::HISTORY_ENABLED,
            SomcpConfig::TOOLS_COMPACT,
        ];
        // The rules that tie two settings together hold before anything is
        // written, as in the built-in assistant's settings tool.
        $errors = [];
        if (isset($ownFields[SomcpConfig::REQUIRED_PROFILE])
            && !SomcpConfig::profileExists((int) Tools::getValue(SomcpConfig::REQUIRED_PROFILE))) {
            unset($ownFields[SomcpConfig::REQUIRED_PROFILE]);
            $errors[] = $this->trans('This profile does not exist: the employees allowed were not changed.', [], 'Modules.Somcp.Admin');
        }
        if (isset($ownFields[SomcpConfig::PS_MCP_EMPLOYEE])
            && !SomcpPsMcpServer::mayChoose(max(0, (int) Tools::getValue(SomcpConfig::PS_MCP_EMPLOYEE)))) {
            unset($ownFields[SomcpConfig::PS_MCP_EMPLOYEE]);
            $errors[] = $this->trans('This account is not an active employee: the account for PrestaShop\'s MCP server was not changed.', [], 'Modules.Somcp.Admin');
        }
        $access = isset($ownFields[SomcpConfig::ACCESS_TTL])
            ? (int) SomcpConfig::clean(SomcpConfig::ACCESS_TTL, (string) Tools::getValue(SomcpConfig::ACCESS_TTL))
            : (int) SomcpConfig::get(SomcpConfig::ACCESS_TTL);
        $refresh = isset($ownFields[SomcpConfig::REFRESH_TTL])
            ? (int) SomcpConfig::clean(SomcpConfig::REFRESH_TTL, (string) Tools::getValue(SomcpConfig::REFRESH_TTL))
            : (int) SomcpConfig::get(SomcpConfig::REFRESH_TTL);
        if (!SomcpConfig::lifetimesHold($access, $refresh)) {
            unset($ownFields[SomcpConfig::ACCESS_TTL], $ownFields[SomcpConfig::REFRESH_TTL]);
            $errors[] = $this->trans('The refresh token must last longer than the access token: the two lifetimes were not changed.', [], 'Modules.Somcp.Admin');
        }

        // SomcpConfig::clean() holds each setting's bounds, shared with the
        // built-in assistant's settings tool.
        $plain = array_merge($switches, [
            SomcpConfig::ACCESS_TTL,
            SomcpConfig::REFRESH_TTL,
            SomcpConfig::REQUIRED_PROFILE,
            SomcpConfig::PS_MCP_EMPLOYEE,
            SomcpConfig::TOOLS_TTL,
            SomcpConfig::REDIRECT_HOSTS,
        ]);
        foreach ($plain as $key) {
            if (isset($ownFields[$key])) {
                SomcpConfig::set($key, SomcpConfig::clean($key, (string) Tools::getValue($key, '')));
            }
        }

        if (isset($ownFields[SomcpConfig::TOOLS_OFF])) {
            SomcpConfig::set(SomcpConfig::TOOLS_OFF, $this->readToolSwitches());
            SomcpConfig::set(SomcpConfig::TOOLS_OFF_CHAT, $this->readToolSwitches(true));
            SomcpConfig::set(SomcpConfig::SCOPES_OFF, $this->readScopeSwitches());
            SomcpConfig::set(SomcpConfig::SCOPES_OFF_CHAT, $this->readScopeSwitches(true));
            SomcpConfig::set(SomcpConfig::TOOL_MODULES_OFF, $this->readModuleSwitches('somcp_tool_module', SomcpConfig::TOOL_MODULES_OFF, array_map(
                [SomcpToolRegistry::getInstance(), 'moduleOf'],
                array_keys(SomcpToolRegistry::getInstance()->all())
            )));
        }

        if (isset($ownFields[SomcpConfig::PROMPTS_OFF])) {
            SomcpConfig::set(SomcpConfig::PROMPTS_OFF, $this->readPromptSwitches());
            SomcpConfig::set(SomcpConfig::PROMPTS_OFF_CHAT, $this->readPromptSwitches(true));
            SomcpConfig::set(SomcpConfig::PROMPT_MODULES_OFF, $this->readModuleSwitches('somcp_prompt_module', SomcpConfig::PROMPT_MODULES_OFF, array_map(
                [SomcpPromptRegistry::getInstance(), 'moduleOf'],
                array_keys(SomcpPromptRegistry::getInstance()->all())
            )));
        }

        // A host taken off the list or a profile no longer allowed ends the
        // connections made through it now, so the list shows what is left.
        $ended = SomcpOAuthServer::endDisallowedConnections();
        $endedLine = $ended > 0
            ? ' ' . $this->trans('Connections ended, as their application or their employee is no longer allowed: %count%.', ['%count%' => $ended], 'Modules.Somcp.Admin')
            : '';

        if ($errors !== []) {
            $this->flash(implode(' ', $errors) . ' ' . $this->trans('The other settings were saved.', [], 'Modules.Somcp.Admin') . $endedLine, true);

            return;
        }
        $this->flash($this->trans('Settings saved.', [], 'Modules.Somcp.Admin') . $endedLine);
    }

    /**
     * The tools left switched off by the form, as the setting stores them.
     *
     * Which tools exist comes from the registry, never from the posted form:
     * the browser only says which boxes are ticked, so a hand-made post cannot
     * put an arbitrary string into the setting.
     *
     * A tool already switched off whose module is not loaded right now is kept
     * off. Dropping it would quietly switch it back on the moment that module
     * was enabled again, which is not what the merchant asked for.
     *
     * @param bool $chat true for the Built-in assistant column
     *
     * @return string
     */
    private function readToolSwitches(bool $chat = false): string
    {
        $registry = SomcpToolRegistry::getInstance();
        $ticked = Tools::getValue($chat ? 'somcp_tool_chat' : 'somcp_tool_on');
        $ticked = is_array($ticked) ? $ticked : [];

        $off = [];
        foreach (SomcpToolRegistry::disabled($chat) as $name) {
            if (!$registry->has($name)) {
                $off[] = $name;
            }
        }

        foreach ($registry->all() as $name => $tool) {
            // A tool that stays on is never written off, whatever a hand-made
            // post says: the page shows no switch for it.
            if (!isset($ticked[$name]) && !SomcpToolRegistry::alwaysOn($tool)) {
                $off[] = $name;
            }
        }

        return implode(' ', array_unique($off));
    }

    /**
     * The prompts left switched off by the form, as the setting stores them.
     *
     * Same shape as the tools, and same reason for each part of it: the list
     * of what exists comes from the registry, and a prompt already off whose
     * module is not loaded right now stays off.
     *
     * @param bool $chat true for the Built-in assistant column
     *
     * @return string
     */
    private function readPromptSwitches(bool $chat = false): string
    {
        $registry = SomcpPromptRegistry::getInstance();
        $ticked = Tools::getValue($chat ? 'somcp_prompt_chat' : 'somcp_prompt_on');
        $ticked = is_array($ticked) ? $ticked : [];

        $off = [];
        foreach (SomcpPromptRegistry::disabled($chat) as $name) {
            if ($registry->get($name) === null) {
                $off[] = $name;
            }
        }

        foreach (array_keys($registry->all()) as $name) {
            if (!isset($ticked[$name])) {
                $off[] = $name;
            }
        }

        return implode(' ', array_unique($off));
    }

    /**
     * The modules whose tools, or prompts, the switches of the cards leave
     * off, as the setting stores them.
     *
     * Same shape as the tool lists: which modules there are comes from the
     * registry, and a module already off that is not loaded right now stays
     * off, so enabling it again does not quietly switch its tools back on.
     *
     * @param string $field the posted switches, keyed by module folder
     * @param string $key TOOL_MODULES_OFF or PROMPT_MODULES_OFF
     * @param array<int, string> $folders the module of each tool or prompt loaded, empty for this module
     *
     * @return string
     */
    private function readModuleSwitches(string $field, string $key, array $folders): string
    {
        $ticked = Tools::getValue($field);
        $ticked = is_array($ticked) ? $ticked : [];
        $loaded = array_values(array_unique(array_filter($folders, static function (string $folder): bool {
            return $folder !== '';
        })));

        $off = [];
        foreach (SomcpScope::parse(SomcpConfig::get($key)) as $folder) {
            if (!in_array($folder, $loaded, true)) {
                $off[] = $folder;
            }
        }
        foreach ($loaded as $folder) {
            if (!isset($ticked[$folder])) {
                $off[] = $folder;
            }
        }

        return implode(' ', array_unique($off));
    }

    /**
     * Every prompt the shop could offer, and whether it is on here.
     *
     * @return array<int, array<string, mixed>>
     */
    private function promptList(): array
    {
        $list = [];
        $registry = SomcpPromptRegistry::getInstance();
        foreach ($registry->all() as $name => $prompt) {
            $folder = $registry->moduleOf($name);

            $list[] = [
                'name' => $name,
                'title' => $prompt->getTitle(),
                'description' => $prompt->getDescription(),
                'module' => $folder === '' ? '' : self::moduleTitle($folder),
                'folder' => $folder,
                'group' => SomcpScope::groupOf($prompt->getRequiredScopes()),
                'on' => SomcpPromptRegistry::isSwitchedOn($name),
                'chat' => SomcpPromptRegistry::isSwitchedOn($name, true),
                // A prompt also needs the groups of the tools it guides: one of
                // them switched off takes it down in that column, and the row
                // says so rather than showing a switch that seems to do nothing.
                'held' => SomcpScope::anyOff($prompt->getRequiredScopes()),
                'held_chat' => SomcpScope::anyOff($prompt->getRequiredScopes(), true),
                // For the page to grey the row as soon as a group is switched
                // in the tools list above, before anything is saved.
                'scopes' => implode(' ', array_diff($prompt->getRequiredScopes(), [SomcpScope::ACCESS])),
            ];
        }

        return $list;
    }

    /**
     * A module as the merchant knows it from the module manager: its name in
     * the language of the back office, not the folder in front of its tools.
     * A module that no longer loads keeps its folder, the one name left.
     *
     * @param string $folder the technical name of the module
     */
    public static function moduleTitle(string $folder): string
    {
        $module = Module::getInstanceByName($folder);
        $title = $module instanceof Module ? trim((string) $module->displayName) : '';

        return $title !== '' ? $title : $folder;
    }

    /**
     * What the last search of Find compatible modules found, as the sentence
     * the Tools and prompts page and the diagnostic show. Written whole here:
     * a module name passed to the translation tag of a template would be
     * escaped twice.
     *
     * @return string
     */
    public function compatibleModules(): string
    {
        $found = SomcpModuleSearch::found();
        if ($found === null) {
            return $this->l10n('No search yet.');
        }
        $date = date((string) $this->context->language->date_format_full, $found['at']);
        // A module may publish both ways: it is named once.
        $names = array_unique(array_merge($found[SomcpModuleSearch::HOOK], $found[SomcpModuleSearch::ATTRIBUTES]));
        $said = $names === []
            ? $this->l10n('No compatible module. Last search: %date%.', ['%date%' => $date])
            : $this->l10n('Compatible modules: %modules%. Last search: %date%.', [
                '%modules%' => implode(', ', array_map([self::class, 'moduleTitle'], $names)),
                '%date%' => $date,
            ]);

        return trim($said . ' ' . $this->leftOut($found[SomcpModuleSearch::LEFT_OUT]));
    }

    /**
     * The modules a search left out, as they do not run on this version of
     * PrestaShop (SomcpModuleSearch::runsHere()), or nothing.
     *
     * @param array<int, string> $names their folders
     *
     * @return string
     */
    public function leftOut(array $names): string
    {
        if ($names === []) {
            return '';
        }

        return $this->l10n('Left out, as they do not run on this version of PrestaShop: %modules%.', [
            '%modules%' => implode(', ', array_map([self::class, 'moduleTitle'], $names)),
        ]);
    }

    /**
     * Every tool the shop could offer, and whether it is switched on here.
     *
     * A tool published by another module carries that module's folder in front
     * of its name, so the list can say where each one comes from without the
     * registry having to keep a second record of it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function toolList(): array
    {
        $list = [];
        $registry = SomcpToolRegistry::getInstance();
        foreach ($registry->all() as $tool) {
            $name = $tool->getName();
            $folder = $registry->moduleOf($name);
            $described = $tool->describe();

            $list[] = [
                'name' => $name,
                'title' => $described['title'],
                'description' => $described['description'],
                'module' => $folder === '' ? '' : self::moduleTitle($folder),
                'folder' => $folder,
                'group' => SomcpScope::groupOf($tool->getRequiredScopes()),
                'writes' => ($described['annotations']['readOnlyHint'] ?? true) === false,
                // The row shows the tool's own switch: its group's switch sits
                // on the group's row, and saving must not mix the two.
                'on' => SomcpToolRegistry::isSwitchedOn($name),
                'chat' => SomcpToolRegistry::isSwitchedOn($name, true),
                // No switch on a row that cannot be switched: one that moved
                // and did nothing would say the opposite of its group.
                'fixed' => SomcpToolRegistry::alwaysOn($tool) ? 'always' : '',
            ];
        }

        // The tools of compact mode, under Connection beside somcp_ping. The
        // compact setting below the list decides whether connected assistants
        // get them, so they carry no switch of their own: two places deciding
        // the same thing would end up disagreeing.
        foreach (SomcpCompact::describeOwn() as $tool) {
            $list[] = [
                'name' => $tool['name'],
                'title' => $tool['title'],
                'description' => $tool['description'],
                'module' => '',
                'folder' => '',
                'group' => SomcpScope::ACCESS,
                'writes' => $tool['writes'],
                'on' => SomcpCompact::enabled(),
                'chat' => false,
                'fixed' => 'compact',
            ];
        }

        return $list;
    }

    /**
     * The rows of the tools or prompts list, grouped by scope in the order of
     * SomcpScope::supported(), each group with its two switches.
     *
     * A group's switches are the scope's own settings for the tools list; the
     * prompts list repeats their state, since a prompt needs the scopes of the
     * tools it guides, and switches only its own rows.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function scopeGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[(string) $row['group']][] = $row;
        }
        $order = array_flip(SomcpScope::supported());
        uksort($groups, static function ($a, $b) use ($order): int {
            return ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX) ?: strcmp((string) $a, (string) $b);
        });

        $off = SomcpScope::disabled();
        $offChat = SomcpScope::disabled(true);
        $list = [];
        foreach ($groups as $scope => $items) {
            $scope = (string) $scope;
            $list[] = [
                'scope' => $scope,
                'label' => SomcpScope::label($scope, $this),
                // Opening a session cannot be switched off: the group of
                // somcp_ping says so instead of showing switches.
                'switchable' => $scope !== SomcpScope::ACCESS,
                'on' => !in_array($scope, $off, true),
                'chat' => !in_array($scope, $offChat, true),
                'items' => $items,
            ];
        }

        return $list;
    }

    /**
     * One card per module that publishes tools, or prompts, on this shop, as
     * PrestaShop's MCP server shows its modules: this module first, then the
     * others by name.
     *
     * @param array<int, array<string, mixed>> $rows toolList() or promptList()
     * @param string $key TOOL_MODULES_OFF or PROMPT_MODULES_OFF
     *
     * @return array<int, array{folder: string, title: string, logo: string, count: int, on: bool}>
     */
    private function moduleCards(array $rows, string $key): array
    {
        $counts = [];
        foreach ($rows as $row) {
            // The three tools of compact mode are counted with the setting
            // that gives them, as the badge of the list counts them.
            if (($row['fixed'] ?? '') !== 'compact') {
                $folder = (string) $row['folder'];
                $counts[$folder] = ($counts[$folder] ?? 0) + 1;
            }
        }

        $off = SomcpScope::parse(SomcpConfig::get($key));
        $cards = [];
        foreach ($counts as $folder => $count) {
            $folder = (string) $folder;
            $name = $folder === '' ? $this->name : $folder;
            $cards[] = [
                'folder' => $folder,
                'title' => $folder === '' ? $this->displayName : self::moduleTitle($folder),
                'logo' => is_file(_PS_MODULE_DIR_ . $name . '/logo.png') ? _MODULE_DIR_ . $name . '/logo.png' : '',
                'count' => $count,
                'on' => !in_array($folder, $off, true),
            ];
        }
        usort($cards, static function (array $a, array $b): int {
            return ($a['folder'] !== '') <=> ($b['folder'] !== '') ?: strcasecmp($a['title'], $b['title']);
        });

        return $cards;
    }

    /**
     * The scopes switched off by the form, as the setting stores them.
     *
     * Only the scopes of the tools loaded right now have a switch on the page;
     * one already off whose module is not loaded stays off, as a tool does.
     *
     * @param bool $chat true for the Built-in assistant column
     *
     * @return string
     */
    private function readScopeSwitches(bool $chat = false): string
    {
        $ticked = Tools::getValue($chat ? 'somcp_scope_chat' : 'somcp_scope_on');
        $ticked = is_array($ticked) ? $ticked : [];

        $shown = [];
        foreach (SomcpToolRegistry::getInstance()->all() as $tool) {
            $shown[] = SomcpScope::groupOf($tool->getRequiredScopes());
        }
        $shown = array_diff(array_unique($shown), [SomcpScope::ACCESS]);

        $off = array_diff(SomcpScope::disabled($chat), $shown);
        foreach ($shown as $scope) {
            if (!isset($ticked[$scope])) {
                $off[] = $scope;
            }
        }

        return implode(' ', array_unique($off));
    }

    /**
     * @return array<string, string>
     */
    private function currentSettings(): array
    {
        $values = [];
        foreach (array_keys(SomcpConfig::defaults()) as $key) {
            $values[$key] = SomcpConfig::get($key);
        }

        return $values;
    }

    /**
     * The lines of the log page: the security events and the calls that
     * changed the shop, in one list, the most recent first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function logLines(): array
    {
        $lines = [];
        foreach (SomcpLogger::recent() as $line) {
            $lines[] = $line + ['id_call' => 0];
        }
        foreach (SomcpHistory::recent() as $call) {
            $changes = (int) $call['changes'];
            $undone = (int) $call['undone'] >= $changes;
            $lines[] = [
                'id_call' => (int) $call['id_call'],
                'date_add' => (string) $call['date_add'],
                'event' => (string) $call['tool'],
                'shop_name' => (string) $call['shop_name'],
                'client_id' => (string) $call['client_id'],
                'outcome' => (string) $call['outcome'] === SomcpHistory::OUTCOME_ERROR
                    ? SomcpLogger::OUTCOME_FAILURE
                    : SomcpLogger::OUTCOME_SUCCESS,
                'message' => $this->countedChanges($changes, $undone),
                // The line only opens the window of the call: what can be
                // done with it is there, beside what it changed.
                'preview_url' => $this->paneUrl('log', ['somcp_call' => (int) $call['id_call']]),
            ];
        }
        usort($lines, static function (array $a, array $b): int {
            return strcmp((string) $b['date_add'], (string) $a['date_add']);
        });

        return $lines;
    }

    /**
     * What one call changed, for the preview of the log page.
     *
     * @return array<string, mixed>|null null when no call is asked for or it is not of this shop
     */
    private function callPreview(int $idCall): ?array
    {
        $call = $idCall > 0 ? SomcpHistory::inContext($idCall) : null;
        if ($call === null) {
            return null;
        }
        $detail = SomcpHistory::detail($call);
        // What an undo leaves (an e-mail sent, what was not kept) is not
        // left to undo: with it counted, a call that sent an e-mail never
        // offered Repeat once undone.
        $left = array_filter($detail['changes'], static function (array $line): bool {
            return empty($line['undone']) && !isset($line['stays']) && !isset($line['not_kept']);
        });
        $repeat = $left === [] && (int) $call['undoes'] === 0 ? SomcpHistory::undoneBy((int) $call['id_call']) : 0;
        // What the history kept, beside what the tool reads of it: an object
        // added or deleted is shown with every value it held.
        $kept = SomcpHistory::changesOf((int) $call['id_call'], (int) $call['id_shop']);
        $changes = [];
        foreach ($detail['changes'] as $i => $line) {
            $fields = [];
            foreach ((array) ($line['fields'] ?? []) as $name => $moved) {
                $from = $moved['from'] ?? null;
                $to = $moved['to'] ?? null;
                if (is_array($from) && is_array($to)) {
                    // A text in several languages: one line per language
                    // that moved, under the code of the language.
                    foreach ($from + $to as $idLang => $unused) {
                        if (($from[$idLang] ?? null) !== ($to[$idLang] ?? null)) {
                            $fields[] = [
                                'name' => (string) $name . ' (' . (Language::getIsoById((int) $idLang) ?: (string) $idLang) . ')',
                                'from' => self::shownValue($from[$idLang] ?? null),
                                'to' => self::shownValue($to[$idLang] ?? null),
                            ];
                        }
                    }
                    continue;
                }
                $fields[] = ['name' => (string) $name, 'from' => self::shownValue($from), 'to' => self::shownValue($to)];
            }
            if ((string) $line['action'] !== SomcpHistory::UPDATED) {
                $deleted = (string) $line['action'] === SomcpHistory::DELETED;
                $state = (array) ($deleted ? ($kept[$i]['before'] ?? []) : ($kept[$i]['after'] ?? []));
                if (isset($line['file'])) {
                    // A file is its path and its size for whoever reads the
                    // window: its fingerprint and how its copy is kept are
                    // the history's own business.
                    $state = array_intersect_key($state, ['size' => true]);
                }
                foreach ($state as $name => $value) {
                    $shown = self::shownValue($value);
                    if ($shown !== '' && $shown !== '[]' && $shown !== '{}') {
                        $fields[] = ['name' => (string) $name, 'from' => $deleted ? $shown : '', 'to' => $deleted ? '' : $shown];
                    }
                }
            }
            $changes[] = [
                'what' => (string) ($line['object'] ?? $line['row_of'] ?? $line['file'] ?? $line['statement'] ?? ''),
                'id' => isset($line['object']) ? (string) $line['id'] : self::shownKey((array) ($line['key'] ?? [])),
                'name' => (string) ($line['name'] ?? ''),
                'action' => (string) $line['action'] === SomcpHistory::ADDED
                    ? $this->trans('Added', [], 'Modules.Somcp.Admin')
                    : ((string) $line['action'] === SomcpHistory::DELETED
                        ? $this->trans('Deleted', [], 'Modules.Somcp.Admin')
                        : $this->trans('Changed', [], 'Modules.Somcp.Admin')),
                'undone' => !empty($line['undone']),
                'undone_at' => (string) ($kept[$i]['undone_at'] ?? ''),
                'reason' => $this->reasonText((string) ($line['cannot_undo_because'] ?? $line['not_kept'] ?? '')),
                // An e-mail that left, a line of the log: no undo takes it back.
                'stays' => isset($line['stays']),
                'fields' => $fields,
            ];
        }

        return [
            'id_call' => (int) $call['id_call'],
            'tool' => (string) $call['tool'],
            'date_add' => (string) $call['date_add'],
            'facts' => $this->callFacts($call, $detail['changes']),
            'changes' => $changes,
            // Undo while the changes are in place, Repeat once they were
            // undone: undoing the undo puts them back. An undo has neither,
            // its buttons are on the call it undid.
            'undo_url' => $detail['can_undo'] && (int) $call['undoes'] === 0
                ? $this->paneUrl('log', ['somcp_undo' => (int) $call['id_call']])
                : '',
            'repeat_url' => $repeat > 0 ? $this->paneUrl('log', ['somcp_undo' => $repeat]) : '',
        ];
    }

    /**
     * What the journal knows of a call, line by line, for its preview.
     *
     * @param array<string, mixed> $call
     * @param array<int, array<string, mixed>> $changes
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function callFacts(array $call, array $changes): array
    {
        $tool = SomcpToolRegistry::getInstance()->get((string) $call['tool']);
        $employee = new Employee((int) $call['id_employee']);
        $client = (int) $call['id_client'] > 0 ? SomcpOAuthClient::findById((int) $call['id_client']) : null;
        $shop = new Shop((int) $call['id_shop']);
        // An object told by its rows is not counted beside them, as in the list.
        $changes = array_filter($changes, static function (array $line): bool {
            return empty($line['with_rows']);
        });
        $undone = count(array_filter($changes, static function (array $line): bool {
            return !empty($line['undone']);
        }));
        $facts = [
            [$this->trans('Call', [], 'Modules.Somcp.Admin'), '#' . (int) $call['id_call']],
            [$this->trans('Tool', [], 'Modules.Somcp.Admin'), ($tool !== null ? (string) ($tool->describe()['title'] ?? '') . ' - ' : '') . (string) $call['tool']],
            [$this->trans('Date', [], 'Modules.Somcp.Admin'), (string) $call['date_add']],
            [$this->trans('Employee', [], 'Modules.Somcp.Admin'), Validate::isLoadedObject($employee)
                ? trim($employee->firstname . ' ' . $employee->lastname) . ' (#' . (int) $employee->id . ')'
                : '#' . (int) $call['id_employee']],
            [$this->trans('Application', [], 'Modules.Somcp.Admin'), is_array($client)
                ? trim((string) ($client['client_name'] ?? '') . ' ' . (string) ($client['client_id'] ?? ''))
                : $this->trans('Back office', [], 'Modules.Somcp.Admin')],
            [$this->trans('Shop', [], 'Modules.Somcp.Admin'), Validate::isLoadedObject($shop) ? (string) $shop->name . ' (#' . (int) $shop->id . ')' : '#' . (int) $call['id_shop']],
            [$this->trans('Result', [], 'Modules.Somcp.Admin'), (string) $call['outcome'] === SomcpHistory::OUTCOME_ERROR
                ? $this->trans('The tool answered an error', [], 'Modules.Somcp.Admin')
                : $this->trans('Done', [], 'Modules.Somcp.Admin')],
            [$this->trans('Duration', [], 'Modules.Somcp.Admin'), (int) $call['duration_ms'] . ' ms'],
            [$this->trans('Changes', [], 'Modules.Somcp.Admin'), $this->trans('%count% kept, %undone% undone', ['%count%' => count($changes), '%undone%' => $undone], 'Modules.Somcp.Admin')],
        ];
        if ((int) $call['undoes'] > 0) {
            $facts[] = [$this->trans('Undoes', [], 'Modules.Somcp.Admin'), '#' . (int) $call['undoes']];
        }
        $lines = [];
        foreach ($facts as $fact) {
            $lines[] = ['label' => $fact[0], 'value' => $fact[1]];
        }

        return $lines;
    }

    /**
     * The key of a row as a merchant reads it: its columns and their values.
     *
     * @param array<string, mixed> $key
     */
    private static function shownKey(array $key): string
    {
        $parts = [];
        foreach ($key as $column => $value) {
            $parts[] = $column . ' ' . ($value === null ? 'NULL' : (string) $value);
        }

        return implode(', ', $parts);
    }

    /**
     * A value of the history as one line of text.
     *
     * @param mixed $value
     */
    private static function shownValue($value): string
    {
        if ($value === null) {
            return '';
        }

        return Tools::substr(is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 300);
    }

    /**
     * A reason an undo is refused, in the language of the employee. The tool
     * gives it in English, for the assistant; the page swaps each sentence it
     * knows and leaves the names (a table, a file, a field) as they are. A
     * sentence it does not know stays as the tool wrote it.
     */
    private function reasonText(string $reason): string
    {
        if ($reason === '') {
            return '';
        }
        $domain = 'Modules.Somcp.Admin';
        $megabytes = static function (int $bytes): string {
            return (string) (int) ($bytes / 1048576);
        };
        $known = [
            'already undone' => $this->trans('already undone', [], 'Modules.Somcp.Admin'),
            'this kind of object is no longer known to the shop' => $this->trans('this kind of object is no longer known to the shop', [], 'Modules.Somcp.Admin'),
            'an object with this identifier exists again' => $this->trans('an object with this identifier exists again', [], 'Modules.Somcp.Admin'),
            'its values were not kept' => $this->trans('its values were not kept', [], 'Modules.Somcp.Admin'),
            'the rows it was made of were not kept' => $this->trans('the rows it was made of were not kept', [], 'Modules.Somcp.Admin'),
            'it no longer exists' => $this->trans('it no longer exists', [], 'Modules.Somcp.Admin'),
            'changed since' => $this->trans('changed since', [], 'Modules.Somcp.Admin'),
            'its table has no key to find it again by' => $this->trans('its table has no key to find it again by', [], 'Modules.Somcp.Admin'),
            'a row with this key exists again' => $this->trans('a row with this key exists again', [], 'Modules.Somcp.Admin'),
            'it held a value the history never keeps' => $this->trans('it held a value the history never keeps', [], 'Modules.Somcp.Admin'),
            'its copy is no longer kept' => $this->trans('its copy is no longer kept', [], 'Modules.Somcp.Admin'),
            'no copy of it' => $this->trans('no copy of it', [], 'Modules.Somcp.Admin'),
            'its copy could not be stored' => $this->trans('its copy could not be stored', [], 'Modules.Somcp.Admin'),
            'it holds the keys of the shop' => $this->trans('it holds the keys of the shop', [], 'Modules.Somcp.Admin'),
            'it could not be read' => $this->trans('it could not be read', [], 'Modules.Somcp.Admin'),
            'it could not be copied' => $this->trans('it could not be copied', [], 'Modules.Somcp.Admin'),
            'a statement the history saw without its rows, and cannot put back' => $this->trans('a statement the history saw without its rows, and cannot put back', [], 'Modules.Somcp.Admin'),
            ': not kept - ' => ': ' . $this->trans('not kept', [], $domain) . ' - ',
            SomcpRows::NOT_KEPT => $this->trans('the call changed more than the history keeps for one call: what it wrote past that was not kept, and an undo does not put it back. Put it back by hand or from a backup', [], $domain),
            'larger than ' . $megabytes(SomcpFiles::MAX_COPY) . ' MB' => $this->trans('larger than %size% MB', ['%size%' => $megabytes(SomcpFiles::MAX_COPY)], $domain),
            'the call touched more than ' . SomcpFiles::MAX_FILES . ' files' => $this->trans('the call touched more than %count% files', ['%count%' => (string) SomcpFiles::MAX_FILES], $domain),
            'the call touched more than ' . $megabytes(SomcpFiles::MAX_COPIES) . ' MB of files' => $this->trans(
                'the call touched more than %size% MB of files',
                ['%size%' => $megabytes(SomcpFiles::MAX_COPIES)],
                $domain
            ),
        ];
        foreach (['row of ' => $this->trans('row of', [], $domain), 'file ' => $this->trans('file', [], $domain)] as $start => $word) {
            if (strpos($reason, $start) === 0) {
                $reason = $word . ' ' . substr($reason, strlen($start));
                break;
            }
        }

        return strtr($reason, $known);
    }

    /**
     * Undoes a call from the log page, through the tool an assistant uses:
     * the same checks, the same line in the history, the same way back.
     */
    private function undoFromLog(int $idCall): void
    {
        $call = SomcpHistory::inContext($idCall);
        $tool = SomcpToolRegistry::getInstance()->get('somcp_undo_call');
        if ($call === null || $tool === null) {
            $this->flash($this->trans('This call is no longer in the history.', [], 'Modules.Somcp.Admin'), true);
            $this->redirectToSelf();

            return;
        }
        $idEmployee = (int) $this->context->employee->id;
        $idShop = (int) $call['id_shop'];
        $arguments = ['id_call' => $idCall];
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => $idShop,
            'id_employee' => $idEmployee,
            'id_lang' => (int) $this->context->employee->id_lang,
            'id_client' => 0,
            'scopes' => SomcpScope::toString(SomcpScope::grantableFor($idEmployee, $idShop, true)),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        if (empty($result['isError'])) {
            $this->flash((int) $call['undoes'] > 0
                ? $this->trans('The change is in place again.', [], 'Modules.Somcp.Admin')
                : $this->trans('The call has been undone.', [], 'Modules.Somcp.Admin'));
            // Back on the call: its lines say they are undone.
            $this->redirectToSelf((int) $call['undoes'] > 0 ? ['somcp_call' => (int) $call['undoes']] : ['somcp_call' => $idCall]);

            return;
        }
        // Why, as the tool says it, is on the preview of the call.
        $this->flash($this->trans('This call could not be undone. The preview says why.', [], 'Modules.Somcp.Admin'), true);
        $this->redirectToSelf(['somcp_call' => $idCall]);
    }

    /**
     * Stores a message for the page that follows the redirect.
     *
     * @param string $message
     */
    private function flash(string $message, bool $isError = false): void
    {
        // The employee cookie is capped at 4096 bytes, so a long message is cut
        // rather than left to break the whole cookie. A leading E or S carries
        // the kind across the redirect, so a failure lands in a red banner
        // rather than the green one every message used to get.
        // Through the magic accessor explicitly: the key is the module's own,
        // so it is not declared on Cookie and static analysis rightly says so.
        $this->context->cookie->__set(self::FLASH_KEY, ($isError ? 'E' : 'S') . Tools::substr($message, 0, 500));
        $this->context->cookie->write();
    }

    /**
     * Reads and clears the message left before the redirect.
     */
    private function readFlash(): void
    {
        $stored = (string) $this->context->cookie->__get(self::FLASH_KEY);
        if ($stored !== '') {
            $message = Tools::substr($stored, 1);
            if (Tools::substr($stored, 0, 1) === 'E') {
                $this->pageErrors[] = $message;
            } else {
                $this->confirmations[] = $message;
            }
            $this->context->cookie->__unset(self::FLASH_KEY);
            $this->context->cookie->write();
        }
    }

    /**
     * @param array<string, int|string> $extra extra query parameters
     *
     * @return string
     */
    private function selfUrl(array $extra = []): string
    {
        return $this->paneUrl($this->settingsPane, $extra);
    }

    /**
     * The detail of a call in the Security log: how many changes it made.
     * One change has its own sentence: "1 changes" read wrong in every
     * language of the module.
     */
    private function countedChanges(int $changes, bool $undone): string
    {
        if ($changes === 1) {
            return $undone
                ? $this->trans('1 change, undone', [], 'Modules.Somcp.Admin')
                : $this->trans('1 change', [], 'Modules.Somcp.Admin');
        }

        return $undone
            ? $this->trans('%count% changes, undone', ['%count%' => $changes], 'Modules.Somcp.Admin')
            : $this->trans('%count% changes', ['%count%' => $changes], 'Modules.Somcp.Admin');
    }

    /**
     * The address of a settings page, or of the cards.
     *
     * One address for every page: the menu item, with the page asked for.
     * The settings open on its cards, and a page is a card followed.
     *
     * @param string $pane a key of settingsPages(), or HOME_PANE for the cards
     * @param array<string, int|string> $extra extra query parameters
     *
     * @return string
     */
    private function paneUrl(string $pane, array $extra = []): string
    {
        if ($pane !== self::HOME_PANE) {
            $extra = array_merge(['somcp_pane' => $pane], $extra);
        }
        if (Tab::getIdFromClassName(self::SETTINGS_ITEM)) {
            return $this->context->link->getAdminLink(self::SETTINGS_ITEM, true, [], $extra);
        }

        // The item is missing: the settings are drawn by the Configure page.
        return $this->context->link->getAdminLink('AdminModules', true, [], array_merge([
            'configure' => $this->name,
            'tab_module' => $this->tab,
            'module_name' => $this->name,
        ], $extra));
    }

    /**
     * Sends the browser back to the settings page after a form was handled, so
     * that reloading does not repeat the action.
     *
     * @param array<string, int|string> $extra parameters to carry over
     */
    private function redirectToSelf(array $extra = []): void
    {
        SomcpHttp::redirect($this->selfUrl($extra));
    }

    /**
     * Brings the module tables to what install.sql describes.
     *
     * Missing tables are created, then every column and plain key install.sql
     * names that a table lacks is added. install.sql is the one description
     * of the schema: a new column goes there and nowhere else, and every
     * upgrade script calls this, so a shop reaches the current schema whatever
     * version - or pre-release copy - it comes from, and whichever upgrade
     * steps it skipped. A column is added without AFTER: its position changes
     * nothing, and placing it after another made the upgrade fail on a shop
     * that lacked that other one.
     *
     * Primary and unique keys are left to the upgrade scripts: adding one can
     * fail on rows already there, which only a script that knows the data can
     * settle first.
     *
     * @return bool
     */
    public function installDatabase(): bool
    {
        return $this->runSqlFile('install.sql') && $this->addMissingColumns();
    }

    /**
     * Adds to each existing table the columns and plain keys install.sql
     * names and the table lacks.
     *
     * @return bool
     */
    private function addMissingColumns(): bool
    {
        $db = Db::getInstance();
        foreach ($this->sqlStatements('install.sql') as $statement) {
            if (!preg_match('/^CREATE TABLE IF NOT EXISTS `(\w+)` \((.*)\)[^)]*$/s', $statement, $table)) {
                continue;
            }
            $present = $db->executeS('SHOW COLUMNS FROM `' . bqSQL($table[1]) . '`');
            $keys = $db->executeS('SHOW INDEX FROM `' . bqSQL($table[1]) . '`');
            if (!is_array($present) || !is_array($keys)) {
                return false;
            }
            // MySQL compares column and key names without case.
            $columns = array_map('strtolower', array_column($present, 'Field'));
            $indexes = array_map('strtolower', array_column($keys, 'Key_name'));
            foreach (preg_split('/\R/', $table[2]) ?: [] as $line) {
                $line = rtrim(trim($line), ',');
                if (preg_match('/^`(\w+)`\s+(.+)$/', $line, $column)) {
                    // An AUTO_INCREMENT column is the primary key, which a
                    // table cannot have been created without.
                    if (in_array(strtolower($column[1]), $columns, true) || stripos($column[2], 'AUTO_INCREMENT') !== false) {
                        continue;
                    }
                    if (!$db->execute('ALTER TABLE `' . bqSQL($table[1]) . '` ADD ' . $line)) {
                        return false;
                    }
                } elseif (preg_match('/^KEY `(\w+)`/', $line, $key) && !in_array(strtolower($key[1]), $indexes, true)) {
                    if (!$db->execute('ALTER TABLE `' . bqSQL($table[1]) . '` ADD ' . $line)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    private function uninstallDatabase(): bool
    {
        return $this->runSqlFile('uninstall.sql');
    }

    /**
     * Runs one of the module SQL files, statement by statement.
     *
     * @param string $file
     *
     * @return bool
     */
    private function runSqlFile(string $file): bool
    {
        $path = _PS_MODULE_DIR_ . 'somcp/sql/' . $file;
        if (!file_exists($path)) {
            return false;
        }

        foreach ($this->sqlStatements($file) as $statement) {
            if (!Db::getInstance()->execute($statement)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The statements of one of the module SQL files, with the shop's prefix
     * and engine.
     *
     * @param string $file
     *
     * @return array<int, string>
     */
    private function sqlStatements(string $file): array
    {
        $path = _PS_MODULE_DIR_ . 'somcp/sql/' . $file;
        if (!file_exists($path)) {
            return [];
        }

        $sql = (string) Tools::file_get_contents($path);
        $sql = str_replace(['PREFIX_', 'ENGINE=InnoDB'], [_DB_PREFIX_, 'ENGINE=' . _MYSQL_ENGINE_], $sql);

        // Comment lines are stripped before the file is split: a statement
        // introduced by a comment would otherwise be dropped whole.
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);

        // array_filter drops the empty pieces left by the split.
        return array_values(array_filter(array_map('trim', explode(';', $sql))));
    }

    /**
     * The back office pages reached from outside the menu.
     *
     * The deposit screen, where a file is handed to an assistant, and the page
     * the chat of the built-in assistant talks to. Neither belongs in the menu -
     * nobody opens them on purpose - but both need a tab, because a controller
     * without one has no security token and PrestaShop refuses the page. The
     * consent screen used to be one of them; it is now the shop front's
     * authorization page, and upgrade-1.3.0 removes its tab.
     *
     * A method rather than a class constant, and that is not a style choice.
     * PrestaShop reflects on this class to validate the module, and
     * ReflectionClass::getConstants() evaluates every constant at once -
     * including one naming a class that bootClasses() has not loaded yet. The
     * module then fails to install with "Class SomcpBackOffice not found".
     * Do not turn this back into a constant.
     *
     * @return array<int, string>
     */
    private static function hiddenTabs(): array
    {
        return [
            SomcpBackOffice::UPLOAD_CONTROLLER,
            SomcpBackOffice::DOWNLOAD_CONTROLLER,
            SomcpBackOffice::ASSISTANT_CONTROLLER,
        ];
    }

    /**
     * Installs the hidden tabs the module's own pages need.
     *
     * @return bool
     */
    public function installTabs(): bool
    {
        foreach (self::hiddenTabs() as $controller) {
            if (Tab::getIdFromClassName($controller)) {
                continue;
            }

            $tab = new Tab();
            $tab->class_name = $controller;
            $tab->module = $this->name;
            $tab->active = true;
            // -1 keeps it out of the menu while leaving it reachable.
            $tab->id_parent = -1;
            $tab->name = [];
            foreach (Language::getLanguages(false) as $language) {
                $tab->name[(int) $language['id_lang']] = 'O\'So MCP Server';
            }

            if (!$tab->add()) {
                return false;
            }
        }

        return $this->installSettingsTabs();
    }

    /**
     * The settings pages and the menu item above them.
     *
     * One item, MCP server, under Shop Parameters right after General: a
     * setting of the shop among the others rather than an entry of its own
     * in the side menu. It opens on one card per page. The pages keep a menu
     * entry each, out of the menu: seven tabs under the page title did not
     * hold on a narrow screen, and an entry under the item is what makes
     * PrestaShop draw one.
     *
     * Every tab is put where it belongs whether it is new or not, so a shop
     * that got the pages from an earlier development build, under Modules or
     * under an entry of their own, has them moved rather than left there. The
     * labels live in ps_tab_lang, where trans() never runs, so each language
     * gets its own from the module catalogues.
     *
     * @return bool
     */
    private function installSettingsTabs(): bool
    {
        $shopParameters = (int) Tab::getIdFromClassName('ShopParameters');

        $idItem = $this->placeTab(self::SETTINGS_ITEM, $shopParameters > 0 ? $shopParameters : -1, 'MCP server', '');
        if ($idItem <= 0) {
            return false;
        }
        $this->placeAfter($idItem, 'AdminParentPreferences');

        // Out of the menu, still reachable: the pages are opened from the
        // cards of the item, and PrestaShop draws no tab under the title.
        foreach (self::settingsPages() as [$controller, $label]) {
            if ($this->placeTab($controller, -1, $label, '') <= 0) {
                return false;
            }
        }

        // Only once the item has left it: deleting a tab leaves its children
        // pointing at nothing.
        $idLegacy = (int) Tab::getIdFromClassName(self::LEGACY_PARENT);
        if ($idLegacy > 0) {
            (new Tab($idLegacy))->delete();
        }
        // A page merged into another keeps no entry: Team > Permissions would
        // list it, and opening it would find no controller.
        foreach (self::RETIRED_PAGES as [$controller]) {
            $idRetired = (int) Tab::getIdFromClassName($controller);
            if ($idRetired > 0) {
                (new Tab($idRetired))->delete();
            }
        }

        return true;
    }

    /**
     * Moves a tab right after a sibling, General for the MCP server item.
     *
     * Done with PrestaShop's own method, which shifts the tabs in between, so
     * the positions stay a clean run. Left where it is when the sibling is not
     * under the same parent, as on a shop that reorganised its menu.
     *
     * @param int $idTab
     * @param string $sibling class name of the tab to follow
     */
    private function placeAfter(int $idTab, string $sibling): void
    {
        $tab = new Tab($idTab);
        $idSibling = (int) Tab::getIdFromClassName($sibling);
        if ($idSibling <= 0) {
            return;
        }

        $before = new Tab($idSibling);
        if ((int) $before->id_parent !== (int) $tab->id_parent) {
            return;
        }

        // Once the item leaves its place the tabs after it move up by one,
        // so the target is the sibling's own place when the item comes from
        // behind it, and the one after when it comes from in front.
        $target = (int) $tab->position > (int) $before->position
            ? (int) $before->position + 1
            : (int) $before->position;
        if ((int) $tab->position !== $target) {
            $tab->updatePosition((int) $tab->position < $target, $target);
        }
    }

    /**
     * Creates a tab of the module, or moves an existing one under the given
     * parent.
     *
     * @param string $controller the tab class name
     * @param int $idParent
     * @param string|null $label English label, translated per language; null
     *                           for the module name, which is not translated
     * @param string $icon material icon of a main menu entry, or ''
     *
     * @return int the tab id, 0 on failure
     */
    private function placeTab(string $controller, int $idParent, ?string $label, string $icon): int
    {
        $idTab = (int) Tab::getIdFromClassName($controller);
        if ($idTab > 0) {
            $tab = new Tab($idTab);
            if ((int) $tab->id_parent !== $idParent || (string) $tab->icon !== $icon) {
                $tab->id_parent = $idParent;
                $tab->icon = $icon;
                if (!$tab->update()) {
                    return 0;
                }
            }

            return $idTab;
        }

        $tab = new Tab();
        $tab->class_name = $controller;
        $tab->module = $this->name;
        $tab->active = true;
        $tab->id_parent = $idParent;
        $tab->icon = $icon;
        $tab->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = $label === null
                ? $this->displayName
                : self::catalogueLabel($label, (string) $language['locale']);
        }

        return $tab->add() ? (int) $tab->id : 0;
    }

    /**
     * A label in the given locale, read from the module's own catalogue.
     *
     * Read from the file rather than asked of the translator: the translator
     * only has the catalogue of the language the page is in, and the tab of
     * every other language would be written in English.
     *
     * @param string $source the English label
     * @param string $locale e.g. fr-FR
     *
     * @return string
     */
    private static function catalogueLabel(string $source, string $locale): string
    {
        $file = _PS_MODULE_DIR_ . 'somcp/translations/' . basename($locale) . '/ModulesSomcpAdmin.' . basename($locale) . '.xlf';
        if (!is_file($file)) {
            return $source;
        }

        $xml = @simplexml_load_file($file);
        if ($xml === false) {
            return $source;
        }

        foreach ($xml->xpath('//*[local-name()="trans-unit"]') ?: [] as $unit) {
            $children = $unit->children('urn:oasis:names:tc:xliff:document:1.2');
            if ((string) $children->source === $source && trim((string) $children->target) !== '') {
                return (string) $children->target;
            }
        }

        return $source;
    }

    /**
     * @return bool
     */
    private function uninstallTabs(): bool
    {
        $removed = true;

        // The pages before their menu item, so none is left orphaned.
        $controllers = array_merge(
            array_column(self::settingsPages(), 0),
            array_column(self::RETIRED_PAGES, 0),
            [self::SETTINGS_ITEM, self::LEGACY_PARENT],
            self::hiddenTabs()
        );

        foreach ($controllers as $controller) {
            $idTab = (int) Tab::getIdFromClassName($controller);
            if ($idTab <= 0) {
                continue;
            }

            try {
                $tab = new Tab($idTab);
                $removed = (bool) $tab->delete() && $removed;
            } catch (Throwable $e) {
                // Best effort, and the loop carries on: a tab that refuses to go
                // must not leave the next one behind as well, nor block the rest
                // of the uninstall - the merchant would be left with a
                // half-removed module.
                $removed = false;
            }
        }

        return $removed;
    }

    /**
     * Creates the hooks other modules use to publish their own MCP tools and
     * prompts, and to give a product its buttons in the chat of the shop.
     * Public for the upgrade scripts, a shop updated in place having no new
     * install.
     *
     * A hook a module dispatches has to exist in the shop before another module
     * can attach to it from its own settings, so it is declared here rather
     * than left to appear by accident.
     */
    public function declareToolHook(): void
    {
        self::declareHook(SomcpToolRegistry::HOOK_REGISTER, 'Register MCP tools',
            'Lets a module publish its own tools to O\'So MCP Server.');
        self::declareHook(SomcpPromptRegistry::HOOK_REGISTER, 'Register MCP prompts',
            'Lets a module publish its own prompts to O\'So MCP Server.');
        self::declareHook(SomcpChatbot::HOOK_CARD_BUTTONS, 'Buttons of a product card of the chatbot',
            'Lets a module choose the buttons of a product in the chat of the shop.');
        self::declareHook(SomcpChatbotModules::HOOK_TOOLS, 'Tools of the chatbot of the shop',
            'Lets a module give the chatbot tools of its own.');
        self::declareHook(SomcpChatbotModules::HOOK_BLOCKS, 'Blocks of a product card of the chatbot',
            'Lets a module add texts, pictures, links and forms to a product in the chat of the shop.');
        self::declareHook(SomcpChatbotModules::HOOK_SUBMIT, 'Form of a product card of the chatbot',
            'Hands a module what a customer sent with its form in the chat of the shop.');
    }

    /**
     * Creates one of the hooks other modules attach to.
     *
     * A hook a module dispatches has to exist in the shop before another
     * module can attach to it from its own install, so all are declared
     * here rather than left to appear by accident.
     *
     * @param string $name
     * @param string $title
     * @param string $description
     */
    /**
     * Takes back the hooks install() created, when nothing else needs them.
     *
     * parent::uninstall() unregisters this module from the hooks it listens
     * to. It knows nothing of those this module declares for other modules to
     * attach to, so they stayed in the hook table after the module
     * that created them was gone.
     *
     * A hook another module is still attached to is left alone: deleting it
     * takes that module's registration with it, and the module would come
     * back from its own reinstall with nothing listening. A hook in use is
     * not a leftover.
     */
    private function undeclareToolHook(): void
    {
        self::undeclareHook(SomcpToolRegistry::HOOK_REGISTER);
        self::undeclareHook(SomcpPromptRegistry::HOOK_REGISTER);
        self::undeclareHook(SomcpChatbot::HOOK_CARD_BUTTONS);
        self::undeclareHook(SomcpChatbotModules::HOOK_TOOLS);
        self::undeclareHook(SomcpChatbotModules::HOOK_BLOCKS);
        self::undeclareHook(SomcpChatbotModules::HOOK_SUBMIT);
    }

    /**
     * @param string $name
     */
    private static function undeclareHook(string $name): void
    {
        $idHook = (int) Hook::getIdByName($name);
        if ($idHook <= 0) {
            return;
        }

        $attached = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module` WHERE `id_hook` = ' . $idHook
        );
        if ($attached > 0) {
            return;
        }

        try {
            $hook = new Hook($idHook);
            if (Validate::isLoadedObject($hook)) {
                $hook->delete();
            }
        } catch (Throwable $e) {
            // Best effort, like the tabs above: a row that refuses to go is a
            // stray row, not a reason to stop an uninstall halfway through.
        }
    }

    private static function declareHook(string $name, string $title, string $description): void
    {
        if (Hook::getIdByName($name)) {
            return;
        }

        try {
            $hook = new Hook();
            $hook->name = $name;
            $hook->title = $title;
            $hook->description = $description;
            $hook->position = false;
            $hook->active = true;
            $hook->add();
        } catch (Throwable $e) {
            // The module still serves its own tools and prompts without it;
            // only the extension point is missing, and a later install can
            // add it.
        }
    }
}

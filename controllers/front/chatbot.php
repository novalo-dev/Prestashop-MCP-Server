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
 * The address the chat bubble of the storefront calls: it opens the
 * conversation of a customer or of a visitor, keeps what he writes and gives
 * back the messages. JSON only, never cached.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpChatbotModuleFrontController extends ModuleFrontController
{
    /** @var string The cookie a visitor is known by: only its hash is stored. */
    private const COOKIE = 'chat_session';

    /** @var int Bytes of randomness of that cookie. */
    private const COOKIE_BYTES = 32;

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
     * While the chatbot is off for the shop, the address is one the shop does
     * not know, as any other address of the module nobody may use. It has to
     * happen before the parent init (see SomcpHttp::notFoundPage()).
     */
    public function init()
    {
        Somcp::bootClasses();

        $idShop = Somcp::currentShopId();
        if (!SomcpChatbot::settings($idShop)['on']) {
            SomcpHttp::notFoundPage();
        }

        parent::init();
    }

    /**
     * Answers the action asked and stops the script.
     */
    public function initContent()
    {
        $action = (string) Tools::getValue('action', '');
        $post = Tools::strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
        if (!$post && $action !== 'challenge') {
            $this->answer(['error' => 'failed'], 405);
        }

        // A customer group the merchant keeps the chat from: its page loads
        // no bubble, and the address answers none of its calls either.
        if (!SomcpChatbot::offeredTo(Somcp::currentShopId(), $this->customerId())) {
            $this->answer(['error' => 'failed'], 403);
        }

        try {
            $this->follow();
            if ($action === 'challenge') {
                $this->answer((array) json_decode(SomcpGuard::challenge(), true));
            } elseif ($action === 'open') {
                $this->open();
            } elseif ($action === 'send') {
                $this->send();
            } elseif ($action === 'again') {
                $this->again();
            } elseif ($action === 'poll') {
                $this->poll();
            } elseif ($action === 'requests') {
                $this->answer(['requests' => SomcpChatbot::requests(Somcp::currentShopId(), $this->customerId(), $this->sessionHash())]);
            } elseif ($action === 'new') {
                $this->startRequest();
            } elseif ($action === 'customize') {
                $this->customize();
            } elseif ($action === 'module') {
                $this->module();
            }
            $this->answer(['error' => 'failed'], 400);
        } catch (Throwable $e) {
            // The cause stays in the shop's journal; the bubble only learns
            // that it failed and says so in its own words.
            SomcpLogger::log('chatbot_failed', SomcpLogger::OUTCOME_FAILURE, get_class($e) . ': ' . $e->getMessage());
            $this->answer(['error' => 'failed'], 500);
        }
    }

    /**
     * Finds the conversation of the customer or of the cookie, or starts one
     * once the robot check is solved: an existing conversation was already
     * paid for with one.
     */
    private function open(): void
    {
        SomcpChatbot::purgeIfDue();

        $idShop = Somcp::currentShopId();
        $idCustomer = $this->customerId();
        $idConversation = $this->conversation();
        if ($idConversation === 0) {
            // Counted for a conversation about to be made only. The bubble
            // reads the one it has on every page of the shop, and a customer
            // goes from one of his requests to another: counted too, a
            // visit of twenty pages ended on an error.
            if (!SomcpGuard::allow('chatbot_open')) {
                $this->answer(['error' => 'busy'], 429);
            }
            if (!SomcpGuard::solved((string) Tools::getValue('altcha', ''))) {
                $this->answer(['error' => 'failed'], 403);
            }
            $idConversation = $this->startOne($idShop, $idCustomer);
        }

        $this->opened($idConversation);
    }

    /**
     * Writes a conversation, and gives a visitor the cookie it is found by.
     *
     * @return int the new id_conversation
     */
    private function startOne(int $idShop, int $idCustomer): int
    {
        $sessionHash = '';
        if ($idCustomer === 0) {
            $cookie = SomcpRandom::token(self::COOKIE_BYTES);
            $sessionHash = SomcpRandom::hash($cookie);
            $this->cookie($cookie);
        }
        $idConversation = SomcpChatbot::startConversation($idShop, $idCustomer, $sessionHash, (int) $this->context->language->id);
        if ($idConversation === 0) {
            throw new RuntimeException('The conversation could not be written.');
        }

        return $idConversation;
    }

    /**
     * A new request: a conversation of its own, read as an opened one is. A
     * visitor keeps his cookie, so he finds the one before in his list and
     * his limit of tokens still counts both; he solves the robot check
     * again, as for his first one. One he wrote nothing in is given back.
     * Only for a group the merchant gave several requests to: the bubble of
     * the others has no button for it, and the address refuses them too.
     */
    private function startRequest(): void
    {
        if (!SomcpGuard::allow('chatbot_open')) {
            $this->answer(['error' => 'busy'], 429);
        }
        $idShop = Somcp::currentShopId();
        $idCustomer = $this->customerId();
        if (!SomcpChatbot::mayHaveMany($idShop, $idCustomer)) {
            $this->answer(['error' => 'failed'], 400);
        }
        $sessionHash = $idCustomer === 0 ? $this->sessionHash() : '';
        $idLast = SomcpChatbot::conversationOf($idShop, $idCustomer, $sessionHash);
        if ($idCustomer === 0 && ($idLast === 0 || SomcpChatbot::messages($idLast, 0, 1) !== [])
            && !SomcpGuard::solved((string) Tools::getValue('altcha', ''))) {
            $this->answer(['error' => 'failed'], 403);
        }
        // A cookie that opens nothing here is not one the shop gave: the
        // visitor gets one of its own.
        $idConversation = $idCustomer === 0 && $idLast === 0
            ? $this->startOne($idShop, 0)
            : SomcpChatbot::newRequest($idShop, $idCustomer, (int) $this->context->language->id, $sessionHash);
        if ($idConversation === 0) {
            $this->answer(['error' => 'failed'], 400);
        }

        $this->opened($idConversation);
    }

    /**
     * What the bubble reads of a conversation it opens.
     *
     * @return never
     */
    private function opened(int $idConversation): void
    {
        $idShop = Somcp::currentShopId();
        $idCustomer = $this->customerId();
        $this->copyTeamAnswers($idConversation);

        // His own welcome, for a signed-in customer: in the merchant's words
        // or, without any, in the module's and the language of the request.
        $hello = SomcpChatbot::hello($idShop, $idCustomer, (int) $this->context->language->id);
        if ($hello !== null && $hello['title'] === '') {
            $hello['title'] = $this->trans('Hello %firstname%! How can I help you?', ['%firstname%' => $hello['firstname']], 'Modules.Somcp.Admin');
        }

        $settings = SomcpChatbot::settings($idShop);
        $many = SomcpChatbot::mayHaveMany($idShop, $idCustomer);
        // How many he has decides whether there is a list to open. One is
        // enough for who may start another; with one request alone, the list
        // only serves whoever has older ones, whose answers he still reads.
        $had = count(SomcpChatbot::requests($idShop, $idCustomer, $this->sessionHash()));
        $this->answer([
            'id_conversation' => $idConversation,
            'name' => $settings['name'],
            'privacy_url' => SomcpChatbot::privacyUrl($idShop, (int) $this->context->language->id),
            'hello' => $hello === null ? null : ['title' => $hello['title'], 'text' => $hello['text']],
            'messages' => SomcpChatbot::messages($idConversation, 0),
            'requests' => $many ? $had > 0 : $had > 1,
            'many' => $many,
        ]);
    }

    /**
     * Asks again for the answer to the last message of the customer, which
     * the conversation already keeps: tried again from the bubble after an
     * answer that did not come, the message is not written twice. With an
     * answer already given, SomcpChatbot::answer() finds no message of the
     * customer to answer and says failed.
     */
    private function again(): void
    {
        if (!SomcpGuard::allow('chatbot_send')) {
            $this->answer(['error' => 'busy'], 429);
        }
        $conversation = SomcpChatbot::conversation($this->conversation());
        if ($conversation === null) {
            $this->answer(['error' => 'failed'], 400);
        }

        $this->answer(SomcpChatbot::answer($conversation, false, $this->zone(), SomcpChatbotPage::sent()));
    }

    /**
     * Keeps what the customer wrote in his conversation, then the answer of
     * the chatbot. When none comes, the message stays kept and the bubble
     * learns why: limit (a monthly cap reached), failed, or team - the team
     * of the shop has the conversation and received the message.
     */
    private function send(): void
    {
        if (!SomcpGuard::allow('chatbot_send')) {
            $this->answer(['error' => 'busy'], 429);
        }
        $idConversation = $this->conversation();
        $text = trim((string) Tools::getValue('text', ''));
        if ($idConversation === 0 || $text === '' || Tools::strlen($text) > SomcpChatbot::MESSAGE_MAX) {
            $this->answer(['error' => 'failed'], 400);
        }
        $conversation = SomcpChatbot::conversation($idConversation);
        if ($conversation !== null) {
            $idConversation = SomcpChatbot::roomFor($conversation);
            $conversation = SomcpChatbot::conversation($idConversation);
        }
        if ($conversation === null) {
            throw new RuntimeException('The conversation could not be read.');
        }
        $message = SomcpChatbot::addMessage($idConversation, 'customer', $text);
        if ($message === null) {
            throw new RuntimeException('The message could not be written.');
        }

        // What the team answered since the last call decides who answers now.
        SomcpChatbot::merchantAnswers($conversation);
        $passed = SomcpChatbot::relay($conversation) !== '' && SomcpChatbot::forward($conversation, $text);

        // The conversation it was written in, which the bubble follows from
        // then on: see SomcpChatbot::roomFor().
        $this->answer(['id_conversation' => $idConversation, 'message' => $message] + SomcpChatbot::answer($conversation, !$passed, $this->zone(), SomcpChatbotPage::sent()));
    }

    /**
     * What the customer filled in on the card of a product made for him. The
     * card then puts the product in the cart as a page of the shop does,
     * with the number answered here.
     *
     * Only from a conversation, which was paid for with a robot check, and
     * with the token of the page: another site could fill his cart otherwise.
     */
    private function customize(): void
    {
        if (!SomcpGuard::allow('chatbot_customize')) {
            $this->answer(['error' => 'busy'], 429);
        }
        if ($this->conversation() === 0 || !hash_equals((string) Tools::getToken(false), (string) Tools::getValue('token', ''))) {
            $this->answer(['error' => 'failed'], 403);
        }
        $texts = [];
        $given = Tools::getValue('texts', []);
        foreach (is_array($given) ? $given : [] as $id => $text) {
            if (is_string($text)) {
                $texts[(int) $id] = trim($text);
            }
        }
        $files = [];
        $sent = $_FILES['files'] ?? [];
        foreach (is_array($sent['tmp_name'] ?? null) ? $sent['tmp_name'] : [] as $id => $path) {
            if (is_string($path) && $path !== '' && (int) ($sent['error'][$id] ?? 1) === UPLOAD_ERR_OK) {
                $files[(int) $id] = ['name' => (string) $sent['name'][$id], 'type' => (string) $sent['type'][$id], 'tmp_name' => $path, 'error' => 0, 'size' => (int) $sent['size'][$id]];
            }
        }

        $kept = SomcpChatbot::customize((int) Tools::getValue('id_product', 0), $texts, $files);
        $this->answer($kept, isset($kept['error']) ? 400 : 200);
    }

    /**
     * The form of a module on a card, handed to that module: from a
     * conversation and with the token of the page, as customize().
     */
    private function module(): void
    {
        if (!SomcpGuard::allow('chatbot_customize')) {
            $this->answer(['error' => 'busy'], 429);
        }
        $idConversation = $this->conversation();
        if ($idConversation === 0 || !hash_equals((string) Tools::getToken(false), (string) Tools::getValue('token', ''))) {
            $this->answer(['error' => 'failed'], 403);
        }
        $idProduct = (int) Tools::getValue('id_product', 0);
        $idCombination = (int) Tools::getValue('id_product_attribute', 0);
        if (!in_array($idCombination, array_map('intval', array_column(Product::getProductAttributesIds($idProduct), 'id_product_attribute')), true)) {
            $idCombination = 0;
        }
        $values = Tools::getValue('values', []);
        $sent = SomcpChatbotModules::submit((string) Tools::getValue('from', ''), (string) Tools::getValue('code', ''), is_array($values) ? $values : [], [
            'id_product' => $idProduct,
            'id_product_attribute' => $idCombination,
            'id_shop' => (int) Somcp::currentShopId(),
            'id_lang' => (int) $this->context->language->id,
        ], [
            'id_customer' => $this->customerId(),
            'id_cart' => $this->context->cart instanceof Cart ? (int) $this->context->cart->id : 0,
            'id_conversation' => $idConversation,
        ]);
        $this->answer($sent, isset($sent['error']) ? 400 : 200);
    }

    /**
     * The messages of the conversation after the last one the bubble has.
     */
    private function poll(): void
    {
        $idConversation = $this->conversation();
        if ($idConversation === 0) {
            $this->answer(['error' => 'failed'], 400);
        }
        $this->copyTeamAnswers($idConversation);

        $this->answer(['messages' => SomcpChatbot::messages($idConversation, (int) Tools::getValue('after', 0))]);
    }

    /**
     * Brings in what the team answered in Customer Service since the last
     * call, so it comes back with the messages of this one.
     */
    private function copyTeamAnswers(int $idConversation): void
    {
        $conversation = SomcpChatbot::conversation($idConversation);
        if ($conversation !== null) {
            SomcpChatbot::merchantAnswers($conversation);
        }
    }

    /**
     * The conversation of whoever writes: the customer of the shop's own
     * session, or the visitor of the cookie. Never an id from the request,
     * or anyone could read another customer's conversation.
     *
     * @return int 0 when there is none yet
     */
    private function conversation(): int
    {
        // The request he opened in the bubble, when it is his.
        return SomcpChatbot::conversationOf(Somcp::currentShopId(), $this->customerId(), $this->sessionHash(), (int) Tools::getValue('request', 0));
    }

    /**
     * The time zone the browser named with the message: used for that answer
     * and kept nowhere.
     */
    private function zone(): string
    {
        $zone = Tools::getValue('zone', '');

        return is_string($zone) ? $zone : '';
    }

    /**
     * @return string the hash a visitor is known by, empty without a cookie
     */
    private function sessionHash(): string
    {
        $cookie = (string) ($_COOKIE[self::COOKIE] ?? '');

        return preg_match('/^[A-Za-z0-9_-]{43}$/', $cookie) ? SomcpRandom::hash($cookie) : '';
    }

    /**
     * A visitor who signs in keeps what he was writing: it becomes his. The
     * cookie ends there, so the next person who signs in from this browser
     * takes nothing of it.
     */
    private function follow(): void
    {
        $idCustomer = $this->customerId();
        $sessionHash = $this->sessionHash();
        if ($idCustomer === 0 || $sessionHash === '') {
            return;
        }
        SomcpChatbot::adopt(Somcp::currentShopId(), $idCustomer, $sessionHash);
        $this->cookie('', 1);
    }

    /**
     * @return int 0 for a visitor
     */
    private function customerId(): int
    {
        $customer = $this->context->customer;

        return $customer instanceof Customer && $customer->isLogged() ? (int) $customer->id : 0;
    }

    /**
     * Gives the visitor the cookie his conversations are found by, or takes
     * it back.
     *
     * Lax, so the bubble of a page reached from another site still finds the
     * conversation; bound to the shop's base path, which both shapes of the
     * address of this controller share.
     *
     * @param string $cookie
     * @param int $expires 0 for the visit, a time in the past to take it back
     */
    private function cookie(string $cookie, int $expires = 0): void
    {
        setcookie(self::COOKIE, $cookie, [
            // Given for the visit: a visitor is nobody the shop knows, and the next
            // person at the same screen must not read what he wrote. What
            // the team answers reaches him by e-mail.
            'expires' => $expires,
            'path' => $this->context->shop->getBaseURI(),
            'secure' => Tools::usingSecureMode(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param int $status
     *
     * @return never
     */
    private function answer(array $payload, int $status = 200): void
    {
        SomcpHttp::json($payload, $status, ['Cache-Control' => 'no-store']);
        exit;
    }
}

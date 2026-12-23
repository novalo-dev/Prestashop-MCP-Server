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
 * Shop test: the tools of the chatbot as its own route runs them.
 *
 * The page of the chat only loads the module's classes/, where run.php has
 * loaded everything before it starts: a tool of the chatbot that reached a
 * class of tools/ passed there and failed on every shop. 2.1.3 shipped so:
 * the chatbot could list the pages of a shop and read none of them. This
 * script is run apart, by run.php, loading what the route loads and nothing
 * more, and answers the outcome of each call as one line of JSON.
 *
 * php dev/shop-tests/chatbot-route.php <prestashop root>
 */

$psRoot = rtrim((string) ($argv[1] ?? ''), '/');
if ($psRoot === '' || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/chatbot-route.php <prestashop root>\n");
    exit(2);
}
if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $psRoot);
}
require $psRoot . '/config/config.inc.php';
// What PrestaShop loads to dispatch to a front controller of the module,
// then what controllers/front/chatbot.php asks for.
require_once _PS_MODULE_DIR_ . 'somcp/somcp.php';
Somcp::bootClasses();
Somcp::dependencies();
// What every front controller of PrestaShop sets in its init: the front
// container, the locale prices are written in, and a currency.
$context = Context::getContext();
if ($context->container === null) {
    $context->container = PrestaShop\PrestaShop\Adapter\ContainerBuilder::getContainer('front', false);
}
$context->currentLocale = $context->container->get(Tools::SERVICE_LOCALE_REPOSITORY)->getLocale($context->language->getLocale());
if (!$context->currency instanceof Currency || !$context->currency->id) {
    $context->currency = Currency::getDefaultCurrency();
}

$preloaded = class_exists('SomcpToolGetCmsPage', false) || class_exists('SomcpToolGetContactDetails', false);
$idShop = (int) Context::getContext()->shop->id;
$idLang = (int) Configuration::get('PS_LANG_DEFAULT');
$pages = CMS::getCMSPages($idLang, null, true, $idShop);
$idCms = is_array($pages) && $pages !== [] ? (int) $pages[0]['id_cms'] : 0;
$conversation = ['id_conversation' => 0, 'id_shop' => $idShop, 'id_lang' => $idLang, 'id_customer' => 0, 'session_hash' => ''];
$outcomes = [];
foreach ([[SomcpChatbot::PAGE_TOOL, ['id_cms' => $idCms]], [SomcpChatbot::CONTACT_TOOL, []], [SomcpChatbot::DELIVERY_TOOL, ['cart_amount' => 80]]] as [$name, $arguments]) {
    $done = SomcpChatbot::execute(new NeuronAI\Tools\ToolCall($name, 'call_route', $arguments, null, true), $conversation);
    $outcomes[$name] = isset($done['result']) ? 'ok' : (string) ($done['error'] ?? 'no answer');
}

// The badges of a card come from the presenter of PrestaShop, whose errors
// only leave the card without them: a product added now is New.
$new = (int) Db::getInstance()->getValue('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `active` = 1 AND `id_shop` = ' . $idShop . ' ORDER BY `id_product`');
$flagsOf = new ReflectionMethod(SomcpChatbot::class, 'flagsOf');
$flagsOf->setAccessible(true);
$added = (string) Db::getInstance()->getValue('SELECT `date_add` FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_product` = ' . $new . ' AND `id_shop` = ' . $idShop);
$addedAnywhere = (string) Db::getInstance()->getValue('SELECT `date_add` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . $new);
try {
    foreach (['product', 'product_shop'] as $table) {
        Db::getInstance()->update($table, ['date_add' => date('Y-m-d H:i:s')], '`id_product` = ' . $new);
    }
    $flags = array_column((array) $flagsOf->invoke(null, ['id_product' => $new, 'id_product_attribute' => (int) Product::getDefaultAttribute($new)]), 'type');
    $outcomes['badges'] = in_array('new', $flags, true) ? 'ok' : 'a new product has the badges ' . json_encode($flags);
} finally {
    Db::getInstance()->update('product', ['date_add' => $addedAnywhere], '`id_product` = ' . $new);
    Db::getInstance()->update('product_shop', ['date_add' => $added], '`id_product` = ' . $new . ' AND `id_shop` = ' . $idShop);
}

echo json_encode(['preloaded' => $preloaded, 'page' => $idCms, 'outcomes' => $outcomes]), "\n";

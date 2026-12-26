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
 * Shop test: two shops, and nothing of one in the other.
 *
 * Every other test runs on the one shop an install makes, where a condition
 * on the shop left out of a query changes nothing. This one adds a second
 * shop, plays both, and takes it away:
 *
 * 1. Settings. Each box "Value of its own here" on its own: a value kept by
 *    one shop never reaches the other, the settings beside it go on following
 *    all shops, and a box unticked gives the setting back.
 * 2. Data of the module: conversations, requests and tokens of the chatbot,
 *    scheduled tasks, consents and access tokens of an assistant.
 * 3. Data of the shop through the tools: an order, a customer and a product
 *    of one shop asked for from the other.
 * 4. Every tool that reads and needs no argument, on the second shop.
 *
 * Usage: php dev/shop-tests/multishop.php <prestashop root>
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/multishop.php <prestashop root>\n");
    exit(1);
}

require __DIR__ . '/boot.php';

$kernelClass = class_exists('AdminKernel') ? 'AdminKernel' : 'AppKernel';
$kernel = new $kernelClass('prod', false);
$kernel->boot();

$context = Context::getContext();
$employee = new Employee(1);
$context->employee = $employee;
$idFirst = (int) Configuration::get('PS_SHOP_DEFAULT');
$context->shop = new Shop($idFirst);
Shop::setContext(Shop::CONTEXT_SHOP, $idFirst);
$context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
$context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
$context->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'));

if (!Module::getInstanceByName('somcp') instanceof Somcp || !Module::isInstalled('somcp')) {
    fwrite(STDERR, "The somcp module is not installed in this shop.\n");
    exit(1);
}
Somcp::bootClasses();

$db = Db::getInstance();
$failures = [];
$checks = 0;
$check = static function (string $what, bool $right, string $got = '') use (&$failures, &$checks): void {
    ++$checks;
    if (!$right) {
        $failures[] = $what . ($got !== '' ? ' - got ' . $got : '');
    }
};
// The level the back office edits: a shop, or 0 for all shops.
$edit = static function (int $idShop) use ($context, $idFirst): void {
    $context->shop = new Shop($idShop ?: $idFirst);
    if ($idShop > 0) {
        Shop::setContext(Shop::CONTEXT_SHOP, $idShop);
    } else {
        Shop::setContext(Shop::CONTEXT_ALL);
    }
};

// Rows written or removed past Configuration are read again: it would take a
// row it remembers for one still there, and update nothing.
$reload = static function (): void {
    Configuration::resetStaticCache();
    Configuration::loadConfiguration();
};

// What this script changes in the settings is put back row by row.
$settingsWere = $db->executeS('SELECT * FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` LIKE 'SOMCP\\_%'") ?: [];
$multistoreWas = Configuration::getGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE');
$idSecond = 0;
$leave = [];
$cleanUp = static function () use (&$idSecond, &$leave, $db, $settingsWere, $multistoreWas, $edit, $reload, $idFirst): void {
    foreach ($leave as [$table, $where]) {
        $db->delete($table, $where);
    }
    $db->delete('configuration', "`name` LIKE 'SOMCP\\_%'");
    foreach ($settingsWere as $row) {
        $db->insert('configuration', array_map(static function ($value) {
            return $value === null ? null : pSQL((string) $value, true);
        }, $row), true);
    }
    $edit(0);
    if ($idSecond > 0) {
        $shop = new Shop($idSecond);
        $shop->delete();
        // Shop::delete() leaves these to the page of the back office.
        foreach (['shop_url', 'configuration', 'module_shop', 'hook_module', 'employee_shop'] as $table) {
            $db->delete($table, '`id_shop` = ' . $idSecond);
        }
        $idSecond = 0;
    }
    Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', (string) (int) $multistoreWas);
    $reload();
    $edit($idFirst);
};
register_shutdown_function(static function () use ($cleanUp, &$idSecond): void {
    if ($idSecond > 0) {
        $cleanUp();
    }
});

// The second shop, in the group of the first, as the back office adds one.
Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', '1');
$active = new ReflectionProperty(Shop::class, 'feature_active');
$active->setAccessible(true);
$active->setValue(null, null);
$first = new Shop($idFirst);
$second = new Shop();
$second->name = 'somcp second';
$second->id_shop_group = (int) $first->id_shop_group;
$second->id_category = (int) $first->id_category;
$second->theme_name = $first->theme_name;
$second->active = true;
if (property_exists($second, 'color')) {
    $second->color = '#336699';
}
$second->add();
$idSecond = (int) $second->id;
$url = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'shop_url` WHERE `id_shop` = ' . $idFirst . ' ORDER BY `main` DESC');
$db->insert('shop_url', [
    'id_shop' => $idSecond, 'domain' => pSQL($url['domain']), 'domain_ssl' => pSQL($url['domain_ssl']),
    'physical_uri' => pSQL($url['physical_uri']), 'virtual_uri' => 'somcp-second/', 'main' => 1, 'active' => 1,
]);
foreach (['currency', 'lang', 'country', 'group', 'module', 'zone', 'contact', 'carrier'] as $entity) {
    $rows = $db->executeS('SELECT * FROM `' . _DB_PREFIX_ . $entity . '_shop` WHERE `id_shop` = ' . $idFirst) ?: [];
    foreach ($rows as $row) {
        $row['id_shop'] = $idSecond;
        $db->insert($entity . '_shop', array_map(static function ($value) {
            return $value === null ? null : pSQL((string) $value);
        }, $row), true, true, Db::INSERT_IGNORE);
    }
    $leave[] = [$entity . '_shop', '`id_shop` = ' . $idSecond];
}
$db->insert('employee_shop', ['id_employee' => 1, 'id_shop' => $idSecond], false, true, Db::INSERT_IGNORE);
Shop::cacheShops(true);
Language::loadLanguages();
Cache::clean('*');
$reload();
$context->employee = new Employee(1);
$check('the second shop', $idSecond > 0 && Shop::isFeatureActive() && in_array($idSecond, array_map('intval', Shop::getShops(false, null, true)), true), (string) $idSecond);

// 1. The settings. A shop starts from all shops, with nothing of its own.
$db->delete('configuration', "`name` LIKE 'SOMCP\\_CHATBOT\\_%' OR `name` LIKE 'SOMCP\\_TASK\\_%'");
$reload();
$rowsOf = static function (int $idShop) use ($db): array {
    return array_column($db->executeS('SELECT `name` FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` LIKE 'SOMCP\\_CHATBOT\\_%' AND `id_shop` = " . $idShop . ' ORDER BY `name`', true, false) ?: [], 'name');
};
$edit(0);
SomcpChatbot::saveSettings(['on' => false, 'name' => 'For all', 'services' => ['pages'], 'relay_hours' => 1, 'keep_months' => 12, 'tokens_shop' => '1000', 'tokens_month' => '2000']);
foreach ([$idFirst, $idSecond] as $idShop) {
    $read = SomcpChatbot::settings($idShop);
    $check('shop ' . $idShop . ' follows all shops', $read['name'] === 'For all' && $read['tokens_shop'] === 1000 && $rowsOf($idShop) === [], json_encode([$read['name'], $read['tokens_shop'], $rowsOf($idShop)]));
}

$samples = [
    SomcpChatbot::ON => [['on' => true], 'on', true],
    SomcpChatbot::NAME => [['name' => 'Second'], 'name', 'Second'],
    SomcpChatbot::SERVICES_ON => [['services' => ['pages', 'cart']], 'services', ['pages' => true, 'products' => false, 'orders' => false, 'cart' => true]],
    SomcpChatbot::CARD_BUTTONS => [['card_buttons' => []], 'card_buttons', []],
    SomcpChatbot::CARD_CHOICE => [['card_choice' => false], 'card_choice', false],
    SomcpChatbot::DESIGN => [['design' => ['subtitle' => 'Second line']], null, null],
    SomcpChatbot::TOKENS_CONVERSATION => [['tokens_conversation' => '11'], 'tokens_conversation', 11],
    SomcpChatbot::TOKENS_CUSTOMER => [['tokens_customer' => '12'], 'tokens_customer', 12],
    SomcpChatbot::TOKENS_SHOP => [['tokens_shop' => '13'], 'tokens_shop', 13],
    SomcpChatbot::TOKENS_MONTH => [['tokens_month' => '14'], 'tokens_month', 14],
    SomcpChatbot::RELAY => [['relay_hours' => 8], 'relay_hours', 8],
    SomcpChatbot::KEEP => [['keep_months' => 3], 'keep_months', 3],
];
$before = [$idFirst => SomcpChatbot::settings($idFirst), $idSecond => SomcpChatbot::settings($idSecond)];
$edit($idSecond);
foreach ($samples as $key => [$given, $field, $wanted]) {
    $own = SomcpConfig::ownBoxes(SomcpChatbot::BOXES, [$key]);
    SomcpChatbot::saveSettings($given);
    $check($key . ': the only value of its own of the second shop', $own === [$key] && $rowsOf($idSecond) === [$key], json_encode([$own, $rowsOf($idSecond)]));
    $check($key . ': the box is ticked', SomcpConfig::level($key) === ['source' => 'shop', 'own' => true], json_encode(SomcpConfig::level($key)));
    if ($field !== null) {
        $check($key . ': read by the second shop', SomcpChatbot::settings($idSecond)[$field] === $wanted, json_encode(SomcpChatbot::settings($idSecond)[$field]));
    }
    $check($key . ': the first shop untouched', SomcpChatbot::settings($idFirst) === $before[$idFirst]);
}
// Back to following: nothing left, and a change made for all shops arrives.
SomcpConfig::ownBoxes(SomcpChatbot::BOXES, []);
$check('every box unticked', $rowsOf($idSecond) === [] && SomcpChatbot::settings($idSecond) === $before[$idSecond], json_encode($rowsOf($idSecond)));
SomcpChatbot::saveSettings(['name' => 'Second']);
$edit(0);
SomcpChatbot::saveSettings(['tokens_shop' => '3000', 'name' => 'For all, again']);
$read = SomcpChatbot::settings($idSecond);
$check('a change for all shops reaches a shop with one value of its own', $read['tokens_shop'] === 3000 && $read['name'] === 'Second', json_encode([$read['tokens_shop'], $read['name']]));

// One setting changed from the built-in assistant.
$edit($idSecond);
SomcpConfig::ownBoxes(SomcpChatbot::BOXES, []);
$write = new ReflectionMethod(SomcpModuleSettings::class, 'writeChatbot');
$write->setAccessible(true);
$answer = $write->invoke(null, SomcpChatbot::TOKENS_MONTH, '77', $idSecond);
$check('one setting changed from the chat of the back office', $answer === '' && $rowsOf($idSecond) === [SomcpChatbot::TOKENS_MONTH], $answer . json_encode($rowsOf($idSecond)));

// The instructions, block by block.
SomcpConfig::ownBoxes(SomcpChatbot::BLOCK_BOXES, [SomcpChatbot::TONE]);
SomcpChatbot::saveBlocks(['tone' => 'Second tone']);
$check('a block of the instructions', SomcpChatbot::settings($idSecond)['tone'] === 'Second tone' && SomcpChatbot::settings($idFirst)['tone'] === '');

// A customer group: one decided for the second shop, the other followed.
[$visitors, $customers] = [(int) Configuration::get('PS_UNIDENTIFIED_GROUP'), (int) Configuration::get('PS_CUSTOMER_GROUP')];
$edit(0);
SomcpChatbot::saveGroup($visitors, true, '100');
SomcpChatbot::saveGroup($customers, true, '200');
$edit($idSecond);
SomcpChatbot::saveGroup($visitors, false, '5');
$check('a group decided for the second shop', SomcpChatbot::groupRule($idSecond, $visitors) === ['on' => false, 'many' => false, 'tokens' => 5] && SomcpChatbot::groupLevel($visitors)['own'], json_encode(SomcpChatbot::groupRule($idSecond, $visitors)));
$check('that group on the first shop', SomcpChatbot::groupRule($idFirst, $visitors)['tokens'] === 100, json_encode(SomcpChatbot::groupRule($idFirst, $visitors)));
$edit(0);
SomcpChatbot::saveGroup($customers, true, '300');
$edit($idSecond);
$check('the other group goes on following', SomcpChatbot::groupRule($idSecond, $customers)['tokens'] === 300 && SomcpChatbot::groupLevel($customers) === ['source' => 'global', 'own' => false], json_encode([SomcpChatbot::groupRule($idSecond, $customers), SomcpChatbot::groupLevel($customers)]));
SomcpChatbot::followGroup($visitors);
$check('a group given back', SomcpChatbot::groupRule($idSecond, $visitors)['tokens'] === 100 && !in_array(SomcpChatbot::GROUPS, $rowsOf($idSecond), true), json_encode($rowsOf($idSecond)));

// The rhythm of the scheduled tasks.
$edit(0);
SomcpAssistantTask::setRhythm(null, 30);
$check('the rhythm set for all shops', SomcpAssistantTask::rhythm($idFirst) === 30 && SomcpAssistantTask::rhythm($idSecond) === 30);
$edit($idSecond);
SomcpAssistantTask::setRhythm(null, 5);
$check('the rhythm of the second shop', SomcpAssistantTask::rhythm($idFirst) === 30 && SomcpAssistantTask::rhythm($idSecond) === 5, SomcpAssistantTask::rhythm($idFirst) . ' and ' . SomcpAssistantTask::rhythm($idSecond));
// What an install with one shop kept, found again once it has two: the key
// and the last call are those of the first shop.
$sharedKey = str_repeat('ab', 32);
$calledAt = '2026-01-02 03:04:05';
$forgetTasks = static function () use ($db, $reload, $sharedKey, $calledAt): void {
    $db->delete('configuration', "`name` IN ('" . pSQL(SomcpAssistantTask::TOKEN) . "', '" . pSQL(SomcpAssistantTask::LAST_CALL) . "')");
    $reload();
    Configuration::updateGlobalValue(SomcpAssistantTask::TOKEN, $sharedKey);
    Configuration::updateGlobalValue(SomcpAssistantTask::LAST_CALL, $calledAt);
};
$forgetTasks();
$check('the first shop keeps its key', SomcpAssistantTask::isToken($idFirst, $sharedKey) && SomcpAssistantTask::token($idFirst) === $sharedKey);
$check('the first shop keeps its last call', SomcpAssistantTask::lastCall($idFirst) === $calledAt, SomcpAssistantTask::lastCall($idFirst));
$check('the key of the first shop on the second', !SomcpAssistantTask::isToken($idSecond, $sharedKey));
$check('the last call of the first shop on the second', SomcpAssistantTask::lastCall($idSecond) === '', SomcpAssistantTask::lastCall($idSecond));
$secondKey = SomcpAssistantTask::token($idSecond);
$reload();
$check('the second shop draws its own key and keeps it', $secondKey !== $sharedKey && SomcpAssistantTask::token($idSecond) === $secondKey && SomcpAssistantTask::isToken($idSecond, $secondKey));
$check('the key of the second shop on the first', !SomcpAssistantTask::isToken($idFirst, $secondKey) && SomcpAssistantTask::token($idFirst) === $sharedKey);
// A host set up on the second shop before keys were kept apart.
$forgetTasks();
SomcpAssistantTask::recordCall($idSecond);
$reload();
$check('a shop its host already calls keeps the shared key', SomcpAssistantTask::isToken($idSecond, $sharedKey) && SomcpAssistantTask::token($idSecond) === $sharedKey);
$check('a new key asked for on that shop', SomcpAssistantTask::regenerate($idSecond) !== $sharedKey && !SomcpAssistantTask::isToken($idSecond, $sharedKey) && SomcpAssistantTask::isToken($idFirst, $sharedKey));

// 2. The chatbot: the same visitor and the same customer on both shops.
$idLang = (int) $context->language->id;
$session = hash('sha256', 'somcp two shops');
$idCustomer = (int) $db->getValue('SELECT MIN(`id_customer`) FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_shop` = ' . $idFirst);
$tokensBefore = [$idFirst => SomcpChatbot::tokensSince($idFirst), $idSecond => SomcpChatbot::tokensSince($idSecond)];
$countBefore = SomcpChatbot::conversationCount($idSecond);
$idTalk = SomcpChatbot::startConversation($idFirst, 0, $session, $idLang);
$idTalkCustomer = SomcpChatbot::startConversation($idFirst, $idCustomer, '', $idLang);
foreach ([$idTalk, $idTalkCustomer] as $id) {
    SomcpChatbot::addMessage($id, 'customer', 'Hello');
    SomcpChatbot::addMessage($id, 'chatbot', 'Hello to you', 40);
    $leave[] = ['somcp_chatbot_message', '`id_conversation` = ' . $id];
    $leave[] = ['somcp_chatbot_conversation', '`id_conversation` = ' . $id];
}
$check('a conversation found on its shop', SomcpChatbot::conversationOf($idFirst, 0, $session, $idTalk) === $idTalk);
$check('a conversation of a visitor asked for from the other shop', SomcpChatbot::conversationOf($idSecond, 0, $session, $idTalk) !== $idTalk);
$check('a conversation of a customer asked for from the other shop', SomcpChatbot::conversationOf($idSecond, $idCustomer, '', $idTalkCustomer) !== $idTalkCustomer);
$check('the requests of a customer on the other shop', !in_array($idTalkCustomer, array_column(SomcpChatbot::requests($idSecond, $idCustomer), 'id_conversation')));
$check('the list of conversations of the other shop', SomcpChatbot::conversationCount($idSecond) === $countBefore && !in_array($idTalk, array_column(SomcpChatbot::recentConversations($idSecond), 'id_conversation')));
$check('the tokens counted', SomcpChatbot::tokensSince($idFirst) === $tokensBefore[$idFirst] + 80 && SomcpChatbot::tokensSince($idSecond) === $tokensBefore[$idSecond], SomcpChatbot::tokensSince($idFirst) . ' and ' . SomcpChatbot::tokensSince($idSecond));

// An assistant connected to one shop: its consent and its token.
$db->insert('somcp_oauth_client', ['client_id' => 'somcp-two-shops', 'client_name' => 'somcp two shops', 'redirect_uris' => pSQL('["http://localhost:1/callback"]')], false, true, Db::INSERT_IGNORE);
$idClient = (int) $db->getValue('SELECT `id_client` FROM `' . _DB_PREFIX_ . "somcp_oauth_client` WHERE `client_id` = 'somcp-two-shops'", false);
$leave[] = ['somcp_oauth_client', '`id_client` = ' . $idClient];
foreach (['consent', 'access_token', 'refresh_token'] as $table) {
    $leave[] = ['somcp_oauth_' . $table, '`id_client` = ' . $idClient];
}
$edit($idFirst);
SomcpOAuthServer::recordConsent($idClient, 1, 'mcp.catalog.read', $idFirst);
$check('a consent shown on its shop', in_array($idClient, array_map('intval', array_column(SomcpOAuthServer::consents(), 'id_client')), true));
$edit($idSecond);
$check('a consent on the other shop', !in_array($idClient, array_map('intval', array_column(SomcpOAuthServer::consents(), 'id_client')), true));
$idConsent = (int) $db->getValue('SELECT `id_consent` FROM `' . _DB_PREFIX_ . 'somcp_oauth_consent` WHERE `id_client` = ' . $idClient, false);
SomcpOAuthServer::withdrawConsent($idConsent);
$check('a consent withdrawn from the other shop', (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_oauth_consent` WHERE `id_client` = ' . $idClient, false) === 1);
$edit($idFirst);
$pair = SomcpOAuthToken::issuePair($idClient, 1, 'mcp.catalog.read', '', bin2hex(random_bytes(16)));
$check('a token on its shop', SomcpOAuthToken::validateAccessToken($pair['access_token'], '')['error'] === '', SomcpOAuthToken::validateAccessToken($pair['access_token'], '')['error']);
$edit($idSecond);
$check('a token on the other shop', SomcpOAuthToken::validateAccessToken($pair['access_token'], '')['row'] === null);
$check('a refresh token on the other shop', SomcpOAuthToken::refresh($pair['refresh_token'], $idClient)['body'] === null);

// 3. An order, a customer and a product of the first shop, from both.
$registry = SomcpToolRegistry::getInstance();
$run = static function (string $name, array $arguments, int $idShop) use ($registry, $idLang): array {
    $tool = $registry->get($name);

    return SomcpToolRegistry::run($tool, $arguments, [
        'id_shop' => $idShop, 'id_employee' => 1, 'id_lang' => $idLang, 'id_client' => 0,
        'scopes' => implode(' ', $tool->getRequiredScopes()),
        'responses' => [], 'resumed' => [], 'capabilities' => [], 'arguments' => $arguments,
    ]);
};
$order = $db->getRow('SELECT `id_order`, `id_customer`, `current_state` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_shop` = ' . $idFirst . ' ORDER BY `id_order`');
$idProduct = (int) $db->getValue('SELECT MIN(`id_product`) FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_shop` = ' . $idFirst . ' AND `active` = 1');
// Customers are kept apart unless their group of shops shares them.
$sharing = $db->getValue('SELECT `share_customer` FROM `' . _DB_PREFIX_ . 'shop_group` WHERE `id_shop_group` = ' . (int) $first->id_shop_group);
$asked = [
    'somcp_get_order' => ['id_order' => (int) $order['id_order']],
    'somcp_set_order_status' => ['id_order' => (int) $order['id_order'], 'status_id' => (int) $order['current_state']],
    'somcp_get_product' => ['id_product' => $idProduct],
    'somcp_set_product_active' => ['id_product' => $idProduct, 'active' => true],
    'somcp_set_stock_quantity' => ['id_product' => $idProduct, 'delta' => 0],
] + ($sharing ? [] : ['somcp_get_customer' => ['id_customer' => (int) $order['id_customer']]]);
foreach ($asked as $name => $arguments) {
    if (!$registry->has($name)) {
        $failures[] = $name . ': no such tool, the test asks for one that is gone';
        continue;
    }
    if (strpos($name, 'somcp_get_') === 0) {
        $edit($idFirst);
        $result = $run($name, $arguments, $idFirst);
        $check($name . ' on the shop it belongs to', empty($result['isError']), SomcpTool::resultText($result));
    }
    $edit($idSecond);
    $result = $run($name, $arguments, $idSecond);
    $check($name . ' from the other shop', !empty($result['isError']), substr(SomcpTool::resultText($result), 0, 150));
}
foreach (['somcp_search_orders' => 'orders', 'somcp_search_products' => 'products'] as $name => $list) {
    $answer = json_decode(SomcpTool::resultText($run($name, [], $idSecond)), true);
    $check($name . ' on a shop that has none', ($answer[$list] ?? null) === [], substr(json_encode($answer), 0, 250));
}

// 4. What reads and needs nothing, on the second shop: none may break. The
// tools that call the pages of the shop are left out, it has none served.
$played = 0;
foreach ($registry->all() as $tool) {
    $described = $tool->describe();
    if (!empty($described['inputSchema']['required']) || empty($described['annotations']['readOnlyHint'])
        || preg_match('/_audit_|_check_|_ping$|_crawl|_speed/', $tool->getName()) === 1) {
        continue;
    }
    ++$played;
    try {
        $text = SomcpTool::resultText($run($tool->getName(), [], $idSecond));
        $check($tool->getName() . ' on the second shop', strpos($text, 'The tool failed while running') !== 0 && strpos($text, "not one of the shop's") === false, $text);
    } catch (Throwable $e) {
        $check($tool->getName() . ' on the second shop', false, get_class($e) . ' ' . $e->getMessage());
    }
}
// The test would prove nothing with tools that all stop on the same refusal.
$check('tools played on the second shop', $played > 50, (string) $played);

$cleanUp();
echo $checks . ' checks on two shops, ' . $played . " tools played on the second.\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, '::error title=Two shops::' . str_replace(["\r", "\n"], ' ', $failure) . "\n");
    }
    fwrite(STDERR, count($failures) . " failure(s).\n");
    exit(1);
}
echo "One shop holds nothing of the other.\n";

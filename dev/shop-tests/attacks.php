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
 * Shop test: the module's public addresses attacked over real HTTP.
 *
 * run.php calls the tools from inside PrestaShop and checks the permissions
 * there. What it cannot see is the door in front of them: how a request with
 * a stolen, forged, revoked or misplaced credential is answered by the shop
 * once PrestaShop's dispatcher, the headers and the controllers are involved.
 * This script holds the keys - it mints them through the module's own classes
 * - and then knocks on every door with the wrong one.
 *
 * Every attack must be refused. A refusal only means something if the right
 * key opens the same door, so each group starts with a call that must work.
 *
 * Usage: php dev/shop-tests/attacks.php <prestashop root> <shop url> [token file]
 * The shop must be served at <shop url>. With a token file, a fresh token with
 * every scope is written there for the scanner that runs next.
 * Exit code 0 when every attack was refused, 1 otherwise.
 */

$psRoot = realpath($argv[1] ?? '');
$shopUrl = rtrim($argv[2] ?? '', '/');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php') || $shopUrl === '') {
    fwrite(STDERR, "Usage: php dev/shop-tests/attacks.php <prestashop root> <shop url> [token file]\n");
    exit(1);
}

require __DIR__ . '/boot.php';
require __DIR__ . '/module-archive.php';

if (!Module::isInstalled('somcp') || !Module::getInstanceByName('somcp') instanceof Somcp) {
    fwrite(STDERR, "The somcp module is not installed in this shop.\n");
    exit(1);
}
Somcp::bootClasses();
// The anti-robot check is solved below with the module's own library.
require_once _PS_MODULE_DIR_ . 'somcp/vendor/autoload.php';

$db = Db::getInstance();
$prefix = _DB_PREFIX_;
$idEmployee = 1;

// The addresses without URL rewriting: the built-in PHP server the CI uses
// has no rewrite rules, and the dispatcher reaches the same controllers.
$endpoint = static function (string $controller, string $query = '') use ($shopUrl): string {
    return $shopUrl . '/index.php?fc=module&module=somcp&controller=' . $controller . ($query !== '' ? '&' . $query : '');
};
$mcpUrl = $endpoint('mcp');
$tokenUrl = $endpoint('oauth', 'a=token');

/**
 * @param array<int, string> $headers
 *
 * @return array{status:int, headers:array<string, string>, body:string, json:mixed}
 */
$http = static function (string $method, string $url, array $headers = [], ?string $body = null): array {
    $received = [];
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        // A redirect is part of the answer being judged, never followed.
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$received): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                // PrestaShop sets its own cookie on the same answer: every
                // Set-Cookie is kept, or the module's would be overwritten.
                $received[$name] = $name === 'set-cookie' && isset($received[$name])
                    ? $received[$name] . "\n" . trim($parts[1])
                    : trim($parts[1]);
            }

            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    $text = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $text = is_string($text) ? $text : '';

    return ['status' => $status, 'headers' => $received, 'body' => $text, 'json' => json_decode($text, true)];
};

/**
 * The same kind of request, several at once: what one client sends at the
 * same moment has to be answered as if it came one after the other.
 *
 * @param array<int, array{0:string, 1:array<int, string>, 2:string}> $requests url, headers, body
 *
 * @return array<int, array{status:int, body:string, json:mixed}>
 */
$together = static function (array $requests): array {
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $i => [$url, $headers, $body]) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        curl_multi_add_handle($multi, $curl);
        $handles[$i] = $curl;
    }
    do {
        $running = 0;
        curl_multi_exec($multi, $running);
        if ($running > 0) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running > 0);
    $answers = [];
    foreach ($handles as $i => $curl) {
        $text = (string) curl_multi_getcontent($curl);
        $answers[$i] = ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => $text, 'json' => json_decode($text, true)];
        curl_multi_remove_handle($multi, $curl);
        curl_close($curl);
    }
    curl_multi_close($multi);

    return $answers;
};
$granted = static function (array $answers): array {
    return array_values(array_filter($answers, static function (array $answer): bool {
        return $answer['status'] === 200 && !empty($answer['json']['access_token']);
    }));
};

$json = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
$bearer = static function (string $token) use ($json): array {
    return array_merge($json, ['Authorization: Bearer ' . $token]);
};
$rpc = static function (string $method, array $params = []): string {
    return (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
};
$ping = $rpc('tools/call', ['name' => 'somcp_ping', 'arguments' => (object) []]);
$form = ['Content-Type: application/x-www-form-urlencoded'];

$failures = [];
$checks = 0;
$expect = static function (string $what, array $response, int $status) use (&$failures, &$checks): bool {
    ++$checks;
    if ($response['status'] === $status) {
        printf("  ok    %s (%d)\n", $what, $status);

        return true;
    }
    printf("  FAIL  %s: expected %d, got %d\n", $what, $status, $response['status']);
    $failures[] = sprintf('%s: expected HTTP %d, got %d %s', $what, $status, $response['status'], substr($response['body'], 0, 200));

    return false;
};
$section = static function (string $title): void {
    echo "\n" . $title . "\n";
};

// The keys. Two clients, so a code of one can be presented by the other.
$clients = [];
foreach (['A', 'B'] as $name) {
    $client = SomcpOAuthClient::register([
        'client_name' => 'Attack test ' . $name,
        'redirect_uris' => ['http://127.0.0.1:9/callback'],
    ]);
    if ($client === null) {
        fwrite(STDERR, "Could not register a test client.\n");
        exit(1);
    }
    $clients[$name] = $client;
}
// The name a client gives itself is shown on the consent screen and in the
// e-mail of a new connection: it is kept on one line, short, and the e-mail
// does not turn it into an address to open, even for a row stored earlier.
$several = "Test helper\r\n\r\nSecond line at https://example.test/page\u{2028}\tend";
$named = SomcpOAuthClient::register([
    'client_name' => $several . str_repeat(' x', 100),
    'redirect_uris' => ['http://127.0.0.1:9/callback'],
]);
$storedName = $named === null ? null : (string) $db->getValue('SELECT `client_name` FROM `' . $prefix . 'somcp_oauth_client` WHERE `id_client` = ' . (int) $named['id_client']);
$mailName = SomcpNotify::clientName(['client_id' => 'somcp-test', 'client_name' => $several]);
// A host needs no scheme, nor plain characters, for a mail reader to link it.
$hostNames = array_map(static function (string $name): string {
    return SomcpNotify::clientName(['client_id' => 'somcp-test', 'client_name' => $name]);
}, [
    'Test helper www.example-reset.test/login',
    'Test helper example-reset.test',
    "Test helper https\u{FF1A}//example.test",
    "Test helper https:\u{2044}\u{2044}example.test",
    "Test helper example\u{3002}test\u{FF0F}page",
    'Test helper 192.0.2.10/login',
]);
$filler = SomcpOAuthClient::register([
    'client_name' => "Test helper\u{3164}\u{115F}\u{2800}end",
    'redirect_uris' => ['http://127.0.0.1:9/callback'],
]);
$storedFiller = $filler === null ? null : (string) $db->getValue('SELECT `client_name` FROM `' . $prefix . 'somcp_oauth_client` WHERE `id_client` = ' . (int) $filler['id_client']);
foreach ([
    'a client name is stored on one line' => $storedName !== null && preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $storedName) === 0 && strpos($storedName, 'Second line') !== false,
    'a client name is stored short' => $storedName !== null && Tools::strlen($storedName) <= SomcpOAuthClient::NAME_MAX,
    'the e-mail shows a client name on one line, with no address to open' => preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $mailName) === 0 && strpos($mailName, '://') === false && strpos($mailName, 'Test helper') === 0,
    'the e-mail shows no host of a client name as an address, written in any form' => $hostNames === array_values(array_filter($hostNames, static function (string $name): bool {
        return preg_match('/[\p{L}\p{N}-]\.\p{L}|www\.|\d\.\d+\.\d+\.\d|:\s*\/|[\x{FF1A}\x{2044}\x{FF0F}\x{FF0E}\x{3002}]/iu', $name) === 0 && strpos($name, 'Test helper') === 0;
    })),
    'a client name holds no blank filler' => $storedFiller !== null && preg_match('/[\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}]/u', $storedFiller) === 0 && strpos($storedFiller, 'Test helper') === 0,
    'the name of a real application is shown as it was given' => SomcpNotify::clientName(['client_id' => 'somcp-test', 'client_name' => 'Claude 3.5 - Desktop']) === 'Claude 3.5 - Desktop',
] as $label => $kept) {
    ++$checks;
    if (!$kept) {
        $failures[] = $label . ': ' . json_encode([$storedName, $mailName]);
        echo "  FAIL  $label\n";
    } else {
        echo "  ok    $label\n";
    }
}
$all = SomcpScope::toString(SomcpScope::supported());
$readOnly = SomcpScope::ACCESS . ' ' . SomcpScope::CATALOG_READ;

$pair = static function (string $scopes, string $resource = '') use ($clients, $idEmployee): array {
    $family = SomcpRandom::familyId();
    $body = SomcpOAuthToken::issuePair((int) $clients['A']['id_client'], $idEmployee, $scopes, $resource, $family);
    $body['family'] = $family;

    return $body;
};
$expireAccess = static function (string $token) use ($db): void {
    $db->update('somcp_oauth_access_token', ['expires_at' => '2000-01-01 00:00:00'], "`token_hash` = '" . pSQL(SomcpRandom::hash($token)) . "'");
};
$verifier = SomcpRandom::token(48);
$challenge = SomcpRandom::base64UrlEncode(hash('sha256', $verifier, true));
$code = static function () use ($clients, $idEmployee, $all, $challenge): string {
    return SomcpOAuthToken::issueCode([
        'id_shop' => Somcp::currentShopId(),
        'id_client' => (int) $clients['A']['id_client'],
        'redirect_uri' => 'http://127.0.0.1:9/callback',
        'scopes' => $all,
        'resource' => '',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ], $idEmployee);
};
$redeem = static function (string $code, string $clientId, string $codeVerifier, string $redirectUri = 'http://127.0.0.1:9/callback') use ($http, $tokenUrl, $form): array {
    return $http('POST', $tokenUrl, $form, http_build_query([
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'code' => $code,
        'code_verifier' => $codeVerifier,
        'redirect_uri' => $redirectUri,
    ]));
};
$clientA = (string) $clients['A']['client_id'];
$clientB = (string) $clients['B']['client_id'];

printf("PrestaShop %s, PHP %s, %s\n", _PS_VERSION_, PHP_VERSION, $shopUrl);

// ---------------------------------------------------------------------------
$section('MCP endpoint');
$valid = $pair($all);
if (!$expect('a valid token is served', $http('POST', $mcpUrl, $bearer($valid['access_token']), $ping), 200)) {
    // Every refusal below would pass against a shop that refuses everything.
    echo "::error title=Attacks not run::the MCP endpoint does not answer a valid token, so no refusal can be trusted\n";
    exit(1);
}
$expect('GET is not allowed', $http('GET', $mcpUrl), 405);
$expect('GET opening a stream is not allowed', $http('GET', $mcpUrl, ['Accept: text/event-stream']), 405);
$expect('a browser gets the page not found', $http('GET', $mcpUrl, ['Accept: text/html,application/xhtml+xml']), 404);
// The other addresses meant for programs answer a browser the same way.
$browser = ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'];
foreach (['oauth' => 'a=token', 'relay' => 'action=next', 'prm' => '', 'wellknown' => ''] as $controller => $query) {
    $expect('a browser on ' . $controller . ' gets the page not found', $http('GET', $endpoint($controller, $query), $browser), 404);
}
$expect('a program still reads the resource document', $http('GET', $endpoint('prm'), ['Accept: application/json']), 200);
$expect('a program still reads the authorization server document', $http('GET', $endpoint('wellknown'), ['Accept: application/json']), 200);
$expect('a program sending GET to the token address', $http('GET', $endpoint('oauth', 'a=token'), ['Accept: application/json']), 405);
// The documents that announce the server: a dead link to a program and to a
// browser alike while the merchant has not turned the setting on, which is
// how a shop is installed, by the route as by the address of the controller.
foreach (['card', 'catalog'] as $document) {
    $expect('a program on the ' . $document . ' of a server not announced', $http('GET', $endpoint('wellknown', 'somcp_document=' . $document), ['Accept: application/json']), 404);
    $expect('a browser on the ' . $document . ' of a server not announced', $http('GET', $endpoint('wellknown', 'somcp_document=' . $document), $browser), 404);
}
// The address the host calls for the tasks of the assistant (#641): the
// shop's own key opens it, with an empty answer and the call noted; without
// it, or with another one, it is the page not found.
$idTaskShop = (int) Configuration::get('PS_SHOP_DEFAULT');
$taskKey = SomcpAssistantTask::token($idTaskShop);
// Read where PrestaShop writes it: with multistore off, Configuration
// ignores the shop it is given and keeps one row with no shop, which
// Configuration::get() of the shop then falls back on. The shop's own row,
// when there is one, comes first.
$taskCalled = static function () use ($db, $prefix, $idTaskShop): string {
    return (string) $db->getValue('SELECT `value` FROM `' . $prefix . "configuration` WHERE `name` = 'SOMCP_TASK_LAST_CALL'"
        . ' AND (`id_shop` = ' . $idTaskShop . ' OR `id_shop` IS NULL) ORDER BY `id_shop` IS NULL');
};
$db->delete('configuration', "`name` = 'SOMCP_TASK_LAST_CALL'");
$expect('the task address without its key', $http('GET', $endpoint('cron')), 404);
$expect('the task address with another key', $http('GET', $endpoint('cron', 'key=' . SomcpRandom::token(32))), 404);
$expect('the task address with the key of another length', $http('GET', $endpoint('cron', 'key=' . substr($taskKey, 0, 63))), 404);
if ($taskCalled() !== '') {
    $failures[] = 'the task address noted a call made without its key';
}
$taskAnswer = $http('GET', $endpoint('cron', 'key=' . $taskKey));
$expect('the task address with the shop key', $taskAnswer, 200);
if ($taskAnswer['body'] !== '' || $taskCalled() === '') {
    $failures[] = 'the task address with the shop key: expected an empty answer and the call noted, read "'
        . substr($taskAnswer['body'], 0, 120) . '" and last call "' . $taskCalled() . '"';
}
// The address the chat bubble calls (#652): unknown while the chatbot is
// off; on, a conversation is only started behind a solved robot check, is
// found again by the visitor's cookie, keeps what he writes and gives it
// back, and nothing it answers is cached.
$section('Chatbot of the storefront');
$chatbotWas = Configuration::get(SomcpChatbot::ON);
$chatbotMade = [];
// The bubble is only on a page while a provider can answer in it: one
// that is never called here.
$chatbotProviderWas = Configuration::get(SomcpChatbot::PROVIDER);
$idChatbotProvider = SomcpProvider::save(0, 'anthropic', 'test-key');
// What the bubble check reads is whether the module adds its files to a
// page, not how the shop serves it. The canonical redirect sends a page to
// its friendly address, which the PHP server of the CI cannot rewrite (a
// 404 of its own), or, in debug mode, answers a notice instead of the page;
// combined files hide chatbot.js and chatbot.css inside the theme's bundle.
// Both are turned off for these checks and put back after.
$pageSettings = ['PS_CANONICAL_REDIRECT' => '0', 'PS_CSS_THEME_CACHE' => '0', 'PS_JS_THEME_CACHE' => '0'];
$pageSettingsWere = [];
$chatbotGroupsWere = Configuration::get(SomcpChatbot::GROUPS);
foreach ($pageSettings as $name => $value) {
    $pageSettingsWere[$name] = Configuration::get($name);
    Configuration::updateValue($name, $value);
}
$db->execute('DELETE FROM `' . $prefix . 'somcp_rate_limit`');
try {
    Configuration::updateValue(SomcpChatbot::ON, '0');
    $expect('the chatbot address while the chatbot is off', $http('GET', $endpoint('chatbot', 'action=challenge')), 404);
    $expect('opening a conversation while the chatbot is off', $http('POST', $endpoint('chatbot'), $form, 'action=open'), 404);
    // The bubble on the pages of the shop (#653): a page is followed through
    // the shop's own redirects to the address it settles on.
    $shopPage = static function (string $query) use ($http, $shopUrl): array {
        $url = $shopUrl . '/index.php' . ($query !== '' ? '?' . $query : '');
        $hops = [];
        for ($hop = 0; $hop < 4; ++$hop) {
            $page = $http('GET', $url, ['Accept: text/html']);
            $hops[] = $page['status'] . ' ' . $url;
            $page['hops'] = $hops;
            $next = $page['headers']['location'] ?? '';
            if ($page['status'] < 300 || $page['status'] >= 400 || $next === '') {
                return $page;
            }
            $url = preg_match('#^https?://#', $next) ? $next : $shopUrl . '/' . ltrim($next, '/');
        }

        return $page;
    };
    $bubbleOn = static function (array $page): array {
        return [strpos($page['body'], 'views/js/chatbot.js') !== false, strpos($page['body'], 'views/css/chatbot.css') !== false];
    };
    // A page without the bubble says nothing of why: what the shop holds
    // for the hook, and what the page itself is, go with the failure, as
    // the storefront of the CI cannot be looked at once the run is over.
    $bubbleWhy = static function (array $page) use ($db, $prefix): string {
        $idShop = Somcp::currentShopId();
        $hook = $db->getRow('SELECT h.`id_hook`, h.`active`, hm.`id_shop` FROM `' . $prefix . 'hook` h'
            . ' LEFT JOIN `' . $prefix . 'hook_module` hm ON hm.`id_hook` = h.`id_hook` AND hm.`id_module` = ' . (int) Module::getModuleIdByName('somcp')
            . " WHERE h.`name` = 'actionFrontControllerSetMedia'");
        $idModule = (int) Module::getModuleIdByName('somcp');
        $facts = [
            'hook' => $hook,
            'exceptions' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $prefix . 'hook_module_exceptions` WHERE `id_module` = ' . $idModule),
            'module_shop' => $db->getRow('SELECT `enable_device` FROM `' . $prefix . 'module_shop` WHERE `id_module` = ' . $idModule . ' AND `id_shop` = ' . $idShop),
            'visitor_group' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $prefix . 'module_group` WHERE `id_module` = ' . $idModule
                . ' AND `id_shop` = ' . $idShop . ' AND `id_group` = ' . (int) Configuration::get('PS_UNIDENTIFIED_GROUP')),
            'non_native_off' => Configuration::get('PS_DISABLE_NON_NATIVE_MODULE'),
            'ccc' => [Configuration::get('PS_CSS_THEME_CACHE'), Configuration::get('PS_JS_THEME_CACHE')],
            'on' => SomcpChatbot::settings($idShop)['on'],
            'title' => preg_match('#<title>(.*?)</title>#s', $page['body'], $title) ? trim($title[1]) : null,
            'bytes' => strlen($page['body']),
            'scripts' => preg_match_all('#<script[^>]+src="([^"]+)"#', $page['body'], $sources) ? array_slice($sources[1], 0, 12) : [],
            // A page of a hundred bytes is not a page of the theme: the
            // addresses it went through, the headers that say what it is and
            // its first bytes tell what answered instead.
            'hops' => $page['hops'] ?? [],
            'headers' => array_intersect_key($page['headers'], array_flip(['content-type', 'content-length', 'content-encoding', 'location', 'refresh', 'cache-control'])),
            'body' => substr($page['body'], 0, 400),
        ];

        return json_encode($facts, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '';
    };
    ++$checks;
    $homeOff = $shopPage('');
    if ($homeOff['status'] !== 200 || $bubbleOn($homeOff) !== [false, false]) {
        $failures[] = 'the home page while the chatbot is off: expected HTTP 200 without chatbot.js nor chatbot.css, got HTTP ' . $homeOff['status']
            . ' and ' . json_encode($bubbleOn($homeOff));
    }
    Configuration::updateValue(SomcpChatbot::ON, '1');
    // On, without a provider then with one that refused its key: still no
    // bubble.
    foreach (['no provider' => [0, SomcpProvider::STATE_VALID], 'a key refused' => [$idChatbotProvider, SomcpProvider::STATE_REFUSED]] as $what => [$idChosen, $state]) {
        ++$checks;
        Configuration::updateValue(SomcpChatbot::PROVIDER, (string) $idChosen);
        $db->update('somcp_provider', ['state' => $state], '`id_provider` = ' . $idChatbotProvider);
        $silent = $shopPage('');
        if ($silent['status'] !== 200 || $bubbleOn($silent) !== [false, false]) {
            $failures[] = 'the home page with ' . $what . ': expected HTTP 200 without the chat, got HTTP ' . $silent['status'] . ' and ' . json_encode($bubbleOn($silent));
        }
    }
    $db->update('somcp_provider', ['state' => SomcpProvider::STATE_VALID], '`id_provider` = ' . $idChatbotProvider);
    foreach (['the home page' => '', 'a product page' => 'controller=product&id_product=1'] as $what => $query) {
        ++$checks;
        $withBubble = $shopPage($query);
        if ($withBubble['status'] !== 200 || $bubbleOn($withBubble) !== [true, true]) {
            $failures[] = $what . ' while the chatbot is on: expected HTTP 200 with chatbot.js and chatbot.css, got HTTP ' . $withBubble['status']
                . ' and ' . json_encode($bubbleOn($withBubble)) . ' - ' . $bubbleWhy($withBubble);
        }
        // Each file of the chat under an address that names its version: a
        // host that keeps a script for days served the chat of the version
        // before after an update.
        ++$checks;
        foreach (['views/js/chatbot.js', 'views/js/chat-text.js', 'views/css/chatbot.css'] as $file) {
            if (preg_match('#' . preg_quote($file, '#') . '\?v=[0-9.]+-[0-9]{9,}#', $withBubble['body']) !== 1) {
                $failures[] = $what . ' while the chatbot is on: ' . $file . ' is loaded without its version and the date it was written';
            }
        }
        // Nothing is kept in the browser before the customer opens the bubble.
        if (strpos($withBubble['headers']['set-cookie'] ?? '', 'chat_session=') !== false) {
            $failures[] = $what . ' sets the chat_session cookie before the bubble is opened';
        }
    }
    // The cart has the chat too, the checkout never.
    foreach (['the cart page' => ['controller=cart&action=show', true], 'the sign-in page' => ['controller=authentication', false]] as $what => [$query, $shows]) {
        ++$checks;
        $page = $shopPage($query);
        if ($page['status'] !== 200 || $bubbleOn($page) !== [$shows, $shows]) {
            $failures[] = $what . ' while the chatbot is on: expected HTTP 200 ' . ($shows ? 'with' : 'without') . ' chatbot.js and chatbot.css, got HTTP ' . $page['status']
                . ' and ' . json_encode($bubbleOn($page));
        }
    }

    // The messages below are answered by nobody: no provider is called.
    Configuration::updateValue(SomcpChatbot::PROVIDER, '0');

    // Not $challenge: that one is the PKCE challenge the sign-in checks below send.
    $solveChat = static function ($given): string {
        if (!is_array($given)) {
            return '';
        }
        $chatAltcha = AltchaOrg\Altcha\Challenge::fromArray($given);
        $solution = (new AltchaOrg\Altcha\Altcha())->solveChallenge(new AltchaOrg\Altcha\SolveChallengeOptions(
            algorithm: new AltchaOrg\Altcha\Algorithm\Pbkdf2(),
            challenge: $chatAltcha,
            timeout: 120.0,
        ));

        return $solution === null ? '' : (new AltchaOrg\Altcha\Payload($chatAltcha, $solution))->toBase64();
    };
    $chatChallenge = $http('GET', $endpoint('chatbot', 'action=challenge'));
    $expect('the robot check of the chatbot', $chatChallenge, 200);
    if (stripos($chatChallenge['headers']['cache-control'] ?? '', 'no-store') === false) {
        $failures[] = 'the chatbot address: an answer without Cache-Control: no-store';
    }
    $chatSolved = $solveChat($chatChallenge['json']);

    $expect('opening a conversation without the robot check', $http('POST', $endpoint('chatbot'), $form, 'action=open'), 403);
    $opened = $http('POST', $endpoint('chatbot'), $form, http_build_query(['action' => 'open', 'altcha' => $chatSolved]));
    $expect('opening a conversation with the robot check solved', $opened, 200);
    $idChat = (int) ($opened['json']['id_conversation'] ?? 0);
    if ($idChat > 0) {
        $chatbotMade[] = $idChat;
    }
    $chatCookie = preg_match('/(?:^|\n)chat_session=([A-Za-z0-9_-]+);([^\n]*)/', $opened['headers']['set-cookie'] ?? '', $m) ? $m[1] : '';
    if ($idChat <= 0 || $chatCookie === '' || stripos($m[2] ?? '', 'httponly') === false
        || !array_key_exists('privacy_url', (array) $opened['json']) || ($opened['json']['messages'] ?? null) !== []) {
        $failures[] = 'opening a conversation: expected an id, an HttpOnly chat_session cookie, privacy_url and no message, read '
            . substr($opened['body'], 0, 200) . ' and the cookie "' . substr($opened['headers']['set-cookie'] ?? '', 0, 200) . '"';
    }
    $visitor = array_merge($form, ['Cookie: chat_session=' . $chatCookie]);
    $again = $http('POST', $endpoint('chatbot'), $visitor, 'action=open');
    $expect('opening the conversation again with its cookie', $again, 200);
    if ((int) ($again['json']['id_conversation'] ?? 0) !== $idChat) {
        $failures[] = 'opening the conversation again with its cookie gave another one: ' . substr($again['body'], 0, 200);
    }

    $sent = $http('POST', $endpoint('chatbot'), $visitor, http_build_query(['action' => 'send', 'text' => "  Is the \"blue\" mug & its lid in stock?\n "]));
    $expect('a message of the visitor', $sent, 200);
    $keptMessage = is_array($sent['json']['message'] ?? null) ? $sent['json']['message'] : [];
    // A message of a customer never has a product card: only an answer does.
    if (array_keys($keptMessage) !== ['id_message', 'role', 'content', 'products', 'date_add'] || $keptMessage['role'] !== 'customer'
        || $keptMessage['content'] !== 'Is the "blue" mug & its lid in stock?' || $keptMessage['products'] !== [] || !is_string($keptMessage['date_add'])) {
        $failures[] = 'a message of the visitor: expected id_message, role customer, the text trimmed, no product and date_add, read ' . substr($sent['body'], 0, 300);
    }
    // No assistant is chosen on this shop: the message is kept and the
    // bubble learns that no answer comes, without any model called.
    if (($sent['json']['error'] ?? null) !== 'failed' || isset($sent['json']['answer'])) {
        $failures[] = 'a message while no assistant is chosen: expected the message kept and error failed, read ' . substr($sent['body'], 0, 300);
    }
    $polled = $http('POST', $endpoint('chatbot'), $visitor, 'action=poll&after=0');
    $expect('reading the conversation', $polled, 200);
    if (($polled['json']['messages'] ?? null) !== [$keptMessage]) {
        $failures[] = 'reading the conversation does not give back the message kept: ' . substr($polled['body'], 0, 300);
    }
    $later = $http('POST', $endpoint('chatbot'), $visitor, 'action=poll&after=' . (int) ($keptMessage['id_message'] ?? 0));
    if (($later['json']['messages'] ?? null) !== []) {
        $failures[] = 'reading the conversation after its last message gives something: ' . substr($later['body'], 0, 300);
    }
    $expect('an empty message', $http('POST', $endpoint('chatbot'), $visitor, http_build_query(['action' => 'send', 'text' => "  \n "])), 400);
    $expect('a message without a conversation', $http('POST', $endpoint('chatbot'), $form, http_build_query(['action' => 'send', 'text' => 'Hello'])), 400);
    // Asking again for an answer that did not come writes no message: the
    // conversation holds what it held, and without one there is nothing to ask.
    $before = $http('POST', $endpoint('chatbot'), $visitor, 'action=poll&after=0');
    $asked = $http('POST', $endpoint('chatbot'), $visitor, 'action=again');
    $expect('asking again for an answer', $asked, 200);
    $after = $http('POST', $endpoint('chatbot'), $visitor, 'action=poll&after=0');
    if (isset($asked['json']['message']) || count((array) ($after['json']['messages'] ?? [])) !== count((array) ($before['json']['messages'] ?? [null]))) {
        $failures[] = 'asking again for an answer wrote a message: ' . substr($asked['body'], 0, 200) . ' then ' . substr($after['body'], 0, 200);
    }
    $expect('asking again without a conversation', $http('POST', $endpoint('chatbot'), $form, 'action=again'), 400);
    // Off for every group until the merchant asks for it.
    $expect('a new conversation of a visitor whose group has one at a time', $http('POST', $endpoint('chatbot'), $visitor, 'action=new'), 400);
    Configuration::updateValue(SomcpChatbot::GROUPS, (string) json_encode([(int) Configuration::get('PS_UNIDENTIFIED_GROUP') => ['on' => true, 'many' => true, 'tokens' => null]]));
    // A visitor starts again: the robot check first, then an empty
    // conversation. Asked twice, the empty one is
    // given back, without a check.
    $expect('a new conversation of a visitor without the robot check', $http('POST', $endpoint('chatbot'), $visitor, 'action=new'), 403);
    $solvedAgain = $solveChat($http('GET', $endpoint('chatbot', 'action=challenge'))['json']);
    $renewed = $http('POST', $endpoint('chatbot'), $visitor, http_build_query(['action' => 'new', 'altcha' => $solvedAgain]));
    $expect('a new conversation of a visitor', $renewed, 200);
    $idRenewed = (int) ($renewed['json']['id_conversation'] ?? 0);
    if ($idRenewed > 0) {
        $chatbotMade[] = $idRenewed;
    }
    // Behind the cookie he had, so both requests stay his.
    $newCookie = preg_match('/(?:^|\n)chat_session=([A-Za-z0-9_-]+);/', $renewed['headers']['set-cookie'] ?? '', $m) ? $m[1] : $chatCookie;
    if ($idRenewed <= 0 || $idRenewed === $idChat || $newCookie !== $chatCookie || ($renewed['json']['messages'] ?? null) !== []) {
        $failures[] = 'a new conversation of a visitor: expected another id, the same cookie and no message, read ' . substr($renewed['body'], 0, 200);
    }
    $twice = $http('POST', $endpoint('chatbot'), array_merge($form, ['Cookie: chat_session=' . $newCookie]), 'action=new');
    if ((int) ($twice['json']['id_conversation'] ?? 0) !== $idRenewed) {
        $failures[] = 'an empty conversation of a visitor is not given back: ' . substr($twice['body'], 0, 200);
    }
} finally {
    foreach ($chatbotMade as $idMade) {
        $db->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $idMade);
        $db->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $idMade);
    }
    $db->delete('somcp_provider', '`id_provider` = ' . $idChatbotProvider);
    Configuration::deleteByName(SomcpChatbot::PROVIDER);
    if ($chatbotProviderWas !== false && $chatbotProviderWas !== null) {
        Configuration::updateValue(SomcpChatbot::PROVIDER, $chatbotProviderWas);
    }
    Configuration::deleteByName(SomcpChatbot::ON);
    if ($chatbotWas !== false && $chatbotWas !== null) {
        Configuration::updateValue(SomcpChatbot::ON, $chatbotWas);
    }
    Configuration::deleteByName(SomcpChatbot::GROUPS);
    if ($chatbotGroupsWere !== false && $chatbotGroupsWere !== null) {
        Configuration::updateValue(SomcpChatbot::GROUPS, $chatbotGroupsWere);
    }
    foreach ($pageSettingsWere as $name => $was) {
        Configuration::updateValue($name, $was === false || $was === null ? '0' : $was);
    }
    $db->execute('DELETE FROM `' . $prefix . 'somcp_rate_limit`');
}

$missing = $http('POST', $mcpUrl, $json, $ping);
$expect('no token', $missing, 401);
if (stripos($missing['headers']['www-authenticate'] ?? '', 'Bearer') !== 0) {
    $failures[] = 'no token: the 401 does not tell the client where to sign in (WWW-Authenticate)';
}
$expect('forged token', $http('POST', $mcpUrl, $bearer(SomcpRandom::token()), $ping), 401);
$expect('token in the address instead of the header', $http('POST', $mcpUrl . '&access_token=' . urlencode($valid['access_token']), $json, $ping), 401);
$expect('token sent as Basic', $http('POST', $mcpUrl, array_merge($json, ['Authorization: Basic ' . $valid['access_token']]), $ping), 401);

$revoked = $pair($all);
SomcpOAuthToken::revokeFamily($revoked['family']);
$expect('revoked token', $http('POST', $mcpUrl, $bearer($revoked['access_token']), $ping), 401);

$expired = $pair($all);
$expireAccess($expired['access_token']);
$expect('expired token', $http('POST', $mcpUrl, $bearer($expired['access_token']), $ping), 401);

$foreign = $pair($all, 'https://attacker.example/module/somcp/mcp');
$expect('token minted for another server', $http('POST', $mcpUrl, $bearer($foreign['access_token']), $ping), 401);

$elsewhere = $pair($all);
$db->update('somcp_oauth_access_token', ['id_shop' => 999], "`token_hash` = '" . pSQL(SomcpRandom::hash($elsewhere['access_token'])) . "'");
$expect('token of another shop', $http('POST', $mcpUrl, $bearer($elsewhere['access_token']), $ping), 401);

$expect('page of another site calling with a valid token', $http('POST', $mcpUrl, array_merge($bearer($valid['access_token']), ['Origin: https://attacker.example']), $ping), 403);

$reader = $pair($readOnly);
$expect('read-only token calling a write tool', $http('POST', $mcpUrl, $bearer($reader['access_token']), $rpc('tools/call', [
    'name' => 'somcp_create_category',
    'arguments' => ['name' => 'Created by an attack'],
])), 403);
$expect('body that is not JSON', $http('POST', $mcpUrl, $bearer($valid['access_token']), '{"jsonrpc":'), 400);
$expect('batch of calls', $http('POST', $mcpUrl, $bearer($valid['access_token']), '[' . $ping . ',' . $ping . ']'), 400);

// ---------------------------------------------------------------------------
$section('Compact mode');
// The runners must refuse what a direct call refuses, and the search must show
// no more than the full list would: each is checked on what comes back, not
// only on the HTTP status, which is 200 for a tool error.
$compactWas = (string) Configuration::get(SomcpConfig::TOOLS_COMPACT);
Configuration::updateValue(SomcpConfig::TOOLS_COMPACT, '1');
$see = static function (string $what, bool $held, array $response) use (&$failures, &$checks): void {
    ++$checks;
    printf("  %s  %s\n", $held ? 'ok   ' : 'FAIL ', $what);
    if (!$held) {
        // An answer with no body says nothing by itself: its status tells a
        // crash of the server from a refusal.
        $failures[] = $what . ': ' . ($response['body'] !== ''
            ? substr($response['body'], 0, 300)
            : 'HTTP ' . (int) ($response['status'] ?? 0) . ', no body');
    }
};
$said = static function (array $response): string {
    return (string) ($response['json']['result']['content'][0]['text'] ?? '');
};
$failed = static function (array $response): bool {
    return ($response['json']['result']['isError'] ?? false) === true;
};
$run = static function (string $runner, string $tool, array $arguments = []) use ($rpc): string {
    return $rpc('tools/call', ['name' => $runner, 'arguments' => ['name' => $tool, 'arguments' => (object) $arguments]]);
};

$listed = $http('POST', $mcpUrl, $bearer($valid['access_token']), $rpc('tools/list'));
$names = array_column((array) ($listed['json']['result']['tools'] ?? []), 'name');
sort($names);
$see('the list carries the pinned tools and the four tools of compact mode', $names === [
    'somcp_download_file', 'somcp_ping', SomcpCompact::READ_TOOL, SomcpCompact::BATCH_TOOL, SomcpCompact::WRITE_TOOL, SomcpCompact::SEARCH_TOOL, 'somcp_upload_file',
], $listed);
$upload = array_values(array_filter((array) ($listed['json']['result']['tools'] ?? []), static function ($tool): bool {
    return is_array($tool) && ($tool['name'] ?? '') === 'somcp_upload_file';
}))[0] ?? [];
$see('the upload tool tells a client it takes a file of the conversation', ($upload['_meta']['openai/fileParams'] ?? null) === ['file'], $listed);

$searched = $http('POST', $mcpUrl, $bearer($reader['access_token']), $rpc('tools/call', [
    'name' => SomcpCompact::SEARCH_TOOL,
    'arguments' => ['names' => ['somcp_create_category', 'somcp_list_categories']],
]));
$answer = json_decode($said($searched), true);
$see('a search hides a tool the connection may not use', is_array($answer)
    && in_array('somcp_create_category', (array) ($answer['unknown'] ?? []), true)
    && !in_array('somcp_create_category', array_column((array) ($answer['tools'] ?? []), 'name'), true), $searched);

$wrongRunner = $http('POST', $mcpUrl, $bearer($valid['access_token']), $run(SomcpCompact::READ_TOOL, 'somcp_create_category', ['name' => 'Created by an attack']));
$see('the read runner refuses a tool that changes the shop', $failed($wrongRunner)
    && strpos($said($wrongRunner), SomcpCompact::WRITE_TOOL) !== false, $wrongRunner);
$expect('read-only token running a change through the write runner', $http('POST', $mcpUrl, $bearer($reader['access_token']), $run(
    SomcpCompact::WRITE_TOOL,
    'somcp_create_category',
    ['name' => 'Created by an attack']
)), 403);
$guessed = $http('POST', $mcpUrl, $bearer($valid['access_token']), $run(SomcpCompact::READ_TOOL, 'somcp_made_up_tool'));
$see('a made-up name is refused and pointed to the search', $failed($guessed)
    && strpos($said($guessed), SomcpCompact::SEARCH_TOOL) !== false, $guessed);
$looped = $http('POST', $mcpUrl, $bearer($valid['access_token']), $run(SomcpCompact::READ_TOOL, SomcpCompact::WRITE_TOOL));
$see('a runner refuses to run a runner', $failed($looped), $looped);
$read = $http('POST', $mcpUrl, $bearer($valid['access_token']), $run(SomcpCompact::READ_TOOL, 'somcp_list_order_statuses'));
$see('the read runner runs a read tool', $read['status'] === 200 && !$failed($read) && $said($read) !== '', $read);

$guide = $http('POST', $mcpUrl, $bearer($valid['access_token']), $rpc('prompts/get', ['name' => 'somcp-order-lookup']));
$see('a guide starts by saying how to run its tools', strpos(
    (string) ($guide['json']['result']['messages'][0]['content']['text'] ?? ''),
    '## How to call the tools of this guide'
) === 0, $guide);
$catalogue = $http('POST', $mcpUrl, $bearer($valid['access_token']), $rpc('prompts/get', ['name' => 'somcp-catalogue-manage']));
$see('a guide that sends files says the file tools are called directly', strpos(
    (string) ($catalogue['json']['result']['messages'][0]['content']['text'] ?? ''),
    'directly, as they are in your list: somcp_ping, somcp_upload_file, somcp_download_file'
) !== false, $catalogue);

Configuration::updateValue(SomcpConfig::TOOLS_COMPACT, '0');
$full = $http('POST', $mcpUrl, $bearer($valid['access_token']), $rpc('tools/list'));
$fullNames = array_column((array) ($full['json']['result']['tools'] ?? []), 'name');
$see('compact mode off lists the tools themselves', count($fullNames) > 6
    && !in_array(SomcpCompact::SEARCH_TOOL, $fullNames, true), $full);
Configuration::updateValue(SomcpConfig::TOOLS_COMPACT, $compactWas);

// ---------------------------------------------------------------------------
$section('Token endpoint');
$replayed = $code();
$issued = $redeem($replayed, $clientA, $verifier);
if ($expect('a code is exchanged by its client', $issued, 200)) {
    $issuedToken = (string) ($issued['json']['access_token'] ?? '');
    $expect('the token it gave is served', $http('POST', $mcpUrl, $bearer($issuedToken), $ping), 200);
    // The second use of a code is either a replay or a thief who got there
    // first: everything issued from it must stop working.
    $expect('replayed code', $redeem($replayed, $clientA, $verifier), 400);
    $expect('token issued before the replay is revoked', $http('POST', $mcpUrl, $bearer($issuedToken), $ping), 401);
}

$expect('code of another client', $redeem($code(), $clientB, $verifier), 400);
$expect('wrong PKCE verifier', $redeem($wrong = $code(), $clientA, SomcpRandom::token(48)), 400);
$expect('right verifier after a wrong one', $redeem($wrong, $clientA, $verifier), 400);
$expect('another redirect address', $redeem($code(), $clientA, $verifier, 'http://127.0.0.1:9/elsewhere'), 400);
$old = $code();
$db->update('somcp_oauth_code', ['expires_at' => '2000-01-01 00:00:00'], "`code_hash` = '" . pSQL(SomcpRandom::hash($old)) . "'");
$expect('expired code', $redeem($old, $clientA, $verifier), 400);
$expect('unknown client', $redeem($code(), 'somcp-' . SomcpRandom::token(16), $verifier), 401);

$refresh = static function (string $token) use ($http, $tokenUrl, $form, $clientA): array {
    return $http('POST', $tokenUrl, $form, http_build_query(['grant_type' => 'refresh_token', 'client_id' => $clientA, 'refresh_token' => $token]));
};
$start = $pair($all);
$next = $refresh($start['refresh_token']);
if ($expect('a refresh token is exchanged', $next, 200) && SomcpConfig::isOn(SomcpConfig::REFRESH_ROTATION)) {
    $expect('rotated refresh token presented again', $refresh($start['refresh_token']), 400);
    $expect('token issued after the reuse is revoked', $http('POST', $mcpUrl, $bearer((string) ($next['json']['access_token'] ?? '')), $ping), 401);
}

// A code or a rotated refresh token is good for one exchange, however the
// requests that carry it arrive: at most one token, and a grant whose
// credential was presented more than once is closed.
$onlyOnce = static function (string $what, array $answers) use (&$failures, &$checks, $granted, $http, $mcpUrl, $bearer, $ping): void {
    ++$checks;
    $tokens = $granted($answers);
    if (count($tokens) > 1) {
        $failures[] = sprintf('%s: %d tokens given for one credential', $what, count($tokens));
        echo "  FAIL  $what gives one token at most\n";

        return;
    }
    echo "  ok    $what gives one token at most\n";
    if ($tokens !== [] && count($answers) > 1) {
        // The other requests were refused as a second presentation, which
        // closes the grant: the one token given must not work either.
        ++$checks;
        $served = $http('POST', $mcpUrl, $bearer((string) $tokens[0]['json']['access_token']), $ping);
        if ($served['status'] !== 401) {
            $failures[] = sprintf('%s: the grant stays open after the credential was presented %d times (HTTP %d)', $what, count($answers), $served['status']);
            echo "  FAIL  $what closes the grant\n";
        } else {
            echo "  ok    $what closes the grant\n";
        }
    }
};
foreach ([2, 8] as $times) {
    $shared = $code();
    $exchange = http_build_query([
        'grant_type' => 'authorization_code',
        'client_id' => $clientA,
        'code' => $shared,
        'code_verifier' => $verifier,
        'redirect_uri' => 'http://127.0.0.1:9/callback',
    ]);
    $onlyOnce(sprintf('one code exchanged by %d requests at once', $times), $together(array_fill(0, $times, [$tokenUrl, $form, $exchange])));
}
if (SomcpConfig::isOn(SomcpConfig::REFRESH_ROTATION)) {
    foreach ([2, 8] as $times) {
        $shared = $pair($all);
        $exchange = http_build_query(['grant_type' => 'refresh_token', 'client_id' => $clientA, 'refresh_token' => $shared['refresh_token']]);
        $onlyOnce(sprintf('one refresh token exchanged by %d requests at once', $times), $together(array_fill(0, $times, [$tokenUrl, $form, $exchange])));
    }
}

// Signing out ends the session: once its refresh token is revoked, the
// access token issued with it stops working too, not when it expires.
$session = $pair($all);
$expect('the access token of a session is served', $http('POST', $mcpUrl, $bearer($session['access_token']), $ping), 200);
$expect('a refresh token is revoked', $http('POST', $endpoint('oauth', 'a=revoke'), $form, http_build_query([
    'client_id' => $clientA,
    'token' => $session['refresh_token'],
    'token_type_hint' => 'refresh_token',
])), 200);
$expect('the access token of a revoked session', $http('POST', $mcpUrl, $bearer($session['access_token']), $ping), 401);
$kept = $pair($all);
$http('POST', $endpoint('oauth', 'a=revoke'), $form, http_build_query([
    'client_id' => $clientB,
    'token' => $kept['refresh_token'],
    'token_type_hint' => 'refresh_token',
]));
$expect('a session another client tried to revoke', $http('POST', $mcpUrl, $bearer($kept['access_token']), $ping), 200);

// ---------------------------------------------------------------------------
$section('Sign-in and registration');
// The consent page is off by default: then even a valid request is a 404.
SomcpConfig::set(SomcpConfig::CONSENT_PAGE, '0');
$expect('valid request while the consent page is switched off', $http('GET', $endpoint('authorize', http_build_query([
    'response_type' => 'code',
    'client_id' => $clientA,
    'redirect_uri' => 'http://127.0.0.1:9/callback',
    'code_challenge' => $challenge,
    'code_challenge_method' => 'S256',
])), ['Accept: text/html']), 404);
SomcpConfig::set(SomcpConfig::CONSENT_PAGE, '1');
$authorize = $http('GET', $endpoint('authorize', http_build_query([
    'response_type' => 'code',
    'client_id' => $clientA,
    'redirect_uri' => 'https://attacker.example/callback',
    'code_challenge' => $challenge,
    'code_challenge_method' => 'S256',
    'state' => 'attack',
])));
++$checks;
$location = $authorize['headers']['location'] ?? '';
if (stripos($location, 'attacker.example') !== false) {
    $failures[] = 'sign-in page redirects to an address the client never registered: ' . $location;
    echo "  FAIL  sign-in page with an unregistered redirect address: sent to $location\n";
} else {
    echo "  ok    sign-in page with an unregistered redirect address ({$authorize['status']}, not sent there)\n";
}
$expect('sign-in page with an unregistered redirect address', $authorize, 404);
// Opened by hand, the address is a dead link like any other: nothing says the
// module is there. The diagnostic's pass, which only the shop can write, is
// what still shows the module's page - and a forged or stale one does not.
$expect('sign-in page opened with no request', $http('GET', $endpoint('authorize'), ['Accept: text/html']), 404);
$pass = SomcpGuard::probe();
$stale = (string) (time() - 1);
$staleSignature = hash_hmac('sha256', 'probe|' . $stale, (string) Configuration::get(SomcpConfig::PROBE_KEY));
$withPass = static function (string $pass) use ($http, $endpoint): array {
    return $http('GET', $endpoint('authorize', 'somcp_probe=' . rawurlencode($pass)), ['Accept: text/html']);
};
$expect('sign-in page opened with a forged diagnostic pass', $withPass((time() + 60) . '.' . str_repeat('0', 64)), 404);
$expect('sign-in page opened with an expired diagnostic pass', $withPass($stale . '.' . $staleSignature), 404);
$probed = $withPass($pass);
// The diagnostic's Sign-in page line looks for this marker: if the template
// loses it, every shop reports a false error.
++$checks;
if ($probed['status'] !== 200 || strpos($probed['body'], 'id="somcp-authorize"') === false) {
    $failures[] = 'the sign-in page opened with the diagnostic pass does not show the module page: ' . $probed['status'];
    echo "  FAIL  sign-in page opened with the diagnostic pass ({$probed['status']})\n";
} else {
    echo "  ok    sign-in page opened with the diagnostic pass\n";
}
++$checks;
if (strtoupper($probed['headers']['x-frame-options'] ?? '') !== 'DENY') {
    $failures[] = 'sign-in page can be shown inside a frame by another site (no X-Frame-Options: DENY)';
    echo "  FAIL  sign-in page refuses to be framed\n";
} else {
    echo "  ok    sign-in page refuses to be framed\n";
}
$expect('client registering a plain-http address on the internet', $http('POST', $endpoint('oauth', 'a=register'), $json, (string) json_encode([
    'client_name' => 'Attack test',
    'redirect_uris' => ['http://attacker.example/callback'],
])), 400);

// ---------------------------------------------------------------------------
$section('Allowed return addresses');
$adminFolder = basename((string) _PS_ADMIN_DIR_);
$hostsBefore = SomcpConfig::get(SomcpConfig::REDIRECT_HOSTS);
$registerHttps = static function (string $uri) use ($http, $endpoint, $json): array {
    return $http('POST', $endpoint('oauth', 'a=register'), $json, (string) json_encode([
        'client_name' => 'Attack test',
        'redirect_uris' => [$uri],
    ]));
};
$expect('client registering a host that is not on the list', $registerHttps('https://attacker.example/callback'), 400);
// The module checks the host and the browser then follows the address as it
// is: an address it could read two ways, or one that carries a user name, is
// refused, whatever host it seems to name.
$expect('client registering a listed host after a backslash', $registerHttps('https://attacker.example\\@claude.ai/callback'), 400);
$expect('client registering a listed host with a user name', $registerHttps('https://attacker.example@claude.ai/callback'), 400);
// The same check runs on every authorization request, for clients stored
// before it existed.
foreach ([
    'https://attacker.example\\@claude.ai/callback' => false,
    'https://attacker.example@claude.ai/callback' => false,
    "https://claude.ai\t/callback" => false,
    'https://claude.ai/api/mcp/auth_callback' => true,
    'http://127.0.0.1:9/callback' => true,
] as $address => $allowed) {
    ++$checks;
    $label = ($allowed ? 'return address accepted at sign-in: ' : 'return address refused at sign-in: ') . json_encode($address);
    if (SomcpOAuthClient::redirectHostAllowed($address) !== $allowed) {
        $failures[] = $label;
        echo "  FAIL  $label\n";
    } else {
        echo "  ok    $label\n";
    }
}
SomcpConfig::set(SomcpConfig::REDIRECT_HOSTS, SomcpConfig::clean(SomcpConfig::REDIRECT_HOSTS, ''));
$expect('client registering a known host while the list is empty', $registerHttps('https://claude.ai/api/mcp/auth_callback'), 400);
// A client registered while its host was allowed, then the host taken off
// the list: the check at sign-in time is what stops it, not the registration.
SomcpConfig::set(SomcpConfig::REDIRECT_HOSTS, 'partner.example');
$partner = SomcpOAuthClient::register([
    'client_name' => 'Attack test partner',
    'redirect_uris' => ['https://partner.example/callback'],
]);
SomcpConfig::set(SomcpConfig::REDIRECT_HOSTS, $hostsBefore);
if ($partner === null) {
    ++$checks;
    $failures[] = 'could not register the partner test client while its host was allowed';
    echo "  FAIL  partner test client registered\n";
} else {
    $offList = $http('GET', $endpoint('authorize', http_build_query([
        'response_type' => 'code',
        'client_id' => (string) $partner['client_id'],
        'redirect_uri' => 'https://partner.example/callback',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'state' => 'attack',
    ])), ['Accept: text/html']);
    $expect('sign-in page for a return address taken off the list', $offList, 404);
    // The shop's own 404 repeats the address it was asked for in its links
    // (languages, canonical), so the host typed by the caller may show up:
    // what must never show up is anything the caller did not already know.
    ++$checks;
    if ($adminFolder !== '' && stripos($offList['body'] . implode(' ', $offList['headers']), $adminFolder) !== false) {
        $failures[] = 'the refusal for a return address off the list names the administration folder';
        echo "  FAIL  refusal says nothing\n";
    } else {
        echo "  ok    refusal says nothing\n";
    }
}

// ---------------------------------------------------------------------------
$section('Signing in on the authorization page');
// An employee whose password the test knows, removed at the end.
$signinPassword = 'Attack-' . bin2hex(random_bytes(8));
$signinEmployee = new Employee();
$signinEmployee->firstname = 'Attack';
$signinEmployee->lastname = 'Signin';
$signinEmployee->email = 'attack-signin-' . bin2hex(random_bytes(4)) . '@example.com';
$signinEmployee->passwd = password_hash($signinPassword, PASSWORD_BCRYPT);
$signinEmployee->id_profile = (int) _PS_ADMIN_PROFILE_;
$signinEmployee->id_lang = (int) Configuration::get('PS_LANG_DEFAULT');
$signinEmployee->active = true;
$signinEmployee->add();

$cookieOf = static function (array $response): string {
    $line = (string) ($response['headers']['set-cookie'] ?? '');

    return preg_match('/' . preg_quote(SomcpOAuthServer::REQUEST_COOKIE, '/') . '=([^;]+)/', $line, $m) ? $m[1] : '';
};
$csrfOf = static function (array $response): string {
    return preg_match('/name="somcp_csrf" value="([^"]+)"/', $response['body'], $m) ? html_entity_decode($m[1]) : '';
};
$adminLeaks = [];
$noAdmin = static function (string $what, array $response) use (&$adminLeaks, $adminFolder): void {
    if ($adminFolder !== '' && stripos($response['body'] . ' ' . implode(' ', $response['headers']), $adminFolder) !== false) {
        $adminLeaks[] = $what;
    }
};
// The anti-robot check, solved the way the visitor's browser does. A browser
// has no deadline: after four failures the check is nine times harder, and
// the library's default 30 seconds is not always enough on a busy runner.
// A check given up on is refused before anything is counted, and a guess
// lost that way would let the blocks below fail at random.
$solve = static function (array $page): string {
    if (!preg_match('/challenge="([^"]+)"/', $page['body'], $m)) {
        return '';
    }
    $challenge = AltchaOrg\Altcha\Challenge::fromArray((array) json_decode(html_entity_decode($m[1]), true));
    $altcha = new AltchaOrg\Altcha\Altcha();
    $solution = $altcha->solveChallenge(new AltchaOrg\Altcha\SolveChallengeOptions(
        algorithm: new AltchaOrg\Altcha\Algorithm\Pbkdf2(),
        challenge: $challenge,
        timeout: 120.0,
    ));

    return $solution === null ? '' : (new AltchaOrg\Altcha\Payload($challenge, $solution))->toBase64();
};
// Counters left by an earlier run would block the sign-ins below.
$db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
$authorizeUrl = $endpoint('authorize');
$started = $http('GET', $endpoint('authorize', http_build_query([
    'response_type' => 'code',
    'client_id' => $clientA,
    'redirect_uri' => 'http://127.0.0.1:9/callback',
    'code_challenge' => $challenge,
    'code_challenge_method' => 'S256',
    'state' => 'signin',
])), ['Accept: text/html']);
$noAdmin('sign-in page', $started);
$requestCookie = $cookieOf($started);
$csrf = $csrfOf($started);
++$checks;
if ($started['status'] !== 200 || $requestCookie === '' || $csrf === '' || strpos($started['body'], 'somcp_password') === false) {
    $failures[] = sprintf(
        'the authorization page does not show the sign-in form for a valid request (HTTP %d, request cookie %s, form token %s, password field %s)',
        $started['status'],
        $requestCookie === '' ? 'missing' : 'set',
        $csrf === '' ? 'missing' : 'present',
        strpos($started['body'], 'somcp_password') === false ? 'missing' : 'present'
    );
    echo "  FAIL  sign-in form shown\n";
} else {
    echo "  ok    sign-in form shown\n";
    $withCookie = array_merge($form, ['Cookie: ' . SomcpOAuthServer::REQUEST_COOKIE . '=' . $requestCookie]);
    // The page the last answer showed: its anti-robot challenge is the one to
    // solve for the next attempt.
    $lastPage = $started;
    $signin = static function (string $email, string $password, string $token, ?string $captcha = null) use ($http, $authorizeUrl, $withCookie, $solve, &$lastPage): array {
        $response = $http('POST', $authorizeUrl, $withCookie, http_build_query([
            'somcp_step' => 'signin',
            'somcp_csrf' => $token,
            'somcp_email' => $email,
            'somcp_password' => $password,
            'somcp_altcha' => $captcha ?? $solve($lastPage),
        ]));
        if (strpos($response['body'], 'challenge="') !== false) {
            $lastPage = $response;
        }

        return $response;
    };
    $refusedPage = static function (string $what, array $response) use (&$failures, &$checks): void {
        ++$checks;
        if ($response['status'] !== 200 || isset($response['headers']['location']) || strpos($response['body'], 'somcp_password') === false) {
            $failures[] = $what . ': not refused on the sign-in page (HTTP ' . $response['status'] . ')';
            echo "  FAIL  $what\n";
        } else {
            echo "  ok    $what\n";
        }
    };
    $wrong = $signin((string) $signinEmployee->email, 'not-the-password', $csrf);
    $refusedPage('wrong password', $wrong);
    $noAdmin('wrong password', $wrong);
    $unknown = $signin('nobody-' . bin2hex(random_bytes(4)) . '@example.com', $signinPassword, $csrf);
    $refusedPage('unknown email', $unknown);
    // The two refusals must read the same, or the page tells which emails exist.
    ++$checks;
    // The form token and the anti-robot challenge change on every page.
    if (preg_replace('/(value|challenge)="[^"]*"/', '', $wrong['body']) !== preg_replace('/(value|challenge)="[^"]*"/', '', $unknown['body'])) {
        $failures[] = 'a wrong password and an unknown email are not answered with the same page';
        echo "  FAIL  same answer for a wrong password and an unknown email\n";
    } else {
        echo "  ok    same answer for a wrong password and an unknown email\n";
    }
    // The same page, and the same time: PrestaShop only hashes a password
    // when an active employee has the e-mail. The work of a comparison is
    // measured here, on the machine that serves the shop, and two refusals
    // may differ by half of it at most.
    $timed = static function (string $email) use ($http, $authorizeUrl, $withCookie, $solve, &$lastPage, $csrf, $db): float {
        // The limits would answer in place of the sign-in.
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
        // Solved before the clock starts: it is the visitor's work.
        $body = http_build_query([
            'somcp_step' => 'signin',
            'somcp_csrf' => $csrf,
            'somcp_email' => $email,
            'somcp_password' => 'not-the-password',
            'somcp_altcha' => $solve($lastPage),
        ]);
        $start = microtime(true);
        $response = $http('POST', $authorizeUrl, $withCookie, $body);
        $taken = microtime(true) - $start;
        if (strpos($response['body'], 'challenge="') !== false) {
            $lastPage = $response;
        }

        return $taken;
    };
    $median = static function (array $times): float {
        sort($times);

        return $times[(int) (count($times) / 2)];
    };
    $cost = (int) (password_get_info((string) $signinEmployee->passwd)['options']['cost'] ?? 10);
    $nobody = 'nobody-' . bin2hex(random_bytes(4)) . '@example.com';
    $hashTimes = $known = $unknown = $off = [];
    // Compared round by round, the median of the differences kept, never the
    // difference of the medians: a shared runner is slow for seconds at a
    // time, and the median of one series then falls in a slow round and that
    // of another in a fast one, which failed runs where nothing had changed.
    // A refusal that skips the comparison differs by it in every round.
    $gap = static function (array $one, array $other) use ($median): float {
        return abs($median(array_map(static function (float $a, float $b): float {
            return $a - $b;
        }, $one, $other)));
    };
    $apart = static function () use (&$known, &$unknown, &$off, &$hashTimes, $gap, $median): bool {
        $margin = $median($hashTimes) / 2;

        return $gap($known, $unknown) > $margin || $gap($known, $off) > $margin;
    };
    // One of each in turn, the comparison measured among them: a server that
    // warms up or slows down between two series would otherwise read as a
    // difference between them.
    // Nine rounds settle it on a quiet machine. Found apart, they are judged
    // again with eighteen more, all twenty-seven counted and the margin the
    // same: what a busy runner adds to a request evens out over more rounds,
    // where a comparison that is skipped is still missing from each.
    for ($round = 0; $round < 9 || ($round < 27 && ($round > 9 || $apart())); ++$round) {
        $hashStart = microtime(true);
        password_hash('not-the-password', PASSWORD_BCRYPT, ['cost' => $cost]);
        $hashTimes[] = microtime(true) - $hashStart;
        $known[] = $timed((string) $signinEmployee->email);
        $unknown[] = $timed($nobody);
        $signinEmployee->active = false;
        $signinEmployee->update();
        $off[] = $timed((string) $signinEmployee->email);
        $signinEmployee->active = true;
        $signinEmployee->update();
    }
    $knownTime = $median($known);
    $unknownTime = $median($unknown);
    $offTime = $median($off);
    $hashTime = $median($hashTimes);
    ++$checks;
    if ($apart()) {
        $failures[] = sprintf(
            'a refused sign-in does not take the same time whatever the e-mail: %d ms for an active employee, %d ms for an unknown e-mail (%d ms apart in a round), %d ms for an account switched off (%d ms apart; a comparison costs %d ms; %d rounds)',
            $knownTime * 1000,
            $unknownTime * 1000,
            $gap($known, $unknown) * 1000,
            $offTime * 1000,
            $gap($known, $off) * 1000,
            $hashTime * 1000,
            count($known)
        );
        echo "  FAIL  same time for a wrong password, an unknown email and an account switched off\n";
    } else {
        printf("  ok    same time for a wrong password, an unknown email and an account switched off (%d, %d, %d ms)\n", $knownTime * 1000, $unknownTime * 1000, $offTime * 1000);
    }
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    $refusedPage('right password without the form token', $signin((string) $signinEmployee->email, $signinPassword, 'forged'));
    $refusedPage('right password without the anti-robot check', $signin((string) $signinEmployee->email, $signinPassword, $csrf, ''));
    // Failures counted again; the counter starts again so the checks below
    // stay under the block, which has its own check further down.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    $usedOnce = $solve($lastPage);
    $refusedPage('wrong password with a solved check', $signin((string) $signinEmployee->email, 'still-not-it', $csrf, $usedOnce));
    $refusedPage('right password with a check already used', $signin((string) $signinEmployee->email, $signinPassword, $csrf, $usedOnce));

    $requiredBefore = SomcpConfig::get(SomcpConfig::REQUIRED_PROFILE);
    $otherProfile = (int) Db::getInstance()->getValue('SELECT `id_profile` FROM `' . _DB_PREFIX_ . 'profile` WHERE `id_profile` <> ' . (int) _PS_ADMIN_PROFILE_);
    if ($otherProfile > 0) {
        // A super administrator always passes the required profile, so the
        // test employee is moved to another profile for this one check.
        $signinEmployee->id_profile = $otherProfile;
        $signinEmployee->update();
        SomcpConfig::set(SomcpConfig::REQUIRED_PROFILE, (string) _PS_ADMIN_PROFILE_);
        $refusedPage('right password on a profile not allowed to connect assistants', $signin((string) $signinEmployee->email, $signinPassword, $csrf));
        SomcpConfig::set(SomcpConfig::REQUIRED_PROFILE, $requiredBefore);
        $signinEmployee->id_profile = (int) _PS_ADMIN_PROFILE_;
        $signinEmployee->update();
    }

    $signedIn = $signin((string) $signinEmployee->email, $signinPassword, $csrf);
    $expect('right email and password', $signedIn, 302);
    $noAdmin('after signing in', $signedIn);

    // The password leads to the code e-mailed to the employee, not to the
    // consent. The test cannot read the e-mail, so it writes a code of its
    // own over the one sent - what only someone with the database could do.
    $codePage = $http('GET', $authorizeUrl, $withCookie);
    ++$checks;
    if ($codePage['status'] !== 200 || strpos($codePage['body'], 'data-somcp-state="otp"') === false || strpos($codePage['body'], 'value="allow"') !== false) {
        $failures[] = 'after the password, the page does not ask for the e-mailed code (HTTP ' . $codePage['status'] . ')';
        echo "  FAIL  the password leads to the code page, not the consent\n";
    } else {
        echo "  ok    the password leads to the code page, not the consent\n";
    }
    $codeCsrf = $csrfOf($codePage);
    $pending = SomcpOAuthServer::loadPendingRequest($requestCookie);
    $setCode = static function (string $code) use ($db, $pending): void {
        $db->update('somcp_oauth_request', [
            'otp_hash' => pSQL(SomcpOAuthServer::otpHash((int) $pending['id_request'], $code)),
            'otp_expires_at' => pSQL(date('Y-m-d H:i:s', time() + 600)),
            'otp_tries' => 0,
        ], '`id_request` = ' . (int) $pending['id_request']);
    };
    $typeCode = static function (string $code, string $token, string $step = 'otp') use ($http, $authorizeUrl, $withCookie): array {
        return $http('POST', $authorizeUrl, $withCookie, http_build_query([
            'somcp_step' => $step,
            'somcp_csrf' => $token,
            'somcp_otp' => str_split($code),
        ]));
    };
    $setCode('482913');
    $expect('consent posted before the code was typed', $http('POST', $authorizeUrl, $withCookie, http_build_query([
        'somcp_step' => 'consent',
        'somcp_csrf' => $codeCsrf,
        'decision' => 'allow',
    ])), 200);
    $wrongCode = $typeCode('000000', $codeCsrf);
    ++$checks;
    if ($wrongCode['status'] !== 200 || strpos($wrongCode['body'], 'data-somcp-state="otp"') === false || isset($wrongCode['headers']['location'])) {
        $failures[] = 'a wrong code is not refused on the code page (HTTP ' . $wrongCode['status'] . ')';
        echo "  FAIL  wrong code refused\n";
    } else {
        echo "  ok    wrong code refused\n";
    }
    $expect('a new code asked for before the wait is over', $typeCode('', $codeCsrf, 'resend'), 302);
    ++$checks;
    if ((int) $db->getValue('SELECT `otp_sends` FROM `' . _DB_PREFIX_ . 'somcp_oauth_request` WHERE `id_request` = ' . (int) $pending['id_request']) !== 1) {
        $failures[] = 'a new code was sent before the wait was over';
        echo "  FAIL  no new code before the wait is over\n";
    } else {
        echo "  ok    no new code before the wait is over\n";
    }
    $expect('right code', $typeCode('482913', $codeCsrf), 302);
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');

    $consentPage = $http('GET', $authorizeUrl, $withCookie);
    $noAdmin('consent page', $consentPage);
    $consentCsrf = $csrfOf($consentPage);
    ++$checks;
    if ($consentPage['status'] !== 200 || strpos($consentPage['body'], 'value="allow"') === false || strpos($consentPage['body'], '127.0.0.1') === false) {
        $failures[] = 'after signing in, the consent page with the return host is not shown (HTTP ' . $consentPage['status'] . ')';
        echo "  FAIL  consent page shown with the return host\n";
    } else {
        echo "  ok    consent page shown with the return host\n";
    }
    ++$checks;
    if ($consentCsrf === '' || hash_equals($csrf, $consentCsrf) || hash_equals($codeCsrf, $consentCsrf)) {
        $failures[] = 'the form token is not renewed at sign-in and again at the code';
        echo "  FAIL  form token renewed at sign-in\n";
    } else {
        echo "  ok    form token renewed at sign-in\n";
    }
    $consent = static function (string $token) use ($http, $authorizeUrl, $withCookie): array {
        return $http('POST', $authorizeUrl, $withCookie, http_build_query([
            'somcp_step' => 'consent',
            'somcp_csrf' => $token,
            'decision' => 'allow',
        ]));
    };
    $stale = $consent($csrf);
    ++$checks;
    if (isset($stale['headers']['location'])) {
        $failures[] = 'the consent was accepted with the form token shown before signing in';
        echo "  FAIL  consent with the token from before the sign-in\n";
    } else {
        echo "  ok    consent with the token from before the sign-in\n";
    }
    $logBefore = (int) $db->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'somcp_log`');
    $granted = $consent($consentCsrf);
    // The e-mail about the new connection: whether the shop can deliver it
    // depends on its mail settings, but building it must not fail.
    $mailError = (string) $db->getValue('SELECT `message` FROM `' . _DB_PREFIX_ . 'somcp_log`'
        . " WHERE `event` = 'new_assistant_mail_failed' AND `id_log` > " . $logBefore
        . " AND `message` <> 'the shop did not send the e-mail'");
    ++$checks;
    if ($mailError !== '') {
        $failures[] = 'the e-mail about a new connection could not be built: ' . $mailError;
        echo "  FAIL  e-mail about the new connection built\n";
    } else {
        echo "  ok    e-mail about the new connection built\n";
    }
    $location = (string) ($granted['headers']['location'] ?? '');
    ++$checks;
    if ($granted['status'] !== 302 || strpos($location, 'http://127.0.0.1:9/callback?') !== 0 || strpos($location, 'code=') === false) {
        $failures[] = 'allowing the connection does not send a code back to the assistant: ' . $location;
        echo "  FAIL  code sent back to the assistant\n";
    } else {
        echo "  ok    code sent back to the assistant\n";
        parse_str((string) parse_url($location, PHP_URL_QUERY), $back);
        $expect('code from the page redeemed with its verifier', $redeem((string) ($back['code'] ?? ''), $clientA, $verifier), 200);
    }
    $replayed = $consent($consentCsrf);
    ++$checks;
    if (isset($replayed['headers']['location'])) {
        $failures[] = 'the same consent was accepted twice';
        echo "  FAIL  consent sent a second time\n";
    } else {
        echo "  ok    consent sent a second time\n";
    }

    // The code switched off, as on a test shop: the password leads to the
    // consent at once, a code page still open too, and no code is made.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    SomcpConfig::set(SomcpConfig::CONSENT_CODE, '0');
    try {
        $plain = $http('GET', $endpoint('authorize', http_build_query([
            'response_type' => 'code',
            'client_id' => $clientA,
            'redirect_uri' => 'http://127.0.0.1:9/callback',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'plain',
        ])), ['Accept: text/html']);
        $plainCookie = $cookieOf($plain);
        $plainHeaders = array_merge($form, ['Cookie: ' . SomcpOAuthServer::REQUEST_COOKIE . '=' . $plainCookie]);
        $post = static function (array $fields) use ($http, $authorizeUrl, $plainHeaders): array {
            return $http('POST', $authorizeUrl, $plainHeaders, http_build_query($fields));
        };
        $early = $post(['somcp_step' => 'consent', 'somcp_csrf' => $csrfOf($plain), 'decision' => 'allow']);
        $wrong = $post(['somcp_step' => 'signin', 'somcp_csrf' => $csrfOf($plain), 'somcp_email' => (string) $signinEmployee->email, 'somcp_password' => 'not-it', 'somcp_altcha' => $solve($plain)]);
        $skipped = $post(['somcp_step' => 'otp', 'somcp_csrf' => $csrfOf($plain), 'somcp_otp' => str_split('000000')]);
        $unsigned = SomcpOAuthServer::loadPendingRequest($plainCookie);
        ++$checks;
        if (isset($early['headers']['location']) || isset($wrong['headers']['location']) || (int) ($unsigned['id_employee'] ?? 1) !== 0 || (int) ($unsigned['otp_verified'] ?? 1) !== 0
            || strpos((string) ($skipped['headers']['location'] ?? ''), 'code=') !== false) {
            $failures[] = 'without the code by e-mail, the consent opens before the password';
            echo "  FAIL  no code by e-mail: nothing opens before the password\n";
        } else {
            echo "  ok    no code by e-mail: nothing opens before the password\n";
        }
        $post(['somcp_step' => 'signin', 'somcp_csrf' => $csrfOf($plain), 'somcp_email' => (string) $signinEmployee->email, 'somcp_password' => $signinPassword, 'somcp_altcha' => $solve($wrong)]);
        $hop = $http('GET', $authorizeUrl, $plainHeaders);
        $plainConsent = $http('GET', $authorizeUrl, $plainHeaders);
        $signed = SomcpOAuthServer::loadPendingRequest($plainCookie);
        ++$checks;
        if ($hop['status'] !== 302 || $plainConsent['status'] !== 200 || strpos($plainConsent['body'], 'value="allow"') === false
            || (int) ($signed['otp_sends'] ?? 1) !== 0 || $csrfOf($plainConsent) === '' || $csrfOf($plainConsent) === $csrfOf($plain)) {
            $failures[] = 'without the code by e-mail, the password does not lead to the consent (HTTP ' . $hop['status'] . ' then ' . $plainConsent['status'] . ')';
            echo "  FAIL  no code by e-mail: the password leads to the consent\n";
        } else {
            echo "  ok    no code by e-mail: the password leads to the consent\n";
        }
    } finally {
        SomcpConfig::set(SomcpConfig::CONSENT_CODE, '1');
    }

    // Guessing: five wrong passwords, then the right one is refused too.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    $again = $http('GET', $endpoint('authorize', http_build_query([
        'response_type' => 'code',
        'client_id' => $clientA,
        'redirect_uri' => 'http://127.0.0.1:9/callback',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'state' => 'guess',
    ])), ['Accept: text/html']);
    $withCookie = array_merge($form, ['Cookie: ' . SomcpOAuthServer::REQUEST_COOKIE . '=' . $cookieOf($again)]);
    $lastPage = $again;
    $guessCsrf = $csrfOf($again);
    // $forwarded is the X-Forwarded-For a proxy in front of the shop would
    // pass on: what the visitor wrote, then the address the proxy saw.
    $guess = static function (string $password, string $forwarded = '') use ($http, $authorizeUrl, &$withCookie, $solve, &$lastPage, $guessCsrf, $signinEmployee, &$failures): array {
        $headers = $forwarded === '' ? $withCookie : array_merge($withCookie, ['X-Forwarded-For: ' . $forwarded]);
        // An unsolved check is refused without counting the guess: say so
        // here, or the block that fails further down points at the guard.
        $captcha = $solve($lastPage);
        if ($captcha === '' && strpos($lastPage['body'], 'challenge="') !== false) {
            $failures[] = sprintf('the anti-robot check could not be solved for the guess "%s", so it was not counted', $password);
        }
        $response = $http('POST', $authorizeUrl, $headers, http_build_query([
            'somcp_step' => 'signin',
            'somcp_csrf' => $guessCsrf,
            'somcp_email' => (string) $signinEmployee->email,
            'somcp_password' => $password,
            'somcp_altcha' => $captcha,
        ]));
        if (strpos($response['body'], 'challenge="') !== false) {
            $lastPage = $response;
        }

        return $response;
    };
    // However the sign-ins arrive, no more passwords are compared than the
    // limit allows, each one with its own solved check, and the right
    // password sent once they are in is refused. It is not sent among them:
    // requests sent at once arrive in any order, and a right password that
    // arrives within the limit is rightly let in, which signs the session in
    // and leaves every guess below on another page.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    $logStart = (int) $db->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'somcp_log`');
    $wave = [];
    $waveSize = SomcpGuard::SIGNIN_ATTEMPTS + 7;
    for ($i = 1; $i <= $waveSize; ++$i) {
        $page = $http('GET', $authorizeUrl, $withCookie);
        $wave[] = [$authorizeUrl, $withCookie, http_build_query([
            'somcp_step' => 'signin',
            'somcp_csrf' => $guessCsrf,
            'somcp_email' => (string) $signinEmployee->email,
            'somcp_password' => 'wave-' . $i,
            'somcp_altcha' => $solve($page),
        ])];
    }
    $together($wave);
    $compared = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_log`'
        . ' WHERE `id_log` > ' . $logStart . " AND `event` IN ('signin_refused', 'signin_succeeded')"
        . " AND (`event` = 'signin_succeeded' OR `message` LIKE 'wrong email%')");
    ++$checks;
    if ($compared > SomcpGuard::SIGNIN_ATTEMPTS) {
        $failures[] = sprintf('%d sign-ins at once: %d passwords compared (limit %d)', $waveSize, $compared, SomcpGuard::SIGNIN_ATTEMPTS);
        echo "  FAIL  sign-ins at once stay within the limit\n";
    } else {
        printf("  ok    sign-ins at once stay within the limit (%d compared)\n", $compared);
    }
    $expect('right password after sign-ins sent at once', $guess($signinPassword), 429);
    // One solved check is good for one sign-in, however often it is posted.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    $logStart = (int) $db->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'somcp_log`');
    $once = $solve($http('GET', $authorizeUrl, $withCookie));
    $together(array_fill(0, 8, [$authorizeUrl, $withCookie, http_build_query([
        'somcp_step' => 'signin',
        'somcp_csrf' => $guessCsrf,
        'somcp_email' => (string) $signinEmployee->email,
        'somcp_password' => 'one-check',
        'somcp_altcha' => $once,
    ])]));
    $passed = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_log`'
        . ' WHERE `id_log` > ' . $logStart . " AND `event` = 'signin_refused' AND `message` LIKE 'wrong email%'");
    ++$checks;
    if ($passed > 1) {
        $failures[] = sprintf('one solved check posted 8 times at once let %d sign-ins through', $passed);
        echo "  FAIL  one solved check, one sign-in\n";
    } else {
        echo "  ok    one solved check, one sign-in\n";
    }
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');

    for ($i = 1; $i <= SomcpGuard::SIGNIN_ATTEMPTS - 1; ++$i) {
        $guess('guess-' . $i);
    }
    $expect('fifth wrong password blocks the address', $guess('guess-5'), 429);
    $blocked = $guess($signinPassword);
    $expect('right password from a blocked address', $blocked, 429);
    $noAdmin('blocked address', $blocked);

    // The shop sees these requests from its own network, as behind a proxy.
    // The address the visitor writes at the front of X-Forwarded-For changes
    // with each guess; the one the proxy appended does not, and is counted.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    for ($i = 1; $i <= SomcpGuard::SIGNIN_ATTEMPTS - 1; ++$i) {
        $guess('spoof-' . $i, '81.56.20.' . $i . ', 81.56.10.9');
    }
    $expect('fifth wrong password with a new forged address in front', $guess('spoof-5', '81.56.20.5, 81.56.10.9'), 429);

    // An IPv6 connection holds a whole /64: moving inside it is no new address.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    for ($i = 1; $i <= SomcpGuard::SIGNIN_ATTEMPTS - 1; ++$i) {
        $guess('six-' . $i, '2a01:e0a:1:2::' . $i);
    }
    $expect('fifth wrong password from another address of the same IPv6 /64', $guess('six-5', '2a01:e0a:1:2::ff'), 429);

    // A new address for each guess, as through rotating proxies: the account
    // tried is what stops it, and then even the right password is refused.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    for ($i = 1; $i <= SomcpGuard::ACCOUNT_ATTEMPTS - 1; ++$i) {
        $guess('rotate-' . $i, '81.56.30.' . $i);
    }
    $expect('tenth wrong password on one account from ten addresses', $guess('rotate-10', '81.56.30.10'), 429);
    $expect('right password on a blocked account from a fresh address', $guess($signinPassword, '81.56.31.1'), 429);

    // Three codes, no fourth: the last one mistyped five times closes the
    // request, and its link leads nowhere after that.
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
    $third = $http('GET', $endpoint('authorize', http_build_query([
        'response_type' => 'code',
        'client_id' => $clientA,
        'redirect_uri' => 'http://127.0.0.1:9/callback',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'state' => 'codes',
    ])), ['Accept: text/html']);
    $thirdCookie = $cookieOf($third);
    $thirdHeaders = array_merge($form, ['Cookie: ' . SomcpOAuthServer::REQUEST_COOKIE . '=' . $thirdCookie]);
    $http('POST', $authorizeUrl, $thirdHeaders, http_build_query([
        'somcp_step' => 'signin',
        'somcp_csrf' => $csrfOf($third),
        'somcp_email' => (string) $signinEmployee->email,
        'somcp_password' => $signinPassword,
        'somcp_altcha' => $solve($third),
    ]));
    $thirdRequest = SomcpOAuthServer::loadPendingRequest($thirdCookie);
    $db->update('somcp_oauth_request', [
        'otp_hash' => pSQL(SomcpOAuthServer::otpHash((int) ($thirdRequest['id_request'] ?? 0), '135790')),
        'otp_expires_at' => pSQL(date('Y-m-d H:i:s', time() + 600)),
        'otp_sends' => 3,
        'otp_tries' => 0,
    ], '`id_request` = ' . (int) ($thirdRequest['id_request'] ?? 0));
    $thirdCsrf = $csrfOf($http('GET', $authorizeUrl, $thirdHeaders));
    $lastTry = [];
    for ($i = 1; $i <= SomcpConfig::OTP_TRIES; ++$i) {
        $lastTry = $http('POST', $authorizeUrl, $thirdHeaders, http_build_query([
            'somcp_step' => 'otp',
            'somcp_csrf' => $thirdCsrf,
            'somcp_otp' => str_split('00000' . $i),
        ]));
    }
    $expect('fifth wrong entry of the last code closes the request', $lastTry, 403);
    $expect('right code once the request is closed', $http('POST', $authorizeUrl, $thirdHeaders, http_build_query([
        'somcp_step' => 'otp',
        'somcp_csrf' => $thirdCsrf,
        'somcp_otp' => str_split('135790'),
    ])), 200);
    $expect('the link of a closed request opened again', $http('GET', $authorizeUrl, $thirdHeaders), 404);
    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
}
++$checks;
if ($adminLeaks !== []) {
    $failures[] = 'the authorization pages name the administration folder: ' . implode(', ', $adminLeaks);
    echo "  FAIL  administration folder never named\n";
} else {
    echo "  ok    administration folder never named\n";
}
$signinEmployee->delete();

$section('Registering in a loop');
$db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');
$registered = 0;
for ($i = 1; $i <= 10; ++$i) {
    $one = $http('POST', $endpoint('oauth', 'a=register'), $json, (string) json_encode([
        'client_name' => 'Attack loop ' . $i,
        'redirect_uris' => ['http://127.0.0.1:9/callback'],
    ]));
    $registered += $one['status'] === 201 ? 1 : 0;
}
++$checks;
if ($registered !== 10) {
    $failures[] = 'ten registrations from one address were not all accepted (' . $registered . ' were)';
    echo "  FAIL  ten registrations accepted\n";
} else {
    echo "  ok    ten registrations accepted\n";
}
$expect('eleventh registration within the hour', $http('POST', $endpoint('oauth', 'a=register'), $json, (string) json_encode([
    'client_name' => 'Attack loop 11',
    'redirect_uris' => ['http://127.0.0.1:9/callback'],
])), 429);
$db->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_rate_limit`');

// ---------------------------------------------------------------------------
$section('Relay');
$relayUrl = static function (string $action) use ($endpoint): string {
    return $endpoint('relay', 'action=' . $action);
};
$pairingCode = 'ATTACK23';
$db->insert('somcp_relay', [
    'id_shop' => Somcp::currentShopId(),
    'id_shop_group' => 0,
    'code_hash' => pSQL(SomcpRandom::hash($pairingCode)),
    'code' => '',
    'code_expires' => date('Y-m-d H:i:s', time() + 600),
    'date_add' => date('Y-m-d H:i:s'),
]);
$relayBody = static function (string $code): string {
    return (string) json_encode(['code' => $code, 'relay' => ['version' => '0.0.0', 'os' => 'attack']]);
};
$expect('wrong pairing code', $http('POST', $relayUrl('pair'), $json, $relayBody('ZZZZZZZZ')), 400);
$paired = $http('POST', $relayUrl('pair'), $json, $relayBody($pairingCode));
if ($expect('right pairing code', $paired, 200)) {
    $relayToken = (string) ($paired['json']['token'] ?? '');
    $expect('pairing code used a second time', $http('POST', $relayUrl('pair'), $json, $relayBody($pairingCode)), 400);
    $hello = (string) json_encode(['ai' => ['software' => 'attack', 'models' => []]]);
    $expect('relay with its token', $http('POST', $relayUrl('hello'), $bearer($relayToken), $hello), 200);
    $expect('relay without a token', $http('POST', $relayUrl('hello'), $json, $hello), 401);
    $expect('relay with a forged token', $http('POST', $relayUrl('hello'), $bearer(SomcpRandom::token()), $hello), 401);
    $expect('waiting for work without a token', $http('GET', $relayUrl('next') . '&wait=1'), 401);
    $expect('answering without a token', $http('POST', $relayUrl('result'), $json, '{"id":"x","status":200,"response":{}}'), 401);
}

// ---------------------------------------------------------------------------
$section('Files shared in the chat');
$hash = hash('sha256', 'attack');
$expect('forged signature', $http('GET', $endpoint('file', http_build_query(['f' => $hash, 'e' => time() + 600, 's' => hash('sha256', 'forged')]))), 404);
$expect('expired link', $http('GET', $endpoint('file', http_build_query([
    'f' => $hash,
    'e' => time() - 60,
    's' => SomcpAssistantChat::signature($hash, time() - 60),
]))), 404);

// ---------------------------------------------------------------------------
$section('Unsubscribing from the marketing e-mails');
// The address at the bottom of a marketing message (#689), opened as the
// customer or his mail service would: no session, the token alone. Opening
// it must change nothing, since mail software opens links to check them.
$reader = new Customer();
$reader->firstname = 'Shop';
$reader->lastname = 'Test';
$reader->email = 'somcp-unsubscribe@example.com';
$reader->passwd = Tools::hash(Tools::passwdGen(16));
$reader->newsletter = true;
$reader->add();
$idReader = (int) $reader->id;
try {
    $ticked = static function () use ($db, $prefix, $idReader): int {
        return (int) $db->getValue('SELECT `newsletter` FROM `' . $prefix . 'customer` WHERE `id_customer` = ' . $idReader);
    };
    parse_str((string) parse_url(SomcpMailing::unsubscribeUrl($idReader, (int) Context::getContext()->shop->id, (int) Configuration::get('PS_LANG_DEFAULT')), PHP_URL_QUERY), $linkQuery);
    $linkToken = (string) ($linkQuery['c'] ?? '');
    // The same token with its last character changed: a signature of the
    // right shape that is not this customer's.
    $changed = substr($linkToken, 0, -1) . (substr($linkToken, -1) === '0' ? '1' : '0');
    $door = $endpoint('unsubscribe', 'c=' . $linkToken);
    $wrongDoor = $endpoint('unsubscribe', 'c=' . $changed);
    $oneClick = 'List-Unsubscribe=One-Click';

    $expect('a changed token opens the page not found', $http('GET', $wrongDoor, ['Accept: text/html']), 404);
    $expect('a changed token posts to the page not found', $http('POST', $wrongDoor, $form, $oneClick), 404);
    $expect('no token opens the page not found', $http('GET', $endpoint('unsubscribe')), 404);
    $see('a changed token leaves Newsletter on', $ticked() === 1, ['body' => 'newsletter ' . $ticked()]);

    $page = $http('GET', $door, ['Accept: text/html']);
    $expect('the address of a message opens', $page, 200);
    $see('its page has the button and no script', strpos($page['body'], '<button type="submit">') !== false
        && stripos($page['body'], '<script') === false && strpos($page['body'], $reader->email) === false, $page);
    $see('opening the address leaves Newsletter on', $ticked() === 1, ['body' => 'newsletter ' . $ticked()]);
    $expect('the one-click words in the address of a GET', $http('GET', $door . '&confirm=1&' . $oneClick), 200);
    $see('a GET that says to unsubscribe leaves Newsletter on', $ticked() === 1, ['body' => 'newsletter ' . $ticked()]);
    $expect('a POST that says nothing gets the page', $http('POST', $door, $form, 'x=1'), 200);
    $see('a POST that says nothing leaves Newsletter on', $ticked() === 1, ['body' => 'newsletter ' . $ticked()]);

    $answer = $http('POST', $door, $form, $oneClick);
    $expect('the one-click request of a mail service', $answer, 200);
    $see('it answers with an empty body and unticks Newsletter', $answer['body'] === '' && $ticked() === 0, ['body' => 'newsletter ' . $ticked() . ', body of ' . strlen($answer['body'])]);
    $expect('the same request again', $http('POST', $door, $form, $oneClick), 200);

    $db->update('customer', ['newsletter' => 1], '`id_customer` = ' . $idReader);
    $answer = $http('POST', $door, $form, 'confirm=1');
    $expect('the button of the page', $answer, 200);
    $see('it unticks Newsletter and shows no form again', $ticked() === 0 && strpos($answer['body'], '<form') === false, $answer);

    $reader->delete();
    $expect('the address of a deleted account', $http('GET', $door, ['Accept: text/html']), 404);
} finally {
    $left = new Customer($idReader);
    if (Validate::isLoadedObject($left)) {
        $left->delete();
    }
    $db->delete('somcp_mailing_send', '`id_customer` = ' . $idReader);
    $db->delete('somcp_log', '`event` = \'mailing_unsubscribed\' AND `message` = \'customer ' . $idReader . '\'');
}

// ---------------------------------------------------------------------------
$section('Files sent by an assistant');
// The direct address of a deposit, posted to the way an assistant's code tool
// posts: multipart, one file in the field the answer names.
$post = static function (string $url, string $name, string $bytes) use (&$failures): array {
    $file = tempnam(sys_get_temp_dir(), 'somcp');
    file_put_contents((string) $file, $bytes);
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_POSTFIELDS => [SomcpUpload::DIRECT_FIELD => new CURLFile((string) $file, 'application/octet-stream', $name)],
    ]);
    $text = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    @unlink((string) $file);
    $text = is_string($text) ? $text : '';

    return ['status' => $status, 'headers' => [], 'body' => $text, 'json' => json_decode($text, true)];
};
$fileToken = $pair($all)['access_token'];
$openDeposit = static function () use ($http, $mcpUrl, $bearer, $fileToken, $rpc, $endpoint): array {
    $answer = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_upload_file',
        'arguments' => ['for' => 'somcp_create_manufacturer', 'field' => 'logo'],
    ]));
    $opened = json_decode((string) ($answer['json']['result']['content'][0]['text'] ?? ''), true);
    $query = [];
    parse_str((string) parse_url((string) ($opened['send_to']['url'] ?? ''), PHP_URL_QUERY), $query);
    // Rebuilt on the address the test serves, as the other doors are: the
    // shop's own domain is not the built-in server's.
    $door = $endpoint('deposit', http_build_query(array_intersect_key($query, ['u' => 1, 'e' => 1, 's' => 1])));

    return ['ref' => (string) ($opened['upload_ref'] ?? ''), 'door' => $door, 'query' => $query];
};
// A real 1x1 PNG: the content is checked against the extension.
$png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$deposit = $openDeposit();
$see('a deposit is opened with a reference and a signed address', $deposit['ref'] !== '' && isset($deposit['query']['s']), ['body' => json_encode($deposit)]);
$expect('the door read with GET', $http('GET', $deposit['door']), 404);
$expect('a forged signature', $post($endpoint('deposit', http_build_query(['u' => $deposit['query']['u'] ?? '', 'e' => $deposit['query']['e'] ?? 0, 's' => hash('sha256', 'forged')])), 'logo.png', $png), 404);
$expect('the signature of a chat file link', $post($endpoint('deposit', http_build_query([
    'u' => $deposit['query']['u'] ?? '',
    'e' => $deposit['query']['e'] ?? 0,
    's' => SomcpAssistantChat::signature((string) ($deposit['query']['u'] ?? ''), (int) ($deposit['query']['e'] ?? 0)),
])), 'logo.png', $png), 404);
$expect('a later expiry than the one signed', $post($endpoint('deposit', http_build_query([
    'u' => $deposit['query']['u'] ?? '',
    'e' => (int) ($deposit['query']['e'] ?? 0) + 3600,
    's' => $deposit['query']['s'] ?? '',
])), 'logo.png', $png), 404);
$expect('a script named as an image', $post($deposit['door'], 'logo.png', '<?php echo 1;'), 400);
$expect('a script under its own name', $post($deposit['door'], 'logo.php', '<?php echo 1;'), 400);
$expect('a format the field does not take', $post($deposit['door'], 'logo.pdf', "%PDF-1.4\n%%EOF"), 400);
$expect('the image the field takes', $post($deposit['door'], 'logo.png', $png), 200);
$expect('a second file on a deposit opened for one', $post($deposit['door'], 'other.png', $png), 400);
$see('the file is in the deposit and nowhere under the web root', count(SomcpUpload::deposited((int) (SomcpUpload::find($deposit['ref'], $idEmployee)['id_upload'] ?? 0))) === 1, ['body' => '']);
// The same image sent twelve times at once to a deposit opened for one: each
// request used to read the count before any other was recorded.
$wave = $openDeposit();
$boundary = 'somcp' . bin2hex(random_bytes(8));
$multipart = '--' . $boundary . "\r\n"
    . 'Content-Disposition: form-data; name="' . SomcpUpload::DIRECT_FIELD . '"; filename="logo.png"' . "\r\n"
    . "Content-Type: application/octet-stream\r\n\r\n" . $png . "\r\n--" . $boundary . "--\r\n";
$sent = $together(array_fill(0, 12, [$wave['door'], ['Content-Type: multipart/form-data; boundary=' . $boundary], $multipart]));
$taken = count(array_filter($sent, static function (array $answer): bool {
    return $answer['status'] === 200;
}));
$keptAtOnce = count(SomcpUpload::deposited((int) (SomcpUpload::find($wave['ref'], $idEmployee)['id_upload'] ?? 0)));
$see('twelve files at once on a deposit opened for one: one is kept', $keptAtOnce === 1 && $taken === 1, ['body' => $taken . ' accepted, ' . $keptAtOnce . ' kept']);
$late = $openDeposit();
$db->update('somcp_upload', ['expires_at' => '2000-01-01 00:00:00'], "`reference_hash` = '" . pSQL(SomcpRandom::hash($late['ref'])) . "'");
$expect('a deposit that expired', $post($late['door'], 'logo.png', $png), 404);
$refused = $http('POST', $mcpUrl, $bearer($pair($readOnly)['access_token']), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['for' => 'somcp_create_manufacturer'],
]));
$see('no deposit for a tool the connection may not call', $failed($refused) && strpos($said($refused), 'no tool of that name is available') !== false, $refused);
$forged = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_download_file',
    'arguments' => ['download_ref' => 'invoice.1.' . (time() + 600) . '.' . hash('sha256', 'forged')],
]));
$see('no file for a forged download_ref', $failed($forged) && strpos($said($forged), 'not a reference made for this account') !== false, $forged);
$other = SomcpDownload::reference('invoice', 1, $idEmployee + 1000, Somcp::currentShopId());
$stolen = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_download_file',
    'arguments' => ['download_ref' => $other['download_ref']],
]));
$see('no file for a download_ref made for another account', $failed($stolen) && strpos($said($stolen), 'not a reference made for this account') !== false, $stolen);
// The right reference opens the same door: the PDF comes back inside the
// answer, when the demo data has an invoice to build it from.
$idInvoice = (int) $db->getValue('SELECT oi.`id_order_invoice` FROM `' . _DB_PREFIX_ . 'order_invoice` oi'
    . ' INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = oi.`id_order` WHERE o.`id_shop` = ' . Somcp::currentShopId()
    . ' ORDER BY oi.`id_order_invoice` ASC');
if ($idInvoice > 0) {
    $own = SomcpDownload::reference('invoice', $idInvoice, $idEmployee, Somcp::currentShopId());
    $given = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_download_file',
        'arguments' => ['download_ref' => $own['download_ref']],
    ]));
    $blob = (string) base64_decode((string) ($given['json']['result']['content'][1]['resource']['blob'] ?? ''));
    $see('the invoice comes back inside the answer, as a PDF', !$failed($given) && strncmp($blob, '%PDF', 4) === 0, $given);
    $about = json_decode((string) ($given['json']['result']['content'][0]['text'] ?? ''), true);
    $see('an attached invoice comes with no link to hand out instead', is_array($about)
        && !array_key_exists('url', $about) && !array_key_exists('page', $about), $given);
    // A file too large to attach goes out at a shared address: the same door,
    // opened here on the invoice and rebuilt on the address the test serves,
    // as the deposit door is.
    $shared = SomcpUpload::share($idEmployee, 'invoice.pdf', $blob);
    $read = [];
    parse_str((string) parse_url((string) ($shared['url'] ?? ''), PHP_URL_QUERY), $read);
    $fetched = $http('GET', $endpoint('file', http_build_query(array_intersect_key($read, ['f' => 1, 'e' => 1, 's' => 1]))));
    $see('the invoice is read from a shared address too, as the same PDF', $fetched['status'] === 200 && $fetched['body'] === $blob, $fetched);
    $expect('the address of the invoice with a forged signature', $http('GET', $endpoint('file', http_build_query(['f' => $read['f'] ?? '', 'e' => $read['e'] ?? 0, 's' => hash('sha256', 'forged')]))), 404);
    $expect('the address of the invoice used to deposit', $post($endpoint('deposit', http_build_query(['u' => $read['f'] ?? '', 'e' => $read['e'] ?? 0, 's' => $read['s'] ?? ''])), 'x.pdf', $blob), 404);
    $narrow = $http('POST', $mcpUrl, $bearer($pair($readOnly)['access_token']), $rpc('tools/call', [
        'name' => 'somcp_download_file',
        'arguments' => ['download_ref' => $own['download_ref']],
    ]));
    $see('no invoice for a connection without the scope that reads orders', $failed($narrow) && strpos($said($narrow), 'may not read somcp_get_order_document') !== false, $narrow);
}

// Every way an assistant brings a file in ends in the same check: the bytes
// as a data URI, and a file its client passes from the conversation.
$entered = static function (array $arguments) use ($http, $mcpUrl, $bearer, $fileToken, $rpc): array {
    return $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_upload_file',
        'arguments' => ['for' => 'somcp_create_manufacturer', 'field' => 'logo'] + $arguments,
    ]));
};
$byData = $entered(['data' => 'data:image/png;base64,' . base64_encode($png)]);
$see('an image sent as a data URI is deposited', !$failed($byData) && strpos($said($byData), '"deposited": true') !== false, $byData);
$scriptData = $entered(['data' => 'data:image/png;base64,' . base64_encode('<?php echo 1;')]);
$see('a script sent as a data URI named as an image is refused', $failed($scriptData) && strpos($said($scriptData), 'Nothing was deposited') !== false, $scriptData);
$typeData = $entered(['data' => 'data:application/x-php;base64,' . base64_encode('<?php echo 1;')]);
$see('a data URI of a type the shop never stores is refused', $failed($typeData) && strpos($said($typeData), 'Nothing was deposited') !== false, $typeData);
$privateFile = $entered(['file' => ['download_url' => 'https://127.0.0.1/logo.png', 'file_id' => 'file_1', 'file_name' => 'logo.png']]);
$see('a client file at a private address is refused like any address', $failed($privateFile) && strpos($said($privateFile), 'private, local or reserved address') !== false, $privateFile);
$archiveByFile = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['for' => 'somcp_upload_module', 'file' => ['download_url' => 'https://example.com/module.zip', 'file_id' => 'file_2']],
]));
$see('a module archive is never fetched from a client address either', $failed($archiveByFile) && strpos($said($archiveByFile), 'never fetched from an address') !== false, $archiveByFile);

// A deposit a tool already opened - here as a module through the contract
// opens one - is filled by the assistant through the same entries.
$opened = SomcpUpload::invite($idEmployee, 'Photos for a test module', 'image', 'somcptestmodule', ['files' => 1]);
$filled = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $opened, 'data' => 'data:image/png;base64,' . base64_encode($png)],
]));
$see('an open deposit is filled with the file the assistant holds', !$failed($filled) && strpos($said($filled), '"deposited": true') !== false, $filled);
$overfilled = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $opened, 'data' => 'data:image/png;base64,' . base64_encode($png)],
]));
$see('a deposit already holding its file takes no more', $failed($overfilled) && strpos($said($overfilled), 'no open deposit of this account matches it') !== false, $overfilled);
$othersDeposit = SomcpUpload::invite($idEmployee, 'Attached in the built-in assistant', 'image', SomcpUpload::CHAT_MODULE, ['files' => 1]);
$intoChat = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $othersDeposit, 'data' => 'data:image/png;base64,' . base64_encode($png)],
]));
$see('a deposit of the built-in assistant is never filled from outside', $failed($intoChat), $intoChat);
$archive = SomcpUpload::invite($idEmployee, 'A module archive', 'archive', 'somcptestmodule', ['files' => 1]);
$archiveByUrl = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $archive, 'url' => 'https://example.com/module.zip'],
]));
$see('a deposit taking an archive is never filled from an address', $failed($archiveByUrl) && strpos($said($archiveByUrl), 'never fetched from an address') !== false, $archiveByUrl);

// A deposit of several files: each call adds one and the answer says so,
// with the name and size kept, so an assistant neither sends the same file
// again to be sure nor misses a file it rebuilt instead of copying.
$several = SomcpUpload::invite($idEmployee, 'Attachments of a reply', 'image', 'somcptestmodule', ['files' => 3]);
$first = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $several, 'data' => 'data:image/png;base64,' . base64_encode($png), 'name' => 'proof of delivery.png'],
]));
$firstSaid = json_decode($said($first), true);
$see('a file put in a deposit is counted, with its name and size, and the answer says a call adds one', !$failed($first)
    && ($firstSaid['files_held'] ?? 0) === 1 && ($firstSaid['files_allowed'] ?? 0) === 3
    && ($firstSaid['files'][0]['name'] ?? '') === 'proof-of-delivery.png' && ($firstSaid['files'][0]['bytes'] ?? 0) === strlen($png)
    && strpos((string) ($firstSaid['then'] ?? ''), 'never replaces one') !== false, $first);
$second = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $several, 'data' => 'data:image/png;name=label%20scan.jpg;base64,' . base64_encode($png)],
]));
$secondSaid = json_decode($said($second), true);
$see('a data URI is named from its name= parameter, under the extension its type gives', !$failed($second)
    && ($secondSaid['files'][1]['name'] ?? '') === 'label-scan.png' && ($secondSaid['files_held'] ?? 0) === 2, $second);
$nameAlone = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $several, 'url' => 'https://example.com/photo.png', 'name' => 'photo.png'],
]));
$see('a name given with anything but data is refused, not ignored', $failed($nameAlone) && strpos($said($nameAlone), 'name: only with data') !== false, $nameAlone);
$unnamed = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $several, 'data' => 'data:image/png;base64,' . base64_encode($png)],
]));
$unnamedSaid = json_decode($said($unnamed), true);
$see('a data URI with no name is still kept, as file, and a full deposit says so', !$failed($unnamed)
    && ($unnamedSaid['files'][2]['name'] ?? '') === 'file.png' && strpos((string) ($unnamedSaid['then'] ?? ''), 'The deposit is full') !== false, $unnamed);
// The order that asks least of the merchant: the assistant posts the file,
// then hands it over, and only after a failure the shop sees does the
// merchant's page come.
$firstAsk = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['for' => 'somcp_create_manufacturer', 'field' => 'logo'],
]));
$askSaid = json_decode($said($firstAsk), true);
$how = (string) ($askSaid['how'] ?? '');
$see('a first ask gives the direct post first, then somcp_upload_file, and no page for the merchant',
    !array_key_exists('deposit_page', (array) $askSaid) && strpos($how, 'cannot travel') === false
    && strpos($how, '1. If you can make an HTTP request') !== false
    && strpos($how, '1. If you can make an HTTP request') < strpos($how, '2. If you hold')
    && strpos($how, 'and nothing else') !== false && strpos($how, 'show the merchant this address') === false, $firstAsk);
$empty = SomcpUpload::invite($idEmployee, 'A proof of delivery', 'document', 'somcptestmodule', ['files' => 1]);
$noFile = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $empty],
]));
$see('a deposit reference with no file earns the merchant\'s page, as an answer rather than an error', !$failed($noFile)
    && (strpos($said($noFile), 'show the merchant this address') !== false || strpos($said($noFile), 'cannot be offered yet') !== false), $noFile);
$badFile = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['upload_ref' => $empty, 'data' => 'data:application/pdf;base64,' . base64_encode('<html></html>')],
]));
$see('a file refused for a deposit comes back with the merchant\'s page', $failed($badFile)
    && (strpos($said($badFile), 'show the merchant this address') !== false || strpos($said($badFile), 'cannot be offered yet') !== false), $badFile);

// A module upgraded from its archive, through the endpoint as an assistant
// does it (#255): each call is a request of its own, as at a merchant's, so
// the module's class is never already loaded when it is upgraded. A 1.0.0 is
// uploaded, then archives the back office would turn away are refused with
// the current files kept, then a 1.1.0 runs its upgrade script.
$upgradeName = 'somcpupgradetest';
$upgradeKey = 'SOMCP_TEST_UPGRADED';
$moduleCall = static function (string $tool, string $zip) use ($http, $mcpUrl, $bearer, $fileToken, $rpc, $said, $upgradeName): array {
    $deposit = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_upload_file',
        'arguments' => ['for' => $tool, 'data' => 'data:application/zip;base64,' . base64_encode($zip), 'name' => $upgradeName . '.zip'],
    ]));
    $reference = (string) (json_decode($said($deposit), true)['upload_ref'] ?? '');

    return $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => $tool,
        'arguments' => ['upload_ref' => $reference],
    ]));
};
$installedVersion = static function () use ($db, $upgradeName): string {
    return (string) $db->getValue('SELECT `version` FROM `' . _DB_PREFIX_ . "module` WHERE `name` = '" . pSQL($upgradeName) . "'");
};
$onDisk = static function () use ($upgradeName): string {
    return (string) @file_get_contents(_PS_MODULE_DIR_ . $upgradeName . '/' . $upgradeName . '.php');
};
try {
    $first = $moduleCall('somcp_upload_module', somcpTestModuleArchive($upgradeName, '1.0.0'));
    $see('a module archive is uploaded and installed', !$failed($first) && $installedVersion() === '1.0.0', $first);
    $same = $moduleCall('somcp_upgrade_module', somcpTestModuleArchive($upgradeName, '1.0.0'));
    $see('an archive of the installed version is no upgrade', $failed($same)
        && strpos($said($same), 'not higher than the installed 1.0.0') !== false && $installedVersion() === '1.0.0', $same);
    $tooNew = $moduleCall('somcp_upgrade_module', somcpTestModuleArchive($upgradeName, '1.1.0', [], '99.0.0'));
    $see('an archive made for another PrestaShop is refused, the current files kept', $failed($tooNew)
        && strpos($said($tooNew), 'is not made for PrestaShop') !== false && strpos($onDisk(), "'1.0.0'") !== false
        && $installedVersion() === '1.0.0', $tooNew);
    $other = $moduleCall('somcp_upgrade_module', somcpTestModuleArchive('somcpnotonshop', '2.0.0'));
    $see('an archive of a module not on the shop is sent to somcp_upload_module', $failed($other)
        && strpos($said($other), 'somcp_upload_module') !== false && !is_dir(_PS_MODULE_DIR_ . 'somcpnotonshop'), $other);
    $upgraded = $moduleCall('somcp_upgrade_module', somcpTestModuleArchive($upgradeName, '1.1.0', [
        'upgrade/upgrade-1.1.0.php' => somcpTestUpgradeScript('1.1.0', $upgradeKey),
    ]));
    $upgradedSaid = json_decode($said($upgraded), true);
    $see('a newer archive upgrades the module and runs its upgrade script', !$failed($upgraded)
        && ($upgradedSaid['version_before'] ?? '') === '1.0.0' && ($upgradedSaid['version_after'] ?? '') === '1.1.0'
        && $installedVersion() === '1.1.0'
        && (string) $db->getValue('SELECT `value` FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` = '" . pSQL($upgradeKey) . "'") === '1.1.0', $upgraded);
    // The shop went in maintenance for the upgrade, and is open again now
    // that it went through.
    $closed = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` = 'PS_SHOP_ENABLE' AND `value` = '0'");
    $see('the shop is open again once the upgrade went through', $closed === 0, ['body' => (string) $closed]);

    // Newer files put in the module's folder by hand, as an FTP upload does:
    // the Upgrade button, with the module's name and no archive.
    $onFtp = (string) tempnam(sys_get_temp_dir(), 'somcp-ftp');
    file_put_contents($onFtp, somcpTestModuleArchive($upgradeName, '1.2.0', [
        'upgrade/upgrade-1.2.0.php' => somcpTestUpgradeScript('1.2.0', $upgradeKey),
    ]));
    $ftp = new ZipArchive();
    $ftp->open($onFtp);
    $ftp->extractTo(_PS_MODULE_DIR_);
    $ftp->close();
    @unlink($onFtp);
    $fromDisk = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_upgrade_module',
        'arguments' => ['name' => $upgradeName],
    ]));
    $see('newer files already in the folder are upgraded by the module\'s name', !$failed($fromDisk)
        && $installedVersion() === '1.2.0'
        && (string) $db->getValue('SELECT `value` FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` = '" . pSQL($upgradeKey) . "'") === '1.2.0', $fromDisk);
    $nothing = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_upgrade_module',
        'arguments' => ['name' => $upgradeName],
    ]));
    $see('a module whose files are the installed version has nothing to upgrade', $failed($nothing)
        && strpos($said($nothing), 'nothing to upgrade') !== false, $nothing);
} finally {
    $left = Module::getInstanceByName($upgradeName);
    if ($left instanceof Module && Module::isInstalled($upgradeName)) {
        $left->uninstall();
    }
    Tools::deleteDirectory(_PS_MODULE_DIR_ . $upgradeName);
    Tools::deleteDirectory(_PS_MODULE_DIR_ . 'somcpnotonshop');
    $db->delete('configuration', "`name` = '" . pSQL($upgradeKey) . "'");
}

// A module hands a file over by returning it: the same answer as
// somcp_download_file, under the type its bytes show.
$handed = SomcpContract::translate(['file' => ['name' => 'photo.png', 'contents' => $png]], ['id_employee' => $idEmployee], 'somcptestmodule');
$see('a file a module returns comes attached as an image, with no link', ($handed['content'][1]['type'] ?? '') === 'image'
    && strpos((string) ($handed['content'][0]['text'] ?? ''), '"url"') === false, ['body' => json_encode($handed)]);
$named = SomcpContract::translate(['file' => ['name' => '#FA000104/2026 été.png', 'contents' => $png]], ['id_employee' => $idEmployee], 'somcptestmodule');
$see('a file goes out under a name of plain characters only', strpos((string) ($named['content'][0]['text'] ?? ''), '"file": "FA000104-2026-t.png"') !== false, ['body' => json_encode($named)]);
// PrestaShop writes PNG into files it names .jpg when the image quality
// setting asks for PNG: an image named as another image goes out as what it is.
$misnamed = SomcpContract::translate(['file' => ['name' => '52.jpg', 'contents' => $png]], ['id_employee' => $idEmployee], 'somcptestmodule');
$see('a PNG named .jpg goes out as a PNG image, renamed to match', ($misnamed['content'][1]['type'] ?? '') === 'image'
    && ($misnamed['content'][1]['mimeType'] ?? '') === 'image/png'
    && strpos((string) ($misnamed['content'][0]['text'] ?? ''), '"file": "52.png"') !== false, ['body' => json_encode($misnamed)]);
$lying = SomcpContract::translate(['file' => ['name' => 'photo.png', 'contents' => '<html></html>']], ['id_employee' => $idEmployee], 'somcptestmodule');
$see('a file a module names as an image but is not goes out under no type', strpos((string) ($lying['content'][0]['text'] ?? ''), 'application/octet-stream') !== false
    && ($lying['content'][1]['type'] ?? '') === 'resource', ['body' => json_encode($lying)]);

// The file of a virtual product created offline, on a shop where no virtual
// product was ever saved active: stored, and found by the shop as the back
// office looks for it.
Configuration::updateGlobalValue('PS_VIRTUAL_PROD_FEATURE_ACTIVE', '0');
$ebook = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_upload_file',
    'arguments' => ['for' => 'somcp_create_product', 'field' => 'virtual_file.file', 'data' => 'data:application/pdf;base64,' . base64_encode("%PDF-1.4\n%%EOF\n")],
]));
$ebookRef = (string) (json_decode($said($ebook), true)['upload_ref'] ?? '');
$virtual = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_create_product',
    'arguments' => [
        'languages' => ['en'],
        'basics' => ['product_type' => 'virtual', 'name' => ['en' => 'Somcp offline ebook']],
        'pricing' => ['price_tax_excl' => 5],
        'virtual_file' => ['file' => ['upload_ref' => $ebookRef], 'display_filename' => 'ebook.pdf'],
    ],
]));
$idVirtual = (int) (json_decode($said($virtual), true)['id_product'] ?? 0);
// The flag was switched on by the call above, in another request: this
// process still holds the value it set itself, so it reads the database
// again, as the next back office page would.
Configuration::resetStaticCache();
$see('the file of an offline virtual product is found as the back office looks for it', $idVirtual > 0
    && (int) ProductDownload::getIdFromIdProduct($idVirtual) > 0, $virtual);
if ($idVirtual > 0) {
    foreach ([ProductDownload::getIdFromIdProduct($idVirtual, false)] as $idDownload) {
        if ((int) $idDownload > 0) {
            (new ProductDownload((int) $idDownload))->delete(true);
        }
    }
    (new Product($idVirtual))->delete();
}

// A file found by a read tool leaves through the same door as a document,
// an image as an image.
$idImage = (int) $db->getValue('SELECT `id_image` FROM `' . _DB_PREFIX_ . 'image_shop` WHERE `id_shop` = ' . Somcp::currentShopId() . ' ORDER BY `id_image` ASC');
if ($idImage > 0 && SomcpDownload::exists('product_image', (string) $idImage)) {
    $photo = SomcpDownload::reference('product_image', $idImage, $idEmployee, Somcp::currentShopId());
    $shown = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_download_file',
        'arguments' => ['download_ref' => $photo['download_ref']],
    ]));
    $see('a product photo comes back as an image', !$failed($shown) && ($shown['json']['result']['content'][1]['type'] ?? '') === 'image', $shown);
    $otherPhoto = SomcpDownload::reference('product_image', $idImage, $idEmployee + 1000, Somcp::currentShopId());
    $stolenPhoto = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_download_file',
        'arguments' => ['download_ref' => $otherPhoto['download_ref']],
    ]));
    $see('no photo for a download_ref made for another account', $failed($stolenPhoto) && strpos($said($stolenPhoto), 'not a reference made for this account') !== false, $stolenPhoto);
}
// An attachment keeps the type its uploader's browser sent: what goes out is
// read from its bytes instead.
$disguised = 'somcp' . bin2hex(random_bytes(8));
file_put_contents(_PS_DOWNLOAD_DIR_ . $disguised, '<html><script>alert(1)</script></html>');
$attachment = new Attachment();
$attachment->file = $disguised;
$attachment->file_name = 'photo.png';
$attachment->mime = 'image/png';
$attachment->name = [(int) Configuration::get('PS_LANG_DEFAULT') => 'Somcp disguised file'];
if ($attachment->add()) {
    $sent = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
        'name' => 'somcp_download_file',
        'arguments' => ['download_ref' => SomcpDownload::reference('attachment', (int) $attachment->id, $idEmployee, Somcp::currentShopId())['download_ref']],
    ]));
    $told = json_decode((string) ($sent['json']['result']['content'][0]['text'] ?? ''), true);
    $see('a page stored as a PNG attachment goes out under no type, never as an image', !$failed($sent)
        && ($told['mime_type'] ?? '') === 'application/octet-stream'
        && ($sent['json']['result']['content'][1]['type'] ?? '') === 'resource', $sent);
    $attachment->delete();
}
@unlink(_PS_DOWNLOAD_DIR_ . $disguised);
$traversal = SomcpDownload::reference('shop_logo', '..', $idEmployee, Somcp::currentShopId());
$climbed = $http('POST', $mcpUrl, $bearer($fileToken), $rpc('tools/call', [
    'name' => 'somcp_download_file',
    'arguments' => ['download_ref' => $traversal['download_ref']],
]));
$see('a reference naming a path is not a file', $failed($climbed), $climbed);

// ---------------------------------------------------------------------------
if (isset($argv[3])) {
    file_put_contents($argv[3], $pair($all)['access_token']);
    // A registered application, so the scan reaches the sign-in page itself
    // rather than the shop's 404 an unknown one gets.
    file_put_contents($argv[3] . '-client', $clientA);
}

printf("\n%d checks, %d failed\n", $checks, count($failures));
foreach ($failures as $failure) {
    echo '::error title=Attack not refused::' . str_replace(["\r", "\n", '%'], [' ', ' ', '%25'], $failure) . "\n";
}
exit($failures === [] ? 0 : 1);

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
 * Shop test: every tool, called for real on an installed PrestaShop.
 *
 * Syntax checks, PHPStan and the coding standard all read the code; none of
 * them runs it against a database. A tool that names a column PrestaShop 8.0
 * does not have, or calls a method PrestaShop 9 removed, passes all of them
 * and fails at the merchant's. This script runs inside a freshly installed
 * shop with its demo data and calls each tool the way the MCP endpoint does.
 *
 * Each tool has a scenario in dev/shop-tests/scenarios/<tool name>.json:
 *
 *   {"calls": [{"why": "...", "arguments": {...}, "expect": "ok", "contains": ["..."]}]}
 *
 * "expect" is ok, error (the tool answers with isError), input (the tool asks
 * the client for something before finishing) or any (only the absence of a
 * crash is checked - for a write whose outcome depends on the demo data).
 * "contains" lists strings the text of the answer must hold, "lacks" strings
 * it must not: a scenario can then prove that a key stays out of an answer.
 *
 * A call fails when the tool throws, returns something that is not a tool
 * result, answers differently from "expect", or makes PHP raise a notice,
 * warning or deprecation from a file of the module. Notices from the core are
 * left alone: they are PrestaShop's, and some versions raise them on every
 * request under recent PHP.
 *
 * Then the permissions: every tool must be refused to an employee whose
 * profile holds no right, to an account that does not exist and to a token
 * without its scope, and only somcp_ping, the two file tools and the two
 * tools of the history, which check the rights of what they reach, may ask
 * for no right of their own.
 *
 * Usage: php dev/shop-tests/run.php <prestashop root>
 * Exit code 0 when every call behaved, 1 otherwise.
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/run.php <prestashop root>\n");
    exit(1);
}

$scenarioDir = __DIR__ . '/scenarios';
$moduleDir = $psRoot . '/modules/somcp/';

require __DIR__ . '/boot.php';
require __DIR__ . '/module-archive.php';

// A back-office request runs inside the Symfony kernel, and the core reaches
// for its container from legacy code - an order changing status does, through
// the hooks it fires. PrestaShop finds that container through the global
// $kernel, so the back-office kernel is booted here as a request would.
// PrestaShop 9 split it into AdminKernel; PrestaShop 8 has AppKernel.
$kernelClass = class_exists('AdminKernel') ? 'AdminKernel' : 'AppKernel';
$kernel = new $kernelClass('prod', false);
$kernel->boot();

// Collected rather than thrown, so one notice does not hide the next one, and
// kept to the module's own files: the core is not what is being tested.
$moduleNotices = [];
set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$moduleNotices, $moduleDir): bool {
    if (strpos($file, $moduleDir) === 0) {
        $moduleNotices[] = substr($file, strlen($moduleDir)) . ':' . $line . ' ' . $message;
    }

    // false lets PHP carry on with its own handling for the core's notices.
    return strpos($file, $moduleDir) === 0;
});

$context = Context::getContext();
$employee = new Employee(1);
if (!Validate::isLoadedObject($employee)) {
    fwrite(STDERR, "No employee #1: the shop is not installed.\n");
    exit(1);
}
$context->employee = $employee;
// Over MCP no employee sits in the legacy context: a tool acts as its account
// only through SomcpToolCreateProduct::asEmployee(). A call that hands a
// deposited file goes through this, so a tool that looks for the deposit
// outside asEmployee() fails here as it would for a real assistant.
$asMcp = static function (callable $call) use ($context) {
    $kept = $context->employee;
    $context->employee = null;
    try {
        return $call();
    } finally {
        $context->employee = $kept;
    }
};
$context->shop = new Shop((int) Configuration::get('PS_SHOP_DEFAULT'));
Shop::setContext(Shop::CONTEXT_SHOP, (int) $context->shop->id);
$context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
$context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
$context->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'));

// Writes such as a status change email the customer. The runner has no mail
// server, and a test shop has no customer to write to anyway.
Configuration::updateValue('PS_MAIL_METHOD', 3);

$module = Module::getInstanceByName('somcp');
if (!$module instanceof Somcp || !Module::isInstalled('somcp')) {
    fwrite(STDERR, "The somcp module is not installed in this shop.\n");
    exit(1);
}
Somcp::bootClasses();

$registry = SomcpToolRegistry::getInstance();
$failures = [];
$calls = 0;

// Every file in tools/ must have become a tool. The registry skips a file it
// cannot load and only says so in its log, which nobody reads in CI.
$shipped = [];
foreach (glob($moduleDir . 'tools/Somcp*.php') ?: [] as $file) {
    if (preg_match("/^\\s*'(somcp_[a-z0-9_]+)',?\\s*$/m", (string) file_get_contents($file), $m)) {
        $shipped[$m[1]] = basename($file);
    }
}
foreach ($shipped as $name => $file) {
    if (!$registry->has($name)) {
        $failures[] = "$name: tools/$file did not register";
    }
}

printf("PrestaShop %s, PHP %s, %d tools\n\n", _PS_VERSION_, PHP_VERSION, count($shipped));

foreach (array_keys($shipped) as $name) {
    $tool = $registry->get($name);
    if ($tool === null) {
        continue;
    }

    if ($tool->getSchemaProblem() !== '') {
        $failures[] = "$name: schema - " . $tool->getSchemaProblem();
    }

    $scenarioFile = $scenarioDir . '/' . $name . '.json';
    $scenario = is_file($scenarioFile) ? json_decode((string) file_get_contents($scenarioFile), true) : null;
    if (!is_array($scenario) || !is_array($scenario['calls'] ?? null) || $scenario['calls'] === []) {
        $failures[] = "$name: no scenario in dev/shop-tests/scenarios/$name.json";
        continue;
    }

    foreach ($scenario['calls'] as $i => $call) {
        ++$calls;
        $label = $name . ' #' . ($i + 1) . ' (' . (string) ($call['why'] ?? '') . ')';
        $arguments = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];
        $expect = (string) ($call['expect'] ?? 'ok');
        $moduleNotices = [];

        try {
            // The same context the endpoint hands a tool, for a superadmin
            // whose token carries exactly the scopes this tool needs.
            $result = SomcpToolRegistry::run($tool, $arguments, [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $tool->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => $arguments,
            ]);
        } catch (Throwable $e) {
            $failures[] = "$label: " . get_class($e) . ' - ' . $e->getMessage()
                . ' at ' . str_replace($psRoot . '/', '', $e->getFile()) . ':' . $e->getLine();
            continue;
        }

        foreach ($moduleNotices as $notice) {
            $failures[] = "$label: PHP notice - $notice";
        }

        $input = SomcpTool::isInputRequired($result);
        if (!$input && !is_array($result['content'] ?? null)) {
            $failures[] = "$label: not a tool result (no content)";
            continue;
        }

        $outcome = $input ? 'input' : (!empty($result['isError']) ? 'error' : 'ok');
        if ($expect !== 'any' && $outcome !== $expect) {
            $failures[] = "$label: expected $expect, got $outcome - " . excerpt($result);
            continue;
        }

        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        foreach ((array) ($call['contains'] ?? []) as $needle) {
            if (strpos($text, (string) $needle) === false) {
                $failures[] = "$label: answer does not contain \"$needle\" - " . excerpt($result);
            }
        }
        // "contains" alone cannot prove that a stored secret never comes back:
        // a later change returning it would still hold every expected string.
        foreach ((array) ($call['lacks'] ?? []) as $needle) {
            if (strpos($text, (string) $needle) !== false) {
                $failures[] = "$label: answer contains \"$needle\" - " . excerpt($result);
            }
        }

        printf("  %-6s %s\n", $outcome, $label);
    }
}

// openWorldHint as the registry announces it: true on the tools that fetch a
// file from an address, false on those that stay inside the shop.
$openWorld = [
    'somcp_create_attribute_value' => true, 'somcp_create_carrier' => true, 'somcp_create_category' => true,
    'somcp_create_language' => true, 'somcp_create_manufacturer' => true, 'somcp_create_order_status' => true,
    'somcp_create_product' => true, 'somcp_create_reassurance_block' => true, 'somcp_create_slide' => true,
    'somcp_create_store' => true, 'somcp_create_supplier' => true, 'somcp_create_title' => true,
    'somcp_update_banner' => true, 'somcp_update_carrier' => true, 'somcp_update_category' => true,
    'somcp_update_language' => true, 'somcp_update_logos' => true, 'somcp_update_manufacturer' => true,
    'somcp_update_order_status' => true, 'somcp_update_product' => true, 'somcp_update_reassurance_block' => true,
    'somcp_update_slide' => true, 'somcp_update_supplier' => true, 'somcp_upload_file' => true,
    'somcp_update_attribute_value' => true, 'somcp_update_store' => true, 'somcp_update_title' => true,
    'somcp_upload_marketing_image' => true,
    'somcp_get_product' => false, 'somcp_upload_module' => false,
];
foreach ($openWorld as $name => $open) {
    $listed = $registry->get($name);
    $hint = $listed === null ? null : ($listed->describe()['annotations']['openWorldHint'] ?? null);
    if ($hint !== $open) {
        $failures[] = 'openWorldHint: ' . $name . ' should be announced with ' . json_encode($open) . ', got ' . json_encode($hint);
    }
}
printf("  %-6s %s\n", 'ok', 'openWorldHint of the tools that take a file by url');

// A stock change made where an assistant connected over MCP makes it. The
// endpoint is a front controller with no kernel, and the core then skipped
// the movement without a word: this script boots one, which hid it. The
// kernel is put away for the call, and the movement must still be there.
$stockTool = $registry->get('somcp_set_stock_quantity');
if ($stockTool !== null) {
    $movements = static function (): int {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'stock_mvt`', false);
    };
    $asEndpoint = static function (array $arguments) use ($stockTool, $context, $employee): string {
        global $kernel;
        $kept = $kernel;
        $kernel = null;
        PrestaShop\PrestaShop\Adapter\SymfonyContainer::resetStaticCache();
        try {
            $result = SomcpToolRegistry::run($stockTool, $arguments, [
                'id_shop' => (int) $context->shop->id, 'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id, 'id_client' => 0,
                'scopes' => implode(' ', $stockTool->getRequiredScopes()),
                'responses' => [], 'resumed' => [], 'capabilities' => [], 'arguments' => $arguments,
            ]);
        } finally {
            $kernel = $kept;
            PrestaShop\PrestaShop\Adapter\SymfonyContainer::resetStaticCache();
        }

        return (string) ($result['content'][0]['text'] ?? '');
    };
    ++$calls;
    $before = $movements();
    $text = $asEndpoint(['id_product' => 7, 'delta' => 1]);
    if (strpos($text, '"changed": true') === false || $movements() !== $before + 1) {
        $failures[] = 'somcp_set_stock_quantity (without a kernel, as on the MCP endpoint): expected one stock movement, got '
            . ($movements() - $before) . ' - ' . substr($text, 0, 200);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_set_stock_quantity (a movement recorded without a kernel, as on the MCP endpoint)');
    }
    $asEndpoint(['id_product' => 7, 'delta' => -1]);
}

// Connected assistants > Settings holds for the connections already made: a
// host taken off the return addresses, or a profile left out of the
// employees allowed, ends them, and an assistant on the merchant's own
// computer keeps going whatever the list says. Each one is a client, a
// consent and a pair of tokens made here, then removed.
$oauthCheck = static function (bool $ok, string $label) use (&$failures, &$calls): void {
    ++$calls;
    if (!$ok) {
        $failures[] = 'connections no longer allowed: ' . $label;
    } else {
        printf("  %-6s %s\n", 'ok', 'connections no longer allowed: ' . $label);
    }
};
$idShopNow = (int) $context->shop->id;
$hostsWere = SomcpConfig::get(SomcpConfig::REDIRECT_HOSTS);
$hostsOwn = Configuration::hasKey(SomcpConfig::REDIRECT_HOSTS, null, null, $idShopNow);
$profileWere = SomcpConfig::get(SomcpConfig::REQUIRED_PROFILE);
$profileOwn = Configuration::hasKey(SomcpConfig::REQUIRED_PROFILE, null, null, $idShopNow);
$madeClients = [];
$limited = permissionlessEmployee((int) $context->language->id);
$connect = static function (string $redirectUri, int $idEmployee) use ($idShopNow, &$madeClients): array {
    Db::getInstance()->insert('somcp_oauth_client', [
        'id_shop' => $idShopNow,
        'client_id' => pSQL('somcp-test-' . bin2hex(random_bytes(6))),
        'client_name' => 'Shop test connection',
        'redirect_uris' => pSQL((string) json_encode([$redirectUri])),
    ]);
    $idClient = (int) Db::getInstance()->Insert_ID();
    $madeClients[] = $idClient;
    SomcpOAuthServer::recordConsent($idClient, $idEmployee, '', $idShopNow);
    $pair = SomcpOAuthToken::issuePair($idClient, $idEmployee, '', SomcpConfig::resourceUri(), bin2hex(random_bytes(8)));

    return ['client' => $idClient, 'access' => (string) $pair['access_token'], 'refresh' => (string) $pair['refresh_token']];
};
$consented = static function (int $idClient): bool {
    return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_oauth_consent` WHERE `id_client` = ' . $idClient, false) > 0;
};
try {
    SomcpConfig::set(SomcpConfig::REDIRECT_HOSTS, trim($hostsWere . ' hostcheck.somcp.test'));
    SomcpConfig::set(SomcpConfig::REQUIRED_PROFILE, '0');
    $public = $connect('https://hostcheck.somcp.test/callback', (int) $employee->id);
    $local = $connect('http://127.0.0.1/callback', (int) $employee->id);
    $oauthCheck(SomcpOAuthToken::validateAccessToken($public['access'], SomcpConfig::resourceUri())['row'] !== null, 'a connection on an allowed host works');

    SomcpConfig::set(SomcpConfig::REDIRECT_HOSTS, $hostsWere !== '' ? $hostsWere : SomcpConfig::NO_HOSTS);
    $oauthCheck(SomcpOAuthToken::validateAccessToken($public['access'], SomcpConfig::resourceUri())['error'] === 'invalid_token', 'its host taken off, the next call is refused');
    $oauthCheck(!$consented($public['client']), 'its host taken off, it leaves Connected assistants');
    $oauthCheck(SomcpOAuthToken::refresh($public['refresh'], $public['client'])['error'] === 'invalid_grant', 'its host taken off, its tokens cannot be renewed');
    $oauthCheck(SomcpOAuthToken::validateAccessToken($local['access'], SomcpConfig::resourceUri())['row'] !== null && $consented($local['client']), 'an assistant on the merchant\'s computer keeps going');

    if ($limited > 0) {
        $staff = $connect('http://127.0.0.1/callback', $limited);
        SomcpConfig::set(SomcpConfig::REQUIRED_PROFILE, (string) _PS_ADMIN_PROFILE_);
        $ended = SomcpOAuthServer::endDisallowedConnections();
        $oauthCheck($ended >= 1 && !$consented($staff['client']), 'a profile left out ends its employees\' connections when the settings are saved');
        $oauthCheck(SomcpOAuthToken::refresh($staff['refresh'], $staff['client'])['error'] === 'invalid_grant', 'a profile left out, the tokens cannot be renewed');
        $oauthCheck($consented($local['client']), 'a super administrator\'s connection stays');
    }
} catch (Throwable $e) {
    $failures[] = 'connections no longer allowed: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
} finally {
    foreach ([[SomcpConfig::REDIRECT_HOSTS, $hostsWere, $hostsOwn], [SomcpConfig::REQUIRED_PROFILE, $profileWere, $profileOwn]] as [$key, $was, $own]) {
        if (Shop::isFeatureActive() && !$own) {
            Configuration::deleteFromContext($key);
        } else {
            SomcpConfig::set($key, $key === SomcpConfig::REDIRECT_HOSTS && $was === '' ? SomcpConfig::NO_HOSTS : $was);
        }
    }
    foreach ($madeClients as $idClient) {
        foreach (['somcp_oauth_access_token', 'somcp_oauth_refresh_token', 'somcp_oauth_consent', 'somcp_oauth_client'] as $table) {
            Db::getInstance()->delete($table, '`id_client` = ' . (int) $idClient);
        }
    }
    if ($limited > 0) {
        $limitedEmployee = new Employee($limited);
        $idLimitedProfile = (int) $limitedEmployee->id_profile;
        $limitedEmployee->delete();
        (new Profile($idLimitedProfile))->delete();
    }
}

// A module archive deposited, then installed, as a merchant does it (#252):
// the scenario of somcp_upload_module only covers its refusals. The archive
// goes in the way any assistant puts a file on the shop, a deposit opened for
// the tool and filled with a data URI, and the module is removed afterwards.
$uploadName = 'somcpuploadtest';
$upload = $registry->get('somcp_upload_module');
if ($upload !== null) {
    ++$calls;
    $reference = SomcpUpload::inviteFor((int) $employee->id, $upload, SomcpUpload::ARG_REF);
    $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
    $entered = $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter(
        $invitation,
        'data',
        'data:application/zip;base64,' . base64_encode(somcpTestModuleArchive($uploadName, '1.0.0')),
        $uploadName . '.zip'
    );
    if ($entered !== '') {
        $failures[] = 'somcp_upload_module (an archive installed): the archive was not deposited - ' . $entered;
    } else {
        try {
            $result = SomcpToolRegistry::run($upload, [SomcpUpload::ARG_REF => $reference], [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $upload->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => [SomcpUpload::ARG_REF => $reference],
            ]);
            $installed = (string) Db::getInstance()->getValue(
                'SELECT `version` FROM `' . _DB_PREFIX_ . "module` WHERE `name` = '" . pSQL($uploadName) . "'"
            );
            if (!empty($result['isError']) || $installed !== '1.0.0') {
                $failures[] = 'somcp_upload_module (an archive installed): expected ' . $uploadName . ' 1.0.0 installed, got "'
                    . $installed . '" - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_upload_module (an archive deposited, then installed)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_upload_module (an archive installed): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            $left = Module::getInstanceByName($uploadName);
            if ($left instanceof Module && Module::isInstalled($uploadName)) {
                $left->uninstall();
            }
            Tools::deleteDirectory(_PS_MODULE_DIR_ . $uploadName);
        }
    }
}

// A module without config.xml upgraded from its archive (#504). Without that
// file the core includes the main file of every module it lists, so reading
// the installed module before the new files land would declare the class of
// the old version for the rest of the request. The module is installed by
// another process for the same reason: installing it here would declare its
// class in this one and hide what the tool does.
$upgradeName = 'somcptestupgrade';
$upgradeTool = $registry->get('somcp_upgrade_module');
if ($upgradeTool !== null) {
    ++$calls;
    // The archive of the shop tests, less its config.xml.
    $withoutConfig = static function (string $version) use ($upgradeName): string {
        $file = (string) tempnam(sys_get_temp_dir(), 'somcp-upgrade');
        file_put_contents($file, somcpTestModuleArchive($upgradeName, $version));
        $zip = new ZipArchive();
        $zip->open($file);
        $zip->deleteName($upgradeName . '/config.xml');
        $zip->close();
        $bytes = (string) file_get_contents($file);
        @unlink($file);

        return $bytes;
    };
    // Not bin/console: its module manager clears the Symfony cache, which
    // deletes the container this run keeps using (see test-module.php).
    $console = static function (string $action) use ($psRoot, $upgradeName): string {
        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-module.php') . ' ' . escapeshellarg($psRoot)
            . ' ' . escapeshellarg($action) . ' ' . escapeshellarg($upgradeName) . ' 2>&1', $output);

        return implode("\n", $output);
    };
    $upgradeDir = _PS_MODULE_DIR_ . $upgradeName . '/';
    try {
        $first = (string) tempnam(sys_get_temp_dir(), 'somcp-upgrade');
        file_put_contents($first, $withoutConfig('1.0.0'));
        $zip = new ZipArchive();
        $zip->open($first);
        $zip->extractTo(_PS_MODULE_DIR_);
        $zip->close();
        @unlink($first);
        $installLog = $console('install');
        $before = (string) Db::getInstance()->getValue(
            'SELECT `version` FROM `' . _DB_PREFIX_ . "module` WHERE `name` = '" . pSQL($upgradeName) . "'"
        );
        $reference = SomcpUpload::inviteFor((int) $employee->id, $upgradeTool, SomcpUpload::ARG_REF);
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter(
            $invitation,
            'data',
            'data:application/zip;base64,' . base64_encode($withoutConfig('1.0.1')),
            $upgradeName . '.zip'
        );
        if ($before !== '1.0.0') {
            $failures[] = 'somcp_upgrade_module (a module without config.xml): the test module was not installed - ' . $installLog;
        } elseif ($entered !== '') {
            $failures[] = 'somcp_upgrade_module (a module without config.xml): the archive was not deposited - ' . $entered;
        } else {
            $result = SomcpToolRegistry::run($upgradeTool, [SomcpUpload::ARG_REF => $reference], [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $upgradeTool->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => [SomcpUpload::ARG_REF => $reference],
            ]);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '');
            }
            $answer = json_decode(trim($text), true);
            if (!empty($result['isError']) || !is_array($answer) || ($answer['upgraded'] ?? null) !== true
                || ($answer['version_before'] ?? null) !== '1.0.0' || ($answer['version_after'] ?? null) !== '1.0.1') {
                $failures[] = 'somcp_upgrade_module (a module without config.xml): expected 1.0.0 upgraded to 1.0.1 - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_upgrade_module (a module without config.xml, from its archive)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_upgrade_module (a module without config.xml): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $console('uninstall');
        Tools::deleteDirectory($upgradeDir);
    }
}

// Tools declared with attributes, read as PrestaShop's MCP server reads them:
// isMcpCompliant() taken from a parent class, a method declared on an abstract
// class and one on a class another extends, a static method, and index.php
// left unread. The module is installed by another process, so its class is
// first declared here by the reading itself (see test-module.php). It is only
// read once Find compatible modules has searched for it, and only from
// PrestaShop 8.2, the first version PrestaShop's MCP server installs on:
// below it, the search leaves it out.
$attrName = 'somcptestattr';
$foundBefore = Configuration::getGlobalValue(SomcpModuleSearch::FOUND);
$attrDir = _PS_MODULE_DIR_ . $attrName . '/';
$attrTool = static function (string $class, string $body, string $extends = ''): string {
    return "<?php\nnamespace SomcpTestAttr;\n\nuse PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpTool;\n\n"
        . ($extends === '' && strpos($class, 'Base') === 0 ? 'abstract ' : '') . 'class ' . $class
        . ($extends !== '' ? ' extends ' . $extends : '') . "\n{\n" . $body . "}\n";
};
$attrFiles = [
    $attrName . '.php' => "<?php\nif (!defined('_PS_VERSION_')) {\n    exit;\n}\n\nrequire_once __DIR__ . '/classes/SomcptestattrBase.php';\n\n"
        . "spl_autoload_register(static function (string \$class): void {\n"
        . "    if (strpos(\$class, 'SomcpTestAttr\\\\') === 0 && is_file(\$file = __DIR__ . '/src/' . substr(\$class, 14) . '.php')) {\n"
        . "        require \$file;\n    }\n});\n\n"
        . "class Somcptestattr extends SomcptestattrBase\n{\n    public function __construct()\n    {\n"
        . "        \$this->name = 'somcptestattr';\n        \$this->tab = 'administration';\n        \$this->version = '1.0.0';\n"
        . "        \$this->author = 'Novalo';\n        \$this->need_instance = 0;\n"
        . "        \$this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];\n        parent::__construct();\n"
        . "        \$this->displayName = 'Somcp test module';\n        \$this->description = 'Installed and removed by the shop tests.';\n    }\n}\n",
    'classes/SomcptestattrBase.php' => "<?php\nif (!defined('_PS_VERSION_')) {\n    exit;\n}\n\nabstract class SomcptestattrBase extends Module\n{\n"
        . "    public function isMcpCompliant()\n    {\n        return true;\n    }\n}\n",
    'src/BaseTools.php' => $attrTool('BaseTools', "    #[PsMcpTool(name: 'inherited_tool', description: 'Declared on an abstract class.', meta: ['mcp/permission' => ['view', 'AdminOrders']])]\n"
        . "    public function inherited(): string\n    {\n        return 'inherited ' . static::class;\n    }\n"),
    'src/ParentTools.php' => $attrTool('ParentTools', "    #[PsMcpTool(name: 'parent_tool', description: 'Declared on a class another one extends.', meta: ['somcp/permission' => ['edit', 'AdminOrders']])]\n"
        . "    public function fromParent(): string\n    {\n        return 'parent ' . static::class;\n    }\n", 'BaseTools'),
    'src/ChildTools.php' => $attrTool('ChildTools', "    #[PsMcpTool(name: 'static_tool', description: 'A static method.', meta: ['somcp/permission' => ['edit', 'AdminOrders'], 'mcp/permission' => ['view', 'AdminCustomers']])]\n"
        . "    public static function counted(int \$times = 2): string\n    {\n        return 'static ' . \$times;\n    }\n", 'ParentTools'),
    'src/HintTools.php' => $attrTool('HintTools', "    #[PsMcpTool(name: 'open_tool', description: 'Reaches a service outside the shop.', annotations: new \\PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpToolAnnotations(readOnlyHint: true, openWorldHint: true), meta: ['mcp/permission' => ['view', 'AdminOrders']])]\n"
        . "    public function open(): string\n    {\n        return 'open';\n    }\n\n"
        . "    #[PsMcpTool(name: 'closed_tool', description: 'Stays inside the shop.', annotations: new \\PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpToolAnnotations(readOnlyHint: true, openWorldHint: false), meta: ['mcp/permission' => ['view', 'AdminOrders']])]\n"
        . "    public function closed(): string\n    {\n        return 'closed';\n    }\n"),
    'src/index.php' => $attrTool('IndexTools', "    #[PsMcpTool(name: 'index_tool', description: 'In index.php, which neither server reads.')]\n"
        . "    public function index(): string\n    {\n        return 'index';\n    }\n"),
];
++$calls;
try {
    foreach ($attrFiles as $path => $content) {
        @mkdir(dirname($attrDir . $path), 0755, true);
        file_put_contents($attrDir . $path, $content);
    }
    $installLog = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-module.php') . ' ' . escapeshellarg($psRoot)
        . ' install ' . $attrName . ' 2>&1', $installLog);

    $attrNames = static function (): array {
        return array_map(static function (Module $module): string {
            return (string) $module->name;
        }, SomcpPsMcpTools::modules());
    };
    if (in_array($attrName, $attrNames(), true)) {
        $failures[] = 'attributes: a module was read before Find compatible modules searched for it';
    }
    $attrModule = null;
    $attrSearch = SomcpModuleSearch::run();
    if (in_array($attrName, $attrSearch[SomcpModuleSearch::ATTRIBUTES], true)) {
        foreach (SomcpPsMcpTools::modules() as $candidate) {
            if ($candidate->name === $attrName) {
                $attrModule = $candidate;
            }
        }
    }
    if (version_compare(_PS_VERSION_, SomcpModuleSearch::SERVER_MIN, '<')) {
        if ($attrModule !== null || !in_array($attrName, $attrSearch[SomcpModuleSearch::LEFT_OUT], true)) {
            $failures[] = 'attributes: below PrestaShop ' . SomcpModuleSearch::SERVER_MIN . ' a module declaring tools for its MCP server was not left out';
        } else {
            printf("  %-6s %s\n", 'ok', 'attributes (left out below PrestaShop ' . SomcpModuleSearch::SERVER_MIN . ')');
        }
    } elseif ($attrModule === null) {
        $failures[] = 'attributes: a module taking isMcpCompliant() from its parent class was not read - ' . implode(' ', $installLog);
    } else {
        $declared = array_column(SomcpPsMcpTools::declarations($attrModule)['tools'], null, 'name');
        $names = array_keys($declared);
        sort($names);
        $expected = [
            'closed_tool' => [[], 'closed'],
            'inherited_tool' => [[], 'inherited SomcpTestAttr\\ChildTools'],
            'open_tool' => [[], 'open'],
            'parent_tool' => [[], 'parent SomcpTestAttr\\ParentTools'],
            'static_tool' => [['times' => 3], 'static 3'],
        ];
        if ($names !== array_keys($expected)) {
            $failures[] = 'attributes: expected the tools ' . implode(', ', array_keys($expected)) . ', each once, got ' . implode(', ', $names);
        } else {
            foreach ($expected as $tool => [$arguments, $answer]) {
                $result = $declared[$tool]['handler']($arguments);
                if (($result['text'] ?? null) !== $answer) {
                    $failures[] = 'attributes: ' . $tool . ' answered ' . json_encode($result) . ', expected "' . $answer . '"';
                }
            }
            // The right a tool names in its meta: under mcp/, under the
            // somcp/ of 2.1.1 that a module already written still uses, and
            // mcp/ when both are there. A right no longer read would not
            // fail anywhere: the tool would only ask for less.
            $rights = [
                'inherited_tool' => ['view', 'AdminOrders'],
                'parent_tool' => ['edit', 'AdminOrders'],
                'static_tool' => ['view', 'AdminCustomers'],
            ];
            foreach ($rights as $tool => $right) {
                if (($declared[$tool]['permission'] ?? null) !== $right) {
                    $failures[] = 'attributes: ' . $tool . ' names the right ' . json_encode($right) . ' in its meta, read as ' . json_encode($declared[$tool]['permission'] ?? null);
                }
            }
            // openWorldHint as the module wrote it: true is kept, false and
            // silence leave the tool announced as working inside the shop.
            foreach (['open_tool' => true, 'closed_tool' => false, 'inherited_tool' => false] as $tool => $open) {
                $contracted = SomcpContract::tool($declared[$tool], $attrName);
                $hint = $contracted === null ? null : ($contracted->describe()['annotations']['openWorldHint'] ?? null);
                if ($hint !== $open) {
                    $failures[] = 'attributes: ' . $tool . ' should be announced with openWorldHint ' . json_encode($open) . ', got ' . json_encode($hint);
                }
            }
            printf("  %-6s %s\n", 'ok', 'attributes (read once searched for, an inherited isMcpCompliant(), inherited and static methods, index.php left out, the right of a meta under mcp/ and under somcp/, openWorldHint)');
        }
    }
} catch (Throwable $e) {
    $failures[] = 'attributes: ' . get_class($e) . ' - ' . $e->getMessage();
} finally {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-module.php') . ' ' . escapeshellarg($psRoot)
        . ' uninstall ' . $attrName . ' 2>&1');
    Tools::deleteDirectory($attrDir);
    if (!is_string($foundBefore)) {
        SomcpModuleSearch::purge();
    } else {
        Configuration::updateGlobalValue(SomcpModuleSearch::FOUND, (string) $foundBefore);
    }
}

// A module publishing through the hook is not called before Find compatible
// modules has found it: the diagnostic names it as waiting, and its tool
// only reaches the list once searched for. One made for another version of
// PrestaShop is left out, as a module declaring attributes would be.
$hookName = 'somcptesthook';
$hookDir = _PS_MODULE_DIR_ . $hookName . '/';
$oldName = 'somcptestold';
$oldDir = _PS_MODULE_DIR_ . $oldName . '/';
// The main file of a test module subscribed to the tools hook, up to the
// version of PrestaShop $max says, written as PHP.
$hookModule = static function (string $name, string $max): string {
    return "<?php\nif (!defined('_PS_VERSION_')) {\n    exit;\n}\n\n"
        . 'class ' . ucfirst($name) . " extends Module\n{\n    public function __construct()\n    {\n"
        . "        \$this->name = '" . $name . "';\n        \$this->tab = 'administration';\n        \$this->version = '1.0.0';\n"
        . "        \$this->author = 'Novalo';\n        \$this->need_instance = 0;\n"
        . "        \$this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => " . $max . "];\n        parent::__construct();\n"
        . "        \$this->displayName = 'Somcp hook test module';\n        \$this->description = 'Installed and removed by the shop tests.';\n    }\n\n"
        . "    public function install()\n    {\n        return parent::install() && \$this->registerHook('actionSomcpRegisterTools');\n    }\n\n"
        . "    public function hookActionSomcpRegisterTools(array \$params): array\n    {\n"
        . "        return ['tools' => [[\n            'name' => 'ping',\n            'title' => 'Ping',\n"
        . "            'description' => 'Answers pong. A tool of the shop tests.',\n"
        . "            'input' => ['type' => 'object', 'properties' => ['word' => ['type' => 'string', 'description' => 'Any word.']], 'additionalProperties' => false],\n"
        . "            'annotations' => ['readOnlyHint' => true],\n            'handler' => [\$this, 'ping'],\n        ], [\n"
        . "            'name' => 'reach',\n            'description' => 'Reaches a service outside the shop. A tool of the shop tests.',\n"
        . "            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => true],\n            'handler' => [\$this, 'ping'],\n        ], [\n"
        . "            'name' => 'closed',\n            'description' => 'Stays inside the shop. A tool of the shop tests.',\n"
        . "            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],\n            'handler' => [\$this, 'ping'],\n        ]]];\n    }\n\n"
        . "    public function ping(array \$args, array \$context): array\n    {\n        return ['text' => 'pong'];\n    }\n}\n";
};
$foundBefore = Configuration::getGlobalValue(SomcpModuleSearch::FOUND);
$freshRegistry = static function (): SomcpToolRegistry {
    // PrestaShop keeps the modules of each hook for the whole request, read
    // before the test module was installed by another process.
    Cache::clean('hook_module_exec_list_*');
    $instance = new ReflectionProperty(SomcpToolRegistry::class, 'instance');
    $instance->setAccessible(true);
    $instance->setValue(null, null);

    return SomcpToolRegistry::getInstance();
};
++$calls;
try {
    @mkdir($hookDir, 0755, true);
    @mkdir($oldDir, 0755, true);
    file_put_contents($hookDir . $hookName . '.php', $hookModule($hookName, '_PS_VERSION_'));
    $installLog = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-module.php') . ' ' . escapeshellarg($psRoot)
        . ' install ' . $hookName . ' 2>&1', $installLog);
    $hookTool = SomcpToolRegistry::qualify('ping', $hookName);

    SomcpModuleSearch::purge();
    if (!in_array($hookName, SomcpModuleSearch::waiting(), true)) {
        $failures[] = 'hook search: a module subscribed to the hook was not named as waiting for a search - ' . implode(' ', $installLog);
    } elseif ($freshRegistry()->get($hookTool) !== null) {
        $failures[] = 'hook search: a module subscribed to the hook was called before Find compatible modules searched for it';
    } elseif (!in_array($hookName, SomcpModuleSearch::run()[SomcpModuleSearch::HOOK], true)) {
        $failures[] = 'hook search: Find compatible modules did not find a module subscribed to the hook';
    } elseif ($freshRegistry()->get($hookTool) === null || SomcpModuleSearch::waiting() !== []) {
        $failures[] = 'hook search: the tool of a module found by the search is not listed, or the module still waits';
    } else {
        printf("  %-6s %s\n", 'ok', 'hook search (a hook module waits for Find compatible modules, then is listed)');

        // openWorldHint from the hook's annotations: true is kept, false and
        // silence leave the tool announced as working inside the shop.
        $hintRegistry = $freshRegistry();
        foreach (['reach' => true, 'closed' => false, 'ping' => false] as $tool => $open) {
            $listed = $hintRegistry->get(SomcpToolRegistry::qualify($tool, $hookName));
            $hint = $listed === null ? null : ($listed->describe()['annotations']['openWorldHint'] ?? null);
            if ($hint !== $open) {
                $failures[] = 'hook search: ' . $tool . ' should be announced with openWorldHint ' . json_encode($open) . ', got ' . json_encode($hint);
            }
        }

        // The same module, as if made for another version of PrestaShop: it
        // installs as it is, then says it only runs up to 1.7. Built for the
        // first time in this process after that, it is left out of a search
        // and never called.
        file_put_contents($oldDir . $oldName . '.php', $hookModule($oldName, '_PS_VERSION_'));
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-module.php') . ' ' . escapeshellarg($psRoot)
            . ' install ' . $oldName . ' 2>&1', $installLog);
        file_put_contents($oldDir . $oldName . '.php', $hookModule($oldName, "'1.7.8.11'"));
        $oldSearch = SomcpModuleSearch::run();
        if (in_array($oldName, $oldSearch[SomcpModuleSearch::HOOK], true) || !in_array($oldName, $oldSearch[SomcpModuleSearch::LEFT_OUT], true)
            || $freshRegistry()->get(SomcpToolRegistry::qualify('ping', $oldName)) !== null || SomcpModuleSearch::waiting() !== []) {
            $failures[] = 'hook search: a module that does not run on this version of PrestaShop was not left out - ' . implode(' ', $installLog);
        } else {
            printf("  %-6s %s\n", 'ok', 'hook search (a module made for another version of PrestaShop is left out)');
        }
    }
} catch (Throwable $e) {
    $failures[] = 'hook search: ' . get_class($e) . ' - ' . $e->getMessage();
} finally {
    foreach ([$hookName => $hookDir, $oldName => $oldDir] as $name => $dir) {
        if (is_file($dir . $name . '.php')) {
            // Uninstalled as a module that runs here, whatever the test left.
            file_put_contents($dir . $name . '.php', $hookModule($name, '_PS_VERSION_'));
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-module.php') . ' ' . escapeshellarg($psRoot)
                . ' uninstall ' . $name . ' 2>&1');
        }
        Tools::deleteDirectory($dir);
    }
    if (!is_string($foundBefore)) {
        SomcpModuleSearch::purge();
    } else {
        Configuration::updateGlobalValue(SomcpModuleSearch::FOUND, (string) $foundBefore);
    }
    $freshRegistry();
}

// The prompts as PrestaShop's MCP server runs them: each method of
// src/PsMcpServer/Prompts.php, run as the account chosen for that server,
// answers with the prompt of this module's endpoint, the tools named there
// first. Switched off for connected assistants, or with no account chosen, it
// is refused. Without that server, the refusal is a RuntimeException.
$accountBefore = SomcpConfig::get(SomcpConfig::PS_MCP_EMPLOYEE);
$promptsOffBefore = SomcpConfig::get(SomcpConfig::PROMPTS_OFF);
try {
    Somcp::dependencies();
    $officialPrompts = new Novalo\Somcp\PsMcpServer\Prompts();
    SomcpConfig::set(SomcpConfig::PS_MCP_EMPLOYEE, (string) $employee->id);
    $promptMethods = array_filter((new ReflectionClass($officialPrompts))->getMethods(ReflectionMethod::IS_PUBLIC), static function (ReflectionMethod $method): bool {
        return $method->getDeclaringClass()->getName() === Novalo\Somcp\PsMcpServer\Prompts::class;
    });
    $ownPrompts = glob(_PS_MODULE_DIR_ . 'somcp/prompts/*/prompt.json') ?: [];
    if (count($promptMethods) !== count($ownPrompts)) {
        $failures[] = 'official prompts: ' . count($promptMethods) . ' methods for ' . count($ownPrompts) . ' prompts';
    }
    $promptsOk = true;
    foreach ($promptMethods as $method) {
        ++$calls;
        $messages = $method->invoke($officialPrompts);
        if (!is_array($messages) || ($messages[0]['role'] ?? null) !== 'user' || !is_string($messages[0]['content'] ?? null)
            || strpos($messages[0]['content'], 'somcp-' . SomcpCompact::SEARCH_TOOL) === false) {
            $failures[] = 'official prompts: ' . $method->getName() . ' answered ' . Tools::substr((string) json_encode($messages), 0, 300);
            $promptsOk = false;
        }
    }
    $lookup = $officialPrompts->orderLookup('XKBKNABJK');
    if (strpos($lookup[0]['content'], "- order: XKBKNABJK\n") === false) {
        $failures[] = 'official prompts: the order given to orderLookup() is not in its answer';
        $promptsOk = false;
    }
    foreach ([[SomcpConfig::PROMPTS_OFF, 'somcp-order-lookup', 'switched off'], [SomcpConfig::PS_MCP_EMPLOYEE, '0', 'with no account']] as [$key, $value, $case]) {
        SomcpConfig::set($key, $value);
        try {
            $officialPrompts->orderLookup();
            $failures[] = 'official prompts: answered ' . $case;
            $promptsOk = false;
        } catch (RuntimeException $e) {
        }
        SomcpConfig::set(SomcpConfig::PROMPTS_OFF, (string) $promptsOffBefore);
        SomcpConfig::set(SomcpConfig::PS_MCP_EMPLOYEE, (string) $employee->id);
    }
    if ($promptsOk) {
        printf("  %-6s %s\n", 'ok', 'prompts for PrestaShop\'s MCP server (' . count($promptMethods) . ', refused switched off or with no account)');
    }
} catch (Throwable $e) {
    $failures[] = 'official prompts: ' . get_class($e) . ' - ' . $e->getMessage();
} finally {
    SomcpConfig::set(SomcpConfig::PS_MCP_EMPLOYEE, (string) $accountBefore);
    SomcpConfig::set(SomcpConfig::PROMPTS_OFF, (string) $promptsOffBefore);
}

// A product changed by its tags alone, then searched for: the index holds
// the tags, categories, features and combinations as well as the texts, and
// the scenarios only read the tool's answer, never the index. The tag is new,
// so the word can only be in the index if the update indexed the product
// again; the product's tags and the setting are put back afterwards.
$updateProduct = $registry->get('somcp_update_product');
$idIndexed = 1;
$idLangEn = (int) Language::getIdByIso('en');
if ($updateProduct !== null && $idLangEn > 0) {
    ++$calls;
    $indexation = Configuration::get('PS_SEARCH_INDEXATION');
    $tagsBefore = Tag::getProductTags($idIndexed);
    Configuration::updateValue('PS_SEARCH_INDEXATION', 1);
    try {
        $result = SomcpToolRegistry::run($updateProduct, [
            'id_product' => $idIndexed,
            'languages' => ['en'],
            'seo' => ['tags' => ['en' => 'somcpreindexed']],
        ], [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $updateProduct->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $found = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'search_index` si'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'search_word` sw ON sw.`id_word` = si.`id_word`'
            . ' WHERE si.`id_product` = ' . $idIndexed . " AND sw.`word` = 'somcpreindexed'"
            . ' AND sw.`id_lang` = ' . $idLangEn . ' AND sw.`id_shop` = ' . (int) $context->shop->id
        );
        if (!empty($result['isError']) || $found === 0) {
            $failures[] = 'somcp_update_product (tags alone): expected the new tag in the search index, found '
                . $found . ' - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_product (tags alone, the product indexed again)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_product (tags alone): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        Tag::deleteTagsForProduct($idIndexed);
        foreach (is_array($tagsBefore) ? $tagsBefore : [] as $idLang => $names) {
            Tag::addTags((int) $idLang, $idIndexed, $names);
        }
        Configuration::updateValue('PS_SEARCH_INDEXATION', $indexation);
        Search::indexation(false, $idIndexed);
    }
}

// An order status icon given by deposit, then the status deleted twice
// (#224): the JSON scenarios cannot hold a real deposit, nor the identifier of
// a status they created, which differs from one version to the other. The
// icon form takes a GIF only, so a PNG is turned away at the deposit and a
// GIF is stored; the status created with it is then deleted, and deleting it
// again must be refused rather than read as a success.
$createStatus = $registry->get('somcp_create_order_status');
$deleteStatus = $registry->get('somcp_delete_order_status');
if ($createStatus !== null && $deleteStatus !== null) {
    $statusCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $statusText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $deposit = static function (string $dataUri, string $name) use ($createStatus, $employee): array {
        $reference = SomcpUpload::inviteFor((int) $employee->id, $createStatus, 'icon');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);

        return [
            $reference,
            $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter($invitation, 'data', $dataUri, $name),
        ];
    };

    ++$calls;
    [, $entered] = $deposit('data:image/png;base64,' . base64_encode((string) file_get_contents(__DIR__ . '/../../logo.png')), 'icon.png');
    if ($entered === '' || strpos($entered, 'only gif are accepted') === false) {
        $failures[] = 'somcp_create_order_status (a PNG icon): expected the deposit to take a GIF only, got "' . $entered . '"';
    } else {
        printf("  %-6s %s\n", 'error', 'somcp_create_order_status (a PNG icon turned away at the deposit)');
    }

    ++$calls;
    // The smallest valid GIF: one transparent pixel.
    [$reference, $entered] = $deposit('data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'icon.gif');
    $idCreated = 0;
    if ($entered !== '') {
        $failures[] = 'somcp_create_order_status (a GIF icon): the GIF was not deposited - ' . $entered;
    } else {
        try {
            $result = $statusCall($createStatus, [
                'languages' => ['en'],
                'name' => ['en' => 'Somcp deleted twice'],
                'icon' => ['upload_ref' => $reference],
            ]);
            $answer = json_decode(trim($statusText($result)), true);
            $idCreated = is_array($answer) ? (int) ($answer['status_id'] ?? 0) : 0;
            if (!empty($result['isError']) || $idCreated === 0 || empty($answer['icon']['stored'])) {
                $failures[] = 'somcp_create_order_status (a GIF icon): expected a status created with its icon stored - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_order_status (a GIF icon deposited, then stored)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_create_order_status (a GIF icon): ' . get_class($e) . ' - ' . $e->getMessage();
        }
    }

    if ($idCreated > 0) {
        $calls += 2;
        try {
            $result = $statusCall($deleteStatus, ['status_id' => $idCreated]);
            $text = $statusText($result);
            $missing = array_filter(['"deleted": true', '"language": "en"', '"orders_with_it": 0'], static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            });
            if (!empty($result['isError']) || $missing !== []) {
                $failures[] = 'somcp_delete_order_status (a status the merchant created): expected it deleted - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_order_status (a status the merchant created)');
            }

            $result = $statusCall($deleteStatus, ['status_id' => $idCreated]);
            $text = $statusText($result);
            if (empty($result['isError']) || strpos($text, 'Nothing was deleted') === false
                || strpos($text, 'no order status of this shop has the identifier ' . $idCreated) === false) {
                $failures[] = 'somcp_delete_order_status (the same status again): expected a refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_delete_order_status (the same status again, refused)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_delete_order_status (a status the merchant created): ' . get_class($e) . ' - ' . $e->getMessage();
        }
    }
}

// A social title created with an image (#439), then found in the list with
// that image as a download_ref. The demo titles 1 and 2 are never touched;
// the title made here is deleted with somcp_delete_title, and by the cleanup
// with its image whatever happens.
$createTitle = $registry->get('somcp_create_title');
$listTitles = $registry->get('somcp_list_titles');
if ($createTitle !== null && $listTitles !== null) {
    $calls += 2;
    $titleCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $titleText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $idTitle = 0;
    try {
        // The smallest valid GIF: one transparent pixel.
        $reference = SomcpUpload::inviteFor((int) $employee->id, $createTitle, 'image');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'title.gif');
        if ($entered !== '') {
            $failures[] = 'somcp_create_title (a GIF image): the GIF was not deposited - ' . $entered;
        } else {
            $result = $titleCall($createTitle, [
                'languages' => ['en'],
                'name' => ['en' => 'Somcp Dr.'],
                'gender' => 'other',
                'image' => ['upload_ref' => $reference],
            ]);
            $created = json_decode(trim($titleText($result)), true);
            $idTitle = is_array($created) ? (int) ($created['id_gender'] ?? 0) : 0;
            if (!empty($result['isError']) || $idTitle <= 0 || empty($created['created'])
                || ($created['gender'] ?? '') !== 'other' || empty($created['image'])) {
                $failures[] = 'somcp_create_title (a title with a GIF image): expected it created with its image - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_title (a title with a GIF image)');
                $listed = json_decode(trim($titleText($titleCall($listTitles, []))), true);
                $found = null;
                foreach ((array) ($listed['titles'] ?? []) as $title) {
                    if ((int) ($title['id_gender'] ?? 0) === $idTitle) {
                        $found = $title;
                    }
                }
                if (!is_array($found) || ($found['names']['en'] ?? '') !== 'Somcp Dr.' || empty($found['image'])) {
                    $failures[] = 'somcp_list_titles (the title just created): expected it listed with its image';
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_list_titles (the title just created, with its image)');
                    $updateTitle = $registry->get('somcp_update_title');
                    if ($updateTitle !== null) {
                        $calls += 3;
                        // The item of the list given back whole, image included,
                        // is no change.
                        $same = json_decode(trim($titleText($titleCall($updateTitle, $found))), true);
                        if (!is_array($same) || ($same['changed'] ?? null) !== false) {
                            $failures[] = 'somcp_update_title (the listed item given back): expected no change';
                        } else {
                            printf("  %-6s %s\n", 'ok', 'somcp_update_title (the listed item given back, no change)');
                        }
                        $changed = json_decode(trim($titleText($titleCall($updateTitle, [
                            'id_gender' => $idTitle,
                            'languages' => ['en'],
                            'name' => ['en' => 'Somcp Prof.'],
                            'gender' => 'female',
                        ]))), true);
                        if (!is_array($changed) || empty($changed['changed'])
                            || ($changed['title']['names']['en'] ?? '') !== 'Somcp Prof.'
                            || ($changed['title']['gender'] ?? '') !== 'female') {
                            $failures[] = 'somcp_update_title (a new name and gender): expected both changed';
                        } else {
                            printf("  %-6s %s\n", 'ok', 'somcp_update_title (a new name and gender)');
                        }
                        $again = SomcpUpload::inviteFor((int) $employee->id, $updateTitle, 'image');
                        $deposit = $again === '' ? null : SomcpUpload::find($again, (int) $employee->id);
                        $sent = $deposit === null
                            ? 'no deposit could be opened'
                            : SomcpUpload::enter($deposit, 'data', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'title2.gif');
                        $replaced = $sent !== '' ? null : json_decode(trim($titleText($titleCall($updateTitle, [
                            'id_gender' => $idTitle,
                            'image' => ['upload_ref' => $again],
                        ]))), true);
                        if (!is_array($replaced) || empty($replaced['changed'])
                            || !in_array('image', array_column((array) ($replaced['changes'] ?? []), 'field'), true)
                            || empty($replaced['title']['image'])) {
                            $failures[] = 'somcp_update_title (a new image): expected it replaced - ' . $sent;
                        } else {
                            printf("  %-6s %s\n", 'ok', 'somcp_update_title (a new image)');
                        }
                    }
                    // Deleted with somcp_delete_title (#441): answered as it
                    // was, then gone from the list, its image file with it.
                    $deleteTitle = $registry->get('somcp_delete_title');
                    if ($deleteTitle !== null) {
                        $deleted = json_decode(trim($titleText($titleCall($deleteTitle, ['id_gender' => $idTitle]))), true);
                        $relisted = json_decode(trim($titleText($titleCall($listTitles, []))), true);
                        $still = in_array($idTitle, array_map('intval', array_column((array) ($relisted['titles'] ?? []), 'id_gender')), true);
                        if (!is_array($deleted) || empty($deleted['deleted'])
                            || (int) ($deleted['title']['id_gender'] ?? 0) !== $idTitle
                            || array_key_exists('image', (array) ($deleted['title'] ?? []))
                            || $still || is_file(_PS_GENDERS_DIR_ . $idTitle . '.jpg')) {
                            $failures[] = 'somcp_delete_title (the title just created): expected it deleted, unlisted and its image removed';
                        } else {
                            printf("  %-6s %s\n", 'ok', 'somcp_delete_title (the title just created, with its image)');
                            $idTitle = 0;
                        }
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_title (a title with a GIF image): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever failed above, the title made here does not stay.
        if ($idTitle > 0) {
            $left = new Gender($idTitle);
            if (Validate::isLoadedObject($left)) {
                $left->deleteImage();
                $left->delete();
            }
        }
    }
}

// The filters and orders of the list of groups (#447): a Discount of 5 on
// group 2, read back by reduction_min; group 1, Visitor, has no member in the
// demo data; the Discount is set back in a finally.
$listGroups = $registry->get('somcp_list_customer_groups');
if ($listGroups !== null) {
    $calls += 3;
    $listCall = static function (array $arguments) use ($listGroups, $context, $employee): array {
        $result = SomcpToolRegistry::run($listGroups, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $listGroups->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $guest = new Group(2);
    $guestReduction = (float) $guest->reduction;
    try {
        $guest->reduction = 5;
        $guest->update();
        // Compared with the whole list rather than fixed numbers: another test
        // may have left a customer in a group, or a group of its own.
        $all = $listCall([])['groups'] ?? [];
        $ids = static function (array $groups): array {
            return array_map('intval', array_column($groups, 'id_group'));
        };
        $expectDiscounted = $ids(array_filter($all, static function (array $g): bool { return (float) $g['reduction'] >= 0.01; }));
        $expectEmpty = $ids(array_filter($all, static function (array $g): bool { return (int) $g['members_count'] === 0; }));
        $discounted = $ids($listCall(['reduction_min' => 0.01])['groups'] ?? []);
        $empty = $ids($listCall(['members_max' => 0])['groups'] ?? []);
        $byMembers = array_map('intval', array_column($listCall(['sort' => 'members_desc'])['groups'] ?? [], 'members_count'));
        $descending = $byMembers;
        rsort($descending);
        if (!in_array(2, $discounted, true) || $discounted !== $expectDiscounted) {
            $failures[] = 'somcp_list_customer_groups (reduction_min 0.01): expected ' . json_encode($expectDiscounted) . ', group 2 among them - ' . json_encode($discounted);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_customer_groups (the groups that give a discount)');
        }
        if ($empty !== $expectEmpty) {
            $failures[] = 'somcp_list_customer_groups (members_max 0): expected ' . json_encode($expectEmpty) . ' - ' . json_encode($empty);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_customer_groups (the groups nobody is in)');
        }
        if ($byMembers === [] || $byMembers !== $descending || count($byMembers) !== count($all)) {
            $failures[] = 'somcp_list_customer_groups (members_desc): expected the most members first - ' . json_encode($byMembers);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_customer_groups (sorted by members, most first)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_list_customer_groups (filters): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $guest = new Group(2);
        if ((float) $guest->reduction !== $guestReduction) {
            $guest->reduction = $guestReduction;
            $guest->update();
        }
    }
}

// The members of a group (#446): customer 1 is put in group 2 (Guest) if it
// is not already, then id_group must list exactly the rows of customer_group,
// as the View page of the group does, and id_default_group exactly the
// customers whose default group is 2. Both are read from the database rather
// than assumed from the demo data: the scenarios run before this check change
// the groups of the demo customers. The row is removed in a finally only when
// this check added it, so the shop is left as it was.
$searchCustomers = $registry->get('somcp_search_customers');
if ($searchCustomers !== null) {
    $calls += 2;
    $searchCall = static function (array $arguments) use ($searchCustomers, $context, $employee): array {
        $result = SomcpToolRegistry::run($searchCustomers, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $searchCustomers->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $ids = static function (array $answer): array {
        $found = array_map('intval', array_column($answer['customers'] ?? [], 'id_customer'));
        sort($found);

        return $found;
    };
    $db = Db::getInstance();
    $idShop = (int) $context->shop->id;
    $column = static function (string $sql) use ($db): array {
        $found = array_map('intval', array_column($db->executeS($sql) ?: [], 'id_customer'));
        sort($found);

        return $found;
    };
    $added = false;
    try {
        if (!$db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'customer_group` WHERE `id_customer` = 1 AND `id_group` = 2')) {
            (new Customer(1))->addGroups([2]);
            $added = true;
        }
        $members = $searchCall(['id_group' => 2, 'limit' => 100]);
        $defaults = $searchCall(['id_default_group' => 2, 'limit' => 100]);
        $expectedMembers = $column('SELECT c.`id_customer` FROM `' . _DB_PREFIX_ . 'customer` c'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'customer_group` cg ON cg.`id_customer` = c.`id_customer` AND cg.`id_group` = 2'
            . ' WHERE c.`id_shop` = ' . $idShop . ' AND c.`deleted` = 0');
        $expectedDefaults = $column('SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`'
            . ' WHERE `id_default_group` = 2 AND `id_shop` = ' . $idShop . ' AND `deleted` = 0');
        if ($ids($members) !== $expectedMembers || (int) ($members['total_count'] ?? 0) !== count($expectedMembers) || !in_array(1, $ids($members), true)) {
            $failures[] = 'somcp_search_customers (the members of group 2): expected ' . json_encode($expectedMembers) . ' - ' . json_encode($ids($members));
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_search_customers (the members of group 2)');
        }
        if ($ids($defaults) !== $expectedDefaults || (int) ($defaults['total_count'] ?? 0) !== count($expectedDefaults)) {
            $failures[] = 'somcp_search_customers (the default group 2): expected ' . json_encode($expectedDefaults) . ' - ' . json_encode($ids($defaults));
        } elseif ((int) (new Customer(1))->id_default_group !== 2 && in_array(1, $ids($defaults), true)) {
            $failures[] = 'somcp_search_customers (the default group 2): customer 1 is a member of group 2, not its default one - ' . json_encode($ids($defaults));
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_search_customers (the default group 2, not its other members)');
        }
        // The IP address of a visit of customer 2 (#626), read as
        // somcp_get_customer gives it, must find customer 2 and every other
        // account of the shop that visited from it, as the search box does.
        $ip = (string) $db->getValue('SELECT INET_NTOA(co.`ip_address`) FROM `' . _DB_PREFIX_ . 'connections` co'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'guest` g ON g.`id_guest` = co.`id_guest` WHERE g.`id_customer` = 2'
            . ' ORDER BY co.`id_connections` DESC');
        if ($ip !== '') {
            $calls += 1;
            $byIp = $searchCall(['ip_address' => $ip, 'limit' => 100]);
            $expectedByIp = $column('SELECT DISTINCT c.`id_customer` FROM `' . _DB_PREFIX_ . 'customer` c'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'guest` g ON g.`id_customer` = c.`id_customer`'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'connections` co ON co.`id_guest` = g.`id_guest`'
                . ' WHERE co.`ip_address` = ' . (int) ip2long($ip) . ' AND c.`id_shop` = ' . $idShop . ' AND c.`deleted` = 0');
            if ($ids($byIp) !== $expectedByIp || !in_array(2, $ids($byIp), true)) {
                $failures[] = 'somcp_search_customers (the IP address of a visit of customer 2): expected ' . json_encode($expectedByIp) . ' - ' . json_encode($byIp);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_search_customers (the IP address of a visit of customer 2)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_search_customers (members of a group): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($added) {
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'customer_group` WHERE `id_customer` = 1 AND `id_group` = 2');
        }
    }
}

// A customer group changed and put back (#443, #444, #445): the read of
// group 3 given back whole changes nothing, then Discount, Show prices, the
// category discounts and the authorized modules are changed and restored, in
// a finally so the demo group is left as it was.
$getGroup = $registry->get('somcp_get_customer_group');
$updateGroup = $registry->get('somcp_update_customer_group');
if ($getGroup !== null && $updateGroup !== null) {
    $calls += 11;
    $groupCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $stored = new Group(3);
    $storedReduction = (float) $stored->reduction;
    $storedShowPrices = (bool) $stored->show_prices;
    $storedModules = array_map('intval', array_column(Module::getAuthorizedModules(3, [(int) $context->shop->id]) ?: [], 'id_module'));
    sort($storedModules);
    try {
        $read = $groupCall($getGroup, ['id_group' => 3]);
        $same = isset($read['group']) ? $groupCall($updateGroup, $read['group']) : [];
        if (($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_customer_group (the read given back whole): expected no change - ' . json_encode($same);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_group (the read given back whole, no change)');
        }
        $discount = $groupCall($updateGroup, ['id_group' => 3, 'reduction' => 5]);
        $back = $groupCall($updateGroup, ['id_group' => 3, 'reduction' => 0]);
        if (empty($discount['changed']) || (float) ($discount['group']['reduction'] ?? -1) !== 5.0
            || empty($back['changed']) || (float) ($back['group']['reduction'] ?? -1) !== 0.0) {
            $failures[] = 'somcp_update_customer_group (a Discount of 5 then 0): expected both written';
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_group (a Discount of 5 then 0)');
        }
        $hidden = $groupCall($updateGroup, ['id_group' => 3, 'show_prices' => false]);
        $shown = $groupCall($updateGroup, ['id_group' => 3, 'show_prices' => true]);
        if (empty($hidden['changed']) || ($hidden['group']['show_prices'] ?? null) !== false
            || empty($shown['changed']) || ($shown['group']['show_prices'] ?? null) !== true) {
            $failures[] = 'somcp_update_customer_group (Show prices off then on): expected both written';
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_group (Show prices off then on)');
        }
        $set = $groupCall($updateGroup, ['id_group' => 3, 'category_discounts' => [['id_category' => 3, 'reduction' => 10]]]);
        $readBack = $groupCall($getGroup, ['id_group' => 3]);
        $rows = $readBack['group']['category_discounts'] ?? null;
        $kept = $groupCall($updateGroup, ['id_group' => 3, 'category_discounts' => is_array($rows) ? $rows : []]);
        $cleared = $groupCall($updateGroup, ['id_group' => 3, 'category_discounts' => []]);
        if (empty($set['changed'])
            || !is_array($rows) || count($rows) !== 1 || (int) ($rows[0]['id_category'] ?? 0) !== 3
            || ($rows[0]['category'] ?? null) !== 'Clothes' || (float) ($rows[0]['reduction'] ?? -1) !== 10.0
            || ($kept['changed'] ?? null) !== false
            || empty($cleared['changed']) || ($cleared['group']['category_discounts'] ?? null) !== []) {
            $failures[] = 'somcp_update_customer_group (10 % on Clothes, given back, then none): unexpected - '
                . json_encode([$set, $rows, $kept, $cleared]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_group (10 % on Clothes, given back, then none)');
        }
        $modules = $groupCall($getGroup, ['id_group' => 3])['group']['authorized_modules'] ?? null;
        $sameModules = $groupCall($updateGroup, ['id_group' => 3, 'authorized_modules' => is_array($modules) ? $modules : []]);
        if (!is_array($modules) || ($sameModules['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_customer_group (the authorized modules given back): expected no change - ' . json_encode($sameModules);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_group (the authorized modules given back, no change)');
        }
        // Payments by check is installed and hooked to the payment step by a
        // standard install; a shop without it skips the payment check.
        if (is_array($modules) && in_array('ps_checkpayment', $modules, true)) {
            $without = $groupCall($updateGroup, ['id_group' => 3, 'authorized_modules' => array_values(array_diff($modules, ['ps_checkpayment']))]);
            $again = $groupCall($updateGroup, ['id_group' => 3, 'authorized_modules' => $modules]);
            $hooked = (bool) Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'hook_module` hm'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'module` m ON m.`id_module` = hm.`id_module`'
                . " WHERE h.`name` = 'paymentOptions' AND m.`name` = 'ps_checkpayment' AND hm.`id_shop` = " . (int) $context->shop->id);
            if (empty($without['changed']) || in_array('ps_checkpayment', $without['group']['authorized_modules'] ?? ['ps_checkpayment'], true)
                || !in_array('ps_checkpayment', $without['group']['unauthorized_modules'] ?? [], true)
                || ($hooked && strpos((string) ($without['warning'] ?? ''), 'no longer see these payment modules') === false)
                || empty($again['changed']) || ($again['group']['authorized_modules'] ?? null) !== $modules) {
                $failures[] = 'somcp_update_customer_group (Payments by check set to No, then Yes): unexpected - '
                    . json_encode([$without['changes'] ?? $without, $without['warning'] ?? null, $again['changed'] ?? $again]);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_customer_group (Payments by check set to No, then Yes)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_customer_group: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The demo group has no category discount: whatever the test left is removed.
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'group_reduction` WHERE `id_group` = 3');
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'product_group_reduction_cache` WHERE `id_group` = 3');
        $left = new Group(3);
        if ((float) $left->reduction !== $storedReduction || (bool) $left->show_prices !== $storedShowPrices) {
            $left->reduction = $storedReduction;
            $left->show_prices = $storedShowPrices;
            $left->update();
        }
        $leftModules = array_map('intval', array_column(Module::getAuthorizedModules(3, [(int) $context->shop->id]) ?: [], 'id_module'));
        sort($leftModules);
        if ($leftModules !== $storedModules && $storedModules !== []) {
            Group::addModulesRestrictions(3, $storedModules, [(int) $context->shop->id]);
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
        }
    }
}

// The default groups changed and put back (#465): the Guests group set to
// Customer, read back through default_for of the list, then Guest again in a
// finally, so the demo roles are left as they were.
$updateDefaults = $registry->get('somcp_update_default_groups');
$listRoles = $registry->get('somcp_list_customer_groups');
if ($updateDefaults !== null && $listRoles !== null) {
    $calls += 2;
    $rolesCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $rolesOf = static function (int $idGroup) use ($rolesCall, $listRoles): ?array {
        foreach ($rolesCall($listRoles, [])['groups'] ?? [] as $group) {
            if ((int) ($group['id_group'] ?? 0) === $idGroup) {
                return $group['default_for'] ?? null;
            }
        }

        return null;
    };
    $storedGuests = (int) Configuration::get('PS_GUEST_GROUP', null, (int) Shop::getGroupFromShop((int) $context->shop->id), (int) $context->shop->id);
    try {
        $set = $rolesCall($updateDefaults, ['guests_group' => 3]);
        $roles = $rolesOf(3);
        if (empty($set['changed']) || count($set['changes'] ?? []) !== 1
            || ($set['default_groups']['guests_group'] ?? null) !== 3 || $roles !== ['guests', 'customers']) {
            $failures[] = 'somcp_update_default_groups (the Guests group set to 3): unexpected - ' . json_encode([$set, $roles]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_default_groups (the Guests group set to 3)');
        }
        $back = $rolesCall($updateDefaults, ['guests_group' => 2]);
        $roles = $rolesOf(2);
        if (empty($back['changed']) || $roles !== ['guests']) {
            $failures[] = 'somcp_update_default_groups (the Guests group given back to 2): unexpected - ' . json_encode([$back, $roles]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_default_groups (the Guests group given back to 2)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_default_groups: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Written where the tool writes, so the shop's own value is the demo one again.
        $rolesShop = (int) $context->shop->id;
        $rolesShopGroup = (int) Shop::getGroupFromShop($rolesShop);
        if ((int) Configuration::get('PS_GUEST_GROUP', null, $rolesShopGroup, $rolesShop) !== $storedGuests) {
            Configuration::updateValue('PS_GUEST_GROUP', $storedGuests, false, $rolesShopGroup, $rolesShop);
        }
    }
}

// A customer group created (#467, #468): named in every active language, read
// back with somcp_get_customer_group, every installed module authorized; then
// one with a category discount on Home and every module but Payments by check,
// whose payment is named in the warning. The first is then deleted with
// somcp_delete_customer_group (#469) and read back unknown; whatever is left is
// removed in a finally so the demo data keeps its three groups.
$createGroup = $registry->get('somcp_create_customer_group');
$readGroup = $registry->get('somcp_get_customer_group');
if ($createGroup !== null && $readGroup !== null) {
    $calls += 4;
    $deleteGroup = $registry->get('somcp_delete_customer_group');
    $newGroupCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $idNewGroup = 0;
    $idListsGroup = 0;
    try {
        $groupNames = [];
        foreach (Language::getLanguages(true, (int) $context->shop->id) as $language) {
            $groupNames[(string) $language['iso_code']] = 'Somcp test group';
        }
        // Left out, the method is the one of the shop, as the form presets
        // it: read from the shop rather than assumed from the demo data.
        $shopMethod = (int) Configuration::get('PRICE_DISPLAY_METHOD', null, (int) $context->shop->id_shop_group, (int) $context->shop->id) === 0
            ? 'tax_included' : 'tax_excluded';
        $created = $newGroupCall($createGroup, ['name' => $groupNames]);
        $idNewGroup = (int) ($created['id_group'] ?? 0);
        $read = $idNewGroup > 0 ? $newGroupCall($readGroup, ['id_group' => $idNewGroup]) : [];
        $installed = array_map('strval', array_column(Module::getModulesInstalled() ?: [], 'name'));
        sort($installed);
        $authorized = is_array($created['group']['authorized_modules'] ?? null) ? $created['group']['authorized_modules'] : [];
        $authorized = array_map('strval', $authorized);
        sort($authorized);
        if (($created['created'] ?? null) !== true || $idNewGroup <= 3
            || strpos((string) ($created['warning'] ?? ''), 'The group sees only the home category') !== 0
            || ($created['group']['price_display_method'] ?? null) !== $shopMethod
            || ($created['group']['show_prices'] ?? null) !== true
            || $authorized !== $installed
            || ($read['group']['id_group'] ?? $read['id_group'] ?? null) !== $idNewGroup) {
            $failures[] = 'somcp_create_customer_group (a group named in every language, read back): ' . json_encode([$created, $read]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_customer_group (a group named in every language, read back)');
        }
        if (in_array('ps_checkpayment', $installed, true)) {
            $home = (int) Configuration::get('PS_HOME_CATEGORY');
            $lists = $newGroupCall($createGroup, [
                'languages' => ['en'],
                'name' => ['en' => 'Somcp test lists'],
                'category_discounts' => [['id_category' => $home, 'reduction' => 10]],
                'authorized_modules' => array_values(array_diff($installed, ['ps_checkpayment'])),
            ]);
            $idListsGroup = (int) ($lists['id_group'] ?? 0);
            $readLists = $idListsGroup > 0 ? $newGroupCall($readGroup, ['id_group' => $idListsGroup]) : [];
            $rows = $readLists['group']['category_discounts'] ?? [];
            if (($lists['created'] ?? null) !== true || $idListsGroup <= 3
                || count($rows) !== 1 || (int) ($rows[0]['id_category'] ?? 0) !== $home || (float) ($rows[0]['reduction'] ?? 0) !== 10.0
                || ($readLists['group']['unauthorized_modules'] ?? null) !== ['ps_checkpayment']
                || strpos((string) ($lists['warning'] ?? ''), 'no longer see these payment modules') === false) {
                $failures[] = 'somcp_create_customer_group (a discount on Home, Payments by check left out): ' . json_encode([$lists, $readLists]);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_customer_group (a discount on Home, Payments by check left out)');
            }
        }
        if ($deleteGroup !== null && $idNewGroup > 3) {
            $calls += 2;
            $deleted = $newGroupCall($deleteGroup, ['id_group' => $idNewGroup]);
            $gone = $newGroupCall($readGroup, ['id_group' => $idNewGroup]);
            if (($deleted['deleted'] ?? null) !== true || ($deleted['id_group'] ?? null) !== $idNewGroup
                || ($deleted['group']['id_group'] ?? null) !== $idNewGroup
                || strpos((string) ($gone['error'] ?? ''), 'no customer group of this shop has the identifier ' . $idNewGroup) === false) {
                $failures[] = 'somcp_delete_customer_group (the group just created, then read unknown): ' . json_encode([$deleted, $gone]);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_customer_group (the group just created, then read unknown)');
                $idNewGroup = 0;
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_customer_group: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever failed above, the groups made here do not stay.
        foreach ([$idNewGroup, $idListsGroup] as $idMade) {
            if ($idMade > 3) {
                $left = new Group($idMade);
                if (Validate::isLoadedObject($left)) {
                    $left->delete();
                }
                Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'group_reduction` WHERE `id_group` = ' . (int) $idMade);
                Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'product_group_reduction_cache` WHERE `id_group` = ' . (int) $idMade);
            }
        }
    }
}

// The place of a feature value (#78): PrestaShop 9 orders the values of a
// feature, as the Rearrange button of their list does. A value created under
// Composition (1) with somcp_create_feature_value is moved to position 0, read
// back there with Polyester (1) at 1; the same call again changes nothing and
// a place beyond the list is refused. PrestaShop 8 has no such order, and the
// field is refused there. The value goes in a finally, so the demo data is as
// it was.
$createFeatureValue = $registry->get('somcp_create_feature_value');
$updateFeatureValue = $registry->get('somcp_update_feature_value');
$getFeatureValue = $registry->get('somcp_get_feature_value');
if ($createFeatureValue !== null && $updateFeatureValue !== null && $getFeatureValue !== null) {
    $featureValueCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $idMovedValue = 0;
    try {
        ++$calls;
        $created = $featureValueCall($createFeatureValue, ['id_feature' => 1, 'languages' => ['en'], 'value' => ['en' => 'Somcp rearranged']]);
        $idMovedValue = (int) ($created['id_feature_value'] ?? 0);
        if ($idMovedValue <= 0) {
            $failures[] = 'somcp_update_feature_value (position): the value could not be created - ' . json_encode($created);
        } elseif (SomcpCatalog::featureValuesHavePosition()) {
            $calls += 5;
            $moved = $featureValueCall($updateFeatureValue, ['id_feature_value' => $idMovedValue, 'position' => 0]);
            $read = $featureValueCall($getFeatureValue, ['id_feature_value' => $idMovedValue]);
            $first = $featureValueCall($getFeatureValue, ['id_feature_value' => 1]);
            $again = $featureValueCall($updateFeatureValue, ['id_feature_value' => $idMovedValue, 'position' => 0]);
            $beyond = $featureValueCall($updateFeatureValue, ['id_feature_value' => $idMovedValue, 'position' => 99]);
            $moves = array_values(array_filter(
                is_array($moved['changes'] ?? null) ? $moved['changes'] : [],
                static function ($change): bool {
                    return is_array($change) && ($change['field'] ?? null) === 'position';
                }
            ));
            if (($moved['changed'] ?? null) !== true || count($moves) !== 1 || ($moves[0]['new'] ?? null) !== 0
                || ($read['position'] ?? null) !== 0 || ($first['position'] ?? null) !== 1
                || ($again['changed'] ?? null) !== false
                || strpos((string) ($beyond['error'] ?? ''), 'position: a whole number from 0 to') === false) {
                $failures[] = 'somcp_update_feature_value (position): ' . json_encode([$moved, $read, $first, $again, $beyond]);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_feature_value (position 0, read back, the same again, 99 refused)');
            }
        } else {
            ++$calls;
            $refused = $featureValueCall($updateFeatureValue, ['id_feature_value' => $idMovedValue, 'position' => 0]);
            if (strpos((string) ($refused['error'] ?? ''), SomcpTool::notOnThisVersion('position', 'position for feature values')) === false) {
                $failures[] = 'somcp_update_feature_value (position on PrestaShop 8): expected it refused - ' . json_encode($refused);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_feature_value (position refused on PrestaShop 8)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_feature_value (position): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idMovedValue > 0) {
            $left = new FeatureValue($idMovedValue);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A brand deleted (#619): made here with Manufacturer::add(), given one
// product and one address, then deleted with somcp_delete_manufacturer. The
// product and the address are left by the core as the back office leaves
// them, so the warning must name both; a second call is refused as unknown.
// The product gets its brand back and the address goes in a finally, so the
// demo data is as it was.
$deleteBrand = $registry->get('somcp_delete_manufacturer');
if ($deleteBrand !== null) {
    $calls += 2;
    $brandCall = static function (array $arguments) use ($deleteBrand, $context, $employee): array {
        $result = SomcpToolRegistry::run($deleteBrand, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $deleteBrand->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $idBrand = 0;
    $idBrandAddress = 0;
    // A product of the shop, whatever brand the demo data gives it.
    $idBrandProduct = (int) Db::getInstance()->getValue('SELECT MIN(`id_product`) FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_shop` = ' . (int) $context->shop->id);
    $productBrand = (int) Db::getInstance()->getValue('SELECT `id_manufacturer` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . $idBrandProduct);
    try {
        $brand = new Manufacturer();
        $brand->name = 'Somcp deleted brand';
        $brand->active = true;
        $brand->add();
        $idBrand = (int) $brand->id;
        Db::getInstance()->update('product', ['id_manufacturer' => $idBrand], '`id_product` = ' . $idBrandProduct);
        $brandAddress = new Address();
        $brandAddress->id_manufacturer = $idBrand;
        $brandAddress->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        $brandAddress->alias = 'manufacturer';
        $brandAddress->lastname = 'Somcp';
        $brandAddress->firstname = 'Brand';
        $brandAddress->address1 = '1 Somcp street';
        $brandAddress->postcode = '75001';
        $brandAddress->city = 'Paris';
        $brandAddress->add();
        $idBrandAddress = (int) $brandAddress->id;

        $deleted = $brandCall(['id_manufacturer' => $idBrand]);
        $again = $brandCall(['id_manufacturer' => $idBrand]);
        $warning = (string) ($deleted['warning'] ?? '');
        if (($deleted['deleted'] ?? null) !== true || ($deleted['id_manufacturer'] ?? null) !== $idBrand
            || ($deleted['manufacturer']['name'] ?? null) !== 'Somcp deleted brand'
            || ($deleted['addresses_kept'] ?? null) !== [$idBrandAddress]
            || strpos($warning, 'Its 1 products have no brand any more on their page') === false
            || strpos($warning, 'Its 1 addresses are kept') === false
            || strpos((string) ($again['error'] ?? ''), 'no brand of this shop has the identifier ' . $idBrand) === false) {
            $failures[] = 'somcp_delete_manufacturer (a brand with one product and one address, then refused): ' . json_encode([$deleted, $again]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_manufacturer (a brand with one product and one address, then refused)');
            $idBrand = 0;
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_manufacturer: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever failed above, the product gets its brand back and what was
        // made here does not stay.
        if ($idBrandProduct > 0) {
            Db::getInstance()->update('product', ['id_manufacturer' => $productBrand], '`id_product` = ' . $idBrandProduct);
        }
        if ($idBrandAddress > 0) {
            Db::getInstance()->delete('address', '`id_address` = ' . $idBrandAddress);
        }
        if ($idBrand > 0) {
            $left = new Manufacturer($idBrand);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A supplier deleted (#620): created with somcp_create_supplier, given to two
// products made here - the only and default supplier of the first, the
// default beside demo supplier 1 for the second - then deleted with
// somcp_delete_supplier. The first must be left with no supplier, the second
// must take supplier 1 as default with its reference, and a second call is
// refused as unknown. A third product, with two combinations, has it as
// default beside supplier 1 too (#627): it must take the reference of its
// default combination at supplier 1, and each combination its own. The
// products go in a finally, so the demo data is as it was.
$createSupplier = $registry->get('somcp_create_supplier');
$deleteSupplier = $registry->get('somcp_delete_supplier');
if ($createSupplier !== null && $deleteSupplier !== null) {
    $calls += 3;
    $supplierCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $idDeletedSupplier = 0;
    $madeProducts = [];
    try {
        $created = $supplierCall($createSupplier, ['languages' => ['en'], 'name' => 'Somcp deleted supplier', 'address1' => '12 rue des Lilas', 'city' => 'Paris', 'country' => 'FR']);
        $idDeletedSupplier = (int) ($created['id_supplier'] ?? 0);
        if ($idDeletedSupplier <= 1) {
            throw new RuntimeException('the supplier was not created: ' . json_encode($created));
        }
        $madeCombinations = [];
        foreach (['only' => [$idDeletedSupplier], 'beside' => [$idDeletedSupplier, 1], 'combinations' => [$idDeletedSupplier, 1]] as $case => $suppliers) {
            $product = new Product();
            foreach (Language::getLanguages(false) as $language) {
                $product->name[(int) $language['id_lang']] = 'Somcp supplier ' . $case;
                $product->link_rewrite[(int) $language['id_lang']] = 'somcp-supplier-' . $case;
            }
            $product->id_supplier = $idDeletedSupplier;
            $product->supplier_reference = 'SOMCP-' . $case . '-' . $idDeletedSupplier;
            $product->add();
            $madeProducts[$case] = (int) $product->id;
            // The second combination is the default, so the reference taken
            // cannot be the first row by chance.
            $variants = [0];
            if ($case === 'combinations') {
                foreach ([false, true] as $isDefault) {
                    $combination = new Combination();
                    $combination->id_product = (int) $product->id;
                    $combination->default_on = $isDefault;
                    $combination->supplier_reference = 'SOMCP-old';
                    $combination->add();
                    $madeCombinations[] = (int) $combination->id;
                    $variants[] = (int) $combination->id;
                }
            }
            foreach ($suppliers as $idGiven) {
                foreach ($variants as $idVariant) {
                    $row = new ProductSupplier();
                    $row->id_product = (int) $product->id;
                    $row->id_product_attribute = $idVariant;
                    $row->id_supplier = $idGiven;
                    $row->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
                    $row->product_supplier_reference = 'SOMCP-' . $case . '-' . $idGiven . ($idVariant > 0 ? '-' . $idVariant : '');
                    $row->add();
                }
            }
        }

        $deleted = $supplierCall($deleteSupplier, ['id_supplier' => $idDeletedSupplier]);
        $again = $supplierCall($deleteSupplier, ['id_supplier' => $idDeletedSupplier]);
        $only = Db::getInstance()->getRow('SELECT `id_supplier`, `supplier_reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $madeProducts['only']);
        $beside = Db::getInstance()->getRow('SELECT `id_supplier`, `supplier_reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $madeProducts['beside']);
        $withCombinations = Db::getInstance()->getRow('SELECT `id_supplier`, `supplier_reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $madeProducts['combinations']);
        $combinationReferences = [];
        foreach ($madeCombinations as $idCombination) {
            $combinationReferences[$idCombination] = (string) Db::getInstance()->getValue('SELECT `supplier_reference` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product_attribute` = ' . (int) $idCombination);
        }
        $combinationsMoved = count($madeCombinations) === 2;
        foreach ($madeCombinations as $idCombination) {
            $combinationsMoved = $combinationsMoved && $combinationReferences[$idCombination] === 'SOMCP-combinations-1-' . $idCombination;
        }
        $warning = (string) ($deleted['warning'] ?? '');
        if (($deleted['deleted'] ?? null) !== true || ($deleted['id_supplier'] ?? null) !== $idDeletedSupplier
            || ($deleted['supplier']['name'] ?? null) !== 'Somcp deleted supplier'
            || (int) ($only['id_supplier'] ?? -1) !== 0 || (string) ($only['supplier_reference'] ?? 'x') !== ''
            || (int) ($beside['id_supplier'] ?? -1) !== 1 || (string) ($beside['supplier_reference'] ?? '') !== 'SOMCP-beside-1'
            || (int) ($withCombinations['id_supplier'] ?? -1) !== 1
            || (string) ($withCombinations['supplier_reference'] ?? '') !== 'SOMCP-combinations-1-' . (int) end($madeCombinations)
            || !$combinationsMoved
            || strpos($warning, 'It was removed from the suppliers of 3 products') === false
            || strpos($warning, '2 products had it as default supplier') === false
            || strpos($warning, '1 products have no supplier any more') === false
            || strpos((string) ($again['error'] ?? ''), 'no supplier of this shop has the identifier ' . $idDeletedSupplier) === false) {
            $failures[] = 'somcp_delete_supplier (the only supplier of one product, the default beside another of a second): ' . json_encode([$deleted, $again, $only, $beside, $withCombinations, $combinationReferences]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_supplier (the only supplier of one product, the default beside another of a second)');
            $idDeletedSupplier = 0;
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_supplier: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever failed above, what was made here does not stay.
        foreach ($madeProducts as $idMade) {
            Db::getInstance()->delete('product_supplier', '`id_product` = ' . (int) $idMade);
            $left = new Product((int) $idMade);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
        if ($idDeletedSupplier > 0) {
            $left = new Supplier($idDeletedSupplier);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A customer deleted (#621), by each method of the dialog: two customers
// created with somcp_create_customer, each given an address, then one deleted
// with allow_registration_after (the customer and his address gone, since he
// has no order) and the other with deny_registration_after (the row kept with
// deleted 1, unknown to somcp_get_customer). A second call is refused as
// unknown for each. What is left goes in a finally, so the demo data is as it
// was.
$createCustomer = $registry->get('somcp_create_customer');
$deleteCustomer = $registry->get('somcp_delete_customer');
$getCustomer = $registry->get('somcp_get_customer');
if ($createCustomer !== null && $deleteCustomer !== null && $getCustomer !== null) {
    $calls += 5;
    $customerCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $madeCustomers = [];
    $madeAddresses = [];
    try {
        foreach (['allow_registration_after', 'deny_registration_after'] as $method) {
            $created = $customerCall($createCustomer, ['firstname' => 'Somcp', 'lastname' => 'Deleted', 'email' => 'somcp-deleted-' . substr($method, 0, 4) . '@example.com']);
            $idMade = (int) ($created['id_customer'] ?? 0);
            if ($idMade <= 0) {
                throw new RuntimeException('the customer was not created: ' . json_encode($created));
            }
            $madeCustomers[$method] = $idMade;
            $address = new Address();
            $address->id_customer = $idMade;
            $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
            $address->alias = 'Somcp';
            $address->lastname = 'Deleted';
            $address->firstname = 'Somcp';
            $address->address1 = '1 Somcp street';
            $address->postcode = '75001';
            $address->city = 'Paris';
            $address->add();
            $madeAddresses[$method] = (int) $address->id;
        }

        $allow = $customerCall($deleteCustomer, ['id_customer' => $madeCustomers['allow_registration_after'], 'delete_method' => 'allow_registration_after']);
        $allowAgain = $customerCall($deleteCustomer, ['id_customer' => $madeCustomers['allow_registration_after'], 'delete_method' => 'allow_registration_after']);
        $deny = $customerCall($deleteCustomer, ['id_customer' => $madeCustomers['deny_registration_after'], 'delete_method' => 'deny_registration_after']);
        $denyAgain = $customerCall($deleteCustomer, ['id_customer' => $madeCustomers['deny_registration_after'], 'delete_method' => 'deny_registration_after']);
        $denyRead = $customerCall($getCustomer, ['id_customer' => $madeCustomers['deny_registration_after']]);
        $db = Db::getInstance();
        $allowRow = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int) $madeCustomers['allow_registration_after']);
        $allowAddress = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'address` WHERE `id_address` = ' . (int) $madeAddresses['allow_registration_after'] . ' AND `deleted` = 0');
        $denyFlag = $db->getValue('SELECT `deleted` FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int) $madeCustomers['deny_registration_after']);
        $unknown = static function (array $answer, int $id): bool {
            return strpos((string) ($answer['error'] ?? ''), 'no customer of this shop has the identifier ' . $id) !== false;
        };
        if (($allow['deleted'] ?? null) !== true || ($allow['delete_method'] ?? null) !== 'allow_registration_after'
            || ($allow['customer']['email'] ?? null) !== 'somcp-deleted-allo@example.com'
            || strpos((string) ($allow['warning'] ?? ''), 'His addresses, carts, messages and vouchers are deleted.') === false
            || $allowRow !== 0 || $allowAddress !== 0
            || !$unknown($allowAgain, $madeCustomers['allow_registration_after'])
            || ($deny['deleted'] ?? null) !== true || ($deny['delete_method'] ?? null) !== 'deny_registration_after'
            || strpos((string) ($deny['warning'] ?? ''), 'cannot register again with somcp-deleted-deny@example.com') === false
            || (int) $denyFlag !== 1
            || !$unknown($denyAgain, $madeCustomers['deny_registration_after'])
            || !$unknown($denyRead, $madeCustomers['deny_registration_after'])) {
            $failures[] = 'somcp_delete_customer (one customer by each method, then refused): ' . json_encode([$allow, $allowAgain, $deny, $denyAgain, $denyRead, $allowRow, $allowAddress, $denyFlag]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_customer (one customer by each method, then refused)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_customer: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever failed above, what was made here does not stay: the
        // customer kept with deleted 1 too.
        foreach ($madeAddresses as $idMade) {
            Db::getInstance()->delete('address', '`id_address` = ' . (int) $idMade);
        }
        foreach ($madeCustomers as $idMade) {
            $left = new Customer((int) $idMade);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A customer address created (#623): one for demo customer 2 in US with state
// FL, read back by somcp_get_customer with the same keys, then deleted with
// Address::delete() in a finally, so the demo data is as it was.
$createCustomerAddress = $registry->get('somcp_create_customer_address');
if ($createCustomerAddress !== null && $getCustomer !== null) {
    $calls += 2;
    $addressCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $idMadeAddress = 0;
    try {
        $made = $addressCall($createCustomerAddress, ['id_customer' => 2, 'alias' => 'Somcp test', 'firstname' => 'John', 'lastname' => 'Doe', 'company' => 'Somcp', 'address1' => '1 Ocean Drive', 'postcode' => '33101', 'city' => 'Miami', 'country' => 'US', 'state' => 'FL', 'phone' => '+1 305 555 0100']);
        $idMadeAddress = (int) ($made['address']['id_address'] ?? 0);
        $read = $addressCall($getCustomer, ['id_customer' => 2]);
        $readBack = null;
        foreach ($read['addresses'] ?? [] as $row) {
            if ((int) ($row['id_address'] ?? 0) === $idMadeAddress) {
                $readBack = $row;
            }
        }
        // The identifier of the address right after created (#670).
        if (($made['created'] ?? null) !== true || array_slice(array_keys($made), 0, 2) !== ['created', 'id_address']
            || ($made['id_address'] ?? null) !== $idMadeAddress
            || ($made['id_customer'] ?? null) !== 2 || $idMadeAddress <= 0
            || ($made['address']['country'] ?? null) !== 'US' || ($made['address']['state'] ?? null) !== 'FL'
            || ($made['address']['alias'] ?? null) !== 'Somcp test' || ($made['address']['company'] ?? null) !== 'Somcp'
            || $readBack !== $made['address']) {
            $failures[] = 'somcp_create_customer_address (an address of customer 2 in US, FL, read back by somcp_get_customer): ' . json_encode([$made, $readBack]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_customer_address (an address of customer 2 in US, FL, read back by somcp_get_customer)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_customer_address: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idMadeAddress > 0) {
            $left = new Address($idMadeAddress);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A customer address changed (#624): an address created for demo customer 2
// is changed in place (the same id_address, the new city); then demo address
// 5, used by the demo orders, given a new "other" is replaced: a new address,
// address 5 soft-deleted and the orders still on it. Both are put back in a
// finally: the new addresses deleted, address 5 live again.
$updateCustomerAddress = $registry->get('somcp_update_customer_address');
if ($updateCustomerAddress !== null && $createCustomerAddress !== null && $getCustomer !== null) {
    $calls += 2;
    $idMadeAddress = 0;
    $idReplacement = 0;
    $ordersBefore = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_address_delivery` = 5', false);
    try {
        $made = $addressCall($createCustomerAddress, ['id_customer' => 2, 'alias' => 'Somcp change', 'firstname' => 'John', 'lastname' => 'Doe', 'address1' => '1 rue de la Paix', 'postcode' => '75002', 'city' => 'Paris', 'country' => 'FR']);
        $idMadeAddress = (int) ($made['address']['id_address'] ?? 0);
        $changed = $addressCall($updateCustomerAddress, ['id_address' => $idMadeAddress, 'city' => 'Lyon', 'postcode' => '69001']);
        if ($idMadeAddress <= 0 || ($changed['changed'] ?? null) !== true || ($changed['id_address'] ?? null) !== $idMadeAddress
            || isset($changed['replaced']) || ($changed['address']['city'] ?? null) !== 'Lyon' || ($changed['address']['postcode'] ?? null) !== '69001') {
            $failures[] = 'somcp_update_customer_address (an address used by no order, changed in place): ' . json_encode([$made, $changed]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_address (an address used by no order, changed in place)');
        }

        $replaced = $addressCall($updateCustomerAddress, ['id_address' => 5, 'other' => 'Somcp replaced']);
        $idReplacement = (int) ($replaced['id_address'] ?? 0);
        $old = new Address(5);
        $ordersAfter = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_address_delivery` = 5', false);
        if (($replaced['changed'] ?? null) !== true || ($replaced['replaced'] ?? null) !== true || ($replaced['previous_id_address'] ?? null) !== 5
            || $idReplacement <= 5 || ($replaced['address']['other'] ?? null) !== 'Somcp replaced' || ($replaced['address']['state'] ?? null) !== 'FL'
            || (int) $old->deleted !== 1 || $ordersBefore === 0 || $ordersAfter !== $ordersBefore) {
            $failures[] = 'somcp_update_customer_address (address 5, used by the demo orders, replaced): ' . json_encode([$replaced, (int) $old->deleted, $ordersBefore, $ordersAfter]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_address (address 5, used by the demo orders, replaced)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_customer_address: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ([$idMadeAddress, $idReplacement] as $idLeft) {
            if ($idLeft > 5) {
                $left = new Address($idLeft);
                if (Validate::isLoadedObject($left)) {
                    $left->delete();
                }
            }
        }
        $five = new Address(5);
        if (Validate::isLoadedObject($five) && (int) $five->deleted === 1) {
            $five->deleted = false;
            $five->update();
        }
    }
}

// A customer address deleted (#625): an address created for demo customer 2,
// with an open cart pointing to it, is deleted (the row gone, the cart left
// without an address, the warning naming it) and a second call is refused as
// unknown; then demo address 5, used by the demo orders, is deleted: kept as
// deleted for them, the warning naming the orders. What was made goes, and
// address 5 is live again, in a finally.
$deleteCustomerAddress = $registry->get('somcp_delete_customer_address');
if ($deleteCustomerAddress !== null && $createCustomerAddress !== null && $getCustomer !== null) {
    $calls += 3;
    $idMadeAddress = 0;
    $idOpenCart = 0;
    $ordersOnFive = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_address_delivery` = 5 OR `id_address_invoice` = 5', false);
    try {
        $made = $addressCall($createCustomerAddress, ['id_customer' => 2, 'alias' => 'Somcp delete', 'firstname' => 'John', 'lastname' => 'Doe', 'address1' => '1 rue de la Paix', 'postcode' => '75002', 'city' => 'Paris', 'country' => 'FR']);
        $idMadeAddress = (int) ($made['address']['id_address'] ?? 0);
        $cart = new Cart();
        $cart->id_customer = 2;
        $cart->id_address_delivery = $idMadeAddress;
        $cart->id_address_invoice = $idMadeAddress;
        $cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
        $cart->id_lang = (int) $context->language->id;
        $cart->id_shop = (int) $context->shop->id;
        $cart->id_shop_group = (int) $context->shop->id_shop_group;
        $idOpenCart = $idMadeAddress > 0 && $cart->add() ? (int) $cart->id : 0;

        $deleted = $addressCall($deleteCustomerAddress, ['id_address' => $idMadeAddress]);
        $row = Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'address` WHERE `id_address` = ' . $idMadeAddress, false);
        $cartAddress = (int) Db::getInstance()->getValue('SELECT `id_address_delivery` FROM `' . _DB_PREFIX_ . 'cart` WHERE `id_cart` = ' . $idOpenCart, false);
        $again = $addressCall($deleteCustomerAddress, ['id_address' => $idMadeAddress]);
        if ($idMadeAddress <= 0 || $idOpenCart <= 0 || ($deleted['deleted'] ?? null) !== true || ($deleted['id_address'] ?? null) !== $idMadeAddress
            || ($deleted['id_customer'] ?? null) !== 2 || ($deleted['address']['alias'] ?? null) !== 'Somcp delete'
            || strpos((string) ($deleted['warning'] ?? ''), '1 carts not yet ordered pointed to it') === false
            || strpos((string) ($deleted['warning'] ?? ''), 'orders use this address') !== false
            || (int) $row !== 0 || $cartAddress !== 0
            || strpos((string) ($again['error'] ?? ''), 'no customer address of this shop has the identifier ' . $idMadeAddress) === false) {
            $failures[] = 'somcp_delete_customer_address (an address used by no order removed, its open cart emptied, a second call refused): ' . json_encode([$made, $deleted, $row, $cartAddress, $again]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_customer_address (an address used by no order removed, its open cart emptied, a second call refused)');
        }

        $kept = $addressCall($deleteCustomerAddress, ['id_address' => 5]);
        $five = new Address(5);
        $ordersAfter = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_address_delivery` = 5 OR `id_address_invoice` = 5', false);
        if ($ordersOnFive === 0 || ($kept['deleted'] ?? null) !== true || ($kept['id_address'] ?? null) !== 5
            || strpos((string) ($kept['warning'] ?? ''), $ordersOnFive . ' orders use this address: it is kept for them') === false
            || !Validate::isLoadedObject($five) || (int) $five->deleted !== 1 || $ordersAfter !== $ordersOnFive) {
            $failures[] = 'somcp_delete_customer_address (address 5, used by the demo orders, kept for them): ' . json_encode([$kept, (int) $five->deleted, $ordersOnFive, $ordersAfter]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_customer_address (address 5, used by the demo orders, kept for them)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_customer_address: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idOpenCart > 0) {
            $left = new Cart($idOpenCart);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
        if ($idMadeAddress > 5) {
            $left = new Address($idMadeAddress);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
        $five = new Address(5);
        if (Validate::isLoadedObject($five) && (int) $five->deleted === 1) {
            $five->deleted = false;
            $five->update();
        }
    }
}

// A guest transformed into a customer account (#622): a guest created with
// somcp_create_customer is transformed (no longer a guest, the default group
// of PS_CUSTOMER_GROUP) and a second call is refused as already registered;
// a second guest given the e-mail of a registered test customer is refused
// with that account named. The e-mail itself is not checked: there is no
// mailbox. What was made goes in a finally, so the demo data is as it was.
$transformGuest = $registry->get('somcp_transform_guest_to_customer');
if ($createCustomer !== null && $transformGuest !== null) {
    $calls += 3;
    $guestCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $madeGuests = [];
    try {
        foreach ([
            'guest' => ['email' => 'somcp-guest@example.com', 'is_guest' => true],
            'registered' => ['email' => 'somcp-guest-taken@example.com', 'is_guest' => false],
            'twin' => ['email' => 'somcp-guest-taken@example.com', 'is_guest' => true],
        ] as $key => $made) {
            $created = $guestCall($createCustomer, ['firstname' => 'Somcp', 'lastname' => 'Guest'] + $made);
            $idMade = (int) ($created['id_customer'] ?? 0);
            if ($idMade <= 0) {
                throw new RuntimeException('the customer was not created: ' . json_encode($created));
            }
            $madeGuests[$key] = $idMade;
        }

        $transformed = $guestCall($transformGuest, ['id_customer' => $madeGuests['guest']]);
        $again = $guestCall($transformGuest, ['id_customer' => $madeGuests['guest']]);
        $twin = $guestCall($transformGuest, ['id_customer' => $madeGuests['twin']]);
        $stored = new Customer($madeGuests['guest']);
        $twinStored = new Customer($madeGuests['twin']);
        $customerGroup = (int) Configuration::get('PS_CUSTOMER_GROUP');
        if (($transformed['changed'] ?? null) !== true || ($transformed['customer']['is_guest'] ?? null) !== false
            || (int) ($transformed['customer']['id_default_group'] ?? 0) !== $customerGroup
            || ($transformed['template'] ?? null) !== 'guest_to_customer'
            || !is_string($transformed['email_language'] ?? null) || array_key_exists('email', $transformed)
            || (bool) $stored->is_guest || (int) $stored->id_default_group !== $customerGroup
            || strpos((string) ($again['error'] ?? ''), 'id_customer: this customer already has an account - nothing to transform') === false
            || strpos((string) ($twin['error'] ?? ''), 'a customer account already exists with this e-mail address (id_customer ' . $madeGuests['registered'] . ')') === false
            || !(bool) $twinStored->is_guest) {
            $failures[] = 'somcp_transform_guest_to_customer (a guest transformed, then refused; a taken e-mail refused): ' . json_encode([$transformed, $again, $twin]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_transform_guest_to_customer (a guest transformed, then refused; a taken e-mail refused)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_transform_guest_to_customer: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($madeGuests as $idMade) {
            $left = new Customer((int) $idMade);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A translation pack exported (#452): the reference answered must lead to a
// zip whose files are the XLF of the locale, read the way somcp_download_file
// reads it; on a shop with Hummingbird, its theme wordings export too.
$exportTranslations = $registry->get('somcp_export_translations');
if ($exportTranslations !== null) {
    $calls += 2;
    $exportCall = static function (array $arguments) use ($exportTranslations, $context, $employee): array {
        $result = SomcpToolRegistry::run($exportTranslations, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $exportTranslations->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    try {
        $pack = $exportCall(['language' => 'en', 'core' => ['email']]);
        $query = SomcpDownload::query((string) ($pack['file'][SomcpDownload::ARG_REF] ?? ''));
        $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
            ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
            : 'refused';
        // A zip keeps the names of its files uncompressed, so the locale of
        // the XLF files is read without unpacking it.
        if (!is_array($file) || strncmp($file['bytes'], 'PK', 2) !== 0 || strpos($file['bytes'], '.en-US.xlf') === false) {
            $failures[] = 'somcp_export_translations (the e-mails of en, downloaded): expected a zip of en-US XLF files - '
                . json_encode(is_array($file) ? ['name' => $file['name'], 'bytes' => strlen($file['bytes'])] : [$file, $pack]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_export_translations (the e-mails of en, downloaded)');
        }

        // The versions that list their core themes leave hummingbird out of
        // Export a language, as the tool does; the others export it.
        $coreThemes = PrestaShop\PrestaShop\Core\Addon\Theme\Theme::class . '::CORE_THEMES';
        $hummingbirdIsCore = defined($coreThemes) && in_array('hummingbird', (array) constant($coreThemes), true);
        if (in_array('hummingbird', SomcpToolExportTranslations::installedThemes(), true) && $hummingbirdIsCore) {
            $themePack = $exportCall(['language' => 'en', 'theme' => 'hummingbird']);
            if (($themePack['exported'] ?? null) === true
                || strpos(json_encode($themePack), 'the wordings of hummingbird are the core') === false) {
                $failures[] = 'somcp_export_translations (the core theme hummingbird): expected refused - ' . json_encode($themePack);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_export_translations (the core theme hummingbird, refused as the screen leaves it out)');
            }
        } elseif (in_array('hummingbird', SomcpToolExportTranslations::installedThemes(), true)) {
            $themePack = $exportCall(['language' => 'en', 'theme' => 'hummingbird']);
            if (($themePack['exported'] ?? null) !== true || ($themePack['parts'] ?? []) !== ['theme hummingbird']) {
                $failures[] = 'somcp_export_translations (the theme hummingbird): expected exported - ' . json_encode($themePack);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_export_translations (the theme hummingbird)');
            }
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_export_translations (no hummingbird theme on this version, not called)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_export_translations: ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// A page of SEO & URLs read and given back whole changes nothing (#505), in
// the language it was read in, on a shop with one language as with several;
// then its Page title is changed and put back, and a changed page name is
// refused as read only. The contact page, id_meta 3, on every demo shop.
$listMetaPages = $registry->get('somcp_list_meta_pages');
$updateMetaPage = $registry->get('somcp_update_meta_page');
if ($listMetaPages !== null && $updateMetaPage !== null) {
    $calls += 5;
    $metaCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text, 'isError' => !empty($result['isError'])];
    };
    $metaItem = null;
    $restore = null;
    try {
        $listed = $metaCall($listMetaPages, []);
        foreach ($listed['pages'] ?? [] as $item) {
            if ((int) ($item['id_meta'] ?? 0) === 3) {
                $metaItem = $item;
            }
        }
        if ($metaItem === null) {
            $failures[] = 'somcp_list_meta_pages (the contact page, id_meta 3): not listed - ' . json_encode($listed);
        } else {
            $iso = (string) $metaItem['language'];
            $same = $metaCall($updateMetaPage, $metaItem);
            if (($same['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_meta_page (an item of the list given back whole): expected no change - ' . json_encode($same);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_meta_page (an item of the list given back whole, no change)');
            }
            $retitled = $metaItem;
            $retitled['meta_title'] = 'Shop test contact';
            $changed = $metaCall($updateMetaPage, $retitled);
            if (!empty($changed['changed'])) {
                $restore = $metaItem;
            }
            // The field and its language travel apart, as in every update tool (#656).
            $fields = array_map(static function ($change): array {
                return [$change['field'] ?? null, $change['language'] ?? null];
            }, $changed['changes'] ?? []);
            if (empty($changed['changed']) || $fields !== [['meta_title', $iso]]) {
                $failures[] = 'somcp_update_meta_page (the item with a new Page title): expected one change meta_title (' . $iso . ') - ' . json_encode($changed);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_meta_page (the item with a new Page title, one change)');
            }
            $back = $metaCall($updateMetaPage, $metaItem);
            if (empty($back['changed'])) {
                $failures[] = 'somcp_update_meta_page (the item given back to put its title back): expected a change - ' . json_encode($back);
            } else {
                $restore = null;
                printf("  %-6s %s\n", 'ok', 'somcp_update_meta_page (the Page title put back)');
            }
            $moved = $metaItem;
            $moved['page'] = 'index';
            $refused = $metaCall($updateMetaPage, $moved);
            if (empty($refused['isError']) || strpos((string) ($refused['error'] ?? ''), 'page: read only') === false) {
                $failures[] = 'somcp_update_meta_page (the item with another page name): expected page: read only - ' . json_encode($refused);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_meta_page (another page name refused as read only)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_meta_page (the item of the list given back): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($restore !== null) {
            $metaCall($updateMetaPage, $restore);
        }
    }
}

// A wording read with somcp_list_translations and given back whole changes
// nothing (#458): file_translation is what the XLF files of the shop hold,
// which a JSON scenario cannot know, so it is read first, then given back.
// The reset runs whatever failed, so the shop keeps no translation of its own.
$updateTranslation = $registry->get('somcp_update_translation');
$listTranslations = $registry->get('somcp_list_translations');
if ($updateTranslation !== null && $listTranslations !== null) {
    $translationCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $wording = ['language' => 'en', 'type' => 'back_office', 'domain' => 'AdminActions'];
    try {
        $calls += 3;
        $saved = $translationCall($updateTranslation, $wording + ['source' => 'Save', 'translation' => 'Save now']);
        if (($saved['changed'] ?? null) !== true) {
            $failures[] = 'somcp_update_translation (the wording given back whole): the save answered ' . json_encode($saved);
        } else {
            $read = $translationCall($listTranslations, $wording + ['search' => 'Save', 'limit' => 100]);
            $rows = array_values(array_filter(
                is_array($read['translations'] ?? null) ? $read['translations'] : [],
                static function ($row): bool {
                    return is_array($row) && ($row['source'] ?? null) === 'Save';
                }
            ));
            if (count($rows) !== 1 || ($rows[0]['shop_translation'] ?? null) !== 'Save now') {
                $failures[] = 'somcp_update_translation (the wording given back whole): expected one row Save with Save now - '
                    . json_encode($read);
            } else {
                $row = $rows[0];
                $again = $translationCall($updateTranslation, $wording + [
                    'source' => $row['source'],
                    'file_translation' => $row['file_translation'],
                    'shop_translation' => $row['shop_translation'],
                    'shown' => $row['shown'],
                    'translation' => $row['shop_translation'],
                ]);
                if (($again['changed'] ?? null) !== false || array_key_exists('changes', $again)) {
                    $failures[] = 'somcp_update_translation (the wording given back whole): expected changed false and no changes - '
                        . json_encode($again);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_translation (the wording given back whole)');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_translation (the wording given back whole): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        ++$calls;
        try {
            $translationCall($updateTranslation, $wording + ['source' => 'Save', 'reset' => true]);
        } catch (Throwable $e) {
            $failures[] = 'somcp_update_translation (the reset after the wording given back whole): ' . get_class($e) . ' - ' . $e->getMessage();
        }
    }
}

// The demo stores read (#455): store 1 is Dade County with its Monday hours
// as the shop keeps them, a list rather than the joined text of the form; its
// picture, when the shop has the file, leads to the JPEG through the reference.
$listStores = $registry->get('somcp_list_stores');
if ($listStores !== null) {
    ++$calls;
    try {
        $result = SomcpToolRegistry::run($listStores, [], [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $listStores->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $stores = json_decode(trim($text), true);
        $first = is_array($stores) ? ($stores['stores'][0] ?? []) : [];
        if (($first['id_store'] ?? null) !== 1 || ($first['name'] ?? null) !== 'Dade County'
            || ($first['hours']['monday'] ?? null) !== ['09:00AM - 07:00PM']) {
            $failures[] = 'somcp_list_stores (store 1 and its Monday hours): expected Dade County, ["09:00AM - 07:00PM"] - ' . $text;
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_stores (store 1 and its Monday hours)');
        }

        $picture = is_array($first['image'] ?? null) ? (string) ($first['image'][SomcpDownload::ARG_REF] ?? '') : '';
        if ($picture !== '') {
            $query = SomcpDownload::query($picture);
            $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                : 'refused';
            if (!is_array($file) || strncmp($file['bytes'], "\xFF\xD8", 2) !== 0) {
                $failures[] = 'somcp_list_stores (the picture of store 1, downloaded): expected a JPEG - '
                    . json_encode(is_array($file) ? ['name' => $file['name'], 'bytes' => strlen($file['bytes'])] : $file);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_list_stores (the picture of store 1, downloaded)');
            }
        } elseif (is_file(_PS_STORE_IMG_DIR_ . '1.jpg')) {
            $failures[] = 'somcp_list_stores (the picture of store 1): the shop has img/st/1.jpg, the answer no image';
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_stores (no picture for store 1 on this shop, not downloaded)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_list_stores: ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// The contact details read and given back whole change nothing (#457), then a
// city, a country and its state are saved and read again. The demo shops keep
// no country nor state, and the tool cannot empty them as the screen cannot,
// so the finally puts the city back and deletes those four keys.
$updateContactDetails = $registry->get('somcp_update_contact_details');
$getContactDetails = $registry->get('somcp_get_contact_details');
if ($updateContactDetails !== null && $getContactDetails !== null) {
    $contactCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $city = null;
    try {
        $calls += 4;
        $read = $contactCall($getContactDetails, []);
        $card = is_array($read['contact_details'] ?? null) ? $read['contact_details'] : null;
        if ($card === null) {
            $failures[] = 'somcp_update_contact_details (the read): ' . json_encode($read);
        } else {
            $city = (string) $card['city'];
            $again = $contactCall($updateContactDetails, $read);
            if (($again['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_contact_details (the read given back whole): expected changed false - ' . json_encode($again);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_contact_details (the read given back whole)');
            }
            // The country and the state by ISO code (#459), as every other
            // tool takes them: US is country 21 and FL state 12 of the demo.
            $saved = $contactCall($updateContactDetails, ['contact_details' => ['city' => 'Miami', 'country' => 'US', 'state' => 'FL']]);
            $fields = array_column(is_array($saved['changes'] ?? null) ? $saved['changes'] : [], 'field');
            $readAgain = $contactCall($getContactDetails, []);
            $after = $readAgain['contact_details'] ?? [];
            if (($saved['changed'] ?? null) !== true || $fields !== ['city', 'country', 'state']
                || ($after['city'] ?? null) !== 'Miami' || ($after['country'] ?? null) !== 'US' || ($after['state'] ?? null) !== 'FL'
                || ($after['id_country'] ?? null) !== 21 || ($after['id_state'] ?? null) !== 12
                || (int) Configuration::get('PS_SHOP_COUNTRY_ID') !== 21 || (string) Configuration::get('PS_SHOP_STATE') === '') {
                $failures[] = 'somcp_update_contact_details (a city, a country and its state): ' . json_encode($saved) . ' - read again ' . json_encode($after);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_contact_details (a city, a country and its state, read again)');
            }
            $calls += 1;
            $same = $contactCall($updateContactDetails, $readAgain);
            if (($same['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_contact_details (the saved country and state given back whole): expected changed false - ' . json_encode($same);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_contact_details (the saved country and state given back whole)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_contact_details: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        try {
            if ($city !== null) {
                $contactCall($updateContactDetails, ['contact_details' => ['city' => $city]]);
            }
            foreach (['PS_SHOP_COUNTRY_ID', 'PS_SHOP_COUNTRY', 'PS_SHOP_STATE_ID', 'PS_SHOP_STATE'] as $key) {
                Configuration::deleteByName($key);
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_update_contact_details (the reset): ' . get_class($e) . ' - ' . $e->getMessage();
        }
    }
}

// A store created (#461), then read in the list as the merchant sees it:
// the hours of each day, the country and state by ISO code, no picture.
// Stores 1 to 5 are the demo's and never touched; the store made here is
// deleted by somcp_delete_store, and the finally falls back to the object
// only when that tool failed.
$createStore = $registry->get('somcp_create_store');
$listStoresAgain = $registry->get('somcp_list_stores');
if ($createStore !== null && $listStoresAgain !== null) {
    $storeCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : ['error' => $text];
    };
    $idNewStore = 0;
    try {
        $calls += 2;
        $created = $storeCall($createStore, [
            'languages' => ['en'],
            'name' => ['en' => 'Somcp test store'],
            'address1' => ['en' => '1 Test Street'],
            'city' => 'Miami',
            'postcode' => '33135',
            'country' => 'US',
            'state' => 'FL',
            'latitude' => 25.765005,
            'longitude' => -80.243797,
            'hours' => ['monday' => ['09:00AM - 07:00PM']],
        ]);
        $idNewStore = (int) ($created['store']['id_store'] ?? 0);
        $listed = $storeCall($listStoresAgain, ['name' => 'Somcp test store']);
        $item = $listed['stores'][0] ?? [];
        // The identifier of the store right after created (#670).
        if (($created['created'] ?? null) !== true || array_slice(array_keys($created), 0, 2) !== ['created', 'id_store']
            || ($created['id_store'] ?? null) !== $idNewStore || $idNewStore <= 5
            || ($item['id_store'] ?? null) !== $idNewStore
            || ($item['hours']['monday'] ?? null) !== ['09:00AM - 07:00PM'] || ($item['hours']['tuesday'] ?? null) !== []
            || ($item['country'] ?? null) !== 'US' || ($item['state'] ?? null) !== 'FL'
            || ($item['latitude'] ?? null) !== 25.765005 || array_key_exists('image', $item) === false || $item['image'] !== null
            || ($item['active'] ?? null) !== true) {
            $failures[] = 'somcp_create_store (a store in Miami, read in the list): ' . json_encode($created) . ' - listed ' . json_encode($listed);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_store (a store in Miami, read in the list)');
        }

        // The update (#462): store 1 given back whole changes nothing; the
        // store made above gets a phone and Monday hours, then is switched
        // off and read back off. Stores 1 to 5 are never written.
        $updateStore = $registry->get('somcp_update_store');
        if ($updateStore !== null && $idNewStore > 5) {
            $calls += 5;
            $first = $storeCall($listStoresAgain, ['limit' => 1]);
            $again = $storeCall($updateStore, is_array($first['stores'][0] ?? null) ? $first['stores'][0] : ['id_store' => 1]);
            if (($again['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_store (store 1 given back whole): expected changed false - ' . json_encode($again);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_store (store 1 given back whole)');
            }
            $saved = $storeCall($updateStore, [
                'id_store' => $idNewStore,
                'phone' => '0102030405',
                'hours' => ['en' => ['monday' => ['10:00AM - 06:00PM']]],
                'languages' => ['en'],
            ]);
            $fields = array_column(is_array($saved['changes'] ?? null) ? $saved['changes'] : [], 'field');
            $hoursLanguage = array_column(is_array($saved['changes'] ?? null) ? $saved['changes'] : [], 'language', 'field')['hours'] ?? null;
            if (($saved['changed'] ?? null) !== true || $fields !== ['phone', 'hours'] || $hoursLanguage !== 'en'
                || ($saved['store']['phone'] ?? null) !== '0102030405') {
                $failures[] = 'somcp_update_store (a phone and the Monday hours): ' . json_encode($saved);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_store (a phone and the Monday hours)');
            }
            $off = $storeCall($updateStore, ['id_store' => $idNewStore, 'active' => false]);
            $listedOff = $storeCall($listStoresAgain, ['name' => 'Somcp test store', 'active' => false]);
            if (($off['changed'] ?? null) !== true || ($listedOff['stores'][0]['id_store'] ?? null) !== $idNewStore
                || ($listedOff['stores'][0]['active'] ?? null) !== false) {
                $failures[] = 'somcp_update_store (switched off, read back): ' . json_encode($off) . ' - listed ' . json_encode($listedOff);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_store (switched off, read back)');
            }
            $twice = $storeCall($updateStore, ['id_store' => $idNewStore, 'active' => false]);
            if (($twice['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_store (the same call twice): expected changed false - ' . json_encode($twice);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_store (the same call twice)');
            }

            // The picture (#463): a GIF deposited is stored with its
            // thumbnail, the item given back with its download_ref changes
            // nothing, and null is refused as the screen cannot remove one.
            $calls += 4;
            $reference = SomcpUpload::inviteFor((int) $employee->id, $updateStore, 'image');
            $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
            $entered = $invitation === null
                ? 'no deposit could be opened'
                : SomcpUpload::enter($invitation, 'data', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'store.gif');
            $pictured = $entered === '' ? $asMcp(static function () use ($storeCall, $updateStore, $idNewStore, $reference): array {
                return $storeCall($updateStore, ['id_store' => $idNewStore, 'image' => ['upload_ref' => $reference]]);
            }) : [];
            $fields = array_column(is_array($pictured['changes'] ?? null) ? $pictured['changes'] : [], 'field');
            if ($entered !== '' || ($pictured['changed'] ?? null) !== true || $fields !== ['image']
                || ($pictured['image']['stored'] ?? null) !== true || empty($pictured['store']['image'])
                || !is_file(_PS_STORE_IMG_DIR_ . $idNewStore . '.jpg')
                || !is_file(_PS_STORE_IMG_DIR_ . $idNewStore . '-stores_default.jpg')) {
                $failures[] = 'somcp_update_store (a GIF picture deposited): ' . $entered . ' ' . json_encode($pictured);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_store (a GIF picture deposited, with its thumbnail)');
                $back = $storeCall($updateStore, $pictured['store']);
                if (($back['changed'] ?? null) !== false) {
                    $failures[] = 'somcp_update_store (the item with its picture given back whole): expected changed false - ' . json_encode($back);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_store (the item with its picture given back whole)');
                }
                $removed = $storeCall($updateStore, ['id_store' => $idNewStore, 'image' => null]);
                if (strpos((string) ($removed['error'] ?? ''), "- image: the back office cannot remove a store's picture") === false) {
                    $failures[] = 'somcp_update_store (the picture set to null): expected the refusal - ' . json_encode($removed);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_store (the picture set to null, refused)');
                }
            }
        }

        // The deletion (#464): the store made above goes with its picture,
        // which the back office would leave on disk.
        $deleteStore = $registry->get('somcp_delete_store');
        if ($deleteStore !== null && $idNewStore > 5) {
            $calls += 3;
            $deleted = $storeCall($deleteStore, ['id_store' => $idNewStore]);
            $listedGone = $storeCall($listStoresAgain, ['name' => 'Somcp test store']);
            $files = glob(_PS_STORE_IMG_DIR_ . $idNewStore . '[.-]*') ?: [];
            if (($deleted['deleted'] ?? null) !== true || ($deleted['store']['id_store'] ?? null) !== $idNewStore
                || ($listedGone['total_count'] ?? null) !== 0 || $files !== []) {
                $failures[] = 'somcp_delete_store (the store made above, with its picture): ' . json_encode($deleted)
                    . ' - listed ' . json_encode($listedGone) . ' - files left ' . json_encode($files);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_store (the store made above, with its picture)');
            }
            $again = $storeCall($deleteStore, ['id_store' => $idNewStore]);
            if (strpos((string) ($again['error'] ?? ''), 'somcp_list_stores') === false) {
                $failures[] = 'somcp_delete_store (deleted twice): expected the store unknown - ' . json_encode($again);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_store (deleted twice, answered unknown)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_store: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        try {
            // Any store of this name, should the answer have lost its id.
            $leftovers = Db::getInstance()->executeS('SELECT DISTINCT `id_store` FROM `' . _DB_PREFIX_ . 'store_lang` WHERE `name` = \'Somcp test store\'') ?: [];
            foreach ($leftovers as $row) {
                if ((int) $row['id_store'] > 5) {
                    (new Store((int) $row['id_store']))->delete();
                    // Store::delete() leaves the picture and its thumbnails.
                    foreach (glob(_PS_STORE_IMG_DIR_ . (int) $row['id_store'] . '[.-]*') ?: [] as $file) {
                        @unlink($file);
                    }
                }
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_create_store (the clean up): ' . get_class($e) . ' - ' . $e->getMessage();
        }
    }
}

// A line sent to PrestaShop's logs names what it is about (#450, #451): with
// Also write in PrestaShop's logs on, the note of order 1, then the private
// note of customer 1, changed and put back each leave a line whose Object
// type and Object ID columns are that class and 1, so the merchant finds the
// lines of one order or one customer on the Logs page. The notes and the
// switch are put back as they were read.
$shopLogCases = [
    ['somcp_set_order_note', 'Order', 'id_order', 'note', 'order_note_changed'],
    ['somcp_update_customer', 'Customer', 'id_customer', 'private_note', 'customer_updated'],
];
$shopLogWas = SomcpConfig::get(SomcpConfig::LOG_SHOP);
$shopLogOwn = Configuration::hasKey(SomcpConfig::LOG_SHOP, null, null, $idShopNow);
try {
    SomcpConfig::set(SomcpConfig::LOG_SHOP, '1');
    foreach ($shopLogCases as [$toolName, $class, $idField, $noteField, $event]) {
        $noteTool = $registry->get($toolName);
        $object = new $class(1);
        if ($noteTool === null || !Validate::isLoadedObject($object)) {
            continue;
        }
        $noteCall = static function (array $arguments) use ($noteTool, $context, $employee): array {
            return SomcpToolRegistry::run($noteTool, $arguments, [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $noteTool->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => $arguments,
            ]);
        };
        $label = $toolName . ' (a line of PrestaShop\'s logs)';
        $noteWas = (string) $object->note;
        $calls += 1;
        try {
            $lastLog = (int) Db::getInstance()->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'log`');
            $result = $noteCall([$idField => 1, $noteField => 'Somcp shop log ' . bin2hex(random_bytes(4))]);
            $line = Db::getInstance()->getRow(
                'SELECT `object_type`, `object_id` FROM `' . _DB_PREFIX_ . 'log`
                 WHERE `id_log` > ' . $lastLog . " AND `message` = 'O\\'So MCP Server: " . pSQL($event) . " (success)'
                 ORDER BY `id_log` DESC"
            );
            if (!empty($result['isError'])) {
                $failures[] = $label . ': the note was not changed - ' . excerpt($result);
            } elseif (!is_array($line) || $line['object_type'] !== $class || (int) $line['object_id'] !== 1) {
                $failures[] = $label . ': expected ' . $class . ' 1 in the Object type and Object ID columns, read '
                    . (is_array($line) ? $line['object_type'] . ' ' . $line['object_id'] : 'no line');
            } else {
                printf("  %-6s %s\n", 'ok', $label . ' names ' . $class . ' 1');
            }
        } catch (Throwable $e) {
            $failures[] = $label . ': ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            try {
                $noteCall([$idField => 1, $noteField => $noteWas]);
            } catch (Throwable $e) {
                $failures[] = $toolName . ' (the note put back): ' . get_class($e) . ' - ' . $e->getMessage();
            }
        }
    }
} finally {
    if (Shop::isFeatureActive() && !$shopLogOwn) {
        Configuration::deleteFromContext(SomcpConfig::LOG_SHOP);
    } else {
        SomcpConfig::set(SomcpConfig::LOG_SHOP, $shopLogWas);
    }
}

// A logged e-mail deleted twice (#424): the recipients of the demo lines are
// real addresses and the test e-mail is not logged, so the line is written
// here through the Mail object, as Mail::send() writes it. Deleting it must
// answer it as it was, and deleting it again must be refused rather than
// read as a success.
$deleteEmailLog = $registry->get('somcp_delete_email_log');
if ($deleteEmailLog !== null) {
    $logCall = static function (array $arguments) use ($deleteEmailLog, $context, $employee): array {
        return SomcpToolRegistry::run($deleteEmailLog, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $deleteEmailLog->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $logText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };

    $calls += 2;
    try {
        $line = new Mail();
        $line->recipient = 'somcp-test@example.com';
        $line->template = 'somcp_test';
        $line->subject = 'Somcp deleted twice';
        $line->id_lang = (int) $context->language->id;
        if (!$line->add() || (int) $line->id === 0) {
            $failures[] = 'somcp_delete_email_log (a line just logged): the line could not be written';
        } else {
            $idMail = (int) $line->id;
            $result = $logCall(['id_mail' => $idMail]);
            $text = $logText($result);
            if (!empty($result['isError']) || strpos($text, '"deleted": true') === false
                || strpos($text, '"template": "somcp_test"') === false) {
                $failures[] = 'somcp_delete_email_log (a line just logged): expected it deleted - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_email_log (a line just logged)');
            }

            $result = $logCall(['id_mail' => $idMail]);
            $text = $logText($result);
            if (empty($result['isError']) || strpos($text, 'Nothing was deleted') === false
                || strpos($text, 'no logged e-mail of this shop has the identifier ' . $idMail) === false) {
                $failures[] = 'somcp_delete_email_log (the same line again): expected a refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_delete_email_log (the same line again, refused)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_email_log (a line just logged): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// A tax rule created, updated, then deleted twice (#294, #296): the JSON
// scenarios cannot hold the identifier of a rule they created, which differs
// from one version to the other, and every demo rule is still taken by a
// product, a carrier or the lines of the demo orders, so none of them can be
// renamed, switched off or deleted. The rule must leave no row behind, and
// deleting it again must be refused rather than read as a success.
$createTaxRule = $registry->get('somcp_create_tax_rule');
$updateTaxRule = $registry->get('somcp_update_tax_rule');
$deleteTaxRule = $registry->get('somcp_delete_tax_rule');
if ($createTaxRule !== null && $updateTaxRule !== null && $deleteTaxRule !== null) {
    $taxRuleCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $taxRuleText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };

    $calls += 7;
    try {
        $result = $taxRuleCall($createTaxRule, ['name' => 'Somcp deleted twice', 'active' => true]);
        $answer = json_decode(trim($taxRuleText($result)), true);
        $idRule = is_array($answer) ? (int) ($answer['tax_rule']['id_tax_rules_group'] ?? 0) : 0;
        if (!empty($result['isError']) || $idRule === 0) {
            $failures[] = 'somcp_delete_tax_rule (a rule just created): the rule could not be created - ' . excerpt($result);
        } else {
            // Each step leaves the rule as the next one expects it, and the last
            // one gives it back its name, so the deletion below reads the same.
            $updates = [
                'a new name' => [['name' => 'Somcp renamed tax rule'], ['"changed": true', '"field": "name"', '"old": "Somcp deleted twice"', '"new": "Somcp renamed tax rule"', '"tax_rule"', '"name": "Somcp renamed tax rule"']],
                'the name it already holds, nothing written' => [['name' => 'Somcp renamed tax rule'], ['"changed": false', '"id_tax_rules_group": ' . $idRule, 'Nothing was written.']],
                'switched off, as the Enabled column of the list' => [['active' => false], ['"changed": true', '"field": "active"', '"active": false']],
                'switched back on with its first name' => [['active' => true, 'name' => 'Somcp deleted twice'], ['"changed": true', '"active": true', '"name": "Somcp deleted twice"']],
            ];
            foreach ($updates as $why => [$arguments, $needles]) {
                $result = $taxRuleCall($updateTaxRule, ['id_tax_rules_group' => $idRule] + $arguments);
                $text = $taxRuleText($result);
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_tax_rule (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_tax_rule (' . $why . ')');
                }
            }

            $result = $taxRuleCall($deleteTaxRule, ['id_tax_rules_group' => $idRule]);
            $text = $taxRuleText($result);
            $left = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rules_group` WHERE `id_tax_rules_group` = ' . $idRule
            );
            $missing = array_filter(['"deleted": true', '"name": "Somcp deleted twice"', '"country_rules_deleted": 0'], static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            });
            if (!empty($result['isError']) || $missing !== [] || $left !== 0) {
                $failures[] = 'somcp_delete_tax_rule (a rule just created): expected it deleted with no row left - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_tax_rule (a rule just created)');
            }

            $result = $taxRuleCall($deleteTaxRule, ['id_tax_rules_group' => $idRule]);
            $text = $taxRuleText($result);
            if (empty($result['isError']) || strpos($text, 'Nothing was deleted') === false
                || strpos($text, 'no tax rule of this shop has the identifier ' . $idRule) === false) {
                $failures[] = 'somcp_delete_tax_rule (the same rule again): expected a refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_delete_tax_rule (the same rule again, refused)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_tax_rule (a rule just created): ' . get_class($e) . ' - ' . $e->getMessage();
    }

    // Rows added to a rule just created, changed, then deleted (#303, #306, #304): the scenario cannot hold the
    // identifier of the rule, and every demo rule is taken by orders, so the
    // working addition is tried here, then the rule is deleted whatever happens.
    $addCountryRule = $registry->get('somcp_add_country_rule');
    if ($addCountryRule !== null) {
        $calls += 2;
        $idRows = 0;
        try {
            $result = $taxRuleCall($createTaxRule, ['name' => 'Somcp country rows', 'active' => true]);
            $answer = json_decode(trim($taxRuleText($result)), true);
            $idRows = is_array($answer) ? (int) ($answer['tax_rule']['id_tax_rules_group'] ?? 0) : 0;
            $rowsAsked = [
                'id_tax_rules_group' => $idRows, 'country' => 'US', 'states' => ['AL', 'FL'],
                'zipcode_from' => '36000', 'zipcode_to' => '35000', 'id_tax' => 1,
                'behavior' => 'this_tax_only', 'description' => 'somcp',
            ];
            $result = $taxRuleCall($addCountryRule, $rowsAsked);
            $answer = json_decode(trim($taxRuleText($result)), true);
            $rowsRead = is_array($answer) ? ($answer['tax_rule']['country_rules'] ?? []) : [];
            $folded = array_filter($rowsRead, static function ($row): bool {
                return is_array($row) && ($row['zipcode_from'] ?? null) === '35000' && ($row['zipcode_to'] ?? null) === '36000'
                    && ($row['behavior'] ?? null) === 'this_tax_only' && in_array($row['state'] ?? null, ['AL', 'FL'], true);
            });
            if ($idRows === 0 || !empty($result['isError']) || !is_array($answer) || ($answer['created'] ?? false) !== true
                || count($answer['id_tax_rule'] ?? []) !== 2 || count($rowsRead) !== 2 || count($folded) !== 2) {
                $failures[] = 'somcp_add_country_rule (two states of a rule just created): expected two rows, the range in order - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_add_country_rule (two states of a rule just created)');
            }

            $result = $taxRuleCall($addCountryRule, $rowsAsked);
            $text = $taxRuleText($result);
            if (empty($result['isError']) || strpos($text, 'Nothing was created.') === false
                || strpos($text, 'states: US AL already has a This tax only row in this rule') === false) {
                $failures[] = 'somcp_add_country_rule (the same rows again): expected a refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_add_country_rule (the same rows again, refused)');
            }

            // The AL row changed in place (#306): a field, the same call again,
            // the range removed, a country its state does not belong to, and
            // a behavior, the FL row of another state left as it was.
            $updateCountryRule = $registry->get('somcp_update_country_rule');
            $idAl = is_array($answer) ? (int) ($answer['id_tax_rule'][0] ?? 0) : 0;
            if ($updateCountryRule !== null && $idAl > 0) {
                $calls += 5;
                $alRow = static function ($answer) use ($idAl): ?array {
                    foreach (is_array($answer) ? ($answer['tax_rule']['country_rules'] ?? []) : [] as $row) {
                        if (is_array($row) && (int) ($row['id_tax_rule'] ?? 0) === $idAl) {
                            return $row;
                        }
                    }

                    return null;
                };

                $result = $taxRuleCall($updateCountryRule, ['id_tax_rule' => $idAl, 'description' => 'somcp2']);
                $text = $taxRuleText($result);
                $changed = json_decode(trim($text), true);
                if (!empty($result['isError']) || !is_array($changed) || ($changed['changed'] ?? null) !== true
                    || strpos($text, '"field": "description"') === false || ($alRow($changed)['description'] ?? null) !== 'somcp2') {
                    $failures[] = 'somcp_update_country_rule (the description of a row): expected it changed - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_country_rule (the description of a row)');
                }

                $result = $taxRuleCall($updateCountryRule, ['id_tax_rule' => $idAl, 'description' => 'somcp2']);
                $changed = json_decode(trim($taxRuleText($result)), true);
                if (!empty($result['isError']) || !is_array($changed) || ($changed['changed'] ?? null) !== false) {
                    $failures[] = 'somcp_update_country_rule (the same call again): expected nothing changed - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_country_rule (the same call again, nothing changed)');
                }

                $result = $taxRuleCall($updateCountryRule, ['id_tax_rule' => $idAl, 'zipcode_from' => null]);
                $changed = json_decode(trim($taxRuleText($result)), true);
                $row = $alRow($changed);
                if (!empty($result['isError']) || !is_array($changed) || ($changed['changed'] ?? null) !== true
                    || $row === null || $row['zipcode_from'] !== null || $row['zipcode_to'] !== null) {
                    $failures[] = 'somcp_update_country_rule (the range removed): expected no zip code left - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_country_rule (the range removed)');
                }

                $result = $taxRuleCall($updateCountryRule, ['id_tax_rule' => $idAl, 'country' => 'FR']);
                $text = $taxRuleText($result);
                if (empty($result['isError']) || strpos($text, 'Nothing was changed.') === false
                    || strpos($text, '- state: AL is not a state of FR') === false) {
                    $failures[] = 'somcp_update_country_rule (a country without the row\'s state): expected a refusal - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'error', 'somcp_update_country_rule (a country without the row\'s state, refused)');
                }

                $result = $taxRuleCall($updateCountryRule, ['id_tax_rule' => $idAl, 'behavior' => 'combine']);
                $changed = json_decode(trim($taxRuleText($result)), true);
                if (!empty($result['isError']) || !is_array($changed) || ($changed['changed'] ?? null) !== true
                    || ($alRow($changed)['behavior'] ?? null) !== 'combine') {
                    $failures[] = 'somcp_update_country_rule (the behavior of a row): expected it changed - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_country_rule (the behavior of a row)');
                }
            }

            // The two rows deleted one by one (#304), the rule left with none,
            // then the same row again refused rather than read as a success.
            $deleteCountryRule = $registry->get('somcp_delete_country_rule');
            $rowIds = is_array($answer) ? array_map('intval', $answer['id_tax_rule'] ?? []) : [];
            if ($deleteCountryRule !== null && count($rowIds) === 2) {
                $calls += 3;
                $firstDeleted = null;
                foreach ($rowIds as $step => $idRowDeleted) {
                    $result = $taxRuleCall($deleteCountryRule, ['id_tax_rule' => $idRowDeleted]);
                    $answerDeleted = json_decode(trim($taxRuleText($result)), true);
                    if ($step === 0 && is_array($answerDeleted) && is_array($answerDeleted['country_rule'] ?? null)) {
                        $firstDeleted = $answerDeleted['country_rule'];
                    }
                    $rulesLeft = is_array($answerDeleted) ? ($answerDeleted['tax_rule']['country_rules'] ?? null) : null;
                    if (!empty($result['isError']) || !is_array($answerDeleted) || ($answerDeleted['deleted'] ?? false) !== true
                        || (int) ($answerDeleted['country_rule']['id_tax_rule'] ?? 0) !== $idRowDeleted
                        || !is_array($rulesLeft) || count($rulesLeft) !== 1 - $step) {
                        $failures[] = 'somcp_delete_country_rule (row ' . ($step + 1) . ' of a rule just created): expected it deleted - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_delete_country_rule (row ' . ($step + 1) . ' of a rule just created)');
                    }
                }
                $result = $taxRuleCall($deleteCountryRule, ['id_tax_rule' => $rowIds[0]]);
                $text = $taxRuleText($result);
                if (empty($result['isError']) || strpos($text, 'Nothing was deleted.') === false
                    || strpos($text, 'has the identifier ' . $rowIds[0]) === false) {
                    $failures[] = 'somcp_delete_country_rule (the same row again): expected a refusal - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'error', 'somcp_delete_country_rule (the same row again, refused)');
                }

                // The row a deletion gives back, added again as it was (#307):
                // what a read returns is what the write takes, state included.
                if (is_array($firstDeleted)) {
                    ++$calls;
                    $again = array_diff_key($firstDeleted, array_flip(['id_tax_rule', 'country_name', 'state_name', 'tax_name', 'rate']));
                    $result = $taxRuleCall($addCountryRule, ['id_tax_rules_group' => $idRows] + $again);
                    $answerAgain = json_decode(trim($taxRuleText($result)), true);
                    $rowAgain = is_array($answerAgain) ? ($answerAgain['tax_rule']['country_rules'][0] ?? null) : null;
                    if (!empty($result['isError']) || !is_array($answerAgain) || ($answerAgain['created'] ?? false) !== true
                        || count($answerAgain['id_tax_rule'] ?? []) !== 1 || !is_array($rowAgain)
                        || ($rowAgain['state'] ?? null) !== 'AL' || ($rowAgain['state'] ?? null) !== ($firstDeleted['state'] ?? '')
                        || ($rowAgain['zipcode_from'] ?? '') !== ($firstDeleted['zipcode_from'] ?? '')
                        || ($rowAgain['zipcode_to'] ?? '') !== ($firstDeleted['zipcode_to'] ?? '')
                        || ($rowAgain['description'] ?? '') !== ($firstDeleted['description'] ?? '')) {
                        $failures[] = 'somcp_add_country_rule (a deleted row given back): expected it added as it was - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_add_country_rule (a deleted row given back)');
                    }
                }
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_add_country_rule (two states of a rule just created): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            if ($idRows > 0) {
                $rule = new TaxRulesGroup($idRows);
                if (Validate::isLoadedObject($rule)) {
                    $rule->delete();
                }
            }
        }
    }

    // Every country at once (#318): the All of Country, on a rule just
    // created, then the same call again and a state and a range with All.
    if ($addCountryRule !== null) {
        $calls += 3;
        $idAll = 0;
        try {
            $result = $taxRuleCall($createTaxRule, ['name' => 'Somcp every country', 'active' => true]);
            $answer = json_decode(trim($taxRuleText($result)), true);
            $idAll = is_array($answer) ? (int) ($answer['tax_rule']['id_tax_rules_group'] ?? 0) : 0;
            $shopCountries = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'country_shop` WHERE `id_shop` = ' . (int) $context->shop->id
            );
            $allAsked = ['id_tax_rules_group' => $idAll, 'country' => null, 'id_tax' => 1];
            $result = $taxRuleCall($addCountryRule, $allAsked);
            $answer = json_decode(trim($taxRuleText($result)), true);
            if ($idAll === 0 || $shopCountries === 0 || !empty($result['isError']) || !is_array($answer)
                || ($answer['created'] ?? false) !== true || ($answer['country_count'] ?? null) !== $shopCountries
                || count($answer['id_tax_rule'] ?? []) !== $shopCountries) {
                $failures[] = 'somcp_add_country_rule (every country, All): expected one row per country of the shop - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_add_country_rule (every country, All)');
            }

            $result = $taxRuleCall($addCountryRule, $allAsked + ['behavior' => 'this_tax_only']);
            $text = $taxRuleText($result);
            if (empty($result['isError']) || strpos($text, 'Nothing was created.') === false
                || strpos($text, 'countries already have a row in this rule that All would contradict:') === false
                || substr_count($text, 'All would contradict') !== 1) {
                $failures[] = 'somcp_add_country_rule (All again): expected one refusal line naming the countries - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_add_country_rule (All again, refused)');
            }

            $before = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rule` WHERE `id_tax_rules_group` = ' . $idAll
            );
            $result = $taxRuleCall($addCountryRule, $allAsked + ['states' => ['AL'], 'zipcode_from' => '35000']);
            $text = $taxRuleText($result);
            $after = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rule` WHERE `id_tax_rules_group` = ' . $idAll
            );
            if (empty($result['isError']) || $after !== $before
                || strpos($text, 'states: only with one country, not with All') === false
                || strpos($text, 'zipcode_from: only with one country, not with All') === false) {
                $failures[] = 'somcp_add_country_rule (All with a state and a range): expected both refused, no row written - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_add_country_rule (All with a state and a range, refused)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_add_country_rule (every country, All): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            if ($idAll > 0) {
                $rule = new TaxRulesGroup($idAll);
                if (Validate::isLoadedObject($rule)) {
                    $rule->delete();
                }
            }
        }
    }

    // A rule an order line carries (#295): changed, it must stay as it was
    // for that order and the change go on a copy. No scenario can give an
    // order line a rule of its own, so order line 1 is pointed at a rule
    // created here and given back the rule it had, whatever happens.
    $calls += 1;
    $orderLine = (int) Db::getInstance()->getValue(
        'SELECT MIN(`id_order_detail`) FROM `' . _DB_PREFIX_ . 'order_detail`'
    );
    $lineRule = (int) Db::getInstance()->getValue(
        'SELECT `id_tax_rules_group` FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order_detail` = ' . $orderLine
    );
    try {
        $result = $taxRuleCall($createTaxRule, ['name' => 'Somcp used by an order', 'active' => true]);
        $answer = json_decode(trim($taxRuleText($result)), true);
        $idUsed = is_array($answer) ? (int) ($answer['tax_rule']['id_tax_rules_group'] ?? 0) : 0;
        if ($orderLine === 0 || $idUsed === 0) {
            $failures[] = 'somcp_update_tax_rule (a rule used by an order): no order line, or the rule could not be created - ' . excerpt($result);
        } else {
            Db::getInstance()->update('order_detail', ['id_tax_rules_group' => $idUsed], '`id_order_detail` = ' . $orderLine);
            $result = $taxRuleCall($updateTaxRule, ['id_tax_rules_group' => $idUsed, 'name' => 'Somcp used by an order renamed']);
            $answer = json_decode(trim($taxRuleText($result)), true);
            $idCopy = is_array($answer) ? (int) ($answer['id_tax_rules_group'] ?? 0) : 0;
            $old = Db::getInstance()->getRow(
                'SELECT `deleted`, `name` FROM `' . _DB_PREFIX_ . 'tax_rules_group` WHERE `id_tax_rules_group` = ' . $idUsed
            );
            $copy = Db::getInstance()->getRow(
                'SELECT `deleted`, `name` FROM `' . _DB_PREFIX_ . 'tax_rules_group` WHERE `id_tax_rules_group` = ' . $idCopy
            );
            $rows = static function (int $id): int {
                return (int) Db::getInstance()->getValue(
                    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rule` WHERE `id_tax_rules_group` = ' . $id
                );
            };
            $inShop = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rules_group_shop` WHERE `id_tax_rules_group` = ' . $idCopy
                . ' AND `id_shop` = ' . (int) $context->shop->id
            );
            $kept = (int) Db::getInstance()->getValue(
                'SELECT `id_tax_rules_group` FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order_detail` = ' . $orderLine
            );
            if (!empty($result['isError']) || !is_array($answer) || $idCopy === 0 || $idCopy === $idUsed
                || (int) ($answer['replaced_id_tax_rules_group'] ?? 0) !== $idUsed
                || strpos((string) ($answer['warning'] ?? ''), 'a new identifier, ' . $idCopy . '.') === false
                || !is_array($old) || (int) $old['deleted'] !== 1 || $old['name'] !== 'Somcp used by an order'
                || !is_array($copy) || (int) $copy['deleted'] !== 0 || $copy['name'] !== 'Somcp used by an order renamed'
                || $rows($idCopy) !== $rows($idUsed) || $inShop !== 1 || $kept !== $idUsed) {
                $failures[] = 'somcp_update_tax_rule (a rule used by an order): expected a copy under a new identifier, the old rule deleted and kept by the order - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_tax_rule (a rule used by an order, changed on a copy)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_tax_rule (a rule used by an order): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($orderLine > 0) {
            Db::getInstance()->update('order_detail', ['id_tax_rules_group' => $lineRule], '`id_order_detail` = ' . $orderLine);
        }
    }
}

// A tax created, changed, then deleted (#308, #309, #310): the JSON scenario
// cannot hold the identifier of a tax it created, and every demo tax is charged
// by a tax rule row, so none can be the one made, changed or removed here. The
// tax below is created, its rate and switch changed, charged by a rule created
// for it (so disabling it tells the two versions apart), then that row removed
// and the tax really deleted; whatever is left is cleaned up at the end.
$createTax = $registry->get('somcp_create_tax');
if ($createTax !== null) {
    $taxCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $taxText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };

    $calls += 1;
    $idTax = 0;
    try {
        $result = $taxCall($createTax, ['languages' => ['en'], 'name' => ['en' => 'Somcp test tax'], 'rate' => 1.234]);
        $answer = json_decode(trim($taxText($result)), true);
        $idTax = is_array($answer) ? (int) ($answer['id_tax'] ?? 0) : 0;
        $text = $taxText($result);
        $missing = array_filter(
            ['"created": true', '"rate": 1.234', '"active": false', 'enable it with somcp_update_tax'],
            static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }
        );
        // The old key of the other shops (#314) must not come back beside also_in_other_shops.
        if (!empty($result['isError']) || $idTax === 0 || $missing !== [] || strpos($text, '"in_every_shop"') !== false) {
            $failures[] = 'somcp_create_tax (a disabled tax): expected it created with its rate and the warning - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_tax (a disabled tax)');
        }

        // The tax changed in place (#309): a field, the same call again, enabled.
        $updateTax = $registry->get('somcp_update_tax');
        if ($updateTax !== null && $idTax > 0) {
            $calls += 3;
            $taxUpdates = [
                'a new rate' => [['rate' => 2.5], ['"changed": true', '"field": "rate"', '"new": 2.5']],
                'the same rate again, nothing written' => [['rate' => 2.5], ['"changed": false', 'Nothing was written.']],
                'enabled' => [['active' => true], ['"changed": true', '"field": "active"', '"active": true']],
            ];
            foreach ($taxUpdates as $why => [$arguments, $needles]) {
                $result = $taxCall($updateTax, ['id_tax' => $idTax] + $arguments);
                $text = $taxText($result);
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== [] || strpos($text, '"in_every_shop"') !== false) {
                    $failures[] = 'somcp_update_tax (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_tax (' . $why . ')');
                }
            }

            // The row of somcp_list_taxes given back whole changes nothing,
            // its name being one text even on a shop with several languages (#309).
            $listTaxes = $registry->get('somcp_list_taxes');
            if ($listTaxes !== null) {
                $calls += 2;
                $listed = json_decode(trim($taxText($taxCall($listTaxes, ['id_tax' => $idTax]))), true);
                $row = is_array($listed) ? ($listed['taxes'][0] ?? null) : null;
                if (!is_array($row) || (int) ($row['id_tax'] ?? 0) !== $idTax) {
                    $failures[] = 'somcp_update_tax (the row of somcp_list_taxes given back): the row could not be read';
                } else {
                    $result = $taxCall($updateTax, $row);
                    $text = $taxText($result);
                    if (!empty($result['isError']) || strpos($text, '"changed": false') === false) {
                        $failures[] = 'somcp_update_tax (the row of somcp_list_taxes given back): expected no change - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_update_tax (the row of somcp_list_taxes given back, nothing written)');
                    }
                }
            }

            // Disabling a tax a tax rule row charges: refused on PrestaShop 8,
            // where the core would delete the row; allowed on 9, where it stays.
            $ruleForTax = $registry->get('somcp_create_tax_rule');
            $rowForTax = $registry->get('somcp_add_country_rule');
            if ($ruleForTax !== null && $rowForTax !== null) {
                $idRuleForTax = 0;
                try {
                    $result = $taxCall($ruleForTax, ['name' => 'Somcp rule charging a test tax', 'active' => true]);
                    $answer = json_decode(trim($taxText($result)), true);
                    $idRuleForTax = is_array($answer) ? (int) ($answer['tax_rule']['id_tax_rules_group'] ?? 0) : 0;
                    $result = $idRuleForTax > 0 ? $taxCall($rowForTax, [
                        'id_tax_rules_group' => $idRuleForTax, 'country' => 'US', 'states' => ['AL'],
                        'id_tax' => $idTax, 'behavior' => 'this_tax_only',
                    ]) : $result;
                    $added = json_decode(trim($taxText($result)), true);
                    $charged = (int) Db::getInstance()->getValue(
                        'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rule` WHERE `id_tax` = ' . (int) $idTax
                    );
                    if ($idRuleForTax === 0 || !is_array($added) || ($added['created'] ?? false) !== true || $charged < 1) {
                        $failures[] = 'somcp_update_tax (disabling a charged tax): the charging row could not be set up - ' . excerpt($result);
                    } else {
                        $calls += 1;
                        $result = $taxCall($updateTax, ['id_tax' => $idTax, 'active' => false]);
                        $text = $taxText($result);
                        $left = (int) Db::getInstance()->getValue(
                            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax_rule` WHERE `id_tax` = ' . (int) $idTax
                        );
                        if (version_compare(_PS_VERSION_, '9.0.0', '<')) {
                            if (empty($result['isError']) || strpos($text, 'Nothing was changed.') === false
                                || strpos($text, '- active: on PrestaShop 8, disabling this tax deletes its 1 row(s)') === false
                                || $left !== $charged) {
                                $failures[] = 'somcp_update_tax (disabling a charged tax on PrestaShop 8): expected a refusal, the row kept - ' . excerpt($result);
                            } else {
                                printf("  %-6s %s\n", 'error', 'somcp_update_tax (disabling a charged tax, refused on PrestaShop 8)');
                            }
                        } else {
                            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || $left !== $charged) {
                                $failures[] = 'somcp_update_tax (disabling a charged tax on PrestaShop 9): expected it changed, the row kept - ' . excerpt($result);
                            } else {
                                printf("  %-6s %s\n", 'ok', 'somcp_update_tax (disabling a charged tax, allowed on PrestaShop 9)');
                            }
                        }

                        // The tax deleted (#310): refused while the row charges
                        // it, then the row removed and the tax really deleted.
                        $deleteTax = $registry->get('somcp_delete_tax');
                        $deleteRowForTax = $registry->get('somcp_delete_country_rule');
                        $idRowForTax = (int) ($added['id_tax_rule'][0] ?? 0);
                        if ($deleteTax !== null && $deleteRowForTax !== null && $idRowForTax > 0) {
                            $calls += 3;
                            $result = $taxCall($deleteTax, ['id_tax' => $idTax]);
                            $text = $taxText($result);
                            if (empty($result['isError']) || strpos($text, 'Nothing was deleted.') === false
                                || strpos($text, '- id_tax: charged by 1 row(s)') === false) {
                                $failures[] = 'somcp_delete_tax (a tax a rule charges): expected a refusal - ' . excerpt($result);
                            } else {
                                printf("  %-6s %s\n", 'error', 'somcp_delete_tax (a tax a rule charges, refused)');
                            }

                            $taxCall($deleteRowForTax, ['id_tax_rule' => $idRowForTax]);

                            $result = $taxCall($deleteTax, ['id_tax' => $idTax]);
                            $text = $taxText($result);
                            if (!empty($result['isError']) || strpos($text, '"deleted": true') === false
                                || strpos($text, '"kept_for_orders": false') === false
                                || strpos($text, '"in_every_shop"') !== false) {
                                $failures[] = 'somcp_delete_tax (a tax nothing charges): expected it deleted - ' . excerpt($result);
                            } else {
                                printf("  %-6s %s\n", 'ok', 'somcp_delete_tax (a tax nothing charges)');
                            }

                            $gone = (int) Db::getInstance()->getValue(
                                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tax` WHERE `id_tax` = ' . (int) $idTax . ' AND `deleted` = 0'
                            );
                            if ($gone !== 0) {
                                $failures[] = 'somcp_delete_tax (the tax after deletion): expected it gone from the list, still there';
                            } else {
                                printf("  %-6s %s\n", 'ok', 'somcp_delete_tax (the tax gone from the list)');
                                $idTax = 0;
                            }
                        }
                    }
                } catch (Throwable $e) {
                    $failures[] = 'somcp_update_tax (disabling a charged tax): ' . get_class($e) . ' - ' . $e->getMessage();
                } finally {
                    // The rule and its row go, so the tax is charged by nothing
                    // and the deletion below removes it.
                    if ($idRuleForTax > 0) {
                        $rule = new TaxRulesGroup($idRuleForTax);
                        if (Validate::isLoadedObject($rule)) {
                            $rule->delete();
                        }
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_tax (a disabled tax): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // No rule charges it and no order carries it, so it is really removed.
        if ($idTax > 0) {
            $tax = new Tax($idTax);
            if (Validate::isLoadedObject($tax)) {
                $tax->delete();
            }
        }
    }
}

// A zone created, changed and deleted (#348, #349, #350): the JSON scenario
// cannot hold the identifier of a zone it created, and every demo zone holds
// countries, so none can be the one made, changed or removed here. Two zones
// are created, the second under the first one's name in other letters, the
// first renamed and disabled, both deleted, then a third deleted while a
// carrier serves it; whatever is left is cleaned up at the end.
$createZone = $registry->get('somcp_create_zone');
if ($createZone !== null) {
    $zoneCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $zoneText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $zoneMissing = static function (string $text, array $needles): array {
        return array_values(array_filter($needles, static function (string $needle) use ($text): bool {
            return strpos($text, $needle) === false;
        }));
    };

    $calls += 2;
    $zoneIds = [];
    try {
        $result = $zoneCall($createZone, ['name' => 'somcp zone']);
        $text = $zoneText($result);
        $answer = json_decode(trim($text), true);
        $idZone = is_array($answer) ? (int) ($answer['id_zone'] ?? 0) : 0;
        if ($idZone > 0) {
            $zoneIds[] = $idZone;
        }
        $missing = $zoneMissing($text, ['"created": true', '"active": true', '"countries": 0', 'The zone has no country yet']);
        if (!empty($result['isError']) || $idZone === 0 || $missing !== []) {
            $failures[] = 'somcp_create_zone (a new zone): expected it created, enabled, empty, with the warning - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_zone (a new zone)');
        }

        // The same name in other letters is taken, as the form takes it, and
        // the answer names the zone that already has it.
        $result = $zoneCall($createZone, ['name' => 'SOMCP ZONE']);
        $text = $zoneText($result);
        $answer = json_decode(trim($text), true);
        $idTwin = is_array($answer) ? (int) ($answer['id_zone'] ?? 0) : 0;
        if ($idTwin > 0) {
            $zoneIds[] = $idTwin;
        }
        if (!empty($result['isError']) || $idTwin === 0
            || strpos($text, 'Zone ' . $idZone . ' already has this name') === false) {
            $failures[] = 'somcp_create_zone (a name another zone has): expected it created with the second warning - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_zone (a name another zone has, warned)');
        }

        // The zone changed in place (#349): renamed, disabled, then its row
        // of somcp_list_zones given back whole, which changes nothing.
        $updateZone = $registry->get('somcp_update_zone');
        if ($updateZone !== null && $idZone > 0) {
            $calls += 2;
            $zoneUpdates = [
                'renamed' => [['name' => 'somcp zone 2'], [['field' => 'name', 'old' => 'somcp zone', 'new' => 'somcp zone 2']]],
                'disabled' => [['active' => false], [['field' => 'active', 'old' => true, 'new' => false]]],
            ];
            foreach ($zoneUpdates as $why => [$arguments, $changes]) {
                $result = $zoneCall($updateZone, ['id_zone' => $idZone] + $arguments);
                $text = $zoneText($result);
                $answer = json_decode(trim($text), true);
                // A zone that serves no carrier: disabling it warns of none.
                // The shape of every update tool (#356): changed a boolean,
                // changes with the value before.
                if (!empty($result['isError']) || !is_array($answer) || ($answer['changed'] ?? null) !== true
                    || ($answer['changes'] ?? null) !== $changes || strpos($text, 'Shipping is now disallowed') !== false) {
                    $failures[] = 'somcp_update_zone (' . $why . '): expected changes ' . implode(', ', array_column($changes, 'field')) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_zone (' . $why . ')');
                }
            }

            $listZones = $registry->get('somcp_list_zones');
            if ($listZones !== null) {
                $calls += 2;
                $listed = json_decode(trim($zoneText($zoneCall($listZones, ['id_zone' => $idZone]))), true);
                $row = is_array($listed) ? ($listed['zones'][0] ?? null) : null;
                if (!is_array($row) || (int) ($row['id_zone'] ?? 0) !== $idZone || ($row['name'] ?? '') !== 'somcp zone 2'
                    || ($row['active'] ?? null) !== false) {
                    $failures[] = 'somcp_update_zone (the row of somcp_list_zones given back): the changed row could not be read';
                } else {
                    $result = $zoneCall($updateZone, $row);
                    $answer = json_decode(trim($zoneText($result)), true);
                    if (!empty($result['isError']) || !is_array($answer) || ($answer['changed'] ?? null) !== false
                        || ($answer['reason'] ?? null) !== 'The zone already holds every value given. Nothing was written.'
                        || array_key_exists('changes', $answer)) {
                        $failures[] = 'somcp_update_zone (the row of somcp_list_zones given back): expected no change - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_update_zone (the row of somcp_list_zones given back, nothing written)');
                    }
                }
            }
        }

        // The zones deleted (#350): the two empty ones, then a third given to
        // demo carrier 3, which no order uses, so it keeps its identifier.
        // The zone is put on the carrier the way the carrier page does it,
        // Carrier::addZone(), rather than through somcp_update_carrier, whose
        // zones replace the whole list of the carrier.
        $deleteZone = $registry->get('somcp_delete_zone');
        if ($deleteZone !== null) {
            foreach ($zoneIds as $idEmpty) {
                $calls += 1;
                $result = $zoneCall($deleteZone, ['id_zone' => $idEmpty]);
                $answer = json_decode(trim($zoneText($result)), true);
                if (!empty($result['isError']) || !is_array($answer) || ($answer['deleted'] ?? null) !== true
                    || ($answer['carriers_detached'] ?? null) !== []) {
                    $failures[] = 'somcp_delete_zone (an empty zone): expected it deleted, no carrier detached - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_zone (an empty zone)');
                    $zoneIds = array_values(array_diff($zoneIds, [$idEmpty]));
                }
            }

            $calls += 2;
            $result = $zoneCall($createZone, ['name' => 'somcp zone served']);
            $answer = json_decode(trim($zoneText($result)), true);
            $idServed = is_array($answer) ? (int) ($answer['id_zone'] ?? 0) : 0;
            $carrier = new Carrier(3);
            if ($idServed === 0 || !Validate::isLoadedObject($carrier) || !$carrier->addZone($idServed)) {
                $failures[] = 'somcp_delete_zone (a zone a carrier serves): the zone could not be set up - ' . excerpt($result);
                if ($idServed > 0) {
                    $zoneIds[] = $idServed;
                }
            } else {
                $result = $zoneCall($deleteZone, ['id_zone' => $idServed]);
                $text = $zoneText($result);
                $answer = json_decode(trim($text), true);
                $left = (int) Db::getInstance()->getValue(
                    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'carrier_zone` WHERE `id_zone` = ' . (int) $idServed
                );
                if (!empty($result['isError']) || !is_array($answer) || ($answer['deleted'] ?? null) !== true
                    || ($answer['carriers_detached'] ?? null) !== [3] || strpos($text, 'no longer serve this zone') === false
                    || $left !== 0) {
                    $failures[] = 'somcp_delete_zone (a zone a carrier serves): expected it deleted, carrier 3 detached - ' . excerpt($result);
                    $zoneIds[] = $idServed;
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_zone (a zone a carrier serves, carrier detached)');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_zone (a new zone): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // What a failed check left behind: no country or state uses these
        // zones, and Zone::delete() takes their carrier rows with them.
        foreach ($zoneIds as $idZoneLeft) {
            $zone = new Zone($idZoneLeft);
            if (Validate::isLoadedObject($zone)) {
                $zone->delete();
            }
        }
    }
}

// A state created (#353): the JSON scenario cannot delete the state it made,
// and a second run would then be refused by the ISO code test. ZZ is a code
// no state of Italy has, on a fresh install as on the test shops; the state
// is deleted at the end, no address uses it.
$createState = $registry->get('somcp_create_state');
if ($createState !== null) {
    $calls += 1;
    $idState = 0;
    try {
        $result = SomcpToolRegistry::run($createState, 
            ['country' => 'IT', 'name' => 'somcp state', 'iso_code' => 'zz', 'id_zone' => 1],
            [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $createState->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => [],
            ]
        );
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $answer = json_decode(trim($text), true);
        $idState = is_array($answer) ? (int) ($answer['id_state'] ?? 0) : 0;
        $missing = array_values(array_filter(
            ['"created": true', '"iso_code": "ZZ"', '"country": "IT"', '"zone": "Europe"'],
            static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }
        ));
        if (!empty($result['isError']) || $idState === 0 || $missing !== []) {
            $failures[] = 'somcp_create_state (a new state): expected ' . implode(', ', $missing ?: ['an id_state']) . ' - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_state (a new state)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_state (a new state): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idState > 0) {
            $state = new State($idState);
            if (Validate::isLoadedObject($state)) {
                $state->delete();
            }
        }
    }
}

// A state changed, then the same change again (#357): the JSON scenario
// cannot create the state it changes, and demo states are used by addresses
// and tax rule rows the next tools read. The state is made as the check of
// somcp_create_state makes it, then deleted.
$updateState = $registry->get('somcp_update_state');
if ($updateState !== null) {
    $calls += 2;
    $state = new State();
    $state->id_country = (int) Country::getByIso('IT');
    $state->id_zone = 1;
    $state->name = 'somcp state';
    $state->iso_code = 'ZZ';
    $state->active = true;
    $idState = $state->add() ? (int) $state->id : 0;
    $stateContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $updateState->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $change = ['id_state' => $idState, 'name' => 'somcp state 2', 'active' => false];
    try {
        foreach ([
            'a change' => ['"changed": true', '"field": "name"', '"old": "somcp state"', '"new": "somcp state 2"', '"field": "active"'],
            'the same change again' => ['"changed": false', 'The state already holds every value given.'],
        ] as $label => $needles) {
            $result = SomcpToolRegistry::run($updateState, $change, $stateContext);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            // Name before active, the order of the form.
            if ($label === 'a change' && strpos($text, '"field": "name"') > strpos($text, '"field": "active"')) {
                $missing[] = 'name before active in changes';
            }
            if ($idState === 0 || !empty($result['isError']) || $missing !== []) {
                $failures[] = 'somcp_update_state (' . $label . '): expected ' . implode(', ', $missing ?: ['a state to change']) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_state (' . $label . ')');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_state: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idState > 0) {
            $left = new State($idState);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// The default currency read in full (#363): its identifier depends on the
// country the CI shop is installed for, so it is taken from
// somcp_list_currencies rather than written in the JSON scenario.
$listCurrencies = $registry->get('somcp_list_currencies');
$getCurrency = $registry->get('somcp_get_currency');
if ($listCurrencies !== null && $getCurrency !== null) {
    ++$calls;
    $currencyCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $answer = json_decode(trim($text), true);

        return [$result, is_array($answer) && empty($result['isError']) ? $answer : []];
    };
    try {
        $idDefault = 0;
        foreach ($currencyCall($listCurrencies, [])[1]['currencies'] ?? [] as $row) {
            if (is_array($row) && ($row['default'] ?? false) === true) {
                $idDefault = (int) $row['id_currency'];
            }
        }
        [$result, $answer] = $currencyCall($getCurrency, ['id_currency' => $idDefault]);
        if ($idDefault === 0 || ($answer['id_currency'] ?? null) !== $idDefault || ($answer['default'] ?? null) !== true
            || !is_int($answer['precision'] ?? null) || ($answer['alternative'] ?? null) !== false) {
            $failures[] = 'somcp_get_currency (the default currency): expected default true, a precision and alternative false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_get_currency (the default currency)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_get_currency: ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// The default currency changed (#364): its identifier, its rate and its
// decimals depend on the country the CI shop is installed for, so they are
// read first. Switching it off and giving it a rate are refused; its
// decimals change once, the same call writes nothing, then they are put back.
$updateCurrency = $registry->get('somcp_update_currency');
if ($updateCurrency !== null && isset($currencyCall, $idDefault) && $idDefault > 0) {
    ++$calls;
    $restorePrecision = null;
    try {
        $before = $currencyCall($getCurrency, ['id_currency' => $idDefault])[1];
        [$offResult] = $currencyCall($updateCurrency, ['id_currency' => $idDefault, 'active' => false]);
        [$rateResult] = $currencyCall($updateCurrency, ['id_currency' => $idDefault, 'conversion_rate' => 2]);
        $precision = (int) ($before['precision'] ?? 2);
        [$result, $answer] = $currencyCall($updateCurrency, ['id_currency' => $idDefault, 'precision' => $precision + 1]);
        if (($answer['changed'] ?? null) === true) {
            $restorePrecision = $precision;
        }
        [$againResult, $again] = $currencyCall($updateCurrency, ['id_currency' => $idDefault, 'precision' => $precision + 1]);
        if (empty($offResult['isError']) || strpos(excerpt($offResult), 'and therefore cannot be disabled') === false) {
            $failures[] = 'somcp_update_currency (switch off the default currency): expected a refusal - ' . excerpt($offResult);
        } elseif (empty($rateResult['isError']) || strpos(excerpt($rateResult), 'its rate stays 1') === false) {
            $failures[] = 'somcp_update_currency (a rate for the default currency): expected a refusal - ' . excerpt($rateResult);
        } elseif (($answer['changed'] ?? null) !== true || ($answer['currency']['precision'] ?? null) !== $precision + 1) {
            $failures[] = 'somcp_update_currency (the decimals): expected changed true - ' . excerpt($result);
        } elseif (($again['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_currency (the same call again): expected changed false - ' . excerpt($againResult);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_currency (the default currency)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_currency: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($restorePrecision !== null) {
            Db::getInstance()->update('currency', ['precision' => (int) $restorePrecision], 'id_currency = ' . (int) $idDefault);
        }
    }
}

// The default language changed (#368): its identifier depends on the country
// the CI shop is installed for, so it is read with somcp_list_languages.
// Switching it off is refused; its full date format changes once, the same
// call writes nothing, the row of the list given back whole writes nothing,
// its flag given back alone writes nothing (#370), a flag at an http address is
// refused by the one path every image takes, then its own format is put back.
$listLanguages = $registry->get('somcp_list_languages');
$updateLanguage = $registry->get('somcp_update_language');
if ($listLanguages !== null && $updateLanguage !== null && isset($currencyCall)) {
    ++$calls;
    $restoreFormat = null;
    $idDefaultLang = 0;
    try {
        $defaultRow = null;
        foreach ($currencyCall($listLanguages, [])[1]['languages'] ?? [] as $row) {
            if (is_array($row) && ($row['default'] ?? false) === true) {
                $defaultRow = $row;
                $idDefaultLang = (int) $row['id_lang'];
            }
        }
        if ($defaultRow === null) {
            $failures[] = 'somcp_update_language: somcp_list_languages gave no default language';
        } else {
            [$offResult] = $currencyCall($updateLanguage, ['id_lang' => $idDefaultLang, 'active' => false]);
            $format = $defaultRow['date_format_full'] === 'Y-m-d H:i' ? 'Y-m-d H:i:s' : 'Y-m-d H:i';
            [$result, $answer] = $currencyCall($updateLanguage, ['id_lang' => $idDefaultLang, 'date_format_full' => $format]);
            if (($answer['changed'] ?? null) === true) {
                $restoreFormat = (string) $defaultRow['date_format_full'];
            }
            [$againResult, $again] = $currencyCall($updateLanguage, ['id_lang' => $idDefaultLang, 'date_format_full' => $format]);
            $whole = $answer['language'] ?? [];
            [$wholeResult, $wholeAnswer] = $currencyCall($updateLanguage, is_array($whole) ? $whole : []);
            [$flagResult, $flagAnswer] = $currencyCall($updateLanguage, ['id_lang' => $idDefaultLang, 'flag' => $defaultRow['flag'] ?? null]);
            [$httpResult] = $currencyCall($updateLanguage, ['id_lang' => $idDefaultLang, 'flag' => ['url' => 'http://example.com/flag.jpg']]);
            if (empty($offResult['isError']) || strpos(excerpt($offResult), 'it cannot be disabled') === false) {
                $failures[] = 'somcp_update_language (switch off the default language): expected a refusal - ' . excerpt($offResult);
            } elseif (($answer['changed'] ?? null) !== true || ($answer['language']['date_format_full'] ?? null) !== $format) {
                $failures[] = 'somcp_update_language (the full date format): expected changed true - ' . excerpt($result);
            } elseif (($again['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_language (the same call again): expected changed false - ' . excerpt($againResult);
            } elseif (($wholeAnswer['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_language (the row of the list given back): expected changed false - ' . excerpt($wholeResult);
            } elseif (!array_key_exists('flag', $defaultRow) || ($flagAnswer['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_language (the flag of the list given back): expected changed false - ' . excerpt($flagResult);
            } elseif (empty($httpResult['isError']) || strpos(excerpt($httpResult), 'flag: only public https addresses are accepted') === false) {
                $failures[] = 'somcp_update_language (a flag at an http address): expected a refusal - ' . excerpt($httpResult);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_language (the default language)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_language: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($restoreFormat !== null && $restoreFormat !== '') {
            Db::getInstance()->update('lang', ['date_format_full' => pSQL($restoreFormat)], 'id_lang = ' . (int) $idDefaultLang);
        }
    }
}

// The ISO code of a language (#369): the default language given the code of
// another language of the shop is refused. The change itself is not run: it
// moves the real translation and e-mail folders of the CI shop. A shop
// installed with one language has no other code to take, and says so.
if ($listLanguages !== null && $updateLanguage !== null && isset($currencyCall)) {
    ++$calls;
    try {
        $defaultIso = null;
        $otherIso = null;
        $idDefaultLang = 0;
        foreach ($currencyCall($listLanguages, [])[1]['languages'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (($row['default'] ?? false) === true) {
                $idDefaultLang = (int) $row['id_lang'];
                $defaultIso = (string) $row['iso_code'];
            } elseif ($otherIso === null) {
                $otherIso = (string) $row['iso_code'];
            }
        }
        if ($idDefaultLang === 0) {
            $failures[] = 'somcp_update_language (the ISO code of another language): somcp_list_languages gave no default language';
        } elseif ($otherIso === null) {
            printf("  %-6s %s\n", 'skip', 'somcp_update_language (the ISO code of another language): the shop has one language');
        } else {
            [$isoResult] = $currencyCall($updateLanguage, ['id_lang' => $idDefaultLang, 'iso_code' => $otherIso]);
            if (empty($isoResult['isError']) || strpos(excerpt($isoResult), 'iso_code: ' . $otherIso . ' is already the code of') === false) {
                $failures[] = 'somcp_update_language (the ISO code of another language): expected a refusal - ' . excerpt($isoResult);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_update_language (the ISO code of another language, refused)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_language (the ISO code of another language): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// The "No-picture" image of a language (#376) is not written on the CI shop:
// it replaces the real pictures the storefront shows for every product,
// category and brand without one. Its refusals are in the scenario.

// A language deleted (#371): the default language is refused; a language
// added for the test, without any _lang row copied, is deleted with the tool
// and gone after. The CI shop's own languages are never deleted; the test
// language is removed in finally if the tool failed.
$deleteLanguage = $registry->get('somcp_delete_language');
if ($deleteLanguage !== null && isset($currencyCall, $idDefaultLang) && $idDefaultLang > 0) {
    ++$calls;
    $testLangIso = 'zz';
    try {
        [$defaultResult] = $currencyCall($deleteLanguage, ['id_lang' => $idDefaultLang]);
        $added = new Language();
        $added->name = 'Somcp test language';
        $added->iso_code = $testLangIso;
        $added->language_code = 'zz-zz';
        $added->locale = 'zz-ZZ';
        $added->date_format_lite = 'Y-m-d';
        $added->date_format_full = 'Y-m-d H:i:s';
        $added->active = true;
        $added->id_shop_list = [(int) $context->shop->id];
        // $only_add: no text of the shop is copied into the test language.
        if (!$added->add(true, false, true)) {
            throw new RuntimeException('the test language could not be created');
        }
        $idTestLang = (int) $added->id;
        [$result, $answer] = $currencyCall($deleteLanguage, ['id_lang' => $idTestLang]);
        if (empty($defaultResult['isError']) || strpos(excerpt($defaultResult), 'PrestaShop never deletes it') === false) {
            $failures[] = 'somcp_delete_language (the default language): expected a refusal - ' . excerpt($defaultResult);
        } elseif (($answer['deleted'] ?? null) !== true || ($answer['iso_code'] ?? null) !== $testLangIso) {
            $failures[] = 'somcp_delete_language (a test language): expected deleted true - ' . excerpt($result);
        } elseif (Language::getIdByIso($testLangIso, true)) {
            $failures[] = 'somcp_delete_language (a test language): the language is still there';
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_language (a test language)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_language: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $left = (int) Db::getInstance()->getValue(
            "SELECT `id_lang` FROM `" . _DB_PREFIX_ . "lang` WHERE `iso_code` = '" . pSQL($testLangIso) . "'"
        );
        if ($left > 0) {
            Db::getInstance()->delete('lang_shop', 'id_lang = ' . $left);
            Db::getInstance()->delete('lang', 'id_lang = ' . $left);
        }
    }
}

// A language added (#372): the flag and the "No-picture" image deposited as
// the order status icon is, one upload_ref each since a reference is used
// once; the language comes back created with the ISO code given, then is
// deleted with somcp_delete_language (#371). The CI shop's own languages are
// never touched; the test language is removed in finally if a tool failed.
$createLanguage = $registry->get('somcp_create_language');
if ($createLanguage !== null && $deleteLanguage !== null && isset($currencyCall)) {
    $calls += 2;
    $testLangIso = 'zz';
    try {
        // The smallest valid GIF: one transparent pixel.
        $gif = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        $references = [];
        $entered = '';
        foreach (['flag', 'no_picture'] as $field) {
            $reference = SomcpUpload::inviteFor((int) $employee->id, $createLanguage, $field);
            $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
            $entered .= $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter($invitation, 'data', $gif, $field . '.gif');
            $references[$field] = $reference;
        }
        if ($entered !== '') {
            $failures[] = 'somcp_create_language (a test language): the images were not deposited - ' . $entered;
        } else {
            [$result, $answer] = $asMcp(static function () use ($currencyCall, $createLanguage, $testLangIso, $references): array {
                return $currencyCall($createLanguage, [
                    'name' => 'Somcp test language',
                    'iso_code' => $testLangIso,
                    'language_code' => 'zz-zz',
                    'flag' => ['upload_ref' => $references['flag']],
                    'no_picture' => ['upload_ref' => $references['no_picture']],
                ]);
            });
            $idTestLang = (int) ($answer['id_lang'] ?? 0);
            if (($answer['created'] ?? null) !== true || ($answer['language']['iso_code'] ?? null) !== $testLangIso
                || empty($answer['flag']['stored']) || empty($answer['no_picture']['stored'])) {
                $failures[] = 'somcp_create_language (a test language): expected created true with both images stored - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_language (a test language)');
                [$deleteResult, $deleted] = $currencyCall($deleteLanguage, ['id_lang' => $idTestLang]);
                if (($deleted['deleted'] ?? null) !== true) {
                    $failures[] = 'somcp_delete_language (the language somcp_create_language added): expected deleted true - ' . excerpt($deleteResult);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_language (the language somcp_create_language added)');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_language: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $left = (int) Language::getIdByIso($testLangIso, true);
        if ($left > 0) {
            $previousContext = Shop::getContext();
            Shop::setContext(Shop::CONTEXT_ALL);
            (new Language($left))->delete();
            Shop::setContext($previousContext, $previousContext === Shop::CONTEXT_ALL ? null : (int) $context->shop->id);
        }
    }
}

// The symbol of the default currency changed, then its default settings
// restored (#365): the demo currencies keep the CLDR texts (modified 0), so
// restoring them puts the shop back as it was installed. The symbol is given
// in one language, which a shop with several languages needs for a text.
if ($updateCurrency !== null && isset($currencyCall, $idDefault) && $idDefault > 0) {
    ++$calls;
    $restored = false;
    try {
        $before = $currencyCall($getCurrency, ['id_currency' => $idDefault])[1];
        $symbolCall = ['id_currency' => $idDefault, 'symbol' => 'X$',
            'languages' => [(string) Language::getIsoById((int) $context->language->id)]];
        [$result, $answer] = $currencyCall($updateCurrency, $symbolCall);
        [$againResult, $again] = $currencyCall($updateCurrency, $symbolCall);
        [$restoreResult, $restore] = $currencyCall($updateCurrency, ['id_currency' => $idDefault, 'restore_defaults' => true]);
        $restored = ($restore['changed'] ?? null) === true;
        if (($answer['changed'] ?? null) !== true || ($answer['currency']['modified'] ?? null) !== true) {
            $failures[] = 'somcp_update_currency (a symbol): expected changed true and modified true - ' . excerpt($result);
        } elseif (($again['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_currency (the same symbol again): expected changed false - ' . excerpt($againResult);
        } elseif (!$restored || ($restore['currency']['symbol'] ?? null) !== ($before['symbol'] ?? false)
            || ($restore['currency']['modified'] ?? null) !== false) {
            $failures[] = 'somcp_update_currency (restore_defaults): expected changed true and the symbol of before - ' . excerpt($restoreResult);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_currency (a symbol, then the default settings)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_currency (texts): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if (!$restored) {
            try {
                $currencyCall($updateCurrency, ['id_currency' => $idDefault, 'restore_defaults' => true]);
            } catch (Throwable $e) {
                // The failure is already recorded above.
            }
        }
    }
}

// A currency deleted (#366): the default currency is refused, a currency
// created for the test is deleted, then the same call is refused as
// unknown. The CI shop's own currencies are never deleted; the test
// currency is removed from every table in finally, the soft-deleted row
// included.
$deleteCurrency = $registry->get('somcp_delete_currency');
if ($deleteCurrency !== null && isset($currencyCall, $idDefault) && $idDefault > 0) {
    ++$calls;
    $testIso = 'ZZZ';
    try {
        [$defaultResult] = $currencyCall($deleteCurrency, ['id_currency' => $idDefault]);
        $created = new Currency();
        $created->iso_code = $testIso;
        $created->conversion_rate = 1;
        $created->precision = 2;
        $created->active = true;
        $names = [];
        $symbols = [];
        foreach (Language::getLanguages(false) as $lang) {
            $names[(int) $lang['id_lang']] = 'Somcp test currency';
            $symbols[(int) $lang['id_lang']] = 'Z';
        }
        $created->setLocalizedNames($names);
        $created->setLocalizedSymbols($symbols);
        $created->id_shop_list = [(int) $context->shop->id];
        if (!$created->add()) {
            throw new RuntimeException('the test currency could not be created');
        }
        $idTest = (int) $created->id;
        [$result, $answer] = $currencyCall($deleteCurrency, ['id_currency' => $idTest]);
        [$againResult] = $currencyCall($deleteCurrency, ['id_currency' => $idTest]);
        if (empty($defaultResult['isError']) || strpos(excerpt($defaultResult), 'PrestaShop never deletes it') === false) {
            $failures[] = 'somcp_delete_currency (the default currency): expected a refusal - ' . excerpt($defaultResult);
        } elseif (($answer['deleted'] ?? null) !== true || ($answer['currency']['iso_code'] ?? null) !== $testIso) {
            $failures[] = 'somcp_delete_currency (a test currency): expected deleted true - ' . excerpt($result);
        } elseif (empty($againResult['isError']) || strpos(excerpt($againResult), 'no currency of this shop has the identifier ' . $idTest) === false) {
            $failures[] = 'somcp_delete_currency (the same call again): expected a refusal as unknown - ' . excerpt($againResult);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_currency (a test currency)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_currency: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $ids = array_map('intval', array_column(Db::getInstance()->executeS(
            "SELECT `id_currency` FROM `" . _DB_PREFIX_ . "currency` WHERE `iso_code` = '" . pSQL($testIso) . "'"
        ) ?: [], 'id_currency'));
        if ($ids !== []) {
            foreach (['currency', 'currency_lang', 'currency_shop', 'module_currency'] as $table) {
                Db::getInstance()->delete($table, 'id_currency IN (' . implode(', ', $ids) . ')');
            }
        }
    }
}

// A currency added (#367): an official currency the CI shop does not have,
// given in lower case, is created with the names and symbols CLDR gives;
// the same call again is refused as a currency the shop already has. The
// CI shop is installed for France and its currencies are not known in
// advance, so the test is skipped when it already has CHF; the row is
// removed from every table in finally.
$createCurrency = $registry->get('somcp_create_currency');
$createIso = 'CHF';
if ($createCurrency !== null && isset($currencyCall) && (int) Db::getInstance()->getValue(
    "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "currency` WHERE `iso_code` = '" . pSQL($createIso) . "'"
) === 0) {
    ++$calls;
    try {
        [$result, $answer] = $currencyCall($createCurrency, ['iso_code' => 'chf', 'conversion_rate' => 0.95]);
        [$againResult] = $currencyCall($createCurrency, ['iso_code' => 'chf', 'conversion_rate' => 0.95]);
        if (($answer['created'] ?? null) !== true || ($answer['currency']['iso_code'] ?? null) !== $createIso
            || (string) ($answer['currency']['name'] ?? '') === '') {
            $failures[] = 'somcp_create_currency (CHF): expected created true with a name from CLDR - ' . excerpt($result);
        } elseif (empty($againResult['isError'])
            || strpos(excerpt($againResult), 'is already currency ' . (int) $answer['id_currency'] . ' of this shop') === false) {
            $failures[] = 'somcp_create_currency (the same call again): expected a refusal as already a currency of the shop - ' . excerpt($againResult);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_currency (CHF)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_currency: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $testIso = $createIso;
        $ids = array_map('intval', array_column(Db::getInstance()->executeS(
            "SELECT `id_currency` FROM `" . _DB_PREFIX_ . "currency` WHERE `iso_code` = '" . pSQL($testIso) . "'"
        ) ?: [], 'id_currency'));
        if ($ids !== []) {
            foreach (['currency', 'currency_lang', 'currency_shop', 'module_currency'] as $table) {
                Db::getInstance()->delete($table, 'id_currency IN (' . implode(', ', $ids) . ')');
            }
        }
    }
}

// An alternative currency added (#373): ZZP is no ISO 4217 code (ZZ codes
// are not assigned), checked first against CLDR so a future CLDR that knows
// it is said rather than failed on. It is created with the merchant's name
// and symbol and the 2 decimals of the form, then deleted with
// somcp_delete_currency; the row is removed from every table in finally.
$alternativeIso = 'ZZP';
if ($createCurrency !== null && isset($currencyCall) && (int) Db::getInstance()->getValue(
    "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "currency` WHERE `iso_code` = '" . pSQL($alternativeIso) . "'"
) === 0) {
    ++$calls;
    try {
        $repository = SomcpBackOffice::cldrLocaleRepository();
        $cldr = $repository !== null
            ? SomcpToolCreateCurrency::cldrLocale($repository, (int) Configuration::get('PS_LANG_DEFAULT'))
            : null;
        if ($cldr === null) {
            $failures[] = 'somcp_create_currency (alternative ZZP): CLDR could not be read on this shop';
        } elseif ($cldr->getCurrency($alternativeIso) !== null) {
            $failures[] = 'somcp_create_currency (alternative ZZP): CLDR now knows ZZP - pick another code for the test';
        } else {
            [$result, $answer] = $currencyCall($createCurrency, ['iso_code' => $alternativeIso, 'alternative' => true,
                'conversion_rate' => 10, 'name' => 'Points', 'symbol' => 'P',
                'languages' => [(string) Language::getIsoById((int) $context->language->id)]]);
            $deleted = [];
            if (($answer['created'] ?? null) === true && $deleteCurrency !== null) {
                $deleted = $currencyCall($deleteCurrency, ['id_currency' => (int) $answer['id_currency']])[1];
            }
            if (($answer['created'] ?? null) !== true || ($answer['currency']['alternative'] ?? null) !== true
                || ($answer['currency']['precision'] ?? null) !== 2 || ($answer['currency']['name'] ?? null) !== 'Points') {
                $failures[] = 'somcp_create_currency (alternative ZZP): expected created true, alternative true and 2 decimals - ' . excerpt($result);
            } elseif ($deleteCurrency !== null && ($deleted['deleted'] ?? null) !== true) {
                $failures[] = 'somcp_create_currency (alternative ZZP): somcp_delete_currency did not delete it';
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_currency (alternative ZZP)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_currency (alternative ZZP): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $ids = array_map('intval', array_column(Db::getInstance()->executeS(
            "SELECT `id_currency` FROM `" . _DB_PREFIX_ . "currency` WHERE `iso_code` = '" . pSQL($alternativeIso) . "'"
        ) ?: [], 'id_currency'));
        if ($ids !== []) {
            foreach (['currency', 'currency_lang', 'currency_shop', 'module_currency'] as $table) {
                Db::getInstance()->delete($table, 'id_currency IN (' . implode(', ', $ids) . ')');
            }
        }
    }
}

// The address format of a country changed, given back, then the same call
// again (#361): the JSON scenario cannot hold the lines France stores, which
// the localization pack of the CI shop decides. France is read first and its
// own lines are written back at the end, so the next tools find it as it was.
$updateCountry = $registry->get('somcp_update_country');
$getCountry = $registry->get('somcp_get_country');
$idFrance = (int) Country::getByIso('FR');
if ($updateCountry !== null && $getCountry !== null && $idFrance > 0) {
    $calls += 4;
    $countryContext = static function (SomcpTool $tool) use ($context, $employee): array {
        return [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ];
    };
    $countryAnswer = static function (array $result): array {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $answer = json_decode(trim($text), true);

        return is_array($answer) && empty($result['isError']) ? $answer : [];
    };
    $read = $countryAnswer(SomcpToolRegistry::run($getCountry, ['id_country' => $idFrance], $countryContext($getCountry)));
    $lines = is_array($read['address_format'] ?? null) ? $read['address_format'] : [];
    try {
        if ($lines === []) {
            $failures[] = 'somcp_get_country (France): expected the stored address format';
        } else {
            foreach ([
                'the dni line added' => [array_merge($lines, ['dni']), true],
                'the stored lines given back' => [$lines, true],
                'the same call again' => [$lines, false],
            ] as $label => [$format, $expected]) {
                $result = SomcpToolRegistry::run($updateCountry, ['id_country' => $idFrance, 'address_format' => $format], $countryContext($updateCountry));
                $answer = $countryAnswer($result);
                $stored = $answer['country']['address_format'] ?? null;
                if (($answer['changed'] ?? null) !== $expected || $stored !== $format) {
                    $failures[] = 'somcp_update_country (' . $label . '): expected changed ' . ($expected ? 'true' : 'false') . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_country (' . $label . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_country (address format): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // France keeps its own lines whatever failed above.
        if ($lines !== []) {
            $addressFormat = new AddressFormat($idFrance);
            if (Validate::isLoadedObject($addressFormat) && $addressFormat->format !== implode("\n", $lines)) {
                $addressFormat->format = implode("\n", $lines);
                $addressFormat->save();
            }
        }
    }
}

// A state deleted, then deleted again (#358): the JSON scenario cannot create
// the state it deletes, and every demo state is used by an address or a tax
// rule row, or is one the next tools may read. Made as the check of
// somcp_create_state makes it. Before that, one tax rule row is given to it
// (#362), since the localization pack of the CI shop gives none to a state
// of a country that has states: moving it to another country and deleting
// it must both be refused while the row is there.
$deleteState = $registry->get('somcp_delete_state');
if ($deleteState !== null) {
    $calls += 2;
    $state = new State();
    $state->id_country = (int) Country::getByIso('IT');
    $state->id_zone = 1;
    $state->name = 'somcp state';
    $state->iso_code = 'ZZ';
    $state->active = true;
    $idState = $state->add() ? (int) $state->id : 0;
    $stateContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $deleteState->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $idTaxGroup = (int) Db::getInstance()->getValue(
        'SELECT `id_tax_rules_group` FROM `' . _DB_PREFIX_ . 'tax_rules_group` WHERE `deleted` = 0 ORDER BY `id_tax_rules_group` ASC'
    );
    try {
        // Inserted as AdminTaxRulesGroupController does, there being no
        // object that writes one row alone without the checks under test.
        $taxRow = $idState > 0 && $idTaxGroup > 0 && Db::getInstance()->insert('tax_rule', [
            'id_tax_rules_group' => $idTaxGroup,
            'id_country' => (int) $state->id_country,
            'id_state' => $idState,
            'zipcode_from' => '0',
            'zipcode_to' => '0',
            'id_tax' => 0,
            'behavior' => 0,
            'description' => '',
        ]);
        $usedChecks = [
            'a state a tax rule row uses' => [$deleteState, ['id_state' => $idState], ['Nothing was deleted.',
                'is used by 1 tax rule rows (tax rules ' . $idTaxGroup . ') - delete them first with somcp_delete_country_rule']],
        ];
        // To the United States rather than France: a country without states
        // is refused before the rows are counted.
        $updateUsedState = $registry->get('somcp_update_state');
        if ($updateUsedState !== null) {
            $usedChecks = [
                'a state a tax rule row uses, moved to another country' => [$updateUsedState, ['id_state' => $idState, 'country' => 'US'],
                    ['0 addresses and 1 tax rule rows - a state of another country would no longer match them']],
            ] + $usedChecks;
        }
        $calls += count($usedChecks);
        foreach ($usedChecks as $label => [$tool, $arguments, $needles]) {
            $result = SomcpToolRegistry::run($tool, $arguments, ['scopes' => implode(' ', $tool->getRequiredScopes())] + $stateContext);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            $name = $tool === $deleteState ? 'somcp_delete_state' : 'somcp_update_state';
            if (!$taxRow || empty($result['isError']) || $missing !== []) {
                $failures[] = $name . ' (' . $label . '): expected ' . implode(', ', $missing ?: [$taxRow ? 'an error' : 'a tax rule row to test with']) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', $name . ' (' . $label . ', refused)');
            }
        }
        Db::getInstance()->delete('tax_rule', '`id_state` = ' . (int) $idState);

        foreach ([
            'a state no address uses' => [false, ['"deleted": true', '"iso_code": "ZZ"']],
            'the same state again' => [true, ['Nothing was deleted.', 'no state of this shop has the identifier']],
        ] as $label => [$error, $needles]) {
            $result = SomcpToolRegistry::run($deleteState, ['id_state' => $idState], $stateContext);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            if ($idState === 0 || !empty($result['isError']) !== $error || $missing !== []) {
                $failures[] = 'somcp_delete_state (' . $label . '): expected ' . implode(', ', $missing ?: [$error ? 'an error' : 'no error']) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_state (' . $label . ')');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_state: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idState > 0) {
            Db::getInstance()->delete('tax_rule', '`id_state` = ' . (int) $idState);
            $left = new State($idState);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A country enabled, the same call again, then put back (#360): the JSON
// scenario only covers the refusals, since a change it made would stay for
// the tools read after it. Afghanistan is disabled on a fresh install, in a
// zone no demo carrier serves and with no payment module offered to it, so
// both warnings are due; it is put back as it was whatever happens.
$updateCountry = $registry->get('somcp_update_country');
$idAfghanistan = (int) Country::getByIso('AF');
if ($updateCountry !== null && $idAfghanistan > 0) {
    $calls += 3;
    $before = new Country($idAfghanistan);
    $wasActive = (bool) $before->active;
    $wasLabel = (bool) $before->display_tax_label;
    $countryContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $updateCountry->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $change = ['id_country' => $idAfghanistan, 'active' => true, 'display_tax_label' => false];
    try {
        foreach ([
            'a country enabled' => [$change, ['"changed": true', '"field": "active"', '"field": "display_tax_label"', 'No payment module is offered to ', 'No carrier serves zone ']],
            'the same call again' => [$change, ['"changed": false', 'The country already holds every value given.']],
            'put back' => [['id_country' => $idAfghanistan, 'active' => $wasActive, 'display_tax_label' => $wasLabel], ['"changed": true']],
        ] as $label => [$arguments, $needles]) {
            $result = SomcpToolRegistry::run($updateCountry, $arguments, $countryContext);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            // Active before the tax label, the order of the form.
            if ($label === 'a country enabled' && strpos($text, '"field": "active"') > strpos($text, '"field": "display_tax_label"')) {
                $missing[] = 'active before display_tax_label in changes';
            }
            if (!empty($result['isError']) || $missing !== []) {
                $failures[] = 'somcp_update_country (' . $label . '): expected ' . implode(', ', $missing) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_country (' . $label . ')');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_country: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $left = new Country($idAfghanistan);
        if ((bool) $left->active !== $wasActive || (bool) $left->display_tax_label !== $wasLabel) {
            $left->active = $wasActive;
            $left->display_tax_label = $wasLabel;
            $left->update();
        }
    }
}

// The filters and sorts of the list on Priority, Quantity and Expiration date
// (#437), on two rules created here for that alone and deleted whatever
// happens: the demo data holds no rule they could be read from. The name
// keeps the rules of the shop out of the counts.
$listRules = $registry->get('somcp_list_cart_rules');
if ($listRules !== null) {
    $calls += 8;
    $listContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $listRules->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $listed = [];
    try {
        foreach ([
            'A' => [3, 0, '2031-03-15 23:59:59'],
            'B' => [4, 7, '2032-06-20 23:59:59'],
        ] as $letter => [$priority, $quantity, $dateTo]) {
            $rule = new CartRule();
            foreach (Language::getIDs(false) as $idLanguage) {
                $rule->name[(int) $idLanguage] = 'Somcp list filter ' . $letter;
            }
            $rule->priority = $priority;
            $rule->quantity = $quantity;
            $rule->quantity_per_user = 1;
            $rule->date_from = '2026-01-01 00:00:00';
            $rule->date_to = $dateTo;
            $rule->free_shipping = true;
            $rule->active = true;
            if (!$rule->add()) {
                throw new RuntimeException('rule ' . $letter . ' could not be created');
            }
            $listed[$letter] = (int) $rule->id;
        }
        $first = static function (string $text): int {
            return preg_match('/"id_cart_rule": (\d+)/', $text, $m) ? (int) $m[1] : 0;
        };
        foreach ([
            'priority' => [['priority' => 3], 1, $listed['A']],
            'no use left' => [['quantity_max' => 0], 1, $listed['A']],
            'uses left from 5' => [['quantity_min' => 5], 1, $listed['B']],
            'expiring from a day' => [['expiration_date_from' => '2032-01-01'], 1, $listed['B']],
            'expiring up to the day itself' => [['expiration_date_to' => '2031-03-15'], 1, $listed['A']],
            'priority_asc' => [['sort' => 'priority_asc'], 2, $listed['A']],
            'priority_desc' => [['sort' => 'priority_desc'], 2, $listed['B']],
            'expiration_date_asc' => [['sort' => 'expiration_date_asc'], 2, $listed['A']],
        ] as $label => [$filters, $count, $idFirst]) {
            $result = SomcpToolRegistry::run($listRules, ['name' => 'Somcp list filter'] + $filters, $listContext);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '');
            }
            if (!empty($result['isError']) || strpos($text, '"total_count": ' . $count) === false || $first($text) !== $idFirst) {
                $failures[] = 'somcp_list_cart_rules (' . $label . '): expected ' . $count . ' rule(s), ' . $idFirst
                    . ' first - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_list_cart_rules (' . $label . ')');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_list_cart_rules (filters): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($listed as $idListed) {
            $left = new CartRule($idListed);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A cart rule deleted (#466): created for that alone, deleted with the tool,
// then read as unknown; PS_CART_RULE_FEATURE_ACTIVE must be what the active
// rules left say, with the warning when it went off. The demo rule
// is never touched, and the finally deletes the rule and puts the key back
// whatever happens.
$deleteRule = $registry->get('somcp_delete_cart_rule');
$createForDelete = $registry->get('somcp_create_cart_rule');
$getForDelete = $registry->get('somcp_get_cart_rule');
if ($deleteRule !== null && $createForDelete !== null && $getForDelete !== null) {
    $calls += 1;
    $deleteContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge(
            $deleteRule->getRequiredScopes(),
            $createForDelete->getRequiredScopes(),
            $getForDelete->getRequiredScopes()
        ))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $deleteText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $featureBefore = (string) Configuration::getGlobalValue('PS_CART_RULE_FEATURE_ACTIVE');
    $idDeleted = 0;
    try {
        $created = SomcpToolRegistry::run($createForDelete, [
            'languages' => ['en'],
            'name' => ['en' => 'Somcp deleted'],
            'code' => 'SOMCPDELETE',
            'free_shipping' => true,
        ], $deleteContext);
        $idDeleted = (int) (json_decode(trim($deleteText($created)), true)['id_cart_rule'] ?? 0);
        $featureOn = (bool) Configuration::getGlobalValue('PS_CART_RULE_FEATURE_ACTIVE');
        $deleted = $idDeleted > 0 ? SomcpToolRegistry::run($deleteRule, ['id_cart_rule' => $idDeleted], $deleteContext) : $created;
        $text = $deleteText($deleted);
        $read = $idDeleted > 0 ? SomcpToolRegistry::run($getForDelete, ['id_cart_rule' => $idDeleted], $deleteContext) : [];
        // The core sets the key again from the active rules left, so it is
        // compared with what they say rather than with its value before: a
        // creation turns it on even for a rule created off.
        $featureAfter = (bool) Configuration::getGlobalValue('PS_CART_RULE_FEATURE_ACTIVE');
        $featureExpected = (bool) CartRule::isCurrentlyUsed('cart_rule', true);
        $missing = array_filter(['"deleted": true', '"id_cart_rule": ' . $idDeleted, '"name": {', 'Somcp deleted', '"code": "SOMCPDELETE"'], static function (string $needle) use ($text): bool {
            return strpos($text, $needle) === false;
        });
        if ($idDeleted <= 0 || !empty($deleted['isError']) || $missing !== []
            || empty($read['isError']) || strpos($deleteText($read), 'no cart rule of this shop has the identifier ' . $idDeleted) === false
            || $featureAfter !== $featureExpected
            || (strpos($text, 'No cart rule is active any more') !== false) !== ($featureOn && !$featureExpected)) {
            $failures[] = 'somcp_delete_cart_rule (a rule created, deleted, then unknown): unexpected - '
                . json_encode([excerpt($deleted), $missing, excerpt($read), $featureAfter, $featureExpected]);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_cart_rule (a rule created, deleted, then unknown)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_cart_rule: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idDeleted > 0) {
            $left = new CartRule($idDeleted);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
        if ((string) Configuration::getGlobalValue('PS_CART_RULE_FEATURE_ACTIVE') !== $featureBefore) {
            Configuration::updateGlobalValue('PS_CART_RULE_FEATURE_ACTIVE', $featureBefore);
        }
    }
}

// A shop page added (#471): the first module page of addable_pages that is
// not one of somcp, first with a Rewritten URL the form refuses, then with
// one in every active language; listed afterwards and no longer offered. The
// finally removes it whatever happens, so the demo pages stay as they were.
$createMeta = $registry->get('somcp_create_meta_page');
$listMetaPages = $registry->get('somcp_list_meta_pages');
if ($createMeta !== null && $listMetaPages !== null) {
    $calls += 3;
    $addContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge($createMeta->getRequiredScopes(), $listMetaPages->getRequiredScopes()))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $addText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $idMetaAdded = 0;
    $addPage = '';
    try {
        $before = json_decode(trim($addText(SomcpToolRegistry::run($listMetaPages, [], $addContext))), true);
        foreach (is_array($before['addable_pages'] ?? null) ? $before['addable_pages'] : [] as $candidate) {
            $value = (string) ($candidate['page'] ?? '');
            if (strpos($value, 'module-') === 0 && strpos($value, 'module-somcp-') !== 0) {
                $addPage = $value;
                break;
            }
        }
        if ($addPage === '') {
            $failures[] = 'somcp_create_meta_page: no module page in addable_pages of somcp_list_meta_pages';
        } else {
            $isos = [];
            foreach (Language::getLanguages(true, (int) $context->shop->id) as $language) {
                $isos[] = Tools::strtolower((string) $language['iso_code']);
            }
            $bad = SomcpToolRegistry::run($createMeta, ['page' => $addPage, 'link_rewrite' => array_fill_keys($isos, 'a b')], $addContext);
            $badText = $addText($bad);
            if (empty($bad['isError']) || strpos($badText, '"Only letters and hyphens are allowed."') === false
                || (int) Db::getInstance()->getValue('SELECT `id_meta` FROM `' . _DB_PREFIX_ . 'meta` WHERE `page` = \'' . pSQL($addPage) . '\'') > 0) {
                $failures[] = 'somcp_create_meta_page (a Rewritten URL with a space, refused, nothing created): unexpected - ' . excerpt($bad);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_meta_page (a Rewritten URL with a space, refused, nothing created)');
            }
            $created = SomcpToolRegistry::run($createMeta, ['page' => $addPage, 'link_rewrite' => array_fill_keys($isos, 'somcp-test-page')], $addContext);
            $answer = json_decode(trim($addText($created)), true);
            $idMetaAdded = (int) ($answer['id_meta'] ?? 0);
            $after = json_decode(trim($addText(SomcpToolRegistry::run($listMetaPages, [], $addContext))), true);
            $listedIds = array_map('intval', array_column(is_array($after['pages'] ?? null) ? $after['pages'] : [], 'id_meta'));
            $offered = array_column(is_array($after['addable_pages'] ?? null) ? $after['addable_pages'] : [], 'page');
            if (!empty($created['isError']) || ($answer['created'] ?? null) !== true || $idMetaAdded <= 0
                || ($answer['page'] ?? null) !== $addPage || ($answer['link_rewrite'] ?? null) !== 'somcp-test-page'
                || !in_array($idMetaAdded, $listedIds, true) || in_array($addPage, $offered, true)) {
                $failures[] = 'somcp_create_meta_page (a module page added, then listed and no longer offered): unexpected - '
                    . json_encode([excerpt($created), $addPage]);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_meta_page (a module page added, then listed and no longer offered)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_meta_page: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Found by its name as well: an answer that lost the identifier must
        // not leave the page behind.
        if ($idMetaAdded <= 0 && $addPage !== '') {
            $idMetaAdded = (int) Db::getInstance()->getValue('SELECT `id_meta` FROM `' . _DB_PREFIX_ . 'meta` WHERE `page` = \'' . pSQL($addPage) . '\'');
        }
        if ($idMetaAdded > 0) {
            $added = new Meta($idMetaAdded);
            if (Validate::isLoadedObject($added)) {
                $added->delete();
            }
        }
    }
}

// A shop page deleted (#470): a page made for that alone, for a module front
// controller that has none and is never one of somcp, with a Rewritten URL in
// every language; deleted with the tool, then gone from somcp_list_meta_pages.
// The demo pages are never deleted, and the finally removes the page whatever
// happens.
$deleteMeta = $registry->get('somcp_delete_meta_page');
$listMeta = $registry->get('somcp_list_meta_pages');
if ($deleteMeta !== null && $listMeta !== null) {
    $calls += 2;
    $metaContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge($deleteMeta->getRequiredScopes(), $listMeta->getRequiredScopes()))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $metaText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $idMetaMade = 0;
    try {
        $free = '';
        foreach (Meta::getPages(true) as $candidate) {
            if (strpos((string) $candidate, 'module-') === 0 && strpos((string) $candidate, 'module-somcp-') !== 0) {
                $free = (string) $candidate;
                break;
            }
        }
        if ($free === '') {
            $failures[] = 'somcp_delete_meta_page: no module page without its row to create one';
        } else {
            $made = new Meta();
            $made->page = $free;
            // An unsigned integer in the definition of Meta on 8 and 9: a
            // boolean fails its isUnsignedInt check on add().
            $made->configurable = 1;
            $made->url_rewrite = [];
            foreach (Language::getLanguages(false) as $language) {
                $made->url_rewrite[(int) $language['id_lang']] = 'somcp-test-page';
            }
            $made->add();
            $idMetaMade = (int) $made->id;
            $deleted = $idMetaMade > 0 ? SomcpToolRegistry::run($deleteMeta, ['id_meta' => $idMetaMade], $metaContext) : [];
            $text = $metaText($deleted);
            $listed = $metaText(SomcpToolRegistry::run($listMeta, [], $metaContext));
            $answer = json_decode(trim($text), true);
            $listedPages = json_decode(trim($listed), true)['pages'] ?? null;
            $isos = array_keys(is_array($answer['texts'] ?? null) ? $answer['texts'] : []);
            if ($idMetaMade <= 0 || !empty($deleted['isError']) || ($answer['deleted'] ?? null) !== true
                || ($answer['id_meta'] ?? null) !== $idMetaMade || ($answer['page'] ?? null) !== $free
                || $isos === [] || ($answer['texts'][$isos[0]]['link_rewrite'] ?? null) !== 'somcp-test-page'
                || !is_array($listedPages) || in_array($idMetaMade, array_map('intval', array_column($listedPages, 'id_meta')), true)
                || Validate::isLoadedObject(new Meta($idMetaMade))) {
                $failures[] = 'somcp_delete_meta_page (a page made for a module, deleted, then gone from the list): unexpected - '
                    . json_encode([excerpt($deleted), $free]);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_meta_page (a page made for a module, deleted, then gone from the list)');
                $idMetaMade = 0;
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_meta_page: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idMetaMade > 0) {
            $left = new Meta($idMetaMade);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A search engine added (#473), then read back with the Server filter of
// somcp_list_search_engines, then its GET variable changed and the row given
// back as answered (#474), then deleted and asked for again (#479). The JSON
// scenarios only cover the refusals and the calls that change nothing, since a
// row left behind would change the 38 rows the list reads; the finally
// removes it whatever happens, found by its server if the answer lost it.
$createEngine = $registry->get('somcp_create_search_engine');
$updateEngine = $registry->get('somcp_update_search_engine');
$deleteEngine = $registry->get('somcp_delete_search_engine');
$listEngines = $registry->get('somcp_list_search_engines');
if ($createEngine !== null && $updateEngine !== null && $deleteEngine !== null && $listEngines !== null) {
    $calls += 5;
    $engineContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge($createEngine->getRequiredScopes(), $updateEngine->getRequiredScopes(), $deleteEngine->getRequiredScopes(), $listEngines->getRequiredScopes()))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $engineText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $idEngineAdded = 0;
    try {
        $created = SomcpToolRegistry::run($createEngine, ['server' => 'somcp-test-engine', 'get_variable' => 'q'], $engineContext);
        $answer = json_decode(trim($engineText($created)), true);
        $idEngineAdded = (int) ($answer['id_search_engine'] ?? 0);
        $listed = json_decode(trim($engineText(SomcpToolRegistry::run($listEngines, ['server' => 'somcp-test-engine'], $engineContext))), true);
        $rows = is_array($listed['search_engines'] ?? null) ? $listed['search_engines'] : [];
        $expected = ['id_search_engine' => $idEngineAdded, 'server' => 'somcp-test-engine', 'get_variable' => 'q'];
        if (!empty($created['isError']) || ($answer['created'] ?? null) !== true || $idEngineAdded <= 0
            || ($answer['search_engine'] ?? null) !== $expected || $rows !== [$expected]) {
            $failures[] = 'somcp_create_search_engine (a search engine added, then listed as answered): unexpected - '
                . excerpt($created);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_search_engine (a search engine added, then listed as answered)');
        }
        if ($idEngineAdded > 0) {
            $changed = SomcpToolRegistry::run($updateEngine, ['id_search_engine' => $idEngineAdded, 'get_variable' => 'query'], $engineContext);
            $change = json_decode(trim($engineText($changed)), true);
            $after = ['id_search_engine' => $idEngineAdded, 'server' => 'somcp-test-engine', 'get_variable' => 'query'];
            if (!empty($changed['isError']) || ($change['changed'] ?? null) !== true
                || ($change['fields'] ?? null) !== ['get_variable'] || ($change['search_engine'] ?? null) !== $after
                || array_key_exists('warning', $change)) {
                $failures[] = 'somcp_update_search_engine (the GET variable of a row changed): unexpected - ' . excerpt($changed);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_search_engine (the GET variable of a row changed)');
            }
            $same = SomcpToolRegistry::run($updateEngine, $after, $engineContext);
            $again = json_decode(trim($engineText($same)), true);
            if (!empty($same['isError']) || ($again['changed'] ?? null) !== false || ($again['search_engine'] ?? null) !== $after) {
                $failures[] = 'somcp_update_search_engine (the row given back as answered changes nothing): unexpected - ' . excerpt($same);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_search_engine (the row given back as answered changes nothing)');
            }
            $deleted = SomcpToolRegistry::run($deleteEngine, ['id_search_engine' => $idEngineAdded], $engineContext);
            $removal = json_decode(trim($engineText($deleted)), true);
            $left = json_decode(trim($engineText(SomcpToolRegistry::run($listEngines, ['server' => 'somcp-test-engine'], $engineContext))), true);
            if (!empty($deleted['isError']) || ($removal['deleted'] ?? null) !== true
                || ($removal['id_search_engine'] ?? null) !== $idEngineAdded || ($removal['search_engine'] ?? null) !== $after
                || strpos((string) ($removal['warning'] ?? ''), 'Visitors sent by somcp-test-engine are no longer told apart') !== 0
                || ($left['search_engines'] ?? null) !== []) {
                $failures[] = 'somcp_delete_search_engine (a row deleted, then no longer listed): unexpected - ' . excerpt($deleted);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_search_engine (a row deleted, then no longer listed)');
            }
            $twice = SomcpToolRegistry::run($deleteEngine, ['id_search_engine' => $idEngineAdded], $engineContext);
            if (empty($twice['isError']) || strpos($engineText($twice), 'no search engine of this shop has the identifier ' . $idEngineAdded) === false) {
                $failures[] = 'somcp_delete_search_engine (a row deleted twice is unknown the second time): unexpected - ' . excerpt($twice);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_search_engine (a row deleted twice is unknown the second time)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_search_engine: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idEngineAdded <= 0) {
            $idEngineAdded = (int) Db::getInstance()->getValue('SELECT `id_search_engine` FROM `' . _DB_PREFIX_ . 'search_engine` WHERE `server` = \'somcp-test-engine\'');
        }
        if ($idEngineAdded > 0) {
            $added = new SearchEngine($idEngineAdded);
            if (Validate::isLoadedObject($added)) {
                $added->delete();
            }
        }
    }
}

// The route of the suppliers changed, read back customized, then given its
// default back (#480). The JSON scenario only covers the refusals and the call
// that changes nothing, since a pattern left behind would move the supplier
// addresses the tools after it read; the finally puts the default back
// whatever happens.
$updateSchema = $registry->get('somcp_update_url_schema');
$getSeo = $registry->get('somcp_get_seo_settings');
if ($updateSchema !== null && $getSeo !== null) {
    $calls += 2;
    $schemaContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge($updateSchema->getRequiredScopes(), $getSeo->getRequiredScopes()))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $schemaText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $seoBefore = json_decode(trim($schemaText(SomcpToolRegistry::run($getSeo, [], $schemaContext))), true);
    $supplierDefault = (string) ($seoBefore['routes']['supplier']['pattern'] ?? '');
    try {
        $moved = SomcpToolRegistry::run($updateSchema, ['routes' => ['supplier' => ['pattern' => 'suppliers/{id}-{rewrite}']]], $schemaContext);
        $move = json_decode(trim($schemaText($moved)), true);
        $seoAfter = json_decode(trim($schemaText(SomcpToolRegistry::run($getSeo, [], $schemaContext))), true);
        $expected = ['pattern' => 'suppliers/{id}-{rewrite}', 'customized' => true];
        if (!empty($moved['isError']) || ($move['changed'] ?? null) !== true
            || ($move['changes'] ?? null) !== [['route' => 'supplier', 'old' => $supplierDefault, 'new' => 'suppliers/{id}-{rewrite}']]
            || ($move['routes']['supplier'] ?? null) !== $expected || ($seoAfter['routes']['supplier'] ?? null) !== $expected
            || strpos((string) ($move['warning'] ?? ''), 'The addresses of all suppliers change') !== 0) {
            $failures[] = 'somcp_update_url_schema (the route of the suppliers changed, then read customized): unexpected - ' . excerpt($moved);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_url_schema (the route of the suppliers changed, then read customized)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_url_schema: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $back = SomcpToolRegistry::run($updateSchema, ['routes' => ['supplier' => ['pattern' => $supplierDefault]]], $schemaContext);
        $restored = json_decode(trim($schemaText($back)), true);
        if (!empty($back['isError']) || ($restored['routes']['supplier'] ?? null) !== ['pattern' => $supplierDefault, 'customized' => false]
            || (string) Configuration::get('PS_ROUTE_supplier_rule', null, null, (int) $context->shop->id) !== '') {
            $failures[] = 'somcp_update_url_schema (the default pattern given back restores the default): unexpected - ' . excerpt($back);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_url_schema (the default pattern given back restores the default)');
        }
    }
}

// Display attributes in the product meta title switched, read back, then the
// first read given back whole (#481). The JSON scenario only covers the
// refusals and the call that changes nothing, since the demo values differ
// between versions; the finally gives the first read back whatever happens.
$updateSeo = $registry->get('somcp_update_seo_settings');
$readSeo = $registry->get('somcp_get_seo_settings');
if ($updateSeo !== null && $readSeo !== null) {
    $calls += 2;
    $seoContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge($updateSeo->getRequiredScopes(), $readSeo->getRequiredScopes()))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $seoText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $firstRead = json_decode(trim($seoText(SomcpToolRegistry::run($readSeo, [], $seoContext))), true);
    $firstRead = is_array($firstRead) ? $firstRead : [];
    $wasShown = ($firstRead['product_attributes_in_title'] ?? null) === true;
    $switched = false;
    try {
        $toggled = SomcpToolRegistry::run($updateSeo, ['product_attributes_in_title' => !$wasShown], $seoContext);
        $toggle = json_decode(trim($seoText($toggled)), true);
        $switched = ($toggle['changed'] ?? null) === true;
        $secondRead = json_decode(trim($seoText(SomcpToolRegistry::run($readSeo, [], $seoContext))), true);
        if (!empty($toggled['isError']) || !$switched
            || ($toggle['changes'] ?? null) !== [['field' => 'product_attributes_in_title', 'old' => $wasShown, 'new' => !$wasShown]]
            || ($toggle['settings']['product_attributes_in_title'] ?? null) !== !$wasShown
            || ($secondRead['product_attributes_in_title'] ?? null) !== !$wasShown
            || strpos((string) ($toggle['warning'] ?? ''), 'The meta title of a product page with a combination now') !== 0) {
            $failures[] = 'somcp_update_seo_settings (the attributes in the product meta title switched, then read back): unexpected - ' . excerpt($toggled);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_seo_settings (the attributes in the product meta title switched, then read back)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_seo_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($firstRead !== []) {
            $back = SomcpToolRegistry::run($updateSeo, $firstRead, $seoContext);
            $restored = json_decode(trim($seoText($back)), true);
            if (!empty($back['isError']) || ($restored['changed'] ?? null) !== $switched
                || ($restored['settings']['product_attributes_in_title'] ?? null) !== $wasShown) {
                $failures[] = 'somcp_update_seo_settings (the first read given back whole puts it back): unexpected - ' . excerpt($back);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_seo_settings (the first read given back whole puts it back)');
            }
        }
    }
}

// A customer group restriction set on a cart rule, read back, then lifted
// (#406), and the same for Product selection (#433): the JSON scenario only
// covers the refusals, since a restriction left on a demo rule would change
// what the tools after it read. The rule is created here for that alone and
// deleted whatever happens. The category 2 is Home on every demo shop.
$createRule = $registry->get('somcp_create_cart_rule');
$updateRule = $registry->get('somcp_update_cart_rule');
$getRule = $registry->get('somcp_get_cart_rule');
if ($createRule !== null && $updateRule !== null && $getRule !== null) {
    $calls += 10;
    $ruleContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_unique(array_merge(
            $createRule->getRequiredScopes(),
            $updateRule->getRequiredScopes(),
            $getRule->getRequiredScopes()
        ))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $idRule = 0;
    $answer = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    try {
        $created = SomcpToolRegistry::run($createRule, [
            'languages' => ['en'],
            'name' => ['en' => 'Somcp group restriction'],
            'code' => 'SOMCPGROUP',
            'free_shipping' => true,
        ], $ruleContext);
        $decoded = json_decode(trim($answer($created)), true);
        $idRule = (int) ($decoded['id_cart_rule'] ?? 0);
        if (!empty($created['isError']) || $idRule <= 0) {
            $failures[] = 'somcp_update_cart_rule (restrictions): the rule could not be created - ' . excerpt($created);
        } else {
            foreach ([
                'group set' => [$updateRule, ['id_cart_rule' => $idRule, 'restrictions' => ['group' => [['id_group' => 3]]]], ['"changed": true', '"field": "restrictions.group"', '"new": [']],
                'group read back' => [$getRule, ['id_cart_rule' => $idRule], ['"group": [', '"id_group": 3']],
                'group lifted' => [$updateRule, ['id_cart_rule' => $idRule, 'restrictions' => ['group' => null]], ['"changed": true', '"field": "restrictions.group"', '"new": null']],
                'nothing left' => [$getRule, ['id_cart_rule' => $idRule], ['"group": null']],
                'product selection set' => [$updateRule, ['id_cart_rule' => $idRule, 'restrictions' => ['product' => [['quantity' => 2, 'rules' => [['type' => 'categories', 'values' => [['id_category' => 2]]]]]]]], ['"changed": true', '"field": "restrictions.product"']],
                'product selection read back' => [$getRule, ['id_cart_rule' => $idRule], ['"product": [', '"quantity": 2', '"type": "categories"', '"id_category": 2']],
                'product selection given back' => [$updateRule, ['id_cart_rule' => $idRule, 'restrictions' => ['product' => [['quantity' => 2, 'rules' => [['type' => 'categories', 'values' => [['id_category' => 2, 'name' => 'Home']]]]]]]], ['"changed": false']],
                'product selection lifted' => [$updateRule, ['id_cart_rule' => $idRule, 'restrictions' => ['product' => null]], ['"changed": true', '"field": "restrictions.product"', '"new": null']],
                'no product selection left' => [$getRule, ['id_cart_rule' => $idRule], ['"product": null']],
            ] as $label => [$tool, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($tool, $arguments, $ruleContext);
                $text = $answer($result);
                $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                }));
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_cart_rule (' . $label . '): expected ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_cart_rule (' . $label . ')');
                }
            }
            // Lifted as afterUpdate() clears it: no row of the three tables
            // is left behind for the rule.
            $rows = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule_group` g
                 LEFT JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule` r ON r.`id_product_rule_group` = g.`id_product_rule_group`
                 WHERE g.`id_cart_rule` = ' . $idRule
            ) + (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule` r
                 LEFT JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule_group` g ON g.`id_product_rule_group` = r.`id_product_rule_group`
                 WHERE g.`id_product_rule_group` IS NULL'
            ) + (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule_value` v
                 LEFT JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule` r ON r.`id_product_rule` = v.`id_product_rule`
                 WHERE r.`id_product_rule` IS NULL'
            );
            if ($rows !== 0) {
                $failures[] = 'somcp_update_cart_rule (product selection lifted): ' . $rows . ' row(s) left in the product rule tables';
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_cart_rule (product selection lifted, no row left)');
            }

            // A group of quantity 0, as the form saves it with no check
            // (#436): given back as read it changes nothing, given with 1 it
            // is written. Inserted as afterAdd() inserts a group.
            $calls += 2;
            $db = Db::getInstance();
            $db->insert('cart_rule_product_rule_group', ['id_cart_rule' => $idRule, 'quantity' => 0]);
            $idZeroGroup = (int) $db->Insert_ID();
            $db->insert('cart_rule_product_rule', ['id_product_rule_group' => $idZeroGroup, 'type' => 'categories']);
            $db->insert('cart_rule_product_rule_value', ['id_product_rule' => (int) $db->Insert_ID(), 'id_item' => 2]);
            $db->update('cart_rule', ['product_restriction' => 1], '`id_cart_rule` = ' . $idRule);
            // The rule was loaded by the calls above, and the core keeps that
            // copy for the rest of the process with the box still unchecked. A
            // real call runs in a request of its own, so the copy is dropped
            // here for the tool to read the rule as stored.
            Cache::clean('objectmodel_CartRule_' . $idRule . '_*');
            // somcp_get_cart_rule answers the rule under cart_rule.
            $read = json_decode(trim($answer(SomcpToolRegistry::run($getRule, ['id_cart_rule' => $idRule], $ruleContext))), true);
            $readSelection = $read['cart_rule']['restrictions']['product'] ?? null;
            $raised = is_array($readSelection) ? $readSelection : [];
            foreach ($raised as $g => $group) {
                $raised[$g]['quantity'] = 1;
            }
            foreach ([
                'quantity 0 given back' => [['product' => $readSelection], ['"changed": false']],
                'quantity 0 raised to 1' => [['product' => $raised], ['"changed": true', '"field": "restrictions.product"']],
            ] as $label => [$restrictions, $needles]) {
                $result = SomcpToolRegistry::run($updateRule, ['id_cart_rule' => $idRule, 'restrictions' => $restrictions], $ruleContext);
                $text = $answer($result);
                $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                }));
                if (!is_array($readSelection) || !empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_cart_rule (' . $label . '): expected ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_cart_rule (' . $label . ')');
                }
            }
            $stored = (int) $db->getValue('SELECT MIN(`quantity`) FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule_group` WHERE `id_cart_rule` = ' . $idRule);
            if ($stored !== 1) {
                $failures[] = 'somcp_update_cart_rule (quantity 0 raised to 1): the group holds ' . $stored;
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_cart_rule (restrictions): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idRule > 0) {
            // The group written straight above goes with its rows, whatever
            // the update left of it.
            $db = Db::getInstance();
            $db->delete('cart_rule_product_rule_group', '`id_cart_rule` = ' . $idRule);
            $db->delete('cart_rule_product_rule', '`id_product_rule_group` NOT IN '
                . '(SELECT `id_product_rule_group` FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule_group`)');
            $db->delete('cart_rule_product_rule_value', '`id_product_rule` NOT IN '
                . '(SELECT `id_product_rule` FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule`)');
            $left = new CartRule($idRule);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }

    // Compatibility with other cart rules (#417, #418), on rules created here:
    // checking the box restricts every other rule left unrestricted, as the
    // back office does, so the flags and pairs of the rules already in the
    // shop are put back whatever happens.
    $calls += 5;
    $db = Db::getInstance();
    $flags = $db->executeS('SELECT `id_cart_rule`, `cart_rule_restriction` FROM `' . _DB_PREFIX_ . 'cart_rule`') ?: [];
    $pairs = $db->executeS('SELECT `id_cart_rule_1`, `id_cart_rule_2` FROM `' . _DB_PREFIX_ . 'cart_rule_combination`') ?: [];
    $made = [];
    try {
        foreach (['SOMCPMIXA', 'SOMCPMIXB'] as $code) {
            $created = SomcpToolRegistry::run($createRule, [
                'languages' => ['en'],
                'name' => ['en' => 'Somcp ' . $code],
                'code' => $code,
                'free_shipping' => true,
            ], $ruleContext);
            $decoded = json_decode(trim($answer($created)), true);
            if (!empty($created['isError']) || (int) ($decoded['id_cart_rule'] ?? 0) <= 0) {
                throw new RuntimeException('the rule ' . $code . ' could not be created - ' . excerpt($created));
            }
            $made[] = (int) $decoded['id_cart_rule'];
        }
        [$idA, $idB] = $made;
        foreach ([
            'combinable rule set' => [$updateRule, ['id_cart_rule' => $idA, 'restrictions' => ['cart_rule' => [['id_cart_rule' => $idB]]]], ['"changed": true', '"field": "restrictions.cart_rule"']],
            'combinable rule read back' => [$getRule, ['id_cart_rule' => $idA], ['"cart_rule": [', '"id_cart_rule": ' . $idB]],
            'combines with none' => [$updateRule, ['id_cart_rule' => $idA, 'restrictions' => ['cart_rule' => []]], ['"changed": true', 'can no longer be combined with this one', (string) $idB]],
            'combines with all' => [$updateRule, ['id_cart_rule' => $idA, 'restrictions' => ['cart_rule' => null]], ['"changed": true', '"new": null']],
            'back on the list of the other' => [$getRule, ['id_cart_rule' => $idB], ['"id_cart_rule": ' . $idA]],
        ] as $label => [$tool, $arguments, $needles]) {
            $result = SomcpToolRegistry::run($tool, $arguments, $ruleContext);
            $text = $answer($result);
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            if (!empty($result['isError']) || $missing !== []) {
                $failures[] = 'somcp_update_cart_rule (' . $label . '): expected ' . implode(', ', $missing) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_cart_rule (' . $label . ')');
            }
        }

        // The same box given to the creation (#418): C combines with none,
        // which restricts A, left unrestricted above; D, created without the
        // box, joins the list of C, as a rule saved on screen would.
        $calls += 3;
        $ids = [];
        foreach ([
            'C' => [['cart_rule' => []], ['"created": true', 'can no longer be combined with this one', (string) $idA]],
            'D' => [[], ['"created": true']],
        ] as $letter => [$restrictions, $needles]) {
            $arguments = ['languages' => ['en'], 'name' => ['en' => 'Somcp mix ' . $letter], 'code' => 'SOMCPMIX' . $letter, 'free_shipping' => true];
            if ($restrictions !== []) {
                $arguments['restrictions'] = $restrictions;
            }
            $result = SomcpToolRegistry::run($createRule, $arguments, $ruleContext);
            $text = $answer($result);
            $decoded = json_decode(trim($text), true);
            if ((int) ($decoded['id_cart_rule'] ?? 0) > 0) {
                $made[] = $ids[$letter] = (int) $decoded['id_cart_rule'];
            }
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            if (!empty($result['isError']) || $missing !== []) {
                $failures[] = 'somcp_create_cart_rule (compatibility ' . $letter . '): expected ' . implode(', ', $missing) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_cart_rule (compatibility ' . $letter . ')');
            }
        }
        if (isset($ids['C'], $ids['D'])) {
            $result = SomcpToolRegistry::run($getRule, ['id_cart_rule' => $ids['C']], $ruleContext);
            if (!empty($result['isError']) || strpos($answer($result), '"id_cart_rule": ' . $ids['D']) === false) {
                $failures[] = 'somcp_create_cart_rule (new rule on the list of C): expected ' . $ids['D'] . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_cart_rule (new rule on the list of C)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_cart_rule (compatibility): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($made as $idMade) {
            $left = new CartRule($idMade);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
        $db->delete('cart_rule_combination');
        if ($pairs !== []) {
            $db->insert('cart_rule_combination', $pairs);
        }
        foreach ($flags as $flag) {
            $db->update('cart_rule', ['cart_rule_restriction' => (int) $flag['cart_rule_restriction']], '`id_cart_rule` = ' . (int) $flag['id_cart_rule']);
        }
    }

    // The same restriction given to the creation (#407): written with the
    // rule, read back, and the rule deleted whatever happens.
    $calls += 2;
    $idRule = 0;
    try {
        $created = SomcpToolRegistry::run($createRule, [
            'languages' => ['en'],
            'name' => ['en' => 'Somcp group at creation'],
            'code' => 'SOMCPGROUPNEW',
            'free_shipping' => true,
            'restrictions' => ['group' => [['id_group' => 3]]],
        ], $ruleContext);
        $text = $answer($created);
        $decoded = json_decode(trim($text), true);
        $idRule = (int) ($decoded['id_cart_rule'] ?? 0);
        if (!empty($created['isError']) || $idRule <= 0 || strpos($text, '"id_group": 3') === false) {
            $failures[] = 'somcp_create_cart_rule (restrictions): expected the rule with group 3 - ' . excerpt($created);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_cart_rule (restrictions)');
            $result = SomcpToolRegistry::run($getRule, ['id_cart_rule' => $idRule], $ruleContext);
            $text = $answer($result);
            if (!empty($result['isError']) || strpos($text, '"group": [') === false || strpos($text, '"id_group": 3') === false) {
                $failures[] = 'somcp_create_cart_rule (restrictions read back): expected group 3 - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_cart_rule (restrictions read back)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_cart_rule (restrictions): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idRule > 0) {
            $left = new CartRule($idRule);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }

    // Product selection given to the creation (#434): one rule kept to the
    // category Home (2 on every demo shop), then a 10% discount on the demo
    // mug (6) with the same group, which the tool completes with the group of
    // the mug as the back office does. Both deleted whatever happens.
    $home = [['quantity' => 1, 'rules' => [['type' => 'categories', 'values' => [['id_category' => 2]]]]]];
    foreach ([
        'product selection' => [
            ['languages' => ['en'], 'name' => ['en' => 'Somcp home only'], 'free_shipping' => true, 'restrictions' => ['product' => $home]],
            ['"created": true', '"product": [', '"id_category": 2'],
            ['"id_product": 6'],
        ],
        'product selection and a specific product' => [
            ['languages' => ['en'], 'name' => ['en' => 'Somcp home mug'], 'reduction' => ['type' => 'percent', 'value' => 10, 'id_product' => 6], 'reduction_applies_to' => 'specific_product', 'restrictions' => ['product' => $home]],
            ['"created": true', '"id_category": 2', '"type": "products"', '"id_product": 6', 'Product 6 was added to Product selection'],
            [],
        ],
    ] as $label => [$arguments, $needles, $absent]) {
        ++$calls;
        $idRule = 0;
        try {
            $created = SomcpToolRegistry::run($createRule, $arguments, $ruleContext);
            $text = $answer($created);
            $decoded = json_decode(trim($text), true);
            $idRule = (int) ($decoded['id_cart_rule'] ?? 0);
            $missing = array_values(array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            }));
            $extra = array_values(array_filter($absent, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) !== false;
            }));
            if (!empty($created['isError']) || $idRule <= 0 || $missing !== [] || $extra !== []) {
                $failures[] = 'somcp_create_cart_rule (' . $label . '): expected ' . implode(', ', $missing)
                    . ($extra !== [] ? ', without ' . implode(', ', $extra) : '') . ' - ' . excerpt($created);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_cart_rule (' . $label . ')');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_create_cart_rule (' . $label . '): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            if ($idRule > 0) {
                $left = new CartRule($idRule);
                if (Validate::isLoadedObject($left)) {
                    $left->delete();
                }
            }
        }
    }
}

// A carrier read, given back, changed and put back (#320): the JSON scenario
// cannot give a read back nor compare two reads. Demo carrier 3 is used by no
// order, so it is changed in place and keeps its identifier; no call is made
// on a carrier with orders, which would leave a new version behind for the
// tools after it.
$getCarrier = $registry->get('somcp_get_carrier');
$updateCarrier = $registry->get('somcp_update_carrier');
if ($getCarrier !== null && $updateCarrier !== null) {
    $carrierCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text, json_decode(trim($text), true)];
    };
    $calls += 22;
    $carrierBefore = null;
    try {
        [$result, $text, $carrierBefore] = $carrierCall($getCarrier, ['id_carrier' => 3]);
        if (!empty($result['isError']) || !is_array($carrierBefore)) {
            $failures[] = 'somcp_update_carrier (reading carrier 3 first): ' . excerpt($result);
            $carrierBefore = null;
        } else {
            $steps = [
                'the read given back as it is, nothing written' => [$carrierBefore, ['"changed": false', 'Nothing was written.']],
                'a new speed grade, changed in place' => [['id_carrier' => 3, 'grade' => 5], ['"changed": true', '"id_carrier": 3', '"field": "grade"', '"new": 5']],
                'the same speed grade again, nothing written' => [['id_carrier' => 3, 'grade' => 5], ['"changed": false']],
                'the read of the start given back, the grade put back' => [$carrierBefore, ['"changed": true', '"id_carrier": 3', '"field": "grade"', '"new": ' . (int) $carrierBefore['grade']]],
                // The costs settings of #323, then the read of the start given
                // back with ranges of another billing than the one stored.
                'billed by weight, disabled out of range, no tax' => [['id_carrier' => 3, 'billing' => 'weight', 'out_of_range' => 'disable_carrier', 'id_tax_rules_group' => 0], ['"changed": true', '"id_carrier": 3', '"field": "billing"', '"field": "out_of_range"', '"field": "id_tax_rules_group"']],
                'made free, the handling costs turned off with it' => [['id_carrier' => 3, 'is_free' => true], ['"changed": true', '"id_carrier": 3', '"field": "is_free"', '"field": "handling_costs"', '"handling_costs": false']],
                'the read of the start given back, the costs settings put back' => [$carrierBefore, ['"changed": true', '"id_carrier": 3', '"field": "billing"', '"field": "is_free"']],
                // The size and weight limits of #330, then put back as read.
                'a width and a weight limit, changed in place' => [['id_carrier' => 3, 'max_width' => 40, 'max_weight' => 2.5], ['"changed": true', '"id_carrier": 3', '"field": "max_width"', '"field": "max_weight"', '"new": 2.5']],
                'the same limits again, nothing written' => [['id_carrier' => 3, 'max_width' => 40, 'max_weight' => 2.5], ['"changed": false']],
                'the limits of the start given back' => [['id_carrier' => 3, 'max_width' => (int) $carrierBefore['max_width'], 'max_weight' => (float) $carrierBefore['max_weight']], ['"changed": true', '"id_carrier": 3', '"field": "max_width"']],
                // The zones of #336: given back as read, a zone added, then
                // the zones of the start given back alone, since the ranges of
                // the start have no price in the added zone.
                'the zones given back as read, nothing written' => [['id_carrier' => 3, 'zones' => $carrierBefore['zones']], ['"changed": false']],
                'a zone added, its missing price said' => [['id_carrier' => 3, 'zones' => [['id_zone' => 1], ['id_zone' => 2], ['id_zone' => 3]]], ['"changed": true', '"id_carrier": 3', '"field": "zones"', 'The zone(s) 3 have no price yet']],
                'the zones of the start given back' => [['id_carrier' => 3, 'zones' => $carrierBefore['zones']], ['"changed": true', '"id_carrier": 3', '"field": "zones"']],
            ];
            // The prices of the zones the carrier keeps are not touched by a zone change.
            $pricesOf = static function (): int {
                return (int) Db::getInstance()->getValue(
                    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'delivery` WHERE `id_carrier` = 3 AND `id_zone` IN (1, 2)'
                );
            };
            $pricesBefore = $pricesOf();
            foreach ($steps as $why => [$arguments, $needles]) {
                [$result, $text] = $carrierCall($updateCarrier, $arguments);
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== [] || strpos($text, '"replaced_id_carrier"') !== false) {
                    $failures[] = 'somcp_update_carrier (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (' . $why . ')');
                }
            }
            // The ranges of #337: given back as read, one price changed and a
            // range added, read again, then the ranges of the start given back.
            $rangesBefore = is_array($carrierBefore['ranges'] ?? null) ? $carrierBefore['ranges'] : [];
            $rangesChanged = $rangesBefore;
            foreach ($rangesChanged[0]['prices'] ?? [] as $i => $price) {
                if ((int) $price['id_zone'] === 1) {
                    $rangesChanged[0]['prices'][$i]['price_tax_excl'] = 9;
                }
            }
            $rangesChanged[] = ['from' => 200, 'to' => 500, 'prices' => [['id_zone' => 1, 'price_tax_excl' => 0], ['id_zone' => 2, 'price_tax_excl' => 0]]];
            $rangeSteps = [
                'the ranges given back as read, nothing written' => [$rangesBefore, ['"changed": false']],
                'a price changed and a range added, in place' => [$rangesChanged, ['"changed": true', '"id_carrier": 3', '"field": "ranges"']],
                'the ranges of the start given back' => [$rangesBefore, ['"changed": true', '"id_carrier": 3', '"field": "ranges"']],
            ];
            foreach ($rangeSteps as $why => [$ranges, $needles]) {
                [$result, $text] = $carrierCall($updateCarrier, ['id_carrier' => 3, 'ranges' => $ranges]);
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if ($rangesBefore === [] || !empty($result['isError']) || $missing !== [] || strpos($text, '"replaced_id_carrier"') !== false) {
                    $failures[] = 'somcp_update_carrier (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (' . $why . ')');
                }
                if ($why === 'a price changed and a range added, in place') {
                    [$result, , $changed] = $carrierCall($getCarrier, ['id_carrier' => 3]);
                    $first = [];
                    foreach ($changed['ranges'][0]['prices'] ?? [] as $price) {
                        $first[(int) $price['id_zone']] = $price['price_tax_excl'];
                    }
                    if (!empty($result['isError']) || count($changed['ranges'] ?? []) !== count($rangesBefore) + 1 || (float) ($first[1] ?? -1) !== 9.0) {
                        $failures[] = 'somcp_update_carrier (the ranges read after the change): expected ' . (count($rangesBefore) + 1) . ' ranges and 9 in zone 1 - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (the ranges read after the change)');
                    }
                }
            }
            [$result, $text, $carrierAfter] = $carrierCall($getCarrier, ['id_carrier' => 3]);
            unset($carrierBefore['logo'], $carrierAfter['logo']);
            if ($pricesOf() !== $pricesBefore) {
                $failures[] = 'somcp_update_carrier (the zones changed and put back): expected the prices of zones 1 and 2 unchanged, ' . $pricesBefore . ' rows before, ' . $pricesOf() . ' after';
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (the prices of the zones kept, unchanged)');
            }
            if (!empty($result['isError']) || $carrierAfter !== $carrierBefore) {
                $failures[] = 'somcp_update_carrier (carrier 3 read again): expected it as read at the start - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (carrier 3 read again, as at the start)');
            }
            // A free carrier is offered in every zone it serves without a
            // price, so adding a zone to demo carrier 1 (free, used by no
            // order) says nothing about a missing price, then is put back.
            [$result, , $freeBefore] = $carrierCall($getCarrier, ['id_carrier' => 1]);
            if (!empty($result['isError']) || !is_array($freeBefore) || !is_array($freeBefore['zones'] ?? null)) {
                $failures[] = 'somcp_update_carrier (reading carrier 1 first): ' . excerpt($result);
            } else {
                $freeSteps = [
                    'a zone added to a free carrier, no missing price said' => [['id_carrier' => 1, 'zones' => [['id_zone' => 1], ['id_zone' => 2]]], ['"changed": true', '"id_carrier": 1']],
                    'the zones of the free carrier given back' => [['id_carrier' => 1, 'zones' => $freeBefore['zones']], ['"changed": true', '"id_carrier": 1']],
                ];
                foreach ($freeSteps as $why => [$arguments, $needles]) {
                    [$result, $text] = $carrierCall($updateCarrier, $arguments);
                    $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                        return strpos($text, $needle) === false;
                    });
                    if (!empty($result['isError']) || $missing !== [] || strpos($text, 'have no price yet') !== false || strpos($text, '"replaced_id_carrier"') !== false) {
                        $failures[] = 'somcp_update_carrier (' . $why . '): expected ok with ' . implode(', ', $missing) . ' and no missing price - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (' . $why . ')');
                    }
                }
                [$result, , $freeAfter] = $carrierCall($getCarrier, ['id_carrier' => 1]);
                if (!empty($result['isError']) || ($freeAfter['zones'] ?? null) !== $freeBefore['zones']) {
                    $failures[] = 'somcp_update_carrier (carrier 1 read again): expected the zones read at the start - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (carrier 1 read again, its zones as at the start)');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_carrier (a carrier changed and put back): ' . get_class($e) . ' - ' . $e->getMessage();
    }

    // A carrier moved first and put back (#322): the order of the list is
    // read before and after, which the JSON scenario cannot compare. A move
    // never makes a new version, so carrier 4 keeps its identifier.
    $listCarriers = $registry->get('somcp_list_carriers');
    if ($listCarriers !== null) {
        $calls += 6;
        $order = static function () use ($carrierCall, $listCarriers): array {
            [, , $answer] = $carrierCall($listCarriers, []);
            $ids = [];
            foreach (is_array($answer) ? ($answer['carriers'] ?? []) : [] as $entry) {
                $ids[] = (int) ($entry['id_carrier'] ?? 0);
            }

            return $ids;
        };
        try {
            [$result, $text, $fourth] = $carrierCall($getCarrier, ['id_carrier' => 4]);
            $orderBefore = $order();
            if (!empty($result['isError']) || !is_array($fourth) || !isset($fourth['position']) || !in_array(4, $orderBefore, true)) {
                $failures[] = 'somcp_update_carrier (reading carrier 4 first): ' . excerpt($result);
            } else {
                $expected = array_merge([4], array_values(array_diff($orderBefore, [4])));
                $steps = [
                    'carrier 4 moved first, in place' => [['id_carrier' => 4, 'position' => 0], ['"changed": true', '"id_carrier": 4', '"field": "position"', '"new": 0']],
                    'the same place again, nothing written' => [['id_carrier' => 4, 'position' => 0], ['"changed": false']],
                ];
                foreach ($steps as $why => [$arguments, $needles]) {
                    [$result, $text] = $carrierCall($updateCarrier, $arguments);
                    $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                        return strpos($text, $needle) === false;
                    });
                    if (!empty($result['isError']) || $missing !== [] || strpos($text, '"replaced_id_carrier"') !== false) {
                        $failures[] = 'somcp_update_carrier (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (' . $why . ')');
                    }
                }
                $orderMoved = $order();
                if ($orderMoved !== $expected) {
                    $failures[] = 'somcp_update_carrier (the list after the move): expected ' . implode(', ', $expected) . ', got ' . implode(', ', $orderMoved);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (carrier 4 first in the list, the others shifted)');
                }
                [$result, $text] = $carrierCall($updateCarrier, ['id_carrier' => 4, 'position' => (int) $fourth['position']]);
                $orderAfter = $order();
                if (!empty($result['isError']) || $orderAfter !== $orderBefore) {
                    $failures[] = 'somcp_update_carrier (carrier 4 put back): expected ' . implode(', ', $orderBefore) . ', got ' . implode(', ', $orderAfter) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (carrier 4 put back, the list as at the start)');
                }
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_update_carrier (a carrier moved and put back): ' . get_class($e) . ' - ' . $e->getMessage();
        }
    }

    // The logo of #331, on carrier 3, which no order uses: the read given
    // back changes nothing, a removal changes something only when there was
    // a logo, and a GIF deposited is stored and read back as a download_ref.
    // The carrier is left without a logo only when it had none at the start.
    $calls += 7;
    try {
        [$result, $text, $third] = $carrierCall($getCarrier, ['id_carrier' => 3]);
        // The smallest valid GIF: one transparent pixel.
        $reference = SomcpUpload::inviteFor((int) $employee->id, $updateCarrier, 'logo');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'logo.gif');
        if (!empty($result['isError']) || !is_array($third) || !array_key_exists('logo', $third)) {
            $failures[] = 'somcp_update_carrier (reading the logo of carrier 3 first): ' . excerpt($result);
        } elseif ($entered !== '') {
            $failures[] = 'somcp_update_carrier (a GIF logo): the GIF was not deposited - ' . $entered;
        } else {
            $hadLogo = $third['logo'] !== null;
            $steps = [
                'the logo read given back, nothing written' => [['id_carrier' => 3, 'logo' => $third['logo']], ['"changed": false']],
                'the logo removed' => [['id_carrier' => 3, 'remove_logo' => true], $hadLogo ? ['"changed": true', '"field": "logo"', '"removed": true'] : ['"changed": false']],
                'a GIF logo deposited, stored' => [['id_carrier' => 3, 'logo' => ['upload_ref' => $reference]], ['"changed": true', '"id_carrier": 3', '"field": "logo"', '"stored": true']],
            ];
            foreach ($steps as $why => [$arguments, $needles]) {
                [$result, $text] = $asMcp(static function () use ($carrierCall, $updateCarrier, $arguments): array {
                    return $carrierCall($updateCarrier, $arguments);
                });
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== [] || strpos($text, '"replaced_id_carrier"') !== false) {
                    $failures[] = 'somcp_update_carrier (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (' . $why . ')');
                }
            }
            [$result, $text, $logoAfter] = $carrierCall($getCarrier, ['id_carrier' => 3]);
            if (!empty($result['isError']) || !is_array($logoAfter) || !isset($logoAfter['logo'][SomcpDownload::ARG_REF])) {
                $failures[] = 'somcp_update_carrier (carrier 3 read after its logo): expected the logo as a download_ref - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (carrier 3 read back with its new logo)');
            }
            if (!$hadLogo) {
                [$result] = $carrierCall($updateCarrier, ['id_carrier' => 3, 'remove_logo' => true]);
                if (!empty($result['isError'])) {
                    $failures[] = 'somcp_update_carrier (the logo removed again): ' . excerpt($result);
                }
            }
            // A refused logo alone on carrier 2, which orders use (#342): the
            // call is refused, and the carrier keeps its identifier.
            [$result, $text] = $carrierCall($updateCarrier, ['id_carrier' => 2, 'logo' => ['upload_ref' => 'somcp-unknown-reference']]);
            if (empty($result['isError']) || strpos($text, 'Nothing was changed. Correct these and call again:') === false
                || strpos($text, '- logo: no file of this account matches this upload_ref') === false) {
                $failures[] = 'somcp_update_carrier (a refused logo alone on carrier 2): expected the refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (a refused logo alone on carrier 2)');
            }
            [$result, $text] = $carrierCall($getCarrier, ['id_carrier' => 2]);
            if (!empty($result['isError']) || strpos($text, '"id_carrier": 2') === false) {
                $failures[] = 'somcp_update_carrier (carrier 2 after a refused logo): expected it under the same identifier - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_carrier (carrier 2 kept its identifier)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_carrier (a carrier logo changed): ' . get_class($e) . ' - ' . $e->getMessage();
    }

    // A carrier created, read and deleted again (#482): the JSON scenario
    // cannot give the new identifier to the next call. It is created billed by
    // weight in the first zone, with one priced range, and always deleted, so
    // the demo data keeps its four carriers for the tools after it.
    $createCarrier = $registry->get('somcp_create_carrier');
    $deleteCarrier = $registry->get('somcp_delete_carrier');
    $listZones = $registry->get('somcp_list_zones');
    if ($createCarrier !== null && $deleteCarrier !== null && $listZones !== null) {
        $calls += 4;
        $idCreated = 0;
        try {
            [, , $zoneList] = $carrierCall($listZones, []);
            $idZone = (int) ($zoneList['zones'][0]['id_zone'] ?? 0);
            $delay = [];
            foreach (Language::getLanguages(true, (int) $context->shop->id) as $language) {
                $delay[Tools::strtolower((string) $language['iso_code'])] = '2 to 3 days';
            }
            [$result, $text, $created] = $carrierCall($createCarrier, [
                'name' => 'somcp-test-carrier',
                'delay' => $delay,
                'zones' => [$idZone],
                'billing' => 'weight',
                'ranges' => [['from' => 0, 'to' => 10, 'prices' => [['id_zone' => $idZone, 'price_tax_excl' => 4.5]]]],
            ]);
            $idCreated = (int) ($created['id_carrier'] ?? 0);
            $price = $created['carrier']['ranges'][0]['prices'][0]['price_tax_excl'] ?? null;
            if (!empty($result['isError']) || $idZone === 0 || $idCreated === 0 || ($created['created'] ?? null) !== true
                || ($created['carrier']['active'] ?? null) !== false || (float) $price !== 4.5
                || strpos($text, 'The carrier is off') === false) {
                $failures[] = 'somcp_create_carrier (a carrier with a zone and a priced range): expected it created off, its price read back - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_carrier (a carrier with a zone and a priced range, created off)');
            }
            [$result, $text] = $carrierCall($getCarrier, ['id_carrier' => $idCreated]);
            if (!empty($result['isError']) || strpos($text, '"name": "somcp-test-carrier"') === false) {
                $failures[] = 'somcp_create_carrier (the new carrier read): expected it under its new identifier - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_carrier (the new carrier read with somcp_get_carrier)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_create_carrier (a carrier created and deleted): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            if ($idCreated > 0) {
                [$result] = $carrierCall($deleteCarrier, ['id_carrier' => $idCreated]);
                if (!empty($result['isError'])) {
                    $failures[] = 'somcp_create_carrier (the new carrier deleted again): ' . excerpt($result);
                }
            }
        }
    }
}

// A page changed and put back (#484): the JSON scenario cannot give a read
// back. Demo page 5 gets a new title and content in the default language,
// then its first read is given back whole, which puts both back.
$updateCmsPage = $registry->get('somcp_update_cms_page');
$getCmsPage = $registry->get('somcp_get_cms_page');
if ($updateCmsPage !== null && $getCmsPage !== null) {
    $calls += 4;
    $pageCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text, json_decode(trim($text), true)];
    };
    $pageBefore = null;
    try {
        [$result, , $pageBefore] = $pageCall($getCmsPage, ['id_cms' => 5]);
        $iso = (string) ($pageBefore['language'] ?? '');
        if (!empty($result['isError']) || $iso === '') {
            $failures[] = 'somcp_update_cms_page (reading page 5 first): ' . excerpt($result);
            $pageBefore = null;
        } else {
            [$result, $text] = $pageCall($updateCmsPage, [
                'id_cms' => 5,
                'languages' => [$iso],
                'title' => [$iso => 'somcp test page'],
                'content' => [$iso => '<p>somcp test content</p>'],
            ]);
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || strpos($text, '"field": "title"') === false
                || strpos($text, '"field": "content"') === false) {
                $failures[] = 'somcp_update_cms_page (a new title and content): expected both changed - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_cms_page (a new title and content)');
            }
            [$result, $text] = $pageCall($getCmsPage, ['id_cms' => 5]);
            if (!empty($result['isError']) || strpos($text, 'somcp test page') === false || strpos($text, 'somcp test content') === false) {
                $failures[] = 'somcp_update_cms_page (page 5 read again): expected the new title and content - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_cms_page (page 5 read again with its new texts)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_cms_page (a page changed): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if (is_array($pageBefore)) {
            // seo_title follows the Title when no Meta title is set, so the
            // read of the start no longer holds what the shop works out now.
            $restore = $pageBefore;
            unset($restore['seo_title']);
            [$result] = $pageCall($updateCmsPage, $restore);
            [, , $pageAfter] = $pageCall($getCmsPage, ['id_cms' => 5]);
            // The content compared as text: the shop's cleaning may write the
            // same HTML a little differently.
            $plain = static function ($html): string {
                return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $html)));
            };
            if (!empty($result['isError']) || ($pageAfter['title'] ?? null) !== $pageBefore['title']
                || $plain($pageAfter['content'] ?? null) !== $plain($pageBefore['content'])) {
                $failures[] = 'somcp_update_cms_page (the first read given back): expected page 5 as at the start - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_cms_page (the first read given back, page 5 as at the start)');
            }
        }
    }
}

// A page deleted (#485): the JSON scenario never deletes a page of the
// install. A page made here in category 1 is deleted by the tool, then is
// no longer listed, and a second deletion answers it unknown.
$deleteCmsPage = $registry->get('somcp_delete_cms_page');
$listCmsPages = $registry->get('somcp_list_cms_pages');
if ($deleteCmsPage !== null && $listCmsPages !== null) {
    $calls += 3;
    $cmsCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    $testPage = null;
    try {
        $testPage = new CMS();
        $testPage->id_cms_category = 1;
        $testPage->active = true;
        $testPage->indexation = false;
        foreach (Language::getIDs(false) as $idLang) {
            $testPage->meta_title[(int) $idLang] = 'somcp test page';
            $testPage->link_rewrite[(int) $idLang] = 'somcp-test-page';
            $testPage->content[(int) $idLang] = '<p>somcp test page</p>';
        }
        if (!$testPage->add()) {
            $failures[] = 'somcp_delete_cms_page (a page made for the test): the shop refused to add it';
            $testPage = null;
        } else {
            $idTestPage = (int) $testPage->id;
            [$result, $text] = $cmsCall($deleteCmsPage, ['id_cms' => $idTestPage]);
            if (!empty($result['isError']) || strpos($text, '"deleted": true') === false || strpos($text, 'somcp test page') === false) {
                $failures[] = 'somcp_delete_cms_page (a page deleted, answered as it was): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_cms_page (a page deleted, answered as it was)');
            }
            [$result, $text] = $cmsCall($listCmsPages, []);
            if (!empty($result['isError']) || preg_match('/"id_cms": ' . $idTestPage . '\b/', $text) === 1) {
                $failures[] = 'somcp_delete_cms_page (the page no longer listed): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_cms_page (the page no longer listed)');
            }
            [$result, $text] = $cmsCall($deleteCmsPage, ['id_cms' => $idTestPage]);
            if (empty($result['isError']) || strpos($text, 'no CMS page of this shop has the identifier ' . $idTestPage) === false) {
                $failures[] = 'somcp_delete_cms_page (a page deleted twice is unknown the second time): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_cms_page (a page deleted twice is unknown the second time)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_cms_page (a page deleted): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The page made here never outlives the test, whatever the tool did.
        if ($testPage !== null && Validate::isLoadedObject(new CMS((int) $testPage->id))) {
            $testPage->delete();
        }
    }
}

// A page created (#486): the JSON scenario never creates a page of the
// install. A page made by the tool with a title only gets its Friendly URL
// from the title, stays hidden and goes last of the root category; it is
// then deleted with somcp_delete_cms_page, and by the core if that failed.
$createCmsPage = $registry->get('somcp_create_cms_page');
if ($createCmsPage !== null && $deleteCmsPage !== null) {
    $calls += 2;
    $cmsCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    $idCreated = 0;
    try {
        $iso = (string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT'));
        // Read before the call, so the check holds whatever the earlier
        // blocks left in the category.
        $expectedPosition = (int) CMS::getLastPosition(1);
        [$result, $text] = $cmsCall($createCmsPage, [
            'languages' => [$iso],
            'title' => [$iso => 'somcp test page'],
            'content' => [$iso => '<p>somcp test page</p>'],
        ]);
        if (preg_match('/"id_cms": (\d+)/', $text, $match) === 1) {
            $idCreated = (int) $match[1];
        }
        if (!empty($result['isError']) || $idCreated <= 0 || strpos($text, '"created": true') === false
            || strpos($text, '"link_rewrite": "somcp-test-page"') === false || strpos($text, '"active": false') === false
            || strpos($text, '"position": ' . $expectedPosition) === false) {
            $failures[] = 'somcp_create_cms_page (a page made from its title, hidden, last of its category): unexpected - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_cms_page (a page made from its title, hidden, last of its category)');
        }
        if ($idCreated > 0) {
            [$result, $text] = $cmsCall($deleteCmsPage, ['id_cms' => $idCreated]);
            if (!empty($result['isError']) || strpos($text, '"deleted": true') === false) {
                $failures[] = 'somcp_create_cms_page (the page created is deleted by somcp_delete_cms_page): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_cms_page (the page created is deleted by somcp_delete_cms_page)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_cms_page (a page created): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The page made here never outlives the test, whatever the tools did.
        if ($idCreated > 0) {
            $left = new CMS($idCreated);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// A page category created then changed (#490, #489): the JSON scenarios
// write nothing, since a category left behind would change what the other
// calls read. Made with a name only, it gets its Friendly URL from the name,
// is displayed and goes last of Home, one level under it; its name is then
// changed by somcp_update_cms_category, given one page with
// somcp_create_cms_page, then deleted by somcp_delete_cms_category (#491),
// which names that page among those deleted with it, and the core deletes it
// whatever the tools did.
$createCmsCategory = $registry->get('somcp_create_cms_category');
$updateCmsCategory = $registry->get('somcp_update_cms_category');
$deleteCmsCategory = $registry->get('somcp_delete_cms_category');
if ($createCmsCategory !== null && $updateCmsCategory !== null) {
    $calls += $deleteCmsCategory !== null ? ($createCmsPage !== null ? 5 : 4) : 2;
    $categoryCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    $idCategoryCreated = 0;
    try {
        $iso = (string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT'));
        // Read before the call, so the check holds whatever the earlier
        // blocks left under Home.
        $expectedPosition = (int) CMSCategory::getLastPosition(1);
        [$result, $text] = $categoryCall($createCmsCategory, [
            'languages' => [$iso],
            'name' => [$iso => 'somcp test category'],
        ]);
        if (preg_match('/"id_cms_category": (\d+)/', $text, $match) === 1) {
            $idCategoryCreated = (int) $match[1];
        }
        if (!empty($result['isError']) || $idCategoryCreated <= 1 || strpos($text, '"created": true') === false
            || strpos($text, '"link_rewrite": "somcp-test-category"') === false || strpos($text, '"active": true') === false
            || strpos($text, '"level_depth": 2') === false || strpos($text, '"id_parent": 1') === false
            || strpos($text, '"position": ' . $expectedPosition) === false) {
            $failures[] = 'somcp_create_cms_category (a category made from its name, displayed, last under Home): unexpected - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_cms_category (a category made from its name, displayed, last under Home)');
        }
        if ($idCategoryCreated > 1) {
            [$result, $text] = $categoryCall($updateCmsCategory, [
                'id_cms_category' => $idCategoryCreated,
                'languages' => [$iso],
                'name' => [$iso => 'somcp test category changed'],
                'meta_title' => [$iso => 'somcp test category'],
            ]);
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false
                || strpos($text, '"name": "somcp test category changed"') === false
                || strpos($text, '"meta_title": "somcp test category"') === false) {
                $failures[] = 'somcp_update_cms_category (the category created is renamed): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_cms_category (the category created is renamed)');
            }
        }
        if ($idCategoryCreated > 1 && $deleteCmsCategory !== null) {
            // One page in the category, so the answer is checked to name what
            // the core deletes with it.
            $idPageInCategory = 0;
            if ($createCmsPage !== null) {
                [$result, $text] = $categoryCall($createCmsPage, [
                    'languages' => [$iso],
                    'title' => [$iso => 'somcp test category page'],
                    'id_cms_category' => $idCategoryCreated,
                ]);
                if (preg_match('/"id_cms": (\d+)/', $text, $match) === 1) {
                    $idPageInCategory = (int) $match[1];
                }
                if (!empty($result['isError']) || $idPageInCategory <= 0) {
                    $failures[] = 'somcp_create_cms_page (a page made in the category created): unexpected - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_create_cms_page (a page made in the category created)');
                }
            }
            [$result, $text] = $categoryCall($deleteCmsCategory, ['id_cms_category' => $idCategoryCreated]);
            $pagesNamed = $idPageInCategory > 0
                ? preg_match('/"id_cms": ' . $idPageInCategory . ',\s*"title": "somcp test category page"/', $text) === 1
                    && strpos($text, '1 page(s) were deleted with it.') !== false
                : strpos($text, '"deleted_pages": []') !== false;
            if (!empty($result['isError']) || strpos($text, '"deleted": true') === false
                || strpos($text, '"id_cms_category": ' . $idCategoryCreated) === false
                || !$pagesNamed
                || strpos($text, 'Links to its address now lead to a page not found.') === false) {
                $failures[] = 'somcp_delete_cms_category (the category created is deleted, its page named): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_cms_category (the category created is deleted, its page named)');
            }
            [$result, $text] = $categoryCall($deleteCmsCategory, ['id_cms_category' => $idCategoryCreated]);
            if (empty($result['isError']) || strpos($text, 'no page category of this shop has the identifier ' . $idCategoryCreated) === false) {
                $failures[] = 'somcp_delete_cms_category (a category deleted twice is unknown the second time): unexpected - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_cms_category (a category deleted twice is unknown the second time)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_cms_category (a category created): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The category made here never outlives the test, whatever the tools did.
        if ($idCategoryCreated > 1) {
            $left = new CMSCategory($idCategoryCreated);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }
}

// The mail logo changed and put back (#483): the JSON scenario cannot send
// an image nor read the files it leaves. The header logo of the demo is never
// touched, since the shop deletes the file a logo replaces: the mail logo,
// which the header logo stands in for, gets a PNG made here, then its row,
// its files and the time of the images are put back as they were.
$updateLogos = $registry->get('somcp_update_logos');
$getTheme = $registry->get('somcp_get_theme');
if ($updateLogos !== null && $getTheme !== null && function_exists('imagepng')) {
    $calls += 3;
    $idShop = (int) $context->shop->id;
    $idShopGroup = (int) Shop::getGroupFromShop($idShop);
    $timeBefore = Configuration::get('PS_IMG_UPDATE_TIME', null, $idShopGroup, $idShop);
    $logoCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text, json_decode(trim($text), true)];
    };
    // What the shop held before the block, so the cleanup removes only what
    // the test wrote: a mail logo set before it stays, file and row.
    $filesBefore = glob(_PS_IMG_DIR_ . 'logo_mail-*') ?: [];
    $rowsBefore = array_map('intval', array_column(Db::getInstance()->executeS(
        'SELECT `id_configuration` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'PS_LOGO_MAIL\''
    ) ?: [], 'id_configuration'));
    $written = [];
    try {
        [$result, , $themeBefore] = $logoCall($getTheme, []);
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        $reference = SomcpUpload::inviteFor((int) $employee->id, $updateLogos, 'mail');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/png;base64,' . base64_encode($png), 'mail.png');
        if (!empty($result['isError']) || ($themeBefore['logos']['mail_uses_header'] ?? null) !== true) {
            $failures[] = 'somcp_update_logos (the demo mail logo read first): expected the header logo standing in - ' . excerpt($result);
        } elseif ($entered !== '') {
            $failures[] = 'somcp_update_logos (a PNG mail logo): the PNG was not deposited - ' . $entered;
        } else {
            [$result, $text] = $asMcp(static function () use ($logoCall, $updateLogos, $reference): array {
                return $logoCall($updateLogos, ['mail' => ['upload_ref' => $reference]]);
            });
            $written = array_values(array_diff(glob(_PS_IMG_DIR_ . 'logo_mail-*') ?: [], $filesBefore));
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || strpos($text, '"mail"') === false
                || strpos($text, 'The e-mails now carry this logo instead of the header logo.') === false) {
                $failures[] = 'somcp_update_logos (a PNG mail logo): expected it written, with the warning - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_logos (a PNG mail logo written)');
            }
            [$result, , $themeAfter] = $logoCall($getTheme, []);
            if (!empty($result['isError']) || ($themeAfter['logos']['mail_uses_header'] ?? null) !== false
                || ($themeAfter['logos']['header'] ?? null) === null) {
                $failures[] = 'somcp_update_logos (the theme read after): expected a mail logo of its own and the header logo kept - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_logos (somcp_get_theme reads the mail logo of its own)');
            }
            [$result, $text] = $logoCall($updateLogos, $themeAfter['logos'] ?? []);
            if (!empty($result['isError']) || strpos($text, '"changed": false') === false) {
                $failures[] = 'somcp_update_logos (the logos read given back): expected nothing written - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_logos (the logos read given back, nothing written)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_logos (the mail logo changed): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The files the block added, even when it stopped before reading
        // them: those of the shop before it are never in the list.
        foreach (array_diff(array_merge($written, glob(_PS_IMG_DIR_ . 'logo_mail-*') ?: []), $filesBefore) as $file) {
            @unlink($file);
        }
        $rowsAdded = 'SELECT `id_configuration` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'PS_LOGO_MAIL\'';
        foreach (Db::getInstance()->executeS($rowsAdded) ?: [] as $row) {
            if (!in_array((int) $row['id_configuration'], $rowsBefore, true)) {
                Db::getInstance()->delete('configuration', '`id_configuration` = ' . (int) $row['id_configuration']);
            }
        }
        Configuration::updateValue('PS_IMG_UPDATE_TIME', $timeBefore, false, $idShopGroup, $idShop);
        Configuration::resetStaticCache();
    }
}

// The favicon changed and put back (#552): the JSON scenario cannot send an
// icon nor read the files it leaves. A 16 by 16 icon made here becomes the
// favicon of the shop, a PNG named .ico is refused at the deposit, then the
// files and the rows of PS_FAVICON are put back as they were.
if ($updateLogos !== null) {
    $calls += 2;
    $idShop = (int) $context->shop->id;
    $idShopGroup = (int) Shop::getGroupFromShop($idShop);
    $shopIcon = _PS_IMG_DIR_ . 'favicon-' . $idShop . '.ico';
    $mainBefore = is_file(_PS_IMG_DIR_ . 'favicon.ico') ? (string) file_get_contents(_PS_IMG_DIR_ . 'favicon.ico') : null;
    $shopBefore = is_file($shopIcon) ? (string) file_get_contents($shopIcon) : null;
    $faviconRows = 'SELECT `id_configuration`, `value` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'PS_FAVICON\'';
    $rowsBefore = [];
    foreach (Db::getInstance()->executeS($faviconRows) ?: [] as $row) {
        $rowsBefore[(int) $row['id_configuration']] = (string) $row['value'];
    }
    $iconCall = static function (array $arguments) use ($context, $employee, $updateLogos): array {
        $result = SomcpToolRegistry::run($updateLogos, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $updateLogos->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    try {
        // One 32-bit image: the icon directory, its entry, then the bitmap
        // header (height doubled for the mask), the pixels and the mask.
        $bitmap = pack('VVVvvVVVVVV', 40, 16, 32, 1, 32, 0, 16 * 16 * 4, 0, 0, 0, 0)
            . str_repeat("\x00\x80\xFF\xFF", 16 * 16) . str_repeat("\0", 16 * 4);
        $icon = pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 16, 16, 0, 0, 1, 32, strlen($bitmap), 22) . $bitmap;
        $reference = SomcpUpload::inviteFor((int) $employee->id, $updateLogos, 'favicon');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/x-icon;base64,' . base64_encode($icon), 'favicon.ico');
        if ($entered !== '') {
            $failures[] = 'somcp_update_logos (an .ico favicon): the icon was not deposited - ' . $entered;
        } else {
            [$result, $text] = $asMcp(static function () use ($iconCall, $reference): array {
                return $iconCall(['favicon' => ['upload_ref' => $reference]]);
            });
            Configuration::resetStaticCache();
            // Multistore off, PrestaShop writes the setting of the shop and
            // the global one in the same row, so PS_FAVICON ends on
            // favicon.ico as the back office leaves it: what counts is that
            // the file the shop serves under its setting is the new icon.
            $served = (string) Configuration::get('PS_FAVICON', null, $idShopGroup, $idShop);
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || strpos($text, '"favicon"') === false
                || !in_array($served, ['favicon-' . $idShop . '.ico', 'favicon.ico'], true)
                || !is_file(_PS_IMG_DIR_ . $served) || (string) file_get_contents(_PS_IMG_DIR_ . $served) !== $icon
                || !is_file($shopIcon) || (string) file_get_contents($shopIcon) !== $icon) {
                $failures[] = 'somcp_update_logos (an .ico favicon): expected it written as the favicon of the shop - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_logos (an .ico favicon written)');
            }
        }
        // A PNG under the name of an icon: the bytes decide, not the name.
        $reference = SomcpUpload::inviteFor((int) $employee->id, $updateLogos, 'favicon');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? ''
            : SomcpUpload::enter($invitation, 'data', 'data:image/x-icon;base64,' . base64_encode((string) file_get_contents(__DIR__ . '/../../logo.png')), 'x.ico');
        if ($entered === '') {
            $failures[] = 'somcp_update_logos (a PNG named .ico): expected the deposit refused';
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_logos (a PNG named .ico refused)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_logos (the favicon changed): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($mainBefore !== null) {
            @file_put_contents(_PS_IMG_DIR_ . 'favicon.ico', $mainBefore);
        }
        if ($shopBefore !== null) {
            @file_put_contents($shopIcon, $shopBefore);
        } else {
            @unlink($shopIcon);
        }
        foreach (Db::getInstance()->executeS($faviconRows) ?: [] as $row) {
            $id = (int) $row['id_configuration'];
            if (!isset($rowsBefore[$id])) {
                Db::getInstance()->delete('configuration', '`id_configuration` = ' . $id);
            } elseif ($rowsBefore[$id] !== (string) $row['value']) {
                Db::getInstance()->update('configuration', ['value' => pSQL($rowsBefore[$id])], '`id_configuration` = ' . $id);
            }
        }
        Configuration::resetStaticCache();
    }
}

// A module moved within a hook (#554): the order of displayHome differs with
// the theme a version installs, so the JSON scenario cannot name a move that
// changes something. The last module of the hook goes first, then back to
// its place, so the demo keeps its order.
$moveModulePosition = $registry->get('somcp_move_module_position');
if ($moveModulePosition !== null) {
    $calls += 3;
    $idHome = (int) Hook::getIdByName('displayHome', false);
    $home = $idHome > 0 ? SomcpToolListModulePositions::hook($idHome, (int) $context->shop->id, (int) $context->language->id) : null;
    $moveCall = static function (array $arguments) use ($context, $employee, $moveModulePosition): array {
        $result = SomcpToolRegistry::run($moveModulePosition, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $moveModulePosition->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    if ($home === null || count($home['modules']) < 2) {
        $failures[] = 'somcp_move_module_position: displayHome holds fewer than two modules on the demo shop';
    } else {
        $first = (string) $home['modules'][0]['name'];
        $last = end($home['modules']);
        $lastName = (string) $last['name'];
        $count = count($home['modules']);
        try {
            [$result, $text] = $asMcp(static function () use ($moveCall, $first): array {
                return $moveCall(['hook' => 'displayHome', 'module' => $first, 'position' => 1]);
            });
            if (!empty($result['isError']) || strpos($text, '"changed": false') === false) {
                $failures[] = 'somcp_move_module_position (the first module to its own place): expected nothing written - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_move_module_position (the same place changes nothing)');
            }
            [$result, $text] = $asMcp(static function () use ($moveCall, $lastName): array {
                return $moveCall(['hook' => 'displayHome', 'module' => $lastName, 'position' => 1]);
            });
            $after = SomcpToolListModulePositions::hook($idHome, (int) $context->shop->id, (int) $context->language->id);
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false
                || $after === null || (string) $after['modules'][0]['name'] !== $lastName
                || (string) $after['modules'][1]['name'] !== $first || (int) $after['modules'][0]['position'] !== 1) {
                $failures[] = 'somcp_move_module_position (the last module of displayHome first): expected it first - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_move_module_position (a module moved first)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_move_module_position (a module moved): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            [$result, $text] = $asMcp(static function () use ($moveCall, $lastName, $count): array {
                return $moveCall(['hook' => 'displayHome', 'module' => $lastName, 'position' => $count]);
            });
            $back = SomcpToolListModulePositions::hook($idHome, (int) $context->shop->id, (int) $context->language->id);
            if (!empty($result['isError']) || $back === null
                || array_column($back['modules'], 'name') !== array_column($home['modules'], 'name')) {
                $failures[] = 'somcp_move_module_position (the module put back): expected the demo order again - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_move_module_position (the module put back)');
            }
        }
    }
}

// A module unhooked (#555): the JSON scenario cannot put a module back on its
// hook. ps_banner is taken off displayHome and checked gone, then hooked again
// for the shop and moved back to its place, so the demo keeps its home page.
$unhookModule = $registry->get('somcp_unhook_module');
if ($unhookModule !== null && $moveModulePosition !== null) {
    $calls += 1;
    $idHome = (int) Hook::getIdByName('displayHome', false);
    $idShopTest = (int) $context->shop->id;
    $idLangTest = (int) $context->language->id;
    $home = $idHome > 0 ? SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest) : null;
    $place = 0;
    foreach ($home !== null ? $home['modules'] : [] as $entry) {
        if ((string) $entry['name'] === 'ps_banner') {
            $place = (int) $entry['position'];
        }
    }
    if ($place === 0) {
        $failures[] = 'somcp_unhook_module: ps_banner is not on displayHome on the demo shop';
    } else {
        $toolCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
            $result = SomcpToolRegistry::run($tool, $arguments, [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $tool->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => $arguments,
            ]);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }

            return [$result, $text];
        };
        try {
            [$result, $text] = $asMcp(static function () use ($toolCall, $unhookModule): array {
                return $toolCall($unhookModule, ['hook' => 'displayHome', 'module' => 'ps_banner']);
            });
            $after = SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest);
            $left = $after !== null ? array_column($after['modules'], 'name') : [];
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || in_array('ps_banner', $left, true)) {
                $failures[] = 'somcp_unhook_module (ps_banner off displayHome): expected it gone - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_unhook_module (a module taken off its hook)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_unhook_module (a module taken off its hook): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            // The test's own cleanup: hooked again for this shop, which puts it
            // last, then moved back to its place.
            $banner = Module::getInstanceByName('ps_banner');
            $again = SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest);
            if ($banner instanceof Module && ($again === null || !in_array('ps_banner', array_column($again['modules'], 'name'), true))) {
                $banner->registerHook('displayHome', [$idShopTest]);
                Cache::clean('hook_module_list');
            }
            $asMcp(static function () use ($toolCall, $moveModulePosition, $place): array {
                return $toolCall($moveModulePosition, ['hook' => 'displayHome', 'module' => 'ps_banner', 'position' => $place]);
            });
            $back = SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest);
            if ($back === null || array_column($back['modules'], 'name') !== array_column($home['modules'], 'name')) {
                $failures[] = 'somcp_unhook_module (ps_banner put back): expected the demo order of displayHome again';
            }
        }
    }
}

// A module hooked (#556): the JSON scenario cannot take a module off again.
// ps_linklist, not on displayHome in the demo, is hooked there hidden on the
// home page, checked last with that exception, then taken off with
// somcp_unhook_module, so the demo keeps its home page.
$hookModule = $registry->get('somcp_hook_module');
if ($hookModule !== null && $unhookModule !== null) {
    $calls += 2;
    $idHome = (int) Hook::getIdByName('displayHome', false);
    $idShopTest = (int) $context->shop->id;
    $idLangTest = (int) $context->language->id;
    $home = $idHome > 0 ? SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest) : null;
    if ($home === null || in_array('ps_linklist', array_column($home['modules'], 'name'), true)) {
        $failures[] = 'somcp_hook_module: displayHome is empty or already holds ps_linklist on the demo shop';
    } else {
        $toolCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
            $result = SomcpToolRegistry::run($tool, $arguments, [
                'id_shop' => (int) $context->shop->id,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $tool->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => $arguments,
            ]);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }

            return [$result, $text];
        };
        try {
            [$result, $text] = $asMcp(static function () use ($toolCall, $hookModule): array {
                return $toolCall($hookModule, ['module' => 'ps_linklist', 'hook' => 'displayHome', 'exceptions' => ['index', ' index ', '']]);
            });
            $after = SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest);
            $last = $after !== null ? end($after['modules']) : false;
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || !is_array($last)
                || (string) $last['name'] !== 'ps_linklist' || $last['exceptions'] !== ['index']) {
                $failures[] = 'somcp_hook_module (ps_linklist on displayHome): expected it last, hidden on index - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_hook_module (a module hooked with an exception)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_hook_module (a module hooked): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            [$result, $text] = $asMcp(static function () use ($toolCall, $unhookModule): array {
                return $toolCall($unhookModule, ['hook' => 'displayHome', 'module' => 'ps_linklist']);
            });
            $back = SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest);
            if ($back === null || array_column($back['modules'], 'name') !== array_column($home['modules'], 'name')) {
                $failures[] = 'somcp_hook_module (ps_linklist taken off): expected the demo order of displayHome again - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_hook_module (the module taken off again)');
            }
        }
    }
}

// The exceptions of a hooked module changed (#557): the JSON scenario cannot
// put them back. ps_banner on displayHome is hidden on the category pages,
// read back, then given [] again, so the demo keeps none.
$updateModuleExceptions = $registry->get('somcp_update_module_exceptions');
if ($updateModuleExceptions !== null) {
    $calls += 2;
    $idHome = (int) Hook::getIdByName('displayHome', false);
    $idShopTest = (int) $context->shop->id;
    $idLangTest = (int) $context->language->id;
    $bannerPages = static function () use ($idHome, $idShopTest, $idLangTest): ?array {
        $hook = $idHome > 0 ? SomcpToolListModulePositions::hook($idHome, $idShopTest, $idLangTest) : null;
        foreach ($hook !== null ? $hook['modules'] : [] as $entry) {
            if ((string) $entry['name'] === 'ps_banner') {
                return $entry['exceptions'];
            }
        }

        return null;
    };
    $exceptionsCall = static function (array $arguments) use ($context, $employee, $updateModuleExceptions): array {
        $result = SomcpToolRegistry::run($updateModuleExceptions, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $updateModuleExceptions->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    if ($bannerPages() !== []) {
        $failures[] = 'somcp_update_module_exceptions: ps_banner is not on displayHome without exceptions on the demo shop';
    } else {
        try {
            [$result, $text] = $asMcp(static function () use ($exceptionsCall): array {
                return $exceptionsCall(['hook' => 'displayHome', 'module' => 'ps_banner', 'exceptions' => ['category']]);
            });
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false || $bannerPages() !== ['category']) {
                $failures[] = 'somcp_update_module_exceptions (ps_banner hidden on category): expected it stored - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_module_exceptions (a page added)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_update_module_exceptions (a page added): ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            [$result, $text] = $asMcp(static function () use ($exceptionsCall): array {
                return $exceptionsCall(['hook' => 'displayHome', 'module' => 'ps_banner', 'exceptions' => []]);
            });
            if (!empty($result['isError']) || $bannerPages() !== []) {
                $failures[] = 'somcp_update_module_exceptions (every page removed): expected none again - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_module_exceptions (every page removed)');
            }
        }
    }
}

// A child theme created (#498): the JSON scenario cannot read the files a
// call writes nor remove a theme folder. The child of Classic is made, its
// configuration and its empty stylesheet checked, the theme read lists it with
// its parent, its stylesheet is written and put back, it is put in place and
// Classic again, then its folders are removed whatever happened.
$createChild = $registry->get('somcp_create_child_theme');
if ($createChild !== null && $getTheme !== null && is_file(_PS_ALL_THEMES_DIR_ . 'classic/config/theme.yml')) {
    $calls += 2;
    $childCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text, json_decode(trim($text), true)];
    };
    $childDir = _PS_ALL_THEMES_DIR_ . 'somcp-test-child/';
    try {
        [$result, $text] = $childCall($createChild, ['parent' => 'classic', 'name' => 'somcp-test-child']);
        $yaml = is_file($childDir . 'config/theme.yml') ? Symfony\Component\Yaml\Yaml::parseFile($childDir . 'config/theme.yml') : [];
        if (!empty($result['isError']) || strpos($text, '"created": true') === false || strpos($text, '"in_use": false') === false
            || ($yaml['parent'] ?? null) !== 'classic' || ($yaml['assets']['use_parent_assets'] ?? null) !== true
            || !is_file($childDir . 'assets/css/custom.css') || filesize($childDir . 'assets/css/custom.css') !== 0) {
            $failures[] = 'somcp_create_child_theme (a child of classic): expected the child written with its parent and an empty custom.css - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_child_theme (a child of classic written)');
        }
        [$result, , $theme] = $childCall($getTheme, []);
        $listed = null;
        foreach ($theme['other_themes'] ?? [] as $other) {
            if (($other['name'] ?? null) === 'somcp-test-child') {
                $listed = $other;
            }
        }
        if (!empty($result['isError']) || ($listed['parent'] ?? null) !== 'classic') {
            $failures[] = 'somcp_create_child_theme (the theme read after): expected the child in other_themes with its parent - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_child_theme (somcp_get_theme lists the child with its parent)');
        }
        // The stylesheet of the child just made (#500): empty, nothing kept
        // before it, not the theme of the shop.
        $getThemeCss = $registry->get('somcp_get_theme_css');
        if ($getThemeCss !== null) {
            ++$calls;
            [$result, , $css] = $childCall($getThemeCss, ['theme' => 'somcp-test-child']);
            if (!empty($result['isError']) || ($css['css'] ?? null) !== '' || ($css['bytes'] ?? null) !== 0
                || ($css['previous_kept'] ?? null) !== false || ($css['in_use'] ?? null) !== false
                || ($css['theme']['parent'] ?? null) !== 'classic' || ($css['max_bytes'] ?? null) !== 100000) {
                $failures[] = 'somcp_get_theme_css (the child just made): expected an empty stylesheet, nothing kept, not in use - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_get_theme_css (the empty stylesheet of the child)');
            }
        }
        // Every stylesheet of the child (#661): theme.yml written by hand
        // with one file for every page and the same for the product page in
        // print, and a remote entry the module never reads; the list read
        // back, that file read by name, custom.css by name, a name not listed
        // and a path refused, then theme.yml put back as it was.
        if ($getThemeCss !== null && is_file($childDir . 'config/theme.yml')) {
            $calls += 5;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            try {
                $config = Symfony\Component\Yaml\Yaml::parse($ymlKept);
                $config['assets']['css'] = [
                    'all' => [['id' => 'somcp-extra', 'path' => 'assets/css/extra.css']],
                    'product' => [['id' => 'somcp-extra-print', 'path' => 'assets/css/extra.css', 'media' => 'print']],
                    'index' => [['id' => 'somcp-remote', 'path' => 'https://example.com/a.css', 'server' => 'remote']],
                ];
                file_put_contents($ymlFile, Symfony\Component\Yaml\Yaml::dump($config, 6, 2));
                file_put_contents($childDir . 'assets/css/extra.css', 'h1{color:#222}');
                [$result, , $read] = $childCall($getThemeCss, ['theme' => 'somcp-test-child']);
                $extra = $read['stylesheets'][1] ?? [];
                if (!empty($result['isError']) || ($read['stylesheet'] ?? null) !== 'custom.css' || count($read['stylesheets'] ?? []) !== 2
                    || ($read['stylesheets'][0]['file'] ?? null) !== 'custom.css' || ($read['stylesheets'][0]['declared'] ?? null) !== false
                    || ($extra['file'] ?? null) !== 'extra.css' || ($extra['declared'] ?? null) !== true || ($extra['bytes'] ?? null) !== 14
                    || ($extra['pages'] ?? null) !== [['page' => 'all', 'media' => 'all', 'priority' => 50], ['page' => 'product', 'media' => 'print', 'priority' => 50]]
                    || ($read['foreign_declarations'] ?? null) !== [['page' => 'index', 'id' => 'somcp-remote', 'path' => 'https://example.com/a.css']]) {
                    $failures[] = 'somcp_get_theme_css (the stylesheets of theme.yml): expected custom.css then extra.css on two pages, the remote entry apart - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_theme_css (the stylesheets of theme.yml listed)');
                }
                [$result, , $read] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'extra.css']);
                [$customResult, , $custom] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'custom.css']);
                if (!empty($result['isError']) || ($read['stylesheet'] ?? null) !== 'extra.css' || ($read['css'] ?? null) !== 'h1{color:#222}'
                    || !empty($customResult['isError']) || ($custom['stylesheet'] ?? null) !== 'custom.css' || ($custom['css'] ?? null) !== '') {
                    $failures[] = 'somcp_get_theme_css (a stylesheet read by name): expected extra.css, then custom.css - ' . excerpt($result) . ' ' . excerpt($customResult);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_theme_css (a stylesheet read by name)');
                }
                [, $notListed] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css']);
                [, $path] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => '../config/theme.yml']);
                if (strpos($notListed, 'stylesheet: no stylesheet of this shop has the stylesheets[].file home.css') === false
                    || strpos($path, 'stylesheet: no stylesheet of this shop has the stylesheets[].file ../config/theme.yml') === false) {
                    $failures[] = 'somcp_get_theme_css (a stylesheet not listed, a path): expected both refused - ' . $notListed . ' ' . $path;
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_theme_css (a stylesheet not listed and a path refused)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_get_theme_css (the stylesheets of theme.yml): ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                @unlink($childDir . 'assets/css/extra.css');
            }
        }
        // The stylesheet of the child written (#501): a first text, the same
        // again as no change, an import and an outside address refused with
        // the file left as it was, a second text, then the first put back.
        $updateThemeCss = $registry->get('somcp_update_theme_css');
        if ($updateThemeCss !== null && $getThemeCss !== null) {
            $calls += 8;
            $cssFile = $childDir . 'assets/css/custom.css';
            // The whole read given back with its css changed (#548), as an
            // assistant edits what it read.
            [, , $read] = $childCall($getThemeCss, ['theme' => 'somcp-test-child']);
            [$result, , $written] = $childCall($updateThemeCss, array_merge(is_array($read) ? $read : [], ['css' => 'body{color:#111}']));
            if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || ($written['previous_bytes'] ?? null) !== 0
                || strpos((string) ($written['warning'] ?? ''), 'is not the theme of this shop') === false
                || file_get_contents($cssFile) !== 'body{color:#111}') {
                $failures[] = 'somcp_update_theme_css (a first stylesheet): expected it written, the theme not in use - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (a first stylesheet written)');
            }
            [$result, , $written] = $childCall($updateThemeCss, ['theme' => 'somcp-test-child', 'css' => 'body{color:#111}']);
            if (!empty($result['isError']) || ($written['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_theme_css (the same text): expected no change - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (the same text is no change)');
            }
            // The read given back whole, as it is: no change.
            [, , $read] = $childCall($getThemeCss, ['theme' => 'somcp-test-child']);
            [$result, , $written] = $childCall($updateThemeCss, is_array($read) ? $read : []);
            if (!empty($result['isError']) || ($written['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_theme_css (the whole read given back): expected no change - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (the whole read given back is no change)');
            }
            foreach (['@import url(x.css);' => '@import is not taken', 'a{background:url(https://example.com/x.png)}' => 'only an address inside the theme'] as $refused => $line) {
                [$result, $text] = $childCall($updateThemeCss, ['theme' => 'somcp-test-child', 'css' => $refused]);
                if (empty($result['isError']) || strpos($text, $line) === false || file_get_contents($cssFile) !== 'body{color:#111}') {
                    $failures[] = 'somcp_update_theme_css (' . $refused . '): expected it refused, the file unchanged - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (' . $refused . ' refused)');
                }
            }
            [$result] = $childCall($updateThemeCss, ['theme' => 'somcp-test-child', 'css' => 'body{color:#222}']);
            [$restored] = $childCall($updateThemeCss, ['theme' => 'somcp-test-child', 'restore_previous' => true]);
            [, , $css] = $childCall($getThemeCss, ['theme' => 'somcp-test-child']);
            if (!empty($result['isError']) || !empty($restored['isError']) || ($css['css'] ?? null) !== 'body{color:#111}'
                || ($css['previous_kept'] ?? null) !== true) {
                $failures[] = 'somcp_update_theme_css (restore_previous): expected the first stylesheet back - ' . excerpt($restored);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (the previous stylesheet put back)');
            }
        }
        // Another stylesheet of the child written (#665): a new one refused
        // without its pages, written for the home page and read back, the
        // same call again as no change, moved to the product page in print;
        // then, from Classic, the child put in place and the stylesheet moved
        // to the category page, which the configuration the storefront reads
        // follows. theme.yml, the files and the theme of the shop are put back
        // whatever happens.
        if ($updateThemeCss !== null && $getThemeCss !== null && is_file($childDir . 'config/theme.yml')) {
            $calls += 6;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $useChild = $registry->get('somcp_use_theme');
            $shopTheme = (string) $context->shop->theme_name;
            $placed = false;
            $declaredOf = static function (array $css): array {
                $found = [];
                foreach ($css as $page => $entries) {
                    foreach ((array) $entries as $entry) {
                        if (($entry['path'] ?? null) === 'assets/css/home.css') {
                            $found[] = [(string) $page, $entry['id'] ?? null, $entry['media'] ?? null, $entry['priority'] ?? null];
                        }
                    }
                }

                return $found;
            };
            try {
                [$result, $text] = $childCall($updateThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css', 'css' => 'h2{color:#333}']);
                clearstatcache();
                if (empty($result['isError']) || strpos($text, 'pages: required for the new stylesheet home.css') === false || is_file($childDir . 'assets/css/home.css')) {
                    $failures[] = 'somcp_update_theme_css (a new stylesheet without pages): expected it refused, no file - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (a new stylesheet without pages refused)');
                }
                $home = ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css', 'css' => 'h2{color:#333}', 'pages' => [['page' => 'index']]];
                [$result, , $written] = $childCall($updateThemeCss, $home);
                [, , $read] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css']);
                $listed = null;
                foreach ($read['stylesheets'] ?? [] as $sheet) {
                    if (($sheet['file'] ?? null) === 'home.css') {
                        $listed = $sheet['pages'] ?? null;
                    }
                }
                $yaml = Symfony\Component\Yaml\Yaml::parseFile($ymlFile);
                if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || ($written['stylesheet'] ?? null) !== 'home.css'
                    || ($written['pages'] ?? null) !== [['page' => 'index', 'media' => 'all', 'priority' => 50]]
                    || ($read['css'] ?? null) !== 'h2{color:#333}' || $listed !== [['page' => 'index', 'media' => 'all', 'priority' => 50]]
                    || $declaredOf($yaml['assets']['css'] ?? []) !== [['index', 'home', 'all', 50]] || ($yaml['assets']['use_parent_assets'] ?? null) !== true) {
                    $failures[] = 'somcp_update_theme_css (a new stylesheet for the home page): expected it written and declared - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (a new stylesheet written for the home page)');
                }
                [$result, , $written] = $childCall($updateThemeCss, $home);
                if (!empty($result['isError']) || ($written['changed'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_css (the same stylesheet and pages): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (the same stylesheet and pages is no change)');
                }
                [$result, , $written] = $childCall($updateThemeCss, ['pages' => [['page' => 'product', 'media' => 'print']]] + $home);
                $yaml = Symfony\Component\Yaml\Yaml::parseFile($ymlFile);
                if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
                    || $declaredOf($yaml['assets']['css'] ?? []) !== [['product', 'home', 'print', 50]] || isset($yaml['assets']['css']['index'])) {
                    $failures[] = 'somcp_update_theme_css (the stylesheet moved to the product page): expected the home page left - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (the stylesheet moved to the product page in print)');
                }
                if ($useChild !== null && $shopTheme === 'classic') {
                    $calls += 2;
                    [$result] = $childCall($useChild, ['name' => 'somcp-test-child']);
                    $placed = true;
                    [$moved, , $written] = $childCall($updateThemeCss, ['pages' => [['page' => 'category', 'priority' => 200]]] + $home);
                    $jsonFile = _PS_CONFIG_DIR_ . 'themes/somcp-test-child/shop' . (int) $context->shop->id . '.json';
                    $json = is_file($jsonFile) ? json_decode((string) file_get_contents($jsonFile), true) : null;
                    $yaml = Symfony\Component\Yaml\Yaml::parseFile($ymlFile);
                    if (!empty($result['isError']) || !empty($moved['isError']) || ($written['changed'] ?? null) !== true || !is_array($json)
                        || $declaredOf($json['assets']['css'] ?? []) !== [['category', 'home', 'all', 200]]
                        || $declaredOf($yaml['assets']['css'] ?? []) !== [['category', 'home', 'all', 200]]) {
                        $failures[] = 'somcp_update_theme_css (the child in place): expected shop' . (int) $context->shop->id . '.json to follow theme.yml - ' . excerpt($moved);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_update_theme_css (the configuration of the child in place follows)');
                    }
                }
                // The stylesheet removed (#667): its declarations leave
                // theme.yml and, with the child in place, the configuration
                // the storefront reads; its text is kept as the previous
                // version, a second call answers it unknown, and the answer
                // given back to somcp_update_theme_css puts it back the same.
                $deleteThemeCss = $registry->get('somcp_delete_theme_css');
                if ($deleteThemeCss !== null) {
                    $calls += 3;
                    [, , $before] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css']);
                    [$result, , $deleted] = $childCall($deleteThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css']);
                    [, , $after] = $childCall($getThemeCss, ['theme' => 'somcp-test-child']);
                    $yaml = Symfony\Component\Yaml\Yaml::parseFile($ymlFile);
                    $jsonFile = _PS_CONFIG_DIR_ . 'themes/somcp-test-child/shop' . (int) $context->shop->id . '.json';
                    $json = $placed && is_file($jsonFile) ? json_decode((string) file_get_contents($jsonFile), true) : null;
                    clearstatcache();
                    if (!empty($result['isError']) || ($deleted['deleted'] ?? null) !== true || ($deleted['stylesheet'] ?? null) !== 'home.css'
                        || ($deleted['css'] ?? null) !== 'h2{color:#333}' || ($deleted['pages'] ?? null) !== ($before['stylesheets'][1]['pages'] ?? false)
                        || ($deleted['previous_kept'] ?? null) !== true
                        || array_column($after['stylesheets'] ?? [], 'file') !== ['custom.css']
                        || $declaredOf($yaml['assets']['css'] ?? []) !== [] || is_file($childDir . 'assets/css/home.css')
                        || (string) @file_get_contents($childDir . 'assets/css/home.previous.css') !== 'h2{color:#333}'
                        || ($placed && (!is_array($json) || $declaredOf($json['assets']['css'] ?? []) !== []))) {
                        $failures[] = 'somcp_delete_theme_css (a stylesheet removed): expected its declarations gone and its text kept - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_css (a stylesheet removed, its text kept)');
                    }
                    // With the theme object the read answered (#684), which
                    // the removal takes as the name: the stylesheet alone is refused.
                    [$result, $text] = $childCall($deleteThemeCss, ['theme' => $after['theme'] ?? 'somcp-test-child', 'stylesheet' => 'home.css']);
                    if (empty($result['isError']) || !is_array($after['theme'] ?? null) || strpos($text, 'theme:') !== false || strpos($text, 'theme.') !== false
                        || strpos($text, 'stylesheet: no stylesheet of this shop has the stylesheets[].file home.css') === false) {
                        $failures[] = 'somcp_delete_theme_css (a second call): expected the stylesheet unknown - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_css (a second call answers it unknown)');
                    }
                    [$result, , $back] = $childCall($updateThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css', 'css' => $deleted['css'] ?? '', 'pages' => $deleted['pages'] ?? []]);
                    [, , $again] = $childCall($getThemeCss, ['theme' => 'somcp-test-child', 'stylesheet' => 'home.css']);
                    if (!empty($result['isError']) || ($again['css'] ?? null) !== 'h2{color:#333}' || ($again['stylesheets'][1]['file'] ?? null) !== 'home.css' || ($again['stylesheets'][1]['pages'] ?? null) !== ($before['stylesheets'][1]['pages'] ?? false)) {
                        $failures[] = 'somcp_delete_theme_css (put back by somcp_update_theme_css): expected the same stylesheet and pages - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_css (put back with its answer)');
                    }
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_update_theme_css (another stylesheet): ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                if ($placed) {
                    $childCall($useChild, ['name' => 'classic']);
                    if ((string) Db::getInstance()->getValue('SELECT `theme_name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `id_shop` = ' . (int) $context->shop->id) !== 'classic') {
                        Db::getInstance()->update('shop', ['theme_name' => 'classic'], '`id_shop` = ' . (int) $context->shop->id);
                        $context->shop->theme_name = 'classic';
                    }
                }
                file_put_contents($ymlFile, $ymlKept);
                @unlink($childDir . 'assets/css/home.css');
                @unlink($childDir . 'assets/css/home.previous.css');
                // The configuration the storefront read while the child was
                // in place holds the declarations just removed.
                foreach (glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: [] as $json) {
                    @unlink($json);
                }
            }
        }
        // What the child sets when it is enabled (#680): just made, the
        // blocks of its parent and nothing else; then its theme.yml written
        // by hand without one required image type, with a hook created, a
        // module taken off a hook and a block of the wrong shape: each read
        // and named; then theme.yml put back. The blocks are read from
        // theme.yml as enabling reads it (#691): the configuration the core
        // keeps in JSON is left stale on purpose for the second read.
        $getThemeConfig = $registry->get('somcp_get_theme_config');
        if ($getThemeConfig !== null) {
            $calls += 3;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $forget = static function (): void {
                foreach (glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: [] as $json) {
                    @unlink($json);
                }
            };
            try {
                $forget();
                $parentYaml = Symfony\Component\Yaml\Yaml::parseFile(_PS_ALL_THEMES_DIR_ . 'classic/config/theme.yml');
                [$result, , $read] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                $hooked = [];
                foreach ($read['hooks'] ?? [] as $entry) {
                    $hooked[$entry['hook']] = ['modules' => array_column($entry['modules'], 'module'), 'keeps_other_modules' => $entry['keeps_other_modules']];
                }
                $types = [];
                foreach ($read['image_types'] ?? [] as $type) {
                    $types[$type['name']] = ['width' => $type['width'], 'height' => $type['height'], 'scope' => $type['scope']];
                }
                // Each expectation apart: the parents declare other blocks from
                // one version of PrestaShop to the next, and the start of the
                // answer does not say which one the tool and the file disagree on.
                $parentGlobal = $parentYaml['global_settings'] ?? [];
                $parentTypes = $parentGlobal['image_types'] ?? null;
                // From PrestaShop 9.1 Classic ends the list of each hook with
                // ~, which keeps the modules the theme does not name: the tool
                // answers it apart, in keeps_other_modules, never as a module.
                $parentHooks = [];
                foreach ($parentGlobal['hooks']['modules_to_hook'] ?? [] as $hook => $entries) {
                    $parentHooks[$hook] = [
                        'modules' => array_values(array_filter($entries, static function ($entry): bool {
                            return $entry !== null;
                        })),
                        'keeps_other_modules' => in_array(null, $entries, true),
                    ];
                }
                $expected = [
                    'isError' => [false, !empty($result['isError'])],
                    'differs_from_parent' => [[], $read['differs_from_parent'] ?? null],
                    'missing_required' => [[], $read['missing_required'] ?? null],
                    'malformed' => [[], $read['malformed'] ?? null],
                    'in_use' => [false, $read['in_use'] ?? null],
                    'parent_found' => [true, $read['parent_found'] ?? null],
                    'configuration' => [$parentGlobal['configuration'] ?? null, $read['configuration'] ?? null],
                    // The order of the image types is not looked at, the order
                    // of the hooks and of their modules is.
                    'image_types' => [$parentTypes, $types == $parentTypes ? $parentTypes : $types],
                    'hooks' => [$parentHooks, $hooked],
                ];
                $wrong = $hooked === [] ? ['hooks: none read'] : [];
                foreach ($expected as $block => [$wanted, $got]) {
                    if ($wanted === $got) {
                        continue;
                    }
                    // Only the entries that differ: a whole block is too long
                    // for an annotation. The same entries in another order
                    // leave nothing, so their keys are written instead.
                    if (is_array($wanted) && is_array($got)) {
                        $apart = static function (array $from, array $other): array {
                            return array_filter($from, static function ($value, $key) use ($other): bool {
                                return !array_key_exists($key, $other) || $other[$key] !== $value;
                            }, ARRAY_FILTER_USE_BOTH);
                        };
                        $both = [$apart($wanted, $got), $apart($got, $wanted)];
                        [$wanted, $got] = $both === [[], []] ? [array_keys($wanted), array_keys($got)] : $both;
                    }
                    $wrong[] = $block . ': wanted ' . json_encode($wanted) . ', read ' . json_encode($got);
                }
                if ($wrong !== []) {
                    $failures[] = 'somcp_get_theme_config (the child just made): expected the blocks of its parent - ' . implode(' ; ', $wrong);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_theme_config (the child just made sets what its parent does)');
                }

                $changed = Symfony\Component\Yaml\Yaml::parse($ymlKept);
                unset($changed['global_settings']['image_types']['cart_default']);
                $changed['global_settings']['hooks']['custom_hooks'] = [['name' => 'displaySomcpTest', 'title' => 'Test', 'description' => 'A test hook']];
                // ~ takes every module off the hook.
                $changed['global_settings']['hooks']['modules_to_unhook'] = ['displayHome' => ['ps_banner'], 'displayFooter' => [null]];
                $changed['global_settings']['hooks']['modules_to_hook']['displayTop'] = [null, ['ps_mainmenu' => ['except_pages' => ['category']]]];
                $changed['global_settings']['modules']['to_reset'] = 'ps_banner';
                // The JSON the core would keep of the file as it was, for the
                // installation and for this shop: what the repository answers
                // from now on, and what the tool must not read.
                $staleDir = _PS_CONFIG_DIR_ . 'themes/somcp-test-child/';
                @mkdir($staleDir, 0755, true);
                foreach (['theme.json', 'shop' . (int) $context->shop->id . '.json'] as $stale) {
                    file_put_contents($staleDir . $stale, json_encode(Symfony\Component\Yaml\Yaml::parse($ymlKept)));
                }
                file_put_contents($ymlFile, Symfony\Component\Yaml\Yaml::dump($changed, 8, 2));
                [$result, , $read] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                $top = null;
                foreach ($read['hooks'] ?? [] as $entry) {
                    $top = $entry['hook'] === 'displayTop' ? $entry : $top;
                }
                if (!empty($result['isError']) || ($read['missing_required'] ?? null) !== ['global_settings.image_types.cart_default']
                    || ($read['differs_from_parent'] ?? null) !== ['hooks', 'modules_unhooked', 'custom_hooks', 'image_types']
                    || ($read['modules_unhooked'] ?? null) !== [
                        ['hook' => 'displayHome', 'modules' => ['ps_banner'], 'all_modules' => false],
                        ['hook' => 'displayFooter', 'modules' => [], 'all_modules' => true],
                    ]
                    || ($read['custom_hooks'][0]['name'] ?? null) !== 'displaySomcpTest'
                    || $top !== ['hook' => 'displayTop', 'modules' => [['module' => 'ps_mainmenu', 'exceptions' => ['category']]], 'keeps_other_modules' => true]
                    || ($read['malformed'] ?? null) !== ['modules_to_reset'] || ($read['modules_to_reset'] ?? null) !== []) {
                    $failures[] = 'somcp_get_theme_config (the child changed by hand): expected each change read from theme.yml and named - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_theme_config (what differs, what is missing and what is malformed, read from theme.yml)');
                }
                // A theme.yml that is no YAML: refused, naming the file.
                file_put_contents($ymlFile, "name: [unclosed");
                [$result, $text] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                if (empty($result['isError']) || strpos($text, 'theme: the configuration of somcp-test-child (config/theme.yml) cannot be read') === false) {
                    $failures[] = 'somcp_get_theme_config (a theme.yml that cannot be read): expected refused, naming the file - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_theme_config (a theme.yml that cannot be read refused)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_get_theme_config: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                $forget();
            }
        }
        // The modules the child puts on a hook when it is enabled (#685):
        // displayHome set to two modules and read back, in theme.yml and in
        // the copies the core keeps; pages on a module refused; the same
        // again no change; previous given back; keeps_other_modules alone;
        // a child without global_settings given its parent's whole; the hook
        // taken out; and what a module leaves elsewhere. theme.yml put back.
        $updateThemeHooks = $registry->get('somcp_update_theme_hooks');
        if ($updateThemeHooks !== null && $getThemeConfig !== null
            && is_dir(_PS_MODULE_DIR_ . 'ps_banner') && is_dir(_PS_MODULE_DIR_ . 'ps_customtext')) {
            $calls += 12;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $copies = static function (): array {
                return glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: [];
            };
            // displayHome as theme.yml and each copy hold it.
            $stored = static function () use ($ymlFile, $copies): array {
                $held = [Symfony\Component\Yaml\Yaml::parseFile($ymlFile)['global_settings']['hooks']['modules_to_hook']['displayHome'] ?? 'none'];
                foreach ($copies() as $json) {
                    $held[] = json_decode((string) file_get_contents($json), true)['global_settings']['hooks']['modules_to_hook']['displayHome'] ?? 'none';
                }

                return array_values(array_unique($held, SORT_REGULAR));
            };
            $homeOf = static function () use ($childCall, $getThemeConfig): ?array {
                [, , $read] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                foreach ($read['hooks'] ?? [] as $entry) {
                    if ($entry['hook'] === 'displayHome') {
                        return $entry;
                    }
                }

                return null;
            };
            $home = ['theme' => 'somcp-test-child', 'hook' => 'displayHome'];
            $two = [['module' => 'ps_banner', 'exceptions' => []], ['module' => 'ps_customtext', 'exceptions' => []]];
            try {
                $before = $homeOf();
                $keeps = (bool) ($before['keeps_other_modules'] ?? false);
                [$result, , $set] = $childCall($updateThemeHooks, $home + ['modules' => [['module' => 'ps_banner'], ['module' => 'ps_customtext']]]);
                $wanted = ['hook' => 'displayHome', 'modules' => $two, 'keeps_other_modules' => $keeps];
                if (!empty($result['isError']) || ($set['updated'] ?? null) !== true || ($set['previous'] ?? null) !== $before || ($set['entry'] ?? null) !== $wanted
                    || $homeOf() !== $wanted || $stored() !== [$keeps ? ['ps_banner', 'ps_customtext', null] : ['ps_banner', 'ps_customtext']]
                    || ($set['applies'] ?? null) !== 'when the theme is enabled with somcp_use_theme' || !is_array($set['unhooked_elsewhere'] ?? null)) {
                    $failures[] = 'somcp_update_theme_hooks (displayHome set to two modules): expected them read back, in theme.yml and in each copy - ' . json_encode($stored()) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (a hook set, read back, in theme.yml and in the copies the core keeps)');
                }
                [$result, $text] = $childCall($updateThemeHooks, $home + ['modules' => [['module' => 'ps_banner', 'exceptions' => ['category']]]]);
                if (empty($result['isError']) || strpos($text, 'modules[0].exceptions: set the pages with somcp_update_module_exceptions once the theme is enabled') === false || $homeOf() !== $wanted) {
                    $failures[] = 'somcp_update_theme_hooks (pages on a module): expected refused, naming it - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (pages on a module refused)');
                }
                // The entry of the read given back as it was.
                [$result, , $same] = $childCall($updateThemeHooks, ['theme' => 'somcp-test-child'] + $wanted);
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false || ($same['entry'] ?? null) !== $wanted) {
                    $failures[] = 'somcp_update_theme_hooks (the entry of the read given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (the entry of the read given back is no change)');
                }
                [$result] = $childCall($updateThemeHooks, ['theme' => 'somcp-test-child'] + (array) ($set['previous'] ?? []));
                if (!empty($result['isError']) || $before === null || $homeOf() !== $before) {
                    $failures[] = 'somcp_update_theme_hooks (previous given back): expected the entry of the parent again - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (previous given back undoes the change)');
                }
                // keeps_other_modules alone: ~ written last, then taken out,
                // the modules as they were.
                [$result, , $kept] = $childCall($updateThemeHooks, $home + ['keeps_other_modules' => true]);
                $last = $stored()[0] ?? [];
                [$off, , $dropped] = $childCall($updateThemeHooks, $home + ['keeps_other_modules' => false]);
                if (!empty($result['isError']) || !empty($off['isError']) || !is_array($last) || end($last) !== null
                    || ($kept['entry']['modules'] ?? null) !== ($before['modules'] ?? false) || ($kept['entry']['keeps_other_modules'] ?? null) !== true
                    || in_array(null, (array) ($stored()[0] ?? [null]), true)
                    || ($homeOf()['modules'] ?? null) !== ($before['modules'] ?? false) || ($homeOf()['keeps_other_modules'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_hooks (keeps_other_modules alone): expected ~ last then gone, the modules kept - ' . json_encode($stored()) . ' ' . excerpt($result) . ' ' . excerpt($off);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (keeps_other_modules alone, on then off)');
                }
                // A child without global_settings has its parent's whole: a
                // write gives it that whole first, then changes the one hook.
                $bare = Symfony\Component\Yaml\Yaml::parse($ymlKept);
                unset($bare['global_settings']);
                file_put_contents($ymlFile, Symfony\Component\Yaml\Yaml::dump($bare, 6, 2));
                array_map('unlink', $copies());
                $parentGlobal = Symfony\Component\Yaml\Yaml::parseFile(_PS_ALL_THEMES_DIR_ . 'classic/config/theme.yml')['global_settings'] ?? [];
                [$result] = $childCall($updateThemeHooks, $home + ['modules' => [['module' => 'ps_banner']]]);
                $written = Symfony\Component\Yaml\Yaml::parseFile($ymlFile)['global_settings'] ?? [];
                $others = static function (array $global): array {
                    unset($global['hooks']['modules_to_hook']['displayHome']);

                    return $global;
                };
                if (!empty($result['isError']) || $parentGlobal === [] || $others($written) != $others($parentGlobal)
                    || array_values(array_filter((array) ($written['hooks']['modules_to_hook']['displayHome'] ?? []))) !== ['ps_banner']) {
                    $failures[] = 'somcp_update_theme_hooks (a child without global_settings): expected its parent\'s whole with the one hook changed - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (a child without global_settings given its parent\'s whole)');
                }
                [$result, , $removed] = $childCall($updateThemeHooks, $home + ['remove' => true]);
                [$again, $text] = $childCall($updateThemeHooks, $home + ['remove' => true]);
                if (!empty($result['isError']) || !is_array($removed) || !array_key_exists('entry', $removed) || $removed['entry'] !== null || $stored() !== ['none']
                    || empty($again['isError']) || strpos($text, 'remove: the theme does not set displayHome') === false) {
                    $failures[] = 'somcp_update_theme_hooks (remove): expected the hook out of the list, then refused - ' . excerpt($result) . ' ' . excerpt($again);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (a hook taken out of the list, a second call refused)');
                }
                // ps_banner now listed on displayFooterBefore alone: enabling
                // the theme takes it off every other display hook it is on.
                [$result, , $moved] = $childCall($updateThemeHooks, ['theme' => 'somcp-test-child', 'hook' => 'displayFooterBefore', 'modules' => [['module' => 'ps_banner']]]);
                $listedOn = [];
                foreach (Symfony\Component\Yaml\Yaml::parseFile($ymlFile)['global_settings']['hooks']['modules_to_hook'] ?? [] as $hook => $modules) {
                    if (in_array('ps_banner', (array) $modules, true)) {
                        $listedOn[] = strtolower((string) $hook);
                    }
                }
                $elsewhere = [];
                foreach (Db::getInstance()->executeS(
                    'SELECT h.`name` FROM `' . _DB_PREFIX_ . 'hook_module` hm INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
                    . ' INNER JOIN `' . _DB_PREFIX_ . 'module` m ON m.`id_module` = hm.`id_module`'
                    . ' WHERE hm.`id_shop` = ' . (int) $context->shop->id . ' AND m.`name` = \'ps_banner\' ORDER BY h.`name` ASC'
                ) ?: [] as $row) {
                    if (Hook::isDisplayHookName((string) $row['name']) && !in_array(strtolower((string) $row['name']), $listedOn, true)) {
                        $elsewhere[] = (string) $row['name'];
                    }
                }
                if (!empty($result['isError']) || $listedOn === [] || ($moved['unhooked_elsewhere'] ?? null) !== ($elsewhere === [] ? [] : [['module' => 'ps_banner', 'hooks' => $elsewhere]])) {
                    $failures[] = 'somcp_update_theme_hooks (a module the theme lists on one hook only): expected unhooked_elsewhere ' . json_encode($elsewhere) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (what a module leaves elsewhere named)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_update_theme_hooks: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                array_map('unlink', $copies());
            }
        }
        // A hook the child creates (#701): declared with its three keys, in
        // theme.yml and in the copies the core keeps; the same again no
        // change; modules put there before the shop has it; the title alone
        // changed, the description and the place kept; one the shop already
        // has; one taken out, the others kept, then put back. The theme is
        // never enabled, theme.yml put back.
        $updateThemeCustomHook = $registry->get('somcp_update_theme_custom_hook');
        if ($updateThemeCustomHook !== null && $updateThemeHooks !== null && $getThemeConfig !== null && is_dir(_PS_MODULE_DIR_ . 'ps_linklist')) {
            $calls += 12;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            // The list as theme.yml and each copy hold it.
            $storedHooks = static function () use ($ymlFile): array {
                $held = [Symfony\Component\Yaml\Yaml::parseFile($ymlFile)['global_settings']['hooks']['custom_hooks'] ?? 'none'];
                foreach (glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: [] as $json) {
                    $held[] = json_decode((string) file_get_contents($json), true)['global_settings']['hooks']['custom_hooks'] ?? 'none';
                }

                return array_values(array_unique($held, SORT_REGULAR));
            };
            $place = ['theme' => 'somcp-test-child', 'name' => 'displaySomcpTest'];
            $first = ['name' => 'displaySomcpTest', 'title' => 'Test place', 'description' => ''];
            try {
                [$result, , $set] = $childCall($updateThemeCustomHook, $place + ['title' => 'Test place']);
                [, , $read] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                if (!empty($result['isError']) || ($set['updated'] ?? null) !== true || !is_array($set) || !array_key_exists('previous', $set) || $set['previous'] !== null
                    || ($set['entry'] ?? null) !== $first || $storedHooks() !== [[$first]] || ($read['custom_hooks'] ?? null) !== [$first]
                    || ($set['exists_on_shop'] ?? null) !== false || !array_key_exists('modules', $set) || $set['modules'] !== null
                    || ($set['in_template'] ?? null) !== '{hook h=\'displaySomcpTest\'}') {
                    $failures[] = 'somcp_update_theme_custom_hook (a new hook): expected its three keys read back, in theme.yml and in each copy - ' . json_encode($storedHooks()) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_custom_hook (a new hook written, read back, in theme.yml and in the copies the core keeps)');
                }
                // The entry of the read given back as it was.
                [$result, , $same] = $childCall($updateThemeCustomHook, ['theme' => 'somcp-test-child'] + $first);
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false || ($same['entry'] ?? null) !== $first) {
                    $failures[] = 'somcp_update_theme_custom_hook (the entry of the read given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_custom_hook (the entry of the read given back is no change)');
                }
                // The shop has the hook only once the theme is enabled:
                // modules are put there before.
                [$hooked] = $childCall($updateThemeHooks, ['theme' => 'somcp-test-child', 'hook' => 'displaySomcpTest', 'modules' => [['module' => 'ps_linklist']]]);
                [$second] = $childCall($updateThemeCustomHook, ['theme' => 'somcp-test-child', 'name' => 'displaySomcpOther', 'title' => 'Other', 'description' => 'Kept']);
                [$result, , $renamed] = $childCall($updateThemeCustomHook, $place + ['description' => 'Under the slider']);
                [$titled, , $retitled] = $childCall($updateThemeCustomHook, $place + ['title' => 'New title']);
                $now = ['name' => 'displaySomcpTest', 'title' => 'New title', 'description' => 'Under the slider'];
                $other = ['name' => 'displaySomcpOther', 'title' => 'Other', 'description' => 'Kept'];
                $modules = ['hook' => 'displaySomcpTest', 'modules' => [['module' => 'ps_linklist', 'exceptions' => []]], 'keeps_other_modules' => false];
                if (!empty($hooked['isError']) || !empty($second['isError']) || !empty($result['isError']) || !empty($titled['isError'])
                    || ($renamed['modules'] ?? null) !== $modules || ($retitled['previous'] ?? null) !== array_merge($now, ['title' => 'Test place'])
                    || $storedHooks() !== [[$now, $other]]) {
                    $failures[] = 'somcp_update_theme_custom_hook (the title alone, modules on the hook): expected the rest and the place kept - ' . json_encode($storedHooks()) . ' ' . excerpt($hooked) . ' ' . excerpt($titled);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_custom_hook (a text alone changed, the rest and the place kept, the modules put there named)');
                }
                [$result, , $home] = $childCall($updateThemeCustomHook, ['theme' => 'somcp-test-child', 'name' => 'displayHome', 'title' => 'Home']);
                if (!empty($result['isError']) || ($home['exists_on_shop'] ?? null) !== true) {
                    $failures[] = 'somcp_update_theme_custom_hook (displayHome): expected exists_on_shop true - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_custom_hook (a hook the shop already has said)');
                }
                [$dropped] = $childCall($updateThemeCustomHook, ['theme' => 'somcp-test-child', 'name' => 'displayHome', 'remove' => true]);
                [$result, , $removed] = $childCall($updateThemeCustomHook, $place + ['remove' => true]);
                $left = $storedHooks();
                [$again, $text] = $childCall($updateThemeCustomHook, $place + ['remove' => true]);
                if (!empty($dropped['isError']) || !empty($result['isError']) || ($removed['previous'] ?? null) !== $now || $left !== [[$other]]
                    || strpos((string) ($removed['warning'] ?? ''), 'displaySomcpTest still has modules in the theme: take it out with somcp_update_theme_hooks') !== 0
                    || empty($again['isError']) || strpos($text, 'remove: the theme does not create displaySomcpTest') === false) {
                    $failures[] = 'somcp_update_theme_custom_hook (remove): expected the hook out, the other kept, the modules left there said, then refused - ' . json_encode($left) . ' ' . excerpt($result) . ' ' . excerpt($again);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_custom_hook (a hook taken out, the other kept, a second call refused)');
                }
                [$result] = $childCall($updateThemeCustomHook, ['theme' => 'somcp-test-child'] + (array) ($removed['previous'] ?? []));
                if (!empty($result['isError']) || $storedHooks() !== [[$other, $now]]) {
                    $failures[] = 'somcp_update_theme_custom_hook (previous given back): expected the hook again - ' . json_encode($storedHooks()) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_custom_hook (previous given back undoes the change)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_update_theme_custom_hook: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                array_map('unlink', glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: []);
            }
        }
        // An image size of the child (#687): a new one written and read
        // back, in theme.yml and in the copies the core keeps; the same again
        // no change; one side of an existing size changed, the rest kept;
        // previous given back; the new size taken out; a required one never.
        $updateThemeImageType = $registry->get('somcp_update_theme_image_type');
        if ($updateThemeImageType !== null && $getThemeConfig !== null) {
            $calls += 7;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $typeOf = static function (string $name) use ($childCall, $getThemeConfig): ?array {
                [, , $read] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                foreach ($read['image_types'] ?? [] as $type) {
                    if ($type['name'] === $name) {
                        return $type;
                    }
                }

                return null;
            };
            // The size as theme.yml and each copy hold it.
            $storedType = static function (string $name) use ($ymlFile): array {
                $held = [Symfony\Component\Yaml\Yaml::parseFile($ymlFile)['global_settings']['image_types'][$name] ?? 'none'];
                foreach (glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: [] as $json) {
                    $held[] = json_decode((string) file_get_contents($json), true)['global_settings']['image_types'][$name] ?? 'none';
                }

                return array_values(array_unique($held, SORT_REGULAR));
            };
            $new = ['theme' => 'somcp-test-child', 'name' => 'somcp_test', 'width' => 300, 'height' => 200, 'scope' => ['products', 'categories']];
            $wanted = ['name' => 'somcp_test', 'width' => 300, 'height' => 200, 'scope' => ['products', 'categories'], 'image_fitment' => null];
            // PrestaShop 9.0 and 9.1 keep the sizes by theme, the others
            // replace them all.
            $replaces = !Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'image_type` LIKE \'theme_name\'');
            try {
                [$result, , $set] = $childCall($updateThemeImageType, $new);
                if (!empty($result['isError']) || ($set['updated'] ?? null) !== true || !is_array($set) || !array_key_exists('previous', $set) || $set['previous'] !== null
                    || ($set['entry'] ?? null) !== $wanted || $typeOf('somcp_test') !== $wanted
                    || $storedType('somcp_test') !== [['width' => 300, 'height' => 200, 'scope' => ['products', 'categories']]]
                    || ($set['replaces_shop_sizes'] ?? null) !== $replaces) {
                    $failures[] = 'somcp_update_theme_image_type (a new size): expected it read back, in theme.yml and in each copy - ' . json_encode($storedType('somcp_test')) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (a new size written, read back, in theme.yml and in the copies the core keeps)');
                }
                // The entry of the read given back as it was.
                [$result, , $same] = $childCall($updateThemeImageType, ['theme' => 'somcp-test-child'] + $wanted);
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false || ($same['entry'] ?? null) !== $wanted) {
                    $failures[] = 'somcp_update_theme_image_type (the entry of the read given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (the entry of the read given back is no change)');
                }
                $homeBefore = $typeOf('home_default');
                [$result, , $wider] = $childCall($updateThemeImageType, ['theme' => 'somcp-test-child', 'name' => 'home_default', 'width' => 300]);
                $homeNow = $typeOf('home_default');
                if (!empty($result['isError']) || $homeBefore === null || ($wider['previous'] ?? null) !== $homeBefore
                    || $homeNow !== array_merge($homeBefore, ['width' => 300])) {
                    $failures[] = 'somcp_update_theme_image_type (the width of home_default): expected its height and scope kept - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (one side of a size changed, the rest kept)');
                }
                [$result] = $childCall($updateThemeImageType, ['theme' => 'somcp-test-child'] + (array) ($wider['previous'] ?? []));
                if (!empty($result['isError']) || $typeOf('home_default') !== $homeBefore) {
                    $failures[] = 'somcp_update_theme_image_type (previous given back): expected home_default as it was - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (previous given back undoes the change)');
                }
                [$result, , $removed] = $childCall($updateThemeImageType, ['theme' => 'somcp-test-child', 'name' => 'somcp_test', 'remove' => true]);
                [$again, $text] = $childCall($updateThemeImageType, ['theme' => 'somcp-test-child', 'name' => 'somcp_test', 'remove' => true]);
                if (!empty($result['isError']) || ($removed['previous'] ?? null) !== $wanted || $typeOf('somcp_test') !== null || $storedType('somcp_test') !== ['none']
                    || empty($again['isError']) || strpos($text, 'remove: the theme has no size somcp_test') === false) {
                    $failures[] = 'somcp_update_theme_image_type (remove): expected the size out of the list, then refused - ' . excerpt($result) . ' ' . excerpt($again);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (a size taken out, a second call refused)');
                }
                [$result, $text] = $childCall($updateThemeImageType, ['theme' => 'somcp-test-child', 'name' => 'cart_default', 'remove' => true]);
                if (empty($result['isError']) || strpos($text, 'remove: cart_default is required by PrestaShop to enable a theme') === false || $typeOf('cart_default') === null) {
                    $failures[] = 'somcp_update_theme_image_type (remove on cart_default): expected refused, the size kept - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (a size PrestaShop requires is never taken out)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_update_theme_image_type: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                array_map('unlink', glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: []);
            }
        }
        // The display settings of the child (#688): two written, read back in
        // settings and stored as the core's codes beside the parent's own
        // key; what differs from the shop named; the same again no change;
        // previous given back; a key the tool does not know kept.
        $updateThemeConfiguration = $registry->get('somcp_update_theme_configuration');
        if ($updateThemeConfiguration !== null && $getThemeConfig !== null) {
            $calls += 5;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $mapOf = static function () use ($ymlFile): array {
                return Symfony\Component\Yaml\Yaml::parseFile($ymlFile)['global_settings']['configuration'] ?? [];
            };
            try {
                // A key no tool knows, written by hand: it must survive.
                $withOwn = Symfony\Component\Yaml\Yaml::parse($ymlKept);
                $withOwn['global_settings']['configuration']['PS_SOMCP_TEST'] = 1;
                file_put_contents($ymlFile, Symfony\Component\Yaml\Yaml::dump($withOwn, 6, 2));
                array_map('unlink', glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: []);
                [, , $read] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                $settingsBefore = (array) ($read['settings'] ?? ['unread' => true]);
                $two = ['products_per_page' => 24, 'default_order_way' => 'desc'];
                // The theme object of the read, given back as the name.
                [$result, , $set] = $childCall($updateThemeConfiguration, ['theme' => $read['theme'] ?? 'somcp-test-child', 'settings' => $two]);
                [, , $after] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                $map = $mapOf();
                $shopPerPage = (int) Configuration::get('PS_PRODUCTS_PER_PAGE');
                $named = array_column($set['differs_from_shop'] ?? [], 'field');
                if (!empty($result['isError']) || ($set['updated'] ?? null) !== true
                    || ($map['PS_PRODUCTS_PER_PAGE'] ?? null) !== 24 || ($map['PS_PRODUCTS_ORDER_WAY'] ?? null) !== 1
                    || ($map['PS_IMAGE_QUALITY'] ?? null) !== 'png' || ($map['PS_SOMCP_TEST'] ?? null) !== 1
                    || (array) ($after['settings'] ?? []) != $two + $settingsBefore || ($set['settings'] ?? null) != ($after['settings'] ?? false)
                    || ($set['previous'] ?? null) !== ['products_per_page' => null, 'default_order_way' => null]
                    || ($set['changes'][0] ?? null) !== ['field' => 'products_per_page', 'old' => null, 'new' => 24]
                    || in_array('products_per_page', $named, true) !== ($shopPerPage !== 24)) {
                    $failures[] = 'somcp_update_theme_configuration (two display settings): expected them stored as codes, read back, the other keys kept - ' . json_encode($map) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_configuration (two settings written, read back, the keys it does not know kept)');
                }
                // The settings of the read given back as they are.
                [$result, , $same] = $childCall($updateThemeConfiguration, ['theme' => 'somcp-test-child', 'settings' => (array) ($after['settings'] ?? $two)]);
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_configuration (the settings of the read given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_configuration (the settings of the read given back are no change)');
                }
                [$result, $text] = $childCall($updateThemeConfiguration, ['theme' => 'somcp-test-child', 'settings' => ['products_per_page' => 0, 'PS_SHOP_ENABLE' => 0]]);
                if (empty($result['isError']) || strpos($text, 'settings.products_per_page: a number of products, 1 or more') === false
                    || strpos($text, 'settings.PS_SHOP_ENABLE: not a field of this tool') === false || ($mapOf()['PS_PRODUCTS_PER_PAGE'] ?? null) !== 24) {
                    $failures[] = 'somcp_update_theme_configuration (a wrong value and a key by its name): expected both refused, nothing written - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_configuration (a wrong value and a configuration key by its name refused)');
                }
                [$result] = $childCall($updateThemeConfiguration, ['theme' => 'somcp-test-child', 'settings' => (array) ($set['previous'] ?? [])]);
                $map = $mapOf();
                [, , $undone] = $childCall($getThemeConfig, ['theme' => 'somcp-test-child']);
                if (!empty($result['isError']) || array_key_exists('PS_PRODUCTS_PER_PAGE', $map) || array_key_exists('PS_PRODUCTS_ORDER_WAY', $map)
                    || ($map['PS_IMAGE_QUALITY'] ?? null) !== 'png' || ($map['PS_SOMCP_TEST'] ?? null) !== 1 || (array) ($undone['settings'] ?? []) != $settingsBefore) {
                    $failures[] = 'somcp_update_theme_configuration (previous given back): expected both settings out, the rest kept - ' . json_encode($map) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_configuration (previous given back takes the settings out)');
                }
                // The base format, the one setting of Design > Image Settings.
                [$result, , $format] = $childCall($updateThemeConfiguration, ['theme' => 'somcp-test-child', 'settings' => ['image_base_format' => 'jpg']]);
                if (!empty($result['isError']) || ($mapOf()['PS_IMAGE_QUALITY'] ?? null) !== 'jpg' || ($format['changes'][0] ?? null) !== ['field' => 'image_base_format', 'old' => 'png', 'new' => 'jpg']) {
                    $failures[] = 'somcp_update_theme_configuration (the base format): expected jpg written - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_configuration (the base format of the pictures)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_update_theme_configuration: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                array_map('unlink', glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: []);
            }
        }
        // The modules the child enables, disables and resets (#693): one the
        // parent hooks refused in the list to disable; a reset and a module
        // disabled on leave written, read back, named in on_this_shop and in
        // the warning; the same again no change; previous given back; this
        // module and a payment module refused. The theme is never enabled.
        $updateThemeModules = $registry->get('somcp_update_theme_modules');
        if ($updateThemeModules !== null && $getThemeConfig !== null && is_dir(_PS_MODULE_DIR_ . 'ps_banner')) {
            $calls += 5;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $child = ['theme' => 'somcp-test-child'];
            try {
                // A module the parent hooks, read from its file.
                $hookedByParent = null;
                foreach (Symfony\Component\Yaml\Yaml::parseFile(_PS_ALL_THEMES_DIR_ . 'classic/config/theme.yml')['global_settings']['hooks']['modules_to_hook'] ?? [] as $entries) {
                    foreach ((array) $entries as $entry) {
                        if ($hookedByParent === null && is_string($entry) && is_dir(_PS_MODULE_DIR_ . $entry)) {
                            $hookedByParent = $entry;
                        }
                    }
                }
                [$result, $text] = $childCall($updateThemeModules, $child + ['modules_to_disable' => [(string) $hookedByParent]]);
                if ($hookedByParent === null || empty($result['isError'])
                    || strpos($text, 'modules_to_disable[0]: ' . $hookedByParent . ' is enabled or hooked by the theme too, it would end enabled') === false) {
                    $failures[] = 'somcp_update_theme_modules (a module the parent hooks, to disable): expected refused, named - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (a module the theme hooks is not disabled by it)');
                }
                [, , $read] = $childCall($getThemeConfig, $child);
                $lists = ['modules_to_reset' => ['ps_banner'], 'modules_disabled_on_leave' => ['ps_banner']];
                [$result, , $set] = $childCall($updateThemeModules, ['theme' => $read['theme'] ?? 'somcp-test-child'] + $lists);
                [, , $after] = $childCall($getThemeConfig, $child);
                $yaml = Symfony\Component\Yaml\Yaml::parseFile($ymlFile);
                $installed = (bool) Module::getModuleIdByName('ps_banner');
                if (!empty($result['isError']) || ($set['updated'] ?? null) !== true
                    || ($yaml['global_settings']['modules']['to_reset'] ?? null) !== ['ps_banner'] || ($yaml['dependencies']['modules'] ?? null) !== ['ps_banner']
                    || ($after['modules_to_reset'] ?? null) !== ['ps_banner'] || ($after['modules_disabled_on_leave'] ?? null) !== ['ps_banner']
                    || ($after['modules_to_enable'] ?? null) !== ($read['modules_to_enable'] ?? false)
                    || ($set['previous'] ?? null) !== ['modules_to_reset' => [], 'modules_disabled_on_leave' => []]
                    || ($set['on_this_shop']['resets'] ?? null) !== ($installed ? ['ps_banner'] : [])
                    || ($installed && strpos((string) ($set['warning'] ?? ''), 'ps_banner will be reset: their settings and what they stored are lost.') === false)) {
                    $failures[] = 'somcp_update_theme_modules (a reset and a module disabled on leave): expected both written, read back and named - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (two lists written, read back, the reset named in on_this_shop and the warning)');
                }
                // The lists of the read given back as they are.
                [$result, , $same] = $childCall($updateThemeModules, $child + array_intersect_key((array) $after, array_flip(['modules_to_enable', 'modules_to_disable', 'modules_to_reset', 'modules_disabled_on_leave'])));
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_modules (the lists of the read given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (the lists of the read given back are no change)');
                }
                [$result] = $childCall($updateThemeModules, $child + (array) ($set['previous'] ?? []));
                $yaml = Symfony\Component\Yaml\Yaml::parseFile($ymlFile);
                if (!empty($result['isError']) || isset($yaml['global_settings']['modules']['to_reset']) || isset($yaml['dependencies']['modules'])
                    || ($yaml['global_settings']['modules']['to_enable'] ?? null) !== (Symfony\Component\Yaml\Yaml::parse($ymlKept)['global_settings']['modules']['to_enable'] ?? null)) {
                    $failures[] = 'somcp_update_theme_modules (previous given back): expected both lists out, the others kept - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (previous given back takes the lists out)');
                }
                $payment = is_dir(_PS_MODULE_DIR_ . 'ps_wirepayment') ? 'ps_wirepayment' : 'ps_checkpayment';
                [$result, $text] = $childCall($updateThemeModules, $child + ['modules_to_reset' => ['somcp'], 'modules_to_disable' => [$payment]]);
                if (empty($result['isError']) || strpos($text, 'modules_to_reset[0]: every connected assistant would lose its access') === false
                    || strpos($text, 'modules_to_disable[0]: a theme does not decide how the shop is paid - ' . $payment) === false) {
                    $failures[] = 'somcp_update_theme_modules (this module and a payment module): expected both refused - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (this module and a payment module refused)');
                }
            } catch (Throwable $e) {
                $failures[] = 'somcp_update_theme_modules: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                file_put_contents($ymlFile, $ymlKept);
                array_map('unlink', glob(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/*.json') ?: []);
            }
        }
        // A configuration that cannot be written (#699), for one list and for
        // three: a folder where the new theme.yml should be, then one where a
        // copy should step aside, which stops the renames after theme.yml was
        // put in place. Refused in the words of the configuration, every file
        // byte for byte as it was. Then each rename refused in turn, a write
        // that works leaving nothing beside, and the theme object of the read
        // taken by the hooks and the image sizes.
        if ($updateThemeModules !== null && $updateThemeHooks !== null && $updateThemeImageType !== null && $getThemeConfig !== null
            && is_dir(_PS_MODULE_DIR_ . 'ps_banner') && is_dir(_PS_MODULE_DIR_ . 'ps_customtext')) {
            $calls += 5;
            $ymlFile = $childDir . 'config/theme.yml';
            $ymlKept = (string) file_get_contents($ymlFile);
            $child = ['theme' => 'somcp-test-child'];
            $confDir = _PS_CONFIG_DIR_ . 'themes/somcp-test-child/';
            $bytes = static function () use ($ymlFile, $confDir): array {
                clearstatcache();
                $held = [];
                foreach (array_merge([$ymlFile], glob($confDir . '*.json') ?: []) as $path) {
                    $held[$path] = (string) file_get_contents($path);
                }

                return $held;
            };
            $beside = static function () use ($childDir, $confDir): array {
                clearstatcache();

                return array_merge(glob($childDir . 'config/*.somcp-*') ?: [], glob($confDir . '*.somcp-*') ?: []);
            };
            $obstacle = '';
            try {
                // The read has the core make its copies.
                [, , $read] = $childCall($getThemeConfig, $child);
                $three = ['modules_to_enable' => ['ps_banner'], 'modules_to_reset' => ['ps_banner'], 'modules_disabled_on_leave' => ['ps_banner']];
                $files = array_keys($bytes());
                $left = [];
                foreach ([$ymlFile . '.somcp-new', end($files) . '.somcp-old'] as $obstacle) {
                    @mkdir($obstacle, 0755);
                    foreach ([['modules_to_reset' => ['ps_banner']], $three] as $lists) {
                        $was = $bytes();
                        [$result, $text] = $childCall($updateThemeModules, $child + $lists);
                        $left[basename($obstacle) . ' ' . count($lists)] = !empty($result['isError']) && $bytes() === $was && $beside() === [$obstacle]
                            && strpos($text, 'The configuration of the theme could not be changed') !== false && strpos($text, 'somcp_get_theme_config') !== false;
                    }
                    @rmdir($obstacle);
                }
                if (in_array(false, $left, true)) {
                    $failures[] = 'somcp_update_theme_modules (a configuration that cannot be written): expected refused, the files as they were - ' . json_encode($left) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (a configuration that cannot be written stays as it was, for one list and for three)');
                }
                // The steps of a write of theme.yml and one copy, with a
                // rename that refuses each in turn.
                $copy = $childDir . 'config/copy.json';
                file_put_contents($copy, '{"kept":true}');
                $left = [];
                foreach ([1, 2, 3, 4] as $refused) {
                    $steps = [];
                    foreach ([$ymlFile, $copy] as $path) {
                        file_put_contents($path . '.somcp-new', 'new');
                        $steps[] = [$path, $path . '.somcp-old'];
                        $steps[] = [$path . '.somcp-new', $path];
                    }
                    $step = 0;
                    $done = SomcpToolUpdateThemeFile::moves($steps, static function (string $from, string $to) use (&$step, $refused): bool {
                        return ++$step !== $refused && @rename($from, $to);
                    });
                    clearstatcache();
                    $left[$refused] = $done === false && file_get_contents($ymlFile) === $ymlKept && file_get_contents($copy) === '{"kept":true}'
                        && !is_file($ymlFile . '.somcp-old') && !is_file($copy . '.somcp-old');
                    @unlink($ymlFile . '.somcp-new');
                    @unlink($copy . '.somcp-new');
                }
                @unlink($copy);
                if (in_array(false, $left, true)) {
                    $failures[] = 'SomcpToolUpdateThemeFile::moves (a rename of the configuration refused): expected theme.yml and its copy as they were - ' . json_encode($left);
                } else {
                    printf("  %-6s %s\n", 'ok', 'SomcpToolUpdateThemeFile::moves (a rename of the configuration refused leaves the files)');
                }
                [$result, , $set] = $childCall($updateThemeModules, $child + ['modules_to_reset' => ['ps_banner']]);
                if (!empty($result['isError']) || ($set['updated'] ?? null) !== true || $beside() !== []) {
                    $failures[] = 'somcp_update_theme_modules (a write that works): expected nothing left beside the files - ' . json_encode($beside()) . ' ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_modules (a write that works leaves nothing beside the files)');
                }
                // An entry of the read given back with the theme object:
                // displayHome, whose modules the demo shop has.
                $entry = array_values(array_filter($read['hooks'] ?? [], static function (array $hook): bool {
                    return $hook['hook'] === 'displayHome';
                }))[0] ?? [];
                [$result, , $same] = $childCall($updateThemeHooks, ['theme' => $read['theme'] ?? null] + $entry);
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_hooks (the theme object of the read): expected taken, no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_hooks (the theme object of the read taken)');
                }
                $entry = $read['image_types'][0] ?? [];
                [$result, , $same] = $childCall($updateThemeImageType, ['theme' => $read['theme'] ?? null] + $entry);
                if (!empty($result['isError']) || ($same['updated'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_image_type (the theme object of the read): expected taken, no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_image_type (the theme object of the read taken)');
                }
            } catch (Throwable $e) {
                $failures[] = 'SomcpToolGetThemeConfig::writeBlocks: ' . get_class($e) . ' - ' . $e->getMessage();
            } finally {
                if (is_dir($obstacle)) {
                    @rmdir($obstacle);
                }
                @unlink($childDir . 'config/copy.json');
                file_put_contents($ymlFile, $ymlKept);
                array_map('unlink', glob($confDir . '*.json') ?: []);
            }
        }
        // The files of the child (#668): none at first; then an image, its
        // kept version, a font and a name off the pattern: the image and
        // the font listed, the kept version only as previous_kept, the other
        // name only named, the image read back through its download_ref.
        $listThemeFiles = $registry->get('somcp_list_theme_files');
        if ($listThemeFiles !== null) {
            $calls += 3;
            $pin = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAE0lEQVR4nGP4z8DwnwGM/zMwAAAf7gP9NRsAMwAAAABJRU5ErkJggg==');
            try {
                [$result, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child']);
                if (!empty($result['isError']) || ($listed['files'] ?? null) !== [] || ($listed['other_files'] ?? null) !== []
                    || ($listed['theme']['name'] ?? null) !== 'somcp-test-child') {
                    $failures[] = 'somcp_list_theme_files (a child without files): expected two empty lists - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_list_theme_files (a child without files)');
                }
                @mkdir($childDir . 'assets/img', 0755, true);
                @mkdir($childDir . 'assets/fonts', 0755, true);
                file_put_contents($childDir . 'assets/img/pin.png', $pin);
                file_put_contents($childDir . 'assets/img/pin.previous.png', $pin);
                file_put_contents($childDir . 'assets/img/Bad Name.PNG', $pin);
                file_put_contents($childDir . 'assets/fonts/brand.woff2', 'wOF2 shop test');
                [$result, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child']);
                $image = $listed['files'][1] ?? [];
                $bytes = '';
                if (is_string($image['download_ref'] ?? null)) {
                    $query = SomcpDownload::query($image['download_ref']);
                    $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                        ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                        : 'refused';
                    $bytes = is_array($file) ? $file['bytes'] : '';
                }
                if (!empty($result['isError']) || array_column($listed['files'] ?? [], 'file') !== ['brand.woff2', 'pin.png']
                    || ($image['width'] ?? null) !== 2 || ($image['previous_kept'] ?? null) !== true
                    || ($image['in_stylesheet'] ?? null) !== 'url("../img/pin.png")' || ($image['in_template'] ?? null) !== '{$urls.child_img_url}pin.png'
                    || !array_key_exists('width', $listed['files'][0] ?? []) || $listed['files'][0]['width'] !== null || ($listed['files'][0]['in_template'] ?? null) !== '{$urls.child_theme_assets}fonts/brand.woff2'
                    || ($listed['other_files'] ?? null) !== [['folder' => 'img', 'file' => 'Bad Name.PNG']] || $bytes !== $pin) {
                    $failures[] = 'somcp_list_theme_files (an image, a font and a name off the pattern): expected the two listed, the other named - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_list_theme_files (an image and a font listed, read back)');
                }
                [$result, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child', 'folder' => 'fonts']);
                if (!empty($result['isError']) || array_column($listed['files'] ?? [], 'file') !== ['brand.woff2'] || ($listed['other_files'] ?? null) !== []) {
                    $failures[] = 'somcp_list_theme_files (the fonts alone): expected the font alone - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_list_theme_files (the fonts alone)');
                }
            } finally {
                Tools::deleteDirectory($childDir . 'assets/img/');
                Tools::deleteDirectory($childDir . 'assets/fonts/');
            }
        }
        // An image of the child written (#669): pin.png created from a
        // deposit of a 2x2 PNG and listed, replaced by a 3x3 one with the
        // first kept, put back by restore_previous, its download_ref given
        // back alone changing nothing, and a JPEG under a .png name refused
        // with the name to give it. Then (#684) every mistake in one refusal,
        // the folder of the list accepted or refused, and a write or a
        // restore that fails halfway leaving the files as they were. The
        // folder goes whatever happens.
        $updateThemeFile = $registry->get('somcp_update_theme_file');
        if ($updateThemeFile !== null && $listThemeFiles !== null) {
            $calls += 11;
            // Fixed bytes, so the case runs on a shop without GD: a 2x2 PNG,
            // a 3x3 PNG and a 2x2 JPEG.
            $pictures = [
                'png2' => 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAE0lEQVR4nGP4z8DwnwGM/zMwAAAf7gP9NRsAMwAAAABJRU5ErkJggg==',
                'png3' => 'iVBORw0KGgoAAAANSUhEUgAAAAMAAAADCAIAAADZSiLoAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQI12NgwAcAAB4AAW6FRzIAAAAASUVORK5CYII=',
                'jpeg2' => '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAACAAIBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAAA//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AN//Z',
            ];
            $picture = static function (int $size, string $format) use ($pictures): string {
                return (string) base64_decode($pictures[$format . $size]);
            };
            $deposit = static function (string $bytes, string $mime, string $name) use ($updateThemeFile, $employee): array {
                $reference = SomcpUpload::inviteFor((int) $employee->id, $updateThemeFile, 'image');
                $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
                $entered = $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter($invitation, 'data', 'data:' . $mime . ';base64,' . base64_encode($bytes), $name);

                return $entered === '' ? [SomcpUpload::ARG_REF => $reference] : ['url' => 'deposit refused: ' . $entered];
            };
            $small = $picture(2, 'png');
            try {
                [$result, , $written] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'pin.png', 'image' => $deposit($small, 'image/png', 'pin.png')]);
                // Read where the assistant reads it next: the list.
                [, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child', 'folder' => 'img']);
                if (!empty($result['isError']) || ($written['created'] ?? null) !== true || ($written['file']['width'] ?? null) !== 2
                    || !is_array($written) || !array_key_exists('previous_bytes', $written) || $written['previous_bytes'] !== null
                    || array_column($listed['files'] ?? [], 'file') !== ['pin.png'] || ($listed['files'][0]['width'] ?? null) !== 2) {
                    $failures[] = 'somcp_update_theme_file (an image created): expected created and listed with width 2 - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (an image created, listed with width 2)');
                }
                [$result, , $written] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'pin.png', 'image' => $deposit($picture(3, 'png'), 'image/png', 'pin.png')]);
                if (!empty($result['isError']) || ($written['created'] ?? null) !== false || ($written['file']['width'] ?? null) !== 3
                    || ($written['file']['previous_kept'] ?? null) !== true || ($written['previous_bytes'] ?? null) !== strlen($small)) {
                    $failures[] = 'somcp_update_theme_file (an image replaced): expected width 3, the first kept - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (an image replaced, the first kept)');
                }
                [$result, , $written] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'pin.png', 'restore_previous' => true]);
                if (!empty($result['isError']) || ($written['restored'] ?? null) !== true || ($written['file']['width'] ?? null) !== 2) {
                    $failures[] = 'somcp_update_theme_file (restore_previous): expected width 2 back - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (restore_previous)');
                }
                $ref = $written['file']['download_ref'] ?? null;
                [$result, , $written] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'pin.png', 'image' => [SomcpDownload::ARG_REF => $ref]]);
                if (!is_string($ref) || !empty($result['isError']) || ($written['updated'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_file (its download_ref given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (its download_ref given back, no change)');
                }
                [$result] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'pin.png', 'image' => $deposit($picture(2, 'jpeg'), 'image/jpeg', 'pin.jpg')]);
                if (empty($result['isError']) || strpos(excerpt($result), 'name it pin.jpg') === false) {
                    $failures[] = 'somcp_update_theme_file (a JPEG named .png): expected refused with pin.jpg - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a JPEG named .png refused)');
                }
                // Every mistake at once (#684): the theme, the file and the
                // image are named by one refusal.
                [$result, $text] = $childCall($updateThemeFile, ['theme' => 'somcp-no-such-theme', 'file' => '../theme.yml', 'image' => []]);
                if (empty($result['isError']) || strpos($text, 'theme:') === false || strpos($text, 'file:') === false || strpos($text, 'image:') === false) {
                    $failures[] = 'somcp_update_theme_file (a theme, a file and an image all wrong): expected the three named at once - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (every mistake in one refusal)');
                }
                // The folder of the list given back: its own accepted, the
                // other one refused.
                $pinPath = $childDir . 'assets/img/pin.png';
                $pinBytes = (string) @file_get_contents($pinPath);
                [$result, $text] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'folder' => 'fonts', 'file' => 'pin.png', 'restore_previous' => true]);
                if (empty($result['isError']) || strpos($text, 'folder: pin.png goes in img') === false || (string) @file_get_contents($pinPath) !== $pinBytes) {
                    $failures[] = 'somcp_update_theme_file (pin.png with folder fonts): expected refused, nothing changed - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a folder that is not the one of the name refused)');
                }
                // A folder where the kept version should be: nothing to put
                // back, and pin.png keeps its bytes.
                $keptPath = $childDir . 'assets/img/pin.previous.png';
                $keptBytes = (string) @file_get_contents($keptPath);
                @unlink($keptPath);
                @mkdir($keptPath, 0755);
                [$result, $text] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'pin.png', 'restore_previous' => true]);
                @rmdir($keptPath);
                clearstatcache();
                if (empty($result['isError']) || strpos($text, 'Nothing was changed') === false || (string) @file_get_contents($pinPath) !== $pinBytes) {
                    $failures[] = 'somcp_update_theme_file (a folder where the kept version should be): expected refused, pin.png as it was - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a restore that cannot be done leaves the file)');
                }
                file_put_contents($keptPath, $keptBytes);
                // A rename that fails halfway, for a restore then for a
                // write, at each step in turn: the renames that worked are
                // undone, so both files are back under their names. No real
                // rename can be made to fail after another worked, hence the
                // steps of the tool run here with a rename that refuses one.
                $imgDir = $childDir . 'assets/img/';
                $left = [];
                foreach (['restore' => [[$pinPath, $imgDir . '.t'], [$keptPath, $pinPath], [$imgDir . '.t', $keptPath]],
                    'write' => [[$keptPath, $imgDir . '.o'], [$pinPath, $keptPath], [$imgDir . '.n', $pinPath]]] as $kind => $steps) {
                    foreach ([1, 2, 3] as $refused) {
                        file_put_contents($imgDir . '.n', 'new');
                        $step = 0;
                        $done = SomcpToolUpdateThemeFile::moves($steps, static function (string $from, string $to) use (&$step, $refused): bool {
                            return ++$step !== $refused && @rename($from, $to);
                        });
                        clearstatcache();
                        $left[$kind . ' ' . $refused] = $done === false && (string) @file_get_contents($pinPath) === $pinBytes
                            && (string) @file_get_contents($keptPath) === $keptBytes && !is_file($imgDir . '.t') && !is_file($imgDir . '.o');
                    }
                }
                @unlink($imgDir . '.n');
                if (in_array(false, $left, true)) {
                    $failures[] = 'somcp_update_theme_file (a rename that fails halfway): expected pin.png and its kept version as they were - ' . json_encode($left);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a write or a restore that fails halfway leaves the files)');
                }
            } finally {
                Tools::deleteDirectory($childDir . 'assets/img/');
            }
        }
        // A font written in the child (#679): created from a deposit, replaced
        // with the first kept, put back, its download_ref changing nothing, a
        // TrueType one under a .woff2 name refused with the name to give it.
        // checkFont() on each format. The folder goes whatever happens.
        if ($updateThemeFile !== null && $listThemeFiles !== null) {
            $calls += 6;
            $fontOf = static function (string $open, int $size): string {
                return str_pad($open, $size, 'x');
            };
            $depositFont = static function (string $bytes, string $name) use ($updateThemeFile, $employee): array {
                $reference = SomcpUpload::inviteFor((int) $employee->id, $updateThemeFile, 'font');
                $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
                $entered = $invitation === null ? 'no deposit could be opened'
                    : SomcpUpload::enter($invitation, 'data', 'data:font/' . pathinfo($name, PATHINFO_EXTENSION) . ';base64,' . base64_encode($bytes), $name);

                return $entered === '' ? [SomcpUpload::ARG_REF => $reference] : ['url' => 'deposit refused: ' . $entered];
            };
            $brand = ['theme' => 'somcp-test-child', 'file' => 'brand.woff2'];
            $brandPath = $childDir . 'assets/fonts/brand.woff2';
            try {
                [$result, , $written] = $childCall($updateThemeFile, $brand + ['font' => $depositFont($fontOf('wOF2', 64), 'brand.woff2')]);
                [, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child', 'folder' => 'fonts']);
                if (!empty($result['isError']) || ($written['created'] ?? null) !== true || ($written['file']['folder'] ?? null) !== 'fonts' || ($written['file']['bytes'] ?? null) !== 64
                    || array_column($listed['files'] ?? [], 'file') !== ['brand.woff2'] || ($listed['font_max_bytes'] ?? null) !== SomcpUpload::FONT_MAX_BYTES) {
                    $failures[] = 'somcp_update_theme_file (a font created): expected created and listed - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a font created)');
                }
                [$result, , $written] = $childCall($updateThemeFile, $brand + ['font' => $depositFont($fontOf('wOF2', 80), 'brand.woff2')]);
                if (!empty($result['isError']) || ($written['created'] ?? null) !== false || ($written['file']['bytes'] ?? null) !== 80
                    || ($written['file']['previous_kept'] ?? null) !== true || ($written['previous_bytes'] ?? null) !== 64) {
                    $failures[] = 'somcp_update_theme_file (a font replaced): expected 80 bytes, the first kept - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a font replaced, the first kept)');
                }
                [$result, , $written] = $childCall($updateThemeFile, $brand + ['restore_previous' => true]);
                if (!empty($result['isError']) || ($written['restored'] ?? null) !== true || (string) @file_get_contents($brandPath) !== $fontOf('wOF2', 64)) {
                    $failures[] = 'somcp_update_theme_file (restore_previous of a font): expected the first font back - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (restore_previous of a font)');
                }
                $ref = $written['file']['download_ref'] ?? null;
                [$result, , $written] = $childCall($updateThemeFile, $brand + ['font' => [SomcpDownload::ARG_REF => $ref]]);
                if (!is_string($ref) || !empty($result['isError']) || ($written['updated'] ?? null) !== false) {
                    $failures[] = 'somcp_update_theme_file (the download_ref of a font given back): expected no change - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (the download_ref of a font given back, no change)');
                }
                [$result, $text] = $childCall($updateThemeFile, $brand + ['font' => $depositFont($fontOf("\x00\x01\x00\x00", 64), 'brand.ttf')]);
                if (empty($result['isError']) || strpos($text, 'this one is a TrueType font - name it brand.ttf') === false
                    || (string) @file_get_contents($brandPath) !== $fontOf('wOF2', 64)) {
                    $failures[] = 'somcp_update_theme_file (a TrueType font named .woff2): expected refused with brand.ttf - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_theme_file (a TrueType font named .woff2 refused)');
                }
                // The formats a font opens with, and a picture, which no name
                // of a font lets in.
                $probe = $childDir . 'assets/fonts/probe';
                $read = [];
                foreach (['woff2' => 'wOF2', 'woff' => 'wOFF', 'ttf' => "\x00\x01\x00\x00", 'otf' => 'OTTO', 'png' => "\x89PNG"] as $format => $open) {
                    file_put_contents($probe, $fontOf($open, 16));
                    $read[$format] = SomcpUpload::checkFont($probe, $format === 'png' ? 'woff2' : $format);
                }
                if ($read !== ['woff2' => '', 'woff' => '', 'ttf' => '', 'otf' => '', 'png' => 'it is not a WOFF2, WOFF, TrueType or OpenType font']
                    || strpos((string) ($depositFont("\x89PNG and more", 'brand.woff2')['url'] ?? ''), 'deposit refused') !== 0) {
                    $failures[] = 'SomcpUpload::checkFont() (the four formats and a PNG): ' . json_encode($read);
                } else {
                    printf("  %-6s %s\n", 'ok', 'SomcpUpload::checkFont() (the four formats and a PNG)');
                }
            } finally {
                Tools::deleteDirectory($childDir . 'assets/fonts/');
            }
        }
        // A file of the child removed (#674): pin.png, used by custom.css,
        // kept as its previous version, gone from the list and named in
        // deleted_kept, put back by restore_previous; a file gone answered
        // unknown; a font removed and put back the same way.
        $deleteThemeFile = $registry->get('somcp_delete_theme_file');
        if ($deleteThemeFile !== null && $updateThemeFile !== null && $listThemeFiles !== null) {
            $calls += 8;
            $customCss = $childDir . 'assets/css/custom.css';
            $cssKept = (string) file_get_contents($customCss);
            $of = static function (string $folder, string $file): array {
                return ['theme' => 'somcp-test-child', 'folder' => $folder, 'file' => $file];
            };
            try {
                @mkdir($childDir . 'assets/img', 0755, true);
                @mkdir($childDir . 'assets/fonts', 0755, true);
                file_put_contents($childDir . 'assets/img/pin.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAE0lEQVR4nGP4z8DwnwGM/zMwAAAf7gP9NRsAMwAAAABJRU5ErkJggg=='));
                file_put_contents($childDir . 'assets/fonts/brand.woff2', 'wOF2 shop test');
                file_put_contents($customCss, 'h1{background:url("../img/pin.png")}');
                [$result, , $deleted] = $childCall($deleteThemeFile, $of('img', 'pin.png'));
                [, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child']);
                clearstatcache();
                if (!empty($result['isError']) || ($deleted['deleted'] ?? null) !== true || ($deleted['previous_kept'] ?? null) !== true
                    || ($deleted['entry']['width'] ?? null) !== 2 || ($deleted['still_used_in'] ?? null) !== ['custom.css']
                    || array_column($listed['files'] ?? [], 'file') !== ['brand.woff2']
                    || ($listed['deleted_kept'] ?? null) !== [['folder' => 'img', 'file' => 'pin.png']]
                    || is_file($childDir . 'assets/img/pin.png') || !is_file($childDir . 'assets/img/pin.previous.png')) {
                    $failures[] = 'somcp_delete_theme_file (an image a stylesheet uses): expected it kept, custom.css named and deleted_kept - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_file (an image removed and kept, the stylesheet using it named)');
                }
                [$result, $text] = $childCall($deleteThemeFile, $of('img', 'pin.png'));
                if (empty($result['isError']) || strpos($text, 'file: no file of this shop has the files[].file pin.png') === false) {
                    $failures[] = 'somcp_delete_theme_file (a second call): expected the file unknown - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_file (a second call answers it unknown)');
                }
                // Given back as the list answered them (#684): its theme
                // object and the entry of deleted_kept, folder included.
                $listedTheme = $listed['theme'] ?? 'somcp-test-child';
                [$result, , $written] = $childCall($updateThemeFile, ['theme' => $listedTheme, 'restore_previous' => true] + ($listed['deleted_kept'][0] ?? ['file' => 'pin.png']));
                [, , $listed] = $childCall($listThemeFiles, ['theme' => 'somcp-test-child', 'folder' => 'img']);
                if (!is_array($listedTheme) || !empty($result['isError']) || ($written['created'] ?? null) !== true || ($written['restored'] ?? null) !== true || ($written['file']['width'] ?? null) !== 2
                    || array_column($listed['files'] ?? [], 'file') !== ['pin.png'] || ($listed['deleted_kept'] ?? null) !== []) {
                    $failures[] = 'somcp_delete_theme_file (put back by restore_previous): expected the image back - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_file (the image put back by somcp_update_theme_file)');
                }
                // The removal takes the theme object too.
                [$result, , $deleted] = $childCall($deleteThemeFile, ['theme' => $listedTheme] + $of('fonts', 'brand.woff2'));
                [$restored, , $written] = $childCall($updateThemeFile, ['theme' => 'somcp-test-child', 'file' => 'brand.woff2', 'restore_previous' => true]);
                if (!empty($result['isError']) || ($deleted['still_used_in'] ?? null) !== [] || !empty($restored['isError'])
                    || ($written['created'] ?? null) !== true || ($written['file']['folder'] ?? null) !== 'fonts'
                    || (string) @file_get_contents($childDir . 'assets/fonts/brand.woff2') !== 'wOF2 shop test') {
                    $failures[] = 'somcp_delete_theme_file (a font): expected it removed and put back the same - ' . excerpt($result) . ' ' . excerpt($restored);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_theme_file (a font removed, then put back)');
                }
            } finally {
                file_put_contents($customCss, $cssKept);
                Tools::deleteDirectory($childDir . 'assets/img/');
                Tools::deleteDirectory($childDir . 'assets/fonts/');
            }
        }
        // The child put in place (#499), then the theme of the shop again:
        // the theme in use is no change, and the round trip runs from
        // Classic, whose child carries the same modules, hooks and image
        // sizes, so it leaves the shop as it was. From 9.1 the default theme
        // is Hummingbird: the same round trip runs there with a child of
        // Hummingbird made for it (#692). Both first hide two modules on a
        // page, which the core loses or stumbles on when it applies the hooks
        // of a theme, and find them hidden there after.
        $useTheme = $registry->get('somcp_use_theme');
        if ($useTheme !== null) {
            $themeBefore = (string) $context->shop->theme_name;
            $shopNow = (int) $context->shop->id;
            $pagesOf = static function (array $pair) use ($shopNow): array {
                return array_column(Db::getInstance()->executeS(
                    'SELECT `file_name` FROM `' . _DB_PREFIX_ . 'hook_module_exceptions` WHERE `id_shop` = ' . $shopNow
                    . ' AND `id_module` = ' . (int) $pair[0] . ' AND `id_hook` = ' . (int) $pair[1] . ' ORDER BY `id_hook_module_exceptions` ASC'
                ) ?: [], 'file_name');
            };
            $onHook = static function (array $pair) use ($shopNow): bool {
                return (bool) Db::getInstance()->getValue(
                    'SELECT 1 FROM `' . _DB_PREFIX_ . 'hook_module` WHERE `id_shop` = ' . $shopNow
                    . ' AND `id_module` = ' . (int) $pair[0] . ' AND `id_hook` = ' . (int) $pair[1]
                );
            };
            // Two modules hidden on the category page: one on a hook the
            // parent lists and places it on, and one the parent names nowhere,
            // hooked by the test on a display hook the parent does not list
            // (a module the parent names is taken off every other hook).
            $hidePages = static function (string $parent) use ($shopNow, $onHook): ?array {
                $listed = Symfony\Component\Yaml\Yaml::parseFile(_PS_ALL_THEMES_DIR_ . $parent . '/config/theme.yml')['global_settings']['hooks']['modules_to_hook'] ?? [];
                $named = [];
                $placed = null;
                foreach ($listed as $hook => $entries) {
                    foreach ((array) $entries as $entry) {
                        $module = is_array($entry) ? (string) key($entry) : $entry;
                        if (!is_string($module)) {
                            continue;
                        }
                        $named[$module] = true;
                        $pair = [
                            (int) Module::getModuleIdByName($module),
                            (int) Db::getInstance()->getValue('SELECT `id_hook` FROM `' . _DB_PREFIX_ . 'hook` WHERE `name` = \'' . pSQL((string) $hook) . '\''),
                        ];
                        if ($placed === null && is_string($entry) && stripos((string) $hook, 'display') === 0 && strtolower((string) $hook) !== 'displayheader'
                            && $pair[0] > 0 && $pair[1] > 0 && $onHook($pair)) {
                            $placed = $pair;
                        }
                    }
                }
                $free = null;
                $hooksListed = array_map('strtolower', array_map('strval', array_keys($listed)));
                foreach (Db::getInstance()->executeS(
                    'SELECT h.`id_hook`, h.`name` FROM `' . _DB_PREFIX_ . 'hook` h WHERE h.`name` LIKE \'display%\' AND h.`id_hook` NOT IN ('
                    . 'SELECT hm.`id_hook` FROM `' . _DB_PREFIX_ . 'hook_module` hm WHERE hm.`id_shop` = ' . $shopNow . ') ORDER BY h.`id_hook` ASC'
                ) ?: [] as $row) {
                    if (!in_array(strtolower((string) $row['name']), $hooksListed, true) && strtolower((string) $row['name']) !== 'displayheader') {
                        $free = (int) $row['id_hook'];
                        break;
                    }
                }
                $other = 0;
                foreach (Db::getInstance()->executeS(
                    'SELECT m.`id_module`, m.`name` FROM `' . _DB_PREFIX_ . 'module` m INNER JOIN `' . _DB_PREFIX_ . 'module_shop` ms'
                    . ' ON ms.`id_module` = m.`id_module` AND ms.`id_shop` = ' . $shopNow . ' ORDER BY m.`id_module` ASC'
                ) ?: [] as $row) {
                    if (!isset($named[(string) $row['name']]) && (string) $row['name'] !== 'somcp') {
                        $other = (int) $row['id_module'];
                        break;
                    }
                }
                if ($placed === null || $free === null || $other === 0) {
                    return null;
                }
                Db::getInstance()->insert('hook_module', ['id_module' => $other, 'id_shop' => $shopNow, 'id_hook' => $free, 'position' => 1]);
                foreach ([$placed, [$other, $free]] as $pair) {
                    Db::getInstance()->insert('hook_module_exceptions', ['id_shop' => $shopNow, 'id_module' => $pair[0], 'id_hook' => $pair[1], 'file_name' => 'category']);
                }

                return [$placed, [$other, $free]];
            };
            $showPages = static function (?array $hidden) use ($shopNow): void {
                foreach ($hidden ?? [] as $pair) {
                    Db::getInstance()->delete('hook_module_exceptions', '`id_shop` = ' . $shopNow . ' AND `id_module` = ' . (int) $pair[0] . ' AND `id_hook` = ' . (int) $pair[1]);
                }
                if ($hidden !== null) {
                    Db::getInstance()->delete('hook_module', '`id_shop` = ' . $shopNow . ' AND `id_module` = ' . (int) $hidden[1][0] . ' AND `id_hook` = ' . (int) $hidden[1][1]);
                }
            };
            // What the answer and the shop must say once the theme changed.
            $pagesKept = static function (?array $hidden, $used) use ($pagesOf, $onHook): bool {
                return $hidden !== null && $onHook($hidden[0]) && $onHook($hidden[1])
                    && $pagesOf($hidden[0]) === ['category'] && $pagesOf($hidden[1]) === ['category']
                    && ($used['exceptions_kept'] ?? null) === 2 && ($used['exceptions_lost'] ?? null) === [];
            };
            ++$calls;
            [$result, $text] = $childCall($useTheme, ['name' => $themeBefore]);
            if (!empty($result['isError']) || strpos($text, '"changed": false') === false || strpos($text, 'is already the theme of this shop.') === false) {
                $failures[] = 'somcp_use_theme (the theme in use): expected no change - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_use_theme (the theme in use is no change)');
            }
            if ($themeBefore === 'classic') {
                $calls += 2;
                $themeOf = static function () use ($context): string {
                    return (string) Db::getInstance()->getValue('SELECT `theme_name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `id_shop` = ' . (int) $context->shop->id);
                };
                $hidden = null;
                try {
                    $hidden = $hidePages('classic');
                    [$result, , $used] = $childCall($useTheme, ['name' => 'somcp-test-child']);
                    if (!empty($result['isError']) || ($used['changed'] ?? null) !== true || ($used['theme']['name'] ?? null) !== 'somcp-test-child'
                        || ($used['previous']['name'] ?? null) !== 'classic' || $themeOf() !== 'somcp-test-child') {
                        $failures[] = 'somcp_use_theme (the child of classic): expected the child in place - ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_use_theme (the child of classic put in place)');
                    }
                    if (!$pagesKept($hidden, $used)) {
                        $failures[] = 'somcp_use_theme (two modules hidden on a page, the child of classic): expected both on their hook with their page - '
                            . json_encode($hidden === null ? 'no module to hide' : [$onHook($hidden[0]), $pagesOf($hidden[0]), $onHook($hidden[1]), $pagesOf($hidden[1])]) . ' ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_use_theme (the pages two modules are hidden on kept)');
                    }
                    // The child in use cannot be deleted (#506): the refusal
                    // names the shop and the folder stays.
                    $deleteTheme = $registry->get('somcp_delete_theme');
                    if ($deleteTheme !== null && $themeOf() === 'somcp-test-child') {
                        ++$calls;
                        [$result, $text] = $childCall($deleteTheme, ['name' => 'somcp-test-child']);
                        if (empty($result['isError']) || strpos($text, 'Nothing was deleted.') === false
                            || strpos($text, 'is the theme of shop(s) ' . (int) $context->shop->id) === false || !is_dir($childDir)) {
                            $failures[] = 'somcp_delete_theme (the child in use): expected a refusal naming the shop, the folder kept - ' . excerpt($result);
                        } else {
                            printf("  %-6s %s\n", 'error', 'somcp_delete_theme (the child in use, refused)');
                        }
                    }
                } finally {
                    [$result, , $used] = $childCall($useTheme, ['name' => 'classic']);
                    if ($themeOf() !== 'classic') {
                        $failures[] = 'somcp_use_theme (classic again): expected classic back in place - ' . excerpt($result);
                        // Never leave the shop on a theme whose folder is
                        // about to be removed.
                        Db::getInstance()->update('shop', ['theme_name' => 'classic'], '`id_shop` = ' . (int) $context->shop->id);
                        $context->shop->theme_name = 'classic';
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_use_theme (classic put back in place)');
                    }
                    $showPages($hidden);
                }
            }
            // The same from Hummingbird (#692), where every hook of the theme
            // ends with ~ and the core stopped halfway on a module that has
            // pages. Its child is made here and goes after; the modules of
            // the hooks are noted first and put back, so what follows finds
            // the shop as it was.
            if ($themeBefore === 'hummingbird' && is_file(_PS_ALL_THEMES_DIR_ . 'hummingbird/config/theme.yml')) {
                $calls += 3;
                $hbDir = _PS_ALL_THEMES_DIR_ . 'somcp-test-hb/';
                $hooksKept = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'hook_module` WHERE `id_shop` = ' . $shopNow) ?: [];
                $themeNow = static function () use ($shopNow): string {
                    return (string) Db::getInstance()->getValue('SELECT `theme_name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `id_shop` = ' . $shopNow);
                };
                $hidden = null;
                try {
                    [$made] = $childCall($createChild, ['parent' => 'hummingbird', 'name' => 'somcp-test-hb']);
                    $hidden = $hidePages('hummingbird');
                    [$result, , $used] = $childCall($useTheme, ['name' => 'somcp-test-hb']);
                    if (!empty($made['isError']) || !empty($result['isError']) || ($used['changed'] ?? null) !== true || $themeNow() !== 'somcp-test-hb') {
                        $failures[] = 'somcp_use_theme (the child of hummingbird): expected the child in place - ' . excerpt($made) . ' ' . excerpt($result);
                    } elseif (!$pagesKept($hidden, $used)) {
                        $failures[] = 'somcp_use_theme (two modules hidden on a page, the child of hummingbird): expected both on their hook with their page - '
                            . json_encode($hidden === null ? 'no module to hide' : [$onHook($hidden[0]), $pagesOf($hidden[0]), $onHook($hidden[1]), $pagesOf($hidden[1])]) . ' ' . excerpt($result);
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_use_theme (the child of hummingbird put in place, the pages two modules are hidden on kept)');
                    }
                } catch (Throwable $e) {
                    $failures[] = 'somcp_use_theme (the child of hummingbird): ' . get_class($e) . ' - ' . $e->getMessage();
                } finally {
                    [$result] = $childCall($useTheme, ['name' => 'hummingbird']);
                    if ($themeNow() !== 'hummingbird') {
                        $failures[] = 'somcp_use_theme (hummingbird again): expected hummingbird back in place - ' . excerpt($result);
                        // Never leave the shop on a theme whose folder is
                        // about to be removed.
                        Db::getInstance()->update('shop', ['theme_name' => 'hummingbird'], '`id_shop` = ' . $shopNow);
                        $context->shop->theme_name = 'hummingbird';
                    } else {
                        printf("  %-6s %s\n", 'ok', 'somcp_use_theme (hummingbird put back in place)');
                    }
                    $showPages($hidden);
                    if ($hooksKept !== []) {
                        Db::getInstance()->delete('hook_module', '`id_shop` = ' . $shopNow);
                        foreach ($hooksKept as $row) {
                            Db::getInstance()->insert('hook_module', array_map('intval', $row));
                        }
                    }
                    Tools::deleteDirectory($hbDir);
                    Tools::deleteDirectory(_PS_CONFIG_DIR_ . 'themes/somcp-test-hb/');
                }
            }
        }
        // The child deleted (#506) once no shop uses it: Classic itself is
        // refused, the child goes with its stylesheet, then it is unknown.
        $deleteTheme = $registry->get('somcp_delete_theme');
        if ($deleteTheme !== null) {
            $calls += 3;
            [$result, $text] = $childCall($deleteTheme, ['name' => 'classic']);
            if (empty($result['isError']) || strpos($text, 'name: Classic is not a child theme') === false
                || !is_dir(_PS_ALL_THEMES_DIR_ . 'classic/')) {
                $failures[] = 'somcp_delete_theme (classic): expected a refusal, not a child theme - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_delete_theme (classic, refused)');
            }
            $usedBy = (string) Db::getInstance()->getValue('SELECT `theme_name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `theme_name` = \'somcp-test-child\'');
            if ($usedBy === '') {
                $cssBytes = is_file($childDir . 'assets/css/custom.css') ? (int) filesize($childDir . 'assets/css/custom.css') : 0;
                [$result, , $deleted] = $childCall($deleteTheme, ['name' => 'somcp-test-child']);
                clearstatcache();
                if (!empty($result['isError']) || ($deleted['deleted'] ?? null) !== true || ($deleted['theme']['parent'] ?? null) !== 'classic'
                    || ($deleted['stylesheet_bytes'] ?? null) !== $cssBytes || ($cssBytes > 0) !== isset($deleted['warning']) || is_dir($childDir)) {
                    $failures[] = 'somcp_delete_theme (the child no shop uses): expected it deleted with its folder - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_theme (the child no shop uses, deleted)');
                }
                [$result, $text] = $childCall($deleteTheme, ['name' => 'somcp-test-child']);
                if (empty($result['isError']) || strpos($text, 'name: no theme of this shop has the name somcp-test-child - find it with somcp_get_theme') === false) {
                    $failures[] = 'somcp_delete_theme (called again): expected the theme unknown - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'error', 'somcp_delete_theme (called again, unknown)');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_child_theme (a child of classic): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        Tools::deleteDirectory($childDir);
        Tools::deleteDirectory(_PS_CONFIG_DIR_ . 'themes/somcp-test-child/');
    }
}

// The social links (#509): the networks follow the installed module, whose
// version differs between releases of PrestaShop, so TikTok is expected
// exactly when the module's own list has it.
$getSocialLinks = $registry->get('somcp_get_social_links');
if ($getSocialLinks !== null && Module::getInstanceByName('ps_socialfollow') && defined('Ps_Socialfollow::SOCIAL_NETWORKS')) {
    ++$calls;
    $result = SomcpToolRegistry::run($getSocialLinks, [], [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $getSocialLinks->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ]);
    $social = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);
    $hasTiktok = in_array('TIKTOK', (array) constant('Ps_Socialfollow::SOCIAL_NETWORKS'), true);
    $links = is_array($social['links'] ?? null) ? $social['links'] : [];
    if (!empty($result['isError']) || array_key_exists('tiktok', $links) !== $hasTiktok
        || count($links) !== count((array) constant('Ps_Socialfollow::SOCIAL_NETWORKS'))) {
        $failures[] = 'somcp_get_social_links (the networks of the module): expected one link per network of the installed module - ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_social_links (' . ($hasTiktok ? 'tiktok listed' : 'no tiktok') . ', as the module)');
    }

    // The order of the footer (#601): every network once; the module's own
    // order before 3.0.0, which keeps none; shown is the filled networks of
    // that order, in that order.
    $networks = SomcpToolGetSocialLinks::networks();
    $order = is_array($social['order'] ?? null) ? $social['order'] : null;
    $sorted = is_array($order) ? $order : [];
    sort($sorted);
    $expected = $networks;
    sort($expected);
    $filled = [];
    foreach (is_array($order) ? $order : [] as $network) {
        if (is_string($network) && trim((string) ($links[$network] ?? '')) !== '') {
            $filled[] = $network;
        }
    }
    $before = version_compare(SomcpNativeModules::version(SomcpNativeModules::PS_SOCIALFOLLOW), '3.0.0', '<');
    if ($order === null || $sorted !== $expected || ($before && $order !== $networks)
        || ($social['shown'] ?? null) !== $filled) {
        $failures[] = 'somcp_get_social_links (the order of the footer): expected every network once'
            . ($before ? ', in the module\'s own order' : '') . ', and shown in that order - ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_social_links (the order of the footer' . ($before ? ', the module\'s own' : ', as stored') . ')');
    }
}

// One link block read alone (#542): the tools that create, change and
// delete a block answer with SomcpToolListLinkBlocks::block(), so it gives the
// block of the demo in the shape of the list, and nothing for an id the shop
// does not show.
if ($registry->get('somcp_list_link_blocks') !== null && class_exists('SomcpToolListLinkBlocks')
    && Module::isEnabled(SomcpToolListLinkBlocks::MODULE)) {
    ++$calls;
    try {
        $idLangDefault = (int) Configuration::get('PS_LANG_DEFAULT');
        $block = SomcpToolListLinkBlocks::block(2, $idLangDefault, (int) $context->shop->id);
        if (!is_array($block) || $block['id_link_block'] !== 2 || $block['hook'] !== 'displayFooter'
            || !is_array($block['cms']) || count($block['cms']) !== 5) {
            $failures[] = 'somcp_list_link_blocks (block 2 read alone): expected id_link_block 2, hook displayFooter and '
                . 'five cms rows, read ' . json_encode($block);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_link_blocks (block 2 read alone)');
        }
        $missing = SomcpToolListLinkBlocks::block(999999, $idLangDefault, (int) $context->shop->id);
        if ($missing !== null) {
            $failures[] = 'somcp_list_link_blocks (an unknown block read alone): expected null, read ' . json_encode($missing);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_link_blocks (an unknown block read alone)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_list_link_blocks (a block read alone): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// A link block added (#543) and deleted (#545): the JSON scenario cannot
// remove what it adds, so the block is added here, checked in the shape of
// the read, deleted with somcp_delete_link_block, then deleted again, which
// is refused. The finally removes its rows if the deletion did not, so the
// demo keeps its two blocks, which are never touched.
$createLinkBlock = $registry->get('somcp_create_link_block');
$deleteLinkBlock = $registry->get('somcp_delete_link_block');
if ($createLinkBlock !== null && class_exists('SomcpToolListLinkBlocks')
    && Module::isEnabled(SomcpToolListLinkBlocks::MODULE)) {
    ++$calls;
    $idNewBlock = 0;
    try {
        $result = SomcpToolRegistry::run($createLinkBlock, [
            'name' => 'Test',
            'hook' => 'displayFooter',
            'cms' => [1],
            'static_pages' => ['contact'],
            'custom_links' => [['title' => 'Blog', 'url' => 'https://example.com/blog']],
            'language' => 'en',
        ], [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $createLinkBlock->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $created = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);
        $idNewBlock = (int) ($created['id_link_block'] ?? 0);
        $block = is_array($created['block'] ?? null) ? $created['block'] : [];
        if (!empty($result['isError']) || ($created['created'] ?? null) !== true || $idNewBlock <= 0
            || ($block['position'] ?? null) !== 2 || ($block['hook'] ?? null) !== 'displayFooter'
            || ($block['cms'][0]['id_cms'] ?? null) !== 1 || count((array) ($block['custom_links'] ?? [])) !== 1
            || ($block['static_pages'][0]['page'] ?? null) !== 'contact') {
            $failures[] = 'somcp_create_link_block (a block on the footer): expected it added at position 2 with page 1, '
                . 'contact and one custom link - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_link_block (a block added on the footer at position 2)');
        }
        if ($deleteLinkBlock !== null && $idNewBlock > 0) {
            $calls += 2;
            $deleteCall = static function (array $arguments) use ($deleteLinkBlock, $context, $employee): array {
                $result = SomcpToolRegistry::run($deleteLinkBlock, $arguments, [
                    'id_shop' => (int) $context->shop->id,
                    'id_employee' => (int) $employee->id,
                    'id_lang' => (int) $context->language->id,
                    'id_client' => 0,
                    'scopes' => implode(' ', $deleteLinkBlock->getRequiredScopes()),
                    'responses' => [],
                    'resumed' => [],
                    'capabilities' => [],
                    'arguments' => $arguments,
                ]);
                $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

                return [$result, is_array($decoded) ? $decoded : []];
            };
            [$result, $answer] = $deleteCall(['id_link_block' => $idNewBlock]);
            if (!empty($result['isError']) || ($answer['deleted'] ?? null) !== true
                || ($answer['still_shown_by_shops'] ?? null) !== 0 || ($answer['block']['id_link_block'] ?? null) !== $idNewBlock
                || SomcpToolListLinkBlocks::block($idNewBlock, (int) Configuration::get('PS_LANG_DEFAULT'), (int) $context->shop->id) !== null) {
                $failures[] = 'somcp_delete_link_block (the block added): expected it deleted for good - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_link_block (the block added is deleted for good)');
                [$result] = $deleteCall(['id_link_block' => $idNewBlock]);
                $text = (string) ($result['content'][0]['text'] ?? '');
                if (empty($result['isError']) || strpos($text, 'Nothing was deleted.') === false) {
                    $failures[] = 'somcp_delete_link_block (deleted again): expected it refused as unknown - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_link_block (deleted again is refused)');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_link_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idNewBlock > 0) {
            Db::getInstance()->delete('link_block_shop', 'id_link_block = ' . $idNewBlock);
            Db::getInstance()->delete('link_block_lang', 'id_link_block = ' . $idNewBlock);
            Db::getInstance()->delete('link_block', 'id_link_block = ' . $idNewBlock);
        }
    }
}

// A link block changed and put back (#544): the JSON scenario cannot give a
// read back nor put the demo name back, so block 1 is read, given back as it
// is, renamed, and its read given back again in a finally.
$updateLinkBlock = $registry->get('somcp_update_link_block');
if ($updateLinkBlock !== null && class_exists('SomcpToolListLinkBlocks')
    && Module::isEnabled(SomcpToolListLinkBlocks::MODULE)) {
    $calls += 2;
    $linkCall = static function (array $arguments) use ($updateLinkBlock, $context, $employee): array {
        $result = SomcpToolRegistry::run($updateLinkBlock, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $updateLinkBlock->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    $readBlock = SomcpToolListLinkBlocks::block(1, (int) Configuration::get('PS_LANG_DEFAULT'), (int) $context->shop->id);
    try {
        [$result, $answer] = $linkCall(is_array($readBlock) ? $readBlock : ['id_link_block' => 1]);
        if (!empty($result['isError']) || ($answer['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_link_block (block 1 given back as read): expected no change - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_link_block (block 1 given back as read is no change)');
        }
        [$result, $answer] = $linkCall(['id_link_block' => 1, 'name' => 'Products test', 'language' => 'en']);
        if (!empty($result['isError']) || ($answer['changed'] ?? null) !== true || ($answer['block']['name'] ?? null) !== 'Products test'
            || ($answer['changed_fields'] ?? null) !== ['name'] || ($answer['block']['position'] ?? null) !== ($readBlock['position'] ?? null)) {
            $failures[] = 'somcp_update_link_block (block 1 renamed): expected the name changed, the position kept - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_link_block (block 1 renamed, its position kept)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_link_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if (is_array($readBlock)) {
            $linkCall($readBlock);
        }
    }
}

// A link block moved and put back (#546): the JSON scenario cannot put the
// demo order back, so block 1 is moved after block 2, then back to the
// first place, and the finally puts it back if a step failed.
$moveLinkBlock = $registry->get('somcp_move_link_block');
if ($moveLinkBlock !== null && class_exists('SomcpToolListLinkBlocks')
    && Module::isEnabled(SomcpToolListLinkBlocks::MODULE)) {
    $calls += 2;
    $moveCall = static function (array $arguments) use ($moveLinkBlock, $context, $employee): array {
        $result = SomcpToolRegistry::run($moveLinkBlock, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $moveLinkBlock->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    $restored = false;
    try {
        [$result, $answer] = $moveCall(['id_link_block' => 1, 'position' => 1]);
        if (!empty($result['isError']) || ($answer['changed'] ?? null) !== true
            || array_column((array) ($answer['blocks'] ?? []), 'id_link_block') !== [2, 1]) {
            $failures[] = 'somcp_move_link_block (block 1 to the second place): expected blocks 2 then 1 - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_move_link_block (block 1 moved after block 2)');
        }
        [$result, $answer] = $moveCall(['id_link_block' => 1, 'position' => 0]);
        $restored = empty($result['isError']) && ($answer['changed'] ?? null) === true;
        if (!$restored || array_column((array) ($answer['blocks'] ?? []), 'id_link_block') !== [1, 2]) {
            $failures[] = 'somcp_move_link_block (block 1 back to the first place): expected blocks 1 then 2 - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_move_link_block (block 1 back to the first place)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_move_link_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if (!$restored) {
            Db::getInstance()->update('link_block_shop', ['position' => 0], 'id_link_block = 1 AND id_shop = ' . (int) $context->shop->id);
            Db::getInstance()->update('link_block_shop', ['position' => 1], 'id_link_block = 2 AND id_shop = ' . (int) $context->shop->id);
        }
    }
}

// The newsletter settings changed (#550): the JSON scenario cannot give a
// read back nor put the code back, so the read is given back as it is, a code
// no cart rule has is written with its warning, and the code read first is
// written back in a finally.
$getNewsletter = $registry->get('somcp_get_newsletter_settings');
$updateNewsletter = $registry->get('somcp_update_newsletter_settings');
if ($getNewsletter !== null && $updateNewsletter !== null && Module::isEnabled('ps_emailsubscription')) {
    $newsletterCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $newsletterRead] = $newsletterCall($getNewsletter, []);
    $demoVoucher = (string) ($newsletterRead['voucher_code'] ?? '');
    try {
        $calls += 2;
        [$result, $same] = $newsletterCall($updateNewsletter, $newsletterRead);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_newsletter_settings (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_newsletter_settings (the read given back, nothing written)');
        }
        [$result, $written] = $newsletterCall($updateNewsletter, ['voucher_code' => 'WELCOMETEST']);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['settings']['voucher_code'] ?? null) !== 'WELCOMETEST'
            || strpos((string) ($written['warning'] ?? ''), 'No cart rule has this code') !== 0) {
            $failures[] = 'somcp_update_newsletter_settings (a code no cart rule has): expected it written with a warning - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_newsletter_settings (a code no cart rule has, written with a warning)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_newsletter_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $newsletterCall($updateNewsletter, ['voucher_code' => $demoVoucher]);
    }
}

// The invoice options read (#583), against the settings of the shop as the
// core reads them, and the next invoice number as the help of Invoice number
// works it out: the demo data of 8.x has an invoice where 9.x has none, so
// no JSON scenario can hold the number.
$getInvoices = $registry->get('somcp_get_invoice_settings');
if ($getInvoices !== null) {
    ++$calls;
    $idShopRun = (int) $context->shop->id;
    $idGroupRun = (int) Shop::getGroupFromShop($idShopRun);
    $arguments = [];
    $result = $getInvoices->call($arguments, [
        'id_shop' => $idShopRun,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $getInvoices->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ]);
    $read = json_decode(SomcpTool::resultText($result), true);
    $expected = [
        'invoices_enabled' => (bool) Configuration::get('PS_INVOICE', null, $idGroupRun, $idShopRun),
        'tax_breakdown' => (bool) Configuration::get('PS_INVOICE_TAXES_BREAKDOWN', null, $idGroupRun, $idShopRun),
        'product_images' => (bool) Configuration::get('PS_PDF_IMG_INVOICE', null, $idGroupRun, $idShopRun),
        'add_current_year' => (bool) Configuration::get('PS_INVOICE_USE_YEAR', null, $idGroupRun, $idShopRun),
        'reset_number_annually' => (bool) Configuration::get('PS_INVOICE_RESET', null, $idGroupRun, $idShopRun),
        'invoice_number' => (int) Configuration::get('PS_INVOICE_START_NUMBER', null, $idGroupRun, $idShopRun),
        'pdf_disk_cache' => (bool) Configuration::get('PS_PDF_USE_CACHE', null, $idGroupRun, $idShopRun),
        'next_invoice_number' => (int) Order::getLastInvoiceNumber() + 1,
    ];
    $mismatch = [];
    foreach ($expected as $field => $value) {
        if (!is_array($read) || !array_key_exists($field, $read) || $read[$field] !== $value) {
            $mismatch[] = $field;
        }
    }
    $idDefaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
    $isoDefault = (string) Language::getIsoById($idDefaultLang);
    if (!is_array($read) || ($read['invoice_prefix'][$isoDefault] ?? null) !== (string) Configuration::get('PS_INVOICE_PREFIX', $idDefaultLang, $idGroupRun, $idShopRun)) {
        $mismatch[] = 'invoice_prefix';
    }
    if (!is_array($read) || !in_array($read['invoice_model'] ?? null, $read['invoice_models'] ?? [], true)) {
        $mismatch[] = 'invoice_model';
    }
    if (!empty($result['isError']) || $mismatch !== []) {
        $failures[] = 'somcp_get_invoice_settings (against the settings of the shop): ' . implode(', ', $mismatch) . ' - ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_invoice_settings (against the settings of the shop)');
    }
}

// The structured data of the shop's pages (#630): the test shop has no web
// server, so the JSON scenario cannot fetch a page. The checks are run here on
// the blocks Classic prints, written for this shop: none is reported on a home
// page that prints them right, a wrong Shop name and a block that is not JSON
// are, and a CMS page reports its missing FAQPage and BreadcrumbList.
if ($registry->get('somcp_audit_site_schema') !== null) {
    ++$calls;
    $idShopRun = (int) $context->shop->id;
    $idLangRun = (int) $context->language->id;
    $linkRun = $context->link ?? new Link();
    $homeRun = (string) $linkRun->getPageLink('index', null, $idLangRun, null, false, $idShopRun);
    $searchRun = (string) $linkRun->getPageLink('search', null, $idLangRun, null, false, $idShopRun);
    $details = SomcpToolGetContactDetails::details($idShopRun, $idLangRun);
    $logoRun = basename((string) Configuration::get('PS_LOGO', null, null, $idShopRun));
    $expectedRun = ['details' => $details, 'home' => $homeRun, 'logo' => $logoRun, 'search' => $searchRun, 'url' => $homeRun];
    $organization = ['@type' => 'Organization', 'name' => (string) $details['shop_name'], 'url' => $homeRun];
    if ($logoRun !== '') {
        $organization['logo'] = ['@type' => 'ImageObject', 'url' => 'https://example.test/img/' . $logoRun];
    }
    foreach (['address' => 'address1', 'telephone' => 'phone', 'email' => 'shop_email'] as $property => $field) {
        if (trim((string) ($details[$field] ?? '')) !== '') {
            $organization[$property] = (string) $details[$field];
        }
    }
    $website = ['@type' => 'WebSite', 'url' => $homeRun, 'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => $searchRun . (strpos($searchRun, '?') === false ? '?' : '&') . 'search_query={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ]];
    $mismatch = [];
    $home = SomcpToolAuditSiteSchema::check('home', [$organization, $website], $expectedRun);
    if ($home['issues'] !== []) {
        $mismatch[] = 'issues on a right home page: ' . json_encode($home['issues']);
    }
    $wrong = SomcpToolAuditSiteSchema::check('home', [['name' => 'x', '@type' => 'Organization', 'url' => $homeRun] + $organization, $website, null], $expectedRun);
    $codes = array_map(static function (array $issue): string {
        return $issue['code'] . ':' . (string) $issue['property'];
    }, $wrong['issues']);
    if (!in_array('invalid_block:', $codes, true)) {
        $mismatch[] = 'a block that is not JSON is not reported';
    }
    $badName = ['@type' => 'Organization', 'name' => 'Another shop'] + $organization;
    $named = SomcpToolAuditSiteSchema::check('home', [$badName, $website], $expectedRun);
    $label = null;
    foreach ($named['issues'] as $issue) {
        if ($issue['code'] === 'different' && $issue['property'] === 'name') {
            $label = $issue['on_screen'];
        }
    }
    if ($label !== 'Shop name') {
        $mismatch[] = 'a wrong name is not reported under Shop name';
    }
    $cms = SomcpToolAuditSiteSchema::check('cms', [$organization], $expectedRun + ['last' => ['About us', 'Meta title']]);
    $cmsTypes = array_map(static function (array $issue): string {
        return $issue['code'] . ':' . (string) $issue['type'];
    }, $cms['issues']);
    if (!in_array('missing_type:FAQPage', $cmsTypes, true) || !in_array('missing_type:BreadcrumbList', $cmsTypes, true)) {
        $mismatch[] = 'a CMS page without FAQPage and BreadcrumbList: ' . implode(', ', $cmsTypes);
    }
    $issuesOf = static function (array $checked): array {
        return array_map(static function (array $issue): string {
            return $issue['code'] . ':' . (string) $issue['property'];
        }, $checked['issues']);
    };

    // Contact details held by the shop and absent from Organization are
    // named one by one, with the label of their screen.
    $heldRun = $expectedRun;
    $heldRun['details'] = ['address1' => '1 Test street', 'phone' => '0102030405', 'shop_email' => 'shop@example.test'] + (array) $details;
    $bare = array_diff_key($organization, ['address' => 1, 'telephone' => 1, 'email' => 1]);
    $contact = $issuesOf(SomcpToolAuditSiteSchema::check('home', [$bare, $website], $heldRun));
    foreach (['address', 'telephone', 'email'] as $property) {
        if (!in_array('missing_property:' . $property, $contact, true)) {
            $mismatch[] = 'a missing ' . $property . ' is not reported: ' . implode(', ', $contact);
        }
    }

    // The Header logo is compared by its file name.
    $logoCheck = $expectedRun;
    $logoCheck['logo'] = 'shop-logo.jpg';
    $otherLogo = ['logo' => ['@type' => 'ImageObject', 'url' => 'https://example.test/img/another-logo.jpg']] + $organization;
    if (!in_array('different:logo', $issuesOf(SomcpToolAuditSiteSchema::check('home', [$otherLogo, $website], $logoCheck)), true)) {
        $mismatch[] = 'a Header logo with another file name is not reported';
    }

    // The SearchAction must open the shop's own search page.
    $noAction = array_diff_key($website, ['potentialAction' => 1]);
    if (!in_array('missing_property:potentialAction', $issuesOf(SomcpToolAuditSiteSchema::check('home', [$organization, $noAction], $expectedRun)), true)) {
        $mismatch[] = 'a WebSite without SearchAction is not reported';
    }
    $noTarget = $website;
    unset($noTarget['potentialAction']['target']);
    if (!in_array('missing_property:potentialAction.target', $issuesOf(SomcpToolAuditSiteSchema::check('home', [$organization, $noTarget], $expectedRun)), true)) {
        $mismatch[] = 'a SearchAction without target is not reported';
    }
    $otherTarget = $website;
    $otherTarget['potentialAction']['target'] = 'https://example.test/elsewhere?q={search_term_string}';
    if (!in_array('different:potentialAction.target', $issuesOf(SomcpToolAuditSiteSchema::check('home', [$organization, $otherTarget], $expectedRun)), true)) {
        $mismatch[] = 'a SearchAction to another page is not reported';
    }

    // A breadcrumb: positions 1, 2, 3 with no gap, the category trail and
    // the last item the page itself, the last name of a brand or CMS page.
    $categoryUrl = 'https://example.test/3-clothes';
    $crumbs = static function (array $names, array $positions, string $lastUrl): array {
        $list = [];
        foreach ($names as $index => $name) {
            $list[] = ['@type' => 'ListItem', 'position' => $positions[$index], 'name' => $name, 'item' => $index === count($names) - 1 ? $lastUrl : 'https://example.test/'];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $list];
    };
    $categoryRun = ['trail' => ['Clothes', 'Men'], 'url' => $categoryUrl] + $expectedRun;
    $rightTrail = $issuesOf(SomcpToolAuditSiteSchema::check('category', [$organization, $crumbs(['Home', 'Clothes', 'Men'], [1, 2, 3], $categoryUrl)], $categoryRun));
    if (array_filter($rightTrail, static function (string $code): bool {
        return strpos($code, 'itemListElement') !== false;
    }) !== []) {
        $mismatch[] = 'issues on a right breadcrumb: ' . implode(', ', $rightTrail);
    }
    $gap = $issuesOf(SomcpToolAuditSiteSchema::check('category', [$organization, $crumbs(['Home', 'Clothes', 'Men'], [1, 2, 4], $categoryUrl)], $categoryRun));
    if (!in_array('different:itemListElement.2.position', $gap, true)) {
        $mismatch[] = 'a gap in the positions is not reported: ' . implode(', ', $gap);
    }
    $wrongTrail = $issuesOf(SomcpToolAuditSiteSchema::check('category', [$organization, $crumbs(['Home', 'Clothes', 'Women'], [1, 2, 3], $categoryUrl)], $categoryRun));
    if (!in_array('different:itemListElement.name', $wrongTrail, true)) {
        $mismatch[] = 'a wrong category trail is not reported';
    }
    $wrongItem = $issuesOf(SomcpToolAuditSiteSchema::check('category', [$organization, $crumbs(['Home', 'Clothes', 'Men'], [1, 2, 3], 'https://example.test/9-other')], $categoryRun));
    if (!in_array('different:itemListElement.item', $wrongItem, true)) {
        $mismatch[] = 'a wrong last item is not reported';
    }
    foreach (['brand' => ['Studio Design', 'Name'], 'cms' => ['About us', 'Meta title']] as $pageType => $last) {
        $lastNamed = SomcpToolAuditSiteSchema::check($pageType, [$organization, $crumbs(['Home', 'Another name'], [1, 2], $categoryUrl)], ['last' => $last] + $expectedRun);
        $lastLabel = null;
        foreach ($lastNamed['issues'] as $issue) {
            if ($issue['code'] === 'different' && $issue['property'] === 'itemListElement.name') {
                $lastLabel = $issue['on_screen'];
            }
        }
        if ($lastLabel !== $last[1]) {
            $mismatch[] = 'a wrong last name on a ' . $pageType . ' page is not reported under ' . $last[1];
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'somcp_audit_site_schema (the checks on blocks written for the test): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_audit_site_schema (the checks on blocks written for the test)');
    }
}

// The schedule of a task of the built-in assistant (#639): nothing runs a task
// yet, so the next run and the checks of its values are proved here, in the
// time zone of Paris whatever the shop's, across both changes of summer time.
if (class_exists('SomcpAssistantTask')) {
    ++$calls;
    $paris = new DateTimeZone('Europe/Paris');
    $nextOf = static function (array $task, string $after) use ($paris): string {
        $next = SomcpAssistantTask::nextRun($task, new DateTimeImmutable($after, $paris), $paris);
        if ($next->getTimezone()->getName() !== date_default_timezone_get()) {
            return 'given in ' . $next->getTimezone()->getName() . ', not in the time of the database';
        }

        return $next->setTimezone($paris)->format('Y-m-d H:i T');
    };
    $mismatch = [];
    $expectations = [
        'hourly, later in the hour' => [['frequency' => 'hourly', 'minute' => 15], '2026-12-14 10:05', '2026-12-14 10:15 CET'],
        'hourly, the next hour' => [['frequency' => 'hourly', 'minute' => 15], '2026-12-14 10:15', '2026-12-14 11:15 CET'],
        'hourly, at midnight' => [['frequency' => 'hourly', 'minute' => 0], '2026-12-31 23:30', '2027-01-01 00:00 CET'],
        'daily, today' => [['frequency' => 'daily', 'time' => '09:00'], '2026-12-14 08:00', '2026-12-14 09:00 CET'],
        'daily, tomorrow' => [['frequency' => 'daily', 'time' => '09:00'], '2026-12-14 09:00', '2026-12-15 09:00 CET'],
        'weekly, Sunday after Saturday' => [['frequency' => 'weekly', 'time' => '08:00', 'weekdays' => '7'], '2026-12-12 10:00', '2026-12-13 08:00 CET'],
        'weekly, Monday after Wednesday' => [['frequency' => 'weekly', 'time' => '08:00', 'weekdays' => '1,3'], '2026-12-16 09:00', '2026-12-21 08:00 CET'],
        'monthly, the same month' => [['frequency' => 'monthly', 'time' => '08:00', 'day' => 15], '2026-12-01 08:00', '2026-12-15 08:00 CET'],
        'monthly, the 31st in February' => [['frequency' => 'monthly', 'time' => '08:00', 'day' => 31], '2026-02-01 00:00', '2026-02-28 08:00 CET'],
        'monthly, the 31st in February of a leap year' => [['frequency' => 'monthly', 'time' => '08:00', 'day' => 31], '2028-02-01 00:00', '2028-02-29 08:00 CET'],
        'monthly, the 31st after the 31st of January' => [['frequency' => 'monthly', 'time' => '08:00', 'day' => 31], '2027-01-31 08:00', '2027-02-28 08:00 CET'],
        'daily, at 9:00 across summer time' => [['frequency' => 'daily', 'time' => '09:00'], '2026-03-28 12:00', '2026-03-29 09:00 CEST'],
        'daily, in the hour summer time skips' => [['frequency' => 'daily', 'time' => '02:30'], '2026-03-28 12:00', '2026-03-29 03:00 CEST'],
        'hourly, in the hour summer time skips' => [['frequency' => 'hourly', 'minute' => 30], '2026-03-29 01:45', '2026-03-29 03:00 CEST'],
        'daily, at 9:00 across winter time' => [['frequency' => 'daily', 'time' => '09:00'], '2026-10-24 12:00', '2026-10-25 09:00 CET'],
    ];
    foreach ($expectations as $label => [$task, $after, $expected]) {
        $got = $nextOf($task, $after);
        if ($got !== $expected) {
            $mismatch[] = $label . ': expected ' . $expected . ', read ' . $got;
        }
    }
    // The hour lived twice when winter time comes back: a daily task inside it
    // runs once that night.
    $runs = [];
    $at = new DateTimeImmutable('2026-10-25 00:00', $paris);
    for ($step = 0; $step < 2; ++$step) {
        $at = SomcpAssistantTask::nextRun(['frequency' => 'daily', 'time' => '02:30'], $at, $paris);
        $runs[] = $at->setTimezone($paris)->format('Y-m-d H:i');
    }
    if ($runs !== ['2026-10-25 02:30', '2026-10-26 02:30']) {
        $mismatch[] = 'a daily task in the hour lived twice: ' . implode(', ', $runs);
    }

    $valid = ['name' => 'Morning report', 'instruction' => 'Sum up the orders of yesterday.', 'frequency' => 'daily', 'time' => '08:30'];
    $refusals = [
        'name' => [['name' => '  '], ['name' => str_repeat('a', SomcpAssistantTask::NAME_MAX + 1)]],
        'instruction' => [['instruction' => '']],
        'frequency' => [['frequency' => 'yearly']],
        'minute' => [['frequency' => 'hourly', 'minute' => 60], ['frequency' => 'hourly', 'minute' => -1], ['frequency' => 'hourly', 'minute' => 'ten']],
        'time' => [['time' => '9:00'], ['time' => '24:00'], ['time' => '12:60']],
        'weekdays' => [['frequency' => 'weekly', 'weekdays' => ''], ['frequency' => 'weekly', 'weekdays' => '0,8']],
        'day' => [['frequency' => 'monthly', 'day' => 0], ['frequency' => 'monthly', 'day' => 32]],
    ];
    if (SomcpAssistantTask::validate($valid) !== []) {
        $mismatch[] = 'a valid task refused: ' . json_encode(SomcpAssistantTask::validate($valid));
    }
    if (SomcpAssistantTask::validate(['frequency' => 'hourly', 'minute' => 59] + $valid) !== []
        || SomcpAssistantTask::validate(['frequency' => 'weekly', 'weekdays' => '1,7'] + $valid) !== []
        || SomcpAssistantTask::validate(['frequency' => 'monthly', 'day' => 31] + $valid) !== []) {
        $mismatch[] = 'a valid hourly, weekly or monthly task refused';
    }
    foreach ($refusals as $field => $cases) {
        foreach ($cases as $case) {
            $errors = SomcpAssistantTask::validate($case + $valid);
            if (!isset($errors[$field])) {
                $mismatch[] = 'not refused on ' . $field . ': ' . json_encode($case);
            }
        }
    }

    // The key of the address the host calls (#641): minted once and kept,
    // nothing else matches it, and a call is noted. Put back as it was read.
    $idTaskShop = (int) $context->shop->id;
    $keptKeys = [];
    foreach ([SomcpAssistantTask::TOKEN, SomcpAssistantTask::LAST_CALL] as $key) {
        $keptKeys[$key] = Configuration::get($key, null, null, $idTaskShop);
    }
    Configuration::deleteByName(SomcpAssistantTask::TOKEN);
    if (SomcpAssistantTask::isToken($idTaskShop, '')) {
        $mismatch[] = 'an empty key accepted on a shop that has none';
    }
    $firstKey = SomcpAssistantTask::token($idTaskShop);
    if (!preg_match('/^[a-f0-9]{64}$/', $firstKey) || SomcpAssistantTask::token($idTaskShop) !== $firstKey) {
        $mismatch[] = 'the key is not 32 bytes in hex, or not kept: ' . $firstKey;
    }
    if (!SomcpAssistantTask::isToken($idTaskShop, $firstKey) || SomcpAssistantTask::isToken($idTaskShop, strtoupper($firstKey))
        || SomcpAssistantTask::isToken($idTaskShop, substr($firstKey, 0, 63)) || SomcpAssistantTask::isToken($idTaskShop, str_repeat('0', 64))) {
        $mismatch[] = 'the key is not the only one accepted';
    }
    Configuration::deleteByName(SomcpAssistantTask::LAST_CALL);
    SomcpAssistantTask::recordCall($idTaskShop);
    if (strtotime(SomcpAssistantTask::lastCall($idTaskShop)) === false || abs(strtotime(SomcpAssistantTask::lastCall($idTaskShop)) - time()) > 60) {
        $mismatch[] = 'the call is not noted: ' . SomcpAssistantTask::lastCall($idTaskShop);
    }
    if (!in_array(SomcpAssistantTask::rhythm($idTaskShop), SomcpAssistantTask::RHYTHMS, true) || SomcpAssistantTask::runDue($idTaskShop) !== 0) {
        $mismatch[] = 'the rhythm is not one of ' . implode(', ', SomcpAssistantTask::RHYTHMS) . ', or a task ran';
    }
    // The block Scheduled tasks (#644): a new key refuses the old one at
    // once, the address carries the key, and only the rhythms offered are
    // kept. Put back as it was read, with the key and the last call.
    $keptKeys[SomcpAssistantTask::RHYTHM] = Configuration::get(SomcpAssistantTask::RHYTHM, null, null, $idTaskShop);
    $newKey = SomcpAssistantTask::regenerate($idTaskShop);
    if ($newKey === $firstKey || SomcpAssistantTask::isToken($idTaskShop, $firstKey) || !SomcpAssistantTask::isToken($idTaskShop, $newKey)) {
        $mismatch[] = 'a regenerated key does not replace the old one';
    }
    if (strpos(SomcpAssistantTask::address($idTaskShop), 'key=' . $newKey) === false) {
        $mismatch[] = 'the address does not carry the key: ' . SomcpAssistantTask::address($idTaskShop);
    }
    if (SomcpAssistantTask::setRhythm($idTaskShop, 7) || !SomcpAssistantTask::setRhythm($idTaskShop, 30) || SomcpAssistantTask::rhythm($idTaskShop) !== 30) {
        $mismatch[] = 'a rhythm not offered was kept, or one offered refused';
    }
    foreach ($keptKeys as $key => $value) {
        Configuration::deleteByName($key);
        if ($value !== false && $value !== null && $value !== '') {
            Configuration::updateValue($key, $value, false, null, $idTaskShop);
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpAssistantTask (the next run, the checks and the key of a task): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpAssistantTask (the next run, the checks and the key of a task)');
    }
}

// The list of the scheduled tasks (#642): an employee reads his own tasks, a
// super administrator every task of the shop. Two tasks are written straight
// in the table, one for the super administrator and one he created for an
// employee without rights, and go whatever happens, with that employee.
if (class_exists('SomcpAssistantTask') && defined('SomcpAssistantChat::TASKS_READ_TOOL')) {
    ++$calls;
    $mismatch = [];
    $idTaskShop = (int) $context->shop->id;
    $idTaskEmployee = permissionlessEmployee((int) $context->language->id);
    $madeTasks = [];
    try {
        if ($idTaskEmployee <= 0) {
            throw new RuntimeException('no employee could be created');
        }
        $taskRow = static function (int $idEmployee, int $idCreator, string $name) use ($idTaskShop): int {
            Db::getInstance()->insert('somcp_assistant_task', [
                'id_shop' => $idTaskShop,
                'id_employee' => $idEmployee,
                'id_employee_creator' => $idCreator,
                'name' => pSQL($name),
                'instruction' => 'Sum up the orders of yesterday.',
                'frequency' => 'weekly',
                'time' => '08:30',
                'weekdays' => '1,5',
                'mode' => 'manual',
                'active' => 1,
                'next_run' => '2030-01-07 08:30:00',
            ]);

            return (int) Db::getInstance()->Insert_ID();
        };
        $madeTasks[] = $idAdminTask = $taskRow((int) $employee->id, 0, 'Shop test - admin task');
        $madeTasks[] = $idStaffTask = $taskRow($idTaskEmployee, (int) $employee->id, 'Shop test - staff task');

        $idsOf = static function (array $tasks): array {
            return array_map(static function (array $task): int { return (int) $task['id_task']; }, $tasks);
        };
        $staffTasks = SomcpAssistantTask::listFor(new Employee($idTaskEmployee), $idTaskShop);
        if ($idsOf($staffTasks) !== [$idStaffTask]) {
            $mismatch[] = 'an employee does not read only his own task: ' . json_encode($idsOf($staffTasks));
        }
        $adminIds = $idsOf(SomcpAssistantTask::listFor($employee, $idTaskShop));
        if (!in_array($idAdminTask, $adminIds, true) || !in_array($idStaffTask, $adminIds, true)) {
            $mismatch[] = 'a super administrator does not read every task: ' . json_encode($adminIds);
        }
        $staffTask = $staffTasks[0] ?? [];
        $expected = [
            'name' => 'Shop test - staff task',
            'frequency' => 'weekly',
            'time' => '08:30',
            'weekdays' => [1, 5],
            'mode' => 'manual',
            'active' => true,
            'employee' => ['id_employee' => $idTaskEmployee, 'name' => 'No Rights'],
            'created_by' => ['id_employee' => (int) $employee->id, 'name' => trim($employee->firstname . ' ' . $employee->lastname)],
            'last_run' => null,
            'last_status' => '',
        ];
        foreach ($expected as $key => $value) {
            if (!array_key_exists($key, $staffTask) || $staffTask[$key] !== $value) {
                $mismatch[] = $key . ': expected ' . json_encode($value) . ', read ' . json_encode($staffTask[$key] ?? 'nothing');
            }
        }
        if (!is_string($staffTask['next_run'] ?? null) || strtotime($staffTask['next_run']) !== strtotime('2030-01-07 08:30:00')) {
            $mismatch[] = 'next_run not in ISO 8601: ' . json_encode($staffTask['next_run'] ?? null);
        }
        foreach (SomcpAssistantTask::listFor($employee, $idTaskShop) as $task) {
            if ($task['id_task'] === $idAdminTask && $task['created_by'] !== null) {
                $mismatch[] = 'a task the employee created himself names a creator: ' . json_encode($task['created_by']);
            }
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($madeTasks as $idTask) {
            Db::getInstance()->delete('somcp_assistant_task', '`id_task` = ' . (int) $idTask);
        }
        if ($idTaskEmployee > 0) {
            $taskEmployee = new Employee($idTaskEmployee);
            $idTaskProfile = (int) $taskEmployee->id_profile;
            $taskEmployee->delete();
            (new Profile($idTaskProfile))->delete();
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpAssistantTask::listFor() (the scheduled tasks an employee reads): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpAssistantTask::listFor() (the scheduled tasks an employee reads)');
    }
}

// Creating, changing, pausing and deleting a scheduled task from the chat
// (#645): a field refused names itself, an unknown task and another
// employee's task are answered alike, the call that changes nothing says so,
// and a new task is manual and active whatever is asked. Every task made here
// goes whatever happens, with the employee without rights.
if (class_exists('SomcpAssistantTask') && method_exists('SomcpAssistantTask', 'create')) {
    ++$calls;
    $mismatch = [];
    $idTaskShop = (int) $context->shop->id;
    $idTaskEmployee = permissionlessEmployee((int) $context->language->id);
    $madeTasks = [];
    try {
        if ($idTaskEmployee <= 0) {
            throw new RuntimeException('no employee could be created');
        }
        $staff = new Employee($idTaskEmployee);
        $weekly = ['name' => 'Shop test - weekly sum', 'instruction' => 'Sum up the orders of the week.', 'frequency' => 'weekly', 'time' => '08:30', 'weekdays' => [5, 1]];

        $made = SomcpAssistantTask::create($employee, $idTaskShop, $weekly + ['mode' => 'auto']);
        $idTask = (int) ($made['answer']['id_task'] ?? 0);
        if ($idTask > 0) {
            $madeTasks[] = $idTask;
        }
        $task = $made['answer']['task'] ?? [];
        if (($made['answer']['created'] ?? false) !== true || ($task['mode'] ?? '') !== 'manual' || ($task['active'] ?? false) !== true
            || ($task['weekdays'] ?? []) !== [1, 5] || !is_string($task['next_run'] ?? null) || !array_key_exists('created_by', $task) || $task['created_by'] !== null) {
            $mismatch[] = 'create: ' . json_encode($made);
        }
        $fields = array_column($made['answer']['changes'] ?? [], 'field');
        if ($fields !== SomcpAssistantTask::FIELDS) {
            $mismatch[] = 'create does not list the fields set: ' . json_encode($fields);
        }

        $refused = SomcpAssistantTask::create($employee, $idTaskShop, ['name' => '', 'instruction' => 'x', 'frequency' => 'daily', 'time' => '25:00']);
        if (array_keys($refused['errors'] ?? []) !== ['time', 'name']) {
            $mismatch[] = 'create with a wrong time and no name: ' . json_encode($refused);
        }
        $noTime = SomcpAssistantTask::create($employee, $idTaskShop, ['name' => 'x', 'instruction' => 'x', 'frequency' => 'daily']);
        if (!isset($noTime['errors']['time'])) {
            $mismatch[] = 'a daily task without a time is not refused: ' . json_encode($noTime);
            $madeTasks[] = (int) ($noTime['answer']['id_task'] ?? 0);
        }
        $forStaff = SomcpAssistantTask::create($staff, $idTaskShop, $weekly + ['id_employee' => (int) $employee->id]);
        if (!isset($forStaff['errors']['id_employee'])) {
            $mismatch[] = 'an employee creates a task for someone else: ' . json_encode($forStaff);
            $madeTasks[] = (int) ($forStaff['answer']['id_task'] ?? 0);
        }

        // The card of a task (#647): Auto picked on it is kept, anything else
        // is manual, and the card shows what create() and update() would do,
        // or nothing of its own for a call they would refuse.
        $auto = SomcpAssistantTask::create($employee, $idTaskShop, $weekly, 'auto');
        $idAuto = (int) ($auto['answer']['id_task'] ?? 0);
        if ($idAuto > 0) {
            $madeTasks[] = $idAuto;
        }
        $odd = SomcpAssistantTask::create($employee, $idTaskShop, $weekly, 'always');
        if ((int) ($odd['answer']['id_task'] ?? 0) > 0) {
            $madeTasks[] = (int) $odd['answer']['id_task'];
        }
        if (($auto['answer']['task']['mode'] ?? '') !== 'auto' || ($odd['answer']['task']['mode'] ?? '') !== 'manual') {
            $mismatch[] = 'the mode picked on the card: ' . json_encode([$auto, $odd]);
        }
        $card = SomcpAssistantTask::preview($employee, $idTaskShop, true, $weekly);
        if (($card['kind'] ?? '') !== 'create' || ($card['task']['weekdays'] ?? []) !== [1, 5] || ($card['task']['name'] ?? '') !== 'Shop test - weekly sum'
            || ($card['runs_as'] ?? '') !== trim($employee->firstname . ' ' . $employee->lastname)) {
            $mismatch[] = 'the card of a creation: ' . json_encode($card);
        }
        if (SomcpAssistantTask::preview($staff, $idTaskShop, true, $weekly + ['id_employee' => (int) $employee->id]) !== null
            || SomcpAssistantTask::preview($employee, $idTaskShop, true, ['name' => '', 'instruction' => 'x', 'frequency' => 'daily', 'time' => '25:00']) !== null) {
            $mismatch[] = 'a card drawn for a creation that would be refused';
        }
        $change = SomcpAssistantTask::preview($employee, $idTaskShop, false, ['id_task' => $idAuto, 'name' => 'Shop test - renamed', 'time' => '08:30']);
        if (($change['kind'] ?? '') !== 'update' || ($change['changed'] ?? null) !== ['name']
            || ($change['before']['name'] ?? '') !== 'Shop test - weekly sum' || ($change['after']['name'] ?? '') !== 'Shop test - renamed'
            || ($change['after']['time'] ?? '') !== '08:30') {
            $mismatch[] = 'the card of a change: ' . json_encode($change);
        }
        if (SomcpAssistantTask::preview($staff, $idTaskShop, false, ['id_task' => $idAuto, 'name' => 'Taken']) !== null) {
            $mismatch[] = 'a card drawn for another employee\'s task';
        }

        // The mode on the card of a change (#666): the card preselects the
        // mode the task has now, even for id_task alone; the mode picked is
        // one more change, and null keeps it.
        $modeCard = SomcpAssistantTask::preview($employee, $idTaskShop, false, ['id_task' => $idAuto]);
        if (($modeCard['kind'] ?? '') !== 'update' || ($modeCard['changed'] ?? null) !== [] || ($modeCard['mode'] ?? '') !== 'auto') {
            $mismatch[] = 'the card of id_task alone: ' . json_encode($modeCard);
        }
        $toManual = SomcpAssistantTask::update($employee, $idTaskShop, ['id_task' => $idAuto], 'manual');
        if (($toManual['answer']['changed'] ?? false) !== true || ($toManual['answer']['changes'] ?? null) !== [['field' => 'mode', 'old' => 'auto', 'new' => 'manual']]
            || ($toManual['answer']['task']['mode'] ?? '') !== 'manual') {
            $mismatch[] = 'switching a task to Manual on its card: ' . json_encode($toManual);
        }
        $keptMode = SomcpAssistantTask::update($employee, $idTaskShop, ['id_task' => $idAuto], null);
        if (($keptMode['answer']['changed'] ?? true) !== false || ($keptMode['answer']['task']['mode'] ?? '') !== 'manual') {
            $mismatch[] = 'an update with no mode changed the mode: ' . json_encode($keptMode);
        }
        $backToAuto = SomcpAssistantTask::update($employee, $idTaskShop, ['id_task' => $idAuto], 'auto');
        if (($backToAuto['answer']['task']['mode'] ?? '') !== 'auto') {
            $mismatch[] = 'switching a task back to Auto on its card: ' . json_encode($backToAuto);
        }

        $unchanged = SomcpAssistantTask::update($employee, $idTaskShop, ['id_task' => $idTask, 'time' => '08:30', 'name' => ' Shop test - weekly sum ']);
        if (($unchanged['answer']['changed'] ?? true) !== false || ($unchanged['answer']['changes'] ?? null) !== []) {
            $mismatch[] = 'update with the same values: ' . json_encode($unchanged);
        }
        $updated = SomcpAssistantTask::update($employee, $idTaskShop, ['id_task' => $idTask, 'frequency' => 'monthly', 'day' => 31, 'time' => '09:15']);
        $expectedChanges = [
            ['field' => 'frequency', 'old' => 'weekly', 'new' => 'monthly'],
            ['field' => 'time', 'old' => '08:30', 'new' => '09:15'],
            ['field' => 'day', 'old' => 1, 'new' => 31],
        ];
        if (($updated['answer']['changes'] ?? null) !== $expectedChanges || ($updated['answer']['task']['instruction'] ?? '') !== 'Sum up the orders of the week.') {
            $mismatch[] = 'update: ' . json_encode($updated);
        }
        $badDay = SomcpAssistantTask::update($employee, $idTaskShop, ['id_task' => $idTask, 'day' => 32]);
        if (array_keys($badDay['errors'] ?? []) !== ['day']) {
            $mismatch[] = 'update with day 32: ' . json_encode($badDay);
        }

        $paused = SomcpAssistantTask::pause($employee, $idTaskShop, ['id_task' => $idTask, 'active' => false]);
        if (($paused['answer']['changes'] ?? null) !== [['field' => 'active', 'old' => true, 'new' => false]]) {
            $mismatch[] = 'pause: ' . json_encode($paused);
        }
        $again = SomcpAssistantTask::pause($employee, $idTaskShop, ['id_task' => $idTask, 'active' => false]);
        if (($again['answer']['changed'] ?? true) !== false) {
            $mismatch[] = 'pause of a paused task: ' . json_encode($again);
        }
        if (!isset(SomcpAssistantTask::pause($employee, $idTaskShop, ['id_task' => $idTask, 'active' => 'no'])['errors']['active'])) {
            $mismatch[] = 'pause with active "no" is not refused';
        }

        // Another employee's task, and a task that does not exist, are both unknown.
        foreach (['update' => ['name' => 'Taken'], 'pause' => ['active' => true], 'delete' => []] as $method => $more) {
            $other = SomcpAssistantTask::$method($staff, $idTaskShop, ['id_task' => $idTask] + $more);
            $missing = SomcpAssistantTask::$method($employee, $idTaskShop, ['id_task' => 999999] + $more);
            if (!isset($other['errors']['id_task']) || !isset($missing['errors']['id_task'])) {
                $mismatch[] = $method . ' of another employee\'s task or of an unknown one: ' . json_encode([$other, $missing]);
            }
        }
        $own = SomcpAssistantTask::create($staff, $idTaskShop, $weekly);
        $idOwn = (int) ($own['answer']['id_task'] ?? 0);
        if ($idOwn > 0) {
            $madeTasks[] = $idOwn;
        }
        $renamed = SomcpAssistantTask::update($staff, $idTaskShop, ['id_task' => $idOwn, 'name' => 'Shop test - mine']);
        if (($renamed['answer']['changes'] ?? null) !== [['field' => 'name', 'old' => 'Shop test - weekly sum', 'new' => 'Shop test - mine']]) {
            $mismatch[] = 'an employee does not change his own task: ' . json_encode($renamed);
        }

        $deleted = SomcpAssistantTask::delete($employee, $idTaskShop, ['id_task' => $idTask]);
        $left = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_assistant_task` WHERE `id_task` = ' . $idTask);
        if (($deleted['answer']['deleted'] ?? false) !== true || ($deleted['answer']['task']['id_task'] ?? 0) !== $idTask || $left !== 0) {
            $mismatch[] = 'delete: ' . json_encode($deleted) . ', rows left ' . $left;
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($madeTasks as $idTask) {
            Db::getInstance()->delete('somcp_assistant_task', '`id_task` = ' . (int) $idTask);
        }
        if ($idTaskEmployee > 0) {
            $taskEmployee = new Employee($idTaskEmployee);
            $idTaskProfile = (int) $taskEmployee->id_profile;
            $taskEmployee->delete();
            (new Profile($idTaskProfile))->delete();
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpAssistantTask::create(), update(), pause() and delete() (the scheduled tasks written from the chat): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpAssistantTask::create(), update(), pause() and delete() (the scheduled tasks written from the chat)');
    }
}

// What the schema of a file field says (#677): the formats and the size of the
// rule the field declares, so an assistant never sends a file the shop refuses.
++$calls;
$mismatch = [];
foreach ([
    'no rule given' => [null, 'x Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.'],
    'GIF alone' => [SomcpUpload::rule(['gif'], SomcpUpload::IMAGE_MAX_BYTES), 'x Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). GIF; never file content.'],
    '4 000 000 bytes' => [SomcpUpload::rule(SomcpUpload::IMAGES, 4000000), 'x Its url (public https, no redirect, 3.8 MB at most) or an upload_ref (somcp_upload_file). JPEG, PNG, GIF or WebP; never file content.'],
    'the favicon' => [SomcpUpload::favicon(), 'x Its url (public https, no redirect, 10 MB at most) or an upload_ref (somcp_upload_file). ICO; never file content.'],
    'a size read in the shop' => [SomcpUpload::rule(['pdf'], static function (): int {
        throw new RuntimeException('The setting was read.');
    }), 'x Its url (public https, no redirect, the size the shop allows) or an upload_ref (somcp_upload_file). PDF; never file content.'],
] as $what => [$rule, $expected]) {
    $said = SomcpUpload::schema('x', 'it', $rule)['description'];
    if ($said !== $expected) {
        $mismatch[] = $what . ': ' . $said;
    }
}
foreach ([
    'somcp_create_slide' => ['image', 'JPEG, PNG or GIF;', '10 MB'],
    'somcp_update_slide' => ['image', 'JPEG, PNG or GIF;', '10 MB'],
    'somcp_create_reassurance_block' => ['image', 'JPEG, PNG or GIF;', '10 MB'],
    'somcp_update_reassurance_block' => ['image', 'JPEG, PNG or GIF;', '10 MB'],
    'somcp_create_order_status' => ['icon', '. GIF;', '10 MB'],
    'somcp_update_order_status' => ['icon', '. GIF;', '10 MB'],
    'somcp_update_banner' => ['image', 'JPEG, PNG, GIF or WebP;', '3.8 MB'],
    'somcp_update_logos' => ['favicon', '. ICO;', '10 MB'],
] as $name => [$field, $formats, $size]) {
    $tool = $registry->get($name);
    $said = $tool === null ? '' : (string) ($tool->describe()['inputSchema']['properties'][$field]['description'] ?? '');
    if (strpos($said, $formats) === false || strpos($said, 'no redirect, ' . $size . ' at most') === false) {
        $mismatch[] = $name . ' ' . $field . ': ' . $said;
    }
}
if ($mismatch !== []) {
    $failures[] = 'SomcpUpload::schema() (the formats and the size of the rule): ' . implode('; ', $mismatch);
} else {
    printf("  %-6s %s\n", 'ok', 'SomcpUpload::schema() (the formats and the size of the rule)');
}

// The conversations of the chatbot (#650): nothing writes one yet, so rows are
// written straight in the tables, dated 13 and 11 months ago, and go whatever
// happens. The purge keeps the second, takes the first with its messages and
// runs once a day; erasing a customer takes his conversations alone.
if (class_exists('SomcpChatbot')) {
    ++$calls;
    $mismatch = [];
    $db = Db::getInstance();
    $madeChats = [];
    $keptPurge = Configuration::getGlobalValue('SOMCP_CHATBOT_PURGED_AT');
    $chatOf = static function (int $idCustomer, string $age) use ($db, &$madeChats): int {
        $date = date('Y-m-d H:i:s', (int) strtotime($age));
        $db->insert('somcp_chatbot_conversation', [
            'id_shop' => 1,
            'id_lang' => (int) Configuration::get('PS_LANG_DEFAULT'),
            'id_customer' => $idCustomer,
            'date_add' => $date,
            'date_upd' => $date,
        ]);
        $id = (int) $db->Insert_ID();
        $madeChats[] = $id;
        foreach (['customer', 'chatbot'] as $role) {
            $db->insert('somcp_chatbot_message', ['id_conversation' => $id, 'role' => $role, 'content' => 'Shop test', 'date_add' => $date]);
        }

        return $id;
    };
    $rowsOf = static function (int $id) use ($db): int {
        return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` = ' . $id)
            + (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_chatbot_message` WHERE `id_conversation` = ' . $id);
    };
    try {
        foreach (['somcp_chatbot_conversation', 'somcp_chatbot_message'] as $table) {
            if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'')) {
                $mismatch[] = 'the table ' . $table . ' is missing after install';
            }
        }
        if ($mismatch === []) {
            $old = $chatOf(0, '-13 months');
            $recent = $chatOf(0, '-11 months');
            Configuration::deleteByName('SOMCP_CHATBOT_PURGED_AT');
            SomcpChatbot::purgeIfDue();
            if ($rowsOf($old) !== 0) {
                $mismatch[] = 'a conversation of 13 months is kept, rows left ' . $rowsOf($old);
            }
            if ($rowsOf($recent) !== 3) {
                $mismatch[] = 'a conversation of 11 months is not kept whole, rows left ' . $rowsOf($recent);
            }
            $again = $chatOf(0, '-13 months');
            SomcpChatbot::purgeIfDue();
            if ($rowsOf($again) !== 3) {
                $mismatch[] = 'a second purge the same day deleted, rows left ' . $rowsOf($again);
            }

            $mine = $chatOf(2, '-1 day');
            $theirs = $chatOf(3, '-1 day');
            SomcpChatbot::eraseCustomer(2);
            if ($rowsOf($mine) !== 0 || $rowsOf($theirs) !== 3 || $rowsOf($recent) !== 3) {
                $mismatch[] = 'erasing customer 2 left ' . $rowsOf($mine) . ' of his rows, ' . $rowsOf($theirs) . ' of 3 of customer 3 and ' . $rowsOf($recent) . ' of 3 of a visitor';
            }
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($madeChats as $id) {
            $db->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $id);
            $db->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $id);
        }
        Configuration::deleteByName('SOMCP_CHATBOT_PURGED_AT');
        if ($keptPurge !== false && $keptPurge !== null && $keptPurge !== '') {
            Configuration::updateGlobalValue('SOMCP_CHATBOT_PURGED_AT', $keptPurge);
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (how long a conversation of the chatbot is kept): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (how long a conversation of the chatbot is kept)');
    }
}

// The marketing e-mails (#681): no tool sends one yet, so the class is asked
// straight, about a customer made here. Who may receive, what an event key
// is, a send written once and written again after a refusal, the count of
// the hour, the cap, and nothing left of a customer once he is deleted.
if (class_exists('SomcpMailing')) {
    ++$calls;
    $mismatch = [];
    $db = Db::getInstance();
    $mailShop = (int) Context::getContext()->shop->id;
    $mailGroup = (int) Shop::getGroupFromShop($mailShop);
    $mailMade = [];
    $mailCustomer = static function (string $email, bool $newsletter, int $idShop) use (&$mailMade): Customer {
        $customer = new Customer();
        $customer->firstname = 'Shop';
        $customer->lastname = 'Test';
        $customer->email = $email;
        $customer->passwd = Tools::hash(Tools::passwdGen(16));
        $customer->newsletter = $newsletter;
        $customer->id_shop = $idShop;
        $customer->id_shop_group = (int) Shop::getGroupFromShop($idShop);
        $customer->add();
        $mailMade[] = (int) $customer->id;

        return $customer;
    };
    $mailRows = static function (int $idCustomer) use ($db): int {
        return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_customer` = ' . (int) $idCustomer);
    };
    // The rows of the cap are read and put back as they are: on a single
    // shop PrestaShop deletes nothing "from the context".
    $capRows = $db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'' . pSQL(SomcpMailing::HOURLY_CAP) . '\'') ?: [];
    $dropCap = static function () use ($db): void {
        $db->delete('configuration', '`name` = \'' . pSQL(SomcpMailing::HOURLY_CAP) . '\'');
        Configuration::loadConfiguration();
    };
    try {
        $reader = $mailCustomer('somcp-mailing@example.com', false, $mailShop);
        $idReader = (int) $reader->id;
        if (SomcpMailing::mayReceive($idReader, $mailShop) !== 'Newsletter is not ticked on this account') {
            $mismatch[] = 'Newsletter off: ' . json_encode(SomcpMailing::mayReceive($idReader, $mailShop));
        }
        $reader->newsletter = true;
        $reader->update();
        if (SomcpMailing::mayReceive($idReader, $mailShop) !== null) {
            $mismatch[] = 'Newsletter on: ' . json_encode(SomcpMailing::mayReceive($idReader, $mailShop));
        }
        $reader->active = false;
        $reader->update();
        if (SomcpMailing::mayReceive($idReader, $mailShop) !== 'account disabled') {
            $mismatch[] = 'a disabled account: ' . json_encode(SomcpMailing::mayReceive($idReader, $mailShop));
        }
        $reader->active = true;
        $reader->update();
        if (SomcpMailing::mayReceive(0, $mailShop) !== 'no customer account') {
            $mismatch[] = 'customer 0: ' . json_encode(SomcpMailing::mayReceive(0, $mailShop));
        }

        // A customer of a shop that does not share its customers with this
        // one: only a shop with several shops has one.
        $shared = array_map('intval', Shop::getSharedShops($mailShop, Shop::SHARE_CUSTOMER) ?: [$mailShop]);
        $elsewhere = array_values(array_diff(array_map('intval', Shop::getShops(false, null, true)), $shared));
        if ($elsewhere !== []) {
            $other = $mailCustomer('somcp-mailing-other@example.com', true, $elsewhere[0]);
            if (SomcpMailing::mayReceive((int) $other->id, $mailShop) !== 'no customer account') {
                $mismatch[] = 'the customer of shop ' . $elsewhere[0] . ': ' . json_encode(SomcpMailing::mayReceive((int) $other->id, $mailShop));
            }
            if (SomcpMailing::mayReceive((int) $other->id, $elsewhere[0]) !== null) {
                $mismatch[] = 'the customer of shop ' . $elsewhere[0] . ' asked from his shop: ' . json_encode(SomcpMailing::mayReceive((int) $other->id, $elsewhere[0]));
            }
        }

        $keys = ['campaign:spring-sale' => true, 'abandoned_cart:42' => true, 'Campaign:X' => false, 'campaign:' => false,
            'campaign' => false, "campaign:x\n" => false, 'campaign:' . str_repeat('a', 120) => false];
        foreach ($keys as $key => $expected) {
            if (SomcpMailing::isValidEventKey((string) $key) !== $expected) {
                $mismatch[] = 'the event key ' . json_encode(Tools::substr((string) $key, 0, 24)) . ' is ' . ($expected ? 'refused' : 'accepted');
            }
        }

        $before = SomcpMailing::sentLastHour($mailShop);
        $first = SomcpMailing::record($idReader, $mailShop, 'campaign:shop-test', str_repeat('s', 300), 1, false);
        if ($first <= 0 || SomcpMailing::alreadySent($idReader, $mailShop, 'campaign:shop-test')) {
            $mismatch[] = 'a refused send: row ' . $first . ', already sent ' . json_encode(SomcpMailing::alreadySent($idReader, $mailShop, 'campaign:shop-test'));
        }
        $second = SomcpMailing::record($idReader, $mailShop, 'campaign:shop-test', 'Spring sale', 1, true);
        if ($second !== $first || $mailRows($idReader) !== 1 || !SomcpMailing::alreadySent($idReader, $mailShop, 'campaign:shop-test')) {
            $mismatch[] = 'the send tried again: row ' . $second . ' after ' . $first . ', ' . $mailRows($idReader) . ' rows';
        }
        // One sent is never written again: it would send it twice.
        if (SomcpMailing::record($idReader, $mailShop, 'campaign:shop-test', 'Again', 1, true) !== 0) {
            $mismatch[] = 'a send already sent is written again';
        }
        $subject = (string) $db->getValue('SELECT `subject` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_send` = ' . (int) $first);
        if ($subject !== 'Spring sale') {
            $mismatch[] = 'the subject kept is ' . json_encode($subject);
        }
        SomcpMailing::record($idReader, $mailShop, 'campaign:shop-test-long', str_repeat('s', 300), 1, false);
        $long = (string) $db->getValue('SELECT `subject` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_customer` = ' . $idReader . ' AND `event_key` = \'campaign:shop-test-long\'');
        if (Tools::strlen($long) !== 255) {
            $mismatch[] = 'a subject of 300 characters is kept on ' . Tools::strlen($long);
        }
        if (SomcpMailing::sentLastHour($mailShop) !== $before + 2) {
            $mismatch[] = 'the hour counts ' . (SomcpMailing::sentLastHour($mailShop) - $before) . ' of 2, one sent and one refused';
        }
        if (SomcpMailing::record($idReader, $mailShop, 'Campaign:X', 'x', 1, true) !== 0 || SomcpMailing::record(0, $mailShop, 'campaign:x', 'x', 1, true) !== 0) {
            $mismatch[] = 'a row is written for a wrong key or for customer 0';
        }

        $dropCap();
        if (SomcpMailing::hourlyCap($mailShop) !== SomcpMailing::DEFAULT_HOURLY_CAP) {
            $mismatch[] = 'the cap of a shop that set none is ' . SomcpMailing::hourlyCap($mailShop);
        }
        foreach (['0' => SomcpMailing::DEFAULT_HOURLY_CAP, 'many' => SomcpMailing::DEFAULT_HOURLY_CAP, '25' => 25] as $stored => $expected) {
            Configuration::updateValue(SomcpMailing::HOURLY_CAP, (string) $stored, false, $mailGroup, $mailShop);
            if (SomcpMailing::hourlyCap($mailShop) !== $expected) {
                $mismatch[] = 'the cap with ' . json_encode((string) $stored) . ' stored is ' . SomcpMailing::hourlyCap($mailShop);
            }
        }

        // Deleted as the back office deletes: the hook of the module takes
        // his rows with him.
        $reader->delete();
        if ($mailRows($idReader) !== 0) {
            $mismatch[] = 'the customer deleted leaves ' . $mailRows($idReader) . ' rows';
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($mailMade as $id) {
            $db->delete('somcp_mailing_send', '`id_customer` = ' . (int) $id);
            $left = new Customer($id);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
        $dropCap();
        foreach ($capRows as $capRow) {
            $db->insert('configuration', array_map(static function ($value) {
                return $value === null ? null : pSQL((string) $value);
            }, $capRow), true);
        }
        Configuration::loadConfiguration();
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpMailing (who may receive a marketing e-mail, and what was sent): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpMailing (who may receive a marketing e-mail, and what was sent)');
    }
}

// The way out of a marketing e-mail (#689): the token of the address, the
// two headers on the message the module sends and on no other, and what
// unsubscribing writes. The address itself is knocked on in attacks.php.
if (class_exists('SomcpMailing') && method_exists('SomcpMailing', 'unsubscribeUrl')) {
    ++$calls;
    $mismatch = [];
    $db = Db::getInstance();
    $outShop = (int) Context::getContext()->shop->id;
    $outLang = (int) Configuration::get('PS_LANG_DEFAULT');
    $outCustomer = new Customer();
    $outCustomer->firstname = 'Shop';
    $outCustomer->lastname = 'Test';
    $outCustomer->email = 'somcp-way-out@example.com';
    $outCustomer->passwd = Tools::hash(Tools::passwdGen(16));
    $outCustomer->newsletter = true;
    $outCustomer->add();
    $idOut = (int) $outCustomer->id;
    $logBefore = (int) $db->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'somcp_log`');
    try {
        $address = SomcpMailing::unsubscribeUrl($idOut, $outShop, $outLang);
        parse_str((string) parse_url($address, PHP_URL_QUERY), $outQuery);
        $token = (string) ($outQuery['c'] ?? '');
        if (strpos($address, 'unsubscribe') === false || strpos($address, 'example.com') !== false
            || SomcpMailing::customerOfToken($token, $outShop) !== $idOut) {
            $mismatch[] = 'the token of ' . $address . ' names customer ' . SomcpMailing::customerOfToken($token, $outShop) . ', not ' . $idOut;
        }
        $changed = substr($token, 0, -1) . (substr($token, -1) === '0' ? '1' : '0');
        $refused = ['one character changed' => [$changed, $outShop], 'another shop' => [$token, $outShop + 1000],
            'another customer under the same signature' => [($idOut + 1) . substr($token, strlen((string) $idOut)), $outShop],
            'no signature' => [(string) $idOut, $outShop], 'a line after it' => [$token . "\n", $outShop], 'nothing' => ['', $outShop]];
        foreach ($refused as $what => [$given, $shop]) {
            if (SomcpMailing::customerOfToken($given, $shop) !== 0) {
                $mismatch[] = 'a token with ' . $what . ' names customer ' . SomcpMailing::customerOfToken($given, $shop);
            }
        }

        // The message of the version, as Mail::send() hands it to the hook.
        $messageClass = class_exists('Swift_Message') ? 'Swift_Message' : 'Symfony\Component\Mime\Email';
        $headersOf = static function ($message): array {
            $lines = [];
            foreach (['List-Unsubscribe', 'List-Unsubscribe-Post'] as $name) {
                $header = $message->getHeaders()->get($name);
                $lines[] = $header === null ? '' : trim((string) $header->toString());
            }

            return $lines;
        };
        $module = Module::getInstanceByName('somcp');
        $outside = new $messageClass();
        $module->hookActionMailAlterMessageBeforeSend(['message' => $outside]);
        SomcpMailing::alterMessage($outside);
        if ($headersOf($outside) !== ['', '']) {
            $mismatch[] = 'an e-mail the module does not send gets ' . json_encode($headersOf($outside));
        }
        $inside = new $messageClass();
        $returned = SomcpMailing::sending($address, static function () use ($module, $inside): string {
            // Twice, as two modules altering one message would: one header each.
            $module->hookActionMailAlterMessageBeforeSend(['message' => $inside]);
            $module->hookActionMailAlterMessageBeforeSend(['message' => $inside]);

            return 'sent';
        });
        $secure = strpos($address, 'https://') === 0;
        $expected = ['List-Unsubscribe: <' . $address . '>', $secure ? 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' : ''];
        if ($returned !== 'sent' || $headersOf($inside) !== $expected) {
            $mismatch[] = 'the message of the module gets ' . json_encode($headersOf($inside)) . ', expected ' . json_encode($expected);
        }
        foreach (['http://shop.example/out' => '', 'https://shop.example/out' => 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'] as $given => $post) {
            $message = new $messageClass();
            SomcpMailing::sending($given, static function () use ($message): void {
                SomcpMailing::alterMessage($message);
            });
            if ($headersOf($message) !== ['List-Unsubscribe: <' . $given . '>', $post]) {
                $mismatch[] = 'with the address ' . $given . ': ' . json_encode($headersOf($message));
            }
        }
        // A send that fails must not leave the address for the next e-mail.
        try {
            SomcpMailing::sending($address, static function (): void {
                throw new RuntimeException('refused');
            });
        } catch (RuntimeException $e) {
        }
        $after = new $messageClass();
        SomcpMailing::alterMessage($after);
        SomcpMailing::alterMessage(null);
        if ($headersOf($after) !== ['', '']) {
            $mismatch[] = 'the e-mail after a send that failed gets ' . json_encode($headersOf($after));
        }

        $older = SomcpMailing::record($idOut, $outShop, 'campaign:shop-test-older', 'Older', $outLang, true);
        $db->update('somcp_mailing_send', ['date_add' => date('Y-m-d H:i:s', time() - 86400)], '`id_send` = ' . (int) $older);
        $newest = SomcpMailing::record($idOut, $outShop, 'campaign:shop-test-newest', 'Newest', $outLang, true);
        $refusedSend = SomcpMailing::record($idOut, $outShop, 'campaign:shop-test-refused', 'Refused', $outLang, false);
        $accountOf = static function () use ($db, $idOut): array {
            return (array) $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . $idOut);
        };
        $marked = static function () use ($db, $idOut): array {
            return array_map('intval', array_column($db->executeS('SELECT `id_send` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_customer` = ' . $idOut . ' AND `date_unsubscribed` IS NOT NULL') ?: [], 'id_send'));
        };
        $accountBefore = $accountOf();
        SomcpMailing::unsubscribe($idOut, $outShop);
        $accountAfter = $accountOf();
        $moved = array_keys(array_diff_assoc($accountAfter, $accountBefore));
        if ((int) ($accountAfter['newsletter'] ?? 1) !== 0 || $moved !== ['newsletter']) {
            $mismatch[] = 'unsubscribing changed the columns ' . json_encode($moved) . ' of the account';
        }
        if ($marked() !== [$newest] || $refusedSend <= 0) {
            $mismatch[] = 'the message he left after is ' . json_encode($marked()) . ', expected row ' . $newest;
        }
        $logged = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_log` WHERE `event` = \'mailing_unsubscribed\' AND `id_log` > ' . $logBefore);
        $stamp = (string) $db->getValue('SELECT `date_unsubscribed` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_send` = ' . (int) $newest);
        $db->update('somcp_mailing_send', ['date_unsubscribed' => '2020-01-01 00:00:00'], '`id_send` = ' . (int) $newest);
        SomcpMailing::unsubscribe($idOut, $outShop);
        $again = (string) $db->getValue('SELECT `date_unsubscribed` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_send` = ' . (int) $newest);
        $loggedAgain = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_log` WHERE `event` = \'mailing_unsubscribed\' AND `id_log` > ' . $logBefore);
        if ($stamp === '' || $again !== '2020-01-01 00:00:00' || $marked() !== [$newest] || $loggedAgain !== $logged) {
            $mismatch[] = 'a second unsubscribe wrote again: date ' . $again . ', rows ' . json_encode($marked()) . ', log lines ' . $logged . ' then ' . $loggedAgain;
        }

        $outCustomer->delete();
        if (SomcpMailing::customerOfToken($token, $outShop) !== 0) {
            $mismatch[] = 'the token of a deleted customer still names him';
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $db->delete('somcp_mailing_send', '`id_customer` = ' . $idOut);
        $db->delete('somcp_log', '`event` = \'mailing_unsubscribed\' AND `id_log` > ' . $logBefore);
        $left = new Customer($idOut);
        if (Validate::isLoadedObject($left)) {
            $left->delete();
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpMailing (the way out of a marketing e-mail): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpMailing (the way out of a marketing e-mail)');
    }
}

// The words and the layout of a marketing e-mail (#690): what is refused in
// a content, every problem at once, what the template takes for a customer
// whose name holds what must never be read as a variable or as markup, and
// the eight files of the template, and the layout added to the e-mail themes
// of the shop so Design > Email Theme generates it in the theme picked.
if (class_exists('SomcpMailing') && method_exists('SomcpMailing', 'templateVars')) {
    ++$calls;
    $mismatch = [];
    $wordShop = (int) Context::getContext()->shop->id;
    $wordLang = (int) Configuration::get('PS_LANG_DEFAULT');
    try {
        $home = Context::getContext()->link->getPageLink('index', true, $wordLang, null, false, $wordShop);
        // A picture of this shop: its logo, by the address the shop serves it at.
        $picture = rtrim($home, '/') . '/img/' . Configuration::get('PS_LOGO');
        $picture = preg_replace('#/[a-z]{2}/img/#', '/img/', $picture);
        $problems = [];
        $full = [
            ['type' => 'image', 'url' => $picture, 'alt' => 'Spring sale', 'link' => 'https://elsewhere.example/sale?a=1&b=2'],
            ['type' => 'heading', 'text' => 'Hello {firstname}'],
            ['type' => 'text', 'text' => "Dear {firstname} {lastname},\r\nour \"sale\" starts.\r\n\r\nSee you soon."],
            ['type' => 'button', 'label' => 'See & buy', 'url' => $home . '?a=1&b=2'],
            ['type' => 'divider'],
            ['type' => 'heading', 'text' => 'And more'],
            ['type' => 'button', 'label' => 'Our partner', 'url' => 'https://elsewhere.example/'],
        ];
        $content = SomcpMailing::content($full, $wordShop, $problems);
        if ($content === null || $problems !== [] || count($content) !== 7 || $content[2]['text'] !== "Dear {firstname} {lastname},\nour \"sale\" starts.\n\nSee you soon."
            || $content[3]['url'] !== $home . '?a=1&b=2' || $content[0]['url'] !== $picture) {
            $mismatch[] = 'a message of seven blocks is refused or changed: ' . json_encode($problems) . ' ' . json_encode($content);
        }
        $links = $content === null ? [] : SomcpMailing::links($content, $wordShop);
        if (array_column($links, 'external') !== [true, false, true] || array_column($links, 'block') !== [0, 3, 6]) {
            $mismatch[] = 'the links of the message are ' . json_encode($links);
        }
        $problems = [];
        if (SomcpMailing::content([['type' => 'text', 'text' => 'Only words.']], $wordShop, $problems) !== [['type' => 'text', 'text' => 'Only words.']] || $problems !== []) {
            $mismatch[] = 'one text alone is refused: ' . json_encode($problems);
        }

        $wrong = [
            'blocks: required - a list of blocks, each with its type among heading, text, image, button, divider' => [],
            'blocks[0].text: required' => [['type' => 'text', 'text' => '  ']],
            'blocks[0].text: plain text, without < or >' => [['type' => 'heading', 'text' => '<b>Sale</b>']],
            'blocks[0].text: only {firstname} and {lastname} are filled in' => [['type' => 'text', 'text' => 'Welcome to {shop_name}']],
            'blocks[1].url: required' => [['type' => 'text', 'text' => 'x'], ['type' => 'button', 'label' => 'Go']],
            'blocks[0].label: required' => [['type' => 'button', 'url' => $home]],
            'blocks[0].url: a full address starting with https://' => [['type' => 'button', 'label' => 'Go', 'url' => 'javascript:alert(1)']],
            'blocks[1].url: a full address starting with https://' => [['type' => 'text', 'text' => 'x'], ['type' => 'button', 'label' => 'Go', 'url' => 'http://elsewhere.example/']],
            'blocks[0].label: no braces - {firstname} and {lastname} are filled in a heading and a text only' => [['type' => 'button', 'label' => 'Go {firstname}', 'url' => $home]],
            'blocks[0].type: one of heading, text, image, button, divider' => [['type' => 'html', 'text' => 'x']],
            'blocks[1].type: one of heading, text, image, button, divider' => [['type' => 'text', 'text' => 'x'], 'a line'],
            'blocks[0].html: not a field of this tool' => [['type' => 'text', 'text' => 'x', 'html' => 'y']],
            'blocks[0].url: not a field of this tool' => [['type' => 'text', 'text' => 'x', 'url' => $home]],
            'blocks[0].text: ' . SomcpMailing::HEADING_MAX . ' characters at most, ' . (SomcpMailing::HEADING_MAX + 1) . ' given' => [['type' => 'heading', 'text' => str_repeat('a', SomcpMailing::HEADING_MAX + 1)]],
            'blocks[0].text: a text' => [['type' => 'text', 'text' => ['x']]],
            'blocks[0].url: a picture of this shop - put it on the shop with somcp_upload_marketing_image and give the address it answers' => [['type' => 'image', 'url' => 'https://elsewhere.example/banner.png', 'alt' => 'Sale']],
            'blocks[0].url: a JPEG, PNG, GIF or WebP picture' => [['type' => 'image', 'url' => $home . 'img/banner.svg', 'alt' => 'Sale']],
            'blocks[0].alt: required' => [['type' => 'image', 'url' => $picture]],
            'blocks[0].link: a full address starting with https://' => [['type' => 'image', 'url' => $picture, 'alt' => 'Sale', 'link' => 'ftp://elsewhere.example/']],
            'blocks: a message of separators alone says nothing' => [['type' => 'divider'], ['type' => 'divider']],
            'blocks: ' . SomcpMailing::BLOCKS_MAX . ' at most, ' . (SomcpMailing::BLOCKS_MAX + 1) . ' given' => array_fill(0, SomcpMailing::BLOCKS_MAX + 1, ['type' => 'divider']),
        ];
        foreach ($wrong as $expected => $given) {
            $problems = [];
            if (SomcpMailing::content($given, $wordShop, $problems) !== null || !in_array($expected, $problems, true)) {
                $mismatch[] = Tools::substr((string) json_encode($given), 0, 120) . ' does not answer "' . $expected . '" but ' . json_encode($problems);
            }
        }
        // Every mistake of one message in one answer, each under its block.
        $problems = ['kept'];
        SomcpMailing::content([['type' => 'heading', 'text' => '<b>'], ['type' => 'text'], ['type' => 'button', 'label' => 'Go'], ['type' => 'image', 'url' => $picture, 'alt' => 'x', 'colour' => 'red']], $wordShop, $problems);
        $expected = ['kept', 'blocks[0].text: plain text, without < or >', 'blocks[1].text: required', 'blocks[2].url: required', 'blocks[3].colour: not a field of this tool'];
        if ($problems !== $expected) {
            $mismatch[] = 'every mistake at once: ' . json_encode($problems);
        }

        // Never saved: nothing of this customer reaches the shop.
        $reader = new Customer();
        $reader->firstname = 'Ann & {color}';
        $reader->lastname = '<b>Lee</b>';
        $vars = $content === null ? [] : SomcpMailing::templateVars($content, $reader, $wordShop, $wordLang);
        $html = (string) ($vars['{content_html}'] ?? '');
        $positions = array_map(static function (string $part) use ($html) {
            return strpos($html, $part);
        }, ['<img ', '>Hello Ann &amp; color</div>', 'Dear Ann &amp; color bLee/b,<br>our &quot;sale&quot; starts.', '>See &amp; buy</a>', 'border-top', '>And more</div>', '>Our partner</a>']);
        $ordered = $positions;
        sort($ordered);
        $checks = [
            'the blocks in their order' => [!in_array(false, $positions, true) && $ordered === $positions, $positions],
            'two paragraphs and a line break' => [substr_count($html, '<p ') === 2 && substr_count($html, '<br>') === 1, $html],
            'the picture, its words and its link' => [strpos($html, '<a href="https://elsewhere.example/sale?a=1&amp;b=2"><img src="' . htmlspecialchars((string) $picture, ENT_QUOTES, 'UTF-8') . '" alt="Spring sale"') !== false, $html],
            'the button to the shop' => [strpos($html, 'href="' . htmlspecialchars($home . '?a=1&b=2', ENT_QUOTES, 'UTF-8') . '"') !== false, $html],
            'no variable and no script in what is drawn' => [strpos($html, '{') === false && stripos($html, '<script') === false && stripos($html, '<b>') === false, $html],
            'the text version' => [($vars['{content_txt}'] ?? '') === "[Spring sale] https://elsewhere.example/sale?a=1&b=2\n\nHello Ann & color\n\nDear Ann & color bLee/b,\nour \"sale\" starts.\n\nSee you soon.\n\nSee & buy: " . $home . "?a=1&b=2\n\n----------\n\nAnd more\n\nOur partner: https://elsewhere.example/", $vars['{content_txt}'] ?? null],
            'the address to unsubscribe' => [strpos((string) ($vars['{unsubscribe_txt}'] ?? ''), 'unsubscribe') !== false && ($vars['{unsubscribe_html}'] ?? '') === Tools::safeOutput((string) ($vars['{unsubscribe_txt}'] ?? '')), $vars['{unsubscribe_html}'] ?? null],
            'the address of the shop' => [($vars['{address_html}'] ?? null) === Tools::safeOutput((string) ($vars['{address_txt}'] ?? '')) && strpos((string) ($vars['{address_txt}'] ?? ''), "\n") === false, $vars['{address_txt}'] ?? null],
        ];
        foreach ($checks as $what => [$held, $got]) {
            if (!$held) {
                $mismatch[] = $what . ': ' . Tools::substr((string) json_encode($got), 0, 400);
            }
        }
        // Drawn again as the other side of the shop would: the escaping
        // must not depend on which side sends.
        $smarty = Context::getContext()->smarty;
        $side = $smarty->escape_html;
        $smarty->escape_html = !$side;
        $other = SomcpMailing::templateVars([['type' => 'heading', 'text' => 'Hello {firstname}'], ['type' => 'text', 'text' => 'A & B']], $reader, $wordShop, $wordLang);
        $smarty->escape_html = $side;
        if (strpos($other['{content_html}'], '>Hello Ann &amp; color</div>') === false || strpos($other['{content_html}'], '>A &amp; B</p>') === false) {
            $mismatch[] = 'drawn from the other side of the shop: ' . json_encode($other['{content_html}']);
        }

        // The eight files: what must be there, and no variable nobody fills.
        $core = ['{shop_logo}', '{shop_name}', '{shop_url}', '{color}'];
        foreach (['en', 'fr', 'es', 'de'] as $iso) {
            foreach (['html', 'txt'] as $kind) {
                $file = _PS_MODULE_DIR_ . 'somcp/mails/' . $iso . '/' . SomcpMailing::TEMPLATE . '.' . $kind;
                $body = is_file($file) ? (string) file_get_contents($file) : '';
                preg_match_all('/\{[a-z_]+\}/', $body, $found);
                $unfilled = array_values(array_diff(array_unique($found[0]), $core, array_keys($other)));
                $missing = array_values(array_filter(['{unsubscribe_' . $kind . '}', '{content_' . $kind . '}', '{address_' . $kind . '}'], static function (string $variable) use ($body): bool {
                    return strpos($body, $variable) === false;
                }));
                $crossed = preg_match('/\{[a-z_]+_' . ($kind === 'html' ? 'txt' : 'html') . '\}/', $body) === 1;
                if ($body === '' || $unfilled !== [] || $missing !== [] || $crossed || stripos($body, '<script') !== false || stripos($body, 'googleapis') !== false) {
                    $mismatch[] = 'mails/' . $iso . '/' . SomcpMailing::TEMPLATE . '.' . $kind . ': unfilled ' . json_encode($unfilled) . ', missing ' . json_encode($missing) . ($crossed ? ', a variable of the other file' : '');
                }
            }
        }

        // The themes as Design > Email Theme lists them, handed to the hook:
        // PrestaShop's two, one that has no layout of its own, and a name
        // that is no folder name.
        $themeClass = 'PrestaShop\\PrestaShop\\Core\\MailTemplate\\Theme';
        $themes = [];
        foreach (['modern', 'classic', 'somcp-no-such-theme', '../classic'] as $name) {
            $themes[$name] = new $themeClass($name);
        }
        $module = Module::getInstanceByName('somcp');
        $module->hookActionListMailThemes(['mailThemes' => $themes]);
        foreach (['modern' => 'modern', 'classic' => 'classic', 'somcp-no-such-theme' => null, '../classic' => null] as $name => $kind) {
            $added = $themes[$name]->getLayouts()->getLayout(SomcpMailing::TEMPLATE, 'somcp');
            if ($kind === null) {
                if ($added !== null) {
                    $mismatch[] = 'the theme ' . $name . ' gets the layout';
                }
                continue;
            }
            $variables = ['locale' => 'fr-FR'];
            $params = ['mailLayout' => $added, 'mailLayoutVariables' => &$variables];
            $module->hookActionBuildMailLayoutVariables($params);
            unset($params);
            $file = $added === null ? '' : str_replace('@Modules/', _PS_MODULE_DIR_, (string) $added->getHtmlPath());
            $text = $added === null ? '' : str_replace('@Modules/', _PS_MODULE_DIR_, (string) $added->getTxtPath());
            if ($added === null || strpos((string) $added->getHtmlPath(), '@Modules/somcp/mails/layouts/' . $kind . '/') !== 0 || !is_file($file) || !is_file($text)
                || ($variables['somcp_parent'] ?? '') !== '@MailThemes/' . $name . '/components/layout.html.twig'
                || strpos((string) ($variables['somcp_reason'] ?? ''), '{shop_name}') === false || ($variables['somcp_unsubscribe'] ?? '') === '') {
                $mismatch[] = 'the theme ' . $name . ': layout ' . json_encode($added === null ? null : $added->getHtmlPath()) . ', variables ' . json_encode($variables);
            } elseif (strpos((string) file_get_contents($file), '{% extends somcp_parent %}') === false || stripos((string) file_get_contents($file), 'googleapis') !== false) {
                $mismatch[] = 'the layout of ' . $name . ' does not extend the layout of its theme, or loads a font from another site';
            }
        }
        // Any other layout being generated is left as it is.
        $layoutClass = 'PrestaShop\\PrestaShop\\Core\\MailTemplate\\Layout\\Layout';
        $variables = ['locale' => 'fr-FR'];
        $params = ['mailLayout' => new $layoutClass('account', '', ''), 'mailLayoutVariables' => &$variables];
        $module->hookActionBuildMailLayoutVariables($params);
        unset($params);
        if ($variables !== ['locale' => 'fr-FR']) {
            $mismatch[] = 'the layout of another e-mail gets ' . json_encode($variables);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpMailing (the words and the layout of a marketing e-mail): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpMailing (the words and the layout of a marketing e-mail)');
    }
}

// A marketing e-mail sent (#694). No message leaves a test: the runner keeps
// Never send emails, which the tool refuses, and SomcpMailing::send() is
// driven with a callable in place of Mail::send() - one that hands the
// message over as PrestaShop does when it is about to leave, one that says
// yes without it (a module stopped it), one that says no (the server refused).
// The tool is then called where it answers without sending: a preview, who
// does not get the message, the cap of the hour, another language.
$sendMarketing = $registry->get('somcp_send_marketing_email');
if ($sendMarketing !== null && class_exists('SomcpMailing')) {
    $mismatch = [];
    $db = Db::getInstance();
    $sendShop = (int) $context->shop->id;
    $sendContext = [
        'id_shop' => $sendShop,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $sendMarketing->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $sendCall = static function (array $arguments) use ($sendMarketing, $sendContext, &$calls): array {
        ++$calls;
        $result = SomcpToolRegistry::run($sendMarketing, $arguments, $sendContext);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '');
        }
        $data = json_decode($text, true);

        return [!empty($result['isError']), is_array($data) ? $data : [], $text];
    };
    $sendLanguages = SomcpTool::activeLanguages($sendShop);
    $sendLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $sendShop);
    $sendIso = (string) ($sendLanguages[$sendLang] ?? 'en');
    $capRows = $db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'' . pSQL(SomcpMailing::HOURLY_CAP) . '\'') ?: [];
    $sendCustomer = new Customer();
    $sendCustomer->firstname = 'Camille';
    $sendCustomer->lastname = 'Test';
    $sendCustomer->email = 'somcp-marketing@example.com';
    $sendCustomer->passwd = Tools::hash(Tools::passwdGen(16));
    $sendCustomer->newsletter = true;
    $sendCustomer->id_lang = $sendLang;
    $sendCustomer->add();
    $idSent = (int) $sendCustomer->id;
    $logBefore = (int) $db->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'somcp_log`');
    $statusOf = static function (string $key) use ($db, $idSent): string {
        return (string) $db->getValue('SELECT `status` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_customer` = ' . $idSent . ' AND `event_key` = \'' . pSQL($key) . '\'');
    };
    $rowsOfSent = static function () use ($db, $idSent): int {
        return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE `id_customer` = ' . $idSent);
    };
    try {
        $content = [['type' => 'heading', 'text' => 'Hello {firstname}'], ['type' => 'text', 'text' => 'Our sale starts.']];
        $messageClass = class_exists('Swift_Message') ? 'Swift_Message' : 'Symfony\\Component\\Mime\\Email';
        $given = [];
        // As Mail::send() when the message is about to leave.
        $leaves = static function (int $idLang, string $subject, array $vars, string $to, string $name) use ($messageClass, &$given) {
            $given = [$idLang, $subject, $vars, $to, $name];
            $message = new $messageClass();
            SomcpMailing::alterMessage($message);
            $given[] = $message->getHeaders()->get('List-Unsubscribe') !== null;

            return true;
        };
        ++$calls;
        $outcome = SomcpMailing::send($sendCustomer, $sendShop, $sendLang, 'campaign:shop-test-stopped', 'Sale', $content, static function (): bool {
            return true;
        });
        if ($outcome !== 'stopped' || $statusOf('campaign:shop-test-stopped') !== 'failed') {
            $mismatch[] = 'a message a module stopped is ' . $outcome . ', its row ' . $statusOf('campaign:shop-test-stopped');
        }
        $outcome = SomcpMailing::send($sendCustomer, $sendShop, $sendLang, 'campaign:shop-test', 'Sale', $content, static function (): bool {
            return false;
        });
        if ($outcome !== 'failed' || $statusOf('campaign:shop-test') !== 'failed' || SomcpMailing::alreadySent($idSent, $sendShop, 'campaign:shop-test')) {
            $mismatch[] = 'a message the server refused is ' . $outcome . ', its row ' . $statusOf('campaign:shop-test');
        }
        $outcome = SomcpMailing::send($sendCustomer, $sendShop, $sendLang, 'campaign:shop-test', 'Sale', $content, static function (): bool {
            throw new RuntimeException('the server is away');
        });
        if ($outcome !== 'failed') {
            $mismatch[] = 'a mail server that throws is ' . $outcome;
        }
        // Tried again, it leaves: the same row, now sent.
        $outcome = SomcpMailing::send($sendCustomer, $sendShop, $sendLang, 'campaign:shop-test', 'Sale', $content, $leaves);
        if ($outcome !== 'sent' || $statusOf('campaign:shop-test') !== 'sent' || $rowsOfSent() !== 2
            || ($given[3] ?? '') !== 'somcp-marketing@example.com' || ($given[4] ?? '') !== 'Camille Test' || ($given[5] ?? false) !== true
            || ($given[2]['{content_txt}'] ?? '') !== "Hello Camille\n\nOur sale starts." || strpos((string) ($given[2]['{unsubscribe_txt}'] ?? ''), 'unsubscribe') === false) {
            $mismatch[] = 'the message tried again is ' . $outcome . ', row ' . $statusOf('campaign:shop-test') . ', ' . $rowsOfSent() . ' rows, handed ' . json_encode([$given[3] ?? null, $given[4] ?? null, $given[5] ?? null, $given[2]['{content_txt}'] ?? null]);
        }
        $given = [];
        $outcome = SomcpMailing::send($sendCustomer, $sendShop, $sendLang, 'campaign:shop-test', 'Sale', $content, $leaves);
        if ($outcome !== 'already_sent' || $given !== []) {
            $mismatch[] = 'a message already sent is ' . $outcome . ($given !== [] ? ', and was handed to the mail again' : '');
        }
        $logged = array_column($db->executeS('SELECT `event`, `message` FROM `' . _DB_PREFIX_ . 'somcp_log` WHERE `event` IN (\'mailing_sent\', \'mailing_failed\') AND `id_log` > ' . $logBefore) ?: [], 'message', 'event');
        if (($logged['mailing_sent'] ?? '') !== 'customer ' . $idSent . ', campaign:shop-test' || strpos(json_encode($logged), 'example.com') !== false || strpos(json_encode($logged), 'Camille') !== false) {
            $mismatch[] = 'the log keeps ' . json_encode($logged);
        }

        $arguments = ['id_customer' => $idSent, 'event_key' => 'campaign:shop-test', 'language' => $sendIso, 'subject' => 'Our sale', 'blocks' => [
            ['type' => 'heading', 'text' => 'Hello {firstname}'],
            ['type' => 'text', 'text' => "Dear {firstname},\nour sale starts."],
            ['type' => 'button', 'label' => 'Our partner', 'url' => 'https://elsewhere.example/'],
        ]];
        // The runner's Never send emails: nothing is tried.
        [$isError, , $text] = $sendCall(['event_key' => 'campaign:shop-test-new'] + $arguments);
        if (!$isError || strpos($text, 'The shop sends no e-mail: Advanced Parameters > E-mail is on Never send emails. Nothing was sent.') === false || $rowsOfSent() !== 2) {
            $mismatch[] = 'with Never send emails: ' . Tools::substr($text, 0, 160);
        }

        Configuration::updateValue('PS_MAIL_METHOD', 1);
        [$isError, $data, $text] = $sendCall(['preview' => true, 'event_key' => 'campaign:shop-test-new'] + $arguments);
        if ($isError || ($data['sent'] ?? null) !== false || ($data['preview'] ?? null) !== true || ($data['would_send'] ?? null) !== true
            || ($data['text'] ?? '') !== "Hello Camille\n\nDear Camille,\nour sale starts.\n\nOur partner: https://elsewhere.example/" || strpos((string) ($data['subject'] ?? ''), 'Our sale') === false
            || ($data['links'] ?? null) !== [['block' => 2, 'url' => 'https://elsewhere.example/', 'external' => true]]
            || strpos($text, 'example.com') !== false || $rowsOfSent() !== 2) {
            $mismatch[] = 'a preview: ' . Tools::substr($text, 0, 300) . ', rows ' . $rowsOfSent();
        }
        [$isError, $data, $text] = $sendCall($arguments);
        if ($isError || ($data['sent'] ?? null) !== false || ($data['reason'] ?? '') !== 'already_sent' || ($data['id_customer'] ?? 0) !== $idSent) {
            $mismatch[] = 'the same event again: ' . Tools::substr($text, 0, 200);
        }
        [$isError, $data, $text] = $sendCall(['preview' => true] + $arguments);
        if ($isError || ($data['would_send'] ?? null) !== false || ($data['reason'] ?? '') !== 'already_sent') {
            $mismatch[] = 'the preview of an event already sent: ' . Tools::substr($text, 0, 200);
        }

        // The cap of the hour, reached by the rows above.
        $db->delete('configuration', '`name` = \'' . pSQL(SomcpMailing::HOURLY_CAP) . '\'');
        Configuration::updateValue(SomcpMailing::HOURLY_CAP, '1', false, (int) Shop::getGroupFromShop($sendShop), $sendShop);
        [$isError, $data, $text] = $sendCall(['event_key' => 'campaign:shop-test-new'] + $arguments);
        if ($isError || ($data['reason'] ?? '') !== 'hourly_cap' || ($data['cap'] ?? 0) !== 1 || ($data['retry_after'] ?? 0) < 1 || ($data['retry_after'] ?? 0) > 60 || $rowsOfSent() !== 2) {
            $mismatch[] = 'a cap of 1: ' . Tools::substr($text, 0, 200);
        }
        $db->delete('configuration', '`name` = \'' . pSQL(SomcpMailing::HOURLY_CAP) . '\'');
        Configuration::loadConfiguration();

        $db->update('customer', ['newsletter' => 0], '`id_customer` = ' . $idSent);
        [$isError, $data, $text] = $sendCall(['event_key' => 'campaign:shop-test-new'] + $arguments);
        if ($isError || ($data['reason'] ?? '') !== 'not_allowed' || ($data['detail'] ?? '') !== 'Newsletter is not ticked on this account' || $rowsOfSent() !== 2) {
            $mismatch[] = 'Newsletter off: ' . Tools::substr($text, 0, 200);
        }
        $db->update('customer', ['newsletter' => 1], '`id_customer` = ' . $idSent);

        // Written in another language than the customer's: refused, his named.
        $otherIso = $sendIso === 'en' ? 'fr' : 'en';
        [$isError, , $text] = $sendCall(['language' => $otherIso, 'event_key' => 'campaign:shop-test-new'] + $arguments);
        if (!$isError || strpos($text, '- language: this customer reads ' . $sendIso . ' - write the message in that language') === false) {
            $mismatch[] = 'written in ' . $otherIso . ': ' . Tools::substr($text, 0, 200);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        // Never send emails again, whatever happened above.
        Configuration::updateValue('PS_MAIL_METHOD', 3);
        $db->delete('configuration', '`name` = \'' . pSQL(SomcpMailing::HOURLY_CAP) . '\'');
        foreach ($capRows as $capRow) {
            $db->insert('configuration', array_map(static function ($value) {
                return $value === null ? null : pSQL((string) $value);
            }, $capRow), true);
        }
        Configuration::loadConfiguration();
        $db->delete('somcp_mailing_send', '`id_customer` = ' . $idSent);
        $db->delete('somcp_log', '`event` IN (\'mailing_sent\', \'mailing_failed\') AND `id_log` > ' . $logBefore);
        $left = new Customer($idSent);
        if (Validate::isLoadedObject($left)) {
            $left->delete();
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'somcp_send_marketing_email (one message to one customer, once): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_send_marketing_email (one message to one customer, once)');
    }
}

// A demo row written again with some columns changed, and its new identifier:
// how the two tests below give an order to a customer of theirs.
$copyRow = static function (string $table, array $row, string $key, array $changes): int {
    unset($row[$key]);
    // Null columns left out: written as null, an empty text would be too.
    Db::getInstance()->insert($table, array_map(static function ($value): string {
        return pSQL((string) $value, true);
    }, array_filter($changes + $row, static function ($value): bool {
        return $value !== null;
    })));

    return (int) Db::getInstance()->Insert_ID();
};

// Who a marketing e-mail can go to (#702), on customers of the test: the list
// and the rule of the send agree on each, the message already sent leaves a
// customer out and the refused one does not, and the filters on the orders
// follow a valid order copied from a demo one. All removed after.
$listRecipients = $registry->get('somcp_list_marketing_recipients');
if ($listRecipients !== null && class_exists('SomcpMailing')) {
    $mismatch = [];
    $db = Db::getInstance();
    $listShop = (int) $context->shop->id;
    $listContext = [
        'id_shop' => $listShop,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $listRecipients->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    // Every page, so a shop with more customers than one page is read whole.
    $listed = static function (array $arguments) use ($listRecipients, $listContext, &$calls, &$mismatch): array {
        $found = [];
        do {
            ++$calls;
            $result = SomcpToolRegistry::run($listRecipients, $arguments + ['limit' => 100, 'offset' => count($found)], $listContext);
            $data = json_decode((string) ($result['content'][0]['text'] ?? ''), true);
            if (!empty($result['isError']) || !is_array($data)) {
                $mismatch[] = json_encode($arguments) . ' answers ' . excerpt($result);

                return [];
            }
            foreach ($data['recipients'] as $recipient) {
                $found[(int) $recipient['id_customer']] = $recipient;
            }
            if (array_sum($data['by_language']) !== $data['total_count']) {
                $mismatch[] = json_encode($arguments) . ': by_language ' . json_encode($data['by_language']) . ' for ' . $data['total_count'];
            }
        } while ($data['returned'] > 0 && count($found) < $data['total_count']);

        return $found;
    };
    $made = [];
    $idCopied = 0;
    try {
        foreach (['ticked' => [], 'unticked' => ['newsletter' => 0], 'disabled' => ['active' => 0], 'deleted' => ['deleted' => 1]] as $which => $state) {
            $customer = new Customer();
            $customer->firstname = 'Camille';
            $customer->lastname = 'Test';
            $customer->email = 'somcp-recipient-' . $which . '@example.com';
            $customer->passwd = Tools::hash(Tools::passwdGen(16));
            $customer->newsletter = true;
            $customer->id_lang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $listShop);
            $customer->add();
            $made[$which] = (int) $customer->id;
            if ($state !== []) {
                $db->update('customer', $state, '`id_customer` = ' . (int) $customer->id);
            }
        }
        $reader = $made['ticked'];
        $all = $listed([]);
        foreach ($made as $which => $id) {
            if (isset($all[$id]) !== (SomcpMailing::mayReceive($id, $listShop) === null) || isset($all[$id]) !== ($which === 'ticked')) {
                $mismatch[] = 'the customer ' . $which . ' is ' . (isset($all[$id]) ? 'listed' : 'left out') . ', the send says ' . json_encode(SomcpMailing::mayReceive($id, $listShop));
            }
        }
        foreach (array_keys($all) as $id) {
            if (SomcpMailing::mayReceive($id, $listShop) !== null) {
                $mismatch[] = 'customer ' . $id . ' is listed and may not receive';
            }
        }
        $iso = (string) ($all[$reader]['language'] ?? '');
        if (($all[$reader] ?? null) !== ['id_customer' => $reader, 'customer_name' => 'Camille Test', 'language' => $iso, 'orders_count' => 0, 'sales_tax_incl' => 0, 'last_order' => null]
            || $iso !== (SomcpTool::activeLanguages($listShop)[SomcpMailing::languageOf((int) Configuration::get('PS_LANG_DEFAULT', null, null, $listShop), $listShop)] ?? '')) {
            $mismatch[] = 'the customer without an order reads ' . json_encode($all[$reader] ?? null);
        }
        // A language the shop does not serve: written to in its default.
        $db->update('customer', ['id_lang' => 999], '`id_customer` = ' . $reader);
        if (!isset($listed(['language' => $iso])[$reader])) {
            $mismatch[] = 'a customer whose language is gone is not listed in the default one';
        }
        if (!isset($listed(['orders_max' => 0])[$reader]) || isset($listed(['orders_min' => 1])[$reader])) {
            $mismatch[] = 'orders_max 0 and orders_min 1 on a customer without an order';
        }

        SomcpMailing::record($reader, $listShop, 'campaign:shop-test-list', 'Sale', 1, false);
        if (!isset($listed(['event_key' => 'campaign:shop-test-list'])[$reader])) {
            $mismatch[] = 'a message the server refused leaves the customer out';
        }
        SomcpMailing::record($reader, $listShop, 'campaign:shop-test-list', 'Sale', 1, true);
        if (isset($listed(['event_key' => 'campaign:shop-test-list'])[$reader]) || !isset($listed(['event_key' => 'campaign:shop-test-other'])[$reader])) {
            $mismatch[] = 'a message sent: the customer is still listed for it, or no more for another';
        }

        // A demo order given to the customer, valid, paid 60 on a day of its own.
        $line = $db->getRow('SELECT od.* FROM `' . _DB_PREFIX_ . 'order_detail` od INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = od.`product_id` AND ps.`id_shop` = ' . $listShop . ' ORDER BY od.`id_order_detail` ASC');
        $order = is_array($line) ? $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int) $line['id_order']) : false;
        if (!is_array($line) || !is_array($order)) {
            $mismatch[] = 'no demo order to copy';
        } else {
            $idCopied = $copyRow('orders', $order, 'id_order', [
                'id_customer' => $reader, 'id_shop' => $listShop, 'valid' => 1, 'total_paid_tax_incl' => 60, 'conversion_rate' => 1, 'date_add' => '2026-03-10 12:00:00',
            ]);
            $copyRow('order_detail', $line, 'id_order_detail', ['id_order' => $idCopied]);
            $idBought = (int) $line['product_id'];
            $idCategory = (int) $db->getValue('SELECT cp.`id_category` FROM `' . _DB_PREFIX_ . 'category_product` cp INNER JOIN `' . _DB_PREFIX_ . 'category_shop` cs ON cs.`id_category` = cp.`id_category` AND cs.`id_shop` = ' . $listShop . ' WHERE cp.`id_product` = ' . $idBought);
            $idOther = (int) $db->getValue('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_shop` = ' . $listShop . ' AND `id_product` <> ' . $idBought);
            foreach ([
                [['id_product' => $idBought], true], [['id_product' => $idOther], false], [['id_category' => $idCategory], true],
                [['orders_min' => 1, 'orders_max' => 1], true], [['orders_max' => 0], false],
                [['sales_min' => 60, 'sales_max' => 60], true], [['sales_min' => 60.01], false],
                [['last_order_from' => '2026-03-10'], true], [['last_order_to' => '2026-03-10'], true],
                [['last_order_to' => '2026-03-09'], false], [['last_order_from' => '2026-03-11'], false],
                [['id_product' => $idBought, 'sales_min' => 1, 'last_order_from' => '2026-03-01', 'orders_max' => 1], true],
            ] as [$filters, $expected]) {
                if (isset($listed($filters)[$reader]) !== $expected) {
                    $mismatch[] = json_encode($filters) . ($expected ? ' misses' : ' lists') . ' the customer of the order';
                }
            }
            $bought = $listed(['id_product' => $idBought])[$reader] ?? [];
            if (($bought['orders_count'] ?? null) !== 1 || (float) ($bought['sales_tax_incl'] ?? 0) !== 60.0 || strpos((string) ($bought['last_order'] ?? ''), '2026-03-10T12:00:00') !== 0) {
                $mismatch[] = 'the customer of the order reads ' . json_encode($bought);
            }
            // An order that is not valid counts for nothing.
            $db->update('orders', ['valid' => 0], '`id_order` = ' . $idCopied);
            if (isset($listed(['id_product' => $idBought])[$reader]) || !isset($listed(['orders_max' => 0])[$reader])) {
                $mismatch[] = 'an order that is not valid counts';
            }
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        if ($idCopied > 0) {
            $db->delete('order_detail', '`id_order` = ' . $idCopied);
            $db->delete('orders', '`id_order` = ' . $idCopied);
        }
        foreach ($made as $id) {
            $db->delete('somcp_mailing_send', '`id_customer` = ' . $id);
            $left = new Customer($id);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'somcp_list_marketing_recipients (who a marketing e-mail can go to): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_list_marketing_recipients (who a marketing e-mail can go to)');
    }
}

// What became of the marketing e-mails (#703), on two customers, messages and
// orders of the test, dated in 2020 so nothing of the shop is among them: an
// order counts once, for the last message before it and for 7 days, and the
// figures are the same by event, by kind, by customer and in the totals. All
// removed after.
$listSends = $registry->get('somcp_list_marketing_sends');
if ($listSends !== null && class_exists('SomcpMailing')) {
    $mismatch = [];
    $db = Db::getInstance();
    $sendsShop = (int) $context->shop->id;
    $sendsContext = [
        'id_shop' => $sendsShop,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $listSends->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $period = ['date_from' => '2020-03-01', 'date_to' => '2020-03-31'];
    $sends = static function (array $arguments) use ($listSends, $sendsContext, $period, &$calls, &$mismatch): array {
        ++$calls;
        $result = SomcpToolRegistry::run($listSends, $arguments + $period, $sendsContext);
        $data = json_decode((string) ($result['content'][0]['text'] ?? ''), true);
        if (!empty($result['isError']) || !is_array($data)) {
            $mismatch[] = json_encode($arguments) . ' answers ' . excerpt($result);

            return ['messages' => [], 'totals' => [], 'total_count' => -1];
        }

        return $data;
    };
    // A line without what is not a figure, 60 and 60.0 being the same amount.
    $figuresOf = static function (array $line): array {
        return array_map('floatval', array_intersect_key($line, array_flip(['sent', 'failed', 'unsubscribed', 'orders', 'sales_tax_incl'])));
    };
    $expect = static function (string $what, array $line, array $figures) use ($figuresOf, &$mismatch): void {
        $wanted = array_map('floatval', array_combine(['sent', 'failed', 'unsubscribed', 'orders', 'sales_tax_incl'], $figures));
        if ($figuresOf($line) !== $wanted) {
            $mismatch[] = $what . ' reads ' . json_encode($line) . ' for ' . json_encode($wanted);
        }
    };
    $made = [];
    $copied = [];
    try {
        foreach (['first', 'second'] as $which) {
            $customer = new Customer();
            $customer->firstname = 'Camille';
            $customer->lastname = 'Test';
            $customer->email = 'somcp-sends-' . $which . '@example.com';
            $customer->passwd = Tools::hash(Tools::passwdGen(16));
            $customer->newsletter = true;
            $customer->id_lang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $sendsShop);
            $customer->add();
            $made[$which] = (int) $customer->id;
        }
        $sendAt = static function (int $idCustomer, int $idShop, string $key, string $date, bool $sent) use ($db): void {
            $idSend = SomcpMailing::record($idCustomer, $idShop, $key, 'About ' . $key, (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop), $sent);
            $db->update('somcp_mailing_send', ['date_add' => pSQL($date)], '`id_send` = ' . $idSend);
        };
        $sendAt($made['first'], $sendsShop, 'shop_test:1', '2020-03-10 10:00:00', true);
        $sendAt($made['first'], $sendsShop, 'shop_test:2', '2020-03-12 10:00:00', true);
        $sendAt($made['second'], $sendsShop, 'shop_test:2', '2020-03-12 11:00:00', false);
        // Another shop's message, later than both: never read, and no order is its own.
        $sendAt($made['first'], $sendsShop + 1000, 'shop_test:3', '2020-03-12 20:00:00', true);
        // The last message before he left is the second one.
        SomcpMailing::unsubscribe($made['first'], $sendsShop);

        $order = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'orders` ORDER BY `id_order` ASC');
        if (!is_array($order)) {
            $mismatch[] = 'no demo order to copy';
        } else {
            foreach ([
                // The day after the second message: that one's, not the first's too.
                [$made['first'], $sendsShop, '2020-03-13 10:00:00', 1, 120],
                // Between the two: the first one's.
                [$made['first'], $sendsShop, '2020-03-11 10:00:00', 1, 30],
                // Before any message, 8 days after the last, not valid, another shop's.
                [$made['first'], $sendsShop, '2020-03-10 09:59:59', 1, 1000],
                [$made['first'], $sendsShop, '2020-03-20 10:00:00', 1, 1000],
                [$made['first'], $sendsShop, '2020-03-13 11:00:00', 0, 1000],
                [$made['first'], $sendsShop + 1000, '2020-03-13 12:00:00', 1, 1000],
                // After a message the mail server refused: nothing to follow.
                [$made['second'], $sendsShop, '2020-03-13 10:00:00', 1, 1000],
            ] as [$idCustomer, $idOrderShop, $date, $valid, $paid]) {
                $copied[] = $copyRow('orders', $order, 'id_order', [
                    'id_customer' => $idCustomer, 'id_shop' => $idOrderShop, 'valid' => $valid, 'total_paid_tax_incl' => $paid, 'conversion_rate' => 2, 'date_add' => $date,
                ]);
            }
            $totals = [2, 1, 1, 2, 75];
            $byEvent = $sends([]);
            if (array_column($byEvent['messages'], 'event_key') !== ['shop_test:2', 'shop_test:1'] || $byEvent['total_count'] !== 2) {
                $mismatch[] = 'by event: ' . json_encode($byEvent);
            } else {
                $expect('the second message', $byEvent['messages'][0], [1, 1, 1, 1, 60]);
                $expect('the first message', $byEvent['messages'][1], [1, 0, 0, 1, 15]);
                if ($byEvent['messages'][0]['subject'] !== 'About shop_test:2' || strpos((string) $byEvent['messages'][0]['last_sent'], '2020-03-12T10:00:00') !== 0) {
                    $mismatch[] = 'the second message reads ' . json_encode($byEvent['messages'][0]);
                }
            }
            $expect('the totals by event', $byEvent['totals'], $totals);
            $onePage = $sends(['limit' => 1, 'offset' => 1]);
            if (array_column($onePage['messages'], 'event_key') !== ['shop_test:1'] || $onePage['total_count'] !== 2) {
                $mismatch[] = 'the second page: ' . json_encode($onePage);
            }
            $expect('the totals of a page', $onePage['totals'], $totals);
            $byKind = $sends(['group_by' => 'kind']);
            if (count($byKind['messages']) !== 1 || $byKind['messages'][0]['kind'] !== 'shop_test' || $byKind['messages'][0]['events'] !== 2) {
                $mismatch[] = 'by kind: ' . json_encode($byKind);
            } else {
                $expect('the kind', $byKind['messages'][0], $totals);
            }
            $expect('the totals by kind', $byKind['totals'], $totals);
            $byCustomer = $sends(['group_by' => 'customer']);
            $read = array_map(static function (array $line) use ($made): array {
                return [$line['id_customer'] === $made['first'] ? 'first' : 'second', $line['customer_name'], $line['event_key'], $line['status'], $line['unsubscribed'] !== null, $line['orders'], (float) $line['sales_tax_incl']];
            }, $byCustomer['messages']);
            if ($read !== [
                ['second', 'Camille Test', 'shop_test:2', 'failed', false, 0, 0.0],
                ['first', 'Camille Test', 'shop_test:2', 'sent', true, 1, 60.0],
                ['first', 'Camille Test', 'shop_test:1', 'sent', false, 1, 15.0],
            ]) {
                $mismatch[] = 'by customer: ' . json_encode($byCustomer);
            }
            $expect('the totals by customer', $byCustomer['totals'], $totals);
            // A filter chooses messages: the order stays with the one it follows.
            $expect('the first message alone', $sends(['event_key' => 'shop_test:1'])['totals'], [1, 0, 0, 1, 15]);
            $expect('the refused ones', $sends(['status' => 'failed'])['totals'], [0, 1, 0, 0, 0]);
            $expect('the second customer', $sends(['id_customer' => $made['second']])['totals'], [0, 1, 0, 0, 0]);
            // The _ of a kind is itself, never any letter.
            $expect('another kind', $sends(['kind' => 'shop-test'])['totals'], [0, 0, 0, 0, 0]);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        foreach ($copied as $id) {
            $db->delete('orders', '`id_order` = ' . $id);
        }
        foreach ($made as $id) {
            $db->delete('somcp_mailing_send', '`id_customer` = ' . $id);
            $left = new Customer($id);
            if (Validate::isLoadedObject($left)) {
                $left->delete();
            }
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'somcp_list_marketing_sends (what became of the marketing e-mails): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_list_marketing_sends (what became of the marketing e-mails)');
    }
}

// A picture put on the shop for the marketing e-mails (#694): deposited as an
// assistant deposits it, kept under img/cms under a name of the module's own
// making, the same file for the same picture, and taken by an image block.
$uploadMarketing = $registry->get('somcp_upload_marketing_image');
if ($uploadMarketing !== null && class_exists('SomcpMailing')) {
    $mismatch = [];
    $pictureShop = (int) $context->shop->id;
    $pictureContext = [
        'id_shop' => $pictureShop,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $uploadMarketing->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    $pictureCall = static function (array $arguments) use ($uploadMarketing, $pictureContext, &$calls): array {
        ++$calls;
        $result = SomcpToolRegistry::run($uploadMarketing, $arguments, $pictureContext + ['arguments' => $arguments]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '');
        }
        $data = json_decode($text, true);

        return [!empty($result['isError']), is_array($data) ? $data : [], $text];
    };
    $pictureDeposit = static function (string $bytes, string $mime, string $name) use ($uploadMarketing, $employee): array {
        $reference = SomcpUpload::inviteFor((int) $employee->id, $uploadMarketing, 'image');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter($invitation, 'data', 'data:' . $mime . ';base64,' . base64_encode($bytes), $name);

        return $entered === '' ? [SomcpUpload::ARG_REF => $reference] : ['url' => 'deposit refused: ' . $entered];
    };
    $made = [];
    try {
        // A banner of its own colour, so no file of an earlier run is found.
        $canvas = imagecreatetruecolor(600, 200);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        ob_start();
        imagepng($canvas);
        $banner = (string) ob_get_clean();

        [$isError, $data, $text] = $pictureCall(['image' => $pictureDeposit($banner, 'image/png', '../../banner <script>.png')]);
        $url = (string) ($data['url'] ?? '');
        $name = basename((string) parse_url($url, PHP_URL_PATH));
        $made[] = $name;
        if ($isError || ($data['created'] ?? null) !== true || ($data['width'] ?? 0) !== 600 || ($data['height'] ?? 0) !== 200
            || preg_match('#/img/cms/somcp-mail-[a-f0-9]{32}\.png$#D', $url) !== 1 || !is_file(_PS_IMG_DIR_ . 'cms/' . $name)
            || (string) file_get_contents(_PS_IMG_DIR_ . 'cms/' . $name) !== $banner) {
            $mismatch[] = 'a banner deposited: ' . Tools::substr($text, 0, 300);
        }
        // The same picture again is the same file, at the same address.
        [$isError, $data] = $pictureCall(['image' => $pictureDeposit($banner, 'image/png', 'again.png')]);
        if ($isError || ($data['created'] ?? null) !== false || ($data['url'] ?? '') !== $url || count(glob(_PS_IMG_DIR_ . 'cms/somcp-mail-' . substr($name, 11, 32) . '*') ?: []) !== 1) {
            $mismatch[] = 'the same banner again: ' . json_encode($data);
        }
        // What it answers is what an image block takes.
        $problems = [];
        $taken = SomcpMailing::content([['type' => 'image', 'url' => $url, 'alt' => 'Our banner']], $pictureShop, $problems);
        if ($taken === null || $problems !== []) {
            $mismatch[] = 'the address answered is refused by an image block: ' . json_encode($problems);
        }
        // A file that is no picture, whatever it is called.
        [$isError, , $text] = $pictureCall(['image' => $pictureDeposit('<?php echo 1;', 'image/png', 'banner.png')]);
        if (!$isError || strpos($text, 'Nothing was created.') === false || strpos($text, '- image: ') === false) {
            $mismatch[] = 'a script named as a picture: ' . Tools::substr($text, 0, 200);
        }
        if (glob(_PS_IMG_DIR_ . 'cms/*.php') !== [] && array_filter(glob(_PS_IMG_DIR_ . 'cms/*.php') ?: [], static function (string $file): bool {
            return basename($file) !== 'index.php';
        }) !== []) {
            $mismatch[] = 'a PHP file was written under img/cms';
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        foreach ($made as $name) {
            if (preg_match('/^somcp-mail-[a-f0-9]{32}\.(png|jpg|gif|webp)$/D', $name) === 1) {
                @unlink(_PS_IMG_DIR_ . 'cms/' . $name);
            }
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'somcp_upload_marketing_image (a picture put on the shop for the e-mails): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_upload_marketing_image (a picture put on the shop for the e-mails)');
    }
}

// The conversations of the chatbot in the GDPR module (#678): the hooks are
// called as psgdpr calls them, with the fields of a customer or an address
// alone, on conversations made here. The export gives the messages of that
// customer and nothing of another, the erase takes his and no other, and a
// customer deleted anywhere takes his own with him. The marketing e-mails sent
// to him (#700) follow his messages in the export, and only his.
if (class_exists('SomcpChatbot') && method_exists('SomcpChatbot', 'exportOf')) {
    ++$calls;
    $mismatch = [];
    $db = Db::getInstance();
    $madeGdpr = [];
    $gdprCustomer = null;
    $idSomcp = (int) Module::getModuleIdByName('somcp');
    $idLangGdpr = (int) Configuration::get('PS_LANG_DEFAULT');
    $gdprChat = static function (int $idCustomer, string $email, string $text) use ($db, $idLangGdpr, &$madeGdpr): int {
        $id = SomcpChatbot::startConversation(1, $idCustomer, $idCustomer > 0 ? '' : hash('sha256', $text), $idLangGdpr);
        $madeGdpr[] = $id;
        if ($email !== '') {
            $db->update('somcp_chatbot_conversation', ['email' => pSQL($email)], '`id_conversation` = ' . $id);
        }
        SomcpChatbot::addMessage($id, 'customer', $text);
        SomcpChatbot::addMessage($id, 'chatbot', 'Answer to ' . $text, 12);

        return $id;
    };
    $gdprLeft = static function () use ($db, &$madeGdpr): array {
        $rows = $db->executeS('SELECT `id_conversation` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` IN ('
            . implode(',', array_map('intval', $madeGdpr)) . ') ORDER BY `id_conversation`', true, false);

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_conversation'));
    };
    $gdprExport = static function (array $customer) use ($idSomcp) {
        return json_decode((string) Hook::exec('actionExportGDPRData', $customer, $idSomcp), true);
    };
    try {
        $gdprCustomer = new Customer();
        $gdprCustomer->firstname = 'Shop';
        $gdprCustomer->lastname = 'Test';
        $gdprCustomer->email = 'somcp-gdpr@example.com';
        $gdprCustomer->passwd = Tools::hash(Tools::passwdGen(16));
        $gdprCustomer->add();
        $idGdpr = (int) $gdprCustomer->id;
        $fields = (array) $gdprCustomer;

        $none = $gdprExport($fields);
        if (!is_string($none) || $none === '') {
            $mismatch[] = 'a customer without a conversation is exported as ' . json_encode($none);
        }

        // Two marketing e-mails of his, one refused by the mail server, and
        // one of another customer: his two alone, without a conversation.
        SomcpMailing::record($idGdpr, 1, 'campaign:somcp-gdpr-1', 'Spring sale', $idLangGdpr, true);
        SomcpMailing::record($idGdpr, 1, 'campaign:somcp-gdpr-2', 'Summer sale', $idLangGdpr, false);
        SomcpMailing::record($idGdpr + 1000, 1, 'campaign:somcp-gdpr-1', 'Not yours', $idLangGdpr, true);
        $mailed = static function ($exported): array {
            return array_map(static function ($row): array {
                return [array_keys($row), $row['marketing_email'] ?? null, $row['event'] ?? null, $row['status'] ?? null, $row['unsubscribed'] ?? null];
            }, is_array($exported) ? $exported : []);
        };
        $mailKeys = ['marketing_email', 'date', 'event', 'status', 'unsubscribed'];
        $wantedMails = [
            [$mailKeys, 'Spring sale', 'campaign:somcp-gdpr-1', 'sent', ''],
            [$mailKeys, 'Summer sale', 'campaign:somcp-gdpr-2', 'failed', ''],
        ];
        $mails = $gdprExport($fields);
        if ($mailed($mails) !== $wantedMails) {
            $mismatch[] = 'the marketing e-mails of a customer without a conversation are exported as ' . json_encode($mails);
        }

        $mine = $gdprChat($idGdpr, '', 'Where is my order?');
        $sameAddress = $gdprChat(0, 'somcp-gdpr@example.com', 'It is me, signed out.');
        $other = $gdprChat($idGdpr + 1000, '', 'Not yours.');
        $visitor = $gdprChat(0, 'somcp-visitor@example.com', 'Call me back.');
        $unknown = $gdprChat(0, '', 'Who am I?');

        $rows = $gdprExport($fields);
        // His messages first, then his e-mails.
        if (!is_array($rows) || $mailed(array_slice($rows, 4)) !== $wantedMails) {
            $mismatch[] = 'the marketing e-mails do not follow the messages: ' . json_encode($rows);
        }
        $rows = is_array($rows) ? array_slice($rows, 0, 4) : [];
        $seen = array_map(static function ($row): array {
            return [$row['conversation'] ?? null, $row['from'] ?? null, $row['message'] ?? null];
        }, $rows);
        $wanted = [
            [$mine, 'customer', 'Where is my order?'],
            [$mine, 'chatbot', 'Answer to Where is my order?'],
            [$sameAddress, 'customer', 'It is me, signed out.'],
            [$sameAddress, 'chatbot', 'Answer to It is me, signed out.'],
        ];
        if ($seen !== $wanted || array_keys($rows[0] ?? []) !== ['conversation', 'date', 'from', 'message']) {
            $mismatch[] = 'the export of a customer gives ' . json_encode($rows);
        }
        foreach ([['phone' => '0102030405'], ['id' => 0, 'email' => '']] as $nobody) {
            if (!is_string($gdprExport($nobody))) {
                $mismatch[] = 'an export naming nobody gives messages, asked with ' . json_encode($nobody);
            }
        }

        // Nobody named: nothing goes. Then a visitor by his address alone.
        Hook::exec('actionDeleteGDPRCustomer', ['phone' => '0102030405'], $idSomcp);
        Hook::exec('actionDeleteGDPRCustomer', ['id' => 0, 'email' => ''], $idSomcp);
        if ($gdprLeft() !== [$mine, $sameAddress, $other, $visitor, $unknown]) {
            $mismatch[] = 'an erase naming nobody left ' . json_encode($gdprLeft());
        }
        $answered = Hook::exec('actionDeleteGDPRCustomer', ['email' => 'somcp-visitor@example.com'], $idSomcp);
        if ($answered !== 'true' || $gdprLeft() !== [$mine, $sameAddress, $other, $unknown]) {
            $mismatch[] = 'erasing a visitor by his address answered ' . json_encode($answered) . ' and left ' . json_encode($gdprLeft());
        }
        Hook::exec('actionDeleteGDPRCustomer', $fields, $idSomcp);
        if ($gdprLeft() !== [$other, $unknown]) {
            $mismatch[] = 'erasing the customer left ' . json_encode($gdprLeft());
        }
        if (SomcpMailing::exportOf($idGdpr) !== [] || count(SomcpMailing::exportOf($idGdpr + 1000)) !== 1) {
            $mismatch[] = 'erasing the customer left his marketing e-mails, or took those of another';
        }

        // Deleted without the GDPR module: the account alone is known.
        $again = $gdprChat($idGdpr, '', 'One more question.');
        $gdprCustomer->delete();
        $gdprCustomer = null;
        if ($gdprLeft() !== [$other, $unknown]) {
            $mismatch[] = 'deleting the customer left ' . json_encode($gdprLeft()) . ', his conversation is ' . $again;
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($madeGdpr as $id) {
            $db->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $id);
            $db->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $id);
        }
        $db->delete('somcp_mailing_send', '`event_key` LIKE \'campaign:somcp-gdpr-%\'');
        if ($gdprCustomer instanceof Customer && (int) $gdprCustomer->id > 0) {
            $gdprCustomer->delete();
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the conversations in the GDPR module): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the conversations in the GDPR module)');
    }
}

// The settings of the page Chatbot (#651): each value saved is read back, an
// image assistant or an unknown id leaves the one saved before while None is
// saved, the list names each model, and a contact
// or a privacy page of 0 stays 0 while contact() answers the smallest contact
// of the shop, 1 on a demonstration shop. The page itself is opened by the
// browser of the UI tests.
if (class_exists('SomcpChatbot') && method_exists('SomcpChatbot', 'saveSettings')) {
    ++$calls;
    $mismatch = [];
    $chatbotKeys = [SomcpChatbot::ON, SomcpChatbot::ASSISTANT, SomcpChatbot::NAME, SomcpChatbot::DESIGN, SomcpChatbot::GROUPS, SomcpChatbot::INSTRUCTIONS, SomcpChatbot::SERVICES_ON, SomcpChatbot::CONTACT, SomcpChatbot::RELAY, SomcpChatbot::PRIVACY_CMS,
        SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP];
    $keptChatbot = [];
    foreach ($chatbotKeys as $key) {
        $keptChatbot[$key] = Configuration::get($key);
    }
    $idShopChatbot = (int) $context->shop->id;
    $idLangChatbot = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShopChatbot);
    $idWriter = 0;
    $idDrawer = 0;
    try {
        $idWriter = SomcpAssistant::save(0, [
            'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
            'model' => 'claude-shop-test', 'role' => '', 'active' => true,
        ]);
        $idDrawer = SomcpAssistant::save(0, [
            'provider' => 'gemini', 'api_key' => 'test-key', 'level' => 'image',
            'model' => '', 'role' => 'images', 'active' => true,
        ]);
        // The limits of tokens (#658): their defaults while never saved.
        foreach ([SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP] as $key) {
            Configuration::deleteByName($key);
        }
        $read = SomcpChatbot::settings($idShopChatbot);
        if ([$read['tokens_conversation'], $read['tokens_customer'], $read['tokens_shop']] !== [20000, 50000, 500000]) {
            $mismatch[] = 'the limits never saved read ' . json_encode([$read['tokens_conversation'], $read['tokens_customer'], $read['tokens_shop']]);
        }
        $refused = SomcpChatbot::saveSettings([
            'on' => true, 'id_assistant' => $idWriter, 'name' => 'Shop test bot',
            'instructions' => 'Answer in "short" sentences & stay polite.',
            'services' => ['pages'], 'id_contact' => 2, 'id_cms' => 3, 'relay_hours' => 8,
            'tokens_conversation' => '1000', 'tokens_customer' => '0', 'tokens_shop' => '3000',
        ]);
        $read = SomcpChatbot::settings($idShopChatbot);
        $wanted = ['on' => true, 'relay_hours' => 8, 'id_assistant' => $idWriter, 'name' => 'Shop test bot', 'instructions' => 'Answer in "short" sentences & stay polite.', 'services' => ['pages' => true, 'products' => false, 'orders' => false, 'cart' => false], 'id_contact' => 2, 'id_cms' => 3,
            'tokens_conversation' => 1000, 'tokens_customer' => 0, 'tokens_shop' => 3000];
        $look = $read;
        unset($look['design']);
        if ($refused !== [] || $look !== $wanted) {
            $mismatch[] = 'saved ' . json_encode($wanted) . ', read ' . json_encode($read) . ', refused ' . json_encode($refused);
        }
        // A negative limit keeps the one stored, and the others are saved;
        // so does a number of hours the page does not offer.
        $refused = SomcpChatbot::saveSettings([
            'on' => true, 'id_assistant' => $idWriter, 'name' => 'Shop test bot',
            'instructions' => 'Answer in "short" sentences & stay polite.',
            'services' => ['pages'], 'id_contact' => 2, 'id_cms' => 3, 'relay_hours' => 5,
            'tokens_conversation' => '-5', 'tokens_customer' => '700', 'tokens_shop' => '3000',
        ]);
        $read = SomcpChatbot::settings($idShopChatbot);
        if ($refused !== ['tokens_conversation'] || $read['tokens_conversation'] !== 1000 || $read['tokens_customer'] !== 700 || $read['relay_hours'] !== 8) {
            $mismatch[] = 'a negative limit: refused ' . json_encode($refused) . ', read ' . json_encode($read);
        }
        if (SomcpChatbot::contact($idShopChatbot) !== 2) {
            $mismatch[] = 'contact() answers ' . SomcpChatbot::contact($idShopChatbot) . ' for the chosen contact 2';
        }
        foreach (['an image assistant' => $idDrawer, 'an unknown assistant' => 999999] as $what => $idRefused) {
            $refused = SomcpChatbot::saveSettings([
                'on' => false, 'id_assistant' => $idRefused, 'name' => 'Shop test bot',
                'instructions' => '', 'services' => [], 'id_contact' => 0, 'id_cms' => 0,
            ]);
            $read = SomcpChatbot::settings($idShopChatbot);
            if ($refused !== ['id_assistant'] || $read['id_assistant'] !== $idWriter) {
                $mismatch[] = $what . ' is not refused: refused ' . json_encode($refused) . ', assistant ' . $read['id_assistant'];
            }
            if ($read['on'] || $read['services'] !== ['pages' => false, 'products' => false, 'orders' => false, 'cart' => false] || $read['id_contact'] !== 0 || $read['id_cms'] !== 0) {
                $mismatch[] = 'the other settings are not saved beside ' . $what . ': ' . json_encode($read);
            }
        }
        if (SomcpChatbot::contact($idShopChatbot) !== 1) {
            $mismatch[] = 'contact() answers ' . SomcpChatbot::contact($idShopChatbot) . ' for a contact of 0, not 1';
        }
        // None (#671): 0 is a choice of its own, saved without a message.
        $refused = SomcpChatbot::saveSettings([
            'on' => false, 'id_assistant' => 0, 'name' => 'Shop test bot',
            'instructions' => '', 'services' => [], 'id_contact' => 0, 'id_cms' => 0,
        ]);
        $read = SomcpChatbot::settings($idShopChatbot);
        if ($refused !== [] || $read['id_assistant'] !== 0) {
            $mismatch[] = 'None is not saved: refused ' . json_encode($refused) . ', assistant ' . $read['id_assistant'];
        }
        // How the chat looks: never saved, the first model in the module's
        // colour and no word of the merchant's; saved, read back as typed;
        // what is no model, no colour, too long or too many is put right and
        // said; markup never reaches the page of the shop.
        Configuration::deleteByName(SomcpChatbot::DESIGN);
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        $plain = ['label' => '', 'labels' => [], 'colour' => SomcpChatbot::COLOUR, 'side' => 'right', 'lift' => 0, 'inset' => 0];
        if ($look != ['model' => 'window', 'colour' => SomcpChatbot::COLOUR, 'side' => 'right', 'label' => '', 'lift' => 0, 'inset' => 0, 'looks' => array_fill_keys(SomcpChatbot::MODELS, $plain),
            'welcome_title' => '', 'welcome_text' => '', 'welcome_customer' => '', 'birthday_text' => '', 'questions' => [],
            'texts' => ['welcome_title' => [], 'welcome_text' => [], 'welcome_customer' => [], 'birthday_text' => []], 'questions_in' => [], 'icon' => '']) {
            $mismatch[] = 'the look never saved reads ' . json_encode($look);
        }
        $base = ['on' => false, 'id_assistant' => 0, 'name' => 'Shop test bot', 'instructions' => '', 'services' => [], 'id_contact' => 0, 'id_cms' => 0];
        foreach (SomcpChatbot::MODELS as $model) {
            $refused = SomcpChatbot::saveSettings($base + ['design' => ['model' => $model, 'colour' => '#DB3484', 'side' => 'left', 'label' => 'A question?',
                'welcome_title' => 'Hello', 'welcome_text' => 'Ask us anything.', 'questions' => "Where is my order?\r\n\r\n  Returns  \nDelivery"]]);
            $look = SomcpChatbot::settings($idShopChatbot)['design'];
            if ($refused !== [] || $look['model'] !== $model || $look['colour'] !== '#db3484' || $look['side'] !== 'left' || $look['label'] !== 'A question?'
                || $look['welcome_title'] !== 'Hello' || $look['welcome_text'] !== 'Ask us anything.' || $look['questions'] !== ['Where is my order?', 'Returns', 'Delivery']) {
                $mismatch[] = 'the look saved with the model ' . $model . ' reads ' . json_encode($look) . ', refused ' . json_encode($refused);
            }
        }
        $refused = SomcpChatbot::saveSettings($base + ['design' => ['model' => 'bubble', 'colour' => 'red; background:url(x)', 'side' => 'top',
            'label' => str_repeat('a', SomcpChatbot::LABEL_MAX + 1), 'welcome_title' => '<script>alert(1)</script>Hi', 'welcome_text' => '',
            'questions' => "1\n2\n3\n4\n5"]]);
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        if ($refused !== ['design', 'design'] && $refused !== ['design'] || $look['model'] !== 'window' || $look['colour'] !== SomcpChatbot::COLOUR || $look['side'] !== 'right'
            || Tools::strlen($look['label']) !== SomcpChatbot::LABEL_MAX || strpos($look['welcome_title'], '<') !== false || count($look['questions']) !== SomcpChatbot::QUESTIONS_MAX) {
            $mismatch[] = 'a look that cannot be used reads ' . json_encode($look) . ', refused ' . json_encode($refused);
        }
        // Each model keeps its own look: the window of a model saves its
        // colour, its side and its words without putting it in use, Apply
        // puts it in use with what it kept, and the welcome is nobody's.
        Configuration::deleteByName(SomcpChatbot::DESIGN);
        $right = SomcpChatbot::saveDesign(['look_of' => 'tab', 'colour' => '#0F766E', 'side' => 'left', 'label' => 'Ask us', 'lift' => '80', 'inset' => '12']);
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        if (!$right || $look['model'] !== 'window' || $look['colour'] !== SomcpChatbot::COLOUR || $look['lift'] !== 0
            || $look['looks']['tab'] != ['label' => 'Ask us', 'labels' => [$idLangChatbot => 'Ask us'], 'colour' => '#0f766e', 'side' => 'left', 'lift' => 80, 'inset' => 12]
            || $look['looks']['pill'] != $plain) {
            $mismatch[] = 'the look of a model not in use reads ' . json_encode($look);
        }
        // Pixels that are no whole number up to the most allowed are put
        // right, to none, and said.
        $right = SomcpChatbot::saveDesign(['look_of' => 'pill', 'lift' => (string) (SomcpChatbot::OFFSET_MAX + 1), 'inset' => '-4']);
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        if ($right || $look['looks']['pill'] != $plain || $look['looks']['tab']['lift'] !== 80) {
            $mismatch[] = 'pixels that cannot be used read ' . json_encode($look['looks']);
        }
        $right = SomcpChatbot::saveDesign(['model' => 'tab']);
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        if (!$right || $look['model'] !== 'tab' || $look['colour'] !== '#0f766e' || $look['side'] !== 'left' || $look['label'] !== 'Ask us' || $look['lift'] !== 80 || $look['inset'] !== 12
            || $look['looks']['window'] != $plain) {
            $mismatch[] = 'a model put in use reads ' . json_encode($look);
        }
        SomcpChatbot::saveDesign(['welcome_title' => 'Welcome', 'questions' => 'One']);
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        if ($look['model'] !== 'tab' || $look['colour'] !== '#0f766e' || $look['welcome_title'] !== 'Welcome' || $look['questions'] !== ['One']) {
            $mismatch[] = 'the welcome saved alone reads ' . json_encode($look);
        }
        // A text is written once per language and read in the language
        // asked; where that language has none it is empty, for the module's
        // own words, and a language the shop does not have is not kept. One sent alone, as above, is
        // the text of the default language, and so is a look kept before the
        // languages had theirs.
        $idOther = (int) Db::getInstance()->getValue('SELECT MIN(`id_lang`) FROM `' . _DB_PREFIX_ . 'lang` WHERE `id_lang` <> ' . $idLangChatbot, false);
        if ($idOther > 0) {
            $right = SomcpChatbot::saveDesign([
                'welcome_title' => [$idLangChatbot => 'Welcome', $idOther => 'Bienvenue', 999999 => 'Nowhere'],
                'questions' => [$idOther => "Livraison\nRetours"],
                'look_of' => 'tab', 'label' => [$idOther => 'Une question ?'],
            ]);
            $other = SomcpChatbot::settings($idShopChatbot, $idOther)['design'];
            $own = SomcpChatbot::settings($idShopChatbot, $idLangChatbot)['design'];
            if (!$right || $other['welcome_title'] !== 'Bienvenue' || $other['questions'] !== ['Livraison', 'Retours'] || $other['label'] !== 'Une question ?'
                || $own['welcome_title'] !== 'Welcome' || $own['questions'] !== ['One'] || $own['label'] !== 'Ask us'
                || $own['texts']['welcome_title'] != [$idLangChatbot => 'Welcome', $idOther => 'Bienvenue'] || $own['looks']['tab']['labels'] != [$idLangChatbot => 'Ask us', $idOther => 'Une question ?']) {
                $mismatch[] = 'a text per language reads ' . json_encode([$other, $own]);
            }
            // Emptied in a language, it is the module's own there again, and
            // the other languages keep theirs.
            SomcpChatbot::saveDesign(['welcome_title' => [$idOther => ' ']]);
            $other = SomcpChatbot::settings($idShopChatbot, $idOther)['design'];
            if ($other['welcome_title'] !== '' || $other['welcome_text'] !== '' || isset($other['texts']['welcome_title'][$idOther])
                || SomcpChatbot::settings($idShopChatbot, $idLangChatbot)['design']['welcome_title'] !== 'Welcome') {
                $mismatch[] = 'a text emptied in a language reads ' . json_encode($other['texts']['welcome_title']);
            }
        }
        Configuration::updateValue(SomcpChatbot::DESIGN, (string) json_encode(['model' => 'pill', 'colour' => '#112233', 'label' => 'Old words', 'welcome_title' => 'Old title', 'questions' => ['Old one', 'Old two']]));
        $look = SomcpChatbot::settings($idShopChatbot)['design'];
        if ($look['label'] !== 'Old words' || $look['welcome_title'] !== 'Old title' || $look['questions'] !== ['Old one', 'Old two']
            || $look['texts']['welcome_title'] != [$idLangChatbot => 'Old title']) {
            $mismatch[] = 'a look kept before the languages had their texts reads ' . json_encode($look);
        }
        if (SomcpChatbot::saveDesign(['model' => 'drawer']) || SomcpChatbot::saveDesign(['look_of' => 'drawer', 'colour' => '#000000'])
            || SomcpChatbot::saveDesign(['look_of' => 'pill', 'colour' => 'blue'])) {
            $mismatch[] = 'a model or a colour that does not exist was taken as right';
        }
        // The customer groups: never edited, each gets the chat and follows
        // the limit of the page; a group switched off loses the chat, its
        // own limit replaces the one of the page, 0 lifting it; what is no
        // group or no whole number saves nothing.
        Configuration::deleteByName(SomcpChatbot::GROUPS);
        $visitors = (int) Configuration::get('PS_UNIDENTIFIED_GROUP');
        $pageLimit = SomcpChatbot::settings($idShopChatbot)['tokens_customer'];
        if (SomcpChatbot::groupOf(0) !== $visitors || !SomcpChatbot::offeredTo($idShopChatbot, 0) || SomcpChatbot::customerLimit($idShopChatbot, 0) !== $pageLimit
            || SomcpChatbot::groupRule($idShopChatbot, $visitors) !== ['on' => true, 'tokens' => null]) {
            $mismatch[] = 'a group never edited reads ' . json_encode(SomcpChatbot::groupRule($idShopChatbot, $visitors));
        }
        if (!SomcpChatbot::saveGroup($visitors, true, ' 1234 ') || SomcpChatbot::customerLimit($idShopChatbot, 0) !== 1234 || !SomcpChatbot::offeredTo($idShopChatbot, 0)) {
            $mismatch[] = 'the limit of a group reads ' . SomcpChatbot::customerLimit($idShopChatbot, 0);
        }
        if (!SomcpChatbot::saveGroup($visitors, true, '0') || SomcpChatbot::customerLimit($idShopChatbot, 0) !== 0) {
            $mismatch[] = 'a group without a limit reads ' . SomcpChatbot::customerLimit($idShopChatbot, 0);
        }
        if (!SomcpChatbot::saveGroup($visitors, false, '') || SomcpChatbot::offeredTo($idShopChatbot, 0) || SomcpChatbot::customerLimit($idShopChatbot, 0) !== $pageLimit) {
            $mismatch[] = 'a group switched off still gets the chat';
        }
        $listed = array_column(SomcpChatbot::groups($idShopChatbot, (int) $context->language->id), 'on', 'id_group');
        if (($listed[$visitors] ?? null) !== false || count(array_filter($listed)) !== count($listed) - 1) {
            $mismatch[] = 'the groups of the page read ' . json_encode($listed);
        }
        if (SomcpChatbot::saveGroup(0, true, '') || SomcpChatbot::saveGroup(999999, true, '') || SomcpChatbot::saveGroup($visitors, true, '-1')
            || SomcpChatbot::saveGroup($visitors, true, '1.5') || SomcpChatbot::offeredTo($idShopChatbot, 0)) {
            $mismatch[] = 'a group or a limit that cannot be used was saved';
        }
        // A signed-in customer is welcomed by his first name, in the words
        // of the module or in the merchant's own, and on his birthday by the
        // message of that day; a visitor gets none of it.
        Configuration::deleteByName(SomcpChatbot::DESIGN);
        $known = Db::getInstance()->getRow('SELECT `id_customer`, `firstname`, `birthday` FROM `' . _DB_PREFIX_ . 'customer` WHERE `firstname` <> \'\' AND `deleted` = 0 ORDER BY `id_customer`');
        if (SomcpChatbot::hello($idShopChatbot, 0) !== null || SomcpChatbot::hello($idShopChatbot, 99999999) !== null) {
            $mismatch[] = 'a visitor is welcomed by a name';
        }
        if (is_array($known)) {
            $idKnown = (int) $known['id_customer'];
            $bornOn = static function (string $date) use ($idKnown): void {
                Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'customer` SET `birthday` = ' . ($date === '' ? 'NULL' : '\'' . pSQL($date) . '\'') . ' WHERE `id_customer` = ' . $idKnown);
                // PrestaShop keeps an object it read for the rest of the
                // request: a page of the shop reads it once, this test again.
                Cache::clean('objectmodel_Customer_' . $idKnown . '_*');
            };
            $bornOn('1990-' . date('m-d'));
            $welcome = SomcpChatbot::hello($idShopChatbot, $idKnown);
            if ($welcome !== ['firstname' => (string) $known['firstname'], 'title' => '', 'text' => '']) {
                $mismatch[] = 'a customer never written for is welcomed by ' . json_encode($welcome);
            }
            SomcpChatbot::saveDesign(['welcome_customer' => 'Back again, ' . SomcpChatbot::FIRSTNAME . '?', 'birthday_text' => 'Happy birthday ' . SomcpChatbot::FIRSTNAME . '!']);
            $welcome = SomcpChatbot::hello($idShopChatbot, $idKnown);
            if ($welcome !== ['firstname' => (string) $known['firstname'], 'title' => 'Back again, ' . $known['firstname'] . '?', 'text' => 'Happy birthday ' . $known['firstname'] . '!']) {
                $mismatch[] = 'a customer on his birthday is welcomed by ' . json_encode($welcome);
            }
            $bornOn('1990-' . date('m-d', time() + 3 * 86400));
            $other = SomcpChatbot::hello($idShopChatbot, $idKnown);
            $bornOn('');
            $none = SomcpChatbot::hello($idShopChatbot, $idKnown);
            if (($other['text'] ?? null) !== '' || ($none['text'] ?? null) !== '') {
                $mismatch[] = 'the birthday message is shown another day: ' . json_encode([$other, $none]);
            }
            $bornOn((string) $known['birthday'] === '0000-00-00' ? '' : (string) $known['birthday']);
        }
        // An address of an icon that is not one the module kept is never shown.
        Configuration::updateValue(SomcpChatbot::DESIGN, (string) json_encode(['icon' => 'https://elsewhere.example/img/cms/somcp-chatbot-x.png" onerror="alert(1)']));
        if (SomcpChatbot::settings($idShopChatbot)['design']['icon'] !== '') {
            $mismatch[] = 'an icon of another making is shown';
        }
        // An icon: a picture kept under a name of the module's making, a
        // file that is none and one too large refused, and taken away when asked.
        $canvas = imagecreatetruecolor(64, 64);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        $iconFile = (string) tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        imagepng($canvas, $iconFile);
        $kept = SomcpChatbot::keepIcon($iconFile, (int) filesize($iconFile));
        $iconUrl = SomcpChatbot::settings($idShopChatbot)['design']['icon'];
        $iconName = basename((string) parse_url($iconUrl, PHP_URL_PATH));
        if ($kept !== '' || preg_match('/^somcp-chatbot-[a-f0-9]{32}\.png$/D', $iconName) !== 1 || !is_file(_PS_IMG_DIR_ . 'cms/' . $iconName)) {
            $mismatch[] = 'an icon is not kept: ' . json_encode([$kept, $iconUrl]);
        }
        file_put_contents($iconFile, '<?php echo 1;');
        if (SomcpChatbot::keepIcon($iconFile, 13) === '' || SomcpChatbot::keepIcon($iconFile, SomcpChatbot::ICON_MAX_BYTES + 1) !== 'too large'
            || SomcpChatbot::settings($idShopChatbot)['design']['icon'] !== $iconUrl) {
            $mismatch[] = 'a file that is no picture, or one too large, replaces the icon';
        }
        @unlink($iconFile);
        SomcpChatbot::saveSettings($base + ['design' => ['model' => 'pill', 'colour' => '#112233', 'side' => 'right', 'questions' => '']]);
        if (SomcpChatbot::settings($idShopChatbot)['design']['icon'] !== $iconUrl) {
            $mismatch[] = 'saving the look loses the icon';
        }
        SomcpChatbot::saveSettings($base + ['design' => ['model' => 'pill', 'colour' => '#112233', 'side' => 'right', 'questions' => '', 'remove_icon' => true]]);
        if (SomcpChatbot::settings($idShopChatbot)['design']['icon'] !== '') {
            $mismatch[] = 'the icon is not taken away when asked';
        }
        if (preg_match('/^somcp-chatbot-[a-f0-9]{32}\.png$/D', $iconName) === 1) {
            @unlink(_PS_IMG_DIR_ . 'cms/' . $iconName);
        }

        // The list reads the provider and the model (#671): the model chosen
        // by hand, otherwise the one last resolved for the level.
        // Saved with a model, then emptied in the row: saved empty, the
        // assistant would ask the provider for its models.
        $idResolved = SomcpAssistant::save(0, [
            'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
            'model' => 'claude-shop-later', 'role' => '', 'active' => true,
        ]);
        Db::getInstance()->update('somcp_assistant', ['model' => '', 'resolved_model' => 'claude-shop-resolved'], '`id_assistant` = ' . (int) $idResolved);
        $listedModels = array_column(SomcpChatbot::assistants($idShopChatbot), 'model', 'id_assistant');
        SomcpAssistant::delete($idResolved);
        if (($listedModels[$idWriter] ?? null) !== 'claude-shop-test' || ($listedModels[$idResolved] ?? null) !== 'claude-shop-resolved') {
            $mismatch[] = 'the list of assistants reads the models ' . json_encode($listedModels);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ([$idWriter, $idDrawer] as $idMade) {
            if ($idMade > 0) {
                SomcpAssistant::delete($idMade);
            }
        }
        foreach ($keptChatbot as $key => $value) {
            Configuration::deleteByName($key);
            if ($value !== false && $value !== null) {
                // The instructions are kept as stored, entities included:
                // decoded first, or saving them again would encode them twice.
                $html = $key === SomcpChatbot::INSTRUCTIONS;
                Configuration::updateValue($key, $html ? SomcpAssistant::typedText($value) : $value, $html);
            }
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the settings of the page Chatbot): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the settings of the page Chatbot)');
    }
}

// The switch of Experimental features (#676): the chatbot follows Chatbot on
// the shop until its switch is saved, then the switch alone. The pages of
// the shop are read by attacks.php.
if (method_exists('SomcpChatbot', 'enabled')) {
    ++$calls;
    $mismatch = [];
    $idShopSwitch = (int) $context->shop->id;
    $switchKeys = [SomcpChatbot::EXPERIMENTAL, SomcpChatbot::ON];
    $keptSwitches = [];
    foreach ($switchKeys as $key) {
        $keptSwitches[$key] = Configuration::get($key);
        Configuration::deleteByName($key);
    }
    try {
        $steps = [
            'nothing saved' => [null, null, false],
            'Chatbot on the shop on, the switch never saved' => [null, '1', true],
            'Chatbot on the shop on, the switch saved off' => ['0', '1', false],
            'Chatbot on the shop off, the switch saved on' => ['1', '0', true],
        ];
        foreach ($steps as $what => [$switch, $on, $expected]) {
            foreach ([SomcpChatbot::EXPERIMENTAL => $switch, SomcpChatbot::ON => $on] as $key => $value) {
                Configuration::deleteByName($key);
                if ($value !== null) {
                    Configuration::updateValue($key, $value);
                }
            }
            if (SomcpChatbot::enabled($idShopSwitch) !== $expected || SomcpChatbot::enabled() !== $expected) {
                $mismatch[] = 'the chatbot, ' . $what . ': expected ' . ($expected ? 'on' : 'off');
            }
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        foreach ($keptSwitches as $key => $value) {
            Configuration::deleteByName($key);
            if ($value !== false && $value !== null) {
                Configuration::updateValue($key, $value);
            }
        }
    }
    if ($mismatch !== []) {
        $failures[] = 'Experimental features (the switch of the chatbot): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'Experimental features (the chatbot switched on and off)');
    }
}

// The answer of the chatbot (#657), with Neuron AI's fake provider standing
// in for the model as for the built-in assistant: the question and the
// answer are kept with their tokens, on the message, on the conversation and
// in the usage of the assistant, the messages before the question reach the
// model, and no model is called past a cap or for an assistant switched off.
// A model that fails keeps the question and writes chatbot_failed.
if (class_exists('NeuronAI\\Testing\\FakeAIProvider') && method_exists('SomcpChatbot', 'answer')) {
    ++$calls;
    $mismatch = [];
    $idShopAnswer = Somcp::currentShopId();
    $answerKeys = [SomcpChatbot::ON, SomcpChatbot::ASSISTANT, SomcpAssistant::TOKEN_CAP];
    $answerWas = [];
    foreach ($answerKeys as $key) {
        $answerWas[$key] = Configuration::get($key, null, null, $idShopAnswer);
    }
    $answerAssistant = [
        'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => 'claude-shop-test', 'role' => '', 'active' => true,
    ];
    $idAnswerAssistant = 0;
    $idAnswerChat = 0;
    try {
        $idAnswerAssistant = SomcpAssistant::save(0, $answerAssistant);
        Configuration::updateValue(SomcpChatbot::ON, '1', false, null, $idShopAnswer);
        Configuration::updateValue(SomcpChatbot::ASSISTANT, (string) $idAnswerAssistant, false, null, $idShopAnswer);
        Configuration::deleteByName(SomcpAssistant::TOKEN_CAP);
        $idAnswerChat = SomcpChatbot::startConversation($idShopAnswer, 0, str_repeat('ab', 32), (int) $context->language->id);
        $answerChat = SomcpChatbot::conversation($idAnswerChat);
        $usedTokens = static function () use ($idAnswerAssistant): array {
            $row = Db::getInstance()->getRow('SELECT SUM(`input_tokens`) AS i, SUM(`output_tokens`) AS o FROM `' . _DB_PREFIX_
                . 'somcp_assistant_usage` WHERE `id_assistant` = ' . (int) $idAnswerAssistant);

            return [(int) ($row['i'] ?? 0), (int) ($row['o'] ?? 0)];
        };

        $first = (new NeuronAI\Chat\Messages\AssistantMessage('Welcome to the shop.'))->setUsage(new NeuronAI\Chat\Messages\Usage(12, 5));
        $second = (new NeuronAI\Chat\Messages\AssistantMessage('Yes, in stock.'))->setUsage(new NeuronAI\Chat\Messages\Usage(30, 4));
        $model = new NeuronAI\Testing\FakeAIProvider($first, $second);
        SomcpAssistantChat::overrideProvider($model);
        SomcpChatbot::addMessage($idAnswerChat, 'customer', 'Hello');
        $answered = $answerChat !== null ? SomcpChatbot::answer($answerChat) : [];
        if (($answered['answer']['role'] ?? '') !== 'chatbot' || ($answered['answer']['content'] ?? '') !== 'Welcome to the shop.') {
            $mismatch[] = 'a question answers ' . json_encode($answered);
        }
        SomcpChatbot::addMessage($idAnswerChat, 'customer', 'Is the mug in stock?');
        $answered = $answerChat !== null ? SomcpChatbot::answer($answerChat) : [];
        if (($answered['answer']['content'] ?? '') !== 'Yes, in stock.') {
            $mismatch[] = 'a second question answers ' . json_encode($answered);
        }
        // The second call carries the first question and its answer before the new one.
        $sent = $model->getRecorded()[1]->messages ?? [];
        $texts = array_map(static function ($message): string {
            return (string) $message->getContent();
        }, $sent);
        if (array_slice($texts, -3) !== ['Hello', 'Welcome to the shop.', 'Is the mug in stock?']) {
            $mismatch[] = 'the model of the second question read ' . json_encode($texts);
        }
        $prompt = $model->getRecorded()[1]->systemPrompt ?? null;
        $system = $prompt !== null ? (string) $prompt->getContent() : '';
        if (strpos($system, 'Never say or imply that you are a person.') === false) {
            $mismatch[] = 'the model was not told what the chatbot is';
        }
        $tokensOf = Db::getInstance()->executeS('SELECT `role`, `tokens` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_message` WHERE `id_conversation` = '
            . (int) $idAnswerChat . ' ORDER BY `id_message`');
        if (array_map(static function (array $row): string {
            return $row['role'] . ':' . (int) $row['tokens'];
        }, is_array($tokensOf) ? $tokensOf : []) !== ['customer:0', 'chatbot:17', 'customer:0', 'chatbot:34']) {
            $mismatch[] = 'tokens of the messages ' . json_encode($tokensOf);
        }
        $onConversation = (int) Db::getInstance()->getValue('SELECT `tokens` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` = ' . (int) $idAnswerChat);
        if ($onConversation !== 51 || $usedTokens() !== [42, 9]) {
            $mismatch[] = 'tokens of the conversation ' . $onConversation . ' and of the usage ' . json_encode($usedTokens());
        }

        // A monthly cap reached: the model is not called, the question stays.
        Configuration::updateValue(SomcpAssistant::TOKEN_CAP, 1, false, null, $idShopAnswer);
        SomcpChatbot::addMessage($idAnswerChat, 'customer', 'And the plate?');
        $calledBefore = $model->getCallCount();
        $capped = $answerChat !== null ? SomcpChatbot::answer($answerChat) : [];
        if ($capped !== ['error' => 'limit'] || $model->getCallCount() !== $calledBefore) {
            $mismatch[] = 'over the cap ' . json_encode($capped) . ' after ' . ($model->getCallCount() - $calledBefore) . ' call(s)';
        }
        Configuration::deleteByName(SomcpAssistant::TOKEN_CAP);

        // The assistant switched off: the model is not called either.
        SomcpAssistant::save($idAnswerAssistant, ['active' => false] + $answerAssistant);
        $off = $answerChat !== null ? SomcpChatbot::answer($answerChat) : [];
        if ($off !== ['error' => 'failed'] || $model->getCallCount() !== $calledBefore) {
            $mismatch[] = 'an assistant switched off ' . json_encode($off);
        }
        SomcpAssistant::save($idAnswerAssistant, $answerAssistant);

        // A model that fails: an empty fake throws on its first call.
        SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider());
        $logBefore = (int) Db::getInstance()->getValue('SELECT MAX(`id_log`) FROM `' . _DB_PREFIX_ . 'somcp_log`');
        $failed = $answerChat !== null ? SomcpChatbot::answer($answerChat) : [];
        $logged = (string) Db::getInstance()->getValue('SELECT `message` FROM `' . _DB_PREFIX_ . "somcp_log` WHERE `event` = 'chatbot_failed' AND `id_log` > " . $logBefore);
        $last = SomcpChatbot::messages($idAnswerChat, 0);
        $last = end($last);
        if ($failed !== ['error' => 'failed'] || ($last['content'] ?? '') !== 'And the plate?'
            || (SomcpConfig::isOn(SomcpConfig::LOG_ENABLED) && ($logged === '' || strpos($logged, 'plate') !== false))) {
            $mismatch[] = 'a model that fails ' . json_encode([$failed, $last, $logged]);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        SomcpAssistantChat::overrideProvider(null);
        if ($idAnswerChat > 0) {
            Db::getInstance()->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $idAnswerChat);
            Db::getInstance()->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $idAnswerChat);
        }
        if ($idAnswerAssistant > 0) {
            Db::getInstance()->delete('somcp_assistant_usage', '`id_assistant` = ' . (int) $idAnswerAssistant);
            SomcpAssistant::delete($idAnswerAssistant);
        }
        foreach ($answerWas as $key => $value) {
            Configuration::deleteByName($key);
            if ($value !== false && $value !== null) {
                Configuration::updateValue($key, $value, false, null, $idShopAnswer);
            }
        }
    }
    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the answer of the model): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the answer of the model)');
    }
}

// The limits of tokens of the chatbot (#658): a conversation, a customer, a
// visitor or the shop past its limit answers limit without calling the
// model; the tokens of more than 24 hours ago no longer count, and 0 lifts
// a limit.
if (class_exists('NeuronAI\\Testing\\FakeAIProvider') && method_exists('SomcpChatbot', 'tokensSince')) {
    ++$calls;
    $mismatch = [];
    $idShopLimit = Somcp::currentShopId();
    $limitKeys = [SomcpChatbot::ON, SomcpChatbot::ASSISTANT, SomcpAssistant::TOKEN_CAP, SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP];
    $limitWas = [];
    foreach ($limitKeys as $key) {
        $limitWas[$key] = Configuration::get($key, null, null, $idShopLimit);
    }
    $limitAssistant = [
        'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => 'claude-shop-test', 'role' => '', 'active' => true,
    ];
    $idLimitAssistant = 0;
    $limitChats = [];
    $setLimits = static function (int $conversation, int $customer, int $shop) use ($idShopLimit): void {
        Configuration::updateValue(SomcpChatbot::TOKENS_CONVERSATION, (string) $conversation, false, null, $idShopLimit);
        Configuration::updateValue(SomcpChatbot::TOKENS_CUSTOMER, (string) $customer, false, null, $idShopLimit);
        Configuration::updateValue(SomcpChatbot::TOKENS_SHOP, (string) $shop, false, null, $idShopLimit);
    };
    try {
        $idLimitAssistant = SomcpAssistant::save(0, $limitAssistant);
        Configuration::updateValue(SomcpChatbot::ON, '1', false, null, $idShopLimit);
        Configuration::updateValue(SomcpChatbot::ASSISTANT, (string) $idLimitAssistant, false, null, $idShopLimit);
        Configuration::deleteByName(SomcpAssistant::TOKEN_CAP);
        $idLang = (int) $context->language->id;
        // A conversation that already spent tokens, as its answers were kept.
        $spent = static function (int $idCustomer, string $hash, int $tokens) use ($idShopLimit, $idLang, &$limitChats): int {
            $id = SomcpChatbot::startConversation($idShopLimit, $idCustomer, $hash, $idLang);
            $limitChats[] = $id;
            SomcpChatbot::addMessage($id, 'customer', 'Hello');
            if ($tokens > 0) {
                SomcpChatbot::addMessage($id, 'chatbot', 'Hello, how can I help?', $tokens);
            }
            SomcpChatbot::addMessage($id, 'customer', 'Is the mug in stock?');

            return $id;
        };
        $model = new NeuronAI\Testing\FakeAIProvider(
            (new NeuronAI\Chat\Messages\AssistantMessage('Yes.'))->setUsage(new NeuronAI\Chat\Messages\Usage(3, 2)),
            (new NeuronAI\Chat\Messages\AssistantMessage('Yes.'))->setUsage(new NeuronAI\Chat\Messages\Usage(3, 2)),
            (new NeuronAI\Chat\Messages\AssistantMessage('Yes.'))->setUsage(new NeuronAI\Chat\Messages\Usage(3, 2))
        );
        SomcpAssistantChat::overrideProvider($model);
        $ask = static function (int $idConversation) use ($model): array {
            $before = $model->getCallCount();
            $chat = SomcpChatbot::conversation($idConversation);
            $answered = $chat !== null ? SomcpChatbot::answer($chat) : [];

            return [isset($answered['answer']) ? 'answer' : ($answered['error'] ?? 'none'), $model->getCallCount() - $before];
        };
        $visitor = str_repeat('cd', 32);
        $shopBase = SomcpChatbot::tokensSince($idShopLimit);

        // Tokens per conversation.
        $setLimits(100, 0, 0);
        $long = $spent(0, $visitor, 100);
        if (($got = $ask($long)) !== ['limit', 0]) {
            $mismatch[] = 'a conversation at its limit answers ' . json_encode($got);
        }
        // Tokens per visitor: a second conversation of the same cookie.
        $setLimits(0, 100, 0);
        $again = $spent(0, $visitor, 0);
        if (($got = $ask($again)) !== ['limit', 0]) {
            $mismatch[] = 'a visitor over his 24 hours answers ' . json_encode($got);
        }
        // Tokens per customer: a second conversation of the same account.
        $spent(1, '', 100);
        $customerAgain = $spent(1, '', 0);
        if (($got = $ask($customerAgain)) !== ['limit', 0]) {
            $mismatch[] = 'a customer over his 24 hours answers ' . json_encode($got);
        }
        // Tokens per day for the shop: another visitor, whose own tokens are none.
        $setLimits(0, 0, $shopBase + 200);
        $other = $spent(0, str_repeat('ef', 32), 0);
        if (($got = $ask($other)) !== ['limit', 0]) {
            $mismatch[] = 'a shop over its day answers ' . json_encode($got);
        }
        // 0 lifts a limit: the shop's is lifted, the model answers.
        $setLimits(0, 0, 0);
        if (($got = $ask($other)) !== ['answer', 1]) {
            $mismatch[] = 'no limit at all answers ' . json_encode($got);
        }
        // Tokens dated 25 hours ago no longer count for the visitor.
        $setLimits(0, 100, 0);
        $old = date('Y-m-d H:i:s', time() - 25 * 3600);
        foreach ([$long, $again] as $idOld) {
            Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'somcp_chatbot_message` SET `date_add` = \'' . pSQL($old) . '\' WHERE `id_conversation` = ' . (int) $idOld);
        }
        SomcpChatbot::addMessage($again, 'customer', 'And the plate?');
        if (($got = $ask($again)) !== ['answer', 1]) {
            $mismatch[] = 'tokens of 25 hours ago still count: ' . json_encode($got);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        SomcpAssistantChat::overrideProvider(null);
        foreach ($limitChats as $idMade) {
            Db::getInstance()->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $idMade);
            Db::getInstance()->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $idMade);
        }
        if ($idLimitAssistant > 0) {
            Db::getInstance()->delete('somcp_assistant_usage', '`id_assistant` = ' . (int) $idLimitAssistant);
            SomcpAssistant::delete($idLimitAssistant);
        }
        foreach ($limitWas as $key => $value) {
            Configuration::deleteByName($key);
            if ($value !== false && $value !== null) {
                Configuration::updateValue($key, $value, false, null, $idShopLimit);
            }
        }
    }
    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the limits of tokens): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the limits of tokens)');
    }
}

// The conversations listed on the page Chatbot (#675): those of the shop
// only, the most recent first, with the customer's name or none for a visitor,
// their count of messages and the thread while it exists; the tokens are
// counted over the window asked for. What the test writes goes whatever
// happens.
if (method_exists('SomcpChatbot', 'recentConversations')) {
    ++$calls;
    $mismatch = [];
    $idShopList = Somcp::currentShopId();
    $idLangList = (int) $context->language->id;
    $listMade = [];
    try {
        $idOwnerList = (int) Db::getInstance()->getValue('SELECT MIN(`id_customer`) FROM `' . _DB_PREFIX_ . 'customer` WHERE `deleted` = 0');
        $ownerList = new Customer($idOwnerList);
        $countWas = SomcpChatbot::conversationCount($idShopList);
        $dayWas = SomcpChatbot::tokensSince($idShopList);
        $monthWas = SomcpChatbot::tokensSince($idShopList, '', SomcpChatbot::USAGE_WINDOW);
        $writeChat = static function (int $idShop, int $idCustomer, string $age, array $row = []) use ($idLangList, &$listMade): int {
            $date = date('Y-m-d H:i:s', (int) strtotime($age));
            $id = SomcpChatbot::startConversation($idShop, $idCustomer, $idCustomer > 0 ? '' : str_repeat('5e', 32), $idLangList);
            $listMade[] = $id;
            SomcpChatbot::addMessage($id, 'customer', 'Hello <b>there</b>', 0, 0, $date);
            SomcpChatbot::addMessage($id, 'chatbot', 'Hello, how can I help?', 40, 0, $date);
            Db::getInstance()->update('somcp_chatbot_conversation', $row + ['date_add' => $date, 'date_upd' => $date], '`id_conversation` = ' . $id);

            return $id;
        };
        // A thread number no thread has: the list must not link to it.
        $idOldList = $writeChat($idShopList, 0, '-3 days', ['email' => 'visitor@example.com', 'id_customer_thread' => 99999999]);
        $idNewList = $writeChat($idShopList, $idOwnerList, '-1 hour');
        $idLongAgo = $writeChat($idShopList, 0, '-40 days');
        $idOtherList = $writeChat($idShopList + 1000, 0, '-1 minute');

        $listed = [];
        foreach (SomcpChatbot::recentConversations($idShopList) as $listRow) {
            if (in_array($listRow['id_conversation'], $listMade, true)) {
                $listed[] = $listRow;
            }
        }
        if (array_column($listed, 'id_conversation') !== [$idNewList, $idOldList, $idLongAgo]) {
            $mismatch[] = 'the list holds ' . json_encode(array_column($listed, 'id_conversation')) . ' for ' . json_encode([$idNewList, $idOldList, $idLongAgo]);
        } else {
            $isoList = (string) Language::getIsoById($idLangList);
            foreach ([
                [$listed[0], $ownerList->firstname . ' ' . $ownerList->lastname, $ownerList->email],
                [$listed[1], '', 'visitor@example.com'],
            ] as [$listRow, $wantName, $wantEmail]) {
                if ($listRow['customer'] !== $wantName || $listRow['email'] !== $wantEmail || $listRow['language'] !== $isoList || $listRow['messages'] !== 2
                    || $listRow['tokens'] !== 40 || $listRow['id_customer_thread'] !== 0) {
                    $mismatch[] = 'a conversation is listed as ' . json_encode($listRow);
                }
            }
        }
        if (count(SomcpChatbot::recentConversations($idShopList, 1)) !== 1 || SomcpChatbot::conversationCount($idShopList) !== $countWas + 3) {
            $mismatch[] = 'the limit of the list or its total is wrong, total ' . SomcpChatbot::conversationCount($idShopList) . ' from ' . $countWas;
        }
        $spentList = [
            SomcpChatbot::tokensSince($idShopList) - $dayWas,
            SomcpChatbot::tokensSince($idShopList, '', SomcpChatbot::USAGE_WINDOW) - $monthWas,
        ];
        if ($spentList !== [40, 80]) {
            $mismatch[] = 'the tokens of a day and of 30 days are ' . json_encode($spentList) . ', not [40,80]';
        }
        if (count(SomcpChatbot::messages($idNewList, 0, 1)) !== 1 || count(SomcpChatbot::messages($idNewList, 0, SomcpChatbot::READ_MAX)) !== 2) {
            $mismatch[] = 'the messages of a conversation do not follow the limit given';
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        foreach ($listMade as $idMade) {
            Db::getInstance()->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $idMade);
            Db::getInstance()->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $idMade);
        }
    }
    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the conversations of the page Chatbot): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the conversations of the page Chatbot)');
    }
}

// The shop pages and contact details of the chatbot (#662): its own three
// tools, read only, answer the active pages of the shop, one page without
// its markup and the contact details that are filled; a model asking for a
// page gets it and answers in the same request, with the tokens of both
// calls, a model that keeps asking stops after MAX_TOOL_ROUNDS, and with the
// service off no tool is offered.
if (class_exists('NeuronAI\\Testing\\FakeAIProvider') && method_exists('SomcpChatbot', 'tools')) {
    ++$calls;
    $mismatch = [];
    $idShopPages = Somcp::currentShopId();
    $idLangPages = (int) $context->language->id;
    $pagesKeys = [SomcpChatbot::ON, SomcpChatbot::ASSISTANT, SomcpChatbot::SERVICES_ON, SomcpAssistant::TOKEN_CAP,
        SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP];
    $pagesWas = [];
    foreach ($pagesKeys as $key) {
        $pagesWas[$key] = Configuration::get($key, null, null, $idShopPages);
    }
    $pagesAssistant = [
        'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => 'claude-shop-test', 'role' => '', 'active' => true,
    ];
    $idPagesAssistant = 0;
    $idPagesChat = 0;
    $hiddenPage = null;
    $toolCall = static function (string $name, string $id, array $inputs): NeuronAI\Tools\ToolCall {
        return new NeuronAI\Tools\ToolCall($name, $id, $inputs, null, true);
    };
    $run = static function (string $name, array $inputs) use ($toolCall, $idShopPages, $idLangPages): array {
        $done = SomcpChatbot::execute($toolCall($name, 'call_test', $inputs),
            ['id_conversation' => 0, 'id_shop' => $idShopPages, 'id_lang' => $idLangPages, 'id_customer' => 0, 'session_hash' => '']);

        return isset($done['result']) ? (array) json_decode($done['result'], true) : $done;
    };
    try {
        $idPagesAssistant = SomcpAssistant::save(0, $pagesAssistant);
        Configuration::updateValue(SomcpChatbot::ON, '1', false, null, $idShopPages);
        Configuration::updateValue(SomcpChatbot::ASSISTANT, (string) $idPagesAssistant, false, null, $idShopPages);
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['pages']), false, null, $idShopPages);
        foreach ([SomcpAssistant::TOKEN_CAP, SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP] as $key) {
            Configuration::deleteByName($key);
        }
        foreach ([SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP] as $key) {
            Configuration::updateValue($key, '0', false, null, $idShopPages);
        }

        $names = array_map(static function ($tool): string {
            return $tool->getName();
        }, SomcpChatbot::tools($idShopPages, $idLangPages));
        if ($names !== [SomcpChatbot::PAGES_TOOL, SomcpChatbot::PAGE_TOOL, SomcpChatbot::CONTACT_TOOL, SomcpChatbot::HANDOVER_TOOL]) {
            $mismatch[] = 'the tools offered are ' . json_encode($names);
        }
        $listed = $run(SomcpChatbot::PAGES_TOOL, []);
        $ids = array_map(static function (array $page): int {
            return (int) $page['id_cms'];
        }, (array) ($listed['pages'] ?? []));
        // The order is that of Design > Pages; the demo holds pages 1 to 5.
        sort($ids);
        if ($ids !== [1, 2, 3, 4, 5]) {
            $mismatch[] = 'shop_pages answers ' . json_encode($listed);
        }
        $page = $run(SomcpChatbot::PAGE_TOOL, ['id_cms' => 1]);
        if (($page['id_cms'] ?? 0) !== 1 || ($page['title'] ?? '') !== 'Delivery' || strpos((string) ($page['url'] ?? ''), 'http') !== 0
            || ($page['text'] ?? '') === '' || strpos((string) $page['text'], '<') !== false || array_keys($page) !== ['id_cms', 'title', 'url', 'text']) {
            $mismatch[] = 'shop_page of page 1 answers ' . json_encode($page);
        }
        if (($got = $run(SomcpChatbot::PAGE_TOOL, ['id_cms' => 999999])) !== ['error' => 'This page does not exist.']) {
            $mismatch[] = 'shop_page of an unknown page answers ' . json_encode($got);
        }
        if (($got = $run(SomcpChatbot::PAGE_TOOL, ['id_cms' => 1, 'id_lang' => 2])) !== ['error' => 'Unknown argument.']) {
            $mismatch[] = 'shop_page with an argument of its own answers ' . json_encode($got);
        }
        // A page taken off the shop is neither listed nor read.
        $hiddenPage = new CMS(2);
        if (Validate::isLoadedObject($hiddenPage) && $hiddenPage->active) {
            $hiddenPage->active = false;
            $hiddenPage->update();
            if (($got = $run(SomcpChatbot::PAGE_TOOL, ['id_cms' => 2])) !== ['error' => 'This page does not exist.']) {
                $mismatch[] = 'shop_page of a page not shown answers ' . json_encode($got);
            }
            if (in_array(2, array_column((array) ($run(SomcpChatbot::PAGES_TOOL, [])['pages'] ?? []), 'id_cms'), true)) {
                $mismatch[] = 'shop_pages lists a page not shown';
            }
            $hiddenPage->active = true;
            $hiddenPage->update();
        }
        $hiddenPage = null;
        $contact = $run(SomcpChatbot::CONTACT_TOOL, []);
        if (($contact['shop_name'] ?? '') !== (string) Configuration::get('PS_SHOP_NAME', null, null, $idShopPages)
            || strpos((string) ($contact['contact_page'] ?? ''), 'http') !== 0
            || in_array('', $contact, true) || in_array(null, $contact, true)) {
            $mismatch[] = 'shop_contact answers ' . json_encode($contact);
        }

        // A model that reads a page, then answers: one round, the answer kept
        // with the tokens of both calls.
        $idPagesChat = SomcpChatbot::startConversation($idShopPages, 0, str_repeat('9a', 32), $idLangPages);
        $pagesChat = SomcpChatbot::conversation($idPagesChat);
        $model = new NeuronAI\Testing\FakeAIProvider(
            (new NeuronAI\Chat\Messages\ToolCallMessage(null, [$toolCall(SomcpChatbot::PAGE_TOOL, 'call_delivery', ['id_cms' => 1])]))
                ->setUsage(new NeuronAI\Chat\Messages\Usage(20, 3)),
            (new NeuronAI\Chat\Messages\AssistantMessage('Orders ship within two days.'))->setUsage(new NeuronAI\Chat\Messages\Usage(40, 6))
        );
        SomcpAssistantChat::overrideProvider($model);
        SomcpChatbot::addMessage($idPagesChat, 'customer', 'How long is the delivery?');
        $answered = $pagesChat !== null ? SomcpChatbot::answer($pagesChat) : [];
        $system = $model->getRecorded()[0]->systemPrompt ?? null;
        if (($answered['answer']['content'] ?? '') !== 'Orders ship within two days.' || $model->getCallCount() !== 2
            || (int) Db::getInstance()->getValue('SELECT `tokens` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_message` WHERE `id_message` = '
                . (int) ($answered['answer']['id_message'] ?? 0)) !== 69) {
            $mismatch[] = 'a model reading a page answers ' . json_encode($answered) . ' after ' . $model->getCallCount() . ' call(s)';
        }
        if ($system === null || strpos((string) $system->getContent(), SomcpChatbot::PAGE_TOOL) === false) {
            $mismatch[] = 'the model was not told to answer from the pages of the shop';
        }
        $stored = array_column(SomcpChatbot::messages($idPagesChat, 0), 'role');
        if ($stored !== ['customer', 'chatbot']) {
            $mismatch[] = 'a round of tools stored the messages ' . json_encode($stored);
        }

        // A model that keeps asking: it stops after MAX_TOOL_ROUNDS.
        $asking = [];
        for ($round = 0; $round <= SomcpChatbot::MAX_TOOL_ROUNDS + 1; ++$round) {
            $asking[] = new NeuronAI\Chat\Messages\ToolCallMessage(null, [$toolCall(SomcpChatbot::PAGES_TOOL, 'call_' . $round, [])]);
        }
        $model = new NeuronAI\Testing\FakeAIProvider(...$asking);
        SomcpAssistantChat::overrideProvider($model);
        SomcpChatbot::addMessage($idPagesChat, 'customer', 'And the returns?');
        $endless = $pagesChat !== null ? SomcpChatbot::answer($pagesChat) : [];
        if ($endless !== ['error' => 'failed'] || $model->getCallCount() !== SomcpChatbot::MAX_TOOL_ROUNDS + 1) {
            $mismatch[] = 'a model that keeps asking answers ' . json_encode($endless) . ' after ' . $model->getCallCount() . ' call(s)';
        }

        // The service off: only the handover, and the model is not told
        // of the pages.
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode([]), false, null, $idShopPages);
        $left = array_map(static function ($tool): string {
            return $tool->getName();
        }, SomcpChatbot::tools($idShopPages, $idLangPages));
        if ($left !== [SomcpChatbot::HANDOVER_TOOL]
            || strpos(SomcpChatbot::instructions($idShopPages, $idLangPages), SomcpChatbot::PAGE_TOOL) !== false) {
            $mismatch[] = 'with Shop pages and contact details off, the tools offered are ' . json_encode($left);
        }

        // The catalogue: its tool is offered with its service alone, finds
        // products as the search of the shop does, each with what the model
        // needs and nothing else, and answers nothing for a word too short
        // or an argument it does not have. Off, the tool does not exist.
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['products']), false, null, $idShopPages);
        $offered = array_map(static function ($tool): string {
            return $tool->getName();
        }, SomcpChatbot::tools($idShopPages, $idLangPages));
        if ($offered !== [SomcpChatbot::PRODUCTS_TOOL, SomcpChatbot::HANDOVER_TOOL]
            || strpos(SomcpChatbot::instructions($idShopPages, $idLangPages), SomcpChatbot::PRODUCTS_TOOL) === false) {
            $mismatch[] = 'with the catalogue alone, the tools offered are ' . json_encode($offered);
        }
        $anyName = (string) Db::getInstance()->getValue('SELECT pl.`name` FROM `' . _DB_PREFIX_ . 'product_lang` pl
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = pl.`id_product` AND ps.`id_shop` = pl.`id_shop`
            WHERE pl.`id_shop` = ' . (int) $idShopPages . ' AND pl.`id_lang` = ' . (int) $idLangPages . ' AND ps.`active` = 1 AND ps.`visibility` IN (\'both\', \'search\')
            ORDER BY pl.`id_product`');
        $word = (string) (preg_split('/\s+/', trim($anyName))[0] ?? '');
        $foundProducts = $run(SomcpChatbot::PRODUCTS_TOOL, ['query' => $word]);
        $first = (array) ($foundProducts['products'][0] ?? []);
        if ($word !== '' && (count((array) ($foundProducts['products'] ?? [])) < 1 || count($foundProducts['products']) > SomcpChatbot::PRODUCTS_MAX
            || array_keys($first) !== ['id_product', 'name', 'price', 'url', 'can_be_ordered', 'summary'] || strpos((string) $first['url'], 'http') !== 0)) {
            $mismatch[] = 'shop_products of "' . $word . '" answers ' . json_encode($foundProducts);
        }
        if (($got = $run(SomcpChatbot::PRODUCTS_TOOL, ['query' => 'a'])) !== ['products' => []]) {
            $mismatch[] = 'shop_products of one letter answers ' . json_encode($got);
        }
        if (($got = $run(SomcpChatbot::PRODUCTS_TOOL, ['query' => $word, 'id_shop' => 1])) !== ['error' => 'Unknown argument.']) {
            $mismatch[] = 'shop_products with an argument of its own making answers ' . json_encode($got);
        }
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['pages']), false, null, $idShopPages);
        if (($got = $run(SomcpChatbot::PRODUCTS_TOOL, ['query' => $word])) !== ['error' => 'Unknown tool.']) {
            $mismatch[] = 'shop_products with its service off answers ' . json_encode($got);
        }
        // The orders: a tool of the signed-in customer alone. A visitor is
        // offered none and gets none by asking; a customer reads his own
        // orders, newest first, never more than ORDERS_MAX, without an
        // address or a name; a reference that is somebody else's finds
        // nothing; and the model is told where to send a visitor.
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['orders']), false, null, $idShopPages);
        $asCustomer = static function (int $idCustomer, array $inputs) use ($toolCall, $idShopPages, $idLangPages): array {
            $done = SomcpChatbot::execute($toolCall(SomcpChatbot::ORDERS_TOOL, 'call_orders', $inputs),
                ['id_conversation' => 0, 'id_shop' => $idShopPages, 'id_lang' => $idLangPages, 'id_customer' => $idCustomer, 'session_hash' => '']);

            return isset($done['result']) ? (array) json_decode($done['result'], true) : $done;
        };
        $toolNames = static function (int $idCustomer) use ($idShopPages, $idLangPages): array {
            return array_map(static function ($tool): string {
                return $tool->getName();
            }, SomcpChatbot::tools($idShopPages, $idLangPages, $idCustomer));
        };
        $buyers = Db::getInstance()->executeS('SELECT `id_customer`, COUNT(*) AS `orders`, MAX(`reference`) AS `reference` FROM `' . _DB_PREFIX_ . 'orders`
            WHERE `id_shop` = ' . (int) $idShopPages . ' AND `id_customer` > 0 GROUP BY `id_customer` ORDER BY `id_customer`');
        $buyer = (array) ($buyers[0] ?? []);
        $visitorTold = SomcpChatbot::instructions($idShopPages, $idLangPages, 0);
        $links = SomcpChatbot::actionLinks($idLangPages);
        if ($toolNames(0) !== [SomcpChatbot::HANDOVER_TOOL] || $asCustomer(0, []) !== ['error' => 'Unknown tool.']
            || strpos($visitorTold, SomcpChatbot::ORDERS_TOOL) !== false || strpos($visitorTold, $links['sign_in']) === false || strpos($visitorTold, $links['create_account']) === false) {
            $mismatch[] = 'a visitor is offered ' . json_encode($toolNames(0)) . ' and my_orders answers him ' . json_encode($asCustomer(0, []));
        }
        if ($buyer !== []) {
            $idBuyer = (int) $buyer['id_customer'];
            $his = $asCustomer($idBuyer, []);
            $one = (array) ($his['orders'][0] ?? []);
            $told = SomcpChatbot::instructions($idShopPages, $idLangPages, $idBuyer);
            if ($toolNames($idBuyer) !== [SomcpChatbot::ORDERS_TOOL, SomcpChatbot::REQUESTS_TOOL, SomcpChatbot::HANDOVER_TOOL] || strpos($told, SomcpChatbot::ORDERS_TOOL) === false
                || strpos($told, $links['create_account']) !== false
                || count((array) ($his['orders'] ?? [])) !== min(SomcpChatbot::ORDERS_MAX, (int) $buyer['orders'])
                || array_keys($one) !== ['reference', 'date', 'state', 'total', 'products', 'carrier', 'tracking_number', 'tracking_url', 'url']
                || !is_array($one['products']) || strpos((string) $one['url'], 'http') !== 0) {
                $mismatch[] = 'my_orders of customer ' . $idBuyer . ' answers ' . json_encode($his);
            }
            $alone = $asCustomer($idBuyer, ['reference' => ' ' . Tools::strtolower((string) $buyer['reference']) . ' ']);
            if (count((array) ($alone['orders'] ?? [])) < 1 || $alone['orders'][0]['reference'] !== $buyer['reference']) {
                $mismatch[] = 'my_orders by reference answers ' . json_encode($alone);
            }
            // The reference of the order of another customer: not his, so not found.
            $other = (array) ($buyers[1] ?? []);
            if ($other !== [] && $asCustomer($idBuyer, ['reference' => (string) $other['reference']]) !== ['orders' => []]) {
                $mismatch[] = 'my_orders reads the order of another customer by its reference';
            }
            if (($got = $asCustomer($idBuyer, ['id_customer' => 1])) !== ['error' => 'Unknown argument.']) {
                $mismatch[] = 'my_orders with a customer of its own making answers ' . json_encode($got);
            }
            Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['pages']), false, null, $idShopPages);
            if (($got = $asCustomer($idBuyer, [])) !== ['error' => 'Unknown tool.'] || in_array(SomcpChatbot::ORDERS_TOOL, $toolNames($idBuyer), true)) {
                $mismatch[] = 'my_orders with its service off answers ' . json_encode($got);
            }
        }
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['pages']), false, null, $idShopPages);
        // The cart: read and changed by two tools of their own service. A
        // quantity is the one the cart must hold after: it puts a product
        // in, changes how many, takes it out with 0, and the answer is the
        // cart. What is no product, no whole number or too many is refused
        // and changes nothing; with the service off the tools do not exist.
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['cart']), false, null, $idShopPages);
        $cartWas = $context->cart;
        $cartOfTest = new Cart();
        $cartOfTest->id_lang = $idLangPages;
        $cartOfTest->id_currency = (int) $context->currency->id;
        $cartOfTest->id_shop = $idShopPages;
        $cartOfTest->id_shop_group = (int) $context->shop->id_shop_group;
        $context->cart = $cartOfTest;
        try {
            $offered = array_map(static function ($tool): string {
                return $tool->getName();
            }, SomcpChatbot::tools($idShopPages, $idLangPages));
            if ($offered !== [SomcpChatbot::CART_TOOL, SomcpChatbot::CART_CHANGE_TOOL, SomcpChatbot::HANDOVER_TOOL]) {
                $mismatch[] = 'with the cart alone, the tools offered are ' . json_encode($offered);
            }
            // A simple product in stock: no combination, nothing to type.
            $idSold = (int) Db::getInstance()->getValue('SELECT ps.`id_product` FROM `' . _DB_PREFIX_ . 'product_shop` ps
                INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = ps.`id_product`
                INNER JOIN `' . _DB_PREFIX_ . 'stock_available` sa ON sa.`id_product` = ps.`id_product` AND sa.`id_product_attribute` = 0
                WHERE ps.`id_shop` = ' . (int) $idShopPages . ' AND ps.`active` = 1 AND ps.`available_for_order` = 1 AND ps.`customizable` = 0 AND ps.`minimal_quantity` <= 1
                  AND ps.`cache_default_attribute` = 0 AND p.`cache_is_pack` = 0 AND p.`is_virtual` = 0 AND sa.`quantity` >= 3
                ORDER BY ps.`id_product`');
            if (($got = $run(SomcpChatbot::CART_TOOL, [])) !== ['products' => [], 'total_without_shipping' => $got['total_without_shipping'] ?? null] || !is_string($got['total_without_shipping'] ?? null)) {
                $mismatch[] = 'my_cart of an empty cart answers ' . json_encode($got);
            }
            if ($idSold > 0) {
                $put = $run(SomcpChatbot::CART_CHANGE_TOOL, ['id_product' => $idSold, 'quantity' => 2]);
                $line = (array) ($put['products'][0] ?? []);
                if (count((array) ($put['products'] ?? [])) !== 1 || array_keys($line) !== ['id_product', 'id_product_attribute', 'name', 'quantity', 'total']
                    || $line['id_product'] !== $idSold || $line['quantity'] !== 2 || !$cartOfTest->id) {
                    $mismatch[] = 'cart_change putting 2 of product ' . $idSold . ' answers ' . json_encode($put);
                }
                $less = $run(SomcpChatbot::CART_CHANGE_TOOL, ['id_product' => $idSold, 'quantity' => 1]);
                if ((int) ($less['products'][0]['quantity'] ?? 0) !== 1 || $run(SomcpChatbot::CART_TOOL, []) !== $less) {
                    $mismatch[] = 'cart_change down to 1 answers ' . json_encode($less);
                }
                foreach ([['id_product' => $idSold, 'quantity' => -1], ['id_product' => $idSold, 'quantity' => 'two'], ['id_product' => $idSold, 'quantity' => SomcpChatbot::CART_QUANTITY_MAX + 1],
                    ['id_product' => 99999999, 'quantity' => 1], ['id_product' => $idSold, 'quantity' => 1, 'id_cart' => 1]] as $bad) {
                    $refused = $run(SomcpChatbot::CART_CHANGE_TOOL, $bad);
                    if (!isset($refused['error']) || $run(SomcpChatbot::CART_TOOL, []) !== $less) {
                        $mismatch[] = 'cart_change with ' . json_encode($bad) . ' answers ' . json_encode($refused);
                    }
                }
                $out = $run(SomcpChatbot::CART_CHANGE_TOOL, ['id_product' => $idSold, 'quantity' => 0]);
                if (($out['products'] ?? null) !== []) {
                    $mismatch[] = 'cart_change to 0 answers ' . json_encode($out);
                }
            }
            Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['pages']), false, null, $idShopPages);
            if ($run(SomcpChatbot::CART_TOOL, []) !== ['error' => 'Unknown tool.'] || $run(SomcpChatbot::CART_CHANGE_TOOL, ['id_product' => $idSold, 'quantity' => 1]) !== ['error' => 'Unknown tool.']) {
                $mismatch[] = 'the tools of the cart answer with their service off';
            }
        } finally {
            $context->cart = $cartWas;
            if ($cartOfTest->id) {
                $cartOfTest->delete();
            }
        }
        Configuration::updateValue(SomcpChatbot::SERVICES_ON, (string) json_encode(['pages']), false, null, $idShopPages);
        // The cards kept with an answer come back as cards and nothing
        // else: a link that is none drops the card, a picture that is none
        // only the picture, and never more than CARDS_MAX.
        if ($idPagesChat > 0) {
            $card = ['id_product' => 7, 'id_product_attribute' => 3, 'name' => 'A mug', 'price' => '12,00 EUR', 'url' => 'https://shop.example/7-a-mug.html', 'image' => 'https://shop.example/7-home_default/a-mug.jpg', 'buy' => true, 'quantity' => 2];
            $kept = SomcpChatbot::addMessage($idPagesChat, 'chatbot', 'See the mug.', 0, 0, '', array_merge(
                [$card, ['id_product' => 8, 'name' => 'No link', 'price' => '', 'url' => 'javascript:alert(1)', 'image' => ''], ['url' => 'https://shop.example/9.html', 'image' => 'data:x', 'extra' => 'dropped', 'buy' => true, 'quantity' => -4, 'id_product_attribute' => -1]],
                array_fill(0, 5, $card)
            ));
            $read = SomcpChatbot::messages($idPagesChat, (int) ($kept['id_message'] ?? 0) - 1);
            $cards = (array) (end($read)['products'] ?? []);
            if (count($cards) !== SomcpChatbot::CARDS_MAX || $cards[0] !== $card
                || $cards[1] !== ['id_product' => 0, 'id_product_attribute' => 0, 'name' => '', 'price' => '', 'url' => 'https://shop.example/9.html', 'image' => '', 'buy' => false, 'quantity' => 1] || ($kept['products'] ?? null) !== $cards) {
                $mismatch[] = 'the cards of an answer read ' . json_encode($cards);
            }
            $plain = SomcpChatbot::addMessage($idPagesChat, 'customer', 'Thanks.');
            if (($plain['products'] ?? null) !== []) {
                $mismatch[] = 'a message without a card reads ' . json_encode($plain);
            }
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        SomcpAssistantChat::overrideProvider(null);
        if ($hiddenPage instanceof CMS && !$hiddenPage->active) {
            $hiddenPage->active = true;
            $hiddenPage->update();
        }
        if ($idPagesChat > 0) {
            Db::getInstance()->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $idPagesChat);
            Db::getInstance()->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $idPagesChat);
        }
        if ($idPagesAssistant > 0) {
            Db::getInstance()->delete('somcp_assistant_usage', '`id_assistant` = ' . (int) $idPagesAssistant);
            SomcpAssistant::delete($idPagesAssistant);
        }
        foreach ($pagesWas as $key => $value) {
            Configuration::deleteByName($key);
            if ($value !== false && $value !== null) {
                Configuration::updateValue($key, $value, false, null, $idShopPages);
            }
        }
    }
    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the shop pages and contact details): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the shop pages and contact details)');
    }
}

// The handover of the chatbot to Customer Service (#663): a visitor without
// an address is asked for one and nothing is written; with one, a thread of
// the contact of the page Chatbot, open, in the conversation's language and
// address, with one message holding the summary and every message; a logged
// customer is answered at the address of his account, whatever the model
// passes; a second handover adds the messages since to the same thread,
// whatever the contact form wrote there in between (#683), and opens it again;
// a handover the shop cannot save is an error. What the team answers in that thread comes back in the
// conversation once, private notes left out (#673), and the model reads it
// marked. For the hours the merchant chose, the team holds the conversation:
// told, it gets each message from the shop and the handover is not offered
// again; once it answered, the chatbot stays silent. A signed-in customer has
// one conversation per request, and one about the same thing as an earlier
// request goes to the thread of that one. What the test writes goes whatever
// happens.
if (method_exists('SomcpChatbot', 'transcript')) {
    ++$calls;
    $mismatch = [];
    $idShopHand = Somcp::currentShopId();
    $idLangHand = (int) $context->language->id;
    $handKeys = [SomcpChatbot::CONTACT, SomcpChatbot::ON, SomcpChatbot::ASSISTANT, SomcpAssistant::TOKEN_CAP,
        SomcpChatbot::TOKENS_CONVERSATION, SomcpChatbot::TOKENS_CUSTOMER, SomcpChatbot::TOKENS_SHOP];
    $handRows = 'SELECT `id_configuration`, `value` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` IN (\'' . implode('\', \'', array_map('pSQL', $handKeys)) . '\')';
    $handWas = array_column(Db::getInstance()->executeS($handRows, true, false) ?: [], 'value', 'id_configuration');
    $idHandAssistant = 0;
    $handChats = [];
    $handThreads = [];
    $hand = static function (array $conversation, array $inputs): array {
        $done = SomcpChatbot::execute(new NeuronAI\Tools\ToolCall(SomcpChatbot::HANDOVER_TOOL, 'call_hand', $inputs, null, true), $conversation);

        return isset($done['result']) ? (array) json_decode($done['result'], true) : $done;
    };
    $threadOf = static function (int $idConversation): int {
        return (int) Db::getInstance()->getValue('SELECT `id_customer_thread` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` = ' . $idConversation);
    };
    try {
        Configuration::updateValue(SomcpChatbot::CONTACT, '0', false, null, $idShopHand);
        $idVisitor = SomcpChatbot::startConversation($idShopHand, 0, str_repeat('7c', 32), $idLangHand);
        $handChats[] = $idVisitor;
        $visitor = SomcpChatbot::conversation($idVisitor);
        SomcpChatbot::addMessage($idVisitor, 'customer', 'My parcel never came.');
        SomcpChatbot::addMessage($idVisitor, 'chatbot', 'I will pass this to the team.');
        $before = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer_thread`');
        if ($visitor === null || ($got = $hand($visitor, ['summary' => 'Parcel not received.'])) !== ['error' => 'Ask the customer for an e-mail address first: the team answers there.']
            || (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer_thread`') !== $before) {
            $mismatch[] = 'a visitor without an address is handed over: ' . json_encode($got ?? null);
        }
        $got = $visitor !== null ? $hand($visitor, ['summary' => 'Parcel not received.', 'email' => 'visitor@example.com']) : [];
        $idThread = (int) ($got['id_customer_thread'] ?? 0);
        if ($idThread > 0) {
            $handThreads[] = $idThread;
        }
        $thread = new CustomerThread($idThread);
        if (($got['handed_over'] ?? false) !== true || !Validate::isLoadedObject($thread) || (int) $thread->id_contact !== 1
            || $thread->status !== 'open' || (int) $thread->id_lang !== $idLangHand || $thread->email !== 'visitor@example.com'
            || (int) $thread->id_customer !== 0 || $threadOf($idVisitor) !== $idThread) {
            $mismatch[] = 'a visitor with an address is handed over as ' . json_encode($got);
        }
        $written = Db::getInstance()->executeS('SELECT `message`, `id_employee` FROM `' . _DB_PREFIX_ . 'customer_message` WHERE `id_customer_thread` = ' . $idThread);
        $text = (string) ($written[0]['message'] ?? '');
        if (!is_array($written) || count($written) !== 1 || strpos($text, "Parcel not received.\n\n") !== 0
            || strpos($text, 'My parcel never came.') === false || strpos($text, 'I will pass this to the team.') === false) {
            $mismatch[] = 'the message of the handover is ' . json_encode($written);
        }

        // Handed over again: one message more in the same thread, with only
        // what was said since, and the thread open again. The first handover
        // is moved a minute back, as a second one never comes in the same second.
        $thread->status = 'closed';
        $thread->update();
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'customer_message` SET `date_add` = DATE_SUB(`date_add`, INTERVAL 1 MINUTE) WHERE `id_customer_thread` = ' . $idThread);
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'somcp_chatbot_message` SET `date_add` = DATE_SUB(`date_add`, INTERVAL 2 MINUTE) WHERE `id_conversation` = ' . $idVisitor);
        SomcpChatbot::addMessage($idVisitor, 'customer', 'Any news?');
        // The customer also writes through the contact form, which adds to
        // the same thread, after what he said in the chat.
        $form = new CustomerMessage();
        $form->id_customer_thread = $idThread;
        $form->id_employee = 0;
        $form->message = 'Written in the contact form.';
        $form->private = false;
        $form->add();
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'customer_message` SET `date_add` = DATE_ADD(`date_add`, INTERVAL 1 SECOND) WHERE `id_customer_message` = ' . (int) $form->id);
        $again = $hand($visitor, ['summary' => 'Asks again.', 'email' => 'visitor@example.com']);
        $written = Db::getInstance()->executeS('SELECT `message` FROM `' . _DB_PREFIX_ . 'customer_message` WHERE `id_customer_thread` = ' . $idThread . ' ORDER BY `id_customer_message`');
        $last = (string) ($written[2]['message'] ?? '');
        $thread = new CustomerThread($idThread);
        if (($again['id_customer_thread'] ?? 0) !== $idThread || !is_array($written) || count($written) !== 3 || $thread->status !== 'open'
            || strpos($last, "Asks again.\n\n") !== 0 || strpos($last, 'Any news?') === false || strpos($last, 'My parcel never came.') !== false) {
            $mismatch[] = 'a second handover answers ' . json_encode($again) . ' and writes ' . json_encode($written);
        }

        // The team answers in Customer Service: its answer is copied once,
        // as plain text with its date, and the private note stays there.
        $teamIds = [];
        foreach (['It ships tomorrow, size < 40 & free.' => false, 'He already asked twice.' => true] as $reply => $private) {
            $answer = new CustomerMessage();
            $answer->id_customer_thread = $idThread;
            $answer->id_employee = 1;
            $answer->message = $reply;
            $answer->private = $private;
            $answer->add();
            $teamIds[] = (int) $answer->id;
        }
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'customer_message` SET `date_add` = \'2026-01-02 03:04:05\' WHERE `id_customer_message` = ' . $teamIds[0]);
        $datedWas = (string) Db::getInstance()->getValue('SELECT `date_upd` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` = ' . $idVisitor, false);
        $copied = [SomcpChatbot::merchantAnswers($visitor), SomcpChatbot::merchantAnswers($visitor)];
        $team = Db::getInstance()->executeS('SELECT `content`, `tokens`, `id_customer_message`, `date_add` FROM `' . _DB_PREFIX_
            . 'somcp_chatbot_message` WHERE `role` = \'merchant\' AND `id_conversation` = ' . $idVisitor, true, false);
        $team = is_array($team) ? $team : [];
        if ($copied !== [1, 0] || count($team) !== 1 || $team[0]['content'] !== 'It ships tomorrow, size < 40 & free.' || (int) $team[0]['tokens'] !== 0
            || (int) $team[0]['id_customer_message'] !== $teamIds[0] || $team[0]['date_add'] !== '2026-01-02 03:04:05') {
            $mismatch[] = 'the answer of the team is copied as ' . json_encode([$copied, $team]);
        }
        if ((string) Db::getInstance()->getValue('SELECT `date_upd` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` = ' . $idVisitor, false) !== $datedWas) {
            $mismatch[] = 'an older answer of the team changes the date of the conversation';
        }
        $read = SomcpChatbot::messages($idVisitor, 0);
        $read = end($read);
        if (($read['role'] ?? '') !== 'merchant' || ($read['content'] ?? '') !== 'It ships tomorrow, size < 40 & free.') {
            $mismatch[] = 'the bubble reads the answer of the team as ' . json_encode($read);
        }
        if (strpos(SomcpChatbot::transcript($visitor, 'x'), 'It ships tomorrow') === false) {
            $mismatch[] = 'the transcript leaves the answer of the team out';
        }

        // The model reads it on the side of the shop, marked as the team's.
        $idHandAssistant = SomcpAssistant::save(0, [
            'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
            'model' => 'claude-shop-test', 'role' => '', 'active' => true,
        ]);
        Configuration::updateValue(SomcpChatbot::ON, '1', false, null, $idShopHand);
        Configuration::updateValue(SomcpChatbot::ASSISTANT, (string) $idHandAssistant, false, null, $idShopHand);
        foreach ($handKeys as $key) {
            if (!in_array($key, [SomcpChatbot::ON, SomcpChatbot::ASSISTANT], true)) {
                Configuration::updateValue($key, '0', false, null, $idShopHand);
            }
        }
        $handModel = new NeuronAI\Testing\FakeAIProvider(new NeuronAI\Chat\Messages\AssistantMessage('You are welcome.'));
        SomcpAssistantChat::overrideProvider($handModel);
        SomcpChatbot::addMessage($idVisitor, 'customer', 'Thank you.');
        $answered = SomcpChatbot::answer($visitor);
        $sent = $handModel->getRecorded()[0]->messages ?? [];
        $marked = array_filter($sent, static function ($message): bool {
            return $message instanceof NeuronAI\Chat\Messages\AssistantMessage
                && strpos((string) $message->getContent(), '[Team] It ships tomorrow') === 0;
        });
        if (($answered['answer']['content'] ?? '') !== 'You are welcome.' || count($marked) !== 1) {
            $mismatch[] = 'the model read the answer of the team as ' . json_encode([$answered, array_map(static function ($message): string {
                return get_class($message) . ': ' . $message->getContent();
            }, $sent)]);
        }

        // The handover asked by the model itself, in a turn of the chatbot:
        // the third one, dated after the second by moving that one back. The
        // hours the team keeps a conversation are over, or the tool would not
        // be offered.
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` SET `date_handover` = NULL WHERE `id_conversation` = ' . $idVisitor);
        if (SomcpChatbot::relay($visitor) !== '') {
            $mismatch[] = 'a conversation told to the team long ago is still held as ' . json_encode(SomcpChatbot::relay($visitor));
        }
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'customer_message` SET `date_add` = DATE_SUB(`date_add`, INTERVAL 1 MINUTE) WHERE `id_customer_thread` = ' . $idThread);
        $handModel = new NeuronAI\Testing\FakeAIProvider(
            new NeuronAI\Chat\Messages\ToolCallMessage(null, [new NeuronAI\Tools\ToolCall(
                SomcpChatbot::HANDOVER_TOOL,
                'call_turn',
                ['summary' => 'Wants a call.', 'email' => 'visitor@example.com'],
                null,
                true
            )]),
            new NeuronAI\Chat\Messages\AssistantMessage('The team has your message.')
        );
        SomcpAssistantChat::overrideProvider($handModel);
        SomcpChatbot::addMessage($idVisitor, 'customer', 'Please call me back.');
        $answered = SomcpChatbot::answer($visitor);
        $turn = (string) Db::getInstance()->getValue('SELECT `message` FROM `' . _DB_PREFIX_ . 'customer_message` WHERE `id_customer_thread` = ' . $idThread . ' ORDER BY `id_customer_message` DESC', false);
        if (($answered['answer']['content'] ?? '') !== 'The team has your message.' || strpos($turn, "Wants a call.\n\n") !== 0
            || strpos($turn, 'Please call me back.') === false) {
            $mismatch[] = 'a model handing over answers ' . json_encode($answered) . ' and writes ' . json_encode($turn);
        }

        // Who holds the conversation. Just told, the team gets each message
        // from the shop itself and the chatbot still answers, without the
        // tool it would promise to use again.
        $names = static function (array $tools): array {
            return array_map(static function ($tool): string {
                return $tool->getName();
            }, $tools);
        };
        if (SomcpChatbot::relay($visitor) !== SomcpChatbot::RELAY_TOLD
            || in_array(SomcpChatbot::HANDOVER_TOOL, $names(SomcpChatbot::tools($idShopHand, $idLangHand, 0, true)), true)
            || !in_array(SomcpChatbot::HANDOVER_TOOL, $names(SomcpChatbot::tools($idShopHand, $idLangHand)), true)
            || strpos(SomcpChatbot::instructions($idShopHand, $idLangHand, 0, true), SomcpChatbot::HANDOVER_TOOL) !== false) {
            $mismatch[] = 'a conversation just handed over is held as ' . json_encode(SomcpChatbot::relay($visitor)) . ', or still offers the handover';
        }
        $passed = SomcpChatbot::forward($visitor, 'Any news <b>?');
        $last = Db::getInstance()->getRow('SELECT `id_customer_message`, `message`, `id_employee` FROM `' . _DB_PREFIX_ . 'customer_message` WHERE `id_customer_thread` = '
            . $idThread . ' ORDER BY `id_customer_message` DESC', false);
        $reopened = new CustomerThread($idThread);
        if (!$passed || !is_array($last) || strpos((string) $last['message'], 'Any news') !== 0 || (int) $last['id_employee'] !== 0 || $reopened->status !== 'open'
            || (int) Db::getInstance()->getValue('SELECT `id_handover_message` FROM `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` WHERE `id_conversation` = ' . $idVisitor, false) !== (int) ($last['id_customer_message'] ?? 0)) {
            $mismatch[] = 'a message of the customer reaches the thread as ' . json_encode([$passed, $last, $reopened->status]);
        }
        // The team answers: the chatbot stays silent, unless the message
        // could not be written in the thread.
        $now = new CustomerMessage();
        $now->id_customer_thread = $idThread;
        $now->id_employee = 1;
        $now->message = 'We call you today.';
        $now->private = false;
        $now->add();
        SomcpChatbot::merchantAnswers($visitor);
        SomcpChatbot::addMessage($idVisitor, 'customer', 'Thank you, at what time?');
        $handModel = new NeuronAI\Testing\FakeAIProvider(new NeuronAI\Chat\Messages\AssistantMessage('Around noon.'));
        SomcpAssistantChat::overrideProvider($handModel);
        $silent = SomcpChatbot::answer($visitor);
        if (SomcpChatbot::relay($visitor) !== SomcpChatbot::RELAY_TEAM || $silent !== ['team' => true] || $handModel->getRecorded() !== []) {
            $mismatch[] = 'with an answer of the team the chatbot answers ' . json_encode([SomcpChatbot::relay($visitor), $silent]);
        }
        $alone = SomcpChatbot::answer($visitor, true);
        if (($alone['answer']['content'] ?? '') !== 'Around noon.') {
            $mismatch[] = 'left alone with the customer the chatbot answers ' . json_encode($alone);
        }
        // The hours are over: the chatbot has the conversation again.
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'somcp_chatbot_message` SET `date_add` = DATE_SUB(`date_add`, INTERVAL '
            . (SomcpChatbot::RELAY_DEFAULT + 1) . ' HOUR) WHERE `role` = \'merchant\' AND `id_conversation` = ' . $idVisitor);
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'somcp_chatbot_conversation` SET `date_handover` = DATE_SUB(`date_handover`, INTERVAL '
            . (SomcpChatbot::RELAY_DEFAULT + 1) . ' HOUR) WHERE `id_conversation` = ' . $idVisitor);
        if (SomcpChatbot::relay($visitor) !== '') {
            $mismatch[] = 'once the hours are over the conversation is still held as ' . json_encode(SomcpChatbot::relay($visitor));
        }

        // Of another shop, or never handed over: nothing is copied.
        $idAlone = SomcpChatbot::startConversation($idShopHand, 0, str_repeat('8d', 32), $idLangHand);
        $handChats[] = $idAlone;
        $alone = SomcpChatbot::conversation($idAlone);
        if ($alone === null || SomcpChatbot::merchantAnswers($alone) !== 0) {
            $mismatch[] = 'a conversation never handed over gets an answer of the team';
        }
        Db::getInstance()->update('somcp_chatbot_conversation', ['id_customer_thread' => $idThread], '`id_conversation` = ' . $idAlone);
        if ($alone !== null && SomcpChatbot::merchantAnswers(['id_shop' => $idShopHand + 1000] + $alone) !== 0) {
            $mismatch[] = 'a conversation gets the answer of a thread of another shop';
        }

        // A thread PrestaShop refuses to save, here for its language: the
        // model is told, and nothing is written.
        $idLost = SomcpChatbot::startConversation($idShopHand, 0, str_repeat('9e', 32), $idLangHand);
        $handChats[] = $idLost;
        $lost = SomcpChatbot::conversation($idLost);
        $before = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer_thread`', false);
        $got = $lost !== null ? $hand(['id_lang' => -1] + $lost, ['summary' => 'Needs help.', 'email' => 'visitor@example.com']) : [];
        if ($got !== ['error' => 'Customer Service could not be reached. Give the customer the link of the contact page.'] || $threadOf($idLost) !== 0
            || (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer_thread`', false) !== $before) {
            $mismatch[] = 'a handover that cannot be saved answers ' . json_encode($got);
        }

        // A logged customer gets his own address, not the one the model gives.
        $idCustomerHand = (int) Db::getInstance()->getValue('SELECT MIN(`id_customer`) FROM `' . _DB_PREFIX_ . 'customer` WHERE `deleted` = 0');
        $owner = new Customer($idCustomerHand);
        $idLogged = SomcpChatbot::startConversation($idShopHand, $idCustomerHand, '', $idLangHand);
        $handChats[] = $idLogged;
        $logged = SomcpChatbot::conversation($idLogged);
        SomcpChatbot::addMessage($idLogged, 'customer', 'I want to talk to someone.');
        $got = $logged !== null ? $hand($logged, ['summary' => 'Wants a person.', 'email' => 'other@example.com']) : [];
        if ((int) ($got['id_customer_thread'] ?? 0) > 0) {
            $handThreads[] = (int) $got['id_customer_thread'];
        }
        $loggedThread = new CustomerThread((int) ($got['id_customer_thread'] ?? 0));
        if (!Validate::isLoadedObject($loggedThread) || $loggedThread->email !== $owner->email || (int) $loggedThread->id_customer !== $idCustomerHand) {
            $mismatch[] = 'a logged customer is handed over as ' . json_encode($got) . ' to ' . (string) $loggedThread->email;
        }
        if (($got = $hand($logged ?? $visitor, ['summary' => ''])) !== ['error' => 'Write a summary of 1 to ' . SomcpChatbot::SUMMARY_MAX . ' characters.']) {
            $mismatch[] = 'an empty summary answers ' . json_encode($got);
        }

        // His requests: one conversation each, found by its number when it
        // is his, and a new one only once he wrote in the last.
        $mine = array_column(SomcpChatbot::requests($idShopHand, $idCustomerHand), null, 'id_conversation');
        if (($mine[$idLogged]['subject'] ?? '') !== 'Wants a person.' || ($mine[$idLogged]['state'] ?? '') !== 'sent' || SomcpChatbot::requests($idShopHand, 0) !== []) {
            $mismatch[] = 'the requests of a customer are listed as ' . json_encode($mine[$idLogged] ?? null);
        }
        $idSecond = SomcpChatbot::newRequest($idShopHand, $idCustomerHand, $idLangHand);
        $handChats[] = $idSecond;
        if ($idSecond <= 0 || $idSecond === $idLogged || SomcpChatbot::newRequest($idShopHand, $idCustomerHand, $idLangHand) !== $idSecond
            || SomcpChatbot::newRequest($idShopHand, 0, $idLangHand) !== 0) {
            $mismatch[] = 'a new request is the conversation ' . $idSecond . ' beside ' . $idLogged;
        }
        if (SomcpChatbot::conversationOf($idShopHand, $idCustomerHand, '', $idLogged) !== $idLogged
            || SomcpChatbot::conversationOf($idShopHand, $idCustomerHand, '', $idVisitor) === $idVisitor
            || SomcpChatbot::conversationOf($idShopHand, 0, str_repeat('7c', 32), $idLogged) === $idLogged) {
            $mismatch[] = 'a request is opened by a number that is not the customer\'s';
        }

        // The same thing as an earlier request: it goes to that thread, and
        // only what the team writes from then on comes back in it.
        $earlier = new CustomerMessage();
        $earlier->id_customer_thread = (int) $loggedThread->id;
        $earlier->id_employee = 1;
        $earlier->message = 'We look into it.';
        $earlier->private = false;
        $earlier->add();
        SomcpChatbot::addMessage($idSecond, 'customer', 'Still nothing about my parcel.');
        $second = SomcpChatbot::conversation($idSecond);
        $threads = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer_thread`', false);
        $asked = new NeuronAI\Tools\ToolCall(SomcpChatbot::REQUESTS_TOOL, 'call_requests', [], null, true);
        $known = $second !== null ? SomcpChatbot::execute($asked, $second) : [];
        $known = array_column((array) (json_decode((string) ($known['result'] ?? ''), true)['requests'] ?? []), 'subject', 'request');
        if (($known[$idLogged] ?? '') !== 'Wants a person.' || isset($known[$idSecond])
            || !in_array(SomcpChatbot::REQUESTS_TOOL, $names(SomcpChatbot::tools($idShopHand, $idLangHand, $idCustomerHand)), true)
            || in_array(SomcpChatbot::REQUESTS_TOOL, $names(SomcpChatbot::tools($idShopHand, $idLangHand)), true)) {
            $mismatch[] = 'the model reads the earlier requests as ' . json_encode($known);
        }
        $got = $second !== null ? $hand($second, ['summary' => 'Same parcel.', 'request' => $idLogged]) : [];
        if ((int) ($got['id_customer_thread'] ?? 0) !== (int) $loggedThread->id || (int) ($got['added_to_request'] ?? 0) !== $idLogged
            || (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer_thread`', false) !== $threads) {
            $mismatch[] = 'a request about the same thing is handed over as ' . json_encode($got);
        }
        $after = new CustomerMessage();
        $after->id_customer_thread = (int) $loggedThread->id;
        $after->id_employee = 1;
        $after->message = 'It left this morning.';
        $after->private = false;
        $after->add();
        $copied = $second !== null ? SomcpChatbot::merchantAnswers($second) : -1;
        $read = SomcpChatbot::messages($idSecond, 0);
        $read = end($read);
        if ($copied !== 1 || ($read['content'] ?? '') !== 'It left this morning.') {
            $mismatch[] = 'a request added to an earlier thread reads ' . $copied . ' answer(s) of the team, the last ' . json_encode($read);
        }
        // A number that is not his makes a thread of its own.
        $idThird = SomcpChatbot::newRequest($idShopHand, $idCustomerHand, $idLangHand);
        $handChats[] = $idThird;
        SomcpChatbot::addMessage($idThird, 'customer', 'Another question.');
        $third = SomcpChatbot::conversation($idThird);
        $got = $third !== null ? $hand($third, ['summary' => 'Something else.', 'request' => $idVisitor]) : [];
        if ((int) ($got['id_customer_thread'] ?? 0) > 0) {
            $handThreads[] = (int) $got['id_customer_thread'];
        }
        if ((int) ($got['id_customer_thread'] ?? 0) <= 0 || (int) ($got['id_customer_thread'] ?? 0) === $idThread || isset($got['added_to_request'])) {
            $mismatch[] = 'a request joined to the number of somebody else is handed over as ' . json_encode($got);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        SomcpAssistantChat::overrideProvider(null);
        foreach ($handThreads as $idThread) {
            Db::getInstance()->delete('customer_message', '`id_customer_thread` = ' . (int) $idThread);
            Db::getInstance()->delete('customer_thread', '`id_customer_thread` = ' . (int) $idThread);
        }
        foreach ($handChats as $idChat) {
            Db::getInstance()->delete('somcp_chatbot_message', '`id_conversation` = ' . (int) $idChat);
            Db::getInstance()->delete('somcp_chatbot_conversation', '`id_conversation` = ' . (int) $idChat);
        }
        if ($idHandAssistant > 0) {
            Db::getInstance()->delete('somcp_assistant_usage', '`id_assistant` = ' . (int) $idHandAssistant);
            SomcpAssistant::delete($idHandAssistant);
        }
        // The rows as they were, whichever shop each belongs to: those the
        // test added go, the others get their value back.
        foreach (Db::getInstance()->executeS($handRows, true, false) ?: [] as $row) {
            $idRow = (int) $row['id_configuration'];
            if (!array_key_exists($idRow, $handWas)) {
                Db::getInstance()->delete('configuration', '`id_configuration` = ' . $idRow);
            } elseif ($handWas[$idRow] !== $row['value']) {
                Db::getInstance()->update('configuration', ['value' => pSQL((string) $handWas[$idRow], true)], '`id_configuration` = ' . $idRow);
            }
        }
        Configuration::resetStaticCache();
    }
    if ($mismatch !== []) {
        $failures[] = 'SomcpChatbot (the handover to Customer Service): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpChatbot (the handover to Customer Service)');
    }
}

// The instructions of the built-in assistant are saved HTML-allowed, which
// stores a typed & as an entity: the form, the settings tool and the model
// read them back as typed, and saving what the form shows changes nothing.
if (method_exists('SomcpAssistant', 'typedText')) {
    ++$calls;
    $mismatch = [];
    $keptInstructions = Configuration::get(SomcpAssistant::INSTRUCTIONS);
    $typed = 'Answer in "short" sentences & stay polite.';
    try {
        SomcpAssistant::saveSetting(SomcpAssistant::INSTRUCTIONS, $typed);
        $read = SomcpAssistant::editedSettings()['instructions'];
        if ($read !== $typed) {
            $mismatch[] = 'saved ' . json_encode($typed) . ', the form reads ' . json_encode($read);
        }
        SomcpAssistant::saveSetting(SomcpAssistant::INSTRUCTIONS, $read);
        $again = SomcpAssistant::editedSettings()['instructions'];
        if ($again !== $typed) {
            $mismatch[] = 'saved again as the form shows it, read ' . json_encode($again);
        }
    } catch (Throwable $e) {
        $mismatch[] = get_class($e) . ' - ' . $e->getMessage();
    } finally {
        Configuration::deleteByName(SomcpAssistant::INSTRUCTIONS);
        if ($keptInstructions !== false && $keptInstructions !== null) {
            Configuration::updateValue(SomcpAssistant::INSTRUCTIONS, SomcpAssistant::typedText($keptInstructions), true);
        }
    }

    if ($mismatch !== []) {
        $failures[] = 'SomcpAssistant (the instructions for the shop, read as typed): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpAssistant (the instructions for the shop, read as typed)');
    }
}

// The visits sent by assistants (#629): the demo data holds none but one
// landing on the module's own page, so one connection of the shop gets three
// origins dated now - ChatGPT by its referrer on a product page, Perplexity
// by the utm_source of a link with no referrer, ChatGPT again on the
// authorization page of the module, which is left out - and the rows go
// whatever happens. A guest of the customer of the first order then visits
// from ChatGPT two days before that order, before the period asked: the order
// is counted (#637), the visit is not.
$getAiReferrals = $registry->get('somcp_get_ai_referrals');
if ($getAiReferrals !== null) {
    ++$calls;
    $db = Db::getInstance();
    $idShopRun = (int) $context->shop->id;
    $now = date('Y-m-d H:i:s');
    $host = Tools::getHttpHost(false, false);
    $idConnection = 0;
    $idEarlier = 0;
    $idGuestRun = 0;
    $result = [];
    $firstOrder = $db->getRow('SELECT `id_order`, `id_customer`, `date_add` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_shop` = ' . $idShopRun . ' AND `id_customer` > 0 ORDER BY `id_order` ASC');
    try {
        $db->insert('connections', [
            'id_shop_group' => (int) Shop::getGroupFromShop($idShopRun),
            'id_shop' => $idShopRun,
            'id_guest' => 0,
            'id_page' => 1,
            'date_add' => $now,
            'http_referer' => '',
        ]);
        $idConnection = (int) $db->Insert_ID();
        foreach ([
            ['https://chatgpt.com/', $host . '/3-clothes'],
            ['', $host . '/3-clothes?utm_source=perplexity.ai'],
            ['https://chatgpt.com/', $host . '/module/somcp/authorize?client_id=x'],
        ] as [$referer, $uri]) {
            $db->insert('connections_source', [
                'id_connections' => $idConnection,
                'http_referer' => pSQL($referer),
                'request_uri' => pSQL($uri),
                'keywords' => '',
                'date_add' => $now,
            ]);
        }
        $today = date('Y-m-d');
        $dateFromRun = $today;
        if (is_array($firstOrder)) {
            $guestRun = new Guest();
            $guestRun->id_customer = (int) $firstOrder['id_customer'];
            $guestRun->add();
            $idGuestRun = (int) $guestRun->id;
            $earlier = date('Y-m-d H:i:s', strtotime((string) $firstOrder['date_add']) - 2 * 86400);
            $db->insert('connections', [
                'id_shop_group' => (int) Shop::getGroupFromShop($idShopRun),
                'id_shop' => $idShopRun,
                'id_guest' => $idGuestRun,
                'id_page' => 1,
                'date_add' => $earlier,
                'http_referer' => '',
            ]);
            $idEarlier = (int) $db->Insert_ID();
            $db->insert('connections_source', [
                'id_connections' => $idEarlier,
                'http_referer' => 'https://chatgpt.com/',
                'request_uri' => pSQL($host . '/3-clothes'),
                'keywords' => '',
                'date_add' => $earlier,
            ]);
            $dateFromRun = min($today, substr((string) $firstOrder['date_add'], 0, 10));
        }
        $arguments = ['date_from' => $dateFromRun, 'date_to' => $today];
        $result = $getAiReferrals->call($arguments, [
            'id_shop' => $idShopRun,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $getAiReferrals->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    } finally {
        foreach ([$idConnection, $idEarlier] as $idRow) {
            if ($idRow > 0) {
                $db->delete('connections_source', '`id_connections` = ' . $idRow);
                $db->delete('connections', '`id_connections` = ' . $idRow);
            }
        }
        if ($idGuestRun > 0) {
            $db->delete('guest', '`id_guest` = ' . $idGuestRun);
        }
    }
    $read = json_decode(SomcpTool::resultText($result), true);
    $byName = [];
    foreach (is_array($read) ? (array) ($read['assistants'] ?? []) : [] as $assistant) {
        $byName[(string) ($assistant['name'] ?? '')] = $assistant;
    }
    $mismatch = [];
    if (!SomcpStats::statsdataActive()) {
        if (!is_array($read) || ($read['recording'] ?? null) !== false || !isset($read['note'])) {
            $mismatch[] = 'recording false with its note while statsdata is off';
        }
    } else {
        if (($byName['ChatGPT']['visits'] ?? null) !== 1 || ($byName['ChatGPT']['by_match']['referrer'] ?? null) !== 1) {
            $mismatch[] = 'ChatGPT 1 by referrer, the module page left out';
        }
        if (($byName['ChatGPT']['landing_pages'][0]['path'] ?? null) !== '/3-clothes') {
            $mismatch[] = 'the landing page of ChatGPT';
        }
        if (($byName['Perplexity']['visits'] ?? null) !== 1 || ($byName['Perplexity']['by_match']['utm_source'] ?? null) !== 1) {
            $mismatch[] = 'Perplexity 1 by utm_source';
        }
        if (($byName['Gemini']['visits'] ?? null) !== 0) {
            $mismatch[] = 'Gemini 0';
        }
        if (is_array($firstOrder)) {
            $credited = array_map(static function ($order): int {
                return (int) ($order['id_order'] ?? 0);
            }, (array) ($byName['ChatGPT']['orders'] ?? []));
            if (!in_array((int) $firstOrder['id_order'], $credited, true) && (int) ($byName['ChatGPT']['orders_count'] ?? 0) <= 10) {
                $mismatch[] = 'the first order credited to ChatGPT, its visit dated before date_from';
            }
        }
    }
    if (!empty($result['isError']) || $mismatch !== []) {
        $failures[] = 'somcp_get_ai_referrals (visits written for the test): ' . implode(', ', $mismatch) . ' - ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_ai_referrals (visits written for the test)');
    }
}

// The credit slip options read (#605), against the setting of the shop as
// the core reads it, in every language: the demo data stores no prefix, so
// a fixed text in the JSON scenario would prove nothing.
$getCreditSlips = $registry->get('somcp_get_credit_slip_settings');
if ($getCreditSlips !== null) {
    ++$calls;
    $idShopRun = (int) $context->shop->id;
    $idGroupRun = (int) Shop::getGroupFromShop($idShopRun);
    $arguments = [];
    $result = $getCreditSlips->call($arguments, [
        'id_shop' => $idShopRun,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $getCreditSlips->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ]);
    $read = json_decode(SomcpTool::resultText($result), true);
    $mismatch = [];
    foreach (Language::getLanguages(true, $idShopRun) as $language) {
        $iso = Tools::strtolower((string) $language['iso_code']);
        $stored = (string) Configuration::get('PS_CREDIT_SLIP_PREFIX', (int) $language['id_lang'], $idGroupRun, $idShopRun);
        if (!is_array($read) || ($read['credit_slip_prefix'][$iso] ?? null) !== $stored) {
            $mismatch[] = 'credit_slip_prefix.' . $iso;
        }
    }
    if (!empty($result['isError']) || $mismatch !== []) {
        $failures[] = 'somcp_get_credit_slip_settings (against the setting of the shop): ' . implode(', ', $mismatch) . ' - ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_credit_slip_settings (against the setting of the shop)');
    }
}

// The credit slip options changed (#607): the JSON scenario cannot give a
// read back nor put a text back, so the read is given back whole, the prefix
// of the default language is written and read again, and the prefix read
// first is written back in a finally (the demo shops store none).
$getCreditSlipOptions = $registry->get('somcp_get_credit_slip_settings');
$updateCreditSlipOptions = $registry->get('somcp_update_credit_slip_settings');
if ($getCreditSlipOptions !== null && $updateCreditSlipOptions !== null) {
    $slipCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = $tool->call($arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $slipRead] = $slipCall($getCreditSlipOptions, []);
    $slipIso = (string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT'));
    $demoPrefix = (string) ($slipRead['credit_slip_prefix'][$slipIso] ?? '');
    try {
        $calls += 3;
        [$result, $same] = $slipCall($updateCreditSlipOptions, $slipRead);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_credit_slip_settings (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_credit_slip_settings (the read given back, nothing written)');
        }
        [$result, $written] = $slipCall($updateCreditSlipOptions, ['languages' => [$slipIso], 'credit_slip_prefix' => [$slipIso => '#CS']]);
        [, $readBack] = $slipCall($getCreditSlipOptions, ['languages' => [$slipIso]]);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['settings']['credit_slip_prefix'][$slipIso] ?? null) !== '#CS'
            || ($readBack['credit_slip_prefix'][$slipIso] ?? null) !== '#CS') {
            $failures[] = 'somcp_update_credit_slip_settings (the prefix of the default language): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_credit_slip_settings (the prefix of the default language, written and read back)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_credit_slip_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $slipCall($updateCreditSlipOptions, ['languages' => [$slipIso], 'credit_slip_prefix' => [$slipIso => $demoPrefix]]);
    }
}

// The delivery slip options read (#606), against the settings of the shop
// as the core reads them, and the next number as Order::setDeliveryNumber()
// works it out: it depends on the slips already issued, which differ
// between releases, so no JSON scenario can hold it.
$getDeliverySlips = $registry->get('somcp_get_delivery_slip_settings');
if ($getDeliverySlips !== null) {
    ++$calls;
    $idShopRun = (int) $context->shop->id;
    $idGroupRun = (int) Shop::getGroupFromShop($idShopRun);
    $arguments = [];
    $result = $getDeliverySlips->call($arguments, [
        'id_shop' => $idShopRun,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $getDeliverySlips->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ]);
    $read = json_decode(SomcpTool::resultText($result), true);
    $deliveryNumber = (int) Configuration::get('PS_DELIVERY_NUMBER', null, $idGroupRun, $idShopRun);
    $expected = [
        'delivery_number' => $deliveryNumber,
        'next_delivery_number' => $deliveryNumber > 0
            ? $deliveryNumber
            : (int) Db::getInstance()->getValue('SELECT MAX(`delivery_number`) FROM `' . _DB_PREFIX_ . 'order_invoice`') + 1,
        'product_images' => (bool) Configuration::get('PS_PDF_IMG_DELIVERY', null, $idGroupRun, $idShopRun),
    ];
    $mismatch = [];
    foreach ($expected as $field => $value) {
        if (!is_array($read) || !array_key_exists($field, $read) || $read[$field] !== $value) {
            $mismatch[] = $field;
        }
    }
    foreach (Language::getLanguages(true, $idShopRun) as $language) {
        $iso = Tools::strtolower((string) $language['iso_code']);
        $stored = (string) Configuration::get('PS_DELIVERY_PREFIX', (int) $language['id_lang'], $idGroupRun, $idShopRun);
        if (!is_array($read) || ($read['delivery_prefix'][$iso] ?? null) !== $stored) {
            $mismatch[] = 'delivery_prefix.' . $iso;
        }
    }
    if (!empty($result['isError']) || $mismatch !== []) {
        $failures[] = 'somcp_get_delivery_slip_settings (against the settings of the shop): ' . implode(', ', $mismatch) . ' - ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_delivery_slip_settings (against the settings of the shop)');
    }
}

// The delivery slip options changed (#608): the JSON scenario cannot give a
// read back nor put a value back, so the read is given back whole, Enable
// product image is turned to the opposite of the read and read again, and
// the value read first is written back in a finally.
$getDeliverySlipOptions = $registry->get('somcp_get_delivery_slip_settings');
$updateDeliverySlipOptions = $registry->get('somcp_update_delivery_slip_settings');
if ($getDeliverySlipOptions !== null && $updateDeliverySlipOptions !== null) {
    $deliveryCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = $tool->call($arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $deliveryRead] = $deliveryCall($getDeliverySlipOptions, []);
    $demoImages = (bool) ($deliveryRead['product_images'] ?? false);
    try {
        $calls += 3;
        [$result, $same] = $deliveryCall($updateDeliverySlipOptions, $deliveryRead);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_delivery_slip_settings (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_delivery_slip_settings (the read given back, nothing written)');
        }
        [$result, $written] = $deliveryCall($updateDeliverySlipOptions, ['product_images' => !$demoImages]);
        [, $readBack] = $deliveryCall($getDeliverySlipOptions, []);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['settings']['product_images'] ?? null) !== !$demoImages
            || ($readBack['product_images'] ?? null) !== !$demoImages) {
            $failures[] = 'somcp_update_delivery_slip_settings (Enable product image turned over): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_delivery_slip_settings (Enable product image turned over, written and read back)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_delivery_slip_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $deliveryCall($updateDeliverySlipOptions, ['product_images' => $demoImages]);
    }
}

// The invoice options changed (#584): the JSON scenario cannot give a read
// back nor put a text back, so the read is given back whole, an English
// footer text is written and read again, a legal free text on two lines in
// the default language is written, read back with its line break and given
// back without a change (#590), and the texts read first are written back
// in a finally. Invoices are never turned off here.
$getInvoiceOptions = $registry->get('somcp_get_invoice_settings');
$updateInvoiceOptions = $registry->get('somcp_update_invoice_settings');
if ($getInvoiceOptions !== null && $updateInvoiceOptions !== null && Language::getIdByIso('en')) {
    $invoiceCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = $tool->call($arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $invoiceRead] = $invoiceCall($getInvoiceOptions, []);
    $demoFooter = (string) ($invoiceRead['footer_text']['en'] ?? '');
    $defaultIso = (string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT'));
    $demoLegal = (string) ($invoiceRead['legal_free_text'][$defaultIso] ?? '');
    try {
        $calls += 3;
        [$result, $same] = $invoiceCall($updateInvoiceOptions, $invoiceRead);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_invoice_settings (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_invoice_settings (the read given back, nothing written)');
        }
        [$result, $written] = $invoiceCall($updateInvoiceOptions, ['languages' => ['en'], 'footer_text' => ['en' => 'Thank you for your order']]);
        [, $readBack] = $invoiceCall($getInvoiceOptions, ['languages' => ['en']]);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['settings']['footer_text']['en'] ?? null) !== 'Thank you for your order'
            || ($readBack['footer_text']['en'] ?? null) !== 'Thank you for your order'
            || ($readBack['invoices_enabled'] ?? null) !== ($invoiceRead['invoices_enabled'] ?? null)) {
            $failures[] = 'somcp_update_invoice_settings (an English footer text): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_invoice_settings (an English footer text, written and read back)');
        }
        $calls += 3;
        [$result, $written] = $invoiceCall($updateInvoiceOptions, ['languages' => [$defaultIso], 'legal_free_text' => [$defaultIso => "Line one\nLine two"]]);
        [, $legalRead] = $invoiceCall($getInvoiceOptions, ['languages' => [$defaultIso]]);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($legalRead['legal_free_text'][$defaultIso] ?? null) !== "Line one\nLine two") {
            $failures[] = 'somcp_update_invoice_settings (a legal free text on two lines): expected it written and read back with its line break - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_invoice_settings (a legal free text on two lines, read back with its line break)');
        }
        [$result, $same] = $invoiceCall($updateInvoiceOptions, $legalRead);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_invoice_settings (the legal free text read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_invoice_settings (the legal free text read given back, nothing written)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_invoice_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $invoiceCall($updateInvoiceOptions, ['languages' => ['en'], 'footer_text' => ['en' => $demoFooter]]);
        $invoiceCall($updateInvoiceOptions, ['languages' => [$defaultIso], 'legal_free_text' => [$defaultIso => $demoLegal]]);
    }
}

// The required customer fields (#585), against required_field as the core
// reads it: the JSON scenario cannot know what an earlier test or the shop
// stored, so the answer is compared with the rows of the table.
$getRequiredCustomer = $registry->get('somcp_get_customer_required_fields');
if ($getRequiredCustomer !== null) {
    ++$calls;
    $arguments = [];
    $result = $getRequiredCustomer->call($arguments, [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $getRequiredCustomer->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ]);
    $read = json_decode(SomcpTool::resultText($result), true);
    $rows = array_column(Db::getInstance()->executeS('SELECT field_name FROM `' . _DB_PREFIX_ . "required_field` WHERE object_name = 'Customer'") ?: [], 'field_name');
    $others = array_values(array_unique(array_diff(array_map('strval', $rows), ['optin'])));
    sort($others);
    if (!empty($result['isError']) || !is_array($read)
        || ($read['required_fields']['partner_offers'] ?? null) !== in_array('optin', $rows, true)
        || ($read['also_required'] ?? null) !== $others
        || ($read['shared_by_all_shops'] ?? null) !== true) {
        $failures[] = 'somcp_get_customer_required_fields (against required_field): ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_customer_required_fields (against required_field)');
    }
}

// The required customer fields changed (#586): Partner offers made
// required, read back, the read given back changing nothing, then the rows
// the shop held put back in a finally, whatever they were.
$updateRequiredCustomer = $registry->get('somcp_update_customer_required_fields');
if ($getRequiredCustomer !== null && $updateRequiredCustomer !== null) {
    $requiredCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = $tool->call($arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    $heldRows = array_map('strval', array_column((new Customer())->getFieldsRequiredDatabase() ?: [], 'field_name'));
    try {
        $calls += 3;
        [$result, $written] = $requiredCall($updateRequiredCustomer, ['required_fields' => ['partner_offers' => true]]);
        [, $readBack] = $requiredCall($getRequiredCustomer, []);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== (!in_array('optin', $heldRows, true))
            || ($readBack['required_fields']['partner_offers'] ?? null) !== true) {
            $failures[] = 'somcp_update_customer_required_fields (Partner offers required): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_required_fields (Partner offers required, read back)');
        }
        [$result, $same] = $requiredCall($updateRequiredCustomer, $readBack);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_customer_required_fields (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_customer_required_fields (the read given back, nothing written)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_customer_required_fields: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        (new Customer())->addFieldsRequiredDatabase($heldRows);
    }
}

// The required address fields (#587), against required_field as the core
// reads it: the JSON scenario cannot know what an earlier test or the shop
// stored, so the answer is compared with the rows of the table.
$getRequiredAddress = $registry->get('somcp_get_address_required_fields');
if ($getRequiredAddress !== null) {
    ++$calls;
    $arguments = [];
    $result = $getRequiredAddress->call($arguments, [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $getRequiredAddress->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ]);
    $read = json_decode(SomcpTool::resultText($result), true);
    $rows = array_map('strval', array_column(Db::getInstance()->executeS('SELECT field_name FROM `' . _DB_PREFIX_ . "required_field` WHERE object_name = 'CustomerAddress'") ?: [], 'field_name'));
    // The eight boxes of the screen, written out so the test does not take
    // the list from the code it checks.
    $addressBoxes = ['company', 'address2', 'postcode', 'other', 'phone', 'phone_mobile', 'vat_number', 'dni'];
    $expected = [];
    foreach ($addressBoxes as $field) {
        $expected[$field] = in_array($field, $rows, true);
    }
    $others = array_values(array_unique(array_diff($rows, $addressBoxes)));
    sort($others);
    if (!empty($result['isError']) || !is_array($read)
        || ($read['required_fields'] ?? null) !== $expected
        || ($read['also_required'] ?? null) !== $others
        || ($read['shared_by_all_shops'] ?? null) !== true) {
        $failures[] = 'somcp_get_address_required_fields (against required_field): ' . excerpt($result);
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_get_address_required_fields (against required_field)');
    }
}

// The required address fields changed (#588): Phone made required, read
// back with the seven others as they were, the read given back changing
// nothing, then the rows the shop held put back in a finally, whatever they
// were.
$updateRequiredAddress = $registry->get('somcp_update_address_required_fields');
if ($getRequiredAddress !== null && $updateRequiredAddress !== null) {
    $addressCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = $tool->call($arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $decoded = json_decode(SomcpTool::resultText($result), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    $heldAddressRows = array_map('strval', array_column((new CustomerAddress())->getFieldsRequiredDatabase() ?: [], 'field_name'));
    try {
        $calls += 4;
        [, $before] = $addressCall($getRequiredAddress, []);
        [$result, $written] = $addressCall($updateRequiredAddress, ['required_fields' => ['phone' => true]]);
        [, $readBack] = $addressCall($getRequiredAddress, []);
        $expectedBoxes = is_array($before['required_fields'] ?? null) ? array_merge($before['required_fields'], ['phone' => true]) : null;
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== (!in_array('phone', $heldAddressRows, true))
            || $expectedBoxes === null || ($readBack['required_fields'] ?? null) !== $expectedBoxes
            || ($readBack['also_required'] ?? null) !== ($before['also_required'] ?? null)) {
            $failures[] = 'somcp_update_address_required_fields (Phone required): expected it written and read back, the others unchanged - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_address_required_fields (Phone required, read back, the others unchanged)');
        }
        [$result, $same] = $addressCall($updateRequiredAddress, $readBack);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_address_required_fields (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_address_required_fields (the read given back, nothing written)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_address_required_fields: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        (new CustomerAddress())->addFieldsRequiredDatabase($heldAddressRows);
    }
}

// The merchandise return options changed (#572): the JSON scenario cannot
// give a read back nor put a prefix back, so the read is given back as it
// is, an English prefix is written and read again, and the prefix read first
// is written back in a finally. Returns are never turned on here.
$getReturns = $registry->get('somcp_get_return_settings');
$updateReturns = $registry->get('somcp_update_return_settings');
if ($getReturns !== null && $updateReturns !== null && Language::getIdByIso('en')) {
    $returnsCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $returnsRead] = $returnsCall($getReturns, []);
    $demoPrefix = (string) ($returnsRead['return_prefix']['en'] ?? '#RE');
    try {
        $calls += 3;
        [$result, $same] = $returnsCall($updateReturns, $returnsRead);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_return_settings (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_return_settings (the read given back, nothing written)');
        }
        [$result, $written] = $returnsCall($updateReturns, ['languages' => ['en'], 'return_prefix' => ['en' => 'RET']]);
        [, $readBack] = $returnsCall($getReturns, ['languages' => ['en']]);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['settings']['return_prefix']['en'] ?? null) !== 'RET'
            || ($readBack['return_prefix']['en'] ?? null) !== 'RET'
            || ($readBack['returns_enabled'] ?? null) !== ($returnsRead['returns_enabled'] ?? null)) {
            $failures[] = 'somcp_update_return_settings (an English prefix): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_return_settings (an English prefix, written and read back)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_return_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $returnsCall($updateReturns, ['languages' => ['en'], 'return_prefix' => ['en' => $demoPrefix]]);
    }
}

// The banner (#511): the JSON scenario cannot follow a download_ref, so the
// picture offered is downloaded and checked as a picture of the type its name
// says (a PNG or a JPEG, depending on the version of the demo), and with no link stored
// the address the storefront opens is the home page.
$getBanner = $registry->get('somcp_get_banner');
if ($getBanner !== null && Module::isEnabled('ps_banner')) {
    ++$calls;
    try {
        $result = SomcpToolRegistry::run($getBanner, ['language' => 'en'], [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $getBanner->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $banner = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);
        $banner = is_array($banner) ? $banner : [];
        $picture = is_array($banner['image'] ?? null) ? (string) ($banner['image'][SomcpDownload::ARG_REF] ?? '') : '';
        if ($picture !== '') {
            $query = SomcpDownload::query($picture);
            $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                : 'refused';
            $size = is_array($file) ? @getimagesizefromstring($file['bytes']) : false;
            $types = ['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'gif' => IMAGETYPE_GIF, 'webp' => IMAGETYPE_WEBP];
            $extension = is_array($file) ? Tools::strtolower((string) pathinfo($file['name'], PATHINFO_EXTENSION)) : '';
            if (!is_array($size) || !isset($types[$extension]) || $size[2] !== $types[$extension]) {
                $failures[] = 'somcp_get_banner (the picture, downloaded): expected a picture of the type its name says - '
                    . json_encode(is_array($file) ? ['name' => $file['name'], 'bytes' => strlen($file['bytes'])] : $file);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_get_banner (the picture, downloaded)');
            }
        } else {
            $failures[] = 'somcp_get_banner (the picture): expected the demo picture as a download_ref - ' . excerpt($result);
        }
        $home = (string) (Somcp::legacyContext()->link ?? new Link())->getPageLink('index', null, (int) Language::getIdByIso('en'), null, false, (int) $context->shop->id);
        if (($banner['link'] ?? null) === '' && ($banner['link_used'] ?? null) !== $home) {
            $failures[] = 'somcp_get_banner (no link stored): expected the home page ' . $home . ' - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_get_banner (link_used, the home page without a link)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_get_banner: ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// The slider (#513): the JSON scenario cannot follow a download_ref, so the
// picture of the first slide is downloaded and checked as a JPEG, the type of
// the demo pictures.
$listSlides = $registry->get('somcp_list_slides');
if ($listSlides !== null && Module::isEnabled('ps_imageslider')) {
    ++$calls;
    try {
        $result = SomcpToolRegistry::run($listSlides, ['language' => 'en'], [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $listSlides->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $slider = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);
        $first = is_array($slider) && is_array($slider['slides'][0] ?? null) ? $slider['slides'][0] : [];
        $picture = is_array($first['image'] ?? null) ? (string) ($first['image'][SomcpDownload::ARG_REF] ?? '') : '';
        if ($picture !== '') {
            $query = SomcpDownload::query($picture);
            $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                : 'refused';
            $size = is_array($file) ? @getimagesizefromstring($file['bytes']) : false;
            if (!is_array($size) || $size[2] !== IMAGETYPE_JPEG) {
                $failures[] = 'somcp_list_slides (the first picture, downloaded): expected a JPEG - '
                    . json_encode(is_array($file) ? ['name' => $file['name'], 'bytes' => strlen($file['bytes'])] : $file);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_list_slides (the first picture, downloaded)');
            }
        } else {
            $failures[] = 'somcp_list_slides (the first picture): expected the demo picture as a download_ref - ' . excerpt($result);
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_list_slides: ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// The slider settings changed (#518): the JSON scenario cannot read a write
// back nor put the demo value back, so a speed is written, read again through
// somcp_list_slides, and the demo speed written back in a finally.
$updateSliderSettings = $registry->get('somcp_update_slider_settings');
if ($listSlides !== null && $updateSliderSettings !== null && Module::isEnabled('ps_imageslider')) {
    $sliderCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $sliderRead] = $sliderCall($listSlides, []);
    $demoSpeed = (int) ($sliderRead['settings']['speed'] ?? 5000);
    try {
        $calls += 2;
        [$result, $written] = $sliderCall($updateSliderSettings, ['speed' => 3000]);
        [, $readAgain] = $sliderCall($listSlides, []);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['settings']['speed'] ?? null) !== 3000 || ($readAgain['settings']['speed'] ?? null) !== 3000) {
            $failures[] = 'somcp_update_slider_settings (the speed): expected it written and read again - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_slider_settings (the speed, read again by somcp_list_slides)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_slider_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $sliderCall($updateSliderSettings, ['speed' => $demoSpeed]);
    }
}

// A slide disabled and enabled again (#519): the JSON scenario cannot read a
// write back nor put the demo slide back, so slide 3 is disabled, the enabled
// slides read again, and the slide enabled again in a finally.
$setSlideActive = $registry->get('somcp_set_slide_active');
if ($listSlides !== null && $setSlideActive !== null && isset($sliderCall)) {
    try {
        $calls += 2;
        [$result, $written] = $sliderCall($setSlideActive, ['id_slide' => 3, 'active' => false]);
        [, $shown] = $sliderCall($listSlides, ['active' => true]);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || ($written['active'] ?? null) !== false
            || ($shown['count'] ?? null) !== 2) {
            $failures[] = 'somcp_set_slide_active (slide 3 disabled): expected it written and two slides left on the home page - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_set_slide_active (slide 3 disabled, two slides left on the home page)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_set_slide_active: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $sliderCall($setSlideActive, ['id_slide' => 3, 'active' => true]);
    }
}

// A slide deleted (#520): the JSON scenario never deletes a demo slide, so a
// slide without a picture is added by SQL after the demo ones, deleted, and
// the demo slides checked in their places. Its rows are removed in a finally
// should the delete have failed.
$deleteSlide = $registry->get('somcp_delete_slide');
if ($listSlides !== null && $deleteSlide !== null && isset($sliderCall)) {
    $db = Db::getInstance();
    $idTestSlide = 0;
    try {
        if ($db->insert('homeslider_slides', ['position' => 4, 'active' => 1])) {
            $idTestSlide = (int) $db->Insert_ID();
            foreach (Language::getLanguages(false) as $language) {
                $db->insert('homeslider_slides_lang', [
                    'id_homeslider_slides' => $idTestSlide,
                    'id_lang' => (int) $language['id_lang'],
                    'title' => 'Test slide',
                    'description' => '',
                    'legend' => '',
                    'url' => '',
                    'image' => '',
                ]);
            }
            $db->insert('homeslider', ['id_homeslider_slides' => $idTestSlide, 'id_shop' => (int) $context->shop->id]);
        }
        $calls += 2;
        [$result, $deleted] = $sliderCall($deleteSlide, ['id_slide' => $idTestSlide]);
        [, $left] = $sliderCall($listSlides, []);
        $positions = [];
        foreach ($left['slides'] ?? [] as $row) {
            $positions[(int) $row['id_slide']] = (int) $row['position'];
        }
        if ($idTestSlide === 0 || !empty($result['isError']) || ($deleted['deleted'] ?? null) !== true
            || ($deleted['id_slide'] ?? null) !== $idTestSlide || ($deleted['count'] ?? null) !== 3
            || $positions !== [1 => 1, 2 => 2, 3 => 3]) {
            $failures[] = 'somcp_delete_slide (a slide added after the demo ones): expected it deleted and the demo slides in their places - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_slide (a slide added after the demo ones, the demo slides in their places)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_slide: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idTestSlide > 0) {
            $db->delete('homeslider', 'id_homeslider_slides = ' . $idTestSlide);
            $db->delete('homeslider_slides_lang', 'id_homeslider_slides = ' . $idTestSlide);
            $db->delete('homeslider_slides', 'id_homeslider_slides = ' . $idTestSlide);
        }
    }
}

// A slide added (#521): the JSON scenario cannot send an image nor take the
// slide away, so a PNG made here is deposited, added in English after the demo
// slides, read back through its download_ref, and deleted in a finally, its
// rows and its file removed should the delete fail, so the demo keeps three.
$createSlide = $registry->get('somcp_create_slide');
if ($listSlides !== null && $createSlide !== null && isset($sliderCall) && function_exists('imagepng')) {
    $idNewSlide = 0;
    $slideFolder = _PS_MODULE_DIR_ . 'ps_imageslider/images/';
    $slideFiles = glob($slideFolder . '*') ?: [];
    try {
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        $reference = SomcpUpload::inviteFor((int) $employee->id, $createSlide, 'image');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/png;base64,' . base64_encode($png), 'slide.png');
        ++$calls;
        if ($entered !== '') {
            $failures[] = 'somcp_create_slide (a PNG slide): the PNG was not deposited - ' . $entered;
        } else {
            // The arguments in the context too, as somcp_update_banner's
            // test gives them: the deposit is redeemed for the call it was
            // opened for.
            [$result, $created] = $asMcp(static function () use ($context, $employee, $createSlide, $reference): array {
                $arguments = [
                    'image' => ['upload_ref' => $reference],
                    'title' => 'Test',
                    'url' => 'https://example.com',
                    'language' => 'en',
                ];
                $result = SomcpToolRegistry::run($createSlide, $arguments, [
                    'id_shop' => (int) $context->shop->id,
                    'id_employee' => (int) $employee->id,
                    'id_lang' => (int) $context->language->id,
                    'id_client' => 0,
                    'scopes' => implode(' ', $createSlide->getRequiredScopes()),
                    'responses' => [],
                    'resumed' => [],
                    'capabilities' => [],
                    'arguments' => $arguments,
                ]);
                $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

                return [$result, is_array($decoded) ? $decoded : []];
            });
            $idNewSlide = (int) ($created['id_slide'] ?? 0);
            $picture = false;
            $ref = is_array($created['slide']['image'] ?? null) ? (string) ($created['slide']['image'][SomcpDownload::ARG_REF] ?? '') : '';
            if ($ref !== '') {
                $query = SomcpDownload::query($ref);
                $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                    ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                    : null;
                $picture = is_array($file) ? @getimagesizefromstring($file['bytes']) : false;
            }
            if (!empty($result['isError']) || ($created['created'] ?? null) !== true || $idNewSlide <= 0
                || ($created['slide']['position'] ?? null) !== 4 || ($created['slide']['active'] ?? null) !== false
                || !is_array($picture) || $picture[2] !== IMAGETYPE_PNG) {
                $failures[] = 'somcp_create_slide (a PNG slide in English): expected it added hidden at position 4 with a PNG picture - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_slide (a PNG slide added hidden at position 4)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_slide: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($idNewSlide > 0) {
            if ($deleteSlide !== null) {
                $sliderCall($deleteSlide, ['id_slide' => $idNewSlide]);
            }
            Db::getInstance()->delete('homeslider', 'id_homeslider_slides = ' . $idNewSlide);
            Db::getInstance()->delete('homeslider_slides_lang', 'id_homeslider_slides = ' . $idNewSlide);
            Db::getInstance()->delete('homeslider_slides', 'id_homeslider_slides = ' . $idNewSlide);
        }
        foreach (array_diff(glob($slideFolder . '*') ?: [], $slideFiles) as $file) {
            @unlink($file);
        }
    }
}

// A slide changed and put back (#522): the JSON scenario cannot give a read
// back nor put the demo title back, so the first slide of the read is given
// back whole, its English title written, and Sample 1 written back in a
// finally.
$updateSlide = $registry->get('somcp_update_slide');
if ($listSlides !== null && $updateSlide !== null && isset($sliderCall)) {
    try {
        $calls += 2;
        [, $slidesRead] = $sliderCall($listSlides, ['language' => 'en']);
        $firstSlide = is_array($slidesRead['slides'][0] ?? null) ? $slidesRead['slides'][0] : [];
        [$result, $answer] = $sliderCall($updateSlide, $firstSlide + ['language' => 'en']);
        if ($firstSlide === [] || !empty($result['isError']) || ($answer['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_slide (the first slide given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_slide (the first slide given back, nothing written)');
        }
        [$result, $answer] = $sliderCall($updateSlide, ['id_slide' => 1, 'title' => 'Test', 'language' => 'en']);
        if (!empty($result['isError']) || ($answer['changed'] ?? null) !== true || ($answer['slide']['title'] ?? null) !== 'Test') {
            $failures[] = 'somcp_update_slide (the English title): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_slide (the English title written)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_slide: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $sliderCall($updateSlide, ['id_slide' => 1, 'title' => 'Sample 1', 'language' => 'en']);
    }
}

// A slide moved and put back (#523): the JSON scenario cannot read a write
// back nor put the demo order back, so slide 3 is moved first, the list read
// again, and the slide put back third in a finally.
$moveSlide = $registry->get('somcp_move_slide');
if ($listSlides !== null && $moveSlide !== null && isset($sliderCall)) {
    try {
        $calls += 2;
        [$result, $moved] = $sliderCall($moveSlide, ['id_slide' => 3, 'position' => 1]);
        [, $reordered] = $sliderCall($listSlides, []);
        if (!empty($result['isError']) || ($moved['changed'] ?? null) !== true || ($moved['order'] ?? null) !== [3, 1, 2]
            || (int) ($reordered['slides'][0]['id_slide'] ?? 0) !== 3) {
            $failures[] = 'somcp_move_slide (slide 3 moved first): expected the order 3, 1, 2 read again - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_move_slide (slide 3 moved first, read again)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_move_slide: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        ++$calls;
        [$result, $back] = $sliderCall($moveSlide, ['id_slide' => 3, 'position' => 3]);
        if (($back['order'] ?? null) !== [1, 2, 3]) {
            $failures[] = 'somcp_move_slide (slide 3 put back third): expected the order 1, 2, 3 - ' . excerpt($result);
        }
    }
}

// The banner changed and put back (#512): the JSON scenario cannot send an
// image nor read the files it leaves. The read is given back unchanged, then a
// PNG made here is written in English alone: the other languages keep their
// picture and its file. The rows of BANNER_IMG, the English file and the
// test's file are put back as they were in a finally, so the demo shop keeps
// its banner.
$updateBanner = $registry->get('somcp_update_banner');
if ($getBanner !== null && $updateBanner !== null && Module::isEnabled('ps_banner') && function_exists('imagepng')) {
    $calls += 3;
    $idShop = (int) $context->shop->id;
    $idEn = (int) Language::getIdByIso('en');
    $bannerFolder = _PS_MODULE_DIR_ . 'ps_banner/img/';
    $bannerCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text, json_decode(trim($text), true)];
    };
    $bannerRows = 'SELECT c.`id_configuration`, cl.`id_lang`, cl.`value` FROM `' . _DB_PREFIX_ . 'configuration` c'
        . ' LEFT JOIN `' . _DB_PREFIX_ . 'configuration_lang` cl ON cl.`id_configuration` = c.`id_configuration`'
        . ' WHERE c.`name` = \'BANNER_IMG\'';
    $rowsBefore = Db::getInstance()->executeS($bannerRows) ?: [];
    $filesBefore = glob($bannerFolder . '*') ?: [];
    $named = [];
    foreach (Language::getIDs(false) as $id) {
        $named[(int) $id] = basename((string) Configuration::get('BANNER_IMG', (int) $id, (int) Shop::getGroupFromShop($idShop), $idShop));
    }
    $enFile = ($named[$idEn] ?? '') !== '' && is_file($bannerFolder . $named[$idEn]) ? (string) file_get_contents($bannerFolder . $named[$idEn]) : null;
    try {
        [$result, , $read] = $bannerCall($getBanner, ['language' => 'en']);
        [$result, $text] = $bannerCall($updateBanner, is_array($read) ? $read : []);
        if (!empty($result['isError']) || strpos($text, '"changed": false') === false) {
            $failures[] = 'somcp_update_banner (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_banner (the read given back, nothing written)');
        }
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        $reference = SomcpUpload::inviteFor((int) $employee->id, $updateBanner, 'image');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/png;base64,' . base64_encode($png), 'banner.png');
        if ($entered !== '') {
            $failures[] = 'somcp_update_banner (a PNG banner): the PNG was not deposited - ' . $entered;
        } else {
            [$result, $text] = $asMcp(static function () use ($bannerCall, $updateBanner, $reference): array {
                return $bannerCall($updateBanner, ['image' => ['upload_ref' => $reference], 'language' => 'en']);
            });
            if (!empty($result['isError']) || strpos($text, '"changed": true') === false
                || strpos($text, 'The image is 40 x 20: the module recommends 1110 x 214 for the default theme.') === false) {
                $failures[] = 'somcp_update_banner (a PNG banner in English): expected it written, with the warning on its size - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_banner (a PNG banner written in English)');
            }
            Configuration::resetStaticCache();
            $kept = true;
            foreach ($named as $id => $file) {
                if ($id === $idEn || $file === '') {
                    continue;
                }
                $now = basename((string) Configuration::get('BANNER_IMG', $id, (int) Shop::getGroupFromShop($idShop), $idShop));
                $kept = $kept && $now === $file && is_file($bannerFolder . $file);
            }
            if (!$kept) {
                $failures[] = 'somcp_update_banner (the other languages): expected their picture and its file kept - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_banner (the other languages keep their picture)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_banner (the banner changed): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The rows as they were: those the call added removed, the values of
        // the others written back.
        $ids = array_map('intval', array_column($rowsBefore, 'id_configuration'));
        foreach (Db::getInstance()->executeS($bannerRows) ?: [] as $row) {
            if (!in_array((int) $row['id_configuration'], $ids, true)) {
                Db::getInstance()->delete('configuration_lang', '`id_configuration` = ' . (int) $row['id_configuration']);
                Db::getInstance()->delete('configuration', '`id_configuration` = ' . (int) $row['id_configuration']);
            }
        }
        foreach ($rowsBefore as $row) {
            if ($row['id_lang'] !== null) {
                Db::getInstance()->update(
                    'configuration_lang',
                    ['value' => pSQL((string) $row['value'])],
                    '`id_configuration` = ' . (int) $row['id_configuration'] . ' AND `id_lang` = ' . (int) $row['id_lang']
                );
            }
        }
        if ($enFile !== null && !is_file($bannerFolder . $named[$idEn])) {
            file_put_contents($bannerFolder . $named[$idEn], $enFile);
        }
        foreach (array_diff(glob($bannerFolder . '*') ?: [], $filesBefore) as $file) {
            @unlink($file);
        }
        Configuration::resetStaticCache();
    }
}

// The social links changed (#510): the JSON scenario cannot give a read back
// nor put the empty footer back, so the read is given back unchanged, one
// address is written and read again, and emptied again in a finally.
$updateSocialLinks = $registry->get('somcp_update_social_links');
if ($getSocialLinks !== null && $updateSocialLinks !== null && Module::isEnabled('ps_socialfollow') && defined('Ps_Socialfollow::SOCIAL_NETWORKS')) {
    $socialCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $read] = $socialCall($getSocialLinks, ['language' => 'en']);
    $demoFacebook = (string) ($read['links']['facebook'] ?? '');
    // The order as stored, put back as it was in the finally: written by
    // the tool, a demo shop that kept none would hold the full list.
    $socialShop = (int) $context->shop->id;
    $socialGroup = (int) Shop::getGroupFromShop($socialShop);
    $demoOrder = Configuration::get(SomcpToolGetSocialLinks::ORDER_KEY, null, $socialGroup, $socialShop);
    try {
        ++$calls;
        [$result, $same] = $socialCall($updateSocialLinks, $read);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_social_links (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_social_links (the read given back, nothing written)');
        }
        ++$calls;
        [$result, $written] = $socialCall($updateSocialLinks, ['languages' => ['en'], 'links' => ['facebook' => ['en' => 'https://www.facebook.com/somcp-test']]]);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || !in_array('facebook', (array) ($written['links']['shown'] ?? []), true)
            || ($written['links']['links']['facebook'] ?? null) !== 'https://www.facebook.com/somcp-test') {
            $failures[] = 'somcp_update_social_links (one address): expected it written and shown - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_social_links (one address, shown in the footer)');
        }
        if (!in_array('TIKTOK', (array) constant('Ps_Socialfollow::SOCIAL_NETWORKS'), true)) {
            ++$calls;
            [$result] = $socialCall($updateSocialLinks, ['languages' => ['en'], 'links' => ['tiktok' => 'https://example.com']]);
            $text = (string) ($result['content'][0]['text'] ?? '');
            if (empty($result['isError']) || strpos($text, 'links.tiktok: not a network of this version of the module') === false) {
                $failures[] = 'somcp_update_social_links (tiktok on a module without it): expected it refused - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_update_social_links (tiktok, not a network of this module)');
            }
        }

        // The order of the footer (#602): kept by the module from 3.0.0 only.
        $socialNetworks = SomcpToolGetSocialLinks::networks();
        $readOrder = is_array($read['order'] ?? null) ? $read['order'] : $socialNetworks;
        $reversed = array_reverse($readOrder);
        if (version_compare(SomcpNativeModules::version(SomcpNativeModules::PS_SOCIALFOLLOW), SomcpToolGetSocialLinks::ORDER_SINCE, '<')) {
            ++$calls;
            [$result] = $socialCall($updateSocialLinks, ['order' => $reversed]);
            $text = (string) ($result['content'][0]['text'] ?? '');
            if (empty($result['isError']) || strpos($text, 'order: needs Social media follow links 3.0.0 or later') === false) {
                $failures[] = 'somcp_update_social_links (an order before 3.0.0): expected it refused - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_update_social_links (an order, the module keeps none before 3.0.0)');
            }
            ++$calls;
            [$result, $same] = $socialCall($updateSocialLinks, ['order' => $readOrder]);
            if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_social_links (the order of the read before 3.0.0): expected changed false - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_social_links (the order of the read before 3.0.0, nothing written)');
            }
        } else {
            ++$calls;
            [$result, $ordered] = $socialCall($updateSocialLinks, ['order' => $reversed]);
            [, $readBack] = $socialCall($getSocialLinks, ['language' => 'en']);
            $orderChange = array_values(array_filter((array) ($ordered['changes'] ?? []), static function ($change): bool {
                return is_array($change) && ($change['field'] ?? null) === 'order';
            }));
            if (!empty($result['isError']) || ($ordered['changed'] ?? null) !== true || ($readBack['order'] ?? null) !== $reversed
                || count($orderChange) !== 1 || ($orderChange[0]['old'] ?? null) !== $readOrder || ($orderChange[0]['new'] ?? null) !== $reversed) {
                $failures[] = 'somcp_update_social_links (the order): expected it written and read back - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_social_links (the order, read back)');
            }
            // A partial order: the networks named first, the others in the
            // module's own order.
            $partial = [$socialNetworks[count($socialNetworks) - 1], $socialNetworks[1]];
            $completed = array_merge($partial, array_values(array_diff($socialNetworks, $partial)));
            ++$calls;
            [$result, $ordered] = $socialCall($updateSocialLinks, ['order' => $partial]);
            if (!empty($result['isError']) || ($ordered['links']['order'] ?? null) !== $completed) {
                $failures[] = 'somcp_update_social_links (a partial order): expected it completed in the module\'s order - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_social_links (a partial order, completed as the module does)');
            }
            ++$calls;
            [$result, $same] = $socialCall($updateSocialLinks, ['order' => $completed]);
            if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_social_links (the same order again): expected changed false - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_social_links (the same order again, nothing written)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_social_links: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $socialCall($updateSocialLinks, ['languages' => ['en'], 'links' => ['facebook' => ['en' => $demoFacebook]]]);
        if ($demoOrder === false) {
            Configuration::deleteByName(SomcpToolGetSocialLinks::ORDER_KEY);
        } else {
            Configuration::updateValue(SomcpToolGetSocialLinks::ORDER_KEY, (string) $demoOrder, false, $socialGroup, $socialShop);
        }
    }
}

// The reassurance settings changed (#526): the JSON scenario cannot put the
// demo colour back, so a text colour is written and read again, and the
// stored one is written back in a finally. The demo icon colour is not the
// same on every PrestaShop version, so the stored one is given back in the
// other case to prove a colour is compared without regard to case.
$updateReassurance = $registry->get('somcp_update_reassurance_settings');
if ($updateReassurance !== null && Module::isEnabled('blockreassurance')) {
    $reassuranceCall = static function (array $arguments) use ($updateReassurance, $context, $employee): array {
        $result = SomcpToolRegistry::run($updateReassurance, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $updateReassurance->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    $reassuranceShop = (int) $context->shop->id;
    $storedTextColor = (string) Configuration::get('PSR_TEXT_COLOR', null, (int) Shop::getGroupFromShop($reassuranceShop), $reassuranceShop);
    $storedIconColor = (string) Configuration::get('PSR_ICON_COLOR', null, (int) Shop::getGroupFromShop($reassuranceShop), $reassuranceShop);
    try {
        if ($storedIconColor !== '') {
            ++$calls;
            $otherCase = strtolower($storedIconColor) === $storedIconColor ? strtoupper($storedIconColor) : strtolower($storedIconColor);
            [$result, $same] = $reassuranceCall(['icon_color' => $otherCase]);
            if (!empty($result['isError']) || ($same['changed'] ?? null) !== false || ($same['changes'] ?? null) !== []) {
                $failures[] = 'somcp_update_reassurance_settings (the stored icon colour in the other case): expected changed false - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_reassurance_settings (the stored icon colour in the other case writes nothing)');
            }
        }
        ++$calls;
        [$result, $written] = $reassuranceCall(['text_color' => '#333333']);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || ($written['settings']['text_color'] ?? null) !== '#333333') {
            $failures[] = 'somcp_update_reassurance_settings (a text colour): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_reassurance_settings (a text colour, read back)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_reassurance_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $reassuranceCall(['text_color' => $storedTextColor !== '' ? $storedTextColor : '#000000']);
    }
}

// A reassurance block hidden and shown again (#527): the JSON scenario cannot
// read a write back nor put the demo block back, so the last block of the
// list is deactivated, the activated blocks read again, and the block
// activated again in a finally.
$listReassurance = $registry->get('somcp_list_reassurance_blocks');
$setReassuranceActive = $registry->get('somcp_set_reassurance_block_active');
if ($listReassurance !== null && $setReassuranceActive !== null && Module::isEnabled('blockreassurance')) {
    $blockCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $shownBefore] = $blockCall($listReassurance, ['active' => true]);
    $blocksBefore = is_array($shownBefore['blocks'] ?? null) ? $shownBefore['blocks'] : [];
    $lastBlock = $blocksBefore !== [] ? end($blocksBefore) : null;
    $idLastBlock = is_array($lastBlock) ? (int) ($lastBlock['id_block'] ?? 0) : 0;
    $countBefore = (int) ($shownBefore['count'] ?? 0);
    if ($idLastBlock > 0) {
        try {
            $calls += 2;
            [$result, $written] = $blockCall($setReassuranceActive, ['id_block' => $idLastBlock, 'active' => false]);
            [, $shown] = $blockCall($listReassurance, ['active' => true]);
            if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || ($written['block']['active'] ?? null) !== false
                || ($shown['count'] ?? null) !== $countBefore - 1) {
                $failures[] = 'somcp_set_reassurance_block_active (the last block deactivated): expected it written and one block less on the storefront - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_set_reassurance_block_active (the last block deactivated, one block less on the storefront)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_set_reassurance_block_active: ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            $blockCall($setReassuranceActive, ['id_block' => $idLastBlock, 'active' => true]);
        }
    } else {
        $failures[] = 'somcp_list_reassurance_blocks (the activated blocks): expected at least one block - ' . json_encode($shownBefore);
    }
}

// A reassurance block moved and put back (#529): the JSON scenario cannot
// read a write back nor put the demo order back, so block 1 is moved to the
// third place, the list read again, and the block put back first in a
// finally.
$moveReassurance = $registry->get('somcp_move_reassurance_block');
if ($listReassurance !== null && $moveReassurance !== null && isset($blockCall)) {
    try {
        $calls += 2;
        [$result, $moved] = $blockCall($moveReassurance, ['id_block' => 1, 'position' => 3]);
        [, $reordered] = $blockCall($listReassurance, []);
        $readOrder = array_map('intval', array_column(is_array($reordered['blocks'] ?? null) ? $reordered['blocks'] : [], 'id_block'));
        if (!empty($result['isError']) || ($moved['changed'] ?? null) !== true
            || array_map('intval', array_column(is_array($moved['blocks'] ?? null) ? $moved['blocks'] : [], 'id_block')) !== [2, 3, 1]
            || $readOrder !== [2, 3, 1]) {
            $failures[] = 'somcp_move_reassurance_block (block 1 moved third): expected the order 2, 3, 1 read again - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_move_reassurance_block (block 1 moved third, read again)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_move_reassurance_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        ++$calls;
        [$result, $back] = $blockCall($moveReassurance, ['id_block' => 1, 'position' => 1]);
        if (array_map('intval', array_column(is_array($back['blocks'] ?? null) ? $back['blocks'] : [], 'id_block')) !== [1, 2, 3]) {
            $failures[] = 'somcp_move_reassurance_block (block 1 put back first): expected the order 1, 2, 3 - ' . excerpt($result);
        }
    }
}

// Reassurance blocks added (#530): the JSON scenario cannot read a write back
// nor take a block away, so a block with an icon of the module and a CMS
// redirection is added in English, then one with a PNG made here and
// deposited, read back through its download_ref; both are deleted in a
// finally, their rows and the new file removed should the delete fail, so
// the demo keeps its three blocks.
$createReassurance = $registry->get('somcp_create_reassurance_block');
$deleteReassurance = $registry->get('somcp_delete_reassurance_block');
if ($createReassurance !== null && isset($blockCall) && function_exists('imagepng')) {
    $newBlocks = [];
    $blockFolder = _PS_MODULE_DIR_ . 'blockreassurance/views/img/img_perso/';
    $blockFiles = glob($blockFolder . '*') ?: [];
    try {
        ++$calls;
        [$result, $created] = $blockCall($createReassurance, [
            'title' => 'Test',
            'icon' => 'pack1/headset',
            'link_type' => 'cms',
            'id_cms' => 1,
            'language' => 'en',
        ]);
        $newBlocks[] = (int) ($created['id_block'] ?? 0);
        if (!empty($result['isError']) || ($created['created'] ?? null) !== true
            || ($created['block']['position'] ?? null) !== 4 || ($created['block']['active'] ?? null) !== false
            || ($created['block']['icon'] ?? null) !== 'pack1/headset' || ($created['block']['link_type'] ?? null) !== 'cms'
            || ($created['block']['id_cms'] ?? null) !== 1) {
            $failures[] = 'somcp_create_reassurance_block (an icon and a CMS page): expected it added hidden at position 4 - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_reassurance_block (an icon and a CMS page, added hidden at position 4)');
        }

        $image = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        $reference = SomcpUpload::inviteFor((int) $employee->id, $createReassurance, 'image');
        $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
        $entered = $invitation === null
            ? 'no deposit could be opened'
            : SomcpUpload::enter($invitation, 'data', 'data:image/png;base64,' . base64_encode($png), 'block.png');
        ++$calls;
        if ($entered !== '') {
            $failures[] = 'somcp_create_reassurance_block (a PNG picture): the PNG was not deposited - ' . $entered;
        } else {
            // The arguments in the context too: the deposit is redeemed for
            // the call it was opened for.
            [$result, $created] = $asMcp(static function () use ($context, $employee, $createReassurance, $reference): array {
                $arguments = ['image' => ['upload_ref' => $reference], 'title' => 'Test', 'language' => 'en'];
                $result = SomcpToolRegistry::run($createReassurance, $arguments, [
                    'id_shop' => (int) $context->shop->id,
                    'id_employee' => (int) $employee->id,
                    'id_lang' => (int) $context->language->id,
                    'id_client' => 0,
                    'scopes' => implode(' ', $createReassurance->getRequiredScopes()),
                    'responses' => [],
                    'resumed' => [],
                    'capabilities' => [],
                    'arguments' => $arguments,
                ]);
                $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

                return [$result, is_array($decoded) ? $decoded : []];
            });
            $newBlocks[] = (int) ($created['id_block'] ?? 0);
            $picture = false;
            $ref = is_array($created['block']['image'] ?? null) ? (string) ($created['block']['image'][SomcpDownload::ARG_REF] ?? '') : '';
            if ($ref !== '') {
                $query = SomcpDownload::query($ref);
                $file = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                    ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                    : null;
                $picture = is_array($file) ? @getimagesizefromstring($file['bytes']) : false;
            }
            if (!empty($result['isError']) || ($created['created'] ?? null) !== true
                || !is_array($picture) || $picture[2] !== IMAGETYPE_PNG) {
                $failures[] = 'somcp_create_reassurance_block (a PNG picture): expected it added with a PNG picture - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_create_reassurance_block (a PNG picture, read back)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_reassurance_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // The deletes are read (#541): a delete that answered deleted and
        // left the row, or the other way round, would otherwise pass, since
        // the clean-up below hides it.
        $addedBlocks = array_values(array_filter($newBlocks));
        if ($deleteReassurance !== null && $addedBlocks !== []) {
            $deleteFailed = false;
            $lastCount = null;
            foreach ($addedBlocks as $idNewBlock) {
                ++$calls;
                try {
                    [$result, $deleted] = $blockCall($deleteReassurance, ['id_block' => $idNewBlock]);
                } catch (Throwable $e) {
                    $failures[] = 'somcp_delete_reassurance_block: ' . get_class($e) . ' - ' . $e->getMessage();
                    $deleteFailed = true;
                    continue;
                }
                $lastCount = $deleted['count'] ?? null;
                if (!empty($result['isError']) || ($deleted['deleted'] ?? null) !== true
                    || ($deleted['id_block'] ?? null) !== $idNewBlock) {
                    $failures[] = 'somcp_delete_reassurance_block (block ' . $idNewBlock . ' added by the test): expected it deleted - ' . excerpt($result);
                    $deleteFailed = true;
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_reassurance_block (block ' . $idNewBlock . ' added by the test, deleted)');
                }
            }
            if (!$deleteFailed) {
                ++$calls;
                [$result, $listed] = $blockCall($listReassurance, []);
                $listedIds = [];
                foreach (is_array($listed['blocks'] ?? null) ? $listed['blocks'] : [] as $row) {
                    $listedIds[] = (int) ($row['id_block'] ?? 0);
                }
                $leftFiles = array_diff(glob($blockFolder . '*') ?: [], $blockFiles);
                if ($lastCount !== 3 || ($listed['count'] ?? null) !== 3 || array_intersect($addedBlocks, $listedIds) !== []
                    || $leftFiles !== []) {
                    $failures[] = 'somcp_delete_reassurance_block (both blocks deleted): expected the three demo blocks left and no picture of the test - count ' . var_export($lastCount, true) . ', files left ' . count($leftFiles) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_delete_reassurance_block (both blocks deleted, the three demo blocks left, the PNG removed)');
                }
            }
        }
        // Kept after the checks: a failed delete still leaves the demo with
        // its three blocks.
        foreach (array_filter($newBlocks) as $idNewBlock) {
            Db::getInstance()->delete('psreassurance_lang', 'id_psreassurance = ' . (int) $idNewBlock);
            Db::getInstance()->delete('psreassurance', 'id_psreassurance = ' . (int) $idNewBlock);
        }
        foreach (array_diff(glob($blockFolder . '*') ?: [], $blockFiles) as $file) {
            @unlink($file);
        }
    }
}

// The new products block changed (#536): the JSON scenario cannot read a
// write back nor put the value back, and the module is not enabled on every
// release, so a number other than the one read first is written (the demo
// data of 9.1 and later already hold 4, which would change nothing), read
// again through somcp_get_new_products_block, the read given back as it is
// changes nothing, and the value read first is written back in a finally.
$getNewProducts = $registry->get('somcp_get_new_products_block');
$updateNewProducts = $registry->get('somcp_update_new_products_block');
if ($getNewProducts !== null && $updateNewProducts !== null && Module::isEnabled('ps_newproducts')) {
    $newProductsCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $newProductsRead] = $newProductsCall($getNewProducts, []);
    $demoNewProducts = (int) ($newProductsRead['products_to_display'] ?? 8);
    $newProductsTarget = $demoNewProducts === 4 ? 5 : 4;
    try {
        $calls += 3;
        [$result, $written] = $newProductsCall($updateNewProducts, ['products_to_display' => $newProductsTarget]);
        [, $readAgain] = $newProductsCall($getNewProducts, []);
        [$replay, $replayed] = $newProductsCall($updateNewProducts, $readAgain);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['block']['products_to_display'] ?? null) !== $newProductsTarget || ($readAgain['products_to_display'] ?? null) !== $newProductsTarget) {
            $failures[] = 'somcp_update_new_products_block (' . $newProductsTarget . ' products): expected it written and read again - ' . excerpt($result);
        } elseif (!empty($replay['isError']) || ($replayed['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_new_products_block (the read given back): expected no change - ' . excerpt($replay);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_new_products_block (' . $newProductsTarget . ' products, read again, the read given back changes nothing)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_new_products_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $newProductsCall($updateNewProducts, ['products_to_display' => $demoNewProducts > 0 ? $demoNewProducts : 8]);
    }
}

// The specials block changed (#540): the JSON scenario cannot read a write
// back nor put the value back, and the demo data differ between releases, so
// a number other than the one read first is written, read again through
// somcp_get_specials_block, the read given back as it is changes nothing,
// and the value read first is written back in a finally.
$getSpecials = $registry->get('somcp_get_specials_block');
$updateSpecials = $registry->get('somcp_update_specials_block');
if ($getSpecials !== null && $updateSpecials !== null && Module::isEnabled('ps_specials')) {
    $specialsCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $specialsRead] = $specialsCall($getSpecials, []);
    $demoSpecials = (int) ($specialsRead['products_to_display'] ?? 8);
    $specialsTarget = $demoSpecials === 4 ? 5 : 4;
    try {
        $calls += 3;
        [$result, $written] = $specialsCall($updateSpecials, ['products_to_display' => $specialsTarget]);
        [, $readAgain] = $specialsCall($getSpecials, []);
        [$replay, $replayed] = $specialsCall($updateSpecials, $readAgain);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['block']['products_to_display'] ?? null) !== $specialsTarget || ($readAgain['products_to_display'] ?? null) !== $specialsTarget) {
            $failures[] = 'somcp_update_specials_block (' . $specialsTarget . ' products): expected it written and read again - ' . excerpt($result);
        } elseif (!empty($replay['isError']) || ($replayed['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_specials_block (the read given back): expected no change - ' . excerpt($replay);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_specials_block (' . $specialsTarget . ' products, read again, the read given back changes nothing)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_specials_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $specialsCall($updateSpecials, ['products_to_display' => $demoSpecials > 0 ? $demoSpecials : 8]);
    }
}

// The top-sellers block changed (#538): the JSON scenario cannot read a write
// back nor put the value back, and the demo data differ between releases, so
// a number other than the one read first is written, read again through
// somcp_get_top_sellers_block, the read given back as it is changes nothing,
// and the value read first is written back in a finally.
$getTopSellers = $registry->get('somcp_get_top_sellers_block');
$updateTopSellers = $registry->get('somcp_update_top_sellers_block');
if ($getTopSellers !== null && $updateTopSellers !== null && Module::isEnabled('ps_bestsellers')) {
    $topSellersCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $topSellersRead] = $topSellersCall($getTopSellers, []);
    $demoTopSellers = (int) ($topSellersRead['products_to_display'] ?? 8);
    $topSellersTarget = $demoTopSellers === 4 ? 5 : 4;
    try {
        $calls += 3;
        [$result, $written] = $topSellersCall($updateTopSellers, ['products_to_display' => $topSellersTarget]);
        [, $readAgain] = $topSellersCall($getTopSellers, []);
        [$replay, $replayed] = $topSellersCall($updateTopSellers, $readAgain);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['block']['products_to_display'] ?? null) !== $topSellersTarget || ($readAgain['products_to_display'] ?? null) !== $topSellersTarget) {
            $failures[] = 'somcp_update_top_sellers_block (' . $topSellersTarget . ' products): expected it written and read again - ' . excerpt($result);
        } elseif (!empty($replay['isError']) || ($replayed['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_top_sellers_block (the read given back): expected no change - ' . excerpt($replay);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_top_sellers_block (' . $topSellersTarget . ' products, read again, the read given back changes nothing)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_top_sellers_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $topSellersCall($updateTopSellers, ['products_to_display' => $demoTopSellers > 0 ? $demoTopSellers : 8]);
    }
}

// The featured products block changed (#534): the JSON scenario cannot read
// a write back nor put the demo value back, so a number other than the one
// read first is written (4 would change nothing on a block already at 4),
// read again through somcp_get_featured_products_block, and the value read
// first written back in a finally.
$getFeatured = $registry->get('somcp_get_featured_products_block');
$updateFeatured = $registry->get('somcp_update_featured_products_block');
if ($getFeatured !== null && $updateFeatured !== null && Module::isEnabled('ps_featuredproducts')) {
    $featuredCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $featuredRead] = $featuredCall($getFeatured, []);
    $demoFeatured = (int) ($featuredRead['products_to_display'] ?? 8);
    $featuredTarget = $demoFeatured === 4 ? 5 : 4;
    try {
        $calls += 2;
        [$result, $written] = $featuredCall($updateFeatured, ['products_to_display' => $featuredTarget]);
        [, $readAgain] = $featuredCall($getFeatured, []);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true
            || ($written['block']['products_to_display'] ?? null) !== $featuredTarget || ($readAgain['products_to_display'] ?? null) !== $featuredTarget) {
            $failures[] = 'somcp_update_featured_products_block (' . $featuredTarget . ' products): expected it written and read again - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_featured_products_block (' . $featuredTarget . ' products, read again by somcp_get_featured_products_block)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_featured_products_block: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        $featuredCall($updateFeatured, ['products_to_display' => $demoFeatured > 0 ? $demoFeatured : 8]);
    }
}

// A reassurance block changed and put back (#531): the JSON scenario cannot
// read a write back nor put the demo title back, so the English title of
// block 1 is read, Secure payment written and read again, and the title read
// first written back in a finally.
$updateReassuranceBlock = $registry->get('somcp_update_reassurance_block');
if ($listReassurance !== null && $updateReassuranceBlock !== null && isset($blockCall)) {
    ++$calls;
    [, $before] = $blockCall($listReassurance, ['language' => 'en']);
    $firstTitle = '';
    foreach (is_array($before['blocks'] ?? null) ? $before['blocks'] : [] as $row) {
        if ((int) ($row['id_block'] ?? 0) === 1) {
            $firstTitle = (string) ($row['title'] ?? '');
        }
    }
    if ($firstTitle !== '') {
        try {
            $calls += 2;
            [$result, $written] = $blockCall($updateReassuranceBlock, ['id_block' => 1, 'title' => 'Secure payment', 'language' => 'en']);
            [, $after] = $blockCall($listReassurance, ['language' => 'en']);
            $readTitle = '';
            foreach (is_array($after['blocks'] ?? null) ? $after['blocks'] : [] as $row) {
                if ((int) ($row['id_block'] ?? 0) === 1) {
                    $readTitle = (string) ($row['title'] ?? '');
                }
            }
            if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || $readTitle !== 'Secure payment') {
                $failures[] = 'somcp_update_reassurance_block (the English title of block 1): expected it written and read back - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_reassurance_block (the English title of block 1, read back)');
            }
        } catch (Throwable $e) {
            $failures[] = 'somcp_update_reassurance_block: ' . get_class($e) . ' - ' . $e->getMessage();
        } finally {
            ++$calls;
            $blockCall($updateReassuranceBlock, ['id_block' => 1, 'title' => $firstTitle, 'language' => 'en']);
        }
    } else {
        $failures[] = 'somcp_list_reassurance_blocks (block 1 in English): expected a title - ' . json_encode($before);
    }
}

// The custom text block changed (#508): the JSON scenario cannot give a read
// back nor put the demo text back, so the read is given back unchanged, a text
// is written and read again, and the demo text is written back in a finally.
$getCustomText = $registry->get('somcp_get_custom_text');
$updateCustomText = $registry->get('somcp_update_custom_text');
if ($getCustomText !== null && $updateCustomText !== null && Module::isEnabled('ps_customtext')) {
    $textCall = static function ($tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => [],
        ]);
        $decoded = json_decode(trim((string) ($result['content'][0]['text'] ?? '')), true);

        return [$result, is_array($decoded) ? $decoded : []];
    };
    ++$calls;
    [, $read] = $textCall($getCustomText, ['language' => 'en']);
    $demoText = (string) ($read['text'] ?? '');
    try {
        ++$calls;
        [$result, $same] = $textCall($updateCustomText, $read);
        if (!empty($result['isError']) || ($same['changed'] ?? null) !== false) {
            $failures[] = 'somcp_update_custom_text (the read given back): expected changed false - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_custom_text (the read given back, nothing written)');
        }
        ++$calls;
        [$result, $written] = $textCall($updateCustomText, ['languages' => ['en'], 'text' => ['en' => '<p>somcp test</p>']]);
        ++$calls;
        [, $again] = $textCall($getCustomText, ['language' => 'en']);
        if (!empty($result['isError']) || ($written['changed'] ?? null) !== true || ($again['text'] ?? null) !== '<p>somcp test</p>') {
            $failures[] = 'somcp_update_custom_text (a new text): expected it written and read back - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_update_custom_text (a new text, read back)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_custom_text: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        if ($demoText !== '') {
            $textCall($updateCustomText, ['languages' => ['en'], 'text' => ['en' => $demoText]]);
        }
    }
}

// A carrier deleted (#321): the JSON scenario cannot read the default carrier
// of the shop nor delete a carrier it made. The default carrier is refused,
// then a throwaway carrier no order uses is really removed and not found again.
// No demo carrier is deleted, so the tools after this one keep them.
$deleteCarrier = $registry->get('somcp_delete_carrier');
if ($deleteCarrier !== null && isset($carrierCall)) {
    $calls += 3;
    $idThrowaway = 0;
    try {
        $idDefault = (int) Configuration::get('PS_CARRIER_DEFAULT');
        [$result, $text] = $carrierCall($deleteCarrier, ['id_carrier' => $idDefault]);
        if (empty($result['isError']) || strpos($text, '- id_carrier: ') === false || strpos($text, 'default carrier') === false) {
            $failures[] = 'somcp_delete_carrier (the default carrier): expected a refusal - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'error', 'somcp_delete_carrier (the default carrier, refused)');
        }

        $throwaway = new Carrier();
        $throwaway->name = 'somcp test';
        $throwaway->active = false;
        $throwaway->delay = [];
        foreach (Language::getIDs(false) as $idLang) {
            $throwaway->delay[(int) $idLang] = 'somcp test';
        }
        if ($throwaway->add()) {
            $idThrowaway = (int) $throwaway->id;
        }
        [$result, $text] = $carrierCall($deleteCarrier, ['id_carrier' => $idThrowaway]);
        $left = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'carrier` WHERE `id_carrier` = ' . $idThrowaway
        );
        if ($idThrowaway === 0 || !empty($result['isError']) || strpos($text, '"deleted": true') === false
            || strpos($text, '"kept_for_orders": false') === false || $left !== 0) {
            $failures[] = 'somcp_delete_carrier (a carrier no order uses): expected it removed - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_delete_carrier (a carrier no order uses, removed)');
            $idGone = $idThrowaway;
            $idThrowaway = 0;
            [$result, $text] = $carrierCall($deleteCarrier, ['id_carrier' => $idGone]);
            if (empty($result['isError']) || strpos($text, '- id_carrier: no carrier of this shop has the identifier ' . $idGone) === false) {
                $failures[] = 'somcp_delete_carrier (the same call again): expected not found - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'error', 'somcp_delete_carrier (the same call again, not found)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_delete_carrier (a carrier deleted): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Left behind only when the tool failed: removed so the tools after
        // this one see the demo carriers alone.
        if ($idThrowaway > 0) {
            $throwaway = new Carrier($idThrowaway);
            if (Validate::isLoadedObject($throwaway)) {
                $throwaway->delete();
            }
        }
    }
}

// The tax options changed and put back (#312): the JSON scenario cannot read
// the options first and give them back, and a change it made would stay for
// the tools after it. The read of somcp_get_tax_options is given back as it
// is (nothing written), one field changed, the same call again, the ecotax
// switched on and off, then every value given back and read again. On
// PrestaShop 8 the product scenarios leave a product carrying an ecotax, so
// the switch off is refused without the confirmation, then confirmed; the
// ecotax the core wipes is written back afterwards for the tools after it.
$getTaxOptions = $registry->get('somcp_get_tax_options');
$updateTaxOptions = $registry->get('somcp_update_tax_options');
if ($getTaxOptions !== null && $updateTaxOptions !== null) {
    $optionsCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return [$result, $text];
    };
    $optionKeys = ['PS_TAX', 'PS_TAX_DISPLAY', 'PS_TAX_ADDRESS_TYPE', 'PS_USE_ECOTAX', 'PS_ECOTAX_TAX_RULES_GROUP_ID'];
    $idShopOptions = (int) $context->shop->id;
    $idGroupOptions = (int) Shop::getGroupFromShop($idShopOptions);
    $optionsWere = [];
    foreach ($optionKeys as $key) {
        $optionsWere[$key] = Configuration::get($key, null, $idGroupOptions, $idShopOptions);
    }
    // Read as the tool counts them, and kept to be written back in finally.
    $ecotaxProducts = Db::getInstance()->executeS(
        'SELECT `id_product`, `ecotax` FROM `' . _DB_PREFIX_ . 'product` WHERE `ecotax` > 0'
    ) ?: [];
    $ecotaxShops = Db::getInstance()->executeS(
        'SELECT `id_product`, `id_shop`, `ecotax` FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `ecotax` > 0'
    ) ?: [];
    $carryingEcotax = count(array_filter($ecotaxShops, static function (array $row) use ($idShopOptions): bool {
        return (int) $row['id_shop'] === $idShopOptions;
    }));
    $calls += $carryingEcotax > 0 ? 8 : 7;
    try {
        [$result, $text] = $optionsCall($getTaxOptions, []);
        $read = json_decode(trim($text), true);
        if (!empty($result['isError']) || !is_array($read)) {
            $failures[] = 'somcp_update_tax_options (the options read first): expected them read - ' . excerpt($result);
        } else {
            $other = ($read['based_on'] ?? '') === 'invoice_address' ? 'delivery_address' : 'invoice_address';
            $steps = [
                'the read given back as it is, nothing written' => [$read, ['"changed": false', 'Nothing was written.']],
                'Based on changed' => [['based_on' => $other], ['"changed": true', '"field": "based_on"', '"new": "' . $other . '"']],
                'the same call again, nothing written' => [['based_on' => $other], ['"changed": false']],
                'the ecotax on' => [['use_ecotax' => true, 'ecotax_id_tax_rules_group' => 0], ['"changed": true', '"use_ecotax": true']],
            ];
            if ($carryingEcotax > 0) {
                $steps['the ecotax off unconfirmed, a product carrying one'] = [['use_ecotax' => false], ['Nothing was changed', 'reset_product_ecotax: true to confirm'], true];
                $steps['the ecotax off, confirmed'] = [['use_ecotax' => false, 'reset_product_ecotax' => true], ['"changed": true', '"field": "use_ecotax"', '"products_reset": ']];
            } else {
                $steps['the ecotax off, no product carrying one'] = [['use_ecotax' => false], ['"changed": true', '"field": "use_ecotax"']];
            }
            $steps['every value given back'] = [$read, []];
            foreach ($steps as $why => $step) {
                [$arguments, $needles] = $step;
                $refusal = $step[2] ?? false;
                [$result, $text] = $optionsCall($updateTaxOptions, $arguments);
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (empty($result['isError']) === $refusal || $missing !== []) {
                    $failures[] = 'somcp_update_tax_options (' . $why . '): expected ' . ($refusal ? 'refused' : 'ok') . ' with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_tax_options (' . $why . ')');
                }
            }
            [$result, $text] = $optionsCall($getTaxOptions, []);
            $again = json_decode(trim($text), true);
            if (!is_array($again) || $again != $read) {
                $failures[] = 'somcp_update_tax_options (read again): expected the options as read at the start - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_tax_options (read again, as at the start)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_tax_options: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the demo options.
        foreach ($optionsWere as $key => $value) {
            // A key the shop never had is left out, as the test never writes it.
            if ($value !== false) {
                Configuration::updateValue($key, $value, false, $idGroupOptions, $idShopOptions);
            }
        }
        // The confirmed switch off set every ecotax to 0, which no tool can
        // give back: the stored amounts are written back as they were read.
        foreach ($ecotaxProducts as $row) {
            Db::getInstance()->update('product', ['ecotax' => (float) $row['ecotax']], '`id_product` = ' . (int) $row['id_product']);
        }
        foreach ($ecotaxShops as $row) {
            Db::getInstance()->update('product_shop', ['ecotax' => (float) $row['ecotax']], '`id_product` = ' . (int) $row['id_product'] . ' AND `id_shop` = ' . (int) $row['id_shop']);
        }
    }
}

// The country options (#375) switched on, the same call again, then put
// back: a JSON scenario cannot put the option back whatever happens, and the
// scenarios after it read the option of a fresh shop.
$updateCountryOptions = $registry->get('somcp_update_country_options');
if ($updateCountryOptions !== null) {
    $idShopCountry = (int) $context->shop->id;
    $idGroupCountry = (int) Shop::getGroupFromShop($idShopCountry);
    $restrictWas = Configuration::get('PS_RESTRICT_DELIVERED_COUNTRIES', null, $idGroupCountry, $idShopCountry);
    $calls += 2;
    try {
        $steps = [
            'the restriction switched on' => ['"changed": true', '"field": "restrict_to_carriers"', '"new": true'],
            'the same call again, nothing written' => ['"changed": false', 'Nothing was written.'],
        ];
        foreach ($steps as $why => $needles) {
            $result = SomcpToolRegistry::run($updateCountryOptions, ['restrict_to_carriers' => true], [
                'id_shop' => $idShopCountry,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $updateCountryOptions->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => ['restrict_to_carriers' => true],
            ]);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }
            $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                return strpos($text, $needle) === false;
            });
            if (!empty($result['isError']) || $missing !== []) {
                $failures[] = 'somcp_update_country_options (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_country_options (' . $why . ')');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_country_options: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the option of a
        // fresh shop, false when it was never stored.
        Configuration::updateValue('PS_RESTRICT_DELIVERED_COUNTRIES', (int) $restrictWas, false, $idGroupCountry, $idShopCountry);
    }
}

// The localization settings (#383): the read given back whole writes
// nothing, then the time zone is changed and put back. A JSON scenario cannot
// give back what the read answered, nor put the time zone back whatever
// happens, and the tools after this one date things in it.
$getLocalization = $registry->get('somcp_get_localization_settings');
$updateLocalization = $registry->get('somcp_update_localization_settings');
if ($getLocalization !== null && $updateLocalization !== null) {
    $idShopLocal = (int) $context->shop->id;
    $idGroupLocal = (int) Shop::getGroupFromShop($idShopLocal);
    $timezoneWas = Configuration::get('PS_TIMEZONE', null, $idGroupLocal, $idShopLocal);
    $localContext = static function (SomcpTool $tool, array $arguments) use ($idShopLocal, $employee, $context): array {
        return [
            'id_shop' => $idShopLocal,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 4;
    try {
        $read = SomcpToolRegistry::run($getLocalization, [], $localContext($getLocalization, []));
        $decoded = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($decoded) || !isset($decoded['localization']) || !is_array($decoded['localization'])) {
            $failures[] = 'somcp_update_localization_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $whole = $decoded['localization'] + ['language' => $decoded['language'] ?? ''];
            $timezone = $decoded['localization']['timezone'] === 'Europe/Paris' ? 'Europe/Berlin' : 'Europe/Paris';
            $steps = [
                ['the read given back whole, nothing written', $whole, ['"changed": false', 'Nothing was written.']],
                ['the time zone changed', ['timezone' => $timezone], ['"changed": true', '"field": "timezone"', '"new": "' . $timezone . '"']],
                ['the time zone put back', ['timezone' => $decoded['localization']['timezone']], ['"changed": true', '"field": "timezone"']],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateLocalization, $arguments, $localContext($updateLocalization, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_localization_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_localization_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_localization_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the time zone of a
        // fresh shop; a key it never had stays unwritten.
        if ($timezoneWas !== false) {
            Configuration::updateValue('PS_TIMEZONE', $timezoneWas, false, $idGroupLocal, $idShopLocal);
        }
    }
}

// The shipping preferences (#392): the read given back whole writes
// nothing, then Order by is turned to the other value and put back. A JSON
// scenario cannot give back what the read answered, nor put the setting back
// whatever happens, and the carrier tools after this one list in that order.
$getShipping = $registry->get('somcp_get_shipping_preferences');
$updateShipping = $registry->get('somcp_update_shipping_preferences');
if ($getShipping !== null && $updateShipping !== null) {
    $idShopShipping = (int) $context->shop->id;
    $idGroupShipping = (int) Shop::getGroupFromShop($idShopShipping);
    $orderWas = Configuration::get('PS_CARRIER_DEFAULT_ORDER', null, $idGroupShipping, $idShopShipping);
    $shippingContext = static function (SomcpTool $tool, array $arguments) use ($idShopShipping, $employee, $context): array {
        return [
            'id_shop' => $idShopShipping,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 4;
    try {
        $read = SomcpToolRegistry::run($getShipping, [], $shippingContext($getShipping, []));
        $decoded = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($decoded) || !isset($decoded['carrier_order'])) {
            $failures[] = 'somcp_update_shipping_preferences (the preferences read first): expected them read - ' . excerpt($read);
        } else {
            $other = $decoded['carrier_order'] === 'ascending' ? 'descending' : 'ascending';
            $steps = [
                ['the read given back whole, nothing written', $decoded, ['"changed": false', 'Nothing was written.']],
                ['Order by turned to the other value', ['carrier_order' => $other], ['"changed": true', '"field": "carrier_order"', '"new": "' . $other . '"']],
                ['Order by put back', ['carrier_order' => $decoded['carrier_order']], ['"changed": true', '"field": "carrier_order"']],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateShipping, $arguments, $shippingContext($updateShipping, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_shipping_preferences (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_shipping_preferences (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_shipping_preferences: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the order of a
        // fresh shop; a key it never had stays unwritten.
        if ($orderWas !== false) {
            Configuration::updateValue('PS_CARRIER_DEFAULT_ORDER', $orderWas, false, $idGroupShipping, $idShopShipping);
        }
    }
}

// The payment restrictions (#396, #397): the read of ps_checkpayment given
// back whole writes nothing, then its groups are set to 1 and 2 and France is
// added to its countries, or taken out where the installer already gave it
// France (a fresh shop gives a payment module its active countries), read
// back, and put back to what was read. A JSON scenario cannot give back what the read
// answered, nor put the rows back whatever happens, and the checkout of the
// order tools after this one offers the module by these rows.
$getPayment = $registry->get('somcp_get_payment_preferences');
$updatePayment = $registry->get('somcp_update_payment_restrictions');
if ($getPayment !== null && $updatePayment !== null) {
    $idShopPayment = (int) $context->shop->id;
    $idModulePayment = (int) Module::getModuleIdByName('ps_checkpayment');
    $paymentRowsWere = [];
    foreach (['group' => 'id_group', 'country' => 'id_country'] as $paymentType => $paymentColumn) {
        $paymentRowsWere[$paymentType] = array_map('intval', array_column(Db::getInstance()->executeS(
            'SELECT `' . $paymentColumn . '` FROM `' . _DB_PREFIX_ . 'module_' . $paymentType . '` WHERE `id_module` = '
            . $idModulePayment . ' AND `id_shop` = ' . $idShopPayment
        ) ?: [], $paymentColumn));
    }
    // Found by its ISO code rather than written as 8, as a fresh shop numbers it.
    $idFrance = (int) Country::getByIso('FR');
    $paymentContext = static function (SomcpTool $tool, array $arguments) use ($idShopPayment, $employee, $context): array {
        return [
            'id_shop' => $idShopPayment,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 4;
    try {
        $read = SomcpToolRegistry::run($getPayment, ['name' => 'ps_checkpayment'], $paymentContext($getPayment, ['name' => 'ps_checkpayment']));
        $decoded = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        $module = is_array($decoded) ? ($decoded['payment_modules'][0] ?? null) : null;
        if (!empty($read['isError']) || !is_array($module) || $idModulePayment === 0) {
            $failures[] = 'somcp_update_payment_restrictions (the module read first): expected it read - ' . excerpt($read);
        } else {
            $steps = [
                ['the read given back whole, nothing written', $module, ['"changed": false', 'Nothing was written.']],
                ['the groups set to 1 and 2', ['name' => 'ps_checkpayment', 'groups' => [1, 2]], ['"changed": true', '"field": "groups"', '"id_group": 2']],
                in_array($idFrance, $paymentRowsWere['country'], true)
                    ? ['France taken out of the countries', ['name' => 'ps_checkpayment', 'countries' => array_values(array_diff($paymentRowsWere['country'], [$idFrance]))], ['"changed": true', '"field": "countries"']]
                    : ['France added to the countries', ['name' => 'ps_checkpayment', 'countries' => array_merge($paymentRowsWere['country'], [$idFrance])], ['"changed": true', '"field": "countries"', '"iso_code": "FR"']],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updatePayment, $arguments, $paymentContext($updatePayment, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_payment_restrictions (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_payment_restrictions (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_payment_restrictions: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the groups of a
        // fresh shop.
        if ($idModulePayment > 0) {
            foreach ($paymentRowsWere as $paymentType => $paymentIds) {
                SomcpToolUpdatePaymentRestrictions::replace($paymentType, $idModulePayment, $idShopPayment, $paymentIds);
            }
        }
    }
}

// The e-mail settings (#398, #399): the read given back whole writes
// nothing, then Log Emails is turned to the other value, read back, and put
// back whatever happens. A JSON scenario cannot give back what the read
// answered. The method is never changed: the CI shops would stop sending the
// e-mails other tests read.
$getEmail = $registry->get('somcp_get_email_settings');
$updateEmail = $registry->get('somcp_update_email_settings');
if ($getEmail !== null && $updateEmail !== null) {
    $idShopEmail = (int) $context->shop->id;
    $idShopGroupEmail = (int) Shop::getGroupFromShop($idShopEmail);
    $logEmailsWas = Configuration::get('PS_LOG_EMAILS', null, $idShopGroupEmail, $idShopEmail);
    $emailContext = static function (SomcpTool $tool, array $arguments) use ($idShopEmail, $employee, $context): array {
        return [
            'id_shop' => $idShopEmail,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 3;
    try {
        $read = SomcpToolRegistry::run($getEmail, [], $emailContext($getEmail, []));
        $settings = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($settings) || !array_key_exists('log_emails', $settings)) {
            $failures[] = 'somcp_update_email_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $toggled = !$settings['log_emails'];
            $steps = [
                ['the read given back whole, nothing written', $settings, ['"changed": false', 'Nothing was written.']],
                ['Log Emails turned to the other value', ['log_emails' => $toggled], ['"changed": true', '"field": "log_emails"', '"log_emails": ' . ($toggled ? 'true' : 'false')]],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateEmail, $arguments, $emailContext($updateEmail, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_email_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_email_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_email_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the e-mail log as
        // the shop had it.
        Configuration::updateValue('PS_LOG_EMAILS', $logEmailsWas, false, $idShopGroupEmail, $idShopEmail);
    }
}

// The order settings (#400, #401): the read given back whole writes nothing,
// then Offer recycled packaging is turned to the other value, read back, and
// put back whatever happens. A JSON scenario cannot give back what the read
// answered, and the checkout of the order tools after this one reads it.
$getOrderSettings = $registry->get('somcp_get_order_settings');
$updateOrderSettings = $registry->get('somcp_update_order_settings');
if ($getOrderSettings !== null && $updateOrderSettings !== null) {
    $idShopOrderSettings = (int) $context->shop->id;
    $idShopGroupOrderSettings = (int) Shop::getGroupFromShop($idShopOrderSettings);
    $recycledWas = Configuration::get('PS_RECYCLABLE_PACK', null, $idShopGroupOrderSettings, $idShopOrderSettings);
    $orderSettingsContext = static function (SomcpTool $tool, array $arguments) use ($idShopOrderSettings, $employee, $context): array {
        return [
            'id_shop' => $idShopOrderSettings,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 4;
    try {
        $read = SomcpToolRegistry::run($getOrderSettings, [], $orderSettingsContext($getOrderSettings, []));
        $settings = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($settings) || !array_key_exists('recycled_packaging', $settings)) {
            $failures[] = 'somcp_update_order_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $toggled = !$settings['recycled_packaging'];
            $steps = [
                ['the read given back whole, nothing written', $settings, ['"changed": false', 'Nothing was written.']],
                ['Offer recycled packaging turned to the other value', ['recycled_packaging' => $toggled], ['"changed": true', '"field": "recycled_packaging"', '"recycled_packaging": ' . ($toggled ? 'true' : 'false')]],
                ['Offer recycled packaging put back', ['recycled_packaging' => !$toggled], ['"changed": true', '"field": "recycled_packaging"', '"recycled_packaging": ' . ($toggled ? 'false' : 'true')]],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateOrderSettings, $arguments, $orderSettingsContext($updateOrderSettings, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_order_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_order_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_order_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the recycled
        // packaging as the shop had it; a key it never had stays unwritten.
        if ($recycledWas !== false) {
            Configuration::updateValue('PS_RECYCLABLE_PACK', $recycledWas, false, $idShopGroupOrderSettings, $idShopOrderSettings);
        }
    }
}

// The product settings (#408, #409, #410): the read given back whole writes
// nothing, then Products per page is set to 13 and the English label of
// out-of-stock products with denied backorders to "Somcp out", each read back
// and put back whatever happens. Catalog mode is never turned on, and stock
// management and out-of-stock ordering never change: the order and stock
// tools after this one rely on them.
$getProductSettings = $registry->get('somcp_get_product_settings');
$updateProductSettings = $registry->get('somcp_update_product_settings');
if ($getProductSettings !== null && $updateProductSettings !== null) {
    $idShopProductSettings = (int) $context->shop->id;
    $idShopGroupProductSettings = (int) Shop::getGroupFromShop($idShopProductSettings);
    $perPageWas = Configuration::get('PS_PRODUCTS_PER_PAGE', null, $idShopGroupProductSettings, $idShopProductSettings);
    $idLangEnProductSettings = (int) Language::getIdByIso('en');
    $deniedWas = $idLangEnProductSettings > 0
        ? Configuration::get('PS_LABEL_OOS_PRODUCTS_BOD', $idLangEnProductSettings, $idShopGroupProductSettings, $idShopProductSettings)
        : false;
    $productSettingsContext = static function (SomcpTool $tool, array $arguments) use ($idShopProductSettings, $employee, $context): array {
        return [
            'id_shop' => $idShopProductSettings,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += $deniedWas !== false ? 4 : 3;
    try {
        $read = SomcpToolRegistry::run($getProductSettings, [], $productSettingsContext($getProductSettings, []));
        $settings = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($settings) || !array_key_exists('products_per_page', $settings)) {
            $failures[] = 'somcp_update_product_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $perPage = (int) $settings['products_per_page'] === 13 ? 14 : 13;
            $steps = [
                ['the read given back whole, nothing written', $settings, ['"changed": false', 'Nothing was written.']],
                ['Products per page changed', ['products_per_page' => $perPage], ['"changed": true', '"field": "products_per_page"', '"products_per_page": ' . $perPage]],
            ];
            if ($deniedWas !== false) {
                $denied = (string) $deniedWas === 'Somcp out' ? 'Somcp out again' : 'Somcp out';
                $steps[] = [
                    'a stock label changed in one language',
                    ['languages' => ['en'], 'label_backorders_denied' => ['en' => $denied]],
                    ['"changed": true', '"field": "label_backorders_denied"', '"language": "en"', '"new": "' . $denied . '"', '"en": "' . $denied . '"'],
                ];
            }
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateProductSettings, $arguments, $productSettingsContext($updateProductSettings, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_product_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_product_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_product_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the lists as the
        // shop had them.
        if ($perPageWas !== false) {
            Configuration::updateValue('PS_PRODUCTS_PER_PAGE', $perPageWas, false, $idShopGroupProductSettings, $idShopProductSettings);
        }
        if ($deniedWas !== false) {
            Configuration::updateValue('PS_LABEL_OOS_PRODUCTS_BOD', [$idLangEnProductSettings => (string) $deniedWas], false, $idShopGroupProductSettings, $idShopProductSettings);
        }
    }
}

// The customer settings (#411, #412): the read given back whole writes
// nothing, then Re-display cart at login is turned to the other value, read
// back, and put back whatever happens. B2B mode is never changed: the
// customer tools after this one read it.
$getCustomerSettings = $registry->get('somcp_get_customer_settings');
$updateCustomerSettings = $registry->get('somcp_update_customer_settings');
if ($getCustomerSettings !== null && $updateCustomerSettings !== null) {
    $idShopCustomerSettings = (int) $context->shop->id;
    $idShopGroupCustomerSettings = (int) Shop::getGroupFromShop($idShopCustomerSettings);
    // No row on a fresh shop reads false; putting it back as 0 is read the
    // same way by the core and by the tools after this one.
    $cartFollowingWas = Configuration::get('PS_CART_FOLLOWING', null, $idShopGroupCustomerSettings, $idShopCustomerSettings);
    $customerSettingsContext = static function (SomcpTool $tool, array $arguments) use ($idShopCustomerSettings, $employee, $context): array {
        return [
            'id_shop' => $idShopCustomerSettings,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 3;
    try {
        $read = SomcpToolRegistry::run($getCustomerSettings, [], $customerSettingsContext($getCustomerSettings, []));
        $settings = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($settings) || !array_key_exists('redisplay_cart_at_login', $settings)) {
            $failures[] = 'somcp_update_customer_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $cartFollowing = !$settings['redisplay_cart_at_login'];
            $steps = [
                ['the read given back whole, nothing written', $settings, ['"changed": false', 'Nothing was written.']],
                ['Re-display cart at login changed', ['redisplay_cart_at_login' => $cartFollowing], ['"changed": true', '"field": "redisplay_cart_at_login"', '"redisplay_cart_at_login": ' . ($cartFollowing ? 'true' : 'false')]],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateCustomerSettings, $arguments, $customerSettingsContext($updateCustomerSettings, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_customer_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_customer_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_customer_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the cart setting
        // as the shop had it.
        Configuration::updateValue('PS_CART_FOLLOWING', (int) $cartFollowingWas, false, $idShopGroupCustomerSettings, $idShopCustomerSettings);
    }
}

// The localization pack (#389): the units of the pack of the default country
// are imported, then the units read before are put back. A JSON scenario
// cannot put them back whatever happens, and an import of states or taxes
// would change the shop for good, so only the units are imported.
$importPack = $registry->get('somcp_import_localization_pack');
if ($importPack !== null) {
    $idShopPack = (int) $context->shop->id;
    $unitKeys = ['PS_WEIGHT_UNIT', 'PS_VOLUME_UNIT', 'PS_DIMENSION_UNIT', 'PS_BASE_DISTANCE_UNIT', 'PS_DISTANCE_UNIT'];
    // Read as the core writes them: _installUnits() saves every key for the
    // whole installation.
    $unitsWere = [];
    foreach ($unitKeys as $key) {
        $unitsWere[$key] = Configuration::get($key, null, 0, 0);
    }
    $packIso = Tools::strtolower((string) Country::getIsoById((int) Configuration::get('PS_COUNTRY_DEFAULT')));
    $arguments = ['country' => $packIso, 'content' => ['units']];
    ++$calls;
    try {
        $result = SomcpToolRegistry::run($importPack, $arguments, [
            'id_shop' => $idShopPack,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $importPack->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = (string) ($result['content'][0]['text'] ?? '');
        if (!empty($result['isError']) || strpos($text, '"changed":') === false || strpos($text, '"kept":') === false) {
            $failures[] = 'somcp_import_localization_pack (the units of ' . $packIso . '): expected ok - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_import_localization_pack (the units of ' . $packIso . ')');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_import_localization_pack: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the units of a
        // fresh shop; a key it never had stays unwritten.
        foreach ($unitsWere as $key => $value) {
            if ($value !== false) {
                Configuration::updateValue($key, $value);
            }
        }
    }
}

// The general settings (#386): the read given back whole writes nothing,
// then Display suppliers is turned over and put back. A JSON scenario cannot
// give back what the read answered, nor put the switch back whatever
// happens, and the storefront tests after this one read that page.
$getGeneral = $registry->get('somcp_get_general_settings');
$updateGeneral = $registry->get('somcp_update_general_settings');
if ($getGeneral !== null && $updateGeneral !== null) {
    $idShopGeneral = (int) $context->shop->id;
    $idGroupGeneral = (int) Shop::getGroupFromShop($idShopGeneral);
    $suppliersWas = Configuration::get('PS_DISPLAY_SUPPLIERS', null, $idGroupGeneral, $idShopGeneral);
    $generalContext = static function (SomcpTool $tool, array $arguments) use ($idShopGeneral, $employee, $context): array {
        return [
            'id_shop' => $idShopGeneral,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 4;
    try {
        $read = SomcpToolRegistry::run($getGeneral, [], $generalContext($getGeneral, []));
        $decoded = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($decoded) || !array_key_exists('display_suppliers', $decoded)) {
            $failures[] = 'somcp_update_general_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $suppliers = (bool) $decoded['display_suppliers'];
            $steps = [
                ['the read given back whole, nothing written', $decoded, ['"changed": false', 'Nothing was written.']],
                ['Display suppliers turned over', ['display_suppliers' => !$suppliers], ['"changed": true', '"field": "display_suppliers"', '"new": ' . ($suppliers ? 'false' : 'true')]],
                ['Display suppliers put back', ['display_suppliers' => $suppliers], ['"changed": true', '"field": "display_suppliers"', '"new": ' . ($suppliers ? 'true' : 'false')]],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateGeneral, $arguments, $generalContext($updateGeneral, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_general_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_general_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_general_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the switch of a
        // fresh shop; a key it never had stays unwritten.
        if ($suppliersWas !== false) {
            Configuration::updateValue('PS_DISPLAY_SUPPLIERS', $suppliersWas, false, $idGroupGeneral, $idShopGeneral);
        }
    }
}

// The maintenance settings (#388): the read given back whole writes nothing,
// then the text of the default language is changed and put back. Enable
// store is never turned off here: the storefront tests after this one read
// the shop as a visitor.
$getMaintenance = $registry->get('somcp_get_maintenance_settings');
$updateMaintenance = $registry->get('somcp_update_maintenance_settings');
if ($getMaintenance !== null && $updateMaintenance !== null) {
    $idShopMaintenance = (int) $context->shop->id;
    $idGroupMaintenance = (int) Shop::getGroupFromShop($idShopMaintenance);
    $idLangMaintenance = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShopMaintenance);
    $isoMaintenance = Tools::strtolower((string) Language::getIsoById($idLangMaintenance));
    $textWas = Configuration::get('PS_MAINTENANCE_TEXT', $idLangMaintenance, $idGroupMaintenance, $idShopMaintenance);
    $maintenanceContext = static function (SomcpTool $tool, array $arguments) use ($idShopMaintenance, $employee, $context): array {
        return [
            'id_shop' => $idShopMaintenance,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ];
    };
    $calls += 4;
    try {
        $read = SomcpToolRegistry::run($getMaintenance, [], $maintenanceContext($getMaintenance, []));
        $decoded = json_decode((string) ($read['content'][0]['text'] ?? ''), true);
        if (!empty($read['isError']) || !is_array($decoded) || !isset($decoded['maintenance_text'][$isoMaintenance])) {
            $failures[] = 'somcp_update_maintenance_settings (the settings read first): expected them read - ' . excerpt($read);
        } else {
            $original = (string) $decoded['maintenance_text'][$isoMaintenance];
            $steps = [
                ['the read given back whole, nothing written', $decoded, ['"changed": false', 'Nothing was written.']],
                ['the text of the default language changed', ['languages' => [$isoMaintenance], 'maintenance_text' => 'Back soon, the shop tests are running.'], ['"changed": true', '"field": "maintenance_text"', '"language": "' . $isoMaintenance . '"', 'Back soon, the shop tests are running.']],
                ['the text put back', ['languages' => [$isoMaintenance], 'maintenance_text' => [$isoMaintenance => $original]], ['"changed": true', '"field": "maintenance_text"', '"language": "' . $isoMaintenance . '"']],
            ];
            foreach ($steps as [$why, $arguments, $needles]) {
                $result = SomcpToolRegistry::run($updateMaintenance, $arguments, $maintenanceContext($updateMaintenance, $arguments));
                $text = '';
                foreach ($result['content'] ?? [] as $block) {
                    $text .= (string) ($block['text'] ?? '') . "\n";
                }
                $missing = array_filter($needles, static function (string $needle) use ($text): bool {
                    return strpos($text, $needle) === false;
                });
                if (!empty($result['isError']) || $missing !== []) {
                    $failures[] = 'somcp_update_maintenance_settings (' . $why . '): expected ok with ' . implode(', ', $missing) . ' - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_maintenance_settings (' . $why . ')');
                }
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_update_maintenance_settings: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Whatever happened, the tools after this one find the text of a
        // fresh shop; a text it never had stays unwritten.
        if ($textWas !== false) {
            Configuration::updateValue('PS_MAINTENANCE_TEXT', [$idLangMaintenance => (string) $textWas], true, $idGroupMaintenance, $idShopMaintenance);
        }
    }
}

// A supplier description too long for its column (#333): a JSON scenario
// cannot hold a 65 KB string in a readable way. On PrestaShop 8 the class
// declares no size and the text column would cut the description without a
// word, so the tool refuses it with the reason; on 9 the declared size keeps
// it in. The name, address and city are left out, so neither version creates
// anything and nothing is left behind.
$createSupplier = $registry->get('somcp_create_supplier');
if ($createSupplier !== null) {
    $calls += 1;
    try {
        $arguments = ['languages' => ['en'], 'description' => ['en' => '<p>' . str_repeat('a', 65536) . '</p>']];
        $result = SomcpToolRegistry::run($createSupplier, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $createSupplier->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $needles = ['Nothing was created', 'name: required, the supplier name'];
        if (empty(Supplier::$definition['fields']['description']['size'])) {
            $needles[] = 'description (en): longer than the 65535 bytes this shop can store';
        }
        $missing = array_filter($needles, static function (string $needle) use ($text): bool {
            return strpos($text, $needle) === false;
        });
        if (empty($result['isError']) || $missing !== []) {
            $failures[] = 'somcp_create_supplier (a description too long for the shop): expected a refusal with ' . implode(', ', $missing) . ' - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'error', 'somcp_create_supplier (a description too long for the shop, refused)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_supplier (a description too long for the shop): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// The same for a product description (#334): the missing price keeps 9.0.0
// from creating a product, so nothing is left behind on either version.
$createProduct = $registry->get('somcp_create_product');
if ($createProduct !== null) {
    $calls += 1;
    try {
        $arguments = [
            'languages' => ['en'],
            'basics' => ['name' => ['en' => 'Somcp long description'], 'description' => ['en' => '<p>' . str_repeat('a', 65536) . '</p>']],
            'pricing' => [],
        ];
        $result = SomcpToolRegistry::run($createProduct, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $createProduct->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        $needles = ['pricing.price_tax_excl: required, the selling price tax excluded'];
        if (empty(Product::$definition['fields']['description']['size'])) {
            $needles[] = 'basics.description (en): longer than the 65535 bytes this shop can store';
        }
        $missing = array_filter($needles, static function (string $needle) use ($text): bool {
            return strpos($text, $needle) === false;
        });
        if (empty($result['isError']) || $missing !== []) {
            $failures[] = 'somcp_create_product (a description too long for the shop): expected a refusal with ' . implode(', ', $missing) . ' - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'error', 'somcp_create_product (a description too long for the shop, refused)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_product (a description too long for the shop): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// A category deleted with a subcategory and a product, once per mode (#227):
// the JSON scenario only reaches categories with neither, so the reading of
// the subcategories and the settling of the products never ran. The tree is
// built here with the core's own objects, since its identifiers differ from
// one version to the other; the product sits in the subcategory only, so it
// is left in no category once the parent goes.
$deleteCategory = $registry->get('somcp_delete_category');
if ($deleteCategory !== null) {
    $idLangTree = (int) Configuration::get('PS_LANG_DEFAULT');
    $idShopTree = (int) $context->shop->id;
    $newCategory = static function (string $name, int $idParent) use ($idLangTree, $idShopTree): int {
        $category = new Category();
        $category->name = [$idLangTree => $name];
        $category->link_rewrite = [$idLangTree => Tools::str2url($name)];
        $category->id_parent = $idParent;
        $category->active = true;
        $category->id_shop_list = [$idShopTree];

        return $category->add() ? (int) $category->id : 0;
    };
    $expected = [
        'associate_only' => ['products_moved'],
        'associate_and_disable' => ['products_moved', 'products_disabled'],
        'remove_associated' => ['products_deleted'],
    ];
    foreach ($expected as $mode => $lists) {
        ++$calls;
        $label = "somcp_delete_category (a subcategory and a product, $mode)";
        $idParentTree = $newCategory('Somcp tree ' . $mode, (int) $context->shop->id_category);
        $idChildTree = $idParentTree > 0 ? $newCategory('Somcp branch ' . $mode, $idParentTree) : 0;
        $product = new Product();
        $product->name = [$idLangTree => 'Somcp leaf ' . $mode];
        $product->link_rewrite = [$idLangTree => Tools::str2url('Somcp leaf ' . $mode)];
        $product->price = 1;
        $product->active = true;
        $product->id_category_default = $idChildTree;
        $product->id_shop_list = [$idShopTree];
        if ($idChildTree === 0 || !$product->add() || !$product->addToCategories([$idChildTree])) {
            $failures[] = "$label: the category tree or its product could not be built";
            continue;
        }
        $idLeaf = (int) $product->id;
        // Adding the subcategory loaded the parent through calcLevelDepth()
        // before the tree was renumbered, and the core keeps that copy for the
        // rest of the process. A real call runs in a request of its own, so
        // the copy is dropped here for the tool to read the tree as stored.
        Cache::clean('objectmodel_Category_' . $idParentTree . '_*');
        Cache::clean('objectmodel_Category_' . $idChildTree . '_*');

        try {
            $arguments = ['id_category' => $idParentTree, 'products' => $mode];
            $result = SomcpToolRegistry::run($deleteCategory, $arguments, [
                'id_shop' => $idShopTree,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $deleteCategory->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => $arguments,
            ]);
            $text = '';
            foreach ($result['content'] ?? [] as $block) {
                $text .= (string) ($block['text'] ?? '') . "\n";
            }
            $answer = json_decode(trim($text), true);
            $problems = [];
            if (!empty($result['isError']) || !is_array($answer)) {
                $problems[] = 'not deleted';
            } else {
                if (array_column((array) ($answer['deleted_subcategories'] ?? []), 'id_category') !== [$idChildTree]) {
                    $problems[] = "deleted_subcategories is not [$idChildTree]";
                }
                foreach (['products_moved', 'products_disabled', 'products_deleted'] as $list) {
                    $listed = in_array($idLeaf, array_map('intval', array_column((array) ($answer[$list] ?? []), 'id_product')), true);
                    if ($listed !== in_array($list, $lists, true)) {
                        $problems[] = "product $idLeaf " . ($listed ? 'listed' : 'missing') . " in $list";
                    }
                }
            }
            if ($problems !== []) {
                $failures[] = "$label: " . implode(', ', $problems) . ' - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', $label);
            }
        } catch (Throwable $e) {
            $failures[] = "$label: " . get_class($e) . ' - ' . $e->getMessage();
        }
    }
}

// A test e-mail to the shop's own address (#426). Whether the CI shop can
// deliver is not known in advance, so either answer passes: sent, or the
// failure sentence of the running version. Neither secret may be in the text.
// The runner keeps Never send emails (set at the top of this file), which the
// tool refuses before trying: that refusal is checked first, then sendmail is
// chosen for this one call only and Never is put back whatever happens, so no
// later write e-mails anyone.
$sendTestEmail = $registry->get('somcp_send_test_email');
if ($sendTestEmail !== null) {
    $sendTestContext = [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', $sendTestEmail->getRequiredScopes()),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => [],
    ];
    ++$calls;
    try {
        $result = SomcpToolRegistry::run($sendTestEmail, [], $sendTestContext);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        if (empty($result['isError']) || strpos($text, '- mail_method: Never send emails is chosen') === false) {
            $failures[] = 'somcp_send_test_email (Never send emails): expected the refusal - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_send_test_email (Never send emails)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_send_test_email (Never send emails): ' . get_class($e) . ' - ' . $e->getMessage();
    }

    ++$calls;
    Configuration::updateValue('PS_MAIL_METHOD', 1);
    try {
        $result = SomcpToolRegistry::run($sendTestEmail, [], $sendTestContext);
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }
        // The core's sentence changed in 8.1.0, not in 9.0.0.
        $failed = version_compare(_PS_VERSION_, '8.1.0', '>=')
            ? 'An error has occurred. Please check your configuration'
            : 'Error: Please check your configuration';
        $answered = empty($result['isError'])
            ? strpos($text, '"sent": true') !== false
            : strpos($text, $failed) !== false;
        $leaked = false;
        foreach (['PS_MAIL_PASSWD', 'PS_MAIL_DKIM_KEY'] as $secretKey) {
            $secret = (string) Configuration::get($secretKey);
            if ($secret !== '' && strpos($text, $secret) !== false) {
                $leaked = true;
            }
        }
        if (!$answered || $leaked) {
            $failures[] = 'somcp_send_test_email (to the shop): expected sent or the failure sentence, with no secret - '
                . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_send_test_email (to the shop)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_send_test_email (to the shop): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        Configuration::updateValue('PS_MAIL_METHOD', 3);
    }
}

// A contact created with every field (#427), read back with the list, then
// deleted whatever happens: the JSON scenario only checks refusals, and the
// demo contacts must stay as they are for the other tools.
$createContact = $registry->get('somcp_create_contact');
$listContacts = $registry->get('somcp_list_contacts');
if ($createContact !== null && $listContacts !== null) {
    $contactCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): string {
        $result = SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $text = !empty($result['isError']) ? "ERROR\n" : '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };
    $names = [];
    $descriptions = [];
    foreach (Language::getLanguages(true, (int) $context->shop->id) as $row) {
        $names[(string) $row['iso_code']] = 'Somcp test contact';
        $descriptions[(string) $row['iso_code']] = 'Somcp test description';
    }
    $idTestContact = 0;
    $calls += 2;
    try {
        $text = $contactCall($createContact, [
            'name' => $names,
            'email' => 'somcp-contact@example.com',
            'customer_service' => true,
            'description' => $descriptions,
        ]);
        if (preg_match('/"id_contact": (\d+)/', $text, $match)) {
            $idTestContact = (int) $match[1];
        }
        if (strpos($text, 'ERROR') === 0 || $idTestContact === 0 || strpos($text, '"customer_service": true') === false) {
            $failures[] = 'somcp_create_contact (every field): expected it created - ' . substr($text, 0, 300);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_contact (every field)');
        }

        $text = $contactCall($listContacts, []);
        if (strpos($text, '"id_contact": ' . $idTestContact . ',') === false || strpos($text, 'somcp-contact@example.com') === false) {
            $failures[] = 'somcp_list_contacts (after the create): expected the new contact - ' . substr($text, 0, 300);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_contacts (after the create, listed)');
        }

        // The update of the same contact (#428): two fields changed, then its
        // list item given back whole, which must change nothing.
        $updateContact = $registry->get('somcp_update_contact');
        if ($updateContact !== null && $idTestContact > 0) {
            $calls += 2;
            $text = $contactCall($updateContact, [
                'id_contact' => $idTestContact,
                'email' => 'somcp-other@example.com',
                'customer_service' => false,
                'languages' => ['en'],
                'description' => ['en' => 'Somcp test contact, changed.'],
            ]);
            // A text per language names its language beside the field (#640).
            $described = null;
            foreach (json_decode(trim(preg_replace('/^ERROR\n/', '', $text)), true)['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) === 'description') {
                    $described = $change['language'] ?? null;
                }
            }
            if (strpos($text, '"changed": true') === false || strpos($text, 'somcp-other@example.com') === false || $described !== 'en') {
                $failures[] = 'somcp_update_contact (three fields, a description per language): expected them changed - ' . substr($text, 0, 300);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_contact (three fields, a description per language)');
            }

            $item = null;
            $listed = json_decode(trim(preg_replace('/^ERROR\n/', '', $contactCall($listContacts, []))), true);
            foreach (is_array($listed) ? ($listed['contacts'] ?? []) : [] as $row) {
                if ((int) ($row['id_contact'] ?? 0) === $idTestContact) {
                    $item = $row;
                }
            }
            $text = $item !== null ? $contactCall($updateContact, $item) : 'no list item';
            if (strpos($text, '"changed": false') === false) {
                $failures[] = 'somcp_update_contact (its list item given back): expected no change - ' . substr($text, 0, 300);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_contact (its list item given back, no change)');
            }

            // Every key of the list item is a property of both schemas (#435),
            // so a field added to the list later cannot make a client that
            // checks arguments against the schema refuse the item given back.
            ++$calls;
            $undeclared = [];
            foreach (['somcp_update_contact' => $updateContact, 'somcp_create_contact' => $createContact] as $toolName => $tool) {
                $properties = $tool->describe()['inputSchema']['properties'] ?? [];
                foreach (array_keys($item ?? []) as $key) {
                    if (!array_key_exists($key, $properties)) {
                        $undeclared[] = $toolName . ': ' . $key;
                    }
                }
            }
            if ($item === null || $undeclared !== []) {
                $failures[] = 'somcp_list_contacts (its item against the schemas): expected every key declared - '
                    . ($item === null ? 'no list item' : implode(', ', $undeclared));
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_list_contacts (its item against the schemas)');
            }
        }

        // The delete of the same contact (#429): it answers the contact as it
        // was, then the list no longer has it.
        $deleteContact = $registry->get('somcp_delete_contact');
        if ($deleteContact !== null && $idTestContact > 0) {
            $calls += 2;
            $text = $contactCall($deleteContact, ['id_contact' => $idTestContact]);
            if (strpos($text, '"deleted": true') === false || strpos($text, '"names":') === false) {
                $failures[] = 'somcp_delete_contact (the contact created): expected it deleted - ' . substr($text, 0, 300);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_contact (the contact created)');
            }

            $text = $contactCall($listContacts, []);
            if (strpos($text, '"id_contact": ' . $idTestContact . ',') !== false) {
                $failures[] = 'somcp_list_contacts (after the delete): expected the contact gone - ' . substr($text, 0, 300);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_list_contacts (after the delete, gone)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_contact (every field): ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Removed whatever happened above, so a failed delete leaves no
        // contact for the scenarios that follow.
        if ($idTestContact > 0 && Validate::isLoadedObject($left = new Contact($idTestContact))) {
            $left->delete();
        }
    }
}

// The list of sent e-mails erased (#425), last of all the calls: the
// scenarios read that list, and the JSON one cannot run after them. Erasing it
// must answer erased, a second time must find nothing left, and the list must
// then be empty.
$eraseEmailLogs = $registry->get('somcp_erase_email_logs');
$listEmailLogs = $registry->get('somcp_list_email_logs');
if ($eraseEmailLogs !== null && $listEmailLogs !== null) {
    $eraseCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $eraseText = static function (array $result): string {
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            $text .= (string) ($block['text'] ?? '') . "\n";
        }

        return $text;
    };

    $calls += 3;
    try {
        $result = $eraseCall($eraseEmailLogs, []);
        if (!empty($result['isError']) || strpos($eraseText($result), '"erased": true') === false) {
            $failures[] = 'somcp_erase_email_logs (the list erased): expected it erased - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_erase_email_logs (the list erased)');
        }

        $result = $eraseCall($eraseEmailLogs, []);
        if (!empty($result['isError']) || strpos($eraseText($result), '"deleted_count": 0') === false) {
            $failures[] = 'somcp_erase_email_logs (erased again): expected nothing left - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_erase_email_logs (erased again, nothing left)');
        }

        $result = $eraseCall($listEmailLogs, []);
        if (!empty($result['isError']) || strpos($eraseText($result), '"total_count": 0') === false) {
            $failures[] = 'somcp_list_email_logs (after the erase): expected an empty list - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_email_logs (after the erase, empty)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_erase_email_logs (the list erased): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// Permissions. The calls above run as a superadmin holding exactly the scopes
// each tool needs; what matters as much is who is turned away. Checked on the
// registry's own gate - isAvailableTo(), which decides both the listing and
// the call - so a tool that forgets its acts() fails here and not at a shop.
$checks = 0;
$nobody = permissionlessEmployee((int) $context->language->id);
if ($nobody === 0) {
    $failures[] = 'permissions: the employee without rights could not be created';
} else {
    foreach (array_keys($shipped) as $name) {
        $tool = $registry->get($name);
        if ($tool === null) {
            continue;
        }

        $scopes = implode(' ', $tool->getRequiredScopes());
        $required = $tool->getRequiredPermissions();
        $checks += 5;

        // Only five tools are meant to ask for no back-office right: the
        // connection check, which reads no shop data, the two file tools,
        // whose handlers check the rights of what they reach - the tool a
        // deposit is for, the document a reference points at - and the two
        // of the history, which show an account its own calls and undo one
        // with the rights of the tool that made it.
        if ($required === [] && !in_array($name, ['somcp_ping', 'somcp_upload_file', 'somcp_download_file', 'somcp_list_history', 'somcp_undo_call'], true)) {
            $failures[] = "$name: asks for no back-office permission - declare it with SomcpTool::acts()";
        }
        if (!$tool->isAvailableTo($scopes, (int) $employee->id)) {
            $failures[] = "$name: refused to a superadmin holding its scopes";
        }
        if ($required !== [] && $tool->isAvailableTo($scopes, $nobody)) {
            $failures[] = "$name: open to an employee whose profile has no right at all";
        }
        if ($tool->getRequiredScopes() !== [] && $tool->isAvailableTo('', (int) $employee->id)) {
            $failures[] = "$name: open to a token without its scope";
        }
        // An account that does not exist - deleted since the token was issued.
        if ($tool->isAvailableTo($scopes, 999999)) {
            $failures[] = "$name: open to an employee that does not exist";
        }
    }
}

// A line the core refuses to remove, after the tool's own check let it
// through: the demo data holds no such line, so the refusal is read from
// the message the core throws, and it must name the line it was given.
++$calls;
try {
    $reason = new ReflectionMethod(SomcpToolDeleteOrderProduct::class, 'reason');
    $reason->setAccessible(true);
    $said = (string) $reason->invoke(null, new Exception('The order detail does not belong to the order.'), 424242);
    $expected = SomcpTool::notFoundOf('id_order_detail', 'line', 'this order', 424242, 'somcp_get_order');
    if ($said !== $expected) {
        $failures[] = 'somcp_delete_order_product, a line the core refuses: expected "' . $expected . '", got "' . $said . '"';
    } else {
        printf("  %-6s %s\n", 'ok', 'somcp_delete_order_product names the line the core refuses');
    }
} catch (Throwable $e) {
    $failures[] = 'somcp_delete_order_product, a line the core refuses: ' . get_class($e) . ' - ' . $e->getMessage();
}

// The messages of the assistant under a table prefix that starts with a
// digit, which PrestaShop's installer proposes more than one time in four:
// Neuron AI's own store refuses the name, the module's writes, pages,
// archives and clears there. "1e3" is also a number to MySQL unless quoted.
++$calls;
$digitTable = '1e3ab_somcp_assistant_message';
$digitPdo = null;
try {
    $opener = new ReflectionMethod(SomcpAssistantChat::class, 'pdo');
    $opener->setAccessible(true);
    $digitPdo = $opener->invoke(null);
    $digitPdo->exec('CREATE TABLE `' . $digitTable . '` LIKE `' . _DB_PREFIX_ . 'somcp_assistant_message`');
    $libraryRefused = false;
    try {
        new NeuronAI\Chat\History\SQLMessageStore($digitPdo, $digitTable);
    } catch (NeuronAI\Exceptions\ChatHistoryException $e) {
        $libraryRefused = true;
    }
    $digitStore = new Novalo\Somcp\Assistant\MessageStore($digitPdo, $digitTable);
    $second = new NeuronAI\Chat\Messages\UserMessage('second');
    $digitStore->append('digit-thread', new NeuronAI\Chat\Messages\UserMessage('first'));
    $digitStore->append('digit-thread', $second);
    $seen = [
        count($digitStore->loadAll('digit-thread')),
        count($digitStore->loadAll('digit-thread', 10, (string) $second->getId())),
    ];
    $digitStore->archive('digit-thread', 1);
    $seen[] = count($digitStore->loadActive('digit-thread'));
    $digitStore->clear('digit-thread');
    $seen[] = count($digitStore->loadAll('digit-thread'));
    if ($seen !== [2, 1, 1, 0]) {
        $failures[] = 'assistant messages under a prefix starting with a digit: expected 2, 1, 1, 0 messages, got ' . implode(', ', $seen);
    } else {
        printf("  %-6s %s\n", 'ok', 'assistant messages under a prefix starting with a digit'
            . ($libraryRefused ? ' (Neuron AI alone refuses it)' : ' (Neuron AI now takes it too)'));
    }
} catch (Throwable $e) {
    $failures[] = 'assistant messages under a prefix starting with a digit: ' . get_class($e) . ' - ' . $e->getMessage();
} finally {
    if ($digitPdo instanceof PDO) {
        $digitPdo->exec('DROP TABLE IF EXISTS `' . $digitTable . '`');
    }
}

// The built-in assistant, end to end, with Neuron AI's own fake provider: no
// network, no key, but the real framework, the real tables and the real tools.
// A read-only tool runs on the next step; a tool that changes the shop stops
// on an approval, a refusal runs nothing, an approval runs it. Then another
// employee must not be able to open the conversation.
$assistantChecks = 0;
if (!class_exists('NeuronAI\\Testing\\FakeAIProvider')) {
    $failures[] = 'assistant: Neuron AI is not installed - run composer install in the module';
} else {
    $order = new Order(2);
    $status = (int) $order->current_state;
    $call = static function (string $name, string $id, array $inputs): NeuronAI\Chat\Messages\ToolCallMessage {
        return new NeuronAI\Chat\Messages\ToolCallMessage(null, [new NeuronAI\Tools\ToolCall($name, $id, $inputs, null, true)]);
    };
    $fake = new NeuronAI\Testing\FakeAIProvider(
        $call(SomcpAssistantChat::FIND_TOOL, 'call_find', ['load' => ['somcp_set_order_status']]),
        $call('somcp_ping', 'call_ping', []),
        $call('somcp_set_order_status', 'call_refused', ['id_order' => 2, 'status_id' => $status === 8 ? 6 : 8]),
        new NeuronAI\Chat\Messages\AssistantMessage('Nothing was changed.'),
        $call('somcp_set_order_status', 'call_approved', ['id_order' => 2, 'status_id' => $status]),
        new NeuronAI\Chat\Messages\AssistantMessage('Done.')
    );
    SomcpAssistantChat::overrideProvider($fake);
    $idAssistant = SomcpAssistant::save(0, [
        'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => 'claude-shop-test', 'role' => '', 'active' => true,
    ]);
    $chat = new SomcpAssistantChat($employee, (int) $context->shop->id);
    $thread = $chat->newThread(0);
    $expect = static function (array $view, string $status, string $label) use (&$failures, &$assistantChecks): void {
        ++$assistantChecks;
        if ($view['status'] !== $status || $view['error'] !== '') {
            $failures[] = "assistant: $label - expected $status, got {$view['status']}" . ($view['error'] !== '' ? " ({$view['error']})" : '');
        }
    };

    try {
        // The shop's tools load on demand: the first call offers the finder
        // and the base tools, not the 76 descriptions; the status tool is
        // loaded by the finder, then offered and called.
        $view = $chat->send($thread, 'Check the connection, then change order 2.');
        $expect($view, 'working', 'the finder waits for the next step');
        ++$assistantChecks;
        $first = $fake->getRecorded()[0]->tools ?? [];
        $names = array_map(static function ($tool): string {
            return (string) $tool->getName();
        }, $first);
        if (!in_array(SomcpAssistantChat::FIND_TOOL, $names, true) || in_array('somcp_set_order_status', $names, true) || count($names) > 6) {
            $failures[] = 'assistant: the first call offers ' . count($names) . ' tools instead of the finder and the base tools';
        }
        $view = $chat->step($thread);
        $expect($view, 'working', 'a read-only tool waits for the next step');
        $view = $chat->step($thread);
        $expect($view, 'approval', 'a change asks for approval');
        if (count($view['actions']) !== 1) {
            $failures[] = 'assistant: one action to approve expected, got ' . count($view['actions']);
        }
        $view = $chat->decide($thread, ['call_refused' => 'reject']);
        $expect($view, 'idle', 'a refusal ends the turn');
        ++$assistantChecks;
        if ((int) (new Order(2))->current_state !== $status) {
            $failures[] = 'assistant: a refused change was applied anyway';
        }
        $view = $chat->send($thread, 'Set it back as it was.');
        $expect($view, 'approval', 'the second change asks for approval');
        $view = $chat->decide($thread, ['call_approved' => 'approve']);
        $expect($view, 'working', 'an approved change runs on the next step');
        $view = $chat->step($thread);
        $expect($view, 'idle', 'the answer after the approved change');
        ++$assistantChecks;
        $last = end($view['messages']);
        if (!is_array($last) || $last['text'] !== 'Done.') {
            $failures[] = 'assistant: the final answer is missing from the conversation';
        }
        // Once decided, a change shows what was decided: a step left on the
        // clock reads as still waiting, after the employee already answered.
        ++$assistantChecks;
        $shown = [];
        foreach ($view['messages'] as $drawn) {
            foreach ($drawn['tools'] ?? [] as $tool) {
                $shown[] = (string) $tool['approval'];
            }
        }
        if (!in_array('rejected', $shown, true) || !in_array('approved', $shown, true) || in_array('pending', $shown, true)) {
            $failures[] = 'assistant: decided changes are drawn as ' . implode(', ', array_filter($shown)) . ' instead of one rejected and one approved';
        }

        // Ownership: the same thread id, asked for by another employee.
        ++$assistantChecks;
        $other = new Employee($nobody > 0 ? $nobody : 999999);
        if ((new SomcpAssistantChat($other, (int) $context->shop->id))->thread((string) $thread['thread_id']) !== null) {
            $failures[] = 'assistant: another employee could open the conversation';
        }

        // The reads of the page the chat is open on come with the first
        // message, its writes stay behind the finder, and another page gets
        // none of them. An employee without the right on the page gets none
        // either: they go through the same rights check as any tool.
        $firstOffer = static function (string $page) use ($employee, $context): array {
            $fake = new NeuronAI\Testing\FakeAIProvider(new NeuronAI\Chat\Messages\AssistantMessage('Seen.'));
            SomcpAssistantChat::overrideProvider($fake);
            $on = new SomcpAssistantChat($employee, (int) $context->shop->id);
            $on->openOn($page);
            $opened = $on->newThread(0);
            $on->send($opened, 'What is this?');
            $on->deleteThread($opened);

            return array_map(static function ($tool): string {
                return (string) $tool->getName();
            }, $fake->getRecorded()[0]->tools ?? []);
        };
        $pageReads = SomcpToolRegistry::getInstance()->forPage('AdminOrders');
        ++$assistantChecks;
        if (!in_array('somcp_get_order', $pageReads, true) || !in_array('somcp_search_orders', $pageReads, true) || in_array('somcp_set_order_status', $pageReads, true)) {
            $failures[] = 'assistant: the reads of the orders page are ' . implode(', ', $pageReads);
        }
        ++$assistantChecks;
        $names = $firstOffer('AdminOrders');
        if (!in_array('somcp_get_order', $names, true) || in_array('somcp_set_order_status', $names, true)) {
            $failures[] = 'assistant: a chat opened on the orders page first offers ' . implode(', ', $names);
        }
        ++$assistantChecks;
        $names = $firstOffer('AdminDashboard');
        if (in_array('somcp_get_order', $names, true)) {
            $failures[] = 'assistant: a chat opened on the dashboard offers the reads of the orders page';
        }
        ++$assistantChecks;
        foreach ($pageReads as $name) {
            $read = SomcpToolRegistry::getInstance()->get($name);
            if ($nobody > 0 && $read !== null && $read->isAvailableTo(implode(' ', $read->getRequiredScopes()), $nobody)) {
                $failures[] = "assistant: $name of the orders page is offered to an employee without the right";
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $chat->deleteThread($thread);

    // The AI fails right after an approved change ran - a 503 from a busy
    // provider. The change is done; its result must be kept all the same, or
    // the conversation ends on a call without an answer and every later
    // message, whatever the assistant, is refused. The next message must be
    // answered, the change must not run a second time, and the sentence the
    // engine writes for the lost answer must not reach the employee.
    $other = $status === 8 ? 6 : 8;
    $failing = new class($call(SomcpAssistantChat::FIND_TOOL, 'call_find', ['load' => ['somcp_set_order_status']]), $call('somcp_set_order_status', 'call_busy', ['id_order' => 2, 'status_id' => $other]), new NeuronAI\Chat\Messages\AssistantMessage('Back again.')) extends NeuronAI\Testing\FakeAIProvider {
        /** @var int */
        public $calls = 0;

        public function chat(NeuronAI\Chat\Messages\Message ...$messages): NeuronAI\Providers\ProviderResponse
        {
            $this->busy();

            return parent::chat(...$messages);
        }

        public function stream(NeuronAI\Chat\Messages\Message ...$messages): Generator
        {
            $this->busy();

            return yield from parent::stream(...$messages);
        }

        // The third call is the one that follows the approved change.
        private function busy(): void
        {
            if (++$this->calls === 3) {
                throw new NeuronAI\Exceptions\ProviderException('HTTP 503: the model is overloaded');
            }
        }
    };
    SomcpAssistantChat::overrideProvider($failing);
    $thread = $chat->newThread(0);
    $changes = static function (): int {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_history` WHERE `id_order` = 2');
    };
    try {
        $before = $changes();
        $chat->send($thread, 'Change order 2.');
        $view = $chat->step($thread);
        $expect($view, 'approval', 'the change asks for approval before the AI fails');
        $chat->decide($thread, ['call_busy' => 'approve']);
        $chat->step($thread);
        $view = $chat->send($thread, 'Are you there?');
        $expect($view, 'idle', 'a message after the AI failed is answered');
        ++$assistantChecks;
        $last = end($view['messages']);
        if (!is_array($last) || $last['text'] !== 'Back again.') {
            $failures[] = 'assistant: after the AI failed, the answer to the next message is missing';
        }
        ++$assistantChecks;
        foreach ($view['messages'] as $drawn) {
            if (($drawn['text'] ?? '') === SomcpAssistantChat::INTERRUPTED_ANSWER) {
                $failures[] = 'assistant: the engine\'s English sentence for the lost answer is shown to the employee';
            }
        }
        ++$assistantChecks;
        if ($changes() !== $before + 1) {
            $failures[] = 'assistant: the approved change ran ' . ($changes() - $before) . ' times instead of once';
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    $chat->deleteThread($thread);
    $restore = new Order(2);
    if ((int) $restore->current_state !== $status) {
        $restore->setCurrentState($status);
    }

    // A model picked in the chat is kept only when the assistant offers it:
    // the page sends a name, and a name nobody checked would be run as is.
    // Its default model is not kept either, so it follows the settings.
    Db::getInstance()->update('somcp_assistant', [
        'models' => pSQL((string) json_encode(['claude-shop-other', 'claude-shop-test'])),
        'models_at' => date('Y-m-d H:i:s'),
    ], '`id_assistant` = ' . (int) $idAssistant);
    $picked = static function (array $thread): string {
        return (string) Db::getInstance()->getValue('SELECT `model` FROM `' . _DB_PREFIX_ . 'somcp_assistant_thread` WHERE `id_thread` = ' . (int) $thread['id_thread']);
    };
    $thread = $chat->newThread($idAssistant, 'claude-shop-other');
    foreach ([
        ['claude-shop-other', 'a model the assistant offers is kept', null],
        ['', 'a model the assistant does not offer is refused', 'claude-forged'],
        ['', 'the default model is not kept as a pick', 'claude-shop-test'],
    ] as [$expected, $label, $asked]) {
        if ($asked !== null) {
            $thread = $chat->useAssistant($thread, $idAssistant, $asked);
        }
        ++$assistantChecks;
        if ($picked($thread) !== $expected) {
            $failures[] = "assistant: $label - the conversation holds '" . $picked($thread) . "'";
        }
    }
    $chat->deleteThread($thread);

    // An image generated by another assistant, put on a product. The second
    // assistant draws it, the module keeps it as a deposit, the leading one
    // calls somcp_update_product with its upload_ref, and after approval the
    // product has one more image - while the conversation keeps its own copy.
    $png = base64_encode((string) file_get_contents(__DIR__ . '/../../logo.png'));
    $placing = new NeuronAI\Tools\ToolCall('somcp_update_product', 'call_place', [], null, true);
    $idPainter = SomcpAssistant::save(0, [
        'provider' => 'gemini', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => 'gemini-shop-test-image', 'role' => 'images', 'active' => true,
    ]);
    SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(
        $call(SomcpAssistantChat::DELEGATE_TOOL, 'call_draw', ['assistant' => (string) $idPainter, 'task' => 'A logo']),
        new NeuronAI\Chat\Messages\AssistantMessage([
            new NeuronAI\Chat\Messages\ContentBlocks\TextContent('Here it is.'),
            new NeuronAI\Chat\Messages\ContentBlocks\ImageContent($png, NeuronAI\Chat\Enums\SourceType::BASE64, 'image/png'),
        ]),
        new NeuronAI\Chat\Messages\AssistantMessage('The image is ready.'),
        new NeuronAI\Chat\Messages\ToolCallMessage(null, [$placing]),
        new NeuronAI\Chat\Messages\AssistantMessage('Image added.')
    ));
    $thread = $chat->newThread(0);
    $chat->loadTools($thread, ['somcp_update_product']);
    $before = count(Image::getImages((int) $context->language->id, 1));

    try {
        $view = $chat->send($thread, 'Draw a logo.');
        $expect($view, 'working', 'the leader hands the drawing over');
        $view = $chat->step($thread);
        $expect($view, 'idle', 'the drawing comes back');
        ++$assistantChecks;
        $drawn = array_filter($view['messages'], static function (array $message): bool {
            return $message['role'] === 'images';
        });
        if ($drawn === []) {
            $failures[] = 'assistant: the generated image is not shown in the conversation';
        }

        $files = json_decode((string) Db::getInstance()->getValue(
            'SELECT `files` FROM `' . _DB_PREFIX_ . "somcp_assistant_thread` WHERE `thread_id` = '" . pSQL((string) $thread['thread_id']) . "'"
        ), true);
        $reference = is_array($files) && isset($files[0]['ref']) ? (string) $files[0]['ref'] : '';
        ++$assistantChecks;
        if ($reference === '') {
            $failures[] = 'assistant: the generated image was not kept as a deposit';
        } else {
            $placing->setInputs(['id_product' => 1, 'images' => [['upload_ref' => $reference]]]);
            $view = $chat->send($thread, 'Put it on product 1.');
            $expect($view, 'approval', 'adding the image asks for approval');
            $view = $chat->decide($thread, ['call_place' => 'approve']);
            $expect($view, 'working', 'the approved image runs on the next step');
            $view = $chat->step($thread);
            $expect($view, 'idle', 'the answer after adding the image');
            ++$assistantChecks;
            if (count(Image::getImages((int) $context->language->id, 1)) !== $before + 1) {
                $failures[] = 'assistant: the product did not get the generated image';
            }
            ++$assistantChecks;
            if (SomcpUpload::find($reference, (int) $employee->id) === null) {
                $failures[] = 'assistant: the conversation lost its image when the tool used it';
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $chat->deleteThread($thread);
    SomcpAssistant::delete($idPainter);

    // The switches of the + menu: kept on the conversation, offered as the
    // model allows, and with thinking and web search on, the thoughts and
    // the cited pages reach the chat - a page that is no web address does not.
    SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(
        (new NeuronAI\Chat\Messages\AssistantMessage([
            new NeuronAI\Chat\Messages\ContentBlocks\ReasoningContent('Compare the prices first.'),
            new NeuronAI\Chat\Messages\ContentBlocks\TextContent('Your mugs cost '),
            new NeuronAI\Chat\Messages\ContentBlocks\TextContent('2 euros more'),
            new NeuronAI\Chat\Messages\ContentBlocks\TextContent('.'),
        ]))->addMetadata('citations', [
            new NeuronAI\Chat\Messages\Citation('c1', 'https://example.com/mugs', 'Mugs'),
            new NeuronAI\Chat\Messages\Citation('c2', 'javascript:alert(1)', 'Not a page'),
        ])
    ));
    // An automatic level offers deep thinking once its model is known, as
    // after a first answer: the model it resolved to is set by hand here,
    // with a fresh date so nothing asks the provider for it.
    Db::getInstance()->update('somcp_assistant', [
        'resolved_model' => 'claude-shop-test',
        'resolved_at' => date('Y-m-d H:i:s'),
    ], '`id_assistant` = ' . (int) $idAssistant);
    $thread = $chat->setSwitches($chat->newThread(0), ['think' => true, 'web' => true, 'memory' => false]);

    try {
        $view = $chat->send($thread, 'Are my mugs too expensive?');
        $expect($view, 'idle', 'an answer with thinking and web search');
        ++$assistantChecks;
        if ($view['switches'] !== ['think' => true, 'web' => true, 'memory' => false]) {
            $failures[] = 'assistant: the switches were not kept on the conversation';
        }
        ++$assistantChecks;
        if (!$view['can']['think'] || !$view['can']['web']) {
            $failures[] = 'assistant: thinking and web search are not offered for Claude';
        }
        $last = end($view['messages']);
        ++$assistantChecks;
        if (!is_array($last) || ($last['reasoning'] ?? '') !== 'Compare the prices first.' || $last['text'] !== 'Your mugs cost 2 euros more.') {
            $failures[] = 'assistant: the thinking or the cited answer is not drawn as sent';
        }
        ++$assistantChecks;
        if (!is_array($last) || ($last['sources'] ?? null) !== [['url' => 'https://example.com/mugs', 'title' => 'Mugs']]) {
            $failures[] = 'assistant: the sources are not the cited web pages alone';
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $chat->deleteThread($thread);

    // Gemini searches through the chat's own tool: a second call of the same
    // model with Google Search alone, whose pages are listed under the step.
    $idSearcher = SomcpAssistant::save(0, [
        'provider' => 'gemini', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => '', 'role' => '', 'active' => true,
    ]);
    SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(
        $call(SomcpAssistantChat::SEARCH_TOOL, 'call_search', ['query' => 'price of a custom mug']),
        (new NeuronAI\Chat\Messages\AssistantMessage('About 13 euros.'))->addMetadata('citations', [
            new NeuronAI\Chat\Messages\Citation('g1', 'https://example.org/prices', 'Mug prices'),
        ]),
        new NeuronAI\Chat\Messages\AssistantMessage('The market is about 13 euros.')
    ));
    $thread = $chat->setSwitches($chat->newThread($idSearcher), ['think' => false, 'web' => true, 'memory' => true]);

    try {
        $view = $chat->send($thread, 'What do custom mugs cost?');
        $expect($view, 'working', 'Gemini asks for a web search');
        $view = $chat->step($thread);
        $expect($view, 'idle', 'the answer after the web search');
        $listed = array_values(array_filter($view['messages'], static function (array $message): bool {
            return $message['role'] === 'sources';
        }));
        ++$assistantChecks;
        if (($listed[0]['sources'] ?? null) !== [['url' => 'https://example.org/prices', 'title' => 'Mug prices']]) {
            $failures[] = 'assistant: the pages of a Gemini web search are not listed';
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $chat->deleteThread($thread);
    SomcpAssistant::delete($idSearcher);

    // An assistant that cannot search borrows one: with Claude set to search
    // for the others, a Mistral assistant gets the search tool, and its
    // pages are listed as for Gemini. Without the setting it gets nothing.
    $idBorrower = SomcpAssistant::save(0, [
        'provider' => 'mistral', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => '', 'role' => '', 'active' => true,
    ]);
    $borrower = SomcpAssistant::get($idBorrower);
    ++$assistantChecks;
    if ($borrower === null || SomcpAssistant::searches($borrower)) {
        $failures[] = 'assistant: Mistral is offered web search with no assistant set to search for it';
    }
    Configuration::updateValue(SomcpAssistant::SEARCH, 'anthropic');
    ++$assistantChecks;
    if ($borrower === null || !SomcpAssistant::searches($borrower)) {
        $failures[] = 'assistant: Mistral is not offered the web search Claude lends';
    }
    SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(
        $call(SomcpAssistantChat::SEARCH_TOOL, 'call_borrowed', ['query' => 'price of a custom mug']),
        (new NeuronAI\Chat\Messages\AssistantMessage('About 13 euros.'))->addMetadata('citations', [
            new NeuronAI\Chat\Messages\Citation('b1', 'https://example.net/mugs', 'Mugs compared'),
        ]),
        new NeuronAI\Chat\Messages\AssistantMessage('Claude found about 13 euros.')
    ));
    $thread = $chat->setSwitches($chat->newThread($idBorrower), ['think' => false, 'web' => true, 'memory' => true]);

    try {
        $view = $chat->send($thread, 'What do custom mugs cost?');
        $expect($view, 'working', 'Mistral asks for the lent web search');
        $view = $chat->step($thread);
        $expect($view, 'idle', 'the answer after the lent web search');
        $listed = array_values(array_filter($view['messages'], static function (array $message): bool {
            return $message['role'] === 'sources';
        }));
        ++$assistantChecks;
        if (($listed[0]['sources'] ?? null) !== [['url' => 'https://example.net/mugs', 'title' => 'Mugs compared']]) {
            $failures[] = 'assistant: the pages of a lent web search are not listed';
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $chat->deleteThread($thread);

    // The module's settings from the chat: a super administrator reads them,
    // and a change waits for approval, then is written through the page's own
    // code - here the security log switched off, and one tool.
    $logWas = SomcpConfig::get(SomcpConfig::LOG_ENABLED);
    $read = SomcpModuleSettings::read((int) $context->shop->id, 'https://example.com/docs');
    ++$assistantChecks;
    if (!in_array(SomcpConfig::LOG_ENABLED, array_column($read['settings'], 'key'), true) || $read['tools']['list'] === []) {
        $failures[] = 'assistant: the module settings read from the chat miss a setting or the tools';
    }
    ++$assistantChecks;
    if (strpos((string) json_encode($read), 'test-key') !== false) {
        $failures[] = 'assistant: the module settings read from the chat carry an API key';
    }
    SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(
        $call(SomcpAssistantChat::SETTINGS_WRITE_TOOL, 'call_setting', ['key' => SomcpConfig::LOG_ENABLED, 'value' => 'off']),
        new NeuronAI\Chat\Messages\AssistantMessage('The security log is off.')
    ));
    $thread = $chat->newThread(0);

    try {
        $view = $chat->send($thread, 'Switch the security log off.');
        $expect($view, 'approval', 'a module setting asks for approval');
        ++$assistantChecks;
        if (SomcpConfig::get(SomcpConfig::LOG_ENABLED) !== $logWas) {
            $failures[] = 'assistant: a module setting changed before it was approved';
        }
        $view = $chat->decide($thread, ['call_setting' => 'approve']);
        $view = $chat->step($thread);
        $expect($view, 'idle', 'the answer after the module setting');
        ++$assistantChecks;
        if (SomcpConfig::get(SomcpConfig::LOG_ENABLED, (int) $context->shop->id) !== '0') {
            $failures[] = 'assistant: the approved module setting was not written';
        }
        ++$assistantChecks;
        if (SomcpModuleSettings::write(SomcpModuleSettings::TOOL_PREFIX . 'somcp_list_order_statuses', 'off', (int) $context->shop->id) !== ''
            || SomcpToolRegistry::isEnabled('somcp_list_order_statuses')
            || SomcpModuleSettings::write(SomcpModuleSettings::TOOL_PREFIX . 'somcp_list_order_statuses', 'on', (int) $context->shop->id) !== ''
            || !SomcpToolRegistry::isEnabled('somcp_list_order_statuses')) {
            $failures[] = 'assistant: a tool could not be switched off and on again from the chat';
        }
        // Test the connection has no switch on the page, and the chat may not
        // switch off what the page does not offer.
        ++$assistantChecks;
        if (SomcpModuleSettings::write(SomcpModuleSettings::TOOL_PREFIX . 'somcp_ping', 'off', (int) $context->shop->id) === ''
            || !SomcpToolRegistry::isEnabled('somcp_ping')) {
            $failures[] = 'assistant: somcp_ping could be switched off from the chat';
        }
        // The two columns of the Tools and prompts tab are two lists: off for
        // the built-in assistant leaves the tool to the connected assistants,
        // and the other way round.
        ++$assistantChecks;
        $idShop = (int) $context->shop->id;
        $builtinOff = SomcpModuleSettings::write(SomcpModuleSettings::BUILTIN_TOOL_PREFIX . 'somcp_list_order_statuses', 'off', $idShop) === ''
            && SomcpToolRegistry::isEnabled('somcp_list_order_statuses')
            && !SomcpToolRegistry::isEnabled('somcp_list_order_statuses', true);
        $mcpOff = SomcpModuleSettings::write(SomcpModuleSettings::BUILTIN_TOOL_PREFIX . 'somcp_list_order_statuses', 'on', $idShop) === ''
            && SomcpModuleSettings::write(SomcpModuleSettings::TOOL_PREFIX . 'somcp_list_order_statuses', 'off', $idShop) === ''
            && !SomcpToolRegistry::isEnabled('somcp_list_order_statuses')
            && SomcpToolRegistry::isEnabled('somcp_list_order_statuses', true);
        SomcpModuleSettings::write(SomcpModuleSettings::TOOL_PREFIX . 'somcp_list_order_statuses', 'on', $idShop);
        $promptOff = SomcpModuleSettings::write(SomcpModuleSettings::BUILTIN_PROMPT_PREFIX . 'somcp-connection-check', 'off', $idShop) === ''
            && SomcpPromptRegistry::isEnabled('somcp-connection-check')
            && !SomcpPromptRegistry::isEnabled('somcp-connection-check', true);
        SomcpModuleSettings::write(SomcpModuleSettings::BUILTIN_PROMPT_PREFIX . 'somcp-connection-check', 'on', $idShop);
        if (!$builtinOff || !$mcpOff || !$promptOff) {
            $failures[] = 'assistant: a tool or prompt switched off in one column of Tools and prompts was switched off in the other too';
        }
        // A whole group: the scope switched off holds back its tools and the
        // prompts needing it in that column only, leaves their own switches
        // as they were, and drops out of what the consent screen offers.
        // Opening a session is not a group anyone can switch off.
        ++$assistantChecks;
        $groupOff = SomcpModuleSettings::write(SomcpModuleSettings::SCOPE_PREFIX . SomcpScope::ORDERS_READ, 'off', $idShop) === ''
            && !SomcpToolRegistry::isEnabled('somcp_search_orders')
            && SomcpToolRegistry::isSwitchedOn('somcp_search_orders')
            && SomcpToolRegistry::isEnabled('somcp_search_orders', true)
            && !SomcpPromptRegistry::isEnabled('somcp-order-lookup')
            && SomcpPromptRegistry::isEnabled('somcp-order-lookup', true)
            && !in_array(SomcpScope::ORDERS_READ, SomcpScope::grantableFor((int) $employee->id, $idShop), true)
            && in_array(SomcpScope::ORDERS_READ, SomcpScope::grantableFor((int) $employee->id, $idShop, true), true);
        $groupOn = SomcpModuleSettings::write(SomcpModuleSettings::SCOPE_PREFIX . SomcpScope::ORDERS_READ, 'on', $idShop) === ''
            && SomcpToolRegistry::isEnabled('somcp_search_orders')
            && SomcpPromptRegistry::isEnabled('somcp-order-lookup');
        $builtinGroup = SomcpModuleSettings::write(SomcpModuleSettings::BUILTIN_SCOPE_PREFIX . SomcpScope::ORDERS_READ, 'off', $idShop) === ''
            && SomcpToolRegistry::isEnabled('somcp_search_orders')
            && !SomcpToolRegistry::isEnabled('somcp_search_orders', true);
        SomcpModuleSettings::write(SomcpModuleSettings::BUILTIN_SCOPE_PREFIX . SomcpScope::ORDERS_READ, 'on', $idShop);
        $accessKept = SomcpModuleSettings::write(SomcpModuleSettings::SCOPE_PREFIX . SomcpScope::ACCESS, 'off', $idShop) !== ''
            && SomcpToolRegistry::isEnabled('somcp_ping');
        if (!$groupOff || !$groupOn || !$builtinGroup || !$accessKept) {
            $failures[] = 'assistant: a group of tools switched off by its scope did not hold back exactly its tools and prompts in its column, or the connection itself could be switched off';
        }
        // Strict on what ties settings together, as the form is: a refresh
        // token shorter than the access token, or a profile that does not
        // exist, is refused and nothing changes.
        ++$assistantChecks;
        $refreshWas = SomcpConfig::get(SomcpConfig::REFRESH_TTL, (int) $context->shop->id);
        if (SomcpModuleSettings::write(SomcpConfig::REFRESH_TTL, '600', (int) $context->shop->id) === ''
            && (int) SomcpConfig::get(SomcpConfig::ACCESS_TTL, (int) $context->shop->id) >= 600) {
            $failures[] = 'assistant: the chat set a refresh token shorter than the access token';
        }
        SomcpConfig::set(SomcpConfig::REFRESH_TTL, $refreshWas);
        // The memory is never switched on without a provider the employee
        // chose: the chat must ask, not pick one, even when one is offered.
        ++$assistantChecks;
        $providerWas = SomcpAssistantMemory::providerId((int) $context->shop->id);
        Configuration::updateValue(SomcpAssistantMemory::PROVIDER, '');
        if (SomcpModuleSettings::write(SomcpAssistantMemory::ON, 'on', (int) $context->shop->id) === ''
            || SomcpAssistantMemory::providerId((int) $context->shop->id) !== '') {
            $failures[] = 'assistant: the memory was switched on, or given a provider, without the employee choosing one';
        }
        Configuration::updateValue(SomcpAssistantMemory::PROVIDER, $providerWas);
        ++$assistantChecks;
        if (SomcpModuleSettings::write(SomcpConfig::REQUIRED_PROFILE, '999999', (int) $context->shop->id) === '') {
            $failures[] = 'assistant: the chat set a profile that does not exist';
        }
        ++$assistantChecks;
        if (SomcpModuleSettings::write('SOMCP_STATE_KEY', 'x', (int) $context->shop->id) === '') {
            $failures[] = 'assistant: the chat could write a setting that is not on the settings page';
        }
    } catch (Throwable $e) {
        $failures[] = 'assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    SomcpConfig::set(SomcpConfig::LOG_ENABLED, $logWas);

    $chat->deleteThread($thread);
    Configuration::deleteByName(SomcpAssistant::SEARCH);
    SomcpAssistant::delete($idBorrower);
    SomcpAssistant::delete($idAssistant);
    SomcpAssistantChat::overrideProvider(null);

    // The scheduled tasks run (#643), with the fake provider of the chat: a
    // due task runs once however many calls come, manual mode stops on a
    // change and auto mode makes it, a task whose employee may no longer use
    // the chat pauses (and the tasks of a deleted employee too), and a task
    // over the cap of tokens waits for its next time without a conversation.
    // Every row the test writes goes whatever happens.
    $taskShop = (int) $context->shop->id;
    $runFailures = [];
    $runTasks = [];
    $runThreads = [];
    $idRunEmployee = 0;
    $capWas = Configuration::get(SomcpAssistant::TOKEN_CAP, null, null, $taskShop);
    $idRunAssistant = SomcpAssistant::save(0, [
        'provider' => 'anthropic', 'api_key' => 'test-key', 'level' => 'economy',
        'model' => 'claude-shop-test', 'role' => '', 'active' => true,
    ]);
    $runTask = static function (array $values) use ($taskShop, $employee, $idRunAssistant, &$runTasks): int {
        Db::getInstance()->insert('somcp_assistant_task', $values + [
            'id_shop' => $taskShop,
            'id_employee' => (int) $employee->id,
            'name' => 'Shop test - scheduled run',
            'instruction' => 'Report on the shop.',
            'frequency' => 'daily',
            'time' => '08:00',
            'mode' => 'manual',
            'active' => 1,
            'id_assistant' => $idRunAssistant,
            'next_run' => date('Y-m-d H:i:s', time() - 60),
        ]);

        return $runTasks[] = (int) Db::getInstance()->Insert_ID();
    };
    $taskRow = static function (int $idTask) use (&$runThreads): array {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'somcp_assistant_task` WHERE `id_task` = ' . (int) $idTask);
        $row = is_array($row) ? $row : [];
        if (($row['last_thread_id'] ?? '') !== '') {
            $runThreads[] = (string) $row['last_thread_id'];
        }

        return $row;
    };
    // The status order 2 already has: the change is real for the chat and
    // the history, and leaves the order as it was.
    $setStatus = static function (string $id) use ($call): NeuronAI\Chat\Messages\ToolCallMessage {
        return $call('somcp_set_order_status', $id, ['id_order' => 2, 'status_id' => (int) (new Order(2))->current_state]);
    };
    try {
        // Once, whatever the calls: the second finds nothing due.
        SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(new NeuronAI\Chat\Messages\AssistantMessage('Report ready.')));
        $idOnce = $runTask(['mode' => 'auto']);
        $ran = [SomcpAssistantTask::runDue($taskShop), SomcpAssistantTask::runDue($taskShop)];
        $once = $taskRow($idOnce);
        if ($ran !== [1, 0] || ($once['last_status'] ?? '') !== 'done' || ($once['last_thread_id'] ?? '') === ''
            || $once['busy_until'] !== null || $once['last_run'] === null || strtotime((string) $once['next_run']) <= time()) {
            $runFailures[] = 'a due task: ran ' . json_encode($ran) . ', then ' . json_encode(array_intersect_key($once, array_flip(['last_status', 'last_thread_id', 'last_run', 'next_run', 'busy_until'])));
        }
        $title = (string) Db::getInstance()->getValue('SELECT `title` FROM `' . _DB_PREFIX_ . 'somcp_assistant_thread` WHERE `thread_id` = \'' . pSQL((string) ($once['last_thread_id'] ?? '')) . '\'');
        if ($title !== 'Shop test - scheduled run') {
            $runFailures[] = 'the conversation of a run is not named after the task: ' . json_encode($title);
        }
        Db::getInstance()->update('somcp_assistant_task', ['active' => 0], '`id_task` = ' . (int) $idOnce);

        // Manual: the change waits for the employee in the conversation.
        SomcpAssistantChat::overrideProvider(new NeuronAI\Testing\FakeAIProvider(
            $call(SomcpAssistantChat::FIND_TOOL, 'task_find', ['load' => ['somcp_set_order_status']]),
            $setStatus('task_manual'),
            new NeuronAI\Chat\Messages\AssistantMessage('Done.')
        ));
        $idManual = $runTask(['mode' => 'manual']);
        SomcpAssistantTask::runDue($taskShop);
        $manual = $taskRow($idManual);
        if (($manual['last_status'] ?? '') !== SomcpAssistantTask::WAITING_APPROVAL) {
            $runFailures[] = 'a manual task does not stop on a change: ' . json_encode($manual['last_status'] ?? null);
        }
        Db::getInstance()->update('somcp_assistant_task', ['active' => 0], '`id_task` = ' . (int) $idManual);

        // Auto: the change is approved and the run ends.
        $autoProvider = new NeuronAI\Testing\FakeAIProvider(
            $call(SomcpAssistantChat::FIND_TOOL, 'task_find', ['load' => ['somcp_set_order_status']]),
            $setStatus('task_auto'),
            new NeuronAI\Chat\Messages\AssistantMessage('Done.')
        );
        SomcpAssistantChat::overrideProvider($autoProvider);
        $idAuto = $runTask(['mode' => 'auto']);
        SomcpAssistantTask::runDue($taskShop);
        $auto = $taskRow($idAuto);
        if (($auto['last_status'] ?? '') !== 'done' || count($autoProvider->getRecorded()) !== 3) {
            $runFailures[] = 'an auto task does not make its change: ' . json_encode($auto['last_status'] ?? null) . ' after ' . count($autoProvider->getRecorded()) . ' calls of the model';
        }
        Db::getInstance()->update('somcp_assistant_task', ['active' => 0], '`id_task` = ' . (int) $idAuto);

        // An employee who may no longer use the chat: his task pauses.
        $idRunEmployee = permissionlessEmployee((int) $context->language->id);
        $runEmployee = new Employee($idRunEmployee);
        $runEmployee->active = false;
        $runEmployee->update();
        $idAway = $runTask(['id_employee' => $idRunEmployee]);
        SomcpAssistantTask::runDue($taskShop);
        $away = $taskRow($idAway);
        if ((int) ($away['active'] ?? 1) !== 0 || ($away['last_status'] ?? '') !== SomcpAssistantTask::EMPLOYEE_UNAVAILABLE || $away['busy_until'] !== null) {
            $runFailures[] = 'the task of an inactive employee is not paused: ' . json_encode(array_intersect_key($away, array_flip(['active', 'last_status', 'busy_until'])));
        }
        // And the tasks of an employee deleted from the back office.
        $idLater = $runTask(['id_employee' => $idRunEmployee, 'next_run' => date('Y-m-d H:i:s', time() + 86400)]);
        $runEmployee->delete();
        (new Profile((int) $runEmployee->id_profile))->delete();
        $idRunEmployee = 0;
        $later = $taskRow($idLater);
        if ((int) ($later['active'] ?? 1) !== 0 || ($later['last_status'] ?? '') !== SomcpAssistantTask::EMPLOYEE_UNAVAILABLE) {
            $runFailures[] = 'the task of a deleted employee is not paused: ' . json_encode(array_intersect_key($later, array_flip(['active', 'last_status'])));
        }

        // Over the cap: no conversation, the next run at its time.
        Configuration::updateValue(SomcpAssistant::TOKEN_CAP, 1, false, null, $taskShop);
        Db::getInstance()->execute('INSERT INTO `' . _DB_PREFIX_ . 'somcp_assistant_usage` (`id_assistant`, `id_shop`, `month`, `input_tokens`)'
            . ' VALUES (' . (int) $idRunAssistant . ', ' . $taskShop . ", '" . pSQL(date('Y-m')) . "', 10)"
            . ' ON DUPLICATE KEY UPDATE `input_tokens` = `input_tokens` + 10');
        $idCapped = $runTask(['mode' => 'auto']);
        SomcpAssistantTask::runDue($taskShop);
        $capped = $taskRow($idCapped);
        if (($capped['last_status'] ?? '') !== SomcpAssistantTask::CAP_REACHED || ($capped['last_thread_id'] ?? 'x') !== ''
            || (int) ($capped['active'] ?? 0) !== 1 || strtotime((string) ($capped['next_run'] ?? '')) <= time()) {
            $runFailures[] = 'a task over the cap: ' . json_encode(array_intersect_key($capped, array_flip(['last_status', 'last_thread_id', 'active', 'next_run'])));
        }
    } catch (Throwable $e) {
        $runFailures[] = get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        foreach ($runTasks as $idTask) {
            Db::getInstance()->delete('somcp_assistant_task', '`id_task` = ' . (int) $idTask);
        }
        $cleaner = new SomcpAssistantChat($employee, $taskShop);
        foreach (array_unique($runThreads) as $threadId) {
            $made = $cleaner->thread($threadId);
            if ($made !== null) {
                $cleaner->deleteThread($made);
            }
        }
        if ($idRunEmployee > 0) {
            $leftEmployee = new Employee($idRunEmployee);
            $idLeftProfile = (int) $leftEmployee->id_profile;
            $leftEmployee->delete();
            (new Profile($idLeftProfile))->delete();
        }
        Db::getInstance()->delete('somcp_assistant_usage', '`id_assistant` = ' . (int) $idRunAssistant);
        Configuration::deleteByName(SomcpAssistant::TOKEN_CAP);
        if ($capWas !== false && $capWas !== null && $capWas !== '') {
            Configuration::updateValue(SomcpAssistant::TOKEN_CAP, $capWas, false, null, $taskShop);
        }
        SomcpAssistant::delete($idRunAssistant);
        SomcpAssistantChat::overrideProvider(null);
    }
    ++$assistantChecks;
    if ($runFailures !== []) {
        $failures[] = 'scheduled tasks run: ' . implode('; ', $runFailures);
    } else {
        printf("  %-6s %s\n", 'ok', 'scheduled tasks run (once, manual, auto, an employee gone, the cap)');
    }

    // A local assistant, through O'So AI Relay. A code pairs once, in any case
    // and with or without its dash; the token reports the models and only
    // those that passed the tool test can be chosen; a request the chat
    // queues is taken once, answered and read back; a relay gone quiet fails
    // the chat at once instead of keeping it waiting; and removing the
    // assistant revokes the token.
    $relayCheck = static function (bool $ok, string $label) use (&$failures, &$assistantChecks): void {
        ++$assistantChecks;
        if (!$ok) {
            $failures[] = 'local assistant: ' . $label;
        }
    };
    $idLocal = 0;
    try {
        $idRelay = SomcpRelay::createPairing();
        $relay = SomcpRelay::get($idRelay);
        $code = (string) ($relay['code'] ?? '');
        $relayCheck((bool) preg_match('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code), 'the pairing code is not shown as XXXX-XXXX');
        $token = SomcpRelay::pair(strtolower(str_replace('-', '', $code)), '0.1.0', 'linux/amd64');
        $relayCheck($token !== '', 'a valid code typed in lower case without its dash did not pair');
        $relayCheck(SomcpRelay::pair($code, '0.1.0', 'linux/amd64') === '', 'a pairing code worked twice');
        $relayCheck((SomcpRelay::authenticate($token)['id_relay'] ?? 0) === $idRelay, 'the token does not lead back to its relay');
        $relayCheck(SomcpRelay::authenticate('wrong') === null, 'an unknown token was accepted');

        SomcpRelay::hello($idRelay, ['software' => 'Ollama', 'models' => [
            ['id' => 'qwen2.5:7b', 'tools' => true],
            ['id' => 'gemma2:2b', 'tools' => false],
            ['id' => 'untested'],
        ]]);
        $relay = SomcpRelay::get($idRelay);
        $relayCheck($relay !== null && SomcpRelay::toolModels($relay) === ['qwen2.5:7b'], 'models without a passed tool test are offered');
        $local = ['model' => 'gemma2:2b', 'role' => '', 'active' => true, 'token_cap' => 0];
        $relayCheck(SomcpAssistant::saveLocal(0, $idRelay, $local) === 0, 'a model that failed the tool test was saved');
        $idLocal = SomcpAssistant::saveLocal(0, $idRelay, ['model' => 'qwen2.5:7b'] + $local);
        $saved = SomcpAssistant::edited($idLocal);
        $relayCheck($saved !== null && $saved['local'] && $saved['label'] === 'Ollama' && $saved['online'], 'the local assistant is not saved online under the name of its AI');

        // Nobody chatting: the relays may rest; a queued request wakes them.
        SomcpRelay::purge();
        $relayCheck(!SomcpRelay::awake(), 'the relays stay awake with nobody chatting');
        $key = SomcpRelay::enqueue($idRelay, ['model' => 'qwen2.5:7b', 'messages' => [['role' => 'user', 'content' => 'Hello']]]);
        $relayCheck(SomcpRelay::awake(), 'a request from the chat did not wake the relays');
        $job = SomcpRelay::claim($idRelay);
        $relayCheck(($job['id'] ?? '') === $key && ($job['request']['model'] ?? '') === 'qwen2.5:7b', 'the relay did not get the queued request');
        $relayCheck(SomcpRelay::claim($idRelay) === null, 'one request was handed out twice');
        $relayCheck(SomcpRelay::complete($idRelay, $key, 200, '{"choices":[{"message":{"role":"assistant","content":"Hi"}}]}', ''), 'the answer was refused');
        $answer = SomcpRelay::wait($key, 2.0);
        $relayCheck(($answer['status'] ?? 0) === 200 && strpos((string) ($answer['body'] ?? ''), '"Hi"') !== false, 'the chat did not read the answer back');

        // Quiet for two hours: the chat says so rather than wait for nobody.
        Db::getInstance()->update('somcp_relay', ['last_seen' => date('Y-m-d H:i:s', time() - 7200)], '`id_relay` = ' . $idRelay);
        $localThread = $chat->newThread($idLocal);
        $started = microtime(true);
        $view = $chat->send($localThread, 'Hello');
        $relayCheck($view['error'] !== '' && microtime(true) - $started < 10, 'an offline relay did not fail the chat at once');
        $relayCheck((int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_relay_job` WHERE `id_relay` = ' . $idRelay, false) === 0, 'a request was queued for an offline relay');
        $chat->deleteThread($localThread);

        SomcpAssistant::delete($idLocal);
        $idLocal = 0;
        $relayCheck(SomcpRelay::authenticate($token) === null, 'removing the local assistant did not revoke its relay');
    } catch (Throwable $e) {
        $failures[] = 'local assistant: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    if ($idLocal > 0) {
        SomcpAssistant::delete($idLocal);
    }

    // Multistore turned off after the assistants were added for all shops:
    // the chat keeps them, so the settings page has to show them and let the
    // merchant change or remove them, rather than an empty level of the shop.
    $sharedCheck = static function (bool $ok, string $label) use (&$failures, &$assistantChecks): void {
        ++$assistantChecks;
        if (!$ok) {
            $failures[] = 'assistants without multistore: ' . $label;
        }
    };
    $multistoreWas = Configuration::getGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE');
    $idShared = 0;
    try {
        Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', '0');
        Shop::resetStaticCache();
        $idShop = (int) $context->shop->id;
        $idGroup = (int) Shop::getGroupFromShop($idShop, true);
        // Only meaningful while nothing nearer than all shops has assistants.
        if (SomcpAssistant::atLevel($idShop, 0) === [] && SomcpAssistant::atLevel(0, $idGroup) === []) {
            Db::getInstance()->insert('somcp_assistant', [
                'provider' => 'anthropic', 'api_key' => '', 'level' => 'custom', 'model' => 'claude-shop-test',
                'role' => '', 'id_shop' => 0, 'id_shop_group' => 0, 'active' => 1, 'is_default' => 1,
            ]);
            $idShared = (int) Db::getInstance()->Insert_ID();
            $ids = static function (array $rows): array {
                return array_map('intval', array_column($rows, 'id_assistant'));
            };
            $state = SomcpAssistant::editedState();
            $sharedCheck($state['own'] && $ids($state['assistants']) === $ids(SomcpAssistant::forShop($idShop)), 'the page does not list the assistants the chat uses');
            $sharedCheck(in_array($idShared, $ids($state['assistants']), true), 'an assistant of all shops is missing from the page');
            SomcpAssistant::delete($idShared);
            $sharedCheck((int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_assistant` WHERE `id_assistant` = ' . $idShared, false) === 0, 'an assistant of all shops could not be removed');
        } else {
            printf("  %-6s %s\n", 'skip', 'assistants without multistore (this shop or its group has assistants)');
        }
    } catch (Throwable $e) {
        $failures[] = 'assistants without multistore: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    // Removed by the check above when it passes; never left behind when not.
    if ($idShared > 0) {
        Db::getInstance()->delete('somcp_assistant', '`id_assistant` = ' . $idShared);
    }
    if ($multistoreWas === false) {
        Configuration::deleteByName('PS_MULTISHOP_FEATURE_ACTIVE');
    } else {
        Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', (string) $multistoreWas);
    }
    Shop::resetStaticCache();
}

// A merchandise return, read back by the tools of Customer Service >
// Merchandise Returns: a fresh shop has none, and the JSON scenarios cannot
// write one. Order 1 of the demo data (XKBKNABJK) has two lines, 1 and 2, of
// one product each on every version; the return is removed afterwards.
$listReturns = $registry->get('somcp_list_merchandise_returns');
if ($listReturns !== null) {
    $returnCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $idReturn = 0;
    try {
        $return = new OrderReturn();
        $return->id_order = 1;
        $return->id_customer = (int) (new Order(1))->id_customer;
        $return->state = 1;
        $return->question = 'Shop test';
        if (!$return->add()) {
            throw new RuntimeException('the return could not be written');
        }
        $idReturn = (int) $return->id;
        // PrestaShop 8 asks for the customized lines too, 9 no longer does:
        // empty on both, and the extra arguments are ignored on 9.
        $return->addReturnDetail([1, 2], [1, 1], [], []);

        ++$calls;
        $result = $returnCall($listReturns, ['id_order' => 1]);
        $listed = json_decode(SomcpTool::resultText($result), true);
        $row = is_array($listed) ? ($listed['returns'][0] ?? null) : null;
        if (!empty($result['isError']) || !is_array($row) || (int) $row['id_order_return'] !== $idReturn
            || (int) $row['status_id'] !== 1 || $row['order_reference'] !== 'XKBKNABJK') {
            $failures[] = 'somcp_list_merchandise_returns (a return of order 1): expected it with status 1 - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_merchandise_returns (a return of order 1)');
        }

        ++$calls;
        $result = $returnCall($listReturns, ['status_id' => 999999]);
        if (empty($result['isError']) || strpos(SomcpTool::resultText($result), 'somcp_list_return_statuses') === false) {
            $failures[] = 'somcp_list_merchandise_returns (an unknown status): expected a refusal naming somcp_list_return_statuses - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_merchandise_returns (an unknown status refused)');
        }

        $getReturn = $registry->get('somcp_get_merchandise_return');
        if ($getReturn !== null) {
            ++$calls;
            $result = $returnCall($getReturn, ['id_order_return' => $idReturn]);
            $read = json_decode(SomcpTool::resultText($result), true);
            $lines = is_array($read) && is_array($read['products'] ?? null) ? $read['products'] : [];
            $details = array_map('intval', array_column($lines, 'id_order_detail'));
            sort($details);
            // No Returns form before the return is accepted, as the page shows --.
            if (!empty($result['isError']) || (int) ($read['status_id'] ?? 0) !== 1 || ($read['explanation'] ?? null) !== 'Shop test'
                || !is_array($read) || !array_key_exists('returns_form', $read) || $read['returns_form'] !== null
                || $details !== [1, 2] || array_map('intval', array_column($lines, 'quantity')) !== [1, 1]) {
                $failures[] = 'somcp_get_merchandise_return (the return of order 1): expected status 1, no Returns form, the explanation and lines 1 and 2 of one each - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_get_merchandise_return (the return of order 1)');
            }
        }

        // The status changed as Save does, then the same status again
        // changes nothing: the read given back must not e-mail the customer
        // a second time.
        $updateReturn = $registry->get('somcp_update_merchandise_return');
        if ($updateReturn !== null) {
            ++$calls;
            $result = $returnCall($updateReturn, ['id_order_return' => $idReturn, 'status_id' => 2]);
            $answer = json_decode(SomcpTool::resultText($result), true);
            $stored = (int) Db::getInstance()->getValue('SELECT `state` FROM `' . _DB_PREFIX_ . 'order_return` WHERE `id_order_return` = ' . $idReturn);
            if (!empty($result['isError']) || ($answer['changed'] ?? null) !== true || (int) ($answer['previous_status_id'] ?? 0) !== 1
                || (int) ($answer['status_id'] ?? 0) !== 2 || $stored !== 2) {
                $failures[] = 'somcp_update_merchandise_return (status 1 to 2): expected changed, previous 1 and the row at 2 - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_merchandise_return (status 1 to 2)');
            }

            ++$calls;
            $result = $returnCall($updateReturn, ['id_order_return' => $idReturn, 'status_id' => 2]);
            $answer = json_decode(SomcpTool::resultText($result), true);
            if (!empty($result['isError']) || ($answer['changed'] ?? null) !== false || array_key_exists('email_sent', is_array($answer) ? $answer : [])) {
                $failures[] = 'somcp_update_merchandise_return (the status already held): expected changed false and no mail - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_merchandise_return (the status already held)');
            }

            // The read given back whole, with the status it now holds.
            if ($getReturn !== null) {
                ++$calls;
                $read = json_decode(SomcpTool::resultText($returnCall($getReturn, ['id_order_return' => $idReturn])), true);

                // Waiting for package: the Returns form, rendered the way
                // somcp_download_file reads it.
                ++$calls;
                $query = SomcpDownload::query((string) ($read['returns_form'][SomcpDownload::ARG_REF] ?? ''));
                $form = SomcpDownload::check($query, (int) $employee->id, (int) $context->shop->id) === ''
                    ? SomcpDownload::file($query['kind'], $query['id'], (int) $context->shop->id)
                    : 'refused';
                if (!is_array($form) || $form['mime'] !== 'application/pdf' || strncmp($form['bytes'], '%PDF', 4) !== 0) {
                    $failures[] = 'somcp_get_merchandise_return (the Returns form at status 2): expected a PDF - '
                        . json_encode(is_array($form) ? ['name' => $form['name'], 'mime' => $form['mime']] : [$form, $read['returns_form'] ?? null]);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_get_merchandise_return (the Returns form at status 2)');
                }

                $result = $returnCall($updateReturn, is_array($read) ? $read : []);
                $answer = json_decode(SomcpTool::resultText($result), true);
                if (!empty($result['isError']) || ($answer['changed'] ?? null) !== false) {
                    $failures[] = 'somcp_update_merchandise_return (the read given back): expected changed false - ' . excerpt($result);
                } else {
                    printf("  %-6s %s\n", 'ok', 'somcp_update_merchandise_return (the read given back)');
                }
            }
        }

        // A line taken out as the Delete button of the form does, then the
        // last line kept, and a line the return no longer holds refused
        // where the core would report a deletion of nothing.
        $deleteLine = $registry->get('somcp_delete_merchandise_return_product');
        if ($deleteLine !== null) {
            ++$calls;
            $result = $returnCall($deleteLine, ['id_order_return' => $idReturn, 'id_order_detail' => 2]);
            $answer = json_decode(SomcpTool::resultText($result), true);
            $rows = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_return_detail` WHERE `id_order_return` = ' . $idReturn);
            if (!empty($result['isError']) || (int) ($answer['products_left'] ?? 0) !== 1 || (int) ($answer['line']['id_order_detail'] ?? 0) !== 2 || $rows !== 1) {
                $failures[] = 'somcp_delete_merchandise_return_product (line 2): expected it removed, one line left - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_merchandise_return_product (line 2)');
            }

            ++$calls;
            $result = $returnCall($deleteLine, ['id_order_return' => $idReturn, 'id_order_detail' => 1]);
            if (empty($result['isError']) || strpos(SomcpTool::resultText($result), 'keeps at least one product') === false) {
                $failures[] = 'somcp_delete_merchandise_return_product (the last line): expected a refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_merchandise_return_product (the last line refused)');
            }

            ++$calls;
            $result = $returnCall($deleteLine, ['id_order_return' => $idReturn, 'id_order_detail' => 2]);
            if (empty($result['isError']) || strpos(SomcpTool::resultText($result), 'no line of this merchandise return has the identifier 2') === false) {
                $failures[] = 'somcp_delete_merchandise_return_product (a line already removed): expected a refusal - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_merchandise_return_product (a line already removed refused)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'merchandise returns: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        if ($idReturn > 0) {
            Db::getInstance()->delete('order_return_detail', '`id_order_return` = ' . $idReturn);
            Db::getInstance()->delete('order_return', '`id_order_return` = ' . $idReturn);
        }
    }
}

// A visitor registered from the newsletter block, read back by
// somcp_list_newsletter_registrations: a fresh shop has none, and the JSON
// scenarios cannot write one. The row is removed afterwards.
$listRegistrations = $registry->get('somcp_list_newsletter_registrations');
if ($listRegistrations !== null && Module::isEnabled('ps_emailsubscription')) {
    $idVisitor = 0;
    try {
        $idShopRun = (int) $context->shop->id;
        Db::getInstance()->insert('emailsubscription', [
            'id_shop' => $idShopRun,
            'id_shop_group' => (int) Shop::getGroupFromShop($idShopRun),
            'email' => 'shop-test-visitor@example.com',
            'newsletter_date_add' => date('Y-m-d H:i:s'),
            'ip_registration_newsletter' => '127.0.0.1',
            'active' => 1,
            'id_lang' => (int) Configuration::get('PS_LANG_DEFAULT'),
        ]);
        $idVisitor = (int) Db::getInstance()->Insert_ID();

        ++$calls;
        $arguments = ['kind' => 'visitor'];
        $result = $listRegistrations->call($arguments, [
            'id_shop' => $idShopRun,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $listRegistrations->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $listed = json_decode(SomcpTool::resultText($result), true);
        $row = is_array($listed) ? ($listed['registrations'][0] ?? null) : null;
        if (!empty($result['isError']) || !is_array($row) || $row['kind'] !== 'visitor' || (int) $row['id_registration'] !== $idVisitor
            || $row['email'] !== 'shop-test-visitor@example.com' || (int) $listed['total_count'] !== 1) {
            $failures[] = 'somcp_list_newsletter_registrations (a visitor): expected the row written, alone - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_newsletter_registrations (a visitor)');
        }

        // The file of somcp_export_newsletter_addresses, read back the way
        // somcp_download_file reads it: the subscribed account among the
        // accounts, the visitor with the N of the module among the visitors,
        // and a country that leaves the visitors out, as the module does.
        $exportNewsletter = $registry->get('somcp_export_newsletter_addresses');
        if ($exportNewsletter !== null && $idVisitor > 0) {
            $runExport = static function (array $arguments) use ($exportNewsletter, $idShopRun, $employee, $context): array {
                $result = $exportNewsletter->call($arguments, [
                    'id_shop' => $idShopRun,
                    'id_employee' => (int) $employee->id,
                    'id_lang' => (int) $context->language->id,
                    'id_client' => 0,
                    'scopes' => implode(' ', $exportNewsletter->getRequiredScopes()),
                    'responses' => [],
                    'resumed' => [],
                    'capabilities' => [],
                    'arguments' => $arguments,
                ]);
                $answer = json_decode(SomcpTool::resultText($result), true);
                $answer = is_array($answer) ? $answer : ['error' => SomcpTool::resultText($result)];
                $query = SomcpDownload::query((string) ($answer['file'][SomcpDownload::ARG_REF] ?? ''));
                $file = SomcpDownload::check($query, (int) $employee->id, $idShopRun) === ''
                    ? SomcpDownload::file($query['kind'], $query['id'], $idShopRun)
                    : null;
                $answer['_bytes'] = is_array($file) ? (string) $file['bytes'] : '';

                return $answer;
            };

            $calls += 3;
            $accounts = $runExport(['subscribers' => 'with_account']);
            if (($accounts['exported'] ?? null) !== true
                || strpos($accounts['_bytes'], "id;shop_name;gender;lastname;firstname;email;subscribed;subscribed_on;iso_language\n") !== 0
                || strpos($accounts['_bytes'], ';somcp-create-2@example.com;1;') === false
                || strpos($accounts['_bytes'], 'shop-test-visitor@example.com') !== false) {
                $failures[] = 'somcp_export_newsletter_addresses (with an account): expected the subscribed account in the file - '
                    . json_encode($accounts);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_export_newsletter_addresses (with an account)');
            }

            $visitors = $runExport(['subscribers' => 'without_account']);
            if (($visitors['exported'] ?? null) !== true || (int) ($visitors['visitors'] ?? 0) !== 1
                || strpos($visitors['_bytes'], "\nN" . $idVisitor . ';') === false
                || strpos($visitors['_bytes'], ';shop-test-visitor@example.com;1;') === false) {
                $failures[] = 'somcp_export_newsletter_addresses (without an account): expected the visitor, numbered N' . $idVisitor . ' - '
                    . json_encode($visitors);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_export_newsletter_addresses (without an account)');
            }

            $country = $runExport(['subscribers' => 'without_account', 'id_country' => (int) Configuration::get('PS_COUNTRY_DEFAULT')]);
            if (($country['visitors_left_out'] ?? null) !== true || (int) ($country['visitors'] ?? -1) !== 0) {
                $failures[] = 'somcp_export_newsletter_addresses (a country): expected the visitors left out - ' . json_encode($country);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_export_newsletter_addresses (a country)');
            }
        }

        // The same row switched off by somcp_unsubscribe_newsletter_visitor,
        // as the Subscribed switch does: kept with active 0, gone from the
        // list, and a second call writes nothing.
        $unsubscribe = $registry->get('somcp_unsubscribe_newsletter_visitor');
        if ($unsubscribe !== null && $idVisitor > 0) {
            $runUnsubscribe = static function () use ($unsubscribe, $idVisitor, $idShopRun, $employee, $context): array {
                $arguments = ['id_registration' => $idVisitor];

                return $unsubscribe->call($arguments, [
                    'id_shop' => $idShopRun,
                    'id_employee' => (int) $employee->id,
                    'id_lang' => (int) $context->language->id,
                    'id_client' => 0,
                    'scopes' => implode(' ', $unsubscribe->getRequiredScopes()),
                    'responses' => [],
                    'resumed' => [],
                    'capabilities' => [],
                    'arguments' => $arguments,
                ]);
            };

            ++$calls;
            $result = $runUnsubscribe();
            $answer = json_decode(SomcpTool::resultText($result), true);
            $active = Db::getInstance()->getValue('SELECT `active` FROM `' . _DB_PREFIX_ . 'emailsubscription` WHERE `id` = ' . $idVisitor);
            $arguments = ['kind' => 'visitor'];
            $listed = json_decode(SomcpTool::resultText($listRegistrations->call($arguments, [
                'id_shop' => $idShopRun,
                'id_employee' => (int) $employee->id,
                'id_lang' => (int) $context->language->id,
                'id_client' => 0,
                'scopes' => implode(' ', $listRegistrations->getRequiredScopes()),
                'responses' => [],
                'resumed' => [],
                'capabilities' => [],
                'arguments' => $arguments,
            ])), true);
            if (!empty($result['isError']) || !is_array($answer) || $answer['changed'] !== true || $answer['subscribed'] !== false
                || (int) $answer['id_registration'] !== $idVisitor || $active === false || (int) $active !== 0
                || !is_array($listed) || (int) $listed['total_count'] !== 0) {
                $failures[] = 'somcp_unsubscribe_newsletter_visitor (a visitor): expected the row kept, switched off and gone from the list - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_unsubscribe_newsletter_visitor (a visitor)');
            }

            ++$calls;
            $result = $runUnsubscribe();
            $answer = json_decode(SomcpTool::resultText($result), true);
            if (!empty($result['isError']) || !is_array($answer) || $answer['changed'] !== false) {
                $failures[] = 'somcp_unsubscribe_newsletter_visitor (already off): expected changed false - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_unsubscribe_newsletter_visitor (already off)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'newsletter registrations: ' . get_class($e) . ' - ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        if ($idVisitor > 0) {
            Db::getInstance()->delete('emailsubscription', '`id` = ' . $idVisitor);
        }
    }
}

// The block of Stats > Catalog statistics (#104): the summary of
// somcp_list_unsold_products held to the same counts read on the shop, and
// its products never purchased to the list itself with no stock condition.
$listUnsold = $registry->get('somcp_list_unsold_products');
if ($listUnsold !== null) {
    ++$calls;
    try {
        $idShopRun = (int) $context->shop->id;
        $arguments = ['min_quantity' => 0];
        $result = SomcpToolRegistry::run($listUnsold, $arguments, [
            'id_shop' => $idShopRun,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $listUnsold->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
        $answer = json_decode(SomcpTool::resultText($result), true);
        $summary = is_array($answer) && is_array($answer['summary'] ?? null) ? $answer['summary'] : [];
        $active = 'SELECT p.`id_product` FROM `' . _DB_PREFIX_ . 'product` p
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShopRun . '
            WHERE ps.`active` = 1 AND p.`state` = ' . (int) Product::STATE_SAVED;
        $products = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM (' . $active . ') a', false);
        $images = (int) Db::getInstance()->getValue(
            'SELECT COUNT(DISTINCT i.`id_image`) FROM `' . _DB_PREFIX_ . 'image` i WHERE i.`id_product` IN (' . $active . ')',
            false
        );
        $sold = (int) Db::getInstance()->getValue(
            'SELECT IFNULL(SUM(od.`product_quantity`), 0) FROM `' . _DB_PREFIX_ . 'order_detail` od
             INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = od.`id_order`
             WHERE o.`valid` = 1 AND o.`id_shop` = ' . $idShopRun,
            false
        );
        if (!empty($result['isError']) || $summary === [] || ($summary['products'] ?? null) !== $products
            || ($summary['images'] ?? null) !== $images || ($summary['quantity_sold'] ?? null) !== $sold
            || ($summary['products_never_purchased'] ?? null) !== (int) ($answer['total_count'] ?? -1)) {
            $failures[] = 'somcp_list_unsold_products (summary): expected ' . $products . ' products, ' . $images
                . ' images, ' . $sold . ' bought, and as many never purchased as listed - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_unsold_products (summary)');
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_list_unsold_products (summary): ' . get_class($e) . ' - ' . $e->getMessage();
    }
}

// A predefined message of Customer Service > Order Messages (#610), created
// and read back with somcp_list_order_messages: the JSON scenarios only hold
// refusals, since a created message would stay for the next calls. The
// message is removed afterwards, whatever happened.
$createOrderMessage = $registry->get('somcp_create_order_message');
$listOrderMessages = $registry->get('somcp_list_order_messages');
if ($createOrderMessage !== null && $listOrderMessages !== null) {
    $orderMessageCall = static function (SomcpTool $tool, array $arguments) use ($context, $employee): array {
        return SomcpToolRegistry::run($tool, $arguments, [
            'id_shop' => (int) $context->shop->id,
            'id_employee' => (int) $employee->id,
            'id_lang' => (int) $context->language->id,
            'id_client' => 0,
            'scopes' => implode(' ', $tool->getRequiredScopes()),
            'responses' => [],
            'resumed' => [],
            'capabilities' => [],
            'arguments' => $arguments,
        ]);
    };
    $idTestOrderMessage = 0;
    $calls += 2;
    try {
        $result = $orderMessageCall($createOrderMessage, [
            'languages' => ['en'],
            'name' => ['en' => 'Somcp test'],
            'message' => ['en' => "Hello,\r\nSomcp test message."],
        ]);
        $answer = json_decode(SomcpTool::resultText($result), true);
        $idTestOrderMessage = is_array($answer) ? (int) ($answer['id_order_message'] ?? 0) : 0;
        if (!empty($result['isError']) || $idTestOrderMessage === 0 || ($answer['created'] ?? null) !== true
            || ($answer['order_message']['message'] ?? null) !== "Hello,\nSomcp test message.") {
            $failures[] = 'somcp_create_order_message (name and message): expected it created, line break kept - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_create_order_message (name and message)');
        }

        $result = $orderMessageCall($listOrderMessages, ['language' => 'en', 'name' => 'Somcp test']);
        $listed = json_decode(SomcpTool::resultText($result), true);
        $found = false;
        foreach (is_array($listed) ? ($listed['order_messages'] ?? []) : [] as $row) {
            if ((int) ($row['id_order_message'] ?? 0) === $idTestOrderMessage && ($row['name'] ?? null) === 'Somcp test') {
                $found = true;
            }
        }
        if (!$found) {
            $failures[] = 'somcp_list_order_messages (after the create): expected the new message - ' . excerpt($result);
        } else {
            printf("  %-6s %s\n", 'ok', 'somcp_list_order_messages (after the create, listed)');
        }

        // The update of the same message (#611): its text changed and read
        // back, then its list row given back whole, which must change nothing.
        $updateOrderMessage = $registry->get('somcp_update_order_message');
        if ($updateOrderMessage !== null && $idTestOrderMessage > 0) {
            $calls += 2;
            $result = $orderMessageCall($updateOrderMessage, [
                'id_order_message' => $idTestOrderMessage,
                'languages' => ['en'],
                'message' => ['en' => 'Somcp test message, changed.'],
            ]);
            $answer = json_decode(SomcpTool::resultText($result), true);
            if (!empty($result['isError']) || !is_array($answer) || ($answer['changed'] ?? null) !== true
                || ($answer['order_message']['message'] ?? null) !== 'Somcp test message, changed.'
                || ($answer['changes'][0] ?? null) === null
                || [$answer['changes'][0]['field'] ?? null, $answer['changes'][0]['language'] ?? null] !== ['message', 'en']) {
                $failures[] = 'somcp_update_order_message (the message): expected it changed - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_order_message (the message)');
            }

            $row = SomcpToolListOrderMessages::row($idTestOrderMessage, (int) Configuration::get('PS_LANG_DEFAULT'));
            $result = $row !== null ? $orderMessageCall($updateOrderMessage, $row) : ['content' => [['text' => 'no list row']]];
            $answer = json_decode(SomcpTool::resultText($result), true);
            if (!is_array($answer) || ($answer['changed'] ?? null) !== false) {
                $failures[] = 'somcp_update_order_message (its list row given back): expected no change - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_update_order_message (its list row given back, no change)');
            }
        }

        // The delete of the same message (#612), then a second call, which
        // must be refused as unknown rather than read as a success.
        $deleteOrderMessage = $registry->get('somcp_delete_order_message');
        if ($deleteOrderMessage !== null && $idTestOrderMessage > 0) {
            $calls += 2;
            $result = $orderMessageCall($deleteOrderMessage, ['id_order_message' => $idTestOrderMessage]);
            $answer = json_decode(SomcpTool::resultText($result), true);
            if (!empty($result['isError']) || !is_array($answer) || ($answer['deleted'] ?? null) !== true
                || ($answer['name'] ?? null) !== 'Somcp test'
                || Validate::isLoadedObject(new OrderMessage($idTestOrderMessage))) {
                $failures[] = 'somcp_delete_order_message (the test message): expected it deleted - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_order_message (the test message)');
            }

            $result = $orderMessageCall($deleteOrderMessage, ['id_order_message' => $idTestOrderMessage]);
            if (empty($result['isError']) || strpos(SomcpTool::resultText($result), 'Nothing was deleted.') !== 0) {
                $failures[] = 'somcp_delete_order_message (a second call): expected it refused as unknown - ' . excerpt($result);
            } else {
                printf("  %-6s %s\n", 'ok', 'somcp_delete_order_message (a second call, refused)');
            }
        }
    } catch (Throwable $e) {
        $failures[] = 'somcp_create_order_message: ' . get_class($e) . ' - ' . $e->getMessage();
    } finally {
        // Left by a step that failed before the delete, or by the delete itself.
        if ($idTestOrderMessage > 0 && Validate::isLoadedObject(new OrderMessage($idTestOrderMessage))) {
            (new OrderMessage($idTestOrderMessage))->delete();
        }
    }
}

// The news of a new version (SomcpUpdate): the titles of its changelog
// section, whether an entry is a line of its own, as until 2.1.1, or an item
// of a list, as since 2.1.2 - whose window showed nothing. A title that runs
// long is cut, never dropped, and the same one is listed once.
if (class_exists('SomcpUpdate')) {
    ++$calls;
    $titlesOf = new ReflectionMethod('SomcpUpdate', 'titles');
    $titlesOf->setAccessible(true);
    $long = 'Choose from the conversation which modules a child theme enables, disables or resets when you put it in place; you are told what it would change before you do';
    $notes = "\n### Added\n\n- **Know which address fields your shop requires.** The new tool reads **Set required fields**.\n"
        . "- **" . $long . ".** The new tool sets these lists.\n"
        . "* **A star as a list mark:** read too.\n"
        . "  - **Know which address fields your shop requires.** Said twice.\n"
        . "\n### Fixed\n\n**Settings page.** The page was slow.\nNo title on this line, though **bold** is in it.\n";
    $read = $titlesOf->invoke(null, $notes);
    $mismatch = [];
    if (($read[0] ?? '') !== 'Know which address fields your shop requires' || ($read[2] ?? '') !== 'A star as a list mark'
        || ($read[3] ?? '') !== 'Settings page' || count($read) !== 4) {
        $mismatch[] = 'the titles read are ' . json_encode($read);
    }
    $cut = (string) ($read[1] ?? '');
    if (Tools::strlen($cut) > 120 || substr($cut, -3) !== '...' || strpos($long, substr($cut, 0, -3)) !== 0 || Tools::strlen($cut) < 80) {
        $mismatch[] = 'a title of ' . Tools::strlen($long) . ' characters is shown as ' . json_encode($cut);
    }
    // The section of 2.1.2 as the module ships it: every entry gives a title.
    $changelog = (string) @file_get_contents(_PS_MODULE_DIR_ . 'somcp/CHANGELOG.md');
    if (preg_match('/^## 2\.1\.2 [^\n]*\n(.*?)^## /ms', $changelog, $section) === 1) {
        $entries = preg_match_all('/^- \*\*/m', $section[1]);
        $found = count($titlesOf->invoke(null, $section[1]));
        if ($entries < 40 || $found !== $entries) {
            $mismatch[] = 'the section of 2.1.2 has ' . $entries . ' entries and gives ' . $found . ' titles';
        }
    }
    if ($titlesOf->invoke(null, 'No entry here.') !== []) {
        $mismatch[] = 'notes without an entry give titles';
    }
    if ($mismatch !== []) {
        $failures[] = 'SomcpUpdate (the titles of the news of a version): ' . implode('; ', $mismatch);
    } else {
        printf("  %-6s %s\n", 'ok', 'SomcpUpdate (the titles of the news of a version)');
    }
}

// The lists of scopes (#564): kept in TEXT by a fresh install, so the scopes
// of the module and of every module that declares its own fit whole, where
// a VARCHAR(500) cut them in the middle of a name.
++$calls;
if (SomcpOAuthServer::scopesCapacity() < 65535) {
    $failures[] = 'scopes columns: expected TEXT in the five tables that keep a list, the narrowest holds '
        . SomcpOAuthServer::scopesCapacity() . ' characters';
} else {
    printf("  %-6s %s\n", 'ok', 'scopes columns (a list of scopes is kept whole)');
}

// The history: every call above went through the door of the registry, so
// each tool was run with the history watching the database and the files.
// A tool that says it changed the shop while the history saw nothing made
// a change nobody could undo.
++$calls;
$blind = array_values(array_unique(SomcpHistory::blind()));
if ($blind !== []) {
    $failures[] = 'history: changed the shop without the history seeing it - ' . implode(', ', $blind);
} else {
    printf("  %-6s %s\n", 'ok', 'history (every change a tool announced was seen)');
}

echo "\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo "::error::$failure\n";
    }
    printf("%d problem(s) over %d calls, %d permission checks and %d assistant checks.\n", count($failures), $calls, $checks, $assistantChecks);
    exit(1);
}

// A notice too, so the run summary shows how much was exercised and a green
// job cannot hide a test that called nothing.
printf("::notice::Shop test OK on PrestaShop %s, PHP %s: %d calls, %d permission checks and %d assistant checks over %d tools.\n", _PS_VERSION_, PHP_VERSION, $calls, $checks, $assistantChecks, count($shipped));
exit(0);

/**
 * The start of an answer, enough to see why a call went the wrong way.
 *
 * @param array<string, mixed> $result
 */
function excerpt(array $result): string
{
    $text = '';
    foreach ($result['content'] ?? [] as $block) {
        $text .= (string) ($block['text'] ?? '') . ' ';
    }

    return substr(preg_replace('/\s+/', ' ', $text) ?? '', 0, 200);
}

/**
 * An active employee whose profile holds no back-office right at all.
 *
 * A new profile starts with every access off, which is the account a tool
 * must refuse. Its id, or 0 when PrestaShop would not create it.
 */
function permissionlessEmployee(int $idLang): int
{
    $profile = new Profile();
    $profile->name = [$idLang => 'Shop test - no rights'];
    if (!$profile->add()) {
        return 0;
    }

    $employee = new Employee();
    $employee->firstname = 'No';
    $employee->lastname = 'Rights';
    $employee->email = 'no-rights@example.com';
    // Never used to log in: the test asks the registry, not the login page.
    $employee->passwd = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
    $employee->id_profile = (int) $profile->id;
    $employee->id_lang = $idLang;
    $employee->active = true;

    return $employee->add() ? (int) $employee->id : 0;
}

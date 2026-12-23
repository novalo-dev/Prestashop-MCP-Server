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

/**
 * Checks that a shop updated from the last release ends up as a fresh install.
 *
 * Shops update in place: what a fresh install does and the upgrade scripts
 * forget - a hook, a table, a column, a key, a page of the menu - is missing
 * on every shop that updates, and nothing else would tell.
 *
 * Usage:
 *   php dev/shop-tests/upgraded.php <prestashop root> --save <file>
 *     right after a fresh install: writes what the module left in the shop.
 *   php dev/shop-tests/upgraded.php <prestashop root> --compare <file>
 *     on the last release installed, with the files of the module replaced:
 *     plays every upgrade/upgrade-X.Y.Z.php newer than the version the shop
 *     holds, as PrestaShop does, then compares the shop with the saved one.
 *     Each difference is reported as an annotation on its own line.
 *   php dev/shop-tests/upgraded.php <prestashop root> --dropped <file>
 *     the same shop, with no script called, as after an archive dropped on
 *     PrestaShop 8 or files copied over FTP: the first page of the back
 *     office must finish the update by itself, and keep the keys.
 * Exit code 0 when both match, 1 otherwise.
 */
$psRoot = realpath($argv[1] ?? '');
$mode = $argv[2] ?? '';
$file = $argv[3] ?? '';
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php') || !in_array($mode, ['--save', '--compare', '--dropped'], true) || $file === '') {
    fwrite(STDERR, "Usage: php dev/shop-tests/upgraded.php <prestashop root> --save|--compare|--dropped <file>\n");
    exit(1);
}

require __DIR__ . '/boot.php';

$db = Db::getInstance();
$prefix = _DB_PREFIX_;
// LIKE patterns: the underscore of the prefix must match itself, not any
// character.
$like = static function (string $text): string {
    return str_replace('_', '\\_', $text);
};

/**
 * What the module leaves in the shop, as sorted lists of lines, so two shops
 * compare line by line whatever order the rows were written in.
 *
 * @return array<string, array<int, string>>
 */
$state = static function () use ($db, $prefix, $like): array {
    $lines = static function ($rows): array {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = implode(' | ', array_map('strval', $row));
        }
        sort($out);

        return array_values(array_unique($out));
    };

    return [
        'hooks' => $lines($db->executeS(
            'SELECT h.`name`, hm.`id_shop` FROM `' . $prefix . 'hook_module` hm'
            . ' INNER JOIN `' . $prefix . 'hook` h ON h.`id_hook` = hm.`id_hook`'
            . ' INNER JOIN `' . $prefix . 'module` m ON m.`id_module` = hm.`id_module`'
            . ' WHERE m.`name` = "somcp"'
        )),
        // Those the module creates for the others to attach to.
        'declared hooks' => $lines($db->executeS(
            'SELECT `name`, `title` FROM `' . $prefix . 'hook` WHERE `name` LIKE "actionSomcp%"'
        )),
        // Column order is left out: a column an upgrade adds comes last.
        'columns' => $lines($db->executeS(
            'SELECT `TABLE_NAME`, `COLUMN_NAME`, `COLUMN_TYPE`, `IS_NULLABLE`, IFNULL(`COLUMN_DEFAULT`, "NULL"), `EXTRA`'
            . ' FROM `information_schema`.`COLUMNS`'
            . ' WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` LIKE "' . $like($prefix . 'somcp') . '%"'
        )),
        'keys' => $lines($db->executeS(
            'SELECT `TABLE_NAME`, `INDEX_NAME`, `NON_UNIQUE`, `SEQ_IN_INDEX`, `COLUMN_NAME`'
            . ' FROM `information_schema`.`STATISTICS`'
            . ' WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` LIKE "' . $like($prefix . 'somcp') . '%"'
        )),
        'menu entries' => $lines($db->executeS(
            'SELECT t.`class_name`, IFNULL(p.`class_name`, t.`id_parent`), t.`active`, t.`module`, l.`iso_code`, tl.`name`'
            . ' FROM `' . $prefix . 'tab` t'
            . ' LEFT JOIN `' . $prefix . 'tab` p ON p.`id_tab` = t.`id_parent`'
            . ' LEFT JOIN `' . $prefix . 'tab_lang` tl ON tl.`id_tab` = t.`id_tab`'
            . ' LEFT JOIN `' . $prefix . 'lang` l ON l.`id_lang` = tl.`id_lang`'
            . ' WHERE t.`module` = "somcp" OR t.`class_name` LIKE "AdminSomcp%"'
        )),
        'access rights' => $lines($db->executeS(
            'SELECT `slug` FROM `' . $prefix . 'authorization_role`'
            . ' WHERE `slug` LIKE "' . $like('ROLE_MOD_TAB_ADMINSOMCP') . '%" OR `slug` LIKE "' . $like('ROLE_MOD_MODULE_SOMCP_') . '%"'
        )),
    ];
};

if ($mode === '--save') {
    file_put_contents($file, json_encode($state(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    echo "State of the fresh install saved\n";
    exit(0);
}

$fresh = json_decode((string) @file_get_contents($file), true);
if (!is_array($fresh)) {
    echo '::error title=Upgrade check failed::the state of the fresh install could not be read' . "\n";
    exit(1);
}

$module = Module::getInstanceByName('somcp');
if (!$module instanceof Module) {
    echo '::error title=Upgrade check failed::the module of the last release is not installed' . "\n";
    exit(1);
}
$installed = (string) $db->getValue('SELECT `version` FROM `' . $prefix . 'module` WHERE `name` = "somcp"');
echo 'Installed: ' . $installed . "\n";

$failed = 0;
$fail = static function (string $title, string $what) use (&$failed): void {
    echo '::error title=' . $title . '::' . $what . "\n";
    ++$failed;
};

if ($mode === '--dropped') {
    Somcp::bootClasses();
    // What a shop of the last release holds, where it kept the key in the
    // assistant itself: a chatbot that answers with it, and its instructions.
    $table = $prefix . 'somcp_assistant';
    $keyed = in_array('api_key', array_column($db->executeS('SHOW COLUMNS FROM `' . $table . '`'), 'Field'), true);
    if ($keyed) {
        $db->insert('somcp_assistant', ['provider' => 'mistral', 'api_key' => pSQL(SomcpProvider::seal('key-before-update')), 'model' => 'model-before', 'level' => 'custom', 'id_shop' => 0]);
        Configuration::updateGlobalValue('SOMCP_CHATBOT_ASSISTANT', (string) $db->Insert_ID());
        Configuration::updateGlobalValue(SomcpChatbot::INSTRUCTIONS, 'Instructions before the update');
    }

    // The sign-in page draws the same hook, with nobody signed in.
    $context = Context::getContext();
    $context->employee = new Employee();
    $module->hookDisplayBackOfficeHeader();
    if ((string) $db->getValue('SELECT `value` FROM `' . $prefix . 'configuration` WHERE `name` = "SOMCP_UPGRADED"', false) !== '') {
        $fail('Update started by nobody', 'the sign-in page played the update');
    }
    // Before the update, reading the assistants must not stop the page.
    SomcpAssistant::atLevel(0, 0);

    $context->employee = new Employee(1);
    $module->hookDisplayBackOfficeHeader();
    if (!SomcpUpgrade::finish($module)) {
        $fail('Update not finished', 'the first page of the back office did not finish it');
    }
    $holds = (string) $db->getValue('SELECT `version` FROM `' . $prefix . 'module` WHERE `name` = "somcp"', false);
    if ($holds !== $module->version) {
        $fail('Version not raised', 'PrestaShop still holds ' . $holds . ', the files are ' . $module->version);
    }
    if ($keyed) {
        $provider = SomcpProvider::edited((int) Configuration::getGlobalValue(SomcpChatbot::PROVIDER));
        if ($provider === null || SomcpProvider::key((int) $provider['id_provider']) !== 'key-before-update') {
            $fail('Key lost', 'the key of the chatbot did not follow the update');
        }
        if (Configuration::getGlobalValue(SomcpChatbot::MODEL) !== 'model-before'
            || Configuration::getGlobalValue(SomcpChatbot::INSTRUCTIONS) !== 'Instructions before the update') {
            $fail('Setting lost', 'the model or the instructions of the chatbot did not follow the update');
        }
    }
}

// The scripts newer than the installed version, oldest first, as PrestaShop
// plays them.
$scripts = [];
foreach ($mode === '--compare' ? (glob(_PS_MODULE_DIR_ . 'somcp/upgrade/upgrade-*.php') ?: []) : [] as $path) {
    if (preg_match('/upgrade-(\d+(?:\.\d+)*)\.php$/', $path, $match) && version_compare($match[1], $installed, '>')) {
        $scripts[$match[1]] = $path;
    }
}
uksort($scripts, 'version_compare');

foreach ($scripts as $version => $path) {
    require_once $path;
    $function = 'upgrade_module_' . str_replace('.', '_', $version);
    echo 'Playing upgrade-' . $version . ".php\n";
    if (!function_exists($function) || !$function($module)) {
        echo '::error title=Upgrade failed::upgrade-' . $version . '.php did not succeed' . "\n";
        ++$failed;
    }
}

$upgraded = $state();
foreach ($fresh as $what => $lines) {
    $now = $upgraded[$what] ?? [];
    foreach (array_diff($lines, $now) as $line) {
        echo '::error title=Missing after upgrade::' . $what . ': ' . $line . "\n";
        ++$failed;
    }
    foreach (array_diff($now, $lines) as $line) {
        echo '::error title=Not in a fresh install::' . $what . ': ' . $line . "\n";
        ++$failed;
    }
}

if ($failed > 0) {
    echo $failed . " difference(s) between the updated shop and a fresh install\n";
    exit(1);
}
echo 'The shop updated from ' . $installed . " matches a fresh install\n";

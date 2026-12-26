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
 * CI check: the module is multistore to the letter.
 *
 * Every table the module creates holds rows of one shop, so each one carries
 * an `id_shop` column - unless it is the child of a table that already does,
 * reached only through its parent's id and never on its own. Those children
 * are listed below with the parent that scopes them; anything else without
 * `id_shop` is a row no shop owns, which is the bug this check exists to stop.
 *
 * It also refuses a global Configuration call on one of the built-in
 * assistant's merchant settings: those follow PrestaShop's levels - all shops,
 * a group, a shop - written in the back office context and read for a shop,
 * never through the global calls that skip the levels. Module state and minted
 * secrets are the same on every shop and are left alone - only the merchant
 * settings are checked, so the rule is exact rather than a guess about every
 * global value.
 *
 * And every field of the settings pages must have its box "Value of its own
 * here". This reads the files only: what two shops really do with each other
 * is played by dev/shop-tests/multishop.php, on a shop.
 *
 * Usage: php .github/scripts/check-multishop.php [module root]
 * Exit code 0 when everything is in order, 1 otherwise.
 */

$root = rtrim($argv[1] ?? getcwd(), '/');
$errors = [];

// Children reached only through a parent that carries id_shop: the parent's
// row decides the shop, so the child would only repeat it.
$children = [
    'somcp_upload_file' => 'somcp_upload',
    'somcp_assistant_message' => 'somcp_assistant_thread',
    'somcp_assistant_run' => 'somcp_assistant_thread',
    'somcp_relay_job' => 'somcp_relay',
    'somcp_chatbot_message' => 'somcp_chatbot_conversation',
    // The file a change of the history names by its fingerprint: the change
    // carries the shop, and the same content is kept once for all of them.
    'somcp_file' => 'somcp_change',
];

// The built-in assistant's merchant settings. Each is something the merchant
// sets on the page for a level and reads for a shop, so a global call on any
// of them is the regression this check guards against. Module state and minted
// secrets are global by nature and are not listed, so they are not flagged.
$merchantSettings = [
    'BUDGET',
    'TOKEN_CAP',
    'INSTRUCTIONS',
    'PROFILE',
    'SEARCH',
];

$sql = (string) @file_get_contents($root . '/sql/install.sql');
if ($sql === '') {
    fwrite(STDERR, "sql/install.sql not found or empty\n");
    exit(1);
}

// 1. Every created table carries id_shop, or is a listed child of one that does.
if (preg_match_all('/CREATE TABLE IF NOT EXISTS `PREFIX_([a-z_]+)` \((.*?)\n\) ENGINE/s', $sql, $tables, PREG_SET_ORDER)) {
    foreach ($tables as $table) {
        [$whole, $name, $body] = $table;
        if (strpos($body, '`id_shop`') !== false) {
            continue;
        }
        if (isset($children[$name])) {
            // The parent must itself be a real, shop-scoped table.
            if (!preg_match('/CREATE TABLE IF NOT EXISTS `PREFIX_' . preg_quote($children[$name], '/') . '` \((.*?)\n\) ENGINE/s', $sql, $parent)
                || strpos($parent[1], '`id_shop`') === false) {
                $errors[] = $name . ': declared a child of ' . $children[$name] . ', but that table has no id_shop';
            }
            continue;
        }
        $errors[] = $name . ': no id_shop column, and not a listed child of a shop-scoped table';
    }
} else {
    $errors[] = 'sql/install.sql: no CREATE TABLE statements found';
}

// 2. None of the assistant's merchant settings is read or written globally.
foreach (array_merge(glob($root . '/classes/*.php') ?: [], glob($root . '/*.php') ?: []) as $file) {
    $code = (string) file_get_contents($file);
    if (preg_match_all('/(?:getGlobalValue|updateGlobalValue)\(\s*(?:self::|SomcpAssistant::)?([A-Z_]+)/', $code, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            if (in_array($hit[1], $merchantSettings, true)) {
                $errors[] = basename($file) . ': ' . $hit[1] . ' is a merchant setting read or written with a global Configuration call; it follows the shop levels (write in the context, read with an id_shop)';
            }
        }
    }
}

// 3. No setting of the chatbot is written for every shop at once either.
$chatbot = (string) @file_get_contents($root . '/classes/SomcpChatbot.php');
if (preg_match_all('/updateGlobalValue\(\s*self::([A-Z_]+)/', $chatbot, $m)) {
    foreach (array_diff($m[1], ['PURGED_AT']) as $setting) {
        $errors[] = 'SomcpChatbot.php: ' . $setting . ' is a merchant setting written for every shop; it is written at the level of the back office';
    }
}

// 4. Every field of the settings pages has its box "Value of its own here",
// so a shop can keep a value of its own and give it back. A field without
// one is named below with the box it follows, or with why it has none.
$follows = [
    'SOMCP_EMB_PROVIDER' => 'SOMCP_EMB_ON',
    'SOMCP_EMB_KEY' => 'SOMCP_EMB_ON',
    'SOMCP_CHATBOT_MODEL' => 'SOMCP_CHATBOT_PROVIDER',
    'SOMCP_CHATBOT_REWRITE_MODEL' => 'SOMCP_CHATBOT_REWRITE_PROVIDER',
    // The look and the words of the chat are one design.
    'SOMCP_CHATBOT_SUBTITLE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_NOTICE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_FACE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_ICON' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_ICON_REMOVE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_WELCOME_TITLE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_WELCOME_TEXT' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_WELCOME_CUSTOMER' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_BIRTHDAY_TEXT' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_QUESTIONS' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_PAGE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_COLOUR' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_SIDE' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_LABEL' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_LIFT' => 'SOMCP_CHATBOT_DESIGN',
    'SOMCP_CHATBOT_INSET' => 'SOMCP_CHATBOT_DESIGN',
    // The window of a customer group has one box, named after the group.
    'SOMCP_CHATBOT_GROUP_ON' => '$chatbot_group_box',
    'SOMCP_CHATBOT_GROUP_MANY' => '$chatbot_group_box',
    'SOMCP_CHATBOT_GROUP_TOKENS' => '$chatbot_group_box',
];
$noBox = [
    'SOMCP_CHATBOT_GROUP' => 'names the group the window is for',
    'SOMCP_CHATBOT_LOOK_OF' => 'names the model the window is for',
    'SOMCP_UPDATE_CHECK' => 'the version installed is the same on every shop',
];
$page = (string) @file_get_contents($root . '/views/templates/admin/somcp/configure.tpl');
preg_match_all('/_inherit\.tpl\' field=(?:\'([A-Z_]+)\'|(\$[a-z_.]+))/', $page, $m);
$boxes = array_filter(array_merge($m[1], $m[2]));
// A field is written in the page, or by a template it is handed to by name.
preg_match_all('/(?:\bname="|lang_name=\'|pick_provider=\'|pick_model=\')(SOMCP_[A-Z_]+)|\{capture assign=chatbot_page_name\}(SOMCP_[A-Z_]+)/', $page, $m);
$fields = array_unique(array_filter(array_merge($m[1], $m[2])));
foreach ($fields as $field) {
    if (!isset($noBox[$field]) && !in_array($follows[$field] ?? $field, $boxes, true)) {
        $errors[] = 'configure.tpl: ' . $field . ' has no box "Value of its own here" (_inherit.tpl)' . (isset($follows[$field]) ? ', nor has ' . $follows[$field] . ', which it follows' : '');
    }
}
if (count($fields) < 20) {
    $errors[] = 'configure.tpl: only ' . count($fields) . ' fields found, the check no longer reads the page';
}

if ($errors !== []) {
    fwrite(STDERR, "Multistore check failed:\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

$count = isset($tables) ? count($tables) : 0;
echo 'Multistore OK: ' . $count . ' tables, each shop-scoped or a listed child; no merchant setting stored globally; ' . count($fields) . ' fields, each under a box of its level.' . "\n";
exit(0);

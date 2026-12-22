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
 * Stands for O'So AI Relay while run.php has the chatbot answer with a local
 * assistant: takes the requests of one relay as the address of the relays
 * hands them, and answers as a local model would - the first with a call of
 * shop_contact, the second with a sentence. Run apart, by run.php, as the
 * relay is another program: the chatbot waits while this one answers.
 *
 * php dev/shop-tests/relay-answers.php <prestashop root> <id_relay>
 */

$psRoot = rtrim((string) ($argv[1] ?? ''), '/');
$idRelay = (int) ($argv[2] ?? 0);
if ($idRelay <= 0 || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/relay-answers.php <prestashop root> <id_relay>\n");
    exit(2);
}
if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $psRoot);
}
require $psRoot . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'somcp/somcp.php';
Somcp::bootClasses();

$until = time() + 30;
$answered = 0;
while ($answered < 2 && time() < $until) {
    $job = SomcpRelay::claim($idRelay);
    if ($job === null) {
        usleep(200000);
        continue;
    }
    $tools = array_map(static function (array $tool): string {
        return (string) ($tool['function']['name'] ?? '');
    }, (array) ($job['request']['tools'] ?? []));
    $last = (array) (array_slice((array) $job['request']['messages'], -1)[0] ?? []);
    $message = ['role' => 'assistant', 'content' => 'No tool was offered or read.'];
    if ($answered === 0 && in_array('shop_contact', $tools, true)) {
        $message = ['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'call_contact', 'type' => 'function', 'function' => ['name' => 'shop_contact', 'arguments' => '{}']],
        ]];
    } elseif (($last['role'] ?? '') === 'tool') {
        $message['content'] = 'Read by the relay: shop_contact.';
    }
    SomcpRelay::complete($idRelay, (string) $job['id'], 200, (string) json_encode([
        'id' => 'relay-' . $answered,
        'object' => 'chat.completion',
        'model' => $job['request']['model'] ?? '',
        'choices' => [['index' => 0, 'message' => $message, 'finish_reason' => isset($message['tool_calls']) ? 'tool_calls' : 'stop']],
        'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
    ]), '');
    ++$answered;
}
echo $answered . " answered\n";

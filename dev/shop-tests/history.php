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
 * Shop test: the history and the undo, for every tool that changes the shop.
 *
 * Plays the same scenarios as run.php, on a freshly installed shop. Each call
 * is a process of its own, as it is a request of its own on a shop: what PHP
 * holds in memory after one call never reaches the next. For each call that
 * did something:
 *
 * 1. History. Its line must be in the journal, and the changes kept are
 *    counted: the objects PrestaShop saved and the rows written beside them.
 * 2. Undo. Inside a transaction of this script that is rolled back, the call
 *    is undone and each object and each row is read again: what the call
 *    moved must be back to what it was. A call of several changes is first
 *    undone one change alone: each of the others must then be as the call
 *    left it or taken back with it, never in between.
 *    A call that added an object is only checked as undoable, since deleting
 *    what it added could remove a file.
 *
 * The scenarios themselves are judged by run.php. The report says, tool by
 * tool, what the history sees and what an undo puts back or refuses, and why.
 * It fails on a call without its line and on an undo that reported success
 * without putting the values back.
 *
 * With --batch, each call goes through somcp_run_write_batch, the runner of
 * compact mode, as a list of one item: a tool run from a list must leave the
 * same line and come back the same way as one run by its name.
 *
 * HISTORY_ONLY=<pattern> keeps the tools whose name matches.
 *
 * Usage: php dev/shop-tests/history.php <prestashop root> [report.json] [--batch]
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/history.php <prestashop root> [report.json]\n");
    exit(1);
}
$batch = in_array('--batch', $argv, true);
$reportFile = (string) (array_values(array_diff(array_slice($argv, 2), ['--batch']))[0] ?? '');
$scenarioDir = __DIR__ . '/scenarios';
$moduleDir = $psRoot . '/modules/somcp/';

require __DIR__ . '/boot.php';
require __DIR__ . '/module-archive.php';

$kernelClass = class_exists('AdminKernel') ? 'AdminKernel' : 'AppKernel';
$kernel = new $kernelClass('prod', false);
$kernel->boot();

$context = Context::getContext();
$employee = new Employee(1);
$context->employee = $employee;
$context->shop = new Shop((int) Configuration::get('PS_SHOP_DEFAULT'));
Shop::setContext(Shop::CONTEXT_SHOP, (int) $context->shop->id);
$context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
$context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
$context->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'));
if ((int) Configuration::get('PS_MAIL_METHOD') !== 3) {
    Configuration::updateValue('PS_MAIL_METHOD', 3);
}

$module = Module::getInstanceByName('somcp');
if (!$module instanceof Somcp || !Module::isInstalled('somcp')) {
    fwrite(STDERR, "The somcp module is not installed in this shop.\n");
    exit(1);
}
Somcp::bootClasses();
$registry = SomcpToolRegistry::getInstance();
$db = Db::getInstance();
$prefix = _DB_PREFIX_;

$written = json_decode((string) @file_get_contents(__DIR__ . '/history-calls.json'), true)['calls'] ?? [];

$forget = static function () use (&$kernel, $kernelClass): void {
    Cache::clean('*');
    Configuration::loadConfiguration();
    // A call that empties PrestaShop's cache removes the files this
    // process's container loads its services from, one by one, when they are
    // first asked for: on a shop each request builds its own, so here the
    // kernel is started again once its files are gone.
    try {
        $built = (new ReflectionObject($kernel->getContainer()))->getFileName();
        if (is_string($built) && !is_file($built)) {
            $kernel->shutdown();
            $kernel = new $kernelClass('prod', false);
            $kernel->boot();
            if (class_exists('PrestaShop\\PrestaShop\\Adapter\\SymfonyContainer')) {
                PrestaShop\PrestaShop\Adapter\SymfonyContainer::resetStaticCache();
            }
        }
    } catch (Throwable $e) {
    }
};
$contextFor = static function (SomcpTool $tool, array $arguments, ?SomcpTool $made = null) use ($context, $employee): array {
    return [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        // An undo is asked with the scopes of the tool that made the call.
        'scopes' => implode(' ', array_unique(array_merge($tool->getRequiredScopes(), $made === null ? [] : $made->getRequiredScopes(), [SomcpScope::ACCESS]))),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ];
};
$outcomeOf = static function (array $result): string {
    return SomcpTool::isInputRequired($result) ? 'input' : (!empty($result['isError']) ? 'error' : 'ok');
};

// Every call is a request of its own on a shop, so it is a process of its own
// here: what PHP keeps in memory during one (the configuration, PrestaShop's
// object caches, the lock a cache clear holds until the request ends) must
// not reach the next.
if ((string) getenv('HISTORY_CALL') !== '') {
    $tool = $registry->get((string) getenv('HISTORY_CALL'));
    $arguments = (array) json_decode((string) getenv('HISTORY_ARGUMENTS'), true);
    try {
        if (getenv('HISTORY_BATCH') === '1') {
            // The endpoint's own path in compact mode: the library checks the
            // list, then asks the gate to run the tool once per item.
            Somcp::dependencies();
            $gate = new Novalo\Somcp\Discovery\ShopGate(
                $contextFor($tool, $arguments)['scopes'],
                (int) $employee->id,
                static function (string $name, array $item) use ($registry, $contextFor): array {
                    $found = $registry->get($name);

                    return $found === null ? SomcpTool::text('Unknown tool: ' . $name, true) : SomcpToolRegistry::run($found, $item, $contextFor($found, $item));
                }
            );
            $result = SomcpCompact::call(SomcpCompact::BATCH_TOOL, ['name' => $tool->getName(), 'items' => [$arguments]], $gate);
            // Read at the head of the text: when an item failed, the runner
            // adds the parameters of the tool after the list of results.
            $ran = preg_match('/^\{"name":"[a-z0-9_]+","succeeded":(\d+),/', SomcpTool::resultText($result), $m) === 1;
            if ($gate->asked() !== null) {
                $outcome = 'input';
            } elseif (!$ran) {
                // Not the list of results: the runner refused the call itself.
                $outcome = 'refused';
            } else {
                $outcome = (int) $m[1] === 1 ? 'ok' : 'error';
            }
            echo "\n@@RESULT@@" . json_encode(['text' => SomcpTool::resultText($result), 'outcome' => $outcome, 'blind' => SomcpHistory::blind()]);
            exit(0);
        }
        $result = SomcpToolRegistry::run($tool, $arguments, $contextFor($tool, $arguments));
        echo "\n@@RESULT@@" . json_encode(['text' => SomcpTool::resultText($result), 'outcome' => $outcomeOf($result), 'blind' => SomcpHistory::blind()]);
    } catch (Throwable $e) {
        echo "\n@@RESULT@@" . json_encode(['thrown' => get_class($e) . ' - ' . $e->getMessage()]);
    }
    exit(0);
}
$request = static function (string $name, array $arguments) use ($psRoot, $batch): array {
    $command = 'HISTORY_BATCH=' . ($batch ? '1' : '0') . ' HISTORY_CALL=' . escapeshellarg($name) . ' HISTORY_ARGUMENTS=' . escapeshellarg((string) json_encode($arguments))
        . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($psRoot) . ' 2>&1';
    $output = (string) shell_exec($command);
    $at = strrpos($output, '@@RESULT@@');
    $answer = $at === false ? null : json_decode(substr($output, $at + 10), true);

    return is_array($answer) ? $answer : ['thrown' => 'the process ended without an answer - ' . substr(trim($output), -300)];
};

$shipped = [];
foreach (glob($moduleDir . 'tools/Somcp*.php') ?: [] as $file) {
    if (preg_match("/^\\s*'(somcp_[a-z0-9_]+)',?\\s*$/m", (string) file_get_contents($file), $m)) {
        $shipped[$m[1]] = basename($file);
    }
}

printf("PrestaShop %s, PHP %s, %d tools%s\n\n", _PS_VERSION_, PHP_VERSION, count($shipped), $batch ? ', each call through ' . SomcpCompact::BATCH_TOOL : '');

$failures = [];
$report = [];
$undoTool = $registry->get('somcp_undo_call');
// The calls that prepared the shop for another, to undo once it was judged.
$prepared = [];
$settle = static function () use (&$prepared, &$failures, $undoTool, $contextFor, $outcomeOf, $forget): void {
    foreach (array_reverse($prepared) as [$made, $idCall]) {
        $undone = SomcpToolRegistry::run($undoTool, ['id_call' => $idCall], $contextFor($undoTool, [], $made));
        if ($outcomeOf($undone) !== 'ok') {
            $failures[] = $made->getName() . ' (to prepare the shop): not undone - ' . substr(SomcpTool::resultText($undone), 0, 160);
        }
    }
    $prepared = [];
    $forget();
};
// HISTORY_ONLY=<pattern> runs the tools whose name matches, to look at a few.
$only = (string) getenv('HISTORY_ONLY');

foreach (array_keys($shipped) as $name) {
    $tool = $registry->get($name);
    if ($tool === null || !SomcpToolRegistry::writes($tool) || $name === 'somcp_undo_call') {
        continue;
    }
    if ($only !== '' && !preg_match('/' . $only . '/', $name)) {
        continue;
    }
    $scenario = json_decode((string) @file_get_contents($scenarioDir . '/' . $name . '.json'), true);
    $line = [
        'calls' => 0, 'seen' => 0, 'unseen' => 0, 'changes' => 0, 'classes' => [],
        'undo_verified' => 0, 'undo_checked' => 0, 'undo_refused' => [], 'undo_wrong' => 0,
        'undo_one' => 0,
    ];

    // The calls of the scenario, then the ones written for the history: a
    // scenario that only holds refusals and calls that change nothing would
    // leave its tool with nothing to undo.
    $calls = is_array($scenario['calls'] ?? null) ? $scenario['calls'] : [];
    foreach ($written[$name] ?? [] as $call) {
        $calls[] = $call + ['history' => true];
    }
    foreach ($calls as $i => $call) {
        // What the call before this one had to prepare is taken back first.
        $settle();
        $arguments = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];
        $own = !empty($call['history']);
        $label = $name . ($own ? ' (written for the history)' : '') . ' #' . ($i + 1);
        // A call written for the history may need the shop prepared: a
        // second currency before an order changes currency. Each step is a
        // call of a tool, undone for good once the call was judged, and may
        // hand the call a value of its answer.
        foreach ((array) ($call['first'] ?? []) as $step) {
            $firstTool = $registry->get((string) ($step['tool'] ?? ''));
            $stepAnswer = $firstTool === null ? ['outcome' => 'error', 'text' => 'no such tool'] : $request($firstTool->getName(), (array) ($step['arguments'] ?? []));
            if (($stepAnswer['outcome'] ?? '') !== 'ok') {
                $failures[] = "$label: could not prepare the shop with " . (string) ($step['tool'] ?? '') . ' - ' . substr((string) ($stepAnswer['text'] ?? $stepAnswer['thrown'] ?? ''), 0, 160);
                continue 2;
            }
            // "take": a value of the step's answer the call needs, such as
            // the identifier of what the step created.
            $said = json_decode((string) ($stepAnswer['text'] ?? ''), true);
            if (is_array($said) && isset($said['results'][0]['content'][0]['text'])) {
                // Run from a list: the answer of the tool is the text of the
                // first result.
                $said = json_decode((string) $said['results'][0]['content'][0]['text'], true);
            }
            foreach ((array) ($step['take'] ?? []) as $argument => $from) {
                if (is_array($said) && isset($said[$from])) {
                    $arguments[(string) $argument] = $said[$from];
                }
            }
            $prepared[] = [$firstTool, (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . $prefix . 'somcp_call` WHERE `tool` = "' . pSQL($firstTool->getName()) . '"', false)];
        }
        // Or a file deposited, as an assistant deposits one: a picture, or
        // the archive of a module made for the test. Its reference goes in
        // the argument named.
        if (is_array($call['deposit'] ?? null)) {
            $field = (string) ($call['deposit']['field'] ?? '');
            $reference = SomcpUpload::inviteFor((int) $employee->id, $tool, $field);
            $invitation = $reference === '' ? null : SomcpUpload::find($reference, (int) $employee->id);
            $archive = (string) ($call['deposit']['module'] ?? '');
            $entered = $invitation === null ? 'no deposit could be opened' : SomcpUpload::enter(
                $invitation,
                'data',
                $archive !== ''
                    ? 'data:application/zip;base64,' . base64_encode(somcpTestModuleArchive($archive, '1.0.0'))
                    : 'data:image/png;base64,' . base64_encode((string) file_get_contents(__DIR__ . '/../../logo.png')),
                $archive !== '' ? $archive . '.zip' : 'logo.png'
            );
            if ($entered !== '') {
                $failures[] = "$label: the file could not be deposited - " . substr($entered, 0, 160);
                continue;
            }
            if ($field === SomcpUpload::ARG_REF) {
                $arguments[$field] = $reference;
            } else {
                $arguments[$field] = [SomcpUpload::ARG_REF => $reference];
            }
        }

        // 1. The call, and what the history kept of it.
        $lastBefore = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . $prefix . 'somcp_call`', false);
        $answer = $request($name, $arguments);
        if (isset($answer['thrown'])) {
            $failures[] = "$label: threw " . $answer['thrown'];
            continue;
        }
        if ($answer['outcome'] === 'refused') {
            // Every tool that changes the shop is one the batch runner takes.
            $failures[] = "$label: the batch runner refused it - " . substr((string) $answer['text'], 0, 160);
            continue;
        }
        $done = $answer['outcome'] === 'ok';
        // The scenarios are judged by run.php: only a call that did something
        // has something to undo. A call written for the history is judged
        // here: it is there to change the shop.
        if (!$done) {
            if ($own) {
                $failures[] = "$label: did not run - " . substr((string) $answer['text'], 0, 200);
            }
            continue;
        }
        ++$line['calls'];
        if (!empty($answer['blind'])) {
            // A change the history did not see is one nobody can undo.
            $failures[] = "$label: says it changed the shop, and the history saw nothing";
        }
        $forget();
        $idCall = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . $prefix . 'somcp_call` WHERE `tool` = "' . pSQL($name) . '" AND `outcome` = "done"', false);
        if ($idCall <= $lastBefore) {
            $failures[] = "$label: no line in the journal";
            continue;
        }
        $changes = SomcpHistory::changesOf($idCall, (int) $context->shop->id);
        if ($changes === []) {
            ++$line['unseen'];
            if ($own) {
                $failures[] = "$label: changed nothing the history saw - " . substr((string) $answer['text'], 0, 160);
            }
            continue;
        }
        ++$line['seen'];
        $line['changes'] += count($changes);
        foreach ($changes as $change) {
            $line['classes'][$change['class'] . ':' . $change['action']] = true;
        }

        // 2. The undo.
        // What records something that happened stays, and is not judged.
        $changes = array_values(array_filter($changes, static function (array $change): bool {
            return !SomcpHistory::isTrace($change);
        }));
        if ($changes === []) {
            continue;
        }
        // Whatever a tool just did is undone: a call the history cannot
        // take back right after it was made is a hole in the history.
        $obstacles = array_values(array_filter(array_map([SomcpHistory::class, 'obstacle'], $changes)));
        if ($obstacles !== []) {
            $line['undo_refused'][preg_replace('/^\S+ \d+: /', '', $obstacles[0])] = true;
            $failures[] = "$label: cannot be undone right after the call - " . substr($obstacles[0], 0, 160);
            continue;
        }
        // A file put back stays put back, whatever the database is rolled
        // back to: a call that touched one is undone for good, so that the
        // shop is whole again, rows and files, as it was before the call.
        // The same for a call written for the history: its undo stays, so
        // the next scenario finds the shop as the install left it.
        $files = $own || array_filter($changes, static function (array $change): bool {
            return SomcpFiles::is($change['class']);
        }) !== [];
        $db->execute($files ? 'SELECT 1' : 'START TRANSACTION');
        try {
            $undone = SomcpToolRegistry::run($undoTool, ['id_call' => $idCall], $contextFor($undoTool, [], $tool));
            if ($outcomeOf($undone) !== 'ok') {
                $line['undo_refused']['refused when run: ' . substr(SomcpTool::resultText($undone), 0, 120)] = true;
                $failures[] = "$label: the undo was refused when run - " . substr(SomcpTool::resultText($undone), 0, 200);
            } else {
                $wrong = [];
                $added = array_filter($changes, static function (array $change): bool {
                    return $change['action'] === SomcpHistory::ADDED;
                }) !== [];
                foreach ($changes as $change) {
                    if (SomcpFiles::is($change['class'])) {
                        // Back to the very bytes it held, or gone again.
                        $now = SomcpFiles::current($change);
                        if (($now['sha1'] ?? null) !== ($change['before']['sha1'] ?? null)) {
                            $wrong[] = $change['class'] . ' is not the file it was';
                        }
                        continue;
                    }
                    $now = SomcpRows::is($change['class']) ? SomcpRows::current($change) : SomcpHistory::stateOf($change['class'], $change['id']);
                    if ($change['action'] === SomcpHistory::DELETED) {
                        if ($now === null) {
                            $wrong[] = $change['class'] . ' ' . $change['id'] . ' was not created again';
                        }
                        continue;
                    }
                    if ($change['action'] === SomcpHistory::ADDED) {
                        if ($now !== null) {
                            $wrong[] = $change['class'] . ' ' . $change['id'] . ' is still there';
                        }
                        continue;
                    }
                    if ($now === null && $added) {
                        // Changed by the call on something the call had
                        // added: gone with it.
                        continue;
                    }
                    foreach ((array) $change['before'] as $field => $value) {
                        if (in_array($field, SomcpHistory::DERIVED, true)) {
                            continue;
                        }
                        if (($now[$field] ?? null) !== $value && ($change['after'][$field] ?? null) !== $value) {
                            $wrong[] = $change['class'] . ' ' . $change['id'] . '.' . $field;
                        }
                    }
                }
                if ($wrong === []) {
                    ++$line['undo_verified'];
                } else {
                    ++$line['undo_wrong'];
                    $failures[] = "$label: undone, but not back to its values - " . implode(', ', array_slice($wrong, 0, 6));
                }
            }
        } catch (Throwable $e) {
            $failures[] = "$label: the undo threw " . get_class($e) . ' - ' . $e->getMessage();
        }
        $db->execute($files ? 'SELECT 1' : 'ROLLBACK');
        $forget();
        // Deleting an object can end the transaction on its own (a module
        // that empties a table of its index): the undo then stayed, there
        // is nothing left to undo one change of, and the call is done with.
        $still = SomcpHistory::changesOf($idCall, (int) $context->shop->id);
        if (array_filter(array_column($still, 'undone_at')) !== []) {
            continue;
        }
        // One change alone: it goes back, and the others stay as the call
        // left them.
        if (count($changes) > 1) {
            $db->execute('START TRANSACTION');
            try {
                $one = SomcpToolRegistry::run($undoTool, ['id_call' => $idCall, 'id_changes' => [(int) $changes[0]['id_change']]], $contextFor($undoTool, [], $tool));
                if ($outcomeOf($one) === 'ok') {
                    $forget();
                    // What was not asked for is either as the call left it
                    // or back to what it was before: never in between.
                    $after = SomcpHistory::changesOf($idCall, (int) $context->shop->id);
                    $moved = [];
                    foreach ($after as $other) {
                        if ((int) $other['id_change'] === (int) $changes[0]['id_change'] || SomcpHistory::isTrace($other)) {
                            continue;
                        }
                        if ($other['undone_at'] === null && !SomcpHistory::inPlace($other)) {
                            $moved[] = $other['class'] . ' ' . $other['id'];
                        }
                    }
                    if ($moved === []) {
                        ++$line['undo_one'];
                    } else {
                        $failures[] = "$label: one change undone left others neither in place nor undone - " . implode(', ', array_slice($moved, 0, 3));
                    }
                }
            } catch (Throwable $e) {
                $failures[] = "$label: the undo of one change threw " . get_class($e) . ' - ' . $e->getMessage();
            }
            $db->execute('ROLLBACK');
            $forget();
        }
    }

    $settle();
    if ($line['calls'] > 0) {
        $line['classes'] = array_keys($line['classes']);
        $line['undo_refused'] = array_keys($line['undo_refused']);
        $report[$name] = $line;
    }
}

$total = ['tools' => count($report), 'history_sees' => 0, 'nothing_seen' => 0, 'undo_verified' => 0, 'undo_checked' => 0, 'undo_refused' => 0, 'undo_one_alone' => 0];
foreach ($report as $name => $line) {
    $total['history_sees'] += (int) ($line['seen'] > 0);
    $total['nothing_seen'] += (int) ($line['seen'] === 0);
    $total['undo_verified'] += (int) ($line['undo_verified'] > 0);
    $total['undo_checked'] += (int) ($line['undo_checked'] > 0);
    $total['undo_one_alone'] += (int) ($line['undo_one'] > 0);
    $total['undo_refused'] += (int) ($line['undo_refused'] !== [] && $line['undo_verified'] === 0 && $line['undo_checked'] === 0);
}
foreach ($total as $what => $count) {
    printf("%-20s %d\n", $what, $count);
}
if ($reportFile !== '') {
    file_put_contents($reportFile, json_encode(['version' => _PS_VERSION_, 'total' => $total, 'tools' => $report, 'failures' => $failures], JSON_PRETTY_PRINT));
}
if ($failures !== []) {
    printf("\n%d failure(s):\n", count($failures));
    foreach ($failures as $failure) {
        echo ' - ' . $failure . "\n";
    }
    exit(1);
}
echo "\nNo failure.\n";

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
 * Shop test: the simulation, the history and the undo, for every tool that
 * changes the shop.
 *
 * Plays the same scenarios as run.php, on a freshly installed shop. Each call
 * is a process of its own, as it is a request of its own on a shop: what PHP
 * holds in memory after one call never reaches the next. For each call:
 *
 * 1. Simulation. The call is made with `simulate`. Every table of the shop is
 *    summed before and after (CHECKSUM TABLE), and the folders PrestaShop
 *    keeps its pictures and files in are measured: a simulation that leaves a
 *    single row or file behind fails.
 * 2. History. The call is made for real, through the runner every caller
 *    uses. It must end as its simulation said it would, its line must be in
 *    the journal, and the changes kept are counted.
 * 3. Undo. Inside a transaction of this script that is rolled back, the call
 *    is undone and each object and each row is read again: what the call
 *    moved must be back to what it was. A call with an addition is undone as
 *    a simulation instead, since deleting what it added could remove a file.
 *
 * The scenarios themselves are judged by run.php: an answer is not compared
 * with what its scenario expects here. The report says, tool by tool, what is
 * simulated, what the history sees and what an undo puts back or refuses, and
 * why. It fails on a simulation that changed the shop, on a simulation that
 * announced another outcome than the call had, and on an undo that reported
 * success without putting the values back.
 *
 * HISTORY_ONLY=<pattern> keeps the tools whose name matches; HISTORY_BASELINE=1
 * leaves the simulations out. A whole run takes about twenty minutes.
 *
 * Usage: php dev/shop-tests/history.php <prestashop root> [report.json]
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/history.php <prestashop root> [report.json]\n");
    exit(1);
}
$reportFile = (string) ($argv[2] ?? '');
$scenarioDir = __DIR__ . '/scenarios';
$moduleDir = $psRoot . '/modules/somcp/';

require __DIR__ . '/boot.php';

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

// Every table but the module's own journal, which a simulation writes to.
$tables = [];
foreach ($db->executeS('SHOW TABLES') ?: [] as $row) {
    $table = (string) reset($row);
    if (strpos($table, $prefix . 'somcp_') !== 0) {
        $tables[] = $table;
    }
}
$sums = static function () use ($db, $tables): array {
    $out = [];
    foreach (array_chunk($tables, 60) as $chunk) {
        foreach ($db->executeS('CHECKSUM TABLE `' . implode('`, `', $chunk) . '`', true, false) ?: [] as $row) {
            $out[(string) $row['Table']] = (string) $row['Checksum'];
        }
    }

    return $out;
};
// The folders a tool can leave a file in: how many files and how many bytes.
$files = static function () use ($psRoot): string {
    $count = 0;
    $bytes = 0;
    foreach (['img', 'upload', 'download'] as $folder) {
        if (!is_dir($psRoot . '/' . $folder)) {
            continue;
        }
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($psRoot . '/' . $folder, FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            if ($file->isFile()) {
                ++$count;
                $bytes += $file->getSize();
            }
        }
    }

    return $count . ' files, ' . $bytes . ' bytes';
};
$forget = static function (): void {
    Cache::clean('*');
    Configuration::loadConfiguration();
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
        $result = SomcpToolRegistry::run($tool, $arguments, $contextFor($tool, $arguments));
        echo "\n@@RESULT@@" . json_encode(['text' => SomcpTool::resultText($result), 'outcome' => $outcomeOf($result)]);
    } catch (Throwable $e) {
        echo "\n@@RESULT@@" . json_encode(['thrown' => get_class($e) . ' - ' . $e->getMessage()]);
    }
    exit(0);
}
$request = static function (string $name, array $arguments) use ($psRoot): array {
    $command = 'HISTORY_CALL=' . escapeshellarg($name) . ' HISTORY_ARGUMENTS=' . escapeshellarg((string) json_encode($arguments))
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

printf("PrestaShop %s, PHP %s, %d tools, %d tables watched\n\n", _PS_VERSION_, PHP_VERSION, count($shipped), count($tables));

// The first call of a shop prepares the journal and its daily purge, which
// write two settings: made here, so that no simulation is blamed for them.
$request('somcp_clear_cache', []);
$forget();

$failures = [];
$report = [];
$undoTool = $registry->get('somcp_undo_call');
// HISTORY_BASELINE=1 runs the scenarios without their simulation: a call that
// fails there fails on its own, not because a simulation left something.
$baseline = (string) getenv('HISTORY_BASELINE') === '1';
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
    $described = $tool->describe();
    $offered = isset(((array) ($described['inputSchema']['properties'] ?? []))[SomcpTool::SIMULATE]);
    $simulates = $offered && !$baseline;
    $line = [
        'simulate_offered' => $offered, 'calls' => 0, 'simulated_clean' => 0, 'simulated_dirty' => 0,
        'simulation_refused' => 0, 'seen' => 0, 'unseen' => 0, 'changes' => 0, 'classes' => [],
        'undo_verified' => 0, 'undo_previewed' => 0, 'undo_refused' => [], 'undo_wrong' => 0,
    ];

    foreach (is_array($scenario['calls'] ?? null) ? $scenario['calls'] : [] as $i => $call) {
        $arguments = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];
        $label = $name . ' #' . ($i + 1);

        // 1. The simulation must leave nothing behind.
        $foretold = null;
        if ($simulates) {
            $before = $sums();
            $filesBefore = $files();
            $answer = $request($name, $arguments + [SomcpTool::SIMULATE => true]);
            if (isset($answer['thrown'])) {
                $failures[] = "$label: the simulation threw " . $answer['thrown'];
            }
            $text = (string) ($answer['text'] ?? $answer['thrown']);
            $after = $sums();
            $differs = array_keys(array_diff_assoc($after, $before) + array_diff_assoc($before, $after));
            $filesAfter = $files();
            if ($differs !== [] || $filesAfter !== $filesBefore) {
                ++$line['simulated_dirty'];
                $failures[] = "$label: the simulation changed the shop - "
                    . ($differs !== [] ? 'tables ' . implode(', ', array_slice($differs, 0, 8)) : '')
                    . ($filesAfter !== $filesBefore ? " files $filesBefore -> $filesAfter" : '');
            } elseif (strpos($text, 'Nothing was run.') === 0) {
                ++$line['simulation_refused'];
                $line['simulation_refusal'] = substr($text, 0, 160);
            } elseif (strpos($text, '"simulated": true') !== false) {
                ++$line['simulated_clean'];
                // A simulation stopped at a deletion says nothing of the end.
                if (strpos($text, '"stopped_at"') === false) {
                    $foretold = strpos($text, '"would_succeed": true') !== false;
                }
            } elseif (!isset($answer['thrown'])) {
                // Refused before it ran (a missing argument, a right): the
                // real call must be refused the same way.
                $foretold = false;
            }
        }

        // 2. The real call, and what the history kept of it.
        $lastBefore = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . $prefix . 'somcp_call`', false);
        $answer = $request($name, $arguments);
        if (isset($answer['thrown'])) {
            $failures[] = "$label: threw " . $answer['thrown'];
            continue;
        }
        $done = $answer['outcome'] === 'ok';
        // The scenarios are judged by run.php. What is judged here is the
        // simulation against the call it announced.
        if ($foretold !== null && $answer['outcome'] !== 'input' && $foretold !== $done) {
            $failures[] = "$label: simulated as a " . ($foretold ? 'success' : 'failure') . ', and the call ' . ($done ? 'succeeded' : 'failed')
                . ' - simulation: ' . substr($text, 0, 200) . ' - call: ' . substr((string) $answer['text'], 0, 200);
        }
        if (!$done) {
            continue;
        }
        ++$line['calls'];
        $forget();
        $idCall = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . $prefix . 'somcp_call` WHERE `tool` = "' . pSQL($name) . '" AND `outcome` = "done"', false);
        if ($idCall <= $lastBefore) {
            $failures[] = "$label: no line in the journal";
            continue;
        }
        $changes = SomcpHistory::changesOf($idCall, (int) $context->shop->id);
        if ($changes === []) {
            ++$line['unseen'];
            continue;
        }
        ++$line['seen'];
        $line['changes'] += count($changes);
        foreach ($changes as $change) {
            $line['classes'][$change['class'] . ':' . $change['action']] = true;
        }

        // 3. The undo.
        $obstacles = array_values(array_filter(array_map([SomcpHistory::class, 'obstacle'], $changes)));
        if ($obstacles !== []) {
            $line['undo_refused'][preg_replace('/^\S+ \d+: /', '', $obstacles[0])] = true;
            continue;
        }
        $adds = array_filter($changes, static function (array $change): bool {
            return $change['action'] === SomcpHistory::ADDED;
        });
        if ($adds !== []) {
            // Deleting what the call added could remove a file for good.
            $preview = SomcpToolRegistry::run($undoTool, ['id_call' => $idCall, SomcpTool::SIMULATE => true], $contextFor($undoTool, [], $tool));
            $previewText = SomcpTool::resultText($preview);
            if (strpos($previewText, '"simulated": true') !== false) {
                ++$line['undo_previewed'];
            } else {
                $failures[] = "$label: the preview of its undo failed - " . substr($previewText, 0, 240);
            }
            $forget();
            continue;
        }
        $db->execute('START TRANSACTION');
        try {
            $undone = SomcpToolRegistry::run($undoTool, ['id_call' => $idCall], $contextFor($undoTool, [], $tool));
            if ($outcomeOf($undone) !== 'ok') {
                $line['undo_refused']['refused when run: ' . substr(SomcpTool::resultText($undone), 0, 120)] = true;
            } else {
                $wrong = [];
                foreach ($changes as $change) {
                    $now = SomcpRows::is($change['class']) ? SomcpRows::current($change) : SomcpHistory::stateOf($change['class'], $change['id']);
                    if ($change['action'] === SomcpHistory::DELETED) {
                        if ($now === null) {
                            $wrong[] = $change['class'] . ' ' . $change['id'] . ' was not created again';
                        }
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
        $db->execute('ROLLBACK');
        $forget();
    }

    if ($line['calls'] > 0) {
        $line['classes'] = array_keys($line['classes']);
        $line['undo_refused'] = array_keys($line['undo_refused']);
        $report[$name] = $line;
    }
}

$total = ['tools' => count($report), 'offer_simulation' => 0, 'simulated_clean' => 0, 'simulation_refused' => 0, 'history_sees' => 0, 'nothing_seen' => 0, 'undo_verified' => 0, 'undo_previewed' => 0, 'undo_refused' => 0];
foreach ($report as $name => $line) {
    $total['offer_simulation'] += (int) $line['simulate_offered'];
    $total['simulated_clean'] += (int) ($line['simulated_clean'] > 0 && $line['simulated_dirty'] === 0);
    $total['simulation_refused'] += (int) ($line['simulation_refused'] > 0);
    $total['history_sees'] += (int) ($line['seen'] > 0);
    $total['nothing_seen'] += (int) ($line['seen'] === 0);
    $total['undo_verified'] += (int) ($line['undo_verified'] > 0);
    $total['undo_previewed'] += (int) ($line['undo_previewed'] > 0);
    $total['undo_refused'] += (int) ($line['undo_refused'] !== [] && $line['undo_verified'] === 0 && $line['undo_previewed'] === 0);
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

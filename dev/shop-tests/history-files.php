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

/*
 * Shop test: the files a call writes by the ways PHP tells nothing of.
 *
 * history.php judges the files the tools of the module write one by one. Three
 * cases have no tool the test shop can run whole - a module needs an archive
 * deposited over HTTP, a language pack needs the network - so they are played
 * here by a tool made for the test, through the same door as any tool
 * (SomcpToolRegistry::run()) and undone by somcp_undo_call:
 *
 * 0. The rights of a path, which a call must be told as outside it.
 * 1. A file too large for the database, replaced then removed.
 * 2. A folder renamed into the shop as a whole, as an uploaded module is.
 * 3. A folder moved aside and replaced by another, as an upgraded module is.
 * 4. An archive unpacked over a folder, as a language pack is.
 * 5. Files written by a command, which only the tool that runs it knows of.
 *
 * After each undo the folder must hold the same files, byte for byte, as
 * before the call, and nothing the call added.
 *
 * Usage: php dev/shop-tests/history-files.php <prestashop root>
 * Exit code 0 when every case came back, 1 otherwise.
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/history-files.php <prestashop root>\n");
    exit(1);
}
require __DIR__ . '/boot.php';

$context = Context::getContext();
$employee = new Employee(1);
$context->employee = $employee;
$context->shop = new Shop((int) Configuration::get('PS_SHOP_DEFAULT'));
Shop::setContext(Shop::CONTEXT_SHOP, (int) $context->shop->id);
$context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));

$module = Module::getInstanceByName('somcp');
if (!$module instanceof Somcp || !Module::isInstalled('somcp')) {
    fwrite(STDERR, "The somcp module is not installed in this shop.\n");
    exit(1);
}
Somcp::bootClasses();
Somcp::dependencies();
$db = Db::getInstance();
$idShop = (int) $context->shop->id;
$historyBefore = SomcpConfig::isOn(SomcpConfig::HISTORY_ENABLED, $idShop);
SomcpConfig::set(SomcpConfig::HISTORY_ENABLED, '1', $idShop);

// A folder of the shop the history follows, and one it does not: where a
// module waits unpacked before it is moved in.
$name = 'somcp-files-' . bin2hex(random_bytes(4));
$place = $psRoot . '/modules/' . $name;
$aside = $psRoot . '/var/' . $name;
mkdir($aside, 0755, true);

$tree = static function (string $folder): array {
    $found = [];
    if (!is_dir($folder)) {
        return $found;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $file) {
        $found[substr((string) $file, strlen($folder) + 1)] = $file->isDir() ? 'folder' : sha1_file((string) $file);
    }
    ksort($found);

    return $found;
};
$fill = static function (string $folder, string $with, int $files): void {
    for ($i = 0; $i < $files; ++$i) {
        $path = $folder . '/' . ($i % 3 === 0 ? 'views/js/' : ($i % 3 === 1 ? 'classes/' : '')) . 'file' . $i . '.php';
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, "<?php\n// $with $i\n" . str_repeat('x', 200 + $i));
    }
};

$registry = SomcpToolRegistry::getInstance();
$undo = $registry->get('somcp_undo_call');
$like = $registry->get('somcp_update_logos');
if ($undo === null || $like === null) {
    fwrite(STDERR, "somcp_undo_call or somcp_update_logos is not registered.\n");
    exit(1);
}
$todo = null;
// The rights of a tool that writes files of the shop; what it does is the
// case being played.
$tool = new SomcpTool(
    'somcp_update_logos',
    'Files of the test',
    'Runs the file operations of history-files.php.',
    ['type' => 'object', 'properties' => new stdClass()],
    $like->getRequiredScopes(),
    static function () use (&$todo): array {
        $todo();

        return SomcpTool::text('{"changed": true}');
    }
);
$call = static function (SomcpTool $run, array $arguments) use ($context, $employee, $like): array {
    return SomcpToolRegistry::run($run, $arguments, [
        'id_shop' => (int) $context->shop->id,
        'id_employee' => (int) $employee->id,
        'id_lang' => (int) $context->language->id,
        'id_client' => 0,
        'scopes' => implode(' ', array_merge($run->getRequiredScopes(), $like->getRequiredScopes())),
        'responses' => [],
        'resumed' => [],
        'capabilities' => [],
        'arguments' => $arguments,
    ]);
};

$failures = [];
$case = static function (string $what, callable $does, array $expects) use (&$todo, &$failures, $tool, $undo, $call, $tree, $place, $db, $idShop): void {
    $before = $tree($place);
    $todo = $does;
    $last = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . _DB_PREFIX_ . 'somcp_call`', false);
    $call($tool, []);
    $idCall = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . _DB_PREFIX_ . 'somcp_call`', false);
    $changes = $idCall > $last ? SomcpHistory::changesOf($idCall, $idShop) : [];
    $seen = [];
    foreach ($changes as $change) {
        $seen[(string) $change['action']] = ($seen[(string) $change['action']] ?? 0) + 1;
    }
    ksort($seen);
    ksort($expects);
    $problems = [];
    if ($seen !== $expects) {
        $problems[] = 'the history kept ' . json_encode($seen) . ' where ' . json_encode($expects) . ' was written';
    }
    $obstacles = array_values(array_filter(array_map([SomcpHistory::class, 'obstacle'], $changes)));
    if ($obstacles !== []) {
        $problems[] = 'cannot be undone - ' . $obstacles[0];
    } elseif ($changes !== []) {
        $answer = SomcpTool::resultText($call($undo, ['id_call' => $idCall]));
        clearstatcache();
        $after = $tree($place);
        if ($after !== $before) {
            $gone = array_keys(array_diff_assoc($before, $after));
            $left = array_keys(array_diff_assoc($after, $before));
            $problems[] = 'undone, but not as before: ' . count($gone) . ' missing or different (' . implode(', ', array_slice($gone, 0, 3))
                . '), ' . count($left) . ' left or different (' . implode(', ', array_slice($left, 0, 3)) . ') - ' . substr($answer, 0, 160);
        }
    }
    foreach ($problems as $problem) {
        $failures[] = "$what: $problem";
    }
    printf("  %-5s %s (%s)\n", $problems === [] ? 'ok' : 'FAIL', $what, json_encode($seen));
};

echo "The files PHP tells nothing of\n";

// 0. Watching must change nothing of what a call is told. PHP asks the
// system whether its own files can be written, and works it out from the
// owner and the mode for any other handling of files: the two differ for
// the superuser and under an access list, and PrestaShop's kernel refuses to
// start on a logs folder it is told it cannot write to.
$locked = $aside . '/locked.txt';
file_put_contents($locked, 'x');
chmod($locked, 0444);
$asked = [$psRoot . '/var/logs', $psRoot . '/var', $psRoot . '/config/config.inc.php', $psRoot . '/modules', $locked, $aside . '/nothing-here'];
$rights = static function () use ($asked): array {
    clearstatcache();
    $read = [];
    foreach ($asked as $path) {
        $read[$path] = [is_readable($path), is_writable($path), is_executable($path), file_exists($path), is_dir($path)];
    }

    return $read;
};
$outside = $rights();
$inside = [];
$todo = static function () use (&$inside, $rights): void {
    $inside = $rights();
};
$call($tool, []);
$differ = [];
foreach ($outside as $path => $told) {
    if (($inside[$path] ?? null) !== $told) {
        $differ[] = basename($path);
    }
}
if ($differ !== []) {
    $failures[] = 'a call is not told the same rights as outside it for: ' . implode(', ', $differ);
}
printf("  %-5s %s\n", $differ === [] ? 'ok' : 'FAIL', 'a call reads the rights of a path as PHP gives them outside it');
chmod($locked, 0644);

// 1. Three megabytes: over what the database keeps of one file.
mkdir($place, 0755, true);
file_put_contents($place . '/large.bin', random_bytes(3 * 1048576));
file_put_contents($place . '/small.txt', 'as it was');
$case('a large file replaced and a small one removed', static function () use ($place): void {
    file_put_contents($place . '/large.bin', random_bytes(1048576));
    unlink($place . '/small.txt');
}, ['update' => 1, 'delete' => 1]);
$case('a large file removed', static function () use ($place): void {
    unlink($place . '/large.bin');
}, ['delete' => 1]);
Tools::deleteDirectory($place);

// 2. Unpacked aside, moved in by one rename: the files arrive with no
// write PHP reports.
$fill($aside . '/new', 'new', 40);
$case('a folder moved into the shop as a whole', static function () use ($aside, $place): void {
    rename($aside . '/new', $place);
}, ['add' => 40]);
if (is_dir($place)) {
    $failures[] = 'a folder moved into the shop as a whole: its folder is still there once undone';
    Tools::deleteDirectory($place);
}

// 3. The folder in place goes aside, another takes its name: twenty files
// change, ten are new, ten are gone.
$fill($place, 'old', 30);
$fill($aside . '/next', 'next', 20);
for ($i = 100; $i < 110; ++$i) {
    file_put_contents($aside . '/next/added' . $i . '.php', "<?php\n// $i\n");
}
$case('a folder replaced by another', static function () use ($aside, $place): void {
    rename($place, $aside . '/previous');
    rename($aside . '/next', $place);
}, ['update' => 20, 'delete' => 10, 'add' => 10]);
Tools::deleteDirectory($place);

// 4. An archive unpacked over a folder by PHP's own reader, which writes
// its files as any file is written: nothing has to be announced.
if (class_exists('ZipArchive')) {
    $fill($place, 'old', 12);
    $zipPath = $aside . '/pack.zip';
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('file2.php', 'replaced by the archive');
    $zip->addFromString('classes/file4.php', 'replaced by the archive');
    $zip->addFromString('lang/new.xlf', 'added by the archive');
    $zip->close();
    $case('an archive unpacked over a folder', static function () use ($zipPath, $place): void {
        $zip = new ZipArchive();
        $zip->open($zipPath);
        $zip->extractTo($place);
        $zip->close();
    }, ['update' => 2, 'add' => 1]);
    Tools::deleteDirectory($place);
} else {
    echo "  skip  an archive unpacked over a folder (no ZipArchive)\n";
}

// 5. A command: PHP sees nothing of what it writes, so the tool says where
// before it runs it.
if (function_exists('exec') && DIRECTORY_SEPARATOR === '/') {
    $fill($place, 'old', 9);
    $fill($aside . '/from', 'command', 6);
    file_put_contents($aside . '/from/extra/more.txt', is_dir($aside . '/from/extra') || mkdir($aside . '/from/extra') ? 'added by the command' : '');
    $case('files written by a command', static function () use ($aside, $place): void {
        SomcpFiles::unpackingInto($place);
        exec('cp -r ' . escapeshellarg($aside . '/from/.') . ' ' . escapeshellarg($place));
    }, ['update' => 6, 'add' => 1]);
    Tools::deleteDirectory($place);
} else {
    echo "  skip  files written by a command (no exec)\n";
}

// A call that writes more than the history keeps for one call. What it wrote
// past that is not there to put back: the call says so on a line of its own,
// and is still undone as a whole is - one change alone, then all that was
// kept at once, the rows it did not keep left where they are.
$many = SomcpHistory::MAX_KEPT + 50;
$wide = 'SOMCP_TEST_BEYOND_';
$todo = static function () use ($many, $wide): void {
    for ($i = 0; $i < $many; ++$i) {
        Db::getInstance()->insert('configuration', ['name' => $wide . $i, 'value' => 'x', 'date_add' => date('Y-m-d H:i:s'), 'date_upd' => date('Y-m-d H:i:s')]);
    }
};
$call($tool, []);
$idCall = (int) $db->getValue('SELECT MAX(`id_call`) FROM `' . _DB_PREFIX_ . 'somcp_call`', false);
$row = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'somcp_call` WHERE `id_call` = ' . $idCall, false);
$detail = SomcpHistory::detail(is_array($row) ? $row : []);
$problems = [];
$marked = array_values(array_filter($detail['changes'], static function (array $line): bool {
    return isset($line['not_kept']);
}));
if (count($detail['changes']) !== SomcpHistory::MAX_KEPT + 1 || count($marked) !== 1) {
    $problems[] = count($detail['changes']) . ' lines kept, ' . count($marked) . ' saying the rest was not, where ' . (SomcpHistory::MAX_KEPT + 1) . ' and 1 are expected';
}
if (!$detail['can_undo']) {
    $problems[] = 'the call is not offered to be undone as a whole: ' . implode('; ', array_slice($detail['cannot_undo_because'], 0, 2));
}
$rowsLeft = static function () use ($db, $wide): int {
    return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` LIKE '" . pSQL($wide) . "%'", false);
};
$one = (int) ($detail['changes'][0]['id_change'] ?? 0);
$answer = $call($undo, ['id_call' => $idCall, 'id_changes' => [$one]]);
if (!empty($answer['isError']) || $rowsLeft() !== $many - 1) {
    $problems[] = 'one kept change was not undone alone: ' . $rowsLeft() . ' rows left - ' . substr(SomcpTool::resultText($answer), 0, 160);
}
$started = microtime(true);
$answer = $call($undo, ['id_call' => $idCall]);
$took = microtime(true) - $started;
if (!empty($answer['isError']) || $rowsLeft() !== $many - SomcpHistory::MAX_KEPT) {
    $problems[] = 'the whole call was not undone at once: ' . $rowsLeft() . ' rows left where ' . ($many - SomcpHistory::MAX_KEPT) . ' were not kept - ' . substr(SomcpTool::resultText($answer), 0, 160);
}
if (strpos(SomcpTool::resultText($answer), 'not_kept') === false) {
    $problems[] = 'the undo does not say that part of the call was not kept';
}
$db->execute('DELETE FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` LIKE '" . pSQL($wide) . "%'", false);
foreach ($problems as $problem) {
    $failures[] = 'more changes than one call keeps: ' . $problem;
}
printf("  %-5s %s\n", $problems === [] ? 'ok' : 'FAIL', 'more changes than one call keeps (' . $many . ' rows written, ' . SomcpHistory::MAX_KEPT . ' undone at once in ' . round($took, 1) . ' s)');

Tools::deleteDirectory($aside);
if (is_dir($place)) {
    Tools::deleteDirectory($place);
}
// No copy may wait once every call ended.
$waiting = glob($psRoot . '/' . SomcpFiles::COPIES . 'wait-*') ?: [];
if ($waiting !== []) {
    $failures[] = count($waiting) . ' copies were left waiting in ' . SomcpFiles::COPIES;
}
SomcpConfig::set(SomcpConfig::HISTORY_ENABLED, $historyBefore ? '1' : '0', $idShop);

if ($failures !== []) {
    echo "\n" . count($failures) . " problem(s):\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "\nEvery case came back as it was.\n";

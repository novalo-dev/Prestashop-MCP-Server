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
 * Shop test: the modules shipped with PrestaShop that the tools work on, as
 * this shop has them.
 *
 * SomcpNativeModules says, for each of those modules, which tables, columns
 * and files the tools need. That list is written by hand from what the tools
 * read: a column named there that an older release of a module does not have
 * would refuse every tool of that module on the shops still running it, and
 * no check that reads the code can tell. So, on a real shop:
 *
 * - every module of the list that is installed holds what the list says. The
 *   Integration job runs this on each PrestaShop it tests, which is each
 *   version of those modules a release of PrestaShop ever shipped;
 * - the gate works: with a column of a module taken away, a tool that
 *   declared the module refuses with a sentence naming the module and the
 *   column, and usable() answers no; with the column back, it runs again;
 * - a tool only declares modules the list holds.
 *
 * --newest is for the job that puts the newest release of each module on the
 * shop before the tools are called (.github/scripts/newest-native-modules.sh
 * brings the files): each module of the list is installed, or upgraded to
 * the version of its files, the way PrestaShop does it when a merchant
 * updates one. Every module must then be installed, at the version tested
 * or above, and a version above it is reported so the list is raised once
 * the tools passed on it.
 *
 * Usage: php dev/shop-tests/native-modules.php <prestashop root> [--newest]
 * Exit code 0 when everything held, 1 otherwise.
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/shop-tests/native-modules.php <prestashop root> [--newest]\n");
    exit(1);
}
$newest = in_array('--newest', $argv, true);

require __DIR__ . '/boot.php';

Module::getInstanceByName('somcp');
Somcp::bootClasses();

$failures = [];
$db = Db::getInstance();

// 0. With --newest: the files of each module are those of its newest
// release, the database still knows the version PrestaShop came with.
if ($newest) {
    foreach (array_keys(SomcpNativeModules::describe()) as $name) {
        $module = Module::getInstanceByName($name);
        if (!$module instanceof Module) {
            $failures[] = $name . ': its files are not on the shop';
            continue;
        }
        try {
            if (!Module::isInstalled($name)) {
                if (!$module->install()) {
                    $failures[] = $name . ' ' . $module->version . ': could not be installed - ' . implode(' ', $module->getErrors());
                }
            } elseif (version_compare((string) $module->version, SomcpNativeModules::version($name), '>')) {
                // What the back office knows of a module before it upgrades
                // it, and an instance built by name does not carry.
                $module->installed = true;
                $module->database_version = SomcpNativeModules::version($name);
                // The upgrade files between the two versions, as the back
                // office runs them: where a release changes its tables.
                if (Module::initUpgradeModule($module)) {
                    $upgrade = $module->runUpgradeModule();
                    if (empty($upgrade['success'])) {
                        $failures[] = $name . ' ' . $module->version . ': its own upgrade from ' . $module->database_version . ' failed';
                        continue;
                    }
                }
                // Without an upgrade file between the two, only the version moves.
                Module::upgradeModuleVersion($name, (string) $module->version);
            }
        } catch (Throwable $e) {
            $failures[] = $name . ' ' . $module->version . ': ' . $e->getMessage();
        }
    }
    SomcpNativeModules::forget();
}

// 1. What the list says, against this shop.
$installed = [];
foreach (SomcpNativeModules::describe() as $name => $module) {
    $version = SomcpNativeModules::version($name);
    if ($version === '') {
        if ($newest) {
            $failures[] = $name . ': not installed, so no tool was run on it';
        }
        echo str_pad($name, 24), "not installed\n";
        continue;
    }
    $installed[$name] = $version;
    $problem = SomcpNativeModules::problem($name);
    if ($problem !== null) {
        $failures[] = $name . ' ' . $version . ': the list asks for something this version does not have - ' . $problem;
    }
    $note = '';
    if (version_compare($version, $module['tested'], '>')) {
        $note = ' - above the version tested (' . $module['tested'] . ')';
        if ($newest) {
            // Not a failure: the tools are called next, and that is the test.
            echo '::notice title=' . $name . ' ' . $version . '::the list says tested up to ' . $module['tested']
                . ': once this job is green, raise it in classes/SomcpNativeModules.php', "\n";
        }
    } elseif ($newest && version_compare($version, $module['tested'], '<')) {
        $failures[] = $name . ' ' . $version . ': below the version tested (' . $module['tested'] . '), its newest release was not put on the shop';
    }
    echo str_pad($name, 24), $version, $note, "\n";
}

// 2. A tool only declares modules the list holds, and each tool by module.
$toolsOf = [];
foreach (SomcpToolRegistry::getInstance()->all() as $tool) {
    foreach ($tool->getNativeModules() as $name) {
        if (!SomcpNativeModules::knows($name)) {
            $failures[] = $tool->getName() . ': declares the module ' . $name . ', which SomcpNativeModules does not hold';
        }
        $toolsOf[$name][] = $tool;
    }
}

// 3. The gate, on the first installed module that has a table and a tool.
$gated = false;
foreach (SomcpNativeModules::describe() as $name => $module) {
    if (!isset($installed[$name]) || $module['tables'] === [] || empty($toolsOf[$name])) {
        continue;
    }
    $table = (string) array_key_first($module['tables']);
    $column = (string) end($module['tables'][$table]);
    $away = $column . '_away';
    $tool = $toolsOf[$name][0];
    $rename = 'ALTER TABLE `' . _DB_PREFIX_ . $table . '` RENAME COLUMN `%s` TO `%s`';
    if (!$db->execute(sprintf($rename, $column, $away))) {
        $failures[] = 'the gate: could not take the column ' . $column . ' of ' . $table . ' away for the test';
        break;
    }
    try {
        SomcpNativeModules::forget();
        $result = $tool->call([], ['id_employee' => 1, 'id_shop' => (int) Configuration::get('PS_SHOP_DEFAULT')]);
        $text = SomcpTool::resultText($result);
        if (empty($result['isError'])) {
            $failures[] = 'the gate: ' . $tool->getName() . ' ran on ' . $name . ' without its column ' . $column;
        }
        foreach ([$name, $installed[$name], $table, $column, 'Nothing was read or changed'] as $expected) {
            if (strpos($text, (string) $expected) === false) {
                $failures[] = 'the gate: the refusal of ' . $tool->getName() . ' does not say "' . $expected . '": ' . $text;
            }
        }
        if (SomcpNativeModules::usable($name)) {
            $failures[] = 'the gate: usable() still answers yes for ' . $name . ' without its column ' . $column;
        }
    } finally {
        $db->execute(sprintf($rename, $away, $column));
        SomcpNativeModules::forget();
    }
    if (SomcpNativeModules::problem($name) !== null || !SomcpNativeModules::usable($name)) {
        $failures[] = 'the gate: ' . $name . ' is still refused with its column ' . $column . ' back';
    }
    echo 'The gate refused ', $tool->getName(), ' while ', $table, '.', $column, " was away.\n";
    $gated = true;
    break;
}
if (!$gated && $failures === []) {
    $failures[] = 'the gate: no installed module of the list has a table and a tool to test it on';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        echo '::error title=Modules of PrestaShop::', $failure, "\n";
    }
    exit(1);
}

echo 'Modules of PrestaShop OK: ', count($installed), ' installed hold what the tools need', $newest ? ', each at its newest release' : '', ".\n";
exit(0);

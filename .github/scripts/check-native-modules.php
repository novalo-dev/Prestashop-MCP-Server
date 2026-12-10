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
 * CI check: every tool that reaches into a module shipped with PrestaShop
 * says so, through the one list of those modules.
 *
 * Such a module changes on its own - a merchant updates it without changing
 * PrestaShop - so SomcpNativeModules names each one the tools work on, with
 * the tables, columns and files they need. The watch, the gate of a call and
 * the tests all read that list. It only protects what is in it: a tool that
 * names a module or one of its tables by hand escapes all three, and nothing
 * else would ever fail. So, here:
 *
 * - no module is named by a literal where PrestaShop is asked about one
 *   (Module::isInstalled('...') and the like), where a tool keeps the name of
 *   its module (const MODULE) or where a path into a module is built: the
 *   name is a constant of SomcpNativeModules;
 * - a file that names a table of the list declares its module, with
 *   onModule() where the tool is built, or asks usable() before it reads;
 * - every module of the list is reached by a tool, has a version tested, a
 *   repository its releases are read from, and tables that hold columns;
 * - docs/ARCHITECTURE.md lists the modules with their tools and the version
 *   tested, and llms.txt names them: --write puts both in, the check fails
 *   on a stale one.
 *
 * --list prints the list as JSON, for the workflows that watch and test the
 * modules: they read it here, never from a copy.
 *
 * Usage: php .github/scripts/check-native-modules.php [module root] [--write] [--list]
 * Exit code 0 when everything is in order, 1 otherwise.
 */

$arguments = array_slice($argv, 1);
$write = in_array('--write', $arguments, true);
$list = in_array('--list', $arguments, true);
$arguments = array_values(array_diff($arguments, ['--write', '--list']));
$root = rtrim($arguments[0] ?? getcwd(), '/');

// The class only needs PrestaShop inside its methods, and describe() uses
// none of it: the guard of the file is all that has to be satisfied.
if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', 'check');
}
require $root . '/classes/SomcpNativeModules.php';
$modules = SomcpNativeModules::describe();

if ($list) {
    echo json_encode($modules, JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

$errors = [];

// The constant of each module: PS_IMAGESLIDER for ps_imageslider.
$constants = [];
foreach ((new ReflectionClass('SomcpNativeModules'))->getConstants() as $constant => $value) {
    if (is_string($value) && isset($modules[$value])) {
        $constants[$value] = $constant;
    }
}

// 1. The list itself.
foreach ($modules as $name => $module) {
    if (!isset($constants[$name])) {
        $errors[] = 'SomcpNativeModules: ' . $name . ' has no constant';
    }
    if (trim((string) ($module['what'] ?? '')) === '') {
        $errors[] = 'SomcpNativeModules: ' . $name . ' does not say what it is (what)';
    }
    if (preg_match('/^\d+\.\d+\.\d+$/', (string) ($module['tested'] ?? '')) !== 1) {
        $errors[] = 'SomcpNativeModules: ' . $name . ' needs the version it was tested on, as 1.2.3 (tested)';
    }
    if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', (string) ($module['source'] ?? '')) !== 1) {
        $errors[] = 'SomcpNativeModules: ' . $name . ' needs the GitHub repository of its releases, as owner/name (source)';
    }
    foreach ((array) ($module['tables'] ?? []) as $table => $columns) {
        if (!is_string($table) || !is_array($columns) || $columns === []) {
            $errors[] = 'SomcpNativeModules: ' . $name . ' names a table without the columns the tools read';
        }
    }
}

// 2. The files that could reach into a module.
$files = array_merge(
    glob($root . '/tools/*.php') ?: [],
    glob($root . '/classes/*.php') ?: [],
    glob($root . '/controllers/*/*.php') ?: [],
    [$root . '/somcp.php']
);
$reached = [];
$toolsOf = [];
foreach ($files as $file) {
    $relative = substr($file, strlen($root) + 1);
    // SomcpRows reads no table of its own: it names the ones the history
    // leaves out, a module's among them, in whatever statement a tool sent.
    if (in_array($relative, ['classes/SomcpNativeModules.php', 'classes/SomcpRows.php'], true)) {
        continue;
    }
    $source = (string) file_get_contents($file);
    // Comments name modules and tables freely: only code is read.
    $code = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $code .= is_array($token) ? $token[1] : $token;
    }

    // A module asked about, kept or opened by a name written by hand.
    $literal = '/(?:Module::(?:isInstalled|isEnabled|getInstanceByName|getModuleIdByName)\(\s*|const\s+MODULE\s*=\s*|_PS_MODULE_DIR_\s*\.\s*)\'([a-z0-9_]+)\/?\'/';
    if (preg_match_all($literal, $code, $found)) {
        foreach (array_unique($found[1]) as $name) {
            if ($name === 'somcp') {
                continue;
            }
            $errors[] = $relative . ': names the module ' . $name . ' by hand - '
                . (isset($constants[$name])
                    ? 'write SomcpNativeModules::' . $constants[$name]
                    : 'add it to SomcpNativeModules first, then name it by its constant');
        }
    }

    // What the file declares: the modules of onModule(), those of usable().
    $declared = [];
    if (preg_match_all('/->onModule\(([^)]*)\)/', $code, $calls)) {
        foreach ($calls[1] as $call) {
            preg_match_all('/SomcpNativeModules::([A-Z0-9_]+)/', $call, $named);
            foreach ($named[1] as $constant) {
                $name = array_search($constant, $constants, true);
                if ($name === false) {
                    $errors[] = $relative . ': onModule() names SomcpNativeModules::' . $constant . ', which the list does not hold';
                    continue;
                }
                $declared[$name] = true;
                if (preg_match("/^\\s*'(somcp_[a-z0-9_]+)',?\\s*$/m", $source, $tool)) {
                    $toolsOf[$name][] = $tool[1];
                }
            }
        }
    }
    if (preg_match_all('/SomcpNativeModules::usable\(\s*SomcpNativeModules::([A-Z0-9_]+)/', $code, $asked)) {
        foreach ($asked[1] as $constant) {
            $name = array_search($constant, $constants, true);
            if ($name !== false) {
                $declared[$name] = true;
            }
        }
    }
    $reached += $declared;

    // A table of a module read here: its module has to be declared here.
    foreach ($modules as $name => $module) {
        foreach (array_keys((array) $module['tables']) as $table) {
            if (isset($declared[$name])) {
                continue;
            }
            if (preg_match('/[\'`]' . preg_quote((string) $table, '/') . '[\'` ]/', $code) === 1) {
                $errors[] = $relative . ': reads the table ' . $table . ' of ' . $name . ' without declaring it - add '
                    . '->onModule(SomcpNativeModules::' . ($constants[$name] ?? '?') . ') where the tool is built, or ask '
                    . 'SomcpNativeModules::usable() before reading it in a tool of the core';
                break;
            }
        }
    }
}
foreach (array_keys($modules) as $name) {
    if (!isset($reached[$name])) {
        $errors[] = 'SomcpNativeModules: no tool reaches ' . $name . ' any more - take it out of the list';
    }
}

// 3. The table of docs/ARCHITECTURE.md and the line of llms.txt.
$rows = "| Module | What it holds | Tools | Tested up to |\n|---|---|---|---|\n";
foreach ($modules as $name => $module) {
    $tools = $toolsOf[$name] ?? [];
    sort($tools);
    $rows .= '| `' . $name . '` | ' . ucfirst((string) $module['what']) . ' | '
        . ($tools === [] ? 'read on the way by tools of the core' : '`' . implode('`, `', $tools) . '`')
        . ' | ' . $module['tested'] . " |\n";
}
$begin = '<!-- native-modules:begin - written by .github/scripts/check-native-modules.php --write -->';
$end = '<!-- native-modules:end -->';
$path = $root . '/docs/ARCHITECTURE.md';
$document = (string) file_get_contents($path);
$block = $begin . "\n" . $rows . $end;
if (preg_match('/' . preg_quote($begin, '/') . '.*?' . preg_quote($end, '/') . '/s', $document, $current) !== 1) {
    $errors[] = 'docs/ARCHITECTURE.md: the table of the modules of PrestaShop is gone (its two markers)';
} elseif ($current[0] !== $block) {
    if ($write) {
        file_put_contents($path, str_replace($current[0], $block, $document));
    } else {
        $errors[] = 'docs/ARCHITECTURE.md: the table of the modules of PrestaShop is stale - run this script with --write';
    }
}

$line = '- Works on ' . count($modules) . ' modules shipped with PrestaShop, each watched and tested on its newest release: '
    . implode(', ', array_keys($modules)) . '.';
$path = $root . '/llms.txt';
$document = (string) file_get_contents($path);
if (preg_match('/^- Works on \d+ modules shipped with PrestaShop.*$/m', $document, $current) !== 1) {
    $errors[] = 'llms.txt: the line naming the modules of PrestaShop is gone';
} elseif ($current[0] !== $line) {
    if ($write) {
        file_put_contents($path, str_replace($current[0], $line, $document));
    } else {
        $errors[] = 'llms.txt: the line naming the modules of PrestaShop is stale - run this script with --write';
    }
}

if ($errors !== []) {
    foreach ($errors as $error) {
        echo '::error title=Modules of PrestaShop::', $error, "\n";
    }
    exit(1);
}

$declaring = array_sum(array_map('count', $toolsOf));
echo 'Modules of PrestaShop OK: ', count($modules), ' in SomcpNativeModules, reached by ', $declaring, " tools that declare them.\n";
exit(0);

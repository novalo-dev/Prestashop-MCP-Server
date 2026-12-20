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
 * CI check: every tool the module ships is documented everywhere a reader
 * looks for it, and nothing documents a tool that does not exist.
 *
 * A tool lives in five places besides its own file: the table in README.md,
 * its entry in docs/TOOLS.md, its scope in SomcpScope, a line in the
 * CHANGELOG, and at least one prompt that tells the assistant how to use it.
 * Each one is easy to forget in a pull request and none of them fails on its
 * own, so they are checked together here.
 *
 * A prompt also names the icon the built-in chat draws beside it. The chat
 * falls back to its default icon for a name it does not know, so a missing or
 * misspelt one would never fail anywhere else.
 *
 * Tools also point to each other: every tool a file names must exist, without
 * hedging the link, and every write must name a read that shows its outcome.
 * Their texts stay within the description budget, but for a listed few.
 *
 * llms.txt states how many tools and prompts the module ships, for the
 * assistants that read it; the numbers are counted here, so they can never
 * go stale: --write puts the counts in, and the check fails on a stale one.
 * --badges <folder> writes the tools and prompts badges of the README there,
 * as shields.io endpoint files, for the Badges workflow to publish.
 *
 * Usage: php .github/scripts/check-tools.php [module root] [--write] [--badges <folder>]
 * Exit code 0 when everything is in order, 1 otherwise.
 */

$arguments = array_slice($argv, 1);
$write = in_array('--write', $arguments, true);
$badges = '';
$at = array_search('--badges', $arguments, true);
if ($at !== false) {
    $badges = rtrim((string) ($arguments[$at + 1] ?? ''), '/');
    array_splice($arguments, $at, 2);
}
$arguments = array_values(array_diff($arguments, ['--write']));
$root = rtrim($arguments[0] ?? getcwd(), '/');
$errors = [];

// 1. The tools the module ships: the name each file in tools/ declares.
$shipped = [];
$sources = [];
foreach (glob($root . '/tools/Somcp*.php') ?: [] as $file) {
    $source = (string) file_get_contents($file);
    // The name is the first argument of the definition: the first string in
    // the file that is nothing but a tool name. Descriptions mention other
    // tools inside longer sentences, never as a literal of their own.
    if (preg_match("/^\\s*'(somcp_[a-z0-9_]+)',?\\s*$/m", $source, $m)) {
        $shipped[$m[1]] = 'tools/' . basename($file);
        $sources[$m[1]] = $source;
    } else {
        $errors[] = 'tools/' . basename($file) . ': no tool name found';
    }
}

// The chat's own tools, declared in SomcpAssistantChat rather than tools/:
// the README lists them in a table of their own, so they count as shipped
// there, and only there - they have no scope, prompt or MCP entry.
$chatOnly = [];
preg_match_all("/public const [A-Z_]+_TOOL = '(somcp_[a-z0-9_]+)'/", (string) @file_get_contents($root . '/classes/SomcpAssistantChat.php'), $m);
foreach ($m[1] as $tool) {
    $chatOnly[$tool] = true;
}

// 2. README.md: the table under "## Tools".
$readme = (string) @file_get_contents($root . '/README.md');
$listed = [];
if (preg_match('/^## Tools\s*$(.*?)^## /ms', $readme, $section)) {
    preg_match_all('/^\|\s*`(somcp_[a-z0-9_]+)`\s*\|/m', $section[1], $m);
    $listed = array_flip($m[1]);
} else {
    $errors[] = 'README.md: no "## Tools" section';
}

// 3. docs/TOOLS.md: each entry and its state.
$doc = (string) @file_get_contents($root . '/docs/TOOLS.md');
$entries = [];
preg_match_all('/^#### `(somcp_[a-z0-9_]+)`\s*\n\*\*State\*\*: ([a-z ]+?)(?: ·|\s*$).*?\n\*\*Nature\*\*:.*?\*\*Scope\*\*: `([a-z0-9.]+)`/m', $doc, $m, PREG_SET_ORDER);
foreach ($m as $entry) {
    $entries[$entry[1]] = ['state' => trim($entry[2]), 'scope' => $entry[3]];
}

// 4. The scopes the module declares.
$scopes = (string) @file_get_contents($root . '/classes/SomcpScope.php');

// 5. The CHANGELOG.
$changelog = (string) @file_get_contents($root . '/CHANGELOG.md');

// 6. The icons a prompt may name: the keys of PROMPT_ICONS in the chat script,
// read from there so the two can never drift apart.
$icons = [];
$script = (string) @file_get_contents($root . '/views/js/assistant.js');
if (preg_match('/var PROMPT_ICONS = \{(.*?)\n    \};/s', $script, $block)) {
    preg_match_all('/^\s{8}([a-z]+): \[/m', $block[1], $m);
    $icons = array_flip($m[1]);
}
if ($icons === []) {
    $errors[] = 'views/js/assistant.js: no PROMPT_ICONS set found';
}

// 7. The prompts: which tools each one hands to the assistant.
$inPrompts = [];
foreach (glob($root . '/prompts/*/prompt.json') ?: [] as $file) {
    $folder = basename(dirname($file));
    $where = 'prompts/' . $folder;
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        $errors[] = "$where/prompt.json: invalid JSON";
        continue;
    }
    $icon = $data['icon'] ?? null;
    if (!is_string($icon) || $icon === '') {
        $errors[] = "$where/prompt.json: no icon; name one of PROMPT_ICONS in views/js/assistant.js";
    } elseif ($icons !== [] && !isset($icons[$icon])) {
        $errors[] = "$where/prompt.json: icon \"$icon\" is not in PROMPT_ICONS of views/js/assistant.js";
    }
    $guide = (string) @file_get_contents(dirname($file) . '/prompt.md');
    foreach ((array) ($data['tools'] ?? []) as $tool) {
        if (!is_string($tool)) {
            continue;
        }
        $inPrompts[$tool][] = $folder;
        if (strncmp($tool, 'somcp_', 6) === 0 && !isset($shipped[$tool])) {
            $errors[] = "$where/prompt.json: names $tool, which the module does not ship";
        }
        // The guide is what the assistant reads; a tool in the list and not in
        // the text is one it was never told how to use.
        if (strpos($guide, $tool) === false) {
            $errors[] = "$where/prompt.md: never mentions $tool, listed in prompt.json";
        }
    }
    foreach ((array) ($data['scopes'] ?? []) as $scope) {
        if (is_string($scope) && strpos($scopes, "'" . $scope . "'") === false) {
            $errors[] = "$where/prompt.json: scope $scope is not declared in classes/SomcpScope.php";
        }
    }
}

// 8. The links between tools. A tool name in a description or an error is
// where the assistant goes next: a name the module does not ship sends it to
// a call that can only fail, so the pull request that writes a tool is the one
// that adds the links to it. A write must also name a read, the only way to
// check its outcome when its answer was lost, since it is not to be retried.
// The whole file is read, errors included, because the assistant reads those
// too; a family written as somcp_list_* is not a name. Since only shipped
// tools can be named, hedging a link with "when the shop offers it" is never
// true, and the assistant reads it as a tool that may be missing and skips it.
$writes = [];
foreach ($sources as $tool => $source) {
    if (preg_match('/SomcpTool::acts\(\s*SomcpPermission::(?:ADD|EDIT|DELETE)\b/', $source)) {
        $writes[$tool] = true;
    }
}
foreach ($sources as $tool => $source) {
    preg_match_all('/\bsomcp_[a-z0-9_]+(?![a-z0-9_*])/', $source, $m);
    $cited = array_unique($m[0]);
    if (stripos($source, 'when the shop offers') !== false) {
        $errors[] = "{$shipped[$tool]}: $tool hedges a link with \"when the shop offers\"; every tool it names exists, so name it plainly";
    }
    foreach ($cited as $name) {
        if (!isset($shipped[$name])) {
            $errors[] = "{$shipped[$tool]}: $tool names $name, which the module does not ship; leave the link to the pull request that writes it";
        }
    }
    if (isset($writes[$tool])) {
        $reads = array_filter($cited, function ($name) use ($tool, $shipped, $writes) {
            return $name !== $tool && isset($shipped[$name]) && !isset($writes[$name]);
        });
        if ($reads === []) {
            $errors[] = "{$shipped[$tool]}: $tool writes but names no read tool that shows the outcome";
        }
    }
}

// 9. The description budget (see Descriptions in docs/TOOLS.md): 600
// characters for a tool, 200 for a property. Every loaded tool is sent to the
// model on each step of a conversation, so a long text is paid again and
// again, and without a check every new tool could land above it. The texts
// written before the budget and not cut yet are listed below; the list only
// shrinks: a text cut within the budget must leave it, so it cannot grow back
// unnoticed. The sizes come from dev/tools/measure.php, the one measurement
// the pull requests quote.
$overBudgetAllowed = [
    // Tool descriptions, by tool name. Empty: every tool is within budget.
];
$measure = $root . '/dev/tools/measure.php';
if (!is_file($measure)) {
    $errors[] = 'dev/tools/measure.php: missing, the description budget cannot be checked';
} else {
    $output = [];
    $status = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($measure) . ' ' . escapeshellarg($root) . ' --json 2>&1', $output, $status);
    $measured = $status === 0 ? json_decode(implode("\n", $output), true) : null;
    if (!is_array($measured) || !isset($measured['tools']) || !is_array($measured['tools'])) {
        $errors[] = 'dev/tools/measure.php: could not measure the tools: ' . implode(' ', array_slice($output, 0, 3));
    } else {
        $allowed = array_fill_keys($overBudgetAllowed, true);
        $stillOver = [];
        foreach ($measured['tools'] as $row) {
            $name = (string) $row['name'];
            $file = $shipped[$name] ?? 'tools/';
            if ((int) $row['description'] > (int) $measured['tool_budget']) {
                $stillOver[$name] = true;
                if (!isset($allowed[$name])) {
                    $errors[] = "$file: the description of $name holds {$row['description']} characters, above the budget of {$measured['tool_budget']}; see Descriptions in docs/TOOLS.md";
                }
            }
            foreach ((array) $row['over'] as $path => $length) {
                $stillOver[$name . $path] = true;
                if (!isset($allowed[$name . $path])) {
                    $errors[] = "$file: the description of property $path of $name holds $length characters, above the budget of {$measured['property_budget']}; see Descriptions in docs/TOOLS.md";
                }
            }
        }
        foreach ($overBudgetAllowed as $entry) {
            if (!isset($stillOver[$entry])) {
                $errors[] = ".github/scripts/check-tools.php: $entry is within the description budget now, remove it from \$overBudgetAllowed";
            }
        }
    }
}

foreach ($shipped as $tool => $file) {
    if (!isset($listed[$tool])) {
        $errors[] = "$file: $tool is missing from the Tools table of README.md";
    }
    if (!isset($entries[$tool])) {
        $errors[] = "$file: $tool has no entry in docs/TOOLS.md";
    } else {
        if (!in_array($entries[$tool]['state'], ['written', 'tested'], true)) {
            $errors[] = "$file: the entry of $tool in docs/TOOLS.md still says \"{$entries[$tool]['state']}\", set it to \"written\"";
        }
        $scope = $entries[$tool]['scope'];
        if (strpos($scopes, "'" . $scope . "'") === false) {
            $errors[] = "$file: scope $scope of $tool is not declared in classes/SomcpScope.php";
        }
    }
    if (strpos($changelog, $tool) === false) {
        $errors[] = "$file: $tool is not mentioned in CHANGELOG.md";
    }
    if (!isset($inPrompts[$tool])) {
        $errors[] = "$file: $tool is in no prompt; add it to the prompt of its section";
    }
}

// No tool hands out the address of a file itself: a file leaves the shop
// through a download_ref (SomcpDownload::offer()) and somcp_download_file,
// the one place that decides who may have it and how it travels. A tool that
// built its own link would decide that alone. Only the download tool shares a
// file at a signed address.
$fileAddresses = [
    '->getMediaLink(' => 'builds the address of a file of the shop',
    '->getImageLink(' => 'builds the address of a product image',
    '->getCatImageLink(' => 'builds the address of a category image',
    '->getManufacturerImageLink(' => 'builds the address of a brand logo',
    '->getSupplierImageLink(' => 'builds the address of a supplier logo',
    "getPageLink('attachment'" => 'builds the address of an attachment',
    'SomcpUpload::share(' => 'shares a file at an address of its own',
    'SomcpUpload::readUrl(' => 'shares a file at an address of its own',
];
foreach (glob($root . '/tools/Somcp*.php') ?: [] as $file) {
    if (basename($file) === 'SomcpToolDownloadFile.php') {
        continue;
    }
    $source = (string) file_get_contents($file);
    foreach ($fileAddresses as $call => $what) {
        if (strpos($source, $call) !== false) {
            $errors[] = 'tools/' . basename($file) . ": $what ($call); answer with SomcpDownload::offer() instead, see Files in and out in docs/ARCHITECTURE.md";
        }
    }
}

// A write says whether it wrote in changed, the word of the shared refusals
// too ("Nothing was changed."): an assistant that reads changed to know finds
// nothing in an answer that says updated.
foreach (glob($root . '/tools/Somcp*.php') ?: [] as $file) {
    if (preg_match("/'updated'\\s*=>/", (string) file_get_contents($file)) === 1) {
        $errors[] = 'tools/' . basename($file) . ": answers 'updated'; a write answers 'changed', true or false, see Shared conventions in docs/TOOLS.md";
    }
}

// A text filter read by hand is dropped when it is not a text, and the whole
// list answered as if it were the one asked for: SomcpTool::textFilter() reads
// it and refuses it with the other mistakes of the call.
foreach (array_merge(glob($root . '/tools/SomcpToolList*.php') ?: [], glob($root . '/tools/SomcpToolSearch*.php') ?: []) as $file) {
    if (preg_match('/isset\(\$arguments\[[^\]]+\]\)\s*&&\s*is_scalar\(\$arguments\[/', (string) file_get_contents($file)) === 1) {
        $errors[] = 'tools/' . basename($file) . ': read a text filter with SomcpTool::textFilter()';
    }
}

// A tool that takes a file through SomcpUpload takes it by url too: given an
// address, the shop fetches it from another site. The assistant is told so by
// openWorldHint, which SomcpTool::reachesOutside() sets; acts() alone says the
// tool stays inside the shop.
foreach (glob($root . '/tools/Somcp*.php') ?: [] as $file) {
    $source = (string) file_get_contents($file);
    if (preg_match('/SomcpUpload::(schema|source|argument|fetchImage|receive|fromUrl)\(/', $source, $call)
        && strpos($source, '->reachesOutside()') === false) {
        $errors[] = 'tools/' . basename($file) . ": calls SomcpUpload::{$call[1]}() but its definition does not call reachesOutside(); a tool that takes a file by url reaches outside the shop";
    }
}

// The same rule read from the file fields a definition declares: an update
// often reaches its image through the functions of its create and only names
// the rule of the field itself. A rule takes the file by url unless its third
// argument is false, so images(), favicon() and such a rule() reach outside.
foreach (glob($root . '/tools/Somcp*.php') ?: [] as $file) {
    $source = (string) file_get_contents($file);
    if (strpos($source, 'files: [') === false || strpos($source, '->reachesOutside()') !== false) {
        continue;
    }
    $byUrl = preg_match('/SomcpUpload::(images|favicon)\(\)/', $source, $call) === 1 ? $call[1] : null;
    $offset = 0;
    while ($byUrl === null && ($at = strpos($source, 'SomcpUpload::rule(', $offset)) !== false) {
        // The arguments of rule(), split at the commas of its own level, so
        // an array or a call given as an argument is read whole.
        $depth = 0;
        $arguments = [''];
        for ($i = $at + strlen('SomcpUpload::rule('); $i < strlen($source); ++$i) {
            $char = $source[$i];
            if ($depth === 0 && $char === ')') {
                break;
            }
            if ($depth === 0 && $char === ',') {
                $arguments[] = '';
                continue;
            }
            $depth += in_array($char, ['(', '['], true) ? 1 : (in_array($char, [')', ']'], true) ? -1 : 0);
            $arguments[count($arguments) - 1] .= $char;
        }
        if (strtolower(trim($arguments[2] ?? 'true')) !== 'false') {
            $byUrl = 'rule';
        }
        $offset = $i;
    }
    if ($byUrl !== null) {
        $errors[] = 'tools/' . basename($file) . ": declares a file field with SomcpUpload::{$byUrl}(), taken by url, but its definition does not call reachesOutside(); a tool that takes a file by url reaches outside the shop";
    }
}

// A list read page by page answers returned beside total_count and offset:
// the assistant knows a page is the last one by comparing the two, and a list
// without returned leaves it counting the items itself or asking for a page
// that does not exist. A list read whole answers count.
foreach (glob($root . '/tools/Somcp*.php') ?: [] as $file) {
    $source = (string) file_get_contents($file);
    if (strpos($source, "'offset' => [") !== false && strpos($source, "'returned'") === false) {
        $errors[] = 'tools/' . basename($file) . ': takes offset but answers no returned; a list read page by page answers returned, total_count and offset, as somcp_search_orders';
    }
    // total_count is the matches before limit: in a list read whole it sends
    // the assistant looking for an offset the tool does not take.
    if (strpos($source, "'total_count'") !== false && strpos($source, "'offset' => [") === false) {
        $errors[] = 'tools/' . basename($file) . ': answers total_count but takes no offset; a list read whole answers count';
    }
    // A refusal written by hand reads the same until the shared envelope
    // changes, then stays behind; the wording lives in classes/SomcpTool.php.
    if (strpos($source, 'Correct these and call again') !== false) {
        $errors[] = 'tools/' . basename($file) . ': writes its own refusal; build the refusal with SomcpTool::refused()';
    }
}

foreach (array_keys($listed) as $tool) {
    if (!isset($shipped[$tool]) && !isset($chatOnly[$tool])) {
        $errors[] = "README.md: lists $tool, which the module does not ship";
    }
}
foreach ($entries as $tool => $entry) {
    if (in_array($entry['state'], ['written', 'tested'], true) && !isset($shipped[$tool])) {
        $errors[] = "docs/TOOLS.md: $tool says \"{$entry['state']}\" but no file in tools/ declares it";
    }
}

// The counts, as llms.txt states them and the badges show them.
$counts = [
    'shop tools' => count($shipped),
    'prompts' => count(glob($root . '/prompts/*/prompt.json') ?: []),
    'tools of the chat only' => count($chatOnly),
];
$llmsFile = $root . '/llms.txt';
$llms = (string) @file_get_contents($llmsFile);
$updated = $llms;
foreach ($counts as $what => $count) {
    $pattern = '/^- (\d+) ' . preg_quote($what, '/') . '\b/m';
    if (preg_match($pattern, $updated, $m) !== 1) {
        $errors[] = "llms.txt: no line starting \"- <number> $what\"";
    } elseif ((int) $m[1] !== $count) {
        $updated = (string) preg_replace($pattern, '- ' . $count . ' ' . $what, $updated, 1);
        if (!$write) {
            $errors[] = "llms.txt: says {$m[1]} $what, the module has $count; run php .github/scripts/check-tools.php . --write";
        }
    }
}
if ($write && $updated !== $llms) {
    file_put_contents($llmsFile, $updated);
}
if ($badges !== '') {
    @mkdir($badges, 0775, true);
    foreach (['tools' => $counts['shop tools'], 'prompts' => $counts['prompts']] as $label => $count) {
        file_put_contents($badges . '/' . $label . '.json', json_encode([
            'schemaVersion' => 1,
            'label' => $label,
            'message' => (string) $count,
            'color' => '1F6FEB',
        ]) . "\n");
    }
}

if ($errors !== []) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    fwrite(STDERR, sprintf("\n%d problem(s). See \"Writing a tool, from A to Z\" in CONTRIBUTING.md.\n", count($errors)));
    exit(1);
}

printf(
    "Tools OK: %d shipped, each in README.md, docs/TOOLS.md, SomcpScope, CHANGELOG.md and a prompt, linked to existing tools only; %d more specified; %d prompts; counts in llms.txt up to date.\n",
    count($shipped),
    count($entries) - count($shipped),
    $counts['prompts']
);
exit(0);

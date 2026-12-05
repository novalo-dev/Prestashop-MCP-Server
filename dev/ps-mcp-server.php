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
 * Writes src/PsMcpServer/: the tools of this module as the official MCP server
 * of PrestaShop (ps_mcp_server) reads them, one method marked #[PsMcpTool] per
 * tool, one class per group of tools.
 *
 * That server only knows a tool by a method it finds in a module's src/
 * folder, with its name, description and schema written in attributes. The
 * tools of this module are built when the module loads (tools/, SomcpTool), so
 * each method is written from what the tool describes, and does nothing but
 * hand its arguments to SomcpPsMcpServer::call(), which runs the tool with the
 * rights of the employee the official server signed in. The files are an
 * output, like the XLF catalogues: never edited by hand, written again
 * whenever a tool is added or changes, and checked by the CI.
 *
 * The tools are read from the module installed in a shop, so the shop must
 * run the code of this checkout. Their texts are taken in English, the
 * language of their source.
 *
 * Usage: php dev/ps-mcp-server.php <prestashop root> [--check]
 * Without --check, writes the files. With it, writes nothing and exits 1 when
 * the files differ from what the tools describe.
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/ps-mcp-server.php <prestashop root> [--check]\n");
    exit(2);
}
$check = in_array('--check', $argv, true);
$folder = dirname(__DIR__) . '/src/PsMcpServer';

require __DIR__ . '/shop-tests/boot.php';

if (!Module::getInstanceByName('somcp') instanceof Module) {
    fwrite(STDERR, "somcp is not installed in this shop.\n");
    exit(2);
}
Somcp::bootClasses();

// The texts as they are written, in English, whatever languages the shop has
// installed: a tool's title is what the official server lists and keys its
// switch by, the same on every shop. A translator that gives each text back
// as it is stands in for the context's, which getTranslator() keeps while its
// locale is the language's.
$context = Somcp::legacyContext();
$identity = new Symfony\Component\Translation\IdentityTranslator();
$identity->setLocale((string) $context->language->locale);
$property = new ReflectionProperty(Context::class, 'translator');
$property->setAccessible(true);
$property->setValue($context, $identity);

/**
 * A value as PHP source, for an attribute: arrays in short syntax, one entry
 * per line, an empty JSON object (no property at all) as a new stdClass.
 *
 * @param mixed $value
 */
function somcpExport($value, string $indent): string
{
    if ($value instanceof stdClass) {
        if ((array) $value !== []) {
            throw new RuntimeException('Only an empty object can be written in an attribute.');
        }

        return 'new \stdClass()';
    }
    if (is_array($value)) {
        if ($value === []) {
            return '[]';
        }
        $inner = $indent . '    ';
        $list = array_is_list($value);
        $lines = [];
        foreach ($value as $key => $item) {
            $lines[] = $inner . ($list ? '' : var_export($key, true) . ' => ') . somcpExport($item, $inner) . ',';
        }

        return "[\n" . implode("\n", $lines) . "\n" . $indent . ']';
    }
    if (is_string($value) || is_int($value) || is_float($value) || is_bool($value) || $value === null) {
        return var_export($value, true);
    }

    throw new RuntimeException('A schema holds a ' . get_debug_type($value) . ', which an attribute cannot.');
}

/** Bytes of methods in one file, well under the 500 KiB the official server reads. */
const SOMCP_FILE_BYTES = 400000;

/** The method of a tool: somcp_get_order is getOrder. */
function somcpMethod(string $tool): string
{
    return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', substr($tool, strlen('somcp_'))))));
}

// One class per group of tools, the part of the scope that names it: orders
// for mcp.orders.read and mcp.orders.write. Sorted by name, so a run writes
// the same files whatever order the tools were loaded in.
$groups = [];
foreach (SomcpToolRegistry::getInstance()->all() as $tool) {
    $name = $tool->getName();
    if (strpos($name, 'somcp_') !== 0 || strpos($name, '-') !== false) {
        continue;
    }
    $parts = explode('.', SomcpScope::groupOf($tool->getRequiredScopes()));
    $groups[ucfirst($parts[1] ?? 'access')][$name] = $tool->describe();
}
ksort($groups);

$header = (string) preg_replace('/^(.*?\*\/\n).*$/s', '$1', (string) file_get_contents(__FILE__));
$files = [];
foreach ($groups as $class => $tools) {
    ksort($tools);
    $methods = [];
    foreach ($tools as $name => $described) {
        $schema = $described['inputSchema'];
        $properties = is_array($schema['properties'] ?? null) ? array_keys($schema['properties']) : [];
        foreach ($properties as $property) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $property) || $property === 'this') {
                fwrite(STDERR, $name . ': the field ' . $property . " cannot be a PHP parameter.\n");
                exit(2);
            }
        }

        $hints = [];
        foreach ((array) ($described['annotations'] ?? []) as $hint => $on) {
            if (in_array($hint, ['readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint'], true) && is_bool($on)) {
                $hints[] = $hint . ': ' . var_export($on, true);
            }
        }

        $parameters = implode(', ', array_map(static function ($property): string {
            return '$' . $property . ' = null';
        }, $properties));
        $passed = $properties === []
            ? '[]'
            : "[\n" . implode('', array_map(static function ($property): string {
                return '            ' . var_export((string) $property, true) . ' => $' . $property . ",\n";
            }, $properties)) . '        ]';

        $methods[] = '    #[PsMcpTool(' . "\n"
            . '        name: ' . var_export($name, true) . ",\n"
            // PrestaShop 8 escapes what a module translates, PrestaShop 9 does
            // not: the text itself, on both.
            . '        title: ' . var_export(html_entity_decode((string) ($described['title'] ?? $name), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true) . ",\n"
            . '        description: ' . var_export((string) $described['description'], true) . ",\n"
            . '        annotations: new PsMcpToolAnnotations(' . implode(', ', $hints) . "),\n"
            . '        meta: [\'category\' => ' . var_export(strtolower($class), true) . "]\n"
            . '    )]' . "\n"
            . '    #[PsMcpSchema(definition: ' . somcpExport($schema, '    ') . ')]' . "\n"
            . '    public function ' . somcpMethod($name) . '(' . $parameters . '): string' . "\n"
            . "    {\n"
            . '        return $this->call(' . var_export($name, true) . ', ' . $passed . ");\n"
            . "    }\n";
    }

    // The official server skips a file over 500 KiB without a word: a group
    // that grows past what one file holds goes on in Catalog2, Catalog3...
    $parts = [];
    $part = [];
    $size = 0;
    foreach ($methods as $method) {
        if ($part !== [] && $size + strlen($method) > SOMCP_FILE_BYTES) {
            $parts[] = $part;
            $part = [];
            $size = 0;
        }
        $part[] = $method;
        $size += strlen($method);
    }
    $parts[] = $part;

    foreach ($parts as $index => $part) {
        $files[$class . ($index > 0 ? (string) ($index + 1) : '') . '.php'] = somcpClass($header, $class, $index, $part);
    }
}

/**
 * One class of src/PsMcpServer.
 *
 * @param array<int, string> $methods
 */
function somcpClass(string $header, string $group, int $index, array $methods): string
{
    $class = $group . ($index > 0 ? (string) ($index + 1) : '');

    return $header
        . "declare(strict_types=1);\n\n"
        . "namespace Novalo\\Somcp\\PsMcpServer;\n\n"
        . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpSchema;\n"
        . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpTool;\n"
        . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpToolAnnotations;\n\n"
        . "if (!defined('_PS_VERSION_')) {\n    exit;\n}\n\n"
        . "/*\n"
        . ' * The ' . strtolower($group) . " tools of this module, for the official MCP server.\n"
        . " *\n"
        . " * Written by dev/ps-mcp-server.php from the tools themselves: never edited\n"
        . " * by hand, written again whenever a tool changes (see Tools).\n"
        . " */\n"
        . 'final class ' . $class . " extends Tools\n"
        . "{\n"
        . implode("\n", $methods)
        . "}\n";
}

// The files written by hand stay: the base class and the folder's index.
$kept = ['Tools.php', 'index.php'];
$onDisk = [];
foreach (glob($folder . '/*.php') ?: [] as $path) {
    if (!in_array(basename($path), $kept, true)) {
        $onDisk[basename($path)] = (string) file_get_contents($path);
    }
}

if ($check) {
    $stale = [];
    foreach ($files as $file => $source) {
        if (($onDisk[$file] ?? null) !== $source) {
            $stale[] = 'src/PsMcpServer/' . $file . (isset($onDisk[$file]) ? ' differs from the tools' : ' is missing');
        }
    }
    foreach (array_diff_key($onDisk, $files) as $file => $source) {
        $stale[] = 'src/PsMcpServer/' . $file . ' names no group of tools any more';
    }
    if ($stale !== []) {
        foreach ($stale as $line) {
            echo '::error title=Tools for the official MCP server::' . $line . ': run php dev/ps-mcp-server.php <shop> and commit what it writes', "\n";
        }
        exit(1);
    }
    echo 'The official MCP server reads ' . array_sum(array_map('count', $groups)) . ' tools of this module, in ' . count($files) . " classes, up to date.\n";
    exit(0);
}

foreach (array_diff_key($onDisk, $files) as $file => $source) {
    unlink($folder . '/' . $file);
}
foreach ($files as $file => $source) {
    file_put_contents($folder . '/' . $file, $source);
}
echo 'Wrote ' . count($files) . ' classes, ' . array_sum(array_map('count', $groups)) . " tools, in src/PsMcpServer.\n";

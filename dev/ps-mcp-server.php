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
 * Writes src/PsMcpServer/CompactTools.php: this module's tools as the official
 * MCP server of PrestaShop (ps_mcp_server) reads them, one method marked
 * #[PsMcpTool] per tool.
 *
 * That server only knows a tool by a method it finds in a module's src/
 * folder, with its name, description and schema written in attributes, and
 * keeps what it found. It is given the tools of compact mode, whatever the
 * shop's setting: the pinned tools, the search and the two runners
 * (SomcpCompact::offered()), always the same few, so what it keeps never goes
 * stale when a tool is added or switched off. Each method is written from
 * what compact mode lists and only hands its arguments to
 * SomcpPsMcpServer::call(). The file is an output, like the XLF catalogues:
 * never edited by hand, written again when one of these tools changes, and
 * checked by the CI.
 *
 * The tools are read from the module installed in a shop, so the shop must
 * run the code of this checkout. Their texts are taken in English, the
 * language of their source.
 *
 * Usage: php dev/ps-mcp-server.php <prestashop root> [--check]
 * Without --check, writes the file. With it, writes nothing and exits 1 when
 * the file differs from what compact mode lists.
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/ps-mcp-server.php <prestashop root> [--check]\n");
    exit(2);
}
$check = in_array('--check', $argv, true);
$file = dirname(__DIR__) . '/src/PsMcpServer/CompactTools.php';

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

/** The method of a tool: somcp_run_read_tool is runReadTool. */
function somcpMethod(string $tool): string
{
    return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', substr($tool, strlen('somcp_'))))));
}

$methods = [];
foreach (SomcpCompact::offered() as $described) {
    $name = (string) $described['name'];
    $schema = $described['inputSchema'];
    // That server decodes a call into PHP arrays, where an empty object is an
    // empty list, then checks it against this schema: a tool run with
    // "arguments": {} would be refused before it reached the runner. A
    // free-form object loses its type here; the runner still refuses anything
    // but an object.
    foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $property => $definition) {
        if (is_array($definition) && ($definition['type'] ?? null) === 'object' && !isset($definition['properties'])) {
            unset($schema['properties'][$property]['type']);
        }
    }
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
        . "        meta: ['category' => 'somcp']\n"
        . '    )]' . "\n"
        . '    #[PsMcpSchema(definition: ' . somcpExport($schema, '    ') . ')]' . "\n"
        . '    public function ' . somcpMethod($name) . '(' . $parameters . '): string' . "\n"
        . "    {\n"
        . '        return $this->call(' . var_export($name, true) . ', ' . $passed . ");\n"
        . "    }\n";
}

$source = (string) preg_replace('/^(.*?\*\/\n).*$/s', '$1', (string) file_get_contents(__FILE__))
    . "declare(strict_types=1);\n\n"
    . "namespace Novalo\\Somcp\\PsMcpServer;\n\n"
    . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpSchema;\n"
    . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpTool;\n"
    . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpToolAnnotations;\n\n"
    . "if (!defined('_PS_VERSION_')) {\n    exit;\n}\n\n"
    . "/*\n"
    . " * The tools of compact mode, for the official MCP server (see Tools).\n"
    . " *\n"
    . " * Written by dev/ps-mcp-server.php from what compact mode lists: never\n"
    . " * edited by hand, written again when one of these tools changes.\n"
    . " */\n"
    . "final class CompactTools extends Tools\n"
    . "{\n"
    . implode("\n", $methods)
    . "}\n";

if ($check) {
    if (!is_file($file) || (string) file_get_contents($file) !== $source) {
        echo '::error title=Tools for the official MCP server::src/PsMcpServer/CompactTools.php ', is_file($file) ? 'differs from what compact mode lists' : 'is missing', ': run php dev/ps-mcp-server.php <shop> and commit what it writes', "\n";
        exit(1);
    }
    echo 'The official MCP server reads the ' . count($methods) . " tools of compact mode, up to date.\n";
    exit(0);
}

file_put_contents($file, $source);
echo 'Wrote ' . count($methods) . " tools in src/PsMcpServer/CompactTools.php.\n";

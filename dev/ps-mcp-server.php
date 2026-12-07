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
 * Writes src/PsMcpServer/CompactTools.php and Prompts.php: this module's
 * tools and guides as the official MCP server of PrestaShop (ps_mcp_server)
 * reads them, one method marked #[PsMcpTool] per tool and #[PsMcpPrompt] per
 * guide.
 *
 * That server only knows a tool or a guide by a method it finds in a module's
 * src/ folder, with its name, description and schema or arguments written in
 * attributes and doc comments, and keeps what it found. It is given the tools
 * of compact mode, whatever the shop's setting: the pinned tools, the search
 * and the three runners (SomcpCompact::offered()), always the same few, so what
 * it keeps never goes stale when a tool is added or switched off; and this
 * module's own guides, those of prompts/. Each method only hands its
 * arguments to SomcpPsMcpServer::call() or prompt(). The files are outputs,
 * like the XLF catalogues: never edited by hand, written again when one of
 * these tools or a guide changes, and checked by the CI.
 *
 * The tools and guides are read from the module installed in a shop, so the
 * shop must run the code of this checkout. Their texts are taken in English,
 * the language of their source.
 *
 * Usage: php dev/ps-mcp-server.php <prestashop root> [--check]
 * Without --check, writes the files. With it, writes nothing and exits 1 when
 * a file differs from what compact mode and prompts/ hold.
 */

$psRoot = realpath($argv[1] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php')) {
    fwrite(STDERR, "Usage: php dev/ps-mcp-server.php <prestashop root> [--check]\n");
    exit(2);
}
$check = in_array('--check', $argv, true);
$folder = dirname(__DIR__) . '/src/PsMcpServer/';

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

/** The method of a tool or a guide: somcp_run_read_tool is runReadTool, somcp-order-lookup orderLookup. */
function somcpMethod(string $name): string
{
    return lcfirst(str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', substr($name, strlen('somcp_'))))));
}

/** A text as a line of a doc comment, which it must not close. */
function somcpDocLine(string $text): string
{
    $text = trim((string) preg_replace('/\s+/', ' ', $text));
    if (strpos($text, '*/') !== false) {
        throw new RuntimeException('A doc comment cannot hold */: ' . $text);
    }

    return $text;
}

/** The file of a class of src/PsMcpServer/, from its comment and its methods. */
function somcpClass(string $class, string $use, string $comment, array $methods): string
{
    return (string) preg_replace('/^(.*?\*\/\n).*$/s', '$1', (string) file_get_contents(__FILE__))
        . "declare(strict_types=1);\n\n"
        . "namespace Novalo\\Somcp\\PsMcpServer;\n\n"
        . $use . "\n"
        . "if (!defined('_PS_VERSION_')) {\n    exit;\n}\n\n"
        . "/*\n"
        . $comment
        . " */\n"
        . 'final class ' . $class . " extends Tools\n"
        . "{\n"
        . implode("\n", $methods)
        . "}\n";
}

$methods = [];
// Every tool and guide written, to find a line of PAGE_LINES nothing reads.
$lined = [];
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
    // That server shows a tool's description on its page, under the title,
    // to a merchant: one line that says what the tool is for. The first
    // sentence when it fits, with the rest in the description of the input,
    // which the assistant reads with the parameters and the page does not
    // show; otherwise the line SomcpPsMcpServer gives, and the whole
    // description goes with the input.
    $whole = (string) $described['description'];
    $description = $whole;
    $rest = '';
    if (preg_match('/^(.+?[.!?])\s+(?=[A-Z])(.+)$/s', $whole, $sentences) === 1) {
        $description = $sentences[1];
        $rest = $sentences[2];
    }
    $line = SomcpPsMcpServer::pageLine($name, $description);
    if ($line !== $description) {
        $rest = $whole;
    }
    $description = $line;
    $lined[] = $name;
    if (strlen($description) > SomcpPsMcpServer::PAGE_LINE_MAX) {
        fwrite(STDERR, $name . ': ' . strlen($description) . ' characters on the page of that server, for ' . SomcpPsMcpServer::PAGE_LINE_MAX . " at most. Give it a line in SomcpPsMcpServer::PAGE_LINES.\n");
        exit(2);
    }
    if ($rest !== '') {
        $schema['description'] = trim($rest . ' ' . (string) ($schema['description'] ?? ''));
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
        . '        description: ' . var_export($description, true) . ",\n"
        . '        annotations: new PsMcpToolAnnotations(' . implode(', ', $hints) . "),\n"
        // One block on that server's page, under the name of the mode that
        // gives these seven tools. Written as every text here is, in English.
        . "        meta: ['category' => 'Compact mode']\n"
        . '    )]' . "\n"
        . '    #[PsMcpSchema(definition: ' . somcpExport($schema, '    ') . ')]' . "\n"
        . '    public function ' . somcpMethod($name) . '(' . $parameters . '): string' . "\n"
        . "    {\n"
        . '        return $this->call(' . var_export($name, true) . ', ' . $passed . ");\n"
        . "    }\n";
}

$files = [];
$files['CompactTools.php'] = somcpClass(
    'CompactTools',
    "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpSchema;\n"
        . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpTool;\n"
        . "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpToolAnnotations;\n",
    " * The tools of compact mode, for the official MCP server (see Tools).\n"
        . " *\n"
        . " * Written by dev/ps-mcp-server.php from what compact mode lists: never\n"
        . " * edited by hand, written again when one of these tools changes.\n",
    $methods
);

// This module's own guides, those of prompts/: another module's guide is
// that module's to declare.
$guides = [];
foreach (SomcpPromptRegistry::getInstance()->all() as $name => $prompt) {
    if (!is_file(dirname(__DIR__) . '/prompts/' . $name . '/prompt.json')) {
        continue;
    }
    $described = $prompt->describe();
    $arguments = is_array($described['arguments'] ?? null) ? $described['arguments'] : [];
    // That server reads a required argument from a parameter without a
    // default, which PHP wants before the others.
    usort($arguments, static function (array $a, array $b): int {
        return (int) $b['required'] <=> (int) $a['required'];
    });

    $doc = [];
    $parameters = [];
    $passed = [];
    foreach ($arguments as $argument) {
        $property = (string) $argument['name'];
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $property) || $property === 'this') {
            fwrite(STDERR, $name . ': the argument ' . $property . " cannot be a PHP parameter.\n");
            exit(2);
        }
        // Its description is what that server reads from the doc comment.
        $doc[] = '     * @param string' . ($argument['required'] ? '' : '|null') . ' $' . $property . ' ' . somcpDocLine((string) $argument['description']);
        $parameters[] = ($argument['required'] ? 'string $' : '?string $') . $property . ($argument['required'] ? '' : ' = null');
        $passed[] = '            ' . var_export($property, true) . ' => $' . $property . ",\n";
    }

    $method = somcpMethod((string) $name);
    if (!preg_match('/^[a-z][A-Za-z0-9]*$/', $method) || in_array(strtolower($method), ['call', 'prompt', 'boot'], true)) {
        fwrite(STDERR, $name . ' cannot be the name of a method.' . "\n");
        exit(2);
    }

    // The page of that server shows it to a merchant, under the title: the
    // description when it fits, otherwise the line SomcpPsMcpServer gives.
    $line = SomcpPsMcpServer::pageLine((string) $name, html_entity_decode((string) $described['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $lined[] = (string) $name;
    if (strlen($line) > SomcpPsMcpServer::PAGE_LINE_MAX) {
        fwrite(STDERR, $name . ': ' . strlen($line) . ' characters on the page of that server, for ' . SomcpPsMcpServer::PAGE_LINE_MAX . " at most. Give it a line in SomcpPsMcpServer::PAGE_LINES.\n");
        exit(2);
    }

    $guides[] = ($doc === [] ? '' : "    /**\n" . implode("\n", $doc) . "\n     */\n")
        . '    #[PsMcpPrompt(' . "\n"
        // That server puts the module's name in front: somcp-order-lookup
        // there, as on this module's endpoint.
        . '        name: ' . var_export(substr((string) $name, strlen('somcp-')), true) . ",\n"
        . '        title: ' . var_export(html_entity_decode((string) $described['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true) . ",\n"
        . '        description: ' . var_export($line, true) . ",\n"
        . "        meta: ['category' => 'somcp']\n"
        . '    )]' . "\n"
        . '    public function ' . $method . '(' . implode(', ', $parameters) . '): array' . "\n"
        . "    {\n"
        . '        return $this->prompt(' . var_export((string) $name, true) . ', '
        . ($passed === [] ? '[]' : "[\n" . implode('', $passed) . '        ]') . ");\n"
        . "    }\n";
}

$files['Prompts.php'] = somcpClass(
    'Prompts',
    "use PrestaShop\\Module\\PsMcpServer\\Server\\Attributes\\PsMcpPrompt;\n",
    " * This module's prompts, for the official MCP server (see Tools).\n"
        . " *\n"
        . " * Written by dev/ps-mcp-server.php from prompts/: never edited by hand,\n"
        . " * written again when a prompt is added or its title, description or\n"
        . " * arguments change.\n",
    $guides
);

// A line kept for a tool or a guide that is gone would stay there for good.
$unread = array_diff(SomcpPsMcpServer::pageLined(), $lined);
if ($unread !== []) {
    fwrite(STDERR, 'SomcpPsMcpServer::PAGE_LINES holds a line nothing reads: ' . implode(', ', $unread) . ".\n");
    exit(2);
}

if ($check) {
    $stale = false;
    foreach ($files as $name => $source) {
        $path = $folder . $name;
        if (!is_file($path) || (string) file_get_contents($path) !== $source) {
            echo '::error title=Tools for the official MCP server::src/PsMcpServer/', $name, ' ', is_file($path) ? 'differs from what compact mode and prompts/ hold' : 'is missing', ': run php dev/ps-mcp-server.php <shop> and commit what it writes', "\n";
            $stale = true;
        }
    }
    if ($stale) {
        exit(1);
    }
    echo 'The official MCP server reads the ' . count($methods) . ' tools of compact mode and the ' . count($guides) . " prompts, up to date.\n";
    exit(0);
}

foreach ($files as $name => $source) {
    file_put_contents($folder . $name, $source);
}
echo 'Wrote ' . count($methods) . ' tools in src/PsMcpServer/CompactTools.php and ' . count($guides) . " prompts in src/PsMcpServer/Prompts.php.\n";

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
 * No call into the core that needs the back office's container without it.
 *
 * The MCP endpoint is a front controller: PrestaShop boots no kernel there,
 * and SymfonyContainer::getInstance() answers null. Some methods of the
 * core's own classes read a service from it without checking - installing a
 * language pack does, in nine places - and end on "Call to a member function
 * get() on null" at the merchant's, never in the back office where the
 * method was written. A tool that calls one must do it inside
 * SomcpBackOffice::asBackOffice(), which boots that kernel for the action.
 *
 * Nothing is listed by hand: the methods are read from the sources of the
 * PrestaShop given, so the check follows each version on its own. A method
 * counts when it reads the container itself, or calls a method of its own
 * class that does.
 *
 * Usage: php .github/scripts/check-backoffice.php <module root> <prestashop root>
 * Exit code 0 when every such call is inside asBackOffice(), 1 otherwise.
 */

$module = realpath($argv[1] ?? '');
$psRoot = realpath($argv[2] ?? '');
if ($module === false || $psRoot === false || !is_dir($psRoot . '/classes')) {
    fwrite(STDERR, "Usage: php .github/scripts/check-backoffice.php <module root> <prestashop root>\n");
    exit(1);
}

/**
 * The methods of the classes a file declares, each with the tokens of its body.
 *
 * @return array<string, array<string, array<int, array{0: int, 1: string, 2: int}|string>>> class => method => tokens
 */
function methodsOf(string $file): array
{
    $tokens = token_get_all((string) file_get_contents($file));
    $classes = [];
    $class = '';
    $count = count($tokens);
    for ($i = 0; $i < $count; ++$i) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            continue;
        }
        if (in_array($token[0], [T_CLASS, T_TRAIT], true)) {
            // "Foo::class" is the constant, not a declaration.
            $before = $tokens[$i - 1] ?? '';
            if (is_array($before) && $before[0] === T_DOUBLE_COLON) {
                continue;
            }
            for ($j = $i + 1; $j < $count; ++$j) {
                if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                    $class = $tokens[$j][1];
                    break;
                }
                if ($tokens[$j] === '{') {
                    break;
                }
            }
            continue;
        }
        if ($token[0] !== T_FUNCTION || $class === '') {
            continue;
        }
        $name = '';
        for ($j = $i + 1; $j < $count; ++$j) {
            if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                $name = $tokens[$j][1];
                break;
            }
            if ($tokens[$j] === '(') {
                break;
            }
        }
        if ($name === '') {
            continue;
        }
        // The body runs from the first brace after the signature to its match;
        // an abstract method has none.
        $depth = 0;
        $body = [];
        for ($j = $j + 1; $j < $count; ++$j) {
            $inner = $tokens[$j];
            if ($depth === 0 && $inner === ';') {
                break;
            }
            if ($inner === '{' || (is_array($inner) && in_array($inner[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                ++$depth;
            } elseif ($inner === '}') {
                if (--$depth === 0) {
                    break;
                }
            }
            if ($depth > 0) {
                $body[] = $inner;
            }
        }
        $classes[$class][$name] = $body;
        $i = $j;
    }

    return $classes;
}

/** The significant tokens of a body, as text, with the line of each. */
function flat(array $body): array
{
    $out = [];
    $line = 0;
    foreach ($body as $token) {
        if (is_array($token)) {
            $line = $token[2];
            if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out[] = [$token[1], $line];
        } else {
            $out[] = [$token, $line];
        }
    }

    return $out;
}

/**
 * Whether the container read at this place is checked before it is used.
 *
 * Much of the core does check: Hook::exec() and Tools::clearSf2Cache() fall
 * back on something else when there is no kernel, and work from the MCP
 * endpoint. Only a use nothing protects ends on "get() on null": the service
 * taken straight from the call, or from a variable the method never compares
 * to null.
 *
 * @param array<int, array{0: string, 1: int}> $tokens the body of the method
 * @param int $at the place of SymfonyContainer in it
 */
function guarded(array $tokens, int $at): bool
{
    // SymfonyContainer :: getInstance ( ) -> get(...)
    if (($tokens[$at + 5][0] ?? '') === '->') {
        return false;
    }
    $variable = $tokens[$at - 2][0] ?? '';
    if (($tokens[$at - 1][0] ?? '') !== '=' || ($variable[0] ?? '') !== '$') {
        // Given to something else, or returned: not used here.
        return true;
    }
    $count = count($tokens);
    for ($i = 0; $i < $count; ++$i) {
        if ($tokens[$i][0] !== $variable) {
            continue;
        }
        $before = $tokens[$i - 1][0] ?? '';
        $before2 = $tokens[$i - 2][0] ?? '';
        $after = $tokens[$i + 1][0] ?? '';
        $after2 = $tokens[$i + 2][0] ?? '';
        $compared = ['===', '!==', '==', '!='];
        if ((in_array($after, $compared, true) && strtolower($after2) === 'null')
            || (in_array($before, $compared, true) && strtolower($before2) === 'null')
            || $before === '!' || $after === 'instanceof' || $after === '?' || $after === '&&' || $after === '||'
            || (in_array(strtolower($before2), ['isset', 'is_null', 'empty', 'is_object'], true) && $before === '(')
            || (in_array(strtolower($before2), ['if', 'elseif'], true) && $before === '(' && $after === ')')) {
            return true;
        }
    }

    return false;
}

// 1. The methods of the core that need the container.
$needs = [];
$calls = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($psRoot . '/classes', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    foreach (methodsOf($file->getPathname()) as $class => $methods) {
        // FooCore is the class a shop reaches as Foo.
        $public = preg_replace('/Core$/', '', $class);
        foreach ($methods as $method => $body) {
            $tokens = flat($body);
            foreach ($tokens as $k => [$text]) {
                $next = $tokens[$k + 1][0] ?? '';
                $after = $tokens[$k + 2][0] ?? '';
                if ($text === 'SymfonyContainer' && $next === '::' && $after === 'getInstance'
                    && !guarded($tokens, $k)) {
                    $needs[$public][$method] = true;
                }
                // The class names itself as often as it writes self or static.
                if (in_array($text, ['self', 'static', '$this', $class, $public], true) && in_array($next, ['::', '->'], true)
                    && ($tokens[$k + 3][0] ?? '') === '(') {
                    $calls[$public][$method][$after] = true;
                }
            }
        }
    }
}
do {
    $grown = false;
    foreach ($calls as $class => $methods) {
        foreach ($methods as $method => $called) {
            if (isset($needs[$class][$method])) {
                continue;
            }
            foreach (array_keys($called) as $name) {
                if (isset($needs[$class][$name])) {
                    $needs[$class][$method] = true;
                    $grown = true;
                    break;
                }
            }
        }
    }
} while ($grown);

// 2. The calls of the module to one of them, outside asBackOffice().
$failures = [];
foreach (['tools', 'classes', 'controllers', 'src'] as $folder) {
    if (!is_dir($module . '/' . $folder)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $path = substr($file->getPathname(), strlen($module) + 1);
        foreach (methodsOf($file->getPathname()) as $methods) {
            foreach ($methods as $method => $body) {
                $tokens = flat($body);
                $text = implode(' ', array_column($tokens, 0));
                if (strpos($text, 'SomcpBackOffice :: asBackOffice') !== false) {
                    continue;
                }
                // The class of a variable built in this method: $x = new Foo(
                $types = [];
                foreach ($tokens as $k => [$word]) {
                    if ($word === 'new' && ($tokens[$k - 1][0] ?? '') === '=' && isset($tokens[$k - 2], $tokens[$k + 1])) {
                        $types[$tokens[$k - 2][0]] = ltrim($tokens[$k + 1][0], '\\');
                    }
                }
                foreach ($tokens as $k => [$word, $line]) {
                    $next = $tokens[$k + 1][0] ?? '';
                    $name = $tokens[$k + 2][0] ?? '';
                    if (($tokens[$k + 3][0] ?? '') !== '(') {
                        continue;
                    }
                    $class = '';
                    if ($next === '::') {
                        $class = ltrim($word, '\\');
                    } elseif ($next === '->' && isset($types[$word])) {
                        $class = $types[$word];
                    }
                    if ($class !== '' && isset($needs[$class][$name])) {
                        $failures[] = [$path, $line, $class . ($next === '::' ? '::' : '->') . $name . '()'];
                    }
                }
            }
        }
    }
}

$total = 0;
foreach ($needs as $methods) {
    $total += count($methods);
}
if ($failures === []) {
    echo $total . " methods of this PrestaShop need the back office's container: none is called outside asBackOffice().\n";
    exit(0);
}
foreach ($failures as [$path, $line, $call]) {
    $message = $call . ' needs the container of the back office, which the MCP endpoint does not have: call it inside '
        . 'SomcpBackOffice::asBackOffice()';
    echo $path . ':' . $line . ': ' . $message . "\n";
    if (getenv('GITHUB_ACTIONS') === 'true') {
        echo '::error file=' . $path . ',line=' . $line . '::' . $message . "\n";
    }
}
exit(1);

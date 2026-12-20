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
 * What a template of a child theme must pass before it is kept.
 *
 * A template that does not compile empties every page that draws it, and one
 * that prints a value as it is, calls an object or loads a script can do worse.
 * One check, for every tool that writes a template, so none of them accepts
 * what another refuses: the text is compiled in memory with the vocabulary the
 * templates of Classic and Hummingbird use, and whatever goes past it is taken
 * only as the parent theme writes it itself.
 *
 * Nothing is written, in the cache of Smarty either, and nothing is run: the
 * template is compiled, never drawn. A list drawn inside an e-mail is the one
 * exception, see SomcpThemeEmail::listProblems(): it is also drawn, on sample
 * lines, with fewer tags.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpThemeTemplate
{
    /**
     * @var array<int, string> the tags a template may use, the closing ones as Smarty names them: child and
     *                         parent are {$smarty.block.child} and {$smarty.block.parent}. render and
     *                         form_field draw the forms of the checkout and the account, which stay the parent's
     */
    private const TAGS = [
        'append', 'assign', 'block', 'blockclose', 'break', 'capture', 'captureclose', 'child', 'continue', 'else',
        'elseif', 'extends', 'foreach', 'foreachclose', 'foreachelse', 'function', 'functionclose', 'hook', 'if',
        'ifclose', 'include', 'l', 'literal', 'parent', 'strip', 'stripclose', 'url', 'widget',
    ];

    /** @var array<int, string> The functions of PrestaShop among TAGS, which the compiler has to know. */
    private const CORE_FUNCTIONS = ['hook', 'l', 'url', 'widget'];

    /** @var array<int, string> The tags of PrestaShop left out of TAGS, whatever a template declares. */
    private const LEFT_OUT = ['dateformat', 'form_field', 'render', 'widget_block'];

    /** @var array<int, string> The modifiers a template may use. */
    private const MODIFIERS = [
        'cat', 'classname', 'classnames', 'count', 'date', 'date_format', 'default', 'escape', 'implode', 'intval',
        'json_encode', 'lower', 'mt_rand', 'nl2br', 'regex_replace', 'replace', 'round', 'str_replace',
        'string_format', 'strip_tags', 'trim', 'truncate', 'unescape',
    ];

    /** @var array<int, string> The modifiers of MODIFIERS that are functions of PHP. */
    private const PHP_MODIFIERS = [
        'count', 'date', 'implode', 'intval', 'json_encode', 'mt_rand', 'nl2br', 'round', 'str_replace', 'strip_tags', 'trim',
    ];

    /**
     * @var array<int, string> the tags the templates of the storefront modules use besides TAGS: call is the one
     *                         Smarty compiles a function declared in the template to
     */
    private const MODULE_TAGS = ['call', 'for', 'forclose', 'forelse', 'ldelim', 'mailto', 'rdelim'];

    /** @var array<int, string> The modifiers they use besides MODIFIERS. */
    private const MODULE_MODIFIERS = ['capitalize', 'is_array', 'number_format', 'strpos', 'urlencode'];

    /** @var array<int, string> The modifiers of MODULE_MODIFIERS that are functions of PHP. */
    private const MODULE_PHP_MODIFIERS = ['is_array', 'number_format', 'strpos', 'urlencode'];

    /**
     * @var array<int, string> the tags a list drawn inside an e-mail may use, hook answering nothing when it is
     *                         checked. No file, no function, no block: it is drawn while an order is recorded
     */
    private const LIST_TAGS = [
        'assign', 'break', 'capture', 'captureclose', 'continue', 'else', 'elseif', 'foreach', 'foreachclose',
        'foreachelse', 'hook', 'if', 'ifclose', 'literal', 'strip', 'stripclose',
    ];

    /** @var array<int, string> The modifiers of PrestaShop, which write the classes of a page. */
    private const PAGE_MODIFIERS = ['classname', 'classnames'];

    /** @var array<int, string> The functions of PHP an expression may call. */
    private const PHP_FUNCTIONS = ['isset', 'empty', 'count', 'in_array', 'is_array', 'strpos', 'mt_rand'];

    /**
     * @var array<int, string> the ones the templates of the storefront modules call besides PHP_FUNCTIONS: the
     *                         contact form of PrestaShop 9.1.2 and later reads the first entry of a list
     */
    private const MODULE_PHP_FUNCTIONS = ['current'];

    /**
     * @var string a Smarty tag, as its lexer bounds one: a brace followed by a space opens nothing, and a quoted
     *             text may hold tags and backticks of its own. Possessive, so a long text costs one pass
     */
    private const TAG = '(?<tag>\{(?!\s)(?:(?&single)|(?&double)|(?&tag)|[^\'"{}]++)*+\})';

    /** @var string The parts of TAG, to write in front of a pattern that uses it. */
    private const PARTS = '(?(DEFINE)(?<single>\'(?:[^\'\\\\]++|\\\\.)*+\')'
        . '(?<double>"(?:[^"\\\\`{]++|\\\\.|`(?:(?&single)|[^`\'])*+`|(?&tag)|\{(?=\s))*+"))';

    /**
     * @var array<string, array<int, string>> the attributes a browser loads, or sends, something from, by element;
     *                                        * is any element. The href of a link is content: it is not one of them
     */
    private const LOADING = [
        '*' => ['src', 'srcset', 'poster', 'data', 'action', 'formaction', 'xlink:href'],
        'link' => ['href'],
        'image' => ['href'],
        'use' => ['href'],
    ];

    /** @var array<string, array<string, true>> The Smarty tags written in each folder read, by its path. */
    private static $parentTags = [];

    /**
     * Why a template cannot be kept: every problem at once, none when it may be.
     *
     * Each opens with "tpl: " and, where there is one, its line.
     *
     * A template of a storefront module may also do what the module does in
     * its own templates, and use the few tags those need. Never what another
     * module does: a value one prepares for printing is not prepared by
     * another.
     *
     * @param string $tpl the whole text
     * @param string $template its path under templates/, as catalog/product.tpl, or module:<module>/<path>
     * @param string $childDir the templates/ folder of the child, with its slash at the end
     * @param string $parentDir the one of its parent
     *
     * @return array<int, string>
     */
    public static function problems(string $tpl, string $template, string $childDir, string $parentDir): array
    {
        // Loaded here rather than at the top: the size and the names a
        // template may have are the tools', which are loaded after the classes.
        require_once __DIR__ . '/../tools/SomcpToolGetThemeTemplate.php';

        // Nothing below reads a text it cannot: these three end the check.
        if (strlen($tpl) > SomcpToolGetThemeTemplate::MAX_BYTES) {
            return ['tpl: ' . SomcpToolGetThemeTemplate::MAX_BYTES . ' bytes at most'];
        }
        if (!mb_check_encoding($tpl, 'UTF-8')) {
            return ['tpl: not a text in UTF-8'];
        }
        $php = strpos($tpl, '<?');
        if ($php !== false) {
            return ['tpl: ' . self::line($tpl, $php) . 'no <? in a template'];
        }

        $problems = self::compiled($tpl, $childDir, $parentDir, SomcpToolListThemeTemplates::ofModule($template) !== null);
        try {
            $problems = array_merge(
                $problems,
                self::tagProblems($tpl, $template, $childDir, $parentDir),
                self::htmlProblems($tpl, $template, $parentDir)
            );
        } catch (RangeException $e) {
            $problems[] = 'too intricate to be checked';
        }

        return array_map(static function (string $problem): string {
            return 'tpl: ' . $problem;
        }, array_values(array_unique($problems)));
    }

    /**
     * The templates of the child that include or extend one of its templates.
     *
     * A name written parent: is the parent's, so not this one, and a name
     * worked out cannot be told. A comment counts, as in problems().
     *
     * Either may be one of a storefront module, module:<module>/<path>.
     *
     * @param string $template its path under templates/
     * @param string $childDir the templates/ folder of the child, with its slash at the end
     * @param array<int, string> $templates the templates of the child, by path, the kept versions left out
     *
     * @return array<int, string>
     */
    public static function drawnBy(string $template, string $childDir, array $templates): array
    {
        $by = [];
        foreach ($templates as $path) {
            $file = SomcpToolListThemeTemplates::ofModule($path) === null ? $childDir . $path : self::moduleFile($path, self::modulesBeside($childDir));
            $text = $path !== $template && $file !== null && is_file($file) ? (string) file_get_contents($file) : '';
            if (strpos($text, $template) === false) {
                continue;
            }
            try {
                foreach (self::tags($text) as $tag) {
                    if (preg_match('/^\{(?:include|extends)\b/', $tag) === 1 && self::fileOf($tag) === $template) {
                        $by[] = $path;
                        break;
                    }
                }
            } catch (RangeException $e) {
                // Too intricate to be read, and the name is in it: better
                // told than a page left drawing a template that is gone.
                $by[] = $path;
            }
        }

        return $by;
    }

    /**
     * Every match of a pattern that follows the nesting of a text.
     *
     * PCRE gives up on a text too deep for it and answers as if nothing was
     * there: told apart here, so such a text is refused, not let through.
     *
     * @param string $pattern what follows PARTS, without its delimiters
     * @param string $flags
     * @param string $text
     *
     * @return array<int, array<int|string, array{0: string, 1: int}>>
     *
     * @throws RangeException
     */
    private static function matches(string $pattern, string $flags, string $text): array
    {
        $found = [];
        if (preg_match_all('/' . self::PARTS . $pattern . '/' . $flags, $text, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === false) {
            throw new RangeException((string) preg_last_error());
        }

        return $found;
    }

    /**
     * What the compiler of Smarty says of the text.
     *
     * @param string $tpl
     * @param string $childDir
     * @param string $parentDir
     * @param bool $ofModule whether the template is one of a storefront module
     *
     * @return array<int, string>
     */
    private static function compiled(string $tpl, string $childDir, string $parentDir, bool $ofModule): array
    {
        return self::told(static function () use ($tpl, $childDir, $parentDir, $ofModule): void {
            $smarty = self::smarty();
            // A module draws its menus and its trees with a function its
            // template declares for itself.
            $functions = self::templateFunctions($smarty, $childDir, $parentDir, $ofModule ? $tpl : '');
            // The two names PrestaShop adds to those Smarty knows a template by.
            // The compiler only asks whether they are known: the file named is
            // looked for in tagProblems().
            foreach (['module', 'parent'] as $resource) {
                $smarty->registerResource($resource, Smarty_Resource::load($smarty, 'file'));
            }
            // Stand-ins: only the names matter to the compiler, and nothing
            // it makes is run.
            $standIn = [self::class, 'standIn'];
            foreach (array_merge(self::CORE_FUNCTIONS, $functions) as $function) {
                $smarty->registerPlugin('function', $function, $standIn);
            }
            // The functions of PHP are registered as the core does, otherwise
            // Smarty writes a deprecation for each.
            $phpModifiers = array_merge(self::PHP_MODIFIERS, $ofModule ? self::MODULE_PHP_MODIFIERS : []);
            $phpFunctions = array_merge(self::PHP_FUNCTIONS, $ofModule ? self::MODULE_PHP_FUNCTIONS : []);
            foreach (array_unique(array_merge(self::PAGE_MODIFIERS, $phpModifiers, array_diff($phpFunctions, ['isset', 'empty']))) as $modifier) {
                $smarty->registerPlugin('modifier', $modifier, $standIn);
            }
            $policy = self::policy($smarty, array_merge(self::TAGS, $functions));
            if ($ofModule) {
                $policy->allowed_tags = array_merge($policy->allowed_tags, self::MODULE_TAGS);
                $policy->allowed_modifiers = array_merge($policy->allowed_modifiers, self::MODULE_MODIFIERS);
                $policy->php_modifiers = $phpModifiers;
                $policy->php_functions = $phpFunctions;
            }
            $smarty->enableSecurity($policy);

            // The page number _partials/pagination-seo.tpl reads is the one
            // value of the address taken: a plain variable to the compiler.
            self::compile($smarty, (string) preg_replace('/\$smarty\.get\.page\b/', '\$somcp_page', $tpl));
        }, [$childDir, $parentDir]);
    }

    /**
     * What the compiler of Smarty says of a list drawn inside an e-mail: the
     * same compiler and the same policy, with LIST_TAGS alone.
     *
     * @param string $tpl
     *
     * @return array<int, string>
     */
    public static function listCompiled(string $tpl): array
    {
        return array_map(static function (string $problem): string {
            return (string) preg_replace("/tag '(\w+)' .*$/s", '{$1} is not used in a list of an e-mail', $problem);
        }, self::told(static function () use ($tpl): void {
            self::compile(self::listSmarty(), $tpl);
        }));
    }

    /**
     * A list drawn inside an e-mail, drawn on lines given. Only for a text
     * listCompiled() has nothing to say of.
     *
     * Any warning of PHP is thrown, as a key a line has not: it is how a list
     * that would stop, or print nothing, is told from one that draws.
     *
     * @param string $tpl
     * @param array<int, array<string, mixed>> $lines the value of $list
     *
     * @return string
     *
     * @throws Throwable
     */
    public static function drawList(string $tpl, array $lines): string
    {
        // A shop in production reports no warning, and would let one pass.
        $level = error_reporting(E_ALL);
        try {
            return self::compiling(static function () use ($tpl, $lines): string {
                $smarty = self::listSmarty();
                $smarty->assign('list', $lines);

                // eval: is compiled in memory, where string: writes a file.
                return (string) $smarty->fetch('eval:' . $tpl);
            }, static function (int $number, string $message): bool {
                // What Smarty silences with @ is its own.
                if ((error_reporting() & $number) === 0 || in_array($number, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
                    return true;
                }
                throw new ErrorException($message, 0, $number);
            });
        } finally {
            error_reporting($level);
        }
    }

    /**
     * The Smarty a list is compiled and drawn with: the functions of PHP are
     * the real ones, hook answers nothing. The two modifiers that write the
     * classes of a page are left out, an e-mail has none.
     *
     * @return Smarty
     */
    private static function listSmarty(): Smarty
    {
        $smarty = self::smarty();
        $smarty->registerPlugin('function', 'hook', [self::class, 'standIn']);
        foreach (array_unique(array_merge(self::PHP_MODIFIERS, array_diff(self::PHP_FUNCTIONS, ['isset', 'empty']))) as $modifier) {
            // One the server disabled stays unknown: a list that uses it is
            // refused, as it would stop.
            if (is_callable($modifier)) {
                $smarty->registerPlugin('modifier', $modifier, $modifier);
            }
        }
        $policy = self::policy($smarty, self::LIST_TAGS);
        $policy->allowed_modifiers = array_values(array_diff(self::MODIFIERS, self::PAGE_MODIFIERS));
        $smarty->enableSecurity($policy);

        return $smarty;
    }

    /**
     * A Smarty of its own: the one of the shop is not set up the same way in
     * the back office and on the storefront, and a policy set on it would
     * stay for the pages drawn after.
     *
     * @return Smarty
     */
    private static function smarty(): Smarty
    {
        $smarty = new Smarty();
        $smarty->escape_html = true;

        return $smarty;
    }

    /**
     * Compiles a text in memory, and keeps nothing of it.
     *
     * @param Smarty $smarty
     * @param string $tpl
     *
     * @return void
     *
     * @throws Throwable
     */
    private static function compile(Smarty $smarty, string $tpl): void
    {
        $source = $smarty->createTemplate('string:' . $tpl);
        $source->loadCompiler();
        $source->compiler->compileTemplate($source);
    }

    /**
     * Runs what compiles a text, with a compiler that remembers no tag.
     *
     * @param callable(): mixed $work
     * @param callable(int, string): bool $onError what a message of PHP becomes
     *
     * @return mixed what $work answers
     *
     * @throws Throwable
     */
    private static function compiling(callable $work, callable $onError)
    {
        set_error_handler($onError);
        // The compiler asks the policy about a tag once, then keeps its object
        // for every Smarty of the request: a tag the shop compiled before this
        // call would be taken whatever the policy says.
        $kept = Smarty_Internal_TemplateCompilerBase::$_tag_objects;
        Smarty_Internal_TemplateCompilerBase::$_tag_objects = [];
        try {
            return $work();
        } finally {
            Smarty_Internal_TemplateCompilerBase::$_tag_objects = $kept;
            restore_error_handler();
        }
    }

    /**
     * What stops the compiler, as a problem with its line, none when nothing
     * does.
     *
     * @param callable(): void $work what compiles the text
     * @param array<int, string> $hidden the folders taken out of the reason, besides the one of the shop
     *
     * @return array<int, string>
     */
    private static function told(callable $work, array $hidden = []): array
    {
        if (!class_exists('Smarty') || !class_exists('Smarty_Security')) {
            return ['this shop cannot check a template'];
        }

        try {
            // Smarty 4.6 writes a deprecation for a class not registered, and a
            // class registered is out of the reach of the policy; an older one
            // is not written for the PHP of the shop. Neither is about the text.
            self::compiling($work, static function (int $number): bool {
                return in_array($number, [E_USER_DEPRECATED, E_DEPRECATED], true);
            });
        } catch (SmartyCompilerException $e) {
            $reason = is_string($e->desc) ? $e->desc : '';
            if ($reason === '') {
                // Smarty quotes the line of the template before this part.
                $at = strrpos($e->getMessage(), ' - Unexpected ');
                $reason = $at === false ? 'it does not compile' : substr($e->getMessage(), $at + 3);
            }

            return ['line ' . (int) $e->getLine() . ' - ' . self::short($reason)];
        } catch (SmartyException $e) {
            return [self::short(str_replace(array_merge($hidden, [_PS_ROOT_DIR_]), '', $e->getMessage()))];
        } catch (Throwable $e) {
            return ['it does not compile'];
        }

        return [];
    }

    /**
     * Stands for a function or a modifier the compiler only has to know of.
     *
     * @return string
     */
    public static function standIn(): string
    {
        return '';
    }

    /**
     * What a template may use. An instance of Smarty's own class rather than
     * one of ours: a class extending it could not be loaded on a shop whose
     * Smarty no longer has it.
     *
     * @param Smarty $smarty
     * @param array<int, string> $tags those taken, the template functions of the theme among them
     *
     * @return Smarty_Security
     */
    private static function policy(Smarty $smarty, array $tags): Smarty_Security
    {
        $policy = new Smarty_Security($smarty);
        $policy->allowed_tags = $tags;
        $policy->allowed_modifiers = self::MODIFIERS;
        $policy->php_functions = self::PHP_FUNCTIONS;
        $policy->php_modifiers = self::PHP_MODIFIERS;
        // Classic reads its constant EXTENSIONS_SUPPORTED. Null is none, where
        // an empty list would be all.
        $policy->static_classes = ['ImageManager'];
        self::none($policy, ['trusted_static_methods', 'trusted_static_properties', 'streams']);
        $policy->allow_super_globals = false;
        $policy->allow_constants = false;
        $policy->disabled_special_smarty_vars = ['template_object', 'version', 'config', 'ldelim'];

        return $policy;
    }

    /**
     * Sets to null what Smarty reads as "none" and declares as a list.
     *
     * @param Smarty_Security $policy
     * @param array<int, string> $properties
     *
     * @return void
     */
    private static function none(Smarty_Security $policy, array $properties): void
    {
        foreach ($properties as $property) {
            $policy->{$property} = null;
        }
    }

    /**
     * The template functions the theme declares for all its templates, as
     * renderLogo, and those a text declares for itself. One named after a
     * function of Smarty or of PrestaShop is left out: it would allow the tag
     * of that name everywhere.
     *
     * @param Smarty $smarty
     * @param string $childDir
     * @param string $parentDir
     * @param string $own the text whose functions are taken too, empty for none
     *
     * @return array<int, string>
     */
    private static function templateFunctions(Smarty $smarty, string $childDir, string $parentDir, string $own): array
    {
        $names = [];
        $texts = [$own];
        foreach ([$childDir, $parentDir] as $dir) {
            $file = $dir . '_partials/helpers.tpl';
            $texts[] = is_file($file) ? (string) file_get_contents($file) : '';
        }
        foreach ($texts as $text) {
            preg_match_all('/\{function\s+(?:name\s*=\s*)?["\']?(\w+)/', $text, $found);
            $names = array_merge($names, $found[1]);
        }

        return array_values(array_filter(array_unique($names), static function (string $name) use ($smarty): bool {
            if (in_array(strtolower($name), self::LEFT_OUT, true) || class_exists('Smarty_Internal_Compile_' . ucfirst($name))) {
                return false;
            }
            foreach (['function', 'block', 'compiler'] as $type) {
                if ($smarty->loadPlugin('smarty_' . $type . '_' . $name)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * The tags the compiler takes and a template may only use as its parent
     * does: a call on an object, a value printed without escaping, a file
     * whose name is worked out, and a file that does not exist. In a template
     * of a module, "as its parent does" is as the parent theme or the module
     * does, and {mailto}, which prints what it is given without escaping it,
     * is held to the same.
     *
     * A comment is read like the rest: what looks like one to a pattern may
     * not be one to Smarty.
     *
     * @param string $tpl
     * @param string $template
     * @param string $childDir
     * @param string $parentDir
     *
     * @return array<int, string>
     */
    private static function tagProblems(string $tpl, string $template, string $childDir, string $parentDir): array
    {
        $problems = [];
        $tags = self::tags($tpl);
        $ofModule = SomcpToolListThemeTemplates::ofModule($template) !== null;
        $asWritten = $ofModule ? 'as the parent theme or the module writes it' : 'as the parent theme writes it';

        // (?<!-) so that the end of an HTML comment is not a call.
        preg_match_all('/(?<!-)->|\bnofilter\b/i', $tpl, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[0] as [$text, $at]) {
            $taken = false;
            foreach ($tags as $start => $tag) {
                if ($start > $at) {
                    break;
                }
                if ($start + strlen($tag) > $at && (self::ofParent($tag, $template, $parentDir)
                    || ($text !== '->' && preg_match('/^\{\s*\$smarty\.capture\.\w+\s+nofilter\s*\}$/', $tag) === 1))) {
                    $taken = true;
                    break;
                }
            }
            if (!$taken) {
                $problems[] = self::line($tpl, $at) . ($text === '->'
                    ? 'a call on an object (->) is only taken '
                    : 'nofilter is only taken ') . $asWritten;
            }
        }

        preg_match_all('/\{(include|extends)\b/', $tpl, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($found as [[, $at], [$kind]]) {
            $tag = $tags[$at] ?? '';
            $name = self::fileOf($tag);
            if ($name === null) {
                if ($tag === '' || !self::ofParent($tag, $template, $parentDir)) {
                    $problems[] = self::line($tpl, $at) . '{' . $kind . '}: the name of a template between quotes, or ' . $asWritten;
                }
            } elseif ($kind === 'extends' && $name === $template) {
                $problems[] = self::line($tpl, $at) . $name . ' cannot extend itself - '
                    . ($ofModule ? 'a template of a module is written whole' : 'the one of the parent is parent:' . $name);
            } elseif (!self::exists($name, $childDir, $parentDir) && !self::ofParent($tag, $template, $parentDir)) {
                $problems[] = self::line($tpl, $at) . 'no template ' . self::short($name)
                    . (strpos($name, 'module:') === 0 ? ' in the theme, its parent nor the module' : ' in the theme nor its parent');
            }
        }

        // Quoted texts alone, none that could close the link it is put in,
        // and never extra, which is written in the link as it is.
        $plain = '(?:"[^"$`{}<>\']*"|\'[^\'$`{}<>"]*\')';
        foreach ($tags as $at => $tag) {
            if (preg_match('/^\{mailto\b/', $tag) === 1 && !self::ofParent($tag, $template, $parentDir)
                && preg_match('/^\{mailto(?:\s+(?!extra\b)\w+\s*=\s*' . $plain . ')+\s*\}$/', $tag) !== 1) {
                $problems[] = self::line($tpl, $at) . '{mailto}: its values between quotes, without extra, or ' . $asWritten;
            }
        }

        return $problems;
    }

    /**
     * Every Smarty tag of a text by the place it starts at, the tags inside
     * another one included. Public: the check of a list inside an e-mail
     * compares its tags too.
     *
     * @param string $text
     *
     * @return array<int, string>
     *
     * @throws RangeException on a text too intricate to be read
     */
    public static function tags(string $text): array
    {
        $tags = [];
        foreach (self::matches('(?=' . self::TAG . ')', 's', $text) as $match) {
            $tags[$match['tag'][1]] = $match['tag'][0];
        }

        return $tags;
    }

    /**
     * Whether a template of the parent holds this very tag, the spaces around
     * what it says apart. For a template of a module, also whether one of the
     * module does, in the parent theme or in the module itself.
     *
     * @param string $tag
     * @param string $template
     * @param string $parentDir
     *
     * @return bool
     */
    private static function ofParent(string $tag, string $template, string $parentDir): bool
    {
        $inside = self::inside($tag);
        if (!isset(self::$parentTags[$parentDir])) {
            $files = [];
            if (is_dir($parentDir)) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($parentDir, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file->isFile() && $file->getExtension() === 'tpl') {
                        $files[] = $file->getPathname();
                    }
                }
            }
            self::$parentTags[$parentDir] = self::insides($files);
        }
        if (isset(self::$parentTags[$parentDir][$inside])) {
            return true;
        }
        $module = SomcpToolListThemeTemplates::ofModule($template)['module'] ?? null;
        if ($module === null) {
            return false;
        }
        // Kept by module: what one writes is never taken in another.
        $key = self::modulesBeside($parentDir) . $module;
        if (!isset(self::$parentTags[$key])) {
            self::$parentTags[$key] = self::insides(array_merge(
                array_values(SomcpToolListThemeTemplates::moduleFiles($template, self::modulesBeside($parentDir))),
                array_values(SomcpToolListThemeTemplates::moduleFiles($template, self::modulesOfShop(), true))
            ));
        }

        return isset(self::$parentTags[$key][$inside]);
    }

    /**
     * What every Smarty tag of some files says, as inside() gives it.
     *
     * @param array<int, string> $files
     *
     * @return array<string, true>
     */
    private static function insides(array $files): array
    {
        $known = [];
        foreach ($files as $file) {
            foreach (self::tags((string) file_get_contents($file)) as $found) {
                $known[self::inside($found)] = true;
            }
        }

        return $known;
    }

    /**
     * The modules/ folder of a theme, beside its templates/.
     *
     * @param string $templatesDir with its slash at the end
     *
     * @return string
     */
    private static function modulesBeside(string $templatesDir): string
    {
        return dirname($templatesDir) . '/modules/';
    }

    /**
     * The folder of the modules of the shop, with its slash at the end.
     *
     * @return string
     */
    private static function modulesOfShop(): string
    {
        return rtrim((string) _PS_MODULE_DIR_, '/') . '/';
    }

    /**
     * The file of a template named module:<module>/<path> under one modules/
     * folder, as found on the disk, or null.
     *
     * @param string $template
     * @param string $modulesDir
     * @param bool $ofShop as SomcpToolListThemeTemplates::moduleFiles()
     *
     * @return string|null
     */
    private static function moduleFile(string $template, string $modulesDir, bool $ofShop = false): ?string
    {
        $wanted = SomcpToolListThemeTemplates::ofModule($template)['path'] ?? null;
        foreach (SomcpToolListThemeTemplates::moduleFiles($template, $modulesDir, $ofShop) as $path => $file) {
            if ($path === $wanted) {
                return $file;
            }
        }

        return null;
    }

    /**
     * What a tag says, without its braces nor the spaces around. Public: two
     * tags are compared this way, in a template and in a list of an e-mail.
     *
     * @param string $tag
     *
     * @return string
     */
    public static function inside(string $tag): string
    {
        return trim(substr($tag, 1, -1));
    }

    /**
     * The template an include or an extends names between quotes, null when
     * the name is worked out, or given twice.
     *
     * @param string $tag
     *
     * @return string|null
     */
    private static function fileOf(string $tag): ?string
    {
        $plain = '(["\'])([^"\'`$\\\\{}]*)\1(?=[\s}])';
        $given = preg_match_all('/\bfile\s*=/', $tag);
        if ($given === 0 && preg_match('/^\{\w+\s+' . $plain . '/', $tag, $match) === 1) {
            return $match[2];
        }
        if ($given === 1 && preg_match('/\sfile\s*=\s*' . $plain . '/', $tag, $match) === 1) {
            // {include $x file='a.tpl'} names two files.
            return preg_match('/^\{\w+\s+[\w]+\s*=/', $tag) === 1 ? $match[2] : null;
        }

        return null;
    }

    /**
     * Whether a template is there: one of the child or of its parent, or of
     * the parent alone when it is named with parent:. One of a module, named
     * module:<module>/<path>, may also be in the module itself.
     *
     * @param string $name
     * @param string $childDir
     * @param string $parentDir
     *
     * @return bool
     */
    private static function exists(string $name, string $childDir, string $parentDir): bool
    {
        if (SomcpToolListThemeTemplates::ofModule($name) !== null) {
            return self::moduleFile($name, self::modulesBeside($childDir)) !== null
                || self::moduleFile($name, self::modulesBeside($parentDir)) !== null
                || self::moduleFile($name, self::modulesOfShop(), true) !== null;
        }
        $dirs = [$childDir, $parentDir];
        if (strpos($name, 'parent:') === 0) {
            $name = substr($name, strlen('parent:'));
            $dirs = [$parentDir];
        }
        if (!SomcpToolListThemeTemplates::wellNamed($name)) {
            return false;
        }
        foreach ($dirs as $dir) {
            if (is_file($dir . $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the HTML of a template may not hold: a script, a frame or a
     * handler neither its parent nor, for one of a module, the module itself
     * has at the same path, and anything loaded from another site.
     *
     * @param string $tpl
     * @param string $template
     * @param string $parentDir
     *
     * @return array<int, string>
     */
    private static function htmlProblems(string $tpl, string $template, string $parentDir): array
    {
        $ofModule = SomcpToolListThemeTemplates::ofModule($template) !== null;
        // For a module, the file of the parent theme and the one of the module:
        // a theme that redraws a template often leaves out the script of the
        // module, which stays what the module itself prints there.
        $files = !$ofModule ? [$parentDir . $template] : [
            self::moduleFile($template, self::modulesBeside($parentDir)),
            self::moduleFile($template, self::modulesOfShop(), true),
        ];
        $known = [];
        foreach ($files as $file) {
            foreach ($file !== null && is_file($file) ? self::elements((string) file_get_contents($file)) : [] as $element) {
                $known[trim($element['text'])] = true;
            }
        }

        $problems = [];
        foreach (self::elements($tpl) as $at => $element) {
            $line = self::line($tpl, $at);
            $name = $element['name'];
            if (!isset($known[trim($element['text'])])) {
                $refused = [];
                if ($name === 'script' && strtolower(trim($element['attributes']['type'][0] ?? '')) !== 'application/ld+json') {
                    $refused[] = 'a script element';
                } elseif (in_array($name, ['iframe', 'object', 'embed', 'base'], true)
                    || ($name === 'meta' && isset($element['attributes']['http-equiv']))) {
                    $refused[] = 'a ' . $name . ($name === 'meta' ? ' http-equiv' : '') . ' element';
                }
                foreach (array_unique(array_merge($refused, self::handlers($element))) as $what) {
                    $problems[] = $line . $what . ' is only taken as the template of the parent'
                        . ($ofModule ? ' or of the module' : '') . ' at the same path writes it';
                }
            }
            foreach (self::loaded($element) as $from) {
                $problems[] = $line . $from . ': only an address of this shop';
            }
        }

        return $problems;
    }

    /**
     * What an element runs by its attributes: a handler, as onclick=, and a
     * javascript: address. Public: an e-mail of a child is read the same way.
     *
     * @param array{name: string, text: string, content: string, attributes: array<string, array<int, string>>} $element
     *
     * @return array<int, string>
     */
    public static function handlers(array $element): array
    {
        $found = [];
        foreach ($element['attributes'] as $attribute => $values) {
            if (preg_match('/^on[a-z]+$/', (string) $attribute) === 1) {
                $found[] = $attribute . '=';
            } elseif (preg_match('/javascript:/i', (string) preg_replace('/[\x00-\x20]+/', '', implode(' ', $values))) === 1) {
                $found[] = $attribute . ': a javascript: address';
            }
        }

        return $found;
    }

    /**
     * The HTML elements of a text by the place they start at: the opening tag
     * with its attributes, and the whole of a script or a style. Public: the
     * check of an e-mail reads its HTML here, where a {name} between braces
     * passes as a tag.
     *
     * @param string $text
     *
     * @return array<int, array{name: string, text: string, content: string, attributes: array<string, array<int, string>>}>
     *
     * @throws RangeException on a text too intricate to be read
     */
    public static function elements(string $text): array
    {
        $elements = [];
        $pattern = '(?=(?<open><(?<name>[a-z][a-z0-9:-]*)(?<rest>(?:'
            . self::TAG . '|"(?:(?&tag)|[^"])*+"|\'(?:(?&tag)|[^\'])*+\'|[^>"\'])*+)>))';
        foreach (self::matches($pattern, 'is', $text) as $match) {
            $at = $match['open'][1];
            $name = strtolower($match['name'][0]);
            $whole = $match['open'][0];
            $content = '';
            if ($name === 'script' || $name === 'style') {
                $end = stripos($text, '</' . $name, $at);
                $content = substr($text, $at + strlen($whole), $end === false ? null : max(0, $end - $at - strlen($whole)));
                $whole .= $content;
            }
            $elements[$at] = [
                'name' => $name,
                'text' => $whole,
                'content' => $content,
                'attributes' => self::attributes($match['rest'][0]),
            ];
        }
        // An element left open is one to a browser all the same, and the
        // pattern above needs its end.
        preg_match_all('/<(script|iframe|object|embed|base)\b/i', $text, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($found as [[$whole, $at], [$name]]) {
            if (!isset($elements[(int) $at])) {
                $elements[(int) $at] = ['name' => strtolower($name), 'text' => $whole, 'content' => '', 'attributes' => []];
            }
        }
        ksort($elements);

        return $elements;
    }

    /**
     * The attributes of an opening tag, entities read, each with every value
     * it is given: a template may write one twice, under two conditions.
     *
     * @param string $inside what follows the name of the element
     *
     * @return array<string, array<int, string>>
     */
    private static function attributes(string $inside): array
    {
        $attributes = [];
        // Twice: as written, and with the Smarty tags outside a value taken
        // out, since {if $a}on{/if}click is an attribute once drawn.
        $value = '(?<value>"(?:(?&tag)|[^"])*+"|\'(?:(?&tag)|[^\'])*+\'|(?:(?&tag)|[^\s"\'>{])++)';
        $name = '(?<name>[a-z_:@][a-z0-9_:.-]*+)\s*+=\s*+';
        $joined = '';
        $read = 0;
        foreach (self::matches('(?:' . $name . $value . '|' . self::TAG . ')', 'is', $inside) as $match) {
            $joined .= substr($inside, $read, $match[0][1] - $read) . (($match['name'][1] ?? -1) >= 0 ? $match[0][0] : '');
            $read = $match[0][1] + strlen($match[0][0]);
        }
        $joined .= substr($inside, $read);
        foreach ([$inside, $joined] as $text) {
            foreach (self::matches('(?:' . self::TAG . '(*SKIP)(*F)|' . $name . $value . ')', 'is', $text) as $match) {
                $given = $match['value'][0];
                if ($given[0] === '"' || $given[0] === '\'') {
                    $given = substr($given, 1, -1);
                }
                $attributes[strtolower($match['name'][0])][] = html_entity_decode($given, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $attributes;
    }

    /**
     * What an element loads from another site, or sends there: the names of
     * its attributes, url() for a style.
     *
     * @param array{name: string, text: string, content: string, attributes: array<string, array<int, string>>} $element
     *
     * @return array<int, string>
     */
    private static function loaded(array $element): array
    {
        $from = [];
        foreach (self::addresses($element) as [$attribute, $address]) {
            if (self::elsewhere($address)) {
                $from[] = $attribute;
            }
        }

        return array_values(array_unique($from));
    }

    /**
     * Every address an element loads something from, or sends something to,
     * with the name of its attribute, url() for a style. Public: an e-mail is
     * checked on the address, not on the attribute alone.
     *
     * @param array{name: string, text: string, content: string, attributes: array<string, array<int, string>>} $element
     * @param array<int, string> $more attributes read besides those of LOADING
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function addresses(array $element, array $more = []): array
    {
        $addresses = [];
        foreach (array_merge(self::LOADING['*'], self::LOADING[$element['name']] ?? [], $more) as $attribute) {
            foreach ($element['attributes'][$attribute] ?? [] as $value) {
                // Several addresses, each with its width, in a srcset.
                foreach ($attribute === 'srcset' ? explode(',', $value) : [$value] as $address) {
                    $addresses[] = [$attribute, $address];
                }
            }
        }
        $styles = $element['attributes']['style'] ?? [];
        if ($element['name'] === 'style') {
            $styles[] = $element['content'];
        }
        foreach ($styles as $style) {
            // @import takes its address bare or in url(): the one inside is
            // the address.
            preg_match_all('/(?:@import\s*(?:url\()?|url\()\s*["\']?([^"\')]*)/i', $style, $found);
            foreach ($found[1] as $address) {
                $addresses[] = ['url()', $address];
            }
        }

        return $addresses;
    }

    /**
     * Whether an address is one of another site: a scheme, or two slashes, at
     * its start. One that starts with a value of the shop, as
     * {$urls.img_url}, is the shop's; a condition is not a value, so what
     * follows it is read as a start.
     *
     * @param string $address
     *
     * @return bool
     */
    private static function elsewhere(string $address): bool
    {
        $starts = preg_split('/\{\*.*?\*\}|\{\/?(?:if|else|elseif|foreach|foreachelse|block|capture|strip|literal|assign|append)(?![a-z])[^{}]*\}/s', $address);
        foreach (is_array($starts) ? $starts : [$address] as $start) {
            // A browser drops these and reads a backslash as a slash.
            $start = str_replace('\\', '/', (string) preg_replace('/[\x00-\x20]+/', '', $start));
            if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $start) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where in a text, as a problem opens. Public: an e-mail says it the same.
     *
     * @param string $text
     * @param int $at
     *
     * @return string
     */
    public static function line(string $text, int $at): string
    {
        return 'line ' . (substr_count(substr($text, 0, $at), "\n") + 1) . ' - ';
    }

    /**
     * A reason kept to one short line. Public: one a list of an e-mail stops
     * on is told the same.
     *
     * @param string $reason
     *
     * @return string
     */
    public static function short(string $reason): string
    {
        return Tools::substr(trim((string) preg_replace('/\s+/', ' ', $reason)), 0, 200);
    }
}

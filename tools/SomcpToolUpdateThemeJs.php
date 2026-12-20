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
 * somcp_update_theme_js - writes a script of a child theme of Classic or
 * Hummingbird and chooses the pages it is loaded on: the file in assets/js/
 * of the child, and its declarations under assets.js of its configuration.
 *
 * The back office has no screen for either. A script is declared page by page,
 * never with the key all of the core, which would load it on the cart, the
 * order and the account too. It is declared with defer, which keeps it out of
 * the file the combined scripts of Performance make, where a mistake in one
 * stops them all; and with a version that follows its text, without which a
 * visitor keeps the old script for a week.
 *
 * PHP has nothing that reads the grammar of a script, so what is checked is
 * what would let it leave the shop or the page; the answer says to open the
 * page.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the read given back, the renames and the writing of the
// configuration are those of the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolGetThemeJs.php';

class SomcpToolUpdateThemeJs
{
    /**
     * @var array<int, string> what somcp_get_theme_js works out itself: accepted when given back
     *                         unchanged, so its answer can be given back with js changed
     */
    private const COMPUTED = [
        'bytes', 'max_bytes', 'pages_allowed', 'previous_kept', 'in_use', 'shops', 'scripts', 'foreign_declarations',
        'deleted_kept', 'other_files', 'warning',
    ];

    private const MAX_PRIORITY = 1000;

    /** Every page of SomcpToolGetThemeJs::PAGES, one declaration each. */
    private const ALL = 'all';

    /** The names a drawing needs: never loaded, they only name a vocabulary. */
    private const DRAWING_NAMES = 'http://www.w3.org/';

    /**
     * What runs a text, or another file, as a script: by the word named in
     * the refusal. A name that only ends the same, as myFunction(, is taken.
     */
    private const NOT_TAKEN = [
        'eval(' => '/(?<![\w$])eval\s*\(/',
        'Function(' => '/(?<![\w$])Function\s*\(/',
        'document.write(' => '/(?<![\w$])document\s*\.\s*write(?:ln)?\s*\(/',
        'importScripts(' => '/(?<![\w$])importScripts\s*\(/',
        // The call anywhere, the statement where one starts: the same word in
        // a sentence shown to the customer, or as a name, is taken.
        'import' => '/(?<![\w$.])import\s*\(|(?:^|[;{}])\s{0,200}import\b(?=\s*[\w$*{\'"])/m',
        'export' => '/(?:^|[;{}])\s{0,200}export\b(?=\s*[\w$*{])/m',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $computed = [];
        foreach (self::COMPUTED as $field) {
            $computed[$field] = ['description' => 'As somcp_get_theme_js returns it, accepted unchanged only: worked out by the shop.'];
        }

        return new SomcpTool(
            'somcp_update_theme_js',
            Somcp::t('Change a script of a child theme'),
            'Writes one script of a child theme of Classic or Hummingbird, new or listed, and the pages it is loaded '
                . 'on: never the cart, the order, the sign-in nor the account. Read it first with somcp_get_theme_js, '
                . 'say in plain words what the script does and where, and ask before calling. It runs once the page '
                . 'is read, with jQuery and prestashop. The version replaced is kept, restore_previous puts it back. '
                . 'Replayable. Not for a look (somcp_update_theme_css), a template '
                . '(somcp_update_theme_template) nor the tag of an outside service.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_js returns.',
                    ],
                    'script' => [
                        'type' => 'string',
                        'description' => 'The script to write, as somcp_get_theme_js answers scripts[].file, never a '
                            . 'path: a-z, 0-9 and -, 64 at most, then .js, not custom, theme or error. Not listed: '
                            . 'created.',
                    ],
                    'js' => [
                        'type' => 'string',
                        'description' => 'The whole new text, 100000 bytes at most. No address of another site, no '
                            . 'eval, import nor export. Left out with restore_previous.',
                    ],
                    'pages' => [
                        'type' => 'array',
                        'description' => 'Where the script is loaded, replacing its declarations, each page once. '
                            . 'Required for a new script; left out, a listed one keeps its pages.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'page' => [
                                    'type' => 'string',
                                    'enum' => array_merge([self::ALL], SomcpToolGetThemeJs::PAGES),
                                    'description' => 'The page the script is loaded on, or all, alone, for every '
                                        . 'one of this list.',
                                ],
                                'priority' => [
                                    'type' => 'integer',
                                    'minimum' => 0,
                                    'maximum' => self::MAX_PRIORITY,
                                    'description' => 'Its place among the scripts of the page, the higher the later. '
                                        . '50 when left out.',
                                ],
                            ],
                            'required' => ['page'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'restore_previous' => [
                        'type' => 'boolean',
                        'description' => 'true puts back the version kept before the last write, and keeps the '
                            . 'current one in its place, so a second call undoes the first. Not with js.',
                    ],
                ] + $computed,
                'required' => ['theme', 'script'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as
            // somcp_update_theme_css: the edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes')
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, array_merge(['theme', 'script', 'js', 'pages', 'restore_previous'], self::COMPUTED));

        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            // Required, as every write of a theme: never the shop's theme
            // without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        $file = self::fileOf($arguments['script'] ?? null, $errors);
        // fileOf() already allows a bare name only; basename() keeps every
        // path below built from a name that cannot leave assets/js/.
        $file = $file !== null ? basename($file) : null;
        $pages = self::pagesOf($arguments['pages'] ?? null, $errors);
        $restore = $arguments['restore_previous'] ?? false;
        if (!is_bool($restore)) {
            $errors[] = 'restore_previous: true or false';
            $restore = false;
        }
        $js = $arguments['js'] ?? null;
        if ($restore && $js !== null) {
            $errors[] = 'js: give js or restore_previous, not both';
        } elseif (!$restore && $js === null) {
            $errors[] = 'js: required - the whole new script, or restore_previous: true';
        } elseif ($js !== null && !is_string($js)) {
            $errors[] = 'js: the whole script as text';
        } elseif ($js !== null) {
            $errors = array_merge($errors, self::problems($js));
        }

        $dir = null;
        $stored = null;
        if ($theme !== null && $file !== null) {
            // The folder is the bare name the repository gave, never a path.
            $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
            $listed = SomcpToolGetThemeJs::scripts($dir);
            $stored = self::entryOf($listed['scripts'], $file);
            $link = self::linkOn($dir, $file);
            if (in_array(SomcpToolGetThemeJs::JS_DIR . $file, array_column($listed['foreign'], 'path'), true) || in_array($file, $listed['other'], true)) {
                $errors[] = 'script: ' . $file . ' was put in the child by hand - give the new one another name';
            } elseif ($link !== null) {
                $errors[] = 'script: ' . $link . ' is a symbolic link in the child theme, which the module never follows';
            } else {
                // A file declared nowhere is never loaded: a new one says where.
                if ($stored === null && ($arguments['pages'] ?? null) === null) {
                    $errors[] = 'pages: required for the new script ' . $file . ' - the pages it is loaded on';
                }
                if ($restore) {
                    $js = SomcpToolGetThemeJs::text($dir, SomcpToolGetThemeJs::previousOf($file));
                    if (!is_file($dir . SomcpToolGetThemeJs::JS_DIR . SomcpToolGetThemeJs::previousOf($file))) {
                        $errors[] = 'restore_previous: no earlier version is kept for this script';
                    } else {
                        // It may have been put there by hand since.
                        foreach (self::problems($js) as $problem) {
                            $errors[] = 'restore_previous: the version kept no longer passes the check - ' . substr($problem, strlen('js: '));
                        }
                    }
                }
            }
        }
        self::computed($arguments, $theme, $stored !== null ? $file : null, $errors);

        if ($errors !== [] || $theme === null || $file === null || $dir === null || !is_string($js)) {
            return SomcpTool::refused('changed', $errors);
        }

        $existed = is_file($dir . SomcpToolGetThemeJs::JS_DIR . $file);
        $current = SomcpToolGetThemeJs::text($dir, $file);
        $sameText = $existed && $js === $current;
        $samePages = $stored !== null && ($pages === null || self::sorted($pages) === self::sorted($stored['pages']));
        if ($sameText && $samePages) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => SomcpToolUpdateThemeCss::card($theme),
                'script' => $file,
                'reason' => 'The script already holds this text' . ($pages !== null ? ' and is loaded on these pages.' : '.'),
            ]);
        }
        $name = (string) $theme->getName();
        if (!self::write($dir, $name, $file, $pages ?? $stored['pages'] ?? [], $js, $sameText, $restore)) {
            return self::failed($idEmployee, 'theme_js_update_failed');
        }
        // The list of the scripts of a page is given to it through the
        // templates, which keep the old one until they are compiled again.
        Tools::clearSmartyCache();

        SomcpLogger::log('theme_js_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $file . ' ' . strlen($js) . ' bytes'
            . ($restore ? ' restored' : ''), '', $idEmployee);

        $entry = self::entryOf(SomcpToolGetThemeJs::scripts($dir)['scripts'], $file);

        return SomcpTool::json([
            'changed' => true,
            'created' => $stored === null,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'script' => $file,
            'pages' => $entry['pages'] ?? [],
            'bytes' => strlen($js),
            'previous_bytes' => $existed ? strlen($current) : null,
            'previous_kept' => (bool) ($entry['previous_kept'] ?? false),
            'restored' => $restore,
            'warning' => implode(' ', array_filter([
                SomcpToolUpdateThemeCss::warning($theme),
                'The module does not run the script: open a page that loads it and check that it does what is expected.',
            ])),
        ]);
    }

    /**
     * Why a script is refused, judged before anything is written: every
     * problem at once, each with its line. The text is read with its escapes
     * decoded, so an address written https:\/\/ is judged too.
     *
     * This is a rule of what the module writes, not a wall: a script can
     * always build an address piece by piece, which is why the description
     * has it shown to the merchant first.
     *
     * @param string $js
     *
     * @return array<int, string>
     */
    public static function problems(string $js): array
    {
        // Nothing below reads a text it cannot: these three end the check.
        if (strlen($js) > SomcpToolGetThemeJs::MAX_BYTES) {
            return ['js: ' . strlen($js) . ' bytes, ' . SomcpToolGetThemeJs::MAX_BYTES . ' at most'];
        }
        if (!mb_check_encoding($js, 'UTF-8')) {
            return ['js: not valid UTF-8 text'];
        }
        if (trim($js) === '') {
            return ['js: empty - a script that does nothing is taken out, not written'];
        }
        // Visible characters only: a line break decoded would move the lines
        // the refusal names.
        $decoded = preg_replace_callback('/\\\\(?:x([0-9a-fA-F]{2})|u([0-9a-fA-F]{4})|u\{([0-9a-fA-F]{1,6})\})/', static function (array $m): string {
            $code = (int) hexdec((string) end($m));

            return $code > 0x20 && $code < 0x7F ? chr($code) : $m[0];
        }, $js);
        $decoded = str_replace('\\/', '/', $decoded ?? $js);

        $problems = [];
        // The opening of PHP, and what closes a script written in a page.
        if (preg_match_all('~<(?:\?|/script)~i', $decoded, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$tag, $at]) {
                $problems[] = [$at, 'no ' . Tools::strtolower($tag) . ' in a script'];
            }
        }
        // A scheme with its two slashes anywhere, a comment included; two
        // slashes alone only right after a quote, since they open a comment;
        // and the schemes that carry a script in the address itself.
        $addresses = '~[a-z][a-z0-9+.-]{0,30}://[^\s\'"`<>]*|(?<=[\'"`])(?://|\s{0,20}(?:javascript|data|blob):)[^\s\'"`<>/][^\s\'"`<>]*~i';
        if (preg_match_all($addresses, $decoded, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$address, $at]) {
                if (strpos($address, self::DRAWING_NAMES) !== 0) {
                    $problems[] = [$at, Tools::substr(trim($address), 0, 80)
                        . ' - only an address of this shop, from its root, as /img/x.png, or of prestashop.urls'];
                }
            }
        }
        foreach (self::NOT_TAKEN as $word => $pattern) {
            if (preg_match($pattern, $decoded, $match, PREG_OFFSET_CAPTURE) === 1) {
                // The match may start on the line before the statement.
                $at = $match[0][1] + strlen($match[0][0]) - strlen(ltrim($match[0][0], ";{} \t\r\n"));
                $problems[] = [$at, $word . ' is not taken in a script of a child theme'];
            }
        }
        usort($problems, static function (array $a, array $b): int {
            return $a[0] <=> $b[0];
        });

        return array_values(array_unique(array_map(static function (array $problem) use ($decoded): string {
            return 'js: line ' . (substr_count($decoded, "\n", 0, $problem[0]) + 1) . ' - ' . $problem[1];
        }, $problems)));
    }

    /**
     * Replaces the declarations of a script under assets.js, in theme.yml and
     * in the copies the core keeps of it, all of them or none. The entries of
     * the other files stay as they are, those the module did not write
     * included; a page left with no entry loses its key, and so does
     * assets.js. Public: the tool that removes a script gives no page.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $name the theme's name, as the repository gave it
     * @param string $file the script, a name of SomcpToolGetThemeJs::ownName()
     * @param array<int, array{page: string, priority: int}> $pages none to remove every declaration
     * @param string $js the text of the script, which its version follows
     *
     * @return bool false when they could not be written, every file as it was
     */
    public static function writeDeclarations(string $dir, string $name, string $file, array $pages, string $js): bool
    {
        $config = SomcpToolCreateChildTheme::readConfig($dir . 'config/theme.yml') ?? [];
        $declared = $config['assets']['js'] ?? [];
        $path = SomcpToolGetThemeJs::JS_DIR . $file;
        $kept = [];
        foreach (is_array($declared) ? $declared : [] as $page => $entries) {
            foreach (is_array($entries) ? $entries : [] as $entry) {
                if (!is_array($entry) || ($entry['path'] ?? null) !== $path) {
                    $kept[(string) $page][] = $entry;
                }
            }
        }
        foreach ($pages as $page) {
            $kept[$page['page']][] = [
                'id' => 'child-' . substr($file, 0, -strlen('.js')),
                'path' => $path,
                'position' => 'bottom',
                'priority' => $page['priority'],
                // With its s: the core ignores attribute without a word.
                'attributes' => 'defer',
                // A letter first, or a version of digits alone would be
                // written as a number.
                'version' => 'v' . substr(sha1($js), 0, 8),
            ];
        }

        return SomcpToolGetThemeConfig::writeBlock($dir, $name, ['assets', 'js'], $kept !== [] ? $kept : null);
    }

    /**
     * The answer when a script cannot be written, every file left as it was.
     * Public: the tool that removes a script stops on the same answer.
     *
     * @param int $idEmployee
     * @param string $event the name of the line of the journal
     *
     * @return array<string, mixed>
     */
    public static function failed(int $idEmployee, string $event): array
    {
        return SomcpToolUpdateThemeFile::failed($idEmployee, 'The script', 'somcp_get_theme_js', $event);
    }

    /**
     * The first symbolic link on the way to a script of the child or to its
     * kept version, null when there is none: a write would leave the theme
     * through it. Public: the tool that removes a script renames the same
     * files.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $file
     *
     * @return string|null its path, from the folder of the child
     */
    public static function linkOn(string $dir, string $file): ?string
    {
        $jsDir = SomcpToolGetThemeJs::JS_DIR;
        foreach (['assets', rtrim($jsDir, '/'), $jsDir . $file, $jsDir . SomcpToolGetThemeJs::previousOf($file)] as $path) {
            if (is_link($dir . $path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * The entry of a script in a list of SomcpToolGetThemeJs::scripts().
     * Public: the tool that removes a script looks it up the same way.
     *
     * @param array<int, array{file: string, pages: array<int, array{page: string, priority: int}>, bytes: int|null, previous_kept: bool}> $scripts
     * @param string $file
     *
     * @return array{file: string, pages: array<int, array{page: string, priority: int}>, bytes: int|null, previous_kept: bool}|null
     */
    public static function entryOf(array $scripts, string $file): ?array
    {
        foreach ($scripts as $entry) {
            if ($entry['file'] === $file) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Writes the script, then its declarations: all done, or the script, its
     * kept version and the folder back as they were.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $name the theme's name
     * @param string $file
     * @param array<int, array{page: string, priority: int}> $pages
     * @param string $js the text the script ends with
     * @param bool $sameText the script already holds it: only its declarations change
     * @param bool $restore the text is the kept version, put back
     *
     * @return bool
     */
    private static function write(string $dir, string $name, string $file, array $pages, string $js, bool $sameText, bool $restore): bool
    {
        if ($sameText) {
            return self::writeDeclarations($dir, $name, $file, $pages, $js);
        }
        $jsDir = $dir . SomcpToolGetThemeJs::JS_DIR;
        $path = $jsDir . basename($file);
        $previous = $jsDir . basename(SomcpToolGetThemeJs::previousOf($file));
        $made = !is_dir($jsDir);
        if ($made && !@mkdir($jsDir, 0755, true)) {
            return false;
        }
        // What the folder holds, for the day the declarations cannot follow:
        // put() undoes its own renames, not those of a call that went on.
        $before = [];
        foreach ([$path, $previous] as $held) {
            $before[$held] = is_file($held) ? file_get_contents($held) : null;
        }
        if ($restore) {
            $ok = SomcpToolUpdateThemeFile::put($path, null);
        } else {
            // Whole beside the script first: a full disk stops the call
            // before the script changes.
            $tmp = SomcpToolUpdateThemeFile::beside($path, 'tmp');
            $ok = @file_put_contents($tmp, $js) === strlen($js) && SomcpToolUpdateThemeFile::put($path, $tmp);
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
        if ($ok && !self::writeDeclarations($dir, $name, $file, $pages, $js)) {
            $ok = false;
            foreach ($before as $held => $text) {
                if (is_string($text)) {
                    @file_put_contents($held, $text);
                } elseif (is_file($held)) {
                    @unlink($held);
                }
            }
        }
        if (!$ok && $made) {
            @rmdir($jsDir);
        }

        return $ok;
    }

    /**
     * The script a call writes, or null with the reason in $errors: a file
     * name of one pattern, never a path.
     *
     * @param mixed $given
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    private static function fileOf($given, array &$errors): ?string
    {
        if ($given === null) {
            $errors[] = 'script: required - the name of the script, as scripts[].file of somcp_get_theme_js, or a new one';

            return null;
        }
        if (is_string($given) && SomcpToolGetThemeJs::ownName($given)) {
            return $given;
        }
        $errors[] = 'script: ' . (is_scalar($given) ? Tools::substr((string) $given, 0, 80) : 'given')
            . ' - a file name <name>.js, <name> of lower-case letters, digits and dashes, 64 at most, not custom, theme or error';

        return null;
    }

    /**
     * The pages a call gives, each with its priority written out and all
     * spelled page by page, or null when it gives none or with the reasons in
     * $errors.
     *
     * @param mixed $given
     * @param array<int, string> $errors
     *
     * @return array<int, array{page: string, priority: int}>|null
     */
    private static function pagesOf($given, array &$errors): ?array
    {
        if ($given === null) {
            return null;
        }
        if (!is_array($given) || $given === [] || array_keys($given) !== range(0, count($given) - 1)) {
            // Removing a script takes its file too: not done by writing it.
            $errors[] = 'pages: a list of at least one {page, priority}';

            return null;
        }
        $pages = [];
        $seen = [];
        foreach ($given as $index => $entry) {
            $at = 'pages[' . $index . ']';
            if (!is_array($entry)) {
                $errors[] = $at . ': an object {page, priority}';
                continue;
            }
            $errors = array_merge($errors, SomcpTool::unknownFields($entry, ['page', 'priority'], [], $at . '.'));
            $priority = $entry['priority'] ?? SomcpToolGetThemeJs::DEFAULT_PRIORITY;
            if (!is_int($priority) || $priority < 0 || $priority > self::MAX_PRIORITY) {
                $errors[] = $at . '.priority: a whole number from 0 to ' . self::MAX_PRIORITY;
                $priority = SomcpToolGetThemeJs::DEFAULT_PRIORITY;
            }
            $page = $entry['page'] ?? null;
            if (is_string($page) && in_array($page, SomcpToolGetThemeCss::PAGES, true) && !in_array($page, SomcpToolGetThemeJs::PAGES, true)) {
                $errors[] = $at . '.page: ' . $page . ' - the cart, the order, the sign-in and the account load no script of a child';
                continue;
            }
            if ($page !== self::ALL && !in_array($page, SomcpToolGetThemeJs::PAGES, true)) {
                $errors[] = $at . '.page: ' . (is_scalar($page) ? Tools::substr((string) $page, 0, 40) : 'missing')
                    . ' - all or one of ' . implode(', ', SomcpToolGetThemeJs::PAGES);
                continue;
            }
            if (isset($seen[$page])) {
                $errors[] = $at . '.page: ' . $page . ' is given twice';
            } elseif ($page === self::ALL && count($given) > 1) {
                $errors[] = $at . '.page: all is every page already - give it alone, or the pages one by one';
            }
            $seen[$page] = true;
            foreach ($page === self::ALL ? SomcpToolGetThemeJs::PAGES : [$page] as $loaded) {
                $pages[] = ['page' => $loaded, 'priority' => $priority];
            }
        }

        return $pages;
    }

    /**
     * Pages in one order: theme.yml keeps the one its keys were first written
     * in, which says nothing of the pages themselves.
     *
     * @param array<int, array{page: string, priority: int}> $pages
     *
     * @return array<int, array{page: string, priority: int}>
     */
    private static function sorted(array $pages): array
    {
        usort($pages, static function (array $a, array $b): int {
            return [$a['page'], $a['priority']] <=> [$b['page'], $b['priority']];
        });

        return $pages;
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds, as somcp_update_theme_css: compared with the read made again, so
     * bytes is that of the stored script, not of the js given. With no theme
     * to read, every one given is refused.
     *
     * @param array<string, mixed> $arguments
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param string|null $file the script written, null for one the list does not hold
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $file, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        $read = $theme !== null ? SomcpToolGetThemeJs::answer($theme, $file) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }
}

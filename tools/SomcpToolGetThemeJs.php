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
 * somcp_get_theme_js - the scripts of a child theme of Classic or
 * Hummingbird: those its config/theme.yml declares under assets.js for the
 * pages that need them, and the text of one.
 *
 * FrontController::setMedia() registers the scripts declared for the page in
 * view, and the back office has no screen for them: an integrator writes the
 * file and its declaration by hand. A script runs where it is loaded, so the
 * ones the module works on never reach the cart, the order, the sign-in nor
 * the account: assets/js/custom.js and the key all, which the core loads on
 * every page, are told apart and left alone.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its folder and its shops are those of the stylesheets.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';

class SomcpToolGetThemeJs
{
    /**
     * The largest script the module writes: one constant, read by the tool
     * that writes it, so the limit answered is the limit applied.
     */
    public const MAX_BYTES = 100000;

    /** The folder of the scripts the module reads and writes, under the theme's folder. */
    public const JS_DIR = 'assets/js/';

    /**
     * The pages a script can be declared for, by the name the core gives each
     * ($php_self): those of SomcpToolGetThemeCss::PAGES without the cart, the
     * order, the sign-in and the account. One list, read by the tools that
     * write and remove a script too.
     */
    public const PAGES = [
        'best-sales', 'category', 'cms', 'contact', 'index', 'manufacturer', 'new-products', 'pagenotfound',
        'prices-drop', 'product', 'search', 'sitemap', 'stores', 'supplier',
    ];

    /** The priority the core gives a declaration that names none (AbstractAssetManager::DEFAULT_PRIORITY). */
    public const DEFAULT_PRIORITY = 50;

    /** The script the core loads on every page without a declaration. */
    private const CUSTOM = 'custom.js';

    /**
     * The names the core or the parent theme loads itself, never a script the
     * module writes.
     */
    private const RESERVED = ['custom', 'theme', 'error'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme_js',
            Somcp::t('Read the scripts of a child theme'),
            'Lists the scripts of a child theme of Classic or Hummingbird with the pages each is loaded on '
                . '({page, priority}), and reads the text of the one script names. Answers the pages a script can be '
                . 'loaded on (never the cart, the order, the sign-in nor the account), whether the theme is in use and '
                . 'its shops; deleted_kept the scripts taken out that can come back, foreign_declarations and '
                . 'other_files what was put there by hand, never opened. Read only. Not for a stylesheet '
                . '(somcp_get_theme_css), an image or a font (somcp_list_theme_files).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'script' => [
                        'type' => 'string',
                        'description' => 'The name of the script to read, as somcp_get_theme_js answers '
                            . 'scripts[].file (home.js), never a path. The list alone when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_get_theme_css.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminThemes')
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'script']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $wanted = $arguments['script'] ?? null;
        // What is read is the entry of the list that bears this name, never a
        // path built from the value given.
        $script = null;
        if ($wanted !== null) {
            $named = is_string($wanted) && self::ownName($wanted);
            if ($named && $theme !== null) {
                $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
                foreach (self::scripts($dir)['scripts'] as $listed) {
                    if ($listed['file'] === $wanted) {
                        $script = (string) $listed['file'];
                    }
                }
            }
            if (!$named || ($theme !== null && $script === null)) {
                $errors[] = SomcpTool::notFound('script', 'script', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_get_theme_js', 'scripts[].file');
            }
        }
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        return SomcpTool::json(self::answer($theme, $script));
    }

    /**
     * The answer of the read for one theme. Public: the tool that writes a
     * script compares the worked-out fields given back with it, and the one
     * that removes a script answers what it was.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param string|null $script the file field of an entry of scripts, null for the list alone
     *
     * @return array<string, mixed>
     */
    public static function answer(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $script = null): array
    {
        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        $listed = self::scripts($dir);

        $answer = ['theme' => SomcpToolGetTheme::describe($theme)];
        $warnings = [];
        foreach ($listed['scripts'] as $entry) {
            if ($script === null || $entry['file'] !== $script) {
                continue;
            }
            // Read at the top level, under the names the write takes.
            $js = self::text($dir, $entry['file']);
            $answer['script'] = $entry['file'];
            $answer['js'] = $js;
            $answer['pages'] = $entry['pages'];
            $answer['bytes'] = $entry['bytes'];
            $answer['previous_kept'] = $entry['previous_kept'];
            // A file left in another encoding would break the JSON of the
            // answer: its size is told, not its text.
            if (!mb_check_encoding($js, 'UTF-8')) {
                $answer['js'] = null;
                $warnings[] = 'The script is not text the module can read.';
            }
        }
        $answer += [
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
            'max_bytes' => self::MAX_BYTES,
            'pages_allowed' => self::PAGES,
            'scripts' => $listed['scripts'],
            'foreign_declarations' => $listed['foreign'],
            'deleted_kept' => $listed['deleted_kept'],
            'other_files' => $listed['other'],
        ];
        if (in_array(self::CUSTOM, $listed['other'], true)) {
            $warnings[] = 'assets/js/custom.js is loaded on every page, the cart and the account included: the module '
                . 'neither reads nor writes it.';
        }
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return $answer;
    }

    /**
     * What the child declares and what its assets/js/ holds. A script is the
     * module's when every one of its declarations could have been written by
     * it: one other declaration, on the cart for example, and all of them are
     * listed apart, since changing the file would change a page the module
     * leaves alone. Only the child's theme.yml is read: its assets replaces
     * the parent's whole (Theme::__construct()).
     *
     * @param string $dir the child's folder, with its trailing slash
     *
     * @return array{scripts: array<int, array{file: string, pages: array<int, array{page: string, priority: int}>, bytes: int|null, previous_kept: bool}>, foreign: array<int, array{page: string, id: mixed, path: mixed}>, deleted_kept: array<int, string>, other: array<int, string>}
     */
    public static function scripts(string $dir): array
    {
        $config = SomcpToolCreateChildTheme::readConfig($dir . 'config/theme.yml') ?? [];
        $declared = $config['assets']['js'] ?? [];
        $entries = [];
        $foreignPaths = [];
        foreach (is_array($declared) ? $declared : [] as $page => $list) {
            foreach (is_array($list) ? $list : [] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $path = $entry['path'] ?? null;
                // Without an id the core skips the entry: not one the module
                // writes, and listed as loaded it would not be true.
                $own = in_array((string) $page, self::PAGES, true) && self::fileOf($path) !== null && isset($entry['id'])
                    && !array_key_exists('inline', $entry) && !array_key_exists('server', $entry);
                if (!$own && is_string($path)) {
                    $foreignPaths[$path] = true;
                }
                $entries[] = ['page' => (string) $page, 'entry' => $entry, 'path' => $path, 'own' => $own];
            }
        }

        $foreign = [];
        $pages = [];
        foreach ($entries as ['page' => $page, 'entry' => $entry, 'path' => $path, 'own' => $own]) {
            $file = self::fileOf($path);
            if (!$own || $file === null || isset($foreignPaths[$path])) {
                $foreign[] = ['page' => $page, 'id' => $entry['id'] ?? null, 'path' => $path];
                continue;
            }
            $pages[$file][] = [
                'page' => $page,
                'priority' => is_numeric($entry['priority'] ?? null) ? (int) $entry['priority'] : self::DEFAULT_PRIORITY,
            ];
        }

        $jsDir = $dir . self::JS_DIR;
        $scripts = [];
        $known = [];
        foreach ($pages as $file => $loaded) {
            $file = (string) $file;
            $size = is_file($jsDir . $file) ? filesize($jsDir . $file) : false;
            $scripts[] = [
                'file' => $file,
                'pages' => $loaded,
                // Declared but missing: the core then looks for the same path
                // in the parent, then at the root of the shop.
                'bytes' => $size !== false ? $size : null,
                'previous_kept' => is_file($jsDir . self::previousOf($file)),
            ];
            $known[$file] = true;
            $known[self::previousOf($file)] = true;
        }

        $deleted = [];
        $other = [];
        $names = is_dir($jsDir) ? scandir($jsDir) : [];
        foreach (is_array($names) ? $names : [] as $name) {
            // index.php only keeps the folder from being listed, as
            // somcp_list_theme_files leaves it out.
            if (isset($known[$name]) || in_array($name, ['.', '..', 'index.php'], true)) {
                continue;
            }
            $of = preg_match('/^([a-z0-9-]{1,64})\.previous\.js$/D', $name, $match) === 1 ? $match[1] . '.js' : '';
            if (self::ownName($of) && !file_exists($jsDir . $of)) {
                $deleted[] = $of;
            } else {
                // A name is whatever the server accepts: one that is not
                // text would break the JSON of the answer.
                $other[] = mb_check_encoding($name, 'UTF-8') ? $name : (string) mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
            }
        }

        return ['scripts' => $scripts, 'foreign' => $foreign, 'deleted_kept' => $deleted, 'other' => $other];
    }

    /**
     * Whether a file name is one the module writes in assets/js/ of a child:
     * lower-case letters, digits and dashes, never a name the core or the
     * parent loads itself nor a kept previous version.
     */
    public static function ownName(string $file): bool
    {
        // D: without it $ also takes a line break at the end of the name.
        return preg_match('/^([a-z0-9-]{1,64})\.js$/D', $file, $match) === 1 && !in_array($match[1], self::RESERVED, true);
    }

    /**
     * The file that keeps the previous version of a script: home.previous.js
     * for home.js, the name SomcpToolUpdateThemeFile::put() gives it.
     */
    public static function previousOf(string $file): string
    {
        return substr($file, 0, -strlen('.js')) . '.previous.js';
    }

    /**
     * The text of a script of the child, empty when its file is missing.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $file a name of scripts()
     *
     * @return string
     */
    public static function text(string $dir, string $file): string
    {
        $path = $dir . self::JS_DIR . basename($file);
        $js = is_file($path) ? file_get_contents($path) : '';

        return is_string($js) ? $js : '';
    }

    /**
     * The script a declared path names, null when it is not one the module
     * writes.
     *
     * @param mixed $path
     *
     * @return string|null
     */
    private static function fileOf($path): ?string
    {
        if (!is_string($path) || strpos($path, self::JS_DIR) !== 0) {
            return null;
        }
        $file = substr($path, strlen(self::JS_DIR));

        return self::ownName($file) ? $file : null;
    }
}

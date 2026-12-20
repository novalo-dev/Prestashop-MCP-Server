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
 * somcp_get_theme_css - the stylesheets of a child theme of Classic or
 * Hummingbird: assets/css/custom.css, and those its config/theme.yml declares
 * under assets.css, for every page or for one page.
 *
 * The storefront loads custom.css over the theme's own stylesheet
 * (theme-custom, registered by FrontController::setMedia() and looked for in
 * the theme in use, then in its parent), then the stylesheets declared for the
 * page, and the back office has no screen for any of them: the tab Advanced
 * Customization of Theme & Logo sends the merchant to FTP. They are the files
 * of a theme the module writes, so they are the ones it reads: the
 * stylesheets of any other theme, and every other file of a theme, never are.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme repository, the shape of a theme card and the rule of the themes an
// assistant may work on are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';

class SomcpToolGetThemeCss
{
    /**
     * The largest stylesheet the module writes: one constant, read by the
     * tool that writes it, so the limit answered is the limit applied.
     */
    public const MAX_BYTES = 100000;

    /** The stylesheet, under the theme's folder. */
    public const FILE = 'assets/css/custom.css';

    /** The version kept before the last write, which can be put back. */
    public const PREVIOUS = 'assets/css/custom.previous.css';

    /** The folder of the stylesheets the module reads and writes, under the theme's folder. */
    public const CSS_DIR = 'assets/css/';

    /** The stylesheet the core loads on every page without a declaration. */
    public const CUSTOM = 'custom.css';

    /**
     * The pages a stylesheet can be declared for, by the name the core gives
     * each ($php_self, read by Theme::getPageSpecificCss() as
     * assets.css.<page>): the same on PrestaShop 8.0 to 9.2. One list, read
     * by the tools that write and remove a stylesheet too.
     */
    public const PAGES = [
        'address', 'addresses', 'authentication', 'best-sales', 'cart', 'category', 'cms', 'contact', 'discount',
        'guest-tracking', 'history', 'identity', 'index', 'manufacturer', 'my-account', 'new-products', 'order',
        'order-confirmation', 'order-detail', 'order-follow', 'order-return', 'order-slip', 'pagenotfound',
        'password', 'pdf-invoice', 'pdf-order-return', 'pdf-order-slip', 'prices-drop', 'product', 'registration',
        'search', 'sitemap', 'stores', 'supplier',
    ];

    /**
     * The media and priority the core gives a declared stylesheet that names
     * none (AbstractAssetManager::DEFAULT_MEDIA and DEFAULT_PRIORITY).
     */
    private const DEFAULT_MEDIA = 'all';

    private const DEFAULT_PRIORITY = 50;

    /** Where FrontController::setMedia() registers custom.css. */
    private const CUSTOM_PAGES = [['page' => 'all', 'media' => 'all', 'priority' => 1000]];

    /**
     * The names the core registers itself from the parent theme, and the one
     * it loads without a declaration: never a stylesheet declared by the
     * module.
     */
    private const RESERVED = ['custom', 'theme', 'rtl'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme_css',
            Somcp::t('Read the stylesheet of a child theme'),
            'Reads a stylesheet of a child theme of Classic or Hummingbird: custom.css, loaded on every page, or '
                . 'the one stylesheet names. Answers its css, size, largest size written, whether a previous version is '
                . 'kept, whether the theme is in use, and stylesheets: each with its pages ({page, media, priority}). '
                . 'deleted_kept names those taken out that restore_previous of somcp_update_theme_css puts back, pages '
                . 'given again; foreign_declarations and other_files what was put by hand, never opened. Read only. '
                . 'Theme from somcp_get_theme; a child is made with somcp_create_child_theme.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'stylesheet' => [
                        'type' => 'string',
                        'description' => 'The name of the stylesheet to read, as somcp_get_theme_css answers '
                            . 'stylesheets[].file (custom.css, home.css), never a path. custom.css when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_get_theme.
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'stylesheet']);
        $theme = self::theme($arguments, $errors);
        $wanted = $arguments['stylesheet'] ?? self::CUSTOM;
        // A file name, never a path: what is read is the entry of the list
        // that bears this name, never a path built from the value given.
        $named = is_string($wanted) && $wanted !== '' && strpbrk($wanted, '/\\') === false && strpos($wanted, '..') === false;
        $stylesheet = null;
        if ($named && $theme !== null) {
            foreach (self::stylesheets(self::directory(basename((string) $theme->getName())))['stylesheets'] as $listed) {
                if ($listed['file'] === $wanted) {
                    $stylesheet = $listed['file'];
                }
            }
        }
        if (!$named || ($theme !== null && $stylesheet === null)) {
            $errors[] = SomcpTool::notFound('stylesheet', 'stylesheet', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_get_theme_css', 'stylesheets[].file');
        }
        if ($errors !== [] || $theme === null || $stylesheet === null) {
            return SomcpTool::refused('read', $errors);
        }

        return SomcpTool::json(self::answer($theme, $stylesheet));
    }

    /**
     * The answer of the read for one theme. Public: somcp_update_theme_css
     * compares the worked-out fields given back with it, read again from the
     * stored file rather than from the css given, which is what changes.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param string $stylesheet the file field of an entry of stylesheets, custom.css by default
     *
     * @return array<string, mixed>
     */
    public static function answer(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $stylesheet = self::CUSTOM): array
    {
        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = self::directory(basename($name));
        $listed = self::stylesheets($dir);
        // The file read is the one the list names, custom.css when it names
        // none: the list is built from theme.yml with names the module
        // writes only.
        $read = self::CUSTOM;
        foreach ($listed['stylesheets'] as $entry) {
            if ($entry['file'] === $stylesheet) {
                $read = $entry['file'];
            }
        }
        $file = $dir . self::CSS_DIR . $read;
        $css = is_file($file) ? file_get_contents($file) : '';
        $css = is_string($css) ? $css : '';

        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'stylesheet' => $read,
            'css' => $css,
            'bytes' => strlen($css),
            'max_bytes' => self::MAX_BYTES,
            'previous_kept' => is_file($dir . self::CSS_DIR . self::previousOf($read)),
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => self::shops($name),
            'stylesheets' => $listed['stylesheets'],
            'foreign_declarations' => $listed['foreign'],
            'deleted_kept' => $listed['deleted_kept'],
            'other_files' => $listed['other'],
        ];
        // A file another tool or an FTP client left in another encoding
        // would break the JSON of the answer: its size is told, not its text.
        if (!mb_check_encoding($css, 'UTF-8')) {
            $answer['css'] = null;
            $answer['warning'] = 'The stylesheet is not text the module can read.';
        }

        return $answer;
    }

    /**
     * Every stylesheet of a child: custom.css first, then those its
     * config/theme.yml declares under assets.css, in the order written, each
     * with the pages it is loaded on. The child's assets replace the
     * parent's whole (Theme::__construct() merges with array_merge()), so
     * only the child's file is read. A declaration the module does not write
     * - a file outside assets/css/ of the child, a name it would not give, an
     * inline or remote one - is listed apart and never read.
     *
     * A stylesheet taken out leaves its text as <name>.previous.css and no
     * line of theme.yml: deleted_kept names those, so the one that can be put
     * back is known a week later. Whatever else the folder holds is named in
     * other, never opened.
     *
     * @param string $dir the child's folder, with its trailing slash
     *
     * @return array{stylesheets: array<int, array<string, mixed>>, foreign: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other: array<int, string>}
     */
    public static function stylesheets(string $dir): array
    {
        $config = SomcpToolCreateChildTheme::readConfig($dir . 'config/theme.yml') ?? [];
        $declared = $config['assets']['css'] ?? [];
        $files = [self::CUSTOM => ['file' => self::CUSTOM, 'pages' => self::CUSTOM_PAGES, 'declared' => false]];
        $foreign = [];
        foreach (is_array($declared) ? $declared : [] as $page => $entries) {
            foreach (is_array($entries) ? $entries : [] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $path = $entry['path'] ?? null;
                $file = is_string($path) && strpos($path, self::CSS_DIR) === 0 ? substr($path, strlen(self::CSS_DIR)) : '';
                if (!self::ownName($file) || array_key_exists('inline', $entry) || array_key_exists('server', $entry)) {
                    $foreign[] = ['page' => (string) $page, 'id' => $entry['id'] ?? null, 'path' => $path];
                    continue;
                }
                if (!isset($files[$file])) {
                    $files[$file] = ['file' => $file, 'pages' => [], 'declared' => true];
                }
                $files[$file]['pages'][] = [
                    'page' => (string) $page,
                    'media' => is_string($entry['media'] ?? null) ? $entry['media'] : self::DEFAULT_MEDIA,
                    'priority' => is_numeric($entry['priority'] ?? null) ? (int) $entry['priority'] : self::DEFAULT_PRIORITY,
                ];
            }
        }

        $stylesheets = [];
        $known = [];
        foreach ($files as $file => $sheet) {
            $file = (string) $file;
            $known[$file] = true;
            $known[self::previousOf($file)] = true;
            $path = $dir . self::CSS_DIR . $file;
            $size = is_file($path) ? filesize($path) : false;
            // Declared but missing: the core then looks for the same path in
            // the parent, then at the root of the shop.
            $sheet['bytes'] = $size !== false ? $size : null;
            $sheet['previous_kept'] = is_file($dir . self::CSS_DIR . self::previousOf($file));
            $stylesheets[] = $sheet;
        }

        $deleted = [];
        $other = [];
        $cssDir = $dir . self::CSS_DIR;
        $names = is_dir($cssDir) ? scandir($cssDir) : [];
        foreach (is_array($names) ? $names : [] as $name) {
            // index.php only keeps the folder from being listed, as
            // somcp_list_theme_files leaves it out.
            if (isset($known[$name]) || in_array($name, ['.', '..', 'index.php'], true)) {
                continue;
            }
            $of = preg_match('/^([a-z0-9-]{1,64})\.previous\.css$/D', $name, $match) === 1 ? $match[1] . '.css' : '';
            if (self::ownName($of) && !file_exists($cssDir . $of)) {
                $deleted[] = $of;
            } else {
                // A name is whatever the server accepts: one that is not
                // text would break the JSON of the answer.
                $other[] = mb_check_encoding($name, 'UTF-8') ? $name : (string) mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
            }
        }

        return ['stylesheets' => $stylesheets, 'foreign' => $foreign, 'deleted_kept' => $deleted, 'other' => $other];
    }

    /**
     * Whether a file name is one the module writes in assets/css/ of a
     * child: lower-case letters, digits and dashes, never a name the core
     * registers itself nor a kept previous version.
     */
    public static function ownName(string $file): bool
    {
        // D: without it $ also takes a line break at the end of the name,
        // which now also comes from a file found on the disk.
        return preg_match('/^([a-z0-9-]{1,64})\.css$/D', $file, $match) === 1 && !in_array($match[1], self::RESERVED, true);
    }

    /**
     * The file that keeps the previous version of a stylesheet:
     * custom.previous.css for custom.css.
     */
    public static function previousOf(string $file): string
    {
        return substr($file, 0, -strlen('.css')) . '.previous.css';
    }

    /**
     * The theme a call names, the shop's own when it names none, or null with
     * the reason in $errors. Shared with the tool that writes the stylesheet,
     * so both refuse the same themes in the same words.
     *
     * The name is only compared with the installed themes, never used to
     * build a path: the theme returned is the repository's, and so is the
     * folder read.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null
     */
    public static function theme(array $arguments, array &$errors): ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme
    {
        $given = $arguments['theme'] ?? null;
        if ($given !== null && (!is_string($given) || trim($given) === '')) {
            $errors[] = 'theme: the technical name of a theme, as the name field of somcp_get_theme';

            return null;
        }
        $wanted = $given !== null ? trim($given) : (string) Somcp::currentShop()->theme_name;

        $theme = null;
        try {
            foreach (SomcpToolGetTheme::repository()->getList() as $installed) {
                if ($installed instanceof PrestaShop\PrestaShop\Core\Addon\Theme\Theme
                    && (string) $installed->getName() === $wanted
                ) {
                    $theme = $installed;
                    break;
                }
            }
        } catch (Exception $e) {
            $theme = null;
        }
        if ($theme === null) {
            $errors[] = SomcpTool::notFound('theme', 'theme', $wanted, 'somcp_get_theme', 'name');

            return null;
        }
        // Classic and Hummingbird themselves are refused too: their files are
        // replaced by every update of PrestaShop, a child's are not.
        if ((string) $theme->get('parent', '') === '' || !SomcpToolCreateChildTheme::official($theme)) {
            $errors[] = 'theme: only the child themes of Classic and Hummingbird are read and written by the '
                . 'module - make one with somcp_create_child_theme';

            return null;
        }

        return $theme;
    }

    /**
     * The theme of a write, given by name or as the theme object this read
     * answers, or null with the reason in $errors. The object's name names
     * the theme, by theme(); every other key of it is compared with the
     * theme's card and refused when it differs, since the write never
     * changes it. One function, so the read and the write name a theme the
     * same way.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null
     */
    public static function givenBack(array $arguments, array &$errors): ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme
    {
        $given = $arguments['theme'] ?? null;
        if (!is_array($given)) {
            return self::theme($arguments, $errors);
        }
        $theme = self::theme(['theme' => $given['name'] ?? ''], $errors);
        if ($theme === null) {
            return null;
        }
        $card = SomcpToolGetTheme::describe($theme);
        foreach ($given as $key => $value) {
            $key = (string) $key;
            if ($key !== 'name' && (!array_key_exists($key, $card) || $value !== $card[$key])) {
                $errors[] = 'theme.' . $key . ': not changed by this tool';
            }
        }

        return $theme;
    }

    /**
     * The folder of an installed theme under themes/, from the bare name of
     * its folder. Public: the tool that writes the stylesheet writes there.
     *
     * @param string $folder basename() of the theme's name
     *
     * @return string
     */
    public static function directory(string $folder): string
    {
        return rtrim((string) _PS_ALL_THEMES_DIR_, '/') . '/' . $folder . '/';
    }

    /**
     * The shops using a theme: its stylesheet is one file shared by all of
     * them, so a change shows on each. Public: the tool that writes the
     * stylesheet warns about the same shops.
     *
     * @param string $name
     *
     * @return array<int, int>
     */
    public static function shops(string $name): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'shop` WHERE `theme_name` = \'' . pSQL($name) . '\''
            . ' ORDER BY `id_shop` ASC'
        ) ?: [];

        return array_map(static function (array $row): int {
            return (int) $row['id_shop'];
        }, $rows);
    }
}

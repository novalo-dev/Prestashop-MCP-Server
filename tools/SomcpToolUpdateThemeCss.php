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
 * somcp_update_theme_css - writes a stylesheet of assets/css/ of a child
 * theme of Classic or Hummingbird, the one way an assistant changes how the
 * storefront looks: custom.css, which the storefront loads on every page over
 * the parent's theme.css, or another stylesheet, with the pages it is loaded
 * on declared in the child's config/theme.yml.
 *
 * The whole file is given each time and the version it replaces is kept
 * beside it, so one call puts it back. No template, no script and no other
 * theme is ever written: the theme is looked up and refused by
 * somcp_get_theme_css's own rule, the path is built from the name the theme
 * repository returns and from a file name checked against one pattern, never
 * from a path of the request, and the only other files written are the
 * child's own configuration.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its refusals, the file names and the size limit are
// those of the tool that reads the stylesheet.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';

class SomcpToolUpdateThemeCss
{
    /**
     * @var array<int, string> what somcp_get_theme_css works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['bytes', 'max_bytes', 'previous_kept', 'in_use', 'shops', 'warning', 'stylesheets', 'foreign_declarations', 'deleted_kept', 'other_files'];

    /** @var array<int, string> StylesheetManager::$valid_media, the same on 8.0 to 9.2. */
    private const MEDIA = ['all', 'braille', 'embossed', 'handheld', 'print', 'projection', 'screen', 'speech', 'tty', 'tv'];

    /** The media and priority the core gives a declaration that names none. */
    private const DEFAULT_MEDIA = 'all';

    private const DEFAULT_PRIORITY = 50;

    private const MAX_PRIORITY = 1000;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_css',
            Somcp::t('Change the stylesheet of a child theme'),
            'Writes the whole of a stylesheet of a child theme of Classic or Hummingbird, loaded by the '
                . 'storefront over the parent\'s styles: custom.css, loaded on every page, or any other stylesheet '
                . 'of the child, new or listed, with pages saying where it is loaded (required for a new one). The '
                . 'version it replaces is kept and restore_previous puts it back. Read it first with '
                . 'somcp_get_theme_css, whose answer can be given back. Show the rules and ask before calling. No '
                . '@import, no address outside the theme. Replayable: the same css and pages again change nothing. '
                . 'No other theme, template or script written.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_css returns.',
                    ],
                    'stylesheet' => [
                        'type' => 'string',
                        'description' => 'The stylesheet to write, as somcp_get_theme_css answers '
                            . 'stylesheets[].file, never a path: a-z, 0-9 and -, 64 at most, then .css, not theme or '
                            . 'rtl. Not listed: created. custom.css when left out.',
                    ],
                    'pages' => [
                        'type' => 'array',
                        'description' => 'Where the stylesheet is loaded, replacing its declarations, each page once. '
                            . 'Required for a new stylesheet; left out, an existing one keeps its pages. Not with '
                            . 'custom.css, loaded on every page.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'page' => [
                                    'type' => 'string',
                                    'enum' => array_merge(['all'], SomcpToolGetThemeCss::PAGES),
                                    'description' => 'all, or the page the stylesheet is loaded on.',
                                ],
                                'media' => [
                                    'type' => 'string',
                                    'enum' => self::MEDIA,
                                    'description' => 'The media it applies to. all when left out.',
                                ],
                                'priority' => [
                                    'type' => 'integer',
                                    'minimum' => 0,
                                    'maximum' => self::MAX_PRIORITY,
                                    'description' => 'Its place among the stylesheets of the page, the higher the '
                                        . 'later. 50 when left out.',
                                ],
                            ],
                            'required' => ['page'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'css' => [
                        'type' => 'string',
                        'description' => 'The whole new content of the stylesheet, 100000 bytes at most, UTF-8; '
                            . 'every url() relative to the theme, such as url(../img/x.png). Left out with '
                            . 'restore_previous.',
                    ],
                    'restore_previous' => [
                        'type' => 'boolean',
                        'description' => 'true puts back the version kept before the last write, and keeps the '
                            . 'current one in its place, so a second call undoes the first. Not with css.',
                    ],
                ] + self::computedProperties(),
                'required' => ['theme'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as a layout saved on
            // Theme & Logo: the edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes')
        );
    }

    /**
     * The worked-out fields of the read, described so it can be given back.
     *
     * @return array<string, array<string, string>>
     */
    private static function computedProperties(): array
    {
        $properties = [];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.'];
        }

        return $properties;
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

        $errors = SomcpTool::unknownFields($arguments, array_merge(['theme', 'stylesheet', 'pages', 'css', 'restore_previous'], self::COMPUTED));

        $theme = null;
        if (!array_key_exists('theme', $arguments) || $arguments['theme'] === null) {
            // Required here, unlike the read: a write never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        $file = self::fileOf($arguments['stylesheet'] ?? null, $errors);
        // fileOf() already allows a bare name only; basename() keeps every
        // path below built from a name that cannot leave assets/css/.
        $file = $file !== null ? basename($file) : null;
        $pages = self::pagesOf($arguments, $file, $errors);
        self::computed($arguments, $theme, $file, $errors);

        $restore = false;
        if (array_key_exists('restore_previous', $arguments) && $arguments['restore_previous'] !== null) {
            if (!is_bool($arguments['restore_previous'])) {
                $errors[] = 'restore_previous: true or false';
            } else {
                $restore = $arguments['restore_previous'];
            }
        }

        $css = null;
        $hasCss = array_key_exists('css', $arguments) && $arguments['css'] !== null;
        if ($restore && $hasCss) {
            $errors[] = 'css: give css or restore_previous, not both';
        } elseif (!$restore) {
            if (!$hasCss) {
                $errors[] = 'css: required - the whole new stylesheet, or restore_previous: true';
            } elseif (!is_string($arguments['css'])) {
                $errors[] = 'css: the whole stylesheet as text';
            } else {
                $css = $arguments['css'];
                $errors = array_merge($errors, self::problems($css));
            }
        }

        $dir = null;
        $stored = null;
        if ($theme !== null && $file !== null) {
            // The folder is the bare name the repository gave, never a path.
            $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
            if ($restore && !is_file($dir . SomcpToolGetThemeCss::CSS_DIR . SomcpToolGetThemeCss::previousOf($file))) {
                $errors[] = 'restore_previous: no earlier version is kept for this stylesheet';
            }
            foreach (SomcpToolGetThemeCss::stylesheets($dir)['stylesheets'] as $listed) {
                if ($listed['file'] === $file) {
                    $stored = $listed['pages'];
                }
            }
            // A file declared nowhere is never loaded: a new one says where.
            if ($stored === null && ($arguments['pages'] ?? null) === null) {
                $errors[] = 'pages: required for the new stylesheet ' . $file . ' - the pages it is loaded on';
            }
        }

        if ($errors !== [] || $theme === null || $dir === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $path = $dir . SomcpToolGetThemeCss::CSS_DIR . $file;
        $previousFile = $dir . SomcpToolGetThemeCss::CSS_DIR . SomcpToolGetThemeCss::previousOf($file);
        $current = is_file($path) ? file_get_contents($path) : '';
        $current = is_string($current) ? $current : '';

        if ($restore) {
            $kept = file_get_contents($previousFile);
            if (!is_string($kept)) {
                return self::failed($idEmployee);
            }
            $css = $kept;
        }
        if ($css === null) {
            return self::failed($idEmployee);
        }

        $sameCss = !$restore && $css === $current && is_file($path);
        $samePages = $pages === null || $pages === $stored;
        if ($sameCss && $samePages) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => self::card($theme),
                'stylesheet' => $file,
                'reason' => 'The stylesheet already holds this text' . ($pages !== null ? ' and is loaded on these pages.' : '.'),
            ]);
        }

        // A restore keeps the text it replaces even when the file was
        // missing, so the next restore undoes it. The same text is not
        // written again: the version kept stays the one before it.
        if (!$sameCss && !self::write($dir, $file, $css, $current, is_file($path) || $restore)) {
            return self::failed($idEmployee);
        }
        if (!$samePages && !self::writeDeclarations($dir, (string) $theme->getName(), $file, $pages)) {
            return self::failed($idEmployee);
        }

        // The combined files of Performance keep the old rules until they are
        // built again.
        if (Configuration::get('PS_CSS_THEME_CACHE')) {
            Media::clearCache();
        }
        // The list of the stylesheets of a page is given to it through the
        // templates, which keep the old one until they are compiled again.
        if (!$samePages) {
            Tools::clearSmartyCache();
        }

        $name = (string) $theme->getName();
        SomcpLogger::log('theme_css_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $file . ($restore ? ' restored' : ''), '', $idEmployee);

        $answer = [
            'changed' => true,
            'theme' => self::card($theme),
            'stylesheet' => $file,
            'bytes' => strlen($css),
            'previous_bytes' => strlen($current),
            'restored' => $restore,
            'previous_kept' => is_file($previousFile),
        ];
        if ($pages !== null) {
            $answer['pages'] = $pages;
        }

        $warning = self::warning($theme);
        if ($warning !== null) {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * Where a change of a stylesheet of the child shows, when it is not just
     * this shop: the child is not its theme yet, or other shops use it too.
     * Public: somcp_delete_theme_css warns in the same words.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return string|null
     */
    public static function warning(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): ?string
    {
        $name = (string) $theme->getName();
        $warnings = [];
        $displayName = (string) $theme->get('display_name', $name);
        if ($name !== (string) Somcp::currentShop()->theme_name) {
            $warnings[] = $displayName . ' is not the theme of this shop: the change shows once it is put in place '
                . 'with somcp_use_theme.';
        }
        $idShop = Somcp::currentShopId();
        $others = array_values(array_filter(SomcpToolGetThemeCss::shops($name), static function (int $id) use ($idShop): bool {
            return $id !== $idShop;
        }));
        if ($others !== []) {
            $warnings[] = 'Shops ' . implode(', ', $others) . ' use this theme too: they show the change as well.';
        }

        return $warnings !== [] ? implode(' ', $warnings) : null;
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds: the shop sets it, a value given cannot be written. Compared
     * with the read made again, so bytes is that of the stored file, not of
     * the css given; with no theme to read, every one given is refused.
     *
     * @param array<string, mixed> $arguments
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param string|null $file the stylesheet written, whose read is the one given back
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
        $read = $theme !== null && $file !== null ? SomcpToolGetThemeCss::answer($theme, $file) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * The stylesheet a call writes, custom.css when it names none, or null
     * with the reason in $errors. A file name of one pattern, never a path:
     * the file written is assets/css/ of the child joined to this name.
     *
     * @param mixed $given
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    private static function fileOf($given, array &$errors): ?string
    {
        if ($given === null) {
            return SomcpToolGetThemeCss::CUSTOM;
        }
        if (is_string($given) && ($given === SomcpToolGetThemeCss::CUSTOM || SomcpToolGetThemeCss::ownName($given))) {
            return $given;
        }
        $errors[] = 'stylesheet: ' . (is_scalar($given) ? Tools::substr((string) $given, 0, 80) : 'given')
            . ' - a file name <name>.css, <name> of lower-case letters, digits and dashes, 64 at most, not theme or rtl,'
            . ' as the file field of stylesheets of somcp_get_theme_css';

        return null;
    }

    /**
     * The declarations a call gives, each with its media and priority
     * written out, or null when it gives none or with the reasons in
     * $errors. Written out, the answer and theme.yml read the same as the
     * read of somcp_get_theme_css.
     *
     * @param array<string, mixed> $arguments
     * @param string|null $file the stylesheet written
     * @param array<int, string> $errors
     *
     * @return array<int, array{page: string, media: string, priority: int}>|null
     */
    private static function pagesOf(array $arguments, ?string $file, array &$errors): ?array
    {
        if (!array_key_exists('pages', $arguments) || $arguments['pages'] === null) {
            return null;
        }
        $given = $arguments['pages'];
        if ($file === SomcpToolGetThemeCss::CUSTOM) {
            $errors[] = 'pages: custom.css is loaded on every page without a declaration - leave pages out';

            return null;
        }
        if (!is_array($given) || $given === [] || array_keys($given) !== range(0, count($given) - 1)) {
            // Removing a stylesheet takes its file too: not done by writing it.
            $errors[] = 'pages: a list of at least one {page, media, priority}';

            return null;
        }
        $pages = [];
        $seen = [];
        $valid = array_merge(['all'], SomcpToolGetThemeCss::PAGES);
        foreach ($given as $index => $entry) {
            $at = 'pages[' . $index . ']';
            if (!is_array($entry)) {
                $errors[] = $at . ': an object {page, media, priority}';
                continue;
            }
            $errors = array_merge($errors, SomcpTool::unknownFields($entry, ['page', 'media', 'priority'], [], $at . '.'));
            $page = $entry['page'] ?? null;
            if (!is_string($page) || !in_array($page, $valid, true)) {
                $errors[] = $at . '.page: ' . (is_scalar($page) ? Tools::substr((string) $page, 0, 40) : 'missing')
                    . ' - all or one of ' . implode(', ', SomcpToolGetThemeCss::PAGES);
                continue;
            }
            if (isset($seen[$page])) {
                $errors[] = $at . '.page: ' . $page . ' is given twice';
            }
            $seen[$page] = true;
            $media = $entry['media'] ?? self::DEFAULT_MEDIA;
            if (!is_string($media) || !in_array($media, self::MEDIA, true)) {
                $errors[] = $at . '.media: ' . (is_scalar($media) ? Tools::substr((string) $media, 0, 40) : 'given')
                    . ' - one of ' . implode(', ', self::MEDIA);
            }
            $priority = $entry['priority'] ?? self::DEFAULT_PRIORITY;
            if (!is_int($priority) || $priority < 0 || $priority > self::MAX_PRIORITY) {
                $errors[] = $at . '.priority: a whole number from 0 to ' . self::MAX_PRIORITY;
            }
            $pages[] = ['page' => $page, 'media' => is_string($media) ? $media : self::DEFAULT_MEDIA, 'priority' => is_int($priority) ? $priority : self::DEFAULT_PRIORITY];
        }

        return $pages;
    }

    /**
     * Why a stylesheet is refused, judged before anything is written: every
     * problem at once, so one call corrects them all.
     *
     * @param string $css
     *
     * @return array<int, string>
     */
    public static function problems(string $css): array
    {
        $problems = [];
        $bytes = strlen($css);
        if ($bytes > SomcpToolGetThemeCss::MAX_BYTES) {
            $problems[] = 'css: ' . $bytes . ' bytes, ' . SomcpToolGetThemeCss::MAX_BYTES . ' at most';
        }
        if (!mb_check_encoding($css, 'UTF-8')) {
            // The other rules read the text: on bytes that are not text they
            // would only add noise.
            $problems[] = 'css: not valid UTF-8 text';

            return $problems;
        }
        // CSS escapes (\75 rl) are read as letters by browsers: the tests run
        // on the text with them decoded, so an escaped rule is judged too.
        $decoded = (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})\s?/', static function (array $m): string {
            return mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '';
        }, $css);
        // A rule of another file, or of another site, would escape what the
        // module checks here.
        if (stripos($decoded, '@import') !== false) {
            $problems[] = 'css: @import is not taken - put the rules in this file';
        }
        if (preg_match_all('/url\(\s*([^)]*)\)/i', $decoded, $matches)) {
            foreach ($matches[1] as $raw) {
                $value = trim(trim((string) $raw), '"\'');
                $value = trim($value);
                // A scheme (https:, data:, javascript:), a host (//) or the
                // root of the server (/) all leave the theme.
                if (preg_match('#^([a-z][a-z0-9+.-]*:|/|\\\\)#i', $value)) {
                    $problems[] = 'css: url(' . Tools::substr((string) $raw, 0, 80)
                        . ') - only an address inside the theme, such as url(../img/x.png)';
                }
            }
        }
        // A stylesheet holds no markup: < could only close the style element
        // of a page that inlines it.
        if (strpos($css, '<') !== false) {
            $problems[] = 'css: no < in a stylesheet';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Writes the new text over the stylesheet and keeps the text it replaces
     * in <name>.previous.css, each through a temporary file of the same
     * folder renamed over the target, so the storefront never loads half a
     * file.
     *
     * @param string $dir the theme's folder, with its trailing slash
     * @param string $file the stylesheet, a name checked by fileOf()
     * @param string $css the new text
     * @param string $current the text it replaces
     * @param bool $keep whether the text replaced is kept as the previous one
     *
     * @return bool false as soon as a step fails, the stylesheet left as it was
     */
    private static function write(string $dir, string $file, string $css, string $current, bool $keep): bool
    {
        $cssDir = $dir . SomcpToolGetThemeCss::CSS_DIR;
        if (!is_dir($cssDir) && !@mkdir($cssDir, 0755, true)) {
            return false;
        }
        $suffix = bin2hex(random_bytes(8));
        $newTmp = $cssDir . '.custom-' . $suffix . '.tmp';
        $previousTmp = $cssDir . '.previous-' . $suffix . '.tmp';

        // Both temporary files first: a full disk stops the call before the
        // stylesheet changes.
        $ok = file_put_contents($newTmp, $css) !== false
            && (!$keep || file_put_contents($previousTmp, $current) !== false);
        if ($ok && $keep) {
            $ok = @rename($previousTmp, $cssDir . SomcpToolGetThemeCss::previousOf($file));
        }
        if ($ok) {
            $ok = @rename($newTmp, $cssDir . $file);
        }
        foreach ([$newTmp, $previousTmp] as $left) {
            if (is_file($left)) {
                @unlink($left);
            }
        }

        return $ok;
    }

    /**
     * Replaces the declarations of a stylesheet under assets.css: in the
     * child's config/theme.yml, and in the configuration the storefront reads
     * once the theme has been put in place (config/themes/<theme>/shop<id>.json
     * and theme.json, read by ThemeRepository::getInstanceByName() instead of
     * theme.yml). Those files also hold the layouts chosen per page, so only
     * assets.css is replaced in them, every other key kept; where none exists
     * yet, the first read of the theme makes it from theme.yml. The
     * declarations of other files, foreign ones included, stay as they are.
     *
     * Public: somcp_delete_theme_css removes a stylesheet's declarations
     * through here, given no page, so one place writes them.
     *
     * @param string $dir the child's folder, with its trailing slash
     * @param string $name the theme's name, as the repository gave it
     * @param string $file the stylesheet, a name checked by fileOf() or listed by somcp_get_theme_css
     * @param array<int, array{page: string, media: string, priority: int}> $pages none to remove every declaration
     *
     * @return bool false as soon as a write fails
     */
    public static function writeDeclarations(string $dir, string $name, string $file, array $pages): bool
    {
        $ymlFile = $dir . 'config/theme.yml';
        $config = SomcpToolCreateChildTheme::readConfig($ymlFile);
        if ($config === null) {
            return false;
        }
        $css = self::declarations(is_array($config['assets']['css'] ?? null) ? $config['assets']['css'] : [], $file, $pages);
        if (!isset($config['assets']) || !is_array($config['assets'])) {
            $config['assets'] = [];
        }
        $config['assets']['css'] = $css;
        if (file_put_contents($ymlFile, Symfony\Component\Yaml\Yaml::dump($config, 6, 2)) === false) {
            return false;
        }

        $confDir = rtrim((string) _PS_CONFIG_DIR_, '/') . '/themes/' . basename($name) . '/';
        foreach (is_dir($confDir) ? (scandir($confDir) ?: []) : [] as $entry) {
            if ($entry !== 'theme.json' && !preg_match('/^shop\d+\.json$/', $entry)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($confDir . $entry), true);
            if (!is_array($data)) {
                continue;
            }
            if (!isset($data['assets']) || !is_array($data['assets'])) {
                $data['assets'] = [];
            }
            $data['assets']['css'] = self::declarations(is_array($data['assets']['css'] ?? null) ? $data['assets']['css'] : [], $file, $pages);
            // Encoded as ThemeRepository writes it.
            if (file_put_contents($confDir . $entry, json_encode($data)) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * assets.css with every entry of a stylesheet replaced by one per page
     * given, in that order; a page left with no entry loses its key.
     *
     * @param array<mixed> $css assets.css as stored
     * @param string $file
     * @param array<int, array{page: string, media: string, priority: int}> $pages
     *
     * @return array<string, array<int, mixed>>
     */
    private static function declarations(array $css, string $file, array $pages): array
    {
        $path = SomcpToolGetThemeCss::CSS_DIR . $file;
        $kept = [];
        foreach ($css as $page => $entries) {
            foreach (is_array($entries) ? $entries : [] as $entry) {
                if (is_array($entry) && ($entry['path'] ?? null) === $path) {
                    continue;
                }
                $kept[(string) $page][] = $entry;
            }
        }
        $id = substr($file, 0, -strlen('.css'));
        foreach ($pages as $page) {
            $kept[$page['page']][] = ['id' => $id, 'path' => $path, 'media' => $page['media'], 'priority' => $page['priority']];
        }

        return $kept;
    }

    /**
     * The theme as the answer gives it. Public: somcp_delete_theme_css
     * answers it the same way.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<string, string|null>
     */
    public static function card(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $described = SomcpToolGetTheme::describe($theme);

        return [
            'name' => $described['name'],
            'display_name' => $described['display_name'],
            'parent' => $described['parent'],
        ];
    }

    /**
     * The answer when the file cannot be written. Public:
     * somcp_delete_theme_css stops on the same answer.
     *
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    public static function failed(int $idEmployee): array
    {
        return SomcpToolUpdateGeneralSettings::failed(
            [],
            'the file could not be written on the server, it was left as it was',
            $idEmployee,
            'The stylesheet',
            'somcp_get_theme_css',
            'theme_css_update_failed'
        );
    }
}

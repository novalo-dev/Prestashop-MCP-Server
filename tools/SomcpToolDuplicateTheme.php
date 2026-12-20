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
 * somcp_duplicate_theme - a copy of a child theme of Classic or Hummingbird
 * under another name, to prepare a new look no shop uses yet. The back office
 * has no such action: Design > Theme & Logo adds, exports, uses and deletes.
 *
 * Only what the tools of a child write is copied, files() says which: a file
 * put there by hand may be anything, a PHP one above all, so it is left out
 * and named. The versions kept beside the files are the history of the other
 * child, not of this one.
 *
 * The copy is made beside, in a folder whose name starts with a dot, which the
 * core does not list, then renamed: the back office never sees half a theme.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the rules of a name and the patterns of the files are
// those of the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';

class SomcpToolDuplicateTheme
{
    /** @var string the configuration of a theme, from its folder */
    public const CONFIG = 'config/theme.yml';

    /** @var int the most files a copy or an archive takes */
    private const MAX_FILES = 2000;

    /** @var int the most bytes a copy or an archive takes, in MB */
    private const MAX_MB = 100;

    /** @var int the most paths left out an answer names */
    private const MAX_NAMED = 50;

    /**
     * @var array<int, string> what the tools of a child write, by its path from the folder of the child, beside the
     *                         images and the fonts, whose patterns are those of SomcpToolListThemeFiles. No name
     *                         starts with a dot
     */
    private const WRITTEN = [
        '#^config/theme\.yml$#D',
        '#^preview\.png$#D',
        '#^assets/css/[^/.][^/]*\.css(?:\.map)?$#D',
        '#^assets/js/[^/.][^/]*\.js$#D',
        '#^(?:templates|modules/[^/.][^/]*)/(?:[^/.][^/]*/)*[^/.][^/]*\.tpl$#D',
        '#^(?:modules/[^/.][^/]*/)?mails/[^/.][^/]*/[^/.][^/]*\.(?:html|txt|tpl)$#D',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_duplicate_theme',
            Somcp::t('Duplicate a child theme'),
            'Copies a child theme of Classic or Hummingbird under another name, to prepare a new look while the shop '
                . 'keeps the one it has. Say under which name before calling. Then change the copy with the tools of a child '
                . 'theme, and put it in place with somcp_use_theme. left_out names the files put there by hand, not '
                . 'copied. Not to be retried: a second call answers that the name exists. A copy no longer wanted '
                . 'goes with somcp_delete_theme. Not for a first child (somcp_create_child_theme).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'The child theme to copy: its technical name, the name field of '
                            . 'somcp_get_theme, or the theme object a tool of a child theme returns.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'The technical name of the copy, also its folder: lower-case letters, '
                            . 'digits, - and _, 64 characters at most, for example classic-child-2. A name an '
                            . 'installed theme has is refused.',
                    ],
                    'display_name' => [
                        'type' => 'string',
                        'description' => 'The name shown on the card of Design > Theme & Logo, 1 to 64 characters. '
                            . 'The one of the child followed by " copy" when left out.',
                    ],
                ],
                'required' => ['theme', 'name'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // A theme more in the list: the add right on the themes page, as
            // somcp_create_child_theme.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminThemes')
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
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was created.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['theme', 'name', 'display_name']);
        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        // A folder is named from it: a bare name, whatever the call gives.
        $name = basename(SomcpToolCreateChildTheme::nameOf($arguments, $errors));
        $displayName = SomcpToolCreateChildTheme::displayNameOf($arguments, $errors);

        $config = null;
        $found = null;
        $from = '';
        if ($theme !== null) {
            // The folder is the bare name the repository gave, never a path.
            $from = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
            $config = SomcpToolCreateChildTheme::readConfig($from . self::CONFIG);
            if ($config === null) {
                $errors[] = 'theme: its config/theme.yml cannot be read';
            }
            $found = self::files($from);
            $large = self::tooLarge($found);
            if ($large !== null) {
                $errors[] = $large;
            }
        }
        if ($errors !== [] || $theme === null || $config === null || $found === null) {
            return SomcpTool::refused('created', $errors);
        }

        $source = (string) $theme->getName();
        // Cut so the name of the copy is one display_name would take.
        $shown = (string) ($config['display_name'] ?? $source);
        $copied = $config;
        $copied['name'] = $name;
        $copied['display_name'] = $displayName ?? Tools::substr($shown, 0, 59) . ' copy';

        $dir = SomcpToolGetThemeCss::directory($name);
        $aside = SomcpToolGetThemeCss::directory('.' . $name . '-' . bin2hex(random_bytes(4)));
        $copy = null;
        $problems = [];
        if (self::write($from, $aside, $found['files'], $copied) && @rename(rtrim($aside, '/'), rtrim($dir, '/'))) {
            [$copy, $problems] = SomcpToolCreateChildTheme::readBack($name);
            if ($copy === null || $problems !== []) {
                Tools::deleteDirectory($dir);
            }
        } else {
            Tools::deleteDirectory($aside);
        }
        if ($copy === null || $problems !== []) {
            $reason = implode('; ', $problems);
            SomcpLogger::log('theme_duplicate_failed', SomcpLogger::OUTCOME_FAILURE, $source . ' ' . $name . ' ' . Tools::substr($reason, 0, 200), '', $idEmployee);

            return SomcpTool::text($reason === ''
                ? 'The copy could not be written on the server. Nothing was created.'
                : 'The copy is not a theme PrestaShop takes: ' . $reason . '. Nothing was created.', true);
        }
        SomcpLogger::log('theme_duplicated', SomcpLogger::OUTCOME_SUCCESS, $source . ' ' . $name, '', $idEmployee);

        $answer = [
            'created' => true,
            'theme' => SomcpToolGetTheme::describe($copy),
            'copied_from' => $source,
            'in_use' => false,
            'files' => count($found['files']),
            'bytes' => self::files($dir)['bytes'],
        ] + self::leftOut($found) + [
            'next' => 'Change it with the tools of a child theme, then put it in place with somcp_use_theme.',
        ];
        $wordings = self::wordings($source);
        $warning = implode(' ', array_filter([
            self::layoutsApart($source, $config)
                ? 'The layouts chosen page by page in Design > Theme & Logo are not in the copy: choose them again once it is in use.'
                : null,
            $wordings > 0 ? $wordings . ' ' . ($wordings === 1 ? 'wording' : 'wordings') . ' translated for ' . $source . ' stay with it.' : null,
        ]));
        if ($warning !== '') {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The files of a child its tools write, sorted, and what else is in its
     * folder: one rule, for the copy and for the archive. A symbolic link is
     * never followed, the versions kept before a write are counted alone, and
     * index.php, which only keeps a folder from being listed, is not told.
     *
     * @param string $dir the folder of the child, with its slash at the end
     *
     * @return array{files: array<int, string>, bytes: int, left_out: array<int, string>, kept: int} paths from that folder
     */
    public static function files(string $dir): array
    {
        // A call of a batch may follow one that wrote a file.
        clearstatcache();
        $files = [];
        $leftOut = [];
        $bytes = 0;
        $kept = 0;
        $folders = [''];
        while ($folders !== []) {
            $folder = array_shift($folders);
            foreach (scandir($dir . $folder) ?: [] as $name) {
                if (in_array($name, ['.', '..', 'index.php'], true)) {
                    continue;
                }
                $path = $folder . $name;
                // A kept version first: pin.previous.png is a name an image
                // could have too.
                $keptOf = (string) preg_replace('/\.previous(?=(?:\.[a-z0-9]+)?$)/D', '', $path);
                if (is_link($dir . $path)) {
                    $leftOut[] = $path;
                } elseif (is_dir($dir . $path)) {
                    $folders[] = $path . '/';
                } elseif ($keptOf !== $path && self::written($keptOf)) {
                    ++$kept;
                } elseif (self::written($path)) {
                    $files[] = $path;
                    $bytes += (int) filesize($dir . $path);
                } else {
                    $leftOut[] = $path;
                }
            }
        }
        sort($files, SORT_STRING);
        sort($leftOut, SORT_STRING);

        return ['files' => $files, 'bytes' => $bytes, 'left_out' => $leftOut, 'kept' => $kept];
    }

    /**
     * Whether a file of a child is one its tools write, by its path.
     *
     * @param string $path from the folder of the child
     *
     * @return bool
     */
    private static function written(string $path): bool
    {
        foreach (self::WRITTEN as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }
        $parts = explode('/', $path);

        return count($parts) === 3 && $parts[0] === 'assets' && isset(SomcpToolListThemeFiles::FOLDERS[$parts[1]])
            && preg_match(SomcpToolListThemeFiles::FOLDERS[$parts[1]], $parts[2]) === 1;
    }

    /**
     * Why a child is too large to be copied or archived in one call, or null.
     *
     * @param array{files: array<int, string>, bytes: int, left_out: array<int, string>, kept: int} $found as files() gives it
     *
     * @return string|null
     */
    public static function tooLarge(array $found): ?string
    {
        $count = count($found['files']);
        if ($count <= self::MAX_FILES && $found['bytes'] <= self::MAX_MB * 1048576) {
            return null;
        }

        return 'theme: ' . $count . ' files (' . (int) ceil($found['bytes'] / 1048576) . ' MB) - ' . self::MAX_FILES . ' files and '
            . self::MAX_MB . ' MB at most';
    }

    /**
     * What an answer says of the files left out: their paths, cut to
     * MAX_NAMED, how many there are, and how many kept versions.
     *
     * @param array{files: array<int, string>, bytes: int, left_out: array<int, string>, kept: int} $found as files() gives it
     *
     * @return array{left_out: array<int, string>, left_out_count: int, previous_left_out: int}
     */
    public static function leftOut(array $found): array
    {
        return [
            'left_out' => array_map([SomcpToolListThemeEmails::class, 'readable'], array_slice($found['left_out'], 0, self::MAX_NAMED)),
            'left_out_count' => count($found['left_out']),
            'previous_left_out' => $found['kept'],
        ];
    }

    /**
     * How many wordings were translated for a theme alone: they are in the
     * database under its name, not in its folder.
     *
     * @param string $name
     *
     * @return int
     */
    public static function wordings(string $name): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'translation` WHERE `theme` = \'' . pSQL($name) . '\''
        );
    }

    /**
     * Whether a shop chose layouts for this theme that its theme.yml has not:
     * Choose layouts writes them in the copy of the configuration the core
     * keeps for each shop.
     *
     * @param string $name
     * @param array<string, mixed> $config its theme.yml
     *
     * @return bool
     */
    private static function layoutsApart(string $name, array $config): bool
    {
        $own = $config['theme_settings']['layouts'] ?? [];
        foreach (glob(rtrim((string) _PS_CONFIG_DIR_, '/') . '/themes/' . basename($name) . '/shop*.json') ?: [] as $file) {
            $kept = json_decode((string) file_get_contents($file), true);
            $layouts = $kept['theme_settings']['layouts'] ?? null;
            foreach (is_array($layouts) ? $layouts : [] as $page => $layout) {
                if (!is_array($own) || ($own[$page] ?? null) !== $layout) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Writes the copy, its theme.yml apart: false as soon as one file fails.
     *
     * @param string $from the folder of the child, with its slash at the end
     * @param string $to the folder of the copy, which is not there yet
     * @param array<int, string> $files the paths files() gives
     * @param array<string, mixed> $config the theme.yml of the copy
     *
     * @return bool
     */
    private static function write(string $from, string $to, array $files, array $config): bool
    {
        foreach ($files as $path) {
            $folder = dirname($to . $path);
            if (!is_dir($folder) && !@mkdir($folder, 0755, true)) {
                return false;
            }
            if ($path === self::CONFIG) {
                $yaml = Symfony\Component\Yaml\Yaml::dump($config, 6, 2);
                if (@file_put_contents($to . $path, $yaml) !== strlen($yaml)) {
                    return false;
                }
            } elseif (!@copy($from . $path, $to . $path) || filesize($to . $path) !== filesize($from . $path)) {
                // A full disk may leave a file cut short.
                return false;
            }
        }

        return true;
    }
}

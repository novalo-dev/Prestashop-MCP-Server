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
 * somcp_list_theme_templates - lists the templates a child theme of Classic
 * or Hummingbird shows the shop with: those of its parent, and those it has
 * of its own, with what differs. The back office has no screen for it: an
 * integrator compares the folders of the two themes.
 *
 * Smarty looks in templates/ of the theme in use, then in templates/ of its
 * parent: a file of the child replaces the parent's at the same path, whole.
 * Both folders are read on the disk, never from a list kept here, since the
 * same theme changes from one PrestaShop to the next. Their paths are built
 * from the themes, never from a value given.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its folder and the name of a kept version are those of
// the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';

class SomcpToolListThemeTemplates
{
    /**
     * @var string a folder of a template: one pattern, read by every tool of
     *             the templates, so a path the list gives is one they take.
     *             D: without it, $ also matches before a line feed
     */
    public const FOLDER_PATTERN = '/^[a-zA-Z0-9_][a-zA-Z0-9_-]{0,63}$/D';

    /** @var string The file name of a template, as FOLDER_PATTERN. */
    public const NAME_PATTERN = '/^[a-zA-Z0-9_][a-zA-Z0-9_-]{0,127}\.tpl$/D';

    /** @var int Folders a template may be under. */
    public const MAX_FOLDERS = 4;

    /** @var string The name given to the root of templates/ among the folders. */
    private const ROOT = '.';

    /** @var array<int, string> the first-level folders whose templates stay the parent's */
    private const PARENT_FOLDERS = ['checkout', 'customer'];

    /**
     * @var array<int, string> the templates drawn on the checkout and the account from elsewhere: the
     *                         fields of every form, their errors, the password rules and the account menu
     */
    private const PARENT_TEMPLATES = [
        '_partials/form-fields.tpl',
        '_partials/form-errors.tpl',
        '_partials/password-policy-template.tpl',
        'components/password-policy-template.tpl',
        'components/account-menu.tpl',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_theme_templates',
            Somcp::t('List the templates of a child theme'),
            'Lists the templates a child theme of Classic or Hummingbird shows the shop with: its parent\'s, read and '
                . 'never written, and its own. state: parent, same (a copy to take out: it no longer follows the '
                . 'parent\'s updates), changed or new. parent_only ones (checkout, account) stay the parent\'s: '
                . 'restyle them with somcp_update_theme_css. Read only. A text, picture or link of a storefront '
                . 'module is changed with the tools of that module. Text of one: somcp_get_theme_template; to change '
                . 'one: somcp_update_theme_template; images and fonts: somcp_list_theme_files; '
                . 'layout of each page: somcp_get_theme.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'folder' => [
                        'type' => 'string',
                        'description' => 'Only one first-level folder of templates/, as folders[].folder of the '
                            . 'answer (catalog, layouts), or . for the root. All when left out.',
                    ],
                    'in_child' => [
                        'type' => 'boolean',
                        'description' => 'True for the templates the child has a file for, false for those it takes '
                            . 'from its parent. Both when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_list_theme_files.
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'folder', 'in_child']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $inChild = $arguments['in_child'] ?? null;
        if ($inChild !== null && !is_bool($inChild)) {
            $errors[] = 'in_child: true or false';
        }

        // A call of a batch may follow one that wrote a template: sizes are
        // read from the disk, not from what PHP remembers of it.
        clearstatcache();
        $found = ['templates' => [], 'deleted_kept' => [], 'other_files' => []];
        if ($theme !== null) {
            $found = self::templates($theme);
        }
        $folders = self::folders($found['templates']);
        $asked = $arguments['folder'] ?? null;
        if ($asked !== null && (!is_string($asked) || ($theme !== null && !in_array($asked, array_column($folders, 'folder'), true)))) {
            $errors[] = SomcpTool::notFound('folder', 'template folder', is_scalar($asked) ? (string) $asked : 'given', 'somcp_list_theme_templates', 'folders[].folder');
        }
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        $kept = static function (string $path) use ($asked): bool {
            return $asked === null || self::folderOf($path) === $asked;
        };
        $templates = array_values(array_filter($found['templates'], static function (array $entry) use ($kept, $inChild): bool {
            return $kept($entry['template']) && ($inChild === null || ($entry['state'] !== 'parent') === $inChild);
        }));
        $name = (string) $theme->getName();

        return SomcpTool::json([
            'theme' => SomcpToolGetTheme::describe($theme),
            'parent' => (string) $theme->get('parent', ''),
            'folders' => $folders,
            'templates' => $templates,
            'returned' => count($templates),
            'deleted_kept' => array_values(array_filter($found['deleted_kept'], $kept)),
            'other_files' => array_values(array_filter($found['other_files'], $kept)),
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
        ]);
    }

    /**
     * Whether a template stays the parent's: the checkout and the account,
     * where a template that no longer follows PrestaShop costs orders, under
     * a folder named after a language too, and the templates those pages draw
     * from elsewhere. One rule, read by every tool of the templates: the list
     * says it, and none of them writes such a template.
     *
     * The case is ignored: on a case-insensitive file system Checkout/ is the
     * same folder.
     *
     * @param string $template its path under templates/, as catalog/product.tpl
     *
     * @return bool
     */
    public static function parentOnly(string $template): bool
    {
        // TemplateFinder looks in a folder named after the locale first.
        $path = strtolower((string) preg_replace('#^[a-z]{2}-[a-z]{2}/#i', '', $template));

        return in_array($path, self::PARENT_TEMPLATES, true)
            || (strpos($path, '/') !== false && in_array(self::folderOf($path), self::PARENT_FOLDERS, true));
    }

    /**
     * Whether a path can be one of a template: its folders, MAX_FOLDERS at
     * most, then its file, each of its pattern, so never out of templates/
     * nor a kept version, whose name holds a second dot. One rule, for what a
     * tool writes and for what a template names.
     *
     * @param string $template its path under templates/, as catalog/product.tpl
     *
     * @return bool
     */
    public static function wellNamed(string $template): bool
    {
        $folders = explode('/', $template);
        $file = (string) array_pop($folders);
        if (count($folders) > self::MAX_FOLDERS || preg_match(self::NAME_PATTERN, $file) !== 1) {
            return false;
        }
        foreach ($folders as $folder) {
            if (preg_match(self::FOLDER_PATTERN, $folder) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether PrestaShop draws a template for its name alone, with no other
     * template naming it, as TemplateFinder looks for it: the one of a
     * product, a category, a brand, a supplier or a page (product-12.tpl), the
     * one of a list, and any template under the folder of a language.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $template its path under templates/
     *
     * @return bool
     */
    public static function drawnByName(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template): bool
    {
        $path = (string) preg_replace('#^[a-z]{2}-[a-z]{2}/#i', '', $template);
        if (preg_match('#^(?:catalog/product-\d+|catalog/listing/(?:category|manufacturer|supplier)-\d+|cms/(?:page|category)-\d+'
            . '|catalog/listing/(?:search|prices?-drop|best-sales?|new-products))\.tpl$#D', $path) === 1) {
            return true;
        }

        return $path !== $template && (self::entry($theme, $path)['state'] ?? null) !== null;
    }

    /**
     * The templates the child has a file for, by path.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array<int, string>
     */
    public static function ofChild(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        return self::read(self::directories($theme)['child'])['templates'];
    }

    /**
     * The entry of one template, as the list gives it, or null when neither
     * theme has it nor a kept version of it. Shared with the read and, after
     * it, every tool of one template, so they all say the same of it.
     *
     * previous_kept is always there, and true too for a template of the child
     * that is gone and whose kept version is still there (deleted_kept in the
     * list). state is null when that kept version is all that is left.
     *
     * The path is compared with those found on the disk, never used to reach
     * a file: the template of the entry is the one to build a path from.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $template its path under templates/, as catalog/product.tpl
     *
     * @return array<string, mixed>|null
     */
    public static function entry(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template): ?array
    {
        // A call of a batch may follow one that wrote a template.
        clearstatcache();
        $found = self::templates($theme);
        $gone = null;
        foreach ($found['deleted_kept'] as $path) {
            if ($path === $template) {
                $gone = $path;
            }
        }
        foreach ($found['templates'] as $entry) {
            if ($entry['template'] === $template) {
                return $entry + ['previous_kept' => $gone !== null];
            }
        }

        return $gone === null ? null : [
            'template' => $gone,
            'bytes' => 0,
            'state' => null,
            'parent_only' => self::parentOnly($gone),
            'previous_kept' => true,
        ];
    }

    /**
     * The templates/ folders of a child and of its parent, each with its
     * slash at the end, built from the themes and never from a value given.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array{child: string, parent: string}
     */
    public static function directories(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        return [
            'child' => SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . 'templates/',
            'parent' => SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', ''))) . 'templates/',
        ];
    }

    /**
     * Every template of a child and of its parent, sorted by path, with the
     * child's kept versions whose template is gone and its other files.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array{templates: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other_files: array<int, string>}
     */
    private static function templates(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        ['child' => $childDir, 'parent' => $parentDir] = self::directories($theme);
        $child = self::read($childDir);
        $parent = self::read($parentDir);

        $paths = array_unique(array_merge($child['templates'], $parent['templates']));
        sort($paths, SORT_STRING);
        $ofChild = array_flip($child['templates']);
        $ofParent = array_flip($parent['templates']);
        $kept = array_flip($child['kept']);

        $templates = [];
        foreach ($paths as $path) {
            $own = isset($ofChild[$path]);
            if (!$own) {
                $state = 'parent';
            } elseif (!isset($ofParent[$path])) {
                $state = 'new';
            } else {
                $state = self::sameFile($childDir . $path, $parentDir . $path) ? 'same' : 'changed';
            }
            $entry = [
                'template' => $path,
                'bytes' => (int) filesize(($own ? $childDir : $parentDir) . $path),
                'state' => $state,
                'parent_only' => self::parentOnly($path),
            ];
            // Only when true: the list is long, and it is false for nearly all.
            if ($own && isset($kept[$path])) {
                $entry['previous_kept'] = true;
            }
            $templates[] = $entry;
        }

        return [
            'templates' => $templates,
            'deleted_kept' => array_values(array_diff($child['kept'], $child['templates'])),
            'other_files' => $child['other'],
        ];
    }

    /**
     * What a templates/ folder holds, by path under it: the templates, the
     * templates a kept version is there for, and anything else, named only. A
     * folder is named with a slash at its end when it is not entered: a
     * symbolic link, a name off the pattern, or one too deep.
     *
     * @param string $root with its slash at the end
     * @param string $under the folder read, '' for the root, or with its slash at the end
     * @param int $depth folders $under is made of
     *
     * @return array{templates: array<int, string>, kept: array<int, string>, other: array<int, string>}
     */
    private static function read(string $root, string $under = '', int $depth = 0): array
    {
        $found = ['templates' => [], 'kept' => [], 'other' => []];
        $dir = $root . $under;
        $names = is_dir($dir) && !is_link(rtrim($dir, '/')) ? scandir($dir) : [];
        $names = is_array($names) ? $names : [];
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            if ($name === '.' || $name === '..' || $name === 'index.php') {
                continue;
            }
            $path = $under . $name;
            if (is_dir($dir . $name)) {
                if (is_link($dir . $name) || $depth >= self::MAX_FOLDERS || preg_match(self::FOLDER_PATTERN, $name) !== 1) {
                    $found['other'][] = $path . '/';
                    continue;
                }
                foreach (self::read($root, $path . '/', $depth + 1) as $kind => $paths) {
                    $found[$kind] = array_merge($found[$kind], $paths);
                }
                continue;
            }
            if (is_link($dir . $name) || !is_file($dir . $name)) {
                $found['other'][] = $path;
                continue;
            }
            $keptOf = preg_match('/^(.+)\.previous\.tpl$/D', $name, $match) === 1 ? $match[1] . '.tpl' : '';
            if (preg_match(self::NAME_PATTERN, $name) === 1) {
                $found['templates'][] = $path;
            } elseif (preg_match(self::NAME_PATTERN, $keptOf) === 1 && SomcpToolListThemeFiles::previousOf($keptOf) === $name) {
                $found['kept'][] = $under . $keptOf;
            } else {
                $found['other'][] = $path;
            }
        }

        return $found;
    }

    /**
     * The first-level folders of the templates, with how many each holds and
     * how many of them the child has a file for.
     *
     * @param array<int, array<string, mixed>> $templates
     *
     * @return array<int, array{folder: string, count: int, in_child: int}>
     */
    private static function folders(array $templates): array
    {
        $folders = [];
        foreach ($templates as $entry) {
            $folder = self::folderOf((string) $entry['template']);
            if (!isset($folders[$folder])) {
                $folders[$folder] = ['folder' => $folder, 'count' => 0, 'in_child' => 0];
            }
            ++$folders[$folder]['count'];
            if ($entry['state'] !== 'parent') {
                ++$folders[$folder]['in_child'];
            }
        }
        ksort($folders, SORT_STRING);

        return array_values($folders);
    }

    /**
     * The first-level folder of a path under templates/, ROOT when it has none.
     *
     * @param string $path
     *
     * @return string
     */
    private static function folderOf(string $path): string
    {
        $slash = strpos($path, '/');

        return $slash === false ? self::ROOT : substr($path, 0, $slash);
    }

    /**
     * Whether two files hold the same bytes.
     *
     * @param string $first
     * @param string $second
     *
     * @return bool
     */
    private static function sameFile(string $first, string $second): bool
    {
        return filesize($first) === filesize($second) && file_get_contents($first) === file_get_contents($second);
    }
}

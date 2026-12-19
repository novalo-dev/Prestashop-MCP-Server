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
 *
 * A storefront module is drawn the same way, under the name Smarty gives its
 * templates, module:<module>/<path>: the file of modules/ of the theme in use,
 * then of its parent, then of the module itself. Those are listed for one
 * module at a time, so the list does not double.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its folder and the name of a kept version are those of
// the other tools of a child theme.
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolUpdateThemeModules.php';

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

    /** @var string What the name of a template of a module starts with, as Smarty names its resource, and the name of its e-mails. */
    public const MODULE_PREFIX = 'module:';

    /** @var string The folder of a module that holds its e-mails, which are not templates. */
    private const MODULE_MAILS = 'mails/';

    /** @var string The folder of a module whose templates the back office draws. */
    private const MODULE_ADMIN = 'views/templates/admin/';

    /**
     * @var array<int, string> the templates of storefront modules the back office draws from elsewhere: a file
     *                         of the theme replaces them too, so they are never listed, read nor written
     */
    private const BACK_OFFICE_TEMPLATES = [
        'blockwishlist/views/templates/hook/displayAdminCustomers.tpl',
        'ps_facetedsearch/views/templates/hook/attribute_form.tpl',
        'ps_facetedsearch/views/templates/hook/attribute_group_form.tpl',
        'ps_facetedsearch/views/templates/hook/feature_form.tpl',
        'ps_facetedsearch/views/templates/hook/feature_value_form.tpl',
        'ps_imageslider/views/templates/hook/list.tpl',
    ];

    /** @var array<int, string> the modules whose templates all stay as they are: the consent and the checkout */
    private const PARENT_MODULES = ['psgdpr', 'ps_onepagecheckout'];

    /**
     * @var array<int, string> the pages and the links of the customer account other modules draw, in lower case:
     *                         a folder, with its slash at the end, or a template
     */
    private const PARENT_MODULE_TEMPLATES = [
        'ps_emailalerts/views/templates/front/',
        'ps_emailalerts/views/templates/hook/my-account.tpl',
        'blockwishlist/views/templates/pages/',
        'blockwishlist/views/templates/hook/displaycustomeraccount.tpl',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_theme_templates',
            Somcp::t('List the templates of a child theme'),
            'Lists the templates a child theme of Classic or Hummingbird shows the shop with, its parent\'s and its '
                . 'own; with module, those of one storefront module. state: parent, same (a copy that misses the '
                . 'updates: take it out with somcp_delete_theme_template), changed or new. parent_only ones (checkout, '
                . 'account) stay as they are: use somcp_update_theme_css. Read only. A text, picture or link of a '
                . 'module is changed with its own tools, its template only for how it is drawn. Text of one: '
                . 'somcp_get_theme_template; change one: somcp_update_theme_template.',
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
                    'module' => [
                        'type' => 'string',
                        'description' => 'Only the templates of one storefront module, as modules[].module of the '
                            . 'answer (ps_banner). Not with folder.',
                    ],
                    'in_child' => [
                        'type' => 'boolean',
                        'description' => 'True for the templates the child has a file for, those of the modules too; '
                            . 'false for those it does not change. Both when left out.',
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'folder', 'module', 'in_child']);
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
        $module = $arguments['module'] ?? null;
        $modules = [];
        if ($theme !== null) {
            foreach (self::covered($theme) as $covered) {
                $modules[$covered] = self::moduleTemplates($theme, $covered);
            }
        }
        if ($module !== null && $asked !== null) {
            $errors[] = 'folder: the folders are those of templates/ - give folder or module, not both';
        } elseif ($module !== null && (!is_string($module) || ($theme !== null && !isset($modules[$module])))) {
            $errors[] = SomcpTool::notFound('module', 'storefront module', is_scalar($module) ? (string) $module : 'given', 'somcp_list_theme_templates', 'modules[].module');
        }
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        if ($module !== null) {
            $found = $modules[$module];
        } elseif ($inChild === true && $asked === null) {
            // What the child changes is one call, its modules included.
            $found = self::ofChildOnly($theme);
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
            'modules' => self::counts($modules),
            'templates' => $templates,
            'returned' => count($templates),
            'deleted_kept' => array_values(array_filter($found['deleted_kept'], $kept)),
            'other_files' => array_values(array_filter($found['other_files'], $kept)),
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
        ]);
    }

    /**
     * What a child changes, its modules included: the templates it has a file
     * for, the kept versions whose template is gone and its other files.
     * Public: somcp_list_theme_changes puts them beside the other kinds.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array{templates: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other_files: array<int, string>}
     */
    public static function ofChildOnly(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        // A call of a batch may follow one that wrote a template.
        clearstatcache();
        $found = self::templates($theme);
        $covered = self::covered($theme);
        foreach ($covered as $module) {
            $ofModule = self::moduleTemplates($theme, $module);
            $found['templates'] = array_merge($found['templates'], $ofModule['templates']);
            $found['deleted_kept'] = array_merge($found['deleted_kept'], $ofModule['deleted_kept']);
            $found['other_files'] = array_merge($found['other_files'], $ofModule['other_files']);
        }
        $found['other_files'] = array_merge($found['other_files'], self::outOfModules($theme, $covered));
        $found['templates'] = array_values(array_filter($found['templates'], static function (array $entry): bool {
            return $entry['state'] !== 'parent';
        }));

        return $found;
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
     * A template of a module stays as it is when it belongs to the payment,
     * to the consent of the customer or to his account.
     *
     * @param string $template its path under templates/, as catalog/product.tpl, or module:<module>/<path>
     *
     * @return bool
     */
    public static function parentOnly(string $template): bool
    {
        if (strpos($template, self::MODULE_PREFIX) === 0) {
            return self::parentOnlyOfModule(substr($template, strlen(self::MODULE_PREFIX)));
        }
        // TemplateFinder looks in a folder named after the locale first.
        $path = strtolower((string) preg_replace('#^[a-z]{2}-[a-z]{2}/#i', '', $template));

        return in_array($path, self::PARENT_TEMPLATES, true)
            || (strpos($path, '/') !== false && in_array(self::folderOf($path), self::PARENT_FOLDERS, true));
    }

    /**
     * Whether a template of a module stays as it is, by parentOnly().
     *
     * @param string $path <module>/<path>
     *
     * @return bool
     */
    private static function parentOnlyOfModule(string $path): bool
    {
        $path = strtolower($path);
        $module = self::folderOf($path);
        if (in_array($module, self::PARENT_MODULES, true)) {
            return true;
        }
        foreach (self::PARENT_MODULE_TEMPLATES as $kept) {
            if ($path === $kept || (substr($kept, -1) === '/' && strpos($path, $kept) === 0)) {
                return true;
            }
        }

        return self::ofPayment($module);
    }

    /**
     * Whether a module is a payment one. Public: its e-mails stay as they are,
     * as its templates do.
     *
     * @param string $module
     *
     * @return bool
     */
    public static function ofPayment(string $module): bool
    {
        // Told by its class, as somcp_update_theme_modules: no list of the
        // payment modules could be whole.
        return Validate::isModuleName($module) && Module::getInstanceByName($module) instanceof PaymentModule;
    }

    /**
     * The module and the path of a template named module:<module>/<path>, each
     * of its pattern, or null for any other name. One rule, for what a tool
     * is given and for what a template names.
     *
     * It says what a name means, never where a file is: its answer comes from
     * the name given. A path is built from place(), which takes the module
     * from those covered and the template from those found on the disk.
     *
     * @param string $template
     *
     * @return array{module: string, path: string}|null
     */
    public static function ofModule(string $template): ?array
    {
        $slash = strpos($template, '/');
        if (strpos($template, self::MODULE_PREFIX) !== 0 || $slash === false) {
            return null;
        }
        $module = substr($template, strlen(self::MODULE_PREFIX), $slash - strlen(self::MODULE_PREFIX));
        $path = substr($template, $slash + 1);

        return preg_match(self::FOLDER_PATTERN, $module) === 1 && self::wellNamed($path) ? ['module' => $module, 'path' => $path] : null;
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
     * The templates the child has a file for, by path, then those of its
     * modules/ as module:<module>/<path>: one of either may draw one of the
     * other. Those of a module the shop does not show now are there too, it
     * may tomorrow.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array<int, string>
     */
    public static function ofChild(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $templates = self::read(self::directories($theme)['child'])['templates'];
        $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . 'modules/';
        foreach (self::moduleFolders($dir) as $module) {
            foreach (self::readModule($dir . $module . '/')['templates'] as $path) {
                $templates[] = self::MODULE_PREFIX . $module . '/' . $path;
            }
        }

        return $templates;
    }

    /**
     * Why a template of a module cannot be written in the child, null when it
     * may: its module is not one the list covers, the back office draws it, or
     * it is a new one named as a template the shop already draws for that
     * module.
     *
     * The core looks for a template a module draws at the path given, then in
     * views/templates/hook/ and views/templates/front/: a new file of the same
     * name would be drawn in its place, or never, with two files for one
     * template. One named as a template of the back office would replace that
     * one the same way. parentOnly() is asked apart, since it needs no theme.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $template module:<module>/<path>
     *
     * @return string|null
     */
    public static function moduleRefusal(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template): ?string
    {
        $named = self::ofModule($template);
        $module = self::coveredIn($theme, $template);
        if ($named === null || $module === null) {
            return ($named['module'] ?? $template) . ' is not a storefront module of this theme - somcp_list_theme_templates names them (modules[].module)';
        }
        if (strpos($named['path'], self::MODULE_MAILS) === 0) {
            return $template . ' is in the folder of the e-mails of the module, which holds no template';
        }
        if (!self::onStorefront($module, $named['path'])) {
            return $template . ' is drawn by the back office and stays as it is';
        }
        $found = self::moduleTemplates($theme, $module);
        if (self::entryOf($found, $template) !== null) {
            return null;
        }
        foreach (self::BACK_OFFICE_TEMPLATES as $drawn) {
            if (strpos($drawn, $module . '/') === 0 && strcasecmp(basename($drawn), basename($named['path'])) === 0) {
                return 'the back office draws a template of that name - give the new one another name';
            }
        }
        foreach ($found['templates'] as $entry) {
            if (strcasecmp(basename((string) $entry['template']), basename($named['path'])) === 0) {
                return 'the shop already draws ' . $entry['template'] . ' - change that one, or give the new one another name';
            }
        }

        return null;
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
     * Of templates/ alone: a template of a module is moduleEntry()'s.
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

        return self::entryOf(self::templates($theme), $template);
    }

    /**
     * The entry of one template of a storefront module, as entry(), with its
     * base: theme when the parent theme has one, module when the shop draws
     * the module's own without the child, null when only the child has it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $template module:<module>/<path>
     *
     * @return array<string, mixed>|null
     */
    public static function moduleEntry(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template): ?array
    {
        clearstatcache();
        $module = self::coveredIn($theme, $template);
        if ($module === null) {
            return null;
        }
        $entry = self::entryOf(self::moduleTemplates($theme, $module), $template);

        return $entry === null ? null : $entry + ['base' => null];
    }

    /**
     * The entry of one template among those found, or null.
     *
     * @param array{templates: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other_files: array<int, string>} $found
     * @param string $template
     *
     * @return array<string, mixed>|null
     */
    private static function entryOf(array $found, string $template): ?array
    {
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

        return [
            'templates' => self::compared($childDir, $child, array_fill_keys(self::read($parentDir)['templates'], $parentDir)),
            'deleted_kept' => array_values(array_diff($child['kept'], $child['templates'])),
            'other_files' => $child['other'],
        ];
    }

    /**
     * The entries of the templates of a child and of those the shop draws
     * without it, sorted by path. One comparison, for templates/ and for the
     * modules.
     *
     * @param string $childDir
     * @param array{templates: array<int, string>, kept: array<int, string>, other: array<int, string>} $child as read() finds them there
     * @param array<string, string> $bases the folder each template of the parent or of the module is in, by path
     * @param string $prefix what the name of each starts with, before its path
     *
     * @return array<int, array<string, mixed>>
     */
    private static function compared(string $childDir, array $child, array $bases, string $prefix = ''): array
    {
        $paths = array_unique(array_merge($child['templates'], array_keys($bases)));
        sort($paths, SORT_STRING);
        $ofChild = array_flip($child['templates']);
        $kept = array_flip($child['kept']);

        $templates = [];
        foreach ($paths as $path) {
            $own = isset($ofChild[$path]);
            if (!$own) {
                $state = 'parent';
            } elseif (!isset($bases[$path])) {
                $state = 'new';
            } else {
                $state = self::sameFile($childDir . $path, $bases[$path] . $path) ? 'same' : 'changed';
            }
            $entry = [
                'template' => $prefix . $path,
                'bytes' => (int) filesize(($own ? $childDir : $bases[$path]) . $path),
                'state' => $state,
                'parent_only' => self::parentOnly($prefix . $path),
            ];
            // Only when true: the list is long, and it is false for nearly all.
            if ($own && isset($kept[$path])) {
                $entry['previous_kept'] = true;
            }
            $templates[] = $entry;
        }

        return $templates;
    }

    /**
     * The storefront modules whose templates are listed, by name: installed
     * and enabled on this shop, and shown by the parent theme, which has a
     * folder for it or puts it on a hook. Read from the disk and from the
     * theme, never from a list kept here.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array<int, string>
     */
    private static function covered(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $parentDir = SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', '')));
        $config = SomcpToolCreateChildTheme::readConfig($parentDir . 'config/theme.yml') ?? [];
        $names = array_merge(
            self::moduleFolders($parentDir . 'modules/'),
            SomcpToolUpdateThemeModules::hooked(SomcpToolGetThemeConfig::hooksOf($config))
        );
        $states = SomcpModules::states((int) Somcp::currentShop()->id);
        $covered = [];
        foreach (array_unique($names) as $name) {
            $state = $states[Tools::strtolower($name)] ?? null;
            if ($state !== null && $state['enable_device'] !== null && preg_match(self::FOLDER_PATTERN, $name) === 1) {
                $covered[] = $name;
            }
        }
        sort($covered, SORT_STRING);

        return $covered;
    }

    /**
     * The module covered that a template is named after, or null for one of
     * templates/ and for a module the list leaves out. The name answered is
     * the one read from the theme, never a part of the name given: folders
     * are built from it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $template
     *
     * @return string|null
     */
    private static function coveredIn(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template): ?string
    {
        if (strpos($template, self::MODULE_PREFIX) !== 0) {
            return null;
        }
        foreach (self::covered($theme) as $module) {
            if (strpos($template, self::MODULE_PREFIX . $module . '/') === 0) {
                return $module;
            }
        }

        return null;
    }

    /**
     * The folders of modules/ of a theme that can be one of a module.
     *
     * @param string $dir with its slash at the end
     *
     * @return array<int, string>
     */
    private static function moduleFolders(string $dir): array
    {
        $folders = [];
        // At its deepest, read() enters no folder and names each with a slash.
        foreach (self::read($dir, '', self::MAX_FOLDERS)['other'] as $name) {
            $folder = rtrim($name, '/');
            if ($folder !== $name && !is_link($dir . $folder) && preg_match(self::FOLDER_PATTERN, $folder) === 1) {
                $folders[] = $folder;
            }
        }

        return $folders;
    }

    /**
     * The folders a template of a module is looked for in, in the order of
     * the core: modules/ of the child, of its parent, then the module itself.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $module one of covered()
     *
     * @return array{child: string, theme: string, module: string}
     */
    private static function moduleDirectories(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $module): array
    {
        $folder = basename($module) . '/';

        return [
            'child' => SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . 'modules/' . $folder,
            'theme' => SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', ''))) . 'modules/' . $folder,
            'module' => rtrim((string) _PS_MODULE_DIR_, '/') . '/' . $folder,
        ];
    }

    /**
     * Where the files of a template are: the folder of the child, the folder
     * of what the shop draws without it, and the path in both. One answer for
     * templates/ and for the modules.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of entry() or moduleEntry()
     *
     * @return array{child: string, base: string, path: string}
     */
    public static function place(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry): array
    {
        $template = (string) $entry['template'];
        $module = self::coveredIn($theme, $template);
        if ($module === null) {
            ['child' => $child, 'parent' => $parent] = self::directories($theme);

            return ['child' => $child, 'base' => $parent, 'path' => $template];
        }
        $dirs = self::moduleDirectories($theme, $module);

        return [
            'child' => $dirs['child'],
            'base' => ($entry['base'] ?? null) === 'module' ? $dirs['module'] : $dirs['theme'],
            'path' => substr($template, strlen(self::MODULE_PREFIX . $module . '/')),
        ];
    }

    /**
     * The templates of one storefront module, as templates() gives those of
     * templates/, each named module:<module>/<path> and with its base.
     *
     * The module's own are those of its folder and of views/templates/. One
     * whose file name the parent theme has, at another path too, is left out:
     * the core finds the parent's first and never draws it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $module one of covered()
     *
     * @return array{templates: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other_files: array<int, string>}
     */
    private static function moduleTemplates(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $module): array
    {
        $dirs = self::moduleDirectories($theme, $module);
        $prefix = self::MODULE_PREFIX . $module . '/';
        $onStorefront = static function (string $path) use ($module): bool {
            return self::onStorefront($module, $path);
        };
        $named = static function (array $paths) use ($prefix): array {
            return array_map(static function (string $path) use ($prefix): string {
                return $prefix . $path;
            }, array_values($paths));
        };

        $ofTheme = array_filter(self::read($dirs['theme'])['templates'], $onStorefront);
        $drawn = array_map('basename', $ofTheme);
        $own = array_filter(self::ownTemplates($dirs['module']), static function (string $path) use ($onStorefront, $drawn): bool {
            return $onStorefront($path) && !in_array(basename($path), $drawn, true);
        });

        $child = self::readModule($dirs['child']);
        $behind = array_filter($child['templates'], static function (string $path) use ($onStorefront): bool {
            return !$onStorefront($path);
        });
        $child['templates'] = array_values(array_diff($child['templates'], $behind));

        $bases = array_fill_keys($ofTheme, $dirs['theme']) + array_fill_keys($own, $dirs['module']);
        $templates = [];
        foreach (self::compared($dirs['child'], $child, $bases, $prefix) as $entry) {
            $path = substr($entry['template'], strlen($prefix));
            $templates[] = $entry + [
                'base' => in_array($path, $ofTheme, true) ? 'theme' : (in_array($path, $own, true) ? 'module' : null),
            ];
        }

        return [
            'templates' => $templates,
            'deleted_kept' => $named(array_filter(array_diff($child['kept'], $child['templates']), $onStorefront)),
            'other_files' => $named(array_merge($child['other'], $behind)),
        ];
    }

    /**
     * The templates in the folder of a module: those of its root, then those
     * of views/templates/. The rest holds its code and its libraries, which
     * are not entered.
     *
     * @param string $dir with its slash at the end
     *
     * @return array<int, string>
     */
    private static function ownTemplates(string $dir): array
    {
        return array_merge(
            self::read($dir, '', self::MAX_FOLDERS)['templates'],
            self::read($dir, 'views/templates/', 2)['templates']
        );
    }

    /**
     * The templates a storefront module has under one modules/ folder, each
     * with its file, for a template named module:<module>/<path>: none when
     * the name is not one, or the folder is not there. Those the back office
     * draws are left out.
     *
     * The module is the folder found there whose name is the one given, and
     * each path is read on the disk: no file is reached by a path made of the
     * name.
     *
     * @param string $template
     * @param string $modulesDir modules/ of a theme, or the one of the shop, with its slash at the end
     * @param bool $ofShop true for the one of the shop, where a module holds its code too
     *
     * @return array<string, string>
     */
    public static function moduleFiles(string $template, string $modulesDir, bool $ofShop = false): array
    {
        $module = self::ofModule($template)['module'] ?? null;
        $files = [];
        foreach ($module === null ? [] : self::moduleFolders($modulesDir) as $folder) {
            if ($folder !== $module) {
                continue;
            }
            $dir = $modulesDir . $folder . '/';
            foreach ($ofShop ? self::ownTemplates($dir) : self::readModule($dir)['templates'] as $path) {
                if (self::onStorefront($folder, $path)) {
                    $files[$path] = $dir . $path;
                }
            }
        }

        return $files;
    }

    /**
     * Whether the storefront draws a template of a module, not the back office.
     *
     * @param string $module
     * @param string $path its path in the folder of the module
     *
     * @return bool
     */
    private static function onStorefront(string $module, string $path): bool
    {
        // The case is ignored, as in parentOnly().
        $path = strtolower($path);

        return strpos($path, self::MODULE_ADMIN) !== 0
            && !in_array(strtolower($module) . '/' . $path, array_map('strtolower', self::BACK_OFFICE_TEMPLATES), true);
    }

    /**
     * The files of modules/ of a child that are for no module covered: one
     * the shop does not have, or the parent theme does not show.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<int, string> $covered
     *
     * @return array<int, string>
     */
    private static function outOfModules(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $covered): array
    {
        $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . 'modules/';
        $folders = self::moduleFolders($dir);
        $files = [];
        $top = self::read($dir, '', self::MAX_FOLDERS);
        foreach (array_merge($top['templates'], $top['other']) as $name) {
            if (!in_array(rtrim($name, '/'), $folders, true)) {
                $files[] = self::MODULE_PREFIX . $name;
            }
        }
        foreach (array_diff($folders, $covered) as $folder) {
            $found = self::readModule($dir . $folder . '/');
            $kept = array_map([SomcpToolListThemeFiles::class, 'previousOf'], $found['kept']);
            foreach (array_merge($found['templates'], $kept, $found['other']) as $path) {
                $files[] = self::MODULE_PREFIX . $folder . '/' . $path;
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * The modules covered, with how many templates each has and how many of
     * them the child has a file for.
     *
     * @param array<string, array{templates: array<int, array<string, mixed>>}> $modules
     *
     * @return array<int, array{module: string, count: int, in_child: int}>
     */
    private static function counts(array $modules): array
    {
        $counts = [];
        foreach ($modules as $module => $found) {
            $counts[] = [
                'module' => (string) $module,
                'count' => count($found['templates']),
                'in_child' => count(array_filter($found['templates'], static function (array $entry): bool {
                    return $entry['state'] !== 'parent';
                })),
            ];
        }

        return $counts;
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
     * What the folder a theme has for a module holds, as read(), but for its
     * e-mails: mails/ is listed by somcp_list_theme_emails. Named all the same
     * when it is a symbolic link, which neither list follows.
     *
     * @param string $dir with its slash at the end
     *
     * @return array{templates: array<int, string>, kept: array<int, string>, other: array<int, string>}
     */
    private static function readModule(string $dir): array
    {
        $found = self::read($dir);
        foreach ($found as $kind => $paths) {
            $found[$kind] = array_values(array_filter($paths, static function (string $path): bool {
                return $path === self::MODULE_MAILS || strpos($path, self::MODULE_MAILS) !== 0;
            }));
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

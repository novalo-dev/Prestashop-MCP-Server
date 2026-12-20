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
 * somcp_list_theme_emails - lists the e-mails the shop sends with a child
 * theme of Classic or Hummingbird, and what the child changes in them. The
 * back office has no screen for those files: an integrator compares the
 * folders.
 *
 * Mail::getTemplateBasePath() looks for <iso>/<name>.html or <iso>/<name>.txt
 * in mails/ of the theme in use, then of its parent, then of the shop, and the
 * first folder that has one of the two is the folder of both. An e-mail the
 * child has one file of is then sent in another language, or not at all: it is
 * said here, since nothing else says it.
 *
 * The e-mails of a module are looked for the same way, in modules/<module>/
 * mails/ of the two themes, then in mails/ of the module itself. They are
 * named module:<module>/<email>, as its templates are.
 *
 * The names are read on the disk, never from a list kept here, and the folders
 * are built from the themes and the languages of the shop, never from a value
 * given. Three are known by name all the same, PARTS: the lists drawn inside
 * an e-mail are templates the core looks for elsewhere, each file on its own,
 * and only the code that draws one says which e-mail it is in.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its folder and its shops are those of the stylesheets,
// the name of what is a module's that of the templates.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';

class SomcpToolListThemeEmails
{
    /**
     * @var string the name of an e-mail, without its extension: 62 characters
     *             are what Mail::send() keeps of it in the log. One pattern,
     *             read by every tool of the e-mails. D: without it, $ also
     *             matches before a line feed
     */
    public const NAME_PATTERN = '/^[a-zA-Z0-9_-]{1,62}$/D';

    /** @var array<int, string> The two files an e-mail is made of. */
    public const EXTENSIONS = ['html', 'txt'];

    /**
     * @var array<string, string> the lists drawn inside an e-mail, as the products of the order confirmation, each with
     *                            the e-mail it is in. They are Smarty templates, with one variable, $list
     */
    public const PARTS = [
        'download_product_virtual_products' => 'download_product',
        'order_conf_cart_rules' => 'order_conf',
        'order_conf_product_list' => 'order_conf',
    ];

    /** @var string the language whose files MailPartialTemplateRenderer sends in any other that has none */
    public const PART_FALLBACK = 'en';

    /** @var string the folder of the shop it looks in last */
    private const PART_DIR = '_partials/';

    /** @var string the folder of the e-mails under a theme's folder */
    private const MAILS_DIR = 'mails/';

    /** @var string what the name of a kept version ends with */
    private const KEPT = '.previous';

    /**
     * @var array<int, string> the e-mails no tool of a child writes: those of the sign-in, then those of the
     *                         payment, where a text changed by mistake costs an account or a transfer
     */
    private const PARENT_EMAILS = [
        'account', 'password', 'password_query', 'guest_to_customer', 'employee_password',
        'bankwire', 'cheque',
    ];

    /**
     * @var array<int, string> the e-mails a module has a file for and never sends, as module:<module>/<email>:
     *                         ps_emailalerts sends the order_changed of the shop. Public: somcp_list_email_themes
     *                         says none is missing
     */
    public const NEVER_SENT = ['module:ps_emailalerts/order_changed'];

    /** @var string this module: its e-mails belong to a sign-in, and are in no list */
    private const OWN_MODULE = 'somcp';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_theme_emails',
            Somcp::t('List the e-mails of a child theme'),
            'Lists the e-mails the shop sends with a child theme of Classic or Hummingbird, by '
                . 'language; with module, those of one module. state: parent (the child has '
                . 'none), same, changed or new; base: whose is sent without it; part_of: a list drawn inside that e-mail. One of the child no longer follows '
                . 'Design > Email Theme nor translations: take a same one out with somcp_delete_theme_email. warning '
                . 'names one missing a file. Read only. Not for the logo (somcp_update_logos), the translations '
                . '(somcp_list_translations, email_body) nor what was sent (somcp_list_email_logs). Text: '
                . 'somcp_get_theme_email.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one active language of the shop (en, fr). The default language '
                            . 'when left out, or every language with in_child true.',
                    ],
                    'module' => [
                        'type' => 'string',
                        'description' => 'Only the e-mails of one module, as modules[].module of the answer '
                            . '(ps_emailsubscription).',
                    ],
                    'in_child' => [
                        'type' => 'boolean',
                        'description' => 'True for the e-mails the child has a file for, those of the modules too; '
                            . 'false for those it does not change. Both when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_list_theme_templates.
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'language', 'module', 'in_child']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $inChild = $arguments['in_child'] ?? null;
        if ($inChild !== null && !is_bool($inChild)) {
            $errors[] = 'in_child: true or false';
        }
        $idShop = Somcp::currentShopId();
        $languages = array_values(SomcpTool::activeLanguages($idShop));
        // What the child changes is one call, whatever the language.
        $everyLanguage = $inChild === true;
        $read = $languages;
        if (!$everyLanguage || ($arguments['language'] ?? '') !== '') {
            $language = SomcpTool::readLanguage($arguments, $idShop);
            if ($language === null) {
                $errors[] = SomcpTool::languageProblem($idShop, $everyLanguage);
            }
            $read = $language === null ? [] : [$language[1]];
        }
        $asked = $arguments['module'] ?? null;
        // The module read is the one of the list that bears this name, never
        // the value given: folders are built from it.
        $module = null;
        foreach ($asked === null ? [] : self::covered($languages) as $covered) {
            if ($covered === $asked) {
                $module = $covered;
            }
        }
        if ($asked !== null && $module === null) {
            $errors[] = SomcpTool::notFound('module', 'module with e-mails', is_scalar($asked) ? (string) $asked : 'given', 'somcp_list_theme_emails', 'modules[].module');
        }
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        $found = self::gathered($theme, $languages, $read, $inChild, $module);
        $name = (string) $theme->getName();

        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'parent' => (string) $theme->get('parent', ''),
            'languages' => $found['languages'],
            'modules' => $found['modules'],
            'emails' => $found['emails'],
            'returned' => count($found['emails']),
            'deleted_kept' => $found['deleted_kept'],
            'other_files' => $found['other_files'],
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
        ];
        if ($found['warnings'] !== []) {
            $answer['warning'] = implode(' ', $found['warnings']);
        }

        return SomcpTool::json($answer);
    }

    /**
     * What a child changes in every active language, the e-mails of the
     * modules included: those it has a file for, the kept versions whose e-mail is gone, its other files, and
     * the sentence of each e-mail that misses one. Public:
     * somcp_list_theme_changes puts them beside the other kinds.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param int $idShop the shop whose languages are read
     *
     * @return array{languages: array<int, array<string, mixed>>, emails: array<int, array<string, mixed>>, deleted_kept: array<int, array{email: string, language: string}>, other_files: array<int, string>, warnings: array<int, string>}
     */
    public static function ofChildOnly(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, int $idShop): array
    {
        $languages = array_values(SomcpTool::activeLanguages($idShop));

        return self::gathered($theme, $languages, $languages, true);
    }

    /**
     * The e-mails of the languages read, with what the list says beside them.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<int, string> $languages every active language: they are counted whatever is read
     * @param array<int, string> $read those whose e-mails are given
     * @param bool|null $inChild true for those the child has a file for, those of the modules too, false for the others, null for both
     * @param string|null $module one of covered() for its e-mails alone, null for those of mails/
     *
     * @return array{languages: array<int, array<string, mixed>>, modules: array<int, array{module: string, count: int, in_child: int}>, emails: array<int, array<string, mixed>>, deleted_kept: array<int, array{email: string, language: string}>, other_files: array<int, string>, warnings: array<int, string>}
     */
    private static function gathered(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $languages, array $read, ?bool $inChild, ?string $module = null): array
    {
        // A call of a batch may follow one that wrote an e-mail: sizes are
        // read from the disk, not from what PHP remembers of it.
        clearstatcache();
        $covered = self::covered($languages);
        // What the child changes is one call, its modules included.
        $all = $module === null && $inChild === true;
        $counts = [];
        $modules = [];
        foreach ($covered as $name) {
            $modules[$name] = ['module' => $name, 'count' => 0, 'in_child' => 0];
        }
        $emails = [];
        $deleted = [];
        $warnings = [];
        $other = $all ? self::outOfModules($theme, $languages, $covered) : [];
        foreach ($all ? array_merge([$module], $covered) : [$module] as $from) {
            $other = array_merge($other, self::outOfLanguages($theme, $languages, $from));
        }
        foreach ($languages as $iso) {
            $isRead = in_array($iso, $read, true);
            foreach (array_merge([null], $covered) as $from) {
                $listed = $from === $module || $all;
                if (!$listed && ($from === null || !$isRead)) {
                    continue;
                }
                $found = self::emails($theme, $iso, $from);
                $ofChild = array_filter($found['emails'], static function (array $entry): bool {
                    return $entry['state'] !== 'parent';
                });
                if ($from === $module) {
                    $counts[] = ['language' => $iso, 'count' => count($found['emails']), 'in_child' => count($ofChild)];
                }
                if ($from !== null && $isRead) {
                    $modules[$from]['count'] += count($found['emails']);
                    $modules[$from]['in_child'] += count($ofChild);
                }
                if (!$listed) {
                    continue;
                }
                $other = array_merge($other, $found['other_files']);
                if (!$isRead) {
                    continue;
                }
                foreach ($found['deleted_kept'] as $email) {
                    $deleted[] = ['email' => $email, 'language' => $iso];
                }
                foreach ($ofChild as $entry) {
                    $warnings = array_merge($warnings, self::missing($entry));
                }
                foreach ($found['emails'] as $entry) {
                    if ($inChild === null || ($entry['state'] !== 'parent') === $inChild) {
                        $emails[] = $entry;
                    }
                }
            }
        }
        sort($other, SORT_STRING);

        return [
            'languages' => $counts,
            'modules' => array_values($modules),
            'emails' => $emails,
            'deleted_kept' => $deleted,
            'other_files' => $other,
            'warnings' => $warnings,
        ];
    }

    /**
     * Whether an e-mail stays as the shop sends it: the sign-in and the
     * payment. One rule, read by every tool of the e-mails: the list says it,
     * and none of them writes such an e-mail.
     *
     * The case is ignored: on a case-insensitive file system Password.html is
     * the same file.
     *
     * An e-mail of a module stays as it is when the module is a payment one.
     *
     * @param string $email its name, as order_conf or module:<module>/<email>
     *
     * @return bool
     */
    public static function parentOnly(string $email): bool
    {
        $named = self::ofModule($email);
        if ($named !== null) {
            return SomcpToolListThemeTemplates::ofPayment($named['module']);
        }

        return in_array(strtolower($email), self::PARENT_EMAILS, true);
    }

    /**
     * The module and the e-mail of a name written module:<module>/<email>,
     * each of its pattern, or null for any other name. It says what a name
     * means, never where a file is: folders are built from covered() and from
     * the names found on the disk.
     *
     * @param string $email
     *
     * @return array{module: string, email: string}|null
     */
    private static function ofModule(string $email): ?array
    {
        $prefix = SomcpToolListThemeTemplates::MODULE_PREFIX;
        $parts = strpos($email, $prefix) === 0 ? explode('/', substr($email, strlen($prefix))) : [];

        return count($parts) === 2 && preg_match(SomcpToolListThemeTemplates::FOLDER_PATTERN, $parts[0]) === 1
            && preg_match(self::NAME_PATTERN, $parts[1]) === 1 ? ['module' => $parts[0], 'email' => $parts[1]] : null;
    }

    /**
     * Whether a value can be the name of an e-mail, of the shop or of a
     * module. One rule, read by every tool that takes one.
     *
     * @param string $email
     *
     * @return bool
     */
    public static function wellNamed(string $email): bool
    {
        return preg_match(self::NAME_PATTERN, $email) === 1 || self::ofModule($email) !== null;
    }

    /**
     * The name of one of the two files of an e-mail: order_conf.html. The html
     * of one of PARTS is a template, order_conf_product_list.tpl. One rule,
     * for the lists and for the writes.
     *
     * @param string $email as order_conf or module:<module>/<email>
     * @param string $extension one of EXTENSIONS
     *
     * @return string
     */
    public static function fileOf(string $email, string $extension): string
    {
        $name = self::ofModule($email)['email'] ?? $email;

        return $name . '.' . ($extension === 'html' && isset(self::PARTS[$email]) ? 'tpl' : $extension);
    }

    /**
     * The languages one of PARTS is sent to from the English files of the
     * child, for want of their own. None for any other e-mail.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $email
     *
     * @return array<int, string>
     */
    public static function sentInEnglish(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $email): array
    {
        if (!isset(self::PARTS[$email])) {
            return [];
        }
        clearstatcache();
        $languages = array_values(SomcpTool::activeLanguages(Somcp::currentShopId()));

        return array_values(array_filter($languages, static function (string $iso) use ($theme, $email): bool {
            return self::partFiles($theme, $iso, $email)['english'] !== [];
        }));
    }

    /**
     * The file that keeps the previous version of one of an e-mail:
     * order_conf.html.previous for order_conf.html.
     *
     * Not order_conf.previous.html, as the other files of a child: the form of
     * an order status offers every file of mails/ that ends in .html, and a
     * kept version would be offered there as an e-mail.
     *
     * @param string $file
     *
     * @return string
     */
    public static function previousOf(string $file): string
    {
        return $file . self::KEPT;
    }

    /**
     * The entry of one e-mail in one language, as the list gives it, or null
     * when nothing sends it nor a kept version of it is there. Shared with the
     * read and, after it, every tool of one e-mail, so they all say the same.
     *
     * previous_kept is always there, true too for an e-mail of the child that
     * is gone and whose kept version is still there. state is null when that
     * kept version is all that is left.
     *
     * The name is compared with those found on the disk, never used to reach
     * a file: the one of the entry is the one to build a path from. An e-mail
     * of a module the list does not cover is unknown.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso the code of a language, as SomcpTool::readLanguage() gives it
     * @param string $email as order_conf or module:<module>/<email>
     *
     * @return array<string, mixed>|null
     */
    public static function entry(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, string $email): ?array
    {
        // A call of a batch may follow one that wrote an e-mail.
        clearstatcache();
        $module = null;
        $named = self::ofModule($email);
        if ($named !== null) {
            foreach (self::covered(array_values(SomcpTool::activeLanguages(Somcp::currentShopId()))) as $covered) {
                if ($covered === $named['module']) {
                    $module = $covered;
                }
            }
            if ($module === null) {
                return null;
            }
        }
        $found = self::emails($theme, $iso, $module);
        $gone = null;
        foreach ($found['deleted_kept'] as $name) {
            if ($name === $email) {
                $gone = $name;
            }
        }
        foreach ($found['emails'] as $entry) {
            if ($entry['email'] === $email) {
                return $entry + ['previous_kept' => $gone !== null];
            }
        }

        return $gone === null ? null : [
            'email' => $gone,
            'language' => $iso,
            'state' => null,
            'base' => null,
            'html_bytes' => null,
            'txt_bytes' => null,
            'parent_only' => self::parentOnly($gone),
            'previous_kept' => true,
        ];
    }

    /**
     * Whether a new e-mail cannot have this name: the shop, the parent theme
     * or a module already has one, in any active language. One only the child
     * has does not count, its other languages being written one by one.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $name as order_conf, in lowercase
     *
     * @return bool
     */
    public static function taken(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $name): bool
    {
        if (isset(self::PARTS[$name])) {
            return true;
        }
        clearstatcache();
        $languages = array_values(SomcpTool::activeLanguages(Somcp::currentShopId()));
        foreach (array_merge([null], self::covered($languages)) as $module) {
            foreach ($languages as $iso) {
                foreach (self::emails($theme, $iso, $module)['emails'] as $entry) {
                    $bare = self::ofModule($entry['email'])['email'] ?? $entry['email'];
                    if ($entry['base'] !== null && strtolower($bare) === $name) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * The language whose e-mail is sent to a customer of another language that
     * has none, or null when nothing is: the default language of the shop,
     * then English, as Mail::send() goes on. One with a single file of the two
     * does not count: it is not sure to be sent.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso the language without the e-mail, or about to lose it
     * @param string $email as order_conf
     *
     * @return string|null
     */
    public static function sentInstead(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, string $email): ?string
    {
        foreach ([(string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT')), 'en'] as $other) {
            if ($other === $iso || $other === '') {
                continue;
            }
            $entry = self::entry($theme, $other, $email);
            if ($entry !== null && $entry['html_bytes'] !== null && $entry['txt_bytes'] !== null) {
                return $other;
            }
        }

        return null;
    }

    /**
     * Where the files of an e-mail are: the folder of the child, then, for
     * each file, the folder of what is sent and of what is sent without the
     * child, each with its slash at the end. The two files of an e-mail are
     * always in one folder, those of one of PARTS may not be. With no base, it
     * is the shop's or the module's, which holds neither file. One answer, for
     * the e-mails of the shop and for those of the modules.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of entry()
     *
     * @return array{child: string, sent: array<string, string>, base: array<string, string>}
     */
    public static function place(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry): array
    {
        $named = self::ofModule((string) $entry['email']);
        $dirs = self::directories($theme, (string) $entry['language'], $named['module'] ?? null);

        $base = array_fill_keys(self::EXTENSIONS, $entry['base'] === 'theme' ? $dirs['theme'] : $dirs['own']);
        $english = [];
        if (isset(self::PARTS[$entry['email']])) {
            $files = self::partFiles($theme, (string) $entry['language'], (string) $entry['email']);
            $base = array_merge($base, array_map([self::class, 'folderOf'], $files['base']));
            $english = array_map([self::class, 'folderOf'], $files['english']);
        }

        return [
            'child' => $dirs['child'],
            'sent' => $entry['state'] === 'parent' ? array_merge($base, $english) : array_fill_keys(self::EXTENSIONS, $dirs['child']),
            'base' => $base,
        ];
    }

    /**
     * The folder of a file, with its slash at the end.
     *
     * @param string $file
     *
     * @return string
     */
    private static function folderOf(string $file): string
    {
        return dirname($file) . '/';
    }

    /**
     * The files of one of PARTS in one language: those of the child, the
     * English ones of the child sent in their place, and those sent without
     * the child.
     *
     * MailPartialTemplateRenderer::render() looks for each file on its own, in
     * the language then in English, in the theme in use then in the shop each
     * time, and in mails/_partials/ of the shop last. The parent theme is
     * never looked in.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso
     * @param string $name one of PARTS
     *
     * @return array{own: array<string, string>, english: array<string, string>, base: array<string, string>}
     */
    private static function partFiles(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, string $name): array
    {
        $dirs = self::directories($theme, $iso, null);
        $english = self::directories($theme, self::PART_FALLBACK, null);
        $ofLanguage = self::partIn($dirs['own'], $name);
        $own = self::partIn($dirs['child'], $name);

        return [
            'own' => $own,
            // None for English itself: those are its own.
            'english' => array_diff_key(self::partIn($english['child'], $name), $own, $ofLanguage),
            'base' => $ofLanguage + self::partIn($english['own'], $name)
                + self::partIn(rtrim((string) _PS_MAIL_DIR_, '/') . '/' . self::PART_DIR, $name),
        ];
    }

    /**
     * The files of one of PARTS in one folder, by extension.
     *
     * @param string $dir with its slash at the end
     * @param string $name one of PARTS
     *
     * @return array<string, string>
     */
    private static function partIn(string $dir, string $name): array
    {
        $files = [];
        foreach (self::EXTENSIONS as $extension) {
            $file = $dir . self::fileOf($name, $extension);
            // A symbolic link is not followed, as in read().
            if (is_file($file) && !is_link($file) && !is_link(rtrim($dir, '/'))) {
                $files[$extension] = $file;
            }
        }

        return $files;
    }

    /**
     * The sentence for each file an e-mail of the child has not, the other one
     * being there. One of PARTS is still sent whole: each of its files is
     * looked for on its own.
     *
     * @param array<string, mixed> $entry one of entry() whose state is not parent
     *
     * @return array<int, string>
     */
    public static function missing(array $entry): array
    {
        $sentences = [];
        foreach (self::EXTENSIONS as $extension) {
            if ($entry[$extension . '_bytes'] === null) {
                $sentences[] = $entry['email'] . ' (' . $entry['language'] . ') has no .'
                    . pathinfo(self::fileOf($entry['email'], $extension), PATHINFO_EXTENSION) . ' in the child: '
                    . (isset($entry['part_of'])
                        ? 'the ' . (isset($entry['sent_from']) ? 'English one of the child' : 'one of the shop') . ' is sent in its place.'
                        : 'customers get this e-mail in another language, or none.');
            }
        }

        return $sentences;
    }

    /**
     * Every e-mail sent in one language, sorted by name, with the child's kept
     * versions whose e-mail is gone and its other files.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso
     * @param string|null $module one of covered(), null for the e-mails of the shop
     *
     * @return array{emails: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other_files: array<int, string>}
     */
    private static function emails(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, ?string $module = null): array
    {
        $dirs = self::directories($theme, $iso, $module);
        $child = self::read($dirs['child'], $module);
        $ownBase = $module === null ? 'shop' : 'module';
        $prefix = $module === null ? '' : SomcpToolListThemeTemplates::MODULE_PREFIX . $module . '/';
        $bases = ['theme' => self::read($dirs['theme'], $module)['emails'], $ownBase => self::read($dirs['own'], $module)['emails']];

        // A name of digits alone becomes a number as a key of an array.
        $names = array_map('strval', array_keys($child['emails'] + $bases['theme'] + $bases[$ownBase]));
        sort($names, SORT_STRING);
        $emails = [];
        foreach ($names as $name) {
            if ($module === null && isset(self::PARTS[$name])) {
                continue;
            }
            $base = isset($bases['theme'][$name]) ? 'theme' : (isset($bases[$ownBase][$name]) ? $ownBase : null);
            $ofBase = $base === null ? [] : $bases[$base][$name];
            $own = isset($child['emails'][$name]);
            if (!$own) {
                $state = 'parent';
            } elseif ($base === null) {
                $state = 'new';
            } else {
                $state = self::sameFiles($child['emails'][$name], $ofBase) ? 'same' : 'changed';
            }
            $sent = $own ? $child['emails'][$name] : $ofBase;
            $entry = ['email' => $prefix . $name, 'language' => $iso, 'state' => $state, 'base' => $base];
            foreach (self::EXTENSIONS as $extension) {
                $entry[$extension . '_bytes'] = isset($sent[$extension]) ? (int) filesize($sent[$extension]) : null;
            }
            $entry['parent_only'] = self::parentOnly($prefix . $name);
            // Only when true: it is false for nearly all.
            if ($own && isset($child['kept'][$name])) {
                $entry['previous_kept'] = true;
            }
            $emails[] = $entry;
        }
        if ($module === null) {
            foreach (array_keys(self::PARTS) as $name) {
                $entry = self::part($theme, $iso, $name, isset($child['kept'][$name]));
                if ($entry !== null) {
                    $emails[] = $entry;
                }
            }
            // Each name starts with the one of the e-mail it is in: sorted,
            // it comes right after.
            usort($emails, static function (array $first, array $second): int {
                return strcmp($first['email'], $second['email']);
            });
        }
        $gone = array_map(static function ($name) use ($prefix): string {
            return $prefix . $name;
        }, array_keys(array_diff_key($child['kept'], $child['emails'])));
        sort($gone, SORT_STRING);

        return [
            'emails' => $emails,
            'deleted_kept' => $gone,
            'other_files' => array_map(static function (string $name) use ($iso, $module): string {
                return self::shown($module) . $iso . '/' . $name;
            }, $child['other']),
        ];
    }

    /**
     * The entry of one of PARTS in one language, with the keys of any e-mail,
     * part_of, and sent_from when a file sent is an English one of the child.
     * Null when no folder has it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso
     * @param string $name one of PARTS
     * @param bool $kept whether a kept version of it is there
     *
     * @return array<string, mixed>|null
     */
    private static function part(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, string $name, bool $kept): ?array
    {
        $files = self::partFiles($theme, $iso, $name);
        $own = $files['own'];
        $sent = $own !== [] ? $own : $files['english'] + $files['base'];
        if ($sent === []) {
            return null;
        }
        $entry = [
            'email' => $name,
            'language' => $iso,
            'state' => $own === [] ? 'parent' : (self::sameFiles($own, $files['base']) ? 'same' : 'changed'),
            'base' => 'shop',
        ];
        foreach (self::EXTENSIONS as $extension) {
            $entry[$extension . '_bytes'] = isset($sent[$extension]) ? (int) filesize($sent[$extension]) : null;
        }
        $entry['parent_only'] = false;
        $entry['part_of'] = self::PARTS[$name];
        if ($files['english'] !== []) {
            $entry['sent_from'] = self::PART_FALLBACK;
        }
        if ($own !== [] && $kept) {
            $entry['previous_kept'] = true;
        }

        return $entry;
    }

    /**
     * The folders the core looks for the e-mails of a language in, in its
     * order: the one of the child, of its parent, then the shop's own, or the
     * module's own for those of a module (Mail::getTemplateBasePath()).
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso
     * @param string|null $module the bare name of its folder, null for the e-mails of the shop
     *
     * @return array{child: string, theme: string, own: string}
     */
    private static function directories(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, ?string $module): array
    {
        $folder = basename($iso) . '/';
        $parent = SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', '')));

        return [
            'child' => self::childDirectory($theme, $module) . $folder,
            'theme' => $parent . self::folder($module) . $folder,
            'own' => ($module === null ? rtrim((string) _PS_MAIL_DIR_, '/') . '/' : self::moduleDirectory($module)) . $folder,
        ];
    }

    /**
     * Whether a theme, or its parent, has a file of its own for an e-mail in
     * one language: that one is sent, whatever the shop or the module has.
     * Public: somcp_generate_emails names the e-mails it writes for nothing.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme any theme, one without a parent included
     * @param string $iso the code of a language of the shop
     * @param string $email as order_conf or module:<module>/<email>
     *
     * @return bool
     */
    public static function themeHas(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, string $email): bool
    {
        $named = self::ofModule($email);
        $dirs = self::directories($theme, $iso, $named['module'] ?? null);
        $folders = (string) $theme->get('parent', '') === '' ? [$dirs['child']] : [$dirs['child'], $dirs['theme']];
        foreach ($folders as $folder) {
            foreach (self::EXTENSIONS as $extension) {
                // Mail::getTemplateBasePath() takes the folder with either.
                if (is_file($folder . basename($named['email'] ?? $email) . '.' . $extension)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The folder of the e-mails in the child, with its slash at the end.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string|null $module
     *
     * @return string
     */
    private static function childDirectory(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $module): string
    {
        return SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . self::folder($module);
    }

    /**
     * The folder of the e-mails under the one of a theme: mails/, or
     * modules/<module>/mails/ for those of a module.
     *
     * @param string|null $module
     *
     * @return string
     */
    private static function folder(?string $module): string
    {
        return ($module === null ? '' : 'modules/' . basename($module) . '/') . self::MAILS_DIR;
    }

    /**
     * mails/ of a module itself, with its slash at the end.
     *
     * @param string $module
     *
     * @return string
     */
    private static function moduleDirectory(string $module): string
    {
        return rtrim((string) _PS_MODULE_DIR_, '/') . '/' . basename($module) . '/' . self::MAILS_DIR;
    }

    /**
     * What the path of another file of the child starts with in the answer:
     * nothing for mails/, module:<module>/mails/ for one of a module.
     *
     * @param string|null $module
     *
     * @return string
     */
    private static function shown(?string $module): string
    {
        return $module === null ? '' : SomcpToolListThemeTemplates::MODULE_PREFIX . $module . '/' . self::MAILS_DIR;
    }

    /**
     * The modules whose e-mails are listed, by name: installed and enabled on
     * this shop, with an e-mail of their own in one of the languages. Read
     * from the disk, never from a list kept here.
     *
     * @param array<int, string> $languages
     *
     * @return array<int, string>
     */
    private static function covered(array $languages): array
    {
        $states = SomcpModules::states((int) Somcp::currentShop()->id);
        $covered = [];
        foreach (self::names(rtrim((string) _PS_MODULE_DIR_, '/') . '/') as $name) {
            $lower = Tools::strtolower($name);
            if (($states[$lower]['enable_device'] ?? null) === null || $lower === self::OWN_MODULE
                || preg_match(SomcpToolListThemeTemplates::FOLDER_PATTERN, $name) !== 1) {
                continue;
            }
            foreach ($languages as $iso) {
                if (self::read(self::moduleDirectory($name) . basename($iso) . '/', $name)['emails'] !== []) {
                    $covered[] = $name;
                    break;
                }
            }
        }
        sort($covered, SORT_STRING);

        return $covered;
    }

    /**
     * What the folder of a language holds: the files of each e-mail by
     * extension, the e-mails a kept version is there for, and anything else,
     * named only. A folder is named with a slash at its end. An e-mail the
     * module never sends is one of the other files, and so is one kept file
     * without the other: an e-mail is put back by two files or not at all.
     *
     * @param string $dir with its slash at the end
     * @param string|null $module the one whose e-mails are there, null for those of the shop
     *
     * @return array{emails: array<int|string, array<string, string>>, kept: array<int|string, bool>, other: array<int, string>}
     */
    private static function read(string $dir, ?string $module): array
    {
        $found = ['emails' => [], 'kept' => [], 'other' => []];
        $kepts = [];
        foreach (self::names($dir) as $name) {
            $file = $dir . $name;
            if (is_link($file) || !is_file($file)) {
                $found['other'][] = self::readable($name) . (is_dir($file) ? '/' : '');
                continue;
            }
            $kept = substr($name, -strlen(self::KEPT)) === self::KEPT;
            $parts = explode('.', $kept ? substr($name, 0, -strlen(self::KEPT)) : $name);
            $email = ($module === null ? '' : SomcpToolListThemeTemplates::MODULE_PREFIX . $module . '/') . $parts[0];
            $of = null;
            foreach (self::EXTENSIONS as $extension) {
                if (count($parts) === 2 && self::wellNamed($email) && implode('.', $parts) === self::fileOf($email, $extension)) {
                    $of = $extension;
                }
            }
            if ($of === null || in_array($email, self::NEVER_SENT, true)) {
                $found['other'][] = self::readable($name);
            } elseif ($kept) {
                $kepts[$parts[0]][] = $name;
            } else {
                $found['emails'][$parts[0]][$of] = $file;
            }
        }
        foreach ($kepts as $name => $files) {
            if (count($files) === count(self::EXTENSIONS)) {
                $found['kept'][$name] = true;
            } else {
                $found['other'] = array_merge($found['other'], $files);
            }
        }

        return $found;
    }

    /**
     * The files the child has in mails/ of a module that is not covered, one
     * disabled or no longer there: nothing sends them.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<int, string> $languages
     * @param array<int, string> $covered
     *
     * @return array<int, string>
     */
    private static function outOfModules(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $languages, array $covered): array
    {
        $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . 'modules/';
        $files = [];
        foreach (array_diff(self::names($dir), $covered) as $module) {
            // Any other name is in other_files of somcp_list_theme_templates.
            if (is_link($dir . $module) || !is_dir($dir . $module) || preg_match(SomcpToolListThemeTemplates::FOLDER_PATTERN, $module) !== 1) {
                continue;
            }
            $files = array_merge($files, self::outOfLanguages($theme, $languages, $module));
            foreach ($languages as $iso) {
                $mails = self::childDirectory($theme, $module) . basename($iso) . '/';
                foreach (self::names($mails) as $name) {
                    $files[] = self::shown($module) . $iso . '/' . self::readable($name) . (is_dir($mails . $name) ? '/' : '');
                }
            }
        }

        return $files;
    }

    /**
     * What mails/ of the child, or the one it has for a module, holds beside
     * the folders of the languages of the shop: its own files, and the folders
     * that are none of them.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<int, string> $languages
     * @param string|null $module
     *
     * @return array<int, string>
     */
    private static function outOfLanguages(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $languages, ?string $module): array
    {
        $dir = self::childDirectory($theme, $module);
        $other = [];
        foreach (self::names($dir) as $name) {
            $folder = is_dir($dir . $name);
            if (!$folder || is_link($dir . $name) || !in_array($name, $languages, true)) {
                $other[] = self::shown($module) . self::readable($name) . ($folder ? '/' : '');
            }
        }

        return $other;
    }

    /**
     * The names in a folder, none when it is not there or is a symbolic link.
     * index.php only keeps it from being listed.
     *
     * @param string $dir with its slash at the end
     *
     * @return array<int, string>
     */
    private static function names(string $dir): array
    {
        $names = is_dir($dir) && !is_link(rtrim($dir, '/')) ? scandir($dir) : [];

        return array_values(array_diff(is_array($names) ? $names : [], ['.', '..', 'index.php']));
    }

    /**
     * A name as the answer can carry it: it is whatever the server accepts,
     * and one that is not text would break the JSON. Public:
     * somcp_list_theme_changes names the files of every list.
     *
     * @param string $name
     *
     * @return string
     */
    public static function readable(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8') ? $name : (string) mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Whether two e-mails are made of the same files, byte for byte.
     *
     * @param array<string, string> $first
     * @param array<string, string> $second
     *
     * @return bool
     */
    private static function sameFiles(array $first, array $second): bool
    {
        foreach (self::EXTENSIONS as $extension) {
            if (isset($first[$extension]) !== isset($second[$extension])) {
                return false;
            }
            if (isset($first[$extension], $second[$extension])
                && (filesize($first[$extension]) !== filesize($second[$extension])
                    || file_get_contents($first[$extension]) !== file_get_contents($second[$extension]))) {
                return false;
            }
        }

        return true;
    }
}

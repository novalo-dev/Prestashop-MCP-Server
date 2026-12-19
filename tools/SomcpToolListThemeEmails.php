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
 * The names are read on the disk, never from a list kept here, and the folders
 * are built from the themes and the languages of the shop, never from a value
 * given.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its folder and its shops are those of the stylesheets.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';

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
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_theme_emails',
            Somcp::t('List the e-mails of a child theme'),
            'Lists the e-mails the shop sends with a child theme of Classic or Hummingbird, by '
                . 'language, with what the child changes. state: parent (the child has none), same, changed or new; '
                . 'base: whose is sent without it. One of the child no longer follows Design > Email Theme nor '
                . 'translations: take a same one out with somcp_delete_theme_email. warning names one missing a file. Read '
                . 'only. mails/_partials/ left out. Not for the logo '
                . '(somcp_update_logos), the translations (somcp_list_translations, email_body), what was sent '
                . '(somcp_list_email_logs) nor the e-mails of a module. Text: somcp_get_theme_email.',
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
                    'in_child' => [
                        'type' => 'boolean',
                        'description' => 'True for the e-mails the child has a file for, false for those it does '
                            . 'not change. Both when left out.',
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'language', 'in_child']);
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
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        $found = self::gathered($theme, $languages, $read, $inChild);
        $name = (string) $theme->getName();

        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'parent' => (string) $theme->get('parent', ''),
            'languages' => $found['languages'],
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
     * What a child changes in every active language: the e-mails it has a
     * file for, the kept versions whose e-mail is gone, its other files, and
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
     * @param bool|null $inChild true for those the child has a file for, false for the others, null for both
     *
     * @return array{languages: array<int, array<string, mixed>>, emails: array<int, array<string, mixed>>, deleted_kept: array<int, array{email: string, language: string}>, other_files: array<int, string>, warnings: array<int, string>}
     */
    private static function gathered(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $languages, array $read, ?bool $inChild): array
    {
        // A call of a batch may follow one that wrote an e-mail: sizes are
        // read from the disk, not from what PHP remembers of it.
        clearstatcache();
        $counts = [];
        $emails = [];
        $deleted = [];
        $warnings = [];
        $other = self::outOfLanguages($theme, $languages);
        foreach ($languages as $iso) {
            $found = self::emails($theme, $iso);
            $ofChild = array_filter($found['emails'], static function (array $entry): bool {
                return $entry['state'] !== 'parent';
            });
            $counts[] = ['language' => $iso, 'count' => count($found['emails']), 'in_child' => count($ofChild)];
            $other = array_merge($other, $found['other_files']);
            if (!in_array($iso, $read, true)) {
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
        sort($other, SORT_STRING);

        return [
            'languages' => $counts,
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
     * @param string $email its name, as order_conf
     *
     * @return bool
     */
    public static function parentOnly(string $email): bool
    {
        return in_array(strtolower($email), self::PARENT_EMAILS, true);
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
     * a file: the one of the entry is the one to build a path from.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso the code of a language, as SomcpTool::readLanguage() gives it
     * @param string $email
     *
     * @return array<string, mixed>|null
     */
    public static function entry(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso, string $email): ?array
    {
        // A call of a batch may follow one that wrote an e-mail.
        clearstatcache();
        $found = self::emails($theme, $iso);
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
     * The two folders of an e-mail, each with its slash at the end: the one of
     * the child, and the one of what is sent without it. With no base, the
     * second is the shop's, which holds neither of its files.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of entry()
     *
     * @return array{child: string, base: string}
     */
    public static function place(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry): array
    {
        $dirs = self::directories($theme, (string) $entry['language']);

        return ['child' => $dirs['child'], 'base' => $entry['base'] === 'theme' ? $dirs['theme'] : $dirs['shop']];
    }

    /**
     * The sentence for each file an e-mail of the child has not, the other one
     * being there.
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
                $sentences[] = $entry['email'] . ' (' . $entry['language'] . ') has no .' . $extension
                    . ' in the child: customers get this e-mail in another language, or none.';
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
     *
     * @return array{emails: array<int, array<string, mixed>>, deleted_kept: array<int, string>, other_files: array<int, string>}
     */
    private static function emails(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso): array
    {
        $dirs = self::directories($theme, $iso);
        $child = self::read($dirs['child']);
        $bases = ['theme' => self::read($dirs['theme'])['emails'], 'shop' => self::read($dirs['shop'])['emails']];

        // A name of digits alone becomes a number as a key of an array.
        $names = array_map('strval', array_keys($child['emails'] + $bases['theme'] + $bases['shop']));
        sort($names, SORT_STRING);
        $emails = [];
        foreach ($names as $name) {
            $base = isset($bases['theme'][$name]) ? 'theme' : (isset($bases['shop'][$name]) ? 'shop' : null);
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
            $entry = ['email' => $name, 'language' => $iso, 'state' => $state, 'base' => $base];
            foreach (self::EXTENSIONS as $extension) {
                $entry[$extension . '_bytes'] = isset($sent[$extension]) ? (int) filesize($sent[$extension]) : null;
            }
            $entry['parent_only'] = self::parentOnly($name);
            // Only when true: it is false for nearly all.
            if ($own && isset($child['kept'][$name])) {
                $entry['previous_kept'] = true;
            }
            $emails[] = $entry;
        }
        $gone = array_map('strval', array_keys(array_diff_key($child['kept'], $child['emails'])));
        sort($gone, SORT_STRING);

        return [
            'emails' => $emails,
            'deleted_kept' => $gone,
            'other_files' => array_map(static function (string $name) use ($iso): string {
                return $iso . '/' . $name;
            }, $child['other']),
        ];
    }

    /**
     * The folders the core looks for the e-mails of a language in, in its
     * order: mails/ of the child, of its parent, then of the shop.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param string $iso
     *
     * @return array{child: string, theme: string, shop: string}
     */
    private static function directories(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $iso): array
    {
        $folder = basename($iso) . '/';

        return [
            'child' => self::childDirectory($theme) . $folder,
            'theme' => SomcpToolGetThemeCss::directory(basename((string) $theme->get('parent', ''))) . self::MAILS_DIR . $folder,
            'shop' => rtrim((string) _PS_MAIL_DIR_, '/') . '/' . $folder,
        ];
    }

    /**
     * mails/ of the child, with its slash at the end.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return string
     */
    private static function childDirectory(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): string
    {
        return SomcpToolGetThemeCss::directory(basename((string) $theme->getName())) . self::MAILS_DIR;
    }

    /**
     * What the folder of a language holds: the files of each e-mail by
     * extension, the e-mails a kept version is there for, and anything else,
     * named only. A folder is named with a slash at its end.
     *
     * @param string $dir with its slash at the end
     *
     * @return array{emails: array<int|string, array<string, string>>, kept: array<int|string, bool>, other: array<int, string>}
     */
    private static function read(string $dir): array
    {
        $found = ['emails' => [], 'kept' => [], 'other' => []];
        foreach (self::names($dir) as $name) {
            $file = $dir . $name;
            if (is_link($file) || !is_file($file)) {
                $found['other'][] = self::readable($name) . (is_dir($file) ? '/' : '');
                continue;
            }
            $kept = substr($name, -strlen(self::KEPT)) === self::KEPT;
            $parts = explode('.', $kept ? substr($name, 0, -strlen(self::KEPT)) : $name);
            if (count($parts) !== 2 || preg_match(self::NAME_PATTERN, $parts[0]) !== 1 || !in_array($parts[1], self::EXTENSIONS, true)) {
                $found['other'][] = self::readable($name);
            } elseif ($kept) {
                $found['kept'][$parts[0]] = true;
            } else {
                $found['emails'][$parts[0]][$parts[1]] = $file;
            }
        }

        return $found;
    }

    /**
     * What mails/ of the child holds beside the folders of the languages of
     * the shop: its own files, and the folders that are none of them.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<int, string> $languages
     *
     * @return array<int, string>
     */
    private static function outOfLanguages(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $languages): array
    {
        $dir = self::childDirectory($theme);
        $other = [];
        foreach (self::names($dir) as $name) {
            $folder = is_dir($dir . $name);
            if (!$folder || is_link($dir . $name) || !in_array($name, $languages, true)) {
                $other[] = self::readable($name) . ($folder ? '/' : '');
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

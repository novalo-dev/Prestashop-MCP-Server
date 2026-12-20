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
 * somcp_get_theme_email - the text of one e-mail of a child theme of Classic
 * or Hummingbird, in one language: the one the shop sends, the one sent
 * without the child, or the version kept before a change. The back office has
 * no screen for it: an integrator opens the two files.
 *
 * They are not templates: Mail::send() replaces the names between braces by
 * their value and reads nothing else in them. Those names are answered,
 * since a value is only given to the ones the e-mail had already. The lists
 * drawn inside an e-mail are templates: what they read of each line is
 * answered in their place.
 *
 * No path is built from a value of the call: the e-mail given is compared with
 * those somcp_list_theme_emails finds on the disk, and the one found is the
 * one read.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the e-mails found and the read of a file are those of
// the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeTemplate.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';

class SomcpToolGetThemeEmail
{
    /**
     * @var int the largest file of an e-mail the module writes: the limit
     *          answered is the limit a write applies
     */
    public const MAX_BYTES = 100000;

    /** @var array<int, string> What can be read of an e-mail. */
    public const VERSIONS = ['used', 'parent', 'previous'];

    /** @var array<int, string> The files a call can ask for. */
    public const FORMATS = ['both', 'html', 'txt'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme_email',
            Somcp::t('Read an e-mail of a child theme'),
            'Reads one e-mail of a child theme of Classic or Hummingbird in one language, as the shop sends it: html '
                . 'and txt, its variables and its state. Read the txt first to know what it says, the html to change '
                . 'it: the html is fifty times longer. The names between braces are filled when it is sent: kept as '
                . 'they are. Of a part_of, html is a Smarty template. version parent is the one sent without the child. Read only. The subject is in the '
                . 'translations (somcp_list_translations, email_subject). Not for what was sent '
                . '(somcp_list_email_logs).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'email' => [
                        'type' => 'string',
                        'description' => 'The e-mail, as emails[].email of somcp_list_theme_emails gives it: '
                            . 'order_conf, or module:ps_emailsubscription/newsletter_conf for one of a module.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one active language of the shop (en, fr). The default language '
                            . 'when left out.',
                    ],
                    'version' => [
                        'type' => 'string',
                        'enum' => self::VERSIONS,
                        'description' => 'used (default): the one sent; parent: the one sent without the child; '
                            . 'previous: the one the child keeps, of an e-mail taken out too.',
                    ],
                    'format' => [
                        'type' => 'string',
                        'enum' => self::FORMATS,
                        'description' => 'both (default), or one file alone: html or txt.',
                    ],
                ],
                'required' => ['email'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_list_theme_emails.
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'email', 'language', 'version', 'format']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $idShop = Somcp::currentShopId();
        $language = SomcpTool::readLanguage($arguments, $idShop);
        $version = $arguments['version'] ?? 'used';
        $known = in_array($version, self::VERSIONS, true);
        $format = $arguments['format'] ?? 'both';
        // With nothing but its kept version left, there is nothing else to read.
        $entry = self::entryOf($arguments['email'] ?? null, $theme, $language[1] ?? null, !$known || $version === 'previous', $errors);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if (!$known) {
            $errors[] = SomcpTool::oneOf('version', self::VERSIONS);
        } elseif ($entry !== null && $version === 'parent' && $entry['state'] === 'new') {
            $errors[] = 'version: neither ' . (strpos($entry['email'], SomcpToolListThemeTemplates::MODULE_PREFIX) === 0
                ? 'the parent theme nor the module' : 'the parent nor the shop')
                . ' has an e-mail ' . $entry['email'] . ' in ' . $entry['language'];
        } elseif ($entry !== null && $version === 'previous' && !$entry['previous_kept']) {
            $errors[] = 'version: no earlier version is kept for this e-mail';
        }
        if (!in_array($format, self::FORMATS, true)) {
            $errors[] = SomcpTool::oneOf('format', self::FORMATS);
        }
        if ($errors !== [] || $theme === null || $entry === null) {
            return SomcpTool::refused('read', $errors);
        }

        return SomcpTool::json(self::answer($theme, $entry, $version, $format));
    }

    /**
     * The entry of the e-mail a call names, or null with the reason in
     * $errors. Public: every tool of one e-mail names it, and refuses it, the
     * same way.
     *
     * @param mixed $wanted the value of email
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme null when the call names none: the name alone is checked
     * @param string|null $iso the code of the language, null when the call names none
     * @param bool $gone whether an e-mail with nothing but its kept version left is one
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>|null
     */
    public static function entryOf($wanted, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $iso, bool $gone, array &$errors): ?array
    {
        if ($wanted === null || $wanted === '') {
            $errors[] = 'email: required - find it with somcp_list_theme_emails (emails[].email)';

            return null;
        }
        $named = is_string($wanted) && SomcpToolListThemeEmails::wellNamed($wanted);
        if ($named && ($theme === null || $iso === null)) {
            return null;
        }
        $entry = $named ? SomcpToolListThemeEmails::entry($theme, $iso, $wanted) : null;
        if ($entry === null || ($entry['state'] === null && !$gone)) {
            $errors[] = SomcpTool::notFound('email', 'e-mail', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_list_theme_emails', 'emails[].email');

            return null;
        }

        return $entry;
    }

    /**
     * What the read answers of an e-mail. Public: the tool that writes one
     * compares with it what it is given back.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of SomcpToolListThemeEmails::entry()
     * @param string $version one of VERSIONS the e-mail has
     * @param string $format one of FORMATS
     *
     * @return array<string, mixed>
     */
    public static function answer(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry, string $version, string $format): array
    {
        $texts = self::texts($theme, $entry, $version);
        $name = (string) $theme->getName();
        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'parent' => (string) $theme->get('parent', ''),
            'email' => $entry['email'],
            'language' => $entry['language'],
            'version' => $version,
            'format' => $format,
        ];
        // An e-mail of the child with one file of the two is the one the list
        // warns about, in the same words.
        $ofChild = $version === 'used' && $entry['state'] !== 'parent';
        $warnings = $ofChild ? SomcpToolListThemeEmails::missing($entry) : [];
        foreach ($texts as $extension => $text) {
            $end = pathinfo(SomcpToolListThemeEmails::fileOf((string) $entry['email'], $extension), PATHINFO_EXTENSION);
            if ($text === null && !$ofChild) {
                $warnings[] = 'This version has no .' . $end . '.';
            }
            if ($format !== 'both' && $format !== $extension) {
                continue;
            }
            // As the template read: a file left in another encoding would
            // break the JSON of the answer, so its size is told, not its text.
            if ($text !== null && !mb_check_encoding($text, 'UTF-8')) {
                $answer[$extension] = null;
                $warnings[] = 'The .' . $end . ' is not text the module can read.';
            } else {
                $answer[$extension] = $text;
            }
        }
        foreach ($texts as $extension => $text) {
            $answer[$extension . '_bytes'] = $text === null ? null : strlen($text);
        }
        $answer['max_bytes'] = self::MAX_BYTES;
        $answer['variables'] = self::variablesOf((string) $entry['email'], $texts);
        if ($version === 'used' && $entry['state'] === 'changed') {
            $answer['base_variables'] = array_values(array_diff(
                self::variablesOf((string) $entry['email'], self::texts($theme, $entry, 'parent')),
                $answer['variables']
            ));
        }
        $answer += [
            'state' => $entry['state'],
            'base' => $entry['base'],
            'parent_only' => $entry['parent_only'],
        ] + array_intersect_key($entry, ['part_of' => true, 'sent_from' => true]) + [
            'previous_kept' => $entry['previous_kept'],
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
        ];
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return $answer;
    }

    /**
     * The names between braces of a text, {order_name}, each once, sorted:
     * what Mail::send() fills. A rule of a style sheet is between braces too,
     * with colons or spaces, and is not one. One rule, for the read and for
     * the tool that writes an e-mail.
     *
     * @param string $text
     *
     * @return array<int, string>
     */
    public static function variables(string $text): array
    {
        preg_match_all('/\{[a-zA-Z0-9_]+\}/', $text, $matches);
        $names = array_values(array_unique($matches[0]));
        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * What an e-mail is filled with: the names between braces of its two
     * files, or, for a list drawn inside one, what they read of each line.
     *
     * @param string $email
     * @param array<string, string|null> $texts as texts() gives them
     *
     * @return array<int, string>
     */
    private static function variablesOf(string $email, array $texts): array
    {
        if (!isset(SomcpToolListThemeEmails::PARTS[$email])) {
            return self::variables(implode("\n", $texts));
        }
        $keys = [];
        foreach (array_filter($texts, 'is_string') as $text) {
            // One that does not draw, written by hand, is read by its tags.
            $keys = array_merge($keys, SomcpThemeEmail::listVariables($email, $text) ?? self::lineKeys($text));
        }
        $keys = array_values(array_unique($keys));
        sort($keys, SORT_STRING);

        return $keys;
    }

    /**
     * The keys a list names of its lines, each once: reference for
     * $product['reference'] and for $product.reference.
     *
     * @param string $text a Smarty template
     *
     * @return array<int, string>
     */
    private static function lineKeys(string $text): array
    {
        // $smarty holds what Smarty gives, not a line.
        preg_match_all('/\$(?!smarty\b)\w+(?:\.|\[\s*["\'])(\w+)/', $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * The text of each file of one version of an e-mail, null for one that is
     * not there. Public: the tool that writes one starts from them.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of SomcpToolListThemeEmails::entry()
     * @param string $version one of VERSIONS
     *
     * @return array<string, string|null>
     */
    public static function texts(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry, string $version): array
    {
        ['child' => $child, 'sent' => $sent, 'base' => $base] = SomcpToolListThemeEmails::place($theme, $entry);
        $texts = [];
        foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
            $dir = ['used' => $sent[$extension], 'parent' => $base[$extension]][$version] ?? $child;
            $file = SomcpToolListThemeEmails::fileOf((string) $entry['email'], $extension);
            if ($version === 'previous') {
                $file = SomcpToolListThemeEmails::previousOf($file);
            }
            // The list follows no symbolic link, and neither does the read.
            $there = is_file($dir . $file) && !is_link($dir . $file);
            $texts[$extension] = $there ? SomcpToolGetThemeTemplate::text($dir, $file) : null;
        }

        return $texts;
    }
}

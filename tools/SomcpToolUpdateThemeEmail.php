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
 * somcp_update_theme_email - changes one e-mail the shop sends, in one
 * language, in a child theme of Classic or Hummingbird: a passage, or a whole
 * file, and keeps the version it replaces so one call puts it back. The back
 * office has no screen for it: an integrator edits the files.
 *
 * The core takes both files of an e-mail from the first folder that has one of
 * them, so both are always written, and put in place together: an e-mail with
 * one file of the two is sent in another language, or not at all.
 *
 * None is kept that SomcpThemeEmail::problems() refuses, the version put back
 * included: what the shop sends may have changed since. The e-mails of the
 * sign-in and the payment stay the shop's.
 *
 * A list drawn inside an e-mail is written the same way, its .html being a
 * Smarty template: listProblems() draws it on sample orders first, since one
 * that stops would stop the order being recorded.
 *
 * One of a module is written the same way, in modules/<module>/mails/ of the
 * child: the module itself is never touched, and its own file is what says
 * which names between braces it fills.
 *
 * With start_from, it writes an e-mail the shop has not, for a status the
 * merchant added: it starts from one of the shop, and only the names between
 * braces a status fills are taken in it, whatever the one it starts from has.
 *
 * No path is built from a value of the call: the e-mail is the one
 * somcp_list_theme_emails finds on the disk. Only a new one takes its name from
 * the call, lowercase letters, digits and _ alone.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the e-mails found, the read given back and the renames
// are those of the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';
require_once __DIR__ . '/SomcpToolGetThemeEmail.php';
require_once __DIR__ . '/SomcpToolCreateOrderStatus.php';

class SomcpToolUpdateThemeEmail
{
    /** @var int the most passages one call replaces */
    private const MAX_REPLACE = 20;

    /**
     * The name of a new e-mail: 62 characters, as NAME_PATTERN of the list,
     * and no capital, two names that differ by one being the same file on
     * some servers.
     *
     * @var string
     */
    private const NEW_NAME = '/^[a-z0-9_]{1,62}$/D';

    /**
     * @var array<int, string> what somcp_get_theme_email works out itself: accepted when given back unchanged,
     *                         so its answer can be given back with html or txt changed
     */
    private const COMPUTED = [
        'parent', 'version', 'format', 'html_bytes', 'txt_bytes', 'max_bytes', 'variables', 'base_variables', 'state',
        'base', 'parent_only', 'part_of', 'sent_from', 'previous_kept', 'in_use', 'shops', 'warning',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $computed = [];
        foreach (self::COMPUTED as $field) {
            $computed[$field] = ['description' => 'As somcp_get_theme_email returns it, accepted unchanged only: worked out by the shop.'];
        }

        return new SomcpTool(
            'somcp_update_theme_email',
            Somcp::t('Write an e-mail of a child theme'),
            'Changes one e-mail of the shop or of a module, in one language, in a child theme of Classic or Hummingbird. '
                . 'start_from writes a new one, for an order status. '
                . 'Read it first (somcp_get_theme_email), show the text and ask. Change html and txt alike; '
                . 'keep the names between braces. The old version is kept. Order lines: '
                . 'order_conf_product_list, its head order_conf: both. Design > Email Theme, Overwrite '
                . 'templates, writes over it. Replayable but for replace. Not for the subject or words of '
                . 'every e-mail (somcp_update_translation), the logo '
                . '(somcp_update_logos), a message (somcp_send_marketing_email).',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_email returns.',
                    ],
                    'email' => [
                        'type' => 'string',
                        'description' => 'The e-mail, as emails[].email of somcp_list_theme_emails gives it: '
                            . 'order_conf, module:ps_emailsubscription/newsletter_conf. Not a parent_only one (sign-in, '
                            . 'payment).',
                    ],
                    'start_from' => [
                        'type' => ['string', 'null'],
                        'description' => 'Writes a new e-mail named email (a-z, 0-9, _) from this one of the shop, as '
                            . 'emails[].email gives it: preparation. Change its text with replace, or html and txt.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one active language of the shop (en, fr). The default language '
                            . 'when left out.',
                    ],
                    'html' => [
                        'type' => 'string',
                        'description' => 'The whole new .html, 100000 bytes at most. Left as it is sent when left out.',
                    ],
                    'txt' => [
                        'type' => 'string',
                        'description' => 'The whole new .txt, the plain text some mail programs show, 100000 bytes '
                            . 'at most, without <. Left as it is sent when left out.',
                    ],
                    'replace' => [
                        'type' => 'array',
                        'description' => '1 to 20 passages changed in what is sent today, in this order. Not with '
                            . 'html nor txt.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'file' => [
                                    'type' => 'string',
                                    'enum' => SomcpToolListThemeEmails::EXTENSIONS,
                                    'description' => 'The file it is in.',
                                ],
                                'find' => [
                                    'type' => 'string',
                                    'description' => 'The passage, exactly as somcp_get_theme_email gives it, there once.',
                                ],
                                'by' => [
                                    'type' => 'string',
                                    'description' => 'What takes its place, empty to take it out.',
                                ],
                            ],
                            'required' => ['file', 'find', 'by'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'restore_previous' => [
                        'type' => 'boolean',
                        'description' => 'true puts back the two files kept before the last write, and keeps the '
                            . 'current ones in their place, so a second call undoes the first. Not with html, txt '
                            . 'nor replace.',
                    ],
                ] + $computed,
                'required' => ['theme', 'email'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as
            // somcp_update_theme_template: the edit right.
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

        $errors = SomcpTool::unknownFields($arguments, array_merge(
            ['theme', 'email', 'start_from', 'language', 'html', 'txt', 'replace', 'restore_previous'],
            self::COMPUTED
        ));
        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            // Required, as every write of a theme: never the shop's theme
            // without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        $idShop = Somcp::currentShopId();
        $language = SomcpTool::readLanguage($arguments, $idShop);
        $isNew = ($arguments['start_from'] ?? null) !== null;
        $start = null;
        if ($isNew) {
            $entry = self::newEntry($arguments['email'] ?? null, $theme, $language[1] ?? null, $errors);
            $start = self::startOf($arguments['start_from'], $theme, $language[1] ?? null, $errors);
        } else {
            $entry = self::writable($arguments, $theme, $language[1] ?? null, $errors);
        }
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        self::computed($arguments, $theme, $entry, $errors);
        $asked = self::asked($arguments, $errors);

        if ($theme === null || $entry === null || $asked === null || ($isNew && $start === null)) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($start !== null) {
            // What the customers get of the e-mail it starts from.
            $base = SomcpToolGetThemeEmail::texts($theme, $start, 'used');
        } elseif ($entry['base'] === null) {
            // Only in the child: its own text is all there is to compare with,
            // or the one kept when it was taken out.
            $base = SomcpToolGetThemeEmail::texts($theme, $entry, $entry['state'] === null ? 'previous' : 'used');
        } else {
            $base = SomcpToolGetThemeEmail::texts($theme, $entry, 'parent');
        }
        // The child's own two files: null for one it has not.
        $own = $entry['state'] === 'parent' ? ['html' => null, 'txt' => null] : SomcpToolGetThemeEmail::texts($theme, $entry, 'used');
        // What is sent for a file the child has not: the base, or, for a list
        // inside an e-mail, the English one of the child.
        // A new e-mail has the text it starts from.
        $instead = $start !== null ? $base : SomcpToolGetThemeEmail::texts($theme, ['state' => 'parent'] + $entry, 'used');
        $sent = [];
        foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
            $sent[$extension] = (string) ($own[$extension] ?? $instead[$extension]);
        }
        $texts = self::newTexts($asked, $theme, $entry, $sent, $errors);
        if ($texts !== null) {
            $opens = $asked['restore'] ? 'restore_previous: the version kept no longer passes the check - ' : '';
            $given = [$texts['html'], $texts['txt'], (string) $base['html'], (string) $base['txt'], $idShop];
            $problems = isset($entry['part_of'])
                ? SomcpThemeEmail::listProblems($entry['email'], ...$given)
                : SomcpThemeEmail::problems(...array_merge($given, [$entry['base'] === null ? SomcpThemeEmail::STATUS : [], $start === null]));
            foreach ($problems as $problem) {
                $errors[] = $opens . $problem;
            }
        }
        $root = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
        $dir = substr(SomcpToolListThemeEmails::place($theme, $entry)['child'], strlen($root));
        $paths = [];
        foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
            $paths[$extension] = $dir . SomcpToolListThemeEmails::fileOf($entry['email'], $extension);
            $link = SomcpToolUpdateThemeFile::linkOn($root, $paths[$extension]);
            if ($link !== null) {
                $errors[] = 'email: ' . $link . ' is a symbolic link in the child theme, which the module never follows';
            }
        }
        if ($errors !== [] || $texts === null) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($texts === $own) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => SomcpToolUpdateThemeCss::card($theme),
                'email' => $entry['email'],
                'language' => $entry['language'],
                'reason' => 'The e-mail already holds these texts.',
            ]);
        }
        if (!self::write($root, $paths, $asked['restore'] ? null : $texts)) {
            return SomcpToolUpdateThemeFile::failed($idEmployee, 'The e-mail', 'somcp_list_theme_emails', 'theme_email_update_failed');
        }
        if (isset($entry['part_of'])) {
            // Drawn by the Smarty of the storefront, which keeps the old one
            // compiled, for good with "Never recompile template files".
            Tools::clearSmartyCache();
        }

        SomcpLogger::log('theme_email_updated', SomcpLogger::OUTCOME_SUCCESS, $theme->getName() . ' ' . $entry['email'] . ' '
            . $entry['language'] . ' ' . strlen($texts['html']) . ' + ' . strlen($texts['txt']) . ' bytes'
            . ($asked['restore'] ? ' restored' : ''), '', $idEmployee);

        $entry = SomcpToolListThemeEmails::entry($theme, $entry['language'], $entry['email']) ?? $entry;
        $read = SomcpToolGetThemeEmail::answer($theme, $entry, 'used', 'txt');
        $created = $own['html'] === null && $own['txt'] === null;
        $answer = [
            'changed' => true,
            'created' => $created,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'email' => $entry['email'],
            'language' => $entry['language'],
            'state' => $entry['state'],
            'base' => $entry['base'],
            'html_bytes' => strlen($texts['html']),
            'txt_bytes' => strlen($texts['txt']),
            'previous_html_bytes' => $own['html'] === null ? null : strlen($own['html']),
            'previous_txt_bytes' => $own['txt'] === null ? null : strlen($own['txt']),
            'restored' => $asked['restore'],
            'previous_kept' => $entry['previous_kept'],
            'variables' => $read['variables'],
            'base_variables' => $read['base_variables'] ?? [],
        ];
        $warning = self::warning($theme, $answer, $texts, $sent);
        if ($warning !== '') {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The entry of the new e-mail a call writes, as an e-mail with no text
     * yet, or null with the reason in $errors. The child may have it in
     * another language: that is how the second one is written.
     *
     * @param mixed $wanted the value of email
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param string|null $iso
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>|null
     */
    private static function newEntry($wanted, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $iso, array &$errors): ?array
    {
        if (!is_string($wanted) || preg_match(self::NEW_NAME, $wanted) !== 1) {
            $errors[] = 'email: lowercase letters, digits and _, 62 at most';

            return null;
        }
        // The pattern already allows a bare name only; basename() keeps every
        // path built from it in its folder, whatever the pattern becomes.
        $wanted = basename($wanted);
        // Refused even where the shop has no file for it: a module or the core
        // may send one of that name.
        if (SomcpToolListThemeEmails::parentOnly($wanted)) {
            $errors[] = 'email: ' . $wanted . ' belongs to the sign-in or the payment and stays as it is';

            return null;
        }
        if ($theme === null || $iso === null) {
            return null;
        }
        $entry = SomcpToolListThemeEmails::entry($theme, $iso, $wanted);
        if (($entry['state'] ?? null) !== null || SomcpToolListThemeEmails::taken($theme, $wanted)) {
            $errors[] = 'email: the shop already has ' . $wanted . ' - choose another name, or leave start_from out to change it';

            return null;
        }

        return $entry ?? [
            'email' => $wanted,
            'language' => $iso,
            'state' => null,
            'base' => null,
            'html_bytes' => null,
            'txt_bytes' => null,
            'parent_only' => false,
            'previous_kept' => false,
        ];
    }

    /**
     * The entry of the e-mail a new one starts from, or null with the reason
     * in $errors: one the shop sends in that language, never one of a module,
     * of the sign-in or the payment, nor a list drawn inside another.
     *
     * @param mixed $wanted the value of start_from
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param string|null $iso
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>|null
     */
    private static function startOf($wanted, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $iso, array &$errors): ?array
    {
        $named = is_string($wanted) && SomcpToolListThemeEmails::wellNamed($wanted);
        if ($named && (SomcpToolListThemeEmails::parentOnly($wanted) || isset(SomcpToolListThemeEmails::PARTS[$wanted])
            || strpos($wanted, SomcpToolListThemeTemplates::MODULE_PREFIX) === 0)) {
            $errors[] = 'start_from: ' . $wanted . ' cannot be the start of an e-mail of a status';

            return null;
        }
        if ($named && ($theme === null || $iso === null)) {
            return null;
        }
        $entry = $named ? SomcpToolListThemeEmails::entry($theme, $iso, $wanted) : null;
        if ($entry === null || $entry['state'] === null) {
            $errors[] = SomcpTool::notFound('start_from', 'e-mail', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_list_theme_emails', 'emails[].email');

            return null;
        }

        return $entry;
    }

    /**
     * The entry of the e-mail a call writes, or null with the reason in
     * $errors: not one of the sign-in or the payment, nor one of a module
     * only the child has. One of the shop only the child has is written, and
     * put back once taken out.
     *
     * @param array<string, mixed> $arguments
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param string|null $iso
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>|null
     */
    private static function writable(array $arguments, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?string $iso, array &$errors): ?array
    {
        $wanted = $arguments['email'] ?? null;
        // Before the lookup: the reason is the same when the shop has none.
        if (is_string($wanted) && SomcpToolListThemeEmails::parentOnly($wanted)) {
            $errors[] = 'email: ' . $wanted . ' belongs to the sign-in or the payment and stays as it is';

            return null;
        }
        $entry = SomcpToolGetThemeEmail::entryOf($wanted, $theme, $iso, true, $errors);
        if ($entry === null || $entry['base'] !== null) {
            return $entry;
        }
        if (strpos($entry['email'], SomcpToolListThemeTemplates::MODULE_PREFIX) === 0) {
            $errors[] = 'email: ' . $entry['email'] . ' is only in the child, with nothing to compare it with - it is not changed here';

            return null;
        }
        // Nothing but its kept version left: there is no text to change.
        if ($entry['state'] === null && ($arguments['restore_previous'] ?? false) !== true) {
            $errors[] = SomcpTool::notFound('email', 'e-mail', $entry['email'], 'somcp_list_theme_emails', 'emails[].email');

            return null;
        }

        return $entry;
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds, as somcp_update_theme_template: compared with the read made
     * again, of the version and the format it names. With no e-mail to read,
     * every one given is refused.
     *
     * @param array<string, mixed> $arguments
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param array<string, mixed>|null $entry
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?array $entry, array &$errors): void
    {
        // null is a value left out: the size of a missing file is one.
        $given = array_filter(array_intersect_key($arguments, array_flip(self::COMPUTED)), static function ($value): bool {
            return $value !== null;
        });
        if ($given === []) {
            return;
        }
        $read = [];
        if ($theme !== null && $entry !== null) {
            $version = $given['version'] ?? 'used';
            // Read as the version it was read in, when the e-mail has it.
            if (!in_array($version, SomcpToolGetThemeEmail::VERSIONS, true) || ($version === 'previous' && !$entry['previous_kept'])) {
                $version = 'used';
            }
            $format = $given['format'] ?? 'both';
            $read = SomcpToolGetThemeEmail::answer(
                $theme,
                $entry,
                $version,
                in_array($format, SomcpToolGetThemeEmail::FORMATS, true) ? $format : 'both'
            );
        }
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * What the call changes, its shape checked, or null with the reasons in
     * $errors: the new texts, the passages to replace, or the version kept.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return array{texts: array<string, string>, replace: array<int, array{file: string, find: string, by: string}>, restore: bool}|null
     */
    private static function asked(array $arguments, array &$errors): ?array
    {
        $problems = [];
        $restore = $arguments['restore_previous'] ?? false;
        if (!is_bool($restore)) {
            $problems[] = 'restore_previous: true or false';
            $restore = false;
        }
        $texts = [];
        foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
            $text = $arguments[$extension] ?? null;
            if ($text === null) {
                continue;
            }
            if (!is_string($text)) {
                $problems[] = $extension . ': the whole .' . $extension . ' as text';
            }
            $texts[$extension] = is_string($text) ? $text : '';
        }
        $replace = $arguments['replace'] ?? null;
        if ($restore && ($texts !== [] || $replace !== null)) {
            $problems[] = 'restore_previous: give it alone, without html, txt nor replace';
        }
        if ($replace !== null && $texts !== []) {
            $problems[] = 'replace: give html and txt, or replace, not both';
        }
        $isNew = ($arguments['start_from'] ?? null) !== null;
        if ($restore && $isNew) {
            $problems[] = 'restore_previous: give it alone, without start_from';
        }
        if (!$restore && $texts === [] && $replace === null) {
            $problems[] = $isNew
                ? 'html: required - give the text of the new e-mail, or the passages to replace'
                : 'html: required - give html, txt, replace or restore_previous: true';
        }
        $passages = $replace === null ? [] : self::passages($replace, $problems);
        $errors = array_merge($errors, $problems);

        return $problems === [] ? ['texts' => $texts, 'replace' => $passages, 'restore' => $restore] : null;
    }

    /**
     * The passages of replace, each of its shape, the others in $problems.
     *
     * @param mixed $replace
     * @param array<int, string> $problems
     *
     * @return array<int, array{file: string, find: string, by: string}>
     */
    private static function passages($replace, array &$problems): array
    {
        if (!is_array($replace) || !array_is_list($replace) || $replace === [] || count($replace) > self::MAX_REPLACE) {
            $problems[] = 'replace: a list of 1 to ' . self::MAX_REPLACE . ' {file, find, by}';

            return [];
        }
        $passages = [];
        foreach ($replace as $i => $given) {
            $path = 'replace[' . $i . ']';
            if (!is_array($given) || ($given !== [] && array_is_list($given))) {
                $problems[] = $path . ': {file, find, by}';
                continue;
            }
            $problems = array_merge($problems, SomcpTool::unknownFields($given, ['file', 'find', 'by'], [], $path . '.'));
            $file = $given['file'] ?? null;
            $find = $given['find'] ?? null;
            $by = $given['by'] ?? null;
            if (!in_array($file, SomcpToolListThemeEmails::EXTENSIONS, true)) {
                $problems[] = SomcpTool::oneOf($path . '.file', SomcpToolListThemeEmails::EXTENSIONS);
            }
            if (!is_string($find) || $find === '') {
                $problems[] = $path . '.find: required - the passage as somcp_get_theme_email gives it';
            }
            if (!is_string($by)) {
                $problems[] = $path . '.by: required - the text that takes its place, empty to take it out';
            }
            $passages[] = [
                'file' => is_string($file) ? $file : '',
                'find' => is_string($find) ? $find : '',
                'by' => is_string($by) ? $by : '',
            ];
        }

        return $passages;
    }

    /**
     * The two texts the call gives the e-mail, or null with the reasons in
     * $errors. A file the call does not name is the one sent today.
     *
     * @param array{texts: array<string, string>, replace: array<int, array{file: string, find: string, by: string}>, restore: bool} $asked
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array<string, mixed> $entry
     * @param array<string, string> $sent the texts sent today
     * @param array<int, string> $errors
     *
     * @return array{html: string, txt: string}|null
     */
    private static function newTexts(array $asked, PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry, array $sent, array &$errors): ?array
    {
        if ($asked['restore']) {
            $kept = SomcpToolGetThemeEmail::texts($theme, $entry, 'previous');
            if ($kept['html'] === null || $kept['txt'] === null) {
                $errors[] = 'restore_previous: no earlier version is kept for this e-mail';

                return null;
            }

            return ['html' => $kept['html'], 'txt' => $kept['txt']];
        }
        $texts = array_merge($sent, $asked['texts']);
        $found = true;
        foreach ($asked['replace'] as $i => $passage) {
            $file = $passage['file'];
            $times = substr_count($texts[$file], $passage['find']);
            if ($times === 1) {
                $texts[$file] = str_replace($passage['find'], $passage['by'], $texts[$file]);
                continue;
            }
            $found = false;
            $errors[] = 'replace[' . $i . '].find: ' . ($times === 0
                ? 'not in the ' . $file . ' - read it again with somcp_get_theme_email'
                : $times . ' times in the ' . $file . ' - give more of the text around it');
        }

        return $found ? ['html' => $texts['html'], 'txt' => $texts['txt']] : null;
    }

    /**
     * Writes the two files, their folders made when missing, those they
     * replace kept, or puts the kept ones back: both done, or nothing changed.
     *
     * @param string $root the folder of the child, with its slash at the end
     * @param array<string, string> $paths its two files from there, by extension
     * @param array{html: string, txt: string}|null $texts null to put the kept versions back
     *
     * @return bool
     */
    private static function write(string $root, array $paths, ?array $texts): bool
    {
        $made = [];
        $written = [];
        $asides = [];
        $steps = [];
        $files = [];
        foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
            $files[$extension] = $root . $paths[$extension];
        }
        $ok = SomcpToolUpdateThemeFile::makeFolders($root, $paths['html'], $made);
        // A file the child has alone, put there by hand: the version kept of
        // the one it has not is of another e-mail than the one kept now.
        $half = is_file($files['html']) !== is_file($files['txt']);
        foreach ($files as $extension => $file) {
            if (!$ok) {
                break;
            }
            $tmp = null;
            if ($texts !== null) {
                // Both whole beside their place first: a full disk stops the
                // call before the e-mail changes.
                $tmp = SomcpToolUpdateThemeFile::beside($file, 'tmp');
                $written[] = $tmp;
                $ok = @file_put_contents($tmp, $texts[$extension]) === strlen($texts[$extension]);
            }
            $previous = SomcpToolListThemeEmails::previousOf($file);
            $aside = SomcpToolUpdateThemeFile::beside($file, 'old');
            $asides[] = $aside;
            if ($texts !== null && $half && !is_file($file) && is_file($previous)) {
                $steps[] = [$previous, $aside];
            }
            $steps = array_merge($steps, SomcpToolUpdateThemeFile::steps($file, $tmp, $previous, $aside));
        }
        // One list of renames for the two files: one that fails undoes both.
        $ok = $ok && SomcpToolUpdateThemeFile::moves($steps);
        foreach ($ok ? $asides : $written as $left) {
            if (is_file($left)) {
                @unlink($left);
            }
        }
        if (!$ok) {
            SomcpToolUpdateThemeFile::unmake($made);
        }

        return $ok;
    }

    /**
     * What the merchant must know of the e-mail written, sentence by sentence,
     * empty when nothing.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array<string, mixed> $answer what the call answers
     * @param array{html: string, txt: string} $texts the texts written
     * @param array<string, string> $sent those sent before the call
     *
     * @return string
     */
    private static function warning(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $answer, array $texts, array $sent): string
    {
        $sentences = [SomcpToolUpdateThemeCss::warning($theme)];
        $inUse = (string) $theme->getName() === (string) Somcp::currentShop()->theme_name;
        $ofNew = $answer['state'] === 'new' ? self::ofNew($theme, $answer, $inUse) : null;
        // The shop sends one only the child has when a status has it alone.
        if ($inUse && ($ofNew === null || $ofNew['sent'])) {
            $sentences[] = 'The shop sends it now.';
        }
        $sentences = array_merge($sentences, $ofNew['sentences'] ?? []);
        $html = $texts['html'] !== $sent['html'];
        if ($html !== ($texts['txt'] !== $sent['txt'])) {
            $end = '.' . pathinfo(SomcpToolListThemeEmails::fileOf($answer['email'], 'html'), PATHINFO_EXTENSION);
            $sentences[] = $html
                ? 'Only the ' . $end . ' changed: the .txt, which some mail programs show, still says what it said.'
                : 'Only the .txt changed: the ' . $end . ', which most mail programs show, still says what it said.';
        }
        if ($answer['base_variables'] !== []) {
            $sentences[] = 'It no longer gives ' . implode(', ', $answer['base_variables']) . '.';
        }
        if ($answer['state'] === 'same') {
            $sentences[] = $answer['base'] === 'module'
                ? 'The e-mail says the same as the one of the module and no longer follows its updates.'
                : 'The e-mail says the same as the one of ' . ($answer['base'] === 'theme' ? 'the parent theme' : 'the shop')
                    . ' and no longer follows its translations.';
        }

        return implode(' ', array_filter(array_merge($sentences, self::ofList($theme, $answer, $texts))));
    }

    /**
     * What the merchant must know of an e-mail only the child has: whether a
     * status sends it, the languages without it, and the theme it waits for.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array<string, mixed> $answer what the call answers
     * @param bool $inUse whether the theme is the one of the shop
     *
     * @return array{sent: bool, sentences: array<int, string>}
     */
    private static function ofNew(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $answer, bool $inUse): array
    {
        $sent = SomcpToolCreateOrderStatus::statusesSending([$answer['email']]) !== [];
        $sentences = [];
        if (!$sent) {
            $sentences[] = 'No status sends it yet: give its name in email_template of somcp_create_order_status or somcp_update_order_status.';
        }
        $written = [];
        $without = [];
        foreach (SomcpTool::activeLanguages(Somcp::currentShopId()) as $idLang => $iso) {
            $entry = SomcpToolListThemeEmails::entry($theme, $iso, $answer['email']);
            if (($entry['state'] ?? null) === null) {
                $without[] = $iso;
            } else {
                $written[$idLang] = $iso;
            }
        }
        if ($without !== []) {
            // As Mail::send() goes on: the default language, then English.
            $instead = 'no e-mail.';
            if (isset($written[(int) Configuration::get('PS_LANG_DEFAULT')])) {
                $instead = 'the one of the default language.';
            } elseif (in_array('en', $written, true)) {
                $instead = 'the English one.';
            }
            $sentences[] = 'Not written in ' . implode(', ', $without) . ': an order in one of them gets ' . $instead;
        }
        if (!$inUse) {
            $sentences[] = 'This theme is not in use: a status can only take it once it is.';
        }

        return ['sent' => $sent, 'sentences' => $sentences];
    }

    /**
     * What the merchant must know of a list drawn inside an e-mail: which
     * e-mail shows it, the languages the English one goes to, and the links of
     * the files gone. Empty for any other e-mail.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array<string, mixed> $answer what the call answers
     * @param array{html: string, txt: string} $texts the texts written
     *
     * @return array<int, string>
     */
    private static function ofList(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $answer, array $texts): array
    {
        $of = SomcpToolListThemeEmails::PARTS[$answer['email']] ?? null;
        if ($of === null) {
            return [];
        }
        $sentences = [$of === 'download_product' ? 'The e-mail of the downloads draws it.' : 'The order confirmation draws it.'];
        $others = $answer['language'] === SomcpToolListThemeEmails::PART_FALLBACK
            ? SomcpToolListThemeEmails::sentInEnglish($theme, $answer['email']) : [];
        if ($others !== []) {
            $sentences[] = 'Sent in ' . implode(', ', $others) . ' too, which ' . (count($others) === 1 ? 'has none of its own.' : 'have none of their own.');
        }
        if ($of === 'download_product') {
            // Read file by file: a mail program shows one of the two.
            $without = array_filter($texts, static function (string $text) use ($answer): bool {
                return !in_array('url', SomcpThemeEmail::listVariables($answer['email'], $text) ?? [], true);
            });
            if ($without !== []) {
                $sentences[] = 'The customer gets no link to his files' . (count($without) === count($texts) ? '.'
                    : ' in the .' . pathinfo(SomcpToolListThemeEmails::fileOf($answer['email'], (string) key($without)), PATHINFO_EXTENSION) . '.');
            }
        }

        return $sentences;
    }
}

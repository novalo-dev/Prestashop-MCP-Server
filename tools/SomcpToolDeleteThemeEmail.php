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
 * somcp_delete_theme_email - gives one e-mail of a child theme of Classic or
 * Hummingbird, in one language, back to the shop: the files of the child are
 * taken out, so the shop sends the one it sent before, and Design > Email
 * Theme and the translations are followed again. The back office has no
 * screen for it.
 *
 * The core takes both files of an e-mail from the first folder that has one of
 * them, so the two go together or neither does: one left behind, and customers
 * would get the e-mail in another language, or not at all.
 *
 * The files are kept as their previous version, so somcp_update_theme_email
 * puts them back. One of a module goes back to the module's own, and the
 * folder of the module stays: its templates may be there too. A list drawn
 * inside an e-mail is given back the same way; in English it leaves the other
 * languages it was sent to as well.
 *
 * One of the shop only the child has, written for an order status, is taken
 * out too, unless a status would then have nothing to send: the core writes a
 * line in the logs and the customer is told nothing. One of a module only the
 * child has stays: no tool could write it again.
 *
 * No path is built from a value of the call: the e-mail is the one
 * somcp_list_theme_emails finds on the disk.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the e-mails found and the renames are those of the
// other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';
require_once __DIR__ . '/SomcpToolGetThemeEmail.php';
require_once __DIR__ . '/SomcpToolCreateOrderStatus.php';

class SomcpToolDeleteThemeEmail
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_theme_email',
            Somcp::t('Give an e-mail back to the shop'),
            'Takes one e-mail of the shop or of a module, in one language, out of a child theme of Classic or '
                . 'Hummingbird: its own is sent again, which follows Design > Email Theme and the translations. Read it first with '
                . 'somcp_get_theme_email and version parent, say what the customer reads again, and ask before '
                . 'calling. The other languages stay. Refused if an order status would have nothing to send. '
                . 'Kept: somcp_update_theme_email with restore_previous puts it back. Not replayable. Not for one sentence (somcp_update_theme_email), a page '
                . '(somcp_delete_theme_template) nor the theme (somcp_delete_theme).',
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
                        'description' => 'An e-mail the child has a file for, as emails[].email of '
                            . 'somcp_list_theme_emails gives it with in_child true: order_conf, module:<module>/<email>.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one active language of the shop (en, fr). The default language '
                            . 'when left out.',
                    ],
                ],
                'required' => ['theme', 'email'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Files of the theme removed, as somcp_delete_theme_template: the
            // delete right.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminThemes')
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
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was deleted.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['theme', 'email', 'language']);
        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            // Required, unlike the read: a removal never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        $idShop = Somcp::currentShopId();
        $language = SomcpTool::readLanguage($arguments, $idShop);
        $entry = SomcpToolGetThemeEmail::entryOf($arguments['email'] ?? null, $theme, $language[1] ?? null, false, $errors);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($entry !== null && $entry['state'] === 'parent') {
            $errors[] = 'email: the child has no file for ' . $entry['email'] . ' in ' . $entry['language']
                . (isset($entry['sent_from'])
                    ? ' - its English one is sent: give that one back, in ' . $entry['sent_from']
                    : ' - the shop already sends '
                        . (['theme' => 'the one of the parent theme', 'module' => 'the one of the module'][$entry['base']] ?? 'its own'));
        } elseif ($theme !== null && $entry !== null && $entry['state'] === 'new') {
            $errors = array_merge($errors, self::stillSent($theme, $entry));
        }
        if ($errors !== [] || $theme === null || $entry === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        $root = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
        $dir = SomcpToolListThemeEmails::place($theme, $entry)['child'];
        $files = [];
        foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
            $files[$extension] = $dir . SomcpToolListThemeEmails::fileOf($entry['email'], $extension);
            $link = SomcpToolUpdateThemeFile::linkOn($root, substr($files[$extension], strlen($root)));
            if ($link !== null) {
                $errors[] = 'email: ' . $link . ' is a symbolic link in the child theme, which the module never follows';
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('deleted', $errors);
        }

        $texts = SomcpToolGetThemeEmail::texts($theme, $entry, 'used');
        // Read before: once it is out, nothing says where it was sent.
        $others = $entry['language'] === SomcpToolListThemeEmails::PART_FALLBACK
            ? SomcpToolListThemeEmails::sentInEnglish($theme, $entry['email']) : [];
        if (!self::takeOut($files)) {
            return SomcpToolUpdateThemeFile::failed($idEmployee, 'The e-mail', 'somcp_list_theme_emails', 'theme_email_delete_failed');
        }
        $english = false;
        if (isset($entry['part_of'])) {
            // As somcp_update_theme_email: the compiled one would stay.
            Tools::clearSmartyCache();
            $english = in_array($entry['language'], SomcpToolListThemeEmails::sentInEnglish($theme, $entry['email']), true);
        }
        $isNew = $entry['state'] === 'new';
        $instead = $isNew ? SomcpToolListThemeEmails::sentInstead($theme, $entry['language'], $entry['email']) : null;

        SomcpLogger::log('theme_email_deleted', SomcpLogger::OUTCOME_SUCCESS, $theme->getName() . ' ' . $entry['email'] . ' '
            . $entry['language'], '', $idEmployee);

        $answer = [
            'deleted' => true,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'email' => $entry['email'],
            'language' => $entry['language'],
        ];
        foreach ($texts as $extension => $text) {
            // A text left in another encoding would break the JSON answered.
            $answer[$extension] = $text !== null && mb_check_encoding($text, 'UTF-8') ? $text : null;
        }
        $answer += [
            // Only its kept version is left of one the shop has not.
            'state' => $isNew ? null : 'parent',
            'base' => $entry['base'],
            // Put back by two files or not at all.
            'previous_kept' => $texts['html'] !== null && $texts['txt'] !== null,
        ];
        $warning = implode(' ', array_filter([
            SomcpToolUpdateThemeCss::warning($theme),
            !$isNew ? null : ($instead === null ? 'Nothing is sent in its place.'
                : 'In ' . $entry['language'] . ', the one of ' . $instead . ' is sent in its place.'),
            $entry['parent_only'] ? 'This e-mail cannot be put back with somcp_update_theme_email.' : null,
            $others === [] ? null : 'In ' . implode(', ', $others) . ' too, the one of the shop is sent again.',
            $english ? 'The English one of the child is sent in its place: give it back too, in '
                . SomcpToolListThemeEmails::PART_FALLBACK . ', for the one of the shop.' : null,
        ]));
        if ($warning !== '') {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * Why an e-mail only the child has cannot be taken out in one language:
     * one line for each status that would then send nothing, or the one of a
     * module. Empty when it can.
     *
     * A status in a language with none of its own gets the one of the default
     * language or the English one: taking that one out leaves it with nothing
     * too, so every language of the status is looked at.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of SomcpToolListThemeEmails::entry() whose state is new
     *
     * @return array<int, string>
     */
    private static function stillSent(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry): array
    {
        $email = (string) $entry['email'];
        if (strpos($email, SomcpToolListThemeTemplates::MODULE_PREFIX) === 0) {
            return ['email: ' . $email . ' is only in the child, with nothing to send in its place - it stays as it is'];
        }
        if (SomcpToolListThemeEmails::sentInstead($theme, (string) $entry['language'], $email) !== null) {
            return [];
        }
        $problems = [];
        foreach (SomcpToolCreateOrderStatus::statusesSending([$email]) as $status) {
            foreach ($status['languages'] as $iso) {
                $own = $iso === $entry['language'] ? null : SomcpToolListThemeEmails::entry($theme, $iso, $email);
                if (($own['state'] ?? null) === null) {
                    $problems[] = 'email: ' . $email . ' is sent by the status ' . $status['name'] . ' (id_order_state '
                        . $status['id_order_state'] . ') - give that status another e-mail first with somcp_update_order_status';
                    break;
                }
            }
        }

        return $problems;
    }

    /**
     * Takes the files of an e-mail out, each kept as its previous version:
     * both done, or nothing changed.
     *
     * @param array<string, string> $files its two files in the folder of the child, by extension
     *
     * @return bool
     */
    private static function takeOut(array $files): bool
    {
        $steps = [];
        $asides = [];
        foreach ($files as $file) {
            $previous = SomcpToolListThemeEmails::previousOf($file);
            $aside = SomcpToolUpdateThemeFile::beside($file, 'old');
            $asides[] = $aside;
            $steps = array_merge($steps, SomcpToolUpdateThemeFile::keep($file, $previous, $aside));
            // A file the child has not: the version kept of it is of another
            // e-mail than the one taken out now.
            if (!is_file($file) && is_file($previous)) {
                $steps[] = [$previous, $aside];
            }
        }
        // One list of renames for the two files: one that fails undoes both.
        if (!SomcpToolUpdateThemeFile::moves($steps)) {
            return false;
        }
        foreach ($asides as $aside) {
            if (is_file($aside)) {
                @unlink($aside);
            }
        }

        return true;
    }
}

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
 * somcp_generate_emails - Generate emails of Design > Email Theme, for one
 * language: the e-mails of the shop and of its modules written from an e-mail
 * theme, all of them again or only the files that are not there.
 *
 * The page says it worked and nothing more. A text changed by hand in mails/
 * is lost with Overwrite templates, and an e-mail the theme in use has its own
 * file for is sent from there whatever is written: the files are compared
 * before and after, so the answer names what was created, what was replaced
 * and what customers will not see.
 *
 * Select the theme you want to overwrite is not taken: the e-mails of a child
 * theme are checked one by one by somcp_update_theme_email.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// themes and their files, the theme in use, what it has of its own and the
// word on the other shops are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';
require_once __DIR__ . '/SomcpToolListEmailThemes.php';
require_once __DIR__ . '/SomcpToolCreateImageType.php';

class SomcpToolGenerateEmails
{
    /** @var string the service that runs the commands of the back office, the same on PrestaShop 8 and 9 */
    private const BUS = 'prestashop.core.command_bus';

    /** @var int Seconds of PHP the call asks for: about a hundred files are drawn and written. */
    private const REQUEST_SECONDS = 120;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_generate_emails',
            Somcp::t('Generate the e-mails'),
            'Writes the e-mails of the shop and of its modules in one language from an e-mail theme, as Generate emails '
                . 'of Design > Email Theme: after another look was chosen, after the gift wrapping was turned on, or '
                . 'for those somcp_list_email_themes names as missing. Name the language and the theme, say that '
                . 'overwrite replaces the texts changed by hand in the files of the shop, and ask before calling; '
                . 'then once per language. Tell the merchant the warning. Not for one sentence '
                . '(somcp_update_translation) nor a language to add (somcp_install_language_pack). Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one active language of the shop (en, fr).',
                    ],
                    'email_theme' => [
                        'type' => ['string', 'null'],
                        'description' => 'Name of an e-mail theme, email_themes[].name of somcp_list_email_themes. '
                            . 'The default one when left out.',
                    ],
                    'overwrite' => [
                        'type' => ['boolean', 'null'],
                        'description' => 'Overwrite templates: true writes every e-mail again, the texts changed by '
                            . 'hand included. False when left out: only the files that are not there.',
                    ],
                ],
                'required' => ['language'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The card posts to an action that asks create on the page.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminMailTheme')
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
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);
        $themes = SomcpToolListEmailThemes::themes();
        if ($themes === null) {
            return SomcpTool::text(SomcpToolListEmailThemes::UNAVAILABLE, true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['language', 'email_theme', 'overwrite']);
        $language = null;
        if (($arguments['language'] ?? '') === '') {
            $errors[] = 'language: required - an ISO code of an active language';
        } else {
            $language = SomcpTool::readLanguage($arguments, $idShop);
            if ($language === null) {
                $errors[] = SomcpTool::languageProblem($idShop, false, true);
            }
        }
        $default = (string) Configuration::get('PS_MAIL_THEME');
        $name = SomcpToolListEmailThemes::named('email_theme', $arguments['email_theme'] ?? $default, $themes, $errors);
        $overwrite = $arguments['overwrite'] ?? false;
        if (!is_bool($overwrite)) {
            $errors[] = 'overwrite: true or false';
        }
        if ($errors !== [] || $language === null || $name === null) {
            return SomcpTool::refused('generated', $errors);
        }

        $iso = $language[1];
        $files = SomcpToolListEmailThemes::files($themes[$name], $iso);
        $before = self::hashes($files);
        $problem = self::generate($name, $iso, $overwrite === true);
        $after = self::hashes($files);

        $created = [];
        $replaced = [];
        $written = 0;
        foreach ($files as $email => $paths) {
            foreach ($paths as $path) {
                if ($after[$path] === $before[$path]) {
                    continue;
                }
                ++$written;
                // An e-mail with one file of the two is in both lists when
                // the other one changed too: that text is lost all the same.
                if ($before[$path] === '') {
                    $created[(string) $email] = true;
                } else {
                    $replaced[(string) $email] = true;
                }
            }
        }
        if ($problem !== null) {
            SomcpLogger::log('emails_generate_failed', SomcpLogger::OUTCOME_FAILURE, $name . ' ' . $iso . ' ' . $written, '', $idEmployee);

            return SomcpTool::text(
                'The e-mails could not all be written: ' . rtrim($problem, '. ') . '. ' . $written . ' files were written.',
                true
            );
        }
        if ($written === 0) {
            return SomcpTool::json([
                'changed' => false,
                'language' => $iso,
                'email_theme' => $name,
                'reason' => 'Every e-mail of ' . $name . ' already ' . ($overwrite === true ? 'says the same.' : 'has its files in ' . $iso . '.'),
            ]);
        }
        SomcpLogger::log('emails_generated', SomcpLogger::OUTCOME_SUCCESS, $name . ' ' . $iso . ' ' . $written, '', $idEmployee);

        // A name of digits alone becomes a number as a key.
        $touched = array_map('strval', array_keys($created + $replaced));
        sort($touched, SORT_STRING);
        $theme = SomcpToolGetTheme::shopTheme();
        $fromTheme = $theme === null ? [] : array_values(array_filter($touched, static function (string $email) use ($theme, $iso): bool {
            return SomcpToolListThemeEmails::themeHas($theme, $iso, $email);
        }));
        $answer = [
            'changed' => true,
            'language' => $iso,
            'email_theme' => $name,
            'created' => array_map('strval', array_keys($created)),
            'replaced' => array_map('strval', array_keys($replaced)),
            'unchanged' => count($files) - count($touched),
            'sent_from_theme' => $fromTheme,
        ];
        $warnings = self::warnings($answer, $default, array_values(SomcpTool::activeLanguages($idShop)));
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * Gives the command of the page to the back office.
     *
     * @param string $name one of the themes of the catalogue
     * @param string $iso the code of an active language
     * @param bool $overwrite
     *
     * @return string|null what went wrong, null when nothing did
     */
    private static function generate(string $name, string $iso, bool $overwrite): ?string
    {
        // PHP may stop the request between two files.
        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < self::REQUEST_SECONDS && function_exists('set_time_limit')) {
            @set_time_limit(self::REQUEST_SECONDS);
        }
        // The bus, the translator and what a module adds to a theme are of
        // the back office: the MCP endpoint has none of them.
        $restore = SomcpBackOffice::asBackOffice();
        try {
            $bus = SomcpBackOffice::coreService(self::BUS);
            if ($bus === null || !method_exists($bus, 'handle')) {
                return 'the services of the back office are not available';
            }
            $bus->handle(new PrestaShop\PrestaShop\Core\Domain\MailTemplate\Command\GenerateThemeMailTemplatesCommand($name, $iso, $overwrite, '', ''));

            return null;
        } catch (Throwable $e) {
            // A message of the core may name a folder of the server.
            return trim(str_replace(_PS_ROOT_DIR_, '', $e->getMessage()));
        } finally {
            $restore();
        }
    }

    /**
     * What each file holds, as its SHA-1, empty for one that is not there.
     *
     * @param array<int|string, array<int, string>> $files SomcpToolListEmailThemes::files()
     *
     * @return array<string, string>
     */
    private static function hashes(array $files): array
    {
        clearstatcache();
        $hashes = [];
        foreach ($files as $paths) {
            foreach ($paths as $path) {
                $hashes[$path] = is_file($path) ? (string) sha1_file($path) : '';
            }
        }

        return $hashes;
    }

    /**
     * What the merchant has to know that the page says nothing about.
     *
     * @param array{language: string, email_theme: string, replaced: array<int, string>, sent_from_theme: array<int, string>} $answer
     * @param string $default the default e-mail theme
     * @param array<int, string> $languages the active ones
     *
     * @return array<int, string>
     */
    private static function warnings(array $answer, string $default, array $languages): array
    {
        $warnings = [];
        if ($answer['replaced'] !== []) {
            $warnings[] = 'A text changed by hand in these files is replaced.';
        }
        if ($answer['sent_from_theme'] !== []) {
            $warnings[] = 'The theme in use has its own version of ' . count($answer['sent_from_theme']) . ' of them, which customers still get.';
        }
        $others = array_diff($languages, [$answer['language']]);
        if ($others !== []) {
            $warnings[] = 'Only ' . $answer['language'] . ' was written: ' . implode(', ', $others) . ' keep theirs.';
        }
        if ($answer['email_theme'] !== $default) {
            $warnings[] = $answer['email_theme'] . ' is not the default e-mail theme: the e-mails of a language installed '
                . 'later will not look like these - somcp_use_email_theme.';
        }
        if (SomcpToolCreateImageType::sharedByShops()) {
            $warnings[] = 'The e-mails are the same files for every shop.';
        }

        return $warnings;
    }
}

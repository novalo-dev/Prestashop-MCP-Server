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
 * somcp_list_email_themes - reads Design > Email Theme: the looks PrestaShop
 * has for its e-mails, the default one, and what the page does not say, the
 * e-mails the shop has no file for in each of its languages. Mail::send()
 * then goes on to the default language and to English, and a customer reads an
 * e-mail that is not in his language with nothing to tell the merchant.
 *
 * The themes are those the core lists: the folders of mails/themes/ and what a
 * module adds through actionListMailThemes. The files looked for are built
 * from the languages of the shop and from that list, never from a value given.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: how
// an e-mail is named, and the ones never sent, are those of the list of the
// e-mails.
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';

class SomcpToolListEmailThemes
{
    /** @var string the service that lists the themes of the e-mails, the same on PrestaShop 8 and 9 */
    private const CATALOG = 'prestashop.core.mail_template.theme_catalog';

    /** @var string the answer of every tool of the e-mail themes when themes() has none to give */
    public const UNAVAILABLE = 'The e-mail themes could not be read: the services of the back office are not available.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_email_themes',
            Somcp::t('List the e-mail themes'),
            'Reads Design > Email Theme: email_themes, the looks PrestaShop has for its e-mails, with how many e-mails '
                . 'each has for the shop and for the modules; default, the one in use; languages, with the e-mails '
                . 'missing in each, which customers get in another language. Read only. Not for the text of an e-mail '
                . 'in a child theme (somcp_list_theme_emails), the theme of the storefront (somcp_get_theme), the '
                . 'e-mails sent (somcp_list_email_logs) nor the server that sends them (somcp_get_email_settings).',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminMailTheme')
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
        $errors = SomcpTool::unknownFields($arguments, []);
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }
        $themes = self::themes();
        if ($themes === null) {
            return SomcpTool::text(self::UNAVAILABLE, true);
        }

        $idShop = Somcp::currentShopId();
        $default = (string) Configuration::get('PS_MAIL_THEME');
        $installed = SomcpModules::states($idShop);
        $listed = [];
        foreach ($themes as $name => $layouts) {
            $modules = [];
            $ofShop = 0;
            foreach ($layouts as $layout) {
                $module = $layout['module'];
                if ($module === '') {
                    ++$ofShop;
                    continue;
                }
                $modules[$module] = $modules[$module] ?? [
                    'module' => $module,
                    'emails' => 0,
                    'installed' => isset($installed[Tools::strtolower($module)]),
                ];
                ++$modules[$module]['emails'];
            }
            ksort($modules, SORT_STRING);
            $listed[] = [
                // A name of digits alone becomes a number as a key.
                'name' => (string) $name,
                'is_default' => (string) $name === $default,
                'emails' => $ofShop,
                'modules' => array_values($modules),
            ];
        }

        $languages = [];
        $warnings = [];
        foreach (SomcpTool::activeLanguages($idShop) as $iso) {
            $missing = self::missing($themes[$default] ?? [], $iso);
            $languages[] = ['language' => $iso, 'missing' => $missing];
            if ($missing !== []) {
                $warnings[] = 'In ' . $iso . ', ' . count($missing) . ' e-mails have no file and are sent in another language: '
                    . 'write them with somcp_generate_emails.';
            }
        }
        $answer = [
            'email_themes' => $listed,
            'default' => $default,
            'default_found' => isset($themes[$default]),
            'languages' => $languages,
        ];
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * The e-mails of each theme of the page, by the name of the theme and in
     * the order of the core, or null when its services are not available.
     * Public: the tools that choose a theme and write its e-mails read the
     * same list.
     *
     * @return array<int|string, array<int, array{module: string, email: string}>>|null module is empty for an e-mail of the shop
     */
    public static function themes(): ?array
    {
        // The catalogue is a service of the back office, and so is what a
        // module answering its hook may read: the MCP endpoint has neither.
        $restore = SomcpBackOffice::asBackOffice();
        try {
            $catalog = SomcpBackOffice::coreService(self::CATALOG);
            if ($catalog === null || !method_exists($catalog, 'listThemes')) {
                return null;
            }
            $themes = [];
            foreach ($catalog->listThemes() as $theme) {
                $layouts = [];
                foreach ($theme->getLayouts() as $layout) {
                    $layouts[] = ['module' => (string) $layout->getModuleName(), 'email' => (string) $layout->getName()];
                }
                $themes[(string) $theme->getName()] = $layouts;
            }

            return $themes;
        } catch (Throwable $e) {
            // The folder of the themes gone, or a module stopping the hook.
            return null;
        } finally {
            $restore();
        }
    }

    /**
     * The theme a call names, or null with its refusal added to $errors. One
     * rule for the tools that choose a theme and write its e-mails. The name
     * answered is the one of the catalogue, never the value given.
     *
     * @param string $path the parameter, for the refusal
     * @param mixed $given
     * @param array<int|string, mixed> $themes themes()
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    public static function named(string $path, $given, array $themes, array &$errors): ?string
    {
        foreach (array_keys($themes) as $name) {
            if (is_string($given) && (string) $name === trim($given)) {
                return (string) $name;
            }
        }
        $errors[] = SomcpTool::notFound($path, 'e-mail theme', is_scalar($given) ? (string) $given : 'given', 'somcp_list_email_themes', 'email_themes[].name');

        return null;
    }

    /**
     * The e-mails of a theme the shop has not whole in one language, its .html
     * or its .txt missing, sorted and named as somcp_list_theme_emails names
     * them. Those of a module not installed are left out, as the ones never
     * sent: nothing would send them. Public, as themes().
     *
     * @param array<int, array{module: string, email: string}> $layouts one of themes()
     * @param string $iso the code of a language of the shop
     *
     * @return array<int, string>
     */
    public static function missing(array $layouts, string $iso): array
    {
        $missing = [];
        // A call of a batch may follow one that wrote an e-mail.
        clearstatcache();
        foreach (self::files($layouts, $iso) as $name => $files) {
            if (in_array((string) $name, SomcpToolListThemeEmails::NEVER_SENT, true)) {
                continue;
            }
            if (array_filter($files, 'is_file') !== $files) {
                $missing[] = (string) $name;
            }
        }
        sort($missing, SORT_STRING);

        return $missing;
    }

    /**
     * The two files of each e-mail of a theme in one language, the .html then
     * the .txt, whether they are there or not, where MailTemplateGenerator
     * writes them: mails/<iso>/ of the shop, or of the module for its own.
     * Those of a module not installed are left out. Public, as themes().
     *
     * @param array<int, array{module: string, email: string}> $layouts one of themes()
     * @param string $iso the code of a language of the shop
     *
     * @return array<int|string, array<int, string>> the paths, by the name somcp_list_theme_emails gives the e-mail
     */
    public static function files(array $layouts, string $iso): array
    {
        $installed = SomcpModules::states(Somcp::currentShopId());
        $files = [];
        foreach ($layouts as $layout) {
            $module = $layout['module'];
            if ($module !== '' && !isset($installed[Tools::strtolower($module)])) {
                continue;
            }
            $name = ($module === '' ? '' : SomcpToolListThemeTemplates::MODULE_PREFIX . $module . '/') . $layout['email'];
            $dir = ($module === '' ? rtrim((string) _PS_MAIL_DIR_, '/') . '/' : rtrim((string) _PS_MODULE_DIR_, '/') . '/' . basename($module) . '/mails/')
                . basename($iso) . '/';
            $files[$name] = [];
            foreach (SomcpToolListThemeEmails::EXTENSIONS as $extension) {
                $files[$name][] = $dir . basename($layout['email']) . '.' . $extension;
            }
        }

        return $files;
    }
}

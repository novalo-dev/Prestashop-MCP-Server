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
 * somcp_update_newsletter_settings - changes the Settings panel of the
 * Newsletter subscription module (ps_emailsubscription), what Save does on
 * its configuration page, for the fields given only.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The settings read and given back, the module rule, the languages and the
// texts are those of the read and of the other storefront module tools.
require_once __DIR__ . '/SomcpToolGetNewsletterSettings.php';
require_once __DIR__ . '/SomcpToolGetBanner.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolUpdateNewsletterSettings
{
    /**
     * @var array<string, string> the switches of the read => the key the module stores them under
     */
    private const SWITCHES = [
        'verification_email' => 'NW_VERIFICATION_EMAIL',
        'confirmation_email' => 'NW_CONFIRMATION_EMAIL',
    ];

    /**
     * @var array<int, string> what somcp_get_newsletter_settings works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['module_active', 'voucher_exists', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_update_newsletter_settings',
            Somcp::t('Change the newsletter settings'),
            'Changes the Settings panel of the Newsletter subscription module (ps_emailsubscription), the '
                . 'newsletter block of the footer, as Save on its configuration page, for the fields given only: '
                . 'the verification and confirmation e-mails, the Welcome voucher code and the Newsletter '
                . 'conditions per language. What somcp_get_newsletter_settings returns can be given back. Show the '
                . 'merchant the change and ask before calling. Replayable: the same values again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'verification_email' => [
                        'type' => 'boolean',
                        'description' => 'Would you like to send a verification email after subscription? true or false.',
                    ],
                    'confirmation_email' => [
                        'type' => 'boolean',
                        'description' => 'Would you like to send a confirmation email after subscription? true or false.',
                    ],
                    'voucher_code' => [
                        'type' => 'string',
                        'description' => 'Merchant. The Welcome voucher code e-mailed to new subscribers, 3 to 32 '
                            . 'characters, the code of a cart rule (somcp_list_cart_rules); empty removes it.',
                    ],
                    'conditions' => [
                        'type' => ['object', 'string'],
                        'description' => 'Merchant. The Newsletter conditions shown under the field, plain text per '
                            . 'ISO code, or one with language; empty empties a language.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write the conditions in, among the active '
                            . 'languages of the shop. All of them by default; the others keep their values.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'As somcp_get_newsletter_settings returns it: the language plain conditions '
                            . 'are in, written alone when languages is left out.',
                    ],
                ] + self::computedProperties(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_banner.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_EMAILSUBSCRIPTION);
    }

    /**
     * The worked-out fields of the read, described so it can be given back.
     *
     * @return array<string, array<string, string>>
     */
    private static function computedProperties(): array
    {
        $properties = [];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_get_newsletter_settings returns it, accepted unchanged only: worked out by the shop.'];
        }

        return $properties;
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

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields(
            $arguments,
            array_merge(array_keys(self::SWITCHES), ['voucher_code', 'conditions', 'languages', 'language'], self::COMPUTED)
        );
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolGetNewsletterSettings::MODULE)) {
            $errors[] = SomcpToolGetNewsletterSettings::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }
        $idLang = (int) array_key_first($languages['filled']);

        self::computed($arguments, $idShop, $errors);
        $plan = self::plan($arguments, $languages, $idShop, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The newsletter settings already hold every value given. Nothing was written.',
                'settings' => self::read($idShop, $idLang),
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($plan, $idShop, $idEmployee, $idLang): array {
            return self::apply($plan, $idShop, $idEmployee, $idLang);
        });
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds: the shop sets it, a value given cannot be written.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, int $idShop, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        // Compared with the read in the language it was made in, the shop
        // default when none is given, as somcp_get_newsletter_settings reads it.
        $readIn = SomcpTool::readLanguage(
            array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
            $idShop
        );
        $read = $readIn !== null ? SomcpToolGetNewsletterSettings::settings($idShop, $readIn[0]) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * What the call changes, each value checked as the module's Save checks
     * it; every reason the call is refused goes to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array{changes: array<int, array<string, mixed>>, single: array<string, string>, conditions: array<int, string>}
     */
    private static function plan(array $arguments, array $languages, int $idShop, array &$errors): array
    {
        $plan = ['changes' => [], 'single' => [], 'conditions' => []];
        // Any language reads the single values the same: they are not translated.
        $current = SomcpToolGetNewsletterSettings::settings($idShop, (int) array_key_first($languages['filled']));

        foreach (self::SWITCHES as $field => $key) {
            if (!array_key_exists($field, $arguments)) {
                continue;
            }
            if (!is_bool($arguments[$field])) {
                $errors[] = $field . ': true or false';
                continue;
            }
            if ($arguments[$field] !== $current[$field]) {
                // Stored as 1 or 0, what the module's Save leaves in the
                // table on both versions.
                $plan['single'][$key] = $arguments[$field] ? '1' : '0';
                $plan['changes'][] = ['field' => $field, 'old' => $current[$field], 'new' => $arguments[$field]];
            }
        }

        if (array_key_exists('voucher_code', $arguments)) {
            if (!is_string($arguments['voucher_code'])) {
                $errors[] = 'voucher_code: a text';
            } else {
                $code = trim($arguments['voucher_code']);
                if ($code !== $current['voucher_code']) {
                    // The module's own rule, with the words of its page.
                    if ($code !== '' && !Validate::isDiscountName($code)) {
                        $errors[] = 'voucher_code: The voucher code is invalid.';
                    } else {
                        $plan['single']['NW_VOUCHER_CODE'] = $code;
                        $plan['changes'][] = ['field' => 'voucher_code', 'old' => $current['voucher_code'], 'new' => $code];
                    }
                }
            }
        }

        $texts = SomcpToolCreateProduct::texts($arguments, 'conditions', 'conditions', $languages, $errors);
        foreach ($texts ?? [] as $id => $text) {
            $old = SomcpToolGetBanner::stored('NW_CONDITIONS', $idShop, $id);
            if ($text === $old) {
                continue;
            }
            // The storefront prints the conditions escaped, so a tag would
            // show on the page as written.
            if (strpbrk($text, '<>') !== false) {
                $errors[] = 'conditions (' . $languages['filled'][$id] . '): plain text - the storefront shows tags as they are';
                continue;
            }
            $plan['conditions'][$id] = $text;
            $plan['changes'][] = ['field' => 'conditions', 'language' => $languages['filled'][$id], 'old' => $old, 'new' => $text];
        }

        return $plan;
    }

    /**
     * Writes what changes for the token's shop only, never the global value
     * nor the other shops of its group, as somcp_update_slider_settings, and
     * answers with what was stored.
     *
     * @param array{changes: array<int, array<string, mixed>>, single: array<string, string>, conditions: array<int, string>} $plan
     * @param int $idShop
     * @param int $idEmployee
     * @param int $idLang the language the settings are answered in
     *
     * @return array<string, mixed>
     */
    private static function apply(array $plan, int $idShop, int $idEmployee, int $idLang): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $fields = array_values(array_unique(array_column($plan['changes'], 'field')));
        $done = true;
        try {
            foreach ($plan['single'] as $key => $value) {
                // Escaped as the module's Save escapes the code before
                // storing it, so both leave the same value.
                if (!Configuration::updateValue($key, pSQL($value), false, $idShopGroup, $idShop)) {
                    $done = false;
                }
            }
            if ($done && $plan['conditions'] !== []) {
                // Every language with its stored value, the ones written
                // replaced, so a language left out keeps what it showed.
                $all = [];
                foreach (Language::getIDs(false) as $id) {
                    $all[(int) $id] = SomcpToolGetBanner::stored('NW_CONDITIONS', $idShop, (int) $id);
                }
                $done = (bool) Configuration::updateValue('NW_CONDITIONS', array_replace($all, $plan['conditions']), true, $idShopGroup, $idShop);
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('newsletter_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'newsletter settings: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The newsletter settings could not be changed. Read them with somcp_get_newsletter_settings before calling again.',
                true
            );
        }

        // The field names only: the code and the conditions stay out of the
        // log, which keeps no merchant text.
        SomcpLogger::log('newsletter_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'newsletter settings: ' . implode(', ', $fields), '', $idEmployee);

        $settings = self::read($idShop, $idLang);
        $result = ['changed' => true, 'changes' => $plan['changes'], 'settings' => $settings];
        if ($settings['voucher_code'] !== '' && $settings['voucher_exists'] === false) {
            $result['warning'] = 'No cart rule has this code: the welcome e-mail will send a code that does not work. '
                . 'Create it with somcp_create_cart_rule.';
        }

        return SomcpTool::json($result);
    }

    /**
     * The settings as somcp_get_newsletter_settings answers them, language
     * included, so the answer can be given back as it is.
     *
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>
     */
    private static function read(int $idShop, int $idLang): array
    {
        $iso = SomcpTool::readLanguage(['language' => (string) Language::getIsoById($idLang)], $idShop);

        return ['language' => $iso !== null ? $iso[1] : ''] + SomcpToolGetNewsletterSettings::settings($idShop, $idLang);
    }
}

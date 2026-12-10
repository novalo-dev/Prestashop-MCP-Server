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
 * somcp_get_newsletter_settings - the Settings panel of the Newsletter
 * subscription module (ps_emailsubscription), the newsletter block of the
 * footer of Classic and Hummingbird, as its configuration page shows it.
 *
 * The rest of that page (the search, the list and the export of the
 * subscribers) is personal data and is not read here.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in:
// the rules of a storefront module enabled, of its settings read for one
// shop and of the cart rules a shop can use are theirs.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolGetBanner.php';
require_once __DIR__ . '/SomcpToolListCartRules.php';

class SomcpToolGetNewsletterSettings
{
    /** Technical name of the Newsletter subscription module. */
    public const MODULE = SomcpNativeModules::PS_EMAILSUBSCRIPTION;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_newsletter_settings',
            Somcp::t('Read the newsletter settings'),
            'Reads the Settings panel of the Newsletter subscription module (ps_emailsubscription), the newsletter '
                . 'block of the footer, as its configuration page shows it: the verification and confirmation '
                . 'e-mails, the Welcome voucher code (and whether a cart rule of the shop has that code) and the '
                . 'Newsletter conditions in one language (the shop default when left out). The subscribers are '
                . 'not read. Tells when the module is not installed or not enabled. Read only.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s languages, such as en or fr, for the '
                            . 'Newsletter conditions. The shop default when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_get_banner.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_EMAILSUBSCRIPTION);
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

        // A misspelt argument would otherwise be ignored and the default
        // language answered, which the assistant would take for the one it
        // asked for.
        $errors = SomcpTool::unknownFields($arguments, ['language']);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        return SomcpTool::json(['language' => $iso] + self::settings($idShop, $idLang));
    }

    /**
     * The settings of the shop in one language, as this tool answers them but
     * the language, public for somcp_update_newsletter_settings, which takes
     * this answer back.
     *
     * A key the module never wrote (its 2.7.0 install on PrestaShop 8.0 does
     * not) reads as the page shows it: No, No and empty.
     *
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>
     */
    public static function settings(int $idShop, int $idLang): array
    {
        $voucher = trim(SomcpToolListSlides::setting('NW_VOUCHER_CODE', $idShop));

        return [
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'verification_email' => SomcpToolListSlides::setting('NW_VERIFICATION_EMAIL', $idShop) === '1',
            'confirmation_email' => SomcpToolListSlides::setting('NW_CONFIRMATION_EMAIL', $idShop) === '1',
            'voucher_code' => $voucher,
            'voucher_exists' => $voucher === '' ? null : self::voucherExists($voucher, $idShop),
            'conditions' => SomcpToolGetBanner::stored('NW_CONDITIONS', $idShop, $idLang),
            'next' => 'Change them with somcp_update_newsletter_settings.',
        ];
    }

    /**
     * Whether a cart rule this shop can use has the code: the module e-mails
     * the code as text without checking it, so a code no rule has sends the
     * customer a voucher that does not work.
     *
     * @param string $code
     * @param int $idShop
     *
     * @return bool
     */
    private static function voucherExists(string $code, int $idShop): bool
    {
        $query = new DbQuery();
        $query->select('cr.`id_cart_rule`');
        $query->from('cart_rule', 'cr');
        $query->where('cr.`code` = \'' . pSQL($code) . '\'');
        $query->where(SomcpToolListCartRules::inShop($idShop));

        return Db::getInstance()->getValue($query) != false;
    }
}

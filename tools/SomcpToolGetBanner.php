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
 * somcp_get_banner - the Banner module (ps_banner), the picture with a link
 * Classic and Hummingbird show on the home page, as its configuration page
 * shows it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rule of a storefront module installed and enabled is its.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolGetBanner
{
    /** Technical name of the Banner module. */
    public const MODULE = SomcpNativeModules::PS_BANNER;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_banner',
            Somcp::t('Get the home page banner'),
            'Reads the Banner module (ps_banner), the picture with a link Classic and Hummingbird show on the home '
                . 'page, as its configuration page shows it, in one language (the shop default when left out): '
                . 'Banner image (a download_ref for somcp_download_file, with its size), Banner Link, the address '
                . 'the storefront opens, and Banner description. Tells when the module is not installed or not '
                . 'enabled. Read only; changed with somcp_update_banner.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s languages, such as en or fr. The shop '
                            . 'default when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_list_menu_links.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_BANNER);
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

        return SomcpTool::json(['language' => $iso] + self::banner($idShop, $idLang));
    }

    /**
     * The banner of the shop in one language, as this tool answers it but
     * the language, public for the tool that changes it.
     *
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>
     */
    public static function banner(int $idShop, int $idLang): array
    {
        $path = SomcpDownload::bannerImage($idShop, $idLang);
        $sizes = $path !== null ? @getimagesize($path) : false;
        $link = self::stored('BANNER_LINK', $idShop, $idLang);

        return [
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'image' => $path !== null ? SomcpDownload::offer('banner_image', $idLang, $idShop) : null,
            'image_width' => is_array($sizes) ? (int) $sizes[0] : null,
            'image_height' => is_array($sizes) ? (int) $sizes[1] : null,
            'link' => $link,
            'link_used' => self::linkUsed($link, $idShop, $idLang),
            'description' => self::stored('BANNER_DESC', $idShop, $idLang),
            'next' => 'Change it with somcp_update_banner.',
        ];
    }

    /**
     * One value of the module for the token's shop, never the global
     * context's, '' when the key is gone. Public for the tool that changes
     * it, which compares with what is stored.
     *
     * @param string $key
     * @param int $idShop
     * @param int $idLang
     *
     * @return string
     */
    public static function stored(string $key, int $idShop, int $idLang): string
    {
        $value = Configuration::get($key, $idLang, (int) Shop::getGroupFromShop($idShop), $idShop);

        return is_string($value) ? $value : '';
    }

    /**
     * The address the storefront opens on a click, the module's rule: the
     * home page of the language when no link is stored, and http:// before a
     * link without a scheme.
     *
     * @param string $link
     * @param int $idShop
     * @param int $idLang
     *
     * @return string
     */
    private static function linkUsed(string $link, int $idShop, int $idLang): string
    {
        if ($link === '') {
            $context = Somcp::legacyContext()->link ?? new Link();
            $link = (string) $context->getPageLink('index', null, $idLang, null, false, $idShop);
        }
        if (strpos($link, 'http://') !== 0 && strpos($link, 'https://') !== 0) {
            $link = 'http://' . $link;
        }

        return $link;
    }
}

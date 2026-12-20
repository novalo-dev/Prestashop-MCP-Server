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
 * somcp_get_social_links - the links of the Social media follow links module
 * (ps_socialfollow), the icons Classic and Hummingbird show in the footer, as
 * its configuration page shows them.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rule of a storefront module installed and enabled is its.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolGetSocialLinks
{
    /** Technical name of the Social media follow links module. */
    public const MODULE = SomcpNativeModules::PS_SOCIALFOLLOW;

    /** The constant of the module that lists its networks. */
    private const NETWORKS = 'Ps_Socialfollow::SOCIAL_NETWORKS';

    /** Each network is stored under this prefix, one value per language. */
    private const PREFIX = 'BLOCKSOCIAL_';

    /**
     * The order the merchant dragged the networks into, one value per shop,
     * kept by the module from this version on; public for
     * somcp_update_social_links, which writes it.
     */
    public const ORDER_KEY = 'BLOCKSOCIAL_FIELDS_ORDER';

    /** The first version of the module that keeps an order. */
    public const ORDER_SINCE = '3.0.0';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_social_links',
            Somcp::t('Get the social media links'),
            'Reads the links of the Social media follow links module (ps_socialfollow), the network icons Classic '
                . 'and Hummingbird show in the footer (Facebook URL, Instagram URL...), as its configuration page '
                . 'shows them: one address per network of the installed module in one language (the shop default '
                . 'when left out), the order the footer shows them in, and the networks the footer shows. Tells when the module is not installed or '
                . 'not enabled. Read only; change them with somcp_update_social_links.',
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
        ))->onModule(SomcpNativeModules::PS_SOCIALFOLLOW);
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

        return SomcpTool::json(self::answer($idShop, $idLang, $iso));
    }

    /**
     * The links as this tool answers them, public for
     * somcp_update_social_links, which answers with them and accepts them
     * given back.
     *
     * @param int $idShop
     * @param int $idLang
     * @param string $iso
     *
     * @return array<string, mixed>
     */
    public static function answer(int $idShop, int $idLang, string $iso): array
    {
        $links = [];
        $shown = [];
        $order = self::order($idShop);
        foreach ($order as $network) {
            $links[$network] = self::stored($network, $idLang, $idShop);
            if (trim($links[$network]) !== '') {
                $shown[] = $network;
            }
        }

        return [
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'language' => $iso,
            // An object even when the module is missing, so its shape never
            // changes with the shop.
            'links' => $links !== [] ? $links : new stdClass(),
            'order' => $order,
            'shown' => $shown,
            'next' => 'Change them with somcp_update_social_links.',
        ];
    }

    /**
     * Every network of the installed module, in the order its configuration
     * page and the footer use, public for somcp_update_social_links.
     *
     * From 3.0.0 the merchant drags the networks into an order the module
     * keeps by shop; it applies it as here: the networks it names first, in
     * that order, then the others in the module's own order, a name that is
     * not a network skipped. Before 3.0.0 the module's own order is the
     * footer's, so the answer keeps one shape whatever the version.
     *
     * @param int $idShop
     *
     * @return array<int, string> lowercase, as networks() gives them
     */
    public static function order(int $idShop): array
    {
        $networks = self::networks();
        if (version_compare(SomcpNativeModules::version(self::MODULE), self::ORDER_SINCE, '<')) {
            return $networks;
        }
        $stored = Configuration::get(self::ORDER_KEY, null, (int) Shop::getGroupFromShop($idShop), $idShop);

        return self::complete(explode(',', is_string($stored) ? $stored : ''), $networks);
    }

    /**
     * The order the module applies to a list of names: those that are
     * networks first, in that order, then the others in the module's own
     * order. Public for somcp_update_social_links, which works out the order
     * a partial list gives the same way.
     *
     * @param array<int, string> $names
     * @param array<int, string> $networks as networks() gives them
     *
     * @return array<int, string>
     */
    public static function complete(array $names, array $networks): array
    {
        $order = [];
        foreach ($names as $name) {
            $name = Tools::strtolower(trim($name));
            if (in_array($name, $networks, true) && !in_array($name, $order, true)) {
                $order[] = $name;
            }
        }
        foreach ($networks as $network) {
            if (!in_array($network, $order, true)) {
                $order[] = $network;
            }
        }

        return $order;
    }

    /**
     * The address of one network in one language for the shop. A value an
     * old version of the module stored without languages is answered by the
     * core for every language, as the page shows it.
     *
     * @param string $network lowercase, as networks() gives it
     * @param int $idLang
     * @param int $idShop
     *
     * @return string
     */
    public static function stored(string $network, int $idLang, int $idShop): string
    {
        $value = Configuration::get(self::key($network), $idLang, (int) Shop::getGroupFromShop($idShop), $idShop);

        return is_string($value) ? $value : '';
    }

    /**
     * The configuration key the module stores a network under.
     *
     * @param string $network lowercase, as networks() gives it
     *
     * @return string
     */
    public static function key(string $network): string
    {
        return self::PREFIX . Tools::strtoupper($network);
    }

    /**
     * The networks of the installed module, lowercase and in its order:
     * read from its own constant, so a later version brings its new fields.
     * Empty when the module is not on the disk.
     *
     * @return array<int, string>
     */
    public static function networks(): array
    {
        // Loading the module loads its class and the constant with it.
        if (!defined(self::NETWORKS)) {
            Module::getInstanceByName(self::MODULE);
        }
        if (!defined(self::NETWORKS)) {
            return [];
        }
        $networks = [];
        foreach ((array) constant(self::NETWORKS) as $network) {
            if (is_string($network) && preg_match('/^[A-Z0-9_]+$/', $network)) {
                $networks[] = Tools::strtolower($network);
            }
        }

        return $networks;
    }
}

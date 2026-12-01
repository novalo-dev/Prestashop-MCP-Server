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
 * somcp_list_shops - the shop groups and shops of Advanced Parameters >
 * Multistore, with the columns of the shop list.
 *
 * Some tools take an id_shop (the shop item of the menu), and until now only
 * the text of somcp_ping named the shops. Given here as fields, so an
 * identifier is read rather than picked out of a sentence.
 *
 * Under the catalogue scope, as the languages: a shop is read to know what
 * the other tools reach, by the same assistant and with the same consent.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListShops
{
    /**
     * The sentence every answer carries: a token opens one shop, whatever the
     * employee may open in the back office.
     */
    private const NOTE = 'This connection reaches the shop marked current only. '
        . 'The other shops are given for the tools that take an id_shop.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_shops',
            Somcp::t('List shops'),
            'Lists the shop groups and shops of Advanced Parameters > Multistore that the connected employee may '
                . 'manage: per group its name and the Share customers, Share available quantities and Share '
                . 'orders switches, per shop id_shop, name, active, root category, theme and the main storefront '
                . 'URL, the one this connection reaches marked current. multistore says whether Enable Multistore '
                . 'is on. The id_shop is what the tools taking a shop expect. Reads only.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s languages, for the names of the root '
                            . 'categories. Left out, the shop default.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_READ],
            [self::class, 'handle'],
            // The shops and their groups are managed on the Multistore page,
            // whose tab is the group one.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminShopGroup')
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
        $idShop = (int) Somcp::currentShop()->id;
        $language = SomcpTool::readLanguage($arguments, $idShop);

        $errors = SomcpTool::unknownFields($arguments, ['language']);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }

        $kept = self::reachable($idShop, (int) ($context['id_employee'] ?? 0));
        $groups = [];
        $count = 0;
        foreach (self::groups() as $idGroup => $group) {
            $shops = [];
            foreach (self::shops($idGroup, $language[0]) as $row) {
                $id = (int) $row['id_shop'];
                if (!in_array($id, $kept, true)) {
                    continue;
                }
                $shops[] = [
                    'id_shop' => $id,
                    'name' => (string) $row['name'],
                    'active' => (bool) $row['active'],
                    'id_category' => (int) $row['id_category'],
                    'category' => (string) ($row['category'] ?? ''),
                    'theme' => (string) $row['theme_name'],
                    'url' => self::url($row),
                    'current' => $id === $idShop,
                ];
            }
            // A group none of whose shops the employee may manage says
            // nothing he can use.
            if ($shops === []) {
                continue;
            }
            $count += count($shops);
            $groups[] = $group + ['shops' => $shops];
        }

        return SomcpTool::json([
            'multistore' => Shop::isFeatureActive(),
            'default_shop' => (int) Configuration::get('PS_SHOP_DEFAULT'),
            'groups' => $groups,
            'count' => $count,
            'note' => self::NOTE,
        ]);
    }

    /**
     * The shops the employee of the token may manage, as somcp_ping keeps
     * them: deleted shops are left out by Shop::getShops(false).
     *
     * The token's shop stays even for an account that no longer exists, so
     * the answer still says which shop answered.
     *
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return int[]
     */
    private static function reachable(int $idShop, int $idEmployee): array
    {
        $employee = new Employee($idEmployee);
        $kept = [];
        foreach (Shop::getShops(false) as $candidate) {
            $id = (int) $candidate['id_shop'];
            if ($id === $idShop || (Validate::isLoadedObject($employee) && $employee->hasAuthOnShop($id))) {
                $kept[] = $id;
            }
        }

        return $kept;
    }

    /**
     * The shop groups by identifier, with the three shares of the group form.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function groups(): array
    {
        $query = new DbQuery();
        $query->select('g.`id_shop_group`, g.`name`, g.`share_customer`, g.`share_stock`, g.`share_order`, g.`active`');
        $query->from('shop_group', 'g');
        $query->where('g.`deleted` = 0');
        $query->orderBy('g.`id_shop_group` ASC');

        $groups = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $groups[(int) $row['id_shop_group']] = [
                'id_shop_group' => (int) $row['id_shop_group'],
                'name' => (string) $row['name'],
                'share_customers' => (bool) $row['share_customer'],
                'share_quantities' => (bool) $row['share_stock'],
                'share_orders' => (bool) $row['share_order'],
                'active' => (bool) $row['active'],
            ];
        }

        return $groups;
    }

    /**
     * The shops of a group with their root category and main address, joined
     * as the shop list of the back office joins them.
     *
     * @param int $idGroup
     * @param int $idLang
     *
     * @return array<int, array<string, mixed>>
     */
    private static function shops(int $idGroup, int $idLang): array
    {
        $query = new DbQuery();
        $query->select('s.`id_shop`, s.`name`, s.`active`, s.`id_category`, s.`theme_name`, cl.`name` AS category');
        $query->select('su.`domain`, su.`domain_ssl`, su.`physical_uri`, su.`virtual_uri`');
        $query->from('shop', 's');
        $query->leftJoin(
            'category_lang',
            'cl',
            'cl.`id_category` = s.`id_category` AND cl.`id_shop` = s.`id_shop` AND cl.`id_lang` = ' . (int) $idLang
        );
        $query->leftJoin('shop_url', 'su', 'su.`id_shop` = s.`id_shop` AND su.`main` = 1');
        $query->where('s.`id_shop_group` = ' . (int) $idGroup);
        $query->where('s.`deleted` = 0');
        $query->orderBy('s.`id_shop` ASC');

        return Db::getInstance()->executeS($query) ?: [];
    }

    /**
     * The storefront address of a shop, in https when that shop has SSL on,
     * as the storefront links are built.
     *
     * @param array<string, mixed> $row a row of shops()
     *
     * @return string
     */
    private static function url(array $row): string
    {
        $domain = (string) ($row['domain'] ?? '');
        if ($domain === '') {
            return '';
        }
        $ssl = (bool) Configuration::get('PS_SSL_ENABLED', null, null, (int) $row['id_shop']);

        return ($ssl ? 'https://' . (string) $row['domain_ssl'] : 'http://' . $domain)
            . (string) $row['physical_uri'] . (string) $row['virtual_uri'];
    }
}

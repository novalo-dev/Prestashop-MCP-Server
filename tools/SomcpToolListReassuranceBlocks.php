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
 * somcp_list_reassurance_blocks - the Customer Reassurance module
 * (blockreassurance), the row of blocks Classic shows on the product and
 * cart pages, as its configuration page shows it: the blocks of the tab
 * Content, the positions of the tab Display and the colours of the tab
 * Appearance.
 *
 * The tables are read directly rather than through the module's widget,
 * which takes the context's language and builds addresses: an uploaded
 * picture leaves only as a download_ref.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rule of a storefront module installed and enabled is its.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolListReassuranceBlocks
{
    /** Technical name of the Customer Reassurance module. */
    public const MODULE = SomcpNativeModules::BLOCKREASSURANCE;

    /** The module's object of a block, which only the module declares. */
    private const BLOCK_CLASS = 'ReassuranceActivity';

    /** The template the module's widget renders and keeps in the cache. */
    private const TEMPLATE = 'blockreassurance.tpl';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_list_reassurance_blocks',
            Somcp::t('List the reassurance blocks'),
            'Reads the Customer Reassurance module (blockreassurance), the blocks of product and cart pages, in '
                . 'one language (shop default if none): each block by position with id_block, switch, Title, '
                . 'Description, Redirection, icon and image (a download_ref), the Display positions, colours and '
                . 'icons. Read only; to add use somcp_create_reassurance_block, to change one '
                . 'somcp_update_reassurance_block, to change the order '
                . 'somcp_move_reassurance_block, to show or hide somcp_set_reassurance_block_active, to delete '
                . 'somcp_delete_reassurance_block, for positions or colours somcp_update_reassurance_settings.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s languages, such as en or fr, for the texts, '
                            . 'which are per language. The shop default when left out.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true for the activated blocks only, what the storefront shows; false for '
                            . 'the deactivated ones. Every block when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_list_slides.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::BLOCKREASSURANCE);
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

        // A misspelt argument would otherwise be ignored and every block
        // answered in the default language, which the assistant would take
        // for what it asked for.
        $errors = SomcpTool::unknownFields($arguments, ['language', 'active']);
        $active = SomcpTool::statusFilter($arguments, null, $errors);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        // Without the module its tables may not exist: only the settings,
        // kept in the configuration, are read then.
        $installed = Module::isInstalled(self::MODULE);
        $blocks = $installed ? self::blocks($idShop, $idLang, $active) : [];

        return SomcpTool::json([
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'language' => $iso,
            'settings' => self::settings($idShop),
            'blocks' => $blocks,
            'count' => count($blocks),
            'icons' => $installed ? self::icons() : [],
            'shared_by_all_shops' => self::sharedByAllShops(),
        ]);
    }

    /**
     * The tabs Display and Appearance, under the names the read answers.
     *
     * @param int $idShop
     *
     * @return array<string, string>
     */
    public static function settings(int $idShop): array
    {
        $side = static function (string $value, string $place): string {
            if ($value === '2') {
                return 'above_' . $place;
            }

            return $value === '1' ? 'below_' . $place : 'none';
        };

        return [
            'header' => $side(self::setting('PSR_HOOK_HEADER', $idShop), 'header'),
            'footer' => $side(self::setting('PSR_HOOK_FOOTER', $idShop), 'footer'),
            // The storefront shows these blocks only for exactly 1
            // (shouldWeDisplayOnBlockProduct()), so anything else reads none.
            'product_page' => self::setting('PSR_HOOK_PRODUCT', $idShop) === '1' ? 'main_column' : 'none',
            'cart_page' => self::setting('PSR_HOOK_CHECKOUT', $idShop) === '1' ? 'main_column' : 'none',
            'icon_color' => self::setting('PSR_ICON_COLOR', $idShop),
            'text_color' => self::setting('PSR_TEXT_COLOR', $idShop),
        ];
    }

    /**
     * A setting of the module for the token's shop, never the global
     * context's. Public: the settings write compares with the same value the
     * read answers.
     *
     * @param string $key
     * @param int $idShop
     *
     * @return string
     */
    public static function setting(string $key, int $idShop): string
    {
        $value = Configuration::get($key, null, (int) Shop::getGroupFromShop($idShop), $idShop);

        // Configuration::updateValue() keeps the value it was given in its
        // cache, so after a write in the same request it may come back as an
        // integer: a missing key is false, anything else is read as text.
        return $value === false ? '' : (string) $value;
    }

    /**
     * The blocks of the module, every one the tab Content lists, those
     * without a text in this language included. Public: the move write
     * reorders the blocks the list gives, in its order.
     *
     * @param int $idShop
     * @param int $idLang
     * @param bool|null $active
     * @param int|null $idBlock that block alone, for block()
     *
     * @return array<int, array<string, mixed>>
     */
    public static function blocks(int $idShop, int $idLang, ?bool $active, ?int $idBlock = null): array
    {
        $query = new DbQuery();
        $query->select('r.`id_psreassurance`, r.`icon`, r.`custom_icon`, r.`status`, r.`position`, r.`type_link`, r.`id_cms`');
        $query->select('l.`title`, l.`description`, l.`link`');
        $query->from('psreassurance', 'r');
        $query->leftJoin('psreassurance_lang', 'l', 'l.`id_psreassurance` = r.`id_psreassurance` AND l.`id_lang` = ' . $idLang);
        if ($active !== null) {
            $query->where('r.`status` = ' . (int) $active);
        }
        if ($idBlock !== null) {
            $query->where('r.`id_psreassurance` = ' . (int) $idBlock);
        }
        $query->orderBy('r.`position` ASC, r.`id_psreassurance` ASC');

        $blocks = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $id = (int) $row['id_psreassurance'];
            $type = (int) ($row['type_link'] ?? 0);
            $linkType = $type === 1 ? 'cms' : ($type === 2 ? 'url' : 'none');
            $path = SomcpDownload::reassuranceIcon($id);
            // getimagesize() reads no size from an SVG.
            $sizes = $path !== null ? @getimagesize($path) : false;
            $blocks[] = [
                'id_block' => $id,
                'position' => (int) $row['position'],
                'active' => (bool) $row['status'],
                'title' => (string) ($row['title'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'link_type' => $linkType,
                'id_cms' => $linkType === 'cms' ? (int) $row['id_cms'] : null,
                'url' => (string) ($row['link'] ?? ''),
                'icon' => self::iconName((string) ($row['icon'] ?? '')),
                'image' => $path !== null ? SomcpDownload::offer('reassurance_icon', (string) $id, $idShop) : null,
                'image_width' => is_array($sizes) ? (int) $sizes[0] : null,
                'image_height' => is_array($sizes) ? (int) $sizes[1] : null,
            ];
        }

        return $blocks;
    }

    /**
     * One block as the list gives it, so the block writes find a block by
     * the same rule the read lists it.
     *
     * @param int $idBlock
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>|null null when the block does not exist
     */
    public static function block(int $idBlock, int $idShop, int $idLang): ?array
    {
        if ($idBlock <= 0 || !Module::isInstalled(self::MODULE)) {
            return null;
        }

        return self::blocks($idShop, $idLang, null, $idBlock)[0] ?? null;
    }

    /**
     * The module's icon, <set>/<name>, from the end of the stored path:
     * before version 6 the module stores the path from the shop's base URI,
     * which differs from one installation to another, and from version 6
     * (PrestaShop 9.1 and later) the path under its views/img/ alone.
     *
     * @param string $stored
     *
     * @return string|null
     */
    private static function iconName(string $stored): ?string
    {
        if (preg_match('#(?:^|/)reassurance/(pack[0-9]+)/([A-Za-z0-9_-]+)\.svg$#', $stored, $match) !== 1) {
            return null;
        }

        return $match[1] . '/' . $match[2];
    }

    /**
     * The icons the picker Modify icon offers, <set>/<name>, read from the
     * installed module's template rather than written here, so a version of
     * the module with other icons answers its own. Public: the block writes
     * check an icon against the same list.
     *
     * @return array<int, string>
     */
    public static function icons(): array
    {
        $directory = _PS_MODULE_DIR_ . self::MODULE . '/views/';
        $template = $directory . 'templates/admin/tabs/content/config_elements/reassurance_block.tpl';
        $content = is_file($template) ? (string) Tools::file_get_contents($template) : '';
        if ($content === '' || preg_match_all('#reassurance/(pack[0-9]+)/([A-Za-z0-9_-]+)\.svg#', $content, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        $icons = [];
        foreach ($matches as $match) {
            $name = $match[1] . '/' . $match[2];
            if (!in_array($name, $icons, true) && is_file($directory . 'img/reassurance/' . $name . '.svg')) {
                $icons[] = $name;
            }
        }

        return $icons;
    }

    /**
     * The module's object of a block, its class loaded as the module loads
     * it: the core never declares it. 0 gives the empty object of a block
     * not saved yet; an identifier above 0 must be a block that loads.
     *
     * @param int $idBlock
     *
     * @return ObjectModel|null
     */
    public static function activity(int $idBlock): ?ObjectModel
    {
        if (!class_exists(self::BLOCK_CLASS)) {
            // The module includes its own vendor/autoload.php when built.
            Module::getInstanceByName(self::MODULE);
        }
        $file = _PS_MODULE_DIR_ . self::MODULE . '/classes/ReassuranceActivity.php';
        if (!class_exists(self::BLOCK_CLASS) && is_file($file)) {
            require_once $file;
        }
        if (!class_exists(self::BLOCK_CLASS)) {
            return null;
        }
        // Built from a name read at run time: the class is the module's.
        $class = self::blockClass();
        $block = $idBlock > 0 ? new $class($idBlock) : new $class();
        if (!$block instanceof ObjectModel) {
            return null;
        }

        return $idBlock <= 0 || Validate::isLoadedObject($block) ? $block : null;
    }

    /**
     * The name of the module's object of a block.
     *
     * @return string
     */
    private static function blockClass(): string
    {
        return self::BLOCK_CLASS;
    }

    /**
     * The module's tables have no shop column: on an installation of several
     * shops, a block changed for one changes for all. Public: the block
     * writes warn by the same rule.
     *
     * @return bool
     */
    public static function sharedByAllShops(): bool
    {
        return Shop::getTotalShops(false) > 1;
    }

    /**
     * Empties the cache of the module's widget template, which the module's
     * own saves never do, so the storefront shows the change: what the
     * core's protected Module::_clearCache() does for that template.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        if (Configuration::get('PS_SMARTY_CLEAR_CACHE') === 'never') {
            return;
        }
        $module = Module::getInstanceByName(self::MODULE);
        if (!$module instanceof Module) {
            return;
        }
        $context = Somcp::legacyContext();
        $compileId = isset($context->shop->theme) ? $context->shop->theme->getName() : null;
        Tools::enableCache();
        Tools::clearCache($context->smarty, $module->getTemplatePath(self::TEMPLATE), self::MODULE, $compileId);
        Tools::restoreCacheSettings();
    }
}

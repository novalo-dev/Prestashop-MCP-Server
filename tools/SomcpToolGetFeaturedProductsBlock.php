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
 * somcp_get_featured_products_block - the Featured products module
 * (ps_featuredproducts), the products of one category Classic and
 * Hummingbird show on the home page, as its configuration page shows it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in:
// the rules of a storefront module enabled, of its settings read for one
// shop and of a category of the shop are theirs.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolUpdateCategory.php';

class SomcpToolGetFeaturedProductsBlock
{
    /** Technical name of the Featured products module. */
    public const MODULE = SomcpNativeModules::PS_FEATUREDPRODUCTS;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_featured_products_block',
            Somcp::t('Get the featured products block'),
            'Reads the Featured products module (ps_featuredproducts), the products of one category Classic and '
                . 'Hummingbird show on the home page, as its configuration page shows it: Number of products to be '
                . 'displayed, Category from which to pick products to be displayed (its id, and whether it is '
                . 'still a category of the shop: the block shows nothing otherwise) and Randomly display featured '
                . 'products. Tells when the module is not installed or not enabled. Read only; changed with '
                . 'somcp_update_featured_products_block.',
            [
                'type' => 'object',
                'properties' => new stdClass(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_get_banner.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_FEATUREDPRODUCTS);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        // This tool takes nothing: a misspelt argument is reported rather
        // than ignored, so the assistant never takes the answer for one it
        // did not ask.
        $problems = SomcpTool::unknownFields($arguments, []);
        if ($problems !== []) {
            return SomcpTool::refused('read', $problems);
        }

        return SomcpTool::json(self::block(Somcp::currentShopId()));
    }

    /**
     * The block of the shop as this tool answers it, public for the tool
     * that changes it, which compares with the current values.
     *
     * @param int $idShop
     *
     * @return array<string, mixed>
     */
    public static function block(int $idShop): array
    {
        $idCategory = (int) SomcpToolListSlides::setting('HOME_FEATURED_CAT', $idShop);

        return [
            // Not enabled is not an error: the values stay stored and the
            // merchant may enable the module again.
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'products_to_display' => (int) SomcpToolListSlides::setting('HOME_FEATURED_NBR', $idShop),
            'id_category' => $idCategory,
            // The module never checks the category exists: a deleted one, or
            // one of another shop, leaves the block empty on the storefront.
            'category_found' => SomcpToolUpdateCategory::existingCategory($idCategory, $idShop) !== null,
            'random' => (bool) SomcpToolListSlides::setting('HOME_FEATURED_RANDOMIZE', $idShop),
            'next' => 'Change it with somcp_update_featured_products_block.',
        ];
    }
}

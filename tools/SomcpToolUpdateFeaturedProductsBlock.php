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
 * somcp_update_featured_products_block - changes the Settings panel of the
 * Featured products module (ps_featuredproducts), what its Save does.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The read, the module rule and the category rule are those of the read, so
// both answer the same values.
require_once __DIR__ . '/SomcpToolGetFeaturedProductsBlock.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolUpdateCategory.php';

class SomcpToolUpdateFeaturedProductsBlock
{
    /**
     * @var array<string, string> the field of the read => the key the module stores it under
     */
    private const KEYS = [
        'products_to_display' => 'HOME_FEATURED_NBR',
        'id_category' => 'HOME_FEATURED_CAT',
        'random' => 'HOME_FEATURED_RANDOMIZE',
    ];

    /**
     * @var array<int, string> what the read works out, accepted back unchanged only
     */
    private const COMPUTED = ['module_active', 'category_found', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $properties = [
            'products_to_display' => [
                'type' => 'integer',
                'description' => 'Number of products to be displayed on the home page, 1 or more.',
            ],
            'id_category' => [
                'type' => 'integer',
                'description' => 'Category from which to pick products to be displayed: a category of the shop, '
                    . 'from somcp_list_categories.',
            ],
            'random' => [
                'type' => 'boolean',
                'description' => 'Randomly display featured products: true shows them in a random order, false in '
                    . 'their position order in the category.',
            ],
        ];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = [
                'type' => $field === 'next' ? 'string' : 'boolean',
                'description' => 'As somcp_get_featured_products_block returns it, accepted unchanged only.',
            ];
        }

        return (new SomcpTool(
            'somcp_update_featured_products_block',
            Somcp::t('Change the featured products block'),
            'Changes the Settings panel of the Featured products module (ps_featuredproducts), the products of one '
                . 'category the home page shows, as Save on its configuration page, for the fields given only: '
                . 'products_to_display (Number of products to be displayed), id_category (Category from which to '
                . 'pick products) and random (Randomly display featured products). The answer of '
                . 'somcp_get_featured_products_block can be given back as it is. Tell the merchant what will change '
                . 'and ask before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => $properties,
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_slider_settings.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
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
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);
        $module = SomcpToolGetFeaturedProductsBlock::MODULE;

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(array_keys(self::KEYS), self::COMPUTED));
        if (!SomcpToolListMenuLinks::moduleActive($idShop, $module)) {
            $errors[] = $module . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        $given = array_intersect_key($arguments, self::KEYS);
        if ($given === []) {
            $errors[] = 'Give at least one of products_to_display, id_category, random.';
        }
        // The module only refuses a number below 1; 0 would leave the block
        // empty, and hiding it is disabling the module.
        if (array_key_exists('products_to_display', $given)
            && (!is_int($given['products_to_display']) || $given['products_to_display'] < 1)) {
            $errors[] = 'products_to_display: a whole number of products, 1 or more';
        }
        if (array_key_exists('id_category', $given)) {
            $idCategory = SomcpTool::id($given, 'id_category');
            if ($idCategory === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_category');
            } elseif (SomcpToolUpdateCategory::existingCategory($idCategory, $idShop) === null) {
                // The module never checks the category exists: a category
                // that does not would leave the block empty on the storefront.
                $errors[] = SomcpTool::notFound('id_category', 'category', $idCategory, 'somcp_list_categories');
            } else {
                $given['id_category'] = $idCategory;
            }
        }
        if (array_key_exists('random', $given) && !is_bool($given['random'])) {
            $errors[] = 'random: true or false';
        }

        $before = SomcpToolGetFeaturedProductsBlock::block($idShop);
        // The read given back as it is: what it works out is no change, a
        // different value is not something this tool writes.
        foreach (array_intersect_key($arguments, array_flip(self::COMPUTED)) as $field => $value) {
            if ($value !== $before[$field]) {
                $errors[] = $field . ': worked out by somcp_get_featured_products_block, not written';
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        $changes = [];
        foreach ($given as $field => $value) {
            if ($value !== $before[$field]) {
                $changes[] = ['field' => $field, 'old' => $before[$field], 'new' => $value];
            }
        }
        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The featured products block already holds every value given. Nothing was written.',
                'block' => $before,
            ]);
        }

        return self::apply($changes, $idShop, $idEmployee);
    }

    /**
     * Writes the fields that change for the token's shop only, never the
     * global value nor the other shops of its group, as
     * somcp_update_slider_settings decides: a token is one shop.
     *
     * @param array<int, array{field: string, old: mixed, new: mixed}> $changes
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(array $changes, int $idShop, int $idEmployee): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $fields = array_column($changes, 'field');
        $done = true;
        try {
            foreach ($changes as $change) {
                if (!Configuration::updateValue(self::KEYS[$change['field']], (int) $change['new'], false, $idShopGroup, $idShop)) {
                    $done = false;
                }
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('featured_products_block_update_failed', SomcpLogger::OUTCOME_FAILURE, 'featured products block: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The featured products block could not be changed. Read it with somcp_get_featured_products_block before calling again.',
                true
            );
        }

        // The block stays in the template cache until the module empties
        // it, as its own Save does.
        $module = Module::getInstanceByName(SomcpToolGetFeaturedProductsBlock::MODULE);
        $clear = [$module, '_clearCache'];
        if ($module instanceof Module && is_callable($clear)) {
            call_user_func($clear, '*');
        }

        SomcpLogger::log('featured_products_block_updated', SomcpLogger::OUTCOME_SUCCESS, 'featured products block: ' . implode(', ', $fields), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $changes,
            'block' => SomcpToolGetFeaturedProductsBlock::block($idShop),
        ]);
    }
}

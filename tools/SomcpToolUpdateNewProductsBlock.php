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
 * somcp_update_new_products_block - changes the Settings panel of the New
 * products module (ps_newproducts), what its Save does.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The read and the module rule are those of the read, so both answer the
// same values.
require_once __DIR__ . '/SomcpToolGetNewProductsBlock.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolUpdateNewProductsBlock
{
    /**
     * @var array<string, string> the field of the read => the key the module stores it under
     */
    private const KEYS = [
        'products_to_display' => 'NEW_PRODUCTS_NBR',
    ];

    /**
     * @var array<int, string> what the read works out, accepted back unchanged only
     */
    private const COMPUTED = ['module_active', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $properties = [
            'products_to_display' => [
                'type' => 'integer',
                'description' => 'Products to display on the home page, 1 or more.',
            ],
            'new_product_days' => [
                'type' => 'integer',
                'description' => 'As somcp_get_new_products_block returns it, accepted unchanged only: the number '
                    . 'of days is changed with somcp_update_product_settings.',
            ],
        ];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = [
                'type' => $field === 'next' ? 'string' : 'boolean',
                'description' => 'As somcp_get_new_products_block returns it, accepted unchanged only.',
            ];
        }

        return (new SomcpTool(
            'somcp_update_new_products_block',
            Somcp::t('Change the new products block'),
            'Changes the Settings panel of the New products module (ps_newproducts), the latest products the home '
                . 'page shows, as Save on its configuration page: products_to_display (Products to display). The '
                . 'number of days a product counts as new is changed with somcp_update_product_settings. The answer '
                . 'of somcp_get_new_products_block can be given back as it is. Tell the merchant what will change '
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
        ))->onModule(SomcpNativeModules::PS_NEWPRODUCTS);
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
        $module = SomcpToolGetNewProductsBlock::MODULE;

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields(
            $arguments,
            array_merge(array_keys(self::KEYS), ['new_product_days'], self::COMPUTED)
        );
        if (!SomcpToolListMenuLinks::moduleActive($idShop, $module)) {
            $errors[] = $module . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        $given = array_intersect_key($arguments, self::KEYS);
        if ($given === []) {
            $errors[] = 'Give products_to_display.';
        } elseif (!is_int($given['products_to_display']) || $given['products_to_display'] < 1) {
            // The same rule as the other home page product blocks: 0 would
            // leave the block empty, and hiding it is disabling the module.
            $errors[] = 'products_to_display: a whole number of products, 1 or more';
        }

        $before = SomcpToolGetNewProductsBlock::block($idShop);
        // The number of days is a core setting with its own tool and its own
        // rule: given back unchanged it is no change, never written here.
        if (array_key_exists('new_product_days', $arguments) && $arguments['new_product_days'] !== $before['new_product_days']) {
            $errors[] = 'new_product_days: change it with somcp_update_product_settings';
        }
        // The read given back as it is: what it works out is no change, a
        // different value is not something this tool writes.
        foreach (array_intersect_key($arguments, array_flip(self::COMPUTED)) as $field => $value) {
            if ($value !== $before[$field]) {
                $errors[] = $field . ': worked out by somcp_get_new_products_block, not written';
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
                'reason' => 'The new products block already holds every value given. Nothing was written.',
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
            SomcpLogger::log('new_products_block_update_failed', SomcpLogger::OUTCOME_FAILURE, 'new products block: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The new products block could not be changed. Read it with somcp_get_new_products_block before calling again.',
                true
            );
        }

        // The block stays in the template cache until the module empties
        // it, as its own Save does.
        $module = Module::getInstanceByName(SomcpToolGetNewProductsBlock::MODULE);
        $clear = [$module, '_clearCache'];
        if ($module instanceof Module && is_callable($clear)) {
            call_user_func($clear, '*');
        }

        SomcpLogger::log('new_products_block_updated', SomcpLogger::OUTCOME_SUCCESS, 'new products block: ' . implode(', ', $fields), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $changes,
            'block' => SomcpToolGetNewProductsBlock::block($idShop),
        ]);
    }
}

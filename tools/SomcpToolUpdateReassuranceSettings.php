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
 * somcp_update_reassurance_settings - the tabs Display and Appearance of the
 * Customer Reassurance module (blockreassurance): where the blocks show and
 * their two colours, for the fields given only.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule and the read of the settings are those of the read, so
// both answer the same values; the colour check is the one of every colour
// of the module's tools.
require_once __DIR__ . '/SomcpToolListReassuranceBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateFeature.php';

class SomcpToolUpdateReassuranceSettings
{
    /**
     * @var array<string, string> the field of the read => the key the module stores it under
     */
    private const KEYS = [
        'header' => 'PSR_HOOK_HEADER',
        'footer' => 'PSR_HOOK_FOOTER',
        'product_page' => 'PSR_HOOK_PRODUCT',
        'cart_page' => 'PSR_HOOK_CHECKOUT',
        'icon_color' => 'PSR_ICON_COLOR',
        'text_color' => 'PSR_TEXT_COLOR',
    ];

    /**
     * @var array<string, array<string, int>> the values of a position, as the read names them => as stored
     */
    private const POSITIONS = [
        'header' => ['above_header' => 2, 'below_header' => 1, 'none' => 0],
        'footer' => ['above_footer' => 2, 'below_footer' => 1, 'none' => 0],
        'product_page' => ['main_column' => 1, 'none' => 0],
        'cart_page' => ['main_column' => 1, 'none' => 0],
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $position = static function (string $field, string $description): array {
            return ['type' => 'string', 'enum' => array_keys(self::POSITIONS[$field]), 'description' => $description];
        };

        return (new SomcpTool(
            'somcp_update_reassurance_settings',
            Somcp::t('Change the reassurance display'),
            'Changes the Display and Appearance tabs of the Customer Reassurance module (blockreassurance), for '
                . 'the fields given only: header and footer (where the blocks show on every page), product_page '
                . 'and cart_page (main_column or none), icon_color and text_color (hex codes). settings of '
                . 'somcp_list_reassurance_blocks can be given back as it is. Tell the merchant what will change '
                . 'and ask before calling. Replayable: the same values again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'header' => $position('header', 'Header position on all pages: above_header, below_header or none.'),
                    'footer' => $position('footer', 'Footer position on all pages: above_footer, below_footer or none.'),
                    'product_page' => $position('product_page', 'Specific position for product page: main_column or none.'),
                    'cart_page' => $position('cart_page', 'Specific position for cart page: main_column or none.'),
                    'icon_color' => [
                        'type' => 'string',
                        'description' => 'Icon color: a hex code such as #F19D76.',
                    ],
                    'text_color' => [
                        'type' => 'string',
                        'description' => 'Text color: a hex code such as #000000.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_slider_settings.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_keys(self::KEYS));
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListReassuranceBlocks::MODULE)) {
            $errors[] = SomcpToolListReassuranceBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        $given = array_intersect_key($arguments, self::KEYS);
        if ($given === []) {
            $errors[] = 'Give at least one of ' . implode(', ', array_keys(self::KEYS)) . '.';
        }
        $values = [];
        foreach ($given as $field => $value) {
            if (isset(self::POSITIONS[$field])) {
                if (!is_string($value) || !isset(self::POSITIONS[$field][$value])) {
                    $errors[] = $field . ': one of ' . implode(', ', array_keys(self::POSITIONS[$field]));
                } else {
                    $values[$field] = $value;
                }
                continue;
            }
            $color = SomcpToolCreateFeature::hexColor($value, $errors, $field);
            if ($color !== null) {
                $values[$field] = $color;
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }
        // The back office refuses a module's settings in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the reassurance settings cannot be changed. Nothing was changed.', true);
        }

        $before = SomcpToolListReassuranceBlocks::settings($idShop);
        $changes = [];
        foreach ($values as $field => $value) {
            // A colour is the same whatever its case: the shop may store
            // #F19D76, an assistant may well give #f19d76.
            $same = isset(self::POSITIONS[$field])
                ? $value === $before[$field]
                : Tools::strtolower($value) === Tools::strtolower($before[$field]);
            if (!$same) {
                $changes[] = ['field' => $field, 'old' => $before[$field], 'new' => $value];
            }
        }
        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The reassurance settings already hold every value given. Nothing was written.',
                'settings' => $before,
            ]);
        }

        return self::apply($changes, $idShop, $idEmployee);
    }

    /**
     * Writes the fields that change for the token's shop only, never the
     * global value nor the other shops of its group, as the page does in a
     * single shop context, and answers with what was stored.
     *
     * @param array<int, array{field: string, old: string, new: string}> $changes
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(array $changes, int $idShop, int $idEmployee): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $keys = [];
        $failed = '';
        foreach ($changes as $change) {
            $field = $change['field'];
            $key = self::KEYS[$field];
            $stored = isset(self::POSITIONS[$field]) ? self::POSITIONS[$field][$change['new']] : $change['new'];
            try {
                $done = Configuration::updateValue($key, $stored, false, $idShopGroup, $idShop);
            } catch (Throwable $e) {
                $done = false;
            }
            if (!$done) {
                $failed = $key;
                break;
            }
            $keys[] = $key;
        }

        if ($failed !== '') {
            SomcpLogger::log('reassurance_settings_failed', SomcpLogger::OUTCOME_FAILURE, 'reassurance settings: ' . $failed, '', $idEmployee);

            return SomcpTool::text(
                'The settings could not be saved: ' . $failed . '. Read them with somcp_list_reassurance_blocks before calling again.',
                true
            );
        }

        // The module never empties the cache of its widget, so the
        // storefront would keep the old colours until it expires.
        SomcpToolListReassuranceBlocks::clearCache();

        SomcpLogger::log('reassurance_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'reassurance settings: ' . implode(', ', $keys), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $changes,
            'settings' => SomcpToolListReassuranceBlocks::settings($idShop),
        ]);
    }
}

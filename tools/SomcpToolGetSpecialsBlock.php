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
 * somcp_get_specials_block - the Specials block module (ps_specials), the
 * products on sale Classic and Hummingbird show on the home page, as its
 * configuration page shows it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in:
// the rules of a storefront module enabled and of its settings read for one
// shop are theirs.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolListSlides.php';

class SomcpToolGetSpecialsBlock
{
    /** Technical name of the Specials block module. */
    public const MODULE = SomcpNativeModules::PS_SPECIALS;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_specials_block',
            Somcp::t('Get the specials block'),
            'Reads the Specials block module (ps_specials), the products on sale (with a specific price) Classic '
                . 'and Hummingbird show on the home page, as its configuration page shows it: Products to display. '
                . 'Tells when the module is not installed or not enabled. Read only. To change it use '
                . 'somcp_update_specials_block.',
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
        ))->onModule(SomcpNativeModules::PS_SPECIALS);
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
     * The block of the shop as this tool answers it, public for
     * somcp_update_specials_block, which compares with the current values
     * and answers with it after a write.
     *
     * @param int $idShop
     *
     * @return array<string, mixed>
     */
    public static function block(int $idShop): array
    {
        return [
            // Not enabled is not an error: the values stay stored and the
            // merchant may enable the module again.
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'products_to_display' => (int) SomcpToolListSlides::setting('BLOCKSPECIALS_SPECIALS_NBR', $idShop),
            'next' => 'Change it with somcp_update_specials_block.',
        ];
    }
}

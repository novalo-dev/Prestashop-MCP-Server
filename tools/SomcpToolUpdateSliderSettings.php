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
 * somcp_update_slider_settings - changes the Settings panel of the Image
 * slider module (ps_imageslider), what Save does on its configuration page,
 * for the fields given only.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule and the read of the settings are those of the read, so
// both answer the same values.
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolUpdateSliderSettings
{
    /**
     * @var array<string, string> the field of the read => the key the module stores it under
     */
    private const KEYS = [
        'speed' => 'HOMESLIDER_SPEED',
        'pause_on_hover' => 'HOMESLIDER_PAUSE_ON_HOVER',
        'loop' => 'HOMESLIDER_WRAP',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_slider_settings',
            Somcp::t('Change the home page slider settings'),
            'Changes the Settings panel of the Image slider module (ps_imageslider), the carousel at the top of '
                . 'the home page, as Save on its configuration page, for the fields given only: speed (Speed, '
                . 'milliseconds), pause_on_hover (Pause on hover) and loop (Loop forever). settings of '
                . 'somcp_list_slides can be given back as it is. Tell the merchant what will change and ask before '
                . 'calling. Replayable: the same values again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'speed' => [
                        'type' => 'integer',
                        'description' => 'Speed: the duration of the transition between two slides, in '
                            . 'milliseconds, 0 or more.',
                    ],
                    'pause_on_hover' => [
                        'type' => 'boolean',
                        'description' => 'Pause on hover: true stops sliding while the mouse is over the slideshow.',
                    ],
                    'loop' => [
                        'type' => 'boolean',
                        'description' => 'Loop forever: true starts again after the last slide, false stops there.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_social_links.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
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
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_keys(self::KEYS));
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListSlides::MODULE)) {
            $errors[] = SomcpToolListSlides::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        $given = array_intersect_key($arguments, self::KEYS);
        if ($given === []) {
            $errors[] = 'Give at least one of speed, pause_on_hover, loop.';
        }
        // The module takes any integer, but a negative duration means nothing
        // on the storefront.
        if (array_key_exists('speed', $given) && (!is_int($given['speed']) || $given['speed'] < 0)) {
            $errors[] = 'speed: a whole number of milliseconds, 0 or more';
        }
        foreach (['pause_on_hover', 'loop'] as $field) {
            if (array_key_exists($field, $given) && !is_bool($given[$field])) {
                $errors[] = $field . ': true or false';
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        $before = self::settings($idShop);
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
                'reason' => 'The slider settings already hold every value given. Nothing was written.',
                'settings' => $before,
            ]);
        }

        return self::apply($changes, $idShop, $idEmployee);
    }

    /**
     * The settings as somcp_list_slides answers them, read by its own rule.
     *
     * @param int $idShop
     *
     * @return array{speed: int, pause_on_hover: bool, loop: bool}
     */
    private static function settings(int $idShop): array
    {
        return [
            'speed' => (int) SomcpToolListSlides::setting(self::KEYS['speed'], $idShop),
            'pause_on_hover' => (bool) SomcpToolListSlides::setting(self::KEYS['pause_on_hover'], $idShop),
            'loop' => (bool) SomcpToolListSlides::setting(self::KEYS['loop'], $idShop),
        ];
    }

    /**
     * Writes the fields that change for the token's shop only, never the
     * global value nor the other shops of its group, as the page does in a
     * single shop context, and answers with what was stored.
     *
     * @param array<int, array{field: string, old: int|bool, new: int|bool}> $changes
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
            SomcpLogger::log('slider_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'slider settings: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The slider settings could not be changed. Read them with somcp_list_slides before calling again.',
                true
            );
        }

        // The carousel stays in the template cache until the module empties
        // it, as its own Save does; clearCache() is public on both versions.
        $module = Module::getInstanceByName(SomcpToolListSlides::MODULE);
        $clear = [$module, 'clearCache'];
        if ($module instanceof Module && is_callable($clear)) {
            call_user_func($clear);
        }

        SomcpLogger::log('slider_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'slider settings: ' . implode(', ', $fields), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $changes,
            'settings' => self::settings($idShop),
        ]);
    }
}

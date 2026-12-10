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
 * somcp_set_slide_active - the status button of a row of the Slides list of
 * the Image slider module (ps_imageslider).
 *
 * The button flips the state; this tool writes the state asked for, so a
 * call that crossed another change never undoes it, as
 * somcp_set_manufacturer_active. The slide is found by the read's own rule,
 * so the slider tools never disagree on which slides the shop shows.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the slide lookup and the cache are those of the read.
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolSetSlideActive
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_set_slide_active',
            Somcp::t('Enable or disable a home page slide'),
            'Enables or disables one slide of the Image slider module (ps_imageslider), the carousel at the top of '
                . 'the home page, as the status button of its Slides list, and changes nothing else: a disabled '
                . 'slide stays in the list and leaves the home page. id_slide comes from somcp_list_slides: never '
                . 'guess one. A slide another shop shows too changes there as well. Tell the merchant which slide '
                . 'and ask before calling. Replayable: the same state again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_slide' => [
                        'type' => 'integer',
                        'description' => 'The slide, the id_slide of somcp_list_slides.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true to show it on the home page, false to hide it.',
                    ],
                ],
                'required' => ['id_slide', 'active'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The button sits on the module's configuration page, opened from
            // Module Manager, and takes the edit right there.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_IMAGESLIDER);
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
        $errors = SomcpTool::unknownFields($arguments, ['id_slide', 'active']);
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListSlides::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListSlides::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        // A boolean only: a string such as "false" cast to bool is true, and
        // would show a slide the merchant asked to hide.
        if (!array_key_exists('active', $arguments)) {
            $errors[] = 'active: required';
        } elseif (!is_bool($arguments['active'])) {
            $errors[] = 'active: true or false';
        }
        $active = ($arguments['active'] ?? null) === true;

        $slide = null;
        if (!array_key_exists('id_slide', $arguments)) {
            $errors[] = 'id_slide: required - find it with somcp_list_slides';
        } else {
            $idSlide = SomcpTool::id($arguments, 'id_slide');
            $language = SomcpTool::readLanguage([], $idShop);
            if ($idSlide === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_slide');
            } elseif ($moduleActive && $language !== null) {
                $slide = SomcpToolListSlides::slide($idSlide, $idShop, $language[0]);
                if ($slide === null) {
                    $errors[] = SomcpTool::notFound('id_slide', 'slide', $idSlide, 'somcp_list_slides');
                }
            }
        }
        if ($errors !== [] || $slide === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idSlide = (int) $slide['id_slide'];
        if ((bool) $slide['active'] === $active) {
            return SomcpTool::json([
                'changed' => false,
                'id_slide' => $idSlide,
                'active' => $active,
                'reason' => $active
                    ? 'The slide is already enabled. Nothing was written.'
                    : 'The slide is already disabled. Nothing was written.',
            ]);
        }

        $shared = (bool) $slide['shared'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idSlide, $active, $shared, $idEmployee): array {
            return self::apply($idSlide, $active, $shared, $idEmployee);
        });
    }

    /**
     * Writes Enabled, and only that.
     *
     * @param int $idSlide
     * @param bool $active
     * @param bool $shared another shop shows the slide too
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idSlide, bool $active, bool $shared, int $idEmployee): array
    {
        $done = false;
        $slide = SomcpToolListSlides::homeSlide($idSlide);
        if ($slide !== null) {
            // hydrate(): the field is the module's, the core's type does not declare it.
            $slide->hydrate(['active' => (int) $active]);
            // The single field the button stands for, so the texts as loaded
            // are not written back over a change made since.
            $slide->setFieldsToUpdate(['active' => true]);
            try {
                $done = (bool) $slide->update();
            } catch (Throwable $e) {
                $done = false;
            }
        }

        $what = 'slide ' . $idSlide . ' to ' . ($active ? 'enabled' : 'disabled');
        if (!$done) {
            SomcpLogger::log('slide_status_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'Enabled could not be changed. Read the slides with somcp_list_slides before calling again.',
                true
            );
        }

        SomcpToolListSlides::clearCache();
        SomcpLogger::log('slide_status_changed', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        $answer = [
            'changed' => true,
            'id_slide' => $idSlide,
            'active' => $active,
        ];
        // active is one column for every shop that shows the slide, as in the
        // back office.
        if ($shared) {
            $answer['warning'] = 'This slide is shown by another shop too: the change shows there as well.';
        }

        return SomcpTool::json($answer);
    }
}

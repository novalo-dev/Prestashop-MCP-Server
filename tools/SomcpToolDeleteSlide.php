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
 * somcp_delete_slide - Delete on a row of the Slides list of the Image slider
 * module (ps_imageslider): the slide, its texts and its pictures.
 *
 * The slide is found by the read's own rule and deleted through the module's
 * own object, so its pictures and the positions of the slides after it are
 * handled as the back office handles them.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the slide lookup, its object and the cache are those of the read.
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolDeleteSlide
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_delete_slide',
            Somcp::t('Delete a home page slide'),
            'Deletes one slide of the Image slider module (ps_imageslider), the carousel at the top of the home '
                . 'page, as Delete on its Slides list: the slide, its texts and its uploaded pictures; the slides '
                . 'after it move up one position. id_slide comes from somcp_list_slides: never guess one. A slide '
                . 'another shop shows too is refused. Cannot be undone: show the merchant the slide and ask before '
                . 'calling. Not replayable: called again, the slide is unknown.',
            [
                'type' => 'object',
                'properties' => [
                    'id_slide' => [
                        'type' => 'integer',
                        'description' => 'The slide, the id_slide of somcp_list_slides.',
                    ],
                ],
                'required' => ['id_slide'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Delete sits on the module's configuration page, opened from
            // Module Manager, and takes the delete right there.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminModulesSf')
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
        $errors = SomcpTool::unknownFields($arguments, ['id_slide']);
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListSlides::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListSlides::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }

        $slide = null;
        if (!array_key_exists('id_slide', $arguments)) {
            $errors[] = 'id_slide: required - find it with somcp_list_slides';
        } else {
            $idSlide = SomcpTool::id($arguments, 'id_slide');
            // The shop default language, so the slide answered reads as the
            // list reads it by default.
            $language = SomcpTool::readLanguage([], $idShop);
            if ($idSlide === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_slide');
            } elseif ($moduleActive && $language !== null) {
                $slide = SomcpToolListSlides::slide($idSlide, $idShop, $language[0]);
                if ($slide === null) {
                    $errors[] = SomcpTool::notFound('id_slide', 'slide', $idSlide, 'somcp_list_slides');
                } elseif ((bool) $slide['shared']) {
                    // The module removes a slide from every shop at once; from
                    // the token of one shop the others are never touched.
                    $errors[] = 'id_slide: this slide is shown by another shop too, and deleting it would remove it '
                        . 'there - delete it from the back office, which removes it from every shop';
                }
            }
        }
        if ($errors !== [] || $slide === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        // The picture's file is gone with the slide, so its download_ref
        // would no longer answer.
        unset($slide['image']);

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($slide, $idShop, $idEmployee): array {
            return self::apply($slide, $idShop, $idEmployee);
        });
    }

    /**
     * Deletes the slide through the module's object, as its Delete link.
     *
     * @param array<string, mixed> $slide the row of the read, as it was
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(array $slide, int $idShop, int $idEmployee): array
    {
        $idSlide = (int) $slide['id_slide'];
        $done = false;
        $reason = 'the slide could not be loaded';
        $object = SomcpToolListSlides::homeSlide($idSlide);
        if ($object !== null) {
            $reason = 'the module refused it';
            try {
                $done = (bool) $object->delete();
            } catch (Throwable $e) {
                $done = false;
                $reason = $e->getMessage();
            }
        }

        if (!$done) {
            SomcpLogger::log('slide_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'slide ' . $idSlide, '', $idEmployee);

            return SomcpTool::text(
                'The slide could not be deleted: ' . $reason . '. Read the slides with somcp_list_slides before calling again.',
                true
            );
        }

        SomcpToolListSlides::clearCache();
        SomcpLogger::log('slide_deleted', SomcpLogger::OUTCOME_SUCCESS, 'slide ' . $idSlide, '', $idEmployee);

        return SomcpTool::json([
            'deleted' => true,
            'id_slide' => $idSlide,
            'slide' => $slide,
            'count' => SomcpToolListSlides::count($idShop),
        ]);
    }
}

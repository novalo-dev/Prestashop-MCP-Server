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
 * somcp_move_slide - moves a slide of the Image slider module
 * (ps_imageslider) to another place in the carousel, what the drag and drop
 * of its Slides list does.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the slides in their order and the cache are those of the read.
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolMoveSlide
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_move_slide',
            Somcp::t('Move a home page slide'),
            'Moves one slide of the Image slider module (ps_imageslider) to another place in the home page '
                . 'carousel, as the drag and drop of its Slides list: position 1 is the first slide shown. '
                . 'id_slide comes from somcp_list_slides: never guess one. Answers the new order. Tell the '
                . 'merchant the new order and ask before calling. Replayable: the same place again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_slide' => [
                        'type' => 'integer',
                        'description' => 'The slide to move, the id_slide of somcp_list_slides.',
                    ],
                    'position' => [
                        'type' => 'integer',
                        'description' => 'Its new place, 1 for the first, up to the number of slides of the shop.',
                    ],
                ],
                'required' => ['id_slide', 'position'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The drag and drop sits on the module's configuration page,
            // opened from Module Manager, and takes the edit right there.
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
        $errors = SomcpTool::unknownFields($arguments, ['id_slide', 'position']);
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListSlides::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListSlides::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        $language = SomcpTool::readLanguage([], $idShop);
        // Every slide of the shop, whatever its status, in the list's order.
        $slides = $moduleActive && $language !== null ? SomcpToolListSlides::slides($idShop, $language[0], null) : [];

        $slide = null;
        if (!array_key_exists('id_slide', $arguments)) {
            $errors[] = 'id_slide: required - find it with somcp_list_slides';
        } else {
            $idSlide = SomcpTool::id($arguments, 'id_slide');
            if ($idSlide === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_slide');
            } elseif ($moduleActive) {
                foreach ($slides as $row) {
                    if ((int) $row['id_slide'] === $idSlide) {
                        $slide = $row;
                    }
                }
                if ($slide === null) {
                    $errors[] = SomcpTool::notFound('id_slide', 'slide', $idSlide, 'somcp_list_slides');
                }
            }
        }

        $count = count($slides);
        $position = 0;
        if (!array_key_exists('position', $arguments)) {
            $errors[] = 'position: required';
        } elseif (!is_int($arguments['position']) || $arguments['position'] < 1 || ($moduleActive && $arguments['position'] > $count)) {
            $errors[] = 'position: an integer from 1 to ' . $count . ', the slider having ' . $count . ' slides';
        } else {
            $position = $arguments['position'];
        }
        if ($errors !== [] || $slide === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idSlide = (int) $slide['id_slide'];
        $order = array_map(static function (array $row): int {
            return (int) $row['id_slide'];
        }, $slides);
        $from = (int) array_search($idSlide, $order, true) + 1;
        $shared = in_array(true, array_column($slides, 'shared'), true);
        if ($from === $position) {
            return SomcpTool::json([
                'changed' => false,
                'id_slide' => $idSlide,
                'position' => $position,
                'order' => $order,
                'reason' => 'The slide is already at that place. Nothing was written.',
            ]);
        }

        $moved = array_values(array_diff($order, [$idSlide]));
        array_splice($moved, $position - 1, 0, [$idSlide]);
        $stored = array_combine($order, array_map('intval', array_column($slides, 'position')));

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idSlide, $from, $position, $moved, $stored, $shared, $idEmployee): array {
            return self::apply($idSlide, $from, $position, $moved, $stored, $shared, $idEmployee);
        });
    }

    /**
     * Numbers the slides in their new order, from 1 as the demo and the
     * module's getNextPosition() keep them. The module's drag and drop
     * writes the column itself, having no object method for it, and so does
     * this tool, for the slides of the token's shop only.
     *
     * @param int $idSlide
     * @param int $from its place before
     * @param int $position its new place
     * @param array<int, int> $moved the identifiers in the new order
     * @param array<int, int> $stored the stored position, by identifier
     * @param bool $shared a slide of the list is shown by another shop too
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idSlide, int $from, int $position, array $moved, array $stored, bool $shared, int $idEmployee): array
    {
        $done = true;
        foreach ($moved as $index => $id) {
            if (($stored[$id] ?? null) === $index + 1) {
                continue;
            }
            try {
                $done = $done && Db::getInstance()->update('homeslider_slides', ['position' => $index + 1], 'id_homeslider_slides = ' . (int) $id);
            } catch (Throwable $e) {
                $done = false;
            }
        }

        $what = 'slide ' . $idSlide . ' from ' . $from . ' to ' . $position;
        if (!$done) {
            SomcpLogger::log('slide_move_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text('The slides could not be moved. Read them with somcp_list_slides before calling again.', true);
        }

        SomcpToolListSlides::clearCache();
        SomcpLogger::log('slide_moved', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        $answer = [
            'changed' => true,
            'id_slide' => $idSlide,
            'position' => $position,
            'order' => $moved,
        ];
        // position is one column for every shop that shows the slide, as in
        // the back office.
        if ($shared) {
            $answer['warning'] = 'A slide of this list is shown by another shop too: its order changes there as well.';
        }

        return SomcpTool::json($answer);
    }
}

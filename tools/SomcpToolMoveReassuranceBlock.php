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
 * somcp_move_reassurance_block - moves a block of the Customer Reassurance
 * module (blockreassurance) to another place in the row, what the drag and
 * drop of the column Position of its Block Content panel does.
 *
 * The blocks are those of the read, in its order, so the reassurance tools
 * never disagree on which blocks the shop has nor on their order.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the blocks in their order and the cache are those of the read.
require_once __DIR__ . '/SomcpToolListReassuranceBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolMoveReassuranceBlock
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_move_reassurance_block',
            Somcp::t('Move a reassurance block'),
            'Moves one block of the Customer Reassurance module (blockreassurance), the blocks of the product '
                . 'and cart pages, to another place in the row, as the drag and drop of its Block Content panel: '
                . 'position 1 is the first block shown. id_block comes from somcp_list_reassurance_blocks: never '
                . 'guess one. Answers the blocks in their new order. Tell the merchant the new order and ask before '
                . 'calling. Replayable: the same place again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_block' => [
                        'type' => 'integer',
                        'description' => 'The block to move, the id_block of somcp_list_reassurance_blocks.',
                    ],
                    'position' => [
                        'type' => 'integer',
                        'description' => 'Its new place, 1 for the first, up to the number of blocks of the module.',
                    ],
                ],
                'required' => ['id_block', 'position'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The drag and drop sits on the module's configuration page,
            // opened from Module Manager, and takes the edit right there.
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
        $errors = SomcpTool::unknownFields($arguments, ['id_block', 'position']);
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListReassuranceBlocks::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListReassuranceBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        $language = SomcpTool::readLanguage([], $idShop);
        $idLang = $language !== null ? (int) $language[0] : 0;
        // Every block, whatever its switch, in the read's order.
        $blocks = $moduleActive && $idLang > 0 ? SomcpToolListReassuranceBlocks::blocks($idShop, $idLang, null) : [];

        $block = null;
        if (!array_key_exists('id_block', $arguments)) {
            $errors[] = 'id_block: required - find it with somcp_list_reassurance_blocks';
        } else {
            $idBlock = SomcpTool::id($arguments, 'id_block');
            if ($idBlock === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_block');
            } elseif ($moduleActive) {
                foreach ($blocks as $row) {
                    if ((int) $row['id_block'] === $idBlock) {
                        $block = $row;
                    }
                }
                if ($block === null) {
                    $errors[] = SomcpTool::notFound('id_block', 'block', $idBlock, 'somcp_list_reassurance_blocks');
                }
            }
        }

        $count = count($blocks);
        $position = 0;
        if (!array_key_exists('position', $arguments)) {
            $errors[] = 'position: required';
        } elseif (!is_int($arguments['position']) || $arguments['position'] < 1 || ($moduleActive && $arguments['position'] > $count)) {
            $errors[] = 'position: an integer from 1 to ' . $count . ', the module having ' . $count . ' blocks';
        } else {
            $position = $arguments['position'];
        }
        // The back office refuses a module's settings in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            $errors[] = 'This shop runs in demo mode, where a block cannot be moved. Nothing was changed.';
        }
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idBlock = (int) $block['id_block'];
        $order = array_map(static function (array $row): int {
            return (int) $row['id_block'];
        }, $blocks);
        $stored = array_combine($order, array_map('intval', array_column($blocks, 'position')));
        $moved = array_values(array_diff($order, [$idBlock]));
        array_splice($moved, $position - 1, 0, [$idBlock]);

        // Nothing to write only when the block is in place and the list is
        // already numbered from 1 without gap: a delete leaves gaps, which
        // the module's own drag and drop closes too.
        $numbered = $stored === array_combine($order, range(1, $count));
        if ($moved === $order && $numbered) {
            return SomcpTool::json(self::withWarning([
                'changed' => false,
                'blocks' => self::summary($blocks),
                'reason' => 'The block is already at that place. Nothing was written.',
            ]));
        }

        $from = (int) array_search($idBlock, $order, true) + 1;

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idBlock, $from, $position, $moved, $stored, $idShop, $idLang, $idEmployee): array {
            return self::apply($idBlock, $from, $position, $moved, $stored, $idShop, $idLang, $idEmployee);
        });
    }

    /**
     * Numbers the blocks in their new order, from 1, as
     * AdminBlockListingController::displayAjaxUpdatePosition() does: the
     * module writes the column itself, its object having no method for it,
     * and so does this tool, only where a number changes.
     *
     * @param int $idBlock
     * @param int $from its place before
     * @param int $position its new place
     * @param array<int, int> $moved the identifiers in the new order
     * @param array<int, int> $stored the stored position, by identifier
     * @param int $idShop
     * @param int $idLang
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idBlock, int $from, int $position, array $moved, array $stored, int $idShop, int $idLang, int $idEmployee): array
    {
        $failed = [];
        foreach ($moved as $index => $id) {
            if (($stored[$id] ?? null) === $index + 1) {
                continue;
            }
            try {
                $done = Db::getInstance()->update('psreassurance', ['position' => $index + 1], 'id_psreassurance = ' . (int) $id);
            } catch (Throwable $e) {
                $done = false;
            }
            if (!$done) {
                $failed[] = 'block ' . (int) $id;
            }
        }

        $what = 'block ' . $idBlock . ' from ' . $from . ' to ' . $position;
        if ($failed !== []) {
            SomcpLogger::log('reassurance_block_move_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The blocks could not be moved: ' . implode(', ', $failed)
                    . '. Read the blocks with somcp_list_reassurance_blocks before calling again.',
                true
            );
        }

        // The module never empties the cache of its widget, so the
        // storefront would keep showing the old order.
        SomcpToolListReassuranceBlocks::clearCache();
        SomcpLogger::log('reassurance_block_moved', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        return SomcpTool::json(self::withWarning([
            'changed' => true,
            'blocks' => self::summary(SomcpToolListReassuranceBlocks::blocks($idShop, $idLang, null)),
        ]));
    }

    /**
     * The blocks as the answer gives them: enough to show the order.
     *
     * @param array<int, array<string, mixed>> $blocks
     *
     * @return array<int, array<string, mixed>>
     */
    private static function summary(array $blocks): array
    {
        return array_map(static function (array $row): array {
            return [
                'id_block' => (int) $row['id_block'],
                'position' => (int) $row['position'],
                'title' => (string) $row['title'],
            ];
        }, $blocks);
    }

    /**
     * Adds the warning of an installation of several shops, where the
     * blocks and their order are the same on all of them.
     *
     * @param array<string, mixed> $answer
     *
     * @return array<string, mixed>
     */
    private static function withWarning(array $answer): array
    {
        if (SomcpToolListReassuranceBlocks::sharedByAllShops()) {
            $answer['warning'] = 'The reassurance blocks are the same on every shop of this installation: '
                . 'the new order shows on all of them.';
        }

        return $answer;
    }
}

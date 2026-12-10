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
 * somcp_move_link_block - moves a link block of Design > Link List, the
 * module ps_linklist, to another place within its hook, what the drag and
 * drop of a hook's table does: the order of the footer columns.
 *
 * The module writes the new order with a query builder and no object
 * (LinkBlockRepository::updatePositions()): every block of the hook is
 * numbered again from 0 for the token's shop, in one transaction, which also
 * closes the gaps a deletion leaves. position keeps the numbering of the
 * read, 0 for the first block, so a value read is given back as it is.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule and the blocks in their order are those of the read; the
// cache those of the other link block writes; the employee those of the
// other write tools.
require_once __DIR__ . '/SomcpToolListLinkBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateLinkBlock.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolMoveLinkBlock
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_move_link_block',
            Somcp::t('Move a link block'),
            'Moves one link block of Design > Link List (the ps_linklist module) to another place within its hook, '
                . 'as the drag and drop of the hook\'s table: the order of the footer columns. position is numbered '
                . 'as somcp_list_link_blocks answers it, 0 for the first block of the hook. id_link_block comes '
                . 'from somcp_list_link_blocks: never guess one. Answers the new order. Tell the merchant the new '
                . 'order and ask before calling. Replayable: the same place again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_link_block' => [
                        'type' => 'integer',
                        'description' => 'The block to move, the id_link_block of somcp_list_link_blocks.',
                    ],
                    'position' => [
                        'type' => 'integer',
                        'description' => 'Its new place in its hook, as somcp_list_link_blocks answers position: 0 '
                            . 'for the first, up to the number of blocks of the hook minus one.',
                    ],
                ],
                'required' => ['id_link_block', 'position'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The drag and drop sits on the Link List page of Design and
            // takes the edit right there, as the module asks it.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminLinkWidget')
        ))->onModule(SomcpNativeModules::PS_LINKLIST);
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
        $errors = SomcpTool::unknownFields($arguments, ['id_link_block', 'position']);
        // Without the module its tables may not exist: nothing is read.
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListLinkBlocks::MODULE)) {
            $errors[] = SomcpToolListLinkBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';

            return SomcpTool::refused('changed', $errors);
        }

        // The shop default language, so the names answered read as the list
        // reads them by default.
        $language = SomcpTool::readLanguage([], $idShop);
        $idLang = $language !== null ? $language[0] : (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);

        $block = null;
        if (!array_key_exists('id_link_block', $arguments)) {
            $errors[] = 'id_link_block: required - find it with somcp_list_link_blocks';
        } else {
            $idLinkBlock = SomcpTool::id($arguments, 'id_link_block');
            if ($idLinkBlock === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_link_block');
            } else {
                $block = SomcpToolListLinkBlocks::block($idLinkBlock, $idLang, $idShop);
                if ($block === null) {
                    $errors[] = SomcpTool::notFound('id_link_block', 'link block', $idLinkBlock, 'somcp_list_link_blocks');
                }
            }
        }

        // The hook's blocks are known only once the block is: without it, the
        // place is checked for being a whole number from 0 only.
        $order = $block !== null
            ? array_map('intval', array_column(SomcpToolListLinkBlocks::ofHook((string) $block['hook'], $idLang, $idShop), 'id_link_block'))
            : [];
        $position = null;
        if (!array_key_exists('position', $arguments)) {
            $errors[] = 'position: required - 0 for the first block of the hook, as somcp_list_link_blocks answers it';
        } elseif (!is_int($arguments['position']) || $arguments['position'] < 0
            || ($block !== null && $arguments['position'] > count($order) - 1)) {
            $errors[] = $block !== null
                ? 'position: from 0 to ' . (count($order) - 1) . ', the blocks of ' . (string) $block['hook']
                : 'position: a whole number from 0, as somcp_list_link_blocks answers it';
        } else {
            $position = $arguments['position'];
        }
        if ($errors !== [] || $block === null || $position === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idLinkBlock = (int) $block['id_link_block'];
        $moved = array_values(array_filter($order, static function (int $id) use ($idLinkBlock): bool {
            return $id !== $idLinkBlock;
        }));
        array_splice($moved, $position, 0, [$idLinkBlock]);
        // The same order as now: nothing to write, so the call can be replayed
        // safely. A gap a deletion left is closed by the next real move.
        if ($moved === $order) {
            return SomcpTool::json([
                'changed' => false,
                'id_link_block' => $idLinkBlock,
                'position' => (int) $block['position'],
                'reason' => 'The block is already at this place. Nothing was written.',
            ]);
        }

        $hook = (string) $block['hook'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idLinkBlock, $position, $moved, $hook, $idLang, $idShop, $idEmployee): array {
            return self::apply($idLinkBlock, $position, $moved, $hook, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * Numbers every block of the hook again from 0 in the new order, for the
     * token's shop only, as LinkBlockRepository::updatePositions() does.
     *
     * @param int $idLinkBlock the block moved
     * @param int $position its new place
     * @param array<int, int> $moved the blocks of the hook in their new order
     * @param string $hook
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idLinkBlock, int $position, array $moved, string $hook, int $idLang, int $idShop, int $idEmployee): array
    {
        $db = Db::getInstance();
        // One transaction: half a new order would leave two blocks at the
        // same place.
        $transaction = (bool) $db->execute('START TRANSACTION');
        $done = $transaction;
        try {
            foreach ($moved as $index => $id) {
                if (!$done) {
                    break;
                }
                $done = (bool) $db->update(
                    'link_block_shop',
                    ['position' => (int) $index],
                    '`id_link_block` = ' . (int) $id . ' AND `id_shop` = ' . (int) $idShop
                );
            }
        } catch (Throwable $e) {
            $done = false;
        }
        if ($transaction) {
            $db->execute($done ? 'COMMIT' : 'ROLLBACK');
        }

        $what = 'link block ' . $idLinkBlock . ' on ' . $hook . ' to ' . $position;
        if (!$done) {
            SomcpLogger::log('link_block_move_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The blocks could not be moved. Read them with somcp_list_link_blocks before calling again.',
                true
            );
        }

        SomcpToolCreateLinkBlock::clearCache();
        SomcpLogger::log('link_block_moved', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        $blocks = array_map(static function (array $block): array {
            return [
                'id_link_block' => (int) $block['id_link_block'],
                'name' => (string) $block['name'],
                'position' => (int) $block['position'],
            ];
        }, SomcpToolListLinkBlocks::ofHook($hook, $idLang, $idShop));

        return SomcpTool::json([
            'changed' => true,
            'id_link_block' => $idLinkBlock,
            'position' => $position,
            'blocks' => $blocks,
        ]);
    }
}

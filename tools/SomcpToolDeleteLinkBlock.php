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
 * somcp_delete_link_block - Delete on a row of Design > Link List, the module
 * ps_linklist: the block, its names and its place in the shop.
 *
 * The module deletes its blocks with a query builder, with no object to call
 * (LinkBlockRepository::delete()): the tool makes the same deletions inside
 * one transaction. As the module does in a context of one shop, a block other
 * shops still show only loses the token's shop, so the others keep it. The
 * positions of the blocks after it are left as they are, as the module leaves
 * them.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule and the block read are those of the read; the cache those
// of the other link block writes; the employee those of the other write tools.
require_once __DIR__ . '/SomcpToolListLinkBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateLinkBlock.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolDeleteLinkBlock
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_delete_link_block',
            Somcp::t('Delete a link block'),
            'Deletes one link block of Design > Link List (the ps_linklist module, the footer link columns), as '
                . 'Delete on its row: the block and its names. id_link_block comes from somcp_list_link_blocks: '
                . 'never guess one. A block other shops show too is only removed from this shop, and '
                . 'still_shown_by_shops says how many keep it. Cannot be undone: show the merchant the block and '
                . 'ask before calling. Not replayable: called again, the block is unknown.',
            [
                'type' => 'object',
                'properties' => [
                    'id_link_block' => [
                        'type' => 'integer',
                        'description' => 'The block, the id_link_block of somcp_list_link_blocks.',
                    ],
                ],
                'required' => ['id_link_block'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Delete sits on the Link List page of Design and takes the
            // delete right there, as the module asks it.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminLinkWidget')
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
        $errors = SomcpTool::unknownFields($arguments, ['id_link_block']);
        // Without the module its tables may not exist: nothing is read.
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListLinkBlocks::MODULE)) {
            $errors[] = SomcpToolListLinkBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';

            return SomcpTool::refused('deleted', $errors);
        }

        $block = null;
        if (!array_key_exists('id_link_block', $arguments)) {
            $errors[] = 'id_link_block: required - find it with somcp_list_link_blocks';
        } else {
            $idLinkBlock = SomcpTool::id($arguments, 'id_link_block');
            // The shop default language, so the block answered reads as the
            // list reads it by default.
            $language = SomcpTool::readLanguage([], $idShop);
            if ($idLinkBlock === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_link_block');
            } elseif ($language !== null) {
                $block = SomcpToolListLinkBlocks::block($idLinkBlock, $language[0], $idShop);
                if ($block === null) {
                    $errors[] = SomcpTool::notFound('id_link_block', 'link block', $idLinkBlock, 'somcp_list_link_blocks');
                }
            }
        }
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($block, $idShop, $idEmployee): array {
            return self::apply($block, $idShop, $idEmployee);
        });
    }

    /**
     * Deletes the block as LinkBlockRepository::delete() does: the three
     * tables when no other shop shows it, only the token's shop otherwise.
     *
     * @param array<string, mixed> $block the block of the read, as it was
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(array $block, int $idShop, int $idEmployee): array
    {
        $idLinkBlock = (int) $block['id_link_block'];
        $db = Db::getInstance();
        // The other shops that show it keep it: from the token of one shop
        // they are never touched.
        $others = (int) $db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'link_block_shop` WHERE `id_link_block` = ' . $idLinkBlock
                . ' AND `id_shop` <> ' . (int) $idShop
        );

        // One transaction: names left without their block, or a block left
        // without its names, would be listed nameless or kept for nothing.
        $transaction = (bool) $db->execute('START TRANSACTION');
        $step = $transaction ? '' : 'the database refused to open a transaction';
        try {
            if ($step === '' && !$db->delete('link_block_shop', '`id_link_block` = ' . $idLinkBlock . ' AND `id_shop` = ' . (int) $idShop)) {
                $step = 'its place in the shop was refused';
            }
            if ($step === '' && $others === 0) {
                if (!$db->delete('link_block_lang', '`id_link_block` = ' . $idLinkBlock)) {
                    $step = 'its names were refused';
                } elseif (!$db->delete('link_block', '`id_link_block` = ' . $idLinkBlock)) {
                    $step = 'the block was refused';
                }
            }
        } catch (Throwable $e) {
            $step = 'the database refused it';
        }
        if ($transaction) {
            $db->execute($step === '' ? 'COMMIT' : 'ROLLBACK');
        }
        if ($step !== '') {
            SomcpLogger::log('link_block_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'link block ' . $idLinkBlock . ': ' . $step, '', $idEmployee);

            return SomcpTool::text(
                'The block could not be deleted: ' . $step . '. Read the blocks with somcp_list_link_blocks before calling again.',
                true
            );
        }

        SomcpToolCreateLinkBlock::clearCache();
        // The identifier and the hook only: the names are the merchant's text.
        SomcpLogger::log(
            'link_block_deleted',
            SomcpLogger::OUTCOME_SUCCESS,
            'link block ' . $idLinkBlock . ' on ' . (string) $block['hook'],
            '',
            $idEmployee
        );

        return SomcpTool::json([
            'deleted' => true,
            'id_link_block' => $idLinkBlock,
            'block' => $block,
            'still_shown_by_shops' => $others,
        ]);
    }
}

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
 * somcp_delete_reassurance_block - Delete, then Are you sure?, on a row of
 * the panel Block Content of the Customer Reassurance module
 * (blockreassurance): the block, its texts and its uploaded picture.
 *
 * The block is found by the read's own rule and deleted through the module's
 * own object, so the reassurance tools never disagree on which blocks the
 * shop has.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the block lookup, its object and the cache are those of the read.
require_once __DIR__ . '/SomcpToolListReassuranceBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolDeleteReassuranceBlock
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_delete_reassurance_block',
            Somcp::t('Delete a reassurance block'),
            'Deletes one block of the Customer Reassurance module (blockreassurance), the blocks of the product '
                . 'and cart pages, as Delete on its Block Content panel: the block, its texts and its uploaded '
                . 'picture; the other blocks keep their positions. id_block comes from '
                . 'somcp_list_reassurance_blocks: never guess one. Refused when the installation has several '
                . 'shops, which all show the same blocks. Cannot be undone: show the merchant the block and ask '
                . 'before calling. Not replayable: called again, the block is unknown.',
            [
                'type' => 'object',
                'properties' => [
                    'id_block' => [
                        'type' => 'integer',
                        'description' => 'The block, the id_block of somcp_list_reassurance_blocks.',
                    ],
                ],
                'required' => ['id_block'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Delete sits on the module's configuration page, opened from
            // Module Manager, and takes the delete right there.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminModulesSf')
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
        $errors = SomcpTool::unknownFields($arguments, ['id_block']);
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListReassuranceBlocks::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListReassuranceBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }

        $block = null;
        $idLang = 0;
        if (!array_key_exists('id_block', $arguments)) {
            $errors[] = 'id_block: required - find it with somcp_list_reassurance_blocks';
        } else {
            $idBlock = SomcpTool::id($arguments, 'id_block');
            // The shop default language, so the title answered reads as the
            // list reads it by default.
            $language = SomcpTool::readLanguage([], $idShop);
            if ($idBlock === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_block');
            } elseif ($moduleActive && $language !== null) {
                $idLang = (int) $language[0];
                $block = SomcpToolListReassuranceBlocks::block($idBlock, $idShop, $idLang);
                if ($block === null) {
                    $errors[] = SomcpTool::notFound('id_block', 'block', $idBlock, 'somcp_list_reassurance_blocks');
                } elseif (SomcpToolListReassuranceBlocks::sharedByAllShops()) {
                    // The module's tables have no shop column: deleting from
                    // one shop's token would remove the block from all of them,
                    // as somcp_delete_slide refuses a slide another shop shows.
                    $errors[] = 'id_block: the reassurance blocks are the same on every shop of this installation, '
                        . 'and a shop\'s token never deletes for the others';
                }
            }
        }
        // The back office refuses a module's settings in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            $errors[] = 'This shop runs in demo mode, where a block cannot be deleted. Nothing was changed.';
        }
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        $idBlock = (int) $block['id_block'];
        $title = (string) $block['title'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idBlock, $title, $idShop, $idLang, $idEmployee): array {
            return self::apply($idBlock, $title, $idShop, $idLang, $idEmployee);
        });
    }

    /**
     * Deletes the block through the module's object, then its picture, as
     * the module's Delete does.
     *
     * @param int $idBlock
     * @param string $title
     * @param int $idShop
     * @param int $idLang
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idBlock, string $title, int $idShop, int $idLang, int $idEmployee): array
    {
        // Found before the row goes: the picture is named by the row.
        $picture = SomcpDownload::reassuranceIcon($idBlock);
        $done = false;
        $object = SomcpToolListReassuranceBlocks::activity($idBlock);
        if ($object !== null) {
            try {
                // ObjectModel removes the block and its language rows.
                $done = (bool) $object->delete();
            } catch (Throwable $e) {
                $done = false;
            }
        }

        if (!$done) {
            SomcpLogger::log('reassurance_block_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'block ' . $idBlock, '', $idEmployee);

            return SomcpTool::text(
                'The block could not be deleted. Read the blocks with somcp_list_reassurance_blocks before calling again.',
                true
            );
        }

        // The module removes the picture with the block; a picture another
        // block still names is kept, or that block would lose its own.
        if ($picture !== null && !self::pictureStillUsed(basename($picture))) {
            @unlink($picture);
        }
        // The module never empties the cache of its widget, so the
        // storefront would keep showing the block.
        SomcpToolListReassuranceBlocks::clearCache();
        SomcpLogger::log('reassurance_block_deleted', SomcpLogger::OUTCOME_SUCCESS, 'block ' . $idBlock, '', $idEmployee);

        return SomcpTool::json([
            'deleted' => true,
            'id_block' => $idBlock,
            'title' => $title,
            'count' => count(SomcpToolListReassuranceBlocks::blocks($idShop, $idLang, null)),
        ]);
    }

    /**
     * Whether a block left names this picture, compared on basename() as the
     * module and SomcpDownload::reassuranceIcon() find it, whatever path
     * the version of the module stored before it. Public:
     * somcp_update_reassurance_block keeps a picture by the same rule.
     *
     * @param string $file
     *
     * @return bool
     */
    public static function pictureStillUsed(string $file): bool
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `custom_icon` FROM `' . _DB_PREFIX_ . 'psreassurance` WHERE `custom_icon` IS NOT NULL AND `custom_icon` != \'\''
        );
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (basename((string) $row['custom_icon']) === $file) {
                return true;
            }
        }

        return false;
    }
}

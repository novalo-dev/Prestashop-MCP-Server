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
 * somcp_set_reassurance_block_active - the switch Activated / Deactivated of
 * the panel Block Content of the Customer Reassurance module
 * (blockreassurance).
 *
 * The page sends the current state and the module writes the opposite; this
 * tool writes the state asked for, so a call replayed never undoes itself,
 * as somcp_set_slide_active. The block is found by the read's own rule, so
 * the reassurance tools never disagree on which blocks the shop has.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the block lookup and the cache are those of the read.
require_once __DIR__ . '/SomcpToolListReassuranceBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolSetReassuranceBlockActive
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_set_reassurance_block_active',
            Somcp::t('Show or hide a reassurance block'),
            'Shows or hides one block of the Customer Reassurance module (blockreassurance), the blocks of the '
                . 'product and cart pages, as the switch Activated / Deactivated of its Block Content panel, and '
                . 'changes nothing else: a deactivated block stays in the list and leaves the storefront. id_block '
                . 'comes from somcp_list_reassurance_blocks: never guess one. Tell the merchant which block and '
                . 'ask before calling. Replayable: the same state again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_block' => [
                        'type' => 'integer',
                        'description' => 'The block, the id_block of somcp_list_reassurance_blocks.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true to show it on the storefront (Activated), false to hide it (Deactivated).',
                    ],
                ],
                'required' => ['id_block', 'active'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The switch sits on the module's configuration page, opened from
            // Module Manager, and takes the edit right there.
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
        $errors = SomcpTool::unknownFields($arguments, ['id_block', 'active']);
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListReassuranceBlocks::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListReassuranceBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        // A boolean only: a string such as "false" cast to bool is true, and
        // would show a block the merchant asked to hide.
        if (!array_key_exists('active', $arguments)) {
            $errors[] = 'active: required';
        } elseif (!is_bool($arguments['active'])) {
            $errors[] = 'active: true or false';
        }
        $active = ($arguments['active'] ?? null) === true;

        $block = null;
        $idLang = 0;
        if (!array_key_exists('id_block', $arguments)) {
            $errors[] = 'id_block: required - find it with somcp_list_reassurance_blocks';
        } else {
            $idBlock = SomcpTool::id($arguments, 'id_block');
            $language = SomcpTool::readLanguage([], $idShop);
            if ($idBlock === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_block');
            } elseif ($moduleActive && $language !== null) {
                $idLang = (int) $language[0];
                $block = SomcpToolListReassuranceBlocks::block($idBlock, $idShop, $idLang);
                if ($block === null) {
                    $errors[] = SomcpTool::notFound('id_block', 'block', $idBlock, 'somcp_list_reassurance_blocks');
                }
            }
        }
        // The back office refuses a module's settings in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            $errors[] = 'This shop runs in demo mode, where a block cannot be changed. Nothing was changed.';
        }
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('changed', $errors);
        }

        if ((bool) $block['active'] === $active) {
            return SomcpTool::json(self::withWarning([
                'changed' => false,
                'block' => $block,
                'reason' => $active
                    ? 'The block is already activated. Nothing was written.'
                    : 'The block is already deactivated. Nothing was written.',
            ], $active));
        }

        $idBlock = (int) $block['id_block'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idBlock, $active, $idShop, $idLang, $idEmployee): array {
            return self::apply($idBlock, $active, $idShop, $idLang, $idEmployee);
        });
    }

    /**
     * Writes the switch, and only that.
     *
     * @param int $idBlock
     * @param bool $active
     * @param int $idShop
     * @param int $idLang
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idBlock, bool $active, int $idShop, int $idLang, int $idEmployee): array
    {
        $done = false;
        $object = SomcpToolListReassuranceBlocks::activity($idBlock);
        if ($object !== null) {
            // hydrate(): the field is the module's, the core's type does not declare it.
            $object->hydrate(['status' => (int) $active]);
            // The two columns the switch writes, so the texts as loaded are
            // not written back over a change made since.
            $object->setFieldsToUpdate(['status' => true, 'date_upd' => true]);
            try {
                $done = (bool) $object->update();
            } catch (Throwable $e) {
                $done = false;
            }
        }

        $what = 'block ' . $idBlock . ' to ' . ($active ? 'activated' : 'deactivated');
        if (!$done) {
            SomcpLogger::log('reassurance_block_status_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The block could not be changed. Read the blocks with somcp_list_reassurance_blocks before calling again.',
                true
            );
        }

        // The module never empties the cache of its widget, so the
        // storefront would keep showing the block as it was.
        SomcpToolListReassuranceBlocks::clearCache();
        SomcpLogger::log('reassurance_block_status', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        return SomcpTool::json(self::withWarning([
            'changed' => true,
            'block' => SomcpToolListReassuranceBlocks::block($idBlock, $idShop, $idLang),
        ], $active));
    }

    /**
     * Adds the warning of an installation of several shops, where a block is
     * the same on all of them.
     *
     * @param array<string, mixed> $answer
     * @param bool $active
     *
     * @return array<string, mixed>
     */
    private static function withWarning(array $answer, bool $active): array
    {
        if (SomcpToolListReassuranceBlocks::sharedByAllShops()) {
            $answer['warning'] = 'The reassurance blocks are the same on every shop of this installation: this block is '
                . ($active ? 'shown' : 'hidden') . ' on all of them.';
        }

        return $answer;
    }
}

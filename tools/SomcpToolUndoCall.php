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
 * somcp_undo_call - puts back what one call of a tool changed.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolUndoCall
{
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_undo_call',
            Somcp::t('Undo a call'),
            'Undoes one call of somcp_list_history: an updated object gets its values back, an added one is '
                . 'deleted, a deleted brand, supplier, content page, address, tag, alias, contact or tax is created '
                . 'again under its identifier. Whole or not at all: refused, with the reasons, when a value changed '
                . 'since, an object is gone, the call touched an order, a payment or a message, or deleted more '
                . 'than was kept (a product, a customer...). Pictures and files are not put back. Takes the '
                . 'rights of the tool that made the call; an employee undoes their own calls.',
            [
                'type' => 'object',
                'properties' => [
                    'id_call' => [
                        'type' => 'integer',
                        'description' => 'The call to undo, an id_call of somcp_list_history.',
                    ],
                ],
                'required' => ['id_call'],
                'additionalProperties' => false,
            ],
            [SomcpScope::ACCESS],
            [self::class, 'handle'],
            [
                'permissions' => [],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => true,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ]
        );
    }

    public static function handle(array $arguments, array $context): array
    {
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        $errors = SomcpTool::unknownFields($arguments, ['id_call']);
        $idCall = SomcpTool::id($arguments, 'id_call');
        if ($idCall <= 0) {
            $errors[] = array_key_exists('id_call', $arguments) ? SomcpTool::notAnIdentifier('id_call') : 'id_call: required';
        }
        if ($errors !== []) {
            return SomcpTool::refused('undone', $errors);
        }

        $call = SomcpHistory::call($idCall, $idShop);
        if ($call === null
            || (!SomcpToolListHistory::seesEveryone($idEmployee) && (int) $call['id_employee'] !== $idEmployee)) {
            return SomcpTool::refused('undone', [
                SomcpTool::notFound('id_call', 'call of the history', $idCall, 'somcp_list_history'),
            ]);
        }
        if (!SomcpHistory::undoable($call)) {
            return SomcpTool::refused('undone', ['id_call: a reading changed nothing']);
        }

        // The rights of the tool that made the call, as they are today: an
        // undo is that tool's change in the other direction.
        $made = SomcpToolRegistry::getInstance()->get((string) $call['tool']);
        if ($made === null || !SomcpToolRegistry::isEnabled($made->getName(), !empty($context['chat']))
            || !$made->isAvailableTo((string) ($context['scopes'] ?? ''), $idEmployee)) {
            return SomcpTool::refused('undone', [
                'id_call: undoing it takes the rights of ' . (string) $call['tool']
                    . ', which this connection does not have or which is switched off',
            ]);
        }

        $changes = array_values(array_filter(
            SomcpHistory::changesOf($idCall, $idShop),
            static function (array $change): bool {
                return $change['undone_at'] === null;
            }
        ));
        if ($changes === []) {
            return SomcpTool::refused('undone', ['id_call: nothing of this call is left to undo']);
        }
        if (count($changes) > SomcpHistory::MAX_CHANGES) {
            return SomcpTool::refused('undone', [
                'id_call: this call changed more than ' . SomcpHistory::MAX_CHANGES . ' objects and is not undone at once',
            ]);
        }

        $obstacles = [];
        foreach ($changes as $change) {
            $obstacle = SomcpHistory::obstacle($change);
            if ($obstacle !== '') {
                $obstacles[] = $obstacle;
            }
        }
        if ($obstacles !== []) {
            return SomcpTool::refused('undone', $obstacles);
        }

        // The last change first: an object a call added after another one
        // goes before the one it hangs under.
        $undone = [];
        $failed = [];
        // The objects before the rows written beside them: PrestaShop and the
        // modules write rows of their own when an object is saved, and the
        // rows of the call are put back over those.
        $ordered = array_reverse($changes);
        usort($ordered, static function (array $a, array $b): int {
            return (int) SomcpRows::is((string) $a['class']) <=> (int) SomcpRows::is((string) $b['class']);
        });
        foreach ($ordered as $change) {
            $label = $change['class'] . ' ' . $change['id'];
            try {
                if (SomcpHistory::undo($change)) {
                    $undone[] = SomcpHistory::described($change);

                    continue;
                }
            } catch (Throwable $e) {
            }
            $failed[] = $label;

            break;
        }

        if ($failed !== []) {
            return SomcpTool::text(
                'The undo stopped: ' . implode(', ', $failed) . ' could not be put back. '
                . count($undone) . ' of ' . count($changes) . ' changes were undone before it; '
                . 'somcp_list_history with id_call ' . $idCall . ' shows which.',
                true
            );
        }

        SomcpHistory::undoing($idCall);
        if ((int) ($call['undoes'] ?? 0) > 0) {
            // An undo undone: what it had put back is changed again.
            SomcpHistory::restored((int) $call['undoes']);
        }

        return SomcpTool::json([
            'undone' => true,
            'id_call' => $idCall,
            'tool' => (string) $call['tool'],
            'changes' => $undone,
            'count' => count($undone),
        ]);
    }
}

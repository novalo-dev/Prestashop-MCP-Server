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
            'Undoes one call of somcp_list_history, or with id_changes only some of its changes: an updated '
                . 'object or row gets its values back, an added one is deleted, a deleted brand, supplier, content '
                . 'page, address, tag, alias, contact or tax is created again under its identifier. What is asked is '
                . 'undone whole or not at all: refused, with the reasons, when a value changed since, an object is '
                . 'gone, or the change is an order, a payment, a message or a deletion of more than was kept. '
                . 'Pictures and files are not put back. Takes the rights of the tool that made the call. Undoing '
                . 'the undo puts them back.',
            [
                'type' => 'object',
                'properties' => [
                    'id_call' => [
                        'type' => 'integer',
                        'description' => 'The call to undo, an id_call of somcp_list_history.',
                    ],
                    'id_changes' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer'],
                        'description' => 'Only these changes of the call: the id_change values somcp_list_history gives '
                            . 'with id_call, each with can_undo. Left out, every change of the call not undone yet.',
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

        $errors = SomcpTool::unknownFields($arguments, ['id_call', 'id_changes']);
        $asked = null;
        if (array_key_exists('id_changes', $arguments)) {
            $asked = [];
            $list = $arguments['id_changes'];
            if (!is_array($list) || $list === [] || array_values($list) !== $list) {
                $errors[] = 'id_changes: a list of id_change values, or left out for the whole call';
            } else {
                foreach ($list as $one) {
                    if (!is_int($one) || $one <= 0) {
                        $errors[] = 'id_changes: each one a whole number above 0';
                        break;
                    }
                    $asked[] = $one;
                }
            }
        }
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

        $all = SomcpHistory::changesOf($idCall, $idShop);
        if ($asked !== null) {
            $known = array_column($all, 'undone_at', 'id_change');
            foreach ($asked as $one) {
                if (!array_key_exists($one, $known)) {
                    $errors[] = 'id_changes: ' . $one . ' is not a change of call ' . $idCall . ' - read them with somcp_list_history';
                } elseif ($known[$one] !== null) {
                    $errors[] = 'id_changes: ' . $one . ' is already undone';
                }
            }
            if ($errors !== []) {
                return SomcpTool::refused('undone', $errors);
            }
        }
        $changes = array_values(array_filter($all, static function (array $change) use ($asked): bool {
            return $change['undone_at'] === null && ($asked === null || in_array((int) $change['id_change'], $asked, true));
        }));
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

        // The other changes of the call that are as it left them: after the
        // undo, the ones that no longer are were moved by it.
        $asked = array_map('intval', array_column($changes, 'id_change'));
        $others = array_values(array_filter($all, static function (array $change) use ($asked): bool {
            return $change['undone_at'] === null && !in_array((int) $change['id_change'], $asked, true) && SomcpHistory::inPlace($change);
        }));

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

        $done = $asked;
        // What could not stay once those were undone goes back with them.
        $along = SomcpHistory::takeAlong($others);
        SomcpHistory::undoing($idCall, array_merge($done, $along));
        if ((int) ($call['undoes'] ?? 0) > 0) {
            // An undo undone: what it had taken back is in place again.
            SomcpHistory::restored($idCall);
        }

        return SomcpTool::json([
            'undone' => true,
            'id_call' => $idCall,
            'tool' => (string) $call['tool'],
            'changes' => $undone,
            'count' => count($undone),
            // Changes of the call that were not asked for and could not stay
            // without the ones undone: taken back with them.
            'along' => $along,
            'left' => count($all) - count(array_filter($all, static function (array $change): bool {
                return $change['undone_at'] !== null;
            })) - count($done) - count($along),
        ]);
    }
}

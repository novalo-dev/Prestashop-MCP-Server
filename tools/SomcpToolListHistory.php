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
 * somcp_list_history - the journal of calls and what each one changed.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListHistory
{
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_history',
            Somcp::t('List the history of changes'),
            'Lists the calls of tools made on this shop through the assistants, the most recent first: id_call, '
                . 'tool, date, employee, how it ended (done, error, input, simulated), how many objects it changed '
                . 'and how many were undone. With id_call, its changes: per object its kind, identifier and name, '
                . 'added, updated or deleted, each field from its value to the new one, and can_undo with the '
                . 'reasons when not. An employee sees their own calls, a super administrator all. Kept '
                . SomcpHistory::KEEP_DAYS . ' days. A call with no change beside it cannot be undone. Reads only.',
            [
                'type' => 'object',
                'properties' => [
                    'id_call' => [
                        'type' => 'integer',
                        'description' => 'A call of the list, to read its changes. Left out, the list of calls.',
                    ],
                    'changes_only' => [
                        'type' => 'boolean',
                        'description' => 'true (the default) lists only the calls of tools that change the shop; '
                            . 'false lists the readings too, when the journal of the module is switched on.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many calls, from 1 to 100. Left out, 20.',
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'description' => 'How many calls to skip, to read further back. Left out, 0.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ACCESS],
            [self::class, 'handle'],
            SomcpTool::actsOnNothing()
        );
    }

    public static function handle(array $arguments, array $context): array
    {
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());
        $idEmployee = (int) ($context['id_employee'] ?? 0);
        $everyone = self::seesEveryone($idEmployee);

        $errors = SomcpTool::unknownFields($arguments, ['id_call', 'changes_only', 'limit', 'offset']);
        $limit = $arguments['limit'] ?? 20;
        $offset = $arguments['offset'] ?? 0;
        if (!is_int($limit) || $limit < 1 || $limit > 100) {
            $errors[] = 'limit: an integer from 1 to 100';
        }
        if (!is_int($offset) || $offset < 0) {
            $errors[] = 'offset: an integer of 0 or more';
        }
        $changesOnly = $arguments['changes_only'] ?? true;
        if (!is_bool($changesOnly)) {
            $errors[] = 'changes_only: true or false';
        }
        $idCall = 0;
        if (array_key_exists('id_call', $arguments)) {
            $idCall = SomcpTool::id($arguments, 'id_call');
            if ($idCall <= 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_call');
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        if ($idCall > 0) {
            $call = SomcpHistory::call($idCall, $idShop);
            if ($call === null || (!$everyone && (int) $call['id_employee'] !== $idEmployee)) {
                return SomcpTool::refused('read', [
                    SomcpTool::notFound('id_call', 'call of the history', $idCall, 'somcp_list_history'),
                ]);
            }
            $changes = [];
            $obstacles = [];
            foreach (SomcpHistory::changesOf($idCall, $idShop) as $change) {
                $line = SomcpHistory::described($change);
                $line['undone'] = $change['undone_at'] !== null;
                $obstacle = SomcpHistory::obstacle($change);
                if ($obstacle !== '' && $change['undone_at'] === null) {
                    $obstacles[] = $obstacle;
                }
                $changes[] = $line;
            }

            return SomcpTool::json(self::line($call) + [
                'changes' => $changes,
                'can_undo' => $changes !== [] && $obstacles === [] && self::undoable($call),
                'cannot_undo_because' => $obstacles,
            ]);
        }

        $calls = [];
        foreach (SomcpHistory::calls($idShop, $idEmployee, $everyone, (bool) $changesOnly, (int) $limit, (int) $offset) as $row) {
            $calls[] = self::line($row);
        }

        return SomcpTool::json([
            'calls' => $calls,
            'returned' => count($calls),
            'total_count' => SomcpHistory::countCalls($idShop, $idEmployee, $everyone, (bool) $changesOnly),
            'offset' => (int) $offset,
            'everyone' => $everyone,
            'kept_days' => SomcpHistory::KEEP_DAYS,
        ]);
    }

    /**
     * Whether a call is of the kind an undo takes: one that ran for real.
     *
     * @param array<string, mixed> $call
     */
    public static function undoable(array $call): bool
    {
        return (int) $call['writes'] === 1
            && in_array((string) $call['outcome'], [SomcpHistory::OUTCOME_DONE, SomcpHistory::OUTCOME_ERROR], true);
    }

    /**
     * A super administrator reads everyone's calls, anyone else their own.
     */
    public static function seesEveryone(int $idEmployee): bool
    {
        $employee = new Employee($idEmployee);

        return Validate::isLoadedObject($employee) && $employee->isSuperAdmin();
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function line(array $row): array
    {
        return [
            'id_call' => (int) $row['id_call'],
            'tool' => (string) $row['tool'],
            'date' => (string) $row['date_add'],
            'id_employee' => (int) $row['id_employee'],
            'outcome' => (string) $row['outcome'],
            'changes' => (int) $row['changes'],
            'undone' => (int) ($row['undone'] ?? 0),
        ];
    }
}

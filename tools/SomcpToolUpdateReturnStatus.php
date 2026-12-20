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
 * somcp_update_return_status - one existing return status, changed with
 * everything somcp_create_return_status can write.
 *
 * It extends the creation tool rather than copying it: a field accepted at
 * creation is accepted here under the same name and checked by the same
 * code, so the two tools cannot come to disagree on what a valid name or
 * colour is.
 *
 * Only what is given changes. Each value is compared with what the shop
 * holds before anything is written, which gives the answer its old and new
 * values and lets a call that would change nothing write nothing at all:
 * the answer says changed: false. A name another return status already
 * has in that language is refused, as at creation - the status's own name
 * is not a duplicate, it is not a change at all.
 *
 * The write goes through OrderReturnState::update(), as the Edit form of
 * the back office does on both versions. Return statuses are not tied to
 * a shop - the table has no shop column - so there is no shop test and no
 * shop list to set, unlike the catalogue writes.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends.
require_once __DIR__ . '/SomcpToolCreateReturnStatus.php';

class SomcpToolUpdateReturnStatus extends SomcpToolCreateReturnStatus
{
    /** @var array<int, string> What this tool takes besides the fields of the creation. */
    private const OWN_ARGUMENTS = ['status_id'];

    /**
     * @var array<int, string> What somcp_list_return_statuses returns and this tool does not write, because the
     *                         shop works it out: accepted when it holds what the shop holds, so a row read in the
     *                         list can be given back as it is, and refused with the reason when it differs
     */
    private const KEPT_AS_READ = ['removable'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_return_status',
            Somcp::t('Change a return status'),
            'Changes one return status, a step of a merchandise return, with the fields and rules of '
                . 'somcp_create_return_status: name and color. Take status_id from '
                . 'somcp_list_return_statuses, never guessed; the five the shop starts with can be changed too. '
                . 'Only what is given changes; with languages left out every language is filled, so pass '
                . 'languages to change one. Nothing is written unless the whole call is valid. Not for order '
                . 'statuses; use somcp_create_return_status to add one. One status per call. Do not retry on a '
                . 'lost answer: read somcp_list_return_statuses first.',
            self::inputSchema(),
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Changing a return status is the edit right of the statuses page
            // in Team, Permissions; creating one is a different right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminStatuses')
        );
    }

    /**
     * The creation schema, made to name an existing status and to keep what is left out.
     *
     * Derived rather than written again, so a field added to the creation is
     * offered here too, with the same description.
     *
     * @return array<string, mixed>
     */
    protected static function inputSchema(): array
    {
        $schema = parent::inputSchema();
        $properties = $schema['properties'];
        $kept = ' Left out: unchanged.';

        $properties['name']['description'] = 'Merchant. The name of the step, 64 characters at most, without '
            . '< > = { }. One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.'
            . $kept;
        // Worded again rather than appended to: at creation a colour left out
        // means none, here it means the one the status already has.
        $properties['color']['description'] = 'Merchant. The colour the status is highlighted in, as a hex code '
            . '#RRGGBB, for example #E84C3D. Left out, or "" on a status without one: unchanged.';
        $properties['removable'] = [
            'type' => 'boolean',
            'description' => 'As somcp_list_return_statuses returns it, accepted unchanged only: worked out by '
                . 'the shop, the five statuses every shop starts with cannot be deleted.',
        ];

        $schema['properties'] = [
            'status_id' => ['type' => 'integer', 'description' => 'The return status to change, from somcp_list_return_statuses.'],
        ] + $properties;
        $schema['required'] = ['status_id'];

        return $schema;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        $idReturnState = self::integer($arguments['status_id'] ?? null) ?? 0;
        $status = self::existingStatus($idReturnState);
        if ($status === null) {
            // Worded as every tool words it, so the assistant fetches the
            // identifier rather than guess another one.
            $problem = $idReturnState > 0
                ? SomcpTool::notFound('status_id', 'return status', $idReturnState, 'somcp_list_return_statuses')
                : SomcpTool::notAnIdentifier('status_id');
            // The identifier under its old name is named too, or the
            // assistant would only read that status_id is missing.
            $renamed = SomcpTool::unknownFields(
                array_intersect_key($arguments, self::RETURN_STATUS_RENAMED),
                [],
                [],
                '',
                self::RETURN_STATUS_RENAMED
            );

            return SomcpTool::refused('changed', array_merge($renamed, [$problem]));
        }

        $errors = [];
        $plan = self::planUpdate($arguments, $status, $errors);
        if ($errors !== [] || $plan === null) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'status_id' => (int) $status->id,
                'changes' => [],
                'status' => self::status((int) $status->id, (int) $plan['languages']['fallback']),
                'reason' => 'The return status already holds every value given. Nothing was written.',
            ]);
        }

        return self::asEmployee($idEmployee, static function () use ($status, $plan, $idEmployee): array {
            return self::applyUpdate($status, $plan, $idEmployee);
        });
    }

    /**
     * Turns the arguments into what will be written, or says everything that is wrong with them.
     *
     * Nothing is written here. A value equal to what the shop holds is left
     * out of the plan, so what remains is exactly what will change.
     *
     * @param array<string, mixed> $arguments
     * @param OrderReturnState $status loaded in every language
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>|null
     */
    private static function planUpdate(array $arguments, OrderReturnState $status, array &$errors): ?array
    {
        foreach (SomcpTool::unknownFields(
            $arguments,
            array_merge(self::RETURN_STATUS_ARGUMENTS, self::OWN_ARGUMENTS, self::KEPT_AS_READ),
            [],
            '',
            self::RETURN_STATUS_RENAMED
        ) as $problem) {
            $errors[] = $problem;
        }
        // The row of somcp_list_return_statuses given back as it was read
        // changes nothing; only a different value is refused, with why.
        if (array_key_exists('removable', $arguments)
            && self::bool($arguments['removable']) !== SomcpToolCreateReturnStatus::removable((int) $status->id)) {
            $errors[] = 'removable: worked out by the shop - the five statuses every shop starts with cannot be deleted';
        }

        $languages = self::languages($arguments, (int) Somcp::currentShop()->id, $errors);
        if ($languages === null) {
            return null;
        }

        $plan = [
            'languages' => $languages,
            'names' => null,
            'color' => null,
            'changes' => [],
        ];

        if (array_key_exists('name', $arguments)) {
            // Required once given: a name passed with an empty text in a
            // language being filled is refused, as at creation.
            $names = self::texts($arguments, 'name', 'name', $languages, $errors, true);
            if ($names !== null) {
                $plan['given_names'] = self::returnStatusNames($names, $languages, new OrderReturnState(), $errors, (int) $status->id);
            }
        }

        // A status created without a colour reads "" in the list: given back,
        // it is what the shop holds, not a colour to check. On a status that
        // has one it is still refused, as the form cannot remove a colour.
        $emptyKept = array_key_exists('color', $arguments)
            && trim((string) (self::string($arguments['color']) ?? '')) === ''
            && (string) $status->color === '';
        if (array_key_exists('color', $arguments) && !$emptyKept) {
            // The same check as at creation, shared with the order statuses.
            $color = self::hexColor($arguments['color'], $errors);
            if ($color !== null) {
                $plan['given_color'] = $color;
            }
        }

        if ($errors !== []) {
            return $plan;
        }

        self::compareStatus($status, $plan);

        // The same check the core runs before update(), on the whole object
        // as it will be written, as a last net for a rule none of the above
        // knew.
        if ($plan['names'] !== null || $plan['color'] !== null) {
            $candidate = clone $status;
            if ($plan['names'] !== null) {
                self::fill($candidate, ['name' => $plan['names']]);
            }
            if ($plan['color'] !== null) {
                $candidate->color = $plan['color'];
            }
            foreach ([$candidate->validateFields(false, true), $candidate->validateFieldsLang(false, true)] as $check) {
                if ($check !== true) {
                    $errors[] = 'return status: ' . strip_tags((string) $check);
                }
            }
        }

        return $plan;
    }

    /**
     * Keeps the names and the colour that differ from the shop, and records each one.
     *
     * @param OrderReturnState $status loaded in every language
     * @param array<string, mixed> $plan
     *
     * @return void
     */
    private static function compareStatus(OrderReturnState $status, array &$plan): void
    {
        $languages = $plan['languages'];

        if (isset($plan['given_names'])) {
            // Loaded without a language, the name is one text per language;
            // read as one anyway, should a version hand back a single string.
            $current = is_array($status->name) ? $status->name : [(int) $languages['fallback'] => (string) $status->name];
            $merged = $current;
            foreach ($plan['given_names'] as $idLang => $name) {
                $old = (string) ($current[$idLang] ?? '');
                if ($old === $name) {
                    continue;
                }
                $merged[$idLang] = $name;
                $plan['changes'][] = SomcpTool::translatedChange('name', $languages['filled'][$idLang], $old, $name);
            }
            if ($merged !== $current) {
                $plan['names'] = $merged;
            }
        }

        if (isset($plan['given_color']) && $plan['given_color'] !== (string) $status->color) {
            self::record($plan, 'color', (string) $status->color, $plan['given_color']);
            $plan['color'] = $plan['given_color'];
        }
    }

    /**
     * Writes the change and answers with what was stored.
     *
     * @param OrderReturnState $status
     * @param array<string, mixed> $plan
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function applyUpdate(OrderReturnState $status, array $plan, int $idEmployee): array
    {
        $idReturnState = (int) $status->id;
        if ($plan['names'] !== null) {
            self::fill($status, ['name' => $plan['names']]);
        }
        if ($plan['color'] !== null) {
            $status->color = $plan['color'];
        }

        try {
            $done = $status->update();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }

        if (!$done) {
            SomcpLogger::log(
                'return_status_update_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'return status ' . $idReturnState . ': ' . Tools::substr($failure, 0, 500),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The return status could not be changed: ' . $failure . '. The name may be changed in some '
                    . 'languages only. Read it again with somcp_list_return_statuses, tell the merchant what '
                    . 'it holds now, and do not call again before.',
                true
            );
        }

        SomcpLogger::log(
            'return_status_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'return status ' . $idReturnState . ', ' . count($plan['changes']) . ' change(s)',
            '',
            $idEmployee
        );

        // Read back rather than echoed from the arguments: what the assistant
        // shows the merchant is what the shop stored.
        return SomcpTool::json([
            'changed' => true,
            'status_id' => $idReturnState,
            'changes' => $plan['changes'],
            'status' => self::status($idReturnState, (int) $plan['languages']['fallback']),
        ]);
    }

    /**
     * @param array<string, mixed> $plan
     * @param string $field
     * @param mixed $old
     * @param mixed $new
     *
     * @return void
     */
    private static function record(array &$plan, string $field, $old, $new): void
    {
        $plan['changes'][] = ['field' => $field, 'old' => $old, 'new' => $new];
    }
}

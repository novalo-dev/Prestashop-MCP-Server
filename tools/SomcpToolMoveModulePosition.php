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
 * somcp_move_module_position - moves one module within a hook of Design >
 * Positions, what the drag and drop of a module in a hook's list does: the
 * order in which the blocks of a hook show on the storefront.
 *
 * Every module of the hook is numbered again from 1 for the token's shop,
 * rather than through Module::updatePosition(), which reads the shops of the
 * context and moves by one step; numbering again also closes the gaps an
 * unhook leaves. hook and module are names, as the screen shows them and as
 * they are on every installation, where the ids are not.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The hook in its order is that of the read; the employee that of the other
// write tools.
require_once __DIR__ . '/SomcpToolListModulePositions.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolMoveModulePosition
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_move_module_position',
            Somcp::t('Move a module in a hook'),
            'Moves one module within a hook of Design > Positions, as the drag and drop of the hook\'s list: the '
                . 'order of the blocks of that hook on the storefront. hook and module are the name and modules[].name '
                . 'somcp_list_module_positions answers; position is numbered as it answers it, 1 for the first. Answers '
                . 'the new order. Changes the storefront at once: tell the merchant the new order and ask before '
                . 'calling. Replayable: the same place again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'hook' => [
                        'type' => 'string',
                        'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
                    ],
                    'module' => [
                        'type' => 'string',
                        'description' => 'The module to move, its technical name as somcp_list_module_positions '
                            . 'answers modules[].name.',
                    ],
                    'position' => [
                        'type' => 'integer',
                        'description' => 'Its new place in the hook, as somcp_list_module_positions answers position: '
                            . '1 for the first, up to the number of modules of the hook.',
                    ],
                ],
                'required' => ['hook', 'module', 'position'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The drag and drop of Design > Positions asks the edit right of
            // that page (ajaxProcessUpdatePositions()).
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesPositions')
        );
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
        $idLang = (int) ($context['id_lang'] ?? Configuration::get('PS_LANG_DEFAULT'));

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['hook', 'module', 'position']);

        $hook = null;
        if (!array_key_exists('hook', $arguments)) {
            $errors[] = 'hook: required - the name somcp_list_module_positions answers';
        } else {
            $name = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
            $idHook = $name !== '' && Validate::isHookName($name) ? (int) Hook::getIdByName($name, false) : 0;
            $hook = $idHook > 0 ? SomcpToolListModulePositions::hook($idHook, $idShop, $idLang) : null;
            // The name as the read answers it, exactly: a hook named in
            // another case is still that hook for PrestaShop, but the call
            // should name what was read.
            if ($hook === null || $hook['name'] !== $name) {
                $hook = null;
                $errors[] = SomcpTool::notFound('hook', 'hook', is_scalar($arguments['hook']) ? (string) $arguments['hook'] : '', 'somcp_list_module_positions', 'name');
            }
        }

        $module = null;
        if (!array_key_exists('module', $arguments)) {
            $errors[] = 'module: required - the modules[].name somcp_list_module_positions answers';
        } else {
            $name = is_string($arguments['module']) ? trim($arguments['module']) : '';
            if ($hook !== null) {
                foreach ($hook['modules'] as $entry) {
                    if ($entry['name'] === $name) {
                        $module = $entry;
                    }
                }
                if ($module === null) {
                    $errors[] = 'module: ' . $name . ' is not on ' . $hook['name'] . ' - see somcp_list_module_positions';
                }
            } elseif ($name === '' || !Validate::isModuleName($name)) {
                $errors[] = 'module: the technical name of a module, as somcp_list_module_positions answers it';
            }
        }

        // The hook's modules are known only once the hook is: without it, the
        // place is checked for being a whole number from 1 only.
        $count = $hook !== null ? count($hook['modules']) : 0;
        $position = null;
        if (!array_key_exists('position', $arguments)) {
            $errors[] = 'position: required - 1 for the first module of the hook, as somcp_list_module_positions answers it';
        } elseif (!is_int($arguments['position']) || $arguments['position'] < 1
            || ($hook !== null && $arguments['position'] > $count)) {
            $errors[] = $hook !== null
                ? 'position: from 1 to ' . $count . ', the modules of ' . $hook['name']
                : 'position: a whole number from 1, as somcp_list_module_positions answers it';
        } else {
            $position = $arguments['position'];
        }
        if ($errors !== [] || $hook === null || $module === null || $position === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idModule = (int) $module['id_module'];
        $order = array_map('intval', array_column($hook['modules'], 'id_module'));
        $moved = array_values(array_filter($order, static function (int $id) use ($idModule): bool {
            return $id !== $idModule;
        }));
        array_splice($moved, $position - 1, 0, [$idModule]);
        // The same order as now: nothing to write, so the call can be replayed
        // safely.
        if ($moved === $order) {
            return SomcpTool::json([
                'changed' => false,
                'hook' => (string) $hook['name'],
                'module' => (string) $module['name'],
                'position' => (int) $module['position'],
                'reason' => 'The module is already at this place. Nothing was written.',
            ]);
        }

        $idHook = (int) $hook['id_hook'];
        $hookName = (string) $hook['name'];
        $moduleName = (string) $module['name'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idHook, $hookName, $moduleName, $position, $moved, $idLang, $idShop, $idEmployee): array {
            return self::apply($idHook, $hookName, $moduleName, $position, $moved, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * Numbers every module of the hook again from 1 in the new order, for the
     * token's shop only.
     *
     * @param int $idHook
     * @param string $hookName
     * @param string $moduleName the module moved
     * @param int $position its new place
     * @param array<int, int> $moved the modules of the hook in their new order
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idHook, string $hookName, string $moduleName, int $position, array $moved, int $idLang, int $idShop, int $idEmployee): array
    {
        // A row of the hook the read leaves out (a module whose files are
        // gone) keeps its order after the others, so no two rows share a
        // place.
        $rows = Db::getInstance()->executeS(
            'SELECT `id_module` FROM `' . _DB_PREFIX_ . 'hook_module`'
            . ' WHERE `id_hook` = ' . (int) $idHook . ' AND `id_shop` = ' . (int) $idShop
            . ' ORDER BY `position` ASC, `id_module` ASC'
        ) ?: [];
        foreach ($rows as $row) {
            if (!in_array((int) $row['id_module'], $moved, true)) {
                $moved[] = (int) $row['id_module'];
            }
        }

        $db = Db::getInstance();
        // One transaction: half a new order would leave two modules at the
        // same place.
        $transaction = (bool) $db->execute('START TRANSACTION');
        $done = $transaction;
        try {
            foreach ($moved as $index => $id) {
                if (!$done) {
                    break;
                }
                $done = (bool) $db->update(
                    'hook_module',
                    ['position' => (int) $index + 1],
                    '`id_module` = ' . (int) $id . ' AND `id_hook` = ' . (int) $idHook . ' AND `id_shop` = ' . (int) $idShop
                );
            }
        } catch (Throwable $e) {
            $done = false;
        }
        if ($transaction) {
            $db->execute($done ? 'COMMIT' : 'ROLLBACK');
        }

        $what = 'module ' . $moduleName . ' on ' . $hookName . ' to ' . $position;
        if (!$done) {
            SomcpLogger::log('module_position_move_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The modules could not be moved. Read them with somcp_list_module_positions before calling again.',
                true
            );
        }

        // The list of a hook's modules is kept for the request: a later read
        // in the same request must see the new order.
        Cache::clean('hook_module_list');
        SomcpLogger::log('module_position_moved', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        $hook = SomcpToolListModulePositions::hook($idHook, $idShop, $idLang);
        $modules = array_map(static function (array $module): array {
            return [
                'name' => (string) $module['name'],
                'display_name' => (string) $module['display_name'],
                'position' => (int) $module['position'],
            ];
        }, $hook !== null ? $hook['modules'] : []);

        return SomcpTool::json([
            'changed' => true,
            'hook' => $hookName,
            'module' => $moduleName,
            'position' => $position,
            'modules' => $modules,
        ]);
    }
}

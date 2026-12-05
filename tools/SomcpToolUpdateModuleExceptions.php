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
 * somcp_update_module_exceptions - changes the pages a hooked module is
 * hidden on, what edit of a module's row then Save does for its Exceptions on
 * Design > Positions.
 *
 * The whole new list is given, as the read answers it, so the read given back
 * unchanged writes nothing. Not limited to the positionable hooks, unlike the
 * hook and unhook tools: an exception only hides a block on a page, it never
 * stops a module working. The edit form also moves a module to another hook:
 * that is somcp_hook_module then somcp_unhook_module, not this tool.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The hook in its order is that of the read; the employee that of the other
// write tools; the page names are checked as somcp_hook_module checks them.
require_once __DIR__ . '/SomcpToolListModulePositions.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolHookModule.php';

class SomcpToolUpdateModuleExceptions
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_module_exceptions',
            Somcp::t('Change the pages a module is hidden on'),
            'Changes the pages a hooked module is hidden on, as Exceptions of the edit of its row on Design > '
                . 'Positions: for example the slider kept on the home page only. hook and module are the name and '
                . 'modules[].name somcp_list_module_positions answers; exceptions is the whole new list, as the read '
                . 'answers it, [] for none. This shop only. Answers the pages added and removed. Changes the '
                . 'storefront at once: tell the merchant and ask before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'hook' => [
                        'type' => 'string',
                        'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
                    ],
                    'module' => [
                        'type' => 'string',
                        'description' => 'The module, its technical name as somcp_list_module_positions answers '
                            . 'modules[].name.',
                    ],
                    'exceptions' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Exceptions: the whole list of the pages the block is hidden on, as '
                            . 'somcp_list_module_positions answers exceptions (for example index, category); [] '
                            . 'shows it on every page.',
                    ],
                ],
                'required' => ['hook', 'module', 'exceptions'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The edit of a row of Design > Positions asks the add right of
            // that page (AdminModulesPositionsController::postProcess() on
            // submitEditGraft).
            SomcpTool::acts(SomcpPermission::ADD, 'AdminModulesPositions')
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
        $errors = SomcpTool::unknownFields($arguments, ['hook', 'module', 'exceptions']);

        $hook = null;
        if (!array_key_exists('hook', $arguments)) {
            $errors[] = 'hook: required - the name somcp_list_module_positions answers';
        } else {
            $name = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
            $idHook = $name !== '' && Validate::isHookName($name) ? (int) Hook::getIdByName($name, false) : 0;
            $hook = $idHook > 0 ? SomcpToolListModulePositions::hook($idHook, $idShop, $idLang) : null;
            // The name as the read answers it, exactly, as the other position
            // tools ask it.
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

        $exceptions = null;
        if (!array_key_exists('exceptions', $arguments)) {
            $errors[] = 'exceptions: required - the whole list of pages, as somcp_list_module_positions answers it, [] for none';
        } else {
            $exceptions = SomcpToolHookModule::pages($arguments['exceptions']);
            if ($exceptions === null) {
                $errors[] = 'exceptions: No valid value for field exceptions has been defined.';
            }
        }
        if ($errors !== [] || $hook === null || $module === null || $exceptions === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $hookName = (string) $hook['name'];
        $moduleName = (string) $module['name'];
        $before = array_map('strval', $module['exceptions']);
        sort($before);
        sort($exceptions);
        // The read given back as it is: nothing to write, so the call can be
        // replayed safely.
        if ($exceptions === $before) {
            return SomcpTool::json([
                'changed' => false,
                'hook' => $hookName,
                'module' => $moduleName,
                'exceptions' => $before,
                'reason' => 'The module already has these exceptions on this hook. Nothing was written.',
            ]);
        }

        $idHook = (int) $hook['id_hook'];
        $idModule = (int) $module['id_module'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idHook, $hookName, $idModule, $moduleName, $before, $exceptions, $idLang, $idShop, $idEmployee): array {
            return self::apply($idHook, $hookName, $idModule, $moduleName, $before, $exceptions, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * Replaces the exceptions of the module on the hook, for the token's shop
     * only, as the edit of the page does for the shops of its context.
     *
     * @param int $idHook
     * @param string $hookName
     * @param int $idModule
     * @param string $moduleName
     * @param array<int, string> $before the pages read before
     * @param array<int, string> $exceptions the new pages
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idHook, string $hookName, int $idModule, string $moduleName, array $before, array $exceptions, int $idLang, int $idShop, int $idEmployee): array
    {
        $instance = Module::getInstanceById($idModule);
        $done = false;
        if ($instance instanceof Module) {
            try {
                $done = (bool) $instance->editExceptions($idHook, [$idShop => $exceptions]);
            } catch (Throwable $e) {
                $done = false;
            }
        }

        $what = 'module ' . $moduleName . ' on ' . $hookName . ', ' . count($exceptions) . ' exception(s)';
        if (!$done) {
            SomcpLogger::log('module_exceptions_update_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The exceptions could not be changed. Read the hook with somcp_list_module_positions before calling again.',
                true
            );
        }

        Cache::clean('hook_module_list');
        SomcpLogger::log('module_exceptions_updated', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        // Read back rather than echoed from the arguments: what the assistant
        // shows the merchant is what the shop stored.
        $stored = [];
        $hook = SomcpToolListModulePositions::hook($idHook, $idShop, $idLang);
        foreach ($hook !== null ? $hook['modules'] : [] as $entry) {
            if ((int) $entry['id_module'] === $idModule) {
                $stored = array_map('strval', $entry['exceptions']);
            }
        }

        return SomcpTool::json([
            'changed' => true,
            'hook' => $hookName,
            'module' => $moduleName,
            'exceptions' => $stored,
            'added' => array_values(array_diff($stored, $before)),
            'removed' => array_values(array_diff($before, $stored)),
        ]);
    }
}

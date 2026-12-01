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
 * somcp_unhook_module - takes one module off one hook of Design > Positions,
 * what Unhook of a module's row does: its block no longer shows at that place
 * of the storefront, the module stays installed and enabled.
 *
 * For the token's shop only, where the bulk form of the page passes no shop
 * and unhooks every shop. Only the positionable hooks: an action hook is how a
 * module works (its orders, its payments, its e-mails), not where a block
 * shows, and taking a module off one breaks it without a word.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The hook in its order is that of the read; the employee that of the other
// write tools; the count of the other shops that of the tax tools.
require_once __DIR__ . '/SomcpToolListModulePositions.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolCreateTax.php';

class SomcpToolUnhookModule
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_unhook_module',
            Somcp::t('Unhook a module'),
            'Takes one module off one hook of Design > Positions, as Unhook of its row: its block no longer shows at '
                . 'that place of the storefront, the module stays installed and enabled. hook and module are the name '
                . 'and modules[].name somcp_list_module_positions answers; positionable hooks only, this shop only. '
                . 'Answers the modules left on the hook. Changes the storefront at once: tell the merchant what '
                . 'disappears and ask before calling. Put it back with somcp_hook_module.',
            [
                'type' => 'object',
                'properties' => [
                    'hook' => [
                        'type' => 'string',
                        'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
                    ],
                    'module' => [
                        'type' => 'string',
                        'description' => 'The module to take off, its technical name as somcp_list_module_positions '
                            . 'answers modules[].name.',
                    ],
                ],
                'required' => ['hook', 'module'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Unhook of Design > Positions asks the delete right of that page
            // (PositionsController::unhookAction()).
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminModulesPositions')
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
        $errors = SomcpTool::unknownFields($arguments, ['hook', 'module']);

        $hook = null;
        if (!array_key_exists('hook', $arguments)) {
            $errors[] = 'hook: required - the name somcp_list_module_positions answers';
        } else {
            $name = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
            $idHook = $name !== '' && Validate::isHookName($name) ? (int) Hook::getIdByName($name, false) : 0;
            $hook = $idHook > 0 ? SomcpToolListModulePositions::hook($idHook, $idShop, $idLang) : null;
            // The name as the read answers it, exactly, as the move asks it.
            if ($hook === null || $hook['name'] !== $name) {
                $hook = null;
                $errors[] = SomcpTool::notFound('hook', 'hook', is_scalar($arguments['hook']) ? (string) $arguments['hook'] : '', 'somcp_list_module_positions', 'name');
            } elseif (!$hook['positionable']) {
                $errors[] = 'hook: ' . $hook['name'] . ' is not a place of the storefront - only the positionable hooks are changed here';
                $hook = null;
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
        if ($errors !== [] || $hook === null || $module === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idHook = (int) $hook['id_hook'];
        $hookName = (string) $hook['name'];
        $idModule = (int) $module['id_module'];
        $moduleName = (string) $module['name'];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idHook, $hookName, $idModule, $moduleName, $idLang, $idShop, $idEmployee): array {
            return self::apply($idHook, $hookName, $idModule, $moduleName, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * Unhooks the module and drops its exceptions on that hook, for the
     * token's shop only, as Unhook of the page does for the shops of its
     * context.
     *
     * @param int $idHook
     * @param string $hookName
     * @param int $idModule
     * @param string $moduleName
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(int $idHook, string $hookName, int $idModule, string $moduleName, int $idLang, int $idShop, int $idEmployee): array
    {
        $instance = Module::getInstanceById($idModule);
        $done = false;
        if ($instance instanceof Module) {
            try {
                // Exceptions left behind would hide the block on its pages the
                // day it is hooked again.
                $done = (bool) $instance->unregisterHook($idHook, [$idShop])
                    && (bool) $instance->unregisterExceptions($idHook, [$idShop]);
            } catch (Throwable $e) {
                $done = false;
            }
        }

        $what = 'module ' . $moduleName . ' off ' . $hookName;
        if (!$done) {
            SomcpLogger::log('module_unhook_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The module could not be taken off the hook. Read the hook with somcp_list_module_positions before calling again.',
                true
            );
        }

        // The list of a hook's modules is kept for the request: a later read
        // in the same request must see the module gone.
        Cache::clean('hook_module_list');
        SomcpLogger::log('module_unhooked', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        $hook = SomcpToolListModulePositions::hook($idHook, $idShop, $idLang);
        $modules = array_map(static function (array $module): array {
            return [
                'name' => (string) $module['name'],
                'display_name' => (string) $module['display_name'],
                'position' => (int) $module['position'],
            ];
        }, $hook !== null ? $hook['modules'] : []);

        $answer = [
            'changed' => true,
            'hook' => $hookName,
            'module' => $moduleName,
            'modules' => $modules,
        ];
        if (SomcpToolCreateTax::otherShops() > 0) {
            $answer['warning'] = 'The module stays on this hook in the other shops.';
        }

        return SomcpTool::json($answer);
    }
}

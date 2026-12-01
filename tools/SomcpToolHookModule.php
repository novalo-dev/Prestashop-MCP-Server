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
 * somcp_hook_module - hooks one module on one hook of Design > Positions,
 * what Transplant a module then Save does: the module's block shows at that
 * place of the storefront, last of the hook's list, except on the pages
 * given.
 *
 * For the token's shop only, and only the positionable hooks, the rule of
 * somcp_unhook_module: an action hook is how a module works, not where a block
 * shows. The page's own checks are kept, with its words: already transplanted,
 * not hookable, a page name that is not a file name.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The hook in its order is that of the read; the employee that of the other
// write tools.
require_once __DIR__ . '/SomcpToolListModulePositions.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolHookModule
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_hook_module',
            Somcp::t('Hook a module'),
            'Hooks one module on one hook of Design > Positions, as Transplant a module: its block shows at that place '
                . 'of the storefront, last of the hook, except on the pages in exceptions. module is the name '
                . 'somcp_list_modules answers, hook the name somcp_list_module_positions answers; positionable hooks '
                . 'only, this shop only. Answers its position and the hook\'s modules. Changes the storefront at '
                . 'once: tell the merchant where the block will show and ask before calling.',
            [
                'type' => 'object',
                'properties' => [
                    'module' => [
                        'type' => 'string',
                        'description' => 'The module, its technical name as somcp_list_modules answers name.',
                    ],
                    'hook' => [
                        'type' => 'string',
                        'description' => 'The hook, its exact name as somcp_list_module_positions answers name.',
                    ],
                    'exceptions' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Exceptions: the pages the block is hidden on, as somcp_list_module_positions '
                            . 'answers exceptions (for example index, category, module-ps_emailsubscription-verification).',
                    ],
                ],
                'required' => ['module', 'hook'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Transplant a module asks the add right of Design > Positions
            // (AdminModulesPositionsController::postProcess()).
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
        $errors = SomcpTool::unknownFields($arguments, ['module', 'hook', 'exceptions']);

        $module = null;
        if (!array_key_exists('module', $arguments)) {
            $errors[] = 'module: required - the name somcp_list_modules answers';
        } else {
            $name = is_string($arguments['module']) ? trim($arguments['module']) : '';
            $instance = $name !== '' && Validate::isModuleName($name) ? Module::getInstanceByName($name) : false;
            if ($instance instanceof Module && (int) $instance->id > 0) {
                $module = $instance;
            } else {
                $errors[] = SomcpTool::notFound('module', 'module', is_scalar($arguments['module']) ? (string) $arguments['module'] : '', 'somcp_list_modules', 'name');
            }
        }

        $idHook = 0;
        $hookName = '';
        if (!array_key_exists('hook', $arguments)) {
            $errors[] = 'hook: required - the name somcp_list_module_positions answers';
        } else {
            $name = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
            $id = $name !== '' && Validate::isHookName($name) ? (int) Hook::getIdByName($name, false) : 0;
            $stored = $id > 0 ? (string) Db::getInstance()->getValue(
                'SELECT `name` FROM `' . _DB_PREFIX_ . 'hook` WHERE `id_hook` = ' . (int) $id
            ) : '';
            // The name as the read answers it, exactly, as the other position
            // tools ask it; a hook with no module yet is still a hook.
            if ($stored === '' || $stored !== $name) {
                $errors[] = SomcpTool::notFound('hook', 'hook', is_scalar($arguments['hook']) ? (string) $arguments['hook'] : '', 'somcp_list_module_positions', 'name');
            } elseif (!Hook::isDisplayHookName($stored)) {
                $errors[] = 'hook: ' . $stored . ' is not a place of the storefront - only the positionable hooks are changed here';
            } elseif ($module !== null) {
                if (self::isHooked((int) $module->id, $id, $idShop)) {
                    $errors[] = 'hook: This module has already been transplanted to this hook.';
                } elseif (!$module->isHookableOn($stored)) {
                    $errors[] = 'hook: This module cannot be transplanted to this hook.';
                } else {
                    $idHook = $id;
                    $hookName = $stored;
                }
            }
        }

        $exceptions = [];
        if (array_key_exists('exceptions', $arguments) && $arguments['exceptions'] !== null) {
            $exceptions = self::pages($arguments['exceptions']);
            if ($exceptions === null) {
                $errors[] = 'exceptions: No valid value for field exceptions has been defined.';
            }
        }
        if ($errors !== [] || $module === null || $idHook === 0 || $exceptions === null) {
            return SomcpTool::refused('changed', $errors);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($module, $idHook, $hookName, $exceptions, $idLang, $idShop, $idEmployee): array {
            return self::apply($module, $idHook, $hookName, $exceptions, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * The page names of a list of exceptions, trimmed, without empty or
     * repeated values, or null when one is not a file name, the rule of the
     * page's Exceptions field.
     *
     * Public so the tool that changes the exceptions of a hooked module checks
     * them the same way.
     *
     * @param mixed $value
     *
     * @return array<int, string>|null
     */
    public static function pages($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $pages = [];
        foreach ($value as $page) {
            if (!is_string($page)) {
                return null;
            }
            $page = trim($page);
            if ($page === '') {
                continue;
            }
            if (!Validate::isFileName($page)) {
                return null;
            }
            $pages[$page] = $page;
        }

        return array_values($pages);
    }

    /**
     * Whether the module is on the hook for the shop, read from the table
     * rather than from Hook::getHookModuleList(), which follows the shop of
     * the context.
     *
     * @param int $idModule
     * @param int $idHook
     * @param int $idShop
     *
     * @return bool
     */
    private static function isHooked(int $idModule, int $idHook, int $idShop): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'hook_module`'
            . ' WHERE `id_module` = ' . (int) $idModule . ' AND `id_hook` = ' . (int) $idHook
            . ' AND `id_shop` = ' . (int) $idShop
        );
    }

    /**
     * Hooks the module and writes its exceptions, for the token's shop only,
     * as Transplant a module does for the shops of its context.
     *
     * @param Module $module
     * @param int $idHook
     * @param string $hookName
     * @param array<int, string> $exceptions
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(Module $module, int $idHook, string $hookName, array $exceptions, int $idLang, int $idShop, int $idEmployee): array
    {
        $done = false;
        try {
            $done = (bool) $module->registerHook($hookName, [$idShop])
                && ($exceptions === [] || (bool) $module->registerExceptions($idHook, $exceptions, [$idShop]));
        } catch (Throwable $e) {
            $done = false;
        }

        $moduleName = (string) $module->name;
        $what = 'module ' . $moduleName . ' on ' . $hookName . ', ' . count($exceptions) . ' exception(s)';
        if (!$done) {
            SomcpLogger::log('module_hook_failed', SomcpLogger::OUTCOME_FAILURE, $what, '', $idEmployee);

            return SomcpTool::text(
                'The module could not be hooked. Read the hook with somcp_list_module_positions before calling again.',
                true
            );
        }

        // The list of a hook's modules is kept for the request: a later read
        // in the same request must see the module there.
        Cache::clean('hook_module_list');
        SomcpLogger::log('module_hooked', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        $hook = SomcpToolListModulePositions::hook($idHook, $idShop, $idLang);
        $position = 0;
        $modules = [];
        foreach ($hook !== null ? $hook['modules'] : [] as $entry) {
            if ((string) $entry['name'] === $moduleName) {
                $position = (int) $entry['position'];
            }
            $modules[] = [
                'name' => (string) $entry['name'],
                'display_name' => (string) $entry['display_name'],
                'position' => (int) $entry['position'],
            ];
        }

        $answer = [
            'changed' => true,
            'hook' => $hookName,
            'module' => $moduleName,
            'position' => $position,
            'modules' => $modules,
        ];
        // A module disabled on the shop has no row in module_shop: hooked, its
        // block still does not show.
        $enabled = (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'module_shop`'
            . ' WHERE `id_module` = ' . (int) $module->id . ' AND `id_shop` = ' . (int) $idShop
        );
        if (!$enabled) {
            $answer['warning'] = 'The module is disabled on this shop: its block shows once it is enabled with somcp_set_module_active.';
        }

        return SomcpTool::json($answer);
    }
}

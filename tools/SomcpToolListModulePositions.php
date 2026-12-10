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
 * somcp_list_module_positions - the hooks of Design > Positions with the
 * modules hooked on each, in their order, for the shop of the token.
 *
 * What decides which block shows where on the storefront and in which order.
 * The read the writes of the same page start from: hook(), public, answers
 * one hook exactly as this list does.
 *
 * Read in one query rather than through Hook::getHookModuleList(), which
 * reads the shop of the context and keeps its result for the request: the
 * shop here is the token's, and a write followed by a read must see the
 * write.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListModulePositions
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_module_positions',
            Somcp::t('List module positions'),
            'Lists the hooks of Design > Positions with the modules hooked on each, in their order, for this shop: '
                . 'per hook its name, title, description and status, per module its technical and display name, '
                . 'version, position and the pages it is hidden on (exceptions). Only the positionable hooks unless '
                . 'all_hooks is true, as the switch Display non-positionable hooks. Filter by module (Show) or by '
                . 'part of the hook name. Reads only.',
            [
                'type' => 'object',
                'properties' => [
                    'module' => [
                        'type' => 'string',
                        'description' => 'Show: the technical name of a module, the name somcp_list_modules answers. '
                            . 'Only the hooks holding it, and only it in each.',
                    ],
                    'hook' => [
                        'type' => 'string',
                        'description' => 'Search for a hook: part of the hook name, case-insensitive.',
                    ],
                    'all_hooks' => [
                        'type' => 'boolean',
                        'description' => 'Display non-positionable hooks: true lists every hook; false, the default, '
                            . 'only the hooks whose name starts with display.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The page a merchant opens to see where each module shows.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesPositions')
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

        // Every mistake at once: a misspelt filter read as no filter would
        // answer every hook as if they were the ones asked for.
        $errors = SomcpTool::unknownFields($arguments, ['module', 'hook', 'all_hooks']);
        $idModule = 0;
        if (array_key_exists('module', $arguments) && $arguments['module'] !== null) {
            $name = is_string($arguments['module']) ? trim($arguments['module']) : '';
            $idModule = $name !== '' && Validate::isModuleName($name) ? (int) Module::getModuleIdByName($name) : 0;
            if ($idModule === 0) {
                $errors[] = SomcpTool::notFound('module', 'module', is_scalar($arguments['module']) ? (string) $arguments['module'] : '', 'somcp_list_modules', 'name');
            }
        }
        $hook = '';
        if (array_key_exists('hook', $arguments) && $arguments['hook'] !== null) {
            if (!is_string($arguments['hook'])) {
                $errors[] = 'hook: a string, part of the hook name';
            } else {
                $hook = Tools::strtolower(trim($arguments['hook']));
            }
        }
        $allHooks = false;
        if (array_key_exists('all_hooks', $arguments) && $arguments['all_hooks'] !== null) {
            if (!is_bool($arguments['all_hooks'])) {
                $errors[] = 'all_hooks: true or false';
            } else {
                $allHooks = $arguments['all_hooks'];
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        $hooks = [];
        foreach (self::read($idShop, 0, $idModule) as $entry) {
            if (!$allHooks && !$entry['positionable']) {
                continue;
            }
            // Compared in PHP, so % or _ in the search are taken as written.
            if ($hook !== '' && strpos(Tools::strtolower($entry['name']), $hook) === false) {
                continue;
            }
            $hooks[] = $entry;
        }

        return SomcpTool::json([
            'hooks' => $hooks,
            'count' => count($hooks),
            'next' => 'Change the order of a hook with somcp_move_module_position; hook a module with somcp_hook_module, unhook it with somcp_unhook_module; change its exceptions with somcp_update_module_exceptions. '
                . 'See which block builds each page of the storefront with somcp_get_pages_configuration.',
        ]);
    }

    /**
     * One hook as the list answers it, or null when no module of the shop is
     * hooked on it.
     *
     * Public so the tools that change the positions answer the hook they
     * changed exactly as this list shows it.
     *
     * @param int $idHook
     * @param int $idShop
     * @param int $idLang unused by the read, kept for the writes that answer in a language
     *
     * @return array<string, mixed>|null
     */
    public static function hook(int $idHook, int $idShop, int $idLang): ?array
    {
        $entries = self::read($idShop, $idHook, 0);

        return $entries[0] ?? null;
    }

    /**
     * The hooks holding a module of the shop, sorted by name, each with its
     * modules in position order.
     *
     * @param int $idShop
     * @param int $idHook one hook only, or 0 for every hook
     * @param int $idModule one module only, or 0 for every module
     *
     * @return array<int, array<string, mixed>>
     */
    private static function read(int $idShop, int $idHook, int $idModule): array
    {
        $query = new DbQuery();
        $query->select('h.`id_hook`, h.`name` AS hook_name, h.`title`, h.`description`, h.`active` AS hook_active');
        $query->select('m.`id_module`, m.`name` AS module_name, m.`active` AS module_active, hm.`position`');
        $query->from('hook_module', 'hm');
        $query->innerJoin('hook', 'h', 'h.`id_hook` = hm.`id_hook`');
        $query->innerJoin('module', 'm', 'm.`id_module` = hm.`id_module`');
        $query->where('hm.`id_shop` = ' . (int) $idShop);
        if ($idHook > 0) {
            $query->where('hm.`id_hook` = ' . (int) $idHook);
        }
        if ($idModule > 0) {
            $query->where('hm.`id_module` = ' . (int) $idModule);
        }
        $query->orderBy('h.`name` ASC, hm.`position` ASC');
        $rows = Db::getInstance()->executeS($query) ?: [];

        $exceptions = self::exceptions($idShop);
        $instances = [];
        $hooks = [];
        foreach ($rows as $row) {
            $id = (int) $row['id_module'];
            // Only the modules that load, as the page shows them.
            if (!array_key_exists($id, $instances)) {
                $module = Module::getInstanceById($id);
                $instances[$id] = $module instanceof Module ? $module : null;
            }
            $module = $instances[$id];
            if ($module === null) {
                continue;
            }
            $key = (int) $row['id_hook'];
            if (!isset($hooks[$key])) {
                $hooks[$key] = [
                    'id_hook' => $key,
                    'name' => (string) $row['hook_name'],
                    'title' => (string) $row['title'],
                    'description' => (string) ($row['description'] ?? ''),
                    'active' => (bool) $row['hook_active'],
                    'positionable' => (bool) Hook::isDisplayHookName((string) $row['hook_name']),
                    'modules' => [],
                ];
            }
            $hooks[$key]['modules'][] = [
                'id_module' => $id,
                'name' => (string) $row['module_name'],
                'display_name' => (string) $module->displayName,
                'version' => (string) $module->version,
                'active' => (bool) $row['module_active'],
                'position' => (int) $row['position'],
                'exceptions' => $exceptions[$key . '-' . $id] ?? [],
            ];
        }

        return array_values($hooks);
    }

    /**
     * The pages each module is hidden on, by hook and module, sorted.
     *
     * @param int $idShop
     *
     * @return array<string, array<int, string>>
     */
    private static function exceptions(int $idShop): array
    {
        $query = new DbQuery();
        $query->select('e.`id_hook`, e.`id_module`, e.`file_name`');
        $query->from('hook_module_exceptions', 'e');
        $query->where('e.`id_shop` = ' . (int) $idShop);
        $query->orderBy('e.`file_name` ASC');

        $pages = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $pages[(int) $row['id_hook'] . '-' . (int) $row['id_module']][] = (string) $row['file_name'];
        }

        return $pages;
    }
}

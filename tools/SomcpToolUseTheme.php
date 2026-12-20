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
 * somcp_use_theme - what Use this theme then Yes does on a card of
 * Design > Theme & Logo, for the token's shop.
 *
 * Only Classic, Hummingbird and their child themes are put in place: the
 * module knows what they bring (the modules, hooks and image sizes of their
 * theme.yml), and its main use is the child an assistant made. The switch
 * goes through the core's ThemeManager::enable(), as the back office's
 * EnableThemeHandler does, so the core's own right check and validator apply.
 *
 * The core loses, or stumbles on, the pages a module is hidden on (Design >
 * Positions, Exceptions) when it applies the hooks of a theme: the tool sets
 * them aside before and puts them back after, where the module kept its hook.
 *
 * An e-mail written in a child for an order status leaves with it: the status
 * then sends nothing, and only a line in the logs says so. The answer names
 * those statuses; the theme is put in place all the same, as asked.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme repository, the shape of a theme card and the rule of the themes an
// assistant may work on are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolCreateOrderStatus.php';

class SomcpToolUseTheme
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_use_theme',
            Somcp::t('Use a theme'),
            'Puts a theme in place on this shop, as Use this theme on its card of Design > Theme & Logo: the '
                . 'storefront changes, and the modules, hooks and image sizes of the theme are applied. Only '
                . 'Classic, Hummingbird and their child themes; name comes from somcp_get_theme. Name the theme '
                . 'that leaves and the one that comes and ask before calling, then read the warning back. The pages '
                . 'a module is hidden on are kept where it stays on its hook (exceptions_lost: the others). '
                . 'statuses_without_email: the order statuses whose e-mail left with it. Replayable: the '
                . 'theme already in use answers changed false.',
            [
                'type' => 'object',
                'properties' => [
                    'name' => [
                        'type' => 'string',
                        'description' => 'Technical name of an installed theme, the name field of somcp_get_theme '
                            . '(theme or other_themes): Classic, Hummingbird or one of their child themes.',
                    ],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Yes of Use this theme takes the edit right on the themes page,
            // the right ThemeManager::enable() checks itself.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['name']);
        $theme = null;
        $given = $arguments['name'] ?? null;
        $wanted = is_string($given) ? trim($given) : '';
        if ($wanted === '') {
            $errors[] = 'name: required - find it with somcp_get_theme';
        } else {
            // The name is only compared with the installed themes: the theme
            // enabled is the repository's, never a folder the call builds.
            try {
                foreach (SomcpToolGetTheme::repository()->getList() as $installed) {
                    if ($installed instanceof PrestaShop\PrestaShop\Core\Addon\Theme\Theme
                        && (string) $installed->getName() === $wanted
                    ) {
                        $theme = $installed;
                        break;
                    }
                }
            } catch (Exception $e) {
                $theme = null;
            }
            if ($theme === null) {
                $errors[] = SomcpTool::notFound('name', 'theme', $wanted, 'somcp_get_theme', 'name');
            } elseif (!SomcpToolCreateChildTheme::official($theme)) {
                $errors[] = 'name: only Classic, Hummingbird and their child themes are put in place through the '
                    . 'module - use the back office for this one';
                $theme = null;
            } else {
                $from = (string) $theme->get('meta.compatibility.from', '');
                if ($from !== '' && version_compare(_PS_VERSION_, $from, '<')) {
                    $errors[] = 'name: ' . (string) $theme->get('display_name', $wanted) . ' needs PrestaShop '
                        . $from . ' or later';
                    $theme = null;
                }
            }
        }

        // EnableThemeHandler refuses outside a single shop: the theme is a
        // column of one shop.
        if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
            $errors[] = 'Themes can be changed only in single shop context';
        }

        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $name = (string) $theme->getName();
        $displayName = (string) $theme->get('display_name', $name);
        if ($name === (string) Somcp::currentShop()->theme_name) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => SomcpToolGetTheme::describe($theme),
                'reason' => $displayName . ' is already the theme of this shop.',
            ]);
        }

        $previous = SomcpToolGetTheme::shopTheme();

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($name, $displayName, $theme, $previous, $idShop): array {
            $legacy = Somcp::legacyContext();
            // The module manager enable() builds reads services of the back
            // office's container, which the MCP endpoint does not have.
            $restore = SomcpBackOffice::asBackOffice();
            $problem = null;
            // Part of the change may be applied when the core throws on the
            // way; nothing is when its validator says no.
            $halfway = false;
            // HookConfigurator hands a module that has pages to the code that
            // writes the hooks as {except_pages} where it takes a name: the
            // module leaves its hook, or enable() stops halfway on a
            // TypeError (9.1 and later). Without the rows the core only sees
            // plain names.
            $aside = self::setAside($idShop);
            $emails = self::emails($idShop);
            $pages = ['kept' => 0, 'lost' => []];
            try {
                // build() takes the employee of the context, the token's, so
                // the core checks the edit right of Theme & Logo itself.
                $manager = (new PrestaShop\PrestaShop\Core\Addon\Theme\ThemeManagerBuilder($legacy, Db::getInstance()))->build();
                if (!$manager->enable($name)) {
                    // The validator keeps a list or a sentence, false for none.
                    $found = $manager->getErrors($name);
                    if (is_array($found) && $found !== []) {
                        $problem = (string) reset($found);
                    } elseif (is_string($found) && $found !== '') {
                        $problem = $found;
                    } else {
                        $problem = 'the theme could not be enabled';
                    }
                }
            } catch (Throwable $e) {
                // A message of the core may name a folder of the server.
                $problem = trim(str_replace(_PS_ROOT_DIR_, '', $e->getMessage()));
                $halfway = true;
            } finally {
                // Whether it worked or not: the pages go back where the
                // module is still on its hook.
                $pages = self::putBack($aside, $idShop);
                $restore();
            }

            if ($halfway) {
                // The rendered pages may already hold what was applied.
                Tools::clearSmartyCache();
                Media::clearCache();
                $current = (string) Db::getInstance()->getValue(
                    'SELECT `theme_name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `id_shop` = ' . $idShop
                );
                $left = $previous !== null && (string) $previous->getName() === $current
                    ? (string) $previous->get('display_name', $current)
                    : $current;

                return SomcpTool::text($displayName . ' could not be put in place: ' . $problem . '. The shop still uses '
                    . $left . ', but part of the change may have been applied: check the modules and the positions of '
                    . 'Design > Positions, then call again or put ' . $left . ' back from Design > Theme & Logo.', true);
            }
            if ($problem !== null) {
                return SomcpTool::refused('changed', ['name: ' . $displayName . ' - ' . $problem]);
            }

            // As EnableThemeHandler: the storefront's rendered pages and the
            // combined files of Performance belong to the theme that left.
            Tools::clearSmartyCache();
            Media::clearCache();

            $warnings = ['The modules and hooks of ' . $displayName . ' were applied: check the storefront and '
                . 'the positions of Design > Positions.'];
            if ($previous !== null
                && (array) $previous->get('global_settings.image_types', []) != (array) $theme->get('global_settings.image_types', [])
            ) {
                $warnings[] = 'The image sizes changed: make the pictures again with somcp_regenerate_thumbnails, products first.';
            }
            if ($pages['lost'] !== []) {
                $warnings[] = count($pages['lost']) . ' modules hidden on some pages are no longer on their hook: see exceptions_lost.';
            }

            $silent = self::withoutEmail($emails, self::emails($idShop));
            if ($silent !== []) {
                $warnings[] = count($silent) . ' statuses send an e-mail this theme does not have: see statuses_without_email. '
                    . 'Customers get nothing until they have one.';
            }

            return SomcpTool::json([
                'changed' => true,
                'previous' => $previous !== null ? SomcpToolGetTheme::describe($previous) : null,
                'theme' => SomcpToolGetTheme::describe($theme),
                'exceptions_kept' => $pages['kept'],
                'exceptions_lost' => $pages['lost'],
            ] + ($silent === [] ? [] : ['statuses_without_email' => $silent]) + [
                'warning' => implode(' ', $warnings),
            ]);
        });
    }

    /**
     * The e-mails a status can send with the theme in use, by language: the
     * active ones, and those Mail::send() goes on to when one has none.
     *
     * @param int $idShop
     *
     * @return array<string, array<int, string>>
     */
    private static function emails(int $idShop): array
    {
        $emails = [];
        foreach (array_merge(array_values(SomcpTool::activeLanguages($idShop)), self::fallbacks()) as $iso) {
            $emails[$iso] = $emails[$iso] ?? SomcpToolCreateOrderStatus::mailTemplates($iso);
        }

        return $emails;
    }

    /**
     * The languages an e-mail is looked for in when the one of the customer
     * has none: the default one, then English, as Mail::send().
     *
     * @return array<int, string>
     */
    private static function fallbacks(): array
    {
        return array_values(array_filter([(string) Language::getIsoById((int) Configuration::get('PS_LANG_DEFAULT')), 'en']));
    }

    /**
     * The statuses left with nothing to send by the change of theme, each with
     * the languages it is in. One whose e-mail the default language or English
     * still has is not: its customers get that one.
     *
     * @param array<string, array<int, string>> $before emails() with the theme that left
     * @param array<string, array<int, string>> $after emails() with the one that came
     *
     * @return array<int, array{id_order_state: int, name: string, languages: array<int, string>}>
     */
    private static function withoutEmail(array $before, array $after): array
    {
        $left = [];
        foreach ($before as $iso => $names) {
            $left = array_merge($left, array_diff($names, $after[$iso] ?? []));
        }
        $statuses = [];
        // One name at a time: a status may have another e-mail by language.
        foreach (array_unique($left) as $name) {
            foreach (self::fallbacks() as $iso) {
                if (in_array($name, $after[$iso] ?? [], true)) {
                    continue 2;
                }
            }
            foreach (SomcpToolCreateOrderStatus::statusesSending([$name]) as $status) {
                $languages = array_values(array_filter($status['languages'], static function (string $iso) use ($name, $after): bool {
                    // A language no longer active is in no list.
                    return isset($after[$iso]) && !in_array($name, $after[$iso], true);
                }));
                if ($languages === []) {
                    continue;
                }
                $id = $status['id_order_state'];
                $statuses[$id] = $statuses[$id] ?? ['id_order_state' => $id, 'name' => $status['name'], 'languages' => []];
                $statuses[$id]['languages'] = array_merge($statuses[$id]['languages'], $languages);
            }
        }
        ksort($statuses);

        return array_values($statuses);
    }

    /**
     * The pages the modules of this shop are hidden on, taken out of the
     * table and answered by module and hook, for putBack(). The core has no
     * object for these rows: it writes them with Db::insert() itself.
     *
     * @param int $idShop
     *
     * @return array<string, array{id_module: int, id_hook: int, module: string, hook: string, exceptions: array<int, string>}>
     */
    private static function setAside(int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT e.`id_module`, e.`id_hook`, e.`file_name`, m.`name` AS `module`, h.`name` AS `hook`'
            . ' FROM `' . _DB_PREFIX_ . 'hook_module_exceptions` e'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'module` m ON m.`id_module` = e.`id_module`'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = e.`id_hook`'
            . ' WHERE e.`id_shop` = ' . $idShop
            . ' ORDER BY e.`id_hook_module_exceptions` ASC'
        ) ?: [];
        $aside = [];
        foreach ($rows as $row) {
            $key = (int) $row['id_module'] . '-' . (int) $row['id_hook'];
            $aside[$key] = $aside[$key] ?? [
                'id_module' => (int) $row['id_module'],
                'id_hook' => (int) $row['id_hook'],
                'module' => (string) $row['module'],
                'hook' => (string) $row['hook'],
                'exceptions' => [],
            ];
            $aside[$key]['exceptions'][] = (string) $row['file_name'];
        }
        if ($aside !== []) {
            Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'hook_module_exceptions` WHERE `id_shop` = ' . $idShop);
        }

        return $aside;
    }

    /**
     * Puts back the pages set aside, for each module still on its hook for
     * this shop, unless the theme wrote pages of its own there. What could
     * not be put back is answered, under the names of
     * somcp_list_module_positions.
     *
     * @param array<string, array{id_module: int, id_hook: int, module: string, hook: string, exceptions: array<int, string>}> $aside
     * @param int $idShop
     *
     * @return array{kept: int, lost: array<int, array{module: string, hook: string, exceptions: array<int, string>}>}
     */
    private static function putBack(array $aside, int $idShop): array
    {
        $db = Db::getInstance();
        $pages = ['kept' => 0, 'lost' => []];
        foreach ($aside as $entry) {
            $where = ' WHERE `id_shop` = ' . $idShop . ' AND `id_module` = ' . (int) $entry['id_module']
                . ' AND `id_hook` = ' . (int) $entry['id_hook'];
            if (!$db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'hook_module`' . $where)) {
                $pages['lost'][] = ['module' => $entry['module'], 'hook' => $entry['hook'], 'exceptions' => $entry['exceptions']];
                continue;
            }
            // The theme hid the module on pages of its own: its choice stays.
            if ($db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'hook_module_exceptions`' . $where)) {
                continue;
            }
            foreach ($entry['exceptions'] as $page) {
                $db->insert('hook_module_exceptions', [
                    'id_shop' => $idShop,
                    'id_module' => (int) $entry['id_module'],
                    'id_hook' => (int) $entry['id_hook'],
                    'file_name' => pSQL($page),
                ]);
            }
            ++$pages['kept'];
        }

        return $pages;
    }
}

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
 * SomcpUpgrade - finishes an update PrestaShop left half done.
 *
 * Dropping the archive of a newer version replaces the files at once, but the
 * scripts of upgrade/ may wait: PrestaShop 8 keeps them for the Update button
 * of the Module Manager, and files copied over FTP call none at all. Until
 * then the new code runs on the tables of the old version. So the first page
 * of the back office plays what is missing.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

final class SomcpUpgrade
{
    /** The mark of the last update played, kept for all shops. */
    private const DONE = 'SOMCP_UPGRADED';

    /** How long a page waits for another one already playing the update, in seconds. */
    private const WAIT = 30;

    /** @var bool|null what finish() answered, asked by several hooks of a page */
    private static $finished;

    /**
     * Plays the scripts the shop has not had, and says whether the module can
     * be used. One that fails is tried again on the next page.
     *
     * @param Module $module
     *
     * @return bool
     */
    public static function finish(Module $module): bool
    {
        if (self::$finished !== null) {
            return self::$finished;
        }
        $mark = self::mark();
        if ((string) Configuration::getGlobalValue(self::DONE) === $mark) {
            return self::$finished = true;
        }

        $db = Db::getInstance();
        $lock = "'somcp_upgrade_" . md5(_DB_NAME_ . _DB_PREFIX_) . "'";
        if ((int) $db->getValue('SELECT GET_LOCK(' . $lock . ', ' . self::WAIT . ')', false) !== 1) {
            return self::$finished = false;
        }
        try {
            // Read from the table: the page that held the lock may have
            // finished since this one loaded its settings.
            $played = (string) $db->getValue(
                'SELECT `value` FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` = '" . self::DONE . "' AND `id_shop` IS NULL AND `id_shop_group` IS NULL",
                false
            );
            self::$finished = $played === $mark || self::play($module);
            if (self::$finished) {
                self::done();
            }
        } catch (Throwable $e) {
            self::$finished = false;
            PrestaShopLogger::addLog('O\'So MCP Server: the update could not be finished. ' . $e->getMessage(), 3, null, 'Module', (int) $module->id);
        } finally {
            $db->getValue('SELECT RELEASE_LOCK(' . $lock . ')', false);
        }

        return self::$finished;
    }

    /**
     * Notes that the shop holds what this version needs.
     */
    public static function done(): void
    {
        Configuration::updateGlobalValue(self::DONE, self::mark());
    }

    public static function purge(): void
    {
        Configuration::deleteByName(self::DONE);
    }

    /**
     * @param Module $module
     *
     * @return bool
     */
    private static function play(Module $module): bool
    {
        ignore_user_abort(true);
        $installed = (string) Db::getInstance()->getValue(
            'SELECT `version` FROM `' . _DB_PREFIX_ . "module` WHERE `name` = '" . pSQL($module->name) . "'",
            false
        );
        $scripts = self::scripts();
        $missing = array_filter($scripts, static function (string $version) use ($installed): bool {
            return version_compare($version, $installed, '>');
        }, ARRAY_FILTER_USE_KEY);
        // The number did not move but the files did: a test build put over
        // another. The last script is played again, which every script allows.
        foreach ($missing ?: array_slice($scripts, -1, 1, true) as $version => $path) {
            require_once $path;
            $function = 'upgrade_module_' . str_replace('.', '_', (string) $version);
            if (!function_exists($function) || !$function($module)) {
                throw new RuntimeException('upgrade-' . $version . '.php');
            }
        }
        // The Module Manager must not offer an update already played.
        if (version_compare($module->version, $installed, '>')) {
            Module::upgradeModuleVersion($module->name, $module->version);
        }

        return true;
    }

    /**
     * Changes with the tables and with the last script, not with the number:
     * two builds of one version can need different tables.
     *
     * @return string
     */
    private static function mark(): string
    {
        $scripts = self::scripts();

        return md5(md5_file(_PS_MODULE_DIR_ . 'somcp/sql/install.sql') . ($scripts !== [] ? md5_file(end($scripts)) : ''));
    }

    /**
     * @return array<string, string> version => path, oldest first
     */
    private static function scripts(): array
    {
        $scripts = [];
        foreach (glob(_PS_MODULE_DIR_ . 'somcp/upgrade/upgrade-*.php') ?: [] as $path) {
            if (preg_match('/upgrade-(\d+(?:\.\d+)+)\.php$/', $path, $match)) {
                $scripts[$match[1]] = $path;
            }
        }
        uksort($scripts, 'version_compare');

        return $scripts;
    }
}

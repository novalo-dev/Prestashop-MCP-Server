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
 * Installs or uninstalls a module of the shop tests in a process of its own.
 *
 * run.php needs a module installed without its class declared in the run
 * itself, so the install happens here. It goes through the legacy
 * Module::install() and Module::uninstall() rather than bin/console: the
 * module manager behind the console clears the Symfony cache after every
 * action, which deletes the compiled container run.php is still using, and
 * the next tool that loads a service from it fails on a missing file.
 *
 * Usage: php dev/shop-tests/test-module.php <prestashop root> install|uninstall <module>
 * Exit code 0 when the module did it, 1 otherwise.
 */

$psRoot = realpath($argv[1] ?? '');
$action = (string) ($argv[2] ?? '');
$name = (string) ($argv[3] ?? '');
if ($psRoot === false || !is_file($psRoot . '/config/config.inc.php') || !in_array($action, ['install', 'uninstall'], true)
    || !preg_match('/^[a-z0-9_]+$/', $name)) {
    fwrite(STDERR, "Usage: php dev/shop-tests/test-module.php <prestashop root> install|uninstall <module>\n");
    exit(1);
}

require __DIR__ . '/boot.php';

$context = Context::getContext();
$context->employee = new Employee(1);
$context->shop = new Shop((int) Configuration::get('PS_SHOP_DEFAULT'));
Shop::setContext(Shop::CONTEXT_SHOP, (int) $context->shop->id);
$context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));

$module = Module::getInstanceByName($name);
if (!$module instanceof Module) {
    echo "$name could not be loaded\n";
    exit(1);
}
// The modules of the shop tests have no translations, and PrestaShop 9
// updates them at the end of an install through the Symfony container, which
// this process does not boot: the install would stop there, before the
// module registers its hooks.
Module::updateTranslationsAfterInstall(false);
$done = $action === 'install' ? $module->install() : $module->uninstall();
if (!$done) {
    echo "$action of $name failed: " . implode(' ', (array) $module->getErrors()) . "\n";
    exit(1);
}
echo "$action of $name done\n";
exit(0);

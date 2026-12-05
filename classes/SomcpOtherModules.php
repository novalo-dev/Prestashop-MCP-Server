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
 * SomcpOtherModules - the publisher's other modules, under the cards of the
 * settings page.
 *
 * The list lives on the publisher's server (SomcpNovalo, /modules): a module
 * added there shows in every shop without a release of this one. It goes
 * through the same door as the update check - once a day at most, only while
 * an administrator has the page open, nothing when the merchant switched the
 * check off, and then the section is simply not drawn. No copy is shipped:
 * a list frozen at release time would go on offering a module withdrawn
 * since.
 *
 * The answer is data from the network shown in the back office, so it is
 * cleaned one field at a time: text only, a link kept only when it leads to
 * PrestaShop Addons, a logo only when it is on the server.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpOtherModules
{
    /** @var string Last list read, cleaned, as JSON. */
    public const CACHE = 'SOMCP_OTHER_MODULES_CACHE';

    /** @var int Seconds between two automatic reads, the same as the update check. */
    private const INTERVAL = 86400;

    /** @var int The version of the file's shape this module reads. */
    private const FORMAT = 1;

    /** @var int Largest answer read, in bytes. */
    private const MAX_BYTES = 262144;

    /** @var int Modules kept: the page is a showcase, not a marketplace. */
    private const MAX_MODULES = 24;

    /** @var string Where a card may lead. */
    private const ADDONS = 'https://addons.prestashop.com/';

    /** @var array<string, int> Longest text kept for each field, in characters. */
    private const LENGTHS = ['title' => 80, 'description' => 400];

    /**
     * The cards to show, in the language of the page.
     *
     * @param bool $force ask the server now, as the Check now button does
     *
     * @return array<int, array{name:string, title:string, description:string, logo:string, min:string, max:string, addons:string, contact:string}>
     */
    public static function all(bool $force = false): array
    {
        if (!SomcpUpdate::isOn()) {
            return [];
        }

        $cache = self::cached();
        if ($force || $cache === null || time() - $cache['checked'] >= self::INTERVAL) {
            $read = self::ask();
            // A failed read keeps the list read last: a server down for an
            // hour does not empty the section for a whole day.
            $cache = ['checked' => time(), 'modules' => $read ?? ($cache['modules'] ?? [])];
            Configuration::updateGlobalValue(self::CACHE, (string) json_encode($cache, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES));
        }

        return self::shown($cache['modules']);
    }

    /**
     * Removes what the module stored, on uninstall.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::CACHE);
    }

    /**
     * @return array{checked:int, modules:array<int, array<string, mixed>>}|null
     */
    private static function cached(): ?array
    {
        $decoded = json_decode((string) Configuration::getGlobalValue(self::CACHE), true);
        if (!is_array($decoded) || !isset($decoded['checked'])) {
            return null;
        }

        // Cleaned again on the way out: the configuration table is not a
        // place this module alone writes to.
        return ['checked' => (int) $decoded['checked'], 'modules' => self::clean((array) ($decoded['modules'] ?? []))];
    }

    /**
     * The list on the server, cleaned; null when it could not be read.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private static function ask(): ?array
    {
        $catalogue = SomcpNovalo::read('modules', self::MAX_BYTES);
        // A newer shape is not guessed at: this version shows nothing until
        // it is updated, rather than cards half read.
        if ($catalogue === null || ($catalogue['format'] ?? null) !== self::FORMAT || !is_array($catalogue['modules'] ?? null)) {
            return null;
        }

        return self::clean($catalogue['modules']);
    }

    /**
     * Each module checked field by field; a module without a name is dropped.
     *
     * @param array<mixed> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private static function clean(array $rows): array
    {
        $logo = '#^' . preg_quote(SomcpNovalo::url('logos/'), '#') . '[a-z0-9_-]{1,64}\.png$#';
        $modules = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($modules) >= self::MAX_MODULES) {
                continue;
            }
            // A module's technical name, as PrestaShop allows it: it is what
            // tells whether the module is already installed here.
            $name = (string) ($row['name'] ?? '');
            if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $name)) {
                continue;
            }
            $prestashop = is_array($row['prestashop'] ?? null) ? $row['prestashop'] : [];

            $modules[] = [
                'name' => $name,
                'title' => self::texts($row['title'] ?? null, self::LENGTHS['title']),
                'description' => self::texts($row['description'] ?? null, self::LENGTHS['description']),
                'logo' => is_string($row['logo'] ?? null) && preg_match($logo, $row['logo']) ? $row['logo'] : '',
                'min' => self::version($prestashop['min'] ?? null),
                'max' => self::version($prestashop['max'] ?? null),
                'addons' => self::links($row['addons'] ?? null),
                'contact' => self::links($row['contact'] ?? null),
            ];
        }

        return $modules;
    }

    /**
     * One text per language, plain: no markup survives, nothing over $length.
     *
     * @param mixed $value
     *
     * @return array<string, string>
     */
    private static function texts($value, int $length): array
    {
        $texts = [];
        foreach (is_array($value) ? $value : [] as $iso => $text) {
            if (!is_string($iso) || !preg_match('/^[a-z]{2}$/', $iso) || !is_string($text)) {
                continue;
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
            if ($text !== '') {
                $texts[$iso] = Tools::substr($text, 0, $length);
            }
        }

        return $texts;
    }

    /**
     * One link per language, kept only when it leads to PrestaShop Addons.
     *
     * @param mixed $value
     *
     * @return array<string, string>
     */
    private static function links($value): array
    {
        $links = [];
        foreach (is_array($value) ? $value : [] as $iso => $url) {
            // Letters, digits and the punctuation of an address only: no
            // quote, space or angle bracket can reach an attribute.
            if (is_string($iso) && preg_match('/^[a-z]{2}$/', $iso) && is_string($url)
                && strpos($url, self::ADDONS) === 0 && strlen($url) <= 300
                && preg_match('#^[A-Za-z0-9:/._~%?&=+-]+$#', $url)) {
                $links[$iso] = $url;
            }
        }

        return $links;
    }

    /**
     * @param mixed $value
     */
    private static function version($value): string
    {
        return is_string($value) && preg_match('/^\d{1,3}(\.\d{1,3}){1,3}$/', $value) ? $value : '';
    }

    /**
     * The cards of this page: the language of the employee, or English, and
     * only the modules this shop could install and does not have yet.
     *
     * @param array<int, array<string, mixed>> $modules
     *
     * @return array<int, array{name:string, title:string, description:string, logo:string, min:string, max:string, addons:string, contact:string}>
     */
    private static function shown(array $modules): array
    {
        $language = Somcp::legacyContext()->language;
        $iso = $language instanceof Language ? (string) $language->iso_code : 'en';

        $cards = [];
        foreach ($modules as $module) {
            $title = self::pick($module['title'], $iso);
            $addons = self::pick($module['addons'], $iso);
            if ($title === '' || $addons === '' || $module['name'] === 'somcp' || Module::isInstalled($module['name'])) {
                continue;
            }
            if (($module['min'] !== '' && version_compare(_PS_VERSION_, $module['min'], '<'))
                || ($module['max'] !== '' && version_compare(_PS_VERSION_, $module['max'], '>'))) {
                continue;
            }

            $cards[] = [
                'name' => $module['name'],
                'title' => $title,
                'description' => self::pick($module['description'], $iso),
                'logo' => $module['logo'],
                // Shown under the name, as checked above: digits and dots.
                'min' => $module['min'],
                'max' => $module['max'],
                'addons' => $addons,
                'contact' => self::pick($module['contact'], $iso),
            ];
        }

        return $cards;
    }

    /**
     * @param array<string, string> $values
     */
    private static function pick(array $values, string $iso): string
    {
        return $values[$iso] ?? $values['en'] ?? '';
    }
}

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
 * SomcpNovalo - the one door to api1.novalo.fr, the publisher's own server.
 *
 * What the module reads about itself from outside - the latest version, the
 * people who built it, the publisher's other modules - and every link it
 * gives about itself go through that server, never to GitHub directly. Where
 * the code is hosted can then change on the server alone, and every shop
 * follows whatever version of the module it runs.
 *
 * Nothing leaves while the merchant has the check switched off on the Help
 * and updates page: the switch is read here, so no caller can forget it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpNovalo
{
    /** @var string The server, and nothing else, the module calls about itself. */
    public const BASE = 'https://api1.novalo.fr';

    /**
     * An address of the server, for a link or a picture.
     *
     * @param string $path e.g. somcp/avatars/123
     *
     * @return string
     */
    public static function url(string $path): string
    {
        return self::BASE . '/' . ltrim($path, '/');
    }

    /**
     * A link the server redirects, e.g. link('somcp-source', '2.1.0').
     *
     * The address is fixed in the module: the server decides where it leads,
     * so nothing the network answered ever becomes a link of the back office.
     *
     * @param string $name
     * @param string $value a version or a login, for the links that take one
     *
     * @return string
     */
    public static function link(string $name, string $value = ''): string
    {
        return self::url('go/' . rawurlencode($name) . ($value !== '' ? '/' . rawurlencode($value) : ''));
    }

    /**
     * The JSON at a path of the server, or null.
     *
     * Null as well when the merchant switched the check off, when the server
     * does not answer or answers anything but a JSON object or list: every
     * caller has something to show without it.
     *
     * @param string $path
     * @param int $maxBytes largest answer read; 0 keeps the default cap of SomcpHttp
     *
     * @return array<mixed>|null
     */
    public static function read(string $path, int $maxBytes = 0): ?array
    {
        if (!SomcpUpdate::isOn()) {
            return null;
        }

        $response = SomcpHttp::fetch(self::url($path), true, ['Accept: application/json'], null, $maxBytes);
        if ($response['status'] !== 200) {
            return null;
        }
        $decoded = json_decode($response['body'], true);

        return is_array($decoded) ? $decoded : null;
    }
}

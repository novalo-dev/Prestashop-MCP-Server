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

/*
 * SomcpClock - the hour it is for someone.
 *
 * PHP runs on the clock of the shop. The one who writes in a chat may be in
 * another time zone: his browser names it with each message, and the model is
 * told the hour he reads on his own clock. The name is used for that message
 * and not kept, except by a scheduled task, which runs at the hour of the
 * employee who set it.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

final class SomcpClock
{
    /**
     * The time zone of that name, or null when it is none: a browser may send
     * anything, and what this returns goes to the model.
     *
     * @param mixed $name for example Europe/Paris
     */
    public static function zone($name): ?DateTimeZone
    {
        if (!is_string($name) || preg_match('~^[A-Za-z][A-Za-z0-9_+-]{1,31}(?:/[A-Za-z0-9_+-]{1,31}){0,2}$~', $name) !== 1) {
            return null;
        }
        try {
            return new DateTimeZone($name);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * The time zone of a shop.
     */
    public static function ofShop(int $idShop): DateTimeZone
    {
        return self::zone(Configuration::get('PS_TIMEZONE', null, null, $idShop > 0 ? $idShop : null))
            ?? new DateTimeZone(date_default_timezone_get());
    }

    /**
     * The hour it is, in words for a model: on the clock of the one it talks
     * to, and on the shop's when the two differ, since the dates of the shop
     * follow that one.
     *
     * @param string $zone the time zone of the one who writes, empty when unknown
     * @param string $who the employee or the customer
     */
    public static function told(string $zone, int $idShop, string $who): string
    {
        $shop = self::ofShop($idShop);
        $own = self::zone($zone);
        $now = new DateTimeImmutable();
        if ($own === null || $own->getOffset($now) === $shop->getOffset($now)) {
            return 'Now ' . $now->setTimezone($own ?? $shop)->format('l Y-m-d H:i') . ' (' . ($own ?? $shop)->getName() . ').';
        }

        return 'Now ' . $now->setTimezone($own)->format('l Y-m-d H:i') . ' (' . $own->getName() . ') for ' . $who . ': any hour you give is on that clock. '
            . 'The clock of the shop reads ' . $now->setTimezone($shop)->format('l Y-m-d H:i') . ' (' . $shop->getName() . '), and its data and opening hours follow it.';
    }
}

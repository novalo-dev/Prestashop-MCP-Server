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
 * What an e-mail of a child theme must pass before it is kept.
 *
 * An e-mail is sent to customers as it is, with nobody to see it first: a
 * misspelt {order_nam} is printed between its braces, a picture with a relative
 * address does not show, and what follows a < is gone from the plain text. One
 * check, for every tool that writes one, so none accepts what another refuses.
 *
 * The base, the e-mail sent without the child, is the measure: the names it
 * uses are the ones known to be filled, and what it has already, be it a font of
 * another site, is taken as it has it.
 *
 * Nothing is written, and nothing is sent.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpThemeEmail
{
    /** @var array<int, string> The names Mail::send() fills in every e-mail. */
    private const ALWAYS = [
        '{color}', '{guest_tracking_url}', '{history_url}', '{my_account_url}', '{order_slip_url}', '{shop_logo}',
        '{shop_name}', '{shop_url}',
    ];

    /** @var array<int, string> Those of ALWAYS that say nothing in a plain text. */
    private const HTML_ONLY = ['{color}', '{shop_logo}'];

    /** @var array<int, string> The elements a mail program takes out, or warns the customer about. */
    private const REFUSED = ['script', 'iframe', 'object', 'embed', 'base', 'form', 'link'];

    /**
     * Why an e-mail cannot be kept: every problem at once, none when it may be.
     *
     * Each opens with "html: " or "txt: " and, where there is one, its line.
     *
     * @param string $html the whole new .html
     * @param string $txt the whole new .txt
     * @param string $baseHtml the .html sent without the child
     * @param string $baseTxt the .txt sent without the child
     * @param int $idShop the shop whose addresses a picture may have
     *
     * @return array<int, string>
     */
    public static function problems(string $html, string $txt, string $baseHtml, string $baseTxt, int $idShop): array
    {
        // Loaded here rather than at the top: the names between braces, the
        // size and the hosts are the tools', which are loaded after the classes.
        require_once __DIR__ . '/../tools/SomcpToolGetThemeEmail.php';
        require_once __DIR__ . '/../tools/SomcpToolAuditPage.php';

        $ofText = SomcpToolGetThemeEmail::variables($baseTxt);
        $ofBoth = array_merge(SomcpToolGetThemeEmail::variables($baseHtml), $ofText);
        $problems = [];
        foreach (['html' => $html, 'txt' => $txt] as $extension => $text) {
            $found = self::unreadable($text);
            // Nothing below reads a text it cannot.
            if ($found === []) {
                $found = $extension === 'html'
                    ? array_merge(self::unfilled($text, array_merge($ofBoth, self::ALWAYS)), self::htmlProblems($text, $baseHtml, $idShop))
                    : array_merge(self::unfilled($text, array_merge($ofText, array_diff(self::ALWAYS, self::HTML_ONLY))), self::cut($text));
            }
            foreach (array_unique($found) as $problem) {
                $problems[] = $extension . ': ' . $problem;
            }
        }

        return $problems;
    }

    /**
     * Why a file cannot be read at all, empty when it can.
     *
     * @param string $text
     *
     * @return array<int, string>
     */
    private static function unreadable(string $text): array
    {
        if (trim($text) === '') {
            return ['required - an e-mail is always two files'];
        }
        if (strlen($text) > SomcpToolGetThemeEmail::MAX_BYTES) {
            return [SomcpToolGetThemeEmail::MAX_BYTES . ' bytes at most'];
        }

        return mb_check_encoding($text, 'UTF-8') ? [] : ['UTF-8 text only'];
    }

    /**
     * The names between braces nothing fills in this e-mail, each once, at
     * the first line it is on.
     *
     * @param string $text
     * @param array<int, string> $filled
     *
     * @return array<int, string>
     */
    private static function unfilled(string $text, array $filled): array
    {
        $filled = array_values(array_unique($filled));
        sort($filled, SORT_STRING);
        $problems = [];
        foreach (array_diff(SomcpToolGetThemeEmail::variables($text), $filled) as $name) {
            $problems[] = SomcpThemeTemplate::line($text, (int) strpos($text, $name)) . $name
                . ' is not filled in this e-mail and would be sent as it is - those it has: ' . implode(', ', $filled);
        }

        return $problems;
    }

    /**
     * What the HTML may not hold besides what the base has: an element or a
     * handler mail programs take out, something loaded from elsewhere than the
     * shop, and an address that needs a page to start from.
     *
     * @param string $html
     * @param string $baseHtml
     * @param int $idShop
     *
     * @return array<int, string>
     */
    private static function htmlProblems(string $html, string $baseHtml, int $idShop): array
    {
        try {
            $elements = SomcpThemeTemplate::elements($html);
            $ofBase = SomcpThemeTemplate::elements($baseHtml);
        } catch (RangeException $e) {
            return ['too intricate to be checked'];
        }
        $known = [];
        $loaded = [];
        foreach ($ofBase as $element) {
            $known[trim($element['text'])] = true;
            foreach (self::loads($element) as [, $address]) {
                $loaded[$address] = true;
            }
        }
        $hosts = SomcpToolAuditPage::hosts($idShop);

        $problems = [];
        foreach ($elements as $at => $element) {
            if (isset($known[trim($element['text'])])) {
                continue;
            }
            $line = SomcpThemeTemplate::line($html, $at);
            $name = $element['name'];
            $refused = SomcpThemeTemplate::handlers($element);
            if (in_array($name, self::REFUSED, true)) {
                array_unshift($refused, 'a ' . $name . ' element');
            } elseif ($name === 'meta' && isset($element['attributes']['http-equiv'])) {
                array_unshift($refused, 'a meta http-equiv element');
            }
            foreach ($refused as $what) {
                $problems[] = $line . $what . ' does not work in an e-mail';
            }
            if ($refused !== []) {
                // Its addresses go with it: one reason is enough.
                continue;
            }
            foreach (self::loads($element) as [$attribute, $address]) {
                if (isset($loaded[$address]) || self::startsWithName($address)) {
                    continue;
                }
                if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $address) !== 1) {
                    $problems[] = $line . self::relative($attribute);
                } elseif (!in_array(SomcpHttp::authority($address), $hosts, true)) {
                    $problems[] = $line . $attribute . ': only a picture of this shop - somcp_upload_marketing_image puts one there '
                        . 'and answers its address';
                }
            }
            foreach (in_array($name, ['a', 'area'], true) ? ($element['attributes']['href'] ?? []) : [] as $address) {
                $address = trim($address);
                if (!self::startsWithName($address) && preg_match('/^(?:#|[a-z][a-z0-9+.-]*:)/i', $address) !== 1) {
                    $problems[] = $line . self::relative('href');
                }
            }
        }

        return $problems;
    }

    /**
     * What an element loads, as SomcpThemeTemplate::addresses() with the
     * background of a table, which mail programs still draw: each address
     * alone, the width of a srcset left out.
     *
     * @param array{name: string, text: string, content: string, attributes: array<string, array<int, string>>} $element
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private static function loads(array $element): array
    {
        $loads = [];
        foreach (SomcpThemeTemplate::addresses($element, ['background']) as [$attribute, $address]) {
            $address = trim($address);
            if ($attribute === 'srcset') {
                $address = (string) preg_replace('/\s.*$/s', '', $address);
            }
            $loads[] = [$attribute, $address];
        }

        return $loads;
    }

    /**
     * Whether an address starts with a name between braces, as
     * {shop_url}: its value is a whole address of the shop.
     *
     * @param string $address
     *
     * @return bool
     */
    private static function startsWithName(string $address): bool
    {
        return preg_match('/^\{[a-zA-Z0-9_]+\}/', $address) === 1;
    }

    /**
     * The reason of an address that is not whole.
     *
     * @param string $attribute
     *
     * @return string
     */
    private static function relative(string $attribute): string
    {
        return $attribute . ': a whole address, https://...: an e-mail has no page to start from';
    }

    /**
     * What Mail::send() would take out of the plain text: it reads its
     * entities, then takes out what looks like a tag.
     *
     * @param string $txt
     *
     * @return array<int, string>
     */
    private static function cut(string $txt): array
    {
        $read = html_entity_decode($txt, ENT_COMPAT, 'utf-8');
        $sent = strip_tags($read);
        if ($sent === $read) {
            return [];
        }
        // The first byte the two do not share is where it starts.
        $at = strspn($read ^ $sent, "\0");

        return [SomcpThemeTemplate::line($read, $at) . 'what follows a < is taken out when the e-mail is sent - write it without <'];
    }
}

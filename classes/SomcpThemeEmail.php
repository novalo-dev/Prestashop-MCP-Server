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
 * another site, is taken as it has it. A new e-mail for an order status starts
 * from one that something else sends: the names are then those a status fills.
 *
 * The lists drawn inside an e-mail are Smarty templates, drawn while an order
 * is being recorded: one that stops, stops the order. They are checked apart,
 * by listProblems(), which draws them on sample lines first.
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

    /**
     * The names OrderHistory::sendEmail() fills in the e-mail of an order
     * status, beside those of ALWAYS: all a new e-mail of a status may use.
     *
     * @var array<int, string>
     */
    public const STATUS = [
        '{firstname}', '{followup}', '{id_order}', '{lastname}', '{order_name}', '{shipping_number}', '{total_paid}',
    ];

    /** @var array<int, string> Those of ALWAYS that say nothing in a plain text. */
    private const HTML_ONLY = ['{color}', '{shop_logo}'];

    /** @var array<int, string> The elements a mail program takes out, or warns the customer about. */
    private const REFUSED = ['script', 'iframe', 'object', 'embed', 'base', 'form', 'link'];

    /** @var int how many foreach may be inside one another: the files of PrestaShop have two */
    private const MAX_DEPTH = 3;

    /**
     * @var array<string, array<string, array<string, mixed>>> sample lines of each list, by what they stand for. The
     *                                                         keys are those PaymentModule and OrderHistory give a
     *                                                         line, and each value is like no other
     */
    private const SAMPLES = [
        'order_conf_product_list' => [
            'an order with a product without customization' => [
                'id_product' => 7101, 'id_product_attribute' => 7102, 'reference' => 'SAMPLE-REF-A', 'name' => 'Sample mug',
                'price' => '7103.11', 'quantity' => 3, 'customization' => [], 'unit_price' => '7104.12', 'unit_price_full' => '7105.13 each',
            ],
            'an order with a customized product' => [
                'id_product' => 7201, 'id_product_attribute' => 7202, 'reference' => 'SAMPLE-REF-B', 'name' => 'Sample poster',
                'price' => '7203.21', 'quantity' => 4, 'unit_price' => '7204.22', 'unit_price_full' => '7205.23 each',
                'customization' => [['customization_text' => 'Text: for Anna', 'customization_quantity' => 5, 'quantity' => '7206.24']],
            ],
            'an order with a product customized twice' => [
                'id_product' => 7301, 'id_product_attribute' => 7302, 'reference' => 'SAMPLE-REF-C', 'name' => 'Sample cushion',
                'price' => '7303.31', 'quantity' => 13, 'unit_price' => '7304.32', 'unit_price_full' => '7305.33 each',
                'customization' => [
                    ['customization_text' => 'Text: for Paul', 'customization_quantity' => 6, 'quantity' => '7306.34'],
                    ['customization_text' => 'Text: for Lucy', 'customization_quantity' => 7, 'quantity' => '7307.35'],
                ],
            ],
            'an order with a product without reference nor unit price' => [
                'id_product' => 7401, 'id_product_attribute' => 0, 'reference' => '', 'name' => 'Sample frame',
                'price' => '7403.41', 'quantity' => 1, 'customization' => [], 'unit_price' => '', 'unit_price_full' => '',
            ],
        ],
        'order_conf_cart_rules' => [
            'an order with a discount' => ['voucher_name' => 'Sample welcome', 'voucher_reduction' => '-7501.51'],
            'an order with another discount' => ['voucher_name' => 'Sample summer', 'voucher_reduction' => '-7601.61'],
        ],
        'download_product_virtual_products' => [
            'a download with a limit' => [
                'text' => 'Sample guide', 'url' => 'https://example.com/sample-guide', 'complementary_text' => 'expires on 7701-07-17',
            ],
            'a download without limit' => ['text' => 'Sample song', 'url' => 'https://example.com/sample-song', 'complementary_text' => ''],
        ],
    ];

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
     * @param array<int, string> $filled the names filled beside those of the base
     * @param bool $baseFills false when what sends the e-mail is not what sends the base, whose names then say nothing
     *
     * @return array<int, string>
     */
    public static function problems(string $html, string $txt, string $baseHtml, string $baseTxt, int $idShop, array $filled = [], bool $baseFills = true): array
    {
        // Loaded here rather than at the top: the names between braces, the
        // size and the hosts are the tools', which are loaded after the classes.
        require_once __DIR__ . '/../tools/SomcpToolGetThemeEmail.php';
        require_once __DIR__ . '/../tools/SomcpToolAuditPage.php';

        $ofText = array_merge($filled, $baseFills ? SomcpToolGetThemeEmail::variables($baseTxt) : []);
        $ofBoth = array_merge($ofText, $baseFills ? SomcpToolGetThemeEmail::variables($baseHtml) : []);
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
     * Why a list drawn inside an e-mail cannot be kept: every problem at once,
     * each with "html: " or "txt: " in front as problems() writes them.
     *
     * It must compile, use what the file of the shop uses where a value could
     * do harm, and draw every sample line without a warning of PHP.
     *
     * @param string $name one of SomcpToolListThemeEmails::PARTS
     * @param string $html the whole new .tpl
     * @param string $txt the whole new .txt
     * @param string $baseHtml the .tpl sent without the child
     * @param string $baseTxt the .txt sent without the child
     * @param int $idShop the shop whose addresses a picture may have
     *
     * @return array<int, string>
     */
    public static function listProblems(string $name, string $html, string $txt, string $baseHtml, string $baseTxt, int $idShop): array
    {
        // As problems(): the tools are loaded after the classes.
        require_once __DIR__ . '/../tools/SomcpToolGetThemeEmail.php';
        require_once __DIR__ . '/../tools/SomcpToolAuditPage.php';

        $problems = [];
        foreach (['html' => [$html, $baseHtml], 'txt' => [$txt, $baseTxt]] as $extension => [$text, $base]) {
            $found = self::unreadable($text);
            if ($found === []) {
                $found = array_merge(
                    SomcpThemeTemplate::listCompiled($text),
                    self::listTagProblems($text, $base),
                    $extension === 'html' ? self::htmlProblems($text, $base, $idShop, true) : []
                );
                // Only what nothing is said of is drawn.
                if ($found === []) {
                    $found = self::drawn($name, $text);
                }
            }
            foreach (array_unique($found) as $problem) {
                $problems[] = $extension . ': ' . $problem;
            }
        }

        return $problems;
    }

    /**
     * What a list reads of its lines, sorted: the keys whose value changes
     * what is drawn of the sample lines. Null when it does not draw.
     *
     * Read from what is drawn rather than from the text: a key named in a
     * comment, or in a condition that never holds, gives the customer nothing.
     *
     * @param string $name one of SomcpToolListThemeEmails::PARTS
     * @param string $text
     *
     * @return array<int, string>|null
     */
    public static function listVariables(string $name, string $text): ?array
    {
        $lines = array_values(self::SAMPLES[$name] ?? []);
        if ($lines === [] || self::unreadable($text) !== [] || self::tooDeep($text) || SomcpThemeTemplate::listCompiled($text) !== []) {
            return null;
        }
        $keys = [];
        foreach ($lines as $line) {
            $keys += $line;
            foreach ($line['customization'] ?? [] as $customization) {
                $keys += $customization;
            }
        }
        $names = array_map('strval', array_keys($keys));
        sort($names, SORT_STRING);
        try {
            $drawn = SomcpThemeTemplate::drawList($text, $lines);

            return array_values(array_filter($names, static function (string $key) use ($text, $lines, $drawn): bool {
                return SomcpThemeTemplate::drawList($text, self::without($lines, $key)) !== $drawn;
            }));
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Sample lines with another value under one key, wherever it is.
     *
     * @param array<int, array<string, mixed>> $lines
     * @param string $key
     *
     * @return array<int, array<string, mixed>>
     */
    private static function without(array $lines, string $key): array
    {
        foreach ($lines as $i => $line) {
            foreach ($line as $name => $value) {
                if (is_array($value)) {
                    $lines[$i][$name] = $name === $key ? [] : self::without($value, $key);
                } elseif ($name === $key) {
                    $lines[$i][$name] = is_int($value) ? $value + 90000 : 'zz other ' . $i;
                }
            }
        }

        return $lines;
    }

    /**
     * What a list may only write as the file of the shop does, the spaces
     * around what a tag says apart: a hook, and a value printed without
     * escaping. A call on an object is never taken, its lines hold none.
     *
     * @param string $text
     * @param string $base
     *
     * @return array<int, string>
     */
    private static function listTagProblems(string $text, string $base): array
    {
        $problems = [];
        $php = strpos($text, '<?');
        if ($php !== false) {
            $problems[] = SomcpThemeTemplate::line($text, $php) . 'no <? in a list of an e-mail';
        }
        try {
            $tags = SomcpThemeTemplate::tags($text);
            $known = array_flip(array_map([SomcpThemeTemplate::class, 'inside'], SomcpThemeTemplate::tags($base)));
            if (self::tooDeep($text)) {
                $problems[] = 'more than ' . self::MAX_DEPTH . ' {foreach} inside one another';
            }
        } catch (RangeException $e) {
            return ['too intricate to be checked'];
        }
        foreach ($tags as $at => $tag) {
            if (isset($known[SomcpThemeTemplate::inside($tag)])) {
                continue;
            }
            $line = SomcpThemeTemplate::line($text, $at);
            if (preg_match('/^\{hook\b/', $tag) === 1) {
                $problems[] = $line . '{hook} is only taken as the file of the shop writes it';
            }
            if (preg_match('/\bnofilter\b/i', $tag) === 1) {
                $problems[] = $line . 'nofilter is only taken as the file of the shop writes it';
            }
            if (strpos($tag, '->') !== false) {
                $problems[] = $line . 'a call on an object (->) is not used in a list of an e-mail';
            }
        }

        return $problems;
    }

    /**
     * Whether a text has more {foreach} inside one another than MAX_DEPTH:
     * each goes over every line again, so a few more never end.
     *
     * @param string $text
     *
     * @return bool
     */
    private static function tooDeep(string $text): bool
    {
        preg_match_all('/\{(\/?)foreach\b/', $text, $found);
        $depth = 0;
        foreach ($found[1] as $closing) {
            $depth += $closing === '' ? 1 : -1;
            if ($depth > self::MAX_DEPTH) {
                return true;
            }
        }

        return false;
    }

    /**
     * What happens when a list is drawn on its sample lines, one at a time,
     * so the reason names the order it stops on, then all together.
     *
     * @param string $name one of SomcpToolListThemeEmails::PARTS
     * @param string $text
     *
     * @return array<int, string>
     */
    private static function drawn(string $name, string $text): array
    {
        $samples = self::SAMPLES[$name];
        $orders = array_map(static function (array $line): array {
            return [$line];
        }, $samples) + ['an order with several of them' => array_values($samples)];
        foreach ($orders as $order => $lines) {
            try {
                $drawn = SomcpThemeTemplate::drawList($text, $lines);
            } catch (Throwable $e) {
                $reason = $e->getMessage();
                // A key the line has not is written somewhere: its line helps.
                $at = preg_match('/^Undefined array key "(\w+)"/', $reason, $key) === 1 ? strpos($text, $key[1]) : false;

                return [($at === false ? '' : SomcpThemeTemplate::line($text, $at)) . 'it stops on ' . $order . ' - '
                    . SomcpThemeTemplate::short(str_replace(_PS_ROOT_DIR_, '', $reason))];
            }
            if (trim($drawn) === '') {
                return ['it draws nothing for ' . $order];
            }
        }

        return [];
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
     * @param bool $list whether it is a list, where {$product.url} is a value too
     *
     * @return array<int, string>
     */
    private static function htmlProblems(string $html, string $baseHtml, int $idShop, bool $list = false): array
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
                if (isset($loaded[$address]) || self::startsWithName($address, $list)) {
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
                if (!self::startsWithName($address, $list) && preg_match('/^(?:#|[a-z][a-z0-9+.-]*:)/i', $address) !== 1) {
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
     * @param bool $list whether it is in a list, where a value printed, as
     *                   {$product.url}, counts as one. An assignment prints nothing
     *
     * @return bool
     */
    private static function startsWithName(string $address, bool $list): bool
    {
        return preg_match('/^\{[a-zA-Z0-9_]+\}/', $address) === 1
            || ($list && preg_match('/^\{\$[^{}=]+\}/', $address) === 1);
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

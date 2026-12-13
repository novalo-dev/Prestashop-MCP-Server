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
 * somcp_get_ai_referrals - the visits the AI assistants sent to the shop.
 *
 * The merchant can already check that the assistants may read the shop and
 * that the products are complete, never whether it brings anyone. Stats >
 * Visitors origin (statsorigin) is not on the test shops nor on many others,
 * so the visits are counted from the core table it reads itself:
 * connections_source, which statsdata fills on every page a visitor opens,
 * with no setting of its own. The orders are linked to those visits the way
 * the order page links them (ConnectionsSource::getOrderSources()): the order's
 * customer, his guests, their connections.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGetAiReferrals
{
    /** @var array<int, string> */
    private const FIELDS = ['date_from', 'date_to', 'compare_previous'];

    /**
     * The assistants, in the order of the answer, each with the hosts its
     * links come from. The one list: the referrer and utm_source are both
     * matched against it.
     *
     * @var array<int, array{name: string, hosts: array<int, string>}>
     */
    private const ASSISTANTS = [
        ['name' => 'ChatGPT', 'hosts' => ['chatgpt.com', 'chat.openai.com']],
        ['name' => 'Perplexity', 'hosts' => ['perplexity.ai', 'www.perplexity.ai']],
        ['name' => 'Claude', 'hosts' => ['claude.ai']],
        ['name' => 'Gemini', 'hosts' => ['gemini.google.com']],
        ['name' => 'Copilot', 'hosts' => ['copilot.microsoft.com']],
        ['name' => 'Mistral', 'hosts' => ['chat.mistral.ai']],
    ];

    /** @var int Landing pages and orders listed per assistant. */
    private const TOP = 10;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_ai_referrals',
            Somcp::t('Count the visits sent by AI assistants'),
            'Counts the visits AI assistants sent over a period, from the visits statsdata records: referrer host '
                . 'or utm_source, the module\'s own pages left out. Per assistant: visits, percent, by_match, '
                . 'landing_pages, and the orders of the period whose customer came from it before ordering, even '
                . 'when that visit is older than date_from (id_order for somcp_get_order). A '
                . 'visit is a click: an assistant reading a page leaves none, so never present these as every '
                . 'reading of the shop. recording false: nothing is counted. Read only. Crawler access: '
                . 'somcp_check_ai_crawler_access.',
            [
                'type' => 'object',
                'properties' => [
                    'date_from' => [
                        'type' => 'string',
                        'description' => 'First day of the period, YYYY-MM-DD, that day included, in the shop\'s time zone.',
                    ],
                    'date_to' => [
                        'type' => 'string',
                        'description' => 'Last day of the period, YYYY-MM-DD, that day included. Not before date_from.',
                    ],
                    'compare_previous' => [
                        'type' => 'boolean',
                        'description' => 'Also return, in previous, the same figures for the period of the same length that ends the day before date_from.',
                    ],
                ],
                'required' => ['date_from', 'date_to'],
                'additionalProperties' => false,
            ],
            [SomcpScope::STATS_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminStats')
        ))->onModule(SomcpNativeModules::STATSDATA);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        // The period is taken as somcp_get_sales_summary takes it, with the
        // same words, so the two tools are called the same way; every mistake
        // is named in one answer.
        $problems = SomcpTool::unknownFields($arguments, self::FIELDS);
        $dateFrom = SomcpTool::day($arguments['date_from'] ?? null);
        if ($dateFrom === null) {
            $problems[] = 'date_from: a date, YYYY-MM-DD';
        }
        $dateTo = SomcpTool::day($arguments['date_to'] ?? null);
        if ($dateTo === null) {
            $problems[] = 'date_to: a date, YYYY-MM-DD';
        } elseif ($dateFrom !== null && $dateTo < $dateFrom) {
            $problems[] = 'date_to: a date not before date_from';
        }
        $compare = $arguments['compare_previous'] ?? null;
        if ($compare !== null && !is_bool($compare)) {
            $problems[] = 'compare_previous: true or false';
        }
        if ($problems !== [] || $dateFrom === null || $dateTo === null) {
            return SomcpTool::refused('read', $problems);
        }

        // The shop comes from the token, never from the caller.
        $idShop = Somcp::currentShopId();
        $recording = SomcpStats::statsdataActive();

        $answer = self::period($dateFrom, $dateTo, $idShop, $recording);
        if ($compare === true) {
            [$previousFrom, $previousTo] = SomcpStats::previousPeriod($dateFrom, $dateTo);
            $answer['previous'] = self::period($previousFrom, $previousTo, $idShop, $recording);
        }
        if (!$recording) {
            // A zero would read as "no assistant sent anyone", when nothing
            // is being counted at all.
            $answer['note'] = 'Nothing is recorded while Data mining for statistics (statsdata) is uninstalled or '
                . 'disabled in Modules > Module Manager: every figure is 0 because no visit is counted, not because '
                . 'no assistant sent anyone. Turning it on counts the visits from then on, not the past ones.';
        }

        return SomcpTool::json($answer);
    }

    /**
     * The figures of one period.
     *
     * @param string $dateFrom YYYY-MM-DD, already checked
     * @param string $dateTo YYYY-MM-DD, already checked
     * @param int $idShop
     * @param bool $recording whether statsdata records visits
     *
     * @return array<string, mixed>
     */
    private static function period(string $dateFrom, string $dateTo, int $idShop, bool $recording): array
    {
        $assistants = [];
        foreach (self::ASSISTANTS as $assistant) {
            $assistants[$assistant['name']] = [
                'name' => $assistant['name'],
                'visits' => 0,
                'percent' => 0,
                'by_match' => ['referrer' => 0, 'utm_source' => 0],
                'landing_pages' => [],
                'orders_count' => 0,
                'orders' => [],
            ];
        }
        $answer = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'recording' => $recording, 'total_visits' => 0];
        if (!$recording) {
            return $answer + ['assistants' => array_values($assistants)];
        }

        $db = Db::getInstance();
        // Whole days, as the sales summary reads them.
        $where = 'c.`id_shop` = ' . (int) $idShop . " AND cs.`date_add` BETWEEN '" . pSQL($dateFrom)
            . " 00:00:00' AND '" . pSQL($dateTo) . " 23:59:59'";
        $from = ' FROM `' . _DB_PREFIX_ . 'connections_source` cs
             INNER JOIN `' . _DB_PREFIX_ . 'connections` c ON c.`id_connections` = cs.`id_connections`
             WHERE ' . $where;

        $total = (int) $db->getValue('SELECT COUNT(*)' . $from);
        $answer['total_visits'] = $total;

        $rows = $db->executeS(
            'SELECT cs.`http_referer`, cs.`request_uri`' . $from . ' AND ' . self::prefilter()
        );

        $pages = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $uri = (string) $row['request_uri'];
            if (self::isModulePage($uri)) {
                continue;
            }
            $name = self::assistantOf((string) $row['http_referer'], $uri);
            if ($name === null) {
                continue;
            }
            ++$assistants[$name[0]]['visits'];
            ++$assistants[$name[0]]['by_match'][$name[1]];
            $path = self::landingPath($uri);
            $pages[$name[0]][$path] = ($pages[$name[0]][$path] ?? 0) + 1;
        }

        $firstVisit = self::firstVisits($dateFrom, $dateTo, $idShop);

        foreach ($assistants as $name => $assistant) {
            if ($total > 0) {
                $assistants[$name]['percent'] = round($assistant['visits'] * 100 / $total, 2);
            }
            $landing = $pages[$name] ?? [];
            uksort($landing, static function (string $a, string $b) use ($landing): int {
                return [$landing[$b], $a] <=> [$landing[$a], $b];
            });
            foreach (array_slice($landing, 0, self::TOP, true) as $path => $visits) {
                $assistants[$name]['landing_pages'][] = ['path' => (string) $path, 'visits' => $visits];
            }
            $orders = self::orders($firstVisit[$name] ?? [], $dateFrom, $dateTo, $idShop);
            $assistants[$name]['orders_count'] = count($orders);
            $assistants[$name]['orders'] = array_slice($orders, 0, self::TOP);
        }

        return $answer + ['assistants' => array_values($assistants)];
    }

    /**
     * The rows of connections_source that can belong to an assistant: the
     * table holds every page every visitor opened, so only these are fetched,
     * then matched exactly by assistantOf(). One condition for the visits
     * counted and for the visits that bring an order.
     *
     * @return string
     */
    private static function prefilter(): string
    {
        $like = ["cs.`request_uri` LIKE '%utm\\_source=%'"];
        foreach (self::ASSISTANTS as $assistant) {
            foreach ($assistant['hosts'] as $host) {
                $like[] = "cs.`http_referer` LIKE '%" . pSQL(addcslashes($host, '%_')) . "%'";
            }
        }

        return '(' . implode(' OR ', $like) . ')';
    }

    /**
     * The earliest visit from each assistant of every guest whose customer
     * ordered in the period, by assistant then guest. A visit made before
     * date_from still brought an order placed in the period, so these are
     * read with no lower date - but only for the guests of those customers,
     * never the whole table.
     *
     * @param string $dateFrom
     * @param string $dateTo
     * @param int $idShop
     *
     * @return array<string, array<int, string>>
     */
    private static function firstVisits(string $dateFrom, string $dateTo, int $idShop): array
    {
        $db = Db::getInstance();
        $guests = $db->executeS(
            'SELECT DISTINCT g.`id_guest`
             FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'guest` g ON g.`id_customer` = o.`id_customer`
             WHERE o.`id_shop` = ' . (int) $idShop . " AND o.`id_customer` > 0
                AND o.`date_add` BETWEEN '" . pSQL($dateFrom) . " 00:00:00' AND '" . pSQL($dateTo) . " 23:59:59'"
        );
        $ids = array_map(static function (array $row): int {
            return (int) $row['id_guest'];
        }, is_array($guests) ? $guests : []);
        if ($ids === []) {
            return [];
        }
        // Up to the end of the period: a later visit cannot come before an
        // order of the period, and orders() keeps only the earlier ones.
        $rows = $db->executeS(
            'SELECT cs.`http_referer`, cs.`request_uri`, cs.`date_add`, c.`id_guest`
             FROM `' . _DB_PREFIX_ . 'connections_source` cs
             INNER JOIN `' . _DB_PREFIX_ . 'connections` c ON c.`id_connections` = cs.`id_connections`
             WHERE c.`id_shop` = ' . (int) $idShop . '
                AND c.`id_guest` IN (' . implode(',', $ids) . ")
                AND cs.`date_add` <= '" . pSQL($dateTo) . " 23:59:59'
                AND " . self::prefilter()
        );

        $firstVisit = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $uri = (string) $row['request_uri'];
            if (self::isModulePage($uri)) {
                continue;
            }
            $name = self::assistantOf((string) $row['http_referer'], $uri);
            if ($name === null) {
                continue;
            }
            $idGuest = (int) $row['id_guest'];
            $date = (string) $row['date_add'];
            if (!isset($firstVisit[$name[0]][$idGuest]) || $date < $firstVisit[$name[0]][$idGuest]) {
                $firstVisit[$name[0]][$idGuest] = $date;
            }
        }

        return $firstVisit;
    }

    /**
     * The orders of the period whose customer came from an assistant before,
     * through the link of ConnectionsSource::getOrderSources(): the order's
     * customer, the guests of that customer, their visits.
     *
     * @param array<int, string> $firstVisit earliest visit date, by guest
     * @param string $dateFrom
     * @param string $dateTo
     * @param int $idShop
     *
     * @return array<int, array{id_order: int, reference: string, date_add: string}> the most recent first
     */
    private static function orders(array $firstVisit, string $dateFrom, string $dateTo, int $idShop): array
    {
        if ($firstVisit === []) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`date_add`, g.`id_guest`
             FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'guest` g ON g.`id_customer` = o.`id_customer`
             WHERE o.`id_shop` = ' . (int) $idShop . "
                AND o.`date_add` BETWEEN '" . pSQL($dateFrom) . " 00:00:00' AND '" . pSQL($dateTo) . " 23:59:59'
                AND g.`id_guest` IN (" . implode(',', array_map('intval', array_keys($firstVisit))) . ')'
        );

        $orders = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $idOrder = (int) $row['id_order'];
            $date = (string) $row['date_add'];
            // One order counted once, however many guests of its customer came.
            if (isset($orders[$idOrder]) || $firstVisit[(int) $row['id_guest']] >= $date) {
                continue;
            }
            $orders[$idOrder] = ['id_order' => $idOrder, 'reference' => (string) $row['reference'], 'date_add' => $date];
        }
        usort($orders, static function (array $a, array $b): int {
            return [$b['date_add'], $b['id_order']] <=> [$a['date_add'], $a['id_order']];
        });

        // Sorted on the stored value, given out in ISO 8601 as every other
        // date and time of the tools.
        return array_map(static function (array $order): array {
            $order['date_add'] = (string) SomcpTool::isoDate($order['date_add']);

            return $order;
        }, $orders);
    }

    /**
     * The assistant a visit came from and how it was recognised, or null.
     *
     * The host of the referrer is compared whole, never searched for inside
     * the address, so a page of another site that names an assistant in its
     * path is not counted. utm_source catches the links ChatGPT tags, which
     * often arrive with no referrer at all; a visit that matches both counts
     * once, as a referrer.
     *
     * @param string $referer http_referer as recorded
     * @param string $uri request_uri as recorded: host and path, no scheme
     *
     * @return array{0: string, 1: string}|null the name and referrer or utm_source
     */
    private static function assistantOf(string $referer, string $uri): ?array
    {
        $host = parse_url($referer, PHP_URL_HOST);
        // The core writes a host with its trailing dot when the browser sent
        // one; parse_url() already leaves the port out.
        $host = is_string($host) ? rtrim(Tools::strtolower($host), '.') : '';
        $query = parse_url('http://' . $uri, PHP_URL_QUERY);
        $source = '';
        if (is_string($query)) {
            parse_str($query, $values);
            $source = is_string($values['utm_source'] ?? null) ? rtrim(Tools::strtolower(trim($values['utm_source'])), '.') : '';
        }
        foreach (self::ASSISTANTS as $assistant) {
            if ($host !== '' && in_array($host, $assistant['hosts'], true)) {
                return [$assistant['name'], 'referrer'];
            }
        }
        foreach (self::ASSISTANTS as $assistant) {
            if ($source !== '' && in_array($source, $assistant['hosts'], true)) {
                return [$assistant['name'], 'utm_source'];
            }
        }

        return null;
    }

    /**
     * Whether a landing is one of the module's own front pages: the merchant
     * connecting an assistant to the shop, not a visitor sent by it. Both URL
     * forms of a module page, friendly or not.
     */
    private static function isModulePage(string $uri): bool
    {
        $parts = parse_url('http://' . $uri);
        $path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';
        if (preg_match('#/module/somcp(/|$)#i', $path)) {
            return true;
        }
        parse_str(is_array($parts) ? (string) ($parts['query'] ?? '') : '', $values);

        return ($values['fc'] ?? null) === 'module' && ($values['module'] ?? null) === 'somcp';
    }

    /**
     * The path a visit landed on, without its host and query string.
     */
    private static function landingPath(string $uri): string
    {
        $path = parse_url('http://' . $uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }
}

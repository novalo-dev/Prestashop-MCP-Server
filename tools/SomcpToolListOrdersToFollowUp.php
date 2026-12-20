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
 * somcp_list_orders_to_follow_up - the customers to come back to some days
 * after their order was delivered, to ask for a review or to propose what goes
 * with what they bought: one line each, with the key of the message to send.
 *
 * No screen of PrestaShop gives it: Orders > Orders has no column for the day
 * of the delivery. Who may receive a message, the language he reads and what
 * was already sent are the rules of the send (SomcpMailing). It reads, and
 * contacts nobody.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListOrdersToFollowUp
{
    /** @var int what one batch of writes takes, so a page is a batch */
    private const DEFAULT_LIMIT = 30;

    /** @var int Most a single call will return. */
    private const MAX_LIMIT = 100;

    /** @var string what the message is for, unless the call says otherwise */
    private const DEFAULT_KIND = 'review_request';

    /** @var int the longest kind, which leaves room for the number in an event key */
    private const KIND_MAX = 64;

    /** @var array<string, int> how long ago the order was delivered, unless the call says otherwise */
    private const DEFAULT_DAYS = ['days_min' => 7, 'days_max' => 30];

    /** @var int the oldest delivery worth a message, in days */
    private const DAYS_LIMIT = 365;

    /** @var array<int, string> every field of the call */
    private const FIELDS = ['kind', 'status_id', 'days_min', 'days_max', 'to_review', 'language', 'limit', 'offset'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_orders_to_follow_up',
            Somcp::t('List the orders to follow up after delivery'),
            'Lists who to write to some days after a delivery, to ask for a review or propose what goes with the order: '
                . 'one line per customer who ticked Newsletter, his latest delivered order, with the event_key for '
                . 'somcp_send_marketing_email. Once it is sent he leaves the list, so read it again from the start '
                . 'after a batch, without offset. An order never set to delivered is not here: give status_id for a '
                . 'shop that stops at shipped. Not for the orders of the shop (somcp_search_orders) nor for customers '
                . 'by what they bought (somcp_list_marketing_recipients).',
            [
                'type' => 'object',
                'properties' => [
                    'kind' => [
                        'type' => 'string',
                        'description' => 'What the message is for, the part of event_key before the colon: review_request '
                            . 'by default. Another message about the same orders takes another one, as cross_sell.',
                    ],
                    'status_id' => [
                        'type' => 'integer',
                        'description' => 'The status the order reached (somcp_list_order_statuses), the delivered one of the shop by default.',
                    ],
                    'days_min' => [
                        'type' => 'integer',
                        'description' => 'Reached it at least this many whole days ago, 7 by default, 0 to 365.',
                    ],
                    'days_max' => [
                        'type' => 'integer',
                        'description' => 'Reached it at most this many whole days ago, 30 by default, 0 to 365.',
                    ],
                    'to_review' => [
                        'type' => 'boolean',
                        'description' => 'true: only the orders with a product still on sale that the customer has not '
                            . 'reviewed. Needs the module productcomments.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code: only the customers who read this language, the one the send asks for.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many orders to return, 30 by default (what one batch of sends takes) and 100 at most.',
                    ],
                    'offset' => ['type' => 'integer', 'description' => 'How many to skip, to read the next page before anything is sent.'],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_READ],
            [self::class, 'handle'],
            // Orders and what is in them: the page a merchant reads them on.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminOrders')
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
        // null is a value left out, whichever it is.
        $arguments = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });
        $idShop = Somcp::currentShopId();
        $errors = SomcpTool::unknownFields($arguments, self::FIELDS);
        [$limit, $offset] = SomcpTool::page($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT, $errors);

        $kind = $arguments['kind'] ?? self::DEFAULT_KIND;
        if (!is_string($kind) || strlen($kind) > self::KIND_MAX || preg_match('/^[a-z0-9_-]+$/D', $kind) !== 1) {
            $errors[] = 'kind: lower-case letters, digits, _ and - only, ' . self::KIND_MAX . ' characters at most';
            $kind = self::DEFAULT_KIND;
        }
        $idStatus = self::status($arguments, $idShop, $errors);
        // Checked with the defaults in: days_min 40 alone would otherwise
        // give a period that ends before it starts, and an empty list.
        $days = array_intersect_key($arguments, self::DEFAULT_DAYS) + self::DEFAULT_DAYS;
        SomcpToolListCartRules::checkWholeRange($days, 'days_min', 'days_max', 0, $errors);
        foreach (array_keys(self::DEFAULT_DAYS) as $field) {
            if (is_int($days[$field]) && $days[$field] > self::DAYS_LIMIT) {
                $errors[] = $field . ': ' . self::DAYS_LIMIT . ' at most';
            }
        }
        $reviews = SomcpNativeModules::usable(SomcpNativeModules::PRODUCTCOMMENTS) && Module::isEnabled(SomcpNativeModules::PRODUCTCOMMENTS);
        $where = [];
        if (array_key_exists('to_review', $arguments)) {
            if (!is_bool($arguments['to_review'])) {
                $errors[] = 'to_review: true or false';
            } elseif ($arguments['to_review'] && !$reviews) {
                $errors[] = 'to_review: the module productcomments, which keeps the reviews, is not active on this shop';
            } elseif ($arguments['to_review']) {
                $where[] = self::toReviewSql($idShop);
            }
        }
        if (array_key_exists('language', $arguments) && $arguments['language'] !== '') {
            $language = SomcpTool::readLanguage($arguments, $idShop);
            if ($language === null) {
                $errors[] = SomcpTool::languageProblem($idShop);
            } else {
                $where[] = SomcpMailing::languageSql($idShop) . ' = ' . (int) $language[0];
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }

        $where[] = SomcpMailing::audience($idShop);
        $where[] = SomcpMailing::notSentAboutSql($idShop, $kind, 'o.`id_order`');
        // Whole days on PHP's clock, the one the statuses are dated with: 30
        // days ago lasts until the 31st is complete.
        $where[] = 'f.`reached` <= \'' . pSQL(date('Y-m-d H:i:s', (int) strtotime('-' . (int) $days['days_min'] . ' days'))) . '\'';
        $where[] = 'f.`reached` > \'' . pSQL(date('Y-m-d H:i:s', (int) strtotime('-' . ((int) $days['days_max'] + 1) . ' days'))) . '\'';
        $from = ' FROM ' . self::latestSql($idStatus, $idShop) . ' f'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = f.`id_customer`'
            . ' WHERE ' . implode(' AND ', $where);

        $db = Db::getInstance();
        $languages = SomcpTool::activeLanguages($idShop);
        $reads = SomcpMailing::languageSql($idShop) . ' AS `reads`';
        // Over all the matches, whatever the page: one message to write per
        // language, and their sum is the total.
        $counts = $db->executeS(
            'SELECT ' . $reads . ', COUNT(*) AS `customers`' . $from . ' GROUP BY `reads` ORDER BY `customers` DESC, `reads` ASC'
        ) ?: [];
        $byLanguage = [];
        foreach ($counts as $row) {
            $byLanguage[SomcpToolListMarketingRecipients::iso((int) $row['reads'], $languages)] = (int) $row['customers'];
        }
        $rows = $db->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`total_paid_tax_incl`, f.`reached`, c.`id_customer`, c.`firstname`, c.`lastname`, ' . $reads . ','
            . ' (SELECT cu.`iso_code` FROM `' . _DB_PREFIX_ . 'currency` cu WHERE cu.`id_currency` = o.`id_currency`) AS `currency`,'
            . ' EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'order_return` r WHERE r.`id_order` = o.`id_order`) AS `has_return`'
            . $from
            // What is about to leave the period first.
            . ' ORDER BY f.`reached` ASC, o.`id_order` ASC LIMIT ' . $offset . ', ' . $limit
        ) ?: [];
        $products = self::products($rows, $idShop, $reviews);

        $orders = [];
        foreach ($rows as $row) {
            $idOrder = (int) $row['id_order'];
            $orders[] = [
                'id_order' => $idOrder,
                'reference' => (string) $row['reference'],
                'event_key' => $kind . ':' . $idOrder,
                'id_customer' => (int) $row['id_customer'],
                // The name only, as the other lists of this section.
                'customer_name' => trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
                'language' => SomcpToolListMarketingRecipients::iso((int) $row['reads'], $languages),
                'status_date' => SomcpTool::isoDate($row['reached']),
                'total_paid_tax_incl' => round((float) $row['total_paid_tax_incl'], 2),
                'currency' => (string) $row['currency'],
                'has_return' => (bool) $row['has_return'],
                'products' => $products[$idOrder] ?? [],
            ];
        }

        return SomcpTool::json([
            'orders' => $orders,
            'returned' => count($orders),
            'total_count' => array_sum($byLanguage),
            'offset' => $offset,
            // A map, even when empty: an empty list would say another shape.
            'by_language' => (object) $byLanguage,
            'status_id' => $idStatus,
            'days_min' => (int) $days['days_min'],
            'days_max' => (int) $days['days_max'],
            'left_this_hour' => max(0, SomcpMailing::hourlyCap($idShop) - SomcpMailing::sentLastHour($idShop)),
        ]);
    }

    /**
     * The status the orders are to have reached: the one given, or the one
     * this shop calls delivered. Read from the configuration, never from its
     * name, which the merchant may change.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return int
     */
    private static function status(array $arguments, int $idShop, array &$errors): int
    {
        if (!array_key_exists('status_id', $arguments)) {
            $delivered = (int) Configuration::get('PS_OS_DELIVERED', null, null, $idShop);
            if ($delivered <= 0) {
                $errors[] = 'status_id: required - this shop has no status for a delivered order';
            }

            return $delivered;
        }
        $given = SomcpTool::id($arguments, 'status_id');
        if ($given === 0) {
            $errors[] = SomcpTool::notAnIdentifier('status_id');
        } elseif (SomcpToolDeleteOrderStatus::locate($given) === null) {
            $errors[] = SomcpTool::notFound('status_id', 'order status', $given, 'somcp_list_order_statuses');
        }

        return $given;
    }

    /**
     * The latest order of each customer to have reached a status, as a
     * subquery of id_customer, id_order and reached, the first day it did.
     *
     * Chosen before any filter: a customer with three deliveries in a month
     * gets one message, and once his latest order is served he does not come
     * back with an older one. An order canceled or refunded since is not
     * valid any more, so it is left out by itself.
     *
     * @param int $idStatus
     * @param int $idShop
     *
     * @return string
     */
    private static function latestSql(int $idStatus, int $idShop): string
    {
        // The order is read behind its date (19 characters): the maximum of
        // the two together is the latest one, the last placed on a tie.
        $latest = 'MAX(CONCAT(h.`reached`, LPAD(ho.`id_order`, 11, \'0\')))';

        return '(SELECT ho.`id_customer`, CAST(SUBSTRING(' . $latest . ', 20) AS UNSIGNED) AS `id_order`,'
            . ' CAST(SUBSTRING(' . $latest . ', 1, 19) AS DATETIME) AS `reached`'
            . ' FROM `' . _DB_PREFIX_ . 'orders` ho INNER JOIN ('
            . 'SELECT oh.`id_order`, MIN(oh.`date_add`) AS `reached` FROM `' . _DB_PREFIX_ . 'order_history` oh'
            . ' WHERE oh.`id_order_state` = ' . (int) $idStatus . ' GROUP BY oh.`id_order`'
            . ') h ON h.`id_order` = ho.`id_order`'
            . ' WHERE ho.`id_shop` = ' . (int) $idShop . ' AND ho.`valid` = 1 GROUP BY ho.`id_customer`)';
    }

    /**
     * The orders o with a product the customer c has not reviewed, among those
     * the shop still shows: nobody can review a page that is gone.
     *
     * A review counts whatever became of it, waiting for the merchant or
     * taken down: the customer wrote one and is not asked again.
     *
     * @param int $idShop
     *
     * @return string
     */
    private static function toReviewSql(int $idShop): string
    {
        return 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'order_detail` od'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = od.`product_id`'
            . ' AND ps.`id_shop` = ' . (int) $idShop . ' AND ps.`active` = 1'
            . ' WHERE od.`id_order` = o.`id_order` AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_comment` pc'
            . ' WHERE pc.`id_product` = od.`product_id` AND pc.`id_customer` = c.`id_customer`))';
    }

    /**
     * What each order of the page holds, one line per product whatever its
     * combinations, in the order of the order.
     *
     * @param array<int, array<string, mixed>> $rows the orders, with id_order, id_customer and reads
     * @param int $idShop
     * @param bool $reviews whether the shop keeps reviews
     *
     * @return array<int, array<int, array{id_product: int, name: string, url: string|null, reviewed: bool|null}>> by id_order
     */
    private static function products(array $rows, int $idShop, bool $reviews): array
    {
        if ($rows === []) {
            return [];
        }
        $orders = array_column($rows, null, 'id_order');
        $db = Db::getInstance();
        $written = [];
        if ($reviews) {
            $comments = $db->executeS(
                'SELECT DISTINCT `id_customer`, `id_product` FROM `' . _DB_PREFIX_ . 'product_comment`'
                . ' WHERE `id_customer` IN (' . implode(', ', array_map('intval', array_column($rows, 'id_customer'))) . ')'
            ) ?: [];
            foreach ($comments as $review) {
                $written[(int) $review['id_customer']][(int) $review['id_product']] = true;
            }
        }
        $lines = $db->executeS(
            'SELECT `id_order`, `product_id`, `product_name` FROM `' . _DB_PREFIX_ . 'order_detail`'
            . ' WHERE `id_order` IN (' . implode(', ', array_map('intval', array_keys($orders))) . ') ORDER BY `id_order_detail` ASC'
        ) ?: [];
        $products = [];
        $urls = [];
        foreach ($lines as $line) {
            $idOrder = (int) $line['id_order'];
            $idProduct = (int) $line['product_id'];
            if (isset($products[$idOrder][$idProduct])) {
                continue;
            }
            $idLang = (int) $orders[$idOrder]['reads'];
            if (!array_key_exists($idLang . '-' . $idProduct, $urls)) {
                $urls[$idLang . '-' . $idProduct] = self::url($idProduct, $idLang, $idShop);
            }
            $products[$idOrder][$idProduct] = [
                'id_product' => $idProduct,
                'name' => (string) $line['product_name'],
                'url' => $urls[$idLang . '-' . $idProduct],
                'reviewed' => $reviews ? isset($written[(int) $orders[$idOrder]['id_customer']][$idProduct]) : null,
            ];
        }

        return array_map('array_values', $products);
    }

    /**
     * The page of a product in a language, or null when the shop shows none:
     * a message never gets a button to an empty page. Public: the other lists
     * of people to write to give the page of a product so.
     *
     * @param int $idProduct
     * @param int $idLang
     * @param int $idShop
     *
     * @return string|null
     */
    public static function url(int $idProduct, int $idLang, int $idShop): ?string
    {
        $product = SomcpToolGetProduct::locate($idProduct, $idLang, $idShop);
        if ($product === null || !(bool) $product->active) {
            return null;
        }
        $link = Somcp::legacyContext()->link ?? new Link();

        return (string) $link->getProductLink($product, null, null, null, $idLang, $idShop);
    }
}

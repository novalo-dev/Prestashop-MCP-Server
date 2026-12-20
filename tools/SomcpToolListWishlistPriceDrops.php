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
 * somcp_list_wishlist_price_drops - the customers to tell that a product of
 * their wishlist is on promotion: one line each, with the key of the message
 * to send, the product and its price for them.
 *
 * The module blockwishlist keeps the lists and writes to nobody. A promotion
 * is a specific price with a reduction, whether the product page or a catalog
 * price rule made it. Who may receive a message, the language he reads and
 * what was already sent are the rules of the send (SomcpMailing). It reads,
 * and contacts nobody.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListWishlistPriceDrops
{
    /** @var string what the message is for: the part of its key before the colon */
    private const KIND = 'price_drop';

    /** @var int the days a customer is left alone after such a message, whatever the product: a shop with a new promotion every week does not write every week */
    private const QUIET_DAYS = 30;

    /** @var int how long ago the promotion started at most, unless the call says otherwise */
    private const DEFAULT_DAYS = 30;

    /** @var int the oldest promotion still worth a message, in days */
    private const DAYS_LIMIT = 365;

    /** @var int the products of a customer an answer gives at most */
    private const PRODUCTS_MAX = 10;

    /** @var int what one batch of writes takes, so a page is a batch */
    private const DEFAULT_LIMIT = 30;

    /** @var int Most a single call will return. */
    private const MAX_LIMIT = 100;

    /** @var string how PrestaShop writes a promotion without a start or an end */
    private const NO_DATE = '0000-00-00 00:00:00';

    /** @var array<int, string> every field of the call */
    private const FIELDS = ['days_max', 'language', 'limit', 'offset'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_list_wishlist_price_drops',
            Somcp::t('List the wished products on promotion'),
            'Lists who to tell that a product of his wishlist is on promotion: one line per customer who ticked '
                . 'Newsletter, with the event_key for somcp_send_marketing_email and his products. One message in 30 '
                . 'days: once it is sent he leaves the list, so read it again from the start, without offset. Announce '
                . 'only a product whose price_tax_incl is below regular_price_tax_incl. A base price lowered on the '
                . 'product is not seen. Not for the promotions of the shop (somcp_list_catalog_price_rules) nor a '
                . 'campaign to everyone (somcp_list_marketing_recipients).',
            [
                'type' => 'object',
                'properties' => [
                    'days_max' => [
                        'type' => 'integer',
                        'description' => 'The promotion started at most this many whole days ago, 30 by default, 0 to '
                            . '365. One without a start is always kept.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code: only the customers who read this language, the one the send asks for.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many customers to return, 30 by default (what one batch of sends takes) and 100 at most.',
                    ],
                    'offset' => ['type' => 'integer', 'description' => 'How many to skip, to read the next page before anything is sent.'],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_READ],
            [self::class, 'handle'],
            // Customers and what they wish for: the page a merchant reads them on.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminCustomers')
        ))->onModule(SomcpNativeModules::BLOCKWISHLIST);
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
        $days = SomcpTool::wholeNumber($arguments['days_max'] ?? self::DEFAULT_DAYS);
        if ($days === null || $days > self::DAYS_LIMIT) {
            $errors[] = 'days_max: a whole number from 0 to ' . self::DAYS_LIMIT;
            $days = self::DEFAULT_DAYS;
        }
        $where = [];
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
        if (!SomcpNativeModules::usable(SomcpNativeModules::BLOCKWISHLIST) || !Module::isEnabled(SomcpNativeModules::BLOCKWISHLIST)) {
            return SomcpTool::text('Nothing was read. The module blockwishlist, which keeps the wishlists, is not active on this shop.', true);
        }

        $db = Db::getInstance();
        $languages = SomcpTool::activeLanguages($idShop);
        $currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, $idShop));
        $where[] = SomcpMailing::audience($idShop);
        $where[] = SomcpMailing::noneSinceSql($idShop, self::KIND, self::QUIET_DAYS);
        $promotions = self::promotionsSql($idShop, (int) $currency->id, $days, $where);
        $reads = SomcpMailing::languageSql($idShop) . ' AS `reads`';

        // The promotion that started last speaks for its product, and the
        // customer is listed while one of his products has not been written
        // about. Named c, the alias the rules of SomcpMailing ask about.
        $waiting = ' FROM (SELECT c.`id_customer`, ' . $reads . ', wp.`id_product`, MAX(sp.`from`) AS `started`'
            . $promotions . ' GROUP BY c.`id_customer`, `reads`, wp.`id_product`) c'
            . ' WHERE ' . SomcpMailing::notSentAboutSql($idShop, self::KIND, self::aboutSql('c.`id_product`', 'c.`started`'));
        // Over all the matches, whatever the page: one message to write per
        // language, and their sum is the total.
        $counts = $db->executeS(
            'SELECT c.`reads`, COUNT(DISTINCT c.`id_customer`) AS `customers`' . $waiting
            . ' GROUP BY c.`reads` ORDER BY `customers` DESC, c.`reads` ASC'
        ) ?: [];
        $byLanguage = [];
        foreach ($counts as $row) {
            $byLanguage[SomcpToolListMarketingRecipients::iso((int) $row['reads'], $languages)] = (int) $row['customers'];
        }
        $ids = array_map('intval', array_column($db->executeS(
            'SELECT DISTINCT c.`id_customer`' . $waiting . ' ORDER BY c.`id_customer` ASC LIMIT ' . $offset . ', ' . $limit
        ) ?: [], 'id_customer'));

        $customers = [];
        foreach ($ids === [] ? [] : self::wished($ids, $promotions, $reads, $idShop) as $idCustomer => $wished) {
            $first = $wished[0];
            $products = [];
            foreach (array_slice($wished, 0, self::PRODUCTS_MAX) as $row) {
                $products[] = self::product($row, $currency, $idShop);
            }
            $start = (string) $first['from'];
            $customers[] = [
                'id_customer' => $idCustomer,
                // The name only, as the other lists of this section.
                'customer_name' => trim((string) $first['firstname'] . ' ' . (string) $first['lastname']),
                'language' => SomcpToolListMarketingRecipients::iso((int) $first['reads'], $languages),
                // aboutSql() for one row: the two change together.
                'event_key' => self::KIND . ':' . (int) $first['id_product']
                    . ($start === self::NO_DATE ? '' : '.' . str_replace('-', '', substr($start, 0, 10))),
                'products' => $products,
            ];
        }

        return SomcpTool::json([
            'customers' => $customers,
            'returned' => count($customers),
            'total_count' => array_sum($byLanguage),
            'offset' => $offset,
            // A map, even when empty: an empty list would say another shape.
            'by_language' => (object) $byLanguage,
            'currency' => (string) $currency->iso_code,
            'days_max' => $days,
            'quiet_days' => self::QUIET_DAYS,
            'left_this_hour' => max(0, SomcpMailing::hourlyCap($idShop) - SomcpMailing::sentLastHour($idShop)),
        ]);
    }

    /**
     * What a message is about, as SQL: the product and the day its promotion
     * started, or the product alone. Never the number of the specific price:
     * a catalog price rule applied again writes new ones, and the customer
     * would hear twice of one promotion.
     *
     * @param string $product the column of the product
     * @param string $start the column of the start
     *
     * @return string
     */
    private static function aboutSql(string $product, string $start): string
    {
        return 'IF(' . $start . ' = \'' . self::NO_DATE . '\', ' . $product . ', CONCAT(' . $product . ', \'.\', DATE_FORMAT(' . $start . ', \'%Y%m%d\')))';
    }

    /**
     * Every wished product on promotion now for its customer, from FROM to
     * the end of WHERE: c the customer, wp the product of a list, sp the
     * promotion. One row per list and per promotion.
     *
     * The conditions on sp are those the core picks a price with, for one
     * unit and no cart. A promotion for one country is left out: where the
     * customer will have it delivered is not known.
     *
     * @param int $idShop
     * @param int $idCurrency the default currency
     * @param int $days
     * @param array<int, string> $where conditions on c
     *
     * @return string
     */
    private static function promotionsSql(int $idShop, int $idCurrency, int $days, array $where): string
    {
        // A price rule without conditions is one row for the whole shop, on
        // the product 0. Asked first: most shops have none, and joining on
        // either product is slower for all the others.
        $forAll = (bool) Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'specific_price` WHERE `id_product` = 0');
        // PHP's clock, the one the core compares these dates with.
        $now = pSQL(date('Y-m-d H:i:s'));
        $where = array_merge($where, [
            'sp.`reduction` > 0',
            'sp.`id_cart` = 0',
            'sp.`id_country` = 0',
            'sp.`from_quantity` <= 1',
            'sp.`id_product_attribute` IN (0, wp.`id_product_attribute`)',
            'sp.`id_shop` IN (0, ' . (int) $idShop . ')',
            'sp.`id_shop_group` IN (0, ' . (int) Shop::getGroupFromShop($idShop) . ')',
            'sp.`id_currency` IN (0, ' . (int) $idCurrency . ')',
            'sp.`id_group` IN (0, c.`id_default_group`)',
            'sp.`id_customer` IN (0, c.`id_customer`)',
            // Whole days: 30 days ago lasts until the 31st is complete.
            '(sp.`from` = \'' . self::NO_DATE . '\' OR (sp.`from` <= \'' . $now . '\' AND sp.`from` > \''
                . pSQL(date('Y-m-d H:i:s', (int) strtotime('-' . ($days + 1) . ' days'))) . '\'))',
            '(sp.`to` = \'' . self::NO_DATE . '\' OR sp.`to` >= \'' . $now . '\')',
            'NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'orders` ob'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'order_detail` od ON od.`id_order` = ob.`id_order`'
                . ' WHERE ob.`id_customer` = c.`id_customer` AND ob.`valid` = 1 AND ob.`id_shop` = ' . (int) $idShop
                . ' AND od.`product_id` = wp.`id_product`)',
        ]);

        return ' FROM `' . _DB_PREFIX_ . 'wishlist` w'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'wishlist_product` wp ON wp.`id_wishlist` = w.`id_wishlist`'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = w.`id_customer`'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = wp.`id_product`'
            . ' AND ps.`id_shop` = ' . (int) $idShop . ' AND ps.`active` = 1'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'specific_price` sp ON sp.`id_product` ' . ($forAll ? 'IN (0, wp.`id_product`)' : '= wp.`id_product`')
            . ' WHERE w.`id_shop` = ' . (int) $idShop . ' AND ' . implode(' AND ', $where);
    }

    /**
     * The products of the customers of a page, one row per product with the
     * promotion that started last: first the one the message is about, then
     * the others, the latest first.
     *
     * @param array<int, int> $ids the customers, in the order to answer
     * @param string $promotions what promotionsSql() gave
     * @param string $reads the language of the customer, selected as reads
     * @param int $idShop
     *
     * @return array<int, non-empty-list<array<string, mixed>>> by id_customer
     */
    private static function wished(array $ids, string $promotions, string $reads, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_customer`, c.`firstname`, c.`lastname`, ' . $reads . ', wp.`id_product`, wp.`id_product_attribute`,'
            . ' sp.`from`, sp.`to`, (SELECT pl.`name` FROM `' . _DB_PREFIX_ . 'product_lang` pl WHERE pl.`id_product` = wp.`id_product`'
            . ' AND pl.`id_shop` = ' . (int) $idShop . ' AND pl.`id_lang` = ' . SomcpMailing::languageSql($idShop) . ') AS `name`, '
            . SomcpMailing::notSentAboutSql($idShop, self::KIND, self::aboutSql('wp.`id_product`', 'sp.`from`')) . ' AS `waiting`'
            . $promotions . ' AND c.`id_customer` IN (' . implode(', ', array_map('intval', $ids)) . ')'
            // No start is written as zeros, so it comes after every date.
            . ' ORDER BY sp.`from` DESC, wp.`id_product` ASC, wp.`id_product_attribute` ASC, sp.`id_specific_price` ASC'
        ) ?: [];
        $found = [];
        foreach ($rows as $row) {
            $found[(int) $row['id_customer']][(int) $row['id_product']] ??= $row;
        }
        $wished = [];
        foreach ($ids as $idCustomer) {
            $products = array_values($found[$idCustomer] ?? []);
            foreach ($products as $i => $row) {
                if ((bool) $row['waiting']) {
                    unset($products[$i]);
                    $wished[$idCustomer] = array_merge([$row], array_values($products));
                    break;
                }
            }
        }

        return $wished;
    }

    /**
     * One product of a customer, as the answer gives it.
     *
     * @param array<string, mixed> $row one of wished()
     * @param Currency $currency the default one
     * @param int $idShop
     *
     * @return array<string, mixed>
     */
    private static function product(array $row, Currency $currency, int $idShop): array
    {
        $idProduct = (int) $row['id_product'];
        $idCombination = (int) $row['id_product_attribute'];
        $price = self::price($idProduct, $idCombination, (int) $row['id_customer'], $currency, true);
        $regular = self::price($idProduct, $idCombination, (int) $row['id_customer'], $currency, false);
        $known = $price !== null && $regular !== null;

        return [
            'id_product' => $idProduct,
            'id_product_attribute' => $idCombination,
            'name' => (string) $row['name'],
            'url' => SomcpToolListOrdersToFollowUp::url($idProduct, (int) $row['reads'], $idShop),
            'price_tax_incl' => $known ? $price : null,
            'regular_price_tax_incl' => $known ? $regular : null,
            'promotion_from' => SomcpTool::isoDate($row['from']),
            'promotion_to' => SomcpTool::isoDate($row['to']),
        ];
    }

    /**
     * The price of one unit for a customer as the storefront works it out,
     * with the tax of the default country, or null when the core cannot.
     *
     * @param int $idProduct
     * @param int $idCombination 0 for the product itself
     * @param int $idCustomer
     * @param Currency $currency
     * @param bool $reduced false for the price without the promotion
     *
     * @return float|null
     */
    private static function price(int $idProduct, int $idCombination, int $idCustomer, Currency $currency, bool $reduced): ?float
    {
        $precision = Validate::isLoadedObject($currency) ? (int) $currency->precision : 2;
        // The core answers in the currency of the context, and stops the
        // request when there is neither a cart nor an employee there.
        $context = Somcp::legacyContext();
        $kept = [$context->currency, $context->cart];
        $null = null;
        try {
            $context->currency = $currency;
            $context->cart = new Cart();
            $price = Product::getPriceStatic(
                $idProduct,
                true,
                $idCombination > 0 ? $idCombination : null,
                $precision,
                null,
                false,
                $reduced,
                1,
                false,
                $idCustomer,
                null,
                null,
                $null
            );

            return is_numeric($price) ? round((float) $price, $precision) : null;
        } catch (Throwable $e) {
            return null;
        } finally {
            [$context->currency, $context->cart] = $kept;
        }
    }
}

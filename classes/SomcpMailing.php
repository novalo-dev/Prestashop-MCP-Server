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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The marketing e-mails the assistant sends for the shop, one customer per
 * call: who may receive one, what was already sent, and how many left in the
 * last hour.
 *
 * One table, somcp_mailing_send, holds a row per message sent or tried. It
 * keeps no name and no address: the address is read from the account at the
 * time of a send, so a row says nothing about a customer once his account is
 * gone, and goes with it.
 *
 * Every message carries a way out that works in one click: the address of
 * controllers/front/unsubscribe.php, in the message and in the two headers
 * mail services read to show their own Unsubscribe button.
 *
 * A message has one layout, mails/<iso>/somcp_marketing, in the look of the
 * e-mails of the shop: it is one more layout of PrestaShop's e-mail themes
 * (addToThemes()), so Design > Email Theme generates it in the theme the
 * merchant picks, as it does the order confirmation. The files shipped are
 * that layout in PrestaShop's default theme. The assistant gives words and
 * never markup: a list of blocks - headings, texts, pictures, buttons,
 * separators - in the order and number the merchant wants. content() checks
 * them, templateVars() turns them into what the two files take, drawn by
 * views/templates/front/mail_marketing.tpl.
 */
class SomcpMailing
{
    /** The messages a shop sends in an hour at most, by shop. */
    public const HOURLY_CAP = 'SOMCP_MAILING_HOURLY_CAP';

    /** The cap of a shop that set none. */
    public const DEFAULT_HOURLY_CAP = 100;

    /** The key the unsubscribe links are signed with, one for all shops. */
    public const LINK_KEY = 'SOMCP_MAILING_LINK_KEY';

    /**
     * The layout of the theme each of our layouts was added to. A WeakMap
     * rather than a list by object id: PHP gives the id of an object that is
     * gone to the next one, and another e-mail then passed for ours.
     *
     * @var WeakMap<object, string>|null
     */
    private static $parents;

    /** @var string the unsubscribe address of the message being sent, empty outside sending() */
    private static $unsubscribeUrl = '';

    /** @var bool whether the message of the last sending() reached alterMessage(): it was about to leave */
    private static $leaving = false;

    /** The template of every marketing message, under mails/<iso>/. */
    public const TEMPLATE = 'somcp_marketing';

    /** What a message is made of: the kinds of blocks, and the fields of each. */
    public const BLOCKS = [
        'heading' => ['text'],
        'text' => ['text'],
        'image' => ['url', 'alt', 'link'],
        'button' => ['label', 'url'],
        'divider' => [],
    ];

    /** The most blocks a message takes. */
    public const BLOCKS_MAX = 30;

    /** The longest heading (and words of a picture), text and label of a button, in characters. */
    public const HEADING_MAX = 150;
    public const TEXT_MAX = 5000;
    public const LABEL_MAX = 60;

    /** The longest address of a link or a picture. */
    private const URL_MAX = 2000;

    /** What the module fills in a heading or a message, from the account. */
    private const FILLED = ['{firstname}', '{lastname}'];

    /** The colour of the button when the shop's own is not a colour. */
    private const BUTTON_COLOUR = '#1f2933';

    /** The days after a message in which an order of its reader is said to follow it. */
    public const ORDER_DAYS = 7;

    /** The longest event key and the longest subject the table holds. */
    private const EVENT_KEY_MAX = 128;
    private const SUBJECT_MAX = 255;

    /**
     * The messages this shop may send in an hour: its own setting, the
     * default when it set none or something that is not a number above 0.
     *
     * @param int $idShop
     *
     * @return int
     */
    public static function hourlyCap(int $idShop): int
    {
        $stored = Configuration::get(self::HOURLY_CAP, null, (int) Shop::getGroupFromShop($idShop), $idShop);
        $cap = is_string($stored) && ctype_digit($stored) ? (int) $stored : 0;

        return $cap > 0 ? $cap : self::DEFAULT_HOURLY_CAP;
    }

    /**
     * Why a customer may not receive a marketing message, in English for the
     * assistant, or null when he may.
     *
     * Newsletter is the one consent read: the switch of the customer form and
     * the box the customer ticks in his account. Partner offers (optin) is
     * about third parties and is never read. audience() is this rule for a
     * query: one never changes without the other.
     *
     * @param int $idCustomer
     * @param int $idShop
     *
     * @return string|null
     */
    public static function mayReceive(int $idCustomer, int $idShop): ?string
    {
        if ($idCustomer <= 0) {
            return 'no customer account';
        }
        // A customer of a group that shares its customers is reached from
        // each of its shops; any other shop's is not this shop's customer.
        $shops = array_map('intval', Shop::getSharedShops($idShop, Shop::SHARE_CUSTOMER) ?: [$idShop]);
        $row = Db::getInstance()->getRow(
            'SELECT `id_shop`, `active`, `deleted`, `newsletter` FROM `' . _DB_PREFIX_ . 'customer`'
            . ' WHERE `id_customer` = ' . (int) $idCustomer
        );
        if (!is_array($row) || !in_array((int) $row['id_shop'], $shops, true)) {
            return 'no customer account';
        }
        if ((int) $row['deleted'] === 1) {
            return 'account deleted';
        }
        if ((int) $row['active'] !== 1) {
            return 'account disabled';
        }
        if ((int) $row['newsletter'] !== 1) {
            return 'Newsletter is not ticked on this account';
        }

        return null;
    }

    /**
     * The customers mayReceive() answers null for, as a condition on the alias
     * c of customer: what lists them all in one query. The two go together, one
     * never changes without the other.
     *
     * @param int $idShop
     *
     * @return string
     */
    public static function audience(int $idShop): string
    {
        $shops = array_map('intval', Shop::getSharedShops($idShop, Shop::SHARE_CUSTOMER) ?: [$idShop]);

        return 'c.`id_shop` IN (' . implode(', ', $shops) . ') AND c.`deleted` = 0 AND c.`active` = 1 AND c.`newsletter` = 1';
    }

    /**
     * The language a customer is written to in: the one of his account, or the
     * shop's default when the shop no longer serves that one. languageSql() is
     * this rule for a query.
     *
     * @param int $idLang the language of his account
     * @param int $idShop
     *
     * @return int
     */
    public static function languageOf(int $idLang, int $idShop): int
    {
        return isset(SomcpTool::activeLanguages($idShop)[$idLang]) ? $idLang : (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
    }

    /**
     * languageOf() as an expression on the alias c of customer, so a list can
     * be filtered and counted by the language the send asks for.
     *
     * @param int $idShop
     *
     * @return string
     */
    public static function languageSql(int $idShop): string
    {
        $default = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        // Never an empty list, which is not SQL.
        $active = array_map('intval', array_keys(SomcpTool::activeLanguages($idShop))) ?: [$default];

        return 'IF(c.`id_lang` IN (' . implode(', ', $active) . '), c.`id_lang`, ' . $default . ')';
    }

    /**
     * Whether a text is an event key: <kind>:<id or name>, such as
     * abandoned_cart:42 or campaign:spring-sale.
     *
     * @param string $key
     *
     * @return bool
     */
    public static function isValidEventKey(string $key): bool
    {
        return strlen($key) <= self::EVENT_KEY_MAX && preg_match('/^[a-z0-9_-]+:[a-z0-9_.-]+$/D', $key) === 1;
    }

    /**
     * Whether this event was already sent to the customer from this shop. A
     * send the mail server refused is not one: it can be tried again.
     *
     * @param int $idCustomer
     * @param int $idShop
     * @param string $eventKey
     *
     * @return bool
     */
    public static function alreadySent(int $idCustomer, int $idShop, string $eventKey): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `id_customer` = ' . (int) $idCustomer
            . ' AND `event_key` = \'' . pSQL($eventKey) . '\' AND `status` = \'sent\''
        );
    }

    /**
     * The customers alreadySent() answers false for, as a condition on the
     * alias c of customer.
     *
     * @param int $idShop
     * @param string $eventKey
     *
     * @return string
     */
    public static function notSentSql(int $idShop, string $eventKey): string
    {
        return self::notSentKeySql($idShop, '\'' . pSQL($eventKey) . '\'');
    }

    /**
     * notSentSql() for a message about one thing of each customer, an order
     * or a voucher: the key is <kind>:<its number>, the number read by the
     * query itself.
     *
     * @param int $idShop
     * @param string $kind the part of the key before the colon
     * @param string $number the column of the number, written by the module and never by a caller
     *
     * @return string
     */
    public static function notSentAboutSql(int $idShop, string $kind, string $number): string
    {
        return self::notSentKeySql($idShop, 'CONCAT(\'' . pSQL($kind) . ':\', ' . $number . ')');
    }

    /**
     * The customers no message of a kind was sent to from this shop in the
     * last days, whatever it was about, as a condition on the alias c of
     * customer: for a message that could otherwise leave every week, each
     * time about something else.
     *
     * @param int $idShop
     * @param string $kind the part of the key before the colon
     * @param int $days
     *
     * @return string
     */
    public static function noneSinceSql(int $idShop, string $kind, int $days): string
    {
        return 'NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` mk'
            . ' WHERE mk.`id_shop` = ' . (int) $idShop . ' AND mk.`id_customer` = c.`id_customer`'
            . ' AND LEFT(mk.`event_key`, ' . (strlen($kind) + 1) . ') = \'' . pSQL($kind) . ':\' AND mk.`status` = \'sent\''
            // On PHP's clock, the one the rows are dated with.
            . ' AND mk.`date_add` > \'' . pSQL(date('Y-m-d H:i:s', (int) strtotime('-' . $days . ' days'))) . '\')';
    }

    /**
     * @param int $idShop
     * @param string $key the event key, as SQL
     *
     * @return string
     */
    private static function notSentKeySql(int $idShop, string $key): string
    {
        return 'NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` ms'
            . ' WHERE ms.`id_shop` = ' . (int) $idShop . ' AND ms.`id_customer` = c.`id_customer`'
            . ' AND ms.`event_key` = ' . $key . ' AND ms.`status` = \'sent\')';
    }

    /**
     * Every message of every shop as the alias m, with the orders that
     * followed it as the alias f (orders and sales_tax_incl, NULL without
     * one): the one source of what somcp_list_marketing_sends counts.
     *
     * @param int $idShop the shop the orders are counted for
     *
     * @return string what follows FROM, the shop of m being for the caller to ask
     */
    public static function resultsSql(int $idShop): string
    {
        return '`' . _DB_PREFIX_ . 'somcp_mailing_send` m LEFT JOIN ' . self::ordersAfterSql($idShop) . ' f ON f.`id_send` = m.`id_send`';
    }

    /**
     * The subjects of some messages.
     *
     * @param array<int, int> $ids
     *
     * @return array<int, string> by id_send
     */
    public static function subjectsOf(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `id_send`, `subject` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_send` IN (' . implode(', ', array_map('intval', $ids)) . ')'
        );
        $subjects = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $subjects[(int) $row['id_send']] = (string) $row['subject'];
        }

        return $subjects;
    }

    /**
     * The orders that followed each message sent, as a subquery of id_send,
     * orders and sales_tax_incl: the valid orders of this shop, placed by the
     * customer from the sending to ORDER_DAYS later, in the default currency.
     *
     * An order goes to the last message sent to him before it, whatever the
     * event: two messages in a week would otherwise both claim it, and their
     * sum be more than the shop sold. So this reads every message of the
     * shop, and a filter is applied on the messages, never in here.
     *
     * @param int $idShop
     *
     * @return string
     */
    private static function ordersAfterSql(int $idShop): string
    {
        $sends = '`' . _DB_PREFIX_ . 'somcp_mailing_send`';

        return '(SELECT fo.`id_send`, COUNT(*) AS `orders`, SUM(fo.`amount`) AS `sales_tax_incl` FROM ('
            . 'SELECT o.`total_paid_tax_incl` / o.`conversion_rate` AS `amount`, (SELECT ms.`id_send` FROM ' . $sends . ' ms'
            . ' WHERE ms.`id_shop` = ' . (int) $idShop . ' AND ms.`id_customer` = o.`id_customer` AND ms.`status` = \'sent\''
            . ' AND ms.`date_add` <= o.`date_add` AND ms.`date_add` >= DATE_SUB(o.`date_add`, INTERVAL ' . self::ORDER_DAYS . ' DAY)'
            . ' ORDER BY ms.`date_add` DESC, ms.`id_send` DESC LIMIT 1) AS `id_send`'
            . ' FROM `' . _DB_PREFIX_ . 'orders` o WHERE o.`id_shop` = ' . (int) $idShop . ' AND o.`valid` = 1'
            // Most customers never got a message: their orders are not looked at.
            . ' AND o.`id_customer` IN (SELECT mc.`id_customer` FROM ' . $sends . ' mc WHERE mc.`id_shop` = ' . (int) $idShop . ')'
            . ') fo WHERE fo.`id_send` IS NOT NULL GROUP BY fo.`id_send`)';
    }

    /**
     * The messages of this shop in the last 60 minutes, sent or refused by
     * the mail server: both went to it, so both count against the cap.
     *
     * @param int $idShop
     *
     * @return int
     */
    public static function sentLastHour(int $idShop): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            // The hour is counted on the clock the rows were dated with,
            // PHP's: the database may keep another time zone.
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `date_add` > \'' . pSQL(date('Y-m-d H:i:s', time() - 3600)) . '\''
        );
    }

    /**
     * The minutes until the shop may send again once its cap is reached:
     * until the oldest message of the hour is an hour old.
     *
     * @param int $idShop
     *
     * @return int 1 to 60
     */
    public static function retryAfter(int $idShop): int
    {
        $oldest = (string) Db::getInstance()->getValue(
            'SELECT MIN(`date_add`) FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `date_add` > \'' . pSQL(date('Y-m-d H:i:s', time() - 3600)) . '\''
        );
        $left = $oldest === '' ? 0 : (int) strtotime($oldest) + 3600 - time();

        return max(1, min(60, (int) ceil($left / 60)));
    }

    /**
     * The row of an event for a customer of a shop, sent or refused.
     *
     * @param int $idCustomer
     * @param int $idShop
     * @param string $eventKey
     *
     * @return int 0 when there is none
     */
    public static function sendOf(int $idCustomer, int $idShop, string $eventKey): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `id_send` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `id_customer` = ' . (int) $idCustomer
            . ' AND `event_key` = \'' . pSQL($eventKey) . '\''
        );
    }

    /**
     * Writes the row of a message sent or tried, and answers its id. A send
     * tried again after the mail server refused it updates that row, which
     * the unique key of the table would not let be written twice.
     *
     * @param int $idCustomer never 0
     * @param int $idShop
     * @param string $eventKey a key isValidEventKey() accepts
     * @param string $subject as sent
     * @param int $idLang the language of the customer
     * @param bool $sent false when the mail server refused it
     *
     * @return int 0 when nothing was written: the event was already sent, or the
     *             customer or the key is not one
     */
    public static function record(int $idCustomer, int $idShop, string $eventKey, string $subject, int $idLang, bool $sent): int
    {
        if ($idCustomer <= 0 || !self::isValidEventKey($eventKey)) {
            return 0;
        }
        $db = Db::getInstance();
        $where = '`id_shop` = ' . (int) $idShop . ' AND `id_customer` = ' . (int) $idCustomer
            . ' AND `event_key` = \'' . pSQL($eventKey) . '\'';
        $row = [
            'subject' => pSQL(Tools::substr($subject, 0, self::SUBJECT_MAX)),
            'id_lang' => (int) $idLang,
            'status' => $sent ? 'sent' : 'failed',
            'date_add' => date('Y-m-d H:i:s'),
        ];
        $kept = $db->getRow('SELECT `id_send`, `status` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send` WHERE ' . $where);
        if (is_array($kept)) {
            // Only a failed row is written again: one sent stays as it left.
            if ((string) $kept['status'] !== 'failed') {
                return 0;
            }

            return $db->update('somcp_mailing_send', $row, '`id_send` = ' . (int) $kept['id_send']) ? (int) $kept['id_send'] : 0;
        }
        $inserted = $db->insert('somcp_mailing_send', $row + [
            'id_shop' => (int) $idShop,
            'id_customer' => (int) $idCustomer,
            'event_key' => pSQL($eventKey),
        ]);

        return $inserted ? (int) $db->Insert_ID() : 0;
    }

    /**
     * Deletes the rows of a customer, on every shop: his account is gone, or
     * the GDPR module erases him.
     *
     * @param int $idCustomer
     */
    public static function eraseCustomer(int $idCustomer): void
    {
        // 0 names no customer: nothing to erase.
        if ($idCustomer <= 0) {
            return;
        }
        Db::getInstance()->delete('somcp_mailing_send', '`id_customer` = ' . (int) $idCustomer);
    }

    /**
     * The messages sent to a customer, or tried, on every shop, oldest first:
     * what the GDPR module gives him in his data export. The keys name the
     * columns he reads, and no id of the table is among them.
     *
     * @param int $idCustomer
     *
     * @return array<int, array{marketing_email: string, date: string, event: string, status: string, unsubscribed: string}>
     */
    public static function exportOf(int $idCustomer): array
    {
        // 0 names no customer: nothing to give.
        if ($idCustomer <= 0) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `subject`, `date_add`, `event_key`, `status`, `date_unsubscribed` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_customer` = ' . (int) $idCustomer . ' ORDER BY `date_add` ASC, `id_send` ASC',
            true,
            false
        );

        return array_map(static function (array $row): array {
            return [
                'marketing_email' => (string) $row['subject'],
                'date' => (string) $row['date_add'],
                'event' => (string) $row['event_key'],
                'status' => (string) $row['status'],
                'unsubscribed' => (string) $row['date_unsubscribed'],
            ];
        }, is_array($rows) ? $rows : []);
    }

    /**
     * Checks what a message is made of and answers it ready for
     * templateVars(), or null with every problem named at once.
     *
     * What a message says, and in which order, is the merchant's: any number
     * of headings, texts, pictures, buttons and separators. What is given is
     * still never markup: each block is words and addresses, a text holding
     * < or > is refused, and the layout draws them, so a message keeps the
     * look of the e-mails of the shop.
     *
     * A picture is one of this shop: mail software loads it when the message
     * is opened, and another site would then learn who opened it. A link is
     * followed by a person who chose to, so it may lead anywhere over https.
     *
     * PrestaShop 8 fills the variables of an e-mail one after the other and
     * PrestaShop 9 in one pass: a {shop_name} typed in a text would be filled
     * on one and not on the other, so only the two the module fills itself
     * are taken.
     *
     * @param mixed $given the blocks, as a tool received them
     * @param int $idShop
     * @param array<int, string> $problems what is wrong, added to
     *
     * @return array<int, array<string, string>>|null
     */
    public static function content($given, int $idShop, array &$problems): ?array
    {
        if (!is_array($given) || !array_is_list($given) || $given === []) {
            $problems[] = 'blocks: required - a list of blocks, each with its type among ' . implode(', ', array_keys(self::BLOCKS));

            return null;
        }
        $before = count($problems);
        if (count($given) > self::BLOCKS_MAX) {
            $problems[] = 'blocks: ' . self::BLOCKS_MAX . ' at most, ' . count($given) . ' given';
        }
        $blocks = [];
        $said = false;
        foreach (array_slice($given, 0, self::BLOCKS_MAX) as $i => $block) {
            $path = 'blocks[' . $i . ']';
            $type = is_array($block) && !array_is_list($block) ? ($block['type'] ?? null) : null;
            if (!is_string($type) || !isset(self::BLOCKS[$type])) {
                $problems[] = $path . '.type: one of ' . implode(', ', array_keys(self::BLOCKS));
                continue;
            }
            foreach (SomcpTool::unknownFields($block, array_merge(['type'], self::BLOCKS[$type]), [], $path . '.') as $problem) {
                $problems[] = $problem;
            }
            $read = ['type' => $type];
            switch ($type) {
                case 'heading':
                    $read['text'] = self::words($block['text'] ?? null, $path . '.text', self::HEADING_MAX, true, true, $problems);
                    break;
                case 'text':
                    $read['text'] = self::words($block['text'] ?? null, $path . '.text', self::TEXT_MAX, true, true, $problems);
                    break;
                case 'button':
                    $read['label'] = self::words($block['label'] ?? null, $path . '.label', self::LABEL_MAX, false, true, $problems);
                    $read['url'] = self::link($block['url'] ?? null, $path . '.url', $idShop, true, $problems);
                    break;
                case 'image':
                    $read['url'] = self::picture($block['url'] ?? null, $path . '.url', $idShop, $problems);
                    // Mail software hides pictures until the reader asks for
                    // them: without its words a banner says nothing.
                    $read['alt'] = self::words($block['alt'] ?? null, $path . '.alt', self::HEADING_MAX, false, true, $problems);
                    $read['link'] = self::link($block['link'] ?? null, $path . '.link', $idShop, false, $problems);
                    break;
            }
            $said = $said || $type !== 'divider';
            $blocks[] = $read;
        }
        if (!$said && count($problems) === $before) {
            $problems[] = 'blocks: a message of separators alone says nothing';
        }

        return count($problems) > $before ? null : $blocks;
    }

    /**
     * Every address a message leads to, in the order of its blocks, for the
     * preview the merchant approves: where each button and each picture
     * sends, and whether that is out of the shop.
     *
     * @param array<int, array<string, string>> $content what content() answered
     * @param int $idShop
     *
     * @return array<int, array{block: int, url: string, external: bool}>
     */
    public static function links(array $content, int $idShop): array
    {
        SomcpToolRegistry::getInstance();
        $hosts = SomcpToolAuditPage::hosts($idShop);
        $links = [];
        foreach ($content as $i => $block) {
            $url = $block['type'] === 'button' ? $block['url'] : ($block['type'] === 'image' ? $block['link'] : '');
            if ($url !== '') {
                $links[] = ['block' => $i, 'url' => $url, 'external' => !in_array(SomcpHttp::authority($url), $hosts, true)];
            }
        }

        return $links;
    }

    /**
     * What Mail::send() takes for the template of a message: each value
     * twice, escaped for the HTML file and plain for the text file.
     *
     * {firstname} and {lastname} are filled here, before anything is
     * escaped. A name is the one thing of a message a customer typed: its
     * braces and angle brackets are removed, so it is never read as a
     * variable nor as markup.
     *
     * @param array<int, array<string, string>> $content what content() answered
     * @param Customer $customer who receives it
     * @param int $idShop
     * @param int $idLang the language of the customer
     *
     * @return array<string, string>
     */
    public static function templateVars(array $content, Customer $customer, int $idShop, int $idLang): array
    {
        $names = [];
        foreach (['{firstname}' => $customer->firstname, '{lastname}' => $customer->lastname] as $variable => $name) {
            $names[$variable] = trim(str_replace(['{', '}', '<', '>'], '', (string) $name));
        }
        $drawn = [];
        $text = [];
        foreach ($content as $block) {
            switch ($block['type']) {
                case 'heading':
                    $block['text'] = strtr($block['text'], $names);
                    $text[] = $block['text'];
                    break;
                case 'text':
                    $filled = strtr($block['text'], $names);
                    // An empty line starts a paragraph, a line break stays one.
                    $block['paragraphs'] = [];
                    foreach (preg_split('/\n[ \t]*\n\s*/', $filled) ?: [] as $paragraph) {
                        if (trim($paragraph) !== '') {
                            $block['paragraphs'][] = array_map('trim', explode("\n", trim($paragraph)));
                        }
                    }
                    $text[] = implode("\n\n", array_map(static function (array $lines): string {
                        return implode("\n", $lines);
                    }, $block['paragraphs']));
                    break;
                case 'button':
                    $text[] = $block['label'] . ': ' . $block['url'];
                    break;
                case 'image':
                    $text[] = '[' . $block['alt'] . ']' . ($block['link'] !== '' ? ' ' . $block['link'] : '');
                    break;
                default:
                    $text[] = '----------';
            }
            $drawn[] = $block;
        }
        $colour = (string) Configuration::get('PS_MAIL_COLOR', null, null, $idShop);
        $address = self::shopLine($idShop);
        $unsubscribe = self::unsubscribeUrl((int) $customer->id, $idShop, $idLang);

        return [
            '{content_html}' => self::draw([
                'blocks' => $drawn,
                // Core fills {color} in the file, not inside a value: PrestaShop 9
                // replaces in one pass. The same setting is read here.
                'colour' => preg_match('/^#[0-9a-fA-F]{3,8}$/D', $colour) === 1 ? $colour : self::BUTTON_COLOUR,
            ]),
            '{content_txt}' => implode("\n\n", $text),
            '{address_html}' => Tools::safeOutput($address),
            '{address_txt}' => $address,
            '{unsubscribe_html}' => Tools::safeOutput($unsubscribe),
            '{unsubscribe_txt}' => $unsubscribe,
        ];
    }

    /**
     * Adds the marketing e-mail to every e-mail theme of the shop, for
     * actionListMailThemes: Design > Email Theme then generates it in the
     * theme the merchant picks, and a theme he installed gets it too.
     *
     * A theme is built as PrestaShop's Modern one (blocks of MJML) or as its
     * Classic one (rows of a table), and the words of a message sit in the
     * blocks of its kind: the layout of the theme tells which. A theme
     * without a layout of its own gets nothing, and the files shipped stay.
     *
     * @param mixed $themes the collection of themes the hook hands over
     * @param string $themesFolder where the e-mail themes of the shop are
     */
    public static function addToThemes($themes, string $themesFolder): void
    {
        if (!is_iterable($themes)) {
            return;
        }
        // By the name Twig knows the modules folder under, on PrestaShop 8
        // and 9: its loader finds no file by its path on the disk.
        $layouts = '@Modules/somcp/mails/layouts/';
        foreach ($themes as $theme) {
            if (!is_object($theme) || !method_exists($theme, 'getName') || !method_exists($theme, 'getLayouts')) {
                continue;
            }
            $name = (string) $theme->getName();
            // A theme is a folder of the shop: its name is read from the
            // disk, and still never trusted as a path.
            if (preg_match('/^[A-Za-z0-9_-]+$/D', $name) !== 1) {
                continue;
            }
            $parent = rtrim($themesFolder, '/') . '/' . $name . '/components/layout.html.twig';
            if (!is_file($parent)) {
                continue;
            }
            $kind = strpos((string) file_get_contents($parent), 'mj-') !== false ? 'modern' : 'classic';
            $layout = new PrestaShop\PrestaShop\Core\MailTemplate\Layout\Layout(
                self::TEMPLATE,
                $layouts . $kind . '/' . self::TEMPLATE . '.html.twig',
                $layouts . self::TEMPLATE . '.txt.twig',
                'somcp'
            );
            $theme->getLayouts()->add($layout);
            self::$parents ??= new WeakMap();
            self::$parents[$layout] = '@MailThemes/' . $name . '/components/layout.html.twig';
        }
    }

    /**
     * What the layout of the marketing e-mail needs to be generated, for
     * actionBuildMailLayoutVariables: the layout of its theme, and the two
     * sentences of its foot in the language generated.
     *
     * @param mixed $layout the layout being generated, ours or any other
     * @param array<string, mixed> $variables added to
     */
    public static function layoutVariables($layout, array &$variables): void
    {
        if (!is_object($layout) || self::$parents === null || !isset(self::$parents[$layout])) {
            return;
        }
        $translator = Somcp::legacyContext()->getTranslator();
        $locale = (string) ($variables['locale'] ?? '');
        $variables['somcp_parent'] = self::$parents[$layout];
        // {shop_name} is filled when the message is sent, not here.
        $variables['somcp_reason'] = $translator->trans('You receive this e-mail because you ticked Newsletter in your account at {shop_name}.', [], 'Modules.Somcp.Admin', $locale);
        $variables['somcp_unsubscribe'] = $translator->trans('Unsubscribe', [], 'Modules.Somcp.Admin', $locale);
    }

    /**
     * The address that unsubscribes a customer from the marketing messages
     * of a shop, in his language.
     *
     * It names him by his id and a signature, never by his e-mail, and has no
     * expiry: the link of a message read a year later must still work.
     *
     * @param int $idCustomer
     * @param int $idShop
     * @param int $idLang the language of the customer
     *
     * @return string
     */
    public static function unsubscribeUrl(int $idCustomer, int $idShop, int $idLang): string
    {
        return Somcp::legacyContext()->link->getModuleLink(
            'somcp',
            'unsubscribe',
            ['c' => (int) $idCustomer . '-' . self::signature($idCustomer, $idShop)],
            true,
            $idLang,
            $idShop
        );
    }

    /**
     * The customer a token of an unsubscribe address names, for this shop.
     *
     * @param string $token <id_customer>-<signature>, as the request gave it
     * @param int $idShop the shop the address was opened on
     *
     * @return int 0 when the token is not this shop's or the account is gone
     */
    public static function customerOfToken(string $token, int $idShop): int
    {
        if (preg_match('/^([1-9][0-9]{0,9})-([a-f0-9]{64})$/D', $token, $parts) !== 1) {
            return 0;
        }
        $idCustomer = (int) $parts[1];
        if (!hash_equals(self::signature($idCustomer, $idShop), $parts[2])) {
            return 0;
        }
        $exists = Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int) $idCustomer . ' AND `deleted` = 0'
        );

        return $exists ? $idCustomer : 0;
    }

    /**
     * Unticks Newsletter on the account, and marks the last message sent to
     * the customer from this shop as the one he left after.
     *
     * The column is written alone, as the newsletter module of the shop
     * does: Customer::update() checks every field of the account again, and
     * an old account holding a value today's rules refuse could then never
     * unsubscribe. Already unsubscribed, nothing is written.
     *
     * @param int $idCustomer a customer customerOfToken() answered
     * @param int $idShop
     */
    public static function unsubscribe(int $idCustomer, int $idShop): void
    {
        if ($idCustomer <= 0) {
            return;
        }
        $db = Db::getInstance();
        $ticked = (int) $db->getValue(
            'SELECT `newsletter` FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int) $idCustomer
        );
        if ($ticked !== 1) {
            return;
        }
        $db->update('customer', ['newsletter' => 0], '`id_customer` = ' . (int) $idCustomer);

        $idSend = (int) $db->getValue(
            'SELECT `id_send` FROM `' . _DB_PREFIX_ . 'somcp_mailing_send`'
            . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `id_customer` = ' . (int) $idCustomer
            . ' AND `status` = \'sent\' ORDER BY `date_add` DESC, `id_send` DESC'
        );
        if ($idSend > 0) {
            $db->update(
                'somcp_mailing_send',
                ['date_unsubscribed' => date('Y-m-d H:i:s')],
                '`id_send` = ' . $idSend . ' AND `date_unsubscribed` IS NULL'
            );
        }
        SomcpLogger::log('mailing_unsubscribed', SomcpLogger::OUTCOME_SUCCESS, 'customer ' . $idCustomer, '', 0, ['Customer', $idCustomer]);
    }

    /**
     * Runs a send with the unsubscribe address of its message at hand, for
     * alterMessage(), and forgets it whatever the send does: the next e-mail
     * of the request, an order confirmation perhaps, must leave untouched.
     *
     * @param string $unsubscribeUrl the address unsubscribeUrl() gave for the customer
     * @param callable $send what calls Mail::send()
     *
     * @return mixed what $send returned
     */
    public static function sending(string $unsubscribeUrl, callable $send)
    {
        self::$unsubscribeUrl = $unsubscribeUrl;
        self::$leaving = false;
        try {
            return $send();
        } finally {
            self::$unsubscribeUrl = '';
        }
    }

    /**
     * Puts the unsubscribe headers on the message the module is sending, and
     * touches no other: PrestaShop hands every e-mail of the shop here.
     *
     * Mail services only take the one-click request over https, so the second
     * header is left out for an http address. The message is a Swift_Message
     * on PrestaShop 8 and a Symfony Email on 9: nothing is typed on its class.
     *
     * @param mixed $message the message of actionMailAlterMessageBeforeSend
     */
    public static function alterMessage($message): void
    {
        if (self::$unsubscribeUrl === '' || !is_object($message) || !method_exists($message, 'getHeaders')) {
            return;
        }
        $headers = $message->getHeaders();
        if (!is_object($headers) || !method_exists($headers, 'addTextHeader')) {
            return;
        }
        $lines = ['List-Unsubscribe' => '<' . self::$unsubscribeUrl . '>'];
        if (strpos(self::$unsubscribeUrl, 'https://') === 0) {
            $lines['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
        }
        foreach ($lines as $name => $value) {
            // Never twice: a mail service reads the first and may refuse both.
            if (method_exists($headers, 'has') && method_exists($headers, 'remove') && $headers->has($name)) {
                $headers->remove($name);
            }
            $headers->addTextHeader($name, $value);
        }
        // PrestaShop only hands over a message about to leave: with e-mails
        // switched off, or stopped by a module, it answers that all went
        // well without ever coming here.
        self::$leaving = true;
    }

    /**
     * Sends one message to one customer, once, and says what became of it.
     *
     * The row is written before the mail leaves, as refused, so the cap of
     * the hour counts a message even when the request dies on the way, and
     * only becomes sent once the shop's mail took it. A lock by customer and
     * event keeps two calls made at the same time from sending two.
     *
     * @param Customer $customer who receives it; mayReceive() was asked
     * @param int $idShop
     * @param int $idLang the language of the customer
     * @param string $eventKey a key isValidEventKey() accepts
     * @param string $subject plain text
     * @param array<int, array<string, string>> $content what content() answered
     * @param callable|null $mailer what sends in place of Mail::send(), for the tests: no message may leave them
     *
     * @return string sent, already_sent, stopped (the shop sends no e-mail, or a module stopped this one) or failed (the mail server refused it)
     */
    public static function send(Customer $customer, int $idShop, int $idLang, string $eventKey, string $subject, array $content, ?callable $mailer = null): string
    {
        $idCustomer = (int) $customer->id;
        $db = Db::getInstance();
        // Hashed, as MySQL takes a lock name of 64 characters at most.
        $lock = 'somcp_mail_' . md5(_DB_NAME_ . _DB_PREFIX_ . $idShop . '|' . $idCustomer . '|' . $eventKey);
        if ((int) $db->getValue('SELECT GET_LOCK(\'' . pSQL($lock) . '\', 0)', false) !== 1) {
            return 'already_sent';
        }
        try {
            if (self::alreadySent($idCustomer, $idShop, $eventKey)
                || self::record($idCustomer, $idShop, $eventKey, $subject, $idLang, false) === 0) {
                return 'already_sent';
            }
            $vars = self::templateVars($content, $customer, $idShop, $idLang);
            $name = trim($customer->firstname . ' ' . $customer->lastname);
            $mailer = $mailer ?? static function (int $idLang, string $subject, array $vars, string $to, string $name) use ($idShop) {
                return Mail::send($idLang, self::TEMPLATE, $subject, $vars, $to, $name, null, null, null, null, _PS_MODULE_DIR_ . 'somcp/mails/', false, $idShop);
            };
            $outcome = 'failed';
            try {
                $taken = self::sending(
                    self::unsubscribeUrl($idCustomer, $idShop, $idLang),
                    static function () use ($mailer, $idLang, $subject, $vars, $customer, $name) {
                        return $mailer($idLang, $subject, $vars, (string) $customer->email, $name);
                    }
                );
                // PrestaShop 8 answers the number of addresses the server took.
                if ($taken !== false && $taken !== 0 && $taken !== null) {
                    $outcome = self::$leaving ? 'sent' : 'stopped';
                }
            } catch (Throwable $e) {
                $outcome = 'failed';
            }
            if ($outcome === 'sent') {
                self::record($idCustomer, $idShop, $eventKey, $subject, $idLang, true);
            }
            // The customer and the event, never an address nor the text.
            SomcpLogger::log(
                $outcome === 'sent' ? 'mailing_sent' : 'mailing_failed',
                $outcome === 'sent' ? SomcpLogger::OUTCOME_SUCCESS : SomcpLogger::OUTCOME_FAILURE,
                'customer ' . $idCustomer . ', ' . $eventKey . ($outcome === 'sent' ? '' : ', ' . $outcome),
                '',
                0,
                ['Customer', $idCustomer]
            );

            return $outcome;
        } finally {
            $db->getValue('SELECT RELEASE_LOCK(\'' . pSQL($lock) . '\')', false);
        }
    }

    /**
     * Removes what the module stored outside its tables, on uninstall.
     */
    public static function purge(): void
    {
        Configuration::deleteByName(self::HOURLY_CAP);
        Configuration::deleteByName(self::LINK_KEY);
    }

    /**
     * One text of a message, checked: a string of plain words, short enough.
     *
     * @param mixed $value as given
     * @param string $key its name in the refusal
     * @param int $max characters
     * @param bool $filled whether {firstname} and {lastname} are filled in it
     * @param bool $required whether an empty one is a problem
     * @param array<int, string> $problems added to
     *
     * @return string the text with its line ends as \n, empty when it is not one
     */
    private static function words($value, string $key, int $max, bool $filled, bool $required, array &$problems): string
    {
        if ($value !== null && !is_string($value)) {
            $problems[] = $key . ': a text';

            return '';
        }
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
        if ($text === '') {
            if ($required) {
                $problems[] = $key . ': required';
            }

            return '';
        }
        if (strpbrk($text, '<>') !== false) {
            $problems[] = $key . ': plain text, without < or >';
        }
        if (strpbrk($filled ? str_replace(self::FILLED, '', $text) : $text, '{}') !== false) {
            $problems[] = $key . ($filled
                ? ': only {firstname} and {lastname} are filled in'
                : ': no braces - {firstname} and {lastname} are filled in a heading and a text only');
        }
        if (Tools::strlen($text) > $max) {
            $problems[] = $key . ': ' . $max . ' characters at most, ' . Tools::strlen($text) . ' given';
        }

        return $text;
    }

    /**
     * An address a reader follows, checked: a full https address, of any
     * site. http is only taken for this shop, when the shop itself has no
     * SSL: any other would send a customer over a line anyone can read.
     *
     * @param mixed $value as given
     * @param string $key its name in the refusal
     * @param int $idShop
     * @param bool $required
     * @param array<int, string> $problems added to
     *
     * @return string empty when there is none or it is refused
     */
    private static function link($value, string $key, int $idShop, bool $required, array &$problems): string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            if ($required) {
                $problems[] = $key . ': required';
            }

            return '';
        }
        $url = is_string($value) ? trim($value) : '';
        $authority = $url === '' || strpbrk($url, '<>{}"\'') !== false || Tools::strlen($url) > self::URL_MAX ? null : SomcpHttp::authority($url);
        if ($authority === null) {
            $problems[] = $key . ': a full address starting with https://';

            return '';
        }
        if (stripos($url, 'https://') !== 0) {
            SomcpToolRegistry::getInstance();
            if ((bool) Configuration::get('PS_SSL_ENABLED', null, null, $idShop) || !in_array($authority, SomcpToolAuditPage::hosts($idShop), true)) {
                $problems[] = $key . ': a full address starting with https://';

                return '';
            }
        }

        return $url;
    }

    /**
     * The address of a picture, checked: a picture of this shop.
     *
     * Mail software loads a picture when the message is opened: from another
     * site, that site would learn who opened it and when. A picture from
     * elsewhere is brought onto the shop first (somcp_upload_marketing_image).
     *
     * @param mixed $value as given
     * @param string $key its name in the refusal
     * @param int $idShop
     * @param array<int, string> $problems added to
     *
     * @return string
     */
    private static function picture($value, string $key, int $idShop, array &$problems): string
    {
        if (!is_string($value) || trim($value) === '') {
            $problems[] = $key . ': required - the address of a picture of this shop, as somcp_upload_marketing_image answers it';

            return '';
        }
        $url = trim($value);
        SomcpToolRegistry::getInstance();
        $authority = strpbrk($url, '<>{}"\'') !== false || Tools::strlen($url) > self::URL_MAX ? null : SomcpHttp::authority($url);
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($authority === null || !in_array($authority, SomcpToolAuditPage::hosts($idShop), true)) {
            $problems[] = $key . ': a picture of this shop - put it on the shop with somcp_upload_marketing_image and give the address it answers';
        } elseif (preg_match('/\.(jpe?g|png|gif|webp)$/iD', $path) !== 1) {
            $problems[] = $key . ': a JPEG, PNG, GIF or WebP picture';
        } elseif ((bool) Configuration::get('PS_SSL_ENABLED', null, null, $idShop) && stripos($url, 'https://') !== 0) {
            $problems[] = $key . ': starts with https:// on this shop';
        }

        return $url;
    }

    /**
     * Puts a picture on the shop for the marketing e-mails and answers its
     * public address there, or null with the reason.
     *
     * Under img/cms, where PrestaShop keeps the pictures a merchant adds to
     * his pages: served by the shop itself, never emptied by a cache. Named
     * after what it holds, so the same banner brought twice is one file, and
     * nothing of the name comes from the call. It stays for good: a message
     * already sent keeps showing it.
     *
     * @param string $file a picture already checked, anywhere on the disk
     * @param int $idShop
     * @param string $reason set when it could not be kept
     * @param bool $held set to true when the shop already held this very picture, and nothing was written
     * @param string $kind what the picture is for, part of its name: mail, or chatbot for the icon of the chat
     *
     * @return string|null
     */
    public static function keepPicture(string $file, int $idShop, string &$reason, bool &$held = false, string $kind = 'mail'): ?string
    {
        $info = @getimagesize($file);
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $extension = is_array($info) ? ($extensions[(int) $info[2]] ?? null) : null;
        $hash = $extension === null ? false : hash_file('sha256', $file);
        if ($extension === null || !is_string($hash)) {
            $reason = 'it is not a JPEG, PNG, GIF or WebP image';

            return null;
        }
        $name = 'somcp-' . ($kind === 'chatbot' ? 'chatbot' : 'mail') . '-' . substr($hash, 0, 32) . '.' . $extension;
        $folder = _PS_IMG_DIR_ . 'cms/';
        $held = is_file($folder . $name);
        if ((!is_dir($folder) && !@mkdir($folder, 0755, true)) || (!$held && !@copy($file, $folder . $name))) {
            $reason = 'the shop could not write it under img/cms';

            return null;
        }
        // The domain the shop is served on, not the one of this request: a
        // scheduled task has none. Pictures sit under the shop's folder,
        // which several shops of a multistore share.
        $shop = new Shop($idShop);
        $secure = (bool) Configuration::get('PS_SSL_ENABLED', null, null, $idShop);

        return ($secure ? 'https://' . $shop->domain_ssl : 'http://' . $shop->domain) . '/' . ltrim((string) $shop->physical_uri, '/') . 'img/cms/' . $name;
    }

    /**
     * The address of the shop on one line, as Contact > Stores holds it,
     * in the format of its country. Empty when the shop gave no street and
     * no city: a country alone is no address.
     *
     * @param int $idShop
     *
     * @return string
     */
    private static function shopLine(int $idShop): string
    {
        $read = static function (string $key) use ($idShop): string {
            return trim((string) Configuration::get($key, null, null, $idShop));
        };
        if ($read('PS_SHOP_ADDR1') === '' && $read('PS_SHOP_CITY') === '') {
            return '';
        }
        // Shop::getAddress() reads the shop of the context: a message is
        // sent for the shop of the call.
        $address = new Address();
        $address->id_country = (int) ($read('PS_SHOP_COUNTRY_ID') ?: Configuration::get('PS_COUNTRY_DEFAULT', null, null, $idShop));
        $address->id_state = (int) $read('PS_SHOP_STATE_ID');
        $address->address1 = $read('PS_SHOP_ADDR1');
        $address->address2 = $read('PS_SHOP_ADDR2');
        $address->postcode = $read('PS_SHOP_CODE');
        $address->city = $read('PS_SHOP_CITY');
        $line = AddressFormat::generateAddress($address, ['avoid' => ['firstname', 'lastname', 'company', 'phone', 'phone_mobile', 'vat_number']], ' - ');

        return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $line)), ' -');
    }

    /**
     * Draws one part of the HTML of a message, with its values escaped.
     *
     * PrestaShop escapes every variable by itself on the shop side and not
     * in the back office, and its escape modifier steps aside where the
     * first does the work; a compiled template keeps whichever side met it
     * first. A message is sent from both sides, so the part is compiled
     * apart and drawn with the automatic escaping off: the modifier written
     * on each variable of the template is then the one that applies.
     *
     * @param array<string, mixed> $vars part, and what that part shows
     *
     * @return string
     */
    private static function draw(array $vars): string
    {
        $smarty = Somcp::legacyContext()->smarty;
        $escaping = $smarty->escape_html;
        $smarty->escape_html = false;
        try {
            $template = $smarty->createTemplate(_PS_MODULE_DIR_ . 'somcp/views/templates/front/mail_marketing.tpl', null, 'somcp_mail');
            $template->assign('somcp_mail', $vars);

            return trim((string) $template->fetch());
        } finally {
            $smarty->escape_html = $escaping;
        }
    }

    /**
     * The signature of an unsubscribe address. The shop is part of it, so the
     * link of one shop opens nothing on another.
     *
     * @param int $idCustomer
     * @param int $idShop
     *
     * @return string
     */
    private static function signature(int $idCustomer, int $idShop): string
    {
        return hash_hmac('sha256', 'unsubscribe|' . (int) $idCustomer . '|' . (int) $idShop, self::linkKey());
    }

    /**
     * The key the links are signed with, made the first time one is needed
     * and kept for all shops. Its own key, so that emptying it kills every
     * unsubscribe link at once and nothing else.
     *
     * @return string
     */
    private static function linkKey(): string
    {
        $key = (string) Configuration::getGlobalValue(self::LINK_KEY);
        if (strlen($key) < 32) {
            $key = SomcpRandom::token(32);
            Configuration::updateGlobalValue(self::LINK_KEY, $key);
        }

        return $key;
    }
}

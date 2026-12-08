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
 * somcp_list_newsletter_registrations - the newsletter registrations of the
 * Newsletter subscription module (ps_emailsubscription), as Search for
 * addresses and Newsletter registrations show them on its configuration
 * page: the customers who ticked the newsletter, then the visitors who
 * subscribed from the block without an account.
 *
 * The newsletter flag of a customer could be read, but the visitors
 * registered through the block were visible nowhere.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListNewsletterRegistrations
{
    /** As the list of the module, which shows 50 a page. */
    private const DEFAULT_LIMIT = 50;

    private const MAX_LIMIT = 100;

    private const KINDS = ['customer', 'visitor'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_list_newsletter_registrations',
            Somcp::t('List the newsletter registrations'),
            'Lists the newsletter registrations of the Newsletter subscription module (ps_emailsubscription), as '
                . 'Newsletter registrations on its configuration page shows them: the customers subscribed, then '
                . 'the visitors who subscribed from the newsletter block without an account. Filter on part of '
                . 'the e-mail address, as Search for addresses, or on one kind. Read the next page with offset '
                . 'rather than concluding from one page. Tells when the module is not installed or not enabled. '
                . 'Read only.',
            [
                'type' => 'object',
                'properties' => [
                    'email' => [
                        'type' => 'string',
                        'description' => 'Part of an e-mail address, as Email address to search: @example.com '
                            . 'keeps one domain.',
                    ],
                    'kind' => [
                        'type' => 'string',
                        'enum' => self::KINDS,
                        'description' => 'customer or visitor, to read one part of the list only. Both when left '
                            . 'out.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the '
                            . 'social titles; a code the shop does not have is refused. The shop default language '
                            . 'when left out.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'How many registrations to return, 50 by default and 100 at most.',
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'description' => 'How many to skip, to read the next page.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            // The scope of the customers, whose e-mail addresses these are.
            [SomcpScope::CUSTOMERS_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_get_newsletter_settings.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_EMAILSUBSCRIPTION);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idShop = Somcp::currentShopId();
        $errors = SomcpTool::unknownFields($arguments, ['email', 'kind', 'language', 'limit', 'offset']);
        if (array_key_exists('email', $arguments) && !is_string($arguments['email'])) {
            $errors[] = 'email: text, part of an e-mail address';
        }
        if (array_key_exists('kind', $arguments) && !in_array($arguments['kind'], self::KINDS, true)) {
            $errors[] = SomcpTool::oneOf('kind', self::KINDS);
        }
        $language = SomcpTool::readLanguage($arguments, $idShop);
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        $kind = $arguments['kind'] ?? null;
        $email = trim((string) ($arguments['email'] ?? ''));
        // The search of the page: the address contains the text.
        $like = $email === '' ? '' : " AND `email` LIKE '%" . pSQL($email) . "%'";
        $limit = self::limit($arguments);
        $offset = max(0, (int) ($arguments['offset'] ?? 0));

        // The module lists every shop together; the token's shop only here,
        // as every tool reads one shop.
        $customersWhere = 'c.`newsletter` = 1 AND c.`id_shop` = ' . $idShop
            . str_replace('`email`', 'c.`email`', $like);
        $visitorsWhere = 'e.`active` = 1 AND e.`id_shop` = ' . $idShop . str_replace('`email`', 'e.`email`', $like);

        $db = Db::getInstance();
        $customerCount = $kind === 'visitor' ? 0
            : (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'customer` c WHERE ' . $customersWhere);
        $visitorCount = $kind === 'customer' ? 0
            : (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'emailsubscription` e WHERE ' . $visitorsWhere);

        // The customers first, then the visitors, as the page shows them;
        // each part by its identifier, so pages never overlap.
        $rows = [];
        if ($offset < $customerCount) {
            foreach ($db->executeS(
                'SELECT c.`id_customer`, gl.`name` AS `social_title`, c.`lastname`, c.`firstname`, c.`email`,
                        c.`newsletter_date_add`, l.`iso_code`
                 FROM `' . _DB_PREFIX_ . 'customer` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'gender_lang` gl ON gl.`id_gender` = c.`id_gender` AND gl.`id_lang` = ' . (int) $idLang . '
                 LEFT JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = c.`id_lang`
                 WHERE ' . $customersWhere . '
                 ORDER BY c.`id_customer` ASC
                 LIMIT ' . $offset . ', ' . $limit
            ) ?: [] as $row) {
                $rows[] = [
                    'kind' => 'customer',
                    'id_customer' => (int) $row['id_customer'],
                    'social_title' => (string) $row['social_title'],
                    'lastname' => (string) $row['lastname'],
                    'firstname' => (string) $row['firstname'],
                    'email' => (string) $row['email'],
                    'language' => (string) $row['iso_code'],
                    'subscribed_on' => SomcpTool::isoDate($row['newsletter_date_add']),
                ];
            }
        }
        $left = $limit - count($rows);
        if ($left > 0 && $visitorCount > 0) {
            foreach ($db->executeS(
                'SELECT e.`id`, e.`email`, e.`newsletter_date_add`, l.`iso_code`
                 FROM `' . _DB_PREFIX_ . 'emailsubscription` e
                 LEFT JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = e.`id_lang`
                 WHERE ' . $visitorsWhere . '
                 ORDER BY e.`id` ASC
                 LIMIT ' . max(0, $offset - $customerCount) . ', ' . $left
            ) ?: [] as $row) {
                // The IP address and the referer stay out: the page does not
                // show them either.
                $rows[] = [
                    'kind' => 'visitor',
                    // The number the page writes after its N.
                    'id_registration' => (int) $row['id'],
                    'social_title' => '',
                    'lastname' => '',
                    'firstname' => '',
                    'email' => (string) $row['email'],
                    'language' => (string) $row['iso_code'],
                    'subscribed_on' => SomcpTool::isoDate($row['newsletter_date_add']),
                ];
            }
        }

        return SomcpTool::json([
            'registrations' => $rows,
            'returned' => count($rows),
            // So the assistant knows there is more instead of concluding from
            // one page that it has seen everything.
            'total_count' => $customerCount + $visitorCount,
            'offset' => $offset,
            'language' => $iso,
            'next' => 'Unsubscribe a customer with somcp_update_customer (newsletter false), a visitor with '
                . 'somcp_unsubscribe_newsletter_visitor (id_registration). The whole list as a CSV file: '
                . 'somcp_export_newsletter_addresses.',
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return int
     */
    private static function limit(array $arguments): int
    {
        $limit = isset($arguments['limit']) && is_numeric($arguments['limit']) ? (int) $arguments['limit'] : self::DEFAULT_LIMIT;

        return max(1, min(self::MAX_LIMIT, $limit));
    }
}

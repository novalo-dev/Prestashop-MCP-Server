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
 * somcp_export_newsletter_addresses - the newsletter addresses as a CSV file,
 * as the panel Export customers' addresses of the Newsletter subscription
 * module (ps_emailsubscription) and its button Export .CSV file, handed over
 * as a download_ref.
 *
 * The list tool reads the registrations a page at a time; a merchant who
 * moves to a mailing service wants the whole list as the module's file.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolExportNewsletterAddresses
{
    /** The answers of Newsletter subscribers, by the value the panel posts. */
    private const SUBSCRIBERS = ['all' => 0, 'with_account' => 1, 'without_account' => 2, 'non_subscribers' => 3];

    /** The answers of Partner offers subscribers, by the value the panel posts. */
    private const PARTNER_OFFERS = ['all' => 0, 'non_subscribers' => 1, 'subscribers' => 2];

    /** The columns of the module's file, in its order. */
    private const HEADER = ['id', 'shop_name', 'gender', 'lastname', 'firstname', 'email', 'subscribed', 'subscribed_on', 'iso_language'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_export_newsletter_addresses',
            Somcp::t('Export newsletter addresses'),
            'Exports the newsletter addresses of the Newsletter subscription module (ps_emailsubscription) as a '
                . 'CSV file, as its panel Export customers\' addresses and the button Export .CSV file: same '
                . 'filters and columns, for the token\'s shop. Answers a '
                . 'download_ref to hand to somcp_download_file, kept 15 minutes. Visitors registered without an '
                . 'account have no address and no partner offers answer, so a country or Partner offers '
                . 'non-subscribers leaves them out, as the module does (visitors_left_out). Tells when the '
                . 'module is not installed or not enabled. Changes nothing in the shop.',
            [
                'type' => 'object',
                'properties' => [
                    'id_country' => [
                        'type' => 'integer',
                        'description' => 'Customers\' country: only the customers with an address in this country, '
                            . 'as somcp_list_countries answers id_country. All countries when left out or 0.',
                    ],
                    'subscribers' => [
                        'type' => 'string',
                        'enum' => array_keys(self::SUBSCRIBERS),
                        'description' => 'Newsletter subscribers: all (All subscribers, the default), with_account '
                            . '(Subscribers with account), without_account (Subscribers without account) or '
                            . 'non_subscribers (Non-subscribers).',
                    ],
                    'partner_offers' => [
                        'type' => 'string',
                        'enum' => array_keys(self::PARTNER_OFFERS),
                        'description' => 'Partner offers subscribers: all (All customers, the default), subscribers '
                            . '(Partner offers subscribers) or non_subscribers (Partner offers non-subscribers).',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, for the '
                            . 'social titles; a code the shop does not have is refused. The shop default language '
                            . 'when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            // The scope of the customers, whose e-mail addresses these are.
            [SomcpScope::CUSTOMERS_READ],
            [self::class, 'handle'],
            // The panel is on the module's configuration page, opened from
            // Module Manager, as somcp_list_newsletter_registrations.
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every problem in one answer.
        $errors = SomcpTool::unknownFields($arguments, ['id_country', 'subscribers', 'partner_offers', 'language']);

        $idCountry = 0;
        $countryGiven = array_key_exists('id_country', $arguments)
            && !in_array($arguments['id_country'], [0, '0', null], true);
        if ($countryGiven) {
            $idCountry = SomcpTool::id($arguments, 'id_country');
            if ($idCountry === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_country');
            } elseif (!(bool) Db::getInstance()->getValue(
                'SELECT 1 FROM `' . _DB_PREFIX_ . 'country_shop` WHERE `id_country` = ' . $idCountry . ' AND `id_shop` = ' . $idShop
            )) {
                // Only a country of the token's shop, as somcp_list_countries lists them.
                $errors[] = SomcpTool::notFound('id_country', 'country', $idCountry, 'somcp_list_countries');
            }
        }
        $subscribers = $arguments['subscribers'] ?? 'all';
        if (!is_string($subscribers) || !isset(self::SUBSCRIBERS[$subscribers])) {
            $errors[] = SomcpTool::oneOf('subscribers', array_keys(self::SUBSCRIBERS));
            $subscribers = 'all';
        }
        $partnerOffers = $arguments['partner_offers'] ?? 'all';
        if (!is_string($partnerOffers) || !isset(self::PARTNER_OFFERS[$partnerOffers])) {
            $errors[] = SomcpTool::oneOf('partner_offers', array_keys(self::PARTNER_OFFERS));
            $partnerOffers = 'all';
        }
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('exported', $errors);
        }
        [$idLang, $iso] = $language;
        $who = self::SUBSCRIBERS[$subscribers];
        $optin = self::PARTNER_OFFERS[$partnerOffers];
        $filters = [
            'id_country' => $idCountry,
            'subscribers' => $subscribers,
            'partner_offers' => $partnerOffers,
            'language' => $iso,
        ];

        $db = Db::getInstance();
        $shopName = (string) $db->getValue('SELECT `name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `id_shop` = ' . $idShop);
        $rows = [];
        $customers = 0;
        $visitors = 0;

        // The customers, as getCustomers() of the module selects them.
        if ($who !== 2) {
            $where = 'c.`id_shop` = ' . $idShop . ' AND c.`newsletter` = ' . ($who === 3 ? 0 : 1);
            if ($optin !== 0) {
                $where .= ' AND c.`optin` = ' . ($optin === 1 ? 0 : 1);
            }
            if ($idCountry > 0) {
                $where .= ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'address` a WHERE a.`deleted` = 0'
                    . ' AND a.`id_customer` = c.`id_customer` AND a.`id_country` = ' . $idCountry . ')';
            }
            foreach ($db->executeS(
                'SELECT c.`id_customer`, gl.`name` AS `gender`, c.`lastname`, c.`firstname`, c.`email`,
                        c.`newsletter`, c.`newsletter_date_add`, l.`iso_code`
                 FROM `' . _DB_PREFIX_ . 'customer` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'gender_lang` gl ON gl.`id_gender` = c.`id_gender` AND gl.`id_lang` = ' . (int) $idLang . '
                 LEFT JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = c.`id_lang`
                 WHERE ' . $where . '
                 ORDER BY c.`id_customer` ASC'
            ) ?: [] as $row) {
                $rows[] = [
                    (string) $row['id_customer'], $shopName, (string) $row['gender'], (string) $row['lastname'],
                    (string) $row['firstname'], (string) $row['email'], (string) $row['newsletter'],
                    (string) $row['newsletter_date_add'], (string) $row['iso_code'],
                ];
                ++$customers;
            }
        }

        // A visitor has no address and gave no partner offers answer: the
        // module leaves visitors out as soon as either filter asks for one.
        $visitorsWanted = $who === 0 || $who === 2;
        $visitorsLeftOut = $visitorsWanted && ($idCountry > 0 || $optin === 1);
        if ($visitorsWanted && !$visitorsLeftOut) {
            foreach ($db->executeS(
                'SELECT e.`id`, e.`email`, e.`active`, e.`newsletter_date_add`, l.`iso_code`
                 FROM `' . _DB_PREFIX_ . 'emailsubscription` e
                 LEFT JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = e.`id_lang`
                 WHERE e.`active` = 1 AND e.`id_shop` = ' . $idShop . '
                 ORDER BY e.`id` ASC'
            ) ?: [] as $row) {
                // The N the module writes before a visitor's number.
                $rows[] = [
                    'N' . (int) $row['id'], $shopName, '', '', '', (string) $row['email'], (string) $row['active'],
                    (string) $row['newsletter_date_add'], (string) $row['iso_code'],
                ];
                ++$visitors;
            }
        }

        $summary = 'subscribers ' . $subscribers . ', partner_offers ' . $partnerOffers . ', id_country ' . $idCountry . ', '
            . count($rows) . ' rows';
        if ($rows === []) {
            return SomcpTool::json([
                'exported' => false,
                'count' => 0,
                'customers' => 0,
                'visitors' => 0,
                'visitors_left_out' => $visitorsLeftOut,
                'filters' => $filters,
                'message' => 'No customers found with these filters!',
            ]);
        }

        $id = self::keep($rows);
        if ($id === '') {
            SomcpLogger::log('newsletter_export_failed', SomcpLogger::OUTCOME_FAILURE, $summary, '', $idEmployee);

            return SomcpTool::text('The addresses could not be exported: the file could not be kept.', true);
        }
        $path = rtrim((string) _PS_ROOT_DIR_, '/\\') . '/' . SomcpDownload::EXPORTS . $id . '.csv';
        $reference = SomcpDownload::reference('newsletter_export', $id, $idEmployee, $idShop);
        // The filters and the count only: an address is personal data.
        SomcpLogger::log('newsletter_exported', SomcpLogger::OUTCOME_SUCCESS, $summary, '', $idEmployee);

        return SomcpTool::json([
            'exported' => true,
            'count' => count($rows),
            'customers' => $customers,
            'visitors' => $visitors,
            'visitors_left_out' => $visitorsLeftOut,
            'filters' => $filters,
            'file' => [SomcpDownload::ARG_REF => $reference[SomcpDownload::ARG_REF]],
            'bytes' => (int) @filesize($path),
            'expires_at' => $reference['expires_at'],
            'then' => 'somcp_download_file with this download_ref',
        ]);
    }

    /**
     * Writes the rows as the module's file and keeps it for one download.
     *
     * fputcsv() quotes a value holding a semicolon or a quote, where the
     * module's own implode() would shift the columns of that row.
     *
     * @param array<int, array<int, string>> $rows
     *
     * @return string the id of the kept file, empty when it could not be kept
     */
    private static function keep(array $rows): string
    {
        $file = tempnam((string) _PS_CACHE_DIR_, 'somcp');
        if ($file === false) {
            return '';
        }
        $handle = @fopen($file, 'wb');
        if ($handle === false) {
            @unlink($file);

            return '';
        }
        $written = fputcsv($handle, self::HEADER, ';', '"', '') !== false;
        foreach ($rows as $row) {
            $written = $written && fputcsv($handle, $row, ';', '"', '') !== false;
        }
        fclose($handle);
        $id = $written ? SomcpDownload::keepExport($file, 'csv') : '';
        if ($id === '') {
            @unlink($file);
        }

        return $id;
    }
}

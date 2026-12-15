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
 * somcp_send_marketing_email - sends one marketing message to one customer
 * of the shop, from the shop's own mail.
 *
 * PrestaShop has no screen for this: it sends the e-mails about an order and
 * leaves the newsletter to another service. One call writes to one customer;
 * the same call for each customer makes a campaign, and a scheduled task of
 * the assistant an automated message. Everything that decides who gets a
 * message, once, with a way out, is SomcpMailing's: this tool checks the
 * call and says what became of the message.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolSendMarketingEmail
{
    /** The longest subject, in characters. */
    private const SUBJECT_MAX = 120;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_send_marketing_email',
            Somcp::t('Send a marketing e-mail to a customer'),
            'Sends one marketing message to one customer, from the shop\'s mail, in the look of its e-mails, with a '
                . 'link to unsubscribe. Only a customer who ticked Newsletter gets it, once per event_key: sent false '
                . 'with a reason (already_sent, not_allowed, hourly_cap) is a normal answer, go on to the next '
                . 'customer. It leaves for good: show the merchant one preview and have him approve the message '
                . 'before the first send. Keep one event_key per message, never a new one to send it again. Not for '
                . 'a message about an order: PrestaShop sends those, and Customer Service answers them.',
            [
                'type' => 'object',
                'properties' => [
                    'id_customer' => [
                        'type' => 'integer',
                        'description' => 'The customer, the id_customer of somcp_search_customers. His address is read '
                            . 'from his account.',
                    ],
                    'event_key' => [
                        'type' => 'string',
                        'description' => 'What this message is, the same for everyone who gets it: <kind>:<name or id>, '
                            . 'as campaign:spring-sale or abandoned_cart:42. Lower-case letters, digits, _, - and . only.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of the language the texts are written in. It must be the '
                            . 'customer\'s: a refusal names it.',
                    ],
                    'subject' => [
                        'type' => 'string',
                        'description' => 'Plain text on one line, 120 characters at most, without <, >, { nor }.',
                    ],
                    'heading' => [
                        'type' => 'string',
                        'description' => 'Optional title, plain text, 150 characters at most. {firstname} and '
                            . '{lastname} are filled in.',
                    ],
                    'message' => [
                        'type' => 'string',
                        'description' => 'Plain text, 5000 characters at most, never HTML. An empty line starts a '
                            . 'paragraph. {firstname} and {lastname} are filled in.',
                    ],
                    'button' => [
                        'type' => 'object',
                        'properties' => [
                            'label' => ['type' => 'string', 'description' => 'Plain text, 60 characters at most.'],
                            'url' => ['type' => 'string', 'description' => 'A full address of a page of this shop.'],
                        ],
                        'required' => ['label', 'url'],
                        'additionalProperties' => false,
                        'description' => 'Optional, the one link of the message, to a page of this shop.',
                    ],
                    'preview' => [
                        'type' => 'boolean',
                        'description' => 'true checks everything and answers the subject and the text as the customer '
                            . 'will read them: nothing is sent nor written.',
                    ],
                ],
                'required' => ['id_customer', 'event_key', 'language', 'subject', 'message'],
                'additionalProperties' => false,
            ],
            [SomcpScope::SALES_WRITE],
            [self::class, 'handle'],
            // Writing to a customer is acting on his account: the edit right
            // of the customers page.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminCustomers')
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
        $idShop = Somcp::currentShopId();

        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where no message is sent. Nothing was sent.', true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['id_customer', 'event_key', 'language', 'subject', 'heading', 'message', 'button', 'preview']);

        $customer = null;
        $idCustomer = SomcpTool::id($arguments, 'id_customer');
        if (!array_key_exists('id_customer', $arguments) || $arguments['id_customer'] === null) {
            $errors[] = 'id_customer: required - find it with somcp_search_customers';
        } elseif ($idCustomer === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_customer');
        } else {
            $customer = new Customer($idCustomer);
            // A customer of a shop that does not share its customers with
            // this one is not a customer of this shop.
            $shops = array_map('intval', Shop::getSharedShops($idShop, Shop::SHARE_CUSTOMER) ?: [$idShop]);
            if (!Validate::isLoadedObject($customer) || !in_array((int) $customer->id_shop, $shops, true)) {
                $errors[] = SomcpTool::notFound('id_customer', 'customer', $idCustomer, 'somcp_search_customers');
                $customer = null;
            }
        }

        $eventKey = $arguments['event_key'] ?? null;
        if ($eventKey === null) {
            $errors[] = 'event_key: required - <kind>:<name or id>, as campaign:spring-sale';
        } elseif (!is_string($eventKey) || !SomcpMailing::isValidEventKey($eventKey)) {
            $errors[] = 'event_key: <kind>:<name or id>, lower-case letters, digits, _, - and . only';
            $eventKey = null;
        }

        // The language of his account, or the shop's default when the shop
        // no longer serves that one.
        $languages = SomcpTool::activeLanguages($idShop);
        $idLang = 0;
        if ($customer !== null) {
            $idLang = isset($languages[(int) $customer->id_lang]) ? (int) $customer->id_lang : (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        }
        $reads = $languages[$idLang] ?? null;
        $language = $arguments['language'] ?? null;
        if ($language === null || $language === '') {
            $errors[] = 'language: required - the ISO code of the language the texts are written in'
                . ($reads !== null ? ', ' . $reads . ' for this customer' : '');
        } elseif (!is_string($language)) {
            $errors[] = 'language: an ISO code';
        } elseif ($reads !== null && Tools::strtolower(trim($language)) !== Tools::strtolower($reads)) {
            $errors[] = 'language: this customer reads ' . $reads . ' - write the message in that language';
        } elseif ($reads === null && !in_array(Tools::strtolower(trim($language)), array_map('strtolower', $languages), true)) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }

        $subject = $arguments['subject'] ?? null;
        if ($subject === null || (is_string($subject) && trim($subject) === '')) {
            $errors[] = 'subject: required';
        } elseif (!is_string($subject)) {
            $errors[] = 'subject: a text';
        } else {
            $subject = trim($subject);
            if (strpbrk($subject, "<>{}\r\n") !== false) {
                $errors[] = 'subject: plain text on one line, without <, >, { nor }';
            }
            if (Tools::strlen($subject) > self::SUBJECT_MAX) {
                $errors[] = 'subject: ' . self::SUBJECT_MAX . ' characters at most, ' . Tools::strlen($subject) . ' given';
            }
        }

        $content = SomcpMailing::content(array_intersect_key($arguments, ['heading' => 1, 'message' => 1, 'button' => 1]), $idShop, $errors);

        $preview = false;
        if (array_key_exists('preview', $arguments) && $arguments['preview'] !== null) {
            if (!is_bool($arguments['preview'])) {
                $errors[] = 'preview: true or false';
            } else {
                $preview = $arguments['preview'];
            }
        }

        if ($errors !== [] || $customer === null || $eventKey === null || $content === null || !is_string($subject) || $reads === null) {
            return SomcpTool::refused('sent', $errors !== [] ? $errors : [SomcpTool::languageProblem($idShop)]);
        }

        // Said before anything else: PrestaShop would answer that every
        // message left, and none would.
        if ((int) Configuration::get('PS_MAIL_METHOD', null, null, $idShop) === Mail::METHOD_DISABLE) {
            return SomcpTool::text('The shop sends no e-mail: Advanced Parameters > E-mail is on Never send emails. Nothing was sent.', true);
        }

        // Who does not get it is an answer, not an error: a batch or a
        // scheduled task goes on to the next customer.
        $cap = SomcpMailing::hourlyCap($idShop);
        $skipped = null;
        $why = SomcpMailing::mayReceive($idCustomer, $idShop);
        if (SomcpMailing::alreadySent($idCustomer, $idShop, $eventKey)) {
            $skipped = ['reason' => 'already_sent'];
        } elseif ($why !== null) {
            $skipped = ['reason' => 'not_allowed', 'detail' => $why];
        } elseif (SomcpMailing::sentLastHour($idShop) >= $cap) {
            $skipped = ['reason' => 'hourly_cap', 'cap' => $cap, 'retry_after' => SomcpMailing::retryAfter($idShop)];
        }
        $base = ['id_customer' => $idCustomer, 'event_key' => $eventKey, 'language' => $reads];

        if ($preview) {
            $vars = SomcpMailing::templateVars($content, $customer, $idShop, $idLang);

            return SomcpTool::json(['sent' => false, 'preview' => true, 'would_send' => $skipped === null] + ($skipped ?? []) + $base + [
                'subject' => self::asRead($subject, $idShop),
                // The parts the message has, an empty heading or button left out.
                'text' => implode("\n\n", array_filter(
                    [$vars['{heading_txt}'], $vars['{message_txt}'], $vars['{button_txt}']],
                    static function (string $part): bool {
                        return $part !== '';
                    }
                )),
            ]);
        }
        if ($skipped !== null) {
            return SomcpTool::json(['sent' => false] + $skipped + $base);
        }

        switch (SomcpMailing::send($customer, $idShop, $idLang, $eventKey, $subject, $content)) {
            case 'sent':
                return SomcpTool::json(['sent' => true, 'id_send' => SomcpMailing::sendOf($idCustomer, $idShop, $eventKey)] + $base + [
                    'left_this_hour' => max(0, $cap - SomcpMailing::sentLastHour($idShop)),
                ]);
            case 'already_sent':
                // Another call sent it between the check above and the send.
                return SomcpTool::json(['sent' => false, 'reason' => 'already_sent'] + $base);
            case 'stopped':
                return SomcpTool::text('The message did not leave: a module of the shop stopped it. Nothing was sent.', true);
            default:
                return SomcpTool::text('The mail server of the shop refused the message. Test it on Advanced Parameters > E-mail before calling again. Nothing was sent.', true);
        }
    }

    /**
     * The subject as the customer reads it: PrestaShop 8 always puts the
     * name of the shop before it, PrestaShop 9 when Advanced Parameters >
     * E-mail says so.
     *
     * @param string $subject
     * @param int $idShop
     *
     * @return string
     */
    private static function asRead(string $subject, int $idShop): string
    {
        $prefixed = version_compare(_PS_VERSION_, '9.0.0', '<') || (bool) Configuration::get('PS_MAIL_SUBJECT_PREFIX');

        return $prefixed ? '[' . strip_tags((string) Configuration::get('PS_SHOP_NAME', null, null, $idShop)) . '] ' . $subject : $subject;
    }
}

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
 * somcp_update_credit_slip_settings - changes the block Credit slip options
 * of Orders > Credit Slips, as its Save does: the prefix the credit slips
 * carry, per language.
 *
 * The prefix has to be right before the first refund: without this write an
 * assistant could only send the merchant to the page. Written for the
 * token's shop, as CreditSlipOptionsConfiguration writes for the shop of the
 * context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The read compared with and given back, the text rules of the invoice
// options, and the languages rule every tool with texts shares.
require_once __DIR__ . '/SomcpToolGetCreditSlipSettings.php';
require_once __DIR__ . '/SomcpToolUpdateInvoiceSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateCreditSlipSettings
{
    /**
     * @var array<int, string> what somcp_get_credit_slip_settings works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_credit_slip_settings',
            Somcp::t('Change the credit slip options'),
            'Changes the block Credit slip options of Orders > Credit Slips, as its Save: the Credit slip prefix '
                . 'in each language given, the text printed before the number of every credit slip. The slips '
                . 'already issued take the new prefix too, since their PDF reads it each time it is drawn. What '
                . 'somcp_get_credit_slip_settings returns can be given back and changes nothing. Show the '
                . 'merchant the change and ask before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'credit_slip_prefix' => [
                        'type' => ['object', 'string'],
                        'description' => 'Credit slip prefix, one line of plain text per ISO code, for example '
                            . '{"en": "#CS"}, or one text with one language; empty is accepted. A language left '
                            . 'out keeps its prefix.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes of the languages the prefix is given in, among the active '
                            . 'languages of the shop. All of them by default; the others keep their values.',
                    ],
                    'next' => [
                        'description' => 'As somcp_get_credit_slip_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                ],
                'required' => ['credit_slip_prefix'],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Save of Credit slip options on Orders > Credit Slips takes the
            // edit right of AdminSlip.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminSlip')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(['credit_slip_prefix', 'languages'], self::COMPUTED));
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }
        if (!array_key_exists('credit_slip_prefix', $arguments)) {
            $errors[] = 'credit_slip_prefix: required, one text per language (' . implode(', ', $languages['filled']) . ')';
        }
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments) && $arguments[$field] !== SomcpToolGetCreditSlipSettings::NEXT) {
                $errors[] = $field . ': worked out by the shop, so it is not written here - give it back as read or leave it out';
            }
        }

        // Every active language, so a prefix not given is known and kept.
        $current = SomcpToolGetCreditSlipSettings::settings($idShop, SomcpTool::activeLanguages($idShop));
        $stored = is_array($current['credit_slip_prefix']) ? $current['credit_slip_prefix'] : [];
        $changes = [];
        $written = [];
        $texts = SomcpToolCreateProduct::texts($arguments, 'credit_slip_prefix', 'credit_slip_prefix', $languages, $errors);
        foreach ($texts ?? [] as $idLang => $text) {
            $iso = $languages['filled'][$idLang];
            $old = $stored[$iso] ?? '';
            if ($text === $old) {
                continue;
            }
            // The page offers a single-line field, as Invoice prefix.
            $problem = SomcpToolUpdateInvoiceSettings::textProblem('credit_slip_prefix', $iso, $text, false);
            if ($problem !== null) {
                $errors[] = $problem;
                continue;
            }
            $written[$idLang] = $text;
            $changes[] = ['field' => 'credit_slip_prefix', 'language' => $iso, 'old' => $old, 'new' => $text];
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The credit slip options already hold every value given. Nothing was written.',
                'settings' => SomcpToolGetCreditSlipSettings::settings($idShop, $languages['filled']),
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($written, $changes, $idShop, $idEmployee, $languages): array {
            return self::apply($written, $changes, $idShop, $idEmployee, $languages['filled']);
        });
    }

    /**
     * Writes the prefixes that change for the token's shop only, never the
     * global value nor the other shops of its group, and answers with what
     * was stored.
     *
     * @param array<int, string> $written the prefixes to write, by id_lang
     * @param array<int, array<string, mixed>> $changes
     * @param int $idShop
     * @param int $idEmployee
     * @param array<int, string> $filled the languages the settings are answered in
     *
     * @return array<string, mixed>
     */
    private static function apply(array $written, array $changes, int $idShop, int $idEmployee, array $filled): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        try {
            $done = SomcpToolUpdateInvoiceSettings::storeTexts('PS_CREDIT_SLIP_PREFIX', $written, $idShopGroup, $idShop);
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('credit_slip_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'credit slip settings: credit_slip_prefix', '', $idEmployee);

            return SomcpTool::text(
                'The credit slip options could not be changed. Read them with somcp_get_credit_slip_settings before calling again.',
                true
            );
        }

        // A fresh shop has no row for the prefix, so the core never learnt it
        // is kept per language: reloaded from the database, the answer reads
        // as the next page will, as somcp_update_invoice_settings does.
        Configuration::loadConfiguration();

        // The field name only: the texts stay out of the log, which keeps no
        // merchant text.
        SomcpLogger::log('credit_slip_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'credit slip settings: credit_slip_prefix', '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $changes,
            'settings' => SomcpToolGetCreditSlipSettings::settings($idShop, $filled),
        ]);
    }
}

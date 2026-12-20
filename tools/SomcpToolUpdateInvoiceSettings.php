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
 * somcp_update_invoice_settings - changes the block Invoice options of
 * Orders > Invoices, as its Save does, for the fields given only.
 *
 * somcp_generate_order_invoice refuses while invoices are off, and the
 * prefix, numbering and legal texts have to be right before the first
 * invoice: without this write an assistant could only send the merchant to
 * the page. Written for the token's shop, as the form writes for the shop of
 * the context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The options read and given back, and the languages, texts and numbers
// rules every tool with such fields shares.
require_once __DIR__ . '/SomcpToolGetInvoiceSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateInvoiceSettings
{
    /**
     * @var array<string, string> the switches, by field, with their configuration keys
     */
    private const SWITCHES = [
        'invoices_enabled' => 'PS_INVOICE',
        'tax_breakdown' => 'PS_INVOICE_TAXES_BREAKDOWN',
        'product_images' => 'PS_PDF_IMG_INVOICE',
        'add_current_year' => 'PS_INVOICE_USE_YEAR',
        'reset_number_annually' => 'PS_INVOICE_RESET',
        'pdf_disk_cache' => 'PS_PDF_USE_CACHE',
    ];

    /**
     * @var array<string, string> the texts per language, by field, with their configuration keys
     */
    private const TEXTS = [
        'invoice_prefix' => 'PS_INVOICE_PREFIX',
        'legal_free_text' => 'PS_INVOICE_LEGAL_FREE_TEXT',
        'footer_text' => 'PS_INVOICE_FREE_TEXT',
    ];

    /**
     * @var array<int, string> what somcp_get_invoice_settings works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['next_invoice_number', 'invoice_models', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $switch = static function (string $label, string $role): array {
            return ['type' => 'boolean', 'description' => $label . ': ' . $role . ' true or false.'];
        };
        $text = static function (string $label, string $example, string $kind = 'one line of plain text'): array {
            return [
                'type' => ['object', 'string'],
                'description' => $label . ', ' . $kind . ' per ISO code, for example {"en": "'
                    . $example . '"}, or one text with one language; empty is accepted. A language left out '
                    . 'keeps its text.',
            ];
        };

        return new SomcpTool(
            'somcp_update_invoice_settings',
            Somcp::t('Change the invoice options'),
            'Changes the block Invoice options of Orders > Invoices, as its Save, for the fields given only: the '
                . 'switches, the prefix, legal free text and footer text per language, the numbering and the '
                . 'invoice model. Ask the merchant before turning invoices_enabled off: the orders that follow '
                . 'get no invoice and somcp_generate_order_invoice refuses. invoice_number above 0 is a '
                . 'one-time start: the next invoice takes it, then the shop sets it back to 0. What '
                . 'somcp_get_invoice_settings returns can be given back. Show the merchant the change and ask '
                . 'before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'invoices_enabled' => $switch('Enable invoices', 'whether orders get an invoice.'),
                    'tax_breakdown' => $switch('Enable tax breakdown', 'whether the invoice details each tax rate.'),
                    'product_images' => $switch('Enable product image', 'whether the invoice shows the product pictures.'),
                    'invoice_prefix' => $text('Invoice prefix', '#IN'),
                    'add_current_year' => $switch('Add current year to invoice number', 'whether the number carries the year.'),
                    'reset_number_annually' => $switch('Reset sequential invoice number at the beginning of the year', 'whether numbering starts again each year.'),
                    'year_position' => [
                        'type' => 'string',
                        'enum' => SomcpToolGetInvoiceSettings::YEAR_POSITIONS,
                        'description' => 'Position of the year date: after or before the sequential number.',
                    ],
                    'invoice_number' => [
                        'type' => 'integer',
                        'description' => 'Invoice number: the number the next invoice starts from, above '
                            . 'next_invoice_number of the read; 0 keeps the current numbering.',
                    ],
                    'legal_free_text' => $text('Legal free text', 'VAT 12345', 'plain text, line breaks kept,'),
                    'footer_text' => $text('Footer text', 'Thank you'),
                    'invoice_model' => [
                        'type' => 'string',
                        'description' => 'Invoice model: one of invoice_models of somcp_get_invoice_settings.',
                    ],
                    'pdf_disk_cache' => $switch('Use the disk as cache for PDF invoices', 'whether PDF invoices are built on disk.'),
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes of the languages the texts are given in, among the active '
                            . 'languages of the shop. All of them by default; the others keep their values.',
                    ],
                    'next_invoice_number' => [
                        'description' => 'As somcp_get_invoice_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                    'invoice_models' => [
                        'description' => 'As somcp_get_invoice_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                    'next' => [
                        'description' => 'As somcp_get_invoice_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Save of Invoice options on Orders > Invoices takes the edit
            // right of AdminInvoices.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminInvoices')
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
        $errors = SomcpTool::unknownFields(
            $arguments,
            array_merge(
                array_keys(self::SWITCHES),
                array_keys(self::TEXTS),
                ['year_position', 'invoice_number', 'invoice_model', 'languages'],
                self::COMPUTED
            )
        );
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }

        // Every active language, so a text not given is known and kept.
        $current = SomcpToolGetInvoiceSettings::settings($idShop, SomcpTool::activeLanguages($idShop));
        $current['next'] = SomcpToolGetInvoiceSettings::NEXT;
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments) && $arguments[$field] !== $current[$field]) {
                $errors[] = $field . ': worked out by the shop, so it is not written here - give it back as read or leave it out';
            }
        }

        $plan = self::plan($arguments, $languages, $current, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The invoice options already hold every value given. Nothing was written.',
                'settings' => SomcpToolGetInvoiceSettings::settings($idShop, $languages['filled']),
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($plan, $idShop, $idEmployee, $languages): array {
            return self::apply($plan, $idShop, $idEmployee, $languages['filled']);
        });
    }

    /**
     * What the call changes, each value checked as the form checks it; every
     * reason the call is refused goes to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param array<string, mixed> $current the read of every active language
     * @param array<int, string> $errors
     *
     * @return array{changes: array<int, array<string, mixed>>, single: array<string, int|string>, texts: array<string, array<int, string>>}
     */
    private static function plan(array $arguments, array $languages, array $current, array &$errors): array
    {
        $plan = ['changes' => [], 'single' => [], 'texts' => []];

        foreach (self::SWITCHES as $field => $key) {
            if (!array_key_exists($field, $arguments)) {
                continue;
            }
            if (!is_bool($arguments[$field])) {
                $errors[] = $field . ': true or false';
            } elseif ($arguments[$field] !== $current[$field]) {
                // Stored as 1 or 0, as the form's booleans end up stored.
                $plan['single'][$key] = $arguments[$field] ? 1 : 0;
                $plan['changes'][] = ['field' => $field, 'old' => $current[$field], 'new' => $arguments[$field]];
            }
        }

        if (array_key_exists('year_position', $arguments)) {
            $position = array_search($arguments['year_position'], SomcpToolGetInvoiceSettings::YEAR_POSITIONS, true);
            if (!is_string($arguments['year_position']) || $position === false) {
                $errors[] = 'year_position: ' . implode(' or ', SomcpToolGetInvoiceSettings::YEAR_POSITIONS);
            } elseif ($arguments['year_position'] !== $current['year_position']) {
                $plan['single']['PS_INVOICE_YEAR_POS'] = (int) $position;
                $plan['changes'][] = ['field' => 'year_position', 'old' => $current['year_position'], 'new' => $arguments['year_position']];
            }
        }

        if (array_key_exists('invoice_number', $arguments)) {
            $number = SomcpToolCreateProduct::integer($arguments['invoice_number']);
            $next = (int) $current['next_invoice_number'];
            if ($number === null || $number < 0) {
                $errors[] = 'invoice_number: a whole number, 0 or more';
            } elseif ($number !== $current['invoice_number']) {
                // The rule of InvoiceOptionsDataProvider::validate(): a start
                // number is only taken above the numbers already used.
                if ($number > 0 && $number <= $next) {
                    $errors[] = 'invoice_number: must be 0 or above ' . $next . ' - the core refuses a number already used (Invalid invoice number.)';
                } else {
                    $plan['single']['PS_INVOICE_START_NUMBER'] = $number;
                    $plan['changes'][] = ['field' => 'invoice_number', 'old' => $current['invoice_number'], 'new' => $number];
                }
            }
        }

        if (array_key_exists('invoice_model', $arguments)) {
            $models = SomcpToolGetInvoiceSettings::models();
            if (!is_string($arguments['invoice_model']) || !in_array($arguments['invoice_model'], $models, true)) {
                $errors[] = 'invoice_model: one of ' . implode(', ', $models);
            } elseif ($arguments['invoice_model'] !== $current['invoice_model']) {
                $plan['single']['PS_INVOICE_MODEL'] = $arguments['invoice_model'];
                $plan['changes'][] = ['field' => 'invoice_model', 'old' => $current['invoice_model'], 'new' => $arguments['invoice_model']];
            }
        }

        foreach (self::TEXTS as $field => $key) {
            $stored = is_array($current[$field]) ? $current[$field] : [];
            $texts = SomcpToolCreateProduct::texts($arguments, $field, $field, $languages, $errors);
            foreach ($texts ?? [] as $idLang => $text) {
                $iso = $languages['filled'][$idLang];
                $old = $stored[$iso] ?? '';
                if ($field === 'legal_free_text') {
                    // The page's Save stores its lines with \n alone: any other
                    // break is brought to it, so the text read back compares
                    // equal whatever the client sent.
                    $text = str_replace(["\r\n", "\r"], "\n", $text);
                }
                if ($text === $old) {
                    continue;
                }
                $problem = self::textProblem($field, $iso, $text, $field === 'legal_free_text');
                if ($problem !== null) {
                    $errors[] = $problem;
                    continue;
                }
                $plan['texts'][$key][$idLang] = $text;
                $plan['changes'][] = ['field' => $field, 'language' => $iso, 'old' => $old, 'new' => $text];
            }
        }

        return $plan;
    }

    /**
     * Why a text of a settings block cannot be stored as given, or null.
     *
     * Public so every block of PDF options with texts per language (the
     * credit slip and delivery slip prefixes) refuses what its Save would
     * alter by the same rule, rather than a copy that could drift.
     *
     * @param string $field the field as the tool names it
     * @param string $iso the language of the text
     * @param string $text
     * @param bool $multiline whether the page offers a field of several lines
     *
     * @return string|null
     */
    public static function textProblem(string $field, string $iso, string $text, bool $multiline): ?string
    {
        // Saved without HTML, as the form saves it, pSQL() strips the tags:
        // refused rather than stored otherwise than given. It keeps a line
        // break, since Db::escape() escapes it before nl2br() could see it,
        // so only the single-line fields of the page refuse one.
        if (strpbrk($text, '<>') !== false) {
            return $field . ' (' . $iso . '): plain text without tags - the shop removes tags when it saves';
        }
        if (!$multiline && strpbrk($text, "\r\n") !== false) {
            return $field . ' (' . $iso . '): one line - the page offers a single-line field';
        }

        return null;
    }

    /**
     * Writes texts of a configuration key kept per language for one shop,
     * the languages not written keeping their stored values.
     *
     * Public so every settings block with texts per language writes them the
     * same way, for the shop of the token only.
     *
     * @param string $key the configuration key
     * @param array<int, string> $written the texts to write, by id_lang
     * @param int $idShopGroup
     * @param int $idShop
     *
     * @return bool
     */
    public static function storeTexts(string $key, array $written, int $idShopGroup, int $idShop): bool
    {
        // Every language with its stored value, the ones written replaced,
        // so a language left out keeps its text.
        $all = [];
        foreach (Language::getIDs(false) as $id) {
            $all[(int) $id] = (string) Configuration::get($key, (int) $id, $idShopGroup, $idShop);
        }

        return (bool) Configuration::updateValue($key, array_replace($all, $written), false, $idShopGroup, $idShop);
    }

    /**
     * Writes what changes for the token's shop only, never the global value
     * nor the other shops of its group, as somcp_update_return_settings, and
     * answers with what was stored.
     *
     * @param array{changes: array<int, array<string, mixed>>, single: array<string, int|string>, texts: array<string, array<int, string>>} $plan
     * @param int $idShop
     * @param int $idEmployee
     * @param array<int, string> $filled the languages the settings are answered in
     *
     * @return array<string, mixed>
     */
    private static function apply(array $plan, int $idShop, int $idEmployee, array $filled): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $fields = array_values(array_unique(array_column($plan['changes'], 'field')));
        $done = true;
        try {
            foreach ($plan['single'] as $key => $value) {
                if (!Configuration::updateValue($key, $value, false, $idShopGroup, $idShop)) {
                    $done = false;
                }
            }
            foreach ($plan['texts'] as $key => $written) {
                if (!$done) {
                    break;
                }
                $done = self::storeTexts($key, $written, $idShopGroup, $idShop);
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('invoice_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'invoice settings: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The invoice options could not all be changed. Read them with somcp_get_invoice_settings before calling again.',
                true
            );
        }

        // A fresh shop has no row for the footer and legal texts, so the core
        // never learnt they are kept per language: Configuration::set() fills
        // the values but not that type, and the answer would read the text
        // just written as empty until the next request. Reloaded from the
        // database, it reads as the next page will, as somcp_update_social_links does.
        if ($plan['texts'] !== []) {
            Configuration::loadConfiguration();
        }

        // The field names only: the texts stay out of the log, which keeps
        // no merchant text.
        SomcpLogger::log('invoice_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'invoice settings: ' . implode(', ', $fields), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $plan['changes'],
            'settings' => SomcpToolGetInvoiceSettings::settings($idShop, $filled),
        ]);
    }
}

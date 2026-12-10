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
 * somcp_get_invoice_settings - the block Invoice options of Orders >
 * Invoices: whether invoices are made, what they carry, how they are
 * numbered and which model draws them.
 *
 * somcp_generate_order_invoice refuses while invoices are off, and an
 * assistant setting up a shop has to check the prefix, the numbering and
 * the legal text before the first order: without this read it cannot.
 * Read by their configuration keys for the shop of the token, as
 * InvoiceOptionsConfiguration reads them for the shop of the context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The languages rule of every tool with texts per language.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolGetInvoiceSettings
{
    /**
     * @var array<int, string> Position of the year date, by the value the form posts
     */
    public const YEAR_POSITIONS = [0 => 'after', 1 => 'before'];

    /**
     * @var string the model the form always offers, whatever files the shop has
     */
    public const DEFAULT_MODEL = 'invoice';

    /**
     * @var string the next step of the read, public so the update accepts it given back unchanged
     */
    public const NEXT = 'Change them with somcp_update_invoice_settings.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_invoice_settings',
            Somcp::t('Read the invoice options'),
            'Reads the block Invoice options of Orders > Invoices: whether invoices are enabled, the tax '
                . 'breakdown and product images they carry, the prefix, legal free text and footer text in each '
                . 'language, how they are numbered (current year, yearly reset, position of the year, the number '
                . 'to start from and next_invoice_number, the number the next invoice takes), the invoice model '
                . 'with the models the shop has, and the disk cache of PDF invoices. Read it before '
                . 'somcp_generate_order_invoice, which refuses while invoices are off. The answer can be given back '
                . 'whole to somcp_update_invoice_settings. Read only.',
            [
                'type' => 'object',
                'properties' => [
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes among the shop\'s active languages for invoice_prefix, '
                            . 'legal_free_text and footer_text, for example ["en", "fr"]; every active language '
                            . 'when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_READ],
            [self::class, 'handle'],
            // The block sits on Orders > Invoices, whose view right lets a
            // merchant read it.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminInvoices')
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

        // Every problem in one answer, so the call is corrected in one go.
        $problems = SomcpTool::unknownFields($arguments, ['languages']);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $problems);
        if ($problems !== [] || $languages === null) {
            return SomcpTool::refused('read', $problems);
        }

        $result = self::settings($idShop, $languages['filled']);
        $result['next'] = self::NEXT;

        return SomcpTool::json($result);
    }

    /**
     * The invoice options of a shop, under the names the update takes back.
     *
     * Public so the tool that changes them compares with and answers with
     * this very reading, rather than a second shape that could drift.
     *
     * @param int $idShop
     * @param array<int, string> $idLangs ISO codes keyed by id_lang, the
     *                                    languages of the three texts
     *
     * @return array<string, mixed>
     */
    public static function settings(int $idShop, array $idLangs): array
    {
        // The group of the shop too, so a value set for the group of shops is
        // read as the back office of that shop shows it.
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $get = static function (string $key, ?int $idLang = null) use ($idShopGroup, $idShop) {
            return Configuration::get($key, $idLang, $idShopGroup, $idShop);
        };

        $texts = ['invoice_prefix' => 'PS_INVOICE_PREFIX', 'legal_free_text' => 'PS_INVOICE_LEGAL_FREE_TEXT', 'footer_text' => 'PS_INVOICE_FREE_TEXT'];
        $translated = [];
        foreach ($texts as $field => $key) {
            $values = [];
            foreach ($idLangs as $idLang => $iso) {
                $values[$iso] = (string) $get($key, (int) $idLang);
            }
            // An object even when empty, so the answer keeps one shape.
            $translated[$field] = $values === [] ? new stdClass() : $values;
        }
        $model = (string) $get('PS_INVOICE_MODEL');

        return [
            'invoices_enabled' => (bool) $get('PS_INVOICE'),
            'tax_breakdown' => (bool) $get('PS_INVOICE_TAXES_BREAKDOWN'),
            'product_images' => (bool) $get('PS_PDF_IMG_INVOICE'),
            'invoice_prefix' => $translated['invoice_prefix'],
            'add_current_year' => (bool) $get('PS_INVOICE_USE_YEAR'),
            'reset_number_annually' => (bool) $get('PS_INVOICE_RESET'),
            'year_position' => self::YEAR_POSITIONS[(int) $get('PS_INVOICE_YEAR_POS')] ?? 'after',
            // 0 keeps the numbering where it is: the core only uses a start
            // number above the last one.
            'invoice_number' => (int) $get('PS_INVOICE_START_NUMBER'),
            // The number the help of Invoice number shows, as the page works
            // it out (OrderInvoiceDataProvider::getNextInvoiceNumber()).
            'next_invoice_number' => (int) Order::getLastInvoiceNumber() + 1,
            'legal_free_text' => $translated['legal_free_text'],
            'footer_text' => $translated['footer_text'],
            // A shop that never chose one prints with the default model, as
            // the form preselects it.
            'invoice_model' => $model !== '' ? $model : self::DEFAULT_MODEL,
            'invoice_models' => self::models(),
            'pdf_disk_cache' => (bool) $get('PS_PDF_USE_CACHE'),
            'languages' => array_values($idLangs),
        ];
    }

    /**
     * The choices of Invoice model, as InvoiceModelByNameChoiceProvider
     * builds them: the default model, then every invoice-*.tpl of the
     * theme's pdf folder and of the core's, by name without .tpl.
     *
     * @return array<int, string>
     */
    public static function models(): array
    {
        $models = [self::DEFAULT_MODEL];
        $found = [];
        foreach ([(string) _PS_THEME_DIR_ . 'pdf/', (string) _PS_PDF_DIR_] as $directory) {
            foreach (glob(rtrim($directory, '/') . '/invoice-*.tpl') ?: [] as $file) {
                $found[] = basename($file, '.tpl');
            }
        }
        // Sorted so two reads of the same shop answer the same list.
        sort($found);

        return array_values(array_unique(array_merge($models, $found)));
    }
}

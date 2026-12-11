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
 * somcp_update_delivery_slip_settings - changes the block Delivery slip
 * options of Orders > Delivery Slips, as its Save does, for the fields given
 * only: the prefix per language, the number to start from and whether
 * product images are printed.
 *
 * What the delivery slips carry has to be right before the first shipment:
 * without this write an assistant could only send the merchant to the page.
 * Written for the token's shop, as SlipOptionsConfiguration writes for the
 * shop of the context.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The read compared with and given back, the text rules of the invoice
// options, and the languages, texts and numbers rules every tool shares.
require_once __DIR__ . '/SomcpToolGetDeliverySlipSettings.php';
require_once __DIR__ . '/SomcpToolUpdateInvoiceSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateDeliverySlipSettings
{
    /**
     * @var array<int, string> what somcp_get_delivery_slip_settings works out itself: accepted when given
     *                         back unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['next_delivery_number', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_delivery_slip_settings',
            Somcp::t('Change the delivery slip options'),
            'Changes the block Delivery slip options of Orders > Delivery Slips, as its Save, for the fields '
                . 'given only: the Delivery prefix in each language given, the Delivery number to start from and '
                . 'Enable product image. delivery_number above 0 is a one-time start: the next delivery slip '
                . 'takes it, then the shop sets it back to 0. What somcp_get_delivery_slip_settings returns can '
                . 'be given back and changes nothing. Show the merchant the change and ask before calling. '
                . 'Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'delivery_prefix' => [
                        'type' => ['object', 'string'],
                        'description' => 'Delivery prefix, one line of plain text per ISO code, for example '
                            . '{"en": "#DE"}, or one text with one language; empty is accepted. A language left '
                            . 'out keeps its prefix.',
                    ],
                    'delivery_number' => [
                        'type' => 'integer',
                        'description' => 'Delivery number: the number the next delivery slip starts from, above '
                            . 'every number already used; 0 keeps the current numbering.',
                    ],
                    'product_images' => [
                        'type' => 'boolean',
                        'description' => 'Enable product image: whether the delivery slip shows the product pictures. true or false.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes of the languages the prefix is given in, among the active '
                            . 'languages of the shop. All of them by default; the others keep their values.',
                    ],
                    'next_delivery_number' => [
                        'description' => 'As somcp_get_delivery_slip_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                    'next' => [
                        'description' => 'As somcp_get_delivery_slip_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Save of Delivery slip options on Orders > Delivery Slips takes
            // the edit right of AdminDeliverySlip.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminDeliverySlip')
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
            array_merge(['delivery_prefix', 'delivery_number', 'product_images', 'languages'], self::COMPUTED)
        );
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }

        // Every active language, so a prefix not given is known and kept.
        $current = SomcpToolGetDeliverySlipSettings::settings($idShop, SomcpTool::activeLanguages($idShop));
        $current['next'] = SomcpToolGetDeliverySlipSettings::NEXT;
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
                'reason' => 'The delivery slip options already hold every value given. Nothing was written.',
                'settings' => SomcpToolGetDeliverySlipSettings::settings($idShop, $languages['filled']),
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($plan, $idShop, $idEmployee, $languages): array {
            return self::apply($plan, $idShop, $idEmployee, $languages['filled']);
        });
    }

    /**
     * What the call changes, each value checked; every reason the call is
     * refused goes to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param array<string, mixed> $current the read of every active language
     * @param array<int, string> $errors
     *
     * @return array{changes: array<int, array<string, mixed>>, single: array<string, int>, texts: array<int, string>}
     */
    private static function plan(array $arguments, array $languages, array $current, array &$errors): array
    {
        $plan = ['changes' => [], 'single' => [], 'texts' => []];

        if (array_key_exists('product_images', $arguments)) {
            if (!is_bool($arguments['product_images'])) {
                $errors[] = 'product_images: true or false';
            } elseif ($arguments['product_images'] !== $current['product_images']) {
                // Stored as 1 or 0, as the form's booleans end up stored.
                $plan['single']['PS_PDF_IMG_DELIVERY'] = $arguments['product_images'] ? 1 : 0;
                $plan['changes'][] = ['field' => 'product_images', 'old' => $current['product_images'], 'new' => $arguments['product_images']];
            }
        }

        if (array_key_exists('delivery_number', $arguments)) {
            $number = SomcpToolCreateProduct::integer($arguments['delivery_number']);
            if ($number === null || $number < 0) {
                $errors[] = 'delivery_number: a whole number, 0 or more';
            } elseif ($number !== $current['delivery_number']) {
                // The core takes any number and Order::setDeliveryNumber()
                // gives it to the next slip as it is: a number already used
                // would print two delivery slips under one number.
                $highest = SomcpToolGetDeliverySlipSettings::nextNumber(0) - 1;
                if ($number > 0 && $number <= $highest) {
                    $errors[] = 'delivery_number: must be 0 or above ' . $highest . ' - a lower number would be given to a second delivery slip';
                } else {
                    $plan['single']['PS_DELIVERY_NUMBER'] = $number;
                    $plan['changes'][] = ['field' => 'delivery_number', 'old' => $current['delivery_number'], 'new' => $number];
                }
            }
        }

        $stored = is_array($current['delivery_prefix']) ? $current['delivery_prefix'] : [];
        $texts = SomcpToolCreateProduct::texts($arguments, 'delivery_prefix', 'delivery_prefix', $languages, $errors);
        foreach ($texts ?? [] as $idLang => $text) {
            $iso = $languages['filled'][$idLang];
            $old = $stored[$iso] ?? '';
            if ($text === $old) {
                continue;
            }
            // The page offers a single-line field, as Invoice prefix.
            $problem = SomcpToolUpdateInvoiceSettings::textProblem('delivery_prefix', $iso, $text, false);
            if ($problem !== null) {
                $errors[] = $problem;
                continue;
            }
            $plan['texts'][$idLang] = $text;
            $plan['changes'][] = ['field' => 'delivery_prefix', 'language' => $iso, 'old' => $old, 'new' => $text];
        }

        return $plan;
    }

    /**
     * Writes what changes for the token's shop only, never the global value
     * nor the other shops of its group, and answers with what was stored.
     *
     * @param array{changes: array<int, array<string, mixed>>, single: array<string, int>, texts: array<int, string>} $plan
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
            if ($done && $plan['texts'] !== []) {
                $done = SomcpToolUpdateInvoiceSettings::storeTexts('PS_DELIVERY_PREFIX', $plan['texts'], $idShopGroup, $idShop);
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('delivery_slip_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'delivery slip settings: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The delivery slip options could not all be changed. Read them with somcp_get_delivery_slip_settings before calling again.',
                true
            );
        }

        // A shop with no row for the prefix never learnt it is kept per
        // language: reloaded from the database, the answer reads as the next
        // page will, as somcp_update_invoice_settings does.
        if ($plan['texts'] !== []) {
            Configuration::loadConfiguration();
        }

        // The field names only: the texts stay out of the log, which keeps
        // no merchant text.
        SomcpLogger::log('delivery_slip_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'delivery slip settings: ' . implode(', ', $fields), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $plan['changes'],
            'settings' => SomcpToolGetDeliverySlipSettings::settings($idShop, $filled),
        ]);
    }
}

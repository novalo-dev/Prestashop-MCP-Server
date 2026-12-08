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
 * somcp_update_return_settings - changes the card Merchandise return (RMA)
 * options of Customer Service > Merchandise Returns, as its Save does, for
 * the fields given only: Enable returns, Time limit of validity and Returns
 * prefix per language.
 *
 * somcp_return_order_products refuses every order while returns are off:
 * without this write an assistant could only send the merchant to the page.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The options read and given back, and the languages, texts and numbers
// rules every tool with such fields shares.
require_once __DIR__ . '/SomcpToolGetReturnSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateReturnSettings
{
    /**
     * @var array<int, string> what somcp_get_return_settings works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_return_settings',
            Somcp::t('Change the merchandise return options'),
            'Changes the card Merchandise return (RMA) options of Customer Service > Merchandise Returns, as its '
                . 'Save, for the fields given only: Enable returns, Time limit of validity and Returns prefix per '
                . 'language. Turning returns on lets somcp_return_order_products work and shows the return request '
                . 'on the customer\'s order page: do it only when the merchant asks. What somcp_get_return_settings '
                . 'returns can be given back. Show the merchant the change and ask before calling. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'returns_enabled' => [
                        'type' => 'boolean',
                        'description' => 'Enable returns: whether customers may ask for a return. true or false.',
                    ],
                    'time_limit_days' => [
                        'type' => 'integer',
                        'description' => 'Time limit of validity: the days after delivery a return may be asked '
                            . 'for, 0 or more; 0 is no limit.',
                    ],
                    'return_prefix' => [
                        'type' => ['object', 'string'],
                        'description' => 'Merchant. Returns prefix, plain text per ISO code, for example '
                            . '{"en": "#RE"}, or one text with one language; empty is accepted. A language left '
                            . 'out keeps its prefix.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes of the languages return_prefix is given in, among the active '
                            . 'languages of the shop. All of them by default; the others keep their values.',
                    ],
                    'next' => [
                        'description' => 'As somcp_get_return_settings returns it, accepted unchanged only: worked out by the shop.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // Save of the card on the Merchandise Returns page takes the edit
            // right of AdminReturn.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminReturn')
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
            array_merge(['returns_enabled', 'time_limit_days', 'return_prefix', 'languages'], self::COMPUTED)
        );
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }

        if (array_key_exists('next', $arguments) && $arguments['next'] !== SomcpToolGetReturnSettings::NEXT) {
            $errors[] = 'next: not changed by this tool';
        }

        // Every active language, so a prefix not given is known and kept.
        $current = SomcpToolGetReturnSettings::settings($idShop, SomcpTool::activeLanguages($idShop));
        $plan = self::plan($arguments, $languages, $current, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The merchandise return options already hold every value given. Nothing was written.',
                'settings' => SomcpToolGetReturnSettings::settings($idShop, $languages['filled']),
            ]);
        }

        // Asked in this call, even when returns were already on: the warning
        // is about what the merchant has just confirmed.
        $enabling = ($arguments['returns_enabled'] ?? null) === true;

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($plan, $idShop, $idEmployee, $languages, $enabling): array {
            return self::apply($plan, $idShop, $idEmployee, $languages['filled'], $enabling);
        });
    }

    /**
     * What the call changes, each value checked as the back office stores it;
     * every reason the call is refused goes to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param array{returns_enabled: bool, time_limit_days: int, return_prefix: array<string, string>|stdClass} $current
     * @param array<int, string> $errors
     *
     * @return array{changes: array<int, array<string, mixed>>, single: array<string, int>, prefix: array<int, string>}
     */
    private static function plan(array $arguments, array $languages, array $current, array &$errors): array
    {
        $plan = ['changes' => [], 'single' => [], 'prefix' => []];

        if (array_key_exists('returns_enabled', $arguments)) {
            if (!is_bool($arguments['returns_enabled'])) {
                $errors[] = 'returns_enabled: true or false';
            } elseif ($arguments['returns_enabled'] !== $current['returns_enabled']) {
                // Stored as 1 or 0, as the intval of the back office leaves it.
                $plan['single']['PS_ORDER_RETURN'] = $arguments['returns_enabled'] ? 1 : 0;
                $plan['changes'][] = ['field' => 'returns_enabled', 'old' => $current['returns_enabled'], 'new' => $arguments['returns_enabled']];
            }
        }

        if (array_key_exists('time_limit_days', $arguments)) {
            $days = SomcpToolCreateProduct::integer($arguments['time_limit_days']);
            if ($days === null || $days < 0) {
                $errors[] = 'time_limit_days: a whole number of days, 0 or more';
            } elseif ($days !== $current['time_limit_days']) {
                $plan['single']['PS_ORDER_RETURN_NB_DAYS'] = $days;
                $plan['changes'][] = ['field' => 'time_limit_days', 'old' => $current['time_limit_days'], 'new' => $days];
            }
        }

        $stored = is_array($current['return_prefix']) ? $current['return_prefix'] : [];
        $texts = SomcpToolCreateProduct::texts($arguments, 'return_prefix', 'return_prefix', $languages, $errors);
        foreach ($texts ?? [] as $idLang => $text) {
            $iso = $languages['filled'][$idLang];
            $old = $stored[$iso] ?? '';
            if ($text === $old) {
                continue;
            }
            // The storefront prints the prefix escaped, so a tag would show
            // on the customer's page as written.
            if (strpbrk($text, '<>') !== false) {
                $errors[] = 'return_prefix (' . $iso . '): plain text - the storefront shows tags as they are';
                continue;
            }
            $plan['prefix'][$idLang] = $text;
            $plan['changes'][] = ['field' => 'return_prefix', 'language' => $iso, 'old' => $old, 'new' => $text];
        }

        return $plan;
    }

    /**
     * Writes what changes for the token's shop only, never the global value
     * nor the other shops of its group, as somcp_update_newsletter_settings,
     * and answers with what was stored.
     *
     * @param array{changes: array<int, array<string, mixed>>, single: array<string, int>, prefix: array<int, string>} $plan
     * @param int $idShop
     * @param int $idEmployee
     * @param array<int, string> $filled the languages the settings are answered in
     * @param bool $enabling whether the call sets returns_enabled to true
     *
     * @return array<string, mixed>
     */
    private static function apply(array $plan, int $idShop, int $idEmployee, array $filled, bool $enabling): array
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
            if ($done && $plan['prefix'] !== []) {
                // Every language with its stored value, the ones written
                // replaced, so a language left out keeps its prefix.
                $all = [];
                foreach (Language::getIDs(false) as $id) {
                    $all[(int) $id] = (string) Configuration::get('PS_RETURN_PREFIX', (int) $id, $idShopGroup, $idShop);
                }
                $done = (bool) Configuration::updateValue('PS_RETURN_PREFIX', array_replace($all, $plan['prefix']), false, $idShopGroup, $idShop);
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('return_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'return settings: ' . implode(', ', $fields), '', $idEmployee);

            return SomcpTool::text(
                'The merchandise return options could not all be changed. Read them with somcp_get_return_settings before calling again.',
                true
            );
        }

        // The field names only: the prefix stays out of the log, which keeps
        // no merchant text.
        SomcpLogger::log('return_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'return settings: ' . implode(', ', $fields), '', $idEmployee);

        $settings = SomcpToolGetReturnSettings::settings($idShop, $filled);
        $result = ['changed' => true, 'changes' => $plan['changes'], 'settings' => $settings];
        if ($enabling && $settings['returns_enabled'] && $settings['time_limit_days'] === 0) {
            $result['warning'] = 'Returns are open with no time limit: any delivered order can be returned.';
        }

        return SomcpTool::json($result);
    }
}

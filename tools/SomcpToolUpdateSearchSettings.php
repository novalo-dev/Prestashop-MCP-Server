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
 * somcp_update_search_settings - the cards Indexing, Search and Weight of Shop
 * Parameters > Search, as their Save, for the fields given only.
 *
 * Read, compared and answered with the reading of somcp_get_search_settings.
 * The page says that a weight going to or from 0 needs the index built again;
 * the core says more: the sum of the weights is stored for each word when a
 * product is indexed, and the word lengths and the misspellings cut the words
 * then. Every change that needs it is answered with rebuild_needed.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// read compared with, its settings and the numbers are theirs.
require_once __DIR__ . '/SomcpToolGetSearchSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateSearchSettings
{
    /** @var array<int, string> What the read answers and this tool does not write: accepted when given back unchanged. */
    private const AS_READ = ['blacklisted_words', 'indexed_products', 'searchable_products', 'languages'];

    /** @var array<int, string> The fields whose change only shows once the products are indexed again. */
    private const REBUILD = ['min_word_length', 'max_word_length', 'fuzzy_search'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $switch = static function (string $label): array {
            return ['type' => ['boolean', 'null'], 'description' => $label . ': true or false.'];
        };
        $number = static function (string $label, int $min): array {
            return ['type' => ['integer', 'null'], 'description' => $label . ': a whole number, ' . $min . ' or more.'];
        };
        $asRead = static function (array $type): array {
            return ['type' => $type, 'description' => 'Only as somcp_get_search_settings answers it, unchanged.'];
        };
        $weights = [];
        foreach (array_keys(SomcpToolGetSearchSettings::WEIGHTS) as $name) {
            $weights[$name] = ['type' => 'integer', 'description' => 'A whole number, 0 or more; 0 leaves the field out of the search.'];
        }

        return new SomcpTool(
            'somcp_update_search_settings',
            Somcp::t('Change the search settings'),
            'Changes Shop Parameters > Search, for the fields given only: indexing, how words are matched, the '
                . 'misspellings accepted, the word lengths and the weight of each field. Read somcp_get_search_settings '
                . 'first, show the merchant the change and ask before calling; its answer given back changes nothing. '
                . 'When rebuild_needed is true, the index has to be built again (Re-build the entire index on Shop '
                . 'Parameters > Search); tell him each sentence of warning. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'automatic_indexing' => $switch('Indexing: index products automatically when they are added or changed'),
                    'search_within_word' => $switch('Search within word: also find a word that starts the one typed'),
                    'exact_end_match' => $switch('Search exact end match: only words ending as typed'),
                    'fuzzy_search' => $switch('Fuzzy search: also find words with a misspelling'),
                    'fuzzy_max_words' => $number('Maximum approximate words allowed by fuzzy search', 0),
                    'fuzzy_max_difference' => [
                        'type' => ['integer', 'null'],
                        'description' => 'Maximum difference between words for fuzzy search: a whole number, 0 or more. '
                            . 'Only where the read gives a number.',
                    ],
                    'max_word_length' => $number('Maximum word length, cut at it by fuzzy search', 1),
                    'min_word_length' => $number('Minimum word length: shorter words are not indexed', 0),
                    'weights' => [
                        'type' => ['object', 'null'],
                        'properties' => $weights,
                        'additionalProperties' => false,
                        'description' => 'The weights to change, by the names of the read; a name left out keeps its weight.',
                    ],
                    'blacklisted_words' => $asRead(['object', 'null']),
                    'indexed_products' => $asRead(['integer', 'null']),
                    'searchable_products' => $asRead(['integer', 'null']),
                    'languages' => $asRead(['array', 'null']) + ['items' => ['type' => 'string']],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_WRITE],
            [self::class, 'handle'],
            // Save of these cards takes the edit right of the page.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminSearchConf')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);
        $idShop = Somcp::currentShopId();
        $writable = array_merge(
            array_keys(SomcpToolGetSearchSettings::SWITCHES),
            array_keys(SomcpToolGetSearchSettings::NUMBERS),
            ['weights']
        );

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge($writable, self::AS_READ));
        // A field the shop does not have is read as null, so null is a value left out.
        $given = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });
        if (array_intersect_key($given, array_flip($writable)) === []) {
            $errors[] = 'give at least one setting to change';
        }

        // Every active language, so the words left out are compared whole.
        $languages = SomcpToolCreateProduct::languages([], $idShop, $errors);
        $current = SomcpToolGetSearchSettings::settings($idShop, $languages['filled'] ?? []);
        self::checkAsRead($given, $current, $errors);

        $changes = [];
        foreach (SomcpToolGetSearchSettings::SWITCHES as $field => $key) {
            if (!isset($given[$field])) {
                continue;
            }
            if (!is_bool($given[$field])) {
                $errors[] = $field . ': true or false';
            } elseif ($given[$field] !== $current[$field]) {
                $changes[] = ['field' => $field, 'old' => $current[$field], 'new' => $given[$field]];
            }
        }
        foreach (SomcpToolGetSearchSettings::NUMBERS as $field => $key) {
            if (!isset($given[$field])) {
                continue;
            }
            $new = self::number($field, $given[$field], $current[$field], $errors);
            if ($new !== null && $new !== $current[$field]) {
                $changes[] = ['field' => $field, 'old' => $current[$field], 'new' => $new];
            }
        }
        if (isset($given['weights'])) {
            $changes = array_merge($changes, self::weights($given['weights'], $current['weights'], $errors));
        }
        self::checkTogether($changes, $current, $errors);

        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }
        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The search settings already hold every value given. Nothing was written.',
                'settings' => $current,
            ]);
        }

        $filled = $languages['filled'] ?? [];

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($changes, $idShop, $idEmployee, $filled): array {
            return self::apply($changes, $idShop, $idEmployee, $filled);
        });
    }

    /**
     * The fields the read answers and this tool does not write, refused when
     * they differ from the read, so a value thought written is never dropped
     * without a word.
     *
     * @param array<string, mixed> $given
     * @param array<string, mixed> $current the read
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function checkAsRead(array $given, array $current, array &$errors): void
    {
        $unchanged = 'only as somcp_get_search_settings answers it, unchanged';
        foreach (['indexed_products', 'searchable_products'] as $field) {
            if (isset($given[$field]) && $given[$field] !== $current[$field]) {
                $errors[] = $field . ': worked out by the shop - ' . $unchanged;
            }
        }
        // The read may have been made for some languages only: those it
        // names are compared, each with the list the shop has now.
        if (isset($given['languages'])) {
            $names = is_array($given['languages']) ? $given['languages'] : [null];
            foreach ($names as $iso) {
                if (!is_string($iso) || !in_array($iso, $current['languages'], true)) {
                    $errors[] = 'languages: ' . $unchanged;
                    break;
                }
            }
        }
        if (isset($given['blacklisted_words'])) {
            $words = $given['blacklisted_words'];
            $stored = (array) $current['blacklisted_words'];
            foreach (is_array($words) ? $words : ['' => null] as $iso => $list) {
                if (!isset($stored[$iso]) || !is_array($list) || array_values($list) !== $stored[$iso]) {
                    $errors[] = 'blacklisted_words: ' . $unchanged;
                    break;
                }
            }
        }
    }

    /**
     * A number as the read answers it, or null when it is refused, the
     * reason then added to $errors. What the shop has now always passes.
     *
     * @param string $field
     * @param mixed $given
     * @param int|null $now the read
     * @param array<int, string> $errors
     *
     * @return int|null
     */
    private static function number(string $field, $given, ?int $now, array &$errors): ?int
    {
        // PrestaShop 8.0 has no field for the word difference.
        if ($now === null) {
            $errors[] = SomcpTool::notOnThisVersion($field, 'maximum difference between words');

            return null;
        }
        $number = SomcpToolCreateProduct::integer($given);
        if ($number !== null && $number === $now) {
            return $number;
        }
        // The page requires the maximum length; 0 would cut every word away.
        $min = $field === 'max_word_length' ? 1 : 0;
        if ($number === null || $number < $min) {
            $errors[] = $field . ': a whole number, ' . $min . ' or more';

            return null;
        }

        return $number;
    }

    /**
     * The weights that change, each named weights.<name>.
     *
     * @param mixed $given
     * @param array<string, int> $now the weights of the read
     * @param array<int, string> $errors
     *
     * @return array<int, array{field: string, old: int, new: int}>
     */
    private static function weights($given, array $now, array &$errors): array
    {
        if (!is_array($given) || ($given !== [] && array_is_list($given))) {
            $errors[] = 'weights: an object of weights by name, such as {"brand": 5}';

            return [];
        }
        $errors = array_merge($errors, SomcpTool::unknownFields($given, array_keys($now), [], 'weights.'));
        $changes = [];
        foreach ($now as $name => $old) {
            if (!array_key_exists($name, $given) || $given[$name] === null) {
                continue;
            }
            $number = SomcpToolCreateProduct::integer($given[$name]);
            if ($number === null || ($number < 0 && $number !== $old)) {
                $errors[] = 'weights.' . $name . ': a whole number, 0 or more';
                continue;
            }
            if ($number !== $old) {
                $changes[] = ['field' => 'weights.' . $name, 'old' => $old, 'new' => $number];
            }
        }

        return $changes;
    }

    /**
     * The rules that hold between fields, checked on the values the shop
     * would have after the change, only when the change touches them.
     *
     * @param array<int, array{field: string, old: mixed, new: mixed}> $changes
     * @param array<string, mixed> $current the read
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function checkTogether(array $changes, array $current, array &$errors): void
    {
        $new = array_column($changes, 'new', 'field');
        if (isset($new['max_word_length']) || isset($new['min_word_length'])) {
            $max = (int) ($new['max_word_length'] ?? $current['max_word_length']);
            $min = (int) ($new['min_word_length'] ?? $current['min_word_length']);
            if ($max < $min) {
                $errors[] = 'max_word_length: ' . $max . ' is under min_word_length ' . $min . ', so no approximate word would be found';
            }
        }

        $weights = [];
        foreach ($current['weights'] as $name => $weight) {
            $weights[$name] = (int) ($new['weights.' . $name] ?? $weight);
        }
        if ($weights !== $current['weights'] && array_sum($weights) === 0) {
            $errors[] = 'weights: at least one above 0, or the search finds nothing';
        }
    }

    /**
     * Writes what changes for the token's shop only, as the page saves it,
     * and answers with what was stored.
     *
     * @param array<int, array{field: string, old: mixed, new: mixed}> $changes
     * @param int $idShop
     * @param int $idEmployee
     * @param array<int, string> $filled the languages of the read
     *
     * @return array<string, mixed>
     */
    private static function apply(array $changes, int $idShop, int $idEmployee, array $filled): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $fields = implode(', ', array_column($changes, 'field'));
        $keys = SomcpToolGetSearchSettings::SWITCHES + SomcpToolGetSearchSettings::NUMBERS;
        foreach (SomcpToolGetSearchSettings::WEIGHTS as $name => $key) {
            $keys['weights.' . $name] = $key;
        }
        $done = true;
        try {
            foreach ($changes as $change) {
                // The switches as the page stores them, 1 or 0.
                if (!Configuration::updateValue($keys[$change['field']], (int) $change['new'], false, $idShopGroup, $idShop)) {
                    $done = false;
                }
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log('search_settings_update_failed', SomcpLogger::OUTCOME_FAILURE, 'search settings: ' . $fields, '', $idEmployee);

            return SomcpTool::text(
                'The search settings could not all be changed. Read them with somcp_get_search_settings before calling again.',
                true
            );
        }
        SomcpLogger::log('search_settings_updated', SomcpLogger::OUTCOME_SUCCESS, 'search settings: ' . $fields, '', $idEmployee);

        $rebuild = false;
        foreach ($changes as $change) {
            $rebuild = $rebuild || strpos($change['field'], 'weights.') === 0 || in_array($change['field'], self::REBUILD, true);
        }
        $answer = [
            'changed' => true,
            'changes' => $changes,
            // Read back rather than echoed from the arguments.
            'settings' => SomcpToolGetSearchSettings::settings($idShop, $filled),
            'rebuild_needed' => $rebuild,
        ];
        $warnings = self::warnings($changes, $rebuild);
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * What the merchant has to know of a change the page says little about.
     *
     * @param array<int, array{field: string, old: mixed, new: mixed}> $changes
     * @param bool $rebuild
     *
     * @return array<int, string>
     */
    private static function warnings(array $changes, bool $rebuild): array
    {
        $new = array_column($changes, 'new', 'field');
        $warnings = [];
        if ($rebuild) {
            $warnings[] = 'The products already in the index are found as before until it is built again: '
                . 'Re-build the entire index on Shop Parameters > Search.';
        }
        if (($new['search_within_word'] ?? null) === true) {
            $warnings[] = 'On a large catalogue, each search takes longer.';
        }
        if (($new['automatic_indexing'] ?? null) === false) {
            $warnings[] = 'A product added or changed from its page is not indexed by itself any more.';
        }

        return $warnings;
    }
}

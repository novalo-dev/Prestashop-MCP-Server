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
 * somcp_get_search_settings - the three cards of Shop Parameters > Search:
 * Indexing, Search and Weight, with the products its index holds.
 *
 * What a merchant asks is why a product does not come up: a product missing
 * from the index is never found, and the page shows two numbers without saying
 * so. The page also prints the address of its scheduled task, which holds a key
 * of the shop: it is in no answer.
 *
 * The aliases, on this page on 8.0 and on one of their own on 9.0, are not
 * read here.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// languages of the words are taken as every tool takes them.
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolGetSearchSettings
{
    /** @var array<string, string> The switches, their names to their settings. */
    public const SWITCHES = [
        'automatic_indexing' => 'PS_SEARCH_INDEXATION',
        'search_within_word' => 'PS_SEARCH_START',
        'exact_end_match' => 'PS_SEARCH_END',
        'fuzzy_search' => 'PS_SEARCH_FUZZY',
    ];

    /** @var array<string, string> The numbers, their names to their settings. */
    public const NUMBERS = [
        'fuzzy_max_words' => 'PS_SEARCH_FUZZY_MAX_LOOP',
        'fuzzy_max_difference' => 'PS_SEARCH_FUZZY_MAX_DIFFERENCE',
        'max_word_length' => 'PS_SEARCH_MAX_WORD_LENGTH',
        'min_word_length' => 'PS_SEARCH_MINWORDLEN',
    ];

    /** @var array<string, string> The weights, their names under weights to their settings. */
    public const WEIGHTS = [
        'product_name' => 'PS_SEARCH_WEIGHT_PNAME',
        'reference' => 'PS_SEARCH_WEIGHT_REF',
        'short_description' => 'PS_SEARCH_WEIGHT_SHORTDESC',
        'description' => 'PS_SEARCH_WEIGHT_DESC',
        'category' => 'PS_SEARCH_WEIGHT_CNAME',
        'brand' => 'PS_SEARCH_WEIGHT_MNAME',
        'tags' => 'PS_SEARCH_WEIGHT_TAG',
        'attributes' => 'PS_SEARCH_WEIGHT_ATTRIBUTE',
        'features' => 'PS_SEARCH_WEIGHT_FEATURE',
    ];

    /** @var string The setting of the blacklisted words, one text per language. */
    public const BLACKLIST = 'PS_SEARCH_BLACKLIST';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_search_settings',
            Somcp::t('Read the search settings'),
            'Reads Shop Parameters > Search: how the search of the shop finds and ranks the products - indexing, '
                . 'matching, misspellings, word lengths, the words left out per language, the weight of each field (0 '
                . 'leaves it out) - and how many products its index holds. Read it when a product does not come up, '
                . 'and tell the merchant the warning. Read only. Not for finding a product (somcp_search_products), '
                . 'what visitors searched for (somcp_list_search_terms) nor the search engines '
                . '(somcp_list_search_engines).',
            [
                'type' => 'object',
                'properties' => [
                    'languages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'ISO codes among the shop\'s active languages for blacklisted_words, for '
                            . 'example ["en", "fr"]; every active language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_READ],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminSearchConf')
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

        // Every problem in one answer (#169), the languages by the rule of #149.
        $problems = SomcpTool::unknownFields($arguments, ['languages']);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $problems);
        if ($problems !== [] || $languages === null) {
            return SomcpTool::refused('read', $problems);
        }

        $result = self::settings($idShop, $languages['filled']);
        $warnings = [];
        $missing = $result['searchable_products'] - $result['indexed_products'];
        if ($missing > 0) {
            $warnings[] = $missing . ' products are not in the index and never come up: Add missing products to the '
                . 'index, on Shop Parameters > Search.';
        }
        if (!$result['automatic_indexing']) {
            $warnings[] = 'A product added or changed from its page is not indexed by itself.';
        }
        if ($warnings !== []) {
            $result['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($result);
    }

    /**
     * The search settings of a shop, in the order of the page, with the
     * products of its index.
     *
     * Public so the tool that changes them compares with, and answers with,
     * this very reading rather than a second shape that could drift.
     *
     * @param int $idShop
     * @param array<int, string> $idLangs ISO codes keyed by id_lang, the languages of the blacklisted words
     *
     * @return array<string, mixed>
     */
    public static function settings(int $idShop, array $idLangs): array
    {
        // The group of the shop too, so a value set for the group of shops is
        // read as the shop applies it.
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $get = static function (string $key, ?int $idLang = null) use ($idShopGroup, $idShop) {
            return Configuration::get($key, $idLang, $idShopGroup, $idShop);
        };

        $result = [];
        foreach (self::SWITCHES as $name => $key) {
            // No row, as on a fresh shop for two of them, is an option off.
            $result[$name] = (bool) $get($key);
        }
        foreach (self::NUMBERS as $name => $key) {
            $stored = $get($key);
            // PrestaShop 8.0 has no row for the word difference, nor a field:
            // null says so, where a 0 would be read as no difference accepted.
            $result[$name] = $name === 'fuzzy_max_difference' && $stored === false ? null : (int) $stored;
        }

        $words = [];
        foreach ($idLangs as $idLang => $iso) {
            $listed = array_map('trim', explode('|', (string) $get(self::BLACKLIST, (int) $idLang)));
            $words[$iso] = array_values(array_unique(array_filter($listed, static function (string $word): bool {
                return $word !== '';
            })));
        }
        // An object even when empty, so the answer keeps one shape.
        $result['blacklisted_words'] = $words === [] ? new stdClass() : $words;
        foreach (self::WEIGHTS as $name => $key) {
            $result['weights'][$name] = (int) $get($key);
        }

        $counts = self::counts();
        $result['indexed_products'] = $counts['indexed'];
        $result['searchable_products'] = $counts['searchable'];
        $result['languages'] = array_values($idLangs);

        return $result;
    }

    /**
     * Indexed products, as the page counts them for the shop of the context:
     * the active products visible everywhere or in the search, and those of
     * them in the index. Public: building the index works on the same ones.
     *
     * @return array{indexed: int, searchable: int}
     */
    public static function counts(): array
    {
        $row = Db::getInstance()->getRow(
            'SELECT COUNT(*) AS `searchable`, SUM(product_shop.`indexed`) AS `indexed` FROM `' . _DB_PREFIX_ . 'product` p '
            . Shop::addSqlAssociation('product', 'p')
            . ' WHERE product_shop.`visibility` IN (\'both\', \'search\') AND product_shop.`active` = 1'
        );

        return [
            'indexed' => (int) ($row['indexed'] ?? 0),
            'searchable' => (int) ($row['searchable'] ?? 0),
        ];
    }
}

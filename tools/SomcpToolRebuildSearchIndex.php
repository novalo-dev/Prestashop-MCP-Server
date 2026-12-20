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
 * somcp_rebuild_search_index - the index of the search of the shop built
 * again, as Re-build the entire index and Add missing products to the index
 * of Shop Parameters > Search.
 *
 * The page works in one request of up to two hours, and empties the whole
 * index before it fills it again: until it ends, the search finds only the
 * products done so far. Neither fits a conversation, nor the visitors: each
 * call here indexes one product after the other for some seconds, as a
 * product page does on Save, so every other product is found all along, says
 * where it stopped, and the next one goes on from there.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// products the search may show are counted there, and the numbers are read
// as every tool reads them.
require_once __DIR__ . '/SomcpToolGetSearchSettings.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolRebuildSearchIndex
{
    /** How long one call works, in seconds: an assistant does not wait much longer for an answer. */
    private const SECONDS = 20;

    /** What the request may need in all, the last product and the end of the call included. */
    private const REQUEST_SECONDS = 120;

    /** The products that could not be indexed an answer names at most. */
    private const MAX_FAILED = 50;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_rebuild_search_index',
            Somcp::t('Rebuild the search index'),
            'Builds the index of the search of the shop again, as Re-build the entire index of Shop Parameters > '
                . 'Search, one product after the other so visitors can search all along. Use it after '
                . 'somcp_update_search_settings answered rebuild_needed, or for the products missing from the index '
                . '(somcp_get_search_settings counts them). '
                . 'Ask once; each call works about 20 seconds: go on by yourself with the after of the answer until '
                . 'done is true. Not for a product just written by a tool, already indexed. Replayable.',
            [
                'type' => 'object',
                'properties' => [
                    'missing_only' => [
                        'type' => ['boolean', 'null'],
                        'description' => 'true indexes only the products that are not in the index, as Add missing '
                            . 'products to the index. Left out, every product.',
                    ],
                    'after' => [
                        'type' => ['integer', 'null'],
                        'description' => 'The after of the answer before, to go on from there. Left out, from the '
                            . 'first product.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_WRITE],
            [self::class, 'handle'],
            // The links of the page take the edit right of Search.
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

        $errors = SomcpTool::unknownFields($arguments, ['missing_only', 'after']);
        // null is a value left out.
        $given = array_filter($arguments, static function ($value): bool {
            return $value !== null;
        });
        $missingOnly = $given['missing_only'] ?? false;
        if (!is_bool($missingOnly)) {
            $errors[] = 'missing_only: true or false';
        }
        $after = SomcpToolCreateProduct::integer($given['after'] ?? 0);
        if ($after === null || $after < 0) {
            $errors[] = 'after: a whole number, 0 or more - the after of the answer before';
        }
        // The index has no shop of its own: indexing one product takes its
        // words out for every shop and puts back those of this shop alone.
        if (Shop::isFeatureActive() && count(Shop::getShops(true, null, true)) > 1) {
            $errors[] = 'several shops share this index: use Re-build the entire index on Shop Parameters > Search, for each shop';
        }
        if ($errors !== []) {
            return SomcpTool::refused('indexed', $errors);
        }

        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < self::REQUEST_SECONDS && function_exists('set_time_limit')) {
            @set_time_limit(self::REQUEST_SECONDS);
        }

        // A module hooked on the indexing of a product may read the employee.
        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($after, $missingOnly, $idEmployee): array {
            return SomcpTool::json(self::rebuild((int) $after, (bool) $missingOnly, self::SECONDS, $idEmployee));
        });
    }

    /**
     * Indexes the products for some seconds, one after the other, and says
     * where it stopped.
     *
     * Public, with the seconds as a parameter, so the test of the shop can
     * stop it after each product.
     *
     * @param int $after the identifier to go on from
     * @param bool $missingOnly
     * @param int $seconds at least one product is indexed, whatever it says
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    public static function rebuild(int $after, bool $missingOnly, int $seconds, int $idEmployee): array
    {
        $start = microtime(true);
        $waiting = self::products($after, $missingOnly);
        if ($waiting === [] && $after === 0) {
            $counts = SomcpToolGetSearchSettings::counts();

            return [
                'indexed' => 0,
                'done' => true,
                'reason' => $counts['searchable'] === 0
                    ? 'The shop has no product its search can show.'
                    : 'Every product is already in the index.',
                'failed' => [],
                'indexed_products' => $counts['indexed'],
                'searchable_products' => $counts['searchable'],
            ];
        }

        $indexed = 0;
        $failed = [];
        $last = $after;
        foreach ($waiting as $i => $idProduct) {
            $reason = '';
            try {
                // The call of a product page on Save: this product taken out
                // of the index and put back, the others found all along.
                Search::indexation(false, $idProduct);
                if (!self::isIndexed($idProduct)) {
                    $reason = 'still not in the index after it';
                }
            } catch (Throwable $e) {
                $reason = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
            }
            if ($reason === '') {
                ++$indexed;
            } else {
                $failed[] = ['id_product' => $idProduct, 'reason' => $reason];
            }
            $last = $idProduct;
            unset($waiting[$i]);
            if (microtime(true) - $start >= $seconds) {
                break;
            }
        }

        $done = $waiting === [];
        $counts = SomcpToolGetSearchSettings::counts();
        if ($done) {
            SomcpLogger::log('search_index_rebuilt', SomcpLogger::OUTCOME_SUCCESS, 'search index: ' . $counts['indexed'] . ' products', '', $idEmployee);
        }

        $answer = ['indexed' => $indexed, 'done' => $done];
        if (!$done) {
            $answer += [
                'after' => $last,
                'remaining' => count($waiting),
                'next' => 'Call again with after: ' . $last . ', and the same missing_only, until done is true.',
            ];
        }
        $answer['failed'] = array_slice($failed, 0, self::MAX_FAILED);
        if (count($failed) > self::MAX_FAILED) {
            $answer['failed_count'] = count($failed);
        }
        $answer['indexed_products'] = $counts['indexed'];
        $answer['searchable_products'] = $counts['searchable'];

        return $answer;
    }

    /**
     * The products the search may show above $after, in order: the active
     * ones visible everywhere or in the search, as the page counts them
     * (SomcpToolGetSearchSettings::counts()), the ones not indexed alone when
     * asked.
     *
     * @param int $after
     * @param bool $missingOnly
     *
     * @return array<int, int>
     */
    private static function products(int $after, bool $missingOnly): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT p.`id_product` FROM `' . _DB_PREFIX_ . 'product` p '
            . Shop::addSqlAssociation('product', 'p')
            . ' WHERE product_shop.`visibility` IN (\'both\', \'search\') AND product_shop.`active` = 1'
            . ' AND p.`id_product` > ' . (int) $after
            . ($missingOnly ? ' AND product_shop.`indexed` = 0' : '')
            . ' ORDER BY p.`id_product`'
        );

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_product'));
    }

    /**
     * Whether a product is in the index of the shop of the context now.
     *
     * @param int $idProduct
     *
     * @return bool
     */
    private static function isIndexed(int $idProduct): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT product_shop.`indexed` FROM `' . _DB_PREFIX_ . 'product` p '
            . Shop::addSqlAssociation('product', 'p')
            . ' WHERE p.`id_product` = ' . (int) $idProduct
        );
    }
}

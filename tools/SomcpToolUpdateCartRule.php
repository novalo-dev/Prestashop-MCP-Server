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
 * somcp_update_cart_rule - one existing cart rule, changed with everything
 * somcp_create_cart_rule can write.
 *
 * It extends the creation tool rather than copying it: the rule as it will be
 * once merged with what is kept goes through the same planRule(), so a value
 * is refused here exactly when the creation, and the back office, refuse it.
 *
 * Only what is given changes. The stored rule is read the way
 * somcp_get_cart_rule reads it, the arguments are laid over it, and only the
 * columns of the fields given are compared and written: a call that changes
 * nothing writes nothing and answers changed: false.
 *
 * The rule is written through CartRule::update() only. The back office's
 * afterUpdate() deletes every restriction row of the rule and writes back
 * what its form posted; going that way would wipe what the call does not
 * give. The countries, carriers and groups given are written by
 * writeRestrictions() instead, Product selection by writeProductSelection()
 * and the compatibility by writeCompatibility(), in the same transaction as
 * the rule.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends.
require_once __DIR__ . '/SomcpToolCreateCartRule.php';

class SomcpToolUpdateCartRule extends SomcpToolCreateCartRule
{
    /**
     * @var array<string, array<int, string>> The cart_rule columns each argument writes. An argument whose columns
     *                                        all hold what the plan holds changes nothing.
     */
    private const COLUMNS = [
        'description' => ['description'],
        'code' => ['code'],
        'highlight' => ['highlight'],
        'partial_use' => ['partial_use'],
        'priority' => ['priority'],
        'id_customer' => ['id_customer'],
        'date_from' => ['date_from'],
        'date_to' => ['date_to'],
        'minimum_amount' => ['minimum_amount', 'minimum_amount_currency', 'minimum_amount_tax', 'minimum_amount_shipping'],
        'quantity' => ['quantity'],
        'quantity_per_user' => ['quantity_per_user'],
        'free_shipping' => ['free_shipping'],
        'reduction' => ['reduction_percent', 'reduction_amount', 'reduction_currency', 'reduction_tax', 'reduction_product'],
        'reduction_applies_to' => ['reduction_percent', 'reduction_amount', 'reduction_currency', 'reduction_tax', 'reduction_product'],
        'reduction_exclude_special' => ['reduction_exclude_special'],
        'gift' => ['gift_product', 'gift_product_attribute'],
    ];

    /**
     * @var array<int, string> what somcp_get_cart_rule returns that is not written here: accepted when given back
     *                         unchanged, so a rule read there can be given back as is
     */
    private const KEPT_AS_READ = ['active', 'restrictions', 'customer', 'summary', 'times_used', 'date_add', 'date_upd'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_cart_rule',
            Somcp::t('Change a cart rule'),
            'Changes one cart rule, as Catalog > Discounts > Cart Rules > Edit, under the names of '
                . 'somcp_create_cart_rule; what somcp_get_cart_rule returns can be given back. id_cart_rule from '
                . 'somcp_list_cart_rules. Only what is given changes. quantity is what is left. Placed orders keep their '
                . 'amount. Status: somcp_set_cart_rule_active. restrictions: countries, carriers, groups, product selection '
                . 'and other rules it combines with; shops stay in the back office. Show the merchant the change and call once they agree. Not to be retried: if the answer is lost, read somcp_get_cart_rule first.',
            self::inputSchema(),
            [SomcpScope::SALES_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminCartRules')
        );
    }

    /**
     * The creation schema, made to name an existing rule and to keep what is left out.
     *
     * Derived rather than written again, so a field added to the creation is
     * offered here too, with the same description.
     *
     * @return array<string, mixed>
     */
    protected static function inputSchema(): array
    {
        $schema = parent::inputSchema();
        $properties = $schema['properties'];
        unset($properties['active']);
        $kept = ' Left out: unchanged.';

        $properties['languages']['description'] = 'ISO codes of the languages the name is given in, among the active '
            . 'languages of the shop. All of them by default.';
        $properties['name']['description'] = 'Merchant. Name shown to the customer, keyed by ISO code: {"fr": "..."}. '
            . 'Changes in the languages given and keeps the others. 254 characters at most.' . $kept;
        $properties['code']['description'] = 'Merchant. The code the customer types; its own code is accepted, a code '
            . 'another rule has is refused. Empty: the rule applies on its own.' . $kept;
        $properties['quantity']['description'] = 'Total available: what is left, every order using the rule has '
            . 'lowered it already. Null: no limit, on PrestaShop 9.1 and later.' . $kept;
        $properties['quantity_per_user']['description'] = 'Total available for each user. Null: no limit, on '
            . 'PrestaShop 9.1 and later.' . $kept;
        $properties['date_to'] = [
            'type' => ['string', 'null'],
            'description' => 'Valid to, same format. Null: no end, on PrestaShop 9.2 and later.' . $kept,
        ];
        foreach (array_keys(self::COLUMNS) as $field) {
            // Kept within the 200 characters of a property description.
            if (isset($properties[$field]['description']) && !str_ends_with($properties[$field]['description'], $kept)
                && strlen($properties[$field]['description'] . $kept) <= 200) {
                $properties[$field]['description'] .= $kept;
            }
        }

        $schema['properties'] = [
            'id_cart_rule' => [
                'type' => 'integer',
                'description' => 'The rule to change, the ID column of somcp_list_cart_rules.',
            ],
        ] + $properties;
        // What somcp_get_cart_rule returns and is not written here, offered so
        // a rule read there can be given back whole.
        foreach (self::KEPT_AS_READ as $field) {
            $schema['properties'][$field] = [
                'description' => 'As somcp_get_cart_rule returns it, accepted unchanged only: '
                    . ($field === 'active' ? 'switched with somcp_set_cart_rule_active.'
                        : ($field === 'restrictions' ? 'the merchant sets them on the Conditions tab of the rule.' : 'worked out by the shop.')),
            ];
        }
        $schema['properties']['restrictions'] = [
            'type' => 'object',
            'description' => 'As somcp_get_cart_rule gives it; null: none; cart_rule []: combines with none. product: '
                . '[{"quantity", "rules": [{"type", "values"}]}], type: products, attributes, categories, manufacturers, '
                . 'suppliers.',
        ];
        $schema['required'] = ['id_cart_rule'];

        return $schema;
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
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);

        $idCartRule = SomcpTool::id($arguments, 'id_cart_rule');
        // The same reading as somcp_get_cart_rule, so a rule this tool refuses
        // is never one that tool describes.
        $current = $idCartRule > 0 ? SomcpToolGetCartRule::byId($idCartRule, $idLang, $idShop) : null;
        $cartRule = new CartRule(max(0, $idCartRule));
        if ($current === null || !Validate::isLoadedObject($cartRule)) {
            // The names of the call are still checked, as planRule() checks
            // them, so an unknown rule and a misspelt field come back in one
            // answer. given() is left out: its read-only fields can only be
            // compared with a rule that exists.
            $errors = SomcpTool::unknownFields(
                $arguments,
                array_merge(self::RULE_ARGUMENTS, self::KEPT_AS_READ, ['id_cart_rule']),
                self::RULE_COMPUTED
            );
            $errors[] = SomcpTool::notFound('id_cart_rule', 'cart rule', $idCartRule, 'somcp_list_cart_rules');

            return SomcpTool::refused('changed', $errors);
        }

        $errors = [];
        $restrictions = array_key_exists('restrictions', $arguments)
            ? self::changedRestrictions($arguments['restrictions'], $current['restrictions'] ?? [], $idShop, $idCartRule, $errors)
            : [];
        unset($arguments['restrictions']);
        $given = self::given($arguments, $current, $errors);
        $kept = array_values(array_diff(array_keys(self::COLUMNS), array_keys($given)));
        $plan = self::planRule(self::merged($given, $current), $idShop, $errors, $idCartRule, $kept);
        if ($errors !== [] || $plan === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $write = self::differences($cartRule, $given, $plan);
        $write['restrictions'] = $restrictions;
        if ($write['fields'] === [] && $write['names'] === [] && $restrictions === []) {
            return SomcpTool::json([
                'changed' => false,
                'id_cart_rule' => $idCartRule,
                'reason' => 'The rule already holds everything given. Nothing was written.',
            ]);
        }

        return self::asEmployee($idEmployee, static function () use ($cartRule, $current, $write, $plan, $idLang, $idShop, $idEmployee): array {
            return self::applyUpdate($cartRule, $current, $write, $plan, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * The arguments this call changes, with what was read and given back unchanged taken out.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $current the rule as somcp_get_cart_rule returns it
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>
     */
    private static function given(array $arguments, array $current, array &$errors): array
    {
        unset($arguments['id_cart_rule']);
        foreach (self::KEPT_AS_READ as $key) {
            if (!array_key_exists($key, $arguments)) {
                continue;
            }
            // Compared as JSON, the shape both tools speak, so a rule read
            // there and given back whole is not refused for what it carries.
            if (json_encode(self::withoutNames($arguments[$key])) !== json_encode(self::withoutNames($current[$key] ?? null))) {
                if ($key === 'active') {
                    $errors[] = 'active: not changed by this tool - switch the rule on or off with somcp_set_cart_rule_active';
                } else {
                    $errors[] = $key . ': worked out by the shop, so it is not written here';
                }
            }
            unset($arguments[$key]);
        }

        return $arguments;
    }

    /**
     * The restrictions this call changes, as rows to write.
     *
     * country, carrier and group go through planRestrictions(), cart_rule
     * through planCompatibility(), product through planProductSelection(),
     * the checks the creation shares; one that holds what is stored already
     * is left out (product before its checks), so a rule read and given back
     * whole writes nothing. shop is still the merchant's on the Conditions
     * tab: accepted only as read.
     *
     * @param mixed $restrictions as given
     * @param array<string, mixed> $current as somcp_get_cart_rule returns them
     * @param int $idShop
     * @param int $idCartRule the rule being changed
     * @param array<int, string> $errors
     *
     * @return array<string, mixed> the identifiers of each key, the groups of
     *                              planProductSelection() for product
     */
    private static function changedRestrictions($restrictions, array $current, int $idShop, int $idCartRule, array &$errors): array
    {
        if (!is_array($restrictions) || ($restrictions !== [] && array_is_list($restrictions))) {
            $errors[] = 'restrictions: an object of country, carrier, group, cart_rule, product and shop, as '
                . 'somcp_get_cart_rule returns it';

            return [];
        }
        foreach ($restrictions as $key => $value) {
            if (isset(self::RESTRICTION_TABLES[$key]) || $key === 'cart_rule' || $key === 'product') {
                continue;
            }
            if (!array_key_exists($key, $current)) {
                $errors[] = 'restrictions.' . $key . ': not a field of this tool';
            } elseif (json_encode(self::withoutNames($value)) !== json_encode(self::withoutNames($current[$key]))) {
                $errors[] = 'restrictions.' . $key . ': not set by this tool - the merchant sets it on the Conditions tab '
                    . 'of the rule in the back office';
            }
        }

        $rows = self::planRestrictions($restrictions, $errors);
        if (array_key_exists('cart_rule', $restrictions)) {
            $ids = self::planCompatibility($restrictions['cart_rule'], $idShop, $idCartRule, $errors);
            if ($ids !== false) {
                $rows['cart_rule'] = $ids;
            }
        }
        foreach ($rows as $key => $ids) {
            if ($ids === self::restrictionIds($current, $key)) {
                unset($rows[$key]);
            }
        }

        if (array_key_exists('product', $restrictions)) {
            $stored = self::readProductGroups($current['product'] ?? null);
            // [] given back from a rule whose box is checked with no group, as
            // the form can leave it, is what was read: nothing to write.
            // A selection equal to the read is compared before it is checked:
            // the form lets the merchant save what the checks refuse (a group
            // of 0, an item since removed from the shop), and the rule must
            // still be updatable from its own read.
            if (!($restrictions['product'] === [] && $stored === [])) {
                $shape = self::productSelectionShape($restrictions['product'], $errors);
                if ($shape !== false && $shape !== $stored) {
                    $groups = self::planProductSelection($restrictions['product'], $idShop, $errors);
                    if ($groups !== false) {
                        $rows['product'] = $groups;
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * The identifiers of one restriction as somcp_get_cart_rule reads it, null when it is off.
     *
     * @param array<string, mixed> $restrictions
     * @param string $key a key of RESTRICTION_TABLES, or cart_rule
     *
     * @return array<int, int>|null
     */
    private static function restrictionIds(array $restrictions, string $key): ?array
    {
        if (!is_array($restrictions[$key] ?? null)) {
            return null;
        }
        $itemKey = $key === 'cart_rule' ? 'id_cart_rule' : self::RESTRICTION_TABLES[$key][2];
        $ids = array_map('intval', array_column($restrictions[$key], $itemKey));
        sort($ids);

        return array_values(array_unique($ids));
    }

    /**
     * A value read by somcp_get_cart_rule, the names it adds taken out: they
     * follow the language it was read in, and are not what is compared.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function withoutNames($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        unset($value['name']);
        foreach ($value as $key => $item) {
            $value[$key] = self::withoutNames($item);
        }

        return $value;
    }

    /**
     * The rule as it will be: what is stored, with what is given laid over it.
     *
     * planRule() then checks the whole of it, so a value given alone is
     * checked against the ones kept - a start after the kept end, or a rule
     * left giving nothing, is refused as the form refuses it.
     *
     * @param array<string, mixed> $given
     * @param array<string, mixed> $current
     *
     * @return array<string, mixed>
     */
    private static function merged(array $given, array $current): array
    {
        $merged = [];
        foreach (array_keys(self::COLUMNS) as $field) {
            if (array_key_exists($field, $current)) {
                $merged[$field] = $current[$field];
            }
        }

        // The product of a specific product discount travels inside reduction:
        // a new amount given without it keeps the product it applied to.
        $currentReduction = is_array($current['reduction'] ?? null) ? $current['reduction'] : null;
        if (array_key_exists('reduction', $given)) {
            if ($given['reduction'] === null && !array_key_exists('reduction_applies_to', $given)) {
                $merged['reduction_applies_to'] = null;
            } elseif (is_array($given['reduction']) && !array_key_exists('id_product', $given['reduction'])
                && !array_key_exists('reduction_applies_to', $given) && isset($currentReduction['id_product'])) {
                $given['reduction']['id_product'] = $currentReduction['id_product'];
            }
        } elseif (array_key_exists('reduction_applies_to', $given) && is_array($merged['reduction'] ?? null)) {
            // Moved to another target, the kept discount no longer names a
            // product; moved to a specific product, the one given wins.
            unset($merged['reduction']['id_product']);
        }

        $names = is_array($current['name'] ?? null) ? $current['name'] : [];
        $isos = null;
        if (array_key_exists('languages', $given) && is_array($given['languages'])) {
            $isos = array_map(static function ($iso): string {
                return is_string($iso) ? Tools::strtolower(trim($iso)) : '';
            }, $given['languages']);
            $names = array_intersect_key($names, array_flip($isos));
        }
        // A language whose name was never filled takes the first one filled,
        // as a rule created here or on screen has it: the stored rule is not
        // refused for a gap the merchant did not make in this call.
        $fallback = '';
        foreach ($names as $name) {
            if (is_string($name) && trim($name) !== '') {
                $fallback = $name;
                break;
            }
        }
        foreach ($names as $iso => $name) {
            if (!is_string($name) || trim($name) === '') {
                $names[$iso] = $fallback;
            }
        }

        // A plain string is the name in the one language being filled, as
        // the creation reads it.
        if (isset($given['name']) && is_string($given['name']) && $isos !== null && count($isos) === 1) {
            $given['name'] = [$isos[0] => $given['name']];
        }
        if (isset($given['name']) && is_array($given['name']) && !array_is_list($given['name'])) {
            foreach ($given['name'] as $iso => $name) {
                $names[Tools::strtolower((string) $iso)] = $name;
            }
        } elseif (array_key_exists('name', $given)) {
            // Not a text per language: left as given, for planRule() to say so.
            $names = $given['name'];
        }

        return array_merge($merged, $given, ['name' => $names]);
    }

    /**
     * The columns and names the call changes, the ones equal to the stored rule left out.
     *
     * @param CartRule $cartRule loaded in every language
     * @param array<string, mixed> $given
     * @param array<string, mixed> $plan from planRule()
     *
     * @return array{fields: array<string, mixed>, names: array<int, string>, specific_product: int}
     */
    private static function differences(CartRule $cartRule, array $given, array $plan): array
    {
        $fields = [];
        foreach (self::COLUMNS as $field => $columns) {
            if (!array_key_exists($field, $given)) {
                continue;
            }
            foreach (self::comparedColumns($field, $columns, $cartRule, $plan['fields']) as $column) {
                if (!self::same($cartRule->{$column}, $plan['fields'][$column])) {
                    foreach ($columns as $written) {
                        $fields[$written] = $plan['fields'][$written];
                    }
                    break;
                }
            }
        }

        $names = [];
        $stored = is_array($cartRule->name) ? $cartRule->name : [];
        $byIso = array_flip($plan['languages']['filled']);
        // A plain string was the name of the one language being filled.
        $givenIsos = [];
        if (isset($given['name']) && is_array($given['name'])) {
            $givenIsos = array_keys($given['name']);
        } elseif (isset($given['name']) && is_string($given['name'])) {
            $givenIsos = array_values($plan['languages']['filled']);
        }
        if ($givenIsos !== []) {
            foreach ($givenIsos as $iso) {
                $idLang = $byIso[Tools::strtolower((string) $iso)] ?? 0;
                if ($idLang > 0 && isset($plan['names'][$idLang]) && (string) ($stored[$idLang] ?? '') !== $plan['names'][$idLang]) {
                    $names[$idLang] = $plan['names'][$idLang];
                }
            }
        }

        // A discount newly sent to a product takes that product into Product
        // selection, as the form ticks it before saving.
        $specific = 0;
        if (isset($fields['reduction_product']) && (int) $plan['specific_product'] > 0
            && (int) $plan['specific_product'] !== (int) $cartRule->reduction_product) {
            $specific = (int) $plan['specific_product'];
            $fields['product_restriction'] = true;
        }

        return ['fields' => $fields, 'names' => $names, 'specific_product' => $specific];
    }

    /**
     * The columns that tell whether a field changes.
     *
     * The form saves a currency and a tax switch with every rule, even when the
     * amount they belong to is zero or the discount is a percent: those are
     * not compared then, so giving back what was read changes nothing.
     *
     * @param string $field
     * @param array<int, string> $columns
     * @param CartRule $cartRule
     * @param array<string, mixed> $planned
     *
     * @return array<int, string>
     */
    private static function comparedColumns(string $field, array $columns, CartRule $cartRule, array $planned): array
    {
        if ($field === 'minimum_amount' && (float) $planned['minimum_amount'] <= 0 && (float) $cartRule->minimum_amount <= 0) {
            return ['minimum_amount'];
        }
        if ($field === 'reduction' || $field === 'reduction_applies_to') {
            if ((float) $planned['reduction_amount'] <= 0 && (float) $cartRule->reduction_amount <= 0) {
                return ['reduction_percent', 'reduction_amount', 'reduction_product'];
            }
        }

        return $columns;
    }

    /**
     * Whether a stored column holds the planned value, read the way the column is typed.
     *
     * @param mixed $stored as ObjectModel loaded it, often a string
     * @param mixed $planned
     *
     * @return bool
     */
    private static function same($stored, $planned): bool
    {
        if (is_bool($planned)) {
            return (bool) $stored === $planned;
        }
        // No limit is not a limit of 0, nor an end left empty.
        if ($planned === null) {
            return $stored === null;
        }
        if (is_int($planned)) {
            return $stored !== null && (int) $stored === $planned;
        }
        if (is_float($planned)) {
            // Amounts are read back rounded to the cent: given back, they are
            // the same amount.
            return abs((float) $stored - $planned) < 0.005;
        }

        return (string) $stored === (string) $planned;
    }

    /**
     * Writes the change and answers with the rule read back.
     *
     * @param CartRule $cartRule
     * @param array<string, mixed> $current the rule before, as somcp_get_cart_rule returns it
     * @param array{fields: array<string, mixed>, names: array<int, string>, specific_product: int, restrictions: array<string, mixed>} $write
     * @param array<string, mixed> $plan
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function applyUpdate(CartRule $cartRule, array $current, array $write, array $plan, int $idLang, int $idShop, int $idEmployee): array
    {
        $idCartRule = (int) $cartRule->id;
        self::fill($cartRule, $write['fields']);
        if ($write['names'] !== []) {
            $names = is_array($cartRule->name) ? $cartRule->name : [];
            foreach ($write['names'] as $idNameLang => $name) {
                $names[$idNameLang] = $name;
            }
            self::fill($cartRule, ['name' => $names]);
        }

        // The group the back office adds for a specific product, as
        // postProcess() does: when the discount applies to a product that no
        // products rule of Product selection holds. Given with the selection,
        // it joins the groups written, so it is added once.
        $added = 0;
        $idSpecific = (int) $plan['specific_product'];
        if (array_key_exists('product', $write['restrictions'])) {
            $groups = $write['restrictions']['product'] ?? [];
            if ($idSpecific > 0 && !self::holdsProduct($groups, $idSpecific)) {
                $groups[] = self::productGroup($idSpecific);
                $added = $idSpecific;
            }
            $write['restrictions']['product'] = $groups === [] ? null : $groups;
            $write['specific_product'] = 0;
        } elseif ($write['specific_product'] > 0) {
            if (self::holdsProduct(self::readProductGroups($current['restrictions']['product'] ?? null) ?? [], $write['specific_product'])) {
                $write['specific_product'] = 0;
            } else {
                $added = $write['specific_product'];
            }
        }

        $failure = '';
        $restricted = [];
        $db = Db::getInstance();
        // One transaction, so a rule is never left with a switch on and no
        // rows, or rows for a switch that did not save.
        $transaction = $write['restrictions'] !== [] && $db->execute('START TRANSACTION');
        try {
            if ($write['restrictions'] !== [] && !$transaction) {
                $done = false;
                $failure = 'the restrictions could not be saved';
            } elseif (!self::writeRestrictions($cartRule, $write['restrictions'])) {
                $done = false;
                $failure = 'the restrictions could not be saved';
            } elseif (array_key_exists('cart_rule', $write['restrictions'])
                && ($restricted = self::writeCompatibility($cartRule, $write['restrictions']['cart_rule'])) === null) {
                $done = false;
                $failure = 'the compatibility with the other cart rules could not be saved';
            } elseif (array_key_exists('product', $write['restrictions'])
                && !self::writeProductSelection($cartRule, $write['restrictions']['product'])) {
                $done = false;
                $failure = 'the product selection could not be saved';
            } else {
                // update() only: it leaves the other restriction tables as they are.
                $done = (bool) $cartRule->update();
                if (!$done) {
                    $failure = 'PrestaShop refused to save it';
                } elseif ($write['specific_product'] > 0) {
                    $failure = self::productSelection($idCartRule, $write['specific_product']);
                }
            }
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }
        if ($transaction) {
            $db->execute($done && $failure === '' ? 'COMMIT' : 'ROLLBACK');
        }

        if (!$done || $failure !== '') {
            SomcpLogger::log(
                'cart_rule_update_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'cart rule ' . $idCartRule . ': ' . Tools::substr($failure, 0, 500),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The cart rule could not be changed: ' . $failure . '. Part of it may be saved. Read the rule again '
                    . 'with somcp_get_cart_rule, tell the merchant what it holds now, and do not call again before.',
                true
            );
        }

        // Read back rather than echoed from the arguments: what the assistant
        // shows the merchant is what the shop stored.
        $after = SomcpToolGetCartRule::byId($idCartRule, $idLang, $idShop) ?? [];
        $changes = [];
        foreach ($write['names'] as $idNameLang => $name) {
            $iso = (string) ($plan['languages']['filled'][$idNameLang] ?? '');
            $changes[] = SomcpTool::translatedChange('name', $iso, $current['name'][$iso] ?? '', $after['name'][$iso] ?? $name);
        }
        foreach (array_keys(self::COLUMNS) as $field) {
            if (json_encode($current[$field] ?? null) !== json_encode($after[$field] ?? null)) {
                $changes[] = ['field' => $field, 'old' => $current[$field] ?? null, 'new' => $after[$field] ?? null];
            }
        }
        // Identifiers only: the names follow the language read in.
        foreach (array_keys($write['restrictions']) as $key) {
            if ($key === 'product') {
                $old = self::withoutNames($current['restrictions']['product'] ?? null);
                $new = self::withoutNames($after['restrictions']['product'] ?? null);
                if (json_encode($old) !== json_encode($new)) {
                    $changes[] = ['field' => 'restrictions.product', 'old' => $old, 'new' => $new];
                }
                continue;
            }
            $old = self::restrictionIds($current['restrictions'] ?? [], $key);
            $new = self::restrictionIds($after['restrictions'] ?? [], $key);
            if ($old !== $new) {
                $changes[] = ['field' => 'restrictions.' . $key, 'old' => $old, 'new' => $new];
            }
        }

        $result = [
            'changed' => true,
            'id_cart_rule' => $idCartRule,
            'changes' => $changes,
        ];
        // The back office restricts those rules on its own: the merchant
        // learns it from the assistant rather than at the till.
        $warnings = [];
        $warning = self::compatibilityWarning($restricted ?? []);
        if ($warning !== '') {
            $warnings[] = $warning;
        }
        if ($added > 0) {
            $warnings[] = self::productAddedWarning($added);
        }
        if ($warnings !== []) {
            $result['warning'] = implode(' ', $warnings);
        }

        // The form keeps the product it added to Product selection when the
        // discount moves away from it, and so does this tool, unless the
        // selection given in the call took it out.
        $left = (int) ($current['reduction']['id_product'] ?? 0);
        if ($left > 0 && $left !== (int) ($after['reduction']['id_product'] ?? 0)
            && self::holdsProduct(self::readProductGroups($after['restrictions']['product'] ?? null) ?? [], $left)) {
            $result['product_selection'] = 'Product ' . $left . ' is still in Product selection, as the back office keeps '
                . 'it: the rule only applies to carts that hold it until it is removed from restrictions.product.';
        }

        SomcpLogger::log(
            'cart_rule_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'cart rule ' . $idCartRule . ', ' . count($changes) . ' change(s)',
            '',
            $idEmployee
        );

        $result['cart_rule'] = $after;

        return SomcpTool::json($result);
    }
}

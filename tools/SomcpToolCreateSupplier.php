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
 * somcp_create_supplier - one supplier, with every field of the back office
 * supplier form.
 *
 * It extends the brand creation tool for what a supplier shares with a brand
 * and must not come to disagree on: a name that is one text in every language,
 * the languages being filled, texts keyed by ISO code, rich text cleaned the
 * way the back office cleans it, meta texts counted on the visible text, meta
 * keywords on the versions that still have them, and a logo taken by url or
 * upload_ref through the same guards as every other image.
 *
 * What a brand does not have is the contact block: PrestaShop keeps it on an
 * address row of the supplier, as the core's AddSupplierHandler writes it, with
 * the placeholder alias and names that handler sets. Those fields are checked
 * with the rules of the running version's Address and of the country chosen
 * (states, postal code format, DNI).
 *
 * Everything is checked before anything is written, and every problem is
 * reported at once. The supplier is written through Supplier::add(), in the
 * shop of the token, then its address through Address::add(); if either fails
 * after a row went in, what was written is deleted again. The logo comes after,
 * and one that cannot be fetched is reported without undoing the supplier.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// class below cannot be declared before the one it extends, and it answers
// with the supplier as somcp_get_supplier returns it.
require_once __DIR__ . '/SomcpToolCreateManufacturer.php';
require_once __DIR__ . '/SomcpToolGetSupplier.php';

class SomcpToolCreateSupplier extends SomcpToolCreateManufacturer
{
    /** @var array<int, string> Every argument this tool takes. */
    protected const SUPPLIER_ARGUMENTS = [
        'languages', 'name', 'description', 'phone', 'phone_mobile', 'address1', 'address2', 'postcode', 'city',
        'country', 'state', 'dni', 'meta_title', 'meta_description', 'meta_keywords', 'logo', 'active',
    ];

    /**
     * @var array<int, string> What somcp_get_supplier returns and this tool refuses, because the shop works it
     *                         out. Named, so the assistant learns why rather than meeting an "unknown field".
     */
    protected const SUPPLIER_COMPUTED = ['id_supplier', 'products_count'];

    /** @var array<int, string> The contact fields kept on the supplier's address row, as plain texts. */
    protected const SUPPLIER_CONTACT_TEXTS = ['phone', 'phone_mobile', 'address1', 'address2', 'postcode', 'city', 'dni'];

    /** @var array<string, int> PrestaShop's own sizes for a supplier: nothing shorter is asked of the merchant. */
    protected const SUPPLIER_META_LIMITS = ['meta_title' => 255, 'meta_description' => 512];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_create_supplier',
            Somcp::t('Create a supplier'),
            'Creates one supplier, as the supplier form of Catalog > Brands & Suppliers > Suppliers, '
                . 'enabled unless told otherwise. Read somcp_list_suppliers first: PrestaShop accepts two '
                . 'suppliers of the same name. Each field says who fills it: Merchant - ask and never invent; '
                . 'Assistant - write it in every language being filled and show it before the call. A logo that '
                . 'cannot be had does not stop the creation. To change a supplier use somcp_update_supplier. '
                . 'One supplier per call. Not to be retried: if the answer is lost, look for the name in '
                . 'somcp_list_suppliers before anything else.',
            self::inputSchema(),
            [SomcpScope::CATALOG_WRITE],
            [self::class, 'handle'],
            // Adding a supplier is what the suppliers page asks for in Team,
            // Permissions; editing one is a different right.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminSuppliers'),
            files: ['logo' => SomcpUpload::images()]
        ))->reachesOutside();
    }

    /**
     * The arguments, under the names somcp_get_supplier returns.
     *
     * @return array<string, mixed>
     */
    protected static function inputSchema(): array
    {
        $text = static function (string $description): array {
            return [
                'type' => 'object',
                'description' => $description . ' One text per language being filled, keyed by ISO code: {"fr": "...", "en": "..."}.',
                'additionalProperties' => ['type' => 'string'],
            ];
        };
        $plain = static function (string $description): array {
            return ['type' => 'string', 'description' => $description];
        };

        return [
            'type' => 'object',
            'properties' => [
                'languages' => [
                    'type' => 'array',
                    'description' => 'ISO codes of the languages to fill, among the active languages of the shop. '
                        . 'All of them by default. Every text must then be given in each of them.',
                    'items' => ['type' => 'string'],
                ],
                'name' => $plain('Merchant. Required, one text for every language: a supplier name is not '
                    . 'translated. 64 characters at most, without < > { } (nor ; = # before PrestaShop 9.1).'),
                'description' => $text('Assistant. The presentation of the supplier, HTML allowed.'),
                'phone' => $plain('Merchant. Phone number: digits, spaces and + - . ( ) / only, 32 characters at most.'),
                'phone_mobile' => $plain('Merchant. Mobile phone number, same rules as phone.'),
                'address1' => $plain('Merchant. Required. Street and number, 128 characters at most.'),
                'address2' => $plain('Merchant. Address line 2, 128 characters at most.'),
                'postcode' => $plain('Merchant. Postal code, 12 characters at most, in the format of the country '
                    . 'when it has one.'),
                'city' => $plain('Merchant. Required. 64 characters at most.'),
                'country' => $plain('Merchant. Required. Country, its ISO code of 2 letters (for example US), as '
                    . 'somcp_list_countries gives it.'),
                'state' => $plain('Merchant. State, its ISO code (for example FL), as somcp_list_states gives it; '
                    . 'required when the country has states, refused when it has none.'),
                'dni' => $plain('Merchant. National identification number, 16 characters at most: required when '
                    . 'the country asks for one.'),
                'meta_title' => $text('Assistant. 255 at most; over 70 cut in search. Without < > { } (nor = before PrestaShop 9.1).'),
                'meta_description' => $text('Assistant. 512 at most; over 160 cut in search. Without < > { } (nor = before PrestaShop 9.1).'),
                'meta_keywords' => $text('Assistant. PrestaShop 8, refused on 9. Up to 5 keywords, comma separated, '
                    . 'without < > = { }.'),
                'logo' => SomcpUpload::schema('Merchant. The logo.', 'the logo'),
                'active' => [
                    'type' => 'boolean',
                    'description' => 'Merchant. Enabled on the storefront; true by default.',
                ],
            ],
            'required' => ['name', 'address1', 'city', 'country'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idShop = (int) Somcp::currentShop()->id;
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        $errors = [];
        $plan = self::planSupplier($arguments, $idShop, $errors);
        if ($errors !== [] || $plan === null) {
            return SomcpTool::refused('created', $errors);
        }

        return self::asEmployee($idEmployee, static function () use ($plan, $idShop, $idEmployee): array {
            return self::addSupplier($plan, $idShop, $idEmployee);
        });
    }

    /**
     * Turns the arguments into what will be written, or says everything that is wrong with them.
     *
     * Nothing is written here, so a refused call leaves the shop exactly as it was.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>|null
     */
    private static function planSupplier(array $arguments, int $idShop, array &$errors): ?array
    {
        array_push($errors, ...SomcpTool::unknownFields($arguments, self::SUPPLIER_ARGUMENTS, self::SUPPLIER_COMPUTED));

        $languages = self::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return null;
        }

        $probe = new Supplier();
        $plan = [
            'languages' => $languages,
            'fields' => [
                'name' => self::manufacturerName($arguments, $probe, $errors, true, 'supplier'),
                'active' => true,
            ],
            'texts' => [],
            'address' => self::supplierAddress($arguments, $idShop, $errors),
            'logo' => SomcpUpload::argument($arguments, 'logo', $errors, 'logo'),
        ];

        if (array_key_exists('active', $arguments)) {
            // A boolean only: "false" cast to bool is true, and would show a
            // supplier the merchant asked to keep disabled.
            if (!is_bool($arguments['active'])) {
                $errors[] = 'active: true or false';
            } else {
                $plan['fields']['active'] = $arguments['active'];
            }
        }

        self::richTexts($arguments, ['description'], $languages, $probe, $plan, $errors);
        self::metaWithin($arguments, self::SUPPLIER_META_LIMITS, $languages, $probe, $plan, $errors);
        self::metaKeywords($arguments, $languages, $probe, $plan, $errors);

        // The same checks the core's AddSupplierHandler runs before add(), on
        // both whole objects, as a last net for a rule of the running version
        // none of the above knew.
        if ($errors === []) {
            $candidate = new Supplier();
            self::fill($candidate, $plan['fields'] + self::completeTexts($plan['texts'], $languages));
            foreach ([$candidate->validateFields(false, true), $candidate->validateFieldsLang(false, true)] as $check) {
                if ($check !== true) {
                    $errors[] = 'supplier: ' . strip_tags((string) $check);
                }
            }
            $address = new Address();
            self::fill($address, $plan['address']);
            if (($check = $address->validateFields(false, true)) !== true) {
                $errors[] = 'contact details: ' . strip_tags((string) $check);
            }
        }

        return $plan;
    }

    /**
     * The contact fields, as the properties of the supplier's address row.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array<string, mixed>
     */
    protected static function supplierAddress(array $arguments, int $idShop, array &$errors): array
    {
        // The placeholders the core's AddSupplierHandler writes: an address
        // row needs an alias and a name, which a supplier form does not ask.
        $address = [
            'alias' => 'supplier',
            'firstname' => 'supplier',
            'lastname' => 'supplier',
            'id_country' => 0,
            'id_state' => 0,
        ];
        foreach (self::SUPPLIER_CONTACT_TEXTS as $field) {
            $address[$field] = '';
            if (!array_key_exists($field, $arguments)) {
                continue;
            }
            $value = self::string($arguments[$field]);
            if ($value === null) {
                $errors[] = $field . ': a text, the same in every language';
                continue;
            }
            $address[$field] = trim($value);
        }

        $country = self::supplierCountry($arguments, $idShop, $errors);
        if ($country !== null) {
            $address['id_country'] = (int) $country->id;
            $address['id_state'] = self::supplierState($arguments, $country, $errors);
        }

        // Checked against the core's Address, whose definition holds the rules
        // and sizes of the running version; the DNI check also asks the
        // country, so the country is set on the probe first.
        $probe = new Address();
        $probe->id_country = (int) $address['id_country'];
        $reasons = [
            'phone' => 'digits, spaces and + - . ( ) / only, 32 characters at most',
            'phone_mobile' => 'digits, spaces and + - . ( ) / only, 32 characters at most',
            'address1' => 'required, 128 characters at most, without ! < > ? = + @ { } _ $ %',
            'address2' => '128 characters at most, without ! < > ? = + @ { } _ $ %',
            'postcode' => '12 characters at most, letters, digits, spaces and - only',
            'city' => 'required, 64 characters at most, without ! < > ; ? = + @ # " ° { } _ $ %',
            'dni' => $country !== null && $country->need_identification_number
                ? 'required by ' . $country->iso_code . ', 16 characters at most, letters, digits, . and - only'
                : '16 characters at most, letters, digits, . and - only',
        ];
        foreach (self::SUPPLIER_CONTACT_TEXTS as $field) {
            if (($check = $probe->validateField($field, $address[$field])) !== true) {
                $errors[] = $field . ': ' . $reasons[$field] . ' - ' . self::reason($check);
            }
        }

        // PrestaShop's own rule for the country: the format the checkout asks
        // of a customer, which the supplier form does not enforce but which
        // the shop shows and prints with the address.
        if ($country !== null && $address['postcode'] !== '' && !$country->checkZipCode((string) $address['postcode'])) {
            $errors[] = 'postcode: not in the format of ' . $country->iso_code . ' ('
                . str_replace(['N', 'L', 'C'], ['0', 'A', $country->iso_code], (string) $country->zip_code_format) . ')';
        }

        return $address;
    }

    /**
     * The country given, among the countries of this shop.
     *
     * Public so the tax rule tools read a country as the address tools do,
     * with the same refusal line.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return Country|null
     */
    public static function supplierCountry(array $arguments, int $idShop, array &$errors): ?Country
    {
        if (!array_key_exists('country', $arguments)) {
            $errors[] = 'country: required, the ISO code of the country';

            return null;
        }
        $iso = self::string($arguments['country']);
        $iso = $iso === null ? '' : Tools::strtoupper(trim($iso));
        // Validated before the query: Country::getByIso() would stop the
        // request on a malformed code.
        $found = Validate::isLanguageIsoCode($iso) ? self::shopCountries($idShop, $iso) : [];
        $idCountry = (int) array_key_first($found);
        $country = $idCountry > 0 ? new Country($idCountry) : null;
        if ($country === null || !Validate::isLoadedObject($country)) {
            // The line of every tool that takes a country: the code given
            // back, and where the right ones are read.
            $errors[] = SomcpTool::notFound('country', 'country', $iso, 'somcp_list_countries', 'ISO code');

            return null;
        }

        return $country;
    }

    /**
     * The countries of this shop, by id_country, with their ISO code.
     *
     * Read through country_shop, which Country::getByIso() does not look at,
     * active or not as the Country list of the tax rule form offers them.
     * Public and shared so one code and the All of a tax rule row go through
     * the same join.
     *
     * @param int $idShop
     * @param string $iso one ISO code, already validated, or '' for every country
     *
     * @return array<int, string>
     */
    public static function shopCountries(int $idShop, string $iso = ''): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_country`, c.`iso_code` FROM `' . _DB_PREFIX_ . 'country` c'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'country_shop` cs ON cs.`id_country` = c.`id_country` AND cs.`id_shop` = ' . (int) $idShop
            . ($iso === '' ? '' : ' WHERE c.`iso_code` = \'' . pSQL($iso) . '\'')
            . ' ORDER BY c.`id_country`'
        );
        $countries = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $countries[(int) $row['id_country']] = (string) $row['iso_code'];
        }

        return $countries;
    }

    /**
     * The state given, which must be one of the country's when it has states.
     *
     * Public so the contact details of the shop require and refuse a state
     * with the same lines as every address tool.
     *
     * @param array<string, mixed> $arguments
     * @param Country $country
     * @param array<int, string> $errors
     *
     * @return int 0 when the country has no states
     */
    public static function supplierState(array $arguments, Country $country, array &$errors): int
    {
        $hasStates = (bool) $country->contains_states;
        if (!array_key_exists('state', $arguments) || $arguments['state'] === '' || $arguments['state'] === null) {
            if ($hasStates) {
                $errors[] = 'state: required, ' . $country->iso_code . ' has states - give the ISO code of one';
            }

            return 0;
        }
        if (!$hasStates) {
            // Stored, it would print a state the country does not have.
            $errors[] = 'state: ' . $country->iso_code . ' has no states, leave the field out';

            return 0;
        }

        return self::stateOf($country, $arguments['state'], 'state', $errors);
    }

    /**
     * One state of the country, by its ISO code, or 0 with the reason.
     *
     * Public so every tool that takes a state by its code looks it up and
     * words its refusal the same way, whatever the field is called.
     *
     * @param Country $country
     * @param mixed $value
     * @param string $path the field named in the refusal
     * @param array<int, string> $errors
     *
     * @return int
     */
    public static function stateOf(Country $country, $value, string $path, array &$errors): int
    {
        $iso = self::string($value);
        $iso = $iso === null ? '' : Tools::strtoupper(trim($iso));
        $idState = Validate::isStateIsoCode($iso) ? (int) State::getIdByIso($iso, (int) $country->id) : 0;
        if ($idState <= 0) {
            $errors[] = SomcpTool::notFoundOf($path, 'state', (string) $country->iso_code, $iso, 'somcp_list_states', 'ISO code');
        }

        return $idState;
    }

    /**
     * Writes the supplier, its address, then its logo, and answers with what was stored.
     *
     * @param array<string, mixed> $plan
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function addSupplier(array $plan, int $idShop, int $idEmployee): array
    {
        $supplier = new Supplier();
        self::fill($supplier, $plan['fields'] + self::completeTexts($plan['texts'], $plan['languages']));
        // The shop of the token, never the context's list, so on a multistore
        // installation the supplier goes to that shop only, as the back office
        // does when one shop is selected.
        $supplier->id_shop_list = [$idShop];

        $address = new Address();
        try {
            $done = $supplier->add();
            $failure = $done ? '' : 'PrestaShop refused to save it';
            if ($done) {
                // Linked from the start, rather than added first and linked
                // after as the core's handler does: a failure in between would
                // otherwise leave an address that belongs to nobody.
                self::fill($address, $plan['address'] + ['id_supplier' => (int) $supplier->id]);
                $done = $address->add();
                $failure = $done ? '' : 'PrestaShop refused to save its contact details';
            }
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }

        if (!$done) {
            $kept = false;
            try {
                if ((int) $address->id > 0) {
                    $kept = !$address->delete();
                }
                if ((int) $supplier->id > 0) {
                    $kept = !$supplier->delete() || $kept;
                }
            } catch (Throwable $e) {
                $kept = true;
            }
            SomcpLogger::log(
                'supplier_create_failed',
                SomcpLogger::OUTCOME_FAILURE,
                Tools::substr($failure, 0, 500) . ($kept ? ', supplier ' . (int) $supplier->id . ' could not be removed' : ''),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The supplier could not be created: ' . $failure . '. '
                    . ($kept
                        ? 'It could not be removed either: supplier ' . (int) $supplier->id . ' exists in an '
                            . 'incomplete state. Tell the merchant to check it in the back office; do not call again.'
                        : 'Nothing was kept.'),
                true
            );
        }

        $idSupplier = (int) $supplier->id;
        $logo = $plan['logo'] === null
            ? null
            : self::storeLogoIn($idSupplier, $plan['logo'], _PS_SUPP_IMG_DIR_, 'suppliers', 'supplier_mini_');

        SomcpLogger::log(
            'supplier_created',
            SomcpLogger::OUTCOME_SUCCESS,
            'supplier ' . $idSupplier . (!empty($logo['stored']) ? ' with its logo' : ''),
            '',
            $idEmployee
        );

        return SomcpTool::json([
            'created' => true,
            'id_supplier' => $idSupplier,
            'seo_warnings' => SomcpTool::withMetaLengthAdvice(self::manufacturerWarnings($plan, 'supplier'), $plan) ?: new stdClass(),
            'logo' => $logo,
            // Read back rather than echoed from the arguments: what the
            // assistant shows the merchant is what the shop stored.
            'supplier' => SomcpToolGetSupplier::supplier($idSupplier, (int) $plan['languages']['fallback'], $idShop),
        ]);
    }
}

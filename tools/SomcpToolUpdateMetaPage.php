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
 * somcp_update_meta_page - the title, meta description and friendly URL of one
 * of the shop's own pages (contact, new products, search...), the rows of
 * Shop Parameters > Traffic & SEO.
 *
 * Every value is checked and compared with what the page holds before
 * anything is written, so a call that would change nothing writes nothing.
 * The write is one Meta::update() in the shop of the token: meta_lang is per
 * shop, and the other shops keep their own texts. The back office handler
 * (EditMetaHandler on 8 and 9) only checks the shape of a friendly URL; this
 * tool also refuses one another page of the shop already uses in that
 * language, since the dispatcher would then send both addresses to one page.
 * Meta keywords exist on PrestaShop 8 only: PrestaShop 9 dropped the field
 * and its column.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// employee switch, the search result lengths, the translated field reader and
// the address of a page below are theirs.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolAuditProductSeo.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';
require_once __DIR__ . '/SomcpToolListMetaPages.php';

class SomcpToolUpdateMetaPage
{
    /**
     * @var array<string, string> The translatable fields this tool writes, by
     *                            the name every SEO tool gives them, to the
     *                            Meta property that stores each
     */
    private const TEXTS = [
        'meta_title' => 'title',
        'meta_description' => 'description',
        'meta_keywords' => 'keywords',
        'link_rewrite' => 'url_rewrite',
    ];

    /**
     * @var array<string, string> The names this tool took before it used the
     *                            ones of the other SEO tools: a client built
     *                            on them is told what to send instead
     */
    private const RENAMED = [
        'title' => 'meta_title',
        'description' => 'meta_description',
        'keywords' => 'meta_keywords',
        'url_rewrite' => 'link_rewrite',
    ];

    /**
     * @var array<int, string> What somcp_list_meta_pages answers for a page
     *                         and this tool does not set: taken as the list
     *                         gives them, so an item can be given back whole
     */
    private const READ_ONLY = ['page', 'url', 'configurable'];

    /** The column's own size, the smaller of the two: varchar(254) on PrestaShop 8, 255 on 9. */
    private const URL_REWRITE_MAX = 254;

    /** The column's own size. */
    private const KEYWORDS_MAX = 255;

    /** The home page, served at the root of the shop: it has no friendly URL. */
    private const HOME = 'index';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_meta_page',
            Somcp::t('Change the SEO of a shop page'),
            'Changes the Page title, Meta description and Rewritten URL of one of the shop\'s own pages, in '
                . 'the languages filled, as the page form of Shop Parameters > Traffic & SEO does. Meta keywords exist on PrestaShop 8 only. Take id_meta from somcp_list_meta_pages, '
                . 'never guess one, and show the merchant the new values first: a new Rewritten URL breaks the old '
                . 'address. Pages whose configurable is false are refused; for a CMS page, use '
                . 'somcp_update_cms_seo. One page per call. Not to be retried: if the answer is lost, read it '
                . 'with somcp_list_meta_pages, whose item given back whole changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_meta' => [
                        'type' => 'integer',
                        'description' => 'The page to change, from somcp_list_meta_pages.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to fill, among the active languages of the shop. '
                            . 'All of them by default. Every text must then be given in each of them.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'As somcp_list_meta_pages returns it: the language its plain texts are in, '
                            . 'filled alone when languages is left out.',
                    ],
                    'meta_title' => [
                        'type' => 'object',
                        'description' => 'Assistant, approved by the merchant. The Page title, per ISO code: 128 '
                            . 'at most; over 70 cut in search. Without < > = { }; an empty text removes it.',
                        'additionalProperties' => ['type' => 'string'],
                    ],
                    'meta_description' => [
                        'type' => 'object',
                        'description' => 'Assistant, approved by the merchant. The Meta description, per ISO code: '
                            . '255 at most; over 160 cut in search. Without < > = { }.',
                        'additionalProperties' => ['type' => 'string'],
                    ],
                    'meta_keywords' => [
                        'type' => 'object',
                        'description' => 'Assistant, approved by the merchant. The Meta keywords, per ISO code, '
                            . 'separated by commas: 255 characters at most; an empty text removes them. PrestaShop 8 '
                            . 'only.',
                        'additionalProperties' => ['type' => 'string'],
                    ],
                    'link_rewrite' => [
                        'type' => 'object',
                        'description' => 'Assistant, approved by the merchant. The Rewritten URL, per ISO code: '
                            . 'letters, digits and hyphens, 254 characters at most, required in the default language, '
                            . 'unique in the shop. The home page has none.',
                        'additionalProperties' => ['type' => 'string'],
                    ],
                    // Declared so a client that checks arguments against the
                    // schema lets an item of the list through whole.
                    'page' => ['description' => 'Read by somcp_list_meta_pages: taken only as the list gives it, so an item can be given back whole.'],
                    'url' => ['description' => 'Read by somcp_list_meta_pages: taken only as the list gives it, so an item can be given back whole.'],
                    'configurable' => ['description' => 'Read by somcp_list_meta_pages: taken only as the list gives it, so an item can be given back whole.'],
                ],
                'required' => ['id_meta'],
                'additionalProperties' => false,
            ],
            [SomcpScope::SEO_WRITE],
            [self::class, 'handle'],
            // The pages are edited under Shop Parameters > Traffic & SEO,
            // whose controller is AdminMeta, and changing one takes the edit
            // right there.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminMeta')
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

        // An unknown page, or one Traffic & SEO does not list, is reported
        // with the misspelt fields of the same call, so one answer lists
        // every mistake.
        $idMeta = SomcpTool::id($arguments, 'id_meta');
        $meta = self::page($idMeta, $idShop);
        $own = array_merge(['id_meta'], self::READ_ONLY);
        if ($meta === null || !(bool) $meta->configurable) {
            $errors = self::fieldProblems($arguments, $own);
            if ($meta !== null) {
                $errors[] = self::notConfigurable($meta);
            } else {
                $errors[] = $idMeta > 0
                    ? SomcpTool::notFound('id_meta', 'page', $idMeta, 'somcp_list_meta_pages')
                    : SomcpTool::notAnIdentifier('id_meta');
            }

            return SomcpTool::refused('changed', $errors);
        }

        // The language an item of somcp_list_meta_pages carries fills its
        // plain texts, as the other updates take the read they answer.
        $errors = [];
        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        self::readOnly($arguments, $meta, $idShop, $errors);
        $plan = self::plan($arguments, $meta, $idShop, $errors, $own);
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'id_meta' => (int) $meta->id,
                'reason' => 'The page already holds every value given. Nothing was written.',
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($meta, $plan, $idShop, $idEmployee): array {
            return self::apply($meta, $plan, $idShop, $idEmployee);
        });
    }

    /**
     * Why a page Traffic & SEO does not list is refused: the same sentence
     * for somcp_delete_meta_page, which refuses those pages too.
     *
     * @param Meta $meta
     *
     * @return string
     */
    public static function notConfigurable(Meta $meta): string
    {
        return 'id_meta: the page ' . (string) $meta->page . ' takes its texts from each product, '
            . 'category or CMS page, and Traffic & SEO does not list it - change the product, category or '
            . 'page itself with its own tool';
    }

    /**
     * Refuses page, url and configurable when they differ from the page as
     * somcp_list_meta_pages reads it, in the language the item was read in:
     * equal, they are an item given back and change nothing.
     *
     * @param array<string, mixed> $arguments
     * @param Meta $meta a page Traffic & SEO lists
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function readOnly(array $arguments, Meta $meta, int $idShop, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::READ_ONLY));
        if ($given === []) {
            return;
        }
        $read = ['page' => (string) $meta->page, 'configurable' => (bool) $meta->configurable, 'url' => null];
        if (array_key_exists('url', $given)) {
            // The address the list gives, in the language of the item, the
            // shop default when none is given, as the list reads it.
            $language = SomcpTool::readLanguage(
                array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
                $idShop
            );
            if ($language === null) {
                // The unknown language is already named by withLanguage():
                // no address to compare the given one with.
                unset($given['url']);
            } else {
                $read['url'] = SomcpToolListMetaPages::url(
                    Somcp::legacyContext()->link ?? new Link(),
                    $read['page'],
                    $language[0],
                    $idShop
                );
            }
        }
        foreach (self::READ_ONLY as $field) {
            if (array_key_exists($field, $given) && $given[$field] !== $read[$field]) {
                $errors[] = $field . ': read only';
            }
        }
    }

    /**
     * The misspelt fields, and the former names with the one to send now, in
     * place of the "not a field" line they would otherwise get.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $own the fields that name the page: id_meta here, page for somcp_create_meta_page
     *
     * @return array<int, string>
     */
    private static function fieldProblems(array $arguments, array $own): array
    {
        return SomcpTool::unknownFields(
            $arguments,
            array_merge($own, ['languages', 'language'], array_keys(self::TEXTS)),
            [],
            '',
            self::RENAMED
        );
    }

    /**
     * The page with its texts in this shop, every language loaded, or null.
     * Public: somcp_delete_meta_page loads the page it deletes the same way.
     *
     * @param mixed $id
     * @param int $idShop
     *
     * @return Meta|null
     */
    public static function page($id, int $idShop): ?Meta
    {
        $idMeta = is_int($id) ? $id : 0;
        if ($idMeta <= 0) {
            return null;
        }
        // meta has no shop association: every page exists in every shop, and
        // only its texts in meta_lang are per shop, loaded for this one.
        $meta = new Meta($idMeta, null, $idShop);

        return Validate::isLoadedObject($meta) ? $meta : null;
    }

    /**
     * What will be written, or every reason the call is refused.
     *
     * A value equal to what the page holds is left out, so what remains is
     * exactly what changes. Public: somcp_create_meta_page checks its texts
     * here, on a Meta not saved yet whose page is set, so a page is created
     * under the rules it is later changed with.
     *
     * @param array<string, mixed> $arguments
     * @param Meta $meta
     * @param int $idShop
     * @param array<int, string> $errors
     * @param array<int, string> $own the fields that name the page in the calling tool
     *
     * @return array{texts: array<string, array<int, string>>, changes: array<int, array<string, mixed>>, moved: array<int, string>, isos: array<int, string>}
     */
    public static function plan(array $arguments, Meta $meta, int $idShop, array &$errors, array $own): array
    {
        $plan = ['texts' => [], 'changes' => [], 'moved' => [], 'isos' => []];

        $errors = array_merge($errors, self::fieldProblems($arguments, $own));

        if (array_key_exists('meta_keywords', $arguments) && !self::hasKeywords()) {
            // The list answers null for the field on PrestaShop 9: that null
            // given back is no change, only a text is named.
            if ($arguments['meta_keywords'] !== null) {
                $errors[] = SomcpTool::notOnThisVersion('meta_keywords', 'Meta keywords field');
            }
            unset($arguments['meta_keywords']);
        }

        // The rule of the catalogue write tools (#149): the languages being
        // filled, all active ones by default, and each text keyed by them, so
        // a text read from one tool is given back to this one the same way.
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return $plan;
        }
        $idLangDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);

        foreach (self::TEXTS as $name => $field) {
            $texts = SomcpToolCreateProduct::texts($arguments, $name, $name, $languages, $errors);
            foreach ($texts ?? [] as $idLang => $text) {
                $iso = $languages['filled'][$idLang];
                $where = $name . ' (' . $iso . ')';
                $previous = SomcpToolUpdateCmsSeo::textOf(self::stored($meta, $field), $idLang);
                if ($field === 'url_rewrite' && (string) $meta->page === self::HOME) {
                    // The dispatcher serves the home page at the root of the
                    // shop and never reads a rewritten URL for it. The value
                    // it holds is accepted unchanged, so a page read can be
                    // given back as it is.
                    if (trim($text) !== $previous) {
                        $errors[] = $where . ': the home page is served at the root of the shop and has no friendly URL';
                    }
                    continue;
                }
                $new = self::checked($field, trim($text), $idLang, $idLang === $idLangDefault, $meta, $idShop, $where, $errors);
                if ($new === null) {
                    continue;
                }
                if ($new === $previous) {
                    continue;
                }
                $plan['texts'][$field][$idLang] = $new;
                $plan['isos'][$idLang] = $iso;
                // The entry every update tool records for a translated text:
                // the field, and its language beside it.
                $plan['changes'][] = SomcpTool::translatedChange($name, (string) $iso, $previous, $new);
                if ($field === 'url_rewrite') {
                    $plan['moved'][$idLang] = $iso;
                }
            }
        }

        return $plan;
    }

    /**
     * One text as it will be stored, or null with the reason in $errors.
     *
     * @param string $field
     * @param string $text
     * @param int $idLang
     * @param bool $isDefaultLanguage
     * @param Meta $meta
     * @param int $idShop
     * @param string $where
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    private static function checked(string $field, string $text, int $idLang, bool $isDefaultLanguage, Meta $meta, int $idShop, string $where, array &$errors): ?string
    {
        if ($field === 'url_rewrite') {
            // The form requires the Rewritten URL in the shop default
            // language only: the other languages fall back on it.
            if ($text === '') {
                if ($isDefaultLanguage) {
                    $errors[] = $where . ': required in the shop default language, the page would lose its address';

                    return null;
                }

                return $text;
            }
            // Checked as typed, as IsUrlRewriteValidator does in the form,
            // rather than rewritten: a URL changed without a word is not the
            // one the merchant approved. isLinkRewrite() follows
            // PS_ALLOW_ACCENTED_CHARS_URL like the form.
            if (!Validate::isLinkRewrite($text)) {
                $errors[] = $where . ': "Only letters and hyphens are allowed." - as the form says; no spaces, no other characters';

                return null;
            }
            if (Tools::strlen($text) > self::URL_REWRITE_MAX) {
                $errors[] = $where . ': ' . self::URL_REWRITE_MAX . ' characters at most';

                return null;
            }
            $taken = Db::getInstance()->getValue(
                'SELECT m.`page` FROM `' . _DB_PREFIX_ . 'meta_lang` ml'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'meta` m ON m.`id_meta` = ml.`id_meta`'
                . ' WHERE ml.`id_shop` = ' . (int) $idShop . ' AND ml.`id_lang` = ' . (int) $idLang
                . ' AND ml.`id_meta` != ' . (int) $meta->id
                . ' AND ml.`url_rewrite` = \'' . pSQL($text) . '\''
            );
            if ($taken !== false && $taken !== null) {
                $errors[] = $where . ': "' . $text . '" is already the friendly URL of the page ' . (string) $taken . ' in this language';

                return null;
            }
        } elseif ($field === 'title' || $field === 'description') {
            // Refused only past the column the SEO & URLs form stores (128 and
            // 255), through the rule every SEO write shares; the advice it
            // collects is dropped here because warnings() advises on the text
            // actually stored.
            $max = SomcpTool::columnSize($meta, $field, $field === 'title' ? 128 : 255);
            $recommended = $field === 'title' ? SomcpTool::META_TITLE_RECOMMENDED : SomcpTool::metaDescriptionRecommended();
            $advice = [];
            if (!SomcpTool::seoTextLength($where, Tools::strlen($text), $max, $recommended, $errors, $advice)) {
                return null;
            }
        } elseif ($field === 'keywords' && Tools::strlen($text) > self::KEYWORDS_MAX) {
            $errors[] = $where . ': ' . self::KEYWORDS_MAX . ' characters at most, ' . Tools::strlen($text) . ' given';

            return null;
        }

        // The page's own rule for the column, the one update() would apply.
        $check = $meta->validateField($field, $text, $idLang);
        if ($check !== true) {
            $errors[] = $where . ': ' . (is_string($check) ? strip_tags($check) : 'not accepted by PrestaShop');

            return null;
        }

        return $text;
    }

    /**
     * Writes the change and answers with what was stored.
     *
     * @param Meta $meta
     * @param array{texts: array<string, array<int, string>>, changes: array<int, array<string, mixed>>, moved: array<int, string>, isos: array<int, string>} $plan
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function apply(Meta $meta, array $plan, int $idShop, int $idEmployee): array
    {
        $idMeta = (int) $meta->id;
        foreach ($plan['texts'] as $field => $values) {
            $current = is_array($meta->{$field}) ? $meta->{$field} : [];
            $meta->{$field} = array_replace($current, $values);
        }
        // The shop of the token only: meta_lang of the other shops keeps its texts.
        $meta->id_shop_list = [$idShop];

        try {
            $done = $meta->validateFields(false) === true && $meta->validateFieldsLang(false) === true && $meta->update();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }
        if (!$done) {
            SomcpLogger::log(
                'meta_page_update_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'meta ' . $idMeta . ': ' . Tools::substr($failure, 0, 500),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The page could not be changed: ' . $failure . '. Read it again with somcp_list_meta_pages, tell the '
                    . 'merchant what it holds now, and do not call again before.',
                true
            );
        }

        $stored = new Meta($idMeta, null, $idShop);
        SomcpLogger::log(
            'meta_page_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'meta ' . $idMeta . ', ' . count($plan['changes']) . ' change(s)',
            '',
            $idEmployee
        );

        $warnings = self::warnings($stored, $plan);

        return SomcpTool::json([
            'changed' => true,
            'id_meta' => $idMeta,
            'changes' => $plan['changes'],
            'seo_warnings' => $warnings === [] ? new stdClass() : $warnings,
            // Read back rather than echoed from the arguments: what the
            // assistant shows the merchant is what the shop stored.
            'page' => self::describe($stored, $plan['isos']),
        ]);
    }

    /**
     * What search results will make of the languages changed.
     *
     * @param Meta $stored
     * @param array{texts: array<string, array<int, string>>, changes: array<int, array<string, mixed>>, moved: array<int, string>, isos: array<int, string>} $plan
     *
     * @return array<string, array<int, string>>
     */
    private static function warnings(Meta $stored, array $plan): array
    {
        $warnings = [];
        foreach ($plan['isos'] as $idLang => $iso) {
            // The sentence every tool gives, under the names this tool takes.
            foreach ([
                SomcpTool::metaLengthAdvice(
                    'meta_title',
                    Tools::strlen(SomcpToolUpdateCmsSeo::textOf($stored->title, $idLang)),
                    SomcpTool::META_TITLE_RECOMMENDED
                ),
                SomcpTool::metaLengthAdvice(
                    'meta_description',
                    Tools::strlen(SomcpToolUpdateCmsSeo::textOf($stored->description, $idLang)),
                    SomcpTool::metaDescriptionRecommended()
                ),
            ] as $advice) {
                if ($advice !== null) {
                    $warnings[$iso][] = $advice;
                }
            }
            if (isset($plan['moved'][$idLang])) {
                $warnings[$iso][] = 'link_rewrite changed: the old address of the page no longer works';
            }
        }

        return $warnings;
    }

    /**
     * The page's search engine fields, in the languages changed, under the
     * names somcp_list_meta_pages uses. Public: somcp_delete_meta_page
     * answers the texts of the page it deletes with it.
     *
     * @param Meta $stored
     * @param array<int, string> $isos
     *
     * @return array<string, mixed>
     */
    public static function describe(Meta $stored, array $isos): array
    {
        $texts = [];
        foreach ($isos as $idLang => $iso) {
            $texts[$iso] = [
                'meta_title' => SomcpToolUpdateCmsSeo::textOf($stored->title, $idLang),
                'meta_description' => SomcpToolUpdateCmsSeo::textOf($stored->description, $idLang),
                'meta_keywords' => self::hasKeywords() ? SomcpToolUpdateCmsSeo::textOf(self::stored($stored, 'keywords'), $idLang) : null,
                'link_rewrite' => SomcpToolUpdateCmsSeo::textOf($stored->url_rewrite, $idLang),
            ];
        }

        return [
            'id_meta' => (int) $stored->id,
            'page' => (string) $stored->page,
            'texts' => $texts === [] ? new stdClass() : $texts,
        ];
    }

    /**
     * One field of the page as the object holds it.
     *
     * Read by a name only known at run time: keywords is declared on
     * PrestaShop 8 and gone from the class on 9, so a literal property
     * access would not type-check against both versions.
     *
     * @param Meta $meta
     * @param string $field
     *
     * @return mixed
     */
    private static function stored(Meta $meta, string $field)
    {
        return $meta->{$field} ?? null;
    }

    /**
     * Whether this PrestaShop still has the Meta keywords field.
     *
     * Read from the object's definition rather than the version number: it
     * is what validateFieldsLang() and update() write.
     *
     * @return bool
     */
    public static function hasKeywords(): bool
    {
        return isset(Meta::$definition['fields']['keywords']);
    }
}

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
 * somcp_create_link_block - adds a link block to Design > Link List, the
 * module ps_linklist, what New block then Save do: the name per language,
 * the hook, and what the block links to.
 *
 * The module writes its blocks with a query builder, with no object to call
 * (LinkBlockRepository::create()): the tool makes the same insertions, in
 * the same order, inside one transaction. fields(), registerHook() and
 * clearCache() are public so the update of a block checks and writes by the
 * same rules.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule and the block read are those of the read; the languages
// and the employee those of the other write tools.
require_once __DIR__ . '/SomcpToolListLinkBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolCreateLinkBlock
{
    /** @var int The longest name the form takes (its Length constraint, the size of the column). */
    public const NAME_MAX = 40;

    /** @var array<int, string> The pages the form offers under Product pages, from the module's services. */
    public const PRODUCT_PAGES = ['prices-drop', 'new-products', 'best-sales'];

    /**
     * The pages the form offers under Static content, from the module's
     * services; the form only shows those the shop has a meta page for,
     * which leaves registration to PrestaShop 9.
     *
     * @var array<int, string>
     */
    public const STATIC_PAGES = ['contact', 'sitemap', 'stores', 'authentication', 'registration', 'my-account'];

    /** @var array<int, string> What somcp_list_link_blocks answers that the shop gives a new block. */
    private const COMPUTED = ['id_link_block', 'id_hook', 'position'];

    /** @var array<int, string> The fields a block is written from, shared with the update. */
    public const FIELDS = ['name', 'hook', 'cms', 'product_pages', 'static_pages', 'categories', 'custom_links', 'languages', 'language'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_create_link_block',
            Somcp::t('Add a link block'),
            'Adds a link block to Design > Link List (ps_linklist, the footer links of Classic and Hummingbird), '
                . 'as New block then Save: name per language, hook by name, CMS pages, product pages, static pages, '
                . 'categories and custom links (title and URL per language). A language left out takes the default '
                . 'language\'s. A block of somcp_list_link_blocks is taken as it is. Changes the storefront at once: '
                . 'show the merchant the block and ask before calling. Not replayable: each call adds a block; to change a block use somcp_update_link_block.',
            self::schema(),
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // New block on the Link List page of Design.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminLinkWidget')
        ))->onModule(SomcpNativeModules::PS_LINKLIST);
    }

    /**
     * The input schema, shared with the update, which adds id_link_block.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $text = static function (string $what): array {
            return [
                'type' => ['object', 'string'],
                'description' => $what . ' per ISO code among languages, or one text with language. A language left '
                    . 'out takes the default language\'s.',
            ];
        };
        $properties = [
            'name' => $text('Merchant. Name of the block, 40 characters at most,'),
            'hook' => [
                'type' => 'string',
                'description' => 'Hook: a display hook by name, such as displayFooter, as somcp_list_link_blocks answers it.',
            ],
            'cms' => [
                'type' => 'array',
                'description' => 'Content pages: id_cms values from somcp_list_cms_pages, or the cms entries of the read.',
                'items' => ['type' => ['integer', 'object']],
            ],
            'product_pages' => [
                'type' => 'array',
                'description' => 'Product pages: among prices-drop, new-products, best-sales, or the entries of the read.',
                'items' => ['type' => ['string', 'object']],
            ],
            'static_pages' => [
                'type' => 'array',
                'description' => 'Static content: among contact, sitemap, stores, authentication, my-account, and '
                    . 'registration on PrestaShop 9, or the entries of the read.',
                'items' => ['type' => ['string', 'object']],
            ],
            'categories' => [
                'type' => 'array',
                'description' => 'Categories: id_category values from somcp_list_categories, or the entries of the read.',
                'items' => ['type' => ['integer', 'object']],
            ],
            'custom_links' => [
                'type' => 'array',
                'description' => 'Merchant. Custom content: each {"title", "url"}, each a text per ISO code or one text '
                    . 'with language, both required in the default language.',
                'items' => ['type' => 'object'],
            ],
            'languages' => [
                'type' => 'array',
                'description' => 'ISO codes of the languages to write, among the active languages of the shop. All '
                    . 'of them by default; the others take the default language\'s texts.',
                'items' => ['type' => 'string'],
            ],
            'language' => [
                'type' => 'string',
                'description' => 'The language plain texts are in, written alone when languages is left out.',
            ],
        ];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_list_link_blocks returns it: not taken here, the shop gives it.'];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => ['name', 'hook'],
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
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(self::FIELDS, self::COMPUTED));
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments)) {
                $errors[] = $field . ': not taken when adding a block - the shop gives it';
            }
        }
        // Without the module its tables may not exist: nothing is checked
        // against them.
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListLinkBlocks::MODULE)) {
            $errors[] = SomcpToolListLinkBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';

            return SomcpTool::refused('created', $errors);
        }

        $block = self::fields($arguments, $idShop, $errors, null);
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('created', $errors);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($block, $idShop, $idEmployee): array {
            return self::write($block, $idShop, $idEmployee);
        });
    }

    /**
     * Reads and checks every field of a block, as the form's Save checks
     * them, and answers what is written: id_hook and hook, content (the
     * stored JSON), names and custom (by language identifier, custom null
     * for a language with no custom link), and id_lang, the language of the
     * call. Every problem goes to $errors.
     *
     * Public: somcp_update_link_block checks its fields by the same rules.
     * $current is what the block holds, in the shape answered here, so a
     * field left out keeps it; null when adding one, where name and hook are
     * required.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     * @param array<string, mixed>|null $current
     *
     * @return array<string, mixed>|null
     */
    public static function fields(array $arguments, int $idShop, array &$errors, ?array $current): ?array
    {
        $idDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        $isoDefault = Tools::strtolower((string) Language::getIsoById($idDefault));
        // Every language of the shop gets its row, inactive ones included,
        // as the module's updateLanguages() writes them.
        $all = array_map('intval', Language::getIDs(false));

        // The languages to write, read as every other write reads them: a
        // language of a read given back fills that one language, and plain
        // texts are only taken when one language is being filled.
        $read = array_key_exists('language', $arguments) ? SomcpTool::readLanguage($arguments, $idShop) : null;
        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($current !== null && $languages !== null) {
            $arguments = self::withoutGivenBack($arguments, $current, $languages);
        }

        // id_lang: the language the answer reads the block in, that of the
        // call, the shop default otherwise.
        $block = ['id_hook' => 0, 'hook' => '', 'content' => '', 'names' => [], 'custom' => [], 'id_lang' => $read[0] ?? $idDefault];

        // Hook, by name: its id differs between installations.
        if (array_key_exists('hook', $arguments)) {
            $hook = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
            $idHook = $hook !== '' && SomcpToolListLinkBlocks::displayHook($hook) ? (int) Hook::getIdByName($hook) : 0;
            if ($idHook <= 0) {
                $errors[] = SomcpTool::notFound('hook', 'display hook', $hook, 'somcp_list_link_blocks', 'name');
            } else {
                $block['id_hook'] = $idHook;
                $block['hook'] = $hook;
            }
        } elseif ($current === null) {
            $errors[] = 'hook: required - a display hook by name, such as displayFooter';
        } else {
            $block['id_hook'] = (int) $current['id_hook'];
            $block['hook'] = (string) $current['hook'];
        }

        // Name of the block: a language not being filled, or left empty,
        // takes the default language's (prepareData()); changing a block, a
        // language not being filled keeps its own.
        $given = $languages !== null && array_key_exists('name', $arguments)
            ? (SomcpToolCreateProduct::texts($arguments, 'name', 'name', $languages, $errors) ?? [])
            : [];
        $defaultName = trim((string) ($given[$idDefault] ?? ($current['names'][$idDefault] ?? '')));
        if ($defaultName === '' && $languages !== null) {
            // The only name that can still be empty: the form refuses it.
            // Not said when the languages were refused: the name was not read.
            $errors[] = 'name (' . $isoDefault . '): required in the shop\'s default language, as the page asks';
        }
        foreach ($all as $idLang) {
            $name = trim((string) ($given[$idLang] ?? ''));
            if ($name === '' && !array_key_exists($idLang, $given) && $current !== null) {
                $name = trim((string) ($current['names'][$idLang] ?? ''));
            }
            $block['names'][$idLang] = $name === '' ? $defaultName : $name;
        }
        foreach ($given as $idLang => $name) {
            $name = trim($name);
            $iso = Tools::strtolower((string) Language::getIsoById($idLang));
            if (strip_tags($name) !== $name) {
                // The storefront prints the name as text.
                $errors[] = 'name (' . $iso . '): plain text, no tags';
            } elseif (Tools::strlen($name) > self::NAME_MAX) {
                $errors[] = 'name (' . $iso . '): ' . self::NAME_MAX . ' characters at most';
            }
        }

        // What the block links to, as the form stores it: each group the
        // list of what was ticked, [false] when none.
        $content = $current['content'] ?? [];
        $groups = [
            'cms' => ['cms', 'id_cms'],
            'product' => ['product_pages', 'page'],
            'static' => ['static_pages', 'page'],
            'category' => ['categories', 'id_category'],
        ];
        foreach ($groups as $group => [$field, $key]) {
            if (!array_key_exists($field, $arguments)) {
                $kept = is_array($content[$group] ?? null) ? array_values(array_filter($content[$group])) : [];
                $content[$group] = $kept === [] ? [false] : $kept;
                continue;
            }
            // What the block already names is kept even when the page or
            // category is gone since: a read given back names it with
            // missing true, and the form keeps it ticked.
            $stored = is_array($content[$group] ?? null) ? array_map('strval', array_filter($content[$group])) : [];
            $values = self::choices($arguments[$field], $field, $key, $idShop, $errors, $stored);
            $content[$group] = $values === [] ? [false] : $values;
        }
        $block['content'] = (string) json_encode([
            'cms' => $content['cms'],
            'static' => $content['static'],
            'product' => $content['product'],
            'category' => $content['category'],
        ]);

        // Custom content: given, it replaces the links of every language;
        // left out, each language keeps its own.
        if (array_key_exists('custom_links', $arguments) && $languages !== null) {
            $block['custom'] = self::customLinks($arguments['custom_links'], $languages, $all, $idDefault, $isoDefault, $errors, $current['custom'] ?? []);
        } else {
            foreach ($all as $idLang) {
                $block['custom'][$idLang] = $current['custom'][$idLang] ?? null;
            }
        }

        return $errors === [] ? $block : null;
    }

    /**
     * The block's read given back, without the texts it answers as they are.
     *
     * somcp_list_link_blocks answers the name and the custom links in one
     * language, as plain texts. On a shop with several languages texts()
     * refuses a plain text as naming no language; equal to what the block
     * holds in one language, it is the read given back, which changes
     * nothing, so it is left out and the block keeps it.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $current what the block holds
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     *
     * @return array<string, mixed>
     */
    private static function withoutGivenBack(array $arguments, array $current, array $languages): array
    {
        if (array_key_exists('name', $arguments)
            && SomcpToolCreateProduct::givenBackAsRead($arguments['name'], array_map('strval', $current['names']), $languages)) {
            unset($arguments['name']);
        }
        if (array_key_exists('custom_links', $arguments) && is_array($arguments['custom_links'])
            && count($languages['filled']) > 1) {
            foreach ($current['custom'] as $json) {
                $decoded = is_string($json) ? json_decode($json, true) : null;
                $read = [];
                foreach (is_array($decoded) ? $decoded : [] as $link) {
                    if (is_array($link) && array_key_exists('title', $link) && array_key_exists('url', $link)) {
                        $read[] = ['title' => (string) $link['title'], 'url' => (string) $link['url']];
                    }
                }
                // The read answers a block with no custom link as [], which
                // replaces nothing either way: only a list of plain texts
                // needs leaving out.
                if ($read !== [] && $read === $arguments['custom_links']) {
                    unset($arguments['custom_links']);
                    break;
                }
            }
        }

        return $arguments;
    }

    /**
     * The values ticked in one group of the form, checked against what the
     * form offers: each given by its identifier, or as the entry the read
     * answers. Duplicates are written once.
     *
     * @param mixed $value
     * @param string $field
     * @param string $key the identifier of an entry of the read
     * @param int $idShop
     * @param array<int, string> $errors
     * @param array<int, string> $stored what the block names in this group, taken without a check
     *
     * @return array<int, string> as the form stores them, identifiers as strings
     */
    private static function choices($value, string $field, string $key, int $idShop, array &$errors, array $stored = []): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $errors[] = $field . ': a list';

            return [];
        }
        $isPage = $field === 'product_pages' || $field === 'static_pages';
        $pages = $isPage ? self::offeredPages($field === 'product_pages' ? self::PRODUCT_PAGES : self::STATIC_PAGES) : [];

        $values = [];
        foreach ($value as $item) {
            $item = is_array($item) ? ($item[$key] ?? null) : $item;
            if ($isPage) {
                $page = is_string($item) ? trim($item) : '';
                if (!in_array($page, $pages, true) && !in_array($page, $stored, true)) {
                    $errors[] = $field . ': one of ' . implode(', ', $pages);
                    continue;
                }
                $values[$page] = $page;
                continue;
            }
            $id = is_int($item) || (is_string($item) && ctype_digit($item)) ? (int) $item : 0;
            if ($id <= 0) {
                $errors[] = SomcpTool::notAnIdentifier($field);
                continue;
            }
            if (in_array((string) $id, $stored, true)) {
                $values[$id] = (string) $id;
                continue;
            }
            if ($field === 'cms' && !self::inShop('cms', 'id_cms', $id, $idShop)) {
                $errors[] = SomcpTool::notFound('cms', 'CMS page', $id, 'somcp_list_cms_pages');
                continue;
            }
            if ($field === 'categories' && !self::inShop('category', 'id_category', $id, $idShop)) {
                $errors[] = SomcpTool::notFound('categories', 'category', $id, 'somcp_list_categories');
                continue;
            }
            $values[$id] = (string) $id;
        }

        return array_values($values);
    }

    /**
     * The pages of a group the form offers on this shop: those with a meta
     * page, as its PageChoiceProvider reads them.
     *
     * @param array<int, string> $names
     *
     * @return array<int, string>
     */
    private static function offeredPages(array $names): array
    {
        $query = new DbQuery();
        $query->select('m.`page`');
        $query->from('meta', 'm');
        $query->where('m.`page` IN (\'' . implode('\', \'', array_map(static function (string $name): string {
            return pSQL($name);
        }, $names)) . '\')');
        $found = array_map(static function (array $row): string {
            return (string) $row['page'];
        }, Db::getInstance()->executeS($query) ?: []);

        // In the order of the form, not of the table.
        return array_values(array_intersect($names, $found));
    }

    /**
     * Whether the token's shop has this CMS page or category.
     *
     * @param string $table cms or category
     * @param string $column
     * @param int $id
     * @param int $idShop
     *
     * @return bool
     */
    private static function inShop(string $table, string $column, int $id, int $idShop): bool
    {
        $query = new DbQuery();
        $query->select('s.`' . bqSQL($column) . '`');
        $query->from(bqSQL($table) . '_shop', 's');
        $query->where('s.`' . bqSQL($column) . '` = ' . (int) $id);
        $query->where('s.`id_shop` = ' . (int) $idShop);

        return Db::getInstance()->getValue($query) != false;
    }

    /**
     * The custom links, as the module stores them: per language, the JSON
     * list of {"title", "url"}, null when the block has none. A title or a
     * URL left out in a language takes the default language's
     * (prepareData()); both are required in the default language.
     *
     * @param mixed $value
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages the languages being filled
     * @param array<int, int> $all every language identifier of the shop
     * @param int $idDefault
     * @param string $isoDefault
     * @param array<int, string> $errors
     * @param array<int, mixed> $current the stored custom_content by language, changing a block: a
     *                                   language left out of a link keeps the text of the link at
     *                                   the same place
     *
     * @return array<int, string|null>
     */
    private static function customLinks($value, array $languages, array $all, int $idDefault, string $isoDefault, array &$errors, array $current = []): array
    {
        $stored = [];
        foreach ($current as $idLang => $json) {
            $decoded = is_string($json) ? json_decode($json, true) : null;
            $stored[(int) $idLang] = is_array($decoded) ? $decoded : [];
        }
        $byLanguage = array_fill_keys($all, []);
        if (!is_array($value) || !array_is_list($value)) {
            $errors[] = 'custom_links: a list of {"title", "url"}';

            return array_fill_keys($all, null);
        }
        foreach ($value as $i => $link) {
            $path = 'custom_links[' . $i . ']';
            if (!is_array($link) || ($link !== [] && array_is_list($link))) {
                $errors[] = $path . ': an object {"title", "url"}';
                continue;
            }
            array_push($errors, ...SomcpTool::unknownFields($link, ['title', 'url'], [], $path . '.'));
            $parts = [];
            foreach (['title', 'url'] as $part) {
                $texts = array_key_exists($part, $link) ? SomcpToolCreateProduct::texts($link, $part, $path . '.' . $part, $languages, $errors) : [];
                $texts = $texts ?? [];
                $default = trim((string) ($texts[$idDefault] ?? ($stored[$idDefault][$i][$part] ?? '')));
                if ($default === '') {
                    $errors[] = $path . '.' . $part . ' (' . $isoDefault . '): required in the shop\'s default language, as the page asks';
                }
                foreach ($all as $idLang) {
                    $text = trim((string) ($texts[$idLang] ?? ''));
                    if ($text === '' && !array_key_exists($idLang, $texts)) {
                        $text = trim((string) ($stored[$idLang][$i][$part] ?? ''));
                    }
                    $text = $text === '' ? $default : $text;
                    $iso = Tools::strtolower((string) Language::getIsoById($idLang));
                    if ($part === 'url' && $text !== '' && !Validate::isUrl($text)) {
                        $errors[] = $path . '.url (' . $iso . '): not an address the module takes';
                    } elseif ($part === 'title' && strip_tags($text) !== $text) {
                        $errors[] = $path . '.title (' . $iso . '): plain text, no tags';
                    }
                    $parts[$part][$idLang] = $text;
                }
            }
            foreach ($all as $idLang) {
                $byLanguage[$idLang][] = ['title' => $parts['title'][$idLang] ?? '', 'url' => $parts['url'][$idLang] ?? ''];
            }
        }

        $custom = [];
        foreach ($byLanguage as $idLang => $links) {
            $custom[$idLang] = $links === [] ? null : (string) json_encode($links);
        }

        return $custom;
    }

    /**
     * Writes the block for the token's shop, as LinkBlockRepository::create()
     * writes it, and answers with the block as the read gives it.
     *
     * @param array<string, mixed> $block what fields() answered
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function write(array $block, int $idShop, int $idEmployee): array
    {
        $db = Db::getInstance();
        // One transaction for the three tables: a block without its row of
        // link_block_shop would exist but show nowhere, and one without its
        // names would be listed nameless.
        $transaction = (bool) $db->execute('START TRANSACTION');
        $step = $transaction ? '' : 'the database refused to open a transaction';
        $idLinkBlock = 0;
        try {
            if ($step === '' && !$db->insert('link_block', [
                'id_hook' => (int) $block['id_hook'],
                'content' => pSQL((string) $block['content']),
            ])) {
                $step = 'the block was refused';
            }
            $idLinkBlock = $step === '' ? (int) $db->Insert_ID() : 0;
            if ($step === '' && $idLinkBlock <= 0) {
                $step = 'the block was given no identifier';
            }
            if ($step === '') {
                foreach ($block['names'] as $idLang => $name) {
                    $custom = $block['custom'][$idLang] ?? null;
                    if (!$db->insert('link_block_lang', [
                        'id_link_block' => $idLinkBlock,
                        'id_lang' => (int) $idLang,
                        'name' => pSQL((string) $name),
                        'custom_content' => $custom === null ? null : pSQL((string) $custom),
                    ], true)) {
                        $step = 'its names were refused';
                        break;
                    }
                }
            }
            if ($step === '' && !$db->insert('link_block_shop', [
                'id_link_block' => $idLinkBlock,
                'id_shop' => (int) $idShop,
                'position' => self::nextPosition((int) $block['id_hook'], $idShop),
            ])) {
                $step = 'its place in the shop was refused';
            }
        } catch (Throwable $e) {
            $step = 'the database refused it';
        }
        if ($transaction) {
            $db->execute($step === '' ? 'COMMIT' : 'ROLLBACK');
        }
        if ($step !== '') {
            SomcpLogger::log('link_block_add_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

            return SomcpTool::text(
                'The block could not be added: ' . $step . '. Read the blocks with somcp_list_link_blocks before calling again.',
                true
            );
        }

        self::registerHook((string) $block['hook'], $idShop);
        self::clearCache();
        // The identifier, the hook and the languages only: the names are the
        // merchant's text.
        $isos = array_map(static function (int $idLang): string {
            return (string) Language::getIsoById($idLang);
        }, array_keys($block['names']));
        SomcpLogger::log(
            'link_block_added',
            SomcpLogger::OUTCOME_SUCCESS,
            'link block ' . $idLinkBlock . ' on ' . $block['hook'] . ' (' . implode(', ', $isos) . ')',
            '',
            $idEmployee
        );

        $idLang = (int) $block['id_lang'];

        return SomcpTool::json([
            'created' => true,
            'id_link_block' => $idLinkBlock,
            'block' => SomcpToolListLinkBlocks::block($idLinkBlock, $idLang, $idShop),
            'next' => 'See the footer with somcp_list_link_blocks.',
        ]);
    }

    /**
     * The position of a new block: after the blocks of the same hook in the
     * shop, from 0, as the module's updateMaxPosition() gives it.
     *
     * @param int $idHook
     * @param int $idShop
     *
     * @return int
     */
    private static function nextPosition(int $idHook, int $idShop): int
    {
        $query = new DbQuery();
        $query->select('MAX(lbs.`position`)');
        $query->from('link_block_shop', 'lbs');
        $query->innerJoin('link_block', 'lb', 'lb.`id_link_block` = lbs.`id_link_block`');
        $query->where('lb.`id_hook` = ' . (int) $idHook);
        $query->where('lbs.`id_shop` = ' . (int) $idShop);
        $max = Db::getInstance()->getValue($query);

        return $max === null || $max === false ? 0 : (int) $max + 1;
    }

    /**
     * Hooks the module on the block's hook for the shop when it is not yet,
     * as the module's updateHook() does: a block on a hook the module is not
     * on would never show. Public for somcp_update_link_block.
     *
     * @param string $hook
     * @param int $idShop
     *
     * @return void
     */
    public static function registerHook(string $hook, int $idShop): void
    {
        $module = Module::getInstanceByName(SomcpToolListLinkBlocks::MODULE);
        if (!$module instanceof Module || Hook::isModuleRegisteredOnHook($module, $hook, $idShop)) {
            return;
        }
        $module->registerHook($hook, [$idShop]);
    }

    /**
     * Empties the module's template cache, as each of its own writes does
     * (LegacyLinkBlockCache), so the storefront shows the change. The module
     * makes _clearCache() public, where the core keeps it protected.
     * Public for somcp_update_link_block and somcp_delete_link_block.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        $module = Module::getInstanceByName(SomcpToolListLinkBlocks::MODULE);
        $clear = [$module, '_clearCache'];
        if ($module instanceof Module && property_exists($module, 'templateFile') && is_callable($clear)) {
            call_user_func($clear, $module->templateFile);
        }
    }
}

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
 * somcp_list_link_blocks - the link blocks of Design > Link List, the module
 * ps_linklist, as the list shows them: one table per hook, each block with
 * its name, hook, position, and what it links to as its form Edit the link
 * block shows it.
 *
 * The read the tools that create, change and delete a block answer with:
 * block() reads one block in exactly the shape of the list, from the same
 * query. It is also the read that tells what somcp_delete_cms_page and
 * somcp_delete_cms_category warn about: their warning names the blocks that
 * still list a page, and points to this tool to show those blocks.
 *
 * A page or category a block names that no longer exists is answered with
 * its title null and missing true, so the merchant still sees what the block
 * names: the storefront leaves a missing CMS page out, while a deleted
 * category still prints its link, which lands nowhere.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListLinkBlocks
{
    /** @var string The module that owns the link blocks. */
    public const MODULE = SomcpNativeModules::PS_LINKLIST;

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_list_link_blocks',
            Somcp::t('List the link blocks'),
            'Lists the link blocks of Design > Link List (the ps_linklist module, the footer links of the '
                . 'theme), as the list shows them: each block with its name, hook, '
                . 'position and what it links to - CMS pages, product pages, static pages, categories and '
                . 'custom links - as its Edit form shows them. A page or category the block names that no '
                . 'longer exists is answered with missing. module_active is false when ps_linklist is not '
                . 'installed or enabled. Read only; to add, change, reorder or delete a block use somcp_create_link_block, somcp_update_link_block, somcp_move_link_block or somcp_delete_link_block.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr, '
                            . 'for the names and custom links, which are translated; a code the shop does '
                            . 'not have is refused. The shop default when left out.',
                    ],
                    'hook' => [
                        'type' => 'string',
                        'description' => 'A hook name, such as displayFooter, to list the blocks of that hook '
                            . 'only; a hook with no block answers an empty list. A name that is no '
                            . 'display hook is refused. Left out, every hook.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The Link List page of Design, where a merchant reads the blocks
            // by hand.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminLinkWidget')
        ))->onModule(SomcpNativeModules::PS_LINKLIST);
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

        // A misspelt argument would otherwise be ignored, and the assistant
        // would take the answer for the one it asked for.
        $errors = SomcpTool::unknownFields($arguments, ['language', 'hook']);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }

        // The hooks are named, never given by id: the id differs between
        // installations (42 on 8.0.1, 49 on 9.0.0) where the name is stable.
        $hook = null;
        if (array_key_exists('hook', $arguments) && $arguments['hook'] !== null && $arguments['hook'] !== '') {
            $hook = is_string($arguments['hook']) ? trim($arguments['hook']) : '';
            if ($hook === '' || !self::displayHook($hook)) {
                $errors[] = SomcpTool::notFound('hook', 'display hook', $hook, 'somcp_list_link_blocks', 'name');
                $hook = null;
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        // Without the module its tables may not exist, so nothing is read:
        // the merchant is told the module is away rather than shown a list
        // that would read as "no block".
        if (!SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE)) {
            return SomcpTool::json([
                'module_active' => false,
                'blocks' => [],
                'count' => 0,
                'language' => $iso,
            ]);
        }

        $blocks = self::blocks($idLang, $idShop, $hook);

        return SomcpTool::json([
            'module_active' => true,
            'blocks' => $blocks,
            'count' => count($blocks),
            'language' => $iso,
        ]);
    }

    /**
     * Whether a hook of this name exists and is a display hook, as the form's
     * Hook offers them (every hook whose name starts with display,
     * HookChoiceProvider): those are the hooks a block can be shown on.
     * Public: somcp_create_link_block takes a hook by the same rule.
     *
     * @param string $name
     *
     * @return bool
     */
    public static function displayHook(string $name): bool
    {
        $query = new DbQuery();
        $query->select('h.`id_hook`');
        $query->from('hook', 'h');
        $query->where('h.`name` = \'' . pSQL($name) . '\'');
        $query->where('h.`name` LIKE \'display%\'');

        return Db::getInstance()->getValue($query) != false;
    }

    /**
     * One block, in exactly the shape the list answers it: what the tools
     * that create, change and delete a block answer with, so a block reads
     * the same whichever tool gives it back.
     *
     * @param int $idLinkBlock
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<string, mixed>|null null when the token's shop does not show it (no row in link_block_shop)
     */
    public static function block(int $idLinkBlock, int $idLang, int $idShop): ?array
    {
        return self::blocks($idLang, $idShop, null, $idLinkBlock)[0] ?? null;
    }

    /**
     * The blocks of one hook, in the order the list shows them, in the same
     * shape: what somcp_move_link_block reorders and answers with, so the
     * order it works on is the order the read gives.
     *
     * @param string $hook the hook, by name
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    public static function ofHook(string $hook, int $idLang, int $idShop): array
    {
        return self::blocks($idLang, $idShop, $hook);
    }

    /**
     * The blocks of the shop, in the order the list shows them: by hook
     * name, then the position of the token's shop.
     *
     * A block not associated with the shop (link_block_shop) is left out, as
     * the list leaves it out. The name and the custom links come in the
     * language read, with the default language's as a fallback, so a block
     * is never listed without a name: the form shows the stored name of the
     * language read the same way.
     *
     * @param int $idLang
     * @param int $idShop
     * @param string|null $hook the hook the call asked for, by name
     * @param int|null $idLinkBlock one block only, for block()
     *
     * @return array<int, array<string, mixed>>
     */
    private static function blocks(int $idLang, int $idShop, ?string $hook, ?int $idLinkBlock = null): array
    {
        $idDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);

        $query = new DbQuery();
        $query->select('lb.`id_link_block`, lb.`id_hook`, lb.`content`, lbs.`position`, h.`name` AS `hook_name`,'
            . ' lbl.`name`, lbl.`custom_content`, lbd.`name` AS `default_name`, lbd.`custom_content` AS `default_custom_content`');
        $query->from('link_block', 'lb');
        $query->innerJoin('link_block_shop', 'lbs', 'lbs.`id_link_block` = lb.`id_link_block` AND lbs.`id_shop` = ' . (int) $idShop);
        $query->innerJoin('hook', 'h', 'h.`id_hook` = lb.`id_hook`');
        $query->leftJoin('link_block_lang', 'lbl', 'lbl.`id_link_block` = lb.`id_link_block` AND lbl.`id_lang` = ' . (int) $idLang);
        $query->leftJoin('link_block_lang', 'lbd', 'lbd.`id_link_block` = lb.`id_link_block` AND lbd.`id_lang` = ' . $idDefault);
        if ($hook !== null) {
            $query->where('h.`name` = \'' . pSQL($hook) . '\'');
        }
        if ($idLinkBlock !== null) {
            $query->where('lb.`id_link_block` = ' . (int) $idLinkBlock);
        }
        $query->orderBy('h.`name` ASC, lbs.`position` ASC, lb.`id_link_block` ASC');

        $blocks = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            // The stored content of the form: {"cms": [...], "product": [...],
            // "static": [...], "category": [...]}, with [false] as a group
            // the form left empty. The placeholders never reach the answer,
            // and a group that is not a list is read as empty.
            $content = json_decode((string) $row['content'], true);
            $content = is_array($content) ? $content : [];
            $groups = [];
            foreach (['cms', 'product', 'static', 'category'] as $group) {
                $groups[$group] = is_array($content[$group] ?? null) ? $content[$group] : [];
            }

            $name = (string) ($row['name'] ?? '');
            if ($name === '' && $row['default_name'] !== null) {
                $name = (string) $row['default_name'];
            }
            $customContent = $row['custom_content'] !== null
                ? (string) $row['custom_content']
                : ($row['default_custom_content'] !== null ? (string) $row['default_custom_content'] : '');
            $custom = json_decode($customContent, true);

            $blocks[] = [
                'id_link_block' => (int) $row['id_link_block'],
                'name' => $name,
                'hook' => (string) $row['hook_name'],
                'id_hook' => (int) $row['id_hook'],
                'position' => (int) $row['position'],
                'cms' => self::cmsPages($groups['cms'], $idLang, $idShop),
                'product_pages' => self::metaPages($groups['product'], $idLang, $idShop),
                'static_pages' => self::metaPages($groups['static'], $idLang, $idShop),
                'categories' => self::categories($groups['category'], $idLang, $idShop),
                'custom_links' => self::customLinks(is_array($custom) ? $custom : []),
            ];
        }

        return $blocks;
    }

    /**
     * The CMS pages a block names, each with the meta title in the language
     * read, as somcp_list_cms_pages names it, and its status: the storefront
     * leaves a disabled page out, the form shows it still.
     *
     * @param array<int, mixed> $ids the stored id_cms values, [false] for none
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    private static function cmsPages(array $ids, int $idLang, int $idShop): array
    {
        $pages = [];
        foreach ($ids as $id) {
            if (!$id) {
                continue;
            }
            $idCms = (int) $id;

            $query = new DbQuery();
            $query->select('c.`active`, cl.`meta_title`');
            $query->from('cms', 'c');
            // The shop of the token, as SomcpToolListCmsPages reads it: a page
            // the shop does not have is not present in it, and another shop's
            // title cannot answer.
            $query->innerJoin('cms_shop', 'cs', 'cs.`id_cms` = c.`id_cms` AND cs.`id_shop` = ' . (int) $idShop);
            $query->leftJoin('cms_lang', 'cl', 'cl.`id_cms` = c.`id_cms` AND cl.`id_lang` = ' . (int) $idLang . ' AND cl.`id_shop` = ' . (int) $idShop);
            $query->where('c.`id_cms` = ' . $idCms);
            $row = Db::getInstance()->getRow($query);

            if ($row === false || $row === null) {
                // The page is gone: the block still names it. The storefront
                // leaves it out rather than printing a broken link, so the
                // answer is the only place the merchant sees it.
                $pages[] = ['id_cms' => $idCms, 'title' => null, 'missing' => true];
                continue;
            }
            $pages[] = [
                'id_cms' => $idCms,
                'title' => $row['meta_title'] !== null ? (string) $row['meta_title'] : null,
                'active' => (bool) $row['active'],
                'missing' => false,
            ];
        }

        return $pages;
    }

    /**
     * The product pages or static pages a block names, each with the page
     * name as somcp_list_meta_pages gives it and its title in the language
     * read: the stored content keeps the page names, and their titles come
     * from the meta table of the shop.
     *
     * @param array<int, mixed> $names the stored page names, [false] for none
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    private static function metaPages(array $names, int $idLang, int $idShop): array
    {
        $pages = [];
        foreach ($names as $name) {
            if (!$name) {
                continue;
            }
            $name = (string) $name;

            $query = new DbQuery();
            $query->select('ml.`title`');
            $query->from('meta', 'm');
            $query->leftJoin('meta_lang', 'ml', 'ml.`id_meta` = m.`id_meta` AND ml.`id_lang` = ' . (int) $idLang . ' AND ml.`id_shop` = ' . (int) $idShop);
            $query->where('m.`page` = \'' . pSQL($name) . '\'');
            $row = Db::getInstance()->getRow($query);

            if ($row === false || $row === null) {
                $pages[] = ['page' => $name, 'title' => null, 'missing' => true];
                continue;
            }
            $pages[] = [
                'page' => $name,
                'title' => $row['title'] !== null ? (string) $row['title'] : null,
                'missing' => false,
            ];
        }

        return $pages;
    }

    /**
     * The product categories a block names, each with its name in the
     * language read.
     *
     * @param array<int, mixed> $ids the stored id_category values, [false] for none
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    private static function categories(array $ids, int $idLang, int $idShop): array
    {
        $categories = [];
        foreach ($ids as $id) {
            if (!$id) {
                continue;
            }
            $idCategory = (int) $id;

            $query = new DbQuery();
            $query->select('cl.`name`');
            $query->from('category', 'c');
            // The shop of the token, as the category tools read it: a category
            // the shop does not have is not present in it.
            $query->innerJoin('category_shop', 'csh', 'csh.`id_category` = c.`id_category` AND csh.`id_shop` = ' . (int) $idShop);
            $query->leftJoin('category_lang', 'cl', 'cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . ' AND cl.`id_shop` = ' . (int) $idShop);
            $query->where('c.`id_category` = ' . $idCategory);
            $row = Db::getInstance()->getRow($query);

            if ($row === false || $row === null) {
                // The category is gone: the block still names it, and the
                // storefront still prints its link, which lands nowhere.
                $categories[] = ['id_category' => $idCategory, 'name' => null, 'missing' => true];
                continue;
            }
            $categories[] = [
                'id_category' => $idCategory,
                'name' => $row['name'] !== null ? (string) $row['name'] : null,
                'missing' => false,
            ];
        }

        return $categories;
    }

    /**
     * The custom links of a block, with their title and url in the language
     * read: a title and a URL per line of the form's Custom content, kept
     * per language by the module.
     *
     * @param array<int, mixed> $custom the decoded custom_content
     *
     * @return array<int, array<string, string>>
     */
    private static function customLinks(array $custom): array
    {
        $links = [];
        foreach ($custom as $link) {
            if (!is_array($link) || !array_key_exists('title', $link) || !array_key_exists('url', $link)) {
                continue;
            }
            $links[] = [
                'title' => (string) $link['title'],
                'url' => (string) $link['url'],
            ];
        }

        return $links;
    }
}

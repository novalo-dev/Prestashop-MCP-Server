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
 * somcp_delete_cms_category - Delete on a row of the list Categories of
 * Design > Pages.
 *
 * The back office calls CMSCategory::delete(): it refuses Home (1), then
 * deletes every category under the one named, each with all the pages it
 * holds, and puts the positions of their parents in order again. What goes
 * with it is read first, so the answer names it once nothing is left to read.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in:
// the category is found and answered as the get finds it, and the rules on
// the pages are those of the deletion of a page.
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolGetCmsCategory.php';
require_once __DIR__ . '/SomcpToolDeleteCmsPage.php';

class SomcpToolDeleteCmsCategory
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_cms_category',
            Somcp::t('Delete a CMS page category'),
            'Deletes a page category of Design > Pages, as Delete, by the id_cms_category of '
                . 'somcp_list_cms_pages, one per call. Every category under it and every page they hold are '
                . 'deleted with it: the answer names them. Home (1) and a category holding the page customers '
                . 'accept at checkout are refused. Changes the shop and cannot be undone: ask first, naming the '
                . 'category and the pages and categories that go with it (somcp_get_cms_category, '
                . 'somcp_list_cms_pages). To hide it instead, use somcp_update_cms_category (active false).',
            [
                'type' => 'object',
                'properties' => [
                    'id_cms_category' => [
                        'type' => 'integer',
                        'description' => 'The page category to delete, from categories of somcp_list_cms_pages; 1 '
                            . '(Home) cannot be deleted.',
                    ],
                ],
                'required' => ['id_cms_category'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CONTENT_WRITE],
            [self::class, 'handle'],
            // Delete on a row of Design > Pages takes the delete right on AdminCmsContent.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminCmsContent')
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
        $errors = SomcpTool::unknownFields($arguments, ['id_cms_category']);
        $category = SomcpToolGetCmsCategory::lookup($arguments, $idShop, $errors);

        // One language for the whole answer: the category, the names of those
        // under it and the titles of the pages, as the get reads the category.
        $language = SomcpTool::readLanguage([], $idShop);
        $idLang = $language === null ? (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop) : $language[0];

        $categories = [];
        $pages = [];
        if ($category !== null) {
            $idCategory = (int) $category->id;
            if ($idCategory === 1) {
                // CMSCategory::delete() answers false for it: said in words here.
                $errors[] = 'id_cms_category: Home cannot be deleted';
            } else {
                $categories = self::under($idCategory);
                $pages = self::pagesOf(array_merge([$idCategory], array_keys($categories)), $idLang, $idShop);
                foreach (array_keys($pages) as $idCms) {
                    if (SomcpToolDeleteCmsPage::isTermsPage($idCms, $idShop)) {
                        $errors[] = 'id_cms_category: it holds the page customers accept at checkout - choose '
                            . 'another one first with somcp_update_order_settings (terms_id_cms)';
                        break;
                    }
                }
            }
        }

        if ($errors !== [] || $category === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        // Read before the deletion: afterwards there is nothing left to answer.
        $read = $language === null ? null : SomcpToolGetCmsCategory::cmsCategory($category, $language[0], $language[1], $idShop);
        $names = self::names(array_keys($categories), $idLang, $idShop);
        $deletedCategories = [];
        foreach (array_keys($categories) as $id) {
            $deletedCategories[] = ['id_cms_category' => $id, 'name' => $names[$id] ?? null];
        }
        $deletedPages = [];
        foreach ($pages as $idCms => $title) {
            // The page's Title is stored in cms_lang.meta_title: answered as title,
            // the name the page tools give it, since their meta_title is the Meta title.
            $deletedPages[] = ['id_cms' => $idCms, 'title' => $title];
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($category, $idEmployee, $read, $deletedCategories, $deletedPages): array {
            return self::apply($category, $idEmployee, $read, $deletedCategories, $deletedPages);
        });
    }

    /**
     * Deletes the category and answers with what it was and what went with it.
     *
     * @param CMSCategory $category
     * @param int $idEmployee
     * @param array<string, mixed>|null $read the category as somcp_get_cms_category read it
     * @param array<int, array<string, mixed>> $deletedCategories
     * @param array<int, array<string, mixed>> $deletedPages
     *
     * @return array<string, mixed>
     */
    private static function apply(CMSCategory $category, int $idEmployee, ?array $read, array $deletedCategories, array $deletedPages): array
    {
        $idCategory = (int) $category->id;
        try {
            $done = (bool) $category->delete();
            $failure = $done ? '' : 'PrestaShop refused to delete it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }
        if (!$done) {
            SomcpLogger::log('cms_category_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'cms_category ' . $idCategory
                . ': ' . Tools::substr($failure, 0, 500), '', $idEmployee);

            return SomcpTool::text('The page category could not be deleted: ' . $failure . '.', true);
        }

        SomcpLogger::log('cms_category_deleted', SomcpLogger::OUTCOME_SUCCESS, 'cms_category ' . $idCategory
            . ', categories ' . count($deletedCategories) . ', pages ' . count($deletedPages), '', $idEmployee);

        $warnings = [];
        if ($deletedPages !== []) {
            $warnings[] = count($deletedPages) . ' page(s) were deleted with it.';
        }
        $blocks = [];
        foreach ($deletedPages as $page) {
            $blocks = array_merge($blocks, SomcpToolDeleteCmsPage::linkBlocks((int) $page['id_cms']));
        }
        $blocks = array_values(array_unique($blocks));
        sort($blocks);
        if ($blocks !== []) {
            // The sentence of the deletion of a page, as the same blocks are left naming them.
            $warnings[] = SomcpToolDeleteCmsPage::linkBlocksWarning($blocks);
        }
        $warnings[] = 'Links to its address now lead to a page not found.';

        return SomcpTool::json([
            'deleted' => true,
            'id_cms_category' => $idCategory,
            'category' => $read,
            'deleted_categories' => $deletedCategories,
            'deleted_pages' => $deletedPages,
            'warning' => implode(' ', $warnings),
        ]);
    }

    /**
     * Every category under the one given, at any depth, as
     * CMSCategory::recursiveDelete() finds those it deletes.
     *
     * @param int $idCategory
     *
     * @return array<int, true> keyed by id_cms_category
     */
    private static function under(int $idCategory): array
    {
        $found = [];
        $parents = [$idCategory];
        while ($parents !== []) {
            $rows = Db::getInstance()->executeS(
                'SELECT `id_cms_category` FROM `' . _DB_PREFIX_ . 'cms_category` WHERE `id_parent` IN ('
                . implode(',', array_map('intval', $parents)) . ') ORDER BY `id_cms_category` ASC'
            );
            $parents = [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                $id = (int) $row['id_cms_category'];
                // A tree written by hand could loop: each category is taken once.
                if ($id !== $idCategory && !isset($found[$id])) {
                    $found[$id] = true;
                    $parents[] = $id;
                }
            }
        }

        return $found;
    }

    /**
     * The pages the core deletes with these categories, with their Title in
     * the language the rest of the answer is read in.
     *
     * @param array<int, int> $categories
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<int, string|null> the Title keyed by id_cms
     */
    private static function pagesOf(array $categories, int $idLang, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_cms`, cl.`meta_title` FROM `' . _DB_PREFIX_ . 'cms` c'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'cms_lang` cl ON cl.`id_cms` = c.`id_cms` AND cl.`id_lang` = ' . $idLang
            . ' AND cl.`id_shop` = ' . (int) $idShop
            . ' WHERE c.`id_cms_category` IN (' . implode(',', array_map('intval', $categories)) . ')'
            . ' ORDER BY c.`id_cms` ASC'
        );
        $pages = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $pages[(int) $row['id_cms']] = $row['meta_title'] === null ? null : (string) $row['meta_title'];
        }

        return $pages;
    }

    /**
     * The Name of each category in one language.
     *
     * @param array<int, int> $categories
     * @param int $idLang
     * @param int $idShop
     *
     * @return array<int, string>
     */
    private static function names(array $categories, int $idLang, int $idShop): array
    {
        if ($categories === []) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `id_cms_category`, `name` FROM `' . _DB_PREFIX_ . 'cms_category_lang`'
            . ' WHERE `id_lang` = ' . (int) $idLang . ' AND `id_shop` = ' . (int) $idShop
            . ' AND `id_cms_category` IN (' . implode(',', array_map('intval', $categories)) . ')'
        );
        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $names[(int) $row['id_cms_category']] = (string) $row['name'];
        }

        return $names;
    }
}

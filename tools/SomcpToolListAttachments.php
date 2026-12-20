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
 * somcp_list_attachments - the files of the shop (Catalogue > Files) that a
 * product can carry, with the columns of the back office list.
 *
 * It is the list an assistant reads before a call that attaches files to a
 * product, so that it never guesses an identifier. The file itself never
 * travels in the list: each row carries a download_ref that
 * somcp_download_file turns into the file, as every file of the shop.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolListAttachments
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_attachments',
            Somcp::t('List files'),
            'Lists the files of Catalog > Files (manuals, data sheets) that a product can carry, with the '
                . 'columns of that list, filtered as that list is (ID, Name, Size, Products) or by part of the '
                . 'file name. Take id_attachment from '
                . 'here before creating or changing a product: never guess one. Each file comes as a download_ref '
                . 'for somcp_download_file. For the files of one product use '
                . 'somcp_get_product. It cannot add a file.',
            [
                'type' => 'object',
                'properties' => [
                    'id_attachment' => [
                        'type' => 'integer',
                        'description' => 'Only this file, as the ID filter of the list (id_attachment of an earlier '
                            . 'answer). A file the shop does not have gives an empty list.',
                    ],
                    'name' => [
                        'type' => 'string',
                        'description' => 'Part of the file name shown in the back office (Name), '
                            . 'case-insensitive, read in the language of the answer.',
                    ],
                    'file_name' => [
                        'type' => 'string',
                        'description' => 'Part of the name the file was uploaded under (File), '
                            . 'case-insensitive.',
                    ],
                    'file_size' => [
                        'type' => 'integer',
                        'description' => 'Only the files of exactly this size in bytes, as the Size filter of the '
                            . 'list (file_size of an earlier answer).',
                    ],
                    'products_count' => [
                        'type' => 'integer',
                        'description' => 'Only the files carried by exactly this number of products of this shop, '
                            . 'as the Products filter of the list (products_count of an earlier answer); 0 for the '
                            . 'files no product carries.',
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s active languages, for example fr; '
                            . 'a code the shop does not have is refused. The shop default language when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_READ],
            [self::class, 'handle'],
            // Files are managed on their own back office page, and that is the
            // page a merchant would open to look at them.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminAttachments')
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
        $idShop = (int) Somcp::currentShop()->id;
        $language = SomcpTool::readLanguage($arguments, $idShop);

        // A misspelt filter, ignored, would widen the list without a word.
        $errors = SomcpTool::unknownFields(
            $arguments,
            ['id_attachment', 'name', 'file_name', 'file_size', 'products_count', 'language']
        );
        if (array_key_exists('id_attachment', $arguments) && SomcpTool::id($arguments, 'id_attachment') === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_attachment');
        }
        // Equalities, as on screen: a figure that is not a whole number could
        // only be rounded into another file, or match nothing for a reason
        // the answer would not give.
        foreach (['file_size', 'products_count'] as $key) {
            if (array_key_exists($key, $arguments) && (!is_int($arguments[$key]) || $arguments[$key] < 0)) {
                $errors[] = $key . ': a whole number, 0 or more';
            }
        }
        $productsCount = $arguments['products_count'] ?? null;
        // Listed with the call's other mistakes, so it is corrected in one go.
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        // Read before the refusal is answered, so a filter that is not a text
        // is named with the other mistakes instead of listing everything.
        $name = SomcpTool::textFilter($arguments, 'name', $errors);
        $fileName = SomcpTool::textFilter($arguments, 'file_name', $errors);
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        $query = new DbQuery();
        $query->select('a.`id_attachment`, al.`name`, al.`description`, a.`file_name`, a.`file_size`, a.`mime`');
        $query->from('attachment', 'a');
        // A left join, unlike the back office list, so a file with no name in
        // this language is still listed rather than silently missing from the
        // only list of identifiers.
        $query->leftJoin(
            'attachment_lang',
            'al',
            'al.`id_attachment` = a.`id_attachment` AND al.`id_lang` = ' . $idLang
        );
        // The filters of the back office list. Name is the translated one,
        // so it is matched in the language the answer is read in.
        if (SomcpTool::id($arguments, 'id_attachment') > 0) {
            $query->where('a.`id_attachment` = ' . SomcpTool::id($arguments, 'id_attachment'));
        }
        // The screen matches the size as text, so 20 also finds 2048 there;
        // the size given back by this tool is the one to find again, whole.
        if (isset($arguments['file_size']) && is_int($arguments['file_size'])) {
            $query->where('a.`file_size` = ' . (int) $arguments['file_size']);
        }
        if ($name !== '') {
            $query->where("al.`name` LIKE '%" . pSQL($name) . "%'");
        }
        if ($fileName !== '') {
            $query->where("a.`file_name` LIKE '%" . pSQL($fileName) . "%'");
        }
        // Same order as the back office list.
        $query->orderBy('a.`id_attachment` ASC');
        $rows = Db::getInstance()->executeS($query) ?: [];

        // Counted apart rather than joined: DbQuery prefixes every joined
        // table, so it cannot join a subquery. Only products of this shop are
        // counted - files have no shop of their own in PrestaShop, but the
        // products carrying them do, and a count reaching into another shop
        // would cross the boundary the token sets.
        $counts = [];
        if ($rows !== []) {
            $products = new DbQuery();
            $products->select('pa.`id_attachment`, COUNT(DISTINCT pa.`id_product`) AS `products_count`');
            $products->from('product_attachment', 'pa');
            $products->innerJoin(
                'product_shop',
                'ps',
                'ps.`id_product` = pa.`id_product` AND ps.`id_shop` = ' . $idShop
            );
            $products->groupBy('pa.`id_attachment`');
            foreach (Db::getInstance()->executeS($products) ?: [] as $row) {
                $counts[(int) $row['id_attachment']] = (int) $row['products_count'];
            }
        }

        $attachments = [];
        foreach ($rows as $row) {
            $id = (int) $row['id_attachment'];
            // The figure compared is the one answered, products of this shop
            // only, so a value read from an earlier answer finds its file
            // again; 0 is the files no product carries, as on screen. The
            // list has no paging, so filtering the counted rows loses nothing.
            if (is_int($productsCount) && ($counts[$id] ?? 0) !== $productsCount) {
                continue;
            }
            $attachments[] = [
                'id_attachment' => $id,
                'name' => (string) ($row['name'] ?? ''),
                // What tells two files of the same kind apart - two manuals,
                // two data sheets - and no other tool returns it.
                'description' => (string) ($row['description'] ?? ''),
                'file_name' => (string) $row['file_name'],
                'file_size' => (int) $row['file_size'],
                'products_count' => $counts[$id] ?? 0,
                'mime' => (string) $row['mime'],
                // The file through somcp_download_file, as every file of the
                // shop: no address of its own.
                'file' => SomcpDownload::offer('attachment', $id, $idShop),
            ];
        }

        return SomcpTool::json([
            'attachments' => $attachments,
            'count' => count($attachments),
            'language' => $iso,
        ]);
    }
}

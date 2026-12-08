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
 * somcp_update_link_block - changes one link block of Design > Link List, the
 * module ps_linklist, what Edit then Save do on its form: the fields of New
 * block, each kept when left out.
 *
 * The fields are checked by somcp_create_link_block's own fields(), with the
 * block's stored values as what a field left out keeps, so adding and
 * changing a block follow one rule. The position is never changed here, as
 * the module's update leaves it, even when the hook changes.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/SomcpToolListLinkBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateLinkBlock.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolUpdateLinkBlock
{
    /** @var array<string, string> The fields of a block, as the answer names what changed, by the stored part they write. */
    private const PARTS = [
        'name' => 'names',
        'hook' => 'id_hook',
        'cms' => 'cms',
        'product_pages' => 'product',
        'static_pages' => 'static',
        'categories' => 'category',
        'custom_links' => 'custom',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $schema = SomcpToolCreateLinkBlock::schema();
        $schema['properties'] = [
            'id_link_block' => [
                'type' => 'integer',
                'description' => 'The block, the id_link_block of somcp_list_link_blocks.',
            ],
        ] + $schema['properties'];
        $schema['properties']['id_hook']['description'] = 'As somcp_list_link_blocks returns it, accepted unchanged only: give hook by name.';
        $schema['properties']['position']['description'] = 'As somcp_list_link_blocks returns it, accepted unchanged only: somcp_move_link_block changes it.';
        // Changing a block, a language left out keeps what it holds.
        $schema['properties']['name']['description'] = 'Merchant. Name of the block, 40 characters at most, per ISO code '
            . 'among languages, or one text with language. A language left out keeps its name.';
        $schema['properties']['languages']['description'] = 'ISO codes of the languages to write, among the active '
            . 'languages of the shop. All of them by default; the others keep their texts.';
        $schema['required'] = ['id_link_block'];

        return (new SomcpTool(
            'somcp_update_link_block',
            Somcp::t('Change a link block'),
            'Changes one link block of Design > Link List (ps_linklist, the footer links), as Edit then Save: the '
                . 'fields of somcp_create_link_block, each kept when left out; a list given replaces its group, [] '
                . 'empties it. A block of somcp_list_link_blocks is taken back as it is. The position never moves. '
                . 'Changes the storefront at once: show the merchant the change and ask before calling. '
                . 'Replayable: the same values again change nothing.',
            $schema,
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the form Edit the link block.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminLinkWidget')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        $errors = SomcpTool::unknownFields(
            $arguments,
            array_merge(['id_link_block', 'id_hook', 'position'], SomcpToolCreateLinkBlock::FIELDS)
        );
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListLinkBlocks::MODULE)) {
            $errors[] = SomcpToolListLinkBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';

            return SomcpTool::refused('changed', $errors);
        }

        $id = $arguments['id_link_block'] ?? null;
        $idLinkBlock = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
        $current = null;
        if (!array_key_exists('id_link_block', $arguments)) {
            $errors[] = 'id_link_block: required - find it with somcp_list_link_blocks';
        } elseif ($idLinkBlock <= 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_link_block');
        } else {
            $current = self::stored($idLinkBlock, $idShop);
            if ($current === null) {
                $errors[] = SomcpTool::notFound('id_link_block', 'link block', $idLinkBlock, 'somcp_list_link_blocks');
            }
        }
        if ($current === null) {
            return SomcpTool::refused('changed', $errors);
        }

        // The worked-out fields of the read, given back: accepted when they
        // are what the shop holds, each pointing to where it is changed.
        if (array_key_exists('id_hook', $arguments) && $arguments['id_hook'] !== $current['id_hook']) {
            $errors[] = 'id_hook: give hook by name';
        }
        if (array_key_exists('position', $arguments) && $arguments['position'] !== $current['position']) {
            $errors[] = 'position: not changed by this tool - use somcp_move_link_block';
        }

        $block = SomcpToolCreateLinkBlock::fields($arguments, $idShop, $errors, $current);
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $changed = self::changes($block, $current);
        $idLang = (int) $block['id_lang'];
        if ($changed === []) {
            return SomcpTool::json([
                'changed' => false,
                'block' => SomcpToolListLinkBlocks::block($idLinkBlock, $idLang, $idShop),
                'reason' => 'The block already holds every value given. Nothing was written.',
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($block, $current, $changed, $idLinkBlock, $idLang, $idShop, $idEmployee): array {
            return self::write($idLinkBlock, $block, $current, $changed, $idLang, $idShop, $idEmployee);
        });
    }

    /**
     * What the block holds, in the shape fields() takes as $current, or null
     * when the token's shop does not show it.
     *
     * @param int $idLinkBlock
     * @param int $idShop
     *
     * @return array<string, mixed>|null
     */
    private static function stored(int $idLinkBlock, int $idShop): ?array
    {
        $query = new DbQuery();
        $query->select('lb.`id_hook`, lb.`content`, lbs.`position`, h.`name` AS `hook_name`');
        $query->from('link_block', 'lb');
        $query->innerJoin('link_block_shop', 'lbs', 'lbs.`id_link_block` = lb.`id_link_block` AND lbs.`id_shop` = ' . (int) $idShop);
        $query->leftJoin('hook', 'h', 'h.`id_hook` = lb.`id_hook`');
        $query->where('lb.`id_link_block` = ' . (int) $idLinkBlock);
        $row = Db::getInstance()->getRow($query);
        if (!is_array($row)) {
            return null;
        }

        $content = json_decode((string) $row['content'], true);
        $groups = [];
        foreach (['cms', 'static', 'product', 'category'] as $group) {
            $values = is_array($content) && is_array($content[$group] ?? null) ? $content[$group] : [];
            // The [false] placeholder and any other empty value are no tick.
            $groups[$group] = array_values(array_map('strval', array_filter($values)));
        }

        $names = [];
        $custom = [];
        $query = new DbQuery();
        $query->select('lbl.`id_lang`, lbl.`name`, lbl.`custom_content`');
        $query->from('link_block_lang', 'lbl');
        $query->where('lbl.`id_link_block` = ' . (int) $idLinkBlock);
        foreach (Db::getInstance()->executeS($query) ?: [] as $lang) {
            $names[(int) $lang['id_lang']] = (string) $lang['name'];
            $custom[(int) $lang['id_lang']] = $lang['custom_content'] !== null ? (string) $lang['custom_content'] : null;
        }

        return [
            'id_hook' => (int) $row['id_hook'],
            'hook' => (string) $row['hook_name'],
            'position' => (int) $row['position'],
            'content' => $groups,
            'names' => $names,
            'custom' => $custom,
        ];
    }

    /**
     * The fields that differ from what the block holds, by the names of the
     * call. Compared as data, not as stored text: the module and PHP may
     * write the same JSON with other escapes.
     *
     * @param array<string, mixed> $block what fields() answered
     * @param array<string, mixed> $current what stored() answered
     *
     * @return array<int, string>
     */
    private static function changes(array $block, array $current): array
    {
        $content = json_decode((string) $block['content'], true);
        $content = is_array($content) ? $content : [];
        $changed = [];
        foreach (self::PARTS as $field => $part) {
            if ($part === 'names') {
                $before = array_map('trim', $current['names']);
                $after = $block['names'];
                foreach ($after as $idLang => $name) {
                    if (($before[$idLang] ?? null) !== $name) {
                        $changed[] = $field;
                        break;
                    }
                }
            } elseif ($part === 'id_hook') {
                if ((int) $block['id_hook'] !== (int) $current['id_hook']) {
                    $changed[] = $field;
                }
            } elseif ($part === 'custom') {
                foreach ($block['custom'] as $idLang => $json) {
                    $after = $json === null ? [] : json_decode((string) $json, true);
                    $stored = $current['custom'][$idLang] ?? null;
                    $before = $stored === null ? [] : json_decode((string) $stored, true);
                    if ($after !== (is_array($before) ? $before : [])) {
                        $changed[] = $field;
                        break;
                    }
                }
            } else {
                $after = array_values(array_map('strval', array_filter((array) ($content[$part] ?? []))));
                if ($after !== $current['content'][$part]) {
                    $changed[] = $field;
                }
            }
        }

        return $changed;
    }

    /**
     * Writes the block as LinkBlockRepository::update() writes it, in one
     * transaction, and answers with the block as the read gives it.
     *
     * @param int $idLinkBlock
     * @param array<string, mixed> $block
     * @param array<string, mixed> $current
     * @param array<int, string> $changed
     * @param int $idLang
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function write(int $idLinkBlock, array $block, array $current, array $changed, int $idLang, int $idShop, int $idEmployee): array
    {
        $db = Db::getInstance();
        $transaction = (bool) $db->execute('START TRANSACTION');
        $step = $transaction ? '' : 'the database refused to open a transaction';
        try {
            if ($step === '' && !$db->update('link_block', [
                'id_hook' => (int) $block['id_hook'],
                'content' => pSQL((string) $block['content']),
            ], 'id_link_block = ' . (int) $idLinkBlock)) {
                $step = 'the block was refused';
            }
            if ($step === '') {
                foreach ($block['names'] as $id => $name) {
                    $custom = $block['custom'][$id] ?? null;
                    $values = [
                        'name' => pSQL((string) $name),
                        'custom_content' => $custom === null ? null : pSQL((string) $custom),
                    ];
                    // Updated, or inserted for a language added since the
                    // block was saved, as the module's updateLanguages().
                    $done = array_key_exists((int) $id, $current['names'])
                        ? $db->update('link_block_lang', $values, 'id_link_block = ' . (int) $idLinkBlock . ' AND id_lang = ' . (int) $id, 0, true)
                        : $db->insert('link_block_lang', $values + ['id_link_block' => (int) $idLinkBlock, 'id_lang' => (int) $id], true);
                    if (!$done) {
                        $step = 'its names were refused';
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            $step = 'the database refused it';
        }
        if ($transaction) {
            $db->execute($step === '' ? 'COMMIT' : 'ROLLBACK');
        }
        if ($step !== '') {
            SomcpLogger::log('link_block_update_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

            return SomcpTool::text(
                'The block could not be changed: ' . $step . '. Read it with somcp_list_link_blocks before calling again.',
                true
            );
        }

        if (in_array('hook', $changed, true)) {
            SomcpToolCreateLinkBlock::registerHook((string) $block['hook'], $idShop);
        }
        SomcpToolCreateLinkBlock::clearCache();
        // The identifier and the field names only: the texts are the
        // merchant's.
        SomcpLogger::log('link_block_updated', SomcpLogger::OUTCOME_SUCCESS, 'link block ' . $idLinkBlock . ': ' . implode(', ', $changed), '', $idEmployee);

        $answer = [
            'changed' => true,
            'block' => SomcpToolListLinkBlocks::block($idLinkBlock, $idLang, $idShop),
            'changed_fields' => $changed,
        ];
        // link_block and link_block_lang have no shop column: a block another
        // shop shows changes there too.
        $others = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'link_block_shop` WHERE `id_link_block` = ' . (int) $idLinkBlock
                . ' AND `id_shop` <> ' . (int) $idShop
        );
        if ($others > 0) {
            $answer['warning'] = 'This block is shown by ' . $others . ' other shops: the change shows on them too.';
        }

        return SomcpTool::json($answer);
    }
}

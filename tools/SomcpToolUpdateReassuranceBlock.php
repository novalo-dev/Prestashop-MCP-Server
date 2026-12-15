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
 * somcp_update_reassurance_block - changes a block of the Customer
 * Reassurance module (blockreassurance), what Edit then the save of the form
 * Reassurance Block do: the picture, the texts per language and the
 * redirection, what is not given kept as it is.
 *
 * Every field is checked by the rules of somcp_create_reassurance_block, and
 * the block found by the read's own rule, so the reassurance tools never
 * disagree on what a block is.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the block, the checks of every field and the writing of a
// picture are those of the read and of the add.
require_once __DIR__ . '/SomcpToolListReassuranceBlocks.php';
require_once __DIR__ . '/SomcpToolCreateReassuranceBlock.php';
require_once __DIR__ . '/SomcpToolDeleteReassuranceBlock.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolUpdateReassuranceBlock
{
    /** @var array<int, string> The texts of a block, per language, under the read's names. */
    private const TEXTS = ['title', 'description', 'url'];

    /** @var array<int, string> What somcp_list_reassurance_blocks works out: accepted when given back unchanged. */
    private const COMPUTED = ['position', 'image_width', 'image_height'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $text = static function (string $what): array {
            return [
                'type' => ['object', 'string'],
                'description' => 'Merchant. ' . $what . ' per ISO code, or one text with language.',
            ];
        };
        $computed = [];
        foreach (array_merge(['active'], self::COMPUTED) as $field) {
            $computed[$field] = ['description' => 'As somcp_list_reassurance_blocks returns it, accepted unchanged only.'];
        }

        return (new SomcpTool(
            'somcp_update_reassurance_block',
            Somcp::t('Change a reassurance block'),
            'Changes one block of the Customer Reassurance module (blockreassurance), as Edit then save on its '
                . 'Block Content panel: icon of the module or Image by url or upload_ref, Title and Description per '
                . 'language, Redirection; what is not given keeps its value, icon null removes the picture. id_block '
                . 'comes from somcp_list_reassurance_blocks, whose block can be given back. Show the merchant what '
                . 'changes and ask before calling. Replayable: the same values again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_block' => [
                        'type' => 'integer',
                        'description' => 'The block, the id_block of somcp_list_reassurance_blocks.',
                    ],
                    'icon' => [
                        'type' => ['string', 'null'],
                        'description' => 'An icon of the module, one of icons in somcp_list_reassurance_blocks; null with no image removes the picture.',
                    ],
                    'image' => SomcpUpload::schema('Merchant. Own picture, not with icon.', 'the block picture', SomcpToolCreateReassuranceBlock::imageRule()),
                    'title' => $text('The Title, plain text of 100 characters at most,'),
                    'description' => $text('The Description, plain text of 100 characters at most,'),
                    'link_type' => [
                        'type' => 'string',
                        'enum' => array_keys(SomcpToolCreateReassuranceBlock::LINK_TYPES),
                        'description' => 'Redirection: none, cms (a CMS page, id_cms) or url (an address, url).',
                    ],
                    'id_cms' => [
                        'type' => ['integer', 'null'],
                        'description' => 'With link_type cms: the CMS page, the id_cms of somcp_list_cms_pages.',
                    ],
                    'url' => $text('With link_type url: the URL, 255 characters at most,'),
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others keep their texts.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'The language plain texts are in, written alone when languages is left out.',
                    ],
                ] + $computed,
                'required' => ['id_block'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The form sits on the module's configuration page, opened from
            // Module Manager, and takes the edit right there.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf'),
            files: ['image' => SomcpToolCreateReassuranceBlock::imageRule()]
        ))->onModule(SomcpNativeModules::BLOCKREASSURANCE)->reachesOutside();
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
        $fields = ['id_block', 'icon', 'image', 'link_type', 'id_cms', 'active', 'languages', 'language'];
        $errors = SomcpTool::unknownFields($arguments, array_merge($fields, self::TEXTS, self::COMPUTED));
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListReassuranceBlocks::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListReassuranceBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        // The back office refuses a module's settings in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            $errors[] = 'This shop runs in demo mode, where a block cannot be changed. Nothing was changed.';
        }

        // The block as the read gives it, in the language a read given back
        // was made in (the shop default when none is given).
        $read = null;
        $idBlock = 0;
        if (!array_key_exists('id_block', $arguments)) {
            $errors[] = 'id_block: required - find it with somcp_list_reassurance_blocks';
        } else {
            $idBlock = SomcpTool::id($arguments, 'id_block');
            $readIn = SomcpTool::readLanguage(
                array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
                $idShop
            );
            if ($idBlock === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_block');
            } elseif ($moduleActive && $readIn !== null) {
                $read = SomcpToolListReassuranceBlocks::block($idBlock, $idShop, $readIn[0]);
                if ($read === null) {
                    $errors[] = SomcpTool::notFound('id_block', 'block', $idBlock, 'somcp_list_reassurance_blocks');
                }
            }
        }
        if ($read !== null) {
            // The list has its own switch, so the state is never changed here.
            if (array_key_exists('active', $arguments) && $arguments['active'] !== $read['active']) {
                $errors[] = 'active: not changed by this tool - use somcp_set_reassurance_block_active';
            }
            foreach (self::COMPUTED as $field) {
                if (array_key_exists($field, $arguments) && $arguments[$field] !== $read[$field]) {
                    $errors[] = $field . ': not taken - the shop gives it';
                }
            }
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null || $read === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $storedType = (string) $read['link_type'];
        $linkType = $storedType;
        if (array_key_exists('link_type', $arguments)) {
            if (!is_string($arguments['link_type']) || !isset(SomcpToolCreateReassuranceBlock::LINK_TYPES[$arguments['link_type']])) {
                $errors[] = 'link_type: none, cms or url';
            } else {
                $linkType = $arguments['link_type'];
            }
        }
        // The page of a block already sent to one is kept when not given,
        // and given back as read it is no change.
        $idCms = 0;
        if ($linkType === 'cms' && $storedType === 'cms' && (!array_key_exists('id_cms', $arguments) || $arguments['id_cms'] === $read['id_cms'])) {
            $idCms = (int) $read['id_cms'];
        } elseif (!($linkType !== 'cms' && array_key_exists('id_cms', $arguments) && $arguments['id_cms'] === null)) {
            $idCms = SomcpToolCreateReassuranceBlock::cms($arguments, $linkType, $idShop, $errors);
        }
        // A block given back whole carries the address of its CMS page in
        // url: it is the shop's, never a change.
        if ($linkType !== 'url' && array_key_exists('url', $arguments) && $storedType !== 'url'
            && (is_string($arguments['url']) ? $arguments['url'] === $read['url'] : true)) {
            unset($arguments['url']);
        }
        $texts = SomcpToolCreateReassuranceBlock::plan($arguments, $languages, $linkType, $errors, $storedType);

        // The picture: an icon, the block's own picture, or none.
        $picture = null;
        $source = null;
        $iconGiven = array_key_exists('icon', $arguments);
        $imageNew = array_key_exists('image', $arguments)
            && !SomcpUpload::same($arguments['image'], 'reassurance_icon', (string) $idBlock);
        if ($iconGiven && $arguments['icon'] !== null) {
            if ($imageNew) {
                $errors[] = 'icon: give icon or image, not both';
            } elseif (!is_string($arguments['icon']) || !in_array($arguments['icon'], SomcpToolListReassuranceBlocks::icons(), true)) {
                $errors[] = 'icon: not an icon of the module - see icons in somcp_list_reassurance_blocks';
            } elseif ($arguments['icon'] !== $read['icon'] || $read['image'] !== null) {
                $picture = $arguments['icon'];
            }
        } elseif ($imageNew) {
            $source = SomcpUpload::argument($arguments, 'image', $errors, 'block picture');
        } elseif ($iconGiven && !array_key_exists('image', $arguments) && ($read['icon'] !== null || $read['image'] !== null)) {
            // icon null alone: the picture removed, as Select none.
            $picture = '';
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        $plan = [
            'texts' => $texts,
            'filled' => $languages['filled'],
            'link_type' => $linkType,
            'id_cms' => $idCms,
            'picture' => $picture,
        ];
        if ($source === null) {
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idBlock, $plan, $read, $idShop, $idEmployee): array {
                return self::write($idBlock, '', '', $plan, $read, $idShop, $idEmployee);
            });
        }

        $file = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        if ($file === false) {
            return SomcpTool::refused('changed', ['image: the shop has no room to receive it']);
        }
        try {
            // Fetched as the account behind the token: a file it deposited is
            // only found for the employee who deposited it.
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idBlock, $source, $file, $plan, $read, $idShop, $idEmployee): array {
                $extension = '';
                $refusal = SomcpToolCreateReassuranceBlock::receiveImage($source, $file, $extension);
                if ($refusal !== '') {
                    return SomcpTool::refused('changed', ['image: ' . $refusal]);
                }

                return self::write($idBlock, $file, $extension, $plan, $read, $idShop, $idEmployee);
            });
        } finally {
            @unlink($file);
        }
    }

    /**
     * The texts the block holds in every language, under the read's names.
     *
     * @param int $idBlock
     *
     * @return array<string, array<int, string>>
     */
    private static function stored(int $idBlock): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_lang`, `title`, `description`, `link` FROM `' . _DB_PREFIX_ . 'psreassurance_lang`'
            . ' WHERE `id_psreassurance` = ' . (int) $idBlock
        );
        $stored = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['id_lang'];
            $stored['title'][$id] = (string) $row['title'];
            $stored['description'][$id] = (string) $row['description'];
            $stored['url'][$id] = (string) $row['link'];
        }

        return $stored;
    }

    /**
     * Writes what differs from what the block holds, the picture first so a
     * file that cannot be kept changes nothing, and answers with the block.
     *
     * @param int $idBlock
     * @param string $file the picture received and checked, empty when none is written
     * @param string $extension
     * @param array{texts: array<string, array<int, string>>, filled: array<int, string>, link_type: string, id_cms: int, picture: string|null} $plan
     * @param array<string, mixed> $read the block as the read gave it
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function write(int $idBlock, string $file, string $extension, array $plan, array $read, int $idShop, int $idEmployee): array
    {
        $stored = self::stored($idBlock);
        $filled = $plan['filled'];
        $linkType = $plan['link_type'];
        $changes = [];
        foreach (self::TEXTS as $field) {
            foreach ($plan['texts'][$field] ?? [] as $id => $text) {
                if (($stored[$field][$id] ?? '') !== $text) {
                    $changes[] = ['field' => $field, 'language' => $filled[$id]];
                }
            }
        }
        if ($linkType !== $read['link_type']) {
            $changes[] = ['field' => 'link_type', 'language' => null];
        }
        if ($linkType === 'cms' && $plan['id_cms'] !== (int) $read['id_cms']) {
            $changes[] = ['field' => 'id_cms', 'language' => null];
        }
        if ($file !== '' || $plan['picture'] !== null) {
            $changes[] = ['field' => $file !== '' ? 'image' : 'icon', 'language' => null];
        }

        $first = (int) array_key_first($filled);
        if ($changes === []) {
            return SomcpTool::json(self::withWarning([
                'changed' => false,
                'changes' => [],
                'reason' => 'The block already holds every value given. Nothing was written.',
                'block' => SomcpToolListReassuranceBlocks::block($idBlock, $idShop, $first),
            ]));
        }

        $object = SomcpToolListReassuranceBlocks::activity($idBlock);
        [$imgPath, $persoPath] = SomcpToolCreateReassuranceBlock::paths();
        $handle = [$object, 'handleBlockValues'];
        if ($object === null || $imgPath === '' || $persoPath === '' || !is_callable($handle)) {
            return self::failed('the block could not be loaded', $idEmployee);
        }

        // Found before the row changes: the picture is named by the row.
        $oldPicture = SomcpDownload::reassuranceIcon($idBlock);
        $name = '';
        if ($file !== '') {
            $name = SomcpToolCreateReassuranceBlock::storeImage($file, $extension);
            if ($name === '') {
                return self::failed('the image could not be saved', $idEmployee);
            }
        }

        // Every active language, as the form posts them: a language or a
        // field not given keeps what it holds, so nothing is lost.
        $languages = [];
        foreach (Language::getLanguages() as $language) {
            $id = (int) $language['id_lang'];
            $languages[$id] = (object) [
                'title' => $plan['texts']['title'][$id] ?? ($stored['title'][$id] ?? ''),
                'description' => $plan['texts']['description'][$id] ?? ($stored['description'][$id] ?? ''),
                'url' => $plan['texts']['url'][$id] ?? ($read['link_type'] === 'url' ? ($stored['url'][$id] ?? '') : ''),
            ];
        }
        SomcpToolCreateReassuranceBlock::ensureLink();

        $values = ['date_upd' => date('Y-m-d H:i:s')];
        if ($linkType !== 'cms') {
            $values['id_cms'] = 0;
        }
        if ($name !== '') {
            $values += ['icon' => '', 'custom_icon' => $persoPath . '/' . $name];
        } elseif ($plan['picture'] !== null) {
            $values += [
                'icon' => $plan['picture'] !== '' ? $imgPath . 'reassurance/' . $plan['picture'] . '.svg' : '',
                'custom_icon' => '',
            ];
        }

        $step = 'the module refused it';
        try {
            call_user_func($handle, $languages, SomcpToolCreateReassuranceBlock::LINK_TYPES[$linkType], $plan['id_cms']);
            // hydrate(): the fields are the module's, the core's type does not declare them.
            $object->hydrate($values);
            $valid = $object->validateFieldsLang(false, true);
            if ($valid !== true) {
                $step = is_string($valid) ? $valid : $step;
                $done = false;
            } else {
                $done = (bool) $object->update();
            }
        } catch (Throwable $e) {
            $done = false;
        }
        if (!$done) {
            if ($name !== '') {
                @unlink(SomcpToolCreateReassuranceBlock::folder() . $name);
            }

            return self::failed($step, $idEmployee);
        }

        // The module leaves a replaced picture on the disk; one no block
        // names any more is removed, one another block names is kept.
        if ($oldPicture !== null && ($name !== '' || $plan['picture'] !== null)
            && !SomcpToolDeleteReassuranceBlock::pictureStillUsed(basename($oldPicture))) {
            @unlink($oldPicture);
        }
        // The module never empties the cache of its widget.
        SomcpToolListReassuranceBlocks::clearCache();
        $what = 'block ' . $idBlock . ': ' . implode(', ', array_map(static function (array $change): string {
            return $change['field'] . ($change['language'] !== null ? ' (' . $change['language'] . ')' : '');
        }, $changes));
        SomcpLogger::log('reassurance_block_updated', SomcpLogger::OUTCOME_SUCCESS, $what, '', $idEmployee);

        return SomcpTool::json(self::withWarning([
            'changed' => true,
            'changes' => $changes,
            'block' => SomcpToolListReassuranceBlocks::block($idBlock, $idShop, $first),
        ]));
    }

    /**
     * Adds the warning of an installation of several shops, where a block is
     * the same on all of them.
     *
     * @param array<string, mixed> $answer
     *
     * @return array<string, mixed>
     */
    private static function withWarning(array $answer): array
    {
        if (SomcpToolListReassuranceBlocks::sharedByAllShops()) {
            $answer['warning'] = 'The reassurance blocks are the same on every shop of this installation: this change shows on all of them.';
        }

        return $answer;
    }

    /**
     * The refusal of a write that stopped, logged.
     *
     * @param string $step
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function failed(string $step, int $idEmployee): array
    {
        SomcpLogger::log('reassurance_block_update_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

        return SomcpTool::text('The block could not be changed: ' . $step . '. Read the blocks with somcp_list_reassurance_blocks before calling again.', true);
    }
}

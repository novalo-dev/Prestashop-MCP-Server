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
 * somcp_create_reassurance_block - adds a block to the Customer Reassurance
 * module (blockreassurance), what the add button of its Block Content panel
 * then the form Reassurance Block and its save do: the picture, the texts per
 * language and the redirection, after the other blocks.
 *
 * The module rule, the object of a block, its icons and the cache are those
 * of the read, so the reassurance tools never disagree on what a block is.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the block object, the read and the cache are those of the
// read; the languages and the texts those of the other storefront tools.
require_once __DIR__ . '/SomcpToolListReassuranceBlocks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolCreateReassuranceBlock
{
    /** @var array<int, string> The extension a picture is written under, by the type read in its bytes. */
    private const EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
    ];

    /** @var array<string, int> The longest text of each field: the counters of the form, 255 for the address. */
    private const LIMITS = [
        'title' => 100,
        'description' => 100,
        'url' => 255,
    ];

    /** @var array<string, int> The Redirection choices, as the module stores them in type_link. */
    public const LINK_TYPES = [
        'none' => 0,
        'cms' => 1,
        'url' => 2,
    ];

    /** @var array<int, string> What somcp_list_reassurance_blocks works out, which an added block is given by the shop. */
    private const COMPUTED = ['id_block', 'position', 'image_width', 'image_height'];

    /** The number of blocks the module's page recommends at most. */
    private const RECOMMENDED = 3;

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

        return (new SomcpTool(
            'somcp_create_reassurance_block',
            Somcp::t('Add a reassurance block'),
            'Adds a block to the Customer Reassurance module (blockreassurance), shown on product and cart pages, '
                . 'as its Block Content form: an icon of the module or an Image by url or upload_ref (JPEG, PNG or '
                . 'GIF), Title and Description per language, Redirection (none, cms or url), deactivated unless '
                . 'active is true, after the other blocks. Show the merchant the texts and the picture and ask '
                . 'before calling. Not replayable: each call adds a block.',
            [
                'type' => 'object',
                'properties' => [
                    'icon' => [
                        'type' => 'string',
                        'description' => 'An icon of the module, one of icons in somcp_list_reassurance_blocks, such as pack2/carrier. Give icon or image, not both.',
                    ],
                    'image' => SomcpUpload::schema('Merchant. Own picture, not with icon.', 'the block picture', self::imageRule()),
                    'title' => $text('The Title, plain text of 100 characters at most, required in the shop default language,'),
                    'description' => $text('The Description, plain text of 100 characters at most,'),
                    'link_type' => [
                        'type' => 'string',
                        'enum' => array_keys(self::LINK_TYPES),
                        'description' => 'Redirection: none (default), cms (a CMS page, id_cms) or url (an address, url).',
                    ],
                    'id_cms' => [
                        'type' => 'integer',
                        'description' => 'With link_type cms: the CMS page, the id_cms of somcp_list_cms_pages.',
                    ],
                    'url' => $text('With link_type url: the URL, 255 characters at most,'),
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true to show it on the storefront. false when left out, as the module adds a block.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others get empty texts.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'The language plain texts are in, written alone when languages is left out.',
                    ],
                ] + self::computedProperties(),
                'required' => ['title'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The form sits on the module's configuration page, opened from
            // Module Manager, and takes the edit right there.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf'),
            files: ['image' => self::imageRule()]
        ))->onModule(SomcpNativeModules::BLOCKREASSURANCE)->reachesOutside();
    }

    /**
     * The worked-out fields of the read, described so a block read can be
     * given and each of them refused by name.
     *
     * @return array<string, array<string, string>>
     */
    private static function computedProperties(): array
    {
        $properties = [];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_list_reassurance_blocks returns it: not taken here, the shop gives it.'];
        }

        return $properties;
    }

    /**
     * What the picture of a block takes, said by its schema and checked when a file comes in.
     * Public: the update takes the same.
     *
     * @return array{accept: string|array<int, string>, bytes: int|callable(): int, url: bool}
     */
    public static function imageRule(): array
    {
        return SomcpUpload::rule(['jpg', 'jpeg', 'png', 'gif'], SomcpUpload::IMAGE_MAX_BYTES);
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
        $fields = ['icon', 'image', 'title', 'description', 'link_type', 'id_cms', 'url', 'active', 'languages', 'language'];
        $errors = SomcpTool::unknownFields($arguments, array_merge($fields, self::COMPUTED));
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments)) {
                $errors[] = $field . ': not taken when adding a block - the shop gives it';
            }
        }
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListReassuranceBlocks::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListReassuranceBlocks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        // The back office refuses a module's settings in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            $errors[] = 'This shop runs in demo mode, where a block cannot be added. Nothing was changed.';
        }
        // A boolean only: a string such as "false" cast to bool is true, and
        // would show a block the merchant wanted hidden.
        $active = false;
        if (array_key_exists('active', $arguments)) {
            if (!is_bool($arguments['active'])) {
                $errors[] = 'active: true or false';
            } else {
                $active = $arguments['active'];
            }
        }

        $linkType = 'none';
        if (array_key_exists('link_type', $arguments)) {
            if (!is_string($arguments['link_type']) || !isset(self::LINK_TYPES[$arguments['link_type']])) {
                $errors[] = 'link_type: none, cms or url';
            } else {
                $linkType = $arguments['link_type'];
            }
        }
        $idCms = self::cms($arguments, $linkType, $idShop, $errors);

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('created', $errors);
        }
        $texts = self::plan($arguments, $languages, $linkType, $errors);

        $icon = '';
        if (array_key_exists('icon', $arguments)) {
            if (array_key_exists('image', $arguments)) {
                $errors[] = 'icon: give icon or image, not both';
            } elseif (!is_string($arguments['icon']) || !in_array($arguments['icon'], SomcpToolListReassuranceBlocks::icons(), true)) {
                $errors[] = 'icon: not an icon of the module - see icons in somcp_list_reassurance_blocks';
            } else {
                $icon = $arguments['icon'];
            }
        }
        $source = array_key_exists('icon', $arguments) ? null : SomcpUpload::argument($arguments, 'image', $errors, 'block picture');
        if ($errors !== []) {
            return SomcpTool::refused('created', $errors);
        }

        $filled = $languages['filled'];
        if ($source === null) {
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($icon, $texts, $filled, $linkType, $idCms, $active, $idShop, $idEmployee): array {
                return self::write('', '', $icon, $texts, $filled, $linkType, $idCms, $active, $idShop, $idEmployee);
            });
        }

        $file = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        if ($file === false) {
            return SomcpTool::refused('created', ['image: the shop has no room to receive it']);
        }
        try {
            // Fetched as the account behind the token: a file it deposited is
            // only found for the employee who deposited it.
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($source, $file, $texts, $filled, $linkType, $idCms, $active, $idShop, $idEmployee): array {
                $extension = '';
                $refusal = self::receiveImage($source, $file, $extension);
                if ($refusal !== '') {
                    return SomcpTool::refused('created', ['image: ' . $refusal]);
                }

                return self::write($file, $extension, '', $texts, $filled, $linkType, $idCms, $active, $idShop, $idEmployee);
            });
        } finally {
            @unlink($file);
        }
    }

    /**
     * The CMS page of a Redirection to a page, a page of the token's shop.
     * Public: somcp_update_reassurance_block checks its page by the same rule.
     *
     * @param array<string, mixed> $arguments
     * @param string $linkType
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return int 0 when there is none
     */
    public static function cms(array $arguments, string $linkType, int $idShop, array &$errors): int
    {
        if (!array_key_exists('id_cms', $arguments)) {
            if ($linkType === 'cms') {
                $errors[] = 'id_cms: required with link_type cms - find it with somcp_list_cms_pages';
            }

            return 0;
        }
        if ($linkType !== 'cms') {
            $errors[] = 'id_cms: only with link_type cms';

            return 0;
        }
        $idCms = SomcpTool::id($arguments, 'id_cms');
        if ($idCms === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_cms');

            return 0;
        }
        if (SomcpToolUpdateCmsSeo::page($idCms, $idShop) === null) {
            $errors[] = SomcpTool::notFound('id_cms', 'CMS page', $idCms, 'somcp_list_cms_pages');

            return 0;
        }

        return $idCms;
    }

    /**
     * The texts given, by field and language, each checked as the form and
     * the module's object check them. Public: somcp_update_reassurance_block
     * checks its texts by the same rule.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param string $linkType
     * @param array<int, string> $errors
     * @param string|null $storedType the Redirection of the block changed; null when adding one
     *
     * @return array<string, array<int, string>>
     */
    public static function plan(array $arguments, array $languages, string $linkType, array &$errors, ?string $storedType = null): array
    {
        if ($linkType !== 'url' && array_key_exists('url', $arguments)) {
            $errors[] = 'url: only with link_type url';
        }
        $plan = [];
        foreach (self::LIMITS as $field => $limit) {
            if ($field === 'url' && $linkType !== 'url') {
                continue;
            }
            $texts = SomcpToolCreateProduct::texts($arguments, $field, $field, $languages, $errors);
            foreach ($texts ?? [] as $id => $text) {
                $path = $field . ' (' . $languages['filled'][$id] . ')';
                if ($field === 'url') {
                    $text = trim($text);
                    if ($text !== '' && !Validate::isUrl($text)) {
                        $errors[] = $path . ': not an address the module takes';
                        continue;
                    }
                } elseif (strip_tags($text) !== $text || !Validate::isCleanHtml($text)) {
                    // The storefront prints the title and the description as text.
                    $errors[] = $path . ': plain text, no tags';
                    continue;
                }
                $length = (int) Tools::strlen($text);
                if ($length > $limit) {
                    $errors[] = $path . ': ' . $limit . ' characters at most, ' . $length . ' given';
                    continue;
                }
                $plan[$field][$id] = $text;
            }
        }

        // The page refuses a block without a title in the default language,
        // and a redirection to an address without one.
        $idDefault = (int) Configuration::get('PS_LANG_DEFAULT');
        $iso = Tools::strtolower((string) Language::getIsoById($idDefault));
        // Changing a block, a field left out keeps its value: only emptying
        // it, or a new redirection to an address without one, is refused.
        $adding = $storedType === null;
        if ($adding ? trim($plan['title'][$idDefault] ?? '') === '' : (isset($plan['title'][$idDefault]) && trim($plan['title'][$idDefault]) === '')) {
            $errors[] = 'title (' . $iso . '): required in the shop\'s default language, as the page asks';
        }
        $urlMissing = isset($plan['url'][$idDefault]) ? $plan['url'][$idDefault] === '' : ($adding || $storedType !== 'url');
        if ($linkType === 'url' && $urlMissing) {
            $errors[] = 'url (' . $iso . '): required with link_type url in the shop\'s default language';
        }

        return $plan;
    }

    /**
     * Receives the picture of a block and checks it before anything is
     * written. An SVG is left to the module's own icons: the shop verifies a
     * picture by its bytes, which an SVG does not have. Public:
     * somcp_update_reassurance_block receives its picture the same way.
     *
     * @param array{url: string, upload_ref: string} $source
     * @param string $file where the picture is received
     * @param string $extension receives the extension it is written under
     *
     * @return string empty when the picture can be written, the reason otherwise
     */
    public static function receiveImage(array $source, string $file, string &$extension): string
    {
        try {
            $refusal = SomcpUpload::receive($source, $file, SomcpUpload::IMAGE_MAX_BYTES);
            if ($refusal === '') {
                $refusal = SomcpUpload::checkImage($file);
            }
        } catch (Throwable $e) {
            $refusal = 'the shop could not save it';
        }
        if ($refusal !== '') {
            return $refusal;
        }
        // checkImage() takes WebP as well; the module does not.
        $info = @getimagesize($file);
        $type = is_array($info) ? (int) $info[2] : 0;
        if (!isset(self::EXTENSIONS[$type])) {
            return 'a JPEG, PNG or GIF picture - the reassurance block does not take '
                . ($type > 0 ? (string) image_type_to_extension($type, false) : 'this file');
        }
        $extension = self::EXTENSIONS[$type];

        return '';
    }

    /**
     * Writes the picture, then the block, so a picture that cannot be kept
     * adds nothing, and answers with the block as the read gives it.
     *
     * @param string $file the picture received and checked, empty for none
     * @param string $extension
     * @param string $icon an icon of the module, empty for none
     * @param array<string, array<int, string>> $texts the texts given, by field and language
     * @param array<int, string> $filled the ISO codes of the languages written, by identifier
     * @param string $linkType
     * @param int $idCms
     * @param bool $active
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function write(string $file, string $extension, string $icon, array $texts, array $filled, string $linkType, int $idCms, bool $active, int $idShop, int $idEmployee): array
    {
        $block = SomcpToolListReassuranceBlocks::activity(0);
        [$imgPath, $persoPath] = self::paths();
        $handle = [$block, 'handleBlockValues'];
        if ($block === null || $imgPath === '' || $persoPath === '' || !is_callable($handle)) {
            return self::failed('the module could not be loaded', $idEmployee);
        }

        $stored = '';
        $customIcon = '';
        if ($file !== '') {
            $stored = self::storeImage($file, $extension);
            if ($stored === '') {
                return self::failed('the image could not be saved', $idEmployee);
            }
            $customIcon = $persoPath . '/' . $stored;
        }

        // The texts of every active language, as the form sends them: those
        // not written are left empty.
        $languages = [];
        foreach (Language::getLanguages() as $language) {
            $id = (int) $language['id_lang'];
            $languages[$id] = (object) [
                'title' => (string) ($texts['title'][$id] ?? ''),
                'description' => (string) ($texts['description'][$id] ?? ''),
                'url' => (string) ($texts['url'][$id] ?? ''),
            ];
        }
        self::ensureLink();

        $highest = (int) Db::getInstance()->getValue('SELECT MAX(`position`) FROM `' . _DB_PREFIX_ . 'psreassurance`');
        $count = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'psreassurance`');
        $now = date('Y-m-d H:i:s');

        $step = 'the module refused it';
        try {
            call_user_func($handle, $languages, self::LINK_TYPES[$linkType], $idCms);
            // hydrate(): the fields are the module's, the core's type does not declare them.
            $block->hydrate([
                'position' => $highest > 0 ? $highest + 1 : 1,
                'status' => (int) $active,
                'icon' => $icon !== '' ? $imgPath . 'reassurance/' . $icon . '.svg' : '',
                'custom_icon' => $customIcon,
                'date_add' => $now,
                'date_upd' => $now,
            ]);
            $valid = $block->validateFieldsLang(false, true);
            if ($valid !== true) {
                $step = is_string($valid) ? $valid : $step;
                $done = false;
            } else {
                $done = (bool) $block->add();
            }
        } catch (Throwable $e) {
            $done = false;
        }
        if (!$done || (int) $block->id <= 0) {
            if ($stored !== '') {
                @unlink(self::folder() . $stored);
            }

            return self::failed($step, $idEmployee);
        }

        // The module never empties the cache of its widget.
        SomcpToolListReassuranceBlocks::clearCache();
        $idBlock = (int) $block->id;
        SomcpLogger::log('reassurance_block_added', SomcpLogger::OUTCOME_SUCCESS, 'block ' . $idBlock . ' (' . implode(', ', $filled) . ')', '', $idEmployee);

        $answer = [
            'created' => true,
            'id_block' => $idBlock,
            'block' => SomcpToolListReassuranceBlocks::block($idBlock, $idShop, (int) array_key_first($filled)),
        ];
        if (!$active) {
            $answer['next'] = 'Show it on the storefront with somcp_set_reassurance_block_active.';
        }
        $warnings = [];
        if ($count >= self::RECOMMENDED) {
            $warnings[] = 'The module recommends 3 blocks at most.';
        }
        // The module's tables have no shop column.
        if (SomcpToolListReassuranceBlocks::sharedByAllShops()) {
            $warnings[] = 'The reassurance blocks are the same on every shop of this installation: this block shows on all of them.';
        }
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * The module's own paths of its icons and of the uploaded pictures, which
     * carry the shop's base URI as the module stores them. Public:
     * somcp_update_reassurance_block stores a picture the same way.
     *
     * @return array{0: string, 1: string} empty strings when the module cannot be loaded
     */
    public static function paths(): array
    {
        $module = Module::getInstanceByName(SomcpToolListReassuranceBlocks::MODULE);
        $values = $module instanceof Module ? get_object_vars($module) : [];

        return [
            is_string($values['img_path'] ?? null) ? $values['img_path'] : '',
            is_string($values['img_path_perso'] ?? null) ? $values['img_path_perso'] : '',
        ];
    }

    /**
     * handleBlockValues() builds the address of a CMS page from the context's
     * link, which a request of the module may not have built: the module's
     * context is that same object. Public:
     * somcp_update_reassurance_block calls handleBlockValues() too.
     *
     * @return void
     */
    public static function ensureLink(): void
    {
        $legacy = Somcp::legacyContext();
        if (!$legacy->link instanceof Link) {
            $legacy->link = new Link();
        }
    }

    /**
     * Copies a picture received into the module's folder as it is, the module
     * keeping an upload without re-encoding it. Public:
     * somcp_update_reassurance_block writes its picture the same way.
     *
     * @param string $file
     * @param string $extension
     *
     * @return string the name written, empty when it could not be
     */
    public static function storeImage(string $file, string $extension): string
    {
        $folder = self::folder();
        // Named by the tool, never from a name the call or a deposit gives;
        // the random part keeps one file per block, so deleting a block never
        // takes another's picture.
        $name = sha1((string) sha1_file($file) . bin2hex(random_bytes(8))) . '.' . $extension;
        if (!is_dir($folder) || !@copy($file, $folder . $name) || !is_file($folder . $name)) {
            @unlink($folder . $name);

            return '';
        }

        return $name;
    }

    /**
     * The folder the module keeps the uploaded pictures of its blocks in, the
     * one SomcpDownload::reassuranceIcon() reads.
     *
     * @return string
     */
    public static function folder(): string
    {
        return _PS_MODULE_DIR_ . SomcpToolListReassuranceBlocks::MODULE . '/views/img/img_perso/';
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
        SomcpLogger::log('reassurance_block_add_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

        return SomcpTool::text('The block could not be added: ' . $step . '. Read the blocks with somcp_list_reassurance_blocks before calling again.', true);
    }
}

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
 * somcp_update_banner - changes the Banner module (ps_banner), what Save does
 * on its configuration page: the picture, its link and its description, per
 * language.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The banner read and given back, the module rule, the languages and the texts
// are those of the read and of the other storefront module tools.
require_once __DIR__ . '/SomcpToolGetBanner.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolUpdateBanner
{
    /** @var int The largest picture the module's own form takes (ImageManager::validateUpload($file, 4000000)). */
    public const IMAGE_MAX_BYTES = 4000000;

    /** @var string The picture the module installs: never deleted, a reset of the module points at it again. */
    private const DEMO_IMAGE = 'sale70.png';

    /** @var array<int, int> The size the module recommends on its page for the default theme. */
    private const RECOMMENDED = [1110, 214];

    /** @var array<int, string> The extension a picture is stored under, by the type read in its bytes. */
    private const EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];

    /** @var array<string, string> The configuration key of each text field. */
    private const KEYS = [
        'link' => 'BANNER_LINK',
        'description' => 'BANNER_DESC',
    ];

    /**
     * @var array<int, string> what somcp_get_banner works out itself: accepted when given back unchanged,
     *                         so its answer can be given back whole
     */
    private const COMPUTED = ['module_active', 'image_width', 'image_height', 'link_used', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_update_banner',
            Somcp::t('Change the home page banner'),
            'Changes the Banner module (ps_banner), the picture with a link Classic and Hummingbird show on the '
                . 'home page, as Save on its configuration page: Banner image by url or upload_ref (4 MB at most), '
                . 'Banner Link and Banner description, per language. What somcp_get_banner returns can be given '
                . 'back. Show the merchant the new banner and ask before calling. Replayable: the same values '
                . 'again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'image' => SomcpUpload::schema('Merchant. The Banner image, for every language written.', 'the banner image', self::imageRule()),
                    'link' => [
                        'type' => ['object', 'string'],
                        'description' => 'Merchant. The Banner Link, a full address starting with https:// or http:// '
                            . 'per ISO code, or one with language; empty sends the banner to the home page.',
                    ],
                    'description' => [
                        'type' => ['object', 'string'],
                        'description' => 'Merchant. The Banner description, plain text of 255 characters at most per '
                            . 'ISO code, or one with language.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others keep their values.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'As somcp_get_banner returns it: the language plain values are in, written '
                            . 'alone when languages is left out.',
                    ],
                ] + self::computedProperties(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_custom_text.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf'),
            files: ['image' => self::imageRule()]
        ))->onModule(SomcpNativeModules::PS_BANNER)->reachesOutside();
    }

    /**
     * The worked-out fields of the read, described so it can be given back.
     *
     * @return array<string, array<string, string>>
     */
    private static function computedProperties(): array
    {
        $properties = [];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_get_banner returns it, accepted unchanged only: worked out by the shop.'];
        }

        return $properties;
    }

    /**
     * What the banner image takes, said by its schema and checked when a file comes in.
     *
     * @return array{accept: string|array<int, string>, bytes: int|callable(): int, url: bool}
     */
    private static function imageRule(): array
    {
        return SomcpUpload::rule(SomcpUpload::IMAGES, self::IMAGE_MAX_BYTES);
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

        // The back office refuses to save a module's files in demo mode, as
        // somcp_update_logos.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the banner cannot be changed. Nothing was changed.', true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(['image', 'link', 'description', 'languages', 'language'], self::COMPUTED));
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolGetBanner::MODULE)) {
            $errors[] = SomcpToolGetBanner::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }
        $idLang = (int) array_key_first($languages['filled']);

        self::computed($arguments, $idShop, $errors);
        $texts = self::plan($arguments, $languages, $idShop, $errors);

        // The image given back as read, or none where none is stored, is no
        // change in any of the languages written.
        $source = null;
        if (array_key_exists('image', $arguments)) {
            $same = true;
            foreach (array_keys($languages['filled']) as $id) {
                $same = $same && SomcpUpload::same($arguments['image'], 'banner_image', (string) $id);
            }
            if (!$same) {
                $source = SomcpUpload::argument($arguments, 'image', $errors, 'banner image');
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($source === null) {
            return self::write(null, $texts, $languages['filled'], $idShop, $idEmployee, $idLang);
        }

        $file = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        if ($file === false) {
            return SomcpTool::refused('changed', ['image: the shop has no room to receive it']);
        }
        try {
            // Fetched as the account behind the token: a file it deposited is
            // only found for the employee who deposited it.
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($source, $file, $texts, $languages, $idShop, $idEmployee, $idLang): array {
                try {
                    $refusal = SomcpUpload::receive($source, $file, self::IMAGE_MAX_BYTES);
                    if ($refusal === '') {
                        $refusal = SomcpUpload::checkImage($file);
                    }
                } catch (Throwable $e) {
                    $refusal = 'the shop could not save it';
                }
                if ($refusal !== '') {
                    return SomcpTool::refused('changed', ['image: ' . $refusal]);
                }

                return self::write($file, $texts, $languages['filled'], $idShop, $idEmployee, $idLang);
            });
        } finally {
            @unlink($file);
        }
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds: the shop sets it, a value given cannot be written.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, int $idShop, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        // Compared with the read in the language it was made in, the shop
        // default when none is given, as somcp_get_banner reads it.
        $readIn = SomcpTool::readLanguage(
            array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
            $idShop
        );
        $read = $readIn !== null ? SomcpToolGetBanner::banner($idShop, $readIn[0]) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * The link and the description given, by field and language, each
     * checked as the storefront will use it; every reason the call is
     * refused goes to $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array<string, array<int, string>>
     */
    private static function plan(array $arguments, array $languages, int $idShop, array &$errors): array
    {
        $plan = [];
        foreach (array_keys(self::KEYS) as $field) {
            $texts = SomcpToolCreateProduct::texts($arguments, $field, $field, $languages, $errors);
            foreach ($texts ?? [] as $id => $text) {
                $iso = $languages['filled'][$id];
                if ($field === 'link') {
                    $text = trim($text);
                    // The module puts http:// before anything without a
                    // scheme, so a partial address would open another site.
                    if ($text !== '' && $text !== SomcpToolGetBanner::stored(self::KEYS[$field], $idShop, $id)
                        && ((strpos($text, 'https://') !== 0 && strpos($text, 'http://') !== 0) || !Validate::isAbsoluteUrl($text))) {
                        $errors[] = 'link (' . $iso . '): a full address, such as https://example.com/sale - the storefront would put http:// before anything else';
                        continue;
                    }
                } elseif ($text !== SomcpToolGetBanner::stored(self::KEYS[$field], $idShop, $id)) {
                    // The description is the alt of the picture: no markup.
                    if (strpbrk($text, '<>') !== false) {
                        $errors[] = 'description (' . $iso . '): plain text, no tags';
                        continue;
                    }
                    $length = (int) Tools::strlen($text);
                    if ($length > 255) {
                        $errors[] = 'description (' . $iso . '): 255 characters at most, ' . $length . ' given';
                        continue;
                    }
                }
                $plan[$field][$id] = $text;
            }
        }

        return $plan;
    }

    /**
     * Writes what differs from what is stored, the picture first so a file
     * that cannot be kept changes nothing, and answers with the banner after.
     *
     * @param string|null $file the picture received and checked, null when none is written
     * @param array<string, array<int, string>> $texts the link and the description given, by field and language
     * @param array<int, string> $filled the ISO codes of the languages written, by identifier
     * @param int $idShop
     * @param int $idEmployee
     * @param int $idLang the language the banner is answered in
     *
     * @return array<string, mixed>
     */
    private static function write(?string $file, array $texts, array $filled, int $idShop, int $idEmployee, int $idLang): array
    {
        $changes = [];
        $values = [];
        $name = '';
        $info = $file !== null ? @getimagesize($file) : false;
        if ($file !== null && is_array($info)) {
            // Named from the content, never from a name the call or a
            // deposit gives: the same picture lands on the same file.
            $name = md5_file($file) . '.' . self::EXTENSIONS[(int) $info[2]];
            foreach ($filled as $id => $iso) {
                $old = SomcpToolGetBanner::stored('BANNER_IMG', $idShop, $id);
                if ($old !== $name) {
                    $values['BANNER_IMG'][$id] = $name;
                    $changes[] = ['field' => 'image', 'language' => $iso, 'old' => $old, 'new' => $name];
                }
            }
        }
        foreach (self::KEYS as $field => $key) {
            foreach ($texts[$field] ?? [] as $id => $text) {
                $old = SomcpToolGetBanner::stored($key, $idShop, $id);
                if ($old !== $text) {
                    $values[$key][$id] = $text;
                    $changes[] = ['field' => $field, 'language' => $filled[$id], 'old' => $old, 'new' => $text];
                }
            }
        }

        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The banner already holds every value given. Nothing was written.',
                'banner' => self::read($idShop, $idLang),
            ]);
        }

        $folder = _PS_MODULE_DIR_ . SomcpToolGetBanner::MODULE . '/img/';
        $added = false;
        if (isset($values['BANNER_IMG'])) {
            $target = $folder . $name;
            if (!is_file($target)) {
                if ((!is_dir($folder) && !@mkdir($folder, 0755, true)) || !@copy((string) $file, $target)) {
                    return self::failed('the image could not be saved', $idEmployee);
                }
                $added = true;
            }
        }

        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $before = [];
        foreach ($values as $key => $byLang) {
            // Every language with its stored value, the ones written replaced,
            // so a language left out keeps what it showed.
            $all = [];
            foreach (Language::getIDs(false) as $id) {
                $all[(int) $id] = SomcpToolGetBanner::stored($key, $idShop, (int) $id);
            }
            $before[$key] = $all;
            try {
                $done = Configuration::updateValue($key, array_replace($all, $byLang), false, $idShopGroup, $idShop);
            } catch (Throwable $e) {
                $done = false;
            }
            if (!$done) {
                if ($added && $key === 'BANNER_IMG') {
                    @unlink($folder . $name);
                }

                return self::failed(Tools::strtolower($key) . ' could not be saved', $idEmployee);
            }
        }

        if (isset($before['BANNER_IMG'])) {
            self::dropOld(array_diff(array_unique($before['BANNER_IMG']), [$name]), $folder);
        }
        self::clearCache();

        SomcpLogger::log(
            'banner_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            implode(', ', array_map(static function (array $change): string {
                return $change['field'] . ' (' . $change['language'] . ')';
            }, $changes)),
            '',
            $idEmployee
        );

        $result = ['changed' => true, 'changes' => $changes, 'banner' => self::read($idShop, $idLang)];
        if (is_array($info) && ((int) $info[0] !== self::RECOMMENDED[0] || (int) $info[1] !== self::RECOMMENDED[1])) {
            $result['warning'] = 'The image is ' . (int) $info[0] . ' x ' . (int) $info[1] . ': the module recommends '
                . self::RECOMMENDED[0] . ' x ' . self::RECOMMENDED[1] . ' for the default theme.';
        }

        return SomcpTool::json($result);
    }

    /**
     * Removes the pictures no language of any shop names any more. The
     * module deletes the file a language had even when another language
     * still shows it; here an image shared by two languages stays, and so
     * does the one the module installs.
     *
     * @param array<int, string> $names the files the languages written named before
     * @param string $folder
     *
     * @return void
     */
    private static function dropOld(array $names, string $folder): void
    {
        foreach ($names as $old) {
            $old = basename($old);
            if ($old === '' || $old === '.' || $old === '..' || $old === self::DEMO_IMAGE || !is_file($folder . $old)) {
                continue;
            }
            $named = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'configuration_lang` cl'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'configuration` c ON c.`id_configuration` = cl.`id_configuration`'
                . ' WHERE c.`name` = \'BANNER_IMG\' AND cl.`value` = \'' . pSQL($old) . '\''
            );
            if ($named === 0) {
                @unlink($folder . $old);
            }
        }
    }

    /**
     * Empties the template cache of the banner through the module's own
     * method, protected in ps_banner, as its Save does.
     *
     * @return void
     */
    private static function clearCache(): void
    {
        $module = Module::getInstanceByName(SomcpToolGetBanner::MODULE);
        if (!$module instanceof Module) {
            return;
        }
        try {
            $method = new ReflectionMethod($module, '_clearCache');
            $method->setAccessible(true);
            $method->invoke($module, 'module:' . SomcpToolGetBanner::MODULE . '/' . SomcpToolGetBanner::MODULE . '.tpl');
        } catch (Throwable $e) {
            // The banner is saved; the storefront shows it once its cache expires.
        }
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
        SomcpLogger::log('banner_update_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

        return SomcpTool::text('The banner could not be changed: ' . $step . '. Read it with somcp_get_banner before calling again.', true);
    }

    /**
     * The banner as somcp_get_banner answers it, in one language.
     *
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>
     */
    private static function read(int $idShop, int $idLang): array
    {
        return ['language' => Tools::strtolower((string) Language::getIsoById($idLang))] + SomcpToolGetBanner::banner($idShop, $idLang);
    }
}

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
 * somcp_create_slide - adds a slide to the Image slider module
 * (ps_imageslider), what Add new then Save does on its configuration page:
 * the picture, the texts per language and Enabled, at the end of the list.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module rule, the slide object, the read and the cache are those of the
// read; the languages and the texts those of the other storefront tools.
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolCreateSlide
{
    /** @var array<int, string> The extension a picture is written under, by the type read in its bytes: the module's own list. */
    private const EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
    ];

    /** @var array<string, int> The longest text the module takes in each field. */
    private const LIMITS = [
        'title' => 255,
        'url' => 255,
        'legend' => 255,
        'description' => 4000,
    ];

    /** @var array<int, string> What somcp_list_slides works out, which an added slide is given by the shop. */
    private const COMPUTED = ['id_slide', 'position', 'url_used', 'image_width', 'image_height', 'shared'];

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
            'somcp_create_slide',
            Somcp::t('Add a home page slide'),
            'Adds a slide to the Image slider module (ps_imageslider), the home page carousel, as Add new then '
                . 'Save on its configuration page: Image by url or upload_ref (JPEG, PNG or GIF), Title, Target URL, '
                . 'Caption, Description per language, and Enabled (false by default), after the other slides. '
                . 'A picture per language: somcp_update_slide after. Show the merchant the picture and the texts and '
                . 'ask before calling. Not replayable: each call adds a slide.',
            [
                'type' => 'object',
                'properties' => [
                    'image' => SomcpUpload::schema('Merchant. The Image, one picture for every language written.', 'the slide picture', self::imageRule()),
                    'title' => $text('The Title, plain text of 255 characters at most,'),
                    'url' => $text('The Target URL, 255 characters at most,'),
                    'legend' => $text('The Caption, plain text of 255 characters at most,'),
                    'description' => $text('The Description, rich text of 4000 characters at most,'),
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'Enabled: true to show it on the home page. false when left out, as Add new shows it.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others get empty texts and no picture.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'The language plain texts are in, written alone when languages is left out.',
                    ],
                ] + self::computedProperties(),
                'required' => ['image'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as the other slide writes.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf'),
            files: ['image' => self::imageRule()]
        ))->onModule(SomcpNativeModules::PS_IMAGESLIDER)->reachesOutside();
    }

    /**
     * The worked-out fields of the read, described so a slide read can be
     * given and each of them refused by name.
     *
     * @return array<string, array<string, string>>
     */
    private static function computedProperties(): array
    {
        $properties = [];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_list_slides returns it: not taken here, the shop gives it.'];
        }

        return $properties;
    }

    /**
     * What the picture of a slide takes, said by its schema and checked when a file comes in.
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

        // The back office refuses to save a module's files in demo mode, as
        // somcp_update_banner.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where a slide cannot be added. Nothing was changed.', true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $fields = array_merge(array_keys(self::LIMITS), ['image', 'active', 'languages', 'language']);
        $errors = SomcpTool::unknownFields($arguments, array_merge($fields, self::COMPUTED));
        foreach (self::COMPUTED as $field) {
            if (array_key_exists($field, $arguments)) {
                $errors[] = $field . ': not taken when adding a slide - the shop gives it';
            }
        }
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListSlides::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListSlides::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        // A boolean only: a string such as "false" cast to bool is true, and
        // would show a slide the merchant wanted hidden.
        $active = false;
        if (array_key_exists('active', $arguments)) {
            if (!is_bool($arguments['active'])) {
                $errors[] = 'active: true or false';
            } else {
                $active = $arguments['active'];
            }
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('created', $errors);
        }
        $texts = self::plan($arguments, $languages, $moduleActive, $errors);

        $source = null;
        if (!array_key_exists('image', $arguments)) {
            $errors[] = 'image: required - a JPEG, PNG or GIF picture by url or upload_ref';
        } else {
            $source = SomcpUpload::argument($arguments, 'image', $errors, 'slide picture');
        }
        if ($errors !== [] || $source === null) {
            return SomcpTool::refused('created', $errors);
        }

        $file = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        if ($file === false) {
            return SomcpTool::refused('created', ['image: the shop has no room to receive it']);
        }
        $filled = $languages['filled'];
        try {
            // Fetched as the account behind the token: a file it deposited is
            // only found for the employee who deposited it.
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($source, $file, $texts, $filled, $active, $idShop, $idEmployee): array {
                $extension = '';
                $refusal = self::receiveImage($source, $file, $extension);
                if ($refusal !== '') {
                    return SomcpTool::refused('created', ['image: ' . $refusal]);
                }

                return self::write($file, $extension, $texts, $filled, $active, $idShop, $idEmployee);
            });
        } finally {
            @unlink($file);
        }
    }

    /**
     * The texts given, by field and language, each checked as the module's
     * Save checks it; every reason the call is refused goes to $errors.
     * Public: somcp_update_slide checks its texts by the same rule.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param bool $moduleActive
     * @param array<int, string> $errors
     * @param array<string, array<int, string>>|null $stored the texts of the slide changed, by field and
     *                                                       language; null when adding one
     *
     * @return array<string, array<int, string>>
     */
    public static function plan(array $arguments, array $languages, bool $moduleActive, array &$errors, ?array $stored = null): array
    {
        $plan = [];
        foreach (self::LIMITS as $field => $limit) {
            $texts = SomcpToolCreateProduct::texts($arguments, $field, $field, $languages, $errors);
            foreach ($texts ?? [] as $id => $text) {
                $path = $field . ' (' . $languages['filled'][$id] . ')';
                // What the slide already holds is no change: given back as
                // read, it is never refused nor rewritten by the purifier.
                if ($stored !== null && $text === ($stored[$field][$id] ?? null)) {
                    $plan[$field][$id] = $text;
                    continue;
                }
                if ($field === 'url') {
                    $text = trim($text);
                    if ($text !== '' && !Validate::isUrl($text)) {
                        $errors[] = $path . ': not an address the module takes';
                        continue;
                    }
                } elseif ($field === 'description') {
                    $text = SomcpToolCreateProduct::html($text, $path, $errors);
                } elseif (strip_tags($text) !== $text) {
                    // The storefront prints the title and the caption as text.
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

        // The installed module decides whether the Target URL of the default
        // language is required (3.1 does, 3.2 does not), read from its
        // definition rather than from a version number.
        $slide = $moduleActive ? SomcpToolListSlides::homeSlide(0) : null;
        if ($slide !== null) {
            $definition = ObjectModel::getDefinition($slide);
            $idDefault = (int) Configuration::get('PS_LANG_DEFAULT');
            // Adding, the field has to be there; changing, it may only not
            // be emptied, since a language not given keeps its address.
            $missing = $stored === null ? ($plan['url'][$idDefault] ?? '') === '' : ($plan['url'][$idDefault] ?? null) === '';
            if (!empty($definition['fields']['url']['required']) && $missing) {
                $errors[] = 'url (' . Tools::strtolower((string) Language::getIsoById($idDefault)) . '): required by this version of the module for the default language';
            }
        }

        return $plan;
    }

    /**
     * Writes the picture, then the slide, so a picture that cannot be kept
     * adds nothing, and answers with the slide as the read gives it.
     *
     * @param string $file the picture received and checked
     * @param string $extension
     * @param array<string, array<int, string>> $texts the texts given, by field and language
     * @param array<int, string> $filled the ISO codes of the languages written, by identifier
     * @param bool $active
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function write(string $file, string $extension, array $texts, array $filled, bool $active, int $idShop, int $idEmployee): array
    {
        $folder = self::folder();
        $name = self::storeImage($file, $extension);
        if ($name === '') {
            return self::failed('the image could not be saved', $idEmployee);
        }

        $slide = SomcpToolListSlides::homeSlide(0);
        $module = Module::getInstanceByName(SomcpToolListSlides::MODULE);
        $next = [$module, 'getNextPosition'];
        if ($slide === null || !is_callable($next)) {
            @unlink($folder . $name);

            return self::failed('the module could not be loaded', $idEmployee);
        }

        // Every language of the shop, inactive ones included, as the module's
        // Save fills them: those not written are left empty.
        $values = ['position' => (int) call_user_func($next), 'active' => (int) $active];
        foreach (array_keys(self::LIMITS) as $field) {
            $values[$field] = [];
        }
        $values['image'] = [];
        foreach (Language::getLanguages(false) as $language) {
            $id = (int) $language['id_lang'];
            foreach (array_keys(self::LIMITS) as $field) {
                $values[$field][$id] = (string) ($texts[$field][$id] ?? '');
            }
            $values['image'][$id] = isset($filled[$id]) ? $name : '';
        }
        // hydrate(): the fields are the module's, the core's type does not declare them.
        $slide->hydrate($values);

        $step = 'the module refused it';
        try {
            $valid = $slide->validateFieldsLang(false, true);
            if ($valid !== true) {
                $step = is_string($valid) ? $valid : $step;
                $done = false;
            } else {
                $done = (bool) $slide->add();
            }
        } catch (Throwable $e) {
            $done = false;
        }
        if (!$done || (int) $slide->id <= 0) {
            @unlink($folder . $name);

            return self::failed($step, $idEmployee);
        }

        SomcpToolListSlides::clearCache();
        $idSlide = (int) $slide->id;
        SomcpLogger::log('slide_added', SomcpLogger::OUTCOME_SUCCESS, 'slide ' . $idSlide . ' (' . implode(', ', $filled) . ')', '', $idEmployee);

        $answer = [
            'created' => true,
            'id_slide' => $idSlide,
            'slide' => SomcpToolListSlides::slide($idSlide, $idShop, (int) array_key_first($filled)),
        ];
        if (!$active) {
            $answer['next'] = 'Show it on the home page with somcp_set_slide_active.';
        }

        return SomcpTool::json($answer);
    }

    /**
     * Receives the picture of a slide and checks it as the module takes it.
     * Public: somcp_update_slide receives its picture the same way.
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
            return 'a JPEG, PNG or GIF picture - the Image slider does not take '
                . ($type > 0 ? (string) image_type_to_extension($type, false) : 'this file');
        }
        $extension = self::EXTENSIONS[$type];

        return '';
    }

    /**
     * Writes a picture received into the module's folder, re-encoded as the
     * module does. Public: somcp_update_slide writes its picture the same way.
     *
     * @param string $file
     * @param string $extension
     *
     * @return string the name written, empty when it could not be
     */
    public static function storeImage(string $file, string $extension): string
    {
        $folder = self::folder();
        // Named by the tool, never from a name the call or a deposit gives,
        // and never holding "sample", so the module's delete removes it with
        // the slide. The random part keeps one file per slide: the module
        // deletes a slide's files without asking whether another uses them.
        $name = sha1((string) sha1_file($file) . bin2hex(random_bytes(8))) . '.' . $extension;
        try {
            $written = (bool) ImageManager::resize($file, $folder . $name, null, null, $extension);
        } catch (Throwable $e) {
            $written = false;
        }
        if (!$written || !is_file($folder . $name)) {
            @unlink($folder . $name);

            return '';
        }

        return $name;
    }

    /**
     * The folder the module keeps the pictures of its slides in.
     *
     * @return string
     */
    public static function folder(): string
    {
        return _PS_MODULE_DIR_ . SomcpToolListSlides::MODULE . '/images/';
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
        SomcpLogger::log('slide_add_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

        return SomcpTool::text('The slide could not be added: ' . $step . '. Read the slides with somcp_list_slides before calling again.', true);
    }
}

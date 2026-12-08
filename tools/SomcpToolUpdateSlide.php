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
 * somcp_update_slide - changes a slide of the Image slider module
 * (ps_imageslider), what Edit then Save does on a row of its Slides list:
 * the picture and the texts, per language. Enabled has its own tool, as the
 * list has its own button.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The checks of every field and the writing of the picture are those of
// somcp_create_slide; the slide lookup, its object and the cache those of the
// read.
require_once __DIR__ . '/SomcpToolCreateSlide.php';
require_once __DIR__ . '/SomcpToolListSlides.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolUpdateSlide
{
    /** @var array<int, string> The texts of a slide, per language. */
    private const TEXTS = ['title', 'url', 'legend', 'description'];

    /** @var array<int, string> What somcp_list_slides works out: accepted when given back unchanged. */
    private const COMPUTED = ['position', 'url_used', 'image_width', 'image_height', 'shared'];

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
            $computed[$field] = ['description' => 'As somcp_list_slides returns it, accepted unchanged only.'];
        }

        return (new SomcpTool(
            'somcp_update_slide',
            Somcp::t('Change a home page slide'),
            'Changes one slide of the Image slider module (ps_imageslider), the home page carousel, as Edit then '
                . 'Save on its Slides list: Image by url or upload_ref (JPEG, PNG or GIF), Title, Target URL, Caption '
                . 'and Description, per language; what is not given keeps its value. id_slide comes from '
                . 'somcp_list_slides, whose slide can be given back. Enabled: somcp_set_slide_active. Show the '
                . 'merchant what changes and ask before calling. Replayable: the same values again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'id_slide' => [
                        'type' => 'integer',
                        'description' => 'The slide, the id_slide of somcp_list_slides.',
                    ],
                    'image' => SomcpUpload::schema('Merchant. The Image, for every language written.', 'the slide picture'),
                    'title' => $text('The Title, plain text of 255 characters at most,'),
                    'url' => $text('The Target URL, 255 characters at most,'),
                    'legend' => $text('The Caption, plain text of 255 characters at most,'),
                    'description' => $text('The Description, rich text of 4000 characters at most,'),
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others keep their values.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'The language plain texts are in, written alone when languages is left out.',
                    ],
                ] + $computed,
                'required' => ['id_slide'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as the other slide writes.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf'),
            files: ['image' => SomcpUpload::rule(['jpg', 'jpeg', 'png', 'gif'], SomcpUpload::IMAGE_MAX_BYTES)]
        ))->onModule(SomcpNativeModules::PS_IMAGESLIDER)->reachesOutside();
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
        // somcp_create_slide.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where a slide cannot be changed. Nothing was changed.', true);
        }

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields(
            $arguments,
            array_merge(['id_slide', 'image', 'languages', 'language', 'active'], self::TEXTS, self::COMPUTED)
        );
        $moduleActive = SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolListSlides::MODULE);
        if (!$moduleActive) {
            $errors[] = SomcpToolListSlides::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }

        // The slide as the read gives it, in the language a read given back
        // was made in (the shop default when none is given).
        $read = null;
        $idSlide = 0;
        if (!array_key_exists('id_slide', $arguments)) {
            $errors[] = 'id_slide: required - find it with somcp_list_slides';
        } else {
            $idSlide = SomcpTool::id($arguments, 'id_slide');
            $readIn = SomcpTool::readLanguage(
                array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
                $idShop
            );
            if ($idSlide === 0) {
                $errors[] = SomcpTool::notAnIdentifier('id_slide');
            } elseif ($moduleActive && $readIn !== null) {
                $read = SomcpToolListSlides::slide($idSlide, $idShop, $readIn[0]);
                if ($read === null) {
                    $errors[] = SomcpTool::notFound('id_slide', 'slide', $idSlide, 'somcp_list_slides');
                }
            }
        }
        if ($read !== null) {
            if (array_key_exists('active', $arguments) && $arguments['active'] !== $read['active']) {
                $errors[] = 'active: not changed by this tool - use somcp_set_slide_active';
            }
            foreach (self::COMPUTED as $field) {
                if (array_key_exists($field, $arguments) && $arguments[$field] !== $read[$field]) {
                    $errors[] = $field . ': not changed by this tool';
                }
            }
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        $object = $read !== null ? SomcpToolListSlides::homeSlide($idSlide) : null;
        if ($languages === null || $read === null || $object === null) {
            if ($read !== null && $object === null) {
                $errors[] = SomcpTool::notFound('id_slide', 'slide', $idSlide, 'somcp_list_slides');
            }

            return SomcpTool::refused('changed', $errors);
        }

        $stored = self::stored($object);
        $texts = SomcpToolCreateSlide::plan($arguments, $languages, $moduleActive, $errors, $stored);

        // The picture given back as read, or none where none is stored, is no
        // change in any of the languages written.
        $source = null;
        if (array_key_exists('image', $arguments)) {
            $same = true;
            foreach (array_keys($languages['filled']) as $id) {
                $same = $same && SomcpUpload::same($arguments['image'], 'slide_image', $idSlide . '-' . $id);
            }
            if (!$same) {
                $source = SomcpUpload::argument($arguments, 'image', $errors, 'slide picture');
            }
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        $filled = $languages['filled'];
        $shared = (bool) $read['shared'];
        if ($source === null) {
            return self::write($idSlide, null, '', $texts, $stored, $filled, $shared, $idShop, $idEmployee);
        }

        $file = tempnam(_PS_TMP_IMG_DIR_, 'somcp');
        if ($file === false) {
            return SomcpTool::refused('changed', ['image: the shop has no room to receive it']);
        }
        try {
            // Fetched as the account behind the token: a file it deposited is
            // only found for the employee who deposited it.
            return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($idSlide, $source, $file, $texts, $stored, $filled, $shared, $idShop, $idEmployee): array {
                $extension = '';
                $refusal = SomcpToolCreateSlide::receiveImage($source, $file, $extension);
                if ($refusal !== '') {
                    return SomcpTool::refused('changed', ['image: ' . $refusal]);
                }

                return self::write($idSlide, $file, $extension, $texts, $stored, $filled, $shared, $idShop, $idEmployee);
            });
        } finally {
            @unlink($file);
        }
    }

    /**
     * The texts and pictures the slide holds, by field and language.
     *
     * @param ObjectModel $object
     *
     * @return array<string, array<int, string>>
     */
    private static function stored(ObjectModel $object): array
    {
        $stored = [];
        foreach (array_merge(self::TEXTS, ['image']) as $field) {
            $values = $object->{$field} ?? [];
            foreach (is_array($values) ? $values : [] as $id => $value) {
                $stored[$field][(int) $id] = (string) $value;
            }
        }

        return $stored;
    }

    /**
     * Writes what differs from what is stored, the picture first so a file
     * that cannot be kept changes nothing, and answers with the slide after.
     *
     * @param int $idSlide
     * @param string|null $file the picture received and checked, null when none is written
     * @param string $extension
     * @param array<string, array<int, string>> $texts the texts given, by field and language
     * @param array<string, array<int, string>> $stored what the slide holds, by field and language
     * @param array<int, string> $filled the ISO codes of the languages written, by identifier
     * @param bool $shared another shop shows the slide too
     * @param int $idShop
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function write(int $idSlide, ?string $file, string $extension, array $texts, array $stored, array $filled, bool $shared, int $idShop, int $idEmployee): array
    {
        $changes = [];
        $values = [];
        foreach (self::TEXTS as $field) {
            foreach ($texts[$field] ?? [] as $id => $text) {
                $old = $stored[$field][$id] ?? '';
                if ($old !== $text) {
                    $values[$field][$id] = $text;
                    $changes[] = ['field' => $field, 'language' => $filled[$id], 'old' => $old, 'new' => $text];
                }
            }
        }
        $name = '';
        if ($file !== null) {
            $name = SomcpToolCreateSlide::storeImage($file, $extension);
            if ($name === '') {
                return self::failed('the image could not be saved', $idEmployee);
            }
            foreach ($filled as $id => $iso) {
                $values['image'][$id] = $name;
                $changes[] = ['field' => 'image', 'language' => $iso, 'old' => $stored['image'][$id] ?? '', 'new' => $name];
            }
        }

        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The slide already holds every value given. Nothing was written.',
                'slide' => SomcpToolListSlides::slide($idSlide, $idShop, (int) array_key_first($filled)),
            ]);
        }

        $done = false;
        $step = 'the slide could not be loaded';
        $object = SomcpToolListSlides::homeSlide($idSlide);
        if ($object !== null) {
            // Every language as loaded, the ones written replaced, so a
            // language or a field left out keeps what it holds.
            $data = [];
            foreach ($values as $field => $byLang) {
                $data[$field] = array_replace($stored[$field] ?? [], $byLang);
            }
            // hydrate(): the fields are the module's, the core's type does not declare them.
            $object->hydrate($data);
            $step = 'the module refused it';
            try {
                $valid = $object->validateFieldsLang(false, true);
                if ($valid !== true) {
                    $step = is_string($valid) ? $valid : $step;
                } else {
                    $done = (bool) $object->update();
                }
            } catch (Throwable $e) {
                $done = false;
            }
        }
        if (!$done) {
            if ($name !== '') {
                @unlink(SomcpToolCreateSlide::folder() . $name);
            }

            return self::failed($step, $idEmployee);
        }

        if ($name !== '') {
            self::dropOld(array_unique(array_intersect_key($stored['image'] ?? [], $filled)));
        }
        SomcpToolListSlides::clearCache();
        SomcpLogger::log(
            'slide_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'slide ' . $idSlide . ': ' . implode(', ', array_map(static function (array $change): string {
                return $change['field'] . ' (' . $change['language'] . ')';
            }, $changes)),
            '',
            $idEmployee
        );

        $answer = [
            'changed' => true,
            'changes' => $changes,
            'slide' => SomcpToolListSlides::slide($idSlide, $idShop, (int) array_key_first($filled)),
        ];
        // The texts and pictures are one object for every shop that shows
        // the slide, as in the back office.
        if ($shared) {
            $answer['warning'] = 'This slide is shown by another shop too: the change shows there as well.';
        }

        return SomcpTool::json($answer);
    }

    /**
     * Removes the pictures no slide names any more. The module's Save leaves
     * them on the disk; the rule is that of its delete: never a demo file.
     *
     * @param array<int, string> $names the files the languages written named before
     *
     * @return void
     */
    private static function dropOld(array $names): void
    {
        $folder = SomcpToolCreateSlide::folder();
        foreach ($names as $old) {
            $old = basename($old);
            if ($old === '' || $old === '.' || $old === '..' || strpos($old, 'sample') !== false || !is_file($folder . $old)) {
                continue;
            }
            $named = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'homeslider_slides_lang` WHERE `image` = \'' . pSQL($old) . '\''
            );
            if ($named === 0) {
                @unlink($folder . $old);
            }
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
        SomcpLogger::log('slide_update_failed', SomcpLogger::OUTCOME_FAILURE, $step, '', $idEmployee);

        return SomcpTool::text('The slide could not be changed: ' . $step . '. Read it with somcp_list_slides before calling again.', true);
    }
}

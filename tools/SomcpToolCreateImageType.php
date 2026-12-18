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
 * somcp_create_image_type - one image size of Design > Image Settings, as Add
 * new image type then Save: a name, a width, a height and the pictures it is
 * made for.
 *
 * A theme that draws a picture in a size of its own needs the shop to make it.
 * The fields follow the rules of somcp_update_theme_image_type, so a size read
 * in the configuration of a theme can be given here as it is, and the answer
 * is the size read back as a row of somcp_list_image_types.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rules of the fields and the row of one size are theirs.
require_once __DIR__ . '/SomcpToolListImageTypes.php';
require_once __DIR__ . '/SomcpToolUpdateThemeImageType.php';

class SomcpToolCreateImageType
{
    /** @var array<int, string> the fields of a size, as the list answers them */
    public const FIELDS = ['name', 'width', 'height', 'scope', 'image_fitment'];

    /** @var array<int, string> what a row of the list holds that the shop works out */
    public const COMPUTED = ['id_image_type', 'theme', 'in_theme'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_create_image_type',
            Somcp::t('Create an image size'),
            'Adds one image size to the shop, as Design > Image Settings > Add new image type then Save: name, width, '
                . 'height and the pictures it is made for. Read somcp_list_image_types first: a name already there is '
                . 'refused. The name is the one the theme asks for, never invented. The pictures already on the shop '
                . 'have the new size only once the merchant clicks Regenerate thumbnails on that page. For the sizes '
                . 'a child theme brings when it is enabled, use somcp_update_theme_image_type.',
            self::inputSchema(),
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Adding a size is what its page asks for in Team, Permissions;
            // editing one is a different right.
            SomcpTool::acts(SomcpPermission::ADD, 'AdminImages')
        );
    }

    /**
     * The fields of a size. Public so a change of one takes them described
     * the same way.
     *
     * @return array<string, mixed>
     */
    public static function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'Merchant. Name for the image type, as the theme asks for it (e.g. '
                        . 'small_custom): letters, digits, spaces, - and _, 64 at most.',
                ],
                'width' => [
                    'type' => 'integer',
                    'description' => 'Merchant. Width in pixels, 1 to 9999.',
                ],
                'height' => [
                    'type' => 'integer',
                    'description' => 'Merchant. Height in pixels, 1 to 9999.',
                ],
                'scope' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'enum' => SomcpToolUpdateThemeImageType::SCOPES],
                    'description' => 'Merchant. The pictures the size is made for, each once; manufacturers are '
                        . 'the brands.',
                ],
                'image_fitment' => [
                    'type' => ['string', 'null'],
                    'enum' => array_merge(SomcpToolUpdateThemeImageType::FITMENTS, [null]),
                    'description' => 'Image fitment, PrestaShop 9.2 and later only: fit (fill the rest with empty '
                        . 'space, the default), crop or bound (keep the ratio).',
                ],
            ],
            'required' => ['name', 'width', 'height', 'scope'],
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        $errors = SomcpTool::unknownFields($arguments, self::FIELDS, self::COMPUTED);
        $fields = self::fields($arguments, true, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('created', $errors);
        }

        // Image fitment left out is fit, the value the object starts with.
        $type = new ImageType();
        self::fill($type, $fields);
        try {
            $done = $type->add();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }
        if (!$done) {
            SomcpLogger::log('image_type_create_failed', SomcpLogger::OUTCOME_FAILURE, Tools::substr($failure, 0, 500), '', $idEmployee);

            return SomcpTool::text(
                'The image size could not be created: ' . $failure . '. Read somcp_list_image_types before calling again.',
                true
            );
        }

        $idImageType = (int) $type->id;
        SomcpLogger::log('image_type_created', SomcpLogger::OUTCOME_SUCCESS, 'image type ' . $idImageType, '', $idEmployee);

        // Read back rather than echoed from the arguments: what the assistant
        // shows the merchant is what the shop stored.
        $size = SomcpToolListImageTypes::size($idImageType);
        $warnings = ['The pictures already on the shop do not have this size yet: use Regenerate thumbnails on '
            . 'Design > Image Settings.'];
        if (SomcpToolUpdateThemeImageType::replacesShopSizes() && !($size['in_theme'] ?? false)) {
            $warnings[] = 'Enabling a theme takes out a size it does not declare: add it to a child theme with '
                . 'somcp_update_theme_image_type to keep it.';
        }
        if (self::sharedByShops()) {
            $warnings[] = 'The sizes are shared by every shop.';
        }

        return SomcpTool::json(SomcpTool::created('id_image_type', $idImageType, [
            'image_type' => $size,
            'warning' => implode(' ', $warnings),
        ]));
    }

    /**
     * The fields given in a call, checked, every mistake in $errors. A field
     * left out, or null, is absent from the answer.
     *
     * Public so a change of a size takes its fields the same way.
     *
     * @param array<string, mixed> $arguments
     * @param bool $required whether the four fields of a new size have to be given
     * @param array<int, string> $errors
     * @param int $idImageType the size being changed, whose own name is not taken
     *
     * @return array{name?: string, width?: int, height?: int, scope?: array<int, string>, image_fitment?: string}
     */
    public static function fields(array $arguments, bool $required, array &$errors, int $idImageType = 0): array
    {
        $fields = [];
        $name = $arguments['name'] ?? null;
        if ($name === null) {
            if ($required) {
                $errors[] = 'name: required - ' . SomcpToolUpdateThemeImageType::NAMED;
            }
        } elseif (!SomcpToolUpdateThemeImageType::validName($name)) {
            $errors[] = 'name: ' . SomcpToolUpdateThemeImageType::NAMED;
        } else {
            // Compared by the database, which holds two names that differ by
            // their case as the same.
            $taken = (int) Db::getInstance()->getValue(
                'SELECT `id_image_type` FROM `' . _DB_PREFIX_ . 'image_type` WHERE `name` = \'' . pSQL($name) . '\''
                . ' AND `id_image_type` <> ' . (int) $idImageType . ' ORDER BY `id_image_type` ASC'
            );
            if ($taken > 0) {
                $errors[] = 'name: the shop already has the size ' . $name . ' (id_image_type ' . $taken
                    . ') - ' . ($required ? 'change it with somcp_update_image_type' : 'read it with somcp_list_image_types');
            } else {
                $fields['name'] = $name;
            }
        }

        foreach (['width', 'height'] as $side) {
            if (($arguments[$side] ?? null) === null) {
                if ($required) {
                    $errors[] = $side . ': required - ' . SomcpToolUpdateThemeImageType::PIXELS;
                }
                continue;
            }
            $pixels = SomcpToolUpdateThemeImageType::pixels($arguments[$side]);
            if ($pixels === null) {
                $errors[] = $side . ': ' . SomcpToolUpdateThemeImageType::PIXELS;
            } else {
                $fields[$side] = $pixels;
            }
        }

        if (($arguments['scope'] ?? null) !== null) {
            $scope = SomcpToolUpdateThemeImageType::scope($arguments['scope'], $errors);
            if ($scope !== null) {
                $fields['scope'] = $scope;
            }
        } elseif ($required) {
            $errors[] = 'scope: required - among ' . implode(', ', SomcpToolUpdateThemeImageType::SCOPES);
        }

        $fitment = $arguments['image_fitment'] ?? null;
        if ($fitment !== null) {
            if (!property_exists('ImageType', 'image_fitment')) {
                $errors[] = SomcpTool::notOnThisVersion('image_fitment', 'Image fitment on Design > Image Settings');
            } elseif (!in_array($fitment, SomcpToolUpdateThemeImageType::FITMENTS, true)) {
                $errors[] = SomcpTool::oneOf('image_fitment', SomcpToolUpdateThemeImageType::FITMENTS);
            } else {
                $fields['image_fitment'] = $fitment;
            }
        }

        return $fields;
    }

    /**
     * Whether a size written here shows in other shops too: the table has no
     * shop. Public so a change of a size says it the same way.
     *
     * @return bool
     */
    public static function sharedByShops(): bool
    {
        return Shop::isFeatureActive() && count(Shop::getShops(false, null, true)) > 1;
    }

    /**
     * Puts the fields of fields() on an image type; one left out keeps the
     * value the object has.
     *
     * @param ImageType $type
     * @param array{name?: string, width?: int, height?: int, scope?: array<int, string>, image_fitment?: string} $fields
     *
     * @return void
     */
    public static function fill(ImageType $type, array $fields): void
    {
        if (isset($fields['scope'])) {
            foreach (SomcpToolUpdateThemeImageType::SCOPES as $kind) {
                $type->{$kind} = in_array($kind, $fields['scope'], true);
            }
        }
        // hydrate() rather than property by property: Image fitment is one
        // only where fields() let it through.
        $type->hydrate(array_diff_key($fields, ['scope' => true]));
    }
}

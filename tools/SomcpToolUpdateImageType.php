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
 * somcp_update_image_type - one image size of Design > Image Settings, as Edit
 * then Save: its name, its width, its height and the pictures it is made for.
 * Only what is given changes.
 *
 * The fields are checked and written by somcp_create_image_type, called, never
 * copied, and the answer is the size read back as a row of
 * somcp_list_image_types. What the form leaves unsaid is answered: the files
 * of the pictures carry the name of their size, so a new name or new
 * dimensions reach the pictures already made only once they are regenerated.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rules of the fields and the row of one size are theirs.
require_once __DIR__ . '/SomcpToolCreateImageType.php';
require_once __DIR__ . '/SomcpToolListImageTypes.php';
require_once __DIR__ . '/SomcpToolUpdateThemeImageType.php';

class SomcpToolUpdateImageType
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_image_type',
            Somcp::t('Change an image size'),
            'Changes one image size of the shop, as Design > Image Settings > Edit then Save: only what is given. Read '
                . 'somcp_list_image_types first; a size that is in_theme keeps its name, the theme draws it by that '
                . 'name. Show the merchant the old and the new dimensions and ask before calling. The pictures '
                . 'already made change only once the merchant clicks Regenerate thumbnails on that page. Replayable. '
                . 'For the sizes a child theme brings when it is enabled, use somcp_update_theme_image_type.',
            self::inputSchema(),
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Editing a size is what its page asks for in Team, Permissions;
            // adding one is a different right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminImages')
        );
    }

    /**
     * The fields of the creation, none required, with the size to change.
     *
     * @return array<string, mixed>
     */
    private static function inputSchema(): array
    {
        $schema = SomcpToolCreateImageType::inputSchema();
        $schema['properties'] = [
            'id_image_type' => [
                'type' => 'integer',
                'description' => 'The size to change, from somcp_list_image_types.',
            ],
        ] + $schema['properties'];
        // Left out is kept here, where a creation starts with fit.
        $schema['properties']['image_fitment']['description'] = 'Image fitment, PrestaShop 9.2 and later only: fit '
            . '(fill the rest with empty space), crop or bound (keep the ratio).';
        $schema['required'] = ['id_image_type'];
        // theme and in_theme of a row given back: taken when unchanged, which
        // handle() checks, so the schema does not stop them first.
        $schema['properties']['theme'] = [
            'type' => ['string', 'null'],
            'description' => 'Only as somcp_list_image_types answers it, unchanged.',
        ];
        $schema['properties']['in_theme'] = [
            'type' => 'boolean',
            'description' => 'Only as somcp_list_image_types answers it, unchanged.',
        ];

        return $schema;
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

        $errors = [];
        $idImageType = SomcpTool::id($arguments, 'id_image_type');
        $before = $idImageType > 0 ? SomcpToolListImageTypes::size($idImageType) : null;
        if ($idImageType === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_image_type');
        } elseif ($before === null) {
            $errors[] = SomcpTool::notFound('id_image_type', 'image size', $idImageType, 'somcp_list_image_types');
        }

        // What the shop works out is taken when it says what the list said,
        // so a row is given back whole, and refused when it would change.
        $asRead = $arguments;
        foreach (['theme', 'in_theme'] as $field) {
            if ($before !== null && array_key_exists($field, $asRead) && $asRead[$field] === $before[$field]) {
                unset($asRead[$field]);
            }
        }
        array_push($errors, ...SomcpTool::unknownFields(
            $asRead,
            array_merge(['id_image_type'], SomcpToolCreateImageType::FIELDS),
            SomcpToolCreateImageType::COMPUTED
        ));

        $given = array_filter(
            array_intersect_key($arguments, array_flip(SomcpToolCreateImageType::FIELDS)),
            static function ($value): bool {
                return $value !== null;
            }
        );
        if ($given === []) {
            $errors[] = 'give at least one of ' . implode(', ', SomcpToolCreateImageType::FIELDS);
        }
        // Its own name is no change, and is not looked for: a shop that keeps
        // its sizes by theme holds one name once per theme.
        if ($before !== null && ($given['name'] ?? null) === $before['name']) {
            unset($given['name']);
        }
        $fields = SomcpToolCreateImageType::fields($given, false, $errors, $idImageType);
        if ($errors !== [] || $before === null) {
            return SomcpTool::refused('changed', $errors);
        }

        if (isset($fields['scope'])) {
            // In the order the list answers them: the order given means nothing.
            $fields['scope'] = array_values(array_intersect(SomcpToolUpdateThemeImageType::SCOPES, $fields['scope']));
        }
        $changes = [];
        foreach ($fields as $field => $value) {
            if ($value !== $before[$field]) {
                $changes[] = ['field' => $field, 'old' => $before[$field], 'new' => $value];
            }
        }
        if ($changes === []) {
            return SomcpTool::json([
                'changed' => false,
                'id_image_type' => $idImageType,
                'reason' => 'The image size already holds every value given. Nothing was written.',
                'image_type' => $before,
            ]);
        }

        $type = new ImageType($idImageType);
        SomcpToolCreateImageType::fill($type, $fields);
        try {
            $done = $type->update();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }
        if (!$done) {
            SomcpLogger::log('image_type_update_failed', SomcpLogger::OUTCOME_FAILURE, Tools::substr($failure, 0, 500), '', $idEmployee);

            return SomcpTool::text(
                'The image size could not be changed: ' . $failure . '. Read it with somcp_list_image_types before calling again.',
                true
            );
        }
        SomcpLogger::log('image_type_updated', SomcpLogger::OUTCOME_SUCCESS, 'image type ' . $idImageType, '', $idEmployee);

        $answer = [
            'changed' => true,
            'id_image_type' => $idImageType,
            'changes' => $changes,
            // Read back rather than echoed from the arguments.
            'image_type' => SomcpToolListImageTypes::size($idImageType),
        ];
        $warnings = self::warnings($before, array_column($changes, 'new', 'field'));
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * What the merchant has to know of a change the form says nothing about.
     *
     * @param array<string, mixed> $before the row of the size before the change
     * @param array<string, mixed> $new the new values, by field changed
     *
     * @return array<int, string>
     */
    private static function warnings(array $before, array $new): array
    {
        $warnings = [];
        if (isset($new['name'])) {
            $warnings[] = 'The pictures already made keep the old name: use Regenerate thumbnails on Design > Image Settings.';
            if ($before['in_theme']) {
                $warnings[] = 'The theme of this shop draws the size ' . $before['name']
                    . ': its pictures are missing until the name is put back.';
            }
        }
        $scope = $new['scope'] ?? $before['scope'];
        if (isset($new['width']) || isset($new['height']) || isset($new['image_fitment'])
            || array_diff($scope, $before['scope']) !== []) {
            $warnings[] = 'The pictures already on the shop keep their size until Regenerate thumbnails on Design > Image Settings.';
        }
        $removed = array_diff($before['scope'], $scope);
        if ($before['in_theme'] && $removed !== []) {
            $warnings[] = 'The theme of this shop may draw it for ' . implode(', ', $removed) . '.';
        }
        if (SomcpToolUpdateThemeImageType::replacesShopSizes()) {
            $warnings[] = 'Enabling a theme puts its own sizes back.';
        }
        if (SomcpToolCreateImageType::sharedByShops()) {
            $warnings[] = 'The sizes are shared by every shop.';
        }

        return $warnings;
    }
}

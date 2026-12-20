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
 * somcp_delete_image_type - one image size of Design > Image Settings, as
 * Delete of its row.
 *
 * Both versions end in ObjectModel::delete(): the row goes and the pictures
 * already made stay on the disk. PrestaShop 9 offers a switch to take them
 * out, off by default, and the tool does what both pages do by default. The
 * page only warns in general; here the answer says whether the theme of the
 * shop draws that very size, and gives the row it takes to make it again.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// row of one size and the word on the other shops are theirs.
require_once __DIR__ . '/SomcpToolCreateImageType.php';
require_once __DIR__ . '/SomcpToolListImageTypes.php';

class SomcpToolDeleteImageType
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_image_type',
            Somcp::t('Delete an image size'),
            'Deletes one image size of the shop, as Delete of its row on Design > Image Settings. Read '
                . 'somcp_list_image_types first and have the merchant confirm the name; never one that is in_theme '
                . 'unless he asks for it knowing its pictures go missing on the storefront. The pictures already '
                . 'made stay on the server. Answers the size as it was, for somcp_create_image_type to make it '
                . 'again. Not replayable. For the sizes a child theme brings, use somcp_update_theme_image_type '
                . 'with remove.',
            [
                'type' => 'object',
                'properties' => [
                    'id_image_type' => [
                        'type' => 'integer',
                        'description' => 'The size to delete, from somcp_list_image_types.',
                    ],
                ],
                'required' => ['id_image_type'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminImages')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        $errors = SomcpTool::unknownFields($arguments, ['id_image_type']);
        $idImageType = SomcpTool::id($arguments, 'id_image_type');
        // Read before it goes: the answer is what it takes to make it again.
        $before = $idImageType > 0 ? SomcpToolListImageTypes::size($idImageType) : null;
        if (($arguments['id_image_type'] ?? null) === null) {
            $errors[] = 'id_image_type: required - find it with somcp_list_image_types';
        } elseif ($idImageType === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_image_type');
        } elseif ($before === null) {
            $errors[] = SomcpTool::notFound('id_image_type', 'image size', $idImageType, 'somcp_list_image_types');
        }
        if ($errors !== [] || $before === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        $type = new ImageType($idImageType);
        try {
            $done = Validate::isLoadedObject($type) && (bool) $type->delete();
            $failure = $done ? '' : 'PrestaShop refused to delete it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        }
        if (!$done) {
            SomcpLogger::log('image_type_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'image type ' . $idImageType . ': '
                . Tools::substr($failure, 0, 500), '', $idEmployee);

            return SomcpTool::text(
                'The image size could not be deleted: ' . $failure . '. Read it with somcp_list_image_types before '
                    . 'calling again.',
                true
            );
        }
        SomcpLogger::log('image_type_deleted', SomcpLogger::OUTCOME_SUCCESS, 'image type ' . $idImageType, '', $idEmployee);

        return SomcpTool::json([
            'deleted' => true,
            'id_image_type' => $idImageType,
            'image_type' => $before,
            'warning' => implode(' ', self::warnings($before)),
        ]);
    }

    /**
     * What the merchant has to know of the size that went.
     *
     * Public so the shop tests check the sentence on the theme without
     * deleting a size the theme draws.
     *
     * @param array<string, mixed> $before the row of the size before it went
     *
     * @return array<int, string>
     */
    public static function warnings(array $before): array
    {
        $warnings = [];
        if ($before['in_theme']) {
            $warnings[] = 'The theme of this shop draws this size: its pictures are missing on the storefront until '
                . 'somcp_create_image_type makes it again.';
        }
        if ($before['theme'] !== null) {
            $warnings[] = 'Made again, it is for every theme.';
        }
        $warnings[] = 'The pictures already made in this size stay on the server.';
        if (SomcpToolCreateImageType::sharedByShops()) {
            $warnings[] = 'The sizes are shared by every shop.';
        }

        return $warnings;
    }
}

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

namespace Novalo\Somcp\PsMcpServer;

use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpSchema;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpToolAnnotations;

if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * The access tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class Access extends Tools
{
    #[PsMcpTool(
        name: 'somcp_download_file',
        title: 'Get a file from the shop',
        description: 'Gives the file behind a download_ref - a document, photo, logo or attachment another tool found - attached to this answer (an image as an image): read it or show it, never a link instead. Only a file too large to attach comes as an address to fetch yourself (GET, 15 minutes) and a back office page for the merchant. The reference is made for this account and expires after 15 minutes; ask the tool that gave it again after that.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'access']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'download_ref' => [
                'type' => 'string',
                'description' => 'The download_ref exactly as the other tool gave it.',
            ],
        ],
        'required' => [
            'download_ref',
        ],
        'additionalProperties' => false,
    ])]
    public function downloadFile($download_ref = null): string
    {
        return $this->call('somcp_download_file', [
            'download_ref' => $download_ref,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_ping',
        title: 'Test the connection',
        description: 'Tests that the connection to this PrestaShop shop works, and reports what it reached: which shop answered, the PrestaShop version, the languages, currency and time zone its values are expressed in, and the employee account the connection acts under. On a multistore installation it also names the shops this connection cannot reach. Reads only, changes nothing.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'access']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function ping(): string
    {
        return $this->call('somcp_ping', []);
    }

    #[PsMcpTool(
        name: 'somcp_upload_file',
        title: 'Put a file on the shop',
        description: 'Puts a file on the shop for another tool and answers with its upload_ref, used once. Name the tool (for) and its field, or give the upload_ref of a deposit a tool asked you to fill; the shop applies its formats and size. Bring the file in the call: file (one the person attached, as your client passes it), data (its bytes as a data URI, its name in name) or url (a public address). Each call adds a file, never replaces one. Without a file, the answer says how to send it. Then pass upload_ref to the tool. A file attached in this module\'s back office chat already has one.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: false, openWorldHint: true),
        meta: ['category' => 'access']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'for' => [
                'type' => 'string',
                'description' => 'The tool the file is for, e.g. somcp_create_product. Its file fields are named in the refusal when the field is wrong.',
            ],
            'field' => [
                'type' => 'string',
                'description' => 'Its argument that takes the file, e.g. images or virtual_file.file; may be left out when the tool has only one.',
            ],
            'upload_ref' => [
                'type' => 'string',
                'description' => 'Instead of for: the upload_ref of a deposit a tool opened and asked you to fill, with the file in file, data or url; alone, for the merchant\'s page when you cannot.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'With data only: the file\'s name, e.g. delivery-proof.pdf. A data URI carries none, and the file would be named file.',
            ],
            'url' => [
                'type' => 'string',
                'description' => 'Public https address of the file (no redirect), downloaded by the shop now.',
            ],
            'data' => [
                'type' => 'string',
                'format' => 'uri',
                'description' => 'The exact bytes of a file you hold, as data:<media type>;base64,<content>, never a file you write yourself; small files only. Check the size the answer gives.',
                'x-mcp-file' => new \stdClass(),
            ],
            'file' => [
                'type' => 'object',
                'description' => 'A file the person attached in your conversation, as your client passes it.',
                'properties' => [
                    'download_url' => [
                        'type' => 'string',
                        'description' => 'Where the shop downloads the file.',
                    ],
                    'file_id' => [
                        'type' => 'string',
                        'description' => 'The identifier of the file in your client.',
                    ],
                    'mime_type' => [
                        'type' => 'string',
                        'description' => 'Its media type.',
                    ],
                    'file_name' => [
                        'type' => 'string',
                        'description' => 'Its name, with its extension.',
                    ],
                ],
                'required' => [
                    'download_url',
                    'file_id',
                ],
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function uploadFile($for = null, $field = null, $upload_ref = null, $name = null, $url = null, $data = null, $file = null): string
    {
        return $this->call('somcp_upload_file', [
            'for' => $for,
            'field' => $field,
            'upload_ref' => $upload_ref,
            'name' => $name,
            'url' => $url,
            'data' => $data,
            'file' => $file,
        ]);
    }
}

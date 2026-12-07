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
 * The tools of compact mode, for the official MCP server (see Tools).
 *
 * Written by dev/ps-mcp-server.php from what compact mode lists: never
 * edited by hand, written again when one of these tools changes.
 */
final class CompactTools extends Tools
{
    #[PsMcpTool(
        name: 'somcp_ping',
        title: 'Test the connection',
        description: 'Tests that the connection to this shop works.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'Compact mode']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
        'description' => 'Tests that the connection to this PrestaShop shop works, and reports what it reached: which shop answered, the PrestaShop version, the languages, currency and time zone its values are expressed in, and the employee account the connection acts under. On a multistore installation it also names the shops this connection cannot reach. Reads only, changes nothing.',
    ])]
    public function ping(): string
    {
        return $this->call('somcp_ping', []);
    }

    #[PsMcpTool(
        name: 'somcp_upload_file',
        title: 'Put a file on the shop',
        description: 'Puts a file on the shop for another tool.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: false, openWorldHint: true),
        meta: ['category' => 'Compact mode']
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
        'description' => 'Puts a file on the shop for another tool and answers with its upload_ref, used once. Name the tool (for) and its field, or give the upload_ref of a deposit a tool asked you to fill; the shop applies its formats and size. Bring the file in the call: file (one the person attached, as your client passes it), data (its bytes as a data URI, its name in name) or url (a public address). Each call adds a file, never replaces one. Without a file, the answer says how to send it. Then pass upload_ref to the tool. A file attached in this module\'s back office chat already has one.',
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

    #[PsMcpTool(
        name: 'somcp_download_file',
        title: 'Get a file from the shop',
        description: 'Gives a file another tool found on the shop.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'Compact mode']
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
        'description' => 'Gives the file behind a download_ref - a document, photo, logo or attachment another tool found - attached to this answer (an image as an image): read it or show it, never a link instead. Only a file too large to attach comes as an address to fetch yourself (GET, 15 minutes) and a back office page for the merchant. The reference is made for this account and expires after 15 minutes; ask the tool that gave it again after that.',
    ])]
    public function downloadFile($download_ref = null): string
    {
        return $this->call('somcp_download_file', [
            'download_ref' => $download_ref,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_search_tools',
        title: 'Search the shop tools',
        description: 'Finds the tools you may use on this server and gives their parameters.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'Compact mode']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'action' => [
                'type' => 'string',
                'description' => 'What to do, one or two words, e.g. "change", "list", "restore".',
            ],
            'object' => [
                'type' => 'string',
                'description' => 'What it is done to, e.g. "ticket status", "backup".',
            ],
            'description' => [
                'type' => 'string',
                'description' => 'The request in a short sentence, e.g. "move the ticket to done". Up to 10 tools come back, best match first, each with its inputSchema.',
            ],
            'query' => [
                'type' => 'string',
                'description' => 'Free keywords, when the request does not split into fields. The fields find the right tool more often.',
            ],
            'names' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                ],
                'description' => 'Exact tool names to describe in full, e.g. the ones a guide names. Up to 10.',
            ],
        ],
        'additionalProperties' => false,
        'description' => 'The server lists its tools in compact form: call this first, then run what you found with somcp_run_read_tool (reads) or somcp_run_write_tool (changes), as each result says. Say what you look for in separate fields, in English: action, object and description. Or give the exact names a guide gives. With nothing, lists every tool you may use, names only. Reads only.',
    ])]
    public function searchTools($action = null, $object = null, $description = null, $query = null, $names = null): string
    {
        return $this->call('somcp_search_tools', [
            'action' => $action,
            'object' => $object,
            'description' => $description,
            'query' => $query,
            'names' => $names,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_run_read_tool',
        title: 'Run a read tool',
        description: 'Runs one tool that only reads, found with somcp_search_tools.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true),
        meta: ['category' => 'Compact mode']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'The exact name of the tool, as the search gave it.',
            ],
            'arguments' => [
                'description' => 'The arguments of that tool, following its inputSchema.',
            ],
            'search_id' => [
                'type' => 'string',
                'description' => 'The search_id the search gave with the tool, if it gave one, so the next searches find it sooner.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
        'description' => 'A tool that changes something is refused here: run it with somcp_run_write_tool.',
    ])]
    public function runReadTool($name = null, $arguments = null, $search_id = null): string
    {
        return $this->call('somcp_run_read_tool', [
            'name' => $name,
            'arguments' => $arguments,
            'search_id' => $search_id,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_run_write_tool',
        title: 'Run a tool that changes the shop',
        description: 'Runs one tool that changes something, found with somcp_search_tools.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false),
        meta: ['category' => 'Compact mode']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'The exact name of the tool, as the search gave it.',
            ],
            'arguments' => [
                'description' => 'The arguments of that tool, following its inputSchema.',
            ],
            'search_id' => [
                'type' => 'string',
                'description' => 'The search_id the search gave with the tool, if it gave one, so the next searches find it sooner.',
            ],
        ],
        'required' => [
            'name',
        ],
        'additionalProperties' => false,
        'description' => 'Ask the person before each call, as for any change. A tool that only reads is refused here: run it with somcp_run_read_tool.',
    ])]
    public function runWriteTool($name = null, $arguments = null, $search_id = null): string
    {
        return $this->call('somcp_run_write_tool', [
            'name' => $name,
            'arguments' => $arguments,
            'search_id' => $search_id,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_run_write_batch',
        title: 'Run one change on several items',
        description: 'Runs the same change on several items of the shop in one call.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false),
        meta: ['category' => 'Compact mode']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'name' => [
                'type' => 'string',
                'description' => 'The exact name of the tool, as the search gave it. One tool for the whole list.',
            ],
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                ],
                'minItems' => 1,
                'maxItems' => 30,
                'description' => 'The arguments of each run, one object per item, each following the tool\'s inputSchema.',
            ],
            'search_id' => [
                'type' => 'string',
                'description' => 'The search_id the search gave with the tool, if it gave one, so the next searches find it sooner.',
            ],
        ],
        'required' => [
            'name',
            'items',
        ],
        'additionalProperties' => false,
        'description' => 'Runs one tool that changes something, found with somcp_search_tools, once for each item of a list, in one call: up to 30 items. Before the call, show the person the complete list of items with what will change for each, and ask once for the whole list. Each item is checked and run on its own, as a call of somcp_run_write_tool would be; the answer says for each item whether it succeeded or why it was refused, and one failure never stops the others. A tool that only reads is refused here: run it with somcp_run_read_tool.',
    ])]
    public function runWriteBatch($name = null, $items = null, $search_id = null): string
    {
        return $this->call('somcp_run_write_batch', [
            'name' => $name,
            'items' => $items,
            'search_id' => $search_id,
        ]);
    }
}

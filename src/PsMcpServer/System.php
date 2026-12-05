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
 * The system tools of this module, for the official MCP server.
 *
 * Written by dev/ps-mcp-server.php from the tools themselves: never edited
 * by hand, written again whenever a tool changes (see Tools).
 */
final class System extends Tools
{
    #[PsMcpTool(
        name: 'somcp_clear_cache',
        title: 'Clear the cache',
        description: 'Clears the caches, as the Clear cache button of Advanced Parameters > Performance: Symfony, Smarty, XML, the theme\'s combined CSS and JavaScript and the class index. They are shared by every shop of the installation, so all shops are cleared. Memcache or APC is not flushed and no setting changes. Pages are slower until the caches rebuild: do not clear on a busy shop unless the merchant asks. Calling twice is harmless, so a lost answer can be retried. For the settings use somcp_get_cache_status.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function clearCache(): string
    {
        return $this->call('somcp_clear_cache', []);
    }

    #[PsMcpTool(
        name: 'somcp_delete_email_log',
        title: 'Delete a sent e-mail from the list',
        description: 'Deletes one line of the list of sent e-mails of Advanced Parameters > E-mail, as its delete button: for example the line of a customer who asked to be forgotten. One line per call; the e-mail itself was already sent and stays sent. The answer holds the line as it was. To stop keeping new lines use somcp_update_email_settings with log_emails false.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'id_mail' => [
                'type' => 'integer',
                'description' => 'Required. The line to delete (ID), from somcp_list_email_logs.',
            ],
        ],
        'required' => [
            'id_mail',
        ],
        'additionalProperties' => false,
    ])]
    public function deleteEmailLog($id_mail = null): string
    {
        return $this->call('somcp_delete_email_log', [
            'id_mail' => $id_mail,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_erase_email_logs',
        title: 'Erase the list of sent e-mails',
        description: 'Erases every line of the list of sent e-mails of Advanced Parameters > E-mail, as its Erase all button. The log is one for the whole installation: on a multistore installation the lines of every shop go. The e-mails themselves stay sent. Cannot be undone; a second call answers 0. For one line use somcp_delete_email_log; to stop keeping new lines use somcp_update_email_settings with log_emails false.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function eraseEmailLogs(): string
    {
        return $this->call('somcp_erase_email_logs', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_cache_status',
        title: 'Read the performance settings',
        description: 'Reads Advanced Parameters > Performance: Smarty compilation and cache, debug mode and overrides, optional features, CCC for CSS and JavaScript, media servers and the caching system with its servers, plus warnings on what slows the storefront or should not stay on in production. A setting the running version lacks is null. Read only: clear the cache with somcp_clear_cache; changing these settings stays in the back office.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getCacheStatus(): string
    {
        return $this->call('somcp_get_cache_status', []);
    }

    #[PsMcpTool(
        name: 'somcp_get_email_settings',
        title: 'Read the e-mail settings',
        description: 'Reads the Email card of Advanced Parameters > E-mail: where customer messages go (with the contacts to choose from), how the shop sends e-mails (sendmail, SMTP or never), the SMTP server, username, encryption and port, the subject prefix, the format, the e-mail log and DKIM signing. The SMTP password and the DKIM private key are never returned, only whether each is set. Read only. To change them use somcp_update_email_settings; for the e-mail of an order status use somcp_resend_order_status_email.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => new \stdClass(),
        'additionalProperties' => false,
    ])]
    public function getEmailSettings(): string
    {
        return $this->call('somcp_get_email_settings', []);
    }

    #[PsMcpTool(
        name: 'somcp_send_test_email',
        title: 'Send a test e-mail',
        description: 'Sends the test e-mail of Advanced Parameters > E-mail with the settings the shop has saved, to send_email_to or, left out, to the shop\'s own address. Use it after somcp_update_email_settings to prove the shop can send before the first order e-mail is due; a failure answers the server\'s own message. Sends one e-mail per call. Refused when Never send emails is chosen. To change the settings use somcp_update_email_settings; for what was sent use somcp_list_email_logs.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'send_email_to' => [
                'type' => 'string',
                'description' => 'Send a test email to. Left out: the shop\'s e-mail address, as the page fills it.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function sendTestEmail($send_email_to = null): string
    {
        return $this->call('somcp_send_test_email', [
            'send_email_to' => $send_email_to,
        ]);
    }

    #[PsMcpTool(
        name: 'somcp_update_email_settings',
        title: 'Change the e-mail settings',
        description: 'Changes the Email card of Advanced Parameters > E-mail, as its Save: where customer messages go, how the shop sends e-mails (sendmail, SMTP or never), the SMTP server, username, encryption and port, the subject prefix, the format, the e-mail log and DKIM signing. Only the fields given change; the answer of somcp_get_email_settings can be given back. The SMTP password and the DKIM private key are typed by the merchant on that page and never go through this tool.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
        meta: ['category' => 'system']
    )]
    #[PsMcpSchema(definition: [
        'type' => 'object',
        'properties' => [
            'send_emails_to' => [
                'type' => 'integer',
                'description' => 'Send emails to: the contact that receives customer messages, by its id_contact from send_emails_to_choices of somcp_get_email_settings.',
            ],
            'mail_method' => [
                'type' => 'string',
                'enum' => [
                    'sendmail',
                    'smtp',
                    'never',
                ],
                'description' => 'How the shop sends e-mails: sendmail (the PHP mail() function), smtp (the SMTP fields below) or never (no e-mail at all).',
            ],
            'smtp_domain' => [
                'type' => 'string',
                'description' => 'Email domain name, as on the page. An empty string empties it.',
            ],
            'smtp_server' => [
                'type' => 'string',
                'description' => 'SMTP server, as on the page. An empty string empties it.',
            ],
            'smtp_username' => [
                'type' => 'string',
                'description' => 'SMTP username, as on the page. An empty string empties it.',
            ],
            'smtp_encryption' => [
                'type' => 'string',
                'enum' => [
                    'off',
                    'tls',
                    'ssl',
                ],
                'description' => 'Encryption: off or tls, and ssl on PrestaShop 8 only.',
            ],
            'smtp_port' => [
                'type' => [
                    'integer',
                    'null',
                ],
                'description' => 'Port, 1 to 65535. null empties it.',
            ],
            'subject_prefix' => [
                'type' => [
                    'boolean',
                    'null',
                ],
                'description' => 'Enable the store name as a prefix in the email\'s subject. PrestaShop 9 only; null, as read on PrestaShop 8, is ignored.',
            ],
            'mail_type' => [
                'type' => 'string',
                'enum' => [
                    'html',
                    'text',
                    'both',
                ],
                'description' => 'The format of the e-mails sent: html, text or both.',
            ],
            'log_emails' => [
                'type' => 'boolean',
                'description' => 'Log Emails.',
            ],
            'dkim_enabled' => [
                'type' => 'boolean',
                'description' => 'DKIM signing.',
            ],
            'dkim_domain' => [
                'type' => 'string',
                'description' => 'DKIM domain, as on the page. An empty string empties it.',
            ],
            'dkim_selector' => [
                'type' => 'string',
                'description' => 'DKIM selector, as on the page. An empty string empties it.',
            ],
        ],
        'additionalProperties' => false,
    ])]
    public function updateEmailSettings($send_emails_to = null, $mail_method = null, $smtp_domain = null, $smtp_server = null, $smtp_username = null, $smtp_encryption = null, $smtp_port = null, $subject_prefix = null, $mail_type = null, $log_emails = null, $dkim_enabled = null, $dkim_domain = null, $dkim_selector = null): string
    {
        return $this->call('somcp_update_email_settings', [
            'send_emails_to' => $send_emails_to,
            'mail_method' => $mail_method,
            'smtp_domain' => $smtp_domain,
            'smtp_server' => $smtp_server,
            'smtp_username' => $smtp_username,
            'smtp_encryption' => $smtp_encryption,
            'smtp_port' => $smtp_port,
            'subject_prefix' => $subject_prefix,
            'mail_type' => $mail_type,
            'log_emails' => $log_emails,
            'dkim_enabled' => $dkim_enabled,
            'dkim_domain' => $dkim_domain,
            'dkim_selector' => $dkim_selector,
        ]);
    }
}

{*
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
 *}
{* The two parts of a marketing e-mail whose markup depends on the words:
   one paragraph per paragraph, and a button only when there is one.
   SomcpMailing::templateVars() hands each to mails/<iso>/somcp_marketing.html
   as a variable. They carry no font and no colour of text: those are the
   theme's, set around them by the layout. Every value is escaped here: what
   a message says is words, never markup. *}
{if $somcp_mail.part === 'message'}
{foreach $somcp_mail.paragraphs as $somcp_lines}
<p style="margin:0 0 12px;">{foreach $somcp_lines as $somcp_line}{if !$somcp_line@first}<br>{/if}{$somcp_line|escape:'html':'UTF-8'}{/foreach}</p>
{/foreach}
{elseif $somcp_mail.part === 'button'}
<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="width:auto;margin:8px 0 4px;"><tr><td style="background:{$somcp_mail.colour|escape:'html':'UTF-8'};border-radius:4px;"><a href="{$somcp_mail.url|escape:'html':'UTF-8'}" style="display:inline-block;padding:10px 20px;font-size:14px;font-weight:600;line-height:25px;color:#ffffff;text-decoration:none;">{$somcp_mail.label|escape:'html':'UTF-8'}</a></td></tr></table>
{/if}

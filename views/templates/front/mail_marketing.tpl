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
{* The blocks of a marketing e-mail, in the order the merchant gave them:
   SomcpMailing::templateVars() hands the whole to mails/<iso>/somcp_marketing.html
   as one variable. They carry no font and no colour of text: those are the
   theme's, set around them by the layout. Styles inline for the rest, as
   mail software reads little else; the classes are there for a theme that
   wants to dress them. Every value is escaped here: what a
   message says is words and addresses, never markup. *}
{foreach $somcp_mail.blocks as $somcp_block}
{if $somcp_block.type === 'heading'}
<div class="somcp-heading" style="margin:0 0 12px;font-size:20px;font-weight:600;line-height:1.3;">{$somcp_block.text|escape:'html':'UTF-8'}</div>
{elseif $somcp_block.type === 'text'}
{foreach $somcp_block.paragraphs as $somcp_lines}
<p class="somcp-text" style="margin:0 0 12px;">{foreach $somcp_lines as $somcp_line}{if !$somcp_line@first}<br>{/if}{$somcp_line|escape:'html':'UTF-8'}{/foreach}</p>
{/foreach}
{elseif $somcp_block.type === 'image'}
<div style="margin:0 0 16px;">{if $somcp_block.link !== ''}<a href="{$somcp_block.link|escape:'html':'UTF-8'}">{/if}<img src="{$somcp_block.url|escape:'html':'UTF-8'}" alt="{$somcp_block.alt|escape:'html':'UTF-8'}" width="100%" style="display:block;width:100%;max-width:100%;height:auto;border:0;">{if $somcp_block.link !== ''}</a>{/if}</div>
{elseif $somcp_block.type === 'button'}
<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="width:auto;margin:4px 0 16px;"><tr><td class="somcp-button" style="background:{$somcp_mail.colour|escape:'html':'UTF-8'};border-radius:4px;"><a href="{$somcp_block.url|escape:'html':'UTF-8'}" style="display:inline-block;padding:10px 20px;font-size:14px;font-weight:600;line-height:25px;color:#ffffff;text-decoration:none;">{$somcp_block.label|escape:'html':'UTF-8'}</a></td></tr></table>
{elseif $somcp_block.type === 'divider'}
<div style="margin:16px 0;border-top:1px solid #dfdfdf;font-size:1px;line-height:1px;">&nbsp;</div>
{/if}
{/foreach}

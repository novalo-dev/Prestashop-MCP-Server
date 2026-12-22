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

{* A conversation of the chatbot as the customer saw it: his messages on the
   right in the colour of the chat, the answers on the left, the cards of
   the products under the answer that showed them. Used by the window of the
   page Chatbot and by the one of a thread of Customer Service: one drawing,
   so the two never differ. The colour is the merchant's, checked when it was
   saved; it rides as an attribute and the script makes it a custom property,
   the server never writing a style. A file is only linked when the page that
   includes this did not link it already (talk_assets). *}
{if isset($talk_assets)}
<link rel="stylesheet" href="{$talk_assets.css|escape:'html':'UTF-8'}">
{if $talk_assets.text_js !== ''}<script src="{$talk_assets.text_js|escape:'html':'UTF-8'}" defer></script>{/if}
<script src="{$talk_assets.js|escape:'html':'UTF-8'}" defer></script>
{/if}
<div class="somcp-talk" data-somcp-talk data-accent="{$talk_accent|escape:'html':'UTF-8'}">
    {foreach from=$talk_messages item=said}
        <div class="somcp-talk-row{if $said.role === 'customer'} is-customer{elseif $said.role === 'merchant'} is-team{/if}">
            {* An answer is Markdown, which the script draws; what the
               customer typed stays the text he typed. *}
            <div class="somcp-talk-bubble"{if $said.role !== 'customer'} data-somcp-talk-text{/if}>{$said.content|escape:'html':'UTF-8'}</div>
            {* What the model wrote first, when a word to avoid had it written
               again. The customer never had it: said so, or an employee would
               answer about words he did not read. *}
            {if $said.original !== ''}
                <div class="somcp-talk-original">
                    <span class="somcp-talk-from">{l s='First answer, written again before the customer saw it' d='Modules.Somcp.Admin'}</span>
                    <div>{$said.original|escape:'html':'UTF-8'}</div>
                </div>
            {/if}
            {if $said.products}
                <div class="somcp-talk-cards">
                    {foreach from=$said.products item=card}
                        <a class="somcp-talk-card" href="{$card.url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                            {if $card.image !== ''}<img src="{$card.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{/if}
                            <span class="somcp-talk-card-name">{$card.name|escape:'html':'UTF-8'}</span>
                            {if $card.price !== ''}<span class="somcp-talk-card-price">{$card.price|escape:'html':'UTF-8'}</span>{/if}
                        </a>
                    {/foreach}
                </div>
            {/if}
            <div class="somcp-talk-time"><span class="somcp-talk-from">{$said.from|escape:'html':'UTF-8'}</span> {$said.date|escape:'html':'UTF-8'}</div>
        </div>
    {/foreach}
</div>

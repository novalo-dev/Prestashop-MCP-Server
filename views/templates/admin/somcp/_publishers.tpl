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
{* One card per module that publishes tools, or prompts, on this shop, as
   PrestaShop's MCP server shows its modules. The switch of another module's
   card is a setting of the form around it, posted with the switches of the
   list; this module's own tools are switched by group and one by one. The
   button keeps the list under the cards to the module's rows, with a script:
   every row stays in the form, so saving never drops the switches of the
   others. *}
{if $cards}
    <div class="nv-cards somcp-publishers">
        {foreach from=$cards item=card}
            <div class="nv-card somcp-publisher" data-somcp-publisher="{$card.folder|escape:'html':'UTF-8'}">
                <div class="somcp-publisher-head">
                    {if $card.logo}
                        <img src="{$card.logo|escape:'html':'UTF-8'}" alt="" width="40" height="40" loading="lazy">
                    {else}
                        <i class="icon-puzzle-piece" aria-hidden="true"></i>
                    {/if}
                    <div class="somcp-publisher-name">
                        <strong title="{$card.title|escape:'html':'UTF-8'}">{$card.title|escape:'html':'UTF-8'}</strong>
                        <small class="text-muted">{if $kind === 'tool'}{l s='Tools available: %count%' sprintf=['%count%' => ($card.count|intval)] d='Modules.Somcp.Admin'}{else}{l s='Prompts available: %count%' sprintf=['%count%' => ($card.count|intval)] d='Modules.Somcp.Admin'}{/if}</small>
                    </div>
                    {if $card.folder}
                        <input type="checkbox" class="nv-toggle" name="somcp_{$kind|escape:'html':'UTF-8'}_module[{$card.folder|escape:'html':'UTF-8'}]" value="1"{if $card.on} checked{/if}
                               aria-label="{if $kind === 'tool'}{l s='Offer the tools of this module' d='Modules.Somcp.Admin'}{else}{l s='Offer the prompts of this module' d='Modules.Somcp.Admin'}{/if}"
                               title="{if $kind === 'tool'}{l s='Offer the tools of this module' d='Modules.Somcp.Admin'}{else}{l s='Offer the prompts of this module' d='Modules.Somcp.Admin'}{/if}">
                    {/if}
                </div>
                <button type="button" class="btn btn-link somcp-publisher-manage" data-somcp-manage="{$card.folder|escape:'html':'UTF-8'}">
                    {if $kind === 'tool'}{l s='Manage tools' d='Modules.Somcp.Admin'}{else}{l s='Manage prompts' d='Modules.Somcp.Admin'}{/if}
                </button>
            </div>
        {/foreach}
    </div>
{/if}

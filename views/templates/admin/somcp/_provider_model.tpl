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

{* Which AI provider, and which model of it: the same two lists wherever the
   merchant chooses one. One list of models per provider is written by the
   server; the script only shows the one of the provider chosen, and the
   others are not sent.

   pick_provider, pick_model: the names of the two fields
   pick_id: the id of the first; pick_width: the column of each
   pick_none: the words of no provider, empty where one is required
   id_provider, model: what is chosen *}
<div class="col-lg-{$pick_width|intval}">
    <select name="{$pick_provider|escape:'html':'UTF-8'}" id="{$pick_id|escape:'html':'UTF-8'}" class="form-control" data-somcp-provider-pick>
        {if $pick_none}<option value="0" data-somcp-kind=""{if !$id_provider} selected{/if}>{$pick_none|escape:'html':'UTF-8'}</option>{/if}
        {foreach from=$somcp_providers item=one}
            <option value="{$one.id_provider|intval}" data-somcp-kind="{$one.provider|escape:'html':'UTF-8'}"{if $one.id_provider == $id_provider} selected{/if}>{$one.label|escape:'html':'UTF-8'}{if $one.refused} ({l s='key refused' d='Modules.Somcp.Admin'}){/if}</option>
        {/foreach}
    </select>
</div>
<div class="col-lg-{$pick_width|intval}" data-somcp-model-column>
    {foreach from=$somcp_providers item=one}
        {assign var=pick_on value=($one.id_provider == $id_provider)}
        <select name="{$pick_model|escape:'html':'UTF-8'}" class="form-control" aria-label="{l s='Model' d='Modules.Somcp.Admin'}" data-somcp-models="{$one.id_provider|intval}"{if $one.ask_url} data-somcp-ask-models="{$one.ask_url|escape:'html':'UTF-8'}"{/if}{if !$pick_on} hidden disabled{/if}>
            <option value=""{if !$pick_on || !$model} selected{/if}>{if $one.automatic}{l s='Automatic (%model%)' sprintf=['%model%' => ($one.automatic|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}{else}{l s='Automatic' d='Modules.Somcp.Admin'}{/if}</option>
            {* A model no longer listed stays, so saving another field never
               loses it. *}
            {if $pick_on && $model && !in_array($model, $one.models)}<option value="{$model|escape:'html':'UTF-8'}" selected>{$model|escape:'html':'UTF-8'}</option>{/if}
            {foreach from=$one.models item=listed}
                <option value="{$listed|escape:'html':'UTF-8'}"{if $pick_on && $listed === $model} selected{/if}>{$listed|escape:'html':'UTF-8'}</option>
            {/foreach}
        </select>
    {/foreach}
</div>

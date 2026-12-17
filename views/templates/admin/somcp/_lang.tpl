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

{* One field written once per language, as PrestaShop's own forms have
   them: a language shown at a time, chosen in the list beside the field,
   and every such list of the page follows the one that is changed
   (_copy.tpl). The values are posted by id_lang, name[id_lang].

   lang_tag: input or textarea; lang_name; lang_id (for the label);
   lang_values: the text of each language by id_lang; lang_max; lang_rows;
   lang_label: what the field is, for a field with no label of its own. *}
<div class="nv-lang{if $somcp_chatbot.languages|count > 1} has-languages{/if}">
    <div class="nv-lang-fields">
        {foreach from=$somcp_chatbot.languages item=lang_one}
            <div class="nv-lang-field" data-nv-lang="{$lang_one.id_lang|intval}"{if $lang_one.id_lang != $somcp_chatbot.language_default} hidden{/if}>
                {if $lang_tag === 'textarea'}
                    <textarea name="{$lang_name|escape:'html':'UTF-8'}[{$lang_one.id_lang|intval}]"{if $lang_one.id_lang == $somcp_chatbot.language_default && !empty($lang_id)} id="{$lang_id|escape:'html':'UTF-8'}"{/if} class="form-control" rows="{$lang_rows|default:2|intval}"{if !empty($lang_max)} maxlength="{$lang_max|intval}"{/if}{if !empty($lang_label)} aria-label="{$lang_label|escape:'html':'UTF-8'}"{/if} lang="{$lang_one.iso_code|escape:'html':'UTF-8'}">{if isset($lang_values[$lang_one.id_lang])}{$lang_values[$lang_one.id_lang]|escape:'html':'UTF-8'}{/if}</textarea>
                {else}
                    <input type="text" name="{$lang_name|escape:'html':'UTF-8'}[{$lang_one.id_lang|intval}]"{if $lang_one.id_lang == $somcp_chatbot.language_default && !empty($lang_id)} id="{$lang_id|escape:'html':'UTF-8'}"{/if} class="form-control"{if !empty($lang_max)} maxlength="{$lang_max|intval}"{/if}{if !empty($lang_label)} aria-label="{$lang_label|escape:'html':'UTF-8'}"{/if} lang="{$lang_one.iso_code|escape:'html':'UTF-8'}" value="{if isset($lang_values[$lang_one.id_lang])}{$lang_values[$lang_one.id_lang]|escape:'html':'UTF-8'}{/if}">
                {/if}
            </div>
        {/foreach}
    </div>
    {if $somcp_chatbot.languages|count > 1}
        <select class="form-control nv-lang-pick" aria-label="{l s='Language' d='Modules.Somcp.Admin'}">
            {foreach from=$somcp_chatbot.languages item=lang_one}
                <option value="{$lang_one.id_lang|intval}"{if $lang_one.id_lang == $somcp_chatbot.language_default} selected{/if} title="{$lang_one.name|escape:'html':'UTF-8'}">{$lang_one.iso_code|upper|escape:'html':'UTF-8'}</option>
            {/foreach}
        </select>
    {/if}
</div>

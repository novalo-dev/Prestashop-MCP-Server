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

{* The AI providers of the shop: every key in one place, and the AI of the
   merchant's own computer. The built-in assistant, the chatbot and the memory
   choose one on their own page. *}
<div class="somcp-pane" id="somcp-pane-providers" data-somcp-pane="providers" role="tabpanel"{if $somcp_pane !== 'providers'} hidden{/if}>
{if $somcp_provider_edit}
    <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal" id="somcp-provider-form">
        <input type="hidden" name="id_provider" value="{$somcp_provider_edit.id_provider|intval}">
        <div class="panel">
            <div class="panel-heading">{include file='./_icon.tpl' icon='chip'} {if $somcp_provider_edit.id_provider}{$somcp_provider_edit.kind|escape:'html':'UTF-8'}{else}{l s='Add an AI provider' d='Modules.Somcp.Admin'}{/if}</div>
        {if !$somcp_provider_edit.id_provider}
            <div class="form-group">
                <label class="control-label col-lg-3 required" for="somcp-provider-kind">{l s='AI provider' d='Modules.Somcp.Admin'}</label>
                <div class="col-lg-6">
                    <select name="somcp_provider_kind" id="somcp-provider-kind" class="form-control" data-somcp-key-of>
                    {foreach from=$somcp_provider_kinds key=kind item=known}
                        <option value="{$kind|escape:'html':'UTF-8'}"{if $somcp_provider_edit.provider === $kind} selected{/if}>{$known.label|escape:'html':'UTF-8'}</option>
                    {/foreach}
                    </select>
                </div>
            </div>
        {/if}
        {if !$somcp_provider_edit.local}
            <div class="form-group">
                <label class="control-label col-lg-3{if !$somcp_provider_edit.has_key} required{/if}" for="somcp-provider-key">{l s='API key' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Stored encrypted on your shop and only sent to this provider. It is not the subscription to its chat: a key is created, and paid for, in its console.' d='Modules.Somcp.Admin'}</span></span></label>
                <div class="col-lg-6">
                    <input type="password" name="somcp_provider_key" id="somcp-provider-key" class="form-control" autocomplete="new-password" value=""{if !$somcp_provider_edit.has_key} required{/if}>
                    <p class="help-block">
                        {if $somcp_provider_edit.has_key}{l s='Leave empty to keep the key already saved.' d='Modules.Somcp.Admin'}{/if}
                        {foreach from=$somcp_provider_kinds key=kind item=known}
                            <a href="{$known.key_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer" data-somcp-key-link="{$kind|escape:'html':'UTF-8'}"{if $somcp_provider_edit.provider !== $kind} hidden{/if}><i class="icon-external-link"></i> {l s='Create a key at %provider%' sprintf=['%provider%' => ($known.label|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</a>
                        {/foreach}
                    </p>
                </div>
            </div>
        {/if}
            <div class="form-group">
                <label class="control-label col-lg-3" for="somcp-provider-name">{l s='Name' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='How it is called in the lists of these pages. Useful with two keys of the same company. Optional.' d='Modules.Somcp.Admin'}</span></span></label>
                <div class="col-lg-6">
                    <input type="text" name="somcp_provider_name" id="somcp-provider-name" class="form-control" maxlength="{$somcp_provider_name_max|intval}" value="{$somcp_provider_edit.name|escape:'html':'UTF-8'}">
                </div>
            </div>
            <div class="panel-footer">
                <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}"><i class="process-icon-cancel"></i> {l s='Cancel' d='Modules.Somcp.Admin'}</a>
                <button type="submit" name="submitSomcpProvider" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
            </div>
        </div>
    </form>
{/if}

{* An AI on the merchant's computer, reached through O'So AI Relay. A progress
   bar follows the relay: the code to type, then the relay testing the AI.
   Each step is checked on its own every few seconds (data-somcp-relay-*):
   nothing to click while it waits, and Retry only once a check gave up. *}
{if $somcp_local}
    <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal">
        <input type="hidden" name="id_relay" value="{$somcp_local.relay.id_relay|intval}">
        <div class="panel">
            <div class="panel-heading">
                <i class="icon-desktop"></i> {l s='Use the AI of your computer' d='Modules.Somcp.Admin'}
                {if $somcp_local.relay.paired}
                    {if $somcp_local.online}<span class="badge badge-success">{l s='Online' d='Modules.Somcp.Admin'}</span>{else}<span class="badge badge-danger">{l s='Offline' d='Modules.Somcp.Admin'}</span>{/if}
                {/if}
            </div>
            {assign var=stage value=$somcp_local.stage}
            <p>{l s='Use an AI running on your own computer: Ollama, LM Studio or any software that speaks the OpenAI API. Your conversations and your shop data go to your computer, not to an AI company, and there is no key to pay for.' d='Modules.Somcp.Admin'}</p>
            <p class="help-block">{l s='The link goes through O\'So AI Relay, a small program that runs on your computer and calls your shop. Your shop never connects to your computer, so nothing has to be opened on your network.' d='Modules.Somcp.Admin'}</p>
            <div class="somcp-relay-progress" data-somcp-relay-stage="{$stage|escape:'html':'UTF-8'}" data-somcp-relay-status="{$somcp_local.status_url|escape:'html':'UTF-8'}">
                <div class="progress">
                    <div class="progress-bar progress-bar-success" role="progressbar" style="width: {if $stage === 'ready'}66{elseif $stage === 'wait'}33{else}0{/if}%"></div>
                </div>
                <ol class="somcp-relay-steps">
                    <li class="{if $stage === 'code'}is-checking{elseif $stage === 'expired'}is-failed{else}is-done{/if}">
                        <span class="somcp-relay-mark"></span>
                        <div>
                            <strong>{l s='Link O\'So AI Relay' d='Modules.Somcp.Admin'}</strong>
                            {if $stage === 'code'}
                                <p>{l s='Download O\'So AI Relay for your computer and run it.' d='Modules.Somcp.Admin'} <a href="{$somcp_local.download|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer"><i class="icon-download"></i> {l s='Download O\'So AI Relay' d='Modules.Somcp.Admin'}</a></p>
                                <p>{l s='Type this code in O\'So AI Relay with the address of this shop, or run this command on your computer:' d='Modules.Somcp.Admin'}</p>
                                <p class="somcp-relay-code"><code>{$somcp_local.relay.code|escape:'html':'UTF-8'}</code></p>
                                <div class="input-group">
                                    <input type="text" id="somcp-relay-command" class="form-control" readonly value="{$somcp_local.command|escape:'html':'UTF-8'}">
                                    <span class="input-group-btn">
                                        <button type="button" class="btn btn-default" data-somcp-copy="somcp-relay-command"><i class="icon-copy"></i> {l s='Copy' d='Modules.Somcp.Admin'}</button>
                                    </span>
                                </div>
                                <p class="help-block">{l s='Single use, valid 10 minutes. Checked automatically: nothing to click while it waits.' d='Modules.Somcp.Admin'}</p>
                            {elseif $stage === 'expired'}
                                <div class="somcp-relay-line">
                                    <p class="text-danger">{l s='The code expired before O\'So AI Relay used it.' d='Modules.Somcp.Admin'}</p>
                                    <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_local_add=1"><i class="icon-refresh"></i> {l s='Retry' d='Modules.Somcp.Admin'}</a>
                                </div>
                            {else}
                                <p>{if $somcp_local.relay.software}{l s='The relay is linked to %software%.' sprintf=['%software%' => ($somcp_local.relay.software|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}{else}{l s='The relay is linked.' d='Modules.Somcp.Admin'}{/if}</p>
                            {/if}
                        </div>
                    </li>
                    <li class="{if $stage === 'wait'}is-checking{elseif $stage === 'ready'}is-done{/if}" data-somcp-relay-ai>
                        <span class="somcp-relay-mark"></span>
                        <div>
                            <strong>{l s='Test your AI' d='Modules.Somcp.Admin'}</strong>
                            {if $stage === 'wait'}
                                <div class="somcp-relay-line">
                                    <div>
                                        <p data-somcp-relay-waiting>{l s='Waiting for O\'So AI Relay to test your AI: in the relay, type the address of your AI and click Test.' d='Modules.Somcp.Admin'}</p>
                                        <p class="text-danger" data-somcp-relay-gaveup hidden>{l s='Still no model able to call tools. Check that O\'So AI Relay is running and that your AI passed its test, then retry.' d='Modules.Somcp.Admin'}</p>
                                    </div>
                                    <button type="button" class="btn btn-default" data-somcp-relay-retry hidden><i class="icon-refresh"></i> {l s='Retry' d='Modules.Somcp.Admin'}</button>
                                </div>
                            {elseif $stage === 'ready'}
                                <p>{l s='Models able to call tools: %count%.' sprintf=['%count%' => $somcp_local.model_count] d='Modules.Somcp.Admin'}</p>
                            {/if}
                        </div>
                    </li>
                    <li class="{if $stage === 'ready'}is-current{/if}">
                        <span class="somcp-relay-mark"></span>
                        <div><strong>{l s='Save it among your providers' d='Modules.Somcp.Admin'}</strong></div>
                    </li>
                </ol>
            </div>
        {if $stage === 'ready'}
            <div class="form-group">
                <label class="control-label col-lg-3" for="somcp-provider-name">{l s='Name' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='How it is called in the lists of these pages. Useful with two keys of the same company. Optional.' d='Modules.Somcp.Admin'}</span></span></label>
                <div class="col-lg-6">
                    <input type="text" name="somcp_provider_name" id="somcp-provider-name" class="form-control" maxlength="{$somcp_provider_name_max|intval}" value="">
                </div>
            </div>
        {/if}
            <div class="panel-footer">
                <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}"><i class="process-icon-cancel"></i> {l s='Cancel' d='Modules.Somcp.Admin'}</a>
            {if $stage === 'ready'}
                <button type="submit" name="submitSomcpLocalProvider" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
            {/if}
            </div>
        </div>
    </form>
{/if}

    <div class="panel" id="somcp-providers">
        <div class="panel-heading">{include file='./_icon.tpl' icon='chip'} {l s='Your AI providers' d='Modules.Somcp.Admin'} <span class="somcp-foot text-muted">- {l s='Powered by' d='Modules.Somcp.Admin'} <a href="https://github.com/neuron-core/neuron-ai" target="_blank" rel="noopener noreferrer">Neuron AI</a></span> <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Each one is added once. The built-in assistant, the chatbot of your shop and the memory then choose among them, each on its own page, without depending on one another.' d='Modules.Somcp.Admin'}</span></span></div>
    {if $somcp_providers}
        <table class="table">
            <thead>
                <tr>
                    <th>{l s='AI provider' d='Modules.Somcp.Admin'}</th>
                    <th>{l s='Key' d='Modules.Somcp.Admin'}</th>
                    <th class="text-center">{l s='Models' d='Modules.Somcp.Admin'}</th>
                    <th>{l s='Used by' d='Modules.Somcp.Admin'}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            {foreach from=$somcp_providers item=one}
                <tr id="somcp-provider-{$one.id_provider|intval}">
                    <td>
                        {$one.label|escape:'html':'UTF-8'}
                        {if $one.name}<br><small class="text-muted">{$one.kind|escape:'html':'UTF-8'}</small>{/if}
                    </td>
                    <td>
                        {if $one.local}
                            {if $one.online}<span class="badge badge-success">{l s='Online' d='Modules.Somcp.Admin'}</span>{else}<span class="badge badge-danger">{l s='Offline' d='Modules.Somcp.Admin'}</span>{/if}
                            <br><small class="text-muted">{l s='Your computer' d='Modules.Somcp.Admin'}</small>
                        {elseif $one.refused}<span class="badge badge-danger">{l s='Key refused' d='Modules.Somcp.Admin'}</span>
                        {elseif $one.checked}<span class="badge badge-success">{l s='Works' d='Modules.Somcp.Admin'}</span>
                        {else}<span class="text-muted">{l s='Not tested yet' d='Modules.Somcp.Admin'}</span>{/if}
                    </td>
                    <td class="text-center">{if $one.models}{$one.models|count}{else}-{/if}</td>
                    <td>{if $one.uses}{foreach from=$one.uses item=use name=uses}{$use|escape:'html':'UTF-8'}{if !$smarty.foreach.uses.last}, {/if}{/foreach}{else}<span class="text-muted">{l s='Nothing yet' d='Modules.Somcp.Admin'}</span>{/if}</td>
                    <td class="text-right">
                    {if $one.own}
                        <div class="btn-group-action">
                            <div class="btn-group pull-right">
                                <a class="edit btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_provider_edit={$one.id_provider|intval}" title="{l s='Edit' d='Modules.Somcp.Admin'}">
                                    <i class="icon-pencil"></i> {l s='Edit' d='Modules.Somcp.Admin'}
                                </a>
                                <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown">
                                    <i class="icon-caret-down"></i>
                                </button>
                                <ul class="dropdown-menu">
                                    <li>
                                        <a href="#" data-somcp-post="submitSomcpProviderTest" data-somcp-id="{$one.id_provider|intval}">
                                            <i class="icon-refresh"></i> {if $one.local}{l s='Test the connection' d='Modules.Somcp.Admin'}{else}{l s='Test the key' d='Modules.Somcp.Admin'}{/if}
                                        </a>
                                    </li>
                                    <li class="divider"></li>
                                    <li>
                                        <a href="#" class="delete" data-somcp-post="submitSomcpProviderDelete" data-somcp-id="{$one.id_provider|intval}" data-somcp-question="{l s='Remove this provider and its key?' d='Modules.Somcp.Admin'}">
                                            <i class="icon-trash"></i> {l s='Remove' d='Modules.Somcp.Admin'}
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    {else}
                        <small class="text-muted">{if $one.id_shop_group}{l s='Set for the group of shops' d='Modules.Somcp.Admin'}{else}{l s='Set for all shops' d='Modules.Somcp.Admin'}{/if}</small>
                    {/if}
                    </td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    {else}
        <p class="text-muted">{l s='No provider yet. Add the key of an AI company, or use the AI of your computer.' d='Modules.Somcp.Admin'}</p>
    {/if}
        <div class="somcp-panel-actions">
            <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_provider_add=1"><i class="icon-plus"></i> {l s='Add an AI provider' d='Modules.Somcp.Admin'}</a>
            <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_local_add=1"><i class="icon-desktop"></i> {l s='Use the AI of your computer' d='Modules.Somcp.Admin'}</a>
        </div>
    </div>
</div>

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


{include file='./_style.tpl'}

<div class="somcp nv">

    <p class="somcp-intro">{$somcp_description|escape:'html':'UTF-8'}</p>

    {foreach from=$somcp_confirmations item=confirmation}
        <div class="alert alert-success">{$confirmation|escape:'html':'UTF-8'}</div>
    {/foreach}
    {foreach from=$somcp_errors item=error}
        <div class="alert alert-danger">{$error|escape:'html':'UTF-8'}</div>
    {/foreach}

    {* One page of the module per pane. Every pane is still written into every
       page, hidden but not removed, because the settings form spans two of
       them and must post all its fields from whichever page holds the Save
       button. *}
    {* The settings open on one card per page; a page ends on the way back
       to them. A list group of PrestaShop's: PrestaShop 9 underlines every
       link of a page except those of its own components. *}
    {if $somcp_pane === 'home'}
        <div class="nv-centre">
            <div class="list-group nv-cards">
                {foreach from=$somcp_cards item=card}
                    <a class="list-group-item nv-card" href="{$card.url|escape:'html':'UTF-8'}" id="somcp-card-{$card.id|escape:'html':'UTF-8'}">
                        <i class="{$card.icon|escape:'html':'UTF-8'}" aria-hidden="true"></i>
                        <span class="nv-card-text">
                            <strong>{$card.name|escape:'html':'UTF-8'}</strong>
                            <small>{$card.description|escape:'html':'UTF-8'}</small>
                        </span>
                        <i class="icon-chevron-right nv-card-go" aria-hidden="true"></i>
                    </a>
                {/foreach}
            </div>
        {if $somcp_other_modules}
            {* The publisher's other modules, read from its server: every
               field is plain text, every link leads to PrestaShop Addons.
               A module installed here, or that does not fit this version of
               PrestaShop, is not shown. *}
            <div class="somcp-modules-head" id="somcp-other-modules">
                <h2>{l s='Our other modules' d='Modules.Somcp.Admin'}</h2>
                <p class="text-muted">{l s='Available on PrestaShop Addons' d='Modules.Somcp.Admin'}</p>
            </div>
            {* One module a line, as the module manager lists them: its
               logo, its name and what it does, then its two buttons. *}
            <div class="somcp-modules">
                {foreach from=$somcp_other_modules item=item}
                    <div class="somcp-module" data-somcp-module="{$item.name|escape:'html':'UTF-8'}">
                        {if $item.logo}
                            <img src="{$item.logo|escape:'html':'UTF-8'}" alt="" width="56" height="56" loading="lazy" referrerpolicy="no-referrer">
                        {else}
                            <span class="somcp-module-logo" aria-hidden="true"></span>
                        {/if}
                        <div class="somcp-module-text">
                            <strong>{$item.title|escape:'html':'UTF-8'}</strong>
                            {if $item.min && $item.max}
                                <small class="text-muted">{l s='PrestaShop %min% to %max%' sprintf=['%min%' => ($item.min|escape:'html':'UTF-8'), '%max%' => ($item.max|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</small>
                            {elseif $item.min}
                                <small class="text-muted">{l s='PrestaShop %min% and later' sprintf=['%min%' => ($item.min|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</small>
                            {elseif $item.max}
                                <small class="text-muted">{l s='PrestaShop up to %max%' sprintf=['%max%' => ($item.max|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</small>
                            {/if}
                            {* Cut at three lines: the whole text shows on hover. *}
                            <p class="text-muted" title="{$item.description|escape:'html':'UTF-8'}">{$item.description|escape:'html':'UTF-8'}</p>
                        </div>
                        <div class="somcp-module-actions">
                            {if $item.contact}
                                <a class="btn btn-default" href="{$item.contact|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='Ask a question' d='Modules.Somcp.Admin'}</a>
                            {/if}
                            <a class="btn btn-primary" href="{$item.addons|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='See on Addons' d='Modules.Somcp.Admin'}</a>
                        </div>
                    </div>
                {/foreach}
            </div>
        {/if}
        </div>
    {else}
        {* At the top of a section, where it is seen without scrolling: the
           way back to the cards on the left, and on the right the other
           sections by the icon of their card, to go to one directly. The
           name of each is its title and is read out. *}
        <nav class="nv-section-bar" aria-label="{l s='Sections of the module' d='Modules.Somcp.Admin'}">
            <p class="nv-back">
                <a class="btn btn-default" href="{$somcp_home_url|escape:'html':'UTF-8'}"><i class="icon-chevron-left" aria-hidden="true"></i> {$somcp_home_name|escape:'html':'UTF-8'}</a>
                {if $somcp_pane_name}<span class="nv-back-trail">{$somcp_pane_name|escape:'html':'UTF-8'}</span>{/if}
            </p>
            <span class="nv-section-icons">
                {foreach from=$somcp_cards item=card}
                    <a class="btn {if $card.id === $somcp_pane}btn-primary{else}btn-default{/if}" href="{$card.url|escape:'html':'UTF-8'}" title="{$card.name|escape:'html':'UTF-8'}"{if $card.id === $somcp_pane} aria-current="page"{/if}>
                        <i class="{$card.icon|escape:'html':'UTF-8'}" aria-hidden="true"></i>
                        <span class="sr-only">{$card.name|escape:'html':'UTF-8'}</span>
                    </a>
                {/foreach}
            </span>
        </nav>
    {/if}

    <div class="somcp-pane" id="somcp-pane-config" data-somcp-pane="config" role="tabpanel"{if $somcp_pane !== 'config'} hidden{/if}>

        {* The switch leads the first tab, where a merchant looks first. Its fields
           belong to the settings form through the form attribute: that form sits
           in two other tabs, and forms cannot nest. *}
        <div class="panel">
            <div class="panel-heading"><i class="icon-power-off"></i> {l s='MCP server' d='Modules.Somcp.Admin'}</div>
            <div class="form-horizontal">
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Enable the MCP server' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Turning this off closes the endpoint immediately. Tokens already issued stop working.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_ENABLED' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" form="somcp-settings" data-somcp-autosave name="SOMCP_ENABLED" id="SOMCP_ENABLED_on" value="1"{if $somcp_settings.SOMCP_ENABLED === '1'} checked{/if}>
                            <label for="SOMCP_ENABLED_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" form="somcp-settings" data-somcp-autosave name="SOMCP_ENABLED" id="SOMCP_ENABLED_off" value="0"{if $somcp_settings.SOMCP_ENABLED !== '1'} checked{/if}>
                            <label for="SOMCP_ENABLED_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Announce the server to agents' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Publishes the MCP Server Card and the AI catalog at the root of your domain, and adds to every page of the shop a Link header pointing to them and to your llms.txt. Anyone can read them: they name this module, its version and the address of the server. Off, those addresses answer like a dead link. Connecting still asks for an employee and their approval.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_ANNOUNCE' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" form="somcp-settings" data-somcp-autosave name="SOMCP_ANNOUNCE" id="SOMCP_ANNOUNCE_on" value="1"{if $somcp_settings.SOMCP_ANNOUNCE === '1'} checked{/if}>
                            <label for="SOMCP_ANNOUNCE_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" form="somcp-settings" data-somcp-autosave name="SOMCP_ANNOUNCE" id="SOMCP_ANNOUNCE_off" value="0"{if $somcp_settings.SOMCP_ANNOUNCE !== '1'} checked{/if}>
                            <label for="SOMCP_ANNOUNCE_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-heading"><i class="icon-link"></i> {l s='Address to give to your assistant' d='Modules.Somcp.Admin'}</div>
            <p>{l s='Paste this address into Claude, ChatGPT, Mistral or any other MCP-compatible assistant. It will ask you to sign in to this shop and to approve the connection.' d='Modules.Somcp.Admin'}</p>
        {include file='./_endpoints.tpl'}

        <p class="nv-note">
            {if $somcp_multistore}
                {l s='Each shop has its own address and its own connections. An assistant connected to one shop reaches that shop only.' d='Modules.Somcp.Admin'}
            {else}
                {l s='Authorization server:' d='Modules.Somcp.Admin'} <code>{$somcp_issuer|escape:'html':'UTF-8'}</code>
            {/if}
        </p>
            <p class="nv-note">{l s='OAuth 2.1: every connection is approved by an employee, and an assistant never gets more rights than that employee.' d='Modules.Somcp.Admin'}</p>
        </div>

        <div class="panel">
            <div class="panel-heading"><i class="icon-stethoscope"></i> {l s='Diagnostic' d='Modules.Somcp.Admin'}</div>
        <p>{l s='Checks one shop the way an assistant would: it calls that shop\'s own addresses from the outside and reports what comes back.' d='Modules.Somcp.Admin'}</p>

        {if $somcp_diagnostic}
            <table class="table somcp-diagnostic">
                <tbody>
                {foreach from=$somcp_diagnostic item=check}
                    <tr>
                        <td class="nv-status nv-status-{$check.status|escape:'html':'UTF-8'}">
                            {if $check.status === 'ok'}<i class="icon-check"></i>
                            {elseif $check.status === 'warning'}<i class="icon-warning"></i>
                            {elseif $check.status === 'skipped'}<i class="icon-minus"></i>
                            {else}<i class="icon-remove"></i>{/if}
                        </td>
                        <th>{$check.label|escape:'html':'UTF-8'}</th>
                        <td>
                            {$check.detail|escape:'html':'UTF-8'}
                            {if $check.url}<br><code>{$check.url|escape:'html':'UTF-8'}</code>{/if}
                            {if $check.fix}<br><a href="{$check.fix|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Go to the setting' d='Modules.Somcp.Admin'} <i class="icon-external-link"></i></a>{/if}
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        {/if}

        <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="somcp-diag-run">
            {if $somcp_diag_pick}
                <select name="somcp_diag_shop" class="form-control fixed-width-xl">
                    {foreach from=$somcp_diag_shops item=candidate}
                        <option value="{$candidate.id|intval}"{if $candidate.id == $somcp_diag_shop} selected{/if}>
                            {$candidate.name|escape:'html':'UTF-8'}
                        </option>
                    {/foreach}
                </select>
            {/if}
            <button type="submit" name="submitSomcpDiagnostic" value="1" class="btn btn-default">
                {l s='Run the diagnostic' d='Modules.Somcp.Admin'}
            </button>
        </form>
        </div>

        {* Fields of the settings form, as the switch of the MCP server above,
           saved as soon as they are moved. *}
        <div class="panel" id="somcp-experimental">
            <div class="panel-heading"><i class="icon-flask"></i> {l s='Experimental features' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Switched off, a feature has no page in these settings and nothing of it is shown. Its settings and conversations are kept, and come back when it is switched on again.' d='Modules.Somcp.Admin'}</span></span></div>
            <div class="form-horizontal">
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Chatbot' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The chat bubble that answers your customers on the shop. This feature is still being built and may change.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_EXPERIMENTAL_CHATBOT' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" form="somcp-settings" data-somcp-autosave data-somcp-ask="somcp-ask-experimental" name="SOMCP_EXPERIMENTAL_CHATBOT" id="SOMCP_EXPERIMENTAL_CHATBOT_on" value="1"{if $somcp_experimental.chatbot} checked{/if}>
                            <label for="SOMCP_EXPERIMENTAL_CHATBOT_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" form="somcp-settings" data-somcp-autosave name="SOMCP_EXPERIMENTAL_CHATBOT" id="SOMCP_EXPERIMENTAL_CHATBOT_off" value="0"{if !$somcp_experimental.chatbot} checked{/if}>
                            <label for="SOMCP_EXPERIMENTAL_CHATBOT_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
            </div>
            {* Asked before any experimental feature is switched on, as
               PrestaShop asks for its own and in PrestaShop's own words. One
               window for the panel: a switch asks through it by naming it in
               data-somcp-ask, so a feature added here needs nothing more. *}
            <dialog class="somcp-dialog" id="somcp-ask-experimental" aria-labelledby="somcp-ask-experimental-title">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-somcp-ask-no aria-label="{$somcp_experimental.confirm.cancel|escape:'html':'UTF-8'}">&times;</button>
                        <h4 class="modal-title" id="somcp-ask-experimental-title">{$somcp_experimental.confirm.title|escape:'html':'UTF-8'}</h4>
                    </div>
                    <div class="modal-body">
                        <p>{$somcp_experimental.confirm.text|escape:'html':'UTF-8'}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-somcp-ask-no>{$somcp_experimental.confirm.cancel|escape:'html':'UTF-8'}</button>
                        <button type="button" class="btn btn-primary" data-somcp-ask-yes>{$somcp_experimental.confirm.enable|escape:'html':'UTF-8'}</button>
                    </div>
                </div>
            </dialog>
        </div>
    </div>

    {* Find compatible modules, on the Tools and prompts page: a form of its
       own, out of the settings form. *}
    <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" id="somcp-discover" hidden></form>
    <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal" id="somcp-settings">

        {* Each list in a panel of its own, the full width of the page like the
           Connected assistants table: in a form column beside a label the
           tables were squeezed into half the page. The three panels stay in the
           one settings form, so the single Save button at the bottom posts the
           switches of both lists with the rest. *}
        <div class="somcp-pane" id="somcp-pane-tools" data-somcp-pane="tools" role="tabpanel"{if $somcp_pane !== 'tools'} hidden{/if}>
            <div class="panel">
                <div class="panel-heading"><i class="icon-wrench"></i> {l s='Available tools' d='Modules.Somcp.Admin'} <span class="badge">{$somcp_tools_count|intval}</span> <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='What an assistant may ask this shop to do, grouped by the permission an assistant is given for it. Choose, for a whole group or for each tool, whether it is offered to the assistants connected over MCP, to the built-in assistant, or to both. A group switched off holds back every tool in it, including those an update adds later, and switching it back on gives each tool its own switch again. A tool switched off in a column is offered to nobody there, whatever permissions their account holds. Tools published by another module carry that module name in front of theirs. Each module that publishes tools has a card: the switch of another module holds back all its tools at once, in both columns, and Manage tools shows its rows only.' d='Modules.Somcp.Admin'}</span></span></div>
                {include file='./_inherit.tpl' field='SOMCP_TOOLS_OFF'}
                {include file='./_publishers.tpl' cards=$somcp_tool_modules kind='tool'}
                {if $somcp_tools}
                    {* The rows of one module at a time, in a window the button
                       of its card opens. The window sits in the settings form:
                       a search or a page hides rows, never removes them, so the
                       switches of every row, of every module, are posted. *}
                    <dialog class="somcp-dialog somcp-list-dialog" id="somcp-tool-dialog" aria-labelledby="somcp-tool-dialog-title">
                        <div class="modal-content">
                            <div class="modal-header">
                                <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                                <h4 class="modal-title" id="somcp-tool-dialog-title" data-somcp-list-title></h4>
                            </div>
                            <div class="modal-body">
                                {* No name: the search only filters the rows on screen and is
                                   never posted with the settings. *}
                                <div class="form-group">
                                    <input type="search" class="form-control" data-somcp-search
                                           placeholder="{l s='Search a tool' d='Modules.Somcp.Admin'}"
                                           aria-label="{l s='Search a tool' d='Modules.Somcp.Admin'}"
                                           data-somcp-none="{l s='No tool matches this search.' d='Modules.Somcp.Admin'}">
                                </div>
                                {* The list of the charte: a row opens each group, its name in
                                   bold, and holds its switches; the groups open folded, so a
                                   module's hundred tools read as a short list. Each tool's name
                                   sits above its code. A search or a page hides rows, never
                                   removes them, so the switches of every row are still posted. *}
                                {* The rows scroll in a box of their own, both ways: the search
                                   above and the pages below stay in view, and on a narrow
                                   screen the columns keep their width instead of being cut. *}
                                <div class="nv-scroll somcp-list-scroll">
                                <table class="table nv-list" data-somcp-grouped>
                                    <thead>
                                    <tr>
                                        <th>{l s='Tool' d='Modules.Somcp.Admin'}</th>
                                        <th class="nv-col-select text-center">{l s='Connected assistants' d='Modules.Somcp.Admin'}</th>
                                        <th class="nv-col-select text-center">{l s='Built-in assistant' d='Modules.Somcp.Admin'}</th>
                                    </tr>
                                    </thead>
                                    {foreach from=$somcp_tools item=group}
                                        <tbody data-somcp-group="{$group.scope|escape:'html':'UTF-8'}">
                                        <tr data-somcp-head>
                                            <td>
                                                <button type="button" class="somcp-group-caret" data-somcp-expand aria-expanded="false"
                                                        aria-label="{l s='Show or hide the tools of this group' d='Modules.Somcp.Admin'}"><i class="material-icons" aria-hidden="true">expand_more</i></button><strong>{$group.label|escape:'html':'UTF-8'}</strong> <span class="badge">{$group.items|count}</span>
                                                <small class="text-muted">{$group.scope|escape:'html':'UTF-8'}</small>
                                            </td>
                                            {if $group.switchable}
                                                <td class="text-center">
                                                    <input type="checkbox" class="nv-toggle" name="somcp_scope_on[{$group.scope|escape:'html':'UTF-8'}]"
                                                           value="1" data-somcp-scope="on" aria-label="{l s='Connected assistants' d='Modules.Somcp.Admin'}"{if $group.on} checked{/if}>
                                                </td>
                                                <td class="text-center">
                                                    <input type="checkbox" class="nv-toggle" name="somcp_scope_chat[{$group.scope|escape:'html':'UTF-8'}]"
                                                           value="1" data-somcp-scope="chat" aria-label="{l s='Built-in assistant' d='Modules.Somcp.Admin'}"{if $group.chat} checked{/if}>
                                                </td>
                                            {else}
                                                <td class="text-center text-muted">{l s='Always on' d='Modules.Somcp.Admin'}</td>
                                                <td class="text-center text-muted">{l s='Always on' d='Modules.Somcp.Admin'}</td>
                                            {/if}
                                        </tr>
                                        {foreach from=$group.items item=tool}
                                            <tr data-somcp-row data-somcp-module="{$tool.folder|escape:'html':'UTF-8'}">
                                                <td>
                                                    <strong>{$tool.title|escape:'html':'UTF-8'}</strong>{if $tool.writes} <span class="label label-warning">{l s='Changes' d='Modules.Somcp.Admin'}</span>{/if}
                                                    <small class="text-muted">{$tool.name|escape:'html':'UTF-8'}</small>
                                                </td>
                                                {if $tool.fixed === 'always'}
                                                    <td class="text-center text-muted">{l s='Always on' d='Modules.Somcp.Admin'}</td>
                                                    <td class="text-center text-muted">{l s='Always on' d='Modules.Somcp.Admin'}</td>
                                                {elseif $tool.fixed === 'compact'}
                                                    {* Decided by the compact setting under the list, which says
                                                       so here instead of a switch that would compete with it. *}
                                                    <td class="text-center text-muted">{if $tool.on}{l s='Compact mode on' d='Modules.Somcp.Admin'}{else}{l s='Compact mode off' d='Modules.Somcp.Admin'}{/if}</td>
                                                    <td class="text-center text-muted">-</td>
                                                {else}
                                                    <td class="text-center{if !$group.on} nv-dim{/if}" data-somcp-column="on">
                                                        <input type="checkbox" class="nv-toggle" name="somcp_tool_on[{$tool.name|escape:'html':'UTF-8'}]"
                                                               value="1" aria-label="{l s='Connected assistants' d='Modules.Somcp.Admin'}"{if $tool.on} checked{/if}>
                                                    </td>
                                                    <td class="text-center{if !$group.chat} nv-dim{/if}" data-somcp-column="chat">
                                                        <input type="checkbox" class="nv-toggle" name="somcp_tool_chat[{$tool.name|escape:'html':'UTF-8'}]"
                                                               value="1" aria-label="{l s='Built-in assistant' d='Modules.Somcp.Admin'}"{if $tool.chat} checked{/if}>
                                                    </td>
                                                {/if}
                                            </tr>
                                        {/foreach}
                                        </tbody>
                                    {/foreach}
                                </table>
                                </div>
                                <p class="text-muted" data-somcp-nothing hidden></p>
                                {* Paged in the browser, with every row left in the form:
                                   paging on the server would post only the switches on
                                   screen. *}
                                <div class="somcp-tools-nav" data-somcp-pager="30" hidden>
                                    <button type="button" class="btn btn-default btn-sm" data-somcp-page="-1">
                                        &laquo; {l s='Previous' d='Modules.Somcp.Admin'}
                                    </button>
                                    <span class="somcp-tools-count"
                                          data-somcp-range="{l s='Tools %from% to %to% of %total%' d='Modules.Somcp.Admin' js=1}"
                                          data-somcp-filtered="{l s='(filtered from %all%)' d='Modules.Somcp.Admin' js=1}"></span>
                                    <button type="button" class="btn btn-default btn-sm" data-somcp-page="1">
                                        {l s='Next' d='Modules.Somcp.Admin'} &raquo;
                                    </button>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" name="submitSomcpSettings" value="1" class="btn btn-primary">
                                    {l s='Save' d='Modules.Somcp.Admin'}
                                </button>
                            </div>
                        </div>
                    </dialog>
                {else}
                    <p class="text-muted">{l s='No tool is available on this shop.' d='Modules.Somcp.Admin'}</p>
                {/if}
            </div>

            <div class="panel">
                <div class="panel-heading"><i class="icon-comments"></i> {l s='Available prompts' d='Modules.Somcp.Admin'} <span class="badge">{$somcp_prompts_count|intval}</span> <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='A prompt is a guided task you start yourself from your assistant menu. It costs nothing until you pick it, then hands the assistant step-by-step instructions for using the tools. A prompt published by another module puts that module words into your assistant, which is why you can switch each one off here. A prompt is also held back where a group of the tools it guides is switched off. Each module that publishes prompts has a card: the switch of another module holds back all its prompts at once, in both columns, and Manage prompts shows its rows only.' d='Modules.Somcp.Admin'}</span></span></div>
                {include file='./_inherit.tpl' field='SOMCP_PROMPTS_OFF'}
                {include file='./_publishers.tpl' cards=$somcp_prompt_modules kind='prompt'}
                {if $somcp_prompts}
                    {* The rows of one module at a time, in a window the button
                       of its card opens. The window sits in the settings form:
                       a search or a page hides rows, never removes them, so the
                       switches of every row, of every module, are posted. *}
                    <dialog class="somcp-dialog somcp-list-dialog" id="somcp-prompt-dialog" aria-labelledby="somcp-prompt-dialog-title">
                        <div class="modal-content">
                            <div class="modal-header">
                                <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                                <h4 class="modal-title" id="somcp-prompt-dialog-title" data-somcp-list-title></h4>
                            </div>
                            <div class="modal-body">
                                {* No name: the search only filters the rows on screen and is
                                   never posted with the settings. *}
                                <div class="form-group">
                                    <input type="search" class="form-control" data-somcp-search
                                           placeholder="{l s='Search a prompt' d='Modules.Somcp.Admin'}"
                                           aria-label="{l s='Search a prompt' d='Modules.Somcp.Admin'}"
                                           data-somcp-none="{l s='No prompt matches this search.' d='Modules.Somcp.Admin'}">
                                </div>
                                {* The rows scroll in a box of their own, both ways: the search
                                   above and the pages below stay in view, and on a narrow
                                   screen the columns keep their width instead of being cut. *}
                                <div class="nv-scroll somcp-list-scroll">
                                <table class="table nv-list" data-somcp-grouped>
                                    <thead>
                                    <tr>
                                        <th>{l s='Prompt' d='Modules.Somcp.Admin'}</th>
                                        <th class="nv-col-select text-center">{l s='Connected assistants' d='Modules.Somcp.Admin'}</th>
                                        <th class="nv-col-select text-center">{l s='Built-in assistant' d='Modules.Somcp.Admin'}</th>
                                    </tr>
                                    </thead>
                                    {foreach from=$somcp_prompts item=group}
                                        <tbody data-somcp-group="{$group.scope|escape:'html':'UTF-8'}">
                                        <tr data-somcp-head>
                                            <td>
                                                <button type="button" class="somcp-group-caret" data-somcp-expand aria-expanded="false"
                                                        aria-label="{l s='Show or hide the prompts of this group' d='Modules.Somcp.Admin'}"><i class="material-icons" aria-hidden="true">expand_more</i></button><strong>{$group.label|escape:'html':'UTF-8'}</strong> <span class="badge">{$group.items|count}</span>
                                                <small class="text-muted">{$group.scope|escape:'html':'UTF-8'}</small>
                                            </td>
                                            {* No name: these switch the rows below in one go
                                               and are never posted. The group itself is
                                               switched in the tools list. *}
                                            <td class="text-center">
                                                <input type="checkbox" class="nv-toggle" data-somcp-all="on"
                                                       aria-label="{l s='Connected assistants' d='Modules.Somcp.Admin'}">
                                            </td>
                                            <td class="text-center">
                                                <input type="checkbox" class="nv-toggle" data-somcp-all="chat"
                                                       aria-label="{l s='Built-in assistant' d='Modules.Somcp.Admin'}">
                                            </td>
                                        </tr>
                                        {foreach from=$group.items item=prompt}
                                            <tr data-somcp-row data-somcp-module="{$prompt.folder|escape:'html':'UTF-8'}" data-somcp-needs="{$prompt.scopes|escape:'html':'UTF-8'}">
                                                <td>
                                                    <strong title="{$prompt.description|escape:'html':'UTF-8'}">{$prompt.title|escape:'html':'UTF-8'}</strong>
                                                    <small class="text-muted">{$prompt.name|escape:'html':'UTF-8'}</small>
                                                </td>
                                                <td class="text-center{if $prompt.held} nv-dim{/if}" data-somcp-column="on">
                                                    <input type="checkbox" class="nv-toggle" name="somcp_prompt_on[{$prompt.name|escape:'html':'UTF-8'}]"
                                                           value="1" aria-label="{l s='Connected assistants' d='Modules.Somcp.Admin'}"{if $prompt.on} checked{/if}>
                                                    <small class="text-muted" data-somcp-held{if !$prompt.held} hidden{/if}>{l s='group switched off' d='Modules.Somcp.Admin'}</small>
                                                </td>
                                                <td class="text-center{if $prompt.held_chat} nv-dim{/if}" data-somcp-column="chat">
                                                    <input type="checkbox" class="nv-toggle" name="somcp_prompt_chat[{$prompt.name|escape:'html':'UTF-8'}]"
                                                           value="1" aria-label="{l s='Built-in assistant' d='Modules.Somcp.Admin'}"{if $prompt.chat} checked{/if}>
                                                    <small class="text-muted" data-somcp-held{if !$prompt.held_chat} hidden{/if}>{l s='group switched off' d='Modules.Somcp.Admin'}</small>
                                                </td>
                                            </tr>
                                        {/foreach}
                                        </tbody>
                                    {/foreach}
                                </table>
                                </div>
                                <p class="text-muted" data-somcp-nothing hidden></p>
                                {* Paged in the browser, with every row left in the form:
                                   paging on the server would post only the switches on
                                   screen. *}
                                <div class="somcp-tools-nav" data-somcp-pager="30" hidden>
                                    <button type="button" class="btn btn-default btn-sm" data-somcp-page="-1">
                                        &laquo; {l s='Previous' d='Modules.Somcp.Admin'}
                                    </button>
                                    <span class="somcp-tools-count"
                                          data-somcp-range="{l s='Prompts %from% to %to% of %total%' d='Modules.Somcp.Admin' js=1}"
                                          data-somcp-filtered="{l s='(filtered from %all%)' d='Modules.Somcp.Admin' js=1}"></span>
                                    <button type="button" class="btn btn-default btn-sm" data-somcp-page="1">
                                        {l s='Next' d='Modules.Somcp.Admin'} &raquo;
                                    </button>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" name="submitSomcpSettings" value="1" class="btn btn-primary">
                                    {l s='Save' d='Modules.Somcp.Admin'}
                                </button>
                            </div>
                        </div>
                    </dialog>
                {else}
                    <p class="text-muted">{l s='No prompt is available on this shop.' d='Modules.Somcp.Admin'}</p>
                {/if}
            </div>

            <div class="panel">
                <div class="panel-heading"><i class="icon-cogs"></i> {l s='Settings' d='Modules.Somcp.Admin'}</div>
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='How long an assistant keeps the list of tools' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='In seconds, between 10 and 3600. This shop cannot tell an assistant that the list changed - there is no connection open to it. Assistants on the latest version of the protocol read the list again once this has run out; the others, ChatGPT among them today, keep it until you refresh their tools in their own settings. Lower it while you are adding tools, raise it back afterwards. 300 by default.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_TOOLS_TTL'}
                        <input type="number" min="10" max="3600" name="SOMCP_TOOLS_TTL" class="form-control fixed-width-xl"
                               value="{$somcp_settings.SOMCP_TOOLS_TTL|escape:'html':'UTF-8'}">
                    </div>
                </div>

                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Compact list of tools' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Connected assistants receive seven tools instead of the whole list: they search the tool they need, then run it. Lighter for assistants that struggle with many tools; they make one or two more calls before acting. The same permissions and switches apply. After a change, assistants on the latest version of the protocol follow it after the delay above; the others, ChatGPT among them today, once you refresh their tools in their settings. The built-in assistant is not affected.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_TOOLS_COMPACT'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" name="SOMCP_TOOLS_COMPACT" id="SOMCP_TOOLS_COMPACT_on" value="1"{if $somcp_settings.SOMCP_TOOLS_COMPACT === '1'} checked{/if}>
                            <label for="SOMCP_TOOLS_COMPACT_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" name="SOMCP_TOOLS_COMPACT" id="SOMCP_TOOLS_COMPACT_off" value="0"{if $somcp_settings.SOMCP_TOOLS_COMPACT !== '1'} checked{/if}>
                            <label for="SOMCP_TOOLS_COMPACT_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>

                {* The other modules whose tools and prompts are offered here:
                   only those the last search found. The button posts a form of
                   its own, so the settings around it are not sent with it. *}
                <div class="form-group" id="somcp-compatible-modules">
                    <label class="control-label col-lg-4">{l s='Compatible modules' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Other modules can publish tools and prompts here, through the hooks of this module or with the PHP attributes of PrestaShop\'s MCP server. None is offered before you have searched for it: search again after installing or updating such a module.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        <button type="submit" form="somcp-discover" name="submitSomcpDiscover" value="1" class="btn btn-default">
                            <i class="icon-search"></i> {l s='Find compatible modules' d='Modules.Somcp.Admin'}
                        </button>
                        <p class="help-block">{$somcp_compatible|escape:'html':'UTF-8'}</p>
                    </div>
                </div>

                <div class="panel-footer">
                    <button type="submit" name="submitSomcpSettings" value="1" class="btn btn-default pull-right">
                        <i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}
                    </button>
                </div>
            </div>
        </div>

    </form>

    <div class="somcp-pane" id="somcp-pane-assistants" data-somcp-pane="assistants" role="tabpanel"{if $somcp_pane !== 'assistants'} hidden{/if}>
        <div class="panel">
            <div class="panel-heading"><i class="icon-plug"></i> {l s='Connected assistants' d='Modules.Somcp.Admin'}</div>
        {if $somcp_consents}
            <table class="table">
                <thead>
                    <tr>
                        <th>{l s='Application' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Approved by' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Profile' d='Modules.Somcp.Admin'}</th>
                        {if $somcp_multistore}<th>{l s='Shop' d='Modules.Somcp.Admin'}</th>{/if}
                        <th>{l s='Permissions' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Since' d='Modules.Somcp.Admin'}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                {foreach from=$somcp_consents item=consent}
                    <tr>
                        <td>
                            {if $consent.client_name}{$consent.client_name|escape:'html':'UTF-8'}{else}{$consent.client_id|escape:'html':'UTF-8'}{/if}
                        </td>
                        <td>
                            {if $consent.firstname || $consent.lastname}
                                {$consent.firstname|escape:'html':'UTF-8'} {$consent.lastname|escape:'html':'UTF-8'}<br>
                            {/if}
                            <span class="text-muted">{$consent.email|escape:'html':'UTF-8'}</span>
                            {if isset($consent.employee_active) && !$consent.employee_active}
                                <br><span class="text-muted">{l s='account disabled' d='Modules.Somcp.Admin'}</span>
                            {/if}
                        </td>
                        <td>
                            {if $consent.profile_name}{$consent.profile_name|escape:'html':'UTF-8'}
                            {else}<span class="text-muted">{l s='unknown' d='Modules.Somcp.Admin'}</span>{/if}
                        </td>
                        {if $somcp_multistore}<td>{$consent.shop_name|escape:'html':'UTF-8'}</td>{/if}
                        <td><code>{$consent.scopes|escape:'html':'UTF-8'}</code></td>
                        <td>{$consent.date_add|escape:'html':'UTF-8'}</td>
                        <td class="text-right">
                            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}">
                                <input type="hidden" name="id_consent" value="{$consent.id_consent|intval}">
                                <button type="submit" name="submitSomcpWithdraw" value="1" class="btn btn-default btn-sm">
                                    {l s='Disconnect' d='Modules.Somcp.Admin'}
                                </button>
                            </form>
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        {else}
            <p class="text-muted">{l s='No assistant is connected to this shop yet.' d='Modules.Somcp.Admin'}</p>
        {/if}
        </div>

        {* The settings of who may connect and how, under the assistants they
           concern. Their fields belong to the settings form through the form
           attribute, as on the first page: that form sits in another page,
           and the Disconnect buttons above are forms of their own. *}
        <div class="panel" id="somcp-access-settings">
            <div class="panel-heading"><i class="icon-cogs"></i> {l s='Settings' d='Modules.Somcp.Admin'}</div>
            <div class="form-horizontal">
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Employees allowed to connect an assistant' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='An assistant never gets more rights than the employee who connected it. Leaving a profile out ends the connections its employees made.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_REQUIRED_PROFILE' form='somcp-settings'}
                        <select form="somcp-settings" name="SOMCP_REQUIRED_PROFILE" class="form-control fixed-width-xl">
                            <option value="0"{if $somcp_settings.SOMCP_REQUIRED_PROFILE === '0'} selected{/if}>
                                {l s='Any employee' d='Modules.Somcp.Admin'}
                            </option>
                            {foreach from=$somcp_profiles item=profile}
                                <option value="{$profile.id_profile|intval}"{if $somcp_settings.SOMCP_REQUIRED_PROFILE == $profile.id_profile} selected{/if}>
                                    {$profile.name|escape:'html':'UTF-8'}
                                </option>
                            {/foreach}
                        </select>
                    </div>
                </div>

                {* PrestaShop's own MCP server signs in users of its own, who
                   need not be employees: the tools act as this account there. *}
                <div class="form-group" id="somcp-ps-mcp-account">
                    <label class="control-label col-lg-4">{l s='Account for PrestaShop\'s MCP server' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The MCP server module of PrestaShop (ps_mcp_server) offers the tools and prompts of this module too, the tools through compact mode. They act there with the back office rights of this account, and the switches of connected assistants apply.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_PS_MCP_EMPLOYEE' form='somcp-settings'}
                        {assign var=psMcpChosen value=false}
                        <select form="somcp-settings" name="SOMCP_PS_MCP_EMPLOYEE" class="form-control nv-auto">
                            <option value="0"{if $somcp_settings.SOMCP_PS_MCP_EMPLOYEE === '0'} selected{assign var=psMcpChosen value=true}{/if}>
                                {l s='None: the tools and prompts are refused there' d='Modules.Somcp.Admin'}
                            </option>
                            {foreach from=$somcp_ps_mcp_accounts item=account}
                                <option value="{$account.id|intval}"{if $somcp_settings.SOMCP_PS_MCP_EMPLOYEE == $account.id} selected{assign var=psMcpChosen value=true}{/if}>
                                    {$account.name|escape:'html':'UTF-8'} - {$account.email|escape:'html':'UTF-8'}
                                </option>
                            {/foreach}
                        </select>
                        {if !$psMcpChosen}
                            <p class="help-block text-danger">{l s='The account chosen is no longer active: the tools and prompts are refused there until another one is chosen.' d='Modules.Somcp.Admin'}</p>
                        {/if}
                    </div>
                </div>

                <hr>
                <h4>{l s='OAuth 2.1' d='Modules.Somcp.Admin'}</h4>
                <div class="form-group" id="somcp-consent-page">
                    <label class="control-label col-lg-4">{l s='Consent page' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The page where an employee signs in and approves a new assistant. Turn it on while you connect one, then off again: the assistants already connected keep working, and while it is off a link someone sends you leads nowhere.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_CONSENT_PAGE' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_CONSENT_PAGE" id="SOMCP_CONSENT_PAGE_on" value="1"{if $somcp_settings.SOMCP_CONSENT_PAGE === '1'} checked{/if}>
                            <label for="SOMCP_CONSENT_PAGE_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_CONSENT_PAGE" id="SOMCP_CONSENT_PAGE_off" value="0"{if $somcp_settings.SOMCP_CONSENT_PAGE !== '1'} checked{/if}>
                            <label for="SOMCP_CONSENT_PAGE_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Access token lifetime (seconds)' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_ACCESS_TTL' form='somcp-settings'}
                        <input form="somcp-settings" type="number" min="60" name="SOMCP_ACCESS_TTL" class="form-control fixed-width-xl" value="{$somcp_settings.SOMCP_ACCESS_TTL|escape:'html':'UTF-8'}">
                    </div>
                </div>

                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Refresh token lifetime (seconds)' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='How long an assistant can keep reconnecting on its own before the merchant has to approve it again.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_REFRESH_TTL' form='somcp-settings'}
                        <input form="somcp-settings" type="number" min="600" name="SOMCP_REFRESH_TTL" class="form-control fixed-width-xl" value="{$somcp_settings.SOMCP_REFRESH_TTL|escape:'html':'UTF-8'}">
                    </div>
                </div>

                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Replace the refresh token on every use' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Recommended. A token that is used twice then reveals a theft, and the shop cuts the whole connection.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_REFRESH_ROTATION' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_REFRESH_ROTATION" id="SOMCP_REFRESH_ROTATION_on" value="1"{if $somcp_settings.SOMCP_REFRESH_ROTATION === '1'} checked{/if}>
                            <label for="SOMCP_REFRESH_ROTATION_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_REFRESH_ROTATION" id="SOMCP_REFRESH_ROTATION_off" value="0"{if $somcp_settings.SOMCP_REFRESH_ROTATION !== '1'} checked{/if}>
                            <label for="SOMCP_REFRESH_ROTATION_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>

                <hr>
                <h4>{l s='Security' d='Modules.Somcp.Admin'}</h4>
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Let applications identify themselves by address' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='This is how the Claude assistants connect. Turning it off will stop them from working.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_CIMD_ENABLED' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_CIMD_ENABLED" id="SOMCP_CIMD_ENABLED_on" value="1"{if $somcp_settings.SOMCP_CIMD_ENABLED === '1'} checked{/if}>
                            <label for="SOMCP_CIMD_ENABLED_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_CIMD_ENABLED" id="SOMCP_CIMD_ENABLED_off" value="0"{if $somcp_settings.SOMCP_CIMD_ENABLED !== '1'} checked{/if}>
                            <label for="SOMCP_CIMD_ENABLED_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Let applications register themselves' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Older way of connecting, kept for assistants that know nothing else. Registering costs nothing on its own: an application still has to be approved by an employee before it can do anything.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_DCR_ENABLED' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_DCR_ENABLED" id="SOMCP_DCR_ENABLED_on" value="1"{if $somcp_settings.SOMCP_DCR_ENABLED === '1'} checked{/if}>
                            <label for="SOMCP_DCR_ENABLED_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_DCR_ENABLED" id="SOMCP_DCR_ENABLED_off" value="0"{if $somcp_settings.SOMCP_DCR_ENABLED !== '1'} checked{/if}>
                            <label for="SOMCP_DCR_ENABLED_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Only allow these return addresses' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Type a host name, for example claude.ai, and press Enter. Only these hosts can receive a connection, and an empty list refuses them all. Taking a host off ends the connections of the applications that use it. Desktop assistants and coding agents use your own computer and are always allowed; a self-hosted n8n needs its own host name added.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_REDIRECT_HOSTS' form='somcp-settings'}
                        {* A plain field the script turns into tags, like the tags of a
                           product. Without the script it still works as a list of
                           host names separated by spaces, which is what is saved. *}
                        <input form="somcp-settings" type="text" name="SOMCP_REDIRECT_HOSTS" class="form-control" value="{$somcp_settings.SOMCP_REDIRECT_HOSTS|escape:'html':'UTF-8'}"
                               data-somcp-tags data-somcp-tags-remove="{l s='Remove' d='Modules.Somcp.Admin'}"
                               data-somcp-tags-placeholder="{l s='Add a host name' d='Modules.Somcp.Admin'}">
                        <p class="somcp-tags-suggest" data-somcp-tags-suggest="SOMCP_REDIRECT_HOSTS" hidden>
                            <span class="text-muted">{l s='Clients the module works with:' d='Modules.Somcp.Admin'}</span>
                            {foreach $somcp_redirect_suggestions as $somcp_host => $somcp_client}
                                <button type="button" class="somcp-tag-suggest" data-somcp-host="{$somcp_host|escape:'html':'UTF-8'}">+ {$somcp_host|escape:'html':'UTF-8'} <span class="text-muted">{$somcp_client|escape:'html':'UTF-8'}</span></button>
                            {/foreach}
                        </p>
                    </div>
                </div>
            </div>
            <div class="panel-footer">
                <button type="submit" form="somcp-settings" name="submitSomcpSettings" value="1" class="btn btn-default pull-right">
                    <i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}
                </button>
            </div>
        </div>
    </div>

    {* The chat built into the back office. Same panels and table as the
       Connected assistants tab, and the Edit button of PrestaShop's own lists,
       so the two tabs read as one family. *}
    <div class="somcp-pane" id="somcp-pane-assistant" data-somcp-pane="assistant" role="tabpanel"{if $somcp_pane !== 'assistant'} hidden{/if}>
    {* Shown on every visit to the tab: the assistant ships before it is finished,
       and a merchant must know that before relying on it. *}
    <div class="alert alert-warning">{l s='In development: the built-in assistant is unstable and may change or stop working without notice, and its consumption can be somewhat high.' d='Modules.Somcp.Admin'}</div>
    {if !$somcp_assistant_ready}
        <div class="alert alert-warning">{l s='The files of the assistant are missing from this copy of the module. Install the module from its release zip.' d='Modules.Somcp.Admin'}</div>
    {/if}

    {if $somcp_assistant_edit}
        <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal">
            <input type="hidden" name="id_assistant" value="{$somcp_assistant_edit.id_assistant|intval}">
            <div class="panel">
                <div class="panel-heading">
                    {if $somcp_assistant_edit.id_assistant}{l s='Edit the assistant' d='Modules.Somcp.Admin'}{else}{l s='Add an assistant' d='Modules.Somcp.Admin'}{/if}
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3 required">{l s='Assistant' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-6">
                        <select name="somcp_assistant_provider" class="form-control" data-somcp-provider>
                        {foreach from=$somcp_assistant_providers key=providerId item=provider}
                            <option value="{$providerId|escape:'html':'UTF-8'}"{if $somcp_assistant_edit.provider === $providerId} selected{/if}>{$provider.label|escape:'html':'UTF-8'}</option>
                        {/foreach}
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3{if !$somcp_assistant_edit.has_key} required{/if}">{l s='API key' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-6">
                        <input type="password" name="somcp_assistant_key" class="form-control" autocomplete="off" value=""{if !$somcp_assistant_edit.has_key} required{/if}>
                        <p class="help-block">
                            {if $somcp_assistant_edit.has_key}{l s='Leave empty to keep the key already saved.' d='Modules.Somcp.Admin'}{/if}
                            {l s='The key is stored encrypted on your shop and only sent to the provider you picked.' d='Modules.Somcp.Admin'}
                        </p>
                        <p class="help-block">
                        {foreach from=$somcp_assistant_providers key=providerId item=provider name=keys}
                            <a href="{$provider.key_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{$provider.label|escape:'html':'UTF-8'}</a>{if !$smarty.foreach.keys.last} &middot; {/if}
                        {/foreach}
                        </p>
                    </div>
                </div>
                {* A chat assistant runs the default model chosen below; the
                   Economy, Balanced and Powerful levels are gone. One saved
                   before with such a level opens here as a chat assistant,
                   its model the one it resolved to. *}
                {assign var=somcp_edit_model value=$somcp_assistant_edit.model}
                {if !$somcp_edit_model && $somcp_assistant_edit.level !== 'image'}{assign var=somcp_edit_model value=$somcp_assistant_edit.resolved_model|default:''}{/if}
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Use' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-6">
                        <div class="radio"><label><input type="radio" name="somcp_assistant_level" value="custom" data-somcp-custom-level{if $somcp_assistant_edit.level !== 'image'} checked{/if}> <strong>{l s='Chat' d='Modules.Somcp.Admin'}</strong> - {l s='answers in the chat and acts on the shop, with the default model chosen below' d='Modules.Somcp.Admin'}</label></div>
                        {* Only for the providers that make images. Hidden, not
                           removed, when another provider is picked: the server
                           refuses it for them anyway. *}
                        <div class="radio" data-somcp-image-level="{$somcp_assistant_image_providers|escape:'html':'UTF-8'}"><label><input type="radio" name="somcp_assistant_level" value="image"{if $somcp_assistant_edit.level === 'image'} checked{/if}> <strong>{l s='Images' d='Modules.Somcp.Admin'}</strong> - {l s='creates pictures; it never leads the chat, the default assistant asks it for them' d='Modules.Somcp.Admin'}</label></div>
                    </div>
                </div>
                {* The list is the one the provider returned for the saved key; a
                   stored model no longer listed stays selectable so editing
                   another field never loses it. No key yet, no list - the hint
                   says to save a working key first. *}
                <div class="form-group" data-somcp-custom-model{if $somcp_assistant_edit.level === 'image'} style="display:none"{/if}>
                    <label class="control-label col-lg-3">{l s='Default model' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Each new conversation starts with this model; it can be changed in the chat for one conversation. The list comes from your provider.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        {if $somcp_assistant_models || $somcp_edit_model}
                            <select name="somcp_assistant_model" class="form-control">
                                {if $somcp_edit_model && !in_array($somcp_edit_model, $somcp_assistant_models)}
                                    <option value="{$somcp_edit_model|escape:'html':'UTF-8'}" selected>{$somcp_edit_model|escape:'html':'UTF-8'}</option>
                                {/if}
                                {foreach from=$somcp_assistant_models item=model}
                                    <option value="{$model|escape:'html':'UTF-8'}"{if $model === $somcp_edit_model} selected{/if}>{$model|escape:'html':'UTF-8'}</option>
                                {/foreach}
                            </select>
                        {else}
                            <input type="hidden" name="somcp_assistant_model" value="">
                            <p class="help-block">{l s='Save this assistant with a working key first, then edit it to choose a model here.' d='Modules.Somcp.Admin'}</p>
                        {/if}
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Role' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='For example: SEO and product pages. Optional: with one assistant switched on, it does everything. With several, the default one hands each the work of its role.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        <input type="text" name="somcp_assistant_role" class="form-control" maxlength="255" value="{$somcp_assistant_edit.role|escape:'html':'UTF-8'}">
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Monthly cap for this assistant' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Tokens it may use in a month, counted on each shop. A powerful model deserves a lower cap than an economy one. 0 for no cap of its own.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        <div class="input-group fixed-width-xl">
                            <input type="number" min="0" step="1000" name="somcp_assistant_token_cap" class="form-control" value="{$somcp_assistant_edit.token_cap|intval}">
                            <span class="input-group-addon">{l s='tokens' d='Modules.Somcp.Admin'}</span>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Active' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='On No, this assistant answers nobody. When it is the one of the chatbot, the chat also leaves your shop until you switch it on again.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" name="somcp_assistant_active" id="somcp_assistant_active_on" value="1"{if $somcp_assistant_edit.active} checked{/if}>
                            <label for="somcp_assistant_active_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" name="somcp_assistant_active" id="somcp_assistant_active_off" value="0"{if !$somcp_assistant_edit.active} checked{/if}>
                            <label for="somcp_assistant_active_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
                <div class="panel-footer">
                    <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}"><i class="process-icon-cancel"></i> {l s='Cancel' d='Modules.Somcp.Admin'}</a>
                    <button type="submit" name="submitSomcpAssistant" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                </div>
            </div>
        </form>
    {/if}

    {* A local assistant: an AI on the merchant's computer, reached through
       O'So AI Relay. While it pairs, a progress bar follows the relay: the code
       to type, then the relay testing the AI, then the model to choose. Each
       step is checked on its own every few seconds (data-somcp-relay-*):
       nothing to click while it waits, and Retry only once a check gave up. *}
    {if $somcp_local}
        <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal">
            <input type="hidden" name="id_assistant" value="{$somcp_local.assistant.id_assistant|intval}">
            <input type="hidden" name="id_relay" value="{if $somcp_local.relay}{$somcp_local.relay.id_relay|intval}{else}0{/if}">
            <div class="panel">
                <div class="panel-heading">
                    <i class="icon-desktop"></i>
                    {if $somcp_local.assistant.id_assistant}{l s='Edit the local assistant' d='Modules.Somcp.Admin'}{else}{l s='Add a local assistant' d='Modules.Somcp.Admin'}{/if}
                    {if $somcp_local.relay && $somcp_local.relay.paired}
                        {if $somcp_local.online}<span class="badge badge-success">{l s='Online' d='Modules.Somcp.Admin'}</span>{else}<span class="badge badge-danger">{l s='Offline' d='Modules.Somcp.Admin'}</span>{/if}
                    {/if}
                </div>
            {if $somcp_local.step === 'lost'}
                <p class="alert alert-danger">{l s='The relay of this assistant was unlinked. Remove the assistant, then add it again.' d='Modules.Somcp.Admin'}</p>
                <div class="panel-footer">
                    <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}"><i class="process-icon-cancel"></i> {l s='Cancel' d='Modules.Somcp.Admin'}</a>
                </div>
            {else}
                {if $somcp_local.step === 'pairing'}
                    {assign var=stage value=$somcp_local.stage}
                    <p>{l s='A local assistant answers with an AI running on your own computer: Ollama, LM Studio or any software that speaks the OpenAI API. Your conversations and your shop data go to your computer, not to an AI company, and there is no key to pay for.' d='Modules.Somcp.Admin'}</p>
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
                                <div><strong>{l s='Choose the model' d='Modules.Somcp.Admin'}</strong></div>
                            </li>
                        </ol>
                    </div>
                {elseif $somcp_local.relay.software}
                    <p>{l s='The relay is linked to %software%.' sprintf=['%software%' => ($somcp_local.relay.software|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</p>
                {/if}
                {if $somcp_local.step === 'edit' || $somcp_local.stage === 'ready'}
                <div class="form-group">
                    <label class="control-label col-lg-3 required">{l s='Model' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Only the models that passed the relay tool test are offered: a model that cannot call tools cannot act on your shop.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        {if $somcp_local.models}
                        <select name="somcp_assistant_model" class="form-control" required>
                        {foreach from=$somcp_local.models item=model}
                            <option value="{$model|escape:'html':'UTF-8'}"{if $model === $somcp_local.assistant.model} selected{/if}>{$model|escape:'html':'UTF-8'}</option>
                        {/foreach}
                        </select>
                        {else}
                        <input type="hidden" name="somcp_assistant_model" value="">
                        {/if}
                        {if $somcp_local.assistant.model && !in_array($somcp_local.assistant.model, $somcp_local.models)}
                            <p class="help-block text-danger">{l s='The model %model% no longer passes the relay tool test: pick another one.' sprintf=['%model%' => ($somcp_local.assistant.model|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</p>
                        {/if}
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Role' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='For example: SEO and product pages. Optional: with one assistant switched on, it does everything. With several, the default one hands each the work of its role.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        <input type="text" name="somcp_assistant_role" class="form-control" maxlength="255" value="{$somcp_local.assistant.role|escape:'html':'UTF-8'}">
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Monthly cap for this assistant' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Tokens it may use in a month, counted on each shop. A powerful model deserves a lower cap than an economy one. 0 for no cap of its own.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        <div class="input-group fixed-width-xl">
                            <input type="number" min="0" step="1000" name="somcp_assistant_token_cap" class="form-control" value="{$somcp_local.assistant.token_cap|intval}">
                            <span class="input-group-addon">{l s='tokens' d='Modules.Somcp.Admin'}</span>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Active' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='On No, this assistant answers nobody. When it is the one of the chatbot, the chat also leaves your shop until you switch it on again.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" name="somcp_assistant_active" id="somcp_local_active_on" value="1"{if $somcp_local.assistant.active} checked{/if}>
                            <label for="somcp_local_active_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" name="somcp_assistant_active" id="somcp_local_active_off" value="0"{if !$somcp_local.assistant.active} checked{/if}>
                            <label for="somcp_local_active_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
                {/if}
                <div class="panel-footer">
                    <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}"><i class="process-icon-cancel"></i> {l s='Cancel' d='Modules.Somcp.Admin'}</a>
                {if ($somcp_local.step === 'edit' && $somcp_local.models) || $somcp_local.stage === 'ready'}
                    <button type="submit" name="submitSomcpLocalAssistant" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                {/if}
                </div>
            {/if}
            </div>
        </form>
    {/if}

        <div class="panel">
            <div class="panel-heading"><i class="icon-comments"></i> {l s='Your assistants' d='Modules.Somcp.Admin'} <span class="somcp-foot text-muted">- {l s='Powered by' d='Modules.Somcp.Admin'} <a href="https://github.com/neuron-core/neuron-ai" target="_blank" rel="noopener noreferrer">Neuron AI</a></span> <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The chat opens with the button at the top right of every back office page. It acts with the rights of the employee signed in and asks for approval before any change. One assistant switched on does everything; with several, each takes its role.' d='Modules.Somcp.Admin'}</span></span></div>
        {* A group or a shop uses the assistants of the level above until it is
           given its own: checking the box copies them here, keys included;
           unchecking it removes this level's and goes back to those above. *}
        {if $somcp_inheritable}
            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="somcp-inherit" data-somcp-assistants-level>
                <label>
                    <input type="checkbox" value="1" data-somcp-assistants-own data-somcp-question="{l s='Use the assistants inherited from above again? The assistants of this level are removed.' d='Modules.Somcp.Admin'}"{if $somcp_assistants_own} checked{/if}{if !$somcp_assistants_own && !$somcp_assistants} disabled{/if}>
                    {l s='Value of its own here' d='Modules.Somcp.Admin'}
                </label>
                {if !$somcp_assistants_own}
                    <span class="text-muted">
                        {if $somcp_assistants_source === 'group'}{l s='inherited from the group' d='Modules.Somcp.Admin'}
                        {elseif $somcp_assistants_source === 'global'}{l s='inherited from all shops' d='Modules.Somcp.Admin'}
                        {else}{l s='module default' d='Modules.Somcp.Admin'}{/if}
                    </span>
                {/if}
                <input type="hidden" name="{if $somcp_assistants_own}submitSomcpAssistantInherit{else}submitSomcpAssistantOwn{/if}" value="1">
            </form>
        {/if}
        {if $somcp_assistants}
            <table class="table">
                <thead>
                    <tr>
                        <th>{l s='Assistant' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Role' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Model' d='Modules.Somcp.Admin'}</th>
                        <th class="text-right">{l s='This month' d='Modules.Somcp.Admin'}</th>
                        <th class="text-center">{l s='Active' d='Modules.Somcp.Admin'}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                {foreach from=$somcp_assistants item=assistant}
                    <tr>
                        <td>
                            {$assistant.label|escape:'html':'UTF-8'}
                            {if $assistant.is_default}<span class="badge badge-info">{l s='Default' d='Modules.Somcp.Admin'}</span>{/if}
                            {if $assistant.local}
                                <br><small>{l s='Local' d='Modules.Somcp.Admin'} -
                                {if $assistant.online}<span class="text-success">{l s='Online' d='Modules.Somcp.Admin'}</span>{else}<span class="text-danger">{l s='Offline' d='Modules.Somcp.Admin'}</span>{/if}</small>
                            {/if}
                        </td>
                        <td>{if $assistant.role}{$assistant.role|escape:'html':'UTF-8'}{else}<span class="text-muted">{l s='Everything' d='Modules.Somcp.Admin'}</span>{/if}</td>
                        <td>
                            {if $assistant.level === 'image'}{l s='Images' d='Modules.Somcp.Admin'} - {/if}
                            {if $assistant.model}<code>{$assistant.model|escape:'html':'UTF-8'}</code>
                            {elseif $assistant.resolved_model}<code>{$assistant.resolved_model|escape:'html':'UTF-8'}</code>
                            {else}<span class="text-muted">{l s='not checked yet' d='Modules.Somcp.Admin'}</span>{/if}
                        </td>
                        <td class="text-right">
                            {if isset($somcp_assistant_tokens[$assistant.id_assistant])}{$somcp_assistant_tokens[$assistant.id_assistant]|escape:'html':'UTF-8'}{else}0{/if}{if $assistant.token_cap} / {$assistant.token_cap_label|escape:'html':'UTF-8'}{/if} {l s='tokens' d='Modules.Somcp.Admin'}
                            <br><small class="text-muted">{l s='about' d='Modules.Somcp.Admin'} ${if isset($somcp_assistant_costs[$assistant.id_assistant])}{$somcp_assistant_costs[$assistant.id_assistant]|floatval|string_format:'%.4f'}{else}0.0000{/if}</small>
                        </td>
                        <td class="text-center">
                            {if $assistant.active}<i class="icon-check text-success"></i>{else}<i class="icon-remove text-danger"></i>{/if}
                        </td>
                        <td class="text-right">
                        {if $somcp_assistants_own}
                            <div class="btn-group-action">
                                <div class="btn-group pull-right">
                                    <a class="edit btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_assistant_edit={$assistant.id_assistant|intval}" title="{l s='Edit' d='Modules.Somcp.Admin'}">
                                        <i class="icon-pencil"></i> {l s='Edit' d='Modules.Somcp.Admin'}
                                    </a>
                                    <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown">
                                        <i class="icon-caret-down"></i>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li>
                                            <a href="#" data-somcp-post="submitSomcpAssistantTest" data-somcp-id="{$assistant.id_assistant|intval}">
                                                <i class="icon-refresh"></i> {if $assistant.local}{l s='Test the connection' d='Modules.Somcp.Admin'}{else}{l s='Test the key' d='Modules.Somcp.Admin'}{/if}
                                            </a>
                                        </li>
                                    {if !$assistant.is_default && $assistant.level !== 'image'}
                                        <li>
                                            <a href="#" data-somcp-post="submitSomcpAssistantDefault" data-somcp-id="{$assistant.id_assistant|intval}">
                                                <i class="icon-star"></i> {l s='Make default' d='Modules.Somcp.Admin'}
                                            </a>
                                        </li>
                                    {/if}
                                        <li class="divider"></li>
                                        <li>
                                            <a href="#" class="delete" data-somcp-post="submitSomcpAssistantDelete" data-somcp-id="{$assistant.id_assistant|intval}" data-somcp-question="{l s='Remove this assistant?' d='Modules.Somcp.Admin'}">
                                                <i class="icon-trash"></i> {l s='Remove' d='Modules.Somcp.Admin'}
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        {/if}
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        {else}
            <p class="text-muted">{l s='No assistant yet. Add one with your own API key to get the chat.' d='Modules.Somcp.Admin'}</p>
        {/if}
            {* One form for every row action of the list, filled by the link
               clicked: PrestaShop's lists put links in their menus, not
               buttons, and a link cannot post on its own. *}
            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" id="somcp-assistant-action" hidden>
                <input type="hidden" name="id_assistant" value="">
            </form>
            {* Under the list, not in a panel footer: a footer makes PrestaShop 9
               move the panel padding onto each child, with wider side margins
               than the tools and connected assistants panels have. *}
            {if $somcp_assistants_own}
            <div class="somcp-panel-actions">
                <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_assistant_add=1"><i class="icon-plus"></i> {l s='Add an assistant' d='Modules.Somcp.Admin'}</a>
                <a class="btn btn-default" href="{$somcp_form_action|escape:'html':'UTF-8'}&amp;somcp_local_add=1"><i class="icon-desktop"></i> {l s='Add a local assistant' d='Modules.Somcp.Admin'}</a>
            </div>
            {/if}
        </div>

        <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal">
            <div class="panel">
                <div class="panel-heading"><i class="icon-cogs"></i> {l s='Settings' d='Modules.Somcp.Admin'}</div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Employees allowed to use the built-in assistant' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The chat acts with the rights of the employee using it, never more. Administrators always have it.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        {include file='./_inherit.tpl' field='SOMCP_ASSISTANT_PROFILE'}
                        <select name="SOMCP_ASSISTANT_PROFILE" class="form-control fixed-width-xl">
                            <option value="0"{if !$somcp_assistant_profile} selected{/if}>{l s='Any employee' d='Modules.Somcp.Admin'}</option>
                            {foreach from=$somcp_profiles item=profile}
                                <option value="{$profile.id_profile|intval}"{if $somcp_assistant_profile == $profile.id_profile} selected{/if}>{$profile.name|escape:'html':'UTF-8'}</option>
                            {/foreach}
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Monthly cap, all assistants' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-6">
                        {include file='./_inherit.tpl' field='SOMCP_ASSISTANT_TOKENS'}
                        <div class="input-group fixed-width-xl">
                            <input type="number" min="0" step="1000" name="SOMCP_ASSISTANT_TOKENS" class="form-control" value="{$somcp_assistant_token_cap|intval}">
                            <span class="input-group-addon">{l s='tokens' d='Modules.Somcp.Admin'}</span>
                        </div>
                        <p class="help-block">
                            {l s='This month: %tokens% tokens, counted exactly as the providers report them. The chat stops when the cap is reached, on each shop. 0 for no cap.' sprintf=['%tokens%' => $somcp_assistant_used] d='Modules.Somcp.Admin'}
                            {if $somcp_assistant_cached}{l s='Of these, %cached% were read back from the provider\'s cache, which bills them for less.' sprintf=['%cached%' => $somcp_assistant_cached] d='Modules.Somcp.Admin'}{/if}
                            {l s='About $%spent%, estimated from the public prices of each provider: a token does not cost the same with every model.' sprintf=['%spent%' => ($somcp_assistant_spent|string_format:'%.4f')] d='Modules.Somcp.Admin'}
                        </p>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Instructions for the shop' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Added to every conversation, for every assistant. For example: how to address customers, delivery times, house style.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        {include file='./_inherit.tpl' field='SOMCP_ASSISTANT_INSTRUCTIONS'}
                        <textarea name="SOMCP_ASSISTANT_INSTRUCTIONS" class="form-control" rows="4" maxlength="4000">{$somcp_assistant_instructions|escape:'html':'UTF-8'}</textarea>
                    </div>
                </div>
                {* Web search for the assistants that cannot run one beside the
                   shop's tools: a Claude or Gemini assistant lends its key.
                   Greyed while there is nobody to lend or nobody to lend to;
                   the PHP side ignores it then too. *}
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Web search' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Claude and Gemini search the web on their own. Pick one of them to search for the other assistants too, with its key: its searches count in its tokens.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        {include file='./_inherit.tpl' field='SOMCP_ASSISTANT_SEARCH'}
                        <select name="SOMCP_ASSISTANT_SEARCH" class="form-control"{if !$somcp_search_useful} disabled data-somcp-locked{/if}>
                            <option value="">{l s='Off' d='Modules.Somcp.Admin'}</option>
                            {foreach from=$somcp_search_lenders key=id item=label}
                                <option value="{$id|escape:'html':'UTF-8'}"{if $id === $somcp_search_provider} selected{/if}>{$label|escape:'html':'UTF-8'}</option>
                            {/foreach}
                        </select>
                        {if !$somcp_search_useful}
                            <p class="help-block">{l s='Available once a Claude or Gemini assistant and an assistant of another provider are both set up.' d='Modules.Somcp.Admin'}</p>
                        {/if}
                    </div>
                </div>
                {* Long-term memory: a switch, then a provider. Providers already
                   set up for the chat lend their key, so nothing is asked twice;
                   Voyage does embeddings only and shows a key field of its own
                   when picked. The whole block hides when the switch is off. *}
                {* The switch, the provider and the key are one setting across
                   levels, so one box governs the three groups. *}
                <div data-somcp-setting>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Memory' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Lets the assistant remember past conversations and recall them later, each one kept to the employee who had it. It embeds them with a provider - a chat provider you already set up, or Voyage - and is billed for that. Off by default.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-6">
                        {include file='./_inherit.tpl' field='SOMCP_EMB_ON'}
                        <span class="switch prestashop-switch fixed-width-lg" data-somcp-memory-switch>
                            <input type="radio" name="SOMCP_EMB_ON" id="somcp_emb_on" value="1"{if $somcp_memory_on} checked{/if}>
                            <label for="somcp_emb_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" name="SOMCP_EMB_ON" id="somcp_emb_off" value="0"{if !$somcp_memory_on} checked{/if}>
                            <label for="somcp_emb_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                        {if $somcp_memory_on && !$somcp_memory_works}
                            <p class="help-block text-danger">{l s='The memory is switched on but does not work: its embeddings provider has no key any more. Choose a provider below and save.' d='Modules.Somcp.Admin'}</p>
                        {/if}
                    </div>
                </div>
                <div class="form-group" data-somcp-memory-block{if !$somcp_memory_on} style="display:none"{/if}>
                    <label class="control-label col-lg-3">{l s='Embeddings provider' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-6">
                        {if $somcp_memory_selectable}
                            <select name="SOMCP_EMB_PROVIDER" class="form-control" data-somcp-memory-provider>
                                {foreach from=$somcp_memory_selectable key=id item=provider}
                                    <option value="{$id|escape:'html':'UTF-8'}" data-key-url="{$provider.key_url|escape:'html':'UTF-8'}"{if $provider.special} data-somcp-special{/if}{if $id === $somcp_memory_provider} selected{/if}>{$provider.label|escape:'html':'UTF-8'}{if $provider.special} ({l s='special provider for the memory' d='Modules.Somcp.Admin'}){/if}</option>
                                {/foreach}
                            </select>
                            <p class="help-block">{l s='The chat providers already set up lend their key. Voyage is embeddings only, so it asks for its own key below.' d='Modules.Somcp.Admin'}</p>
                        {else}
                            <p class="help-block">{l s='Set up a chat assistant first (OpenAI, Gemini, Mistral or Cohere), or pick Voyage, to give the memory a key.' d='Modules.Somcp.Admin'}</p>
                        {/if}
                    </div>
                </div>
                <div class="form-group" data-somcp-memory-key style="display:none">
                    <label class="control-label col-lg-3">{l s='Voyage key' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-6">
                        <input type="password" name="SOMCP_EMB_KEY" class="form-control" autocomplete="new-password" value=""{if $somcp_memory_has_own_key} placeholder="{l s='A key is saved. Leave empty to keep it.' d='Modules.Somcp.Admin' js=1}"{/if}>
                        <p class="help-block">{l s='Get a key at' d='Modules.Somcp.Admin'} <a href="https://dashboard.voyageai.com" target="_blank" rel="noopener">dashboard.voyageai.com</a>. {l s='Stored encrypted. Leave empty to keep the saved one.' d='Modules.Somcp.Admin'}</p>
                    </div>
                </div>
                </div>
                <div class="panel-footer">
                    <button type="submit" name="submitSomcpAssistantSettings" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                </div>
            </div>
        </form>

        {if $somcp_tasks}
            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal" id="somcp-scheduled-tasks">
                <div class="panel">
                    <div class="panel-heading"><i class="icon-time"></i> {l s='Scheduled tasks' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The built-in assistant runs its scheduled tasks when the host of the shop calls this address. Set your host to call it with the line for a crontab, or with a cron service: one address for the shop, whatever the number of tasks.' d='Modules.Somcp.Admin'}</span></span></div>
                    {if $somcp_tasks.late}
                        <div class="alert alert-warning">{l s='The address has not been called for more than three rhythms while a task is active: the tasks do not run. Check the line of the crontab, or the cron service, at your host.' d='Modules.Somcp.Admin'}</div>
                    {/if}
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-task-address">{l s='Address to call' d='Modules.Somcp.Admin'}</label>
                        <div class="col-lg-6">
                            <div class="input-group">
                                <input type="text" id="somcp-task-address" class="form-control" readonly value="{$somcp_tasks.address|escape:'html':'UTF-8'}">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" data-somcp-copy="somcp-task-address"><i class="icon-copy"></i> {l s='Copy' d='Modules.Somcp.Admin'}</button>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-task-crontab">{l s='Line for a crontab' d='Modules.Somcp.Admin'}</label>
                        <div class="col-lg-6">
                            <div class="input-group">
                                <input type="text" id="somcp-task-crontab" class="form-control" readonly value="{$somcp_tasks.crontab|escape:'html':'UTF-8'}">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" data-somcp-copy="somcp-task-crontab"><i class="icon-copy"></i> {l s='Copy' d='Modules.Somcp.Admin'}</button>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-task-rhythm">{l s='Call every' d='Modules.Somcp.Admin'}</label>
                        <div class="col-lg-6">
                            <select name="SOMCP_TASK_RHYTHM" id="somcp-task-rhythm" class="form-control fixed-width-xl">
                                {foreach from=$somcp_tasks.rhythms item=rhythm}
                                    <option value="{$rhythm|intval}"{if $rhythm == $somcp_tasks.rhythm} selected{/if}>{l s='%minutes% minutes' sprintf=['%minutes%' => ($rhythm|intval)] d='Modules.Somcp.Admin'}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3">{l s='Last call' d='Modules.Somcp.Admin'}</label>
                        <div class="col-lg-6">
                            <p class="form-control-static">{if $somcp_tasks.last_call}{$somcp_tasks.last_call|escape:'html':'UTF-8'}{else}{l s='Never' d='Modules.Somcp.Admin'}{/if}</p>
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" name="submitSomcpTaskRegenerate" value="1" class="btn btn-default"
                                data-somcp-confirm="{l s='The current address stops working at once, and the host will have to call the new one. Continue?' d='Modules.Somcp.Admin'}">
                            <i class="icon-refresh"></i> {l s='Regenerate the address' d='Modules.Somcp.Admin'}
                        </button>
                        <button type="submit" name="submitSomcpTaskRhythm" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                    </div>
                </div>
            </form>
        {/if}
    </div>

    <div class="somcp-pane" id="somcp-pane-chatbot" data-somcp-pane="chatbot" role="tabpanel"{if $somcp_pane !== 'chatbot'} hidden{/if}>
        {if $somcp_chatbot}
            {if $somcp_chatbot.silent === 'off'}
                <div class="alert alert-warning" id="somcp-chatbot-silent">{l s='Your customers do not see the chat: its assistant is switched off. Switch it on, or choose another one below.' d='Modules.Somcp.Admin'} <a class="alert-link" href="{$somcp_chatbot.assistants_url|escape:'html':'UTF-8'}">{l s='Built-in assistant' d='Modules.Somcp.Admin'}</a></div>
            {elseif $somcp_chatbot.silent === 'none'}
                <div class="alert alert-warning" id="somcp-chatbot-silent">{l s='Your customers do not see the chat: choose the assistant that answers them below.' d='Modules.Somcp.Admin'}</div>
            {/if}
            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="defaultForm form-horizontal" id="somcp-chatbot-settings" enctype="multipart/form-data">
                <div class="panel">
                    <div class="panel-heading"><i class="icon-comment"></i> {l s='Chatbot' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='A chat bubble on the shop that answers your customers with one of the assistants of the page Built-in assistant.' d='Modules.Somcp.Admin'}</span></span></div>
                    <div class="form-group">
                        <label class="control-label col-lg-3">{l s='Chatbot on the shop' d='Modules.Somcp.Admin'}</label>
                        <div class="col-lg-6">
                            <span class="switch prestashop-switch fixed-width-lg">
                                <input type="radio" name="SOMCP_CHATBOT_ON" id="somcp_chatbot_on" value="1"{if $somcp_chatbot.settings.on} checked{/if}>
                                <label for="somcp_chatbot_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                                <input type="radio" name="SOMCP_CHATBOT_ON" id="somcp_chatbot_off" value="0"{if !$somcp_chatbot.settings.on} checked{/if}>
                                <label for="somcp_chatbot_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                                <a class="slide-button btn"></a>
                            </span>
                        </div>
                    </div>
                    <div class="form-group" data-somcp-chatbot-models-of>
                        <label class="control-label col-lg-3" for="somcp-chatbot-assistant">{l s='Assistant' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The assistant whose key and model answer your customers. An image model cannot be chosen.' d='Modules.Somcp.Admin'}</span></span></label>
                        {* Two lists side by side: the assistant, then the model
                           that answers the customers among those this assistant
                           lists. One list of models per assistant is written by
                           the server; the script only shows the one of the
                           assistant chosen, and the others are not sent. *}
                        <div class="col-lg-3">
                            <select name="SOMCP_CHATBOT_ASSISTANT" id="somcp-chatbot-assistant" class="form-control" data-somcp-chatbot-assistant>
                                <option value="0"{if !$somcp_chatbot.settings.id_assistant} selected{/if}>{l s='None' d='Modules.Somcp.Admin'}</option>
                                {foreach from=$somcp_chatbot.assistants item=chatbot_assistant}
                                    <option value="{$chatbot_assistant.id_assistant|intval}"{if $chatbot_assistant.id_assistant == $somcp_chatbot.settings.id_assistant} selected{/if}>{$chatbot_assistant.label|escape:'html':'UTF-8'}{if !$chatbot_assistant.active} ({l s='switched off' d='Modules.Somcp.Admin'}){/if}</option>
                                {/foreach}
                            </select>
                            <p class="help-block"><a href="{$somcp_chatbot.add_url|escape:'html':'UTF-8'}"><i class="icon-plus"></i> {l s='Add a chatbot' d='Modules.Somcp.Admin'}</a></p>
                        </div>
                        <div class="col-lg-3">
                            {foreach from=$somcp_chatbot.assistants item=chatbot_assistant}
                                {assign var=chatbot_models_on value=($chatbot_assistant.id_assistant == $somcp_chatbot.settings.id_assistant)}
                                <select name="SOMCP_CHATBOT_MODEL" class="form-control" aria-label="{l s='Model' d='Modules.Somcp.Admin'}" data-somcp-chatbot-models="{$chatbot_assistant.id_assistant|intval}"{if $chatbot_assistant.ask_url} data-somcp-chatbot-ask="{$chatbot_assistant.ask_url|escape:'html':'UTF-8'}"{/if}{if !$chatbot_models_on} hidden disabled{/if}>
                                    <option value=""{if !$chatbot_models_on || !$somcp_chatbot.settings.model} selected{/if}>{if $chatbot_assistant.model}{l s='The model of the assistant (%model%)' sprintf=['%model%' => $chatbot_assistant.model] d='Modules.Somcp.Admin'}{else}{l s='The model of the assistant' d='Modules.Somcp.Admin'}{/if}</option>
                                    {foreach from=$chatbot_assistant.models item=chatbot_model}
                                        <option value="{$chatbot_model|escape:'html':'UTF-8'}"{if $chatbot_models_on && $chatbot_model == $somcp_chatbot.settings.model} selected{/if}>{$chatbot_model|escape:'html':'UTF-8'}</option>
                                    {/foreach}
                                </select>
                            {/foreach}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-name">{l s='Name' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The name your customers see at the top of the bubble.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <input type="text" name="SOMCP_CHATBOT_NAME" id="somcp-chatbot-name" class="form-control" maxlength="{$somcp_chatbot.name_max|intval}" value="{$somcp_chatbot.settings.name|escape:'html':'UTF-8'}">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-subtitle">{l s='Line under the name' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The words under the name at the top of the bubble, written once per language: Automatic assistant until you change them.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            {include file='./_lang.tpl' lang_tag='input' lang_name='SOMCP_CHATBOT_SUBTITLE' lang_id='somcp-chatbot-subtitle' lang_values=$somcp_chatbot.form.texts.subtitle lang_max=$somcp_chatbot.label_max lang_rows=0 lang_label=''}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-notice">{l s='Line at the bottom of the chat' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The sentence under the field where your customers write, once per language. In your words, it must still tell them that the answers are automatic. Emptied, it is the one of the module again.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            {include file='./_lang.tpl' lang_tag='input' lang_name='SOMCP_CHATBOT_NOTICE' lang_id='somcp-chatbot-notice' lang_values=$somcp_chatbot.form.texts.notice lang_max=$somcp_chatbot.notice_max lang_rows=0 lang_label=''}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-icon">{l s='Icon' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The picture on the button and beside each answer. Pick a drawing or the logo of the assistant that answers, or send your own: a JPEG, PNG, GIF or WebP picture of 512 KB at most, square for the best result. Yours is shown while you keep it.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            {* The faces of the module: one is always chosen, and
                               shows while the merchant keeps no picture of his own. *}
                            <div class="nv-faces" role="radiogroup" aria-label="{l s='Icon' d='Modules.Somcp.Admin'}">
                                {foreach from=$somcp_chatbot.faces item=face}
                                    <label class="nv-face-pick" title="{$face.label|escape:'html':'UTF-8'}">
                                        <input type="radio" name="SOMCP_CHATBOT_FACE" value="{$face.name|escape:'html':'UTF-8'}"{if $somcp_chatbot.settings.design.face == $face.name} checked{/if}>
                                        <img src="{$face.url|escape:'html':'UTF-8'}" alt="{$face.label|escape:'html':'UTF-8'}" width="48" height="48" class="nv-face">
                                    </label>
                                {/foreach}
                            </div>
                            {if $somcp_chatbot.settings.design.icon}
                                <p class="nv-face-own"><img src="{$somcp_chatbot.settings.design.icon|escape:'html':'UTF-8'}" alt="" width="48" height="48" class="nv-face"> <span>{l s='Your picture, shown instead of the one chosen above.' d='Modules.Somcp.Admin'}</span></p>
                                <div class="checkbox"><label><input type="checkbox" name="SOMCP_CHATBOT_ICON_REMOVE" value="1"> {l s='Remove this icon' d='Modules.Somcp.Admin'}</label></div>
                            {/if}
                            {* The browser's own control is hidden: a field shows the
                               file chosen and a button opens the dialog. *}
                            <div class="input-group nv-file-pick">
                                <input type="text" class="form-control" readonly data-nv-file-name="somcp-chatbot-icon" placeholder="{l s='No file chosen' d='Modules.Somcp.Admin'}" aria-label="{l s='Icon' d='Modules.Somcp.Admin'}">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" data-nv-file-browse="somcp-chatbot-icon">{l s='Browse' d='Modules.Somcp.Admin'}</button>
                                </span>
                            </div>
                            <input type="file" name="SOMCP_CHATBOT_ICON" id="somcp-chatbot-icon" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3">{l s='Instructions' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Who the chatbot is, how it speaks and what it should know, in your words. Each subject has its own block.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <p class="form-control-static" id="somcp-chatbot-blocks-summary">
                                {foreach from=$somcp_chatbot.blocks item=chatbot_block}
                                    <span class="badge{if $chatbot_block.value !== ''} badge-success{/if}">{if $chatbot_block.value !== ''}<i class="icon-check" aria-hidden="true"></i> {/if}{$chatbot_block.label|escape:'html':'UTF-8'}{if $chatbot_block.value === ''} - {l s='empty' d='Modules.Somcp.Admin'}{/if}</span>
                                {/foreach}
                            </p>
                            <button type="button" class="btn btn-default" data-somcp-dialog-open="somcp-chatbot-blocks"><i class="icon-pencil" aria-hidden="true"></i> {l s='Edit' d='Modules.Somcp.Admin'}</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3">{l s='What it may do' d='Modules.Somcp.Admin'}</label>
                        <div class="col-lg-6">
                            {foreach from=$somcp_chatbot.settings.services key=service item=service_on}
                                <div class="form-group">
                                    <span class="switch prestashop-switch fixed-width-lg">
                                        <input type="radio" name="SOMCP_CHATBOT_SERVICES[{$service|escape:'html':'UTF-8'}]" id="somcp_chatbot_{$service|escape:'html':'UTF-8'}_on" value="1"{if $service_on} checked{/if}>
                                        <label for="somcp_chatbot_{$service|escape:'html':'UTF-8'}_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                                        <input type="radio" name="SOMCP_CHATBOT_SERVICES[{$service|escape:'html':'UTF-8'}]" id="somcp_chatbot_{$service|escape:'html':'UTF-8'}_off" value="0"{if !$service_on} checked{/if}>
                                        <label for="somcp_chatbot_{$service|escape:'html':'UTF-8'}_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                                        <a class="slide-button btn"></a>
                                    </span>
                                    {if $service === 'pages'}{l s='Shop pages and contact details' d='Modules.Somcp.Admin'}{elseif $service === 'products'}{l s='Search the catalogue and show products' d='Modules.Somcp.Admin'}{elseif $service === 'cart'}{l s='Read the cart and change it when the customer asks' d='Modules.Somcp.Admin'}{elseif $service === 'orders'}{l s='Read the orders of a signed-in customer' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='A customer who is signed in can ask where his order is: the chatbot reads his own orders, never those of somebody else, and changes none. Their state, their products and their parcel are then sent to the provider of your assistant, as what he writes is. A visitor is sent to the sign-in page.' d='Modules.Somcp.Admin'}</span></span>{/if}
                                </div>
                            {/foreach}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3">{l s='Buttons of a product card' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The buttons under each product the chatbot shows, in the order of this list. A button that would do nothing for a product, such as Add to cart for one out of stock, is left out of its card.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <table class="table" data-somcp-card-buttons>
                                <tbody>
                                    {foreach from=$somcp_chatbot.card_buttons item=card_button}
                                        <tr>
                                            <td><div class="checkbox"><label><input type="checkbox" name="SOMCP_CHATBOT_CARD_BUTTONS[]" value="{$card_button.code|escape:'html':'UTF-8'}"{if $card_button.on} checked{/if}> {$card_button.label|escape:'html':'UTF-8'}</label></div></td>
                                            <td class="text-right">
                                                <button type="button" class="btn btn-default btn-sm" data-somcp-move="up" title="{l s='Move up' d='Modules.Somcp.Admin'}" aria-label="{l s='Move up' d='Modules.Somcp.Admin'}"><i class="icon-chevron-up" aria-hidden="true"></i></button>
                                                <button type="button" class="btn btn-default btn-sm" data-somcp-move="down" title="{l s='Move down' d='Modules.Somcp.Admin'}" aria-label="{l s='Move down' d='Modules.Somcp.Admin'}"><i class="icon-chevron-down" aria-hidden="true"></i></button>
                                            </td>
                                        </tr>
                                    {/foreach}
                                </tbody>
                            </table>
                            <p class="help-block" data-somcp-card-none{if $somcp_chatbot.settings.card_buttons} hidden{/if}>{l s='A card then only opens the product.' d='Modules.Somcp.Admin'}</p>
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" name="submitSomcpChatbotSettings" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                    </div>
                </div>
                <div class="panel">
                    <div class="panel-heading"><i class="icon-eye-open"></i> {l s='Appearance' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='How the chat looks on your shop, whatever its theme. The three models behave the same and each keeps its own colour, side and words: try one, come back to another.' d='Modules.Somcp.Admin'}</span></span></div>
                    <div class="nv-models">
                        {foreach from=$somcp_chatbot.models key=chatbot_model item=chatbot_model_words}
                            {assign var=chatbot_look value=$somcp_chatbot.settings.design.looks[$chatbot_model]}
                            <div class="nv-model{if $somcp_chatbot.settings.design.model === $chatbot_model} is-used{/if}">
                                <div class="nv-model-sketch is-{$chatbot_model|escape:'html':'UTF-8'}{if $chatbot_look.side === 'left'} is-left{/if}" data-nv-colour="{$chatbot_look.colour|escape:'html':'UTF-8'}" aria-hidden="true"><span class="nv-model-chat"></span><span class="nv-model-button"></span></div>
                                <div class="nv-model-text">
                                    <strong>{$chatbot_model_words.name|escape:'html':'UTF-8'}{if $somcp_chatbot.settings.design.model === $chatbot_model} <span class="badge badge-success">{l s='In use' d='Modules.Somcp.Admin'}</span>{/if}</strong>
                                    <small>{$chatbot_model_words.text|escape:'html':'UTF-8'}</small>
                                </div>
                                <div class="nv-model-actions">
                                    {if $somcp_chatbot.settings.design.model !== $chatbot_model}
                                        <button type="submit" form="somcp-chatbot-model" name="SOMCP_CHATBOT_MODEL" value="{$chatbot_model|escape:'html':'UTF-8'}" class="btn btn-primary">{l s='Apply' d='Modules.Somcp.Admin'}</button>
                                    {/if}
                                    <button type="button" class="btn btn-default" data-somcp-dialog-open="somcp-chatbot-look-{$chatbot_model|escape:'html':'UTF-8'}"><i class="icon-pencil"></i> {l s='Edit' d='Modules.Somcp.Admin'}</button>
                                </div>
                            </div>
                        {/foreach}
                    </div>
                </div>
                <div class="panel">
                    <div class="panel-heading"><i class="icon-comments"></i> {l s='Welcome' d='Modules.Somcp.Admin'}</div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-welcome-title">{l s='Title and sentence' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='What a customer reads when the chat opens, before the first message: a title, then a sentence. Written once per language, each already holding the words of the module. Empty: those words again.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            {include file='./_lang.tpl' lang_tag='input' lang_name='SOMCP_CHATBOT_WELCOME_TITLE' lang_id='somcp-chatbot-welcome-title' lang_values=$somcp_chatbot.form.texts.welcome_title lang_max=$somcp_chatbot.welcome_title_max lang_rows=0 lang_label=''}
                            {capture assign=chatbot_welcome_label}{l s='Welcome' d='Modules.Somcp.Admin'}{/capture}
                            {include file='./_lang.tpl' lang_tag='textarea' lang_name='SOMCP_CHATBOT_WELCOME_TEXT' lang_id='' lang_values=$somcp_chatbot.form.texts.welcome_text lang_max=$somcp_chatbot.welcome_text_max lang_rows=2 lang_label=$chatbot_welcome_label}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-questions">{l s='Questions to start from' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The questions a customer can pick when the chat opens, one per line, four at most. Empty: the questions of the module, in the language of the visitor.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            {include file='./_lang.tpl' lang_tag='textarea' lang_name='SOMCP_CHATBOT_QUESTIONS' lang_id='somcp-chatbot-questions' lang_values=$somcp_chatbot.form.questions lang_max=0 lang_rows=$somcp_chatbot.questions_max lang_label=''}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-welcome-customer">{l s='Title for a signed-in customer' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{$somcp_chatbot.customer_tip|escape:'html':'UTF-8'}</span></span></label>
                        <div class="col-lg-6">
                            {include file='./_lang.tpl' lang_tag='input' lang_name='SOMCP_CHATBOT_WELCOME_CUSTOMER' lang_id='somcp-chatbot-welcome-customer' lang_values=$somcp_chatbot.form.texts.welcome_customer lang_max=$somcp_chatbot.welcome_title_max lang_rows=0 lang_label=''}
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-birthday">{l s='Birthday message' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{$somcp_chatbot.birthday_tip|escape:'html':'UTF-8'}</span></span></label>
                        <div class="col-lg-6">
                            {include file='./_lang.tpl' lang_tag='textarea' lang_name='SOMCP_CHATBOT_BIRTHDAY_TEXT' lang_id='somcp-chatbot-birthday' lang_values=$somcp_chatbot.form.texts.birthday_text lang_max=$somcp_chatbot.welcome_text_max lang_rows=2 lang_label=''}
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" name="submitSomcpChatbotSettings" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                    </div>
                </div>
                <div class="panel">
                    <div class="panel-heading"><i class="icon-group"></i> {l s='Customers' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Who gets the chat, by customer group. A customer is counted in his default group, a visitor who is not signed in in the group of visitors. A group without a limit of its own follows Tokens per customer of the block Limits.' d='Modules.Somcp.Admin'}</span></span></div>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{l s='Customer group' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='Chat' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='Tokens per customer, over 24 hours' d='Modules.Somcp.Admin'}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            {foreach from=$somcp_chatbot.groups item=chatbot_group}
                                <tr>
                                    <td>{$chatbot_group.name|escape:'html':'UTF-8'}</td>
                                    <td>{if $chatbot_group.on}<span class="badge badge-success">{l s='Yes' d='Modules.Somcp.Admin'}</span>{else}<span class="badge badge-danger">{l s='No' d='Modules.Somcp.Admin'}</span>{/if}</td>
                                    <td>{if !$chatbot_group.on}-{elseif $chatbot_group.tokens === null}{l s='The limit of the page' d='Modules.Somcp.Admin'}{elseif $chatbot_group.tokens === 0}{l s='No limit' d='Modules.Somcp.Admin'}{else}{$chatbot_group.tokens|intval}{/if}</td>
                                    <td class="text-right"><button type="button" class="btn btn-default" data-somcp-dialog-open="somcp-chatbot-group-{$chatbot_group.id_group|intval}"><i class="icon-pencil"></i> {l s='Edit' d='Modules.Somcp.Admin'}</button></td>
                                </tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
                <div class="panel">
                    <div class="panel-heading"><i class="icon-dashboard"></i> {l s='Limits' d='Modules.Somcp.Admin'}</div>
                    <div class="form-group">
                        <label class="control-label col-lg-3">{l s='Tokens' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Once a limit is reached, the chatbot stops answering and the bubble sends your customers to the contact page. The monthly caps of the page Built-in assistant still apply.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <div class="form-group">
                                <label for="somcp-chatbot-tokens-conversation">{l s='Tokens per conversation' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The most one conversation may spend, whatever its length. 0 for no limit.' d='Modules.Somcp.Admin'}</span></span></label>
                                <input type="number" name="SOMCP_CHATBOT_TOKENS_CONVERSATION" id="somcp-chatbot-tokens-conversation" class="form-control fixed-width-xl" min="0" step="1" value="{$somcp_chatbot.settings.tokens_conversation|intval}">
                                <p class="help-block">{l s='Used over the last 24 hours: %count% tokens' sprintf=['%count%' => ($somcp_chatbot.used|intval)] d='Modules.Somcp.Admin'}</p>
                            </div>
                            <div class="form-group">
                                <label for="somcp-chatbot-tokens-customer">{l s='Tokens per customer, over 24 hours' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The most one customer, or one visitor by his browser, may spend over the last 24 hours, all his conversations together. 0 for no limit.' d='Modules.Somcp.Admin'}</span></span></label>
                                <input type="number" name="SOMCP_CHATBOT_TOKENS_CUSTOMER" id="somcp-chatbot-tokens-customer" class="form-control fixed-width-xl" min="0" step="1" value="{$somcp_chatbot.settings.tokens_customer|intval}">
                                <p class="help-block">{l s='Used over the last 24 hours: %count% tokens' sprintf=['%count%' => ($somcp_chatbot.used|intval)] d='Modules.Somcp.Admin'}</p>
                            </div>
                            <div class="form-group">
                                <label for="somcp-chatbot-tokens-shop">{l s='Tokens per day for the shop' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The most the chatbot may spend over the last 24 hours, every conversation together. 0 for no limit.' d='Modules.Somcp.Admin'}</span></span></label>
                                <input type="number" name="SOMCP_CHATBOT_TOKENS_SHOP" id="somcp-chatbot-tokens-shop" class="form-control fixed-width-xl" min="0" step="1" value="{$somcp_chatbot.settings.tokens_shop|intval}">
                                <p class="help-block">{l s='Used over the last 24 hours: %count% tokens' sprintf=['%count%' => ($somcp_chatbot.used|intval)] d='Modules.Somcp.Admin'}</p>
                            </div>
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" name="submitSomcpChatbotSettings" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                    </div>
                </div>
                <div class="panel">
                    <div class="panel-heading"><i class="icon-envelope"></i> {l s='Messages and privacy' d='Modules.Somcp.Admin'}</div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-contact">{l s='Where the messages go' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The contact of Customer Service that receives what the chatbot hands over to a person.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <select name="SOMCP_CHATBOT_CONTACT" id="somcp-chatbot-contact" class="form-control">
                                <option value="0"{if !$somcp_chatbot.settings.id_contact} selected{/if}>{l s='The first contact of the shop' d='Modules.Somcp.Admin'}</option>
                                {foreach from=$somcp_chatbot.contacts item=chatbot_contact}
                                    <option value="{$chatbot_contact.id_contact|intval}"{if $chatbot_contact.id_contact == $somcp_chatbot.settings.id_contact} selected{/if}>{$chatbot_contact.name|escape:'html':'UTF-8'}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-relay">{l s='The chatbot answers again after' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Once your team has answered a customer in Customer Service, the chatbot stays silent in that conversation and each message of the customer goes to your team. It answers again when your team has written nothing for this long.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <select name="SOMCP_CHATBOT_RELAY" id="somcp-chatbot-relay" class="form-control fixed-width-xl">
                                {foreach from=$somcp_chatbot.relay_hours item=chatbot_hours}
                                    <option value="{$chatbot_hours|intval}"{if $chatbot_hours == $somcp_chatbot.settings.relay_hours} selected{/if}>{if $chatbot_hours == 1}{l s='1 hour' d='Modules.Somcp.Admin'}{else}{l s='%hours% hours' sprintf=['%hours%' => ($chatbot_hours|intval)] d='Modules.Somcp.Admin'}{/if}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-keep">{l s='Keep the conversations' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='How long a conversation is kept after its last message, then deleted. Keep it long enough to answer a claim about an order. Twelve months at most.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <select name="SOMCP_CHATBOT_KEEP_MONTHS" id="somcp-chatbot-keep" class="form-control fixed-width-xl">
                                {foreach from=$somcp_chatbot.keep_choices item=chatbot_months}
                                    <option value="{$chatbot_months|intval}"{if $chatbot_months == $somcp_chatbot.settings.keep_months} selected{/if}>{if $chatbot_months == 1}{l s='1 month' d='Modules.Somcp.Admin'}{else}{l s='%months% months' sprintf=['%months%' => ($chatbot_months|intval)] d='Modules.Somcp.Admin'}{/if}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-lg-3" for="somcp-chatbot-privacy">{l s='Privacy policy' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The page the bubble links to so your customers know what is kept of their messages.' d='Modules.Somcp.Admin'}</span></span></label>
                        <div class="col-lg-6">
                            <select name="SOMCP_CHATBOT_PRIVACY_CMS" id="somcp-chatbot-privacy" class="form-control">
                                <option value="0"{if !$somcp_chatbot.settings.id_cms} selected{/if}>{l s='No link' d='Modules.Somcp.Admin'}</option>
                                {foreach from=$somcp_chatbot.cms item=chatbot_cms}
                                    <option value="{$chatbot_cms.id_cms|intval}"{if $chatbot_cms.id_cms == $somcp_chatbot.settings.id_cms} selected{/if}>{$chatbot_cms.title|escape:'html':'UTF-8'}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" name="submitSomcpChatbotSettings" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}</button>
                    </div>
                </div>
            </form>

            {* Apply, on the card of a model, sends this form: a form cannot
               sit inside the one above. *}
            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" id="somcp-chatbot-model">
                <input type="hidden" name="submitSomcpChatbotModel" value="1">
            </form>

            {* The instructions, a block per subject, in a window of their own. *}
            <dialog class="somcp-dialog somcp-dialog-wide" id="somcp-chatbot-blocks" aria-labelledby="somcp-chatbot-blocks-title">
                <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="modal-content form-horizontal">
                    <div class="modal-header">
                        <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                        <h4 class="modal-title" id="somcp-chatbot-blocks-title">{l s='Instructions of the chatbot' d='Modules.Somcp.Admin'}</h4>
                    </div>
                    <div class="modal-body">
                        {foreach from=$somcp_chatbot.blocks key=chatbot_block_name item=chatbot_block}
                            <div class="form-group">
                                <label class="control-label col-lg-3" for="somcp-chatbot-block-{$chatbot_block_name|escape:'html':'UTF-8'}">{$chatbot_block.label|escape:'html':'UTF-8'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{$chatbot_block.tip|escape:'html':'UTF-8'}</span></span></label>
                                <div class="col-lg-8">
                                    <textarea name="{$chatbot_block.key|escape:'html':'UTF-8'}" id="somcp-chatbot-block-{$chatbot_block_name|escape:'html':'UTF-8'}" class="form-control" rows="{if $chatbot_block_name === 'instructions'}6{else}3{/if}" maxlength="{$somcp_chatbot.instructions_max|intval}" placeholder="{$chatbot_block.example|escape:'html':'UTF-8'}">{$chatbot_block.value|escape:'html':'UTF-8'}</textarea>
                                </div>
                            </div>
                        {/foreach}
                        {* What happens to an answer that holds one of the words
                           above: under them, as it only concerns them. *}
                        <div class="form-group">
                            <label class="control-label col-lg-3">{l s='Write the answer again' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='On Yes, an answer that holds one of these words is written again before the customer sees it: one more call to the assistant, with that message alone. On No, it is shown as it is.' d='Modules.Somcp.Admin'}</span></span></label>
                            <div class="col-lg-8">
                                <span class="switch prestashop-switch fixed-width-lg">
                                    <input type="radio" name="SOMCP_CHATBOT_REWRITE" id="somcp_chatbot_rewrite_on" value="1"{if $somcp_chatbot.settings.rewrite} checked{/if}>
                                    <label for="somcp_chatbot_rewrite_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                                    <input type="radio" name="SOMCP_CHATBOT_REWRITE" id="somcp_chatbot_rewrite_off" value="0"{if !$somcp_chatbot.settings.rewrite} checked{/if}>
                                    <label for="somcp_chatbot_rewrite_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                                    <a class="slide-button btn"></a>
                                </span>
                            </div>
                        </div>
                        <div class="form-group" data-somcp-chatbot-models-of>
                            <label class="control-label col-lg-3" for="somcp-chatbot-rewrite-assistant">{l s='Written again by' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The provider and the model that write the answer again. A small model is enough and costs less. Its tokens count in its own monthly cap and in the limits of the chatbot.' d='Modules.Somcp.Admin'}</span></span></label>
                            <div class="col-lg-4">
                                <select name="SOMCP_CHATBOT_REWRITE_ASSISTANT" id="somcp-chatbot-rewrite-assistant" class="form-control" data-somcp-chatbot-assistant>
                                    <option value="0"{if !$somcp_chatbot.settings.rewrite_assistant} selected{/if}>{l s='The assistant of the chatbot' d='Modules.Somcp.Admin'}</option>
                                    {foreach from=$somcp_chatbot.assistants item=chatbot_assistant}
                                        <option value="{$chatbot_assistant.id_assistant|intval}"{if $chatbot_assistant.id_assistant == $somcp_chatbot.settings.rewrite_assistant} selected{/if}>{$chatbot_assistant.label|escape:'html':'UTF-8'}{if !$chatbot_assistant.active} ({l s='switched off' d='Modules.Somcp.Admin'}){/if}</option>
                                    {/foreach}
                                </select>
                            </div>
                            <div class="col-lg-4">
                                {foreach from=$somcp_chatbot.assistants item=chatbot_assistant}
                                    {assign var=chatbot_models_on value=($chatbot_assistant.id_assistant == $somcp_chatbot.settings.rewrite_assistant)}
                                    <select name="SOMCP_CHATBOT_REWRITE_MODEL" class="form-control" aria-label="{l s='Model' d='Modules.Somcp.Admin'}" data-somcp-chatbot-models="{$chatbot_assistant.id_assistant|intval}"{if $chatbot_assistant.ask_url} data-somcp-chatbot-ask="{$chatbot_assistant.ask_url|escape:'html':'UTF-8'}"{/if}{if !$chatbot_models_on} hidden disabled{/if}>
                                        <option value=""{if !$chatbot_models_on || !$somcp_chatbot.settings.rewrite_model} selected{/if}>{if $chatbot_assistant.model}{l s='The model of the assistant (%model%)' sprintf=['%model%' => $chatbot_assistant.model] d='Modules.Somcp.Admin'}{else}{l s='The model of the assistant' d='Modules.Somcp.Admin'}{/if}</option>
                                        {foreach from=$chatbot_assistant.models item=chatbot_model}
                                            <option value="{$chatbot_model|escape:'html':'UTF-8'}"{if $chatbot_models_on && $chatbot_model == $somcp_chatbot.settings.rewrite_model} selected{/if}>{$chatbot_model|escape:'html':'UTF-8'}</option>
                                        {/foreach}
                                    </select>
                                {/foreach}
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-somcp-dialog-close>{l s='Cancel' d='Modules.Somcp.Admin'}</button>
                        <button type="submit" name="submitSomcpChatbotBlocks" value="1" class="btn btn-primary">{l s='Save' d='Modules.Somcp.Admin'}</button>
                    </div>
                </form>
            </dialog>

            {* What is decided for a customer group, in a window of its own. *}
            {foreach from=$somcp_chatbot.groups item=chatbot_group}
                <dialog class="somcp-dialog" id="somcp-chatbot-group-{$chatbot_group.id_group|intval}" aria-labelledby="somcp-chatbot-group-{$chatbot_group.id_group|intval}-title">
                    <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="modal-content form-horizontal">
                        <input type="hidden" name="SOMCP_CHATBOT_GROUP" value="{$chatbot_group.id_group|intval}">
                        <div class="modal-header">
                            <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                            <h4 class="modal-title" id="somcp-chatbot-group-{$chatbot_group.id_group|intval}-title">{$chatbot_group.name|escape:'html':'UTF-8'}</h4>
                        </div>
                        <div class="modal-body">
                            <div class="form-group">
                                <label class="control-label col-lg-5">{l s='Chat' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='On No, the customers of this group see no chat on the shop and cannot write to it.' d='Modules.Somcp.Admin'}</span></span></label>
                                <div class="col-lg-6">
                                    <span class="switch prestashop-switch fixed-width-lg">
                                        <input type="radio" name="SOMCP_CHATBOT_GROUP_ON" id="somcp_chatbot_group_{$chatbot_group.id_group|intval}_on" value="1"{if $chatbot_group.on} checked{/if}>
                                        <label for="somcp_chatbot_group_{$chatbot_group.id_group|intval}_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                                        <input type="radio" name="SOMCP_CHATBOT_GROUP_ON" id="somcp_chatbot_group_{$chatbot_group.id_group|intval}_off" value="0"{if !$chatbot_group.on} checked{/if}>
                                        <label for="somcp_chatbot_group_{$chatbot_group.id_group|intval}_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                                        <a class="slide-button btn"></a>
                                    </span>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="control-label col-lg-5" for="somcp-chatbot-group-tokens-{$chatbot_group.id_group|intval}">{l s='Tokens per customer, over 24 hours' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Empty: the limit of the block Limits. 0: no limit for this group.' d='Modules.Somcp.Admin'}</span></span></label>
                                <div class="col-lg-6">
                                    <input type="number" name="SOMCP_CHATBOT_GROUP_TOKENS" id="somcp-chatbot-group-tokens-{$chatbot_group.id_group|intval}" class="form-control" min="0" step="1" value="{if $chatbot_group.tokens !== null}{$chatbot_group.tokens|intval}{/if}">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-somcp-dialog-close>{l s='Cancel' d='Modules.Somcp.Admin'}</button>
                            <button type="submit" name="submitSomcpChatbotGroup" value="1" class="btn btn-primary">{l s='Save' d='Modules.Somcp.Admin'}</button>
                        </div>
                    </form>
                </dialog>
            {/foreach}

            {* The look of each model, in a window of its own. *}
            {foreach from=$somcp_chatbot.models key=chatbot_model item=chatbot_model_words}
                {assign var=chatbot_look value=$somcp_chatbot.settings.design.looks[$chatbot_model]}
                <dialog class="somcp-dialog somcp-dialog-wide" id="somcp-chatbot-look-{$chatbot_model|escape:'html':'UTF-8'}" aria-labelledby="somcp-chatbot-look-{$chatbot_model|escape:'html':'UTF-8'}-title">
                    <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="modal-content form-horizontal">
                        <input type="hidden" name="SOMCP_CHATBOT_LOOK_OF" value="{$chatbot_model|escape:'html':'UTF-8'}">
                        <div class="modal-header">
                            <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                            <h4 class="modal-title" id="somcp-chatbot-look-{$chatbot_model|escape:'html':'UTF-8'}-title">{l s='Look of the model %model%' sprintf=['%model%' => $chatbot_model_words.name] d='Modules.Somcp.Admin'}</h4>
                        </div>
                        <div class="modal-body nv-preview">
                            <div class="nv-preview-fields">
                            <div class="form-group">
                                <label class="control-label col-lg-4" for="somcp-chatbot-colour-{$chatbot_model|escape:'html':'UTF-8'}">{l s='Colour' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The colour of the button, of the messages of the customer and of the links. The words on it turn white or dark by themselves.' d='Modules.Somcp.Admin'}</span></span></label>
                                <div class="col-lg-7">
                                    <input type="color" name="SOMCP_CHATBOT_COLOUR" id="somcp-chatbot-colour-{$chatbot_model|escape:'html':'UTF-8'}" class="form-control fixed-width-sm" value="{$chatbot_look.colour|escape:'html':'UTF-8'}">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="control-label col-lg-4" for="somcp-chatbot-side-{$chatbot_model|escape:'html':'UTF-8'}">{l s='Side of the screen' d='Modules.Somcp.Admin'}</label>
                                <div class="col-lg-7">
                                    <select name="SOMCP_CHATBOT_SIDE" id="somcp-chatbot-side-{$chatbot_model|escape:'html':'UTF-8'}" class="form-control">
                                        <option value="right"{if $chatbot_look.side === 'right'} selected{/if}>{l s='Right' d='Modules.Somcp.Admin'}</option>
                                        <option value="left"{if $chatbot_look.side === 'left'} selected{/if}>{l s='Left' d='Modules.Somcp.Admin'}</option>
                                    </select>
                                </div>
                            </div>
                            {if $chatbot_model !== 'window'}
                                <div class="form-group">
                                    <label class="control-label col-lg-4" for="somcp-chatbot-label-{$chatbot_model|escape:'html':'UTF-8'}">{l s='Words of the button' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Written once per language, each already holding the words of the module. Empty: those words again.' d='Modules.Somcp.Admin'}</span></span></label>
                                    <div class="col-lg-7">
                                        {capture assign=chatbot_label_id}somcp-chatbot-label-{$chatbot_model|escape:'html':'UTF-8'}{/capture}
                                        {include file='./_lang.tpl' lang_tag='input' lang_name='SOMCP_CHATBOT_LABEL' lang_id=$chatbot_label_id lang_values=$somcp_chatbot.form.labels[$chatbot_model] lang_max=$somcp_chatbot.label_max lang_rows=0 lang_label=''}
                                    </div>
                                </div>
                            {/if}
                            <div class="form-group">
                                <label class="control-label col-lg-4" for="somcp-chatbot-lift-{$chatbot_model|escape:'html':'UTF-8'}">{l s='Move up by' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The chat already moves above another button of your shop that takes its corner, such as a cookie icon or a back to top arrow. Add pixels here when one still sits under it.' d='Modules.Somcp.Admin'}</span></span></label>
                                <div class="col-lg-7">
                                    <div class="input-group fixed-width-md">
                                        <input type="number" name="SOMCP_CHATBOT_LIFT" id="somcp-chatbot-lift-{$chatbot_model|escape:'html':'UTF-8'}" class="form-control" min="0" max="{$somcp_chatbot.offset_max|intval}" step="1" value="{$chatbot_look.lift|intval}">
                                        <span class="input-group-addon">px</span>
                                    </div>
                                </div>
                            </div>
                            {if $chatbot_model !== 'tab'}
                                <div class="form-group">
                                    <label class="control-label col-lg-4" for="somcp-chatbot-inset-{$chatbot_model|escape:'html':'UTF-8'}">{l s='Move away from the edge by' d='Modules.Somcp.Admin'}</label>
                                    <div class="col-lg-7">
                                        <div class="input-group fixed-width-md">
                                            <input type="number" name="SOMCP_CHATBOT_INSET" id="somcp-chatbot-inset-{$chatbot_model|escape:'html':'UTF-8'}" class="form-control" min="0" max="{$somcp_chatbot.offset_max|intval}" step="1" value="{$chatbot_look.inset|intval}">
                                            <span class="input-group-addon">px</span>
                                        </div>
                                    </div>
                                </div>
                            {/if}
                            </div>
                            {* The chat as the shop draws it, with what is typed beside it:
                               the same files, in a frame that can run a script and
                               nothing else, calling nothing. *}
                            <iframe class="nv-preview-frame" sandbox="allow-scripts" title="{l s='Preview' d='Modules.Somcp.Admin'}" data-nv-chat-preview="{$somcp_chatbot.preview|json_encode|escape:'html':'UTF-8'}" data-nv-chat-model="{$chatbot_model|escape:'html':'UTF-8'}"></iframe>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-somcp-dialog-close>{l s='Cancel' d='Modules.Somcp.Admin'}</button>
                            <button type="submit" name="submitSomcpChatbotLook" value="1" class="btn btn-primary">{l s='Save' d='Modules.Somcp.Admin'}</button>
                        </div>
                    </form>
                </dialog>
            {/foreach}

            {* One conversation, in a window over the list, opened as the
               window of a call of the Security log: the eye is a link whose
               page carries the window already filled. It is drawn as the
               customer saw it, by the template the thread of Customer
               Service uses too. *}
            <dialog class="somcp-dialog somcp-update-dialog" id="somcp-chat-dialog"{if $somcp_chatbot.conversation !== null} data-somcp-call-open{/if}>
                <div class="modal-content" data-somcp-call-content>
                {if $somcp_chatbot.conversation !== null}
                    <div class="modal-header">
                        <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                        <h4 class="modal-title">{l s='Conversation' d='Modules.Somcp.Admin'}</h4>
                    </div>
                    <div class="modal-body">
                        {include file='./_conversation.tpl' talk_messages=$somcp_chatbot.conversation talk_accent=$somcp_chatbot.talk_accent talk_assets=$somcp_chatbot.talk}
                    </div>
                    <div class="modal-footer">
                        <a class="btn btn-default" href="{$somcp_chatbot.close_url|escape:'html':'UTF-8'}" data-somcp-dialog-close>{l s='Close' d='Modules.Somcp.Admin'}</a>
                    </div>
                {/if}
                </div>
            </dialog>

            <div class="panel" id="somcp-chatbot-conversations">
                <div class="panel-heading"><i class="icon-comments"></i> {l s='Conversations' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='The conversations of your customers with the chatbot, the most recent first. A conversation is kept %months% months after its last message.' sprintf=['%months%' => ($somcp_chatbot.settings.keep_months|intval)] d='Modules.Somcp.Admin'}</span></span></div>
            {if $somcp_chatbot.conversations}
                <p>{l s='Tokens used in the last 30 days: %count%' sprintf=['%count%' => ($somcp_chatbot.used_month|intval)] d='Modules.Somcp.Admin'}</p>
                {if $somcp_chatbot.conversations_total > $somcp_chatbot.conversations_max}
                    <p>{l s='The 100 most recent of %total% conversations.' sprintf=['%total%' => ($somcp_chatbot.conversations_total|intval)] d='Modules.Somcp.Admin'}</p>
                {/if}
                <table class="table somcp-log">
                    <thead>
                        <tr>
                            <th>{l s='Last message' d='Modules.Somcp.Admin'}</th>
                            <th>{l s='Customer' d='Modules.Somcp.Admin'}</th>
                            <th>{l s='Language' d='Modules.Somcp.Admin'}</th>
                            <th>{l s='Messages' d='Modules.Somcp.Admin'}</th>
                            <th>{l s='Tokens' d='Modules.Somcp.Admin'}</th>
                            <th>{l s='Customer Service' d='Modules.Somcp.Admin'}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    {foreach from=$somcp_chatbot.conversations item=chat}
                        <tr>
                            <td>{$chat.date_upd|escape:'html':'UTF-8'}</td>
                            <td>{if $chat.customer}{$chat.customer|escape:'html':'UTF-8'}{else}{l s='Visitor' d='Modules.Somcp.Admin'}{/if}{if $chat.email} - {$chat.email|escape:'html':'UTF-8'}{/if}</td>
                            <td>{$chat.language|escape:'html':'UTF-8'}</td>
                            <td>{$chat.messages|intval}</td>
                            <td>{$chat.tokens|intval}</td>
                            <td>{if $chat.thread_url}<a href="{$chat.thread_url|escape:'html':'UTF-8'}">{l s='See the thread' d='Modules.Somcp.Admin'}</a>{else}-{/if}</td>
                            <td class="text-right somcp-log-actions">
                                <a class="somcp-log-eye" href="{$chat.read_url|escape:'html':'UTF-8'}" data-somcp-chat-preview title="{l s='Preview' d='Modules.Somcp.Admin'}" aria-label="{l s='Preview' d='Modules.Somcp.Admin'}"><i class="icon-eye" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
            {else}
                <p class="text-muted">{l s='No conversation yet.' d='Modules.Somcp.Admin'}</p>
            {/if}
            </div>
        {/if}
    </div>

    <div class="somcp-pane" id="somcp-pane-log" data-somcp-pane="log" role="tabpanel"{if $somcp_pane !== 'log'} hidden{/if}>
        {* What one call of a tool changed, in a window over the log. Preview
           is a link: its page carries this window already filled, and the
           script of the page fetches it to open the window without leaving
           the list. Without a script the link opens the same window. *}
        <dialog class="somcp-dialog somcp-update-dialog" id="somcp-call-dialog"{if $somcp_call} data-somcp-call-open{/if}>
            <div class="modal-content" data-somcp-call-content>
            {if $somcp_call}
                <div class="modal-header">
                    <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                    <h4 class="modal-title">{l s='Preview' d='Modules.Somcp.Admin'} - {$somcp_call.tool|escape:'html':'UTF-8'}</h4>
                </div>
                {* Plain on purpose: the facts of the call as a native list, then
                   one native table for its changes, as the log under the
                   window is drawn. No colour, no frame inside the frame. *}
                <div class="modal-body">
                    <div class="row">
                    {foreach from=$somcp_call.facts item=fact name=facts}
                        {if $smarty.foreach.facts.index % 5 == 0}<div class="col-lg-6"><dl class="dl-horizontal">{/if}
                            <dt>{$fact.label|escape:'html':'UTF-8'}</dt>
                            <dd>{$fact.value|escape:'html':'UTF-8'}</dd>
                        {if $smarty.foreach.facts.index % 5 == 4 || $smarty.foreach.facts.last}</dl></div>{/if}
                    {/foreach}
                    </div>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{l s='Object' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='Action' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='Field' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='Before' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='After' d='Modules.Somcp.Admin'}</th>
                                <th>{l s='Status' d='Modules.Somcp.Admin'}</th>
                            </tr>
                        </thead>
                        <tbody>
                        {foreach from=$somcp_call.changes item=change}
                            {* One row per field, or one row for a change that
                               names none. The change and what can be done
                               with it stand on its first row. *}
                            {assign var=rows value=$change.fields}
                            {if !$rows}{assign var=rows value=[['name' => '', 'from' => '', 'to' => '']]}{/if}
                            {foreach from=$rows item=field name=fields}
                            <tr>
                                <td>{if $smarty.foreach.fields.first}{$change.what|escape:'html':'UTF-8'} {$change.id|escape:'html':'UTF-8'}{if $change.name} - {$change.name|escape:'html':'UTF-8'}{/if}{/if}</td>
                                <td>{if $smarty.foreach.fields.first}{$change.action|escape:'html':'UTF-8'}{/if}</td>
                                <td>{$field.name|escape:'html':'UTF-8'}</td>
                                <td>{$field.from|escape:'html':'UTF-8'}</td>
                                <td>{$field.to|escape:'html':'UTF-8'}</td>
                                {* What state the change is in, then what can be
                                   done with it: a column each. *}
                                <td>
                                {if $smarty.foreach.fields.first}
                                    {if $change.undone}
                                        {l s='Undone' d='Modules.Somcp.Admin'} {$change.undone_at|escape:'html':'UTF-8'}
                                    {elseif $change.stays}
                                        {l s='Stays: it records something that happened' d='Modules.Somcp.Admin'}
                                    {elseif $change.reason}
                                        {l s='Cannot be undone:' d='Modules.Somcp.Admin'} {$change.reason|escape:'html':'UTF-8'}
                                    {else}
                                        {l s='In place' d='Modules.Somcp.Admin'}
                                    {/if}
                                {/if}
                                </td>
                            </tr>
                            {/foreach}
                        {/foreach}
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-default" href="{$somcp_log_url|escape:'html':'UTF-8'}" data-somcp-dialog-close>{l s='Close' d='Modules.Somcp.Admin'}</a>
                    {if $somcp_call.undo_url}
                    <a class="btn btn-default" href="{$somcp_call.undo_url|escape:'html':'UTF-8'}">{l s='Undo' d='Modules.Somcp.Admin'}</a>
                    {elseif $somcp_call.repeat_url}
                    <a class="btn btn-default" href="{$somcp_call.repeat_url|escape:'html':'UTF-8'}">{l s='Repeat' d='Modules.Somcp.Admin'}</a>
                    {/if}
                </div>
            {/if}
            </div>
        </dialog>

        <div class="panel">
            <div class="panel-heading"><i class="icon-list"></i> {l s='Security log' d='Modules.Somcp.Admin'}</div>
        {if $somcp_logs}
            <table class="table somcp-log">
                <thead>
                    <tr>
                        <th>{l s='Date' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Event' d='Modules.Somcp.Admin'}</th>
                        {if $somcp_multistore}<th>{l s='Shop' d='Modules.Somcp.Admin'}</th>{/if}
                        <th>{l s='Application' d='Modules.Somcp.Admin'}</th>
                        <th>{l s='Detail' d='Modules.Somcp.Admin'}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                {foreach from=$somcp_logs item=line}
                    <tr class="somcp-log-{$line.outcome|escape:'html':'UTF-8'}">
                        <td>{$line.date_add|escape:'html':'UTF-8'}</td>
                        <td><code>{$line.event|escape:'html':'UTF-8'}</code></td>
                        {if $somcp_multistore}<td>{$line.shop_name|escape:'html':'UTF-8'}</td>{/if}
                        <td>{$line.client_id|escape:'html':'UTF-8'}</td>
                        <td>{$line.message|escape:'html':'UTF-8'}</td>
                        <td class="text-right somcp-log-actions">
                        {if $line.id_call}
                            <a class="somcp-log-eye" href="{$line.preview_url|escape:'html':'UTF-8'}" data-somcp-call-preview title="{l s='Preview' d='Modules.Somcp.Admin'}" aria-label="{l s='Preview' d='Modules.Somcp.Admin'}"><i class="icon-eye" aria-hidden="true"></i></a>
                        {/if}
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>

            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}">
                <button type="submit" name="submitSomcpClearLog" value="1" class="btn btn-default"
                        data-somcp-confirm="{l s='The log and the history of changes will be emptied: nothing an assistant changed can be undone afterwards. Continue?' d='Modules.Somcp.Admin'}">
                    {l s='Empty the log' d='Modules.Somcp.Admin'}
                </button>
            </form>
        {else}
            <p class="text-muted">{l s='Nothing logged yet.' d='Modules.Somcp.Admin'}</p>
        {/if}
        </div>

        {* What is kept and where, under the log it fills. The fields belong to
           the settings form through the form attribute, as on the other
           pages: the Empty the log button above is a form of its own. *}
        <div class="panel">
            <div class="panel-heading"><i class="icon-cogs"></i> {l s='Settings' d='Modules.Somcp.Admin'}</div>
            <div class="form-horizontal">
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Keep a security log' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Connections, approvals and refusals, kept for thirty days. Never contains a token.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_LOG_ENABLED' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_LOG_ENABLED" id="SOMCP_LOG_ENABLED_on" value="1"{if $somcp_settings.SOMCP_LOG_ENABLED === '1'} checked{/if}>
                            <label for="SOMCP_LOG_ENABLED_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_LOG_ENABLED" id="SOMCP_LOG_ENABLED_off" value="0"{if $somcp_settings.SOMCP_LOG_ENABLED !== '1'} checked{/if}>
                            <label for="SOMCP_LOG_ENABLED_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Also write in PrestaShop\'s logs' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Each event also goes to Advanced Parameters > Logs, with its result and the employee: never the detail of the line nor an IP address. PrestaShop never empties those logs.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_LOG_SHOP' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_LOG_SHOP" id="SOMCP_LOG_SHOP_on" value="1"{if $somcp_settings.SOMCP_LOG_SHOP === '1'} checked{/if}>
                            <label for="SOMCP_LOG_SHOP_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_LOG_SHOP" id="SOMCP_LOG_SHOP_off" value="0"{if $somcp_settings.SOMCP_LOG_SHOP !== '1'} checked{/if}>
                            <label for="SOMCP_LOG_SHOP_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Keep the history of changes' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='What each tool changes is kept for thirty days with the values it replaced, so a call can be previewed and undone from this page. Passwords and keys are never kept. Off, nothing is kept and nothing can be undone.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        {include file='./_inherit.tpl' field='SOMCP_HISTORY_ENABLED' form='somcp-settings'}
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input form="somcp-settings" type="radio" name="SOMCP_HISTORY_ENABLED" id="SOMCP_HISTORY_ENABLED_on" value="1"{if $somcp_settings.SOMCP_HISTORY_ENABLED === '1'} checked{/if}>
                            <label for="SOMCP_HISTORY_ENABLED_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input form="somcp-settings" type="radio" name="SOMCP_HISTORY_ENABLED" id="SOMCP_HISTORY_ENABLED_off" value="0"{if $somcp_settings.SOMCP_HISTORY_ENABLED !== '1'} checked{/if}>
                            <label for="SOMCP_HISTORY_ENABLED_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
            </div>
            <div class="panel-footer">
                <button type="submit" form="somcp-settings" name="submitSomcpSettings" value="1" class="btn btn-default pull-right">
                    <i class="process-icon-save"></i> {l s='Save' d='Modules.Somcp.Admin'}
                </button>
            </div>
        </div>
    </div>

    {* Updates are announced, never applied: the module does not download or
       replace its own code. The merchant uploads the archive in the Module
       Manager, which upgrades the module in place and keeps its settings. *}
    <div class="somcp-pane" id="somcp-pane-help" data-somcp-pane="help" role="tabpanel"{if $somcp_pane !== 'help'} hidden{/if}>
        <div class="panel">
            <div class="panel-heading"><i class="icon-refresh"></i> {l s='Updates' d='Modules.Somcp.Admin'}</div>
            <form method="post" action="{$somcp_form_action|escape:'html':'UTF-8'}" class="form-horizontal">
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Installed version' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-8"><p class="form-control-static">{$somcp_update.installed|escape:'html':'UTF-8'}</p></div>
                </div>
            {if $somcp_update.enabled}
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Latest version' d='Modules.Somcp.Admin'}</label>
                    <div class="col-lg-8">
                        <p class="form-control-static">
                        {if $somcp_update.failed}
                            <span class="text-muted">{l s='Unknown: novalo.fr could not be reached.' d='Modules.Somcp.Admin'}</span>
                        {elseif $somcp_update.latest}
                            {$somcp_update.latest|escape:'html':'UTF-8'}
                        {/if}
                        {if $somcp_update_checked}
                            <br><small class="text-muted">{l s='Checked on %date%' sprintf=['%date%' => $somcp_update_checked] d='Modules.Somcp.Admin'}</small>
                        {/if}
                        </p>
                    </div>
                </div>
            {/if}
                <div class="form-group">
                    <label class="control-label col-lg-4">{l s='Check for new versions' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Once a day, while you have this page open, the module asks novalo.fr for the latest published version, the contributors and our other modules. Nothing is downloaded or installed without you. Switched off, nothing is asked of novalo.fr.' d='Modules.Somcp.Admin'}</span></span></label>
                    <div class="col-lg-8">
                        <span class="switch prestashop-switch fixed-width-lg">
                            <input type="radio" data-somcp-autosave="submitSomcpUpdateSwitch" name="SOMCP_UPDATE_CHECK" id="SOMCP_UPDATE_CHECK_on" value="1"{if $somcp_update.enabled} checked{/if}>
                            <label for="SOMCP_UPDATE_CHECK_on">{l s='Yes' d='Modules.Somcp.Admin'}</label>
                            <input type="radio" data-somcp-autosave="submitSomcpUpdateSwitch" name="SOMCP_UPDATE_CHECK" id="SOMCP_UPDATE_CHECK_off" value="0"{if !$somcp_update.enabled} checked{/if}>
                            <label for="SOMCP_UPDATE_CHECK_off">{l s='No' d='Modules.Somcp.Admin'}</label>
                            <a class="slide-button btn"></a>
                        </span>
                    </div>
                </div>
            {if $somcp_update.enabled}
                <div class="form-group">
                    <div class="col-lg-8 col-lg-offset-4">
                        <button type="submit" name="submitSomcpUpdateCheck" value="1" class="btn btn-default">
                            <i class="icon-refresh"></i> {l s='Check now' d='Modules.Somcp.Admin'}
                        </button>
                    </div>
                </div>
            {/if}
            </form>

        {if $somcp_update.available}
            {* One line on the page, the details in a window: the list of what is
               new, how to update and the reconnection notice used to fill the
               pane with two alerts. Without a script the button is a link to
               the release notes. *}
            <div class="alert alert-info somcp-update-notice">
                <strong>{l s='Version %version% is available.' sprintf=['%version%' => ($somcp_update.latest|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</strong>
                <a class="btn btn-primary" href="{$somcp_update.notes|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer" data-somcp-dialog-open="somcp-update-dialog">
                    {l s='See what is new' d='Modules.Somcp.Admin'}
                </a>
            </div>
            <dialog class="somcp-dialog somcp-update-dialog" id="somcp-update-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-somcp-dialog-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
                        <h4 class="modal-title">{l s='Version %version% is available.' sprintf=['%version%' => ($somcp_update.latest|escape:'html':'UTF-8')] d='Modules.Somcp.Admin'}</h4>
                    </div>
                    <div class="modal-body">
                    {if $somcp_update.titles}
                        <p><strong>{l s='What is new:' d='Modules.Somcp.Admin'}</strong></p>
                        <ul class="somcp-update-list">
                        {foreach from=$somcp_update.titles item=title}
                            <li>{$title|escape:'html':'UTF-8'}</li>
                        {/foreach}
                        {if $somcp_update.more > 0}
                            <li>{l s='and %count% more' sprintf=['%count%' => $somcp_update.more|intval] d='Modules.Somcp.Admin'}</li>
                        {/if}
                        </ul>
                    {/if}
                        <p class="help-block">{l s='To update, open Modules > Module Manager, click Upload a module and drop the zip. PrestaShop replaces the module in place and keeps your settings and connected assistants.' d='Modules.Somcp.Admin'}</p>
                        {* An assistant keeps the permissions it was granted when it
                           connected, so a release that brings new ones stays out of
                           its reach until it goes through the approval screen again. *}
                        <p class="somcp-update-reconnect"><i class="icon-info-circle"></i> {l s='After the update, reconnect your assistants so that their access includes the new permissions.' d='Modules.Somcp.Admin'}</p>
                    </div>
                    <div class="modal-footer">
                        <a class="btn btn-default" href="{$somcp_update.notes|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                            <i class="icon-external-link"></i> {l s='Full release notes' d='Modules.Somcp.Admin'}
                        </a>
                        <a class="btn btn-primary" href="{$somcp_update.download|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                            <i class="icon-download"></i> {l s='Download the zip' d='Modules.Somcp.Admin'}
                        </a>
                    </div>
                </div>
            </dialog>
        {elseif $somcp_update.enabled && !$somcp_update.failed && $somcp_update.latest}
            <div class="alert alert-success">{l s='You have the latest version.' d='Modules.Somcp.Admin'}</div>
        {/if}
        </div>

    {if $somcp_contributors}
        {* The first card goes to whoever has contributed the most, as GitHub
           counts it each time: the place follows the work, not a title. The
           others are paged six at a time so the row never wraps, and past
           seven people the last slot links to the full list. *}
        {assign var=somcp_people value=$somcp_contributors|@count}
        <div class="panel">
            <div class="panel-heading"><i class="icon-group"></i> {l s='Meet our contributors' d='Modules.Somcp.Admin'} <span class="nv-tip" tabindex="0"><i class="icon-question-circle" aria-hidden="true"></i><span class="nv-tip-text" role="tooltip">{l s='Everyone who helped build this module, as GitHub counts the commits of the published code.' d='Modules.Somcp.Admin'}</span></span></div>
            <div class="somcp-contributors">
            {foreach from=$somcp_contributors item=person name=people}
                <div class="somcp-contributor{if $smarty.foreach.people.first} somcp-contributor-top{/if}"{if !$smarty.foreach.people.first} data-somcp-paged{/if}>
                    <a href="{$person.profile|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer" title="{$person.login|escape:'html':'UTF-8'}">
                    {if $person.avatar}
                        <img src="{$person.avatar|escape:'html':'UTF-8'}" alt="" width="64" height="64" loading="lazy" referrerpolicy="no-referrer">
                    {/if}
                        <span class="somcp-contributor-name">{$person.login|escape:'html':'UTF-8'}</span>
                    </a>
                    <span class="somcp-contributor-share">
                    {if $person.contributions == 1}
                        {l s='1 contribution' d='Modules.Somcp.Admin'}
                    {else}
                        {l s='%count% contributions' sprintf=['%count%' => $person.contributions|intval] d='Modules.Somcp.Admin'}
                    {/if}
                        <br>{l s='%percent%% of the commits' sprintf=['%percent%' => $person.percent_shown] d='Modules.Somcp.Admin'}
                    </span>
                {if $smarty.foreach.people.first}
                    <span class="badge somcp-contributor-badge">{l s='Top contributor' d='Modules.Somcp.Admin'}</span>
                {/if}
                </div>
                {if $smarty.foreach.people.first && $somcp_people > 1}<div class="somcp-contributors-sep"></div>{/if}
            {/foreach}
            {if $somcp_people > 7}
                <a class="somcp-contributor somcp-contributor-all" href="{$somcp_links.contributors|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                    <span class="somcp-contributor-total">{$somcp_people|intval}</span>
                    {l s='See all contributors' d='Modules.Somcp.Admin'} <i class="icon-external-link"></i>
                </a>
            {/if}
            </div>
            <div class="somcp-contributors-bar">
                <a class="btn btn-default" href="{$somcp_links.contributing|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                    <i class="icon-code-fork"></i> {l s='Become a contributor' d='Modules.Somcp.Admin'}
                </a>
                {* Six cards a page at most, fewer where the row is too narrow to
                   hold them at their width: 160 is a card and the gap after it. *}
                <div class="somcp-tools-nav" data-somcp-pager="6" data-somcp-fit="160" hidden>
                    <button type="button" class="btn btn-default btn-sm" data-somcp-page="-1">
                        &laquo; {l s='Previous' d='Modules.Somcp.Admin'}
                    </button>
                    <span class="somcp-tools-count"
                          data-somcp-range="{l s='Contributors %from% to %to% of %total%' d='Modules.Somcp.Admin' js=1}"></span>
                    <button type="button" class="btn btn-default btn-sm" data-somcp-page="1">
                        {l s='Next' d='Modules.Somcp.Admin'} &raquo;
                    </button>
                </div>
            </div>
        </div>
    {/if}

        {* The way to an answer, as in the other modules of the publisher: the
           documentation of this very version, then GitHub, where the module is
           built in the open and where every message is public. *}
        <div class="panel" id="somcp-help">
            <div class="panel-heading"><i class="icon-life-ring"></i> {l s='Need help?' d='Modules.Somcp.Admin'}</div>
            <p>{l s='Most questions are answered in the documentation. For a bug, an idea or a tool you are missing, write to us on GitHub, where the module is built in the open.' d='Modules.Somcp.Admin'}</p>
            <p class="somcp-help-buttons">
                <a class="btn btn-primary" href="{$somcp_links.issues|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                    <i class="icon-comment"></i> {l s='Report a problem or an idea' d='Modules.Somcp.Admin'}
                </a>
                <a class="btn btn-default" href="{$somcp_links.documentation|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                    <i class="icon-book"></i> {l s='Documentation' d='Modules.Somcp.Admin'}
                </a>
                <a class="btn btn-default" href="{$somcp_links.repository|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
                    <i class="icon-github"></i> {l s='Source code' d='Modules.Somcp.Admin'}
                </a>
            </p>

            <p><strong>{l s='Getting an answer faster' d='Modules.Somcp.Admin'}</strong></p>
            <p class="text-muted">{l s='Most cases are settled in one exchange when the message is precise enough. Tell us what you can of the following:' d='Modules.Somcp.Admin'}</p>
            <ul class="text-muted">
                <li>{l s='The page you were on and what you did.' d='Modules.Somcp.Admin'}</li>
                <li>{l s='What you expected, and what happened instead.' d='Modules.Somcp.Admin'}</li>
                <li>{l s='The exact wording of the error message, or a screenshot.' d='Modules.Somcp.Admin'}</li>
            </ul>

            <div class="alert alert-warning">
                {l s='Messages on GitHub are public: never paste a key, a password, the address of your back office or the details of a customer.' d='Modules.Somcp.Admin'}
            </div>
            <div class="alert alert-info">
                {l s='Copy the line below into your message: it answers half the questions we would otherwise have to ask.' d='Modules.Somcp.Admin'}
            </div>
            <div class="input-group somcp-help-context">
                <input type="text" id="somcp-help-context" class="form-control" readonly
                       value="{$somcp_name|escape:'html':'UTF-8'} {$somcp_version|escape:'html':'UTF-8'} - PrestaShop {$somcp_ps_version|escape:'html':'UTF-8'} - PHP {$somcp_php_version|escape:'html':'UTF-8'}">
                <span class="input-group-btn">
                    <button type="button" class="btn btn-default" data-somcp-copy="somcp-help-context"><i class="icon-copy"></i> {l s='Copy' d='Modules.Somcp.Admin'}</button>
                </span>
            </div>
        </div>
    </div>

    {if $somcp_pane !== 'home'}
        <p class="nv-back">
            <a class="btn btn-default" href="{$somcp_home_url|escape:'html':'UTF-8'}" id="somcp-back"><i class="icon-chevron-left" aria-hidden="true"></i> {$somcp_home_name|escape:'html':'UTF-8'}</a>
            {if $somcp_pane_name}<span class="nv-back-trail">{$somcp_pane_name|escape:'html':'UTF-8'}</span>{/if}
        </p>
    {/if}

    <p class="somcp-foot text-center text-muted">
        {$somcp_name|escape:'html':'UTF-8'} {$somcp_version|escape:'html':'UTF-8'}
        &middot; &copy; 2026 Novalo
        &middot; {l s='Open source under the AFL-3.0 licence' d='Modules.Somcp.Admin'}
    </p>

    {include file='./_sponsor.tpl'}
    {include file='./_copy.tpl'}

</div>

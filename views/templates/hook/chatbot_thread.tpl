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

{* On a thread of Customer Service a conversation of the chatbot was handed
   over to: the button that opens that conversation, and its window, already
   filled. Printed by displayBackOfficeTop, the one place every back office
   page gives a module on PrestaShop 8 and 9; the script puts the button with
   the actions of the thread, and it stays hidden until it is there. *}
<button type="button" class="btn btn-outline-secondary" id="somcp-talk-open" hidden><i class="material-icons" aria-hidden="true">forum</i> {l s='See the conversation with the chatbot' d='Modules.Somcp.Admin'}</button>
<dialog class="somcp-talk-dialog" id="somcp-talk-dialog" aria-labelledby="somcp-talk-title">
    <div class="somcp-talk-head">
        <h4 class="somcp-talk-title" id="somcp-talk-title">{l s='Conversation' d='Modules.Somcp.Admin'}</h4>
        <button type="button" class="close" data-somcp-talk-close aria-label="{l s='Close' d='Modules.Somcp.Admin'}">&times;</button>
    </div>
    <div class="somcp-talk-body">
        {include file='../admin/somcp/_conversation.tpl' talk_messages=$somcp_talk.messages talk_accent=$somcp_talk.accent}
    </div>
</dialog>

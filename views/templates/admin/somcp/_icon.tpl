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

{* An icon of the pages: a glyph of the back office font, or one of the
   drawings that font does not have. Each is cut to its own outline, so it
   fills the size it is given as a glyph does. The spark is the one of the
   button that opens the chat (PROMPT_ICONS of views/js/assistant.js). *}
{if $icon === 'spark' || $icon === 'robot' || $icon === 'chip'}<i class="nv-draw" aria-hidden="true"><svg viewBox="{if $icon === 'spark'}4 2 19 19{elseif $icon === 'robot'}1 .5 22 22{else}1 1 22 22{/if}" fill="none" stroke="currentColor" stroke-width="{if $icon === 'spark'}1.6{else}1.8{/if}" stroke-linecap="round" stroke-linejoin="round" focusable="false">{if $icon === 'spark'}<path d="M12 3l1.8 4.6 4.7 1.9-4.7 1.8L12 16l-1.8-4.7-4.7-1.8 4.7-1.9z"/><path d="M19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z"/>{elseif $icon === 'robot'}<path d="M12 4v4"/><path d="M12 4h.01"/><path d="M7 8h10a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2z"/><path d="M2.5 12v3"/><path d="M21.5 12v3"/><path d="M9.5 12v1"/><path d="M14.5 12v1"/><path d="M10 16h4"/>{else}<path d="M7.5 5.5h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-9a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2z"/><path d="M10 9.5h4a.5.5 0 0 1 .5.5v4a.5.5 0 0 1-.5.5h-4a.5.5 0 0 1-.5-.5v-4a.5.5 0 0 1 .5-.5z"/><path d="M9 5.5V2.5M15 5.5V2.5M9 21.5v-3M15 21.5v-3M5.5 9h-3M5.5 15h-3M21.5 9h-3M21.5 15h-3"/>{/if}</svg></i>{else}<i class="{$icon|escape:'html':'UTF-8'}" aria-hidden="true"></i>{/if}

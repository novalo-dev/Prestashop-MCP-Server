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

{* The files that draw a conversation of the chatbot, written into the head
   of the thread of Customer Service it was handed over to: that page is
   PrestaShop's, built on Symfony, and has no media list a module can add
   to. *}
<link rel="stylesheet" href="{$somcp_talk.css|escape:'html':'UTF-8'}">
{if $somcp_talk.text_js !== ''}<script src="{$somcp_talk.text_js|escape:'html':'UTF-8'}" defer></script>{/if}
<script src="{$somcp_talk.js|escape:'html':'UTF-8'}" defer></script>

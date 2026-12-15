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
{* A bare page, not one of the theme: nothing of a shop in maintenance shows,
   and no script runs on an address anyone holding a link can open. *}
<!doctype html>
<html lang="{$somcp_lang|escape:'html':'UTF-8'}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{$somcp_text.unsubscribe|escape:'html':'UTF-8'} - {$somcp_shop_name|escape:'html':'UTF-8'}</title>
<style>
    :root { color-scheme: light dark; --fg: #1d2327; --text: #4a4e52; --bg: #f6f6f4; --card: #fff; --line: #dcdcd6; --button: #1d2327; --button-fg: #fff; }
    @media (prefers-color-scheme: dark) { :root { --fg: #f1efe9; --text: #c9c7c1; --bg: #15191d; --card: #1d2329; --line: #343c46; --button: #f1efe9; --button-fg: #15191d; } }
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; background: var(--bg); color: var(--fg); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
    main { width: 100%; max-width: 440px; padding: 32px; background: var(--card); border: 1px solid var(--line); border-radius: 8px; }
    .shop { margin: 0 0 20px; font-size: 14px; font-weight: 600; color: var(--text); }
    h1 { margin: 0; font-size: 20px; line-height: 1.35; font-weight: 700; }
    p.detail { margin: 12px 0 0; color: var(--text); }
    form { margin: 24px 0 0; }
    button { min-height: 44px; padding: 0 20px; border: 0; border-radius: 6px; background: var(--button); color: var(--button-fg); font: inherit; font-weight: 600; cursor: pointer; }
    button:focus-visible { outline: 3px solid #5b9dd9; outline-offset: 2px; }
</style>
</head>
<body>
<main>
    <p class="shop">{$somcp_shop_name|escape:'html':'UTF-8'}</p>
    {if $somcp_done}
        <h1>{$somcp_text.done|escape:'html':'UTF-8'}</h1>
        <p class="detail">{$somcp_text.done_detail|escape:'html':'UTF-8'}</p>
    {else}
        <h1>{$somcp_text.ask|escape:'html':'UTF-8'}</h1>
        <form method="post" action="{$somcp_action|escape:'html':'UTF-8'}">
            <input type="hidden" name="confirm" value="1">
            <button type="submit">{$somcp_text.unsubscribe|escape:'html':'UTF-8'}</button>
        </form>
    {/if}
</main>
</body>
</html>

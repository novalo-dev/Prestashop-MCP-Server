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

{* Inline rather than a media file, for the same reason as the script: the
   settings page is rendered by Symfony on PrestaShop 9, where the controller
   addCSS() would need is a proxy without that method. *}
{* The charte shared by the Novalo modules, then the rules of this module
   alone. A link in the page for the reason given above; its address carries
   the date of the file, so an update is not served from a cache. *}
<link rel="stylesheet" type="text/css" href="{$somcp_charte_css|escape:'html':'UTF-8'}">
<script type="text/javascript" src="{$somcp_tip_js|escape:'html':'UTF-8'}" defer></script>
<style type="text/css">
/* The heart of the Become a sponsor button, in the thank-you window. A primary
   button, so the heart is white like its text. Drawn as an image rather than
   taken from an icon font: the back office does not load the same icon fonts
   on 8 and 9, and a missing glyph left an empty gap in the button. */
.somcp-heart::before {
    content: "";
    display: inline-block;
    width: 14px;
    height: 13px;
    margin-right: 7px;
    vertical-align: -1px;
    background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 15'%3E%3Cpath fill='%23fff' d='M8 14.5 1.6 8.1A4 4 0 0 1 8 2.9a4 4 0 0 1 6.4 5.2Z'/%3E%3C/svg%3E") no-repeat center / contain;
}

.somcp-heart {
    display: inline;
}

/* The heart of the Support us button of the page header is PrestaShop's own
   icon, but its template only spaces the process-icon set from the label.
   The button is found by its address: PrestaShop rewrites its id. Only the
   settings page has the button, and only it is given the address. */
{if isset($somcp_sponsor_url)}
a[href="{$somcp_sponsor_url|escape:'html':'UTF-8'}"] > i.icon-heart {
    margin-right: 6px;
}
{/if}

/* A native dialog dressed as the back office modal. Its own box is cleared so
   only modal-content draws the frame. */
.somcp .somcp-sponsor,
.somcp .somcp-dialog {
    width: 520px;
    max-width: calc(100% - 32px);
    padding: 0;
    border: 0;
    background: transparent;
    overflow: visible;
}

.somcp .somcp-sponsor::backdrop,
.somcp .somcp-dialog::backdrop {
    background: rgba(0, 0, 0, .45);
}

.somcp .somcp-sponsor .modal-body {
    text-align: center;
    padding: 24px 28px;
}

.somcp .somcp-sponsor-heart {
    display: block;
    width: 110px;
    height: 102px;
    margin: 0 auto 12px;
    color: #db61a2;
}

/* The update window can list a hundred points, and the window of a module
   its hundred tools: the body scrolls, the title and the buttons stay in
   view. */
.somcp .somcp-update-dialog {
    width: 640px;
}

.somcp .somcp-list-dialog {
    width: 960px;
}

.somcp .somcp-update-dialog .modal-body {
    max-height: calc(100vh - 220px);
    overflow-y: auto;
}

/* In the window of a list only the rows scroll: the search stays above them
   and the pages under them, whatever the height of the screen. */
.somcp .somcp-list-dialog .modal-body {
    display: flex;
    flex-direction: column;
    max-height: calc(100vh - 220px);
    overflow: hidden;
}

.somcp .somcp-list-dialog .modal-body > * {
    flex: 0 0 auto;
}

.somcp .somcp-list-dialog .somcp-list-scroll {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
}

/* The names of the columns stay over the rows that scroll under them. */
.somcp .somcp-list-dialog .somcp-list-scroll > .table > thead > tr > th {
    position: sticky;
    top: 0;
    z-index: 1;
    background-color: #fff;
}

/* Three columns read at less than the width the charte keeps for a table. */
.somcp .somcp-list-dialog .somcp-list-scroll > .table {
    min-width: 520px;
}

.somcp .somcp-update-list {
    padding-left: 20px;
    margin-bottom: 16px;
}

.somcp .somcp-update-list li {
    margin-bottom: 4px;
}

.somcp .somcp-update-reconnect {
    margin: 0;
    padding: 10px 12px;
    border-radius: 4px;
    background: #f1f7fd;
}

.somcp .somcp-update-notice {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

/* A pane is hidden, never removed: the settings form spans two of them and
   posts every field from whichever page holds the Save button. */
.somcp .somcp-pane[hidden] {
    display: none;
}

/* The back office draws a heavy outline on every focused link and button
   (.bootstrap a:focus), and a clicked button keeps the focus, so the box
   stayed around it until the merchant clicked elsewhere. It is dropped for a
   mouse click only: :focus-visible keeps it for someone moving with the
   keyboard. */
.somcp .btn:focus:not(:focus-visible) {
    outline: 0;
}

.somcp .somcp-foot {
    font-size: 12px;
}

/* The credit now sits in a panel title, which the back office writes in
   capitals and bold: undone here so it keeps its footnote look. */
.somcp .panel-heading .somcp-foot {
    font-weight: normal;
    text-transform: none;
}

/* Address block: one row per shop, the shop name as a quiet heading above
   PrestaShop's own input group, so the address and its Copy button look like
   every other field of the back office. */
.somcp .somcp-endpoint + .somcp-endpoint {
    margin-top: 12px;
}

.somcp .somcp-endpoint-shop {
    text-transform: uppercase;
    letter-spacing: .06em;
    font-size: 11px;
    font-weight: 700;
    color: #6c7a89;
    margin-bottom: 6px;
}

/* Retry sits at the right of the sentence it answers, on the same line, and
   drops under it only when the line is too narrow. */
.somcp .somcp-relay-line {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
    margin-top: 6px;
}

.somcp .somcp-relay-steps > li .somcp-relay-line p {
    margin: 0;
}

.somcp .somcp-relay-line > div,
.somcp .somcp-relay-line > p {
    flex: 1 1 260px;
    min-width: 0;
}

/* Bootstrap's buttons set display themselves and would show through the
   hidden attribute the pairing screen toggles. */
.somcp .somcp-relay-steps [hidden] {
    display: none !important;
}

/* The pairing of a local assistant: one row per step, its mark telling
   whether it is done, being checked, given up, or the one to do now. */
.somcp .somcp-relay-progress .progress {
    height: 8px;
    margin: 16px 0;
}

.somcp .somcp-relay-steps {
    list-style: none;
    margin: 0;
    padding: 0;
}

.somcp .somcp-relay-steps > li {
    display: flex;
    gap: 12px;
    padding: 12px 0;
    border-top: 1px solid #eef0f3;
    color: #6c7a89;
}

.somcp .somcp-relay-steps > li:first-child {
    border-top: 0;
}

.somcp .somcp-relay-steps > li p {
    margin: 6px 0 0;
}

.somcp .somcp-relay-steps > li > div {
    flex: 1 1 auto;
    min-width: 0;
}

.somcp .somcp-relay-mark {
    flex: 0 0 auto;
    width: 22px;
    height: 22px;
    margin-top: 1px;
    border-radius: 50%;
    border: 2px solid #c9ced6;
    box-sizing: border-box;
}

.somcp .somcp-relay-steps > li.is-done,
.somcp .somcp-relay-steps > li.is-checking,
.somcp .somcp-relay-steps > li.is-current,
.somcp .somcp-relay-steps > li.is-failed {
    color: inherit;
}

.somcp .is-done > .somcp-relay-mark {
    border-color: #4cbb6c;
    background: #4cbb6c url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath d='M4 8.5l2.5 2.5L12 5.5' fill='none' stroke='%23fff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center / 14px no-repeat;
}

.somcp .is-checking > .somcp-relay-mark {
    border-color: #25b9d7;
    border-right-color: transparent;
    animation: somcp-relay-spin 0.9s linear infinite;
}

.somcp .is-current > .somcp-relay-mark {
    border-color: #25b9d7;
    background: #25b9d7;
    box-shadow: inset 0 0 0 4px #fff;
}

.somcp .is-failed > .somcp-relay-mark {
    border-color: #e08f95;
    background: #e08f95;
}

@keyframes somcp-relay-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Read aloud or copied by hand into the relay: big enough to read from a
   step back, and in a font where letters and digits cannot be mistaken. */
.somcp .somcp-relay-code code {
    display: inline-block;
    font-family: "SFMono-Regular", Menlo, Consolas, monospace;
    font-size: 28px;
    letter-spacing: 4px;
    padding: 6px 14px;
}

.somcp #somcp-relay-command {
    font-family: "SFMono-Regular", Menlo, Consolas, monospace;
}

.somcp .somcp-endpoint input[readonly] {
    font-family: "SFMono-Regular", Menlo, Consolas, monospace;
    background: #fff;
    cursor: text;
}

/* The diagnostic bar: shop picker and button on one line, so the merchant
   reads "run this, on that shop" as a single sentence. */
/* The shop picker and its button sit right under the results of the last run,
   and the table's own bottom margin is not enough to keep them from reading as
   one more row of it. */
.somcp .somcp-diag-run {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 18px;
}

.somcp .somcp-diagnostic {
    margin-bottom: 0;
}

.somcp .somcp-diagnostic th {
    white-space: nowrap;
    width: 1%;
}

.somcp .somcp-log code {
    white-space: nowrap;
}

/* The window of a call. What the journal knows of it is a list of short
   facts, two to a row, with no rule between them: a ruled table made nine
   lines of it. The changes under it keep one faint rule per row. */
.somcp #somcp-call-dialog {
    width: 860px;
}

.somcp #somcp-call-dialog .modal-body {
    max-height: calc(100vh - 220px);
    overflow-y: auto;
}

.somcp .somcp-call-facts {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px 24px;
    margin: 0 0 20px;
    padding: 14px 16px;
    border-radius: 4px;
    background: #f8f9fb;
}

.somcp .somcp-call-facts dt {
    margin: 0 0 2px;
    color: #6c868e;
    font-size: 12px;
    font-weight: 400;
}

.somcp .somcp-call-facts dd {
    margin: 0;
    color: #363a41;
    word-break: break-word;
}

.somcp .somcp-call-changes {
    width: 100%;
    border-collapse: collapse;
}

.somcp .somcp-call-changes th {
    padding: 0 12px 8px 0;
    color: #6c868e;
    font-size: 12px;
    font-weight: 400;
    text-align: left;
}

.somcp .somcp-call-changes td {
    padding: 10px 12px 10px 0;
    border-top: 1px solid #eff1f2;
    vertical-align: top;
    word-break: break-word;
}

.somcp .somcp-call-changes code {
    white-space: nowrap;
}

.somcp .somcp-call-changes .somcp-call-act td {
    padding-top: 0;
    border-top: 0;
    text-align: right;
}

.somcp .somcp-call-changes .somcp-call-undone .somcp-call-after {
    font-weight: 400;
    text-decoration: line-through;
}

.somcp .somcp-call-changes .somcp-call-before {
    color: #6c868e;
}

.somcp .somcp-call-changes .somcp-call-after {
    font-weight: 600;
}

@media (max-width: 767px) {
    .somcp .somcp-call-facts {
        grid-template-columns: 1fr;
    }
}

.somcp .somcp-log-actions {
    white-space: nowrap;
}

/* The eye of a line, alone: no frame around it, the colour of a link under
   the pointer and a ring when the keyboard reaches it. */
.somcp .somcp-log-eye {
    display: inline-block;
    padding: 2px 6px;
    color: #6c868e;
    font-size: 16px;
    line-height: 1;
    text-decoration: none;
}

.somcp .somcp-log-eye:hover,
.somcp .somcp-log-eye:focus {
    color: #25b9d7;
    text-decoration: none;
}

.somcp .somcp-log-eye:focus-visible {
    outline: 2px solid #25b9d7;
    outline-offset: 2px;
    border-radius: 3px;
}

.somcp .somcp-log-failure td {
    background: #fdf3f4;
}

/* File deposit screen: narrow column, because the merchant has one decision to
   make and a full-width back office table buries it. */
.somcp-consent {
    max-width: 680px;
    margin: 0 auto;
}

.somcp-consent .somcp-lead {
    font-size: 15px;
}

.somcp-consent .somcp-facts th {
    width: 35%;
    white-space: nowrap;
}

.somcp-consent .somcp-scopes {
    margin-bottom: 16px;
}

.somcp-consent .somcp-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 12px 0;
}


.somcp-consent .somcp-actions-go {
    display: inline-flex;
    gap: 8px;
}

/* The deposit area. A merchant arriving here has been sent by an assistant and
   is not looking for a form to fill in - they want to drop what they were
   asked for and go back. So the whole rectangle is the target, the file input
   itself is hidden behind it, and dragging works as well as clicking. */
.somcp-consent .somcp-drop {
    display: block;
    margin-top: 18px;
    border: 2px dashed #bfc9d4;
    border-radius: 6px;
    background: #fafbfc;
    padding: 28px 16px;
    text-align: center;
    cursor: pointer;
    transition: border-color .15s, background .15s;
}

.somcp-consent .somcp-drop:hover,
.somcp-consent .somcp-drop.is-over {
    border-color: #25b9d7;
    background: #f2fbfd;
}

.somcp-consent .somcp-drop input[type="file"] {
    display: none;
}

/* Both are spans so the whole label stays one click target, so each has to be
   told to take its own line. */
.somcp-consent .somcp-drop-title {
    display: block;
    font-weight: 600;
    margin-bottom: 6px;
}

.somcp-consent .somcp-drop-hint {
    display: block;
    color: #6c7a89;
    font-size: 12px;
}

/* The names of what is about to be sent, listed under the target so the
   merchant sees their own choice before pressing anything. */
.somcp-consent .somcp-chosen {
    margin: 10px 0 0;
    padding: 0;
    list-style: none;
    font-size: 13px;
}

.somcp-consent .somcp-chosen li {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 3px 0;
    color: #363a41;
}

/* Dropping one file from the pile before sending. Small, quiet, and only
   meaningful next to the name it belongs to. */
.somcp-consent .somcp-drop-one {
    border: 0;
    background: none;
    color: #98a3b0;
    font-size: 16px;
    line-height: 1;
    padding: 0 2px;
    cursor: pointer;
}

.somcp-consent .somcp-drop-one:hover {
    color: #c0392b;
}

/* A file the page turned away before sending anything. Said in place, next to
   its own name, rather than as one message above the list. */
.somcp-consent .somcp-chosen li.somcp-rejected {
    color: #c0392b;
}

.somcp-consent .btn[disabled] {
    opacity: .5;
    cursor: default;
}

/* Every list on these two pages ends the same way. PrestaShop draws a rule
   above each row and none below the last, so a table stopped in mid-air and
   whatever came next - a button, a form - sat against its final line and read
   as one more row of it. Close the table, then leave the same gap the tool
   paging already leaves under its own. */
.somcp .table,
.somcp-consent .table {
    border-bottom: 1px solid #eef1f4;
}

.somcp .table + form,
.somcp .table + .somcp-actions,
.somcp-consent .table + form,
.somcp-consent .table + p,
.somcp-consent .table + h4,
.somcp-consent .table + .alert {
    margin-top: 18px;
}

/* Inheritance control: deliberately quiet. It sits under every setting on a
   multistore shop, so it must read as a note, not compete with the field. */
.somcp .somcp-inherit {
    margin-top: 6px;
    font-size: 12px;
}

.somcp .somcp-inherit label {
    font-weight: normal;
    margin: 0 8px 0 0;
}

/* Buttons under a list, on the right: the tool paging, and the button that
   adds an assistant. The paging stays hidden until the script takes over, so
   a page without JavaScript shows the whole list rather than two dead
   buttons. */
.somcp .somcp-tools-nav,
.somcp .somcp-panel-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    /* The same gap the diagnostic leaves under its own table: buttons sitting
       against the last row read as one more row of it. */
    margin-top: 18px;
}

.somcp .somcp-tools-nav[hidden] {
    display: none;
}

.somcp .somcp-tools-count {
    color: #6c868e;
    font-size: 12px;
}

/* Host names as tags, drawn like the tags of a product page: a field that
   grows with its content, one pill per name, the typing area after the last. */
.somcp .somcp-tags {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
    height: auto;
    min-height: 34px;
    padding: 3px 6px;
    cursor: text;
}

.somcp .somcp-tags.is-disabled {
    background: #eee;
    cursor: not-allowed;
}

.somcp .somcp-tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 4px 2px 8px;
    border-radius: 3px;
    background: #25b9d7;
    color: #fff;
    font-size: 12px;
    line-height: 18px;
}

.somcp .somcp-tags.is-disabled .somcp-tag {
    background: #a8b4bd;
}

.somcp .somcp-tag-remove {
    border: 0;
    background: none;
    color: inherit;
    font-size: 15px;
    line-height: 1;
    padding: 0 2px;
    opacity: .8;
    cursor: pointer;
}

.somcp .somcp-tag-remove:hover {
    opacity: 1;
}

.somcp .somcp-tags-input {
    flex: 1 0 120px;
    border: 0;
    outline: 0;
    background: transparent;
    min-height: 24px;
    padding: 0 2px;
}

/* The suggestions under the field: quiet outlined pills, so they read as
   something on offer rather than something already chosen. */
.somcp .somcp-tags-suggest {
    margin: 8px 0 0;
    font-size: 12px;
}

.somcp .somcp-tags-suggest[hidden],
.somcp .somcp-tag-suggest[hidden] {
    display: none;
}

.somcp .somcp-tag-suggest {
    margin: 2px 4px 2px 0;
    padding: 1px 8px;
    border: 1px dashed #bfc9d4;
    border-radius: 3px;
    background: #fff;
    color: #363a41;
    font-size: 12px;
    line-height: 18px;
    cursor: pointer;
}

.somcp .somcp-tag-suggest:hover {
    border-color: #25b9d7;
}

.somcp .somcp-tag-suggest[disabled] {
    opacity: .5;
    cursor: not-allowed;
}

/* An icon in a button keeps a gap before its label. Inside an alert the back
   office lays the icon out its own way, and on the update notice it ran into
   the first letter of Download the zip and See what is new. */
.somcp .btn > [class^="icon-"],
.somcp .btn > [class*=" icon-"] {
    display: inline-block;
    position: static;
    margin-right: 4px;
}

/* The head of the page as PrestaShop's own module pages draw theirs: the
   name in capitals, then the words of the module, in one white band over the
   grey of the page. The head is fixed and as high as PrestaShop makes it, so
   the words cannot go in it: they are a band of their own, pulled up under
   it, which takes over its line. */
#main .page-head {
    border-bottom: 0;
}

/* The grey of the page shows on PrestaShop 8 too, which paints the space of
   a page white like its head. */
#main {
    background-color: transparent;
}

#main .page-head .page-title {
    font-weight: 700;
    text-transform: uppercase;
}

/* PrestaShop's Help button leads to its documentation of this page, which
   it does not have. */
#main .page-head li:has(> .btn-help),
#main .page-head .btn-help {
    display: none;
}

/* On a tablet and on a phone PrestaShop keeps its head fixed, on one line,
   and folds the buttons behind a Menu: the name of the module was cut, its
   one button hidden or cut too, and the head stayed over the page while the
   words under it scrolled away. There the head scrolls with the page, the
   name takes the lines it needs and the button is shown as it is. */
@media (max-width: 1023px) {
    /* The head sits in the padding of the page: its white reaches both
       edges the way the band of words under it does, and two pixels under
       it, where a height that is not a whole number of pixels left a grey
       seam before that band. */
    #main .page-head {
        position: static;
        height: auto;
        background-color: #fff;
        box-shadow: 0 0 0 100vmax #fff;
        clip-path: inset(0 -100vmax -2px);
    }

    #main .page-head .wrapper {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px 16px;
        height: auto;
        padding-right: 0;
        padding-left: 0;
    }

    /* PrestaShop 8 clears its floats with two empty boxes, which a row
       would count as items and space like the others. */
    #main .page-head .wrapper::before,
    #main .page-head .wrapper::after {
        content: none;
    }

    #main .page-head .wrapper .page-title {
        flex: 1 1 220px;
        min-width: 0;
        height: auto;
        margin-bottom: 0;
        overflow: visible;
        white-space: normal;
    }

    #main .page-head .wrapper .page-bar {
        flex: 0 0 auto;
        width: auto;
        height: auto;
    }

    /* PrestaShop shows its Menu and folds the buttons with !important:
       nothing weaker shows the one button this page has. */
    #main .page-head .page-bar .btn-toolbar > .dropdown-toolbar {
        display: none !important;
    }

    #main .page-head .page-bar .btn-toolbar > #toolbar-nav {
        display: flex !important;
        height: auto !important;
        margin: 0;
        padding: 0;
    }

    /* The room PrestaShop 8 keeps around a folded menu. */
    #main .page-head .page-bar .btn-toolbar {
        padding: 0;
    }

    #main .page-head .page-bar #toolbar-nav .toolbar_btn {
        margin: 0;
    }

    #main .page-head .page-bar .toolbar_btn > div {
        white-space: nowrap;
    }

    /* The room PrestaShop leaves over the page is the height of a fixed
       head: in the flow the head takes that room itself. */
    #main #content {
        padding-top: 0;
    }

    /* Pulled up under a fixed head on a wide screen; here it follows it. */
    #main .somcp .somcp-intro {
        margin-top: 0;
    }
}

@media (max-width: 767px) {
    #main .page-head .page-title {
        font-size: 22px;
        line-height: 1.25;
    }
}

.somcp .somcp-intro {
    margin: -24px 0 24px;
    padding: 8px 0 16px;
    background-color: #fff;
    /* The white and its line reach both edges of the page without moving
       anything: the padding around the page is not the same on PrestaShop 8
       and 9, and a shadow is drawn outside the layout. */
    box-shadow: 0 -100vmax 0 100vmax #fff, 0 1px 0 100vmax #ddd;
    clip-path: inset(0 -100vmax -1px);
    font-size: 14px;
    line-height: 1.5;
}

/* The modules publishing tools or prompts, one card each, as PrestaShop's
   MCP server draws its own: the logo, the name and what it publishes, the
   switch on the right, the button under them. Lower than the cards of the
   pages, being the head of a list. */
.nv .nv-cards.somcp-publishers {
    gap: 16px;
    margin: 16px 0 24px;
}

.nv .nv-cards .nv-card.somcp-publisher {
    flex-direction: column;
    align-items: stretch;
    justify-content: space-between;
    gap: 12px;
    min-height: 0;
    padding: 16px 20px;
}

.somcp .somcp-publisher-head {
    display: flex;
    align-items: center;
    gap: 12px;
}

.somcp .somcp-publisher-head > img,
.somcp .somcp-publisher-head > i {
    flex: 0 0 40px;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
}

.somcp .somcp-publisher-head > i {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f1f3f4;
    font-size: 18px;
}

.somcp .somcp-publisher-name {
    flex: 1 1 auto;
    min-width: 0;
}

.somcp .somcp-publisher-name strong {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.somcp .somcp-publisher-name small {
    display: block;
}

.somcp .somcp-publisher-manage {
    align-self: flex-start;
    padding: 0;
    color: inherit;
    text-decoration: underline;
}

/* Need help?: its buttons on one line, wrapping on a phone, and the line to
   copy no wider than what it holds. */
.somcp .somcp-help-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 12px 0 20px;
}

.somcp .somcp-help-context {
    max-width: 640px;
}

/* The rows of a module switched off on its card keep their own switches,
   dimmed like those of a group switched off. */
.somcp tr.somcp-module-off [data-somcp-column] {
    opacity: .5;
}

/* The name of a group opens it. No tint on its row: the bold name and the
   caret tell it from the tools, as in a list of the back office. */
.somcp [data-somcp-head] > td:first-child {
    cursor: pointer;
}

.somcp .somcp-group-caret {
    padding: 0;
    margin-right: 4px;
    border: 0;
    background: none;
    color: inherit;
    line-height: 1;
    vertical-align: middle;
    cursor: pointer;
}

/* A size of its own, so the scope under the name lines up with the name
   whatever size the back office gives its icons. */
.somcp .somcp-group-caret .material-icons {
    width: 18px;
    font-size: 18px;
}

.somcp .somcp-group-caret[aria-expanded="false"] .material-icons {
    transform: rotate(-90deg);
}

/* The scope under the name, aligned on the name rather than on the caret:
   the caret's width and its margin. */
.somcp [data-somcp-head] > td:first-child > small {
    padding-left: 22px;
}

/* Our other modules, under the cards of the pages: their title and the line
   under it. */
.somcp .somcp-modules-head {
    margin: 10px 0 20px;
}

.somcp .somcp-modules-head h2 {
    margin: 0 0 4px;
    font-size: 22px;
    font-weight: 600;
}

.somcp .somcp-modules-head p {
    margin: 0;
}

/* One module a line, in three columns as the module manager lists them: the
   logo, the name with what it does, the two buttons one above the other,
   each as wide as the wider. On a phone the buttons go under, side by side. */
.somcp .somcp-modules {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin-bottom: 30px;
}

.somcp .somcp-module {
    display: grid;
    grid-template-columns: 56px minmax(0, 1fr) auto;
    align-items: center;
    gap: 20px;
    padding: 20px 24px;
    border: 1px solid #d3d8db;
    border-radius: 4px;
    background: #fff;
}

.somcp .somcp-module > img,
.somcp .somcp-module-logo {
    width: 56px;
    height: 56px;
    border-radius: 12px;
}

.somcp .somcp-module-logo {
    display: block;
    background: #f1f3f4;
}

.somcp .somcp-module-text strong,
.somcp .somcp-module-text small {
    display: block;
}

.somcp .somcp-module-text strong {
    font-size: 16px;
}

.somcp .somcp-module-text small {
    margin-top: 2px;
}

.somcp .somcp-module-text p {
    display: -webkit-box;
    margin: 6px 0 0;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    line-clamp: 3;
}

.somcp .somcp-module-actions {
    display: flex;
    flex-direction: column;
    gap: 8px;
    /* The buttons of every line in one column, whatever each module has. */
    min-width: 180px;
}

.somcp .somcp-module-actions .btn {
    white-space: nowrap;
}

@media (max-width: 767px) {
    .somcp .somcp-module {
        grid-template-columns: 56px minmax(0, 1fr);
    }

    .somcp .somcp-module-actions {
        grid-column: 1 / -1;
        flex-direction: row;
        flex-wrap: wrap;
        min-width: 0;
    }
}

/* Meet our contributors: one row that never wraps - the top contributor,
   then a page of as many cards as the row holds, six at most, then the link
   to everyone past them. Every card has the width of the top one, so a
   count and a share each keep to one line. */
.somcp .somcp-contributors {
    display: flex;
    flex-wrap: nowrap;
    align-items: stretch;
    gap: 8px;
    overflow: hidden;
    margin: 0;
}

.somcp .somcp-contributor {
    box-sizing: border-box;
    display: flex;
    /* Narrower screens shrink the cards rather than cut the last one off. */
    flex: 0 1 152px;
    flex-direction: column;
    min-width: 112px;
    align-items: center;
    width: 152px;
    padding: 12px 8px;
    border: 1px solid #dbe6e9;
    border-radius: 4px;
    font-size: 13px;
    text-align: center;
}

.somcp .somcp-contributor[hidden] {
    display: none;
}

.somcp .somcp-contributor > a {
    width: 100%;
}

.somcp .somcp-contributor img {
    display: block;
    margin: 0 auto 8px;
    border-radius: 50%;
}

.somcp .somcp-contributor-name {
    display: block;
    overflow: hidden;
    font-weight: bold;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.somcp .somcp-contributor-share {
    margin-top: 3px;
    color: #6c868e;
    font-size: 12px;
    line-height: 1.35;
}

.somcp .somcp-contributor-top {
    flex: 0 0 152px;
    width: 152px;
    border-color: #25b9d7;
    background: #f4fbfd;
}

.somcp .somcp-contributor-badge {
    margin-top: 6px;
    background: #25b9d7;
    font-size: 11px;
}

.somcp .somcp-contributors-sep {
    flex: 0 0 1px;
    margin: 0 2px;
    background: #dbe6e9;
}

/* Pushed to the right end of the row whatever the page holds. */
.somcp .somcp-contributor-all {
    flex-shrink: 0;
    justify-content: center;
    margin-left: auto;
    border-style: dashed;
    border-color: #25b9d7;
    font-weight: bold;
}

.somcp .somcp-contributor-total {
    display: block;
    width: 64px;
    height: 64px;
    margin: 0 auto 8px;
    border-radius: 50%;
    background: #e8f7fb;
    font-size: 16px;
    line-height: 64px;
}

/* The button and the pages go on two lines where one cannot hold both:
   on a phone the last button of the pages was cut at the edge. */
.somcp .somcp-contributors-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
    margin-top: 14px;
}

.somcp .somcp-contributors-bar .btn {
    white-space: nowrap;
}

.somcp .somcp-contributors-bar .somcp-tools-nav {
    margin-top: 0;
}
</style>

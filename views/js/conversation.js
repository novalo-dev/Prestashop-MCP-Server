/**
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
 */

/* Draws a conversation of the chatbot in the back office as the customer saw
   it, and on a thread of Customer Service puts the button that opens it with
   the actions of the thread. */
(function () {
    'use strict';

    // The colour of the words over the merchant's colour, and a line around
    // a colour too light to be told from the white of the window: the chat
    // of the shop makes the same two choices.
    function over(colour) {
        var red = parseInt(colour.substr(1, 2), 16);
        var green = parseInt(colour.substr(3, 2), 16);
        var blue = parseInt(colour.substr(5, 2), 16);
        var light = (red * 299 + green * 587 + blue * 114) / 1000;

        return { words: light > 150 ? '#0f172a' : '#ffffff', edge: light > 225 ? '#c7d0e0' : 'transparent' };
    }

    function draw(talk) {
        var colour = talk.getAttribute('data-accent') || '';
        // Checked again here: a custom property takes any text.
        if (/^#[0-9a-f]{6}$/i.test(colour)) {
            var look = over(colour);
            talk.style.setProperty('--somcp-talk-accent', colour);
            talk.style.setProperty('--somcp-talk-on-accent', look.words);
            talk.style.setProperty('--somcp-talk-edge', look.edge);
        }
        if (!window.somcpChatText || typeof window.somcpChatText.markdown !== 'function') {
            // Without the shared script an answer stays the text it is.
            return;
        }
        talk.querySelectorAll('[data-somcp-talk-text]').forEach(function (said) {
            said.innerHTML = window.somcpChatText.markdown(said.textContent);
            said.classList.add('is-drawn');
            // A link of an answer leads to the shop: the employee keeps the
            // page he reads the conversation on.
            said.querySelectorAll('a').forEach(function (link) {
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
            });
        });
    }

    function start() {
        document.querySelectorAll('[data-somcp-talk]').forEach(draw);

        var button = document.getElementById('somcp-talk-open');
        var dialog = document.getElementById('somcp-talk-dialog');
        if (!button || !dialog || typeof dialog.showModal !== 'function') {
            return;
        }
        // The button that forwards the thread is in the actions of the
        // thread on both forms of the page, under another name on each; a
        // page without it gets the button above its content, never left in
        // the header bar it was printed in.
        var forward = document.querySelector('button[data-target="#forwardThreadModal"]');
        var older = forward ? null : document.querySelector('#content button[data-target="#myModal"]');
        var content = document.querySelector('#main-div .content-div') || document.getElementById('content') || document.body;
        if (forward) {
            forward.insertAdjacentElement('afterend', button);
        } else if (older) {
            // The older page draws its buttons its own way: this one takes
            // the look of the one it stands beside.
            button.className = older.className;
            older.insertAdjacentElement('afterend', button);
        } else {
            content.insertBefore(button, content.firstChild);
        }
        document.body.appendChild(dialog);
        button.hidden = false;
        button.addEventListener('click', function () {
            dialog.showModal();
        });
        dialog.addEventListener('click', function (event) {
            // A click on the veil lands on the dialog itself.
            if (event.target === dialog || event.target.closest('[data-somcp-talk-close]')) {
                dialog.close();
            }
        });
    }

    // Deferred, this runs before the script it shares with the built-in
    // assistant when that one comes later in the page: it waits for the
    // page to be read, by when every deferred script has run.
    if (document.readyState === 'complete') {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start);
    }
})();

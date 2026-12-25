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

/*
 * How a chat of the module reads an answer: the Markdown an assistant writes,
 * turned into the few elements a conversation needs, on text escaped first.
 * And how it hears a message: the dictation of the browser, written into the
 * field as it is said. And how an answer is written out, word after word, and
 * which clock the one who writes reads.
 * One file for the built-in assistant of the back office and for the chat
 * bubble of the storefront, so an answer reads the same in both and a fix to
 * one is a fix to the other. Plain JavaScript and no library.
 */
(function () {
    'use strict';

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // The Markdown assistants write in an answer, on text already escaped:
    // titles, lists, tables, quotes, rules and code. Nothing in it becomes
    // HTML of its own - a <p> the model wrote shows as text - and links are
    // kept only when they are http or https.
    function markdown(value) {
        var lines = escapeHtml(value).split(/\r?\n/);
        var html = '';
        var list = '';
        var i = 0;
        var closeList = function () {
            if (list) {
                html += '</' + list + '>';
                list = '';
            }
        };

        while (i < lines.length) {
            var line = lines[i];
            if (/^\s*```/.test(line)) {
                closeList();
                var code = [];
                i += 1;
                while (i < lines.length && !/^\s*```/.test(lines[i])) {
                    code.push(lines[i]);
                    i += 1;
                }
                html += '<pre><code>' + code.join('\n') + '</code></pre>';
                i += 1;
                continue;
            }
            if (isRow(line) && i + 1 < lines.length && isSeparator(lines[i + 1])) {
                closeList();
                html += table(lines, i);
                i += 2;
                while (i < lines.length && isRow(lines[i])) {
                    i += 1;
                }
                continue;
            }
            var heading = /^\s*(#{1,6})\s+(.*?)\s*#*\s*$/.exec(line);
            if (heading) {
                closeList();
                var level = heading[1].length <= 2 ? 'h3' : 'h4';
                html += '<' + level + '>' + inline(heading[2]) + '</' + level + '>';
                i += 1;
                continue;
            }
            if (/^\s*([-*_])(\s*\1){2,}\s*$/.test(line)) {
                closeList();
                html += '<hr>';
                i += 1;
                continue;
            }
            var quote = /^\s*&gt;\s?(.*)$/.exec(line);
            if (quote) {
                closeList();
                html += '<blockquote>' + inline(quote[1]) + '</blockquote>';
                i += 1;
                continue;
            }
            var bullet = /^\s*[-*+]\s+(.*)$/.exec(line);
            var number = /^\s*\d+[.)]\s+(.*)$/.exec(line);
            if (bullet || number) {
                var kind = bullet ? 'ul' : 'ol';
                if (list !== kind) {
                    closeList();
                    html += '<' + kind + '>';
                    list = kind;
                }
                html += '<li>' + inline((bullet || number)[1]) + '</li>';
                i += 1;
                continue;
            }
            closeList();
            if (line.trim() !== '') {
                html += '<p>' + inline(line) + '</p>';
            }
            i += 1;
        }
        closeList();

        return html;
    }

    function isRow(line) {
        return /^\s*\|.*\|\s*$/.test(line);
    }

    function isSeparator(line) {
        return isRow(line) && cells(line).every(function (cell) {
            return /^:?-+:?$/.test(cell);
        });
    }

    function cells(line) {
        return line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map(function (cell) {
            return cell.trim();
        });
    }

    // A table from its header row at start, its separator, and every row
    // after them. Wrapped in a box that scrolls sideways, so a wide table
    // never widens the chat.
    function table(lines, start) {
        var aligns = cells(lines[start + 1]).map(function (cell) {
            if (/^:-+:$/.test(cell)) {
                return 'center';
            }
            return /-:$/.test(cell) ? 'right' : '';
        });
        var row = function (line, tag) {
            return '<tr>' + cells(line).map(function (cell, index) {
                var align = aligns[index] ? ' style="text-align:' + aligns[index] + '"' : '';
                return '<' + tag + align + '>' + inline(cell) + '</' + tag + '>';
            }).join('') + '</tr>';
        };
        var out = '<div class="somcp-table"><table><thead>' + row(lines[start], 'th') + '</thead><tbody>';
        for (var i = start + 2; i < lines.length && isRow(lines[i]); i += 1) {
            out += row(lines[i], 'td');
        }
        return out + '</tbody></table></div>';
    }

    function inline(value) {
        return value
            .replace(/`([^`]+)`/g, '<code>$1</code>')
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[\s(])\*([^*\s][^*]*?)\*(?=[\s).,;:!?]|$)/g, '$1<em>$2</em>')
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    }

    // Dictation, where the browser has its own speech recognition (Chrome,
    // Edge, Safari and their kin, not Firefox). The browser hears and writes:
    // the module records nothing and sends no sound anywhere.
    function canDictate() {
        return typeof (window.SpeechRecognition || window.webkitSpeechRecognition) === 'function';
    }

    // Makes a button the microphone of a field: a click starts the dictation,
    // which is written after what the field already holds, and another stops
    // it. labels: { start, stop }, read aloud by a screen reader. changed is
    // called each time the field is written to, so the chat grows it and
    // wakes its send button.
    //
    // It listens as a microphone does: until it is told to stop. A browser
    // ends a dictation by itself after a breath of silence, in the middle of
    // a sentence being thought out, so it is started again each time, on what
    // the field then holds, until the button is clicked, the message leaves
    // or nothing has been said for SILENCE_MS.
    //
    // While it listens the button wears is-listening and shows moving bars in
    // place of its drawing (the style sheet of each chat draws them); they
    // quicken with is-hearing for a moment each time words come in.
    // Answers what cuts the dictation short, for a message sent meanwhile.
    var SILENCE_MS = 60000;

    function dictation(field, button, labels, changed) {
        var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
        var listening = null;
        var wanted = false;
        var silence = null;
        var lively = null;
        var began = 0;
        var short = 0;
        var bars = document.createElement('span');
        bars.className = 'somcp-hearing';
        bars.setAttribute('aria-hidden', 'true');
        for (var bar = 0; bar < 4; bar++) {
            bars.appendChild(document.createElement('i'));
        }
        button.appendChild(bars);

        var rest = function () {
            wanted = false;
            listening = null;
            window.clearTimeout(silence);
            window.clearTimeout(lively);
            button.classList.remove('is-listening', 'is-hearing');
            button.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-label', labels.start || '');
        };
        var hush = function () {
            window.clearTimeout(silence);
            silence = window.setTimeout(function () {
                wanted = false;
                if (listening) {
                    listening.stop();
                }
            }, SILENCE_MS);
        };
        var listen = function () {
            var heard;
            try {
                heard = new Recognition();
            } catch (error) {
                rest();
                button.hidden = true;
                return;
            }
            var typed = field.value.replace(/\s+$/, '');
            heard.lang = document.documentElement.lang || navigator.language || '';
            heard.interimResults = true;
            heard.continuous = true;
            heard.onresult = function (event) {
                var said = '';
                for (var index = 0; index < event.results.length; index++) {
                    said += event.results[index][0].transcript;
                }
                var whole = (typed !== '' ? typed + ' ' : '') + said.replace(/^\s+/, '');
                field.value = field.maxLength > 0 ? whole.slice(0, field.maxLength) : whole;
                button.classList.add('is-hearing');
                window.clearTimeout(lively);
                lively = window.setTimeout(function () {
                    button.classList.remove('is-hearing');
                }, 700);
                hush();
                if (typeof changed === 'function') {
                    changed();
                }
            };
            heard.onerror = function (event) {
                // Refused once, the browser refuses every time without asking
                // again: the button goes, the field is still there to type in.
                if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                    wanted = false;
                    button.hidden = true;
                } else if (event.error !== 'no-speech' && event.error !== 'aborted') {
                    // No microphone, no network: starting again would fail the same way.
                    wanted = false;
                }
            };
            heard.onend = function () {
                // Ended at once twice in a row: the browser will not listen,
                // and asking again and again would only spin.
                short = Date.now() - began < 400 ? short + 1 : 0;
                if (wanted && short < 2) {
                    listen();
                } else {
                    rest();
                }
            };
            began = Date.now();
            try {
                heard.start();
            } catch (error) {
                rest();
                return;
            }
            listening = heard;
        };

        rest();
        button.addEventListener('click', function () {
            if (wanted) {
                wanted = false;
                if (listening) {
                    listening.stop();
                } else {
                    rest();
                }
                return;
            }
            wanted = true;
            short = 0;
            button.classList.add('is-listening');
            button.setAttribute('aria-pressed', 'true');
            button.setAttribute('aria-label', labels.stop || '');
            hush();
            listen();
        });

        return {
            stop: function () {
                wanted = false;
                if (listening) {
                    listening.abort();
                }
            }
        };
    }

    // The time zone of the browser, as the server knows it: Europe/Paris.
    function zone() {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        } catch (e) {
            return '';
        }
    }

    // An answer just received is written out as it would be typed, a few words
    // at a time, each step read as Markdown again so a list stays a list.
    // Long or short, it takes about two seconds. from is the word to go on
    // from, and turn is told after each step the words shown and whether it was
    // the last. What it gives back stops it.
    function write(node, content, from, turn) {
        var parts = String(content).split(/(\s+)/);
        var step = Math.max(2, Math.ceil(parts.length / 80));
        var shown = from || 0;
        var timer = null;
        (function next() {
            shown = Math.min(parts.length, shown + step);
            node.innerHTML = markdown(parts.slice(0, shown).join(''));
            var over = shown >= parts.length;
            if (!over) {
                timer = window.setTimeout(next, 24);
            }
            turn(shown, over);
        })();

        return function () {
            window.clearTimeout(timer);
        };
    }

    window.somcpChatText = { escapeHtml: escapeHtml, markdown: markdown, canDictate: canDictate, dictation: dictation, zone: zone, write: write };
})();

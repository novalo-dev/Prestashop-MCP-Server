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

    window.somcpChatText = { escapeHtml: escapeHtml, markdown: markdown };
})();

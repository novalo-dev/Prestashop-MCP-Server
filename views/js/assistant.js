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
 * The chat of the built-in assistant, on every back office page.
 *
 * The server makes at most one model call per request, so this page drives an
 * answer step by step: while the conversation says it is working, the next
 * step is asked for, until the answer is there or a change waits for the
 * employee's approval. Everything the model wrote is escaped before it is
 * drawn: it is text from a third party, not HTML of this module.
 */
(function () {
    'use strict';

    // The settings come escaped in an attribute of this script's own tag.
    var tag = document.getElementById('somcp-assistant-js');
    var config = null;
    try {
        config = JSON.parse((tag && tag.getAttribute('data-config')) || 'null');
    } catch (e) {
        config = null;
    }
    if (!config || !config.endpoint || document.getElementById('somcp-chat')) {
        return;
    }

    var text = config.text || {};
    var SVG = 'http://www.w3.org/2000/svg';
    // The pictures a prompt may name in its prompt.json, as stroke paths on a
    // 24 px grid. CI reads the keys of this object: a prompt naming anything
    // else fails the build, so keep one entry per line and the key as written.
    var PROMPT_ICONS = {
        spark: ['M12 3l1.8 4.6 4.7 1.9-4.7 1.8L12 16l-1.8-4.7-4.7-1.8 4.7-1.9z', 'M19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z'],
        chart: ['M3 3v18h18', 'M7 15l4-4 3 3 5-6'],
        search: ['M11 4a7 7 0 1 0 0 14 7 7 0 1 0 0-14z', 'M20 20l-3.5-3.5'],
        truck: ['M3 6h11v10H3z', 'M14 10h4l3 3v3h-7', 'M7 19a2 2 0 1 0 0-4 2 2 0 1 0 0 4z', 'M17 19a2 2 0 1 0 0-4 2 2 0 1 0 0 4z'],
        tag: ['M3 12V4h8l9 9-8 8z', 'M7.5 7.5h.01'],
        box: ['M21 8l-9-5-9 5 9 5z', 'M3 8v8l9 5 9-5V8', 'M12 13v8'],
        person: ['M12 12a4 4 0 1 0 0-8 4 4 0 1 0 0 8z', 'M4 21a8 8 0 0 1 16 0'],
        page: ['M6 2h9l5 5v15H6z', 'M14 2v6h6', 'M9 13h8', 'M9 17h6'],
        undo: ['M9 14L4 9l5-5', 'M4 9h10a6 6 0 0 1 0 12h-3'],
        rank: ['M4 20h16', 'M7 16v-6', 'M12 16V6', 'M17 16v-3'],
        plug: ['M9 2v6', 'M15 2v6', 'M6 8h12v3a6 6 0 0 1-12 0z', 'M12 17v5'],
        puzzle: ['M4 7h4a2 2 0 1 1 4 0h4v4a2 2 0 1 1 0 4v4H4z'],
        menu: ['M4 6h16', 'M4 12h16', 'M4 18h16'],
        refresh: ['M21 12a9 9 0 1 1-3-6.7L21 8', 'M21 3v5h-5'],
        bulb: ['M9 18h6', 'M10 22h4', 'M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z'],
        cart: ['M3 4h2l2.4 11h11.2L21 8H6.2', 'M9 20a1 1 0 1 0 0-2 1 1 0 1 0 0 2z', 'M18 20a1 1 0 1 0 0-2 1 1 0 1 0 0 2z']
    };
    // The pictures of the chat itself: drawn as lines in the text colour, so
    // they follow the theme and read the same on every system, unlike emoji.
    var UI_ICONS = {
        list: ['M4 6h16', 'M4 12h10', 'M4 18h7'],
        gear: ['M12 15a3 3 0 1 0 0-6 3 3 0 1 0 0 6z', 'M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z'],
        expand: ['M15 3h6v6', 'M9 21H3v-6', 'M21 3l-7 7', 'M3 21l7-7'],
        shrink: ['M4 14h6v6', 'M20 10h-6V4', 'M14 10l7-7', 'M3 21l7-7'],
        close: ['M6 6l12 12', 'M18 6L6 18'],
        plus: ['M12 5v14', 'M5 12h14'],
        up: ['M12 19V5', 'M5 12l7-7 7 7'],
        mic: ['M12 3.5a3 3 0 0 0-3 3v5a3 3 0 0 0 6 0v-5a3 3 0 0 0-3-3z', 'M6 11.5a6 6 0 0 0 12 0', 'M12 17.5v3'],
        clip: ['M21 12.5l-8.5 8.5a5 5 0 0 1-7-7L14 5.5a3.3 3.3 0 0 1 4.7 4.7L10.2 18.7a1.7 1.7 0 0 1-2.4-2.4L15.5 8.6'],
        check: ['M20 6L9 17l-5-5'],
        warn: ['M12 9v4', 'M12 17h.01', 'M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z'],
        trash: ['M3 6h18', 'M8 6V4h8v2', 'M6 6l1 14h10l1-14'],
        copy: ['M9 9h12v12H9z', 'M5 15V5a2 2 0 0 1 2-2h10'],
        chevron: ['M6 9l6 6 6-6'],
        forward: ['M9 6l6 6-6 6'],
        back: ['M15 6l-6 6 6 6'],
        shop: ['M3 9l1.5-5h15L21 9', 'M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z', 'M5 13v7h14v-7'],
        clock: ['M12 21a9 9 0 1 0 0-18 9 9 0 1 0 0 18z', 'M12 7v5l3 2'],
        globe: ['M12 21a9 9 0 1 0 0-18 9 9 0 1 0 0 18z', 'M3 12h18', 'M12 3a14 14 0 0 1 0 18', 'M12 3a14 14 0 0 0 0 18'],
        brain: ['M12 4a3 3 0 0 0-3 3 3 3 0 0 0-3 3c0 1 .4 1.8 1 2.4A3 3 0 0 0 9 18a3 3 0 0 0 3 2', 'M12 4a3 3 0 0 1 3 3 3 3 0 0 1 3 3c0 1-.4 1.8-1 2.4A3 3 0 0 1 15 18a3 3 0 0 1-3 2', 'M12 4v16']
    };
    // The switches of the + menu, in their order. A pill under the field
    // shows each one set away from how a conversation starts: thinking and
    // search start off, the memory on.
    var SWITCHES = [
        { key: 'think', icon: 'bulb', start: false },
        { key: 'web', icon: 'globe', start: false },
        { key: 'memory', icon: 'brain', start: true }
    ];
    var MAX_SUGGESTIONS = 4;
    var MAX_STEPS = 30;
    // A move still running on the server - from before a reload, or in another
    // tab - is waited for by asking again every BUSY_DELAY, up to MAX_WAITS
    // times: the server frees a conversation whose move died after 5 minutes.
    var BUSY_DELAY = 2000;
    var MAX_WAITS = 160;
    // A conversation left while it was being answered is watched every
    // WATCH_DELAY, up to MAX_WATCHES times, to mark it once the answer lands.
    var WATCH_DELAY = 5000;
    var MAX_WATCHES = 60;
    // busy: an action of the employee is on its way (send, approve, open...).
    // shown: the conversation on screen, the only one whose replies may
    // replace what is drawn. ticket and round: the latest action and the
    // latest background check; a reply to an older one is stale.
    // stuck: the messages the shop does not have, each where it was written.
    // halted: the conversation whose answer is no longer asked for.
    var state = {
        view: null, threads: [], assistants: [], prompts: [], shops: [], pickShop: false, verb: 0, query: '', busy: false, steps: 0, waits: 0,
        shown: '', ticket: 0, round: 0, left: {}, unread: {}, watches: 0, drawn: '', openings: {},
        stuck: [], halted: '', memory: false, switches: startSwitches(), switchesOf: '', writing: null, stopWriting: null
    };
    // Someone who asked his computer for less motion reads the answer at once.
    var calm = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    var panel;
    var body;
    var input;
    var sendButton;
    var micButton = null;
    var hearing = null;
    // The assistant and the model picked for a conversation not started
    // yet; an open conversation keeps its own on the server. 0 and '' stand
    // for the default assistant and its default model.
    var picker = { id: 0, model: '' };
    var pickButton;
    var pickLabel;
    var pickMenu;
    // The assistant whose models the menu lists, 0 for the list of assistants.
    var pickOpen = 0;
    var threadList;
    var foot;
    var fileInput;
    var fileList;
    var promptForm;
    // The prompt picked whose fields wait to be filled in, with their inputs.
    var filling = null;
    var addMenu;
    var addButton;
    var promptList;
    var threadRows;
    // The scheduled tasks: the entry under New conversation with the number
    // of active ones, and the list it opens in place of the conversation.
    var tasksCount;
    var tasksPane;
    var tasksRows;
    var shopBadge;
    var spendBar;
    var spendText;
    var pending = [];
    var switchRows = {};
    var switchList;

    function startSwitches() {
        var set = {};
        SWITCHES.forEach(function (one) {
            set[one.key] = one.start;
        });
        return set;
    }

    function el(tag, className, content) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (content !== undefined) {
            node.textContent = content;
        }
        return node;
    }

    function icon(name, size) {
        var paths = PROMPT_ICONS[name] || UI_ICONS[name] || PROMPT_ICONS.spark;
        var svg = document.createElementNS(SVG, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('width', String(size || 18));
        svg.setAttribute('height', String(size || 18));
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.8');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('class', 'somcp-icon');
        paths.forEach(function (d) {
            var path = document.createElementNS(SVG, 'path');
            path.setAttribute('d', d);
            svg.appendChild(path);
        });
        return svg;
    }

    // A button that shows only a picture: its name goes to screen readers and
    // to the tooltip.
    function iconButton(name, label, className) {
        var button = el('button', className || '');
        button.type = 'button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.appendChild(icon(name));
        return button;
    }

    // Escaping and Markdown are the module's own file, shared with the chat
    // bubble of the storefront: views/js/chat-text.js, loaded before this one.
    function escapeHtml(value) {
        return window.somcpChatText.escapeHtml(value);
    }

    function markdown(value) {
        return window.somcpChatText.markdown(value);
    }

    function remember(threadId) {
        try {
            window.localStorage.setItem('somcp.assistant.thread', threadId || '');
        } catch (e) {
            // Not remembered: the chat opens on the latest conversation instead.
        }
    }

    function remembered() {
        try {
            return window.localStorage.getItem('somcp.assistant.thread') || '';
        } catch (e) {
            return '';
        }
    }

    function request(action, data) {
        var form = new FormData();
        form.append('somcp_action', action);
        form.append('page', config.page || '');
        // The hour the assistant speaks of, and the one a task is set to, are
        // those of the employee's own clock.
        form.append('zone', window.somcpChatText.zone());
        Object.keys(data || {}).forEach(function (key) {
            if (key === 'files') {
                data.files.forEach(function (file) {
                    form.append('files[]', file, file.name);
                });
                return;
            }
            form.append(key, data[key]);
        });

        return fetch(config.endpoint, {
            method: 'POST',
            body: form,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().then(function (json) {
                if (!response.ok) {
                    throw new Error(json && json.error ? json.error : 'http_' + response.status);
                }
                return json;
            });
        });
    }

    // 1 200 000 reads 1.2M, in the employee's language where the browser
    // knows how to say it.
    function count(value) {
        try {
            return new Intl.NumberFormat(document.documentElement.lang || undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(Number(value || 0));
        } catch (e) {
            return String(Number(value || 0));
        }
    }

    // Four decimals: a conversation costs fractions of a cent, which two
    // decimals showed as $0.00.
    function money(value) {
        return '$' + Number(value || 0).toFixed(4);
    }

    // written says the reply answers what the employee just did, in a
    // conversation that may have had no message on screen yet.
    function absorb(json, written) {
        begin(state.view, json.view, written);
        state.view = json.view;
        state.shown = state.view ? state.view.thread_id : '';
        // Taken from the server when another conversation comes on screen
        // only: a switch flipped while an answer is coming is not undone by
        // that answer, and goes with the next message.
        var opened = state.view && state.view.thread_id ? state.view.thread_id : '';
        if (opened !== state.switchesOf) {
            state.switchesOf = opened;
            state.switches = startSwitches();
            SWITCHES.forEach(function (one) {
                if (opened && state.view.switches && one.key in state.view.switches) {
                    state.switches[one.key] = !!state.view.switches[one.key];
                }
            });
        }
        delete state.unread[state.shown];
        delete state.left[state.shown];
        list(json);
        remember(state.shown);
        render();
    }

    // The text that just came is written out word after word, as in the chat of
    // the shop; whatever was on screen before, and a conversation opened from
    // the list, shows at once.
    function begin(before, after, written) {
        var same = before && after && before.thread_id === after.thread_id;
        if (calm || !after || !(same || written)) {
            state.writing = null;
            return;
        }
        var known = same ? before.messages.length : 0;
        var last = after.messages.length - 1;
        while (last >= known && !(after.messages[last].text && (after.messages[last].role === 'assistant' || after.messages[last].role === 'tools'))) {
            last -= 1;
        }
        // Nothing new to read: what is being written goes on.
        if (last >= known) {
            state.writing = { at: last, shown: 0 };
        } else if (!same) {
            state.writing = null;
        }
    }

    // Writes the text of its message, from the word it had reached when the
    // conversation was drawn again meanwhile. What goes with the text - its
    // sources, its images, the button to copy it - comes once it is written.
    function writeOut(node, message) {
        var writing = state.writing;
        var whole = Array.prototype.slice.call(node.childNodes);
        state.stopWriting = window.somcpChatText.write(node, message.text, writing.shown, function (shown, over) {
            writing.shown = shown;
            if (over) {
                state.writing = null;
                node.innerHTML = '';
                whole.forEach(function (child) {
                    node.appendChild(child);
                });
            }
            if (writing.stay) {
                body.scrollTop = body.scrollHeight;
            }
            // Asked again before the next words: someone who scrolls up to
            // read stays where he is.
            writing.stay = body.scrollHeight - body.scrollTop - body.clientHeight < 40;
        });
    }

    // The conversation list and assistants of a reply, without touching the
    // conversation on screen.
    function list(json) {
        state.threads = json.threads || [];
        state.assistants = json.assistants || [];
        state.prompts = json.prompts || state.prompts;
        state.shops = json.shops || [];
        state.pickShop = !!json.pick_shop;
        state.memory = !!json.memory;
        state.tasksActive = Number(json.tasks_active || 0);
        drawTasksCount();
    }

    function drawTasksCount() {
        if (!tasksCount) {
            return;
        }
        tasksCount.textContent = String(state.tasksActive || 0);
        tasksCount.hidden = !state.tasksActive;
    }

    // The clock of a task, named when it is not the one of whoever reads it.
    function zoneOf(task) {
        return task.timezone && task.timezone !== window.somcpChatText.zone() ? ' (' + task.timezone + ')' : '';
    }

    // A task's schedule in words, the days in the employee's language.
    function frequencyOf(task) {
        var lang = document.documentElement.lang || undefined;
        if (task.frequency === 'hourly') {
            return text.everyHour.replace('%minute%', String(task.minute));
        }
        if (task.frequency === 'weekly') {
            var days = (task.weekdays || []).map(function (day) {
                try {
                    // 1 January 2024 was a Monday, ISO day 1.
                    return new Intl.DateTimeFormat(lang, { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, Number(day))));
                } catch (e) {
                    return String(day);
                }
            }).join(', ');
            return text.everyWeek.replace('%days%', days).replace('%time%', task.time) + zoneOf(task);
        }
        if (task.frequency === 'monthly') {
            return text.everyMonth.replace('%day%', String(task.day)).replace('%time%', task.time) + zoneOf(task);
        }
        return text.everyDay.replace('%time%', task.time) + zoneOf(task);
    }

    function dateOf(iso) {
        if (!iso) {
            return text.never;
        }
        try {
            return new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
        } catch (e) {
            return String(iso);
        }
    }

    function shopOnScreen() {
        return state.view && state.view.id_shop ? state.view.id_shop : '';
    }

    // Asks for the list, after a pause, a resume or a deletion when given.
    function loadTasks(action, data) {
        var payload = data || {};
        payload.id_shop = shopOnScreen();
        tasksRows.innerHTML = '';
        tasksRows.appendChild(el('div', 'somcp-task-loading', text.working));
        return request(action, payload).then(function (json) {
            var tasks = json.tasks || [];
            state.tasksActive = tasks.filter(function (task) {
                return task.active;
            }).length;
            drawTasksCount();
            drawTasks(tasks, !!json.failed);
        }).catch(function () {
            drawTasks([], true);
        });
    }

    function openTasks() {
        leaveThreads();
        body.hidden = true;
        tasksPane.hidden = false;
        loadTasks('tasks');
    }

    function closeTasks() {
        if (tasksPane && !tasksPane.hidden) {
            tasksPane.hidden = true;
            body.hidden = false;
        }
    }

    // Every text a task holds was written by someone: set as text, never as
    // markup.
    function drawTasks(tasks, failed) {
        tasksRows.innerHTML = '';
        if (failed) {
            tasksRows.appendChild(el('div', 'somcp-error', text.failed));
        }
        if (!tasks.length) {
            tasksRows.appendChild(el('div', 'somcp-task-none', text.noTask));
            return;
        }
        tasks.forEach(function (task) {
            var card = el('div', 'somcp-task' + (task.active ? '' : ' somcp-task-paused'));
            var top = el('div', 'somcp-task-top');
            top.appendChild(el('b', 'somcp-task-name', task.name));
            top.appendChild(el('span', 'somcp-task-mode', task.mode === 'auto' ? text.auto : text.manual));
            if (!task.active) {
                top.appendChild(el('span', 'somcp-task-mode', text.paused));
            }
            card.appendChild(top);
            card.appendChild(el('div', 'somcp-task-line', frequencyOf(task)));
            if (!task.mine && task.employee) {
                card.appendChild(el('div', 'somcp-task-line', text.runsAs.replace('%name%', task.employee.name)));
            }
            card.appendChild(el('div', 'somcp-task-line', text.nextRun.replace('%date%', task.active ? dateOf(task.next_run) : text.never)));
            var last = el('div', 'somcp-task-line', text.lastRun.replace('%date%', dateOf(task.last_run))
                + (task.last_status && text.taskStatus[task.last_status] ? ' - ' + text.taskStatus[task.last_status] : ''));
            if (task.mine && task.last_thread_id) {
                var see = el('button', 'somcp-task-link', text.openConversation);
                see.type = 'button';
                see.addEventListener('click', function () {
                    run('load', { thread_id: task.last_thread_id });
                });
                last.appendChild(document.createTextNode(' '));
                last.appendChild(see);
            }
            card.appendChild(last);
            var actions = el('div', 'somcp-task-actions');
            var pause = el('button', 'somcp-task-button', task.active ? text.pause : text.resume);
            pause.type = 'button';
            pause.addEventListener('click', function () {
                loadTasks('task_pause', { id_task: task.id_task, active: task.active ? '0' : '1' });
            });
            var remove = el('button', 'somcp-task-button somcp-task-delete', text.deleteTask);
            remove.type = 'button';
            remove.addEventListener('click', function () {
                if (window.confirm(text.deleteTaskConfirm.replace('%name%', task.name))) {
                    loadTasks('task_delete', { id_task: task.id_task });
                }
            });
            var edit = el('button', 'somcp-task-button', text.editTask);
            edit.type = 'button';
            edit.addEventListener('click', function () {
                startTaskRequest(text.editTaskRequest.replace('%name%', task.name).replace('%id%', String(task.id_task)));
            });
            actions.appendChild(pause);
            actions.appendChild(edit);
            actions.appendChild(remove);
            card.appendChild(actions);
            tasksRows.appendChild(card);
        });
    }

    // What the assistant of the conversation on screen can honour: the
    // server says for an open conversation, and the list of assistants
    // tells for one not started yet.
    function capable() {
        var view = state.view;
        if (view && view.thread_id && view.can) {
            return view.can;
        }
        var assistant = chosen().assistant || {};
        return { think: !!assistant.think, web: !!assistant.web, memory: state.memory };
    }

    // The assistant and the model the conversation on screen runs - or the
    // ones picked before it started - with the default assistant standing in
    // for none picked, or for one switched off since. picked is the model
    // asked for by hand, '' when it is the assistant's default one.
    function chosen() {
        var view = state.view;
        var open = view && view.thread_id;
        var id = open ? Number(view.id_assistant) : picker.id;
        var picked = open ? (view.model || '') : picker.model;
        var assistant = null;
        state.assistants.forEach(function (one) {
            if (one.id === id) {
                assistant = one;
            }
        });
        if (!assistant) {
            picked = '';
            state.assistants.forEach(function (one) {
                if (!assistant && one.default) {
                    assistant = one;
                }
            });
            assistant = assistant || state.assistants[0] || null;
        }
        return { id: id, picked: picked, assistant: assistant, model: picked || (assistant ? assistant.model : '') };
    }

    // What a new conversation starts with: the assistant and the model on
    // screen, as the employee last picked them.
    function choice(data) {
        var now = chosen();
        data.id_assistant = String(now.id);
        data.model = now.picked;
        return data;
    }

    function pick(assistant, model) {
        closePicker();
        var picked = model === assistant.model ? '' : model;
        if (state.view && state.view.thread_id) {
            run('assistant', threadData({ id_assistant: String(assistant.id), model: picked }));
            return;
        }
        // Not started yet: the menus follow the assistant picked.
        picker.id = assistant.id;
        picker.model = picked;
        drawSwitches();
        drawPicker();
    }

    // The menu of the assistant button, built like the + menu: the
    // assistants, each with its default model and a badge on the default
    // one; then, for the one opened, its models with a badge on its default.
    function drawPicker() {
        var now = chosen();
        pickLabel.textContent = now.assistant ? now.assistant.label + (now.model ? ' · ' + now.model : '') : text.chooseAssistant;
        pickMenu.innerHTML = '';
        var open = null;
        state.assistants.forEach(function (one) {
            if (one.id === pickOpen) {
                open = one;
            }
        });

        if (!open) {
            pickMenu.appendChild(el('div', 'somcp-addmenu-label somcp-pickmenu-head', text.assistants));
            state.assistants.forEach(function (one) {
                var current = !!now.assistant && one.id === now.assistant.id;
                var many = (one.models || []).length > 1;
                var row = el('button', 'somcp-addmenu-item somcp-pickmenu-row');
                row.type = 'button';
                row.setAttribute('role', 'menuitemradio');
                row.setAttribute('aria-checked', current ? 'true' : 'false');
                row.appendChild(current ? icon('check', 16) : el('span', 'somcp-pickmenu-space'));
                var words = el('span', 'somcp-addmenu-words');
                var name = el('span', 'somcp-pickmenu-name', one.label);
                if (one.default) {
                    name.appendChild(el('em', 'somcp-pickmenu-badge', text.defaultBadge));
                }
                words.appendChild(name);
                words.appendChild(el('small', '', current ? now.model : one.model));
                row.appendChild(words);
                if (many) {
                    row.setAttribute('aria-haspopup', 'menu');
                    row.appendChild(icon('forward', 16));
                }
                row.addEventListener('click', function (event) {
                    // Kept inside the menu: the panel folds it on any other click.
                    event.stopPropagation();
                    if (many) {
                        pickOpen = one.id;
                        drawPicker();
                        var first = pickMenu.querySelector('button');
                        if (first) {
                            first.focus();
                        }
                    } else {
                        pick(one, one.model);
                    }
                });
                pickMenu.appendChild(row);
            });
            return;
        }

        var back = el('button', 'somcp-addmenu-item somcp-pickmenu-back');
        back.type = 'button';
        back.setAttribute('aria-label', text.backToAssistants);
        back.appendChild(icon('back', 16));
        back.appendChild(el('span', '', open.label));
        back.addEventListener('click', function (event) {
            event.stopPropagation();
            pickOpen = 0;
            drawPicker();
        });
        pickMenu.appendChild(back);
        pickMenu.appendChild(el('div', 'somcp-addmenu-label', text.models));
        // The default model first if the provider no longer lists it: it
        // still runs until the settings change it.
        var models = (open.models || []).slice();
        if (open.model && models.indexOf(open.model) === -1) {
            models.unshift(open.model);
        }
        models.forEach(function (model) {
            var current = !!now.assistant && now.assistant.id === open.id && now.model === model;
            var row = el('button', 'somcp-addmenu-item somcp-pickmenu-row');
            row.type = 'button';
            row.setAttribute('role', 'menuitemradio');
            row.setAttribute('aria-checked', current ? 'true' : 'false');
            row.appendChild(current ? icon('check', 16) : el('span', 'somcp-pickmenu-space'));
            var name = el('span', 'somcp-pickmenu-name', model);
            if (model === open.model) {
                name.appendChild(el('em', 'somcp-pickmenu-badge', text.defaultBadge));
            }
            row.appendChild(name);
            row.addEventListener('click', function () {
                pick(open, model);
            });
            pickMenu.appendChild(row);
        });
        pickMenu.appendChild(el('div', 'somcp-pickmenu-note', text.modelNote));
    }

    function openPicker() {
        closeMenu();
        pickOpen = 0;
        drawPicker();
        pickMenu.hidden = false;
        pickButton.setAttribute('aria-expanded', 'true');
    }

    function closePicker() {
        if (pickMenu && !pickMenu.hidden) {
            pickMenu.hidden = true;
            pickButton.setAttribute('aria-expanded', 'false');
        }
    }

    function switchData(data) {
        SWITCHES.forEach(function (one) {
            data[one.key] = state.switches[one.key] ? '1' : '0';
        });
        return data;
    }

    // Flips a switch, and keeps it on the conversation at once when there is
    // one and nothing is on its way; otherwise it goes with the next message.
    function flip(key) {
        state.switches[key] = !state.switches[key];
        drawSwitches();
        if (state.view && state.view.thread_id && !state.busy) {
            run('switches', switchData(threadData()));
        }
    }

    // The rows of the + menu for what this assistant can do, and a pill under
    // the field for each switch set away from how a conversation starts.
    function drawSwitches() {
        if (!switchList) {
            return;
        }
        var can = capable();
        var any = false;
        switchList.innerHTML = '';
        SWITCHES.forEach(function (one) {
            var row = switchRows[one.key];
            var on = !!state.switches[one.key];
            row.hidden = !can[one.key];
            row.setAttribute('aria-checked', on ? 'true' : 'false');
            any = any || !row.hidden;
            if (!can[one.key] || on === one.start) {
                return;
            }
            var pill = el('span', 'somcp-switch-pill');
            pill.appendChild(icon(one.icon, 14));
            pill.appendChild(el('span', '', text[one.key + 'Pill']));
            var undo = iconButton('close', text.removeSwitch.replace('%name%', text[one.key + 'Pill']));
            undo.addEventListener('click', function () {
                flip(one.key);
            });
            pill.appendChild(undo);
            switchList.appendChild(pill);
        });
        switchRows.think.previousSibling.hidden = !any;
        switchList.hidden = !switchList.childNodes.length;
    }

    function shopOf(idShop) {
        for (var i = 0; i < state.shops.length; i += 1) {
            if (state.shops[i].id === Number(idShop)) {
                return state.shops[i];
            }
        }
        return null;
    }

    // The shop beside each conversation and in the header, only where there
    // is more than one to tell apart.
    function manyShops() {
        return state.shops.length > 1;
    }

    // The conversation on screen is not tied to a shop yet, and the back
    // office is on several: nothing may be sent before one is picked.
    function needsShop(view) {
        return state.pickShop && !(view && view.thread_id);
    }

    // Before another conversation is opened: the checks on the one on screen
    // stop, and if it was still being answered it is watched for its answer
    // rather than pulled back on screen when the answer lands.
    function leave() {
        state.round += 1;
        var view = state.view;
        if (view && view.thread_id && view.status === 'working') {
            state.left[view.thread_id] = true;
            state.watches = 0;
            watch();
        }
    }

    // Reads each conversation left mid-answer, without showing it, and marks
    // it in the list once it is no longer being answered.
    function watch() {
        if (state.watching || !Object.keys(state.left).length || state.watches >= MAX_WATCHES) {
            return;
        }
        state.watching = true;
        window.setTimeout(function () {
            state.watches += 1;
            Promise.all(Object.keys(state.left).map(function (threadId) {
                return request('load', { thread_id: threadId }).then(function (json) {
                    if (json.view && json.view.thread_id === threadId && json.view.status !== 'working'
                        && state.left[threadId] && threadId !== state.shown) {
                        delete state.left[threadId];
                        state.unread[threadId] = true;
                    }
                }, function () {
                    // Gone or unreachable: no longer watched.
                    delete state.left[threadId];
                });
            })).then(function () {
                state.watching = false;
                drawThreads();
                watch();
            });
        }, WATCH_DELAY);
    }

    // What follows a reply on the conversation on screen. A move running on
    // the server is waited for, a step left to take is taken - both in the
    // background: the field stays free and the page does not move.
    function next() {
        var view = state.view;
        if (!view || view.status !== 'working') {
            return;
        }
        if (view.busy) {
            if (state.waits < MAX_WAITS) {
                state.waits += 1;
                follow(view.thread_id, BUSY_DELAY);
            } else {
                halt(view.thread_id);
            }
            return;
        }
        if (state.steps < MAX_STEPS) {
            state.steps += 1;
            follow(view.thread_id, 0);
        } else {
            halt(view.thread_id);
        }
    }

    // Nothing asks for the rest of the answer any more: said under it, with
    // the way to go on, instead of a sign that turns for ever.
    function halt(threadId) {
        state.halted = threadId;
        render();
    }

    function follow(threadId, delay) {
        state.round += 1;
        var round = state.round;
        var current = function () {
            return round === state.round && threadId === state.shown && !state.busy;
        };
        window.setTimeout(function () {
            if (!current()) {
                return;
            }
            request('step', { thread_id: threadId })
                .then(function (json) {
                    if (!current()) {
                        list(json);
                        drawThreads();
                        return;
                    }
                    absorb(json);
                    next();
                })
                .catch(function () {
                    if (current()) {
                        halt(threadId);
                    }
                });
        }, delay);
    }

    // How often a conversation holds a message of the employee. Spaces count
    // for one: the browser sends its line breaks written otherwise.
    function plain(said) {
        return String(said || '').slice(0, 20000).replace(/\s+/g, ' ').trim();
    }

    function timesSaid(view, said) {
        return view ? view.messages.filter(function (message) {
            return message.role === 'user' && plain(message.text) === plain(said);
        }).length : 0;
    }

    // Whether the shop has the message. While it is being answered, the same
    // text said twice in a row shows once.
    function received(view, mine) {
        if (!view) {
            return false;
        }
        var last = view.messages[view.messages.length - 1];
        return timesSaid(view, mine.message.text) > mine.before
            || !!(view.busy && last && last.role === 'user' && plain(last.text) === plain(mine.message.text));
    }

    // Shows a message and sends it.
    function deliver(mine) {
        state.view = state.view || { thread_id: '', id_assistant: picker.id, model: picker.model, messages: [], status: 'idle', actions: [], tokens: 0, token_cap: 0, spent: 0 };
        mine.before = timesSaid(state.view, mine.message.text);
        mine.known = state.threads.map(function (thread) { return thread.thread_id; });
        // The assistant and the switches of now: the employee may have
        // changed them because of the failure.
        mine.data = switchData(choice(mine.data));
        delete mine.data.thread_id;
        if (state.view.thread_id) {
            mine.data.thread_id = state.view.thread_id;
        }
        state.view.error = '';
        state.view.unanswered = false;
        state.view.messages.push(mine.message);
        return run('send', mine.data, mine);
    }

    // The conversation with the message in it, when the shop had it although
    // its reply never came back, or null. Sending it again would have the
    // assistant do the same work twice.
    function lookFor(mine) {
        var threadId = mine.data.thread_id || '';
        return request('load', threadId ? { thread_id: threadId } : {}).then(function (json) {
            var ours = json.view && (threadId ? json.view.thread_id === threadId : mine.known.indexOf(json.view.thread_id) === -1);
            return ours && received(json.view, mine) ? json : null;
        });
    }

    // A message the shop does not have stays where it was written, with a way
    // to send it again.
    function stick(mine, threadId, unsure) {
        if (state.view) {
            state.view.messages = state.view.messages.filter(function (message) { return message !== mine.message; });
        }
        mine.thread = threadId;
        mine.unsure = unsure;
        mine.at = state.view && state.view.thread_id === threadId ? state.view.messages.length : Infinity;
        state.stuck.push(mine);
    }

    function unstick(mine) {
        state.stuck = state.stuck.filter(function (other) { return other !== mine; });
    }

    // Sent again. When the shop could not be asked whether it has the
    // message, it is asked first.
    function resend(mine) {
        if (sendButton.disabled) {
            return;
        }
        if (!mine.unsure) {
            unstick(mine);
            deliver(mine);
            return;
        }
        state.ticket += 1;
        var ticket = state.ticket;
        state.busy = true;
        render();
        lookFor(mine).then(function (json) {
            if (ticket !== state.ticket) {
                return;
            }
            state.busy = false;
            unstick(mine);
            if (json) {
                arrive(json);
            } else {
                deliver(mine);
            }
        }).catch(function () {
            if (ticket === state.ticket) {
                state.busy = false;
                render();
            }
        });
    }

    function arrive(json) {
        absorb(json, true);
        state.steps = 0;
        state.waits = 0;
        next();
    }

    function run(action, data, mine) {
        // Any move on a conversation brings it back on screen in place of the
        // list of tasks.
        closeTasks();
        // Opening, starting or deleting a conversation is never held up by a
        // reply still on its way: that reply goes on on the server, and when
        // it comes back it no longer replaces the conversation on screen.
        var navigating = action === 'load' || action === 'new' || action === 'delete';
        if (state.busy && !navigating) {
            return Promise.resolve();
        }
        if (navigating) {
            leave();
            if (action === 'load') {
                state.shown = data.thread_id || '';
            }
        }
        state.ticket += 1;
        var ticket = state.ticket;
        state.busy = true;
        state.halted = '';
        render();

        return request(action, data)
            .then(function (json) {
                // Refused, or the assistant failed before the shop kept it.
                var refused = mine && json.view && json.view.error && !received(json.view, mine);
                if (ticket !== state.ticket) {
                    if (refused) {
                        stick(mine, json.view.thread_id, false);
                    }
                    list(json);
                    drawThreads();
                    return null;
                }
                state.busy = false;
                absorb(json, action === 'send');
                if (refused) {
                    stick(mine, json.view.thread_id, false);
                    render();
                }
                state.steps = 0;
                state.waits = 0;
                next();
                return null;
            })
            .catch(function () {
                if (mine) {
                    return lookFor(mine).catch(function () {
                        return undefined;
                    }).then(function (json) {
                        var here = ticket === state.ticket;
                        if (!json) {
                            stick(mine, mine.data.thread_id || '', json === undefined);
                        }
                        if (here) {
                            state.busy = false;
                            if (json) {
                                arrive(json);
                            } else {
                                render();
                            }
                        }
                        return null;
                    });
                }
                if (ticket !== state.ticket) {
                    return null;
                }
                state.busy = false;
                render(text.failed);
                return null;
            });
    }

    function threadData(extra) {
        var data = extra || {};
        if (state.view) {
            data.thread_id = state.view.thread_id;
        }
        return data;
    }

    function drawMessage(message) {
        // The oldest messages, summarized to keep the cost down: a quiet note
        // that unfolds to the summary, not a message of the employee.
        if (message.role === 'summary') {
            var note = el('details', 'somcp-summary');
            note.appendChild(el('summary', '', text.summarized));
            var gist = el('div', 'somcp-summary-text');
            gist.innerHTML = markdown(message.text || '');
            note.appendChild(gist);
            return note;
        }
        // The pages a web search of the chat read, under its step.
        if (message.role === 'sources') {
            return drawSources(message.sources || []);
        }
        if (message.role === 'tools') {
            var wrap = document.createDocumentFragment();
            if (message.reasoning) {
                wrap.appendChild(drawReasoning(message.reasoning));
            }
            if (message.text) {
                var said = el('div', 'somcp-msg somcp-msg-assistant');
                said.innerHTML = markdown(message.text);
                wrap.appendChild(said);
            }
            (message.tools || []).forEach(function (tool) {
                var label = tool.title;
                if (tool.approval === 'approved') {
                    label += ' · ' + text.approved;
                } else if (tool.approval === 'rejected') {
                    label += ' · ' + text.refused;
                }
                // A change still waiting for the employee is not done yet: it
                // shows a clock, not the check of a finished step.
                var step = tool.approval === 'rejected' ? 'refused' : (tool.approval === 'pending' ? 'pending' : 'done');
                var chip = el('div', 'somcp-tool somcp-tool-' + step);
                chip.appendChild(icon({ refused: 'close', pending: 'clock', done: 'check' }[step], 14));
                chip.appendChild(el('span', '', label));
                wrap.appendChild(chip);
            });
            return wrap;
        }

        var node = el('div', 'somcp-msg ' + (message.role === 'user' ? 'somcp-msg-user' : 'somcp-msg-assistant'));
        node.innerHTML = markdown(message.text || '');
        if (message.sources && message.sources.length) {
            node.appendChild(drawSources(message.sources));
        }
        (message.images || []).forEach(function (image) {
            node.appendChild(drawImage(image));
        });
        (message.files || []).forEach(function (name) {
            node.appendChild(drawFile(name));
        });
        if (message.reasoning) {
            var both = document.createDocumentFragment();
            both.appendChild(drawReasoning(message.reasoning));
            both.appendChild(node);
            addCopy(node, message);
            return both;
        }
        addCopy(node, message);
        return node;
    }

    // What the model thought before answering, folded: it is there to be
    // checked, not read every time.
    function drawReasoning(reasoning) {
        var fold = el('details', 'somcp-reasoning');
        var head = el('summary');
        head.appendChild(icon('bulb', 16));
        head.appendChild(el('span', '', text.thought));
        fold.appendChild(head);
        var said = el('div', 'somcp-reasoning-text');
        said.innerHTML = markdown(reasoning);
        fold.appendChild(said);
        return fold;
    }

    // The web pages an answer rests on, as links built from attributes, never
    // from HTML: their titles come from whoever runs those sites.
    function drawSources(sources) {
        var row = el('div', 'somcp-sources');
        row.appendChild(el('span', 'somcp-sources-label', text.sources));
        sources.forEach(function (source) {
            if (!/^https?:\/\//i.test(source.url)) {
                return;
            }
            var link = el('a', 'somcp-source');
            link.href = source.url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer nofollow';
            link.title = source.url;
            link.appendChild(icon('globe', 12));
            link.appendChild(el('span', '', source.title || source.url));
            row.appendChild(link);
        });
        return row;
    }

    function addCopy(node, message) {
        if (message.role === 'assistant' && message.text && navigator.clipboard) {
            var copy = iconButton('copy', text.copy, 'somcp-copy');
            copy.addEventListener('click', function () {
                navigator.clipboard.writeText(message.text).then(function () {
                    copy.title = text.copied;
                    copy.setAttribute('aria-label', text.copied);
                    copy.classList.add('somcp-copied');
                }, function () {
                    // Refused by the browser: nothing copied, nothing claimed.
                });
            });
            node.appendChild(copy);
        }
    }

    // A file drawn by its name, with the clip: what the chat shows for a file
    // that is not a photo, and for a photo whose link has expired.
    function drawFile(name) {
        var file = el('div', 'somcp-msg-file');
        file.appendChild(icon('clip', 14));
        file.appendChild(el('span', '', name));
        return file;
    }

    // A photo: one a provider generated, inline bytes or a signed link of the
    // shop, or one the employee attached, a signed link of the shop or, just
    // after sending, the file chosen in this browser. Anything else is not
    // drawn: the address is set as an attribute, never written into HTML.
    function drawImage(image) {
        var src = String(image.src || '');
        var inline = /^data:image\/(png|jpeg|webp|gif);base64,[A-Za-z0-9+\/=]+$/.test(src) || /^blob:/.test(src);
        if (!inline && !/^https?:\/\//.test(src)) {
            return document.createDocumentFragment();
        }
        var picture = el('img', 'somcp-msg-image');
        picture.src = src;
        picture.alt = image.name || '';
        picture.loading = 'lazy';
        var shown = picture;
        if (!inline) {
            shown = el('a');
            shown.href = src;
            shown.target = '_blank';
            shown.rel = 'noopener noreferrer';
            shown.appendChild(picture);
        }
        // A link outlives nothing: an expired one gives the name back rather
        // than a broken picture.
        picture.addEventListener('error', function () {
            if (shown.parentNode) {
                shown.parentNode.replaceChild(drawFile(image.name || ''), shown);
            }
        });
        return shown;
    }

    // A field name of a tool, as a label: id_order_state reads "Order state (ID)".
    function fieldLabel(key) {
        var label = String(key).replace(/^id_(.+)$/, '$1 (ID)').replace(/_/g, ' ');
        return label.charAt(0).toUpperCase() + label.slice(1);
    }

    // A value given to a tool, in words: yes or no, a list, one line per
    // language for a translated text, and the rest as compact data.
    function fieldValue(value) {
        var out;
        if (value === null || value === undefined) {
            out = '';
        } else if (typeof value === 'boolean') {
            out = value ? text.yes : text.no;
        } else if (typeof value !== 'object') {
            out = String(value);
        } else if (Array.isArray(value) && value.every(function (item) { return item === null || typeof item !== 'object'; })) {
            out = value.join(', ');
        } else if (!Array.isArray(value) && Object.keys(value).length && Object.keys(value).every(function (key) {
            return /^[a-z]{2}(-[A-Za-z]{2})?$/.test(key) && (value[key] === null || typeof value[key] !== 'object');
        })) {
            out = Object.keys(value).map(function (key) {
                return key + ' : ' + value[key];
            }).join('\n');
        } else {
            out = JSON.stringify(value);
        }
        return out.length > 400 ? out.slice(0, 400) + '...' : out;
    }

    // The card of a scheduled task: what will run, when and with whose
    // rights for a new one, the value before and after of each field that
    // changes for a change, and Manual or Auto for both. Everything the model
    // wrote is set as text.
    function drawTaskCard(action, modes) {
        var task = action.task;
        var fields = el('dl', 'somcp-approval-task');
        var row = function (label, value) {
            fields.appendChild(el('dt', '', label));
            fields.appendChild(el('dd', '', value));
        };
        if (task.kind === 'create') {
            row(text.taskName, task.task.name);
            row(text.taskInstruction, task.task.instruction);
            row(text.taskFrequency, frequencyOf(task.task));
            row(text.taskRunsAs, task.runs_as);
            var box = el('div');
            box.appendChild(fields);
            // Manual until the employee picks Auto: a task never makes its
            // changes alone unless someone chose it here.
            box.appendChild(drawTaskModes(action, modes, 'manual'));
            return box;
        }
        var changed = task.changed || [];
        var schedule = ['frequency', 'minute', 'time', 'weekdays', 'day', 'timezone'].some(function (field) {
            return changed.indexOf(field) !== -1;
        });
        var table = el('table', 'somcp-approval-compare');
        var headRow = el('tr');
        headRow.appendChild(el('th', '', ''));
        headRow.appendChild(el('th', '', text.before));
        headRow.appendChild(el('th', '', text.after));
        table.appendChild(headRow);
        var line = function (label, before, after) {
            var tr = el('tr');
            tr.appendChild(el('th', '', label));
            tr.appendChild(el('td', '', before));
            tr.appendChild(el('td', '', after));
            table.appendChild(tr);
        };
        if (changed.indexOf('name') !== -1) {
            line(text.taskName, task.before.name, task.after.name);
        }
        if (changed.indexOf('instruction') !== -1) {
            line(text.taskInstruction, task.before.instruction, task.after.instruction);
        }
        if (schedule) {
            line(text.taskFrequency, frequencyOf(task.before), frequencyOf(task.after));
        }
        var box2 = el('div');
        box2.appendChild(el('div', 'somcp-approval-task-name', task.before.name));
        box2.appendChild(changed.length ? table : el('div', '', text.noChange));
        // The mode the task has now, so approving a change of its schedule
        // never switches it by surprise; picking the other one switches it.
        box2.appendChild(drawTaskModes(action, modes, task.mode === 'auto' ? 'auto' : 'manual'));
        return box2;
    }

    // Manual or Auto for one call, preselected on current; the pick travels
    // with the approval, by call.
    function drawTaskModes(action, modes, current) {
        var wrap = el('div', 'somcp-task-modes');
        wrap.appendChild(el('span', 'somcp-task-modes-label', text.taskMode));
        modes[action.id] = current;
        ['manual', 'auto'].forEach(function (mode) {
            var label = el('label', 'somcp-task-mode-pick');
            var radio = el('input');
            radio.type = 'radio';
            radio.name = 'somcp-mode-' + action.id;
            radio.value = mode;
            radio.checked = mode === current;
            radio.addEventListener('change', function () {
                if (radio.checked) {
                    modes[action.id] = mode;
                }
            });
            label.appendChild(radio);
            label.appendChild(document.createTextNode(' ' + (mode === 'auto' ? text.auto : text.manual)));
            wrap.appendChild(label);
        });
        wrap.appendChild(el('div', 'somcp-task-modes-hint', text.taskModeHint));
        return wrap;
    }

    function drawApproval(actions) {
        var card = el('section', 'somcp-approval');
        var head = el('div', 'somcp-approval-head');
        head.appendChild(icon('warn'));
        head.appendChild(el('b', '', text.approvalTitle));
        head.appendChild(el('span', '', actions.length === 1 ? text.oneChange : text.changes.replace('%count%', actions.length)));
        card.appendChild(head);

        var content = el('div', 'somcp-approval-body');
        var raw = {};
        // Manual or Auto, by call: picked here by the employee for a new task
        // or a change of one.
        var modes = {};
        actions.forEach(function (action) {
            var block = el('div', 'somcp-approval-action');
            block.appendChild(el('div', 'somcp-approval-title', action.title));
            var inputs = action.inputs || {};
            raw[action.title] = inputs;
            var keys = Object.keys(inputs);
            if (action.task) {
                block.appendChild(drawTaskCard(action, modes));
            } else if (keys.length) {
                var fields = el('dl');
                keys.forEach(function (key) {
                    fields.appendChild(el('dt', '', fieldLabel(key)));
                    fields.appendChild(el('dd', '', fieldValue(inputs[key])));
                });
                block.appendChild(fields);
            }
            content.appendChild(block);
        });
        // The exact call stays one click away, for whoever wants to check
        // what the labels above stand for.
        // One scheduled task alone names its buttons after what they do.
        var kind = actions.length === 1 && actions[0].task ? actions[0].task.kind : '';
        var details = el('details', 'somcp-approval-raw');
        details.appendChild(el('summary', '', kind ? text.seeContent : text.technical));
        details.appendChild(el('pre', '', JSON.stringify(raw, null, 2)));
        content.appendChild(details);
        card.appendChild(content);

        var decide = function (verdict) {
            var decisions = {};
            actions.forEach(function (action) {
                decisions[action.id] = verdict;
            });
            run('decide', threadData({ decisions: JSON.stringify(decisions), modes: JSON.stringify(modes) }));
        };
        var foot = el('div', 'somcp-approval-foot');
        var refuse = el('button', 'somcp-refuse', kind ? text.cancel : text.refuse);
        refuse.type = 'button';
        refuse.disabled = state.busy;
        refuse.addEventListener('click', function () {
            decide('reject');
        });
        var approve = el('button', 'somcp-approve', kind === 'create' ? text.create : (kind === 'update' ? text.update : text.approve));
        approve.type = 'button';
        approve.disabled = state.busy;
        approve.addEventListener('click', function () {
            decide('approve');
        });
        foot.appendChild(refuse);
        foot.appendChild(approve);
        card.appendChild(foot);

        return card;
    }

    function render(error) {
        if (!panel) {
            return;
        }
        var view = state.view;
        var halted = !!(view && view.thread_id && view.thread_id === state.halted);
        var working = state.busy || (view && view.status === 'working');
        var problem = error || (view && view.error);

        // Drawn again only when something changed: the background checks
        // bring the same conversation back every two seconds, and redrawing it
        // each time made the page jump. Someone reading higher up stays there.
        var drawn = JSON.stringify([view, working, problem, state.busy, state.prompts, state.shops, state.pickShop, halted,
            state.stuck.map(function (mine) { return [mine.thread, mine.at, mine.message.text]; })]);
        if (drawn !== state.drawn) {
            state.drawn = drawn;
            drawBody(view, working && !halted, problem);
        }

        var waiting = view && view.status === 'approval';
        // The field stays free while an answer is coming, so the next message
        // can be written meanwhile; only sending it waits.
        var unpicked = needsShop(view);
        input.disabled = waiting || unpicked;
        input.placeholder = waiting ? text.waiting : (unpicked ? text.pickShop : text.placeholder);
        sendButton.disabled = working || waiting || unpicked;
        addButton.disabled = waiting || unpicked;
        drawShopBadge(view);
        drawPending();
        drawPrompts();
        drawSwitches();

        // The picker and the list are rebuilt only when they changed too: a
        // menu rebuilt under the pointer closes, and a click on a row being
        // replaced is lost.
        var choices = JSON.stringify([state.assistants, view ? view.id_assistant : 0, view ? view.model : '', picker]);
        if (choices === state.choices) {
            drawThreads();
            drawSpent(view);
            return;
        }
        state.choices = choices;
        drawPicker();

        drawThreads();
        drawSpent(view);
    }

    function drawSpent(view) {
        if (view) {
            // Tokens are exact and carry the cap; the cost is an estimate from
            // public prices, given beside them in the list of conversations.
            var used = view.token_cap > 0
                ? text.tokensOf.replace('%tokens%', count(view.tokens)).replace('%cap%', count(view.token_cap))
                : text.tokens.replace('%tokens%', count(view.tokens));
            foot.lastChild.textContent = used;
            spendText.textContent = used + ' (' + text.estimate.replace('%cost%', money(view.spent)) + ')';
            spendBar.parentNode.hidden = !(view.token_cap > 0);
            spendBar.style.width = view.token_cap > 0 ? Math.min(100, Math.round(view.tokens / view.token_cap * 100)) + '%' : '0';
        }
    }

    // The prompts offered first: those of the page the employee has open,
    // then those of another page, then those tied to none, each group in the
    // order the server listed them.
    function suggestions() {
        return state.prompts.map(function (prompt, index) {
            var rank = prompt.controller === config.page ? 0 : (prompt.controller ? 1 : 2);
            return { prompt: prompt, rank: rank, index: index };
        }).sort(function (a, b) {
            return a.rank - b.rank || a.index - b.index;
        }).slice(0, MAX_SUGGESTIONS).map(function (entry) {
            return entry.prompt;
        });
    }

    // The word shown while the assistant works. It changes every few seconds,
    // so a long step reads as work going on rather than a frozen line.
    function verb() {
        var verbs = text.verbs && text.verbs.length ? text.verbs : [text.working];
        return verbs[state.verb % verbs.length];
    }

    function initials(name) {
        return String(name || '').split(/\s+/).filter(Boolean).slice(0, 2).map(function (word) {
            return word.charAt(0).toUpperCase();
        }).join('') || '#';
    }

    // A new conversation on a back office set to several shops starts by
    // picking its shop: it then acts on that shop and no other.
    function drawShopPicker() {
        var wrap = el('div', 'somcp-welcome');
        wrap.appendChild(el('h2', '', text.chooseShop));
        wrap.appendChild(el('p', '', text.chooseShopHint));
        var grid = el('div', 'somcp-shops');
        state.shops.forEach(function (shop) {
            var card = el('button', 'somcp-shop');
            card.type = 'button';
            card.disabled = state.busy;
            var mark = el('span', 'somcp-shop-mark');
            if (shop.logo) {
                var logo = el('img');
                logo.src = shop.logo;
                logo.alt = '';
                mark.appendChild(logo);
            } else {
                mark.textContent = initials(shop.name);
                mark.classList.add('somcp-shop-initials');
            }
            card.appendChild(mark);
            card.appendChild(el('b', '', shop.name));
            card.appendChild(el('small', '', '#' + shop.id + (shop.domain ? ' · ' + shop.domain : '')));
            card.addEventListener('click', function () {
                run('new', choice({ id_shop: shop.id }));
            });
            grid.appendChild(card);
        });
        wrap.appendChild(grid);
        return wrap;
    }

    function drawShopBadge(view) {
        var shop = manyShops() && view && view.thread_id ? shopOf(view.id_shop) : null;
        shopBadge.hidden = !shop;
        if (shop) {
            shopBadge.lastChild.textContent = shop.name;
            shopBadge.title = text.conversationFor.replace('%shop%', shop.name);
        }
    }

    function drawWelcome(threadId) {
        var welcome = el('div', 'somcp-welcome');
        var spark = el('div', 'somcp-welcome-mark');
        spark.appendChild(icon('spark', 32));
        welcome.appendChild(spark);
        welcome.appendChild(el('h2', '', opening(threadId)));
        welcome.appendChild(el('p', '', text.subtitle));
        var picks = suggestions();
        if (picks.length) {
            welcome.appendChild(el('div', 'somcp-welcome-label', text.toStart));
            picks.forEach(function (prompt) {
                var pick = el('button', 'somcp-suggestion');
                pick.type = 'button';
                pick.disabled = state.busy;
                pick.appendChild(icon(prompt.icon));
                var words = el('span', 'somcp-suggestion-text');
                words.appendChild(el('b', '', prompt.title));
                words.appendChild(el('small', '', prompt.description));
                pick.appendChild(words);
                pick.addEventListener('click', function () {
                    submit(prompt);
                });
                welcome.appendChild(pick);
            });
        }
        return welcome;
    }

    // The opening line of an empty conversation, drawn once per conversation
    // so it does not change each time the chat redraws it.
    function opening(threadId) {
        // The single line of earlier versions, if the page comes from one: an
        // empty bubble is worse than the old wording.
        var lines = text.hellos || (text.hello ? [text.hello] : []);
        if (!(threadId in state.openings)) {
            state.openings[threadId] = lines.length ? lines[Math.floor(Math.random() * lines.length)] : '';
        }
        return state.openings[threadId];
    }

    function drawBody(view, working, problem) {
        var bottom = body.scrollHeight - body.scrollTop - body.clientHeight < 40;
        var top = body.scrollTop;
        var writing = null;
        var said = null;
        if (state.stopWriting) {
            state.stopWriting();
            state.stopWriting = null;
        }
        body.innerHTML = '';
        var here = view ? view.thread_id : '';
        var stuck = state.stuck.filter(function (mine) { return mine.thread === here; });
        if (needsShop(view)) {
            body.appendChild(drawShopPicker());
        } else if ((!view || !view.messages.length) && !stuck.length) {
            body.appendChild(drawWelcome(view ? view.thread_id : ''));
        }
        if (view) {
            view.messages.forEach(function (message, at) {
                stuck.filter(function (mine) { return mine.at === at; }).forEach(function (mine) {
                    body.appendChild(drawStuck(mine));
                });
                var drawn = drawMessage(message);
                if (state.writing && state.writing.at === at) {
                    writing = drawn.classList ? drawn : drawn.querySelector('.somcp-msg-assistant');
                    said = message;
                }
                body.appendChild(drawn);
            });
            if (view.status === 'approval' && view.actions.length) {
                body.appendChild(drawApproval(view.actions));
            }
        }
        if (!working && (state.halted === here && here || view && view.unanswered)) {
            body.appendChild(drawRetry(text.unanswered, function () {
                if (!state.busy) {
                    run(state.halted === here ? 'load' : 'again', { thread_id: here });
                }
            }));
        }
        var count = view ? view.messages.length : 0;
        stuck.filter(function (mine) { return mine.at >= count; }).forEach(function (mine) {
            body.appendChild(drawStuck(mine));
        });
        if (working) {
            var typing = el('div', 'somcp-typing');
            typing.appendChild(el('span', 'somcp-dots'));
            typing.appendChild(el('span', 'somcp-verb', verb()));
            var shop = manyShops() && view ? shopOf(view.id_shop) : null;
            if (shop) {
                typing.appendChild(el('span', '', '· ' + shop.name));
            }
            body.appendChild(typing);
        }
        if (problem) {
            body.appendChild(el('div', 'somcp-error', problem));
        }
        body.scrollTop = bottom ? body.scrollHeight : top;
        if (writing) {
            state.writing.stay = bottom;
            writeOut(writing, said);
        }
    }

    function drawRetry(why, again) {
        var line = el('div', 'somcp-retry');
        line.appendChild(el('span', '', why));
        var button = el('button', 'somcp-again', text.retry);
        button.type = 'button';
        button.addEventListener('click', again);
        line.appendChild(button);
        return line;
    }

    function drawStuck(mine) {
        var both = document.createDocumentFragment();
        var node = drawMessage(mine.message);
        node.classList.add('somcp-msg-stuck');
        both.appendChild(node);
        var line = drawRetry(text.unsent, function () {
            resend(mine);
        });
        line.classList.add('somcp-retry-unsent');
        // To write it otherwise: a file refused is refused each time.
        var edit = el('button', 'somcp-again', text.editTask);
        edit.type = 'button';
        edit.addEventListener('click', function () {
            unstick(mine);
            input.value = mine.data.text + (input.value ? '\n' + input.value : '');
            pending = mine.data.files.concat(pending);
            grow();
            render();
            input.focus();
        });
        line.appendChild(edit);
        both.appendChild(line);
        return both;
    }

    // Today, yesterday or earlier, from the date the server keeps: its own
    // clock and the browser's agree on the day for everyone but those working
    // across midnight from another time zone.
    function dayOf(date) {
        var day = String(date || '').slice(0, 10);
        var now = new Date();
        var iso = function (moment) {
            return moment.getFullYear() + '-' + ('0' + (moment.getMonth() + 1)).slice(-2) + '-' + ('0' + moment.getDate()).slice(-2);
        };
        if (day === iso(now)) {
            return text.today;
        }
        now.setDate(now.getDate() - 1);
        return day === iso(now) ? text.yesterday : text.earlier;
    }

    // The conversations, in a bar sliding in from the left of the chat: the
    // new one and the search on top, then each conversation under its day,
    // with its own bin.
    function drawThreads() {
        var view = state.view;
        var drawn = JSON.stringify([state.threads, view ? view.thread_id : '', state.unread, state.query, state.shops]);
        if (drawn === state.listed) {
            return;
        }
        state.listed = drawn;
        // The list is folded most of the time: its button carries the mark too.
        panel.classList.toggle('somcp-has-unread', Object.keys(state.unread).length > 0);
        threadRows.innerHTML = '';
        var query = state.query.trim().toLowerCase();
        var shown = state.threads.filter(function (thread) {
            return !query || String(thread.title || '').toLowerCase().indexOf(query) !== -1;
        });
        if (!shown.length && query) {
            threadRows.appendChild(el('div', 'somcp-thread-none', text.noThread));
        }
        var group = '';
        shown.forEach(function (thread) {
            var day = dayOf(thread.date);
            if (day !== group) {
                group = day;
                threadRows.appendChild(el('div', 'somcp-chat-threads-title', day));
            }
            var row = el('div', 'somcp-thread'
                + (view && view.thread_id === thread.thread_id ? ' somcp-current' : '')
                + (state.unread[thread.thread_id] ? ' somcp-unread' : ''));
            var open = el('button', 'somcp-thread-open', thread.title || thread.date);
            open.type = 'button';
            open.title = thread.title || thread.date;
            open.addEventListener('click', function () {
                leaveThreads();
                run('load', { thread_id: thread.thread_id });
            });
            var shop = manyShops() ? shopOf(thread.id_shop) : null;
            var badge = null;
            if (shop) {
                badge = el('span', 'somcp-thread-shop', '#' + shop.id);
                badge.title = text.conversationFor.replace('%shop%', shop.name);
                badge.setAttribute('aria-label', badge.title);
            }
            var remove = iconButton('trash', text.deleteThread, 'somcp-thread-delete');
            remove.addEventListener('click', function () {
                if (window.confirm(text.deleteThread + ' ?')) {
                    run('delete', { thread_id: thread.thread_id });
                }
            });
            row.appendChild(open);
            if (badge) {
                row.appendChild(badge);
            }
            row.appendChild(remove);
            threadRows.appendChild(row);
        });
    }

    // Every prompt the employee may start, in the menu of the + button.
    function drawPrompts() {
        var drawn = JSON.stringify(state.prompts);
        if (drawn === state.prompted) {
            return;
        }
        state.prompted = drawn;
        promptList.innerHTML = '';
        state.prompts.forEach(function (prompt) {
            var item = el('button', 'somcp-addmenu-prompt');
            item.type = 'button';
            item.setAttribute('role', 'menuitem');
            item.title = prompt.description;
            item.appendChild(icon(prompt.icon, 16));
            item.appendChild(el('span', '', prompt.title));
            item.addEventListener('click', function () {
                closeMenu();
                submit(prompt);
            });
            promptList.appendChild(item);
        });
        promptList.previousSibling.hidden = !state.prompts.length;
    }

    function openMenu() {
        closePicker();
        addMenu.hidden = false;
        addButton.setAttribute('aria-expanded', 'true');
    }

    function closeMenu() {
        if (addMenu && !addMenu.hidden) {
            addMenu.hidden = true;
            addButton.setAttribute('aria-expanded', 'false');
        }
    }

    function openThreads() {
        panel.classList.add('somcp-threads-open');
    }

    function closeThreads() {
        panel.classList.remove('somcp-threads-open');
    }

    // Enlarged on a screen wide enough, the list of conversations is a column
    // beside the chat rather than a bar over it, so picking a conversation
    // leaves it open. The width matches the media query of assistant.css.
    function docked() {
        return panel.classList.contains('somcp-chat-wide')
            && !!window.matchMedia && window.matchMedia('(min-width: 1192px)').matches;
    }

    // Starts a new conversation, as the button of the list of conversations
    // does; the promise settles once it is on screen.
    function newConversation() {
        leaveThreads();
        // On several shops, the conversation is created once its shop is
        // picked on the cards; until then nothing is asked of the server.
        if (state.pickShop) {
            leave();
            state.view = null;
            state.shown = '';
            state.switchesOf = '';
            state.switches = startSwitches();
            remember('');
            render();
            return Promise.resolve();
        }
        return run('new', choice({}));
    }

    // A task is created or changed by asking the model, whose call waits on
    // its card for the approval like any other: the buttons of the list only
    // start that request in a new conversation, and the employee says what
    // to do and sends it himself.
    function startTaskRequest(request) {
        closeTasks();
        newConversation().then(function () {
            input.value = request + ' ';
            grow();
            if (!input.disabled) {
                input.focus();
                input.setSelectionRange(input.value.length, input.value.length);
            }
        });
    }

    function leaveThreads() {
        if (!docked()) {
            closeThreads();
        }
    }

    function build() {
        panel = el('div');
        panel.id = 'somcp-chat';
        panel.hidden = true;
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', text.title);

        var head = el('div', 'somcp-chat-head');
        var menu = iconButton('list', text.threads, 'somcp-chat-menu');
        menu.addEventListener('click', function () {
            if (panel.classList.contains('somcp-threads-open')) {
                closeThreads();
            } else {
                openThreads();
            }
        });
        var who = el('div', 'somcp-chat-who');
        var mark = el('span', 'somcp-chat-mark');
        mark.appendChild(icon('spark'));
        who.appendChild(mark);
        who.appendChild(el('b', '', text.title));
        shopBadge = el('span', 'somcp-chat-shop');
        shopBadge.hidden = true;
        shopBadge.appendChild(icon('shop', 14));
        shopBadge.appendChild(el('span', '', ''));
        who.appendChild(shopBadge);
        var widen = iconButton('expand', text.enlarge, 'somcp-widen');
        var setWide = function (wide) {
            panel.classList.toggle('somcp-chat-wide', wide);
            // Enlarged, the conversations open beside the chat; back to the
            // usual size, they go back to a bar opened on demand.
            if (docked()) {
                openThreads();
            } else {
                closeThreads();
            }
            widen.innerHTML = '';
            widen.appendChild(icon(wide ? 'shrink' : 'expand'));
            widen.title = wide ? text.reduce : text.enlarge;
            widen.setAttribute('aria-label', widen.title);
        };
        widen.addEventListener('click', function () {
            var wide = !panel.classList.contains('somcp-chat-wide');
            setWide(wide);
            try {
                window.localStorage.setItem('somcp.assistant.wide', wide ? '1' : '');
            } catch (e) {
                // Not remembered; the next page opens it at its usual size.
            }
        });
        var settings = iconButton('gear', text.settings);
        settings.addEventListener('click', function () {
            if (config.settingsUrl) {
                window.open(config.settingsUrl, '_blank', 'noopener');
            }
        });
        var close = iconButton('close', text.close);
        close.addEventListener('click', toggle);
        head.appendChild(menu);
        head.appendChild(who);
        head.appendChild(settings);
        head.appendChild(widen);
        head.appendChild(close);
        try {
            if (window.localStorage.getItem('somcp.assistant.wide') === '1') {
                setWide(true);
            }
        } catch (e) {
            // Storage refused: the usual size.
        }

        // The conversations: the new one and the search are built once, so
        // the search keeps its focus while the rows under it are redrawn.
        threadList = el('div', 'somcp-chat-threads');
        var fresh = el('button', 'somcp-chat-newthread');
        fresh.type = 'button';
        fresh.appendChild(icon('plus', 16));
        fresh.appendChild(el('span', '', text.newThread));
        fresh.addEventListener('click', newConversation);
        var tasksEntry = el('button', 'somcp-chat-tasks-entry');
        tasksEntry.type = 'button';
        tasksEntry.appendChild(icon('clock', 16));
        tasksEntry.appendChild(el('span', '', text.tasks));
        tasksCount = el('span', 'somcp-tasks-count', '');
        tasksCount.hidden = true;
        tasksEntry.appendChild(tasksCount);
        tasksEntry.addEventListener('click', openTasks);
        tasksPane = el('div', 'somcp-chat-tasks');
        tasksPane.hidden = true;
        var tasksHead = el('div', 'somcp-tasks-head');
        tasksHead.appendChild(el('b', '', text.tasks));
        var tasksNew = el('button', 'somcp-task-button somcp-task-new', text.newTask);
        tasksNew.type = 'button';
        tasksNew.addEventListener('click', function () {
            startTaskRequest(text.newTaskRequest);
        });
        tasksHead.appendChild(tasksNew);
        var tasksClose = iconButton('close', text.close, 'somcp-tasks-close');
        tasksClose.addEventListener('click', closeTasks);
        tasksHead.appendChild(tasksClose);
        tasksRows = el('div', 'somcp-tasks-rows');
        tasksPane.appendChild(tasksHead);
        tasksPane.appendChild(tasksRows);
        var search = el('input', 'somcp-thread-search');
        search.type = 'search';
        search.placeholder = text.search;
        search.setAttribute('aria-label', text.search);
        search.addEventListener('input', function () {
            state.query = search.value;
            drawThreads();
        });
        threadRows = el('div', 'somcp-thread-rows');
        var spend = el('div', 'somcp-spend');
        spendText = el('div', 'somcp-spend-text');
        var track = el('div', 'somcp-spend-track');
        spendBar = el('div', 'somcp-spend-bar');
        track.appendChild(spendBar);
        var credit = el('div', 'somcp-credit', text.poweredBy + ' ');
        var link = el('a', '', 'Neuron AI');
        link.href = config.neuron;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        credit.appendChild(link);
        spend.appendChild(spendText);
        spend.appendChild(track);
        spend.appendChild(credit);
        threadList.appendChild(fresh);
        threadList.appendChild(tasksEntry);
        threadList.appendChild(search);
        threadList.appendChild(threadRows);
        threadList.appendChild(spend);
        var shade = el('div', 'somcp-chat-shade');
        shade.addEventListener('click', closeThreads);

        body = el('div', 'somcp-chat-body');

        fileList = el('div', 'somcp-chat-files');
        promptForm = el('div', 'somcp-prompt-form');
        promptForm.hidden = true;
        fileInput = el('input');
        fileInput.type = 'file';
        fileInput.multiple = true;
        fileInput.accept = 'image/jpeg,image/png,image/gif,image/webp,application/pdf,.txt,.csv,.json,.xml';
        fileInput.hidden = true;
        fileInput.addEventListener('change', function () {
            Array.prototype.forEach.call(fileInput.files, function (file) {
                if (pending.length < config.maxFiles) {
                    pending.push(file);
                }
            });
            fileInput.value = '';
            drawPending();
        });

        // One rounded box holding the field, the files waiting and a row of
        // actions under them, the way the chat apps people know lay it out.
        var form = el('form', 'somcp-composer');
        input = el('textarea');
        input.rows = 1;
        input.placeholder = text.placeholder;
        input.setAttribute('aria-label', text.placeholder);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                submit();
            }
        });
        input.addEventListener('input', grow);

        // The + opens a menu: files from the computer, or a prompt started
        // from its title.
        addMenu = el('div', 'somcp-addmenu');
        addMenu.hidden = true;
        addMenu.setAttribute('role', 'menu');
        var files = el('button', 'somcp-addmenu-item');
        files.type = 'button';
        files.setAttribute('role', 'menuitem');
        files.title = text.attach;
        files.appendChild(icon('clip'));
        files.appendChild(el('span', '', text.addFiles));
        files.appendChild(el('small', '', text.filesHint));
        files.addEventListener('click', function () {
            closeMenu();
            fileInput.click();
        });
        var promptsLabel = el('div', 'somcp-addmenu-label', text.prompts);
        promptList = el('div', 'somcp-addmenu-prompts');
        addMenu.appendChild(files);
        // The switches come before the prompts: the prompt list scrolls, and
        // a switch below it would be out of sight.
        addMenu.appendChild(el('div', 'somcp-addmenu-rule'));
        SWITCHES.forEach(function (one) {
            var row = el('button', 'somcp-addmenu-item somcp-addmenu-switch');
            row.type = 'button';
            row.setAttribute('role', 'menuitemcheckbox');
            row.appendChild(icon(one.icon));
            var words = el('span', 'somcp-addmenu-words');
            words.appendChild(el('span', '', text[one.key]));
            words.appendChild(el('small', '', text[one.key + 'Hint']));
            row.appendChild(words);
            row.appendChild(el('span', 'somcp-toggle'));
            row.addEventListener('click', function () {
                flip(one.key);
            });
            switchRows[one.key] = row;
            addMenu.appendChild(row);
        });
        addMenu.appendChild(promptsLabel);
        addMenu.appendChild(promptList);

        var actions = el('div', 'somcp-composer-actions');
        addButton = iconButton('plus', text.add, 'somcp-attach');
        addButton.setAttribute('aria-haspopup', 'menu');
        addButton.setAttribute('aria-expanded', 'false');
        addButton.addEventListener('click', function () {
            if (addMenu.hidden) {
                openMenu();
            } else {
                closeMenu();
            }
        });
        pickButton = el('button', 'somcp-picker');
        pickButton.type = 'button';
        pickButton.title = text.chooseAssistant;
        pickButton.setAttribute('aria-haspopup', 'menu');
        pickButton.setAttribute('aria-expanded', 'false');
        pickLabel = el('span', 'somcp-picker-label', text.chooseAssistant);
        pickButton.appendChild(pickLabel);
        pickButton.appendChild(icon('chevron', 14));
        pickButton.addEventListener('click', function () {
            if (pickMenu.hidden) {
                openPicker();
            } else {
                closePicker();
            }
        });
        pickMenu = el('div', 'somcp-addmenu somcp-pickmenu');
        pickMenu.setAttribute('role', 'menu');
        pickMenu.setAttribute('aria-label', text.chooseAssistant);
        pickMenu.hidden = true;
        sendButton = el('button', 'somcp-send');
        sendButton.type = 'submit';
        sendButton.title = text.send;
        sendButton.setAttribute('aria-label', text.send);
        sendButton.appendChild(icon('up'));
        actions.appendChild(addButton);
        actions.appendChild(pickButton);
        actions.appendChild(el('span', 'somcp-composer-gap'));
        actions.appendChild(fileInput);
        // The microphone, beside the send button as in the chat of the shop,
        // where the browser can write what is said: elsewhere no button, a
        // microphone that does nothing is worse than none. The hearing is
        // views/js/chat-text.js, the same for both chats.
        if (typeof window.somcpChatText.canDictate === 'function' && window.somcpChatText.canDictate()) {
            micButton = iconButton('mic', text.dictate, 'somcp-mic');
            hearing = window.somcpChatText.dictation(input, micButton, { start: text.dictate, stop: text.dictateStop }, grow);
            actions.appendChild(micButton);
        }
        actions.appendChild(sendButton);
        switchList = el('div', 'somcp-chat-switches');
        switchList.hidden = true;
        form.appendChild(addMenu);
        form.appendChild(pickMenu);
        form.appendChild(promptForm);
        form.appendChild(fileList);
        form.appendChild(input);
        form.appendChild(switchList);
        form.appendChild(actions);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            submit();
        });

        foot = el('div', 'somcp-chat-foot');
        foot.appendChild(el('span', '', text.mistakes));
        foot.appendChild(el('span', '', ''));

        // A click anywhere else in the chat, or Escape, folds the menu.
        panel.addEventListener('click', function (event) {
            if (!addMenu.hidden && !addMenu.contains(event.target) && !addButton.contains(event.target)) {
                closeMenu();
            }
            if (!pickMenu.hidden && !pickMenu.contains(event.target) && !pickButton.contains(event.target)) {
                closePicker();
            }
        });
        panel.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !addMenu.hidden) {
                closeMenu();
                addButton.focus();
            }
            if (event.key === 'Escape' && !pickMenu.hidden) {
                closePicker();
                pickButton.focus();
            }
        });

        window.setInterval(function () {
            var shown = body.querySelector('.somcp-verb');
            if (shown) {
                state.verb += 1;
                shown.textContent = verb();
            }
        }, 2500);

        panel.appendChild(head);
        panel.appendChild(shade);
        panel.appendChild(threadList);
        panel.appendChild(body);
        panel.appendChild(tasksPane);
        panel.appendChild(form);
        panel.appendChild(foot);
        document.body.appendChild(panel);
    }

    // The field grows with what is typed, up to a few lines, then scrolls.
    function grow() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 200) + 'px';
    }

    // The files chosen for the next message, each with a cross to take it
    // back before sending.
    function drawPending() {
        if (!fileList) {
            return;
        }
        fileList.innerHTML = '';
        pending.forEach(function (file, index) {
            var chip = el('span', 'somcp-file-chip');
            chip.appendChild(icon('clip', 14));
            chip.appendChild(el('span', '', file.name));
            var remove = iconButton('close', text.removeFile);
            remove.addEventListener('click', function () {
                pending.splice(index, 1);
                drawPending();
            });
            chip.appendChild(remove);
            fileList.appendChild(chip);
        });
        fileList.hidden = pending.length === 0;
    }

    // A prompt with fields opens them above the message instead of leaving at
    // once: the employee fills them in and sends, and the values reach the
    // guide as they do from any other assistant.
    function choosePrompt(prompt) {
        filling = { prompt: prompt, inputs: {} };
        promptForm.innerHTML = '';
        var head = el('div', 'somcp-prompt-form-head');
        head.appendChild(icon(prompt.icon, 16));
        head.appendChild(el('b', '', prompt.title));
        var drop = iconButton('close', text.dropPrompt);
        drop.addEventListener('click', function () {
            dropPrompt();
            input.focus();
        });
        head.appendChild(drop);
        promptForm.appendChild(head);
        var first = null;
        prompt.arguments.forEach(function (argument, index) {
            var field = el('input');
            field.type = 'text';
            field.id = 'somcp-prompt-field-' + index;
            field.required = !!argument.required;
            field.maxLength = 2000;
            var label = el('label', '', argument.description || argument.name);
            label.htmlFor = field.id;
            if (!argument.required) {
                label.appendChild(el('small', '', ' ' + text.optional));
            }
            promptForm.appendChild(label);
            promptForm.appendChild(field);
            filling.inputs[argument.name] = field;
            first = first || field;
        });
        promptForm.hidden = false;
        if (first) {
            first.focus();
        }
    }

    function dropPrompt() {
        filling = null;
        promptForm.innerHTML = '';
        promptForm.hidden = true;
    }

    // Sends what is in the field, with the files waiting. Given a prompt, its
    // guide goes with the message, and its title stands for an empty field.
    function submit(prompt) {
        if (prompt && prompt.arguments && prompt.arguments.length) {
            choosePrompt(prompt);
            return;
        }
        var values = null;
        if (!prompt && filling) {
            var missing = null;
            values = {};
            Object.keys(filling.inputs).forEach(function (name) {
                var field = filling.inputs[name];
                values[name] = field.value.trim();
                if (field.required && !values[name] && !missing) {
                    missing = field;
                }
            });
            // Enter in the message does not go through the form's own check.
            if (missing) {
                missing.reportValidity();
                return;
            }
            prompt = filling.prompt;
        }
        var message = input.value.trim();
        if (prompt) {
            message = message || prompt.title;
        }
        if ((!message && !pending.length) || sendButton.disabled) {
            return;
        }
        var tooBig = pending.filter(function (file) {
            return file.size > config.maxFileBytes;
        });
        if (tooBig.length) {
            render(text.fileTooBig + ' ' + tooBig[0].name);
            return;
        }
        var files = pending;
        pending = [];
        // A message that left is no longer listened to: what comes after
        // would be written into an empty field.
        if (hearing) {
            hearing.stop();
        }
        input.value = '';
        grow();
        // A photo shows at once from the file chosen, before the shop answers
        // with its own link; anything else by its name.
        var isPhoto = function (file) {
            return /^image\/(png|jpeg|webp|gif)$/.test(file.type) && typeof URL !== 'undefined' && URL.createObjectURL;
        };
        var shown = {
            role: 'user',
            text: message,
            files: files.filter(function (file) { return !isPhoto(file); }).map(function (file) { return file.name; }),
            images: files.filter(isPhoto).map(function (file) { return { name: file.name, src: URL.createObjectURL(file) }; })
        };
        var data = { text: message, files: files };
        if (prompt) {
            data.prompt = prompt.name;
        }
        if (values) {
            data.prompt_args = JSON.stringify(values);
            dropPrompt();
        }
        deliver({ data: data, message: shown });
    }

    var loaded = false;

    // Whether the chat was open, kept per browser tab: going to another page
    // of the back office opens it again there, and a new tab starts closed.
    function rememberOpen(open) {
        try {
            window.sessionStorage.setItem('somcp.assistant.open', open ? '1' : '');
        } catch (e) {
            // Not remembered: the chat starts closed on the next page.
        }
    }

    function wasOpen() {
        try {
            return window.sessionStorage.getItem('somcp.assistant.open') === '1';
        } catch (e) {
            return false;
        }
    }

    function toggle(event, restoring) {
        if (!panel) {
            build();
        }
        panel.hidden = !panel.hidden;
        rememberOpen(!panel.hidden);
        // Every way of opening or closing the chat passes here, so the button
        // shows its state - and says it to screen readers - from this line only.
        var button = document.getElementById('somcp-chat-button');
        if (button) {
            button.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
        }
        if (!panel.hidden) {
            if (!loaded) {
                loaded = true;
                var last = remembered();
                run('load', last ? { thread_id: last } : {}).then(function () {
                    // A remembered conversation that was deleted elsewhere: start
                    // from the latest one instead of an error.
                    if (!state.view && last) {
                        remember('');
                        run('load', {});
                    }
                });
            }
            // Reopened by itself on a new page: the employee may be about to
            // type in that page, so the focus is not taken from it.
            if (!restoring) {
                input.focus();
            }
        }
    }

    // The spark of the chat's title, as the icon of the button that opens it.
    // Its two stars leave blank room in their 24 by 24 box, more on the left,
    // which pushed the word off the middle of the button: the box is cut to
    // the drawing, stroke included, so the padding and the gap of the button
    // are the only room around it.
    function buttonIcon() {
        var svg = icon('spark', 18);
        svg.setAttribute('viewBox', '3.95 2.1 19.4 19.4');
        return svg;
    }

    // The chat opens over the page. Any other control of the header - the
    // account, the notifications, the quick access, the search, the menu -
    // asks for that room: a click on it closes the chat first. Listened to
    // before the control itself, which may stop the click there.
    function giveWayToHeader(event) {
        var target = event.target;
        if (!panel || panel.hidden || !(target instanceof Element)
            || target.closest('#somcp-chat-button, #somcp-chat')
            || !target.closest('#header_infos')) {
            return;
        }
        toggle();
    }

    // The button is printed by the server through the displayBackOfficeTop
    // hook, at the end of the header bar. It is moved right after "View my
    // shop", or after the shop list that replaces it on a multistore shop.
    // When a page shows neither, it goes just before the notification bell,
    // which is where they would have been; with no bell either, it stays
    // where the hook put it. A page that prints no header gets a floating
    // button.
    function placeButton() {
        var button = document.getElementById('somcp-chat-button');
        if (button) {
            var holder = document.getElementById('somcp-chat-component');
            // The legacy pages hold the link or the list in #header-list, the
            // Symfony pages in .shop-list - wrapped in #header-shop-list-container
            // on some of them, directly in the header on others.
            var after = document.querySelector('#header-shop-list-container, #header-list');
            if (!after) {
                var list = document.querySelector('#header_shopname, #shop-list');
                after = list ? (list.closest('.shop-list') || list) : null;
            }
            var before = after ? null : document.querySelector('#header-notifications-container, #notification');
            if (before && before.id === 'notification') {
                before = before.closest('.header-list') || before;
            }
            if (holder && after && after.parentNode && !after.contains(holder)) {
                after.parentNode.insertBefore(holder, after.nextSibling);
            } else if (holder && before && before.parentNode) {
                before.parentNode.insertBefore(holder, before);
            }
            var holderIcon = button.querySelector('.somcp-chat-icon');
            if (holderIcon && !holderIcon.firstChild) {
                holderIcon.appendChild(buttonIcon());
            }
            button.setAttribute('aria-expanded', 'false');
            button.addEventListener('click', function (event) {
                event.preventDefault();
                toggle();
            });
            if (wasOpen()) {
                toggle(null, true);
            }
            return;
        }

        button = el('button', 'somcp-floating');
        button.id = 'somcp-chat-button';
        button.type = 'button';
        button.title = text.open;
        button.setAttribute('aria-label', text.open);
        button.setAttribute('aria-expanded', 'false');
        button.appendChild(buttonIcon());
        button.addEventListener('click', toggle);
        document.body.appendChild(button);
        if (wasOpen()) {
            toggle(null, true);
        }
    }

    document.addEventListener('click', giveWayToHeader, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', placeButton);
    } else {
        placeButton();
    }
}());

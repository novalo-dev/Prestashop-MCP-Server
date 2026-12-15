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
 * The chat bubble of the storefront. Plain JavaScript and no library, so it
 * reads the same on Classic and Hummingbird. It talks to the address of
 * controllers/front/chatbot.php only, and asks for nothing before the
 * customer opens it: the conversation, and the cookie of a visitor, start
 * with that first opening.
 */
(function () {
  'use strict';

  var config = window.somcpChatbot;
  if (!config || !config.endpoint || !document.body) {
    return;
  }
  var text = config.text || {};
  // The robot check widget the module already ships for its sign-in page,
  // loaded only when a new conversation needs it.
  var altchaUrl = typeof config.widget === 'string' ? config.widget : '';
  // How often the panel asks for new messages while it is open.
  var POLL_MS = 10000;

  var opened = false;
  var started = false;
  var lastId = 0;
  var pollTimer = null;
  var busy = false;

  function make(tag, className, content) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (content) {
      // Never as HTML: what a customer or the model wrote is only text.
      node.textContent = content;
    }
    return node;
  }

  var root = make('div', 'somcp-chatbot');
  var toggle = make('button', 'somcp-chatbot-toggle');
  toggle.type = 'button';
  toggle.setAttribute('aria-label', text.open || '');
  toggle.setAttribute('aria-expanded', 'false');
  toggle.appendChild(make('span', 'somcp-chatbot-icon'));

  var panel = make('div', 'somcp-chatbot-panel');
  panel.setAttribute('role', 'dialog');
  panel.hidden = true;

  var head = make('div', 'somcp-chatbot-head');
  var titles = make('div', 'somcp-chatbot-titles');
  var name = make('div', 'somcp-chatbot-name');
  var subtitle = make('div', 'somcp-chatbot-subtitle', text.subtitle || '');
  var privacy = make('a', 'somcp-chatbot-privacy', text.privacy || '');
  privacy.hidden = true;
  privacy.target = '_blank';
  privacy.rel = 'noopener';
  titles.appendChild(name);
  titles.appendChild(subtitle);
  titles.appendChild(privacy);
  var close = make('button', 'somcp-chatbot-close', '×');
  close.type = 'button';
  close.setAttribute('aria-label', text.close || '');
  head.appendChild(titles);
  head.appendChild(close);

  var list = make('div', 'somcp-chatbot-messages');
  list.setAttribute('aria-live', 'polite');
  var problem = make('div', 'somcp-chatbot-problem', text.error || '');
  problem.hidden = true;

  var form = make('form', 'somcp-chatbot-form');
  var field = make('textarea', 'somcp-chatbot-field');
  field.rows = 2;
  field.maxLength = 2000;
  field.placeholder = text.placeholder || '';
  field.setAttribute('aria-label', text.placeholder || '');
  var send = make('button', 'somcp-chatbot-send', text.send || '');
  send.type = 'submit';
  form.appendChild(field);
  form.appendChild(send);

  panel.appendChild(head);
  panel.appendChild(list);
  panel.appendChild(problem);
  panel.appendChild(form);
  root.appendChild(panel);
  root.appendChild(toggle);
  document.body.appendChild(root);

  // The one answer the customer sees to anything that went wrong.
  function fail() {
    problem.textContent = text.error || '';
    problem.hidden = false;
    busy = false;
    send.disabled = false;
  }

  // A monthly cap of the shop reached: nothing failed, the chat only stops
  // answering for now and sends to the contact page.
  function limited() {
    problem.textContent = text.limit || '';
    if (typeof config.contact === 'string' && /^https?:\/\//.test(config.contact)) {
      problem.appendChild(document.createTextNode(' '));
      var link = make('a', 'somcp-chatbot-contact', text.contact || '');
      link.href = config.contact;
      problem.appendChild(link);
    }
    problem.hidden = false;
  }

  function call(method, params) {
    var body = new URLSearchParams(params).toString();
    var url = config.endpoint + (method === 'GET' ? (config.endpoint.indexOf('?') === -1 ? '?' : '&') + body : '');
    var init = { method: method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (method === 'POST') {
      init.headers['Content-Type'] = 'application/x-www-form-urlencoded';
      init.body = body;
    }
    return fetch(url, init).then(function (response) {
      return response.json().catch(function () {
        return { error: 'failed' };
      }).then(function (data) {
        return { status: response.status, data: data || { error: 'failed' } };
      });
    });
  }

  function show(message) {
    if (!message || typeof message.content !== 'string') {
      return;
    }
    var id = parseInt(message.id_message, 10) || 0;
    if (id > 0 && id <= lastId) {
      return;
    }
    if (id > lastId) {
      lastId = id;
    }
    var mine = message.role === 'customer';
    var team = message.role === 'merchant';
    var bubble = make('div', 'somcp-chatbot-message ' + (mine ? 'is-customer' : 'is-other') + (team ? ' is-merchant' : ''), team ? '' : message.content);
    if (team) {
      // Said above the text, so the customer tells the team from the chatbot.
      bubble.appendChild(make('div', 'somcp-chatbot-team', text.team || ''));
      bubble.appendChild(document.createTextNode(message.content));
    }
    list.appendChild(bubble);
    list.scrollTop = list.scrollHeight;
  }

  function opening(data) {
    started = true;
    problem.hidden = true;
    name.textContent = typeof data.name === 'string' ? data.name : '';
    if (typeof data.privacy_url === 'string' && /^https?:\/\//.test(data.privacy_url)) {
      privacy.href = data.privacy_url;
      privacy.hidden = false;
    }
    (data.messages || []).forEach(show);
    schedule();
  }

  // The robot check, solved in the browser by the widget, without a click:
  // only a new conversation needs it.
  function solve() {
    return new Promise(function (resolve, reject) {
      if (!altchaUrl) {
        reject(new Error('no widget'));
        return;
      }
      var widget = document.createElement('altcha-widget');
      widget.setAttribute('challenge', config.endpoint + (config.endpoint.indexOf('?') === -1 ? '?' : '&') + 'action=challenge');
      widget.setAttribute('auto', 'onload');
      widget.setAttribute('name', 'altcha');
      var holder = make('div', 'somcp-chatbot-check');
      holder.setAttribute('aria-hidden', 'true');
      holder.appendChild(widget);
      root.appendChild(holder);
      widget.addEventListener('statechange', function (event) {
        var detail = event.detail || {};
        if (detail.state === 'verified' && detail.payload) {
          holder.remove();
          resolve(String(detail.payload));
        } else if (detail.state === 'error' || detail.state === 'expired') {
          holder.remove();
          reject(new Error(String(detail.state)));
        }
      });
      if (!window.customElements || window.customElements.get('altcha-widget')) {
        return;
      }
      var loader = document.createElement('script');
      loader.type = 'module';
      loader.src = altchaUrl;
      loader.onerror = function () {
        holder.remove();
        reject(new Error('widget'));
      };
      document.head.appendChild(loader);
    });
  }

  // An existing conversation, of the signed-in customer or of the cookie of
  // a visitor, opens without a check; a new one is refused until it is solved.
  function start() {
    busy = true;
    call('POST', { action: 'open' }).then(function (answer) {
      if (answer.status === 403) {
        return solve().then(function (payload) {
          return call('POST', { action: 'open', altcha: payload });
        });
      }
      return answer;
    }).then(function (answer) {
      busy = false;
      if (answer.status !== 200 || answer.data.error) {
        fail();
        return;
      }
      opening(answer.data);
    }).catch(fail);
  }

  function poll() {
    pollTimer = null;
    if (!opened || !started) {
      return;
    }
    call('POST', { action: 'poll', after: String(lastId) }).then(function (answer) {
      if (answer.status !== 200 || answer.data.error) {
        fail();
      } else {
        problem.hidden = true;
        (answer.data.messages || []).forEach(show);
      }
      schedule();
    }).catch(function () {
      fail();
      schedule();
    });
  }

  function schedule() {
    if (opened && started && pollTimer === null) {
      pollTimer = window.setTimeout(poll, POLL_MS);
    }
  }

  function setOpen(open) {
    opened = open;
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    root.classList.toggle('is-open', open);
    if (!open) {
      if (pollTimer !== null) {
        window.clearTimeout(pollTimer);
        pollTimer = null;
      }
      return;
    }
    field.focus();
    if (!started) {
      if (!busy) {
        start();
      }
    } else {
      poll();
    }
  }

  toggle.addEventListener('click', function () {
    setOpen(!opened);
  });
  close.addEventListener('click', function () {
    setOpen(false);
    toggle.focus();
  });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var message = field.value.trim();
    if (message === '' || !started || busy) {
      return;
    }
    busy = true;
    send.disabled = true;
    call('POST', { action: 'send', text: message }).then(function (answer) {
      busy = false;
      send.disabled = false;
      // The message is kept even when no answer comes: it is shown either way.
      if (answer.status !== 200 || !answer.data.message) {
        fail();
        return;
      }
      problem.hidden = true;
      field.value = '';
      show(answer.data.message);
      if (answer.data.answer) {
        show(answer.data.answer);
      } else if (answer.data.error === 'limit') {
        limited();
      } else {
        fail();
      }
    }).catch(fail);
  });
  field.addEventListener('keydown', function (event) {
    // Enter sends, Shift+Enter starts a new line, as in most chats.
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        send.click();
      }
    }
  });
})();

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
 * The chat of the storefront. Plain JavaScript and no library, so it reads
 * the same on Classic and Hummingbird. It talks to the address of
 * controllers/front/chatbot.php only, and asks for nothing before the
 * customer opens it: the conversation, and the cookie of a visitor, start
 * with that first opening.
 *
 * It behaves as the built-in assistant of the back office does: a welcome
 * with questions to start from, the message shown the moment it is sent, a
 * sign that an answer is being written, answers read as Markdown by the same
 * file (chat-text.js), a field that grows with what is typed, and the chat
 * found open again on the next page. How it looks is the merchant's: one of
 * three models, his colour, his side of the screen, his icon.
 */
(function () {
  'use strict';

  var config = window.somcpChatbot;
  // The preview of the page Chatbot draws this same chat with no shop behind
  // it: nothing is called, a made-up answer comes back, nothing is kept.
  var preview = !!config && config.preview === true;
  if (!config || (!config.endpoint && !preview) || !document.body) {
    return;
  }
  var text = config.text || {};
  var design = config.design || {};
  var welcome = config.welcome || {};
  // The robot check widget the module already ships for its sign-in page,
  // loaded only when a new conversation needs it.
  var altchaUrl = typeof config.widget === 'string' ? config.widget : '';
  // How often the panel asks for new messages while it is open.
  var POLL_MS = 10000;
  // Closed, it still looks for an answer of the team, far less often.
  var POLL_CLOSED_MS = 45000;
  // How long a visitor is left alone before the button says a word.
  var TEASER_MS = 6000;
  var MODELS = ['window', 'tab', 'pill'];
  // The model of a chat nobody chose a model for: the same as SomcpChatbot::MODEL_DEFAULT.
  var model = MODELS.indexOf(design.model) === -1 ? 'pill' : design.model;

  var opened = false;
  var started = false;
  var lastId = 0;
  var pollTimer = null;
  var busy = false;
  var unread = 0;
  // The conversation open or being opened, asked once and waited for by
  // whoever needs it, and the message shown before it left.
  var ready = null;
  var readyQuiet = false;
  var pending = null;
  // What that message says, and the shop's own copy of it when the chat
  // learnt of it before the answer came back (see show()).
  var pendingText = '';
  var arrived = null;
  var restoring = false;
  // The request of a signed-in customer the bubble shows, sent with every
  // call so the shop answers for that one, and what tells an answer asked
  // for the request before from one of this request.
  var request = 0;
  // Whether he may start another request beside the one open.
  var many = false;
  var turn = 0;
  var calm = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  function make(tag, className, content) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (content) {
      // Never as HTML: what a customer or the merchant wrote is only text.
      node.textContent = content;
    }
    return node;
  }

  // The few drawings of the chat, as paths: no file to load, no font.
  var PATHS = {
    chat: ['M21 11.5a8.4 8.4 0 0 1-8.5 8.3 8.9 8.9 0 0 1-3.7-.8L3 21l1.7-4.6A8.1 8.1 0 0 1 3.5 11.5 8.4 8.4 0 0 1 12 3.2a8.4 8.4 0 0 1 9 8.3z'],
    spark: ['M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z', 'M18.5 15l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z'],
    send: ['M12 19V5', 'M5.5 11.5L12 5l6.5 6.5'],
    close: ['M6 6l12 12', 'M18 6L6 18'],
    arrow: ['M9 6l6 6-6 6'],
    back: ['M15 6l-6 6 6 6'],
    user: ['M12 12.2a4.1 4.1 0 1 0 0-8.2 4.1 4.1 0 0 0 0 8.2z', 'M4.6 20a7.4 7.4 0 0 1 14.8 0'],
    // A person of the team: a headset, so an answer of the team is never
    // taken for the customer's own figure beside it.
    agent: ['M5.5 13v-1.5a6.5 6.5 0 0 1 13 0V13', 'M4.6 12.6h2.2v4.2H4.6z', 'M17.2 12.6h2.2v4.2h-2.2z', 'M18.3 16.8v.6a2.4 2.4 0 0 1-2.4 2.4h-2.4'],
    list: ['M8.5 6.5h11', 'M8.5 12h11', 'M8.5 17.5h11', 'M4.5 6.5h.01', 'M4.5 12h.01', 'M4.5 17.5h.01'],
    plus: ['M12 5.5v13', 'M5.5 12h13'],
    // The buttons of a card that has too many for their words.
    order: ['M6.2 8.5h11.6l.9 11.5H5.3z', 'M9 11V7a3 3 0 0 1 6 0v4'],
    add: ['M3 4.5h2.4l2.2 10.6h9.6l2-7.6h-5', 'M9.3 19.6h.01', 'M16 19.6h.01', 'M10.6 5v5', 'M8.1 7.5h5'],
    view: ['M2.8 12S6.2 5.8 12 5.8 21.2 12 21.2 12 17.8 18.2 12 18.2 2.8 12 2.8 12z', 'M12 14.7a2.7 2.7 0 1 0 0-5.4 2.7 2.7 0 0 0 0 5.4z'],
    ask: ['M12 20.5a8.5 8.5 0 1 0-7.6-4.7L3.5 20.5l4.7-.9a8.4 8.4 0 0 0 3.8.9z', 'M9.8 9.6a2.3 2.3 0 1 1 3.2 2.2c-.7.3-1 .7-1 1.4', 'M12 16h.01'],
    alert: ['M6.5 16.5V11a5.5 5.5 0 0 1 11 0v5.5l1.5 1.5H5z', 'M10.3 20.5a2 2 0 0 0 3.4 0'],
    done: ['M5.5 12.5l4.2 4.2L18.5 8'],
    mic: ['M12 3.5a3 3 0 0 0-3 3v5a3 3 0 0 0 6 0v-5a3 3 0 0 0-3-3z', 'M6 11.5a6 6 0 0 0 12 0', 'M12 17.5v3']
  };

  function icon(name, size) {
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', String(size || 20));
    svg.setAttribute('height', String(size || 20));
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.9');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', 'somcp-chatbot-svg');
    (PATHS[name] || []).forEach(function (d) {
      var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', d);
      svg.appendChild(path);
    });
    return svg;
  }

  // The face of the chat: the picture the merchant gave, or the drawing.
  function face(className, size, drawing) {
    var holder = make('span', className);
    // His picture, else the face the module ships; the drawing only when
    // neither loads.
    var own = typeof design.icon === 'string' && /^https?:\/\//.test(design.icon);
    var source = own ? design.icon : (typeof design.face === 'string' ? design.face : '');
    if (source !== '') {
      // His own picture fills the round, as a portrait does. A face of the
      // module is a drawing or a logo: shown whole, never cut to the round,
      // and a logo with room around it (views/img/assistant-*.svg).
      var picture = make('img', 'somcp-chatbot-picture' + (own ? ' is-photo' : (/\/assistant-[a-z]+\.svg/.test(source) ? ' is-logo' : '')));
      picture.src = source;
      picture.alt = '';
      // A picture that no longer loads gives its place back to the drawing.
      picture.addEventListener('error', function () {
        holder.textContent = '';
        holder.classList.remove('has-picture');
        if (holder.parentNode) {
          holder.parentNode.classList.remove('has-face');
        }
        holder.appendChild(icon(drawing, size));
      });
      holder.classList.add('has-picture');
      holder.appendChild(picture);
    } else {
      holder.appendChild(icon(drawing, size));
    }
    return holder;
  }

  // White or dark words on the merchant's colour, whichever reads.
  function inkOn(colour) {
    var hex = /^#([0-9a-f]{6})$/i.exec(colour || '');
    if (!hex) {
      return '#ffffff';
    }
    var value = parseInt(hex[1], 16);
    var channels = [(value >> 16) & 255, (value >> 8) & 255, value & 255].map(function (channel) {
      var part = channel / 255;
      return part <= 0.03928 ? part / 12.92 : Math.pow((part + 0.055) / 1.055, 2.4);
    });
    var luminance = 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
    return luminance > 0.45 ? '#111827' : '#ffffff';
  }

  // How bright a colour is, from 0 for black to 1 for white.
  function brightness(red, green, blue) {
    var parts = [red, green, blue].map(function (channel) {
      var part = channel / 255;
      return part <= 0.03928 ? part / 12.92 : Math.pow((part + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * parts[0] + 0.7152 * parts[1] + 0.0722 * parts[2];
  }

  // The merchant's colour as words on the white of the chat: itself when it
  // reads there, otherwise darkened step by step until it does. A white or a
  // pale yellow chat showed no price, no link and no button to add a product.
  // words: empty when the colour needs no help. edge: whether what is filled
  // with the colour needs a line to be told from the white around it.
  function onWhite(colour) {
    var hex = /^#([0-9a-f]{6})$/i.exec(colour || '');
    if (!hex) {
      return { words: '', edge: false };
    }
    var value = parseInt(hex[1], 16);
    var mix = [(value >> 16) & 255, (value >> 8) & 255, value & 255];
    var dark = [15, 23, 42];
    var against = function (channels) {
      return 1.05 / (brightness(channels[0], channels[1], channels[2]) + 0.05);
    };
    // Left alone from 3 to 1 against white, what large words and the parts
    // of a control ask; one that fails is taken to 4.5, what any words ask.
    var edge = against(mix) < 1.6;
    if (against(mix) >= 3) {
      return { words: '', edge: false };
    }
    for (var step = 1; step <= 12 && against(mix) < 4.5; step++) {
      mix = mix.map(function (channel, at) {
        return Math.round(channel + (dark[at] - channel) * 0.2);
      });
    }
    return {
      words: '#' + mix.map(function (channel) {
        return ('0' + channel.toString(16)).slice(-2);
      }).join(''),
      edge: edge
    };
  }

  function remember(key, value) {
    try {
      window.sessionStorage.setItem('somcp.chatbot.' + key, value);
    } catch (e) {
      // A browser that keeps nothing only forgets the chat was open.
    }
  }

  function remembered(key) {
    try {
      return window.sessionStorage.getItem('somcp.chatbot.' + key) || '';
    } catch (e) {
      return '';
    }
  }

  var root = make('div', 'somcp-chatbot is-' + model + (design.side === 'left' ? ' is-left' : ''));
  if (/^#[0-9a-f]{6}$/i.test(design.colour || '')) {
    root.style.setProperty('--somcp-chatbot-accent', design.colour);
    root.style.setProperty('--somcp-chatbot-on-accent', inkOn(design.colour));
    var paper = onWhite(design.colour);
    if (paper.words) {
      root.style.setProperty('--somcp-chatbot-accent-text', paper.words);
    }
    if (paper.edge) {
      root.style.setProperty('--somcp-chatbot-accent-edge', '#cfd5df');
    }
  }
  // The pixels the merchant adds to where the model sits.
  ['lift', 'inset'].forEach(function (offset) {
    var pixels = parseInt(design[offset], 10) || 0;
    if (pixels > 0 && pixels <= 300) {
      root.style.setProperty('--somcp-chatbot-' + offset, pixels + 'px');
    }
  });

  var toggle = make('button', 'somcp-chatbot-toggle');
  toggle.type = 'button';
  toggle.setAttribute('aria-label', text.open || '');
  toggle.setAttribute('aria-expanded', 'false');
  var front = face('somcp-chatbot-icon', 26, 'chat');
  toggle.appendChild(front);
  // A picture is the button by itself: no disc of colour behind it.
  toggle.classList.toggle('has-face', front.classList.contains('has-picture'));
  // Open, the same button closes: it says so.
  var shut = make('span', 'somcp-chatbot-shut');
  shut.appendChild(icon('close', 22));
  toggle.appendChild(shut);
  var label = typeof design.label === 'string' ? design.label : '';
  if ((model === 'pill' || model === 'tab') && label !== '') {
    toggle.appendChild(make('span', 'somcp-chatbot-label', label));
  }
  if (model === 'tab') {
    // The tab stays where it is when the chat unfolds beside it: an arrow
    // says which way it goes, where the other models show a cross.
    var fold = make('span', 'somcp-chatbot-fold');
    fold.appendChild(icon('arrow', 20));
    toggle.appendChild(fold);
  }

  // What came while the chat was closed, counted on the button.
  var badge = make('span', 'somcp-chatbot-badge');
  badge.hidden = true;
  toggle.appendChild(badge);

  // A word beside the button for a visitor who has not opened the chat:
  // once a visit, and gone for good when he closes it.
  var teaser = make('div', 'somcp-chatbot-teaser');
  teaser.hidden = true;
  var teaserOpen = make('button', 'somcp-chatbot-teaser-text', welcome.title || '');
  teaserOpen.type = 'button';
  var teaserClose = make('button', 'somcp-chatbot-teaser-close');
  teaserClose.type = 'button';
  teaserClose.setAttribute('aria-label', text.close || '');
  teaserClose.appendChild(icon('close', 12));
  teaser.appendChild(teaserOpen);
  teaser.appendChild(teaserClose);

  var panel = make('div', 'somcp-chatbot-panel');
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-label', text.open || '');
  panel.hidden = true;

  var head = make('div', 'somcp-chatbot-head');
  var avatar = face('somcp-chatbot-avatar', 20, 'spark');
  // Always there to answer: said by a dot, as chats do.
  avatar.appendChild(make('span', 'somcp-chatbot-status'));
  head.appendChild(avatar);
  var titles = make('div', 'somcp-chatbot-titles');
  var name = make('div', 'somcp-chatbot-name', typeof config.name === 'string' ? config.name : '');
  var subtitle = make('div', 'somcp-chatbot-subtitle', text.subtitle || '');
  titles.appendChild(name);
  titles.appendChild(subtitle);
  var close = make('button', 'somcp-chatbot-close');
  close.type = 'button';
  close.setAttribute('aria-label', text.close || '');
  close.appendChild(icon('close', 18));
  head.appendChild(titles);
  head.appendChild(close);

  var list = make('div', 'somcp-chatbot-messages');
  list.setAttribute('aria-live', 'polite');
  var problem = make('div', 'somcp-chatbot-problem', text.error || '');
  problem.hidden = true;

  // His requests, and a new one: for a visitor too, once he has written
  // something. A line of its own, as one of the models has no head on a
  // wide screen.
  var bar = make('div', 'somcp-chatbot-bar');
  bar.hidden = true;
  var mineButton = make('button', 'somcp-chatbot-bar-button');
  mineButton.type = 'button';
  var mineIcon = icon('list', 16);
  mineButton.appendChild(mineIcon);
  var mineLabel = make('span', '', text.requests || '');
  mineButton.appendChild(mineLabel);
  var newButton = make('button', 'somcp-chatbot-bar-button');
  newButton.type = 'button';
  newButton.appendChild(icon('plus', 16));
  newButton.appendChild(make('span', '', text.new_request || ''));
  bar.appendChild(mineButton);
  bar.appendChild(newButton);
  var desk = make('div', 'somcp-chatbot-desk');
  desk.hidden = true;

  var form = make('form', 'somcp-chatbot-form');
  var field = make('textarea', 'somcp-chatbot-field');
  field.rows = 1;
  field.maxLength = 2000;
  field.placeholder = text.placeholder || '';
  field.setAttribute('aria-label', text.placeholder || '');
  var send = make('button', 'somcp-chatbot-send');
  send.type = 'submit';
  send.disabled = true;
  send.setAttribute('aria-label', text.send || '');
  send.appendChild(icon('send', 18));
  // Dictation, where the browser has its own speech recognition: elsewhere
  // no button is drawn, since a microphone that does nothing is worse than
  // none. The hearing itself is views/js/chat-text.js, shared with the
  // built-in assistant of the back office.
  var mic = null;
  var hearing = null;
  if (window.somcpChatText && typeof window.somcpChatText.canDictate === 'function' && window.somcpChatText.canDictate()) {
    mic = make('button', 'somcp-chatbot-mic');
    mic.type = 'button';
    mic.appendChild(icon('mic', 18));
  }
  form.appendChild(field);
  if (mic) {
    form.appendChild(mic);
  }
  form.appendChild(send);

  var foot = make('div', 'somcp-chatbot-foot');
  foot.appendChild(make('span', '', text.notice || ''));
  var privacy = make('a', 'somcp-chatbot-privacy', text.privacy || '');
  privacy.hidden = true;
  privacy.target = '_blank';
  privacy.rel = 'noopener';
  foot.appendChild(privacy);

  panel.appendChild(head);
  panel.appendChild(bar);
  panel.appendChild(list);
  panel.appendChild(desk);
  panel.appendChild(problem);
  panel.appendChild(form);
  panel.appendChild(foot);
  root.appendChild(panel);
  root.appendChild(teaser);
  root.appendChild(toggle);
  document.body.appendChild(root);

  // The start of an empty conversation: who answers, what to ask.
  var intro = make('div', 'somcp-chatbot-welcome');
  intro.appendChild(face('somcp-chatbot-mark', 26, 'spark'));
  var hello = make('div', 'somcp-chatbot-hello', welcome.title || '');
  var helloText = make('p', 'somcp-chatbot-intro', welcome.text || '');
  helloText.hidden = !welcome.text;
  intro.appendChild(hello);
  intro.appendChild(helloText);
  var picks = make('div', 'somcp-chatbot-picks');
  (Array.isArray(welcome.suggestions) ? welcome.suggestions : []).slice(0, 4).forEach(function (question) {
    if (typeof question !== 'string' || question.trim() === '') {
      return;
    }
    var pick = make('button', 'somcp-chatbot-pick');
    pick.type = 'button';
    pick.appendChild(make('span', '', question));
    pick.appendChild(icon('arrow', 16));
    pick.addEventListener('click', function () {
      say(question);
    });
    picks.appendChild(pick);
  });
  intro.appendChild(picks);
  list.appendChild(intro);

  var typing = make('div', 'somcp-chatbot-typing');
  typing.appendChild(make('span', 'somcp-chatbot-dots'));
  typing.appendChild(make('span', 'somcp-chatbot-verb', text.typing || ''));

  // Kept at the last message unless the customer scrolled up to read.
  function atBottom() {
    return list.scrollHeight - list.scrollTop - list.clientHeight < 48;
  }

  function toBottom() {
    list.scrollTop = list.scrollHeight;
  }

  function working(on) {
    busy = on;
    root.classList.toggle('is-busy', on);
    if (on) {
      list.appendChild(typing);
      toBottom();
    } else if (typing.parentNode) {
      typing.parentNode.removeChild(typing);
    }
    refresh();
  }

  // The button sends what can be sent: something typed, no answer being
  // written. It never waits for the conversation to be open: a message
  // written while the robot check is still being solved leaves the field at
  // once and is sent when the check is done (see say()).
  function refresh() {
    send.disabled = busy || field.value.trim() === '';
    Array.prototype.forEach.call(picks.children, function (pick) {
      pick.disabled = busy;
    });
    // Those of older cards too: each sends a message of the customer.
    Array.prototype.forEach.call(list.querySelectorAll('.somcp-chatbot-card-ask'), function (button) {
      button.disabled = busy;
    });
  }

  // As the field of the built-in assistant: it grows with the text, to a point.
  function grow() {
    field.style.height = 'auto';
    field.style.height = Math.min(field.scrollHeight, 140) + 'px';
  }

  // What the customer says is written after what he typed, as he speaks. He
  // reads it and sends it himself: a word misheard never leaves on its own.
  // The one answer the customer sees to anything that went wrong.
  function fail() {
    problem.textContent = text.error || '';
    problem.classList.remove('is-note');
    problem.hidden = false;
    working(false);
  }

  // A monthly cap of the shop reached: nothing failed, the chat only stops
  // answering for now and sends to the contact page.
  // The team of the shop has the conversation: the message reached it, and
  // no answer of the chatbot is coming. Said as a note, not as a problem.
  function relayed() {
    problem.textContent = text.relay || '';
    problem.classList.add('is-note');
    problem.hidden = false;
  }

  function limited() {
    problem.classList.remove('is-note');
    problem.textContent = text.limit || '';
    if (typeof config.contact === 'string' && /^https?:\/\//.test(config.contact)) {
      problem.appendChild(document.createTextNode(' '));
      var link = make('a', 'somcp-chatbot-contact', text.contact || '');
      link.href = config.contact;
      problem.appendChild(link);
    }
    problem.hidden = false;
  }

  // What the shop would answer, in the preview: an empty conversation, then
  // the example the page gave to every question.
  function pretend(params) {
    var demo = config.demo || { };
    var data = { messages: [] };
    if (params.action === 'send') {
      data = {
        message: { id_message: lastId + 1, role: 'customer', content: params.text },
        answer: { id_message: lastId + 2, role: 'chatbot', content: typeof demo.answer === 'string' ? demo.answer : '', products: demo.products }
      };
    }
    return new Promise(function (resolve) {
      window.setTimeout(function () {
        resolve({ status: 200, data: data });
      }, params.action === 'send' ? 900 : 0);
    });
  }

  // The page the message is written from: "this one" names nothing without
  // it. Its number alone, which the shop reads again; the title of a page the
  // module does not know, a blog or the page of another module.
  function onPage(params) {
    var page = config.page;
    if (!page) {
      return;
    }
    params.page = page.kind;
    params.page_id = String(page.id);
    params.page_version = String(page.version);
    params.page_words = String(page.kind === '' ? document.title : page.words).slice(0, 200);
  }

  // The version of the product he chose since the page opened. A quick view
  // of another product says the same: the shop leaves out a version that is
  // not one of the product of the page.
  if (config.page && config.page.kind === 'product' && window.prestashop && typeof window.prestashop.on === 'function') {
    window.prestashop.on('updatedProduct', function (product) {
      config.page.version = parseInt(product && product.id_product_attribute, 10) || config.page.version;
    });
  }

  function call(method, params) {
    if (preview) {
      return pretend(params);
    }
    // The hour the chatbot speaks of is the visitor's own.
    if ((params.action === 'send' || params.action === 'again') && window.somcpChatText && typeof window.somcpChatText.zone === 'function') {
      params.zone = window.somcpChatText.zone();
    }
    if (params.action === 'send' || params.action === 'again') {
      onPage(params);
    }
    if (request > 0 && params.request === undefined) {
      params.request = String(request);
    }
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

  // One message of the conversation. What the customer wrote is text and
  // nothing else; an answer is read as Markdown by the file the built-in
  // assistant reads its own with, on text escaped first.
  function bubble(message) {
    var mine = message.role === 'customer';
    var team = message.role === 'merchant';
    var row = make('div', 'somcp-chatbot-row ' + (mine ? 'is-customer' : 'is-other') + (team ? ' is-team' : ''));
    if (team) {
      // A person answered: the figure of a person, never the face of the
      // chatbot, which would sign the answer of the team with its name.
      var person = make('span', 'somcp-chatbot-who');
      person.appendChild(icon('agent', 20));
      row.appendChild(person);
    } else if (!mine) {
      row.appendChild(face('somcp-chatbot-who', 14, 'spark'));
    }
    var node = make('div', 'somcp-chatbot-message ' + (mine ? 'is-customer' : 'is-other') + (team ? ' is-merchant' : ''));
    var said = make('div', 'somcp-chatbot-said');
    if (!mine && window.somcpChatText && typeof window.somcpChatText.markdown === 'function') {
      said.innerHTML = window.somcpChatText.markdown(team ? message.content : spoken(message.content));
    } else {
      said.textContent = message.content;
    }
    node.appendChild(said);
    row.appendChild(node);
    if (mine) {
      // The customer has a face too: the same figure for everybody.
      var figure = make('span', 'somcp-chatbot-me');
      figure.appendChild(icon('user', 16));
      row.appendChild(figure);
    }
    if (!mine) {
      var steps = actions(message.content);
      if (steps) {
        row.appendChild(steps);
      }
    }
    var cards = shelf(message.products);
    if (cards) {
      row.appendChild(cards);
    }
    // Who answered is said under the message, in the words of the hour: in
    // the colour of the chat it could not be read on a light one.
    row.appendChild(make('div', 'somcp-chatbot-time', (team && text.team ? text.team + ', ' : '') + clock(message.date_add)));
    row.somcpSaid = said;
    return row;
  }

  // An answer as it is read: without the addresses that became a button
  // under it. The customer read "finish here: https://..." and, under it, the
  // button that goes there. A link written with words keeps its words.
  function spoken(content) {
    var known = Array.isArray(config.actions) ? config.actions : [];
    if (typeof content !== 'string') {
      return '';
    }
    known.forEach(function (action) {
      if (!Array.isArray(action) || typeof action[0] !== 'string' || !/^https?:\/\//.test(action[0])) {
        return;
      }
      var address = String(action[0]).replace(/&amp;/g, '&').replace(/\/+$/, '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      content = content
        .replace(new RegExp('\\[([^\\]]+)\\]\\(' + address + '/?\\)', 'g'), '$1')
        .replace(new RegExp('[ \\t]*(?:[:\\-\u2013\u2014])?[ \\t]*<?' + address + '/?>?(?![A-Za-z0-9_%/=&?-])', 'g'), '');
    });
    return content.replace(/\n{3,}/g, '\n\n').replace(/\s+$/, '');
  }

  // An answer that gives the link of a page the shop sends a customer to -
  // to sign in, to create an account, to follow an order, to his cart, to
  // order - gets a button under it: the next step is one touch away.
  function actions(content) {
    var known = Array.isArray(config.actions) ? config.actions : [];
    if (known.length === 0 || typeof content !== 'string') {
      return null;
    }
    var bare = function (address) {
      return String(address).replace(/&amp;/g, '&').replace(/\/+$/, '');
    };
    // Drawn as the questions of the welcome are: one look for what can be
    // touched in the chat.
    var line = make('div', 'somcp-chatbot-actions somcp-chatbot-picks');
    known.forEach(function (action) {
      if (!Array.isArray(action) || typeof action[0] !== 'string' || !/^https?:\/\//.test(action[0]) || content.indexOf(bare(action[0])) === -1) {
        return;
      }
      var button = make('a', 'somcp-chatbot-pick');
      button.href = action[0];
      button.appendChild(make('span', '', typeof action[1] === 'string' ? action[1] : ''));
      button.appendChild(icon('arrow', 16));
      line.appendChild(button);
    });
    return line.children.length > 0 ? line : null;
  }

  // Tells the theme its cart changed, so the cart of the page follows. Not as
  // an add-to-cart of its own button: the theme would open its window over
  // the page, behind a chat that already says what was done.
  function cartMoved(product, data) {
    var shop = window.prestashop;
    if (!shop || typeof shop.emit !== 'function') {
      return;
    }
    shop.emit('updateCart', {
      reason: { idProduct: product ? product.id_product : 0, idProductAttribute: product ? product.id_product_attribute || 0 : 0, linkAction: 'somcp-chat', cart: data ? data.cart : undefined },
      resp: data || { }
    });
  }

  // Puts a product in the cart as the theme's own button does: the cart
  // controller of the shop, with the token the page already holds, then the
  // event the theme listens to so its cart follows. Answers whether it went.
  function toCart(product) {
    var shop = window.prestashop || { };
    var token = typeof shop.static_token === 'string' ? shop.static_token : '';
    if (preview || token === '' || typeof config.cart !== 'string' || !/^https?:\/\//.test(config.cart)) {
      return Promise.resolve(preview);
    }
    var body = new URLSearchParams({
      ajax: '1',
      action: 'update',
      add: '1',
      id_product: String(product.id_product),
      id_product_attribute: String(product.id_product_attribute || 0),
      id_customization: String(product.id_customization || 0),
      qty: String(product.quantity || 1),
      token: token
    }).toString();
    return fetch(config.cart, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body
    }).then(function (response) {
      return response.json();
    }).then(function (data) {
      if (!data || data.hasError || (Array.isArray(data.errors) && data.errors.length > 0)) {
        return false;
      }
      cartMoved(product, data);
      return true;
    }).catch(function () {
      return false;
    });
  }

  // The preview has no shop behind it: a link of its sample card would open
  // the shop inside the frame, in place of the chat.
  function stay(link) {
    if (preview) {
      link.addEventListener('click', function (event) {
        event.preventDefault();
      });
    }
  }

  // Two buttons keep their words, one under the other. From three on, a card
  // was taller than the picture and hid the answer: they become round, side
  // by side, each a drawing with its words when pointed at and for a screen
  // reader. The button of a module keeps its label: no drawing says it.
  var WORDED = 2;

  function round(button, name, label) {
    button.textContent = '';
    button.appendChild(icon(name, 17));
    button.title = label;
    button.setAttribute('aria-label', label);
  }

  function settle(card, buttons) {
    if (buttons.length <= WORDED) {
      buttons.forEach(function (one) {
        card.appendChild(one.button);
      });
      return;
    }
    var row = make('div', 'somcp-chatbot-card-round');
    buttons.forEach(function (one) {
      if (PATHS[one.code]) {
        round(one.button, one.code, one.button.textContent);
        row.appendChild(one.button);
      }
    });
    if (row.children.length > 0) {
      card.appendChild(row);
    }
    buttons.forEach(function (one) {
      if (one.button.parentNode !== row) {
        card.appendChild(one.button);
      }
    });
  }

  // The versions of a product, chosen on its card: one line of values per
  // group of attributes, nothing chosen for the customer but what leaves no
  // choice. Answers the version once every line has its value, null before.
  function chooser(product, changed) {
    var choices = product.choices;
    if (!choices || !Array.isArray(choices.groups) || !Array.isArray(choices.versions) || choices.versions.length < 2) {
      return null;
    }
    var picked = [];
    var node = make('div', 'somcp-chatbot-choices');
    var chips = [];
    var fits = function (version, values) {
      return values.every(function (value, at) {
        return value === 0 || version.values[at] === value;
      });
    };
    var draw = function () {
      chips.forEach(function (chip) {
        var on = picked[chip.group] === chip.value;
        chip.button.setAttribute('aria-pressed', on ? 'true' : 'false');
        // Struck out when nothing with it can be bought beside what is
        // already chosen; it can still be chosen, to ask or to be told.
        var values = picked.slice();
        values[chip.group] = chip.value;
        var sold = choices.versions.some(function (version) {
          return fits(version, values) && version.buy === true;
        });
        chip.button.classList.toggle('is-out', !sold && sells(product));
        chip.button.title = chip.name + (!sold && sells(product) && text.out ? ' - ' + text.out : '');
        chip.button.setAttribute('aria-label', chip.button.title);
      });
    };
    var version = function () {
      if (picked.indexOf(0) !== -1) {
        return null;
      }
      return choices.versions.filter(function (one) {
        return fits(one, picked);
      })[0] || null;
    };
    choices.groups.forEach(function (group, at) {
      var line = make('div', 'somcp-chatbot-choice');
      line.setAttribute('role', 'group');
      line.setAttribute('aria-label', group.name);
      line.appendChild(make('span', 'somcp-chatbot-choice-name', group.name));
      picked.push(group.values.length === 1 ? group.values[0].id : 0);
      group.values.forEach(function (value) {
        var button = make('button', 'somcp-chatbot-chip', value.colour ? '' : value.name);
        button.type = 'button';
        if (value.colour) {
          button.classList.add('is-colour');
          button.style.setProperty('--somcp-chatbot-chip', value.colour);
        }
        button.addEventListener('click', function () {
          picked[at] = picked[at] === value.id && group.values.length > 1 ? 0 : value.id;
          // What was chosen elsewhere and does not exist with it is let go.
          if (!choices.versions.some(function (one) { return fits(one, picked); })) {
            picked = picked.map(function (kept, other) {
              return other === at || choices.groups[other].values.length === 1 ? kept : 0;
            });
          }
          draw();
          changed(version());
        });
        chips.push({ group: at, value: value.id, name: value.name, button: button });
        line.appendChild(button);
      });
      node.appendChild(line);
    });
    // The one the customer named in the conversation is already his choice.
    choices.versions.forEach(function (one) {
      if (one.id === product.id_product_attribute) {
        picked = one.values.slice();
      }
    });
    draw();
    return { node: node, version: version };
  }

  // Whether a product is sold from the chat at all, in one version or
  // another: where nothing is, nothing is out of stock either.
  function sells(product) {
    return product.buy === true || (product.choices && Array.isArray(product.choices.versions) && product.choices.versions.some(function (one) {
      return one.buy === true;
    }));
  }

  // What the customer writes or sends for a product made for him. Shut until
  // he orders it: the card stays a card, and the fields come when they are
  // needed. send() answers the number his choices are kept under.
  function madeFor(product) {
    if (!Array.isArray(product.fields) || product.fields.length === 0) {
      return null;
    }
    var node = make('div', 'somcp-chatbot-made');
    node.hidden = true;
    var inputs = product.fields.map(function (field) {
      var line = make('label', 'somcp-chatbot-field');
      line.appendChild(make('span', 'somcp-chatbot-field-name', field.name + (field.required ? ' *' : '')));
      var input = make('input', 'somcp-chatbot-field-input');
      input.type = field.type === 'file' ? 'file' : 'text';
      if (field.type === 'file') {
        input.accept = 'image/*';
      } else {
        input.maxLength = 255;
      }
      input.required = field.required === true;
      line.appendChild(input);
      var why = make('span', 'somcp-chatbot-field-error');
      why.setAttribute('role', 'alert');
      line.appendChild(why);
      node.appendChild(line);
      input.addEventListener('input', function () {
        why.textContent = '';
      });
      return { field: field, input: input, why: why };
    });
    var refuse = function (one, why) {
      one.why.textContent = (text.refused && text.refused[why]) || text.error || '';
      one.input.focus();
    };
    return {
      node: node,
      send: function () {
        if (node.hidden) {
          node.hidden = false;
          inputs[0].input.focus();
          return Promise.resolve(null);
        }
        var empty = inputs.filter(function (one) {
          return one.field.required && one.input.value.trim() === '';
        })[0];
        if (empty) {
          refuse(empty, 'required');
          return Promise.resolve(null);
        }
        if (preview || inputs.every(function (one) { return one.input.value.trim() === ''; })) {
          return Promise.resolve(0);
        }
        var body = new FormData();
        body.append('action', 'customize');
        body.append('id_product', String(product.id_product));
        body.append('token', window.prestashop.static_token);
        if (request > 0) {
          body.append('request', String(request));
        }
        inputs.forEach(function (one) {
          if (one.field.type !== 'file') {
            body.append('texts[' + one.field.id + ']', one.input.value.trim());
          } else if (one.input.files && one.input.files[0]) {
            body.append('files[' + one.field.id + ']', one.input.files[0]);
          }
        });
        return fetch(config.endpoint, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: body }).then(function (response) {
          return response.json();
        }).then(function (data) {
          if (data && typeof data.id_customization === 'number') {
            return data.id_customization;
          }
          refuse(inputs.filter(function (one) {
            return data && one.field.id === data.field;
          })[0] || inputs[0], data ? data.why : '');
          return null;
        }).catch(function () {
          refuse(inputs[0], '');
          return null;
        });
      }
    };
  }

  // One product: its picture, its name and its price, the versions to choose
  // from, the fields of a product made for him, then the buttons the server
  // gave it. Choosing a version changes all that depends on it at once.
  function productCard(product) {
    var card = make('div', 'somcp-chatbot-card');
    var open = make('a', 'somcp-chatbot-card-open');
    stay(open);
    var shot = make('span', 'somcp-chatbot-card-shot');
    var picture = make('img');
    picture.alt = '';
    picture.loading = 'lazy';
    var broken = '';
    picture.addEventListener('error', function () {
      broken = picture.src;
      picture.remove();
    });
    // The badges the lists of the shop print on it.
    var flags = make('span', 'somcp-chatbot-card-flags');
    (Array.isArray(product.flags) ? product.flags : []).forEach(function (flag) {
      if (flag && typeof flag.label === 'string' && flag.label !== '') {
        flags.appendChild(make('span', 'somcp-chatbot-card-flag' + (/^[a-z0-9_-]+$/.test(flag.type) ? ' is-' + flag.type : ''), flag.label));
      }
    });
    if (flags.children.length > 0) {
      shot.appendChild(flags);
    }
    open.appendChild(shot);
    open.appendChild(make('span', 'somcp-chatbot-card-name', typeof product.name === 'string' ? product.name : ''));
    var price = make('span', 'somcp-chatbot-card-price');
    price.setAttribute('aria-live', 'polite');
    open.appendChild(price);
    card.appendChild(open);
    var foot = make('div', 'somcp-chatbot-card-foot');
    var fields = madeFor(product);
    var show = function (version) {
      var shown = {};
      Object.keys(product).forEach(function (key) {
        shown[key] = product[key];
      });
      if (version) {
        shown.id_product_attribute = version.id;
        ['price', 'url', 'quantity', 'buy', 'buttons'].forEach(function (key) {
          shown[key] = version[key];
        });
        shown.image = version.image || product.image;
      }
      open.href = shown.url;
      price.textContent = typeof shown.price === 'string' ? shown.price : '';
      price.hidden = price.textContent === '';
      if (typeof shown.image === 'string' && /^https?:\/\//.test(shown.image)) {
        if (picture.src !== shown.image) {
          picture.src = shown.image;
        }
        if (picture.src !== broken) {
          shot.insertBefore(picture, shot.firstChild);
        }
      }
      foot.textContent = '';
      // Until he has chosen, what depends on the version waits for it.
      var waits = choice !== null && !version;
      if (waits) {
        foot.appendChild(make('span', 'somcp-chatbot-card-hint', text.choose || ''));
      }
      settle(foot, cardButtons(shown, waits, fields));
      added.forEach(function (one) {
        one.about(waits ? null : shown.id_product_attribute || 0);
      });
    };
    var added = [];
    var choice = chooser(product, show);
    if (choice) {
      card.appendChild(choice.node);
    }
    if (fields) {
      card.appendChild(fields.node);
    }
    added = (Array.isArray(product.blocks) ? product.blocks : []).map(function (block) {
      return moduleBlock(block, product);
    }).filter(Boolean);
    added.forEach(function (one) {
      card.appendChild(one.node);
    });
    card.appendChild(foot);
    show(choice ? choice.version() : null);
    return card;
  }

  // What another module adds to a card: a text, a badge, a picture or a page
  // of the shop, or a form it receives. about() says which version it is of,
  // null while the customer has not chosen: a form waits for it.
  function moduleBlock(block, product) {
    var still = function () { };
    if (!block) {
      return null;
    }
    if (block.type === 'text' || block.type === 'badge') {
      return { node: make(block.type === 'text' ? 'p' : 'span', 'somcp-chatbot-block-' + block.type, block.text), about: still };
    }
    if ((block.type === 'image' || block.type === 'link') && /^https?:\/\//.test(block.url)) {
      var node = make(block.type === 'image' ? 'img' : 'a', 'somcp-chatbot-block-' + block.type, block.type === 'link' ? block.label : undefined);
      if (block.type === 'image') {
        node.src = block.url;
        node.alt = block.label || '';
        node.loading = 'lazy';
      } else {
        node.href = block.url;
        stay(node);
      }
      return { node: node, about: still };
    }
    if (block.type !== 'form' || !Array.isArray(block.fields)) {
      return null;
    }
    var version = 0;
    var asked = make('form', 'somcp-chatbot-made');
    asked.noValidate = true;
    var lines = block.fields.map(function (field) {
      var line = make('label', 'somcp-chatbot-field' + (field.type === 'checkbox' ? ' is-check' : ''));
      var input = make(field.type === 'textarea' || field.type === 'select' ? field.type : 'input', 'somcp-chatbot-field-input');
      if (input.tagName === 'INPUT') {
        input.type = field.type;
      }
      if (field.type === 'select') {
        input.appendChild(make('option', '', '')).value = '';
        field.options.forEach(function (option) {
          input.appendChild(make('option', '', option.label)).value = option.value;
        });
      }
      line.appendChild(make('span', 'somcp-chatbot-field-name', field.label + (field.required ? ' *' : '')));
      line.appendChild(input);
      var why = make('span', 'somcp-chatbot-field-error');
      why.setAttribute('role', 'alert');
      line.appendChild(why);
      asked.appendChild(line);
      input.addEventListener('input', function () {
        why.textContent = '';
      });
      return { name: field.name, input: input, why: why };
    });
    var send = make('button', 'somcp-chatbot-card-button', block.label);
    send.type = 'submit';
    asked.appendChild(send);
    asked.addEventListener('submit', function (event) {
      event.preventDefault();
      if (preview || !window.prestashop) {
        return;
      }
      var body = new URLSearchParams({
        // Not module: PrestaShop reads that word as the page to open.
        action: 'module', from: block.module, code: block.code, token: window.prestashop.static_token || '',
        id_product: String(product.id_product), id_product_attribute: String(version)
      });
      if (request > 0) {
        body.append('request', String(request));
      }
      lines.forEach(function (one) {
        one.why.textContent = '';
        body.append('values[' + one.name + ']', one.input.type === 'checkbox' ? (one.input.checked ? '1' : '') : one.input.value.trim());
      });
      send.disabled = true;
      fetch(config.endpoint, {
        method: 'POST', credentials: 'same-origin', body: body.toString(),
        headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }
      }).then(function (response) {
        return response.json();
      }).catch(function () {
        return { error: 'failed' };
      }).then(function (data) {
        send.disabled = false;
        if (data && typeof data.message === 'string' && !data.error) {
          asked.textContent = '';
          asked.appendChild(make('p', 'somcp-chatbot-block-text', data.message || text.sent || ''));
          asked.lastChild.setAttribute('role', 'status');
          if (typeof data.url === 'string' && /^https?:\/\//.test(data.url)) {
            window.location.href = data.url;
          }
          return;
        }
        var one = lines.filter(function (line) {
          return data && line.name === data.field;
        })[0] || lines[lines.length - 1];
        one.why.textContent = (data && (data.message || (text.refused && text.refused[data.why]))) || text.error || '';
        one.input.focus();
      });
    });
    return {
      node: asked,
      about: function (id) {
        version = id || 0;
        send.disabled = id === null;
      }
    };
  }

  // The buttons of a card as the server gave them, in its order. waits: a
  // version is still to be chosen, and only the page and a question need none.
  function cardButtons(product, waits, fields) {
    var buyers = [];
    var buttons = [];
    var buy = function (then) {
      var lock = function (off) {
        buyers.forEach(function (button) {
          button.disabled = off;
        });
      };
      lock(true);
      (fields ? fields.send() : Promise.resolve(0)).then(function (idCustomization) {
        if (idCustomization === null) {
          lock(false);
          return;
        }
        product.id_customization = idCustomization;
        toCart(product).then(function (went) {
          lock(false);
          if (!went) {
            // What the cart refused is settled on the page of the product.
            window.location.href = product.url;
            return;
          }
          then();
        });
      });
    };
    // Without the token of the page nothing can be put in a cart: the card
    // then only opens the product.
    var token = preview || (window.prestashop && typeof window.prestashop.static_token === 'string');
    (Array.isArray(product.buttons) ? product.buttons : []).forEach(function (given) {
      if (!given) {
        return;
      }
      var code = given.code;
      var own = typeof given.label === 'string' && given.label !== '';
      var held = waits && (own || code === 'alert');
      var button;
      if (own ? typeof given.url === 'string' && /^https?:\/\//.test(given.url) : code === 'view' || code === 'alert') {
        // One a module gave this product keeps its own words and its page.
        button = make(held ? 'button' : 'a', 'somcp-chatbot-card-button somcp-chatbot-card-' + (own ? 'own' : code), own ? given.label : text[code] || '');
        if (held) {
          button.type = 'button';
          button.disabled = true;
        } else {
          button.href = own ? given.url : product.url;
          stay(button);
        }
      } else if (!own && code === 'ask' && typeof given.text === 'string' && given.text !== '') {
        button = make('button', 'somcp-chatbot-card-button somcp-chatbot-card-ask', text.ask || '');
        button.type = 'button';
        button.disabled = busy;
        button.addEventListener('click', function () {
          say(given.text);
        });
      } else if (!own && token && product.buy === true && (code === 'order' || code === 'add')) {
        button = make('button', 'somcp-chatbot-card-button somcp-chatbot-card-' + code, text[code] || '');
        button.type = 'button';
        button.disabled = waits;
        buyers.push(button);
        button.addEventListener('click', function () {
          buy(function () {
            if (code === 'add') {
              if (button.firstElementChild) {
                round(button, 'done', text.added || '');
              } else {
                button.textContent = text.added || '';
              }
              button.classList.add('is-done');
            } else if (!preview && typeof config.checkout === 'string' && /^https?:\/\//.test(config.checkout)) {
              window.location.href = config.checkout;
            }
          });
        });
      } else {
        return;
      }
      buttons.push({ code: own ? '' : code, button: button });
    });
    return buttons;
  }

  // The products an answer names, each as a card: the picture, the name and
  // the price the shop gave with the answer, which open the product, and the
  // buttons the merchant chose that work for that product: put it in the
  // cart, order it, which goes from the card to the checkout, open it, its
  // alert when it is out of stock being on that same page, or
  // ask about it, which sends the question as the customer's own message.
  function shelf(products) {
    if (!Array.isArray(products) || products.length === 0) {
      return null;
    }
    var cards = make('div', 'somcp-chatbot-cards');
    products.slice(0, 4).forEach(function (product) {
      if (!product || typeof product.url !== 'string' || !/^https?:\/\//.test(product.url)) {
        return;
      }
      if (product.kind === 'store') {
        var shop = storeCard(product);
        if (shop) {
          cards.appendChild(shop);
        }
        return;
      }
      cards.appendChild(productCard(product));
    });
    return cards.children.length > 0 ? cards : null;
  }

  // A store the answer names: its picture, name and address, the hours of
  // the visitor's day, and the way to the page of the stores and to call it.
  function storeCard(store) {
    var card = make('div', 'somcp-chatbot-card somcp-chatbot-card-store');
    var open = make('a', 'somcp-chatbot-card-open');
    open.href = store.url;
    stay(open);
    if (typeof store.image === 'string' && /^https?:\/\//.test(store.image)) {
      var shot = make('span', 'somcp-chatbot-card-shot');
      var picture = make('img');
      picture.src = store.image;
      picture.alt = '';
      picture.loading = 'lazy';
      picture.addEventListener('error', function () {
        shot.remove();
      });
      shot.appendChild(picture);
      open.appendChild(shot);
    }
    open.appendChild(make('span', 'somcp-chatbot-card-name', typeof store.name === 'string' ? store.name : ''));
    if (typeof store.address === 'string' && store.address !== '') {
      open.appendChild(make('span', 'somcp-chatbot-card-line', store.address));
    }
    // The day of the visitor's own clock, as the shop writes its hours.
    var days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    var hours = store.hours && typeof store.hours === 'object' ? store.hours[days[new Date().getDay()]] : undefined;
    if (typeof hours === 'string') {
      open.appendChild(make('span', 'somcp-chatbot-card-line somcp-chatbot-card-hours',
        hours !== '' ? (text.hours_today || '%hours%').replace('%hours%', hours) : (text.closed || '')));
    }
    card.appendChild(open);
    var see = make('a', 'somcp-chatbot-card-button', text.stores || '');
    see.href = store.url;
    stay(see);
    card.appendChild(see);
    if (typeof store.phone === 'string' && /^[0-9+().\s-]{3,32}$/.test(store.phone)) {
      var call = make('a', 'somcp-chatbot-card-button', text.call || '');
      call.href = 'tel:' + store.phone.replace(/[^0-9+]/g, '');
      stay(call);
      card.appendChild(call);
    }
    return card;
  }

  // The hour of a message, as the visitor's own clock writes it.
  function clock(date) {
    var when = date ? new Date(date) : new Date();
    if (isNaN(when.getTime())) {
      when = new Date();
    }
    try {
      return when.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch (e) {
      return '';
    }
  }

  // Messages of one side in a row read as one: only the last keeps its hour
  // and, for the shop, its face. The team and the chatbot are two voices.
  function join(row) {
    var before = row.previousElementSibling;
    while (before && !before.classList.contains('somcp-chatbot-row')) {
      before = before.previousElementSibling;
    }
    if (before && before.classList.contains('is-customer') === row.classList.contains('is-customer')
      && before.classList.contains('is-team') === row.classList.contains('is-team')) {
      before.classList.add('has-next');
      row.classList.add('has-before');
    }
  }

  // An answer just received is written out as it would be typed: see
  // views/js/chat-text.js.
  function write(row, content) {
    var said = row.somcpSaid;
    var reader = window.somcpChatText;
    if (calm || !said || !reader || typeof reader.write !== 'function') {
      return;
    }
    var stay = atBottom();
    row.classList.add('is-writing');
    reader.write(said, spoken(content), 0, function (shown, over) {
      if (over) {
        // The cards of the answer show now: they are kept in sight.
        row.classList.remove('is-writing');
      }
      if (stay) {
        toBottom();
      }
      // Asked before the next words make the list longer.
      stay = atBottom();
    });
  }

  // The answers of the team the customer has not opened yet, by request:
  // the number of the answer, for each. What he opened is remembered by
  // the browser beyond the tab, so an answer read yesterday is not
  // announced again today.
  var waiting = {};
  var hushed = '';
  var first = 0;

  function seen() {
    try {
      var kept = JSON.parse(window.localStorage.getItem('somcp.chatbot.seen') || '{}');
      return kept && typeof kept === 'object' ? kept : {};
    } catch (e) {
      return {};
    }
  }

  function saw(id, answer) {
    delete waiting[id];
    var kept = seen();
    if (id > 0 && answer > (parseInt(kept[id], 10) || 0)) {
      kept[id] = answer;
      try {
        window.localStorage.setItem('somcp.chatbot.seen', JSON.stringify(kept));
      } catch (e) {
        // A browser that keeps nothing announces the answer again.
      }
    }
  }

  // The button says how many answers wait: those of the chatbot that came
  // while the chat was closed, and one for each request the team answered.
  // An answer of the team is also said in words beside the button, which
  // the welcome used to keep for itself.
  function paint() {
    var ids = Object.keys(waiting);
    var total = unread + ids.length;
    if (total > 0) {
      root.classList.remove('is-away');
    }
    badge.textContent = total > 9 ? '9+' : String(total);
    badge.hidden = total === 0;
    var told = ids.map(function (id) {
      return id + ':' + waiting[id];
    }).join(',');
    if (ids.length > 0 && !opened && model !== 'tab' && told !== hushed) {
      teaserOpen.textContent = text.request_answered || '';
      teaser.classList.add('is-answer');
      teaser.hidden = false;
    } else if (teaser.classList.contains('is-answer')) {
      teaser.hidden = true;
    }
  }

  function count(more) {
    unread = more;
    paint();
  }

  // His requests as the shop has them now: one the team answered since he
  // last opened it waits. Asked when the page opens and while the chat
  // stays closed, for a signed-in customer and for a visitor who chatted.
  var watchTimer = null;
  function heed(requests) {
    var kept = seen();
    var followed = false;
    waiting = {};
    requests.forEach(function (one) {
      var id = parseInt(one.id_conversation, 10) || 0;
      var answer = parseInt(one.answer, 10) || 0;
      followed = followed || one.state === 'sent' || one.state === 'answered';
      if (one.state !== 'answered' || answer <= (parseInt(kept[id], 10) || 0)) {
        return;
      }
      if (opened && started && id === request) {
        saw(id, answer);
      } else {
        waiting[id] = answer;
      }
    });
    paint();
    return followed;
  }

  function watch() {
    watchTimer = null;
    var signedIn = window.prestashop && window.prestashop.customer && window.prestashop.customer.is_logged;
    if (preview || (!signedIn && remembered('started') !== '1')) {
      return;
    }
    if (opened || document.hidden) {
      watchTimer = window.setTimeout(watch, POLL_CLOSED_MS);
      return;
    }
    call('POST', { action: 'requests' }).then(function (answer) {
      // A customer with no request handed over has no answer to wait for:
      // the shop is not asked again on this page.
      if (answer.status === 200 && Array.isArray(answer.data.requests) && heed(answer.data.requests)) {
        watchTimer = window.setTimeout(watch, POLL_CLOSED_MS);
      }
    }).catch(function () {
      watchTimer = window.setTimeout(watch, POLL_CLOSED_MS);
    });
  }

  function show(message) {
    if (!message || typeof message.content !== 'string') {
      return null;
    }
    var id = parseInt(message.id_message, 10) || 0;
    if (id > 0 && id <= lastId) {
      return null;
    }
    if (id > lastId) {
      lastId = id;
    }
    var stay = atBottom();
    if (message.role === 'merchant' && problem.classList.contains('is-note')) {
      problem.hidden = true;
    }
    var row = bubble(message);
    // Before the message that has not left yet, when a conversation is read
    // back behind it, else before the sign that an answer is being written.
    list.insertBefore(row, pending && pending.parentNode === list ? pending : (typing.parentNode === list ? typing : null));
    // The message that is leaving, read back from the shop before its answer:
    // an answer that takes longer than the wait between two readings (a
    // model that searches the catalogue does) showed the customer his own
    // message twice, the shop's copy above the one still leaving. The copy
    // takes its place.
    if (pending && pending.parentNode === list && message.role === 'customer' && message.content === pendingText) {
      list.removeChild(pending);
      arrived = row;
    }
    join(row);
    intro.hidden = true;
    bar.hidden = bar.hidden && !many;
    // Counted on the button when it comes while the chat is closed, not
    // when a conversation is only read back.
    if (message.role === 'merchant' && id > 0 && request > 0) {
      // An answer of the team is counted once per request, read back or
      // just come, until he has the chat open on it.
      if (opened) {
        saw(request, id);
      } else if (id > (parseInt(seen()[request], 10) || 0)) {
        waiting[request] = id;
      }
      paint();
    } else if (!opened && !restoring && message.role !== 'customer') {
      count(unread + 1);
    }
    if (stay || message.role === 'customer') {
      toBottom();
    }
    return row;
  }

  function opening(data) {
    started = true;
    problem.hidden = true;
    request = parseInt(data.id_conversation, 10) || 0;
    remember('request', request > 0 ? String(request) : '');
    // One request at a time, when the merchant chose it: no button for
    // another. Nothing to come back to while he has written nothing: show()
    // brings the line with his first message.
    many = data.many === true;
    newButton.hidden = !many;
    bar.hidden = data.requests !== true;
    if (typeof data.name === 'string' && data.name !== '') {
      name.textContent = data.name;
    }
    if (typeof data.privacy_url === 'string' && /^https?:\/\//.test(data.privacy_url)) {
      privacy.href = data.privacy_url;
      privacy.hidden = false;
    }
    // A signed-in customer is welcomed by his first name, and on his
    // birthday by the message of that day: known from this answer, never
    // from the page, which a cache may hand to somebody else.
    if (data.hello && typeof data.hello.title === 'string' && data.hello.title !== '') {
      hello.textContent = data.hello.title;
      if (typeof data.hello.text === 'string' && data.hello.text !== '') {
        helloText.textContent = data.hello.text;
        helloText.hidden = false;
      }
    }
    restoring = true;
    (data.messages || []).forEach(show);
    restoring = false;
    remember('started', '1');
    refresh();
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
  function start(quiet) {
    // Opened from the words of an answer, the chat reads that request
    // first: read on the way to it, the last one would count as seen.
    var asked = first > 0 ? { action: 'open', request: String(first) } : { action: 'open' };
    first = 0;
    return call('POST', asked).then(function (answer) {
      // Asked while the chat is closed, only an existing conversation is
      // read: nothing is solved, nothing is shown, behind the visitor's back.
      if (quiet && (answer.status !== 200 || answer.data.error)) {
        return null;
      }
      if (answer.status === 403) {
        return solve().then(function (payload) {
          return call('POST', { action: 'open', altcha: payload });
        });
      }
      return answer;
    }).then(function (answer) {
      if (answer === null || answer.status !== 200 || answer.data.error) {
        return false;
      }
      opening(answer.data);
      return true;
    }).catch(function () {
      return false;
    });
  }

  // The conversation, open or being opened. The robot check of a new one is
  // solved from the moment the chat opens, while the visitor reads the
  // welcome and writes; whoever needs the conversation waits on the same
  // answer, so the check is never felt and never solved twice. A try that
  // failed is forgotten, so the next message tries again.
  function begin(quiet) {
    if (started) {
      return Promise.resolve(true);
    }
    if (ready === null || (readyQuiet && !quiet)) {
      var before = ready || Promise.resolve(false);
      readyQuiet = !!quiet;
      var asked = before.then(function (ok) {
        return ok || started ? true : start(quiet);
      }).then(function (ok) {
        if (!ok && ready === asked) {
          ready = null;
        }
        return ok;
      });
      ready = asked;
    }
    return ready;
  }

  function poll() {
    pollTimer = null;
    if (!started || document.hidden || preview) {
      schedule();
      return;
    }
    var asked = turn;
    call('POST', { action: 'poll', after: String(lastId) }).then(function (answer) {
      if (asked !== turn) {
        // He opened another request meanwhile: these are not its messages.
      } else if (answer.status !== 200 || answer.data.error) {
        // Closed, a call that failed is nobody's business: it is tried again.
        if (opened) {
          fail();
        }
      } else {
        // The word that the team has his message stays until it answers.
        if (!problem.classList.contains('is-note')) {
          problem.hidden = true;
        }
        (answer.data.messages || []).forEach(show);
      }
      schedule();
    }).catch(function () {
      if (opened) {
        fail();
      }
      schedule();
    });
  }

  function schedule() {
    if (started && pollTimer === null) {
      pollTimer = window.setTimeout(poll, opened ? POLL_MS : POLL_CLOSED_MS);
    }
  }

  // A message that did not go through, or got no answer, stays where it is
  // with a word under it and a way to try again: it never goes back into
  // the field.
  function stuck(row, why, again) {
    working(false);
    row.classList.remove('is-sending');
    row.classList.add('is-stuck');
    var line = make('div', 'somcp-chatbot-retry');
    line.appendChild(make('span', '', why || ''));
    var button = make('button', 'somcp-chatbot-again', text.retry || '');
    button.type = 'button';
    button.addEventListener('click', function () {
      if (busy) {
        return;
      }
      line.remove();
      row.classList.remove('is-stuck');
      problem.hidden = true;
      again();
    });
    line.appendChild(button);
    row.appendChild(line);
    toBottom();
  }

  // What came back for a message the shop kept: its answer, written out, or
  // the reason there is none.
  function answered(data, row) {
    // The chatbot put something in the cart or took it out: the page reads
    // its cart again.
    if (data.cart === true) {
      cartMoved(null, null);
    }
    if (data.answer) {
      var reply = show(data.answer);
      if (reply && opened) {
        write(reply, data.answer.content);
      }
    } else if (data.team === true) {
      relayed();
    } else if (data.error === 'limit') {
      limited();
    } else {
      stuck(row, text.unanswered, function () {
        ask(row);
      });
    }
    toBottom();
  }

  // Asks again for the answer to a message the shop already keeps: the
  // message is not sent twice.
  function ask(row) {
    working(true);
    call('POST', { action: 'again' }).then(function (answer) {
      working(false);
      if (answer.status !== 200) {
        throw new Error('again');
      }
      answered(answer.data, row);
    }).catch(function () {
      stuck(row, text.unanswered, function () {
        ask(row);
      });
    });
  }

  // Sends a message already shown. Shown and gone from the field at once;
  // sent as soon as the conversation is open, which it usually already is.
  function deliver(mine, message) {
    mine.classList.add('is-sending');
    pending = mine;
    pendingText = message;
    arrived = null;
    working(true);
    begin(false).then(function (ok) {
      if (!ok) {
        throw new Error('closed');
      }
      return call('POST', { action: 'send', text: message });
    }).then(function (answer) {
      if (answer.status !== 200 || !answer.data.message) {
        throw new Error('unsent');
      }
      working(false);
      pending = null;
      // A full conversation goes on in the next one.
      if (parseInt(answer.data.id_conversation, 10) > 0) {
        request = parseInt(answer.data.id_conversation, 10);
        remember('request', String(request));
      }
      // The shop's own copy takes the place of the one shown meanwhile,
      // unless a reading of the conversation already put it there.
      if (mine.parentNode === list) {
        list.removeChild(mine);
      }
      answered(answer.data, show(answer.data.message) || arrived || mine);
    }).catch(function () {
      pending = null;
      if (arrived) {
        // The shop keeps the message: only its answer is asked for again.
        var kept = arrived;
        stuck(kept, text.unanswered, function () {
          ask(kept);
        });
        return;
      }
      stuck(mine, text.unsent, function () {
        deliver(mine, message);
      });
    });
  }

  // Sends what was typed, or the question picked on the welcome. The message
  // shows at once, as in the built-in assistant, with the sign that an
  // answer is being written.
  function say(message) {
    message = String(message || '').trim();
    if (message === '' || busy) {
      return;
    }
    problem.hidden = true;
    intro.hidden = true;
    var mine = bubble({ role: 'customer', content: message });
    list.appendChild(mine);
    join(mine);
    // A message that left is no longer listened to: what comes after would
    // be written into an empty field.
    if (hearing) {
      hearing.stop();
    }
    field.value = '';
    grow();
    deliver(mine, message);
  }

  // The list of his requests takes the place of the conversation, which
  // comes back with the same button.
  function showDesk(on) {
    desk.hidden = !on;
    list.hidden = on;
    form.hidden = on;
    if (on) {
      problem.hidden = true;
    }
    mineLabel.textContent = (on ? text.back : text.requests) || '';
    // The drawing says what the button does, as its words do: a list to open
    // his requests, an arrow to come back to the chat.
    var drawn = icon(on ? 'back' : 'list', 16);
    mineButton.replaceChild(drawn, mineIcon);
    mineIcon = drawn;
    if (!on) {
      toBottom();
    }
  }

  // An empty conversation again, for the request about to be read.
  function reset() {
    turn += 1;
    Array.prototype.slice.call(list.children).forEach(function (node) {
      if (node !== intro) {
        list.removeChild(node);
      }
    });
    lastId = 0;
    pending = null;
    intro.hidden = false;
    problem.hidden = true;
    count(0);
  }

  // Opens one of his requests, or a new one: the shop answers as it does
  // when the chat opens, for the conversation asked.
  function openRequest(params) {
    if (busy) {
      return;
    }
    call('POST', params).then(function (answer) {
      // A visitor proves again he is no robot, as for his first one.
      if (answer.status === 403 && params.action === 'new') {
        return solve().then(function (payload) {
          return call('POST', { action: 'new', altcha: payload });
        });
      }
      return answer;
    }).then(function (answer) {
      if (answer.status !== 200 || answer.data.error) {
        throw new Error('request');
      }
      reset();
      showDesk(false);
      opening(answer.data);
      toBottom();
      if (!preview) {
        field.focus();
      }
    }).catch(fail);
  }

  function drawRequests(requests) {
    desk.textContent = '';
    if (!requests.length) {
      desk.appendChild(make('p', 'somcp-chatbot-desk-empty', text.no_request || ''));
      return;
    }
    requests.forEach(function (one) {
      var id = parseInt(one.id_conversation, 10) || 0;
      var fresh = one.state === 'answered' && (parseInt(one.answer, 10) || 0) > (parseInt(seen()[id], 10) || 0) && id !== request;
      var row = make('button', 'somcp-chatbot-request' + (id === request ? ' is-current' : '') + (fresh ? ' is-fresh' : ''));
      row.type = 'button';
      row.appendChild(make('span', 'somcp-chatbot-request-subject', typeof one.subject === 'string' ? one.subject : ''));
      var when = new Date(String(one.date_upd || '').replace(' ', 'T'));
      var day = '';
      try {
        day = isNaN(when.getTime()) ? '' : when.toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' });
      } catch (e) {
        day = '';
      }
      var state = one.state === 'answered' ? text.request_answered : (one.state === 'sent' ? text.request_sent : '');
      var meta = make('span', 'somcp-chatbot-request-meta', day);
      if (state) {
        meta.appendChild(make('span', 'somcp-chatbot-request-state is-' + one.state, state));
      }
      row.appendChild(meta);
      row.addEventListener('click', function () {
        if (id === request) {
          showDesk(false);
        } else {
          openRequest({ action: 'open', request: String(id) });
        }
      });
      desk.appendChild(row);
    });
  }

  mineButton.addEventListener('click', function () {
    if (!desk.hidden) {
      showDesk(false);
      return;
    }
    if (busy) {
      return;
    }
    call('POST', { action: 'requests' }).then(function (answer) {
      if (answer.status !== 200 || !Array.isArray(answer.data.requests)) {
        throw new Error('requests');
      }
      drawRequests(answer.data.requests);
      showDesk(true);
    }).catch(fail);
  });
  newButton.addEventListener('click', function () {
    openRequest({ action: 'new' });
  });

  // Another button of the shop in the same corner - a cookie icon, a back
  // to top arrow, another chat, a band along the bottom: the chat stands
  // above it rather than on it. What is under the button is asked to the
  // page itself, so nothing has to be known of the module that drew it. A
  // guess all the same: what it misses, the merchant moves by hand.
  function blocker(box) {
    var points = [
      [box.left + box.width / 2, box.top + box.height / 2],
      [box.left + 4, box.top + 4],
      [box.right - 4, box.top + 4],
      [box.left + 4, box.bottom - 4],
      [box.right - 4, box.bottom - 4]
    ];
    for (var i = 0; i < points.length; i += 1) {
      var under = document.elementsFromPoint ? document.elementsFromPoint(points[i][0], points[i][1]) : [];
      for (var j = 0; j < under.length; j += 1) {
        var node = under[j];
        if (root.contains(node)) {
          continue;
        }
        // Only what stays on the screen while the page scrolls is in the way.
        while (node && node !== document.body && node !== document.documentElement) {
          var style = window.getComputedStyle(node);
          if (style.position === 'fixed' || style.position === 'sticky') {
            var rect = node.getBoundingClientRect();
            // Not a veil over the page, which hides the chat on purpose.
            if (rect.width > 0 && rect.height > 0 && rect.height < window.innerHeight * 0.6 && style.visibility !== 'hidden' && parseFloat(style.opacity) > 0.05) {
              return rect;
            }
            break;
          }
          node = node.parentElement;
        }
      }
    }
    return null;
  }

  function avoid() {
    if (preview || opened || model === 'tab') {
      return;
    }
    // Where the button would be with nothing to stand above: read from
    // where it is, less what was added before, so it is not moved to look.
    var was = parseFloat(root.style.getPropertyValue('--somcp-chatbot-clear')) || 0;
    var box = toggle.getBoundingClientRect();
    var clear = 0;
    if (box.width > 0) {
      for (var tries = 0; tries < 4; tries += 1) {
        var top = box.top + was - clear;
        var other = blocker({ left: box.left, right: box.right, top: top, bottom: top + box.height, width: box.width, height: box.height });
        if (!other) {
          break;
        }
        clear += Math.max(0, top + box.height - other.top) + 12;
      }
    }
    // Never off the screen: beyond half of it, the corner is left as it is.
    if (clear > window.innerHeight / 2) {
      clear = 0;
    }
    if (Math.round(clear) !== Math.round(was)) {
      root.style.setProperty('--somcp-chatbot-clear', Math.round(clear) + 'px');
    }
  }

  var avoidTimer = null;
  function avoidSoon(wait) {
    if (avoidTimer !== null) {
      window.clearTimeout(avoidTimer);
    }
    avoidTimer = window.setTimeout(function () {
      avoidTimer = null;
      avoid();
    }, wait);
  }

  // On a phone the closed chat leaves the screen while the visitor reads
  // down the page and comes back as soon as he scrolls up: it hid what he
  // was reading. An answer waiting keeps it in sight.
  var lastScroll = window.pageYOffset || 0;
  function away() {
    var now = window.pageYOffset || 0;
    if (!onPhone() || opened || unread > 0 || now < 80) {
      root.classList.remove('is-away');
    } else if (now > lastScroll + 6) {
      root.classList.add('is-away');
    } else if (now < lastScroll - 6) {
      root.classList.remove('is-away');
    }
    lastScroll = now;
  }

  // On a phone the open chat takes the screen. The keyboard does not make the
  // page smaller: it covers it, and Safari pushes the whole page up to show
  // the field, the chat with it, its head gone and the shop seen under it.
  // So the chat follows the part of the page in sight, and the page behind is
  // held still, then put back where the visitor was.
  var sight = window.visualViewport || null;
  var held = null;

  function onPhone() {
    return !!(window.matchMedia && window.matchMedia('(max-width: 520px)').matches);
  }

  function hold(on) {
    var style = document.body.style;
    if (on && held === null) {
      held = { y: window.pageYOffset || 0, position: style.position, top: style.top, left: style.left, right: style.right };
      style.position = 'fixed';
      style.top = -held.y + 'px';
      style.left = '0';
      style.right = '0';
    } else if (!on && held !== null) {
      var back = held;
      held = null;
      style.position = back.position;
      style.top = back.top;
      style.left = back.left;
      style.right = back.right;
      // At once, also in a theme that scrolls smoothly.
      window.scrollTo({ top: back.y, left: 0, behavior: 'instant' });
    }
  }

  function fit() {
    if (preview) {
      return;
    }
    var full = opened && onPhone();
    hold(full);
    // Only while something is typed in: Safari may still tell a place for
    // the page once the keyboard is gone. Not while the visitor zooms in, or
    // the chat would shrink with what he looks at.
    var typing = document.activeElement;
    typing = !!typing && root.contains(typing) && /^(TEXTAREA|INPUT)$/.test(typing.tagName);
    if (!full || !sight || !typing || Math.abs(sight.scale - 1) > 0.05) {
      root.style.removeProperty('--somcp-chatbot-top');
      root.style.removeProperty('--somcp-chatbot-sight');
      return;
    }
    var last = atBottom();
    root.style.setProperty('--somcp-chatbot-top', Math.max(0, Math.round(sight.offsetTop)) + 'px');
    root.style.setProperty('--somcp-chatbot-sight', Math.round(sight.height) + 'px');
    if (last) {
      toBottom();
    }
  }

  function setOpen(open) {
    opened = open;
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', (open ? text.close : text.open) || '');
    root.classList.toggle('is-open', open);
    remember('open', open ? '1' : '');
    fit();
    // The rhythm of the calls follows the chat: asked again at once.
    if (pollTimer !== null) {
      window.clearTimeout(pollTimer);
      pollTimer = null;
    }
    if (!open) {
      schedule();
      avoidSoon(300);
      if (watchTimer === null) {
        watch();
      }
      return;
    }
    // Open on a request the team answered, that answer is read.
    if (request > 0 && waiting[request]) {
      saw(request, waiting[request]);
    }
    count(0);
    teaser.hidden = true;
    remember('teased', '1');
    // The preview sits beside the fields the merchant is typing in.
    if (!preview) {
      field.focus();
    }
    toBottom();
    if (!started) {
      begin(false).then(function (ok) {
        // With a message on its way, say() tells what went wrong.
        if (!ok && opened && !busy) {
          fail();
        }
      });
    } else {
      poll();
    }
  }

  toggle.addEventListener('click', function () {
    setOpen(!opened);
  });
  close.addEventListener('click', function (event) {
    setOpen(false);
    // Back on the button the chat opens with, for whoever uses the keyboard.
    // A browser draws its ring on a button focused by a script as soon as
    // something was typed before, so a visitor who closed the chat with his
    // mouse was left with a ring around the bubble: kept quiet for a click
    // of a pointer (detail counts its presses, none from the keyboard) until
    // the focus moves on.
    if (event.detail > 0) {
      toggle.classList.add('is-quiet');
    }
    toggle.focus();
  });
  toggle.addEventListener('blur', function () {
    toggle.classList.remove('is-quiet');
  });
  root.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && opened) {
      setOpen(false);
      toggle.focus();
    }
  });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    say(field.value);
  });
  field.addEventListener('input', function () {
    grow();
    refresh();
  });
  if (mic) {
    hearing = window.somcpChatText.dictation(field, mic, { start: text.dictate, stop: text.dictate_stop }, function () {
      grow();
      refresh();
    });
  }
  field.addEventListener('keydown', function (event) {
    // Enter sends, Shift+Enter starts a new line, as in most chats.
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      say(field.value);
    }
  });

  teaserOpen.addEventListener('click', function () {
    // The words of an answer lead to the request it was given to: the
    // last one answered, when several wait.
    var answered = 0;
    if (teaser.classList.contains('is-answer')) {
      Object.keys(waiting).forEach(function (id) {
        if (answered === 0 || waiting[id] > waiting[answered]) {
          answered = parseInt(id, 10) || 0;
        }
      });
    }
    if (!started) {
      first = answered;
      setOpen(true);
    } else {
      setOpen(true);
      if (answered > 0 && answered !== request) {
        openRequest({ action: 'open', request: String(answered) });
      }
    }
  });
  teaserClose.addEventListener('click', function () {
    teaser.hidden = true;
    if (teaser.classList.contains('is-answer')) {
      // Said once: the same answers are not said again on the next page.
      hushed = Object.keys(waiting).map(function (id) {
        return id + ':' + waiting[id];
      }).join(',');
      remember('hushed', hushed);
    } else {
      remember('teased', '1');
    }
  });
  if (!preview) {
    // The others draw their buttons when they please: looked for now, a
    // little later, and whenever the page is resized or touched, since a
    // band of cookies goes with a click.
    [300, 1500, 4000].forEach(function (wait) {
      window.setTimeout(avoid, wait);
    });
    window.addEventListener('resize', function () {
      avoidSoon(200);
      fit();
    });
    if (sight) {
      sight.addEventListener('resize', fit);
      sight.addEventListener('scroll', fit);
    }
    root.addEventListener('focusin', fit);
    // After the focus moved on: from a field to the next, nothing changes.
    root.addEventListener('focusout', function () {
      window.setTimeout(fit, 0);
    });
    document.addEventListener('click', function () {
      avoidSoon(450);
    }, true);
    window.addEventListener('scroll', away, { passive: true });
  }

  // The request he was reading on the page before, asked for again.
  request = parseInt(remembered('request'), 10) || 0;

  if (!preview && (welcome.title || '') !== '' && model !== 'tab' && remembered('teased') !== '1' && remembered('open') !== '1') {
    window.setTimeout(function () {
      if (!opened && remembered('teased') !== '1' && !teaser.classList.contains('is-answer')) {
        teaser.hidden = false;
      }
    }, TEASER_MS);
  }

  // Found open again on the next page, as the built-in assistant is: only
  // for a conversation already started in this tab, which needs no check.
  if (preview) {
    setOpen(true);
  } else if (remembered('open') === '1' && remembered('started') === '1') {
    setOpen(true);
  } else if (remembered('started') === '1') {
    // Closed, a conversation of this visit is still followed, so an answer
    // of the team shows on the button.
    begin(true);
  }
  hushed = remembered('hushed');
  if (!opened) {
    watch();
  }
})();

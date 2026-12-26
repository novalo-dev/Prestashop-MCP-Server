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
 * The UI sanity run: a real browser through the module's back office.
 *
 * The integration workflow calls every tool, but no browser ever opened the
 * pages a merchant works in, so a script error or a pane left empty went
 * unnoticed. This signs in, opens the settings pages, the chat and its
 * list of scheduled tasks, uses the search, a tool switch and a group switch of the Tools and prompts tab,
 * connects an assistant through the authorization page, and fails on the
 * first uncaught script error, page error or PHP message on screen.
 *
 * Usage: node sanity.mjs <admin url> <email> <password> <browser> <shot dir> [results file]
 *   browser is chromium or firefox. A screenshot of the page in front is left
 *   in <shot dir> when a check fails. The results file gets one PASS or FAIL
 *   line per check: the release report lists them.
 */

import { chromium, firefox } from 'playwright';
import { appendFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

const [adminUrl, email, password, browserName = 'chromium', shots = 'ui-shots', results = ''] = process.argv.slice(2);
if (!adminUrl || !email || !password) {
    console.error('usage: node sanity.mjs <admin url> <email> <password> <browser> <shot dir>');
    process.exit(2);
}

// The menu item of the settings, and the pages its cards open, as somcp.php
// names them in settingsPages().
const ITEM = 'AdminSomcpSettings';
const PAGES = {
    config: 'config',
    tools: 'tools',
    assistants: 'assistants',
    providers: 'providers',
    assistant: 'assistant',
    chatbot: 'chatbot',
    log: 'log',
    help: 'help',
};

// What a page shows when PHP printed an error into it.
const PHP_MESSAGES = /(Fatal error|Parse error|Warning: |Notice: |Deprecated: |Stack trace:)/;

mkdirSync(shots, { recursive: true });
const browser = await (browserName === 'firefox' ? firefox : chromium).launch();
const page = await browser.newPage({ viewport: { width: 1400, height: 900 } });
const errors = [];
const passed = [];
let step = 'start';

// A script error fails the run when it comes from the module: its scripts,
// or the inline ones its templates print, whose frame is the page itself. One
// thrown inside a script file of PrestaShop's own is the core's, as the shop
// test treats the core's notices: it is shown as a warning, with its file.
// An error that cannot be placed still counts.
page.on('pageerror', (error) => {
    // The frame the error was thrown in is the first line naming an address.
    const frame = String(error.stack || '').split('\n').find((line) => /https?:\/\//.test(line)) || '';
    const where = (frame.match(/https?:\/\/[^\s)@]+?\.js\b[^\s)]*/) || [''])[0];
    if (where !== '' && !where.includes('/modules/somcp/')) {
        console.log(`::warning title=PrestaShop script error::${step}: ${error.message} (${where})`);
        return;
    }
    errors.push(`${step}: ${error.message}${where !== '' ? ` (${where})` : ''}`);
});

const check = async (name, run) => {
    step = name;
    const before = errors.length;
    try {
        await run();
    } catch (error) {
        errors.push(`${name}: ${error.message.split('\n')[0]}`);
    }
    const failed = errors.length > before;
    if (results !== '') {
        appendFileSync(results, `${failed ? 'FAIL' : 'PASS'} ${name}\n`);
    }
    if (failed) {
        await page.screenshot({ path: `${shots}/${name.replace(/[^a-z0-9]+/gi, '-')}.png`, fullPage: true }).catch(() => {});
        console.log(`[FAIL] ${name}`);
        return false;
    }
    passed.push(name);
    console.log(`[PASS] ${name}`);
    return true;
};

const noPhpMessage = async () => {
    const text = await page.locator('body').innerText();
    const found = text.match(PHP_MESSAGES);
    if (found) {
        throw new Error(`PHP message on the page: "${found[0]}"`);
    }
};

// A page of the module is reached through the links PrestaShop draws, which
// carry the employee's token: a hand-built address would stop at the
// invalid token screen.
const follow = async (selector) => {
    const href = await page.locator(selector).first().getAttribute('href', { timeout: 15000 });
    const response = await page.goto(new URL(href, page.url()).toString());
    if (!response || response.status() >= 400) {
        throw new Error(`answered ${response ? response.status() : 'nothing'}`);
    }
    await noPhpMessage();
};

// A form that reloads the page is waited for until the new page has loaded:
// waitForLoadState() answers at once on the page already loaded, so the next
// step would read, or click in, the page that is going away.
const submitted = async (button) => {
    await Promise.all([page.waitForEvent('load', { timeout: 30000 }), button.click()]);
};

// The settings open on one card per page: the menu leads to the cards, and
// the card of a page leads to it, as a merchant goes.
const openPane = async (pane) => {
    await follow(`a[href*="controller=${ITEM}"]`);
    await follow(`#somcp-card-${pane}`);
};

const signedIn = await check('sign in to the back office', async () => {
    await page.goto(adminUrl);
    // PrestaShop 8 draws its own login form and PrestaShop 9 a Symfony one,
    // with different ids: the fields are found by their type.
    await page.locator('input[type="email"]').first().fill(email);
    await page.locator('input[type="password"]').first().fill(password);
    await Promise.all([
        page.waitForLoadState('load'),
        page.locator('form:has(input[type="password"]) button[type="submit"]').first().click(),
    ]);
    await page.locator(`a[href*="controller=${ITEM}"]`).first().waitFor({ state: 'attached', timeout: 30000 });
});

if (signedIn) {
    await check('open Configuration', () => openPane(PAGES.config));

    // A provider typed on its page is offered by the two others, each with a
    // choice of its own; the chatbot has no other switch than its own.
    await check('the AI provider added is offered to the assistant and to the chatbot', async () => {
        await openPane(PAGES.providers);
        await noPhpMessage();
        const kinds = await page.locator('#somcp-providers tbody tr').count();
        await openPane(PAGES.chatbot);
        await noPhpMessage();
        const offered = await page.locator('#somcp-chatbot-provider option').count();
        if (offered !== kinds + 1) {
            throw new Error(`${offered - 1} provider(s) offered to the chatbot for ${kinds} on their page`);
        }
        await openPane(PAGES.assistant);
        await noPhpMessage();
    });

    // A new install has no conversation: the panel says so, without a table.
    await check('the page Chatbot lists the conversations, none yet', async () => {
        await openPane(PAGES.chatbot);
        await noPhpMessage();
        await page.locator('#somcp-chatbot-conversations p.text-muted').waitFor({ state: 'visible', timeout: 15000 });
        if ((await page.locator('#somcp-chatbot-conversations table').count()) !== 0) {
            throw new Error('a list of conversations shows on a new install');
        }
    });

    // A kind of page is shown at a time, the preview of the chat beside its
    // fields; a product has words of its own.
    await check('the texts of a kind of page on the page Chatbot', async () => {
        await openPane(PAGES.chatbot);
        await page.locator('#somcp-chatbot-provider').waitFor({ state: 'visible', timeout: 15000 });
        await page.locator('[data-nv-page-pick]').selectOption('product');
        const questions = page.locator('#somcp-chatbot-page-product-questions');
        if (!(await questions.inputValue()).includes('{product}')) {
            throw new Error(`the questions of a product read ${await questions.inputValue()}`);
        }
        await questions.fill('Ask');
        await page.locator('[data-nv-marker="product"]').click();
        if ((await questions.inputValue()) !== 'Ask{product}') {
            throw new Error(`a word clicked reads ${await questions.inputValue()}`);
        }
        await page.frameLocator('.nv-preview:has([data-nv-page-pick]) iframe').locator('.somcp-chatbot-pick').first().waitFor({ state: 'visible', timeout: 15000 });
    });

    // Order and Add to cart are ticked until the merchant chooses; a row moved
    // up goes first, and nothing ticked says what a card then does.
    await check('the buttons of a product card are chosen and ordered', async () => {
        await openPane(PAGES.chatbot);
        const boxes = page.locator('[data-somcp-card-buttons] input[type="checkbox"]');
        const state = () => boxes.evaluateAll((list) => list.map((box) => box.value + (box.checked ? '+' : '-')).join(' '));
        if ((await state()) !== 'order+ add+ view- ask- alert-') {
            throw new Error(`the buttons of a new install read ${await state()}`);
        }
        await page.locator('[data-somcp-card-buttons] tr').nth(2).locator('[data-somcp-move="up"]').click();
        if ((await state()) !== 'order+ view- add+ ask- alert-') {
            throw new Error(`View product moved up reads ${await state()}`);
        }
        await boxes.nth(0).uncheck();
        await boxes.nth(2).uncheck();
        await page.locator('[data-somcp-card-none]').waitFor({ state: 'visible', timeout: 15000 });
    });

    await check('the settings open on one card per page', async () => {
        await follow(`a[href*="controller=${ITEM}"]`);
        // The cards of the pages only: other cards may share the page.
        const cards = await page.locator('.nv-cards .nv-card[id^="somcp-card-"]').count();
        if (cards !== Object.keys(PAGES).length) {
            throw new Error(`${cards} cards for ${Object.keys(PAGES).length} pages`);
        }
    });

    for (const pane of Object.values(PAGES)) {
        await check(`page ${pane} shows its pane and the way back`, async () => {
            await openPane(pane);
            await page.locator(`#somcp-pane-${pane}`).waitFor({ state: 'visible', timeout: 15000 });
            await page.locator('#somcp-back').waitFor({ state: 'visible', timeout: 15000 });
        });
    }

    // The tools of this module open in a window from its card, as a merchant
    // reaches them: the card of this module is the one with no folder.
    const toolWindow = '#somcp-tool-dialog';
    const openTools = async () => {
        await openPane(PAGES.tools);
        await page.locator('#somcp-pane-tools .somcp-publisher[data-somcp-publisher=""] [data-somcp-manage]').first().click();
        await page.locator(toolWindow).waitFor({ state: 'visible', timeout: 15000 });
    };
    const searchTools = (text) => page.locator(`${toolWindow} [data-somcp-search]`).fill(text);
    const saveTools = () => page.locator(`${toolWindow} button[name="submitSomcpSettings"]`);

    await check('search the tools', async () => {
        await openTools();
        // The tools show by group, a page at a time, and a search keeps the
        // groups it finds a tool in.
        const groups = page.locator(`${toolWindow} tbody[data-somcp-group]:not([hidden])`);
        const rows = page.locator(`${toolWindow} tr[data-somcp-row]:not([hidden])`);
        if ((await groups.count()) === 0) {
            throw new Error('no group of tools shown before searching');
        }
        // The groups open folded, and the name of a group opens it.
        if ((await rows.count()) !== 0) {
            throw new Error(`the groups opened unfolded, ${await rows.count()} rows shown`);
        }
        await groups.first().locator('[data-somcp-head] strong').click();
        if ((await rows.count()) === 0) {
            throw new Error('a click on the name of a group did not open it');
        }
        await searchTools('somcp_ping');
        if ((await rows.count()) !== 1) {
            throw new Error(`searching somcp_ping kept ${await rows.count()} rows`);
        }
        await searchTools('no-tool-has-this-name');
        if ((await rows.count()) !== 0) {
            throw new Error('a search matching nothing still shows rows');
        }
        await searchTools('');
    });

    // The switch of the built-in assistant column, saved and read back, then
    // put back as it was so the shop ends the run as it started. Not
    // somcp_ping: it stays on and has no switch.
    await check('switch a tool for the built-in assistant and save', async () => {
        const toggle = () => page.locator('input[name="somcp_tool_chat[somcp_list_order_statuses]"]');
        await openTools();
        await searchTools('somcp_list_order_statuses');
        const was = await toggle().isChecked();
        await toggle().setChecked(!was);
        await submitted(saveTools());
        await noPhpMessage();
        if ((await toggle().isChecked()) === was) {
            throw new Error('the switch did not keep its new position after saving');
        }
        await openTools();
        await searchTools('somcp_list_order_statuses');
        await toggle().setChecked(was);
        await submitted(saveTools());
        if ((await toggle().isChecked()) !== was) {
            throw new Error('the switch could not be put back');
        }
    });

    // A whole group, by its scope, for the built-in assistant: saved, read
    // back and put back as it was. A search on one of its tools brings the
    // group's row on screen, whatever page it falls on.
    await check('switch a group of tools for the built-in assistant and save', async () => {
        const toggle = () => page.locator('input[name="somcp_scope_chat[mcp.orders.read]"]');
        await openTools();
        await searchTools('somcp_search_orders');
        const was = await toggle().isChecked();
        await toggle().setChecked(!was);
        await submitted(saveTools());
        await noPhpMessage();
        if ((await toggle().isChecked()) === was) {
            throw new Error('the group switch did not keep its new position after saving');
        }
        await openTools();
        await searchTools('somcp_search_orders');
        await toggle().setChecked(was);
        await submitted(saveTools());
        if ((await toggle().isChecked()) !== was) {
            throw new Error('the group switch could not be put back');
        }
    });

    // Access and security became the settings of Connected assistants: its
    // fields still go with the one settings form, from that page.
    await check('change a setting of Connected assistants and save', async () => {
        const field = () => page.locator('#somcp-access-settings input[name="SOMCP_ACCESS_TTL"]');
        const save = () => page.locator('#somcp-access-settings button[name="submitSomcpSettings"]');
        await openPane(PAGES.assistants);
        const was = await field().inputValue();
        await field().fill(String(Number(was) + 60));
        await submitted(save());
        await noPhpMessage();
        if ((await field().inputValue()) !== String(Number(was) + 60)) {
            throw new Error('the access token lifetime did not keep its new value after saving');
        }
        await field().fill(was);
        await submitted(save());
        if ((await field().inputValue()) !== was) {
            throw new Error('the access token lifetime could not be put back');
        }
    });

    await check('switch the PrestaShop logs on the Security log page and save', async () => {
        const on = () => page.locator('#SOMCP_LOG_SHOP_on');
        // The switch is clicked as the merchant clicks it, as a whole. A
        // click forced on one radio changed nothing now and then in Firefox,
        // and PrestaShop 9 hides the label of the value not chosen.
        const flip = () => page.locator('span.prestashop-switch').filter({ has: on() }).click();
        const save = () => page.locator('#somcp-pane-log button[name="submitSomcpSettings"]');
        await openPane(PAGES.log);
        const was = await on().isChecked();
        await flip();
        await submitted(save());
        await noPhpMessage();
        if ((await on().isChecked()) === was) {
            throw new Error('the switch did not keep its new position after saving');
        }
        await flip();
        await submitted(save());
        if ((await on().isChecked()) !== was) {
            throw new Error('the switch could not be put back');
        }
    });

    await check('the block Scheduled tasks gives the address and makes a new one', async () => {
        const address = () => page.locator('#somcp-task-address');
        const keyed = /[?&]key=[a-f0-9]{64}$/;
        await openPane(PAGES.assistant);
        await address().waitFor({ state: 'visible', timeout: 15000 });
        const was = await address().inputValue();
        if (!keyed.test(was)) {
            throw new Error(`the address carries no key: ${was}`);
        }
        if (!(await page.locator('#somcp-task-crontab').inputValue()).includes(was)) {
            throw new Error('the line for a crontab does not call the address');
        }
        // Regenerating asks first: the old address stops at once.
        page.once('dialog', (dialog) => dialog.accept());
        await submitted(page.locator('button[name="submitSomcpTaskRegenerate"]'));
        await noPhpMessage();
        const now = await address().inputValue();
        if (now === was || !keyed.test(now)) {
            throw new Error('no new address after Regenerate the address');
        }
    });

    await check('open the built-in assistant', async () => {
        await page.locator('#somcp-chat-button').first().click();
        await page.locator('#somcp-chat').waitFor({ state: 'visible', timeout: 15000 });
        await noPhpMessage();
    });

    // The list of scheduled tasks opens from the chat's menu without opening
    // a conversation, and draws its tasks or says there is none.
    await check('open the scheduled tasks of the chat', async () => {
        await page.locator('#somcp-chat .somcp-chat-menu').click();
        await page.locator('#somcp-chat .somcp-chat-tasks-entry').click();
        await page.locator('#somcp-chat .somcp-chat-tasks').waitFor({ state: 'visible', timeout: 15000 });
        await page.locator('#somcp-chat .somcp-tasks-rows .somcp-task, #somcp-chat .somcp-tasks-rows .somcp-task-none').first().waitFor({ timeout: 15000 });
        if (await page.locator('#somcp-chat .somcp-tasks-rows .somcp-error').count() > 0) {
            throw new Error('the list of scheduled tasks answered an error');
        }
        await noPhpMessage();
    });

    // New task only starts the request in a new conversation: the list
    // closes, the field holds the start of the request, and nothing is sent.
    await check('start a scheduled task from the list', async () => {
        const sent = [];
        const watch = (request) => {
            if (request.method() === 'POST' && (request.postData() || '').includes('name="somcp_action"\r\n\r\nsend')) {
                sent.push(request.url());
            }
        };
        page.on('request', watch);
        try {
            const expected = await page.evaluate(() => JSON.parse(document.getElementById('somcp-assistant-js').getAttribute('data-config')).text.newTaskRequest);
            await page.locator('#somcp-chat .somcp-task-new').click();
            await page.locator('#somcp-chat .somcp-chat-tasks').waitFor({ state: 'hidden', timeout: 15000 });
            const field = page.locator('#somcp-chat .somcp-composer textarea');
            await page.waitForFunction((wanted) => {
                const area = document.querySelector('#somcp-chat .somcp-composer textarea');
                return area && area.value === wanted + ' ';
            }, expected, { timeout: 15000 });
            await page.waitForTimeout(1000);
            if (sent.length > 0) {
                throw new Error('New task sent a message');
            }
            await field.fill('');
        } finally {
            page.off('request', watch);
        }
        await noPhpMessage();
    });

    // A message that does not go through stays where it was written, with a
    // way to send it again. The answers of the shop are written here, so no
    // provider is called.
    await check('send again a message of the chat that did not go through', async () => {
        const isAction = (request, action) => request.method() === 'POST'
            && (request.postData() || '').includes(`name="somcp_action"\r\n\r\n${action}\r\n`);
        const view = (messages, more) => Object.assign({
            thread_id: 'ui-test', id_assistant: 0, model: '', id_shop: 1, assistant: '', switches: {}, can: {},
            messages, status: 'idle', busy: false, actions: [], error: '', unanswered: false, tokens: 0, token_cap: 0, spent: 0,
        }, more);
        const user = (text) => ({ role: 'user', text, files: [], images: [] });
        const said = (text) => ({ role: 'assistant', text, images: [], reasoning: '', sources: [] });
        const answer = (body) => ({ contentType: 'application/json', body: JSON.stringify({ view: body, threads: [{ thread_id: 'ui-test', title: 'Test', date: '2026-01-01 00:00:00', id_shop: 1 }] }) });
        // What the shop answers to each action, or null for a connection cut.
        let replies = {};
        const sends = [];
        const handler = async (route) => {
            const request = route.request();
            if (isAction(request, 'send')) {
                sends.push(1);
            }
            for (const action of Object.keys(replies)) {
                if (isAction(request, action)) {
                    return replies[action] === null ? route.abort() : route.fulfill(answer(replies[action]));
                }
            }
            return route.continue();
        };
        const field = page.locator('#somcp-chat .somcp-composer textarea');
        const retry = page.locator('#somcp-chat .somcp-retry .somcp-again');
        const bubbles = page.locator('#somcp-chat .somcp-msg-user');
        const write = async (words) => {
            await field.fill(words);
            await field.press('Enter');
        };
        await page.route('**/*', handler);
        try {
            // The connection is cut, then back: one message, sent again.
            replies = { send: null, load: null };
            await write('First');
            await page.locator('#somcp-chat .somcp-msg-stuck').waitFor({ timeout: 15000 });
            if (await field.inputValue() !== '' || await bubbles.count() !== 1) {
                throw new Error('a message not sent is not shown once, out of the field');
            }
            replies = { send: view([user('First'), said('Received.')]), load: view([]) };
            await retry.first().click();
            await page.getByText('Received.').waitFor({ timeout: 15000 });
            if (await retry.count() !== 0 || await bubbles.count() !== 1 || sends.length !== 2) {
                throw new Error('a message sent again is not shown once and answered');
            }

            // Only the reply was lost: the message is not sent twice.
            replies = { send: null, load: view([user('First'), said('Received.'), user('Second'), said('Done once.')]) };
            await write('Second');
            await page.getByText('Done once.').waitFor({ timeout: 15000 });
            if (await retry.count() !== 0 || sends.length !== 3) {
                throw new Error('a message the shop had was offered to be sent again');
            }

            // Kept without an answer: the answer alone is asked for again.
            const kept = [user('First'), said('Received.'), user('Third')];
            replies = { send: view(kept, { unanswered: true, error: 'The model failed.' }), again: view([...kept, said('At last.')]) };
            await write('Third');
            await retry.first().waitFor({ timeout: 15000 });
            await retry.first().click();
            await page.getByText('At last.').waitFor({ timeout: 15000 });
            if (await retry.count() !== 0 || sends.length !== 4) {
                throw new Error('a message without an answer was sent a second time');
            }
        } finally {
            await page.unroute('**/*', handler);
        }
        await noPhpMessage();
    });
}

// The page an assistant sends the merchant to: sign in with the back office
// account, solve the anti-robot check, approve, and the code goes back to the
// assistant. Nothing on the way names the administration folder.
await check('connect an assistant through the sign-in page', async () => {
    // What the page's scripts say goes to the log, so a widget that fails
    // quietly can still be told apart from one that was never loaded.
    page.on('console', (message) => {
        if (message.type() === 'error' || message.type() === 'warning') {
            console.log(`  console ${message.type()}: ${message.text()}`);
        }
    });
    const shop = new URL(adminUrl).origin;
    const adminFolder = new URL(adminUrl).pathname.split('/').filter(Boolean)[0] || '';
    const front = (controller, query) => `${shop}/index.php?fc=module&module=somcp&controller=${controller}&${query}`;
    const callback = 'http://127.0.0.1:9/callback';

    const registered = await page.request.post(front('oauth', 'a=register'), {
        data: { client_name: 'UI sanity', redirect_uris: [callback] },
    });
    if (registered.status() !== 201) {
        throw new Error(`registering a client answered ${registered.status()}`);
    }
    const clientId = (await registered.json()).client_id;
    const { createHash, randomBytes } = await import('node:crypto');
    const verifier = randomBytes(32).toString('base64url');
    const challenge = createHash('sha256').update(verifier).digest('base64url');

    await page.goto(front('authorize', new URLSearchParams({
        response_type: 'code', client_id: clientId, redirect_uri: callback,
        code_challenge: challenge, code_challenge_method: 'S256', state: 'ui',
    }).toString()));
    await page.locator('#somcp-authorize[data-somcp-state="signin"]').waitFor({ timeout: 15000 });
    await noPhpMessage();
    const shown = async (what) => {
        if (adminFolder !== '' && (await page.content()).includes(adminFolder)) {
            throw new Error(`the ${what} names the administration folder`);
        }
    };
    await shown('sign-in page');

    await page.locator('#somcp_email').fill(email);
    await page.locator('#somcp_password').fill(password);
    // The widget draws its own box over a hidden checkbox, so the checkbox is
    // clicked the way the widget's own drawing does it, not by mouse position.
    await page.locator('altcha-widget input[type="checkbox"]').first().waitFor({ state: 'attached', timeout: 15000 })
        .catch(async () => {
            throw new Error(`the anti-robot widget was not drawn: ${(await page.locator('#somcp-authorize .captcha').innerHTML()).slice(0, 300)}`);
        });
    await page.locator('altcha-widget input[type="checkbox"]').first().evaluate((box) => box.click());
    // Polled from the test rather than with waitForFunction, which runs its
    // check through eval() - and the page's Content-Security-Policy refuses
    // eval, as it should.
    const payload = page.locator('input[name="somcp_altcha"]').first();
    for (let waited = 0; ; waited += 500) {
        if ((await payload.count()) > 0 && (await payload.inputValue()) !== '') {
            break;
        }
        if (waited >= 30000) {
            throw new Error('the anti-robot check was not solved within 30 seconds');
        }
        await page.waitForTimeout(500);
    }
    await Promise.all([page.waitForLoadState('load'), page.locator('form button[type="submit"]').first().click()]);

    // The password leads to the code e-mailed to the employee. The test shop
    // sends no e-mail, so a known code is written in its place, then typed
    // in the six boxes as a person would: the page moves from box to box and
    // posts the form once the last one is filled.
    await page.locator('#somcp-authorize[data-somcp-state="otp"]').waitFor({ timeout: 15000 });
    await shown('code page');
    execFileSync('docker', ['exec', '-u', 'www-data', 'shop', 'php', '/tmp/somcp-dev/ui-tests/consent.php', '/var/www/html', '482913']);
    if (!(await page.locator('#somcp-resend').isDisabled())) {
        throw new Error('a new code can be asked for at once, before the wait');
    }
    await page.locator('input.digit').first().click();
    await Promise.all([page.waitForLoadState('load'), page.keyboard.type('482913', { delay: 40 })]);
    await page.locator('#somcp-authorize[data-somcp-state="consent"]').waitFor({ timeout: 15000 });
    await shown('consent page');
    if (!(await page.locator('#somcp-return-host').innerText()).includes('127.0.0.1')) {
        throw new Error('the consent page does not show where the answer goes');
    }

    // The answer to the consent form is the redirect to the assistant, read
    // from the response itself: the assistant's own address is not listening
    // here, and Firefox does not report the request it never manages to send.
    const [answer] = await Promise.all([
        page.waitForResponse((response) => response.request().method() === 'POST'
            && /authorize/.test(response.url()), { timeout: 15000 }),
        page.locator('button[name="decision"][value="allow"]').click({ noWaitAfter: true }),
    ]);
    const location = answer.headers().location || '';
    if (answer.status() !== 302 || !location.startsWith(callback) || !new URL(location).searchParams.get('code')) {
        throw new Error(`the assistant got no code: ${answer.status()} ${location}`);
    }
});

await browser.close();

console.log(`\n${passed.length} passed, ${errors.length} failed`);
for (const error of errors) {
    console.log(`::error title=UI sanity::${error}`);
}
process.exit(errors.length === 0 && signedIn ? 0 : 1);

# O'So MCP Server for PrestaShop

<div align="center">

[![PHP tests](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/php.yml/badge.svg?branch=develop)](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/php.yml)
[![Integration](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/integration.yml/badge.svg?branch=develop)](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/integration.yml)
[![Security](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/security.yml/badge.svg?branch=develop)](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/security.yml)
[![UI tests](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/ui.yml/badge.svg?branch=develop)](https://github.com/novalo-dev/Prestashop-MCP-Server/actions/workflows/ui.yml)

[![Release](https://img.shields.io/github/v/release/novalo-dev/Prestashop-MCP-Server?style=flat&label=release&color=007EC6)](https://github.com/novalo-dev/Prestashop-MCP-Server/releases/latest)
[![Packagist](https://img.shields.io/packagist/v/novalo/prestashop-mcp-server?style=flat&label=packagist&color=007EC6)](https://packagist.org/packages/novalo/prestashop-mcp-server)
[![MCP Registry](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fregistry.modelcontextprotocol.io%2Fv0%2Fservers%2Fio.github.novalo-dev%252Fprestashop-mcp-server%2Fversions%2Flatest&query=%24.server.version&label=MCP%20Registry&color=007EC6)](https://registry.modelcontextprotocol.io/v0/servers?search=io.github.novalo-dev/prestashop-mcp-server)
[![PrestaShop](.github/badges/prestashop.svg)](https://prestashop.com)
[![PHP](.github/badges/php.svg)](https://php.net)
[![MCP](.github/badges/mcp.svg)](https://modelcontextprotocol.io)
[![Tools](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fbadges%2Ftools.json)](#tools)
[![Prompts](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fbadges%2Fprompts.json)](docs/TOOLS.md#prompts)
![Multistore](.github/badges/multistore.svg)
[![License](.github/badges/license.svg)](LICENSE.txt)
[![Docs](.github/badges/docs.svg)](docs/guide/en.md)
[![O'So MCP Server for PrestaShop MCP server - quality and maintenance score on Glama](https://glama.ai/mcp/servers/novalo-dev/Prestashop-MCP-Server/badges/score.svg)](https://glama.ai/mcp/servers/novalo-dev/Prestashop-MCP-Server)

**Talk to your PrestaShop shop from Claude, ChatGPT or the assistant built into your back office.**

Free and open source - PrestaShop 8.0 to 9.x - English, French, Spanish, German

[**Download the latest version**](https://github.com/novalo-dev/Prestashop-MCP-Server/releases/latest) · [Documentation](docs/guide/en.md) ([Français](docs/guide/fr.md), [Español](docs/guide/es.md), [Deutsch](docs/guide/de.md)) · [Ask a question](https://github.com/novalo-dev/Prestashop-MCP-Server/issues)

</div>

https://github.com/user-attachments/assets/2ba1cb2f-3f8d-4e60-a617-c4fbdbe8dbc3

Ask your AI assistant to find an order, change a status, check your stock or
audit a product page, and it does it in your back office - with the rights of
the employee who connected it, and never more.

In the back office the module is called **O'So MCP Server**.

---

## News

**Write to your customers.** An assistant finds who a marketing e-mail is
for - by what they bought or spent, their group, country or language, a
birthday, an order delivered some days ago, a product of their wishlist on
promotion - and sends it from your shop's own mail, in the look of your
e-mails, with your texts, pictures and buttons. You see it before it leaves.
Only customers who ticked **Newsletter** receive one, each has a link to
unsubscribe in one click, and you read what became of each message: sent,
refused, the customers who unsubscribed and the orders that followed. For an
abandoned cart, the message can carry the link that brings the customer back to
it. [Sales](#-sales).

**The pictures of your shop, from the conversation.** An assistant adds, changes
and deletes the image sizes, chooses the formats and the compression, such as
WebP beside JPEG, and makes the pictures again afterwards: the old ones stay
until the new ones are ready. [See the tools](#tools).

**Your theme, changed from the conversation.** In a child theme of Classic or
Hummingbird, an assistant now changes the templates of the home page, the
lists, the product page, the header and the footer, those of the modules it
shows such as the banner, the menu or the slider, gives the theme a layout of
its own such as a page without the menu, adds images, fonts and scripts such as
a countdown on the home page, and sets what the theme brings when you put it in
place: its modules and where they go, its image sizes and its display settings.
It also changes the e-mails your shop and its modules send, such as the order
confirmation or the one of the newsletter, in each language, and gives a status
you add an e-mail of its own. A child theme can be duplicated to prepare a new
look, or exported as an archive. The theme and the
e-mails of PrestaShop are never touched, what would break a page or an e-mail
is refused, and the version before is kept. The checkout, the customer account
and the e-mails of the sign-in and the payment stay as they are. [See the
tools](#tools).

**Agents can find your shop's MCP server.** Switched on in **Configuration >
Announce the server to agents**, your domain publishes an MCP Server Card and
an AI catalog, and your pages point to them. Off by default: they name the
module and its version to anyone. Your robots.txt can also say what your pages
may be used for - search results, the answers of an assistant, the training of
a model.
[Let agents find the server](docs/guide/en.md#announce).

**The search of your shop, tuned from the conversation.** An assistant changes
what weighs most in the results, the misspellings accepted, the shortest word
kept and the words left out in each language, then builds the index again
while your visitors keep searching. [See the tools](#tools).

**A chatbot for your customers.** A new page, **Chatbot**, puts a chat bubble
on your shop that answers your customers with the AI provider you choose for it,
from your own pages, contact details, opening hours and carriers, within the
limits of tokens you set per conversation, per customer, per day and per month. It finds
your products, their versions, your packs and your offers, shows them with
their picture and price, adds them to the cart at the customer's
word and, once you allow it, tells a signed-in customer where his order is.
The customer chooses his size, his colour or any other version on the card
itself, and the price, the picture and the buttons follow his choice. A product
made for him, with a text to engrave or a picture to print, goes in the cart
from the chat too. It knows the page he writes from: "is this one in stock?" on
the page of a product needs no name.
You choose the buttons of each product card and their order, its look among three models, its face among four drawings, the logo of
its provider or a picture of your own, the model that answers among those of its
provider and the customer groups that get it. Each kind of page - home,
category, product, cart, account and eleven others - has its own welcome and
questions in each language, with the name of the product or of the category
written in. A customer can speak instead of typing, where his browser can write
what he says. It stays away from the checkout and from the pages where a customer
fills in his details. You write its instructions in blocks - who
it is, how it speaks, what it knows, what it must not do - and the words it
never says: an answer that holds one is written again before the customer sees
it, by the provider and the model you choose. When it passes a conversation to Customer
Service, what your team answers there shows in the bubble too. You decide by
customer group whether a customer may have several requests at a time. You read every
conversation on the page **Chatbot**, with what it cost in tokens. A
customer's conversations are in the data export of PrestaShop's GDPR module
and are erased with his account. It is off until you switch it on.
[Chatbot](docs/guide/en.md#chatbot).

**One page for your AI providers.** Each key is added and tested once on the page
**AI providers**, with the AI of your own computer. The built-in assistant of
your employees and the chatbot of your customers then choose their provider and
their model, each on its page: switching one off, or its limit reached, changes
nothing to the other. A shop that updates keeps its keys and its choices.
[AI providers](docs/guide/en.md#providers).

**The built-in assistant runs tasks on a schedule.** Your host calls one
address of the shop every few minutes, and the tasks that are due run in a
conversation of their employee, with his rights only. The address, a line
ready for a crontab and the last call are in **Built-in assistant >
Scheduled tasks**; from the chat, each employee lists, creates, changes,
pauses and deletes his tasks, every change once he approves it, and the
chat's menu opens the list of his tasks, each paused, resumed or deleted
with a click, or created and edited from a request started in a new
conversation. You can also dictate your message to the assistant, where your
browser can write what you say.
[Built-in assistant](docs/guide/en.md#tasks).

**Get recommended by AI assistants.** Two new AEO tools: one counts the visits
ChatGPT, Perplexity, Claude, Gemini, Copilot and Mistral send to the shop and
the orders that follow, the other checks the structured data your pages print
about who the shop is.
[AEO](#-aeo).

**Customers from A to Z.** An assistant now creates, changes and deletes a
customer's addresses, turns a guest into a customer account and deletes a
customer with the choice of the back office's own dialog.
[Customers](#-customers).

**Tools and prompts declared with PHP attributes.** O'So MCP Server now reads
the tools and prompts a module declares with the `#[PsMcpTool]` and
`#[PsMcpPrompt]` PHP attributes, on PrestaShop 8 as on 9, with no change to the
module, once **Find compatible modules** has found it. They keep the rights,
switches and consent of every other tool, and do all the hook does: files in
and out, titles in the merchant's language, the shop and employee of the call.
[Tools of other modules](#tools-of-other-modules).

**A history of every change, and a way back.** What a tool changes is kept
thirty days with the values it replaced: objects, and every row written beside
them, by this module's tools or another module's. A call is undone
with every change it made, from the **Security log** page or by asking the
assistant, and an undo is undone the same way. In compact mode, one more tool runs any change on up to
30 items in one call.
[History and undo](#history-and-undo).

**Compatible with PrestaShop's MCP server.** With the official MCP server of
PrestaShop (`ps_mcp_server`) installed, the tools and prompts of O'So MCP
Server are reached through it too: seven tools, the compact list, that search and
run all the others, and its prompts, as the back office account chosen in the
settings.
[With PrestaShop's MCP server](#with-prestashops-mcp-server).

---

## What you can ask

> "Which orders are still waiting for shipment since Monday?"

> "Mark order #1042 as shipped."

> "Which products are almost out of stock?"

> "Show me last month's sales."

> "Audit the SEO of my best-selling product and fix its meta description."

> "Who is the customer behind order #1042, and what else did they buy?"

The tools cover orders, carriers and their delivery zones, taxes, catalogue,
stock, customers, statistics, SEO, content pages, modules and appearance, and
ready-made prompts guide the assistant through the usual jobs.
[See them all](#tools).

---

## Requirements

|||
|---|---|
| PrestaShop | 8.0 to 9.x |
| PHP | 8.1 or later, with the cURL extension |
| Address | the shop reachable from the internet over **HTTPS**, so online assistants can connect to it |
| Friendly URLs | enabled (**Shop Parameters > Traffic & SEO**) |
| Location | the shop enabled, and installed at the root of a domain or subdomain, not in a subfolder |
| Multistore | supported: each shop has its own address and settings |
| Languages | English, French, Spanish, German |

The **Run the diagnostic** button in the module checks all of this from the
outside: certificate, SSL setting, friendly URLs, location, the addresses an
assistant calls and the sign-in page where you approve it. No line should be red
before you connect an assistant.

---

## Install

1. **Download** `OSo-MCP-Server-x.y.z.zip` from the
   [latest release](https://github.com/novalo-dev/Prestashop-MCP-Server/releases/latest).
   Do not unzip it.
2. In your back office, open **Modules > Module Manager**, click
   **Upload a module** and drop the zip, then **Configure**.

Then use it either way, or both:
[connect Claude, ChatGPT or another assistant](#1-mcp-server-claude-chatgpt-and-other-assistants)
over MCP, or [open the chat built into your back office](#2-the-chat-built-into-your-back-office).

**With Composer**, on PrestaShop 9, for agencies and automated deployments,
from the shop's root folder:

```
composer config allow-plugins.composer/installers true
composer require novalo/prestashop-mcp-server
php bin/console prestashop:module install somcp
```

The module lands in `modules/somcp`, as with the zip, and its dependencies join
the shop's own `vendor/`. On PrestaShop 8, use the zip: some packages of its
core declare PHP 8.0 at most, and the module needs 8.1, so Composer refuses to
install them together.

---

## 1. MCP server: Claude, ChatGPT and other assistants

Your shop becomes a remote MCP server: an assistant you already use connects
to it and works with [the shop's tools](#tools).

### Connect an assistant

1. In **Connected assistants > Settings**, turn on **Consent page** - it is
   off unless you are connecting an assistant.
2. Copy **the address to give to your assistant** - it looks like
   `https://your-shop.example/module/somcp/mcp` - and paste it into Claude,
   ChatGPT or another assistant
   ([where to paste it](docs/guide/en.md#connect)).

The first time, the assistant opens a page of your shop: you sign in with your
back office email and password, type the code e-mailed to you (a test shop can
switch it off beside **Consent page**), check where the
answer goes, and approve what it may do. Then turn **Consent page** off again:
the assistant keeps working. Step by step with screenshots:
[Installation](docs/guide/en.md#installation).

### Compatible assistants

Any assistant that connects to a remote MCP server with OAuth can use your
shop's address. These can:

- **Chat:** [Claude](https://claude.ai) (web, desktop, mobile),
  [ChatGPT](https://chatgpt.com), [Mistral](https://chat.mistral.ai),
  [Dust](https://dust.tt)
- **Command line:** [Claude Code](https://claude.com/product/claude-code),
  [Codex](https://openai.com/codex/) (OpenAI),
  [Gemini CLI](https://geminicli.com) (Google),
  [GitHub Copilot CLI](https://github.com/features/copilot/cli)
- **Code editor:** [Cursor](https://cursor.com),
  [VS Code](https://code.visualstudio.com) (GitHub Copilot),
  [Windsurf](https://devin.ai/desktop) (Devin Desktop), [Zed](https://zed.dev)
- **Automation:** [n8n](https://n8n.io) (Cloud and self-hosted),
  [Make](https://www.make.com)

Where to paste the address in each of them:
[Connect an assistant](docs/guide/en.md#connect).

### Files

A product photo, a brand logo, a module archive, an invoice: every file goes
through two tools, and no other tool hands out a file or its address on its
own. `somcp_upload_file` puts a file on the shop for the tool that needs it -
the file you attached in the assistant's conversation when its client passes
it (ChatGPT does), the file itself sent in the call, a web address, sent by the
assistant to the shop when it can make web requests, or dropped by you on a
page of your back office when nothing else works. `somcp_download_file` hands
the assistant any file of the shop another tool found - a photo, a logo, an
attachment, an invoice: attached to its answer (a photo as a picture), so the
assistant reads it instead of handing you a link. Only a file too large for
that comes as an address it fetches itself, or a link for you. An assistant that runs code in a sandbox often limits which sites it may
reach: allowing your shop's domain in the assistant's
network or allowed-domains settings lets it send files without asking you. It
says so when it is blocked.

### Compact mode

A long list of tools weighs on every request an assistant makes, and some
clients cap the count: VS Code stops at 128. In compact mode, connected
assistants receive seven tools instead of the whole list:

| Tool | What it does |
|---|---|
| `somcp_ping` | ● Test the connection |
| `somcp_upload_file` | ● Put a file on the shop, kept in the list so the assistant's client can pass it a file |
| `somcp_download_file` | ● Get a file from the shop |
| `somcp_search_tools` | ● Search the shop tools, and give their parameters |
| `somcp_run_read_tool` | ● Run a tool that only reads |
| `somcp_run_write_tool` | ✎ Run a tool that changes the shop, flagged so assistants ask you first |
| `somcp_run_write_batch` | ✎ Run the same change on up to 30 items in one call, so the assistant asks you once for the whole list |

Nothing else changes: the same permissions, the same switches, the same checks
on every call. A tool the search does not offer cannot be run either. The
search and the runners come from Novalo's open-source library
[novalo/mcp-tool-discovery](https://github.com/novalo-dev/mcp-tool-discovery):
the assistant says the action, the object and the request in separate words,
and the right tool comes first far more often than with one sentence. The guides
(prompts) tell the assistant which runner each of their tools goes through.

Turn it on or off in **Tools and prompts › Settings › Compact list of tools**:
on by default for a new shop, off for a shop that updates. The shop cannot
tell a connected assistant that its list changed. One on the latest version of
the protocol reads it again once its copy expires (**How long an assistant
keeps the list of tools**, five minutes by default); the others, ChatGPT among
them today, keep theirs until you refresh their tools in their own settings.
The built-in assistant is not concerned: it already searches its tools itself.

### Tools of other modules

Another module can add its own tools. They carry its name, such as
`mymodule-get_tracking`, and go through the same permissions, switches and
checks as the others.

- **Through the hook** of O'So MCP Server.
- **With PHP attributes** (`#[PsMcpTool]`, `#[PsMcpPrompt]`): read as
  PrestaShop's own MCP server reads them, and published as they are.

A module can also join the chat of the shop: choose the buttons of a product,
such as **Ask for a quote**
([how](docs/EXTENDING.md#the-buttons-of-a-product-in-the-chat)), add texts,
badges, pictures, links and forms to its card, and give the chatbot tools of
its own ([how](docs/EXTENDING.md#tools-for-the-chatbot-of-the-shop)).

For its tools and prompts, a module is only read once **Find compatible modules** (Tools and
prompts > Settings) has found it: the shop is never searched on its own.
Search again after installing or updating such a module; the diagnostic names
any module waiting for a search. A module is left out on a version of
PrestaShop its `ps_versions_compliancy` does not cover, and one using the PHP
attributes below PrestaShop 8.2, the first version PrestaShop's MCP server
installs on.

Each module that publishes tools or prompts has a card on the Tools and prompts
page: how many it publishes, a button that opens their list in a window, and a
switch that holds them all back at once. Both follow the same rules
([docs/EXTENDING.md](docs/EXTENDING.md)). A tool
needs the right the module names for it, such as **Orders › edit**; when it
names none, **Module Manager › view** for a tool marked read-only, **Module
Manager › edit** for any other. A tool that asks for no permission of its own
sits in **Module tools - read** or **Module tools - changes**: two groups you
switch off like the others, and two lines of the consent page.

### History and undo

Each call of a tool that changes the shop is kept for thirty days with the
values it replaced. The module sees a change two ways: the objects PrestaShop
saves, through their hooks, and every other statement that writes, read with
its rows on the connection to the database. So a setting, the shops of a
feature or the table of a module are kept like a product is, whichever module
wrote them, and no tool has anything to declare.

| Where | What you do |
|---|---|
| **Security log**, the eye of a line | Read a call: tool, employee, application, shop, result, and each change before and after |
| **Undo** | Take back the call, with every change it made |
| **Repeat** | Put back a call you undid |
| Your assistant | `somcp_list_history` and `somcp_undo_call`, with the rights of the tool that made the call |

Everything a tool changes is undone: a setting, an order with its lines, its
payment and its stock, a category that was deleted with all that hung on it,
and the files too - a logo, `robots.txt`, the picture of a product, the folder
of a module replaced by its new version. A file of up to 2 MB is kept with the
history in the database; a larger one, up to 64 MB, is copied to
`var/somcp/history/`, a folder nothing serves.

A few things an undo leaves as they are, each for a reason, and each with a
way to get the same result:

| What stays | Why | What to do |
|---|---|---|
| A value changed again since the call | The newer value is somebody's work | Undo the later call first, or set the value by hand |
| An e-mail that was sent, a line of the log | It happened: listed under **Stays**, never a refusal | Send a correction |
| A deleted customer | Deleting a customer also erases what the history held about them, and a password is never copied | Switch an account off instead of deleting it: that is undone. A deleted customer signs up again |
| A deleted employee or webservice key | A password or a key is never copied | Create it again with a new password or key |
| A file over 64 MB, or a call that touches more than 256 MB or 5,000 files | Too large to copy during a call | Listed with its size: restore it from the backup of the shop |
| What a call changes past its first 1,000 changes | The history keeps 1,000 changes for one call, and says on a last line that there were more | **Undo** takes back the 1,000 kept: put the rest back by hand or from the backup of the shop |
| A change written in bulk the history could not read row by row | The line shows the statement, without the values it replaced | Set the values by hand, or restore from the backup of the shop |
| A payment taken by the payment provider | It left the shop | Refund it at the provider |

**Security log > Settings > Keep the history of changes** switches the whole
of it off. **Empty the log** empties the history with the log, after a
confirmation: nothing made before can be undone afterwards.

### With PrestaShop's MCP server

The official MCP server of PrestaShop (`ps_mcp_server`) lists the tools of the
modules it finds. O'So MCP Server gives it seven, the compact list whatever the
setting of this module: `somcp_ping`, `somcp_upload_file`,
`somcp_download_file`, `somcp_search_tools`, `somcp_run_read_tool`,
`somcp_run_write_tool` and `somcp_run_write_batch`, named there
`somcp-somcp_ping` and so on. The search and the three runners reach every
other tool, so what that server keeps never
goes stale when a tool or a switch changes here. It is given the prompts of
this module too, under the same names as here (`somcp-order-lookup`...): each
starts by telling the assistant how to reach its tools through the runners.

- **One account.** That server signs in users of its own, who need not be
  employees. The tools act as the back office account chosen in **Connected
  assistants > Settings > Account for PrestaShop's MCP server**, the first
  account of the shop until another is chosen, with its permissions. **None**
  refuses them all.
- **The same switches.** A tool or a prompt switched off here for connected
  assistants is refused there too, and so is a prompt whose tools the account
  may not use. The line of O'So MCP Server in that module switches them all on
  or off at once, and its viewer role only runs the five read-only tools.
- **Files by address.** That server passes text only: a file comes as an
  address the assistant fetches within 15 minutes, never attached. A step that
  asks you to fill in a form is not available there.
- **In any order.** That server registers the module when it is installed,
  enabled or updated after it, and finds it on its first discovery when it
  comes second. If O'So MCP Server is missing from its list, **Developer
  options** of that module runs the discovery again.

---

## 2. The chat built into your back office

No account to connect: a chat button at the top of every back office page opens
an assistant that works with the same tools, with the rights of the employee
signed in, and asks for your approval before any change.

- Bring your own key from [Claude](https://console.anthropic.com/settings/keys),
  [ChatGPT](https://platform.openai.com/api-keys),
  [Gemini](https://aistudio.google.com/apikey),
  [Mistral](https://console.mistral.ai/api-keys),
  [DeepSeek](https://platform.deepseek.com/api_keys),
  [Grok](https://console.x.ai) or
  [Cohere](https://dashboard.cohere.com/api-keys) - each link opens the page
  where that provider gives out keys.
- Or run an AI on your own computer, such as Ollama or LM Studio, with
  [O'So AI Relay](https://github.com/novalo-dev/Somcp-Relay): no key, and
  nothing opened on your network.
- Each one is added and tested once, on the page **AI providers**.
- Scheduled tasks run while nobody is in the back office, when your host
  calls the address of **Built-in assistant > Scheduled tasks**: each in a
  conversation of its employee, with his rights only. **Scheduled tasks**,
  under **New conversation** in the chat's menu, lists them with their next
  and last run. A task runs at the hour of the employee who set it.
- A chat bubble on your shop answers your customers, with a provider, a model
  and limits of its own, set up on the page **Chatbot**: its name, its look, your
  instructions, what it may do - answer from your pages, show your products,
  fill the cart with the version the customer chose or the text he wants on it,
  read the orders of a signed-in customer -, its welcome and
  questions on each kind of page, who gets it and how many tokens it may spend. The same page
  lists the conversations and opens each one to read it.

### Switches of each conversation

Set from the **+** menu of the chat, for each conversation.

| Switch | What it does | Needs |
|---|---|---|
| **Deep thinking** | The assistant thinks the request through before it answers: slower, for an audit, a plan or a tricky order | a model that can think: Claude 3.7 and later, Gemini 2.5 and later, OpenAI's reasoning models |
| **Web search** | The assistant looks things up on the web when the shop's data does not answer, and names its sources | Claude or Gemini, or another assistant lending one of them |
| **Memory** | The assistant keeps what matters from one conversation to the next | memory switched on in the module's settings |

### A team of agents, each with its role

Switch on several assistants and give each a **Role**: they work as a team.
The **Default** one leads the conversation and hands each agent the work of
its role, then brings their answers back into the chat.

- **One agent per job**: for example Claude for orders and customers, Mistral
  for SEO and product pages, Gemini or ChatGPT at the **Images** level to
  create product photos.
- **Product photos**: the image agent creates the picture, the chat shows it,
  and the lead agent can add it to the product page once you approve.
- **Safe by design**: an agent sees only the task it was handed - not the
  conversation, not the shop's tools. Every change to the shop goes through
  the lead agent and waits for your approval.

The lead agent hands out the work with `somcp_ask_assistant`, one of the
[tools of the chat only](#tools-of-the-chat-only).

### Tools of the chat only

Besides [the shop's tools](#tools), the chat has these of its own. They are
not offered over MCP, so no connected assistant sees them.

| Tool | What it does | Needs |
|---|---|---|
| `somcp_find_tools` | ● Find a tool | nothing: the chat loads only the tools a request needs |
| `somcp_ask_assistant` | ● Ask another assistant | a second assistant switched on, with its **Role** ([agents](#a-team-of-agents-each-with-its-role)) |
| `somcp_web_search` | ● Web search | web search switched on in the **+** menu |
| `somcp_get_module_settings` | ● Read the module settings | super administrator |
| `somcp_update_module_setting` | ✎ Change a module setting | super administrator |
| `somcp_list_scheduled_tasks` | ● List the scheduled tasks | nothing: an employee reads his own tasks, a super administrator every task of the shop |
| `somcp_create_scheduled_task` | ✎ Create a scheduled task | nothing: an employee creates his own tasks, a super administrator also for another employee; a new task is manual unless the employee picks Auto on its card |
| `somcp_update_scheduled_task` | ✎ Change a scheduled task | the tasks read first in the conversation; an employee changes his own tasks, a super administrator any task of the shop; Manual or Auto switched by the employee on its card |
| `somcp_pause_scheduled_task` | ✎ Pause or resume a scheduled task | the same |
| `somcp_delete_scheduled_task` | ✎ Delete a scheduled task | the same |

More in the guide: [Built-in assistant](docs/guide/en.md#builtin).

![The settings pages of O'So MCP Server, one after the other](docs/images/somcp-tour.gif)

---

## Your shop stays protected

- **Each employee decides.** An assistant only gets the rights of the employee
  who connected it, page by page, exactly as set in **Team > Permissions**, and
  only on the shops that employee is attached to.
- **No password and no all-powerful API key.** Assistants sign in with
  OAuth 2.1, and every connection can be withdrawn in one click from the
  module.
- **A connection takes your password and a code by e-mail**, on a page that
  stays closed - the shop's "page not found" - until you open it in **Connected
  assistants > Settings > Consent page**. The code is on by default; turned
  off, for a test shop, the password alone connects an assistant.
- **You choose what is offered.** Each tool and prompt, or a whole group of
  them such as **Orders - changes**, can be switched off for connected
  assistants, for the built-in assistant, or both. A group switched off also
  holds back the tools a later update adds to it. Changes are
  flagged as such, which assistants use to ask you before making them. A tool
  of another module that asks for no permission of its own sits in **Module
  tools - read** or **Module tools - changes**, which you can switch off too.
- **Every refusal is logged**, in a security log that never contains a token
  or a secret.
- **Every change can be read and taken back.** The same page lists the calls
  that changed the shop, each with what it changed, field by field, and
  **Undo**. See [History and undo](#history-and-undo).
- **One outside call of its own, and you can stop it.** Once a day, while an
  administrator has its settings open, the module asks `api1.novalo.fr` for
  its latest version and the lists its pages show, such as its contributors.
  novalo.fr then sees the shop's IP address and what the module sends with
  every call it makes: its version, the shop's name and the versions of
  PrestaShop and PHP. Nothing about customers or orders. **Help and updates >
  Check for new versions: No** stops it.
- **A module of PrestaShop that changed is not guessed at.** Some tools work
  on a module shipped with PrestaShop, such as the slider or the main menu,
  which you update on its own. If a version of it no longer holds what a tool
  needs, the tool says so, names the module and its version, and changes
  nothing. Each of these modules is watched, and the tools are run on its
  newest release before every version of this module.
- **Tested before every release.** Each version is installed and run on more
  than 30 PrestaShop versions (more than 70 PrestaShop and PHP combinations),
  attacked by more than 35 security tests on a live shop and driven through the
  back office by a real browser. The report is attached to every
  [release](https://github.com/novalo-dev/Prestashop-MCP-Server/releases/latest).

Found a security issue? Please do not open an issue: report it privately, see
[SECURITY.md](SECURITY.md).

---

## Tools

Offered both to assistants connected over MCP and to the chat built into your
back office. Grouped by back office page, each object's reads before its writes. **●** reads
only and is safe to repeat; **✎** changes data, one thing per call, and is
flagged so assistants ask you before running it. The last column is the right
the employee needs in **Team › Permissions** for the assistant to use the tool.
Details of every tool are in [docs/TOOLS.md](docs/TOOLS.md).

### 🔌 Connection

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_ping` | ● Test the connection | nothing |
| `somcp_upload_file` | ● Put a file on the shop | the right of the tool the file is for |
| `somcp_download_file` | ● Get a file from the shop | the right of the tool that reads the file: Orders › view for a document of an order, Products › view for a product photo |
| `somcp_list_history` | ● List the history of changes | nothing: an employee reads their own calls, a super administrator all of them |
| `somcp_undo_call` | ✎ Undo a call | the right of the tool that made the call |

### 🧾 Orders

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_search_orders` | ● Search orders | Orders › view |
| `somcp_get_order` | ● Get an order | Orders › view |
| `somcp_list_order_statuses` | ● List order statuses | Statuses › view |
| `somcp_list_return_statuses` | ● List return statuses | Statuses › view |
| `somcp_list_carriers` | ● List carriers | Carriers › view |
| `somcp_get_carrier` | ● Read a carrier | Carriers › view |
| `somcp_create_carrier` | ✎ Create a carrier | Carriers › add |
| `somcp_update_carrier` | ✎ Change a carrier | Carriers › edit |
| `somcp_delete_carrier` | ✎ Delete a carrier | Carriers › delete |
| `somcp_get_shipping_preferences` | ● Read the shipping preferences | Shipping preferences › view |
| `somcp_update_shipping_preferences` | ✎ Change the shipping preferences | Shipping preferences › edit |
| `somcp_get_payment_preferences` | ● Read the payment preferences | Payment preferences › view |
| `somcp_update_payment_restrictions` | ✎ Change the payment restrictions | Payment preferences › edit |
| `somcp_get_email_settings` | ● Read the e-mail settings | E-mail settings › view |
| `somcp_update_email_settings` | ✎ Change the e-mail settings | E-mail settings › edit |
| `somcp_list_email_logs` | ● List the sent e-mails | E-mail settings › view |
| `somcp_delete_email_log` | ✎ Delete a sent e-mail from the list | E-mail settings › delete |
| `somcp_erase_email_logs` | ✎ Erase the list of sent e-mails | E-mail settings › delete |
| `somcp_send_test_email` | ✎ Send a test e-mail | E-mail settings › edit |
| `somcp_get_order_settings` | ● Read the order settings | Order settings › view |
| `somcp_update_order_settings` | ✎ Change the order settings | Order settings › edit |
| `somcp_get_product_settings` | ● Read the product settings | Product settings › view |
| `somcp_update_product_settings` | ✎ Change the product settings | Product settings › edit |
| `somcp_get_search_settings` | ● Read the search settings | Search › view |
| `somcp_update_search_settings` | ✎ Change the search settings | Search › edit |
| `somcp_rebuild_search_index` | ✎ Rebuild the search index | Search › edit |
| `somcp_get_customer_settings` | ● Read the customer settings | Customer settings › view |
| `somcp_update_customer_settings` | ✎ Change the customer settings | Customer settings › edit |
| `somcp_list_titles` | ● List the social titles | Titles › view |
| `somcp_create_title` | ✎ Create a social title | Titles › add |
| `somcp_update_title` | ✎ Change a social title | Titles › edit |
| `somcp_delete_title` | ✎ Delete a social title | Titles › delete |
| `somcp_list_contacts` | ● List the contacts | Contacts › view |
| `somcp_create_contact` | ✎ Create a contact | Contacts › add |
| `somcp_update_contact` | ✎ Change a contact | Contacts › edit |
| `somcp_delete_contact` | ✎ Delete a contact | Contacts › delete |
| `somcp_list_stores` | ● List the stores | Stores › view |
| `somcp_create_store` | ✎ Create a store | Stores › add |
| `somcp_update_store` | ✎ Change a store | Stores › edit |
| `somcp_delete_store` | ✎ Delete a store | Stores › delete |
| `somcp_get_contact_details` | ● Get the contact details of the shop | Stores › view |
| `somcp_update_contact_details` | ✎ Change the contact details of the shop | Stores › edit |
| `somcp_list_zones` | ● List zones | Zones › view |
| `somcp_create_zone` | ✎ Create a zone | Zones › add |
| `somcp_update_zone` | ✎ Change a zone | Zones › edit |
| `somcp_delete_zone` | ✎ Delete a zone | Zones › delete |
| `somcp_list_countries` | ● List countries | Countries › view |
| `somcp_get_country` | ● Read a country | Countries › view |
| `somcp_update_country` | ✎ Change a country | Countries › edit |
| `somcp_get_country_options` | ● Read the country options | Countries › options |
| `somcp_update_country_options` | ✎ Change the country options | Countries › options |
| `somcp_list_states` | ● List states | States › view |
| `somcp_create_state` | ✎ Create a state | States › add |
| `somcp_update_state` | ✎ Change a state | States › edit |
| `somcp_delete_state` | ✎ Delete a state | States › delete |
| `somcp_set_order_status` | ✎ Change the status of an order | Orders › edit |
| `somcp_set_order_tracking` | ✎ Set the tracking number of an order | Orders › edit |
| `somcp_add_order_message` | ✎ Add a message to an order | Orders › edit |
| `somcp_list_order_messages` | ● List the order messages | Order Messages › view |
| `somcp_create_order_message` | ✎ Create an order message | Order Messages › add |
| `somcp_update_order_message` | ✎ Change an order message | Order Messages › edit |
| `somcp_delete_order_message` | ✎ Delete an order message | Order Messages › delete |
| `somcp_set_order_note` | ✎ Set the private note of an order | Orders › edit |
| `somcp_add_order_payment` | ✎ Record a payment for an order | Orders › edit |
| `somcp_issue_partial_refund` | ✎ Issue a partial refund on an order | Orders › edit |
| `somcp_issue_standard_refund` | ✎ Issue a standard refund on an order | Orders › edit |
| `somcp_return_order_products` | ✎ Return products of an order | Orders › edit |
| `somcp_cancel_order_products` | ✎ Cancel products of an order | Orders › edit |
| `somcp_add_order_product` | ✎ Add a product to an order | Orders › edit |
| `somcp_update_order_product` | ✎ Edit a product line of an order | Orders › edit |
| `somcp_delete_order_product` | ✎ Remove a product line from an order | Orders › edit |
| `somcp_get_invoice_settings` | ● Read the invoice options | Invoices › view |
| `somcp_update_invoice_settings` | ✎ Change the invoice options | Invoices › edit |
| `somcp_get_credit_slip_settings` | ● Read the credit slip options | Credit Slips › view |
| `somcp_update_credit_slip_settings` | ✎ Change the credit slip options | Credit Slips › edit |
| `somcp_get_delivery_slip_settings` | ● Read the delivery slip options | Delivery Slips › view |
| `somcp_update_delivery_slip_settings` | ✎ Change the delivery slip options | Delivery Slips › edit |
| `somcp_generate_order_invoice` | ✎ Generate the invoice of an order | Orders › edit |
| `somcp_set_invoice_note` | ✎ Set the note on an invoice | Orders › edit |
| `somcp_get_order_document` | ● Get a document of an order | Orders › view |
| `somcp_add_order_discount` | ✎ Add a discount to an order | Orders › edit |
| `somcp_delete_order_discount` | ✎ Remove a discount from an order | Orders › edit |
| `somcp_set_order_address` | ✎ Change an address of an order | Orders › edit |
| `somcp_set_order_carrier` | ✎ Change the carrier of an order | Orders › edit |
| `somcp_set_order_currency` | ✎ Change the currency of an order | Orders › edit |
| `somcp_resend_order_status_email` | ✎ Resend the email of an order status | Orders › edit |
| `somcp_create_order` | ✎ Create an order | Orders › add |
| `somcp_create_return_status` | ✎ Create a return status | Statuses › add |
| `somcp_update_return_status` | ✎ Change a return status | Statuses › edit |
| `somcp_delete_return_status` | ✎ Delete a return status | Statuses › delete |
| `somcp_get_return_settings` | ● Read the merchandise return options | Merchandise Returns › view |
| `somcp_update_return_settings` | ✎ Change the merchandise return options | Merchandise Returns › edit |
| `somcp_list_merchandise_returns` | ● List the merchandise returns | Merchandise Returns › view |
| `somcp_get_merchandise_return` | ● Read a merchandise return | Merchandise Returns › view |
| `somcp_update_merchandise_return` | ✎ Change the status of a merchandise return | Merchandise Returns › edit |
| `somcp_delete_merchandise_return_product` | ✎ Remove a product from a merchandise return | Merchandise Returns › delete |
| `somcp_create_order_status` | ✎ Create an order status | Statuses › add |
| `somcp_update_order_status` | ✎ Edit an order status | Statuses › edit |
| `somcp_delete_order_status` | ✎ Delete an order status | Statuses › delete |

### 📦 Catalog - Products

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_search_products` | ● Search products | Products › view |
| `somcp_get_product` | ● Get a product | Products › view |
| `somcp_create_product` | ✎ Create a product | Products › add |
| `somcp_update_product` | ✎ Change a product | Products › edit |
| `somcp_set_product_active` | ✎ Switch a product on or off | Products › edit |
| `somcp_delete_product` | ✎ Delete a product | Products › delete |

### 🗂️ Catalog - Categories

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_categories` | ● List categories | Categories › view |
| `somcp_get_category` | ● Get a category | Categories › view |
| `somcp_get_category_kpis` | ● Category KPIs above the list | Categories › view |
| `somcp_create_category` | ✎ Create a category | Categories › add |
| `somcp_update_category` | ✎ Change a category | Categories › edit |
| `somcp_set_category_active` | ✎ Show or hide a category | Categories › edit |
| `somcp_delete_category` | ✎ Delete a category | Categories › delete |

### 🏷️ Catalog - Brands

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_manufacturers` | ● List brands | Brands › view |
| `somcp_get_manufacturer` | ● Get a brand | Brands › view |
| `somcp_create_manufacturer` | ✎ Create a brand | Brands › add |
| `somcp_update_manufacturer` | ✎ Change a brand | Brands › edit |
| `somcp_set_manufacturer_active` | ✎ Enable or disable a brand | Brands › edit |
| `somcp_list_manufacturer_addresses` | ● List brand addresses | Brands › view |
| `somcp_get_manufacturer_address` | ● Get a brand address | Brands › view |
| `somcp_create_manufacturer_address` | ✎ Add a brand address | Brands › edit |
| `somcp_update_manufacturer_address` | ✎ Change a brand address | Brands › edit |
| `somcp_delete_manufacturer_address` | ✎ Delete a brand address | Brands › delete |
| `somcp_delete_manufacturer` | ✎ Delete a brand | Brands › delete |

### 🚚 Catalog - Suppliers

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_suppliers` | ● List suppliers | Suppliers › view |
| `somcp_get_supplier` | ● Get a supplier | Suppliers › view |
| `somcp_create_supplier` | ✎ Create a supplier | Suppliers › add |
| `somcp_update_supplier` | ✎ Change a supplier | Suppliers › edit |
| `somcp_set_supplier_active` | ✎ Enable or disable a supplier | Suppliers › edit |
| `somcp_delete_supplier` | ✎ Delete a supplier | Suppliers › delete |

### 🎨 Catalog - Attributes

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_attributes` | ● List attributes | Attributes › view |
| `somcp_get_attribute_group` | ● Get an attribute group | Attributes › view |
| `somcp_create_attribute_group` | ✎ Create an attribute group | Attributes › add |
| `somcp_update_attribute_group` | ✎ Change an attribute group | Attributes › edit |
| `somcp_delete_attribute_group` | ✎ Delete an attribute group | Attributes › delete |
| `somcp_get_attribute_value` | ● Get an attribute value | Attributes › view |
| `somcp_create_attribute_value` | ✎ Create an attribute value | Attributes › add |
| `somcp_update_attribute_value` | ✎ Change an attribute value | Attributes › edit |
| `somcp_delete_attribute_value` | ✎ Delete an attribute value | Attributes › delete |

### 📋 Catalog - Features

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_features` | ● List features | Features › view |
| `somcp_get_feature` | ● Get a feature | Features › view |
| `somcp_create_feature` | ✎ Create a feature | Features › add |
| `somcp_update_feature` | ✎ Change a feature | Features › edit |
| `somcp_delete_feature` | ✎ Delete a feature | Features › delete |
| `somcp_get_feature_value` | ● Get a feature value | Features › view |
| `somcp_create_feature_value` | ✎ Create a feature value | Features › add |
| `somcp_update_feature_value` | ✎ Change a feature value | Features › edit |
| `somcp_delete_feature_value` | ✎ Delete a feature value | Features › delete |

### 📎 Catalog - Files and taxes

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_attachments` | ● List files | Files › view |
| `somcp_list_tax_rules` | ● List tax rules | Tax Rules › view |
| `somcp_get_tax_rule` | ● Get a tax rule | Tax Rules › view |
| `somcp_list_taxes` | ● List taxes | Taxes › view |
| `somcp_list_languages` | ● List languages | Languages › view |
| `somcp_create_language` | ✎ Add a language | Languages › add |
| `somcp_update_language` | ✎ Change a language | Languages › edit |
| `somcp_delete_language` | ✎ Delete a language | Languages › delete |
| `somcp_install_language_pack` | ✎ Add or update a language from PrestaShop | Translations › add / update a language |
| `somcp_export_translations` | ✎ Export the translations of a language | Translations › add |
| `somcp_list_translations` | ● List the translations of a language | Translations › view |
| `somcp_update_translation` | ✎ Change a translation of a language | Translations › edit |
| `somcp_get_localization_settings` | ● Read the localization settings | Localization › view |
| `somcp_update_localization_settings` | ✎ Change the localization settings | Localization › edit |
| `somcp_import_localization_pack` | ✎ Import a localization pack | Localization › edit |
| `somcp_get_general_settings` | ● Read the general settings | General › view |
| `somcp_list_shops` | ● List shops | Multistore › view |
| `somcp_update_general_settings` | ✎ Change the general settings | General › edit |
| `somcp_get_maintenance_settings` | ● Read the maintenance settings | Maintenance › view |
| `somcp_update_maintenance_settings` | ✎ Change the maintenance settings | Maintenance › edit |
| `somcp_list_currencies` | ● List currencies | Currencies › view |
| `somcp_get_currency` | ● Read a currency | Currencies › view |
| `somcp_create_currency` | ✎ Add a currency | Currencies › add |
| `somcp_update_currency` | ✎ Change a currency | Currencies › edit |
| `somcp_delete_currency` | ✎ Delete a currency | Currencies › delete |
| `somcp_update_exchange_rates` | ✎ Update the exchange rates | Currencies › update exchange rates |
| `somcp_create_tax` | ✎ Create a tax | Taxes › add |
| `somcp_update_tax` | ✎ Change a tax | Taxes › edit |
| `somcp_delete_tax` | ✎ Delete a tax | Taxes › delete |
| `somcp_get_tax_options` | ● Read the tax options | Taxes › view |
| `somcp_update_tax_options` | ✎ Change the tax options | Taxes › edit |
| `somcp_create_tax_rule` | ✎ Create a tax rule | Tax Rules › add |
| `somcp_update_tax_rule` | ✎ Update a tax rule | Tax Rules › edit |
| `somcp_delete_tax_rule` | ✎ Delete a tax rule | Tax Rules › delete |
| `somcp_add_country_rule` | ✎ Add a country to a tax rule | Tax Rules › New tax rule |
| `somcp_update_country_rule` | ✎ Change a country of a tax rule | Tax Rules › row edit |
| `somcp_delete_country_rule` | ✎ Delete a country from a tax rule | Tax Rules › row delete |

### 📊 Stock

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_get_stock` | ● Get the stock of a product | Stock › view |
| `somcp_list_low_stock` | ● List low stock | Stock › view |
| `somcp_list_stock_movements` | ● List stock movements | Stock › view |
| `somcp_set_stock_quantity` | ✎ Set the stock of a product | Stock › edit |

### 👥 Customers

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_search_customers` | ● Search customers | Customers › view |
| `somcp_get_customer` | ● Get a customer | Customers › view |
| `somcp_get_customer_required_fields` | ● Read the required customer fields | Customers › view |
| `somcp_update_customer_required_fields` | ✎ Change the required customer fields | Customers › edit |
| `somcp_get_address_required_fields` | ● Read the required address fields | Addresses › view |
| `somcp_update_address_required_fields` | ✎ Change the required address fields | Addresses › edit |
| `somcp_create_customer_address` | ✎ Create a customer address | Addresses › add |
| `somcp_update_customer_address` | ✎ Change a customer address | Addresses › edit |
| `somcp_delete_customer_address` | ✎ Delete a customer address | Addresses › delete |
| `somcp_create_customer` | ✎ Create a customer | Customers › add |
| `somcp_update_customer` | ✎ Change a customer | Customers › edit |
| `somcp_delete_customer` | ✎ Delete a customer | Customers › delete |
| `somcp_transform_guest_to_customer` | ✎ Transform a guest into a customer account | Customers › edit |
| `somcp_list_newsletter_registrations` | ● List the newsletter registrations | Module Manager › view |
| `somcp_unsubscribe_newsletter_visitor` | ✎ Unsubscribe a newsletter visitor | Module Manager › edit |
| `somcp_export_newsletter_addresses` | ● Export newsletter addresses | Module Manager › view |
| `somcp_list_customer_groups` | ● List customer groups | Groups › view |
| `somcp_get_customer_group` | ● Get a customer group | Groups › view |
| `somcp_update_customer_group` | ✎ Change a customer group | Groups › edit |
| `somcp_update_default_groups` | ✎ Change the default customer groups | Groups › edit |
| `somcp_create_customer_group` | ✎ Create a customer group | Groups › add |
| `somcp_delete_customer_group` | ✎ Delete a customer group | Groups › delete |

### 📈 Statistics

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_get_sales_summary` | ● Get a sales summary | Stats › view |
| `somcp_list_best_sellers` | ● List best-selling products | Stats › view |

### 📄 Content

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_cms_pages` | ● List content pages | Pages › view |
| `somcp_get_cms_page` | ● Get a content page | Pages › view |
| `somcp_get_cms_category` | ● Read a CMS page category | Pages › view |
| `somcp_create_cms_category` | ✎ Create a CMS page category | Pages › add |
| `somcp_update_cms_category` | ✎ Update a CMS page category | Pages › edit |
| `somcp_delete_cms_category` | ✎ Delete a CMS page category | Pages › delete |

### 🧩 Modules

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_modules` | ● List modules | Module Manager › view |
| `somcp_get_module` | ● Get a module | Module Manager › view |
| `somcp_install_module` | ✎ Install a module | Module Manager › add |
| `somcp_upload_module` | ✎ Upload a module | Module Manager › add |
| `somcp_upgrade_module` | ✎ Upgrade a module | Module Manager › add |
| `somcp_set_module_active` | ✎ Enable or disable a module | Module Manager › edit |

### 🖌️ Appearance

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_menu_links` | ● List main menu entries | Module Manager › view |
| `somcp_add_menu_link` | ✎ Add a main menu entry | Module Manager › edit |
| `somcp_update_menu_link` | ✎ Change a main menu custom link | Module Manager › edit |
| `somcp_list_link_blocks` | ● List the link blocks | Link List › view |
| `somcp_create_link_block` | ✎ Add a link block | Link List › add |
| `somcp_update_link_block` | ✎ Change a link block | Link List › edit |
| `somcp_move_link_block` | ✎ Move a link block | Link List › edit |
| `somcp_delete_link_block` | ✎ Delete a link block | Link List › delete |
| `somcp_get_banner` | ● Get the home page banner | Module Manager › view |
| `somcp_update_banner` | ✎ Change the home page banner | Module Manager › edit |
| `somcp_list_slides` | ● List the home page slides | Module Manager › view |
| `somcp_create_slide` | ✎ Add a home page slide | Module Manager › edit |
| `somcp_update_slide` | ✎ Change a home page slide | Module Manager › edit |
| `somcp_update_slider_settings` | ✎ Change the home page slider settings | Module Manager › edit |
| `somcp_set_slide_active` | ✎ Enable or disable a home page slide | Module Manager › edit |
| `somcp_delete_slide` | ✎ Delete a home page slide | Module Manager › delete |
| `somcp_move_slide` | ✎ Move a home page slide | Module Manager › edit |
| `somcp_get_custom_text` | ● Get the custom text block | Module Manager › view |
| `somcp_update_custom_text` | ✎ Change the custom text block | Module Manager › edit |
| `somcp_get_social_links` | ● Get the social media links | Module Manager › view |
| `somcp_update_social_links` | ✎ Change the social media links | Module Manager › edit |
| `somcp_list_reassurance_blocks` | ● List the reassurance blocks | Module Manager › view |
| `somcp_update_reassurance_settings` | ✎ Change the reassurance display | Module Manager › edit |
| `somcp_set_reassurance_block_active` | ✎ Show or hide a reassurance block | Module Manager › edit |
| `somcp_delete_reassurance_block` | ✎ Delete a reassurance block | Module Manager › delete |
| `somcp_move_reassurance_block` | ✎ Move a reassurance block | Module Manager › edit |
| `somcp_create_reassurance_block` | ✎ Add a reassurance block | Module Manager › edit |
| `somcp_update_reassurance_block` | ✎ Change a reassurance block | Module Manager › edit |
| `somcp_get_featured_products_block` | ● Get the featured products block | Module Manager › view |
| `somcp_update_featured_products_block` | ✎ Change the featured products block | Module Manager › edit |
| `somcp_get_new_products_block` | ● Get the new products block | Module Manager › view |
| `somcp_update_new_products_block` | ✎ Change the new products block | Module Manager › edit |
| `somcp_get_top_sellers_block` | ● Get the top-sellers block | Module Manager › view |
| `somcp_update_top_sellers_block` | ✎ Change the top-sellers block | Module Manager › edit |
| `somcp_get_specials_block` | ● Get the specials block | Module Manager › view |
| `somcp_update_specials_block` | ✎ Change the specials block | Module Manager › edit |
| `somcp_get_newsletter_settings` | ● Read the newsletter settings | Module Manager › view |
| `somcp_update_newsletter_settings` | ✎ Change the newsletter settings | Module Manager › edit |
| `somcp_get_theme` | ● Get the theme and page layouts | Theme & Logo › view |
| `somcp_get_pages_configuration` | ● Get the pages configuration | Theme & Logo › view |
| `somcp_list_module_positions` | ● List module positions | Positions › view |
| `somcp_move_module_position` | ✎ Move a module in a hook | Positions › edit |
| `somcp_hook_module` | ✎ Hook a module | Positions › add |
| `somcp_unhook_module` | ✎ Unhook a module | Positions › delete |
| `somcp_update_module_exceptions` | ✎ Change the pages a module is hidden on | Positions › add |
| `somcp_update_theme_setting` | ✎ Change the layout of a page | Theme & Logo › edit |
| `somcp_update_logos` | ✎ Change the shop logos | Theme & Logo › edit |
| `somcp_create_child_theme` | ✎ Create a child theme | Theme & Logo › add |
| `somcp_duplicate_theme` | ✎ Duplicate a child theme | Theme & Logo › add |
| `somcp_export_theme` | ✎ Export a child theme | Theme & Logo › add |
| `somcp_list_theme_changes` | ● List what a child theme changes | Theme & Logo › view |
| `somcp_use_theme` | ✎ Use a theme | Theme & Logo › edit |
| `somcp_get_theme_css` | ● Read the stylesheet of a child theme | Theme & Logo › view |
| `somcp_get_theme_config` | ● Read the configuration of a child theme | Theme & Logo › view |
| `somcp_update_theme_hooks` | ✎ Set the modules a child theme hooks | Theme & Logo › edit |
| `somcp_update_theme_custom_hook` | ✎ Set a hook a child theme creates | Theme & Logo › edit |
| `somcp_update_theme_layout` | ✎ Set a layout a child theme offers | Theme & Logo › edit |
| `somcp_update_theme_unhooked_modules` | ✎ Set the modules a child theme takes off a hook | Theme & Logo › edit |
| `somcp_update_theme_image_type` | ✎ Set an image size of a child theme | Theme & Logo › edit |
| `somcp_list_image_types` | ● List the image sizes | Image Settings › view |
| `somcp_create_image_type` | ✎ Create an image size | Image Settings › add |
| `somcp_update_image_type` | ✎ Change an image size | Image Settings › edit |
| `somcp_delete_image_type` | ✎ Delete an image size | Image Settings › delete |
| `somcp_get_image_settings` | ● Read the image settings | Image Settings › view |
| `somcp_update_image_settings` | ✎ Change the image settings | Image Settings › edit |
| `somcp_regenerate_thumbnails` | ✎ Regenerate the thumbnails | Image Settings › edit |
| `somcp_update_theme_configuration` | ✎ Set the display settings of a child theme | Theme & Logo › edit |
| `somcp_update_theme_modules` | ✎ Set the modules a child theme enables | Theme & Logo › edit |
| `somcp_update_theme_css` | ✎ Change the stylesheet of a child theme | Theme & Logo › edit |
| `somcp_delete_theme_css` | ✎ Delete a stylesheet of a child theme | Theme & Logo › delete |
| `somcp_get_theme_js` | ● Read the scripts of a child theme | Theme & Logo › view |
| `somcp_update_theme_js` | ✎ Change a script of a child theme | Theme & Logo › edit |
| `somcp_delete_theme_js` | ✎ Delete a script of a child theme | Theme & Logo › delete |
| `somcp_list_theme_files` | ● List the files of a child theme | Theme & Logo › view |
| `somcp_update_theme_file` | ✎ Write an image or a font of a child theme | Theme & Logo › edit |
| `somcp_delete_theme_file` | ✎ Delete a file of a child theme | Theme & Logo › delete |
| `somcp_list_theme_templates` | ● List the templates of a child theme | Theme & Logo › view |
| `somcp_get_theme_template` | ● Read a template of a child theme | Theme & Logo › view |
| `somcp_update_theme_template` | ✎ Change a template of a child theme | Theme & Logo › edit |
| `somcp_delete_theme_template` | ✎ Give a template back to the parent theme | Theme & Logo › delete |
| `somcp_list_email_themes` | ● List the e-mail themes | Email Theme › view |
| `somcp_use_email_theme` | ✎ Choose the e-mail theme | Email Theme › edit |
| `somcp_generate_emails` | ✎ Generate the e-mails | Email Theme › add |
| `somcp_list_theme_emails` | ● List the e-mails of a child theme | Theme & Logo › view |
| `somcp_get_theme_email` | ● Read an e-mail of a child theme | Theme & Logo › view |
| `somcp_update_theme_email` | ✎ Write an e-mail of a child theme | Theme & Logo › edit |
| `somcp_delete_theme_email` | ✎ Give an e-mail back to the shop | Theme & Logo › delete |
| `somcp_delete_theme` | ✎ Delete a child theme | Theme & Logo › delete |

### ⚙️ System

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_get_cache_status` | ● Read the performance settings | Performance › view |
| `somcp_clear_cache` | ✎ Clear the cache | Performance › delete |

### 🔎 SEO

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_get_seo_settings` | ● Read the SEO and URL settings | SEO & URLs › view |
| `somcp_update_seo_settings` | ✎ Change the SEO and URL settings | SEO & URLs › edit |
| `somcp_update_url_schema` | ✎ Change the schema of URLs | SEO & URLs › edit |
| `somcp_list_meta_pages` | ● List the shop pages and their SEO | SEO & URLs › view |
| `somcp_audit_page` | ● Audit a public page of the shop | SEO & URLs › view |
| `somcp_check_links` | ● Check the links of the shop's public pages | SEO & URLs › view |
| `somcp_audit_sitemap` | ● Audit the shop's sitemaps | SEO & URLs › view |
| `somcp_audit_product_seo` | ● Audit the SEO of products | Products › view |
| `somcp_audit_category_seo` | ● Audit the SEO of categories | Categories › view |
| `somcp_audit_cms_seo` | ● Audit the SEO of CMS pages | Pages › view |
| `somcp_audit_brand_seo` | ● Audit the SEO of brands | Brands › view |
| `somcp_create_cms_page` | ✎ Create a CMS page | Pages › add |
| `somcp_update_cms_page` | ✎ Change a CMS page | Pages › edit |
| `somcp_delete_cms_page` | ✎ Delete a CMS page | Pages › delete |
| `somcp_update_cms_seo` | ✎ Change the SEO of a CMS page | Pages › edit |
| `somcp_update_meta_page` | ✎ Change the SEO of a shop page | SEO & URLs › edit |
| `somcp_create_meta_page` | ✎ Add a shop page to SEO & URLs | SEO & URLs › add |
| `somcp_delete_meta_page` | ✎ Delete a shop page from SEO & URLs | SEO & URLs › delete |
| `somcp_list_search_engines` | ● List the search engines | Search Engines › view |
| `somcp_create_search_engine` | ✎ Create a search engine | Search Engines › add |
| `somcp_update_search_engine` | ✎ Change a search engine | Search Engines › edit |
| `somcp_delete_search_engine` | ✎ Delete a search engine | Search Engines › delete |
| `somcp_get_robots_txt` | ● Read the robots.txt file | SEO & URLs › view |
| `somcp_generate_robots_txt` | ✎ Generate the robots.txt file | SEO & URLs › add, edit, delete |

### 🤖 AEO

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_audit_product_schema` | ● Compare a product page with its structured data | Products › view |
| `somcp_audit_site_schema` | ● Check the structured data of the shop's pages | SEO & URLs › view |
| `somcp_audit_product_entities` | ● Audit how complete products are for answer engines | Products › view |
| `somcp_check_ai_crawler_access` | ● Check whether AI crawlers can read the shop | SEO & URLs › view |
| `somcp_get_ai_referrals` | ● Count the visits sent by AI assistants | Stats › view |
| `somcp_audit_store_policies` | ● Audit the store policy pages | Pages › view |
| `somcp_get_llms_txt` | ● Read the llms.txt file | SEO & URLs › view |
| `somcp_generate_llms_txt` | ✎ Generate the llms.txt file | SEO & URLs › add, edit, delete |

### 🛒 Sales

| Tool | What it does | Needs, in Team › Permissions |
|---|---|---|
| `somcp_list_abandoned_carts` | ● List abandoned carts | Shopping Carts › view |
| `somcp_list_search_terms` | ● List shop search terms | Stats › view |
| `somcp_list_viewed_not_sold` | ● List products viewed but not sold | Stats › view |
| `somcp_list_unsold_products` | ● List products never purchased | Stats › view |
| `somcp_list_cart_rules` | ● List cart rules | Cart Rules › view |
| `somcp_get_cart_rule` | ● Get a cart rule | Cart Rules › view |
| `somcp_create_cart_rule` | ✎ Create a cart rule | Cart Rules › add |
| `somcp_update_cart_rule` | ✎ Change a cart rule | Cart Rules › edit |
| `somcp_set_cart_rule_active` | ✎ Switch a cart rule on or off | Cart Rules › edit |
| `somcp_delete_cart_rule` | ✎ Delete a cart rule | Cart Rules › delete |
| `somcp_list_catalog_price_rules` | ● List catalogue price rules | Catalog Price Rules › view |
| `somcp_create_catalog_price_rule` | ✎ Create a catalogue price rule | Catalog Price Rules › add |
| `somcp_list_marketing_recipients` | ● List the customers a marketing e-mail can go to | Customers › view |
| `somcp_list_orders_to_follow_up` | ● List the orders to follow up after delivery | Orders › view |
| `somcp_list_wishlist_price_drops` | ● List the wished products on promotion | Customers › view |
| `somcp_send_marketing_email` | ✎ Send a marketing e-mail to a customer | Customers › edit |
| `somcp_list_marketing_sends` | ● Read the results of the marketing e-mails | Customers › view |
| `somcp_upload_marketing_image` | ✎ Put a picture on the shop for the marketing e-mails | Customers › edit |

`somcp_ping` needs no right: it only tells the assistant which shop, account,
language and currency it is connected to. `somcp_upload_file` and
`somcp_download_file` carry files for the other tools, so they ask for the
right of what they reach: a file is put on the shop only for a tool the
assistant may use, and handed over only to an account that may use the tool
that found it.

**Prompts** ship with the module, such as finding an order,
changing an order status, checking stock, auditing SEO or getting recommended by
AI assistants; each one is described in [docs/TOOLS.md](docs/TOOLS.md). The
built-in assistant offers them too, each with its icon: those of
the page you are on first, and all of them from the **+** of its field. A
prompt that needs details, such as a period, opens its fields above the
message before it is sent.

---

## Need help?

- **Documentation:** the [guide](docs/guide/en.md)
  covers requirements, installation, settings, each assistant and the built-in
  assistant. It is also in [French](docs/guide/fr.md),
  [Spanish](docs/guide/es.md) and [German](docs/guide/de.md). The same guide
  comes as a PDF in each language, `readme_en.pdf`, `readme_fr.pdf`,
  `readme_es.pdf` and `readme_de.pdf`, with every
  [release](https://github.com/novalo-dev/Prestashop-MCP-Server/releases/latest).
- **A bug or an idea:** open an [issue](https://github.com/novalo-dev/Prestashop-MCP-Server/issues).
- **Installation, setup or a tool made for your shop:** [Novalo](https://novalo.fr).
- **What changed in each version:** [CHANGELOG.md](CHANGELOG.md).

---

## For developers

How the module works (OAuth, MCP, multistore), how to install it from the
sources, how to publish tools from your own module, how to contribute and where
help is wanted: [CONTRIBUTING.md](CONTRIBUTING.md). Tools already declared with
PHP attributes need nothing more: see
[docs/EXTENDING.md](docs/EXTENDING.md#tools-and-prompts-declared-with-php-attributes).

## Contributors

Everyone who helped build the module, the top contributor in the middle. The
names and the counts are read from GitHub each time this page is shown, so
they are always up to date. The settings page of the module shows the same
list, which it reads once a day from novalo.fr, under **Help and updates >
Meet our contributors**.

<div align="center">
<table>
  <tr>
    <td align="center" width="200">
      <sub>2nd</sub><br>
      <a href="https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fcontributors&amp;query=%24%5B1%5D.login&amp;label=contributor&amp;color=brightgreen" alt="2nd contributor"></a><br>
      <a href="https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fcontributors&amp;query=%24%5B1%5D.contributions&amp;label=contributions&amp;color=blue" alt="2nd contributions"></a>
    </td>
    <td align="center" width="200">
      <b>1st</b><br>
      <a href="https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fcontributors&amp;query=%24%5B0%5D.login&amp;label=contributor&amp;color=brightgreen" alt="1st contributor"></a><br>
      <a href="https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fcontributors&amp;query=%24%5B0%5D.contributions&amp;label=contributions&amp;color=blue" alt="1st contributions"></a><br>
      <sub><i>Top contributor</i></sub>
    </td>
    <td align="center" width="200">
      <sub>3rd</sub><br>
      <a href="https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fcontributors&amp;query=%24%5B2%5D.login&amp;label=contributor&amp;color=brightgreen" alt="3rd contributor"></a><br>
      <a href="https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fapi.github.com%2Frepos%2Fnovalo-dev%2FPrestashop-MCP-Server%2Fcontributors&amp;query=%24%5B2%5D.contributions&amp;label=contributions&amp;color=blue" alt="3rd contributions"></a>
    </td>
  </tr>
</table>

Want to be next? [CONTRIBUTING.md](CONTRIBUTING.md) explains how.
</div>

## License

[Academic Free License 3.0](LICENSE.txt), like the rest of the Novalo modules.

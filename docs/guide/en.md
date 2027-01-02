---
title: User guide
subtitle: Connect Claude, ChatGPT and other AI assistants to your PrestaShop shop.
---

## Requirements <a id="requirements"></a>

| | |
|---|---|
| PrestaShop | 8.0 to 9.x |
| PHP | 8.1 or later, with cURL |
| Address | HTTPS, reachable from the internet |
| Friendly URLs | On: **Shop Parameters > Traffic & SEO > Friendly URL** |
| Location | Root of a domain or subdomain, not a subfolder |
| Multistore | Supported |

## Installation <a id="installation"></a>

![Uploading the module](images/en/01-upload.png)

### Step 1 - Upload the module

**Modules > Module Manager > Upload a module** ①, then drop `OSo-MCP-Server-X.Y.Z.zip` ②.

### Step 2 - Open the settings

**Configure**. The settings are in **Shop Parameters > MCP server**, which opens on one card per page: click a card ① to open its page. At the top of each page, **Menu** goes back to the cards and the icons go straight to another page. The same **Menu** button is at the bottom.

![Shop Parameters > MCP server](images/en/19-cards.png)

To update later, upload the new zip the same way. Settings are kept.

## Configuration <a id="configuration"></a>

![Shop Parameters > MCP server > Configuration](images/en/02-config.png)

### Step 1 - Enable the server

**Shop Parameters > MCP server > Configuration > Enable the MCP server** ①: **Yes**.

Turning it off cuts every connected assistant at once.

### Step 2 - Copy the address

**Shop Parameters > MCP server > Configuration > Address to give to your assistant > Copy** ②.

### Step 3 - Run the diagnostic <a id="diagnostic"></a>

**Shop Parameters > MCP server > Configuration > Run the diagnostic** ③.

- tick: OK
- warning: assistants still work, read the message
- cross: no assistant can connect, the message says how to fix it

![The Sign-in page line while the consent page is off](images/en/03-diag-off.png)

The **Sign-in page** line ① shows a warning while the consent page is off. That is the default. **Go to the setting** ② opens it.

### Optional - Let agents find the server <a id="announce"></a>

**Shop Parameters > MCP server > Configuration > Announce the server to agents**: **No** by default.

| Set to | What happens |
|---|---|
| **No** | Nothing tells a stranger that your shop has an MCP server |
| **Yes** | Your domain publishes an MCP Server Card and an AI catalog, and every page of your shop points to them and to your llms.txt |

- Anyone can read these documents. They name this module, its version and the address of the server.
- Connecting still asks for an employee and their approval.
- It needs friendly URLs and a shop at the root of its domain, like the diagnostic checks.

### Several shops <a id="several-shops"></a>

With PrestaShop's multistore on, choose at the top of the back office what you are setting up: all shops, a group or one shop. On a group or a shop, each setting has a box **Value of its own here**.

| Box | What the shop or the group uses |
|---|---|
| Ticked | The value you give it on this page |
| Empty | The value of the level above: its group, then all shops |

Each box is for its own setting: the others go on following the level above. Empty a box and **Save** to give a setting back.

## Who may connect <a id="access"></a>

![Shop Parameters > MCP server > Connected assistants > Settings](images/en/04-access.png)

| Setting | Path | What to do |
|---|---|---|
| Employees allowed ① | **Connected assistants > Settings > Employees allowed to connect an assistant** | Leave **Any employee**, or pick a profile. The connections of the employees left out end |
| Consent page ② | **Connected assistants > Settings > Consent page** | **Yes** only while you connect an assistant, then **No** |
| Return addresses ③ | **Connected assistants > Settings > Only allow these return addresses** | Add a self-hosted n8n here, then **Enter**. A host taken off ends the connections that use it |
| Save ④ | **Connected assistants > Settings > Save** | |

Leave the other settings as they are.

## Tools and prompts <a id="tools"></a>

The page shows a card for each module that publishes tools, then for each one that publishes prompts. **Manage tools** (or **Manage prompts**) on a card opens that module's list in a window, with its search and its own **Save** button.

![Shop Parameters > MCP server > Tools and prompts](images/en/05-tools.png)

| Item | Path | What it does |
|---|---|---|
| Group ① | **Tools and prompts > Available tools > Manage tools > Orders - read** | The groups open folded: click a name in bold to show its tools. The switches of the group hold back every tool under it |
| Connected assistants ② | **Tools and prompts > Available tools > Manage tools > Connected assistants** | On or off for Claude, ChatGPT... |
| Built-in assistant ③ | **Tools and prompts > Available tools > Manage tools > Built-in assistant** | On or off for the back office chat |

Each card shows the module's logo, its name and how many tools or prompts it publishes.

| On a card | What it does |
|---|---|
| **Manage tools** / **Manage prompts** | Opens that module's tools (or prompts) in a window: search them, switch them, then **Save** in the window |
| The switch | Another module only: holds back all its tools (or prompts) at once, for connected assistants and the built-in assistant. Switched back on, each one follows its own switches again. Then **Save** |

Tools of other modules carry the module's name in front of theirs. Those that ask for no permission of their own sit in **Module tools - read** and **Module tools - changes**, switched on and off like any other group.

The tools and prompts of another module are only offered once you have searched for it: click **Find compatible modules** in **Tools and prompts > Settings**. It finds the modules that use the hooks of O'So MCP Server and those that declare their tools for PrestaShop's own MCP server, with PHP attributes. The line beside the button names the modules found and the date of the search. Search again after installing or updating such a module: **Configuration > Run the diagnostic** names any module waiting for a search, with a link to the button. A module that does not run on your version of PrestaShop is left out, and the line beside the button names it.

### Compact mode <a id="compact"></a>

![Tools and prompts > Settings > Compact list of tools](images/en/06-compact.png)

| Item | Path | What it does |
|---|---|---|
| Compact list of tools | **Tools and prompts > Settings > Compact list of tools** | **Yes**: connected assistants get seven tools and search the others when they need them. **No**: they get the whole list |

One of the seven changes several things at once: thirty prices to change are one question from your assistant, not thirty. Each item stays a change of its own in the [history](#history).

After a change, refresh the tools of the connection in ChatGPT's settings. The built-in assistant is not affected.

## Files <a id="files"></a>

| Direction | What happens |
|---|---|
| To the shop | The assistant sends the file itself: a photo you attached in ChatGPT, a file it made, or a web address. When it cannot, it gives you a page of your back office to drop the file on |
| From the shop | An invoice, a product photo or a file comes attached to the assistant's answer: it reads it or shows it to you. No link to click |

> [!TIP]
> An assistant that runs code may be blocked from reaching your shop. Allow your shop's domain in its network or allowed domains settings: it then sends files without asking you.

## Security log <a id="log"></a>

| Setting | Path | What it does |
|---|---|---|
| Keep a security log | **Security log > Settings > Keep a security log** | Connections, approvals and refusals, kept thirty days. **Yes** by default |
| Also write in PrestaShop's logs | **Security log > Settings > Also write in PrestaShop's logs** | Each event also in **Advanced Parameters > Logs**, without its detail or an IP address. **No** by default: PrestaShop never empties those logs |
| Keep the history of changes | **Security log > Settings > Keep the history of changes** | What each tool changes is kept thirty days with the values it replaced, so it can be undone. **Yes** by default. **No**: nothing is kept, nothing can be undone |

> [!WARNING]
> **Empty the log** also empties the history of changes, after a confirmation: nothing an assistant changed before can be undone afterwards.

### History of changes <a id="history"></a>

Every change an assistant makes is a line of the log, with an eye at the end.

![Shop Parameters > MCP server > Security log](images/en/20-log.png)

1. Click the **eye** of a line.
2. Read what changed: the object, the field, its value **Before** and **After**.
3. Click **Undo** to take the call back, with every change it made.

![The window of a call](images/en/21-call.png)

| Column | What it says |
|---|---|
| Object | What was changed: a product, a supplier, a setting |
| Action | **Added**, **Changed** or **Deleted** |
| Field, Before, After | The value replaced and the new one |
| Status | **In place**, **Undone** with its date, or why it cannot be undone |

| Button | What it does |
|---|---|
| Undo | Takes the call back: every change it made, at once |
| Repeat | Shown once the call is undone: puts its changes in place again |

Everything a tool changes can be undone: a setting, an order with its lines and its stock, a deleted category, a logo or a picture, the files of a module replaced by a new version.

Some lines say **Stays**: an e-mail that left, a line of the log. Undoing the call takes back everything else and leaves them.

![A call that sent an e-mail: the message is undone, the e-mail stays](images/en/22-call-stays.png)

A file is shown by its path and its size: a logo, a picture, `robots.txt`.

What an undo leaves, and what to do then:

| What stays | What to do |
|---|---|
| A value changed again since: the newer value is kept | Undo the later change first, or type the value yourself |
| An e-mail that was sent: the line says **Stays** | Send a correction to the customer |
| A deleted customer: passwords are never kept | Switch an account off instead of deleting it: that can be undone. A deleted customer signs up again |
| A deleted employee or webservice key | Create it again, with a new password or key |
| A file over 64 MB, or a call that touches more than 256 MB or 5,000 files: the line gives the size | Put it back from the backup of your shop |
| What a call changed past its first 1,000 changes: a last line says it was not kept | **Undo** takes back the 1,000 kept. Put the rest back by hand or from the backup of your shop |
| A change written in bulk: the line shows the statement, not the values | Type the values yourself, or put them back from the backup of your shop |
| A payment made at the payment provider | Refund it there |

> [!NOTE]
> Passwords and keys are never kept in the history. When a customer is deleted, what the history held about them goes too.

You can also ask your assistant: *"What did you change today?"*, *"Undo the last price change."*

## Employee rights <a id="rights"></a>

An assistant gets the rights of the employee who connected it. Nothing more.

![Team > Permissions](images/en/access-permissions.png)

**Team > Permissions** > the profile ① > tick what it may do ②.

## Connect an assistant <a id="connect"></a>

> [!NOTE]
> First: **Shop Parameters > MCP server > Connected assistants > Settings > Consent page > Yes > Save**. While it is off, the assistant gets a "page not found".

### Step 1 - Add the address to your assistant

Paste the address from **Configuration > Address to give to your assistant**. Where to paste it, in each assistant's own documentation:

| Assistant | Type | Documentation |
|---|---|---|
| Claude (web, desktop, mobile) | Chat | [Custom connectors](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) |
| ChatGPT | Chat | [Developer mode and MCP apps](https://help.openai.com/en/articles/12584461) |
| Mistral | Chat | [Configuring a custom connector](https://help.mistral.ai/en/articles/393572-configuring-a-custom-connector) |
| Dust | Team chat | [Adding an MCP server](https://docs.dust.tt/docs/remote-mcp-server) |
| Claude Code | Command line | [Connect Claude Code to tools via MCP](https://code.claude.com/docs/en/mcp) |
| Codex (OpenAI) | Command line | [Model Context Protocol](https://developers.openai.com/codex/mcp) |
| Gemini CLI (Google) | Command line | [MCP servers with Gemini CLI](https://geminicli.com/docs/tools/mcp-server/) |
| GitHub Copilot CLI | Command line | [Adding MCP servers](https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers) |
| Cursor | Code editor | [Model Context Protocol](https://cursor.com/docs/context/mcp) |
| VS Code (GitHub Copilot) | Code editor | [Add MCP servers in VS Code](https://code.visualstudio.com/docs/copilot/customization/mcp-servers) |
| Windsurf (Devin Desktop) | Code editor | [MCP servers](https://docs.devin.ai/desktop/devin-local/customizations#mcp-servers) |
| Zed | Code editor | [Model Context Protocol](https://zed.dev/docs/ai/mcp) |
| n8n Cloud | Automation | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| n8n self-hosted | Automation | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| Make | Automation | [MCP Client](https://apps.make.com/c5ZhYquO55e90hoCJ0rzt) |

### Step 2 - Sign in

![The sign-in page](images/en/08-signin.png)

Check **Answers will be sent to** first: it must be your assistant (`claude.ai`, `chatgpt.com`...).

E-mail ①, password ②, **I'm not a robot** ③, **Sign in** ④.

> [!TIP]
> 5 failures from one address, or 10 on one account: blocked 15 minutes.

### Step 3 - Type the code

![The e-mail](images/en/10-mail-code.png)

![The code page](images/en/09-code.png)

Code from the e-mail ①, **Verify** ②. No e-mail: check the spam, then **Send a new code** ③ (after 30 s, then 45 s, 3 codes max).

> [!NOTE]
> On a test shop, **Connected assistants > Settings > Code by e-mail on the consent page > No** skips this step: no code is asked for. Leave it on **Yes** on a shop open to customers: off, a stolen password is enough to connect an assistant.

### Step 4 - Allow

![The consent page](images/en/11-consent.png)

Check the address ①, read the permissions ②, **Allow the connection** ③.

An e-mail confirms the connection:

![The e-mail sent for each connection](images/en/12-mail-new.png)

### Step 5 - Close the page again

**Shop Parameters > MCP server > Connected assistants > Settings > Consent page > No > Save**. The assistant keeps working.

## AI providers <a id="providers"></a>

The companies whose AI you use, or the AI of your own computer. Each one is
added once: the built-in assistant, the chatbot and the memory then choose
among them, each on its own page, without depending on one another.

![Shop Parameters > MCP server > AI providers](images/en/28-providers.png)

| Item | Path | What to do |
|---|---|---|
| Add a provider ① | **AI providers > Add an AI provider** | Pick the company, paste your API key, **Save**: the key is tested at once |
| Use your computer ② | **AI providers > Use the AI of your computer** | Follow the steps on the screen, with O'So AI Relay |
| Name | **AI providers > Edit > Name** | Optional. Useful with two keys of the same company |
| Test | The arrow beside **Edit > Test the key** | Asks the provider again, and reads its models |
| Remove | The arrow beside **Edit > Remove** | Refused while something uses it: choose another one there first |

What the **Key** column says:

| Mark | What it means |
|---|---|
| **Works** | The provider took the key the last time it was asked |
| **Key refused** | It did not: nothing answers with this provider until you type another key |
| **Not tested yet** | It never answered: test it again |
| **Online** / **Offline** | Your computer: whether O'So AI Relay runs there |

Where to get an API key:

| Provider | API key |
|---|---|
| Claude (Anthropic) | [console.anthropic.com/settings/keys](https://console.anthropic.com/settings/keys) |
| ChatGPT (OpenAI) | [platform.openai.com/api-keys](https://platform.openai.com/api-keys) |
| Gemini (Google) | [aistudio.google.com/apikey](https://aistudio.google.com/apikey) |
| Mistral | [console.mistral.ai/api-keys](https://console.mistral.ai/api-keys) |
| DeepSeek | [platform.deepseek.com/api_keys](https://platform.deepseek.com/api_keys) |
| Grok (xAI) | [console.x.ai](https://console.x.ai) |
| Cohere | [dashboard.cohere.com/api-keys](https://dashboard.cohere.com/api-keys) |
| Ollama, LM Studio (on your computer) | No key: **Use the AI of your computer**, with [O'So AI Relay](https://github.com/novalo-dev/Somcp-Relay) |

## Built-in assistant <a id="builtin"></a>

A chat at the top right of every back office page.

![The built-in assistant](images/en/chat.png)

**Assistant** ①, pick the shop ②, type your question and send ③.

A prompt, picked from the suggestions or the **+** of the field, starts a usual
job. When it needs details, such as a period, its fields open above your
message: fill them in, then send. The ones marked optional can stay empty.

A line under a message says when something went wrong:

| Line | What to do |
|---|---|
| **Not sent.** | **Retry** sends the message and its files again, **Edit** puts them back in the field |
| **No answer.** | **Retry** asks for the answer again. Your message is not sent twice |

You can speak instead of typing: click the microphone beside the send button,
speak, click it again to stop. What you say is written in the field, and you
send it yourself. It shows where your browser can do it (Chrome, Edge, Safari,
not Firefox); the module records nothing.

A super administrator can ask the assistant to read the settings of the
module, those of the page **Chatbot** included, and to change them, each
change after his approval.

![Shop Parameters > MCP server > Built-in assistant](images/en/16-builtin.png)

| Item | Path | What to do |
|---|---|---|
| Add an assistant ① | **Built-in assistant > Your assistants > Add an assistant** | Pick one of your [AI providers](#providers) and its model |
| Employees allowed ② | **Built-in assistant > Settings > Employees allowed to use the built-in assistant** | Leave, or pick a profile |
| Monthly cap ③ | **Built-in assistant > Settings > Monthly cap, all assistants** | Tokens per month, 0 = no cap |

### Scheduled tasks <a id="tasks"></a>

The built-in assistant runs its scheduled tasks when the host of your shop
calls one address. One address for the shop, whatever the number of tasks.
With several shops, each shop has its own: select the shop at the top of the
back office before you copy it.

| Item | Path | What to do |
|---|---|---|
| Address to call | **Built-in assistant > Scheduled tasks > Address to call** | **Copy**, give it to your host or a cron service |
| Line for a crontab | **Built-in assistant > Scheduled tasks > Line for a crontab** | **Copy**, paste it in the crontab of your server |
| Call every | **Built-in assistant > Scheduled tasks > Call every** | 5, 10, 15, 30 or 60 minutes, as set at your host, then **Save** |
| Last call | **Built-in assistant > Scheduled tasks > Last call** | Check the host calls: **Never** until it does |
| New address | **Built-in assistant > Scheduled tasks > Regenerate the address** | The old address stops at once: give the new one to your host |

Each task runs in a conversation of the employee it belongs to, with his
rights only. A task that asks before a change waits for his approval in that
conversation; a task that acts on its own makes the change.

> [!NOTE]
> A task is active and the host has not called for more than three times its
> rhythm: the block and the diagnostic warn you. Check the line of the
> crontab, or the cron service, at your host.

In the chat, ask for the list of your scheduled tasks: you see your own, a
super administrator sees every task of the shop. Ask the assistant to create,
change, pause, resume or delete a task: each change waits on a card for your
approval, with **Manual** or **Auto** to pick. A new task is **Manual** unless
you pick **Auto** on its card. The hour is yours, as your computer reads it:
a task set on another clock names it beside its hour, for example **(Asia/Tokyo)**.

**Scheduled tasks**, under **New conversation** in the chat's menu, opens the
list of your tasks without opening a conversation:

| Item | What to do |
|---|---|
| **Pause** / **Resume** | Stop a task, or start it again at its next time |
| **Edit** | Opens a new conversation with the request started: complete it and send |
| **Delete** | Confirm, and the task is gone |
| **New task** | Beside the title of the list: a new conversation with the request started |

## Chatbot <a id="chatbot"></a>

A chat on your shop that answers your customers. It has its own provider, its
own model and its own limits: the built-in assistant of your employees changes
nothing to it.

![The chat on the shop](images/en/25-chatbot-shop.png)

### Step 1 - Turn it on

![Shop Parameters > MCP server > Chatbot](images/en/23-chatbot.png)

| Item | Path | What to do |
|---|---|---|
| Turn it on ① | **Chatbot > Chatbot on the shop** | **Yes**, then **Save** |
| Provider and model ② | **Chatbot > Provider and model** | Pick one of your [AI providers](#providers), then its model. **Automatic** takes one of the middle of the range. Without a provider, or when it refused your key, the chat is not on your shop and the page says why |
| Instructions | **Chatbot > Instructions > Edit** | One block per subject, see below |

#### Its instructions <a id="chatbot-instructions"></a>

![Shop Parameters > MCP server > Chatbot > Instructions > Edit](images/en/26-chatbot-instructions.png)

| Block | What to write |
|---|---|
| **Identity** | Who it is: its role, your trade, whether it speaks of itself as he or she. It never passes for a person |
| **Tone** | How it speaks |
| **What to know** | What your pages and your products do not say |
| **What not to do** | What it leaves to your team or never says |
| **Words to avoid** ① | Words or phrases, one per line or between commas. Write each form: *sorry, I apologise* |

The module looks for the words to avoid in each answer, before your customer sees it:

| Setting | What it does |
|---|---|
| **Write the answer again** | **Yes** by default: an answer that holds one of these words is written again without it. **No**: it is shown as it is |
| **Written again by** ② | The provider and the model that write it again. **The provider of the chatbot** until you choose. A small model is enough and costs less |

An answer is written again once at most. When the new one is much longer, or changes a price or a link, the first one is kept. If a word of the list is still there, the module takes its sentence out, or the word alone beside a price or a link: your customer never reads it. *désolé* also stands for *désolée*, *désolés* and *désolées*.

### Step 2 - Choose what it may do

| Item, in **Chatbot > What it may do** ③ | On **Yes** |
|---|---|
| **Shop pages and contact details** | It answers from your own pages, your contact details, the opening hours of your stores and your carriers, with their delays and prices. A store shows as a card with a button to call it |
| **Search the catalogue and show products** | It finds your products and shows them as cards, with the buttons you choose below. It knows their versions, your packs, your reductions, and the discount codes you show in the cart |
| **Read the cart and change it when the customer asks** | It says what the cart holds, adds, changes or takes out a product. It cannot pay or order |
| **Read the orders of a signed-in customer** | A customer who is signed in asks where his order is. Off until you turn it on: what it reads is sent to the provider you chose |

The chatbot knows the page your customer writes from. On the page of a product, he can ask *is this one in stock?* without naming it. A product or an order he may not see is never named to him.

**Chatbot > Buttons of a product card**: tick the buttons you want, put them in your order with the arrows, then **Save**. Until you choose, a card has **Order** and **Add to cart**.

| Button | What it does |
|---|---|
| **Order** | Puts the product in the cart and goes to the checkout |
| **Add to cart** | Puts the product in the cart, the customer stays on the page |
| **View product** | Opens the page of the product |
| **Ask about it** | Asks the chatbot about this product |
| **Tell me when it is back** | Opens the page of a product out of stock, where the customer leaves his e-mail. Needs the module **Mail alerts** |

None ticked: a card only opens the product. A button that would do nothing for a product is left out of its card. Another module can give a product its own button, its texts or its form, such as **Ask for a quote**.

**Chatbot > Choose the version on the card**: on **Yes**, a product in several sizes, colours or other versions is chosen on its card. Nothing is chosen for the customer; once he has, the price, the picture and the buttons are those of his version. On **No**, or beyond 20 versions, the card opens the page of the product.

A product with **Customization** fields asks for them on its card when the customer orders it: his text, or his picture. He can also say the text in the conversation. With more than 6 fields, it is filled in on its page.

![A product in the chat: the version chosen, then a text to print](images/en/31-chatbot-card.png)

### Step 3 - Give it your look

![Shop Parameters > MCP server > Chatbot > Appearance](images/en/24-chatbot-look.png)

**Chatbot > Appearance** shows three models: **Apply** puts one on your shop, **Edit** opens its settings with the chat beside them. A new chatbot starts as the **Pill**.

| Item | Path | What to do |
|---|---|---|
| Look of a model | **Chatbot > Appearance > Edit** | Its colour, its side of the screen and the words of its button |
| Place of the button | **Chatbot > Appearance > Edit > Move up by**, **Move away from the edge by** | Pixels to add when another button of your shop still covers it |
| Name | **Chatbot > Appearance > Name** | The name your customers see at the top of the bubble |
| Line under the name | **Chatbot > Appearance > Line under the name** | The words under its name, in each language: **Automatic assistant** until you change them |
| Icon | **Chatbot > Appearance > Icon** | Pick a drawing or the logo of the assistant that answers, or **Browse** for your own picture: JPEG, PNG, GIF or WebP, 512 KB at most. Yours comes first while you keep it |
| Line at the bottom | **Chatbot > Appearance > Line at the bottom of the chat** | The sentence under the field where your customers write. It must still say that the answers are automatic |

The chat beside the fields shows what you type at once. Each text has the list of your languages beside it. Emptied, it shows the words of the module again.

### Step 4 - Welcome your customers on each page

![Shop Parameters > MCP server > Chatbot > Welcome and questions](images/en/29-chatbot-welcome.png)

A customer who opens the chat on a product has other questions than one who looks at his cart. Each page has its own title, its own sentence and up to four questions, already written in the languages of the module.

1. **Chatbot > Welcome and questions > Page of the shop** ①: pick a page.
2. Change its texts. Click a button of **Words that change by themselves** ② to write a name that follows the page.
3. Look at the chat on the right, then **Save**.

| Page of the shop | Where it shows |
|---|---|
| **All pages** | Every page without texts of its own, and wherever a field of another page is empty |
| **Home page**, **Category**, **Product page**, **Search results** | While the customer looks for a product |
| **Brand**, **Supplier**, **Prices drop**, **New products**, **Best sales** | The other lists of products |
| **Cart**, **Order confirmed**, **Customer account** | Around his order. The account means its home page, the orders, the credit slips, the vouchers and the tracking of an order without an account |
| **Content page**, **Contact page**, **Stores**, **Page not found** | The other pages |

| Word | What takes its place | On |
|---|---|---|
| `{shop}` | The name of your shop | Every page |
| `{product}` | The name of the product | Product page |
| `{category}` | The name of the category | Category, Product page |
| `{brand}` | The name of the brand | Brand, Product page |
| `{supplier}` | The name of the supplier | Supplier |
| `{search}` | The words searched, 64 characters at most | Search results |
| `{page}` | The title of the page | Content page |

A question that names what the page does not have, such as the brand of a product without one, is not shown there.

| Item | Path | What to do |
|---|---|---|
| Signed-in customer | **Chatbot > Welcome and questions > Title for a signed-in customer**, **Birthday message** | Shown on every page. `{firstname}` stands for his first name |

> [!NOTE]
> You had written your own sentence or questions before the pages had theirs? After the update they stay on every page: fill in the pages you want to change.

### Step 5 - Set who gets it, the limits and the messages

| Item | Path | What to do |
|---|---|---|
| Customers | **Chatbot > Limits and team > Customers > Edit** | Per customer group: the chat on or off, **Several requests** on or off, and a limit of tokens of its own |
| Limits | **Chatbot > Limits and team > Limits** | Tokens per conversation, per customer and for the shop over 24 hours, and for the shop per month, 0 = no limit. Until you change them: 50,000, 100,000, 500,000 and none |
| Where the messages go | **Chatbot > Limits and team > Where the messages go** | The contact of Customer Service. A visitor gives an e-mail address first: when its domain does not exist, the chatbot asks him to check it |
| When your team answers | **Chatbot > Limits and team > The chatbot answers again after** | Once your team answered, the chatbot stays silent and each message goes to your team, for this long |
| Privacy policy | **Chatbot > Limits and team > Privacy policy** | The page the bubble links to, or **No link** |

A customer can speak instead of typing: the microphone beside the send button writes what he says, until he clicks it again or says nothing for a minute, and he sends it himself. It shows where his browser can do it (Chrome, Edge, Safari, not Firefox); the module records nothing.

The chat never shows during the checkout, nor where a customer signs in or fills in his details, his addresses or a return. Its
tokens count in its own limits, never in the cap of the page **Built-in
assistant**. Once a limit is reached, it tells your customer it cannot answer more today and links
your contact page.

### Read the conversations

**Chatbot > Conversations** lists the 100 most recent, with their tokens. The eye of a line opens one, **See the thread** opens its thread in Customer Service: the message there is a summary, and **See the conversation with the chatbot** shows the whole as the customer saw it.

![A conversation, with an answer written again](images/en/27-chatbot-conversation.png)

An answer that was written again shows both: what your customer read, and the first answer. He never sees that one.

A request about an order of a signed-in customer is filed on that order: you find it in the messages of the order too.

| Who writes | What he finds again |
|---|---|
| A signed-in customer | His conversation, on any device |
| A visitor | His conversation, until he closes his browser. When he signs in, it goes with him into his account. What your team answers reaches him at the e-mail address he gave |

#### One request or several <a id="chatbot-requests"></a>

![Shop Parameters > MCP server > Chatbot > Limits and team](images/en/30-chatbot-customers.png)

**Chatbot > Limits and team > Customers > Edit > Several requests** decides it for each customer group ①:

| On | What a customer of the group has |
|---|---|
| **No**, until you change it | One conversation. When it reaches **Tokens per conversation**, his next message opens the following one by itself |
| **Yes** | **New request** starts another beside the one he has, and **My requests** lists them all |

A customer who already has several keeps **My requests** on **No**: he still reads what your team answered.

> [!NOTE]
> A conversation of the chatbot is kept twelve months after its last message, then deleted: **Chatbot > Limits and team > Keep the conversations** chooses less (1, 3 or 6 months). A customer's conversations are erased with his account.

## PrestaShop's MCP server <a id="official"></a>

With PrestaShop's own MCP server module (`ps_mcp_server`) installed, the tools and prompts of O'So MCP Server are offered there too, under **O'So MCP Server**: seven tools, which search and run all the others, and the prompts.

1. **Shop Parameters > MCP server > Connected assistants > Settings > Account for PrestaShop's MCP server**: pick the account the tools act as, then **Save**. Until you change it, it is the first account of the shop.
2. In that module, add the people who may connect, on its **Members & permissions** page. They need not be employees.
3. Connect the assistant to that module, as its own guide explains.

> [!WARNING]
> Everyone that module lets in acts as the account you picked. Pick one with only the rights they need.

| What | Where | Note |
|---|---|---|
| Which account | **Connected assistants > Settings > Account for PrestaShop's MCP server** | The tools get its rights, as in **Employee rights**. **None**: every tool refused there |
| All the tools at once | The line of O'So MCP Server in that module | On or off |
| One tool | **Tools and prompts > Available tools > Connected assistants** | Switched off here, refused there too |
| One prompt | **Tools and prompts > Available prompts > Connected assistants** | Switched off here, refused there too |
| Read only | The **Viewer** role of that module | Searches and reads, changes nothing |
| Files | - | Given as an address valid 15 minutes, never attached |

> [!NOTE]
> Install the two modules in any order: that module finds O'So MCP Server either way. If O'So MCP Server is missing from its **Modules & features** page, run the discovery again from its **Developer options** page.

## For a developer <a id="developer"></a>

Another module can publish its own tools and prompts through O'So MCP Server, and add to the chatbot of the shop. It keeps its own logic: O'So MCP Server takes care of the protocol, the connection, the consent page, the rights, the log and your switches.

There are two ways, and a module uses one: a module subscribed to the hooks below is read by its hooks alone. In both, the module names no class of O'So MCP Server. The whole contract, with a working example of each way, is in [Extending somcp from your own module](https://github.com/novalo-dev/Prestashop-MCP-Server/blob/main/docs/EXTENDING.md).

### With PHP attributes <a id="attributes"></a>

A module that answers `isMcpCompliant()` and marks public methods of its `src/` folder with `#[PsMcpTool]` or `#[PsMcpPrompt]` has nothing to add. These are the attributes of PrestaShop's own MCP server: the same declaration serves both servers, from PrestaShop 8.2.

    #[PsMcpTool(
        name: 'count_orders_by_status',
        title: 'Count orders by status',
        description: 'Count the orders of the shop that have a given status.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true),
        meta: [
            'mcp/permission' => ['view', 'AdminOrders'],
            'mcp/scopes' => ['orders.read' => 'Count the orders of this shop by status'],
            'mcp/domain' => 'Modules.Mymodule.Admin',
        ]
    )]
    public function countOrdersByStatus(int $statusId): string

The tool is published under the name of the module folder, a dash, then its own name: `mymodule-count_orders_by_status`. What the attribute has no place for goes in its `meta`:

| `meta` key | On | What it says |
|---|---|---|
| `mcp/permission` | Tool, prompt | The right of the back office the tool asks for: `['edit', 'AdminOrders']`. Without it, a right on the Modules page |
| `mcp/scopes` | Tool, prompt | The permissions shown on the consent page, as name to label |
| `mcp/files` | Tool | `true` when the tool takes a file |
| `mcp/domain` | Tool, prompt | The translation domain of its texts, such as `Modules.Mymodule.Admin` |
| `mcp/tools` | Prompt | The tools the prompt uses |
| `mcp/icon` | Prompt | Its icon |

`readOnlyHint: true` marks a tool that only reads, `openWorldHint: true` one that reaches a service outside the shop.

### With hooks <a id="hooks"></a>

The module registers the hooks it needs at install, and each method returns a plain array. Nothing is called when O'So MCP Server is not installed, and the install order does not matter.

| Hook | What the module returns |
|---|---|
| `actionSomcpRegisterTools` | Its tools, and the permissions they ask for: `['scopes' => [...], 'tools' => [...]]` |
| `actionSomcpRegisterPrompts` | Its prompts: `['prompts' => [...]]` |
| `actionSomcpChatbotTools` | Tools for the chatbot of the shop. Any visitor can make it call them: give it only what a visitor may do on your own pages |
| `actionSomcpChatbotCardButtons` | The buttons of a product in the chat, for a booking, a subscription or a quote |
| `actionSomcpChatbotCardBlocks` | Blocks on the card of a product: a text, a list or a form, as data, never as markup |
| `actionSomcpChatbotCardSubmit` | Receives the form of a block, once its values were checked |

The methods of the two first hooks must be declared `: array` and return the array: a method that returns nothing publishes nothing.

### Check your module <a id="developer-check"></a>

1. Click **Find compatible modules** in **Tools and prompts > Settings**: your module is named and has its card, and **Manage tools** lists its tools.
2. Read the **Security log**: no line `tool_declaration_refused`, `prompt_declaration_refused`, `tool_schema_refused` or `tool_result_refused` names your module.
3. Start a new conversation in your assistant: your tools are listed, and your prompts are in its menu.

## Troubleshooting <a id="troubleshooting"></a>

| Problem | Fix |
|---|---|
| The assistant gets "page not found" | **Connected assistants > Settings > Consent page > Yes** |
| "Too many attempts" | Wait 15 minutes |
| No code by e-mail | Spam folder, then **Advanced Parameters > E-mail**, then **Security log** (`code_mail_failed`). On a test shop: **Connected assistants > Settings > Code by e-mail on the consent page > No** |
| Connection fails | **Configuration > Run the diagnostic** |
| Self-hosted n8n refused | **Connected assistants > Settings > Only allow these return addresses**: add its host name |
| Assistant stopped after 30 days unused | Connect it again |
| O'So MCP Server missing from PrestaShop's MCP server | That module's **Developer options**: run the discovery again |
| PrestaShop's MCP server: "No back office account is chosen" | **Connected assistants > Settings > Account for PrestaShop's MCP server**: pick an active account |

![After too many attempts](images/en/18-blocked.png)

## Updates and support <a id="support"></a>

![Shop Parameters > MCP server > Help and updates](images/en/17-help.png)

| Item | Path | What to do |
|---|---|---|
| Check for new versions ① | **Help and updates > Updates > Check for new versions** | **Yes**: the module asks novalo.fr once a day for the latest version and the lists its pages show, such as the contributors. **No**: nothing is asked |
| Check now ② | **Help and updates > Updates > Check now** | When a version is out: **Download the zip**, then [Installation](#installation) |

### Need help? <a id="help"></a>

At the end of **Help and updates**, **Need help?** gathers the ways to an answer.

| Item | What it does |
|---|---|
| **Report a problem or an idea** | Opens GitHub, where the module is built in the open |
| **Documentation** | The documentation of the version you have installed |
| **Source code** | The code of the module on GitHub |
| The line with **Copy** | The versions of the module, of PrestaShop and of PHP: paste it into your message |

1. Say which page you were on and what you did.
2. Say what you expected, and what happened instead.
3. Give the exact wording of the error message, or a screenshot.

Messages on GitHub are public: never paste a key, a password, the address of your back office or the details of a customer.

Uninstalling deletes every connected assistant and token.

# Contributing

<div align="center">

[![Stars](https://img.shields.io/github/stars/novalo-dev/Prestashop-MCP-Server?style=flat&logo=github&label=Stars)](https://github.com/novalo-dev/Prestashop-MCP-Server/stargazers)
[![Forks](https://img.shields.io/github/forks/novalo-dev/Prestashop-MCP-Server?style=flat&logo=github&label=Forks)](https://github.com/novalo-dev/Prestashop-MCP-Server/forks)
[![Contributors](https://img.shields.io/github/contributors/novalo-dev/Prestashop-MCP-Server?style=flat&logo=github&label=Contributors)](https://github.com/novalo-dev/Prestashop-MCP-Server/graphs/contributors)
[![PRs welcome](.github/badges/prs.svg)](CONTRIBUTING.md)

</div>

Thanks for looking. somcp is built for PrestaShop developers by PrestaShop
developers, and the most useful contributions are the ones listed in
[ROADMAP.md](ROADMAP.md): the shop from A to Z, tests, clients,
languages.

Before anything large, open an issue or comment on an existing one, so we agree
on the shape before you spend an evening on it. For a new tool, use the
**New tool** issue template.

By taking part you agree to the [code of conduct](CODE_OF_CONDUCT.md).

Before your first pull request is merged, you sign the
[Contributor License Agreement](CLA.md). You keep the copyright on what you
write; the agreement lets the maintainer distribute it under the project's
license, and under another license, commercial included, if the project needs
it later. The CLA Assistant bot posts the link on your pull request: you sign
once, in a few seconds, with your GitHub account.

---

## How the module works

- **Serves MCP from inside PrestaShop.** No separate service, no Node process.
  The endpoint is a module front controller.
- **Runs its own OAuth 2.1 authorization server**: discovery documents (RFC 9728
  and RFC 8414), PKCE S256, dynamic client registration and client ID metadata
  documents, refresh token rotation with reuse detection. Tokens are stored
  hashed and bound to the shop they were issued for.
- **Uses PrestaShop permissions as they are.** An employee connects an assistant
  on their own behalf: they sign in with their back office account on the
  shop's authorization page, type the code e-mailed to them, and approve what
  it may do. The assistant
  then holds exactly that employee's rights: each tool is tied to a back office
  page and one of the four rights PrestaShop already manages, `view`, `add`,
  `edit` or `delete`.
- **Supports multistore natively.** Each shop has its own address, its own
  tokens and its own settings with the usual inheritance. An employee only
  reaches the shops they are attached to.
- **Lets any module publish tools and prompts** through two hooks, by returning
  arrays, or with the `#[PsMcpTool]` and `#[PsMcpPrompt]` PHP attributes. No
  dependency on somcp's classes, so those modules still pass the Addons
  validator. Four more hooks open the chat of the shop to a module: the buttons
  of a product, blocks and a form on its card, and tools for the chatbot. See [docs/EXTENDING.md](docs/EXTENDING.md).
- **Offers its tools and prompts to PrestaShop's own MCP server**
  (`ps_mcp_server`), which reads them from `src/PsMcpServer/`: the seven tools of
  compact mode, whose search and runners reach every other tool, and the
  prompts of `prompts/`, written by `dev/ps-mcp-server.php`, as the back office
  account chosen in the settings.
- **Has a built-in assistant in the back office.** A chat button at the top
  right of every page opens a conversation with the AI the merchant connected
  with their own API key: [Claude](https://console.anthropic.com/settings/keys),
  [ChatGPT](https://platform.openai.com/api-keys),
  [Gemini](https://aistudio.google.com/apikey),
  [Mistral](https://console.mistral.ai/api-keys),
  [DeepSeek](https://platform.deepseek.com/api_keys),
  [Grok](https://console.x.ai) or
  [Cohere](https://dashboard.cohere.com/api-keys) - each link opens the page
  where that provider gives out keys - or with an AI running on the merchant's
  own computer, such as Ollama or LM Studio, linked through
  [O'So AI Relay](https://github.com/novalo-dev/Somcp-Relay) with no key and
  nothing opened on their network. It uses the same tools, with the rights of the employee
  signed in, and asks for approval before any change. Several assistants can
  share the work by role. Each conversation can switch on deep thinking
  (Claude, Gemini, OpenAI's reasoning models) and web search (Claude and
  Gemini on their own, the others through one of them), and switch the
  memory off, from the **+** menu. It knows the module it belongs to, and
  for super administrators reads and, after approval, changes its settings.
  Runs on [Neuron AI](https://github.com/neuron-core/neuron-ai).
- **Speaks both eras of the protocol** from one endpoint: the stateless
  `2026-07-28` revision, with questions in the middle of a call, and the
  `2025-11-25`, `2025-06-18` and `2025-03-26` revisions.

## Security model

- **OAuth 2.1 with PKCE (S256 only).** Authorization codes live 60 seconds,
  access tokens one hour and refresh tokens thirty days by default, both
  configurable. Refresh tokens rotate; presenting an old one revokes the grant.
- **Scopes** say what an assistant may do: `mcp.access` to connect,
  `mcp.orders.read`, `mcp.orders.write`, `mcp.catalog.read`, `mcp.catalog.write`,
  `mcp.stock.read`, `mcp.stock.write`, `mcp.customers.read`, `mcp.customers.write`,
  `mcp.seo.read`, `mcp.seo.write`, `mcp.stats.read`, `mcp.content.read`, `mcp.content.write`,
  `mcp.modules.read`, `mcp.modules.write`, `mcp.modules.upload`,
  `mcp.appearance.read`,
  `mcp.appearance.write`, `mcp.system.read`, `mcp.system.write`,
  `mcp.sales.read`, `mcp.sales.write`, `mcp.declared.read`,
  `mcp.declared.write`. Other
  modules
  declare their own scopes rather than borrowing these; a module's tool that
  names none gets `mcp.declared.read` or `mcp.declared.write`.
- **Back office rights** are checked on every call, against the employee's
  current profile, and the shop always comes from the token, never from the
  request.
- **The authorization page is off by default** (**Connected assistants >
  Settings > Consent page**): off, it is the shop's 404. Signing in there takes the
  password, an anti-robot check and a 6-digit code e-mailed to the employee,
  with failures counted per address and per account.
- **Redirect URIs** must be `https`, or `http` on loopback. The merchant can
  restrict them to a list of hosts, and restrict which profile may grant
  access.
- **Every connection can be withdrawn** from the settings, and every refusal is
  written to a security log that never contains a token or a secret.

Found a vulnerability? Please do not open an issue: see [SECURITY.md](SECURITY.md).

## Documentation

- [docs/guide/en.md](docs/guide/en.md): the guide of the module for
  merchants - requirements, installation, configuration, connecting an
  assistant and the built-in assistant. The PDF a release carries is built
  from it (`dev/guide/build.py`). `fr.md`, `es.md` and `de.md` beside it are
  the same guide in French, Spanish and German, each with the labels of its
  catalogue and the pictures of `docs/guide/images/<iso>/`: a change to one
  is made in the four.
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): how a request travels through
  the module, OAuth, MCP, multistore, data.
- [docs/EXTENDING.md](docs/EXTENDING.md): publish tools and prompts from your
  own module, with a complete [example module](docs/example/mymodule)
  for the hooks and [another](docs/example/mymcpmodule) for PHP attributes.
- [docs/TOOLS.md](docs/TOOLS.md): the conventions every tool follows, and each
  tool in detail.
- [CHANGELOG.md](CHANGELOG.md): what each release changed, and what waits
  under Unreleased for the next one.
- [llms.txt](llms.txt): what the module is and where its documentation lives,
  for the AI assistants and answer engines that read the repository. It gives
  the number of tools and prompts and links every chapter of the guide: a change to any
  of those updates it in the same commit.

## Where to help

The protocol layer, OAuth and permissions are in place. What the module needs
now is reach: more of PrestaShop exposed as tools, more clients tested, more
languages. [ROADMAP.md](ROADMAP.md) lists concrete pieces of work, and
this guide explains how to set up, what a pull request
needs, and which contributions fit.

---

## Set up

You need a PrestaShop 8 and, ideally, a PrestaShop 9, reachable over HTTPS: an
MCP client connects from the outside.

1. Run a shop with the official images, for example
   `prestashop/prestashop:8.0.0-8.1` and `prestashop/prestashop:9.0-8.1`, with
   a MySQL container next to each.
2. Give it a public HTTPS address with a tunnel (`cloudflared tunnel --url
   http://localhost:8080`, or `ngrok http 8080`), set that domain as the shop
   domain, and enable friendly URLs.
3. Clone this repository into `modules/somcp` (the folder name matters), run
   `composer install` in it for Neuron AI, which runs the built-in assistant,
   and install the module. Or, on PrestaShop 9, from the shop's root folder,
   add the clone as a Composer path repository and `composer require
   novalo/prestashop-mcp-server`: `composer/installers` puts it in
   `modules/somcp` and its dependencies in the shop's `vendor/`. PrestaShop 8
   cannot take it this way: packages of its core declare PHP 8.0 at most.
4. Press **Run the diagnostic** in the module settings: every line green means
   a client can connect, and that the sign-in page shows the module's own form.
5. Before connecting a client, turn on **Connected assistants > Settings >
   Consent page**.
   The code asked after the password is e-mailed to the employee, so the shop
   has to send e-mail (**Advanced Parameters > E-mail**).

A local shop needs a public HTTPS address for an MCP client to reach it: the
tunnel of step 2 is that address.

Versions are the releases published on GitHub. Between two releases, `main` may
change the database schema; the upgrade for existing shops is written when the
next release is published, so on a development shop, reinstall the module when a
pull request says its schema changed.

Development tools live apart from the module, so they never touch its
`vendor/` folder:

```bash
composer install --working-dir=dev/tools
```

## Checks

CI runs all of these on every pull request, in four workflows with a badge
each on the README: **PHP tests**, **Security**, **Integration** and **UI
tests** (a real browser through the module's back office pages). A pull
request into `main` merges only once every job of all four is green; Integration
and UI report that through one job each, **Integration passed** and **UI
passed**, so their matrices can change without touching the branch rules. Run
them before pushing:

```bash
# PrestaShop coding standard
dev/tools/vendor/bin/php-cs-fixer fix --dry-run --diff

# Static analysis, against a PrestaShop folder
_PS_ROOT_DIR_=/path/to/prestashop dev/tools/vendor/bin/phpstan analyse -c phpstan.dist.neon

# Every construct, function and class available from PHP 8.1 up
dev/tools/vendor/bin/phpcs -p -s --standard=dev/tools/phpcompatibility.xml

# The archive as it ships, held to the Addons rules: index.php in every
# folder, no hidden file but .htaccess, no file at the root that ROOT_FILES
# does not list, no forbidden file type, no eval or process call,
# the request read through Tools::getValue(), config.xml matching somcp.php,
# the logo
dev/package/build.sh /tmp/pack && php dev/package/addons-check.php /tmp/pack/somcp

# Every visible string in the four languages
php .github/scripts/check-translations.php .

# Every tool in the README, its entry, its scope, the CHANGELOG and a prompt,
# linked only to tools that exist, every list read page by page answering
# returned and every list read whole answering count, every text filter of a
# list read by SomcpTool::textFilter(), every refusal built by
# SomcpTool::refused(), and the counts of llms.txt up to date
# (add --write to put the counts in; the README badges count by themselves)
php .github/scripts/check-tools.php .

# Every module shipped with PrestaShop that a tool works on named through
# SomcpNativeModules and declared by the tool, the table of
# docs/ARCHITECTURE.md and the line of llms.txt up to date (add --write to
# put them in)
php .github/scripts/check-native-modules.php .

# What that list says each of those modules holds, against the ones of a
# shop, and a tool refused when one of them lost a column: needs a shop
# running the module of this checkout
php dev/shop-tests/native-modules.php /path/to/prestashop

# Every table shop-scoped, no merchant setting stored globally, every field of
# the settings pages under its box "Value of its own here"
php .github/scripts/check-multishop.php .

# src/PsMcpServer/CompactTools.php and Prompts.php, the seven tools of compact
# mode and the prompts of prompts/ as PrestaShop's own MCP server reads them,
# as they describe themselves: needs a shop running the module of this
# checkout. The Integration job runs it on each version it tests; without
# --check, it writes the files. A change to those seven tools, to compact mode or
# to the title, description or arguments of a prompt changes them. It refuses
# a tool or a prompt that would put more than 80 characters on that server's
# page: give it a line in SomcpPsMcpServer::PAGE_LINES
php dev/ps-mcp-server.php /path/to/prestashop --check

# No method of the core that needs the back office's container called outside
# SomcpBackOffice::asBackOffice(): the MCP endpoint has no such container, and
# the call ends on "get() on null" at the merchant's. Needs the sources of a
# PrestaShop; the Integration job runs it against each version
php .github/scripts/check-backoffice.php . /path/to/prestashop

# Every PHP, JS, CSS and template file with the module's licence header
# (add --fix to write it into the files that lack it, then commit)
php .github/scripts/check-headers.php .

# Nothing loaded from another site: every script, style sheet, font and image
# of the pages and e-mails is shipped in the module (no output means none)
grep -rnE "(<script[^>]*src=[\"']?|<link[^>]*href=[\"']?|@import[[:space:]]+(url\()?[\"']?|url\([[:space:]]*[\"']?)(https?:)?//" \
  views/ mails/ --include=*.tpl --include=*.css --include=*.js --include=*.html
```

The **Security** workflow runs these, which you can run too:

```bash
# Semgrep: its PHP rules and the module's own (pip install semgrep)
semgrep scan --metrics=off --config p/php --config dev/security/semgrep.yml \
  somcp.php classes controllers src tools views config prompts

# Psalm taint analysis, from every tool's arguments and every request read
# (psalm.phar from the Psalm releases on GitHub)
php dev/security/make-entry.php && (cd dev/security && php psalm.phar --taint-analysis)

# Gitleaks, over the whole history
gitleaks git .
```

A finding is fixed, not silenced: escape with `pSQL()` or cast, print with
`|escape`, and never commit a key. If one is truly a false positive, say why
in the pull request before adding any `nosemgrep` or `@psalm-suppress`.

The shop test also checks permissions: every tool is refused to an employee
whose profile has no right, to an account that does not exist and to a token
without its scope. Only five tools may skip `SomcpTool::acts()`:
`somcp_ping`, which reads no shop data, `somcp_upload_file` and
`somcp_download_file`, which check the rights of what they reach in their
handler, and `somcp_list_history` and `somcp_undo_call`, which show an account
its own calls and undo one with the rights of the tool that made it.

On the three releases that are attacked, the workflow then plays the
scenarios twice more with `dev/shop-tests/history.php`, on the database as the
install left it. Each tool that changes the shop is called, its line read in
the journal with the changes the history kept, and undone as a whole. The
second pass adds `--batch` and sends each call
through `somcp_run_write_batch`, the runner of compact mode, which must leave
the same line and come back the same way. A new tool needs nothing more than
its scenario to be covered by both.

`dev/shop-tests/history-files.php` then plays the writes no scenario can: a
file too large for the database, a folder moved into the shop as a whole as
an uploaded module is, a folder replaced by another, an archive unpacked, the
files a command writes. After each undo the folder must hold what it held
before, byte for byte.

Everything a tool changes must be undone, so these runs fail on a call that
cannot be undone right after it was made, on an undo that does not give back
every value, every row and every file, and on a tool that answers
`"changed": true`, `"created": true` or `"deleted": true` while the history
saw nothing. `run.php` checks that last rule too, on every pair of the
matrix: each of its calls goes through the history. When your tool writes a
file, write it with PHP's own file functions and it is kept and put back
with nothing to declare.

Shops update in place, so once the module is uninstalled the workflow
installs the last release, replaces its files with those of the commit and
plays the files of `upgrade/` newer than that release, as PrestaShop does.
`dev/shop-tests/upgraded.php` then compares the shop with what the fresh
install left: the same hooks, tables, columns, keys, menu entries and access
rights. It does it again with the files only dropped, no script called: the
first page of the back office has to finish the update. A hook, a table or a page added without its upgrade fails here; say
so in your pull request, and the maintainer writes the upgrade.

The **Integration** workflow installs every published PrestaShop 8 and 9, with each PHP version
that release accepts, runs PHPStan against that release on that PHP, and
calls every tool there through
`dev/shop-tests/run.php`, following its scenario in
`dev/shop-tests/scenarios/`. Each call says what it expects: `ok`, `error`
(the tool answers with `isError`), `input` (the tool asks the client first) or
`any` (a write whose outcome depends on the demo data), and optionally
`contains`, text the answer must hold, and `lacks`, text it must not hold
(a secret that must stay out of the answer). A notice raised from a file of the
module fails the call too. PrestaShop 8 also runs on PHP 8.2 and later, which
it does not support: those runs report without failing CI.

On one shop, a query that forgot the shop answers the same as one that did
not. So each of those installs then gets a second shop, and
`dev/shop-tests/multishop.php` plays both: every box **Value of its own here**
on its own, the conversations, the scheduled tasks and the tokens of the
module, an order, a customer and a product of one shop asked for from the
other, and every tool that reads and needs no argument. The shop it adds is
taken away at the end.

`dev/shop-tests/chatbot-card.php` follows a product from its card in the chat
to the cart: the version the customer chooses, a product made for him, and the
tools, the blocks and the form another module brings. No call leaves for an AI
provider: what a model makes of it is tried by hand.

Three of those pairs - the oldest PrestaShop 9, one in the middle and the
newest, marked `composer` in the matrix - install the module with
`composer require novalo/prestashop-mcp-server` from the shop's root instead of
from the zip, the package built by `git archive` as GitHub serves it. A
dependency that no longer fits beside the core's own fails there. PrestaShop 8
is not among them: packages locked by its core declare PHP 8.0 at most, so
Composer refuses the module there, and it installs from the zip.

The **PHP tests** workflow also runs PrestaShop's own PHPStan action, the
one PrestaShop's modules use, on PrestaShop 8.2 and 9.0: it checks out the
PrestaShop sources, analyses with the PHPStan version they lock and reads
`phpstan-module.neon`, the settings `phpstan.dist.neon` shares. Write those
settings so PHPStan 1 and 2 both read them: ignore an error by its message,
not by its identifier. A rule of `dev/package/addons-check.php` that an
exception needs, such as a superglobal read directly, takes the file and the
reason in that script, never a blanket skip.

The **PHP tests** workflow also lints every file on PHP 8.1 to 8.4 and compiles `config/services.yml`
with the Symfony versions of PrestaShop 8 (4.4) and 9 (6.4), with and without
what PrestaShop 9 adds. That last check exists because a service asking for a
PrestaShop 9 class once took the whole PrestaShop 8 back office down.

---

## Rules of the code

- **PHP 8.1, PrestaShop 8.0.0 to 9.x.** No PrestaShop 9 class in a type hint, a
  constructor or a `use` that runs on 8. Check `method_exists()` or
  `class_exists()` where the two differ, and say why in a comment.
- **Comments in English, saying why.** The reader can see what the line does.
  A comment that became wrong is fixed in the same change.
- **Every PHP file of the module** starts with the license header and refuses to run outside
  PrestaShop (`if (!defined('_PS_VERSION_')) { exit; }`): the Addons validator
  checks both.
- **The context through `Somcp::legacyContext()`**, never `Context::getContext()`:
  the validator reports the latter, and one way in is one place to change when
  PrestaShop moves the context.
- **No HTML in PHP.** Markup goes in a Smarty template under `views/templates`,
  which the PHP fills; the validator refuses HTML written in PHP strings. The
  Semgrep rules of the Security job check both.
- **No `nofilter` in a template.** The validator refuses it. Every variable is
  escaped for where it lands; data for a script goes in an escaped `data-`
  attribute that the script parses. Semgrep checks this too.
- **Reuse before writing.** If the logic exists somewhere in the module, call
  it. A second version of the same rule is how two parts of the module end up
  disagreeing.
- **Nothing secret in the log**, in an error message or in an exception: no
  token, no code, no client secret, not even truncated.
- **The shop comes from the token**, never from an argument. The employee's
  rights are checked on every call.
- **Everything belongs to a shop.** Every table the module creates carries an
  `id_shop`, unless it is the child of one that does and is reached only through
  its parent's id (`somcp_upload_file`, `somcp_assistant_message`,
  `somcp_assistant_run`, `somcp_relay_job`, `somcp_chatbot_message`,
  `somcp_file`). Every read and write is scoped to the shop in context.
  A merchant setting is stored per shop with `Configuration::updateValue(...,
  $idShop)` and read with `Configuration::get($key, null, null, $idShop)` -
  never `getGlobalValue` / `updateGlobalValue`, which are for the module's own
  state and minted secrets, the same on every shop. A key that opens one shop,
  such as that of the address of its scheduled tasks, is kept for that shop.
  `check-multishop.php` enforces the table rule and guards the assistant's
  settings; it runs in CI.
- **Every setting has its own box.** On a multistore install, each field of a
  settings page sits under a box **Value of its own here**: ticked, the shop or
  the group in context keeps its value; empty, it follows the level above. One
  box is one setting, never a whole form: saving a page must not detach the
  settings beside the one that changed. `check-multishop.php` refuses a field
  without its box, and a new setting is added to `dev/shop-tests/multishop.php`.
- **Files enter the shop through two doors, and no third.** No tool takes file
  bytes in an argument - no base64, no data URL. A file comes in either as a
  **deposit**, read through `upload_ref` (`SomcpUpload`: bytes checked against
  the extension, tied to one employee, single use), or as a **public https
  address the shop downloads itself** (`SomcpUpload::fromUrl()`, address guard
  on). A tool that takes a file declares its fields with `files:` in its
  `SomcpTool` (`SomcpUpload::rule()`, `SomcpUpload::images()`), describes each
  with `SomcpUpload::schema()`, given that same rule so it says the formats and
  the size the field takes, and reads it with `SomcpUpload::source()`; it
  never opens a deposit or downloads anything itself, and `somcp_upload_file`
  then opens deposits for it with those rules. It works the same for an
  assistant connected over MCP and for the built-in assistant, where a file the
  employee attached is already a deposit. Going the other way, a tool that
  finds a file answers with a `download_ref` from `SomcpDownload`, and
  `somcp_download_file` hands the file over; a module's tool hands a file out
  as a link of its own, signed and expiring, never as bytes. See
  [Files: the two doors](docs/EXTENDING.md#files-the-two-doors) and
  [Files in and out](docs/ARCHITECTURE.md#files-in-and-out).
- **Data goes through the PrestaShop core**, never the Webservice REST API. The
  module runs inside the shop, so a tool reads and writes with the core classes
  the back office uses (`ObjectModel`, `OrderHistory`, the services) - hooks
  fire and validation runs exactly as on screen. The Webservice is for callers
  outside the shop and would skip part of that.
- **The built-in assistant is held to every rule here.** Its code
  (`SomcpProvider`, `SomcpAssistant`, `SomcpAssistantChat`, `AdminSomcpAssistantController`) uses
  the same tool contract, the same shop-from-token and employee-rights checks,
  the same four-language strings and the same core classes as everything else -
  no second data path, no Webservice, no hardcoded text. A capability added for
  assistants connected over MCP is added for the built-in one in the same
  change, and the reverse. The chat makes one model call per HTTP request; the
  step loop lives in the browser, not in a long-running PHP process.

## Writing a tool, from A to Z

Every tool to write has an entry in [docs/TOOLS.md](docs/TOOLS.md) and an
issue labelled `new tool`, which repeats these steps with that tool's own
names. The entry is the specification: follow it, and if it turns out wrong,
say so in the issue before writing something else.

Only entries marked **to write** can be taken. An entry marked **draft**, whose
issue carries the `draft` label, waits for the maintainer to approve its
design: do not start it.

A tool needs nothing more to reach the built-in assistant: the chat offers
every tool of the registry the employee may use, and asks for approval before
any tool whose `acts()` is not a `view`.

1. **Take the issue.** Comment on it so nobody else starts the same tool. Read
   the [shared conventions](docs/TOOLS.md#shared-conventions) and the entry.
2. **Branch.** Fork the repository and create a branch named after the tool,
   for example `tool/somcp_get_stock`.
3. **Write the tool**, one file in `tools/`: `somcp_get_stock` is
   `tools/SomcpToolGetStock.php`, a class of that name with a static
   `define()` returning a `SomcpTool`, and a `handle()` doing the work. Copy
   the shape of `tools/SomcpToolListOrderStatuses.php`. The permission is the
   one in the entry, through `SomcpTool::acts()`. Reads first; a write changes
   one object per call, refuses a call that would change nothing, says in its
   description that it is not to be retried and which tool to read instead,
   and goes through PrestaShop's own objects so every hook fires. A tool that
   takes a file declares the field in `files:` (`SomcpUpload::rule()` or
   `SomcpUpload::images()`), describes it with `SomcpUpload::schema()` and
   reads it with `SomcpUpload::source()`, and ends its `define()` with
   `->reachesOutside()`, since given a `url` the shop fetches it from another
   site (the Tools and prompts check refuses it otherwise); one that finds a
   file answers with `SomcpDownload::offer()`, a `download_ref` for
   `somcp_download_file`, and
   never with an address it builds itself - no exception, a photo or a logo
   included (the Tools and prompts check refuses it). A new kind of file is an
   entry of `SomcpDownload::KINDS` naming the tool that reads it, and a new way
   for an assistant to send a file is an entry of `SomcpUpload::ENTRIES`,
   never a tool of its own. See [Files in and
   out](docs/ARCHITECTURE.md#files-in-and-out). A tool that works on a module
   shipped with PrestaShop - its tables, its objects, its settings - names it
   by its constant of `SomcpNativeModules` and ends its `define()` with
   `->onModule(...)`; see [A module shipped with
   PrestaShop](#a-module-shipped-with-prestashop).
4. **Add the scope** if the entry names one `SomcpScope` does not declare yet
   (the first tool of a section does): a constant, its place in `core()`, and
   its label in `describe()`, which the merchant reads on the consent screen.
5. **Translate** every text a merchant sees - the tool's title, the scope
   label, any message - in `dev/translations.py`, in the four languages, then
   run `python3 dev/translations.py`. The tool's description and its schema stay
   in English: the model reads them, not the merchant.
6. **Document the tool** in the same pull request:
   - its entry in `docs/TOOLS.md` says **written**, and is corrected wherever
     the code had to differ;
   - a row in the table of its page under **Tools** in `README.md`, in this
     form: `` | `somcp_xxx` | ● Its title | Page › right | `` - the tool's name
     first, then **●** for a read or **✎** for a write and the tool's title as
     the code gives it, then the back office page as the menu names it and the
     right it needs (`view`, `add`, `edit` or `delete`);
   - nothing on the settings page: the **Tools and prompts** page lists the
     tool under the group of its scope by itself, with the group's switches
     (see "Switching a group off" in `docs/TOOLS.md`);
   - a line in `CHANGELOG.md`, under `## Unreleased`;
   - its name in the **prompt of its section** (see below), in `prompt.json`
     and in the guide `prompt.md`;
   - the number of tools in `llms.txt`, and the domains it lists when the tool
     opens a new one.
7. **Test** on PrestaShop 8 and 9, multistore included if you can, with a real
   MCP client: the call that should work, the account without the permission,
   and for a write, the call that changes nothing. Then write its **scenario**,
   `dev/shop-tests/scenarios/<tool name>.json`: the calls CI makes on every
   published PrestaShop 8 and 9 with their demo data (see Checks). A tool
   without one fails CI.
8. **Run the checks** listed above, then open the pull request with
   `Closes #<issue>` in its description. Sign the CLA when the bot asks.
9. **Review.** CI must be green. The maintainer reviews, may build a test zip
   of your pull request, tries it on a test shop, and merges.

CI checks step 6 for you: a tool missing from the README, still marked "to
write", without its scope, its CHANGELOG line or a prompt fails the build.

Tools for your own module do not belong here: publish them from your module,
see [docs/EXTENDING.md](docs/EXTENDING.md).

## A module shipped with PrestaShop

Some tools work on a module PrestaShop ships rather than on the core: the
slider, the main menu, the reassurance blocks. A merchant updates such a
module from the back office without changing PrestaShop, so the tools must
know which ones they reach into, and what they need there.
`classes/SomcpNativeModules.php` is that list, and the only place a module of
PrestaShop is named.

To write a tool on a module the list already holds:

1. Name the module by its constant, `SomcpNativeModules::PS_IMAGESLIDER`,
   wherever the tool asks PrestaShop about it or opens one of its files.
2. End `define()` with `->onModule(SomcpNativeModules::PS_IMAGESLIDER)`. The
   tool is then refused, before it runs, on a shop whose module lost a table,
   a column or a file the list names.
3. If the tool reads a table, a column or a class file the list does not name
   yet, add it to the module's `tables` or `files`.

To reach a module the list does not hold, add it first: its constant, then
its entry with `what` (what it is to a merchant), `tested` (the version you
ran the tool on), `source` (the GitHub repository of its releases) and the
`tables` and `files` the tool needs. From that line on, the module is watched
for new releases, gated on every call and tested on its newest release by
Integration: nothing else to write.

Then run `php .github/scripts/check-native-modules.php . --write`, which puts
the module in the table of `docs/ARCHITECTURE.md` and in `llms.txt`, and
`php dev/shop-tests/native-modules.php /path/to/prestashop` on a shop.

CI refuses a module named by hand, a table of the list read by a file that
does not declare its module, and a module of the list no tool reaches any
more. When a module publishes a release above `tested`, the Dependencies
workflow opens an issue that says what to do.

## Writing a prompt

There is one prompt per section, specified at the end of
[docs/TOOLS.md](docs/TOOLS.md#prompts) with an issue labelled `new prompt`. As for
tools, a prompt marked **draft** (its issue labelled `draft`) is not open yet. A
prompt is a folder in `prompts/` named after it, holding `prompt.json` (title,
description, icon, arguments, scopes, permission, tools) and `prompt.md`, the
guide the assistant reads. Copy `prompts/somcp-order-lookup/`. The icon is the
one its specification gives, a name from `PROMPT_ICONS` in
`views/js/assistant.js`; CI fails on a prompt without one or with a name the set
does not have.

A prompt can only list tools that exist, so it is written in the pull request
of the first tool of its section, and each later tool of that section adds
itself to it. Its title, description and argument descriptions are translated
like any other text. A new prompt also goes into the list of prompts in
`llms.txt`, with the number beside it.

PrestaShop's own MCP server lists a prompt on its page under its description,
for a merchant, and `dev/ps-mcp-server.php` refuses more than 80 characters
there. A prompt whose description is longer keeps it, since assistants read it
on this module's endpoint, and gets a shorter line in
`SomcpPsMcpServer::PAGE_LINES`, in English, that says what it is for.

## Translations

No text a merchant can see is written in a template or a class without going
through the translation system, domain `Modules.Somcp.Admin`. Tool and schema
descriptions are the exception: the model reads them, so they stay in English.

The four catalogues in `translations/` are generated from one table:

1. Add the English string and its French, Spanish and German forms to
   `dev/translations.py`.
2. Run `python3 dev/translations.py`.
3. Commit the table and the regenerated files together.

Never edit an XLF file by hand: CI regenerates them and fails on any
difference. Not sure of a translation? Write your best attempt and say so in
the pull request.

A new language is a new column in the table and a new entry in `LANGS`.

## Versions and the CHANGELOG

- Every change a merchant or a developer would notice gets a line in
  `CHANGELOG.md`, under `## Unreleased`, in the part it belongs to: Added,
  Changed, Fixed, Security or Removed.
- Never change the version number in `config.xml` or `somcp.php`, and never add
  a file in `upgrade/`. The maintainer picks the number and writes the upgrade
  when a release is published. The version in `server.json` is not one to
  change either: the MCP Registry workflow sets it from `config.xml` when
  Build for Release publishes the module to the official MCP Registry.
- How the maintainer numbers a version X.Y.Z: every release moves the last
  number only, a fix as a new tool, with or without a file in `upgrade/`.
  The last number runs from 0 to 99, the other two from 0 to 9: after X.Y.99
  comes X.(Y+1).0, and after X.9.99 comes (X+1).0.0. A shop that skips a
  release still runs every script it missed: PrestaShop runs each file of
  `upgrade/` between the version the shop has and the one it installs.
- A change to the database schema goes in `sql/install.sql` and
  `sql/uninstall.sql`, and the pull request says so in its description, so the
  upgrade for shops already running the module is not forgotten at release
  time. On your test shop, reinstall the module.

---

## Pull requests

A good pull request:

- does one thing, and says what and why in a few sentences;
- says on which PrestaShop versions it was tried, multistore or not, and with
  which MCP client;
- updates `docs/TOOLS.md`, `docs/EXTENDING.md`, `docs/ARCHITECTURE.md` or
  `llms.txt` when it changes what they describe;
- passes CI.

Commits are yours, under your name. Keep the history readable: squash the
"fix typo" commits before asking for review.

The bot of the repository (`novalo-dev[bot]`) answers first. It welcomes a
first issue or pull request, labels a pull request by what it touches
(`pr: tools`, `pr: core`, `pr: translations`, `pr: docs`, `pr: ci`), and keeps
one comment up to date with what the review asks for before it starts: the
target branch, the two first parts of the template, the line of
`CHANGELOG.md`, the version number left alone, the catalogues generated by
`dev/translations.py`. `ready for review` or `waiting for author` says where
the pull request stands, then `approved` or `changes requested` once the
maintainer reviewed it. It runs nothing of your code: it reads the pull
request, and the CI stays the judge of the rest.

**Welcome:** tools from the roadmap, tests, fixes with a way to reproduce them,
client reports, translations, documentation that was wrong or missing.

**Probably declined:** a dependency added to the module (each one
ships in the archive and has to be watched), a tool that does several unrelated things, a write that acts on many
objects at once, tools specific to one third-party module (publish those from
that module), reformatting unrelated code.

## Building the Addons package

Files only useful to developers are marked `export-ignore` in
`.gitattributes`. `dev/package/build.sh` lays the module out from git, adds
its Composer dependencies, then removes what the module never runs, listed in
`dev/package/prune.txt`. Build for Release and the PHP tests both call it:

```bash
dev/package/build.sh build
(cd build && zip -qr ../somcp.zip somcp)
```

The version of Neuron AI is pinned in `composer.json`. The CI **Dependencies**
job checks it for known vulnerabilities, checks the part of its API the
assistant calls (`dev/package/contract.php`), that every class of the pruned
archive still loads and that every Neuron class the module names is still in
it (`dev/package/loads.php`), both on the pruned copy.

Every three days, the **Dependencies** workflow opens an issue, labelled
`dependencies`, when one of these needs a look:

- a newer Neuron AI, or a newer version of another library `composer.json`
  pins;
- a known vulnerability in what the module ships, from `composer audit`;
- a newer ALTCHA widget on npm, or an advisory on the one in
  `views/js/altcha/`, which Composer neither updates nor audits;
- a revision of the MCP specification newer than `SomcpProtocol::LATEST`;
- the first stable release of the official PHP SDK of MCP (`mcp/sdk`);
- a stable PrestaShop 8 or 9 release missing from the Integration matrix;
- a module shipped with PrestaShop that published a version above the `tested`
  one of `SomcpNativeModules`.

## Security

Found a vulnerability? Do not open an issue or a pull request: see
[SECURITY.md](SECURITY.md).

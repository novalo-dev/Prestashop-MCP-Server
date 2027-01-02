# Architecture

How a request travels through somcp, and where each part lives. Read this before
changing anything outside `tools/`.

The module is one PrestaShop module with no service to run beside it. The few
PHP libraries it uses are pinned in `composer.json` and shipped in its archive.
It is two servers in one: an **OAuth 2.1
authorization server** that issues tokens, and an **MCP server** that accepts
them.

---

## The addresses

Everything is served by the module's front controllers, under the shop's own
domain. On a multistore install each shop has its own set, built from its own
domain.

| Address | Controller | What it is |
|---|---|---|
| `/module/somcp/mcp` | `controllers/front/mcp.php` | The MCP endpoint, the address you give to a client. |
| `/module/somcp/prm` | `controllers/front/prm.php` | Protected resource metadata (RFC 9728). |
| `/.well-known/oauth-authorization-server/module/somcp` | `controllers/front/wellknown.php` | Authorization server metadata (RFC 8414). |
| `/.well-known/mcp/server-card.json` | `controllers/front/wellknown.php` | The MCP Server Card (`SomcpMetadata::serverCard()`): the name, version and description a connection gives (`serverInfo()`, one text for both) and the address of the endpoint with the protocol versions it takes. 404 unless **Announce the server to agents** is on (`SOMCP_ANNOUNCE`, off by default: the card names the module and its version to anyone). Public, cacheable an hour, with an entity tag and open to any origin (`SomcpHttp::document()`), without the visitor cookie. |
| `/.well-known/ai-catalog.json` | `controllers/front/wellknown.php` | The AI catalog of the domain (`SomcpMetadata::aiCatalog()`): one entry, the card above. Same setting, same headers. While the setting is on, every page of the shop carries a `Link` header to both and to `llms.txt` when the shop has one at the root of its domain (`Somcp::announceOnPage()`, from `actionFrontControllerSetMedia`). |
| `/module/somcp/authorize` | `controllers/front/authorize.php` | Authorization endpoint. |
| `/module/somcp/oauth?a=token`, `a=register`, `a=revoke` | `controllers/front/oauth.php` | Token, dynamic registration, revocation. |
| `/module/somcp/deposit?u=…&e=…&s=…` | `controllers/front/deposit.php` | Where an assistant posts a file for a deposit itself, by a signed link from `somcp_upload_file`. |
| `/module/somcp/file?f=…&e=…&s=…` | `controllers/front/file.php` | Where a file of the chat, or one `somcp_download_file` hands out, is read, by a signed link. |
| `/module/somcp/cron?key=…` | `controllers/front/cron.php` | Where the host of the shop calls every few minutes to run the tasks of the built-in assistant that are due, with the key of the shop (`SomcpAssistantTask::token()`). It answers at once with an empty body and works after: `SomcpAssistantTask::runDue()` claims the due tasks one at a time and runs each in a new conversation of its employee, with his rights (manual mode stops on the first change, which waits for his approval in that conversation; auto mode approves it). Without the key it is the shop's "page not found". |
| `/module/somcp/chatbot?action=…` | `controllers/front/chatbot.php` | What the chat bubble of the storefront calls, in JSON and never cached: `challenge` (the robot check), `open` (the conversation of the signed-in customer or of the `chat_session` cookie of a visitor, started only behind a solved check), `send` (a message of the customer, then the answer of the chatbot, `SomcpChatbot::answer()`), `poll` (the messages after one of them, the answers of the team in Customer Service included, as in `open`), `again` (the answer to the last message kept without one), `requests` (the requests of who writes), `new` (a new one, behind a solved check for a visitor), `customize` (what the customer filled in for a product made for him) and `module` (the form of a block another module drew on a card); these last two only with the token of the page and a conversation already open. Unknown, the shop's "page not found", while **Chatbot on the shop** is off. |
| `/module/somcp/unsubscribe?c=…` | `controllers/front/unsubscribe.php` | Where a customer stops the marketing e-mails of the shop, from the link at the bottom of a message or from the **Unsubscribe** button of his mail service. The token names him by his id and a signature made for this shop (`SomcpMailing::customerOfToken()`), with no expiry. Opening the address only asks; a `POST` unsubscribes: the button of the page, or the one-click request of a mail service (`List-Unsubscribe=One-Click`), which gets an empty 200. Served while the shop is in maintenance. Any other token is the shop's "page not found". |

RFC 8414 anchors the authorization server document at the **domain root**. somcp
puts it there through the `moduleRoutes` hook, which needs friendly URLs, and a
shop installed in a subfolder cannot serve it at all. The diagnostic in the
settings calls each address for real and says which one fails. It also opens the
authorization endpoint with no request and checks that the module's page
answers: a module that redirects visitors without an account would otherwise
leave the employee unable to approve anything. Opened that way by anyone else,
the endpoint is the shop's "page not found"; the diagnostic carries a pass
signed with `SOMCP_PROBE_KEY`, valid one minute (`SomcpGuard::probe()`).

These addresses opt out of maintenance mode: maintenance hides the storefront
from visitors, and these belong to the merchant. The chatbot address is the
exception: it serves the storefront's visitors, and closes with it.

---

## Connecting: discovery and OAuth

```
client                      shop (somcp)
  |  POST /mcp (no token)  -->|
  |<-- 401 WWW-Authenticate: resource_metadata=".../prm"
  |  GET /prm  ------------->|  -> authorization server
  |  GET /.well-known/...  ->|  -> endpoints, PKCE S256, DCR / CIMD
  |  register (DCR) or present a client id metadata document (CIMD)
  |  GET /authorize  ------->|  404 unless the consent page is on; return
  |                          |  host checked against the allowed list
  |                          |  request parked in the database
  |                          |  same page: employee email and password,
  |                          |  then the code e-mailed to them,
  |                          |  then the scopes and the return host, approve
  |<-- redirect with code (valid 60 s)
  |  POST token (code + PKCE verifier) --> access + refresh token
  |  POST /mcp  Authorization: Bearer ...
```

The pieces, in `classes/`:

- `SomcpMetadata` builds both discovery documents.
- `SomcpOAuthClient` identifies the client, by dynamic registration or by a
  client ID metadata document, and validates its redirect URIs: `https`, or
  `http` on loopback only, and a public host only when it is on the list the
  merchant sets (the known clients by default). An address that carries a
  user name, a backslash or a blank is refused whatever host it seems to name,
  so the host checked is the host the browser goes to. The host is checked
  again on every authorization request, and one off the list gets the shop's
  "page not found".
- A connection stays bound to these settings. Each call of an assistant, each
  renewal of its tokens and the trade of its code ask
  `SomcpOAuthServer::keeps()` whether its client's return addresses are still
  on the list of hosts and its employee's profile may still connect one; when
  they are not, the connection ends: its tokens stop working, its consent goes
  and the log says `connection_ended`. Saving the settings that decide it runs
  the same check on every connection at once (`endDisallowedConnections()`),
  and allowing the host or the profile again does not bring one back.
- `SomcpOAuthServer` runs the authorization request and the consent.
- `SomcpOAuthToken` issues codes and tokens. Everything is stored **hashed**.
  Tokens are bound to the resource they were issued for (RFC 8707), so a token
  for one shop is refused by another. Refresh tokens rotate, and presenting an
  already rotated one revokes the whole grant: that is what a stolen token
  looks like.
- `SomcpClock` says what time it is for whoever writes: `told()` gives the
  model his hour, and the shop's beside it when they differ. The name of the
  time zone comes from the browser: it is checked, used for that message, and
  kept by a scheduled task alone (`timezone` of `somcp_assistant_task`, empty
  for the shop's), whose hour is read on that clock.
- `SomcpRandom` mints every secret, and `SomcpScope` defines the core scopes:
  `mcp.access`, `mcp.orders.read`, `mcp.orders.write`, `mcp.catalog.read`,
  `mcp.catalog.write`, `mcp.stock.read`, `mcp.stock.write`, `mcp.customers.read`,
  `mcp.customers.write`, `mcp.seo.read`, `mcp.seo.write`, `mcp.stats.read`,
  `mcp.content.read`, `mcp.content.write`, `mcp.modules.read`, `mcp.modules.write`, `mcp.modules.upload`,
  `mcp.appearance.read`, `mcp.appearance.write`, `mcp.system.read`, `mcp.system.write`,
  `mcp.sales.read`, `mcp.sales.write`, and `mcp.declared.read` and
  `mcp.declared.write`, which the registry gives the tools of other modules
  that name no scope of their own.

The employee signs in on the authorization page itself, a bare page of the
shop front (`controllers/front/authorize.php`, `views/templates/front/authorize.tpl`)
with no theme script on it. The page checks the email and password with
PrestaShop's own `Employee::getByEmail()`, then the module's required profile
and the employee's shop associations, and records the employee on the pending
request. A 6-digit code is then e-mailed to that employee (`SomcpNotify::code()`,
stored as a hash on the request row, single use, ten minutes, five wrong entries,
three codes at most with 30 and 45 seconds between them, after which the request
is closed); only once it is typed can that account give the consent, with its
own rights. With `SOMCP_CONSENT_CODE` off - it is on by default - no code is
made: `renderCode()`, which every step that needs one passes by, opens the
consent instead (`SomcpOAuthServer::passWithoutCode()`), and the log says
`code_skipped`. The whole page is the shop's 404 unless `SOMCP_CONSENT_PAGE` is on,
which it is not by default. Every
refusal reads the same on screen and the reason goes to the module's log. No
page or redirect of this flow names the administration folder.

Each granted consent sends an e-mail (`SomcpNotify`, templates in `mails/<iso>/`)
to the employee who approved it and to the shop's address, with the super
administrators in blind copy - `Mail::send()` has no Cc. It is written in the
shop's default language, and `Mail::send()` falls back on the English template
for a language the module does not have.

`SomcpGuard` puts limits on the public addresses: an ALTCHA proof of work on the
sign-in form (the widget is shipped in `views/js/altcha/`, the check made with
the `altcha-org/altcha` library) whose work grows with each failed sign-in from
the address, a block of fifteen minutes after five failed sign-ins from one
address or ten on one account, and quotas on new authorization requests, on
dynamic registrations and on the conversations and messages of the chatbot of
the storefront, whose new conversations also need the proof of work. The address is not `Tools::getRemoteAddr()`, which takes
the first, visitor-written entry of `X-Forwarded-For`: behind a proxy on the
server's network or Cloudflare, the chain is read from the right and the first
address that is not such a proxy is counted, and an IPv6 address counts as its
/64. The counters use `nikolaposa/rate-limit` with a storage
in the shop's database (`src/Security/DbRateLimiter.php`, table
`somcp_rate_limit`), since a shared hosting offers neither Redis nor APCu.

The file deposit page is still a back office page. PrestaShop 8 accepts a legacy
back office address with a computed token. PrestaShop 9 demands a Symfony CSRF
token that a front controller cannot produce, so somcp enters through a Symfony
route of its own (`src/Controller/UploadEntryController.php`, route
`api_somcp_upload`), which PrestaShop authenticates natively and which then
forwards with both tokens. `SomcpBackOffice` builds this address.

`config/services.yml` is compiled on PrestaShop 8 too, even though the route is
only used on 9. The controller therefore takes nothing in its constructor and
looks the PrestaShop 9 token up at run time: a constructor asking for a class
that only exists on 9 stops Symfony from building its container on 8, and the
whole back office answers 500. CI compiles the container on both.

---

## One MCP request

`controllers/front/mcp.php`, in order:

1. **Origin check.** A browser request from another origin is refused, which is
   what blocks DNS rebinding.
2. **Token.** Missing or invalid: `401` with the `WWW-Authenticate` challenge
   that starts discovery. The employee behind the token is checked on every
   call: an account disabled this morning stops working this morning.
3. **Protocol era.** `SomcpProtocol` works out which revision the client
   speaks. The current one, `2026-07-28`, is stateless and starts with
   `server/discover`. The older ones (`2025-11-25`, `2025-06-18`,
   `2025-03-26`) start with `initialize`. Both are served from the same
   endpoint.
4. **Dispatch.** `ping`, `server/discover` / `initialize`, `tools/list`,
   `tools/call`, `prompts/list`, `prompts/get`.

For `tools/call`:

- the token must hold the tool's scopes, otherwise `403 insufficient_scope`
  with the scopes missing, so the client can ask the merchant for more;
- the employee must hold the tool's back office right (`SomcpPermission`), and
  on multistore be attached to the shop (`Employee::hasAuthOnShop()`);
- the tool must not be switched off by the merchant, neither on its own, nor
  with its group, nor with its module: a scope switched off holds back every
  tool needing it, and the switch of a module's card every tool of that module
  (`SomcpToolRegistry::moduleOff()`, the module each tool came from kept by
  the registry, `moduleOf()`);
- the handler runs with a context that carries the shop, the employee and the
  language. The shop always comes from the token, never from the arguments.

Lists (`tools/list`, `prompts/list`) are filtered by the same rules: a token
only sees what it could actually call. Answers in the current revision carry a
cache lifetime (a setting, five minutes by default) and `cacheScope: private`.

---

## Tools and prompts

- `SomcpTool` is one tool: name, schema, scopes, back office right, handler.
  `SomcpTool::acts($action, $controller)` derives both the permission and the
  hints given to the assistant (`readOnlyHint`, `destructiveHint`,
  `idempotentHint`) from one PrestaShop right.
- `SomcpToolRegistry` loads the module's own tools, one file per tool in
  `tools/`, then fires `actionSomcpRegisterTools` module by module so each name
  can be prefixed with the module that brought it, then reads the tools the
  modules answering `isMcpCompliant()` declare with the `#[PsMcpTool]` PHP
  attribute. Only the modules the last search found, each the way it was
  found, are fired or read: the shop is searched when the merchant clicks
  Find compatible modules (`SomcpModuleSearch::run()`, its result in the
  global configuration `SOMCP_COMPATIBLE_MODULES`), never on a request, and
  the diagnostic names a module that publishes and that the last search did
  not find (`SomcpModuleSearch::waiting()`). A module that does not run on
  this version of PrestaShop is left out, by the search and again on every
  request (`SomcpModuleSearch::runsHere()`): the versions it declares, read
  with `Module::checkCompliancy()`, and for the attributes PrestaShop 8.2, the
  oldest the official server installs on. Those are read as the
  official server reads them: the method possibly
  inherited or from a trait, inherited and static methods, `index.php` and
  files over 500 KB left out (`SomcpPsMcpTools`; `classes/compat/` holds the
  classes such a declaration builds, so it reads on any shop). A module's
  main file is read as text first, so only one whose class can have the
  method is built. Each declaration becomes the
  array the hook would have returned, its texts translated through the domain
  its meta names or the module's legacy files, and a method taking
  `$somcpContext` is called as a hook handler. A module subscribed to the
  hook is read through it alone, its attributes left to other servers. It
  repairs or refuses schemas so that one broken module cannot empty
  `tools/list` for everyone.
- The other way round, PrestaShop's own MCP server (`ps_mcp_server`) reads
  this module's tools from `src/PsMcpServer/` (`somcp.php` answers
  `isMcpCompliant()`): the seven of compact mode, whatever its setting, one
  method marked `#[PsMcpTool]` each in `CompactTools`, written by
  `dev/ps-mcp-server.php` from `SomcpCompact::offered()`. That server keeps
  what it read until it discovers again, so it is only given what never
  changes: the pinned tools, the search and the three runners, and the prompts
  of `prompts/`, one method marked `#[PsMcpPrompt]` each in `Prompts`, written
  by the same script. A prompt's method hands its arguments to
  `SomcpPsMcpServer::prompt()`, which finds it with
  `SomcpPromptRegistry::locate()` for the same account, as `prompts/get` does,
  and puts `SomcpCompact::promptBlock()` first, since that server only lists
  the tools of compact mode. That server's page shows a tool or a prompt
  under one line, to a merchant: 80 characters at most
  (`SomcpPsMcpServer::PAGE_LINE_MAX`), the first sentence of the description
  when it fits and a line of `PAGE_LINES` otherwise, with the description of
  a tool whole in the `description` of its input, which the assistant reads
  and the page does not show. The script refuses a longer line. A tool's method only
  hands its arguments to `SomcpPsMcpServer::call()`, which acts as the account
  of `SomcpConfig::PS_MCP_EMPLOYEE` (that server signs in users of its own,
  who need not be employees; 0 refuses everything), through the same
  `ShopGate` as compact mode on this module's endpoint: the connected
  assistants' switches, then the account's back office rights. It runs a tool
  as text only: a file goes by address (`text_only` in the context, read by
  `SomcpDownload::handOver()`). That server registers the module on its own
  install, enable and upgrade events, and on its first discovery when it is
  installed second; nothing here reaches into it. `CompactTools` and `Prompts`
  are never written by hand; CI checks that a shop writes them the same.
- `SomcpPrompt` and `SomcpPromptRegistry` do the same for prompts, from
  `prompts/<name>/prompt.md` + `prompt.json`, from
  `actionSomcpRegisterPrompts`, and from `#[PsMcpPrompt]`, whose method writes
  the messages instead of a file. A prompt also names its icon, drawn by the
  built-in chat from `PROMPT_ICONS` in `views/js/assistant.js`, and its back
  office page comes from the permission it requires. The chat lists the prompts
  the employee may use (`SomcpAssistantChat::prompts()`), suggests those of the
  page open first, asks for a picked prompt's fields above the message, and
  sends its guide, rendered with them, in the same message as the employee's
  words, so only the conversations that use a guide pay for it.
- The built-in assistant does not send every tool to the model: with all of
  them described, a plain hello cost tens of thousands of tokens. Each step
  offers `somcp_ping`, the chat's own tools where they apply, the finder
  (`somcp_find_tools`) and the shop tools this conversation loaded
  (`SomcpAssistantChat::tools()`). The tools that change, pause or delete a
  scheduled task take an `id_task` and come once the conversation read the
  tasks, kept in the same `tools` column as the loaded tools. The finder searches the registry by
  keywords, one line per tool, and loads the ones the model picks; they are
  kept in the `tools` column of `somcp_assistant_thread` (at most 15, the
  oldest let go), not in the messages, because older messages are summarized.
  The read tools of the page the chat is open on (`SomcpToolRegistry::forPage()`:
  every permission on that controller, `readOnlyHint` true) are offered from
  the first message beside them, without being stored or counted in the 15;
  the writes of that page stay behind the finder, and a delegated assistant
  gets none. A prompt picked from the + menu loads the tools its guide names.
  Search, load and call all go through the same
  `SomcpToolRegistry::isEnabled()` and `isAvailableTo()` as the Tools and
  prompts tab, so the finder never offers a tool the employee could not call,
  and a write still asks for approval. The keyword search itself is
  `SomcpToolRegistry::search()`, which ranks with the search of
  [novalo/mcp-tool-discovery](https://github.com/novalo-dev/mcp-tool-discovery)
  (`SomcpCompact::rank()`), the one compact mode uses below.
- Compact mode (`SomcpCompact`, setting `SOMCP_TOOLS_COMPACT`) does the same
  for MCP clients without keeping anything between calls, since the current
  revision has no session. It is the compact mode of the library
  [novalo/mcp-tool-discovery](https://github.com/novalo-dev/mcp-tool-discovery),
  pinned in `composer.json` and loaded by `Somcp::dependencies()`.
  `tools/list` carries the pinned tools - `somcp_ping`, and the two file tools,
  whose `_meta` and file fields a client reads only from the tools it lists -
  and four tools: `somcp_search_tools`
  returns the tools the token may use with their schemas, found by the
  library's search over the fields the assistant fills in (action, object,
  description, or free keywords), and `somcp_run_read_tool` /
  `somcp_run_write_tool` name the tool to run, and `somcp_run_write_batch`
  runs one change tool once for each item of a list, up to
  `SomcpCompact::BATCH_LIMIT`: each item passes the gate as a call of its own,
  so it has its own line in the history and its own undo, and the list is
  refused whole before anything runs when it is malformed. Each runner refuses
  the tools of the other kind, because a client reads the runner's flags to decide whether
  to ask the merchant first. What a caller sees is decided by the shop's gate,
  `Novalo\Somcp\Discovery\ShopGate`: what the full list would carry for the
  token - switched on, covered by the scopes, allowed by the back office
  permissions. Before the library is reached, the endpoint checks the tool a
  runner names as a direct call is checked, so the refusals with a reason of
  their own are the same - the message of a tool switched off, the 403 that
  names a missing scope, the permission refused, each logged. The gate runs a
  tool through the endpoint's own path, and a question the tool asks is sealed
  under the tool's own name, which the runner's replay brings back to.
  `prompts/get` puts a block in front of a guide saying which runner each of
  its tools goes through, and which pinned tools it calls directly; the
  server's instructions say the same of the whole server. The four tools are answered whatever the mode, so a
  client holding the other list until it expires still works.
  `dev/package/contract.php` checks the part of the library the module calls.
- `SomcpContract` is the translation layer for other modules: they return
  arrays from the hooks and from their handlers, and it turns those into tools,
  prompts and results. See [EXTENDING.md](EXTENDING.md).

The tools themselves, and the conventions every tool follows, are in
[TOOLS.md](TOOLS.md).

### Tools on a module shipped with PrestaShop

Some tools do not act on the core but on a module PrestaShop ships: the
slider, the main menu, the reassurance blocks. They read its tables, build its
objects and write its settings, and that module moves on its own: a merchant
updates it from the back office without changing PrestaShop, so a shop can run
a version no test here has seen.

`SomcpNativeModules` is the one list of those modules. For each: the version
the tools were run against (`tested`), the repository its releases are read
from, and the tables, columns and files the tools need. Three things read it,
so a module added there gets all three at once:

- **The watch.** `Dependencies` opens an issue when a module publishes a
  version above `tested`.
- **The gate.** A tool declares its module where it is built,
  `->onModule(SomcpNativeModules::PS_IMAGESLIDER)`, and `SomcpTool::call()` asks
  `SomcpNativeModules::refusal()` before the handler runs. When a table, a
  column or a file the list names is gone, the tool answers one sentence - the
  module, its version, what is missing, the version tested - and reads or
  changes nothing. The version alone never refuses: a newer release that still
  holds everything works. A module that is not installed is the tool's own
  business, which says how to install it. A tool of the core that only looks
  into a module on the way asks `usable()` and goes on without it.
- **The tests.** `dev/shop-tests/native-modules.php` runs on every shop of
  Integration: the list against the modules that PrestaShop came with, and the
  gate with a column taken away. One pair, on the newest PrestaShop, first
  brings each module to its newest release
  (`.github/scripts/newest-native-modules.sh`), then every tool is called on
  them.

`.github/scripts/check-native-modules.php` keeps it closed: a module named by
hand, or a table of the list read by a file that does not declare its module,
fails CI. It writes the table below, and the line of `llms.txt`.

<!-- native-modules:begin - written by .github/scripts/check-native-modules.php --write -->
| Module | What it holds | Tools | Tested up to |
|---|---|---|---|
| `ps_mainmenu` | The main menu of the storefront | `somcp_add_menu_link`, `somcp_list_menu_links`, `somcp_update_menu_link` | 2.3.6 |
| `ps_linklist` | The blocks of links, in the footer and elsewhere | `somcp_create_link_block`, `somcp_delete_link_block`, `somcp_list_link_blocks`, `somcp_move_link_block`, `somcp_update_link_block` | 7.0.1 |
| `ps_imageslider` | The slider of the home page | `somcp_create_slide`, `somcp_delete_slide`, `somcp_list_slides`, `somcp_move_slide`, `somcp_set_slide_active`, `somcp_update_slide`, `somcp_update_slider_settings` | 3.2.2 |
| `ps_banner` | The banner | `somcp_get_banner`, `somcp_update_banner` | 3.0.0 |
| `ps_customtext` | The text block of the home page | `somcp_get_custom_text`, `somcp_update_custom_text` | 4.2.2 |
| `blockreassurance` | The reassurance blocks | `somcp_create_reassurance_block`, `somcp_delete_reassurance_block`, `somcp_list_reassurance_blocks`, `somcp_move_reassurance_block`, `somcp_set_reassurance_block_active`, `somcp_update_reassurance_block`, `somcp_update_reassurance_settings` | 6.0.0 |
| `ps_featuredproducts` | The featured products of the home page | `somcp_get_featured_products_block`, `somcp_update_featured_products_block` | 3.0.0 |
| `ps_newproducts` | The new products block | `somcp_get_new_products_block`, `somcp_update_new_products_block` | 2.0.1 |
| `ps_bestsellers` | The best sellers block | `somcp_get_top_sellers_block`, `somcp_update_top_sellers_block` | 2.0.0 |
| `ps_specials` | The specials block | `somcp_get_specials_block`, `somcp_update_specials_block` | 2.0.0 |
| `ps_socialfollow` | The links to social networks | `somcp_get_social_links`, `somcp_update_social_links` | 3.0.0 |
| `ps_emailsubscription` | The newsletter form | `somcp_export_newsletter_addresses`, `somcp_get_newsletter_settings`, `somcp_list_newsletter_registrations`, `somcp_unsubscribe_newsletter_visitor`, `somcp_update_newsletter_settings` | 3.0.2 |
| `ps_facetedsearch` | The faceted search, for the fields it adds to features and attributes | `somcp_create_attribute_group`, `somcp_create_attribute_value`, `somcp_create_feature`, `somcp_create_feature_value`, `somcp_get_attribute_group`, `somcp_get_attribute_value`, `somcp_get_feature`, `somcp_get_feature_value`, `somcp_update_attribute_group`, `somcp_update_attribute_value`, `somcp_update_feature`, `somcp_update_feature_value` | 5.1.0 |
| `gsitemap` | The XML sitemaps | `somcp_audit_sitemap` | 5.0.0 |
| `statssearch` | The searches visitors made | `somcp_list_search_terms` | 3.0.0 |
| `statsdata` | The pages visitors opened | `somcp_get_ai_referrals`, `somcp_list_viewed_not_sold` | 2.1.2 |
| `productcomments` | The reviews customers write on products | read on the way by tools of the core | 9.0.1 |
| `blockwishlist` | The wishlists of the customers | `somcp_list_wishlist_price_drops` | 4.0.2 |
<!-- native-modules:end -->

---

## Questions in the middle of a call (MRTR)

A tool that needs something from the merchant does not fail and does not guess.
In the `2026-07-28` revision it answers `input_required` with a question and an
opaque `requestState`; the client asks, then replays the same call with the
answer.

Nothing is stored between the two halves. The state travels through the client,
so the specification says to treat it as attacker-controlled input.
`SomcpRequestState` seals it with an HMAC and checks four things on the way
back: the employee, the shop, a fifteen-minute expiry, and a fingerprint of the
original call (tool name and arguments). `SomcpElicitation` builds the
questions, and never sends a kind of question the client did not declare it
can answer.

---

## Files in and out

One class each way: `SomcpUpload` for what comes in, `SomcpDownload` for what
goes out. No tool reads a file, opens a deposit or builds a link on its own;
it calls one of the two, so a check added there reaches every tool at once.

### In

A tool that takes a file says so next to its schema: `SomcpTool`'s `files`
argument names each field that takes one (`images`, `virtual_file.file`,
`logo`...) and what it accepts, built with `SomcpUpload::rule()` or
`SomcpUpload::images()`. The field itself is an object with `url` or
`upload_ref`, described by `SomcpUpload::schema()`, which takes that same rule
and says its formats and its size (an image's when left out), and read by
`SomcpUpload::source()`, `argument()` and `fetchImage()` or `receive()`.
Given a `url`, the shop fetches the file from another site, so such a tool ends
its `define()` with `->reachesOutside()`, which announces it with
`openWorldHint: true`; `.github/scripts/check-tools.php` refuses one that
forgets it, read from the upload functions it calls and from the fields it
declares in `files:`, so an update that reaches its file through the functions
of its create is held too. A field declared with `false` as the third argument
of `SomcpUpload::rule()` takes its file by `upload_ref` only and stays inside
the shop.

An `upload_ref` comes from a deposit. `somcp_upload_file` opens one for a tool
and a field, with that field's rules - an assistant cannot widen what a tool
takes by asking for something else - and the file gets in by one of the ways
below, all judged by the same check (`SomcpUpload::admit()`: count, size, the
extension against the field's list, the bytes against the extension).

In the same call, through an entry of `SomcpUpload::ENTRIES`. The protocol has
no settled way yet for a client to pass a file the person attached in its
conversation: each client has its own or none. Each way is one entry - its
argument of `somcp_upload_file` (`entrySchema()`), what it declares to clients
(`entryMeta()`) and how it turns what it is given into a file - so a client
that brings a way of its own is one more entry, never a tool or a road of its
own, and a client ignores the argument of a way it does not know:

- **`file`**: ChatGPT's file parameters. The tool declares `_meta
  {"openai/fileParams": ["file"]}`, and ChatGPT puts the file attached in its
  conversation there, as an object with a temporary `download_url`, which the
  shop downloads like an address;
- **`data`**: the bytes as a data URI, marked `x-mcp-file` as the file input
  proposals of the protocol do. Its size is measured before it is decoded;
- **`url`**: the shop downloads a public `https` address itself
  (`SomcpUpload::fromUrl()`: public addresses only, checked after resolution
  and pinned, no redirect, no proxy, size capped while reading).

`file` and `url` are refused for a module archive, where a link read anywhere
would become code running on the shop. The same entries also fill a deposit
already open, named by its `upload_ref` (`SomcpUpload::open()`): one a tool of
the module or of another module asked for, so the directions of every deposit
name them, after the direct address and before the page. A client reads its own way of passing a
file from the tools it lists, so compact mode keeps `somcp_upload_file` (and
`somcp_download_file`) in the list rather than behind a runner.

When a file is asked for, the directions give three ways, each to try only if
the one before failed, in the order that asks least of the merchant:

1. **the direct address**: an assistant that can make an HTTP request posts
   the file itself, multipart, to `controllers/front/deposit.php`. The link
   carries the hash of the reference, never the reference, the deposit's
   expiry and a signature with the key of the chat's file links under a label
   of its own, so a link to read a file can never deposit one. Anything wrong
   gets the same empty 404. The bytes travel as they are, at any size the
   deposit takes, with nothing for the model to copy;
2. **`somcp_upload_file`** with the deposit's `upload_ref` and one of the
   entries above, for a file the assistant holds;
3. **the deposit page**: a page of the merchant's own back office
   (`AdminSomcpUploadController`) that only the employee the deposit was opened
   for can use.

The page is handed out only after a failure the shop sees: a file
`somcp_upload_file` refused, a call to it with the `upload_ref` alone (how an
assistant says it has no file), or a call back to a deposit still empty
(`SomcpUpload::directions()`, `$failed`). Given at once, an assistant went
straight to it and the merchant deposited by hand a file the assistant held. A
direct post that fails never reaches the shop, so the first answer already
names step 2, and says what the person can allow in their assistant's network
settings when the assistant's own environment blocks step 1: nothing on the
shop's side can know that in advance.
Files are stored under `var/somcp/uploads/`, outside the module folder, and a
reference works once.

A module tool asks for files through the contract (`SomcpContract::upload()`,
`SomcpUpload::request()`) with its own rules, decided at call time. The
address reaches the merchant one of two ways: as a URL question for a client
that declared it can open one, or as text the assistant reads - the same
directions as above, the direct address included, so a module gets the
assistant's own deposit without changing anything. Because a client can
declare the first and not do it, a call that comes back to a deposit that is
still empty gets the directions again as text, the page included.

### Out

No tool builds the address of a file. A tool that finds one - a document of an
order, a product photo, the file of a virtual product, a category image, a
logo, a texture, an order status icon, an attachment - answers with a
`download_ref` from `SomcpDownload::offer()`, or `null` when there is no file.
The reference names the file by its kind and its identifier, never by a path,
and carries its expiry and a signature; the employee and shop it was made for
are not in it but folded into the signature, which reuses the key that signs
the chat file links. It lasts fifteen minutes, like a deposit. The employee is
the one of the tool call running, set by `SomcpTool::call()` - the one place
every call goes through - so a helper that describes a file needs nothing
passed down to it. The Tools and prompts check refuses a file of `tools/` that
calls a link builder of files (`getMediaLink()`, `getImageLink()`...).

`SomcpDownload::KINDS` lists the kinds, each with the tool that reads it: who
may have a file is who may run that tool, its scopes and back office rights
read from its own declaration (`mayHave()`). A file the shop builds for one
download (the translation pack of `somcp_export_translations`, kind
`translation_export`, the archive of `somcp_export_theme`, kind `theme_export`,
or the CSV file of `somcp_export_newsletter_addresses`,
kind `newsletter_export`) is kept by `SomcpDownload::keepExport()` in
`var/somcp/exports/` under a name the module makes, for fifteen minutes. The
documents rendered on demand are the kinds with a `pdf` template: the invoice,
delivery slip and credit slip of an order, and the Returns form of a
merchandise return (`return_form`, read by `somcp_get_merchandise_return`,
only while the return is Waiting for package). `somcp_download_file` checks the
reference, then that right, and only then looks the file up
(`SomcpDownload::file()`): a document is built on demand with the core `PDF`
class, any other file is read where the core keeps it (`stored()`), on the
shop of the token, and goes out under the type its bytes show
(`SomcpUpload::typeOf()`, the check of every file coming in), never the one
stored beside it. Up to 4 MiB the file is attached to the answer, an image as
an `image` block, any other file as an embedded resource, and nothing else
comes with it: an address beside it is what an assistant would hand the
merchant instead of reading the file. Only a file too large to attach leaves
another way: at a signed address the assistant fetches itself -
`SomcpUpload::share()` keeps it as a deposit for 15 minutes, through the same
`admit()` check, and `controllers/front/file.php` serves it by the link the
chat's files use - and on `AdminSomcpDownloadController`, which the built-in
chat also gets since it passes its model text only. The page serves the same
file to the merchant: it requires the back office session of that same
employee, so a leaked link is useless, checks the same right, and shows only a PDF or a raster image, any
other file being saved rather than opened in the back office.

A tool of another module hands a file over by returning `file` with its name
and bytes: `SomcpContract` passes it to `SomcpDownload::handOver()`, the answer
of `somcp_download_file`, with its type read from the bytes
(`SomcpUpload::identifyBytes()`). No module serves a link of its own.

A get gives a file back to its update as it read it: the `download_ref` naming
the stored file changes nothing (`SomcpUpload::same()`), so a whole answer read
and given back writes nothing.

The deposit page and the download page are the one place a tool answer holds
the back office address, administration folder included: they are opened in the
merchant's own browser, where the folder is already known. The direct address
of a deposit is a front address and names no folder; no other answer, front
page or redirect names it.

---

## The templates of a child theme

The tools write in a child theme of Classic or Hummingbird, never in its
parent, whose files every update of PrestaShop replaces. A template is the most
fragile of them: one that does not compile empties every page that draws it.
`SomcpThemeTemplate::problems()` is the one check for every tool that keeps
one, and answers every problem at once, with its line:

- **It compiles**, in memory, by a Smarty of its own whose policy
  (`Smarty_Security`) holds the tags, modifiers and functions the templates of
  the two themes use: no function of PHP beyond a few, no constant, nothing of
  the request but the page number. Nothing is written nor drawn. The compiler
  keeps the tags it met for the whole request and asks the policy about each
  once, so that memory is set aside for the check and put back after.
- **What goes past escaping is the parent's**: a call on an object, `nofilter`
  and a file whose name is worked out are taken when a template of the parent
  holds the very same tag; a script, a frame, a handler (`onclick`) or a
  `javascript:` address when its template of the same path does.
- **Each template it names is there**, in the child or in its parent.
- **Nothing is loaded from another site**: an image, a style or a form has an
  address of the shop. The address of a link is content, and free.

A template of a storefront module, named `module:<module>/<path>`, passes the
same check with what the module needs on top. "The parent's" is then also what
the templates of that module write, in the parent theme and in the module
itself, never those of another module: a value one prepares for printing is not
prepared by another. Their scripts and handlers are compared at the same path,
with both too: a theme that redraws a template often leaves out the script the
module has there. The few tags, modifiers and functions of PHP these templates
use (`{for}`, `{mailto}`, `capitalize`, `current`...) are taken there alone,
with the functions the template declares for itself; `{mailto}`, which escapes
nothing, only with quoted values or as the module writes it. Such a template is
written whole:
`parent:` reads `templates/` alone. Any template may include one of a module, in
the child, in its parent or in the module.

A comment is read like the rest, since what looks like one to a pattern may not
be one to Smarty, and a text too intricate to be read to its end is refused.
Which templates stay the parent's, those of the checkout and of the account, is
`SomcpToolListThemeTemplates::parentOnly()`.

An e-mail of a child passes a check of its own, `SomcpThemeEmail::problems()`,
since it is sent as it is, with nobody to see it first. It answers every problem
of the two files at once, with the file and the line. The measure is the e-mail
sent without the child: the names between braces it uses, with the eight
`Mail::send()` fills in every e-mail, are the ones known to be filled, and what
it loads or holds already, a font of another site included, is taken as it has
it. Besides that, a form, a script, a handler or a frame is refused, a picture
is one of the shop by its whole address or a name between braces, a link is
whole, and the plain text holds nothing the core would take for a tag. Its HTML
is read by the reader of the templates (`SomcpThemeTemplate::elements()`,
`handlers()` and `addresses()`).

A list drawn inside an e-mail is a Smarty template, drawn while an order is being
recorded: one that stops, stops the order. `SomcpThemeEmail::listProblems()`
compiles it with the compiler and the policy of the templates, and fewer tags
(`SomcpThemeTemplate::LIST_TAGS`), takes a hook or a `nofilter` only as the file
of the shop writes it, then draws it in memory on sample lines - a product with
no customization, with one, with two, without a reference -, where a warning of
PHP is a refusal that names the order it stops on. `listVariables()` says what a
list reads of its lines: the keys whose value changes what is drawn.

The templates of the storefront modules are named as Smarty names them,
`module:<module>/<path>`, and looked for where the core looks: `modules/` of the
child, of its parent, then the module itself.
`SomcpToolListThemeTemplates::place()` says where the files of a template are,
for `templates/` and for a module, and `moduleRefusal()` which of a module cannot
be written: a module the theme does not show, a template of the back office, and
a new one named as a template the shop already draws, since the core would then
find two files for one template.

A script of the child is declared page by page under `assets.js` of its
`theme.yml`, on the pages of `SomcpToolGetThemeJs::PAGES` alone: the key `all`
and `custom.js`, which the core loads everywhere, would reach the cart, the
order and the account. PHP cannot read the grammar of a script, so
`SomcpToolUpdateThemeJs::problems()` refuses what would load another site or run
a text as a script, and each is declared with `defer`: it stays out of the
combined file of **Performance**, where one mistake stops every script.

An e-mail of the child is two files, `mails/<iso>/<name>.html` and `.txt`, and
the core takes both from the first folder that has one: the child, its parent,
then the shop. `SomcpToolListThemeEmails` is the one place that finds them, says
which belong to the sign-in or the payment (`parentOnly()`) and names a kept
version, `<name>.html.previous`: the form of an order status offers every file
of that folder ending in `.html`. Those of a module are named
`module:<module>/<email>`, as its templates are, and found by the same functions:
`modules/<module>/mails/<iso>/` of the child, of its parent, then `mails/<iso>/`
of the module itself. `place()` says where the files of either kind are, and
`mails/` of a module is never in the list of the templates.

Three lists are drawn inside an e-mail by templates of their own (`PARTS`): the
products and the discounts of `order_conf`, the links of `download_product`. The
core looks for each of their files on its own, in the language, then in English,
then in `mails/_partials/` of the shop, so `partFiles()` says what is sent where,
`fileOf()` gives the name of a file, their HTML being a `.tpl`, and
`sentInEnglish()` names the languages the English one of the child goes to.

`somcp_update_theme_template` writes one, or puts back the version kept before,
which passes the same check since the parent may have changed. The new text is
written whole beside the template, then put in place by the renames an image of
the child is (`SomcpToolUpdateThemeFile::put()`): all done, or every file left
under its name. The compiled templates are emptied after.
`somcp_delete_theme_template` gives one back to the parent, or to the module it
is of, and refuses one only the child has while another template of the child,
in `templates/` or in `modules/`, still names it
(`SomcpThemeTemplate::drawnBy()`): a page that draws a missing template stops.

`somcp_update_theme_email` always writes the two files of an e-mail, the one not
given as it is sent today, and puts them in place by one list of renames
(`SomcpToolUpdateThemeFile::steps()` then `moves()`): one that fails undoes both.
Both are kept at each write, the one that did not change too, so the version put
back is always that of one e-mail. With `start_from` it writes an e-mail the shop
has not, for an order status: the text it starts from is the measure of its
elements, and the names between braces are those `OrderHistory::sendEmail()`
fills (`SomcpThemeEmail::STATUS`). `SomcpToolCreateOrderStatus::statusesSending()`
says whether a status sends one: such an e-mail is not taken out from under a
status left with nothing to send, and `somcp_use_theme` names the statuses whose
e-mail leaves with the theme.
`somcp_delete_theme_email` takes both out the same way
(`SomcpToolUpdateThemeFile::keep()`), never one without the other, and the shop,
or the module, sends its own again. The module itself is never written. A list
drawn inside an e-mail goes through the same two tools, with
`listProblems()` for its check, and the compiled templates are emptied after.

`somcp_duplicate_theme` copies a child under another name. `files()` says which
files of a child the module writes, by their path: a file put there by hand is
left out and named, a symbolic link is never followed, and the versions kept
before a write are counted alone. The copy is made in a folder whose name starts
with a dot, which the core does not list, then renamed. `somcp_export_theme`
puts the same files in an archive.

`somcp_list_theme_changes` names all a child changes and works nothing out: each
kind comes from the function the tool of that kind lists it with -
`stylesheets()`, `scripts()`, `files()`, `ofChildOnly()` for the templates and
for the e-mails, and `SomcpToolGetThemeConfig::differs()` -, so the summary never
says another thing than the detail.

---

## AI providers

`SomcpProvider` (table `somcp_provider`) holds the keys, sealed with the
cookie key of the shop, and the AIs reached through O'So AI Relay. The built-in
assistant (`somcp_assistant.id_provider`), the chatbot, the rewriting of its
answers and the memory each name one: none reads another.

- **A provider serves the level it was added on and every shop under it**,
  beside those of the shop itself (`forShop()`): nothing is replaced, unlike
  the assistants, whose most precise level wins. `get()` only answers for a
  provider the shop may use.
- **What the provider says of the key is kept** (`state`): `refused` on a 401,
  or a 400 that names the key. A provider that is down changes nothing. An
  assistant whose key is refused never leads (`SomcpAssistant::answers()`) and
  the chatbot leaves the shop.
- **The list of models is kept too**, asked again once a day (`models()`). No
  page waits on a provider: once drawn, its script asks for each list that is
  empty or a day old (`somcp_models`), and `_provider_model.tpl` draws the two
  lists wherever a provider is chosen.
- **One in use is not removed** (`usedBy()`). Removing the AI of a computer
  revokes the token of its relay.
- `adopt()`, called by the update to 2.1.4, moves the keys an earlier version
  kept with each assistant, one provider per key and level, gives the chatbot
  the provider, the model and the cap of the assistant that answered for it,
  and drops the old columns.

## Data

Twenty-five tables, created by `sql/install.sql` and dropped by
`sql/uninstall.sql`: OAuth clients, pending requests, codes, access tokens,
refresh tokens, consents, the security log, the journal of calls, the
history of their changes and the files it keeps, deposits and deposited files, the
AI providers with the relays and their jobs, the built-in assistant's own (assistants, usage, threads,
messages, runs, scheduled tasks), the conversations of the chatbot of the
storefront and their messages, the marketing e-mails sent, and the counters of the public addresses.

The security log (`SomcpLogger`, table `somcp_log`) records connections,
refusals, tool calls and configuration problems. It never contains a token, a
code or a secret. Its lines are kept thirty days: `SomcpLogger::purgeIfDue()`
removes the older ones once a day, before a line is written or the log is
read and on the back office's pages, whether the log is on or off. With **Also write in PrestaShop's logs** on, each event also
goes to PrestaShop's own logs, as its name, its outcome and the employee only:
PrestaShop never empties them and its GDPR erase does not reach them. A line
about an order, a customer or a product also names it in their Object type
and Object ID columns (`Order`, `Customer` or `Product` and its number, the
sixth argument of `SomcpLogger::log()`), so the lines of one of them can be
found there. A line about a connection names none: an OAuth client is not an
object of PrestaShop.

The conversations of the chatbot of the storefront (`SomcpChatbot`, tables
`somcp_chatbot_conversation` and `somcp_chatbot_message`) hold what a customer
wrote, and the e-mail a visitor gives to be handed over. They are kept twelve
months after their last message (`SomcpChatbot::KEEP_MONTHS`), long enough to
answer a claim about an order, or less where the merchant chose it
(`SOMCP_CHATBOT_KEEP_MONTHS`, one of `KEEP_CHOICES`, read by `keepMonths()`
for each shop): `SomcpChatbot::purgeIfDue()` removes the older
ones once a day, and `SomcpChatbot::eraseCustomer()` removes those of one
customer at once. That runs whenever a customer is deleted, from the back
office, a tool or a module (`Somcp::hookActionObjectDeleteBefore()`), and when
the GDPR module of PrestaShop (`psgdpr`) erases one
(`Somcp::hookActionDeleteGDPRCustomer()`), which also removes the conversations
a visitor gave that e-mail in (`SomcpChatbot::eraseEmail()`). Its export of a
customer (`Somcp::hookActionExportGDPRData()`) holds his messages
(`SomcpChatbot::exportOf()`): the conversation, the date, who wrote and the
text. An account deleted while its e-mail is kept from signing up again stays
in the shop, marked as deleted, and keeps its conversations until the delay. A
visitor who gave no e-mail is reached by neither, since only the hash of his
cookie is kept: his conversations go with the delay.

The marketing e-mails the assistant sends (`SomcpMailing`, table
`somcp_mailing_send`) leave one row per message sent or tried: the shop, the
customer's id, the event (`abandoned_cart:42`, `campaign:spring-sale`), the
subject, the language, sent or refused by the mail server. No name and no
address: the address is read from the account at each send. One event is sent
once to a customer of a shop (`alreadySent()`), a shop sends
`SomcpMailing::hourlyCap()` messages an hour at most, and only an account with
**Newsletter** ticked receives one (`mayReceive()`; **Partner offers** is never
read). `audience()` is the same rule as a condition of a query, for
`somcp_list_marketing_recipients`, as `languageSql()` is that of `languageOf()`,
the language a customer is written to in: each pair changes together.
`notSentSql()` is `alreadySent()` for a query, and `notSentAboutSql()` the same
for a key that ends with a number the query reads, as the order of
`somcp_list_orders_to_follow_up`. `noneSinceSql()` leaves out who got a message
of a kind in the last days, whatever it was about, for
`somcp_list_wishlist_price_drops`.
`ordersAfterSql()` says which orders followed a message, for
`somcp_list_marketing_sends`: the valid ones of the same customer within
`ORDER_DAYS` days, each given to the last message sent to him before it, so no
order is counted twice. Nothing in a message records that it was opened.
`SomcpMailing::eraseCustomer()` removes the rows of a customer when he is
deleted and when the GDPR module erases him. Its export of a customer
(`Somcp::hookActionExportGDPRData()`) holds them after his messages with the
chatbot (`SomcpMailing::exportOf()`): the subject, the date, the event, sent or
failed, and when he unsubscribed. An address without an account has none. An
account deleted while its e-mail is kept from signing up again keeps its rows,
as it keeps its conversations.

Every one of these messages carries a way out. `SomcpMailing::unsubscribeUrl()`
builds the address of a customer, signed with a key of its own kept for all
shops (`SOMCP_MAILING_LINK_KEY`, made the first time it is needed): emptying it
kills every unsubscribe link and nothing else. A send runs inside
`SomcpMailing::sending()`, which holds that address while `Mail::send()` works;
the hook `actionMailAlterMessageBeforeSend`, which PrestaShop runs for every
e-mail of the shop, then adds `List-Unsubscribe` and, over https,
`List-Unsubscribe-Post` to that message (`SomcpMailing::alterMessage()`) and to
no other. Unsubscribing (`SomcpMailing::unsubscribe()`) writes the column
`newsletter` of the account alone, as the newsletter module of the shop does,
so an old account that today's rules would refuse can still leave, and dates
the last message sent to the customer (`date_unsubscribed`).

A marketing message looks like the other e-mails of the shop. It is one more
layout of PrestaShop's e-mail themes: `actionListMailThemes` adds
`somcp_marketing` to each theme (`SomcpMailing::addToThemes()`), so **Design >
Email Theme > Generate emails** writes it in the theme the merchant picks, in
every language of the shop, as it writes the order confirmation. The layout is
a Twig file of `mails/layouts/` that extends the layout of that theme
(`somcp_parent`, handed by `actionBuildMailLayoutVariables`): its header with
the logo, its footer, its fonts and colours. A theme is built as PrestaShop's
Modern one (blocks of MJML) or as its Classic one (rows of a table), read in
its own layout, and each kind has its file; a theme without a layout of its own
gets none. The files shipped, `mails/<iso>/somcp_marketing.html` and `.txt` in
the four languages beside the templates of `SomcpNotify`, are that layout
generated in the Modern theme, the default of a shop:
`dev/mail-templates.sh <shop>` writes them again when a layout changes. Our
layout keeps the styles of the theme's layout and does not add the fonts
PrestaShop's own Modern e-mails fetch from Google: a marketing e-mail must not
tell another site who opened it.

What a message says is the merchant's: a list of blocks - headings, texts,
pictures, buttons, separators - as many as he wants, in the order he wants.
The module decides none of it; it only keeps a block from being markup. A
block is words and addresses: `SomcpMailing::content()` refuses `<` and `>`,
any `{variable}` but `{firstname}` and `{lastname}` (PrestaShop 8 fills the
variables of an e-mail one after the other and PrestaShop 9 in one pass, so a
`{shop_name}` in a text would read differently on each), and names each problem
under its block. Two addresses are not treated alike. A link is followed by a
reader who chose to, so it may lead anywhere over https, and the preview of
`somcp_send_marketing_email` lists every link with `external` for a site that
is not the shop (`SomcpMailing::links()`). A picture is loaded by mail software
when the message is opened: from another site, that site would learn who
opened it, so a picture is always one of the shop.
`somcp_upload_marketing_image` puts a banner or a photo there once
(`SomcpMailing::keepPicture()`, under `img/cms`, named after what the file
holds), and its address goes in the message of every customer.

`SomcpMailing::templateVars()` fills the two names, then hands each value
twice, escaped for the HTML file and plain for the text file: the blocks as
one, `{content_html}` and `{content_txt}`, the address of the shop and the
address to unsubscribe. The blocks are drawn by
`views/templates/front/mail_marketing.tpl` with no font and no colour of text
of their own: those are the theme's, set around them by the layout. That
template is compiled apart with PrestaShop's automatic escaping off, so the
`escape` written on each variable applies whether the message is sent from the
shop side or from the back office.

The path of a message, from `somcp_send_marketing_email` to the customer:
the tool checks the call, every mistake in one refusal, and refuses a shop
whose **Advanced Parameters > E-mail** is on **Never send emails**. Who does
not get the message is then an answer, not an error (`already_sent`,
`not_allowed`, `hourly_cap`), so a batch goes on to the next customer.
`SomcpMailing::send()` takes a lock by customer and event, writes the row as
refused before the mail leaves, so the cap of the hour counts a message even
when the request dies on the way, and hands the message to `Mail::send()`
inside `sending()`. `Mail::send()` answers that all went well when the shop
sends no e-mail and when a module stops the message: the module only believes
it once PrestaShop handed the message over for its unsubscribe headers
(`alterMessage()`), which it does for a message about to leave and no other.
The row then becomes `sent`. A message that did not leave stays `failed` and is
never said sent; a later call tries it again.

A visitor is known by the SHA-256 of his `chat_session` cookie, never by the cookie itself, and a customer by the shop's own session,
never by an id the request carries: the address of the bubble
(`controllers/front/chatbot.php`) finds the conversation from them alone
(`SomcpChatbot::conversationOf()`). The cookie of a visitor lasts the visit:
nobody the shop knows wrote, the next person at the same screen must not read
it, and what the team answers reaches him by e-mail. When he signs in, what he
wrote becomes his (`SomcpChatbot::adopt()`) and the cookie ends, so the next
person who signs in from that browser takes nothing of it. Customer or visitor
(`whose()`, read by every query of a list or a limit), he has
one conversation per request: the bubble lists them (`requests`,
`SomcpChatbot::requests()`, each named by the first summary the team was given
or by his first words), opens one by its number (`request`, only ever his: any
other number gives the one he last wrote in) and starts another (`new`,
`SomcpChatbot::newRequest()`, which gives back the last one while it is
empty; a visitor keeps his cookie and solves the robot check again). Starting
another is for the customer groups the merchant gave several requests to
(`mayHaveMany()`, off until he does): the bubble of the others has no button
for it and the address answers `failed`. Their list is only drawn when they
already have two, and a conversation that reached its limit of tokens goes on
in the next one by itself (`roomFor()`, asked before a message is written),
unless the team holds it.
`requests()` first brings the answers of the team into every request
handed over, so the closed chat counts each one answered since he last opened
it; a request is `answered` only while the last message is the team's. Before a handover the model reads those already with the team
(`my_requests`) and passes the number of one about the same thing as `request`
to `hand_over`: the conversation then goes to the thread of that one, and only
reads what the team writes there from then on (`id_thread_from`). A thread the
team closed is never joined: a new one is made. Whether two
requests are about the same thing is the model's judgment; that one
conversation never has two threads is the shop's. Its settings are those of the page
Chatbot (`SomcpChatbot::settings()` and `saveSettings()`, keys
`SOMCP_CHATBOT_*`, written at the level the back office edits): the provider
that answers (`SomcpChatbot::PROVIDER`), the model it answers with
(`SomcpChatbot::MODEL`, one of those the provider lists, picked when empty),
the name, the blocks of the
instructions (`SomcpChatbot::BLOCKS`, a window and a form of their own), the
services switched on (`SomcpChatbot::SERVICES`), the buttons of a product card
(`SomcpChatbot::CARD_BUTTONS`), the contact of Customer
Service the messages go to, read at the time of use by
`SomcpChatbot::contact()`, and the CMS page of the privacy policy.

The bubble is only on the shop while its provider can answer:
`SomcpChatbot::silentBecause()` says `none` (no provider, or one deleted) or
`refused` (its key was refused), and the page Chatbot then says so. A relay
that is offline is not one of them: it comes back by itself. Nothing of the
built-in assistant is read: switched off or at its cap, it changes nothing to
the chat of the customers.

The texts of the look - the welcome, the questions, the words of the button of
each model - are kept once per language, by `id_lang`, in the JSON of
`SOMCP_CHATBOT_DESIGN` (`SomcpChatbot::kept()`). `design()` reads them in one
language: the text of that language, else nothing, which the page turns into
the module's own words in the language of the visitor. The form shows those
same words in each language until the merchant changes them
(`Somcp::chatbotWords()`), so the chat is ready in every language of the shop
and the form never says anything else than the shop. Those words saved as they
stand (`OWN_TEXTS`, `OWN_QUESTIONS`) are not kept as the merchant's. A text kept before the
languages had theirs is a plain string and is read as the default language's. The form posts each field
as `name[id_lang]` from `_lang.tpl`, PrestaShop's way of showing one language
at a time with its list beside the field, and only the languages posted are
written.

Each kind of page of the shop has a welcome of its own (`SomcpChatbot::PAGES`,
a kind to the `php_self` of its pages; `pageKind()`). `Somcp::chatbotWelcome()`
takes what the merchant wrote for the kind (`SOMCP_CHATBOT_PAGES`,
`pageTexts()`), else the module's own words for it (`OWN_PAGES`), else the
general welcome. A field absent from `SOMCP_CHATBOT_PAGES` was never changed; one
that is there and empty was emptied, and gives way to the general one:
`savePageTexts()` takes null for a field that still holds the module's words.
A text names the page through `MARKERS`, written `{product}`: `fill()` puts
the names in, read from the controller by `Somcp::namesOnPage()`, and answers
nothing for a text that names what the page has not, so a question is left
out rather than shown with a hole. These names are those the page shows to
everyone, so a page cache changes nothing. A shop updated from before keeps
its own general sentence and questions on every page
(`Somcp::keepChatbotWelcome()`, once, from the upgrade script).

The model knows the page a message is written from (`SomcpChatbotPage`), or
"this one" would name nothing. The page carries its kind and the number of what
it shows (`shown()`), the same for every visitor; the script sends them with
`send` and `again`, with the version chosen on a product page since. The number
comes from a browser: `told()` reads what it stands for again from the shop, for
who writes, by the rules of the page itself (product and category access, the
order of the customer alone), and tells nothing of what he may not see. Only
names of the shop go in the instructions. The words of a search, and the title
of a page the module does not know (a blog, the page of another module), come
from the request: they go at the head of the customer's own message
(`before()`), marked, and are not kept with it. `shop_products` takes that
`id_product` in place of words, and then reads that product alone.

The page Chatbot is five blocks one under the other: four are one form, so any
of their **Save** keeps them all, and the fifth is the list of the
conversations. The texts of the kinds of page nobody touched are not posted: in
many languages they would go past `max_input_vars`.

The closed chat shares the screen with what the shop already draws there.
`avoid()` asks the page what is under the button (`elementsFromPoint`) and,
for anything that stays on the screen while the page scrolls and is no veil
over it, moves the chat above it (`--somcp-chatbot-clear`), again when the
page is resized or clicked, since a cookie band goes with a click: nothing is
known of the module that drew it, so it is a guess, and each model has pixels
the merchant adds by hand (`lift`, `inset` of its look, `OFFSET_MAX` at most).
Up to 520px wide the closed button is smaller, the tab has no words, and
`away()` takes the chat off the screen while the visitor scrolls down and
brings it back when he scrolls up or an answer waits.
Open, it takes the screen there: `hold()` keeps the page behind still and
puts it back where it was, and while a field has the focus `fit()` gives the
chat the place and the height of `visualViewport`, since a keyboard covers a
page without making it smaller and Safari then moves the whole of it.

The bubble itself is `views/js/chatbot.js` and `views/css/chatbot.css`, plain
JavaScript and a style sheet scoped under the class `somcp-chatbot`, so the
theme is left alone. `Somcp::hookActionFrontControllerSetMedia()` registers
them while the chatbot is enabled and **Chatbot on the shop** is on, on every page of the shop but the
checkout, the forms of the customer account (sign-in, details, addresses,
returns) and the PDF documents
(`SomcpChatbot::HIDDEN_ON`, `SomcpChatbot::shownOn()`) and the module's own
pages, with one `Media::addJsDef()` holding the addresses the bubble calls and
loads and its texts, nothing about the customer. The script asks for the
conversation only when the bubble is opened: an `open` without the robot
check finds an existing one, and a new one is opened once the widget of
`views/js/altcha/`, loaded at that moment, has solved the check without a
click. What a customer or the merchant wrote goes on the page with
`textContent`, never as HTML. An answer of the chatbot is written by
`views/js/chat-text.js` (`window.somcpChatText`), the Markdown writer the
chat of the back office uses too (`views/js/assistant.js` calls the same
one): it escapes the text first, then turns bold, lists, links and tables
into the few tags it knows. The same file holds the microphone of both chats
(`dictation()`): the speech recognition of the browser writes into the field,
started again after each silence until the button is clicked, the message leaves
or nothing has been said for a minute. No sound reaches the shop, and no
button is drawn where the browser has none. It also writes out an answer just
received, a few words at a time (`write()`), and names the time zone of the
browser (`zone()`), which goes with each message. The files of the bubble are loaded
under an address that carries the version of the module and their date
(`Somcp::viewUrl()`), so no cache serves those of the version before.

The look is the merchant's, not the theme's: the chat has its own font and
colours, and `SomcpChatbot::DESIGN` keeps what he chose on the page Chatbot,
checked by `SomcpChatbot::design()` when saved and when read. A model out of
three (`SomcpChatbot::MODELS`: `window`, a card above a round button; `tab`,
a tab on the edge of the screen the chat unfolds beside; `pill`, a light
card under a button with words, the one of a look never saved), each with a look of its own (`looks`: a
colour, from which the script works out the ink that reads on it, the side
of the screen, the words of the button), then the welcome, up to four
questions to start from, and an icon. `SomcpChatbot::saveDesign()` saves
what a form sent and leaves the rest: the page sends the general welcome, **Apply**
on the card of a model its name alone, the window **Edit** opens the look
of that model, in use or not. That window shows the chat beside its fields, as
the blocks **Appearance** and **Welcome and questions** do for the model in use:
`Somcp::chatbotConfig()` builds what the script of the chat is given, once,
for the page of the shop and for this preview, which adds `preview` to it.
The script of the page Chatbot writes it into a frame that may run a script
and nothing else (`sandbox="allow-scripts"`), with the three files of the
shop; in a preview `chatbot.js` calls nothing, keeps nothing and answers
with the example it was handed. The icon is
a picture kept under `img/cms` by `SomcpChatbot::keepIcon()`, through
`SomcpMailing::keepPicture()`: only an address of that shape is ever given
to the page; without one the chat wears the face the merchant picked among
`SomcpChatbot::FACES` (`faceFile()`: `views/img/chatbot-<name>.svg`, the
first, the circle of dots, being the one a new chatbot wears, and
`chatbot.svg` for the robot, the name it had when it was the only face;
`assistant-<provider>.svg` for the logos of the providers, `LOGOS`, which
the module never picks by itself), and
the drawing of the script only when no picture loads. The three models share one script and one behaviour: the
message shown at once and marked when it could not be sent, the line that
says an answer is being written, a field that grows, Enter to send, Escape
to close, and the chat found open again on the next page of the visit
(`sessionStorage`).

The robot check of a new conversation is never felt. `begin()` asks for the
conversation the moment the chat opens, so the check is solved while the
visitor reads the welcome and writes, and whoever needs the conversation
waits on that one answer. A message sent before it is done leaves the field
at once, shows with the sign that an answer is being written, and goes when
the conversation is open; nothing in the chat waits for the check with a
field or a button switched off. A message that did not go through, or that
the shop kept without an answer coming, stays in the conversation with a
word and **Retry** under it: the first is sent again, the second asks the
action `again` of the address, which answers the last message of the
customer the conversation already keeps and writes none.

What the chatbot may look up is a list of services (`SomcpChatbot::SERVICES`),
each a switch of the page: `pages`, the pages of the shop, its contact
details, its stores and its carriers, `products`, the catalogue, `orders` and
`cart`, both below. `shop_products` searches as the
search of the shop does (`Search::find()`), in the context of the request,
so for the groups and the prices of the customer who asks; the link, the
price and the picture of each product are worked out here, the same way on
PrestaShop 8, whose search hands them, and 9, whose search hands bare rows.
The model reads no picture. What a card needs is kept aside by link while
an answer is written, and `cardsOf()` keeps the products whose link the
answer gives: a product found and left out has no card, and the model
cannot show one it never found. The cards are stored with the answer
(`products` of `somcp_chatbot_message`) and read back through `cards()`,
which hands only the fields of a card, each of its kind.

`productRows()` reads the search of the shop and the products whose name
holds every word, `PRODUCTS_POOL` of each, and `bestFirst()` puts first the
names that fit (`fitOf()`): the fewest words missing, then the model asked
before those named after it (iPhone 11 before iPhone 11 Pro), then the
shortest name. No list of models is written anywhere: `namesModel()` looks
at what follows the number. The model gets `PRODUCTS_MAX` products whole in
`products`, `PRODUCTS_MORE` by name and price in `others`, and `not_listed`
says how many more there are. `cheapest_first` puts the lowest price first,
among the products that fit best only: across the whole search, a screw would
be the cheapest battery.

The price, the link and the button of a card are those of one combination
(`opensOn()`): the one the page opens on, or the first that can be ordered.
`price_from` is the lowest of the others: the card then reads From that
price and cannot buy, since its button would charge the other one; `view`
takes the place of `order` and `add`. A product of `COMBINATIONS_LINKED`
combinations at most gives those of another price their own `url`, so their
own card, where the addresses of the shop tell them apart.

What the model must know of a result travels in the result (`note`,
`why_not`, clear keys), not in the instructions nor in the description of a
tool: every message pays for those.

A product found is handed with what makes it worth its price
(`dealOf()`, for the product and for each of its combinations): the price
paid, and when it is on sale the price before (`regular_price`), the
reduction (`discount`, a percentage or an amount) and its end
(`discount_until`); `quantity_prices` gives the price each from a quantity
where the shop sells cheaper by quantity. Prices are rounded to the
currency, as the shop shows them. A product sold in several versions lists
them in `combinations` (`combinationsOf()`, from
`Product::getAttributesResume()`): each with its `id_product_attribute`, what
it is ("Size: M, Color: Red"), its price and whether it can be ordered now,
`COMBINATIONS_MAX` at most, the rest counted in `combinations_not_listed`.
A pack lists what it holds in `pack` (`packOf()`, from `Pack::getItems()`).
`shop_deals` lists what the page Prices drop lists (`Product::getPricesDrop()`),
each with its deal. With the pages, `shop_contact` gives the stores of
Contact > Stores with their opening hours by day, and `shop_delivery` the
carriers of the zone of the country asked, else of the customer's cart, else of
the shop. Each line holds all that decides it: its delay, its price list
(`carrierRanges()`, by weight or by amount, left out when an exact price
answers) and what happens past it, its
limits of weight and size, the amount and the weight that make it free, and
the offers that do (`deliveryOffers()`: the cart rules that apply by
themselves and the codes ticked Highlight, never another code), with what the
cart still lacks. When the cart holds products each line also gives what that
cart pays (`price_for_cart`, `cartDelivery()`, the delivery options of the
checkout). For a product named, `productsDelivery()` asks the checkout too: it
writes a cart for the time of the question, straight to the tables so that no
module takes it for the cart of a customer, and removes it; `why_not` says why
a carrier is left out. `free_from` is said carrier by carrier, and only when
it is sure (`freeDelivery()`): a module on the hooks of the free price and
weight is asked as PrestaShop asks it, a carrier priced by its module says it
is worked out at checkout, and with an override of how a cart is priced the
cart is what says it. The tools of the chatbot read code of `tools/` (the pages, the
contact details, the stores), which the route of the chat does not load:
`execute()` registers an autoloader for those classes, and
`dev/shop-tests/chatbot-route.php` runs the tools as that route does.
`shop_vouchers` lists the discount codes the shop shows in the cart
(`CartRule::getCustomerCartRules()` with highlight only), those this
customer may use today: a code the merchant did not tick Highlight for may
be one he keeps for some customers, so it is never listed.

The merchant chooses the buttons of a card and their order on the page
Chatbot (`SOMCP_CHATBOT_CARD_BUTTONS`, codes of
`SomcpChatbot::CARD_BUTTON_CODES`): `order`, `add`, `view`, `ask` and
`alert`. Never saved,
they are `order` and `add`; saved empty, a card only opens the product.
`buttonsOf()` keeps those that do something for a product - `order` and `add`
only for one that can be bought as it is (`buy`) - and is the one list the
card draws (`buttons`), `shop_products` hands the model and, through the
setting, the instructions name: the model never sends a customer to a button
his card does not have. The modules on `actionSomcpChatbotCardButtons` then
answer for that product, one by one (`buttonsFromModules()`): a list replaces
the buttons, `answeredButtons()` keeps what may be drawn of it, and a button
of a module is an entry with a `label` and the `url` of a page of the shop.
It is fired in `shopProducts()` alone, so the card, the model and the row all
hold that one answer; `keptButtons()` reads a row back by the same rules. The
contract is in [EXTENDING.md](EXTENDING.md#the-buttons-of-a-product-in-the-chat).

A product in several versions is chosen on its card
(`SOMCP_CHATBOT_CARD_CHOICE`, on unless saved as no, up to
`COMBINATIONS_MAX` versions). `choicesOf()` gives the card the groups of
attributes of the product page and each version with its price, its picture,
its page and its own buttons, worked out for the cards shown alone and kept
with the answer, so reading a conversation again asks nothing of the
catalogue. The card names no version (`id_product_attribute` 0) until the
customer chooses; one named in the conversation has the address
`combination_url` with its number, kept as `said` so it leaves the text the
customer reads. Without the choice, or past that number of versions, the card
opens the page: `cartChange()` too refuses a product whose version nobody
named.

A product made for the customer goes through `SomcpChatbotCustomization`, for
the card (`action=customize` of the route, then the cart of the shop with the
number it answers) and for the tool of the cart (`customization`): one list of
fields, one check, PrestaShop's own tables. A picture only comes from the card.

`SomcpChatbotModules` is what the other modules bring: tools
(`actionSomcpChatbotTools`, called by the model under `mymodule-name`), blocks
on a card (`actionSomcpChatbotCardBlocks`) and the form of a block
(`actionSomcpChatbotCardSubmit`, `action=module` of the route). A block is
data the script draws, so no module puts markup in the chat, and the form is
asked of the module again before its values are checked.

The badges of a card (`flagsOf()`) are those the lists of the shop print, read
from the listing presenter of PrestaShop, so with those a module adds on
`actionProductFlagsModifier`. They are worked out for the cards shown alone and
never handed to the model.

From three buttons on, the script draws them round and side by side, each with
its words in `title` and `aria-label` (`settle()` in `chatbot.js`); the button of a
module keeps its label, since no drawing says it.
A card kept before that has no list and gets the one
of the setting. `ask` sends a question about the product as the customer's
own message, through the same `say()` as a question of the welcome. Its
sentence comes with the button (`text`), written by `buttonsOf()` from the
name on the card each time the card is read, in the language of the page:
one kept in the row is not used. `alert` opens the page of a product for sale
that has no stock left, where `ps_emailalerts` offers to write when it is
back: `alertsWork()` asks, once for a search, what that module asks before it
draws its block. A card keeps its `alert` as it was made. `order` and `add` put the product in
the cart as the theme's own button does: a POST to the cart controller of
the shop with the token the page holds (`prestashop.static_token`, never
kept with a card, which outlives a visit), then the `updateCart` event the
theme listens to. **Order** then goes to the checkout. What the cart
refuses is settled on the page of the product, where the card sends.

`cart` gives the model `my_cart` and `cart_change`, which sets how many of
a product the cart holds. The cart is the one of the request
(`Somcp::legacyContext()->cart`), so of the customer who writes: there is
none to name. `cartChange()` goes through `Cart::updateQty()`, so the stock
and the minimal quantity of the shop decide, keeps a cart not saved yet as
PrestaShop does at the first product, and refuses a product that is not
sold or asks for a text, and a combination that is not one of the product.
The combination is the one the customer chose, from the `combinations` of
`shop_products`; left out, the one the page opens on. An answer that changed the cart says so (`cart`),
and the bubble emits `updateCart` for the theme with a reason of its own,
as its cards do: with `add-to-cart` the cart module of PrestaShop answers
with its window, which would open behind the chat.

`orders` is the third service, off until the merchant turns it on because
it sends personal data to the provider of the model. `my_orders` exists
only for a conversation of a signed-in customer: `tools()` does not offer it
to a visitor and `execute()` refuses it for one, and it reads the orders of
`$conversation['id_customer']`, never of a customer the model names, so
nothing written in the chat reaches the orders of somebody else. It hands
the reference, the state, the lines and the parcel, and no address, name or
payment detail.

The chatbot creates no account and takes no personal detail: what turns a
visitor into a customer is done by the pages of the shop, where he ticks
what he agrees to. `SomcpChatbot::actionLinks()` lists the pages the chat
sends to - sign in, create an account, follow an order without one, the
cart - for the instructions of the model and for the page, and the bubble
draws a button under an answer that gives one of those links.

Who gets the chat is decided by customer group (`SomcpChatbot::GROUPS`, the
block Customers of the page): `groupOf()` is the default group of a customer
and PrestaShop's group of visitors for whoever is not signed in,
`offeredTo()` is asked by the hook that would load the bubble and again by
the address the bubble calls, so a group switched off cannot write to it
either, `mayHaveMany()` says whether several requests are allowed, and `customerLimit()` gives the tokens of 24 hours `limitReached()`
holds someone to: the limit of his group when it has one, otherwise the one
of the page. A page of the shop therefore differs by group, as its prices
already do.

Nothing about a customer is ever in the page: a cache that keeps it would
hand it to the next visitor. A signed-in customer's own welcome - a title
with his first name and, on his birthday, the message of that day
(`SomcpChatbot::hello()`) - comes in the answer of `open`, which is never
cached, and the script puts it over the welcome of everybody. The module's
own title is said by the controller, in the language of the request: the
module itself may have been built before the request knew its language.

The answer (`SomcpChatbot::answer()`) reaches the model of the settings
through the same `SomcpAssistantChat::providerOf()` as the built-in assistant,
given `SomcpProvider::answering()`: a provider and a model in the shape of an
assistant whose id is 0. Its tokens are recorded under that 0, which
`monthOfChatbot()` reads and the caps of the built-in assistant leave out.
`SomcpChatbot::limitReached()` is asked before every call: the four limits of
the page Chatbot (`SomcpChatbot::LIMITS`, 0 for none) are the tokens of the
calendar month, those of the conversation, and over a rolling 24 hours those of the answers to the
same customer, or to the same `session_hash` for a visitor, and to the whole
shop (`SomcpChatbot::tokensSince()`, which the page also shows). Neuron receives the twenty messages before the
question in an `InMemoryMessageStore` held for that call: the conversation
lives in the chatbot's tables only. What the model is told is
`SomcpChatbot::instructions()`, in English, then the instructions of the
merchant, a heading per block of `SomcpChatbot::BLOCKS`; nothing of the
customer goes in it. The block **Words to avoid** is told to the model,
which still writes some: `withoutWords()` looks for them in
the answer (`wordsIn()`, whole words, capitals and accents aside, plural and
feminine included) and, when
one is there, calls the model once more with the message alone - no
instructions, no tools, no conversation, and no rule but the list. The new text
is read between `<final>` marks (`finalOf()`), since a model may think aloud, and
taken only when it is not much longer and has the links and the figures of the
first (`factsOf()`); otherwise the first answer stands. Whichever it is, a word
still there is taken out by the module itself (`cutWords()`), past a limit of
tokens too: its sentence goes, or the word alone beside a figure or a link.
`SomcpChatbot::REWRITE` switches that second call off, the answer being then
shown as it is, and `REWRITE_PROVIDER` and `REWRITE_MODEL` say who makes it
(`rewriter()`): the provider of the chatbot unless another is chosen. Its
tokens are the chatbot's. It is asked once per answer, and never past a limit of tokens. The first answer
is kept in `original`, read by `originals()` for the windows of the back office
and never by `messages()`, which answers the customer.

While **Shop pages and contact details** is on (`pages` in
`SomcpChatbot::SERVICES`), the model is offered four tools of the chatbot's
own (`SomcpChatbot::tools()`), read only and never a tool of
`SomcpToolRegistry`: `shop_pages` (the active CMS pages of the shop, each with its address),
`shop_page` (one of them through `SomcpToolGetCmsPage::cmsPage()`, its text
without markup), `shop_contact` (the filled fields of
`SomcpToolGetContactDetails::details()`, the link of the contact page and the
stores) and `shop_delivery` (the carriers, described above),
in the language of the conversation, falling back to the shop's default.
They are `FrontendTool`s: `answer()` runs each call with
`SomcpChatbot::execute()` and hands the results back in the same request, at
most `SomcpChatbot::MAX_TOOL_ROUNDS` rounds, each counted in the tokens of the
answer and each preceded by `limitReached()`. A call and its result are not
stored: only the question and the final answer are. With no answer, `send` says
`limit` (a cap or a limit reached) or `failed` (logged as `chatbot_failed`, without the
customer's text), and the message stays kept.

One more tool, `hand_over` (`SomcpChatbot::HANDOVER_TOOL`), is offered
whatever the services switched on: when the chatbot cannot help or the
customer asks for a person, it passes the conversation to **Customer
Service** as the contact form of the shop does. It writes a `CustomerThread`
of the contact of the page Chatbot (`SomcpChatbot::contact()`), in the
conversation's shop and language, and one `CustomerMessage` holding the
summary the model wrote, signed `[name of the chatbot]`, and nothing else: on that thread a button opens the
conversation itself, drawn as the customer saw it (`threadTalk()` in the main
file, `_conversation.tpl`, also the window of the page Chatbot). The page of
a thread has two forms, and the button is on both: the one behind the
`customer_threads` feature flag names the thread in its route
(`customerThreadId`), the other one, which 8.0 links to and a shop has while
the flag is off, in its query (`id_customer_thread`); `conversation.js` puts
the button beside the one that forwards the thread, under the name each form
gives it. For a signed-in customer the thread is filed on the order the
request is about (`SomcpChatbot::orderAbout()`): the reference the model
gives as `order`, offered with `my_orders`, or else the one order of his the
summary names, so the page of that order shows the request too. An order
that is not his files nothing and never stops the handover. It
then sends the core e-mail `contact` to that contact when it has an address
(a failure is logged as `chatbot_handover_mail`, with the id of the thread
only). A visitor gives an e-mail address in the chat, kept in `email` of the
conversation; a logged customer is always answered at the address of his
account, whatever the model passes. The domain of a visitor's address has to
receive e-mail (`SomcpHttp::takesMail()`: an MX, or failing that an address):
otherwise nothing is passed on and the model asks him to check it. A DNS that
does not answer refuses nobody: before a no, a domain of the shop itself is
looked up. The sign-in of `authorize.php` has no such check: only the address
of an employee gets in there. The thread is kept in
`id_customer_thread`: a second handover adds its own summary to it and opens
it again, and a thread the merchant deleted makes a new one. A thread or a message the shop could not
save is not a handover: the model is answered an error, no e-mail is sent, no
empty thread is left, and `chatbot_handover_failed` is logged with the id of
the conversation only.

What the team answers in that thread comes back to the bubble: `open` and
`poll` first call `SomcpChatbot::merchantAnswers()`, which copies each message
of an employee that is not private, once (`id_customer_message`), with the
role `merchant`, its own date and as plain text. The bubble shows it with a
headset, never the face of the chatbot nor the figure of the customer, and writes **Answer of the
team** beside its hour; the model reads it among the earlier answers, marked
`[Team]`. A failure is logged as `chatbot_merchant_failed`, with the id of the
thread only, and the call goes on with the messages it has.

For the hours of **The chatbot answers again after** (`SOMCP_CHATBOT_RELAY`,
one of `RELAY_HOURS`, 24 by default) the team holds the conversation, which
`SomcpChatbot::relay()` reads at each message rather than keeps as a state:
`told` after a handover (`date_handover`), `team` after the last answer of the
team. The status of the thread is not read: PrestaShop closes a thread each
time an employee answers it. While the team holds it, `send` writes the
message of the customer in the thread itself (`SomcpChatbot::forward()`, with
the e-mail of the contact form), so nothing is left for the model to promise:
told, the chatbot still answers, without `hand_over` and told the team has the
messages; once the team answered, `SomcpChatbot::answer()` gives `team` and no
answer, and the bubble says the team has the message. A message that could not
be written in the thread is answered by the chatbot as if the team had nothing.

The page Chatbot lists the hundred most recent conversations of the shop being
edited (`SomcpChatbot::recentConversations()`) under its settings, and opens
one in a window, as the Security log opens a call: the eye is a link to the
page with `somcp_chatbot_conversation`, and `Somcp::chatbotConversation()`
answers nothing for a conversation of another shop. It reads only. The link to
the thread is drawn for an employee who may view **Customer Service**, and
only while the thread exists.

Uninstalling removes the tables, the hidden back office tabs, the settings, the
deposit folder, and the six hooks somcp declared - two for the tools and the
prompts of other modules, four for the chat of the shop
(`Somcp::declareToolHook()`) -, each unless another module is still attached
to it.

Updating in place plays the files of `upgrade/` newer than the version the
shop holds. They reuse what the install runs (`installDatabase()`, which adds
the tables and columns a shop lacks, `installTabs()`, the hooks of the
install), and `dev/shop-tests/upgraded.php` checks that a shop updated from
the last release holds the same hooks, tables, columns, keys and pages as a
fresh install.

PrestaShop does not always play them: PrestaShop 8 waits for the **Update**
button after an archive is dropped, and files copied over FTP call nothing.
`SomcpUpgrade::finish()` plays what is missing on the first page of the back
office a signed-in employee opens, one page at a time (`GET_LOCK`), then sets
the version PrestaShop holds. It knows the work is done from
`SOMCP_UPGRADED`, a mark that changes with `sql/install.sql` and the last
script, so a test build put over another one of the same number is finished
too. That plays the last script a second time: **every script of `upgrade/`
must be safe to play again**. When one fails, the reason goes to PrestaShop's
logs, the next page tries again, and the back office opens meanwhile:
`SomcpProvider::ready()` gives no provider and no assistant while their table
is missing.

---

## History of calls

`SomcpToolRegistry::run()` is the one door every tool goes through - the MCP
endpoint, the runners of compact mode, the built-in assistant, PrestaShop's own
MCP server - and it opens each call in `SomcpHistory` and closes it there. A
call that only reads leaves a line of `somcp_call` while the security log is
on. A call that changes the shop is watched, unless **Keep the history of
changes** is off.

- **Two ways of seeing a change.** The hooks of `SomcpHistory::HOOKS` tell the
  objects PrestaShop adds, updates and deletes, read before and after
  (`stateOf()`). Everything else is a statement: `SomcpWatchedDb` takes the
  place of the connection PrestaShop opened (`Db::$instance`, the same link,
  no override) and shows each statement that writes to `SomcpRows`, which
  reads the rows it is about to touch and reads them again once it ran: one
  table or several joined, a list of values, `INSERT ... SET`, a row replaced,
  and a small table read whole when the rows come from another query. A row
  an object of the same call already tells is left out
  (`SomcpRows::withoutObjects()`), as are the tables PrestaShop fills from the
  others (an index, a cache). A statement that cannot be read row by row is
  kept as a statement, which refuses the undo of its call.
- **Doctrine.** What the newer half of PrestaShop saves does not go through
  `Db`: a translation, most of what the pages of PrestaShop 9 write.
  `SomcpWatchedDoctrine` listens to the statements of PrestaShop's Doctrine
  connection, puts their values in place and hands them to `SomcpRows` like
  any other, read on Doctrine's own link so that a statement inside a
  transaction is read with what the transaction wrote. It starts listening
  when the call opens, and again when a tool boots PrestaShop's kernel
  (`SomcpBackOffice::asBackOffice()`), since the connection does not exist
  before. A row that was added is not read right away: Doctrine asks for its
  number after the statement, and a read in between makes MySQL answer 0. It
  is read before the next statement or the next write through `Db`, or when
  the call ends (`SomcpHistory::readAdded()`).
- **The objects of a module.** A slide or a reassurance block is an object of
  its module, whose class the request that undoes the call does not know:
  the file a module's class is declared in is kept when its object is first
  seen (`SomcpHistory::known()`), and loaded from there.
- **The files.** For the time of the call `SomcpWatchedFiles` stands where
  PHP's own handling of local files stands, hands every operation over
  unchanged, and tells `SomcpFiles` about a file right before it is written,
  removed or moved: no tool says what it writes, and what the core or another
  module writes is seen too (the pictures PrestaShop removes with an object).
  At the end of the call a file that is no longer what it was becomes a change
  `file:<path>`, and the file as it was is kept once per content: in
  `somcp_file` up to 2 MB a file and 16 MB a call, beyond that as a copy made
  before the write in `var/somcp/history/` (`COPIES`, closed as the deposits
  are), up to 64 MB a file, 256 MB and 5,000 files a call. An undo copies it
  back file to file. Three ways of writing need more than a file opened:
  - a folder renamed as a whole (an uploaded module moved in, an upgraded one
    moved aside) is one move for PHP: `movingFolder()` reads every file that
    leaves and every place a file arrives at;
  - a folder made for a file (`makingFolder()`, or the folder a file was
    moved in with) is kept with the file as `made`, and an undo removes it
    once empty - never a folder that was there before;
  - an archive PHP unpacks (`ZipArchive`) writes through the same functions
    and needs nothing; what a command run outside PHP writes is only known to
    the tool that runs it, which says where first: `SomcpFiles::unpackingInto()`.
  Left out: what PrestaShop builds again (`DERIVED`: caches, logs, temporary
  pictures), a file that holds the keys of the shop (`SECRET`), and what is
  over those sizes, which is listed with the reason and refuses the undo:
  the backup of the shop is where it comes back from.
  While it watches, a call must be told nothing different: PHP works the
  rights of a path out from its owner and its mode for any handling of files
  but its own, so `url_stat()` answers with the rights the system really
  gives the process (`asAccessed()`), or Symfony would not start the back
  office's kernel on a folder the superuser or an access list lets it write.
  `dev/shop-tests/history-files.php` plays each of these on a shop.
- **What is kept.** `somcp_change`: the class, `row:<table>` or `file:<path>`,
  the state before and the state after, as JSON. A call keeps `MAX_KEPT`
  changes: past that one more line, `SomcpRows::BEYOND`, says that there were
  more: an undo leaves that line as it leaves a trace (`isTrace()`) and
  takes back what was kept, and the line says
  what is not put back (`NOT_KEPT`). A call is undone at once whatever the
  number of its changes. A
  statement kept without its rows (`STATEMENT`) has no row to read:
  `SomcpRows::current()` answers nothing for it. **Empty the log** empties
  the history of the shops of the context with the log (`clear()`). Never a field or a setting named like a
  password, a key or a token (`SomcpHistory::isSecret()`,
  `SomcpRows::kept()`), never the arguments of a call. Thirty days
  (`KEEP_DAYS`), purged once a day; a customer deleted takes their lines with
  them (`forgetCustomer()`: their object, their addresses, the rows that name
  them, and the record of an e-mail sent to their address), a copy of a file goes once no call needed it for
  that long (`SomcpFiles::purge()`), and uninstalling drops the three tables
  and the folder of the copies.
- **Undo.** Everything a tool changes is undone. `somcp_undo_call` checks
  every change asked for first (`obstacle()`): a value changed since, an
  object that is gone, a row removed that held a value never kept. Then
  objects are put back before rows and rows before files, only the fields the
  call moved are written, NULL goes back to NULL, and a value the object does
  not save as it was (a text PrestaShop cleans on its way in) is written
  straight to its row (`exactAsBefore()`). A tax rules group always is
  (`STRAIGHT`): PrestaShop 8.0 copies a group that orders use each time
  it is saved. That copy is written by a statement of its own before the
  object is saved, so the change its hook calls an update is read as the
  object the call added (`SomcpRows::withoutObjects()`), and an undo
  removes it. An object that was
  deleted is put back from the rows the call removed (`ownRows()`), not saved
  again: PrestaShop would work out a place in a tree or a stock of its own
  over them. A value PrestaShop worked out again while the rest was undone is
  put back a second time (`settle()`). A call is undone with every change it
  made, on the page as by the tool: one button, no change taken back alone.
  The number a call shows leaves out a deleted object put back from its rows
  (`counted()`), so a deletion and its undo count the same. The record of something that happened (`TRACES`: an e-mail
  sent, a line of the log) is never in the way and never taken back: the
  answer lists it under `stays`. Each change keeps the call that
  undid it (`undone_by`), and the undo keeps the call it undid (`undoes`): an
  undo is a call of the history, so undoing it puts back exactly what it took
  back.
- **The page.** The Security log lists the calls that changed something among
  its events (`Somcp::logLines()`). The eye of a line opens the window of the
  call, built by `SomcpHistory::detail()` as the tool's own answer is, and its
  Undo and Repeat run `somcp_undo_call` through the registry: one rule for the
  assistant and for the merchant.
- **The test.** `dev/shop-tests/history.php` plays every scenario, each call
  in a process of its own, checks its line and undoes it inside a transaction
  that is rolled back, the whole call. It fails on a
  call that cannot be undone right after it was made, on an undo that does
  not give every value and every file back, and on a call that says it
  changed the shop while the history saw nothing (`SomcpHistory::blind()`),
  which `run.php` checks too, with every one of its calls. With `--batch`
  each call goes through `somcp_run_write_batch` as a list of one item.
  `history-files.php` plays the writes of files no scenario can (a large
  file, a folder moved in or replaced as a whole, an archive, a command) and
  compares the folder byte for byte after each undo. The Integration
  workflow runs the three on the three releases it attacks.

---

## The publisher's server

What the module reads about itself goes to `api1.novalo.fr`, never to GitHub
directly, through one class, `SomcpNovalo`: the latest version and its notes
(`SomcpUpdate`), the contributors and their pictures (`SomcpContributors`),
and the other lists the settings pages show. Each is asked at most once a
day, only while an administrator has the page open, and nothing at all while
**Check for new versions** is off: `SomcpNovalo::read()` checks the switch
itself.

The links the module gives about itself - the sponsor page, the repository,
the issues, a version's source, the download of the latest release - are
fixed addresses of that server (`SomcpNovalo::link()`), which redirects them.
Where the code is hosted can then change on the server alone, and no address
read from the network ever becomes a link of the back office. What comes back
is cleaned field by field: plain text, a module's links kept only when they
lead to PrestaShop Addons, its logo only when it is on the server.

---

## Settings

Stored in `ps_configuration`, per shop with the usual multistore inheritance:
module on/off, OAuth on/off, access and refresh token lifetimes (one hour and
thirty days by default), refresh rotation, dynamic registration, client ID
metadata documents, allowed redirect hosts (the known clients by default; an
empty list refuses every public host), the profile allowed to grant
access, the log, the tool list cache lifetime, the tools and prompts the
merchant switched off, and the scopes switched off as whole groups - each of
these three lists twice, once for the assistants connected over MCP and once
for the built-in assistant - and the modules whose tools or prompts are
switched off from their card, for both at once. The scheduled tasks of the
built-in assistant keep three of them per shop in `SomcpAssistantTask`: the
key of the address the host calls (`SOMCP_TASK_TOKEN`, never in a log), how
often it calls (`SOMCP_TASK_RHYTHM`, one of `RHYTHMS`) and its last call
(`SOMCP_TASK_LAST_CALL`). The rhythm follows the levels like any setting. The
key and the last call do not: an install with one shop keeps them above the
shops, and once a second shop is added they still belong to the first one
(`readsAbove()`). Another shop has its own key (`keyOf()`), or its tasks would
run for whoever holds the address of the first; one its host already called
with the shared key keeps it, so its tasks do not stop. The list of the chat's menu reads and changes the
tasks through the actions `tasks`, `task_pause` and `task_delete` of
`AdminSomcpAssistantController`, which call the same
`SomcpAssistantTask::listFor()`, `pause()` and `delete()` as the tools.
**New task** and **Edit** of that list call no action: they open a new
conversation with the request started in the message field, and the model
then calls the tool, whose approval goes through the card as for a request
typed by hand. A call that creates or changes a task waits for approval on a card of its own,
drawn from `SomcpAssistantTask::preview()` by the same rules as `create()`
and `update()`: what will run, when and with whose rights, or the value
before and after of each field that changes. Manual or Auto is picked on
both cards and nowhere else, the card of a change preselecting the mode the
task has now (`mode` of the preview); the mode picked for each approved call
waits in the `task_modes` column of `somcp_assistant_thread`, call id =>
mode, until the call runs, since approving and running are two requests
apart. A call that runs without a card, in a run of an Auto task, never
changes the mode: `update()` gets null there.

The framework only keeps a message once the model answered for the first time.
A `send` that fails before leaves the conversation without it: the script
keeps it in place (`state.stuck`) and sends it again on demand. When the reply
itself never came, the script loads the conversation before it says anything:
the move goes on once the page is cut off (`ignore_user_abort()`), and sending
again a message the shop has would run its tools twice. A message kept
without its answer is `unanswered` in the view, read from the last message so
a reload still says so, and the action `again` asks for the answer alone
(`SomcpAssistantChat::again()`).

---

## Translations

Four languages: `en-US`, `fr-FR`, `es-ES`, `de-DE`, in `translations/`, domain
`Modules.Somcp.Admin`. The catalogues are generated from one table in
[`dev/translations.py`](../dev/translations.py), so a string cannot exist in one
language and be missing from another. CI checks that every string the merchant
can see is in all four.

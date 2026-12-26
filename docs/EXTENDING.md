# Extending somcp from your own module

Any PrestaShop module can publish its own MCP tools and prompts through somcp.
Your module keeps its business logic; somcp takes care of the protocol, OAuth,
the consent screen, permissions, logging and the merchant's on/off switches.

This page is the whole contract. If something here does not match what the code
does, the code wins and this page has a bug: please open an issue.

A complete working module is in [`example/mymodule`](example/mymodule). Copy it
to `modules/mymodule`, install it next to somcp, and its tool and prompt show up
in the assistant.

That one uses the hooks. [`example/mymcpmodule`](example/mymcpmodule) declares
a tool and a prompt with PHP attributes instead, with no hook: they are two
modules because a module subscribed to the hooks is read by its hooks alone.

---

## Tools and prompts declared with PHP attributes

A module that answers `isMcpCompliant()` and marks public methods of its `src/`
folder with the `#[PsMcpTool]` or `#[PsMcpPrompt]` PHP attribute has nothing to
add: somcp reads those declarations and publishes them, on PrestaShop 8 as on 9
(`SomcpPsMcpTools`). It reads them as PrestaShop's own MCP server does:
`isMcpCompliant()` may come from a parent class or a trait, inherited and
static methods count, and `index.php` and files over 500 KB are not read. The
shop is only searched for such modules when the merchant clicks **Find
compatible modules** in the Settings of the Tools and prompts page
(`SomcpModuleSearch`), and the same holds for a module subscribed to the hooks
below: tell your users to click it after installing or updating your module.
Either way your module is left out on a version of PrestaShop its
`ps_versions_compliancy` does not cover, as PrestaShop reads it before an
install, and a module using the attributes is left out below PrestaShop 8.2,
the first version PrestaShop's MCP server installs on: nobody has run those
tools on an older one. Declare the versions you test.
An attribute does everything the hooks below do. What it
has no place for goes in its `meta`, under the `mcp/` keys, and the rules of
the hook sections apply as written.

- The name is your module folder, a dash and the tool's name.
- The input is a `#[PsMcpSchema]` on the method, otherwise the method's
  parameters: the PHP type, a backed enum as its `enum`, the default value, the
  type of a list's items from the docblock (`string[]`, `list<int>`) and the
  `@param` description. A `#[PsMcpSchema]` on a parameter adds its keywords
  (`minimum`, `pattern`...) or, with `definition`, replaces that parameter's
  schema.
- A `PsMcpToolCallException` comes back to the assistant as your message; any
  other exception goes to the usual error path.

| `meta` key | On | Same as the hook's |
|---|---|---|
| `mcp/permission` | tool, prompt | `permission`: `['edit', 'AdminOrders']` |
| `mcp/scopes` | tool, prompt | `scopes`: declared as name to label, or cited by name (a prompt cites names only) |
| `mcp/files` | tool | `accepts_files`: `true`, with the `$somcpContext` parameter below |
| `mcp/domain` | tool, prompt | the domain your `trans()` calls use, such as `Modules.Mymodule.Admin` |
| `mcp/tools` | prompt | `tools` |
| `mcp/icon` | prompt | `icon` |

Up to 2.1.1 these keys were written `somcp/permission`, `somcp/scopes` and so
on. Both prefixes are read, and `mcp/` wins when a module gives the two: a
module written for the older name keeps its rights and its scopes without a
change. Write `mcp/` in new code.

The attribute's `readOnlyHint` and `openWorldHint` play the part of a hook
tool's `annotations`.
Every rule of the [table](#anatomy-of-a-tool) applies: without a right, the
Modules page, so an employee allowed to change modules could run a tool that
changes orders. Name the page, and mark your reads. A tool that reaches a
service outside the shop says so with `openWorldHint: true`: only `true` is
read, it makes the assistant more careful, and the other hints still follow
the right the tool asks for.

```php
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
```

Published as `mymodule-count_orders_by_status`, it asks for `view` on the
Orders page and the scope `mcp.mymodule.orders.read`. Without the `meta`, it
would ask for `view` on the Modules page and the scope `mcp.declared.read`.

A module subscribed to `actionSomcpRegisterTools` or
`actionSomcpRegisterPrompts` is read through the hook alone: somcp leaves all
its attributes to other servers. A module can so publish one set of tools here
and another to the official server, such as uploads of its own where somcp
has its deposit, without either set reaching the other.

### The context, files and what a tool answers

Give the method an `array $somcpContext` parameter and it is a
[handler](#the-handler) in all but name: somcp leaves the parameter out of the
schema, hands it the same context (`id_shop`, `id_employee`, `id_lang`,
`files`), and reads the array the method returns as a handler's answer
(`json`, `text`, `file`, `upload`). Without it, the method keeps the official
server's convention: what it returns is sent as data. The official server does
not know the parameter and lists it as an optional argument: a tool written
for both servers leaves it out.

A tool that takes files says so with `mcp/files` and asks for them as a hook
tool does ([Asking the merchant for files](#asking-the-merchant-for-files)).
Without `$somcpContext` it is refused (`tool_declaration_refused`): the files
could never reach it.

```php
#[PsMcpTool(
    name: 'attach_photos',
    description: 'Attach photos of a damaged parcel to an order.',
    meta: [
        'mcp/permission' => ['edit', 'AdminOrders'],
        'mcp/scopes' => ['orders.write' => 'Attach photos to the orders of this shop'],
        'mcp/files' => true,
    ]
)]
public function attachPhotos(int $orderId, array $somcpContext = []): array
{
    if (empty($somcpContext['files'])) {
        return ['upload' => [
            'purpose' => Context::getContext()->getTranslator()->trans('Photos of the damaged parcel', [], 'Modules.Mymodule.Admin'),
            'accept' => 'image',
            'files' => 5,
        ]];
    }

    // $somcpContext['id_shop'], and each file as in a handler
    return ['json' => ['attached' => count($somcpContext['files'])]];
}
```

### Prompts

`#[PsMcpPrompt]` on a method publishes a prompt whose messages the method
writes. Its parameters are the fields the merchant fills in: the `@param`
description is shown beside each, and one without a default is required. The
method gets the values as typed, each cut at 2000 characters, and decides where
they go: it returns a text, a list of texts, a list of messages
(`['role' => 'user', 'content' => '...']`, `user` or `assistant`), or texts
under the keys `user` and `assistant`. Anything else, or more than 64 KiB of
text, answers an error for that call (`prompt_unreadable`), and so does an
exception, logged first as `prompt_render_failed`.

```php
/**
 * How many customers the shop has, and how many are new.
 *
 * @param string $since count new accounts from this day
 */
#[PsMcpPrompt(
    name: 'customer-overview',
    title: 'Customer overview',
    meta: [
        'mcp/domain' => 'Modules.Mymodule.Admin',
        'mcp/scopes' => ['customers.read'],
        'mcp/tools' => ['mymodule-count_customers'],
        'mcp/permission' => ['view', 'AdminCustomers'],
    ]
)]
public function customerOverview(string $since = ''): string
```

The description is the attribute's, otherwise the first line of the docblock.
In the built-in assistant, the fields open above the message when the prompt is
picked, and the method's messages, one after another, go with the employee's
words as the guide.

### Translations

What the merchant reads is translated: a tool's title, the labels of its
scopes, a prompt's title, description and field descriptions. A tool's
description is read by the assistant and kept as written, as a hook tool's is.

- **With `mcp/domain`**, each text is looked up in that domain, as
  `trans()` does: your `translations/<locale>/` catalogues, or the
  translations the merchant made in the back office.
- **Without it**, the legacy way, in `translations/<iso>.php`, under the name
  of the file the method sits in, as `$this->l('...', 'ordertools')` would for
  `src/Mcp/OrderTools.php`:
  `$_MODULE['<{mymodule}prestashop>ordertools_' . md5('Count orders by status')]`.

PrestaShop's extractors read `trans()` and `l()` calls, not attributes: add
these texts to your catalogues yourself. A text found in neither is shown as
written.

---

## The one rule: return arrays, never call somcp

Your module must not name a single class of somcp: no `SomcpTool`, no
`SomcpUpload`, no `Somcp::` call, no type hint, no `instanceof`.

The reason is practical. The PrestaShop Addons validator analyses your module on
its own, without somcp installed. Every somcp class you mention is a class it
cannot find, and that is a rejection, even if the line only runs when somcp is
there.

So you describe what you publish as plain PHP arrays, returned from two hooks,
and you read what somcp hands you as plain arrays too.

You do not need `class_exists()` guards either. Without somcp, nobody fires
these hooks and your methods are never called.

Install order does not matter: `registerHook()` creates a hook that does not
exist yet, and somcp reads the list of subscribed modules on every request.

---

## The two hooks

```php
public function install(): bool
{
    return parent::install()
        && $this->registerHook('actionSomcpRegisterTools')
        && $this->registerHook('actionSomcpRegisterPrompts');
}
```

| Hook | Your method returns | `$params` |
|---|---|---|
| `actionSomcpRegisterTools` | `['scopes' => [...], 'tools' => [...]]` | contains an internal object, ignore it |
| `actionSomcpRegisterPrompts` | `['prompts' => [...]]` | empty |

Both methods must be declared `: array` and **return** the array. somcp calls
the hook with PrestaShop's array-return flag, which files each module's return
value under the module name. A method declared `: void`, or one that returns
nothing, publishes nothing.

A module that has tools but no scope of its own may return the list of tools
directly instead of wrapping it in `'tools'`.

Everything you publish is prefixed with your module folder: a tool named
`count_customers` in `mymodule` is published as `mymodule-count_customers`. You
cannot opt out. The prefix is what stops two modules that both chose
`get_tracking` from cancelling each other out, and what stops a module from
publishing something that reads as one of somcp's own tools.

---

## The buttons of a product in the chat

The chatbot of the shop shows the products it names as cards, with the buttons
the merchant chose. A booking, a subscription or a quote is not bought with
**Add to cart**: the hook `actionSomcpChatbotCardButtons` lets your module say
which buttons such a product has. **Find compatible modules** has no part in
it: subscribing is enough.

| `$params` | |
|---|---|
| `id_product`, `id_product_attribute` | the product, and the combination the buttons are for: your method is called for each one the customer can choose on the card. 0 for a product without any, and for the card as long as he has not chosen: your button then waits for his choice |
| `id_shop`, `id_lang` | the shop, and the language the customer reads |
| `buttons` | the buttons chosen for this product, in their order: a text for one of the chat, an array for one of a module called before yours |

| Your method returns | The card |
|---|---|
| nothing, `null`, or anything that is not a list | stays as it is |
| a list | has the buttons of that list, in its order, instead of those it had |
| an empty list | has no button |

An entry of the list is one of:

- a button of the chat, by its code: `order`, `add`, `view`, `ask` or `alert`.
  One that does nothing for this product is left out: `add` on a product that
  cannot be bought, `alert` on one in stock;
- an array of `buttons`, given back to keep the button of another module;
- a button of yours: `['code' => 'quote', 'label' => 'Ask for a quote',
  'url' => 'https://...']`. Its `code` is 1 to 32 characters among `a-z`,
  `0-9` and `_`, and is kept as `mymodule-quote`. Its `label` is a text of 40
  characters at most, markup taken out, in the language of `id_lang`. Its
  `url` is an `http` or `https` address on a domain of the shop.

An entry that breaks one of these rules is left out, the others stay. A card
keeps three buttons at most, and a code given twice counts once: put yours
first. Modules are called in the order of the hook, so the last one has the
last word. One that throws leaves the buttons as they were, and the security
log names it (`chatbot_buttons_failed`).

```php
public function hookActionSomcpChatbotCardButtons(array $params): ?array
{
    if (!$this->isSoldOnQuote((int) $params['id_product'])) {
        return null;
    }

    return [
        [
            'code' => 'quote',
            'label' => $this->trans('Ask for a quote', [], 'Modules.Mymodule.Shop'),
            'url' => $this->context->link->getModuleLink('mymodule', 'quote', ['id_product' => (int) $params['id_product']]),
        ],
        'view',
    ];
}
```

The chatbot reads the label of your button with the product, and may send the
customer to it: name what it does. The method runs for each product of a
search, while the customer waits: keep it fast.

---

## Tools for the chatbot of the shop

The tools of `actionSomcpRegisterTools` are for the merchant and his
employees. Those of the hook `actionSomcpChatbotTools` are for the chatbot,
which talks to the customers of the shop: **anybody can make it call them**.
Give it only what any visitor may do on your own pages, and never read who he
is from an argument.

`$params` holds `id_shop`, `id_lang` and `id_customer` (0 for a visitor who is
not signed in): return other tools, or none, as fits. Your method returns a
list of tools:

| Key | |
|---|---|
| `name` | 1 to 32 characters among `a-z`, `0-9` and `_`; the chatbot calls it `mymodule-name` |
| `description` | in English, 1000 characters at most: what it does and when to use it, read by the model alone |
| `input` | a JSON Schema of type `object`: `properties` and `required` |
| `handler` | a callable: `fn (array $arguments, array $context)` |

`$context` holds `id_shop`, `id_lang`, `id_customer`, `id_cart` (0 without a
cart) and `id_conversation`, all read from the session of the customer. The
handler returns an array or a text for the model, 16 KB at most, or
`['error' => 'why']`. An argument the schema does not name and a required one
left out never reach it; the values are still what a stranger wrote, so check
them. An exception is logged (`chatbot_tool_failed`) and the model is told the
tool failed.

A module has 8 tools at most: each is paid for in every message. A tool that
breaks a rule is left out and logged (`chatbot_tool_refused`).

```php
public function hookActionSomcpChatbotTools(array $params): array
{
    return [[
        'name' => 'price_quote',
        'description' => 'Works out the price of a quantity of a product sold on quote. Use it when the customer asks for more than 50.',
        'input' => [
            'type' => 'object',
            'properties' => [
                'id_product' => ['type' => 'integer'],
                'quantity' => ['type' => 'integer'],
            ],
            'required' => ['id_product', 'quantity'],
        ],
        'handler' => function (array $arguments, array $context): array {
            return ['total' => $this->quoteFor((int) $arguments['id_product'], (int) $arguments['quantity'], $context['id_customer'])];
        },
    ]];
}
```

---

## Blocks on the card of a product

The hook `actionSomcpChatbotCardBlocks` adds blocks to a product the chat
shows, between its versions and its buttons. `$params` holds `id_product`,
`id_product_attribute` (the version the customer named, else 0), `id_shop` and
`id_lang`. Return a list of blocks, texts already in the language of
`id_lang`. somcp draws them in the look of the chat: a block is data, never
markup or a script.

| Block | |
|---|---|
| `['type' => 'text', 'text' => '...']` | 300 characters at most |
| `['type' => 'badge', 'text' => '...']` | 40 characters at most |
| `['type' => 'image', 'url' => '...', 'label' => '...']` | a picture on a domain of the shop; `label` says it to a screen reader |
| `['type' => 'link', 'url' => '...', 'label' => '...']` | a page on a domain of the shop |
| `['type' => 'form', 'code' => 'quote', 'label' => 'Ask for a quote', 'fields' => [...]]` | a form your module receives; `label` is its button |

A field is `['name' => 'email', 'label' => 'Your e-mail', 'type' => 'email',
'required' => true]`. Its `type` is `text`, `textarea`, `email`, `number`,
`select` (with `options`, a list of `['value' => 's', 'label' => 'Small']`) or
`checkbox`; a form has 10 fields at most, and one that breaks a rule is not
drawn. A card holds 5 blocks at most, whatever the modules.

The form goes to `actionSomcpChatbotCardSubmit`, on your module alone.
`$params` holds the `code` of the form, `values` by name of field, `id_product`
and `id_product_attribute` (the version chosen: the form waits for it),
`id_shop`, `id_lang`, `id_customer`, `id_cart` and `id_conversation`. somcp
asked your module for the form again and checked the values against it: what is
required is there, an address is an address, a choice is one of the list, and
no other field comes with them. Return `['message' => '...']`, shown in the
place of the form, with a `url` of the shop to send the customer there; or
`['error' => 'why']`, shown under the form.

```php
public function hookActionSomcpChatbotCardBlocks(array $params): ?array
{
    if (!$this->isSoldOnQuote((int) $params['id_product'])) {
        return null;
    }

    return [[
        'type' => 'form',
        'code' => 'quote',
        'label' => $this->trans('Ask for a quote', [], 'Modules.Mymodule.Shop'),
        'fields' => [
            ['name' => 'quantity', 'label' => $this->trans('How many', [], 'Modules.Mymodule.Shop'), 'type' => 'number', 'required' => true],
            ['name' => 'email', 'label' => $this->trans('Your e-mail', [], 'Modules.Mymodule.Shop'), 'type' => 'email', 'required' => true],
        ],
    ]];
}

public function hookActionSomcpChatbotCardSubmit(array $params): array
{
    $this->saveQuote((int) $params['id_product'], (int) $params['id_product_attribute'], $params['values']);

    return ['message' => $this->trans('Thank you: your quote is on its way.', [], 'Modules.Mymodule.Shop')];
}
```

The blocks are asked for each card shown, while the customer waits: keep the
method fast. A module that throws loses its own blocks, and the security log
names it (`chatbot_module_failed`).

---

## Scopes: declare your own

```php
'scopes' => [
    'customers.read' => $this->trans('Count the customers of the shop', [], 'Modules.Mymodule.Admin'),
],
```

A scope is a permission the merchant grants to an assistant on the consent
screen. Short name on the left, label on the right. somcp qualifies the name
with your folder (`mcp.mymodule.customers.read`). The label is what the
merchant reads, so it goes through your translations.

Declare it here, for the whole module, or on a tool, in that tool's `scopes`,
written the same way: name to label. A tool's `scopes` may also just cite a
name, `['customers.read']`; a name cited and declared nowhere is refused
(`tool_scope_unknown`). Declared twice, a scope keeps the first label given.

Declare your own scopes rather than reusing somcp's (`mcp.access`,
`mcp.orders.read`, `mcp.orders.write`, `mcp.catalog.read`, `mcp.catalog.write`, `mcp.stock.read`, `mcp.stock.write`, `mcp.customers.read`, `mcp.customers.write`, `mcp.seo.read`, `mcp.seo.write`, `mcp.stats.read`, `mcp.content.read`, `mcp.content.write`, `mcp.modules.read`, `mcp.modules.write`, `mcp.modules.upload`, `mcp.appearance.read`, `mcp.appearance.write`, `mcp.system.read`, `mcp.system.write`, `mcp.sales.read`, `mcp.sales.write`, `mcp.declared.read`, `mcp.declared.write`). Someone who let an assistant read their
orders has not let it read their customers, and the consent screen has to be
able to ask the two questions separately. A module cannot declare a name that
belongs to somcp, nor give a tool or a prompt a full name outside its own
prefix (`mcp.orders.read`, or another module's `mcp.othermodule.x`): either is
refused and logged.

Every tool and prompt you publish also requires `mcp.access`, the scope every
token carries. somcp adds it for you.

A tool naming no scope of its own gets one of two from somcp:
`mcp.declared.read` when its permission is `view`, `mcp.declared.write`
otherwise. Each is a group the merchant can switch off and a line of the
consent screen, shared with every other module that names none: declare your
own to be told apart.

---

## Anatomy of a tool

```php
[
    'name' => 'count_customers',
    'title' => $this->trans('Count customers', [], 'Modules.Mymodule.Admin'),
    'description' => 'Counts the customer accounts of this shop, ...',
    'input' => [
        'type' => 'object',
        'properties' => [
            'since' => ['type' => 'string', 'format' => 'date', 'description' => 'Only count accounts created on or after this day.'],
        ],
        'additionalProperties' => false,
    ],
    'scopes' => ['customers.read'],
    'permission' => ['view', 'AdminCustomers'],
    'annotations' => ['readOnlyHint' => true],
    'handler' => [$this, 'somcpCountCustomers'],
]
```

| Key | Required | What it does | If you leave it out |
|---|---|---|---|
| `name` | yes | Identifier, `[a-zA-Z0-9_-]`. Other characters are dropped. At most 64 characters **with** the prefix. | The tool is refused. |
| `description` | yes | What the assistant reads to decide when to call the tool. See below. | The tool is refused. |
| `handler` | yes | A public callable, usually `[$this, 'method']`. | The tool is refused. |
| `title` | no | Short label, shown in the somcp settings and by some clients. Translated. | The name is used. |
| `input` | no | JSON Schema of the arguments. Root `type: object`. | An object with no properties. |
| `scopes` | no | Names cited (`customers.read`, or `mcp.mymodule.customers.read`), or declared on the spot as name to label. A name cited must be declared somewhere. | `mcp.declared.read` when the permission is `view`, `mcp.declared.write` otherwise. |
| `permission` | no | `[action, tab]`, see below. | The Modules page: `view` when `annotations` mark the tool read-only, `edit` otherwise. |
| `annotations` | no | `['readOnlyHint' => true]` or `false`: what the tool does. A tool marked `false` that asks only for `view` is refused. `'openWorldHint' => true` when the tool reaches a service outside the shop (a marketplace, a carrier, a payment provider): only `true` is read, the other hints follow `permission`. | The action of `permission` decides, and the tool is announced as working inside the shop. |
| `accepts_files` | no | `true` if the tool may ask the merchant for files. | Required for file deposits, see below. |

A tool that breaks one of these rules is refused on its own and the reason goes
to the somcp log as `tool_declaration_refused`. Your other tools and every other
module's tools stay published.

### `permission`: the PrestaShop right, and what the assistant is told

`['view', 'AdminCustomers']` means: the employee behind the token must be able
to view the `AdminCustomers` page in the back office. The action is one of
`view`, `add`, `edit`, `delete`, the four rights PrestaShop already manages per
profile. The tab is the `class_name` of the back office controller where a
merchant would do the same thing by hand, which for your feature is usually
your own module's page. It must exist on the shop, letter for letter: a tool or
a prompt naming a page the shop does not have is refused, and the security log
has a `tool_declaration_refused` or `prompt_declaration_refused` line naming
the page.

The action also tells the assistant what kind of call this is:

- `view`: flagged read-only and safe to repeat. Clients usually run it without
  asking.
- `add`, `edit`, `delete`: the call changes the shop. The tool is flagged as
  destructive and not idempotent, which is what MCP clients use to ask the
  merchant before running it. The confirmation itself is the client's job; the
  flags are what makes it ask. Write tools should change one object per call and must say in
  their description that a lost answer is not a reason to call again.

The right is checked on every call, against the employee's current profile, and
on a multistore install somcp also checks that the employee is attached to the
shop the token belongs to. You do not have to do any of this yourself.

### `input`: the empty schema trap

A tool with no arguments is the classic trap. In PHP, `'properties' => []`
serialises to `[]`, a JSON array, where JSON Schema expects `{}`, an object. A
client that receives `[]` rejects the **whole** `tools/list` answer, and the
tools of every module on the shop disappear because of one.

somcp repairs this when it registers your tool: a missing `type` is added, and
an empty array where an object belongs becomes an object, at the root and one
level down. What it cannot repair, such as a root that is not an object, refuses
that one tool with `tool_schema_refused` in the log.

You can rely on the repair, or write it right in the first place:

```php
'input' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
```

### Descriptions decide whether the tool gets used correctly

The assistant never sees your code. It sees the name, the description and the
schema, and decides from those alone when to call the tool and with what. A
vague description gives a tool that is called at the wrong moment, with guessed
arguments.

A good description says three things:

1. **When to call it**, in the merchant's words: "use it for *how many
   customers do I have*".
2. **When not to**, and which tool to use instead: "do not use it to find or
   read a customer".
3. **What must never be guessed**: identifiers, dates, statuses. "Never guess
   the date: if the merchant gave none, leave it out." For a write tool, add
   what to do if the answer is lost: read the object again rather than repeat
   the call.

Property descriptions in the schema follow the same idea: the format expected,
and where the value should come from ("taken from `mymodule-list_x`").

Tool descriptions and schema property descriptions stay in **plain English**
and do not go through the translation system. They are read by the assistant,
not shown to the merchant. The `title`, the scope labels and everything in a
prompt's menu entry are shown to the merchant, so those are translated.

Keep them short. An assistant connected over MCP reads every tool of the list,
and somcp's own tools hold to 600 characters for a tool description and 200 for
a property description (see **Descriptions** in [TOOLS.md](TOOLS.md)). Your
tools are not checked against that budget, but each extra paragraph is paid on
every message. The built-in assistant finds your tools by keywords in their
name, title and description, and shows the first sentence of each match: start the
description with what the tool does, in the words of the screen.

---

## The handler

```php
public function somcpCountCustomers(array $args, array $context): array
{
    $idShop = (int) $context['id_shop'];
    // ...
    return ['json' => ['customers' => $count]];
}
```

`$args` is what the assistant sent. `$context` contains exactly these keys:

| Key | Meaning |
|---|---|
| `id_shop` | The shop this call is for, decided by somcp from the token. **Never take a shop id from `$args`.** |
| `id_employee` | The employee the assistant acts for. |
| `id_lang` | That employee's language, or the shop's default. The built-in tools do not read texts in it: they follow the **Language** rule of the shared conventions in `docs/TOOLS.md`, so the same call answers in the same language whoever makes it. |
| `files` | Only when coming back from a file deposit, see below. |

Return one of:

| Return | Effect |
|---|---|
| `['json' => $data]` | Structured data, encoded by somcp. |
| `['text' => '...']` | Plain text. |
| `['text' => '...', 'error' => true]` | A business failure (order not found, account not linked). The assistant reports it instead of retrying. Word a refused call as the built-in tools do, which build theirs with `SomcpTool::refused()`: see **Errors** in the shared conventions of `docs/TOOLS.md`. |
| `['upload' => [...]]` | Ask for files: see **Asking the merchant for files**. |
| `['file' => ['name' => ..., 'contents' => ...]]` | Hand a file to the assistant: see **Files: the two doors**. |

Anything else is treated as a failure: it is logged as `tool_result_refused`
and the assistant gets a generic error. An exception thrown by your handler is
caught, logged, and reported without its message, which could contain a query
or a path.

**Multistore.** `$context['id_shop']` is the shop the call is for; read and
write only that shop's data with it. If your module keeps its own tables, give
each one an `id_shop` and scope every query to this shop - the same rule somcp
holds itself to, so a tool behaves the same whether the shop is one of many or
on its own.

---

## Files: the two doors

Every file goes through somcp, in and out, and no tool serves a file or its
address on its own: somcp decides once who may have a file and how it
travels, for its own tools and for yours.

**In.** A tool never receives file bytes in an argument of its own: a model
writing base64 token by token corrupts files, costs a fortune, and turns every
argument into a way in. A file reaches your tool as a deposit, read through
`upload_ref`: checked against its extension by its bytes, belonging to the
employee the assistant acts for, used once. Your tool asks for it with
`upload` and `accepts_files`, below. The assistant then fills the deposit the
first way that works, in this order: by posting the file to the deposit's
direct address, then with `somcp_upload_file` and the deposit's `upload_ref` - a
file the person attached in its conversation (ChatGPT passes those), the bytes
as a data URI, or a public address -, and only when both failed by showing the
merchant the deposit page, which somcp hands out at that point. In the built-in
assistant, a file the employee attached is already a deposit and comes with
its `upload_ref`. Your module changes nothing when somcp learns a new way in.

**Out.** Return the file itself, never a link your module serves:

```php
return ['file' => ['name' => 'delivery-proof.jpg', 'contents' => $bytes]];
```

somcp answers as `somcp_download_file` does: attached to the answer, an image
as an image the assistant can see, with no link beside it, so the assistant
reads the file or shows it rather than handing the merchant an address. Its
type is read from its bytes against the extension of `name`; a file whose
content does not match goes out as `application/octet-stream`, and the
assistant is told not to read it as what its name says. An image named as
another image format (a PNG named `.jpg`) is the exception: it goes out as the
image it is, renamed to match. The name goes out with
plain letters, digits, `.` and `_` only, everything else becoming `-`. Past 4 MiB, or in the
built-in assistant, which reads text only, somcp gives a signed address valid
15 minutes instead. Your tool keeps its own permission and scopes: the file is
handed only to a call that may run it.

| | Assistant connected over MCP | Built-in assistant |
|---|---|---|
| Shop to assistant | the file attached to the answer; a signed address past 4 MiB | a signed address for the merchant |
| Assistant to shop | the deposit's direct address, then `somcp_upload_file` into the deposit, then its page | `upload_ref` of an attached file, or the deposit page |

## Asking the merchant for files

Your tool does not take file bytes in its arguments. Instead somcp opens a
deposit with your rules: the assistant fills it itself when it holds the file
(through `somcp_upload_file`, or the deposit's direct address), the merchant
on a page of their own back office otherwise, and your handler is called again
with the files.

Declare the tool with `'accepts_files' => true`, then:

```php
public function somcpAttach(array $args, array $context): array
{
    if (empty($context['files'])) {
        return ['upload' => [
            'purpose' => $this->trans('Photos of the damaged parcel', [], 'Modules.Mymodule.Admin'),
            'accept' => 'image',
            'files' => 5,
            'bytes' => 8388608,
        ]];
    }

    foreach ($context['files'] as $file) {
        // $file['name'], $file['mimeType'], $file['size'], $file['contents']
    }

    return ['json' => ['attached' => count($context['files'])]];
}
```

| Key | Required | Rule |
|---|---|---|
| `purpose` | yes | Shown to the merchant on the deposit page. Translated. |
| `accept` | yes | `image`, `document`, `data`, `archive`, or a list of extensions from the list somcp accepts. |
| `files` | no | How many. Default 1, capped at 20 and at what PHP accepts. |
| `bytes` | no | Size per file. Default 8 MiB, capped at 64 MiB and at what PHP accepts. |

somcp handles the rest: the page and the direct address an assistant posts to,
checking that the person depositing is the employee the call was made for,
checking each file's bytes against its extension, expiry, cleanup, and handing
the directions to the assistant as text when the client cannot open an address. Your handler is called again with the same
`$args` and the files in `$context['files']`.

Two cases are handled without calling you. If the assistant comes back while
the deposit is still open and empty, somcp hands the same address out again. If
it comes back with a deposit that no longer exists (cancelled, expired, already
used), the call is treated as a new one: your handler runs without files and
asks again, which opens a fresh deposit.

`accepts_files` matters: it declares the `upload_ref` argument the assistant
uses to come back with the deposit. Without it, a client that validates
arguments refuses the second call.

In the built-in assistant, a file the employee attached to a message is
already a deposit, named to the model with its `upload_ref`. The model can call
your tool with that reference straight away: your handler receives the file in
`$context['files']` on the first call, with no deposit page. It gets a copy,
so the conversation keeps showing the file.

---

## Anatomy of a prompt

A prompt is a guided task the merchant starts from the assistant's menu. It
costs nothing until it is picked, then hands the assistant a written guide for
using your tools. It never starts on its own.

```php
public function hookActionSomcpRegisterPrompts(array $params): array
{
    return ['prompts' => [[
        'name' => 'customer-overview',
        'title' => $this->trans('Customer overview', [], 'Modules.Mymodule.Admin'),
        'description' => $this->trans('How many customers the shop has, and how many are new.', [], 'Modules.Mymodule.Admin'),
        'file' => 'prompts/customer-overview.md',
        'scopes' => ['customers.read'],
        'tools' => ['mymodule-count_customers'],
        'permission' => ['view', 'AdminCustomers'],
        'arguments' => [
            ['name' => 'since', 'description' => $this->trans('Count new accounts from this day', [], 'Modules.Mymodule.Admin'), 'required' => false],
        ],
    ]]];
}
```

| Key | Required | Rule |
|---|---|---|
| `name` | yes | Published with your prefix: `mymodule-customer-overview`. |
| `description` | yes | Shown in the assistant's menu. Translated. |
| `file` | `file` or `handler` | Markdown file of the guide, **relative to your module folder**. A path that leads outside your folder is refused. 64 KiB at most. |
| `handler` | `file` or `handler` | A callable given the values of the declared arguments, which returns the messages, as a [method marked `#[PsMcpPrompt]`](#prompts) does. |
| `title` | no | Menu label. Translated. Defaults to the name. |
| `scopes`, `permission` | no | Same as a tool. A merchant who may not use the tools does not see the prompt. |
| `tools` | no | Published names of the tools the guide talks about, shown in the somcp settings. |
| `arguments` | no | Fields the merchant can fill in: `name` (`[A-Za-z0-9_-]`, unique), `description` (translated), `required` (default `false`). The built-in assistant shows them above the message, labelled with their description, and sends nothing until the required ones are filled in. |
| `icon` | no | Name of the icon the built-in chat draws beside the prompt: `chart`, `search`, `truck`, `tag`, `box`, `person`, `page`, `rank`, `plug`, `puzzle`, `menu`, `refresh`, `bulb`, `cart` or `spark`. Any other name shows the chat's default icon. |

### Arguments are appended, never substituted

This surprises everyone, so it gets its own section. somcp does **not** replace
anything in your guide. There is no `{{since}}` templating. What the merchant
fills in is added **below** the guide, under its own heading:

```
...your guide...

## This request

- since: 2026-01-01
```

Line breaks are removed from each value, each is cut at 2000 characters, and an
argument you did not declare is dropped. The guide is written by you, the
values are typed by a person, and splicing one into the other would let a value
rewrite the instructions around it.

So write the guide to refer to that section: "If a date is given under *This
request*, use it. Otherwise ask the merchant which period they mean."

A front matter block at the top of the file (`---` ... `---`) is removed before
the guide is sent, so an existing skill file can be reused as it is.

---

## What the merchant controls

Every tool and prompt you publish appears in the somcp settings with an on/off
switch, per shop, for the assistants connected over MCP and for the built-in
assistant. A switched-off tool is left out of the listing and refused if called
anyway, and a switched-off prompt cannot be fetched. Settings are stored as the
list of what is off, so a tool you add in an update is on without anyone having
to allow it.

Your tools are also listed under the scope they need, with the label you
declared for it, and the merchant can switch that whole group off. Then every
tool of yours needing that scope is held back, a tool you add to it in a later
version included, and so is every prompt needing it; the scope is no longer
offered on the consent screen. Declaring one scope per kind of access - reading
your data apart from changing it - is what lets the merchant keep one and not
the other. A tool needing none of your scopes is listed under **Module tools -
read** or **Module tools - changes**, groups shared with every other module that
declares none.

### The history and the undo

Your tools are in the history without declaring anything. While one of them
runs, somcp reads what it changes: the objects it saves through PrestaShop's
`ObjectModel`, and the rows of every `INSERT`, `UPDATE` and `DELETE` it sends
through `Db`, on your own tables as on PrestaShop's. The merchant then reads
the call on the **Security log** page and undoes it, with every change it
made, and an assistant does the same with `somcp_list_history` and
`somcp_undo_call`.

What helps the undo, and what it cannot see:

- Give your tables a primary key. A row is found again by it; without one, a
  row your tool updated cannot be put back.
- Write through `Db::getInstance()` or through PrestaShop's Doctrine
  connection. A connection of your own is not read: the call is listed with
  what was seen and nothing else.
- A file your tool writes, replaces or removes under the shop is kept and
  put back like a row, with nothing to declare, as long as PHP writes it:
  its file functions, a folder renamed as a whole, an archive opened with
  `ZipArchive`. Up to 64 MB a file, 256 MB and 5,000 files a call.
- What a command writes (`exec('unzip ...')`) is the one case PHP shows
  nothing of. Say where before you run it, and the folder is read before and
  after like any other:

  ```php
  if (class_exists('SomcpFiles')) {
      SomcpFiles::unpackingInto(_PS_MODULE_DIR_ . 'mymodule/data');
  }
  ```
- What leaves the shop is not undone: a request to another server, an
  e-mail. Say so in the tool's description.
- A column or a setting named like a password, a key or a token is never
  copied: a row holding one that your tool deletes is listed and not put
  back.
- When your tool answers `"changed": true`, `"created": true` or
  `"deleted": true`, the history must have seen something: the tests of a
  shop fail on a change announced that left no trace.
- In compact mode `somcp_run_write_batch` runs your tool once per item of a
  list. Each item is a call of its own: nothing to write for it.

---

## Checking your integration

1. In the somcp settings, click **Find compatible modules** (Tools and
   prompts > Settings): your module is named, has its card, and **Manage
   tools** lists your tools with your module name in front of theirs.
2. The somcp security log has no `tool_declaration_refused`,
   `prompt_declaration_refused`, `tool_schema_refused` or `tool_result_refused`
   line naming your module.
3. In your assistant, start a new conversation: your tools are listed, and your
   prompts appear in the prompt menu.
4. `grep -rni "somcp" --include=*.php` in your module only finds the hook names
   this page gives, or the `$somcpContext` parameter of a method with attributes.

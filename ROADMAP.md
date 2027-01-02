# Roadmap

The foundations are in place: both eras of the MCP protocol, the OAuth 2.1
server, back office permissions, multistore, file deposits, the contract that
lets other modules publish tools and prompts, the reading of the tools they
declare with PHP attributes, the assistant built into the back
office, the relay to an assistant running on the merchant's own computer,
compact mode for assistants that cap the number of tools, with one write run
over a list in a single call, a history of what every call changed with a way
back, and its seven tools and its prompts given to PrestaShop's own MCP
server. What is listed here
is the work that would make the module useful to many more shops.

Each item can be taken on its own. Comment on the matching issue, or open one,
before starting something large, so two people do not build the same thing.

## The shop from A to Z

The module's tools are listed in the [README](README.md#tools) and
described in [docs/TOOLS.md](docs/TOOLS.md): orders, carriers, taxes,
catalogue, stock, customers, discounts, statistics, content, modules,
appearance, system, SEO, AEO and sales. The last ones still to write are tracked as issues labelled
[`new tool`](https://github.com/novalo-dev/Prestashop-MCP-Server/issues?q=is%3Aissue+is%3Aopen+label%3A%22new+tool%22).

What comes next is letting an assistant set up a whole shop, in the order a
merchant does it:

- **Base settings**: the contacts of the contact form are read, created,
  changed and deleted, the stores are read, created, changed and deleted,
  and the shop's contact details are read and changed. The countries are read and
  changed, the states, languages and currencies read, created, changed and
  deleted, with the localization settings; a language's translations are
  installed from PrestaShop, read and changed wording by wording and exported
  as a pack.
  The shops of the installation and their groups are read.
  Taxes, tax rules and the tax
  options are done.
- **Shipping and payment preferences**: a carrier is read, created, changed
  and deleted today, the delivery zones are read, created, changed and
  deleted, and **Shipping > Preferences** is read and changed.
  **Payment > Preferences** is read and
  changed, module by module. The payment modules themselves,
  their accounts and keys, stay with the merchant.
- **Traffic & SEO**: the shop's own pages are read, created, changed and
  deleted, the search engines are read, added, changed and deleted, and the
  schema of URLs, Accented URL, the canonical redirect and the attributes in
  the product meta title are read and changed.
- **Appearance**: the logos of the shop are read and changed, a child theme
  of Classic or Hummingbird is created, duplicated to prepare a new look on a
  copy, exported as an archive, put in place and deleted, all it
  changes is listed in one call with what can be put back, and its
  `custom.css` and every other stylesheet its `theme.yml` declares, for every
  page or for one page, are read and changed, a new one created with the
  pages it is loaded on and one other than `custom.css` removed, its text
  kept and listed so it can be put back later, and the images and fonts of its own `assets/` are listed with what
  its stylesheets and templates write to use them, an image or a font added
  or replaced with the one before kept, and removed and put back, its scripts
  are listed with the pages they are loaded on, one is read, added,
  changed, removed and put back, never on the cart, the order, the sign-in nor the account, and
  what it sets when it is enabled - the modules it hooks, its image sizes, its
  settings - is read with what differs from its parent, and the modules it
  puts on a hook and, from PrestaShop 9.1, those it takes off one, the hooks
  it creates, the layouts it offers its pages, its image sizes, its display
  settings and the modules it enables, disables and resets are chosen, never the parent theme or its templates,
  and the templates are listed, the parent's and the child's own, with those
  that differ, the text of one is read, with its blocks, and one is taken
  over from the parent, changed, added, put back or given back to the parent,
  those of the checkout and the customer account left to the parent; the
  templates of the storefront modules those themes show - the banner, the
  menu, the slider, the lists of products - are listed, read, changed,
  added and given back too, but for those of the payment, the consent and the account, and
  the e-mails the shop sends are listed and read, language by language, with what
  the child changes in them, and one is changed, but for those of the sign-in and
  the payment, with the one before kept and put back, or given back to the shop,
  and a new one is written for an order status the merchant added;
  the e-mails of the modules, such as the confirmation of the newsletter, are
  listed, read, changed and given back the same way, and so are the list of
  products and discounts inside the order confirmation and the download links
  of a virtual product, each change tried on sample orders first. The
  image sizes of the shop are listed, added, changed and
  deleted, the formats and the compression its pictures are made with are
  read and changed, and its pictures are made again after a change.
  Of the native modules of the storefront those themes show, the custom text
  block of the home page, the social media links of the footer and the
  banner of the home page are read and changed, the slides of the home page
  slider are read, added, changed, moved, enabled, disabled and deleted, and
  its settings changed, and the reassurance blocks of the product and cart
  pages are read, added, changed, shown, hidden, moved and deleted, with
  their positions and colours changed, the featured products block of the
  home page, its new products block, its top-sellers block and its specials
  block are read and changed, and the link blocks of the footer are read,
  added, changed, moved and deleted, and the settings of the newsletter
  block are read and changed and its registrations listed, exported as a file and a visitor unsubscribed, and the module positions of **Design >
  Positions** are read, a module is hooked, moved within its hook and
  unhooked, and the pages it is hidden on are changed, and the map of
  **Pages Configuration** - the blocks that build the home, category and
  product pages, their state and the tools of each - is read; next, the other
  blocks of the theme.
- **Pages**: the pages of **Design > Pages** and their categories are read,
  created, changed and deleted.
- **E-mails and preferences**: the e-mail settings are read and changed, the
  SMTP password and the DKIM key staying with the merchant; the order, customer
  and product settings are read and changed, with the customer groups, also
  created and deleted, the groups given by default to visitors, guests and new customers, and the
  social titles, and the settings of the shop's search are read and changed,
  blacklisted words included, and its index is built again, whole or for the
  products missing from it; next come the aliases, the other words that bring
  the products of a search term, read, created, changed and deleted, and the
  tags of the products, read, changed and deleted; the merchandise return options are read and changed,
  and the return requests customers send are listed, read, moved from
  one status to the next and their products taken out, with their Returns
  form handed over; the invoice options of **Orders > Invoices** are read and
  changed, the credit slip options of **Orders > Credit Slips** are read and
  changed, the delivery slip options of **Orders > Delivery Slips** are read and
  changed, the predefined messages of **Customer Service > Order Messages**
  are listed, created, changed and deleted, and
  the required fields of the customer account form are read and
  changed, and those of addresses are read and changed;
  the shop's e-mails and those of its modules are changed in a child theme, see
  **Appearance**, and the looks of **Design > Email Theme** are read, with the
  e-mails missing in a language of the shop, the default one is chosen and
  the e-mails are written again in it, or only those missing.
- **E-mailing**: a marketing message is sent from the shop's own mail, in the
  look of its e-mails, to one customer who ticked Newsletter, once, with a
  link to unsubscribe in one click, and the customers a message is for are
  found by what they bought, what they spent, when they last ordered, their
  group, country or language, or their coming birthday, and what became of
  each message is read: sent, refused, the customers who unsubscribed after it
  and the orders of the seven days that followed; the orders delivered some
  days ago are listed with what their customer has not reviewed yet, to ask
  for a review, and the vouchers given to one customer are found before they
  expire, to remind him; the customers with a product of their wishlist on
  promotion are listed, to tell them once in 30 days at most.

The simplest tools, mostly reads, are labelled
[`good first issue`](https://github.com/novalo-dev/Prestashop-MCP-Server/issues?q=is%3Aissue+is%3Aopen+label%3A%22good+first+issue%22).
Each design is approved by the maintainer before it opens: an issue labelled
`draft` is not open yet. Once it is, comment on the issue to take it, so
two people do not write the same tool.

Every tool is described in `docs/TOOLS.md` before it is written, follows the
conventions at the top of that file, and is tied to the back office page where
a merchant would do the same thing by hand. Reads first; a write tool changes
one object per call.

## The built-in assistant

The assistant of the back office runs tasks on a schedule: the host of the
shop calls one address every few minutes, each task that is due runs in a
conversation of its employee with his rights only, and from the chat each
employee lists, creates, changes, pauses and deletes his tasks. The chat's
menu opens the list of the tasks, where each one is paused, resumed or
deleted with a click, and where **New task** and **Edit** start the request
in a new conversation. A task the assistant creates or changes waits on a
card that shows what will run, when and with whose rights, where the
employee picks Manual or Auto, for a new task as for a change to an existing
one ([#632](https://github.com/novalo-dev/Prestashop-MCP-Server/issues/632)).
A message can be dictated, where the browser has speech recognition.

Beside it, a chatbot answers the shop's customers on the storefront: tools of its own, held to what the shop shows everyone and to what
belongs to the customer who writes, and a hand-over to the merchant in **Customer Service** when it cannot answer
([#633](https://github.com/novalo-dev/Prestashop-MCP-Server/issues/633)). Its
conversations are kept twelve months, or less where the merchant chose it, and the page **Chatbot** of the settings
sets the provider and the model that answer, its name, its instructions, what
it may do, where its messages go and the privacy page, and the address the
bubble calls opens a conversation, behind a robot check, and keeps what the
customer writes. The bubble is on the shop, out of the checkout and the
forms of the customer account, and the chatbot answers within its own limits of tokens per
conversation, per customer, per day and per month, reading the
shop's own pages and contact details to answer, and passing the conversation
to **Customer Service** when it cannot help or the customer asks for a
person. It searches the catalogue and shows products as cards with the buttons
the merchant chose, or those another module gives a product. The customer
chooses the version on the card, fills in there what a product made for him
asks, and another module can add blocks and a form to it, or give the chatbot
tools of its own. It reads and
changes the cart at the customer's word and, once the merchant allows it,
reads the orders of a signed-in customer. It knows the page the customer writes
from, so "this one" names the product before him. What a visitor wrote follows him into
his account, and the merchant decides by customer group whether a customer may
have several requests at a time. The merchant chooses its look among three models, its face,
the model that answers, its welcome and questions in each language on each kind
of page, with the names of that page written in, and the customer groups
that get it, and a customer can dictate his message where his browser allows
it. What the team
answers in **Customer Service** shows in the bubble too, and the chatbot then
leaves the conversation to it for the time the merchant chose. The merchant
reads the conversations on the page **Chatbot**, with what each cost in
tokens. It gives the opening hours of the stores and each carrier with its
delay and its price, knows the versions of a product, the packs and the
offers, and follows instructions written in blocks; an answer that holds a
word the merchant forbids is written again before the customer sees it, by the
provider and the model he chose. A customer's conversations are given in the data export of
PrestaShop's GDPR module and erased with his account.

Both take their provider from the page **AI providers**, where each key, or the
AI of the merchant's own computer, is added and tested once; neither depends on
the other.

## Tests

Every push runs the CI: the PrestaShop coding standard, PHPStan, Semgrep,
Psalm and Gitleaks, the catalogue, tool and multistore checks, an end-to-end
run of the shop tests (`dev/shop-tests/`) on every published PrestaShop 8 and
9 with each PHP version it supports - every tool called from its scenario, its
permissions checked, two shops played side by side with nothing of one in the
other, the cards of the chat followed down to the cart, the module's public
addresses attacked, a ZAP scan, and
an uninstall that must leave nothing behind, and an update from the last
release that must give what a fresh install gives - and a real browser
(`dev/ui-tests/`) through the module's back office pages and the page that
connects an assistant. Still wanted is a formal PHPUnit unit suite over the
same ground: OAuth flows, permission checks, the multistore boundary, and the
contract with other modules first.

## Clients

The clients the module works with are listed once, under
[Compatible assistants](README.md#compatible-assistants) in the README. Wanted:

- For a client of that list: connect, run the tools, report what works and
  document its exact configuration for the
  [guide](docs/guide/en.md#connect).
- Any MCP client with OAuth support missing from the list.

A client that behaves differently from the specification is worth an issue
even if you do not have a fix: the module already works around one client that
declares it can open an address and then does not.

## Translations

The interface is in English, French, Spanish and German. More languages are
welcome: add a column to `dev/translations.py`, see
[CONTRIBUTING.md](CONTRIBUTING.md#translations).

## Smaller things

- A `docker compose` setup with PrestaShop 8 and 9 for development.
- Native app redirect URIs (private-use schemes, RFC 8252), refused for now.
- Shops installed in a subfolder: today the authorization server metadata
  cannot be served there.

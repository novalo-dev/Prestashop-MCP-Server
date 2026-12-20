# Storefront menu and layout

Start from what the merchant asked about: the main menu of the storefront, one
of its entries, or a custom link. Read before answering, and never answer from
memory or from an earlier answer: the menu can be changed in the back office at
any time.

## Tools

- `somcp_ping`
- `somcp_list_menu_links`
- `somcp_add_menu_link`
- `somcp_update_menu_link`
- `somcp_list_link_blocks`
- `somcp_create_link_block`
- `somcp_update_link_block`
- `somcp_move_link_block`
- `somcp_delete_link_block`
- `somcp_get_banner`
- `somcp_update_banner`
- `somcp_list_slides`
- `somcp_create_slide`
- `somcp_update_slide`
- `somcp_update_slider_settings`
- `somcp_set_slide_active`
- `somcp_delete_slide`
- `somcp_move_slide`
- `somcp_get_custom_text`
- `somcp_update_custom_text`
- `somcp_get_social_links`
- `somcp_update_social_links`
- `somcp_list_reassurance_blocks`
- `somcp_update_reassurance_settings`
- `somcp_set_reassurance_block_active`
- `somcp_delete_reassurance_block`
- `somcp_move_reassurance_block`
- `somcp_create_reassurance_block`
- `somcp_update_reassurance_block`
- `somcp_get_featured_products_block`
- `somcp_update_featured_products_block`
- `somcp_get_new_products_block`
- `somcp_update_new_products_block`
- `somcp_get_top_sellers_block`
- `somcp_update_top_sellers_block`
- `somcp_get_specials_block`
- `somcp_update_specials_block`
- `somcp_get_newsletter_settings`
- `somcp_update_newsletter_settings`
- `somcp_get_theme`
- `somcp_get_pages_configuration`
- `somcp_list_module_positions`
- `somcp_move_module_position`
- `somcp_hook_module`
- `somcp_unhook_module`
- `somcp_update_module_exceptions`
- `somcp_update_theme_setting`
- `somcp_update_logos`
- `somcp_create_child_theme`
- `somcp_duplicate_theme`
- `somcp_export_theme`
- `somcp_use_theme`
- `somcp_list_theme_changes`
- `somcp_get_theme_css`
- `somcp_get_theme_config`
- `somcp_update_theme_hooks`
- `somcp_update_theme_custom_hook`
- `somcp_update_theme_layout`
- `somcp_update_theme_unhooked_modules`
- `somcp_update_theme_image_type`
- `somcp_list_image_types`
- `somcp_create_image_type`
- `somcp_update_image_type`
- `somcp_delete_image_type`
- `somcp_get_image_settings`
- `somcp_update_image_settings`
- `somcp_regenerate_thumbnails`
- `somcp_update_theme_configuration`
- `somcp_update_theme_modules`
- `somcp_list_theme_files`
- `somcp_update_theme_file`
- `somcp_delete_theme_file`
- `somcp_list_theme_templates`
- `somcp_get_theme_template`
- `somcp_update_theme_template`
- `somcp_delete_theme_template`
- `somcp_update_theme_css`
- `somcp_delete_theme_css`
- `somcp_get_theme_js`
- `somcp_update_theme_js`
- `somcp_delete_theme_js`
- `somcp_list_email_themes`
- `somcp_use_email_theme`
- `somcp_generate_emails`
- `somcp_list_theme_emails`
- `somcp_get_theme_email`
- `somcp_update_theme_email`
- `somcp_delete_theme_email`
- `somcp_delete_theme`
- `somcp_list_categories`
- `somcp_list_cms_pages`

## Know which shop you are in

Call `somcp_ping` **once**, the first time you read the menu in a conversation,
and name the shop in your first answer. Once is enough.

One connection reaches one shop. On a multistore installation each shop can
have its own menu: what you read is the menu of the shop that answered.

## Workflow

1. **Read the menu first** with `somcp_list_menu_links`. Pass `language` when
   the merchant works in another language than the shop default: the labels
   are translated.
2. **Check that the menu is there.** `module_active: false` means the **Main
   menu** module (`ps_mainmenu`) is not installed or not enabled on this shop:
   the storefront has no main menu from it, and the lists are empty. Say so
   rather than describing an empty menu.
3. **Answer from what you read.** `entries` is the menu in the order the
   storefront shows it, `position` 1 first, as the **Selected items** of the
   module's configuration page list it.

## What the fields mean

- `type` says what an entry points to, and which list tool gives its
  identifier: `id_category` for a `category` comes from
  `somcp_list_categories`, `id_cms` for a `cms_page` and `id_cms_category` for
  a `cms_category` from `somcp_list_cms_pages`. Take identifiers from those
  tools, never guess one: they are specific to each shop.
- On the storefront a `category` entry shows the category with its whole
  active subtree, a `cms_category` its sub-categories and pages, and
  `all_brands` / `all_suppliers` every brand / supplier.
- `item` is the code the module stores, for example `CAT3`.
- A `link` entry is a custom link: `url` is its address and `new_window`
  whether it opens in a new window. `custom_links` lists every custom link of
  the shop, the **Link list** of the configuration page, with `in_menu` saying
  whether it is in the menu, and `translated` false when the link has no label
  in the language read, so its label and address are the default language's.
- `skipped` lists the stored codes whose object no longer exists - a deleted
  category or page, for example. The storefront and the configuration page
  hide them: tell the merchant they point to nothing.

## Adding an entry

`somcp_add_menu_link` adds one entry per call, as **Add** then **Save** in the
**Menu Top Link** panel.

- Give `type` and the identifier its list tool gives: `id_category` from
  `somcp_list_categories`, `id_cms` or `id_cms_category` from
  `somcp_list_cms_pages`, `id_link` from `custom_links`. Never guess one.
- For a new custom link, leave out `id_link` and give `label` and `url`, one
  text per language keyed by ISO code, or one plain text with `language`: the
  link is created and put in the menu in the same call. A language left out
  shows the default language's text.
- `position` 1 puts it first; left out, it goes at the end. An entry already in
  the menu is refused: say so rather than calling again.
- Confirm with the merchant what will be added and where before calling. If
  the answer is lost, do not call again: read `somcp_list_menu_links` to see
  whether the entry is there.

## Changing a custom link

`somcp_update_menu_link` changes one custom link per call, as **Edit** then
**Update** in the **Link list**: its `label`, its `url` and `new_window`.

- Take `id_link` from `custom_links` of `somcp_list_menu_links`. Never guess
  one.
- Only what you give changes. To change a text in one language, give it plain
  with `language`, as the row was read, or pass `languages` with that language
  alone: without either every language is filled, and the text is needed in
  each. The other languages keep their texts.
- A row of `custom_links` can be given back whole: `in_menu` and
  `translated` are accepted as read. With `translated` false, the
  default-language texts it showed leave that language empty - to translate
  the link, give the new texts instead.
- `changed: false` means the link already held those values: nothing was
  written. Say so rather than calling again.
- Confirm the new texts with the merchant before calling. If the answer is
  lost, read `somcp_list_menu_links` and compare before calling again.

## Reading the home page banner

`somcp_get_banner` reads the **Banner** module, the picture with a link of the
home page, in `language` (the shop default when left out).

- `image` is a `download_ref`: show the picture with `somcp_download_file`,
  never an address. `null` means that language has no picture.
- `link` is **Banner Link** as stored; `link_used` is where a click goes, the
  home page when no link is set. `description` is **Banner description**.
- `module_active: false` means the home page shows no banner.

`somcp_update_banner` changes it, as **Save** on the module's page.

- Give `image` by `url` or `upload_ref` (4 MB at most), one picture for every
  language written; `link` and `description` per ISO code, or the read back
  with its `language`. The other languages keep their values.
- `link` is a full address starting with `https://`, or empty for the home
  page; `description` is plain text, 255 characters at most.
- Show the merchant the new banner and ask before calling. `changed: false`
  means the banner already held those values: say so rather than calling again.

## Reading the home page slider

`somcp_list_slides` reads the **Image slider** module, the carousel at the top
of the home page, in `language` (the shop default when left out); `active`
true keeps the enabled slides, what the storefront shows.

- `settings` is the **Settings** panel: `speed` in milliseconds,
  `pause_on_hover` and `loop` (**Loop forever**).
- Each slide comes by `position` with its `id_slide`, the `#<id>` of the
  **Slides list**. `image` is a `download_ref`: show the picture with
  `somcp_download_file`, never an address; `null` means that language has no
  picture. `url` is **Target URL** as stored, `url_used` where a click goes.
- `shared: true` means another shop shows the slide too.
- `module_active: false` means the home page shows no slider.

`somcp_create_slide` adds a slide after the others, as **Add new** then
**Save** on the module's page.

- Give `image` (`url` or `upload_ref`, JPEG, PNG or GIF) and the texts per ISO
  code, or one text with `language`; `url` is the **Target URL**.
- The slide is added disabled unless `active` is true: `next` says how to show
  it with `somcp_set_slide_active`.
- Show the merchant the picture and the texts and ask before calling: each call
  adds a slide.

`somcp_update_slide` changes one slide, as **Edit** then **Save** on the
**Slides list**: its picture and texts, per language.

- Give `id_slide` from `somcp_list_slides` and only what changes, or the slide
  of the read back with its `language`; the rest keeps its value. A different
  picture per language: one call per language with `language`.
- Enabled is changed by `somcp_set_slide_active`. A `warning` means another
  shop shows the slide too and changes as well.
- Tell the merchant what will change and ask before calling. `changed: false`
  means the slide already held those values: say so rather than calling again.

`somcp_update_slider_settings` changes the **Settings** panel, as **Save** on
the module's page, for the fields given only.

- Give `speed` (milliseconds, 0 or more), `pause_on_hover` or `loop`, or
  `settings` of the read back as it is; the fields not given keep their value.
- Tell the merchant what will change and ask before calling. `changed: false`
  means the slider already held those values: say so rather than calling again.

`somcp_set_slide_active` enables or disables one slide, as the status button
of the **Slides list**: a disabled slide stays in the list and leaves the home
page.

- Give `id_slide` from `somcp_list_slides` and `active`; nothing else changes.
- A `warning` means another shop shows the slide too and changes as well.
- Tell the merchant which slide and ask before calling. `changed: false` means
  it was already in that state: say so rather than calling again.

`somcp_delete_slide` deletes one slide, as **Delete** on the **Slides list**:
its texts and uploaded pictures go with it, and the slides after it move up.

- Give `id_slide` from `somcp_list_slides`. To take a slide off the home page
  but keep it, use `somcp_set_slide_active` instead.
- It cannot be undone: show the merchant the slide and ask before calling. A
  slide another shop shows too is refused: it is deleted from the back office.

`somcp_move_slide` moves one slide to another place, as the drag and drop of
the **Slides list**: `position` 1 is the first slide the home page shows.

- Give `id_slide` from `somcp_list_slides` and `position`; `order` is the new
  order of the slides. A `warning` means another shop shows the order too.
- Tell the merchant the new order and ask before calling. `changed: false`
  means the slide was already there: say so rather than calling again.

## Reading the custom text block

`somcp_get_custom_text` reads the **Text block** of the **Custom text block**
module, the free text Classic and Hummingbird show on the home page.

- `text` is the stored HTML, in `language` (the shop default when left out);
  `empty_languages` lists the languages with no text.
- `module_active: false` or `id_info: null` means the home page shows no such
  block: say so rather than reading again.

`somcp_update_custom_text` changes that text, as **Save** on the module's page.

- Give `text` per ISO code, or the read back with its `language`; the other
  languages keep their text, and the shop default language is never left empty.
- The HTML is cleaned as a page content is: scripts, event attributes, forms
  and (unless the shop allows them) iframes are refused.
- Show the merchant the new text and ask before calling. `changed: false`
  means the block already held it: say so rather than calling again.

## Reading the social media links

`somcp_get_social_links` reads the addresses of the **Social media follow
links** module, the network icons of the footer.

- `links` has one address per network the installed module offers, `''` when
  empty; `order` is the order the footer shows the networks in; `shown` lists
  the networks the footer shows in `language`, in that order.
- Name the networks as the page does (**Facebook URL**, **Instagram URL:**...).
  `module_active: false` means the footer shows none of them.

`somcp_update_social_links` changes those addresses, for the networks given
only, and the order of the networks, as **Save** on the module's page.

- Give `links` with one key per network to change, each the full address per
  ISO code, or the read back with its `language`; `''` hides the network in
  that language. The other networks and languages keep their address.
- Give `order`, the networks in the order the footer should show them, as
  the drag handles of the page; the networks left out follow in the module's
  own order. The module keeps an order from Social media follow links 3.0.0
  only: before, a different order is refused, so say the module needs an
  upgrade.
- Show the merchant the addresses and the order and ask before calling. `changed: false`
  means the links already held them: say so rather than calling again.

It changes the link only, never its place in the menu. Moving or removing an
entry, or deleting a custom link, is not available from these tools yet: point
to **Modules > Module Manager > Main menu > Configure** for that.

## Reading the reassurance blocks

`somcp_list_reassurance_blocks` reads the **Customer Reassurance** module, the
row of blocks (security, delivery, returns) shown on the product and cart pages.

- Each block comes by `position` with its `id_block`, its switch `active`,
  **Title**, **Description**, **Redirection** (`link_type`, `id_cms`, `url`),
  its `icon` from the module's set or an uploaded `image`.
- `settings` are the tabs **Display** and **Appearance**; `icons` lists the
  names the picker **Modify icon** offers.
- `shared_by_all_shops: true` means every shop shows the same blocks.
  `module_active: false` means the storefront shows none of them.

`somcp_update_reassurance_settings` changes the tabs **Display** and
**Appearance**, for the fields given only.

- `settings` of the read can be given back as it is, or only the field that
  changes: `header`, `footer`, `product_page`, `cart_page`, `icon_color`,
  `text_color`. A colour is a hex code such as `#F19D76`.
- Tell the merchant where the blocks will show or which colour changes, and
  ask before calling. `changed: false` means the settings already held those
  values: say so rather than calling again.

`somcp_set_reassurance_block_active` shows or hides one block, as the switch
**Activated** / **Deactivated** of the panel **Block Content**.

- `id_block` comes from `somcp_list_reassurance_blocks`; `active` is the state
  wanted. Tell the merchant which block and ask before calling.
- `changed: false` means the block was already in that state: say so rather
  than calling again. A `warning` means every shop of the installation shows
  the same blocks, so the change shows on all of them.

`somcp_delete_reassurance_block` deletes one block, its texts and its uploaded
picture, as **Delete** on the panel **Block Content**. It cannot be undone.

- Show the merchant the block from `somcp_list_reassurance_blocks` and ask
  before calling; to keep it off the storefront without losing it, offer
  `somcp_set_reassurance_block_active` instead.
- It is refused when the installation has several shops, which all show the
  same blocks: the merchant deletes it from the back office then.

`somcp_move_reassurance_block` moves one block to another place in the row,
as the drag and drop of the panel **Block Content**: `position` 1 is the first
block shown.

- Show the merchant the new order and ask before calling; asking for the
  place the block already has changes nothing.
- A `warning` means every shop of the installation shows the same blocks, so
  the new order shows on all of them.

`somcp_create_reassurance_block` adds a block after the others, as the form
**Reassurance Block**: an icon of the module (`icon`, one of `icons` in
`somcp_list_reassurance_blocks`) or the merchant's own picture (`image`), a
title and a description per language, and a redirection to a CMS page or an
address.

- Show the merchant the texts and the picture and ask before calling; each
  call adds a block.
- The block is added deactivated unless `active` is true: offer
  `somcp_set_reassurance_block_active` to show it. The module recommends 3
  blocks at most.

`somcp_update_reassurance_block` changes a block as **Edit** does: the
picture, the title and the description per language, the redirection. What
is not given keeps its value, and a block of the list given back as read
changes nothing.

- Show the merchant what changes and ask before calling.
- `icon: null` alone removes the picture; the switch and the place have their
  own tools (`somcp_set_reassurance_block_active`,
  `somcp_move_reassurance_block`).

## The featured products of the home page

`somcp_get_featured_products_block` reads the **Featured products** module:
how many products the home page block shows, the category they are taken
from and whether they come in a random order.

- `category_found: false` means the category was deleted or is not one of
  this shop: the block shows nothing until another is chosen. Say so.
- The products shown are those of that category, in their position order
  (or at random when `random` is true), as many as `products_to_display`.
- `module_active: false`: the block is not on the home page at all.

`somcp_update_featured_products_block` changes the block as **Save** does,
for the fields given only: `products_to_display` (1 or more), `id_category`
(a category of the shop, from `somcp_list_categories`) and `random`. The
answer of the read can be given back as it is.

- Show the merchant what changes and ask before calling.
- To hide the block, the module is disabled; a number of 0 is refused.

## The new products of the home page

`somcp_get_new_products_block` reads the **New products block** module: how
many of the latest products the home page block shows, and for how many days
a product counts as new.

- `new_product_days` is the setting of **Product Settings**: change it with
  `somcp_update_product_settings`, never through this block.
- `module_active: false`: the block is not on the home page at all.

`somcp_update_new_products_block` changes the block as **Save** does:
`products_to_display` (1 or more). The answer of the read can be given back
as it is; a different `new_product_days` is refused.

- Show the merchant what changes and ask before calling.
- To hide the block, the module is disabled; a number of 0 is refused.

## The best-selling products of the home page

`somcp_get_top_sellers_block` reads the **Top-sellers block** module: how
many of the best-selling products the home page block shows.

- `module_active: false`: the block is not on the home page at all.
- Which products sell best, and how much: `somcp_list_best_sellers`.

`somcp_update_top_sellers_block` changes the block as **Save** does:
`products_to_display` (1 or more). The answer of the read can be given back
as it is.

- Show the merchant what changes and ask before calling.
- To hide the block, the module is disabled; a number of 0 is refused.

## The products on sale of the home page

`somcp_get_specials_block` reads the **Specials block** module: how many of
the products on sale (with a specific price) the home page block shows.

- `module_active: false`: the block is not on the home page at all.

`somcp_update_specials_block` changes the block as **Save** does:
`products_to_display` (1 or more). The answer of the read can be given back
as it is.

- Show the merchant what changes and ask before calling.
- To hide the block, the module is disabled; a number of 0 is refused.

## The newsletter block of the footer

`somcp_get_newsletter_settings` reads the **Settings** panel of the
**Newsletter subscription** module: the verification and confirmation
e-mails, the **Welcome voucher code** and the **Newsletter conditions** in one
language. The subscribers are never read.

- `voucher_exists: false`: no cart rule of the shop has the code, so the
  customer receives a voucher that does not work. Tell the merchant.
- `module_active: false`: the block is not in the footer at all.

`somcp_update_newsletter_settings` changes them as **Save** does, for the
fields given only: `verification_email`, `confirmation_email`,
`voucher_code` and `conditions` per language. The answer of the read can be
given back as it is.

- Show the merchant what changes and ask before calling: the switches change
  the e-mails new subscribers receive, the conditions the storefront at once.
- A `warning` about the code: create the cart rule with
  `somcp_create_cart_rule`, or remove the code.

## Reading the theme and the page layouts

`somcp_get_theme` reads **Design > Theme & Logo** and **Choose layouts**: the
theme in use, the other installed themes, the four logos and the layout of
each page.

- `pages` lists the rows of **Choose layouts**: `page` is the same page name
  `somcp_list_meta_pages` gives, `layout` the key of the layout used, and
  `uses_default: true` when the page follows `default_layout` rather than a
  setting of its own. Name a layout to the merchant by its `name` from
  `available_layouts`, not by its key.
- `logos.mail` or `logos.invoice` is `null`, with `mail_uses_header` or
  `invoice_uses_header` true, when the shop prints the header logo in its
  place: say so rather than calling the logo missing.
- `other_themes` are installed but not used by this shop. Switching theme is
  not available from these tools: point to **Design > Theme & Logo** for that.
- `parent`, on `theme` and on each of `other_themes`, names the theme a child
  theme extends, and is `null` for a theme of its own.

## Reading the map of the pages

`somcp_get_pages_configuration` reads **Pages Configuration**, the tab of
**Design > Theme & Logo**: for the **Homepage**, the **Category page** and the
**Product page**, the blocks that build it under the headings of the screen,
whether each is installed, enabled and shown on mobiles, and the tools that
configure it. Start here when the merchant asks to dress the storefront and
does not name a block.

- `tools` under a module is the list of tools to read and change that block;
  `[]` means no tool configures it yet: say so rather than guess.
- A block that is off is enabled with `somcp_set_module_active`, after
  asking the merchant: it shows on the storefront at once.
- Where a block shows on the page is `somcp_list_module_positions`.

## Reading the module positions

`somcp_list_module_positions` reads **Design > Positions**: each hook, a place
of the pages, with the modules hooked on it in the order the storefront shows
them.

- `module` keeps the hooks of one module (**Show**), `hook` searches part of a
  hook name; only the positionable hooks, those whose name starts with
  `display`, unless `all_hooks` is true.
- `exceptions` lists the pages a module is hidden on in that hook.

`somcp_move_module_position` moves one module within a hook, as dragging it
in the hook's list: `hook` and `module` are the names the read answers,
`position` its new place, 1 for the first.

- It changes the storefront at once: show the merchant the new order and ask
  before calling.
- The same place again changes nothing.

`somcp_unhook_module` takes one module off one hook, as **Unhook** of its
row: `hook` and `module` are the names the read answers.

- Its block disappears from that place of the storefront at once: tell the
  merchant what disappears from which page and ask before calling. The module
  stays installed and enabled.
- Only the positionable hooks, and only this shop: with several shops, the
  module stays on the hook in the others.

`somcp_hook_module` hooks one module on one hook, as **Transplant a module**:
`module` is the name `somcp_list_modules` answers, `hook` the name the
positions read answers, `exceptions` the pages the block is hidden on.

- The block shows at once, last of the hook: tell the merchant where it will
  appear and ask before calling; reorder it then with
  `somcp_move_module_position`.
- Only the positionable hooks, and only this shop. A module disabled on the
  shop is hooked but shows nothing until it is enabled.
- A module already on the hook is refused: to put a block back where it was,
  hook it, then move it.

`somcp_update_module_exceptions` changes the pages a hooked module is hidden
on, as **Exceptions** of the edit of its row: `exceptions` is the whole new
list, as the read answers it, `[]` to show the block on every page.

- The storefront changes at once: tell the merchant on which pages the block
  will show or not, and ask before calling.
- The read given back unchanged writes nothing.

## Changing the logos

`somcp_update_logos` changes the **Header logo**, the **Mail logo**, the
**Invoice logo** and the **Favicon**, each by `url` or `upload_ref`, only the
ones given.

- Show the image to the merchant and confirm which logo it replaces before
  calling.
- The `logos` of `somcp_get_theme` can be given back as read: they change
  nothing.
- The favicon takes an `.ico` file, and nothing else.

## Creating a child theme

`somcp_create_child_theme` makes a child theme of **Classic** or
**Hummingbird**: it takes every template, image and script of its parent, and
its own stylesheet is loaded over the parent's.

- Take `parent` from `somcp_get_theme`: `classic` or `hummingbird`, installed
  on the shop. No other theme takes a child through these tools.
- Say which theme is copied and under which `name` before calling. The name
  is lower-case letters, digits, `-` and `_`; a name already taken is refused.
- The child is created, not used: the shop keeps its theme until
  `somcp_use_theme` puts it in place.
- Do not call again if the answer is lost: read `somcp_get_theme`, the child
  is in `other_themes` with its `parent`.
- `somcp_duplicate_theme` copies a child under another `name`, to prepare a
  new look while the shop keeps its own: offer it before a big change to the
  child in use, which shows at once. Say the name before calling, change the
  copy with the same tools, then put it in place with `somcp_use_theme`.
  `left_out` names the files put there by hand, which are not copied: tell the
  merchant, and read the `warning` back. Do not call again if the answer is
  lost: read `somcp_get_theme`. A copy no longer wanted goes with
  `somcp_delete_theme`.
- `somcp_export_theme` makes a zip of a child, to keep before a big change, to
  hand to someone or to install on another shop with **Add new theme** of
  **Design > Theme & Logo**. Hand its `file` to `somcp_download_file`: it is
  kept 15 minutes. Say that the other shop needs the same parent theme, and
  what `left_out` names.
- `somcp_list_theme_changes` names all a child changes, in one call: its
  stylesheets, scripts, images, fonts, templates and e-mails. Start there when
  the merchant asks what was changed in his theme, before an update of
  PrestaShop for example, then read one with the tool of its kind. A `same`
  one changes nothing and no longer follows PrestaShop: offer to give it back.
  What `can_come_back` names is put back by the write tool of its kind with
  `restore_previous: true`; what `by_hand` names was put there by hand, and
  the module leaves it alone.
- `somcp_get_theme_css` reads the stylesheet of a child, `custom.css`, loaded
  over its parent's. `css` is its text, empty for a child just made; `shops`
  lists every shop using the theme, which all show the same stylesheet. Only
  a child of Classic or Hummingbird is read: for any other theme, say so.
  `stylesheets` lists every stylesheet of the child with the pages it is
  loaded on; read another one with `stylesheet` set to its `file`.
  `deleted_kept` names the stylesheets taken out that can come back: put one
  back with `restore_previous` of `somcp_update_theme_css` and its pages.
- `somcp_get_theme_config` reads what a child sets when `somcp_use_theme`
  enables it: the modules it hooks and in which order, its image sizes, its
  settings. It is not what the shop has now: for that, read
  `somcp_list_module_positions`. `differs_from_parent` names what was changed
  in the child; a key in `missing_required` keeps it from being enabled.
- `somcp_update_theme_hooks` sets the modules a child puts on one hook when
  it is enabled, in their order: read the list first with
  `somcp_get_theme_config` and give back its `modules`, changed. The list
  replaces the modules of that hook, and a module named there leaves the
  other places it is on unless the theme lists it there too: tell the
  merchant what `unhooked_elsewhere` names. `keeps_other_modules: true`
  keeps his other blocks on the hook. Nothing changes on the shop until
  `somcp_use_theme`; to move a module on the shop now, use
  `somcp_hook_module` and `somcp_move_module_position`. Have the merchant
  confirm before emptying a hook; `previous` given back undoes the change.
- `somcp_update_theme_custom_hook` gives a child a place of its own: a hook
  it creates when it is enabled, with the `title` Design > Positions shows.
  Three steps make it useful, so tell the merchant about each: declare it
  here, put modules on it with `somcp_update_theme_hooks`, and have a template
  of the child draw it with the line of `in_template`, written with
  `somcp_update_theme_template`: without it nothing shows. `remove: true` takes it out of the theme, not out
  of a shop that already has it; `previous` given back undoes a change.
- `somcp_update_theme_layout` gives a child a layout of its own, such as a
  page without the menu or with a wider column. Three steps, so tell the
  merchant about each: write its template, `layouts/layout-landing.tpl`, with
  `somcp_update_theme_template` - one that extends
  `layouts/layout-full-width.tpl` and changes a block follows the parent -,
  offer it here with the `name` **Choose layouts** shows, then, once the theme
  is the one of the shop, give it to a page with
  `somcp_update_theme_setting`. The layouts of the parent stay as they are.
  Give the pages named in a refusal another layout before `remove: true`, and
  take the layout out here before its template.
- `somcp_update_theme_unhooked_modules` sets the modules a child takes off one
  hook when it is enabled, from PrestaShop 9.1. It is for a block of the shop
  the theme does not place: one the theme puts there itself is first taken out
  of the list of that hook with `somcp_update_theme_hooks`. `on_hook_now` names
  the blocks of the shop that would leave: show them to the merchant and have
  him confirm, above all for `all_modules: true`, which takes his own blocks
  too. Leaving the theme does not put them back. `previous` given back undoes
  the change of the theme, `remove: true` when it was `null`. On an older
  PrestaShop the tool refuses: once the theme is in place, use
  `somcp_unhook_module`.
- `somcp_update_theme_image_type` sets one image size a child brings when it
  is enabled: `width`, `height` and `scope`, the pictures it is made for.
  Read `image_types` of `somcp_get_theme_config` first. The sizes of the shop
  change only when the theme is enabled, and the pictures are then made again
  with `somcp_regenerate_thumbnails`. When `replaces_shop_sizes` is
  true, enabling replaces every size of the shop by the theme's: say that a
  size he added himself and the theme does not declare will be lost. The six
  sizes PrestaShop requires cannot be removed; ask before removing another.
- `somcp_list_image_types` lists the sizes the shop makes its pictures in now,
  those of Design > Image Settings: `scope` says the pictures each is made
  for. `in_theme` true means the templates of the theme draw it: never advise
  renaming or deleting that one. Tell the merchant when `missing_from_shop`
  names a size: the theme draws it and the shop does not make it.
- `somcp_create_image_type` adds a size to the shop. Read
  `somcp_list_image_types` first, take the name the theme asks for, never an
  invented one, and show the merchant the name, the width, the height and the
  pictures before calling. Tell him each sentence of `warning`: the pictures
  he already has get the size once `somcp_regenerate_thumbnails` makes them
  again, with `missing_only` true.
- `somcp_update_image_type` changes a size of the shop: its width, its height,
  the pictures it is made for, or its name, the rest kept. Read
  `somcp_list_image_types` first, show the merchant the old and the new
  values and wait for his yes. Never rename a size that is `in_theme`: the
  theme draws it by that name, and its pictures would be missing. Tell him
  each sentence of `warning`: the pictures he already has change once
  `somcp_regenerate_thumbnails` makes them again.
- `somcp_delete_image_type` deletes a size of the shop. Read
  `somcp_list_image_types` first, name the size and wait for his yes. Never
  one that is `in_theme`, unless he asks for it knowing its pictures go
  missing on the storefront. The pictures already made stay on the server.
  `image_type` of the answer is what `somcp_create_image_type` takes to make
  it again, without `id_image_type`, `theme` and `in_theme`: the new one has
  another identifier.
- `somcp_get_image_settings` reads the other card of Design > Image Settings:
  the formats the shop makes its pictures in, the compression of each and
  what a customer may send to customize a product. A field that is null does
  not exist in this version of PrestaShop. When `avif_available` is false,
  never advise AVIF: this server cannot make those pictures.
- `somcp_update_image_settings` changes that card: only what is given. Read
  `somcp_get_image_settings` first, show the merchant the old and the new
  values and wait for his yes. `formats` is the whole list: give WebP beside
  what is there rather than alone. Tell him each sentence of `warning`: the
  pictures he already has change once `somcp_regenerate_thumbnails` makes
  them again.
- `somcp_regenerate_thumbnails` makes the pictures of the shop again after a
  change of size, format or theme, one kind at a time (`scope`). Offer it when
  the `warning` of another tool names it. Name the kind, ask once, then call
  again by yourself with the `after` of each answer until `done` is true. Give
  `id_image_type` when one size changed, and `missing_only` true when a size or
  a format was only added. After a change of theme, `products` first: they are
  what customers see. The old pictures stay until the new ones are ready. Tell
  him the pictures named in `failed`, and that his browser may show the old
  ones until its cache is emptied.
- `somcp_update_theme_configuration` sets the display settings a child
  brings when it is enabled, such as `products_per_page` or
  `default_order_by`: read `settings` of `somcp_get_theme_config` first and
  give back the ones to change; `null` takes a setting out of the theme.
  They replace the shop's own when the theme is enabled and stay after
  another theme is enabled: show the merchant `differs_from_shop` before
  `somcp_use_theme`. To change a setting of the shop now, use
  `somcp_update_product_settings`.
- `somcp_update_theme_modules` sets the modules a child enables, disables
  and resets when it is enabled, and those it disables when the shop leaves
  it: read the four lists of `somcp_get_theme_config` first and give back a
  whole list, changed. A reset uninstalls a module and installs it again,
  so its settings and what it stored are lost: put a module in
  `modules_to_reset` only when the merchant asks for a reset in so many
  words. Show him `on_this_shop`, what enabling the theme would install,
  enable, disable and reset on his shop, before `somcp_use_theme`. To
  change a module of the shop now, use `somcp_set_module_active`.
- `somcp_list_theme_files` lists the images and fonts of a child, its own
  only. To use one, write its `in_stylesheet` in a stylesheet of the child or
  its `in_template` in a template of the child, as given; `download_ref`
  shows it. A file in `other_files` has a name the module does not read.
- `somcp_update_theme_file` adds or replaces one `image` or one `font` of a
  child, by `url` or `upload_ref`: list the files first, and ask the merchant
  before replacing one. The file replaced is kept; `restore_previous: true`
  puts it back. Use the `in_stylesheet` or `in_template` it answers, as given:
  a font goes in the `src` of an `@font-face` of a stylesheet of the child,
  written with `somcp_update_theme_css`.
- `somcp_delete_theme_file` removes an image or a font of a child and keeps
  it: list the files, name the one to remove and ask before calling. Change
  the stylesheets it names in `still_used_in`. To put it back,
  `somcp_update_theme_file` with the same `file` and `restore_previous: true`;
  `deleted_kept` of the list names the files that can come back.
- `somcp_list_theme_templates` lists the templates a child shows the shop
  with: `state` says whether each is its `parent`'s, a copy that says the
  `same`, one that was `changed`, or a `new` one. Narrow it with `folder` and
  `in_child`: the whole list is long. A copy no longer follows the updates of the parent, so tell the merchant that a `same`
  one is better taken out, with `somcp_delete_theme_template`. One marked `parent_only`, of the checkout or the
  account, stays the parent's: restyle those pages with
  `somcp_update_theme_css`. With `module`, one of `modules`, it lists the
  templates of that storefront module instead, named `module:ps_banner/...`:
  how a banner, a menu or a list of products is drawn. `base` says whose the
  shop draws without the child, the theme's or the module's. `in_child: true`
  alone gives all the child changes, its modules included. A text, a picture or a link of a
  storefront module is changed with the tools of that module, not in a
  template.
- `somcp_get_theme_template` reads one `template` of that list: the text the
  shop uses, with the `blocks` it holds and what it `extends`. For a `changed`
  one, read it with `version: parent` too and tell the merchant what differs;
  `version: previous` reads the one kept before a change, of a template in
  `deleted_kept` too. Read only.
- `somcp_update_theme_template` writes one template of a child, the whole text
  each time: read it first, show the merchant what changes and ask before
  calling. Change one block and leave the rest to the parent,
  `{extends file='parent:index.tpl'}` then the `{block}` changed, with
  `{$smarty.block.parent}` where what the parent draws stays: the page keeps
  following the updates of PrestaShop, where a whole copy does not. A new
  template shows once another one includes it, and one of `layouts/` once
  `somcp_update_theme_layout` offers it and a page has it. The answer of the read can be
  given back as it is, with `tpl` changed. One of a storefront module, named
  `module:ps_banner/ps_banner.tpl` as the list gives it, is written the same
  way but whole, since `parent:` does not reach it; those of the payment, the
  consent and the account stay as they are. A template that would break a page
  is refused, each problem with its line: correct it, never look for another
  way. Tell the merchant each sentence of `warning`. The version replaced is
  kept: `restore_previous: true` puts it back, and a second time undoes that.
- `somcp_delete_theme_template` gives a template of a child back to its
  parent: the page follows the theme of PrestaShop again. One of a storefront
  module goes back to the theme's, or to the module's own: `base` says which,
  tell the merchant. Read it first, name
  the template and what comes back, and ask before calling. One only the child
  has is removed: change the templates named in the refusal first when others
  still draw it, and take a layout the theme offers out with
  `somcp_update_theme_layout`. To put it back, `somcp_update_theme_template` with the same
  `template` and `restore_previous: true`.
- `somcp_update_theme_css` writes a stylesheet, the whole file each time:
  read it first, change the rules, show them and ask before calling. The
  answer of the read can be given back as it is, with `css` changed. No
  `@import`, no address outside the theme. `stylesheet` names the file,
  `custom.css` when left out, which every page loads. A style meant for some
  pages goes in a stylesheet of its own, with `pages` listing where it is
  loaded (`{page, media, priority}`): required for a new file, left out to
  keep the pages of an existing one, never with `custom.css`. The version
  replaced is kept: `restore_previous: true` puts it back. A child not in use
  shows the change once `somcp_use_theme` puts it in place.
- `somcp_delete_theme_css` removes a stylesheet of a child other than
  `custom.css`: it stops loading on its pages and its text is kept. Name the
  file and its pages and ask before calling; to put it back, give the
  `stylesheet`, `css` and `pages` of its answer to `somcp_update_theme_css`.
- `somcp_get_theme_js` lists the scripts of a child with the pages each is
  loaded on, and reads the one `script` names. None is loaded on the cart, the
  order, the sign-in nor the account: those pages stay the parent's. What
  `foreign_declarations` and `other_files` name was put in the theme by hand:
  tell the merchant, the module leaves it alone.
- `somcp_update_theme_js` writes a script of a child, such as a countdown on
  the home page, and the pages it is loaded on (`{page, priority}`, or `all`
  alone for every page allowed): required for a new one, left out to keep
  those of a listed one. A look is a matter of `somcp_update_theme_css`, not
  of a script. Read it first, say in plain words what the script does and
  where, and ask before calling. It runs once the page is read, with jQuery
  and `prestashop`; no address of another site, so not the tag of an outside
  service. The module does not run it: have the merchant open the page.
  `restore_previous: true` puts the version before back.
- `somcp_delete_theme_js` takes a script out of a child: its pages stop
  loading it and its text is kept. Name the script and its pages and ask
  before calling; to put it back, give the `script`, `js` and `pages` of its
  answer to `somcp_update_theme_js`.
- `somcp_list_email_themes` reads **Design > Email Theme**: the looks PrestaShop
  has for its e-mails, the default one, and, for each language, the e-mails the
  shop has no file for. Read the `warning` back: customers get those in another
  language until they are written with `somcp_generate_emails`. The
  look of the e-mails is not the theme of the storefront: do not confuse them.
- `somcp_use_email_theme` chooses the default one of those looks. Name the one
  that leaves and the one that comes, and ask before calling. No e-mail changes
  by that alone: tell the merchant that his keep their look until
  `somcp_generate_emails` writes them again, with `overwrite: true`.
- `somcp_generate_emails` writes the e-mails of the shop and of its modules in
  one language, in the default look or in `email_theme`: without `overwrite`,
  only the files that are missing; with it, all of them. Name the language and
  the look, say that `overwrite: true` replaces the texts the merchant changed by
  hand in those files, and ask before calling. Then once per language. Read the
  `warning` back: an e-mail of `sent_from_theme` is still sent as the theme in
  use has it, so its look is changed with `somcp_update_theme_email`.
- `somcp_list_theme_emails` lists the e-mails the shop sends with a child, such
  as the order confirmation, in one language, or with `in_child: true` those
  the child changes in every language. An e-mail of the child no longer follows
  **Design > Email Theme** nor the translations of the shop: say so, and that a
  `same` one is better taken out, with `somcp_delete_theme_email`. Read the `warning` back first: customers get
  the e-mail it names in another language, or none. Those marked `parent_only`,
  of the sign-in and the payment, stay as they are. `modules` names the modules
  that send e-mails of their own: with `module`, the list is the one of theirs,
  such as the confirmation of the newsletter or the product back in stock,
  named `module:ps_emailsubscription/newsletter_conf`. Some are sent to the
  merchant, not to a customer, such as `new_order`: say which. One with
  `part_of` is a list drawn inside that e-mail, such as the products of the
  order confirmation, `order_conf_product_list`: it is read, changed and given
  back as an e-mail is.
  With `sent_from: en`, the English one of the child is sent in that language.
- `somcp_get_theme_email` reads one `email` of that list in one language, of the
  shop or of a module. Read it
  with `format: txt` first, which says what the e-mail says; `version: parent` is
  the one sent without the child. The names of `variables`, such as
  `{order_name}`, are filled when the e-mail is sent: tell the merchant what they
  stand for. One of `base_variables` is a detail the child's e-mail no longer
  gives the customer: say so. Of a list with `part_of`, `variables` are the
  details each line can show, such as `reference` or `price`. The subject is
  not there, it is in the translations.
- `somcp_update_theme_email` changes one e-mail in one language, in the child
  alone: the e-mail of the shop, or of the module it is of, is never touched.
  Read it first, show the new
  text and ask before calling. A sentence is changed with `replace`, in the
  `html` and in the `txt` so that both say the same; the names between braces
  stay as they are. Do it again for each language. Read the `warning` back:
  tell the merchant what the e-mail no longer gives, and that **Generate
  emails** of **Design > Email Theme**, with this theme chosen and **Overwrite
  templates** on, writes over it (`somcp_generate_emails` never does). The subject, or the same words in every
  e-mail, is `somcp_update_translation`. `restore_previous: true` puts the
  version before back. A test order is the way to see the e-mail: say so.
  A status the merchant added can have an e-mail of its own: `start_from` names
  the e-mail of the shop it starts from, `preparation` for instance, and `email`
  the new name. Write it in each language, then give its name to the status, in
  `email_template` of `somcp_update_order_status`, once the theme is in use.
  The lines of an order are in `order_conf_product_list`, its discounts in
  `order_conf_cart_rules`, the links of a virtual product in
  `download_product_virtual_products`. Their `html` is a template, tried on
  sample orders before it is kept: a detail of a line is taken out or moved,
  never invented. The head of the table of the products is in `order_conf`: a
  column taken out of one is taken out of both. Written in English, a list is
  sent in the other languages too until they have their own: the `warning`
  names them, tell the merchant.
- `somcp_delete_theme_email` gives one e-mail of a child back, in one language:
  the shop, or the module it is of, sends its own again, and it follows **Design > Email Theme** and the
  translations. Read it first with `version: parent`, tell the merchant what the
  customer reads again, and ask before calling. The other languages stay: do it
  again for each. A list with `sent_from: en` is given back in English, which
  takes it out of every language without its own. To put it back, `somcp_update_theme_email` with the same
  `email` and `language` and `restore_previous: true`, when `previous_kept` is
  true. One written for an order status is refused while that status would have
  nothing left to send: give the status another e-mail first, with
  `somcp_update_order_status`.
- `somcp_delete_theme` deletes a child of Classic or Hummingbird that no shop
  uses, its whole folder and stylesheet with it. It cannot be undone: name the
  theme, say its stylesheet goes too, and ask before calling. A theme a shop
  uses is refused: put another in place with `somcp_use_theme` first. Do not
  call again if the answer is lost: read `somcp_get_theme`.

## Putting a theme in place

`somcp_use_theme` does what **Use this theme** then **Yes** does on a card of
**Design > Theme & Logo**: the whole storefront changes.

- Take `name` from `somcp_get_theme`. Only Classic, Hummingbird and their
  child themes are put in place: for any other theme, point to the back office.
- Name the theme that leaves and the one that comes, and ask before calling.
- Read the `warning` back: the modules and hooks of the theme were applied,
  and the pictures may need to be made again with `somcp_regenerate_thumbnails`,
  `products` first.
- `statuses_without_email` names the order statuses whose e-mail left with the
  theme: their customers get nothing. Name them to the merchant, and offer to
  give each another e-mail with `somcp_update_order_status`.
- `changed: false` means the theme was already in use: nothing was written.

## Changing the layout of a page

`somcp_update_theme_setting` sets the layout of one page per call, as one row
of **Choose layouts** then **Save**. Every other page keeps its setting.

- Take `page` from `pages[].page` and `layout` from
  `available_layouts[].layout` of `somcp_get_theme`. Never guess one: another
  theme can offer other layouts.
- Confirm the page and the new layout with the merchant before calling, naming
  the layout by its `name`.
- `changed: false` means the page already used that layout: nothing was
  written. Say so rather than calling again.
- If the answer is lost, do not call again: read `somcp_get_theme` to see
  which layout the page has.

## The footer link blocks

`somcp_list_link_blocks` reads the blocks of **Design > Link List**, the link
columns of the footer: each with its name, hook, position and what it links
to.

`somcp_create_link_block` adds a block as **New block** then **Save** do:
`name` and `hook` (by name, such as `displayFooter`), then `cms`,
`product_pages`, `static_pages`, `categories` and `custom_links`.

- The block shows on the storefront at once: show the merchant the block and
  ask before calling.
- Each call adds a block: never call again to retry, read the blocks first.

`somcp_update_link_block` changes one block as **Edit** then **Save** do:
`id_link_block`, then only the fields that change. A list given replaces
its group, `[]` empties it; a block of the read can be given back as it is.
The position never moves: `somcp_move_link_block` moves it.

- Show the merchant the change and ask before calling.

`somcp_move_link_block` moves one block within its hook, as the drag and drop
of the hook's table: the order of the footer columns. `position` is numbered
as the read answers it, 0 for the first block.

- Give `id_link_block` from `somcp_list_link_blocks` and `position`; `blocks`
  is the new order of the hook.
- Tell the merchant the new order and ask before calling. `changed: false`
  means it was already there: say so rather than calling again.

`somcp_delete_link_block` deletes one block, as **Delete** on its row: the
block and its names go, and the blocks after it keep their positions.

- Give `id_link_block` from `somcp_list_link_blocks`.
- It cannot be undone: show the merchant the block and ask before calling.
- A block other shops show too is only removed from this shop:
  `still_shown_by_shops` says how many keep it.

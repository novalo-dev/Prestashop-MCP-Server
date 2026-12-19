# Boosting sales

Start from data, never from a guess. Every lead you give the merchant comes
from a tool answer of this conversation: a cart, a product, a search, with its
identifier, so the merchant can find it in the back office.

## Tools

- `somcp_ping`
- `somcp_list_abandoned_carts`
- `somcp_list_search_terms`
- `somcp_list_viewed_not_sold`
- `somcp_list_unsold_products`
- `somcp_list_cart_rules`
- `somcp_get_cart_rule`
- `somcp_create_cart_rule`
- `somcp_update_cart_rule`
- `somcp_set_cart_rule_active`
- `somcp_delete_cart_rule`
- `somcp_list_catalog_price_rules`
- `somcp_create_catalog_price_rule`
- `somcp_list_marketing_recipients`
- `somcp_list_orders_to_follow_up`
- `somcp_list_wishlist_price_drops`
- `somcp_send_marketing_email`
- `somcp_list_marketing_sends`
- `somcp_upload_marketing_image`

## Know which shop you are in

Call `somcp_ping` **once**, the first time you look at sales in a conversation,
and name the shop in your first answer. Once is enough.

One connection reaches one shop. Carts are per shop: on a multistore
installation, they are the ones of the shop that answered.

## The period

The period given under *This request* is a number of days. Turn it into
`date_from` and `date_to`, `YYYY-MM-DD`: `date_to` is today, `date_from` that
many days before. Without a period, take 30 days. Say in your answer which
dates you used.

## Abandoned carts

1. **List them** with `somcp_list_abandoned_carts` and the dates of the
   period. A cart counts as abandoned, as on **Orders > Shopping Carts**, when
   it holds products, has no order and was created more than 24 hours ago;
   `older_than_hours` changes that age, 1 hour at least.
2. **Read the amounts as they are named.** `total_products_tax_excl` and
   `total_products_tax_incl` are the products only, without shipping, which
   is what the **Total** column shows. `total_value_tax_incl` adds up every
   matching cart, not only the page, one amount per currency: never add two
   currencies together. When `total_value_complete` is false, the total
   leaves carts out (only the newest are counted, or a cart could no longer
   be priced): say so.
3. **Point at what helps.** Carts of known customers (`with_customer: true`)
   can be followed up; carts whose visitor is `online` are still being looked
   at and are not lost yet. `products` gives the three most expensive lines
   of each cart: the products that are left behind most are leads for a
   promotion.
4. **Read the next page** with `offset` when `total_count` is larger than
   what came back, rather than concluding from one page.
5. **A follow-up leads back to the cart.** `recover_url` is the link of
   **Share this cart**: it opens the shop on that cart, so the customer has
   nothing to fill again. When the merchant asks to write to the customer of
   a cart, offer it as the `button` of the message. It opens the cart to
   whoever holds it: it goes to the customer of that cart only, never in a
   message to several customers.

## Searches on the shop

1. **List them** with `somcp_list_search_terms` and the dates of the period.
   As on **Stats > Shop search**, only the terms searched more than once come
   back; `min_searches: 1` adds the ones searched once.
2. **Read `results` as named**: the most products the term found in the
   period, not an average. `no_results_only: true` keeps the terms that found
   nothing: products visitors want and the catalogue does not show, a lead for
   the merchant (a missing product, a missing word in a product name).
3. **Say when the module is off.** When the tool answers that the Shop search
   module is not active, nothing was recorded: never read it as nobody
   searched.

## Products viewed but not sold

1. **List them** with `somcp_list_viewed_not_sold` and the dates of the period.
   As on **Stats > Product details**, it gives each product its `page_views`
   (Total Viewed), `quantity_sold` (Total bought) and `conversion_rate` (units
   bought per view), most viewed first and lowest conversion first among
   equals. `id_category` narrows it to one category.
2. **Read page views honestly.** When `page_views_recorded` is false, every
   `page_views` is 0 because **Save global page views** is off: say so, and do
   not read a 0 as "never seen". The sales figures stay real.
3. **Point at the gap.** A product with many views and few or no sales is a
   lead: a price, a photo or a description to look at. `min_page_views: 0`
   adds the products nobody opened, which are more about an empty catalogue
   than a lost sale.

## Products never purchased

1. **List them** with `somcp_list_unsold_products`. The period is optional:
   left out, it lists the active products no valid order ever bought, as
   **Products never purchased** on **Stats > Catalog statistics**; given, the
   ones not bought in it, leaving out those added to the shop after its start.
   Never add a period the merchant did not ask for.
2. **Start with the costliest stock.** The list is sorted by
   `stock_value_tax_excl`, units for sale times the cost price; a product
   without a cost price has `null` there and comes last. By default only the
   products with stock are listed: `min_quantity: 0` gives every product, as
   the screen, and `products_available` is the count it compares with.
3. **Say what the figures cover.** Orders are those of this shop only, and
   `last_sold` tells a product that sold long ago from one that never did.
   Setting a product offline or discounting it is the merchant's call.

## Cart rules and vouchers

1. **List them** with `somcp_list_cart_rules`, as **Catalog > Discounts > Cart
   Rules**: vouchers with a code and discounts applied on their own, newest
   first by default. `has_code` splits the two; `current: true` keeps only the rules valid
   now (their period holds and they have uses left); `active`, `name`,
   `code`, `priority`, `quantity_min` / `quantity_max` (the uses left) and
   `expiration_date_from` / `expiration_date_to` filter as the list does, and
   `sort` orders it as its columns do. A `date_to` of `null` is a rule without
   an end, a `quantity` or `quantity_per_user` of `null` one without a limit:
   never spent. `for_one_customer` splits the rules given to one person from
   those for everyone, and `id_customer` keeps the vouchers of one customer:
   each then names him in `customer_name`.
2. **Read what each one gives from `summary`**, the one line built from
   `reduction`, `free_shipping` and `gift`. `reduction` is `null`, a percent,
   or an amount with its `currency` and whether tax is in it; `reduction_applies_to`
   says whether it lands on the order or a product. `times_used` is how many
   orders already spent it.
3. **Open a rule only when needed.** `has_restrictions` names the conditions a
   rule carries (country, carrier, group, product); read the full rule with
   `somcp_get_cart_rule` when one of them matters. It gives the three tabs of
   the rule: the name in every language, the minimum amount, the quantities,
   each restriction as a list of identifiers and names (carriers by
   `id_reference`, product selection as groups of rules), and what the rule
   gives, with the same `reduction` and `summary` as the list.

## Creating a voucher or a discount

1. **Agree on every field with the merchant first**: the name the customer
   reads, the code (none means the rule applies on its own to every cart that
   meets its conditions), the dates, and what it gives. Never invent a code,
   an amount or a date. Show the merchant the rule before the call.
2. **Create it** with `somcp_create_cart_rule`, under the names and shapes
   `somcp_get_cart_rule` returns. A rule must give something: a `reduction`,
   `free_shipping` or a `gift`. `id_customer` comes from
   `somcp_search_customers`, a product from `somcp_search_products`, a gift's
   combination from `somcp_get_product`. Countries, carriers, customer
   groups, the product selection and the rules it combines with go in
   `restrictions`, as for a change below. The answer names every
   problem at once: correct them all and call again.
3. **It is created off** unless `active` is true: say so, and switch it on
   with `somcp_set_cart_rule_active` only once the merchant asks. The
   shops are set on the rule's **Conditions** tab in the back office. If an answer is lost, look for the rule with
   `somcp_list_cart_rules` before calling again.

## Changing a voucher or a discount

1. **Read the rule first** with `somcp_get_cart_rule`, its `id_cart_rule`
   from `somcp_list_cart_rules`, and show the merchant what will change, old
   and new value, before the call.
2. **Change it** with `somcp_update_cart_rule`: give only the fields that
   change, under the same names as the creation; what is left out is kept.
   **Total available** is what is left, orders using the rule have lowered it
   already: do not add those uses again. Orders already placed keep the amount
   they had.
3. **Countries, carriers and customer groups** go in `restrictions`, in the
   shape `somcp_get_cart_rule` reads them: `country` from
   `somcp_list_countries`, `carrier` by `id_reference` from
   `somcp_list_carriers`, `group` from `somcp_list_customer_groups`, `null`
   to lift one. `cart_rule` lists the rules it combines with, by
   `id_cart_rule` from `somcp_list_cart_rules`: `[]` for none, `null` for
   all. Checking it stops the rules that combined with all from combining
   with this one, as the back office does: tell the merchant the rules the
   `warning` names. `product` is **Product selection**: groups of a
   `quantity` (how many such products the cart must hold) and `rules`, each
   a `type` (`products`, `attributes`, `categories`, `manufacturers`,
   `suppliers`) and its `values` from the list tool of that type, `null` to
   lift it. The shops stay with the merchant in the back office. A call that
   changes nothing
   answers `changed: false`. If an answer is lost, read the rule again with
   `somcp_get_cart_rule` before calling again.

## Switching a voucher or a discount on or off

1. Take the rule's `id_cart_rule` from `somcp_list_cart_rules`, and switch it
   with `somcp_set_cart_rule_active`, `active` true or false. Nothing else of
   the rule changes. Switching off stops a promotion early; orders that used
   it keep their discount.
2. A rule **with no code** applies on its own to every cart that meets its
   conditions: tell the merchant before switching it on.
3. Read the `warnings` of the answer to the merchant: a rule switched on whose
   dates are over or still to come, or with nothing left of **Total
   available**, does not apply yet. If an answer is lost, read the rule with
   `somcp_get_cart_rule` before calling again.

## Deleting a voucher or a discount

1. Deleting cannot be undone: offer `somcp_set_cart_rule_active` first, which
   stops the promotion and keeps the rule. Delete only once the merchant has
   agreed, with `somcp_delete_cart_rule` and the `id_cart_rule` of
   `somcp_list_cart_rules`.
2. Orders that used the rule keep their discount, and the rule leaves the
   carts in progress. Read the `warning` of the answer to the merchant: with
   no active rule left, the voucher field is no longer shown at checkout.
3. The answer holds the rule as it was. If an answer is lost, look for the
   rule with `somcp_list_cart_rules` before calling again.

## Catalogue price rules

Catalogue price rules discount products **before** the cart, on the price shown
in the shop, unlike cart rules which act in the cart.

1. **List them** with `somcp_list_catalog_price_rules`, as
   **Catalog > Discounts > Catalog Price Rules** shows them. Filter by
   `currency`, `country`, `id_group`, `reduction_type`, or `current` for the
   rules in force right now.
2. A percentage comes back as a fraction (`0.1` for 10 %), the same number
   `somcp_get_product` reports on the products the rule touches. The
   `condition_groups` say which products a rule picks: a product must meet
   every condition of one group, and one group is enough; an empty list means
   every product.
3. **Create one** with `somcp_create_catalog_price_rule` only once the merchant
   has agreed to it: it is applied to its products at once. Give a percentage
   as the fraction (`0.1` for 10 %), take the identifiers of the conditions
   from the list tools, and tell the merchant how many products the answer says
   it reaches. If an answer is lost, look for the rule with
   `somcp_list_catalog_price_rules` before calling again.

## Writing to customers

`somcp_send_marketing_email` sends one marketing message to one customer, from
the shop's own mail, in the look of its e-mails. It leaves for good, so:

1. **Only when the merchant asks for it.** A list of abandoned carts is a
   report, not a reason to write to anyone.
2. **Find who it is for first**, with `somcp_list_marketing_recipients`: the
   customers who ticked Newsletter, by what they bought or spent, their last
   order, group, country or language. Give the merchant `total_count` and
   `by_language` before writing: one text per language of `by_language`.
3. **The merchant decides what the message says.** Write it with him, in the
   language of the customer (`language`; a refusal names it): a subject, then
   `blocks` top to bottom - `heading`, `text`, `image`, `button`, `divider` -
   as many as he wants, in the order he wants. Never choose a button, a
   picture or a link he did not ask for. Words and addresses only: never HTML.
   `{firstname}` and `{lastname}` are filled in a heading and a text.
4. **A picture is one of the shop.** The image of a product is given by its
   address. A banner or a photo of the merchant's is put on the shop once with
   `somcp_upload_marketing_image`, and the `url` it answers goes in the image
   block of every customer's message. Every image needs its `alt`: mail
   software hides pictures until the reader asks for them.
5. **Show one `preview`** - the subject, the text and every link, those that
   leave the shop marked `external` - and wait for the merchant's approval of
   that message before the first send. A change of a block is a new preview.
6. **One `event_key` per message**, the same for every customer who gets it
   (`campaign:spring-sale`, `abandoned_cart:42`). Never a new key to send a
   message again: the key is what keeps a customer from getting it twice.
7. **Go on after `sent: false`**: `already_sent`, `not_allowed` (the customer
   did not tick Newsletter, unsubscribed, or his account is disabled) and
   `hourly_cap` are normal answers. Count them and tell the merchant; after
   `hourly_cap`, stop and say when to go on (`retry_after`, in minutes).

A campaign goes by batches of 30 (`somcp_run_write_batch`), each customer in
the `language` the list gives for him. Give the list the `event_key` of the
message: those served leave it, so read it again from the start after each
batch, without `offset`, until it is empty. Stop before that at `hourly_cap`,
or when a batch sends nothing: the mail server refuses, and those customers
would come back in the list for ever.

To ask for a review, or propose what goes with an order, some days after its
delivery, the list is `somcp_list_orders_to_follow_up`: one line per customer,
his latest delivered order, with its products and those he has not `reviewed`.
One preview approved by the merchant, then one send per line, with the
`event_key` and the `language` of that line and a button to the `url` of a
product he has not reviewed. Never a button for a product without a `url`, and
ask the merchant before writing about an order with `has_return`. Another
message about the same orders takes another `kind`. Those served leave the
list: read it again from the start after each batch, and stop as for a
campaign.

To wish customers a happy birthday, only when the merchant asks for it, the
list is `somcp_list_marketing_recipients` with `birthday_within`: 0 for today,
7 for the week. One preview approved by the merchant, then one send per line,
with the `event_key` and the `language` of that line. Never mention the age nor
the year of birth. A voucher for one person is made with
`somcp_create_cart_rule` if he wants one. Those served leave the list, once a
year each: read it again from the start after each batch, and stop as for a
campaign.

To tell customers that a product of their wishlist is on promotion, only when
the merchant asks for it, the list is `somcp_list_wishlist_price_drops`: one
line per customer, with his `products` on promotion, the one the message is
about first. One preview approved by the merchant, then one send per line, with
the `event_key` and the `language` of that line and a button to the `url` of
the first product. Quote a price only as answered, and leave out a product
whose `price_tax_incl` is not below its `regular_price_tax_incl`, or is `null`:
another price rule of the shop wins there. A customer gets one such message in
30 days, whatever the product. Those served leave the list: read it again from
the start after each batch, and stop as for a campaign.

To remind customers of a voucher about to expire, only when the merchant asks
for it, the list is `somcp_list_cart_rules` with `for_one_customer`,
`has_code`, `active` and `current` true, `expiration_date_from` today,
`expiration_date_to` the last day he wants (7 days away for a week) and `sort`
`expiration_date_asc`. Leave out a rule whose `times_used` has reached
`quantity_per_user`: that customer has spent it. One preview approved by the
merchant, then one send per rule, to its `id_customer`, in its
`customer_language`, with its `code` and its `date_to` in the text and the
`event_key` `voucher_expiring:<id_cart_rule>`. `already_sent` and
`not_allowed` are normal answers, as for a campaign. This list does not empty
as messages leave: page it with `offset`.

What became of a message is read with `somcp_list_marketing_sends`: sent,
refused, unsubscribed, and the orders of the 7 days that followed. Say that
these orders came after the message, never that it brought them, and that
nothing records who opened it. Before a new campaign, read the last ones: one
that made many customers unsubscribe is a reason to write less.

A customer who unsubscribed is never written to, whatever the merchant asks.
The e-mails about an order are PrestaShop's: this tool does not replace them.

## Never

- Never write to a customer without the merchant asking for that message and
  approving its preview, and never call or contact one any other way.
- Never give a customer's email, phone or address from this list: it holds a
  name only.

## Do not use when

- The merchant asks about orders already placed - that is order lookup.
- The merchant asks for revenue over a period - that is the sales report.

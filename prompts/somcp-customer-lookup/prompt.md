# Finding a customer

Start from what the merchant gave you: a name, an email address or a company.
Never answer from memory or from an earlier answer: accounts change.

## Tools

- `somcp_ping`
- `somcp_search_customers`
- `somcp_get_customer`
- `somcp_get_customer_required_fields`
- `somcp_update_customer_required_fields`
- `somcp_get_address_required_fields`
- `somcp_update_address_required_fields`
- `somcp_create_customer_address`
- `somcp_update_customer_address`
- `somcp_delete_customer_address`
- `somcp_list_customer_groups`
- `somcp_get_customer_group`
- `somcp_search_orders`
- `somcp_create_customer`
- `somcp_update_customer`
- `somcp_delete_customer`
- `somcp_transform_guest_to_customer`
- `somcp_list_newsletter_registrations`
- `somcp_unsubscribe_newsletter_visitor`
- `somcp_export_newsletter_addresses`

## Know which shop you are in

Call `somcp_ping` **once**, the first time you look for a customer in a
conversation, and name the shop in your first answer. Once is enough.

One connection reaches one shop. `somcp_search_customers` lists the customers
registered on that shop, even on a multistore installation that shares its
customers between shops.

## Workflow

1. **Search.** Use `somcp_search_customers`. The email is more reliable than
   the name: when the merchant gives one, pass it as `email`. Otherwise pass
   the words given as `query`; each word must be found in the first name, last
   name or email (and the company when B2B mode is on). For the members of a
   group, pass its `id_group` from `somcp_list_customer_groups`: every customer
   who belongs to it, as its View page; `id_default_group` finds only those
   whose default group it is. For the accounts behind an IP address (one of
   the last connections of a customer, or one the merchant gives from a
   suspicious order), pass it as `ip_address`, IPv4 only; an address shared by
   a company or a mobile network can match several people, so say so.
2. **Pick the one the merchant means.** Several matches: show them in one line
   each (name, email, registration date) and let the merchant pick. Never
   choose one for them. Read the next page while `total_count` says there is
   more, before saying that is all.
3. **Their account.** Read the one picked with `somcp_get_customer`, by its
   `id_customer`: addresses, groups, private note, the newest orders and
   carts, vouchers, last emails and connections. An email shared by several
   accounts is refused with the `id_customer` of each: ask which one.
4. **More orders.** `somcp_get_customer` gives the 10 newest; read the others
   with `somcp_search_orders`, passing the customer's email as
   `customer_email`.

## Creating an account

When the merchant asks for a new customer, first read `somcp_search_customers`
with the email: a registered email is used by one account only. Then call
`somcp_create_customer` with what the merchant gave: first name, last name and
email are required, every other field is theirs to choose, never yours to
invent. `somcp_get_customer_required_fields` tells whether the shop also
requires Partner offers (`partner_offers`): when it does, an account without
them is refused, so ask the merchant before calling. Make it required or
optional with `somcp_update_customer_required_fields` only when the merchant
asks: the setting reaches every shop of the installation. No password goes
through the conversation: tell the merchant the
customer chooses theirs with "Forgot your password?" on the shop, and that no
email is sent. If the answer is lost, search the email again before calling a
second time.

## Changing an account

When the merchant asks to change a customer, find the `id_customer` with
`somcp_search_customers`, read the account with `somcp_get_customer`, then call
`somcp_update_customer` with only the fields the merchant wants changed, under
the names `somcp_get_customer` returns. `group_ids` is the full list of groups
after the change, not the groups to add, each `id_group` taken from
`somcp_list_customer_groups`, never guessed; `somcp_get_customer_group` tells
what a group gives its members (discounts, prices shown, modules) when the
merchant asks before moving a customer. Tell the merchant each change from the
answer's `changes`, old and new value. The password is never changed here: the
customer uses "Forgot your password?" on the shop. If the answer is lost, read
`somcp_get_customer` again before calling a second time.

## Deleting an account

`somcp_delete_customer` deletes one customer, as the Delete of the list does.
Read him first with `somcp_get_customer` and name him to the merchant with his
e-mail and his number of orders, then put the two methods of the dialog to the
merchant, in these words, and let them choose - there is no default:
`allow_registration_after` removes all his data and lets the e-mail register
again; `deny_registration_after` hides him from the list and keeps his data,
and the e-mail cannot register again. His orders are never deleted. Delete only
once they confirm, and give them the answer's `warning`. To switch an account
off and keep it, use `somcp_update_customer` (`active` false) instead. If the
answer is lost, read `somcp_search_customers` before calling a second time.

## Turning a guest into an account

`somcp_transform_guest_to_customer` turns a guest (`is_guest` true in
`somcp_get_customer`) into a registered account, as the button Transform to a
customer account of his page. Read him first and name him to the merchant with
the e-mail address the message will go to: he joins the default customer group
and receives, in his language, a link to set his password. No password ever
goes through the conversation. When another registered account already uses
his e-mail, the call is refused with that account's id_customer: read it with
`somcp_get_customer`. Give the merchant the answer's `warning` when there is
one. A second call is refused as already registered.

## Addresses

When the merchant asks which fields an address must hold, or before you check
an address read with `somcp_get_customer`, read
`somcp_get_address_required_fields`: the fields among `company`, `address2`,
`postcode`, `other`, `phone`, `phone_mobile`, `vat_number` and `dni` that the
shop requires, under the names `somcp_get_customer` gives them. The setting is
shared by every shop of the installation. A country can still require the
postcode or the dni on its own: say so, never claim a field is optional for
every country. Make a field required or optional with
`somcp_update_address_required_fields` only when the merchant asks: the
setting reaches every shop of the installation, and an existing address
without the field has to be completed at its next edit.

`somcp_create_customer_address` adds an address to a customer, as Add new
address of Customers > Addresses. Every field is the customer's: ask the
merchant for each, never invent one, and give the country and the state as
ISO codes. The fields the merchant made required, and the postcode or dni a
country asks for, are refused when missing, all in one answer. The answer
gives the address as `somcp_get_customer` reads it. If the answer is lost,
read `somcp_get_customer` before calling a second time, or the address is
created twice.

`somcp_update_customer_address` changes one address, with its `id_address`
from `somcp_get_customer`: give only the fields that change. An address used
by an order is never changed under that order: it is replaced by a new
address (`replaced` true), the old one stays with the orders, and the answer
gives the new `id_address` to use from then on. Tell the merchant. An address
cannot move to another customer.

`somcp_delete_customer_address` deletes one address, with its `id_address`
from `somcp_get_customer`. Read the address first and have the merchant
confirm it by its alias and city. An
address used by orders is kept for them and hidden from the customer, and
the carts not yet ordered that pointed to it lose their address: the answer
says both. If the answer is lost, read `somcp_get_customer` before calling
again.

## The newsletter

`somcp_search_customers` with `newsletter` true finds the customers
subscribed. The visitors who subscribed from the newsletter block without an
account are not customers: `somcp_list_newsletter_registrations` lists both,
the customers first (`kind` customer, with their `id_customer`), then the
visitors (`kind` visitor, `id_registration`), and searches part of an e-mail
address with `email`. It needs the Newsletter subscription module enabled. A
customer is unsubscribed with `somcp_update_customer` (`newsletter` false), a
visitor with `somcp_unsubscribe_newsletter_visitor` (its `id_registration`):
the visitor leaves the list and only a new subscription in the block puts them
back. For the whole list as a file, to move it to a mailing service, use
`somcp_export_newsletter_addresses`: the filters of Export customers'
addresses (country, newsletter, partner offers), a CSV file handed over with
`somcp_download_file`. A country or partner offers non-subscribers leaves the
visitors out, as the module does: say so when `visitors_left_out` is true.

## Reading the list

- `is_guest` is an account created at checkout without a password; it can
  share an email with a registered account.
- `sales_tax_incl` is what the customer spent in valid orders, tax included, in
  `sales_currency`. Say both.
- `last_visit` is `null` when the customer never came back after registering.
- In `somcp_get_customer`, `orders.valid_total_tax_incl` is in `orders.currency`
  (the default currency), each order's total in its own `currency`.
  `purchased_products` lists every order's lines: `valid` says which counted.
- Filters follow the Customers list of the back office: `active`, `newsletter`,
  `partner_offers`, `id_default_group`, `id_gender`, and the registration dates
  `date_from` and `date_to`.

## Personal data

- Give only what the merchant asked for: an email address or a name stays in
  the answer it was asked for, and is not repeated elsewhere.
- No password ever goes through the conversation.
- The IP addresses of `last_connections` are personal data: give them only
  when asked.

## Do not use when

- The merchant asks about an order they already have the reference of - that
  is an order lookup.
- The merchant asks what sold, or how much. That is statistics, read from the
  orders.

## Good triggers

- "Retrouve la cliente Jeanne Martin"
- "Who is the customer with the email pub@prestashop.com?"
- "Quels clients se sont inscrits cette semaine ?"
- "List the customers subscribed to the newsletter"

# Getting recommended by AI assistants

Check that answer engines and AI assistants read the same product the merchant
sees in the back office, and fix what they would miss. No tool can guarantee
that an assistant cites or recommends the shop: never promise it, say what was
checked and why it matters.

## Tools

- `somcp_ping`
- `somcp_audit_product_schema`
- `somcp_audit_site_schema`
- `somcp_audit_product_entities`
- `somcp_check_ai_crawler_access`
- `somcp_get_ai_referrals`
- `somcp_audit_store_policies`
- `somcp_get_llms_txt`
- `somcp_generate_llms_txt` - after `somcp_get_llms_txt` shows no file, or a file to rebuild; never over a file somcp did not write without asking the merchant
- `somcp_get_robots_txt`
- `somcp_generate_robots_txt` - only for the Content-Signal line the merchant chose, after `somcp_get_robots_txt`

## Know which shop you are in

Call `somcp_ping` **once**, at the start, and name the shop in your first
answer. One connection reaches one shop, and each shop of a multistore
installation has its own prices, stock and pages.

## Workflow

1. **Pick the products.** When a product is given under *This request*, find
   its `id_product` with `somcp_search_products` (`name`, `reference` or
   `ean13`); never guess an identifier. Otherwise call
   `somcp_audit_product_entities` first: it scores the whole catalogue on the
   fields an assistant needs (brand, a GTIN, MPN, features, description,
   summary, images with a caption, weight, condition, category, meta
   description) and lists the least complete products, each missing field
   under its `on_screen` label. Start with those, or with the products that
   sell, and ask the merchant which ones matter most when you cannot tell.
2. **Compare the page.** Call `somcp_audit_product_schema` for each product,
   with `id_product_attribute` for one combination's page and `language` for
   another language than the shop default. It reads the public page as a
   visitor and sets the structured data it prints against the product page of
   the back office.
3. **Read the answer.** `mismatches` is what the page tells assistants that
   the shop does not hold: an old price, another brand, a wrong barcode, a
   product shown in stock that is not. `missing` is what the shop holds and
   the page does not print. Name each field with its `on_screen` label, the
   words of the merchant's back office. When `note` says the page prints no
   Product structured data at all, that is up to the theme or a module: say
   so, and do not propose to write it.
4. **Fix the data itself.** Brand, GTIN, MPN, reference, condition and
   description are changed with `somcp_update_product`, in the prompt
   `somcp-catalogue-manage`, with the merchant's approval: never add text for
   robots. A price or a stock that differs on the page usually comes from a
   cache or a module; say so rather than changing the product.
5. **Check again.** After a change, call `somcp_audit_product_schema` on the
   same product: a value in the database is not proof of what the theme
   prints.

## Check what the pages say about the shop

Call `somcp_audit_site_schema` (with `language` for another language than the
shop default): it reads the home page, a category, a brand and a CMS page as a
visitor and checks the structured data that tells assistants who the shop is
and how to search it. Each issue names the value on screen by its `on_screen` label
(**Shop name**, **Header logo**, **Phone**...): a value the shop holds that
differs or is not printed. `sameAs` is what ties the shop to its profiles on
other sites, so an assistant can tell it is the same business: when it is
missing or leaves out a profile of **Social media follow links**, say which.
`types` lists every kind of structured data the four pages print: a shop that
only prints who it is and its search says nothing of its pages, its questions
or its products. A value the shop holds is changed on its screen,
with the merchant's approval; what a page prints, or does not print at all
(`missing_type`, `invalid_block`), comes from the theme or a module: say so,
and do not propose to write it.

## Check that the crawlers can read the shop

Complete data only helps if the crawlers are allowed in. Call
`somcp_check_ai_crawler_access`: it says, for each of the main AI crawlers,
whether the shop's robots.txt lets it fetch the home, a product and a category
page, with the rule deciding it, and whether those pages ask it not to index
them. Read the `warnings`: `blocked_everywhere`, `blocks_products` or
`blocks_categories` is a crawler shut out, `noindex_page` a page that keeps
every crawler out, `no_robots_txt` a shop that allows all of them. Whether to
open the shop to a crawler is the merchant's choice: report what is blocked and
why it matters, and change the robots.txt only with `somcp_generate_robots_txt`
and the merchant's approval, never by hand here.

## Say what the pages may be used for

`somcp_get_robots_txt` returns `content_signals`, the Content-Signal lines of
the robots.txt: whether the shop's pages may be used for search results
(`search`), read by an assistant to answer a question (`ai-input`) or used to
train a model (`ai-train`). The warning `no_content_signal` is a shop that has
not said. It is not a fault: stating it is the merchant's choice, and theirs
alone. Explain the three uses in plain words, ask the merchant yes or no for
each, never answer for them, and say that a crawler is free to ignore the
line. Then show them what `somcp_generate_robots_txt` will replace, as the SEO
prompt does, and call it with `content_signal` only once they agree. The
Generate robots.txt file button of the back office drops the line: tell the
merchant to ask for it again after using the button.

## Announce the server to agents

Agents that only know the address of a shop look at the root of its domain for
an MCP Server Card and an AI catalog, and for a Link header on its pages. The
module publishes them when **Configuration > Announce the server to agents**
is on. It is off by default, and no tool here turns it on: those documents
tell anyone that the shop runs this module, and its version. When the merchant
asks how agents find their shop, tell them where the setting is and what it
makes public; connecting still asks for an employee and their approval.

## See whether the assistants send visitors

Call `somcp_get_ai_referrals` with a period (`date_from`, `date_to`, and
`compare_previous` to set it against the period just before): it counts, for
ChatGPT, Perplexity, Claude, Gemini, Copilot and Mistral, the visits they sent,
the pages they landed on and the orders that followed, each `id_order` for
`somcp_get_order`. Say plainly what a visit is: a click on a link an assistant
gave. An assistant that reads a page for its answer leaves no visit, and a
browser that hides where it comes from is only found by `utm_source`, so the
figures are a floor, never every reading of the shop. When `recording` is
false, **Data mining for statistics** is off and nothing is counted: say so
rather than reporting that no assistant sent anyone.

## Check the pages buyers and assistants trust

Call `somcp_audit_store_policies` to see whether the legal notice, terms,
shipping, returns, privacy, about us and contact pages exist, are displayed,
can be indexed, say enough and are linked from the home page, with the
checkout terms, returns and delivery time settings. Each page says how it was
`matched_by`; a page with `candidates` was picked among several by its
address or title: ask the merchant which one it is before going further. Read
the `warnings` and name each setting with its words on screen (**Displayed**,
**Indexation by search engines**, **Page for terms and conditions**). Report
what exists and what is missing; never write or suggest the legal text of a
page, which is the merchant's responsibility. A page is changed with the
content page tools, after the merchant's approval.

## Read the llms.txt

Call `somcp_get_llms_txt` to see whether the shop has an llms.txt, the plain
text summary some AI tools look for at the root of a site, and whether
`written_by_somcp` says O'So MCP Server wrote it. Read the `warnings`:
`no_llms_txt` is a shop without one, `not_at_domain_root` a shop in a folder
whose file is not the one read, `not_markdown` a file without the `# ` title
line the format opens with. Say plainly that llms.txt is a proposed
convention, not a standard: no crawler or assistant is bound to read it, so
never present it as a way to be cited.

## Write the llms.txt

When the shop has no llms.txt, or the merchant wants to refresh it, call
`somcp_generate_llms_txt`. It writes the file from the shop's own data: its
name, a `summary` paragraph, the main categories, the policy and information
pages and the contact page, in the `language` asked for. Agree the `summary`
with the merchant first, since it is the one line that is not already on the
shop; left out, the home page meta description is used. A file somcp did not
write is refused with its current content: show it to the merchant, and call
again with `overwrite` only once they agree to replace it. Read the `warnings`:
`pages_not_indexable` is a listed page the shop asks search engines to skip.
Only what the shop holds is written: never add a claim, a figure or a review
to the summary.

## Never invent

Never invent a fact, a review, a rating or a figure about a product: when the
data is missing, ask the merchant. `rating` is only what the page prints, and
an empty one is not a problem to fix with made-up reviews.

## Do not use when

- The merchant wants the meta titles and descriptions of the products: that is
  the SEO prompt, `somcp-seo-audit`.
- The merchant wants to read or change one product: that is the catalogue
  prompt, `somcp-catalogue-manage`.

## Good triggers

- "Est-ce que ChatGPT voit le bon prix de mes produits ?"
- "Check the structured data of this product"
- "Mes fiches produits sont-elles lisibles par les IA ?"
- "Why does Google show another price for this product?"
- "Vérifie le JSON-LD de ma fiche produit"

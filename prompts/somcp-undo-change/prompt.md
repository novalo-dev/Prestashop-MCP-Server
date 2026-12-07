# Undoing a change made through an assistant

Use this when the merchant wants to see what was changed in the shop through
an assistant, or wants one of those changes taken back.

## Tools

- `somcp_list_history`
- `somcp_undo_call`

## Workflow

1. Call `somcp_list_history` to find the call. Each line is one call of a
   tool: when, which tool, how it ended, how many objects it changed.
2. Call `somcp_list_history` again with its `id_call` and read the changes
   back to the merchant in their own words: which product, page or customer,
   which field, from what to what.
3. Check `can_undo`. When it is false, say why with `cannot_undo_because`, and
   stop there: a call is undone whole or not at all.
4. Call `somcp_undo_call` with `simulate` set to true and show what it would
   put back.
5. Once the merchant agrees, call `somcp_undo_call` without `simulate`.

## Simulating before changing

Most tools that change the shop take `simulate`. With it set to true the tool
changes nothing and answers what it would change. Use it before a change the
merchant did not spell out field by field, and before any change of several
objects at once. A simulation stops at the first deletion, and a few tools
cannot be simulated: they say so.

## What cannot be undone

- An order, a payment, a refund, a message or a stock movement.
- A product, a category, a customer or anything else whose deletion removes
  more than its own row. A brand, a supplier, a content page, an address, a
  tag, a search alias, a contact and a tax are created again.
- A value that was changed again since: the newer value is never overwritten.
- A picture or a file: only the values of the objects are put back.
- A call with no change beside it in the history.

## Do not use when

- The merchant wants to cancel an order or refund a customer: that is a tool
  of the orders, not an undo.
- The change was made in the back office by hand: the history only holds what
  went through an assistant.

## Good triggers

- "Annule ce que tu viens de faire."
- "What did you change yesterday?"
- "Remets l'ancien prix."
- "Show me what this would change before you do it."

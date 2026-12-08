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
3. Check `can_undo`. When it is false for the call, say why with
   `cannot_undo_because`: each change has its own `can_undo`, and the ones
   that can be undone are undone on their own with `id_changes`.
4. Say what the undo will put back, and once the merchant agrees, call
   `somcp_undo_call`: with `id_changes` when the merchant wants only some of
   the changes taken back, without it for the whole call.
5. The undo is a call of the history too: `somcp_undo_call` on it puts the
   change in place again.

## What an undo does and leaves

Everything a tool changed is undone: values, an order with its lines, its
payment and its stock, an object that was deleted with what hung on it, and
the files (a logo, `robots.txt`, a picture).

- A value that was changed again since: the newer value is never overwritten,
  and the undo is refused with the name of the field.
- What left the shop stays. An e-mail sent by the call is listed under
  `stays`: say to the merchant that the customer received it.
- A customer that was deleted is not created again: the history never copies
  a password, and it forgets a customer who is deleted. A row removed that
  held a key is refused the same way. Say what to do instead: the customer
  signs up again, the employee or the key is created again with a new
  password. Next time, switching an account off is undone like any change.
- A file over 64 MB is listed with its size and not copied: its change says
  so in `cannot_undo_because`, and the file comes back from a backup of the
  shop.
- A call with no change beside it in the history.

## Do not use when

- The merchant wants to refund a customer: the money is given back at the
  payment provider, not by an undo.
- The change was made in the back office by hand: the history only holds what
  went through an assistant.

## Good triggers

- "Annule ce que tu viens de faire."
- "What did you change yesterday?"
- "Remets l'ancien prix."

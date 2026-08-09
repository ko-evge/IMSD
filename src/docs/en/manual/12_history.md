# History (F7)

![History](../images/history_main.png)

A quick answer to two typical customer-support questions — without
building a full report with parameters and a period:

1. "Have we paid you everything? How much do we still owe?" — the **By
   Company** tab.
2. "Who supplied us this component?" / "Who have we sold it to?" — the
   **By Item** tab.

Both lookups use a single input field at the top; the result appears
immediately after picking from the list (no "Find" button, no parameter
dialog).

> The old Delphi system had no such section at all — this is a new
> feature, added for real support scenarios, not a port.

## By Company

1. Start typing the counterparty's name in the search field (or press
   space to show the whole list).
2. Pick a counterparty — their **current balance** appears below the
   field:
   - *"They owe us: N"* — the customer owes us;
   - *"We owe them: N"* — we owe the customer (a prepayment/overpayment);
   - *"Balance: 0.00 (even)"* — settled.
3. Below — a table of documents with this counterparty (date, number,
   operation type, amount).

The balance is the same live field the Debt Report shows; here it's
available without generating a report, for an on-the-fly conversation
with a customer.

## By Item

1. Start typing the item's name (or press space to show the whole list).
2. Pick an item — a table of its operations: date, document number,
   operation type, +/− (receiving/expenditure), quantity, price,
   counterparty, warehouse.

Lets you quickly find which supplier a specific component was last
bought from, or who a specific item is most often sold to.

| Element | Action |
|---|---|
| **Close** | Close the History section |

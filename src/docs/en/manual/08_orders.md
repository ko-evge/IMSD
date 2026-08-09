# Order — Supplier Order

An intent document: "we want to buy these items from a supplier, in this
quantity, at this price." An order by itself **doesn't move stock or spend
money** — it only records an intent and serves as a tag grouping related
documents under one number. Processing an order (the Processing button)
only clears the "draft" flag — it creates no stock entries.

The actual goods movement is done by a subsequent Receiving document, into
which goods are entered manually (or, in a future enhancement, via a link
to the order). The order and the receipt are linked by the common Work
Order number, which the Linked Documents tab is built on.

> The operations reference table historically had two subtypes of this
> document: a bill to a customer, and a supplier order. Both are hidden
> today (marked as unused — "no clear use case"). IMS2 actually implements
> only one scenario — a supplier order (procurement); the historical
> "customer bill" branch is not used in the current system.

## Header

Document number, date, supplier company, Work Order (the common number
related documents are grouped under), comment, Shipping and Handling —
expected shipping/handling costs not yet included in the line prices.

## Items tab — order lines

Each line: item (searchable by name/catalog number), catalog number,
quantity, price, amount (quantity × price), unit of measure, comment. A
separate pack quantity is stored — units per supplier package, not to be
confused with the actually-received quantity.

Lines can be added/edited/deleted freely while the document is unprocessed.

## Linked Documents tab

A list of all documents whose Work Order number matches this order
(processed only, not the order itself) — shows how many receipts have been
made against the order, whether any expenditures happened against it.
View-only, no edit buttons.

## Components tab — recipe breakdown

Shows the list of ordered components for the Work Order: item, catalog
number, required, in stock, already ordered, reserved, comment.

- **Create Components** — rebuild the component list from the order lines
  (Items), expanding the recipe (bill of materials) for products that have
  one; items without a recipe are included as-is. The old component list
  is deleted and rebuilt.
- **Update** — recompute the accumulated figures (stock on hand, reserved,
  etc.) for the existing component list.
- **New** — add a component manually (search the item reference list +
  enter the required quantity).
- **Delete** — remove a component from the list.

This is the shortage-calculation mechanism for a product/project: how much
is needed, how much is in stock, how much is already ordered and reserved
— the user makes a purchasing decision from this data.

## Top-panel buttons (document actions)

| Button | Action |
|---|---|
| **Processing** | Process the order — clears the draft status, creates no stock/money entries |
| **Reports** | Print the order / a quotation |
| **Save Variant** | Save the current set of lines as a variant for comparison (e.g. different offers from different suppliers) |
| **Load Variant** | Load a previously saved variant — replaces the current lines |
| **Cost Report** | Open the cost report (recipe matrix): needed / in stock / to buy |
| **History** | Change history for the selected line |

`Save Variant`/`Load Variant`/`Cost Report` are new IMS2 capabilities,
absent from the original Delphi form.

## Bottom-panel buttons

| Button | Action |
|---|---|
| **New (Ins)** | Add an order line |
| **Delete (Del)** | Delete a line |
| **Edit (F4)** | Edit a line |
| **Save (F2)** | Confirmation (order lines are saved immediately on add/edit) |
| **Clear** | Delete all lines in the document |
| **Close (Esc)** | Close the form |

New/Delete/Edit/Save/Clear belong to the Items tab and are hidden on the
Linked Documents / Components tabs (which have their own buttons: Create
Components, Update, New, Delete).

## Processing logic

Processing an order is the simplest of all document types:

1. Checks that the document is indeed a supplier order and isn't already
   processed.
2. All order lines get their draft status cleared, also pulling the cash
   account, Work Order number and operation code from the header.
3. The document header gets its draft status cleared, a processing date,
   and a user.

No stock movement or ledger entries happen — unlike the historical
processing of a customer bill, which in Delphi additionally computed
accounting entries. Today, since the "bill" subtype is hidden, that branch
is irrelevant.

## Differences from the reference implementation

- **Auto-creating a supplier order from a project's component shortage** —
  in Delphi there was a "create supplier order" button right from the
  shortage list: the user picked the missing components, picked a
  supplier, and the system created an order document with one line per
  selected component (quantity = required, price from the supplier's price
  list if unambiguous, otherwise a price-selection prompt). IMS2 has no
  such automation: the Components tab only shows the shortage (Create
  Components/Update), it doesn't create a new order — the user creates the
  document and transfers the lines manually.
- **The reference form in Delphi is significantly broader** — it served as
  both a supplier-order form and a project/work-order form, with tabs for
  Quotations (offers from different suppliers: date/price/lead time), Notes
  (free-form notes), Labour (labor cost: employee/hours/rate), plus Mark
  (flag a line), Open (open a linked receipt), Reservation (reserve for the
  order) buttons and Status/Edit/Quotation/Work Order menu items. IMS2
  implements only Items, Linked Documents, and Components from this set —
  the rest was not ported.
- **The two historical subtypes of this document** (customer bill and
  supplier order) were, in the source, two different user scenarios with
  different processing forms (the bill computed ledger entries, the order
  didn't). Today both subtypes are hidden in the reference table, and IMS2
  uses a single unified processing routine that posts nothing to any
  account.
- **Locking a processed document** — on other document forms, the grid
  becomes non-editable after processing; this behavior wasn't separately
  verified for the order form while documenting it — it falls under the
  general backlog item on locking processed documents for all document
  forms.

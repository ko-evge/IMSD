# Discount — Warehouse Revaluation

![Discount](../images/doc_discount.png)

**Important:** despite the name "Discount," this document **has nothing to
do with customer discounts**. It's a **stock-lot revaluation** document: it
changes the carrying price (cost) of a specific stock lot — a markdown (a
price decrease, e.g. for damage/obsolescence) or a markup (a price
increase). Customer discounts/special offers are not implemented as a
separate document type in IMS2 (the per-customer discount mechanism isn't
universal).

## Header

Number, date, warehouse, comment. The partner/counterparty and a
destination warehouse aren't shown on this form — a revaluation isn't tied
to a customer or to moving between warehouses (the warehouse stays the
same, only the price changes).

## Lines

An item is picked **only from actual stock on hand, as a whole lot** —
the `Warehouse` button opens a list of lots (the same stock-picking dialog
used in Expenditure/Selling); the chosen quantity must match the lot's
entire balance (you can't revalue "part" of a lot — a lot either changes
price entirely, or isn't included).

Columns: item, part #, quantity, **New price**, **Old price** (the lot's
old/warehouse price at the moment it was picked, for reference only).
Serial numbers aren't requested when picking — a revaluation doesn't
concern them.

A line is a snapshot of a specific lot; there's deliberately no `Edit` —
if you made a mistake, delete the line and pick the lot again.

## Processing logic

For each open line:

1. **Period check** — same as Expenditure/Selling.
2. **Source-lot check**: the item/part # and the lot's current price must
   match what was recorded on the line.
3. **Quantity check** — unlike Expenditure/Selling, here you're required
   to take the **entire** lot (a discrepancy larger than 0.001, or an
   inactive lot, causes a "NECESSARY TO CHOOSE ALL QUANTITY" error).
4. **Write off the source lot to zero** — the lot is marked inactive.
5. **Create a new lot** with the same item, the same warehouse, the same
   quantity, but the **new price**. The expiry date is inherited from the
   source lot — a revaluation doesn't change the expiry date, only the
   price.
6. **The lot logically "leaves at the old price and arrives at the new
   one"** — but, unlike a warehouse-to-warehouse transfer in Expenditure,
   this does **not** create a second (mirroring) `ms_opr` line. The same
   document line is switched to the new lot (`nm_zps`/`nm_zpp` on that
   same row) and closed — the revaluation happens in one step, with no
   separate expenditure/receiving pair.
7. Reservations and storage locations aren't touched by a revaluation —
   the item physically moves nowhere, only its recorded price changes.
8. The document total is the sum of the lines plus extra sums, same as
   Expenditure/Selling. No cash entry or counterparty balance is created —
   a revaluation isn't tied to a customer's money.

## Mass Revaluation

Besides picking a lot line-by-line via the `Warehouse` button, the form
offers `Mass Revaluation` — an extended search-and-bulk-apply tool:

1. **Find** — search criteria across the warehouse: item name/code, item
   group, supplier, expiry "before…". Returns a list of matching stock lots.
2. **Preview** — the revaluation parameter: a percentage markdown/markup
   or a direct new price. Recomputes the new price for each found line
   **without contacting the server** — the user sees the result before
   applying anything.
3. **Delete** (in the search results) — remove a specific found line from
   the list (not from the DB) — manual refinement of the results.
4. **Apply to All Found** — creates a document line for each lot in the
   result with the computed new price. Requires `Preview` to have been
   clicked explicitly (without that step the button refuses — the old
   behavior of silently falling back to -10% has been removed, the
   revaluation parameter must be visible to the user before applying it).
   A zero price after Preview is also blocked as a likely input error.

This is an enhancement over the original Delphi implementation — there,
line-by-line picking from stock was the only way to create a revaluation
line.

## Printed form

The report prints, per line: quantity, **Old price** (the price before),
**New price** (the price after), **Value change** (quantity × the price
difference) — positive for a markup, negative for a markdown (accounting
sign: a markup increases inventory value, a markdown decreases it). The
document total is the sum of the value change across all lines, not the
sum of quantity/price as in an earlier (incorrect) version of the report.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process — write off the lot at the old price, create it at the new one |
| **Warehouse [Ins]** | Pick a stock lot in full for revaluation |
| **Mass Revaluation** | Find lots by criteria and apply a %/direct price in bulk |
| **Delete [Del]** | Delete a document line |
| **Clear** | Delete all document lines |
| **Reports** | Print the revaluation document |
| **Close [Esc]** | Close the form |

Before processing, lines can be freely added/removed. After processing —
only via rollback.

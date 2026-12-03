# Expenditure / Selling

One and the same document serves two related operation types:

| Type | Meaning |
|---|---|
| **Expenditure** | Writing goods off from stock: a transfer between warehouses, shipment to a company, a write-off with no sale |
| **Selling** | Shipping goods to a customer with a sale amount recorded |

Processing logic is identical for both types (a shared function), the
difference is in a couple of spots noted below.

**Return to supplier** is recorded with this same Expenditure document —
with a "Return to Supplier" operation (set up once in Directory →
Operations). There's no separate return document, same as returns from
customers (see Receiving) — the operation type in the header defines what
the document means.

## Header

Number, date, source warehouse, partner — recipient/customer (the label
changes: "Recipient" for Expenditure, "Customer" for Selling), order (if the
shipment fulfills an order), cash account for payment (optional), comment
(read-only on this form — edited on the receipt).

For **Expenditure** the destination warehouse is additionally shown — if
specified, the document works as a warehouse-to-warehouse transfer (see
below). **Selling** doesn't show a destination warehouse — a sale writes
goods off the company entirely, there's no "receiving" onto another
warehouse.

## Lines

An item is picked **only from actual stock on hand** — the `Warehouse`
button opens a list of lots for the source warehouse, with filters (search
by name/part #, a "Full" mode showing the whole warehouse). Free entry of
"an item that isn't there" is not allowed — you can't write off more than
what's in stock (the quantity check is mandatory both on the client and
during processing). The quantity can't be negative either ("Quantity must not
be negative") — goods coming back from a customer are recorded with a
Receiving document with a return operation.

The `Order` button — shipping against an open order line: the list is
restricted to items the order is waiting on, and after processing it
automatically closes (fully/partially) the matching order line.

Each line stores: item, part #, quantity, the write-off price (the lot's
warehouse price, must match the lot's current cost) and the sale/transfer
price (for Expenditure usually equal to the cost, for Selling — the retail
price).

A line is tied to a specific stock lot — it's not a free entry, but a
"slice" of a specific stock balance at the moment it was picked. You can't
change the quantity/price of an already-picked line — only delete it and
pick again (the `Edit` button is deliberately absent from this form).

If a single lot doesn't have enough quantity for an item, an automatic
breakdown across several lots is available (oldest-first) — with user
confirmation.

## Processing logic

Clicking `Processing` performs the following (for each open line in the
document):

1. **Period check** — the document date must be after the period-close
   date, otherwise "PERIOD IS CLOSED FOR JOB".
2. **Source-lot check**: the item/part # and the lot's price must match the
   values recorded on the document line — if someone changed the lot
   between when the line was picked and processing, the document won't
   process ("PROCESSING STOPPED. INVALID DATA").
3. **Quantity check** — the lot must have enough stock, otherwise "NOT
   ENOUGH QUANTITY".
4. **Write-off from the source lot**: quantity is reduced by the written-off
   amount; if the balance reaches zero, the lot is marked inactive; the
   stock's last-operation date is updated; if the item had a soft
   reservation, the lot's reservation is reduced too.
5. **Releasing a reservation for the order/document** — done **always for
   Selling** and **only for Expenditure with a partner specified** ("sale
   on credit") — a plain warehouse-to-warehouse transfer doesn't touch
   reservations. A reservation tied to the same order or the same document
   is released, up to the shipped quantity; if the reservation is larger
   than what was shipped, it's reduced, not removed.
6. **Warehouse-to-warehouse transfer** (Expenditure only, if a destination
   warehouse is specified): a new lot is created (or topped up) at the
   destination warehouse — **the cost at the new warehouse becomes equal to
   the shipping price** of the source line, i.e. a transfer can "raise" or
   "lower" the carrying price at the destination warehouse. A mirroring
   receiving line is created at the same time — the receiving side of the
   transfer, already in a processed state.
7. **Write-off from a storage location** — if the lot had a specific
   storage spot recorded, the balance at that spot is reduced too (can't go
   negative).
8. **Document total** — quantity × price is summed across all lines (with
   the operation sign taken into account); plus the document's extra sums
   (services/taxes/total) are added — giving the full amount due.

## Differences: Expenditure vs. Selling

| | Expenditure | Selling |
|---|---|---|
| Destination warehouse | Present (optional) — a transfer between warehouses | Absent — goods leave the company |
| Releasing a reservation | Only if a partner is specified (credit shipment) | Always |
| Typical scenario | Transfer, write-off, a shipment to a company with no revenue | A shipment to a customer with revenue recorded |

Both types share the same processing, so all of steps 1–5, 7–8 above work
identically.

**Transfer reporting**: the regular Receiving/Shipping registers
deliberately **exclude** transfers (the goods never left the company) —
transfers have a dedicated **Transfer Register** (Reports → Registers →
Transfer Register), one warehouse at a time, with "Sent"/"Received"
columns (a single warehouse can be both source and destination across
different documents in the period).

## Payment: automatic cash-entry creation

If a cash account is specified in the header, a twin cash document is
automatically created during processing (same date, its own number
starting with `G-`, see [Cash/Bank](06_cash_bank.md)) for the document's total — the money is considered received right
away, with no separate "record payment" step. In this case the
counterparty's balance **is not adjusted** — since payment is recorded
immediately, no debt is created.

If a cash account **isn't** specified, but a partner is — the document's
amount is subtracted from the counterparty's balance — a balance owed is
created ("sale on credit").

## Known differences from the original Delphi implementation

- **Discount cards**: in the original, a sale with a discount card
  specified accumulated usage statistics per item (the base price, the
  discount, the total). In the current IMS2 implementation this
  accumulation is **not ported** — the sale is processed, but
  discount-card usage statistics aren't kept.
- Ledger entries (accounting entries) from the original are not ported —
  in IMS2, accounting is deferred.

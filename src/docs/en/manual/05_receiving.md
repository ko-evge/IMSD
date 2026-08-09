# Receiving

A document recording goods arriving from a supplier into a warehouse. The
primary way goods enter the system at all (apart from manufacture and
revaluation). Once processed, it increases the warehouse balance and
records the lot's purchase price.

## Header

Number, date, supplier, destination warehouse, department, the
order/project this receipt belongs to, comment. The document date cannot
fall within a closed accounting period — otherwise processing is rejected
with a "period is closed" error.

## Lines

Item, catalog number, quantity, unit of measure, cost (a reference value,
doesn't move money), purchase price (the price the item enters stock at),
the lot's expiry date (if applicable), note. A line is added by searching
for the item in the reference list; quantity and price are entered
manually.

## Logic

A receipt always adds goods to stock — there's no reverse meaning to this
document.

During processing, for each line:

1. If the item doesn't yet have a "price with this supplier" card, one is
   created.
2. A new stock lot is created: it records the warehouse, supplier,
   quantity, purchase price, receipt date, expiry date, order link. This
   lot then lives its own life — expenditure, revaluation, and
   manufacture reference it, not the document line.
3. The item's summary card is updated — the accumulated quantity and the
   latest receiving price.
4. The "latest purchase price from this supplier" card is updated — but
   only if this receipt is newer than the already-stored price (older
   receipts can't retroactively overwrite the current price).
5. The document line is marked as processed.

After every line is processed:

- If a supplier is specified and a cash/bank account is NOT — the goods
  are considered taken on credit: the receipt amount is added to the
  balance owed to this supplier.
- If an account is specified — payment to the supplier must be recorded
  as a separate money document (Cash/Bank); the receipt itself doesn't
  touch the supplier's balance and (currently) doesn't automatically
  create a cash entry — see "Differences from the reference
  implementation" below.
- The document is marked processed (status, processing date, document
  total).

Receiving doesn't check quantity "in reverse" — any quantity can be
received, there's no limit.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process — the goods are added to stock, the price and lot are recorded |
| **New [Ins]** | Add a line — pick an item, enter quantity and price |
| **Edit [F4]** | Edit a line |
| **Delete [Del]** | Delete a line |
| **Reports** | Print the receipt |
| **Save [F2]** | Save a draft without processing |
| **Close [Esc]** | Close the form |

Before processing, lines are edited freely. After processing — only via
rollback (the document is undone, the stock lots are voided, the status
returns to unprocessed).

## Differences from the reference implementation

- **No automatic cash-entry creation.** On expenditure documents
  (Sale/Shipping), when an account is specified the system now
  automatically creates a twin Cash/Bank document with the payment entry —
  this is already implemented. For Receiving, an equivalent link existed
  in the original system too (the receiving processing has a "if a cash
  account is specified — record the payment" block that creates a cash
  operation for the receipt amount), but the current port doesn't
  implement it yet: if an account is specified on a receipt, no cash entry
  is created automatically, and payment needs to be recorded manually via
  a separate Cash/Bank document.
- The original system could create a missing supplier price-list card on
  the fly during receiving processing — the current port preserves
  equivalent behavior.

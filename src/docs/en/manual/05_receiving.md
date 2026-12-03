# Receiving

A document recording goods arriving from a supplier into a warehouse. The
primary way goods enter the system at all (apart from manufacture and
revaluation). Once processed, it increases the warehouse balance and
records the lot's purchase price.

**Return from customer** is recorded with this same Receiving document —
just with the "Return" operation (or similar, set up once in Directory →
Operations, see `24_directory.md`) instead of a regular receipt from a
supplier. There's no separate "Return" document — the operation type in
the header defines what the document means.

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
manually. The quantity can't be negative ("Quantity must not be
negative") — a return to the supplier is a separate Expenditure document
with a return operation, not a minus line here.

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
- If an account is specified — the goods are considered paid right away:
  the receipt doesn't touch the supplier's balance, and a cash document
  for the receipt amount (money paid out) is created automatically, with
  its own number starting with `G-` (see [Cash/Bank](06_cash_bank.md)).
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
returns to unprocessed). A receipt can't be rolled back once its goods
have been partly shipped/used or are reserved — see
[Rollback](16_tools_document_fixes.md).

## Calculate — distributing expenses into cost

The **Options → Calculate** button opens a dialog that recalculates
prices across all lines of the document at once — before processing. Each
receiving line has two prices: **Cost** (the value stock is recorded at)
and **Price** (the supplier's price from the invoice) — usually they
match, but they diverge when there are extra expenses (shipping, customs,
insurance, brokerage) entered separately in the document's extra charges
(Charges, "Services" type).

### Add expenses in Cost (and Price)

The most commonly used operation — distributes the expense amount
**proportionally to each line's value**:

```
factor    = total_expenses / total_goods_value
new_price = original_price + original_price × factor
```

The rounding remainder (cents that don't divide evenly) is added to the
**most expensive line** in the document — so the recalculated total
exactly matches (goods + expenses), with no "lost" cents.

There are two variants: **"...in Cost and Price"** adds the expenses to
both prices; **"...in Cost only"** leaves Price (the supplier's invoice
price) untouched and only changes Cost (the warehouse cost). The second
is useful when you reconcile with the supplier against their original
invoice price, but the warehouse needs the full landed cost.

Running Calculate again (e.g. expenses in Charges changed after the first
run) always recalculates from the original supplier price, not from the
already-modified price from the previous step — so re-running doesn't
"double up" the markup.

### Other Calculate operations

| Operation | Action |
|---|---|
| **Cost = Price** | Sync — fills the empty price from the non-empty one |
| **Convert prices from $ / to $** | Convert between currency and local price at the exchange rate |
| **Calculate Margin/Discount of arrival** | Cost = Price + Price × (percent / 100) |
| **Round $ prices / Round prices** | Round prices to a given number of decimals |
| **Clear all prices** | Zero out all prices (Cost, Price and their currency variants) |

## Differences from the reference implementation

- **Automatic cash entry.** As in the original system ("if a cash account
  is specified — record the payment"), processing a receipt with an
  account specified automatically creates a twin Cash/Bank document for
  the receipt amount — the same as on Expenditure/Sale documents.
- The original system could create a missing supplier price-list card on
  the fly during receiving processing — the current port preserves
  equivalent behavior.

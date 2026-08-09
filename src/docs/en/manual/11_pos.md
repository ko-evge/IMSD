# Point of Sale (F6)

![Point of Sale](../images/pos_main.png)

A "single screen" retail-sale interface — item search, adding to a
receipt, payment, printing the receipt — without going through a full
expenditure document. Each sale is recorded as a separate receipt
(Receipt #) with continuous numbering.

## Before you start

Three required fields need to be set in the header — without them the
**Sell** button stays disabled:

| Field | Purpose |
|---|---|
| **Warehouse** | The warehouse goods are written off from |
| **Price List** | The price list prices are taken from |
| **Discount** | A discount (optional) — applies to the whole receipt |
| **Account** | The account/cash register money goes into |

## Finding and adding an item

1. Enter a code, barcode, or part of an item's name in the search field,
   click **Search** (or press Enter).
2. Search results appear in the left-hand table (Item / Code / Qty in
   stock / Price).
3. Pick a row, set **Qty** (quantity) and adjust **Price** if needed,
   click **Add ↓** — the item moves into the cart on the right.
4. **Clear** next to the search results clears the found list; a
   separate **Clear** next to the cart clears the whole receipt.

## Cart

The right-hand table — items in the current receipt (Item / Code / Qty /
Price / Amount). The header shows the receipt number (**Cart — Receipt
#N**). The cart's **Delete** button removes the selected line. The total
amount — **Total** — is at the bottom.

## Completing a sale

| Button | Key | Action |
|---|---|---|
| **Sell** | F1 | Process the sale — a confirmation with a breakdown (lines/subtotal/tax/total) appears; after confirming, a "Sale complete" dialog opens with a **Print Receipt** button (prints the receipt, see the `pos_receipt` form) |
| **Report** | F5 | A sales report for the shift/period (Sales Register) — period, mode (totals only / brief / detailed), a **Print** button |
| **Close** | — | Close the register |

After a sale, the cart and receipt number reset for a new receipt; the
warehouse/price list/account stay selected — the next sale starts right
away.

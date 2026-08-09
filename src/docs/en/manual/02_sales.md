# Sales

![Sales](../images/doc_sales.png)

A document shipping goods to a customer with a bill issued. Similar to
Shipping, but geared toward processing payment and reporting.

## Header

Number, date, customer (counterparty), source warehouse, payment status
(unpaid/paid), comment.

## Lines

The item table: item, part #, quantity, unit, price (the warehouse price and separately the sale price), amount, note.

## Difference from Shipping

**Shipping** (expenditure) is simply shipping goods out. Can be between
warehouses (a transfer) or between companies.

**Sales** is shipping goods to a customer with money accounted for. The
line tracks the sale price (which differs from the warehouse price).

Requesting an item not in stock is not allowed — the system won't let you
write off more than what's available.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process — the goods are written off from stock, the sale is recorded |
| **Reports** | Print the bill/invoice |
| **Options** | Extra actions — extra sums, expense distribution |
| **Warehouse [Ins]** | Pick an item from stock on hand |
| **Delete [Del]** | Delete a line |
| **Save [F2]** | Save |
| **Edit [F4]** | Edit a line |
| **Close [Esc]** | Close the form |

Before processing, lines are edited freely. After processing — only via
rollback.

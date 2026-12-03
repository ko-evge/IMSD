# Documents — Document List

![Document List](../images/documents_list.png)

Opened from the main menu with the **Documents** button or the **F2** key.
Shows every document in the company in one table — receiving,
expenditure, cash operations, orders.

## What's on screen

A table with columns: document number, date, operation, counterparty,
warehouse, order, bank account. Each row is one document. At the bottom —
the count of unprocessed documents.

Column headers are clickable — sorts by that column. The icon next to a
header opens a filter for that column.

## Buttons

| Button | Key | Action |
|---|---|---|
| **Open** | F2 | Open the selected document — opens the appropriate form (receiving, expenditure, order, etc.) |
| **New** | F3 | Create a new document — asks for the operation type and opens the matching form |
| **Delete** | F4 | Delete the selected document (only if not processed) |
| **Report** | F9 | Print the document |
| **Color** | F8 | Assign a color tag to the document — for visually flagging priority |
| **Filter** | — | Expands the filter panel by operation type, period, counterparty |
| **Close** | Esc | Close the list window |

Double-clicking a row does the same as **Open**.

When creating a document with **New**, the number is either filled in
automatically by the operation's counter (and can't be edited) or typed
in by hand. A document of the same type with the same number and the same
date can't be created twice — the system replies "Document already
exists"; change the number or the date. If you aren't allowed to work
with a document type (see [User Access](19_tools_user_access.md)), the
system refuses to create, delete, process or roll back such documents
with "Access to this document type is denied".

---

# Receiving

![Receiving](../images/doc_receiving.png)

A document recording goods arriving into a warehouse from a supplier.
Opened from the document list or created via **New**.

## Header

Number, date, operation, supplier, warehouse, order (if the receipt is
linked to a supplier order), comment.

## Lines

The item table: item, part #, quantity, unit of measure, cost, price,
amount, note.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process the document — the goods are added to stock, balances are updated |
| **Reports** | Print the invoice |
| **Options** | Extra actions — serial numbers, extra sums, expense distribution |
| **New [Ins]** | Add a line — pick an item and enter quantity/price |
| **Edit [Enter]** | Edit the selected line |
| **Delete [Del]** | Delete a line |
| **Close** | Close the form |

Before processing, lines can be changed freely. After processing — the
document can only be changed via rollback. Quantities on lines can't be negative.

---

# Shipping / Transfer — Expenditure

![Expenditure](../images/doc_shipping.png)

A document recording goods shipped out of a warehouse — to a customer or
to another warehouse (a transfer).

## Header

Number, date, source warehouse, recipient (customer or destination
warehouse), comment.

## Lines

Item, part #, quantity, price, amount, status (St), note.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process — the goods are written off from stock |
| **Reports** | Print the invoice/bill |
| **Options** | Extra actions |
| **Warehouse [Ins]** | Pick an item from stock on hand — shows only what's physically available |
| **Delete [Del]** | Delete a line |
| **Save** | Save changes to a line |
| **Edit [F4]** | Edit a line |

Selling an item not in stock is not allowed — the system won't let you
write off more than the available balance.

---

# Bank / Cash — Money Operation

![Money Operation](../images/doc_bank.png)

Tracks money movement — a bank account or cash. The document is made up
of transaction lines: from, to, how much.

## Header

Number, date, bank account, comment.

## Lines

Operation, debit, credit, source account, destination account,
counterparty (an individual or a company), reference document number.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process — the money actually moves between accounts |
| **Total** | The document's total amount |
| **Reports** | Print |
| **Charges** | Extra charges (fees, interest) |
| **New [Ins]** | Add a transaction line |
| **Edit [F4]** | Edit a transaction line |
| **Delete [Del]** | Delete a transaction line |
| **Save [F2]** | Save |

---

# Purchase Order — Supplier Order

![Supplier Order](../images/doc_purchase_order.png)

Ordering goods from a supplier. Unlike receiving and expenditure, it
doesn't move goods right away — it records an intent and tracks
fulfillment. Described in detail as a separate subsystem in the general
overview ("Supplier orders").

## Header

Number, date, supplier company, work order (if the order is tied to a
larger project), comment, extra charges (shipping, handling).

## Tabs

- **Items** — order lines: item, part #, quantity, price, amount, unit,
  note
- **Linked Documents** — receipts already recorded against this order
- **Components** — the order broken down into components by spec

### Components

![Order Components](../images/order_components.png)

Shows what needs to be bought to fulfill the order, if the ordered lines
are assembled products. Columns: item, code, required, in stock, ordered,
reserved (total and for this order), note.

| Button | Action |
|---|---|
| **Create Components** | Break down the order lines by spec — the system deletes the old list and builds a new one |
| **Update** | Recalculate stock/order/reservation data without changing the component list |
| **New** | Add a component manually |
| **Delete** | Delete the selected component |

## Top-panel buttons

| Button | Action |
|---|---|
| **Processing** | Change the order status / process it |
| **Reports** | Print the supplier order or a quotation |
| **Save Variant** | Save the current set of lines as a variant — for comparing different configurations |
| **Load Variant** | Load a previously saved variant |
| **BOM Matrix** | A summary table: components in rows, orders in columns — how much of each is needed |
| **History** | Change history for the selected line |

## Bottom-panel buttons (Items tab)

| Button | Action |
|---|---|
| **New [Ins]** | Add an order line |
| **Edit [F4]** | Edit a line |
| **Delete [Del]** | Delete a line |
| **Save [F2]** | Save changes |
| **Close [Esc]** | Close the form |

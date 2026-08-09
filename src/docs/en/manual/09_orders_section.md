# Orders — Customer Orders (F3)

![Order list](../images/orders_list.png)

A reference-style subsystem, **not a direct-action document** — by itself
it doesn't move stock or spend money. An order records "we were ordered
from" (customer, period, a list of lines with requested quantities), and
the actual shipping against the order happens from an expenditure/sale
document (the **Order** button in the expenditure dialog) — there you
pick an open order line, then a lot in stock. When the document is
processed, the order's remaining quantity decreases automatically.

> Not to be confused with a supplier order (the **Order** document,
> accessible via Documents/F2 → New) — there, we place the
> order; here, we're ordered from. The symmetry: Orders (F3) = "we were
> ordered from," Projects (F4) = "we order."

## Order list

| Column | What it shows |
|---|---|
| **Order #** | Order number (arbitrary, entered manually) |
| **Customer** | Customer |
| **Start / End** | Planned start/end dates |
| **Status** | Open / Closed |
| **Requested** | Total requested quantity across all lines |
| **Shipped** | Total actually shipped |
| **Comment** | Comment |

Closed orders (`Closed`) are shown in gray italic — visually distinct
from open ones, but not hidden from the list.

### List buttons

| Button | Key | Action |
|---|---|---|
| **New** | Ins | New order — number, customer, start/end dates, comment |
| **Open** | Enter | Open the order — lines, statuses, shipping (double-clicking a row does the same) |
| **Delete** | Del | Delete the whole order |
| **Reports** | — | The **Orders Reference** report — across all orders at once |
| **Close** | Esc | Close the window |

## New order

![New order](../images/orders_new.png)

| Field | Required | Notes |
|---|---|---|
| **Order #** | yes | Arbitrary text/number |
| **Customer** | yes | Searched from the partners reference table |
| **Start** | no | Defaults to today |
| **End** | no | Planned end date |
| **Comment** | no | |

## Order card (Open)

![Order card](../images/orders_detail.png)

A table of order lines: item, code, requested, shipped, remaining, status
(`Open`/`Closed` — closes automatically when a line is fully shipped). At
the bottom — a summary: line count, total requested/shipped.

| Button | Action |
|---|---|
| **New** | Add a line — item + requested quantity + comment |
| **Delete** | Delete the selected line |
| **Print** | Print this order's report directly (same report as Reports) |
| **Reports** | Choose a report for this order (Order Reference) |
| **Close Order** | Close the order manually, regardless of remaining line quantities — the order disappears from the open list. This action can't be undone through the UI |
| **Close** | Esc — just closes the window, doesn't affect the order's status |

> **Close Order** isn't just called "Close" so it's not confused with
> closing the window itself — a deliberate choice when designing the
> dialog.

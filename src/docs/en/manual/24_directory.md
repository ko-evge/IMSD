# Directory — Reference Tables (F9)

![Directory menu](../images/directory_menu.png)

The single access point to every reference table in the system — items,
partners, warehouses, operations, categories, etc. Clicking **Directory
[F9]** opens a dropdown list of 51+ reference tables (the list comes
from the system's registry of reference tables and is loaded once at
login; only tables in that registry can be opened). Picking a reference table opens it in the universal editor — the
interface is identical for absolutely every reference table, no matter
what it actually stores.

## The universal reference-table editor

![Reference table example](../images/directory_reference.png)

Any reference table opens as a searchable table:

- **Search** — filters by name, updates as you type. The counter on the
  right (e.g. `50/971`) shows "how many rows are shown / how many were
  found in total" — the table loads in chunks, not all at once.
- The list shows the main name column; deleted records (see below) are
  shown in gray, struck through, but don't disappear from the list.

| Button | Action |
|---|---|
| **New** | Create a new record — opens a form with all the reference table's fields |
| **Edit** | Edit the selected record |
| **Delete** | Flag the record as deleted (or restore it, if already deleted) — see below |
| **Close** | Close the window |

A few service tables — users, system settings, the report list,
document-numbering counters, interface translations and internal data
tables — can be changed only by an administrator; for other users
saving is refused with "Admin access required".

### The record form (New / Edit)

![Edit form](../images/directory_edit.png)

Form fields are generated automatically from the database table's
structure — labels and field type (`(TEXT)`, `(NUMBER)`, `(DATE)`, etc.)
are shown right on the form. Required fields are marked with a red
asterisk. The exact same screen is also used when picking a reference
value from within a document (e.g. picking a supplier on a receipt) —
there, instead of **New/Edit/Delete**, the bottom shows **New/Select**,
so a missing record can be created on the spot while filling in the
document, without interrupting the work.

### Soft delete

The **Delete** button doesn't physically erase anything — it sets a
service "deleted" flag. A deleted record:

- disappears from search when picking a value inside a document (it can
  no longer be picked for a new operation);
- stays visible in the reference table itself (grayed out, struck
  through) — this doesn't harm the history of already-created documents
  referencing it;
- can be restored — clicking **Delete** again on such a record clears the
  flag.

Physically deleting records from reference tables isn't available through
the UI — a deliberate decision, since reference tables are used as
foreign keys across every operation, and deleting them retroactively
would break history.

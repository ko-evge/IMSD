# Tools → Rollback, Special Operations

Two tools for fixing already-processed documents after the fact —
different scales of intervention. Combined on one page since both work
with the same document list for a period and both are a last resort, not
an everyday action.

## Rollback — Document Rollback

![Rollback](../images/tools_rollback.png)

Fully rolls back a processed document: returns stock/cash to the state
"before the document," as if it had never been processed. The reverse of
`Processing`.

1. Set a period (**From**/**To**), click **Filter**.
2. On the left — the document list for the period (number, date,
   operation type, counterparty, warehouse, status: `open`/`processed`).
   Pick a document — its lines appear on the right.
3. You can roll back the whole document, or just one line.

| Button | Action |
|---|---|
| **Rollback Document** | Roll back the whole document — every line |
| **Rollback Line** | Roll back only the selected line (a partial rollback) |
| **Mass Rollback** | Roll back EVERY processed document for the period at once, in reverse chronological order. Period checks are skipped for this — intended for a full state restore |
| **Close** | Close the window |

> Mass Rollback is an irreversible bulk action; it asks for explicit
> confirmation showing the document count and period.

## Special Operations — Targeted Document Fix

![Special Operations](../images/tools_special_ops.png)

Direct editing of a document header's number/date **without a rollback**
— only for typos made at creation time. The operation type is
not editable here — shown for reference only.

1. Set a period, **Filter** — the same document list as in Rollback.
2. Pick a document — the current number and date are filled into the
   form below.
3. Enter new values, **Apply**.

The edit is blocked if the new date would break the chronology of lots
across the whole goods-movement chain (receiving → expenditure → repeat
manufacture, etc.) or fall within an already-closed period (see Change
Date).

| Field/Button | Notes |
|---|---|
| **Document #** | The new document number |
| **Date** | The new date |
| **Operation (read-only)** | The operation type — reference only, not editable |
| **Apply** | Apply the fix |
| **Close** | Close the window |

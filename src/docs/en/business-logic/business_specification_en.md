# IMS2 — Full Business Specification

A consolidated document: what kind of system this is, what objects it's
built from, how those objects map to tables, how the tables relate to
each other, what happens inside each operation, and which services affect
what. Independent of any specific implementation (UI, PHP, ES6) — where
the implementation matters for understanding the logic, a reference to
the specific field/table is given.

Sources this document was assembled from (they complement, not duplicate,
each other): `docs/en/business-logic/concept_en.md` (philosophy),
`docs/en/database/db_fields.md` (field prefix system),
`docs/en/database/db_dictionary.md` (full table dictionary, auto-generated
from the live schema), `docs/en/business-logic/taxes_en.md`,
`docs/en/business-logic/orders_en.md`, `docs/en/business-logic/projects_en.md`,
`docs/en/business-logic/events_en.md`, `docs/en/business-logic/subsystems_en.md`.

---

## 0. Who this is for

This document is for someone who needs to understand the system **as a
business problem**, regardless of what it's written in: an analyst, a new
developer, someone porting the logic to a different stack. If you need to
read the SQL line by line — see `docs/en/database/db_fields.md` and
`docs/en/database/db_dictionary.md`. If you need to explain to an end user
how to click buttons — see `docs/en/business-logic/subsystems_en.md`
(overview) and `docs/en/manual/` (a step-by-step guide for every form,
with screenshots).

---

## 1. Idea and principles

The system is called IMS — an **operational-control system**, not
accounting, not an ERP, not a warehouse program in the narrow sense. Its
job is to keep data about goods and money **current**: what's happening,
who, when, how much, from where, to where. Everything else (stock
balances, amounts owed, reports) follows from the recorded operations
rather than being independently stored data.

Base rules (detailed reasoning for each is in `concept_en.md`):

1. **The document comes before the action.** The document appears in the
   system first, then the physical operation happens against it — not the
   other way around. Reason: if a document is recorded after the fact,
   it's either never recorded, or recorded with errors — the person doing
   the work no longer cares.
2. **Every movement of goods/money is a document.** No verbal orders,
   notes, or actions "around the system" — otherwise data drifts from
   reality.
3. **Releasing goods without a document is not allowed. Selling something
   not in stock is not allowed** (you can't write off what doesn't
   exist). **Manufacturing from missing components is allowed** — the
   shortage is recorded but doesn't block output (exact behavior is
   configured per deployment).
4. **A document with a zero price is not processed** — a hard rule; a
   zero price devalues every calculation and report.
5. **A stock balance is computed, not stored.** Stock is a function of
   every processed document, not a separate number that could be
   "corrupted" independently of the documents.
6. **Lot-based (batch) tracking.** Every receipt is a separate lot with
   its own price and history (who supplied it, when, at what price).
   Expenditure writes off from a specific lot, never "averages" the
   warehouse.
7. **A processed document is not editable — only rollback.** A rollback
   undoes the stock consequences and returns the document to draft;
   editing is then possible again, followed by re-processing.
8. **Work only through reference tables**, not free text — this way an
   untrained person can't get a name/code wrong, and the data stays
   usable for grouping in reports.
9. **A report is computed, not stored.** A report is always recalculated
   from current operations; if a document from a past period is corrected
   today, an old report rebuilt today will show the corrected data.

---

## 2. Object model

### 2.1. Three classes of tables

| Prefix | Class | Meaning | Who changes it |
|---|---|---|---|
| `spr*` | **Reference tables** | Master data: items, partners, warehouses, operation kinds, tax rates, etc. | Filled in once, changed rarely, deletion is soft only (`pr_dl=1`), so as not to break references from old documents |
| `ms_*` | **Transactional (movement)** | Documents, their lines, stock, orders, reservations — what the user's work generates | Grows during operation, never overwritten "around the system" — only through document processing/rollback |
| `sys*` / `ref_*` | **System metadata** | Describes the reference tables themselves for the universal editor (which fields, which types, which reference table a field is tied to), the printed-reports registry | Changed during development/configuration, not during normal work |

Field name = `prefix_root` (e.g. `kd_im` = code+item). The full prefix
table is in `docs/en/database/db_fields.md §1`. Key points for
understanding the object model:

- `nm_*` — internal record number (PK/FK, system-generated, not shown to
  the user in raw form — the user sees `kd_dk`, the "document number").
- `kd_*` — code, foreign key to a reference table.
- `pr_*` — flag.
- `st_*` — status.
- suffix `1` on a field pair — "after" (`sm_op` → `sm_op1` — price
  before/after).
- suffix `dl` — the same value in dollars (multi-currency copy).

### 2.2. Base entities

| Entity | Table(s) | What it is |
|---|---|---|
| **Document** | `ms_dok` (header) + `ms_opr` (lines) | The unit of a business operation. One document = one fact ("On June 15 100 units of item Z arrived from supplier X at price 10"). |
| **Item** | `sprim` | Anything the company receives/issues: material, part, finished product, service. |
| **Partner** | `sprps` | Supplier and/or customer (one company can be both). |
| **Warehouse** | `sprsk` | A physical storage location. |
| **Operation kind** | `sprch` (a legacy name in the code — actually `sprchk`) | A specific document name within a direction (e.g. "Receiving from Supplier," "Receiving Return" — both `kd_op=1`, but different `pr_ch`). Defines auto-numbering, direction (`tp_opr`), tax override. |
| **Stock lot** | `ms_skl` | One batch of an item that arrived in a single receipt — with its own price, date, supplier, storage location. The sum of `kol_tk` across an item's open lots = on-hand balance. |
| **Item card (accumulator)** | `ms_ops` | An aggregate per item: total received, total amount. Created on the first receipt, grows with every operation. |
| **Customer order** | `ms_zak` (header) + `ms_opz`/order lines | "The customer wants this much" — a checkpoint, doesn't move goods/money by itself. |
| **Supplier order / Project** | `ms_zak` (same mechanism, `kd_op=4`) + `ms_prj`/`ms_prjp` (Projects) | Mirror of Orders: "we want to receive/make this much." |
| **Product / specification (BOM)** | `spriz` (header) + `ms_izd` (composition lines) | A recipe: a product = a list of components with quantities. |
| **Reservation** | `ms_res` | Goods physically in stock, but "promised" to a specific customer/order. |
| **Serial number** | `ms_ser` | A unique number attached to a unit of stock from a specific lot. |
| **Placement** | `ms_loc` | Exactly where on the warehouse an item sits (rack/shelf/cell). The cell code (`kd_lc`) is free text, with no reference-table FK (verified: `sprloc` does not exist in the schema; not to be confused with the Departments reference `sprpd`). |
| **Document extra amount** | `ms_sum` | Services/taxes/totals added to a document on top of the goods value. |
| **Event/notification** | `ms_eve` (facts) + `sprev` (rules) | Automatic tracking of stock/operations. |
| **Price list / discount** | `sprdis`+`sprds` (headers) + `ms_dis` (price lines) | Special prices for a customer/customer group. |

### 2.3. How the objects relate (text ER diagram)

```
sprim (Item) ──┬─ kd_im ──▶ ms_opr.kd_im        (item in a document line)
               ├─ kd_im ──▶ ms_ops.kd_im         (accumulator card)
               ├─ kd_im ──▶ ms_skl.kd_im         (stock lot)
               ├─ kd_im ──▶ spriz.kd_im          (spec header, if a product)
               └─ kd_tg ──▶ sprtg (item's tax group)

ms_dok (Document, header) ──┬─ nm_zp ◀── nm_zpd ── ms_opr (lines)
     kd_op = type              ├─ nm_zp ◀── nm_zpd ── ms_sum (extra amounts)
     kd_ps = partner            ├─ kd_ps ──▶ sprps (partner)
     nm_sk = warehouse           ├─ nm_sk ──▶ sprsk (warehouse)
     pr_ch = operation kind      ├─ pr_ch ──▶ sprchk (operation kind → taxes, auto-numbering)
     nm_zak = order              └─ nm_zak ──▶ ms_zak (order, if linked)

ms_opr (document line) ──┬─ nm_zpd ──▶ ms_dok (owning document)
     kd_im = item          ├─ kd_im ──▶ sprim (item)
     nm_zpo = card           ├─ nm_zpo ──▶ ms_ops (item card)
     nm_zps = source lot     ├─ nm_zps ──▶ ms_skl (which lot it was drawn from, for expenditure)
     nm_zpr = reservation    ├─ nm_zpr ──▶ ms_res (if the line reserves/uses a reservation)
     nm_zak = order          └─ nm_zak ──▶ ms_zak (if the line fulfills an order line)

ms_skl (lot) ──┬─ nm_zpo ──▶ ms_ops (item card)
               ├─ nm_zps ──▶ ms_opr (the receiving line that created the lot)
               ├─ nm_sk  ──▶ sprsk (warehouse)
               └─ kd_lc  = cell code (free text, no FK)

ms_zak (order, header) ──┬─ lines: ms_opz (Orders) / ms_prjp (Projects)
                          └─ documents: ms_dok.nm_zak = ms_zak.nm_zp (all documents
                             that fulfill the order — can be many)

spriz (product, BOM header) ──── lines ms_izd (component, kl_iz = quantity per 1 unit of the product)
      during manufacture (kd_op=7): ms_obp — links the composition to a specific manufacture document

sprnl (tax rate, period) ◀── kd_n1/n2/n3 ── sprtg (item's tax group)
                           ◀── kd_n1/n2/n3 ── sprchk (tax override by operation)

ms_res (reservation) ──┬─ nm_zak ──▶ ms_zak (for which order)
                        ├─ nm_zpo ──▶ ms_ops (which item)
                        └─ nm_zpd ──▶ ms_dok (which document created it)
```

**Important about `sm_op`/`sm_op1` (the price pair in `ms_opr`):** the
meaning depends on the document type — not a "universal" pair, but a
contextual one:

| kd_op | `sm_op` (BEFORE) | `sm_op1` (AFTER) |
|---|---|---|
| 1 (receiving) | cost including extra charges (after Calculate) | supplier's price "as on the invoice" |
| 2/5/9 (expenditure/sale/discount) | sale/operation price | the price the item was carried at in stock (cost of the write-off) |

---

## 3. The document — the central unit

### 3.1. Lifecycle

```
Creation (header) → Filling in (lines) → Processing → [Done]
                                              │
                                              ▼
                                          Rollback ──▶ back to draft
```

- **Draft** (`st_dk=1`) — the header and lines can be changed freely.
- **Processing** — the moment the system applies the document: updates
  stock/money/reservations/order statuses. Happens once, atomically (in
  implementation terms, inside a DB transaction).
- **Processed** (`st_dk=0`) — view and print only; editing is forbidden.
- **Rollback** (`rollback_document`) — undoes exactly the stock/money
  consequences that processing applied, and returns the document to
  draft. Can be done for a single document or in bulk ("roll back
  everything after this date" — in reverse chronological order, admin
  only). A single line can be rolled back separately
  (`rollback_single_line`) only while other processed lines remain; the
  last one goes only with the whole document (see §9).
- **Concurrency.** Processing and rollback lock the document header and
  the stock lots they touch (`SELECT … FOR UPDATE`, lots always in
  ascending `nm_zp` order) — a second document against the same lot waits
  for the first and sees the final balance. Creating documents and reading
  lock nothing.
- **Document number** is unique per (`kd_op`, `kd_dk`, `dt_dk`) — the
  unique index `ms_dok_num_uq`; deleted documents keep their numbers.
  Quantities can't be negative (rejected on line entry and on
  processing).

### 3.2. Document types (`kd_op`)

A single digit in the document header determines all downstream
processing logic. Within one `kd_op` there can be many **operation
kinds** (`sprchk`/`pr_ch`) with different names and settings (their own
tax, their own auto-numbering), but the processing logic is the same for
the whole `kd_op`.

| kd_op | Direction | Meaning | Moves |
|---|---|---|---|
| **1** | receiving (+) | Receiving — arrival into stock | `ms_skl` +, creates a lot, `ms_ops` grows |
| **2** | expenditure (−) | Expenditure/Transfer — write-off or warehouse→warehouse move | `ms_skl` −, writes off from specific lots |
| **3** | money | Bank/Cash — money movement on an account | `sprka` (account balance) |
| **4** | order | Order — an intent, moves nothing physically | `ms_zak`, order line statuses |
| **5** | expenditure (−) | Selling — sale to a customer (same mechanism as 2, different purpose) | `ms_skl` − |
| **7** | receiving+expenditure | Manufacture — production: minus components per BOM, plus finished product | `ms_skl` ± |
| **9** | — | Discount/revaluation | usually no goods movement — a price adjustment/discount |
| *(correction, `kd_op=7`, `pr_ch=70`)* | — | Correction — sets a lot to "was → became" (quantity and cost), e.g. after a stocktake | `ms_skl.kol_tk`, `ms_skl.sm_tk` |
| *(service)* | — | Service — an operation with no stock involvement (a service), reflected in money/extra sums | `ms_sum`/money |

### 3.3. What happens during processing — by type

**Receiving (`kd_op=1`, `process_receiving_doc`).**
For each line: a new stock lot (`ms_skl`) is created with a quantity,
price, receipt date, supplier; the item card (`ms_ops`) is incremented by
quantity/amount; if the item has serial numbers, they're attached to the
lot (`ms_ser`). The lot price is taken **after** running through Calculate
(see §7.1), if extra charges were distributed. Tax on receiving is **not
calculated automatically** — entered manually in `ms_sum` (see §7.3).

**Expenditure / Selling (`kd_op=2,5`, `process_expenditure_doc`).**
For each line: the lot to write off from is the one fixed in the line when
it was picked (if one lot isn't enough, picking splits the quantity across
lots, oldest first); processing checks that the item and the cost `sm_op1`
still match the lot and that it holds enough, then reduces `kol_tk`.
Configured control hooks (§11) run before any write-off. If the line is linked to an order
(`nm_zak` filled in), the order line's `kl_sk` (shipped) is updated; once
`kl_zk` (ordered) is reached, the line and, if all lines are closed, the
whole order close automatically. Selling an item not in stock is
physically impossible — blocked at the level of available balance
(concept §1.3). Tax is calculated automatically (see §7.3), via
`calculate_document_taxes`/`calculate_lines_tax`.

**Bank/Cash (`kd_op=3`, `process_cash_doc`).**
A money operation — debits/credits an amount on an account (`sprka`). Can
be created automatically when a goods document is processed with
"payment on the spot" (`auto_create_cash_operation`) — then requires no
separate entry by the user. Such a cash companion gets its own number
`G-…` (`cash_companion_code()` — from the source's `kd_op`, number and
date, so two source documents never share a companion), keeps the
source's date, can't be rolled back on its own and disappears when the
source is rolled back.

**Order (`kd_op=4`, `process_order_doc`).**
Moves nothing physically — records an "intent." Actual fulfillment
happens through linked receiving/expenditure documents (`ms_dok.nm_zak`
points to this order).

**Manufacture (`kd_op=7`, `process_workshop_doc`).**
For a given product and quantity: the BOM is expanded (`spriz`→`ms_izd`),
for each component the required quantity is computed = component's
`kl_iz` × the product quantity; each component is written off from stock
(same as Expenditure — from specific lots), the finished product is
received as a new lot (same as Receiving), the product's cost is
calculated from the composed lots (`calculate_workshop_cost`) — either
automatically or fixed manually (`ms_dok.pr_pcm` — Manufacture pricing
mode). **A shortage of components does not block manufacturing** — it's
recorded as a fact, behavior is configured per deployment (§1.3). The link
between a composition and a specific manufacture document is stored in
`ms_obp`.

**Discount / revaluation (`kd_op=9`, `process_discount_doc`).**
Served by the same dialog as Expenditure/Selling (a single form,
configured via the `CONFIGS` map per type), but doesn't always move
stock — can be a pure price revaluation.

**Correction (`process_correction_doc`, `kd_op=7`, `pr_ch=70`).**
Sets an existing lot (or a new position) to the "after" quantity and cost
— e.g. bringing the database in line with a stocktake, or a corrected
supplier invoice. The "before" snapshot is refreshed under lock at
processing time. A correction can't be processed as manufacture; its
rollback undoes the delta (current − (after − before)), not the absolute
"before", and is refused if more was issued from the lot after the
correction than would have been possible without it.

**Service (`process_service_doc`).**
An operation with no stock movement — a service; reflected only in extra
sums/money.

---

## 4. Lot-based tracking and stock balances

An item's balance = `SUM(ms_skl.kol_tk)` across all non-empty (`pr_zp=1`)
lots of that item at the warehouse. Nothing is stored as a "separate
number" — the balance is always a recomputed function of the lots, and
the lots are a function of the processed documents. This guarantees the
balance can never "drift" from the documents: if a balance looks wrong,
some document is wrong, and it needs to be found and fixed (via
rollback/a new document), not the balance patched by hand.

Write-offs come from specific lots (`ms_opr.nm_zps → ms_skl.nm_zp`), not
averaged — so the cost of a write-off is always exact (not a weighted
average unless configured otherwise), and you can always trace "this unit
arrived from supplier X on such-and-such date."

**A report as of a past date.** The system doesn't store historical
snapshots — instead it takes current balances and mathematically "rewinds"
every operation after the requested date in a temporary working copy
(referenced in project memory as the "report rollback mechanism" — the
mechanism is designed, not yet fully implemented for every report). Real
data is never touched.

---

## 5. Orders and Projects — mirror mechanisms

| | **Orders** (F3) | **Projects** (F4) |
|---|---|---|
| What it records | "The customer ordered from us" | "We want to make/assemble" |
| Tables | `ms_zak` + `ms_opz` | `ms_zak` (type 4) + `ms_prj`/`ms_prjp` |
| "Target" field | `kl_zk` — ordered | `kl_zk` — how much needs to be made |
| "Actual" field | `kl_sk` — shipped | `kl_sk` — made |
| Actual fulfillment | a normal expenditure document, the "Order" button | a manufacture document (Workshop), the "Project" button |
| Auto-close | a line closes when `kl_sk=kl_zk`; when all lines are closed, the whole order closes | same |
| Manual close | Close Order — early, even if not everything is shipped | Close Project — same |
| Editing restrictions | target can't be reduced below actual; a line/order with a nonzero actual can't be deleted | same |
| Special tab | "Components" — supplier-order BOM breakdown (what needs to be bought) | "Components" — computes on the fly what's short for the remaining plan (not stored, doesn't reserve, Refresh button) |

Neither mechanism **moves stock by itself** — they're checkpoints
("this much ordered/needed — this much done"); movement only happens
through normal documents, which optionally link to the order via
`ms_dok.nm_zak`.

---

## 6. Products and manufacturing (BOM)

- **Specification header** — `spriz` (one record per product, `kd_im`
  refers to the item card in `sprim` — a product is also a regular item,
  just with a recipe).
- **Composition** — `ms_izd`, lines: component (`kd_im`) + quantity per
  unit of the product (`kl_iz`).
- **Breakdown** is used in two places:
  1. **Purchase Order → Components** — an order to a supplier for N units
     of a product is expanded into the requirement for each component
     (`ms_skz` stores the order's component breakdown), matched against
     "needed / in stock / already ordered / reserved" — to figure out
     what to buy.
  2. **Manufacture (kd_op=7)** — actual production: writes off
     components as they're used, receives the finished product, the link
     "what was made from what" is `ms_obp`.
- **Component matrix** (report) — combines several orders at once: rows
  are components, columns are orders, the intersection is how much is
  needed, the bottom row totals each component.

---

## 7. Pricing

### 7.1. Calculate — distributing extra charges

On receiving, the real unit cost is often higher than the supplier's
invoice price — shipping, customs, insurance. Calculate
(`calc_add_expenses` and neighboring functions in `calc.php`) distributes
a given extra-charge amount across all receiving lines **proportionally
to their value**, updating `sm_op` (the "before" price, used as the lot's
actual cost) while `sm_op1` keeps holding the original supplier price.
There are also currency conversion operations (`calc_from_dollar`/
`calc_to_dollar`, rate — `sprarm.kr_dol`), rounding (`calc_round`), margin
(`calc_margin`), and reset (`calc_clear`).

### 7.2. Document extra amounts (`ms_sum`)

Amounts on top of the item-lines value, attached to the whole document
(`nm_zpd`), distinguished by the `pr_sum` field:

| `pr_sum` | Meaning |
|---|---|
| 0 | Services (shipping, installation, etc.) |
| 1 | Taxes |
| 2 | Document total |

Extra-amount kinds reference table — `sprsm`. For POS, each sale receipt
keeps its own `ms_sum` lines tied to the receipt number (`nm_skz`, a value
from `sprarm.nm_chk`) — one document (warehouse+day) can include several
receipts; tax is printed/shown per receipt via the filter `kd_op='5' AND
nm_skz=?`, never recalculated across "the whole day."

### 7.3. Tax engine

Three reference tables participate in resolving the rate for a document
line:

```
Item ──kd_tg──▶ Tax Group (sprtg) ──kd_n1/n2/n3──▶┐
                                                    ├──▶ Rate (sprnl)
Document ──pr_ch──▶ Operation kind (sprchk) ──kd_n1/n2/n3──▶┘
```

**Priority:** if the document's operation kind has a tax code set for a
slot (1/2/3), it's used; if the slot is empty, the code from the line's
item tax group is used. This lets, for example, an "Export Sale"
operation fully override an item's normal VAT with a zero rate.

**Rate validity periods:** `sprnl` doesn't store one record per tax, but a
record **per period** (`dt_from…dt_to`), with `kd_nl` a logical code, not a
PK. Calculation always uses the rate that was in effect **on the
document's date**, not the current one — old documents never "move" to a
new rate retroactively; changing a rate means closing the old period and
opening a new one, old data is never deleted (audit history).

**Calculation order.** Each tax period line has three control fields:
`tp_ur` (level: 0=per line / 1=per document as a whole), `nm_prd` (apply
order relative to other taxes), `kd_baz` (base: 0=on the original amount
/ 1=on the amount with already-applied lower-order taxes — "tax on tax,"
e.g. GST+QST in Canada).

**Receiving/expenditure rule:** for receiving (`kd_op=1`) tax is entered
**manually** in `ms_sum` (as on the supplier's invoice — the system has no
business recalculating it). For expenditure/sale, tax is calculated
**automatically** (`calculate_document_taxes`/`calculate_lines_tax`) — the
operator enters nothing. Detailed worked examples — see
`docs/en/business-logic/taxes_en.md §3`.

### 7.4. Price lists and discounts

`sprdis`/`sprds` (header) + `ms_dis` (price lines by item/customer/group)
— special prices. In POS the system picks the applicable price list
itself by customer/item during a sale (`pos_preview_cart_tax`/
`pos_sell_items`). Per-customer discount-card usage statistics are
deliberately **not implemented** — considered too company-specific.

---

## 8. Reservation, serial numbers, placement

**Reservation** (`ms_res`) — an item is physically in stock but marked
"promised" to a specific customer/order (`nm_zak`). Doesn't write off the
balance, but reduces the **available** balance (shown separately from the
physical one). There's a soft/hard reservation concept (`tp_rs`) — how
strictly a reservation blocks an item from being used by other operations
(detailed soft/hard typing is deferred until expenditure scenarios are
fully implemented, recorded as an open item).

**Serial numbers** (`ms_ser`) — a unique number for a unit of stock,
attached to a lot (`nm_zpo`) on receiving, picked from what's on hand on
expenditure (`get_available_serials`/`consume_serial_numbers`); on
document rollback, serials are returned to available
(`restore_consumed_serials`).

**Placement** (`ms_loc`) — a purely informational "where it sits" field
(rack/shelf/cell, code `kd_lc` — free text, no reference-table FK). Not
automatically synchronized on expenditure — a deliberate decision (a field
for manual tracking, not part of the write-off logic).

---

## 9. Rollback

The only way to fix a processed document is to roll it back
(`rollback_document`), then edit the draft if needed and process it again.
A rollback sequentially undoes everything processing applied: returns
quantity to the lot (or deletes the lot, if it was created by this
document and is now empty), reduces the item card, returns serial numbers
to available, restores the reservations the processing consumed (log
`ms_rsl`), reverses the partner's balance (`sprps.sm_os`, including POS
"on credit" receipts), deletes the cash companion and auto-calculated
taxes, rolls back the automatic closing of order/project lines. The "last
purchase price" (`ms_ops.sm_pr`, `ms_prs`) is deliberately not reverted —
the previous value isn't stored.

A strict (single-document) rollback is **refused** when it would break
later history: a receiving or a produced item whose lot has already been
partly issued; a transfer or discount whose destination lot was already
drawn from; a correction after which more was issued than possible
without it; a receiving whose lot would end up below its reservation; a
document dated in a closed period; an automatic cash companion on its own
(roll back the source). Any line error cancels the rollback of the whole
document.

**Single line** (`rollback_single_line`) — allowed only while other
processed lines remain in the document; the last processed line is
refused ("roll back the whole document"), because the partner balance,
the cash companion, taxes and the document total are only undone by
`rollback_document`.

A bulk rollback (`mass_rollback`, admin only) — over a date range, in
reverse order of processing (`dt_dk`, `dt_ob`, `nm_zp` descending: the
latest documents first, so as not to break the integrity of lots that
later operations may have already written off from). It deliberately runs
non-strict — it reaches into a closed period and doesn't stop at a stock
shortage, relying on the order; cash companions are skipped (they go with
their source); only one bulk rollback runs at a time.

---

## 10. Events and monitoring

Two parts: a **rule** (`sprev`, what to track) and a **message** (`ms_eve`,
the fact of a rule firing). A rule checks one of two scenarios:

1. **Stock below a threshold** — comparing current stock (per warehouse
   or combined across all warehouses) to a threshold. A message opens
   when it's violated and **closes itself** once stock is sufficient
   again — with no user action, no repeated messages for the same
   unresolved problem.
2. **Whether an operation happened within a period** — checking whether
   at least one matching operation happened, by company/item/operation
   type/order.

A rule can be one-time or recurring (weekly/monthly schedule). The
main-screen panel shows **only** open "stock below threshold" messages —
order/project closures are deliberately left out of it, the full history
is in the general log (Tools → Events).

---

## 11. Control point (Control Hooks)

A pluggable document-check point before processing (`run_control_hooks`,
rules registered in `sprctl`: `kd_op` → a `ctl_*` function, flag
`pr_akt`) — today one rule is implemented (`ctl_no_sale_below_cost` —
forbids selling below cost), registered for expenditure and selling and
run by POS sales too. **It is off by default** (`pr_akt=0` in the demo
baseline): selling below cost is a normal business operation, and the
system's principle is to record rather than forbid; the rule is switched on
only for a deployment that wants it. Tools → Control shows the registered
rules read-only. A full plugin system for a specific customer's needs is
not implemented.

---

## 12. Point of Sale

A cash-register layer on top of a normal sale document (`kd_op=5`). Fast
item lookup (`pos_lookup_item`), a cart preview with tax before the sale
(`pos_preview_cart_tax`), the actual sale (`pos_sell_items` — creates/
appends to the day's document, writes `ms_opr`+`ms_sum` lines tied to a
receipt number), daily/period cash reports (`pos_daily_report`/
`pos_period_register`/`pos_daily_total`). One physical day document can
contain many receipts — split only at the receipt-number level
(`pr_1`/`nm_skz`), not at the level of separate `ms_dok` documents.
A receipt paid to an account goes into a cash companion; a receipt for a
known customer with no account becomes that customer's debt
(`sprps.sm_os`). Each line stores its payment account (`ms_opr.nm_ka`,
empty = on credit), and the day document's `sm_zd` holds the credit total
— that's how rolling back the day document returns those debts. A POS
sale takes item, warehouse and cost from the locked lot (not from the
cart), checks the closed period and a closed warehouse, and runs control
hooks. Not ported from ordinary selling: reservation release and serial
number write-off (POS has no order to tie a reservation to, and no serial
picker).

---

## 13. Security and access

- **Authentication** — username/password, the password is stored as a
  bcrypt hash, compared via `password_verify`. Login throttling
  (`login_throttle()`): 8 failures per username or 30 per IP address within
  15 minutes close login temporarily. Service accounts `api_*` can't log
  into the UI.
- **Session** — a random token, stored in the DB as its sha256 hash
  (`ms_sessions`), not "handed out on trust." It expires after 2 hours of
  inactivity (sliding window) and no later than 12 hours after login.
  Logout deletes the session on the server; a password or level change
  closes all of the user's sessions; a deleted user (`pr_dl`) loses access
  at once.
- **Check on every request** — the API accepts only `POST`; the server
  verifies the token before performing any action; without a valid session,
  nothing is performed except login itself (and a few public actions for
  the login screen).
- **Permissions are enforced server-side.** After the token: admin-only
  actions (level 9 — access rights, system settings, bulk rollback, report
  registry, Special Operations, logs, stock/BOM import), then the rules
  from the User Access window (`sprset`) and `config.json`: document types
  (`doc_types.<kd_op>` for processing/rollback/deletion), features
  (`features.*`), tools (`tools.*`) and menu sections (`menu.*`) — map
  action → right `ACTION_ACCESS`, check `access_denied()`. Universal
  reference actions accept only tables registered in `sysfl`; writing to
  `sprus`/`sprarm`/`sysprn`/`ms_*` is admin only.
- **Reports** open in a new tab by a separate short-lived pass
  (`get_report_ticket`, valid 30 minutes) instead of the session token in
  the URL.
- **Audit triple** (`pr_us`/`dt_us`/`ch_us`) exists in almost every
  transactional table — who/when/under which login made the change. A
  full audit trail and soft-delete on reference tables are deliberately
  **not implemented** — direct DB access bypasses that kind of protection
  anyway, and the effort was judged not worth it.

---

## 14. Reports — the principle

89 reports (the live registry is the `sysprn` table, verified against the
live DB on 2026-07-31; the count grows as new reports are added — for the
exact current value see `SELECT COUNT(*) FROM sysprn WHERE pr_dl IS NULL
OR pr_dl != '1'`), each rebuilt from scratch from current operations on
every call — nothing is cached as a "ready report." Categories: stock
(balances/turnover/item card/inventory count/movement), document
(registers/invoices/bills), financial (bank/revenue/balances owed/customer
turnover), order-related (turnover/component matrix), other (employees,
discounts/price lists, corrections). Report parameters (period,
warehouse, counterparty, operation) are stored in `sysprn_params` and
shown in a dialog before building — following the rule "report parameters
= the fields of the corresponding document's creation form," not invented
separately.

A report as of a past date is computed by rolling back operations after
the requested date in a temporary copy; real data is never touched (see
§4).

---

## 15. System services — a map of functions by domain

The server-side business logic is physically split into domain files (it
used to be one 6200-line file, split up for maintainability). Each file =
one "service" in the sense of an area of responsibility; each function
inside it is a specific action reachable through the API (`server.php`,
one `case` = one action).

| Domain (file) | What it affects | Key actions |
|---|---|---|
| `core.php` | Authentication, sessions, access checks, locking helpers, the general document list, stock reading, document/cash lines, document search, document number generation, partner history | `authenticate_user_db`, `login_throttle`, `get_user_by_token`, `access_denied`, `sql_for_update`/`lock_batches`, `sql_alldoc`, `get_warehouse_stock`, `add_opr_line`/`update_opr_line`/`delete_opr_line`, `auto_create_cash_operation`/`cash_companion_code`, `search_documents`, `get_company_history` |
| `documents.php` | Processing receiving/expenditure/manufacture documents — the central point where stock actually moves | `process_receiving_doc`, `process_expenditure_doc`, `process_workshop_doc`, `calculate_workshop_cost`, `contdok` (the shared processing entry point) |
| `rollback.php` | Undoing the effects of processing, one document or in bulk | `rollback_document`, `rollback_line`, `rollback_single_line`, `mass_rollback` (in `assemblies.php`), `restore_consumed_serials` |
| `correction.php` | Stock correction: setting a lot's quantity and cost to "was → became" | `process_correction_doc`, `get_stock_snapshot` |
| `pos_cash.php` | Cash/bank, retail sale, discount document, order document | `process_cash_doc`, `process_discount_doc`, `process_order_doc`, `pos_sell_items`, `pos_daily_report`/`pos_period_register` |
| `calc.php` | Receiving pricing: distributing extra charges, currency, rounding | `calc_add_expenses`, `calc_from_dollar`/`calc_to_dollar`, `calc_margin`, `calc_round` |
| `taxes.php` | Tax engine for expenditure documents | `resolve_tax_rate`, `resolve_line_tax_codes`, `calculate_lines_tax`, `calculate_document_taxes` |
| `reservations_sums.php` | Reservations, document extra amounts, per-document labor cost | `add_reservation`/`delete_reservation`, `add_sum`/`update_sum`/`delete_sum`, `add_rab`/`update_rab` (labor) |
| `assemblies.php` | BOM: product composition, breaking down orders into components, assembly cost, document goods | `expand_bom`, `calculate_assembly_cost`, `create_purchase_order_from_shortage`, `get_components`/`create_components` |
| `orders.php` | Customer orders (Orders/F3) end to end: header, lines, auto/manual close | `add_order`/`close_order`/`reopen_order`, `add_zak_line`, `fulfill_order_line`/`unfulfill_order_line` |
| `projects.php` | Projects (Projects/F4) — the manufacturing mirror of Orders | `add_project`/`close_project`, `add_prj_line`, `fulfill_project_line`/`unfulfill_project_line`, `get_project_components` |
| `locations_events.php` | Warehouse placement, event/rule log, extra-sums report builder (service functions `rassumd`/`rassumrel`/`rasprod`), service documents | `place_location`/`clear_location`, `add_event_rule`/`close_event_rule`, `obr_event`, `process_service_doc` |
| `discounts.php` | Discount reference table and resolving a discount percentage for a date | `discount_create`/`discount_update`, `discount_resolve_percent` |
| `pricelists.php` | Price lists: copying from a warehouse/another price list, bulk price edits | `pricelist_copy_from_warehouse`, `pricelist_adjust_prices` |
| `control_hooks.php` | Document control points before processing | `run_control_hooks`, `ctl_no_sale_below_cost` |
| `import.php` | Bulk import of stock/BOM from Excel/CSV | `import_stock`, `import_bom` |
| `references.php` | The universal reference-table engine (all 50+ `spr*`, registry in `sysfl` — 52 records) — the same CRUD for any reference table via `syspl`/`sys_field_ref` metadata | `get_reference_data_dynamic`, `add/update/delete_reference_record_dynamic`, `ref_table_guard` |

---

## 16. Deliberately not implemented / deferred

A list of items where a decision was made explicitly (not forgotten, but
deferred with reasons):

- **Accounting entries** (double-entry, chart of accounts) — accounting
  differs by jurisdiction, needs separate analysis per country/customer.
  The old Delphi system had a "formula → accounts" scheme
  (`SPRCH`+`Infix`+`CTH`) — considered as a future reference, not ported.
- **Full reservation typing** (soft/hard, `tp_rs`) — the DB structure
  exists, working out behavior on reservation conflicts is deferred until
  the full expenditure scenario is implemented.
- **Per-customer discount-card usage statistics** — judged too
  company-specific, not ported as a general feature.
- **Disaster-recovery-level transaction journal** (`dl_dok`/`dl_opr`) —
  the tables exist, whether a separate journal on top of normal document
  history is even needed is unresolved.
- **Extensible pluggable modules for a specific customer** — the control
  point (§11) is implemented as a single hook, no full plugin system is
  built.
- **Report as of a past date** — the mechanism is designed (rolling back
  operations into a temporary copy of stock), but not wired up fully for
  every report yet.
- **Item condition tracking / quality checks (in the context of ISO 9001
  certification).** An important clarification from practice: ISO 9001
  doesn't prescribe specific procedures — every company has its own rules
  and controls; a certifying body looks at whether they **guarantee the
  claimed quality**, and in practice mostly checks two things: (1) where
  components came from (supply traceability) and (2) how, and with what
  checks, the finished product was assembled.

  IMS2 already covers both of these **partially, with no extra work**:
  - "Where components came from" — every lot (`ms_skl`) stores the
    supplier (`kd_ps`) and receipt date (`dt_prs`); an item's full
    history is visible via its card (`ms_ops`)/partner history
    (`get_company_history`).
  - "How it was assembled" — manufacture (`kd_op=7`) writes off
    components from specific lots and links the composition to a
    specific manufacture document (`ms_obp`) — so for a finished unit
    you can see exactly which lots from which suppliers it was built
    from, and when.

  There's really only one gap: **no record of a quality
  check/inspection** (passed/failed, who checked, against what
  criterion) tied to a receipt or manufacture. This is a narrow,
  targeted addition (a new "inspection" entity + a link to a receiving/
  manufacture line), not a full QMS (document control/CAPA/audits/staff
  training — the kind of thing separate products like SAP QM, ETQ, Qualio
  provide, and genuinely outside the scope of a warehouse system).
  Precedent: one company already tried to bring "ISO 9000" into the
  system and the project didn't pan out — possibly because
  "traceability + inspections" (feasible and almost already there) and
  "company procedure document management" (not IMS2's job, handled
  separately) were never clearly separated.

  **A partial groundwork already exists in the schema, but was left
  half-finished** (found via [[unused_db_fields]]): `sprps.pr_iso` — an
  "ISO" flag on a partner/supplier, unused anywhere in the code and
  unfilled in the data. A separate, complete but never-wired-up reference
  table also exists — **`sprgs`** ("standard/certificate": `kd_gs`,
  `im_gs`/`im_gs2` — RU/EN name, `pr_gs` — flag) — the foreign key
  `kd_gs` pointing to it **already exists** in `sprim` (item), `ms_ops`
  (card), and `ms_izd` (product composition), meaning it was intended to
  link an item/component to a standard/certificate, but the link was
  never carried through to the UI and business logic. This changes the
  effort estimate for a future request — not "design from scratch" but
  "finish what's already laid out in the schema": wire up `sprgs` as an
  ordinary reference table (the same universal engine as the other 39+),
  add a quality-check entity alongside it.

  Conclusion: no need to build this preemptively; if the request comes
  up again, propose a "quality inspection" entity + revive
  `sprgs`/`kd_gs`/`pr_iso` on top of the traceability that's already
  there, rather than starting from zero.

### On schema stability

The database is considered mature enough — at most one or two new fields
are expected in the foreseeable future (not a systemic rework, just
targeted additions). This directly affects the conclusion on migrating to
readable field names (see the separate analysis, not included in this
document): there's no point in that migration precisely because the
schema barely changes — the rare targeted addition is cheaper to document
in `docs/en/database/db_fields.md` than to pay for renaming the entire
existing schema and all the code tied to it. If a systemic addition on
the scale of the ISO 9000 item above ever happens, it would add new
fields/tables on top of the existing ones (no need to rename the old
ones), and its object model would need its own section here, when/if it
happens.

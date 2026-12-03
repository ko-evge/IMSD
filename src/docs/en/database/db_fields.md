# IMS2 DB Field Dictionary

Field and table names are inherited from the original Delphi system (MS) and
follow a strict prefix system. **Once you understand the prefixes, you can
read any field** — even ones not described in this file.

Purpose: let an outside developer (and Claude Code) read the SQL in
`database.php` without needing the original `FmDok*.pas`.

---

## 1. The prefix system — the essentials

Field name = `prefix` + `_` + `root`. The prefix defines the *role type*, the
root the *entity*.

| Prefix | Meaning | Type | Examples |
|---|---|---|---|
| `nm_` | **record number** — internal PK/FK (auto-increment), never shown to the user | int | `nm_zp` (row PK), `nm_zpd` (FK to document), `nm_zpo` (FK to item card) |
| `kd_` | **code** — foreign key into a reference table (spr*) | int/varchar | `kd_im` (item), `kd_ps` (partner), `kd_op` (operation type) |
| `dt_` | **date** | date | `dt_dk` (document date), `dt_prs` (date received into stock) |
| `sm_` | **amount** (money) | decimal | `sm_op` (price before), `sm_op1` (price after), `sm_pr` (received total) |
| `kol_` / `kl_` | **quantity** | decimal | `kol_op` (line qty), `kol_tk` (stock qty), `kol_rzm` (reserved) |
| `pr_` | **flag** (0/1 or char) | int/char | `pr_dl` (deleted=1), `pr_aa` (has serials), `pr_zp` (filled) |
| `st_` | **status** | char | `st_dk` (1=draft, 0=processed) |
| `ed_` | **unit** of measure | varchar | `ed_iz` (pcs/kg/m) |
| `ou_` | **"out"** — source on transfer | int | `ou_sk` (source warehouse), `ou_ps` (source partner) |
| `bs_` | **base** quantity | decimal | `bs_iz` (base qty per unit) |
| `br_` | **barcode** | varchar | `br_kod` |
| `ch_` | **changed by** (audit) | varchar | `ch_us` (login of editor) |
| `tp_` | **type** | int | `tp_ops`, `tp_opr` |

### Suffixes

| Suffix | Meaning | Example |
|---|---|---|
| `_dl` | **in dollars** (multi-currency copy of an amount). The base amount without the suffix is local currency | `sm_opdl` = `sm_op` in $, `sm_tkdl` = `sm_tk` in $ |
| `_us` | **audit field** for a change | `dt_us` (when), `pr_us` (who, id), `ch_us` (who, login) |
| `1` | **"after"** in a before/after pair | `sm_op` (before) → `sm_op1` (after); `kol_op` → `kol_op1` |

### The audit triple (present in almost every table)

`pr_us` (user id) · `dt_us` (change date) · `ch_us` (login). Filled in when a
document is processed/edited. The `_us` prefix means "user stamp".

---

## 2. Transactional tables (ms_*)

`ms_` = "movement/master" — operational data (documents, operations, stock).
Unlike `spr*` (reference tables), these tables are populated by user work.

### ms_dok — document headers

One document = one row. The type is set by `kd_op`.

| Field | Meaning |
|---|---|
| `nm_zp` | document **PK** (lines reference it via `nm_zpd`) |
| `kd_op` | operation type (see §3) — drives all processing logic |
| `kd_dk` | document number (user-visible, varchar) |
| `dt_dk` | document date |
| `st_dk` | status: `1`=draft (editable), `0`=processed (rollback only) |
| `pr_dl` | soft-delete flag: `1`=deleted |
| `kd_ps` | partner (supplier/customer) → `sprps` |
| `nm_sk` | warehouse → `sprsk` |
| `ou_sk` | source warehouse on a transfer (kd_op=2) |
| `nm_zak` | order number this document is linked to |
| `pr_ch` | operation kind (name from `sprch`) — refines `kd_op` |
| `kd_dg` | contract → `sprdg` |
| `nm_ka` | bank account → `sprka` (for kd_op=3) |
| `text` | comment (the only free-text field) |
| `color` | row color tag in the list |
| `sm1..sm4` | extra document amounts (charges/taxes/total, see [ms_sum]) |
| `dt_ob` | processing date |

> **Document number is unique per (`kd_op`, `kd_dk`, `dt_dk`)** — the unique
> index `ms_dok_num_uq` (migration `add_document_number_uniqueness`). Deleted
> documents (`pr_dl='1'`) count too: their number can't be reused for the same
> type and date. Automatic cash companions get their own code `G-xxxxxxxx`
> (derived from the source document's `kd_op`, number and date).

### ms_opr — document lines (operations)

One document line = one record. The heart of the system: every record
describes *the movement of a single line item* — what, from where, to where,
at what price before and after.

| Field | Meaning |
|---|---|
| `nm_zp` | line **PK** |
| `nm_zpd` | **FK to the document** (`ms_dok.nm_zp`) |
| `kd_op` | operation type (duplicated from the header for direct queries) |
| `st_dk` | line status (1/0) |
| `kd_im` | **item** → `sprim` |
| `kol_op` | **quantity** |
| `ed_iz` | unit of measure |
| `sm_op` | **first price of the pair** — meaning depends on `kd_op`, see the table below |
| `sm_op1` | **second price of the pair** — meaning depends on `kd_op`, see the table below |
| `sm_opdl` / `sm_op1dl` | the same prices in dollars |
| `nm_ka` | on POS sale lines — the receipt's payment account (empty = "on credit": for such lines a rollback returns the debt `sprps.sm_os`); on cash-companion lines — the companion's account |
| `pr_op` | direction: `+` receiving, `-` expenditure |
| `nm_zpo` | FK to the item card `ms_ops` (running totals) |
| `nm_zps` | FK to the source stock lot `ms_skl` (for expenditure — which lot it's drawn from) |
| `nm_zpr` | FK to a reservation `ms_res` |
| `nm_par` | lot number |
| `nm_zak` | link to an order |
| `kd_st` | item part #/code |
| `nm_ser` | serial number |
| `pr_aa` | flag: line has serial numbers |
| `pr_rzm` / `pr_rzs` | reservation flags (soft/hard) |
| `mark` | user-set line marker |
| `textp` | line note |

> **`ms_opr` methodology** (critical for processing): every operation answers
> "what / from where / to where / price before→after / quantity". The
> `sm_op`/`sm_op1` fields form a pair, but their meaning DEPENDS ON THE
> DOCUMENT TYPE — it isn't "before/after" everywhere. The table below is the
> only place where this is written down in one piece; the `process_*_doc()`
> code (`database/documents.php`, `database/pos_cash.php`) matches it.

#### Meaning of `sm_op` and `sm_op1` per document type

In goods documents the prices are **per unit**, not the line amount (amount =
`kol_op × price`); in cash documents (`kd_op=3`) `sm_op`/`sm_op1` are payment
amounts. This rule used to be broken in the receiving dialog (audit
2026-10-03, I-05, fixed): writing the line amount into a unit-price field
gave the lot a cost `kol_op` times too high.

| `kd_op` | Document | `sm_op` | `sm_op1` | Document total `ms_dok.sm_zd` |
|---|---|---|---|---|
| 1 | Receiving | **Cost** — landed cost per unit: before Calculate equal to `sm_op1`, after it includes the share of extra expenses; becomes `ms_skl.sm_tk` of the new lot | **Price** — the supplier's invoice price per unit; goes to the supplier price catalog `ms_prs.sm_sp` and to `ms_ops.sm_pr` | Σ `kol_op × sm_op1` (+ extra sums `ms_sum`, `pr_sum=2`) |
| 2, 5 | Expenditure / Selling | **sale price** | **lot cost** — must match `ms_skl.sm_tk` (otherwise "cost price mismatch"); on the mirror "+" line of a transfer `sm_op1 = sm_op` | Σ `kol_op × sm_op`; for the daily POS document (`kd_op=5` with no partner in the header) — only the sum of the "on credit" lines (that's how a rollback knows a debt was created) |
| 3 | Money (cash/bank) | money **out** (debit) | money **in** (credit) | partner balance `sprps.sm_os += sm_op − sm_op1` (per line with `kd_ps`) |
| 7 ("−", component) | Manufacture | the price at which the line enters the document total | cost of the component lot (== `ms_skl.sm_tk`); Calculate uses it for the product cost | Σ by the sign of `pr_op`: `kol_op × sm_op` |
| 7 ("+", product) | Manufacture | **unit cost of the product** (Calculate writes the same value as into `sm_op1`) | **unit cost of the product** — becomes `ms_skl.sm_tk` of the new lot; Calculate derives it from the components and common expenses (`ms_sum`, `pr_sum=0`) | — |
| 7, `pr_ch=70` | Correction | state **before** (with `kol_op`) | state **after** (with `kol_op1`) | — |
| 9 | Discount / revaluation | **new** price | **old** price — must match the lot's `ms_skl.sm_tk`; the lot is taken WHOLE | — |

Where this comes from: `contdok()` (per-type checks, `database/documents.php`),
`process_receiving_doc` step 4 (lot cost `sm_tk` from `sm_op`, catalog price
and total from `sm_op1`), `calc.php` (Calculate: extra expenses go into Cost
`sm_op`, optionally also into Price `sm_op1`), `process_expenditure_doc` 4b
(check of `sm_op1` against `sm_tk`) and total, `process_workshop_doc`,
`process_cash_doc` and `process_discount_doc` (`database/pos_cash.php`),
`auto_create_cash_operation` (`database/core.php`). The `contdok` error texts
for receiving call `sm_op` "PURCHASE PRICE" and `sm_op1` "SALE PRICE" — these
are historical labels; per the code they are Cost and the supplier's Price
(see row 1).

### ms_ops — item card (running totals)

Aggregates per item: total received/issued so far. Created on the item's
first receipt, updated by every operation (`kl_pr` += quantity). `ms_opr`
lines reference this via `nm_zpo`.

| Field | Meaning |
|---|---|
| `nm_zp` | card PK |
| `kd_im` | item |
| `kl_pr` | accumulated received quantity |
| `sm_pr` / `sm_prdl` | accumulated amount (local / $) |
| `kd_ps` | last partner |

### ms_skl — stock lots (on-hand)

**Every receipt is a separate lot** (row). An item's on-hand quantity is the
sum of `kol_tk` across open lots. Expenditure draws from a specific lot.
This is the implementation of lot-based (batch) accounting from the concept.

| Field | Meaning |
|---|---|
| `nm_zp` | lot PK |
| `nm_zpo` | FK to the item card `ms_ops` |
| `nm_zps` | FK to the receiving line `ms_opr` that created the lot |
| `nm_sk` | warehouse |
| `kd_im` | item |
| `kol_tk` | **quantity in the lot** (current on-hand) |
| `kol_ms` | quantity in the current document (working value, while picking) |
| `kol_rzm` | reserved (soft) |
| `kol_rzs` | reserved (hard) |
| `sm_tk` / `sm_tkdl` | lot price (local / $) |
| `dt_prs` | **date received into stock** (used to filter "arrived before the document date") |
| `kd_ps` | lot's supplier |
| `nm_par` | lot number |
| `pr_zp` | flag: lot is populated (1) / placeholder (0) |
| `kd_lc` | storage cell code (rack/shelf) — free text, no reference-table FK (verified: `sprloc` does not exist in the schema; managed via Tools → Location, `ms_loc`) |
| `pr_aa` | has serial numbers |

### Other ms_* tables (brief)

| Table | Purpose |
|---|---|
| `ms_zak` | orders (customer/supplier) |
| `ms_res` | reservations (`nm_zak`, `kd_im`, `kl_rs`) |
| `ms_ser` | serial numbers |
| `ms_sum` | extra document amounts: `pr_sum`=0 services, 1 taxes, 2 total ([ms_sum]) |
| `ms_izd` | product composition (BOM lines) |
| `ms_skz` | order components (BOM breakdown in a Purchase Order) |
| `ms_loc` | warehouse placement |
| `ms_eve` | event log (audit log) |
| `ms_opz`/`ms_ntz`/`ms_lab` | for orders: quotes / notes / labor |
| `dl_dok`/`dl_opr` | transaction journal (disaster recovery) |
| `ms_rsl` | reservation release log: which processed line consumed which reservation (`nm_zpl` → `nm_zpr`, `kl_rs`); a line rollback recreates exactly that reservation |
| `ms_sessions` | login sessions (sha256 of the token, `user_id`, `created_at`, `expires_at`) |
| `ms_login_attempts` | failed logins for throttling (created on first use) |
| `ms_schema_migrations` | which migrations from `scripts/migrations/run_all.php` were applied |

---

## 3. Operation codes (kd_op / tp_opr)

`kd_op` in `ms_dok` — a single digit that determines the direction and
processing logic. Handled in `server.php` (`insert_dok` switch) and
`database.php` (`process_*_doc`).

| kd_op | Direction | Meaning | Dialog | Processing |
|---|---|---|---|---|
| `1` | receiving (+) | Receiving — goods arrive into stock | `DokPriDialog` | `process_receiving_doc` |
| `2` | expenditure (−) | Expenditure / Transfer — warehouse-to-warehouse move | `DokRasDialog` | `process_expenditure_doc` |
| `3` | money | Bank / Cash — money movement | `DokKasDialog` | `process_kas_dok` |
| `4` | order | Order — intent only (does not move stock) | `DokChDialog` | `process_ord_dok` |
| `5` | expenditure (−) | Selling — sale to a customer | `DokRasDialog` | `process_expenditure_doc` |
| `7` | receiving+expenditure | Manufacture — production (minus components, plus product) | — | `process_workshop_doc` |
| `9` | — | Discount — discount/revaluation | `DokRasDialog` | `process_dis_dok` |

> `DokRasDialog` serves kd_op 2/5/9 through the `CONFIGS` map at the top of
> the file.

---

## 4. Main reference tables (spr*)

`spr` = "reference book" (справочник). Master data referenced by documents
through `kd_*`. Deletion is soft (`pr_dl=1`), so as not to break references.

| Table | Reference | Key field |
|---|---|---|
| `sprim` | **Items** | `kd_im` |
| `sprps` | **Partners** (suppliers/customers) | `kd_ps` |
| `sprsk` | **Warehouses** | `nm_sk` |
| `sprch` | **Operations** (document kinds) | `pr_ch` |
| `sprka` | **Bank accounts** | `nm_ka` |
| `spriz` | **Products** (BOM header) | `kd_im` |
| `sprdg` | **Contracts** | `kd_dg` |
| `sprdis` | **Discounts/price lists** | `kd_dis` |
| `sprmu` | **Units of measure** | `ed_iz` |
| `sprus` | **Users** | `pr_us` |
| `sprtg` | Tax groups (`kd_n1/2/3` → `sprnl.kd_nl`) | `kd_tg` |
| `sprnl` | **Tax rates, with effective periods** (2026-07-17) | `kd_nl` (not a PK!) |
| `sprst` | Item states/categories | `kd_st` |
| `sprarm` | Global parameters (exchange rate `kr_dol`, etc.) — 1 row | — |

### sprnl — tax rate periods

One row = one tax **for one effective period**, not one record for the tax's
whole lifetime. `kd_nl` is no longer unique — `sprtg`/`sprchk` reference it
(`kd_n1/2/3`), and the calculation engine picks the current row by the
document date: `WHERE kd_nl=? AND dt_from<=dt_dk AND (dt_to IS NULL OR
dt_to>=dt_dk)`. Changing a rate means closing the old row (`dt_to`) and
inserting a new one — **never delete** old periods (they're the audit
history).

| Field | Meaning |
|---|---|
| `nm_nl` | period-row PK (auto-increment) |
| `kd_nl` | logical tax code (not unique — groups periods together) |
| `dt_from` / `dt_to` | rate's effective period; `dt_to IS NULL` = current period |
| `pr_nl` | rate, % (`decimal(8,3)` — fractional rates like 9.975%) |
| `tp_ur` | calc level: `0`=per line (`ms_opr`), `1`=for the whole document |
| `nm_prd` | apply order relative to other taxes on the same line/document |
| `kd_baz` | base: `0`=on the original amount, `1`=on (amount + taxes with a lower `nm_prd`) — tax-on-tax |
| `kd_sm` | account (for future bookkeeping) |
| `pr_pr` | flag (purpose to be clarified) |

Receiving (`kd_op=1`) — tax is entered manually in `ms_sum`, the engine
doesn't calculate it. Expenditure — the engine calculates it automatically
via `sprtg`/`sprchk` → `sprnl`.

### POS receipt number (ms_opr.pr_1, ms_opr.pr_2, sprarm.nm_chk, ms_sum.nm_skz)

One document (`ms_dok`, warehouse+day) can include **several receipts**
(several F1 Sell presses). To tell them apart from each other and from other
operations:

- **`sprarm.nm_chk`** — a running monotonic receipt counter (last issued
  number). Read with `FOR UPDATE` and incremented at the start of
  `pos_sell_items()` — guaranteed unique, unlike the earlier `time()`-based
  approach (one-second resolution, two receipts in the same second would get
  the same id).
- **`ms_opr.pr_1`** — receipt number (the value from `sprarm.nm_chk`) on
  every sale line. **Not unique across the whole `ms_opr` table** by itself
  — must be filtered together with `kd_op='5'`.
- **`ms_opr.pr_2`** — unix timestamp of the sale moment, for display only
  (`date('H:i:s', pr_2)`), not for identification/grouping.
- **`ms_sum.nm_skz`** (previously unused) — the same receipt number (`pr_1`)
  on tax lines with `pr_sum=1`. **Not unique across the whole `ms_sum` table**
  — it already has old receiving/manufacture rows with coincidentally
  matching small numbers in this field; any query must filter `kd_op='5'`
  together with `nm_skz=?`, or it can pick up someone else's tax with the
  same number.

One document can include several receipts — without this link, tax in
`ms_sum` would be merged across the whole day with no way to tell how much
belongs to a given receipt. `pos_sell_items()` writes separate `ms_sum` rows
per receipt (it doesn't recalculate the whole document); the sales register
and receipt printing read these rows as fact (`SUM(sm_op) WHERE kd_op='5'
AND nm_skz=?`), they don't recompute. Recalculation
(`calculate_lines_tax`) is only used for the cart preview before a sale and
the "how was this tax computed" explain report.

`sprlg` — the **market** reference table (`lg`). Note: `lg` means market
(US/China), **not language**. Two naming sets for different markets; not
translated. See [lg-market].

---

## 5. Common root abbreviations

| Root | Meaning |
|---|---|
| `zp` | record/entry (zapis) |
| `dk` | document |
| `op` / `opr` | operation |
| `ops` | operation-warehouse (card) |
| `skl` / `sk` | warehouse |
| `im` | item (izdelie/item) |
| `ps` | partner (postavshik = supplier) |
| `ch` | operation kind |
| `ka` | cash/account |
| `zak` | order |
| `res` / `rz` | reservation |
| `ser` | serial number |
| `par` | lot (partiya) |
| `dl` | deletion / dollar (by context: prefix pr_dl=deletion, suffix _dl=dollar) |
| `us` | user (audit) |
| `lc` / `loc` | location (placement) |

---

*Related notes (internal memory): operation_data_model, ms_sum_business_logic,
calculate_business_logic, lg_market_parameter, unused_db_fields.*

# Questions a buyer should ask — and the answers

This page collects the questions a careful buyer (or their IT person) asks
before trusting a stock system with real money, with straight answers and
pointers to where the details live. It includes what IMS does *not* do.

## What kind of system is it

IMS is a **stock and trade operations system**: it tracks every unit of goods
by lot, with exact cost, from receipt to sale. It is **not an accounting
system**: it does not keep a general ledger or produce statutory financial
statements. Taxes are tracked per document and reported, and data can be
exported for the accountant.

It is also **not a strict gatekeeper**. IMS registers what happened and
shows problems (a shortage, a threshold, a closed period) rather than
forbidding work. A warehouse that sometimes records things after the fact
can still work; the system keeps the trail instead of saying "no".

Documents may be entered in any order, not only in date order: you can
process today's document first and add a forgotten one from last week later.
The system steps in only to stop something that would create a contradiction
further down the chain — for example selling an item on the 5th when,
according to the documents, it arrived on the 10th.

## What the system forbids and what it only reports

| Situation | What IMS does |
|---|---|
| Selling or writing off more than a lot holds | **Refuses** (it cannot take goods that are not there) |
| Date or number that breaks the chain of lots, or falls in a closed period | **Refuses** |
| Document with a zero price | **Refuses** to process |
| Negative quantity in a line | **Refuses** |
| Rolling back a document that later documents depend on | **Refuses** until those are rolled back |
| Two documents with the same number, type and day | **Refuses** |
| Shortage of components in production | **Allows**, records the shortage |
| Selling below cost | **Allows** by default; the "No sale below cost" control can forbid it |
| Documents entered out of date order | **Allows**, as long as the chain of lots stays consistent |
| Stock below a threshold | **Allows**, shows a message |

The rule of thumb: IMS forbids what would make the data contradict itself, and
only reports everything that is a business decision.

## Data safety and crashes

**What if the server stops in the middle of processing a document?**
Processing a document is one database transaction: either the whole document
(stock, cash, links) is applied, or none of it. A power cut or a crash leaves
the previous consistent state, never half a document.

**What if two people work with the same goods at once?**
Processing and rollback lock the document header and the affected lots for
the duration of the operation. The second operator waits for the first and
then sees the resulting balance, so "is there enough goods" and "write off"
cannot be separated by another user's operation. Creating documents and
reading reports lock nothing.

**Can a processed document be changed afterwards?**
Not silently. A document is corrected by an explicit, logged action:
rolling back a line or the whole document, or — for a typo in number or date —
the administrator's Special Operations, which refuses a change that would
break the chronology of lots or fall into a closed period.

**Where is the history?**
Every action and error is written to the logs (Tools → Log Viewer); the cost
of each lot and its movement chain are kept in the data and can be reported.

## Backup and restore

Details and the restore procedure: [Backup and restore](backup_restore_en.md).

The data of the server edition lives in an ordinary **MySQL database**; the
desktop edition keeps it in one **SQLite** file (`data/ims.sqlite`). Backing
up the server edition is a normal
database dump (`mysqldump`) or a snapshot of the server by the hosting
provider, and restoring is loading that dump. IMS has no private data format
that only IMS can read. Make the backup the responsibility of whoever runs
the server, schedule it, and test a restore before go-live. A copy of the
program files alone is not a backup of the data.

## Scale and performance

IMS is built for **one organization** with a handful to a few dozen
concurrent operators, not for thousands of users. A load test on a year of
activity (5074 documents, 35197 stock operations) and a concurrency test on a
2-core, 4 GB server are described in
[Hardware requirements](hardware_requirements_en.md) and
[Performance](performance_en.md), including what was measured and what is
only a reasoned estimate.

## Cost and stock logic

**How is cost calculated — FIFO, average?** Neither: by **lots**. Each
receipt is its own lot with its own cost (supplier price plus spread extra
costs such as delivery and duties); each write-off takes a specific lot, so
the cost of every sale is exact. When one lot is not enough, the write-off is
split across lots. See [Concept](concept_en.md) and
[Receiving](receiving_en.md).

**Returns:** customer returns use the receiving document, returns to a
supplier go through the expenditure side; both work with lots.

**Stocktake and corrections:** a stock correction is a direct "was / became"
document with its own record.

**Negative stock:** a line quantity cannot be negative, see
[Documents](documents_en.md).

## Access and security

Every request is authenticated by a session token; actions are checked
against per-user rights (by action and by document type); administrator-only
actions are separate. Sessions end after 2 hours of inactivity (12 hours at
most). Repeated failed logins are throttled. Reports open through one-time
tickets, not through the session token. Use HTTPS on any server reachable
from outside; see [Hardware requirements](hardware_requirements_en.md).

## Integration

An external HTTP API (JSON, API key) lets a website or other system add
customers, create and cancel orders and sales, and read their status.
The full API reference is provided on request. Reference lists, opening stock and bills of materials import from Excel/CSV.
Reports can be printed or saved as PDF from the browser. Print forms are
HTML templates of the PForm2 engine and can be edited without touching the
program.

## Independence from the developer

- **Not tied to one database.** The queries are written in classic, portable
  SQL on purpose, so that the system is not bound to MySQL. This is not only
  a promise: the same code already runs on two engines (MySQL on the server,
  SQLite on the desktop), and the older system that IMS descends from ran on
  MSSQL. Another SQL database is therefore a porting job, not a rewrite; we
  have not tested or released IMS on other engines, so ask us before relying
  on one.
- Data is in a standard database (MySQL on the server, SQLite on the desktop); you can read and export it with ordinary tools,
  and the table and field meanings are documented in
  [the database dictionary](../database/db_fields.md).
- The program is plain PHP and JavaScript with **no build step and no
  external runtime dependencies**: the code you run is the code you can read.
- The source code and the licence terms (`LICENSE`) are public:
  <https://github.com/ko-evge/IMSD>. The UIKit component
  library and the PForm2 report engine are MIT-licensed.

## Support and development

- **Who we are.** A private developer based in Canada (Toronto), not a
  company. The system was written with handover in mind: the code is open,
  the data is yours, the database is not tied to one vendor, so it can be
  passed to another developer or your own IT person at any time.
- **Versions.** There is no fixed release calendar. A new version is
  provided on request; see [Updating and rolling back](update_rollback_en.md).
- **Reporting a problem.** Report it to us directly: use the "Email us" button at the top of the
  site. We answer as fast as we
  can; there is no published service-level agreement.
- **Roadmap.** There is no published roadmap. Software development is
  changing very fast because of AI, and we prefer not to promise what we may
  not be able to keep. What we can promise is the design: plain PHP and SQL
  without a build step, an open database schema, and your data in your own
  hands, so the system keeps working and stays maintainable whatever we
  release next.
- **Price.** The desktop edition is free; download it from
  <https://github.com/ko-evge/IMSD> (Code → Download ZIP, then see `RUN_ME.md`). The price of a cloud edition is not
  fixed: it depends entirely on what you want. Whether it runs in your cloud
  or ours, whether the AI helper is connected, whether you need custom
  development, installation and setup, adapted forms and reports, training
  or support. There is no public price list; tell us what you need and we
  will name a concrete figure. The licence itself puts no limit on users or
  installations.
- **Users and installations.** The licence (PolyForm Shield) puts no limit
  on the number of users or installations. Its only restriction is that you
  may not use the software to build a product that competes with ours.
- **Your data.** It is in your own database and is handed over to you on first
  request.

## Known limits

Said openly, so you do not have to find them yourself:

- No general ledger and no statutory accounting reports (see above).
- Designed for one organization; not a multi-tenant service. Larger
  companies use it for one legal entity, with many dealers or points inside it.
- Per-client tax rules are not implemented yet.
- Some document types are only partly implemented (service documents, part
  of the order dialog).
- Server-side PDF export (without the browser) is set up for you on request;
  printing and saving to PDF from the browser works out of the box.
- Cloud edition: the backup of the hosted database is arranged together with
  the hosting (ours or yours); ask us which scheme applies to you.

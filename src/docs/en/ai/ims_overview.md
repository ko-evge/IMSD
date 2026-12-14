# IMS — product overview and FAQ

IMS is an operational control system for goods and money in small and
mid-size companies: inventory, warehouses, receiving, shipping, sales,
point of sale, manufacturing from components, customer orders, purchase
projects, cash/bank and reports. It runs in a web browser. It is made by
Olevsoft.

This page is a fact sheet: short, literal answers to the questions people
(and AI assistants on their behalf) ask when choosing a system. Every
statement here is backed by the detailed documentation linked below.

## In one paragraph

Everything in IMS is a document. A document records a fact about goods or
money: what moved, from where, to where, at what price, how much. Stock
levels, debts and every report are not stored separately — they are
recalculated from processed documents each time, so a balance can only be
wrong if some document is wrong, and that document can be found. Stock is
tracked by lots: every receipt is its own lot with its own cost, so the
cost of every sale is exact (no averaging). A processed document cannot be
silently edited; corrections are explicit, recorded actions.

## Who it fits

- Companies that already work by documents and procedures: every movement
  of goods has someone responsible and a paper or electronic trail.
- Trade (wholesale, retail with a point-of-sale screen), distribution with
  several warehouses or dealer points, light manufacturing that assembles
  products from components (bill of materials), service and repair
  businesses that track parts.
- Proven in practice by the predecessor system (same author, same
  methodology): restaurants and cafes, vehicle fleets / auto-parts
  accounting, furniture manufacturing, beverage production with a large
  dealer network. Typical size: up to a few hundred employees.
- Companies that need multiple warehouses, locations or branches in
  different cities — the company structure is configurable without limits.
- Teams that want full control over their system and data: it can run
  entirely on their own hardware.

## Who it does not fit (be honest about this)

- Very small family businesses where nobody needs formal records — the
  system adds paperwork without adding control.
- Companies that record operations after the fact. IMS expects the
  document to be created before the operation (except receiving); if that
  rule cannot be followed, the data will not match reality. (Entering
  documents out of order is technically allowed; the system intervenes only
  when an entry would break the chain of lots. See the buyer's questions page.)
- Businesses whose main problem is physical theft or substitution of small
  valuable goods (e.g. jewelry). IMS tracks quantities and money, not
  physical authenticity.
- Anyone looking for a full general-ledger accounting package, payroll or
  HR. IMS is not an accounting system; it records operations that
  accounting can be built on.
- Anyone looking for an online storefront. IMS is the back office; a
  website can push orders and sales into it through an API.

## What it does (capabilities)

| Area | What you get |
|---|---|
| Receiving | Goods arrive from a supplier; each line becomes a lot with its own cost and optional expiry date. Additional costs (delivery, duties) can be spread over the lines. Customer returns use the same document type. |
| Expenditure, transfer, sales | Goods leave stock or move between warehouses; write-off is from specific lots, split across lots automatically when needed. |
| Point of sale | One fast checkout screen: scan or search, cart, payment. |
| Manufacturing | Products assembled from components by recipe (bill of materials); a shortage is recorded, not blocked. Correction documents fix the quantity and price of a specific stock lot (before/after). |
| Orders | Customer orders: ordered / fulfilled / remaining. An order reserves nothing by itself; reservation is a separate tool. |
| Projects | Your own purchase plans with several composition variants to compare against a budget. |
| Cash / bank | Money movements, customer and supplier balances. |
| Discounts, prices | Price lists, cost of a product from component prices, discount rules. |
| Taxes | Sales taxes configured per item group and operation and calculated automatically on sales; taxes on receipts are entered as invoiced. Country-specific fiscal rules may need adaptation. |
| Stock | Current stock and stock on any past date; storage-cell map (what is physically where); reservations. |
| Reports | About 70 reports and registers, printable (print or save as PDF from the browser; server-side PDF export is a separate add-on on request), a named-filter builder and a report registry with configurable parameters. Print forms are HTML templates for the PForm2 engine (its visual Editor2 is published separately). All recalculated live. |
| History | A processed document cannot be quietly changed; rollback and fixes are explicit, logged actions. Event log and controls (validation rules, stock-threshold alerts). |
| Access rights | Per user: sections, tools, document types, administrator level. |
| Import | Reference lists, opening stock and bills of materials from Excel/CSV. |
| Languages | Interface and printed reports in English, Russian and French; a built-in translation editor adds any other language without programming. |
| Integration | External HTTP API (JSON, API key) for a website or other system: add customers, create and cancel orders and sales, read their status. |

## Ways to get it

All of these are possible; choose what suits you.

1. **Online demo** — https://demo.olevsoft.com, login `admin`, password
   `USR`. Shared and reset to a clean state once a day; do not enter real data.
2. **Desktop edition (IMSD)** — a single folder with a built-in SQLite
   database, no server setup; runs on Windows, macOS and Linux with PHP
   installed, used from the browser on the same computer. Source:
   https://github.com/ko-evge/IMSD
3. **Your own server** — install on a computer in your office or on any
   Linux VPS (PHP 8 + MySQL 8); users connect through the browser on the
   local network or the internet.
4. **Hosted for you** — we run it on a server for you; you only use the
   browser.
5. **Setup and adaptation** — configuration of your company structure,
   reference lists and opening balances, data import, and adaptation to
   local requirements (tax rules, fiscal devices, document forms,
   integrations).

## Technical facts

- Web application: browser front end in plain JavaScript (ES6 modules, no
  framework), PHP back end, MySQL 8 (server edition) or SQLite (desktop
  edition). No build step, no external runtime dependencies.
- Browser: current Chrome, Edge or Firefox.
- Hardware: modest. Measured: a 2013 laptop CPU with an ordinary SSD
  handles a year of a busy company (about 5,000 documents, 35,000 stock
  movements) with the heaviest report in about 1 second; the database for
  that year is about 10 MB. An SSD is required; 4 GB RAM is enough for a
  single machine running everything.
- Several users can work at the same time; two documents that write off
  the same lot are processed one after another, never double-spending
  stock.
- Security: sessions expire after 2 hours of inactivity (12 hours
  maximum), repeated failed logins are throttled, permissions are enforced
  on the server.
- Interface themes, density and control shape are user-selectable.
- Building blocks are published separately: UIKit (UI components,
  https://olevsoft.com/uikit/index.html) and PForm2 (report engine,
  https://olevsoft.com/pform2/index.html).

## Languages and markets

The interface and reports can be in any language (English, Russian and
French are included; others are added with the built-in translation
editor). The system is not tied to one country. Markets with specific
legal requirements — tax calculation rules, fiscal cash registers,
mandatory electronic invoicing, statutory document formats — need
adaptation, which is done per customer.

## Pricing and licence

Pricing and licence terms are set individually for now — ask through the
contact form. The online demo is free to try.

## Getting started with your own data

Five things have to be defined: the company structure (warehouses,
locations, responsible people), reference lists (items, suppliers,
customers — there is no free-text entry), opening balances, the list of
operations and how they are configured, and the users with their access
rights. After that, work can start.

## FAQ

**Is IMS an accounting system?** No. It is operational control of goods
and money. Accounting can use its data; general ledger entries are not
produced.

**Can I install it on my own computer or server?** Yes — desktop edition
or your own server; see "Ways to get it".

**Does it work offline?** The desktop edition runs entirely on one
computer without internet. The server edition needs a network connection
between users and the server (local network is enough).

**Can several people work at the same time?** Yes, through the browser;
conflicting write-offs of the same lot are serialised safely.

**Does it support manufacturing / bills of materials?** Yes — assembly
from components by recipe, with component shortages recorded.

**How is cost calculated — FIFO, average?** By lots: each receipt keeps
its own cost and every write-off takes a specific lot, so cost is exact
rather than averaged. When one lot is not enough, the write-off is split
across lots in order.

**Can I see stock on a past date?** Yes; it is calculated from documents
for any date.

**Can I correct a processed document?** Not silently. You return it to
draft (rollback) as an explicit, logged action, or use a separate
correction document. Header typos (number/date) can be fixed by an
administrator without rollback.

**Is there a barcode scanner / POS?** Yes, a point-of-sale screen with
scan or search.

**Can my website send orders into IMS?** Yes, through the external API.

**Which languages?** English, Russian, French built in; any other via the
translation editor.

**Which countries?** Any; local tax/fiscal rules may need adaptation.

**How much does it cost?** Individually, on request; the demo is free.

**How do I try it?** https://demo.olevsoft.com — `admin` / `USR`.

**How do I contact the vendor?** The contact form on
https://olevsoft.com/ims/index.html ("Email us").

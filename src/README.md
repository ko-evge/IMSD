# IMS — inventory and operations control for small and mid-size companies

IMS is a web system that keeps control of **goods and money**: warehouses,
receiving, shipping, sales, point of sale, manufacturing from components,
customer orders, purchase projects, cash/bank and about 70 reports. It runs
in the browser. Made by [Olevsoft](https://olevsoft.com).

- **Live demo:** https://demo.olevsoft.com — login `admin`, password `USR`
  (shared, reset daily; do not enter real data).
- **Desktop edition (no server setup, SQLite):** https://github.com/ko-evge/IMSD
- **Product overview and FAQ (who it fits, who it does not):**
  [docs/en/ai/ims_overview.md](docs/en/ai/ims_overview.md)

## The idea

Everything is a document. A document records a fact about goods or money:
what moved, from where, to where, at what price, how much. Stock levels,
debts and reports are never stored separately — they are recalculated from
processed documents each time, so a balance can be wrong only if some
document is wrong, and that document can be found. Stock is tracked by
lots (every receipt has its own cost), so the cost of each sale is exact.
A processed document cannot be silently edited; corrections are explicit,
logged actions.

## Who it fits

Companies that already work by documents: trade (wholesale, retail with a
POS screen), distribution with several warehouses, light manufacturing
from components (bill of materials), service and repair businesses that
track parts. It is **not** a general-ledger accounting package, payroll,
or an online storefront.

## What it does

Receiving (lots with cost and expiry), expenditure/transfer/sales,
point of sale, manufacturing by recipe, customer orders and purchase
projects, cash/bank, price lists and discounts, per-group taxes, stock on
any past date, storage-cell map, reports and printable forms (print or save as PDF from the browser; server-side PDF export is an add-on on request),
access rights per user, import from Excel/CSV, interface in English,
Russian and French (add any language in the built-in editor), and an
external HTTP API (JSON) for a website or another system.

## Technology

Plain JavaScript (ES6 modules) front end on the in-house
[UIKit](UIKit/README.md) component library, PHP 8 back end, MySQL 8
(server edition) or SQLite (desktop edition). **No framework, no build
step, no npm, no external runtime dependencies.** Reports use the
[PForm2](https://github.com/ko-evge/PForm2) engine.

```
Browser (ES6 modules, UIKit) → fetch JSON POST → server.php (?action=) → database/*.php → MySQL / SQLite
```

## Run it

Easiest: the [desktop edition](https://github.com/ko-evge/IMSD) — one
folder, start script for Windows/macOS/Linux, see its `RUN_ME.md`.

Own server: PHP 8 + MySQL 8, put database credentials in
`config/database.php`, apply schema migrations with
`php scripts/migrations/run_all.php`, open `index.html` through the web
server. Details: [docs/en/business-logic/](docs/en/business-logic/).

## Documentation

English is the master language (`docs/en/`):

- `docs/en/manual/` — form-by-form user guide
- `docs/en/business-logic/` — concepts and algorithms
- `docs/en/database/` — field dictionary
- `llms.txt` on the site gives an AI-readable index of all of it

## License

[PolyForm Shield 1.0.0](LICENSE): free to read, run, modify and use inside your own business; you may not use the code to offer a competing product or service. Commercial licenses on request via [olevsoft.com](https://olevsoft.com). The UIKit component library in `UIKit/` is MIT.

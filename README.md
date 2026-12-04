# IMSD — IMS Desktop Edition

Part of the [Olevsoft](https://olevsoft.com) toolset — a self-contained
desktop build of **IMS**, a warehouse/inventory management system
([live demo](https://demo.olevsoft.com), login `admin` / `USR`). See also
[PForm2](https://github.com/ko-evge/PForm2) (report engine) and
[UIKit](https://github.com/ko-evge/uikit) (UI components) — the same
building blocks IMS is made of.

No install, no server setup: the database is a single SQLite file
(`data/ims.sqlite`) right inside the folder, and the app runs from your
browser with no build step.

**To actually run it — see [RUN_ME.md](RUN_ME.md)** (requirements, startup
scripts for Windows/Mac/Linux, troubleshooting). For what's inside the
folder, see [DELIVERY_STRUCTURE.md](DELIVERY_STRUCTURE.md).

## What IMS does

IMS is an operational control system for goods and money in small and
mid-size companies: inventory, warehouses, receiving, shipping, sales,
point of sale, manufacturing from components (bill of materials), customer
orders, purchase projects, cash/bank and about 70 reports.

Documents drive everything: receiving, shipping, sales, cash/bank,
manufacturing. Stock and balances are never stored directly — they're
computed from the documents every time, so nothing can drift out of sync
without a document to explain why. Stock is tracked by lots, so the cost
of every sale is exact. A processed document cannot be silently edited.

**Fits:** trade (wholesale, retail with a POS screen), distribution with
several warehouses, light manufacturing, service and repair businesses
that track parts.
**Does not fit:** a general-ledger accounting package, payroll/HR, an
online storefront, or businesses that record operations after the fact.

Interface and printed reports: English, Russian, French (any other language
via the built-in translation editor). External HTTP API (JSON) for a website
or other system. No framework, no build step, no external dependencies.

## More

- Full manual and business-logic docs: `src/docs/en/`
- Product overview and FAQ: `src/docs/en/ai/ims_overview.md`
- Live demo: https://demo.olevsoft.com (`admin` / `USR`)
- Site: https://olevsoft.com

## License

[PolyForm Shield 1.0.0](LICENSE): free to read, run, modify and use inside your own business; you may not use the code to offer a competing product or service. Commercial licenses on request via [olevsoft.com](https://olevsoft.com).

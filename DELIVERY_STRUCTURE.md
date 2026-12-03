# IMSD delivery structure (desktop edition)

Layout:

```
IMSD/
├── src/                  — all application code (see below)
├── start_imsd.sh         — launcher, Linux/macOS (php -S ... -t src)
├── start_imsd.bat        — launcher, Windows (php -S ... -t src)
├── RUN_ME.md             — user instructions
└── DELIVERY_STRUCTURE.md — this file
```

## What's inside `src/`

| Path | Purpose |
|---|---|
| `index.html` | Entry point |
| `app.js`, `app.css` | Main application class, styles |
| `api.js` | Fetch wrapper around `server.php` |
| `server.php` | REST router (`?action=`) |
| `database.php` | SQL layer, table/column whitelisting |
| `database/` | Business logic by domain (documents, POS, reports, references, etc.) |
| `services/DBConnection.php` | PDO connection (singleton, MySQL/SQLite) |
| `config/database.php` | DB connection settings — uses `data/ims.sqlite` automatically; an optional `config/database.local.php` (not shipped) overrides it, e.g. to point at MySQL |
| `config.json` | Module/menu/feature toggles |
| `data/ims.sqlite` | The database itself (desktop edition — a single file) |
| `*Dialog.js` and the other `.js` files (auth, state, shell, processing, documents, orders, reports, eventMonitor, help, i18n, keyboard, access, directory, docUtils, helpSystem, FormGenerator, ReferenceMenu) | Screen dialogs and app logic |
| `UIKit/` | UI component library (ES6 modules) |
| `reports/` | Print-form templates and engine, wired up via `sysprn` |
| `import/import.html` | Data import screen (Tools → Import) |
| `docs/` | Built-in documentation: `docs/en/manual/` (step-by-step screen guide, with screenshots), `docs/en/business-logic/` (concepts/algorithms, no screenshots), `docs/en/database/` (field dictionary) — English only in this distribution (see "English only" below). Ready-made PDFs: `IMS_Documentation_EN.pdf` (manual) and `IMS_Documentation_EN_BusinessLogic.pdf` (business logic) — built from the `.md` sources via `docs/build_pdf.py --lang=en` |
| `logo.png`, `company_name.png` | UI assets |
| `LICENSE` | License |
| `PForm2/` | Report-engine runtime (see below) |

All paths inside `src/` are relative (`__DIR__` in PHP, relative imports
in JS/HTML) — moving the whole block into `src/` doesn't break anything.

## PForm2 bundled as `src/PForm2/` (2026-07-23)

Reports (`reports/*.php`) used to load the report engine via a hardcoded
absolute path (`/home/.../PForm2/ReportEngine/src/...`) that only worked
on the developer's machine. PForm2 is now bundled with the distribution,
same as `UIKit/`:

- Only the runtime engine is included: `PForm2/ReportEngine/src/`
  (`ReportEngine.php`, `TemplateCompiler.php`, `TextTemplateParser.php`)
  plus `composer.json` for reference. No `vendor/`, `tests/`,
  `.phpunit.result.cache`, `out/` — those are dev/test dependencies
  (PHPUnit, TCPDF) and build artifacts; per `composer.json` the engine
  itself only needs `ext-dom`/`ext-libxml`, nothing external for
  HTML/text reports. TCPDF is only needed for `ReportEngine::toPdf()` —
  no report in IMSD calls PDF export.
- All `reports/*/*.php` files use a relative path:
  `require_once __DIR__ . '/../../PForm2/ReportEngine/src/ReportEngine.php'`.

## English only

This distribution ships English documentation and code comments as
written; the Russian originals (manual, business-logic docs, database
dictionary, plus a few internal-only documents — deployment/infra notes
with server details, hardware-benchmark write-ups, the customer-website
integration API doc) live in the private development repository and
aren't part of this public distribution. If you need one of those,
open an issue.

## Not included (dev-only, removed for this distribution)

- `graphify-out/`, `.claude/` — Claude Code working directories
- `migrations/` — one-off SQL migrations, already applied to `data/ims.sqlite`
- `demo/`, `examples/`, `examples.html` — UIKit demo/example pages, not part of the app
- `tests/`, `scripts/` — dev tooling, benchmark/migration/deploy scripts
- `package.json`, `package-lock.json` — npm publishing metadata for UIKit, unused without a build step
- `server.log`, `php-error.log` — runtime logs (recreated as needed)
- `CLAUDE.md`, `style.css` (unused legacy theme) — internal/unused
- Assorted historical development notes (`bench_results*`, `PLAN.md`, etc.)

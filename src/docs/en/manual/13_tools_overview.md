# Tools (F8)

![Tools panel](../images/tools_main.png)

The shared panel of utility functions — 28 buttons in alphabetical order
(the order in the code is historical, by addition date, but alphabetical
is easier to scan visually). Hovering a button shows a short explanation
under the panel of what it does — the same text also appears in the
browser's tooltip on hover.

Some buttons are only available to administrators (access level ≥9) —
they simply aren't shown to a regular user: **Change Date, Control,
Import, Log Viewer, Name of Goods, Query, Special Operations, System,
Translations, Users, User Access**. Any other button can also be hidden
for a specific user in [User Access](19_tools_user_access.md). These
restrictions are enforced by the server as well, not just by hiding
buttons: a forbidden action is refused with "Access denied" or "Admin
access required".

**Change Currency** and **Report Designer** are shown to everyone, but
only an administrator can save changes in them ("saving only" in the
table below); the same goes for **Mass Rollback** inside Rollback.

## Full list

| Button | Admin-only | What it does |
|---|---|---|
| **Inventory** / **Stock** | | Both open the same stock-on-hand screen — see [21_tools_warehouse_stock.md](21_tools_warehouse_stock.md) |
| **Reserve** | | Reserving stock for a customer/order — currently a stub ("Available by request only"), a full tool is built only against a specific customer request |
| **Location** | | The warehouse cell map — see [14_tools_location.md](14_tools_location.md) |
| **Name of Goods** | ✓ | The master item list — a general reference table, see [Directory (F9)](24_directory.md) |
| **Price List** | | Price lists by item — see [15_tools_products_pricing.md](15_tools_products_pricing.md) |
| **Change Currency** | saving only | The exchange rate (local/USD); anyone can view it, only an administrator can save it — see [17_tools_admin_settings.md](17_tools_admin_settings.md) |
| **Rollback** | | Rolling back a processed document — see [16_tools_document_fixes.md](16_tools_document_fixes.md) |
| **Special Operations** | ✓ | A targeted fix to a document's number/date without a rollback — see [16_tools_document_fixes.md](16_tools_document_fixes.md) |
| **Change Date** | ✓ | Closing a period — documents before that date can't be edited/deleted — see [17_tools_admin_settings.md](17_tools_admin_settings.md) |
| **Operations, Contracts, Description, Users, Companies, Warehouses, Departments** | Users only | Plain reference tables — shared interface, see [Directory (F9)](24_directory.md) |
| **Products** | | Product specifications (BOM) — see [15_tools_products_pricing.md](15_tools_products_pricing.md) |
| **Discount** | | Discount rules — see [15_tools_products_pricing.md](15_tools_products_pricing.md) |
| **Control** | ✓ | Document validation rules (e.g. "can't sell below cost") — see [17_tools_admin_settings.md](17_tools_admin_settings.md) |
| **Query** | ✓ | A builder for saved filters used in reports — see [18_tools_query_builder.md](18_tools_query_builder.md) |
| **User Access** | ✓ | User permissions by menu/module/document type — see [19_tools_user_access.md](19_tools_user_access.md) |
| **System** | ✓ | General company settings — see [17_tools_admin_settings.md](17_tools_admin_settings.md) |
| **Events** | | Auto-notification rules (e.g. a low-stock threshold) + a log of what fired — see [20_tools_event_log.md](20_tools_event_log.md) |
| **Import** | ✓ | Bulk data import from Excel/CSV — opens in a new browser tab, like reports |
| **Report Designer** | saving only | The registry of printed reports and their parameters (which reports exist and what they ask for) — see [22_tools_report_designer.md](22_tools_report_designer.md) |
| **Translations** | ✓ | Editing UI translations (RU/FR) for existing keys — see [23_tools_translations.md](23_tools_translations.md) |
| **Log Viewer** | ✓ | The background log of user actions and errors, by day of month: Actions / Errors, text search, "Failed only" — for finding out after the fact what was done and what went wrong |

The plain reference tables (Name of Goods, Operations, Contracts,
Description, Users, Companies, Warehouses, Departments) all open the same
universal list editor (search / add / edit / soft-delete) — the same
interface every Directory (F9) reference table uses, so it's documented
in detail once there instead of being repeated for each button.

# Tools → Report Designer (Report Manager)

![Report Designer](../images/tools_report_designer.png)

The registry of every printed report in the system — not a visual layout
builder (report templates are HTML files, edited directly in code), but
metadata management: which reports exist, which document type they're
tied to, where their file lives, what parameters they have.

## Report list

Columns: **Code** (internal report code), **Type** (Register / Report / Inquiry /
Document), **Name**, **Doc Type** (which document type it belongs to, if
it's a per-document report), **Path** (the path to the report's PHP
file). The list is paginated.

| Button | Action |
|---|---|
| **Add** | Register a new report — code, name (EN/RU), type, file path, document type |
| **Edit** | Change the selected report's metadata |
| **Params** | Configure the report's parameters — which fields show in the parameter dialog (period, warehouse, mode, etc.), their type and options |
| **Delete** | Remove the report from the registry (the report file itself isn't deleted) |
| **Close** | Close the window |

This registry is exactly what determines which reports the user sees in
the Reports (F5) section — a new report file with no entry here won't
appear in any list.

Anyone with access to this tool can view the registry, but adding,
editing, deleting reports and changing their parameters is reserved for
administrators — for other users the save is refused with "Admin access
required".

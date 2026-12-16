# Reports (F5)

![Reports section](../images/reports_main.png)

The single entry point to every printed form and chart in the system.
Reports are organized into seven tabs — by task type, not alphabetically:
the grouping is somewhat approximate (some reports could fit two
categories at once), whatever didn't clearly fit anywhere else stayed in
the **General** tab.

## Tabs

| Tab | What's inside |
|---|---|
| **Documents** | Printing a single already-created document (you need to find the document first — the **Find document…** button) |
| **Registers** | Lists of operations over a period, sliced various ways (by document, by item, by counterparty, etc.) |
| **Stock** | A snapshot of the current state — stock on hand as of now/as of a date |
| **Turnover** | Opening balance + movement over a period + closing balance |
| **General** | Miscellaneous items that didn't fit other categories |
| **Inquiries** | Quick reference lookups (prices, items) |
| **Charts** | Interactive charts — trends, period comparisons (see cash_flow_chart, sales_by_month, stock_levels_chart, top10_chart) |

The hint under a tab's title briefly explains its purpose — short tab
names (like "Turnover") aren't always self-explanatory on their own.

## Working with a report

1. Pick a tab.
2. For the **Documents** tab — click **Find document…** first and find
   the document you need (by number/date/counterparty); other tabs load
   their report list immediately when the section opens.
3. Pick a report from the list (double-click, or the **Select** button
   below the list).
4. A dialog opens with the report's parameters (period, warehouse,
   grouping, etc.); a report without parameters shows the dialog too,
   with just the buttons.
5. **View / Print** opens the report in a new browser tab as an HTML page,
   ready to print (Ctrl+P) or save as PDF via the browser.
   **Open in Excel** builds the same report again and downloads it as an
   `.xlsx` file named after the report, its parameters and the time
   (for example `receiving_register_2026-01-01_2026-12-16_full_2026-12-16_1714.xlsx`);
   open it in Excel or LibreOffice Calc. Numbers and dates arrive as
   numbers and dates, so you can sum, filter and sort them. The file goes
   to your browser's download folder — set the browser to ask where to
   save if you want another place. Because the report is built again,
   the figures are current at the moment you click, not those of a page
   that was opened earlier. Charts and forms that need a document (invoices,
   delivery notes) have no Excel version.

The report tab gets its own short-lived permission to read the data —
about 30 minutes, independent of your main session. Printing or saving
the already-opened page works any time; but if you reload the tab (or
open its address again) later, it shows "Not authenticated" — just open
the report again from the Reports section. If the browser blocks pop-up
windows, allow them for this site, otherwise the report tab can't open.

| Button | Action |
|---|---|
| **Find document…** | (Documents tab only) — find the document to print a report for |
| **Select** | Open the selected report (same as double-clicking the row) |
| **Close** | Close the reports section |

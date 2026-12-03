# Tools → Change Currency, Change Date, System, Control

Four small administrative dialogs — company-wide settings, not per
document. Three of the four (Change Date, System, Control) are
admin-only.

## Change Currency — Exchange Rate

![Change Currency](../images/tools_change_currency.png)

A single field — the local currency's rate against USD, used when
converting amounts. The button is visible to everyone, but only an
administrator can save a new rate — for other users saving is refused
with "Admin access required".

## Change Date — Closing a Period

![Change Date](../images/tools_change_date.png)

Blocks editing/deleting every document up to and including the selected
date. Used once a period has been reconciled and closed for changes
(e.g. end of month/quarter).

> The period-close date is also checked by Special
> Operations — a document can't be moved into an already-closed period.

## System — General Company Settings

![System Settings](../images/tools_system.png)

| Field | Purpose |
|---|---|
| **Company Code** | The company's own code in the partners reference table |
| **Exchange Rate** | The currency rate (same value as Change Currency) |
| **Close Period Date** | The period-close date (same value as Change Date) |
| **Default Sale Operation** | The operation code the register (Point of Sale) sets by default on a sale |

## Control — Document Validation Rules

![Control](../images/tools_control.png)

A view-only (read-only) list of rules checked **before** a document is
processed, which can block it (e.g. "can't sell below cost" — available,
but switched off by default: selling below cost is a normal operation).
This is an extension point for customer-specific business rules — new
rules are added by the developer for a particular customer; this screen
only shows which are currently active.

| Column | Meaning |
|---|---|
| **Doc Type** | The document type the rule applies to |
| **Rule** | The rule's name |
| **Function** | The name of the checking function in code |
| **Active** | Whether the rule is currently enabled |

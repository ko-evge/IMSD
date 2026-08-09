/**
 * help.js — справочные тексты для каждого окна IMS2.
 * Один ключ = одно окно = полное описание всех действий и кнопок.
 */

export const HELP = {

'Menu': `IMS2 — Warehouse Management System

NAVIGATION
  F2  Documents   — all warehouse documents (receipts, expenditures, transfers, cash)
  F3  Orders      — order journal
  F5  Reports     — stock reports, sales, price lists
  F8  Tools       — service functions: rollback, inventory, settings
  F9  Directory   — reference books: items, suppliers, warehouses, counterparties

GENERAL
  F1              — show this help for the current window
  Tab / Shift+Tab — move between fields
  Enter           — confirm / open
  Esc             — cancel / close`,


'Documents': `All Documents — warehouse document journal.

COLUMNS
  Type       — operation type: Receiving, Expenditure, Cash, Transfer, etc.
  Number     — document number (kd_dk)
  Date       — document date
  Partner    — supplier or customer
  Warehouse  — source warehouse
  Status     — open (editable) or processed (posted to stock)

BUTTONS
  New (Ins)  — create a new document (select type in dialog)
  Delete     — delete the selected unprocessed document
  Open       — open the selected document for viewing / editing

NAVIGATION
  Double-click or Enter — open document
  Arrow keys            — move between rows
  Ins                   — new document`,

'DokPriDialog': `Receiving Document — receipt of goods from a supplier into the warehouse.

HEADER FIELDS
  Document №   — supplier invoice number (unique code)
  Date         — date the goods were received
  Supplier     — select from the counterparty reference (button … or F4)
  Warehouse    — destination warehouse for the incoming goods
  Comment      — internal note for the document

BUTTONS
  Ins (New)    — add a new line: select an item, enter quantity and price
  Del (Delete) — remove the selected line
  F2  Save     — save changes without posting (document stays open)
  Esc Close    — close without saving unsaved changes

  Processing   — post the document:
                   · updates warehouse stock (ms_skl)
                   · creates operation records (ms_opr)
                   · records supplier purchase prices
                 After posting the document cannot be edited.
                 To undo, open Tools → Rollback Document.

OPTIONS MENU
  Serial Numbers   — assign serial numbers to individual items
  Reservation      — reserve goods from a line for a customer order
  Location         — assign physical warehouse bin/cell
  Charges          — add extra charges: Services, Taxes, Totals
  Calculate        — recalculate prices (see Calculate section below)
  Personal         — assign responsible person to the document

CALCULATE
  Goods arrive at two prices:
    Price (sm_op1) — the supplier's invoice price
    Cost  (sm_op)  — the actual warehouse cost including extra expenses

  Calculate distributes extra expenses (delivery, customs, insurance)
  proportionally across all items based on their value.

  Operations:
    Cost = Price             — sync: copies empty price from non-empty
    Convert from $           — local = dollar × rate
    Convert to $             — dollar = local / rate
    Add expenses → both      — distributes Services into Cost AND Price
    Add expenses → Cost only — distributes Services into Cost only
    Margin/Discount          — Cost = Price + Price × discount%
    Round $ / Round          — round prices to N decimals
    Clear prices             — zero out all prices

  The extra expenses are taken from Charges → Services (ms_sum, pr_sum=0).
  After distribution, Services are marked as applied (pr_pr=1).
  Rounding remainder is added to the most expensive item.

GRID
  Double-click a cell — edit the value inline
  Arrow keys          — navigate between rows
  Enter               — confirm cell edit`,


'DokRasDialog': `Expenditure Document — shipment of goods to a customer.

HEADER FIELDS
  Document №   — expenditure invoice number
  Date         — shipment date
  Customer     — select from the counterparty reference
  Warehouse    — goods are shipped from this warehouse
  Comment      — internal note

BUTTONS
  Ins (New)    — add a line: select an item from warehouse stock (FIFO batch selection)
  Del (Delete) — remove the selected line
  F2  Save     — save the document
  Enter Select — pick a specific stock batch when adding a line
  Esc Close    — close without saving

  Processing   — post the document:
                   · reduces warehouse stock
                   · creates operation records with purchase and sale prices
                   · calculates profit per line (FIFO method)
                 After posting the document cannot be edited.

GRID
  Each line represents one item batch (FIFO).
  Buy price is taken from the original receipt; sale price is entered here.`,


'DokKasDialog': `Cash Document — cash receipt or payment.

FIELDS
  Order №    — cash order number
  Date       — operation date
  Amount     — sum of the cash transaction
  Counterparty — linked supplier or customer
  Comment    — internal note

BUTTONS
  F2  Save   — save the cash document
  Esc Close  — close without saving

  Processing — post the document and record the cash flow in the ledger.`,


'DokStoDialog': `Transfer / Markdown Document — move goods between warehouses or reprice them.

FIELDS
  Document №        — transfer document number
  Date              — transfer date
  Source warehouse  — goods are moved FROM here
  Destination warehouse — goods are moved TO here
  Comment           — internal note

BUTTONS
  Ins (New)    — add a transfer line: select item and quantity
  Del (Delete) — remove the selected line
  F2  Save     — save the document
  Esc Close    — close without saving

  Processing   — post the transfer:
                   · reduces stock in source warehouse
                   · increases stock in destination warehouse`,


'NewDocumentDialog': `New Document — select the type of document to create.

OPERATION TYPES
  Receiving    (kd_op=1) — goods received from supplier
  Expenditure  (kd_op=2) — goods shipped to customer
  Cash         (kd_op=3) — cash receipt or payment
  Transfer     (kd_op=9) — move goods between warehouses
  Markdown               — reprice goods in warehouse

BUTTONS
  OK      — create the document of the selected type and open it for editing
  Cancel  — return without creating a document`,


'RollbackDialog': `Rollback Document — undo a posting for a document or a single line.

PURPOSE
  Returns a posted document (or line) back to "open" (unprocessed) status
  so it can be edited or deleted. The corresponding stock changes are reversed.

RESTRICTIONS
  · The accounting period must not be closed (sprarm.dt_zk)
  · For receipts: warehouse quantity must be ≥ received quantity
    (goods cannot have been partially sold already)
  · For expenditures: reverse logic applies

FILTER
  From / To — date range for the document search
  F5 Filter — apply the date filter and reload the list

DOCUMENTS GRID (left)
  Shows all documents in the selected period.
  Green  = open (not processed)
  Grey   = processed (posted)
  Click a row to load its lines on the right.

LINES GRID (right)
  Shows lines of the selected document.
  Grey lines are posted and eligible for rollback.

BUTTONS
  Rollback Document — undo posting for the ENTIRE document:
                      all lines return to "open" status.
  Rollback Line     — undo posting for the SELECTED line only;
                      other lines remain posted.
  Esc  Close        — close the rollback form.`,


'ReferenceDialog': `Reference Book — manage or select records from a reference.

TWO MODES
  Browse/Manage — opened via F9 Directory or F8 Tools.
                  Add, edit, soft-delete reference records.
  Select mode   — opened when filling a field in a document.
                  Pick a record and it is inserted into the field.

BUTTONS
  Ins (New)    — add a new record to the reference
  F4  Edit     — edit the selected record
  Del  Delete  — soft-delete the record (pr_dl = 1, data is preserved, not shown)
  Enter Select — select the record and insert it into the document field
  Esc  Close   — close the reference

GRID
  Double-click — select or edit a record
  Type to search — the search box filters records in real time`,


'ToolsDialog': `Tools — service functions for administrators.

AVAILABLE TOOLS
  Rollback     — undo a document posting or a single line.
                 Opens the Rollback Document form.

  Stock        — current warehouse stock for all items (in development)
  Inventory    — reconcile physical stock against system records (in development)
  Users        — manage user accounts and access rights (in development)
  Price List   — current prices by supplier (in development)

BUTTON
  Esc / Close  — close the tools panel`,

};

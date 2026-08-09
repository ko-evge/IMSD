# Manufacture

![Manufacture](../images/doc_manufacture.png)

A document producing a finished product from components. The system creates
a receipt of the finished product and an expenditure of the components per
the recipe (bill of materials) in a single document.

## Header

Number, date, warehouse, Work Order/Project (optional — links to the
Projects/F4 section), comment.

## Lines

One document holds two kinds of lines:

- **Consume ( − )** — a component written off from stock, picked from
  actual stock on hand (a specific lot with price/quantity). Lines with
  serial numbers are marked in red — for these, picking the S/N is
  mandatory when consuming.
- **Produce ( + )** — the finished product received into stock. Shown in
  a separate, always-visible "Products" panel to the right of the
  component table (not hidden, unlike the equivalent panel in an
  expenditure document).

Color coding for component lines: expenditure lines are shown with a pale
yellow background.

## Buttons

| Button | Action |
|---|---|
| **Add Product** | Manufacture a product per its recipe (bill of materials) — a "+" line (the product) and all its "-" components are added at once. Clicking the same product again in this document doesn't create duplicates — the product's old components are deleted and rebuilt |
| **Project** | Link the output to a project plan line (Projects/F4) — instead of expanding a recipe, separate from it |
| **− Consume** | Manually write off a component from stock (not tied to a specific product's recipe) — picked from stock on hand |
| **Calculate** | Compute the product(s)' cost = sum of consumed components + extra charges (Charges), distributed proportionally across all "+" lines in the document |
| **Delete** | Delete a line (for a component shared across several products, all its occurrences are deleted at once; only while the line is unprocessed) |
| **Edit** | Change a line's quantity/price |
| **Processing** | Process the document — receive the product, write off the components |
| **Reports** | Print the document |
| **Close [Esc]** | Close the form |

## Document pricing mode

The first product added to the document fixes the pricing mode for the
**whole** document (not per line):

- **Manual mode** — the product's price is entered by the user when adding
  it, and "Calculate" doesn't touch it; every subsequent product in the
  document must also have a manually entered price.
- **Auto mode** — the product(s)' price is computed via "Calculate"
  (components + Charges) or automatically during processing if no price
  was set.

The mode doesn't reset automatically even if every product in the
document is deleted and re-added — otherwise the manual-mode "lock" could
be bypassed by recreating the line.

## Processing logic

When the document is processed:

- **Plus:** each product line is received into stock (quantity × 1). If
  the product's price isn't set, it's computed automatically from the
  components' cost + Charges, with a warning to the user (not a block).
- **Minus:** each component is written off from the lot that was picked
  when the line was added.
- The finished product's supplier/ownership is determined from the lots
  the components were drawn from: if all components come from one
  supplier, the product inherits it; if from several, it's considered
  owned by the main company.

If there aren't enough components in stock, manufacturing is **still
allowed**. The system doesn't block output on a shortage; the decision on
sourcing more components is left to the user.

---

# Correction

![Correction](../images/doc_correction.png)

A document that directly adjusts a stock lot — bringing the database in
line with physical reality: an item was found physically, a discrepancy was
found after an inventory count/recount, etc. Uses the same document type as
Manufacture, but with separate logic and a separate form; no recipe, no
products — just "before / after."

## Header

Number, date, warehouse, comment.

## Lines

The line model (an "after" version follows the document field convention):

| Field | Meaning |
|---|---|
| Quantity BEFORE | A snapshot of stock at the moment the line was added |
| Quantity AFTER | Entered by the user, the target state |
| Price BEFORE | A snapshot |
| Price AFTER | Entered by the user, **cannot be zero** |
| Lot | The specific stock lot being corrected; a special value if the stock line doesn't exist yet |

A line is added two different ways — with different mechanics:

- **Warehouse** — a plain pick of an existing lot (a list of actual stock
  on hand). The "before" value is taken from the picked lot automatically;
  the user only enters the "after" (quantity and price).
- **Add** — like on a receiving document: searching an item across the
  whole reference list + entering quantity/price the normal way. "Before"
  is always zero — the stock line doesn't exist yet; the new line is
  created with "own company" as the supplier (no real supplier).

A stock line cannot be deleted — only brought to a zero "after" quantity
(equivalent to writing it off to zero). The Delete button in this form
only deletes an unprocessed draft document line, not the stock lot
itself.

## Buttons

| Button | Action |
|---|---|
| **Warehouse** | Pick an existing stock lot to correct |
| **Add** | Create a new stock line (the item wasn't in stock before) |
| **Delete** | Delete an unprocessed draft document line |
| **Edit** | Change the "after" quantity/price |
| **Processing** | Process — apply the new quantity/price to stock |
| **Reports** | Print |
| **Close [Esc]** | Close the form |

## Processing logic

A correction **directly rewrites the stock lot** — unlike Manufacture,
there's no separate receipt/expenditure here, just bringing a lot to a
new state:

- If the line points to an existing lot, its quantity and price are
  changed to the "after" values. If the "after" quantity reaches zero, the
  lot is marked exhausted but not deleted.
- If the line didn't exist before, a new lot is created with the "after"
  quantity/price, owned by the main company. The reference to the created
  lot is stored on the document line — needed for a later rollback.
- Processing is unavailable if the accounting period is closed.

The "before/after" history isn't rewritten: the "before" values on the
document line remain as a historical snapshot at the moment of the
correction.

## Differences from earlier documentation

- An earlier description of this section incorrectly described
  Correction as a "revaluation/reclassification with no goods movement"
  document with "current price / new price / reason" fields. The actual
  implementation is a direct quantity-and-price correction of a specific
  stock lot ("before/after"), with no concept of reason/category and no
  separate audit log entry; the description above is the accurate one.
- Manufacture and Correction share the same underlying document type,
  distinguished only by an operation subtype and separate processing
  functions — this isn't always obvious in the docs at first glance, worth
  keeping in mind when searching the code.

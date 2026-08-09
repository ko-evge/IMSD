# Tools → Location — Warehouse Cell Map

![Location](../images/tools_location.png)

Manages the physical grid of storage cells (rack/shelf/bin) — what's
stored where. Not to be confused with stock quantities (that's tracked by
stock on hand) — this is only the map: which cells exist and
which item sits in which one. In practice, the cell grid is stable and
rarely changes.

## Screen

1. Pick a warehouse from the **Warehouse** dropdown at the top — the cell
   table refreshes for that warehouse.
2. Search by cell code or item — the **Search…** field.
3. Table: **Cell** (cell code), **Item** (what's stored there), **Part
   #**. Empty cells are shown in gray text.

| Button | Action |
|---|---|
| **New Cell** | Create a new cell — enter a code (e.g. `A-01-02`) |
| **Assign Item** | Attach an item to the selected cell (opens the items reference table) |
| **Clear** | Clear the contents of the selected cell (the cell itself remains) |
| **Delete Cell** | Delete the cell entirely |
| **Close** | Close the window |

All actions require a cell to be selected in the table first (except
**New Cell**, which only needs a warehouse selected).

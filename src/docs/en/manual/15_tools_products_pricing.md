# Tools → Products, Price List, Discount

Three tools for managing products and pricing — combined on one page
since they're logically linked (a product's cost is built from its
components' prices, the sale price comes from a price list, a discount
applies on top of that).

## Products — Product Specifications (BOM)

![Products](../images/tools_assembly.png)

A list of products (finished goods assembled from components) with their
sale price and computed cost.

| Button | Action |
|---|---|
| **New** | Create a new product (search/pick a product item from the reference table) |
| **Open** | Open the spec (component list) of the selected product |
| **Delete** | Delete the product along with all its components |
| **Report** | The **Products Register** report — no period needed, just a mode (totals only / brief / detailed with components) |
| **Close** | Close the window |

### Inside a product (Open) — component editor

The component table: **Component**, **Part #**, **Qty** (quantity per
recipe), **Unit Price**, **Cost** (line cost). The **Options** menu:

| Menu item | Action |
|---|---|
| **Add Item** | Add a component (search the items reference table) |
| **Delete Selected** | Remove the selected component from the recipe |
| **Batch Size** | Set how many units/servings the recipe is scaled for (if not for a single unit) |
| **Calculate Cost** | Recompute the product's cost from the components' current prices |
| **Print** | Print the spec (product_bom) |

## Price List — Price Lists

![Price List](../images/tools_pricelist.png)

A list of named price lists (can be tied to a specific customer).
Columns: **Name**, **Client**, **Date**, **Lines** (line count).

| Button | Action |
|---|---|
| **New** | Create a price list (name) |
| **Open** | Open the price list's contents (item → price) |
| **Delete** | Delete the whole price list |
| **Close** | Close the window |

### Inside a price list — the Options menu

| Menu item | Action |
|---|---|
| **Add Item** | Add an item with a price |
| **Copy from Warehouse** | Fill the price list from current warehouse prices |
| **Copy from Price List** | Copy lines from another price list |
| **Adjust Prices** | Bulk-adjust prices (e.g. +10%) |
| **Delete Selected** | Remove a line from the price list |
| **Print (by name)** / **Print (by category)** | Print the price list sorted by name or by item group |

## Discount — Discounts

![Discount](../images/tools_discount.png)

A list of named discount rules: **Name**, effective period
(**From**/**To**, both optional), **Percent**.

| Button | Action |
|---|---|
| **New** | Create a discount — name, period (optional), percent |
| **Delete** | Delete a discount |
| **Close** | Close the window |

A discount is applied at the register (Point of Sale) or on a sale
document — picking a discount from this list at the point of sale.

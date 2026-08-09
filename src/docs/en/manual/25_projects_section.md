# Projects — Supplier Orders (F4)

![Project list](../images/projects_list.png)

Projects are the mirror opposite of Orders (F3): there, we're ordered
from; here, **we ourselves** want to manufacture/assemble a certain
quantity of products. Projects by itself makes nothing — it's only a
checkpoint of "how much is needed / how much is already made." Actual
manufacturing always happens through a normal Workshop production
document.

## A running example: buying for a birthday party

Below is one running example instead of scattered ones, so you can see
how a project actually helps plan a purchase.

**Situation.** A birthday party for 40 guests needs to be catered, and
Pizza Margherita was chosen. Pizza isn't a stocked item, it's a product
with its own recipe (Tools → Products): dough, tomato sauce, mozzarella
cheese, basil. Some ingredients are already in the kitchen, some need to
be bought — but it's not obvious in advance exactly what and how much
will be short for all 40 pizzas at once.

## 1. Project list

| Column | What it shows |
|---|---|
| **Project #** | The project's number/code (short, up to 15 characters — there's a separate Comment field for a description) |
| **Start / End** | Planned start/end dates |
| **Status** | Open / Closed |
| **Target** | Total target quantity across all lines |
| **Made** | Total made |
| **Comment** | The project's comment/description |

### List buttons

| Button | Key | Action |
|---|---|---|
| **New** | Ins | New project |
| **Open** | Enter | Open the project — lines, components (double-clicking a row does the same) |
| **Delete** | Del | Delete the whole project |
| **Report** | — | Project Cost Report — cost based on what was actually made |
| **Close** | Esc | Close the window |

## 2. New project

![New project](../images/projects_new.png)

**Project #** is a short code, not a description (in the database it's a
limited field, 15 characters) — in the example, simply `PARTY-40`. The
full description of what the project is goes into **Comment**: "Birthday
party catering — 40x Pizza Margherita."

| Field | Required | Notes |
|---|---|---|
| **Project #** | yes | A short code |
| **Start** | yes | Defaults to today |
| **End** | no | Planned end date |
| **Comment** | no | The project's full description |

## 3. Project card — the Products tab

![Empty project card](../images/projects_detail_empty.png)

A project has two tabs inside it. **Products** — exactly what and how
much needs to be made. The **New** button adds a line: search for a
product by name (the **Product** field — this searches specifically for
a product, i.e. an item with its own recipe in Products/BOM) and a target
quantity.

![Adding a line](../images/projects_new_line.png)

Entered "Pizza Margherita," target quantity 40 (how many pizzas are
needed for the party).

![Line added](../images/projects_detail_products.png)

Once saved, the line shows: **Target** 40, **Made** 0, **Remaining** 40,
**Status** Open. As manufacturing happens (see §5), Made will grow and
Remaining will shrink.

## 4. The Components (needed) tab — what's short

![Components tab](../images/projects_detail_components.png)

The most useful part for planning a purchase. It stores nothing —
computes **on the fly**, via the **Refresh** button:

1. Takes each product's recipe (composition) from every open line in the
   project (Products/BOM).
2. Multiplies by the line's **remaining** quantity (target minus already
   made — if some pizzas are already baked, their components don't need
   to be recomputed).
3. Sums across all lines — if the same component is needed for several
   products at once, it shows up as a single row with the combined
   requirement.
4. Compares against the current stock on hand.

For the 40-guest pizza example, this looks like:

| Component | Needed | In Stock | Deficit |
|---|---|---|---|
| Fresh Basil | 0.8 | 0.3 | **0.5** |
| Mozzarella Cheese | 12 | 5 | **7** |
| Pizza Dough | 40 | 50 | 0 |
| Tomato Sauce | 8 | 10 | 0 |

There's enough dough and sauce with room to spare (0 in the Deficit
column) — no need to buy more. But cheese is short by 7 kg, basil by 0.5
kg: rows with a deficit are highlighted in red so it's immediately clear
what to buy. This is "what needs to be bought" reconnaissance, not a
document and not a reservation — it processes and locks nothing by
itself, refreshed with the **Refresh** button at any time (e.g. after
something has already been bought and received).

## 5. How manufacturing happens

The Projects screen itself makes nothing — it's just a list of "what's
needed." Actual manufacturing happens through the Workshop form,
the **Project** button in the manufacture dialog): pick an open project
line, enter the quantity made, the document is processed as a normal
manufacture — consumes components per the recipe, receives the finished
product.

When the document is processed the system automatically:
- adds the made quantity to the line's **Made**;
- if **Made** reaches **Target** — the line closes automatically;
- if all lines are closed — the whole project closes automatically.

## 6. Manual close and restrictions

**Close Project** forcibly closes a project even if something isn't
finished (e.g. part of the party was canceled). This is a separate action
from auto-close-on-manufacture.

Editing restrictions (protecting against loss of history):
- a line's target quantity can't be reduced below what's already made;
- a line can't be deleted if anything has already been made against it;
- the whole project can't be deleted if at least one line has a made
  quantity.

## 7. Report

**Project Cost Report** (the **Report** button) — a separate report
inside the project: the actual cost based on the quantity already made
(not the target) — how much it actually cost to feed the guests, based on
the components actually bought and consumed.

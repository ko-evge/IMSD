# Tools → Query Builder

![Query Builder](../images/tools_query.png)

A builder for named filters that can then be applied to reports (the
"Query" parameter in a report's parameter dialog — narrows the data set
by companies/warehouses/items/operations/groups using several conditions
at once, rather than just a specific report's standard parameters).

## Saved Queries tab

A list of already-saved filters: **Query Name**, **Description** (a
human-readable description of the condition, generated automatically).
Double-click, or the **Load** button, loads a filter onto the Build Query
tab for viewing/editing.

## Build Query tab

Each filter is built from one or more fields out of a fixed set:
**Companies**, **Warehouses**, **Items**, **Operations**, **Groups**. Each
field has an add-value button (opens a search against the matching
reference table); multiple values can be picked at once (an "OR"
condition within one field, "AND" between different fields). At the
bottom — a count of matching documents, updated as conditions are added.

| Button | Action |
|---|---|
| **New** | Start a new filter from scratch |
| **Load** | Load the selected saved filter for editing |
| **Delete** | Delete a saved filter |
| **Save Query** | Save the current filter under a name |
| **Close** | Close the window |

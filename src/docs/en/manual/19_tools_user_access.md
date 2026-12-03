# Tools → User Access

![User Access](../images/tools_user_access.png)

Per-user access permissions — what a specific employee is allowed to
see/do in the system. Separate from **Users** (Tools → Users) — that's
where the accounts themselves are created (login/password/role); this is
where fine-grained permissions for an already-existing user are set.

## Usage

1. Pick a user from the **User** dropdown — groups of checkboxes with the
   current permissions appear below.
2. Permissions are split into five sections:

| Section | What it controls |
|---|---|
| **Menu** | Access to main-menu sections (F1–F9) |
| **Modules** | Access to individual system modules/features |
| **Doc Types** | Which document types (Receiving, Expenditure, Cash/Bank, Orders, Selling, Workshop, Discount) the user can create/see |
| **Features** | Individual capabilities within modules |
| **Tools** | Which buttons on the Tools (F8) panel are available to the user |

3. Check/uncheck boxes, **Save**.

| Button | Action |
|---|---|
| **Save** | Save the selected user's permissions |
| **Select All** | Check every box at once |
| **Clear All** | Uncheck every box at once |
| **Close** | Close the window |

By default (if there's no explicit record for a user), access is
allowed; explicit restrictions need to be set manually.

The permissions are checked by the server, not just by hiding menu items
and buttons: if a user tries a forbidden action anyway, it's refused with
"Access denied" (for a document type — "Access to this document type is
denied"). Administrator-only operations (Mass Rollback, Special
Operations, system settings, imports, the log and so on) are refused for
other users with "Admin access required". The server applies changed
permissions immediately; the user's menus and buttons are rearranged at
their next sign-in.

When an administrator changes a user's password or access level (in
Tools → Users), every open session of that user ends at once — the user
has to sign in again.

# Main Menu

![Main Menu](../images/main_menu.png)

The top bar is the entry point to every section of the system. Always
visible once you're logged in.

## What's on screen

- **Logo and name** — on the left
- **Username** and the **Logout** button — on the right, to sign out
- **Section buttons** — a horizontal row, each with its own hotkey F1–F9

## Buttons

| Button | Key | What it opens |
|---|---|---|
| **Home** | F1 | The start screen |
| **Documents** | F2 | The list of all documents — receiving, expenditure, cash operations |
| **Orders** | F3 | Customer orders |
| **Projects** | F4 | Supplier orders |
| **Reports** | F5 | Reports |
| **Point of Sale** | F6 | Retail sale register |
| **History** | F7 | Change history for items and documents |
| **Tools** | F8 | Utility functions — reservation, placement, specifications, etc. |
| **Directory** | F9 | Reference tables |

The active section is highlighted. Switching sections — click the button
or use the hotkey from anywhere on screen.

## Login screen

Before you sign in, the start screen shows the logo and the **Access**
button. **Access** opens the sign-in window: **Username**, **Password**,
**Sign In** (or Enter) and **Cancel**.

The **⚙ Settings** button in the top-right corner opens the **[604]
Settings** window with four switchers. The choice is remembered in this
browser and applied immediately, without reloading (except the language);
**Close** or Esc closes the window:

| Switcher | Options | Default |
|---|---|---|
| **Theme** (colors) | Modern / Terminal / Warm / Linear | Modern |
| **Density** (size of buttons, fields, table rows) | Compact / Normal / Comfortable | Compact |
| **Shape** (corners of buttons, tabs, fields and windows) | Square / Rounded / Round | Round |
| **Language** | English / Русский / Français | English |

Changing the language reloads the page. The bottom corners show the database you're connected to and the build
number.

If the username or password is wrong, a "Login failed" message appears.
After 8 failed attempts for the same username (or 30 from the same network
address) within 15 minutes, signing in is temporarily blocked: the
message says "Too many failed attempts. Try again in 15 minutes".

## Session

Your session ends by itself after **2 hours without any activity**, and
in any case **12 hours after signing in**. When that happens, the
"Session expired" message appears, every open window closes and you're
back at the login screen — changes that weren't saved are lost, so save
long-running work before leaving it. **Logout** also closes every open
window.

If an administrator changes your password or access level, all your open
sessions end immediately — you'll need to sign in again.

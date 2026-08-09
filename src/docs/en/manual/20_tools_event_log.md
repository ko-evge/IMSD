# Tools → Events (Event Log)

![Event Log](../images/tools_events.png)

Automatic-notification rules (e.g. "an item's stock fell below a
threshold") and a log of events that already fired. Two sections on
separate tabs.

## Events tab — the log

A list of fired events: date, item, company, operation type, order
number, expected/actual value, status (⏳ Open / ✅ Done).

| Element | Action |
|---|---|
| **Check Now** | Check every active rule right now (don't wait for the scheduled run) |
| **Filter ▾** | All / Open only / By Company / By Item — narrow the event list |

## Rules tab — rules

A list of configured notification rules: company, item, warehouse,
operation, threshold, check period, next check date, effective period
(start/end), whether it's active.

| Button | Action |
|---|---|
| **Add Rule** | Create a new rule: company/item/warehouse/operation (all optional — searched via the reference table), a quantity threshold, a check period in the format `W;2;6` (weekly on Mon+Fri) or `M;1;15` (monthly on the 1st and 15th), start/end dates |
| **Close Rule** | Close (deactivate) the selected rule |
| **Delete Rule** | Delete the rule entirely |
| **Close** | Close the window |

The period format `W;N;D1,D2` — by day of the week (numbered the Delphi
way: 1=Sunday…7=Saturday, so in the example above `W;2;6` means
Monday+Friday, not 2 and 6 in the usual ISO numbering); `M;N;D1,D2` — by
day of the month. An empty period field means the rule is one-time
(checked once).

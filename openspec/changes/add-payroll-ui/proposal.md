## Why

The payroll figures are consumed by a person deciding what to pay, and today
that person works in a spreadsheet. A JSON endpoint alone does not replace it:
they need to see the whole team at once, sort by the column they are questioning,
and check what the calculation left out before trusting the totals.

## What Changes

- One screen listing every developer with their tasks, points, piece amount,
  fixed salary, total, active days and commit count, plus the period totals.
- Any column sortable in either direction, so the reader can order by total to
  see the largest payouts or by name to find a person.
- The exclusion report shown on the same screen, grouped by reason with counts
  and the money withheld, expandable to the individual records.
- The reported month selectable, so the screen is not pinned to one period.

### Ambiguities this change resolves

| Ambiguity | Decision |
| --- | --- |
| Whether excluded records get their own screen | No. They sit under the table on the same screen — hiding them behind navigation contradicts their being the first thing read |
| What the table sorts by initially | Total, descending: the largest payouts are what get checked first |
| Whether the client recomputes any figures | No. Every number is rendered as the API supplied it, so the screen and the endpoint cannot disagree |
| How much design | Minimum that stays readable: numbers right-aligned in a monospace face so columns of money can be compared down the column |

## Capabilities

### New Capabilities

- `payroll-screen`: what the payroll screen displays, how it can be reordered,
  and how it presents withheld records.

### Modified Capabilities

None.

## Impact

- **New**: `frontend/app/page.tsx`, a table component, an exclusion panel, a
  month selector, and a typed API client.
- **Depends on**: the response contract from `add-payroll-calculation` and
  `add-exclusion-reporting`.
- **Config**: the API base URL comes from the environment so the screen works
  both locally and in containers.
- **Out of scope**: authentication, a design system, charts, and any editing —
  the screen is read-only.

## Why

Developer payouts — a monthly fixed salary plus a piece rate for closed tasks — are
computed by hand in a spreadsheet, and the spreadsheet gets them wrong. A wrong
number means someone was underpaid or overpaid, so the calculation needs to be
mechanical, repeatable and inspectable.

The arithmetic is trivial. The risk lives in the input: `tasks.json` and
`commits.json` contain records that must not be counted, and the assignment
deliberately does not enumerate them. Deciding what to drop, and being able to
show why, is the actual deliverable.

## What Changes

- New HTTP endpoint `GET /api/payroll?month=YYYY-MM` returning, for the requested
  month: `totals`, a `developers` array, and an `excluded` report.
- Piece rate fixed at $25 per story point of tasks closed inside the month.
  A task counts as closed when its status is `Done` or `Closed` **and** its
  `resolvedAt` falls inside the period.
- Tasks with status `Rejected` or `Duplicate` are never paid.
- A task with no usable estimate is imputed from the median estimate of its task
  type; the imputation is reported, never silent.
- Per-developer activity: `activeDays` (distinct calendar days with commits) and
  `commits`, matched from git login to tracker name via `devs.json`.
- Records excluded from the calculation are reported by machine-readable reason
  code together with the money that exclusion withheld.

### Ambiguities this change resolves

The assignment states the rules "rigidly" but leaves these underdetermined. Each
is decided here and each decision is observable in the API response:

| Ambiguity | Decision |
| --- | --- |
| Timezone of `resolvedAt` / commit `date` | Normalise to UTC; period is the half-open interval `[YYYY-MM-01T00:00:00Z, next-month-01T00:00:00Z)` |
| Population the median is taken over | Every task in the dataset carrying a usable estimate, grouped by `type`, regardless of status or period |
| Median of an even-sized population | Mean of the two central values, kept fractional; only money is rounded, once, at the end |
| Task type with no estimated task at all | Not payable — excluded as `no_median_for_type` |
| `Done` with `resolvedAt: null` | Excluded as `resolved_at_missing`; `inProgressAt` is not used as a substitute |
| Status casing and stray whitespace | Compared in normalised form, so `done` and `Done ` still count |
| Assignee that matches no developer | Excluded as `assignee_unknown` rather than silently dropped |
| Developer with no tasks and no commits | Still listed, still paid the fixed salary |
| `resolvedAt` earlier than `inProgressAt` | Still paid, but reported as a warning — refusing to pay over a bad timestamp underpays a real person |
| Estimate that is negative, zero or absent | Treated as absent, so the median applies; the substitution is reported |
| `month` outside the sample data | Accepted; any valid `YYYY-MM` is computed. Malformed input is rejected with 400 |
| Rounding | Money to cents at the final step; story points stay fractional |

## Capabilities

### New Capabilities

- `payroll-calculation`: how a month's payout is derived — period boundaries,
  which tasks are payable, estimate imputation, active days, and the totals and
  per-developer figures exposed by `GET /api/payroll`.

### Modified Capabilities

None — this is the first capability in the project.

## Impact

- **New**: `src/Payroll/` (framework-free calculation), `src/Dto/`,
  `src/Repository/JsonDataSource.php`, `src/Controller/PayrollController.php`.
- **API**: introduces `GET /api/payroll`. No existing consumer to break.
- **Data**: reads `devs.json`, `tasks.json`, `commits.json` from a configurable
  directory. No database, no writes, no migrations.
- **Config**: `app.data_dir` and `app.rate_per_point` become container
  parameters rather than constants, so the rate and the dataset can change
  without touching calculation code.
- **Out of scope**: the shape of the `excluded` payload is specified separately
  in `add-exclusion-reporting`; the screen is specified in `add-payroll-ui`.

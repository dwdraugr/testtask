## Why

The assignment says the `excluded` field is what gets looked at first. That makes
it the primary output, not a diagnostic: it is how a reviewer checks that the
calculator dropped the right records and only those.

A bare count cannot serve that purpose. "11 tasks excluded" is unfalsifiable —
it neither proves the right ones were dropped nor shows what dropping them cost.
`add-payroll-calculation` decides which records are unusable; this change decides
how that decision is made auditable.

## What Changes

- The payroll response reports withheld records grouped by machine-readable
  reason code, each group carrying a count, the money that group withheld, and
  the individual records with enough detail to check the decision by hand.
- Three distinct report sections, because they answer three different questions:
  - `excluded` — records that did not reach the calculation at all.
  - `imputed` — payable tasks whose estimate was substituted from a median.
  - `warnings` — records that were paid despite looking wrong.
- A fixed vocabulary of reason codes, so the report can be asserted in tests and
  read by a machine, not just by a person.

### Ambiguities this change resolves

| Ambiguity | Decision |
| --- | --- |
| Format of `excluded` — left to the implementer by the assignment | Grouped by reason code, each group carrying `count`, monetary `impact`, and the offending records |
| Whether an imputed estimate counts as "excluded" | No. The task was paid; it belongs in `imputed`, not in a field meaning "did not count" |
| Whether a suspicious-but-paid record counts as "excluded" | No. It belongs in `warnings`; mixing it in would make `excluded` mean two things |
| Whether the report shows money | Yes. Withholding a record withholds an amount, and that amount is the reason the report exists |

## Capabilities

### New Capabilities

- `exclusion-reporting`: the structure, vocabulary and guarantees of the
  `excluded`, `imputed` and `warnings` sections of the payroll response.

### Modified Capabilities

None. `payroll-calculation` decides *what* is excluded and already states that
excluded records are reported; this capability defines *how* that report is
shaped. Neither changes the other's requirements.

## Impact

- **API**: adds `excluded`, `imputed` and `warnings` to the `GET /api/payroll`
  response body. Additive; nothing existing changes shape.
- **New**: `src/Payroll/ExclusionLog.php` and the reason-code vocabulary.
- **Tests**: the dirty-data test asserts against the exact set of reason codes
  and counts, so a record silently changing category fails the build.
- **Depends on**: `add-payroll-calculation` for the decisions being reported.

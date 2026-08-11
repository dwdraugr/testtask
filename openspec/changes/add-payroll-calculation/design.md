## Context

See proposal.md — Why. Two constraints shape the approach beyond the domain rules.

First, the real `devs.json` / `tasks.json` / `commits.json` were never supplied.
The project therefore needs a synthetic dataset carrying the same class of
defects the assignment hints at, and a code layout where swapping in the real
files changes no code.

Second, phpstan runs at level 10 with 100% type coverage. `json_decode` yields
`mixed`, and `mixed` cannot cross a function boundary under those settings. That
constraint is not an obstacle here — it forces exactly the input validation the
task is really about.

## Goals / Non-Goals

**Goals:**

- Calculation code that runs without the Symfony kernel, so the rules can be
  unit-tested directly against small fixtures.
- One place that decides whether a record is usable, one place that records why
  it was not.
- A dataset whose expected result is known independently of the implementation,
  so a test can assert exact figures rather than whatever the code happens to
  produce.

**Non-Goals:**

- The wire format of `excluded` — specified in `add-exclusion-reporting`.
- Any persistence layer. The three JSON files are the database.
- Performance work. The datasets are hundreds of records; clarity wins.

## Decisions

### Hydrate JSON into typed objects at the boundary

`JsonDataSource` decodes each file and converts every record into a typed
object, checking each field's presence and type as it goes. Nothing downstream
ever sees an array of `mixed`.

The alternative — passing decoded arrays around and checking fields where they
are used — spreads validation across the calculation and makes "was this record
usable?" unanswerable in one place. It also cannot satisfy the type-coverage
gate without casts that would defeat the point.

A record that fails hydration becomes an exclusion rather than an exception. A
single malformed row must not deny an entire team its payroll.

### Half-open period, UTC, computed from the request

`Period` turns `YYYY-MM` into `[start, end)` in UTC and answers `contains()`.
Half-open removes the "is the last second inclusive?" question entirely: there
is no last instant to argue about, and no leap-second or millisecond edge.

Deriving the period from the request rather than hard-coding July 2026 costs
nothing and makes the boundary behaviour testable from both sides — the same
code path proves that 1 July is in and 1 August is out.

### Imputation is a reported substitution, not a silent default

`EstimateResolver` computes medians per type once, then answers "what does this
task's estimate resolve to, and did that require substituting?". The caller
records the substitution.

Treating zero and negative estimates as missing rather than excluding those
tasks is a deliberate bias: an implausible estimate is a data-entry defect, and
refusing to pay is a worse failure than paying the type's median. The same bias
drives keeping tasks whose `resolvedAt` precedes `inProgressAt` — they are paid
and flagged. Underpaying a real person on the strength of a bad timestamp is the
expensive mistake.

### Exclusions accumulate in one log, passed through the calculation

`ExclusionLog` collects three kinds of entry — excluded, imputed, warned — each
carrying a reason code, the record's identifier, and enough detail to check the
decision by hand. Filters write to it; the calculator reads it once at the end.

The alternative, returning exclusions up through every call, would thread a
second return value through the whole calculation for a report that is
write-only until the response is assembled.

### Normalisation lives in one directory

`DeveloperDirectory` owns name and login normalisation and exposes lookups.
Matching rules stated in two places drift; `ё`/`е` folding in particular is the
kind of rule that gets fixed in one lookup and forgotten in the other.

### Deterministic generator plus a written ground truth

`bin/generate-fixtures.php` seeds its randomness from a constant, so the dataset
is reproducible. Alongside it, `data/GROUND_TRUTH.md` records what defects were
planted, how many of each, and the expected totals.

That document is derived from the generator's intent, not from running the
calculator. A test asserting against numbers the calculator produced would pass
no matter what the calculator did.

Unit tests use their own small fixtures under `tests/fixtures/`, independent of
`data/`, so that replacing the synthetic dataset with the real files leaves the
test suite intact.

## Risks / Trade-offs

- **The synthetic dataset may not contain the defect the real data hides.** →
  The exclusion mechanism is generic: adding a reason code is a filter and a
  constant, not a redesign. `GROUND_TRUTH.md` states plainly that the data is
  synthetic so no reviewer mistakes it for the supplied dataset.

- **UTC normalisation may not match the employer's intent.** If they meant local
  time, tasks near midnight on 1 and 31 July move. → The decision is stated in
  the README and listed among the open questions, and `Period` is the only place
  that would change.

- **Median over the whole dataset rather than the period.** A literal reading of
  the assignment; a different reading would change imputed points. → Isolated in
  `EstimateResolver`; every imputation is reported, so the effect on the payout
  is visible rather than buried.

- **Paying tasks flagged with inconsistent dates could overpay** if such a
  timestamp indicates a genuinely mis-filed task. → Reported as a warning so a
  human can review, rather than being silently paid or silently dropped.

## Open Questions

None that affect this change. Questions for the assignment's author — timezone,
median population, treatment of a departed developer's closed task — are decided
here, recorded in the README, and can be re-decided by changing one class each.

# Payroll

Monthly developer payout: a fixed salary plus $25 per story point closed in the month.
Replaces a spreadsheet that got it wrong.

The arithmetic is trivial. The risk is in the input — `tasks.json` and `commits.json`
contain records that must not be counted, and the assignment deliberately does not say
which. So the deliverable is not really a number, it is **a number you can check**: every
record kept out of the calculation is reported with its reason and with the money that
exclusion withheld.

---

## Run it

```bash
docker compose up --build      # both apps, no local PHP or Node needed
open http://localhost:3000
```

Or locally, with PHP 8.5 and Node 26:

```bash
make install
make audit     # ← start here, see below
make back      # API on :8000
make front     # screen on :3000
```

`make` on its own lists every target.

### `make audit` first

It prints four notes and five warnings on the sample data; abridged, the two
worth reading are:

```
 WARN   unknown_status  Some tasks carry a status the rules do not recognise.
    "Won't Fix" — 1 tasks, currently unpaid

 WARN   implausible_estimate  1 task(s) carry an estimate far above the median for
                              their type. They are paid in full, because no rule caps one.
    PAY-ESTIMATE-LARGE — 999 points against a 5 median for "Task", worth $24,975.00

 [OK] 0 error(s), 5 warning(s), 4 note(s) — nothing fatal.
```

On data nobody has seen before, this is the command worth running before believing any
figure. It answers the question underneath the payroll: *did we read these files the way
their author meant them?* It exits non-zero when the answer is probably no.

The failure it exists for: an export that calls the estimate `effort`. Nothing errors —
every task simply reads as unestimated and the piece rate quietly vanishes. The audit
names the fields nothing reads, so a silent wrong number becomes a sentence:

```
 ERROR  field_never_found No task carries a "estimate" field under any name we
                          accept, so every task is treated as if it had none.
    names we would have accepted: estimate, storyPoints, story_points, points, sp, estimation
    unread keys present in tasks.json: effort

 ERROR  no_estimates No task carries a usable estimate. There is no median to
                     impute from, so every task will be unpaid and the piece rate
                     will be zero for everyone.
```

Two errors, from two independent checks: one names the field, the other names the
consequence.

---

## The data is synthetic

**The three source files were never supplied with the assignment.** `backend/data/`
holds a generated dataset carrying 80 deliberately planted defects, so the exclusion
rules could be built and demonstrated against known cases. `backend/data/GROUND_TRUTH.md`
lists every one of them and the figures they should produce.

Dropping in real files needs no code change:

```bash
cp /path/to/real/*.json backend/data/
make audit
```

Field names are matched through a table of plausible synonyms — `storyPoints`,
`story_points`, `closed_at`, `gitLogin` and so on — so a differently-named export is read
rather than silently seen as empty. Every accommodation is announced in the audit,
because "it works" and "it works because we read `story_points`" are different statements.

---

## The API

`GET /api/payroll?month=YYYY-MM`

```jsonc
{
  "month": "2026-07",
  "totals":     { "tasks": 72, "points": 1409, "piece": 35225, "fixed": 24200, "total": 59425 },
  "developers": [ { "name": "…", "tasks": 23, "points": 1115.5, "piece": 27887.5,
                    "fixed": 4000, "total": 31887.5, "activeDays": 21, "commits": 35 } ],
  "excluded":   { /* below */ },
  "imputed":    [ { "id": "PAY-77", "type": "Bug", "median": 2.5 } ],
  "warnings":   [ { "id": "PAY-91", "code": "resolved_before_started", "detail": "…" } ]
}
```

A malformed month is `400`. Unreadable data files are `500` — not `400`, which would send
the caller looking for a mistake in their own query.

### `excluded`

Grouped by reason, each group carrying what it withheld:

```jsonc
{
  "totalCount": 73,
  "tasks": {
    "count": 42,
    "reasons": [{
      "code": "resolved_outside_period",
      "title": "Closed outside the period",
      "count": 17,
      "impact": { "points": 100, "amount": 2500 },
      "items": [{ "id": "PAY-104", "subject": "Иван Петров",
                  "detail": "resolvedAt = 2026-08-01T00:00:00+00:00" }]
    }]
  },
  "commits": { "count": 31, "reasons": [ /* same shape, no impact */ ] }
}
```

Four decisions in that shape, each with a reason:

- **Grouped by code, not a flat list.** Nine codes and their counts can be scanned in
  seconds; only the group that looks wrong needs opening.
- **The money is the point.** "3 tasks excluded" cannot be argued with. "$325 withheld
  because they closed in June" can. Commit groups carry no amount — commits do not affect
  pay, and reporting `$0` would read as "these were worthless" rather than "money is not
  the axis here".
- **One code per record.** A task can break several rules at once; it is reported under
  the first one, so group counts sum to the total with nothing double-counted. The order
  rules are applied is therefore part of the contract, not an accident.
- **`excluded` means strictly "did not count".** Substituted estimates go in `imputed`
  and suspicious-but-paid records in `warnings`. Folding them in would put paid records
  under a heading that says they were not — and the field a reviewer reads first should
  not need a caveat.

Reason codes are a closed set: `status_rejected_or_duplicate`, `status_not_closed`,
`resolved_outside_period`, `resolved_at_missing`, `assignee_missing`, `assignee_unknown`,
`duplicate_key`, `no_median_for_type`, `malformed_record` for tasks; `outside_period`,
`author_unknown`, `bot_author`, `merge_commit`, `duplicate_sha`, `malformed_record` for
commits.

---

## Decisions the assignment left open

The rules are stated "rigidly", but these were underdetermined. Each is decided here,
each is visible in the response, and each is isolated in one class so a different ruling
is a small change.

| Question | Decision | Why |
| --- | --- | --- |
| Timezone of `resolvedAt` and commit dates | Normalised to UTC; period is the half-open interval `[2026-07-01T00:00Z, 2026-08-01T00:00Z)` | Half-open removes the "is the last second included?" argument entirely — there is no last instant to argue about |
| Population the median is drawn from | Every task in the dataset with a usable estimate, grouped by type, regardless of status or period | The literal reading of rule 4. A narrower one is defensible; it would change what people are paid, so it is stated rather than assumed |
| Median of an even population | Mean of the two central values, **not rounded** | 2.5 points is $62.50. Rounding points instead of money loses half a point per task |
| Type with no estimated task at all | Not payable — `no_median_for_type` | Nothing defensible to pay, and nothing defensible to claim it was worth: the group reports `$0` impact rather than inventing one |
| `Done` with `resolvedAt: null` | Excluded — `resolved_at_missing` | `inProgressAt` is not a resolution date; using it would be a guess dressed as a rule |
| Status casing and stray whitespace | Compared normalised, so `done` and `"Done "` still count | A trailing space is not a business decision |
| Assignee matching | Trim, collapse whitespace, casefold, treat `ё` and `е` as the same letter | Keyboards and trackers disagree about `ё`; a person should not lose a payment over it |
| Assignee matching nobody | Excluded and **named exactly as written** | A misspelling in the roster is only visible if the string is quoted, not normalised |
| Developer with no tasks and no commits | Still listed, still paid their salary | A report that drops them is wrong in the most expensive direction |
| `resolvedAt` earlier than `inProgressAt` | **Paid**, and reported in `warnings` | Refusing to pay over a bad timestamp underpays a real person for work that was done. The cheaper mistake is to pay and flag |
| Estimate that is zero, negative or non-numeric | Treated as absent, so the median applies; the substitution is reported | A `0` is a data-entry defect, not a claim the work was free |
| An implausibly large estimate | **Paid in full**, and flagged by the audit with its cost | No rule caps an estimate. Capping it would be inventing one; saying `999 points, worth $24,975` lets whoever signs the payment decide |
| Repeated task key | The payable record counts, later ones are `duplicate_key`; file order only breaks ties | Paying both double-counts, but taking whichever came first pays nothing for a task closed in June, reopened, and closed again in July |
| Keys, hashes and task types differing only in case | Folded, like statuses and names | `PAY-1` and `pay-1` are one task; paying twice leaves nothing in `excluded` to notice |
| A roster naming the same person twice | Refused outright | Merging assumes they are one person, keeping both assumes they are two; either guess pays the wrong amount silently |
| Timestamps | Must start with an ISO date, and are anchored in UTC when they carry no offset | `01/07/2026` is read in US order and `yesterday` resolves against the clock; without the UTC anchor the same file pays differently on different machines |
| Arbitrary months | Any valid `YYYY-MM` is computed | The same code path then proves 1 July is inside and 1 August is not |
| Rounding | Money to cents once, at the end; points stay fractional | |

### Questions for whoever wrote the assignment

Answering any of these differently changes what people are paid, so they are worth
asking rather than guessing twice:

1. Is UTC the intended clock, or the team's local time? Tasks closed near midnight on the
   1st and 31st move.
2. Should the median be drawn from the whole dataset or only the reporting month?
3. Should a task closed by someone who has left the company still be paid?
4. Should there be a sanity ceiling on an estimate? One task in the sample is worth
   $24,975 on its own.
5. `Won't Fix` and similar statuses currently fall through to unpaid. Is that right?

---

## How the figures are checked

The hard part of testing this is circular: the same person writes both the defects and
the filters that catch them, so a test built on that proves only self-consistency. Three
independent legs break the circle.

| Leg | Proves | Blind to |
| --- | --- | --- |
| **Spec scenarios** — every figure worked out by hand from the assignment text | the rules were understood correctly | a mistake in the assignment itself |
| **Catalogue vs calculator** — 80 planted defects, expectations written from the catalogue and never read back from the output | the filters implement the catalogue | a defect class nobody thought of |
| **Invariants + fuzzing** — properties that hold for any input at all | no record ever disappears quietly | a wrong-but-consistent classification |

The load-bearing invariant is conservation: every record either counts or is reported.
A defect class nobody anticipated still cannot make one vanish — and if it does,
conservation fails without anyone having had to predict it.

**Each leg was checked by sabotage**, because a test that does not fail when the code
breaks is decoration:

- rounding the median → the hand-written scenario failed (`8.0 ≠ 7.5`) and so did the
  catalogue comparison;
- making the calculator silently drop tasks → the fuzzer caught it and **shrank 300
  records to one**;
- renaming `estimate` to `effort` across the dataset → the audit exited non-zero and
  named the field.

The fuzzer earned its keep during development: it found that the exclusion report
depended on the order records arrived in. It is now canonically sorted, so two runs of
the same data diff cleanly.

```bash
make test    # 84 backend, 34 frontend
make lint    # phpstan level 10, php-cs-fixer; tsc, eslint strictTypeChecked, prettier, knip
```

---

## Layout

The backend directories are named after the stages, in the order a reader meets
them:

```
backend/src/
  Reader/       files → records; the only boundary against unchecked input
  Record/       what a task, a commit and a developer are
  Payroll/      the rules — no framework dependency, testable without a kernel
    Exclusion/    the vocabulary of "did not count", and the log that fills it
  Response/     the shape of the answer
  Audit/        a different question: do these files mean what we think?
  Fixtures/     the defect catalogue and the generator behind data/
backend/data/   devs.json, tasks.json, commits.json + GROUND_TRUTH.md

frontend/
  lib/payroll.ts    response types and the validation that earns them
  lib/sort.ts       sorting as a pure function, tested without a DOM
  lib/format.ts     money always to the cent, points only when they have one
  components/       the table and the exclusion panel

openspec/changes/   what was proposed, and why, before it was built
```

Start at `Payroll/PayrollCalculator.php` — its `calculate()` is thirty-odd lines
that name every rule the calculation applies, in order.

Two things the code does deliberately, that are easy to mistake for oversights:

- **The screen never sums a column.** Every figure is rendered as the API supplied it.
  Recomputing totals in the browser would reintroduce precisely what this replaces: two
  implementations of one rule that can disagree.
- **The response is validated, not cast.** `as PayrollResponse` would compile and would
  be a lie — a renamed backend field arrives as `undefined` and renders as a convincing
  zero. Every field is checked, including `impact`: absent is legitimate (commit groups
  carry no money), but present-and-reshaped throws rather than silently dropping the
  figure the report is built around.

## Notes on the stack

PHP 8.5 / Symfony 8.1, TypeScript 6 / Next.js 16. Three constraints worth recording:

- **phpmd is absent.** Its parser caps at `symfony/dependency-injection ^7` and dies on
  Symfony 8. Its rulesets moved into phpstan extensions — cognitive complexity, dead
  code, cleancode — and the replacement was verified against a deliberately messy file.
- **ESLint 9, not 10.** `eslint-config-next` still depends on plugins capped at `^9`.
- **TypeScript 6.0.3, not 7.** `typescript-eslint` caps at `<6.1`, and type-aware linting
  is the whole point of the setup. Splitting the versions is not possible: `typescript` is
  a peer dependency, so npm resolves exactly one copy.

Out of scope by instruction: authentication, deployment, database, design system, charts,
CI.

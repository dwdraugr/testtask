## Context

See proposal.md — Why. The report's shape is unconstrained by the assignment,
which asks only that the field exist and says it gets read first. So the design
question is not "what does the format require" but "what would let a reviewer
falsify the calculation in a couple of minutes".

## Goals / Non-Goals

**Goals:**

- Let a reviewer check a specific decision without opening the source files.
- Let a test assert the exact set of exclusions, so a record quietly changing
  category breaks the build.
- Keep `excluded` meaning one thing.

**Non-Goals:**

- Deciding which records are unusable — that is `payroll-calculation`.
- Rendering. How the panel displays this is `add-payroll-ui`.

## Decisions

### Three sections, not one list with a severity field

`excluded`, `imputed` and `warnings` answer different questions: what was not
paid, what was paid on a guessed estimate, what was paid despite looking wrong.

A single list with a severity flag would be less code and worse. `excluded`
would then contain records that *were* paid, and a reader checking "what did we
withhold?" would have to filter before trusting the count. The field the
reviewer reads first should not need a caveat.

### Group by reason, carry the money

Each group reports its code, count, monetary impact and members. Grouping is
what makes the report scannable: a reviewer reads nine codes and their counts,
and only opens the group that looks wrong.

Carrying money in the group is what makes it *matter* — the assignment's own
framing is that an error costs someone their pay. `resolved_outside_period: 3
tasks, $325 withheld` is a statement that can be checked and argued with;
`3 tasks excluded` is not.

Commit groups carry no money because commits do not affect pay. Reporting `$0`
against them would invite the reading that those commits were worth nothing,
rather than that money is not the relevant axis.

### One code per record, resolved by first match

A task can violate several rules at once. Reporting it once, under the first
rule that rejected it, keeps counts summable: the totals across groups equal the
number of withheld records, with no double counting to explain.

The order filters run in therefore becomes part of the contract — cheap
structural checks (malformed, missing assignee) before semantic ones (status,
period) — so the reported reason is the most fundamental one, not an accident of
evaluation order.

### Impact is zero when the estimate could not be resolved

A task excluded as `malformed_record` or `no_median_for_type` has no defensible
point value. Reporting zero impact is honest; inventing one would put a number
in the report that no rule produced.

### Reason codes are stable identifiers, titles are prose

Tests assert on codes. Titles exist for the UI and can be reworded freely. Had
tests keyed on human-readable strings, improving a message would break the
build, and the pressure would be to leave messages bad.

## Risks / Trade-offs

- **The vocabulary may prove incomplete against the real dataset.** → Codes are
  a closed set in one place; adding one is a constant plus a filter branch. The
  structure does not change.

- **First-match reporting hides secondary reasons.** A task that is both
  Rejected and out of period reports only one. → Accepted deliberately: summable
  counts are worth more than exhaustive classification, and the record's own
  fields are in the entry, so the reviewer can see the rest.

- **Listing every excluded record could grow large.** → For datasets of this
  size it stays readable, and truncating would defeat the point. If it ever
  needs bounding, the count would have to stay exact while the member list
  truncates, and the truncation would have to be stated in the payload rather
  than silent.

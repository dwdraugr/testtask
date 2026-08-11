## Purpose

Defines how the payroll response accounts for records it did not pay, estimates
it substituted, and records it paid despite suspicion, so that a reviewer can
confirm the calculator dropped exactly the right records and see what each
decision cost.

## ADDED Requirements

### Requirement: Exclusion report structure

The payroll response SHALL carry an `excluded` section reporting every record
that did not reach the calculation. It SHALL separate tasks from commits, and
within each SHALL group records by reason code. Every group SHALL carry the
reason code, a human-readable title, the number of records in it, and the list
of those records. A group SHALL NOT appear when it holds no records.

#### Scenario: Records withheld for several reasons

- **WHEN** a month's data contains tasks withheld for three different reasons
- **THEN** `excluded.tasks` contains exactly three groups, one per reason code,
  and each reports its own count

#### Scenario: Nothing withheld

- **WHEN** every record in a month is usable
- **THEN** `excluded` reports a total of zero and contains no groups

#### Scenario: Counts agree with contents

- **WHEN** any month is requested
- **THEN** each group's count equals the number of records it lists, and the
  reported total equals the sum of all group counts

### Requirement: Monetary impact of an exclusion

Every group of excluded tasks SHALL report the story points and the money that
withholding those records kept out of the payout, valued at the same rate the
calculation uses. Groups of excluded commits SHALL NOT report a monetary impact,
because commits do not affect pay.

#### Scenario: Withheld tasks report what they would have cost

- **WHEN** three tasks totalling 13 story points are withheld for one reason
- **THEN** that group reports 13 points and $325.00 of impact

#### Scenario: Task withheld before an estimate could be resolved

- **WHEN** a task is withheld for a reason that prevents resolving its estimate
- **THEN** the group reports zero monetary impact rather than guessing an amount

#### Scenario: Commit groups carry no money

- **WHEN** commits are withheld
- **THEN** their groups report a count but no monetary impact

### Requirement: Identifying an excluded record

Every excluded record SHALL be identifiable and its exclusion checkable without
consulting the source files: a task SHALL be reported with its key and its
assignee as written in the source, a commit with its hash and its author as
written in the source, and each SHALL carry the specific value that triggered
the exclusion.

#### Scenario: Task outside the period

- **WHEN** a task is withheld because it resolved outside the period
- **THEN** its entry names the task key and shows the `resolvedAt` that placed
  it outside

#### Scenario: Unknown assignee

- **WHEN** a task is withheld because its assignee matches no developer
- **THEN** its entry shows the assignee string exactly as the source recorded
  it, so a misspelling in the roster is visible

#### Scenario: Automated commit

- **WHEN** a commit is withheld because its author is an automation account
- **THEN** its entry shows the hash and the author string that identified it

### Requirement: Reason code vocabulary

Reason codes SHALL be drawn from a fixed vocabulary and SHALL be stable
identifiers rather than prose. Tasks SHALL use: `status_rejected_or_duplicate`,
`status_not_closed`, `resolved_outside_period`, `resolved_at_missing`,
`assignee_missing`, `assignee_unknown`, `duplicate_key`, `no_median_for_type`,
`malformed_record`. Commits SHALL use: `outside_period`, `author_unknown`,
`bot_author`, `merge_commit`, `duplicate_sha`, `malformed_record`. Each record
SHALL be reported under exactly one code.

#### Scenario: One code per record

- **WHEN** a task is both `Rejected` and resolved outside the period
- **THEN** it appears exactly once in the report, under a single reason code

#### Scenario: Codes are machine-readable

- **WHEN** a test asserts the set of reason codes present for a fixture
- **THEN** the assertion depends only on the codes, not on the titles, which may
  be reworded without breaking it

### Requirement: Imputed estimates reported separately

Payable tasks whose estimate was substituted from a median SHALL be reported in
an `imputed` section, never in `excluded`. Each entry SHALL name the task, its
type, and the value substituted.

#### Scenario: Task paid on a substituted estimate

- **WHEN** a payable task with no estimate is paid using its type's median
- **THEN** it appears in `imputed` with that median, and does not appear in
  `excluded`

#### Scenario: Imputed tasks still count towards pay

- **WHEN** a task appears in `imputed`
- **THEN** its points are included in its developer's total, and the imputed
  points are visible in the report

### Requirement: Warnings for records paid despite suspicion

Records that were paid but whose data looks inconsistent SHALL be reported in a
`warnings` section with a reason code and the detail that raised the concern.
They SHALL NOT appear in `excluded`, because they did reach the calculation.

#### Scenario: Task resolved before it started

- **WHEN** a payable task has `resolvedAt` earlier than `inProgressAt`
- **THEN** it is paid, and appears in `warnings` showing both timestamps

#### Scenario: Warnings do not reduce the payout

- **WHEN** a month produces warnings
- **THEN** the totals are unchanged by their presence

## Purpose

Defines how a developer's monthly payout is derived from tracker tasks, git
commits and a roster of fixed salaries, so that the same inputs always produce
the same figures and every number on the payslip can be traced back to the
records that produced it.

## ADDED Requirements

### Requirement: Reporting period boundaries

The system SHALL treat a reporting month as the half-open UTC interval starting
at the first instant of that month and ending at the first instant of the next
month. All timestamps in the source data SHALL be normalised to UTC before
comparison, so that an offset written in the record cannot move a task into or
out of the period.

#### Scenario: Task resolved at the first instant of the month

- **WHEN** a payable task has `resolvedAt` equal to `2026-07-01T00:00:00Z`
- **THEN** the task is included in the July 2026 calculation

#### Scenario: Task resolved at the last second of the month

- **WHEN** a payable task has `resolvedAt` equal to `2026-07-31T23:59:59Z`
- **THEN** the task is included in the July 2026 calculation

#### Scenario: Task resolved at the first instant of the next month

- **WHEN** a payable task has `resolvedAt` equal to `2026-08-01T00:00:00Z`
- **THEN** the task is excluded from the July 2026 calculation

#### Scenario: Timestamp carrying a non-UTC offset

- **WHEN** a payable task has `resolvedAt` equal to `2026-08-01T01:30:00+03:00`
- **THEN** the task is included in the July 2026 calculation, because that
  instant is `2026-07-31T22:30:00Z`

### Requirement: Payable tasks

The system SHALL count a task towards a developer's piece rate only when its
status is `Done` or `Closed`, its `resolvedAt` falls inside the period, and its
assignee resolves to a developer in the roster. Statuses SHALL be compared after
trimming surrounding whitespace and ignoring letter case. Tasks with status
`Rejected` or `Duplicate` SHALL never be paid, regardless of when they resolved.

#### Scenario: Status written in a different case

- **WHEN** a task has status `done` and resolves inside the period
- **THEN** the task is paid, exactly as if the status had read `Done`

#### Scenario: Rejected task resolved inside the period

- **WHEN** a task has status `Rejected` and `resolvedAt` inside the period
- **THEN** the task is not paid and is reported as excluded

#### Scenario: Task still in progress

- **WHEN** a task has status `In Progress`
- **THEN** the task is not paid and is reported as excluded

#### Scenario: Closed task without a resolution timestamp

- **WHEN** a task has status `Done` and `resolvedAt` is null
- **THEN** the task is not paid and is reported as excluded, and `inProgressAt`
  is not used as a substitute

### Requirement: Piece rate

The system SHALL pay $25 for each story point of every payable task. A
developer's piece amount SHALL equal the sum of the estimates of their payable
tasks multiplied by the rate. Story points SHALL remain fractional through the
calculation, and monetary amounts SHALL be rounded to cents once, at the final
step.

#### Scenario: Developer with payable tasks

- **WHEN** a developer has payable tasks totalling 13 story points
- **THEN** their piece amount is $325.00

#### Scenario: Fractional points from an imputed estimate

- **WHEN** a developer's payable tasks total 10.5 story points
- **THEN** their piece amount is $262.50, rounded only at the end

### Requirement: Total payout

The system SHALL pay each developer their fixed monthly salary from the roster
plus their piece amount. Every developer in the roster SHALL appear in the
result, including those with no payable tasks and no commits.

#### Scenario: Developer with no activity

- **WHEN** a developer closed no tasks and authored no commits in the period
- **THEN** they appear in the result with zero tasks, zero points, zero piece
  amount, their full fixed salary, and a total equal to that salary

### Requirement: Estimate imputation

When a payable task carries no usable estimate, the system SHALL substitute the
median estimate of tasks sharing its type. An estimate SHALL be treated as
unusable when it is absent, not a number, zero, or negative. The median SHALL be
taken over every task in the dataset that carries a usable estimate, grouped by
type, regardless of that task's status or resolution date. For an even-sized
population the median SHALL be the mean of the two central values and SHALL NOT
be rounded. Every substitution SHALL be reported.

#### Scenario: Missing estimate imputed from an odd-sized population

- **WHEN** a payable task of type `Bug` has no estimate, and the estimated `Bug`
  tasks in the dataset are 1, 3 and 8 points
- **THEN** the task is paid as 3 points, and the substitution is reported

#### Scenario: Missing estimate imputed from an even-sized population

- **WHEN** a payable task of type `Task` has no estimate, and the estimated
  `Task` tasks in the dataset are 2, 3, 5 and 8 points
- **THEN** the task is paid as 4 points

#### Scenario: Even-sized population yielding a fractional median

- **WHEN** a payable task of type `Task` has no estimate, and the estimated
  `Task` tasks in the dataset are 2 and 3 points
- **THEN** the task is paid as 2.5 points, which contributes $62.50

#### Scenario: Negative estimate treated as missing

- **WHEN** a payable task carries an estimate of `-3`
- **THEN** the estimate is replaced by the median for its type and the
  substitution is reported

#### Scenario: Type with no estimated task anywhere in the dataset

- **WHEN** a payable task has no estimate and no task of its type carries a
  usable estimate
- **THEN** the task is not paid and is reported as excluded

### Requirement: Matching records to developers

The system SHALL match tasks to developers by the tracker name and commits by
the git login recorded in the roster. Both SHALL be matched after trimming,
collapsing internal whitespace and ignoring letter case, and tracker names SHALL
treat `ё` and `е` as equivalent. A record whose author or assignee matches no
developer SHALL be excluded rather than dropped silently.

#### Scenario: Tracker name differing by case and spacing

- **WHEN** a task is assigned to `иван  ПЕТРОВ` and the roster holds
  `Иван Петров`
- **THEN** the task counts towards Иван Петров

#### Scenario: Assignee absent from the roster

- **WHEN** a payable task is assigned to a person not in the roster
- **THEN** the task is not paid and is reported as excluded

#### Scenario: Task with no assignee

- **WHEN** a task has a null assignee
- **THEN** the task is not paid and is reported as excluded

### Requirement: Active days and commit count

The system SHALL report, per developer, the number of distinct UTC calendar days
inside the period on which they authored at least one counted commit, and the
number of counted commits. Commits authored outside the period, by an author
absent from the roster, by an automation account, or recording a merge SHALL NOT
be counted. A commit hash SHALL be counted at most once.

#### Scenario: Several commits on one day

- **WHEN** a developer authored four counted commits on 2026-07-14
- **THEN** that day contributes one active day and four commits

#### Scenario: Repeated commit hash

- **WHEN** the same commit hash appears twice in the source data
- **THEN** it is counted once and the duplicate is reported as excluded

#### Scenario: Automated commit

- **WHEN** a commit inside the period is authored by `dependabot[bot]`
- **THEN** it contributes neither an active day nor a commit, and is reported as
  excluded

#### Scenario: Merge commit

- **WHEN** a commit inside the period has a message beginning `Merge pull request`
- **THEN** it contributes neither an active day nor a commit, and is reported as
  excluded

#### Scenario: Activity does not affect pay

- **WHEN** a developer has active days but no payable tasks
- **THEN** their piece amount is zero and their total equals their fixed salary

### Requirement: Payroll endpoint

The system SHALL expose `GET /api/payroll` accepting a required `month`
parameter in `YYYY-MM` form, and SHALL respond with the period totals, the
per-developer figures and the exclusion report. Any well-formed month SHALL be
accepted, including months for which the dataset holds no activity. A malformed
or missing `month` SHALL be rejected with HTTP 400 and an explanatory message.

#### Scenario: Well-formed request

- **WHEN** a client requests `/api/payroll?month=2026-07`
- **THEN** the response has status 200 and contains `totals`, `developers` and
  `excluded`

#### Scenario: Totals agree with the rows

- **WHEN** a client requests any valid month
- **THEN** each figure in `totals` equals the sum of the corresponding column
  across `developers`

#### Scenario: Month with no activity

- **WHEN** a client requests a month in which no task resolved and no commit
  landed
- **THEN** the response has status 200, every developer shows zero tasks and
  zero points, and each is still paid their fixed salary

#### Scenario: Malformed month

- **WHEN** a client requests `/api/payroll?month=2026-13`
- **THEN** the response has status 400 and explains the expected format

#### Scenario: Missing month

- **WHEN** a client requests `/api/payroll` with no `month` parameter
- **THEN** the response has status 400 and explains the expected format

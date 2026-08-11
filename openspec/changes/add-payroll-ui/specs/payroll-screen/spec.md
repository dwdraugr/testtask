## Purpose

Defines the single screen that replaces the payroll spreadsheet: what it shows
for each developer, how the reader reorders it, and how it presents the records
the calculation withheld.

## ADDED Requirements

### Requirement: Developer table

The screen SHALL list every developer the API returned, showing name, task count,
story points, piece amount, fixed salary, total, active days and commit count. It
SHALL also show the period totals. Monetary values SHALL be rendered with a
currency indication, and numeric columns SHALL be aligned so that figures can be
compared down a column.

#### Scenario: Every developer is listed

- **WHEN** the API returns six developers
- **THEN** the table shows six rows, including any developer with no tasks and no
  commits

#### Scenario: Totals are visible alongside the rows

- **WHEN** the screen renders
- **THEN** the period totals for tasks, points, piece, fixed and total are shown
  with the table

#### Scenario: Figures come from the API unchanged

- **WHEN** the screen renders any figure
- **THEN** it displays the value the API supplied, without recomputing it on the
  client

### Requirement: Sorting

The reader SHALL be able to sort the table by any column, and SHALL be able to
reverse the direction of the active column. The current sort column and direction
SHALL be visible. Numeric columns SHALL sort by magnitude and the name column
SHALL sort alphabetically. The table SHALL open sorted by total, descending.

#### Scenario: Initial order

- **WHEN** the screen first renders
- **THEN** rows are ordered by total, largest first

#### Scenario: Sorting by a numeric column

- **WHEN** the reader activates the points column
- **THEN** rows reorder by points, and 10 points sorts above 9

#### Scenario: Reversing the active column

- **WHEN** the reader activates the column that is already sorted
- **THEN** the direction reverses and the indicator reflects it

#### Scenario: Sorting by name

- **WHEN** the reader activates the name column
- **THEN** rows reorder alphabetically rather than by the numeric columns

#### Scenario: Sorting never changes the totals

- **WHEN** the reader sorts by any column in either direction
- **THEN** the displayed totals are unchanged

### Requirement: Exclusion panel

The screen SHALL show what the calculation withheld, on the same screen as the
table rather than behind navigation. Withheld records SHALL be grouped by reason,
each group showing its title, how many records it holds and the money it
withheld. A group SHALL be expandable to reveal the individual records with the
detail that caused each exclusion. Imputed estimates and warnings SHALL be
presented separately from withheld records.

#### Scenario: Groups are visible without interaction

- **WHEN** the screen renders and records were withheld
- **THEN** every reason group is listed with its count and withheld amount,
  without the reader having to expand anything

#### Scenario: Inspecting a group

- **WHEN** the reader expands a reason group
- **THEN** the individual records appear, each identifying the task or commit and
  the value that caused its exclusion

#### Scenario: Nothing withheld

- **WHEN** the API reports no exclusions
- **THEN** the panel states that nothing was withheld rather than rendering empty

#### Scenario: Imputations are not shown as exclusions

- **WHEN** the API reports imputed estimates
- **THEN** they appear in their own section, distinct from withheld records

### Requirement: Month selection

The screen SHALL show which month it reports and SHALL let the reader change it.
The chosen month SHALL be reflected in the page address, so a view can be shared
or reloaded and show the same period.

#### Scenario: Changing the month

- **WHEN** the reader selects a different month
- **THEN** the screen shows that month's figures and the address reflects the
  selection

#### Scenario: Reloading a shared address

- **WHEN** the page is opened at an address naming a month
- **THEN** it reports that month rather than a default

### Requirement: Failure states

The screen SHALL tell the reader when figures could not be retrieved, and SHALL
NOT present stale or partial figures as current. When the API rejects the
requested month, the screen SHALL show that the month was invalid rather than a
generic failure.

#### Scenario: API unreachable

- **WHEN** the payroll request fails
- **THEN** the screen states that the figures could not be loaded, and shows no
  table

#### Scenario: Invalid month rejected by the API

- **WHEN** the requested month is rejected as malformed
- **THEN** the screen says the month is invalid

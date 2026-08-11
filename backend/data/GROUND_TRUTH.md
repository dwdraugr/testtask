# Expected result for the generated dataset

> **This data is synthetic.** It was produced by `php bin/console payroll:generate-fixtures`, not
> supplied with the assignment. It exists so the exclusion rules can be developed
> and demonstrated against known defects. Replacing `backend/data/` with real files
> requires no code change — but everything below stops applying, because these
> figures describe this dataset only.

Every figure here is derived from the generator's own catalogue, never read back
from the calculator. Two implementations of the same rules agreeing is evidence;
a ground truth copied from the output would agree with any implementation,
including a wrong one.

The honest limit of that argument: both implementations share an author, so a
misreading of the assignment would survive this comparison unnoticed. The
hand-written scenarios in `backend/tests/Payroll/` are the guard against that:
every figure in them was worked out from the assignment text by hand.

Period: **July 2026**, the half-open UTC interval
`[2026-07-01T00:00:00Z, 2026-08-01T00:00:00Z)`. Rate: **$25** per story point.


## Median estimate per type

Taken over every hydratable task carrying a usable estimate, regardless of its
status or resolution date. A task of a type with no median is not payable.

| Type | Median |
| --- | --- |
| Bug | 2.5 |
| Spike | 9 |
| Task | 5 |
| Chore | *none — no Chore task carries a usable estimate* |


## Expected payout

| Developer | Tasks | Points | Piece | Fixed | Total | Active days | Commits |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Иван Петров | 23 | 1115.5 | $27,887.50 | $4,000.00 | $31,887.50 | 21 | 35 |
| Мария Соколова | 14 | 71.5 | $1,787.50 | $4,500.00 | $6,287.50 | 16 | 33 |
| Пётр Ковалёв | 10 | 65 | $1,625.00 | $3,800.00 | $5,425.00 | 21 | 35 |
| Ева Мержанова | 13 | 82 | $2,050.00 | $4,200.00 | $6,250.00 | 21 | 37 |
| Алексей Абботов | 12 | 75 | $1,875.00 | $3,600.00 | $5,475.00 | 16 | 23 |
| Динара Юсупова | 0 | 0 | $0.00 | $4,100.00 | $4,100.00 | 0 | 0 |
| **Totals** | **72** | **1409** | **$35,225.00** | **$24,200.00** | **$59,425.00** | | |

Динара Юсупова closed nothing and committed nothing. She is in the table anyway,
paid her fixed salary — a developer with no activity is still on the payroll, and
a report that dropped her would be wrong in the most expensive direction.


## Expected exclusions

### Tasks

| Reason | Count |
| --- | ---: |
| `assignee_missing` | 2 |
| `assignee_unknown` | 1 |
| `duplicate_key` | 2 |
| `malformed_record` | 4 |
| `no_median_for_type` | 2 |
| `resolved_at_missing` | 1 |
| `resolved_outside_period` | 17 |
| `status_not_closed` | 11 |
| `status_rejected_or_duplicate` | 2 |

### Commits

| Reason | Count |
| --- | ---: |
| `author_unknown` | 1 |
| `bot_author` | 4 |
| `duplicate_sha` | 2 |
| `merge_commit` | 3 |
| `outside_period` | 21 |


## Planted task defects

| Defect | Task | Expected | Why |
| --- | --- | --- | --- |
| `T-STATUS-DONE` | `PAY-STATUS-DONE` | paid 5 points to Иван Петров | Done inside the period is the ordinary payable case |
| `T-STATUS-CLOSED` | `PAY-STATUS-CLOSED` | paid 5 points to Иван Петров | Closed is payable too, per rule 2 |
| `T-STATUS-LOWER` | `PAY-STATUS-LOWER` | paid 5 points to Иван Петров | status compared without regard to case |
| `T-STATUS-TRAILING-SPACE` | `PAY-STATUS-TRAILING-SPACE` | paid 5 points to Иван Петров | trailing whitespace must not cost a payment |
| `T-STATUS-MIXED-CASE` | `PAY-STATUS-MIXED-CASE` | paid 5 points to Иван Петров | mixed case is still Done |
| `T-STATUS-REJECTED` | `PAY-STATUS-REJECTED` | excluded — `status_rejected_or_duplicate` | Rejected is never paid, even resolved inside the period |
| `T-STATUS-DUPLICATE` | `PAY-STATUS-DUPLICATE` | excluded — `status_rejected_or_duplicate` | Duplicate is never paid |
| `T-STATUS-IN-PROGRESS` | `PAY-STATUS-IN-PROGRESS` | excluded — `status_not_closed` | unfinished work is not payable |
| `T-STATUS-OPEN` | `PAY-STATUS-OPEN` | excluded — `status_not_closed` | untouched work is not payable |
| `T-STATUS-UNKNOWN` | `PAY-STATUS-UNKNOWN` | excluded — `status_not_closed` | a status the rules never anticipated falls through to unpaid, and the audit says so |
| `T-PERIOD-FIRST-INSTANT` | `PAY-PERIOD-FIRST-INSTANT` | paid 3 points to Иван Петров | the very first instant of July is inside |
| `T-PERIOD-LAST-SECOND` | `PAY-PERIOD-LAST-SECOND` | paid 3 points to Иван Петров | the last second of July is inside |
| `T-PERIOD-OFFSET-PULLS-IN` | `PAY-PERIOD-OFFSET-PULLS-IN` | paid 8 points to Иван Петров | reads as August locally, but 22:30 on 31 July in UTC |
| `T-PERIOD-NEXT-INSTANT` | `PAY-PERIOD-NEXT-INSTANT` | excluded — `resolved_outside_period` | the first instant of August is outside — this is what half-open means |
| `T-PERIOD-SECOND-BEFORE` | `PAY-PERIOD-SECOND-BEFORE` | excluded — `resolved_outside_period` | one second before July starts |
| `T-PERIOD-PREVIOUS-MONTH` | `PAY-PERIOD-PREVIOUS-MONTH` | excluded — `resolved_outside_period` | closed in June |
| `T-PERIOD-NEXT-MONTH` | `PAY-PERIOD-NEXT-MONTH` | excluded — `resolved_outside_period` | closed in August |
| `T-PERIOD-OFFSET-PUSHES-OUT` | `PAY-PERIOD-OFFSET-PUSHES-OUT` | excluded — `resolved_outside_period` | reads as July locally, but 02:00 on 1 August in UTC |
| `T-PERIOD-RESOLVED-NULL` | `PAY-PERIOD-RESOLVED-NULL` | excluded — `resolved_at_missing` | Done with no resolution date: inProgressAt is not a substitute |
| `T-ASSIGNEE-LOWERCASE` | `PAY-ASSIGNEE-LOWERCASE` | paid 2 points to Иван Петров | case folded away |
| `T-ASSIGNEE-DOUBLE-SPACE` | `PAY-ASSIGNEE-DOUBLE-SPACE` | paid 2 points to Иван Петров | repeated whitespace collapsed |
| `T-ASSIGNEE-PADDED` | `PAY-ASSIGNEE-PADDED` | paid 2 points to Мария Соколова | surrounding whitespace trimmed |
| `T-ASSIGNEE-YO-FOLDED` | `PAY-ASSIGNEE-YO-FOLDED` | paid 2 points to Пётр Ковалёв | roster spells the surname with ё, the tracker with е |
| `T-ASSIGNEE-NBSP` | `PAY-ASSIGNEE-NBSP` | paid 2 points to Мария Соколова | a no-break space survives a spreadsheet copy-paste and must not cost a payment |
| `T-ASSIGNEE-UNKNOWN` | `PAY-ASSIGNEE-UNKNOWN` | excluded — `assignee_unknown` | assigned to somebody who is not on the roster |
| `T-ASSIGNEE-NULL` | `PAY-ASSIGNEE-NULL` | excluded — `assignee_missing` | no assignee at all |
| `T-ASSIGNEE-EMPTY` | `PAY-ASSIGNEE-EMPTY` | excluded — `assignee_missing` | blank assignee is the same as none |
| `T-ESTIMATE-INTEGER` | `PAY-ESTIMATE-INTEGER` | paid 5 points to Иван Петров | the ordinary case |
| `T-ESTIMATE-FRACTIONAL` | `PAY-ESTIMATE-FRACTIONAL` | paid 2.5 points to Иван Петров | points stay fractional; only money is rounded |
| `T-ESTIMATE-NUMERIC-STRING` | `PAY-ESTIMATE-NUMERIC-STRING` | paid 3 points to Иван Петров | an export writing "3" instead of 3 is a formatting quirk |
| `T-ESTIMATE-LARGE` | `PAY-ESTIMATE-LARGE` | paid 999 points to Иван Петров | the rules put no ceiling on an estimate — flagged in the README as a question, not silently capped |
| `T-ESTIMATE-NULL` | `PAY-ESTIMATE-NULL` | paid 5 points to Мария Соколова (imputed) | no estimate: the type median applies |
| `T-ESTIMATE-MISSING-KEY` | `PAY-ESTIMATE-MISSING-KEY` | paid 5 points to Мария Соколова (imputed) | the field is not there at all |
| `T-ESTIMATE-ZERO` | `PAY-ESTIMATE-ZERO` | paid 5 points to Мария Соколова (imputed) | zero is a data-entry defect, not a claim that the work was free |
| `T-ESTIMATE-NEGATIVE` | `PAY-ESTIMATE-NEGATIVE` | paid 5 points to Мария Соколова (imputed) | negative is likewise unusable |
| `T-ESTIMATE-NOT-A-NUMBER` | `PAY-ESTIMATE-NOT-A-NUMBER` | paid 5 points to Мария Соколова (imputed) | garbled estimate softens to absent rather than losing the task |
| `T-ESTIMATE-BOOLEAN` | `PAY-ESTIMATE-BOOLEAN` | paid 5 points to Мария Соколова (imputed) | a boolean where a number belongs |
| `T-MEDIAN-BUG-LOW` | `PAY-MEDIAN-BUG-LOW` | paid 2 points to Иван Петров | one of the two estimates that set the Bug median |
| `T-MEDIAN-BUG-HIGH` | `PAY-MEDIAN-BUG-HIGH` | paid 3 points to Иван Петров | the other one; together they make the median 2.5 |
| `T-MEDIAN-BUG-FRACTIONAL` | `PAY-MEDIAN-BUG-FRACTIONAL` | paid 2.5 points to Мария Соколова (imputed) | imputed 2.5 points, worth $62.50 — the case where rounding could go wrong |
| `T-MEDIAN-NONE-FOR-TYPE` | `PAY-MEDIAN-NONE-FOR-TYPE` | excluded — `no_median_for_type` | no Chore anywhere carries an estimate, so there is nothing to impute from |
| `T-MEDIAN-NONE-FOR-TYPE-2` | `PAY-MEDIAN-NONE-FOR-TYPE-2` | excluded — `no_median_for_type` | the same, with the field absent rather than null |
| `T-DUPLICATE-FIRST` | `PAY-DUP-1` | paid 4 points to Ева Мержанова | the first record under this key is the one that counts |
| `T-DUPLICATE-SECOND` | `PAY-DUP-1` | excluded — `duplicate_key` | an identical repeat of the key above |
| `T-DUPLICATE-DIVERGENT-FIRST` | `PAY-DUP-2` | paid 6 points to Ева Мержанова | first occurrence wins even when the repeat disagrees |
| `T-DUPLICATE-DIVERGENT-SECOND` | `PAY-DUP-2` | excluded — `duplicate_key` | same key, different estimate and status — paying both would double-count |
| `T-MALFORMED-NO-STATUS` | `PAY-MALFORMED-NO-STATUS` | rejected at hydration — `malformed_record` | a task with no status cannot be judged payable |
| `T-MALFORMED-NO-KEY` | `PAY-MALFORMED-NO-KEY` | rejected at hydration — `malformed_record` | a task with no key cannot be named in the report either |
| `T-MALFORMED-BAD-DATE` | `PAY-MALFORMED-BAD-DATE` | rejected at hydration — `malformed_record` | an unparseable date is not a date |
| `T-MALFORMED-STATUS-TYPE` | `PAY-MALFORMED-STATUS-TYPE` | rejected at hydration — `malformed_record` | a number where the status belongs |
| `T-WARN-RESOLVED-BEFORE-STARTED` | `PAY-WARN-1` | paid 7 points to Иван Петров + warning `resolved_before_started` | paid despite the impossible dates — withholding pay over a bad timestamp underpays a real person, so it is flagged instead |
| `T-GUARD-DUPLICATE-IN-KEY` | `PAY-DUPLICATE-42` | paid 3 points to Алексей Абботов | the word Duplicate appears in the key, not the status — a substring check on the wrong field would refuse to pay this |
| `T-GUARD-REJECTED-IN-PROJECT` | `PAY-GUARD-2` | paid 5 points to Алексей Абботов | the project is named REJECTED; the task itself is Done |
| `T-GUARD-MERGE-IN-ASSIGNEE` | `PAY-GUARD-3` | paid 5 points to Ева Мержанова | the assignee surname contains the letters of "merge"; it is a person, not a merge commit |


## Planted commit defects

| Defect | Commit | Expected | Why |
| --- | --- | --- | --- |
| `C-SAME-DAY-1` | `5a11eda1` | counted for `msokolova` on 2026-07-09 | four commits on one day count as four commits and one active day |
| `C-SAME-DAY-2` | `5a11eda2` | counted for `msokolova` on 2026-07-09 | same day as the one above |
| `C-SAME-DAY-3` | `5a11eda3` | counted for `msokolova` on 2026-07-09 | same day as the one above |
| `C-SAME-DAY-4` | `5a11eda4` | counted for `msokolova` on 2026-07-09 | same day as the one above |
| `C-DUPLICATE-FIRST` | `dup10a1` | counted for `ipetrov` on 2026-07-13 | first appearance of this hash |
| `C-DUPLICATE-REPEAT` | `dup10a1` | excluded — `duplicate_sha` | the identical record again — counting it twice would inflate the commit column |
| `C-DUPLICATE-OTHER-REPO` | `dup10a1` | excluded — `duplicate_sha` | the same hash exported from a second repository |
| `C-MERGE-BRANCH` | `merge001` | excluded — `merge_commit` | a merge is not authored work |
| `C-MERGE-PULL-REQUEST` | `merge002` | excluded — `merge_commit` | the GitHub form of the same thing |
| `C-MERGE-REMOTE-TRACKING` | `merge003` | excluded — `merge_commit` | and the remote-tracking form |
| `C-BOT-DEPENDABOT` | `b0741a1` | excluded — `bot_author` | automation, not a person on the payroll |
| `C-BOT-GITHUB-ACTIONS` | `b0741a2` | excluded — `bot_author` | the same |
| `C-BOT-RENOVATE` | `b0741a3` | excluded — `bot_author` | the same |
| `C-BOT-CI` | `b0741a4` | excluded — `bot_author` | a bot without the bracket convention |
| `C-AUTHOR-UPPERCASE` | `ca5e001` | counted for `ipetrov` on 2026-07-16 | git and the tracker disagree about case constantly |
| `C-AUTHOR-UNKNOWN` | `unkn0w1` | excluded — `author_unknown` | authored by somebody not on the roster |
| `C-MESSAGE-EMPTY` | `em07y01` | counted for `pkovalev` on 2026-07-21 | an empty message is not a reason to discount the work |
| `C-PERIOD-FIRST-INSTANT` | `b0und01` | counted for `emerzhanova` on 2026-07-01 | the first instant of July |
| `C-PERIOD-LAST-SECOND` | `b0und02` | counted for `emerzhanova` on 2026-07-31 | the last second of July |
| `C-PERIOD-NEXT-INSTANT` | `b0und03` | excluded — `outside_period` | the first instant of August |
| `C-PERIOD-BEFORE` | `b0und04` | excluded — `outside_period` | authored in June |
| `C-PERIOD-AFTER` | `b0und05` | excluded — `outside_period` | authored in August |
| `C-PERIOD-OFFSET-CROSSES-MIDNIGHT` | `b0und06` | counted for `ipetrov` on 2026-07-23 | late on the 22nd locally, early on the 23rd in UTC — the active day follows UTC |
| `C-GUARD-ABBOT-IS-A-PERSON` | `guard001` | counted for `abbot` on 2026-07-07 | the login contains "bot" and belongs to Алексей Абботов — a substring check would stop paying attention to a real developer |
| `C-GUARD-MERGE-WORD-IN-MESSAGE` | `guard002` | counted for `ipetrov` on 2026-07-08 | the message talks about merging; the commit is ordinary work |
| `C-GUARD-BOT-WORD-IN-MESSAGE` | `guard003` | counted for `pkovalev` on 2026-07-08 | the message mentions bots; the author is a person |

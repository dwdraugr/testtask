## 1. Input boundary

- [ ] 1.1 Add `app.data_dir` and `app.rate_per_point` (25) as container parameters
- [ ] 1.2 Add typed records for a developer, a task and a commit, each holding only
      validated fields
- [ ] 1.3 Implement `JsonDataSource`: decode the three files and hydrate each record,
      checking presence and type of every field
- [ ] 1.4 Make a record that fails hydration return a `malformed_record` exclusion
      instead of raising

## 2. Period and roster

- [ ] 2.1 Implement `Period::fromMonth('YYYY-MM')` producing a half-open UTC interval,
      rejecting malformed input
- [ ] 2.2 Implement `Period::contains()` against normalised UTC instants
- [ ] 2.3 Implement `DeveloperDirectory` with name and login normalisation
      (trim, collapse whitespace, casefold, `ё`→`е`) and lookups by each

## 3. Estimates

- [ ] 3.1 Implement `EstimateResolver`: median per task type over every usable
      estimate in the dataset
- [ ] 3.2 Treat absent, non-numeric, zero and negative estimates as unusable
- [ ] 3.3 Return the mean of the two central values for even populations, unrounded
- [ ] 3.4 Report a type with no usable estimate so its tasks can be excluded

## 4. Filters

- [ ] 4.1 Implement `TaskFilter`: status, period, assignee and estimate rules,
      writing every rejection to the exclusion log with its reason code
- [ ] 4.2 Flag `resolvedAt` earlier than `inProgressAt` as a warning while still
      paying the task
- [ ] 4.3 Implement `CommitFilter`: period, roster, bot authors, merge messages and
      repeated hashes
- [ ] 4.4 Implement `ExclusionLog` accumulating excluded, imputed and warned entries

## 5. Calculation

- [ ] 5.1 Implement `PayrollCalculator`: per-developer tasks, points, piece, fixed
      and total
- [ ] 5.2 Add active days as distinct UTC calendar days with counted commits
- [ ] 5.3 Include every roster developer, including those with no activity
- [ ] 5.4 Round money to cents once, at the end; keep points fractional
- [ ] 5.5 Derive `totals` by summing the developer rows so the two cannot disagree

## 6. Endpoint

- [ ] 6.1 Add `GET /api/payroll` with a required `month` parameter
- [ ] 6.2 Return 400 with an explanatory message for a missing or malformed month
- [ ] 6.3 Serialise the response from typed DTOs rather than ad-hoc arrays

## 7. Dataset

- [ ] 7.1 Write `bin/generate-fixtures.php` with a constant seed, producing the three
      files
- [ ] 7.2 Plant every defect class named in the spec, at least one instance each
- [ ] 7.3 Include boundary tasks at both ends of the period and just outside it
- [ ] 7.4 Write `data/GROUND_TRUTH.md` from the generator's intent: defects planted,
      counts, expected totals

## 8. Tests

- [ ] 8.1 `PieceRateTest`: points times rate plus fixed; developer with no activity
- [ ] 8.2 `MedianEstimateTest`: odd, even, fractional, negative estimate, and a type
      with no usable estimate
- [ ] 8.3 `PeriodBoundaryTest`: both period edges, the instant outside, and a
      non-UTC offset crossing the boundary
- [ ] 8.4 `ActiveDaysTest`: repeated day, repeated hash, bot author, merge commit
- [ ] 8.5 `DirtyDataTest`: one fixture carrying every defect, asserting exact totals
      and the exact set of exclusions
- [ ] 8.6 `PayrollEndpointTest`: 200 and response shape, 400 on a malformed month,
      and a month with no activity
- [ ] 8.7 Keep test fixtures under `tests/fixtures/`, independent of `data/`

## 9. Verification

- [ ] 9.1 `composer lint` and `composer test` clean
- [ ] 9.2 Endpoint output for the sample month agrees with `data/GROUND_TRUTH.md`
      figure for figure

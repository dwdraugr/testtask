## 1. Vocabulary

- [ ] 1.1 Define the task reason codes as a closed set, each with a title
- [ ] 1.2 Define the commit reason codes as a closed set, each with a title
- [ ] 1.3 Fix the filter evaluation order so structural checks precede semantic
      ones, making the reported reason the most fundamental one

## 2. Accumulator

- [ ] 2.1 Implement `ExclusionLog` with separate stores for excluded, imputed and
      warned entries
- [ ] 2.2 Record a task exclusion with its key, assignee as written, the triggering
      value, and its resolved points where known
- [ ] 2.3 Record a commit exclusion with its hash, author as written, and the
      triggering value
- [ ] 2.4 Reject a second exclusion for a record already excluded, so counts stay
      summable
- [ ] 2.5 Record an imputation with the task key, its type and the substituted value
- [ ] 2.6 Record a warning with its code and the detail that raised it

## 3. Report assembly

- [ ] 3.1 Group excluded records by reason code, omitting empty groups
- [ ] 3.2 Compute each task group's points and monetary impact at the payroll rate
- [ ] 3.3 Report zero impact for groups whose estimate could not be resolved
- [ ] 3.4 Omit monetary impact from commit groups entirely
- [ ] 3.5 Derive the reported total from the group counts

## 4. Response

- [ ] 4.1 Add `excluded`, `imputed` and `warnings` to the payroll response DTO
- [ ] 4.2 Keep imputed and warned records out of `excluded`

## 5. Tests

- [ ] 5.1 Assert group counts equal listed members, and the total equals the sum of
      groups
- [ ] 5.2 Assert a task violating several rules appears exactly once
- [ ] 5.3 Assert monetary impact for a group of known points
- [ ] 5.4 Assert an imputed task appears in `imputed`, not `excluded`, and is paid
- [ ] 5.5 Assert a warned task is paid and does not change the totals
- [ ] 5.6 Assert the exact set of reason codes for the dirty fixture

## 6. Verification

- [ ] 6.1 `composer lint` and `composer test` clean
- [ ] 6.2 Reason codes and counts in the endpoint output match `data/GROUND_TRUTH.md`

## 1. API client

- [ ] 1.1 Declare the response types mirroring the backend DTOs
- [ ] 1.2 Implement a fetch that validates the payload's shape before returning it,
      with no casts
- [ ] 1.3 Distinguish a rejected month from an unreachable API in the returned error
- [ ] 1.4 Read the base URL from the environment

## 2. Sorting

- [ ] 2.1 Implement a pure comparator over developer rows taking column and direction
- [ ] 2.2 Sort numeric columns by magnitude and the name column alphabetically
- [ ] 2.3 Default to total, descending

## 3. Table

- [ ] 3.1 Render one row per developer with all eight columns
- [ ] 3.2 Render the period totals alongside the rows, taken from the API
- [ ] 3.3 Make headers activate sorting and show the active column and direction
- [ ] 3.4 Right-align numeric columns in a monospace face

## 4. Exclusion panel

- [ ] 4.1 Render each reason group with title, count and withheld amount, collapsed
- [ ] 4.2 Expand a group to reveal its records with the value that caused each
      exclusion
- [ ] 4.3 Render imputations and warnings in their own sections
- [ ] 4.4 State plainly when nothing was withheld

## 5. Page

- [ ] 5.1 Fetch on the server and pass data to the client table
- [ ] 5.2 Read the month from the search parameters and reflect changes back into
      the address
- [ ] 5.3 Render a failure state that shows no table, distinguishing an invalid
      month from an unreachable API

## 6. Tests

- [ ] 6.1 Comparator: each column, both directions, numeric versus lexicographic
- [ ] 6.2 Money and number formatting
- [ ] 6.3 Table renders every developer and the API's totals
- [ ] 6.4 Activating a header reorders rows; activating it again reverses them
- [ ] 6.5 Sorting leaves the totals unchanged
- [ ] 6.6 Panel lists groups and reveals records on expansion

## 7. Verification

- [ ] 7.1 `npm run format:check`, `typecheck`, `lint`, `knip` and `test` clean
- [ ] 7.2 With the backend running, the screen's figures match the endpoint's JSON
      and every column sorts in both directions

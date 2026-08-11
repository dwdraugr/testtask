## Context

See proposal.md — Why. Two constraints shape the approach.

The TypeScript configuration runs with `strict`, `noUncheckedIndexedAccess` and
`noPropertyAccessFromIndexSignature`, and eslint runs `strictTypeChecked`. An API
response cannot be cast into a type and trusted; the compiler will not allow the
`any` that would make that convenient. As on the backend, this pushes validation
to the boundary, which is where it belongs.

The screen is one page with no editing, no auth and no navigation. Most of what a
frontend usually needs does not apply.

## Goals / Non-Goals

**Goals:**

- Numbers on screen provably identical to numbers from the API.
- Sorting that is testable without a browser.
- Withheld records legible at a glance and inspectable on demand.

**Non-Goals:**

- A component library, a theme system, charts, or animation.
- Client-side caching, optimistic updates, or state management beyond sort order.

## Decisions

### Validate the response at the boundary, do not cast it

A single module owns the response types and the function that fetches and checks
them. It verifies the payload's shape before returning it, and everything
downstream works with a checked type.

`as PayrollResponse` would compile and would be a lie: a backend field rename
would surface as `undefined` rendered into a cell, which looks like a real
figure. Checking at the boundary turns that into an error message.

### The screen renders, it does not calculate

Totals come from the API. The client never sums a column.

Recomputing totals client-side would be easy and would introduce the exact class
of bug the project exists to remove: two implementations of one rule that can
disagree. If the footer disagrees with the API, the API is right and the screen
is broken — so the screen should not have an opinion.

### Sorting is a pure function over rows

The comparator takes rows, a column and a direction, and returns a new array. The
component holds only `{column, direction}` in state.

That makes sorting testable directly, without rendering: the interesting cases
are numeric-versus-lexicographic ordering and stability, and none of them need a
DOM. The component test then only has to prove that activating a header changes
the order.

Sorting by total descending on open matches what the reader is there to do —
check the largest payouts first.

### Server component fetches, client component sorts

The page fetches on the server and passes data down; only the table is a client
component, because only sorting needs interactivity.

The alternative — fetching in the browser — would add a loading state and a
second failure path to a screen that has no reason to render before its data
exists.

### Plain stylesheet, semantic class names

One global stylesheet, no CSS modules. Module objects are typed as index
signatures, which collides with `noPropertyAccessFromIndexSignature`. That flag
is what keeps API payloads honest, and scoped class names on a single screen are
not worth trading it for.

Numbers are set in a monospace face and right-aligned. That is the one piece of
styling that is not decoration: money in a proportional font cannot be compared
down a column.

### Month lives in the URL

The selected month is a search parameter, so a view can be shared and reloaded.
It also means the month has one source of truth rather than a state variable that
can drift from the address bar.

## Risks / Trade-offs

- **Boundary validation is hand-written**, so it can drift from the backend DTOs.
  → It is one module against a small, stable contract, and a drift produces a
  loud error rather than a wrong number. A schema library would be a dependency
  for one call site.

- **Server-side fetching means the API must be reachable from the server**, which
  differs between local and container runs. → The base URL is configuration, and
  the failure state says the figures could not be loaded rather than rendering an
  empty table that looks like a zero payroll.

- **Listing every excluded record could get long.** → Groups render collapsed by
  default, so the page stays scannable while the detail stays one click away.

## Open Questions

None.

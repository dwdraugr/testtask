import type { DeveloperRow } from "./payroll";

/**
 * Sorting as a pure function over rows.
 *
 * Kept out of the component so the interesting cases — numeric versus
 * alphabetical ordering, ties, stability — can be checked without rendering
 * anything. The component then only has to prove that pressing a header calls
 * this.
 */

export type SortColumn = keyof DeveloperRow;
type SortDirection = "asc" | "desc";

export interface SortState {
  readonly column: SortColumn;
  readonly direction: SortDirection;
}

/** Largest payouts first: what somebody checking a payroll looks at first. */
export const DEFAULT_SORT: SortState = { column: "total", direction: "desc" };

export function sortRows(rows: readonly DeveloperRow[], sort: SortState): readonly DeveloperRow[] {
  // Pinned, not ambient: this list is rendered on the server and hydrated in
  // the browser, and two different locales would order the rows two different
  // ways for the same data.
  const collator = new Intl.Collator("en-US", { sensitivity: "base" });
  const direction = sort.direction === "asc" ? 1 : -1;

  return rows.toSorted((left, right) => {
    const a = left[sort.column];
    const b = right[sort.column];

    const comparison =
      typeof a === "number" && typeof b === "number"
        ? a - b
        : collator.compare(String(a), String(b));

    // Ties fall back to the name so the order never depends on where a row
    // happened to sit in the response.
    return comparison === 0 ? collator.compare(left.name, right.name) : comparison * direction;
  });
}

/**
 * Pressing the active column reverses it; pressing another switches to it.
 *
 * Numeric columns open descending because "who was paid most" is the question
 * being asked, and the name column opens ascending because A-to-Z is.
 */
export function nextSort(current: SortState, column: SortColumn): SortState {
  if (current.column === column) {
    return { column, direction: current.direction === "asc" ? "desc" : "asc" };
  }

  return { column, direction: column === "name" ? "asc" : "desc" };
}

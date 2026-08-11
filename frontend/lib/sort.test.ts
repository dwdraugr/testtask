import { describe, expect, it } from "vitest";
import type { DeveloperRow } from "./payroll";
import { DEFAULT_SORT, nextSort, sortRows } from "./sort";

/**
 * The comparator is tested directly rather than through the table, because the
 * interesting cases — numeric versus alphabetical ordering, ties — have nothing
 * to do with the DOM.
 */

function row(name: string, overrides: Partial<DeveloperRow> = {}): DeveloperRow {
  return {
    name,
    tasks: 0,
    points: 0,
    piece: 0,
    fixed: 0,
    total: 0,
    activeDays: 0,
    commits: 0,
    ...overrides,
  };
}

const rows: readonly DeveloperRow[] = [
  row("Иван Петров", { tasks: 9, points: 9, total: 4225 }),
  row("Мария Соколова", { tasks: 10, points: 10, total: 4750 }),
  row("Динара Юсупова", { tasks: 2, points: 2, total: 4100 }),
];

function names(sorted: readonly DeveloperRow[]): readonly string[] {
  return sorted.map((entry) => entry.name);
}

describe("sortRows", () => {
  it("orders by total descending out of the box", () => {
    expect(names(sortRows(rows, DEFAULT_SORT))).toEqual([
      "Мария Соколова",
      "Иван Петров",
      "Динара Юсупова",
    ]);
  });

  it("compares numbers by magnitude, not as text", () => {
    // The case a lexicographic sort gets wrong: "10" sorts before "9" as text.
    const sorted = sortRows(rows, { column: "points", direction: "desc" });

    expect(sorted.map((entry) => entry.points)).toEqual([10, 9, 2]);
  });

  it("orders the name column alphabetically", () => {
    expect(names(sortRows(rows, { column: "name", direction: "asc" }))).toEqual([
      "Динара Юсупова",
      "Иван Петров",
      "Мария Соколова",
    ]);
  });

  it("reverses cleanly", () => {
    const ascending = names(sortRows(rows, { column: "total", direction: "asc" }));
    const descending = names(sortRows(rows, { column: "total", direction: "desc" }));

    expect(ascending).toEqual(descending.toReversed());
  });

  it("breaks ties by name so the order never depends on the response", () => {
    const tied = [row("Борис"), row("Анна"), row("Виктор")];

    expect(names(sortRows(tied, { column: "total", direction: "desc" }))).toEqual([
      "Анна",
      "Борис",
      "Виктор",
    ]);
  });

  it("leaves the caller's array alone", () => {
    const original = [...rows];
    sortRows(rows, { column: "name", direction: "asc" });

    expect(rows).toEqual(original);
  });

  it("sorts an empty table without complaint", () => {
    expect(sortRows([], DEFAULT_SORT)).toEqual([]);
  });
});

describe("nextSort", () => {
  it("reverses the column that is already active", () => {
    expect(nextSort({ column: "total", direction: "desc" }, "total")).toEqual({
      column: "total",
      direction: "asc",
    });
  });

  it("opens a numeric column at its largest values", () => {
    expect(nextSort({ column: "name", direction: "asc" }, "piece")).toEqual({
      column: "piece",
      direction: "desc",
    });
  });

  it("opens the name column at A", () => {
    expect(nextSort({ column: "total", direction: "desc" }, "name")).toEqual({
      column: "name",
      direction: "asc",
    });
  });
});

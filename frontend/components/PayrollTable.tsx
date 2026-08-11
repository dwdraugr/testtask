"use client";

import { useMemo, useState } from "react";
import { money, points } from "@/lib/format";
import type { DeveloperRow, Totals } from "@/lib/payroll";
import { DEFAULT_SORT, nextSort, sortRows, type SortColumn, type SortState } from "@/lib/sort";

interface Column {
  readonly key: SortColumn;
  readonly label: string;
  readonly numeric: boolean;
  readonly render: (row: DeveloperRow) => string;
}

const COLUMNS: readonly Column[] = [
  { key: "name", label: "Developer", numeric: false, render: (row) => row.name },
  { key: "tasks", label: "Tasks", numeric: true, render: (row) => String(row.tasks) },
  { key: "points", label: "Points", numeric: true, render: (row) => points(row.points) },
  { key: "piece", label: "Piece", numeric: true, render: (row) => money(row.piece) },
  { key: "fixed", label: "Fixed", numeric: true, render: (row) => money(row.fixed) },
  { key: "total", label: "Total", numeric: true, render: (row) => money(row.total) },
  {
    key: "activeDays",
    label: "Active days",
    numeric: true,
    render: (row) => String(row.activeDays),
  },
  { key: "commits", label: "Commits", numeric: true, render: (row) => String(row.commits) },
];

/**
 * The payroll, one row per developer.
 *
 * Every figure is rendered exactly as the API supplied it. Summing a column
 * here would be easy and would reintroduce the failure this service exists to
 * remove: two implementations of one rule that can disagree. If the footer ever
 * contradicts the API, the API is right and this is broken — so this has no
 * opinion.
 */
export function PayrollTable({
  developers,
  totals,
}: Readonly<{
  developers: readonly DeveloperRow[];
  totals: Totals;
}>) {
  const [sort, setSort] = useState<SortState>(DEFAULT_SORT);
  const rows = useMemo(() => sortRows(developers, sort), [developers, sort]);

  return (
    <table className="payroll">
      <caption className="visually-hidden">Developer payouts, sortable by any column</caption>
      <thead>
        <tr>
          {COLUMNS.map((column) => (
            <HeaderCell
              key={column.key}
              column={column}
              sort={sort}
              onSort={() => {
                setSort(nextSort(sort, column.key));
              }}
            />
          ))}
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.name}>
            {COLUMNS.map((column) => (
              <td key={column.key} className={column.numeric ? "num" : undefined}>
                {column.render(row)}
              </td>
            ))}
          </tr>
        ))}
      </tbody>
      <tfoot>
        <tr>
          <th scope="row">Totals</th>
          <td className="num">{String(totals.tasks)}</td>
          <td className="num">{points(totals.points)}</td>
          <td className="num">{money(totals.piece)}</td>
          <td className="num">{money(totals.fixed)}</td>
          <td className="num">{money(totals.total)}</td>
          <td />
          <td />
        </tr>
      </tfoot>
    </table>
  );
}

function HeaderCell({
  column,
  sort,
  onSort,
}: Readonly<{
  column: Column;
  sort: SortState;
  onSort: () => void;
}>) {
  const active = sort.column === column.key;
  const ascending = sort.direction === "asc";

  return (
    <th
      scope="col"
      className={column.numeric ? "num" : undefined}
      aria-sort={sortOrder(active, ascending)}
    >
      <button type="button" onClick={onSort}>
        {column.label}
        <span aria-hidden="true" className="arrow">
          {sortArrow(active, ascending)}
        </span>
      </button>
    </th>
  );
}

function sortOrder(active: boolean, ascending: boolean): "ascending" | "descending" | "none" {
  if (!active) {
    return "none";
  }

  return ascending ? "ascending" : "descending";
}

function sortArrow(active: boolean, ascending: boolean): string {
  if (!active) {
    return "↕";
  }

  return ascending ? "▲" : "▼";
}

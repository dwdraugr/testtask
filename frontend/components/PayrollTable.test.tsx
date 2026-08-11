import { fireEvent, render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import type { DeveloperRow, Totals } from "@/lib/payroll";
import { PayrollTable } from "./PayrollTable";

const DEVELOPERS: readonly DeveloperRow[] = [
  {
    name: "Иван Петров",
    tasks: 9,
    points: 9,
    piece: 225,
    fixed: 4000,
    total: 4225,
    activeDays: 3,
    commits: 5,
  },
  {
    name: "Мария Соколова",
    tasks: 10,
    points: 10,
    piece: 250,
    fixed: 4500,
    total: 4750,
    activeDays: 4,
    commits: 6,
  },
  {
    name: "Динара Юсупова",
    tasks: 0,
    points: 0,
    piece: 0,
    fixed: 4100,
    total: 4100,
    activeDays: 0,
    commits: 0,
  },
];

const TOTALS: Totals = { tasks: 19, points: 19, piece: 475, fixed: 12_600, total: 13_075 };

function rowNames(): readonly string[] {
  const body = screen.getAllByRole("rowgroup")[1];

  return within(body!)
    .getAllByRole("row")
    .map((row) => within(row).getAllByRole("cell")[0]?.textContent ?? "");
}

describe("PayrollTable", () => {
  it("shows every developer, including one with no activity", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    expect(rowNames()).toHaveLength(3);
    expect(screen.getByText("Динара Юсупова")).toBeInTheDocument();
  });

  it("renders the totals the API supplied rather than summing the column", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    const footer = screen.getAllByRole("rowgroup")[2];

    expect(within(footer!).getByText("$13,075.00")).toBeInTheDocument();
  });

  it("opens sorted by total, largest first", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    expect(rowNames()).toEqual(["Мария Соколова", "Иван Петров", "Динара Юсупова"]);
  });

  it("reorders when a header is pressed, and reverses on a second press", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    fireEvent.click(screen.getByRole("button", { name: /Developer/ }));
    expect(rowNames()).toEqual(["Динара Юсупова", "Иван Петров", "Мария Соколова"]);

    fireEvent.click(screen.getByRole("button", { name: /Developer/ }));
    expect(rowNames()).toEqual(["Мария Соколова", "Иван Петров", "Динара Юсупова"]);
  });

  it("announces which column is sorted and in which direction", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    const header = screen.getByRole("columnheader", { name: /Total/ });
    expect(header).toHaveAttribute("aria-sort", "descending");

    fireEvent.click(within(header).getByRole("button"));
    expect(header).toHaveAttribute("aria-sort", "ascending");
  });

  /**
   * Sorting rearranges rows; it cannot change what anybody is owed.
   */
  it("leaves the totals untouched however the table is sorted", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    for (const label of [/Points/, /Commits/, /Developer/, /Fixed/]) {
      fireEvent.click(screen.getByRole("button", { name: label }));

      const footer = screen.getAllByRole("rowgroup")[2];
      expect(within(footer!).getByText("$13,075.00")).toBeInTheDocument();
    }
  });

  it("sorts numeric columns by magnitude", () => {
    render(<PayrollTable developers={DEVELOPERS} totals={TOTALS} />);

    fireEvent.click(screen.getByRole("button", { name: /Tasks/ }));

    // 10 above 9, which a text comparison would get backwards.
    expect(rowNames()).toEqual(["Мария Соколова", "Иван Петров", "Динара Юсупова"]);
  });
});

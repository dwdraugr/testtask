import { render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import type { Excluded } from "@/lib/payroll";
import { ExcludedPanel } from "./ExcludedPanel";

const EXCLUDED: Excluded = {
  totalCount: 3,
  tasks: {
    count: 2,
    reasons: [
      {
        code: "resolved_outside_period",
        title: "Closed outside the period",
        count: 2,
        impact: { points: 13, amount: 325 },
        items: [
          { id: "PAY-1", subject: "Иван Петров", detail: "resolvedAt = 2026-06-30T23:59:59+00:00" },
          {
            id: "PAY-2",
            subject: "Мария Соколова",
            detail: "resolvedAt = 2026-08-01T00:00:00+00:00",
          },
        ],
      },
    ],
  },
  commits: {
    count: 1,
    reasons: [
      {
        code: "bot_author",
        title: "Automated author",
        count: 1,
        items: [{ id: "b0741a1", subject: "dependabot[bot]", detail: "looks like automation" }],
      },
    ],
  },
};

const NOTHING: Excluded = {
  totalCount: 0,
  tasks: { count: 0, reasons: [] },
  commits: { count: 0, reasons: [] },
};

describe("ExcludedPanel", () => {
  it("lists every reason group without the reader opening anything", () => {
    render(<ExcludedPanel excluded={EXCLUDED} imputed={[]} warnings={[]} />);

    expect(screen.getByText("Closed outside the period")).toBeInTheDocument();
    expect(screen.getByText("Automated author")).toBeInTheDocument();
  });

  /**
   * The count and the amount are what tell a reader whether a group is worth
   * opening, so they cannot be hidden inside it.
   */
  it("shows what each exclusion withheld before it is expanded", () => {
    render(<ExcludedPanel excluded={EXCLUDED} imputed={[]} warnings={[]} />);

    expect(screen.getByText(/\$325\.00 withheld/)).toBeInTheDocument();
    expect(screen.getByText(/13 pts/)).toBeInTheDocument();
  });

  it("names the records and the value that caused each exclusion", () => {
    render(<ExcludedPanel excluded={EXCLUDED} imputed={[]} warnings={[]} />);

    expect(screen.getByText("PAY-1")).toBeInTheDocument();
    // The assignee exactly as the source spelled it — a misspelling in the
    // roster is only visible if it is quoted rather than normalised.
    expect(screen.getByText("Иван Петров")).toBeInTheDocument();
    expect(screen.getByText(/2026-06-30T23:59:59/)).toBeInTheDocument();
  });

  it("does not put a monetary impact on commits", () => {
    render(<ExcludedPanel excluded={EXCLUDED} imputed={[]} warnings={[]} />);

    const commitGroup = screen.getByText("Automated author").closest("details");

    expect(commitGroup).not.toBeNull();
    expect(within(commitGroup as HTMLElement).queryByText(/withheld/)).toBeNull();
  });

  it("says so plainly when nothing was withheld", () => {
    render(<ExcludedPanel excluded={NOTHING} imputed={[]} warnings={[]} />);

    expect(screen.getByText(/Nothing was withheld/)).toBeInTheDocument();
    expect(screen.queryByRole("group")).toBeNull();
  });

  /**
   * Imputed tasks were paid. Filing them under a heading that says "not counted"
   * would make that heading need a caveat, and the whole point of the field is
   * that it does not.
   */
  it("keeps substituted estimates out of the exclusions", () => {
    render(
      <ExcludedPanel
        excluded={NOTHING}
        imputed={[{ id: "PAY-9", type: "Bug", median: 2.5 }]}
        warnings={[]}
      />,
    );

    expect(screen.getByText(/Estimates substituted from a median/)).toBeInTheDocument();
    expect(screen.getByText(/paid 2.5 points/)).toBeInTheDocument();
    expect(screen.getByText(/Nothing was withheld/)).toBeInTheDocument();
  });

  it("shows records that were paid despite looking wrong", () => {
    render(
      <ExcludedPanel
        excluded={NOTHING}
        imputed={[]}
        warnings={[{ id: "PAY-7", code: "resolved_before_started", detail: "dates disagree" }]}
      />,
    );

    expect(screen.getByText(/Paid despite looking wrong/)).toBeInTheDocument();
    expect(screen.getByText("resolved_before_started")).toBeInTheDocument();
  });

  it("hides the compromise sections when there are none", () => {
    render(<ExcludedPanel excluded={EXCLUDED} imputed={[]} warnings={[]} />);

    expect(screen.queryByText(/Estimates substituted/)).toBeNull();
    expect(screen.queryByText(/Paid despite looking wrong/)).toBeNull();
  });
});

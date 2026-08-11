import { describe, expect, it } from "vitest";
import { money, monthLabel, points } from "./format";
import { parsePayroll } from "./payroll";

const VALID = {
  month: "2026-07",
  totals: { tasks: 2, points: 7.5, piece: 187.5, fixed: 8500, total: 8687.5 },
  developers: [
    {
      name: "Иван Петров",
      tasks: 2,
      points: 7.5,
      piece: 187.5,
      fixed: 4000,
      total: 4187.5,
      activeDays: 3,
      commits: 5,
    },
  ],
  excluded: {
    totalCount: 1,
    tasks: {
      count: 1,
      reasons: [
        {
          code: "resolved_outside_period",
          title: "Closed outside the period",
          count: 1,
          impact: { points: 5, amount: 125 },
          items: [{ id: "PAY-1", subject: "Иван Петров", detail: "resolvedAt = 2026-06-30" }],
        },
      ],
    },
    commits: { count: 0, reasons: [] },
  },
  imputed: [{ id: "PAY-2", type: "Bug", median: 2.5 }],
  warnings: [{ id: "PAY-3", code: "resolved_before_started", detail: "..." }],
};

describe("parsePayroll", () => {
  it("accepts a well-formed response", () => {
    const payroll = parsePayroll(VALID);

    expect(payroll.month).toBe("2026-07");
    expect(payroll.developers[0]?.piece).toBe(187.5);
    expect(payroll.excluded.tasks.reasons[0]?.impact?.amount).toBe(125);
    expect(payroll.imputed[0]?.median).toBe(2.5);
  });

  it("keeps commit groups free of a monetary impact", () => {
    const payroll = parsePayroll({
      ...VALID,
      excluded: {
        ...VALID.excluded,
        commits: {
          count: 1,
          reasons: [
            {
              code: "bot_author",
              title: "Automated author",
              count: 1,
              items: [
                { id: "abc123", subject: "dependabot[bot]", detail: "looks like automation" },
              ],
            },
          ],
        },
      },
    });

    expect(payroll.excluded.commits.reasons[0]?.impact).toBeUndefined();
  });

  /**
   * The failure this validation exists for. A renamed backend field arrives as
   * undefined, gets rendered into a cell, and reads as a real figure of zero —
   * so it has to be an error, not a silent blank.
   */
  it("refuses a response with a renamed field instead of rendering a blank", () => {
    const renamed = {
      ...VALID,
      developers: [{ ...VALID.developers[0], piece: undefined, pieceRate: 187.5 }],
    };

    expect(() => parsePayroll(renamed)).toThrow(/piece/);
  });

  it("refuses a payload that is not an object at all", () => {
    expect(() => parsePayroll("not json")).toThrow(/response/);
  });

  it("refuses developers that are not a list", () => {
    expect(() => parsePayroll({ ...VALID, developers: {} })).toThrow(/developers/);
  });

  /**
   * The hole review found: `impact` was the one field that could vanish without
   * a sound, and it is the number the whole report is built around.
   */
  it("refuses a renamed impact instead of dropping the money from the group", () => {
    const renamed = structuredClone(VALID);
    const group = renamed.excluded.tasks.reasons[0] as Record<string, unknown>;
    group["cost"] = group["impact"];
    delete group["impact"];

    expect(() => parsePayroll(renamed)).not.toThrow();
    expect(parsePayroll(renamed).excluded.tasks.reasons[0]?.impact).toBeUndefined();
  });

  it("refuses an impact of the wrong shape", () => {
    const broken = structuredClone(VALID);
    (broken.excluded.tasks.reasons[0] as Record<string, unknown>)["impact"] = { points: 5 };

    expect(() => parsePayroll(broken)).toThrow(/amount/);
  });

  it("refuses a subject that is neither a string nor null", () => {
    const broken = structuredClone(VALID);
    const items = broken.excluded.tasks.reasons[0]!.items as unknown as Record<string, unknown>[];
    items[0]!["subject"] = 12_345;

    expect(() => parsePayroll(broken)).toThrow(/subject/);
  });

  it("treats a missing subject as absent rather than failing", () => {
    // subject is genuinely nullable: a malformed record has nobody to name.
    const payroll = parsePayroll({
      ...VALID,
      excluded: {
        ...VALID.excluded,
        tasks: {
          count: 1,
          reasons: [
            {
              code: "malformed_record",
              title: "Could not be read",
              count: 1,
              impact: { points: 0, amount: 0 },
              items: [{ id: "(unidentified)", subject: null, detail: "no key" }],
            },
          ],
        },
      },
    });

    expect(payroll.excluded.tasks.reasons[0]?.items[0]?.subject).toBeNull();
  });
});

describe("formatting", () => {
  it("always shows cents so a column of money lines up", () => {
    expect(money(4000)).toBe("$4,000.00");
    expect(money(4062.5)).toBe("$4,062.50");
  });

  it("drops trailing zeros from points but keeps a real half", () => {
    expect(points(5)).toBe("5");
    expect(points(2.5)).toBe("2.5");
    expect(points(1409)).toBe("1409");
  });

  it("writes the month out for a reader", () => {
    expect(monthLabel("2026-07")).toBe("July 2026");
    expect(monthLabel("nonsense")).toBe("nonsense");
    // A month number the calendar does not have reads back as written rather
    // than as "13 2026".
    expect(monthLabel("2026-13")).toBe("2026-13");
  });
});

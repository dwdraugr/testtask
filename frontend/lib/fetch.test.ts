import { afterEach, describe, expect, it, vi } from "vitest";
import { fetchPayroll, PayrollError } from "./payroll";

/**
 * `fetchPayroll` decides which of three failure messages a reader sees, and it
 * had no tests at all. The three cases are not interchangeable: "the month is
 * invalid" sends someone to fix their input, "the API is unreachable" sends
 * them to start the backend, and "the response is malformed" says the contract
 * moved.
 */

function respond(status: number, body: unknown): void {
  vi.stubGlobal(
    "fetch",
    vi.fn(() =>
      Promise.resolve({
        ok: status >= 200 && status < 300,
        status,
        json: () => Promise.resolve(body),
      }),
    ),
  );
}

const VALID = {
  month: "2026-07",
  totals: { tasks: 1, points: 5, piece: 125, fixed: 4000, total: 4125 },
  developers: [
    {
      name: "Иван Петров",
      tasks: 1,
      points: 5,
      piece: 125,
      fixed: 4000,
      total: 4125,
      activeDays: 1,
      commits: 1,
    },
  ],
  excluded: { totalCount: 0, tasks: { count: 0, reasons: [] }, commits: { count: 0, reasons: [] } },
  imputed: [],
  warnings: [],
};

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("fetchPayroll", () => {
  it("returns the payroll on success", async () => {
    respond(200, VALID);

    await expect(fetchPayroll("2026-07")).resolves.toMatchObject({ month: "2026-07" });
  });

  it("never serves a cached payroll", async () => {
    const spy = vi.fn(() =>
      Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(VALID) }),
    );
    vi.stubGlobal("fetch", spy);

    await fetchPayroll("2026-07");

    // Figures rendered from a cache would be wrong in a way nobody could see.
    expect(spy).toHaveBeenCalledWith(expect.stringContaining("month=2026-07"), {
      cache: "no-store",
    });
  });

  it("reports a rejected month as the reader's problem, carrying the API's own words", async () => {
    respond(400, { error: "There is no month 13." });

    await expect(fetchPayroll("2026-13")).rejects.toMatchObject({
      failure: { kind: "invalid-month", message: "There is no month 13." },
    });
  });

  it("reports any other bad status as unavailable", async () => {
    respond(500, { error: "The payroll data could not be read" });

    await expect(fetchPayroll("2026-07")).rejects.toMatchObject({
      failure: { kind: "unavailable" },
    });
  });

  it("reports an unreachable API as unavailable rather than as a bad month", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(() => Promise.reject(new Error("ECONNREFUSED"))),
    );

    await expect(fetchPayroll("2026-07")).rejects.toMatchObject({
      failure: { kind: "unavailable" },
    });
  });

  it("reports a response of the wrong shape as malformed", async () => {
    respond(200, { month: "2026-07" });

    const error = await fetchPayroll("2026-07").catch((error_: unknown) => error_);

    expect(error).toBeInstanceOf(PayrollError);
    expect((error as PayrollError).failure.kind).toBe("malformed");
  });

  it("survives a body that is not JSON at all", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(() =>
        Promise.resolve({
          ok: true,
          status: 200,
          json: () => Promise.reject(new Error("not json")),
        }),
      ),
    );

    await expect(fetchPayroll("2026-07")).rejects.toMatchObject({ failure: { kind: "malformed" } });
  });
});

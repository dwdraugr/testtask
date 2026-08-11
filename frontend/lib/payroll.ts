/**
 * The payroll response, and the only place that decides a payload is one.
 *
 * Nothing here casts. `as PayrollResponse` would compile and would be a lie: a
 * renamed field on the backend would arrive as `undefined`, get rendered into a
 * cell, and look exactly like a real figure of zero. Checking the shape at the
 * boundary turns that into an error message instead — the same reasoning that
 * governs the backend's own JSON reader.
 */

export interface DeveloperRow {
  readonly name: string;
  readonly tasks: number;
  readonly points: number;
  readonly piece: number;
  readonly fixed: number;
  readonly total: number;
  readonly activeDays: number;
  readonly commits: number;
}

export interface Totals {
  readonly tasks: number;
  readonly points: number;
  readonly piece: number;
  readonly fixed: number;
  readonly total: number;
}

interface ExcludedItem {
  readonly id: string;
  readonly subject: string | null;
  readonly detail: string;
}

export interface ReasonGroup {
  readonly code: string;
  readonly title: string;
  readonly count: number;
  /** Absent for commits, which do not affect pay. */
  readonly impact?: { readonly points: number; readonly amount: number };
  readonly items: readonly ExcludedItem[];
}

export interface ExclusionSection {
  readonly count: number;
  readonly reasons: readonly ReasonGroup[];
}

export interface Excluded {
  readonly totalCount: number;
  readonly tasks: ExclusionSection;
  readonly commits: ExclusionSection;
}

export interface Imputation {
  readonly id: string;
  readonly type: string;
  readonly median: number;
}

export interface Warning {
  readonly id: string;
  readonly code: string;
  readonly detail: string;
}

export interface PayrollResponse {
  readonly month: string;
  readonly totals: Totals;
  readonly developers: readonly DeveloperRow[];
  readonly excluded: Excluded;
  readonly imputed: readonly Imputation[];
  readonly warnings: readonly Warning[];
}

/** Why the figures could not be shown, so the screen can say something useful. */
export type PayrollFailure =
  | { readonly kind: "invalid-month"; readonly message: string }
  | { readonly kind: "unavailable"; readonly message: string }
  | { readonly kind: "malformed"; readonly message: string };

export class PayrollError extends Error {
  constructor(readonly failure: PayrollFailure) {
    super(failure.message);
    this.name = "PayrollError";
  }
}

const DEFAULT_API_URL = "http://localhost:8000";

function apiBaseUrl(): string {
  const configured = process.env["API_URL"];

  return configured !== undefined && configured !== "" ? configured : DEFAULT_API_URL;
}

export async function fetchPayroll(month: string): Promise<PayrollResponse> {
  const url = `${apiBaseUrl()}/api/payroll?month=${encodeURIComponent(month)}`;

  let response: Response;

  try {
    // Figures must be current: a payroll rendered from a cached response would
    // be wrong in a way nobody could see.
    response = await fetch(url, { cache: "no-store" });
  } catch {
    throw new PayrollError({
      kind: "unavailable",
      message: `Could not reach the payroll API at ${apiBaseUrl()}.`,
    });
  }

  const body: unknown = await response.json().catch(() => null);

  if (response.status === 400) {
    throw new PayrollError({
      kind: "invalid-month",
      message: readError(body) ?? `"${month}" is not a month the API accepts.`,
    });
  }

  if (!response.ok) {
    throw new PayrollError({
      kind: "unavailable",
      message: readError(body) ?? `The payroll API answered ${response.status}.`,
    });
  }

  try {
    return parsePayroll(body);
  } catch (error) {
    throw new PayrollError({
      kind: "malformed",
      message:
        error instanceof Error ? error.message : "The payroll API returned something unexpected.",
    });
  }
}

function readError(body: unknown): string | null {
  if (isRecord(body)) {
    const message = body["error"];

    if (typeof message === "string") {
      return message;
    }
  }

  return null;
}

export function parsePayroll(body: unknown): PayrollResponse {
  const root = record(body, "response");

  return {
    month: str(root, "month"),
    totals: parseTotals(record(root["totals"], "totals")),
    developers: list(root, "developers").map((row, index) =>
      parseDeveloper(record(row, `developers[${index}]`)),
    ),
    excluded: parseExcluded(record(root["excluded"], "excluded")),
    imputed: list(root, "imputed").map((entry, index) => {
      const item = record(entry, `imputed[${index}]`);

      return { id: str(item, "id"), type: str(item, "type"), median: num(item, "median") };
    }),
    warnings: list(root, "warnings").map((entry, index) => {
      const item = record(entry, `warnings[${index}]`);

      return { id: str(item, "id"), code: str(item, "code"), detail: str(item, "detail") };
    }),
  };
}

function parseTotals(totals: Record<string, unknown>): Totals {
  return {
    tasks: num(totals, "tasks"),
    points: num(totals, "points"),
    piece: num(totals, "piece"),
    fixed: num(totals, "fixed"),
    total: num(totals, "total"),
  };
}

function parseDeveloper(row: Record<string, unknown>): DeveloperRow {
  return {
    name: str(row, "name"),
    tasks: num(row, "tasks"),
    points: num(row, "points"),
    piece: num(row, "piece"),
    fixed: num(row, "fixed"),
    total: num(row, "total"),
    activeDays: num(row, "activeDays"),
    commits: num(row, "commits"),
  };
}

function parseExcluded(excluded: Record<string, unknown>): Excluded {
  return {
    totalCount: num(excluded, "totalCount"),
    tasks: parseSection(record(excluded["tasks"], "excluded.tasks")),
    commits: parseSection(record(excluded["commits"], "excluded.commits")),
  };
}

function parseSection(section: Record<string, unknown>): ExclusionSection {
  return {
    count: num(section, "count"),
    reasons: list(section, "reasons").map((entry, index) => {
      const group = record(entry, `reasons[${index}]`);

      return {
        code: str(group, "code"),
        title: str(group, "title"),
        count: num(group, "count"),
        ...parseImpact(group),
        items: list(group, "items").map((raw, itemIndex) => {
          const item = record(raw, `items[${itemIndex}]`);

          return {
            id: str(item, "id"),
            subject: nullableStr(item, "subject"),
            detail: str(item, "detail"),
          };
        }),
      };
    }),
  };
}

/**
 * Absent is legitimate — commit groups carry no money — but present-and-wrong
 * is not. Treating those the same is how the field the report is built around
 * disappears without a sound: a renamed `impact` would leave the group looking
 * complete, minus the number that makes it worth reading.
 */
function parseImpact(group: Record<string, unknown>): {
  impact?: { points: number; amount: number };
} {
  if (!("impact" in group)) {
    return {};
  }

  const impact = record(group["impact"], "impact");

  return { impact: { points: num(impact, "points"), amount: num(impact, "amount") } };
}

/**
 * A genuinely nullable field: a malformed record has nobody to name. Anything
 * that is neither a string nor null is a contract change, not an absence — and
 * the assignee is quoted verbatim precisely so a misspelling stays visible.
 */
function nullableStr(source: Record<string, unknown>, key: string): string | null {
  const value = source[key];

  if (value === null || value === undefined) {
    return null;
  }

  if (typeof value !== "string") {
    throw new TypeError(`Expected "${key}" to be a string or null.`);
  }

  return value;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

function record(value: unknown, where: string): Record<string, unknown> {
  if (!isRecord(value)) {
    throw new Error(`Expected ${where} to be an object.`);
  }

  return value;
}

function list(source: Record<string, unknown>, key: string): readonly unknown[] {
  const value = source[key];

  if (!Array.isArray(value)) {
    throw new TypeError(`Expected "${key}" to be an array.`);
  }

  return value;
}

function str(source: Record<string, unknown>, key: string): string {
  const value = source[key];

  if (typeof value !== "string") {
    throw new TypeError(`Expected "${key}" to be a string.`);
  }

  return value;
}

function num(source: Record<string, unknown>, key: string): number {
  const value = source[key];

  if (typeof value !== "number" || !Number.isFinite(value)) {
    throw new TypeError(`Expected "${key}" to be a number.`);
  }

  return value;
}

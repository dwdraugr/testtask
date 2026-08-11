import { MonthPicker } from "@/components/MonthPicker";
import { ExcludedPanel } from "@/components/ExcludedPanel";
import { PayrollTable } from "@/components/PayrollTable";
import { monthLabel } from "@/lib/format";
import { fetchPayroll, PayrollError, type PayrollFailure } from "@/lib/payroll";

// Matches the sample dataset. Real files from another period open empty until
// a month is chosen, which the audit reports as period_outside_data.
const DEFAULT_MONTH = "2026-07";

const HEADINGS: Readonly<Record<PayrollFailure["kind"], string>> = {
  "invalid-month": "That month cannot be reported",
  malformed: "The payroll API returned something unexpected",
  unavailable: "The figures could not be loaded",
};

/**
 * Fetched on the server, so the screen never renders before its data exists and
 * there is no loading state to get wrong. Only the table is a client component,
 * because only sorting needs interactivity.
 *
 * Typed explicitly rather than with Next's generated PageProps helper: that type
 * only exists after a build has written .next/types, and `npm run typecheck` on
 * a fresh clone should not depend on having run the app first.
 */
export default async function Home({
  searchParams,
}: Readonly<{
  // A Promise since Next 16 — synchronous access to search params is gone.
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}>) {
  const params = await searchParams;
  const requested = params["month"];
  const month = typeof requested === "string" && requested !== "" ? requested : DEFAULT_MONTH;

  return (
    <main>
      <header className="page-header">
        <div>
          <h1>Payroll</h1>
          <p className="subtitle">
            Fixed salary plus $25 per story point closed in {monthLabel(month)}
          </p>
        </div>
        {/* Keyed so a Back navigation remounts it: the input is seeded from the
            URL once, and without a remount it keeps the month the reader typed
            while the table shows the one they went back to. */}
        <MonthPicker key={month} month={month} />
      </header>

      <Report month={month} />
    </main>
  );
}

async function Report({ month }: Readonly<{ month: string }>) {
  let payroll;

  try {
    payroll = await fetchPayroll(month);
  } catch (error) {
    if (error instanceof PayrollError) {
      return <Failure failure={error.failure} />;
    }

    throw error;
  }

  return (
    <>
      <PayrollTable developers={payroll.developers} totals={payroll.totals} />
      <ExcludedPanel
        excluded={payroll.excluded}
        imputed={payroll.imputed}
        warnings={payroll.warnings}
      />
    </>
  );
}

/**
 * No table at all on failure. Rendering an empty one would look like a payroll
 * where nobody is owed anything, which is the most expensive thing this screen
 * could imply.
 */
function Failure({ failure }: Readonly<{ failure: PayrollFailure }>) {
  const heading = HEADINGS[failure.kind];

  return (
    <section className="failure" role="alert">
      <h2>{heading}</h2>
      <p>{failure.message}</p>
      {failure.kind === "unavailable" && (
        <p className="hint">
          Start the backend with <code>make back</code>, or point <code>API_URL</code> at it.
        </p>
      )}
    </section>
  );
}

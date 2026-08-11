/**
 * Formatting for figures that get compared down a column.
 *
 * Money always carries two decimals even when they are zeros: a column where
 * some rows read $4,000 and others $4,062.50 is harder to scan than one where
 * every decimal point sits in the same place.
 */

const MONEY = new Intl.NumberFormat("en-US", {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});

export function money(value: number): string {
  return `$${MONEY.format(value)}`;
}

/**
 * Points, on the other hand, drop their decimals when there are none. A column
 * of "5.00" would imply a precision the estimates do not have — but 2.5 has to
 * survive, because half a point is fifty cents.
 */
export function points(value: number): string {
  return Number.isInteger(value) ? String(value) : String(Number(value.toFixed(2)));
}

/** "2026-07" as something a person reads without decoding. */
export function monthLabel(month: string): string {
  const parsed = /^(\d{4})-(\d{2})$/.exec(month);

  if (parsed === null) {
    return month;
  }

  const [, year, monthNumber] = parsed;

  if (year === undefined || monthNumber === undefined) {
    return month;
  }

  const index = Number(monthNumber) - 1;

  if (!Number.isInteger(index) || index < 0 || index > 11) {
    return month;
  }

  const names = [
    "January",
    "February",
    "March",
    "April",
    "May",
    "June",
    "July",
    "August",
    "September",
    "October",
    "November",
    "December",
  ];

  return `${names[index] ?? month} ${year}`;
}

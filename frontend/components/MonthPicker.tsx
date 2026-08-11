"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

/**
 * Which month is being reported, and how to change it.
 *
 * The month lives in the address rather than in component state, so a view can
 * be shared or reloaded and show the same period — and so there is one source
 * of truth instead of a state variable that can drift from the URL.
 */
export function MonthPicker({ month }: Readonly<{ month: string }>) {
  const router = useRouter();
  const [value, setValue] = useState(month);

  return (
    <form
      className="month-picker"
      onSubmit={(event) => {
        event.preventDefault();
        router.push(`/?month=${encodeURIComponent(value)}`);
      }}
    >
      <label htmlFor="month">Month</label>
      <input
        id="month"
        name="month"
        type="month"
        value={value}
        onChange={(event) => {
          setValue(event.target.value);
        }}
      />
      <button type="submit">Show</button>
    </form>
  );
}

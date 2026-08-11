import type { Metadata } from "next";
import type { ReactNode } from "react";
import "./globals.css";

export const metadata: Metadata = {
  title: "Payroll",
  description: "Monthly developer payout: fixed salary plus piece rate per story point",
};

// Typed explicitly rather than with Next's generated LayoutProps<"/"> global:
// that type only exists after a build has written .next/types, so `npm run
// typecheck` on a fresh clone would fail before anyone ran the app.
export default function RootLayout({ children }: Readonly<{ children: ReactNode }>) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}

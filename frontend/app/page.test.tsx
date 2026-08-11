import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import Home from "./page";

describe("Home", () => {
  it("renders the payroll heading", () => {
    render(<Home />);

    expect(screen.getByRole("heading", { name: "Payroll" })).toBeInTheDocument();
  });
});

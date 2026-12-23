import { render, screen } from "@testing-library/react";
import SignalBadge from "../components/SignalBadge";

const EXPECTED_SIGNALS = {
  firstAppearance: { label: "FIRST APPEARANCE", className: "signal-first-appearance" },
  keyCreator: { label: "KEY CREATOR", className: "signal-key-creator" },
  movieSpec: { label: "MOVIE SPEC", className: "signal-movie-spec" },
  deathIssue: { label: "DEATH ISSUE", className: "signal-death" },
  issueOne: { label: "#1 ISSUE", className: "signal-issue-one" },
  storyArc: { label: "ARC START", className: "signal-story-arc" },
};

describe("SignalBadge", () => {
  test.each(Object.entries(EXPECTED_SIGNALS))(
    "renders correct label for %s",
    (type, { label }) => {
      render(<SignalBadge type={type} />);
      expect(screen.getByText(label)).toBeInTheDocument();
    }
  );

  test("renders nothing for unknown type", () => {
    const { container } = render(<SignalBadge type="unknown" />);
    expect(container.innerHTML).toBe("");
  });

  test.each(Object.entries(EXPECTED_SIGNALS))(
    "applies correct CSS class for %s",
    (type, { className }) => {
      render(<SignalBadge type={type} />);
      const badge = screen.getByText(EXPECTED_SIGNALS[type].label);
      expect(badge).toHaveClass("signal-badge");
      expect(badge).toHaveClass(className);
    }
  );

  test("sets title from detail prop", () => {
    render(<SignalBadge type="firstAppearance" detail="Spider-Man" />);
    const badge = screen.getByText("FIRST APPEARANCE");
    expect(badge).toHaveAttribute("title", "Spider-Man");
  });
});

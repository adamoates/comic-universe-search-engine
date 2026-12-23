import { render, screen } from "@testing-library/react";
import ScoreGauge from "../components/ScoreGauge";

describe("ScoreGauge", () => {
  test("renders score value", () => {
    render(<ScoreGauge score={42} />);
    expect(screen.getByText("42")).toBeInTheDocument();
  });

  test("applies score-high class for score >= 50", () => {
    const { container } = render(<ScoreGauge score={75} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-high");
  });

  test("applies score-high class for exactly 50", () => {
    const { container } = render(<ScoreGauge score={50} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-high");
  });

  test("applies score-medium class for score 25-49", () => {
    const { container } = render(<ScoreGauge score={35} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-medium");
  });

  test("applies score-medium class for exactly 25", () => {
    const { container } = render(<ScoreGauge score={25} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-medium");
  });

  test("applies score-low class for score 10-24", () => {
    const { container } = render(<ScoreGauge score={15} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-low");
  });

  test("applies score-low class for exactly 10", () => {
    const { container } = render(<ScoreGauge score={10} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-low");
  });

  test("applies score-none class for score < 10", () => {
    const { container } = render(<ScoreGauge score={5} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-none");
  });

  test("applies score-none class for score 0", () => {
    const { container } = render(<ScoreGauge score={0} />);
    const gauge = container.querySelector(".score-gauge");
    expect(gauge).toHaveClass("score-none");
  });
});

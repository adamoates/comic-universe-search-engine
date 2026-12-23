import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import ReleaseTracker from "./ReleaseTracker";
import { apiGet, apiPost } from "../lib/api";

// The ticket mocks ../lib/api (not fetch) so the section's contract is the
// endpoint itself: GET /api/releases/new-this-week -> {releases: Release[]}.
vi.mock("../lib/api", () => ({
  apiGet: vi.fn(),
  apiPost: vi.fn(),
}));

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const NEW_WEEK = "/api/releases/new-this-week";

const TRACKED = [
  {
    id: 1,
    name: "Detective Comics",
    resource_type: "volume",
    image: null,
    publisher: "DC Comics",
    created_at: "2026-01-05T00:00:00.000000Z",
    last_checked: null,
  },
];

// Release shape from the spec: name falls back to the volume name, dates are
// YYYY-MM-DD, image is the Comic Vine image object.
const RELEASE = {
  id: 101,
  name: "Batman #50",
  issueNumber: "50",
  storeDate: "2026-12-23",
  coverDate: "2026-12-23",
  releaseDate: "2026-12-23",
  image: {
    small_url: "http://cv.example.test/batman50.jpg",
    medium_url: "http://cv.example.test/batman50_2x.jpg",
  },
  volume: { id: 7, name: "Batman" },
  volumeName: "Batman",
  trackedItemId: 3,
};

const renderTracker = () =>
  render(
    <ReleaseTracker
      trackedItems={TRACKED}
      onUntrack={() => {}}
      onRefresh={() => {}}
    />
  );

const newWeekCalls = () => apiGet.mock.calls.filter(([path]) => path === NEW_WEEK);

describe("ReleaseTracker new-this-week section", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    // Default: every endpoint answers with an empty list.
    apiGet.mockImplementation(() => Promise.resolve({ releases: [] }));
    apiPost.mockResolvedValue({ checked: 1, newReleases: 0, releases: [] });
  });

  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
  });

  it("renders cover, volume name, issue number and date for each release", async () => {
    apiGet.mockImplementation((path) =>
      path === NEW_WEEK
        ? Promise.resolve({ releases: [RELEASE] })
        : Promise.resolve({ releases: [] })
    );

    renderTracker();

    expect(await screen.findByRole("heading", { name: "New this week" })).toBeTruthy();
    // Issue name and number in the card heading.
    expect(screen.getByRole("heading", { name: /Batman #50/ })).toBeTruthy();
    // Volume name on its own line (the tracked list uses a different series).
    expect(screen.getByText("Batman")).toBeTruthy();
    // Date formatted by the existing formatDate helper.
    expect(screen.getByText("Dec 23, 2026")).toBeTruthy();
    // Cover comes from image.small_url, upgraded to https, lazy loaded.
    const img = screen.getByRole("img", { name: "Batman #50" });
    expect(img.getAttribute("src")).toBe("https://cv.example.test/batman50.jpg");
    expect(img.getAttribute("loading")).toBe("lazy");
    // 2x slot: the next size up is offered for high-density screens.
    expect(img.getAttribute("srcset")).toContain("batman50_2x.jpg 2x");
  });

  it("shows the empty state when the list is empty", async () => {
    renderTracker();

    expect(await screen.findByRole("heading", { name: "New this week" })).toBeTruthy();
    expect(await screen.findByText(/no new releases this week/i)).toBeTruthy();
  });

  it("requests the endpoint exactly once on mount", async () => {
    renderTracker();

    await screen.findByRole("heading", { name: "New this week" });
    // Let any duplicate effect run settle before counting.
    await new Promise((r) => setTimeout(r, 0));
    expect(newWeekCalls()).toHaveLength(1);
    // The section only mounts for signed-in users, so no other auth-only
    // request fires on mount either.
    expect(apiGet).toHaveBeenCalledTimes(1);
  });

  it("ignores a response that arrives after unmount", async () => {
    let resolveGet;
    apiGet.mockImplementation((path) =>
      path === NEW_WEEK
        ? new Promise((resolve) => {
            resolveGet = resolve;
          })
        : Promise.resolve({ releases: [] })
    );

    const { unmount } = renderTracker();
    await waitFor(() => expect(newWeekCalls()).toHaveLength(1));
    const signal = newWeekCalls()[0][1]?.signal;
    expect(signal).toBeDefined();

    unmount();
    // Unmount aborts the in-flight request...
    expect(signal.aborted).toBe(true);
    // ...and the late payload never reaches state: no update, no crash.
    resolveGet({ releases: [RELEASE] });
    await new Promise((r) => setTimeout(r, 0));
    expect(screen.queryByText("Batman #50")).toBeNull();
  });

  it("shows an inline error instead of a console.error on a 502", async () => {
    const consoleError = vi.spyOn(console, "error").mockImplementation(() => {});
    apiGet.mockImplementation((path) =>
      path === NEW_WEEK
        ? Promise.reject(
            Object.assign(new Error("Bad Gateway"), { name: "ApiError", status: 502 })
          )
        : Promise.resolve({ releases: [] })
    );

    renderTracker();

    expect(await screen.findByText("Couldn't load new releases")).toBeTruthy();
    expect(consoleError).not.toHaveBeenCalled();
    consoleError.mockRestore();
  });

  it("Check Now refetches the section", async () => {
    renderTracker();

    await screen.findByRole("heading", { name: "New this week" });
    expect(newWeekCalls()).toHaveLength(1);

    fireEvent.click(screen.getByRole("button", { name: /check now/i }));

    await waitFor(() => expect(apiPost).toHaveBeenCalledWith("/api/releases/check"));
    await waitFor(() => expect(newWeekCalls()).toHaveLength(2));
  });
});

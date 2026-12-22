import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import EnrichmentPanel from "./EnrichmentPanel";

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const fakeResponse = (status, body) => ({
  ok: status >= 200 && status < 300,
  status,
  json: async () => body,
});

const HERO = {
  id: 70,
  name: "Batman",
  powerstats: { intelligence: 100, strength: 26, speed: 27, durability: 50, power: 47, combat: 100 },
  appearance: { gender: "Male", race: "Human", height: ["6'2", "188 cm"], weight: ["210 lb", "95 kg"] },
  biography: {
    fullName: "Bruce Wayne",
    placeOfBirth: "Crest Hill, Bristol Township; Gotham County",
    firstAppearance: "Detective Comics #27",
    publisher: "DC Comics",
    alignment: "good",
  },
  connections: { groupAffiliation: "Batman Family, Justice League, Outsiders", relatives: "-" },
  image: { md: "https://example.test/batman.jpg" },
};

const BOOK = {
  googleId: "g1",
  title: "Batman: Year One",
  authors: ["Frank Miller", "David Mazzucchelli"],
  publisher: "DC Comics",
  publishedDate: "2005",
  pageCount: 144,
  categories: ["Comics & Graphic Novels"],
  isbn: { isbn_13: "9781401207526" },
  listPrice: null,
  retailPrice: { amount: 14.99, currency: "USD" },
  previewLink: "http://books.google.com/books?id=g1",
  thumbnail: "http://books.google.com/books/content?id=g1&img=1",
};

describe("EnrichmentPanel", () => {
  let routes;
  let requests;

  beforeEach(() => {
    requests = [];
    routes = {};
    vi.stubGlobal(
      "fetch",
      vi.fn((url) => {
        requests.push(url);
        const handler = Object.entries(routes).find(([prefix]) => url.startsWith(prefix));
        return handler ? handler[1](url) : Promise.resolve(fakeResponse(404, { error: "nope" }));
      })
    );
  });

  afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
  });

  it("shows power stats, profile and affiliations for a character", async () => {
    routes["/api/enrich/character/"] = () => Promise.resolve(fakeResponse(200, HERO));
    routes["/api/enrich/book"] = () => Promise.resolve(fakeResponse(200, { results: [] }));

    render(<EnrichmentPanel kind="character" name="Batman" />);

    expect(await screen.findByText("Power Stats")).toBeTruthy();
    expect(screen.getByText("intelligence")).toBeTruthy();
    expect(screen.getByText("Detective Comics #27")).toBeTruthy();
    expect(screen.getByText("DC Comics")).toBeTruthy();
    expect(screen.getByText("Good")).toBeTruthy();
    expect(screen.getByText("6'2 / 188 cm")).toBeTruthy();
    expect(screen.getByText("Justice League")).toBeTruthy();
    // Unknown values ("-") are never shown.
    expect(screen.queryByText("Relatives")).toBeNull();
    expect(requests).toContain("/api/enrich/character/Batman");
  });

  it("notes when the stats belong to a differently named hero", async () => {
    routes["/api/enrich/character/"] = () => Promise.resolve(fakeResponse(200, HERO));
    routes["/api/enrich/book"] = () => Promise.resolve(fakeResponse(200, { results: [] }));

    render(<EnrichmentPanel kind="character" name="Bruce" />);

    expect(await screen.findByText(/Matched SuperHero entry/)).toBeTruthy();
    expect(screen.getByText("Batman")).toBeTruthy();
  });

  it("lists collected editions with https images and safe external links", async () => {
    routes["/api/enrich/book"] = () => Promise.resolve(fakeResponse(200, { results: [BOOK] }));

    const { container } = render(<EnrichmentPanel kind="issue" name="Batman: Year One" />);

    expect(await screen.findByText("Collected Editions")).toBeTruthy();
    expect(screen.getByText("Batman: Year One")).toBeTruthy();
    expect(screen.getByText("Frank Miller, David Mazzucchelli")).toBeTruthy();
    expect(screen.getByText(/USD 14\.99/)).toBeTruthy();
    // Decorative thumbnail (alt=""): the title beside it is the accessible name.
    expect(container.querySelector("img.book-thumb").getAttribute("src")).toMatch(/^https:\/\//);
    const link = screen.getByRole("link", { name: /Batman: Year One/ });
    expect(link.getAttribute("href")).toMatch(/^https:\/\//);
    expect(link.getAttribute("target")).toBe("_blank");
    expect(link.getAttribute("rel")).toContain("noopener");
    // Issues never ask the SuperHero API.
    expect(requests.some((u) => u.startsWith("/api/enrich/character/"))).toBe(false);
    expect(requests).toContain("/api/enrich/book?title=Batman%3A%20Year%20One");
  });

  it("renders nothing when every source fails or has no match", async () => {
    routes["/api/enrich/character/"] = () =>
      Promise.resolve(fakeResponse(404, { error: "Character not found in SuperHero API" }));
    routes["/api/enrich/book"] = () => Promise.resolve(fakeResponse(429, { error: "rate limited" }));
    const consoleError = vi.spyOn(console, "error").mockImplementation(() => {});

    const { container } = render(<EnrichmentPanel kind="character" name="Nobody" />);

    await waitFor(() => expect(requests.length).toBe(2));
    await waitFor(() => expect(container.querySelector(".loading-text")).toBeNull());
    expect(container.textContent).toBe("");
    expect(consoleError).not.toHaveBeenCalled();
    consoleError.mockRestore();
  });

  it("ignores a slow response for a previously selected name", async () => {
    let releaseFirst;
    routes["/api/enrich/book"] = () => Promise.resolve(fakeResponse(200, { results: [] }));
    routes["/api/enrich/character/Superman"] = () =>
      new Promise((resolve) => {
        releaseFirst = () => resolve(fakeResponse(200, { ...HERO, id: 1, name: "Superman", biography: { ...HERO.biography, publisher: "Old Publisher" } }));
      });
    routes["/api/enrich/character/Batman"] = () => Promise.resolve(fakeResponse(200, HERO));

    const { rerender } = render(<EnrichmentPanel kind="character" name="Superman" />);
    rerender(<EnrichmentPanel kind="character" name="Batman" />);

    expect(await screen.findByText("Detective Comics #27")).toBeTruthy();
    releaseFirst();
    await new Promise((r) => setTimeout(r, 0));
    expect(screen.queryByText("Old Publisher")).toBeNull();
  });

  it("sends the real name hint so the right hero is matched", async () => {
    routes["/api/enrich/character/"] = () => Promise.resolve(fakeResponse(200, HERO));
    routes["/api/enrich/book"] = () => Promise.resolve(fakeResponse(200, { results: [] }));

    render(<EnrichmentPanel kind="character" name="Batman" realName="Bruce Thomas Wayne" />);

    expect(await screen.findByText("Power Stats")).toBeTruthy();
    expect(requests).toContain("/api/enrich/character/Batman?realName=Bruce%20Thomas%20Wayne");
  });

  it("skips all requests without a name", () => {
    const { container } = render(<EnrichmentPanel kind="character" name="" />);
    expect(requests).toEqual([]);
    expect(container.textContent).toBe("");
  });
});

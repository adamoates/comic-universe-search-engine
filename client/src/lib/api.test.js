import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  ApiError,
  apiDelete,
  apiGet,
  apiPost,
  apiPut,
  ensureCsrfCookie,
} from "./api";

// Minimal Response-like stub: the helpers only use ok, status and json().
const fakeResponse = (status, body) => ({
  ok: status >= 200 && status < 300,
  status,
  json: async () => body,
});

const COOKIE = 'XSRF-TOKEN=abc%2Fdef';
const DECODED = 'abc/def';

describe("api client", () => {
  let fetchMock;

  beforeEach(() => {
    // Fresh cookie jar per test.
    for (const part of document.cookie.split(";")) {
      const name = part.split("=")[0].trim();
      if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT`;
    }
    fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("GET sends credentials same-origin and Accept: application/json", async () => {
    fetchMock.mockResolvedValue(fakeResponse(200, { results: [] }));

    const data = await apiGet("/api/search?query=spider");

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, options] = fetchMock.mock.calls[0];
    expect(url).toBe("/api/search?query=spider");
    expect(options.credentials).toBe("same-origin");
    expect(options.headers.Accept).toBe("application/json");
    expect(data).toEqual({ results: [] });
  });

  it("POST without an XSRF cookie fetches /sanctum/csrf-cookie first", async () => {
    fetchMock.mockImplementation((url) => {
      if (url === "/sanctum/csrf-cookie") {
        // Simulate Laravel setting the cookie via Set-Cookie.
        document.cookie = COOKIE;
        return Promise.resolve(fakeResponse(204, null));
      }
      return Promise.resolve(fakeResponse(201, { success: true }));
    });

    await apiPost("/api/releases/track", { comicVineId: "1" });

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
      "/sanctum/csrf-cookie",
      "/api/releases/track",
    ]);
    const csrfOptions = fetchMock.mock.calls[0][1];
    expect(csrfOptions.credentials).toBe("same-origin");
  });

  it("POST with an existing cookie sends the decoded token and skips csrf-cookie", async () => {
    document.cookie = COOKIE;
    fetchMock.mockResolvedValue(fakeResponse(200, { success: true }));

    await apiPost("/api/releases/check");

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, options] = fetchMock.mock.calls[0];
    expect(url).toBe("/api/releases/check");
    expect(options.headers["X-XSRF-TOKEN"]).toBe(DECODED);
    expect(options.credentials).toBe("same-origin");
    expect(options.headers.Accept).toBe("application/json");
  });

  it("PUT and DELETE also send the sanctum headers", async () => {
    document.cookie = COOKIE;
    fetchMock.mockResolvedValue(fakeResponse(200, { success: true }));

    await apiPut("/api/releases/notifications/5/read");
    await apiDelete("/api/releases/track/5");

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
      "/api/releases/notifications/5/read",
      "/api/releases/track/5",
    ]);
    for (const [, options] of fetchMock.mock.calls) {
      expect(options.headers["X-XSRF-TOKEN"]).toBe(DECODED);
      expect(options.credentials).toBe("same-origin");
    }
  });

  it("throws ApiError with message and status from a 422 error body", async () => {
    fetchMock.mockResolvedValue(
      fakeResponse(422, { error: "x", errors: { query: ["required"] } })
    );

    const err = await apiGet("/api/search").catch((e) => e);

    expect(err).toBeInstanceOf(ApiError);
    expect(err.message).toBe("x");
    expect(err.status).toBe(422);
    expect(err.errors).toEqual({ query: ["required"] });
  });

  it("falls back to Request failed (<status>) when the body has no error field", async () => {
    fetchMock.mockResolvedValue(fakeResponse(500, {}));

    const err = await apiGet("/api/search").catch((e) => e);

    expect(err).toBeInstanceOf(ApiError);
    expect(err.message).toBe("Request failed (500)");
    expect(err.status).toBe(500);
  });

  it("passes the abort signal through to fetch", async () => {
    const controller = new AbortController();
    fetchMock.mockResolvedValue(fakeResponse(200, {}));

    await apiGet("/api/search", { signal: controller.signal });

    const [, options] = fetchMock.mock.calls[0];
    expect(options.signal).toBe(controller.signal);
  });

  it("ensureCsrfCookie is a no-op when the cookie already exists", async () => {
    document.cookie = COOKIE;

    await ensureCsrfCookie();

    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("sends a JSON body on POST/PUT", async () => {
    document.cookie = COOKIE;
    fetchMock.mockResolvedValue(fakeResponse(200, { success: true }));

    await apiPost("/api/releases/track", { comicVineId: "42" });

    const [, options] = fetchMock.mock.calls[0];
    expect(options.method).toBe("POST");
    expect(options.headers["Content-Type"]).toBe("application/json");
    expect(JSON.parse(options.body)).toEqual({ comicVineId: "42" });
  });
});

import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { AuthProvider, useAuth } from "./AuthContext";

// React 19 requires the act environment flag when testing-library drives renders.
globalThis.IS_REACT_ACT_ENVIRONMENT = true;

// Minimal Response-like stub: the api helpers only use ok, status and json().
const fakeResponse = (status, body) => ({
  ok: status >= 200 && status < 300,
  status,
  json: async () => body,
});

const COOKIE = "XSRF-TOKEN=abc%2Fdef";
const USER = { id: 1, name: "Ada", email: "ada@example.com" };

// A probe component that exposes the auth context so tests can drive it.
function Probe() {
  const { user, loading, login, register, logout } = useAuth();
  return (
    <div>
      <span data-testid="state">
        {loading ? "loading" : user ? `user:${user.email}` : "signed-out"}
      </span>
      <button onClick={() => login("ada@example.com", "secret123")}>
        sign in
      </button>
      <button onClick={() => register("Ada", "ada@example.com", "secret123", "secret123")}>
        register
      </button>
      <button onClick={logout}>sign out</button>
    </div>
  );
}

describe("AuthContext", () => {
  let fetchMock;
  let signedIn;
  let requests;

  beforeEach(() => {
    // Fresh cookie jar per test.
    for (const part of document.cookie.split(";")) {
      const name = part.split("=")[0].trim();
      if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT`;
    }
    signedIn = false;
    requests = [];
    fetchMock = vi.fn((url, options = {}) => {
      const method = options.method || "GET";
      requests.push({ url, method, body: options.body ? JSON.parse(options.body) : null });
      if (url === "/sanctum/csrf-cookie") {
        document.cookie = COOKIE;
        return Promise.resolve(fakeResponse(204, null));
      }
      if (url === "/login" && method === "POST") {
        signedIn = true;
        return Promise.resolve(fakeResponse(204, null));
      }
      if (url === "/register" && method === "POST") {
        signedIn = true;
        return Promise.resolve(fakeResponse(201, USER));
      }
      if (url === "/logout" && method === "POST") {
        signedIn = false;
        return Promise.resolve(fakeResponse(204, null));
      }
      if (url === "/api/user") {
        return signedIn
          ? Promise.resolve(fakeResponse(200, USER))
          : Promise.resolve(fakeResponse(401, { error: "Unauthenticated" }));
      }
      return Promise.resolve(fakeResponse(404, {}));
    });
    vi.stubGlobal("fetch", fetchMock);
  });

  afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
  });

  it("resolves user=null on 401 without throwing or logging", async () => {
    const consoleError = vi.spyOn(console, "error").mockImplementation(() => {});
    signedIn = false;

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    );

    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("signed-out");
    });
    expect(requests.some((r) => r.url === "/api/user")).toBe(true);
    const logged = consoleError.mock.calls.flat().join(" ");
    expect(logged).not.toMatch(/401|Unauthenticated|ApiError/);
    consoleError.mockRestore();
  });

  it("login posts the credentials then refetches the user", async () => {
    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    );
    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("signed-out");
    });

    fireEvent.click(screen.getByText("sign in"));

    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("user:ada@example.com");
    });
    const loginCall = requests.find((r) => r.url === "/login");
    expect(loginCall).toBeDefined();
    expect(loginCall.method).toBe("POST");
    expect(loginCall.body).toEqual({ email: "ada@example.com", password: "secret123" });
    // The user was refetched after the successful login.
    expect(requests.filter((r) => r.url === "/api/user").length).toBeGreaterThanOrEqual(2);
  });

  it("register posts the form then refetches the user", async () => {
    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    );
    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("signed-out");
    });

    fireEvent.click(screen.getByText("register"));

    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("user:ada@example.com");
    });
    const registerCall = requests.find((r) => r.url === "/register");
    expect(registerCall).toBeDefined();
    expect(registerCall.body).toEqual({
      name: "Ada",
      email: "ada@example.com",
      password: "secret123",
      password_confirmation: "secret123",
    });
  });

  it("logout clears the user", async () => {
    signedIn = true; // start authenticated
    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    );
    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("user:ada@example.com");
    });

    fireEvent.click(screen.getByText("sign out"));

    await waitFor(() => {
      expect(screen.getByTestId("state").textContent).toBe("signed-out");
    });
    expect(requests.some((r) => r.url === "/logout" && r.method === "POST")).toBe(true);
  });
});

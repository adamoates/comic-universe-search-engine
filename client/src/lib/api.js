const CSRF_COOKIE = "XSRF-TOKEN";

export class ApiError extends Error {
  constructor(message, status, errors) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    if (errors !== undefined) {
      this.errors = errors;
    }
  }
}

const getCookie = (name) => {
  for (const part of document.cookie.split(";")) {
    const [cookieName, ...rest] = part.trim().split("=");
    if (cookieName === name) return rest.join("=");
  }
  return null;
};

// Sanctum SPA bootstrapping: fetch the CSRF cookie once, only when absent.
export async function ensureCsrfCookie() {
  if (getCookie(CSRF_COOKIE)) return;
  await fetch("/sanctum/csrf-cookie", { credentials: "same-origin" });
}

async function request(method, path, { body, signal } = {}) {
  const headers = { Accept: "application/json" };

  if (method !== "GET") {
    await ensureCsrfCookie();
    const token = getCookie(CSRF_COOKIE);
    if (token) {
      headers["X-XSRF-TOKEN"] = decodeURIComponent(token);
    }
    if (body !== undefined) {
      headers["Content-Type"] = "application/json";
    }
  }

  const res = await fetch(path, {
    method,
    headers,
    credentials: "same-origin",
    signal,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  let data = null;
  try {
    data = await res.json();
  } catch {
    // 204s and empty bodies are fine.
  }

  if (!res.ok) {
    throw new ApiError(
      data?.error || `Request failed (${res.status})`,
      res.status,
      data?.errors
    );
  }

  return data;
}

export const apiGet = (path, options = {}) => request("GET", path, options);
export const apiPost = (path, body) => request("POST", path, { body });
export const apiPut = (path, body) => request("PUT", path, { body });
export const apiDelete = (path) => request("DELETE", path);

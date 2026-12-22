import { createContext, useCallback, useContext, useEffect, useState } from "react";
import { apiGet, apiPost } from "../lib/api";

const AuthContext = createContext(null);

// Loads the signed-in user from /api/session on mount. Signed out is a 200
// with user = null, so the browser never logs a 401 just for opening the app.
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  const fetchUser = useCallback(async () => {
    try {
      const data = await apiGet("/api/session");
      setUser(data?.user ?? null);
    } catch {
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchUser();
  }, [fetchUser]);

  const login = useCallback(
    async (email, password) => {
      await apiPost("/login", { email, password });
      await fetchUser();
    },
    [fetchUser]
  );

  const register = useCallback(
    async (name, email, password, password_confirmation) => {
      await apiPost("/register", {
        name,
        email,
        password,
        password_confirmation,
      });
      await fetchUser();
    },
    [fetchUser]
  );

  const logout = useCallback(async () => {
    try {
      await apiPost("/logout");
    } catch {
      // Already signed out or session gone — clearing local state is enough.
    } finally {
      setUser(null);
    }
  }, []);

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error("useAuth must be used within an AuthProvider");
  }
  return context;
}

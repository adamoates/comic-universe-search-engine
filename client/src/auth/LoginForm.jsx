import { useState } from "react";
import { useAuth } from "./AuthContext";

function LoginForm({ onSwitchToRegister }) {
  const { login } = useAuth();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      await login(email, password);
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <form className="auth-form" onSubmit={handleSubmit}>
      <h2>Sign in</h2>
      {error && <p className="error auth-error">{error}</p>}
      <input
        type="email"
        className="search-input auth-input"
        value={email}
        onChange={(e) => setEmail(e.target.value)}
        placeholder="Email"
        autoComplete="email"
        required
      />
      <input
        type="password"
        className="search-input auth-input"
        value={password}
        onChange={(e) => setPassword(e.target.value)}
        placeholder="Password"
        autoComplete="current-password"
        required
      />
      <button type="submit" className="search-btn auth-submit" disabled={submitting}>
        {submitting ? "Signing in..." : "Sign in"}
      </button>
      {onSwitchToRegister && (
        <button
          type="button"
          className="auth-switch"
          onClick={onSwitchToRegister}
        >
          Need an account? Register
        </button>
      )}
    </form>
  );
}

export default LoginForm;

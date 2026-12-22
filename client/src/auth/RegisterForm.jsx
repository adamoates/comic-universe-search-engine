import { useState } from "react";
import { useAuth } from "./AuthContext";

function RegisterForm({ onSwitchToLogin }) {
  const { register } = useAuth();
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      await register(name, email, password, passwordConfirmation);
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <form className="auth-form" onSubmit={handleSubmit}>
      <h2>Create account</h2>
      {error && <p className="error auth-error">{error}</p>}
      <input
        type="text"
        className="search-input auth-input"
        value={name}
        onChange={(e) => setName(e.target.value)}
        placeholder="Name"
        autoComplete="name"
        required
      />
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
        autoComplete="new-password"
        required
      />
      <input
        type="password"
        className="search-input auth-input"
        value={passwordConfirmation}
        onChange={(e) => setPasswordConfirmation(e.target.value)}
        placeholder="Confirm password"
        autoComplete="new-password"
        required
      />
      <button type="submit" className="search-btn auth-submit" disabled={submitting}>
        {submitting ? "Creating account..." : "Register"}
      </button>
      {onSwitchToLogin && (
        <button type="button" className="auth-switch" onClick={onSwitchToLogin}>
          Already have an account? Sign in
        </button>
      )}
    </form>
  );
}

export default RegisterForm;

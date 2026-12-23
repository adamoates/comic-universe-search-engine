import { useState, useEffect } from "react";
import { apiGet, apiPut } from "../services/api";
import { useToast } from "../context/ToastContext";

const PUBLISHERS = ["Marvel", "DC Comics", "Image", "Dark Horse Comics", "IDW Publishing", "BOOM! Studios"];
const SIGNAL_TYPES = [
  { key: "firstAppearance", label: "First Appearance" },
  { key: "keyCreator", label: "Key Creator" },
  { key: "movieSpec", label: "Movie/TV Spec" },
  { key: "deathIssue", label: "Death Issue" },
  { key: "issueOne", label: "#1 Issue" },
  { key: "storyArc", label: "Story Arc" },
];

function SettingsPage() {
  const toast = useToast();
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [prefs, setPrefs] = useState({
    minScore: 0,
    publishers: PUBLISHERS.reduce((acc, p) => ({ ...acc, [p]: true }), {}),
    signals: SIGNAL_TYPES.reduce((acc, s) => ({ ...acc, [s.key]: true }), {}),
  });

  useEffect(() => {
    fetchPreferences();
  }, []);

  const fetchPreferences = async () => {
    try {
      const data = await apiGet("/releases/preferences");
      if (data && !data.error) {
        setPrefs((prev) => ({
          minScore: data.minScore ?? prev.minScore,
          publishers: data.publishers ?? prev.publishers,
          signals: data.signals ?? prev.signals,
        }));
      }
    } catch {
      // 404 is expected if backend doesn't have this endpoint yet
    } finally {
      setLoading(false);
    }
  };

  const savePreferences = async (e) => {
    e.preventDefault();
    setSaving(true);
    try {
      await apiPut("/releases/preferences", prefs);
      toast.success("Preferences saved");
    } catch {
      toast.error("Could not save preferences. The backend may not support this yet.");
    } finally {
      setSaving(false);
    }
  };

  const togglePublisher = (pub) => {
    setPrefs((prev) => ({
      ...prev,
      publishers: { ...prev.publishers, [pub]: !prev.publishers[pub] },
    }));
  };

  const toggleSignal = (key) => {
    setPrefs((prev) => ({
      ...prev,
      signals: { ...prev.signals, [key]: !prev.signals[key] },
    }));
  };

  if (loading) {
    return (
      <div className="settings-page">
        <h2>Settings</h2>
        <p className="loading-text">Loading preferences...</p>
      </div>
    );
  }

  return (
    <div className="settings-page">
      <h2>Settings</h2>
      <form onSubmit={savePreferences}>
        <section className="settings-section">
          <h3>Minimum Score Threshold</h3>
          <p className="settings-hint">Only show issues scoring at or above this value.</p>
          <select
            value={prefs.minScore}
            onChange={(e) => setPrefs((prev) => ({ ...prev, minScore: Number(e.target.value) }))}
            className="filter-select"
          >
            <option value={0}>Show all (0+)</option>
            <option value={10}>10+</option>
            <option value={25}>25+</option>
            <option value={50}>50+</option>
          </select>
        </section>

        <section className="settings-section">
          <h3>Publishers</h3>
          <p className="settings-hint">Select which publishers to include in scans.</p>
          <div className="settings-checkboxes">
            {PUBLISHERS.map((pub) => (
              <label key={pub} className="settings-checkbox-label">
                <input
                  type="checkbox"
                  checked={!!prefs.publishers[pub]}
                  onChange={() => togglePublisher(pub)}
                />
                <span>{pub}</span>
              </label>
            ))}
          </div>
        </section>

        <section className="settings-section">
          <h3>Signal Notifications</h3>
          <p className="settings-hint">Toggle which signal types trigger notifications.</p>
          <div className="settings-checkboxes">
            {SIGNAL_TYPES.map((s) => (
              <label key={s.key} className="settings-checkbox-label">
                <input
                  type="checkbox"
                  checked={!!prefs.signals[s.key]}
                  onChange={() => toggleSignal(s.key)}
                />
                <span>{s.label}</span>
              </label>
            ))}
          </div>
        </section>

        <button type="submit" className="auth-btn" disabled={saving} style={{ maxWidth: 200 }}>
          {saving ? "Saving..." : "Save Preferences"}
        </button>
      </form>
    </div>
  );
}

export default SettingsPage;

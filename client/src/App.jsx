import { useState, useEffect, useRef } from "react";
import { apiGet, apiPost, apiDelete } from "./lib/api";
import ReleaseTracker from "./components/ReleaseTracker";
import NotificationBell from "./components/NotificationBell";
import { useAuth } from "./auth/AuthContext";
import LoginForm from "./auth/LoginForm";
import RegisterForm from "./auth/RegisterForm";
import "./App.css";

const MARVEL_TYPES = ["character", "comic", "series"];

// TEMPORARY: the Express API returns camelCase fields; the components read
// the snake_case names Laravel/Eloquent will return. Map old names to new so
// both backends work. Delete once the Express API (api/) is retired.
const LEGACY_FIELD_MAP = {
  comicVineId: "comic_vine_id",
  resourceType: "resource_type",
  trackedAt: "created_at",
  createdAt: "created_at",
  lastChecked: "last_checked",
  latestKnownIssueId: "latest_known_issue_id",
  releaseDate: "release_date",
};

const toSnakeFields = (record) => {
  const out = { ...record };
  for (const [legacy, current] of Object.entries(LEGACY_FIELD_MAP)) {
    if (legacy in record && !(current in record)) out[current] = record[legacy];
  }
  return out;
};

function PowerBar({ label, value }) {
  const pct = Math.max(0, Math.min(100, Number(value) || 0));
  return (
    <div className="power-bar-row">
      <span className="power-label">{label}</span>
      <div className="power-bar-track">
        <div className="power-bar-fill" style={{ width: `${pct}%` }} />
      </div>
      <span className="power-value">{pct}</span>
    </div>
  );
}

function App() {
  const [query, setQuery] = useState("");
  const [type, setType] = useState("character");
  const [source, setSource] = useState("comicvine");
  const [results, setResults] = useState([]);
  const [selected, setSelected] = useState(null);
  const [enrichment, setEnrichment] = useState(null);
  const [loading, setLoading] = useState(false);
  const [enrichLoading, setEnrichLoading] = useState(false);
  const [error, setError] = useState(null);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [view, setView] = useState("search");
  const [authMode, setAuthMode] = useState("login");
  const { user, logout } = useAuth();
  const [trackedItems, setTrackedItems] = useState([]);
  const [notifications, setNotifications] = useState([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const searchAbortRef = useRef(null);

  // Signed-out users must not fire auth-only requests (they would 401).
  useEffect(() => {
    if (user) {
      fetchTracked();
      fetchNotifications();
    } else {
      setTrackedItems([]);
      setNotifications([]);
      setUnreadCount(0);
    }
  }, [user]);

  // After a successful sign-in from the auth view, go back to search.
  useEffect(() => {
    if (user && view === "auth") setView("search");
  }, [user, view]);

  // Any auth-only call that comes back 401 means the session is gone:
  // clear the user and show the sign-in view.
  const handleUnauthorized = (err) => {
    if (err?.status === 401) {
      logout();
      setView("auth");
      return true;
    }
    return false;
  };

  const handleSignOut = async () => {
    await logout();
    setView("search");
  };

  // Reset type when switching to Marvel if current type is unsupported
  const handleSourceChange = (newSource) => {
    setSource(newSource);
    setResults([]);
    setSelected(null);
    setEnrichment(null);
    if (newSource === "marvel" && !MARVEL_TYPES.includes(type)) {
      setType("character");
    }
  };

  const fetchTracked = async () => {
    try {
      const data = await apiGet("/api/releases/tracked");
      setTrackedItems((data.tracked || []).map(toSnakeFields));
    } catch (err) {
      if (!handleUnauthorized(err)) {
        console.error("Failed to fetch tracked items:", err.message);
      }
    }
  };

  const fetchNotifications = async () => {
    try {
      const data = await apiGet("/api/releases/notifications");
      setNotifications((data.notifications || []).map(toSnakeFields));
      setUnreadCount(data.unread || 0);
    } catch (err) {
      if (!handleUnauthorized(err)) {
        console.error("Failed to fetch notifications:", err.message);
      }
    }
  };

  const search = async (pageNum = 1) => {
    if (!query.trim()) return;

    if (searchAbortRef.current) {
      searchAbortRef.current.abort();
    }
    const controller = new AbortController();
    searchAbortRef.current = controller;

    setLoading(true);
    setError(null);
    setSelected(null);
    setEnrichment(null);

    try {
      let url;
      if (source === "marvel") {
        url = `/api/marvel/search?query=${encodeURIComponent(query)}&type=${type}&page=${pageNum}`;
      } else {
        url = `/api/search?query=${encodeURIComponent(query)}&type=${type}&page=${pageNum}`;
      }
      const data = await apiGet(url, { signal: controller.signal });
      if (data?.error) throw new Error(data.error);
      setResults(data.results || []);
      setTotal(data.total || 0);
      setPage(pageNum);
    } catch (err) {
      if (err.name === "AbortError") return;
      setError(err.message);
      setResults([]);
    } finally {
      setLoading(false);
    }
  };

  const fetchEnrichment = async (name) => {
    setEnrichLoading(true);
    try {
      const data = await apiGet(`/api/enrich/character/${encodeURIComponent(name)}`);
      setEnrichment(data);
    } catch {
      // enrichment is optional — silently ignore failures
    } finally {
      setEnrichLoading(false);
    }
  };

  const fetchDetail = async (item) => {
    setLoading(true);
    setEnrichment(null);

    const itemSource = item.source || source;
    let endpoint;

    if (itemSource === "marvel") {
      if (type === "character") endpoint = `/api/marvel/characters/${item.id}`;
      else if (type === "comic") endpoint = `/api/marvel/comics/${item.id}`;
      else {
        // Series has no detail endpoint — show the card data as-is
        setSelected({ ...item, _noDetail: true });
        setLoading(false);
        return;
      }
    } else {
      endpoint =
        type === "character"
          ? `/api/characters/${item.id}`
          : `/api/issues/${item.id}`;
    }

    try {
      const data = await apiGet(endpoint);
      if (data?.error) throw new Error(data.error);
      setSelected(data);

      // Fetch enrichment for characters
      if (type === "character") {
        fetchEnrichment(data.name || item.name);
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    search(1);
  };

  const stripHtml = (html) => {
    if (!html) return "";
    const doc = new DOMParser().parseFromString(html, "text/html");
    return doc.body.textContent || "";
  };

  const trackItem = async (item, resourceType) => {
    if (!user) {
      setView("auth");
      return;
    }
    try {
      await apiPost("/api/releases/track", {
        comicVineId: String(item.id),
        resourceType,
        name: item.name || item.volume?.name || "Unknown",
        image: item.image?.small_url || item.image?.thumb_url || null,
        publisher: item.publisher?.name || null,
      });
      fetchTracked();
    } catch (err) {
      if (!handleUnauthorized(err)) setError(err.message);
    }
  };

  const untrackItem = async (id) => {
    if (!user) {
      setView("auth");
      return;
    }
    try {
      await apiDelete(`/api/releases/track/${id}`);
      fetchTracked();
    } catch (err) {
      if (!handleUnauthorized(err)) setError(err.message);
    }
  };

  const isTracked = (comicVineId, resourceType) => {
    return trackedItems.some(
      (t) => t.comic_vine_id === String(comicVineId) && t.resource_type === resourceType
    );
  };

  const getTrackableType = () => {
    if (source === "marvel") return null; // Marvel items not trackable via Comic Vine tracker
    if (type === "volume" || type === "character" || type === "story_arc") return type;
    return null;
  };

  const marvelSearch = source === "marvel";

  return (
    <div className="App">
      <header className="App-header">
        <div className="header-content">
          <div>
            <h1>Comic Universe Search Engine</h1>
            <p className="subtitle">
              {marvelSearch ? "Powered by Marvel" : "Powered by Comic Vine"}
            </p>
          </div>
          <div className="header-actions">
            {user ? (
              <>
                <NotificationBell
                  notifications={notifications}
                  unread={unreadCount}
                  onRefresh={fetchNotifications}
                />
                <span className="user-name" title={user.email}>
                  {user.name}
                </span>
                <button className="auth-header-btn" onClick={handleSignOut}>
                  Sign out
                </button>
              </>
            ) : (
              <>
                <button
                  className="auth-header-btn bell-prompt"
                  onClick={() => setView("auth")}
                >
                  Sign in to track releases
                </button>
                <button
                  className="auth-header-btn"
                  onClick={() => setView("auth")}
                >
                  Sign in
                </button>
              </>
            )}
          </div>
        </div>
      </header>

      <nav className="main-nav">
        <button
          className={`nav-btn ${view === "search" ? "active" : ""}`}
          onClick={() => setView("search")}
        >
          Search
        </button>
        <button
          className={`nav-btn ${view === "tracker" ? "active" : ""}`}
          onClick={() => setView("tracker")}
        >
          Release Tracker
          {trackedItems.length > 0 && (
            <span className="nav-badge">{trackedItems.length}</span>
          )}
        </button>
      </nav>

      <main>
        {view === "search" && (
          <>
            <form className="search-form" onSubmit={handleSubmit}>
              {/* Source toggle */}
              <div className="source-toggle">
                <button
                  type="button"
                  className={`source-btn ${source === "comicvine" ? "active" : ""}`}
                  onClick={() => handleSourceChange("comicvine")}
                >
                  Comic Vine
                </button>
                <button
                  type="button"
                  className={`source-btn marvel ${source === "marvel" ? "active" : ""}`}
                  onClick={() => handleSourceChange("marvel")}
                >
                  Marvel
                </button>
              </div>

              <div className="search-controls">
                <input
                  type="text"
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder={`Search ${
                    type === "character" ? "characters"
                    : type === "issue" || type === "comic" ? "comics"
                    : type === "volume" ? "volumes"
                    : type === "series" ? "series"
                    : "story arcs"
                  }...`}
                  className="search-input"
                />
                <button type="submit" className="search-btn" disabled={loading}>
                  {loading ? "Searching..." : "Search"}
                </button>
              </div>

              {/* Type toggle — different options per source */}
              <div className="type-toggle">
                <button
                  type="button"
                  className={`toggle-btn ${type === "character" ? "active" : ""}`}
                  onClick={() => setType("character")}
                >
                  Characters
                </button>
                <button
                  type="button"
                  className={`toggle-btn ${type === (marvelSearch ? "comic" : "issue") ? "active" : ""}`}
                  onClick={() => setType(marvelSearch ? "comic" : "issue")}
                >
                  Comics
                </button>
                {marvelSearch ? (
                  <button
                    type="button"
                    className={`toggle-btn ${type === "series" ? "active" : ""}`}
                    onClick={() => setType("series")}
                  >
                    Series
                  </button>
                ) : (
                  <>
                    <button
                      type="button"
                      className={`toggle-btn ${type === "volume" ? "active" : ""}`}
                      onClick={() => setType("volume")}
                    >
                      Volumes
                    </button>
                    <button
                      type="button"
                      className={`toggle-btn ${type === "story_arc" ? "active" : ""}`}
                      onClick={() => setType("story_arc")}
                    >
                      Story Arcs
                    </button>
                  </>
                )}
              </div>
            </form>

            {error && <p className="error">{error}</p>}

            {selected && (
              <div className="detail-panel">
                <div className="detail-actions">
                  <button className="back-btn" onClick={() => { setSelected(null); setEnrichment(null); }}>
                    Back to results
                  </button>
                  {getTrackableType() && (
                    <button
                      className={`track-btn ${isTracked(selected.id, getTrackableType()) ? "tracked" : ""}`}
                      onClick={() =>
                        isTracked(selected.id, getTrackableType())
                          ? untrackItem(
                              trackedItems.find(
                                (t) =>
                                  t.comic_vine_id === String(selected.id) &&
                                  t.resource_type === getTrackableType()
                              )?.id
                            )
                          : trackItem(selected, getTrackableType())
                      }
                    >
                      {isTracked(selected.id, getTrackableType())
                        ? "Tracking"
                        : "Track Releases"}
                    </button>
                  )}
                </div>

                <div className="detail-content">
                  {selected.image && (
                    <img
                      src={selected.image.medium_url}
                      alt={selected.name}
                      className="detail-img"
                      loading="lazy"
                    />
                  )}
                  <div className="detail-info">
                    <h2>{selected.name || selected.volume?.name}</h2>

                    {selected.real_name && (
                      <p className="real-name">{selected.real_name}</p>
                    )}
                    {selected.aliases && (
                      <p className="aliases">
                        Also known as: {selected.aliases.split("\n").slice(0, 3).join(", ")}
                      </p>
                    )}
                    {selected.issue_number && (
                      <p className="issue-num">Issue #{selected.issue_number}</p>
                    )}
                    {selected.store_date && (
                      <p className="release-info">Store Date: {selected.store_date}</p>
                    )}
                    {selected.cover_date && (
                      <p className="release-info">Cover Date: {selected.cover_date}</p>
                    )}
                    {selected.cover_price && (
                      <p className="meta-info">Cover Price: {selected.cover_price}</p>
                    )}
                    {selected.page_count && (
                      <p className="meta-info">Pages: {selected.page_count}</p>
                    )}
                    {selected.deck && <p className="deck">{selected.deck}</p>}
                    {selected.description && (() => {
                      const text = stripHtml(selected.description);
                      return (
                        <div className="description">
                          {text.slice(0, 1000)}
                          {text.length > 1000 && "..."}
                        </div>
                      );
                    })()}
                    {selected.publisher && (
                      <p className="publisher">Publisher: {selected.publisher.name}</p>
                    )}
                    {selected.first_appeared_in_issue && (
                      <p className="first-appearance">
                        First appearance: {selected.first_appeared_in_issue.name}
                      </p>
                    )}

                    {/* Creators (issue person_credits) */}
                    {selected.person_credits?.length > 0 && (
                      <div className="creators">
                        <h4>Creators</h4>
                        <div className="creators-list">
                          {selected.person_credits.map((c) => (
                            <span key={`${c.name}-${c.role}`} className="creator-tag">
                              <strong>{c.role}:</strong> {c.name}
                            </span>
                          ))}
                        </div>
                      </div>
                    )}

                    {/* Powers (character) */}
                    {selected.powers?.length > 0 && (
                      <div className="powers">
                        <h4>Powers</h4>
                        <div className="tag-list">
                          {selected.powers.map((p) => (
                            <span key={p.id || p.name} className="tag">{p.name}</span>
                          ))}
                        </div>
                      </div>
                    )}

                    {/* Teams (character) */}
                    {selected.teams?.length > 0 && (
                      <div className="teams">
                        <h4>Teams</h4>
                        <div className="tag-list">
                          {selected.teams.slice(0, 8).map((t) => (
                            <span key={t.id || t.name} className="tag tag-team">{t.name}</span>
                          ))}
                          {selected.teams.length > 8 && (
                            <span className="tag-more">+{selected.teams.length - 8} more</span>
                          )}
                        </div>
                      </div>
                    )}

                    {/* Power Stats from SuperHero enrichment */}
                    {(enrichLoading || enrichment?.powerstats) && (
                      <div className="powerstats">
                        <h4>Power Stats</h4>
                        {enrichLoading ? (
                          <p className="loading-text">Loading stats...</p>
                        ) : (
                          <>
                            <div className="powerstats-bars">
                              {Object.entries(enrichment.powerstats).map(([key, val]) => (
                                <PowerBar key={key} label={key} value={val} />
                              ))}
                            </div>
                            {enrichment.biography?.fullName && enrichment.biography.fullName !== selected.name && (
                              <p className="enrich-note">
                                Stats shown for: <em>{enrichment.biography.fullName}</em>
                              </p>
                            )}
                          </>
                        )}
                      </div>
                    )}
                  </div>
                </div>

                {/* Marvel attribution */}
                {(selected.source === "marvel" || marvelSearch) && (
                  <p className="marvel-attribution">
                    Data provided by Marvel. © 2025 MARVEL
                  </p>
                )}
              </div>
            )}

            {!selected && results.length > 0 && (
              <>
                <p className="result-count">
                  {total} result{total !== 1 ? "s" : ""} found
                </p>
                <div className="results-grid">
                  {results.map((item) => (
                    <div
                      key={item.id}
                      className="result-card"
                      role="button"
                      tabIndex={0}
                      onClick={() => fetchDetail(item)}
                      onKeyDown={(e) => {
                        if (e.key === "Enter" || e.key === " ") fetchDetail(item);
                      }}
                    >
                      {item.image && (
                        <img
                          src={item.image.small_url}
                          alt={item.name}
                          className="card-img"
                          loading="lazy"
                        />
                      )}
                      <div className="card-info">
                        <h3>{item.name || item.volume?.name}</h3>
                        {item.issue_number && <span>#{item.issue_number}</span>}
                        {item.deck && (
                          <p className="card-deck">{item.deck.slice(0, 120)}</p>
                        )}
                      </div>
                      {getTrackableType() && (
                        <button
                          className={`card-track-btn ${isTracked(item.id, getTrackableType()) ? "tracked" : ""}`}
                          onClick={(e) => {
                            e.stopPropagation();
                            if (isTracked(item.id, getTrackableType())) {
                              const tracked = trackedItems.find(
                                (t) =>
                                  t.comic_vine_id === String(item.id) &&
                                  t.resource_type === getTrackableType()
                              );
                              if (tracked) untrackItem(tracked.id);
                            } else {
                              trackItem(item, getTrackableType());
                            }
                          }}
                        >
                          {isTracked(item.id, getTrackableType()) ? "Tracking" : "Track"}
                        </button>
                      )}
                    </div>
                  ))}
                </div>
                {total > 20 && (
                  <div className="pagination">
                    <button disabled={page <= 1} onClick={() => search(page - 1)}>
                      Prev
                    </button>
                    <span>
                      Page {page} of {Math.ceil(total / 20)}
                    </span>
                    <button
                      disabled={page >= Math.ceil(total / 20)}
                      onClick={() => search(page + 1)}
                    >
                      Next
                    </button>
                  </div>
                )}
              </>
            )}

            {!selected && !loading && results.length === 0 && !error && (
              <p className="placeholder">
                Search for your favorite characters, comics, volumes, or story arcs above.
              </p>
            )}
          </>
        )}

        {view === "tracker" &&
          (user ? (
            <ReleaseTracker
              trackedItems={trackedItems}
              onUntrack={untrackItem}
              onRefresh={() => {
                fetchTracked();
                fetchNotifications();
              }}
            />
          ) : (
            <div className="auth-prompt">
              <p>Sign in to track releases</p>
              <button
                className="search-btn"
                onClick={() => setView("auth")}
              >
                Sign in
              </button>
            </div>
          ))}

        {view === "auth" && (
          <div className="auth-view">
            {authMode === "login" ? (
              <LoginForm onSwitchToRegister={() => setAuthMode("register")} />
            ) : (
              <RegisterForm onSwitchToLogin={() => setAuthMode("login")} />
            )}
          </div>
        )}
      </main>

      <footer className="App-footer">
        {marvelSearch ? (
          <span>Data provided by Marvel. © 2025 MARVEL</span>
        ) : (
          <>
            Data provided by{" "}
            <a
              href="https://comicvine.gamespot.com/"
              target="_blank"
              rel="noopener noreferrer"
            >
              Comic Vine
            </a>
          </>
        )}
      </footer>
    </div>
  );
}

export default App;

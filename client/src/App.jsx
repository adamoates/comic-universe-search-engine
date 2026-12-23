import { useState, useEffect } from "react";
import { AuthProvider, useAuth } from "./context/AuthContext";
import { ToastProvider, useToast } from "./context/ToastContext";
import InvestmentDashboard from "./components/InvestmentDashboard";
import IssueDetail from "./components/IssueDetail";
import ReleaseTracker from "./components/ReleaseTracker";
import WatchlistManager from "./components/WatchlistManager";
import SettingsPage from "./components/SettingsPage";
import NotificationBell from "./components/NotificationBell";
import ErrorBoundary from "./components/ErrorBoundary";
import LoginPage from "./components/LoginPage";
import RegisterPage from "./components/RegisterPage";
import { apiGet, apiPost, apiDelete } from "./services/api";
import "./App.css";

function AppContent() {
  const { isAuthenticated, logout, user } = useAuth();
  const toast = useToast();
  const [view, setView] = useState("scanner");
  const [authMode, setAuthMode] = useState("login");

  const [query, setQuery] = useState("");
  const [type, setType] = useState("character");
  const [results, setResults] = useState([]);
  const [selected, setSelected] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);

  const [trackedItems, setTrackedItems] = useState([]);
  const [notifications, setNotifications] = useState([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [viewingIssueId, setViewingIssueId] = useState(null);

  useEffect(() => {
    if (isAuthenticated) {
      fetchTracked();
      fetchNotifications();
    }
  }, [isAuthenticated]);

  const fetchTracked = async () => {
    try {
      const data = await apiGet("/releases/tracked");
      setTrackedItems(data.tracked || []);
    } catch (err) {
      console.error("Failed to fetch tracked:", err.message);
    }
  };

  const fetchNotifications = async () => {
    try {
      const data = await apiGet("/releases/notifications");
      setNotifications(data.notifications || []);
      setUnreadCount(data.unread || 0);
    } catch (err) {
      console.error("Failed to fetch notifications:", err.message);
    }
  };

  const search = async (pageNum = 1) => {
    if (!query.trim()) return;
    setLoading(true);
    setError(null);
    setSelected(null);

    try {
      const res = await fetch(
        `/api/search?query=${encodeURIComponent(query)}&type=${type}&page=${pageNum}`
      );
      const data = await res.json();
      if (data.error) throw new Error(data.error);
      setResults(data.results || []);
      setTotal(data.total || 0);
      setPage(pageNum);
    } catch (err) {
      setError(err.message);
      toast.error(err.message);
      setResults([]);
    } finally {
      setLoading(false);
    }
  };

  const fetchDetail = async (item) => {
    setLoading(true);
    const endpoint =
      type === "character"
        ? `/api/characters/${item.id}`
        : `/api/issues/${item.id}`;
    try {
      const res = await fetch(endpoint);
      const data = await res.json();
      if (data.error) throw new Error(data.error);
      setSelected(data);
    } catch (err) {
      setError(err.message);
      toast.error(err.message);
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
    const name = item.name || item.volume?.name || "Unknown";
    try {
      const data = await apiPost("/releases/track", {
        comicVineId: String(item.id),
        resourceType,
        name,
        imageUrl: item.image?.small_url || item.image?.thumb_url || null,
        publisher: item.publisher?.name || null,
      });
      if (data.error) throw new Error(data.error);
      toast.success(`Now tracking ${name}`);
      fetchTracked();
    } catch (err) {
      toast.error(err.message);
      setError(err.message);
    }
  };

  const untrackItem = async (id, name) => {
    try {
      await apiDelete(`/releases/track/${id}`);
      toast.success(`Untracked ${name || "item"}`);
      fetchTracked();
    } catch (err) {
      toast.error(err.message);
      setError(err.message);
    }
  };

  const isTracked = (comicVineId, resourceType) => {
    return trackedItems.some(
      (t) =>
        t.comicVineId === String(comicVineId) && t.resourceType === resourceType
    );
  };

  const getTrackableType = () => {
    if (type === "volume" || type === "character" || type === "story_arc")
      return type;
    return null;
  };

  if (!isAuthenticated) {
    if (authMode === "register") {
      return <RegisterPage onSwitch={() => setAuthMode("login")} />;
    }
    return <LoginPage onSwitch={() => setAuthMode("register")} />;
  }

  return (
    <div className="App">
      <header className="App-header">
        <div className="header-content">
          <div>
            <h1>Comic Investment Scanner</h1>
            <p className="subtitle">
              Find valuable comics before they hit shelves
            </p>
          </div>
          <div className="header-actions">
            <NotificationBell
              notifications={notifications}
              unread={unreadCount}
              onRefresh={fetchNotifications}
            />
            <span className="user-name">{user?.displayName || user?.email}</span>
            <button className="logout-btn" onClick={logout}>
              Logout
            </button>
          </div>
        </div>
      </header>

      <nav className="main-nav desktop-nav">
        <button
          className={`nav-btn ${view === "scanner" ? "active" : ""}`}
          onClick={() => { setView("scanner"); setViewingIssueId(null); }}
        >
          This Week
        </button>
        <button
          className={`nav-btn ${view === "search" ? "active" : ""}`}
          onClick={() => setView("search")}
        >
          Search
        </button>
        <button
          className={`nav-btn ${view === "watchlist" ? "active" : ""}`}
          onClick={() => setView("watchlist")}
        >
          Watchlist
        </button>
        <button
          className={`nav-btn ${view === "tracker" ? "active" : ""}`}
          onClick={() => setView("tracker")}
        >
          Tracked
          {trackedItems.length > 0 && (
            <span className="nav-badge">{trackedItems.length}</span>
          )}
        </button>
        <button
          className={`nav-btn ${view === "settings" ? "active" : ""}`}
          onClick={() => setView("settings")}
        >
          Settings
        </button>
      </nav>

      <main>
        {view === "scanner" && !viewingIssueId && (
          <ErrorBoundary>
            <InvestmentDashboard
              onViewIssue={(id) => setViewingIssueId(id)}
            />
          </ErrorBoundary>
        )}

        {view === "scanner" && viewingIssueId && (
          <ErrorBoundary>
            <IssueDetail
              comicVineId={viewingIssueId}
              onBack={() => setViewingIssueId(null)}
            />
          </ErrorBoundary>
        )}

        {view === "watchlist" && (
          <ErrorBoundary>
            <WatchlistManager />
          </ErrorBoundary>
        )}

        {view === "tracker" && (
          <ErrorBoundary>
            <ReleaseTracker
              trackedItems={trackedItems}
              onUntrack={(id) => {
                const item = trackedItems.find((t) => t.id === id);
                untrackItem(id, item?.name);
              }}
              onRefresh={() => {
                fetchTracked();
                fetchNotifications();
              }}
            />
          </ErrorBoundary>
        )}

        {view === "settings" && (
          <ErrorBoundary>
            <SettingsPage />
          </ErrorBoundary>
        )}

        {view === "search" && (
          <ErrorBoundary>
            <>
              <form className="search-form" onSubmit={handleSubmit}>
                <div className="search-controls">
                  <input
                    type="text"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder={`Search ${type === "character" ? "characters" : type === "volume" ? "volumes" : type === "story_arc" ? "story arcs" : "comics"}...`}
                    className="search-input"
                  />
                  <button type="submit" className="search-btn" disabled={loading}>
                    {loading ? "Searching..." : "Search"}
                  </button>
                </div>
                <div className="type-toggle">
                  {["character", "issue", "volume", "story_arc"].map((t) => (
                    <button
                      key={t}
                      type="button"
                      className={`toggle-btn ${type === t ? "active" : ""}`}
                      onClick={() => setType(t)}
                    >
                      {t === "character"
                        ? "Characters"
                        : t === "issue"
                          ? "Comics"
                          : t === "volume"
                            ? "Volumes"
                            : "Story Arcs"}
                    </button>
                  ))}
                </div>
              </form>

              {error && <p className="error">{error}</p>}

              {selected && (
                <div className="detail-panel">
                  <div className="detail-actions">
                    <button
                      className="back-btn"
                      onClick={() => setSelected(null)}
                    >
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
                                    t.comicVineId === String(selected.id) &&
                                    t.resourceType === getTrackableType()
                                )?.id,
                                selected.name || selected.volume?.name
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
                      />
                    )}
                    <div className="detail-info">
                      <h2>{selected.name || selected.volume?.name}</h2>
                      {selected.real_name && (
                        <p className="real-name">{selected.real_name}</p>
                      )}
                      {selected.issue_number && (
                        <p className="issue-num">
                          Issue #{selected.issue_number}
                        </p>
                      )}
                      {selected.store_date && (
                        <p className="release-info">
                          Store Date: {selected.store_date}
                        </p>
                      )}
                      {selected.cover_date && (
                        <p className="release-info">
                          Cover Date: {selected.cover_date}
                        </p>
                      )}
                      {selected.deck && <p className="deck">{selected.deck}</p>}
                      {selected.description && (
                        <div className="description">
                          {stripHtml(selected.description).slice(0, 1000)}
                          {stripHtml(selected.description).length > 1000 &&
                            "..."}
                        </div>
                      )}
                      {selected.publisher && (
                        <p className="publisher">
                          Publisher: {selected.publisher.name}
                        </p>
                      )}
                      {selected.first_appeared_in_issue && (
                        <p className="first-appearance">
                          First appearance:{" "}
                          {selected.first_appeared_in_issue.name}
                        </p>
                      )}
                    </div>
                  </div>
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
                        onClick={() => fetchDetail(item)}
                      >
                        {item.image && (
                          <img
                            src={item.image.small_url}
                            alt={item.name}
                            className="card-img"
                          />
                        )}
                        <div className="card-info">
                          <h3>{item.name || item.volume?.name}</h3>
                          {item.issue_number && <span>#{item.issue_number}</span>}
                          {item.deck && (
                            <p className="card-deck">
                              {item.deck.slice(0, 120)}
                            </p>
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
                                    t.comicVineId === String(item.id) &&
                                    t.resourceType === getTrackableType()
                                );
                                if (tracked) untrackItem(tracked.id, item.name || item.volume?.name);
                              } else {
                                trackItem(item, getTrackableType());
                              }
                            }}
                          >
                            {isTracked(item.id, getTrackableType())
                              ? "Tracking"
                              : "Track"}
                          </button>
                        )}
                      </div>
                    ))}
                  </div>
                  {total > 20 && (
                    <div className="pagination">
                      <button
                        disabled={page <= 1}
                        onClick={() => search(page - 1)}
                      >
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
                  Search for characters, comics, volumes, or story arcs.
                </p>
              )}
            </>
          </ErrorBoundary>
        )}
      </main>

      <footer className="App-footer">
        Data provided by{" "}
        <a
          href="https://comicvine.gamespot.com/"
          target="_blank"
          rel="noopener noreferrer"
        >
          Comic Vine
        </a>
      </footer>

      <nav className="mobile-nav">
        <button
          className={`mobile-nav-btn ${view === "scanner" ? "active" : ""}`}
          onClick={() => { setView("scanner"); setViewingIssueId(null); }}
        >
          <span className="mobile-nav-icon">&#9733;</span>
          <span className="mobile-nav-label">This Week</span>
        </button>
        <button
          className={`mobile-nav-btn ${view === "search" ? "active" : ""}`}
          onClick={() => setView("search")}
        >
          <span className="mobile-nav-icon">&#128269;</span>
          <span className="mobile-nav-label">Search</span>
        </button>
        <button
          className={`mobile-nav-btn ${view === "watchlist" ? "active" : ""}`}
          onClick={() => setView("watchlist")}
        >
          <span className="mobile-nav-icon">&#128065;</span>
          <span className="mobile-nav-label">Watchlist</span>
        </button>
        <button
          className={`mobile-nav-btn ${view === "tracker" ? "active" : ""}`}
          onClick={() => setView("tracker")}
        >
          <span className="mobile-nav-icon">&#128204;</span>
          <span className="mobile-nav-label">Tracked</span>
        </button>
        <button
          className={`mobile-nav-btn ${view === "settings" ? "active" : ""}`}
          onClick={() => setView("settings")}
        >
          <span className="mobile-nav-icon">&#9881;</span>
          <span className="mobile-nav-label">Settings</span>
        </button>
      </nav>
    </div>
  );
}

function App() {
  return (
    <AuthProvider>
      <ToastProvider>
        <AppContent />
      </ToastProvider>
    </AuthProvider>
  );
}

export default App;

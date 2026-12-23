import { useState, useEffect, useRef } from "react";
import { apiGet, apiPost } from "../lib/api";
import { coverProps } from "../lib/images";

function ReleaseTracker({ trackedItems, onUntrack, onRefresh }) {
  const [upcoming, setUpcoming] = useState([]);
  const [loading, setLoading] = useState(false);
  const [checking, setChecking] = useState(false);
  const [activeTab, setActiveTab] = useState("tracked");
  const [newWeekReleases, setNewWeekReleases] = useState([]);
  const [newWeekLoading, setNewWeekLoading] = useState(false);
  const [newWeekError, setNewWeekError] = useState(false);
  const newWeekAbortRef = useRef(null);
  const mountedRef = useRef(true);

  useEffect(() => {
    if (activeTab === "upcoming") {
      fetchUpcoming();
    }
  }, [activeTab]);

  // New this week: fetched on mount (the component only renders when signed
  // in) and again after Check Now. A late response is ignored via the abort
  // controller + mounted guard, so unmounting never updates state.
  const fetchNewWeek = async () => {
    if (newWeekAbortRef.current) {
      newWeekAbortRef.current.abort();
    }
    const controller = new AbortController();
    newWeekAbortRef.current = controller;
    setNewWeekLoading(true);
    setNewWeekError(false);
    try {
      const data = await apiGet("/api/releases/new-this-week", {
        signal: controller.signal,
      });
      if (!mountedRef.current || newWeekAbortRef.current !== controller) return;
      if (data?.error) throw new Error(data.error);
      setNewWeekReleases(data.releases || []);
    } catch (err) {
      // Expected failure (e.g. a 502 from the upstream): show it inline,
      // never as console noise.
      if (!mountedRef.current || newWeekAbortRef.current !== controller) return;
      setNewWeekError(true);
    } finally {
      if (mountedRef.current && newWeekAbortRef.current === controller) {
        setNewWeekLoading(false);
      }
    }
  };

  useEffect(() => {
    mountedRef.current = true;
    fetchNewWeek();
    return () => {
      mountedRef.current = false;
      if (newWeekAbortRef.current) {
        newWeekAbortRef.current.abort();
        newWeekAbortRef.current = null;
      }
    };
  }, []);

  const fetchUpcoming = async () => {
    setLoading(true);
    try {
      const data = await apiGet("/api/releases/upcoming");
      if (data?.error) throw new Error(data.error);
      setUpcoming(data.releases || []);
    } catch (err) {
      console.error("Failed to fetch upcoming:", err.message);
    } finally {
      setLoading(false);
    }
  };

  const checkNow = async () => {
    setChecking(true);
    try {
      await apiPost("/api/releases/check");
      fetchUpcoming();
      fetchNewWeek();
      onRefresh();
    } catch (err) {
      console.error("Check failed:", err.message);
    } finally {
      setChecking(false);
    }
  };

  const formatDate = (dateStr) => {
    if (!dateStr) return "TBD";
    const date = new Date(dateStr + "T00:00:00");
    return date.toLocaleDateString("en-US", {
      year: "numeric",
      month: "short",
      day: "numeric",
    });
  };

  const getDateLabel = (release) => {
    const today = new Date().toISOString().split("T")[0];
    const date = release.storeDate || release.coverDate;
    if (date === today) return "Today!";
    return formatDate(date);
  };

  const getDateClass = (release) => {
    const today = new Date().toISOString().split("T")[0];
    const date = release.storeDate || release.coverDate;
    if (date === today) return "date-today";
    if (date > today) return "date-upcoming";
    return "date-past";
  };

  return (
    <div className="release-tracker">
      <section className="new-week-section" aria-label="New this week">
        <h2 className="new-week-heading">New this week</h2>
        {newWeekError && (
          <p className="new-week-error">Couldn&apos;t load new releases</p>
        )}
        {!newWeekError && !newWeekLoading && newWeekReleases.length === 0 && (
          <p className="empty-state">
            No new releases this week for your tracked items.
          </p>
        )}
        {!newWeekError &&
          newWeekReleases.map((release) => {
            const cover = coverProps(release.image, "card");
            return (
              <div key={release.id} className="new-week-card">
                {cover && (
                  <img
                    {...cover}
                    alt={release.name || release.volumeName || ""}
                    className="new-week-img"
                    loading="lazy"
                  />
                )}
                <div className="new-week-info">
                  <h3>
                    {release.name || release.volumeName}
                    {release.issueNumber && ` #${release.issueNumber}`}
                  </h3>
                  {release.volumeName && (
                    <p className="new-week-volume">{release.volumeName}</p>
                  )}
                </div>
                <span className="new-week-date">
                  {formatDate(release.releaseDate)}
                </span>
              </div>
            );
          })}
      </section>

      <div className="tracker-tabs">
        <button
          className={`tracker-tab ${activeTab === "tracked" ? "active" : ""}`}
          onClick={() => setActiveTab("tracked")}
        >
          Tracked ({trackedItems.length})
        </button>
        <button
          className={`tracker-tab ${activeTab === "upcoming" ? "active" : ""}`}
          onClick={() => setActiveTab("upcoming")}
        >
          Upcoming Releases
        </button>
        <button
          className="check-btn"
          onClick={checkNow}
          disabled={checking || trackedItems.length === 0}
        >
          {checking ? "Checking..." : "Check Now"}
        </button>
      </div>

      {activeTab === "tracked" && (
        <div className="tracked-list">
          {trackedItems.length === 0 && (
            <p className="empty-state">
              No tracked items yet. Search for a series, character, or story arc
              and click "Track" to monitor its releases.
            </p>
          )}
          {trackedItems.map((item) => (
            <div key={item.id} className="tracked-card">
              {item.image && (
                <img
                  src={item.image}
                  alt={item.name}
                  className="tracked-img"
                  loading="lazy"
                />
              )}
              <div className="tracked-info">
                <h3>{item.name}</h3>
                <span className="resource-type-badge">{item.resource_type}</span>
                {item.publisher && (
                  <p className="tracked-publisher">{item.publisher}</p>
                )}
                <p className="tracked-meta">
                  Tracked since {formatDate(item.created_at?.split("T")[0])}
                  {item.last_checked && (
                    <> · Last checked {formatDate(item.last_checked?.split("T")[0])}</>
                  )}
                </p>
              </div>
              <button
                className="untrack-btn"
                onClick={() => onUntrack(item.id)}
              >
                Untrack
              </button>
            </div>
          ))}
        </div>
      )}

      {activeTab === "upcoming" && (
        <div className="upcoming-list">
          {loading && <p className="loading-text">Loading upcoming releases...</p>}
          {!loading && upcoming.length === 0 && (
            <p className="empty-state">
              No upcoming releases found for your tracked items.
            </p>
          )}
          {!loading &&
            upcoming.map((release, idx) => (
              <div key={`${release.id}-${idx}`} className="upcoming-card">
                {release.image && (
                  <img
                    src={release.image.small_url || release.image.thumb_url}
                    alt={release.name}
                    className="upcoming-img"
                    loading="lazy"
                  />
                )}
                <div className="upcoming-info">
                  <h3>
                    {release.name || release.volume?.name}
                    {release.issueNumber && ` #${release.issueNumber}`}
                  </h3>
                  {release.deck && (
                    <p className="upcoming-deck">{release.deck}</p>
                  )}
                  <p className="upcoming-from">
                    From: {release.trackedItemName}
                  </p>
                </div>
                <div className={`release-date ${getDateClass(release)}`}>
                  <span className="date-label">
                    {release.isUpcoming ? "Releases" : "Released"}
                  </span>
                  <span className="date-value">{getDateLabel(release)}</span>
                </div>
              </div>
            ))}
        </div>
      )}
    </div>
  );
}

export default ReleaseTracker;

function SkeletonCard({ variant = "issue" }) {
  if (variant === "watchlist") {
    return (
      <div className="watchlist-card skeleton-card">
        <div className="watchlist-card-info">
          <div className="skeleton-line skeleton-title" />
          <div className="watchlist-meta">
            <div className="skeleton-badge" />
            <div className="skeleton-badge" />
          </div>
          <div className="skeleton-line skeleton-short" />
        </div>
        <div className="skeleton-btn" />
      </div>
    );
  }

  if (variant === "detail") {
    return (
      <div className="issue-detail">
        <div className="skeleton-back" />
        <div className="issue-detail-main">
          <div className="issue-detail-left">
            <div className="skeleton-detail-img" />
            <div className="issue-detail-score-section">
              <div className="skeleton-score" />
              <div className="skeleton-line skeleton-short" style={{ marginTop: "0.5rem" }} />
            </div>
          </div>
          <div className="issue-detail-right">
            <div className="skeleton-line skeleton-title" style={{ width: "60%" }} />
            <div className="skeleton-line skeleton-short" style={{ width: "30%", marginTop: "0.5rem" }} />
            <div className="skeleton-line" style={{ width: "40%", marginTop: "0.5rem" }} />
            <div className="skeleton-badges-row">
              <div className="skeleton-badge" />
              <div className="skeleton-badge" />
            </div>
            <div className="skeleton-line" style={{ marginTop: "1rem" }} />
            <div className="skeleton-line" style={{ width: "90%" }} />
            <div className="skeleton-line" style={{ width: "75%" }} />
            <div className="skeleton-breakdown">
              <div className="skeleton-line skeleton-title" style={{ width: "40%" }} />
              <div className="skeleton-bar-row" />
              <div className="skeleton-bar-row" />
              <div className="skeleton-bar-row" />
            </div>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="scored-issue-card skeleton-card">
      <div className="scored-issue-left">
        <div className="skeleton-img" />
      </div>
      <div className="scored-issue-info">
        <div className="skeleton-line skeleton-title" />
        <div className="skeleton-line skeleton-short" />
        <div className="skeleton-badges-row">
          <div className="skeleton-badge" />
          <div className="skeleton-badge" />
        </div>
        <div className="skeleton-line" />
      </div>
      <div className="scored-issue-score">
        <div className="skeleton-score" />
      </div>
    </div>
  );
}

export default SkeletonCard;

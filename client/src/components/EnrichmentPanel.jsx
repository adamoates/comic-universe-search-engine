import { useEffect, useState } from "react";
import { apiGet } from "../lib/api";

const MAX_BOOKS = 5;
const MAX_AFFILIATIONS = 8;

// The SuperHero API marks unknown values with "-" (or "null" in places).
const known = (value) =>
  value !== undefined && value !== null && value !== "" && value !== "-" && value !== "null";

// Google Books still serves http:// links; upgrade them so the page never
// loads mixed content.
const https = (url) => (url ? url.replace(/^http:\/\//, "https://") : url);

const capitalize = (s) => s.charAt(0).toUpperCase() + s.slice(1);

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

function profileRows(hero) {
  const bio = hero.biography || {};
  const look = hero.appearance || {};
  const measure = (pair) => (Array.isArray(pair) ? pair.filter(known).join(" / ") : pair);

  return [
    ["Publisher", bio.publisher],
    ["Alignment", known(bio.alignment) ? capitalize(bio.alignment) : null],
    ["First appearance", bio.firstAppearance],
    ["Place of birth", bio.placeOfBirth],
    ["Race", look.race],
    ["Height", measure(look.height)],
    ["Weight", measure(look.weight)],
    ["Relatives", hero.connections?.relatives],
  ].filter(([, value]) => known(value));
}

function affiliations(hero) {
  const raw = hero.connections?.groupAffiliation;
  if (!known(raw)) return [];
  return [...new Set(raw.split(/[,;]/).map((s) => s.trim()).filter(known))];
}

function price(book) {
  const p = book.retailPrice || book.listPrice;
  return p ? `${p.currency} ${Number(p.amount).toFixed(2)}` : null;
}

/**
 * Extra context from the enrichment endpoints for the selected item:
 * SuperHero stats, profile and teams for characters, and Google Books
 * collected editions for anything with a name. Every section is optional
 * and simply stays hidden when its source fails or has no match.
 */
function EnrichmentPanel({ kind, name, realName }) {
  const [hero, setHero] = useState(null);
  const [books, setBooks] = useState([]);
  const [heroLoading, setHeroLoading] = useState(false);
  const [booksLoading, setBooksLoading] = useState(false);

  useEffect(() => {
    setHero(null);
    setBooks([]);
    const trimmed = (name || "").trim();
    if (!trimmed) return undefined;

    // Responses for a previous selection are dropped, never rendered.
    let current = true;
    const controller = new AbortController();
    const options = { signal: controller.signal };

    if (kind === "character") {
      setHeroLoading(true);
      const hint = (realName || "").trim();
      const query = hint ? `?realName=${encodeURIComponent(hint)}` : "";
      apiGet(`/api/enrich/character/${encodeURIComponent(trimmed)}${query}`, options)
        .then((data) => current && setHero(data?.powerstats || data?.biography ? data : null))
        .catch(() => {})
        .finally(() => current && setHeroLoading(false));
    }

    setBooksLoading(true);
    apiGet(`/api/enrich/book?title=${encodeURIComponent(trimmed)}`, options)
      .then((data) => current && setBooks((data?.results || []).slice(0, MAX_BOOKS)))
      .catch(() => {})
      .finally(() => current && setBooksLoading(false));

    return () => {
      current = false;
      controller.abort();
      setHeroLoading(false);
      setBooksLoading(false);
    };
  }, [kind, name, realName]);

  const rows = hero ? profileRows(hero) : [];
  const teams = hero ? affiliations(hero) : [];
  const stats = hero?.powerstats ? Object.entries(hero.powerstats) : [];

  if (!heroLoading && !booksLoading && !hero && books.length === 0) return null;

  return (
    <div className="enrichment">
      {heroLoading && <p className="loading-text">Loading character data...</p>}

      {stats.length > 0 && (
        <div className="powerstats">
          <h4>Power Stats</h4>
          <div className="powerstats-bars">
            {stats.map(([key, val]) => (
              <PowerBar key={key} label={key} value={val} />
            ))}
          </div>
        </div>
      )}

      {hero && hero.name && hero.name.toLowerCase() !== name.trim().toLowerCase() && (
        <p className="enrich-note">
          Matched SuperHero entry: <em>{hero.name}</em>
        </p>
      )}

      {rows.length > 0 && (
        <div className="enrich-section">
          <h4>Profile</h4>
          <dl className="enrich-profile">
            {rows.map(([label, value]) => (
              <div key={label} className="enrich-row">
                <dt>{label}</dt>
                <dd>{value}</dd>
              </div>
            ))}
          </dl>
        </div>
      )}

      {teams.length > 0 && (
        <div className="enrich-section">
          <h4>Affiliations</h4>
          <div className="tag-list">
            {teams.slice(0, MAX_AFFILIATIONS).map((t) => (
              <span key={t} className="tag tag-team">{t}</span>
            ))}
            {teams.length > MAX_AFFILIATIONS && (
              <span className="tag-more">+{teams.length - MAX_AFFILIATIONS} more</span>
            )}
          </div>
        </div>
      )}

      {booksLoading && <p className="loading-text">Loading collected editions...</p>}

      {books.length > 0 && (
        <div className="enrich-section">
          <h4>Collected Editions</h4>
          <ul className="book-list">
            {books.map((book) => (
              <li key={book.googleId} className="book-item">
                {book.thumbnail && (
                  <img src={https(book.thumbnail)} alt="" className="book-thumb" loading="lazy" />
                )}
                <div className="book-info">
                  {book.previewLink ? (
                    <a
                      href={https(book.previewLink)}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="book-title"
                    >
                      {book.title}
                    </a>
                  ) : (
                    <span className="book-title">{book.title}</span>
                  )}
                  {book.authors?.length > 0 && <span className="book-meta">{book.authors.join(", ")}</span>}
                  <span className="book-meta">
                    {[book.publishedDate, book.pageCount && `${book.pageCount} pages`, price(book)]
                      .filter(Boolean)
                      .join(" · ")}
                  </span>
                </div>
              </li>
            ))}
          </ul>
          <p className="enrich-note">Books data from Google Books</p>
        </div>
      )}
    </div>
  );
}

export default EnrichmentPanel;

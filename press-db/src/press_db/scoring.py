"""Weekly freshness, after `match`: primary outlet, inactive status and topic scores."""

from __future__ import annotations

from datetime import UTC, datetime


def run(conn, settings, ledger) -> None:
    inactive_days = int(settings.get("freshness.inactive_after_days", 120))
    half_life = float(settings.get("freshness.score_half_life_days", 180))
    today = datetime.now(UTC)
    # IMMEDIATE: a daily fetch can commit meanwhile, and a transaction that reads first and writes later
    # then fails at once ("database is locked"), without the busy timeout.
    conn.execute("BEGIN IMMEDIATE")
    for j in conn.execute("SELECT id, name_key, primary_outlet_id, status FROM journalists").fetchall():
        # Distinct relevant stories (a syndicated copy counts once) with their outlet and date.
        stories = conn.execute(
            """SELECT COALESCE(a.syndication_of, a.id) AS story, MIN(a.published_at) AS published, a.outlet_id
               FROM article_authors aa JOIN articles a ON a.id = aa.article_id
               WHERE aa.journalist_id = ? AND a.is_relevant = 1 AND a.published_at IS NOT NULL
               GROUP BY story""", (j["id"],)).fetchall()
        ages = []
        outlet_counts: dict[int, int] = {}
        last_at_primary = None
        for s in stories:
            published = _parse(s["published"])
            if not published:
                continue
            age = (today - published).days
            ages.append(age)
            if age <= 365:
                outlet_counts[s["outlet_id"]] = outlet_counts.get(s["outlet_id"], 0) + 1
        primary = j["primary_outlet_id"]
        if outlet_counts:
            best = max(outlet_counts, key=outlet_counts.get)
            taken = conn.execute("SELECT 1 FROM journalists WHERE name_key = ? AND primary_outlet_id = ? AND id != ?",
                                 (j["name_key"], best, j["id"])).fetchone()
            if outlet_counts[best] > outlet_counts.get(primary, 0) and not taken:
                primary = best
        last = conn.execute(
            """SELECT MAX(a.published_at) FROM article_authors aa JOIN articles a ON a.id = aa.article_id
               WHERE aa.journalist_id = ? AND a.outlet_id = ?""", (j["id"], primary)).fetchone()[0]
        last_at_primary = _parse(last)
        status = j["status"]
        # possible_move waits for a review; invalid_name stays (pipeline.reclassify kept the row only
        # for its outreach history); an orphan becomes a journalist again once it has stories.
        if status not in ("possible_move", "invalid_name") and (status != "orphan" or stories):
            status = "active" if last_at_primary and (today - last_at_primary).days <= inactive_days else "inactive_at_outlet"
        conn.execute(
            """UPDATE journalists SET primary_outlet_id = ?, status = ?, articles_90d = ?, articles_365d = ?,
               topic_score_90d = ?, topic_score_365d = ? WHERE id = ?""",
            (primary, status, sum(a <= 90 for a in ages), sum(a <= 365 for a in ages),
             round(sum(0.5 ** (a / half_life) for a in ages if a <= 90), 3),
             round(sum(0.5 ** (a / half_life) for a in ages if a <= 365), 3), j["id"]))
        ledger.count("journalists_scored")
    conn.execute("COMMIT")


def _parse(value: str | None) -> datetime | None:
    if not value:
        return None
    try:
        dt = datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError:
        return None
    return dt if dt.tzinfo else dt.replace(tzinfo=UTC)

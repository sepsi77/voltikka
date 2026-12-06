"""Outlet rows: synced from outlets.yaml, plus outlets first seen through Google News."""

from __future__ import annotations

from .db import jdump, jload
from .urls import OutletIndex, host_of


def sync(conn, settings) -> None:
    for o in settings.outlets:
        conn.execute(
            """
            INSERT INTO outlets (key, name, domains, type, language, grp, core, rss_urls, sitemap_urls,
                                 email_pattern, email_pattern_source, notes, config)
            VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
            ON CONFLICT (key) DO UPDATE SET
                name = excluded.name, domains = excluded.domains, type = excluded.type,
                language = excluded.language, grp = excluded.grp, core = 1,
                rss_urls = excluded.rss_urls, sitemap_urls = excluded.sitemap_urls,
                email_pattern = excluded.email_pattern,
                email_pattern_source = excluded.email_pattern_source,
                notes = excluded.notes, config = excluded.config
            """,
            (
                o["key"], o["name"], jdump(o.get("domains", [])), o.get("type", "other"),
                o.get("language"), o.get("group"), jdump(o.get("rss_urls", [])),
                jdump(o.get("news_sitemap_urls", [])), o.get("email_pattern"),
                o.get("email_pattern_source"), o.get("notes"), jdump(o),
            ),
        )
    _fold_host_outlets(conn, settings.outlets)


def _fold_host_outlets(conn, seeds: list[dict]) -> None:
    """A host seen through Google before it became a seed outlet has its own non-core row, keyed by
    the host. After every seed is upserted, each article of such a row is re-mapped by the full
    outlet index (path prefixes respected: yle.fi/a/7- is Svenska Yle), its journalists move to the
    outlet most of their articles now map to, and the row is dropped. A journalist that already
    exists at the target outlet is merged into that row; outreach conversations follow (Greptile
    #7). Each host fold is one transaction."""
    fallback: dict[str, int] = {}   # domain -> first seed (config order) that lists it
    for seed in seeds:
        seed_id = conn.execute("SELECT id FROM outlets WHERE key = ?", (seed["key"],)).fetchone()[0]
        for domain in seed.get("domains", []):
            fallback.setdefault(domain, seed_id)
    folded = {r[0]: r[1] for r in conn.execute(
        f"SELECT id, key FROM outlets WHERE core = 0 AND key IN ({','.join('?' * len(fallback))})",
        list(fallback)).fetchall()} if fallback else {}
    if not folded:
        return
    index = OutletIndex([r for r in Outlets(conn).rows.values() if r["id"] not in folded])
    for old, domain in folded.items():
        conn.execute("BEGIN IMMEDIATE")   # one host fold is all or nothing; write lock before the first read
        try:
            _fold_one(conn, index, old, fallback[domain])
        except BaseException:
            conn.execute("ROLLBACK")
            raise
        conn.execute("COMMIT")


def _fold_one(conn, index: OutletIndex, old: int, default: int) -> None:
    """Re-map one host row's articles and journalists (inside the caller's transaction), then drop it."""
    from .people import merge

    targets = set()
    for aid, url in conn.execute("SELECT id, canonical_url FROM articles WHERE outlet_id = ?", (old,)).fetchall():
        target = index.find(url) or default
        conn.execute("UPDATE articles SET outlet_id = ? WHERE id = ?", (target, aid))
        targets.add(target)
    for jid, key in conn.execute("SELECT id, name_key FROM journalists WHERE primary_outlet_id = ?", (old,)).fetchall():
        counts = conn.execute(
            "SELECT a.outlet_id, COUNT(*) AS n FROM article_authors aa JOIN articles a ON a.id = aa.article_id "
            "WHERE aa.journalist_id = ? GROUP BY a.outlet_id ORDER BY n DESC, a.outlet_id", (jid,)).fetchall()
        target = next((r[0] for r in counts if r[0] in targets), default)
        # The journalist's conversations at this outlet go with them (Greptile #7: the outlet's
        # weekly first-message limit reads outreach_threads.outlet_id). Before a merge moves them.
        conn.execute("UPDATE outreach_threads SET outlet_id = ? WHERE outlet_id = ? AND journalist_id = ?",
                     (target, old, jid))
        twin = conn.execute("SELECT id FROM journalists WHERE name_key = ? AND primary_outlet_id = ?",
                            (key, target)).fetchone()
        if twin:
            merge(conn, twin[0], jid, own_transaction=False)
        else:
            conn.execute("UPDATE journalists SET primary_outlet_id = ? WHERE id = ?", (target, jid))
    # Any other conversation at the outlet (an erased person's, or a journalist who moved before)
    # goes to the host's default outlet, so no row points to a dropped outlet.
    conn.execute("UPDATE outreach_threads SET outlet_id = ? WHERE outlet_id = ?", (default, old))
    conn.execute("DELETE FROM outlets WHERE id = ?", (old,))


class Outlets:
    def __init__(self, conn):
        self.conn = conn
        self.reload()

    def reload(self) -> None:
        self.rows = {}
        for r in self.conn.execute("SELECT * FROM outlets"):
            row = dict(r)
            row["domains"] = jload(r["domains"], [])
            row["config"] = jload(r["config"], {})
            row["path_prefixes"] = row["config"].get("path_prefixes") or {}
            self.rows[row["id"]] = row
        self.index = OutletIndex(self.rows.values())

    def core(self) -> list[dict]:
        return [r for r in self.rows.values() if r["core"]]

    def get(self, outlet_id: int) -> dict:
        return self.rows[outlet_id]

    def for_url(self, url: str) -> int:
        """Outlet id for a URL; an unknown host becomes a non-core outlet named after the host."""
        found = self.index.find(url)
        if found is not None:
            return found
        host = host_of(url)
        self.conn.execute(
            "INSERT OR IGNORE INTO outlets (key, name, domains, type, core) VALUES (?, ?, ?, 'other', 0)",
            (host, host, jdump([host])),
        )
        self.reload()
        return self.index.find(url)

    def names(self) -> list[str]:
        return [r["name"] for r in self.rows.values()]

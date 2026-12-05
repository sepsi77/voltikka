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
        _fold_host_outlets(conn, o)


def _fold_host_outlets(conn, seed: dict) -> None:
    """A host seen through Google before it became a seed outlet has its own non-core row, keyed by
    the host. Move its articles and journalists to the seed and drop it, so one domain maps to one
    outlet. A journalist that already exists at the seed is merged into that row."""
    from .people import merge

    seed_id = conn.execute("SELECT id FROM outlets WHERE key = ?", (seed["key"],)).fetchone()[0]
    for domain in seed.get("domains", []):
        row = conn.execute("SELECT id FROM outlets WHERE key = ? AND core = 0", (domain,)).fetchone()
        if not row:
            continue
        old = row[0]
        conn.execute("UPDATE articles SET outlet_id = ? WHERE outlet_id = ?", (seed_id, old))
        for jid, key in conn.execute("SELECT id, name_key FROM journalists WHERE primary_outlet_id = ?", (old,)).fetchall():
            twin = conn.execute("SELECT id FROM journalists WHERE name_key = ? AND primary_outlet_id = ?",
                                (key, seed_id)).fetchone()
            if twin:
                merge(conn, twin[0], jid)
            else:
                conn.execute("UPDATE journalists SET primary_outlet_id = ? WHERE id = ?", (seed_id, jid))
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

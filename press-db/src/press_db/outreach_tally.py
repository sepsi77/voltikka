"""`outreach tally` (VOL-58): one Task Buddy comment per complete Helsinki month on the standing task
"Outreach tally".

A month is due from the month of the first `outreach_threads` row through last month. It is posted
only after an ok `outreach_sync` run and an ok `fetch_and_enrich` run that both started after the
month ended (VOL-58 review M9), so the month's last replies and the articles published at its end
are in; until then the month waits (counted `waiting`, exit 0). A posted month
has a `runs` row with job `outreach_tally:<YYYY-MM>` and status ok, so later runs skip it without a
Task Buddy read. Before posting, the task's comments are checked for the month's heading, so a run
that posted and then lost its answer (or failed before the runs row) never posts twice. Task Buddy
down: nothing more is posted, the job fails, and the next run posts every missed month.

Counts per month (UTC times read as Helsinki dates): first messages and follow-ups (out rows `sent`
or `uncertain` by `at`), replies (inbound `reply` + `manual`), opt-outs (inbound `opt_out` rows,
plus conversations closed `opt_out` without such a row: the agent's label or the address check),
bounces (inbound `bounce` rows) and stories. A story is an article published in the month whose
text names Voltikka (`voltikka_alias_match`, not the model flag alone: agent decision D13) or links
to voltikka.fi (`links_voltikka`), authored by a journalist who got a counted first message in the
90 days before publication. Syndicated copies are one story (`syndication_of` groups them); the
story is placed by its earliest qualifying copy, so it is counted in one month only.
"""

from __future__ import annotations

from datetime import UTC, date, datetime, timedelta

from .apis import ApiError, Uncertain
from .db import jdump, now
from .outreach import HELSINKI
from .taskbuddy import marker_line, no_mentions

JOB = "outreach_tally"
MARKER = "outreach:tally"
TITLE = "Outreach tally"
LABEL = "outreach-tally"
STORY_WINDOW = timedelta(days=90)
_COUNTED = ("sent", "uncertain")


def heading(month: str) -> str:
    return f"Outreach tally {month}"


def tally(conn, settings, ledger, tb, today: date) -> list[str]:
    """Post every due month; the months posted (or found already posted) in this run."""
    months = due_months(conn, today)
    if not months:
        print("outreach tally: no complete month to post")
        ledger.count("nothing_due")
        return []
    ready = ready_through(conn)
    waiting = [m for m in months if ready is None or month_end(m) > ready]
    if waiting:
        print(f"outreach tally: {', '.join(waiting)} waits for an ok outreach sync and article fetch "
              "that started after the month ended")
        ledger.count("waiting", len(waiting))
    months = [m for m in months if m not in waiting]
    if not months:
        return []
    done: list[str] = []
    try:
        found = _standing_task(tb, settings)
        if found is None:
            raise ApiError("the tally task's create answer was lost and a marker search does not find it")
        key = found["task"]["key"]
        posted = {_first_line(c.get("body_md")) for c in found.get("comments") or []}
        for month in months:
            counts, stories = month_tally(conn, month)
            if heading(month) in posted:
                ledger.count("already_posted")
            else:
                tb.comment(key, comment(month, counts, stories))
                ledger.count("posted")
            conn.execute("INSERT INTO runs (job, started_at, finished_at, status, counts) VALUES (?, ?, ?, 'ok', ?)",
                         (f"{JOB}:{month}", now(), now(), jdump({**counts, "stories": len(stories), "task": key})))
            done.append(month)
    except ApiError as exc:
        # Only a failure is recorded for kind "tally", so the job fails even after earlier months
        # were posted; the rest go out on the next run.
        ledger.outcome("tally", False)
        ledger.error(f"outreach tally stopped: {exc}")
        print(f"outreach tally: Task Buddy failed, stopping ({exc})")
    return done


def due_months(conn, today: date) -> list[str]:
    """YYYY-MM of every complete Helsinki month from the first conversation's month through last
    month that has no ok `outreach_tally:<month>` run."""
    first = conn.execute("SELECT MIN(opened_at) FROM outreach_threads").fetchone()[0]
    if not first:
        return []
    month = _helsinki(first).date().replace(day=1)
    current = today.replace(day=1)
    posted = {r[0].split(":", 1)[1] for r in conn.execute(
        "SELECT job FROM runs WHERE job LIKE ? AND status = 'ok'", (f"{JOB}:%",))}
    out = []
    while month < current:
        if f"{month:%Y-%m}" not in posted:
            out.append(f"{month:%Y-%m}")
        month = (month + timedelta(days=32)).replace(day=1)
    return out


# The jobs whose data a month's tally reads: the mailbox sync and the article fetch.
READY_JOBS = ("outreach_sync", "fetch_and_enrich")


def ready_through(conn) -> str | None:
    """The start (UTC, as stored) of the older of the newest ok runs of READY_JOBS: every month that
    ended by then has its mail and articles read. None when a job has no ok run."""
    starts = [conn.execute("SELECT MAX(started_at) FROM runs WHERE job = ? AND status = 'ok'", (job,)).fetchone()[0]
              for job in READY_JOBS]
    return None if None in starts else min(starts)


def month_end(month: str) -> str:
    """The first instant after the Helsinki month YYYY-MM, as a stored UTC time."""
    first = date.fromisoformat(f"{month}-01")
    nxt = (first + timedelta(days=32)).replace(day=1)
    return datetime(nxt.year, nxt.month, 1, tzinfo=HELSINKI).astimezone(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")


def month_tally(conn, month: str) -> tuple[dict, list[dict]]:
    """(counts, stories) of one Helsinki month YYYY-MM."""
    def in_month(at: str | None) -> bool:
        return bool(at) and f"{_helsinki(at):%Y-%m}" == month

    rows = conn.execute("SELECT m.direction, m.kind, m.state, m.at FROM outreach_messages m").fetchall()
    out = [r for r in rows if r["direction"] == "out" and r["state"] in _COUNTED and in_month(r["at"])]
    inbound = [r for r in rows if r["direction"] == "in" and in_month(r["at"])]
    silent_opt_outs = conn.execute(
        "SELECT closed_at FROM outreach_threads t WHERE close_reason = 'opt_out' AND NOT EXISTS "
        "(SELECT 1 FROM outreach_messages m WHERE m.thread_id = t.id AND m.direction = 'in' AND m.kind = 'opt_out')"
    ).fetchall()
    counts = {
        "first_messages": sum(r["kind"] == "first" for r in out),
        "follow_ups": sum(r["kind"] == "follow_up" for r in out),
        "replies": sum(r["kind"] in ("reply", "manual") for r in inbound),
        "opt_outs": sum(r["kind"] == "opt_out" for r in inbound) + sum(in_month(r[0]) for r in silent_opt_outs),
        "bounces": sum(r["kind"] == "bounce" for r in inbound),
    }
    return counts, [s for s in stories(conn) if f"{s['date']:%Y-%m}" == month]


def stories(conn) -> list[dict]:
    """Every qualifying story, one per syndication group, placed at its earliest qualifying copy."""
    firsts: dict[int, list[datetime]] = {}
    for r in conn.execute(
            "SELECT t.journalist_id, m.at FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
            "WHERE m.direction = 'out' AND m.kind = 'first' AND m.state IN ('sent', 'uncertain') "
            "AND t.journalist_id IS NOT NULL"):
        firsts.setdefault(r["journalist_id"], []).append(_helsinki(r["at"]))
    best: dict[int, dict] = {}
    for a in conn.execute(
            "SELECT a.id, COALESCE(a.syndication_of, a.id) AS story, a.title, a.canonical_url, a.published_at, "
            "a.voltikka_alias_match, a.links_voltikka, o.name AS outlet, "
            "(SELECT group_concat(journalist_id) FROM article_authors WHERE article_id = a.id) AS authors "
            "FROM articles a LEFT JOIN outlets o ON o.id = a.outlet_id WHERE a.status = 'enriched' "
            "AND a.published_at IS NOT NULL AND (a.voltikka_alias_match = 1 OR a.links_voltikka = 1)"):
        published = _helsinki(a["published_at"])
        authors = [int(x) for x in (a["authors"] or "").split(",") if x]
        if not any(published - STORY_WINDOW <= at <= published for j in authors for at in firsts.get(j, [])):
            continue
        current = best.get(a["story"])
        if current is None or (published, a["id"]) < (current["date"], current["id"]):
            what = [w for w, flag in (("mention", a["voltikka_alias_match"]), ("link", a["links_voltikka"]))
                    if flag == 1]
            best[a["story"]] = {"id": a["id"], "date": published, "title": a["title"], "url": a["canonical_url"],
                                "outlet": a["outlet"] or "unknown outlet", "what": ", ".join(what)}
    return sorted(best.values(), key=lambda s: (s["date"], s["id"]))


def comment(month: str, counts: dict, story_list: list[dict]) -> str:
    lines = [
        heading(month), "",
        f"- First messages: {counts['first_messages']}",
        f"- Follow-ups: {counts['follow_ups']}",
        f"- Replies: {counts['replies']}",
        f"- Opt-outs: {counts['opt_outs']}",
        f"- Bounces: {counts['bounces']}",
        f"- Stories that mention or link Voltikka: {len(story_list)}",
        "", "Stories (authors emailed in the 90 days before publication; syndicated copies once):",
    ]
    # Titles and outlet names come from the web: they never notify anyone (review M21).
    lines += [no_mentions(f"- {s['date']:%Y-%m-%d} {s['outlet']}: \"{s['title']}\" {s['url']} ({s['what']})")
              for s in story_list] or ["- none"]
    return "\n".join(lines) + "\n"


def _standing_task(tb, settings) -> dict | None:
    """The tally task (full get_task result), found by marker or created once. A create whose answer
    was lost is searched again; still missing → None (never a blind second create)."""
    found = tb.find_by_marker(MARKER)
    if found:
        return found
    body = ("Monthly outreach tally (VOL-58): one comment per month, posted by the press-db worker "
            "(`outreach tally`).\n\n" + marker_line(MARKER) + "\n")
    try:
        task = tb.create_task(TITLE, body, labels=[LABEL], assignee=settings.secret("OUTREACH_OWNER"), status="todo")
    except Uncertain:
        return tb.find_by_marker(MARKER)
    return tb.get_task(task["key"])


def _first_line(text: str | None) -> str:
    lines = (text or "").strip().splitlines()
    return lines[0].lstrip("#").strip() if lines else ""


def _helsinki(at: str) -> datetime:
    return datetime.fromisoformat(at).astimezone(HELSINKI)

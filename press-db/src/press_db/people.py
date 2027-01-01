"""Journalists: resolution from bylines, review flags, merge, and GDPR deletion."""

from __future__ import annotations

import re

from . import evidence
from .db import now
from .text import name_hash, name_key

ERASED_TITLE = "Outreach: poistettu"


def resolve(conn, name: str, outlet_id: int) -> int | None:
    """The journalist a byline at this outlet means (link_authors' identity rule), if there is one."""
    key = name_key(name)
    group = conn.execute("SELECT grp FROM outlets WHERE id = ?", (outlet_id,)).fetchone()[0]
    row = conn.execute("SELECT id FROM journalists WHERE name_key = ? AND primary_outlet_id = ?",
                       (key, outlet_id)).fetchone()
    if row is None and group:
        row = conn.execute(
            "SELECT j.id FROM journalists j JOIN outlets o ON o.id = j.primary_outlet_id "
            "WHERE j.name_key = ? AND o.grp = ? ORDER BY j.id LIMIT 1", (key, group)).fetchone()
    return row[0] if row else None


def link_authors(conn, article_id: int, outlet_id: int, published_at: str | None, people: list[str],
                 author_urls: dict[str, str], byline_raw: str | None) -> list[int]:
    """Link an article to journalists, creating them when needed.

    Same name at the same outlet is the same person. Same name at another outlet of the same owner
    group is treated as a syndicated story by that person (Alma, Sanoma, Keskisuomalainen and Kaleva
    Media papers reprint each other). Same name at an unrelated outlet becomes a separate journalist
    with status possible_move and a review row; it is never merged automatically.
    """
    seen = published_at or now()
    ids = []
    for person in people:
        key = name_key(person)
        if conn.execute("SELECT 1 FROM suppressed_names WHERE name_hash = ?", (name_hash(person),)).fetchone():
            continue
        journalist_id = resolve(conn, person, outlet_id)
        if journalist_id is None:
            others = [r[0] for r in conn.execute("SELECT id FROM journalists WHERE name_key = ?", (key,))]
            journalist_id = conn.execute(
                "INSERT INTO journalists (full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                "VALUES (?, ?, ?, ?, ?, ?)",
                (person, key, outlet_id, "possible_move" if others else "active", seen, seen),
            ).lastrowid
            for other in others:
                conn.execute(
                    "INSERT OR IGNORE INTO journalist_reviews (journalist_id, other_journalist_id, reason, created_at) "
                    "VALUES (?, ?, 'same name at another outlet', ?)", (journalist_id, other, now()))
        else:
            conn.execute(
                "UPDATE journalists SET first_seen = MIN(COALESCE(first_seen, ?), ?), "
                "last_seen = MAX(COALESCE(last_seen, ?), ?) WHERE id = ?",
                (seen, seen, seen, seen, journalist_id))
        conn.execute(
            "INSERT OR IGNORE INTO article_authors (article_id, journalist_id, byline_raw, author_url) "
            "VALUES (?, ?, ?, ?)", (article_id, journalist_id, byline_raw, author_urls.get(person)))
        ids.append(journalist_id)
    return ids


def _link_waiting(conn, journalist_id: int) -> None:
    """Link the articles whose waiting byline means this journalist, before a merge takes the row away:
    the weekly match would not find it any more and would make the person a new journalist."""
    name = conn.execute("SELECT full_name FROM journalists WHERE id = ?", (journalist_id,)).fetchone()[0]
    for article_id, outlet_id in evidence.naming(conn, name):
        if resolve(conn, name, outlet_id) == journalist_id:
            for found in evidence.take(conn, article_id, name):
                link_authors(conn, article_id, outlet_id, found.observed_at, found.names, found.urls, found.byline_raw)


def merge(conn, keep_id: int, drop_id: int, own_transaction: bool = True) -> None:
    """Manual merge after review: move articles (also those that wait for the match) and contacts of
    drop_id to keep_id.

    With own_transaction=False the caller holds the transaction (outlet folding)."""
    if keep_id == drop_id:
        raise ValueError(f"cannot merge journalist {keep_id} into itself")
    for jid in (keep_id, drop_id):
        if not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone():
            raise KeyError(f"journalist {jid} not found")
    if own_transaction:
        conn.execute("BEGIN IMMEDIATE")   # _link_waiting reads first
    _link_waiting(conn, drop_id)
    conn.execute("UPDATE OR IGNORE article_authors SET journalist_id = ? WHERE journalist_id = ?", (keep_id, drop_id))
    conn.execute("UPDATE OR IGNORE contacts SET journalist_id = ? WHERE journalist_id = ?", (keep_id, drop_id))
    conn.execute("UPDATE OR IGNORE email_check_owners SET journalist_id = ? WHERE journalist_id = ?", (keep_id, drop_id))
    conn.execute("DELETE FROM email_check_owners WHERE journalist_id = ?", (drop_id,))
    # Outreach conversations move too (VOL-58). Both people in one batch: both rows stay, the
    # dropped one under batch key "<batch_key>#merged-t<its own id>" (UNIQUE batch_key,
    # journalist_id). The suffix is the conversation's id, never a journalist id: SQLite can give a
    # merged-away journalist's id to a new journalist, whose later merge would repeat the key (V9).
    # The stored marker does not change, so `outreach plan` still resumes a moved row with its batch
    # (it selects rows by marker) and finds a task whose create answer was lost.
    conn.execute("UPDATE outreach_threads SET batch_key = batch_key || '#merged-t' || id WHERE journalist_id = ? "
                 "AND batch_key IN (SELECT batch_key FROM outreach_threads WHERE journalist_id = ?)",
                 (drop_id, keep_id))
    conn.execute("UPDATE outreach_threads SET journalist_id = ? WHERE journalist_id = ?", (keep_id, drop_id))
    # One open conversation per journalist: two would block each other's first message ("open
    # conversation"). The newest stays open; the others close `merged` with merged_into = the kept
    # one (mail to them goes there: V4), and `outreach sync` tells their tasks (merge_notice,
    # VOL-58). A merge runs without Task Buddy (also inside a pipeline or outlet-fold transaction),
    # so the notice is left for the sync.
    kept = conn.execute("SELECT id FROM outreach_threads WHERE journalist_id = ? AND closed_at IS NULL "
                        "ORDER BY opened_at DESC, id DESC LIMIT 1", (keep_id,)).fetchone()
    if kept:
        conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'merged', merge_notice = 'pending', "
                     "merged_into = ? WHERE journalist_id = ? AND closed_at IS NULL AND id != ?",
                     (now(), kept[0], keep_id, kept[0]))
    conn.execute(
        "UPDATE journalists SET first_seen = (SELECT MIN(first_seen) FROM journalists WHERE id IN (?, ?)), "
        "last_seen = (SELECT MAX(last_seen) FROM journalists WHERE id IN (?, ?)) WHERE id = ?",
        (keep_id, drop_id, keep_id, drop_id, keep_id))
    # Open reviews between drop_id and other journalists move to keep_id: the merge settles only
    # the pair being merged, never keep_id's reviews with someone else. The pair's own review
    # goes with drop_id (ON DELETE CASCADE).
    # Where keep_id already has a review with the same other journalist, the move below is ignored
    # (UNIQUE pair) and the row dies with drop_id: an open review of drop_id reopens keep_id's.
    conn.execute("UPDATE journalist_reviews SET resolved_at = NULL WHERE journalist_id = ? AND other_journalist_id IN "
                 "(SELECT other_journalist_id FROM journalist_reviews WHERE journalist_id = ? AND resolved_at IS NULL)",
                 (keep_id, drop_id))
    conn.execute("UPDATE journalist_reviews SET resolved_at = NULL WHERE other_journalist_id = ? AND journalist_id IN "
                 "(SELECT journalist_id FROM journalist_reviews WHERE other_journalist_id = ? AND resolved_at IS NULL)",
                 (keep_id, drop_id))
    conn.execute("UPDATE OR IGNORE journalist_reviews SET journalist_id = ? WHERE journalist_id = ? "
                 "AND other_journalist_id != ?", (keep_id, drop_id, keep_id))
    conn.execute("UPDATE OR IGNORE journalist_reviews SET other_journalist_id = ? WHERE other_journalist_id = ? "
                 "AND journalist_id != ?", (keep_id, drop_id, keep_id))
    conn.execute("DELETE FROM journalists WHERE id = ?", (drop_id,))
    if own_transaction:
        conn.execute("COMMIT")


class OutreachRunning(RuntimeError):
    """`delete-journalist` refused: an outreach run is `running` (VOL-58 D22), or the person has a
    send Gmail may hold that press.db cannot find again (`sending`/`uncertain`, CodeRabbit round 3)."""


# Every outreach job's run row (cli: outreach_plan_reviews, outreach_plan_pitches, outreach_send,
# outreach_sync, outreach_tally) starts with this; the tally's per-month rows are written `ok`.
OUTREACH_JOB_PREFIX = "outreach_"


def suppress_name(conn, name: str, reason: str) -> None:
    """Block a name (stored as a hash) and remove it from the bylines that wait for matching."""
    conn.execute("BEGIN IMMEDIATE")
    try:
        conn.execute("INSERT OR REPLACE INTO suppressed_names (name_hash, reason, added_at) VALUES (?, ?, ?)",
                     (name_hash(name), reason, now()))
        evidence.remove(conn, name)
    except BaseException:
        conn.execute("ROLLBACK")
        raise
    conn.execute("COMMIT")


def delete(conn, journalist_id: int, reason: str, suppress: bool = True, force: bool = False) -> dict:
    """GDPR erasure: remove the person, their contacts and author links; keep anonymised articles.

    With suppress (the default) every address the person had (contacts, `email_check_owners`,
    their conversations' recipients) goes to the suppression list and a hash of their name blocks
    re-creation from future bylines.

    One SQLite transaction (BEGIN IMMEDIATE), no outreach client needed (VOL-58 D21). D22: it
    refuses (OutreachRunning, nothing changed) while any outreach run has a `running` runs row, and
    while the person has a `sending` or `uncertain` send (Gmail may hold it; only its Message-ID,
    which the erasure clears, could find it; the operator checks Gmail Sent first). The
    check is inside the transaction, and every outreach job inserts its run row as one autocommit
    statement that needs the same write lock, so the two serialize: a run that started first makes
    the erasure refuse, and a run that starts after the commit sees the suppression and the
    anonymised rows (the D21 checks before each external step). A crashed run stays `running` and
    makes it refuse too: force skips the check after the operator has made sure no outreach process
    runs. The transaction records the external clean-up in `erasure_leftovers` (task keys, markers of
    conversations whose task key was never stored, Gmail thread ids, and with suppress the addresses
    for the Gmail sweep except one another journalist also has), then anonymises the outreach rows
    (kind, batch, outlet, dates and outcome stay for the tally; an open conversation closes
    `deleted`; a `sending` claim becomes `uncertain`). `erasure_cleanup` does the Task Buddy and
    Gmail work."""
    conn.execute("BEGIN IMMEDIATE")
    try:
        running = [] if force else conn.execute(
            "SELECT id, job, started_at FROM runs WHERE status = 'running' AND substr(job, 1, ?) = ? ORDER BY id",
            (len(OUTREACH_JOB_PREFIX), OUTREACH_JOB_PREFIX)).fetchall()
        # A send Gmail may have taken but press.db never confirmed has no Gmail thread id, and the
        # erasure clears its Message-ID: nothing could find it again. The operator finds it in
        # Gmail Sent first (CodeRabbit round 3). Both reasons are named, so a --force after a
        # crashed run's refusal still knows the Message-ID.
        unconfirmed = [] if force else conn.execute(
            "SELECT m.rfc_message_id, m.state, m.at FROM outreach_messages m JOIN outreach_threads t "
            "ON t.id = m.thread_id WHERE t.journalist_id = ? AND m.direction = 'out' "
            "AND m.state IN ('sending', 'uncertain') ORDER BY m.id", (journalist_id,)).fetchall()
        reasons = []
        if running:
            reasons.append("outreach run in progress: " + ", ".join(
                f"{r['job']} (run {r['id']}, started {r['started_at']})" for r in running))
        if unconfirmed:
            reasons.append("unconfirmed send: " + ", ".join(
                f"{r['state']} {r['rfc_message_id']} at {r['at']}" for r in unconfirmed))
        if reasons:
            raise OutreachRunning("; ".join(reasons))
        result = _erase(conn, journalist_id, reason, suppress)
    except BaseException:
        conn.execute("ROLLBACK")
        raise
    conn.execute("COMMIT")
    return result


def _erase(conn, journalist_id: int, reason: str, suppress: bool) -> dict:
    row = conn.execute("SELECT * FROM journalists WHERE id = ?", (journalist_id,)).fetchone()
    if row is None:
        raise KeyError(f"journalist {journalist_id} not found")
    name = row["full_name"]
    threads = conn.execute("SELECT id, tb_task_key, gmail_thread_id, marker, recipient_email FROM outreach_threads "
                           "WHERE journalist_id = ?", (journalist_id,)).fetchall()
    thread_ids = [t["id"] for t in threads]
    marks = ",".join("?" * len(thread_ids))
    messages = conn.execute(f"SELECT gmail_thread_id FROM outreach_messages "
                            f"WHERE thread_id IN ({marks})", thread_ids).fetchall() if thread_ids else []
    # Every address the person had. A rejected address has left contacts but keeps its owner row.
    addresses = list(dict.fromkeys(
        a.strip().lower() for (a,) in conn.execute(
            "SELECT value FROM contacts WHERE journalist_id = ? AND type = 'email' "
            "UNION ALL SELECT email FROM email_check_owners WHERE journalist_id = ? "
            "UNION ALL SELECT recipient_email FROM outreach_threads WHERE journalist_id = ?",
            (journalist_id, journalist_id, journalist_id)) if a and a.strip()))
    # An address another journalist also has (a shared desk address) is suppressed but not swept:
    # its Gmail threads belong to other people too. This person's own threads go by id.
    shared = {a.strip().lower() for (a,) in conn.execute(
        "SELECT value FROM contacts WHERE type = 'email' AND journalist_id IS NOT NULL AND journalist_id != ? "
        "UNION SELECT email FROM email_check_owners WHERE journalist_id != ? "
        "UNION SELECT recipient_email FROM outreach_threads WHERE journalist_id IS NOT NULL AND journalist_id != ?",
        (journalist_id, journalist_id, journalist_id)) if a}
    leftovers = list(dict.fromkeys(
        [("task", t["tb_task_key"]) for t in threads if t["tb_task_key"]]
        # A conversation whose task key was never stored: the marker finds a task whose create
        # answer was lost.
        + [("marker", t["marker"]) for t in threads if t["marker"] and not t["tb_task_key"]]
        + [("gmail_thread", g) for g in [t["gmail_thread_id"] for t in threads]
           + [m["gmail_thread_id"] for m in messages] if g]
        # Without suppression (data clean-up, e.g. a misparsed name) no Gmail sweep: the address may
        # be a real person's whose mail is not ours to trash (CodeRabbit).
        + [("address", a) for a in addresses if suppress and a not in shared]))
    stamp = now()
    conn.executemany("INSERT INTO erasure_leftovers (kind, value, created_at) VALUES (?, ?, ?) "
                     "ON CONFLICT (kind, value) DO UPDATE SET created_at = excluded.created_at",
                     [(kind, value, stamp) for kind, value in leftovers])
    # An article whose byline still waits for `press-db match` is this person's when the match would
    # link it to them. It is anonymised like a linked one. With suppress the name also leaves every
    # other waiting byline, because the match would not link it anywhere.
    article_ids = list(dict.fromkeys([r[0] for r in conn.execute(
        "SELECT article_id FROM article_authors WHERE journalist_id = ?", (journalist_id,))]
        + [article_id for article_id, outlet_id in evidence.naming(conn, name)
           if resolve(conn, name, outlet_id) == journalist_id]))
    evidence.remove(conn, name, None if suppress else article_ids)
    for article_id in article_ids:
        byline = conn.execute("SELECT byline_raw FROM articles WHERE id = ?", (article_id,)).fetchone()[0]
        conn.execute("UPDATE articles SET byline_raw = ?, anonymised = 1 WHERE id = ?",
                     (_redact(byline, name), article_id))
        for other_id, raw in conn.execute("SELECT journalist_id, byline_raw FROM article_authors "
                                          "WHERE article_id = ?", (article_id,)).fetchall():
            conn.execute("UPDATE article_authors SET byline_raw = ? WHERE article_id = ? AND journalist_id = ?",
                         (_redact(raw, name), article_id, other_id))
    conn.execute("UPDATE quoted_sources SET person_name = NULL, person_title = NULL WHERE person_name = ?", (name,))
    # Verification results hold the address too. Checks this person owned are removed once no other
    # journalist owns them. A check without owners goes when it is one of this person's addresses or
    # the address their outlet's pattern makes from the name.
    from .contacts import pattern_email
    conn.execute("DELETE FROM email_check_owners WHERE journalist_id = ?", (journalist_id,))
    pattern = conn.execute("SELECT email_pattern FROM outlets WHERE id = ?", (row["primary_outlet_id"],)).fetchone()
    candidates = set(addresses) | ({pattern_email(pattern[0], name)} - {None} if pattern and pattern[0] else set())
    conn.executemany("DELETE FROM email_checks WHERE email = ? AND NOT EXISTS "
                     "(SELECT 1 FROM email_check_owners o WHERE o.email = email_checks.email)",
                     [(e,) for e in candidates])
    conn.execute("DELETE FROM contacts WHERE journalist_id = ?", (journalist_id,))
    conn.execute("DELETE FROM article_authors WHERE journalist_id = ?", (journalist_id,))
    if thread_ids:
        conn.execute(f"UPDATE outreach_messages SET rfc_message_id = NULL, gmail_message_id = NULL, "
                     f"gmail_thread_id = NULL, angle = NULL, handoff_pending = 0, "
                     f"state = CASE state WHEN 'sending' THEN 'uncertain' ELSE state END "
                     f"WHERE thread_id IN ({marks})", thread_ids)
        conn.execute(f"UPDATE outreach_threads SET journalist_id = NULL, recipient_email = NULL, tb_task_key = NULL, "
                     f"gmail_thread_id = NULL, marker = NULL, "
                     f"close_reason = CASE WHEN closed_at IS NULL THEN 'deleted' ELSE close_reason END, "
                     f"closed_at = COALESCE(closed_at, ?) WHERE id IN ({marks})", [stamp, *thread_ids])
    conn.execute("DELETE FROM journalists WHERE id = ?", (journalist_id,))
    if suppress:
        # An upsert: an address an opt-out suppressed first takes the erasure reason, so `outreach
        # sync` trashes its later mail too (CodeRabbit round 3).
        conn.executemany("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, ?, ?) "
                         "ON CONFLICT (email) DO UPDATE SET reason = excluded.reason, added_at = excluded.added_at",
                         [(email, f"deleted: {reason}", stamp) for email in addresses])
        conn.execute("INSERT OR IGNORE INTO suppressed_names (name_hash, reason, added_at) VALUES (?, ?, ?)",
                     (name_hash(name), reason, stamp))
    return {"articles_anonymised": len(article_ids), "emails_suppressed": len(addresses) if suppress else 0,
            "outreach_threads_anonymised": len(thread_ids), "cleanup_items": len(leftovers)}


def erasure_cleanup(conn, tb, gmail) -> dict:
    """Work off `erasure_leftovers` (VOL-58 D21), best effort; `delete-journalist` and
    `erasure-cleanup` run it. tb and gmail are None when outreach is not configured: their rows are
    then left. task: the title becomes ERASED_TITLE (Task Buddy keeps a deleted task's title in its
    event log; COPY-V-001), then the task is deleted; the body is never cleared, so its marker still
    finds a task whose delete failed. marker: the task it finds, the same way; a marker whose search
    found nothing is not searched again, so it goes to result["markers"] and is printed for the
    operator to search after the next tick. gmail_thread: trash.
    A row goes when its work succeeded or its target is gone (NotFound), and only the row that was
    worked (same id, kind and value: an id SQLite gave to a newer row is not deleted). address:
    every Gmail thread from or to it outside the trash, spam included (all pages), goes to the trash;
    the row goes only when a sweep finds nothing left (that empty sweep is final), so a run that
    trashed something keeps it and the rerun after the next outreach tick confirms. Mail that comes
    from the address later is trashed by `outreach sync` (D22). Our own address and anything that is
    not a plain address are never searched. Any other error keeps the row, and that
    service's later rows wait for the next run. {done, left, tasks_deleted, threads_trashed, errors}."""
    from .apis import ApiError, NotFound

    result = {"done": 0, "left": 0, "tasks_deleted": 0, "threads_trashed": 0, "errors": []}
    down: set[str] = set()
    # Address sweeps first: the person's own threads are then trashed by the sweep, so the first run
    # keeps the address and the rerun after the next outreach tick sweeps it again.
    for row in conn.execute("SELECT * FROM erasure_leftovers ORDER BY kind != 'address', id").fetchall():
        service = "taskbuddy" if row["kind"] in ("task", "marker") else "gmail"
        if (tb if service == "taskbuddy" else gmail) is None or service in down:
            result["left"] += 1
            continue
        try:
            finished = _clean_one(row["kind"], row["value"], tb, gmail, result)
        except NotFound:
            finished = True
        except ApiError as exc:
            down.add(service)
            result["left"] += 1
            result["errors"].append(f"{row['kind']}: {exc}")
            continue
        if not finished:
            result["left"] += 1
            continue
        conn.execute("DELETE FROM erasure_leftovers WHERE id = ? AND kind = ? AND value = ?",
                     (row["id"], row["kind"], row["value"]))
        result["done"] += 1
    return result


def _clean_one(kind: str, value: str, tb, gmail, result: dict) -> bool:
    """One leftover's work; False when it must run again (an address sweep that trashed something)."""
    from .apis import NotFound

    if kind == "marker":
        found = tb.find_by_marker(value)
        if found:
            erase_task(tb, found["task"]["key"])
            result["tasks_deleted"] += 1
        else:   # the row goes and is never searched again: printed, so the operator searches it later
            result.setdefault("markers", []).append(value)
    elif kind == "task":
        erase_task(tb, value)
        result["tasks_deleted"] += 1
    elif kind == "gmail_thread":
        gmail.trash_thread(value)
        result["threads_trashed"] += 1
    elif kind == "address":
        if value == gmail.sender.strip().lower() or not _SEARCHABLE.fullmatch(value):
            return True
        # includeSpamTrash brings spam in whatever Gmail makes of the query; -in:trash keeps
        # what is already trashed out (CodeRabbit).
        threads = gmail.list_thread_ids(f"-in:trash (from:{value} OR to:{value})", include_spam_trash=True)
        for thread_id in threads:
            try:
                gmail.trash_thread(thread_id)
                result["threads_trashed"] += 1
            except NotFound:
                pass
        return not threads
    return True


def erase_task(tb, key: str) -> None:
    """Delete a conversation task: the title becomes ERASED_TITLE first (Task Buddy keeps a deleted
    task's title in its event log), the body stays (its marker finds the task if the delete fails).
    Task Buddy's agent session records still hold copies of the dossier and reply comments; the
    privacy page says so, and deleting them needs a Task Buddy op that does not exist yet."""
    tb.update_task(key, title=ERASED_TITLE)
    tb.delete_task(key)


def cleanup_summary(result: dict) -> str:
    """One line for `delete-journalist` and `erasure-cleanup`."""
    text = (f"erasure clean-up: {result['done']} done, {result['left']} left (tasks deleted "
            f"{result['tasks_deleted']}, Gmail threads trashed {result['threads_trashed']})")
    text += "".join(f"; searched marker {m} once (search Task Buddy for it after the next outreach tick; rename a "
                    f"task found there to '{ERASED_TITLE}', then delete it)" for m in result.get("markers", []))
    if result["errors"]:
        text += "; failed: " + "; ".join(result["errors"])
    if result["left"]:
        text += ". Run `press-db erasure-cleanup` again (after the next outreach tick) until nothing is left."
    return text


_SEARCHABLE = re.compile(r"[^\s\"(){}]+@[^\s\"(){}]+")


def _redact(byline: str | None, name: str) -> str | None:
    if not byline:
        return byline
    # Any run of whitespace between the name's words matches ("Liisa  Virtanen").
    pattern = r"\s+".join(re.escape(part) for part in name.split())
    return re.sub(pattern, "[poistettu]", byline, flags=re.I)

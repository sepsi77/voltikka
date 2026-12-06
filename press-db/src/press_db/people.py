"""Journalists: resolution from bylines, review flags, merge, and GDPR deletion."""

from __future__ import annotations

import hashlib
import re
from datetime import UTC, datetime, timedelta

from .db import now
from .text import name_key

ERASED_TITLE = "Outreach: poistettu"

# A `sending` claim younger than this may still be on its way to Gmail: erasure waits (V2).
SEND_IN_FLIGHT = timedelta(minutes=15)


class SendInProgress(RuntimeError):
    """An outreach send of the person is in flight: the erasure stops and is run again later."""


def name_hash(name: str) -> str:
    return hashlib.sha256(name_key(name).encode()).hexdigest()


def link_authors(conn, article_id: int, outlet_id: int, published_at: str | None, people: list[str],
                 author_urls: dict[str, str], byline_raw: str | None) -> list[int]:
    """Link an article to journalists, creating them when needed.

    Same name at the same outlet is the same person. Same name at another outlet of the same owner
    group is treated as a syndicated story by that person (Alma, Sanoma, Keskisuomalainen and Kaleva
    Media papers reprint each other). Same name at an unrelated outlet becomes a separate journalist
    with status possible_move and a review row; it is never merged automatically.
    """
    seen = published_at or now()
    group = conn.execute("SELECT grp FROM outlets WHERE id = ?", (outlet_id,)).fetchone()[0]
    ids = []
    for person in people:
        key = name_key(person)
        if conn.execute("SELECT 1 FROM suppressed_names WHERE name_hash = ?", (name_hash(person),)).fetchone():
            continue
        row = conn.execute("SELECT id FROM journalists WHERE name_key = ? AND primary_outlet_id = ?",
                           (key, outlet_id)).fetchone()
        if row is None and group:
            row = conn.execute(
                "SELECT j.id FROM journalists j JOIN outlets o ON o.id = j.primary_outlet_id "
                "WHERE j.name_key = ? AND o.grp = ? ORDER BY j.id LIMIT 1", (key, group)).fetchone()
        if row is None:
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
            journalist_id = row[0]
            conn.execute(
                "UPDATE journalists SET first_seen = MIN(COALESCE(first_seen, ?), ?), "
                "last_seen = MAX(COALESCE(last_seen, ?), ?) WHERE id = ?",
                (seen, seen, seen, seen, journalist_id))
        conn.execute(
            "INSERT OR IGNORE INTO article_authors (article_id, journalist_id, byline_raw, author_url) "
            "VALUES (?, ?, ?, ?)", (article_id, journalist_id, byline_raw, author_urls.get(person)))
        ids.append(journalist_id)
    return ids


def merge(conn, keep_id: int, drop_id: int, own_transaction: bool = True) -> None:
    """Manual merge after review: move articles and contacts of drop_id to keep_id.

    With own_transaction=False the caller holds the transaction (outlet folding)."""
    if keep_id == drop_id:
        raise ValueError(f"cannot merge journalist {keep_id} into itself")
    for jid in (keep_id, drop_id):
        if not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone():
            raise KeyError(f"journalist {jid} not found")
    if own_transaction:
        conn.execute("BEGIN")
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


def delete(conn, journalist_id: int, reason: str, suppress: bool = True, tb=None, gmail=None,
           at: datetime | None = None) -> dict:
    """GDPR erasure: remove the person, their contacts and author links; keep anonymised articles.

    With suppress (the default) their email addresses go to the suppression list and a hash of
    their name blocks re-creation from future bylines.

    Outreach (VOL-58): tb and gmail are the TaskBuddy and Gmail clients, None when outreach is not
    configured. First every conversation of the person, open and closed, is fenced (`erasing_at`)
    and every open one closes `deleted`, in one committed statement before any external call
    (PLT-V-001): `outreach send` claims no fenced conversation, so no new send starts (V2), and
    `outreach sync` never reopens, records into or routes mail to one, so a late reply cannot add a
    Gmail thread the erasure does not know. A closed row keeps its close_reason (the tally reads
    it). A `sending` claim younger than SEND_IN_FLIGHT may still reach Gmail: the erasure then raises
    SendInProgress and changes nothing else (the fence stays; run it again later). Then every
    conversation task loses `approved` and is deleted, including a task whose create answer was lost
    (a thread without `tb_task_key` is looked up by its marker), and every Gmail thread of the
    conversations goes to the trash: the threads on the thread and message rows, plus the thread of
    an older send in doubt (`sending`/`uncertain`, looked up by its Message-ID). As the last Gmail
    step, every Gmail thread from or to an address of the person's conversations and contacts that
    is not in the trash yet goes there too (a late reply, a journalist-started thread or mail sync
    never recorded). An item already gone counts as done. Any other failure raises with nothing
    else changed but the fence, so a rerun finishes. Then the outreach rows are anonymised (kind,
    dates and outcome stay for the tally). at (UTC) is for tests.
    """
    row = conn.execute("SELECT * FROM journalists WHERE id = ?", (journalist_id,)).fetchone()
    if row is None:
        raise KeyError(f"journalist {journalist_id} not found")
    name = row["full_name"]
    external = _outreach_external(conn, journalist_id, tb, gmail, at or datetime.now(UTC))
    emails = [r[0] for r in conn.execute(
        "SELECT value FROM contacts WHERE journalist_id = ? AND type = 'email'", (journalist_id,))]
    article_ids = [r[0] for r in conn.execute(
        "SELECT article_id FROM article_authors WHERE journalist_id = ?", (journalist_id,))]
    conn.execute("BEGIN")
    for article_id in article_ids:
        byline = conn.execute("SELECT byline_raw FROM articles WHERE id = ?", (article_id,)).fetchone()[0]
        conn.execute("UPDATE articles SET byline_raw = ?, anonymised = 1 WHERE id = ?",
                     (_redact(byline, name), article_id))
        for other_id, raw in conn.execute("SELECT journalist_id, byline_raw FROM article_authors "
                                          "WHERE article_id = ?", (article_id,)).fetchall():
            conn.execute("UPDATE article_authors SET byline_raw = ? WHERE article_id = ? AND journalist_id = ?",
                         (_redact(raw, name), article_id, other_id))
    conn.execute("UPDATE quoted_sources SET person_name = NULL, person_title = NULL WHERE person_name = ?", (name,))
    # Verification results hold the address too. Checks this person owned (a rejected address has
    # already left contacts) are suppressed with the rest and removed once no other journalist
    # owns them. A check without owners goes when it is one of this person's own addresses or the
    # address their outlet's pattern makes from the name.
    from .contacts import pattern_email
    owned = [r[0] for r in conn.execute("SELECT email FROM email_check_owners WHERE journalist_id = ?",
                                        (journalist_id,))]
    emails = list(dict.fromkeys([e.lower() for e in emails] + owned))
    conn.execute("DELETE FROM email_check_owners WHERE journalist_id = ?", (journalist_id,))
    pattern = conn.execute("SELECT email_pattern FROM outlets WHERE id = ?", (row["primary_outlet_id"],)).fetchone()
    candidates = set(emails) | ({pattern_email(pattern[0], name)} - {None} if pattern and pattern[0] else set())
    conn.executemany("DELETE FROM email_checks WHERE email = ? AND NOT EXISTS "
                     "(SELECT 1 FROM email_check_owners o WHERE o.email = email_checks.email)",
                     [(e,) for e in candidates])
    conn.execute("DELETE FROM contacts WHERE journalist_id = ?", (journalist_id,))
    conn.execute("DELETE FROM article_authors WHERE journalist_id = ?", (journalist_id,))
    thread_ids = [r[0] for r in conn.execute("SELECT id FROM outreach_threads WHERE journalist_id = ?",
                                             (journalist_id,))]
    marks = ",".join("?" * len(thread_ids))
    if thread_ids:
        # Anonymous outreach rows: no person, address, task or Gmail id; kind, batch, outlet,
        # dates and outcome stay for the tally. A send in doubt stays counted as uncertain.
        conn.execute(f"UPDATE outreach_messages SET rfc_message_id = NULL, gmail_message_id = NULL, "
                     f"gmail_thread_id = NULL, angle = NULL, "
                     f"state = CASE state WHEN 'sending' THEN 'uncertain' ELSE state END "
                     f"WHERE thread_id IN ({marks})", thread_ids)
        conn.execute(f"UPDATE outreach_threads SET journalist_id = NULL, recipient_email = NULL, tb_task_key = NULL, "
                     f"gmail_thread_id = NULL, marker = NULL, "
                     f"close_reason = CASE WHEN closed_at IS NULL THEN 'deleted' ELSE close_reason END, closed_at = COALESCE(closed_at, ?) WHERE id IN ({marks})",
                     [now(), *thread_ids])
    conn.execute("DELETE FROM journalists WHERE id = ?", (journalist_id,))
    if suppress:
        for email in emails:
            conn.execute("INSERT OR IGNORE INTO suppression_list (email, reason, added_at) VALUES (?, ?, ?)",
                         (email.lower(), f"deleted: {reason}", now()))
        conn.execute("INSERT OR IGNORE INTO suppressed_names (name_hash, reason, added_at) VALUES (?, ?, ?)",
                     (name_hash(name), reason, now()))
    conn.execute("COMMIT")
    return {"articles_anonymised": len(article_ids), "emails_suppressed": len(emails) if suppress else 0,
            "outreach_threads_anonymised": len(thread_ids), **external}


def _outreach_items(conn, journalist_id: int, tb, gmail):
    """(threads, messages, tasks, lost markers, Gmail threads, Message-IDs in doubt) of the person's
    conversations; raises when outreach is needed but not configured."""
    threads = conn.execute("SELECT id, tb_task_key, gmail_thread_id, marker, closed_at FROM outreach_threads "
                           "WHERE journalist_id = ?", (journalist_id,)).fetchall()
    ids = [t["id"] for t in threads]
    marks = ",".join("?" * len(ids))
    messages = conn.execute(f"SELECT gmail_thread_id, rfc_message_id, state, at FROM outreach_messages "
                            f"WHERE thread_id IN ({marks})", ids).fetchall() if ids else []
    tasks = list(dict.fromkeys(t["tb_task_key"] for t in threads if t["tb_task_key"]))
    # A thread without a task may have one whose create answer was lost: its marker finds it.
    lost = [t["marker"] for t in threads if not t["tb_task_key"] and t["marker"]]
    gmail_threads = list(dict.fromkeys([t["gmail_thread_id"] for t in threads if t["gmail_thread_id"]]
                                       + [m["gmail_thread_id"] for m in messages if m["gmail_thread_id"]]))
    # A send whose answer was lost may be in Gmail: its Message-ID finds its thread.
    in_doubt = [m["rfc_message_id"] for m in messages
                if m["state"] in ("sending", "uncertain") and m["rfc_message_id"] and not m["gmail_thread_id"]]
    if ((tasks or lost) and tb is None) or ((gmail_threads or in_doubt) and gmail is None):
        raise RuntimeError(f"journalist {journalist_id} has outreach conversations in Task Buddy or Gmail, but "
                           "outreach is not configured (OUTREACH_* and TASKBUDDY_* variables); nothing was changed. "
                           "Run the delete where outreach is configured (the production worker).")
    return threads, messages, tasks, lost, gmail_threads, in_doubt


def _outreach_external(conn, journalist_id: int, tb, gmail, at: datetime) -> dict:
    """Fence the person's conversations and close the open ones (committed), then cancel, delete
    and trash their outreach items in Task Buddy and Gmail (before the database transaction).
    Raises with nothing changed in press.db when outreach is needed but not configured; raises
    SendInProgress, or a service error other than "not found", with only the fence done."""
    from .apis import NotFound

    threads, *_ = _outreach_items(conn, journalist_id, tb, gmail)
    # A person with no conversation yet: a non-active status keeps `outreach plan` from opening one
    # while the erasure runs (first_message_block and the selection read only active people).
    conn.execute("UPDATE journalists SET status = 'erasing' WHERE id = ?", (journalist_id,))
    if threads:
        # V2, PLT-V-001: `outreach send` claims only an open, unfenced conversation (one INSERT …
        # WHERE EXISTS), so after this commit no new send starts; `outreach sync` leaves every
        # fenced row alone, closed ones included. One statement: autocommit makes it one commit.
        stamp = now()
        conn.execute("UPDATE outreach_threads SET erasing_at = COALESCE(erasing_at, ?), "
                     "close_reason = CASE WHEN closed_at IS NULL THEN 'deleted' ELSE close_reason END, "
                     "closed_at = COALESCE(closed_at, ?) WHERE journalist_id = ?", (stamp, stamp, journalist_id))
    # Every address the person's conversations and contacts used, read before the anonymisation.
    # An address another journalist also has (a shared desk address) is not swept: its threads
    # belong to other people too. Their own threads with this person are trashed above by id.
    addresses = list(dict.fromkeys(
        a.strip().lower() for (a,) in conn.execute(
            "SELECT recipient_email FROM outreach_threads WHERE journalist_id = ? "
            "UNION ALL SELECT value FROM contacts WHERE journalist_id = ? AND type = 'email'",
            (journalist_id, journalist_id)) if a and a.strip()))
    shared = {a.strip().lower() for (a,) in conn.execute(
        "SELECT value FROM contacts WHERE type = 'email' AND journalist_id IS NOT NULL AND journalist_id != ? "
        "UNION SELECT email FROM email_check_owners WHERE journalist_id != ? "
        "UNION SELECT recipient_email FROM outreach_threads WHERE journalist_id IS NOT NULL AND journalist_id != ?",
        (journalist_id, journalist_id, journalist_id)) if a}
    addresses = [a for a in addresses if a not in shared]
    # Read again: a claim taken just before the fence is seen now.
    threads, messages, tasks, lost, gmail_threads, in_doubt = _outreach_items(conn, journalist_id, tb, gmail)
    for m in messages:
        if m["state"] == "sending" and at - datetime.fromisoformat(m["at"]) < SEND_IN_FLIGHT:
            raise SendInProgress(
                f"journalist {journalist_id}: send in progress, run again in 15 minutes (an outreach send was "
                f"claimed at {m['at']} and may still reach Gmail). Their conversations are closed, so no new "
                "send starts; nothing else was changed.")
    for marker in lost:
        found = tb.find_by_marker(marker)
        if found and found["task"]["key"] not in tasks:
            tasks.append(found["task"]["key"])
    deleted = trashed = 0
    # `approved` off first, so a task a failed delete leaves behind holds no approval. (Sends are
    # already fenced above: the claim needs an open, unfenced conversation.)
    for key in tasks:
        try:
            tb.update_task(key, remove_labels=["approved"])
        except NotFound:
            pass
    for key in tasks:
        try:
            # Task Buddy keeps a deleted task's title in its event log: blank the name first
            # (copy review COPY-V-001). Its agent session records still hold copies; the privacy
            # page says so, and deleting them needs a Task Buddy op that does not exist yet.
            tb.update_task(key, title=ERASED_TITLE, body_md="")
            tb.delete_task(key)
            deleted += 1
        except NotFound:
            pass
    for rfc in in_doubt:
        found = gmail.find_by_rfc_message_id(rfc)
        if found and found.thread_id not in gmail_threads:
            gmail_threads.append(found.thread_id)
    for thread_id in gmail_threads:
        try:
            gmail.trash_thread(thread_id)
            trashed += 1
        except NotFound:
            pass
    if gmail is not None:
        trashed += _sweep_addresses(gmail, addresses)
    return {"outreach_tasks_deleted": deleted, "gmail_threads_trashed": trashed}


_SEARCHABLE = re.compile(r"[^\s\"(){}]+@[^\s\"(){}]+")


def _sweep_addresses(gmail, addresses: list[str]) -> int:
    """The last Gmail step of an erasure (PLT-V-001): every Gmail thread from or to one of the
    addresses that is not in the trash yet goes there (a reply that came after the snapshot above,
    a journalist-started thread, mail sync never recorded). The list follows every page and leaves
    out the trash, so a rerun finds only what is still left; a thread trashed above is listed again
    when a message came into it later (Gmail does not trash that message). Our own address is
    never searched."""
    from .apis import NotFound

    own = gmail.sender.strip().lower()
    trashed = 0
    for address in addresses:
        if address == own or not _SEARCHABLE.fullmatch(address):
            continue
        for thread_id in gmail.list_thread_ids(f"from:{address} OR to:{address}"):
            try:
                gmail.trash_thread(thread_id)
                trashed += 1
            except NotFound:
                pass
    return trashed


def _redact(byline: str | None, name: str) -> str | None:
    if not byline:
        return byline
    # Any run of whitespace between the name's words matches ("Liisa  Virtanen").
    pattern = r"\s+".join(re.escape(part) for part in name.split())
    return re.sub(pattern, "[poistettu]", byline, flags=re.I)

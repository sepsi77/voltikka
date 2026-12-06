"""VOL-58 U10: GDPR delete and manual merge of a journalist with outreach conversations."""

from datetime import UTC, datetime, timedelta

import pytest

from press_db import people
from press_db.apis import ApiError
from press_db.db import now
from press_db.mail import Gmail
from press_db.taskbuddy import TaskBuddy


def _journalist(conn, name="Maija Meikäläinen"):
    outlet = conn.execute("INSERT INTO outlets (key, name, type) VALUES (?, ?, 'regional')",
                          (name.lower().replace(" ", "-"), f"Outlet {name}")).lastrowid
    jid = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id, status) VALUES (?, ?, ?, "
                       "'active')", (name, name.lower(), outlet)).lastrowid
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', ?, 'verified', 'https://example.fi', ?)", (jid, f"j{jid}@example.fi", now()))
    return jid, outlet


def _thread(conn, jid, outlet, batch="review:2026-11", task=None, gmail_thread=None, closed=False, state="sent",
            at=None):
    """A conversation with one first message, claimed at `at` (default now; a `sending` claim older
    than 15 minutes is a send in doubt, a younger one a send in flight: V2)."""
    tid = conn.execute(
        "INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, tb_task_key, "
        "gmail_thread_id, opened_at, closed_at, close_reason) VALUES (?, ?, 'review', ?, ?, ?, ?, ?, ?, ?)",
        (jid, batch, f"j{jid}@example.fi", outlet, task, gmail_thread, now(), now() if closed else None,
         "no_reply" if closed else None)).lastrowid
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, angle, rfc_message_id, "
                 "gmail_message_id, state, at) VALUES (?, 'out', 'first', 1, 'kulma', ?, ?, ?, ?)",
                 (tid, f"<outreach.{tid}.1.x@voltikka.fi>", f"g{tid}", state, at or now()))
    return tid


def _ago(minutes):
    return (datetime.now(UTC) - timedelta(minutes=minutes)).strftime("%Y-%m-%dT%H:%M:%SZ")


def _task(fake_taskbuddy, approved=True):
    key = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "Outreach: x", "body_md": "x",
                                              "labels": ["outreach"]}, "press-outreach")["task"]["key"]
    if approved:
        fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["approved"]}, "seppo-puusa")
    return key


def _gmail_thread(fake_gmail):
    return fake_gmail.messages[fake_gmail.new_message("j@example.fi", "Hei", "Viesti")]["threadId"]


def _leftovers(conn):
    return sorted((r["kind"], r["value"]) for r in conn.execute("SELECT kind, value FROM erasure_leftovers"))


def _cleanup(conn, outreach_settings):
    return people.erasure_cleanup(conn, TaskBuddy(outreach_settings), Gmail(outreach_settings))


def _cli(settings, *args):
    from press_db import cli
    return cli.main(["--settings", str(settings.path), *args])


def test_delete_without_outreach_configuration_erases_press_db_and_keeps_the_cleanup(conn, settings, capsys):
    """D21: press.db is erased in one transaction with no outreach client; the Task Buddy and Gmail
    work stays in erasure_leftovers and `delete-journalist` exits 1 while it is left."""
    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet, task="VOL-1", gmail_thread="g-thread")
    assert _cli(settings, "delete-journalist", str(jid), "--reason", "pyyntö") == 1
    out = capsys.readouterr().out
    assert "outreach is not configured" in out and "Run `press-db erasure-cleanup` again" in out
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert conn.execute("SELECT journalist_id, tb_task_key, gmail_thread_id FROM outreach_threads").fetchone()[:] == \
        (None, None, None)
    assert conn.execute("SELECT 1 FROM suppression_list WHERE email = ?", (f"j{jid}@example.fi",)).fetchone()
    # A `sent` first message needs no Message-ID lookup: its thread id is enough.
    assert _leftovers(conn) == [("address", f"j{jid}@example.fi"), ("gmail_thread", "g-thread"), ("task", "VOL-1")]
    assert _cli(settings, "erasure-cleanup") == 1 and len(_leftovers(conn)) == 3


def test_delete_then_cleanup_deletes_tasks_and_trashes_threads(conn, outreach_settings, fake_taskbuddy, fake_gmail):
    jid, outlet = _journalist(conn)
    open_key, closed_key = _task(fake_taskbuddy), _task(fake_taskbuddy, approved=False)
    g1, g2 = _gmail_thread(fake_gmail), _gmail_thread(fake_gmail)
    t_open = _thread(conn, jid, outlet, task=open_key, gmail_thread=g1, state="sending")
    t_closed = _thread(conn, jid, outlet, batch="pitch:2026-W40", task=closed_key, gmail_thread=g2, closed=True)
    fake_taskbuddy.act("tasks.delete", {"task": closed_key}, "seppo-puusa")   # already gone: counts as done

    # The `sending` claim makes the erasure refuse (round 3); forced, it becomes `uncertain`.
    result = people.delete(conn, jid, "pyyntö", force=True)
    # Two tasks, two Gmail threads, one address; no marker (both rows have their task key).
    assert result["outreach_threads_anonymised"] == 2 and result["cleanup_items"] == 5
    assert fake_taskbuddy.calls == [] and fake_gmail.count("trash") == 0   # nothing external in the transaction
    rows = {r["id"]: r for r in conn.execute("SELECT * FROM outreach_threads")}
    for tid in (t_open, t_closed):
        r = rows[tid]
        assert (r["journalist_id"], r["recipient_email"], r["tb_task_key"], r["gmail_thread_id"]) == (None,) * 4
        assert r["outlet_id"] == outlet and r["closed_at"]
    assert rows[t_open]["close_reason"] == "deleted" and rows[t_closed]["close_reason"] == "no_reply"
    assert rows[t_closed]["batch_key"] == "pitch:2026-W40"
    msgs = {r["thread_id"]: r for r in conn.execute("SELECT * FROM outreach_messages")}
    assert msgs[t_open]["state"] == "uncertain" and msgs[t_closed]["state"] == "sent"
    assert all((m["rfc_message_id"], m["gmail_message_id"], m["angle"]) == (None, None, None) for m in msgs.values())
    assert all((m["direction"], m["kind"], m["draft_slot"]) == ("out", "first", 1) for m in msgs.values())

    done = _cleanup(conn, outreach_settings)
    assert (done["left"], done["tasks_deleted"], done["threads_trashed"]) == (0, 1, 2)
    calls = [c for c in fake_taskbuddy.calls if c.startswith("tasks.")]
    assert calls.index("tasks.update") < calls.index("tasks.delete")   # the title goes before the task
    assert not fake_taskbuddy.tasks
    assert fake_taskbuddy.deleted_titles[1:] == [people.ERASED_TITLE]   # [0]: the task deleted by hand above
    assert all("TRASH" in m["labelIds"] for m in fake_gmail.messages.values())
    assert _leftovers(conn) == []


def test_a_service_failure_keeps_its_leftovers_and_erasure_cleanup_finishes(conn, outreach_settings,
                                                                            fake_taskbuddy, fake_gmail, capsys):
    jid, outlet = _journalist(conn)
    key, g1 = _task(fake_taskbuddy), _gmail_thread(fake_gmail)
    _thread(conn, jid, outlet, task=key, gmail_thread=g1)
    fake_gmail.fail_next("trash", 1, 403)
    fake_taskbuddy.fail_next("tasks.delete", 1, 403)
    assert _cli(outreach_settings, "delete-journalist", str(jid), "--reason", "pyyntö") == 1
    out = capsys.readouterr().out
    assert "task: Task Buddy tasks.delete: HTTP 403" in out and "gmail_thread: Gmail trash: HTTP 403" in out
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()   # press.db is done
    assert _leftovers(conn) == [("gmail_thread", g1), ("task", key)]
    # The title went, the body stayed: its marker would still find the task.
    assert fake_taskbuddy.task(key)["title"] == people.ERASED_TITLE and fake_taskbuddy.task(key)["body_md"] == "x"

    assert _cli(outreach_settings, "erasure-cleanup") == 0
    assert key not in fake_taskbuddy.tasks and all("TRASH" in m["labelIds"] for m in fake_gmail.messages.values())
    assert _leftovers(conn) == []


def test_an_erased_person_gets_no_new_first_message(conn, settings):
    from press_db import outreach

    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet, closed=True)
    conn.execute("UPDATE outreach_messages SET at = '2025-01-01T00:00:00Z'")   # no gap rule in the way
    today = outreach.helsinki_today()
    assert outreach.first_message_block(conn, settings, jid, f"j{jid}@example.fi", "pitch", today) is None
    people.delete(conn, jid, "pyyntö")
    assert outreach.first_message_block(conn, settings, jid, f"j{jid}@example.fi", "pitch", today) is not None


def test_merge_moves_conversations_and_keeps_both_rows_of_a_shared_batch(conn):
    keep, outlet = _journalist(conn)
    drop, outlet2 = _journalist(conn, "Maija Meikäläinen 2")
    kept = _thread(conn, keep, outlet, batch="review:2026-11")
    clash = _thread(conn, drop, outlet2, batch="review:2026-11")
    moved = _thread(conn, drop, outlet2, batch="pitch:2026-W49")
    people.merge(conn, keep, drop)
    rows = {r["id"]: (r["journalist_id"], r["batch_key"]) for r in conn.execute("SELECT * FROM outreach_threads")}
    assert rows == {kept: (keep, "review:2026-11"), clash: (keep, f"review:2026-11#merged-t{clash}"),
                    moved: (keep, "pitch:2026-W49")}


def test_a_chained_merge_with_a_reused_journalist_id_keeps_every_conversation(conn):
    """V9: SQLite gives a merged-away journalist's id to the next new journalist. The collision
    suffix is the moved conversation's own id, so a second merge in the same batch never repeats
    the batch key of the first."""
    keep, outlet = _journalist(conn, "Pysyvä Henkilö")
    first, outlet2 = _journalist(conn, "Ensimmäinen Kaksoiskappale")
    kept = _thread(conn, keep, outlet)
    moved1 = _thread(conn, first, outlet2)
    people.merge(conn, keep, first)
    second, outlet3 = _journalist(conn, "Toinen Kaksoiskappale")
    assert second == first                                    # the id was given out again
    moved2 = _thread(conn, second, outlet3)
    people.merge(conn, keep, second)
    rows = {r["id"]: (r["journalist_id"], r["batch_key"]) for r in conn.execute("SELECT * FROM outreach_threads")}
    assert rows == {kept: (keep, "review:2026-11"), moved1: (keep, f"review:2026-11#merged-t{moved1}"),
                    moved2: (keep, f"review:2026-11#merged-t{moved2}")}


# -- pipeline clean-up keeps journalists with a conversation (review M1) ---------------------------
@pytest.mark.parametrize("name, status", [("Maija Meikäläinen", "orphan"), ("SÄHKÖN HINTA", "invalid_name")])
def test_reclassify_never_frees_the_id_of_a_journalist_with_a_conversation(conn, settings, name, status):
    from press_db import outreach, pipeline, scoring
    from press_db.ledger import Ledger

    plain, _ = _journalist(conn, "Ville Virtanen")          # no article, no outreach: still removed
    jid, outlet = _journalist(conn, name)                    # the highest id; no article left
    if status == "invalid_name":
        aid = conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, "
                           "discovered_via, status, is_relevant) VALUES ('electricity_prices', 'https://example.fi/a', "
                           "?, 'Juttu', ?, ?, 'rss', 'enriched', 1)", (outlet, now(), now())).lastrowid
        conn.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (?, ?)", (aid, jid))
    tid = _thread(conn, jid, outlet)

    result = pipeline.reclassify(conn, settings)
    assert result["journalists_removed"] == 1
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (plain,)).fetchone()
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == status
    assert not conn.execute("SELECT 1 FROM article_authors WHERE journalist_id = ?", (jid,)).fetchone()
    pipeline.reclassify(conn, settings)                      # idempotent
    scoring.run(conn, settings, Ledger(conn, "freshness", None))
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == status

    new, _ = _journalist(conn, "Uusi Toimittaja")
    assert new != jid
    assert conn.execute("SELECT journalist_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] == jid
    assert not conn.execute("SELECT 1 FROM outreach_threads WHERE journalist_id = ?", (new,)).fetchone()
    assert outreach.first_message_block(conn, settings, jid, f"j{jid}@example.fi", "pitch",
                                        outreach.helsinki_today()) == f"journalist {status}"


def test_an_orphan_with_new_stories_is_a_journalist_again(conn, settings):
    from press_db import pipeline, scoring
    from press_db.ledger import Ledger

    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet)
    pipeline.reclassify(conn, settings)
    aid = conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, "
                       "discovered_via, status, is_relevant) VALUES ('electricity_prices', 'https://example.fi/b', ?, "
                       "'Uusi juttu', ?, ?, 'rss', 'enriched', 1)", (outlet, now(), now())).lastrowid
    conn.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (?, ?)", (aid, jid))
    scoring.run(conn, settings, Ledger(conn, "freshness", None))
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == "active"


# -- erasure clean-up finds every task and Gmail thread (review M2, VOL-58 D21) ---------------------
@pytest.mark.parametrize("delete_fails", [False, True])
def test_cleanup_deletes_a_task_whose_create_answer_was_lost(conn, outreach_settings, fake_taskbuddy, fake_gmail,
                                                             delete_fails):
    """The marker finds a task press.db never heard of. When its delete fails, the renamed task
    keeps its body, so the rerun finds it by the marker again."""
    from press_db.taskbuddy import marker_line

    jid, outlet = _journalist(conn)
    marker = f"outreach:pitch:2026-W49:{jid}"
    tid = conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, "
                       "opened_at, marker) VALUES (?, 'pitch:2026-W49', 'pitch', ?, ?, ?, ?)",
                       (jid, f"j{jid}@example.fi", outlet, now(), marker)).lastrowid
    lost = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "x", "labels": ["outreach"],
                                               "body_md": marker_line(marker)}, "worker")["task"]["key"]
    people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT marker, journalist_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[:] == \
        (None, None)
    assert ("marker", marker) in _leftovers(conn)
    if delete_fails:
        fake_taskbuddy.fail_next("tasks.delete", 1, 403)
        assert _cleanup(conn, outreach_settings)["left"] == 1
        assert fake_taskbuddy.task(lost)["body_md"] == marker_line(marker)
    result = _cleanup(conn, outreach_settings)
    assert result["left"] == 0 and result["tasks_deleted"] == 1 and lost not in fake_taskbuddy.tasks
    assert "searched marker" not in people.cleanup_summary(result)        # found: nothing for the operator


def test_the_address_sweep_leaves_a_shared_desk_address_alone(conn, outreach_settings, fake_taskbuddy, fake_gmail):
    """A desk address another journalist also has is suppressed but not swept: its threads belong
    to other people. The person's own address is swept."""
    jid, outlet = _journalist(conn)
    other, _ = _journalist(conn, "Ville Muu")
    for person in (jid, other):
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (?, 'email', 'toimitus@example.fi', 'found_on_page', 'https://example.fi', ?)",
                     (person, now()))
    _thread(conn, jid, outlet, task=_task(fake_taskbuddy), gmail_thread=_gmail_thread(fake_gmail))
    desk = fake_gmail.new_message("toimitus@example.fi", "Lehdistötiedote", "Ville Muun asia")
    own = fake_gmail.new_message(f"j{jid}@example.fi", "Hei", "Myöhäinen viesti")

    people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT 1 FROM suppression_list WHERE email = 'toimitus@example.fi'").fetchone()
    assert ("address", "toimitus@example.fi") not in _leftovers(conn)
    _cleanup(conn, outreach_settings)
    assert "TRASH" not in fake_gmail.messages[desk]["labelIds"]
    assert "TRASH" in fake_gmail.messages[own]["labelIds"]


def test_the_address_sweep_covers_rejected_addresses_spam_and_every_page(conn, outreach_settings, fake_taskbuddy,
                                                                        fake_gmail):
    """An address the person had only in email_check_owners (a rejected one) is swept too; the
    sweep reaches spam and every result page; the address row goes only when a sweep finds nothing,
    so the first run keeps it and the rerun drops it."""
    jid, _ = _journalist(conn)
    rejected = f"vanha{jid}@example.fi"
    conn.execute("INSERT INTO email_checks (email, result, provider, checked_at) VALUES (?, 'invalid', 'test', ?)",
                 (rejected, now()))
    conn.execute("INSERT INTO email_check_owners (email, journalist_id) VALUES (?, ?)", (rejected, jid))
    spam = fake_gmail.deliver(fake_gmail._new(rejected, "outreach@voltikka.fi", "Hei", "Roskapostissa"),
                              labels=("SPAM",))
    trashed = fake_gmail.new_message(f"j{jid}@example.fi", "Vanha", "Jo roskakorissa")
    fake_gmail.messages[trashed]["labelIds"] = ["TRASH"]
    inbox = [fake_gmail.new_message(f"j{jid}@example.fi", f"Viesti {i}", "x") for i in range(3)]
    fake_gmail.page_size = 1

    people.delete(conn, jid, "pyyntö")
    assert ("address", rejected) in _leftovers(conn)
    first = _cleanup(conn, outreach_settings)
    # The fake hides spam unless includeSpamTrash is set (D22), and -in:trash keeps the trash out.
    assert first["threads_trashed"] == 4 and first["left"] == 2
    assert all("TRASH" in fake_gmail.messages[m]["labelIds"] for m in [spam, *inbox])
    assert _cleanup(conn, outreach_settings)["left"] == 0 and _leftovers(conn) == []


# -- erasure refuses while an outreach run is `running` (VOL-58 D22) ------------------------------------
@pytest.mark.parametrize("job", ["outreach_send", "outreach_sync", "outreach_plan_pitches", "outreach_tally"])
def test_delete_refuses_while_an_outreach_run_is_running_and_force_proceeds(conn, settings, capsys, job):
    from press_db.ledger import Ledger

    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet, task="VOL-1", gmail_thread="g-thread")
    Ledger(conn, job, None)                                   # a run in flight (or one that crashed)
    Ledger(conn, "discover", None)                            # not an outreach run: no effect
    with pytest.raises(people.OutreachRunning, match=job):
        people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert not conn.in_transaction and _leftovers(conn) == []
    assert not conn.execute("SELECT 1 FROM suppression_list").fetchone()

    assert _cli(settings, "delete-journalist", str(jid), "--reason", "pyyntö") == 2
    out = capsys.readouterr().out
    assert "refused, nothing changed" in out and job in out and "--force" in out
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()

    _cli(settings, "delete-journalist", str(jid), "--reason", "pyyntö", "--force")
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()


def test_a_finished_outreach_run_does_not_block_the_erasure(conn):
    from press_db.ledger import Ledger

    jid, outlet = _journalist(conn)
    for status in ("ok", "failed", "budget_stopped"):
        Ledger(conn, "outreach_send", None).finish(status)
    people.delete(conn, jid, "pyyntö")
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()


def test_a_run_row_waits_while_the_erasure_holds_the_write_lock(conn, settings, monkeypatch):
    """D22: the refusal check and the erasure are one BEGIN IMMEDIATE transaction, and an outreach
    run inserts its `running` row with one autocommit statement that needs the same write lock. A
    second connection cannot insert its run row while the erasure holds the lock, so no run starts
    between the check and the commit; after the commit it can (and the run then sees the erasure)."""
    import sqlite3

    from press_db.ledger import Ledger

    jid, outlet = _journalist(conn)
    other = sqlite3.connect(str(settings.database), isolation_level=None, timeout=0.2)
    erase = people._erase
    blocked = []

    def erase_with_a_run_starting(*args, **kwargs):
        result = erase(*args, **kwargs)                       # after the check, before the commit
        with pytest.raises(sqlite3.OperationalError, match="locked"):
            Ledger(other, "outreach_send", None)
        blocked.append(True)
        return result

    monkeypatch.setattr(people, "_erase", erase_with_a_run_starting)
    people.delete(conn, jid, "pyyntö")
    assert blocked
    assert not conn.execute("SELECT 1 FROM runs WHERE job = 'outreach_send'").fetchone()
    Ledger(other, "outreach_send", None)                      # after the commit the run starts
    assert conn.execute("SELECT status FROM runs WHERE job = 'outreach_send'").fetchone()[0] == "running"
    other.close()


def test_delete_without_suppression_records_no_address_sweep(conn, outreach_settings, fake_taskbuddy, fake_gmail):
    """CodeRabbit (007_outreach.sql:85): `--no-suppress` (data clean-up) neither suppresses nor sweeps
    the address; the conversation's own task and Gmail thread still go."""
    jid, outlet = _journalist(conn)
    key, g1 = _task(fake_taskbuddy), _gmail_thread(fake_gmail)
    _thread(conn, jid, outlet, task=key, gmail_thread=g1)
    unrelated = fake_gmail.new_message(f"j{jid}@example.fi", "Toinen asia", "Ei tämän keskustelun posti")
    people.delete(conn, jid, "väärin jäsennetty nimi", suppress=False)
    assert _leftovers(conn) == [("gmail_thread", g1), ("task", key)]
    assert not conn.execute("SELECT 1 FROM suppression_list").fetchone()
    assert _cleanup(conn, outreach_settings)["left"] == 0
    assert "TRASH" not in fake_gmail.messages[unrelated]["labelIds"]


def test_a_marker_is_recorded_only_for_a_conversation_without_a_task_key(conn):
    """D22: a stored task key is enough; the marker leftover is for a task whose key was never stored."""
    jid, outlet = _journalist(conn)
    with_key = _thread(conn, jid, outlet, task="VOL-7")
    taskless = _thread(conn, jid, outlet, batch="pitch:2026-W49")
    conn.execute("UPDATE outreach_threads SET marker = 'outreach:x:' || id WHERE id IN (?, ?)", (with_key, taskless))
    people.delete(conn, jid, "pyyntö")
    assert [v for k, v in _leftovers(conn) if k in ("task", "marker")] == [f"outreach:x:{taskless}", "VOL-7"]


def test_cleanup_deletes_only_the_leftover_it_worked(conn, outreach_settings, fake_taskbuddy, fake_gmail,
                                                     monkeypatch):
    """CodeRabbit (people.py:267): while one clean-up works a row, another removes it and a new
    erasure's row gets the same id (SQLite reuses the highest id). The first clean-up's delete
    matches id, kind and value, so the new row stays."""
    jid, outlet = _journalist(conn)
    key = _task(fake_taskbuddy)
    _thread(conn, jid, outlet, task=key)
    people.delete(conn, jid, "pyyntö", suppress=False)
    [row] = conn.execute("SELECT * FROM erasure_leftovers").fetchall()
    clean = people._clean_one

    def clean_then_replaced(kind, value, *args):
        done = clean(kind, value, *args)
        conn.execute("DELETE FROM erasure_leftovers WHERE id = ?", (row["id"],))
        conn.execute("INSERT INTO erasure_leftovers (id, kind, value, created_at) VALUES (?, 'address', "
                     "'uusi@example.fi', ?)", (row["id"], now()))
        return done

    monkeypatch.setattr(people, "_clean_one", clean_then_replaced)
    _cleanup(conn, outreach_settings)
    assert _leftovers(conn) == [("address", "uusi@example.fi")]


def test_a_run_that_starts_just_before_the_erasure_takes_the_lock_makes_it_refuse(conn, settings):
    """D22: the check reads `runs` inside the BEGIN IMMEDIATE transaction, so a run row committed
    right before the erasure took the lock is seen (a check before the lock would miss it)."""
    import sqlite3

    from press_db.ledger import Ledger

    jid, outlet = _journalist(conn)
    other = sqlite3.connect(str(settings.database), isolation_level=None, timeout=5)

    class Conn:
        def __getattr__(self, name):
            return getattr(conn, name)

        def execute(self, sql, *args):
            if sql == "BEGIN IMMEDIATE":
                Ledger(other, "outreach_sync", None)          # the tick starts at that moment
            return conn.execute(sql, *args)

    with pytest.raises(people.OutreachRunning, match="outreach_sync"):
        people.delete(Conn(), jid, "pyyntö")
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    other.close()


@pytest.mark.parametrize("state", ["sending", "uncertain"])
def test_delete_refuses_while_the_person_has_an_unconfirmed_send_and_force_proceeds(conn, settings, capsys, state):
    """CodeRabbit (people.py:178): a send Gmail may hold that press.db never confirmed (the run that
    claimed it finished `failed`, so no run is `running`) has no Gmail thread id, and the erasure
    clears its Message-ID: nothing could find it again. delete-journalist refuses in the same
    transaction, exit 2, until the operator has checked Gmail Sent and adds --force. A confirmed
    send does not block, and no Message-ID leftover is recorded either way."""
    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet, task="VOL-1", state=state, at=_ago(60))
    other, other_outlet = _journalist(conn, "Ville Muu")
    _thread(conn, other, other_outlet, batch="review:2026-12", state=state, at=_ago(60))   # someone else's
    with pytest.raises(people.OutreachRunning, match="unconfirmed send"):
        people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert not conn.in_transaction and _leftovers(conn) == []
    assert not conn.execute("SELECT 1 FROM suppression_list").fetchone()

    assert _cli(settings, "delete-journalist", str(jid), "--reason", "pyyntö") == 2
    out = capsys.readouterr().out
    assert "refused, nothing changed" in out and "unconfirmed send" in out and "Gmail Sent" in out
    assert f"<outreach.{conn.execute('SELECT MIN(id) FROM outreach_threads').fetchone()[0]}.1.x@voltikka.fi>" in out

    from press_db.ledger import Ledger
    run = Ledger(conn, "outreach_send", None)                            # a crashed run as well: both named
    with pytest.raises(people.OutreachRunning, match="outreach_send .*; unconfirmed send"):
        people.delete(conn, jid, "pyyntö")
    run.finish("failed")

    _cli(settings, "delete-journalist", str(jid), "--reason", "pyyntö", "--force")
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert {kind for kind, _ in _leftovers(conn)} <= {"task", "marker", "gmail_thread", "address"}
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (other,)).fetchone()


def test_a_confirmed_send_does_not_block_the_erasure(conn):
    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet, state="sent")
    people.delete(conn, jid, "pyyntö")
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()


@pytest.mark.parametrize("state", ["sending", "uncertain"])
def test_an_unconfirmed_send_to_a_shared_desk_address_refuses_and_force_does_not_sweep_it(
        conn, outreach_settings, fake_taskbuddy, fake_gmail, state):
    """CodeRabbit round 4 (people.py, D24): the person's unconfirmed send went to a desk address
    another journalist also has. The erasure refuses without --force; forced, it suppresses the desk
    address but records no address sweep for it (its mail belongs to the other journalist too), so
    the operator trashes the send in Gmail Sent by hand, as the D24 limit says."""
    desk = "toimitus@example.fi"
    jid, outlet = _journalist(conn)
    other, _ = _journalist(conn, "Ville Muu")
    for person in (jid, other):
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (?, 'email', ?, 'found_on_page', 'https://example.fi', ?)", (person, desk, now()))
    tid = _thread(conn, jid, outlet, task=_task(fake_taskbuddy), state=state, at=_ago(60))
    conn.execute("UPDATE outreach_threads SET recipient_email = ? WHERE id = ?", (desk, tid))
    with pytest.raises(people.OutreachRunning, match=f"unconfirmed send: {state} <outreach.{tid}.1.x@voltikka.fi>"):
        people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone() and _leftovers(conn) == []

    people.delete(conn, jid, "pyyntö", force=True)
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert ("address", desk) not in _leftovers(conn) and ("address", f"j{jid}@example.fi") in _leftovers(conn)
    assert conn.execute("SELECT reason FROM suppression_list WHERE email = ?", (desk,)).fetchone()[0] == \
        "deleted: pyyntö"
    msg = conn.execute("SELECT state, rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()
    assert tuple(msg) == ("uncertain", None)
    assert conn.execute("SELECT 1 FROM contacts WHERE journalist_id = ? AND value = ?", (other, desk)).fetchone()


def test_a_marker_search_is_printed_because_the_clean_up_does_not_search_it_again(conn, outreach_settings,
                                                                                 fake_taskbuddy, fake_gmail):
    """Manager's round 4 item 8: Task Buddy can finish a create after the client timed out. The
    first clean-up's marker search finds nothing and drops the leftover, so a later run never
    searches again. The summary prints the marker, and the operator searches Task Buddy for it after
    the next tick, renames a task found there to ERASED_TITLE and deletes it (D25: no new machinery)."""
    from press_db.taskbuddy import marker_line

    jid, outlet = _journalist(conn)
    marker = f"outreach:pitch:2026-W49:{jid}"
    conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, "
                 "opened_at, marker) VALUES (?, 'pitch:2026-W49', 'pitch', ?, ?, ?, ?)",
                 (jid, f"j{jid}@example.fi", outlet, now(), marker))
    people.delete(conn, jid, "pyyntö")
    result = _cleanup(conn, outreach_settings)
    assert result["tasks_deleted"] == 0 and ("marker", marker) not in _leftovers(conn)
    summary = people.cleanup_summary(result)
    assert f"searched marker {marker} once (search Task Buddy for it after the next outreach tick" in summary
    # Round 6 (CodeRabbit people.py:362): the title names the journalist and Task Buddy keeps a deleted
    # task's title, so the operator renames the task first, as the automatic path does.
    assert f"rename a task found there to '{people.ERASED_TITLE}', then delete it" in summary
    late = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "x", "labels": ["outreach"],
                                               "body_md": marker_line(marker)}, "worker")["task"]["key"]
    assert "markers" not in _cleanup(conn, outreach_settings) and late in fake_taskbuddy.tasks   # the known limit
    assert TaskBuddy(outreach_settings).find_by_marker(marker)["task"]["key"] == late          # the operator's search

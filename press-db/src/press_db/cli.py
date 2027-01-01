"""press-db command line. Every job can be re-run safely: inserts are keyed and idempotent."""

from __future__ import annotations

import argparse
import sqlite3
import sys

from . import (contacts, discover, export, match, news, outreach, outreach_mail, outreach_sync, outreach_tally,
               people, pipeline, report, scoring)
from .apis import LLM
from .config import load_settings
from .db import connect, now
from .ledger import BudgetExceeded, Ledger
from .mail import Gmail
from .net import Net
from .outlets import Outlets, sync
from .taskbuddy import TaskBuddy


def _job(conn, settings, name: str, fn) -> str:
    ledger = Ledger(conn, name, settings.get(f"budgets.{name}"))
    status = "ok"
    try:
        fn(ledger)
        failed = ledger.all_failed()
        if failed:
            # One bad item never stops a job, but a job whose every call or item failed is a failure.
            status = "failed"
            ledger.error("nothing succeeded: " + ", ".join(failed))
            if failed == ["google_broad_search"] and not ledger.incomplete:
                ledger.count(discover.PRICE_NEWS_COMPLETE)
        if ledger.incomplete:
            status = "failed"   # the job has named the reason itself
    except BudgetExceeded as exc:
        if conn.in_transaction:
            conn.execute("ROLLBACK")
        status = "budget_stopped"
        ledger.error(str(exc))
    except Exception as exc:
        if conn.in_transaction:
            conn.execute("ROLLBACK")   # otherwise the run record below would be rolled back too
        status = "failed"
        ledger.error(f"{type(exc).__name__}: {exc}")
        ledger.finish(status)
        raise
    ledger.finish(status)
    print(f"{name}: {status} ${ledger.spent_run:.4f} {ledger.counts}")
    return status


def job_discover(conn, settings) -> str:
    def run(ledger):
        outlets = Outlets(conn)
        net = Net(settings, ledger)
        discover.google_news(conn, settings, ledger, discover.daily_window(settings),
                             int(settings.get("google_news.daily_depth", 30)))
        discover.outlet_feeds(conn, settings, ledger, net, outlets)
        discover.screen_pending(conn, settings, ledger, LLM(settings, ledger))
        discover.promote(conn, settings, ledger, net, outlets)
    return _job(conn, settings, "discover", run)


def job_backfill(conn, settings, months: int, google: bool = True, archives: bool = True) -> str:
    def run(ledger):
        outlets = Outlets(conn)
        net = Net(settings, ledger)
        if google:
            discover.google_news(conn, settings, ledger, discover.month_windows(months),
                                 int(settings.get("google_news.backfill_depth", 100)),
                                 site_queries=bool(settings.get("google_news.site_queries", True)), outlets=outlets)
        if archives:
            discover.archives(conn, settings, ledger, net, outlets, months)
        discover.screen_pending(conn, settings, ledger, LLM(settings, ledger))
        discover.promote(conn, settings, ledger, net, outlets)
    return _job(conn, settings, "backfill", run)


def job_enrich(conn, settings, limit=None, retry_no_author=False) -> str:
    return _job(conn, settings, "fetch_and_enrich",
                lambda ledger: pipeline.fetch_and_enrich(conn, settings, ledger, limit, retry_no_author))


def job_match(conn, settings) -> str:
    return _job(conn, settings, "match", lambda ledger: match.run(conn, settings, ledger))


def job_contacts(conn, settings) -> str:
    return _job(conn, settings, "contacts", lambda ledger: contacts.run(conn, settings, ledger))


def job_freshness(conn, settings) -> str:
    return _job(conn, settings, "freshness", lambda ledger: scoring.run(conn, settings, ledger))


OUTREACH_PLAN_JOBS = {"review": "outreach_plan_reviews", "pitch": "outreach_plan_pitches"}


def job_outreach_plan(conn, settings, kind: str) -> str:
    """kind review (last month's market review notice) or pitch (this ISO week's pitches)."""
    def run(ledger):
        outreach.plan(conn, settings, ledger, TaskBuddy(settings), kind, outreach.helsinki_today())
    return _job(conn, settings, OUTREACH_PLAN_JOBS[kind], run)


def job_outreach_send(conn, settings) -> str:
    """Send the approved drafts (recovering lost sends first); see outreach_mail."""
    return _job(conn, settings, "outreach_send",
                lambda ledger: outreach_mail.send(conn, settings, ledger, TaskBuddy(settings), Gmail(settings)))


def job_outreach_sync(conn, settings) -> str:
    """Read the outreach mailbox (replies, opt-outs, bounces, Seppo's Gmail answers) and apply the
    follow-up and closing rules; see outreach_sync. Runs before `outreach send`."""
    return _job(conn, settings, outreach_sync.JOB,
                lambda ledger: outreach_sync.sync(conn, settings, ledger, TaskBuddy(settings), Gmail(settings)))


def erasure_cleanup(conn, settings) -> int:
    """The Task Buddy and Gmail clean-up erasures left (VOL-58 D21, people.erasure_cleanup); exit 1
    while anything is left. Without outreach configured nothing external is done."""
    configured = not outreach.missing_config(settings)
    if not configured:
        print("outreach is not configured: the Task Buddy and Gmail clean-up was not done")
    result = people.erasure_cleanup(conn, TaskBuddy(settings) if configured else None,
                                    Gmail(settings) if configured else None)
    print(people.cleanup_summary(result))
    return 1 if result["left"] else 0


def job_outreach_mail(conn, settings) -> list[str]:
    """`outreach sync`, then `outreach send` in the same process (VOL-58 review M10): the send runs
    only after a sync that ended ok, because sync takes `approved` off a task a reply arrived for.
    A sync that fails or raises sends nothing. The statuses of the jobs that ran."""
    statuses = [job_outreach_sync(conn, settings)]
    if statuses[0] != "ok":
        print(f"outreach mail: sync ended {statuses[0]}; nothing is sent")
        return statuses
    return statuses + [job_outreach_send(conn, settings)]


def job_outreach_tally(conn, settings) -> str:
    """Post last month's (and any missed month's) outreach tally comment; see outreach_tally."""
    return _job(conn, settings, outreach_tally.JOB,
                lambda ledger: outreach_tally.tally(conn, settings, ledger, TaskBuddy(settings),
                                                    outreach.helsinki_today()))


def main(argv=None) -> int:
    p = argparse.ArgumentParser(prog="press-db", description=__doc__)
    p.add_argument("--settings", help="settings.yaml path (default config/settings.yaml or $PRESS_DB_SETTINGS)")
    sub = p.add_subparsers(dest="cmd", required=True)
    sub.add_parser("init", help="create or migrate the database and sync outlets.yaml")
    sub.add_parser("discover", help="daily: Google News, RSS and news sitemaps, screening")
    b = sub.add_parser("backfill", help="Google News month windows, per-outlet site queries and archive sitemaps")
    b.add_argument("--months", type=int)
    b.add_argument("--no-google", action="store_true")
    b.add_argument("--no-archives", action="store_true")
    e = sub.add_parser("enrich", help="daily, after discover: fetch_and_enrich (fetch, extract and LLM-enrich)")
    e.add_argument("--limit", type=int, help="at most this many articles (the monthly tally does not count such a run)")
    e.add_argument("--retry-no-author", action="store_true",
                   help="re-read relevant fetched articles that have no byline (after a selector fix)")
    sub.add_parser("match", help="weekly, before freshness; local: link waiting bylines to journalists, group "
                                "syndicated copies")
    sub.add_parser("reclassify", help="apply content_types to stored articles (after editing them)")
    sub.add_parser("contacts", help="weekly, after freshness: contact enrichment")
    sub.add_parser("freshness", help="weekly, after match: primary outlet, inactive status, topic scores")
    r = sub.add_parser("run-all", help="discover → enrich → match → freshness → contacts (add --backfill on a first run)")
    r.add_argument("--backfill", action="store_true")
    r.add_argument("--limit", type=int)
    n = sub.add_parser("news", help="read-only: archive articles enriched in [since, until) as JSON Lines on stdout")
    n.add_argument("--since", required=True, type=news.bound, metavar="UTC", help="YYYY-MM-DDTHH:MM:SSZ, included")
    n.add_argument("--until", required=True, type=news.bound, metavar="UTC", help="YYYY-MM-DDTHH:MM:SSZ, not included")
    x = sub.add_parser("export", help="CSV of journalists (suppression list applied)")
    x.add_argument("--out", required=True)
    x.add_argument("--min-articles", type=int, default=3)
    x.add_argument("--window-days", type=int, default=365)
    x.add_argument("--angle")
    x.add_argument("--outlet-type", choices=["national", "regional", "trade", "broadcast", "other"])
    x.add_argument("--active-within-days", type=int)
    x.add_argument("--min-score", type=float)
    d = sub.add_parser("delete-journalist", help="GDPR erasure of one person")
    d.add_argument("journalist_id", type=int)
    d.add_argument("--reason", required=True)
    d.add_argument("--no-suppress", action="store_true",
                   help="for data clean-up only, e.g. a misparsed name: the addresses are not suppressed and "
                        "not swept from Gmail (the conversations' own Gmail threads and tasks still go)")
    d.add_argument("--force", action="store_true",
                   help="erase even though an outreach run is `running` or the person has a `sending`/"
                        "`uncertain` send (only after checking that no outreach process runs, since a crashed run "
                        "stays `running`, and after trashing such a send by hand in Gmail Sent)")
    sub.add_parser("erasure-cleanup", help="retry the Task Buddy and Gmail clean-up of earlier erasures "
                                           "(exit 1 while anything is left)")
    s = sub.add_parser("suppress", help="add an email address (or with --name a person's name) to the suppression lists")
    s.add_argument("email", nargs="?")
    s.add_argument("--name", help="full name: blocks re-creating the person from bylines (stored as a hash)")
    s.add_argument("--reason", required=True)
    me = sub.add_parser("mark-email", help="record what a real send showed: --bounced removes the address, "
                                           "--delivered marks it verified")
    me.add_argument("email")
    outcome = me.add_mutually_exclusive_group(required=True)
    outcome.add_argument("--bounced", action="store_true")
    outcome.add_argument("--delivered", action="store_true")
    me.add_argument("--note", help="for example the bounce message or the pitch date")
    me.add_argument("--apply", action="store_true", help="record it (without: show what would be recorded)")
    m = sub.add_parser("merge-journalists", help="merge a reviewed possible_move duplicate into another row")
    m.add_argument("keep_id", type=int)
    m.add_argument("drop_id", type=int)
    sub.add_parser("reviews", help="list unresolved same-name-at-another-outlet flags")
    sub.add_parser("report", help="coverage, backfill depth, author extraction and costs")
    sc = sub.add_parser("spot-check", help="write a random article sample for a manual check")
    sc.add_argument("--out", required=True)
    sc.add_argument("-n", type=int, default=30)
    sc.add_argument("--seed", type=int)
    sub.add_parser("crontab", help="print cron lines for the configured schedule")
    o = sub.add_parser("outreach", help="journalist outreach (VOL-58): conversation tasks, outreach mailbox")
    osub = o.add_subparsers(dest="outreach_cmd", required=True)
    op = osub.add_parser("plan", help="open Task Buddy conversation tasks for a review notice or the week's pitches")
    which = op.add_mutually_exclusive_group(required=True)
    which.add_argument("--reviews", action="store_true", help="last month's market review, once it is published")
    which.add_argument("--pitches", action="store_true", help="journalists with a new relevant article")
    osub.add_parser("mail", help="sync, then send in one process (the schedule's command); no send after a "
                                 "failed sync")
    osub.add_parser("send", help="send approved drafts from the outreach mailbox (Seppo's approval only)")
    osub.add_parser("sync", help="read replies, opt-outs and bounces from the outreach mailbox; follow-ups, closing")
    osub.add_parser("tally", help="monthly tally comment on the Task Buddy task \"Outreach tally\"")
    args = p.parse_args(argv)
    if args.cmd == "news" and args.since > args.until:
        p.error("news: --since is later than --until")

    settings = load_settings(args.settings)
    if args.cmd == "news":
        return news.run(settings.database, args.since, args.until)   # read only: no migration, sync or ledger
    if args.cmd == "outreach" and (missing := outreach.missing_config(settings)):
        # Before the mailbox and Task Buddy setup: a scheduled step is a quiet no-op, not a failure.
        print(f"outreach {args.outreach_cmd}: skipped (not configured: {', '.join(missing)})")
        return 0
    if args.cmd == "mark-email" and not args.apply:
        # Preview: read only, no sync. An existing database is opened read-only.
        uri = f"{settings.database.resolve().as_uri()}?mode=ro"   # encoded: a # or ? in the path stays a path
        ro = sqlite3.connect(uri, uri=True)
        rows = ro.execute("SELECT journalist_id, status FROM contacts WHERE type = 'email' AND value = ?",
                          (args.email.strip().lower(),)).fetchall()
        result = "invalid (removes the address)" if args.bounced else "valid (marks it verified)"
        print(f"would record {args.email} as {result}; contact rows now: {rows or 'none'}. Add --apply to record it.")
        return 0
    conn = connect(settings.database)
    sync(conn, settings)
    statuses: list[str] = []

    if args.cmd == "init":
        print(f"database ready: {settings.database}")
    elif args.cmd == "discover":
        statuses.append(job_discover(conn, settings))
    elif args.cmd == "backfill":
        statuses.append(job_backfill(conn, settings, args.months or int(settings.get("backfill.months", 12)),
                                     google=not args.no_google, archives=not args.no_archives))
    elif args.cmd == "enrich":
        statuses.append(job_enrich(conn, settings, args.limit, args.retry_no_author))
    elif args.cmd == "match":
        statuses.append(job_match(conn, settings))
    elif args.cmd == "reclassify":
        print(pipeline.reclassify(conn, settings))
    elif args.cmd == "contacts":
        statuses.append(job_contacts(conn, settings))
    elif args.cmd == "freshness":
        statuses.append(job_freshness(conn, settings))
    elif args.cmd == "run-all":
        jobs = [lambda: job_discover(conn, settings), lambda: job_enrich(conn, settings, args.limit),
                lambda: job_match(conn, settings), lambda: job_freshness(conn, settings),
                lambda: job_contacts(conn, settings)]
        if args.backfill:
            jobs.insert(0, lambda: job_backfill(conn, settings, int(settings.get("backfill.months", 12))))
        first_exc = None
        for job in jobs:   # every job runs; an unexpected exception is raised after the last one
            try:
                statuses.append(job())
            except Exception as exc:
                first_exc = first_exc or exc
        if first_exc:
            raise first_exc
    elif args.cmd == "outreach" and args.outreach_cmd == "plan":
        statuses.append(job_outreach_plan(conn, settings, "review" if args.reviews else "pitch"))
    elif args.cmd == "outreach" and args.outreach_cmd == "mail":
        statuses += job_outreach_mail(conn, settings)
    elif args.cmd == "outreach" and args.outreach_cmd == "send":
        statuses.append(job_outreach_send(conn, settings))
    elif args.cmd == "outreach" and args.outreach_cmd == "sync":
        statuses.append(job_outreach_sync(conn, settings))
    elif args.cmd == "outreach" and args.outreach_cmd == "tally":
        statuses.append(job_outreach_tally(conn, settings))
    elif args.cmd == "export":
        n = export.journalists_csv(conn, args.out, min_articles=args.min_articles, window_days=args.window_days,
                                   angle=args.angle, outlet_type=args.outlet_type,
                                   active_within_days=args.active_within_days, min_score=args.min_score)
        print(f"wrote {n} journalists to {args.out}")
    elif args.cmd == "delete-journalist":
        # press.db first, in one transaction; then the Task Buddy and Gmail clean-up it recorded
        # (VOL-58 D21). What is left is retried by `erasure-cleanup`. D22: refused while an
        # outreach run is `running` or the person has a `sending`/`uncertain` send.
        try:
            result = people.delete(conn, args.journalist_id, args.reason, suppress=not args.no_suppress,
                                   force=args.force)
        except people.OutreachRunning as exc:
            print(f"delete-journalist refused, nothing changed: {exc}. A run in progress: wait for it to finish "
                  "(or pause the press-db group's schedules: press-db/AGENTS.md, \"Release procedure for the "
                  "press-db group\") and run it again; a run that crashed stays `running`: check that no outreach "
                  "process runs, then add --force. An unconfirmed send: find it in Gmail Sent by its Message-ID "
                  "and trash it by hand, then add --force.")
            return 2
        print(f"deleted journalist {args.journalist_id}: {result}")
        return erasure_cleanup(conn, settings)
    elif args.cmd == "erasure-cleanup":
        return erasure_cleanup(conn, settings)
    elif args.cmd == "suppress":
        if not (args.email or args.name):
            p.error("suppress needs an email address, --name, or both")
        if args.email:
            conn.execute("INSERT OR REPLACE INTO suppression_list (email, reason, added_at) VALUES (?, ?, ?)",
                         (args.email.strip().lower(), args.reason, now()))
            print(f"suppressed {args.email}")
        if args.name:
            people.suppress_name(conn, args.name, args.reason)
            print("suppressed the name (stored as a hash)")
    elif args.cmd == "mark-email":
        result, raw = ("invalid", "bounced") if args.bounced else ("valid", "delivered")
        changed = contacts.record_check(conn, args.email, result, raw, args.note, "manual")
        effect = "contact rows removed" if args.bounced else "contact rows marked verified"
        print(f"{args.email}: {raw} recorded as {result}; {changed} {effect}")
    elif args.cmd == "merge-journalists":
        people.merge(conn, args.keep_id, args.drop_id)
        print(f"merged {args.drop_id} into {args.keep_id}")
    elif args.cmd == "reviews":
        print(report.table([dict(r) for r in conn.execute(
            """SELECT r.journalist_id, j.full_name, o.key AS outlet, r.other_journalist_id, o2.key AS other_outlet,
                      r.created_at FROM journalist_reviews r JOIN journalists j ON j.id = r.journalist_id
               JOIN outlets o ON o.id = j.primary_outlet_id JOIN journalists j2 ON j2.id = r.other_journalist_id
               JOIN outlets o2 ON o2.id = j2.primary_outlet_id WHERE r.resolved_at IS NULL""")]))
    elif args.cmd == "report":
        totals = conn.execute(
            "SELECT COUNT(*) AS articles, SUM(is_relevant = 1) AS relevant, "
            "(SELECT COUNT(*) FROM journalists) AS journalists, "
            "(SELECT COUNT(*) FROM discoveries) AS discoveries FROM articles WHERE status = 'enriched'").fetchone()
        print("Totals:", dict(totals))
        print("\nCoverage and backfill depth per outlet\n" + report.table(report.coverage(conn)))
        print("\nAuthor extraction on relevant articles\n" + report.table(report.authors(conn)))
        print("\nRecent runs and cost\n" + report.table(report.costs(conn)))
    elif args.cmd == "spot-check":
        n = report.spot_check_sample(conn, args.out, args.n, args.seed)
        print(f"wrote {n} articles to {args.out}")
    elif args.cmd == "crontab":
        cmd = f"cd {settings.path.parents[1]} && uv run press-db --settings {settings.path}"
        sched = settings.get("schedule", {})
        print("CRON_TZ=Europe/Helsinki")
        # enrich runs even when discover failed (articles saved earlier still need it); the line
        # still exits non-zero when either failed.
        print(f"{sched['discover_and_enrich']} {cmd} discover >> data/cron.log 2>&1; d=$?; "
              f"{cmd} enrich >> data/cron.log 2>&1; e=$?; exit $((d || e))")
        # One line, because the order matters: each step reads what the step before it wrote. Like the
        # line above, every step runs and the line exits non-zero when any failed.
        print(f"{sched['match_freshness_contacts']} {cmd} match >> data/cron.log 2>&1; m=$?; "
              f"{cmd} freshness >> data/cron.log 2>&1; f=$?; "
              f"{cmd} contacts >> data/cron.log 2>&1; c=$?; exit $((m || f || c))")
    # A job that ended failed or budget_stopped exits non-zero (one Sentry Issue in production).
    return 1 if any(s != "ok" for s in statuses) else 0


if __name__ == "__main__":
    sys.exit(main())

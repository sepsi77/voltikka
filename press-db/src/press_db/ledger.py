"""Run records, API call log and monthly budget caps.

API clients run in worker threads, so they record calls into an in-memory buffer. The main
thread flushes the buffer to SQLite (sqlite3 connections are not shared between threads).
"""

from __future__ import annotations

import threading
from datetime import UTC, datetime

from .db import jdump, now


class BudgetExceeded(RuntimeError):
    pass


class Ledger:
    def __init__(self, conn, job: str, monthly_cap: float | None):
        self.conn = conn
        self.job = job
        self.cap = monthly_cap
        self._lock = threading.Lock()
        self._thread = threading.local()
        self._pending: list[tuple] = []
        self.counts: dict[str, float] = {}   # cost_* and *_cost keys hold USD
        self.errors: list[str] = []
        # kind -> [succeeded, failed] for job items: Google searches (DataForSEO), feeds, Google
        # links, articles (fetch + LLM). A kind with work and no success fails the job. Raw API call
        # flags are not used: DataForSEO "no results" (40102) and a Firecrawl fallback that fails on
        # one hard site record ok=0 without being a job failure.
        self.outcomes: dict[str, list[int]] = {}
        self.incomplete = False   # set by fail()
        month_start = datetime.now(UTC).strftime("%Y-%m-01T00:00:00Z")
        self.spent_before = conn.execute(
            "SELECT COALESCE(SUM(cost_usd), 0) FROM api_calls WHERE job = ? AND created_at >= ?",
            (job, month_start),
        ).fetchone()[0]
        self.spent_run = 0.0
        self.run_id = conn.execute(
            "INSERT INTO runs (job, started_at) VALUES (?, ?)", (job, now())
        ).lastrowid

    # Called from any thread before a paid call.
    def check(self, estimate: float) -> None:
        if self.cap is None:
            return
        with self._lock:
            if self.spent_before + self.spent_run + estimate > self.cap:
                raise BudgetExceeded(
                    f"{self.job}: monthly cap ${self.cap:.2f} reached "
                    f"(spent ${self.spent_before + self.spent_run:.4f})"
                )

    # Called from any thread after a call.
    def record(self, service: str, endpoint: str, ok: bool, cost: float) -> None:
        self._thread.spent = self.thread_spent() + cost
        with self._lock:
            self.spent_run += cost
            self._pending.append((self.run_id, self.job, service, endpoint, int(ok), cost, now()))

    def thread_spent(self) -> float:
        """USD recorded by the calling thread. The difference over one item's work is that item's cost;
        spent_run also holds what the other threads spent meanwhile."""
        return getattr(self._thread, "spent", 0.0)

    def add_cost(self, key: str, usd: float) -> None:
        with self._lock:
            self.counts[key] = round(self.counts.get(key, 0) + usd, 8)

    def outcome(self, kind: str, ok: bool) -> None:
        with self._lock:
            self.outcomes.setdefault(kind, [0, 0])[0 if ok else 1] += 1

    def all_failed(self) -> list[str]:
        """Kinds of work this run did without a single success."""
        with self._lock:
            return sorted(k for k, (ok, failed) in self.outcomes.items() if failed and not ok)

    def fail(self, message: str) -> None:
        """The run did only part of its work and must end `failed`, also after successes."""
        self.incomplete = True
        self.error(message)

    def count(self, key: str, n: int = 1) -> None:
        with self._lock:
            self.counts[key] = self.counts.get(key, 0) + n

    def error(self, message: str) -> None:
        with self._lock:
            self.errors.append(message[:500])

    # Main thread only.
    def flush(self) -> None:
        with self._lock:
            rows, self._pending = self._pending, []
        if rows:
            self.conn.executemany(
                "INSERT INTO api_calls (run_id, job, service, endpoint, ok, cost_usd, created_at) "
                "VALUES (?, ?, ?, ?, ?, ?, ?)",
                rows,
            )

    def finish(self, status: str = "ok") -> None:
        self.flush()
        self.conn.execute(
            "UPDATE runs SET finished_at = ?, status = ?, counts = ?, errors = ?, api_cost_estimate = ? "
            "WHERE id = ?",
            (now(), status, jdump(self.counts), jdump(self.errors[-200:]), round(self.spent_run, 6), self.run_id),
        )

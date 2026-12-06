-- Journalist outreach (VOL-58). One thread row per conversation, one message row per mail in it.
-- press.db stores no message bodies or subjects: the text lives in Gmail and in the Task Buddy task.
--
-- journalist_id and outlet_id are plain INTEGER columns without a foreign key, on purpose.
-- people.delete anonymises a conversation (journalist_id, recipient_email, tb_task_key,
-- gmail_thread_id and marker set to NULL) and keeps kind, dates and outcome for the monthly
-- tally: a cascade would drop those rows, and a plain foreign key would refuse the delete.
-- Outlet folds in outlets.sync drop outlet rows the same way. pipeline.reclassify never
-- hard-deletes a journalist with a conversation (SQLite could give the highest id to a new
-- journalist): the row stays with status invalid_name or orphan.
-- batch_key: review:YYYY-MM | pitch:YYYY-Www. kind: review | pitch.
-- close_reason: replied_closed | no_reply | declined | opt_out | bounce | blocked | expired | deleted |
-- merged. people.delete closes an open conversation `deleted` first (committed), so no send claims
-- it while the erasure runs; such a row is never reopened by mail.
-- erasing_at: set by people.delete on every conversation of the person (open and closed) before
-- any Task Buddy or Gmail call, committed at once (PLT-V-001). A fenced row is never claimed by
-- `outreach send`, and `outreach sync` never reopens, records into or routes mail to it; a closed
-- row keeps its close_reason (the tally reads it). It stays set after the anonymisation.
-- A deleted journalist's rows have journalist_id NULL, which UNIQUE treats as distinct.
-- gmail_thread_id: the Gmail thread answers go to now: the thread of the journalist's newest
-- message (a journalist-started thread, D8, or a reply in an earlier thread); every Gmail thread
-- of the conversation is on its message rows.
-- marker: the task marker `outreach:<batch_key>:<journalist_id>`, stored once when the row is
-- reserved and never recomputed, so a merge (which moves the row to another journalist and may rewrite its
-- batch key to "<batch_key>#merged-t<id>") or a later run still finds the task whose create
-- answer was lost. NULL after erasure.
-- follow_up_request: NULL | requested:<N> | handed. `outreach sync` writes `requested:<N>` (N the
-- newest draft slot then, 0 for none) before it asks the agent for the follow-up draft in Task
-- Buddy and `handed` after the assignment, so a run that stops in between is finished by the next
-- one, never lost or repeated (VOL-58 review M4); a newer slot on resume means the agent already
-- drafted, so the request counts as handed (verification V11).
-- merge_notice: NULL | pending | posted. people.merge closes the older of two open conversations of
-- the merged journalist (close_reason merged) and sets pending; `outreach sync` comments on its task,
-- ends it and sets posted.
-- merged_into: the outreach_threads.id a merge closed this conversation into (close_reason merged).
-- `outreach sync` hands mail matching this row to that conversation and never reopens this one.
CREATE TABLE outreach_threads (
    id INTEGER PRIMARY KEY,
    journalist_id INTEGER,
    batch_key TEXT NOT NULL,
    kind TEXT NOT NULL,
    recipient_email TEXT,
    outlet_id INTEGER,
    tb_task_key TEXT,
    gmail_thread_id TEXT,
    opened_at TEXT NOT NULL,
    closed_at TEXT,
    close_reason TEXT,
    marker TEXT UNIQUE,
    follow_up_request TEXT,
    merge_notice TEXT,
    merged_into INTEGER,
    erasing_at TEXT,
    UNIQUE (batch_key, journalist_id)
);
CREATE INDEX outreach_threads_journalist ON outreach_threads(journalist_id, opened_at);
CREATE INDEX outreach_threads_task ON outreach_threads(tb_task_key);
CREATE INDEX outreach_threads_gmail ON outreach_threads(gmail_thread_id);

-- direction: out | in. kind: first | follow_up | answer | reply | auto | bounce | opt_out | manual.
-- draft_slot: N of the task document draft-N.md that was sent (out rows from a draft).
-- angle: the draft's one-line Angle. state: sending | sent | uncertain | received.
-- gmail_thread_id: the Gmail thread of this message (NULL while `sending`/`uncertain`); inbound mail
-- and deletion use every thread of the conversation, not only outreach_threads.gmail_thread_id.
-- The partial unique index is the send claim: one out row per draft slot, so a lost run never
-- sends the same draft twice. Manual Gmail answers have no slot (NULL is distinct).
CREATE TABLE outreach_messages (
    id INTEGER PRIMARY KEY,
    thread_id INTEGER NOT NULL REFERENCES outreach_threads(id) ON DELETE CASCADE,
    direction TEXT NOT NULL,
    kind TEXT NOT NULL,
    draft_slot INTEGER,
    angle TEXT,
    rfc_message_id TEXT,
    gmail_message_id TEXT UNIQUE,
    gmail_thread_id TEXT,
    state TEXT NOT NULL,
    at TEXT NOT NULL
);
CREATE UNIQUE INDEX outreach_messages_out_slot ON outreach_messages(thread_id, draft_slot) WHERE direction = 'out';
CREATE INDEX outreach_messages_thread ON outreach_messages(thread_id, at);
CREATE INDEX outreach_messages_rfc ON outreach_messages(rfc_message_id);
CREATE INDEX outreach_messages_gmail_thread ON outreach_messages(gmail_thread_id);

-- 1 = the article's content root links to voltikka.fi, 0 = it does not, NULL = unknown (head only
-- or not yet read).
ALTER TABLE articles ADD COLUMN links_voltikka INTEGER;
-- 1 = an own_brand alias ("voltikka") is in the text the model saw, 0 = it is not, NULL = not
-- enriched since this column came. mentions_voltikka is the model flag OR this match; outreach
-- engagement and the tally trust only this column (agent decision D13, VOL-58).
ALTER TABLE articles ADD COLUMN voltikka_alias_match INTEGER;

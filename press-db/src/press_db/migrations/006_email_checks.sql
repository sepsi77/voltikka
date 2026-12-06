-- One row per checked email address: the latest verification result (VOL-55).
-- result: valid (mailbox accepts mail, domain is not accept-all) | invalid (rejected or bounced)
--         | unknown (risky, accept-all, timeout). provider: bouncer | manual (mark-email).
-- An invalid address is removed from contacts and not added back until the result is older than
-- contacts.email_verification.recheck_days. Deleted with the person (GDPR delete).
CREATE TABLE email_checks (
    email TEXT PRIMARY KEY,
    result TEXT NOT NULL,
    raw_status TEXT,
    reason TEXT,
    provider TEXT NOT NULL,
    checked_at TEXT NOT NULL
);

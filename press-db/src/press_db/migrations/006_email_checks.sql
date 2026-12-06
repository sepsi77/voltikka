-- One row per checked email address: the latest verification result (VOL-55).
-- result: valid (mailbox accepts mail, domain is not accept-all) | invalid (rejected or bounced)
--         | unknown (risky, accept-all, timeout). provider: bouncer | manual (mark-email).
-- An invalid address is removed from contacts and not added back until the result is older than
-- contacts.email_verification.recheck_days.
CREATE TABLE email_checks (
    email TEXT PRIMARY KEY,
    result TEXT NOT NULL,
    raw_status TEXT,
    reason TEXT,
    provider TEXT NOT NULL,
    checked_at TEXT NOT NULL
);

-- Every journalist an address belonged to when it was checked (a desk address can be shared). The
-- link survives the removal of the contact, so a GDPR delete finds the person's checks; a check
-- goes only when its last owner is erased. Merges move owners to the kept journalist.
CREATE TABLE email_check_owners (
    email TEXT NOT NULL REFERENCES email_checks(email) ON DELETE CASCADE,
    journalist_id INTEGER NOT NULL,
    PRIMARY KEY (email, journalist_id)
);

-- How the contact was obtained (pattern_generated | found_on_page | linked_from_outlet), kept apart
-- from status, which verification can raise to verified. Stale-address cleanup goes by origin.
ALTER TABLE contacts ADD COLUMN origin TEXT;
UPDATE contacts SET origin = status;

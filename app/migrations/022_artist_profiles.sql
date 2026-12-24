-- One-page artist profiles (PDF): the photo, what the page shows, and the finished PDF that goes with first emails.
ALTER TABLE outreach_artists ADD COLUMN photo VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN pf TEXT NULL, ADD COLUMN pf_pdf VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN pf_mark CHAR(32) NOT NULL DEFAULT ''

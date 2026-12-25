-- Emails for these artists are filed in Gmail under artist, brand category and brand. labelled: already filed.
ALTER TABLE outreach_artists ADD COLUMN gmail_labels TINYINT NOT NULL DEFAULT 0;
ALTER TABLE outreach_contacts ADD COLUMN labelled TINYINT NOT NULL DEFAULT 0;
UPDATE outreach_artists SET gmail_labels = 1 WHERE name IN ('Sejal Bhat', 'Joel Dsouza');

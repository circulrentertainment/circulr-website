ALTER TABLE outreach_contacts ADD COLUMN artist_name VARCHAR(120) NOT NULL DEFAULT '', ADD COLUMN cc TEXT NULL, ADD COLUMN archived TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN fu_ready TINYINT(1) NOT NULL DEFAULT 0, DROP INDEX uq_or_contact, ADD KEY idx_or_artist (artist_id);
UPDATE outreach_contacts c JOIN outreach_artists a ON a.id = c.artist_id SET c.artist_name = a.name;
ALTER TABLE outreach_people ADD COLUMN is_main TINYINT(1) NOT NULL DEFAULT 0;
INSERT IGNORE INTO outreach_people (brand_id, name, email, created_at) SELECT b.id, IF(c.first_name LIKE '% team', '', c.first_name), c.email, c.created_at FROM outreach_contacts c JOIN outreach_brands b ON FIND_IN_SET(b.name, REPLACE(c.brands, ', ', ',')) ORDER BY FIELD(c.status, 'Backup'), c.id;
UPDATE outreach_contacts SET archived = 1, approved = 0 WHERE test = 1 OR sent_at IS NULL;
ALTER TABLE outreach_artists ADD COLUMN gender VARCHAR(10) NOT NULL DEFAULT '', ADD COLUMN cats TEXT NULL, ADD COLUMN note VARCHAR(1000) NOT NULL DEFAULT '';
UPDATE outreach_artists SET gender = CASE she WHEN 'she' THEN 'female' WHEN 'he' THEN 'male' ELSE '' END;
CREATE TABLE IF NOT EXISTS outreach_cats (name VARCHAR(60) PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO outreach_cats (name) SELECT DISTINCT category FROM outreach_brands WHERE category <> ''
;
INSERT INTO erp_settings (k, v) VALUES ('outreach_cap', '30') ON DUPLICATE KEY UPDATE v = '30'

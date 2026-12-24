-- The quote sheet phone app: tries at its PIN, and which sheets were made for one client from a bigger sheet.
CREATE TABLE IF NOT EXISTS outreach_app_tries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, who VARCHAR(64) NOT NULL DEFAULT '', at DATETIME NOT NULL, KEY at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE outreach_sheets ADD COLUMN parent INT UNSIGNED NOT NULL DEFAULT 0

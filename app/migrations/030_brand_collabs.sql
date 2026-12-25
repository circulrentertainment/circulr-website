CREATE TABLE IF NOT EXISTS outreach_collabs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brand_id INT UNSIGNED NOT NULL,
  artist VARCHAR(120) NOT NULL,
  artist_cat VARCHAR(60) NOT NULL DEFAULT '',
  worked_on VARCHAR(10) NOT NULL DEFAULT '',
  platform VARCHAR(40) NOT NULL DEFAULT '',
  campaign VARCHAR(200) NOT NULL DEFAULT '',
  link VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_or_collab (brand_id, artist, worked_on),
  KEY idx_or_collab_when (worked_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

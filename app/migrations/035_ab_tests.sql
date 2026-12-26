-- Two versions of the first email, compared by how many brands reply.
CREATE TABLE IF NOT EXISTS outreach_tests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL,
  subject_a VARCHAR(250) NOT NULL,
  intro_a TEXT NOT NULL,
  subject_b VARCHAR(250) NOT NULL,
  intro_b TEXT NOT NULL,
  per_side SMALLINT UNSIGNED NOT NULL,
  artist_id INT UNSIGNED NULL,
  artist_name VARCHAR(120) NOT NULL DEFAULT '',
  seed CHAR(16) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'running',
  result TEXT NULL,
  choice CHAR(1) NOT NULL DEFAULT '',
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE outreach_contacts ADD COLUMN ab_test INT UNSIGNED NULL, ADD COLUMN ab_side CHAR(1) NOT NULL DEFAULT '', ADD COLUMN ab_counts TINYINT(1) NOT NULL DEFAULT 0, ADD KEY idx_or_ab (ab_test);

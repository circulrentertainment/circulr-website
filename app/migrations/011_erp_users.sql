-- People the owner lets into the ERP, and what each may do.
CREATE TABLE IF NOT EXISTS erp_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  pass_hash VARCHAR(255) NOT NULL,
  perms TEXT NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  pass_changed_at DATETIME NOT NULL,
  last_login DATETIME NULL,
  UNIQUE KEY uq_erp_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE erp_log ADD COLUMN who VARCHAR(60) NOT NULL DEFAULT ''

CREATE TABLE IF NOT EXISTS erp_bin (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(20) NOT NULL,
  label VARCHAR(255) NOT NULL,
  detail VARCHAR(255) NOT NULL DEFAULT '',
  data LONGTEXT NOT NULL,
  files TEXT NULL,
  deleted_at DATETIME NOT NULL,
  INDEX idx_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;
INSERT IGNORE INTO erp_products (code, name, category, city, sac, gst_rate, active, source, created_at) VALUES
('SRV-01', 'Sponsorship', 'Services', '', '998397', 18, 1, 'service', NOW()),
('SRV-02', 'Brand Activation', 'Services', '', '998397', 18, 1, 'service', NOW()),
('SRV-03', 'Brand Integration', 'Services', '', '998397', 18, 1, 'service', NOW()),
('SRV-04', 'Event Planning & Management', 'Services', '', '998596', 18, 1, 'service', NOW()),
('SRV-05', 'Event Production', 'Services', '', '998596', 18, 1, 'service', NOW()),
('SRV-06', 'Show Production', 'Services', '', '998596', 18, 1, 'service', NOW()),
('SRV-07', 'Consulting', 'Services', '', '998311', 18, 1, 'service', NOW()),
('SRV-08', 'Artist Booking', 'Services', '', '999629', 18, 1, 'service', NOW()),
('SRV-09', 'Artist & Talent Management', 'Services', '', '999629', 18, 1, 'service', NOW()),
('SRV-10', 'Ticketing', 'Services', '', '998554', 18, 1, 'service', NOW()),
('SRV-11', 'IP Partnership', 'Services', '', '998397', 18, 1, 'service', NOW()),
('SRV-12', 'Influencer & Content Campaign', 'Services', '', '998361', 18, 1, 'service', NOW()),
('SRV-13', 'Hospitality & Logistics', 'Services', '', '998596', 18, 1, 'service', NOW())

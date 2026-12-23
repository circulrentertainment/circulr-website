CREATE TABLE IF NOT EXISTS erp_deals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL DEFAULT '',
  type VARCHAR(10) NOT NULL DEFAULT 'show',
  stage VARCHAR(12) NOT NULL DEFAULT 'Enquiry',
  party_id INT UNSIGNED NULL,
  org VARCHAR(200) NOT NULL DEFAULT '',
  contact VARCHAR(160) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  event_date DATE NULL,
  end_date DATE NULL,
  hold TINYINT(1) NOT NULL DEFAULT 0,
  city VARCHAR(120) NOT NULL DEFAULT '',
  venue VARCHAR(200) NOT NULL DEFAULT '',
  other_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  notes TEXT NOT NULL,
  checklist TEXT NULL,
  post_link VARCHAR(500) NOT NULL DEFAULT '',
  results TEXT NULL,
  owner_only TINYINT(1) NOT NULL DEFAULT 0,
  booking_id INT UNSIGNED NULL,
  contact_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  stage_at DATETIME NOT NULL,
  KEY idx_deal_stage (stage, event_date),
  KEY idx_deal_date (event_date),
  KEY idx_deal_party (party_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erp_deal_artists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  deal_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  name VARCHAR(160) NOT NULL,
  client_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  artist_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  KEY idx_da_deal (deal_id),
  KEY idx_da_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erp_blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  reason VARCHAR(200) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY idx_block (product_id, date_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erp_quotes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(40) NOT NULL,
  seq INT UNSIGNED NOT NULL DEFAULT 0,
  fy CHAR(5) NOT NULL DEFAULT '',
  deal_id INT UNSIGNED NULL,
  party_id INT UNSIGNED NULL,
  bill_name VARCHAR(200) NOT NULL DEFAULT '',
  bill_address TEXT NOT NULL,
  bill_gstin VARCHAR(15) NOT NULL DEFAULT '',
  bill_pan VARCHAR(10) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  pos CHAR(2) NOT NULL DEFAULT '18',
  intra TINYINT(1) NOT NULL DEFAULT 1,
  quote_date DATE NOT NULL,
  valid_until DATE NULL,
  event_ref VARCHAR(200) NOT NULL DEFAULT '',
  terms TEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  lines_json MEDIUMTEXT NOT NULL,
  taxable DECIMAL(14,2) NOT NULL DEFAULT 0,
  cgst DECIMAL(14,2) NOT NULL DEFAULT 0,
  sgst DECIMAL(14,2) NOT NULL DEFAULT 0,
  igst DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  invoice_id INT UNSIGNED NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_quote_number (number),
  KEY idx_quote_deal (deal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erp_contracts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  deal_id INT UNSIGNED NOT NULL,
  side VARCHAR(8) NOT NULL DEFAULT 'client',
  who VARCHAR(200) NOT NULL DEFAULT '',
  title VARCHAR(200) NOT NULL DEFAULT '',
  contract_date DATE NOT NULL,
  body MEDIUMTEXT NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  signed_on DATE NULL,
  file VARCHAR(60) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_contract_deal (deal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erp_reminders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  sent_at DATETIME NOT NULL,
  via VARCHAR(20) NOT NULL DEFAULT '',
  who VARCHAR(60) NOT NULL DEFAULT '',
  KEY idx_reminder (invoice_id, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erp_tds_certs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  side VARCHAR(3) NOT NULL,
  party_id INT UNSIGNED NOT NULL,
  quarter CHAR(7) NOT NULL,
  got_on DATE NOT NULL,
  number VARCHAR(60) NOT NULL DEFAULT '',
  file VARCHAR(60) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_tds_cert (side, party_id, quarter)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS outreach_wordings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  hash CHAR(40) NOT NULL,
  subject VARCHAR(250) NOT NULL,
  intro TEXT NOT NULL,
  first_at DATETIME NOT NULL,
  UNIQUE KEY uq_or_wording (hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE erp_products ADD COLUMN client_fee DECIMAL(14,2) NULL, ADD COLUMN artist_fee DECIMAL(14,2) NULL;
ALTER TABLE erp_invoices ADD COLUMN deal_id INT UNSIGNED NULL, ADD COLUMN event_id INT UNSIGNED NULL, ADD COLUMN tds_on DATE NULL, ADD COLUMN tds_paid_on DATE NULL, ADD COLUMN tds_challan VARCHAR(60) NOT NULL DEFAULT '', ADD KEY idx_inv_deal (deal_id), ADD KEY idx_inv_event (event_id);
ALTER TABLE erp_expenses ADD COLUMN deal_id INT UNSIGNED NULL, ADD COLUMN event_id INT UNSIGNED NULL;
ALTER TABLE outreach_contacts ADD COLUMN deal_made TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN wording_id INT UNSIGNED NULL;
ALTER TABLE bookings ADD COLUMN deal_made TINYINT(1) NOT NULL DEFAULT 0;
UPDATE bookings SET deal_made = 1 WHERE status = 'Closed'

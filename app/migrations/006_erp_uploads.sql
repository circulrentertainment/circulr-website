ALTER TABLE erp_invoices ADD COLUMN uploaded TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN source_file VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN round_off DECIMAL(8,2) NOT NULL DEFAULT 0
;
UPDATE erp_invoices i JOIN erp_parties p ON p.id = i.party_id SET i.bill_gstin = p.gstin, i.bill_pan = p.pan, i.bill_address = p.address WHERE i.kind = 'purchase' AND i.bill_name = p.name AND i.bill_gstin = ''
;
CREATE TABLE IF NOT EXISTS erp_expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exp_date DATE NOT NULL,
  category VARCHAR(60) NOT NULL,
  payee VARCHAR(200) NOT NULL DEFAULT '',
  gstin VARCHAR(15) NOT NULL DEFAULT '',
  bill_no VARCHAR(40) NOT NULL DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  gst DECIMAL(14,2) NOT NULL DEFAULT 0,
  gst_intra TINYINT(1) NOT NULL DEFAULT 1,
  itc TINYINT(1) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  pay_mode VARCHAR(30) NOT NULL DEFAULT '',
  source_file VARCHAR(60) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_date (exp_date),
  INDEX idx_cat (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

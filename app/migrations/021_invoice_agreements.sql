ALTER TABLE erp_contracts
  ADD COLUMN invoice_id INT UNSIGNED NULL,
  ADD COLUMN my_sign TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN auto TINYINT(1) NOT NULL DEFAULT 0,
  ADD KEY idx_contract_invoice (invoice_id)

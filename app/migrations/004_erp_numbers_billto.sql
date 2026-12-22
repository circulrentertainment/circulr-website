-- A number you choose for a draft, used when it is issued.
ALTER TABLE erp_invoices ADD COLUMN want_number VARCHAR(40) NOT NULL DEFAULT ''
;
-- "Bill to" as printed on this invoice, so editing it on one invoice never changes another.
ALTER TABLE erp_invoices ADD COLUMN bill_name VARCHAR(200) NOT NULL DEFAULT '', ADD COLUMN bill_address TEXT NULL, ADD COLUMN bill_gstin VARCHAR(15) NOT NULL DEFAULT '', ADD COLUMN bill_pan VARCHAR(10) NOT NULL DEFAULT ''

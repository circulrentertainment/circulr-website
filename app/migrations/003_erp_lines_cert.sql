-- Invoice lines keep the artist, the kind of work and the city separately, so a draft can be edited the way it was typed.
ALTER TABLE erp_invoice_lines ADD COLUMN work VARCHAR(200) NOT NULL DEFAULT '', ADD COLUMN city VARCHAR(80) NOT NULL DEFAULT '';
-- Clients and vendors can have their GST certificate on file.
ALTER TABLE erp_parties ADD COLUMN cert_file VARCHAR(60) NOT NULL DEFAULT ''

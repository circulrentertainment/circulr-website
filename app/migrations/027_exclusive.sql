-- Which artists are managed exclusively. Only their emails may say so.
ALTER TABLE outreach_artists ADD COLUMN is_exclusive TINYINT NOT NULL DEFAULT 0;
UPDATE outreach_artists SET is_exclusive = 1 WHERE name IN ('Sejal Bhat', 'Joel Dsouza', 'Abhilasha Jain', 'Anjana Padmanabhan');
-- Jackie Thakkar is off the ERP. Anything already on an invoice or deal is only hidden, so those stay correct.
UPDATE outreach_contacts SET status = 'Held', note = 'Artist removed' WHERE status = 'Draft' AND artist_id IN (SELECT id FROM outreach_artists WHERE name = 'Jackie Thakkar');
DELETE FROM outreach_artists WHERE name = 'Jackie Thakkar';
DELETE FROM outreach_counts WHERE link = 'yt:@jackiethakkar';
UPDATE erp_products SET active = 0 WHERE name = 'Jackie Thakkar';
DELETE FROM erp_products WHERE name = 'Jackie Thakkar' AND id NOT IN (SELECT product_id FROM erp_invoice_lines WHERE product_id IS NOT NULL) AND id NOT IN (SELECT product_id FROM erp_deal_artists WHERE product_id IS NOT NULL) AND id NOT IN (SELECT product_id FROM erp_blocks WHERE product_id IS NOT NULL);
-- The row on each quote sheet: from the { before the name to the } after it, and one comma.
UPDATE outreach_sheets SET rev = rev + 1, data = REPLACE(CONCAT(
  TRIM(TRAILING ',' FROM LEFT(data, LOCATE('"c":["Jackie Thakkar"', data) - 1 - LOCATE('{', REVERSE(LEFT(data, LOCATE('"c":["Jackie Thakkar"', data) - 1))))),
  SUBSTRING(data, LOCATE('}', data, LOCATE('"c":["Jackie Thakkar"', data)) + 1)), '"rows":[,', '"rows":[')
  WHERE data LIKE '%{"l":"%"c":["Jackie Thakkar"%'

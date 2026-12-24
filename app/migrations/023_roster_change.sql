-- Suryansh Tiwari is off the roster. Anything already on an invoice or deal is only hidden, so those stay correct.
UPDATE outreach_contacts SET status = 'Held', note = 'Artist removed' WHERE status = 'Draft' AND artist_id IN (SELECT id FROM outreach_artists WHERE name = 'Suryansh Tiwari');
DELETE FROM outreach_artists WHERE name = 'Suryansh Tiwari';
UPDATE erp_products SET active = 0 WHERE name = 'Suryansh Tiwari';
DELETE FROM erp_products WHERE name = 'Suryansh Tiwari' AND id NOT IN (SELECT product_id FROM erp_invoice_lines WHERE product_id IS NOT NULL) AND id NOT IN (SELECT product_id FROM erp_deal_artists WHERE product_id IS NOT NULL) AND id NOT IN (SELECT product_id FROM erp_blocks WHERE product_id IS NOT NULL)

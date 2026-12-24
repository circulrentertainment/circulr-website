-- Nitin Jai Singh is off the ERP. Anything already on an invoice or deal is only hidden, so those stay correct.
UPDATE outreach_contacts SET status = 'Held', note = 'Artist removed' WHERE status = 'Draft' AND artist_id IN (SELECT id FROM outreach_artists WHERE name = 'Nitin Jai Singh');
DELETE FROM outreach_artists WHERE name = 'Nitin Jai Singh';
DELETE FROM outreach_counts WHERE link IN ('ig:jaisinghkaun', 'yt:@oldschoolbastard');
UPDATE erp_products SET active = 0 WHERE name = 'Nitin Jai Singh';
DELETE FROM erp_products WHERE name = 'Nitin Jai Singh' AND id NOT IN (SELECT product_id FROM erp_invoice_lines WHERE product_id IS NOT NULL) AND id NOT IN (SELECT product_id FROM erp_deal_artists WHERE product_id IS NOT NULL) AND id NOT IN (SELECT product_id FROM erp_blocks WHERE product_id IS NOT NULL);
-- Rakesh Addlakha: the main YouTube channel, not the small second one.
UPDATE outreach_contacts SET body = REPLACE(REPLACE(body, '3.1K+ subscribers', '202k+ subscribers'), '3.1k+ subscribers', '202k+ subscribers') WHERE status IN ('Draft', 'Held') AND artist_id IN (SELECT id FROM outreach_artists WHERE name = 'Rakesh Addlakha');
UPDATE outreach_artists SET yt_url = 'https://www.youtube.com/@rakeshaddlakha', youtube = '202k+ subscribers' WHERE name = 'Rakesh Addlakha'

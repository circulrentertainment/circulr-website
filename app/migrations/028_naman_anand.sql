-- Naman Anand is a mentalist and magician, as on the website.
UPDATE outreach_artists SET act = 'mentalist and magician' WHERE name = 'Naman Anand';
UPDATE outreach_contacts SET body = REPLACE(body, 'stand-up comedian Naman Anand', 'mentalist and magician Naman Anand') WHERE status IN ('Draft', 'Held') AND sent_at IS NULL AND artist_name = 'Naman Anand';
UPDATE erp_products SET category = 'Mentalist / Magician' WHERE name = 'Naman Anand'

-- Two artists' names were spelled wrong. Invoices, bookings and emails already sent stay as they were written.
UPDATE IGNORE outreach_artists SET name = 'Badal Sharma', first_name = IF(first_name = 'Badel', 'Badal', first_name) WHERE name = 'Badel Sharma';
UPDATE IGNORE outreach_artists SET name = 'Sundeep Rawat' WHERE name = 'Sundeep Sawat';
UPDATE outreach_contacts SET artist_name = 'Badal Sharma' WHERE artist_name = 'Badel Sharma';
UPDATE outreach_contacts SET artist_name = 'Sundeep Rawat' WHERE artist_name = 'Sundeep Sawat';
UPDATE outreach_contacts SET subject = REPLACE(subject, 'Badel', 'Badal'), body = REPLACE(body, 'Badel', 'Badal') WHERE status = 'Draft' AND artist_name = 'Badal Sharma';
UPDATE outreach_contacts SET subject = REPLACE(subject, 'Sundeep Sawat', 'Sundeep Rawat'), body = REPLACE(body, 'Sundeep Sawat', 'Sundeep Rawat') WHERE status = 'Draft' AND artist_name = 'Sundeep Rawat';
UPDATE erp_products SET name = 'Badal Sharma' WHERE name = 'Badel Sharma';
UPDATE erp_products SET name = 'Sundeep Rawat' WHERE name = 'Sundeep Sawat';
ALTER TABLE outreach_artists MODIFY past VARCHAR(1000) NOT NULL DEFAULT ''

-- What each artist on a deal is booked for, and the sheet for the show day.
ALTER TABLE erp_deal_artists ADD COLUMN work VARCHAR(200) NOT NULL DEFAULT '';
ALTER TABLE erp_deals ADD COLUMN showday TEXT NULL;

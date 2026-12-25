-- Emails written ahead, one brand at a time, that wait for their own day. Status 'Planned' until then.
ALTER TABLE outreach_contacts ADD COLUMN send_on DATE NULL;

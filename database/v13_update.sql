-- v13 (optional: the site runs this automatically on first load)
ALTER TABLE reservations ADD COLUMN verified_at DATETIME NULL;
UPDATE reservations SET verified_at = created_at WHERE verified_at IS NULL AND status IN ('approved','checked_in','checked_out','cancelled');
INSERT IGNORE INTO settings (k, v) VALUES ('schema_v13', '1');

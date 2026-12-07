-- v11 (optional: the site runs these automatically on first load)
ALTER TABLE reservations ADD COLUMN checked_in_at DATETIME NULL, ADD COLUMN checked_out_at DATETIME NULL, ADD COLUMN status_reason VARCHAR(255) NULL;
CREATE TABLE IF NOT EXISTS reservation_charges (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, label VARCHAR(80) NOT NULL, amount DECIMAL(10,2) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id));
CREATE TABLE IF NOT EXISTS admin_resets (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used TINYINT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (token_hash));
INSERT IGNORE INTO settings (k, v) VALUES ('schema_v11', '1');

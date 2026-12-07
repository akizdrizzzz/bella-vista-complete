-- v12 (optional: the site runs this automatically on first load)
CREATE TABLE IF NOT EXISTS refunds (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL, method VARCHAR(30) NOT NULL DEFAULT 'Cash', reference_no VARCHAR(50) NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id));
INSERT IGNORE INTO settings (k, v) VALUES ('schema_v12', '1');

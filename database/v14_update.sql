-- v14 (optional: the site runs this automatically on first load)
CREATE TABLE IF NOT EXISTS refunds (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL, method VARCHAR(30) NOT NULL DEFAULT 'Cash', reference_no VARCHAR(50) NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id));
ALTER TABLE reservations ADD COLUMN cancelled_at DATETIME NULL;
CREATE TABLE IF NOT EXISTS transport_terminals (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, price DECIMAL(10,2) NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0);
ALTER TABLE reservation_transport ADD COLUMN terminal_id INT NULL;
INSERT INTO transport_terminals (name, price, sort_order) SELECT * FROM (SELECT 'Bus terminal', 1500, 1) a WHERE NOT EXISTS (SELECT 1 FROM transport_terminals);
INSERT INTO transport_terminals (name, price, sort_order) SELECT * FROM (SELECT 'Port / pier', 2000, 2) a WHERE (SELECT COUNT(*) FROM transport_terminals) = 1;
INSERT INTO transport_terminals (name, price, sort_order) SELECT * FROM (SELECT 'Airport', 3500, 3) a WHERE (SELECT COUNT(*) FROM transport_terminals) = 2;
INSERT IGNORE INTO settings (k, v) VALUES ('schema_v14', '1');

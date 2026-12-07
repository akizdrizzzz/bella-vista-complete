-- v15 (optional: the site runs this automatically on first load)
-- Roles, e-mail approval, security deposit, online balance payment, housekeeping task type.
ALTER TABLE admins ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'admin';
ALTER TABLE admins ADD COLUMN active TINYINT NOT NULL DEFAULT 1;
UPDATE admins SET role='superadmin' WHERE id=(SELECT id FROM (SELECT MIN(id) AS id FROM admins) x) AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM admins WHERE role='superadmin') y);
CREATE TABLE IF NOT EXISTS admin_approvals (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL, kind VARCHAR(20) NOT NULL, payload TEXT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL, INDEX (token_hash), INDEX (admin_id, status));
ALTER TABLE reservations ADD COLUMN deposit_amount DECIMAL(10,2) NOT NULL DEFAULT 0;
ALTER TABLE reservations ADD COLUMN deposit_status VARCHAR(12) NOT NULL DEFAULT 'none';
ALTER TABLE reservations ADD COLUMN deposit_method VARCHAR(30) NULL;
ALTER TABLE reservations ADD COLUMN deposit_received_at DATETIME NULL;
ALTER TABLE reservations ADD COLUMN deposit_deducted DECIMAL(10,2) NOT NULL DEFAULT 0;
ALTER TABLE reservations ADD COLUMN deposit_reason VARCHAR(255) NULL;
ALTER TABLE reservations ADD COLUMN deposit_settled_at DATETIME NULL;
ALTER TABLE reservations ADD COLUMN deposit_refund_method VARCHAR(30) NULL;
ALTER TABLE reservations ADD COLUMN deposit_refund_ref VARCHAR(50) NULL;
ALTER TABLE reservations ADD COLUMN deposit_photo VARCHAR(120) NULL;
CREATE TABLE IF NOT EXISTS pending_payments (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL DEFAULT 0, deposit_part DECIMAL(10,2) NOT NULL DEFAULT 0, method VARCHAR(30) NOT NULL, reference_no VARCHAR(50) NOT NULL, proof_file VARCHAR(120) NULL, status VARCHAR(12) NOT NULL DEFAULT 'pending', note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, reviewed_at DATETIME NULL, INDEX (reservation_id, status));
ALTER TABLE housekeeping ADD COLUMN kind VARCHAR(12) NOT NULL DEFAULT 'cleaning';
ALTER TABLE housekeeping ADD COLUMN reservation_id INT NULL;
UPDATE staff SET position='Housekeeping' WHERE LOWER(position) LIKE '%housekeep%' OR LOWER(position) LIKE '%maid%' OR LOWER(position) LIKE '%cleaner%' OR LOWER(position)='hk';
UPDATE staff SET position='Front Desk' WHERE LOWER(position) LIKE '%front%' OR LOWER(position) LIKE '%reception%' OR LOWER(position) LIKE '%desk%';
UPDATE staff SET position='Maintenance' WHERE LOWER(position) LIKE '%maint%' OR LOWER(position) LIKE '%engineer%' OR LOWER(position) LIKE '%repair%';
UPDATE staff SET position='Manager' WHERE LOWER(position) LIKE '%manager%';
INSERT IGNORE INTO settings (k, v) VALUES ('security_deposit_stay', '1000'), ('security_deposit_event', '3000'), ('deposit_refund_days', '3'), ('approval_email', 'adminbellavista2021@gmail.com'), ('last_sweep', '0');
INSERT IGNORE INTO settings (k, v) VALUES ('schema_v15', '1');

-- Guest Reviews update (run once on an EXISTING bella_vista_hotel database).
-- You do not have to: includes/schema.php applies the same changes automatically the first time any page loads.
-- A brand-new database already has the new shape (database/bella_vista_hotel.sql).

USE bella_vista_hotel;

-- 1) new columns: optional photo + the hotel's public reply
ALTER TABLE reviews ADD COLUMN photo VARCHAR(150) NULL AFTER comment;
ALTER TABLE reviews ADD COLUMN admin_reply TEXT NULL AFTER photo;
ALTER TABLE reviews ADD COLUMN replied_at TIMESTAMP NULL DEFAULT NULL AFTER admin_reply;

-- 2) booking_ref becomes required. Old rows without one get a placeholder first (so the ALTER cannot fail).
UPDATE reviews SET booking_ref = CONCAT('NOREF-', id) WHERE booking_ref IS NULL OR booking_ref = '';
ALTER TABLE reviews MODIFY booking_ref VARCHAR(20) NOT NULL;

-- 3) one review per booking, enforced by the database as well as by PHP
--    (if this fails with "Duplicate entry", you have two old reviews for one booking: delete one in Admin > Reviews, then run it again)
ALTER TABLE reviews ADD UNIQUE KEY uniq_reviews_booking (booking_ref);

-- status ENUM('Pending','Approved','Hidden') and is_featured TINYINT(1) stay exactly as they are.

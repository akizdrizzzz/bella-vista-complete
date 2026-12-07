-- Runs automatically the first time the database container starts.
USE bella_vista_hotel;
-- admins: people who can log in to the admin pages (password is hashed)
CREATE TABLE admins (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL);
-- hotel_info: hotel name, contact details and check-in/out times (settings)
CREATE TABLE hotel_info (id INT AUTO_INCREMENT PRIMARY KEY, hotel_name VARCHAR(100), phone VARCHAR(30), email VARCHAR(100), address VARCHAR(200), check_in_time VARCHAR(20), check_out_time VARCHAR(20));
-- room_types: kinds of rooms, with price and guest rules
CREATE TABLE room_types (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50), description TEXT, rate DECIMAL(10,2), base_capacity INT, max_capacity INT, extra_fee DECIMAL(10,2), image VARCHAR(100), images VARCHAR(400), capacity_label VARCHAR(60) NULL, full_description TEXT NULL, features TEXT NULL);
-- rooms: the actual units (Room A, FR1, Event Hall...), each belongs to a room type
CREATE TABLE rooms (id INT AUTO_INCREMENT PRIMARY KEY, room_type_id INT NOT NULL, room_name VARCHAR(50), FOREIGN KEY (room_type_id) REFERENCES room_types(id));
-- guests: customer details saved when they book
CREATE TABLE guests (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(100), phone VARCHAR(30), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
-- reservations: one row per booking. status = pending, approved, rejected
CREATE TABLE reservations (id INT AUTO_INCREMENT PRIMARY KEY, booking_code VARCHAR(20) UNIQUE, guest_id INT NOT NULL, room_id INT NOT NULL, check_in DATE, check_out DATE, guests_count INT, total_amount DECIMAL(10,2), status VARCHAR(20) DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (guest_id) REFERENCES guests(id), FOREIGN KEY (room_id) REFERENCES rooms(id));
-- payments: money received for a reservation
CREATE TABLE payments (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2), method VARCHAR(30), reference_no VARCHAR(50), proof_file VARCHAR(100), paid_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (reservation_id) REFERENCES reservations(id));
-- staff: hotel employees
CREATE TABLE staff (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(100), position VARCHAR(50), phone VARCHAR(30));
-- housekeeping: cleaning tasks for rooms
CREATE TABLE housekeeping (id INT AUTO_INCREMENT PRIMARY KEY, room_id INT NOT NULL, staff_id INT, status VARCHAR(20) DEFAULT 'dirty', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (room_id) REFERENCES rooms(id), FOREIGN KEY (staff_id) REFERENCES staff(id));
-- event_inquiries: questions about using the Event Hall
CREATE TABLE IF NOT EXISTS site_photos (id INT AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(20) NOT NULL, ref_id INT NOT NULL DEFAULT 0, file VARCHAR(120) NOT NULL, caption VARCHAR(80) NULL, sort_order INT NOT NULL DEFAULT 0, KEY k_scope (scope, ref_id, sort_order));
CREATE TABLE event_inquiries (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(100), event_type VARCHAR(50), event_date DATE, guests_count INT, message TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
-- contact_messages: messages from the contact form
CREATE TABLE contact_messages (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(100), email VARCHAR(100), message TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);

INSERT INTO hotel_info (hotel_name,phone,email,address,check_in_time,check_out_time) VALUES ('Bella Vista Hotel & Events Place','0917 000 0000','info@bellavista.example','Foothills, Philippines','2:00 PM','12:00 NN');
INSERT INTO room_types (name,description,rate,base_capacity,max_capacity,extra_fee,image,images) VALUES
('Standard Room','Cozy room for 2 guests (up to 3). Extra guest P1,000 per night.',3500,2,3,1000,'room-a-1.jpg','room-a-1.jpg,room-a-2.jpg,room-a-3.jpg,room-b-1.jpg,room-b-2.jpg,room-c-1.jpg,room-c-2.jpg'),
('Family Room','Spacious room for up to 5 guests, no extra fee.',6000,5,5,0,'fr1-1.jpg','fr1-1.jpg,fr1-2.jpg,fr2-1.jpg,fr2-2.jpg,fr3-1.jpg,fr3-2.jpg,fr3-3.jpg'),
('Event Hall','Hall for 30 guests (up to 40). P500 per night for each guest over 30.',15000,30,40,500,'function_hall1.jpg','function_hall1.jpg,hall-2.jpg,hall-3.jpg');
INSERT INTO rooms (room_type_id,room_name) VALUES (1,'Room A'),(1,'Room B'),(1,'Room C'),(2,'FR1'),(2,'FR2'),(2,'FR3'),(3,'Event Hall');

-- extras: add-on services guests can add to their reservation. rule = person, pn (person per night) or once
CREATE TABLE extras (id INT AUTO_INCREMENT PRIMARY KEY, category VARCHAR(40), name VARCHAR(100), price DECIMAL(10,2), rule VARCHAR(10), needs_note TINYINT DEFAULT 0);
-- reservation_extras: the add-ons chosen in each reservation (name and price are copied so old bookings never change)
CREATE TABLE reservation_extras (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, name VARCHAR(100), qty INT, unit_price DECIMAL(10,2), total DECIMAL(10,2), note VARCHAR(200), FOREIGN KEY (reservation_id) REFERENCES reservations(id));
INSERT INTO extras (category,name,price,rule,needs_note) VALUES
('Spa & Wellness','Mountain Hilot Massage',1200,'person',0),('Spa & Wellness','Couples Aromatherapy',2200,'once',0),
('Food & Dining','Filipino Breakfast Buffet',450,'pn',0),('Food & Dining','Boodle Fight Feast',2500,'once',0),('Food & Dining','Event Catering Package',6000,'once',0),
('Transfers & Pickup','Private Van Airport/Terminal Pickup',2500,'once',1),('Transfers & Pickup','Sedan City Pickup',1500,'once',1),
('Celebration Setup','Anniversary/Birthday Room Decoration',1800,'once',0);

-- ===== v2 additions (multi-item cart, event reservations, transport) =====
-- guests.address: collected on the checkout form
ALTER TABLE guests ADD COLUMN address VARCHAR(255) NULL;
-- reservations: special requests, chosen payment plan (50 or 100) and booking type (stay or event)
ALTER TABLE reservations ADD COLUMN special_requests TEXT NULL, ADD COLUMN payment_plan TINYINT NOT NULL DEFAULT 50, ADD COLUMN booking_type VARCHAR(10) NOT NULL DEFAULT 'stay';
-- reservation_rooms: every room unit in one booking (a cart can hold several rooms with different dates)
CREATE TABLE IF NOT EXISTS reservation_rooms (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, room_id INT NOT NULL, check_in DATE NOT NULL, check_out DATE NOT NULL, guests_count INT NOT NULL, line_total DECIMAL(10,2) NOT NULL, FOREIGN KEY (reservation_id) REFERENCES reservations(id), FOREIGN KEY (room_id) REFERENCES rooms(id));
-- reservation_transport: pickup / drop-off requests (price is quoted by the front desk)
CREATE TABLE IF NOT EXISTS reservation_transport (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, kind VARCHAR(10) NOT NULL, location VARCHAR(150), travel_date DATE, travel_time VARCHAR(10), passengers INT, quote_status VARCHAR(20) DEFAULT 'pending', FOREIGN KEY (reservation_id) REFERENCES reservations(id));
-- extra add-ons shown on the Extras page
INSERT INTO extras (category,name,price,rule,needs_note) VALUES
('Celebration Setup','Romantic Candlelight Dinner',3500,'once',0),
('Stay Upgrades','Late Check-out (until 3:00 PM)',1000,'once',0);

-- ===== v3 additions (Admin Portal: settings, unit status, extras scheduling, transport quotes, staff details, guest chat) =====
-- (includes/schema.php applies the same changes to older databases and fills in the default settings/policies)
-- settings: key/value store edited in Admin > Settings (downpayment %, GCash/Maya/bank accounts, policies...)
CREATE TABLE IF NOT EXISTS settings (k VARCHAR(60) PRIMARY KEY, v TEXT);
ALTER TABLE hotel_info ADD COLUMN tagline VARCHAR(160) NULL;
-- rooms.status: Available / Occupied / Cleaning / Maintenance (set by staff; check-in/out also updates it)
ALTER TABLE rooms ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'available';
-- reservations.source: online (website) or walkin (created by staff). Status values: pending, approved, checked_in, checked_out, cancelled, rejected
ALTER TABLE reservations ADD COLUMN source VARCHAR(10) NOT NULL DEFAULT 'online';
-- reservation_extras: scheduling status of each add-on (requested, scheduled, done, cancelled)
ALTER TABLE reservation_extras ADD COLUMN status VARCHAR(12) NOT NULL DEFAULT 'requested', ADD COLUMN scheduled_at DATETIME NULL, ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;
-- extras: description, picture and an on/off switch for the price list
ALTER TABLE extras ADD COLUMN description TEXT NULL, ADD COLUMN image VARCHAR(100) NULL, ADD COLUMN active TINYINT NOT NULL DEFAULT 1;
-- reservation_transport: quote_status = pending (requested), arranged, declined, cancelled; fee quoted by the front desk
ALTER TABLE reservation_transport ADD COLUMN quote_amount DECIMAL(10,2) NULL, ADD COLUMN admin_note VARCHAR(200) NULL, ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;
-- staff: contact email, status and hire date
ALTER TABLE staff ADD COLUMN email VARCHAR(100) NULL, ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active', ADD COLUMN hired_on DATE NULL;
-- housekeeping: cleaning tasks (status open / done)
ALTER TABLE housekeeping ADD COLUMN notes VARCHAR(255) NULL, ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;
-- chat_threads / chat_messages: live customer support chat (Admin > Messages)
CREATE TABLE IF NOT EXISTS chat_threads (id INT AUTO_INCREMENT PRIMARY KEY, guest_name VARCHAR(100), guest_email VARCHAR(100), status VARCHAR(10) NOT NULL DEFAULT 'open', created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, last_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS chat_messages (id INT AUTO_INCREMENT PRIMARY KEY, thread_id INT NOT NULL, sender VARCHAR(10) NOT NULL, body TEXT, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (thread_id) REFERENCES chat_threads(id));


-- ===== v4 additions (two-way support chat, staff e-mail login, 9-item Extras page) =====
-- (includes/schema.php also applies these to an older database and renames/adds the extras on first page load)
ALTER TABLE chat_threads ADD COLUMN token VARCHAR(40) NULL;
ALTER TABLE chat_messages ADD COLUMN staff_name VARCHAR(60) NULL;
ALTER TABLE admins ADD COLUMN email VARCHAR(100) NULL;
ALTER TABLE extras ADD COLUMN max_qty INT NULL;

-- ===== v5 additions (optional flight / bus / trip number on transport requests) =====
ALTER TABLE reservation_transport ADD COLUMN trip_no VARCHAR(40) NULL;

-- ===== v6 + v10 (Guest Ratings & Feedback, verified reviews) =====
-- reviews: a guest can review a booking ONCE. The review form checks booking_ref + email against reservations/guests and that the
-- booking is approved / checked_in / checked_out. Clean, verified reviews are saved as 'Approved' (live at once with a "Verified Guest"
-- badge); a review with possible profanity is saved as 'Pending' for staff. Staff can set Approved / Hidden, feature a review,
-- reply publicly (admin_reply + replied_at) or delete spam in Admin > Reviews.
-- (includes/schema.php creates / upgrades the same table on first page load; database/reviews_update.sql has the ALTER statements.)
CREATE TABLE IF NOT EXISTS reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_ref VARCHAR(20) NOT NULL,
  guest_name VARCHAR(100) NOT NULL,
  guest_email VARCHAR(100) NOT NULL,
  experience_type VARCHAR(60) NOT NULL DEFAULT 'Room Stay',   -- Room Stay, Events Place, Spa & Extras, Transport, Other: ...
  rating TINYINT UNSIGNED NOT NULL,                           -- 1 to 5 stars
  comment TEXT NOT NULL,
  photo VARCHAR(150) NULL,                                    -- optional uploaded picture (file name in uploads/reviews/)
  admin_reply TEXT NULL,                                      -- public reply from the hotel, shown under the review
  replied_at TIMESTAMP NULL DEFAULT NULL,
  status ENUM('Pending','Approved','Hidden') NOT NULL DEFAULT 'Pending',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_reviews_booking (booking_ref),
  KEY idx_reviews_public (status, is_featured, created_at),
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
);

-- a sample review so the public section is not empty on first load (SAMPLE-1 is not a real booking; delete it in Admin > Reviews whenever you like)
INSERT INTO reviews (booking_ref, guest_name, guest_email, experience_type, rating, status, is_featured, comment, created_at) VALUES
('SAMPLE-1','Rafael Mendoza','rafael.mendoza@example.com','Events Place',5,'Approved',0,'We booked the hall for my parents 40th anniversary dinner. The reservation was straightforward, the downpayment was verified quickly, and on the day the team was calm, warm and ahead of every request.',DATE_SUB(NOW(), INTERVAL 51 DAY));


-- ===== v14: refunds, cancellation date, fixed-rate transport terminals =====
-- refunds: money returned to a guest. Cancelling less than 3 days before check-in is non-refundable (policy), so the Staff Portal
-- only offers a refund when the cancellation was made 3 days or more before check-in (or the reservation was rejected).
CREATE TABLE IF NOT EXISTS refunds (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL, method VARCHAR(30) NOT NULL DEFAULT 'Cash', reference_no VARCHAR(50) NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id));
-- cancelled_at: the refund window is counted from the day the reservation was cancelled
ALTER TABLE reservations ADD COLUMN cancelled_at DATETIME NULL;
-- transport: one fixed rate per terminal (same for pickups and drop-offs), edited in Staff Portal > Transport > Terminals & rates
CREATE TABLE IF NOT EXISTS transport_terminals (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, price DECIMAL(10,2) NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0);
ALTER TABLE reservation_transport ADD COLUMN terminal_id INT NULL;
INSERT INTO transport_terminals (name, price, sort_order) VALUES ('Bus terminal', 1500, 1), ('Port / pier', 2000, 2), ('Airport', 3500, 3);

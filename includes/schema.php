<?php
// Brings an OLDER database (created before v2) up to date. On a fresh database the SQL file already
// contains these changes, so this exits after one cheap query.
function ensure_schema($conn) {
    $r = mysqli_query($conn, "SHOW TABLES LIKE 'reservation_transport'");
    if (mysqli_num_rows($r) > 0) { ensure_schema_v3($conn); return; }
    $has = function ($table, $col) use ($conn) {
        $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND COLUMN_NAME='$col'");
        return mysqli_num_rows($q) > 0;
    };
    try {
        if (!$has("guests", "address")) { mysqli_query($conn, "ALTER TABLE guests ADD COLUMN address VARCHAR(255) NULL"); }
        if (!$has("reservations", "special_requests")) { mysqli_query($conn, "ALTER TABLE reservations ADD COLUMN special_requests TEXT NULL"); }
        if (!$has("reservations", "payment_plan")) { mysqli_query($conn, "ALTER TABLE reservations ADD COLUMN payment_plan TINYINT NOT NULL DEFAULT 50"); }
        if (!$has("reservations", "booking_type")) { mysqli_query($conn, "ALTER TABLE reservations ADD COLUMN booking_type VARCHAR(10) NOT NULL DEFAULT 'stay'"); }
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS reservation_rooms (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, room_id INT NOT NULL, check_in DATE NOT NULL, check_out DATE NOT NULL, guests_count INT NOT NULL, line_total DECIMAL(10,2) NOT NULL, FOREIGN KEY (reservation_id) REFERENCES reservations(id), FOREIGN KEY (room_id) REFERENCES rooms(id))");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS reservation_transport (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, kind VARCHAR(10) NOT NULL, location VARCHAR(150), travel_date DATE, travel_time VARCHAR(10), passengers INT, quote_status VARCHAR(20) DEFAULT 'pending', FOREIGN KEY (reservation_id) REFERENCES reservations(id))");
        foreach (array(array("Celebration Setup", "Romantic Candlelight Dinner", 3500), array("Stay Upgrades", "Late Check-out (until 3:00 PM)", 1000)) as $x) {
            $c = mysqli_prepare($conn, "SELECT id FROM extras WHERE name=?"); mysqli_stmt_bind_param($c, "s", $x[1]); mysqli_stmt_execute($c);
            if (mysqli_num_rows(mysqli_stmt_get_result($c)) == 0) {
                $i = mysqli_prepare($conn, "INSERT INTO extras (category,name,price,rule,needs_note) VALUES (?,?,?,'once',0)");
                mysqli_stmt_bind_param($i, "ssd", $x[0], $x[1], $x[2]); mysqli_stmt_execute($i);
            }
        }
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v3($conn);
}

// ---------- v3: admin portal (settings, unit status, extras scheduling, transport quotes, staff details, chat) ----------
// Safe to run on a fresh database AND on an older one: every step checks first. A marker row in `settings`
// makes later requests exit after one cheap query.
function ensure_schema_v3($conn) {
    $t = mysqli_query($conn, "SHOW TABLES LIKE 'settings'");
    if (mysqli_num_rows($t) > 0) {
        $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v3'");
        if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v4($conn); return; }
    }
    $has = function ($table, $col) use ($conn) {
        $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND COLUMN_NAME='$col'");
        return mysqli_num_rows($q) > 0;
    };
    $add = function ($table, $col, $def) use ($conn, $has) {
        if (!$has($table, $col)) { mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN `$col` $def"); }
    };
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS settings (k VARCHAR(60) PRIMARY KEY, v TEXT)");
        $add("hotel_info", "tagline", "VARCHAR(160) NULL");
        $add("rooms", "status", "VARCHAR(20) NOT NULL DEFAULT 'available'");
        $add("reservations", "source", "VARCHAR(10) NOT NULL DEFAULT 'online'");
        $add("reservation_extras", "status", "VARCHAR(12) NOT NULL DEFAULT 'requested'");
        $add("reservation_extras", "scheduled_at", "DATETIME NULL");
        $add("reservation_extras", "created_at", "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
        $add("extras", "description", "TEXT NULL");
        $add("extras", "image", "VARCHAR(100) NULL");
        $add("extras", "active", "TINYINT NOT NULL DEFAULT 1");
        $add("reservation_transport", "quote_amount", "DECIMAL(10,2) NULL");
        $add("reservation_transport", "admin_note", "VARCHAR(200) NULL");
        $add("reservation_transport", "created_at", "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
        $add("staff", "email", "VARCHAR(100) NULL");
        $add("staff", "status", "VARCHAR(20) NOT NULL DEFAULT 'active'");
        $add("staff", "hired_on", "DATE NULL");
        $add("housekeeping", "notes", "VARCHAR(255) NULL");
        $add("housekeeping", "created_at", "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS chat_threads (id INT AUTO_INCREMENT PRIMARY KEY, guest_name VARCHAR(100), guest_email VARCHAR(100), status VARCHAR(10) NOT NULL DEFAULT 'open', created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, last_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP)");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS chat_messages (id INT AUTO_INCREMENT PRIMARY KEY, thread_id INT NOT NULL, sender VARCHAR(10) NOT NULL, body TEXT, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (thread_id) REFERENCES chat_threads(id))");
        // ---- default values (INSERT IGNORE = never overwrite what the admin already saved) ----
        $defaults = array(
            "downpayment_percent" => "50",
            "gcash_name" => "Bella Vista Hotel & Events Place", "gcash_number" => "0917 123 4567",
            "maya_name" => "Bella Vista Hotel & Events Place", "maya_number" => "0918 765 4321",
            "bank_name" => "BDO Bank Transfer", "bank_account_name" => "Bella Vista Hotel & Events Place", "bank_account_number" => "0012 3456 7890",
            "policies" => "Booking Confirmation & Downpayment\nA downpayment is required to secure and confirm any reservation. The remaining balance must be settled upon check-in.\n\nCancellation Policy\nCancellations made less than 3 days prior to the check-in date are strictly non-refundable.\n\nDamage Policy\nGuests shall be held liable and billed for any damage or loss caused to hotel property, furniture, or fixtures during their stay.\n\nNo Smoking Policy\nSmoking is strictly prohibited inside all guest rooms. A fine of ₱2,000 will be charged for violations.\n\nQuiet Hours\nNoise and loud activities must be kept to a minimum after 10:00 PM around the accommodation areas to ensure the peace and comfort of all guests."
        );
        foreach ($defaults as $k => $v) {
            $i = mysqli_prepare($conn, "INSERT IGNORE INTO settings (k, v) VALUES (?, ?)"); mysqli_stmt_bind_param($i, "ss", $k, $v); mysqli_stmt_execute($i);
        }
        mysqli_query($conn, "UPDATE hotel_info SET tagline='An eco-chic boutique hotel and events destination at the scenic foothills of the mountains.' WHERE tagline IS NULL");
        // extras: reuse the pictures/descriptions the customer Extras page already knows about
        $img = array("Mountain Hilot Massage" => "hilot-massage.jpg", "Couples Aromatherapy" => "couples-spa.jpg", "Filipino Breakfast Buffet" => "breakfast-buffet.jpg", "Boodle Fight Feast" => "restau.jpg", "Event Catering Package" => "breakfast-buffet.jpg",
            "Anniversary/Birthday Room Decoration" => "celebration-setup.jpg", "Romantic Candlelight Dinner" => "candlelight-dinner.jpg", "Late Check-out (until 3:00 PM)" => "late-checkout.jpg");
        foreach ($img as $name => $file) {
            $u = mysqli_prepare($conn, "UPDATE extras SET image=? WHERE name=? AND image IS NULL"); mysqli_stmt_bind_param($u, "ss", $file, $name); mysqli_stmt_execute($u);
        }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v3', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v4($conn);
}

// ---------- v4: two-way support chat, staff login by e-mail, 9-item Extras page ----------
// Same idea as v3: one cheap marker query on every request once it has run.
function ensure_schema_v4($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v4'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v5($conn); return; }
    $has = function ($table, $col) use ($conn) {
        $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND COLUMN_NAME='$col'");
        return mysqli_num_rows($q) > 0;
    };
    $add = function ($table, $col, $def) use ($conn, $has) {
        if (!$has($table, $col)) { mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN `$col` $def"); }
    };
    try {
        $add("chat_threads", "token", "VARCHAR(40) NULL");          // secret that ties a browser session to its own thread
        $add("chat_messages", "staff_name", "VARCHAR(60) NULL");   // which staff member replied
        $add("admins", "email", "VARCHAR(100) NULL");               // staff sign in with e-mail (username still works)
        $add("extras", "max_qty", "INT NULL");                      // hard cap on quantity (Event Catering = 5)
        mysqli_query($conn, "UPDATE admins SET email=(SELECT email FROM hotel_info WHERE id=1) WHERE email IS NULL AND username='admin'");
        // exact names used on the Extras page
        foreach (array("Mountain Hilot Massage" => "Hilot Massage", "Couples Aromatherapy" => "Couples Spa Ritual", "Filipino Breakfast Buffet" => "Breakfast Buffet", "Late Check-out (until 3:00 PM)" => "Late Check-out") as $old => $new) {
            $u = mysqli_prepare($conn, "UPDATE extras SET name=? WHERE name=?"); mysqli_stmt_bind_param($u, "ss", $new, $old); mysqli_stmt_execute($u);
        }
        mysqli_query($conn, "UPDATE extras SET price=1000, rule='person', max_qty=NULL WHERE name='Boodle Fight Feast'");
        mysqli_query($conn, "UPDATE extras SET price=6000, rule='once', max_qty=NULL WHERE name='Event Catering Package'");
        $w = mysqli_query($conn, "SELECT id FROM extras WHERE name='Sunset Wine & Cheese Basket'");
        if (mysqli_num_rows($w) == 0) { mysqli_query($conn, "INSERT INTO extras (category,name,price,rule,needs_note) VALUES ('Food & Dining','Sunset Wine & Cheese Basket',1800,'once',0)"); }
        $info = array(
            "Hilot Massage" => array("hilot-massage.jpg", "A traditional Filipino hilot massage to melt away travel aches. Priced per person."),
            "Breakfast Buffet" => array("breakfast-buffet.jpg", "Silog, fresh fruit, pandesal and brewed coffee. Priced per person, per night of your stay."),
            "Couples Spa Ritual" => array("couples-spa.jpg", "A relaxing side-by-side aromatherapy ritual for two. Fixed rate."),
            "Late Check-out" => array("late-checkout.jpg", "Sleep in and leave at 3:00 PM instead of 12:00 NN, subject to availability. Fixed rate per room."),
            "Anniversary/Birthday Room Decoration" => array("celebration-setup.jpg", "Balloons, petals and a message banner to surprise someone special. Fixed rate per room."),
            "Romantic Candlelight Dinner" => array("candlelight-dinner.jpg", "A candlelit dinner for two in the garden, with a set menu and a bottle of wine."),
            "Boodle Fight Feast" => array("restau.jpg", "A shared feast laid out on banana leaves for the whole group. Priced per guest."),
            "Event Catering Package" => array("breakfast-buffet.jpg", "Catering for your event hall booking at one fixed rate. Ask the front desk to tailor the menu."),
            "Sunset Wine & Cheese Basket" => array("pool.jpg", "A curated selection of fine wine and artisan cheeses served at sunset.")
        );
        foreach ($info as $name => $v) {
            $u = mysqli_prepare($conn, "UPDATE extras SET image=IF(image IS NULL OR image='', ?, image), description=IF(description IS NULL OR description='', ?, description) WHERE name=?");
            mysqli_stmt_bind_param($u, "sss", $v[0], $v[1], $name); mysqli_stmt_execute($u);
        }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v4', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v5($conn);
}
// ---------- v5: optional flight / bus / trip number on transport requests ----------
function ensure_schema_v5($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v5'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v6($conn); return; }
    try {
        $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservation_transport' AND COLUMN_NAME='trip_no'");
        if (mysqli_num_rows($q) == 0) { mysqli_query($conn, "ALTER TABLE reservation_transport ADD COLUMN trip_no VARCHAR(40) NULL"); }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v5', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v6($conn);
}

// ---------- v6: Guest Ratings & Feedback (table `reviews` + a few sample approved reviews) ----------
// Same text as database/bella_vista_hotel.sql. Samples are only added to an EMPTY table, and only once (marker row in `settings`),
// so deleting them in Admin > Reviews is permanent.
function ensure_schema_v6($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v6'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v7($conn); return; }
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS reviews (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_ref VARCHAR(20) NOT NULL,
            guest_name VARCHAR(100) NOT NULL,
            guest_email VARCHAR(100) NOT NULL,
            experience_type VARCHAR(30) NOT NULL DEFAULT 'Room Stay',
            rating TINYINT UNSIGNED NOT NULL,
            comment TEXT NOT NULL,
            photo VARCHAR(150) NULL,
            admin_reply TEXT NULL,
            replied_at TIMESTAMP NULL DEFAULT NULL,
            status ENUM('Pending','Approved','Hidden') NOT NULL DEFAULT 'Pending',
            is_featured TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_reviews_booking (booking_ref),
            KEY idx_reviews_public (status, is_featured, created_at),
            CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
        )");
        $n = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM reviews"));
        if ((int)$n[0] == 0) {
            // name, email, experience, rating, status, featured, days ago, review
            $samples = array(
                array("Maricel Dela Cruz", "maricel.delacruz@example.com", "Room Stay", 5, "Approved", 1, 3, "We came up for a quiet anniversary weekend and left completely restored. Waking up to mountain mist from our balcony, a warm Filipino breakfast, and a team who remembered our names by the second morning. This is the kind of hospitality you cannot fake."),
                array("Joaquin Santos", "joaquin.santos@example.com", "Events Place", 5, "Approved", 1, 9, "We held our intimate 35-guest wedding lunch in the Event Hall and the garden beside it. The space felt elegant without being stiff, and the staff handled every small detail so we could simply enjoy our families. Several guests asked when they could book their own celebration here."),
                array("Theresa Ann Villanueva", "theresa.villanueva@example.com", "Spa & Extras", 5, "Approved", 0, 16, "The couples spa ritual was the highlight of our stay. Unhurried, fragrant and genuinely calming. Add the sunset wine and cheese basket and you have a perfect evening."),
                array("Paolo Reyes", "paolo.reyes@example.com", "Transport", 5, "Approved", 0, 24, "Our pickup was arranged with a clear quote before anything was charged, and the driver was waiting with a name card despite our late arrival. A small thing, but it set the tone for the whole trip."),
                array("Kristine Mae Aquino", "kristine.aquino@example.com", "Room Stay", 4, "Approved", 0, 38, "The Family Room comfortably fit all five of us, and the kids practically lived at the pool. The beds were wonderfully comfortable. The garden wifi was a little slow in the evenings, but honestly that made it easier to put our phones down."),
                array("Rafael Mendoza", "rafael.mendoza@example.com", "Events Place", 5, "Approved", 0, 51, "We booked the hall for my parents 40th anniversary dinner. The reservation was straightforward, the downpayment was verified quickly, and on the day the team was calm, warm and ahead of every request."),
                array("Angelica Ramos", "angelica.ramos@example.com", "Room Stay", 5, "Approved", 0, 67, "The quietest nights I have had in years, tucked at the foothills. The Standard Room was spotless and thoughtfully styled, and the late check-out gave us a slow Sunday morning. Already planning our return."),
                array("Benedict Lim", "benedict.lim@example.com", "Spa & Extras", 5, "Approved", 0, 90, "A traditional hilot massage after a long drive up the mountain. The therapist was skilled and kind, and the breakfast buffet the next morning, silog, fresh fruit and strong coffee, was the best part of our weekend."),
                array("Elena Garcia", "elena.garcia@example.com", "Room Stay", 5, "Pending", 0, 1, "Such a warm welcome from everyone at the front desk. Our room was lovely and the view at sunrise was unforgettable.")
            );
            $k = 0;
            foreach ($samples as $s) {
                $i = mysqli_prepare($conn, "INSERT INTO reviews (booking_ref, guest_name, guest_email, experience_type, rating, status, is_featured, comment, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? DAY))");
                $ref = "SAMPLE-" . (++$k);   // placeholder: the sample reviews are not tied to a real booking
                mysqli_stmt_bind_param($i, "ssssisisi", $ref, $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[7], $s[6]);
                mysqli_stmt_execute($i);
            }
        }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v6', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v7($conn);
}

// ---------- v7: room details editable in Admin > Rooms (capacity label, full description, features) ----------
function ensure_schema_v7($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v7'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v8($conn); return; }
    try {
        $has = function ($table, $col) use ($conn) {
            $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND COLUMN_NAME='$col'");
            return mysqli_num_rows($q) > 0;
        };
        if (!$has("room_types", "capacity_label")) { mysqli_query($conn, "ALTER TABLE room_types ADD COLUMN capacity_label VARCHAR(60) NULL"); }
        if (!$has("room_types", "full_description")) { mysqli_query($conn, "ALTER TABLE room_types ADD COLUMN full_description TEXT NULL"); }
        if (!$has("room_types", "features")) { mysqli_query($conn, "ALTER TABLE room_types ADD COLUMN features TEXT NULL"); }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v7', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v8($conn);
}

// ---------- v8: photos managed in the staff portal, fixed-rate event catering, longer "Other" review/event types ----------
function ensure_schema_v8($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v8'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v9($conn); return; }
    try {
        require_once __DIR__ . "/photos.php";
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS site_photos (id INT AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(20) NOT NULL, ref_id INT NOT NULL DEFAULT 0, file VARCHAR(120) NOT NULL, caption VARCHAR(80) NULL, sort_order INT NOT NULL DEFAULT 0, KEY k_scope (scope, ref_id, sort_order))");
        // the pictures that shipped with the site become editable rows (one list per room unit)
        $map = bv_unit_photos(); $rq = mysqli_query($conn, "SELECT id, room_name FROM rooms");
        while ($rq && ($r = mysqli_fetch_assoc($rq))) {
            $has = mysqli_query($conn, "SELECT 1 FROM site_photos WHERE scope='room' AND ref_id=" . (int)$r["id"] . " LIMIT 1");
            if (mysqli_num_rows($has) == 0 && isset($map[$r["room_name"]])) {
                foreach ($map[$r["room_name"]] as $i => $file) { $st = mysqli_prepare($conn, "INSERT INTO site_photos (scope, ref_id, file, sort_order) VALUES ('room', ?, ?, ?)"); $rid = (int)$r["id"]; mysqli_stmt_bind_param($st, "isi", $rid, $file, $i); mysqli_stmt_execute($st); }
            }
        }
        $has = mysqli_query($conn, "SELECT 1 FROM site_photos WHERE scope='event' LIMIT 1");
        if (mysqli_num_rows($has) == 0) {
            foreach (array(array("function_hall1.jpg", "Weddings"), array("event-debut.jpg", "Debuts"), array("event-birthday.jpg", "Birthdays & anniversaries"), array("event-corporate.jpg", "Corporate events"), array("event-seminar.jpg", "Seminars & meetings"), array("event-reunion.jpg", "Reunions")) as $i => $ph) {
                $st = mysqli_prepare($conn, "INSERT INTO site_photos (scope, ref_id, file, caption, sort_order) VALUES ('event', 0, ?, ?, ?)"); mysqli_stmt_bind_param($st, "ssi", $ph[0], $ph[1], $i); mysqli_stmt_execute($st);
            }
        }
        // Event Catering Package is now ONE fixed rate for the whole event (no per-guest quantity)
        mysqli_query($conn, "UPDATE extras SET rule='once', price=6000, max_qty=NULL, description='Catering for your event hall booking at one fixed rate. Ask the front desk to tailor the menu.' WHERE name='Event Catering Package'");
        mysqli_query($conn, "ALTER TABLE reviews MODIFY experience_type VARCHAR(60) NOT NULL DEFAULT 'Room Stay'");
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v8', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v9($conn);
}

// ---------- v9: the staff sign-in email becomes adminbellavista2021@gmail.com (change it later in Admin > Settings) ----------
function ensure_schema_v9($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v9'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v10($conn); return; }
    try {
        $a = mysqli_query($conn, "SELECT id FROM admins ORDER BY id LIMIT 1");
        if ($a && ($row = mysqli_fetch_assoc($a))) {   // only once an admin exists; a brand-new install gets this email when the first admin is created
            $st = mysqli_prepare($conn, "UPDATE admins SET email='adminbellavista2021@gmail.com' WHERE id=?"); $id = (int)$row["id"]; mysqli_stmt_bind_param($st, "i", $id); mysqli_stmt_execute($st);
            mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v9', '1')");
        }
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v10($conn);
}

// ---------- v10: verified guest reviews (photo, public admin reply, booking reference required, one review per booking) ----------
// The same statements are in database/reviews_update.sql if you prefer to run them by hand.
function ensure_schema_v10($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v10'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v11($conn); return; }
    try {
        $has = function ($col) use ($conn) {
            $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reviews' AND COLUMN_NAME='" . $col . "'");
            return $q && mysqli_num_rows($q) > 0;
        };
        if (!$has("photo")) { mysqli_query($conn, "ALTER TABLE reviews ADD COLUMN photo VARCHAR(150) NULL AFTER comment"); }
        if (!$has("admin_reply")) { mysqli_query($conn, "ALTER TABLE reviews ADD COLUMN admin_reply TEXT NULL AFTER photo"); }
        if (!$has("replied_at")) { mysqli_query($conn, "ALTER TABLE reviews ADD COLUMN replied_at TIMESTAMP NULL DEFAULT NULL AFTER admin_reply"); }
        // booking_ref is required now: older rows without one (the sample reviews, early public submissions) get a placeholder first
        mysqli_query($conn, "UPDATE reviews SET booking_ref = CONCAT('NOREF-', id) WHERE booking_ref IS NULL OR booking_ref = ''");
        mysqli_query($conn, "ALTER TABLE reviews MODIFY booking_ref VARCHAR(20) NOT NULL");
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v10', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    // one review per booking, enforced by the database too (skipped quietly if old duplicate rows exist; the PHP check still applies)
    try {
        $ix = mysqli_query($conn, "SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reviews' AND INDEX_NAME='uniq_reviews_booking'");
        if ($ix && mysqli_num_rows($ix) == 0) { mysqli_query($conn, "ALTER TABLE reviews ADD UNIQUE KEY uniq_reviews_booking (booking_ref)"); }
    } catch (Exception $ex) { /* duplicates already in the table: leave the index out */ }
    ensure_schema_v11($conn);
}

// ---------- v11: staff password reset, check-in / check-out time stamps, extra charges at the desk, reason for reject / cancel ----------
// The same statements are in database/v11_update.sql if you prefer to run them by hand.
function ensure_schema_v11($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v11'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v12($conn); return; }
    try {
        $has = function ($table, $col) use ($conn) {
            $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND COLUMN_NAME='$col'");
            return $q && mysqli_num_rows($q) > 0;
        };
        foreach (array("checked_in_at" => "DATETIME NULL", "checked_out_at" => "DATETIME NULL", "status_reason" => "VARCHAR(255) NULL") as $col => $def) {
            if (!$has("reservations", $col)) { mysqli_query($conn, "ALTER TABLE reservations ADD COLUMN `$col` $def"); }
        }
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS reservation_charges (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, label VARCHAR(80) NOT NULL, amount DECIMAL(10,2) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id))");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS admin_resets (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used TINYINT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (token_hash))");
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v11', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v12($conn);
}

// ---------- v12: refunds (money returned to a guest after a cancelled / rejected reservation) ----------
function ensure_schema_v12($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v12'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v13($conn); return; }
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS refunds (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL, method VARCHAR(30) NOT NULL DEFAULT 'Cash', reference_no VARCHAR(50) NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id))");
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v12', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v13($conn);
}

// ---------- v13: verified_at = when staff pressed "Verify payment & approve". Only verified payments count as collected money. ----------
function ensure_schema_v13($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v13'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v14($conn); return; }
    try {
        $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='verified_at'");
        if (!$q || mysqli_num_rows($q) == 0) { mysqli_query($conn, "ALTER TABLE reservations ADD COLUMN verified_at DATETIME NULL"); }
        mysqli_query($conn, "UPDATE reservations SET verified_at = created_at WHERE verified_at IS NULL AND status IN ('approved','checked_in','checked_out','cancelled')");
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v13', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v14($conn);
}

// ---------- v14: refunds table (kept for older databases), cancelled_at (refund window is counted from the day of cancellation),
//            fixed-rate transport terminals ----------
function ensure_schema_v14($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v14'");
    if ($m && mysqli_num_rows($m) > 0) { ensure_schema_v15($conn); return; }
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS refunds (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL, method VARCHAR(30) NOT NULL DEFAULT 'Cash', reference_no VARCHAR(50) NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (reservation_id))");
        $add = function ($table, $col, $def) use ($conn) {
            $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . $table . "' AND COLUMN_NAME='" . $col . "'");
            if (!$q || mysqli_num_rows($q) == 0) { mysqli_query($conn, "ALTER TABLE " . $table . " ADD COLUMN " . $col . " " . $def); }
        };
        $add("reservations", "cancelled_at", "DATETIME NULL");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS transport_terminals (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, price DECIMAL(10,2) NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0)");
        $add("reservation_transport", "terminal_id", "INT NULL");
        $n = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM transport_terminals"));
        if ((int)$n[0] == 0) {   // starter rates: edit them in Staff Portal > Transport > Terminals & rates
            mysqli_query($conn, "INSERT INTO transport_terminals (name, price, sort_order) VALUES ('Bus terminal', 1500, 1), ('Port / pier', 2000, 2), ('Airport', 3500, 3)");
        }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v14', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
    ensure_schema_v15($conn);
}

// ---------- v15: staff roles (superadmin / admin), e-mail approval for sign-in changes, refundable security deposit,
//            online balance payments (guest pays the rest on the Find booking page), housekeeping task type + link to the booking ----------
// The same statements are in database/v15_update.sql if you prefer to run them by hand.
function ensure_schema_v15($conn) {
    $m = mysqli_query($conn, "SELECT 1 FROM settings WHERE k='schema_v15'");
    if ($m && mysqli_num_rows($m) > 0) { return; }
    try {
        $add = function ($table, $col, $def) use ($conn) {
            $q = mysqli_query($conn, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . $table . "' AND COLUMN_NAME='" . $col . "'");
            if (!$q || mysqli_num_rows($q) == 0) { mysqli_query($conn, "ALTER TABLE `" . $table . "` ADD COLUMN `" . $col . "` " . $def); }
        };
        // 1. admin roles. The first account becomes the superadmin when nobody is one yet.
        $add("admins", "role", "VARCHAR(20) NOT NULL DEFAULT 'admin'");
        $add("admins", "active", "TINYINT NOT NULL DEFAULT 1");
        $sa = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM admins WHERE role='superadmin'"));
        if ((int)$sa[0] == 0) {
            $first = mysqli_fetch_row(mysqli_query($conn, "SELECT MIN(id) FROM admins"));
            if ($first && $first[0] !== null) { mysqli_query($conn, "UPDATE admins SET role='superadmin' WHERE id=" . (int)$first[0]); }
        }
        // 2. e-mail approval requests (change sign-in e-mail / password / approval e-mail)
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS admin_approvals (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL, kind VARCHAR(20) NOT NULL, payload TEXT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL, INDEX (token_hash), INDEX (admin_id, status))");
        // 3. security deposit on the reservation
        $add("reservations", "deposit_amount", "DECIMAL(10,2) NOT NULL DEFAULT 0");
        $add("reservations", "deposit_status", "VARCHAR(12) NOT NULL DEFAULT 'none'");
        $add("reservations", "deposit_method", "VARCHAR(30) NULL");
        $add("reservations", "deposit_received_at", "DATETIME NULL");
        $add("reservations", "deposit_deducted", "DECIMAL(10,2) NOT NULL DEFAULT 0");
        $add("reservations", "deposit_reason", "VARCHAR(255) NULL");
        $add("reservations", "deposit_settled_at", "DATETIME NULL");
        $add("reservations", "deposit_refund_method", "VARCHAR(30) NULL");
        $add("reservations", "deposit_refund_ref", "VARCHAR(50) NULL");
        $add("reservations", "deposit_photo", "VARCHAR(120) NULL");
        // 4. balance paid online by the guest, waiting for the front desk to verify
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS pending_payments (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL DEFAULT 0, deposit_part DECIMAL(10,2) NOT NULL DEFAULT 0, method VARCHAR(30) NOT NULL, reference_no VARCHAR(50) NOT NULL, proof_file VARCHAR(120) NULL, status VARCHAR(12) NOT NULL DEFAULT 'pending', note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, reviewed_at DATETIME NULL, INDEX (reservation_id, status))");
        // 5. housekeeping: type of task (cleaning / maintenance) and the booking it came from
        $add("housekeeping", "kind", "VARCHAR(12) NOT NULL DEFAULT 'cleaning'");
        $add("housekeeping", "reservation_id", "INT NULL");
        // 6. staff roles become a fixed list: map the usual free-text spellings onto it
        mysqli_query($conn, "UPDATE staff SET position='Housekeeping' WHERE LOWER(position) LIKE '%housekeep%' OR LOWER(position) LIKE '%house keep%' OR LOWER(position) LIKE '%maid%' OR LOWER(position) LIKE '%cleaner%' OR LOWER(position)='hk'");
        mysqli_query($conn, "UPDATE staff SET position='Front Desk' WHERE LOWER(position) LIKE '%front%' OR LOWER(position) LIKE '%reception%' OR LOWER(position) LIKE '%desk%'");
        mysqli_query($conn, "UPDATE staff SET position='Maintenance' WHERE LOWER(position) LIKE '%maint%' OR LOWER(position) LIKE '%engineer%' OR LOWER(position) LIKE '%repair%'");
        mysqli_query($conn, "UPDATE staff SET position='Manager' WHERE LOWER(position) LIKE '%manager%'");
        // 7. default settings (INSERT IGNORE never overwrites what staff already saved)
        $defaults = array("security_deposit_stay" => "1000", "security_deposit_event" => "3000", "deposit_refund_days" => "3", "approval_email" => "adminbellavista2021@gmail.com", "last_sweep" => "0");
        foreach ($defaults as $k => $v) { $i = mysqli_prepare($conn, "INSERT IGNORE INTO settings (k, v) VALUES (?, ?)"); mysqli_stmt_bind_param($i, "ss", $k, $v); mysqli_stmt_execute($i); }
        // 8. the policy list gets a Security Deposit Policy (only once, only when it is not there yet)
        $p = mysqli_fetch_row(mysqli_query($conn, "SELECT v FROM settings WHERE k='policies'"));
        if ($p && stripos((string)$p[0], "Security Deposit") === false) {
            $txt = rtrim((string)$p[0]) . "\n\nSecurity Deposit Policy\nA refundable security deposit (the amount is shown at checkout) is paid together with your remaining balance before check-in. You do not wait for a room inspection when you check out: our housekeeping team inspects the room after you leave and the deposit is returned within 3 days. Only documented damage or loss is deducted, with the reason explained to you. A guest who does not agree to this policy cannot complete the booking.";
            $u = mysqli_prepare($conn, "UPDATE settings SET v=? WHERE k='policies'"); mysqli_stmt_bind_param($u, "s", $txt); mysqli_stmt_execute($u);
        }
        mysqli_query($conn, "INSERT IGNORE INTO settings (k, v) VALUES ('schema_v15', '1')");
    } catch (Exception $ex) { /* another request is already migrating */ }
}

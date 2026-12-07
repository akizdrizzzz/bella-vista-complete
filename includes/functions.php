<?php
// e() makes text safe to print in HTML (stops script injection)
function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, "UTF-8");
}
// Counts nights between two dates
function count_nights($in, $out) {
    return (strtotime($out) - strtotime($in)) / 86400;
}
// Total = (rate + extra fee x extra guests) x nights
function compute_total($type, $nights, $guests) {
    $extra_guests = max(0, $guests - $type["base_capacity"]);
    return ($type["rate"] + $type["extra_fee"] * $extra_guests) * $nights;
}

// db_query() runs a prepared statement. $types is like "si" (s = text, i = whole number, d = decimal).
// Use it for SELECT, INSERT, UPDATE and DELETE. For SELECT it returns the result rows.
function db_query($conn, $sql, $types = "", $params = array()) {
    $stmt = mysqli_prepare($conn, $sql);
    if ($types != "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

// Price of one add-on: per person x guests, per person per night, or a one-time fee
function extra_price($extra, $nights, $guests) {
    if ($extra["rule"] == "person") { return $extra["price"] * $guests; }
    if ($extra["rule"] == "pn") { return $extra["price"] * $guests * $nights; }
    return $extra["price"];
}
// ---------- v2 helpers ----------
function money($n) { return "₱" . number_format($n); }
function money2($n) { return "₱" . number_format($n, 2); }
function upload_dir() { $d = getenv("UPLOAD_DIR") ? getenv("UPLOAD_DIR") : "/var/www/uploads"; if (!is_dir($d)) { @mkdir($d, 0775, true); } return $d; }

// CSRF protection for every form / API call that changes something
function csrf_token() { if (empty($_SESSION["csrf"])) { $_SESSION["csrf"] = bin2hex(random_bytes(16)); } return $_SESSION["csrf"]; }
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_ok($given) { return is_string($given) && isset($_SESSION["csrf"]) && hash_equals($_SESSION["csrf"], $given); }

// Is this room unit free on these dates? Looks at multi-room bookings AND older single-room bookings.
function room_is_free($conn, $room_id, $in, $out) {
    $st = mysqli_fetch_assoc(db_query($conn, "SELECT status FROM rooms WHERE id=?", "i", array($room_id)));
    if ($st && $st["status"] == "maintenance") { return false; }   // units under maintenance cannot be booked
    $sql = "SELECT 1 FROM reservations r WHERE r.status IN ('pending','approved','checked_in') AND (
      (NOT EXISTS (SELECT 1 FROM reservation_rooms x0 WHERE x0.reservation_id=r.id) AND r.room_id=? AND r.check_in < ? AND r.check_out > ?)
      OR EXISTS (SELECT 1 FROM reservation_rooms x WHERE x.reservation_id=r.id AND x.room_id=? AND x.check_in < ? AND x.check_out > ?)) LIMIT 1";
    $row = mysqli_fetch_assoc(db_query($conn, $sql, "ississ", array($room_id, $out, $in, $room_id, $out, $in)));
    return !$row;
}
// Finds a room unit of this type with no active booking on these dates (or 0 if none). $skip = unit ids to ignore.
function find_free_room($conn, $type_id, $in, $out, $skip = array()) {
    $units = db_query($conn, "SELECT id FROM rooms WHERE room_type_id=? ORDER BY id", "i", array($type_id));
    while ($u = mysqli_fetch_assoc($units)) {
        if (in_array((int)$u["id"], $skip)) { continue; }
        if (room_is_free($conn, (int)$u["id"], $in, $out)) { return (int)$u["id"]; }
    }
    return 0;
}
// Booking reference like BV-261118-K7M2X (letters/digits without look-alikes)
function new_booking_code($conn) {
    $chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
    for ($try = 0; $try < 10; $try++) {
        $s = ""; for ($i = 0; $i < 5; $i++) { $s .= $chars[random_int(0, strlen($chars) - 1)]; }
        $code = "BV-" . date("ymd") . "-" . $s;
        if (!mysqli_fetch_assoc(db_query($conn, "SELECT id FROM reservations WHERE booking_code=?", "s", array($code)))) { return $code; }
    }
    return "BV-" . date("ymd") . "-" . strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
}
// Saves an uploaded proof-of-payment image. Returns array(filename or "", error message or "")
function save_proof($field, $max_bytes = 3000000) {
    if (!isset($_FILES[$field]) || $_FILES[$field]["error"] == UPLOAD_ERR_NO_FILE) { return array("", ""); }
    $f = $_FILES[$field];
    if ($f["error"] == UPLOAD_ERR_INI_SIZE || $f["error"] == UPLOAD_ERR_FORM_SIZE) { return array("", "The image must be smaller than " . round($max_bytes / 1000000) . " MB."); }
    if ($f["error"] != 0) { return array("", "The upload failed. Please try again."); }
    if ($f["size"] > $max_bytes) { return array("", "The image must be smaller than " . round($max_bytes / 1000000) . " MB."); }
    $info = @getimagesize($f["tmp_name"]);
    $ext = array("image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp");
    if (!$info || !isset($ext[$info["mime"]])) { return array("", "Proof must be a JPG, PNG or WEBP image."); }
    $name = bin2hex(random_bytes(8)) . "." . $ext[$info["mime"]];
    if (!move_uploaded_file($f["tmp_name"], upload_dir() . "/" . $name)) { return array("", "Could not save the image."); }
    return array($name, "");
}
function valid_phone($p) { return preg_match('/^[0-9+()\-\s]{7,20}$/', $p) === 1; }
// Guest-facing contact number: a Philippine mobile number = exactly 11 digits starting with 09 (spaces/dashes allowed while typing)
function clean_phone($p) { return preg_replace('/[\s\-]+/', '', (string)$p); }
function valid_ph_mobile($p) { return preg_match('/^09[0-9]{9}$/', clean_phone($p)) === 1; }
function valid_ref($r) { return preg_match('/^[A-Za-z0-9\-\s]{6,40}$/', $r) === 1; }
// Receipt status labels shown to guests
function status_label($s) {
    $l = array("pending" => "PENDING PAYMENT VERIFICATION", "approved" => "CONFIRMED", "checked_in" => "CHECKED IN / BALANCE SETTLED", "checked_out" => "CHECKED OUT", "rejected" => "REJECTED", "cancelled" => "CANCELLED");
    return isset($l[$s]) ? $l[$s] : strtoupper($s);
}
function date_nice($d) { return date("M j, Y", strtotime($d)); }

// ---------- v3 helpers: editable settings (table `settings`) ----------
function setting($conn, $key, $default = "") {
    static $all = null;
    if ($all === null) { $all = array(); $q = mysqli_query($conn, "SELECT k, v FROM settings"); while ($q && ($r = mysqli_fetch_assoc($q))) { $all[$r["k"]] = $r["v"]; } }
    return isset($all[$key]) ? $all[$key] : $default;
}
function set_setting($conn, $key, $value) {
    db_query($conn, "INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v=VALUES(v)", "ss", array($key, $value));
}

// "2-3 guests" style label: what staff typed in Admin > Rooms, otherwise worked out from the capacities
function room_capacity_label($t) {
    $l = trim((string)($t["capacity_label"] ?? "")); if ($l != "") { return $l; }
    $b = (int)$t["base_capacity"]; $m = (int)$t["max_capacity"];
    return $m > $b ? $b . "-" . $m . " guests" : "Up to " . $m . " guests";
}

// ---------- photos managed from the staff portal ----------
// A photo name starting with "u_" was uploaded by staff (kept in the uploads folder, served by /media.php);
// any other name is a file that ships inside assets/images/.
function photo_url($f) {
    $f = (string)$f;
    return strpos($f, "u_") === 0 ? "/media.php?f=" . rawurlencode($f) : "/assets/images/" . $f;
}
// File names of the photos saved for one thing, in order. $scope: "room" (ref = unit id) or "event" (ref = 0)
function site_photo_files($conn, $scope, $ref = 0) {
    $out = array(); $q = db_query($conn, "SELECT file FROM site_photos WHERE scope=? AND ref_id=? ORDER BY sort_order, id", "si", array($scope, (int)$ref));
    while ($r = mysqli_fetch_assoc($q)) { $out[] = $r["file"]; }
    return $out;
}
// Saves one uploaded picture (an entry of $_FILES). Returns array(file name or "", error message or "")
function save_site_photo($f, $max_bytes = 6000000) {
    if (!is_array($f) || $f["error"] == UPLOAD_ERR_NO_FILE) { return array("", ""); }
    if ($f["error"] == UPLOAD_ERR_INI_SIZE || $f["error"] == UPLOAD_ERR_FORM_SIZE || $f["size"] > $max_bytes) { return array("", "Each picture must be smaller than " . round($max_bytes / 1000000) . " MB."); }
    if ($f["error"] != 0) { return array("", "The upload failed. Please try again."); }
    $info = @getimagesize($f["tmp_name"]); $ext = array("image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp");
    if (!$info || !isset($ext[$info["mime"]])) { return array("", "Pictures must be JPG, PNG or WEBP."); }
    $dir = upload_dir() . "/site"; if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $name = "u_" . bin2hex(random_bytes(8)) . "." . $ext[$info["mime"]];
    if (!move_uploaded_file($f["tmp_name"], $dir . "/" . $name)) { return array("", "Could not save the picture."); }
    return array($name, "");
}
// Several pictures from one <input type="file" name="x[]" multiple>. Returns array(list of saved names, list of error messages)
function save_site_photos($field) {
    $saved = array(); $errs = array();
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]["name"])) { return array($saved, $errs); }
    $n = count($_FILES[$field]["name"]);
    for ($i = 0; $i < min($n, 12); $i++) {
        $one = array("name" => $_FILES[$field]["name"][$i], "type" => $_FILES[$field]["type"][$i], "tmp_name" => $_FILES[$field]["tmp_name"][$i], "error" => $_FILES[$field]["error"][$i], "size" => $_FILES[$field]["size"][$i]);
        list($name, $err) = save_site_photo($one);
        if ($name != "") { $saved[] = $name; } elseif ($err != "") { $errs[] = $err; }
    }
    return array($saved, $errs);
}
// Deletes the file of an uploaded picture (pictures shipped with the site are never deleted)
function forget_site_photo($file) {
    if (preg_match('/^u_[a-f0-9]{16}\.(jpg|png|webp)$/', (string)$file)) { @unlink(upload_dir() . "/site/" . $file); }
}

// The hotel profile saved in Admin > Settings (name, phone, email, address ...). Always returns an array.
function hotel_profile($conn) {
    $r = mysqli_query($conn, "SELECT * FROM hotel_info WHERE id=1 LIMIT 1"); $h = $r ? mysqli_fetch_assoc($r) : null;
    return is_array($h) ? $h : array("hotel_name" => "Bella Vista Hotel & Events Place", "phone" => "", "email" => "", "address" => "");
}

// GCash / Maya / bank details guests pay to, taken from Admin > Settings (with the uploaded real QR image, if any).
// Each entry: array(account number, account name, title, QR image url or "")
function payment_accounts($conn) {
    $hotel = "Bella Vista Hotel & Events Place";
    $s = function ($k, $d) use ($conn) { $v = trim((string)setting($conn, $k, "")); return $v != "" ? $v : $d; };
    $qr = function ($k) use ($conn) { $v = trim((string)setting($conn, $k, "")); return $v != "" ? photo_url($v) : ""; };
    return array(
        "GCash" => array($s("gcash_number", "0917 123 4567"), $s("gcash_name", $hotel), "GCash", $qr("gcash_qr")),
        "Maya" => array($s("maya_number", "0918 765 4321"), $s("maya_name", $hotel), "Maya", $qr("maya_qr")),
        "Bank" => array($s("bank_account_number", "0012 3456 7890"), $s("bank_account_name", $hotel), $s("bank_name", "BDO Bank Transfer"), $qr("bank_qr")));
}


// The Bella Vista logo mark: the arch with the sun by day. In dark mode CSS swaps the sun for a moon and stars (see assets/css/dark.css).
// Inline SVG so the colours can change with the theme; every copy gets its own ids so several logos can share a page.
function bv_logo($h = 44) {
    static $n = 0; $n++; $id = "bvl" . $n; $h = (int)$h; $w = round($h * 220 / 270, 1);
    return '<svg class="bvlogo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 220 270" width="'.$w.'" height="'.$h.'" role="img" aria-label="Bella Vista"><defs><clipPath id="'.$id.'a"><path d="M48 262V100A62 62 0 0 1 172 100V262Z"/></clipPath><radialGradient id="'.$id.'m"><stop offset="0" stop-color="#FFF8E1"/><stop offset="1" stop-color="#D9C48A"/></radialGradient><radialGradient id="'.$id.'s"><stop offset="0" stop-color="#F3D58A"/><stop offset="1" stop-color="#C9983F"/></radialGradient></defs>
<g clip-path="url(#'.$id.'a)"><g class="lg-sun"><circle cx="118" cy="98" r="17" fill="url(#'.$id.'s)"/><g stroke="#D4A359" stroke-width="1" stroke-linecap="round"><line x1="95.2" y1="94.8" x2="74.4" y2="91.9"/><line x1="95.8" y1="92.1" x2="83.2" y2="88.8"/><line x1="96.6" y1="89.5" x2="77.1" y2="81.8"/><line x1="97.8" y1="87.0" x2="86.4" y2="80.8"/><line x1="99.2" y1="84.7" x2="82.1" y2="72.6"/><line x1="101.0" y1="82.6" x2="91.3" y2="73.8"/><line x1="102.9" y1="80.6" x2="89.1" y2="64.8"/><line x1="105.1" y1="79.0" x2="97.8" y2="68.2"/><line x1="107.4" y1="77.6" x2="97.8" y2="58.9"/><line x1="109.9" y1="76.5" x2="105.4" y2="64.3"/><line x1="112.6" y1="75.7" x2="107.6" y2="55.2"/><line x1="115.3" y1="75.2" x2="113.7" y2="62.3"/><line x1="118.0" y1="75.0" x2="118.0" y2="54.0"/><line x1="120.7" y1="75.2" x2="122.3" y2="62.3"/><line x1="123.4" y1="75.7" x2="128.4" y2="55.2"/><line x1="126.1" y1="76.5" x2="130.6" y2="64.3"/><line x1="128.6" y1="77.6" x2="138.2" y2="58.9"/><line x1="130.9" y1="79.0" x2="138.2" y2="68.2"/><line x1="133.1" y1="80.6" x2="146.9" y2="64.8"/><line x1="135.0" y1="82.6" x2="144.7" y2="73.8"/><line x1="136.8" y1="84.7" x2="153.9" y2="72.6"/><line x1="138.2" y1="87.0" x2="149.6" y2="80.8"/><line x1="139.4" y1="89.5" x2="158.9" y2="81.8"/><line x1="140.2" y1="92.1" x2="152.8" y2="88.8"/><line x1="140.8" y1="94.8" x2="161.6" y2="91.9"/></g></g><g class="lg-moon"><circle cx="118" cy="98" r="27" fill="#F3EBCB" opacity=".10"/><path transform="rotate(-24 118 98)" d="M118 81A17 17 0 0 0 118 115A30 30 0 0 1 118 81Z" fill="url(#'.$id.'m)"/><g fill="#F3E3B0"><circle cx="82" cy="80" r="1.5"/><circle cx="150" cy="70" r="1.3"/><circle cx="98" cy="60" r="1.1"/><circle cx="141" cy="100" r="1.2"/><circle cx="70" cy="102" r="1"/><circle cx="128" cy="58" r="1"/><circle cx="156" cy="88" r=".9"/></g></g>
<path d="M48 175L84 128 106 108 130 134 150 124 172 150V262H48Z" fill="#2A6B4A"/><path d="M106 108L130 134 112 150 98 135Z" fill="#3C8660"/><path d="M106 108L98 135 112 150 84 172 84 128Z" fill="#1D5238"/>
<path d="M48 195L78 160 104 178 134 150 172 182V262H48Z" fill="#1A4A32"/><path d="M134 150L172 182 150 186 128 168Z" fill="#276044"/>
<path d="M96 178C112 190 92 204 108 216 120 226 100 236 112 262H150C138 240 150 232 132 220 118 210 128 196 112 184Z" fill="#D8B05A"/><path d="M104 200C112 208 108 214 112 220M118 232C124 238 120 244 124 252" stroke="#F1D793" stroke-width="1.2" fill="none" stroke-linecap="round"/>
<g fill="#0E3322"><path d="M48 262V222C60 214 70 224 82 226 92 230 96 244 104 262Z"/><path d="M172 262V226C160 216 148 224 140 232 132 240 134 252 130 262Z"/><circle cx="62" cy="226" r="10"/><circle cx="76" cy="232" r="9"/><circle cx="158" cy="228" r="10"/><circle cx="146" cy="238" r="9"/></g></g>
<path d="M40 262V100A70 70 0 0 1 180 100V262" fill="none" stroke="#D4A359" stroke-width="2.4"/><path d="M48 262V100A62 62 0 0 1 172 100V262" fill="none" stroke="#D4A359" stroke-width="1"/>
<path d="M52 258C20 210 24 140 70 52 80 34 96 24 112 22" fill="none" stroke="#1F5A3E" stroke-width="2" stroke-linecap="round"/><g fill="#1F5A3E" stroke="#D4A359" stroke-width=".6"><g transform="translate(40 240) rotate(-120) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(30 214) rotate(-20) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(31 192) rotate(-150) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(28 168) rotate(-35) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(34 146) rotate(-160) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(38 124) rotate(-40) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(46 100) rotate(-165) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(54 78) rotate(-45) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(64 58) rotate(-170) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(76 42) rotate(-55) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g><g transform="translate(92 30) rotate(-10) scale(.85)"><path d="M0 0C5-9 19-10 28 0C19 10 5 9 0 0Z"/><path d="M2 0H22" stroke="#D4A359" stroke-width=".5" fill="none"/></g></g></svg>';
}

// The light / dark switch button (website nav and staff portal header). assets/js/theme.js does the work.
function bv_theme_btn($cls = "") {
    return '<button type="button" class="themebtn ' . e($cls) . '" data-theme-toggle aria-label="Switch to dark mode" title="Dark mode" aria-pressed="false">'
        . '<svg class="ti-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>'
        . '<svg class="ti-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg></button>';
}
// <head> tags shared by every page: favicon + the theme script (must run before the page paints)
function bv_head_tags() {
    return '<meta name="theme-color" content="#14281D"><meta name="color-scheme" content="light dark"><link rel="icon" type="image/svg+xml" href="/assets/images/logo-mark.svg"><script src="/assets/js/theme.js?v=' . (int)@filemtime(__DIR__ . "/../assets/js/theme.js") . '"></script>';
}

// Collected money = payments of reservations whose payment was verified ("Verify payment & approve").
// A payment still waiting for verification, or on a rejected reservation, is NOT collected yet.
function sql_collected_from() { return "payments p JOIN reservations r ON r.id=p.reservation_id AND r.verified_at IS NOT NULL"; }
function sql_collected_date() { return "GREATEST(p.paid_at, r.verified_at)"; }

// v15 helpers: roles, e-mail approval, security deposit, online balance payment, auto check-in
require_once __DIR__ . "/ops.php";

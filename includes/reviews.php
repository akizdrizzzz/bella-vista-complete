<?php
// Guest Ratings & Feedback: helpers shared by the home page, the booking lookup, the public API (api/reviews.php) and the staff portal.
// Table: `reviews` (see database/bella_vista_hotel.sql; includes/schema.php creates / upgrades it, ALTER statements in database/reviews_update.sql).
// A guest can review a booking ONCE, and only with the booking reference + the email on that booking (verified against reservations + guests).
// A clean, verified review is saved as 'Approved' and is live at once with a "Verified Guest" badge. The written comment is OPTIONAL (a star rating alone is a valid review).
// Profanity, web links, phone numbers and e-mail addresses are BLOCKED when the guest submits (nothing is saved, the guest is asked to edit and resend).
// Staff in Admin > Reviews only MONITOR: feature, unfeature and reply publicly. There is no Hide or Delete button any more.

function review_experience_types() { return array("Room Stay", "Events Place", "Spa & Extras", "Transport", "Other"); }

// One line of plain text: no control characters, single spaces
function review_clean_line($s) {
    $s = (string)$s;
    if (!mb_check_encoding($s, "UTF-8")) { return ""; }
    $s = preg_replace('/[\x00-\x1F\x7F]+/', " ", $s);
    $s = preg_replace('/\s{2,}/u', " ", $s);
    return trim((string)$s);
}
// Multi-line plain text: unified line breaks, no control characters, at most one blank line in a row
function review_clean_text($s) {
    $s = (string)$s;
    if (!mb_check_encoding($s, "UTF-8")) { return ""; }
    $s = str_replace(array("\r\n", "\r"), "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', "", $s);
    $s = preg_replace('/[ \t]+/', " ", $s);
    $s = preg_replace('/\n{3,}/', "\n\n", $s);
    return trim((string)$s);
}

// Five gold stars filled to an exact amount (4.9 fills 98%). Needs the .stars rule in style.css / admin.css.
function review_stars($rating, $class = "") {
    $r = max(0, min(5, (float)$rating));
    $label = rtrim(rtrim(number_format($r, 1), "0"), ".");
    return '<span class="stars ' . e($class) . '" style="--p:' . round($r / 5 * 100, 1) . '%" role="img" aria-label="' . e($label) . ' out of 5 stars"><span aria-hidden="true">★★★★★</span></span>';
}

// Average + count of APPROVED reviews (what the public sees)
function review_stats($conn) {
    $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n, COALESCE(AVG(rating), 0) AS avg_rating FROM reviews WHERE status='Approved'"));
    return array("count" => (int)$r["n"], "avg" => round((float)$r["avg_rating"], 1));
}
// How many APPROVED reviews gave 5, 4, 3, 2 and 1 stars (for the "Ratings and reviews" bars)
function review_distribution($conn) {
    $d = array(5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0);
    $q = mysqli_query($conn, "SELECT rating, COUNT(*) AS n FROM reviews WHERE status='Approved' GROUP BY rating");
    while ($q && ($x = mysqli_fetch_assoc($q))) { if (isset($d[(int)$x["rating"]])) { $d[(int)$x["rating"]] = (int)$x["n"]; } }
    return $d;
}
// What the public sees beside a review: first name + last initial ("Keishalyn M."). Staff always see the full name.
function review_display_name($name) {
    $parts = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) { return "Guest"; }
    return count($parts) > 1 ? $parts[0] . " " . mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)) . "." : $parts[0];
}
// Placeholder references (sample reviews, reviews that pre-date the required reference) are not real bookings
function review_real_ref($ref) { return $ref != "" && !preg_match('/^(NOREF|SAMPLE)-/', (string)$ref); }

// Public address of an uploaded review photo ("" when there is none). Files live in uploads/reviews/ and are served by media.php.
function review_photo_url($file) {
    return preg_match('/^rev_[a-f0-9]{17}\.(jpg|png|webp)$/', (string)$file) ? "/media.php?f=" . rawurlencode($file) : "";
}

// SQL piece: is this review tied to a real booking (reference AND email match a confirmed / in-house / finished booking)? Used for the badge.
function review_verified_sql() {
    return "EXISTS (SELECT 1 FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.booking_code=rv.booking_ref AND LOWER(g.email)=LOWER(rv.guest_email) AND r.status IN ('approved','checked_in','checked_out'))";
}
// Approved reviews for the home page: featured first, then newest. Each row has verified (1/0), photo, admin_reply and replied_at.
function review_public_list($conn, $limit = 60) {
    $out = array();
    $q = db_query($conn, "SELECT rv.id, rv.guest_name, rv.experience_type, rv.rating, rv.comment, rv.photo, rv.admin_reply, rv.replied_at, rv.is_featured, rv.created_at, " . review_verified_sql() . " AS verified FROM reviews rv WHERE rv.status='Approved' ORDER BY rv.is_featured DESC, rv.created_at DESC, rv.id DESC LIMIT ?", "i", array((int)$limit));
    while ($q && ($r = mysqli_fetch_assoc($q))) { $out[] = $r; }
    return $out;
}

// ---------------- quality check: obvious gibberish is refused ----------------
// Returns "" when the text reads like a real review, otherwise a short message for the guest.
function review_quality_error($text) {
    $msg = "That doesn't look like a real review. Please describe your stay or event in a few words.";
    $t = trim((string)$text);
    if (mb_strlen($t) < 10) { return "Please share a little more, at least 10 characters."; }
    $words = preg_split('/\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY);
    if (count($words) < 2) { return "Please write at least two words so we can understand your review."; }
    if (preg_match('/([\p{L}\p{N}])\1{5,}/u', $t)) { return $msg; }                         // "aaaaaaa", "ssssss"
    $letters = preg_replace('/[^\p{L}]+/u', '', mb_strtolower($t)); $nl = mb_strlen($letters);
    if ($nl < 6) { return $msg; }
    if (preg_match('/(qwer|asdf|zxcv|hjkl|uiop|sdfg|dfgh)/', $letters)) { return $msg; }     // keyboard mashing
    if ($nl >= 8) {
        if (count(array_unique(preg_split('//u', $letters, -1, PREG_SPLIT_NO_EMPTY))) < 5) { return $msg; }   // "abab abab"
        $vowels = preg_match_all('/[aeiou]/u', $letters);
        if ($vowels / $nl < 0.2) { return $msg; }                                             // real English and Tagalog are about 40% vowels
    }
    $nw = 0; $bad = 0; $seen = array();
    foreach ($words as $w) {
        $wl = preg_replace('/[^\p{L}]+/u', '', mb_strtolower($w)); $n = mb_strlen($wl);
        if ($n == 0) { continue; }
        $nw++; $seen[$wl] = true;
        if ($n >= 5 && ($n > 24 || preg_match_all('/[aeiouy]/u', $wl) / $n < 0.12 || preg_match('/[^aeiouy]{6,}/u', $wl))) { $bad++; }
    }
    if ($bad >= 1 && $bad / max(1, $nw) >= 0.3) { return $msg; }
    if ($nw >= 5 && count($seen) / $nw < 0.4) { return $msg; }                                // the same word again and again
    return "";
}

// ---------------- profanity check (common English + Tagalog) ----------------
// Single words are matched as WHOLE words (so "class" or "Scunthorpe" are never flagged); phrases are matched as phrases.
function review_bad_words() {
    return array(
        "words" => array(
            // English
            "fuck", "fucker", "fuckers", "fucking", "fucked", "fck", "fuk", "fuking", "motherfucker", "shit", "shitty", "bullshit", "bitch", "bitches", "bastard", "bastards",
            "asshole", "assholes", "arsehole", "ass", "dumbass", "jackass", "dick", "dickhead", "cock", "pussy", "cunt", "slut", "whore", "twat", "wanker", "prick",
            "bollocks", "nigger", "nigga", "faggot", "fag", "retard", "retarded", "spic", "chink", "kike",
            // Tagalog
            "putangina", "putang", "tangina", "tanginamo", "tangna", "taena", "gago", "gaga", "tanga", "bobo", "ulol", "tarantado", "tarantada", "lintik", "lintek",
            "pakshet", "pakyu", "pakingshet", "punyeta", "puta", "pokpok", "kupal", "siraulo", "bwisit", "buwisit", "hinayupak", "ungas", "engot", "shunga", "burat", "titi",
            "kantot", "jakol", "pekpek", "puki", "pukinangina", "tamod", "iyot"),
        "phrases" => array("putang ina", "putang ina mo", "tang ina", "tang ina mo", "puking ina", "anak ng puta", "hayop ka", "walang hiya", "animal ka", "sira ulo", "gago ka",
            "fuck you", "son of a bitch", "piece of shit", "bwisit ka", "punyeta ka", "pakshet ka"));
}
// Lower-case, undo the usual disguises (sh!t, a$$hole, f*ck is handled by dropping symbols, p0kpok) and return the letter tokens
function review_profanity_tokens($text) {
    $t = mb_strtolower((string)$text);
    $t = preg_replace('/(?<=\p{L})!(?=\p{L})/u', "i", $t);
    $t = strtr($t, array("@" => "a", "$" => "s", "0" => "o", "1" => "i", "3" => "e", "4" => "a", "5" => "s", "7" => "t", "ñ" => "n", "á" => "a", "é" => "e", "í" => "i", "ó" => "o", "ú" => "u"));
    return preg_split('/[^\p{L}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY);
}
// Returns the word or phrase that matched, or "" when the text is clean
function review_profanity($text) {
    static $set = null, $set1 = null, $phrases = null;
    if ($set === null) {
        $b = review_bad_words(); $set = array(); $set1 = array();
        $collapse = function ($w) { return preg_replace('/(\p{L})\1+/u', '$1', $w); };
        foreach ($b["words"] as $w) { $set[$w] = true; $c = $collapse($w); if (mb_strlen($c) >= 4) { $set1[$c] = true; } }
        $phrases = $b["phrases"];
    }
    $tokens = review_profanity_tokens($text);
    if (!$tokens) { return ""; }
    $hit = function ($w) use (&$set, &$set1) {
        if (isset($set[$w])) { return true; }
        $c = preg_replace('/(\p{L})\1+/u', '$1', $w);                                           // fuuuuck -> fuck
        if (mb_strlen($c) >= 4 && isset($set1[$c])) { return true; }
        foreach (array("s", "es", "ed", "er", "ers", "ing", "in") as $suf) {                    // fucking, bitches, fucked
            $n = mb_strlen($suf);
            if (mb_strlen($w) - $n >= 3 && mb_substr($w, -$n) === $suf) {
                $stem = mb_substr($w, 0, mb_strlen($w) - $n);
                if (isset($set[$stem])) { return true; }
            }
        }
        return false;
    };
    foreach ($tokens as $w) { if ($hit($w)) { return $w; } }
    // letters spread out: "f u c k", "f.u.c.k"
    $run = "";
    foreach (array_merge($tokens, array("")) as $w) {
        if (mb_strlen($w) == 1) { $run .= $w; continue; }
        if (mb_strlen($run) >= 3 && $hit($run)) { return $run; }
        $run = "";
    }
    $flat = " " . implode(" ", $tokens) . " ";
    foreach ($phrases as $p) { if (strpos($flat, " " . $p . " ") !== false) { return $p; } }
    return "";
}

// Text that must never be published: profanity, web links, phone numbers, e-mail addresses. Returns a short message for the guest, or "" when the text is fine.
function review_blocked_text($text) {
    $t = (string)$text;
    if ($t === "") { return ""; }
    if (review_profanity($t) !== "") { return "Please keep your review respectful. Remove the offensive words and send it again."; }
    if (preg_match('~(https?://|www\\.)~i', $t)) { return "Please remove web links from your review."; }
    if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $t)) { return "Please remove email addresses from your review."; }
    if (preg_match('/(?:\+?63|0)?[\s\-.()]*9(?:[\s\-.()]*\d){9}/', $t) || preg_match('/\d(?:[\s\-.()]*\d){9,}/', $t)) { return "Please remove phone numbers from your review."; }
    return "";
}

// ---------------- validation of the form fields ----------------
// Returns array(errors by field name, cleaned values). The guest's NAME is not asked: it comes from the verified booking.
function review_validate($post) {
    $g = function ($k) use ($post) { return isset($post[$k]) && is_string($post[$k]) ? $post[$k] : ""; };
    $err = array();
    $rating = (int)$g("rating");
    if ($rating < 1 || $rating > 5) { $err["rating"] = "Please choose a star rating from 1 to 5."; }
    $type = trim($g("experience_type"));
    if (!in_array($type, review_experience_types(), true)) { $err["experience_type"] = "Please choose what you are reviewing."; }
    elseif ($type === "Other") {   // "Other" -> the guest says what they are reviewing
        $other = review_clean_line($g("experience_other"));
        if (mb_strlen($other) < 2) { $err["experience_other"] = "Please tell us what you are reviewing."; }
        elseif (mb_strlen($other) > 40) { $err["experience_other"] = "Please keep it under 40 characters."; }
        elseif (($bt = review_blocked_text($other)) !== "") { $err["experience_other"] = $bt; }
        else { $type = "Other: " . $other; }
    }
    $email = trim($g("guest_email"));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) { $err["guest_email"] = "Please enter the email you booked with. It is never shown publicly."; }
    $ref = strtoupper(preg_replace('/\s+/', "", $g("booking_ref")));
    if ($ref === "") { $err["booking_ref"] = "Please enter your booking reference. You can find it on your receipt."; }
    elseif (!preg_match('/^[A-Z0-9\-]{6,20}$/', $ref)) { $err["booking_ref"] = "That doesn't look like a booking reference (for example BV-261118-K7M2X)."; }
    $comment = review_clean_text($g("comment"));
    $len = mb_strlen($comment);
    // the written review is OPTIONAL: an empty box is fine (rating only). Whatever IS written must be clean.
    if ($len > 0) {
        if ($len < 10) { $err["comment"] = "Please share a little more (at least 10 characters), or leave the box empty."; }
        elseif ($len > 1000) { $err["comment"] = "Please keep your review under 1,000 characters."; }
        elseif (($bt = review_blocked_text($comment)) !== "") { $err["comment"] = $bt; }
        else { $q = review_quality_error($comment); if ($q !== "") { $err["comment"] = $q; } }
    }
    return array($err, array("rating" => $rating, "type" => $type, "email" => $email, "ref" => $ref, "comment" => $comment));
}

// ---------------- verification against the real booking ----------------
// Reference AND email must belong to the same booking; the booking must be approved / checked in / checked out; and it must not be reviewed yet.
// Returns array(booking row or null, field, message).
function review_verify($conn, $ref, $email) {
    $b = mysqli_fetch_assoc(db_query($conn, "SELECT r.id, r.status, r.booking_type, g.full_name, g.email FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.booking_code=? AND LOWER(g.email)=LOWER(?) LIMIT 1", "ss", array($ref, $email)));
    if (!$b) { return array(null, "booking_ref", "We could not match that booking reference with that email. Please check both on your receipt."); }
    if (!in_array($b["status"], array("approved", "checked_in", "checked_out"), true)) { return array(null, "booking_ref", "This booking is not confirmed yet, so it cannot be reviewed. Reviews open once the front desk has confirmed your booking."); }
    $dup = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM reviews WHERE booking_ref=? LIMIT 1", "s", array($ref)));
    if ($dup) { return array(null, "booking_ref", "A review has already been submitted for this booking. Thank you!"); }
    return array($b, "", "");
}

// ---------------- optional photo (JPG / PNG / WEBP, 3 MB max) ----------------
// Checks the real file, not just its name: extension, MIME type (finfo) and image header (getimagesize) must all agree.
// Saves it as uploads/reviews/rev_<uniqid>.<ext>. Returns array(file name or "", error message or "").
function review_save_photo($field = "review_photo") {
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || (isset($_FILES[$field]["error"]) && $_FILES[$field]["error"] === UPLOAD_ERR_NO_FILE)) { return array("", ""); }
    $f = $_FILES[$field]; $max = 3 * 1024 * 1024; $generic = "The photo could not be uploaded. Please try again.";
    if (is_array($f["error"])) { return array("", "Please upload one photo only."); }
    if ($f["error"] === UPLOAD_ERR_INI_SIZE || $f["error"] === UPLOAD_ERR_FORM_SIZE) { return array("", "Your photo is too large. Please choose one under 3 MB."); }
    if ($f["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($f["tmp_name"])) { return array("", $generic); }
    if ($f["size"] > $max) { return array("", "Your photo is too large. Please choose one under 3 MB."); }
    if ($f["size"] < 1) { return array("", $generic); }
    $ext = strtolower(pathinfo((string)$f["name"], PATHINFO_EXTENSION));
    if (!in_array($ext, array("jpg", "jpeg", "png", "webp"), true)) { return array("", "Photos must be JPG, PNG or WEBP."); }
    $info = @getimagesize($f["tmp_name"]); $mime = "";
    if (function_exists("finfo_open")) { $fi = @finfo_open(FILEINFO_MIME_TYPE); if ($fi) { $mime = (string)finfo_file($fi, $f["tmp_name"]); finfo_close($fi); } }
    if ($mime === "" && $info) { $mime = $info["mime"]; }
    $map = array("image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp");
    if (!$info || !isset($map[$mime]) || $info["mime"] !== $mime) { return array("", "Photos must be JPG, PNG or WEBP."); }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) { return array("", "That photo's size is not supported. Please choose another."); }
    $dir = upload_dir() . "/reviews"; if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    if (!is_dir($dir) || !is_writable($dir)) { return array("", "We could not store the photo right now. You can submit your review without it."); }
    $name = "rev_" . uniqid() . bin2hex(random_bytes(2)) . "." . $map[$mime];   // never the guest's own file name
    if (!move_uploaded_file($f["tmp_name"], $dir . "/" . $name)) { return array("", $generic); }
    @chmod($dir . "/" . $name, 0644);
    return array($name, "");
}
// Deletes the file of a review photo (only files named like ours)
function review_forget_photo($file) {
    if (preg_match('/^rev_[a-f0-9]{17}\.(jpg|png|webp)$/', (string)$file)) { @unlink(upload_dir() . "/reviews/" . $file); }
}

// ---------------- saving ----------------
// $c = validated values + "name" (from the booking). $status = 'Approved' (clean, verified) or 'Pending' (staff look first). $photo = file name or "".
// Returns array(new id, "") or array(0, "duplicate") when that booking already has a review (double click, second tab: the unique key catches it).
function review_save($conn, $c, $status, $photo = "") {
    try {
        db_query($conn, "INSERT INTO reviews (booking_ref, guest_name, guest_email, experience_type, rating, comment, photo, status, is_featured) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)", "ssssisss",
            array($c["ref"], $c["name"], $c["email"], $c["type"], $c["rating"], $c["comment"], $photo !== "" ? $photo : null, $status));
    } catch (mysqli_sql_exception $ex) {
        if ((int)$ex->getCode() === 1062) { return array(0, "duplicate"); }
        throw $ex;
    }
    return array((int)mysqli_insert_id($conn), "");
}

// Details to pre-fill the review form after a guest has looked up a real, confirmed booking (Find booking page).
// Pending, rejected and cancelled bookings return null (no stay to review yet), and so does a booking that already has its review.
function review_prefill_for_booking($conn, $code, $email) {
    $b = mysqli_fetch_assoc(db_query($conn, "SELECT r.booking_code, r.status, r.booking_type, g.full_name, g.email FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.booking_code=? AND LOWER(g.email)=LOWER(?)", "ss", array($code, $email)));
    if (!$b || !in_array($b["status"], array("approved", "checked_in", "checked_out"), true)) { return null; }
    if (mysqli_fetch_assoc(db_query($conn, "SELECT id FROM reviews WHERE booking_ref=? LIMIT 1", "s", array($b["booking_code"])))) { return null; }
    return array("name" => $b["full_name"], "email" => $b["email"], "ref" => $b["booking_code"], "type" => $b["booking_type"] == "event" ? "Events Place" : "Room Stay");
}

// The "Share your experience" window. $prefill = array(name, email, ref, type) or empty. Opened by any [data-review-open] button; handled in assets/js/script.js.
function review_dialog($prefill = array()) {
    $v = function ($k) use ($prefill) { return isset($prefill[$k]) ? $prefill[$k] : ""; };
    $stars = array(5 => "Exceptional", 4 => "Very good", 3 => "Good", 2 => "Fair", 1 => "Poor"); ?>
<dialog id="reviewDialog" class="rdlg" aria-labelledby="rvTitle"><div class="rbox">
<button class="x dx" data-close type="button" aria-label="Close">✕</button>
<form id="reviewForm" novalidate enctype="multipart/form-data">
<p class="eyebrow">Guest feedback</p><h3 id="rvTitle">Share your <em>experience</em></h3>
<p class="muted rintro">Only guests with a confirmed booking can review. Enter the booking reference and email from your receipt and your review goes live right away. Writing a comment is optional; a star rating is enough.</p>
<?= csrf_field() ?>
<div class="hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<fieldset class="starpick" data-f="rating"><legend>Your rating *</legend>
<div class="starrow"><?php foreach ($stars as $n => $word) { ?><input type="radio" name="rating" id="rt<?= $n ?>" value="<?= $n ?>"><label for="rt<?= $n ?>" data-v="<?= $n ?>" title="<?= $n ?> star<?= $n > 1 ? "s" : "" ?> · <?= e($word) ?>"><span class="sr"><?= $n ?> star<?= $n > 1 ? "s" : "" ?></span><span aria-hidden="true">★</span></label><?php } ?></div>
<p class="rtext" id="rText" aria-live="polite">Tap a star to rate</p><div class="ferr"></div></fieldset>
<div class="two"><?= field("booking_ref", "Booking reference *", array(), $v("ref"), 'placeholder="BV-YYMMDD-XXXXX" maxlength="24" autocapitalize="characters" autocomplete="off"') ?><?= field("guest_email", "Email on the booking *", array(), $v("email"), 'autocomplete="email" maxlength="100"', "email") ?></div>
<div class="field" data-f="experience_type"><label for="f_experience_type">What are you reviewing? *</label><select id="f_experience_type" name="experience_type"><option value="">Choose one…</option><?php foreach (review_experience_types() as $t) { echo '<option value="' . e($t) . '"' . ($v("type") === $t ? " selected" : "") . '>' . e($t) . '</option>'; } ?></select><div class="ferr"></div></div>
<div class="field" data-f="experience_other" id="rvOtherWrap" hidden><label for="f_experience_other">What are you reviewing? *</label><input id="f_experience_other" type="text" name="experience_other" maxlength="40" placeholder="e.g. Restaurant, Garden, Pool" autocomplete="off"><div class="ferr"></div></div>
<div class="field" data-f="comment"><label for="f_comment">Your review <span class="opt">(optional)</span></label><textarea id="f_comment" name="comment" rows="5" maxlength="1000" placeholder="Optional: what made your stay or event memorable? Please keep it respectful, with no links or phone numbers."></textarea><div class="rmeta2"><div class="ferr"></div><small class="muted"><span id="rCount">0</span> / 1000</small></div></div>
<div class="field" data-f="review_photo"><label>Add a photo <span class="opt">(optional)</span></label>
<label class="rvphoto" for="f_review_photo"><input id="f_review_photo" type="file" name="review_photo" accept="image/jpeg,image/png,image/webp"><span class="rvp-in"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/></svg><span><b id="rvPhotoName">Choose a photo</b><small>JPG, PNG or WEBP · up to 3 MB</small></span></span><img id="rvPhotoPrev" alt="Photo preview" hidden></label>
<button type="button" class="link" id="rvPhotoClear" hidden>Remove photo</button><div class="ferr"></div></div>
<p class="muted rpriv">Your first name and last initial appear beside your review. Your email is never shown publicly.</p>
<div class="merr" id="rGen" hidden></div>
<button class="btn gold full lg" id="rSubmit" type="submit">Submit my review</button>
</form>
<div class="rthanks" id="reviewThanks" hidden><div class="successmark">✓</div><p class="eyebrow">Review received</p><h3>Thank <em>you</em></h3><p class="muted" id="thanksMsg"></p><button class="btn gold" data-close type="button">Close</button></div>
</div></dialog>
<?php }

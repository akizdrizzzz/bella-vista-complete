<?php
// EVENTS: one continuous scroll. Hall showcase > details > capacity guide > photo gallery > reservation form (all on this page).
// Booking logic: availability check, server-side validation, payment, then the printable receipt.
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$eh = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM room_types WHERE name='Event Hall'"));
$hall = $eh ? mysqli_fetch_assoc(db_query($conn, "SELECT id FROM rooms WHERE room_type_id=? ORDER BY id LIMIT 1", "i", array($eh["id"]))) : null;
if (!$eh || !$hall) { die("The Event Hall is not set up yet. Please import database/bella_vista_hotel.sql."); }
$errors = array(); $P = $_POST; $banner = false;
$cart_now = cart_build($conn); $in_cart = !empty($cart_now["event"]);   // Event Hall already in the cart: guest details + payment are done once, at checkout
// Where guests send their payment. These come from Admin > Settings (account details and the QR image).
$accts = array(); foreach (payment_accounts($conn) as $k => $pa) { $accts[$k] = array($pa[2], $pa[0], $pa[1], $pa[3]); }   // [title, number, name, QR image]
$types = array("Wedding", "Birthday / Debut", "Family reunion", "Corporate event", "Baptism / Christening", "Other");
$valid_date = function ($d) { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };

$dep_amt = deposit_amount_for($conn, "event");   // refundable security deposit, paid with the remaining balance
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $start = $P["event_start"] ?? ""; $end = $P["event_end"] ?? ""; $etype = trim($P["event_type"] ?? ""); $guests = (int)($P["guests"] ?? 0);
    $team_notes = mb_substr(trim($P["notes"] ?? ""), 0, 500);
    $first = trim($P["first_name"] ?? ""); $last = trim($P["last_name"] ?? ""); $email = trim($P["email"] ?? ""); $phone = trim($P["phone"] ?? "");
    $address = trim($P["address"] ?? ""); $requests = mb_substr(trim($P["special_requests"] ?? ""), 0, 500);
    $ref = trim($P["reference"] ?? ""); $plan = (($P["pay_option"] ?? "50") == "100") ? 100 : 50;
    $methods = array("GCash" => "GCash", "Maya" => "Maya", "Bank" => "BDO Transfer"); $method = $methods[$P["method"] ?? "GCash"] ?? "GCash";
    if (!csrf_ok($P["csrf"] ?? "")) { $errors["agree"] = "Your session expired. Please try again."; }
    // 1 · Event details
    if (!$valid_date($start) || $start < date("Y-m-d")) { $errors["event_start"] = "Please choose a start date today or later."; }
    if (!$valid_date($end)) { $errors["event_end"] = "Please choose an end date."; }
    elseif ($valid_date($start) && $end <= $start) { $errors["event_end"] = "The end date must be after the start date."; }
    $etype_other = trim($P["event_type_other"] ?? "");   // "Other" -> the guest types what kind of event it is
    if ($etype == "Other") {
        if (mb_strlen($etype_other) < 2) { $errors["event_type_other"] = "Please tell us what type of event it is."; }
        elseif (mb_strlen($etype_other) > 40) { $errors["event_type_other"] = "Please keep it under 40 characters."; }
        else { $etype = "Other: " . $etype_other; }
    } elseif ($etype == "" || mb_strlen($etype) > 50) { $errors["event_type"] = "Please choose the type of event."; }
    $guests = max(1, min((int)$eh["max_capacity"], $guests));
    // 2 · Guest details (address and special requests are optional)
    if ($first == "" || mb_strlen($first) > 50) { $errors["first_name"] = "Please enter your first name."; }
    if ($last == "" || mb_strlen($last) > 50) { $errors["last_name"] = "Please enter your last name."; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) { $errors["email"] = "Please enter a valid email address."; }
    if (!valid_ph_mobile($phone)) { $errors["phone"] = "Enter an 11-digit mobile number starting with 09 (e.g. 0917 123 4567)."; } else { $phone = clean_phone($phone); }
    if (mb_strlen($address) > 250) { $errors["address"] = "Address is too long (250 characters max)."; }
    // 3 · Terms & payment
    if (!isset($P["agree"])) { $errors["agree"] = $errors["agree"] ?? "Please accept the Terms & Conditions to continue."; }
    if (!valid_ref($ref)) { $errors["reference"] = "Enter the transaction reference number from your payment (6–40 letters/numbers)."; }
    if (!isset($P["agree_down"])) { $errors["agree_down"] = "Please confirm the payment agreement."; }
    if ($dep_amt > 0 && !isset($P["agree_deposit"])) { $errors["agree_deposit"] = "Please agree to the security deposit policy to book."; }
    $proof = "";
    if (!$errors) { list($proof, $perr) = save_proof("proof", 5000000); if ($perr != "") { $errors["proof"] = $perr; } }
    elseif (isset($_FILES["proof"]) && $_FILES["proof"]["error"] == 0) { $errors["proof"] = "Please choose your proof of payment again."; }
    if (!$errors) {
        $nights = max(1, (int)round(count_nights($start, $end))); $total = compute_total($eh, $nights, $guests);
        mysqli_begin_transaction($conn);
        try {
            db_query($conn, "SELECT id FROM rooms WHERE id=? FOR UPDATE", "i", array($hall["id"]));
            if (!room_is_free($conn, (int)$hall["id"], $start, $end)) { throw new Exception("Sorry, the Event Hall is already booked for some of " . date_nice($start) . " – " . date_nice($end) . ". Please choose different dates."); }
            db_query($conn, "INSERT INTO guests (full_name, email, phone, address) VALUES (?, ?, ?, ?)", "ssss", array($first . " " . $last, $email, $phone, $address != "" ? $address : null));
            $gid = mysqli_insert_id($conn); $code = new_booking_code($conn);
            $note = "Event: " . $etype . ($team_notes != "" ? " · Notes: " . $team_notes : "") . ($requests != "" ? " · Special requests: " . $requests : "");
            db_query($conn, "INSERT INTO reservations (booking_code, guest_id, room_id, check_in, check_out, guests_count, total_amount, special_requests, payment_plan, booking_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'event')", "siissidsi", array($code, $gid, $hall["id"], $start, $end, $guests, $total, $note, $plan));
            $rid = mysqli_insert_id($conn);
            deposit_attach($conn, $rid, "event");
            db_query($conn, "INSERT INTO reservation_rooms (reservation_id, room_id, check_in, check_out, guests_count, line_total) VALUES (?, ?, ?, ?, ?, ?)", "iissid", array($rid, $hall["id"], $start, $end, $guests, $total));
            db_query($conn, "INSERT INTO payments (reservation_id, amount, method, reference_no, proof_file) VALUES (?, ?, ?, ?, ?)", "idsss", array($rid, round($total * $plan / 100, 2), $method, $ref, $proof != "" ? $proof : null));
            mysqli_commit($conn);
            header("Location: /receipt.php?code=" . urlencode($code) . "&email=" . urlencode($email) . "&new=1"); exit;
        } catch (Exception $ex) { mysqli_rollback($conn); if ($proof != "") { @unlink(upload_dir() . "/" . $proof); } $errors["_top"] = $ex->getMessage(); $errors["event_end"] = "Please choose different dates."; }
    }
    $banner = true;
}

// Values shown in the form. First visit: pre-select the next free night so the page opens on "available".
if (isset($P["event_start"])) { $sv = $P["event_start"]; $ev = $P["event_end"] ?? ""; }
else {
    $sv = date("Y-m-d", strtotime("+1 day")); $tries = 0;
    while ($tries < 120 && !room_is_free($conn, (int)$hall["id"], $sv, date("Y-m-d", strtotime($sv . " +1 day")))) { $sv = date("Y-m-d", strtotime($sv . " +1 day")); $tries++; }
    $ev = date("Y-m-d", strtotime($sv . " +1 day"));
}
$g = (int)($P["guests"] ?? $eh["base_capacity"]); $g = max(1, min((int)$eh["max_capacity"], $g));
$nights = ($valid_date($sv) && $valid_date($ev) && $ev > $sv) ? (int)round(count_nights($sv, $ev)) : 1;
$total = compute_total($eh, $nights, $g); $extra = max(0, $g - (int)$eh["base_capacity"]);
$plan_now = (($P["pay_option"] ?? "50") == "100") ? 100 : 50; $due_now = $total * $plan_now / 100;
$top_msg = isset($errors["_top"]) && $errors["_top"] != "" ? $errors["_top"] : "Please check the highlighted fields";
// Photos in the top slider (file names inside assets/images). Add or remove names to change the slider.
$slides = "function_hall1.jpg,hotel_gallery3.jpg,outside_venue.jpg,front.jpg,restau.jpg";
$ex_guests = min((int)$eh["max_capacity"], (int)$eh["base_capacity"] + 5); $ex_total = compute_total($eh, 1, $ex_guests);
$page_title = "Events"; include "includes/header.php"; ?>

<!-- 1 · THE GRAND HALL SHOWCASE -->
<section class="evhero" id="hall"><div class="wrap" style="padding-top:0;padding-bottom:0"><div class="evhero-grid">
<div class="hslider rv" data-carousel="<?= e($slides) ?>" data-alt="Event Hall"><div class="slides"></div><button class="nav-btn prev" type="button" aria-label="Previous photo">‹</button><button class="nav-btn next" type="button" aria-label="Next photo">›</button><span class="count"></span><span class="dots"></span></div>
<div><p class="eyebrow rv">Events · Reserved separately</p><h1 class="rv d1">The <em>Event Hall</em></h1>
<p class="lead rv d2">A glass-walled function hall with sweeping views of the mountains, made for weddings, debuts, reunions and corporate gatherings of up to <?= (int)$eh["max_capacity"] ?> guests.</p>
<div class="stat4 rv d3"><div><b><?= money($eh["rate"]) ?></b><span>per night</span></div><div><b>Up to <?= (int)$eh["base_capacity"] ?></b><span>guests in the rate</span></div><div><b>Max <?= (int)$eh["max_capacity"] ?></b><span>guests</span></div><div><b>+<?= money($eh["extra_fee"]) ?></b><span>per guest beyond <?= (int)$eh["base_capacity"] ?></span></div></div>
<div class="evhero-acts rv d4"><a class="btn gold lg" href="#reserve">Reserve the hall</a><a class="btn dark lg" href="#details">See what is included</a></div></div>
</div></div></section>

<!-- 2 · ITEMIZED DETAILS (with photos) -->
<section id="details"><div class="wrap"><div class="evdet-grid">
<div><p class="eyebrow rv">The hall</p><h2 class="rv d1">Everything for your <em>celebration</em></h2>
<p class="muted rv d2" style="font-size:1rem">One venue, one simple rate. Here is exactly what you get when you reserve the hall.</p>
<ul class="itemlist rv d3">

<li><span class="ic"><?= ev_icon("clock", 18) ?></span><div><b>Event day schedule</b><small>Start and end of your booking</small></div><span class="val">2:00 PM → 12:00 NN</span></li>
<li><span class="ic"><?= ev_icon("image", 18) ?></span><div><b>Setting</b><small>Glass walls, mountain views and garden grounds</small></div><span class="val">Scenic</span></li>
<li><span class="ic"><?= ev_icon("wallet", 18) ?></span><div><b>Catering &amp; setups</b><small>Add them from our <a href="/extras.php" style="color:var(--ochre);font-weight:600">extras</a></small></div><span class="val">Optional</span></li>
</ul></div>
<div class="vmosaic"><figure class="rv"><img src="/assets/images/function_hall1.jpg" alt="Glass-walled wedding function hall" loading="lazy"><figcaption>Function hall</figcaption></figure>
<figure class="rv d1"><img src="/assets/images/outside_venue.jpg" alt="Garden event space" loading="lazy"><figcaption>Garden space</figcaption></figure>
<figure class="rv d2"><img src="/assets/images/hall-2.jpg" alt="Event hall set for a celebration" loading="lazy"><figcaption>Entrance</figcaption></figure></div>
</div>

<!-- 3 · CAPACITY GUIDE -->
<div class="capguide"><div class="sec-c rv" style="margin-bottom:0"><p class="eyebrow">Capacity guide</p><h1>How many guests can it hold?</h1></div>
<div class="rv"><div class="capbar"><i class="a" style="width:<?= round($eh["base_capacity"] / $eh["max_capacity"] * 100) ?>%"></i><i class="b" style="width:<?= 100 - round($eh["base_capacity"] / $eh["max_capacity"] * 100) ?>%"></i></div>
<div class="capscale"><span>0</span><span><?= (int)$eh["base_capacity"] ?> included</span><span><?= (int)$eh["max_capacity"] ?> maximum</span></div></div>
<div class="tiers stagger grid"><div class="tier"><small>UP TO <?= (int)$eh["base_capacity"] ?> GUESTS</small><b><?= money($eh["rate"]) ?></b><p>Per night, no extra guest fee.</p></div>
<div class="tier"><small><?= (int)$eh["base_capacity"] + 1 ?> TO <?= (int)$eh["max_capacity"] ?> GUESTS</small><b>+<?= money($eh["extra_fee"]) ?></b><p>For each guest beyond <?= (int)$eh["base_capacity"] ?>, per night.</p></div>
<div class="tier hl"><small>EXAMPLE</small><b><?= money($ex_total) ?></b><p><?= $ex_guests ?> guests for one night (<?= money($eh["rate"]) ?> + <?= $ex_guests - (int)$eh["base_capacity"] ?> × <?= money($eh["extra_fee"]) ?>).</p></div></div></div>
</div></section>

<!-- 4 · PHOTO GALLERY: made for intimate occasions -->
<section style="background:linear-gradient(180deg,var(--cream),#f6f0e3)" id="occasions"><div class="wrap">
<div class="sec-c rv"><p class="eyebrow">Celebrate with us</p><h2>Made for intimate occasions</h2><p class="muted">From family milestones to company gatherings, the hall hosts up to <?= (int)$eh["max_capacity"] ?> guests with picturesque views.</p></div>
<div class="occ stagger grid"><?php $occ = array(); $oq = mysqli_query($conn, "SELECT file, caption FROM site_photos WHERE scope='event' ORDER BY sort_order, id"); while ($oq && ($o = mysqli_fetch_assoc($oq))) { $occ[] = $o; }
foreach ($occ as $o) { ?><figure><img src="<?= e(photo_url($o["file"])) ?>" alt="<?= e($o["caption"]) ?>" loading="lazy"><?php if ($o["caption"] != "") { ?><figcaption><?= e($o["caption"]) ?></figcaption><?php } ?></figure><?php } ?></div>
</div></section>

<!-- 5 · RESERVATION FORM (same page, end of the scroll) -->
<section class="evx" id="reserve"><div class="wrap">
<p class="eyebrow rv">Event reservation</p><h2 class="rv d1">Reserve the Event Hall</h2>
<p class="muted evlead"></p>
<div class="banner-err" id="errBanner" style="display:<?= $banner ? "flex" : "none" ?>">⚠ <span><?= e($top_msg) ?></span></div>
<div class="evx-grid">
<form method="post" action="/events.php#reserve" enctype="multipart/form-data" id="eventForm" data-base="<?= (float)$eh["rate"] ?>" data-fee="<?= (float)$eh["extra_fee"] ?>" data-bcap="<?= (int)$eh["base_capacity"] ?>" data-max="<?= (int)$eh["max_capacity"] ?>" data-grand="<?= (float)$total ?>" data-accts="<?= e(json_encode($accts)) ?>" novalidate><?= csrf_field() ?>

<div class="evx-card" id="evSec1"><h3>1 · Event details</h3>
<div class="two"><?= field("event_start", ev_icon("calendar") . "Start · 2:00 PM", $errors, $sv, 'min="' . date("Y-m-d") . '"', "date") ?><?= field("event_end", ev_icon("calendar") . "End · 12:00 NN", $errors, $ev, "", "date") ?></div>
<div class="evavail" id="evAvail" data-state="wait" role="status" aria-live="polite"><span class="i is-wait"><?= ev_icon("clock") ?></span><span class="i is-ok"><?= ev_icon("check") ?></span><span class="i is-no"><?= ev_icon("x") ?></span><span class="m">Checking availability…</span></div>
<div class="evguests"><div class="evgrow"><label for="evGnum" class="evlbl"><?= ev_icon("users") ?>Number of guests</label><input type="number" id="evGnum" name="guests" min="1" max="<?= (int)$eh["max_capacity"] ?>" value="<?= $g ?>" inputmode="numeric"></div>
<input type="range" id="evGuests" class="evrange" min="1" max="<?= (int)$eh["max_capacity"] ?>" value="<?= $g ?>" aria-label="Number of guests">
<p class="evhint">Good for up to <?= (int)$eh["base_capacity"] ?> guests. <?= money($eh["extra_fee"]) ?> per extra person beyond <?= (int)$eh["base_capacity"] ?>, up to <?= (int)$eh["max_capacity"] ?>.</p></div>
<div class="field <?= isset($errors["event_type"]) ? "has-err" : "" ?>" data-f="event_type"><label for="f_event_type">Type of event *</label><select id="f_event_type" name="event_type"><option value="">Choose one</option><?php foreach ($types as $t) { echo '<option ' . (($P["event_type"] ?? "") == $t ? "selected" : "") . '>' . e($t) . '</option>'; } ?></select><div class="ferr"><?= e($errors["event_type"] ?? "") ?></div></div>
<div class="field <?= isset($errors["event_type_other"]) ? "has-err" : "" ?>" data-f="event_type_other" id="evOtherWrap"<?= ($P["event_type"] ?? "") == "Other" ? "" : " hidden" ?>><label for="f_event_type_other">What type of event? *</label><input id="f_event_type_other" type="text" name="event_type_other" maxlength="40" placeholder="e.g. Graduation party, Team building" value="<?= e($P["event_type_other"] ?? "") ?>"><div class="ferr"><?= e($errors["event_type_other"] ?? "") ?></div></div>
<div class="field" data-f="notes"><label for="f_notes">Notes for our team (optional)</label><textarea id="f_notes" name="notes" rows="2" maxlength="500" placeholder="Program, setup preferences, schedule"><?= e($P["notes"] ?? "") ?></textarea></div></div>

<div class="evx-card" id="evNotice"<?= $in_cart ? "" : " hidden" ?>><h3>Event Hall is in your cart</h3><p class="muted">Will your guests stay overnight? Add rooms to the same booking. Your guest details and payment are filled in only once, at checkout, for the hall and rooms together.</p><div style="display:flex;gap:.6rem;flex-wrap:wrap"><a class="btn gold" href="/rooms.php">Add rooms for your guests →</a><button class="btn2" type="button" onclick="window.bvOpenCart&&window.bvOpenCart()">View cart &amp; checkout</button></div></div>

<div class="evx-card" id="evSec2"<?= $in_cart ? " hidden" : "" ?>><h3>2 · Guest details</h3>
<div class="two"><?= field("first_name", "First name *", $errors, $P["first_name"] ?? "", 'maxlength="50" autocomplete="given-name"') ?><?= field("last_name", "Last name *", $errors, $P["last_name"] ?? "", 'maxlength="50" autocomplete="family-name"') ?></div>
<div class="two"><?= field("email", "Email *", $errors, $P["email"] ?? "", 'maxlength="100" autocomplete="email"', "email") ?><?= field("phone", "Contact number *", $errors, $P["phone"] ?? "", 'inputmode="numeric" placeholder="09XX XXX XXXX" maxlength="13" data-fmt="1" autocomplete="tel"', "tel") ?></div>
<?= field("address", "Address (optional)", $errors, $P["address"] ?? "", 'maxlength="250" autocomplete="street-address"') ?>
<div class="field <?= isset($errors["special_requests"]) ? "has-err" : "" ?>" data-f="special_requests"><label for="f_special_requests">Special requests (optional)</label><textarea id="f_special_requests" name="special_requests" rows="3" maxlength="500" placeholder="Arrival time, celebrations, anything we should know"><?= e($P["special_requests"] ?? "") ?></textarea><div class="ferr"><?= e($errors["special_requests"] ?? "") ?></div></div></div>

<div class="evx-card" id="evSec3"<?= $in_cart ? " hidden" : "" ?>><h3>3 · Terms &amp; payment</h3><?php event_payment_block($errors, $P, $total); echo deposit_agree_html($dep_amt, $errors, $P, "agree_deposit", "evgap"); ?></div>
</form>

<aside class="evx-sum"><img src="<?= e(photo_url($eh["image"])) ?>" alt="Event Hall"><div class="evb"><h3>Event Hall</h3>
<div id="evBreak"><div class="r"><span><?= money($eh["rate"]) ?> × <?= $nights ?> night<?= $nights > 1 ? "s" : "" ?></span><span><?= money($eh["rate"] * $nights) ?></span></div><?php if ($extra) { ?><div class="r"><span><?= $extra ?> extra guest<?= $extra > 1 ? "s" : "" ?> × <?= money($eh["extra_fee"]) ?> × <?= $nights ?> night<?= $nights > 1 ? "s" : "" ?></span><span><?= money($eh["extra_fee"] * $extra * $nights) ?></span></div><?php } ?></div>
<hr><div class="r tot"><b>Total</b><b id="evTotal"><?= money($total) ?></b></div>
<div class="dpill"><span id="evDueLbl">Due now (<?= $plan_now ?>%)</span><b id="evDue"><?= money($due_now) ?></b></div>
<button class="evaddcart" type="button" data-addcart data-label-new="Add to cart · add rooms, catering &amp; more" data-label-upd="Update event in cart"><?= $in_cart ? "Update event in cart" : "Add to cart · add rooms, catering &amp; more" ?></button>
<a class="evaddcart" id="evAddRooms" href="/rooms.php" style="text-decoration:none"<?= $in_cart ? "" : " hidden" ?>>Add rooms for your guests →</a>
<button class="evsubmit" type="submit" form="eventForm" data-submit<?= $in_cart ? " hidden" : "" ?>><?= ev_icon("send", 18) ?>Submit event reservation</button></div></aside>
</div></div></section>

<div class="lightbox" id="lightbox"><img src="" alt=""><p></p></div>
<?php include "includes/footer.php"; ?>

<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$cart = cart_build($conn);
if ($cart["count"] == 0 || (!$cart["rooms"] && !$cart["event"])) { header("Location: " . ($cart["count"] ? "/rooms.php?need=room" : "/rooms.php")); exit; }
if (empty($_SESSION["terms_ok"])) { header("Location: /index.php#cart"); exit; }   // the Terms & Conditions window in the cart must be agreed first
$errors = array(); $P = $_POST; $banner = false;
$dep_amt = deposit_amount_for($conn, $cart["event"] ? "event" : "stay");   // refundable security deposit (Admin > Settings), paid with the remaining balance
if ($_SERVER["REQUEST_METHOD"] != "POST" && !empty($_SESSION["bv_guest"])) { $P = $_SESSION["bv_guest"]; }   // details already typed on the Events page
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!csrf_ok(isset($P["csrf"]) ? $P["csrf"] : "")) { $errors["_top"] = "Your session expired. Please try again."; }
    $first = trim($P["first_name"] ?? ""); $last = trim($P["last_name"] ?? ""); $email = trim($P["email"] ?? ""); $phone = trim($P["phone"] ?? "");
    $address = trim($P["address"] ?? ""); $notes = mb_substr(trim($P["special_requests"] ?? ""), 0, 500); $ref = trim($P["reference"] ?? "");
    $plan = (($P["pay_option"] ?? "50") == "100") ? 100 : 50;
    $methods = array("GCash" => "GCash", "Maya" => "Maya", "Bank" => "BDO Transfer"); $method = $methods[$P["method"] ?? "GCash"] ?? "GCash";
    if ($first == "" || mb_strlen($first) > 50) { $errors["first_name"] = "Please enter your first name."; }
    if ($last == "" || mb_strlen($last) > 50) { $errors["last_name"] = "Please enter your last name."; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) { $errors["email"] = "Please enter a valid email address."; }
    if (!valid_ph_mobile($phone)) { $errors["phone"] = "Enter an 11-digit mobile number starting with 09 (e.g. 09171234567)."; }
    else { $phone = clean_phone($phone); }
    if (mb_strlen($address) > 250) { $errors["address"] = "Address is too long (250 characters max)."; }   // address is optional
    if (!valid_ref($ref)) { $errors["reference"] = "Enter the transaction reference number from your payment (6–40 letters/numbers)."; }
    if (!isset($P["agree_down"])) { $errors["agree_down"] = "Please confirm the payment agreement."; }
    if ($dep_amt > 0 && !isset($P["agree_deposit"])) { $errors["agree_deposit"] = "Please agree to the security deposit policy to book."; }
    $proof = "";
    if (!$errors) { list($proof, $perr) = save_proof("proof"); if ($perr != "") { $errors["proof"] = $perr; } }
    elseif (isset($_FILES["proof"]) && $_FILES["proof"]["error"] == 0) { $errors["proof"] = "Please choose your proof of payment again."; }
    if (!$errors) {
        mysqli_begin_transaction($conn);
        try {
            $conflict = "";
            $ev = $cart["event"];
            if ($ev) {   // Event Hall in the cart: lock the hall, then make sure the dates are still free
                db_query($conn, "SELECT id FROM rooms WHERE id=? FOR UPDATE", "i", array($ev["hall_id"]));
                if (!room_is_free($conn, $ev["hall_id"], $ev["start"], $ev["end"])) { throw new Exception("Sorry, the Event Hall was just booked by someone else for " . date_nice($ev["start"]) . " – " . date_nice($ev["end"]) . "."); }
            }
            foreach ($cart["rooms"] as $r) {   // lock each unit, then make sure it is still free
                db_query($conn, "SELECT id FROM rooms WHERE id=? FOR UPDATE", "i", array($r["room_id"]));
                if (!room_is_free($conn, $r["room_id"], $r["in"], $r["out"])) { $conflict = $r["type"] . " (" . $r["unit"] . ") was just booked by someone else for " . date_nice($r["in"]) . " – " . date_nice($r["out"]) . "."; break; }
            }
            if ($conflict != "") { throw new Exception($conflict); }
            db_query($conn, "INSERT INTO guests (full_name, email, phone, address) VALUES (?, ?, ?, ?)", "ssss", array($first . " " . $last, $email, $phone, $address != "" ? $address : null));
            $guest_id = mysqli_insert_id($conn);
            if ($ev) { $in = $ev["start"]; $out = $ev["end"]; $gc = $ev["guests"]; $first_room = $ev["hall_id"]; $btype = "event"; $notes = "Event: " . $ev["type"] . ($ev["notes"] != "" ? " · Notes: " . $ev["notes"] : "") . ($notes != "" ? " · Special requests: " . $notes : ""); }
            else {
                $in = $cart["rooms"][0]["in"]; $out = $cart["rooms"][0]["out"]; $gc = 0; $first_room = $cart["rooms"][0]["room_id"]; $btype = "stay";
                foreach ($cart["rooms"] as $r) { if ($r["in"] < $in) { $in = $r["in"]; } if ($r["out"] > $out) { $out = $r["out"]; } $gc += $r["guests"]; }
            }
            $code = new_booking_code($conn);
            db_query($conn, "INSERT INTO reservations (booking_code, guest_id, room_id, check_in, check_out, guests_count, total_amount, special_requests, payment_plan, booking_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", "siissidsis",
                array($code, $guest_id, $first_room, $in, $out, $gc, $cart["total"], $notes != "" ? $notes : null, $plan, $btype));
            $rid = mysqli_insert_id($conn);
            deposit_attach($conn, $rid, $btype);
            if ($ev) { $rid0 = $rid; db_query($conn, "INSERT INTO reservation_rooms (reservation_id, room_id, check_in, check_out, guests_count, line_total) VALUES (?, ?, ?, ?, ?, ?)", "iissid", array($rid0, $ev["hall_id"], $ev["start"], $ev["end"], $ev["guests"], $ev["total"])); }
            foreach ($cart["rooms"] as $r) { db_query($conn, "INSERT INTO reservation_rooms (reservation_id, room_id, check_in, check_out, guests_count, line_total) VALUES (?, ?, ?, ?, ?, ?)", "iissid", array($rid, $r["room_id"], $r["in"], $r["out"], $r["guests"], $r["total"])); }
            foreach ($cart["extras"] as $x) { db_query($conn, "INSERT INTO reservation_extras (reservation_id, name, qty, unit_price, total, note) VALUES (?, ?, ?, ?, ?, '')", "isidd", array($rid, $x["name"], $x["qty"], $x["unit"], $x["total"])); }
            foreach ($cart["transport"] as $t) { db_query($conn, "INSERT INTO reservation_transport (reservation_id, kind, location, terminal_id, quote_amount, travel_date, travel_time, passengers, trip_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", "issidssis", array($rid, $t["kind"], $t["location"], $t["terminal_id"], $t["fee"], $t["date"], $t["time"], $t["pax"], isset($t["trip_no"]) ? $t["trip_no"] : "")); }
            $due = round($cart["total"] * $plan / 100, 2);
            db_query($conn, "INSERT INTO payments (reservation_id, amount, method, reference_no, proof_file) VALUES (?, ?, ?, ?, ?)", "idsss", array($rid, $due, $method, $ref, $proof != "" ? $proof : null));
            mysqli_commit($conn);
            cart_clear(); unset($_SESSION["bv_guest"]);   // also clears the terms agreement
            header("Location: /receipt.php?code=" . urlencode($code) . "&email=" . urlencode($email) . "&new=1"); exit;
        } catch (Exception $ex) {
            mysqli_rollback($conn); if ($proof != "") { @unlink(upload_dir() . "/" . $proof); }
            $errors["_top"] = $ex->getMessage();
        }
    }
    $banner = true;
}
$page_title = "Checkout"; include "includes/header.php"; ?>
<section class="wrap"><p class="eyebrow">Reservation</p><h2>Check<em>out</em></h2>
<div class="banner-err" id="errBanner" data-server="<?= $banner ? 1 : "" ?>" style="display:<?= $banner ? "flex" : "none" ?>">⚠ <span><?= isset($errors["_top"]) && $errors["_top"] != "" ? e($errors["_top"]) : "Please check the highlighted fields" ?></span></div>
<div class="twocol"><form method="post" enctype="multipart/form-data" id="checkoutForm" data-grand="<?= (float)$cart["total"] ?>" novalidate><?= csrf_field() ?>
<h3 class="step"><span class="numb">1</span>Guest details</h3>
<div class="panel" style="display:grid;gap:1rem"><div class="two"><?= field("first_name", "First name *", $errors, $P["first_name"] ?? "", 'autocomplete="given-name" maxlength="50"') ?><?= field("last_name", "Last name *", $errors, $P["last_name"] ?? "", 'autocomplete="family-name" maxlength="50"') ?></div>
<div class="two"><?= field("email", "Email *", $errors, $P["email"] ?? "", 'autocomplete="email" maxlength="100"', "email") ?><?= field("phone", "Contact number *", $errors, $P["phone"] ?? "", 'autocomplete="tel" inputmode="numeric" placeholder="" maxlength="13"', "tel") ?></div>
<?= field("address", "Address (Optional)", $errors, $P["address"] ?? "", 'autocomplete="street-address" maxlength="250" placeholder=""') ?>
<div class="field"><label for="f_req" style="display:block">Special requests (Optional)</label><textarea id="f_req" name="special_requests" rows="3" maxlength="500" ><?= e($P["special_requests"] ?? "") ?></textarea></div></div>
<h3 class="step"><span class="numb">2</span>Payment</h3><?php payment_block($errors, $P, $cart["total"]); echo deposit_agree_html($dep_amt, $errors, $P); ?>
<p class="muted" style="margin-top:1rem">By submitting you confirm the details above are correct. Your booking is confirmed once our staff verifies your payment.</p></form>
<aside class="summary"><div class="top"><small>SUMMARY</small><h3>Your reservation</h3></div><div class="body">
<?php if ($cart["event"]) { $v = $cart["event"]; ?><div class="srow"><span><b>Event Hall · <?= e($v["type"]) ?></b><br><small><?= e(date_nice($v["start"])) ?> → <?= e(date_nice($v["end"])) ?> · <?= (int)$v["nights"] ?> night<?= $v["nights"] > 1 ? "s" : "" ?> · <?= (int)$v["guests"] ?> guest<?= $v["guests"] > 1 ? "s" : "" ?></small></span><b><?= money($v["total"]) ?></b></div><?php } ?>
<?php foreach ($cart["rooms"] as $r) { ?><div class="srow"><span><b><?= e($r["type"]) ?> · <?= e($r["unit"]) ?></b><br><small><?= e(date_nice($r["in"])) ?> → <?= e(date_nice($r["out"])) ?> · <?= (int)$r["nights"] ?> night<?= $r["nights"] > 1 ? "s" : "" ?> · <?= (int)$r["guests"] ?> guest<?= $r["guests"] > 1 ? "s" : "" ?></small></span><b><?= money($r["total"]) ?></b></div><?php } ?>
<?php foreach ($cart["extras"] as $x) { ?><div class="srow"><span><?= e($x["name"]) ?> × <?= (int)$x["qty"] ?></span><b><?= money($x["total"]) ?></b></div><?php } ?>
<?php foreach ($cart["transport"] as $t) { ?><div class="srow"><span><?= $t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off" ?><br><small><?= e($t["location"]) ?> · <?= e(date_nice($t["date"])) ?></small></span><b><?= money($t["fee"]) ?></b></div><?php } ?>
<hr class="sline"><div class="srow"><b>Grand total</b><b data-grandtxt><?= money($cart["total"]) ?></b></div>
<div class="due"><span data-planlabel>Due now (50% downpayment)</span><span data-due></span></div><div class="srow muted"><span>Balance upon check-in</span><span data-bal></span></div><?php if ($dep_amt > 0) { ?><div class="srow muted"><span>Refundable security deposit<br><small>paid with your balance</small></span><span><?= money($dep_amt) ?></span></div><?php } ?>
<button class="btn gold full" type="submit" form="checkoutForm" data-submit style="margin-top:.8rem">Submit reservation</button>
<button class="btn2 full" type="button" id="editCart" style="margin-top:.6rem" onclick="window.bvOpenCart()">Edit cart</button></div></aside></div></section>
<?php include "includes/footer.php"; ?>

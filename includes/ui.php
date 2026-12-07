<?php
require_once __DIR__ . "/photos.php";
// Small pieces of page HTML used by more than one page.
function type_units($conn, $type_id) {
    $u = array(); $q = db_query($conn, "SELECT id, room_name FROM rooms WHERE room_type_id=? ORDER BY id", "i", array($type_id));
    while ($r = mysqli_fetch_assoc($q)) { $u[] = $r; } return $u;
}
function room_cards($conn, $types) {
    $badge = array("Standard Room" => "COUPLES & FRIENDS", "Family Room" => "BEST FOR FAMILIES");
    $sub = array("Standard Room" => "Room", "Family Room" => "Family Room");
    foreach ($types as $t) {
        $units = type_units($conn, $t["id"]);
        // photos: from includes/photos.php (per unit); falls back to the pictures saved in the database
        $pm = bv_unit_photos(); $imgs = array(); $uimgs = array();
        foreach ($units as $u) {   // photos staff manage in Admin > Rooms; the pictures that shipped with the site are the fallback
            $files = site_photo_files($conn, "room", $u["id"]); if (!$files && isset($pm[$u["room_name"]])) { $files = $pm[$u["room_name"]]; }
            if ($files) { $uimgs[$u["room_name"]] = $files; foreach ($files as $f) { $imgs[] = $f; } }
        }
        if (!$imgs) { $imgs = array_values(array_filter(array_map("trim", explode(",", $t["images"] != "" ? $t["images"] : $t["image"])))); }
        $cover = $imgs ? $imgs[0] : $t["image"];
        $capl = room_capacity_label($t);
        $feat = array_values(array_filter(array_map("trim", preg_split('/\R/', (string)($t["features"] ?? "")))));
        $payload = array("id" => (int)$t["id"], "name" => $t["name"], "desc" => $t["description"], "full" => trim((string)($t["full_description"] ?? "")), "features" => $feat, "capLabel" => $capl, "rate" => (float)$t["rate"], "base" => (int)$t["base_capacity"], "max" => (int)$t["max_capacity"], "fee" => (float)$t["extra_fee"], "images" => $imgs, "unitImages" => (object)$uimgs,
            "units" => array_map(function ($u) { return array("id" => (int)$u["id"], "name" => $u["room_name"]); }, $units));
        $json = e(json_encode($payload)); ?>
<article class="card room"><div class="cardimg"><img src="<?= e(photo_url($cover)) ?>" alt="<?= e($t["name"]) ?>" loading="lazy"><span class="badge"><?= e(isset($badge[$t["name"]]) ? $badge[$t["name"]] : "ROOM") ?></span><span class="cap"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg><?= e($capl) ?></span>
<button type="button" class="detail vd" data-room="<?= $json ?>" aria-label="View details of <?= e($t["name"]) ?>">View details <span aria-hidden="true">›</span></button></div>
<div class="pad"><div class="rowbetween"><div><h3><?= e($t["name"]) ?></h3><div class="units"><?php echo e(implode(" · ", array_map(function ($u) { return $u["room_name"]; }, $units))); ?></div></div><div class="priceblk"><b><?= money($t["rate"]) ?></b><small>per night</small></div></div>
<p class="muted"><?= e($t["description"]) ?></p></div></article>
<?php }
}
function room_dialog() { ?>
<dialog id="roomDialog" class="rdialog" aria-label="Room details"><div class="mgrid"><div class="slider"><img id="rImg" src="" alt=""><button class="nav-btn prev" id="rPrev" aria-label="Previous photo" type="button">‹</button><button class="nav-btn next" id="rNext" aria-label="Next photo" type="button">›</button><span class="count" id="rCount"></span><span class="dots" id="rDots" aria-hidden="true"></span></div>
<div class="mbody"><button class="x dx" data-close type="button" aria-label="Close">✕</button><p class="eyebrow" id="rEyebrow">Room details</p><h3 id="rName"></h3><p class="muted" id="rDesc"></p><ul class="feat" id="rFeat"></ul>
<p class="seelbl">See each room</p><div class="unitpick" id="rUnits"></div>
<div class="statcard" id="rChips"></div>
<p class="timesline"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>Check-in 2:00 PM · Check-out 12:00 NN</p>
<div class="two"><label class="field">Check-in<input type="date" id="rIn"></label><label class="field">Check-out<input type="date" id="rOut"></label></div>
<div class="qrow"><span class="field">Guests</span><div class="stepper"><button type="button" data-d="-1" aria-label="Fewer guests">−</button><input id="rGuests" type="number" min="1" max="3" value="2" readonly><button type="button" data-d="1" aria-label="More guests">+</button></div></div>
<p class="mnote" id="rExtraNote" style="display:none"></p><div class="merr" id="rErr" style="display:none"></div>
<div class="mfoot"><div><small>Nightly rate</small><b class="nightly" id="rNight"></b><span class="muted" id="rPrice">Select your dates</span></div><button type="button" class="btn gold" id="rAdd" disabled>Select a unit</button></div></div></div></dialog>
<?php }
function terms_items() {
    return array(
        array("Booking & downpayment", "A 50% downpayment (or full payment) secures your reservation. Your booking stays <i>pending</i> until our staff verifies your payment. The balance is paid at check-in (2:00 PM)."),
        array("Cancellation", "Cancelling less than 3 days before check-in is non-refundable. Cancellations made 3 days or more before check-in are handled by the front desk."),
        array("Check-in & check-out", "Check-in is 2:00 PM and check-out is 12:00 NN. Late check-out is an add-on and subject to availability."),
        array("Extra guests", "Guests beyond a room's included capacity are charged the extra-person fee per night. Please do not exceed the maximum capacity."),
        array("Damage & loss", "Guests are billed for damage or loss to hotel property."),
        array("Security deposit", "A refundable security deposit is paid together with your remaining balance before check-in. You do not wait for a room inspection at check-out: the deposit is returned within a few days, less any documented damage."),
        array("No smoking", "Smoking is not allowed in guest rooms or the Event Hall. A ₱2,000 fine applies."),
        array("Quiet hours", "Please keep noise low after 10:00 PM."),
        array("Transport", "Pickups and drop-offs use a fixed rate per terminal, shown before you add the transfer to your cart. The fee is part of your reservation total."));
}

// The policy cards shown in the "Before you pay" window. They come from Admin > Settings > Policies (title line + text, blocks separated by a blank line).
function policy_items($conn) {
    $out = array();
    foreach (preg_split('/\n\s*\n/', trim(setting($conn, "policies", ""))) as $blk) {
        $ln = explode("\n", trim($blk), 2); if (trim($ln[0]) == "" || !isset($ln[1]) || trim($ln[1]) == "") { continue; }
        $out[] = array(trim($ln[0]), trim($ln[1]));
    }
    if (!$out) { foreach (terms_items() as $ti) { $out[] = array(strip_tags($ti[0]), strip_tags($ti[1])); } }
    return $out;
}
// Opens when the guest presses "Proceed to checkout" in the cart. Agree & continue stays off until the box is ticked.
function cart_terms_dialog($conn) { ?>
<dialog id="cartTerms" class="ctdlg" aria-label="Terms and conditions"><div class="ct-in">
<button class="ct-x" type="button" data-ct-close aria-label="Close">✕</button>
<span class="ct-pill">BEFORE YOU PAY</span><h3>Terms &amp; Conditions</h3>
<p class="ct-sub">Please read our stay policies. Check-in 2:00 PM · Check-out 12:00 NN · Open Monday to Sunday.</p>
<div class="ct-list"><?php foreach (policy_items($conn) as $i => $it) { echo '<div class="ct-item"><b>' . ($i + 1) . '. ' . e($it[0]) . '</b><p>' . e($it[1]) . '</p></div>'; } ?></div>
<label class="ct-agree"><input type="checkbox" id="ctBox"><span>I have read and agree to the Terms &amp; Conditions of Bella Vista Hotel &amp; Events Place.</span></label>
<div class="ct-foot"><button type="button" class="ct-back" data-ct-close>Back to cart</button><button type="button" class="ct-go" id="ctGo" disabled>Agree &amp; continue</button></div>
</div></dialog>
<?php }
function terms_list() { ?>
<div class="terms"><ol><?php foreach (terms_items() as $ti) { echo '<li><b>' . str_replace("&", "&amp;", $ti[0]) . '.</b> ' . $ti[1] . '</li>'; } ?></ol></div>
<?php }
function terms_dialog() { ?>
<dialog id="termsDialog" aria-label="Terms and conditions"><div class="mbody" style="padding:1.8rem"><button class="x dx" data-close type="button" aria-label="Close">✕</button><p class="eyebrow">Please read</p><h3>Terms &amp; Conditions</h3>
<?php terms_list(); ?>
<div class="btnrow"><button class="btn2" data-close type="button">Close</button><button class="btn gold" id="termsAccept" type="button">I agree</button></div></div></dialog>
<?php }
// Little helper: a text field with label + inline error
function field($name, $label, $errors, $val = "", $attrs = "", $type = "text") {
    $err = isset($errors[$name]) ? $errors[$name] : "";
    return '<div class="field ' . ($err ? "has-err" : "") . '" data-f="' . e($name) . '"><label for="f_' . e($name) . '" style="display:block">' . $label . '</label><input id="f_' . e($name) . '" type="' . $type . '" name="' . e($name) . '" value="' . e($val) . '" ' . $attrs . '><div class="ferr">' . e($err) . '</div></div>';
}
// The payment block (plan, wallet tabs, reference, proof, agreement). Shared by checkout and event reservation.
function payment_block($errors, $post, $plan_label_total) { $plan = isset($post["pay_option"]) && $post["pay_option"] == "100" ? "100" : "50"; $m = isset($post["method"]) && in_array($post["method"], array("GCash", "Maya", "Bank")) ? $post["method"] : "GCash"; ?>
<div class="plans"><label class="planbox"><input type="radio" name="pay_option" value="50" <?= $plan == "50" ? "checked" : "" ?>><b>50% DOWNPAYMENT</b><small>Balance is settled upon check-in</small></label>
<label class="planbox"><input type="radio" name="pay_option" value="100" <?= $plan == "100" ? "checked" : "" ?>><b>FULL PAYMENT</b><small>Settle everything now</small></label></div>
<h4 class="step" style="font-size:1.2rem;margin-top:1.6rem">Pay by</h4>
<div class="tabs" id="payTabs" role="tablist"><button type="button" data-m="GCash">GCash</button><button type="button" data-m="Maya">Maya</button><button type="button" data-m="Bank">Bank</button></div>
<input type="hidden" name="method" id="method" value="<?= e($m) ?>">
<div class="panel"><div class="acct" id="acctBox"></div><div class="amountdue"><div><small data-planlabel>DUE NOW</small><span style="font-size:.8rem;opacity:.8">Send this exact amount</span></div><b data-due></b></div></div>
<div style="display:grid;gap:1rem;margin-top:1.2rem">
<?= field("reference", "Transaction reference number *", $errors, isset($post["reference"]) ? $post["reference"] : "", 'placeholder="e.g. 1234 567 890123" maxlength="40"') ?>
<div class="field <?= isset($errors["proof"]) ? "has-err" : "" ?>" data-f="proof"><label>Proof of payment (screenshot, optional)</label><div class="uploadbox"><input type="file" name="proof" id="proof" accept="image/jpeg,image/png,image/webp"><span>📎 <b id="proofName">Tap to upload a screenshot</b><br><small class="muted">JPG, PNG or WEBP · max 3 MB</small></span><img id="preview" alt="Proof preview"></div><div class="ferr" id="proofErr"><?= isset($errors["proof"]) ? e($errors["proof"]) : "" ?></div></div>
<div class="field <?= isset($errors["agree_down"]) ? "has-err" : "" ?>" data-f="agree_down"><label class="check"><input type="checkbox" name="agree_down" <?= isset($post["agree_down"]) ? "checked" : "" ?>><span data-agreedown></span></label><div class="ferr"><?= isset($errors["agree_down"]) ? e($errors["agree_down"]) : "" ?></div></div>
</div>
<?php }
// Small inline SVG icons (Lucide-style outlines) used by the event reservation page
function ev_icon($name, $size = 16) {
    $d = array(
        "calendar" => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        "users" => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        "check" => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        "x" => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>',
        "clock" => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        "send" => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        "phone" => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
        "wallet" => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        "bank" => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2M10 6h4M10 10h4M10 14h4M10 18h4"/>',
        "image" => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
    );
    return '<svg class="ico" width="' . (int)$size . '" height="' . (int)$size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d[$name] . '</svg>';
}
// Section 3 of the event reservation page: terms, payment plan, wallet / bank tabs, reference number, proof upload, downpayment agreement.
// The account details shown for each tab live in events.php ($accts), so you can edit them in one place.
function event_payment_block($errors, $post, $total) {
    $plan = isset($post["pay_option"]) && $post["pay_option"] == "100" ? "100" : "50";
    $m = isset($post["method"]) && in_array($post["method"], array("GCash", "Maya", "Bank")) ? $post["method"] : "GCash";
    $half = $total / 2; $err = function ($k) use ($errors) { return isset($errors[$k]) ? e($errors[$k]) : ""; }; ?>
<div class="field evterms <?= isset($errors["agree"]) ? "has-err" : "" ?>" data-f="agree"><label class="evcheck"><input type="checkbox" name="agree" <?= isset($post["agree"]) ? "checked" : "disabled" ?> title="Open the Terms &amp; Conditions first"><span>I have read and agree to the <a href="#" data-terms>Terms &amp; Conditions</a>, including the downpayment, cancellation, damage, no-smoking and quiet-hours policies.</span></label><div class="ferr"><?= $err("agree") ?></div></div>
<div class="evterms-full" id="termsInline" hidden><?php terms_list(); ?><button class="btn gold" id="termsAccept" type="button">I agree to the terms</button></div>
<p class="evlbl">Payment plan</p>
<div class="evplans"><label class="evplan"><input type="radio" name="pay_option" value="50" <?= $plan == "50" ? "checked" : "" ?>><span class="t">50% DOWNPAYMENT</span><b data-ev-half><?= money($half) ?></b><small>Balance of <span data-ev-half><?= money($half) ?></span> is settled upon check-in.</small></label>
<label class="evplan"><input type="radio" name="pay_option" value="100" <?= $plan == "100" ? "checked" : "" ?>><span class="t">FULL PAYMENT</span><b data-ev-full><?= money($total) ?></b><small>Settle everything now; nothing to pay at check-in.</small></label></div>
<div class="evpay"><div class="evpayhd"><b>E-wallet / bank transfer</b><span class="evpill">Verified by our front desk</span></div>
<div class="evtabs" id="payTabs" role="tablist"><button type="button" data-m="GCash"><?= ev_icon("phone") ?>GCash</button><button type="button" data-m="Maya"><?= ev_icon("wallet") ?>Maya</button><button type="button" data-m="Bank"><?= ev_icon("bank") ?>Bank</button></div>
<input type="hidden" name="method" id="method" value="<?= e($m) ?>">
<div class="evsend" id="acctBox"></div>
<div class="field evgap <?= isset($errors["reference"]) ? "has-err" : "" ?>" data-f="reference"><label for="f_reference">Transaction reference number *</label><input id="f_reference" type="text" name="reference" value="<?= e(isset($post["reference"]) ? $post["reference"] : "") ?>" placeholder="e.g. 1009 234 567 890" maxlength="40" autocomplete="off"><div class="ferr"><?= $err("reference") ?></div></div>
<div class="field evgap <?= isset($errors["proof"]) ? "has-err" : "" ?>" data-f="proof"><label>Proof of payment (screenshot, optional)</label><div class="evupload"><input type="file" name="proof" id="proof" accept="image/jpeg,image/png,image/webp"><span class="ic"><?= ev_icon("image", 20) ?></span><span class="tx"><b id="proofName">Choose an image</b><small>JPG, PNG or WEBP, up to 5 MB</small></span><img id="preview" alt="Proof preview"></div><div class="ferr" id="proofErr"><?= $err("proof") ?></div></div></div>
<div class="field evdown <?= isset($errors["agree_down"]) ? "has-err" : "" ?>" data-f="agree_down"><label class="evcheck"><input type="checkbox" name="agree_down" <?= isset($post["agree_down"]) ? "checked" : "" ?>><span data-ev-agreedown></span></label><div class="ferr"><?= $err("agree_down") ?></div></div>
<?php }
// Booking receipt HTML: a centred card with the booking reference in a dashed box, the status, then labelled rows
// (RESERVATION, the rooms or event, EXTRAS, TRANSPORT, PAYMENT). Needs BOTH the code and the email. Returns null when not found.
// $printed_by = "staff" when the front desk prints it from the Staff Portal; empty for the guest's own copy.
function render_receipt($conn, $code, $email, $is_new = false, $printed_by = "") {
    $b = mysqli_fetch_assoc(db_query($conn, "SELECT r.*, g.full_name, g.email, g.phone, g.address, rm.room_name FROM reservations r JOIN guests g ON r.guest_id=g.id JOIN rooms rm ON r.room_id=rm.id WHERE r.booking_code=? AND LOWER(g.email)=LOWER(?)", "ss", array($code, $email)));
    if (!$b) { return null; }
    $id = (int)$b["id"]; $rooms = array(); $extras = array(); $trans = array(); $pays = array();
    $q = db_query($conn, "SELECT x.*, rm.room_name, rt.name AS type_name FROM reservation_rooms x JOIN rooms rm ON x.room_id=rm.id JOIN room_types rt ON rm.room_type_id=rt.id WHERE x.reservation_id=? ORDER BY x.id", "i", array($id)); while ($r = mysqli_fetch_assoc($q)) { $rooms[] = $r; }
    $q = db_query($conn, "SELECT * FROM reservation_extras WHERE reservation_id=? ORDER BY id", "i", array($id)); $extra_sum = 0; while ($r = mysqli_fetch_assoc($q)) { $extras[] = $r; $extra_sum += $r["total"]; }
    $q = db_query($conn, "SELECT * FROM reservation_transport WHERE reservation_id=? ORDER BY id", "i", array($id)); while ($r = mysqli_fetch_assoc($q)) { $trans[] = $r; }
    $q = db_query($conn, "SELECT * FROM payments WHERE reservation_id=? ORDER BY id", "i", array($id)); $paid = 0; while ($r = mysqli_fetch_assoc($q)) { $pays[] = $r; $paid += $r["amount"]; }
    $first = $pays ? $pays[0] : null; $plan = (int)$b["payment_plan"]; $chg = array(); $chg_sum = 0; $cq2 = db_query($conn, "SELECT label, amount FROM reservation_charges WHERE reservation_id=? ORDER BY id", "i", array($id)); while ($cq2 && ($c2 = mysqli_fetch_assoc($cq2))) { $chg[] = $c2; $chg_sum += $c2["amount"]; }
    $room_total = $b["total_amount"] - $extra_sum - $chg_sum;
    $ref_sum = (float)mysqli_fetch_row(db_query($conn, "SELECT COALESCE(SUM(amount),0) FROM refunds WHERE reservation_id=?", "i", array($id)))[0];
    $is_event = $b["booking_type"] == "event";
    $methods = array("BDO Transfer" => "Bank transfer (BDO)");
    $balance = max(0, $b["total_amount"] - $paid);
    if ($b["status"] == "pending") { $pay_state = "awaiting verification"; }
    elseif ($paid > 0 && $paid >= $b["total_amount"]) { $pay_state = "paid"; }
    elseif ($paid > 0) { $pay_state = "partially paid"; }
    else { $pay_state = "unpaid"; }
    $pm = function ($n) { return fmod((float)$n, 1.0) == 0.0 ? money($n) : money2($n); };   // whole pesos stay short: ₱2,850
    $row = function ($label, $value, $cls = "", $raw = false) { return '<div class="rc-row' . ($cls != "" ? " " . $cls : "") . '"><span>' . e($label) . '</span><b>' . ($raw ? $value : e($value)) . '</b></div>'; };

    $h = '<div class="rcwrap"><div class="receipt" id="receipt"><div class="rc-head"><h2>Bella Vista</h2><p>Reservation receipt</p></div>'
        . '<div class="rc-code" role="text" aria-label="Booking reference ' . e($b["booking_code"]) . '">' . e($b["booking_code"]) . '</div>'
        . '<p class="rc-status ' . e($b["status"]) . '">' . e(status_label($b["status"])) . '</p>';

    $h .= '<div class="rc-sec">Reservation</div>' . $row("Name", $b["full_name"]) . $row("Phone", $b["phone"]) . $row("Email", $b["email"])
        . $row("Booking", $is_event ? "Event hall" : "Room stay") . $row("Submitted", date_nice($b["created_at"]));

    // the room(s) or the event: one block of rows each
    $lines = array();
    if ($rooms) {
        foreach ($rooms as $r) { $lines[] = array("name" => $r["type_name"] == $r["room_name"] ? $r["type_name"] : $r["type_name"] . " · " . $r["room_name"], "in" => $r["check_in"], "out" => $r["check_out"], "guests" => (int)$r["guests_count"], "amount" => $r["line_total"]); }
    } else {
        $lines[] = array("name" => $b["room_name"], "in" => $b["check_in"], "out" => $b["check_out"], "guests" => (int)$b["guests_count"], "amount" => $room_total);
    }
    $h .= '<div class="rc-sec">' . ($is_event ? "Event" : (count($lines) > 1 ? "Rooms" : "Room")) . '</div>';
    foreach ($lines as $i => $ln) {
        $n = max(1, round(count_nights($ln["in"], $ln["out"])));
        if ($i > 0) { $h .= '<div class="rc-split"></div>'; }
        if ($is_event) {
            $h .= $row("Venue", $ln["name"]) . $row("Date", $ln["in"] == $ln["out"] ? date_nice($ln["in"]) : date_nice($ln["in"]) . " → " . date_nice($ln["out"]));
        } else {
            $h .= $row("Room", $ln["name"]) . $row("Check-in", date_nice($ln["in"])) . $row("Check-out", date_nice($ln["out"])) . $row("Nights", (string)$n);
        }
        $h .= $row("Guests", (string)$ln["guests"]) . $row("Amount", $pm($ln["amount"]));
    }

    if ($extras) {
        $h .= '<div class="rc-sec">Extras</div>';
        foreach ($extras as $x) {
            $h .= $row($x["name"] . " × " . (int)$x["qty"], $pm($x["total"]));
            if ($x["note"] != "") { $h .= '<p class="rc-note">' . e($x["note"]) . '</p>'; }
        }
    }
    if ($chg) {
        $h .= '<div class="rc-sec">Charges</div>';
        foreach ($chg as $c3) { $h .= $row($c3["label"], $pm($c3["amount"])); }
    }
    if ($trans) {
        $h .= '<div class="rc-sec">Transport</div>';
        foreach ($trans as $t) {
            $h .= $row($t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off", $t["quote_amount"] !== null ? $pm($t["quote_amount"]) : "Included")
                . '<p class="rc-note">' . e($t["location"]) . ' · ' . e(date_nice($t["travel_date"])) . ' ' . e($t["travel_time"]) . ' · ' . (int)$t["passengers"] . ' pax · ' . e($t["quote_status"] == "pending" ? "Requested" : ucfirst($t["quote_status"])) . '</p>';
        }
    }

    $h .= '<div class="rc-sec pay">Payment</div>'
        . $row("Payment plan", $plan == 100 ? "Full payment" : "50% downpayment")
        . $row("Method", $first ? (isset($methods[$first["method"]]) ? $methods[$first["method"]] : $first["method"]) : "—")
        . $row("Reference #", $first ? (string)$first["reference_no"] : "—")
        . '<div class="rc-sum">'
        . $row("Total", $pm($b["total_amount"]), "strong") . $row("Paid", $pm($paid)) . ($ref_sum > 0 ? $row("Refunded", $pm($ref_sum)) : "") . $row($is_event ? "Balance (due on the event day)" : "Balance (due at check-in)", $pm($balance)) . $row("Payment status", $pay_state)
        . '</div>';
    if ((float)$b["deposit_amount"] > 0) {   // refundable security deposit
        $h .= '<div class="rc-sec">Security deposit (refundable)</div>' . $row("Amount", $pm($b["deposit_amount"])) . $row("Status", deposit_status_label($b["deposit_status"]));
        if ($b["deposit_status"] == "due") { $h .= '<p class="rc-note">Paid together with your remaining balance before check-in. Returned after check-out, less any documented damage.</p>'; }
        if ((float)$b["deposit_deducted"] > 0) { $h .= $row("Deducted", $pm($b["deposit_deducted"])) . ($b["deposit_reason"] != "" ? '<p class="rc-note">' . e($b["deposit_reason"]) . '</p>' : ''); }
    }

    if ($b["special_requests"]) { $h .= '<div class="rc-sec">Special requests</div><p class="rc-text">' . e($b["special_requests"]) . '</p>'; }
    if ($b["status"] == "pending" && $printed_by == "") { $h .= '<p class="rc-text muted">Our front desk is verifying your payment. We will email you once it is confirmed. You can check the live status any time with your booking reference and email on the Find booking page.</p>'; }
    $h .= '<p class="rc-foot">' . ($printed_by != "" ? "Printed " . e(date("n/j/Y, g:i:s A")) . " by " . e($printed_by) : "Issued " . e(date("n/j/Y, g:i A"))) . '.</p></div>'
        . '<div class="ract noprint">' . ($printed_by != "" ? '<button class="btn2" type="button" onclick="window.close()">Close</button>' : '<a class="btn2" href="/index.php">Close</a>')
        . '<button class="btn" type="button" onclick="window.print()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Print</button></div></div>';
    return $h;
}

// Extras preview for the home page: filter pills + the first 6 add-ons. Clicking a card opens the add-to-cart window (extras_dialog).
function extras_section($conn, $limit = 6) {
    $cat_label = array("Spa & Wellness" => "Spa & Wellness", "Food & Dining" => "Food & Dining", "Celebration Setup" => "Special Setups", "Stay Upgrades" => "Stay Upgrades");
    $list = array(); $cats = array();
    $q = mysqli_query($conn, "SELECT * FROM extras WHERE category<>'Transfers & Pickup' AND active=1 ORDER BY id LIMIT " . (int)$limit);
    while ($x = mysqli_fetch_assoc($q)) { $x["cat"] = isset($cat_label[$x["category"]]) ? $cat_label[$x["category"]] : $x["category"]; $list[] = $x; if (!in_array($x["cat"], $cats)) { $cats[] = $x["cat"]; } }
    $room_cap = cart_room_cap($conn);
    $label = array("person" => "per person", "pn" => "per person, per night", "once" => "fixed rate"); ?>
<div class="filters center"><button type="button" class="on" data-cat="all">All services</button><?php foreach ($cats as $c) { echo '<button type="button" data-cat="' . e($c) . '">' . e($c) . '</button>'; } ?></div>
<div class="grid xg3"><?php foreach ($list as $x) {
    $image = $x["image"] ? $x["image"] : "lobby.jpg"; $dsc = (string)$x["description"]; $cap = extra_cap($x, $room_cap);
    $data = e(json_encode(array("id" => (int)$x["id"], "name" => $x["name"], "price" => (float)$x["price"], "rule" => $x["rule"], "img" => $image, "desc" => $dsc, "cat" => $x["cat"], "own_cap" => (int)$x["max_qty"]))); ?>
<div><article class="card extra" tabindex="0" role="button" data-cat="<?= e($x["cat"]) ?>" data-extra="<?= $data ?>"><div class="pad"><div class="rowbetween"><span class="tag"><?= e($x["cat"]) ?></span><small class="muted"><?= e($label[$x["rule"]]) ?></small></div><img src="<?= e(photo_url($image)) ?>" alt="<?= e($x["name"]) ?>" loading="lazy"><h3><?= e($x["name"]) ?></h3><p class="muted"><?= e($dsc) ?></p><div class="xfoot"><span class="rl">Rate</span><span class="price"><?= money($x["price"]) ?><small><?= e(strtolower($label[$x["rule"]])) ?></small></span></div><span class="btn full xbtn"><?= $room_cap > 0 ? "＋ Add to cart" : "＋ Add a room first" ?></span></div></article></div>
<?php } ?></div>
<?php }
function cart_icon($size = 18) { return '<svg class="ico" width="' . (int)$size . '" height="' . (int)$size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h9.6a1 1 0 0 0 1-.8L21 7H6"/></svg>'; }
// Rate label shown on each extras card
function extra_rate_label($x) {
    if ($x["rule"] == "person") { return "Per person"; }
    if ($x["rule"] == "pn") { return "Per person · per night"; }
    return $x["name"] == "Sunset Wine & Cheese Basket" ? "One-time fee" : "Fixed rate";
}
// Full card used on the Extras page. The whole card (and its button) opens the add-to-cart window.
function extra_card($x, $room_cap) {
    $image = $x["image"] ? $x["image"] : "lobby.jpg"; $dsc = (string)$x["description"];
    $data = e(json_encode(array("id" => (int)$x["id"], "name" => $x["name"], "price" => (float)$x["price"], "rule" => $x["rule"], "img" => $image, "desc" => $dsc, "cat" => $x["cat"], "rate" => extra_rate_label($x), "own_cap" => (int)$x["max_qty"]))); ?>
<div><article class="card extra xcard" tabindex="0" role="button" data-cat="<?= e($x["cat"]) ?>" data-extra="<?= $data ?>"><div class="pad"><div class="xmeta"><span class="tag"><?= e($x["cat"]) ?></span><small><?= e(extra_rate_label($x)) ?></small></div><img src="<?= e(photo_url($image)) ?>" alt="<?= e($x["name"]) ?>" loading="lazy"><h3><?= e($x["name"]) ?></h3><p class="muted"><?= e($dsc) ?></p><div class="xfoot"><span class="rl">Rate</span><span class="price"><?= money($x["price"]) ?><small><?= e(strtolower(extra_rate_label($x))) ?></small></span></div><span class="btn full xbtn"><?= $room_cap > 0 ? "＋ Add to cart" : "＋ Add a room first" ?></span></div></article></div>
<?php }
function extras_dialog() { ?>
<dialog id="extraDialog" class="xdlg" aria-labelledby="eName"><div class="xmodal"><button class="xclose" data-close type="button" aria-label="Close">×</button>
<p class="xcat" id="eCat"></p><h3 id="eName"></h3><p class="xprice" id="ePrice"></p>
<div id="eQtyBox" class="xguests"><div class="qrow"><span class="xlabel" id="eQtyLabel">Guests</span><div class="stepper"><button type="button" data-d="-1" aria-label="Fewer guests">−</button><input id="eQty" type="number" min="1" max="3" value="1" readonly><button type="button" data-d="1" aria-label="More guests">+</button></div></div><p class="mnote" id="eCapNote"></p></div>
<div class="xinfo" role="note"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg><span>Our front desk will contact you to schedule this with your stay.</span></div>
<div class="merr" id="eErr" style="display:none"></div>
<div class="qrow xsub"><span>Subtotal</span><b class="subtotal" id="eSub"></b></div>
<button type="button" class="btn full xadd" id="eAdd"><?= cart_icon() ?> Add to cart</button></div></dialog>
<?php }

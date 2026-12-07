<?php
require_once __DIR__ . "/../includes/mailer.php";
// Shared engine for "Room reservations" (type stay) and "Event Hall reservations" (type event).
// Used by admin/reservations.php and admin/events.php.

function res_unit_ids($conn, $id) {
    $ids = array(); $q = db_query($conn, "SELECT room_id FROM reservation_rooms WHERE reservation_id=?", "i", array($id));
    while ($q && ($r = mysqli_fetch_assoc($q))) { $ids[] = (int)$r["room_id"]; }
    if (!$ids) { $r = mysqli_fetch_assoc(db_query($conn, "SELECT room_id FROM reservations WHERE id=?", "i", array($id))); if ($r) { $ids[] = (int)$r["room_id"]; } }
    return $ids;
}
require_once __DIR__ . "/_csv.php";
function res_refunded($conn, $id) { $r = mysqli_fetch_row(db_query($conn, "SELECT COALESCE(SUM(amount),0) FROM refunds WHERE reservation_id=?", "i", array($id))); return (float)$r[0]; }
// Refund policy: a cancellation made less than 3 days before check-in is non-refundable. The 3 days are counted from the day it was
// cancelled (not from today), so the answer never changes as time passes. A rejected reservation ends at "Confirm reject": no refund step.
function res_refund_ok($r) {
    if ($r["status"] == "rejected") { return false; }
    if ($r["status"] != "cancelled") { return false; }
    $from = !empty($r["cancelled_at"]) ? date("Y-m-d", strtotime($r["cancelled_at"])) : date("Y-m-d");
    return (int)floor((strtotime($r["check_in"]) - strtotime($from)) / 86400) >= 3;
}
function res_paid($conn, $id) { $r = mysqli_fetch_row(db_query($conn, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id=?", "i", array($id))); return (float)$r[0]; }

// ---------- create: walk-in / phone room reservation ----------
function res_create_walkin($conn) {
    $type_id = (int)post("room_type_id"); $in = post("check_in"); $out = post("check_out"); $guests = (int)post("guests", 1);
    $first = post("first_name"); $last = post("last_name"); $email = post("email"); $phone = post("phone");
    $t = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM room_types WHERE id=? AND name<>'Event Hall'", "i", array($type_id)));
    if (!$t) { return "Please choose a room type."; }
    if (!valid_date($in) || !valid_date($out)) { return "Please choose check-in and check-out dates."; }
    if ($in < date("Y-m-d")) { return "Check-in cannot be in the past."; }
    if ($out <= $in) { return "Check-out must be after check-in."; }
    $nights = (int)count_nights($in, $out);
    if ($nights > 30) { return "Stays are limited to 30 nights."; }
    if ($guests < 1 || $guests > (int)$t["max_capacity"]) { return $t["name"] . " allows up to " . (int)$t["max_capacity"] . " guests."; }
    if (trim($first) == "") { return "Please enter the guest's first name."; }
    if (trim($last) == "") { return "Please enter the guest's last name."; }
    $name = trim($first . " " . $last);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { return "Please enter a valid email address."; }
    if (trim($phone) == "") { return "Please enter the guest's contact number."; }
    if (!valid_phone($phone)) { return "Please enter a valid contact number."; }
    $total = compute_total($t, $nights, $guests);
    mysqli_begin_transaction($conn);
    try {
        db_query($conn, "SELECT id FROM rooms WHERE room_type_id=? FOR UPDATE", "i", array($type_id));
        $unit = find_free_room($conn, $type_id, $in, $out);
        if (!$unit) { throw new Exception("No " . $t["name"] . " unit is free on those dates."); }
        db_query($conn, "INSERT INTO guests (full_name, email, phone) VALUES (?, ?, ?)", "sss", array($name, $email, $phone));
        $gid = mysqli_insert_id($conn); $code = new_booking_code($conn);
        db_query($conn, "INSERT INTO reservations (booking_code, guest_id, room_id, check_in, check_out, guests_count, total_amount, special_requests, payment_plan, booking_type, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'stay', 'walkin')", "siissidsi",
            array($code, $gid, $unit, $in, $out, $guests, $total, "Walk-in / phone reservation", (int)setting($conn, "downpayment_percent", "50")));
        $rid = mysqli_insert_id($conn);
        db_query($conn, "INSERT INTO reservation_rooms (reservation_id, room_id, check_in, check_out, guests_count, line_total) VALUES (?, ?, ?, ?, ?, ?)", "iissid", array($rid, $unit, $in, $out, $guests, $total));
        deposit_attach($conn, $rid, "stay");
        mysqli_commit($conn);
    } catch (Exception $ex) { mysqli_rollback($conn); return $ex->getMessage(); }
    flash("Reservation " . $code . " created (pending). Record the downpayment, then approve it.");
    go("/admin/reservations.php?view=" . $rid);
}
// ---------- create: event hall reservation ----------
function res_create_event($conn) {
    $date = post("check_in"); $guests = (int)post("guests", 1); $etype = post("event_type"); if ($etype == "Other" && post("event_type_other") != "") { $etype = "Other: " . mb_substr(post("event_type_other"), 0, 40); } $notes = post("notes");
    $first = post("first_name"); $last = post("last_name"); $email = post("email"); $phone = post("phone");
    $eh = mysqli_fetch_assoc(db_query($conn, "SELECT rt.*, rm.id AS unit_id FROM room_types rt JOIN rooms rm ON rm.room_type_id=rt.id WHERE rt.name='Event Hall' ORDER BY rm.id LIMIT 1"));
    if (!$eh) { return "The Event Hall is not set up in Rooms."; }
    if (!valid_date($date)) { return "Please choose the event date."; }
    if ($date < date("Y-m-d")) { return "The event date cannot be in the past."; }
    if ($guests < 1 || $guests > (int)$eh["max_capacity"]) { return "The Event Hall allows up to " . (int)$eh["max_capacity"] . " guests."; }
    if (trim($first) == "") { return "Please enter the host's first name."; }
    if (trim($last) == "") { return "Please enter the host's last name."; }
    $name = trim($first . " " . $last);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { return "Please enter a valid email address."; }
    if (trim($phone) == "") { return "Please enter the host's contact number."; }
    if (!valid_phone($phone)) { return "Please enter a valid contact number."; }
    if (post("event_type") == "Other" && trim(post("event_type_other")) == "") { return "Please say what type of event it is."; }
    $out = date("Y-m-d", strtotime($date . " +1 day")); $total = compute_total($eh, 1, $guests);
    mysqli_begin_transaction($conn);
    try {
        db_query($conn, "SELECT id FROM rooms WHERE id=? FOR UPDATE", "i", array((int)$eh["unit_id"]));
        if (!room_is_free($conn, (int)$eh["unit_id"], $date, $out)) { throw new Exception("The Event Hall is not available on " . date_nice($date) . "."); }
        db_query($conn, "INSERT INTO guests (full_name, email, phone) VALUES (?, ?, ?)", "sss", array($name, $email, $phone));
        $gid = mysqli_insert_id($conn); $code = new_booking_code($conn);
        $note = "Event: " . ($etype != "" ? $etype : "Event") . ($notes != "" ? " · " . $notes : "");
        db_query($conn, "INSERT INTO reservations (booking_code, guest_id, room_id, check_in, check_out, guests_count, total_amount, special_requests, payment_plan, booking_type, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'event', 'walkin')", "siissidsi",
            array($code, $gid, (int)$eh["unit_id"], $date, $out, $guests, $total, $note, (int)setting($conn, "downpayment_percent", "50")));
        $rid = mysqli_insert_id($conn);
        db_query($conn, "INSERT INTO reservation_rooms (reservation_id, room_id, check_in, check_out, guests_count, line_total) VALUES (?, ?, ?, ?, ?, ?)", "iissid", array($rid, (int)$eh["unit_id"], $date, $out, $guests, $total));
        deposit_attach($conn, $rid, "event");
        mysqli_commit($conn);
    } catch (Exception $ex) { mysqli_rollback($conn); return $ex->getMessage(); }
    flash("Event reservation " . $code . " created (pending). Record the downpayment, then approve it.");
    go("/admin/events.php?view=" . $rid);
}

// ---------- status actions: approve / reject / cancel / check in / check out ----------
function res_action($conn, $page) {
    $id = (int)post("id"); $a = post("action");
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM reservations WHERE id=?", "i", array($id)));
    if (!$r) { flash("Reservation not found.", false); go($page); }
    $s = $r["status"]; $code = $r["booking_code"]; $units = res_unit_ids($conn, $id);
    if ($a == "approve" && $s == "pending") {
        db_query($conn, "UPDATE reservations SET status='approved', verified_at=COALESCE(verified_at, NOW()) WHERE id=?", "i", array($id)); flash_mail($code . " confirmed — payment verified.", notify_reservation($conn, $id), "res", $id);
    } elseif ($a == "reject" && $s == "pending") {
        db_query($conn, "UPDATE reservations SET status='rejected', status_reason=? WHERE id=?", "si", array(mb_substr(post("reason"), 0, 255), $id)); db_query($conn, "UPDATE reservations SET deposit_status='none' WHERE id=? AND deposit_status='due'", "i", array($id)); flash_mail($code . " rejected.", notify_reservation($conn, $id), "res", $id);
    } elseif ($a == "cancel" && in_array($s, array("pending", "approved"))) {
        db_query($conn, "UPDATE reservations SET status='cancelled', status_reason=?, cancelled_at=NOW() WHERE id=?", "si", array(mb_substr(post("reason"), 0, 255), $id)); db_query($conn, "UPDATE reservations SET deposit_status='none' WHERE id=? AND deposit_status='due'", "i", array($id)); flash_mail($code . " cancelled.", notify_reservation($conn, $id), "res", $id);
    } elseif ($a == "checkin" && $s == "approved" && $r["check_in"] > date("Y-m-d")) {
        flash("Too early to check in. This booking opens on " . date_nice($r["check_in"]) . ".", false);
    } elseif ($a == "checkin" && $s == "approved" && (float)$r["total_amount"] - res_paid($conn, $id) > 0.004) {
        flash("Record the remaining balance first. Check-in opens once the payment is complete.", false);
    } elseif ($a == "checkin" && $s == "approved" && (float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "due") {
        flash("Collect the " . money2($r["deposit_amount"]) . " security deposit first. Check-in opens once it is received.", false);
    } elseif ($a == "deposit_collect" && in_array($s, array("approved", "checked_in")) && (float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "due") {
        $mth = in_array(post("dep_method"), array("GCash", "Maya", "Bank", "Cash")) ? post("dep_method") : "Cash"; $dref = trim(post("dep_ref"));
        if ($mth != "Cash" && mb_strlen($dref) < 4) { flash("Enter the reference number of the deposit payment.", false); }
        else {
            db_query($conn, "UPDATE reservations SET deposit_status='held', deposit_method=?, deposit_received_at=NOW() WHERE id=?", "si", array($mth, $id));
            list($ci, $mres) = res_auto_checkin($conn, $id, false);
            if ($ci) { flash_mail($code . ": deposit received. Fully paid, so the booking was checked in automatically.", $mres, "res", $id); } else { flash("Security deposit of " . money2($r["deposit_amount"]) . " received for " . $code . "."); }
        }
    } elseif ($a == "bal_confirm" || $a == "bal_reject") {
        $pid = (int)post("pid"); $own = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM pending_payments WHERE id=? AND reservation_id=? AND status='pending'", "ii", array($pid, $id)));
        if (!$own) { flash("That online payment was already handled.", false); }
        elseif ($a == "bal_reject") { db_query($conn, "UPDATE pending_payments SET status='rejected', reviewed_at=NOW(), note=? WHERE id=?", "si", array(mb_substr(trim(post("note")), 0, 255), $pid)); flash("Online payment rejected. The guest can send it again."); }
        else {
            list($ok, $msg) = bal_confirm($conn, $pid);
            if (!$ok) { flash($msg, false); }
            else { list($ci, $mres) = res_auto_checkin($conn, $id, false); if ($ci) { flash_mail("Balance payment confirmed. " . $code . " is fully paid and was checked in automatically.", $mres, "res", $id); } else { flash("Balance payment confirmed for " . $code . "." . ($r["check_in"] > date("Y-m-d") ? " It checks in automatically on " . date_nice($r["check_in"]) . "." : "")); } }
        }
    } elseif ($a == "deposit_settle" && in_array($s, array("checked_out", "cancelled", "rejected")) && $r["deposit_status"] == "held") {
        res_deposit_settle($conn, $r);
    } elseif ($a == "checkin" && $s == "approved") {
        if (post("collect") == "1") {   // guest pays the remaining balance at the desk
            $left = (float)$r["total_amount"] - res_paid($conn, $id);
            if ($left > 0) { db_query($conn, "INSERT INTO payments (reservation_id, amount, method, reference_no) VALUES (?, ?, 'Cash', 'Balance at check-in')", "id", array($id, $left)); }
        }
        db_query($conn, "UPDATE reservations SET status='checked_in', checked_in_at=NOW() WHERE id=?", "i", array($id));
        foreach ($units as $u) { db_query($conn, "UPDATE rooms SET status='occupied' WHERE id=? AND status='available'", "i", array($u)); }
        flash_mail($code . " checked in.", notify_reservation($conn, $id), "res", $id);
    } elseif ($a == "refund" && $s == "cancelled" && !res_refund_ok($r)) {
        flash($code . " was cancelled less than 3 days before check-in, so it is non-refundable by policy.", false);
    } elseif ($a == "refund" && $s == "rejected") {
        flash($code . " was rejected, so there is no refund step.", false);
    } elseif ($a == "refund" && $s == "cancelled") {
        $left = res_paid($conn, $id) - res_refunded($conn, $id); $amt = round((float)post("refund_amount"), 2);
        $methods = array("GCash", "Maya", "Bank", "Cash"); $mth = in_array(post("refund_method"), $methods) ? post("refund_method") : "Cash";
        if (mb_strlen(trim(post("refund_ref"))) < 4) { flash("Enter the refund reference number.", false); }
        elseif ($amt <= 0) { flash("Enter the amount to refund.", false); }
        elseif ($amt > $left + 0.004) { flash("You can refund at most " . money2(max(0, $left)) . " for " . $code . ".", false); }
        else {
            db_query($conn, "INSERT INTO refunds (reservation_id, amount, method, reference_no, reason) VALUES (?, ?, ?, ?, ?)", "idsss", array($id, $amt, $mth, mb_substr(post("refund_ref"), 0, 50), mb_substr(post("refund_reason"), 0, 255)));
            flash("Refund of " . money2($amt) . " issued for " . $code . ".");
        }
    } elseif ($a == "addcharge" && $s == "checked_in") {
        $labels = array("late" => "Late check-out fee", "damage" => "Damage charge", "loss" => "Loss charge", "smoking" => "No-smoking violation fine");
        $k = post("charge_type"); $amt = round((float)post("charge_amount"), 2);
        if (!isset($labels[$k])) { flash("Choose what the charge is for.", false); }
        elseif ($amt <= 0 || $amt > 1000000) { flash("Enter a charge amount greater than zero.", false); }
        else {
            db_query($conn, "INSERT INTO reservation_charges (reservation_id, label, amount) VALUES (?, ?, ?)", "isd", array($id, $labels[$k], $amt));
            db_query($conn, "UPDATE reservations SET total_amount = total_amount + ? WHERE id=?", "di", array($amt, $id));
            flash($labels[$k] . " of " . money2($amt) . " added to " . $code . ".");
        }
    } elseif ($a == "checkout" && $s == "checked_in" && post("collect") != "1" && (float)$r["total_amount"] - res_paid($conn, $id) > 0.004) {
        flash("There is still a balance. Tick \"Collect cash balance now\" or record the payment first.", false);
    } elseif ($a == "checkout" && $s == "checked_in") {
        $left = (float)$r["total_amount"] - res_paid($conn, $id);
        if ($left > 0.004) { db_query($conn, "INSERT INTO payments (reservation_id, amount, method, reference_no) VALUES (?, ?, 'Cash', 'Balance at check-out')", "id", array($id, $left)); }
        db_query($conn, "UPDATE reservations SET status='checked_out', checked_out_at=NOW() WHERE id=?", "i", array($id));
        foreach ($units as $u) {   // unit needs cleaning: set status + open a housekeeping task
            db_query($conn, "UPDATE rooms SET status='cleaning' WHERE id=? AND status<>'maintenance'", "i", array($u));
            $note = "Turnover cleaning after check-out of " . $code . ((float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "held" ? ". Inspect the room for damage before the deposit is settled." : "");
            $open = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM housekeeping WHERE room_id=? AND kind='cleaning' AND status NOT IN ('done','clean') ORDER BY id LIMIT 1", "i", array($u)));
            if ($open) { db_query($conn, "UPDATE housekeeping SET reservation_id=?, notes=? WHERE id=?", "isi", array($id, mb_substr($note, 0, 255), (int)$open["id"])); }   // no second task for the same unit
            else { db_query($conn, "INSERT INTO housekeeping (room_id, status, notes, kind, reservation_id) VALUES (?, 'open', ?, 'cleaning', ?)", "isi", array($u, mb_substr($note, 0, 255), $id)); }
        }
        flash_mail($code . " completed (checked out). Cleaning task added to Housekeeping.", notify_reservation($conn, $id), "res", $id);
    } else { flash("That action is not available for a " . str_replace("_", " ", $s) . " reservation.", false); }
    go(safe_return(post("return"), $page));
}

// ---------- security deposit: settle after the room was inspected ----------
function res_deposit_settle($conn, $r) {
    $id = (int)$r["id"]; $code = $r["booking_code"]; $dep = (float)$r["deposit_amount"];
    $ded = round((float)post("dep_deduct", "0"), 2); $why = mb_substr(trim(post("dep_reason")), 0, 255);
    $mth = in_array(post("dep_refund_method"), array("GCash", "Maya", "Bank", "Cash")) ? post("dep_refund_method") : "Cash"; $ref = mb_substr(trim(post("dep_refund_ref")), 0, 50);
    if ($ded < 0 || $ded > $dep + 0.004) { flash("The deduction must be between ₱0 and " . money2($dep) . ".", false); return; }
    if ($ded > 0 && mb_strlen($why) < 4) { flash("Write the reason for the deduction (what was damaged or missing). The guest sees it.", false); return; }
    $back = round($dep - $ded, 2);
    if ($back > 0 && mb_strlen($ref) < 4) { flash("Enter the reference number of the refund you sent.", false); return; }
    list($photo, $perr) = save_proof("deposit_photo");
    if ($perr != "") { flash($perr, false); return; }
    $status = $ded <= 0.004 ? "refunded" : ($back <= 0.004 ? "forfeited" : "partial");
    db_query($conn, "UPDATE reservations SET deposit_status=?, deposit_deducted=?, deposit_reason=?, deposit_settled_at=NOW(), deposit_refund_method=?, deposit_refund_ref=?, deposit_photo=? WHERE id=?", "sdssssi",
        array($status, $ded, $why != "" ? $why : null, $back > 0 ? $mth : null, $back > 0 ? $ref : null, $photo != "" ? $photo : null, $id));
    require_once __DIR__ . "/../includes/mailer.php";
    flash_mail("Deposit of " . $code . " settled: " . money2($back) . " returned" . ($ded > 0 ? ", " . money2($ded) . " deducted" : "") . ".", notify_deposit($conn, $id), "dep", $id);   // the guest gets the reason and the photo by email
}
function res_deposit_card($conn, $r, $ret) {
    $dep = (float)$r["deposit_amount"]; if ($dep <= 0) { return ""; }
    $id = (int)$r["id"]; $ds = $r["deposit_status"]; $st = $r["status"];
    $hid = csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="return" value="' . e($ret) . '">';
    $h = '<div class="rvc"><h4>Security deposit ' . badge(deposit_status_label($ds), deposit_status_tone($ds)) . '</h4>'
        . '<div class="rv-row"><div><b>Refundable deposit</b><span>Returned after check-out, less documented damage</span></div><b>' . money2($dep) . '</b></div>';
    if ($ds == "held" && $r["deposit_received_at"]) { $h .= '<div class="rv-row"><div><b>Received</b><span>' . e($r["deposit_method"]) . ' · ' . e(dt_nice($r["deposit_received_at"])) . '</span></div></div>'; }
    if ($ds == "held" && $st == "checked_out" && $r["checked_out_at"]) {
        $by = strtotime("+" . deposit_days($conn) . " days", strtotime($r["checked_out_at"])); $late = $by < time();
        $h .= '<p class="rvf-note' . ($late ? '' : ' ok') . '" style="margin:.5rem 0">' . ic("clock", 13) . ' Settle by ' . e(date("M j, Y", $by)) . ($late ? ' · overdue' : '') . '. Housekeeping inspects the room; the guest already left.</p>';
    }
    if (in_array($ds, array("refunded", "partial", "forfeited"))) {
        $back = max(0, $dep - (float)$r["deposit_deducted"]);
        $h .= '<div class="rv-row"><div><b>Deducted</b><span>' . ($r["deposit_reason"] != "" ? e($r["deposit_reason"]) : "None") . '</span></div><b>' . money2($r["deposit_deducted"]) . '</b></div>'
            . '<div class="rv-row"><div><b>Returned to guest</b><span>' . ($r["deposit_refund_method"] ? e($r["deposit_refund_method"]) . ' · Ref ' . e($r["deposit_refund_ref"]) . ' · ' : '') . e(dt_nice($r["deposit_settled_at"])) . '</span></div><b>' . money2($back) . '</b></div>'
            . ($r["deposit_photo"] ? '<p style="margin:.4rem 0 0"><a href="/admin/proof.php?dep=' . $id . '" target="_blank" rel="noopener">View damage photo</a></p>' : '');
    }
    if ($ds == "due" && in_array($st, array("approved", "checked_in"))) {
        $h .= '<form method="post" class="rvf-charge" style="margin-top:.7rem">' . $hid . '<input type="hidden" name="action" value="deposit_collect"><label class="rvf-lbl">Collect the deposit (the guest can also pay it online with the balance)</label>'
            . '<div class="rvf-crow"><select name="dep_method" aria-label="Method"><option>Cash</option><option>GCash</option><option>Maya</option><option>Bank</option></select><input name="dep_ref" maxlength="50" placeholder="Reference no. (not needed for cash)" aria-label="Reference"><button class="rvf-add" type="submit">' . ic("plus", 14) . ' Received</button></div></form>';
    }
    if ($ds == "held" && in_array($st, array("approved", "checked_in"))) { $h .= '<p class="muted" style="margin:.5rem 0 0">Held. It is settled after check-out, once housekeeping has inspected the room.</p>'; }
    if ($ds == "held" && in_array($st, array("checked_out", "cancelled", "rejected"))) {
        $h .= '<form method="post" enctype="multipart/form-data" class="rvf-charge" style="margin-top:.7rem">' . $hid . '<input type="hidden" name="action" value="deposit_settle"><label class="rvf-lbl">' . ($st == "checked_out" ? "Settle the deposit after the room check" : "Return the deposit (the booking did not go ahead)") . '</label>'
            . '<div class="rvf-crow"><input type="number" name="dep_deduct" min="0" max="' . $dep . '" step="0.01" value="0" aria-label="Amount to deduct" oninput="var b=Math.max(0,' . $dep . '-(parseFloat(this.value)||0));this.form.querySelector(\'[data-back]\').textContent=\'₱\'+b.toFixed(2)"><span class="muted">deduct (₱)</span><span></span></div>'
            . '<input type="text" name="dep_reason" maxlength="255" placeholder="Reason, if you deduct (what was damaged or missing)" aria-label="Reason"><p class="muted" style="margin:.3rem 0"><small>Guest gets back: <b data-back>' . money2($dep) . '</b>. Only the cost of the damage is deducted; the rest is refunded. The guest receives an email with the reason and the photo.</small></p>'
            . '<div class="rvf-crow"><select name="dep_refund_method" aria-label="Refund method"><option>GCash</option><option>Maya</option><option>Bank</option><option>Cash</option></select><input name="dep_refund_ref" maxlength="50" placeholder="Refund reference no." aria-label="Refund reference"><span></span></div>'
            . '<label class="rvf-lbl">Damage photo (optional)</label><input type="file" name="deposit_photo" accept="image/jpeg,image/png,image/webp">'
            . '<button class="rvf-main" type="submit">' . ic("swap", 16) . ' Settle deposit</button></form>';
    }
    return $h . '</div>';
}
// Guest paid the balance online: confirm or reject here (the proof and reference are shown)
function res_balance_card($conn, $r, $ret) {
    $pb = bal_pending_row($conn, (int)$r["id"]); if (!$pb) { return ""; }
    $id = (int)$r["id"]; $hid = csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="return" value="' . e($ret) . '"><input type="hidden" name="pid" value="' . (int)$pb["id"] . '">';
    return '<div class="rvc"><h4>Online payment to verify ' . badge("Awaiting", "amber") . '</h4>'
        . '<div class="rv-row"><div><b>' . e($pb["method"]) . ' <span class="rv-ref">Ref ' . e($pb["reference_no"]) . '</span></b><span>' . e(dt_nice($pb["created_at"])) . ' · balance ' . money2($pb["amount"]) . ((float)$pb["deposit_part"] > 0 ? ' + deposit ' . money2($pb["deposit_part"]) : '') . '</span></div><div class="rv-r"><b>' . money2((float)$pb["amount"] + (float)$pb["deposit_part"]) . '</b>' . ($pb["proof_file"] ? '<a href="/admin/proof.php?bp=' . (int)$pb["id"] . '" target="_blank" rel="noopener">View proof</a>' : '') . '</div></div>'
        . '<form method="post" class="inl">' . $hid . '<button class="rvf-main" name="action" value="bal_confirm" type="submit">' . ic("check", 16) . ' Payment received: confirm</button></form>'
        . '<form method="post" class="rvf-charge" style="margin-top:.5rem">' . $hid . '<input type="hidden" name="action" value="bal_reject"><div class="rvf-crow"><input name="note" maxlength="255" placeholder="Reason, if not received (optional)" aria-label="Reason"><button class="rvf-add" type="submit">Reject</button><span></span></div></form></div>';
}

// ---------- detail drawer (slides in from the right) ----------
function res_detail_modal($conn, $id, $retpage) {
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT r.*, g.full_name, g.email, g.phone, g.address FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.id=?", "i", array($id)));
    if (!$r) { return ""; }
    $paid = res_paid($conn, $id); $bal = max(0, (float)$r["total_amount"] - $paid); $ret = $retpage . "?view=" . $id;
    $lines = db_query($conn, "SELECT x.*, rm.room_name, rt.name AS type_name FROM reservation_rooms x JOIN rooms rm ON rm.id=x.room_id JOIN room_types rt ON rt.id=rm.room_type_id WHERE x.reservation_id=? ORDER BY x.id", "i", array($id));
    $extras = db_query($conn, "SELECT * FROM reservation_extras WHERE reservation_id=? ORDER BY id", "i", array($id));
    $trans = db_query($conn, "SELECT * FROM reservation_transport WHERE reservation_id=? ORDER BY id", "i", array($id));
    $pays = db_query($conn, "SELECT * FROM payments WHERE reservation_id=? ORDER BY id", "i", array($id));
    $sub = res_badge($r["status"]) . ' ' . ($r["booking_type"] == "event" ? badge("Event", "gray") : "") . ($r["source"] == "walkin" ? " " . badge("Walk-in", "gray") : "") . ' <span>Booked ' . e(dt_nice($r["created_at"])) . '</span>';
    $isev = $r["booking_type"] == "event"; $nights = (int)count_nights($r["check_in"], $r["check_out"]); $gc = (int)$r["guests_count"];
    $pct = (float)$r["total_amount"] > 0 ? max(0, min(100, (int)round($paid / (float)$r["total_amount"] * 100))) : 0;
    $parts = preg_split('/\s+/', trim($r["full_name"])); $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : ""));
    $h = '';
    // Stay + money
    $h .= '<div class="rvc"><div class="rv-stay"><small>' . ($isev ? "Event date" : "Stay") . '</small><b>' . ($isev ? e(date_nice($r["check_in"])) : e(short_range($r["check_in"], $r["check_out"]))) . '</b><span>' . ($isev ? "" : $nights . ($nights == 1 ? " night" : " nights") . " · ") . $gc . ($gc == 1 ? " guest" : " guests") . '</span></div>'
        . '<div class="rv-money"><div><small>Total</small><b>' . money2($r["total_amount"]) . '</b></div><div><small>Paid</small><b class="rv-ok">' . money2($paid) . '</b></div><div><small>Balance</small><b class="rv-due">' . money2($bal) . '</b></div><div class="rv-bar"><i style="width:' . $pct . '%"></i></div></div></div>';
    // Guest
    $h .= '<div class="rvc"><h4>Guest</h4><div class="rv-g"><span class="rv-av">' . e($ini) . '</span><div class="rv-gi"><b>' . e($r["full_name"]) . '</b><span>' . e($r["email"]) . '</span><span>' . ($r["phone"] ? e($r["phone"]) : "—") . '</span></div>' . ($r["email"] != "" ? '<button type="button" class="btn3 sm rv-mail" data-mail="res:' . $id . '" title="Preview and send an email to ' . e($r["email"]) . '">Email guest</button>' : '') . '</div>'
        . '<dl class="rv-f"><div><dt>Booked on</dt><dd>' . e(dt_nice($r["created_at"])) . '</dd></div>' . ($r["address"] ? '<div><dt>Address</dt><dd>' . e($r["address"]) . '</dd></div>' : '') . ($r["special_requests"] ? '<div class="rv-wide"><dt>Requests</dt><dd>' . e($r["special_requests"]) . '</dd></div>' : '') . '</dl></div>';
    // Rooms / hall
    $rows = ""; $n = 0;
    while ($lines && ($l = mysqli_fetch_assoc($lines))) { $n++; $lg = (int)$l["guests_count"]; $rows .= '<div class="rv-row"><div><b>' . e($l["type_name"] . " · " . $l["room_name"]) . '</b><span>' . e(short_range($l["check_in"], $l["check_out"])) . ' · ' . $lg . ($lg == 1 ? " guest" : " guests") . '</span></div><b>' . money($l["line_total"]) . '</b></div>'; }
    if (!$n) { $n = 1; $rows = '<div class="rv-row"><div><b>' . e(short_range($r["check_in"], $r["check_out"])) . '</b></div><b>' . money($r["total_amount"]) . '</b></div>'; }
    $h .= '<div class="rvc"><h4>' . ($isev ? "Hall" : "Rooms") . ' <em>' . $n . '</em></h4>' . $rows . '</div>';
    // Extras
    $xr = ""; $xn = 0; while ($extras && ($x = mysqli_fetch_assoc($extras))) { $xn++; $xr .= '<div class="rv-row"><div><b>' . e($x["name"]) . ' <span class="rv-ref">×' . (int)$x["qty"] . '</span></b><span>' . e(ucfirst($x["status"])) . '</span></div><b>' . money($x["total"]) . '</b></div>'; }
    if ($xr != "") { $h .= '<div class="rvc"><h4>Extras <em>' . $xn . '</em></h4>' . $xr . '</div>'; }
    // Transfers
    $tr = ""; $tn = 0; while ($trans && ($x = mysqli_fetch_assoc($trans))) { $tn++; $qs = ucfirst($x["quote_status"] == "pending" ? "requested" : $x["quote_status"]); $tr .= '<div class="rv-row"><div><b>' . ($x["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off") . '</b><span>' . e($x["location"]) . ' · ' . e(date_nice($x["travel_date"]) . " " . $x["travel_time"]) . '</span></div><div class="rv-r"><b>' . ($x["quote_amount"] !== null ? money($x["quote_amount"]) : "—") . '</b><span>' . e($qs) . '</span></div></div>'; }
    if ($tr != "") { $h .= '<div class="rvc"><h4>Transfers <em>' . $tn . '</em></h4>' . $tr . '</div>'; }
    // Charges added at the desk
    $cq = db_query($conn, "SELECT * FROM reservation_charges WHERE reservation_id=? ORDER BY id", "i", array($id)); $cr = ""; $cn = 0;
    while ($cq && ($c = mysqli_fetch_assoc($cq))) { $cn++; $cr .= '<div class="rv-row"><div><b>' . e($c["label"]) . '</b><span>' . e(dt_nice($c["created_at"])) . '</span></div><b>' . money($c["amount"]) . '</b></div>'; }
    if ($cr != "") { $h .= '<div class="rvc"><h4>Charges <em>' . $cn . '</em></h4>' . $cr . '</div>'; }
    // Refunds issued
    $rq = db_query($conn, "SELECT * FROM refunds WHERE reservation_id=? ORDER BY id", "i", array($id)); $rr = ""; $rn = 0; $refunded = 0.0;
    while ($rq && ($f = mysqli_fetch_assoc($rq))) { $rn++; $refunded += (float)$f["amount"]; $rr .= '<div class="rv-row"><div><b>' . e($f["method"]) . ($f["reference_no"] != "" ? ' · ' . e($f["reference_no"]) : '') . '</b><span>' . e(dt_nice($f["created_at"])) . ($f["reason"] != "" ? ' · ' . e($f["reason"]) : '') . '</span></div><b>−' . money($f["amount"]) . '</b></div>'; }
    if ($rr != "") { $h .= '<div class="rvc"><h4>Refunds <em>' . $rn . '</em></h4>' . $rr . '</div>'; }
    // Payments
    $pr = ""; $pn = 0; while ($pays && ($p = mysqli_fetch_assoc($pays))) { $pn++; $pr .= '<div class="rv-row"><div><b>' . e($p["method"]) . ($p["reference_no"] ? ' <span class="rv-ref">Ref ' . e($p["reference_no"]) . '</span>' : '') . '</b><span>' . e(dt_nice($p["paid_at"])) . '</span></div><div class="rv-r"><b>' . money2($p["amount"]) . '</b>' . ($p["proof_file"] ? '<a href="/admin/proof.php?id=' . (int)$p["id"] . '" target="_blank" rel="noopener">View proof</a>' : '') . '</div></div>'; }
    $h .= '<div class="rvc"><h4>Payments' . ($pn ? ' <em>' . $pn . '</em>' : '') . '</h4>' . ($pr != "" ? $pr : '<p class="muted" style="margin:0">No payments recorded yet.</p>') . '</div>';
    $h .= res_balance_card($conn, $r, $ret) . res_deposit_card($conn, $r, $ret);
    $csrf = csrf_field(); $base = '<form method="post" class="inl">' . $csrf . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="return" value="' . e($ret) . '">';
    // ---- footer: one clean action card per status ----
    $st = $r["status"]; $closed = in_array($st, array("rejected", "cancelled"));
    $early = $st == "approved" && $r["check_in"] > date("Y-m-d");
    $dep_due = !$closed && (float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "due";   // security deposit not received yet
    $days_left = (int)floor((strtotime($r["check_in"]) - strtotime(date("Y-m-d"))) / 86400);
    $act = $base;   // opens a small form; the closing tag is added by the caller
    $main = "";
    if ($st == "pending") {
        $main = '<div class="rvf-card"><p>Checked the screenshot above? Approving releases the rooms.</p>' . $base . '<button class="rvf-main" name="action" value="approve">' . ic("check", 16) . ' Verify payment &amp; approve</button></form></div>';
    } elseif ($st == "approved") {
        $locked = $early || $bal > 0.004 || $dep_due;
        $paid_up = $bal <= 0.004 && !$dep_due;
        if ($paid_up && $early) { $why = 'Fully paid. This booking checks in automatically on ' . e(date_nice($r["check_in"])) . ' (from 2:00 PM).'; }
        elseif ($paid_up) { $why = 'Fully paid. It checks in automatically; press Check in to do it now.'; }
        elseif ($bal > 0.004) { $why = 'Record the ' . money2($bal) . ' balance' . ($dep_due ? ' and the ' . money2($r["deposit_amount"]) . ' security deposit' : '') . ' first. Saving the payment checks the guest in automatically once the arrival day has come.'; }
        else { $why = 'Collect the ' . money2($r["deposit_amount"]) . ' security deposit first. Check-in unlocks once it is received.'; }
        $main = '<div class="rvf-card">' . $base . '<button class="rvf-main" name="action" value="checkin"' . ($locked ? ' disabled' : '') . '>' . ic("log-in", 16) . ' Check in</button></form>'
            . ($why != '' ? '<p class="rvf-note">' . ic("clock", 13) . ' ' . $why . '</p>' : '') . '</div>';
    } elseif ($st == "checked_in") {
        $lf = mysqli_fetch_row(db_query($conn, "SELECT price FROM extras WHERE name LIKE 'Late Check-out%' ORDER BY id LIMIT 1", "", array())); $late_fee = $lf ? (int)$lf[0] : 1000;
        $main = '<div class="rvf-card"><form method="post" class="rvf-charge">' . $csrf . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="return" value="' . e($ret) . '"><input type="hidden" name="action" value="addcharge">'
            . '<label class="rvf-lbl">Add a charge (late check-out, damage, loss or smoking fine)</label><div class="rvf-crow"><select name="charge_type" data-chargetype><option value="late" data-amt="' . $late_fee . '" selected>Late check-out</option><option value="damage" data-amt="">Damage</option><option value="loss" data-amt="">Loss</option><option value="smoking" data-amt="2000">No-smoking violation fine</option></select>'
            . '<input type="number" name="charge_amount" min="1" step="0.01" value="' . $late_fee . '" data-chargeamt aria-label="Amount"><button class="rvf-add" type="submit">' . ic("plus", 14) . ' Add</button></div></form>'
            . ($bal > 0 ? $base . '<label class="rvf-cb"><input type="checkbox" name="collect" value="1" checked> Collect <b>' . money2($bal) . '</b> cash balance now</label>' : '<p class="rvf-note ok">No balance left to collect.</p>' . $base)
            . '<button class="rvf-main" name="action" value="checkout">' . ic("log-out", 16) . ' Check out</button></form></div>';
    } elseif ($st == "checked_out") {
        $main = '<div class="rvf-card rvf-flat"><p>Checked out ' . ($r["checked_out_at"] ? e(date("n/j/Y, g:i:s A", strtotime($r["checked_out_at"]))) : "") . ' · ' . ($bal > 0 ? '<b class="rv-due">Balance ' . money2($bal) . '</b>' : 'Fully settled') . '</p></div>';
    }
    // second row: Record payment (only while money is still owed) + Print receipt
    $row2 = "";
    if (!$closed && ($bal > 0 || $dep_due)) { $row2 .= '<button type="button" class="rvf-sec" data-open="payForm">' . ic("wallet", 15) . ' Record payment</button>'; }
    $row2 .= '<a class="rvf-sec" href="/admin/receipt.php?id=' . $id . '" target="_blank" rel="noopener">' . ic("printer", 15) . ' Print receipt</a>';
    // reject / cancel: a quiet red link that opens a small confirmation card with an optional reason
    $danger = "";
    if ($st == "pending" || $st == "approved") {
        $isrej = $st == "pending"; $late = !$isrej && $days_left < 3;
        $title = $isrej ? "Reject this reservation?" : ($late ? "Non-refundable cancellation" : "Cancel this reservation?");
        $txt = $isrej ? "The rooms are released and the guest is emailed that the payment could not be verified. No refund step follows."
            : ($late ? "Check-in is " . date_nice($r["check_in"]) . ". Cancellations less than 3 days before check-in are strictly non-refundable. The guest is emailed and no refund can be issued."
                     : "Check-in is " . date_nice($r["check_in"]) . ". Cancellations 3 days or more before check-in are refundable. After you confirm, the refund option appears on this reservation.");
        $danger = '<div class="rvf-div"></div><button type="button" class="rvf-danger" data-reveal="rvDanger">' . ic("ban", 15) . ' ' . ($isrej ? "Reject reservation" : "Cancel reservation") . '</button>'
            . '<div class="rvf-confirm' . ($isrej || $late ? ' bad' : '') . '" id="rvDanger" hidden><b>' . e($title) . '</b><p>' . e($txt) . '</p>' . $base
            . '<input type="text" name="reason" maxlength="255" placeholder="Reason (optional)" aria-label="Reason"><div class="rvf-crow2"><button class="rvf-red" name="action" value="' . ($isrej ? "reject" : "cancel") . '">' . ($isrej ? "Confirm reject" : "Confirm cancel") . '</button><button type="button" class="rvf-keep" data-hide="rvDanger">Keep</button></div></form></div>';
    }
    if ($closed) {
        $refundable = max(0, $paid - $refunded); $okref = res_refund_ok($r);
        $note = '<p class="muted rv-closed">This reservation was ' . ($st == "rejected" ? "rejected" : "cancelled") . '.' . ($r["status_reason"] ? ' Reason: ' . e($r["status_reason"]) : '') . '</p>';
        if ($st == "rejected") { $card = ''; }   // rejected: the flow ends here, no refund option
        elseif (!$okref) {   // cancelled less than 3 days before check-in: the flow ends with the cancellation email, no refund option
            $card = $paid > 0.004 ? '<div class="rvf-card rvf-flat"><p>' . ic("ban", 13) . ' Non-refundable: cancelled less than 3 days before check-in.</p></div>' : '';
        } elseif ($refundable > 0.004) {
            $card = '<div class="rvf-card"><form method="post" class="rvf-charge">' . $csrf . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="return" value="' . e($ret) . '"><input type="hidden" name="action" value="refund">'
                . '<label class="rvf-lbl">Issue a refund · ' . money2($refundable) . ' available</label>'
                . '<div class="rvf-crow"><select name="refund_method" aria-label="Refund method"><option>GCash</option><option>Maya</option><option>Bank</option><option>Cash</option></select><input type="number" name="refund_amount" min="1" max="' . $refundable . '" step="0.01" value="' . $refundable . '" aria-label="Amount"><span></span></div>'
                . '<input type="text" name="refund_ref" maxlength="50" required minlength="4" placeholder="Reference no. *" aria-label="Reference no."><input type="text" name="refund_reason" maxlength="255" placeholder="Note (optional)" aria-label="Note">'
                . '<button class="rvf-main" type="submit">' . ic("swap", 16) . ' Issue refund</button></form></div>';
        } else { $card = $refunded > 0 ? '<div class="rvf-card rvf-flat"><p>Fully refunded · ' . money2($refunded) . '</p></div>' : ''; }
        $foot = '<div class="rv-foot rvf">' . $note . $card . '<div class="rvf-row one"><a class="rvf-sec" href="/admin/receipt.php?id=' . $id . '" target="_blank" rel="noopener">' . ic("printer", 15) . ' Print receipt</a></div></div>';
    } else {
        $foot = '<div class="rv-foot rvf">' . $main . '<div class="rvf-row' . ($bal > 0 || $dep_due ? '' : ' one') . '">' . $row2 . '</div>' . $danger . '<p class="rvf-recv">Received ' . e(date("n/j/Y, g:i:s A", strtotime($r["created_at"]))) . '</p></div>';
    }
    $h .= '<dialog class="modal" id="payForm"><div class="mh"><div><h3>Record payment</h3><p class="muted">' . e($r["booking_code"]) . ' · balance ' . money2($bal) . ($dep_due ? ' · deposit ' . money2($r["deposit_amount"]) : '') . '. When it is fully paid the booking checks in by itself.</p></div><button type="button" class="mx" data-close aria-label="Close">' . ic("x", 18) . '</button></div><div class="mb"><form method="post" action="/admin/payments.php" class="f" data-allreq>' . $csrf . '<input type="hidden" name="action" value="record"><input type="hidden" name="reservation_id" value="' . $id . '"><input type="hidden" name="return" value="' . e($ret) . '">'
        . '<label>Amount (₱)<input type="number" step="0.01" min="0" name="amount" value="' . e($bal > 0 ? $bal : "0") . '"' . ($bal > 0 ? ' required' : ' data-optional') . '></label>' . ($dep_due ? '<label class="cb"><input type="checkbox" name="with_deposit" value="1" checked> Also receive the <b>' . money2($r["deposit_amount"]) . '</b> refundable security deposit (same method and reference)</label>' : '') . '<div class="two"><label>Method<select name="method"><option>GCash</option><option>Maya</option><option>Bank</option><option>Cash</option></select></label><label>Reference no. *<input name="reference_no" maxlength="50" required placeholder="Required"></label></div><button class="btn">Save payment</button></form></div></dialog>';
    return drawer_frag($r["booking_type"] == "event" ? "EVENT RESERVATION" : "ROOM RESERVATION", $r["booking_code"], $sub, $h, $foot, "rv");
}

// ---------- the page ----------
function res_page($conn, $type) {
    $event = $type == "event"; $self = $event ? "/admin/events.php" : "/admin/reservations.php";
    $err = "";
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $a = post("action");
        if ($a == "walkin" && !$event) { $err = res_create_walkin($conn); }
        elseif ($a == "newevent" && $event) { $err = res_create_event($conn); }
        else { res_action($conn, $self); }
        if ($err != "") { flash($err, false); go($self); }
    }
    if (get("drawer") != "") { header("Content-Type: text/html; charset=utf-8"); echo res_detail_modal($conn, (int)get("drawer"), $self) ?: drawer_frag("RESERVATION", "Not found", "", '<p class="muted">That reservation no longer exists.</p>'); exit; }
    $tabs = array("all" => "All", "pending" => "Pending", "approved" => "Confirmed", "checked_in" => "Checked in", "checked_out" => "Checked out", "cancelled" => "Cancelled", "rejected" => "Rejected");
    $tab = isset($tabs[get("tab", "all")]) ? get("tab", "all") : "all"; $q = get("q");
    $cnt = array(); $cq = db_query($conn, "SELECT status, COUNT(*) AS n FROM reservations WHERE booking_type=? GROUP BY status", "s", array($type));
    while ($cq && ($c = mysqli_fetch_assoc($cq))) { $cnt[$c["status"]] = (int)$c["n"]; }
    $items = array(); foreach ($tabs as $k => $lbl) { $items[$k] = array($lbl, $k == "all" ? array_sum($cnt) : (isset($cnt[$k]) ? $cnt[$k] : 0)); }
    $sql = "SELECT r.*, g.full_name, g.email, g.phone,
      COALESCE((SELECT GROUP_CONCAT(CONCAT(t.name, '||', rm2.room_name) ORDER BY x.id SEPARATOR ';;') FROM reservation_rooms x JOIN rooms rm2 ON rm2.id=x.room_id JOIN room_types t ON t.id=rm2.room_type_id WHERE x.reservation_id=r.id), CONCAT(t0.name, '||', rm.room_name)) AS units,
      (SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id=r.id) AS paid
      FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id JOIN room_types t0 ON t0.id=rm.room_type_id WHERE r.booking_type=?";
    $ty = "s"; $pa = array($type);
    if ($tab != "all") { $sql .= " AND r.status=?"; $ty .= "s"; $pa[] = $tab; }
    if ($q != "") { $sql .= " AND (r.booking_code LIKE ? OR g.full_name LIKE ? OR g.email LIKE ?)"; $ty .= "sss"; $like = "%" . $q . "%"; array_push($pa, $like, $like, $like); }
    if (get("csv") != "") {   // Excel download of the current tab / search (no 300-row limit)
        $all = db_query($conn, $sql . " ORDER BY r.id DESC", $ty, $pa); $rows = array();
        while ($all && ($b = mysqli_fetch_assoc($all))) {
            $units = array(); foreach (explode(";;", (string)$b["units"]) as $u) { $p = explode("||", $u); $units[] = $p[0] . (isset($p[1]) ? ": " . $p[1] : ""); }
            $what = $event ? (preg_match('/Event: ([^·]+)/u', (string)$b["special_requests"], $m) ? trim($m[1]) : "Event") : implode("; ", $units);
            $rf = res_refunded($conn, (int)$b["id"]); $tot = (float)$b["total_amount"]; $pd = (float)$b["paid"];
            $rows[] = array($b["booking_code"], $b["full_name"], $b["email"], $b["phone"], $what, $b["check_in"], $event ? "" : $b["check_out"], (int)$b["guests_count"], $tot, $pd, $rf, max(0, $tot - $pd), ucwords(str_replace("_", " ", $b["status"])), $b["created_at"]);
        }
        csv_send($event ? "event-reservations" : "room-reservations", array("Reference", "Guest", "Email", "Phone", $event ? "Event" : "Rooms", $event ? "Event date" : "Check-in", "Check-out", "Guests", "Total (PHP)", "Paid (PHP)", "Refunded (PHP)", "Balance (PHP)", "Status", "Received"), $rows);
    }
    $list = db_query($conn, $sql . " ORDER BY r.id DESC LIMIT 300", $ty, $pa);

    if (get("view") != "") { $GLOBALS["ADMIN_DRAWER"] = res_detail_modal($conn, (int)get("view"), $self); }   // after an action the drawer re-opens on the updated reservation
    $right = csv_button($self . "?csv=1&tab=" . urlencode($tab) . "&q=" . urlencode($q)) . '<button type="button" class="btn" data-open="newRes">' . ic("plus", 14) . ($event ? ' New event' : ' New walk-in') . '</button>';
    if ($event) { require_once __DIR__ . "/_photos.php"; $right .= '<button type="button" class="btn2" data-open="evPhotos">' . ic("image", 14) . ' Event photos</button>'; }
    admin_head($event ? "Event Hall reservations" : "Room reservations", $event ? "Event bookings are kept separate from room reservations." : "");
    echo '<div class="bar">' . tabs($self, $items, $tab, "tab", $q != "" ? array("q" => $q) : array()) . search_box($q, "Reference, guest, email...", array("tab" => $tab)) . '<span class="grow"></span>' . $right . '</div>';
    echo '<div class="card tcard"><div class="scrollx">';
    if (!mysqli_num_rows($list)) { echo empty_state("No reservations here", "New reservations appear here as soon as guests submit them."); }
    else {
        echo '<table class="t"><thead><tr><th>Reference</th><th>Guest</th><th>' . ($event ? "Event" : "Rooms") . '</th><th>' . ($event ? "Date" : "Dates") . '</th>' . ($event ? '<th>Guests</th>' : '') . '<th>Total</th><th>Paid</th><th>Status</th><th></th></tr></thead><tbody>';
        while ($b = mysqli_fetch_assoc($list)) {
            echo '<tr' . row_drawer($self . "?drawer=" . (int)$b["id"]) . '><td class="mono nowrap">' . e($b["booking_code"]) . '</td><td>' . e($b["full_name"]) . '<small>' . e($b["email"]) . '</small></td><td>';
            if ($event) { echo preg_match('/Event: ([^·]+)/u', (string)$b["special_requests"], $m) ? e(trim($m[1])) : "Event"; }
            else { foreach (explode(";;", $b["units"]) as $u) { $p = explode("||", $u); echo '<span class="nowrap" style="display:block"><span class="muted">' . e($p[0]) . '</span> · <b>' . e(isset($p[1]) ? $p[1] : "") . '</b></span>'; } }
            echo '</td><td class="nowrap">' . ($event ? e(date_nice($b["check_in"])) : e(short_range($b["check_in"], $b["check_out"]))) . '</td>' . ($event ? '<td>' . (int)$b["guests_count"] . '</td>' : '') . '<td class="nowrap">' . money($b["total_amount"]) . '</td><td class="nowrap">' . ($b["paid"] > 0 ? '<span style="color:var(--ok);font-weight:600">' . money($b["paid"]) . '</span>' : money(0)) . '</td><td>' . res_badge($b["status"]) . '</td><td class="right"><a class="btn3 sm" href="' . e($self . "?" . http_build_query(array("view" => $b["id"], "tab" => $tab, "q" => $q))) . '" data-drawer="' . e($self . "?drawer=" . (int)$b["id"]) . '">View</a></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div></div>';
    // "New walk-in" / "New event" form
    $today = date("Y-m-d"); $tomorrow = date("Y-m-d", strtotime("+1 day"));
    if ($event) {
        $eh = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM room_types WHERE name='Event Hall' LIMIT 1"));
        $calc = $eh ? array("event" => array("rate" => (float)$eh["rate"], "extra" => (float)$eh["extra_fee"], "base" => (int)$eh["base_capacity"], "max" => (int)$eh["max_capacity"])) : array();
        echo modal_open("newRes", "New event reservation", "Saved as pending; record the downpayment, then approve it.") . '<form method="post" class="f" data-allreq data-calc="' . e(json_encode($calc)) . '">' . csrf_field() . '<input type="hidden" name="action" value="newevent">'
            . '<div class="two"><label>Event date<input type="date" name="check_in" min="' . $today . '" value="' . $tomorrow . '" required></label><label>Guests <span class="hint" data-gmax></span><input type="number" name="guests" min="1" max="' . (int)($eh ? $eh["max_capacity"] : 40) . '" value="30" required></label></div>'
            . '<label>Event type<select name="event_type"><option>Wedding</option><option>Birthday</option><option>Debut</option><option>Corporate</option><option>Reunion</option><option>Other</option></select></label>' . '<label>If Other, what type of event?<input name="event_type_other" maxlength="40" placeholder="e.g. Graduation party" data-reqif="event_type=Other"></label>'
            . '<div class="two"><label>First name *<input name="first_name" maxlength="50" required></label><label>Last name *<input name="last_name" maxlength="50" required></label></div><div class="two"><label>Email *<input type="email" name="email" required maxlength="100"></label><label>Contact number *<input name="phone" maxlength="20" required inputmode="tel"></label></div>'
            . '<label>Notes <span class="hint">(optional)</span><input name="notes" maxlength="200" placeholder="Organization, setup, catering..." data-optional></label><div class="totalbox" data-total></div><button class="btn">Create event reservation</button></form>' . modal_close();
    } else {
        $types = mysqli_query($conn, "SELECT * FROM room_types WHERE name<>'Event Hall' ORDER BY id"); $calc = array(); $opts = "";
        while ($t = mysqli_fetch_assoc($types)) { $calc[$t["id"]] = array("rate" => (float)$t["rate"], "extra" => (float)$t["extra_fee"], "base" => (int)$t["base_capacity"], "max" => (int)$t["max_capacity"]); $opts .= '<option value="' . (int)$t["id"] . '">' . e($t["name"]) . ' — ' . money($t["rate"]) . '/night</option>'; }
        echo modal_open("newRes", "New walk-in / phone reservation", "Saved as pending. Approve it after the downpayment is confirmed.") . '<form method="post" class="f" data-allreq data-calc="' . e(json_encode($calc)) . '">' . csrf_field() . '<input type="hidden" name="action" value="walkin">'
            . '<label>Room type<select name="room_type_id">' . $opts . '</select></label><div class="two"><label>Check-in<input type="date" name="check_in" min="' . $today . '" value="' . $today . '" required></label><label>Check-out<input type="date" name="check_out" min="' . $today . '" value="' . $tomorrow . '" required></label></div>'
            . '<label>Guests <span class="hint" data-gmax></span><input type="number" name="guests" min="1" value="2" required></label>'
            . '<div class="two"><label>First name *<input name="first_name" maxlength="50" required></label><label>Last name *<input name="last_name" maxlength="50" required></label></div><div class="two"><label>Email *<input type="email" name="email" required maxlength="100"></label><label>Contact number *<input name="phone" maxlength="20" required inputmode="tel"></label></div>'
            . '<div class="totalbox" data-total></div><button class="btn">Create reservation</button></form>' . modal_close();
    }
    if ($event) {   // photo manager for the "Celebrations we host" pictures on the Events page
        $m = modal_open("evPhotos", "Event photos", "The pictures and captions shown on the public Events page.", true) . photos_panel($conn, "event", 0, "/admin/events.php?photos=1") . modal_close();
        if (get("photos") == "1") { $m = preg_replace('/<dialog /', '<dialog data-autoopen ', $m, 1); }
        echo $m;
    }
    admin_foot();
}

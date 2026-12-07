<?php
// Helpers added in v15 (loaded by includes/functions.php, so every page can use them):
//   * staff roles (fixed list for the Staff page) and admin roles (superadmin / admin)
//   * e-mail approval for sign-in e-mail / password changes (approve link goes to the approval e-mail)
//   * refundable security deposit (amounts come from Admin > Settings)
//   * balance paid online by the guest (pending_payments, verified by the front desk)
//   * automatic check-in once a booking is fully paid and its check-in day has come

// ---------------------------------------------------------------- roles
// Role list used by the Staff page and by the Housekeeping "assign to" dropdown (no more free text).
function staff_roles() { return array("Housekeeping", "Front Desk", "Maintenance", "Manager", "Kitchen / F&B", "Driver", "Security", "Other"); }
// Roles that can be given a housekeeping or maintenance task
function task_staff_roles($kind = "cleaning") { return $kind == "maintenance" ? array("Maintenance") : array("Housekeeping"); }
// Login roles of the Staff Portal
function admin_roles() { return array("superadmin" => "Superadmin", "admin" => "Admin (front desk)"); }
function is_super() { return isset($GLOBALS["ADMIN_ROLE"]) && $GLOBALS["ADMIN_ROLE"] === "superadmin"; }
function require_super() {
    if (!is_super()) { flash("That page is for the superadmin only.", false); go("/admin/dashboard.php"); }
}
function mask_email($e) {
    $p = explode("@", (string)$e, 2);
    if (count($p) < 2 || $p[0] === "") { return ""; }
    return mb_substr($p[0], 0, 2) . str_repeat("*", max(2, mb_strlen($p[0]) - 2)) . "@" . $p[1];
}
// The inbox that must approve a change of sign-in e-mail or password (Admin > Settings can change it, with approval too)
function approval_email($conn) {
    $v = trim((string)setting($conn, "approval_email", ""));
    return filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : "adminbellavista2021@gmail.com";
}

// ---------------------------------------------------------------- e-mail approval
// kind: email (new sign-in e-mail), password (a ready password hash), approval_email (new approval inbox).
// Nothing is changed here: an e-mail with a one-time link (30 minutes) goes to the approval inbox and admin/approve.php applies the change.
// Returns array(ok, message).
function approval_request($conn, $admin, $kind, $payload, $summary) {
    require_once __DIR__ . "/mailer.php";
    if (mail_config_problem() != "") { return array(false, "Email sending is not set up yet, so the approval email cannot be sent. Finish config/mail.php first."); }
    $token = bin2hex(random_bytes(32)); $hash = hash("sha256", $token);
    db_query($conn, "UPDATE admin_approvals SET status='cancelled', decided_at=NOW() WHERE admin_id=? AND kind=? AND status='pending'", "is", array((int)$admin["id"], $kind));
    db_query($conn, "INSERT INTO admin_approvals (admin_id, kind, payload, token_hash, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))", "isss", array((int)$admin["id"], $kind, $payload, $hash));
    $to = approval_email($conn); $link = mail_base_url() . "/admin/approve.php?token=" . $token;
    $html = mail_layout($conn, "Approval needed", "Approve this account change", "Admin",
        "Staff account <b>" . e($admin["username"]) . "</b> asked to " . e($summary) . ". Nothing changes until you approve it. The link works once and expires in <b>30 minutes</b>.",
        array("Requested by" => $admin["username"], "Change" => $summary, "Requested" => date("M j, Y, g:i A")),
        "If you did not expect this, open the link and press <b>Deny</b>, or just ignore this email. Your account stays as it is.", array("Review this request", $link));
    $m = mail_message("approval", (int)$admin["id"], $to, "Bella Vista admin", "Approve a Bella Vista staff account change", $html, "", "Approval needed", "amber");
    $r = mail_deliver($m); $ok = !empty($r[0]); $why = isset($r[1]) ? $r[1] : "";
    if (!$ok) {
        db_query($conn, "UPDATE admin_approvals SET status='cancelled', decided_at=NOW() WHERE token_hash=?", "s", array($hash));
        error_log("[Bella Vista approval] " . $why);
        return array(false, "The approval email could not be sent: " . $why);
    }
    return array(true, "We sent an approval email to " . mask_email($to) . ". The change is applied after it is approved there (valid for 30 minutes).");
}
// Applies an approved request. Returns array(ok, message)
function approval_apply($conn, $row) {
    $aid = (int)$row["admin_id"]; $kind = $row["kind"]; $val = (string)$row["payload"];
    $adm = mysqli_fetch_assoc(db_query($conn, "SELECT id, username FROM admins WHERE id=?", "i", array($aid)));
    if (!$adm) { return array(false, "That staff account no longer exists."); }
    if ($kind == "email") {
        if (!filter_var($val, FILTER_VALIDATE_EMAIL)) { return array(false, "The new email is not valid."); }
        $dup = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM admins WHERE email=? AND id<>?", "si", array($val, $aid)));
        if ($dup) { return array(false, "That email is already used by another staff account."); }
        db_query($conn, "UPDATE admins SET email=? WHERE id=?", "si", array($val, $aid));
        return array(true, "The sign-in email of " . $adm["username"] . " is now " . $val . ".");
    }
    if ($kind == "password") {
        if (strlen($val) < 20) { return array(false, "The request is not valid."); }
        db_query($conn, "UPDATE admins SET password_hash=? WHERE id=?", "si", array($val, $aid));
        return array(true, "The password of " . $adm["username"] . " was changed.");
    }
    if ($kind == "approval_email") {
        if (!filter_var($val, FILTER_VALIDATE_EMAIL)) { return array(false, "The new approval email is not valid."); }
        set_setting($conn, "approval_email", $val);
        return array(true, "Approval emails now go to " . $val . ".");
    }
    return array(false, "Unknown request.");
}

// ---------------------------------------------------------------- security deposit
// $type = "stay" or "event". 0 means no deposit.
function deposit_amount_for($conn, $type) {
    $k = $type == "event" ? "security_deposit_event" : "security_deposit_stay";
    return max(0, round((float)setting($conn, $k, "0"), 2));
}
function deposit_days($conn) { return max(1, min(30, (int)setting($conn, "deposit_refund_days", "3"))); }
function deposit_status_label($s) {
    $m = array("none" => "No deposit", "due" => "Not paid yet", "held" => "Held", "refunded" => "Refunded in full", "partial" => "Refunded less deductions", "forfeited" => "Fully deducted");
    return isset($m[$s]) ? $m[$s] : $s;
}
function deposit_status_tone($s) {
    $m = array("none" => "gray", "due" => "amber", "held" => "blue", "refunded" => "green", "partial" => "amber", "forfeited" => "red");
    return isset($m[$s]) ? $m[$s] : "gray";
}
// Stored on a new reservation (called right after the INSERT). Does nothing when the amount is 0.
function deposit_attach($conn, $reservation_id, $type) {
    $amt = deposit_amount_for($conn, $type);
    if ($amt > 0) { db_query($conn, "UPDATE reservations SET deposit_amount=?, deposit_status='due' WHERE id=?", "di", array($amt, (int)$reservation_id)); }
    return $amt;
}
// The tick box + short explanation shown on the booking forms (checkout and Events). $name = checkbox name.
function deposit_agree_html($amount, $errors, $post, $name = "agree_deposit", $cls = "") {
    if ($amount <= 0) { return ""; }
    $err = isset($errors[$name]) ? e($errors[$name]) : "";
    return '<div class="field depbox ' . $cls . ' ' . ($err != "" ? "has-err" : "") . '" data-f="' . e($name) . '">'
        . '<label class="check"><input type="checkbox" name="' . e($name) . '" ' . (isset($post[$name]) ? "checked" : "") . '><span>I agree to pay the <b>' . e(money($amount)) . '</b> refundable security deposit with my balance. It is returned after check-out, less any documented damage.</span></label><div class="ferr">' . $err . '</div></div>';
}

// ---------------------------------------------------------------- money helpers (work on public pages too)
function bv_paid($conn, $id) { $r = mysqli_fetch_row(db_query($conn, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id=?", "i", array((int)$id))); return (float)$r[0]; }

// ---------------------------------------------------------------- balance paid online (guest) -> front desk verifies
function bal_pending_row($conn, $rid) {
    return mysqli_fetch_assoc(db_query($conn, "SELECT * FROM pending_payments WHERE reservation_id=? AND status='pending' ORDER BY id DESC LIMIT 1", "i", array((int)$rid)));
}
// What a guest still has to send: the unpaid balance + the deposit when it has not been received
function bal_amounts($conn, $r) {
    $bal = max(0, round((float)$r["total_amount"] - bv_paid($conn, (int)$r["id"]), 2));
    $dep = ((float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "due") ? round((float)$r["deposit_amount"], 2) : 0.0;
    return array($bal, $dep, round($bal + $dep, 2));
}
// Front desk confirms the guest's online balance payment: money goes into `payments`, deposit becomes "held".
// Returns array(ok, message, reservation id)
function bal_confirm($conn, $pid) {
    $p = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM pending_payments WHERE id=?", "i", array((int)$pid)));
    if (!$p || $p["status"] != "pending") { return array(false, "That payment was already handled.", 0); }
    $rid = (int)$p["reservation_id"];
    mysqli_begin_transaction($conn);
    try {
        if ((float)$p["amount"] > 0) { db_query($conn, "INSERT INTO payments (reservation_id, amount, method, reference_no, proof_file) VALUES (?, ?, ?, ?, ?)", "idsss", array($rid, (float)$p["amount"], $p["method"], $p["reference_no"], $p["proof_file"] != "" ? $p["proof_file"] : null)); }
        if ((float)$p["deposit_part"] > 0) { db_query($conn, "UPDATE reservations SET deposit_status='held', deposit_method=?, deposit_received_at=NOW() WHERE id=? AND deposit_status='due'", "si", array($p["method"], $rid)); }
        db_query($conn, "UPDATE pending_payments SET status='confirmed', reviewed_at=NOW() WHERE id=?", "i", array((int)$pid));
        mysqli_commit($conn);
    } catch (Exception $ex) { mysqli_rollback($conn); return array(false, "Could not save the payment: " . $ex->getMessage(), $rid); }
    return array(true, "Balance payment confirmed.", $rid);
}

// ---------------------------------------------------------------- automatic check-in
// A booking is checked in by itself when: it is Confirmed, fully paid, the security deposit is received (if one is required)
// and its check-in day has come. $respect_time = also wait for the hotel's check-in time on the arrival day (used by the background sweep;
// right after a payment is saved at the desk the guest is standing there, so the time is not checked).
// Returns array(bool checked in, array|null result of the confirmation e-mail).
function res_auto_checkin($conn, $id, $respect_time = false) {
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM reservations WHERE id=?", "i", array((int)$id)));
    if (!$r || $r["status"] != "approved") { return array(false, null); }
    $today = date("Y-m-d");
    if ($r["check_in"] > $today || $r["check_out"] <= $today) { return array(false, null); }
    if ($respect_time && $r["check_in"] == $today) {
        $h = mysqli_fetch_assoc(mysqli_query($conn, "SELECT check_in_time FROM hotel_info WHERE id=1"));
        $t = ($h && trim((string)$h["check_in_time"]) != "") ? strtotime($today . " " . $h["check_in_time"]) : false;
        if ($t === false) { $t = strtotime($today . " 14:00"); }
        if (time() < $t) { return array(false, null); }
    }
    if ((float)$r["total_amount"] - bv_paid($conn, (int)$id) > 0.004) { return array(false, null); }
    if ((float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "due") { return array(false, null); }
    db_query($conn, "UPDATE reservations SET status='checked_in', checked_in_at=NOW() WHERE id=? AND status='approved'", "i", array((int)$id));
    $ids = array(); $q = db_query($conn, "SELECT room_id FROM reservation_rooms WHERE reservation_id=?", "i", array((int)$id));
    while ($q && ($x = mysqli_fetch_assoc($q))) { $ids[] = (int)$x["room_id"]; }
    if (!$ids) { $ids[] = (int)$r["room_id"]; }
    foreach ($ids as $u) { db_query($conn, "UPDATE rooms SET status='occupied' WHERE id=? AND status='available'", "i", array($u)); }
    $mail = null;
    try { require_once __DIR__ . "/mailer.php"; $mail = notify_reservation($conn, (int)$id); } catch (\Throwable $ex) { error_log("[Bella Vista auto check-in mail] " . $ex->getMessage()); }
    return array(true, $mail);
}
// Looks for confirmed, fully paid bookings whose day has come. Runs on staff page loads (at most once every 2 minutes) and from tools/auto-checkin.php.
function res_auto_checkin_sweep($conn, $force = false) {
    $last = mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(MAX(v),'0') FROM settings WHERE k='last_sweep'"));
    if (!$force && $last && (time() - (int)$last[0]) < 120) { return 0; }
    set_setting($conn, "last_sweep", (string)time());
    $n = 0;
    $q = mysqli_query($conn, "SELECT id FROM reservations WHERE status='approved' AND check_in <= CURDATE() AND check_out > CURDATE() AND (total_amount - COALESCE((SELECT SUM(amount) FROM payments WHERE reservation_id=reservations.id),0)) <= 0.004 AND NOT (deposit_amount > 0 AND deposit_status='due') ORDER BY id LIMIT 30");
    $ids = array(); while ($q && ($x = mysqli_fetch_assoc($q))) { $ids[] = (int)$x["id"]; }
    foreach ($ids as $id) { $res = res_auto_checkin($conn, $id, true); if ($res[0]) { $n++; } }
    return $n;
}

// ---------------------------------------------------------------- guest page: pay the rest online
// Panel under the booking on the Find booking page. $code + $email were already matched by the caller's receipt lookup.
function render_balance_panel($conn, $code, $email) {
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT r.*, g.full_name FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.booking_code=? AND LOWER(g.email)=LOWER(?)", "ss", array($code, $email)));
    if (!$r) { return ""; }
    $id = (int)$r["id"]; $st = $r["status"]; $h = '';
    list($bal, $dep, $due) = bal_amounts($conn, $r);
    $ci = $r["check_in"]; $ci_time = ""; $hi = mysqli_fetch_assoc(mysqli_query($conn, "SELECT check_in_time FROM hotel_info WHERE id=1")); if ($hi && trim((string)$hi["check_in_time"]) != "") { $ci_time = trim($hi["check_in_time"]); }
    $box = function ($title, $body) { return '<aside class="panel bpanel noprint" style="max-width:640px;margin:1.4rem auto 0"><h3 style="margin:0 0 .5rem">' . $title . '</h3>' . $body . '</aside>'; };
    if ($st == "approved" || $st == "pending") {
        $pend = bal_pending_row($conn, $id);
        $rej = mysqli_fetch_assoc(db_query($conn, "SELECT note FROM pending_payments WHERE reservation_id=? AND status='rejected' ORDER BY id DESC LIMIT 1", "i", array($id)));
        if ($pend) {
            return $box("Payment received", '<p class="muted" style="margin:0">We received your payment of <b>' . e(money2((float)$pend["amount"] + (float)$pend["deposit_part"])) . '</b> (reference <b>' . e($pend["reference_no"]) . '</b>). Our front desk is verifying it. You will be checked in automatically once it is confirmed and your arrival day has come.</p>');
        }
        if ($st == "pending") { return ""; }
        if ($due <= 0.004) {
            return $box("You are all set", '<p class="muted" style="margin:0">Your booking is <b>fully paid</b>' . ($r["deposit_amount"] > 0 ? ' and your security deposit is received' : '') . '. You will be checked in automatically on <b>' . e(date_nice($ci)) . '</b>' . ($ci_time != "" ? ' (from ' . e($ci_time) . ')' : '') . '. Just show a valid ID at the front desk and collect your key.</p>');
        }
        $accts = payment_accounts($conn);
        $h .= '<p class="muted" style="margin:0 0 .8rem">Skip the counter: pay what is left now, and you are checked in automatically on your arrival day.</p>';
        if ($rej && $rej["note"] !== null) { $h .= '<div class="bad" style="margin:0 0 .8rem">Your last payment could not be verified' . ($rej["note"] != "" ? ' (' . e($rej["note"]) . ')' : '') . '. Please check the reference number and send it again.</div>'; }
        $h .= '<div class="srow"><span>Remaining balance</span><b>' . e(money2($bal)) . '</b></div>';
        if ($dep > 0) { $h .= '<div class="srow"><span>Refundable security deposit</span><b>' . e(money2($dep)) . '</b></div>'; }
        $h .= '<div class="due" style="margin:.6rem 0"><span>Send exactly</span><span>' . e(money2($due)) . '</span></div>';
        if ($dep > 0) { $h .= '<p class="muted" style="margin:0 0 .8rem"><small>The deposit is returned after check-out, less any documented damage. No waiting for a room inspection when you leave.</small></p>'; }
        $h .= '<form method="post" action="/pay-balance.php" enctype="multipart/form-data" style="display:grid;gap:.9rem">' . csrf_field()
            . '<input type="hidden" name="code" value="' . e($code) . '"><input type="hidden" name="email" value="' . e($email) . '">';
        $h .= '<div class="field"><label for="bp_method" style="display:block">Pay by</label><select id="bp_method" name="method" style="width:100%">';
        foreach ($accts as $k => $a) { $h .= '<option value="' . e($k) . '">' . e($a[2]) . ' · ' . e($a[0]) . ' · ' . e($a[1]) . '</option>'; }
        $h .= '</select></div>';
        $h .= '<div class="field"><label for="bp_ref" style="display:block">Transaction reference number *</label><input id="bp_ref" type="text" name="reference" maxlength="40" required placeholder="e.g. 1234 567 890123" autocomplete="off"></div>';
        $h .= '<div class="field"><label for="bp_proof" style="display:block">Proof of payment (screenshot, optional)</label><input id="bp_proof" type="file" name="proof" accept="image/jpeg,image/png,image/webp"><small class="muted">JPG, PNG or WEBP, up to 3 MB</small></div>';
        $h .= '<button class="btn gold" type="submit">Send payment of ' . e(money2($due)) . '</button></form>';
        return $box("Pay your remaining balance online", $h);
    }
    if ($st == "checked_in" && (float)$r["deposit_amount"] > 0 && $r["deposit_status"] == "held") {
        return $box("Your security deposit", '<p class="muted" style="margin:0">Your refundable deposit of <b>' . e(money2($r["deposit_amount"])) . '</b> is held. After you check out, our team checks the room and returns it within ' . (int)deposit_days($conn) . ' days. You can leave right away.</p>');
    }
    if ($st == "checked_out" && (float)$r["deposit_amount"] > 0) {
        if ($r["deposit_status"] == "held") { return $box("Your security deposit", '<p class="muted" style="margin:0">Thank you for staying with us. Your deposit of <b>' . e(money2($r["deposit_amount"])) . '</b> is being processed and will be returned within ' . (int)deposit_days($conn) . ' days after your check-out.</p>'); }
        if (in_array($r["deposit_status"], array("refunded", "partial", "forfeited"))) {
            $back = max(0, (float)$r["deposit_amount"] - (float)$r["deposit_deducted"]);
            $t = '<p class="muted" style="margin:0">Deposit <b>' . e(money2($r["deposit_amount"])) . '</b> · deducted <b>' . e(money2($r["deposit_deducted"])) . '</b> · returned <b>' . e(money2($back)) . '</b>' . ($r["deposit_refund_method"] ? ' via ' . e($r["deposit_refund_method"]) : '') . '.</p>';
            if ((float)$r["deposit_deducted"] > 0 && $r["deposit_reason"] != "") { $t .= '<p class="muted" style="margin:.5rem 0 0">Reason for the deduction: ' . e($r["deposit_reason"]) . '</p>'; }
            return $box("Your security deposit", $t);
        }
    }
    return "";
}

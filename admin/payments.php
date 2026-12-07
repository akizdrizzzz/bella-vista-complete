<?php include "auth.php"; require_once __DIR__ . "/_csv.php";
$methods = array("GCash", "Maya", "Bank", "Cash");
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $back = safe_return(post("return"), "/admin/payments.php");
    if (post("action") == "record") {
        $amount = (float)post("amount"); $rid = (int)post("reservation_id"); $method = in_array(post("method"), $methods) ? post("method") : "Cash";
        $res = mysqli_fetch_assoc(db_query($conn, "SELECT id, booking_code, status, deposit_amount, deposit_status FROM reservations WHERE id=?", "i", array($rid)));
        $with_dep = $res && post("with_deposit") == "1" && (float)$res["deposit_amount"] > 0 && $res["deposit_status"] == "due";
        if (!$res) { flash("Please choose a reservation.", false); }
        elseif ($amount < 0 || ($amount <= 0 && !$with_dep)) { flash("Amount must be more than 0.", false); }
        elseif (trim(post("reference_no")) == "") { flash("Enter the reference number before saving the payment.", false); }
        else {
            $ref = mb_substr(trim(post("reference_no")), 0, 50);
            if ($amount > 0) { db_query($conn, "INSERT INTO payments (reservation_id, amount, method, reference_no) VALUES (?, ?, ?, ?)", "idss", array($rid, $amount, $method, $ref)); }
            if ($with_dep) { db_query($conn, "UPDATE reservations SET deposit_status='held', deposit_method=?, deposit_received_at=NOW() WHERE id=?", "si", array($method, $rid)); }
            // saving the payment checks the booking in by itself when it is now fully paid and the arrival day has come
            list($ci, $mres) = res_auto_checkin($conn, $rid, false);
            if ($ci) { flash_mail("Payment recorded. " . $res["booking_code"] . " is fully paid and was checked in automatically.", $mres, "res", $rid); }
            else { flash("Payment recorded." . ($with_dep ? " Security deposit received." : "")); }
        }
    }
    go($back);
}
$total = (float)mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(SUM(p.amount),0) FROM " . sql_collected_from()))[0];
$mon = (float)mysqli_fetch_row(db_query($conn, "SELECT COALESCE(SUM(p.amount),0) FROM " . sql_collected_from() . " WHERE " . sql_collected_date() . " >= ?", "s", array(date("Y-m-01"))))[0];
$cnt = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM " . sql_collected_from()))[0];
$waiting = (float)mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN reservations r ON r.id=p.reservation_id WHERE r.status='pending'"))[0];
$mf = get("method"); $sql = "SELECT p.*, r.booking_code, r.status AS rstatus, r.verified_at, g.full_name FROM payments p JOIN reservations r ON r.id=p.reservation_id JOIN guests g ON g.id=r.guest_id";
$pays = $mf != "" ? db_query($conn, $sql . " WHERE p.method=? ORDER BY p.id DESC LIMIT 500", "s", array($mf)) : db_query($conn, $sql . " ORDER BY p.id DESC LIMIT 500");
if (get("csv") != "") {   // Excel download: payments (and refunds as negative rows), same method filter as the screen
    $rows = array(); $pq = $mf != "" ? db_query($conn, $sql . " WHERE p.method=? ORDER BY p.id DESC", "s", array($mf)) : db_query($conn, $sql . " ORDER BY p.id DESC");
    while ($pq && ($p = mysqli_fetch_assoc($pq))) { $rows[] = array($p["paid_at"], "Payment", $p["booking_code"], $p["full_name"], $p["method"], (string)$p["reference_no"], (float)$p["amount"], $p["verified_at"] ? "Collected" : ($p["rstatus"] == "rejected" ? "Rejected" : "Awaiting verification")); }
    $rsql = "SELECT f.*, r.booking_code, g.full_name FROM refunds f JOIN reservations r ON r.id=f.reservation_id JOIN guests g ON g.id=r.guest_id";
    $fq = $mf != "" ? db_query($conn, $rsql . " WHERE f.method=? ORDER BY f.id DESC", "s", array($mf)) : db_query($conn, $rsql . " ORDER BY f.id DESC");
    while ($fq && ($f = mysqli_fetch_assoc($fq))) { $rows[] = array($f["created_at"], "Refund", $f["booking_code"], $f["full_name"], $f["method"], (string)$f["reference_no"], -1 * (float)$f["amount"], "Refunded"); }
    usort($rows, function ($a, $b) { return strcmp($b[0], $a[0]); });
    csv_send("payments", array("Date", "Type", "Reference", "Guest", "Method", "Ref no.", "Amount (PHP)", "Status"), $rows);
}
$refTotal = (float)mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(SUM(amount),0) FROM refunds"))[0];
$refunds = mysqli_query($conn, "SELECT f.*, r.booking_code, g.full_name FROM refunds f JOIN reservations r ON r.id=f.reservation_id JOIN guests g ON g.id=r.guest_id ORDER BY f.id DESC LIMIT 200");
$used = array(); $mq = mysqli_query($conn, "SELECT DISTINCT method FROM payments ORDER BY method"); while ($m = mysqli_fetch_assoc($mq)) { $used[] = $m["method"]; }
$resv = mysqli_query($conn, "SELECT r.id, r.booking_code, r.total_amount, g.full_name, (SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id=r.id) AS paid FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.status NOT IN ('rejected','cancelled') ORDER BY r.id DESC LIMIT 300");
admin_head("Payments", "", csv_button("/admin/payments.php?csv=1&method=" . urlencode($mf)) . '');
echo '<div class="stats">' . stat_card("Total collected", money($total), "", "card", "gray") . stat_card("Collected this month", money($mon), "", "cal", "gray") . stat_card("Number of payments", $cnt, $waiting > 0 ? money($waiting) . " awaiting verification" : "", "users", "gray") . stat_card("Refunded", money($refTotal), "Issued to guests", "swap", "gray") . '</div>';
$pendq = mysqli_query($conn, "SELECT p.*, r.booking_code, r.booking_type, g.full_name FROM pending_payments p JOIN reservations r ON r.id=p.reservation_id JOIN guests g ON g.id=r.guest_id WHERE p.status='pending' ORDER BY p.id");
if ($pendq && mysqli_num_rows($pendq)) {
    echo '<div class="card tcard" style="margin-bottom:1rem"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>Online payments waiting for verification</h3><p class="muted">Guests who paid their remaining balance on the website. Open one to check the proof and confirm it; a fully paid booking then checks in automatically on its arrival day.</p></div></div><div class="scrollx"><table class="t"><thead><tr><th>Sent</th><th>Booking</th><th>Guest</th><th>Method</th><th>Amount</th><th></th></tr></thead><tbody>';
    while ($pp = mysqli_fetch_assoc($pendq)) { $pg = $pp["booking_type"] == "event" ? "events" : "reservations"; echo '<tr><td class="nowrap">' . e(dt_nice($pp["created_at"])) . '</td><td class="mono">' . e($pp["booking_code"]) . '</td><td>' . e($pp["full_name"]) . '</td><td>' . e($pp["method"]) . ' <small class="muted">Ref ' . e($pp["reference_no"]) . '</small></td><td class="nowrap"><b>' . money2((float)$pp["amount"] + (float)$pp["deposit_part"]) . '</b>' . ((float)$pp["deposit_part"] > 0 ? ' <small class="muted">incl. ' . money2($pp["deposit_part"]) . ' deposit</small>' : '') . '</td><td class="right"><a class="btn sm" href="/admin/' . $pg . '.php?view=' . (int)$pp["reservation_id"] . '">Review</a></td></tr>'; }
    echo '</tbody></table></div></div>';
}
echo '<div class="card tcard"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>Payment ledger</h3></div><form method="get"><select class="sel" name="method" data-autosubmit aria-label="Filter by method"><option value="">All methods</option>';
foreach (array_unique(array_merge($methods, $used)) as $m) { echo '<option ' . ($mf == $m ? "selected" : "") . '>' . e($m) . '</option>'; }
echo '</select></form></div><div class="scrollx">';
if (!mysqli_num_rows($pays)) { echo empty_state("No payments yet", "Recorded payments appear here.", "card"); }
else {
    echo '<table class="t"><thead><tr><th>Date</th><th>Reference</th><th>Guest</th><th>Method</th><th>Ref no.</th><th>Amount</th></tr></thead><tbody>';
    while ($p = mysqli_fetch_assoc($pays)) {
        echo '<tr><td class="nowrap">' . e(dt_nice($p["paid_at"])) . '</td><td class="mono">' . e($p["booking_code"]) . '</td><td>' . e($p["full_name"]) . '</td><td>' . e($p["method"]) . '</td><td>' . ($p["reference_no"] != "" ? e($p["reference_no"]) : "—") . ($p["proof_file"] ? ' <a href="/admin/proof.php?id=' . (int)$p["id"] . '" target="_blank" rel="noopener" class="muted">proof</a>' : '') . '</td><td class="nowrap"><b>' . money2($p["amount"]) . '</b>' . ($p["verified_at"] ? '' : ' <span class="bdg gray" title="Counted as collected after Verify payment &amp; approve">' . ($p["rstatus"] == "rejected" ? "Rejected" : "Awaiting verification") . '</span>') . '</td></tr>';
    }
    echo '</tbody></table>';
}
echo '</div></div>';
echo '<div class="card tcard gap" id="refunds"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>Refunds</h3><p class="muted">Refunds are issued from a cancelled reservation (3 or more days before check-in).</p></div></div><div class="scrollx">';
if (!mysqli_num_rows($refunds)) { echo empty_state("No refunds yet", "Refunds you issue appear here.", "swap"); }
else {
    echo '<table class="t"><thead><tr><th>Date</th><th>Reference</th><th>Guest</th><th>Method</th><th>Ref no.</th><th>Note</th><th>Amount</th></tr></thead><tbody>';
    while ($f = mysqli_fetch_assoc($refunds)) { echo '<tr><td class="nowrap">' . e(dt_nice($f["created_at"])) . '</td><td class="mono">' . e($f["booking_code"]) . '</td><td>' . e($f["full_name"]) . '</td><td>' . e($f["method"]) . '</td><td>' . ($f["reference_no"] != "" ? e($f["reference_no"]) : "—") . '</td><td>' . ($f["reason"] != "" ? e($f["reason"]) : "—") . '</td><td class="nowrap">−' . money($f["amount"]) . '</td></tr>'; }
    echo '</tbody></table>';
}
echo '</div></div>';
echo modal_open("payNew", "Record payment", "Add a payment received for a reservation.") . '<form method="post" class="f" data-allreq>' . csrf_field() . '<input type="hidden" name="action" value="record"><label>Reservation<select name="reservation_id" required>';
while ($r = mysqli_fetch_assoc($resv)) { echo '<option value="' . (int)$r["id"] . '">' . e($r["booking_code"] . " · " . $r["full_name"] . " · balance " . money2(max(0, $r["total_amount"] - $r["paid"]))) . '</option>'; }
echo '</select></label><div class="two"><label>Amount (₱)<input type="number" step="0.01" min="0.01" name="amount" required></label><label>Method<select name="method">';
foreach ($methods as $m) { echo '<option>' . e($m) . '</option>'; }
echo '</select></label></div><label>Reference no. *<input name="reference_no" maxlength="50" required placeholder="Required"></label><button class="btn">Save payment</button></form>' . modal_close();
admin_foot();

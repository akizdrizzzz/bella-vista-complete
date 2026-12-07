<?php include "auth.php";
function one($conn, $sql, $t = "", $p = array()) { $r = mysqli_fetch_row(db_query($conn, $sql, $t, $p)); return $r ? $r[0] : 0; }
$today = date("Y-m-d"); $month = date("Y-m-01");
$refund_sum = (float)one($conn, "SELECT COALESCE(SUM(amount),0) FROM refunds"); $refund_n = (int)one($conn, "SELECT COUNT(*) FROM refunds");
$pending = (int)one($conn, "SELECT COUNT(*) FROM reservations WHERE status='pending'");
$confirmed = (int)one($conn, "SELECT COUNT(*) FROM reservations WHERE status='approved'");
$inhouse = (int)one($conn, "SELECT COUNT(*) FROM reservations WHERE status='checked_in'");
$month_cash = (float)one($conn, "SELECT COALESCE(SUM(p.amount),0) FROM " . sql_collected_from() . " WHERE " . sql_collected_date() . " >= ?", "s", array($month));
$outstanding = (float)one($conn, "SELECT COALESCE(SUM(GREATEST(r.total_amount - (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.reservation_id=r.id), 0)),0) FROM reservations r WHERE r.status IN ('pending','approved','checked_in')");
$transfers = (int)one($conn, "SELECT COUNT(*) FROM reservation_transport t JOIN reservations r ON r.id=t.reservation_id WHERE t.quote_status='pending' AND r.status IN ('pending','approved','checked_in')");
$closed = (int)one($conn, "SELECT COUNT(*) FROM reservations WHERE status IN ('cancelled','rejected')");
$units = units_today($conn);
$unitsql = "COALESCE((SELECT GROUP_CONCAT(rm2.room_name ORDER BY x.id SEPARATOR ', ') FROM reservation_rooms x JOIN rooms rm2 ON rm2.id=x.room_id WHERE x.reservation_id=r.id), rm.room_name)";
$arr = db_query($conn, "SELECT r.id, r.booking_code, r.status, r.booking_type, g.full_name, $unitsql AS units FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id WHERE r.check_in=? AND r.status IN ('pending','approved') ORDER BY r.id", "s", array($today));
$dep = db_query($conn, "SELECT r.id, r.booking_code, r.status, r.booking_type, g.full_name, $unitsql AS units FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id WHERE r.check_out=? AND r.status='checked_in' ORDER BY r.id", "s", array($today));
$latest = mysqli_query($conn, "SELECT r.id, r.booking_code, r.status, r.booking_type, r.check_in, r.check_out, r.total_amount, g.full_name, $unitsql AS units FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id ORDER BY r.id DESC LIMIT 8");
$h = mysqli_fetch_assoc(mysqli_query($conn, "SELECT check_in_time, check_out_time FROM hotel_info WHERE id=1"));
admin_head("Dashboard", "Live overview · " . date("l, F j, Y"), '<a class="btn" href="/admin/reservations.php">All reservations →</a>');
echo '<div class="stats">'
    . stat_card("Refunds", money($refund_sum), $refund_n . ($refund_n == 1 ? " refund issued" : " refunds issued"), "swap", "gray", "/admin/payments.php#refunds")
    . stat_card("Pending approval", $pending, "Waiting for payment verification", "hour", "amber", "/admin/reservations.php?tab=pending")
    . stat_card("Confirmed", $confirmed, "Upcoming, approved", "check", "", "/admin/reservations.php?tab=approved")
    . stat_card("Checked-in now", $inhouse, "In house", "door", "blue", "/admin/reservations.php?tab=checked_in")
    . stat_card("Collected this month", money($month_cash), "Verified payments", "card", "amber", "/admin/payments.php")
    . stat_card("Outstanding balances", money($outstanding), "Active reservations", "peso", "")
    . stat_card("Transfer requests", $transfers, "Review requests →", "bus", "amber", "/admin/transport.php")
    . stat_card("Cancelled / rejected", $closed, "", "ban", "gray") . '</div>';
// units today
echo '<div class="card"><div class="ch"><div><h3>Rooms &amp; Event Hall today</h3><p class="muted">Real-time status of every unit</p></div><a class="btn3 sm" href="/admin/rooms.php">Manage</a></div><div class="units">';
foreach ($units as $u) { $lbl = ucfirst($u["shown"]); echo '<div class="unit ' . e($u["shown"]) . '"><span><b>' . e($u["room_name"]) . '</b><small>' . e($lbl) . '</small></span></div>'; }
echo '</div></div>';
// today
echo '<div class="card today gap"><div class="ch"><div><h3>Today</h3><p class="muted">Arrivals (' . e($h["check_in_time"]) . ') and departures (' . e($h["check_out_time"]) . ')</p></div></div><div class="cols2">';
foreach (array(array("Arrivals", $arr, "No arrivals today", "inout"), array("Due to check out", $dep, "No departures due today", "out")) as $blk) {
    $rows = array(); while ($blk[1] && ($x = mysqli_fetch_assoc($blk[1]))) { $rows[] = $x; }
    echo '<div><h5>' . ic($blk[3], 15) . ' ' . $blk[0] . ' <em>' . count($rows) . '</em></h5>';
    if (!$rows) { echo '<p class="muted">' . $blk[2] . '</p>'; } else { echo '<ul class="tl">'; foreach ($rows as $x) { echo '<li><span><b>' . e($x["full_name"]) . '</b><small>' . e($x["units"]) . ' · <span class="mono">' . e($x["booking_code"]) . '</span></small></span><span>' . res_badge($x["status"]) . ' <a class="btn3 sm" href="/admin/' . ($x["booking_type"] == "event" ? "events" : "reservations") . '.php?view=' . (int)$x["id"] . '">View</a></span></li>'; } echo '</ul>'; }
    echo '</div>';
}
echo '</div></div>';
echo '<div class="card gap"><div class="ch"><div><h3>Availability · next 21 days</h3><p class="muted">Every unit, day by day</p></div></div>' . availability_matrix($conn) . '</div>';
// latest
echo '<div class="card tcard gap"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>Latest reservations</h3></div><a class="btn3 sm" href="/admin/reservations.php">See all</a></div><div class="scrollx">';
if (!mysqli_num_rows($latest)) { echo empty_state("No reservations yet", "New bookings from the website will appear here."); }
else {
    echo '<table class="t"><thead><tr><th>Reference</th><th>Guest</th><th>Unit</th><th>Dates</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>';
    while ($b = mysqli_fetch_assoc($latest)) { echo '<tr><td class="mono nowrap">' . e($b["booking_code"]) . '</td><td>' . e($b["full_name"]) . '</td><td>' . e($b["units"]) . ($b["booking_type"] == "event" ? ' ' . badge("Event", "gray") : '') . '</td><td class="nowrap">' . e(short_range($b["check_in"], $b["check_out"])) . '</td><td>' . money($b["total_amount"]) . '</td><td>' . res_badge($b["status"]) . '</td><td class="right"><a class="btn3 sm" href="/admin/' . ($b["booking_type"] == "event" ? "events" : "reservations") . '.php?view=' . (int)$b["id"] . '">View</a></td></tr>'; }
    echo '</tbody></table>';
}
echo '</div></div>';
admin_foot();

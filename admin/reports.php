<?php include "auth.php"; require_super();
$today = date("Y-m-d");
$from = valid_date(get("from")) ? get("from") : date("Y-m-01"); $to = valid_date(get("to")) ? get("to") : $today;
if ($from > $to) { $t = $from; $from = $to; $to = $t; }
$live = "r.status NOT IN ('cancelled','rejected')";
function rep_one($conn, $sql, $p) { $r = mysqli_fetch_row(db_query($conn, $sql, "ss", $p)); return $r ? (float)$r[0] : 0; }
$created = (int)rep_one($conn, "SELECT COUNT(*) FROM reservations r WHERE DATE(r.created_at) BETWEEN ? AND ?", array($from, $to));
$active = rep_one($conn, "SELECT COALESCE(SUM(r.total_amount),0) FROM reservations r WHERE r.status IN ('approved','checked_in','checked_out') AND DATE(r.created_at) BETWEEN ? AND ?", array($from, $to));
$collected = rep_one($conn, "SELECT COALESCE(SUM(p.amount),0) FROM " . sql_collected_from() . " WHERE DATE(" . sql_collected_date() . ") BETWEEN ? AND ?", array($from, $to));
$refunded = rep_one($conn, "SELECT COALESCE(SUM(amount),0) FROM refunds WHERE DATE(created_at) BETWEEN ? AND ?", array($from, $to));
$net = $collected - $refunded;
$closed = (int)rep_one($conn, "SELECT COUNT(*) FROM reservations r WHERE r.status IN ('cancelled','rejected') AND DATE(r.created_at) BETWEEN ? AND ?", array($from, $to));
// chart data by month
$booked = array(); $coll = array();
$q = db_query($conn, "SELECT DATE_FORMAT(r.created_at,'%Y-%m') AS m, SUM(r.total_amount) AS v FROM reservations r WHERE $live AND DATE(r.created_at) BETWEEN ? AND ? GROUP BY m", "ss", array($from, $to)); while ($r = mysqli_fetch_assoc($q)) { $booked[$r["m"]] = (float)$r["v"]; }
$q = db_query($conn, "SELECT DATE_FORMAT(" . sql_collected_date() . ",'%Y-%m') AS m, SUM(p.amount) AS v FROM " . sql_collected_from() . " WHERE DATE(" . sql_collected_date() . ") BETWEEN ? AND ? GROUP BY m", "ss", array($from, $to)); while ($r = mysqli_fetch_assoc($q)) { $coll[$r["m"]] = (float)$r["v"]; }
$months = array(); $c = strtotime(date("Y-m-01", strtotime($from))); $end = strtotime(date("Y-m-01", strtotime($to)));
while ($c <= $end && count($months) < 36) { $months[] = date("Y-m", $c); $c = strtotime("+1 month", $c); }
function chart_svg($months, $booked, $coll) {
    $max = 0; foreach ($months as $m) { $max = max($max, isset($booked[$m]) ? $booked[$m] : 0, isset($coll[$m]) ? $coll[$m] : 0); }
    if ($max <= 0) { return '<p class="muted" style="padding:1.5rem 0;text-align:center">No bookings or payments in this period.</p>'; }
    $mag = pow(10, floor(log10($max))); $step = $mag; foreach (array(1, 2, 2.5, 5, 10) as $k) { if ($max / ($k * $mag) <= 4) { $step = $k * $mag; break; } } $top = $step * ceil($max / $step);
    $W = 900; $H = 300; $L = 70; $B = 36; $T = 12; $pw = $W - $L - 10; $ph = $H - $B - $T; $n = count($months); $gw = $pw / $n; $bw = min(150, $gw * 0.38);
    $s = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Booked value versus collected payments by month">';
    for ($v = 0; $v <= $top + 0.001; $v += $step) { $y = $T + $ph - ($v / $top) * $ph; $s .= '<line x1="' . $L . '" x2="' . ($W - 10) . '" y1="' . $y . '" y2="' . $y . '" stroke="#e5decb" stroke-dasharray="3 3"/><text x="' . ($L - 8) . '" y="' . ($y + 4) . '" text-anchor="end" font-size="11" fill="#6f7a70">₱' . number_format($v) . '</text>'; }
    foreach ($months as $i => $m) {
        $cx = $L + $gw * $i + $gw / 2; $b = isset($booked[$m]) ? $booked[$m] : 0; $k = isset($coll[$m]) ? $coll[$m] : 0;
        $hb = ($b / $top) * $ph; $hk = ($k / $top) * $ph;
        $s .= '<g><title>' . e($m . " · Booked value ₱" . number_format($b) . " · Collected ₱" . number_format($k)) . '</title><rect x="' . ($cx - $bw) . '" y="' . ($T + $ph - $hb) . '" width="' . $bw . '" height="' . $hb . '" fill="#2c5a3a"/><rect x="' . $cx . '" y="' . ($T + $ph - $hk) . '" width="' . $bw . '" height="' . $hk . '" fill="#E8A94B"/></g><text x="' . $cx . '" y="' . ($H - 12) . '" text-anchor="middle" font-size="11" fill="#6f7a70">' . e($m) . '</text>';
    }
    return $s . '</svg><div class="lg"><span><i style="background:#2c5a3a"></i>Booked value</span><span><i style="background:#E8A94B"></i>Collected</span></div>';
}
// by room type: every room line in live reservations created in the period (new multi-room rows + older single-room rows)
$items = "SELECT r.id AS rid, x.room_id, x.check_in, x.check_out, x.line_total AS amt FROM reservations r JOIN reservation_rooms x ON x.reservation_id=r.id WHERE $live AND DATE(r.created_at) BETWEEN ? AND ?
  UNION ALL SELECT r.id, r.room_id, r.check_in, r.check_out, r.total_amount FROM reservations r WHERE $live AND DATE(r.created_at) BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM reservation_rooms x0 WHERE x0.reservation_id=r.id)";
$bytype = db_query($conn, "SELECT rt.name, COUNT(*) AS n, COALESCE(SUM(DATEDIFF(i.check_out, i.check_in)),0) AS nights, COALESCE(SUM(i.amt),0) AS rev FROM ($items) i JOIN rooms rm ON rm.id=i.room_id JOIN room_types rt ON rt.id=rm.room_type_id GROUP BY rt.id, rt.name ORDER BY rt.id", "ssss", array($from, $to, $from, $to));
$bystatus = db_query($conn, "SELECT r.status, COUNT(*) AS n, COALESCE(SUM(r.total_amount),0) AS v FROM reservations r WHERE DATE(r.created_at) BETWEEN ? AND ? GROUP BY r.status ORDER BY FIELD(r.status,'pending','approved','checked_in','checked_out','rejected','cancelled')", "ss", array($from, $to));
admin_head("Reports", "", '<button type="button" class="btn3" data-print>Print report</button>');
echo '<div class="printonly"><b>Admin — Bella Vista Hotel &amp; Events Place</b> · printed ' . date("n/j/y, g:i A") . '</div>';
echo '<div class="card noprint"><div class="ch"><div><h3>Date range</h3></div></div><form method="get" class="range"><label>From<input type="date" name="from" value="' . e($from) . '"></label><label>To<input type="date" name="to" value="' . e($to) . '"></label><button class="btn sm">Apply</button>'
    . '<button type="button" class="btn2 sm" data-preset data-from="' . date("Y-m-01") . '" data-to="' . $today . '">This month</button><button type="button" class="btn2 sm" data-preset data-from="' . date("Y-m-d", strtotime("-29 days")) . '" data-to="' . $today . '">Last 30 days</button><button type="button" class="btn2 sm" data-preset data-from="' . date("Y-01-01") . '" data-to="' . $today . '">This year</button></form></div>';
echo '<p class="muted" style="margin:.8rem 0">' . e(date("M j, Y", strtotime($from)) . " – " . date("M j, Y", strtotime($to))) . ' · Asia/Manila. Bookings by creation date; verified payments by collection date.</p>';
echo '<div class="stats six">' . stat_card("Reservations created", $created, "", "cal", "gray") . stat_card("Confirmed/active value", money($active), "", "cal", "gray") . stat_card("Collected payments", money($collected), "Verified payments", "card", "gray") . stat_card("Refunds", money($refunded), "Issued to guests", "swap", "gray") . stat_card("Net collected", money($net), "Collected minus refunds", "card", "gray") . stat_card("Cancelled/rejected", $closed, "", "ban", "gray") . '</div>';
echo '<div class="card"><div class="ch"><div><h3>Booked value vs collected</h3><p class="muted">Booked value excludes cancelled and rejected reservations.</p></div></div><div class="chartbox">' . chart_svg($months, $booked, $coll) . '</div></div>';
echo '<div class="card tcard gap"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>By room type</h3><p class="muted">Items in non-cancelled, non-rejected reservations created in the period.</p></div></div><div class="scrollx"><table class="t"><thead><tr><th>Room type</th><th>Reservations (items)</th><th>Nights sold</th><th>Revenue</th></tr></thead><tbody>';
$any = false; while ($r = mysqli_fetch_assoc($bytype)) { $any = true; echo '<tr><td>' . e($r["name"]) . '</td><td>' . (int)$r["n"] . '</td><td>' . (int)$r["nights"] . '</td><td>' . money($r["rev"]) . '</td></tr>'; }
if (!$any) { echo '<tr><td colspan="4" class="muted">No room bookings in this period.</td></tr>'; }
echo '</tbody></table></div></div><div class="card tcard gap"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>By status</h3></div></div><div class="scrollx"><table class="t"><thead><tr><th>Status</th><th>Count</th><th>Value</th></tr></thead><tbody>';
$any = false; while ($r = mysqli_fetch_assoc($bystatus)) { $any = true; echo '<tr><td>' . res_badge($r["status"]) . '</td><td>' . (int)$r["n"] . '</td><td>' . money($r["v"]) . '</td></tr>'; }
if (!$any) { echo '<tr><td colspan="3" class="muted">No reservations in this period.</td></tr>'; }
$rf = mysqli_fetch_row(db_query($conn, "SELECT COUNT(*), COALESCE(SUM(amount),0) FROM refunds WHERE DATE(created_at) BETWEEN ? AND ?", "ss", array($from, $to)));
echo '<tr><td>' . badge("Refunded", "gray") . '</td><td>' . (int)$rf[0] . '</td><td>' . money($rf[1]) . '</td></tr>';
echo '</tbody></table></div></div>';
admin_foot();

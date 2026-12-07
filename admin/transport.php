<?php include "auth.php"; require_once __DIR__ . "/../includes/mailer.php";
$tabs = array("pending" => "Requested", "arranged" => "Arranged", "declined" => "Declined", "cancelled" => "Cancelled");
$isterm = get("tab") == "terminals";
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $op = post("op");
    if (in_array($op, array("add_terminal", "save_terminal", "delete_terminal"))) {   // Terminals & rates (fixed price per terminal)
        $tid = (int)post("tid"); $name = trim(mb_substr(post("name"), 0, 100)); $price = round((float)post("price"), 2);
        if ($op == "delete_terminal") { db_query($conn, "DELETE FROM transport_terminals WHERE id=?", "i", array($tid)); flash("Terminal removed. Transfers already booked keep their price."); }
        elseif ($name == "") { flash("Enter the terminal name.", false); }
        elseif ($price <= 0 || $price > 1000000) { flash("Enter a rate greater than zero.", false); }
        elseif ($op == "add_terminal") { db_query($conn, "INSERT INTO transport_terminals (name, price, active, sort_order) VALUES (?, ?, 1, ?)", "sdi", array($name, $price, (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(MAX(sort_order),0)+1 FROM transport_terminals"))[0])); flash($name . " added at " . money2($price) . "."); }
        else { db_query($conn, "UPDATE transport_terminals SET name=?, price=?, active=? WHERE id=?", "sdii", array($name, $price, post("active") == "1" ? 1 : 0, $tid)); flash($name . " saved at " . money2($price) . ". New bookings use this rate."); }
        go("/admin/transport.php?tab=terminals");
    }
    $id = (int)post("id"); $note = mb_substr(post("note"), 0, 200);
    $map = array("arrange" => "arranged", "decline" => "declined", "cancel" => "cancelled", "reopen" => "pending");
    if (isset($map[$op])) {
        db_query($conn, "UPDATE reservation_transport SET quote_status=?, admin_note=? WHERE id=?", "ssi", array($map[$op], $note != "" ? $note : null, $id));
        $tmsg = $op == "arrange" ? "Transfer arranged." : ($op == "decline" ? "Transfer declined." : ($op == "cancel" ? "Transfer cancelled." : "Transfer moved back to requested."));
        if ($op == "reopen") { flash($tmsg); } else { flash_mail($tmsg, notify_transport($conn, $id), "tr", $id); }
    }
    go("/admin/transport.php?tab=" . urlencode(isset($map[$op]) ? $map[$op] : "pending") . "&view=" . $id);
}
// One transfer request as a right-hand drawer: full details, guest contact, quote form + Email guest
function transfer_drawer($conn, $id, $tabs) {
    $t = mysqli_fetch_assoc(db_query($conn, "SELECT t.*, r.booking_code, r.status AS res_status, r.check_in, r.check_out, g.full_name, g.phone, g.email, g.address FROM reservation_transport t JOIN reservations r ON r.id=t.reservation_id JOIN guests g ON g.id=r.guest_id WHERE t.id=?", "i", array($id)));
    if (!$t) { return drawer_frag("TRANSPORT", "Not found", "", '<p class="muted">That request no longer exists.</p>'); }
    $tone = $t["quote_status"] == "arranged" ? "green" : ($t["quote_status"] == "pending" ? "amber" : ($t["quote_status"] == "declined" ? "red" : "gray"));
    $body = '<dl class="dl"><dt>Service</dt><dd>' . ($t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off") . '</dd><dt>Terminal</dt><dd>' . e($t["location"]) . '</dd><dt>When</dt><dd>' . e(date("D, M j, Y", strtotime($t["travel_date"])) . " · " . $t["travel_time"]) . '</dd><dt>Passengers</dt><dd>' . (int)$t["passengers"] . '</dd>' . (!empty($t["trip_no"]) ? '<dt>Flight/bus/trip no.</dt><dd>' . e($t["trip_no"]) . '</dd>' : '')
        . '<dt>Guest</dt><dd>' . e($t["full_name"]) . '</dd><dt>Email</dt><dd>' . e($t["email"]) . '</dd><dt>Contact</dt><dd>' . ($t["phone"] ? e($t["phone"]) : "—") . '</dd><dt>Booking</dt><dd><a class="mono" href="/admin/reservations.php?view=' . (int)$t["reservation_id"] . '">' . e($t["booking_code"]) . '</a> ' . res_badge($t["res_status"]) . '<br><span class="muted">Stay ' . e(short_range($t["check_in"], $t["check_out"])) . '</span></dd>'
        . ($t["quote_amount"] !== null ? '<dt>Fixed fee</dt><dd>' . money2($t["quote_amount"]) . ' <span class="muted">(already in the reservation total)</span></dd>' : '') . ($t["admin_note"] ? '<dt>Note</dt><dd>' . e($t["admin_note"]) . '</dd>' : '') . '</dl>';
    $form = '<form method="post" action="/admin/transport.php" class="f">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$t["id"] . '">';
    if ($t["quote_status"] == "pending") {
        $body .= $form . '<h4>Confirm this transfer</h4><div class="two"><label>Note to guest / driver<input name="note" maxlength="200" value="' . e($t["admin_note"]) . '"></label></div><div class="aright" style="justify-content:flex-start"><button class="btng" name="op" value="arrange">Confirm &amp; arrange</button><button class="btn2" name="op" value="decline">Decline</button><button class="btn3" name="op" value="cancel">Cancel</button></div></form>';
    } else {
        $body .= $form . '<input type="hidden" name="note" value="' . e($t["admin_note"]) . '"><div class="aright" style="justify-content:flex-start">' . ($t["quote_status"] == "arranged" ? '<button class="btn3" name="op" value="cancel">Cancel transfer</button>' : '') . '<button class="btn2" name="op" value="reopen">Move back to requested</button></div></form>';
    }
    return drawer_frag("TRANSPORT REQUEST", ($t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off"), badge($tabs[$t["quote_status"]], $tone) . ' <span>' . e($t["location"]) . '</span>', $body, '<div class="actions">' . notify_guest_btn("tr", $t["id"], $t["email"], "/admin/transport.php?view=" . (int)$t["id"]) . '</div>');
}
if (get("drawer") != "") { header("Content-Type: text/html; charset=utf-8"); echo transfer_drawer($conn, (int)get("drawer"), $tabs); exit; }
if (get("view") != "") { $GLOBALS["ADMIN_DRAWER"] = transfer_drawer($conn, (int)get("view"), $tabs); }
$tab = isset($tabs[get("tab", "pending")]) ? get("tab", "pending") : "pending";
if ($isterm) { $tab = "terminals"; }
$cnt = array(); $cq = mysqli_query($conn, "SELECT quote_status, COUNT(*) AS n FROM reservation_transport GROUP BY quote_status"); while ($c = mysqli_fetch_assoc($cq)) { $cnt[$c["quote_status"]] = (int)$c["n"]; }
$items = array(); foreach ($tabs as $k => $l) { $items[$k] = array($l, isset($cnt[$k]) ? $cnt[$k] : 0); }
$items["terminals"] = array("Terminals & rates", (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM transport_terminals WHERE active=1"))[0]);
$list = db_query($conn, "SELECT t.*, r.booking_code, r.status AS res_status, g.full_name, g.phone, g.email FROM reservation_transport t JOIN reservations r ON r.id=t.reservation_id JOIN guests g ON g.id=r.guest_id WHERE t.quote_status=? ORDER BY t.travel_date, t.travel_time, t.id", "s", array($tab));
admin_head("Transport requests", "");
echo '<div class="bar">' . tabs("/admin/transport.php", $items, $tab) . '</div>';
if ($isterm) {   // Terminals & rates: one fixed price per terminal, same for pickups and drop-offs
    $tq = mysqli_query($conn, "SELECT * FROM transport_terminals ORDER BY sort_order, id");
    echo '<div class="card tcard"><div class="ch" style="padding:1rem 1.2rem 0;margin:0"><div><h3>Terminals &amp; rates</h3><p class="muted">Guests pick a terminal on the website and the fixed rate below is added to their reservation. The same rate applies to pickups and drop-offs.</p></div></div>';
    if (!mysqli_num_rows($tq)) { echo empty_state("No terminals yet", "Add your first terminal and its rate below.", "bus"); }
    while ($tm = mysqli_fetch_assoc($tq)) {
        echo '<form method="post" class="trm">' . csrf_field() . '<input type="hidden" name="tid" value="' . (int)$tm["id"] . '"><input name="name" maxlength="100" value="' . e($tm["name"]) . '" aria-label="Terminal name" required>'
            . '<label class="trm-p"><span>₱</span><input type="number" name="price" min="1" step="0.01" value="' . e($tm["price"]) . '" aria-label="Fixed rate" required></label>'
            . '<label class="trm-a"><input type="checkbox" name="active" value="1"' . ($tm["active"] ? ' checked' : '') . '> Shown on website</label>'
            . '<button class="btn sm" name="op" value="save_terminal">Save</button><button class="btn3 sm" name="op" value="delete_terminal" onclick="return confirm(\'Remove this terminal? Transfers already booked keep their price.\')">Delete</button></form>';
    }
    echo '<form method="post" class="trm trm-new">' . csrf_field() . '<input name="name" maxlength="100" placeholder="New terminal name" aria-label="New terminal name" required><label class="trm-p"><span>₱</span><input type="number" name="price" min="1" step="0.01" placeholder="Rate" aria-label="Fixed rate" required></label><span></span><button class="btn sm" name="op" value="add_terminal">Add terminal</button><span></span></form></div>';
    admin_foot(); exit;
}
if (!mysqli_num_rows($list)) { echo '<div class="card">' . empty_state("No " . strtolower($tabs[$tab]) . " transfers", "Transfer requests from guests appear here.", "bus") . '</div>'; }
else {
    echo '<div class="tgrid">';
    while ($t = mysqli_fetch_assoc($list)) {
        echo '<div class="card clk" tabindex="0" data-drawer="/admin/transport.php?drawer=' . (int)$t["id"] . '"><div class="ch"><div><h3>' . ($t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off") . '</h3><p class="muted">' . e($t["location"]) . '</p></div>' . badge($tabs[$t["quote_status"]], $t["quote_status"] == "arranged" ? "green" : ($t["quote_status"] == "pending" ? "amber" : ($t["quote_status"] == "declined" ? "red" : "gray"))) . '</div>'
            . '<dl class="dl"><dt>When</dt><dd>' . e(date("D, M j, Y", strtotime($t["travel_date"])) . " · " . $t["travel_time"]) . '</dd><dt>Passengers</dt><dd>' . (int)$t["passengers"] . '</dd><dt>Guest</dt><dd>' . e($t["full_name"]) . '<br><span class="muted">' . e($t["phone"] ? $t["phone"] : $t["email"]) . '</span></dd><dt>Booking</dt><dd><span class="mono">' . e($t["booking_code"]) . '</span> ' . res_badge($t["res_status"]) . '</dd>'
            . ($t["quote_amount"] !== null ? '<dt>Fixed fee</dt><dd>' . money2($t["quote_amount"]) . '</dd>' : '') . '</dl><div class="aright"><button type="button" class="btn3 sm" data-drawer="/admin/transport.php?drawer=' . (int)$t["id"] . '">View details</button></div></div>';
    }
    echo '</div>';
}
admin_foot();

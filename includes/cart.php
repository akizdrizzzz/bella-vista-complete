<?php
// Cart lives in the PHP session ($_SESSION["bv"]). Prices are ALWAYS recalculated here from the database,
// never trusted from the browser.
function cart_data() {
    if (!isset($_SESSION["bv"])) { $_SESSION["bv"] = array("rooms" => array(), "extras" => array(), "transport" => array(), "event" => null); }
    return $_SESSION["bv"];
}
function cart_save($c) { $_SESSION["bv"] = $c; }
function cart_uid() { return bin2hex(random_bytes(4)); }
function room_image($t) { return photo_url($t["image"]); }

// Guest limit for per-person add-ons = what the rooms in the cart can hold (3 Standard, 5 Family).
// With no room in the cart yet we use the smallest limit (3) so nobody over-orders before choosing a room.
function cart_room_info($conn) {
    $c = cart_data(); $cap = 0; $names = array();
    if (!empty($c["event"]) && !$c["rooms"]) { $g = (int)$c["event"]["guests"]; return array("cap" => max(1, $g), "note" => "Up to " . max(1, $g) . " for your Event Hall guests"); }
    foreach ($c["rooms"] as $r) { $t = mysqli_fetch_assoc(db_query($conn, "SELECT name, max_capacity FROM room_types WHERE id=?", "i", array($r["type_id"]))); if ($t) { $cap += (int)$t["max_capacity"]; $names[$t["name"]] = true; } }
    if ($cap < 1) { return array("cap" => 3, "note" => "Up to 3 for the standard room (5 with a family room). Add a room to your cart to confirm."); }
    $kinds = array_keys($names);
    if (count($kinds) == 1) { $label = "the " . strtolower($kinds[0]) . ($cap > 5 ? "s" : ""); } else { $label = "the rooms"; }
    return array("cap" => $cap, "note" => "Up to " . $cap . " for " . $label . " in your cart");
}
function cart_room_cap($conn) { $i = cart_room_info($conn); return $i["cap"]; }
// Largest quantity allowed for one add-on: fixed-rate items = 1, items with their own limit (Event Catering = 5) use it, the rest follow the room limit.
function extra_cap($e, $room_cap) {
    if ($e["rule"] == "once") { return 1; }
    if (isset($e["max_qty"]) && (int)$e["max_qty"] > 0) { return (int)$e["max_qty"]; }
    return max(1, (int)$room_cap);
}

// Works out every line, subtotal and the grand total
function cart_build($conn) {
    $c = cart_data();
    $out = array("rooms" => array(), "extras" => array(), "transport" => array(), "event" => null, "rooms_total" => 0, "event_total" => 0, "extras_total" => 0, "transport_total" => 0, "total" => 0, "down" => 0, "count" => 0, "nights" => 1);
    foreach ($c["rooms"] as $r) {
        $t = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM room_types WHERE id=?", "i", array($r["type_id"])));
        $u = mysqli_fetch_assoc(db_query($conn, "SELECT room_name FROM rooms WHERE id=?", "i", array($r["room_id"])));
        if (!$t || !$u) { continue; }
        $n = max(1, (int)count_nights($r["in"], $r["out"]));
        $out["rooms"][] = array("uid" => $r["uid"], "type" => $t["name"], "unit" => $u["room_name"], "in" => $r["in"], "out" => $r["out"], "nights" => $n, "guests" => $r["guests"],
            "extra_guests" => max(0, $r["guests"] - $t["base_capacity"]), "total" => compute_total($t, $n, $r["guests"]), "img" => room_image($t), "type_id" => (int)$t["id"], "room_id" => (int)$r["room_id"]);
        $out["rooms_total"] += compute_total($t, $n, $r["guests"]);
        $out["nights"] = max($out["nights"], $n);
    }
    if (!empty($c["event"])) {
        $ev = $c["event"]; $eh = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM room_types WHERE name='Event Hall'"));
        $hall = $eh ? mysqli_fetch_assoc(db_query($conn, "SELECT id FROM rooms WHERE room_type_id=? ORDER BY id LIMIT 1", "i", array($eh["id"]))) : null;
        if ($eh && $hall) {
            $n = max(1, (int)round(count_nights($ev["start"], $ev["end"]))); $g = max(1, min((int)$eh["max_capacity"], (int)$ev["guests"]));
            $tot = compute_total($eh, $n, $g);
            $out["event"] = array("uid" => $ev["uid"], "start" => $ev["start"], "end" => $ev["end"], "nights" => $n, "guests" => $g, "type" => $ev["type"], "notes" => $ev["notes"], "total" => $tot, "img" => photo_url($eh["image"]), "hall_id" => (int)$hall["id"]);
            $out["event_total"] = $tot; $out["nights"] = max($out["nights"], $n);
        }
    }
    $ri = cart_room_info($conn); $room_cap = $ri["cap"]; $out["cap"] = $room_cap; $out["cap_note"] = $ri["note"];
    foreach ($c["extras"] as $x) {
        $e = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM extras WHERE id=?", "i", array($x["extra_id"])));
        if (!$e) { continue; }
        $cap = extra_cap($e, $room_cap); $qty = max(1, min($cap, (int)$x["qty"]));   // never more than the limit, even if the rooms changed
        $unit = $e["price"] * ($e["rule"] == "pn" ? $out["nights"] : 1);
        $out["extras"][] = array("uid" => $x["uid"], "extra_id" => (int)$e["id"], "name" => $e["name"], "rule" => $e["rule"], "qty" => $qty, "cap" => $cap, "unit" => $unit, "total" => $unit * $qty);
        $out["extras_total"] += $unit * $qty;
    }
    foreach ($c["transport"] as $t) {   // fixed rate per terminal: the price always comes from the database, never from the browser
        $tm = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM transport_terminals WHERE id=? AND active=1", "i", array((int)$t["terminal_id"])));
        if (!$tm) { continue; }   // terminal was switched off or removed after it was added
        $t["location"] = $tm["name"]; $t["fee"] = (float)$tm["price"];
        $out["transport"][] = $t; $out["transport_total"] += (float)$tm["price"];
    }
    $out["total"] = $out["rooms_total"] + $out["event_total"] + $out["extras_total"] + $out["transport_total"];
    $out["down"] = round($out["total"] / 2, 2);
    $out["count"] = count($out["rooms"]) + ($out["event"] ? 1 : 0) + count($out["extras"]) + count($out["transport"]);
    return $out;
}

// Adds a room unit. Returns an error text, or "" when added.
function cart_add_room($conn, $type_id, $room_id, $in, $out, $guests) {
    $t = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM room_types WHERE id=? AND name<>'Event Hall'", "i", array($type_id)));
    if (!$t) { return "Please choose a room."; }
    $u = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM rooms WHERE id=? AND room_type_id=?", "ii", array($room_id, $type_id)));
    if (!$u) { return "Please choose a room unit."; }
    $okdate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $in) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $out);
    if (!$okdate) { return "Please choose check-in and check-out dates."; }
    if ($in < date("Y-m-d")) { return "Check-in cannot be in the past."; }
    if ($out <= $in) { return "Check-out must be after check-in."; }
    if (count_nights($in, $out) > 30) { return "Stays are limited to 30 nights per room."; }
    if ($guests < 1 || $guests > $t["max_capacity"]) { return $t["name"] . " allows up to " . (int)$t["max_capacity"] . " guests."; }
    $c = cart_data();
    foreach ($c["rooms"] as $r) {
        if ($r["room_id"] == $room_id && $r["in"] < $out && $r["out"] > $in) { return "That room is already in your cart for overlapping dates."; }
    }
    if (!room_is_free($conn, $room_id, $in, $out)) { return "Sorry, that room is not available on those dates."; }
    $c["rooms"][] = array("uid" => cart_uid(), "type_id" => $type_id, "room_id" => $room_id, "in" => $in, "out" => $out, "guests" => $guests);
    cart_save($c); return "";
}
// One Event Hall booking per cart. Same checks as the Event Hall form; the price is always recalculated in cart_build().
function cart_add_event($conn, $start, $end, $guests, $type, $other, $notes) {
    $eh = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM room_types WHERE name='Event Hall'"));
    $hall = $eh ? mysqli_fetch_assoc(db_query($conn, "SELECT id FROM rooms WHERE room_type_id=? ORDER BY id LIMIT 1", "i", array($eh["id"]))) : null;
    if (!$eh || !$hall) { return "The Event Hall is not available for booking right now."; }
    $okd = function ($d) { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };
    if (!$okd($start) || $start < date("Y-m-d")) { return "Please choose a start date today or later."; }
    if (!$okd($end) || $end <= $start) { return "The end date must be after the start date."; }
    $types = array("Wedding", "Birthday / Debut", "Family reunion", "Corporate event", "Baptism / Christening", "Other"); $type = trim($type); $other = trim($other);
    if ($type == "Other") { if (mb_strlen($other) < 2 || mb_strlen($other) > 40) { return "Please tell us what type of event it is (2–40 characters)."; } $type = "Other: " . $other; }
    elseif (!in_array($type, $types)) { return "Please choose the type of event."; }
    $guests = max(1, min((int)$eh["max_capacity"], (int)$guests));
    if (!room_is_free($conn, (int)$hall["id"], $start, $end)) { return "Sorry, the Event Hall is already booked for some of " . date_nice($start) . " – " . date_nice($end) . ". Please choose different dates."; }
    $c = cart_data();
    $c["event"] = array("uid" => cart_uid(), "start" => $start, "end" => $end, "guests" => $guests, "type" => $type, "notes" => mb_substr(trim($notes), 0, 500));
    cart_save($c); return "";
}
function cart_add_extra($conn, $extra_id, $qty) {
    $e = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM extras WHERE id=? AND active=1 AND category<>'Transfers & Pickup'", "i", array($extra_id)));
    if (!$e) { return "Unknown add-on."; }
    $cap = extra_cap($e, cart_room_cap($conn));
    if ($e["rule"] == "once") { $qty = 1; }   // fixed-rate items have no quantity
    if ($qty < 1) { return "Quantity must be at least 1."; }
    $c = cart_data(); $found = false;
    foreach ($c["extras"] as $k => $x) {
        if ($x["extra_id"] == $extra_id) {
            $found = true;
            if ($e["rule"] == "once") { break; }   // already in the cart
            if ($x["qty"] + $qty > $cap) { return "You can add up to " . $cap . " guest" . ($cap > 1 ? "s" : "") . " for " . $e["name"] . " (" . $x["qty"] . " already in your cart)."; }
            $c["extras"][$k]["qty"] = $x["qty"] + $qty;
        }
    }
    if (!$found) {
        if ($qty > $cap) { return "You can add up to " . $cap . " guest" . ($cap > 1 ? "s" : "") . " for " . $e["name"] . "."; }
        $c["extras"][] = array("uid" => cart_uid(), "extra_id" => $extra_id, "qty" => $qty);
    }
    cart_save($c); return "";
}
function transport_terminals($conn) {
    $a = array(); $q = mysqli_query($conn, "SELECT * FROM transport_terminals WHERE active=1 ORDER BY sort_order, id");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $a[] = $r; }
    return $a;
}
function cart_add_transport($conn, $kind, $terminal_id, $date, $time, $pax, $trip_no = "") {
    if (!in_array($kind, array("arrival", "departure"))) { return "Please choose arrival or departure."; }
    $tm = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM transport_terminals WHERE id=? AND active=1", "i", array((int)$terminal_id)));
    if (!$tm) { return "Please choose a terminal."; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date("Y-m-d")) { return "Please choose a valid date."; }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) { return "Please choose a time."; }
    if ($pax < 1 || $pax > 15) { return "Passengers must be between 1 and 15."; }
    $trip_no = trim($trip_no); if (mb_strlen($trip_no) > 40) { return "The flight / bus / trip number is too long (40 characters max)."; }
    $c = cart_data();
    if (count($c["transport"]) >= 4) { return "You can add up to 4 transport requests."; }
    $c["transport"][] = array("uid" => cart_uid(), "kind" => $kind, "terminal_id" => (int)$tm["id"], "date" => $date, "time" => $time, "pax" => $pax, "trip_no" => $trip_no);
    cart_save($c); return "";
}
function cart_remove($uid) {
    $c = cart_data();
    foreach (array("rooms", "extras", "transport") as $k) { foreach ($c[$k] as $i => $x) { if ($x["uid"] == $uid) { unset($c[$k][$i]); $c[$k] = array_values($c[$k]); } } }
    if (!empty($c["event"]) && $c["event"]["uid"] == $uid) { $c["event"] = null; }
    cart_save($c);
}
function cart_set_qty($conn, $uid, $qty) {
    $c = cart_data(); $room_cap = cart_room_cap($conn);
    foreach ($c["extras"] as $i => $x) {
        if ($x["uid"] != $uid) { continue; }
        $e = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM extras WHERE id=?", "i", array($x["extra_id"])));
        if ($qty < 1 || !$e) { unset($c["extras"][$i]); $c["extras"] = array_values($c["extras"]); }
        else { $c["extras"][$i]["qty"] = min(extra_cap($e, $room_cap), $qty); }
        break;
    }
    cart_save($c);
}
function cart_clear() { unset($_SESSION["bv"]); unset($_SESSION["terms_ok"]); }

// HTML for the inside of the slide-over drawer (the browser just drops it in)
function cart_drawer_html($s) {
    if ($s["count"] == 0) {
        return '<div class="empty"><div class="ico">🛒</div><h4>Your cart is empty</h4><p>Pick a room, add a few extras and it will show up here.</p><a class="btn" href="/rooms.php">Browse rooms</a> <a class="btn2" href="/extras.php">See extras</a></div>';
    }
    $h = "";
    if ($s["rooms"]) {
        $h .= '<h5 class="grp">ROOMS</h5>';
        foreach ($s["rooms"] as $r) {
            $h .= '<div class="line"><img src="' . e($r["img"]) . '" alt=""><div class="info"><b>' . e($r["type"]) . '</b> <span class="unit">' . e($r["unit"]) . '</span><small>' . e(date_nice($r["in"])) . ' → ' . e(date_nice($r["out"])) . ' · ' . (int)$r["nights"] . ' night' . ($r["nights"] > 1 ? "s" : "") . ' · ' . (int)$r["guests"] . ' guest' . ($r["guests"] > 1 ? "s" : "") . ($r["extra_guests"] ? ' (incl. ' . (int)$r["extra_guests"] . ' extra)' : '') . '</small></div><div class="amt"><b>' . money($r["total"]) . '</b><button class="rm" data-remove="' . e($r["uid"]) . '" aria-label="Remove">Remove</button></div></div>';
        }
    }
    if ($s["event"]) {
        $v = $s["event"];
        $h .= '<h5 class="grp">EVENT HALL</h5><div class="line"><img src="' . e($v["img"]) . '" alt=""><div class="info"><b>Event Hall</b> <span class="unit">' . e($v["type"]) . '</span><small>' . e(date_nice($v["start"])) . ' → ' . e(date_nice($v["end"])) . ' · ' . (int)$v["nights"] . ' night' . ($v["nights"] > 1 ? "s" : "") . ' · ' . (int)$v["guests"] . ' guest' . ($v["guests"] > 1 ? "s" : "") . '</small></div><div class="amt"><b>' . money($v["total"]) . '</b><button class="rm" data-remove="' . e($v["uid"]) . '" aria-label="Remove">Remove</button></div></div>';
    }
    if ($s["extras"]) {
        $h .= '<h5 class="grp">EXTRAS</h5>';
        foreach ($s["extras"] as $x) {
            $h .= '<div class="line"><div class="info"><b>' . e($x["name"]) . '</b><small>' . money($x["unit"]) . ($x["rule"] == "once" ? ' · fixed rate' : ($x["rule"] == "pn" ? ' per guest, whole stay' : ' per guest')) . '</small>' . ($x["rule"] == "once" ? '' : '<div class="stepper sm"><button data-qty="' . e($x["uid"]) . '" data-to="' . ($x["qty"] - 1) . '" aria-label="Less">−</button><span>' . (int)$x["qty"] . '</span><button data-qty="' . e($x["uid"]) . '" data-to="' . ($x["qty"] + 1) . '" aria-label="More"' . ($x["qty"] >= $x["cap"] ? ' disabled title="Guest limit reached (max ' . (int)$x["cap"] . ')"' : '') . '>+</button></div><small>Max ' . (int)$x["cap"] . ' guests</small>') . '</div><div class="amt"><b>' . money($x["total"]) . '</b><button class="rm" data-remove="' . e($x["uid"]) . '">Remove</button></div></div>';
        }
    }
    if ($s["transport"]) {
        $h .= '<h5 class="grp">TRANSPORT</h5>';
        foreach ($s["transport"] as $t) {
            $h .= '<div class="line"><div class="info"><b>' . ($t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off") . '</b><small>' . e($t["location"]) . '<br>' . e(date_nice($t["date"])) . ' · ' . e($t["time"]) . ' · ' . (int)$t["pax"] . ' pax' . (!empty($t["trip_no"]) ? ' · ' . e($t["trip_no"]) : '') . '</small></div><div class="amt"><b>' . money($t["fee"]) . '</b><button class="rm" data-remove="' . e($t["uid"]) . '">Remove</button></div></div>';
        }
    }
    $h .= '<div class="quick">' . ($s["event"] && !$s["rooms"] ? '<a href="/rooms.php">+ Add rooms for your guests</a>' : '') . ($s["rooms"] && !$s["event"] ? '<a href="/events.php#reserve">+ Add the Event Hall</a>' : '') . '<a href="/extras.php">' . ($s["event"] ? '+ Add catering or other extras' : '+ Add spa, breakfast or a late check-out') . '</a><a href="/transport.php">+ Need a pickup or drop-off?</a></div>';
    return $h;
}
function cart_foot_html($s) {
    if ($s["count"] == 0) { return ""; }
    $h = ($s["event"] ? '<div class="trow"><span>Event Hall subtotal</span><b>' . money($s["event_total"]) . '</b></div>' : '') . ($s["rooms"] || !$s["event"] ? '<div class="trow"><span>Rooms subtotal</span><b>' . money($s["rooms_total"]) . '</b></div>' : '') . '<div class="trow"><span>Extras subtotal</span><b>' . money($s["extras_total"]) . '</b></div>' . ($s["transport_total"] > 0 ? '<div class="trow"><span>Transport subtotal</span><b>' . money($s["transport_total"]) . '</b></div>' : '');
    $h .= '<div class="trow grand"><span>Grand total</span><b>' . money($s["total"]) . '</b></div><div class="trow down"><span>Downpayment (50%)</span><b>' . money($s["down"]) . '</b></div>';
    if (!$s["rooms"] && !$s["event"]) { $h .= '<p class="warn">Add at least one room, or the Event Hall, to complete your reservation.</p><a class="btn gold full" href="/rooms.php">Choose a room</a> <a class="btn2 full" href="/events.php#reserve">Reserve the Event Hall</a>'; }
    else { $h .= '<a class="btn gold full" href="/checkout.php" data-proceed>Proceed to checkout →</a>'; }
    return $h;
}

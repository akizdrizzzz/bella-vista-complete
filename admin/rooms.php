<?php include "auth.php"; require_once __DIR__ . "/_photos.php";
$statuses = array("available" => "Available", "occupied" => "Occupied", "cleaning" => "Cleaning", "maintenance" => "Maintenance");
photos_handle($conn, "room", "/admin/rooms.php");
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $a = post("action");
    if ($a == "status" && isset($statuses[post("status")])) {
        db_query($conn, "UPDATE rooms SET status=? WHERE id=?", "si", array(post("status"), (int)post("id"))); flash("Unit status updated.");
    } elseif ($a == "type") {   // name, rate, capacity and the texts guests see on the website
        $id = (int)post("id"); $cur = mysqli_fetch_assoc(db_query($conn, "SELECT name FROM room_types WHERE id=?", "i", array($id)));
        $name = $cur && $cur["name"] == "Event Hall" ? "Event Hall" : mb_substr(trim(post("name")), 0, 50);   // the Event Hall keeps its name: the Events page relies on it
        if ($name == "" && $cur) { $name = $cur["name"]; }
        $base = max(1, (int)post("base_capacity")); $max = max($base, (int)post("max_capacity"));
        $lines = array_slice(array_values(array_filter(array_map("trim", preg_split('/\R/', post("features"))))), 0, 12);   // one feature per line, at most 12
        db_query($conn, "UPDATE room_types SET name=?, capacity_label=?, rate=?, base_capacity=?, max_capacity=?, extra_fee=?, description=?, full_description=?, features=? WHERE id=?", "ssdiidsssi",
            array($name, mb_substr(trim(post("capacity_label")), 0, 60), max(0, (float)post("rate")), $base, $max, max(0, (float)post("extra_fee")), mb_substr(trim(post("description")), 0, 200), mb_substr(trim(post("full_description")), 0, 3000), mb_substr(implode("\n", $lines), 0, 1500), $id));
        flash("Room details saved.");
    } elseif ($a == "add" && post("room_name") != "") {
        db_query($conn, "INSERT INTO rooms (room_type_id, room_name) VALUES (?, ?)", "is", array((int)post("room_type_id"), mb_substr(post("room_name"), 0, 50))); flash("Unit added.");
    }
    go("/admin/rooms.php");
}
$units = units_today($conn); $types = array(); $tq = mysqli_query($conn, "SELECT * FROM room_types ORDER BY id"); while ($t = mysqli_fetch_assoc($tq)) { $types[] = $t; }
admin_head("Rooms & Event Hall", "", '<button type="button" class="btn2" data-open="unitAdd">' . ic("plus", 14) . ' Add unit</button>');
echo '<div class="card"><div class="ch"><div><h3>Units</h3><p class="muted">Colour guide: the same colours and symbols are used in Housekeeping.</p></div>' . unit_legend() . '</div><div class="ugrid">';
foreach ($units as $u) {
    echo '<div class="ucard u-' . e($u["shown"]) . '"><div class="top"><span><b>' . e($u["room_name"]) . '</b><small>' . e($u["type_name"]) . '</small></span>' . unit_badge($u["shown"]) . '</div>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="' . (int)$u["id"] . '"><select class="sel" name="status" data-autosubmit aria-label="Status of ' . e($u["room_name"]) . '">';
    foreach ($statuses as $k => $lbl) { echo '<option value="' . $k . '" ' . ($u["shown"] == $k ? "selected" : "") . '>' . $lbl . '</option>'; }
    echo '</select></form><div class="nx">' . ($u["next"] ? 'Next: ' . e(short_range($u["next"]["check_in"], $u["next"]["check_out"])) . '<b class="mono">' . e($u["next"]["booking_code"]) . '</b>' : 'No upcoming booking') . '</div></div>';
}
echo '</div></div><div class="card gap"><div class="ch"><div><h3>Availability · next 21 days</h3></div></div>' . availability_matrix($conn) . '</div>';
echo '<h2 style="margin:1.6rem 0 .8rem;font-size:1.4rem">Room types &amp; rates</h2><div class="rtypes">';
foreach ($types as $t) {
    echo '<div class="rtype"><img src="' . e(photo_url($t["image"])) . '" alt="' . e($t["name"]) . '"><div class="in"><div class="hd"><h3>' . e($t["name"]) . '</h3><button type="button" class="btn3 sm" data-open="rt' . (int)$t["id"] . '">' . ic("edit", 13) . ' Edit</button></div><small class="muted">' . ($t["name"] == "Event Hall" ? "Event venue" : "Accommodation") . '</small>' . '<button type="button" class="btn2 sm phbtn" data-open="ph' . (int)$t["id"] . '">' . ic("image", 13) . ' Photos &amp; slider</button>'
        . '<dl><dt>Rate / ' . ($t["name"] == "Event Hall" ? "event" : "night") . '</dt><dd>' . money($t["rate"]) . '</dd><dt>Capacity</dt><dd>' . e(room_capacity_label($t)) . '</dd><dt>Covers</dt><dd>' . (int)$t["base_capacity"] . ' guests</dd><dt>Maximum</dt><dd>' . (int)$t["max_capacity"] . ' guests</dd><dt>Extra person</dt><dd>' . ($t["extra_fee"] > 0 ? money($t["extra_fee"]) : "—") . '</dd></dl></div></div>';
}
echo '</div>';
foreach ($types as $t) {
    $hall = $t["name"] == "Event Hall";
    echo modal_open("rt" . (int)$t["id"], "Edit " . $t["name"], "") . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="type"><input type="hidden" name="id" value="' . (int)$t["id"] . '">'
        . '<div class="two"><label>Name<input name="name" maxlength="50" value="' . e($t["name"]) . '" required' . ($hall ? ' readonly title="The Event Hall name cannot be changed"' : '') . '></label><label>Capacity label<input name="capacity_label" maxlength="60" placeholder="e.g. 2-3 guests" value="' . e($t["capacity_label"] ?? "") . '"></label></div>'
        . '<div class="two"><label>Rate per ' . ($hall ? 'event' : 'night') . ' (₱)<input type="number" step="0.01" min="0" name="rate" value="' . e($t["rate"]) . '" required></label><label>Extra person fee (₱ / night)<input type="number" step="0.01" min="0" name="extra_fee" value="' . e($t["extra_fee"]) . '"></label></div>'
        . '<div class="two"><label>Guests covered by the rate<input type="number" min="1" name="base_capacity" value="' . (int)$t["base_capacity"] . '" required></label><label>Maximum guests<input type="number" min="1" name="max_capacity" value="' . (int)$t["max_capacity"] . '" required></label></div>'
        . '<label>Short description (card)<input name="description" maxlength="200" value="' . e($t["description"]) . '"></label>'
        . '<label>Full description (details)<textarea name="full_description" rows="4" maxlength="3000" placeholder="Shown in the room details window on the website">' . e($t["full_description"] ?? "") . '</textarea></label>'
        . '<label>Features (one per line)<textarea name="features" rows="4" maxlength="1500" placeholder="Balcony with a view&#10;Air-conditioning&#10;Free Wi-Fi">' . e($t["features"] ?? "") . '</textarea></label>'
        . '<button class="btn">Save changes</button></form>' . modal_close();
}
foreach ($types as $t) {   // photo manager: one block per unit (these are the photos of the slider in the room details window)
    $uq = mysqli_query($conn, "SELECT id, room_name FROM rooms WHERE room_type_id=" . (int)$t["id"] . " ORDER BY id"); $body = "";
    while ($u = mysqli_fetch_assoc($uq)) { $body .= '<div class="pblock"><h4>' . e($u["room_name"]) . '</h4>' . photos_panel($conn, "room", $u["id"], "/admin/rooms.php?photos=" . (int)$t["id"]) . '</div>'; }
    $m = modal_open("ph" . (int)$t["id"], "Photos · " . $t["name"], "Upload, change, delete and reorder the pictures guests slide through. Each unit (Room A, FR1 ...) has its own set.", true) . $body . modal_close();
    if (get("photos") == (string)(int)$t["id"]) { $m = preg_replace('/<dialog /', '<dialog data-autoopen ', $m, 1); }
    echo $m;
}
echo modal_open("unitAdd", "Add a unit", "A new room or hall that guests can be assigned to.") . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="add"><label>Unit name<input name="room_name" maxlength="50" placeholder="e.g. Room D" required></label><label>Room type<select name="room_type_id">';
foreach ($types as $t) { echo '<option value="' . (int)$t["id"] . '">' . e($t["name"]) . '</option>'; }
echo '</select></label><button class="btn">Add unit</button></form>' . modal_close();
admin_foot();

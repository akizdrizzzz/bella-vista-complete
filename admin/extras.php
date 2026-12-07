<?php include "auth.php"; require_once __DIR__ . "/../includes/mailer.php";
$tabs = array("requested" => "Requested", "scheduled" => "Scheduled", "done" => "Done", "cancelled" => "Cancelled", "all" => "All");
$rules = array("person" => "per person", "pn" => "per person, per night", "once" => "fixed rate");
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $op = post("op");
    if ($op == "status" && isset($tabs[post("status")]) && post("status") != "all") {
        db_query($conn, "UPDATE reservation_extras SET status=?, scheduled_at=IF(?='scheduled', COALESCE(scheduled_at, NOW()), scheduled_at) WHERE id=?", "ssi", array(post("status"), post("status"), (int)post("id"))); flash_mail("Extra marked " . post("status") . ".", post("status") == "requested" ? array(true, "", null) : notify_extra($conn, (int)post("id")), post("status") == "requested" ? "" : "ex", (int)post("id"));
    } elseif ($op == "toggle") {
        db_query($conn, "UPDATE extras SET active=? WHERE id=?", "ii", array(post("active") == "1" ? 1 : 0, (int)post("id"))); flash(post("active") == "1" ? "Extra is now offered to guests." : "Extra hidden from guests.");
    } elseif ($op == "edit") {
        $rule = isset($rules[post("rule")]) ? post("rule") : "once";
        if (post("name") == "" || (float)post("price") < 0) { flash("Enter a name and a valid rate.", false); }
        else {
            $cur = mysqli_fetch_assoc(db_query($conn, "SELECT image FROM extras WHERE id=?", "i", array((int)post("id")))); $img = $cur ? $cur["image"] : "";
            list($nf, $err) = save_site_photo(isset($_FILES["photo"]) ? $_FILES["photo"] : null);   // change the picture
            if ($nf != "") { forget_site_photo($img); $img = $nf; } elseif (post("remove_photo") == "1") { forget_site_photo($img); $img = ""; }   // delete the picture (the default one is shown)
            db_query($conn, "UPDATE extras SET name=?, category=?, price=?, rule=?, description=?, image=?, active=? WHERE id=?", "ssdsssii", array(mb_substr(post("name"), 0, 100), mb_substr(post("category"), 0, 40), (float)post("price"), $rule, mb_substr(post("description"), 0, 500), $img, post("active") == "1" ? 1 : 0, (int)post("id")));
            flash($err != "" ? "Extra saved, but the picture was not changed: " . $err : "Extra saved.", $err == "");
        }
    } elseif ($op == "add") {   // + Add extra
        $rule = isset($rules[post("rule")]) ? post("rule") : "once";
        if (post("name") == "" || post("category") == "" || (float)post("price") < 0) { flash("Enter a name, a category and a valid rate.", false); }
        else {
            list($nf, $err) = save_site_photo(isset($_FILES["photo"]) ? $_FILES["photo"] : null);
            db_query($conn, "INSERT INTO extras (category, name, price, rule, needs_note, description, image, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)", "ssdsiss", array(mb_substr(post("category"), 0, 40), mb_substr(post("name"), 0, 100), (float)post("price"), $rule, post("needs_note") == "1" ? 1 : 0, mb_substr(post("description"), 0, 500), $nf));
            flash($err != "" ? "Extra added, but the picture was not saved: " . $err : "Extra added. Guests can now see it on the Extras page.", $err == "");
        }
    }
    go("/admin/extras.php?tab=" . urlencode(get("tab", "requested")) . (post("op") == "status" ? "&view=" . (int)post("id") : ""));
}
// One booked extra as a right-hand drawer: service, quantity, totals, guest contact, status buttons + Email guest
function extra_drawer($conn, $id, $tabs) {
    $x = mysqli_fetch_assoc(db_query($conn, "SELECT x.*, r.booking_code, r.status AS res_status, r.check_in, r.check_out, g.full_name, g.phone, g.email FROM reservation_extras x JOIN reservations r ON r.id=x.reservation_id JOIN guests g ON g.id=r.guest_id WHERE x.id=?", "i", array($id)));
    if (!$x) { return drawer_frag("EXTRA", "Not found", "", '<p class="muted">That extra no longer exists.</p>'); }
    $tone = array("requested" => "amber", "scheduled" => "blue", "done" => "green", "cancelled" => "gray");
    $body = '<dl class="dl"><dt>Service</dt><dd>' . e($x["name"]) . '</dd><dt>Quantity</dt><dd>' . (int)$x["qty"] . '</dd><dt>Unit price</dt><dd>' . money2($x["unit_price"]) . '</dd><dt>Total</dt><dd><b>' . money2($x["total"]) . '</b></dd><dt>Added</dt><dd>' . e(dt_nice($x["created_at"])) . '</dd>' . ($x["scheduled_at"] ? '<dt>Scheduled</dt><dd>' . e(dt_nice($x["scheduled_at"])) . '</dd>' : '') . ($x["note"] ? '<dt>Note</dt><dd>' . e($x["note"]) . '</dd>' : '')
        . '<dt>Guest</dt><dd>' . e($x["full_name"]) . '</dd><dt>Email</dt><dd>' . e($x["email"]) . '</dd><dt>Contact</dt><dd>' . ($x["phone"] ? e($x["phone"]) : "—") . '</dd><dt>Booking</dt><dd><a class="mono" href="/admin/reservations.php?view=' . (int)$x["reservation_id"] . '">' . e($x["booking_code"]) . '</a> ' . res_badge($x["res_status"]) . '<br><span class="muted">Stay ' . e(short_range($x["check_in"], $x["check_out"])) . '</span></dd></dl>';
    $f = '<form method="post" action="/admin/extras.php" class="inl">' . csrf_field() . '<input type="hidden" name="op" value="status"><input type="hidden" name="id" value="' . (int)$x["id"] . '">';
    $act = notify_guest_btn("ex", $x["id"], $x["email"], "/admin/extras.php?view=" . (int)$x["id"]);
    if ($x["status"] == "requested") { $act .= $f . '<button class="btn" name="status" value="scheduled">Mark scheduled</button></form>'; }
    if ($x["status"] == "scheduled") { $act .= $f . '<button class="btn" name="status" value="done">Mark done</button></form>'; }
    if (in_array($x["status"], array("scheduled", "done", "cancelled"))) { $act .= $f . '<button class="btn2" name="status" value="requested">Back to requested</button></form>'; }
    if ($x["status"] != "cancelled") { $act .= $f . '<button class="btn3" name="status" value="cancelled" onclick="return confirm(\'Cancel this extra?\')">Cancel extra</button></form>'; }
    return drawer_frag("EXTRA / ADD-ON", $x["name"], badge($tabs[$x["status"]], $tone[$x["status"]] ?? "gray") . ' <span>× ' . (int)$x["qty"] . '</span>', $body, '<div class="actions">' . $act . '</div>');
}
if (get("drawer") != "") { header("Content-Type: text/html; charset=utf-8"); echo extra_drawer($conn, (int)get("drawer"), $tabs); exit; }
if (get("view") != "") { $GLOBALS["ADMIN_DRAWER"] = extra_drawer($conn, (int)get("view"), $tabs); }
$tab = isset($tabs[get("tab", "requested")]) ? get("tab", "requested") : "requested";
$live = "r.status IN ('pending','approved','checked_in','checked_out')";
$cnt = array(); $cq = mysqli_query($conn, "SELECT x.status, COUNT(*) AS n FROM reservation_extras x JOIN reservations r ON r.id=x.reservation_id GROUP BY x.status"); while ($c = mysqli_fetch_assoc($cq)) { $cnt[$c["status"]] = (int)$c["n"]; }
$booked = (float)mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(SUM(x.total),0) FROM reservation_extras x JOIN reservations r ON r.id=x.reservation_id WHERE x.status<>'cancelled' AND $live"))[0];
$items = array(); foreach ($tabs as $k => $l) { $items[$k] = array($l); }
$sql = "SELECT x.*, r.booking_code, r.status AS res_status, r.check_in, r.check_out, g.full_name, g.phone FROM reservation_extras x JOIN reservations r ON r.id=x.reservation_id JOIN guests g ON g.id=r.guest_id";
$list = $tab == "all" ? mysqli_query($conn, $sql . " ORDER BY x.id DESC LIMIT 300") : db_query($conn, $sql . " WHERE x.status=? ORDER BY x.id DESC LIMIT 300", "s", array($tab));
admin_head("Extras", "");
echo '<div class="stats three">' . stat_card("To schedule", isset($cnt["requested"]) ? $cnt["requested"] : 0, "", "spark", "amber") . stat_card("Scheduled", isset($cnt["scheduled"]) ? $cnt["scheduled"] : 0, "", "cal", "blue") . stat_card("Extras booked (₱)", money($booked), "", "check", "amber") . '</div>';
echo '<div class="bar">' . tabs("/admin/extras.php", $items, $tab) . '</div><div class="card tcard"><div class="scrollx">';
if (!mysqli_num_rows($list)) { echo empty_state("Nothing here", "Extras that guests add to a reservation show up in this list.", "gift"); }
else {
    echo '<table class="t"><thead><tr><th>Extra</th><th>Guest / booking</th><th>Stay</th><th>Qty</th><th>Amount</th><th>Status</th></tr></thead><tbody>';
    while ($x = mysqli_fetch_assoc($list)) {
        echo '<tr' . row_drawer("/admin/extras.php?drawer=" . (int)$x["id"]) . '><td><b>' . e($x["name"]) . '</b><small>Added ' . e(dt_nice($x["created_at"])) . '</small>' . ($x["scheduled_at"] ? '<small>Scheduled ' . e(dt_nice($x["scheduled_at"])) . '</small>' : '') . '</td><td>' . e($x["full_name"]) . '<small><a class="mono" href="/admin/reservations.php?view=' . (int)$x["reservation_id"] . '">' . e($x["booking_code"]) . '</a> ' . res_badge($x["res_status"]) . '</small><small>' . e($x["phone"]) . '</small></td><td class="nowrap">' . e(short_range($x["check_in"], $x["check_out"])) . '</td><td>' . (int)$x["qty"] . '</td><td class="nowrap">' . money($x["total"]) . '</td>'
            . '<td><form method="post" action="/admin/extras.php?tab=' . e($tab) . '">' . csrf_field() . '<input type="hidden" name="op" value="status"><input type="hidden" name="id" value="' . (int)$x["id"] . '"><select class="sel" name="status" data-autosubmit aria-label="Extra status">';
        foreach ($tabs as $k => $l) { if ($k != "all") { echo '<option value="' . $k . '" ' . ($x["status"] == $k ? "selected" : "") . '>' . $l . '</option>'; } }
        echo '</select></form></td></tr>';
    }
    echo '</tbody></table>';
}
echo '</div></div>';
// price list
$ex = array(); $eq = mysqli_query($conn, "SELECT * FROM extras ORDER BY id"); while ($r = mysqli_fetch_assoc($eq)) { $ex[] = $r; }
echo '<div class="card gap"><div class="ch"><div><h3>Extras price list</h3><p class="muted">Rates guests see on the Extras page. Turn an extra off to stop offering it.</p></div><button type="button" class="btn" data-open="exAdd">' . ic("plus", 14) . ' Add extra</button></div><div class="xgrid">';
foreach ($ex as $x) {
    echo '<div class="xcard">' . ($x["image"] ? '<img src="' . e(photo_url($x["image"])) . '" alt="">' : '<span class="ph">' . ic("gift", 24) . '</span>') . '<div class="tx"><small>' . e($x["category"]) . '</small><b>' . e($x["name"]) . '</b>' . money($x["price"]) . ' <span class="muted">' . e($rules[$x["rule"]] ?? "") . '</span>'
        . '<div class="row"><form method="post" action="/admin/extras.php?tab=' . e($tab) . '">' . csrf_field() . '<input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="' . (int)$x["id"] . '"><label class="tg"><input type="checkbox" name="active" value="1" ' . ($x["active"] ? "checked" : "") . ' data-autosubmit><i></i>' . ($x["active"] ? "Offered" : "Hidden") . '</label></form><button type="button" class="btn3 sm" data-open="ex' . (int)$x["id"] . '">' . ic("edit", 13) . ' Edit</button></div></div></div>';
}
echo '</div></div>';
foreach ($ex as $x) {
    echo modal_open("ex" . (int)$x["id"], "Edit extra", $x["name"]) . '<form method="post" class="f" enctype="multipart/form-data" action="/admin/extras.php?tab=' . e($tab) . '">' . csrf_field() . '<input type="hidden" name="op" value="edit"><input type="hidden" name="id" value="' . (int)$x["id"] . '">'
        . '<label>Name<input name="name" value="' . e($x["name"]) . '" maxlength="100" required></label><label>Category<input name="category" value="' . e($x["category"]) . '" maxlength="40"></label><div class="two"><label>Rate (₱)<input type="number" step="0.01" min="0" name="price" value="' . e($x["price"]) . '" required></label><label>Charged<select name="rule">';
    foreach ($rules as $k => $l) { echo '<option value="' . $k . '" ' . ($x["rule"] == $k ? "selected" : "") . '>' . e($l) . '</option>'; }
    echo '</select></label></div><label>Description<textarea name="description" maxlength="500">' . e($x["description"]) . '</textarea></label><div class="xpic">' . ($x["image"] ? '<img src="' . e(photo_url($x["image"])) . '" alt="">' : '<span class="ph">' . ic("image", 22) . '</span>') . '<div><b>Picture</b><small class="muted">JPG, PNG or WEBP · up to 6 MB</small><input type="file" name="photo" accept="image/jpeg,image/png,image/webp">' . ($x["image"] ? '<label class="cb"><input type="checkbox" name="remove_photo" value="1"> Delete this picture</label>' : '') . '</div></div>'
        . '<label class="cb"><input type="checkbox" name="active" value="1" ' . ($x["active"] ? "checked" : "") . '> Offered to guests</label><button class="btn">Save extra</button></form>' . modal_close();
}
$cq = mysqli_query($conn, "SELECT DISTINCT category FROM extras WHERE category<>'' ORDER BY category"); $catopts = ""; while ($c = mysqli_fetch_assoc($cq)) { $catopts .= '<option value="' . e($c["category"]) . '">'; }
echo modal_open("exAdd", "Add extra", "A new service guests can add to their cart from the Extras page.") . '<form method="post" class="f" enctype="multipart/form-data" action="/admin/extras.php?tab=' . e($tab) . '">' . csrf_field() . '<input type="hidden" name="op" value="add">'
    . '<label>Name<input name="name" maxlength="100" required placeholder="e.g. Sunrise Yoga Session"></label><label>Category<input name="category" list="xcats" maxlength="40" required placeholder="Choose one or type a new category"><datalist id="xcats">' . $catopts . '</datalist></label>'
    . '<div class="two"><label>Rate (₱)<input type="number" step="0.01" min="0" name="price" required></label><label>Charged<select name="rule">';
foreach ($rules as $k => $l) { echo '<option value="' . $k . '"' . ($k == "once" ? " selected" : "") . '>' . e($l) . '</option>'; }
echo '</select></label></div><label>Description<textarea name="description" maxlength="500" placeholder="What the guest gets"></textarea></label>'
    . '<label>Picture<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><label class="cb"><input type="checkbox" name="needs_note" value="1"> Ask the guest for a note when adding it (date, time, message...)</label><button class="btn">Add extra</button></form>' . modal_close();
admin_foot();

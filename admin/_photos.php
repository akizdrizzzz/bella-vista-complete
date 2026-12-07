<?php
// Picture manager used by Admin > Rooms (slider photos of each unit) and Admin > Events (event photos).
// Every action is a small POST form: upload several, change one, delete one, move left/right, edit a caption.
function photos_back($default) {
    $r = post("ret"); return (preg_match('~^/admin/[A-Za-z0-9_./?=&-]*$~', $r) && strpos($r, "//") === false) ? $r : $default;
}
// Keeps room_types.image (the cover used by cards, cart and receipts) equal to the first photo of the type's first unit
function photos_sync_cover($conn, $type_id) {
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT p.file FROM site_photos p JOIN rooms u ON u.id=p.ref_id WHERE p.scope='room' AND u.room_type_id=? ORDER BY u.id, p.sort_order, p.id LIMIT 1", "i", array((int)$type_id)));
    if ($r) { db_query($conn, "UPDATE room_types SET image=? WHERE id=?", "si", array($r["file"], (int)$type_id)); }
}
function photos_type_of($conn, $scope, $ref) {
    if ($scope != "room") { return 0; }
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT room_type_id FROM rooms WHERE id=?", "i", array((int)$ref))); return $r ? (int)$r["room_type_id"] : 0;
}
// Handles the POST of any picture form. $scope: "room" or "event". Returns nothing (redirects) when it handled something.
function photos_handle($conn, $scope, $default_back) {
    if ($_SERVER["REQUEST_METHOD"] != "POST" || strpos(post("op"), "photo_") !== 0) { return; }
    $op = post("op"); $back = photos_back($default_back); $ref = $scope == "room" ? (int)post("ref") : 0;
    if ($op == "photo_add") {
        list($saved, $errs) = save_site_photos("photos"); $cap = mb_substr(post("caption"), 0, 80);
        $max = (int)mysqli_fetch_row(db_query($conn, "SELECT COALESCE(MAX(sort_order), -1) FROM site_photos WHERE scope=? AND ref_id=?", "si", array($scope, $ref)))[0];
        foreach ($saved as $i => $f) { db_query($conn, "INSERT INTO site_photos (scope, ref_id, file, caption, sort_order) VALUES (?, ?, ?, ?, ?)", "sissi", array($scope, $ref, $f, $scope == "event" ? $cap : null, $max + 1 + $i)); }
        if ($saved) { flash(count($saved) == 1 ? "Picture uploaded." : count($saved) . " pictures uploaded."); } elseif (!$errs) { flash("Choose at least one picture to upload.", false); }
        if ($errs) { flash(implode(" ", array_unique($errs)), false); }
    } elseif ($op == "photo_replace") {
        $row = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM site_photos WHERE id=? AND scope=?", "is", array((int)post("id"), $scope)));
        if ($row) {
            list($f, $err) = save_site_photo(isset($_FILES["photo"]) ? $_FILES["photo"] : null);
            if ($f != "") { db_query($conn, "UPDATE site_photos SET file=? WHERE id=?", "si", array($f, (int)$row["id"])); forget_site_photo($row["file"]); $ref = (int)$row["ref_id"]; flash("Picture changed."); } else { flash($err != "" ? $err : "Choose a picture first.", false); }
        }
    } elseif ($op == "photo_del") {
        $row = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM site_photos WHERE id=? AND scope=?", "is", array((int)post("id"), $scope)));
        if ($row) { db_query($conn, "DELETE FROM site_photos WHERE id=?", "i", array((int)$row["id"])); forget_site_photo($row["file"]); $ref = (int)$row["ref_id"]; flash("Picture deleted."); }
    } elseif ($op == "photo_move") {
        $row = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM site_photos WHERE id=? AND scope=?", "is", array((int)post("id"), $scope)));
        if ($row) {
            $ids = array(); $q = db_query($conn, "SELECT id FROM site_photos WHERE scope=? AND ref_id=? ORDER BY sort_order, id", "si", array($scope, (int)$row["ref_id"])); while ($x = mysqli_fetch_assoc($q)) { $ids[] = (int)$x["id"]; }
            $i = array_search((int)$row["id"], $ids); $j = $i + (post("dir") == "-1" ? -1 : 1);
            if ($i !== false && $j >= 0 && $j < count($ids)) { $t = $ids[$i]; $ids[$i] = $ids[$j]; $ids[$j] = $t; }
            foreach ($ids as $n => $id) { db_query($conn, "UPDATE site_photos SET sort_order=? WHERE id=?", "ii", array($n, $id)); }
            $ref = (int)$row["ref_id"];
        }
    } elseif ($op == "photo_caption") {
        db_query($conn, "UPDATE site_photos SET caption=? WHERE id=? AND scope='event'", "si", array(mb_substr(post("caption"), 0, 80), (int)post("id"))); flash("Caption saved.");
    }
    if ($scope == "room") { $tid = photos_type_of($conn, "room", $ref); if ($tid) { photos_sync_cover($conn, $tid); } }
    go($back);
}
// The picture grid + upload box for one list (a room unit, or the event photos)
function photos_panel($conn, $scope, $ref, $ret) {
    $rows = array(); $q = db_query($conn, "SELECT * FROM site_photos WHERE scope=? AND ref_id=? ORDER BY sort_order, id", "si", array($scope, (int)$ref)); while ($r = mysqli_fetch_assoc($q)) { $rows[] = $r; }
    $hid = function ($op, $id = 0) use ($ref, $ret) { return csrf_field() . '<input type="hidden" name="op" value="' . $op . '"><input type="hidden" name="ref" value="' . (int)$ref . '"><input type="hidden" name="ret" value="' . e($ret) . '">' . ($id ? '<input type="hidden" name="id" value="' . (int)$id . '">' : ''); };
    $o = '<div class="pgrid">';
    foreach ($rows as $i => $p) {
        $o .= '<div class="ptile"><img src="' . e(photo_url($p["file"])) . '" alt="" loading="lazy"><span class="pn">' . ($i + 1) . '</span><div class="pbar">'
            . '<form method="post">' . $hid("photo_move", $p["id"]) . '<input type="hidden" name="dir" value="-1"><button class="pb" title="Move earlier"' . ($i == 0 ? ' disabled' : '') . '>‹</button></form>'
            . '<form method="post">' . $hid("photo_move", $p["id"]) . '<input type="hidden" name="dir" value="1"><button class="pb" title="Move later"' . ($i == count($rows) - 1 ? ' disabled' : '') . '>›</button></form>'
            . '<form method="post" enctype="multipart/form-data">' . $hid("photo_replace", $p["id"]) . '<label class="pb txt" title="Replace with another picture">Change<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" hidden onchange="this.form.submit()"></label></form>'
            . '<form method="post" onsubmit="return confirm(\'Delete this picture?\')">' . $hid("photo_del", $p["id"]) . '<button class="pb del" title="Delete this picture">' . ic("trash", 13) . '</button></form></div>';
        if ($scope == "event") { $o .= '<form method="post" class="pcap">' . $hid("photo_caption", $p["id"]) . '<input name="caption" maxlength="80" value="' . e($p["caption"]) . '" placeholder="Caption" aria-label="Caption"><button class="pb txt">Save</button></form>'; }
        $o .= '</div>';
    }
    if (!$rows) { $o .= '<p class="muted pempty">No pictures yet' . ($scope == "room" ? ' — guests will see the default pictures until you upload some.' : '.') . '</p>'; }
    $o .= '</div><form method="post" enctype="multipart/form-data" class="pup">' . $hid("photo_add") . '<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required>'
        . ($scope == "event" ? '<input name="caption" maxlength="80" placeholder="Caption (optional)">' : '') . '<button class="btn">' . ic("plus", 14) . ' Upload pictures</button></form><small class="muted">JPG, PNG or WEBP · up to 6 MB each · the first picture is the cover.</small>';
    return $o;
}

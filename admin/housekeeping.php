<?php include "auth.php";
// Housekeeping & maintenance tasks.
//  * Two kinds of task, colour coded everywhere: Cleaning (amber) and Maintenance (red). Each badge also carries a symbol and a word.
//  * The "assign to" list only offers staff with the matching role (Housekeeping for cleaning, Maintenance for maintenance).
//  * No duplicates: a unit can have only ONE open task of each kind (the automatic check-out task counts too).
//  * After a check-out the task links back to the booking, so the security deposit can be settled once the room has been inspected.
$kinds = array("cleaning" => array("◐ Cleaning", "amber"), "maintenance" => array("⚠ Maintenance", "red"));
function hk_open_task($conn, $room, $kind) {
    return mysqli_fetch_assoc(db_query($conn, "SELECT id FROM housekeeping WHERE room_id=? AND kind=? AND status NOT IN ('done','clean') ORDER BY id LIMIT 1", "is", array((int)$room, $kind)));
}
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $op = post("op"); $id = (int)post("id");
    if ($op == "add" && (int)post("room_id") > 0) {
        $kind = isset($kinds[post("kind")]) ? post("kind") : "cleaning"; $room = (int)post("room_id");
        $staff = (int)post("staff_id") > 0 ? (int)post("staff_id") : null;
        $dup = hk_open_task($conn, $room, $kind);
        if ($dup) { flash("That unit already has an open " . $kind . " task. Finish or reassign it instead of adding another.", false); }
        else {
            db_query($conn, "INSERT INTO housekeeping (room_id, staff_id, status, notes, kind) VALUES (?, ?, 'open', ?, ?)", "iiss", array($room, $staff, mb_substr(post("notes"), 0, 255), $kind));
            if ($kind == "maintenance") { db_query($conn, "UPDATE rooms SET status='maintenance' WHERE id=?", "i", array($room)); }
            flash($kind == "maintenance" ? "Maintenance task added. The unit is marked under maintenance." : "Cleaning task added.");
        }
    } elseif ($op == "done" || $op == "reopen") {
        $h = mysqli_fetch_assoc(db_query($conn, "SELECT room_id, kind FROM housekeeping WHERE id=?", "i", array($id)));
        if ($op == "reopen" && $h && hk_open_task($conn, (int)$h["room_id"], $h["kind"])) { flash("That unit already has another open " . $h["kind"] . " task, so this one cannot be reopened.", false); }
        else {
            db_query($conn, "UPDATE housekeeping SET status=? WHERE id=?", "si", array($op == "done" ? "done" : "open", $id));
            if ($op == "done" && $h) {   // last open task finished on a unit that was being cleaned / repaired -> unit is available again
                $left = mysqli_fetch_row(db_query($conn, "SELECT COUNT(*) FROM housekeeping WHERE room_id=? AND status NOT IN ('done','clean')", "i", array((int)$h["room_id"])));
                if ((int)$left[0] == 0) { db_query($conn, "UPDATE rooms SET status='available' WHERE id=? AND status IN ('cleaning','maintenance')", "i", array((int)$h["room_id"])); }
            } elseif ($op == "reopen" && $h && $h["kind"] == "maintenance") { db_query($conn, "UPDATE rooms SET status='maintenance' WHERE id=?", "i", array((int)$h["room_id"])); }
            flash($op == "done" ? "Task marked done." : "Task reopened.");
        }
    } elseif ($op == "assign") {
        db_query($conn, "UPDATE housekeeping SET staff_id=? WHERE id=?", "ii", array((int)post("staff_id") > 0 ? (int)post("staff_id") : null, $id));
    } elseif ($op == "delete") {
        db_query($conn, "DELETE FROM housekeeping WHERE id=?", "i", array($id)); flash("Task deleted.");
    } elseif ($op == "available") {
        db_query($conn, "UPDATE rooms SET status='available' WHERE id=?", "i", array((int)post("room_id"))); flash("Unit set to available.");
    } elseif ($op == "flag") {   // a unit that is marked cleaning / maintenance but has no task yet: create the matching task in one click
        $room = (int)post("room_id"); $r = mysqli_fetch_assoc(db_query($conn, "SELECT status FROM rooms WHERE id=?", "i", array($room)));
        if ($r && in_array($r["status"], array("cleaning", "maintenance"), true)) {
            $kind = $r["status"] == "maintenance" ? "maintenance" : "cleaning";
            if (!hk_open_task($conn, $room, $kind)) { db_query($conn, "INSERT INTO housekeeping (room_id, status, notes, kind) VALUES (?, 'open', ?, ?)", "iss", array($room, $kind == "maintenance" ? "Maintenance needed" : "Cleaning needed", $kind)); flash("Task created."); }
        }
    }
    go("/admin/housekeeping.php?tab=" . urlencode(get("tab", "open")));
}
$tab = get("tab", "open") == "done" ? "done" : "open";
// staff grouped by role: the dropdown for a task only lists the matching role (plus whoever is already assigned)
$staff = array(); $sq = mysqli_query($conn, "SELECT id, full_name, position FROM staff WHERE status='active' OR status IS NULL ORDER BY full_name"); while ($s = mysqli_fetch_assoc($sq)) { $staff[] = $s; }
function hk_staff_options($staff, $kind, $current) {
    $want = task_staff_roles($kind); $h = '<option value="0">Unassigned</option>';
    foreach ($staff as $s) { if (in_array($s["position"], $want, true) || (int)$s["id"] == (int)$current) { $h .= '<option value="' . (int)$s["id"] . '"' . ((int)$s["id"] == (int)$current ? " selected" : "") . '>' . e($s["full_name"]) . (in_array($s["position"], $want, true) ? "" : " (" . e($s["position"] != "" ? $s["position"] : "other role") . ")") . '</option>'; } }
    return $h;
}
$rooms = array(); $rq = mysqli_query($conn, "SELECT id, room_name FROM rooms ORDER BY id"); while ($r = mysqli_fetch_assoc($rq)) { $rooms[] = $r; }
$cnt = array("open" => 0, "done" => 0); $cq = mysqli_query($conn, "SELECT IF(status IN ('done','clean'),'done','open') AS s, COUNT(*) AS n FROM housekeeping GROUP BY s"); while ($c = mysqli_fetch_assoc($cq)) { $cnt[$c["s"]] = (int)$c["n"]; }
$cond = $tab == "done" ? "h.status IN ('done','clean')" : "h.status NOT IN ('done','clean')";
$list = mysqli_query($conn, "SELECT h.*, rm.room_name, r.booking_code, r.booking_type, r.deposit_amount, r.deposit_status FROM housekeeping h JOIN rooms rm ON rm.id=h.room_id LEFT JOIN reservations r ON r.id=h.reservation_id WHERE $cond ORDER BY h.id DESC LIMIT 300");
// units flagged cleaning / maintenance that have NO open task: only those are listed below, so nothing appears twice on this page
$attn = mysqli_query($conn, "SELECT id, room_name, status FROM rooms WHERE status IN ('cleaning','maintenance') AND NOT EXISTS (SELECT 1 FROM housekeeping h WHERE h.room_id=rooms.id AND h.status NOT IN ('done','clean')) ORDER BY id");
admin_head("Housekeeping", "", '<button type="button" class="btn" data-open="hkNew">' . ic("plus", 14) . ' New task</button>');
echo '<div class="bar">' . tabs("/admin/housekeeping.php", array("open" => array("Open", $cnt["open"]), "done" => array("Done", $cnt["done"])), $tab) . '<span class="grow"></span>' . unit_legend() . '</div><div class="card tcard"><div class="scrollx">';
if (!mysqli_num_rows($list)) { echo empty_state("No tasks in this view", $tab == "open" ? "Check-outs add a cleaning task automatically, or add one with New task." : "Finished tasks appear here.", "broom"); }
else {
    echo '<table class="t hk"><thead><tr><th>Unit</th><th>Type</th><th>Notes</th><th>Created</th><th>Assigned staff</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    while ($h = mysqli_fetch_assoc($list)) {
        $isdone = in_array($h["status"], array("done", "clean")); $k = isset($kinds[$h["kind"]]) ? $h["kind"] : "cleaning";
        $dep = "";
        if ($h["booking_code"] && (float)$h["deposit_amount"] > 0 && $h["deposit_status"] == "held") {
            $page = $h["booking_type"] == "event" ? "events" : "reservations";
            $dep = '<small><a href="/admin/' . $page . '.php?view=' . (int)$h["reservation_id"] . '">Inspect the room, then settle the ' . e(money($h["deposit_amount"])) . ' deposit of ' . e($h["booking_code"]) . '</a></small>';
        }
        echo '<tr class="hk-' . e($k) . ($isdone ? ' hk-done' : '') . '"><td><b>' . e($h["room_name"]) . '</b></td><td>' . badge($kinds[$k][0], $kinds[$k][1]) . '</td><td>' . ($h["notes"] ? e($h["notes"]) : "—") . $dep . '</td><td class="nowrap">' . e(dt_nice($h["created_at"] ? $h["created_at"] : $h["updated_at"])) . '</td>'
            . '<td><form method="post" action="/admin/housekeeping.php?tab=' . e($tab) . '">' . csrf_field() . '<input type="hidden" name="op" value="assign"><input type="hidden" name="id" value="' . (int)$h["id"] . '"><select class="sel" name="staff_id" data-autosubmit aria-label="Assign staff">' . hk_staff_options($staff, $k, $h["staff_id"]) . '</select></form></td><td>' . ($isdone ? badge("✓ Done", "green") : badge("Open", "amber")) . '</td><td><form method="post" class="inl" action="/admin/housekeeping.php?tab=' . e($tab) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$h["id"] . '">'
            . ($isdone ? '<button class="btn2 sm" name="op" value="reopen">Reopen</button>' : '<button class="btn sm" name="op" value="done">Mark done</button>') . ' <button class="btn3 sm" name="op" value="delete" onclick="return confirm(\'Delete this task?\')">Delete</button></form></td></tr>';
    }
    echo '</tbody></table>';
}
echo '</div></div><div class="card gap"><div class="ch"><div><h3>Units flagged without a task</h3><p class="muted">Units marked cleaning or under maintenance that have no open task yet. Units that already have a task are in the table above.</p></div></div>';
if (!mysqli_num_rows($attn)) { echo '<p class="muted">Nothing is flagged without a task.</p>'; }
else { echo '<ul class="tl">'; while ($a = mysqli_fetch_assoc($attn)) { echo '<li class="ul-' . e($a["status"]) . '"><span><b>' . e($a["room_name"]) . '</b> ' . unit_badge($a["status"]) . '</span><span class="inl"><form method="post" class="inl">' . csrf_field() . '<input type="hidden" name="op" value="flag"><input type="hidden" name="room_id" value="' . (int)$a["id"] . '"><button class="btn3 sm">Create task</button></form> <form method="post" class="inl">' . csrf_field() . '<input type="hidden" name="op" value="available"><input type="hidden" name="room_id" value="' . (int)$a["id"] . '"><button class="btn2 sm">Mark available</button></form></span></li>'; } echo '</ul>'; }
echo '</div>';
echo modal_open("hkNew", "New task", "A cleaning or maintenance job for a unit. Only one open task per kind is allowed per unit.") . '<form method="post" class="f" action="/admin/housekeeping.php?tab=' . e($tab) . '" id="hkForm">' . csrf_field() . '<input type="hidden" name="op" value="add"><label>Unit<select name="room_id" required>';
foreach ($rooms as $r) { echo '<option value="' . (int)$r["id"] . '">' . e($r["room_name"]) . '</option>'; }
echo '</select></label><label>Type<select name="kind" id="hkKind"><option value="cleaning">◐ Cleaning (housekeeping)</option><option value="maintenance">⚠ Maintenance (repair)</option></select></label><label>Notes<input name="notes" maxlength="255" placeholder="e.g. Deep clean, replace linens, fix the faucet"></label><label>Assign to<select name="staff_id" id="hkStaff"><option value="0">Unassigned</option>';
foreach ($staff as $s) { echo '<option value="' . (int)$s["id"] . '" data-role="' . e($s["position"]) . '">' . e($s["full_name"]) . ' · ' . e($s["position"] != "" ? $s["position"] : "no role") . '</option>'; }
echo '</select><span class="hint">The list follows the type: Housekeeping staff for cleaning, Maintenance staff for repairs.</span></label><button class="btn">Add task</button></form>' . modal_close();
echo '<script>(function(){var k=document.getElementById("hkKind"),s=document.getElementById("hkStaff");if(!k||!s){return;}function f(){var want=k.value==="maintenance"?"Maintenance":"Housekeeping";[].forEach.call(s.options,function(o){if(o.value==="0"){return;}var ok=o.getAttribute("data-role")===want;o.hidden=!ok;o.disabled=!ok;});if(s.selectedOptions.length&&s.selectedOptions[0].disabled){s.value="0";}}k.addEventListener("change",f);f();})();</script>';
admin_foot();

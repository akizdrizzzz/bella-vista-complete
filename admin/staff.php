<?php include "auth.php"; require_super();
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $op = post("op"); $id = (int)post("id");
    if ($op == "delete") {
        db_query($conn, "UPDATE housekeeping SET staff_id=NULL WHERE staff_id=?", "i", array($id)); db_query($conn, "DELETE FROM staff WHERE id=?", "i", array($id)); flash("Staff member removed.");
    } elseif ($op == "save") {
        $pos = post("position"); $oldpos = "";   // the role is a fixed list now (older free-text roles stay as they are until edited)
        if ($id > 0) { $op = mysqli_fetch_assoc(db_query($conn, "SELECT position FROM staff WHERE id=?", "i", array($id))); $oldpos = $op ? (string)$op["position"] : ""; }
        if (!in_array($pos, staff_roles(), true) && !($oldpos != "" && $pos === $oldpos)) { $pos = "Other"; }
        $name = post("full_name"); $email = post("email"); $hired = valid_date(post("hired_on")) ? post("hired_on") : null; $status = post("status") == "inactive" ? "inactive" : "active";
        if ($name == "") { flash("Please enter a name.", false); }
        elseif ($email != "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash("Please enter a valid email.", false); }
        elseif (post("phone") != "" && !valid_phone(post("phone"))) { flash("Please enter a valid phone number.", false); }
        elseif ($id > 0) { db_query($conn, "UPDATE staff SET full_name=?, position=?, phone=?, email=?, status=?, hired_on=? WHERE id=?", "ssssssi", array($name, $pos, post("phone"), $email, $status, $hired, $id)); flash("Staff member saved."); }
        else { db_query($conn, "INSERT INTO staff (full_name, position, phone, email, status, hired_on) VALUES (?, ?, ?, ?, ?, ?)", "ssssss", array($name, $pos, post("phone"), $email, $status, $hired)); flash("Staff member added."); }
    }
    go("/admin/staff.php");
}
$list = mysqli_query($conn, "SELECT * FROM staff ORDER BY id DESC");
$rows = array(); while ($s = mysqli_fetch_assoc($list)) { $rows[] = $s; }
function staff_role_options($cur) {
    $h = ""; $list = staff_roles();
    if ($cur == "") { $h .= '<option value="" disabled selected>Choose a role…</option>'; }
    elseif (!in_array($cur, $list, true)) { $h .= '<option value="' . e($cur) . '" selected>' . e($cur) . ' (older entry)</option>'; }
    foreach ($list as $r) { $h .= '<option value="' . e($r) . '"' . ($cur === $r ? " selected" : "") . '>' . e($r) . '</option>'; }
    return $h;
}
function staff_form($s) {
    $id = $s ? (int)$s["id"] : 0; $v = function ($k) use ($s) { return $s ? e($s[$k]) : ""; };
    return '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="op" value="save"><input type="hidden" name="id" value="' . $id . '"><label>Full name<input name="full_name" value="' . $v("full_name") . '" maxlength="100" required></label>'
        . '<div class="two"><label>Role<select name="position" required>' . staff_role_options($s ? (string)$s["position"] : "") . '</select></label><label>Phone<input name="phone" value="' . $v("phone") . '" maxlength="30"></label></div><label>Email<input type="email" name="email" value="' . $v("email") . '" maxlength="100"></label>'
        . '<div class="two"><label>Status<select name="status"><option value="active" ' . ($s && $s["status"] == "inactive" ? "" : "selected") . '>Active</option><option value="inactive" ' . ($s && $s["status"] == "inactive" ? "selected" : "") . '>Inactive</option></select></label><label>Hired on<input type="date" name="hired_on" value="' . $v("hired_on") . '"></label></div><button class="btn">' . ($id ? "Save staff" : "Add staff") . '</button></form>';
}
admin_head("Staff", "Your team directory.", '<button type="button" class="btn" data-open="stNew">Add staff</button>');
echo '<div class="card tcard"><div class="scrollx">';
if (!$rows) { echo empty_state("No staff yet", "Add your front desk and housekeeping team.", "badge"); }
else {
    echo '<table class="t"><thead><tr><th>Name</th><th>Role</th><th>Phone</th><th>Email</th><th>Status</th><th>Hired on</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $s) { echo '<tr><td><b>' . e($s["full_name"]) . '</b></td><td>' . e($s["position"]) . '</td><td>' . e($s["phone"]) . '</td><td>' . ($s["email"] ? e($s["email"]) : "—") . '</td><td>' . badge($s["status"], $s["status"] == "active" ? "green" : "gray") . '</td><td class="nowrap">' . ($s["hired_on"] ? e(date_nice($s["hired_on"])) : "—") . '</td>'
        . '<td class="nowrap"><button type="button" class="btn3 sm" data-open="st' . (int)$s["id"] . '">Edit</button> <form method="post" class="inl" data-confirm="Remove ' . e($s["full_name"]) . '?">' . csrf_field() . '<input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="' . (int)$s["id"] . '"><button class="btnr sm">Delete</button></form></td></tr>'; }
    echo '</tbody></table>';
}
echo '</div></div>' . modal_open("stNew", "Add staff", "A new member of the Bella Vista team.") . staff_form(null) . modal_close();
foreach ($rows as $s) { echo modal_open("st" . (int)$s["id"], "Edit staff", $s["full_name"]) . staff_form($s) . modal_close(); }
admin_foot();

<?php include "auth.php"; require_super();
// Staff Portal logins (superadmin only): add an admin, switch an account on / off, change a role.
// A staff member's own email / password changes are done in Settings and need the approval e-mail.
$roles = admin_roles();
function active_supers($conn, $except = 0) { $r = mysqli_fetch_row(db_query($conn, "SELECT COUNT(*) FROM admins WHERE role='superadmin' AND active=1 AND id<>?", "i", array((int)$except))); return (int)$r[0]; }
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $a = post("action"); $id = (int)post("id"); $me = (int)$ADMIN_ME["id"];
    $t = $id > 0 ? mysqli_fetch_assoc(db_query($conn, "SELECT * FROM admins WHERE id=?", "i", array($id))) : null;
    if ($a == "add") {
        $u = post("username"); $em = post("email"); $pw = isset($_POST["password"]) ? $_POST["password"] : ""; $role = isset($roles[post("role")]) ? post("role") : "admin";
        $dup = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM admins WHERE username=? OR email=?", "ss", array($u, $em)));
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,50}$/', $u)) { flash("The username needs 3 to 50 letters, numbers, dots or dashes.", false); }
        elseif (!filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($em) > 100) { flash("Please enter a valid email address.", false); }
        elseif (strlen($pw) < 8) { flash("The password must be at least 8 characters.", false); }
        elseif ($dup) { flash("That username or email is already used by another account.", false); }
        else { db_query($conn, "INSERT INTO admins (username, password_hash, email, role, active) VALUES (?, ?, ?, ?, 1)", "ssss", array($u, password_hash($pw, PASSWORD_DEFAULT), $em, $role)); flash("Account " . $u . " added as " . $roles[$role] . "."); }
    } elseif (!$t) { flash("That account no longer exists.", false); }
    elseif ($a == "toggle") {
        if ($id == $me) { flash("You cannot switch off your own account.", false); }
        elseif ($t["role"] == "superadmin" && (int)$t["active"] == 1 && active_supers($conn, $id) == 0) { flash("There must always be one active superadmin.", false); }
        else { db_query($conn, "UPDATE admins SET active=? WHERE id=?", "ii", array((int)$t["active"] == 1 ? 0 : 1, $id)); flash($t["username"] . ((int)$t["active"] == 1 ? " is switched off." : " is switched on.")); }
    } elseif ($a == "role") {
        $role = isset($roles[post("role")]) ? post("role") : "admin";
        if ($id == $me) { flash("You cannot change your own role.", false); }
        elseif ($t["role"] == "superadmin" && $role != "superadmin" && (int)$t["active"] == 1 && active_supers($conn, $id) == 0) { flash("There must always be one active superadmin.", false); }
        else { db_query($conn, "UPDATE admins SET role=? WHERE id=?", "si", array($role, $id)); flash($t["username"] . " is now " . $roles[$role] . "."); }
    }
    go("/admin/admins.php");
}
$list = mysqli_query($conn, "SELECT id, username, email, role, active FROM admins ORDER BY role='superadmin' DESC, id");
admin_head("Admin accounts", "Who can sign in to the Staff Portal. Superadmins manage accounts, staff, settings and reports; admins run the front desk.", '<button type="button" class="btn" data-open="admNew">' . ic("plus", 14) . ' Add admin</button>');
echo '<div class="card tcard"><div class="scrollx"><table class="t"><thead><tr><th>Username</th><th>Sign-in email</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
while ($a = mysqli_fetch_assoc($list)) {
    $self = (int)$a["id"] == (int)$ADMIN_ME["id"];
    echo '<tr><td><b>' . e($a["username"]) . '</b>' . ($self ? ' <span class="bdg gray">You</span>' : '') . '</td><td>' . ($a["email"] ? e($a["email"]) : "—") . '</td><td>'
        . ($self ? badge($roles[$a["role"]] ?? $a["role"], "blue") : '<form method="post" class="inl">' . csrf_field() . '<input type="hidden" name="action" value="role"><input type="hidden" name="id" value="' . (int)$a["id"] . '"><select class="sel" name="role" data-autosubmit aria-label="Role of ' . e($a["username"]) . '">'
            . implode("", array_map(function ($k, $v) use ($a) { return '<option value="' . e($k) . '"' . ($a["role"] == $k ? " selected" : "") . '>' . e($v) . '</option>'; }, array_keys($roles), array_values($roles))) . '</select></form>')
        . '</td><td>' . ((int)$a["active"] == 1 ? badge("Active", "green") : badge("Switched off", "gray")) . '</td><td class="nowrap">'
        . ($self ? '<span class="muted">—</span>' : '<form method="post" class="inl" data-confirm="' . ((int)$a["active"] == 1 ? 'Switch off ' : 'Switch on ') . e($a["username"]) . '?">' . csrf_field() . '<input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="' . (int)$a["id"] . '"><button class="' . ((int)$a["active"] == 1 ? "btnr" : "btn3") . ' sm">' . ((int)$a["active"] == 1 ? "Switch off" : "Switch on") . '</button></form>')
        . '</td></tr>';
}
echo '</tbody></table></div></div>';
echo modal_open("admNew", "Add an admin", "They sign in with this email (or username) and password, then request their own changes in Settings.") . '<form method="post" class="f" data-allreq>' . csrf_field() . '<input type="hidden" name="action" value="add">'
    . '<div class="two"><label>Username<input name="username" maxlength="50" required></label><label>Role<select name="role">' . implode("", array_map(function ($k, $v) { return '<option value="' . e($k) . '">' . e($v) . '</option>'; }, array_keys($roles), array_values($roles))) . '</select></label></div>'
    . '<label>Sign-in email<input type="email" name="email" maxlength="100" required></label><label>Starting password<input type="password" name="password" minlength="8" autocomplete="new-password" required></label><button class="btn">Add account</button></form>' . modal_close();
admin_foot();

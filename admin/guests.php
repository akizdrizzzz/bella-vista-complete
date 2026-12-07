<?php include "auth.php";
if ($_SERVER["REQUEST_METHOD"] == "POST" && post("action") == "edit") {
    $old = post("old_email"); $name = post("full_name"); $email = post("email");
    if ($name == "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash("Enter a name and a valid email.", false); }
    elseif (post("phone") != "" && !valid_phone(post("phone"))) { flash("Please enter a valid phone number.", false); }
    else { db_query($conn, "UPDATE guests SET full_name=?, email=?, phone=?, address=? WHERE email=?", "sssss", array($name, $email, post("phone"), post("address"), $old)); flash("Guest updated."); }
    go("/admin/guests.php");
}
$q = get("q");
// one row per email (the checkout form creates a guest row per booking, so we group them)
$sql = "SELECT g.*, (SELECT COUNT(*) FROM reservations r JOIN guests g3 ON g3.id=r.guest_id WHERE g3.email=g.email) AS bookings,
  (SELECT COALESCE(SUM(r.total_amount),0) FROM reservations r JOIN guests g3 ON g3.id=r.guest_id WHERE g3.email=g.email AND r.status NOT IN ('cancelled','rejected')) AS booked,
  (SELECT MAX(r.created_at) FROM reservations r JOIN guests g3 ON g3.id=r.guest_id WHERE g3.email=g.email) AS last_booking
  FROM guests g WHERE g.id=(SELECT MAX(g2.id) FROM guests g2 WHERE g2.email=g.email)";
if ($q != "") { $like = "%" . $q . "%"; $list = db_query($conn, $sql . " AND (g.full_name LIKE ? OR g.email LIKE ? OR g.phone LIKE ?) ORDER BY g.id DESC", "sss", array($like, $like, $like)); }
else { $list = mysqli_query($conn, $sql . " ORDER BY g.id DESC"); }
admin_head("Guests", "", search_box($q, "Search name, email or phone"));
echo '<div class="card tcard"><div class="scrollx">';
if (!mysqli_num_rows($list)) { echo empty_state("No guests found", "Guests are added automatically when they book.", "users"); }
else {
    echo '<table class="t"><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Bookings</th><th>Total booked</th><th>Last booking</th><th>Actions</th></tr></thead><tbody>'; $modals = "";
    while ($g = mysqli_fetch_assoc($list)) {
        $mid = "g" . (int)$g["id"];
        echo '<tr><td>' . e($g["full_name"]) . '</td><td>' . e($g["email"]) . '</td><td>' . ($g["phone"] ? e($g["phone"]) : "—") . '</td><td>' . (int)$g["bookings"] . '</td><td>' . money($g["booked"]) . '</td><td class="nowrap">' . ($g["last_booking"] ? e(date_nice($g["last_booking"])) : "—") . '</td><td><button type="button" class="btn3 sm" data-open="' . $mid . '">Edit</button></td></tr>';
        $modals .= modal_open($mid, "Edit guest", $g["email"]) . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="edit"><input type="hidden" name="old_email" value="' . e($g["email"]) . '"><label>Full name<input name="full_name" value="' . e($g["full_name"]) . '" required maxlength="100"></label><label>Email<input type="email" name="email" value="' . e($g["email"]) . '" required></label><label>Phone<input name="phone" value="' . e($g["phone"]) . '" maxlength="30"></label><label>Address<input name="address" value="' . e($g["address"]) . '" maxlength="255"></label><button class="btn">Save guest</button></form>' . modal_close();
    }
    echo '</tbody></table>';
}
echo '</div></div>' . (isset($modals) ? $modals : "");
admin_foot();

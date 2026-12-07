<?php
// Include this at the top of every admin page. No login = sent back to login page.
session_start();
if (!isset($_SESSION["admin_id"])) { header("Location: /admin/login.php"); exit; }
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php";
// every form in the portal carries a CSRF token; a POST without it is refused
if ($_SERVER["REQUEST_METHOD"] == "POST" && !csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) {
    http_response_code(403); die("Your session expired. Go back, refresh the page and try again.");
}
require_once __DIR__ . "/_layout.php";
// Who is signed in: the role and the active flag are read on every request, so a demoted or switched-off account loses access at once.
$ADMIN_ME = mysqli_fetch_assoc(db_query($conn, "SELECT id, username, email, role, active FROM admins WHERE id=?", "i", array((int)$_SESSION["admin_id"])));
if (!$ADMIN_ME || (int)$ADMIN_ME["active"] !== 1) { session_destroy(); header("Location: /admin/login.php"); exit; }
$ADMIN_ROLE = $ADMIN_ME["role"] == "superadmin" ? "superadmin" : "admin";
if ($ADMIN_ROLE != "superadmin") {   // safety net: a portal without any active superadmin promotes its oldest active account
    $sa = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM admins WHERE role='superadmin' AND active=1"));
    if ((int)$sa[0] == 0) { $first = mysqli_fetch_row(mysqli_query($conn, "SELECT MIN(id) FROM admins WHERE active=1")); if ($first && (int)$first[0] == (int)$ADMIN_ME["id"]) { db_query($conn, "UPDATE admins SET role='superadmin' WHERE id=?", "i", array((int)$ADMIN_ME["id"])); $ADMIN_ROLE = "superadmin"; } }
}
// Bookings that are fully paid and whose arrival day has come are checked in automatically (looked for at most every 2 minutes)
if ($_SERVER["REQUEST_METHOD"] == "GET") { try { res_auto_checkin_sweep($conn); } catch (\Throwable $ex) { error_log("[Bella Vista sweep] " . $ex->getMessage()); } }

<?php
// Opened from the approval e-mail. Whoever owns the approval inbox can approve or deny a change of sign-in e-mail, password or
// approval e-mail. No staff sign-in is needed: the one-time link (30 minutes) in that inbox is the proof. Nothing changes before "Approve".
session_start(); require_once "../includes/db.php"; require_once "../includes/functions.php"; require_once __DIR__ . "/_authshell.php";
$token = isset($_GET["token"]) ? (string)$_GET["token"] : (isset($_POST["token"]) ? (string)$_POST["token"] : "");
$row = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $row = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM admin_approvals WHERE token_hash=? AND status='pending' AND expires_at > NOW() LIMIT 1", "s", array(hash("sha256", $token))));
}
$back = array("/admin/login.php", "← Back to sign in");
if (!$row) {
    auth_shell("Approval", 'Link <em>expired</em>', "For your security, approval links work once and last 30 minutes.", '<div class="err" role="alert">This approval link is invalid, already used, or expired. Ask the staff member to send the request again from Admin &gt; Settings.</div>', $back);
    exit;
}
$adm = mysqli_fetch_assoc(db_query($conn, "SELECT username, email FROM admins WHERE id=?", "i", array((int)$row["admin_id"])));
$who = $adm ? $adm["username"] : "a staff account";
if ($row["kind"] == "email") { $what = "Change the sign-in email of <b>" . e($who) . "</b>" . ($adm && $adm["email"] ? " from <b>" . e($adm["email"]) . "</b>" : "") . " to <b>" . e($row["payload"]) . "</b>."; }
elseif ($row["kind"] == "password") { $what = "Change the password of <b>" . e($who) . "</b>."; }
else { $what = "Send approval emails to <b>" . e($row["payload"]) . "</b> from now on (requested by <b>" . e($who) . "</b>)."; }

$error = "";
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $d = isset($_POST["decision"]) ? $_POST["decision"] : "";
    if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { $error = "Your session expired. Please open the link in the email again."; }
    elseif ($d == "deny") {
        db_query($conn, "UPDATE admin_approvals SET status='denied', decided_at=NOW() WHERE id=? AND status='pending'", "i", array((int)$row["id"]));
        auth_shell("Request denied", 'Request <em>denied</em>', "Nothing was changed.", '<div class="ok" role="status">The request was denied. The account stays exactly as it was.</div>', $back); exit;
    } elseif ($d == "approve") {
        db_query($conn, "UPDATE admin_approvals SET status='approved', decided_at=NOW() WHERE id=? AND status='pending'", "i", array((int)$row["id"]));
        list($ok, $msg) = approval_apply($conn, $row);
        if (!$ok) { db_query($conn, "UPDATE admin_approvals SET status='cancelled' WHERE id=?", "i", array((int)$row["id"])); $error = $msg; }
        else { auth_shell("Approved", 'Change <em>approved</em>', "The change is now active.", '<div class="ok" role="status">' . e($msg) . ' The staff member can use it the next time they sign in.</div>', $back); exit; }
    }
}
$body = ($error != "" ? '<div class="err" role="alert">' . e($error) . '</div>' : "")
    . '<p style="margin:0 0 1rem;line-height:1.55">' . $what . '</p><p class="hint" style="margin:0 0 1.2rem;color:#6f7a70;font-size:.88rem">Requested ' . e(date("M j, Y, g:i A", strtotime($row["created_at"]))) . '. If you did not expect this, press Deny.</p>'
    . '<form method="post">' . csrf_field() . '<input type="hidden" name="token" value="' . e($token) . '"><button class="go" type="submit" name="decision" value="approve">Approve this change</button>'
    . '<button class="go" type="submit" name="decision" value="deny" style="background:#fff;color:#b3392b;border:1.5px solid #b3392b;box-shadow:none">Deny</button></form>';
auth_shell("Approve a change", 'Approve this <em>change?</em>', "Only approve changes you asked for or expected.", $body, $back);

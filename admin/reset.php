<?php
// Opened from the e-mail link: choose a new staff password (one-time token, 30 minutes).
session_start(); require_once "../includes/db.php"; require_once "../includes/functions.php"; require_once __DIR__ . "/_authshell.php";
if (isset($_SESSION["admin_id"])) { header("Location: /admin/dashboard.php"); exit; }
$token = isset($_GET["token"]) ? (string)$_GET["token"] : (isset($_POST["token"]) ? (string)$_POST["token"] : "");
$row = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $row = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM admin_resets WHERE token_hash=? AND used=0 AND expires_at > NOW() LIMIT 1", "s", array(hash("sha256", $token))));
}
$error = "";
if ($row && $_SERVER["REQUEST_METHOD"] == "POST") {
    $pw = isset($_POST["password"]) ? $_POST["password"] : ""; $pw2 = isset($_POST["password2"]) ? $_POST["password2"] : "";
    if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { $error = "Your session expired. Please try again."; }
    elseif (strlen($pw) < 8) { $error = "Use at least 8 characters."; }
    elseif ($pw !== $pw2) { $error = "The two passwords do not match."; }
    else {
        db_query($conn, "UPDATE admins SET password_hash=? WHERE id=?", "si", array(password_hash($pw, PASSWORD_DEFAULT), (int)$row["admin_id"]));
        db_query($conn, "UPDATE admin_resets SET used=1 WHERE admin_id=?", "i", array((int)$row["admin_id"]));
        unset($_SESSION["login_fails"]); $_SESSION["login_notice"] = "Your password was changed. Please sign in with the new one.";
        header("Location: /admin/login.php"); exit;
    }
}
if (!$row) {
    $body = '<div class="err" role="alert">This reset link is invalid or has expired. Please request a new one.</div><form action="/admin/forgot.php" method="get"><button class="go" type="submit">Request a new link</button></form>';
    auth_shell("Reset password", 'Link <em>expired</em>', "For your security, reset links work once and last 30 minutes.", $body, array("/admin/login.php", "← Back to sign in"));
    exit;
}
$body = ($error != "" ? '<div class="err" role="alert">' . e($error) . '</div>' : "")
    . '<form method="post" autocomplete="off">' . csrf_field() . '<input type="hidden" name="token" value="' . e($token) . '">'
    . '<label>New password<span class="pw"><input name="password" id="pw" type="password" autocomplete="new-password" minlength="8" required autofocus><button type="button" id="pwt" aria-label="Show password">Show</button></span></label>'
    . '<label>Confirm new password<input name="password2" type="password" autocomplete="new-password" minlength="8" required></label>'
    . '<p class="hint">At least 8 characters.</p><button class="go" type="submit">Save new password</button></form>';
auth_shell("Reset password", 'Choose a <em>new password</em>', "Pick a password you have not used before.", $body, array("/admin/login.php", "← Back to sign in"));

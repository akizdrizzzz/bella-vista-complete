<?php
// Staff sign-in — split screen: hotel photo on the left, ivory sign-in panel on the right.
// Authentication = the `admins` table (password_hash). On the very first run, if there is no admin yet, one is created
// from ADMIN_PASSWORD in the .env file (username "admin", e-mail = the hotel e-mail in Settings).
session_start(); require_once "../includes/db.php"; require_once "../includes/functions.php"; require_once __DIR__ . "/_authshell.php";
if (isset($_SESSION["admin_id"])) { header("Location: /admin/dashboard.php"); exit; }
$error = ""; $email = ""; $notice = isset($_SESSION["login_notice"]) ? $_SESSION["login_notice"] : ""; unset($_SESSION["login_notice"]);

$r = mysqli_query($conn, "SELECT COUNT(*) AS n FROM admins"); $row = mysqli_fetch_assoc($r);
if ($row["n"] == 0 && getenv("ADMIN_PASSWORD")) {
    $hash = password_hash(getenv("ADMIN_PASSWORD"), PASSWORD_DEFAULT);
    $mail = "adminbellavista2021@gmail.com";   // staff sign-in email (can be changed in Admin > Settings)
    $stmt = mysqli_prepare($conn, "INSERT INTO admins (username, password_hash, email, role) VALUES ('admin', ?, ?, 'superadmin')");
    mysqli_stmt_bind_param($stmt, "ss", $hash, $mail); mysqli_stmt_execute($stmt);
}
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim(isset($_POST["email"]) ? $_POST["email"] : ""); $pw = isset($_POST["password"]) ? $_POST["password"] : "";
    $fails = isset($_SESSION["login_fails"]) ? array_filter($_SESSION["login_fails"], function ($t) { return $t > time() - 600; }) : array();
    if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { $error = "Your session expired. Please try again."; }
    elseif (count($fails) >= 6) { $error = "Too many attempts. Please wait a few minutes and try again."; }
    elseif ($email == "" || $pw == "") { $error = "Please enter your email and password."; }
    else {
        // the e-mail field also accepts the short username ("admin")
        $stmt = mysqli_prepare($conn, "SELECT * FROM admins WHERE email = ? OR username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "ss", $email, $email); mysqli_stmt_execute($stmt);
        $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($admin && password_verify($pw, $admin["password_hash"])) {
            if (isset($admin["active"]) && (int)$admin["active"] !== 1) { $error = "This staff account is switched off. Please ask the superadmin."; }
            else {
                session_regenerate_id(true); unset($_SESSION["login_fails"]);
                $_SESSION["admin_id"] = $admin["id"]; header("Location: /admin/dashboard.php"); exit;
            }
        } else { $fails[] = time(); $_SESSION["login_fails"] = $fails; $error = "Wrong email or password."; }
    }
}

$body = "";
if ($notice != "") { $body .= '<div class="ok" role="status">' . e($notice) . '</div>'; }
if ($error != "") { $body .= '<div class="err" role="alert">' . e($error) . '</div>'; }
$body .= '<form method="post" autocomplete="on">' . csrf_field()
    . '<label>Email<input name="email" type="text" inputmode="email" autocomplete="username" placeholder="" value="' . e($email) . '" required autofocus></label>'
    . '<label>Password<span class="pw"><input name="password" id="pw" type="password" autocomplete="current-password" placeholder="" required><button type="button" id="pwt" aria-label="Show password">Show</button></span></label>'
    . '<div class="forgot"><a href="/admin/forgot.php">Forgot password?</a></div>'
    . '<button class="go" type="submit">Sign in</button></form>';
auth_shell("Staff sign in", 'Staff <em>sign in</em>', "Sign in to manage reservations, rooms and reports.", $body);

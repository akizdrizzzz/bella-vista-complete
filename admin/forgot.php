<?php
// Staff "Forgot password?": asks for the staff e-mail (or username) and e-mails a one-time link that is valid for 30 minutes.
// The answer is always the same sentence, so nobody can use this page to find out which e-mails belong to staff.
session_start(); require_once "../includes/db.php"; require_once "../includes/functions.php"; require_once __DIR__ . "/_authshell.php"; require_once "../includes/mailer.php";
if (isset($_SESSION["admin_id"])) { header("Location: /admin/dashboard.php"); exit; }
$error = ""; $sent = false; $email = ""; $setup = mail_config_problem();
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim(isset($_POST["email"]) ? $_POST["email"] : "");
    $tries = isset($_SESSION["reset_tries"]) ? array_filter($_SESSION["reset_tries"], function ($t) { return $t > time() - 900; }) : array();
    if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { $error = "Your session expired. Please try again."; }
    elseif (count($tries) >= 4) { $error = "Too many requests. Please wait a few minutes and try again."; }
    elseif ($email == "") { $error = "Please enter your staff email."; }
    elseif ($setup != "") { $error = "Email sending is not set up yet, so a reset link cannot be sent. Ask the owner to finish config/mail.php."; }
    else {
        $tries[] = time(); $_SESSION["reset_tries"] = $tries;
        $stmt = mysqli_prepare($conn, "SELECT id, email, username FROM admins WHERE email = ? OR username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "ss", $email, $email); mysqli_stmt_execute($stmt);
        $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($admin && filter_var($admin["email"], FILTER_VALIDATE_EMAIL)) {
            $token = bin2hex(random_bytes(32)); $hash = hash("sha256", $token);
            db_query($conn, "UPDATE admin_resets SET used=1 WHERE admin_id=? AND used=0", "i", array((int)$admin["id"]));
            db_query($conn, "INSERT INTO admin_resets (admin_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))", "is", array((int)$admin["id"], $hash));
            $link = mail_base_url() . "/admin/reset.php?token=" . $token;
            $html = mail_layout($conn, "Staff password", "Reset your password", mail_first_name($admin["username"]),
                "We received a request to reset the password of your Bella Vista staff account. Use the button below to choose a new one. The link works once and expires in <b>30 minutes</b>.",
                array(), "If you did not ask for this, you can ignore this email; your password stays the same.", array("Choose a new password", $link));
            $m = mail_message("reset", (int)$admin["id"], $admin["email"], $admin["username"], "Reset your Bella Vista staff password", $html, "", "Password reset", "amber");
            list($ok, $why) = mail_deliver($m);
            if (!$ok) { error_log("[Bella Vista reset] " . $why); }
        }
        $sent = true;
    }
}
$body = "";
if ($error != "") { $body .= '<div class="err" role="alert">' . e($error) . '</div>'; }
if ($sent) {
    $body .= '<div class="ok" role="status">If that email belongs to a staff account, a reset link is on its way. It expires in 30 minutes. Check your spam folder too.</div>';
} else {
    $body .= '<form method="post" autocomplete="on">' . csrf_field()
        . '<label>Staff email<input name="email" type="text" inputmode="email" autocomplete="username" placeholder="" value="' . e($email) . '" required autofocus></label>'
        . '<button class="go" type="submit">Send reset link</button></form>';
}
auth_shell("Forgot password", 'Forgot <em>password?</em>', "Enter your staff email and we will send you a link to choose a new password.", $body, array("/admin/login.php", "← Back to sign in"));

<?php include "auth.php";
// Everyone can change THEIR OWN sign-in email / password here, but only after the approval e-mail is approved (see includes/ops.php).
// Hotel profile, payments, policies, QR codes and the security deposit are for the superadmin only.
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!in_array(post("action"), array("account_email", "password", "approval_cancel"), true) && !is_super()) { flash("Only the superadmin can change these settings.", false); go("/admin/settings.php"); }
    if (post("action") == "approval_cancel") {
        db_query($conn, "UPDATE admin_approvals SET status='cancelled', decided_at=NOW() WHERE admin_id=? AND status='pending'", "i", array((int)$ADMIN_ME["id"])); flash("Your pending request was cancelled.");
    } elseif (post("action") == "approval_email") {   // superadmin: where approval e-mails go (the change itself must be approved by the CURRENT approval inbox)
        $ne = trim(post("new_approval_email")); $mp = mysqli_fetch_assoc(db_query($conn, "SELECT password_hash FROM admins WHERE id=?", "i", array((int)$ADMIN_ME["id"])));
        if (!filter_var($ne, FILTER_VALIDATE_EMAIL) || strlen($ne) > 100) { flash("Please enter a valid email address.", false); }
        elseif (!$mp || !password_verify(isset($_POST["current_password"]) ? $_POST["current_password"] : "", $mp["password_hash"])) { flash("The current password is not correct.", false); }
        else { list($ok, $msg) = approval_request($conn, $ADMIN_ME, "approval_email", $ne, "send approval emails to " . $ne . " from now on"); flash($msg, $ok); }
    } elseif (post("action") == "deposit") {
        $sd = round((float)post("security_deposit_stay"), 2); $ed = round((float)post("security_deposit_event"), 2); $dd = (int)post("deposit_refund_days");
        if ($sd < 0 || $sd > 100000 || $ed < 0 || $ed > 500000) { flash("Enter a deposit between 0 and the allowed maximum. Use 0 for no deposit.", false); }
        elseif ($dd < 1 || $dd > 30) { flash("The refund time must be between 1 and 30 days.", false); }
        else { set_setting($conn, "security_deposit_stay", (string)$sd); set_setting($conn, "security_deposit_event", (string)$ed); set_setting($conn, "deposit_refund_days", (string)$dd); flash("Security deposit settings saved. They apply to new bookings; existing bookings keep the deposit they were made with."); }
    } elseif (post("action") == "account_email") {   // the email used to sign in (needs the current password)
        $em = trim(post("login_email")); $me = mysqli_fetch_assoc(db_query($conn, "SELECT password_hash FROM admins WHERE id=?", "i", array((int)$_SESSION["admin_id"])));
        $dup = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM admins WHERE email=? AND id<>?", "si", array($em, (int)$_SESSION["admin_id"])));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($em) > 100) { flash("Please enter a valid email address.", false); }
        elseif ($dup) { flash("That email is already used by another staff account.", false); }
        elseif (!$me || !password_verify(isset($_POST["current_password"]) ? $_POST["current_password"] : "", $me["password_hash"])) { flash("The current password is not correct.", false); }
        else { list($ok, $msg) = approval_request($conn, $ADMIN_ME, "email", $em, "change the sign-in email to " . $em); flash($msg, $ok); }
    } elseif (post("action") == "pay_qr") {   // the real QR image from the GCash / Maya / bank app
        $msgs = array(); $bad = false;
        foreach (array("gcash" => "GCash", "maya" => "Maya", "bank" => "Bank") as $k => $label) {
            $cur = trim((string)setting($conn, $k . "_qr", ""));
            list($nf, $err) = save_site_photo(isset($_FILES[$k . "_qr"]) ? $_FILES[$k . "_qr"] : null);
            if ($nf != "") { forget_site_photo($cur); set_setting($conn, $k . "_qr", $nf); $msgs[] = $label . " QR updated."; }
            elseif ($err != "") { $bad = true; $msgs[] = $label . ": " . $err; }
            elseif (post($k . "_remove") == "1" && $cur != "") { forget_site_photo($cur); set_setting($conn, $k . "_qr", ""); $msgs[] = $label . " QR removed."; }
        }
        flash($msgs ? implode(" ", $msgs) : "Choose a QR picture to upload.", !$bad && $msgs);
    } elseif (post("action") == "password") {
        $p = isset($_POST["new_password"]) ? $_POST["new_password"] : ""; $c = isset($_POST["confirm_password"]) ? $_POST["confirm_password"] : "";
        $mp = mysqli_fetch_assoc(db_query($conn, "SELECT password_hash FROM admins WHERE id=?", "i", array((int)$ADMIN_ME["id"])));
        if (!$mp || !password_verify(isset($_POST["current_password"]) ? $_POST["current_password"] : "", $mp["password_hash"])) { flash("The current password is not correct.", false); }
        elseif (strlen($p) < 8) { flash("The new password must be at least 8 characters.", false); }
        elseif ($p !== $c) { flash("The two passwords do not match.", false); }
        else { list($ok, $msg) = approval_request($conn, $ADMIN_ME, "password", password_hash($p, PASSWORD_DEFAULT), "change the password"); flash($msg, $ok); }
    } else {
        $down = (int)post("downpayment_percent");
        if ($down < 1 || $down > 100) { flash("Downpayment must be between 1 and 100 percent.", false); go("/admin/settings.php"); }
        if (post("hotel_name") == "") { flash("Please enter the hotel name.", false); go("/admin/settings.php"); }
        if (post("email") != "" && !filter_var(post("email"), FILTER_VALIDATE_EMAIL)) { flash("Please enter a valid hotel email.", false); go("/admin/settings.php"); }
        $has = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM hotel_info WHERE id=1"));
        if ((int)$has[0] == 0) { db_query($conn, "INSERT INTO hotel_info (id, hotel_name) VALUES (1, ?)", "s", array(post("hotel_name"))); }
        db_query($conn, "UPDATE hotel_info SET hotel_name=?, tagline=?, phone=?, email=?, address=?, check_in_time=?, check_out_time=? WHERE id=1", "sssssss",
            array(post("hotel_name"), post("tagline"), post("phone"), post("email"), post("address"), post("check_in_time"), post("check_out_time")));
        foreach (array("gcash_name", "gcash_number", "maya_name", "maya_number", "bank_name", "bank_account_name", "bank_account_number") as $k) { set_setting($conn, $k, mb_substr(post($k), 0, 120)); }
        set_setting($conn, "downpayment_percent", (string)$down);
        $pol = isset($_POST["policies"]) ? str_replace("\r\n", "\n", trim($_POST["policies"])) : ""; set_setting($conn, "policies", mb_substr($pol, 0, 6000));
        flash("Settings saved.");
    }
    go("/admin/settings.php");
}
$h = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM hotel_info WHERE id=1")); if (!$h) { $h = array("hotel_name" => "", "tagline" => "", "phone" => "", "email" => "", "address" => "", "check_in_time" => "", "check_out_time" => ""); }
$S = function ($k, $d = "") use ($conn) { return e(setting($conn, $k, $d)); };
$policies = setting($conn, "policies", "");
admin_head("Settings", is_super() ? "Hotel profile, payment instructions, security deposit and account security." : "Your sign-in email and password.", is_super() ? '<button class="btn" form="setForm">Save settings</button>' : '');
$ADM_ONLY = is_super();
if ($ADM_ONLY) {
echo '<form method="post" id="setForm">' . csrf_field() . '<input type="hidden" name="action" value="settings"></form>';
echo '<div class="cols2" style="align-items:start"><div class="card"><div class="ch"><div><h3>Hotel profile</h3></div></div><div class="f">'
    . '<label>Hotel name<input form="setForm" name="hotel_name" value="' . e($h["hotel_name"]) . '" maxlength="100" required></label><label>Tagline<input form="setForm" name="tagline" value="' . e($h["tagline"]) . '" maxlength="160"></label><label>Address<input form="setForm" name="address" value="' . e($h["address"]) . '" maxlength="200"></label>'
    . '<div class="two"><label>Phone<input form="setForm" name="phone" value="' . e($h["phone"]) . '" maxlength="30"></label><label>Email<input form="setForm" type="email" name="email" value="' . e($h["email"]) . '" maxlength="100"></label></div>'
    . '<div class="two"><label>Check-in time<input form="setForm" name="check_in_time" value="' . e($h["check_in_time"]) . '" maxlength="20"></label><label>Check-out time<input form="setForm" name="check_out_time" value="' . e($h["check_out_time"]) . '" maxlength="20"></label></div></div></div>'
    . '<div class="card"><div class="ch"><div><h3>Payments</h3></div></div><div class="f"><label>Downpayment percent<input form="setForm" type="number" min="1" max="100" name="downpayment_percent" value="' . $S("downpayment_percent", "50") . '" required><span class="hint">A downpayment is required to confirm reservations.</span></label>'
    . '<div class="two"><label>GCash account name<input form="setForm" name="gcash_name" value="' . $S("gcash_name") . '"></label><label>GCash account number<input form="setForm" name="gcash_number" value="' . $S("gcash_number") . '"></label></div>'
    . '<div class="two"><label>Maya account name<input form="setForm" name="maya_name" value="' . $S("maya_name") . '"></label><label>Maya account number<input form="setForm" name="maya_number" value="' . $S("maya_number") . '"></label></div>'
    . '<label>Bank name<input form="setForm" name="bank_name" value="' . $S("bank_name") . '"></label><div class="two"><label>Bank account name<input form="setForm" name="bank_account_name" value="' . $S("bank_account_name") . '"></label><label>Bank account number<input form="setForm" name="bank_account_number" value="' . $S("bank_account_number") . '"></label></div></div></div></div>';
echo '<div class="cols2 gap" style="align-items:start"><div class="card"><div class="ch"><div><h3>Policies</h3><p class="muted">Check-in ' . e($h["check_in_time"]) . ' · Check-out ' . e($h["check_out_time"]) . ' · Monday to Sunday</p></div></div>';
foreach (preg_split('/\n\s*\n/', $policies) as $blk) { $ln = explode("\n", trim($blk), 2); if ($ln[0] == "") { continue; } echo '<h4 style="font-size:.95rem;margin:.8rem 0 .15rem">' . e($ln[0]) . '</h4><p class="muted" style="margin:0">' . e(isset($ln[1]) ? $ln[1] : "") . '</p>'; }
echo '<details class="gap"><summary class="btn3 sm" style="display:inline-flex;cursor:pointer">' . ic("edit", 13) . ' Edit policies</summary><div class="f" style="margin-top:.7rem"><label>Policy text<textarea form="setForm" name="policies" rows="12">' . e($policies) . '</textarea><span class="hint">One policy per block: the title on the first line, the text underneath, and a blank line between policies. Press “Save settings” to apply.</span></label></div></details></div>';
echo '<div class="card"><div class="ch"><div><h3>Payment QR codes</h3><p class="muted">Upload the QR picture from your GCash / Maya / bank app (Save QR or My QR). Guests see it at checkout and can scan it to pay. Without one, guests see a QR that shows your account details.</p></div></div><form method="post" enctype="multipart/form-data" class="f">' . csrf_field() . '<input type="hidden" name="action" value="pay_qr">';
foreach (array("gcash" => "GCash", "maya" => "Maya", "bank" => "Bank transfer") as $k => $label) {
    $cur = trim((string)setting($conn, $k . "_qr", ""));
    echo '<div class="xpic">' . ($cur != "" ? '<img src="' . e(photo_url($cur)) . '" alt="">' : '<span class="ph">' . ic("image", 22) . '</span>') . '<div><b>' . $label . ' QR</b><small class="muted">JPG, PNG or WEBP · up to 6 MB</small><input type="file" name="' . $k . '_qr" accept="image/jpeg,image/png,image/webp">' . ($cur != "" ? '<label class="cb"><input type="checkbox" name="' . $k . '_remove" value="1"> Remove this QR</label>' : '') . '</div></div>';
}
echo '<button class="btn">Save QR codes</button></form></div></div>';   // closes the QR card and the "cols2 gap" row opened above
// ---- security deposit (superadmin) ----
echo '<div class="cols2 gap" style="align-items:start"><div class="card"><div class="ch"><div><h3>Security deposit</h3><p class="muted">A refundable deposit paid with the remaining balance before check-in. Housekeeping inspects the room after the guest leaves, so nobody waits at check-out. Use 0 for no deposit.</p></div></div>'
    . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="deposit">'
    . '<div class="two"><label>Room stay deposit (₱)<input type="number" min="0" max="100000" step="0.01" name="security_deposit_stay" value="' . $S("security_deposit_stay", "1000") . '" required></label><label>Event Hall deposit (₱)<input type="number" min="0" max="500000" step="0.01" name="security_deposit_event" value="' . $S("security_deposit_event", "3000") . '" required></label></div>'
    . '<label>Return the deposit within (days after check-out)<input type="number" min="1" max="30" name="deposit_refund_days" value="' . $S("deposit_refund_days", "3") . '" required><span class="hint">Shown to guests and used for the "settle by" date on the reservation.</span></label>'
    . '<button class="btn">Save deposit settings</button></form></div>';
// ---- where approval e-mails go (superadmin) ----
echo '<div class="card"><div class="ch"><div><h3>Approval email</h3><p class="muted">A new sign-in email or password only takes effect after it is approved from this inbox. Current: <b>' . e(mask_email(approval_email($conn))) . '</b></p></div></div>'
    . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="approval_email"><label>New approval email<input type="email" name="new_approval_email" maxlength="100" required autocomplete="off"></label><label>Your current password (to confirm)<input type="password" name="current_password" autocomplete="current-password" required></label>'
    . '<p class="hint" style="margin:0">Changing it also needs approval from the current approval inbox.</p><button class="btn">Request change</button></form></div></div>';
}   // end of the superadmin-only part
// ---- your own account: changes wait for the approval e-mail ----
$ae = mysqli_fetch_assoc(db_query($conn, "SELECT email FROM admins WHERE id=?", "i", array((int)$ADMIN_ME["id"]))); $adm_email = $ae ? (string)$ae["email"] : "";
$pend = db_query($conn, "SELECT kind, expires_at FROM admin_approvals WHERE admin_id=? AND status='pending' AND expires_at > NOW() ORDER BY id DESC", "i", array((int)$ADMIN_ME["id"]));
$pend_html = ""; $kinds = array("email" => "New sign-in email", "password" => "New password", "approval_email" => "New approval email");
while ($pend && ($pr = mysqli_fetch_assoc($pend))) { $pend_html .= '<li><span><b>' . e(isset($kinds[$pr["kind"]]) ? $kinds[$pr["kind"]] : $pr["kind"]) . '</b> is waiting for approval</span><span class="muted">until ' . e(date("g:i A", strtotime($pr["expires_at"]))) . '</span></li>'; }
echo '<div class="cols2 gap" style="align-items:start"><div class="card"><div class="ch"><div><h3>Admin account</h3><p class="muted">Signed in as <b>' . e($ADMIN_ME["username"]) . '</b> · ' . ($ADM_ONLY ? "Superadmin" : "Admin") . '. Changing your sign-in email or password needs approval by email (' . e(mask_email(approval_email($conn))) . ') before it takes effect.</p></div></div>'
    . ($pend_html != "" ? '<ul class="tl" style="margin:0 0 1rem">' . $pend_html . '</ul><form method="post" class="inl">' . csrf_field() . '<input type="hidden" name="action" value="approval_cancel"><button class="btn3 sm">Cancel pending request</button></form><hr style="border:0;border-top:1px solid var(--line,#e6e2d6);margin:1.2rem 0">' : '')
    . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="account_email"><label>Sign-in email<input type="email" name="login_email" maxlength="100" required value="' . e($adm_email) . '" autocomplete="username"></label><label>Current password (to confirm)<input type="password" name="current_password" autocomplete="current-password" required></label><button class="btn">Request email change</button></form>'
    . '<hr style="border:0;border-top:1px solid var(--line,#e6e2d6);margin:1.2rem 0">'
    . '<form method="post" class="f">' . csrf_field() . '<input type="hidden" name="action" value="password"><label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label><label>New password<input type="password" name="new_password" minlength="8" autocomplete="new-password" required></label><label>Confirm new password<input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></label><button class="btn">Request password change</button></form></div></div>';
admin_foot();

<?php
// Real Gmail sending for the Staff Portal.
//   * config/mail.php           -> your Gmail address + 16-character App Password (spaces are stripped automatically)
//   * mail_compose()            -> builds the complete email (recipient, subject, status badge, HTML + plain text) WITHOUT sending
//   * mail_deliver()            -> sends it through Gmail SMTP (smtp.gmail.com:587, STARTTLS)
// PHPMailer is used when it is installed (Composer, Docker image, or libraries/PHPMailer/src). If it is missing, a small
// built-in SMTP client does the same job, so nothing breaks and no Composer is required.
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

require_once __DIR__ . "/functions.php";

// ---------------------------------------------------------------- settings
function mail_settings() {
    $GMAIL_USERNAME = ""; $GMAIL_APP_PASSWORD = ""; $MAIL_FROM_NAME = "Bella Vista Hotel & Events Place"; $MAIL_HOST = "smtp.gmail.com"; $MAIL_PORT = 587; $MAIL_BCC_ME = false;
    $f = __DIR__ . "/../config/mail.php"; if (is_file($f)) { include $f; }
    return array("user" => trim($GMAIL_USERNAME), "pass" => preg_replace("/\s+/", "", (string)$GMAIL_APP_PASSWORD), "name" => $MAIL_FROM_NAME, "host" => $MAIL_HOST, "port" => (int)$MAIL_PORT, "bcc" => (bool)$MAIL_BCC_ME);
}
// "" when everything is filled in, otherwise a sentence that says exactly what to fix
function mail_config_problem() {
    $s = mail_settings();
    if (!filter_var($s["user"], FILTER_VALIDATE_EMAIL) || $s["user"] == "your-email@gmail.com") { return "Gmail is not set up yet: enter your Gmail address in config/mail.php ($" . "GMAIL_USERNAME)."; }
    if ($s["pass"] == "" || stripos($s["pass"], "xxxx") === 0) { return "Gmail is not set up yet: enter your 16-character App Password in config/mail.php ($" . "GMAIL_APP_PASSWORD)."; }
    if (strlen($s["pass"]) != 16) { return "The App Password in config/mail.php has " . strlen($s["pass"]) . " characters after removing spaces, but Google App Passwords have exactly 16. Create a new one at myaccount.google.com/apppasswords."; }
    return "";
}
function mail_configured() { return mail_config_problem() == ""; }

// PHPMailer from Composer, from the Docker image (/opt/mailer), or loose files in libraries/PHPMailer/src
function mail_load_phpmailer() {
    if (class_exists("PHPMailer\\PHPMailer\\PHPMailer", false)) { return true; }
    foreach (array(__DIR__ . "/../vendor/autoload.php", "/opt/mailer/vendor/autoload.php") as $f) {
        if (is_file($f)) { @require_once $f; if (class_exists("PHPMailer\\PHPMailer\\PHPMailer")) { return true; } }
    }
    $src = __DIR__ . "/../libraries/PHPMailer/src/";
    if (is_file($src . "PHPMailer.php")) { require_once $src . "Exception.php"; require_once $src . "PHPMailer.php"; require_once $src . "SMTP.php"; return true; }
    return false;
}
function mail_engine() { return mail_load_phpmailer() ? "PHPMailer" : "built-in SMTP client"; }

// ---------------------------------------------------------------- sending
function mail_hint($err) {
    if (preg_match('/\b535\b|authenticat|Username and Password not accepted|BadCredentials/i', $err)) { return "Gmail rejected the login. Check the address in config/mail.php and use a 16-character App Password (not your normal password; 2-Step Verification must be on)."; }
    if (preg_match('/\b534\b|application-specific|App Password/i', $err)) { return "Google requires an App Password for this account: myaccount.google.com/apppasswords."; }
    if (preg_match('/connect|timed? ?out|refused|unreachable|resolve/i', $err)) { return "The server cannot reach smtp.gmail.com on port 587. Check the internet connection and that outgoing port 587 is not blocked."; }
    if (preg_match('/\b550\b|\b553\b|\b554\b|Invalid address|mailbox/i', $err)) { return "The guest's email address was refused. Check that it is spelled correctly."; }
    if (preg_match('/\b421\b|\b450\b|\b451\b|\b452\b|limit|quota|rate/i', $err)) { return "Gmail is limiting sending right now (daily limit is about 500 emails). Try again later."; }
    return "";
}
function mime_header_text($s) { $s = str_replace(array("\r", "\n"), " ", (string)$s); return preg_match('/[^\x20-\x7E]/', $s) ? "=?UTF-8?B?" . base64_encode($s) . "?=" : $s; }
function mime_header_name($s) { $s = str_replace(array("\r", "\n"), " ", (string)$s); return preg_match('/[^\x20-\x7E]/', $s) ? "=?UTF-8?B?" . base64_encode($s) . "?=" : '"' . addcslashes($s, '"\\') . '"'; }

// Fallback sender used when PHPMailer is not installed. Same server, port, STARTTLS and AUTH LOGIN as PHPMailer would use.
function smtp_native_send($s, $to, $to_name, $subject, $html, $text, $reply, $bcc, $attach = array()) {
    $fp = @stream_socket_client("tcp://" . $s["host"] . ":" . $s["port"], $errno, $errstr, 15);
    if (!$fp) { return array(false, "Could not connect to " . $s["host"] . ":" . $s["port"] . " (" . ($errstr != "" ? $errstr : "error " . $errno) . ")."); }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp) { $r = ""; while (($l = fgets($fp, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] == " ") { break; } } return $r; };
    $send = function ($c, $okcodes) use ($fp, $read) {
        if ($c !== null) { fwrite($fp, $c . "\r\n"); }
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $okcodes)) { throw new Exception(trim($r) != "" ? trim($r) : "No response from the SMTP server (timed out)."); }
        return $r;
    };
    try {
        $me = gethostname() ?: "localhost";
        $send(null, array(220)); $send("EHLO " . $me, array(250)); $send("STARTTLS", array(220));
        $crypto = defined("STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT") ? (STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) : STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (!@stream_socket_enable_crypto($fp, true, $crypto)) { throw new Exception("The secure (TLS) connection to " . $s["host"] . " could not be started."); }
        $send("EHLO " . $me, array(250));
        $send("AUTH LOGIN", array(334)); $send(base64_encode($s["user"]), array(334)); $send(base64_encode($s["pass"]), array(235));
        $send("MAIL FROM:<" . $s["user"] . ">", array(250)); $send("RCPT TO:<" . $to . ">", array(250, 251));
        if ($bcc) { $send("RCPT TO:<" . $s["user"] . ">", array(250, 251)); }
        $send("DATA", array(354));
        $b = "=_bv_" . bin2hex(random_bytes(8));
        $h = array("Date: " . date("r"), "From: " . mime_header_name($s["name"]) . " <" . $s["user"] . ">", "To: " . mime_header_name($to_name) . " <" . $to . ">");
        if ($reply != "") { $h[] = "Reply-To: " . $reply; }
        $h[] = "Subject: " . mime_header_text($subject); $h[] = "Message-ID: <" . bin2hex(random_bytes(12)) . "@" . $me . ">"; $h[] = "MIME-Version: 1.0";
        $b2 = "=_bvm_" . bin2hex(random_bytes(8));   // outer boundary, only used when a file is attached
        $h[] = "Content-Type: " . ($attach ? "multipart/mixed; boundary=\"" . $b2 . "\"" : "multipart/alternative; boundary=\"" . $b . "\"");
        $part = function ($type, $body) use ($b) { return "--" . $b . "\r\nContent-Type: " . $type . "; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n"); };
        $alt = $part("text/plain", $text) . $part("text/html", $html) . "--" . $b . "--\r\n";
        if ($attach) {   // text + html as one block, then every attached file
            $body = "--" . $b2 . "\r\nContent-Type: multipart/alternative; boundary=\"" . $b . "\"\r\n\r\n" . $alt;
            foreach ($attach as $f) { $fn = str_replace(array("\r", "\n", '"'), "", $f["name"]); $body .= "--" . $b2 . "\r\nContent-Type: " . $f["mime"] . "; name=\"" . $fn . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $fn . "\"\r\n\r\n" . chunk_split(base64_encode((string)@file_get_contents($f["path"])), 76, "\r\n"); }
            $alt = $body . "--" . $b2 . "--\r\n";
        }
        $data = implode("\r\n", $h) . "\r\n\r\n" . $alt;
        fwrite($fp, str_replace("\r\n.", "\r\n..", $data) . ".\r\n");
        $send(null, array(250));
        @fwrite($fp, "QUIT\r\n"); fclose($fp);
        return array(true, "");
    } catch (Exception $ex) { @fclose($fp); return array(false, $ex->getMessage()); }
}

// Sends one composed message (see mail_compose). Never throws. Returns array(bool ok, string message, array message)
function mail_deliver($m) {
    if (!is_array($m) || empty($m["to"])) { return array(false, "There is no email to send.", null); }
    if (!filter_var($m["to"], FILTER_VALIDATE_EMAIL)) { return array(false, "The guest has no valid email address on file (" . $m["to"] . ").", $m); }
    $problem = mail_config_problem(); if ($problem != "") { return array(false, $problem, $m); }
    $s = mail_settings(); $reply = setting($GLOBALS["conn"], "hotel_email", ""); $reply = filter_var($reply, FILTER_VALIDATE_EMAIL) ? $reply : "";
    $subject = str_replace(array("\r", "\n"), " ", $m["subject"]);
    if (mail_load_phpmailer()) {
        $dbg = array();
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP(); $mail->Host = $s["host"]; $mail->Port = $s["port"]; $mail->SMTPAuth = true; $mail->Username = $s["user"]; $mail->Password = $s["pass"];
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; $mail->Timeout = 15; $mail->CharSet = "UTF-8";
            $mail->SMTPDebug = 2; $mail->Debugoutput = function ($str, $level) use (&$dbg) { $dbg[] = trim($str); };
            $mail->setFrom($s["user"], $s["name"]); if ($reply != "") { $mail->addReplyTo($reply, $s["name"]); }
            $mail->addAddress($m["to"], $m["to_name"]); if ($s["bcc"]) { $mail->addBCC($s["user"]); }
            $mail->isHTML(true); $mail->Subject = $subject; $mail->Body = $m["html"]; $mail->AltBody = $m["text"];
            if (!empty($m["attach"])) { foreach ($m["attach"] as $f) { if (is_file($f["path"])) { $mail->addAttachment($f["path"], $f["name"]); } } }
            $mail->send();
            return array(true, "Email sent to " . $m["to"] . ".", $m);
        } catch (MailException $ex) {
            $err = isset($mail) && $mail->ErrorInfo != "" ? $mail->ErrorInfo : $ex->getMessage();
            $server = ""; foreach (array_reverse($dbg) as $line) { if (preg_match('/SERVER -> CLIENT:\s*([45]\d\d[ -].*)$/', $line, $mm)) { $server = $mm[1]; break; } }
            if ($server != "" && stripos($err, $server) === false) { $err .= " — Server said: " . $server; }
        } catch (\Throwable $ex) { $err = $ex->getMessage(); }
    } else {
        list($ok, $err) = smtp_native_send($s, $m["to"], $m["to_name"], $subject, $m["html"], $m["text"], $reply, $s["bcc"], !empty($m["attach"]) ? array_values(array_filter($m["attach"], function ($f) { return is_file($f["path"]); })) : array());
        if ($ok) { return array(true, "Email sent to " . $m["to"] . ".", $m); }
        $err = "SMTP error: " . $err;
    }
    error_log("[Bella Vista mail] " . $err);
    $hint = mail_hint($err);
    return array(false, $err . ($hint != "" ? "  ->  " . $hint : ""), $m);
}

// ---------------------------------------------------------------- template
// Optional personal note from the admin, shown in a highlighted box inside the email
function mail_note($set = null) { static $n = ""; if ($set !== null) { $n = trim((string)$set); } return $n; }
function mail_base_url() { return (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] != "off" ? "https" : "http") . "://" . (isset($_SERVER["HTTP_HOST"]) ? $_SERVER["HTTP_HOST"] : "localhost"); }
// $rows = array("Label" => "plain text value"). A key that starts with "§" is a section heading. Everything is escaped here.
function mail_layout($conn, $label, $headline, $greeting_name, $intro, $rows = array(), $outro = "", $button = null) {
    $hotel = "Bella Vista Hotel & Events Place"; $tel = setting($conn, "hotel_phone", ""); $mail = setting($conn, "hotel_email", "");
    $h = '<div style="background:#F9F6F0;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;color:#1c2a22"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #E5DEC9">';
    $h .= '<tr><td style="background:#14281D;padding:22px 28px"><div style="font-family:Georgia,serif;font-size:22px;color:#ffffff">Bella Vista</div><div style="font-size:10px;letter-spacing:3px;color:#D4A359;font-weight:bold">HOTEL &amp; EVENTS PLACE</div></td></tr>';
    $h .= '<tr><td style="padding:28px"><span style="display:inline-block;background:#D4A359;color:#14281D;font-size:11px;font-weight:bold;letter-spacing:2px;padding:5px 12px;border-radius:99px">' . e(strtoupper($label)) . '</span>';
    $h .= '<h1 style="font-family:Georgia,serif;font-size:26px;line-height:1.25;color:#14281D;margin:14px 0 10px">' . e($headline) . '</h1>';
    $h .= '<p style="font-size:15px;line-height:1.6;margin:0 0 14px">Hello ' . e($greeting_name) . ',</p><p style="font-size:15px;line-height:1.6;margin:0 0 18px">' . $intro . '</p>';
    if (mail_note() != "") { $h .= '<div style="background:#F9F6F0;border-left:4px solid #D4A359;border-radius:8px;padding:12px 14px;margin:0 0 18px;font-size:14px;line-height:1.6"><b style="font-size:11px;letter-spacing:1px;color:#6f7a70">MESSAGE FROM THE FRONT DESK</b><br>' . nl2br(e(mail_note())) . '</div>'; }
    if ($rows) {
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 18px">';
        foreach ($rows as $k => $v) {
            if (strpos($k, "§") === 0) { $h .= '<tr><td colspan="2" style="padding:16px 0 6px;font-size:11px;letter-spacing:2px;font-weight:bold;color:#C69244;border-bottom:2px solid #D4A359">' . e(strtoupper(substr($k, strlen("§")))) . '</td></tr>'; continue; }
            $h .= '<tr><td style="padding:9px 0;border-bottom:1px solid #E5DEC9;font-size:13px;color:#6f7a70;width:38%;vertical-align:top">' . e($k) . '</td><td style="padding:9px 0;border-bottom:1px solid #E5DEC9;font-size:14px;color:#14281D;font-weight:bold;vertical-align:top">' . nl2br(e($v)) . '</td></tr>';
        }
        $h .= '</table>';
    }
    if ($outro != "") { $h .= '<p style="font-size:14px;line-height:1.6;margin:0 0 18px">' . $outro . '</p>'; }
    if ($button) { $h .= '<p style="margin:0 0 6px"><a href="' . e($button[1]) . '" style="display:inline-block;background:#14281D;color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;padding:12px 22px;border-radius:99px">' . e($button[0]) . '</a></p>'; }
    $h .= '<p style="font-size:14px;line-height:1.6;margin:22px 0 0">Warm regards,<br><b>' . e($hotel) . '</b> — Front Desk</p></td></tr>';
    $h .= '<tr><td style="background:#F2ECE1;padding:16px 28px;font-size:12px;color:#6f7a70;line-height:1.6">Check-in 2:00 PM · Check-out 12:00 NN' . ($tel != "" ? ' · ' . e($tel) : '') . ($mail != "" ? ' · ' . e($mail) : '') . '<br>You are receiving this because of a booking or request made with Bella Vista Hotel &amp; Events Place.</td></tr></table></div>';
    return $h;
}
function mail_first_name($name) { $f = trim(explode(" ", trim($name))[0]); return $f != "" ? $f : "there"; }
function mail_money($n) { return "₱" . number_format((float)$n, 2); }
function mail_html_to_text($html) {
    $t = preg_replace('/<\/td>\s*<td[^>]*>/i', ": ", $html); $t = preg_replace('/<br\s*\/?>|<\/(p|tr|h\d|div)>/i', "\n", $t);
    return trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($t), ENT_QUOTES, "UTF-8")));
}
// Packs a finished email. $label/$tone drive the status badge shown to the admin in the preview.
function mail_message($type, $id, $to, $to_name, $subject, $html, $text, $label, $tone) {
    if (mail_note() != "") { $text = rtrim($text) . "\n\nMessage from the front desk:\n" . mail_note(); if (strpos($html, "MESSAGE FROM THE FRONT DESK") === false) { $html .= '<p style="font-family:Arial;font-size:14px"><b>Message from the front desk:</b> ' . nl2br(e(mail_note())) . '</p>'; } }
    return array("ok" => true, "type" => $type, "id" => (int)$id, "to" => $to, "to_name" => $to_name, "subject" => $subject, "html" => $html, "text" => $text != "" ? $text : mail_html_to_text($html), "status" => $label, "tone" => $tone);
}
function mail_fail($why) { return array("ok" => false, "error" => $why); }

// ---------------------------------------------------------------- reservations (one wording per status)
function mail_reservation_copy($status, $event) {
    $what = $event ? "event reservation" : "reservation";
    $c = array(
        "pending" => array("Pending", "We received your " . $what, "Thank you for booking with us! Your " . $what . " is in. Our front desk is verifying your payment and will confirm it shortly.", "amber"),
        "approved" => array("Confirmed", "Your " . $what . " is confirmed", "Great news — your payment is verified and your " . $what . " is <b>confirmed</b>. Please keep this email as your booking details." . ($event ? "" : " Check-in starts at 2:00 PM."), "green"),
        "rejected" => array("Rejected", "We could not confirm your " . $what, "Unfortunately we were not able to verify your payment, so this " . $what . " was <b>not confirmed</b>. Please reply to this email or call the front desk and we will gladly help you.", "red"),
        "cancelled" => array("Cancelled", "Your " . $what . " has been cancelled", "This is to let you know that your " . $what . " has been <b>cancelled</b>. If this was not expected, or you would like to rebook, just reply to this email or call the front desk.", "red"),
        "checked_in" => array("Checked in", $event ? "Your event is under way" : "Welcome to Bella Vista", $event ? "We have you checked in for your event. Enjoy the day — our team is here if you need anything." : "You are now <b>checked in</b>. We hope you enjoy your stay. Check-out is at 12:00 NN; dial the front desk for anything you need.", "blue"),
        "checked_out" => array("Completed", "Thank you for staying with us", "Your " . ($event ? "event" : "stay") . " is now <b>completed</b>. It was a pleasure hosting you, and we hope to welcome you back to Bella Vista soon.", "gray"));
    return isset($c[$status]) ? $c[$status] : array(ucfirst(str_replace("_", " ", $status)), "Update on your " . $what, "Your " . $what . " status is now <b>" . e(str_replace("_", " ", $status)) . "</b>.", "gray");
}
function compose_reservation($conn, $id) {
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT r.*, g.full_name, g.email, rm.room_name FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id WHERE r.id=?", "i", array($id)));
    if (!$r) { return mail_fail("Reservation not found."); }
    $event = $r["booking_type"] == "event"; $cp = mail_reservation_copy($r["status"], $event); $code = $r["booking_code"];
    $rows = array("§Booking" => "", "Booking reference" => $code, "Status" => $cp[0], "Reservation" => $event ? "Event reservation" : "Room stay");
    $txt = "BOOKING REFERENCE: " . $code . "\nStatus: " . $cp[0] . "\nReservation: " . ($event ? "Event reservation" : "Room stay") . "\n\n" . ($event ? "BOOKED VENUE" : "BOOKED ROOMS") . "\n";
    $lines = db_query($conn, "SELECT x.*, rm.room_name, rt.name AS type_name FROM reservation_rooms x JOIN rooms rm ON rm.id=x.room_id JOIN room_types rt ON rt.id=rm.room_type_id WHERE x.reservation_id=? ORDER BY x.id", "i", array($id)); $n = 0; $rows["§" . ($event ? "Booked venue" : "Booked rooms")] = "";
    $add_room = function ($name, $in, $out, $g, $amt) use (&$rows, &$txt, &$n) {
        $n++; $nights = max(1, (int)round((strtotime($out) - strtotime($in)) / 86400));
        $detail = date_nice($in) . " (2:00 PM) → " . date_nice($out) . " (12:00 NN)\n" . $nights . " night" . ($nights > 1 ? "s" : "") . " · " . (int)$g . " guest" . ($g > 1 ? "s" : "") . ($amt !== null ? " · " . mail_money($amt) : "");
        $rows[$name . ($n > 1 ? " " : "") . str_repeat("\u{200B}", $n)] = $detail; $txt .= "- " . $name . "\n  " . str_replace("\n", "\n  ", $detail) . "\n";
    };
    while ($lines && ($l = mysqli_fetch_assoc($lines))) { $add_room($l["type_name"] . ($l["type_name"] != $l["room_name"] ? " · " . $l["room_name"] : ""), $l["check_in"], $l["check_out"], $l["guests_count"], $l["line_total"]); }
    if (!$n) { $add_room($r["room_name"], $r["check_in"], $r["check_out"], $r["guests_count"], null); }
    $xs = db_query($conn, "SELECT name, qty, unit_price, total FROM reservation_extras WHERE reservation_id=? ORDER BY id", "i", array($id)); $first = true;
    while ($xs && ($x = mysqli_fetch_assoc($xs))) {
        if ($first) { $rows["§Extras"] = ""; $txt .= "\nEXTRAS\n"; $first = false; }
        $line = (int)$x["qty"] . " × " . mail_money($x["unit_price"]) . "  =  " . mail_money($x["total"]); $rows[$x["name"] . str_repeat("\u{200B}", 5)] = $line; $txt .= "- " . $x["name"] . ": " . $line . "\n";
    }
    $pays = db_query($conn, "SELECT * FROM payments WHERE reservation_id=? ORDER BY id", "i", array($id)); $paid = 0; $p1 = null;
    while ($pays && ($p = mysqli_fetch_assoc($pays))) { if (!$p1) { $p1 = $p; } $paid += (float)$p["amount"]; }
    $total = (float)$r["total_amount"]; $plan = (int)$r["payment_plan"] == 100 ? 100 : 50; $due = round($total * $plan / 100, 2); $bal = max(0, $total - $paid);
    $pay = array("Grand total" => mail_money($total), "Payment plan" => $plan == 100 ? "Full payment" : "50% downpayment", "Amount due at booking" => mail_money($due), "Payments received" => mail_money($paid), "Remaining balance" => mail_money($bal) . ($bal > 0 ? ($event ? " (due on the event day)" : " (due at check-in)") : ""));
    if ($p1) { $pay["Payment method"] = $p1["method"]; if ($p1["reference_no"] != "") { $pay["Your payment reference"] = $p1["reference_no"]; } }
    $rows["§Payment summary"] = ""; $txt .= "\nPAYMENT SUMMARY\n"; foreach ($pay as $k => $v) { $rows[$k] = $v; $txt .= $k . ": " . $v . "\n"; }
    $find = mail_base_url() . "/find-booking.php";
    $intro_text = trim(html_entity_decode(strip_tags($cp[2]), ENT_QUOTES, "UTF-8"));
    $text = "Dear " . $r["full_name"] . ",\n\n" . $intro_text . "\n\n" . $txt . "\nPlease keep booking reference " . $code . " for your records.\nCheck your reservation here: " . $find . "\nEnter the booking reference above and the email address used for this reservation.\n\nThank you for choosing Bella Vista Hotel & Events Place.\n";
    $html = mail_layout($conn, $cp[0], $cp[1], mail_first_name($r["full_name"]), $cp[2], $rows, "Please keep booking reference <b>" . e($code) . "</b> for your records.", in_array($r["status"], array("cancelled", "rejected")) ? null : array("View my booking", $find));
    $html = preg_replace('/\x{200B}+/u', "", $html);
    return mail_message("res", $id, $r["email"], $r["full_name"], "Bella Vista · " . $cp[1] . " (" . $code . ")", $html, $text, $cp[0], $cp[3]);
}
// ---------- transport / extras / event inquiry / chat ----------
function compose_transport($conn, $id) {
    $t = mysqli_fetch_assoc(db_query($conn, "SELECT t.*, r.booking_code, g.full_name, g.email FROM reservation_transport t JOIN reservations r ON r.id=t.reservation_id JOIN guests g ON g.id=r.guest_id WHERE t.id=?", "i", array($id)));
    if (!$t) { return mail_fail("Transfer request not found."); }
    $kind = $t["kind"] == "arrival" ? "Arrival pickup" : "Departure drop-off";
    $cp = array("pending" => array("Requested", "We received your " . strtolower($kind) . " request", "Our front desk will confirm your transfer shortly. The fixed fee is already part of your reservation total."),
        "arranged" => array("Arranged", "Your " . strtolower($kind) . " is arranged", "Your transfer is <b>confirmed</b>. The fixed fee is already part of your reservation total."),
        "declined" => array("Declined", "We could not arrange your " . strtolower($kind), "We are sorry — we are unable to arrange this transfer. Please contact the front desk and we will suggest another option."),
        "cancelled" => array("Cancelled", "Your " . strtolower($kind) . " was cancelled", "This transfer has been <b>cancelled</b>. Reply to this email if you would like to arrange another."));
    $c = isset($cp[$t["quote_status"]]) ? $cp[$t["quote_status"]] : $cp["pending"];
    $rows = array("Booking reference" => $t["booking_code"], "Service" => $kind, ($t["kind"] == "arrival" ? "Pickup" : "Drop-off") . " terminal" => $t["location"], "When" => date_nice($t["travel_date"]) . " · " . $t["travel_time"], "Passengers" => (string)(int)$t["passengers"]);
    if (!empty($t["trip_no"])) { $rows["Flight/bus/trip no."] = $t["trip_no"]; }
    if ($t["quote_amount"] !== null) { $rows["Fixed fee"] = mail_money($t["quote_amount"]) . " (included in your total)"; }
    if (!empty($t["admin_note"])) { $rows["Note from the front desk"] = $t["admin_note"]; }
    $tone = array("pending" => "amber", "arranged" => "green", "declined" => "red", "cancelled" => "red"); return mail_message("tr", $id, $t["email"], $t["full_name"], "Bella Vista · " . $c[1] . " (" . $t["booking_code"] . ")", mail_layout($conn, $c[0], $c[1], mail_first_name($t["full_name"]), $c[2], $rows), "", $c[0], isset($tone[$t["quote_status"]]) ? $tone[$t["quote_status"]] : "gray");
}
function compose_extra($conn, $id) {
    $x = mysqli_fetch_assoc(db_query($conn, "SELECT x.*, r.booking_code, r.check_in, r.check_out, g.full_name, g.email FROM reservation_extras x JOIN reservations r ON r.id=x.reservation_id JOIN guests g ON g.id=r.guest_id WHERE x.id=?", "i", array($id)));
    if (!$x) { return mail_fail("Add-on not found."); }
    $cp = array("requested" => array("Requested", "We received your request for " . $x["name"], "Our front desk will contact you to schedule this with your stay."),
        "scheduled" => array("Scheduled", $x["name"] . " is scheduled", "Your add-on is <b>scheduled</b>. We look forward to serving you."),
        "done" => array("Completed", "Thank you — " . $x["name"] . " is complete", "We hope you enjoyed it! Let us know if there is anything else we can arrange."),
        "cancelled" => array("Cancelled", $x["name"] . " was cancelled", "This add-on has been <b>cancelled</b>. Reply to this email if you would like to rebook it."));
    $c = isset($cp[$x["status"]]) ? $cp[$x["status"]] : $cp["requested"];
    $rows = array("Booking reference" => $x["booking_code"], "Add-on" => $x["name"], "Quantity" => (string)(int)$x["qty"], "Total" => mail_money($x["total"]), "Your stay" => short_range($x["check_in"], $x["check_out"]));
    if ($x["status"] == "scheduled" && $x["scheduled_at"]) { $rows["Scheduled for"] = dt_nice($x["scheduled_at"]); }
    $tone = array("requested" => "amber", "scheduled" => "blue", "done" => "green", "cancelled" => "red"); return mail_message("ex", $id, $x["email"], $x["full_name"], "Bella Vista · " . $c[1] . " (" . $x["booking_code"] . ")", mail_layout($conn, $c[0], $c[1], mail_first_name($x["full_name"]), $c[2], $rows), "", $c[0], isset($tone[$x["status"]]) ? $tone[$x["status"]] : "gray");
}
function compose_inquiry($conn, $id) {
    $v = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM event_inquiries WHERE id=?", "i", array($id)));
    if (!$v) { return mail_fail("Inquiry not found."); }
    $rows = array("Event" => $v["event_type"], "Date" => $v["event_date"] ? date_nice($v["event_date"]) : "To be agreed", "Guests" => (string)(int)$v["guests_count"]);
    return mail_message("inq", $id, $v["email"], $v["full_name"], "Bella Vista · Thank you for your event inquiry", mail_layout($conn, "Event inquiry", "Thank you for your event inquiry", mail_first_name($v["full_name"]), "We received your inquiry and our events team is following up. You can also reply directly to this email.", $rows), "", "Event inquiry", "blue");
}
function compose_chat($conn, $tid) {
    $t = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM chat_threads WHERE id=?", "i", array($tid)));
    if (!$t) { return mail_fail("Conversation not found."); }
    $m = mysqli_fetch_assoc(db_query($conn, "SELECT body FROM chat_messages WHERE thread_id=? AND sender='staff' ORDER BY id DESC LIMIT 1", "i", array($tid)));
    $intro = $m ? "Here is the latest reply from our front desk:<br><br><i>" . nl2br(e($m["body"])) . "</i>" : "Our front desk would like to follow up on your message. Reply to this email and we will get right back to you.";
    return mail_message("chat", $tid, $t["guest_email"], $t["guest_name"], "Bella Vista · A message from our front desk", mail_layout($conn, "Front desk", "A message from our front desk", mail_first_name($t["guest_name"]), $intro, array(), "Simply reply to this email to continue the conversation."), "", "Front desk", "blue");
}

// ---------------------------------------------------------------- dispatcher + one-step helpers
// Builds (but does not send) the email for: res = reservation, tr = transport, ex = add-on, inq = event inquiry, chat = chat thread
// E-mail sent when the front desk settles a security deposit: what was returned, what was deducted and why, with the damage photo attached.
function compose_deposit($conn, $id) {
    $r = mysqli_fetch_assoc(db_query($conn, "SELECT r.*, g.full_name, g.email FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.id=?", "i", array($id)));
    if (!$r || !in_array($r["deposit_status"], array("refunded", "partial", "forfeited"))) { return mail_fail("The deposit is not settled yet."); }
    $dep = (float)$r["deposit_amount"]; $ded = (float)$r["deposit_deducted"]; $back = max(0, $dep - $ded); $code = $r["booking_code"];
    if ($ded <= 0.004) { $head = "Your deposit is on its way back"; $intro = "Thank you for staying with us. We checked the room after you left and found no damage, so your full security deposit of <b>" . mail_money($dep) . "</b> is being returned."; }
    elseif ($back <= 0.004) { $head = "About your security deposit"; $intro = "We checked the room after you left and found damage or missing items. Its cost is at least the amount of your deposit, so the full <b>" . mail_money($dep) . "</b> was deducted and no refund is due. The reason" . ($r["deposit_photo"] ? " and a photo are" : " is") . " below."; }
    else { $head = "Your deposit has been settled"; $intro = "We checked the room after you left. <b>" . mail_money($ded) . "</b> was deducted for the damage or missing items described below, and the remaining <b>" . mail_money($back) . "</b> is being returned to you."; }
    $rows = array("Booking reference" => $code, "Security deposit" => mail_money($dep), "Deducted" => mail_money($ded));
    if ($ded > 0 && $r["deposit_reason"] != "") { $rows["Reason for the deduction"] = $r["deposit_reason"]; }
    $rows["Returned to you"] = mail_money($back);
    if ($back > 0 && $r["deposit_refund_method"]) { $rows["Refund sent via"] = $r["deposit_refund_method"] . ($r["deposit_refund_ref"] ? " · Ref " . $r["deposit_refund_ref"] : ""); }
    $html = mail_layout($conn, "Security deposit", $head, mail_first_name($r["full_name"]), $intro, $rows,
        $ded > 0 ? "A photo of the item is attached" . ($r["deposit_photo"] ? "" : " when we have one") . ". If you have a question or disagree, just reply to this email with your booking reference and we will review it with you." : "We hope to welcome you again at Bella Vista.");
    $m = mail_message("dep", $id, $r["email"], $r["full_name"], "Your Bella Vista security deposit · " . $code, $html, "", "Deposit settled", $ded > 0 ? "amber" : "blue");
    if ($r["deposit_photo"]) {
        $p = rtrim(upload_dir(), "/") . "/" . basename($r["deposit_photo"]);
        if (is_file($p)) { $ext = strtolower(pathinfo($p, PATHINFO_EXTENSION)); $mime = $ext == "png" ? "image/png" : ($ext == "webp" ? "image/webp" : "image/jpeg"); $m["attach"] = array(array("path" => $p, "name" => "damage-photo." . $ext, "mime" => $mime)); }
    }
    return $m;
}
function notify_deposit($conn, $id) { return mail_notify($conn, "dep", $id); }
function mail_compose($conn, $type, $id, $note = "") {
    $map = array("dep" => "compose_deposit", "res" => "compose_reservation", "tr" => "compose_transport", "ex" => "compose_extra", "inq" => "compose_inquiry", "chat" => "compose_chat");
    if (!isset($map[$type]) || (int)$id < 1) { return mail_fail("Nothing to send."); }
    mail_note(mb_substr((string)$note, 0, 500)); $m = $map[$type]($conn, (int)$id); mail_note("");
    return $m;
}
// Compose + send in one go (used right after a status action). Returns array(ok, message, composedMessage|null)
function mail_notify($conn, $type, $id, $note = "") {
    $m = mail_compose($conn, $type, $id, $note);
    if (empty($m["ok"])) { return array(false, isset($m["error"]) ? $m["error"] : "Could not build the email.", null); }
    return mail_deliver($m);
}
function notify_reservation($conn, $id) { return mail_notify($conn, "res", $id); }
function notify_transport($conn, $id) { return mail_notify($conn, "tr", $id); }
function notify_extra($conn, $id) { return mail_notify($conn, "ex", $id); }
function notify_inquiry($conn, $id) { return mail_notify($conn, "inq", $id); }
function notify_chat($conn, $id) { return mail_notify($conn, "chat", $id); }

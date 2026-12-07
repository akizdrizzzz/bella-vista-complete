<?php
// Shared look-and-feel + helpers for every Staff Portal page (dark green header, slide-over menu, flash messages).

// ---- small helpers ----
function flash($msg, $ok = true) { $_SESSION["flash"] = array($msg, $ok); }
function go($url) { header("Location: " . $url); exit; }
function post($k, $d = "") { return isset($_POST[$k]) ? trim($_POST[$k]) : $d; }
function get($k, $d = "") { return isset($_GET[$k]) ? trim($_GET[$k]) : $d; }
function safe_return($u, $fallback) { return (is_string($u) && strpos($u, "/admin/") === 0 && strpos($u, "//") === false && strpos($u, "\n") === false) ? $u : $fallback; }
function valid_date($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false; }
function dt_nice($d) { return $d ? date("M j, Y, g:i A", strtotime($d)) : "—"; }
function short_range($a, $b) { return date("M j", strtotime($a)) . " → " . date("M j", strtotime($b)); }

// ---- icons (feather-style, 16px) ----
function ic($n, $s = 16) {
    $p = array(
        "download" => '<path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        "log-in" => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        "log-out" => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>',
        "clock" => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        "wallet" => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        "printer" => '<path d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        "grid" => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        "cal" => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        "spark" => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 16l.7 1.8L21.5 18.5l-1.8.7L19 21l-.7-1.8-1.8-.7 1.8-.7z"/>',
        "bus" => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M3 11h18M7 17v3M17 17v3"/><circle cx="7.5" cy="14" r=".6"/><circle cx="16.5" cy="14" r=".6"/>',
        "gift" => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v9h14v-9M12 8c-2-4-6-3-5 0 .6 1.6 5 0 5 0zM12 8c2-4 6-3 5 0-.6 1.6-5 0-5 0z"/>',
        "chat" => '<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/>',
        "bed" => '<path d="M3 18V6M3 14h18v4M21 14v-2a3 3 0 00-3-3h-7v5"/><circle cx="7" cy="11" r="1.6"/>',
        "card" => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        "chart" => '<path d="M4 20V4M4 20h16M8 16v-5M13 16V8M18 16v-3"/>',
        "users" => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.5a3.5 3.5 0 010 7M18 14.5a6.5 6.5 0 013.5 5.5"/>',
        "broom" => '<path d="M14 3l7 7M13 8l-9 9 3 3 9-9M4 17l-1 4 4-1"/>',
        "badge" => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>',
        "gear" => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
        "ext" => '<path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6M15 3h6v6M10 14L21 3"/>',
        "out" => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>',
        "search" => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        "plus" => '<path d="M12 5v14M5 12h14"/>',
        "trash" => '<path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/>',
        "image" => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
        "x" => '<path d="M18 6L6 18M6 6l12 12"/>',
        "edit" => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/>',
        "hour" => '<path d="M6 2h12M6 22h12M7 2v4a5 5 0 002 4l3 2-3 2a5 5 0 00-2 4v4M17 2v4a5 5 0 01-2 4l-3 2 3 2a5 5 0 012 4v4"/>',
        "door" => '<path d="M4 21V5a2 2 0 012-2h8a2 2 0 012 2v16M2 21h20M12 12h.01"/>',
        "peso" => '<path d="M7 4h6a4 4 0 010 8H7M7 4v16M5 8h9M5 12h9"/>',
        "swap" => '<path d="M17 3l4 4-4 4M3 11V9a2 2 0 012-2h16M7 21l-4-4 4-4M21 13v2a2 2 0 01-2 2H3"/>',
        "ban" => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        "mail" => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        "check" => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>',
        "inout" => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        "bag" => '<path d="M6 7h12l1 13H5zM9 7a3 3 0 016 0"/>',
        "star" => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>'
    );
    return '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . (isset($p[$n]) ? $p[$n] : "") . '</svg>';
}

// ---- badges ----
function badge($text, $cls) { return '<span class="bdg ' . $cls . '">' . e($text) . '</span>'; }
function res_badge($s) {
    $m = array("pending" => array("Pending", "amber"), "approved" => array("Confirmed", "green"), "checked_in" => array("Checked in", "blue"), "checked_out" => array("Checked out", "gray"), "cancelled" => array("Cancelled", "gray"), "rejected" => array("Rejected", "red"));
    return isset($m[$s]) ? badge($m[$s][0], $m[$s][1]) : badge($s, "gray");
}
// Unit status colours (same everywhere: rooms, housekeeping, availability grid): green = available, blue = occupied, amber = cleaning, red = maintenance.
// Every badge also carries a symbol, so the colour is never the only clue.
function unit_status_meta() { return array("available" => array("✓ Available", "green"), "occupied" => array("● Occupied", "blue"), "cleaning" => array("◐ Cleaning", "amber"), "maintenance" => array("⚠ Maintenance", "red")); }
function unit_badge($s) {
    $m = unit_status_meta();
    return isset($m[$s]) ? badge($m[$s][0], $m[$s][1]) : badge($s, "gray");
}
// Small legend that explains the colours
function unit_legend() {
    $h = '<div class="ulegend" aria-label="Colour guide">';
    foreach (unit_status_meta() as $k => $v) { $h .= '<span class="ul-' . e($k) . '">' . badge($v[0], $v[1]) . '</span>'; }
    return $h . '</div>';
}

// ---- page frame ----
$ADMIN_NAV = array(
    "OPERATIONS" => array(array("Dashboard", "dashboard", "grid"), array("Reservations", "reservations", "cal"), array("Events", "events", "spark"), array("Transport", "transport", "bus"), array("Extras", "extras", "gift"), array("Messages", "messages", "chat"), array("Reviews", "reviews", "star"), array("Rooms", "rooms", "bed"), array("Payments", "payments", "card"), array("Reports", "reports", "chart")),
    "MANAGEMENT" => array(array("Guests", "guests", "users"), array("Housekeeping", "housekeeping", "broom"), array("Staff", "staff", "badge"), array("Admin accounts", "admins", "badge"), array("Settings", "settings", "gear"))
);
// Guest chats waiting for a staff reply (open thread whose last message came from the guest) + the newest one, for the notification badge
function chat_waiting($conn) {
    $out = array("n" => 0, "latest" => null);
    $q = mysqli_query($conn, "SELECT t.id, t.guest_name, (SELECT sender FROM chat_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS last_sender, (SELECT body FROM chat_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS last_body, (SELECT MAX(id) FROM chat_messages WHERE thread_id=t.id) AS last_mid FROM chat_threads t WHERE t.status='open' HAVING last_sender='guest' ORDER BY t.last_at DESC, t.id DESC");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $out["n"]++; if ($out["latest"] === null) { $out["latest"] = array("id" => (int)$r["id"], "mid" => (int)$r["last_mid"], "name" => $r["guest_name"], "body" => mb_substr((string)$r["last_body"], 0, 90)); } }
    return $out;
}
function admin_head($title, $sub = "", $right = "") {
    global $conn, $ADMIN_NAV;
    $here = basename($_SERVER["SCRIPT_NAME"], ".php");
    $adm = mysqli_fetch_assoc(db_query($conn, "SELECT username FROM admins WHERE id=?", "i", array((int)$_SESSION["admin_id"])));
    $who = $adm ? $adm["username"] : "admin";
    $msg_wait = chat_waiting($conn); $mw = (int)$msg_wait["n"]; $mw_last = $msg_wait["latest"] ? (int)$msg_wait["latest"]["mid"] : 0;
    $rv_pending = 0; $rq = mysqli_query($conn, "SELECT COUNT(*) FROM reviews WHERE status='Pending'"); if ($rq) { $rr = mysqli_fetch_row($rq); $rv_pending = (int)$rr[0]; }   // reviews waiting for moderation
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Bella Vista Staff Portal</title><meta name="csrf" content="<?= csrf_token() ?>"><?= bv_head_tags() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/admin.css") ?>"><link rel="stylesheet" href="/assets/css/dark.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/dark.css") ?>"></head><body class="staff">
<header class="ah"><a class="abrand" href="/admin/dashboard.php"><span class="amark"><?= bv_logo(42) ?></span><span class="abt"><b>Bella Vista</b><small>STAFF PORTAL</small></span></a>
<div class="ahr"><?= bv_theme_btn("onforest") ?><span id="aBell" data-n="<?= $mw ?>" data-last="<?= $mw_last ?>" hidden></span><button type="button" class="aburger" id="aBurger" aria-label="Open menu" aria-expanded="false"><span></span><span></span><span></span><em class="nb2" data-msg-badge<?= $mw ? "" : " hidden" ?>><?= $mw ?></em></button></div></header>
<div class="ascrim" id="aScrim"></div>
<aside class="aside" id="aSide" aria-label="Staff menu" aria-hidden="true">
<div class="ahd"><a class="abrand" href="/admin/dashboard.php"><span class="amark"><?= bv_logo(42) ?></span><span class="abt"><b>Bella Vista</b><small>STAFF PORTAL</small></span></a><button type="button" class="aclose" id="aClose" aria-label="Close menu"><?= ic("x", 18) ?></button></div>
<nav><?php foreach ($ADMIN_NAV as $grp => $items) { echo '<p class="agrp">' . e($grp) . '</p>'; foreach ($items as $it) { if (!is_super() && in_array($it[1], array("reports", "staff", "admins"), true)) { continue; } echo '<a href="/admin/' . $it[1] . '.php" class="' . ($here == $it[1] || ($it[1] == "reservations" && $here == "bookings") ? "on" : "") . '">' . ic($it[2]) . '<span>' . e($it[0]) . '</span>' . ($it[1] == "reviews" && $rv_pending > 0 ? '<em class="nb" title="Waiting for moderation">' . $rv_pending . '</em>' : '') . ($it[1] == "messages" ? '<em class="nb nbm" data-msg-badge title="Chats waiting for a reply"' . ($mw ? '' : ' hidden') . '>' . $mw . '</em>' : '') . '</a>'; } } ?></nav>
<div class="afoot"><div class="who"><span class="av"><?= e(strtoupper(substr($who, 0, 1))) ?></span><span><small>Signed in as</small><b><?= e($who) ?></b></span></div>
<div class="two"><a href="/index.php" target="_blank" rel="noopener"><?= ic("ext", 14) ?> Website</a><a href="/admin/logout.php"><?= ic("out", 14) ?> Sign out</a></div></div></aside>
<main class="amain"><div class="ahead"><div><h1><?= e($title) ?></h1><?php if ($sub != "") { echo '<p class="sub">' . e($sub) . '</p>'; } ?></div><?php if ($right != "") { echo '<div class="aright">' . $right . '</div>'; } ?></div>
<?php if (!empty($_SESSION["flash"])) { list($fm, $fok) = $_SESSION["flash"]; unset($_SESSION["flash"]); echo '<div class="flash toast ' . ($fok ? "okk" : "bad") . '" role="status" aria-live="polite"><span>' . e($fm) . '</span><button type="button" class="tx" aria-label="Dismiss">×</button></div>'; }
}
// Slide-over detail drawer (right side). Pages fill it through fetch() (data-drawer="url") or preload it with $ADMIN_DRAWER after a form post.
function admin_foot() {
    $pre = isset($GLOBALS["ADMIN_DRAWER"]) ? $GLOBALS["ADMIN_DRAWER"] : "";
    ?></main><div class="dscrim" id="dScrim"></div><aside class="adrawer" id="aDrawer" role="dialog" aria-modal="true" aria-label="Details" aria-hidden="true"<?= $pre != "" ? ' data-preload="1"' : '' ?>><?= $pre ?></aside><dialog class="modal wide mailpv" id="mailDlg" aria-labelledby="mpTitle"><?= csrf_field() ?><div class="mh"><div><h3 id="mpTitle">Email preview</h3><p class="muted" id="mpSub"></p></div><button type="button" class="mx" data-close aria-label="Close"><?= ic("x", 18) ?></button></div>
<div class="mb"><div class="mp-result" id="mpResult" role="status" hidden></div>
<dl class="mp-meta"><dt>To</dt><dd><small class="mp-toname" id="mpToName"></small><input id="mpTo" type="email" maxlength="100" aria-label="Send to this email" placeholder="guest@email.com" autocomplete="off"><label class="mp-save" id="mpSaveRow" hidden><input type="checkbox" id="mpSave" checked> Also save this new email on the booking</label></dd><dt>Subject</dt><dd><input id="mpSubject" maxlength="200" aria-label="Subject"></dd><dt>Status</dt><dd id="mpStatus">—</dd></dl>
<label class="mp-note"><span>Add a personal note <i>(optional, appears in the email)</i></span><textarea id="mpNote" rows="2" maxlength="500" placeholder="e.g. Your room will be ready at 2:00 PM."></textarea></label>
<div class="mp-frame"><iframe id="mpFrame" sandbox title="Email preview"></iframe></div><p class="muted mp-engine" id="mpEngine"></p></div>
<div class="mf"><button type="button" class="btn2" data-close>Close</button><button type="button" class="btn" id="mpSend"><?= ic("mail", 15) ?> <span>Send email</span></button></div></dialog>
<?php $rep = isset($_SESSION["mail_report"]) ? $_SESSION["mail_report"] : null; unset($_SESSION["mail_report"]); if ($rep) { echo '<script>window.BVA_REPORT = ' . json_encode($rep, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . ';</script>'; } ?>
<script src="/assets/js/admin.js?v=<?= (int)@filemtime(__DIR__ . "/../assets/js/admin.js") ?>"></script></body></html><?php }
// Inner HTML of a drawer: forest-green header with close (X), scrolling body, optional sticky footer
function drawer_frag($kicker, $title, $sub_html, $body_html, $foot_html = "", $body_class = "") {
    return '<div class="adh"><div><small class="adk">' . e($kicker) . '</small><h3>' . e($title) . '</h3>' . ($sub_html != "" ? '<div class="ads">' . $sub_html . '</div>' : '') . '</div><button type="button" class="adx" data-dclose aria-label="Close">' . ic("x", 18) . '</button></div>'
        . '<div class="adb ' . e($body_class) . '">' . $body_html . '</div>' . ($foot_html != "" ? '<div class="adf">' . $foot_html . '</div>' : '');
}
// "Email guest": opens the email PREVIEW window (recipient, subject, status, full message); pressing Send there delivers it through Gmail.
// $type = res | tr | ex | inq | chat   ($return is kept for older call sites and no longer needed)
function notify_guest_btn($type, $id, $email, $return = "", $label = "Email guest") {
    if ($email == "") { return ""; }
    return '<button type="button" class="btng" data-mail="' . e($type) . ':' . (int)$id . '" title="Preview and send an email to ' . e($email) . '">' . ic("mail", 14) . ' <span>' . e($label) . '</span></button>';
}
// Combine an admin action message with the result of the email that went with it -> one toast, and (when $type is given)
// a "what was sent" report window that opens on the next page load. $res = array(ok, message, composedMessage)
function flash_mail($msg, $res, $type = "", $id = 0) {
    $ok = !empty($res[0]); $m = isset($res[1]) ? $res[1] : ""; $mail = isset($res[2]) && is_array($res[2]) ? $res[2] : null;
    flash($ok ? trim($msg . " " . $m) : $msg . " But the email was not sent: " . $m, $ok);
    if ($type != "" && $mail) {
        $_SESSION["mail_report"] = array("type" => $type, "id" => (int)$id, "sent" => $ok, "message" => $m, "action" => $msg,
            "mail" => array("to" => $mail["to"], "to_name" => $mail["to_name"], "subject" => $mail["subject"], "status" => $mail["status"], "tone" => $mail["tone"], "html" => $mail["html"]));
    }
}
// Attributes that make a table row / card slide the drawer open when clicked (use inside a <tr ...> tag)
function row_drawer($url) { return ' class="clk" tabindex="0" data-drawer="' . e($url) . '"'; }

// ---- reusable UI pieces ----
function stat_card($label, $value, $note, $icon, $tone = "", $href = "") {
    $inner = '<div class="sc-top"><span>' . e($label) . '</span></div><div class="sc-val">' . $value . '</div>' . ($note != "" ? '<div class="sc-note">' . $note . '</div>' : '');
    return $href != "" ? '<a class="card sc" href="' . e($href) . '">' . $inner . '</a>' : '<div class="card sc">' . $inner . '</div>';
}
function tabs($base, $items, $active, $key = "tab", $extra = array()) {
    $h = '<div class="tabs">';
    foreach ($items as $k => $it) {
        $q = array_merge($extra, array($key => $k));
        $h .= '<a href="' . e($base . "?" . http_build_query($q)) . '" class="' . ($k == $active ? "on" : "") . '">' . e($it[0]) . (isset($it[1]) ? ' <em>' . (int)$it[1] . '</em>' : '') . '</a>';
    }
    return $h . '</div>';
}
function search_box($value, $placeholder, $hidden = array()) {
    $h = '<form class="sbox" method="get">';
    foreach ($hidden as $k => $v) { $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">'; }
    return $h . ic("search", 15) . '<input name="q" value="' . e($value) . '" placeholder="' . e($placeholder) . '" aria-label="Search"></form>';
}
function empty_state($title, $text, $icon = "cal") { return '<div class="empty"><b>' . e($title) . '</b><p>' . e($text) . '</p></div>'; }
function modal_open($id, $title, $sub = "", $wide = false) {
    return '<dialog class="modal' . ($wide ? " wide" : "") . '" id="' . e($id) . '"><div class="mh"><div><h3>' . e($title) . '</h3>' . ($sub != "" ? '<p class="muted">' . e($sub) . '</p>' : '') . '</div><button type="button" class="mx" data-close aria-label="Close">' . ic("x", 18) . '</button></div><div class="mb">';
}
function modal_close() { return '</div></dialog>'; }

// ---- unit availability (used by the dashboard, rooms page and walk-in checks) ----
// Every active room-unit booking: array of rows (room_id, check_in, check_out, status, booking_code, guest)
function unit_bookings($conn) {
    $sql = "SELECT r.id AS rid, r.booking_code, r.status, x.room_id, x.check_in, x.check_out, g.full_name FROM reservations r JOIN reservation_rooms x ON x.reservation_id=r.id JOIN guests g ON g.id=r.guest_id WHERE r.status IN ('pending','approved','checked_in')
      UNION ALL SELECT r.id, r.booking_code, r.status, r.room_id, r.check_in, r.check_out, g.full_name FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.status IN ('pending','approved','checked_in') AND NOT EXISTS (SELECT 1 FROM reservation_rooms x0 WHERE x0.reservation_id=r.id)";
    $out = array(); $q = mysqli_query($conn, $sql); while ($q && ($r = mysqli_fetch_assoc($q))) { $out[] = $r; } return $out;
}
// What each unit shows "today": maintenance / cleaning / occupied win, otherwise Available
function units_today($conn) {
    $today = date("Y-m-d"); $bk = unit_bookings($conn); $inhouse = array();
    foreach ($bk as $b) { if ($b["status"] == "checked_in" && $b["check_in"] <= $today && $b["check_out"] >= $today) { $inhouse[(int)$b["room_id"]] = true; } }
    $res = array(); $q = mysqli_query($conn, "SELECT rm.id, rm.room_name, rm.status, rt.name AS type_name FROM rooms rm JOIN room_types rt ON rt.id=rm.room_type_id ORDER BY rm.id");
    while ($u = mysqli_fetch_assoc($q)) {
        $s = $u["status"] ? $u["status"] : "available";
        if ($s == "available" && isset($inhouse[(int)$u["id"]])) { $s = "occupied"; }
        $u["shown"] = $s;
        $next = null;
        foreach ($bk as $b) { if ((int)$b["room_id"] == (int)$u["id"] && $b["check_out"] > $today && $b["status"] != "checked_in" && ($next === null || $b["check_in"] < $next["check_in"])) { $next = $b; } }
        $u["next"] = $next; $res[] = $u;
    }
    return $res;
}
// 21-day availability grid (HTML)
function availability_matrix($conn) {
    $units = units_today($conn); $bk = unit_bookings($conn); $days = array();
    for ($i = 0; $i < 21; $i++) { $days[] = date("Y-m-d", strtotime("+$i day")); }
    $h = '<div class="scrollx"><table class="matrix"><thead><tr><th>Unit</th>';
    foreach ($days as $d) { $h .= '<th class="' . ($d == date("Y-m-d") ? "tod" : "") . '"><small>' . date("D", strtotime($d)) . '</small>' . date("j", strtotime($d)) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($units as $u) {
        $h .= '<tr><th>' . e($u["room_name"]) . '</th>';
        foreach ($days as $d) {
            $cls = "free"; $tip = "Free"; $dot = "";
            if ($u["status"] == "maintenance") { $cls = "maint"; $tip = "Maintenance"; }
            foreach ($bk as $b) {
                if ((int)$b["room_id"] == (int)$u["id"] && $b["check_in"] <= $d && $b["check_out"] > $d) {
                    $cls = $b["status"] == "pending" ? "pend" : ($b["status"] == "checked_in" ? "chk" : "conf"); $tip = $b["booking_code"] . " · " . $b["full_name"];
                    if ($b["check_in"] == $d) { $dot = "•"; }
                    break;
                }
            }
            $h .= '<td class="' . $cls . '" title="' . e($u["room_name"] . " · " . date("M j", strtotime($d)) . " · " . $tip) . '">' . $dot . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div><div class="legend"><span><i class="free"></i>Free</span><span><i class="pend"></i>Pending</span><span><i class="conf"></i>Confirmed</span><span><i class="chk"></i>Checked in</span><span><i class="maint"></i>Maintenance</span><span>• = arrival day</span></div>';
}

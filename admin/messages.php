<?php include "auth.php";
// Staff side of the live support chat.
//  * Guests write through /api/support.php (stored with sender='guest').
//  * Staff replies are written HERE (stored with sender='staff' + the staff member's name) — the sender is decided by
//    the server from which endpoint was called, never by a value sent from the browser, so roles cannot be swapped.
//  * The page polls ?api=poll / ?api=list every few seconds, so new guest messages appear without a refresh.

// Bring new website CONTACT-FORM messages into chat threads. Only new rows are imported (the support widget no longer writes here).
function sync_contact_messages($conn) {
    $last = (int)setting($conn, "contact_sync_id", "0"); $max = $last;
    $q = db_query($conn, "SELECT * FROM contact_messages WHERE id > ? ORDER BY id", "i", array($last));
    while ($q && ($m = mysqli_fetch_assoc($q))) {
        $body = preg_replace('/^\[Support chat\]\s*/', "", $m["message"]);
        $t = mysqli_fetch_assoc(db_query($conn, "SELECT id FROM chat_threads WHERE guest_email=? AND status='open' ORDER BY id DESC LIMIT 1", "s", array($m["email"])));
        if ($t) { $tid = (int)$t["id"]; }
        else { db_query($conn, "INSERT INTO chat_threads (guest_name, guest_email, status, created_at, last_at) VALUES (?, ?, 'open', ?, ?)", "ssss", array($m["full_name"], $m["email"], $m["created_at"], $m["created_at"])); $tid = mysqli_insert_id($conn); }
        db_query($conn, "INSERT INTO chat_messages (thread_id, sender, body, created_at) VALUES (?, 'guest', ?, ?)", "iss", array($tid, $body, $m["created_at"]));
        db_query($conn, "UPDATE chat_threads SET last_at=GREATEST(last_at, ?) WHERE id=?", "si", array($m["created_at"], $tid));
        $max = max($max, (int)$m["id"]);
    }
    if ($max > $last) { set_setting($conn, "contact_sync_id", (string)$max); }
}
function chat_staff_name($conn) { $a = mysqli_fetch_assoc(db_query($conn, "SELECT username FROM admins WHERE id=?", "i", array((int)$_SESSION["admin_id"]))); return $a ? $a["username"] : "Staff"; }
function chat_get($conn, $id) { return mysqli_fetch_assoc(db_query($conn, "SELECT * FROM chat_threads WHERE id=?", "i", array($id))); }
// One bubble. Guest = LEFT (light, guest's name). Front desk = RIGHT (dark green, "Front desk · staff name").
function chat_msg_html($m, $guest_name) {
    $staff = $m["sender"] == "staff";
    $who = $staff ? "Front desk" . (!empty($m["staff_name"]) ? " · " . $m["staff_name"] : "") : $guest_name;
    return '<div class="m ' . ($staff ? "staff" : "guest") . '" data-id="' . (int)$m["id"] . '"><small class="who">' . e($who) . '</small><div class="bub">' . e($m["body"]) . '</div><small>' . e(dt_nice($m["created_at"])) . '</small></div>';
}
function chat_list_html($conn, $tab, $cur) {
    $q = db_query($conn, "SELECT t.*, (SELECT sender FROM chat_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS last_sender, (SELECT body FROM chat_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS last_body FROM chat_threads t WHERE t.status=? ORDER BY t.last_at DESC, t.id DESC LIMIT 200", "s", array($tab));
    $h = ""; $sig = "";
    while ($q && ($r = mysqli_fetch_assoc($q))) {
        $wait = $r["status"] == "open" && $r["last_sender"] == "guest";
        $sig .= $r["id"] . ":" . $r["last_at"] . ":" . $r["last_sender"] . ";";
        $prev = mb_strimwidth((string)$r["last_body"], 0, 90, "…");
        $h .= '<a class="th ' . ($cur == (int)$r["id"] ? "on" : "") . '" data-t="' . (int)$r["id"] . '" href="/admin/messages.php?' . e(http_build_query(array("tab" => $tab, "t" => $r["id"]))) . '" data-drawer="/admin/messages.php?api=drawer&t=' . (int)$r["id"] . '">'
            . '<span class="av">' . e(strtoupper(mb_substr($r["guest_name"], 0, 1))) . '</span><span class="tb"><b>' . e($r["guest_name"]) . '</b><small>' . e($r["guest_email"]) . '</small><span class="pv">' . ($r["last_sender"] == "staff" ? "You: " : "") . e($prev) . '</span></span>'
            . '<span class="tr"><small>' . e(dt_nice($r["last_at"])) . '</small>' . ($wait ? badge("Awaiting reply", "amber") : "") . '</span></a>';
    }
    return array($h, md5($sig));
}
function chat_drawer($conn, $t, $tab) {
    $id = (int)$t["id"]; $open = $t["status"] == "open";
    $last = 0; $ms = ""; $q = db_query($conn, "SELECT * FROM chat_messages WHERE thread_id=? ORDER BY id", "i", array($id));
    while ($q && ($m = mysqli_fetch_assoc($q))) { $ms .= chat_msg_html($m, $t["guest_name"]); $last = (int)$m["id"]; }
    $sub = badge($open ? "Open" : "Closed", $open ? "green" : "gray") . ' <span>' . e($t["guest_email"]) . ' · started ' . e(dt_nice($t["created_at"])) . '</span>';
    $actions = '<div class="actions top">' . notify_guest_btn("chat", $id, $t["guest_email"], "/admin/messages.php")
        . '<form method="post" action="/admin/messages.php" class="inl" data-chat-status>' . csrf_field() . '<input type="hidden" name="thread_id" value="' . $id . '"><input type="hidden" name="action" value="' . ($open ? "close" : "reopen") . '"><input type="hidden" name="tab" value="' . e($tab) . '"><button class="btn2">' . ic("check", 14) . ($open ? " Close chat" : " Reopen chat") . '</button></form></div>';
    $body = $actions . '<div class="msgs" id="chatMsgs" data-thread="' . $id . '" data-last="' . $last . '">' . ($ms != "" ? $ms : '<p class="muted">No messages yet.</p>') . '</div>';
    $foot = $open
        ? '<form method="post" action="/admin/messages.php" class="reply" id="chatReply">' . csrf_field() . '<input type="hidden" name="action" value="reply"><input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="thread_id" value="' . $id . '"><input name="body" maxlength="2000" placeholder="Reply to ' . e($t["guest_name"]) . '…" autocomplete="off" required><button class="btng">' . ic("mail", 14) . ' Send</button></form>'
        : '<p class="muted" style="margin:0">This chat is closed. Reopen it to reply.</p>';
    return drawer_frag("GUEST CHAT", $t["guest_name"], $sub, $body, $foot, "chat");
}

$tab = get("tab", "open") == "closed" ? "closed" : "open";

// ---------------- JSON / fragment endpoints used by the page's JavaScript ----------------
$api = get("api");
if ($api != "") {
    if ($api == "drawer") {
        $t = chat_get($conn, (int)get("t")); header("Content-Type: text/html; charset=utf-8");
        echo $t ? chat_drawer($conn, $t, $t["status"]) : drawer_frag("GUEST CHAT", "Not found", "", '<p class="muted">That conversation no longer exists.</p>'); exit;
    }
    header("Content-Type: application/json"); header("Cache-Control: no-store");
    if ($api == "poll") {          // new messages (guest or staff, from any device) after id N
        $t = chat_get($conn, (int)get("t")); if (!$t) { echo json_encode(array("ok" => false)); exit; }
        $after = (int)get("after"); $out = array(); $q = db_query($conn, "SELECT * FROM chat_messages WHERE thread_id=? AND id>? ORDER BY id", "ii", array((int)$t["id"], $after));
        while ($q && ($m = mysqli_fetch_assoc($q))) { $out[] = array("id" => (int)$m["id"], "html" => chat_msg_html($m, $t["guest_name"])); }
        echo json_encode(array("ok" => true, "status" => $t["status"], "messages" => $out)); exit;
    }
    if ($api == "list") {
        sync_contact_messages($conn); list($h, $sig) = chat_list_html($conn, $tab, (int)get("t"));
        $cnt = array("open" => 0, "closed" => 0); $cq = mysqli_query($conn, "SELECT status, COUNT(*) AS n FROM chat_threads GROUP BY status"); while ($c = mysqli_fetch_assoc($cq)) { $cnt[$c["status"]] = (int)$c["n"]; }
        echo json_encode(array("ok" => true, "sig" => $sig, "html" => $h != "" ? $h : empty_state("No " . $tab . " chats", "Guest messages from the website appear here.", "chat"), "counts" => $cnt)); exit;
    }
    if ($_SERVER["REQUEST_METHOD"] == "POST") {   // CSRF already checked by auth.php
        $t = chat_get($conn, (int)post("thread_id"));
        if (!$t) { echo json_encode(array("ok" => false, "error" => "Conversation not found.")); exit; }
        if ($api == "reply") {
            $body = mb_substr(post("body"), 0, 2000);
            if ($t["status"] != "open") { echo json_encode(array("ok" => false, "error" => "This chat is closed. Reopen it to reply.")); exit; }
            if ($body == "") { echo json_encode(array("ok" => false, "error" => "Type a message first.")); exit; }
            db_query($conn, "INSERT INTO chat_messages (thread_id, sender, body, staff_name) VALUES (?, 'staff', ?, ?)", "iss", array((int)$t["id"], $body, chat_staff_name($conn)));
            $mid = mysqli_insert_id($conn); db_query($conn, "UPDATE chat_threads SET last_at=NOW() WHERE id=?", "i", array((int)$t["id"]));
            $m = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM chat_messages WHERE id=?", "i", array($mid)));
            echo json_encode(array("ok" => true, "id" => $mid, "html" => chat_msg_html($m, $t["guest_name"]))); exit;
        }
        if ($api == "status") {
            $to = post("action") == "close" ? "closed" : "open";
            db_query($conn, "UPDATE chat_threads SET status=? WHERE id=?", "si", array($to, (int)$t["id"]));
            echo json_encode(array("ok" => true, "status" => $to)); exit;
        }
    }
    echo json_encode(array("ok" => false)); exit;
}

// ---------------- plain form posts (still work without JavaScript) ----------------
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $tid = (int)post("thread_id"); $a = post("action"); $t = chat_get($conn, $tid);
    if ($t && $a == "reply" && $t["status"] == "open" && post("body") != "") {
        db_query($conn, "INSERT INTO chat_messages (thread_id, sender, body, staff_name) VALUES (?, 'staff', ?, ?)", "iss", array($tid, mb_substr(post("body"), 0, 2000), chat_staff_name($conn)));
        db_query($conn, "UPDATE chat_threads SET last_at=NOW() WHERE id=?", "i", array($tid));
    } elseif ($t && $a == "close") { db_query($conn, "UPDATE chat_threads SET status='closed' WHERE id=?", "i", array($tid)); flash("Chat closed."); }
    elseif ($t && $a == "reopen") { db_query($conn, "UPDATE chat_threads SET status='open' WHERE id=?", "i", array($tid)); flash("Chat reopened."); }
    go("/admin/messages.php?" . http_build_query(array("tab" => $a == "close" ? "closed" : ($a == "reopen" ? "open" : post("tab", "open")), "t" => $tid)));
}

sync_contact_messages($conn);
$cnt = array("open" => 0, "closed" => 0); $cq = mysqli_query($conn, "SELECT status, COUNT(*) AS n FROM chat_threads GROUP BY status"); while ($c = mysqli_fetch_assoc($cq)) { $cnt[$c["status"]] = (int)$c["n"]; }
$want = (int)get("t"); $cur = $want ? chat_get($conn, $want) : null;
if ($cur) { $GLOBALS["ADMIN_DRAWER"] = chat_drawer($conn, $cur, $cur["status"]); }   // opened by a form post / direct link: slide it open on load
list($listHtml, $sig) = chat_list_html($conn, $tab, $want);
admin_head("Messages", "");
echo '<div class="bar">' . tabs("/admin/messages.php", array("open" => array("Open", $cnt["open"]), "closed" => array("Closed", $cnt["closed"])), $tab) . '<span class="grow"></span><span class="muted livedot" id="liveDot">● Live</span></div>';
echo '<div class="card tlist" id="threadList" data-tab="' . e($tab) . '" data-sig="' . e($sig) . '">' . ($listHtml != "" ? $listHtml : empty_state("No " . $tab . " chats", "Guest messages from the website appear here.", "chat")) . '</div>';
admin_foot();

<?php
// Live support chat — GUEST side.
//   POST action=send   -> the guest says something (sender is ALWAYS stored as 'guest'; never taken from the browser)
//   GET  action=fetch  -> messages of this browser's own conversation newer than ?after=ID (guest + front desk replies)
// A conversation belongs to one browser session: its id and a secret token live in $_SESSION, so a guest can never
// read someone else's thread by guessing an id. Staff replies are written by admin/messages.php with sender='staff'.
session_start();
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php";
header("Content-Type: application/json"); header("Cache-Control: no-store");

function chat_fail($code, $msg) { http_response_code($code); echo json_encode(array("ok" => false, "error" => $msg)); exit; }
// The thread that belongs to this session (or null)
function my_thread($conn) {
    if (empty($_SESSION["chat_tid"]) || empty($_SESSION["chat_token"])) { return null; }
    $t = mysqli_fetch_assoc(db_query($conn, "SELECT * FROM chat_threads WHERE id=? AND token=?", "is", array((int)$_SESSION["chat_tid"], $_SESSION["chat_token"])));
    return $t ? $t : null;
}
// Messages in the shape the widget draws: sender is 'guest' (right, green) or 'staff' (left, light)
function chat_rows($conn, $tid, $after) {
    $out = array(); $q = db_query($conn, "SELECT id, sender, body, created_at FROM chat_messages WHERE thread_id=? AND id>? ORDER BY id", "ii", array($tid, $after));
    while ($q && ($m = mysqli_fetch_assoc($q))) {
        $out[] = array("id" => (int)$m["id"], "sender" => $m["sender"] == "staff" ? "staff" : "guest", "body" => $m["body"], "time" => date("g:i A", strtotime($m["created_at"])), "date" => date("M j", strtotime($m["created_at"])));
    }
    return $out;
}

$action = isset($_REQUEST["action"]) ? $_REQUEST["action"] : "fetch";

if ($action == "fetch") {
    $t = my_thread($conn);
    if (!$t) { echo json_encode(array("ok" => true, "thread" => null, "messages" => array())); exit; }
    echo json_encode(array("ok" => true, "thread" => array("status" => $t["status"], "name" => $t["guest_name"], "email" => $t["guest_email"]), "messages" => chat_rows($conn, (int)$t["id"], (int)($_GET["after"] ?? 0))));
    exit;
}

if ($action == "reset" && $_SERVER["REQUEST_METHOD"] == "POST") {   // the guest pressed "start over": this browser forgets its conversation (the front desk keeps it)
    if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { chat_fail(403, "Session expired. Please refresh the page."); }
    unset($_SESSION["chat_tid"], $_SESSION["chat_token"]); echo json_encode(array("ok" => true)); exit;
}
if ($action != "send" || $_SERVER["REQUEST_METHOD"] != "POST") { chat_fail(400, "Unknown request."); }
if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { chat_fail(403, "Session expired. Please refresh the page."); }
$text = trim(isset($_POST["message"]) ? $_POST["message"] : "");
$t = my_thread($conn);
if ($t && $t["status"] != "open") { $name0 = $t["guest_name"]; $email0 = $t["guest_email"]; $t = null; } else { $name0 = ""; $email0 = ""; }   // staff closed it: a new message starts a fresh chat
$name = $t ? $t["guest_name"] : (trim(isset($_POST["name"]) ? $_POST["name"] : "") != "" ? trim($_POST["name"]) : $name0);
$email = $t ? $t["guest_email"] : (trim(isset($_POST["email"]) ? $_POST["email"] : "") != "" ? trim($_POST["email"]) : $email0);
$errors = array();
if (!$t) {
    if ($name == "" || mb_strlen($name) > 100) { $errors["name"] = "Please enter your name."; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) { $errors["email"] = "Please enter a valid email."; }
}
if ($text == "" || mb_strlen($text) > 2000) { $errors["message"] = "Please write your message (max 2000 characters)."; }
if ($errors) { echo json_encode(array("ok" => false, "errors" => $errors)); exit; }
// gentle flood protection: one message per second per visitor
$now = microtime(true); if (isset($_SESSION["chat_last"]) && $now - $_SESSION["chat_last"] < 1) { chat_fail(429, "Please wait a moment before sending again."); } $_SESSION["chat_last"] = $now;

if (!$t) {
    $token = bin2hex(random_bytes(16));
    db_query($conn, "INSERT INTO chat_threads (guest_name, guest_email, status, token, created_at, last_at) VALUES (?, ?, 'open', ?, NOW(), NOW())", "sss", array($name, $email, $token));
    $tid = mysqli_insert_id($conn); $_SESSION["chat_tid"] = $tid; $_SESSION["chat_token"] = $token;
} else { $tid = (int)$t["id"]; }
db_query($conn, "INSERT INTO chat_messages (thread_id, sender, body) VALUES (?, 'guest', ?)", "is", array($tid, $text));
db_query($conn, "UPDATE chat_threads SET last_at=NOW() WHERE id=?", "i", array($tid));
echo json_encode(array("ok" => true, "thread" => array("status" => "open", "name" => $name, "email" => $email), "messages" => chat_rows($conn, $tid, (int)($_POST["after"] ?? 0))));

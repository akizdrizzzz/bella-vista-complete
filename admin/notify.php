<?php include "auth.php";
// Email guest: (1) PREVIEW what would be sent, then (2) SEND it for real through Gmail.
//   GET  notify.php?action=preview&type=res&id=12[&note=...]   -> JSON with recipient, subject, status badge and the full message
//   POST notify.php  action=send&type=res&id=12&subject=...&note=...  -> sends; JSON {ok, message, ...} (exact SMTP error on failure)
// type: res = reservation, tr = transport, ex = add-on, inq = event inquiry, chat = chat conversation
require_once __DIR__ . "/../includes/mailer.php";
header("Cache-Control: no-store");
function pack_msg($m) { return array("to" => $m["to"], "to_name" => $m["to_name"], "subject" => $m["subject"], "status" => $m["status"], "tone" => $m["tone"], "html" => $m["html"], "text" => $m["text"]); }
function jout($a) { header("Content-Type: application/json; charset=utf-8"); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR); exit; }

$act = $_SERVER["REQUEST_METHOD"] == "POST" ? post("action", "send") : get("action", "preview");
$type = $_SERVER["REQUEST_METHOD"] == "POST" ? post("type") : get("type");
$id = (int)($_SERVER["REQUEST_METHOD"] == "POST" ? post("id") : get("id"));
$note = $_SERVER["REQUEST_METHOD"] == "POST" ? post("note") : get("note");

if ($act == "preview") {
    $m = mail_compose($conn, $type, $id, $note);
    if (empty($m["ok"])) { jout(array("ok" => false, "error" => $m["error"])); }
    jout(array("ok" => true, "message" => pack_msg($m), "problem" => mail_config_problem(), "engine" => mail_engine(), "type" => $type, "id" => $id));
}
if ($_SERVER["REQUEST_METHOD"] != "POST") { go("/admin/dashboard.php"); }
// send
$m = mail_compose($conn, $type, $id, $note);
if (empty($m["ok"])) { jout(array("ok" => false, "sent" => false, "message" => $m["error"])); }
$subject = trim(preg_replace('/\s+/', " ", post("subject"))); if ($subject != "") { $m["subject"] = mb_substr($subject, 0, 200); }
// the staff can correct the address before sending (e.g. the guest phoned to say it was wrong)
$to = trim(post("to"));
if ($to != "" && strcasecmp($to, $m["to"]) != 0) {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 100) { jout(array("ok" => true, "sent" => false, "message" => "That email address is not valid. Please check it and try again.", "mail" => pack_msg($m), "engine" => mail_engine())); }
    if (post("save_email") == "1") {   // also fix it on the record so future emails go to the right place
        if ($type == "res") { db_query($conn, "UPDATE guests g JOIN reservations r ON r.guest_id=g.id SET g.email=? WHERE r.id=?", "si", array($to, $id)); }
        elseif ($type == "tr") { db_query($conn, "UPDATE guests g JOIN reservations r ON r.guest_id=g.id JOIN reservation_transport t ON t.reservation_id=r.id SET g.email=? WHERE t.id=?", "si", array($to, $id)); }
        elseif ($type == "ex") { db_query($conn, "UPDATE guests g JOIN reservations r ON r.guest_id=g.id JOIN reservation_extras x ON x.reservation_id=r.id SET g.email=? WHERE x.id=?", "si", array($to, $id)); }
        elseif ($type == "inq") { db_query($conn, "UPDATE event_inquiries SET email=? WHERE id=?", "si", array($to, $id)); }
        elseif ($type == "chat") { db_query($conn, "UPDATE chat_threads SET guest_email=? WHERE id=?", "si", array($to, $id)); }
    }
    $m["to"] = $to;
}
list($ok, $msg) = mail_deliver($m);
jout(array("ok" => true, "sent" => $ok, "message" => $msg, "mail" => pack_msg($m), "engine" => mail_engine()));

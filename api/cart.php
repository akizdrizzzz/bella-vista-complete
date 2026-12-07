<?php
// JSON endpoint used by the cart drawer, room modal, extras modal and transport form.
session_start();
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php"; require_once __DIR__ . "/../includes/cart.php";
header("Content-Type: application/json");
function reply($conn, $ok, $err = "", $extra = array()) {
    $s = cart_build($conn);
    echo json_encode(array_merge(array("ok" => $ok, "error" => $err, "count" => $s["count"], "total" => $s["total"], "totalText" => money($s["total"]), "html" => cart_drawer_html($s), "foot" => cart_foot_html($s), "cap" => $s["cap"], "capNote" => $s["cap_note"]), $extra)); exit;
}
$in = $_SERVER["REQUEST_METHOD"] == "POST" ? $_POST : $_GET;
$a = isset($in["action"]) ? $in["action"] : "state";
if ($a == "state") { reply($conn, true); }
if ($a == "availability") {   // which units of a type are free on these dates?
    $tid = (int)$in["type_id"]; $d1 = $in["check_in"]; $d2 = $in["check_out"]; $free = array();
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2) && $d2 > $d1) {
        $c = cart_data();
        $units = db_query($conn, "SELECT id FROM rooms WHERE room_type_id=?", "i", array($tid));
        while ($u = mysqli_fetch_assoc($units)) {
            $held = false; foreach ($c["rooms"] as $r) { if ($r["room_id"] == $u["id"] && $r["in"] < $d2 && $r["out"] > $d1) { $held = true; } }
            if (!$held && room_is_free($conn, (int)$u["id"], $d1, $d2)) { $free[] = (int)$u["id"]; }
        }
    }
    echo json_encode(array("ok" => true, "free" => $free)); exit;
}
if ($_SERVER["REQUEST_METHOD"] != "POST" || !csrf_ok(isset($in["csrf"]) ? $in["csrf"] : "")) { http_response_code(403); echo json_encode(array("ok" => false, "error" => "Session expired. Please refresh the page.")); exit; }
$err = "";
if ($a == "add_room") { $err = cart_add_room($conn, (int)$in["type_id"], (int)$in["room_id"], (string)$in["check_in"], (string)$in["check_out"], (int)$in["guests"]); }
elseif ($a == "add_event") {
    foreach (array("first_name", "last_name", "email", "phone", "address", "special_requests") as $k) { if (isset($in[$k]) && trim((string)$in[$k]) != "") { $_SESSION["bv_guest"][$k] = mb_substr(trim((string)$in[$k]), 0, 250); } }   // carried over to checkout so nothing is typed twice
    $err = cart_add_event($conn, (string)$in["event_start"], (string)$in["event_end"], (int)$in["guests"], (string)$in["event_type"], isset($in["event_type_other"]) ? (string)$in["event_type_other"] : "", isset($in["notes"]) ? (string)$in["notes"] : ""); }
elseif ($a == "add_extra") { $err = cart_add_extra($conn, (int)$in["extra_id"], (int)$in["qty"]); }
elseif ($a == "add_transport") { $err = cart_add_transport($conn, (string)$in["kind"], (int)$in["terminal_id"], (string)$in["date"], (string)$in["time"], (int)$in["pax"], isset($in["trip_no"]) ? (string)$in["trip_no"] : ""); }
elseif ($a == "remove") { cart_remove((string)$in["uid"]); }
elseif ($a == "qty") { cart_set_qty($conn, (string)$in["uid"], (int)$in["qty"]); }
elseif ($a == "clear") { cart_clear(); }
elseif ($a == "agree_terms") { $c0 = cart_build($conn); if ($c0["rooms"] || $c0["event"]) { $_SESSION["terms_ok"] = time(); } else { $err = "Add a room or the Event Hall to your cart first."; } }
else { $err = "Unknown action."; }
reply($conn, $err == "", $err);

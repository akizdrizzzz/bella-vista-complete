<?php include "auth.php";
// Tiny JSON feed for the staff portal: how many guest chats wait for a reply, and who wrote last. Polled every few seconds by assets/js/admin.js.
header("Content-Type: application/json; charset=utf-8"); header("Cache-Control: no-store");
$w = chat_waiting($conn);
$rv = 0; $rq = mysqli_query($conn, "SELECT COUNT(*) FROM reviews WHERE status='Pending'"); if ($rq) { $rr = mysqli_fetch_row($rq); $rv = (int)$rr[0]; }
echo json_encode(array("ok" => true, "messages" => (int)$w["n"], "latest" => $w["latest"], "reviews" => $rv), JSON_UNESCAPED_UNICODE);

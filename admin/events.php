<?php include "auth.php"; require_once "_reservations.php"; require_once __DIR__ . "/_photos.php";
photos_handle($conn, "event", "/admin/events.php");
res_page($conn, "event");

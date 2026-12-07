<?php
// Optional: run this every few minutes so arrivals are checked in on time even when nobody has a staff page open.
//   docker compose exec web php /var/www/html/tools/auto-checkin.php        (or add it to cron)
// A booking is checked in when it is Confirmed, fully paid, its security deposit (if any) is received, and its arrival day / check-in time has come.
if (PHP_SAPI !== "cli") { http_response_code(403); exit("Run this from the command line."); }
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php";
$n = res_auto_checkin_sweep($conn, true);
echo date("Y-m-d H:i:s") . " - " . $n . " booking(s) checked in automatically.\n";

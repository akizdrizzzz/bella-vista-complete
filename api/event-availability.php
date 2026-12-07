<?php
// JSON endpoint for the Event Hall reservation form: is the hall free from start (2:00 PM) to end (12:00 NN)?
// GET /api/event-availability.php?start=2026-11-30&end=2026-12-01
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php";
header("Content-Type: application/json"); header("Cache-Control: no-store");
function out($available, $message, $nights = 0) { echo json_encode(array("available" => $available, "message" => $message, "nights" => $nights)); exit; }
$s = isset($_GET["start"]) ? $_GET["start"] : ""; $e = isset($_GET["end"]) ? $_GET["end"] : "";
$okfmt = function ($d) { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };
if (!$okfmt($s) || !$okfmt($e)) { out(false, "Please choose both a start and an end date."); }
if ($s < date("Y-m-d")) { out(false, "The start date must be today or later."); }
if ($e <= $s) { out(false, "The end date must be after the start date."); }
$eh = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM room_types WHERE name='Event Hall'"));
$hall = $eh ? mysqli_fetch_assoc(db_query($conn, "SELECT id FROM rooms WHERE room_type_id=? ORDER BY id LIMIT 1", "i", array($eh["id"]))) : null;
if (!$hall) { out(false, "The Event Hall is not available for booking right now."); }
$n = (int)round(count_nights($s, $e));
if (room_is_free($conn, (int)$hall["id"], $s, $e)) { out(true, "The Event Hall is available for your dates.", $n); }
out(false, "Sorry, the Event Hall is already booked for some of these dates. Please choose different dates.", $n);

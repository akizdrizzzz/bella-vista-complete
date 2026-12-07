<?php
// Guest reviews: public submit endpoint.
//   POST (csrf, rating, experience_type, guest_name, guest_email, booking_ref?, comment) -> saved as status 'Pending'.
// Nothing a guest sends can approve, feature or edit a review: only the staff portal (admin/reviews.php) does that.
session_start();
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php"; require_once __DIR__ . "/../includes/reviews.php";
header("Content-Type: application/json; charset=utf-8"); header("Cache-Control: no-store");

function rv_out($code, $data) { http_response_code($code); echo json_encode($data); exit; }

if ($_SERVER["REQUEST_METHOD"] != "POST") { header("Allow: POST"); rv_out(405, array("ok" => false, "error" => "Method not allowed.")); }
if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { rv_out(403, array("ok" => false, "error" => "Your session expired. Please refresh the page and try again.")); }

$thanks = function ($name) {
    $parts = preg_split('/\s+/', trim($name));
    $first = $parts && $parts[0] !== "" ? $parts[0] : "friend";
    return "Thank you, " . $first . "! Your review has been received. It will appear on our website once our front desk has had a quick look. We are so glad you shared your experience with us.";
};

// Hidden "website" field that people never see: only bots fill it. Pretend it worked, save nothing.
if (!empty($_POST["website"])) { rv_out(200, array("ok" => true, "message" => $thanks(isset($_POST["guest_name"]) && is_string($_POST["guest_name"]) ? $_POST["guest_name"] : ""))); }

// At most 3 reviews per visitor per hour
$now = time();
$log = isset($_SESSION["rv_log"]) && is_array($_SESSION["rv_log"]) ? $_SESSION["rv_log"] : array();
$_SESSION["rv_log"] = $log = array_values(array_filter($log, function ($t) use ($now) { return $t > $now - 3600; }));
if (count($log) >= 3) { rv_out(429, array("ok" => false, "error" => "You have sent a few reviews just now. Please try again in a little while.")); }

list($errors, $clean) = review_validate($_POST);
if ($errors) { rv_out(422, array("ok" => false, "errors" => $errors)); }

// PHP 8.2 mysqli throws on a failed query; answer with JSON so the website form can show a friendly message
try {
    review_save($conn, $clean);
} catch (Throwable $ex) {
    error_log("reviews api: " . $ex->getMessage());
    rv_out(500, array("ok" => false, "error" => "We could not save your review just now. Please try again in a moment."));
}
$_SESSION["rv_log"][] = $now;
rv_out(200, array("ok" => true, "message" => $thanks($clean["name"])));

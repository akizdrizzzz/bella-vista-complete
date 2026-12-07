<?php
// Guest reviews: public submit endpoint (multipart form: csrf, rating, experience_type, guest_email, booking_ref, comment, review_photo?).
//   1. field checks + a quality check (gibberish is refused)            -> 422 with errors by field
//   2. the booking is verified: reference + email must match one booking in reservations/guests, the booking must be
//      approved / checked_in / checked_out, and it must not be reviewed already                              -> 422
//   3. the optional photo is checked (JPG/PNG/WEBP, 3 MB) and stored in uploads/reviews/
//   4. clean + verified -> saved as 'Approved' (live at once, "Verified Guest" badge). Profanity / links / phone numbers are refused in step 1 (nothing is saved).
//      The written comment is optional (rating only is fine).
// Nothing a guest sends can feature, edit or reply: only the staff portal (admin/reviews.php) does that.
session_start();
require_once __DIR__ . "/../includes/db.php"; require_once __DIR__ . "/../includes/functions.php"; require_once __DIR__ . "/../includes/reviews.php";
header("Content-Type: application/json; charset=utf-8"); header("Cache-Control: no-store");

function rv_out($code, $data) { http_response_code($code); echo json_encode($data); exit; }

if ($_SERVER["REQUEST_METHOD"] != "POST") { header("Allow: POST"); rv_out(405, array("ok" => false, "error" => "Method not allowed.")); }
// a body bigger than post_max_size arrives EMPTY: say so instead of blaming the session
if (empty($_POST) && empty($_FILES) && !empty($_SERVER["CONTENT_LENGTH"])) { rv_out(413, array("ok" => false, "errors" => array("review_photo" => "Your photo is too large. Please choose one under 3 MB."))); }
if (!csrf_ok(isset($_POST["csrf"]) ? $_POST["csrf"] : "")) { rv_out(403, array("ok" => false, "error" => "Your session expired. Please refresh the page and try again.")); }

$thanks = function ($name, $live) {
    $parts = preg_split('/\s+/', trim((string)$name)); $first = $parts && $parts[0] !== "" ? $parts[0] : "friend";
    return $live
        ? "Thank you, " . $first . "! Your review is now live on our website. We are so glad you shared your experience with us."
        : "Thank you, " . $first . "! Your review has been received. Our front desk will take a quick look and it will appear on the website shortly.";
};

// Hidden "website" field that people never see: only bots fill it. Pretend it worked, save nothing.
if (!empty($_POST["website"])) { rv_out(200, array("ok" => true, "message" => $thanks("", true))); }

// At most 3 attempts per visitor per hour
$now = time();
$log = isset($_SESSION["rv_log"]) && is_array($_SESSION["rv_log"]) ? $_SESSION["rv_log"] : array();
$_SESSION["rv_log"] = $log = array_values(array_filter($log, function ($t) use ($now) { return $t > $now - 3600; }));
if (count($log) >= 3) { rv_out(429, array("ok" => false, "error" => "You have sent a few reviews just now. Please try again in a little while.")); }
$_SESSION["rv_log"][] = $now;   // counts every attempt, so the booking reference cannot be guessed here

list($errors, $clean) = review_validate($_POST);
if ($errors) { rv_out(422, array("ok" => false, "errors" => $errors)); }

try {
    // 2. verification against the real booking
    list($booking, $vfield, $vmsg) = review_verify($conn, $clean["ref"], $clean["email"]);
    if (!$booking) { rv_out(422, array("ok" => false, "errors" => array($vfield => $vmsg))); }
    $clean["name"] = $booking["full_name"]; $clean["email"] = $booking["email"];   // saved exactly as on the booking, so the Verified badge always matches

    // 3. profanity was already refused in review_validate(), so every verified review that gets here is published at once
    $status = "Approved";

    // 4. photo, stored only once everything else is fine
    list($photo, $perr) = review_save_photo("review_photo");
    if ($perr !== "") { rv_out(422, array("ok" => false, "errors" => array("review_photo" => $perr))); }

    list($id, $serr) = review_save($conn, $clean, $status, $photo);
    if ($serr === "duplicate") {
        if ($photo !== "") { review_forget_photo($photo); }
        rv_out(422, array("ok" => false, "errors" => array("booking_ref" => "A review has already been submitted for this booking. Thank you!")));
    }
} catch (Throwable $ex) {
    if (!empty($photo)) { review_forget_photo($photo); }
    error_log("reviews api: " . $ex->getMessage());
    rv_out(500, array("ok" => false, "error" => "We could not save your review just now. Please try again in a moment."));
}
rv_out(200, array("ok" => true, "status" => $status, "message" => $thanks($clean["name"], $status === "Approved")));

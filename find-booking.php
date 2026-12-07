<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php"; require_once "includes/reviews.php";
$code = strtoupper(trim($_POST["code"] ?? ($_GET["code"] ?? ""))); $email = trim($_POST["email"] ?? ($_GET["email"] ?? ""));
$errors = array(); $html = null; $searched = false;
if ($_SERVER["REQUEST_METHOD"] == "POST" || ($code != "" && $email != "")) {
    $searched = true;
    if ($_SERVER["REQUEST_METHOD"] == "POST" && !csrf_ok($_POST["csrf"] ?? "")) { $errors["code"] = "Session expired. Please try again."; }
    if ($code == "") { $errors["code"] = $errors["code"] ?? "Please enter your booking reference."; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors["email"] = "Please enter the email you booked with."; }
    // simple brute-force guard: 10 lookups per 10 minutes per visitor
    $_SESSION["fb"] = array_filter($_SESSION["fb"] ?? array(), function ($t) { return $t > time() - 600; });
    if (!$errors && count($_SESSION["fb"]) >= 10) { $errors["code"] = "Too many attempts. Please wait a few minutes."; }
    if (!$errors) { $_SESSION["fb"][] = time(); $html = render_receipt($conn, $code, $email); }
}
// A guest who has just looked up a confirmed booking is invited to review it (form pre-filled from that booking)
$review_prefill = $html ? review_prefill_for_booking($conn, $code, $email) : null;
$page_title = "Find booking"; include "includes/header.php"; ?>
<section class="wrap mid"><div class="narrow" style="margin:0 auto 2rem"><p class="eyebrow">Reservation status</p><h2>Find my <em>booking</em></h2><p class="muted">Enter the booking reference on your receipt (like <b>BV-261118-K7M2X</b>) and the email you booked with.</p>
<form method="post" class="form" novalidate><?= csrf_field() ?><?= field("code", "Booking reference *", $errors, $code, 'placeholder="BV-YYMMDD-XXXXX" autocapitalize="characters" required') ?><?= field("email", "Email *", $errors, $email, 'autocomplete="email" required', "email") ?><button class="btn gold">Find booking</button></form></div>
<?php if ($searched && !$errors && !$html) { ?><div class="bad narrow" style="margin:0 auto">We couldn't find a booking with that reference and email. Please check both and try again.</div><?php } ?>
<?= $html ?>
<?php if (!empty($_SESSION["pb_error"])) { echo '<div class="bad narrow" style="margin:1rem auto 0">' . e($_SESSION["pb_error"]) . '</div>'; unset($_SESSION["pb_error"]); } ?>
<?php if ($html) { echo render_balance_panel($conn, $code, $email); } if (!empty($_GET["paid"])) { ?><div class="ok narrow" style="margin:1rem auto 0;text-align:center">Thank you! We received your payment details. Our front desk will verify them shortly.</div><?php } ?>
<?php if ($review_prefill) { ?><aside class="rvcta noprint"><div><span class="rvcta-stars" aria-hidden="true">★★★★★</span><h3>How was your <em>stay</em>, <?= e(explode(" ", trim($review_prefill["name"]))[0]) ?>?</h3><p>A few words from you help future guests choose us, and help our team keep getting better.</p></div><button type="button" class="btn gold lg" data-review-open>Share your experience</button></aside>
<?php review_dialog($review_prefill); } ?></section>
<?php include "includes/footer.php"; ?>

<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$code = trim($_GET["code"] ?? ""); $email = trim($_GET["email"] ?? "");
$html = $code != "" ? render_receipt($conn, $code, $email, isset($_GET["new"])) : null;
$page_title = "Booking receipt"; include "includes/header.php"; ?>
<section class="wrap mid"><?php if ($html) { ?>
<div class="center noprint" style="margin-bottom:1.6rem"><?php if (isset($_GET["new"])) { ?><div class="successmark">✓</div><p class="eyebrow">Reservation submitted</p><h2>Thank <em>you</em></h2><p class="muted">Keep your booking reference. We will email you once your payment is verified.</p><?php } else { ?><p class="eyebrow">Booking receipt</p><h2>Your <em>reservation</em></h2><?php } ?></div>
<?= $html ?>
<?php } else { ?><div class="center"><p class="eyebrow">Not found</p><h2>Booking not found</h2><p class="muted">Check your booking reference and email, then try again.</p><a class="btn" href="/find-booking.php">Find my booking</a></div><?php } ?></section>
<?php include "includes/footer.php"; ?>

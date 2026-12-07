<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$page_title = "Contact"; include "includes/header.php"; ?>
<section class="wrap narrow"><p class="eyebrow">Get in touch</p><h2>Contact <em>us</em></h2><?php $hp = hotel_profile($conn); $c_mail = trim((string)$hp["email"]); $c_tel = trim((string)$hp["phone"]); $c_addr = trim((string)$hp["address"]);
if ($c_mail != "" || $c_tel != "" || $c_addr != "") { ?><ul class="cinfo">
<?php if ($c_mail != "") { ?><li><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg><span><small>Email</small><a href="mailto:<?= e($c_mail) ?>"><?= e($c_mail) ?></a></span></li><?php } ?>
<?php if ($c_tel != "") { ?><li><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg><span><small>Phone</small><a href="tel:<?= e(preg_replace("/[^0-9+]/", "", $c_tel)) ?>"><?= e($c_tel) ?></a></span></li><?php } ?>
<?php if ($c_addr != "") { ?><li><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg><span><small>Address</small><b><?= e($c_addr) ?></b></span></li><?php } ?>
</ul><?php } ?></section>
<?php include "includes/footer.php"; ?>

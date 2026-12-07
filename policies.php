<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$down = (int)setting($conn, "downpayment_percent", "50"); if ($down < 1 || $down > 100) { $down = 50; }
$rts = array(); $q = mysqli_query($conn, "SELECT * FROM room_types ORDER BY id"); while ($t = mysqli_fetch_assoc($q)) { $rts[] = $t; }
$page_title = "Policies"; include "includes/header.php"; ?>
<section class="pagehero" data-parallax style="--hero:url(<?= bv_hero("policies") ?>)"><div class="ph-in"><p class="eyebrow">Before you book</p><h1>Policies &amp; <em>Terms</em></h1><p>Clear, simple rules so every guest enjoys a peaceful stay.</p></div></section>
<section class="wrap"><div data-reveal><p class="eyebrow">Standard operating policies</p><h2>Check-in &amp; check-out</h2></div>
<div class="pol3" data-stagger><div class="card"><?= ev_icon("calendar", 22) ?><small>Operating days</small><div class="big">Monday to Sunday</div></div><div class="card"><svg class="ico" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg><small>Check-in time</small><div class="big">2:00 PM</div></div><div class="card"><svg class="ico" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg><small>Check-out time</small><div class="big">12:00 NN</div></div></div>
<div class="pol3 feecards" data-stagger><?php foreach ($rts as $t) { $hall = $t["name"] == "Event Hall"; $bc = (int)$t["base_capacity"]; $mc = (int)$t["max_capacity"]; ?>
<div class="card"><h3><?= e($t["name"]) ?></h3><small><?= $mc > $bc ? $bc . "-" . $mc . " guests" : "Up to " . $mc . " guests" ?></small><div class="big"><?= money($t["rate"]) ?> <span>/ night</span></div>
<p class="fee"><?= ev_icon("clock", 15) ?><?= $t["extra_fee"] > 0 ? money($t["extra_fee"]) . " per extra person beyond " . $bc . ", up to " . $mc . ", per night." : "The rate covers up to " . $mc . " guests — no extra person fee." ?></p></div><?php } ?></div></section>
<section class="termsband"><div class="wrap"><div class="tsplit"><div data-reveal><p class="eyebrow">Terms &amp; conditions</p><h2>Please read before checkout</h2><p class="muted">Every reservation is secured with a downpayment (currently <?= $down ?>% online). You agree to these terms at checkout.</p></div>
<div class="tlist" data-stagger><?php foreach (terms_items() as $i => $ti) { ?><details class="titem" <?= $i < 3 ? "open" : "" ?>><summary><span class="tn"><?= $i + 1 ?></span><b><?= e($ti[0]) ?></b><i aria-hidden="true">+</i></summary><p><?= $ti[1] ?></p></details><?php } ?></div></div></div></section>
<?php include "includes/footer.php"; ?>

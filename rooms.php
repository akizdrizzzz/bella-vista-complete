<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$types = array(); $all = array(); $q = mysqli_query($conn, "SELECT * FROM room_types ORDER BY id"); while ($t = mysqli_fetch_assoc($q)) { $all[] = $t; if ($t["name"] != "Event Hall") { $types[] = $t; } }
$page_title = "Rooms & Rates"; include "includes/header.php"; ?>
<section class="pagehero" data-parallax style="--hero:url(<?= bv_hero("rooms") ?>)"><div class="ph-in"><p class="eyebrow">Accommodations</p><h1>Rooms &amp; <em>rates</em></h1><p>Choose a room, set your dates and guests, and add it to your cart. Book several rooms in one reservation.</p></div></section>
<section class="wrap rwrap"><?php if (($_GET["need"] ?? "") == "room") { ?><div class="bad">Your cart has extras but no room yet — choose a room to continue to checkout.</div><?php } ?>
<div class="rowhead" data-reveal><div><p class="eyebrow">Step 1 · Choose your room</p><h2>Select your room</h2><p class="muted">Add one or more rooms to your cart. Prices update with your dates and number of guests.</p></div><div class="chipinfo"><span>Check-in <b>2:00 PM</b></span><span>Check-out <b>12:00 NN</b></span></div></div>
<div class="grid roomgrid" data-stagger><?php room_cards($conn, $types); ?></div>
<div class="ratewrap" data-reveal><p class="eyebrow">At a glance</p><h2>Rate <em>table</em></h2>
<div class="ratecard"><table class="ratetable2"><thead><tr><th>Room type</th><th>Rooms</th><th>Capacity</th><th>Rate per night</th><th>Extra person fee</th></tr></thead><tbody>
<?php foreach ($all as $t) { $hall = $t["name"] == "Event Hall"; $units = type_units($conn, $t["id"]); $bc = (int)$t["base_capacity"]; $mc = (int)$t["max_capacity"];
    $cap = room_capacity_label($t);
    $fee = $t["extra_fee"] > 0 ? money($t["extra_fee"]) . " per guest beyond " . $bc . " (max " . $mc . ")" : "Rate covers up to " . $mc; ?>
<tr><td data-l="Room type"><b><?= e($t["name"]) ?></b><?php if ($hall) { ?> <a class="pillink" href="/events.php">Events page</a><?php } ?></td><td data-l="Rooms"><?= e(implode(", ", array_map(function ($u) { return $u["room_name"]; }, $units))) ?></td><td data-l="Capacity"><?= e($cap) ?></td><td data-l="Rate per night"><b class="rate"><?= money($t["rate"]) ?></b></td><td data-l="Extra person fee"><?= e($fee) ?></td></tr>
<?php } ?></tbody></table></div>
<p class="muted" style="margin-top:1rem">Want to add a massage, breakfast or a late check-out? <a href="/extras.php" style="color:var(--ochre);font-weight:700">Browse extras →</a></p></div></section>
<?php room_dialog(); include "includes/footer.php"; ?>

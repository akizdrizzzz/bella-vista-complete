<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$cat_label = array("Spa & Wellness" => "Spa & Wellness", "Food & Dining" => "Food & Dining", "Celebration Setup" => "Special Setups", "Stay Upgrades" => "Stay Upgrades");
// The nine add-ons, in display order. Picture and description come from the database (editable in Admin > Extras).
$order = array("Hilot Massage", "Breakfast Buffet", "Late Check-out", "Anniversary/Birthday Room Decoration", "Romantic Candlelight Dinner", "Boodle Fight Feast");
$list = array(); $q = mysqli_query($conn, "SELECT * FROM extras WHERE category<>'Transfers & Pickup' AND active=1 ORDER BY id");
while ($x = mysqli_fetch_assoc($q)) { $x["cat"] = isset($cat_label[$x["category"]]) ? $cat_label[$x["category"]] : $x["category"]; $list[] = $x; }
usort($list, function ($a, $b) use ($order) { $ia = array_search($a["name"], $order); $ib = array_search($b["name"], $order); $ia = $ia === false ? 99 : $ia; $ib = $ib === false ? 99 : $ib; return $ia <=> $ib; });
$list = array_slice($list, 0, 9);
$cats = array(); foreach ($cat_label as $c) { foreach ($list as $x) { if ($x["cat"] == $c) { $cats[] = $c; break; } } }
$room_cap = cart_room_cap($conn);
$page_title = "Extras & Add-ons"; include "includes/header.php"; ?>
<section class="pagehero" data-parallax style="--hero:url(<?= bv_hero("extras") ?>)"><div class="ph-in"><p class="eyebrow">Extras</p><h1>Enhance your <em>stay</em></h1><p>Spa treatments, breakfast, a romantic dinner, a celebration setup or a later check-out — added to the same cart as your room.</p></div></section>
<section class="wrap xwrap"><div class="center" data-reveal><p class="eyebrow">Step 2 · Optional extras</p><h2>Add something special</h2><p class="muted">Our front desk will contact you to schedule each extra with your stay.</p></div>
<div class="filters center"><button type="button" class="on" data-cat="all">All services</button><?php foreach ($cats as $c) { echo '<button type="button" data-cat="' . e($c) . '">' . e($c) . '</button>'; } ?><a class="fpill" href="/transport.php">Transfers &amp; Pickup</a></div>
<?php if ($room_cap < 1) { ?><div class="xnotice" data-reveal><p><b>Extras are added to a room stay.</b> Choose your room first, then come back to add them.</p><a class="btn" href="/rooms.php">Choose a room</a></div><?php } ?>
<div class="grid xg3" data-stagger><?php foreach ($list as $x) { extra_card($x, $room_cap); } ?></div>
<div class="flow3" data-reveal><?php foreach (array(array("1", "Add to your cart", "Pick an extra and add it next to your room."), array("2", "We schedule it", "The front desk contacts you to set the date and time."), array("3", "Enjoy your stay", "Relax — everything is ready when you arrive.")) as $st) { ?><div><span><?= $st[0] ?></span><h4><?= e($st[1]) ?></h4><p class="muted"><?= e($st[2]) ?></p></div><?php } ?></div></section>
<?php extras_dialog(); include "includes/footer.php"; ?>

<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$page_title = "Transport"; include "includes/header.php";
$terminals = transport_terminals($conn);
$cards = array(
    "arrival" => array("title" => "Arrival pickup", "img" => "transfer-arrival.jpg", "alt" => "Hotel van arriving at Bella Vista", "loc" => "Pickup terminal", "desc" => "We meet you at your bus terminal, port or airport and bring you to Bella Vista."),
    "departure" => array("title" => "Departure drop-off", "img" => "transfer-departure.jpg", "alt" => "Scenic mountain road leaving Bella Vista", "loc" => "Drop-off terminal", "desc" => "After check-out, we take you from Bella Vista to your terminal, port or airport."));
$how = array(
    array("1", "Choose your terminal", "Pick where we meet you or drop you off. Every terminal has one fixed rate, the same for pickups and drop-offs."),
    array("2", "Add to your cart", "Set the date, time and number of passengers. The fee is added to the same cart and total as your room."),
    array("3", "We confirm your ride", "Our front desk confirms the transfer and the driver meets you at the terminal."));
$today = date("Y-m-d"); ?>
<section class="pagehero thero" data-parallax style="--hero:url(<?= bv_hero("transport") ?>)"><div class="ph-in"><p class="eyebrow">Transport</p><h1>Pickups &amp; <em>drop-offs</em></h1><p>Add a transfer to the same cart as your room. Every terminal has a fixed rate, so you see the price before you book.</p></div></section>
<section class="wrap twrap">
<div class="thead center" data-reveal><p class="eyebrow">Step 2 · Enhance your stay</p><h2>Choose a transfer</h2>
<p class="tnote">Transfers are booked together with a room reservation. The fixed rate for your terminal is added to your reservation total and downpayment.</p></div>
<div class="tgrid" data-stagger><?php foreach ($cards as $k => $c) { ?>
<form class="card tcard2 tform form" data-kind="<?= $k ?>" novalidate>
<div class="timg"><img src="/assets/images/<?= e($c["img"]) ?>" alt="<?= e($c["alt"]) ?>" loading="lazy"><div class="tcap"><div><h3><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17h18M5 17V9l2-4h10l2 4v8M7 13h.01M17 13h.01"/></svg><?= e($c["title"]) ?></h3><p><?= e($c["desc"]) ?></p></div><button type="button" class="tgo" aria-expanded="false" aria-label="Request: <?= e($c["title"]) ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button></div></div>
<div class="tpanel"><div class="tpanel-in"><div class="tbody"><label class="field"><span><?= e($c["loc"]) ?> <i>*</i></span><select name="terminal_id" required><option value="" data-price="">Choose a terminal</option><?php foreach ($terminals as $tm) { ?><option value="<?= (int)$tm["id"] ?>" data-price="<?= e(money($tm["price"])) ?>"><?= e($tm["name"]) ?> · <?= e(money($tm["price"])) ?></option><?php } ?></select></label>
<div class="two"><label class="field"><span>Date <i>*</i></span><input type="date" name="date" required min="<?= e($today) ?>"></label><label class="field"><span>Time <i>*</i></span><input type="time" name="time" required></label></div>
<div class="two tpax"><label class="field"><span>Flight/bus/trip no. <em>(optional)</em></span><input name="trip_no" maxlength="40" placeholder="e.g. 5J 563"></label>
<div class="field"><span>Passengers</span><div class="stepper"><button type="button" data-d="-1" aria-label="Fewer passengers">−</button><input name="pax" type="number" min="1" max="15" value="1" readonly aria-label="Passengers"><button type="button" data-d="1" aria-label="More passengers">+</button></div></div></div>
<div class="merr" style="display:none"></div></div>
<div class="tfoot"><div class="tfee"><small>Fixed rate</small><b data-fee>Choose a terminal</b></div><button class="btn" type="submit">＋ Add to cart</button></div></div></div></form>
<?php } ?></div>
<div class="thow" data-reveal><div class="center"><p class="eyebrow">How it works</p><h2>One fixed price, confirmed by a person</h2></div>
<div class="hgrid"><?php foreach ($how as $h) { ?><div class="hcard"><span class="hnum"><?= $h[0] ?></span><h4><?= e($h[1]) ?></h4><p class="muted"><?= e($h[2]) ?></p></div><?php } ?></div></div>
</section>
<?php include "includes/footer.php"; ?>

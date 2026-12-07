<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
// Photos in the masonry: array(file name in assets/images, caption, shape). Shape: t = tall, w = wide, s = square. Add or remove lines freely.
$pics = array(array("hotel-sunset.jpg", "The resort at sunset", "w"), array("pool.jpg", "The pool", "w"), array("outside_venue.jpg", "Garden venue", "t"), array("hotel_gallery1.jpg", "Infinity pool view", "t"),
    array("lobby.jpg", "Lobby", "w"), array("room-a-1.jpg", "Standard Room", "w"), array("front.jpg", "The entrance", "t"), array("fr3-1.jpg", "Family Room", "w"),
    array("function_hall1.jpg", "Event Hall", "w"), array("hotel_gallery3.jpg", "Grand hall", "w"), array("couples-spa.jpg", "Spa with a view", "s"), array("restau.jpg", "Dining", "w"),
    array("outside_view.jpg", "Garden at night", "t"), array("hotel-aerial.jpg", "Cliffside grounds", "w"), array("room-b-1.jpg", "Standard Room B", "w"), array("candlelight-dinner.jpg", "Candlelight dinner", "s"),
    array("room-c-1.jpg", "Standard Room C", "w"), array("event-debut.jpg", "Debut celebration", "w"), array("celebration-setup.jpg", "Celebration setup", "s"), array("breakfast-buffet.jpg", "Breakfast buffet", "s"));
$page_title = "Gallery"; include "includes/header.php"; ?>
<section class="pagehero" data-parallax style="--hero:url(<?= bv_hero("gallery") ?>)"><div class="ph-in"><p class="eyebrow">Photo gallery</p><h1>Moments at <em>Bella Vista</em></h1><p>Rooms, pool, event hall and garden setups. Tap a photo to enlarge.</p></div></section>
<section class="wrap"><div class="masonry"><?php foreach ($pics as $p) { ?><figure class="m-<?= e($p[2]) ?>" data-reveal><img src="/assets/images/<?= e($p[0]) ?>" alt="<?= e($p[1]) ?>" loading="lazy"><figcaption><?= e($p[1]) ?></figcaption></figure><?php } ?></div></section>
<div class="lightbox" id="lightbox"><img src="" alt=""><p></p></div>
<?php include "includes/footer.php"; ?>

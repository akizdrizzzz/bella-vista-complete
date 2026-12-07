<?php
// HOME PAGE — one continuous scroll: Hero → About/Our Story → Event Hall → Step 1 Rooms → Step 2 Extras → Gallery → Guest reviews → FAQ → Footer
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php"; require_once "includes/reviews.php";

$all = array(); $q = mysqli_query($conn, "SELECT * FROM room_types ORDER BY id"); while ($t = mysqli_fetch_assoc($q)) { $all[] = $t; }
$rooms = array_values(array_filter($all, function ($t) { return $t["name"] != "Event Hall"; }));
$eh = null; foreach ($all as $t) { if ($t["name"] == "Event Hall") { $eh = $t; } }
$std = $rooms ? $rooms[0] : null; $fam = count($rooms) > 1 ? $rooms[1] : null;
$cnt = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n FROM rooms r JOIN room_types t ON r.room_type_id=t.id WHERE t.name<>'Event Hall'"));
$room_count = (int)$cnt["n"];
$down = (int)setting($conn, "downpayment_percent", "50"); if ($down < 1 || $down > 100) { $down = 50; }

// Pictures for the gallery strip: array(file name in assets/images, caption). Add or remove lines to change it.
$glimpse = array(array("room-a-1", "Standard Room"), array("pool", "Pool"), array("fr3-1", "Family Room"), array("lobby", "Lobby"), array("restau", "Dining"),
    array("function_hall1", "Event Hall"), array("couples-spa", "Spa"), array("outside_venue", "Garden venue"), array("hotel-sunset", "Sunset view"));

// FAQ: question => answer (rates come from the database, so they stay correct when you edit them in Admin)
$faq = array(
    "What time is check-in and check-out?" => "Check-in is at 2:00 PM and check-out is at 12:00 NN. Need more time? Add Late Check-out (until 3:00 PM) from the extras, subject to availability.",
    "How are extra guests charged?" => ($std ? $std["name"] . " fits " . (int)$std["base_capacity"] . " guests (up to " . (int)$std["max_capacity"] . "); each extra guest adds " . money($std["extra_fee"]) . " per night. " : "") . ($fam ? $fam["name"] . " hosts up to " . (int)$fam["max_capacity"] . " guests with no extra fee. " : "") . ($eh ? "The Event Hall includes " . (int)$eh["base_capacity"] . " guests, then " . money($eh["extra_fee"]) . " per guest up to " . (int)$eh["max_capacity"] . "." : ""),
    "How does the cart work?" => "Add rooms, extras and transport requests to your cart as you scroll. The CART button at the top shows your running total; open it to review everything, then continue to checkout.",
    "How much do I pay now?" => "A " . $down . "% downpayment secures your booking, or you can pay in full. Send it by GCash, Maya or bank transfer, then enter the reference number at checkout. The balance is settled at check-in.",
    "Can I cancel?" => "Cancelling less than 3 days before check-in is non-refundable. Cancellations made 3 days or more before check-in are handled by our front desk. See the full policies for details.",
    "How do I reserve the Event Hall?" => "Open the Events page, choose your start and end dates, number of guests and event type, fill in the guest details and submit. The whole form is on one page, so you never have to jump around.",
);

// Guest reviews (approved only): average + the cards shown in the Reviews section
$rv_stats = review_stats($conn); $rv_dist = review_distribution($conn); $rv_max = max(1, max($rv_dist)); $rv_list = review_public_list($conn, 100); $rv_visible = 6; $rv_by = array(5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0); foreach ($rv_list as $x) { $rv_by[(int)$x["rating"]]++; }

$page_title = ""; include "includes/header.php"; ?>

<!-- 1 · HERO: sunset photo, the title loops BEHIND the hotel (cut-out layer on top), then everything blends into forest green as you scroll -->
<section class="hero4" id="top" data-hero><div class="h4-stick" data-h4-stick>
<img class="h4-bg" src="<?= bv_hero("home") ?>" alt="" fetchpriority="high">
<div class="h4-marquee" aria-hidden="true" data-h4-marquee><div class="h4-track" data-h4-track><?php for ($i = 0; $i < 4; $i++) { ?><span>Bella Vista Hotel &amp; Events</span><?php } ?></div></div>
<img class="h4-cut" src="/assets/images/hotel-cutout.webp" alt="Bella Vista Hotel seen from above at sunset">
<div class="h4-shade" data-h4-shade><div class="h4-tint" data-h4-tint></div><div class="h4-sweep" data-h4-sweep></div></div>
<div class="h4-center" data-h4-center><h1>Bella Vista Hotel &amp; Events Place</h1><p>An eco-chic boutique hotel and events destination at the foothills of the mountains.</p></div>
<a class="scrollhint" href="#intro">SCROLL <span aria-hidden="true">↓</span></a></div></section>
<section class="intro" id="intro"><div class="wrap"><div class="hero2-cols"><p class="hero2-tag rv">We believe a stay is more than a room. It is <em>rest</em>, warm hospitality and moments worth remembering.</p>
<div class="hero2-about rv d2"><p class="eyebrow">About us</p><p>Bella Vista Hotel &amp; Events Place is a premier eco-chic boutique hotel and events destination nestled at the scenic foothills of the mountains. It offers a tranquil, elegant and exclusive retreat for families, tourists and corporate clients looking for a peaceful sanctuary away from the hustle and bustle of the city.</p>
<div class="hero2-acts"><a class="btn gold lg" href="#rooms">Reserve a room →</a><a class="btn dark lg" href="/events.php">Plan an event</a></div></div></div></div></section>

<!-- 2 · ABOUT US & OUR STORY -->
<section class="story" id="about"><div class="wrap"><div class="story-grid">
<div class="rv"><p class="eyebrow">Our story</p><h2>From a family resthouse to a boutique retreat</h2>
<p>Established in 2021, Bella Vista began as an exclusive family-owned resthouse. Due to growing demand for intimate celebrations and restful getaways, it was expanded and transformed into a boutique hotel and events venue. Today, it is celebrated for its warm Filipino hospitality, picturesque views and top-tier service for both accommodations and special events.</p>
<div class="mile"><div><?= ev_icon("check", 20) ?><b>Est. 2021</b><small>Family-owned roots</small></div><div><?= ev_icon("users", 20) ?><b><?= $room_count ?> rooms</b><small>Standard &amp; Family</small></div><div><?= ev_icon("calendar", 20) ?><b>Mon–Sun</b><small>Open every day</small></div></div>
<a class="btn2" href="/about.php">Our story →</a></div>
<div class="mosaic"><div class="col"><img class="tall rv d1" src="/assets/images/hotel-aerial.jpg" alt="The pool at Bella Vista" loading="lazy"><img class="wide rv d3" src="/assets/images/restau.jpg" alt="Dining hall" loading="lazy"></div>
<div class="col"><img class="sq rv d2" src="/assets/images/hotel_gallery1.jpg" alt="Infinity pool view" loading="lazy"><img class="port rv d4" src="/assets/images/lobby.jpg" alt="Hotel lobby" loading="lazy"></div></div>
</div></div></section>

<!-- 3 · EVENT HALL BANNER -->
<?php if ($eh) { ?>
<section id="events"><div class="wrap"><div class="evbanner rv">
<img src="<?= e(photo_url($eh["image"])) ?>" alt="The Event Hall" loading="lazy">
<div class="in"><p class="eyebrow">Events · Reserved separately</p><h2>Celebrate in the Event Hall</h2><p class="lead">The venue for celebrations and gatherings, up to <?= (int)$eh["max_capacity"] ?> guests.</p>
<div class="stat4"><div><b><?= money($eh["rate"]) ?></b><span>per night</span></div><div><b><?= (int)$eh["base_capacity"] ?> pax</b><span>included in the rate</span></div><div><b><?= (int)$eh["max_capacity"] ?> pax</b><span>maximum capacity</span></div><div><b><?= money($eh["extra_fee"]) ?></b><span>per guest beyond <?= (int)$eh["base_capacity"] ?></span></div></div>
<a class="btn gold lg" href="/events.php#reserve">Reserve the Event Hall →</a></div>
</div></div></section>
<?php } ?>

<!-- 4 · STEP 1: SELECT YOUR ROOM -->
<section id="rooms"><div class="wrap">
<div class="rowhead rv"><div><p class="eyebrow">Step 1 · Choose your room</p><h2>Rooms &amp; <em>rates</em></h2><p class="muted">Add one or more rooms to your cart. Prices update automatically with your dates and number of guests.</p></div>
<div class="chipinfo"><span>Check-in <b>2:00 PM</b></span><span>Check-out <b>12:00 NN</b></span></div></div>
<div class="grid stagger" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))"><?php room_cards($conn, $rooms); ?></div>
</div></section>

<!-- 5 · STEP 2: OPTIONAL EXTRAS -->
<section class="step2" id="extras"><div class="wrap">
<div class="sec-c rv"><p class="eyebrow">Step 2 · Optional extras</p><h2>Add something <em>special</em></h2><p class="muted">Add a massage, breakfast, a romantic setup or a late check-out. Tap a card to add it to your cart.</p></div>
<div class="stagger"><?php extras_section($conn, 6); ?></div>
<p class="more-link rv"><a class="btn2" href="/extras.php">All extra services →</a></p>
</div></section>

<!-- 6 · PHOTO GALLERY -->
<section class="gl" id="gallery"><div class="wrap" style="padding-bottom:1rem"><div class="gl-head rv"><div><p class="eyebrow">Photo gallery</p><h2>Moments at <em>Bella Vista</em></h2></div>
<div class="gl-arrows"><button type="button" id="glPrev" aria-label="Previous photos">‹</button><button type="button" id="glNext" aria-label="Next photos">›</button></div></div></div>
<div class="gl-track rv" id="glTrack"><?php foreach ($glimpse as $g) { ?><figure><img src="/assets/images/<?= e($g[0]) ?>.jpg" alt="<?= e($g[1]) ?>" loading="lazy"><figcaption><?= e($g[1]) ?></figcaption></figure><?php } ?></div>
</section>

<!-- 7 · GUEST REVIEWS -->
<section class="rev" id="reviews"><div class="wrap revwrap">
<div class="rev-head rv"><p class="eyebrow">Guest reviews</p><h2>Kind words from <em>our guests</em></h2></div>
<div class="gwrap rv"><aside class="gbox"><h3>Guest reviews</h3>
<div class="gbtns"><button type="button" class="gbtn" data-review-open>Write a review</button></div>
<?php if ($rv_stats["count"] > 0) { ?><div class="gscore"><b><?= e(number_format($rv_stats["avg"], 1)) ?></b><?= review_stars($rv_stats["avg"], "lg") ?></div>
<a class="gcount" href="#guestlist"><?= (int)$rv_stats["count"] ?> guest review<?= $rv_stats["count"] == 1 ? "" : "s" ?></a><?php } else { ?><p class="gsum">Our first guest stories are on their way.</p><?php } ?>
<?php if ($rv_list) { ?><div class="sfilter" id="starFilter" role="group" aria-label="Filter reviews by stars"><button type="button" class="on" data-stars="all" aria-pressed="true">All <em><?= count($rv_list) ?></em></button><?php foreach ($rv_by as $n => $c) { ?><button type="button" data-stars="<?= $n ?>" aria-pressed="false"<?= $c ? "" : ' class="zero"' ?>><?= $n ?> ★ <em><?= (int)$c ?></em></button><?php } ?></div><?php } ?>
<p class="gsum">Eco-chic boutique hotel and events place at the foothills of the mountains, with elegant rooms, an infinity pool, a spa and a grand event hall. <span>- Bella Vista</span></p>
</aside>
<div class="glist" id="guestlist" tabindex="0" aria-label="Guest reviews, scroll to read more"><?php if (!$rv_list) { ?><div class="rev-empty"><h3>Be the first to share</h3><p class="muted">Stayed, celebrated or relaxed with us? Tell future guests what it was really like.</p></div><?php }
foreach ($rv_list as $n => $rv) { $long = mb_strlen($rv["comment"]) > 260; $has_c = trim((string)$rv["comment"]) !== ""; $pu = review_photo_url($rv["photo"]); ?>
<article class="rcard<?= $rv["is_featured"] ? " feat" : "" ?>" data-rating="<?= (int)$rv["rating"] ?>">
<div class="rtop"><span class="rav" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span><span class="rwho"><b><?= e(review_display_name($rv["guest_name"])) ?></b><small><?= e(date_nice($rv["created_at"])) ?></small></span><?php if ($rv["is_featured"]) { ?><span class="rfeat">★ Featured</span><?php } ?><span class="rtag"><?= e($rv["experience_type"]) ?></span></div>
<?= review_stars($rv["rating"], "g") ?>
<?php if ($has_c) { ?><div class="rbub"><blockquote class="rq"><?= e($rv["comment"]) ?></blockquote><?php if ($long) { ?><button type="button" class="link rexp">Read more</button><?php } ?></div><?php } ?>
<?php if ($pu != "") { ?><a class="rphoto" href="<?= e($pu) ?>" data-cap="<?= e(review_display_name($rv["guest_name"])) ?>"><img src="<?= e($pu) ?>" alt="Photo shared by <?= e(review_display_name($rv["guest_name"])) ?>" loading="lazy"></a><?php } ?>
<?php if (trim((string)$rv["admin_reply"]) != "") { ?><div class="rreply"><b>Reply from Bella Vista</b><?php if ($rv["replied_at"]) { ?><small><?= e(date_nice($rv["replied_at"])) ?></small><?php } ?><p><?= nl2br(e($rv["admin_reply"])) ?></p></div><?php } ?>
</article>
<?php } ?><div class="rev-empty" id="rvNone" hidden><h3>No <b>5 stars</b> reviews yet</h3><p class="muted">Try another rating.</p></div></div></div>
</div></section>

<!-- 8 · FAQ -->
<section class="faq" id="faq"><div class="wrap"><div class="faq-grid">
<div class="rv"><p class="eyebrow">Good to know</p><h2>Frequently asked questions</h2><p class="muted">Still unsure? <a href="/policies.php">Read our policies</a>.</p></div>
<div class="faq-list rv d2"><?php foreach ($faq as $qs => $an) { ?><details name="faq"><summary><?= e($qs) ?></summary><p><?= e($an) ?></p></details><?php } ?></div>
</div></div></section>

<div class="lightbox" id="lightbox"><img src="" alt=""><p></p></div>
<?php room_dialog(); extras_dialog(); review_dialog(); include "includes/footer.php"; ?>

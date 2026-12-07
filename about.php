<?php
session_start();
require_once "includes/db.php"; require_once "includes/functions.php"; require_once "includes/cart.php"; require_once "includes/ui.php";
$cnt = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n FROM rooms r JOIN room_types t ON r.room_type_id=t.id WHERE t.name<>'Event Hall'")); $room_count = (int)$cnt["n"];
$eh = mysqli_fetch_assoc(mysqli_query($conn, "SELECT max_capacity FROM room_types WHERE name='Event Hall'")); $hall_cap = $eh ? (int)$eh["max_capacity"] : 40;
$page_title = "About"; include "includes/header.php"; ?>
<section class="pagehero" data-parallax style="--hero:url(<?= bv_hero("about") ?>)"><div class="ph-in"><p class="eyebrow">About us</p><h1>A peaceful sanctuary at the <em>foothills</em></h1><p>Eco-chic, elegant and exclusive — made for families, tourists and corporate clients.</p></div></section>
<section class="wrap"><div class="split2"><div class="s2img" data-reveal><img src="/assets/images/front.jpg" alt="Garden entrance of Bella Vista at night" loading="lazy"></div>
<div data-reveal><p class="eyebrow">Who we are</p><h2>About Bella Vista</h2><p>Bella Vista Hotel &amp; Events Place is a premier eco-chic boutique hotel and events destination nestled at the scenic foothills of the mountains. It offers a tranquil, elegant and exclusive retreat for families, tourists and corporate clients looking for a peaceful sanctuary away from the hustle and bustle of the city.</p>
<div class="hl3"><div><?= ev_icon("check", 20) ?><b>Warm Filipino hospitality</b></div><div><svg class="ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 20l6.5-11 4 6.5 2.5-4L22 20z"/><circle cx="17.5" cy="5.5" r="1.6"/></svg><b>Picturesque views</b></div><div><?= ev_icon("users", 20) ?><b>Top-tier service</b></div></div></div></div>
<div class="timeband" data-reveal><div class="tl"><p class="eyebrow">Our story</p><h2>From a family resthouse to a <em>boutique retreat</em></h2>
<ol class="timeline"><li><span class="dot"></span><b>Established in 2021</b><p>Bella Vista began as an exclusive family-owned resthouse for intimate celebrations and restful getaways.</p></li>
<li><span class="dot"></span><b>Growth</b><p>Growing demand for celebrations and getaways led us to expand into a boutique hotel and events venue.</p></li>
<li><span class="dot"></span><b>Today</b><p>Expanded into a hotel and events place, celebrated for warm Filipino hospitality and picturesque views.</p></li></ol></div></div>
<div class="facts" data-reveal><div class="fact"><b>2021</b><span>Established</span></div><div class="fact"><b><?= $room_count ?></b><span>Guest rooms</span></div><div class="fact"><b><?= $hall_cap ?></b><span>Event hall capacity</span></div><div class="fact"><b>7 days</b><span>Open Monday to Sunday</span></div></div>
<div class="cta2 center" data-reveal><h2>Come stay with us</h2><p class="muted">Reserve a room or plan your celebration in the Event Hall.</p><div class="ctarow"><a class="btn" href="/rooms.php">See rooms →</a><a class="btn3" href="/events.php">Event Hall</a></div></div></section>
<?php include "includes/footer.php"; ?>

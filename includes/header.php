<?php if (session_status() == PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . "/db.php"; require_once __DIR__ . "/functions.php"; require_once __DIR__ . "/cart.php"; require_once __DIR__ . "/ui.php";
$is_admin = strpos($_SERVER["SCRIPT_NAME"], "/admin/") !== false;
$cs = cart_build($conn);
$here = basename($_SERVER["SCRIPT_NAME"], ".php"); $nav_here = $here;   // the reservation page keeps "Events" highlighted
$nav = array("events" => array("Events", "/events.php"), "rooms" => array("Rooms", "/rooms.php"), "extras" => array("Extras", "/extras.php"), "transport" => array("Transport", "/transport.php"), "gallery" => array("Gallery", "/gallery.php"), "reviews" => array("Reviews", "/index.php#reviews"), "about" => array("About", "/about.php"), "policies" => array("Policies", "/policies.php"));
$home = ($here == "index");   // on the home page the menu scrolls to sections instead of opening new pages
if ($home) { $nav["events"][1] = "#events"; $nav["rooms"][1] = "#rooms"; $nav["extras"][1] = "#extras"; $nav["gallery"][1] = "#gallery"; $nav["reviews"][1] = "#reviews"; $nav["about"][1] = "#about"; }
$page_title = isset($page_title) ? $page_title . " · Bella Vista Hotel & Events Place" : "Bella Vista Hotel & Events Place";
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title) ?></title><meta name="csrf" content="<?= csrf_token() ?>"><?= bv_head_tags() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script>document.documentElement.className += " js";</script>
<link rel="stylesheet" href="/assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/style.css") ?>"><?php if (!$is_admin) { ?><link rel="stylesheet" href="/assets/css/theme.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/theme.css") ?>"><?php } ?><link rel="stylesheet" href="/assets/css/dark.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/dark.css") ?>"></head><body class="<?= $is_admin ? "admin" : "pg-" . e($here) ?>">
<div class="progress" id="progress" aria-hidden="true"></div>
<header class="nav"><a class="brand" href="/index.php"><span class="mark"><?= bv_logo(46) ?></span><span class="bt"><b>Bella Vista</b><small>HOTEL &amp; EVENTS PLACE</small></span></a>
<nav class="links" aria-label="Main"><?php foreach ($nav as $k => $n) { echo '<a href="' . $n[1] . '" data-nav="' . $k . '"' . ($nav_here == $k && !$home ? ' class="on"' : '') . '>' . $n[0] . '</a>'; } ?></nav>
<div class="right"><?= bv_theme_btn() ?><a href="/find-booking.php" class="find"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg><span>Find booking</span></a>
<button type="button" class="cartpill" id="cartBtn" aria-haspopup="dialog" aria-controls="cartDrawer"><span class="bag"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg><i class="cnt" id="cartCount"><?= (int)$cs["count"] ?></i></span><span class="ct"><small>CART</small><b id="cartTotal"><?= money($cs["total"]) ?></b></span></button>
<button type="button" class="burger" id="burger" aria-label="Menu" aria-expanded="false"><span></span><span></span><span></span></button></div></header>
<div class="mnav" id="mnav"><?php foreach ($nav as $n) { echo '<a href="' . $n[1] . '">' . $n[0] . '</a>'; } ?><a href="/find-booking.php">Find booking</a></div>

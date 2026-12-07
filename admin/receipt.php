<?php include "auth.php"; require_once __DIR__ . "/../includes/ui.php";
// Staff print view of a booking receipt (same layout the guest sees, footer says "Printed ... by staff"). Opened from the reservation drawer.
$id = (int)get("id");
$b = mysqli_fetch_assoc(db_query($conn, "SELECT r.booking_code, g.email FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.id=?", "i", array($id)));
$html = $b ? render_receipt($conn, $b["booking_code"], $b["email"], false, "staff") : null;
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Receipt <?= $b ? e($b["booking_code"]) : "" ?> · Bella Vista</title><?= bv_head_tags() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/style.css") ?>"><link rel="stylesheet" href="/assets/css/dark.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/dark.css") ?>">
<style>body{padding:1.5rem 1rem}</style></head><body>
<?= $html ? $html : '<div class="rcwrap"><div class="receipt"><div class="rc-head"><h2>Bella Vista</h2><p>Reservation receipt</p></div><p class="rc-text center" style="margin-top:1.2rem">That reservation was not found.</p></div></div>' ?>
</body></html>

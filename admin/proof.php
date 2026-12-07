<?php include "auth.php";
// Only logged-in admins can see uploaded payment screenshots
$tbl = "payments"; $col = "proof_file"; $key = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
if (isset($_GET["bp"])) { $tbl = "pending_payments"; $key = (int)$_GET["bp"]; }          // online balance payment waiting for verification
elseif (isset($_GET["dep"])) { $tbl = "reservations"; $col = "deposit_photo"; $key = (int)$_GET["dep"]; }   // photo kept with a deposit deduction
$p = mysqli_fetch_assoc(db_query($conn, "SELECT $col AS proof_file FROM $tbl WHERE id=?", "i", array($key)));
if (!$p || $p["proof_file"] == "") { die("No image."); }
$path = "/var/www/uploads/" . basename($p["proof_file"]);
if (!file_exists($path)) { die("File missing."); }
$info = getimagesize($path); header("Content-Type: " . $info["mime"]); readfile($path);

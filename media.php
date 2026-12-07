<?php
// Serves pictures that live outside the public folder: photos staff uploaded from the admin portal (u_...) and guests' review photos (rev_...).
require_once __DIR__ . "/includes/functions.php";
$f = $_GET["f"] ?? "";
if (preg_match('/^u_[a-f0-9]{16}\.(jpg|png|webp)$/', $f)) { $path = upload_dir() . "/site/" . $f; }
elseif (preg_match('/^rev_[a-f0-9]{17}\.(jpg|png|webp)$/', $f)) { $path = upload_dir() . "/reviews/" . $f; }
else { http_response_code(404); exit; }
if (!is_file($path)) { http_response_code(404); exit; }
$types = array("jpg" => "image/jpeg", "png" => "image/png", "webp" => "image/webp");
header("Content-Type: " . $types[pathinfo($f, PATHINFO_EXTENSION)]);
header("Cache-Control: public, max-age=31536000, immutable");   // the name changes whenever the picture changes
header("X-Content-Type-Options: nosniff");
header("Content-Length: " . filesize($path));
readfile($path);

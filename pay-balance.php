<?php
// A guest pays the remaining balance (and the security deposit, if one is still due) online.
// Nothing is checked in here: the payment waits in `pending_payments` until the front desk verifies it (Admin > Reservations).
session_start();
require_once "includes/db.php"; require_once "includes/functions.php";
$code = strtoupper(trim($_POST["code"] ?? "")); $email = trim($_POST["email"] ?? "");
$back = "/find-booking.php?code=" . urlencode($code) . "&email=" . urlencode($email);
function pb_fail($back, $msg) { $_SESSION["pb_error"] = $msg; header("Location: " . $back); exit; }
if ($_SERVER["REQUEST_METHOD"] != "POST") { header("Location: /find-booking.php"); exit; }
if (!csrf_ok($_POST["csrf"] ?? "")) { pb_fail($back, "Your session expired. Please try again."); }
$_SESSION["pb_log"] = array_values(array_filter($_SESSION["pb_log"] ?? array(), function ($t) { return $t > time() - 3600; }));
if (count($_SESSION["pb_log"]) >= 8) { pb_fail($back, "Too many attempts. Please wait a while and try again."); }
$_SESSION["pb_log"][] = time();
$r = mysqli_fetch_assoc(db_query($conn, "SELECT r.* FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.booking_code=? AND LOWER(g.email)=LOWER(?)", "ss", array($code, $email)));
if (!$r) { header("Location: /find-booking.php"); exit; }
$id = (int)$r["id"];
if ($r["status"] != "approved") { pb_fail($back, "Online payment opens once your booking is confirmed by the front desk."); }
if (bal_pending_row($conn, $id)) { pb_fail($back, "Your payment is already waiting for verification."); }
list($bal, $dep, $due) = bal_amounts($conn, $r);
if ($due <= 0.004) { pb_fail($back, "Nothing is left to pay for this booking."); }
$methods = array("GCash" => "GCash", "Maya" => "Maya", "Bank" => "BDO Transfer"); $mk = $_POST["method"] ?? "GCash";
if (!isset($methods[$mk])) { pb_fail($back, "Please choose how you paid."); }
$ref = trim($_POST["reference"] ?? "");
if (!valid_ref($ref)) { pb_fail($back, "Enter the transaction reference number from your payment (6-40 letters/numbers)."); }
list($proof, $perr) = save_proof("proof");
if ($perr != "") { pb_fail($back, $perr); }
db_query($conn, "INSERT INTO pending_payments (reservation_id, amount, deposit_part, method, reference_no, proof_file) VALUES (?, ?, ?, ?, ?, ?)", "iddsss", array($id, $bal, $dep, $methods[$mk], mb_substr($ref, 0, 50), $proof != "" ? $proof : null));
header("Location: " . $back . "&paid=1"); exit;

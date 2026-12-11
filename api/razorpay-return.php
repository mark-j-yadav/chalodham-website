<?php
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");

$payment = (string) ($_POST["razorpay_payment_id"] ?? $_GET["razorpay_payment_id"] ?? "");
$order = (string) ($_POST["razorpay_order_id"] ?? $_GET["razorpay_order_id"] ?? "");
$signature = (string) ($_POST["razorpay_signature"] ?? $_GET["razorpay_signature"] ?? "");

if ($payment === "" || $order === "" || $signature === "") {
  header("Location: /kundli/2027?pay=fail", true, 303);
  exit;
}

$query = http_build_query([
  "rp_payment" => $payment,
  "rp_order" => $order,
  "rp_sign" => $signature,
]);
header("Location: /kundli/2027?" . $query, true, 303);
exit;

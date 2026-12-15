<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  echo json_encode(["ok" => false, "error" => "method"]);
  exit;
}

require __DIR__ . "/guard.php";
require __DIR__ . "/db.php";
if (!cd_allow_origin()) {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "origin"]);
  exit;
}
if (!cd_rate_limit("kundli_order", 8, 600)) {
  http_response_code(429);
  echo json_encode(["ok" => false, "error" => "slow"]);
  exit;
}

$cfg = require __DIR__ . "/razorpay-config.php";
$json = json_decode(file_get_contents("php://input") ?: "{}", true);
$plan = is_array($json) && in_array($json["plan"] ?? "", ["family", "report", "name", "manual"], true) ? $json["plan"] : "single";
$chart = is_array($json) && is_array($json["chart"] ?? null) ? $json["chart"] : [];
if ($plan === "report" && !cd_chart_valid($chart)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "chart"]);
  exit;
}
$nameNote = is_array($json) ? trim((string) ($json["name"] ?? "")) : "";
$dobNote = is_array($json) ? (string) ($json["dob"] ?? "") : "";
if ($plan === "name" && (strlen($nameNote) < 2 || strlen($nameNote) > 80 || !preg_match("/^\d{4}-\d{2}-\d{2}$/", $dobNote))) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "name"]);
  exit;
}
if ($plan === "manual") {
  $manualName = trim((string) ($json["name"] ?? ""));
  $manualDob = (string) ($json["dob"] ?? "");
  $manualPhone = preg_replace("/\D/", "", (string) ($json["phone"] ?? "")) ?? "";
  if (strlen($manualName) < 2 || strlen($manualName) > 80 || !preg_match("/^\d{4}-\d{2}-\d{2}$/", $manualDob) || strlen($manualPhone) < 10 || strlen($manualPhone) > 15) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "manual"]);
    exit;
  }
}
$amount = $plan === "manual" ? 59900 : ($plan === "name" ? 19900 : ($plan === "report" ? 29900 : ($plan === "family" ? 9900 : 2900)));
$notes = ["product" => $plan === "manual" ? "manual_kundali" : ($plan === "name" ? "name_report" : ($plan === "report" ? "kundli_report" : ($plan === "family" ? "kundli_family" : "kundli_single")))];
if ($plan === "report") {
  $notes["chart_hash"] = cd_chart_hash($chart);
}
if ($plan === "name" || $plan === "manual") {
  $notes["person"] = $plan === "manual" ? $manualName : $nameNote;
}
$payload = json_encode([
  "amount" => $amount,
  "currency" => $cfg["currency"],
  "receipt" => "kundli_" . $plan . "_" . time(),
  "payment_capture" => 1,
  "notes" => $notes,
]);

$ch = curl_init("https://api.razorpay.com/v1/orders");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST => true,
  CURLOPT_POSTFIELDS => $payload,
  CURLOPT_USERPWD => $cfg["key_id"] . ":" . $cfg["key_secret"],
  CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
  CURLOPT_TIMEOUT => 20,
]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($body === false || $code < 200 || $code >= 300) {
  http_response_code(502);
  echo json_encode(["ok" => false, "error" => "order_failed"]);
  exit;
}

$data = json_decode($body, true);
$id = is_array($data) ? ($data["id"] ?? "") : "";
if (!$id) {
  http_response_code(502);
  echo json_encode(["ok" => false, "error" => "order_failed"]);
  exit;
}

echo json_encode(["ok" => true, "orderId" => $id, "amount" => $amount]);

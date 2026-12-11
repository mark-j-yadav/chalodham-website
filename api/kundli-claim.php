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
if (!cd_rate_limit("kundli_claim", 12, 600)) {
  http_response_code(429);
  echo json_encode(["ok" => false, "error" => "slow"]);
  exit;
}

$cfg = require __DIR__ . "/razorpay-config.php";
$json = json_decode(file_get_contents("php://input") ?: "{}", true);
if (!is_array($json)) $json = [];
$order = (string) ($json["razorpay_order_id"] ?? "");
$payment = (string) ($json["razorpay_payment_id"] ?? "");
$signature = (string) ($json["razorpay_signature"] ?? "");
$chart = is_array($json["chart"] ?? null) ? $json["chart"] : [];

if ($order === "" || $payment === "" || $signature === "" || !cd_chart_valid($chart)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "missing"]);
  exit;
}

$expected = hash_hmac("sha256", $order . "|" . $payment, $cfg["key_secret"]);
if (!hash_equals($expected, $signature)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "bad_signature"]);
  exit;
}

function cd_rzp_get(string $url, array $cfg): ?array
{
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_USERPWD => $cfg["key_id"] . ":" . $cfg["key_secret"],
    CURLOPT_TIMEOUT => 20,
  ]);
  $body = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($body === false || $code < 200 || $code >= 300) return null;
  $data = json_decode($body, true);
  return is_array($data) ? $data : null;
}

$pay = cd_rzp_get("https://api.razorpay.com/v1/payments/" . rawurlencode($payment), $cfg);
$orderRow = cd_rzp_get("https://api.razorpay.com/v1/orders/" . rawurlencode($order), $cfg);
if (!$pay || !$orderRow) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "unpaid"]);
  exit;
}

$amount = (int) ($pay["amount"] ?? 0);
$status = (string) ($pay["status"] ?? "");
$paidOrder = (string) ($pay["order_id"] ?? "");
$currency = (string) ($pay["currency"] ?? "");
$notes = isset($orderRow["notes"]) && is_array($orderRow["notes"]) ? $orderRow["notes"] : [];
$orderHash = (string) ($notes["chart_hash"] ?? "");
$hash = cd_chart_hash($chart);
if (
  $paidOrder !== $order
  || $currency !== "INR"
  || $status !== "captured"
  || $amount !== 29900
  || (string) ($notes["product"] ?? "") !== "kundli_report"
  || $orderHash === ""
  || !hash_equals($orderHash, $hash)
) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => $status === "authorized" ? "pending" : "unpaid"]);
  exit;
}

try {
  $db = cd_db();
} catch (Throwable $e) {
  http_response_code(503);
  echo json_encode(["ok" => false, "error" => "database_not_configured"]);
  exit;
}

$existing = $db->prepare("SELECT access_token, chart_hash FROM kundli_reports WHERE payment_id = ? LIMIT 1");
$existing->execute([$payment]);
$row = $existing->fetch();
if ($row) {
  if (!hash_equals((string) $row["chart_hash"], $hash)) {
    http_response_code(409);
    echo json_encode(["ok" => false, "error" => "one_kundli"]);
    exit;
  }
  echo json_encode(["ok" => true, "token" => $row["access_token"], "chartHash" => $hash]);
  exit;
}

$token = bin2hex(random_bytes(32));
$insert = $db->prepare(
  "INSERT INTO kundli_reports
    (payment_id, order_id, chart_hash, access_token, person_name, gender, birth_date, birth_time, city, lat, lng, amount_paise)
   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 29900)"
);
try {
  $insert->execute([
    $payment,
    $order,
    $hash,
    $token,
    function_exists("mb_substr") ? mb_substr(trim((string) $chart["name"]), 0, 120) : substr(trim((string) $chart["name"]), 0, 120),
    in_array($chart["gender"] ?? "", ["male", "female", "other"], true) ? $chart["gender"] : "other",
    (string) $chart["date"],
    substr((string) $chart["time"], 0, 5),
    function_exists("mb_substr") ? mb_substr(trim((string) ($chart["city"] ?? "")), 0, 180) : substr(trim((string) ($chart["city"] ?? "")), 0, 180),
    round((float) $chart["lat"], 6),
    round((float) $chart["lng"], 6),
  ]);
} catch (PDOException $e) {
  $again = $db->prepare("SELECT access_token, chart_hash FROM kundli_reports WHERE payment_id = ? LIMIT 1");
  $again->execute([$payment]);
  $raced = $again->fetch();
  if (!$raced || !hash_equals((string) $raced["chart_hash"], $hash)) {
    http_response_code(409);
    echo json_encode(["ok" => false, "error" => "one_kundli"]);
    exit;
  }
  $token = (string) $raced["access_token"];
}

echo json_encode(["ok" => true, "token" => $token, "chartHash" => $hash]);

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
if (!cd_rate_limit("kundli_report", 30, 600)) {
  http_response_code(429);
  echo json_encode(["ok" => false, "error" => "slow"]);
  exit;
}

$json = json_decode(file_get_contents("php://input") ?: "{}", true);
$token = is_array($json) ? (string) ($json["token"] ?? "") : "";
if (!preg_match("/^[a-f0-9]{64}$/", $token)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "missing"]);
  exit;
}

try {
  $db = cd_db();
} catch (Throwable $e) {
  http_response_code(503);
  echo json_encode(["ok" => false, "error" => "database_not_configured"]);
  exit;
}

$stmt = $db->prepare(
  "SELECT person_name, gender, birth_date, birth_time, city, lat, lng, chart_hash
   FROM kundli_reports WHERE access_token = ? LIMIT 1"
);
$stmt->execute([$token]);
$row = $stmt->fetch();
if (!$row) {
  http_response_code(404);
  echo json_encode(["ok" => false, "error" => "not_found"]);
  exit;
}

echo json_encode([
  "ok" => true,
  "chartHash" => $row["chart_hash"],
  "chart" => [
    "name" => $row["person_name"],
    "gender" => $row["gender"],
    "date" => $row["birth_date"],
    "time" => $row["birth_time"],
    "city" => $row["city"],
    "lat" => (float) $row["lat"],
    "lng" => (float) $row["lng"],
  ],
]);

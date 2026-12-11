<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: public, max-age=86400");
header("X-Content-Type-Options: nosniff");
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
  http_response_code(405);
  echo json_encode([["Status" => "Error", "PostOffice" => null]]);
  exit;
}
require __DIR__ . "/guard.php";
if (!cd_allow_origin()) {
  http_response_code(403);
  echo json_encode([["Status" => "Error", "PostOffice" => null]]);
  exit;
}
$q = trim((string) ($_GET["q"] ?? ""));
if ($q === "" || strlen($q) > 80) {
  echo json_encode([["Status" => "Error", "PostOffice" => null]]);
  exit;
}
$pin = preg_match("/^\d{6}$/", $q) === 1;
$url = $pin
  ? "https://api.postalpincode.in/pincode/" . $q
  : "https://api.postalpincode.in/postoffice/" . rawurlencode($q);
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT => 12,
  CURLOPT_HTTPHEADER => ["Accept: application/json", "User-Agent: ChaloDham/1.0"],
]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($body === false || $code < 200 || $code >= 300) {
  http_response_code(502);
  echo json_encode([["Status" => "Error", "PostOffice" => null]]);
  exit;
}
echo $body;

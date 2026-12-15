<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/guard.php";
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/blog-lib.php";

if (!cd_allow_origin()) {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "origin"]);
  exit;
}

$action = (string) ($_GET["action"] ?? "");
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

function cd_manual_fail(int $code, string $error): void
{
  http_response_code($code);
  echo json_encode(["ok" => false, "error" => $error]);
  exit;
}

function cd_manual_pdo(): PDO
{
  $pdo = cd_db();
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS manual_kundali_orders (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      order_code VARCHAR(16) NOT NULL,
      access_token CHAR(64) NOT NULL,
      payment_id VARCHAR(40) NOT NULL,
      razorpay_order_id VARCHAR(40) NOT NULL,
      amount_paise INT NOT NULL,
      full_name VARCHAR(80) NOT NULL,
      birth_date CHAR(10) NOT NULL,
      birth_time VARCHAR(8) NOT NULL,
      time_unknown TINYINT(1) NOT NULL DEFAULT 0,
      city VARCHAR(80) NOT NULL,
      state_name VARCHAR(80) NOT NULL,
      country_name VARCHAR(80) NOT NULL,
      whatsapp VARCHAR(16) NOT NULL,
      email VARCHAR(120) NOT NULL,
      language_code VARCHAR(2) NOT NULL,
      purpose VARCHAR(40) NOT NULL,
      questions TEXT NOT NULL,
      status VARCHAR(32) NOT NULL,
      astrologer_note TEXT NULL,
      pdf_name VARCHAR(120) NULL,
      pdf_blob MEDIUMBLOB NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY payment_id (payment_id),
      UNIQUE KEY access_token (access_token),
      UNIQUE KEY order_code (order_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS manual_kundali_settings (
      id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
      delivery_days TINYINT UNSIGNED NOT NULL DEFAULT 3,
      astrologer_name VARCHAR(80) NOT NULL DEFAULT '',
      experience VARCHAR(80) NOT NULL DEFAULT '',
      education VARCHAR(180) NOT NULL DEFAULT '',
      specializations VARCHAR(240) NOT NULL DEFAULT '',
      intro TEXT NOT NULL,
      method_text TEXT NOT NULL,
      photo VARCHAR(180) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec("INSERT IGNORE INTO manual_kundali_settings (id, intro, method_text) VALUES (1, '', '')");
  return $pdo;
}

function cd_manual_public(PDO $pdo): array
{
  $row = $pdo->query("SELECT delivery_days, astrologer_name, experience, education, specializations, intro, method_text, photo FROM manual_kundali_settings WHERE id = 1")->fetch();
  if (!is_array($row)) {
    $row = [];
  }
  return [
    "ok" => true,
    "priceInr" => 599,
    "deliveryDays" => (int) ($row["delivery_days"] ?? 3),
    "astrologer" => [
      "name" => (string) ($row["astrologer_name"] ?? ""),
      "experience" => (string) ($row["experience"] ?? ""),
      "education" => (string) ($row["education"] ?? ""),
      "specializations" => (string) ($row["specializations"] ?? ""),
      "intro" => (string) ($row["intro"] ?? ""),
      "method" => (string) ($row["method_text"] ?? ""),
      "photo" => (string) ($row["photo"] ?? ""),
    ],
  ];
}

function cd_manual_admin(PDO $pdo): void
{
  $session = cd_blog_session($pdo);
  if ($session === null || ($session["role"] !== "admin" && $session["role"] !== "editor")) {
    cd_manual_fail(401, "auth");
  }
}

function cd_manual_statuses(): array
{
  return ["payment_pending", "payment_confirmed", "awaiting_astrologer", "under_review", "report_ready", "delivered", "cancelled", "refunded"];
}

if ($action === "public" && $method === "GET") {
  try {
    echo json_encode(cd_manual_public(cd_manual_pdo()), JSON_UNESCAPED_UNICODE);
  } catch (Throwable $error) {
    echo json_encode(["ok" => true, "priceInr" => 599, "deliveryDays" => 3, "astrologer" => ["name" => "", "experience" => "", "education" => "", "specializations" => "", "intro" => "", "method" => "", "photo" => ""]]);
  }
  exit;
}

if ($action === "status" && $method === "GET") {
  $token = (string) ($_GET["token"] ?? "");
  if (!preg_match("/^[a-f0-9]{64}$/", $token)) cd_manual_fail(400, "token");
  try {
    $pdo = cd_manual_pdo();
  } catch (Throwable $error) {
    cd_manual_fail(503, "database");
  }
  $stmt = $pdo->prepare("SELECT order_code, status, pdf_name, created_at FROM manual_kundali_orders WHERE access_token = ? LIMIT 1");
  $stmt->execute([$token]);
  $row = $stmt->fetch();
  if (!is_array($row)) cd_manual_fail(404, "missing");
  $ready = in_array($row["status"], ["report_ready", "delivered"], true) && (string) $row["pdf_name"] !== "";
  echo json_encode(["ok" => true, "orderCode" => $row["order_code"], "status" => $row["status"], "pdfReady" => $ready, "createdAt" => $row["created_at"]]);
  exit;
}

if ($action === "pdf" && $method === "GET") {
  $token = (string) ($_GET["token"] ?? "");
  if (!preg_match("/^[a-f0-9]{64}$/", $token)) cd_manual_fail(400, "token");
  try {
    $pdo = cd_manual_pdo();
  } catch (Throwable $error) {
    cd_manual_fail(503, "database");
  }
  $stmt = $pdo->prepare("SELECT status, pdf_name, pdf_blob FROM manual_kundali_orders WHERE access_token = ? LIMIT 1");
  $stmt->execute([$token]);
  $row = $stmt->fetch();
  if (!is_array($row) || !in_array($row["status"], ["report_ready", "delivered"], true) || $row["pdf_blob"] === null) {
    cd_manual_fail(404, "pdf");
  }
  header("Content-Type: application/pdf");
  header("Content-Disposition: attachment; filename=\"" . preg_replace("/[^A-Za-z0-9._-]/", "", (string) $row["pdf_name"]) . "\"");
  echo $row["pdf_blob"];
  exit;
}

if ($action === "save" && $method === "POST") {
  if (!cd_rate_limit("manual_save", 8, 600)) cd_manual_fail(429, "slow");
  $body = json_decode(file_get_contents("php://input") ?: "{}", true);
  if (!is_array($body)) cd_manual_fail(400, "body");
  $payment = (string) ($body["razorpay_payment_id"] ?? "");
  $order = (string) ($body["razorpay_order_id"] ?? "");
  $signature = (string) ($body["razorpay_signature"] ?? "");
  $name = trim((string) ($body["name"] ?? ""));
  $dob = (string) ($body["dob"] ?? "");
  $unknown = !empty($body["timeUnknown"]);
  $time = $unknown ? "unknown" : (string) ($body["time"] ?? "");
  $city = trim((string) ($body["city"] ?? ""));
  $state = trim((string) ($body["state"] ?? ""));
  $country = trim((string) ($body["country"] ?? "India"));
  $phone = preg_replace("/\D/", "", (string) ($body["phone"] ?? "")) ?? "";
  $email = trim((string) ($body["email"] ?? ""));
  $language = (string) ($body["language"] ?? "hi");
  $purpose = (string) ($body["purpose"] ?? "");
  $questions = is_array($body["questions"] ?? null) ? $body["questions"] : [];
  $purposes = ["life", "career", "business", "marriage", "finance", "family", "general"];
  if (!preg_match("/^pay_[A-Za-z0-9]+$/", $payment) || !preg_match("/^order_[A-Za-z0-9]+$/", $order) || !preg_match("/^[a-f0-9]{64}$/", $signature)) cd_manual_fail(400, "payment");
  if (strlen($name) < 2 || strlen($name) > 80 || !preg_match("/^\d{4}-\d{2}-\d{2}$/", $dob)) cd_manual_fail(400, "person");
  if (!$unknown && !preg_match("/^\d{2}:\d{2}$/", $time)) cd_manual_fail(400, "time");
  if (strlen($city) < 2 || strlen($city) > 80 || strlen($state) < 2 || strlen($state) > 80 || strlen($country) < 2 || strlen($country) > 80) cd_manual_fail(400, "place");
  if (strlen($phone) < 10 || strlen($phone) > 15 || !filter_var($email, FILTER_VALIDATE_EMAIL)) cd_manual_fail(400, "contact");
  if (!in_array($language, ["hi", "en"], true) || !in_array($purpose, $purposes, true)) cd_manual_fail(400, "purpose");
  $cleanQuestions = [];
  foreach (array_slice($questions, 0, 3) as $question) {
    $text = trim((string) $question);
    if ($text !== "") $cleanQuestions[] = mb_substr($text, 0, 300);
  }
  $cfg = require __DIR__ . "/razorpay-config.php";
  $expected = hash_hmac("sha256", $order . "|" . $payment, $cfg["key_secret"]);
  if (!hash_equals($expected, $signature)) cd_manual_fail(400, "bad_signature");
  $ch = curl_init("https://api.razorpay.com/v1/payments/" . rawurlencode($payment));
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERPWD => $cfg["key_id"] . ":" . $cfg["key_secret"], CURLOPT_TIMEOUT => 20]);
  $payBody = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  $pay = json_decode($payBody ?: "{}", true);
  $notes = is_array($pay) && isset($pay["notes"]) && is_array($pay["notes"]) ? $pay["notes"] : [];
  if (!is_array($pay) || $code < 200 || $code >= 300 || (string) ($pay["status"] ?? "") !== "captured" || (int) ($pay["amount"] ?? 0) !== 59900 || (string) ($pay["currency"] ?? "") !== "INR" || (string) ($pay["order_id"] ?? "") !== $order || (string) ($notes["product"] ?? "") !== "manual_kundali") {
    cd_manual_fail(400, "unpaid");
  }
  try {
    $pdo = cd_manual_pdo();
  } catch (Throwable $error) {
    cd_manual_fail(503, "database");
  }
  $existing = $pdo->prepare("SELECT order_code, access_token, status FROM manual_kundali_orders WHERE payment_id = ? LIMIT 1");
  $existing->execute([$payment]);
  $found = $existing->fetch();
  if (is_array($found)) {
    echo json_encode(["ok" => true, "orderCode" => $found["order_code"], "token" => $found["access_token"], "status" => $found["status"], "duplicate" => true]);
    exit;
  }
  $codeId = "MK" . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
  $token = bin2hex(random_bytes(32));
  $insert = $pdo->prepare(
    "INSERT INTO manual_kundali_orders
    (order_code, access_token, payment_id, razorpay_order_id, amount_paise, full_name, birth_date, birth_time, time_unknown, city, state_name, country_name, whatsapp, email, language_code, purpose, questions, status)
    VALUES (?, ?, ?, ?, 59900, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'payment_confirmed')"
  );
  $insert->execute([$codeId, $token, $payment, $order, $name, $dob, $time, $unknown ? 1 : 0, $city, $state, $country, $phone, $email, $language, $purpose, json_encode($cleanQuestions, JSON_UNESCAPED_UNICODE)]);
  echo json_encode(["ok" => true, "orderCode" => $codeId, "token" => $token, "status" => "payment_confirmed"]);
  exit;
}

if ($method !== "POST") cd_manual_fail(405, "method");
try {
  $pdo = cd_manual_pdo();
} catch (Throwable $error) {
  cd_manual_fail(503, "database");
}
cd_manual_admin($pdo);
$body = json_decode(file_get_contents("php://input") ?: "{}", true);
if (!is_array($body)) $body = [];

if ($action === "list") {
  $rows = $pdo->query("SELECT id, order_code, payment_id, full_name, birth_date, birth_time, time_unknown, city, state_name, country_name, whatsapp, email, language_code, purpose, questions, status, astrologer_note, pdf_name, created_at FROM manual_kundali_orders ORDER BY id DESC LIMIT 200")->fetchAll();
  echo json_encode(["ok" => true, "rows" => $rows], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($action === "update") {
  $id = (int) ($body["id"] ?? 0);
  $status = (string) ($body["status"] ?? "");
  $note = mb_substr(trim((string) ($body["note"] ?? "")), 0, 4000);
  if ($id < 1 || !in_array($status, cd_manual_statuses(), true)) cd_manual_fail(400, "status");
  $stmt = $pdo->prepare("UPDATE manual_kundali_orders SET status = ?, astrologer_note = ? WHERE id = ?");
  $stmt->execute([$status, $note, $id]);
  echo json_encode(["ok" => true]);
  exit;
}

if ($action === "upload") {
  $id = (int) ($body["id"] ?? 0);
  $name = basename((string) ($body["filename"] ?? "kundali.pdf"));
  $raw = (string) ($body["pdfBase64"] ?? "");
  $pdf = base64_decode($raw, true);
  if ($id < 1 || $pdf === false || strlen($pdf) < 100 || strlen($pdf) > 1500000 || substr($pdf, 0, 4) !== "%PDF") cd_manual_fail(400, "pdf");
  $stmt = $pdo->prepare("UPDATE manual_kundali_orders SET pdf_blob = ?, pdf_name = ?, status = 'report_ready' WHERE id = ?");
  $stmt->execute([$pdf, $name, $id]);
  echo json_encode(["ok" => true]);
  exit;
}

if ($action === "settings") {
  $days = (int) ($body["deliveryDays"] ?? 3);
  if ($days < 1 || $days > 21) cd_manual_fail(400, "days");
  $stmt = $pdo->prepare("UPDATE manual_kundali_settings SET delivery_days = ?, astrologer_name = ?, experience = ?, education = ?, specializations = ?, intro = ?, method_text = ?, photo = ? WHERE id = 1");
  $stmt->execute([
    $days,
    mb_substr(trim((string) ($body["name"] ?? "")), 0, 80),
    mb_substr(trim((string) ($body["experience"] ?? "")), 0, 80),
    mb_substr(trim((string) ($body["education"] ?? "")), 0, 180),
    mb_substr(trim((string) ($body["specializations"] ?? "")), 0, 240),
    mb_substr(trim((string) ($body["intro"] ?? "")), 0, 800),
    mb_substr(trim((string) ($body["method"] ?? "")), 0, 800),
    mb_substr(trim((string) ($body["photo"] ?? "")), 0, 180),
  ]);
  echo json_encode(["ok" => true]);
  exit;
}

cd_manual_fail(404, "action");

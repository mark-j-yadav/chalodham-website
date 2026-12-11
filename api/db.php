<?php

function cd_db(): PDO
{
  static $pdo = null;
  if ($pdo instanceof PDO) {
    return $pdo;
  }
  $path = __DIR__ . "/db-config.php";
  if (!is_file($path)) {
    throw new RuntimeException("database_not_configured");
  }
  $cfg = require $path;
  $host = (string) ($cfg["host"] ?? "");
  $name = (string) ($cfg["name"] ?? "");
  $user = (string) ($cfg["user"] ?? "");
  $pass = (string) ($cfg["pass"] ?? "");
  if ($host === "" || $name === "" || $user === "" || $pass === "" || $pass === "YOUR_HOSTINGER_DB_PASSWORD") {
    throw new RuntimeException("database_not_configured");
  }
  $pdo = new PDO(
    "mysql:host=" . $host . ";dbname=" . $name . ";charset=utf8mb4",
    $user,
    $pass,
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
    ]
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS kundli_reports (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      payment_id VARCHAR(40) NOT NULL,
      order_id VARCHAR(40) NOT NULL,
      chart_hash CHAR(64) NOT NULL,
      access_token CHAR(64) NOT NULL,
      person_name VARCHAR(120) NOT NULL,
      gender VARCHAR(16) NOT NULL,
      birth_date CHAR(10) NOT NULL,
      birth_time CHAR(5) NOT NULL,
      city VARCHAR(180) NOT NULL,
      lat DECIMAL(9,6) NOT NULL,
      lng DECIMAL(9,6) NOT NULL,
      amount_paise INT NOT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY payment_id (payment_id),
      UNIQUE KEY access_token (access_token)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  return $pdo;
}

function cd_chart_hash(array $chart): string
{
  $date = (string) ($chart["date"] ?? "");
  $time = substr((string) ($chart["time"] ?? ""), 0, 5);
  $lat = number_format(round((float) ($chart["lat"] ?? 0), 2), 2, ".", "");
  $lng = number_format(round((float) ($chart["lng"] ?? 0), 2), 2, ".", "");
  return hash("sha256", $date . "|" . $time . "|" . $lat . "|" . $lng);
}

function cd_chart_valid(array $chart): bool
{
  $date = (string) ($chart["date"] ?? "");
  $time = (string) ($chart["time"] ?? "");
  $name = trim((string) ($chart["name"] ?? ""));
  if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $date)) return false;
  if (!preg_match("/^\d{2}:\d{2}/", $time)) return false;
  if (strlen($name) < 2 || strlen($name) > 120) return false;
  $lat = (float) ($chart["lat"] ?? 999);
  $lng = (float) ($chart["lng"] ?? 999);
  return $lat >= 6 && $lat <= 38 && $lng >= 68 && $lng <= 98;
}

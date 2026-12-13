<?php

require __DIR__ . "/blog-lib.php";

header("X-Content-Type-Options: nosniff");
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
  cd_blog_json(405, ["ok" => false, "error" => "method"]);
}
if (!cd_allow_origin()) {
  cd_blog_json(403, ["ok" => false, "error" => "forbidden"]);
}
if (!cd_rate_limit("newsletter", 5, 3600)) {
  cd_blog_json(429, ["ok" => false, "error" => "rate_limit"]);
}
try {
  $body = cd_blog_read_json();
  $email = strtolower(trim((string) ($body["email"] ?? "")));
  if (strlen($email) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
  }
  $pdo = cd_blog_pdo();
  $stmt = $pdo->prepare("INSERT IGNORE INTO newsletter_subscribers (email, source) VALUES (?, 'blog')");
  $stmt->execute([$email]);
  cd_blog_json(200, ["ok" => true]);
} catch (RuntimeException $error) {
  $message = $error->getMessage() === "database_not_configured" ? "database_not_configured" : "server";
  cd_blog_json($message === "database_not_configured" ? 503 : 500, ["ok" => false, "error" => $message]);
}

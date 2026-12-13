<?php

require_once __DIR__ . "/db.php";
require_once __DIR__ . "/guard.php";

function cd_blog_json(int $code, array $payload, bool $store = true): void
{
  http_response_code($code);
  header("Content-Type: application/json; charset=utf-8");
  header("X-Content-Type-Options: nosniff");
  header("Cache-Control: " . ($store ? "no-store" : "public, max-age=60"));
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}

function cd_blog_categories(): array
{
  return ["temple-travel", "destinations", "temple-history", "darshan", "travel-tips", "festivals", "astrology", "stories"];
}

function cd_blog_pdo(): PDO
{
  $pdo = cd_db();
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS blog_users (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      username VARCHAR(60) NOT NULL,
      pass_hash VARCHAR(255) NOT NULL,
      role VARCHAR(16) NOT NULL DEFAULT 'editor',
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY username (username)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS blog_sessions (
      token_hash CHAR(64) NOT NULL,
      user_id INT UNSIGNED NOT NULL,
      expires_at DATETIME NOT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (token_hash),
      KEY user_id (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS blog_posts (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      slug VARCHAR(160) NOT NULL,
      lang CHAR(2) NOT NULL,
      pair_slug VARCHAR(160) NOT NULL DEFAULT '',
      title VARCHAR(220) NOT NULL,
      seo_title VARCHAR(220) NOT NULL DEFAULT '',
      description VARCHAR(320) NOT NULL DEFAULT '',
      keywords VARCHAR(400) NOT NULL DEFAULT '',
      category VARCHAR(40) NOT NULL,
      tags VARCHAR(240) NOT NULL DEFAULT '',
      status VARCHAR(16) NOT NULL DEFAULT 'draft',
      body MEDIUMTEXT NOT NULL,
      faqs MEDIUMTEXT NOT NULL,
      author VARCHAR(120) NOT NULL DEFAULT '',
      author_bio VARCHAR(500) NOT NULL DEFAULT '',
      image VARCHAR(300) NOT NULL DEFAULT '',
      image_alt VARCHAR(220) NOT NULL DEFAULT '',
      canonical VARCHAR(300) NOT NULL DEFAULT '',
      publish_at DATETIME NULL,
      views INT UNSIGNED NOT NULL DEFAULT 0,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY slug_lang (slug, lang)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS blog_revisions (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      post_id INT UNSIGNED NOT NULL,
      snapshot MEDIUMTEXT NOT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY post_id (post_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS blog_authors (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      name VARCHAR(120) NOT NULL,
      bio VARCHAR(500) NOT NULL DEFAULT '',
      photo VARCHAR(300) NOT NULL DEFAULT '',
      PRIMARY KEY (id),
      UNIQUE KEY name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS newsletter_subscribers (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      email VARCHAR(180) NOT NULL,
      source VARCHAR(40) NOT NULL DEFAULT 'blog',
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS blog_comments (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      post_slug VARCHAR(160) NOT NULL,
      lang CHAR(2) NOT NULL,
      name VARCHAR(80) NOT NULL,
      body VARCHAR(1000) NOT NULL,
      status VARCHAR(16) NOT NULL DEFAULT 'pending',
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY lookup_idx (post_slug, lang, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  return $pdo;
}

function cd_blog_config_admin(): ?array
{
  $path = __DIR__ . "/db-config.php";
  if (!is_file($path)) {
    return null;
  }
  $cfg = require $path;
  if (!is_array($cfg)) {
    return null;
  }
  $user = trim((string) ($cfg["blog_admin_user"] ?? ""));
  $hash = trim((string) ($cfg["blog_admin_hash"] ?? ""));
  if ($user === "" || $hash === "" || $hash === "paste-password-hash-here") {
    return null;
  }
  if (!preg_match("/^[a-zA-Z0-9._-]{3,60}$/", $user)) {
    return null;
  }
  return ["user" => $user, "hash" => $hash];
}

function cd_blog_clean_slug(string $slug): string
{
  $slug = strtolower(trim($slug));
  if (!preg_match("/^[a-z0-9-]{3,160}$/", $slug)) {
    return "";
  }
  return $slug;
}

function cd_blog_read_json(): array
{
  $raw = file_get_contents("php://input");
  if (!is_string($raw) || trim($raw) === "") {
    return [];
  }
  $data = json_decode($raw, true);
  return is_array($data) ? $data : [];
}

function cd_blog_token(): string
{
  $header = $_SERVER["HTTP_X_BLOG_TOKEN"] ?? "";
  if (is_string($header) && preg_match("/^[a-f0-9]{64}$/", $header)) {
    return $header;
  }
  $query = $_GET["token"] ?? "";
  if (is_string($query) && preg_match("/^[a-f0-9]{64}$/", $query)) {
    return $query;
  }
  return "";
}

function cd_blog_session(PDO $pdo): ?array
{
  $token = cd_blog_token();
  if ($token === "") {
    return null;
  }
  $pdo->exec("DELETE FROM blog_sessions WHERE expires_at < NOW()");
  $stmt = $pdo->prepare(
    "SELECT u.id, u.username, u.role
     FROM blog_sessions s
     JOIN blog_users u ON u.id = s.user_id
     WHERE s.token_hash = ? AND s.expires_at > NOW()
     LIMIT 1"
  );
  $stmt->execute([hash("sha256", $token)]);
  $row = $stmt->fetch();
  if (!is_array($row)) {
    return null;
  }
  if ($row["role"] !== "admin" && $row["role"] !== "editor") {
    return null;
  }
  return ["id" => (int) $row["id"], "username" => (string) $row["username"], "role" => (string) $row["role"]];
}

function cd_blog_start_session(PDO $pdo, int $userId): string
{
  $token = bin2hex(random_bytes(32));
  $stmt = $pdo->prepare("INSERT INTO blog_sessions (token_hash, user_id, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 12 HOUR))");
  $stmt->execute([hash("sha256", $token), $userId]);
  return $token;
}

function cd_blog_login(PDO $pdo, string $username, string $password): ?array
{
  if (!preg_match("/^[a-zA-Z0-9._-]{3,60}$/", $username) || strlen($password) < 8 || strlen($password) > 200) {
    return null;
  }
  $stmt = $pdo->prepare("SELECT id, pass_hash, role FROM blog_users WHERE username = ? LIMIT 1");
  $stmt->execute([$username]);
  $row = $stmt->fetch();
  if (is_array($row) && password_verify($password, (string) $row["pass_hash"])) {
    return ["id" => (int) $row["id"], "role" => (string) $row["role"]];
  }
  $admin = cd_blog_config_admin();
  if ($admin === null || !hash_equals($admin["user"], $username) || !password_verify($password, $admin["hash"])) {
    return null;
  }
  $hash = password_hash($password, PASSWORD_DEFAULT);
  $upsert = $pdo->prepare(
    "INSERT INTO blog_users (username, pass_hash, role) VALUES (?, ?, 'admin')
     ON DUPLICATE KEY UPDATE pass_hash = VALUES(pass_hash), role = 'admin'"
  );
  $upsert->execute([$username, $hash]);
  $stmt->execute([$username]);
  $saved = $stmt->fetch();
  if (!is_array($saved)) {
    return null;
  }
  return ["id" => (int) $saved["id"], "role" => "admin"];
}

function cd_blog_faqs_encode(string $raw): string
{
  $raw = trim($raw);
  if ($raw === "") {
    return "[]";
  }
  $items = [];
  if ($raw[0] === "[") {
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
      return "[]";
    }
    foreach ($decoded as $row) {
      if (!is_array($row)) {
        continue;
      }
      $q = trim((string) ($row["q"] ?? ""));
      $a = trim((string) ($row["a"] ?? ""));
      if ($q !== "" && $a !== "") {
        $items[] = ["q" => mb_substr($q, 0, 180), "a" => mb_substr($a, 0, 600)];
      }
    }
  } else {
    foreach (preg_split("/\n/", $raw) as $line) {
      $parts = explode("|", (string) $line, 2);
      if (count($parts) !== 2) {
        continue;
      }
      $q = trim($parts[0]);
      $a = trim($parts[1]);
      if ($q !== "" && $a !== "") {
        $items[] = ["q" => mb_substr($q, 0, 180), "a" => mb_substr($a, 0, 600)];
      }
    }
  }
  return json_encode(array_slice($items, 0, 30), JSON_UNESCAPED_UNICODE);
}

function cd_blog_faqs_text(string $json): string
{
  $rows = json_decode($json, true);
  if (!is_array($rows)) {
    return "";
  }
  $lines = [];
  foreach ($rows as $row) {
    if (!is_array($row)) {
      continue;
    }
    $lines[] = trim((string) ($row["q"] ?? "")) . " | " . trim((string) ($row["a"] ?? ""));
  }
  return implode("\n", $lines);
}

function cd_blog_image_ok(string $image): bool
{
  if ($image === "") {
    return true;
  }
  return preg_match("#^/(uploads/blog|images)/[A-Za-z0-9._/-]{1,240}$#", $image) === 1 && !str_contains($image, "..");
}

function cd_blog_canonical_ok(string $url): bool
{
  if ($url === "") {
    return true;
  }
  return preg_match("#^https://chalodham\\.in/[A-Za-z0-9/_-]{0,220}$#", $url) === 1;
}

function cd_blog_public_where(): string
{
  return "((status = 'published' OR status = 'scheduled') AND (publish_at IS NULL OR publish_at <= NOW()))";
}

function cd_blog_summary(array $row): array
{
  $body = (string) ($row["body"] ?? "");
  $parts = preg_split("/\s+/u", trim($body));
  $count = is_array($parts) ? count(array_filter($parts, static fn ($part) => $part !== "")) : 0;
  return [
    "id" => (int) $row["id"],
    "slug" => (string) $row["slug"],
    "lang" => (string) $row["lang"],
    "title" => (string) $row["title"],
    "description" => (string) $row["description"],
    "category" => (string) $row["category"],
    "status" => (string) $row["status"],
    "image" => (string) $row["image"],
    "image_alt" => (string) $row["image_alt"],
    "author" => (string) $row["author"],
    "published" => substr((string) ($row["publish_at"] ?: $row["created_at"]), 0, 10),
    "updated" => substr((string) $row["updated_at"], 0, 10),
    "read_mins" => max(1, (int) ceil($count / 180)),
    "views" => (int) $row["views"],
    "updated_at" => (string) $row["updated_at"],
  ];
}

function cd_blog_save(PDO $pdo, array $input, int $userId): int
{
  $id = (int) ($input["id"] ?? 0);
  $slug = cd_blog_clean_slug((string) ($input["slug"] ?? ""));
  $lang = (string) ($input["lang"] ?? "");
  $pair = cd_blog_clean_slug((string) ($input["pair_slug"] ?? ""));
  $title = trim((string) ($input["title"] ?? ""));
  $body = trim((string) ($input["body"] ?? ""));
  $category = (string) ($input["category"] ?? "");
  $status = (string) ($input["status"] ?? "draft");
  $description = trim((string) ($input["description"] ?? ""));
  $seo = trim((string) ($input["seo_title"] ?? ""));
  $keywords = trim((string) ($input["keywords"] ?? ""));
  $tags = trim((string) ($input["tags"] ?? ""));
  $author = trim((string) ($input["author"] ?? ""));
  $bio = trim((string) ($input["author_bio"] ?? ""));
  $image = trim((string) ($input["image"] ?? ""));
  $alt = trim((string) ($input["image_alt"] ?? ""));
  $canonical = trim((string) ($input["canonical"] ?? ""));
  $publishRaw = trim((string) ($input["publish_at"] ?? ""));
  if ($slug === "" || ($lang !== "en" && $lang !== "hi") || $title === "" || $body === "") {
    throw new InvalidArgumentException("invalid_post");
  }
  if (!in_array($category, cd_blog_categories(), true) || !in_array($status, ["draft", "scheduled", "published"], true)) {
    throw new InvalidArgumentException("invalid_post");
  }
  if (mb_strlen($title) > 220 || mb_strlen($body) > 80000 || !$pair && $pair !== "") {
    throw new InvalidArgumentException("invalid_post");
  }
  if (!cd_blog_image_ok($image) || !cd_blog_canonical_ok($canonical)) {
    throw new InvalidArgumentException("invalid_post");
  }
  $publishAt = null;
  if ($publishRaw !== "") {
    $when = strtotime($publishRaw);
    if ($when === false) {
      throw new InvalidArgumentException("invalid_post");
    }
    $publishAt = date("Y-m-d H:i:s", $when);
  }
  $faqs = cd_blog_faqs_encode((string) ($input["faqs"] ?? ""));
  if ($id > 0) {
    $prev = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ?");
    $prev->execute([$id]);
    $old = $prev->fetch();
    if (!is_array($old)) {
      throw new InvalidArgumentException("missing");
    }
    $snap = $pdo->prepare("INSERT INTO blog_revisions (post_id, snapshot) VALUES (?, ?)");
    $snap->execute([$id, json_encode($old, JSON_UNESCAPED_UNICODE)]);
    $keep = $pdo->prepare("SELECT id FROM blog_revisions WHERE post_id = ? ORDER BY id DESC LIMIT 20");
    $keep->execute([$id]);
    $keepIds = array_map(static fn ($row) => (int) $row["id"], $keep->fetchAll());
    if ($keepIds !== []) {
      $marks = implode(",", array_fill(0, count($keepIds), "?"));
      $pdo->prepare("DELETE FROM blog_revisions WHERE post_id = ? AND id NOT IN ($marks)")->execute(array_merge([$id], $keepIds));
    }
    $stmt = $pdo->prepare(
      "UPDATE blog_posts SET slug=?, lang=?, pair_slug=?, title=?, seo_title=?, description=?, keywords=?, category=?, tags=?, status=?, body=?, faqs=?, author=?, author_bio=?, image=?, image_alt=?, canonical=?, publish_at=? WHERE id=?"
    );
    $stmt->execute([
      $slug, $lang, $pair, mb_substr($title, 0, 220), mb_substr($seo, 0, 220), mb_substr($description, 0, 320),
      mb_substr($keywords, 0, 400), $category, mb_substr($tags, 0, 240), $status, $body, $faqs,
      mb_substr($author, 0, 120), mb_substr($bio, 0, 500), $image, mb_substr($alt, 0, 220), $canonical, $publishAt, $id,
    ]);
    return $id;
  }
  $stmt = $pdo->prepare(
    "INSERT INTO blog_posts (slug, lang, pair_slug, title, seo_title, description, keywords, category, tags, status, body, faqs, author, author_bio, image, image_alt, canonical, publish_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
  );
  $stmt->execute([
    $slug, $lang, $pair, mb_substr($title, 0, 220), mb_substr($seo, 0, 220), mb_substr($description, 0, 320),
    mb_substr($keywords, 0, 400), $category, mb_substr($tags, 0, 240), $status, $body, $faqs,
    mb_substr($author, 0, 120), mb_substr($bio, 0, 500), $image, mb_substr($alt, 0, 220), $canonical, $publishAt,
  ]);
  return (int) $pdo->lastInsertId();
}

function cd_blog_find(PDO $pdo, string $slug, string $lang, bool $preview): ?array
{
  if ($preview) {
    $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE slug = ? AND lang = ? LIMIT 1");
  } else {
    $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE slug = ? AND lang = ? AND " . cd_blog_public_where() . " LIMIT 1");
  }
  $stmt->execute([$slug, $lang]);
  $row = $stmt->fetch();
  return is_array($row) ? $row : null;
}

function cd_blog_body_html(string $body): string
{
  $html = "";
  $list = [];
  $para = [];
  $flushList = static function () use (&$html, &$list): void {
    if ($list === []) {
      return;
    }
    $html .= "<ul>";
    foreach ($list as $item) {
      $html .= "<li>" . htmlspecialchars($item, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . "</li>";
    }
    $html .= "</ul>";
    $list = [];
  };
  $flushPara = static function () use (&$html, &$para, $flushList): void {
    $flushList();
    if ($para === []) {
      return;
    }
    $html .= "<p>" . htmlspecialchars(implode(" ", $para), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . "</p>";
    $para = [];
  };
  foreach (preg_split("/\r\n|\n|\r/", $body) as $line) {
    $text = trim((string) $line);
    if ($text === "") {
      $flushPara();
      continue;
    }
    if (str_starts_with($text, "### ")) {
      $flushPara();
      $html .= "<h3>" . htmlspecialchars(substr($text, 4), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . "</h3>";
      continue;
    }
    if (str_starts_with($text, "## ")) {
      $flushPara();
      $html .= "<h2>" . htmlspecialchars(substr($text, 3), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . "</h2>";
      continue;
    }
    if (str_starts_with($text, "- ")) {
      if ($para !== []) {
        $html .= "<p>" . htmlspecialchars(implode(" ", $para), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . "</p>";
        $para = [];
      }
      $list[] = substr($text, 2);
      continue;
    }
    if ($list !== []) {
      $flushList();
    }
    $para[] = $text;
  }
  $flushPara();
  return $html;
}

function cd_blog_dispatch(): void
{
  header("X-Content-Type-Options: nosniff");
  if (!cd_allow_origin()) {
    cd_blog_json(403, ["ok" => false, "error" => "forbidden"]);
  }
  $method = $_SERVER["REQUEST_METHOD"] ?? "GET";
  $action = (string) ($_GET["action"] ?? "");
  try {
    if ($action === "login") {
      if ($method !== "POST") {
        cd_blog_json(405, ["ok" => false, "error" => "method"]);
      }
      if (!cd_rate_limit("blog_login", 8, 900)) {
        cd_blog_json(429, ["ok" => false, "error" => "rate_limit"]);
      }
      $pdo = cd_blog_pdo();
      $body = cd_blog_read_json();
      $session = cd_blog_login($pdo, trim((string) ($body["user"] ?? "")), (string) ($body["pass"] ?? ""));
      if ($session === null) {
        $admin = cd_blog_config_admin();
        cd_blog_json(401, ["ok" => false, "error" => $admin === null ? "admin_not_configured" : "login_failed"]);
      }
      $token = cd_blog_start_session($pdo, $session["id"]);
      cd_blog_json(200, ["ok" => true, "token" => $token, "role" => $session["role"]]);
    }

    $pdo = cd_blog_pdo();

    if ($action === "published" && $method === "GET") {
      $stmt = $pdo->query("SELECT * FROM blog_posts WHERE " . cd_blog_public_where() . " ORDER BY updated_at DESC LIMIT 100");
      $rows = [];
      foreach ($stmt as $row) {
        $rows[] = cd_blog_summary($row);
      }
      cd_blog_json(200, ["ok" => true, "rows" => $rows], false);
    }

    if ($action === "view" && $method === "GET") {
      $slug = cd_blog_clean_slug((string) ($_GET["slug"] ?? ""));
      $lang = (string) ($_GET["lang"] ?? "");
      if ($slug === "" || ($lang !== "en" && $lang !== "hi")) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      if (cd_rate_limit("view_" . $lang . "_" . $slug, 1, 1800)) {
        $stmt = $pdo->prepare("UPDATE blog_posts SET views = views + 1 WHERE slug = ? AND lang = ? AND " . cd_blog_public_where());
        $stmt->execute([$slug, $lang]);
      }
      cd_blog_json(200, ["ok" => true], false);
    }

    if ($action === "comments" && $method === "GET") {
      $slug = cd_blog_clean_slug((string) ($_GET["slug"] ?? ""));
      $lang = (string) ($_GET["lang"] ?? "");
      if ($slug === "" || ($lang !== "en" && $lang !== "hi")) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $stmt = $pdo->prepare("SELECT id, name, body, created_at FROM blog_comments WHERE post_slug = ? AND lang = ? AND status = 'approved' ORDER BY id DESC LIMIT 30");
      $stmt->execute([$slug, $lang]);
      cd_blog_json(200, ["ok" => true, "rows" => $stmt->fetchAll()], false);
    }

    if ($action === "comment" && $method === "POST") {
      if (!cd_rate_limit("blog_comment", 5, 3600)) {
        cd_blog_json(429, ["ok" => false, "error" => "rate_limit"]);
      }
      $body = cd_blog_read_json();
      if (trim((string) ($body["website"] ?? "")) !== "") {
        cd_blog_json(200, ["ok" => true]);
      }
      $slug = cd_blog_clean_slug((string) ($body["slug"] ?? ""));
      $lang = (string) ($body["lang"] ?? "");
      $name = trim((string) ($body["name"] ?? ""));
      $text = trim((string) ($body["body"] ?? ""));
      if ($slug === "" || ($lang !== "en" && $lang !== "hi") || mb_strlen($name) < 2 || mb_strlen($name) > 80 || mb_strlen($text) < 4 || mb_strlen($text) > 1000) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $stmt = $pdo->prepare("INSERT INTO blog_comments (post_slug, lang, name, body, status) VALUES (?, ?, ?, ?, 'pending')");
      $stmt->execute([$slug, $lang, $name, $text]);
      cd_blog_json(200, ["ok" => true]);
    }

    $session = cd_blog_session($pdo);
    if ($session === null) {
      cd_blog_json(401, ["ok" => false, "error" => "login_required"]);
    }
    $admin = $session["role"] === "admin";

    if ($action === "list" && $method === "GET") {
      $stmt = $pdo->query("SELECT id, slug, lang, title, status, category, updated_at, views FROM blog_posts ORDER BY updated_at DESC LIMIT 200");
      cd_blog_json(200, ["ok" => true, "rows" => $stmt->fetchAll(), "role" => $session["role"]]);
    }
    if ($action === "get" && $method === "GET") {
      $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ?");
      $stmt->execute([(int) ($_GET["id"] ?? 0)]);
      $row = $stmt->fetch();
      if (!is_array($row)) {
        cd_blog_json(404, ["ok" => false, "error" => "missing"]);
      }
      $row["faqs"] = cd_blog_faqs_text((string) $row["faqs"]);
      cd_blog_json(200, ["ok" => true, "row" => $row]);
    }
    if ($action === "save" && $method === "POST") {
      $id = cd_blog_save($pdo, cd_blog_read_json(), $session["id"]);
      cd_blog_json(200, ["ok" => true, "id" => $id]);
    }
    if ($action === "delete" && $method === "POST") {
      if (!$admin) {
        cd_blog_json(403, ["ok" => false, "error" => "forbidden"]);
      }
      $body = cd_blog_read_json();
      $ids = isset($body["ids"]) && is_array($body["ids"]) ? $body["ids"] : [(int) ($body["id"] ?? 0)];
      $ids = array_values(array_unique(array_filter(array_map("intval", $ids), static fn ($id) => $id > 0)));
      if ($ids === [] || count($ids) > 50) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $marks = implode(",", array_fill(0, count($ids), "?"));
      $pdo->prepare("DELETE FROM blog_revisions WHERE post_id IN ($marks)")->execute($ids);
      $pdo->prepare("DELETE FROM blog_posts WHERE id IN ($marks)")->execute($ids);
      cd_blog_json(200, ["ok" => true]);
    }
    if ($action === "bulk" && $method === "POST") {
      $body = cd_blog_read_json();
      $status = (string) ($body["status"] ?? "");
      if (!in_array($status, ["draft", "scheduled", "published"], true)) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $ids = isset($body["ids"]) && is_array($body["ids"]) ? array_values(array_filter(array_map("intval", $body["ids"]))) : [];
      if ($ids === [] || count($ids) > 50) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $marks = implode(",", array_fill(0, count($ids), "?"));
      $pdo->prepare("UPDATE blog_posts SET status = ? WHERE id IN ($marks)")->execute(array_merge([$status], $ids));
      cd_blog_json(200, ["ok" => true]);
    }
    if ($action === "revisions" && $method === "GET") {
      $stmt = $pdo->prepare("SELECT id, created_at FROM blog_revisions WHERE post_id = ? ORDER BY id DESC LIMIT 20");
      $stmt->execute([(int) ($_GET["id"] ?? 0)]);
      cd_blog_json(200, ["ok" => true, "rows" => $stmt->fetchAll()]);
    }
    if ($action === "restore" && $method === "POST") {
      $body = cd_blog_read_json();
      $stmt = $pdo->prepare("SELECT post_id, snapshot FROM blog_revisions WHERE id = ?");
      $stmt->execute([(int) ($body["id"] ?? 0)]);
      $rev = $stmt->fetch();
      if (!is_array($rev)) {
        cd_blog_json(404, ["ok" => false, "error" => "missing"]);
      }
      $snap = json_decode((string) $rev["snapshot"], true);
      if (!is_array($snap)) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $snap["id"] = (int) $rev["post_id"];
      $snap["faqs"] = cd_blog_faqs_text((string) ($snap["faqs"] ?? "[]"));
      $snap["pair_slug"] = $snap["pair_slug"] ?? "";
      cd_blog_save($pdo, $snap, $session["id"]);
      cd_blog_json(200, ["ok" => true]);
    }
    if ($action === "upload" && $method === "POST") {
      if (!isset($_FILES["image"]) || !is_array($_FILES["image"])) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $file = $_FILES["image"];
      if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $file["size"] < 1 || (int) $file["size"] > 2000000) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $info = @getimagesize((string) $file["tmp_name"]);
      $mime = is_array($info) ? (string) ($info["mime"] ?? "") : "";
      $ext = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"][$mime] ?? "";
      if ($ext === "") {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $dir = dirname(__DIR__) . "/uploads/blog";
      if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        cd_blog_json(500, ["ok" => false, "error" => "upload_failed"]);
      }
      $name = bin2hex(random_bytes(12)) . "." . $ext;
      $dest = $dir . "/" . $name;
      if (!move_uploaded_file((string) $file["tmp_name"], $dest)) {
        cd_blog_json(500, ["ok" => false, "error" => "upload_failed"]);
      }
      cd_blog_json(200, ["ok" => true, "url" => "/uploads/blog/" . $name]);
    }
    if ($action === "comments_admin" && $method === "GET") {
      $stmt = $pdo->query("SELECT id, post_slug, lang, name, body, status, created_at FROM blog_comments ORDER BY FIELD(status, 'pending', 'approved', 'rejected'), id DESC LIMIT 100");
      cd_blog_json(200, ["ok" => true, "rows" => $stmt->fetchAll()]);
    }
    if ($action === "comment_status" && $method === "POST") {
      $body = cd_blog_read_json();
      $status = (string) ($body["status"] ?? "");
      if (!in_array($status, ["pending", "approved", "rejected"], true)) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $stmt = $pdo->prepare("UPDATE blog_comments SET status = ? WHERE id = ?");
      $stmt->execute([$status, (int) ($body["id"] ?? 0)]);
      cd_blog_json(200, ["ok" => true]);
    }
    if ($action === "authors" && $method === "GET") {
      $stmt = $pdo->query("SELECT id, name, bio, photo FROM blog_authors ORDER BY name");
      cd_blog_json(200, ["ok" => true, "rows" => $stmt->fetchAll()]);
    }
    if ($action === "author_save" && $method === "POST") {
      $body = cd_blog_read_json();
      $name = trim((string) ($body["name"] ?? ""));
      $bio = trim((string) ($body["bio"] ?? ""));
      $photo = trim((string) ($body["photo"] ?? ""));
      if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || mb_strlen($bio) > 500 || !cd_blog_image_ok($photo)) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $stmt = $pdo->prepare("INSERT INTO blog_authors (name, bio, photo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE bio = VALUES(bio), photo = VALUES(photo)");
      $stmt->execute([$name, $bio, $photo]);
      cd_blog_json(200, ["ok" => true]);
    }
    if ($action === "subscribers" && $method === "GET") {
      if (!$admin) {
        cd_blog_json(403, ["ok" => false, "error" => "forbidden"]);
      }
      $count = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_subscribers")->fetchColumn();
      $rows = $pdo->query("SELECT email, source, created_at FROM newsletter_subscribers ORDER BY id DESC LIMIT 30")->fetchAll();
      cd_blog_json(200, ["ok" => true, "count" => $count, "rows" => $rows]);
    }
    if ($action === "users" && $method === "GET") {
      if (!$admin) {
        cd_blog_json(403, ["ok" => false, "error" => "forbidden"]);
      }
      $stmt = $pdo->query("SELECT id, username, role, created_at FROM blog_users ORDER BY id");
      cd_blog_json(200, ["ok" => true, "rows" => $stmt->fetchAll()]);
    }
    if ($action === "user_save" && $method === "POST") {
      if (!$admin) {
        cd_blog_json(403, ["ok" => false, "error" => "forbidden"]);
      }
      $body = cd_blog_read_json();
      $username = trim((string) ($body["username"] ?? ""));
      $password = (string) ($body["password"] ?? "");
      $role = (string) ($body["role"] ?? "editor");
      if (!preg_match("/^[a-zA-Z0-9._-]{3,60}$/", $username) || strlen($password) < 10 || strlen($password) > 200 || !in_array($role, ["admin", "editor"], true)) {
        cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
      }
      $stmt = $pdo->prepare("INSERT INTO blog_users (username, pass_hash, role) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE pass_hash = VALUES(pass_hash), role = VALUES(role)");
      $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role]);
      cd_blog_json(200, ["ok" => true]);
    }
    if ($action === "logout" && $method === "POST") {
      $token = cd_blog_token();
      if ($token !== "") {
        $pdo->prepare("DELETE FROM blog_sessions WHERE token_hash = ?")->execute([hash("sha256", $token)]);
      }
      cd_blog_json(200, ["ok" => true]);
    }
    cd_blog_json(404, ["ok" => false, "error" => "unknown"]);
  } catch (InvalidArgumentException $error) {
    cd_blog_json(400, ["ok" => false, "error" => "invalid"]);
  } catch (RuntimeException $error) {
    $message = $error->getMessage() === "database_not_configured" ? "database_not_configured" : "server";
    cd_blog_json($message === "database_not_configured" ? 503 : 500, ["ok" => false, "error" => $message]);
  } catch (Throwable $error) {
    cd_blog_json(500, ["ok" => false, "error" => "server"]);
  }
}

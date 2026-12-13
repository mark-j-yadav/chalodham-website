<?php

require __DIR__ . "/api/blog-lib.php";

header("Content-Type: application/xml; charset=utf-8");
header("X-Content-Type-Options: nosniff");

$urls = "";
try {
  $pdo = cd_blog_pdo();
  $stmt = $pdo->query("SELECT slug, lang, pair_slug, updated_at FROM blog_posts WHERE " . cd_blog_public_where() . " ORDER BY updated_at DESC LIMIT 500");
  foreach ($stmt as $row) {
    $lang = (string) $row["lang"];
    $slug = (string) $row["slug"];
    if (!preg_match("/^[a-z0-9-]{3,160}$/", $slug) || ($lang !== "en" && $lang !== "hi")) {
      continue;
    }
    $loc = $lang === "hi" ? "https://chalodham.in/blog/hi/" . $slug : "https://chalodham.in/blog/" . $slug;
    $last = substr((string) $row["updated_at"], 0, 10);
    $urls .= "<url><loc>" . htmlspecialchars($loc, ENT_XML1) . "</loc><lastmod>" . htmlspecialchars($last, ENT_XML1) . "</lastmod></url>\n";
  }
} catch (Throwable $error) {
  $urls = "";
}

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n" . $urls . "</urlset>\n";

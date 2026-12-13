<?php

require __DIR__ . "/blog-lib.php";

header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: no-referrer");

$slug = cd_blog_clean_slug((string) ($_GET["slug"] ?? ""));
$lang = (string) ($_GET["lang"] ?? "en");
if ($slug === "" || ($lang !== "en" && $lang !== "hi")) {
  http_response_code(404);
  echo "Not found";
  exit;
}

try {
  $pdo = cd_blog_pdo();
  $preview = cd_blog_session($pdo) !== null;
  $post = cd_blog_find($pdo, $slug, $lang, $preview);
} catch (Throwable $error) {
  http_response_code(503);
  echo "This article is not available.";
  exit;
}

if ($post === null) {
  http_response_code(404);
  echo "Not found";
  exit;
}

$hi = $lang === "hi";
$path = $hi ? "/blog/hi/" . $slug : "/blog/" . $slug;
$pair = cd_blog_clean_slug((string) $post["pair_slug"]);
$pairHref = $pair === "" ? "" : ($hi ? "https://chalodham.in/blog/" . $pair : "https://chalodham.in/blog/hi/" . $pair);
$canonical = trim((string) $post["canonical"]);
if ($canonical === "") {
  $canonical = "https://chalodham.in" . $path;
}
$title = trim((string) $post["seo_title"]);
if ($title === "") {
  $title = (string) $post["title"] . " | Chalodham";
}
$description = (string) $post["description"];
$image = (string) $post["image"];
if ($image === "") {
  $image = "/og.jpg";
}
$imageUrl = str_starts_with($image, "https://") ? $image : "https://chalodham.in" . $image;
$faqs = json_decode((string) $post["faqs"], true);
if (!is_array($faqs)) {
  $faqs = [];
}
$published = substr((string) ($post["publish_at"] ?: $post["created_at"]), 0, 10);
$updated = substr((string) $post["updated_at"], 0, 10);
$schema = [
  "@context" => "https://schema.org",
  "@type" => "BlogPosting",
  "headline" => (string) $post["title"],
  "description" => $description,
  "datePublished" => $published,
  "dateModified" => $updated,
  "inLanguage" => $hi ? "hi-IN" : "en-IN",
  "mainEntityOfPage" => $canonical,
  "author" => ["@type" => "Organization", "name" => (string) ($post["author"] ?: "ChaloDham")],
  "publisher" => ["@type" => "Organization", "name" => "ChaloDham", "url" => "https://chalodham.in"],
  "image" => ["@type" => "ImageObject", "url" => $imageUrl, "width" => 1200, "height" => 630],
];
$faqEntities = [];
foreach ($faqs as $faq) {
  if (!is_array($faq)) {
    continue;
  }
  $faqEntities[] = [
    "@type" => "Question",
    "name" => (string) ($faq["q"] ?? ""),
    "acceptedAnswer" => ["@type" => "Answer", "text" => (string) ($faq["a"] ?? "")],
  ];
}
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
header("Content-Type: text/html; charset=utf-8");
if ((string) $post["status"] !== "published") {
  header("X-Robots-Tag: noindex, nofollow");
}
?>
<!doctype html>
<html lang="<?= $hi ? "hi" : "en" ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $e($title) ?></title>
  <meta name="description" content="<?= $e($description) ?>">
  <link rel="canonical" href="<?= $e($canonical) ?>">
  <meta property="og:type" content="article">
  <meta property="og:title" content="<?= $e($title) ?>">
  <meta property="og:description" content="<?= $e($description) ?>">
  <meta property="og:url" content="<?= $e($canonical) ?>">
  <meta property="og:image" content="<?= $e($imageUrl) ?>">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= $e($title) ?>">
  <meta name="twitter:description" content="<?= $e($description) ?>">
  <meta name="twitter:image" content="<?= $e($imageUrl) ?>">
  <link rel="alternate" hreflang="<?= $hi ? "hi-IN" : "en-IN" ?>" href="<?= $e($canonical) ?>">
  <?php if ($pairHref !== "") { ?>
  <link rel="alternate" hreflang="<?= $hi ? "en-IN" : "hi-IN" ?>" href="<?= $e($pairHref) ?>">
  <link rel="alternate" hreflang="x-default" href="<?= $e($hi ? $pairHref : $canonical) ?>">
  <?php } ?>
  <script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <?php if ($faqEntities !== []) { ?>
  <script type="application/ld+json"><?= json_encode(["@context" => "https://schema.org", "@type" => "FAQPage", "mainEntity" => $faqEntities], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <?php } ?>
  <style>
    body { margin: 0; background: #fff8ee; color: #3b2416; font: 18px/1.7 Georgia, "Noto Serif Devanagari", serif; }
    header, main, footer { max-width: 760px; margin: 0 auto; padding: 24px 20px; }
    a { color: #6b3414; }
    h1, h2, h3 { color: #6b3414; line-height: 1.25; }
    img { width: 100%; height: auto; border-radius: 16px; }
    .cta { display: inline-block; margin: 8px 8px 0 0; padding: 8px 14px; border-radius: 999px; background: #6b3414; color: #fff; text-decoration: none; font-size: 15px; }
    ul { padding-left: 1.2rem; }
  </style>
</head>
<body>
  <header>
    <nav aria-label="Breadcrumb"><a href="/">Home</a> / <a href="/blog">Blog</a> / <?= $e((string) $post["title"]) ?></nav>
    <h1><?= $e((string) $post["title"]) ?></h1>
    <p><?= $e((string) ($post["author"] ?: "ChaloDham Yatra Desk")) ?> · <?= $e($published) ?> · <?= $hi ? "अपडेट" : "Updated" ?> <?= $e($updated) ?></p>
    <?php if ($pairHref !== "") { ?><p><a href="<?= $e($pairHref) ?>"><?= $hi ? "Read in English" : "हिंदी में पढ़ें" ?></a></p><?php } ?>
  </header>
  <main>
    <img src="<?= $e($image) ?>" alt="<?= $e((string) ($post["image_alt"] ?: $post["title"])) ?>" width="1200" height="630">
    <?= cd_blog_body_html((string) $post["body"]) ?>
    <?php if ($faqEntities !== []) { ?>
      <h2><?= $hi ? "अक्सर पूछे जाने वाले प्रश्न" : "Frequently asked questions" ?></h2>
      <?php foreach ($faqs as $faq) { if (!is_array($faq)) continue; ?>
        <h3><?= $e((string) ($faq["q"] ?? "")) ?></h3>
        <p><?= $e((string) ($faq["a"] ?? "")) ?></p>
      <?php } ?>
    <?php } ?>
    <p>
      <a class="cta" href="/kundli/2027"><?= $hi ? "कुंडली देखें" : "Get your kundli analysis" ?></a>
      <a class="cta" href="/destinations"><?= $hi ? "और धाम" : "Explore destinations" ?></a>
      <a class="cta" href="/blog"><?= $hi ? "और गाइड" : "More guides" ?></a>
    </p>
    <?php if (trim((string) $post["author_bio"]) !== "") { ?><p><?= $e((string) $post["author_bio"]) ?></p><?php } ?>
  </main>
  <footer><a href="https://chalodham.in/">ChaloDham</a></footer>
</body>
</html>

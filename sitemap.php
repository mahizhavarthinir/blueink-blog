<?php
/**
 * Dynamic XML Sitemap (Published Posts & Categories Only)
 * Never exposes unpublished drafts or scheduled posts.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();

header('Content-Type: application/xml; charset=UTF-8');

$posts = $pdo->query(
    "SELECT id, slug, COALESCE(updated_at, published_at, created_at) AS lastmod
     FROM posts
     WHERE status = 'published'
     ORDER BY COALESCE(published_at, created_at) DESC"
)->fetchAll();

$categories = $pdo->query('SELECT slug, created_at FROM categories ORDER BY name ASC')->fetchAll();

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

$homeUrl = canonicalUrl($pdo, '');
echo "  <url><loc>" . e($homeUrl) . "</loc><changefreq>daily</changefreq><priority>1.0</priority></url>\n";
echo "  <url><loc>" . e(canonicalUrl($pdo, 'categories.php')) . "</loc><changefreq>weekly</changefreq><priority>0.7</priority></url>\n";

foreach ($categories as $cat) {
    $url = canonicalUrl($pdo, 'index.php?category=' . urlencode((string) $cat['slug']));
    echo "  <url><loc>" . e($url) . "</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>\n";
}

foreach ($posts as $post) {
    $url = canonicalUrl($pdo, 'view_post.php?id=' . (int) $post['id']);
    $lastmod = date('c', strtotime((string) $post['lastmod']) ?: time());
    echo "  <url><loc>" . e($url) . "</loc><lastmod>" . e($lastmod) . "</lastmod><changefreq>monthly</changefreq><priority>0.8</priority></url>\n";
}

echo '</urlset>' . "\n";

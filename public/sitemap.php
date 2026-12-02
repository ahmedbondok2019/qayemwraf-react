<?php
/**
 * Dynamic Paginated Sitemap Engine for Qayem & Raf (https://qayemwraf.com)
 * - 100% live & dynamic from backend API with 10-minute file cache (?refresh=1 to bust)
 * - Split into Sitemap Index (/sitemap.xml) + paginated child sitemaps (/sitemap-pages.xml,
 *   /sitemap-categories.xml, /sitemap-products-1.xml, /sitemap-products-2.xml, ...)
 * - Safe chunk limit (250 products = 500 localized URLs per file) so it never times out or breaks
 * - Pure valid XML for Googlebot / search engines / ?format=xml
 * - Branded interactive HTML with clickable links & search for human browsers
 */

declare(strict_types=1);

$CONFIG = [
    'site_url'             => 'https://qayemwraf.com',
    'api_base'             => 'https://admin.qayemwraf.com/api/v1',
    'brand_ar'             => 'قايم ورف',
    'brand_en'             => 'Qayem & Raf',
    'subtitle_ar'          => 'خريطة موقع ديناميكية مُحدّثة تلقائياً من المتجر تضم جميع الصفحات والأقسام ومنتجات المشغولات المعدنية وأنظمة التخزين والأرفف والمشاريع والمقالات باللغتين العربية والإنجليزية.',
    'has_brands'           => false,
    'has_blogs'            => true,
    'brand_endpoint'       => '/brands',
    'brand_key'            => 'slug',
    'product_mode'         => 'paginated',
    'products_per_sitemap' => 250, // 250 products * 2 languages = 500 URLs per sitemap file
    'cache_ttl'            => 600, // 10 minutes live cache
    'theme'                => [
        'bg'            => '#fafaf9',
        'text'          => '#0f172a',
        'hero_bg'       => 'linear-gradient(135deg, #0f172a 0%, #1e293b 60%, #334155 100%)',
        'hero_border'   => '#fbbf24',
        'hero_text'     => '#ffffff',
        'primary'       => '#b45309',
        'primary_dark'  => '#0f172a',
        'primary_light' => '#fef3c7',
        'border'        => '#e7e5e4',
        'hover_bg'      => '#fffbeb',
        'btn_bg'        => '#fbbf24',
        'btn_text'      => '#0f172a',
    ],
];

$STATIC_ROUTES = [
    ['path' => '', 'changefreq' => 'daily', 'priority' => '1.0'],
    ['path' => '/products', 'changefreq' => 'daily', 'priority' => '0.95'],
    ['path' => '/categories', 'changefreq' => 'weekly', 'priority' => '0.9'],
    ['path' => '/brands', 'changefreq' => 'weekly', 'priority' => '0.85'],
    ['path' => '/flash-deals', 'changefreq' => 'daily', 'priority' => '0.85'],
    ['path' => '/best-sellers', 'changefreq' => 'daily', 'priority' => '0.85'],
    ['path' => '/offers', 'changefreq' => 'daily', 'priority' => '0.85'],
    ['path' => '/projects', 'changefreq' => 'weekly', 'priority' => '0.9'],
    ['path' => '/blogs', 'changefreq' => 'daily', 'priority' => '0.85'],
    ['path' => '/about', 'changefreq' => 'monthly', 'priority' => '0.75'],
    ['path' => '/contact', 'changefreq' => 'monthly', 'priority' => '0.75'],
    ['path' => '/faq', 'changefreq' => 'monthly', 'priority' => '0.7'],
    ['path' => '/privacy', 'changefreq' => 'yearly', 'priority' => '0.5'],
    ['path' => '/terms', 'changefreq' => 'yearly', 'priority' => '0.5'],
    ['path' => '/sitemap', 'changefreq' => 'weekly', 'priority' => '0.6'],
];

function httpGetJson(string $url): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: ar',
                'lang: ar',
                'User-Agent: SitemapGenerator/2.0',
            ],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body !== false && $status >= 200 && $status < 300) {
            $decoded = json_decode($body, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => 8,
            'header'  => "Accept: application/json\r\nAccept-Language: ar\r\nlang: ar\r\n",
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return null;
    }
    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : null;
}

function extractArray(?array $payload): array {
    if (!$payload) return [];
    if (array_is_list($payload)) return $payload;
    if (isset($payload['data']) && is_array($payload['data'])) {
        if (array_is_list($payload['data'])) return $payload['data'];
        if (isset($payload['data']['data']) && is_array($payload['data']['data'])) return $payload['data']['data'];
        if (isset($payload['data']['items']) && is_array($payload['data']['items'])) return $payload['data']['items'];
        if (isset($payload['data']['products']) && is_array($payload['data']['products'])) return $payload['data']['products'];
    }
    return [];
}

function fetchPaginated(string $apiBase, string $endpoint, int $maxPages = 50): array {
    $results = [];
    $seen = [];
    $page = 1;

    while ($page <= $maxPages) {
        $sep = str_contains($endpoint, '?') ? '&' : '?';
        $payload = httpGetJson($apiBase . $endpoint . $sep . 'page=' . $page);
        if (!$payload) break;

        $items = extractArray($payload);
        $added = 0;
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $key = $item['id'] ?? $item['slug'] ?? null;
            if ($key !== null && isset($seen[$key])) continue;
            if ($key !== null) $seen[$key] = true;
            $results[] = $item;
            $added++;
        }

        $lastPage = (int) (
            $payload['meta']['last_page']
            ?? $payload['data']['meta']['last_page']
            ?? $payload['data']['last_page']
            ?? $payload['last_page']
            ?? 1
        );

        if ($page >= $lastPage || count($items) === 0 || $added === 0) break;
        $page++;
    }

    return $results;
}

function flattenCategories(array $categories): array {
    $flat = [];
    $seen = [];
    $walk = function (array $list) use (&$walk, &$flat, &$seen): void {
        foreach ($list as $item) {
            if (!is_array($item)) continue;
            $key = $item['id'] ?? $item['slug'] ?? null;
            if ($key !== null && isset($seen[$key])) continue;
            if ($key !== null) $seen[$key] = true;
            $flat[] = $item;
            $children = $item['sub_categories'] ?? $item['children'] ?? [];
            if (is_array($children) && count($children) > 0) {
                $walk($children);
            }
        }
    };
    $walk($categories);
    return $flat;
}

function formatDate(?string $raw): string {
    $today = gmdate('Y-m-d');
    if (!$raw) return $today;
    $datePart = explode('T', $raw)[0];
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePart) ? $datePart : $today;
}

function loadLiveData(array $config): array {
    $cacheKey = 'sitemap_cache_' . md5($config['site_url'] . '|' . $config['api_base']);
    $cacheFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $cacheKey . '.json';
    $forceRefresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';

    if (!$forceRefresh && is_file($cacheFile) && (time() - filemtime($cacheFile)) < $config['cache_ttl']) {
        $cached = @json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached['generated_at'])) {
            return $cached;
        }
    }

    $apiBase = $config['api_base'];

    // 1. Categories
    $categories = flattenCategories(extractArray(httpGetJson($apiBase . '/categories')));

    // 2. Brands
    $brands = [];
    if ($config['has_brands']) {
        $brands = extractArray(httpGetJson($apiBase . $config['brand_endpoint']));
    }

    // 3. Products
    $products = [];
    if ($config['product_mode'] === 'collections') {
        $seen = [];
        foreach (['/products', '/latestProducts', '/bestProducts', '/topSeller', '/flashDeals', '/mostviewedProducts'] as $ep) {
            foreach (extractArray(httpGetJson($apiBase . $ep)) as $p) {
                if (!is_array($p)) continue;
                $id = $p['id'] ?? $p['slug'] ?? null;
                if ($id !== null && !isset($seen[$id])) {
                    $seen[$id] = true;
                    $products[] = $p;
                }
            }
        }
    } else {
        $products = fetchPaginated($apiBase, '/products?per_page=100', 100);
    }

    // 4. Blogs
    $blogs = [];
    if ($config['has_blogs']) {
        $blogs = fetchPaginated($apiBase, '/blogs?per_page=50', 30);
    }

    $data = [
        'generated_at' => gmdate('Y-m-d'),
        'categories'   => array_values(array_map(static fn($c) => [
            'slug'       => (string) ($c['slug'] ?? $c['id'] ?? ''),
            'title'      => (string) ($c['name_ar'] ?? $c['title'] ?? $c['name'] ?? ''),
            'updated_at' => formatDate($c['updated_at'] ?? null),
        ], $categories)),
        'brands'       => array_values(array_map(static fn($b) => [
            'slug'       => (string) ($config['brand_key'] === 'id' ? ($b['id'] ?? $b['slug'] ?? '') : ($b['slug'] ?? $b['id'] ?? '')),
            'title'      => (string) ($b['name_ar'] ?? $b['title'] ?? $b['name'] ?? ''),
            'updated_at' => formatDate($b['updated_at'] ?? null),
        ], $brands)),
        'products'     => array_values(array_map(static fn($p) => [
            'slug'       => (string) ($p['slug'] ?? $p['id'] ?? ''),
            'title'      => (string) ($p['name_ar'] ?? $p['title'] ?? $p['name'] ?? ''),
            'updated_at' => formatDate($p['updated_at'] ?? null),
        ], $products)),
        'blogs'        => array_values(array_map(static fn($b) => [
            'slug'       => (string) ($b['slug'] ?? $b['id'] ?? ''),
            'title'      => (string) ($b['title_ar'] ?? $b['title'] ?? ''),
            'updated_at' => formatDate($b['updated_at'] ?? $b['published_at'] ?? $b['created_at'] ?? null),
        ], $blogs)),
    ];

    @file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE));
    return $data;
}

function buildLocalizedEntries(string $siteUrl, array $routes): array {
    $entries = [];
    foreach ($routes as $r) {
        $p = $r['path'];
        $norm = $p === '' ? '' : (str_starts_with($p, '/') ? $p : '/' . $p);
        $arUrl = $siteUrl . '/ar' . $norm;
        $enUrl = $siteUrl . '/en' . $norm;
        $lastmod = $r['lastmod'] ?? gmdate('Y-m-d');
        $changefreq = $r['changefreq'] ?? 'weekly';
        $priority = $r['priority'] ?? '0.8';
        $label = $r['label'] ?? '';

        foreach (['ar' => $arUrl, 'en' => $enUrl] as $lang => $loc) {
            $entries[] = [
                'loc'        => $loc,
                'ar'         => $arUrl,
                'en'         => $enUrl,
                'lastmod'    => $lastmod,
                'changefreq' => $changefreq,
                'priority'   => $priority,
                'lang'       => $lang,
                'label'      => $label,
            ];
        }
    }
    return $entries;
}

function isBrowserRequest(): bool {
    if (isset($_GET['format']) && strtolower((string) $_GET['format']) === 'xml') {
        return false;
    }
    if (isset($_GET['view']) && strtolower((string) $_GET['view']) === 'html') {
        return true;
    }
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/google|bot|crawl|spider|slurp|mediapartners|inspectiontool|headless|curl|wget|python|postman|screaming frog|lighthouse|ahrefs|semrush|bing|yandex|facebookexternalhit|whatsapp|telegram/i', $ua)) {
        return false;
    }
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $fetchDest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
    $fetchMode = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
    return str_contains($accept, 'text/html') && $fetchDest === 'document' && $fetchMode === 'navigate';
}

function esc(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

$data = loadLiveData($CONFIG);
$siteUrl = $CONFIG['site_url'];
$today = $data['generated_at'] ?? gmdate('Y-m-d');
$perPage = $CONFIG['products_per_sitemap'];
$productCount = count($data['products']);
$productPages = max(1, (int) ceil($productCount / $perPage));

// Build Sitemap Index list
$childSitemaps = [
    [
        'id'    => 'pages',
        'loc'   => $siteUrl . '/sitemap-pages.xml',
        'title' => 'الصفحات الرئيسية للمتجر',
        'count' => count($STATIC_ROUTES) * 2,
        'lastmod' => $today,
    ],
    [
        'id'    => 'categories',
        'loc'   => $siteUrl . '/sitemap-categories.xml',
        'title' => 'الأقسام والتصنيفات',
        'count' => count($data['categories']) * 2,
        'lastmod' => $today,
    ],
];

if ($CONFIG['has_brands'] && count($data['brands']) > 0) {
    $childSitemaps[] = [
        'id'    => 'brands',
        'loc'   => $siteUrl . '/sitemap-brands.xml',
        'title' => 'العلامات التجارية والتوكيلات',
        'count' => count($data['brands']) * 2,
        'lastmod' => $today,
    ];
}

for ($p = 1; $p <= $productPages; $p++) {
    $sliceCount = count(array_slice($data['products'], ($p - 1) * $perPage, $perPage));
    $childSitemaps[] = [
        'id'    => 'products-' . $p,
        'loc'   => $siteUrl . '/sitemap-products-' . $p . '.xml',
        'title' => $productPages > 1 ? "المنتجات (صفحة {$p} من {$productPages})" : 'منتجات المتجر',
        'count' => $sliceCount * 2,
        'lastmod' => $today,
    ];
}

if ($CONFIG['has_blogs'] && count($data['blogs']) > 0) {
    $childSitemaps[] = [
        'id'    => 'blogs',
        'loc'   => $siteUrl . '/sitemap-blogs.xml',
        'title' => 'المدونة والمقالات',
        'count' => count($data['blogs']) * 2,
        'lastmod' => $today,
    ];
}

$part = isset($_GET['part']) ? trim((string) $_GET['part']) : '';
$isIndex = ($part === '');
$entries = [];
$pageTitle = 'فهرس خريطة الموقع (Sitemap Index)';

if (!$isIndex) {
    if ($part === 'pages') {
        $pageTitle = 'الصفحات الرئيسية للمتجر';
        $routes = array_map(static fn($r) => [
            'path' => $r['path'], 'changefreq' => $r['changefreq'], 'priority' => $r['priority'], 'lastmod' => $today, 'label' => $r['path'] ?: '/',
        ], $STATIC_ROUTES);
        $entries = buildLocalizedEntries($siteUrl, $routes);
    } elseif ($part === 'categories') {
        $pageTitle = 'الأقسام والتصنيفات';
        $routes = [];
        foreach ($data['categories'] as $c) {
            if ($c['slug'] === '') continue;
            $routes[] = ['path' => '/category/' . rawurlencode($c['slug']), 'changefreq' => 'weekly', 'priority' => '0.85', 'lastmod' => $c['updated_at'], 'label' => $c['title']];
        }
        $entries = buildLocalizedEntries($siteUrl, $routes);
    } elseif ($part === 'brands') {
        $pageTitle = 'العلامات التجارية والتوكيلات';
        $routes = [];
        foreach ($data['brands'] as $b) {
            if ($b['slug'] === '') continue;
            $routes[] = ['path' => '/brand/' . rawurlencode($b['slug']), 'changefreq' => 'weekly', 'priority' => '0.8', 'lastmod' => $b['updated_at'], 'label' => $b['title']];
        }
        $entries = buildLocalizedEntries($siteUrl, $routes);
    } elseif ($part === 'blogs') {
        $pageTitle = 'المدونة والمقالات';
        $routes = [];
        foreach ($data['blogs'] as $b) {
            if ($b['slug'] === '') continue;
            $routes[] = ['path' => '/blogs/' . rawurlencode($b['slug']), 'changefreq' => 'weekly', 'priority' => '0.75', 'lastmod' => $b['updated_at'], 'label' => $b['title']];
        }
        $entries = buildLocalizedEntries($siteUrl, $routes);
    } elseif (preg_match('/^products-(\d+)$/', $part, $m)) {
        $pNum = max(1, (int) $m[1]);
        $pageTitle = $productPages > 1 ? "منتجات المتجر (صفحة {$pNum} من {$productPages})" : 'منتجات المتجر';
        $slice = array_slice($data['products'], ($pNum - 1) * $perPage, $perPage);
        $routes = [];
        foreach ($slice as $p) {
            if ($p['slug'] === '') continue;
            $routes[] = ['path' => '/products/' . rawurlencode($p['slug']), 'changefreq' => 'daily', 'priority' => '0.9', 'lastmod' => $p['updated_at'], 'label' => $p['title']];
        }
        $entries = buildLocalizedEntries($siteUrl, $routes);
    } else {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "Sitemap part not found.";
        exit;
    }
}

header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, follow');

// ── XML OUTPUT (Googlebot, Bingbot, Search Console, curl, ?format=xml) ──
if (!isBrowserRequest()) {
    header('Content-Type: application/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?xml-stylesheet type="text/css" href="/css/sitemap_css/main-sitemap.css"?>' . "\n";
    if ($isIndex) {
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($childSitemaps as $sm) {
            echo "  <sitemap>\n";
            echo "    <loc>" . esc($sm['loc']) . "</loc>\n";
            echo "    <lastmod>" . esc($sm['lastmod']) . "</lastmod>\n";
            echo "  </sitemap>\n";
        }
        echo "</sitemapindex>\n";
    } else {
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        foreach ($entries as $e) {
            echo "  <url>\n";
            echo "    <loc>" . esc($e['loc']) . "</loc>\n";
            echo '    <xhtml:link rel="alternate" hreflang="ar" href="' . esc($e['ar']) . '" />' . "\n";
            echo '    <xhtml:link rel="alternate" hreflang="en" href="' . esc($e['en']) . '" />' . "\n";
            echo '    <xhtml:link rel="alternate" hreflang="x-default" href="' . esc($e['ar']) . '" />' . "\n";
            echo "    <lastmod>" . esc($e['lastmod']) . "</lastmod>\n";
            echo "    <changefreq>" . esc($e['changefreq']) . "</changefreq>\n";
            echo "    <priority>" . esc($e['priority']) . "</priority>\n";
            echo "  </url>\n";
        }
        echo "</urlset>\n";
    }
    exit;
}

// ── BRANDED INTERACTIVE HTML OUTPUT FOR HUMAN BROWSERS (CLICKABLE LINKS!) ──
header('Content-Type: text/html; charset=UTF-8');
$t = $CONFIG['theme'];
$totalAllUrls = array_sum(array_column($childSitemaps, 'count'));
$currentRawUrl = ($isIndex ? '/sitemap.xml' : '/sitemap-' . $part . '.xml') . '?format=xml';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, follow" />
  <title><?= esc($pageTitle) ?> | <?= esc($CONFIG['brand_ar']) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" />
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      background: <?= $t['bg'] ?>;
      color: <?= $t['text'] ?>;
      line-height: 1.6;
      min-height: 100vh;
    }
    .hero {
      background: <?= $t['hero_bg'] ?>;
      color: <?= $t['hero_text'] ?>;
      padding: 34px 20px 46px;
      border-bottom: 4px solid <?= $t['hero_border'] ?>;
    }
    .container { max-width: 1180px; margin: 0 auto; padding: 0 16px; }
    .hero-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; }
    .badge {
      display: inline-flex; align-items: center; gap: 8px;
      background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.28);
      padding: 4px 14px; border-radius: 999px; font-size: 12px; font-weight: 700; margin-bottom: 10px;
    }
    .dot { width: 8px; height: 8px; border-radius: 50%; background: #34d399; display: inline-block; }
    h1 { font-size: 26px; font-weight: 800; margin-bottom: 6px; }
    .subtitle { font-size: 14px; opacity: 0.88; max-width: 700px; }
    .actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .btn {
      display: inline-flex; align-items: center; gap: 6px; padding: 9px 18px;
      border-radius: 999px; font-size: 13px; font-weight: 700; text-decoration: none; transition: opacity .2s;
    }
    .btn:hover { opacity: 0.9; }
    .btn-main { background: <?= $t['btn_bg'] ?>; color: <?= $t['btn_text'] ?>; }
    .btn-ghost { background: rgba(255,255,255,0.12); color: <?= $t['hero_text'] ?>; border: 1px solid rgba(255,255,255,0.32); }
    .stats {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px;
      margin-top: -24px; margin-bottom: 22px; position: relative; z-index: 2;
    }
    .stat {
      background: #fff; border: 1px solid <?= $t['border'] ?>; border-radius: 16px;
      padding: 15px 18px; box-shadow: 0 4px 16px rgba(0,0,0,0.05);
    }
    .stat-val { font-size: 24px; font-weight: 800; color: <?= $t['primary'] ?>; line-height: 1.2; }
    .stat-lbl { font-size: 12px; font-weight: 600; color: #64748b; margin-top: 2px; }
    .toolbar {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 12px; margin-bottom: 16px;
    }
    .search {
      flex: 1; min-width: 240px; max-width: 440px; height: 42px; padding: 0 16px;
      border: 1px solid <?= $t['border'] ?>; border-radius: 999px; background: #fff;
      font-family: inherit; font-size: 13px; outline: none;
    }
    .search:focus { border-color: <?= $t['primary'] ?>; }
    .card {
      background: #fff; border: 1px solid <?= $t['border'] ?>; border-radius: 18px;
      overflow: hidden; box-shadow: 0 6px 24px rgba(0,0,0,0.05); margin-bottom: 34px;
    }
    .card-head {
      padding: 15px 20px; background: rgba(0,0,0,0.02); border-bottom: 1px solid <?= $t['border'] ?>;
      display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;
    }
    .card-head h2 { font-size: 15px; font-weight: 800; }
    .card-head span { font-size: 12px; color: #64748b; font-weight: 600; }
    .table-wrap { width: 100%; overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th {
      text-align: right; padding: 12px 16px; background: <?= $t['primary_light'] ?>;
      color: <?= $t['primary_dark'] ?>; font-weight: 800; font-size: 12px;
      border-bottom: 1px solid <?= $t['border'] ?>; white-space: nowrap;
    }
    td { padding: 12px 16px; border-bottom: 1px solid <?= $t['border'] ?>; vertical-align: middle; }
    tbody tr:hover { background: <?= $t['hover_bg'] ?>; }
    .url-cell { direction: ltr; text-align: left; max-width: 540px; word-break: break-all; }
    .url-cell a { color: <?= $t['primary'] ?>; text-decoration: none; font-weight: 700; }
    .url-cell a:hover { color: <?= $t['primary_dark'] ?>; text-decoration: underline; }
    .pill {
      display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap;
    }
    .pill-main { background: <?= $t['primary_light'] ?>; color: <?= $t['primary'] ?>; }
    .pill-muted { background: #f1f5f9; color: #475569; }
    .num { color: #94a3b8; font-weight: 700; width: 44px; }
    .date { direction: ltr; text-align: right; color: #64748b; font-size: 12px; white-space: nowrap; }
    footer { text-align: center; padding: 0 16px 32px; font-size: 12px; color: #64748b; }
    footer a { color: <?= $t['primary'] ?>; text-decoration: none; font-weight: 700; }
  </style>
</head>
<body>
  <header class="hero">
    <div class="container">
      <div class="hero-top">
        <div>
          <div class="badge"><span class="dot"></span><span>خريطة موقع ديناميكية حية • <?= esc($CONFIG['brand_ar']) ?></span></div>
          <h1><?= esc($pageTitle) ?></h1>
          <p class="subtitle"><?= esc($CONFIG['subtitle_ar']) ?></p>
        </div>
        <div class="actions">
          <?php if (!$isIndex): ?>
            <a class="btn btn-main" href="/sitemap.xml">← العودة لفهرس الخرائط</a>
          <?php else: ?>
            <a class="btn btn-main" href="<?= esc($siteUrl) ?>/ar">زيارة المتجر</a>
          <?php endif; ?>
          <a class="btn btn-ghost" href="<?= esc($siteUrl) ?>/ar/sitemap">خريطة الموقع التفاعلية</a>
          <a class="btn btn-ghost" href="<?= esc($currentRawUrl) ?>" target="_blank">عرض XML الخام</a>
        </div>
      </div>
    </div>
  </header>

  <main class="container">
    <section class="stats">
      <?php if ($isIndex): ?>
        <div class="stat"><div class="stat-val"><?= count($childSitemaps) ?></div><div class="stat-lbl">خرائط فرعية مقسّمة</div></div>
        <div class="stat"><div class="stat-val"><?= $totalAllUrls ?></div><div class="stat-lbl">إجمالي الروابط الحية (AR + EN)</div></div>
        <div class="stat"><div class="stat-val"><?= $productCount ?></div><div class="stat-lbl">منتج في المتجر (حد <?= $perPage ?>/خريطة)</div></div>
        <div class="stat"><div class="stat-val"><?= count($data['categories']) ?></div><div class="stat-lbl">قسم وتصنيف</div></div>
      <?php else: ?>
        <div class="stat"><div class="stat-val"><?= count($entries) ?></div><div class="stat-lbl">روابط هذه الخريطة</div></div>
        <div class="stat"><div class="stat-val"><?= count($entries) / 2 ?></div><div class="stat-lbl">صفحة فريدة (عربي + إنجليزي)</div></div>
        <div class="stat"><div class="stat-val"><?= esc($today) ?></div><div class="stat-lbl">آخر تحديث ديناميكي</div></div>
      <?php endif; ?>
    </section>

    <div class="toolbar">
      <input id="q" class="search" type="search" placeholder="ابحث داخل الروابط..." oninput="filterRows(this.value)" />
    </div>

    <section class="card">
      <div class="card-head">
        <h2><?= $isIndex ? 'الخرائط الفرعية (Sitemap Index)' : 'قائمة الروابط القابلة للضغط (URLs)' ?></h2>
        <span>متوافق مع Google Search Console • يتجدد تلقائياً مع كل محتوى جديد</span>
      </div>
      <div class="table-wrap">
        <table id="sm-table">
          <?php if ($isIndex): ?>
            <thead>
              <tr><th>#</th><th>القسم</th><th>رابط الخريطة الفرعية</th><th>عدد الروابط</th><th>آخر تحديث</th></tr>
            </thead>
            <tbody>
              <?php foreach ($childSitemaps as $idx => $sm): ?>
                <tr>
                  <td class="num"><?= $idx + 1 ?></td>
                  <td><strong><?= esc($sm['title']) ?></strong></td>
                  <td class="url-cell"><a href="<?= esc($sm['loc']) ?>"><?= esc($sm['loc']) ?></a></td>
                  <td><span class="pill pill-main"><?= (int) $sm['count'] ?> رابط</span></td>
                  <td class="date"><?= esc($sm['lastmod']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          <?php else: ?>
            <thead>
              <tr><th>#</th><th>الرابط (اضغط للفتح)</th><th>الوصف</th><th>الأولوية</th><th>التحديث</th><th>آخر تعديل</th></tr>
            </thead>
            <tbody>
              <?php foreach ($entries as $idx => $e): ?>
                <tr>
                  <td class="num"><?= $idx + 1 ?></td>
                  <td class="url-cell"><a href="<?= esc($e['loc']) ?>" target="_blank" rel="noopener"><?= esc($e['loc']) ?></a></td>
                  <td><?= esc($e['label'] ?: '-') ?></td>
                  <td><span class="pill pill-main"><?= esc($e['priority']) ?></span></td>
                  <td><span class="pill pill-muted"><?= esc($e['changefreq']) ?></span></td>
                  <td class="date"><?= esc($e['lastmod']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          <?php endif; ?>
        </table>
      </div>
    </section>
  </main>

  <footer>
    خريطة موقع ديناميكية لـ <a href="<?= esc($siteUrl) ?>"><?= esc($CONFIG['brand_ar']) ?> (<?= esc($CONFIG['brand_en']) ?>)</a>
  </footer>

  <script>
    function filterRows(q) {
      q = (q || '').trim().toLowerCase();
      document.querySelectorAll('#sm-table tbody tr').forEach(function(tr) {
        tr.style.display = !q || tr.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
      });
    }
  </script>
</body>
</html>

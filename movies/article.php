<?php
require __DIR__ . '/content.php';
require __DIR__ . '/ads.php';
$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
$slug = preg_replace('/[^a-z0-9-]/', '', $slug);
$post = $moviePosts[$slug] ?? null;
if (!$post) {
    http_response_code(404);
    $pageTitle = 'Movie Blog नहीं मिला | MovieKendra';
} else {
    $pageTitle = $post['title'] . ' | MovieKendra';
}
function movie_article_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$description = $post ? $post['excerpt'] : 'Latest और trending movies पर लंबे हिंदी ब्लॉग पढ़ें।';
$related = [];
if ($post) {
    foreach ($moviePosts as $key => $candidate) {
        if ($key !== $slug && ($candidate['category'] === $post['category'] || count($related) < 3)) {
            $related[$key] = $candidate;
            if (count($related) >= 3) break;
        }
    }
}
?>
<!doctype html>
<html lang="hi">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#111827">
<title><?=movie_article_h($pageTitle)?></title>
<meta name="description" content="<?=movie_article_h($description)?>">
<meta name="robots" content="index,follow">
<?php if($post): ?><link rel="canonical" href="https://billkendra.com/movies/<?=rawurlencode($slug)?>/"><?php endif; ?>
<style>
:root{--ink:#182033;--muted:#687488;--gold:#b77a28;--paper:#f6f7fb;--line:#e4e7ef;--dark:#111827}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Noto Sans Devanagari","Segoe UI",sans-serif;line-height:1.85}a{color:inherit;text-decoration:none}.wrap{width:min(930px,calc(100% - 34px));margin:auto}
header{background:#111827;color:#fff;border-bottom:1px solid #263247}.nav{min-height:64px;display:flex;align-items:center;justify-content:space-between;gap:14px}.brand{font-size:17px;font-weight:900}.brand span{color:#efbf70}.back{font-size:12px;font-weight:850;color:#efbf70}
main{padding:23px 0 60px}.crumb{font-size:11px;color:#8490a4;margin:5px 0 20px}.crumb a{color:#a6691f;font-weight:850}.article{background:#fff;border:1px solid var(--line);border-radius:18px;padding:clamp(22px,5vw,48px);box-shadow:0 15px 40px #1720330a}.eyebrow{font-size:10px;text-transform:uppercase;letter-spacing:1.5px;color:#a66a22;font-weight:950}.article h1{font-size:clamp(28px,5vw,43px);line-height:1.3;letter-spacing:-1px;margin:10px 0 12px;color:#172033}.meta{display:flex;gap:9px;flex-wrap:wrap;font-size:11px;color:#788396;padding-bottom:18px;border-bottom:1px solid #edf0f4;margin-bottom:22px}.meta span{background:#f4f6fa;padding:5px 9px;border-radius:30px}.article p,.article li{font-size:15px;color:#586477}.article h2{font-size:21px;line-height:1.45;margin:29px 0 8px;color:#26334b}.article ul{padding-left:22px}.article li{padding:3px 0}.sources{margin-top:28px;padding:18px 19px;border-radius:13px;background:#f7f8fb;border:1px solid var(--line)}.sources h2{font-size:16px;margin:0 0 9px}.sources ul{margin:0;padding-left:19px}.sources li{font-size:12px;color:#69758a}.sources a{color:#9a611d;font-weight:800;text-decoration:underline;text-underline-offset:2px}.disclaimer{margin-top:20px;color:#8791a1;font-size:10px;line-height:1.7}.related{margin-top:27px}.related h2{font-size:18px}.related-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.related a{background:#fff;border:1px solid var(--line);border-radius:12px;padding:13px;color:#8a571d;font-size:12px;font-weight:850;line-height:1.55}.related a small{display:block;color:#8b95a5;font-size:10px;margin-bottom:4px}
footer{background:#111827;color:#adb8c9;border-top:1px solid #263247;padding:19px 0;font-size:11px}.foot{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}.foot a{color:#efbf70;font-weight:800}
@media(max-width:620px){.wrap{width:calc(100% - 26px)}main{padding-top:16px}.article{padding:22px 17px}.article p,.article li{font-size:14px}.article h2{font-size:19px}.related-grid{grid-template-columns:1fr}.brand{font-size:15px}}
</style>
</head>
<body>
<header><div class="wrap nav"><a class="brand" href="/movies/">🎬 <span>MovieKendra</span></a><a class="back" href="/movies/">← सभी Movie Blogs</a></div></header>
<div class="wrap" id="bk-movies-ad-slot"><?=$moviesBannerHtml?></div>
<main class="wrap">
<div class="crumb"><a href="/">होम</a> / <a href="/movies/">Latest Movies</a> / <?= $post ? movie_article_h($post['category']) : 'Blog' ?></div>
<?php if(!$post): ?>
<article class="article"><div class="eyebrow">404 · Blog not found</div><h1>यह Movie Blog नहीं मिला</h1><p>यह पेज उपलब्ध नहीं है। सभी फिल्म ब्लॉग देखने के लिए MovieKendra पर लौटें।</p><a class="back" href="/movies/">सभी Movie Blogs देखें ↗</a></article>
<?php else: ?>
<article class="article">
<div class="eyebrow"><?=movie_article_h($post['category'])?> · MovieKendra</div>
<h1><?=movie_article_h($post['title'])?></h1>
<div class="meta"><span>रिलीज: <?=movie_article_h($post['release'])?></span><span>स्थिति: <?=movie_article_h($post['status'])?></span><span>पढ़ने का समय: <?=movie_article_h($post['reading'])?></span><span>जानकारी अपडेट: 30 दिसंबर 2026</span></div>
<?=$post['body']?>
<?php if(!empty($post['sources'])): ?><div class="sources"><h2>Sources &amp; Further Reading</h2><ul><?php foreach($post['sources'] as $source): ?><li><a href="<?=movie_article_h($source['url'])?>" target="_blank" rel="noopener noreferrer"><?=movie_article_h($source['label'])?></a></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="disclaimer">यह मौलिक जानकारीपरक ब्लॉग है, आधिकारिक समीक्षा या निर्माता का बयान नहीं। तथ्य प्रकाशन-तिथि तक उपलब्ध सार्वजनिक स्रोतों पर आधारित हैं; रिलीज, कलाकार, classification, collection और streaming विवरण बदल सकते हैं। कोई फिल्म पोस्टर, trailer, screenplay या copyrighted artwork यहाँ दोबारा प्रकाशित नहीं किया गया है।</div>
</article>
<?php if($related): ?><section class="related"><h2>और Movie Blogs पढ़ें</h2><div class="related-grid"><?php foreach($related as $key=>$item): ?><a href="/movies/<?=rawurlencode($key)?>/"><small><?=movie_article_h($item['category'])?> · <?=movie_article_h($item['release'])?></small><?=movie_article_h($item['title'])?> ↗</a><?php endforeach; ?></div></section><?php endif; ?>
<?php endif; ?>
</main>
<?php if ($moviesNativeHtml !== '') echo $moviesNativeHtml; ?>
<footer><div class="wrap foot"><span>© <?=date('Y')?> MovieKendra · BillKendra</span><a href="/">BillKendra Home</a></div></footer>
<script src="/includes/analytics.js?v=20261229-3" defer></script>
</body></html>

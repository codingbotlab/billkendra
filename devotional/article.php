<?php
require __DIR__ . '/content.php';
require __DIR__ . '/ads.php';
$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
$slug = preg_replace('/[^a-z0-9-]/', '', $slug);
$post = $devotionalPosts[$slug] ?? null;
if (!$post) {
    http_response_code(404);
    $pageTitle = 'लेख नहीं मिला | भक्ति संसार';
} else {
    $pageTitle = $post['title'] . ' | भक्ति संसार';
}
function devotional_escape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$description = $post ? $post['excerpt'] : 'भक्ति संसार पर आरती, भजन, मंत्र और पूजा से जुड़े हिंदी लेख पढ़ें।';
$related = [];
if ($post) {
    foreach ($devotionalPosts as $key=>$candidate) {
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

<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#fff8eb">
<title><?=devotional_escape($pageTitle)?></title>
<meta name="description" content="<?=devotional_escape($description)?>">
<meta name="robots" content="index,follow">
<?php if($post): ?><link rel="canonical" href="https://billkendra.com/devotional/<?=rawurlencode($slug)?>/"><?php endif; ?>
<style>
:root{--ink:#342419;--muted:#756557;--saffron:#a94c17;--gold:#d99b35;--paper:#fffaf1;--line:#f0e4d1;--deep:#422514}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Noto Sans Devanagari","Segoe UI",sans-serif;line-height:1.8}a{color:inherit;text-decoration:none}.wrap{width:min(900px,calc(100% - 34px));margin:auto}
header{border-bottom:1px solid var(--line);background:#fffaf1}.nav{height:66px;display:flex;align-items:center;justify-content:space-between}.brand{font-weight:900;font-size:18px;color:#422514}.brand span{color:#a94c17}.back{font-size:13px;font-weight:800;color:#a94c17}
main{padding:26px 0 62px}.crumb{font-size:12px;color:#97836e;margin:6px 0 24px}.crumb a{color:#a9581d;font-weight:800}.article{background:#fff;border:1px solid var(--line);border-radius:18px;padding:clamp(22px,5vw,48px);box-shadow:0 15px 40px #74451a0a}.eyebrow{font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#a9581d;font-weight:900}.article h1{font-size:clamp(29px,5vw,43px);line-height:1.25;letter-spacing:-1px;margin:10px 0 10px;color:#422514}.meta{font-size:12px;color:#94816a;padding-bottom:20px;border-bottom:1px solid #f2e9dc;margin-bottom:24px}.article p,.article li{font-size:15px;color:#665545}.article h2{font-size:21px;line-height:1.4;margin:28px 0 8px;color:#58351c}.article ul,.article ol{padding-left:23px}.article li{padding:3px 0}.article .mantra{padding:14px 16px;background:#fff3df;border:1px solid #f2dfbd;border-radius:12px;color:#954a19;font-size:20px;font-weight:850;text-align:center}.article .chalisa-doha{margin:18px 0;padding:15px 17px;border:1px solid #f0dfc4;border-radius:13px;background:#fff8ec}.article .chalisa-doha h2{margin:3px 0 10px;text-align:center;font-size:17px}.article .chalisa-doha p{margin:8px 0;text-align:center;font-family:serif;font-size:17px;line-height:2;color:#78461f}.article .chalisa-verses{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin:16px 0}.article .chalisa-verses .verse{display:flex;align-items:flex-start;gap:10px;padding:11px 12px;border:1px solid #f1e7d8;border-radius:10px;background:#fffdfa}.article .chalisa-verses .verse-no{flex:0 0 25px;height:25px;display:grid;place-items:center;border-radius:8px;background:#fff0d7;color:#9a531f;font-size:10px;font-weight:900}.article .chalisa-verses .verse p{margin:0;color:#5f4936;font-family:serif;font-size:14px;line-height:1.95}.article blockquote{margin:14px 0;padding:15px 18px;border-left:4px solid #d99b35;background:#fff8ec;border-radius:0 10px 10px 0;color:#7a4a23;font-size:15px;font-weight:700}.disclaimer{margin-top:25px;padding:14px 16px;background:#fff8ec;border:1px solid var(--line);border-radius:12px;color:#846f57;font-size:11px;line-height:1.75}.related{margin-top:28px}.related h2{font-size:19px}.related-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.related a{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px;color:#7b461d;font-size:12px;font-weight:800;line-height:1.5}.related a small{display:block;color:#9a8a76;font-size:10px;margin-bottom:5px}
footer{border-top:1px solid var(--line);padding:20px 0;color:#94816a;font-size:11px}.foot{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}
@media(max-width:620px){.wrap{width:calc(100% - 26px)}main{padding-top:18px}.article{padding:22px 17px}.article p,.article li{font-size:14px}.article .chalisa-verses{grid-template-columns:1fr}.article .chalisa-doha p{font-size:15px}.related-grid{grid-template-columns:1fr}.brand{font-size:16px}}
</style>
</head>
<body>
<header><div class="wrap nav"><a class="brand" href="/devotional/">ॐ <span>भक्ति संसार</span></a><a class="back" href="/devotional/">← सभी लेख</a></div></header>
<div class="wrap" id="bk-devotional-ad-slot"><?=$devotionalBannerHtml?></div>
<main class="wrap">
<div class="crumb"><a href="/">होम</a> / <a href="/devotional/">भक्ति संसार</a> / <?= $post ? devotional_escape($post['category']) : 'लेख' ?></div>
<?php if(!$post): ?>
<article class="article"><div class="eyebrow">404 · लेख उपलब्ध नहीं</div><h1>यह लेख नहीं मिला</h1><p>यह पेज हटाया गया हो सकता है या इसका पता गलत है। सभी उपलब्ध लेख देखने के लिए भक्ति संसार पर लौटें।</p><a class="back" href="/devotional/">भक्ति संसार पर जाएँ ↗</a></article>
<?php else: ?>
<article class="article">
<div class="eyebrow"><?=devotional_escape($post['category'])?> · भक्ति संसार</div>
<h1><?=devotional_escape($post['title'])?></h1>
<div class="meta">पढ़ने का समय: <?=devotional_escape($post['reading'])?> · हिंदी लेख</div>
<?=$post['body']?>
<div class="disclaimer">यह जानकारीपरक और मौलिक लेख है। पूजा-पद्धति और परंपराएँ परिवार तथा क्षेत्र के अनुसार अलग हो सकती हैं। किसी अन्य कलाकार या प्रकाशक के गीत, पूरे बोल या रिकॉर्डिंग को दोबारा प्रकाशित करने से पहले उसके अधिकार और अनुमति की जाँच करें।</div>
</article>
<?php if($related): ?><section class="related"><h2>इसी विषय के अन्य लेख</h2><div class="related-grid"><?php foreach($related as $key=>$item): ?><a href="/devotional/<?=rawurlencode($key)?>/"><small><?=devotional_escape($item['category'])?></small><?=devotional_escape($item['title'])?> ↗</a><?php endforeach; ?></div></section><?php endif; ?>
<?php endif; ?>
</main>
<?php if ($devotionalNativeHtml !== '') echo $devotionalNativeHtml; ?>
<footer><div class="wrap foot"><span>© <?=date('Y')?> भक्ति संसार · BillKendra</span><a class="back" href="/">BillKendra Home</a></div></footer>
<script src="/includes/analytics.js?v=20261229-3" defer></script>
</body></html>

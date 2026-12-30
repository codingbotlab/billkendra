<?php
require __DIR__ . '/content.php';
require __DIR__ . '/ads.php';
$movieCategories = ['सभी फिल्में','बॉलीवुड','पैन-इंडिया','हॉलीवुड','दक्षिण भारतीय','आने वाली'];
$totalMovies = count($moviePosts);
function movie_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="hi">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#111827">
<title>Latest & Trending Movies 2026 – हिंदी Movie Blogs | BillKendra</title>
<meta name="description" content="भारत की latest और trending फिल्मों पर लंबे हिंदी ब्लॉग, कहानी का परिचय, कलाकार, रिलीज जानकारी और spoiler-free movie guides पढ़ें।">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://billkendra.com/movies/">
<style>
:root{--ink:#151c2b;--muted:#667085;--dark:#111827;--panel:#1c2638;--gold:#f2b95d;--paper:#f6f7fb;--line:#e4e7ef;--white:#fff}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Noto Sans Devanagari","Segoe UI",sans-serif}a{color:inherit;text-decoration:none}.wrap{width:min(1140px,calc(100% - 36px));margin:auto}
header{position:sticky;top:0;z-index:10;background:#111827f5;color:#fff;border-bottom:1px solid #263247;backdrop-filter:blur(14px)}.nav{min-height:68px;display:flex;align-items:center;justify-content:space-between;gap:16px}.brand{display:flex;align-items:center;gap:10px;font-size:18px;font-weight:900;letter-spacing:-.5px}.brand-mark{width:37px;height:37px;border-radius:11px;background:linear-gradient(145deg,#f6c56d,#ad641e);display:grid;place-items:center;color:#24180b;font-size:19px}.brand small{display:block;font-size:9px;letter-spacing:.8px;color:#aab4c6;font-weight:700;margin-top:3px}.navlinks{display:flex;align-items:center;gap:18px;font-size:12px;font-weight:750;color:#c6cfdd}.navlinks a:hover{color:var(--gold)}.menu{display:none;border:1px solid #364359;border-radius:9px;background:#1c2638;color:#fff;padding:9px 12px;font-weight:800}
.hero{background:radial-gradient(ellipse at 85% 10%,#37435b 0,transparent 37%),linear-gradient(125deg,#111827,#1c2638);color:#fff;padding:57px 0 44px}.hero-grid{display:grid;grid-template-columns:1.2fr .8fr;align-items:center;gap:30px}.eyebrow{color:var(--gold);font-size:11px;font-weight:900;letter-spacing:1.7px;text-transform:uppercase}.hero h1{font-size:clamp(35px,5.4vw,58px);letter-spacing:-1.8px;line-height:1.08;margin:12px 0 15px}.hero p{color:#c1cbd9;max-width:700px;line-height:1.8;font-size:15px;margin:0}.hero-note{font-size:11px;color:#93a1b7;margin-top:18px}.hero-art{min-height:215px;border:1px solid #536078;border-radius:22px;background:linear-gradient(145deg,#26334a,#151d2c);display:grid;place-items:center;text-align:center;padding:22px;box-shadow:0 22px 55px #0004}.film-reel{font-size:76px;line-height:1;color:#f2b95d;text-shadow:0 10px 30px #f2b95d36}.hero-art strong{display:block;margin-top:12px;font-size:14px}.hero-art span{display:block;margin-top:5px;color:#aeb9c9;font-size:11px}
main{padding:35px 0 65px}.intro{display:flex;justify-content:space-between;align-items:end;gap:18px}.intro h2{font-size:27px;letter-spacing:-.7px;margin:0 0 6px}.intro p{margin:0;color:var(--muted);font-size:13px;line-height:1.6}.count{white-space:nowrap;border-radius:30px;background:#fff2d9;color:#88510e;padding:8px 12px;font-size:11px;font-weight:900}
.filters-wrap{margin:20px 0 22px}.search-row{display:flex;gap:10px;align-items:center}.search{width:100%;min-height:47px;border-radius:11px;border:1px solid var(--line);background:#fff;padding:0 15px;outline:none;font:inherit}.search:focus{border-color:#d99f43;box-shadow:0 0 0 3px #d99f431a}.filters{display:flex;gap:8px;overflow:auto;margin-top:11px;padding-bottom:4px}.filter{flex:0 0 auto;border:1px solid #e2e5ed;border-radius:30px;background:#fff;color:#667085;padding:9px 13px;font:750 12px inherit;cursor:pointer}.filter.active{background:#172033;border-color:#172033;color:#fff}.filter-count{font-size:10px;margin-left:5px;opacity:.7}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}.card{background:#fff;border:1px solid var(--line);border-radius:16px;overflow:hidden;display:flex;flex-direction:column;min-height:296px;transition:transform .18s,box-shadow .18s,border-color .18s}.card:hover{transform:translateY(-3px);border-color:#cbd1df;box-shadow:0 15px 35px #1c2b4411}.card[hidden]{display:none!important}.poster{min-height:112px;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:16px 19px;background:linear-gradient(130deg,#253147,#111827);color:#fff}.poster .symbol{font-size:37px;color:#f2bc65}.poster .tag{font-size:9px;text-transform:uppercase;letter-spacing:1.1px;font-weight:900;color:#f3cb86}.card-content{padding:17px 18px 18px;display:flex;flex-direction:column;flex:1}.category{font-size:10px;color:#a26a22;font-weight:900;letter-spacing:1px;text-transform:uppercase}.card h3{font-size:17px;line-height:1.45;margin:7px 0 8px}.card p{margin:0 0 15px;color:#687386;font-size:12px;line-height:1.7;flex:1}.meta{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding-top:12px;border-top:1px solid #edf0f4}.meta small{font-size:10px;color:#8a94a4}.read{font-size:12px;font-weight:900;color:#9a5b16}.status{font-size:10px;background:#f1f4fa;color:#4d5b70;padding:5px 8px;border-radius:30px;font-weight:800}
.trend-note{margin:25px 0 0;padding:17px 19px;background:#fff;border:1px solid var(--line);border-radius:13px;color:#687386;font-size:11px;line-height:1.8}.trend-note strong{color:#283448}
.empty{display:none;padding:32px;border:1px dashed #cfd5e1;border-radius:13px;text-align:center;color:#748095;background:#fff}
footer{background:#111827;color:#aeb8c8;padding:22px 0;font-size:11px}.foot{display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap}.foot a{color:#f3c36d;font-weight:800}
@media(max-width:850px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.hero-grid{grid-template-columns:1fr 230px}}
@media(max-width:620px){.wrap{width:calc(100% - 28px)}.nav{min-height:62px;flex-wrap:wrap}.menu{display:block}.navlinks{display:none;flex-basis:100%;flex-direction:column;align-items:stretch;gap:0;padding:7px;margin-bottom:10px;border:1px solid #364359;background:#1c2638;border-radius:12px}.navlinks.open{display:flex}.navlinks a{padding:11px 8px;border-bottom:1px solid #303c51}.navlinks a:last-child{border-bottom:0}.hero{padding:40px 0 30px}.hero-grid{grid-template-columns:1fr}.hero-art{min-height:140px}.film-reel{font-size:55px}.hero h1{font-size:38px}.hero p{font-size:13px}.intro{align-items:flex-start;flex-direction:column}.grid{grid-template-columns:1fr}.card{min-height:0}.poster{min-height:92px}.filters{flex-wrap:nowrap}.foot{flex-direction:column}}
</style>
</head>
<body>
<header><div class="wrap nav">
<a class="brand" href="/movies/"><span class="brand-mark">▶</span><span>MovieKendra<small>Latest &amp; Trending · BillKendra</small></span></a>
<button class="menu" id="menuBtn" type="button" aria-expanded="false">☰ मेन्यू</button>
<nav class="navlinks" id="navLinks"><a href="/movies/">होम</a><a href="#movieBlogs">सभी ब्लॉग</a><a href="/devotional/">भक्ति संसार</a><a href="/">BillKendra</a></nav>
</div></header>
<div class="wrap" id="bk-movies-ad-slot"><?=$moviesBannerHtml?></div>
<section class="hero"><div class="wrap hero-grid"><div>
<div class="eyebrow">Cinema · Stories · Reviews</div>
<h1>Latest &amp; Trending Movies</h1>
<p>भारत और दुनिया की चर्चित फिल्मों पर लंबे हिंदी ब्लॉग। कहानी का परिचय, कलाकार, निर्देशन, रिलीज जानकारी, फिल्म की खास बातें और spoiler-free पढ़ने योग्य guides—सब एक जगह।</p>
<div class="hero-note">मूल लेख · स्रोतों के लिंक · 30 दिसंबर 2026 तक उपलब्ध जानकारी</div>
</div><div class="hero-art"><div><div class="film-reel">🎬</div><strong>हर फिल्म की अपनी कहानी</strong><span>लंबे ब्लॉग · आसान हिंदी · बिना अनावश्यक spoilers</span></div></div></div></section>
<main class="wrap" id="movieBlogs">
<div class="intro"><div><h2>Trending Movie Blogs</h2><p>नए releases, 2026 की चर्चित भारतीय फिल्में और upcoming cinema</p></div><span class="count"><?=$totalMovies?> लंबे ब्लॉग</span></div>
<div class="filters-wrap"><div class="search-row"><input class="search" id="movieSearch" type="search" placeholder="फिल्म, कलाकार या category खोजें…" aria-label="फिल्म और ब्लॉग खोजें"></div>
<div class="filters" id="movieFilters"><?php foreach($movieCategories as $i=>$category): ?><button class="filter<?=$i===0?' active':''?>" type="button" data-category="<?=movie_h($category)?>" aria-pressed="<?=$i===0?'true':'false'?>"><?=movie_h($category)?></button><?php endforeach; ?></div></div>
<div class="grid" id="movieGrid">
<?php foreach($moviePosts as $slug=>$post): ?>
<article class="card" data-category="<?=movie_h($post['category'])?>" data-search="<?=movie_h($post['title'].' '.$post['excerpt'].' '.$post['category'].' '.$post['release'])?>">
<div class="poster"><span class="tag"><?=movie_h($post['category'])?></span><span class="symbol">🎞</span></div>
<div class="card-content"><div class="category">Movie Blog · <?=movie_h($post['release'])?></div><h3><?=movie_h($post['title'])?></h3><p><?=movie_h($post['excerpt'])?></p>
<div class="meta"><small><?=movie_h($post['reading'])?> पढ़ने का समय · <?=movie_h($post['status'])?></small><a class="read" href="/movies/<?=rawurlencode($slug)?>/">पूरा ब्लॉग पढ़ें ↗</a></div></div>
</article>
<?php endforeach; ?>
</div>
<div class="empty" id="emptyState">इस खोज से मेल खाता ब्लॉग नहीं मिला। फिल्म या कलाकार का दूसरा नाम खोजें।</div>
<div class="trend-note"><strong>Trending कैसे तय किया गया है?</strong> यह पेज आधिकारिक रिलीज जानकारी, समाचार स्रोतों और IMDb की सालाना popularity list को अलग-अलग संदर्भों की तरह इस्तेमाल करता है। IMDb की 2026 सूची 1 जनवरी से 30 नवंबर 2026 तक रिलीज फिल्मों के लिए थी; इसलिए दिसंबर की नई फिल्मों को उस सूची में rank नहीं किया गया है। फिल्म की लोकप्रियता, बॉक्स ऑफिस प्रदर्शन और व्यक्तिगत review अलग-अलग माप हैं।</div>
</main>
<?php if ($moviesNativeHtml !== '') echo $moviesNativeHtml; ?>
<footer><div class="wrap foot"><span>© <?=date('Y')?> MovieKendra · BillKendra</span><span><a href="/">BillKendra Home</a> · <a href="/devotional/">Devotional</a> · <a href="/contact.php">Contact</a></span></div></footer>
<script>
const cards=[...document.querySelectorAll('.card')], search=document.getElementById('movieSearch'), filters=[...document.querySelectorAll('.filter')], empty=document.getElementById('emptyState');
let chosen='सभी फिल्में';
function applyFilters(){const q=(search.value||'').trim().toLocaleLowerCase('hi');let visible=0;cards.forEach(card=>{const category=chosen==='सभी फिल्में'||card.dataset.category===chosen;const match=!q||(card.dataset.search||'').toLocaleLowerCase('hi').includes(q);card.hidden=!(category&&match);if(!card.hidden)visible++;});empty.style.display=visible?'none':'block';}
filters.forEach(button=>button.addEventListener('click',()=>{chosen=button.dataset.category;filters.forEach(item=>{const active=item===button;item.classList.toggle('active',active);item.setAttribute('aria-pressed',String(active));});applyFilters();}));
search.addEventListener('input',applyFilters);
document.getElementById('menuBtn').addEventListener('click',function(){const nav=document.getElementById('navLinks');const open=nav.classList.toggle('open');this.setAttribute('aria-expanded',String(open));this.textContent=open?'✕ बंद करें':'☰ मेन्यू';});
</script>
<script src="/includes/analytics.js?v=20261229-3" defer></script>
</body></html>

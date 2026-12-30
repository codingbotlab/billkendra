<?php
require __DIR__ . '/content.php';
require __DIR__ . '/ads.php';
$categories = ['सभी लेख','आरती','भजन','चालीसा','मंत्र','पूजा'];
$totalPosts = count($devotionalPosts);
?>
<!doctype html>
<html lang="hi">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#fff8eb">
<title>भक्ति संसार – आरती, भजन और पूजा से जुड़े हिंदी लेख | BillKendra</title>
<meta name="description" content="गणेश, शिव, हनुमान, श्रीकृष्ण, माँ दुर्गा, विष्णु और सरस्वती से जुड़े हिंदी आरती, भजन, मंत्र और पूजा गाइड पढ़ें।">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://billkendra.com/devotional/">
<style>
:root{--ink:#342419;--muted:#756557;--saffron:#a94c17;--gold:#d99b35;--paper:#fffaf1;--card:#fff;--line:#f0e4d1;--deep:#422514}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Noto Sans Devanagari","Segoe UI",sans-serif}a{color:inherit;text-decoration:none}.wrap{width:min(1120px,calc(100% - 36px));margin:auto}
header{position:sticky;top:0;z-index:10;background:#fffaf1ed;backdrop-filter:blur(12px);border-bottom:1px solid var(--line)}.nav{min-height:68px;display:flex;align-items:center;justify-content:space-between;gap:18px}.brand{display:flex;align-items:center;gap:10px;font-size:18px;font-weight:900;letter-spacing:-.4px}.brand-mark{height:36px;width:36px;border-radius:12px;display:grid;place-items:center;background:linear-gradient(145deg,#d98d26,#a94c17);color:#fff;font-size:20px}.brand small{display:block;color:#927f6a;font-size:10px;font-weight:650;letter-spacing:.2px;margin-top:2px}.navlinks{display:flex;align-items:center;gap:18px;color:#776552;font-size:13px;font-weight:750}.navlinks a:hover{color:var(--saffron)}.menu{display:none;border:1px solid var(--line);background:#fff;border-radius:9px;padding:9px 12px;color:var(--deep);font-weight:800}
.hero{padding:64px 0 38px;background:radial-gradient(ellipse at 85% 18%,#f9e1b5 0,transparent 36%),linear-gradient(135deg,#fff8eb,#fffdf8)}.hero-grid{display:grid;grid-template-columns:1.1fr .9fr;gap:28px;align-items:center}.eyebrow{font-size:11px;font-weight:900;letter-spacing:1.5px;color:var(--saffron);text-transform:uppercase}.hero h1{font-size:clamp(36px,5.3vw,58px);line-height:1.12;letter-spacing:-1.7px;margin:12px 0 14px;color:#422514}.hero p{font-size:16px;color:var(--muted);line-height:1.8;max-width:610px;margin:0}.hero-note{margin-top:20px;color:#8d7257;font-size:12px}.hero-art{min-height:210px;border:1px solid #f0dfc4;border-radius:24px;background:linear-gradient(150deg,#fff 0,#fff4df 100%);display:grid;place-items:center;text-align:center;padding:20px;box-shadow:0 20px 45px #8a4c1712}.om{font-family:serif;font-size:92px;line-height:1;color:#bd6d20;text-shadow:0 8px 28px #e7b65b52}.hero-art strong{display:block;font-size:15px;margin-top:10px}.hero-art span{display:block;font-size:12px;color:#927b62;margin-top:6px}
.content{padding:36px 0 70px}.section-top{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:18px}.section-top h2{font-size:26px;letter-spacing:-.6px;margin:0 0 5px}.section-top p{margin:0;color:var(--muted);font-size:13px}.count{border-radius:30px;background:#fff0d7;color:#93501c;padding:8px 12px;font-size:12px;font-weight:850;white-space:nowrap}
.controls{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:20px 0 22px}.search{flex:1 1 250px;min-height:45px;border:1px solid var(--line);border-radius:11px;background:#fff;padding:0 14px;font:inherit;outline:none}.search:focus{border-color:#d89b43;box-shadow:0 0 0 3px #d99b351c}.filters{display:flex;gap:7px;flex-wrap:wrap}.filter{border:1px solid var(--line);border-radius:30px;padding:9px 13px;background:#fff;color:#806b54;font:750 12px inherit;cursor:pointer}.filter.active{background:var(--deep);color:#fff;border-color:var(--deep)}.filter span{font-size:10px;margin-left:5px;opacity:.75}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:20px;display:flex;flex-direction:column;min-height:210px;transition:transform .18s,box-shadow .18s,border-color .18s}.card:hover{transform:translateY(-3px);box-shadow:0 13px 30px #74451a12;border-color:#e4cda9}.card[hidden]{display:none!important}.card-icon{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:#fff2dc;color:#a9581d;font-size:21px;margin-bottom:13px}.category{font-size:10px;text-transform:uppercase;letter-spacing:1px;color:#b16a2d;font-weight:900}.card h3{font-size:17px;line-height:1.4;margin:7px 0}.card p{font-size:12px;color:var(--muted);line-height:1.7;margin:0 0 17px;flex:1}.card-bottom{display:flex;align-items:center;justify-content:space-between;gap:10px}.read{font-size:12px;font-weight:850;color:var(--saffron)}.time{font-size:10px;color:#9b8a77}.empty{display:none;text-align:center;padding:36px;background:#fff;border:1px dashed #e8d8c0;border-radius:14px;color:#8b7965}
.note-panel{margin-top:30px;padding:19px 21px;border-radius:14px;background:#fff3df;border:1px solid #f2dfbd;color:#765536;font-size:12px;line-height:1.8}.note-panel strong{color:#58351c}
footer{border-top:1px solid var(--line);background:#fffdf8;padding:22px 0;color:#8c7b68;font-size:11px}.foot{display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap}.foot a{color:#9a5a26;font-weight:750}
@media(max-width:800px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.hero-grid{grid-template-columns:1fr 240px}.hero{padding:48px 0 32px}}
@media(max-width:620px){.wrap{width:calc(100% - 28px)}.nav{min-height:62px;flex-wrap:wrap}.menu{display:block}.navlinks{display:none;flex-basis:100%;flex-direction:column;align-items:stretch;gap:0;padding:8px;background:#fff;border:1px solid var(--line);border-radius:12px;margin-bottom:10px}.navlinks.open{display:flex}.navlinks a{padding:11px 9px;border-bottom:1px solid #f5eee3}.navlinks a:last-child{border-bottom:0}.hero{padding:40px 0 28px}.hero-grid{grid-template-columns:1fr}.hero-art{min-height:145px}.om{font-size:66px}.hero h1{font-size:38px}.hero p{font-size:14px}.section-top{align-items:flex-start;flex-direction:column}.grid{grid-template-columns:1fr}.card{min-height:0}.controls{align-items:stretch}.filters{overflow:auto;flex-wrap:nowrap;padding-bottom:5px}.filter{white-space:nowrap}.foot{flex-direction:column}}
</style>
</head>
<body>
<header><div class="wrap nav">
<a class="brand" href="/devotional/"><span class="brand-mark">ॐ</span><span>भक्ति संसार<small>BillKendra Devotional</small></span></a>
<button class="menu" id="menuBtn" type="button" aria-expanded="false">☰ मेन्यू</button>
<nav class="navlinks" id="navLinks"><a href="/devotional/">होम</a><a href="#articles">सभी लेख</a><a href="/#features">BillKendra</a></nav>
</div></header>
<div class="wrap" id="bk-devotional-ad-slot"><?=$devotionalBannerHtml?></div>
<main>
<section class="hero"><div class="wrap hero-grid"><div>
<div class="eyebrow">श्रद्धा · ज्ञान · भक्ति</div>
<h1>भक्ति संसार</h1>
<p>आरती, भजन, मंत्र और पूजा से जुड़ी सरल हिंदी जानकारी। भगवान के अलग-अलग स्वरूपों, भक्ति परंपराओं और पूजा के भाव को पढ़ें और समझें।</p>
<div class="hero-note">अपनी आस्था और पारिवारिक परंपरा के अनुसार पूजा करें।</div>
</div><div class="hero-art"><div><div class="om">ॐ</div><strong>शुभ विचार · सद्भाव · सेवा</strong><span>भक्ति को अच्छे कर्मों से जोड़ें</span></div></div></div></section>
<section class="content wrap" id="articles">
<div class="section-top"><div><h2>भक्ति और पूजा के लेख</h2><p>भगवान-वार जानकारी और आसान पूजा गाइड</p></div><span class="count"><?=$totalPosts?> शुरुआती लेख</span></div>
<div class="controls"><input class="search" type="search" id="postSearch" placeholder="आरती, भजन या भगवान का नाम खोजें…" aria-label="लेख खोजें"><div class="filters" id="filters">
<?php foreach($categories as $i=>$category): ?><button class="filter<?=$i===0?' active':''?>" type="button" data-category="<?=htmlspecialchars($category,ENT_QUOTES,'UTF-8')?>" aria-pressed="<?=$i===0?'true':'false'?>"><?=htmlspecialchars($category,ENT_QUOTES,'UTF-8')?></button><?php endforeach; ?>
</div></div>
<div class="grid" id="postGrid">
<?php foreach($devotionalPosts as $post): ?>
<article class="card" data-category="<?=htmlspecialchars($post['category'],ENT_QUOTES,'UTF-8')?>" data-search="<?=htmlspecialchars(strtolower($post['title'].' '.$post['excerpt'].' '.$post['category']),ENT_QUOTES,'UTF-8')?>">
<div class="card-icon"><?=($post['category']==='आरती'?'🪔':($post['category']==='भजन'?'🎵':($post['category']==='चालीसा'?'📜':($post['category']==='मंत्र'?'ॐ':'🙏'))))?></div>
<div class="category"><?=htmlspecialchars($post['category'],ENT_QUOTES,'UTF-8')?></div>
<h3><?=htmlspecialchars($post['title'],ENT_QUOTES,'UTF-8')?></h3>
<p><?=htmlspecialchars($post['excerpt'],ENT_QUOTES,'UTF-8')?></p>
<div class="card-bottom"><a class="read" href="/devotional/<?=rawurlencode(array_search($post,$devotionalPosts,true))?>/">लेख पढ़ें ↗</a><span class="time"><?=htmlspecialchars($post['reading'],ENT_QUOTES,'UTF-8')?></span></div>
</article>
<?php endforeach; ?>
</div>
<div class="empty" id="emptyState">इस खोज से मेल खाता लेख नहीं मिला। दूसरा शब्द खोजकर देखें।</div>
<div class="note-panel"><strong>लेख और सामग्री के बारे में:</strong> यहाँ दिए गए लेख और छोटी प्रार्थनाएँ मौलिक रूप से तैयार की गई हैं। किसी आधुनिक गाने/भजन के पूरे बोल या रिकॉर्डिंग को कॉपी करके प्रकाशित नहीं किया जाता। पारंपरिक आरती या अन्य पाठ जोड़ने से पहले उनके स्रोत और पुनः उपयोग की अनुमति की जाँच आवश्यक है।</div>
</section>
</main>
<?php if ($devotionalNativeHtml !== '') echo $devotionalNativeHtml; ?>
<footer><div class="wrap foot"><span>© <?=date('Y')?> भक्ति संसार · BillKendra</span><span><a href="/">BillKendra Home</a> · <a href="/contact.php">Contact</a></span></div></footer>
<script>
const cards=[...document.querySelectorAll('.card')], search=document.getElementById('postSearch'), filters=[...document.querySelectorAll('.filter')], empty=document.getElementById('emptyState');
let chosen='सभी लेख';
function applyFilters(){const q=(search.value||'').trim().toLocaleLowerCase('hi');let shown=0;cards.forEach(card=>{const category=chosen==='सभी लेख'||card.dataset.category===chosen;const text=card.dataset.search||'';const match=!q||text.includes(q);card.hidden=!(category&&match);if(!card.hidden)shown++;});empty.style.display=shown?'none':'block';}
filters.forEach(button=>button.addEventListener('click',()=>{chosen=button.dataset.category;filters.forEach(x=>{const active=x===button;x.classList.toggle('active',active);x.setAttribute('aria-pressed',String(active));});applyFilters();}));
search.addEventListener('input',applyFilters);
document.getElementById('menuBtn').addEventListener('click',function(){const n=document.getElementById('navLinks');const open=n.classList.toggle('open');this.setAttribute('aria-expanded',String(open));this.textContent=open?'✕ बंद करें':'☰ मेन्यू';});
</script>
<script src="/includes/analytics.js?v=20261229-3" defer></script>
</body></html>

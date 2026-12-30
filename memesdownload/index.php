<?php
declare(strict_types=1);
$videoDir = __DIR__ . '/videos';
$videos = [];
$allowed = ['mp4','webm','mov','m4v'];
$categoryMap = [
  'Funny' => ['funny','comedy','laugh','lol'],
  'Reaction' => ['reaction','react','shocked','surprised'],
  'Hindi' => ['hindi','desi','indian','bollywood'],
  'Anime' => ['anime','manga','naruto','one-piece'],
  'Animals' => ['cat','dog','animal','pet'],
  'Gaming' => ['game','gaming','gamer','minecraft'],
  'Green Screen' => ['green-screen','greenscreen','keying'],
  'Trending' => ['trending','viral','trend']
];
if (is_dir($videoDir)) {
  foreach (scandir($videoDir) ?: [] as $file) {
    if ($file === '.' || $file === '..') continue;
    $full = $videoDir . DIRECTORY_SEPARATOR . $file;
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!is_file($full) || !in_array($ext, $allowed, true)) continue;
    $base = strtolower(pathinfo($file, PATHINFO_FILENAME));
    $category = 'Other';
    foreach ($categoryMap as $label => $words) {
      foreach ($words as $word) {
        if (str_contains($base, $word)) { $category = $label; break 2; }
      }
    }
    $videos[] = ['name'=>$file,'size'=>filesize($full) ?: 0,'ext'=>$ext,'time'=>filemtime($full) ?: 0,'category'=>$category];
  }
}
usort($videos, static fn($a,$b) => $b['time'] <=> $a['time']);
function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
function pretty_size(int $bytes): string {
  if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2).' GB';
  if ($bytes >= 1048576) return number_format($bytes / 1048576, 1).' MB';
  return number_format(max(1,$bytes) / 1024, 0).' KB';
}
$categories = ['All','Trending','Funny','Reaction','Hindi','Anime','Animals','Gaming','Green Screen','Other'];
$featured = array_slice($videos,0,4);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#101827">
<title>Memes Download — Funny Videos, Reactions & Viral Clips | BillKendra</title>
<meta name="description" content="Browse, preview and download funny meme videos, reaction clips and short videos from BillKendra.">
<style>
:root{color-scheme:dark;--bg:#0a0f1b;--panel:#121b2b;--panel2:#182438;--line:#26354b;--text:#f4f6fb;--muted:#a0aec2;--lime:#b7f36b;--purple:#9d8cff}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--bg);color:var(--text);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}a{color:inherit;text-decoration:none}.wrap{width:min(1180px,calc(100% - 36px));margin:auto}
header{position:sticky;top:0;z-index:10;background:#0a0f1beF;border-bottom:1px solid var(--line);backdrop-filter:blur(16px)}.nav{height:68px;display:flex;align-items:center;justify-content:space-between;gap:24px}.brand{font-size:21px;font-weight:900;letter-spacing:-.8px}.brand b{color:var(--lime)}.navlinks{display:flex;align-items:center;gap:24px;font-size:13px;color:#c4cede}.navlinks a:hover{color:var(--lime)}.navright{display:flex;align-items:center;gap:14px}.upload{background:var(--lime);color:#17220b;padding:10px 15px;border-radius:9px;font-size:12px;font-weight:900}
.hero{padding:62px 0 35px;background:radial-gradient(ellipse at 78% 15%,#45387955 0,transparent 38%),radial-gradient(ellipse at 12% 0,#1d6a6240 0,transparent 34%)}.eyebrow{display:inline-flex;gap:8px;align-items:center;color:var(--lime);font-size:11px;font-weight:900;letter-spacing:1.7px;text-transform:uppercase}.eyebrow:before{content:"";width:7px;height:7px;border-radius:50%;background:var(--lime);box-shadow:0 0 14px var(--lime)}h1{font-size:clamp(38px,6vw,68px);line-height:1.02;letter-spacing:-3px;margin:17px 0 14px;max-width:780px}.hero p{max-width:650px;color:var(--muted);font-size:16px;line-height:1.7;margin:0 0 25px}.searchbar{display:flex;max-width:690px;background:#fff;border-radius:12px;padding:5px;gap:5px}.searchbar input{flex:1;min-width:0;border:0;outline:0;padding:12px 14px;font:inherit;color:#172033;background:transparent}.searchbar button{border:0;border-radius:9px;background:#172033;color:#fff;padding:0 20px;font-weight:850;cursor:pointer}.perks{display:flex;flex-wrap:wrap;gap:18px;margin-top:18px;color:#c5d0df;font-size:12px}.perks span:before{content:"✓";color:var(--lime);font-weight:900;margin-right:7px}
.categories{display:flex;gap:9px;overflow:auto;padding:15px 0 20px;scrollbar-width:thin}.chip{white-space:nowrap;border:1px solid var(--line);background:var(--panel);color:#c7d1e0;border-radius:999px;padding:9px 14px;font-size:12px;font-weight:750;cursor:pointer}.chip.active,.chip:hover{background:var(--lime);color:#15200d;border-color:var(--lime)}
.section{padding:22px 0 16px}.sectionhead{display:flex;align-items:end;justify-content:space-between;gap:14px;margin-bottom:17px}.sectionhead h2{font-size:23px;letter-spacing:-.7px;margin:0}.sectionhead p{font-size:12px;color:var(--muted);margin:6px 0 0}.sectionhead a{font-size:12px;color:var(--lime);font-weight:800}
.featured{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.feature{position:relative;min-width:0;border:1px solid var(--line);border-radius:15px;overflow:hidden;background:var(--panel)}.feature video{width:100%;aspect-ratio:16/10;display:block;object-fit:cover;background:#070b12}.feature .ftxt{padding:12px}.ftxt strong{font-size:13px;line-height:1.4;display:block;overflow-wrap:anywhere}.ftxt small{display:block;color:var(--muted);font-size:11px;margin-top:7px}.rank{position:absolute;top:9px;left:9px;background:#0a0f1bdc;color:var(--lime);border:1px solid #ffffff30;padding:5px 8px;border-radius:7px;font-size:10px;font-weight:900}
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:8px 0 15px}.count{font-size:12px;color:var(--muted)}.sort{background:var(--panel);border:1px solid var(--line);border-radius:9px;padding:9px 11px;color:var(--text);font:inherit;font-size:12px}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;padding-bottom:48px}.card{min-width:0;background:var(--panel);border:1px solid var(--line);border-radius:14px;overflow:hidden;transition:transform .18s,border-color .18s}.card:hover{transform:translateY(-3px);border-color:#667c9c}.preview{width:100%;aspect-ratio:16/10;background:#060a11;display:block;object-fit:contain}.meta{padding:12px}.name{font-size:13px;font-weight:800;overflow-wrap:anywhere;line-height:1.4;min-height:36px}.sub{display:flex;justify-content:space-between;gap:8px;color:var(--muted);font-size:10px;margin-top:8px}.actions{display:flex;gap:8px;margin-top:12px}.btn{display:inline-flex;align-items:center;justify-content:center;flex:1;min-height:37px;padding:8px 10px;border-radius:8px;background:var(--lime);color:#17220b;font-weight:900;font-size:12px}.empty{grid-column:1/-1;text-align:center;padding:50px 20px;border:1px dashed var(--line);border-radius:15px;color:var(--muted);line-height:1.8}.footer{border-top:1px solid var(--line);padding:26px 0 36px;color:var(--muted);font-size:12px;line-height:1.7}.footer strong{color:var(--text)}
@media(max-width:900px){.featured,.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.navlinks{gap:13px}}
@media(max-width:560px){.wrap{width:calc(100% - 24px)}.nav{height:60px}.navlinks{display:none}.hero{padding:42px 0 26px}h1{letter-spacing:-2px}.hero p{font-size:14px}.searchbar button{padding:0 13px}.featured,.grid{gap:10px}.featured{grid-template-columns:repeat(2,minmax(0,1fr))}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.feature .ftxt,.meta{padding:9px}.name{font-size:12px}.sectionhead h2{font-size:20px}}
</style>
</head>
<body>
<header><div class="wrap nav"><a class="brand" href="/memesdownload/">MEMES<b>✦</b></a><nav class="navlinks"><a href="#trending">Trending</a><a href="#videos">Videos</a><a href="#categories">Categories</a><a href="blog.php">Meme Blog</a></nav><div class="navright"><a class="upload" href="#upload-info">＋ Add videos</a></div></div></header>
<main class="wrap">
<section class="hero"><span class="eyebrow">Fresh meme videos · Updated when you upload</span><h1>Find your next<br>viral reaction.</h1><p>Funny clips, relatable moments and reaction videos — preview what you like and download it in one tap.</p><form class="searchbar" id="searchForm"><input id="videoSearch" type="search" placeholder="Search funny, reaction, Hindi memes…" aria-label="Search videos"><button type="submit">Search</button></form><div class="perks"><span>Free video downloads</span><span>Instant preview</span><span>No account required</span></div></section>
<section id="categories"><div class="categories"><?php foreach($categories as $cat): ?><button class="chip<?= $cat==='All'?' active':'' ?>" type="button" data-category="<?= h($cat) ?>"><?= h($cat) ?></button><?php endforeach; ?></div></section>
<?php if($featured): ?><section class="section" id="trending"><div class="sectionhead"><div><h2>🔥 Featured videos</h2><p>Recently added to the library</p></div><a href="#videos">Explore all →</a></div><div class="featured"><?php foreach($featured as $i=>$video): $src='videos/'.rawurlencode($video['name']); ?><article class="feature"><span class="rank">NEW #<?= $i+1 ?></span><video muted playsinline preload="metadata"><source src="<?= h($src) ?>" type="<?= $video['ext']==='webm'?'video/webm':'video/mp4' ?>"></video><div class="ftxt"><strong><?= h(pathinfo($video['name'],PATHINFO_FILENAME)) ?></strong><small><?= h($video['category']) ?> · <?= h(pretty_size((int)$video['size'])) ?></small></div></article><?php endforeach; ?></div></section><?php endif; ?>
<section class="section" id="videos"><div class="sectionhead"><div><h2>🎬 Fresh memes</h2><p>Browse the latest video uploads</p></div></div><div class="toolbar"><div class="count" id="resultCount"><?= count($videos) ?> videos available</div><select class="sort" id="sortVideos" aria-label="Sort videos"><option value="newest">Newest first</option><option value="name">Name A–Z</option></select></div>
<div class="grid" id="videoGrid">
<?php if(!$videos): ?><div class="empty">No videos uploaded yet.<br>Upload MP4 or WebM files to <strong>public_html/memesdownload/videos/</strong> and they will appear here automatically.</div>
<?php else: foreach($videos as $video): $encoded=rawurlencode($video['name']); $src='videos/'.$encoded; ?>
<article class="card" data-name="<?= h(strtolower(pathinfo($video['name'],PATHINFO_FILENAME))) ?>" data-category="<?= h($video['category']) ?>" data-time="<?= (int)$video['time'] ?>">
<video class="preview" controls preload="none" playsinline><source src="<?= h($src) ?>" type="<?= $video['ext']==='webm'?'video/webm':($video['ext']==='mov'?'video/quicktime':'video/mp4') ?>">Video playback is not supported.</video>
<div class="meta"><div class="name"><?= h(pathinfo($video['name'],PATHINFO_FILENAME)) ?></div><div class="sub"><span><?= h($video['category']) ?> · <?= strtoupper(h($video['ext'])) ?></span><span><?= h(pretty_size((int)$video['size'])) ?></span></div><div class="actions"><a class="btn" href="download.php?file=<?= $encoded ?>">Download video ↓</a></div></div></article>
<?php endforeach; endif; ?></div></section>
<section class="footer" id="upload-info"><strong>Memes Download by BillKendra</strong><br>For entertainment and creators. Upload only videos you own or have permission to distribute. Respect copyright, privacy and creator rights.<br>© <?= date('Y') ?> BillKendra.</section>
</main>
<script>
const grid=document.getElementById('videoGrid'), search=document.getElementById('videoSearch'), chips=[...document.querySelectorAll('.chip')], sort=document.getElementById('sortVideos');
let activeCategory='All';
function applyFilters(){
 const q=search.value.trim().toLowerCase(); let visible=0;
 [...grid.querySelectorAll('.card')].forEach(card=>{
  const matchText=card.dataset.name.includes(q), matchCat=activeCategory==='All'||card.dataset.category===activeCategory||(activeCategory==='Trending'&&card.dataset.category==='Trending');
  card.hidden=!(matchText&&matchCat); if(!card.hidden)visible++;
 });
 document.getElementById('resultCount').textContent=visible+' videos shown';
}
chips.forEach(chip=>chip.addEventListener('click',()=>{activeCategory=chip.dataset.category;chips.forEach(c=>c.classList.toggle('active',c===chip));applyFilters();document.getElementById('videos').scrollIntoView({behavior:'smooth'});}));
search.addEventListener('input',applyFilters);
document.getElementById('searchForm').addEventListener('submit',e=>{e.preventDefault();document.getElementById('videos').scrollIntoView({behavior:'smooth'});applyFilters();});
sort.addEventListener('change',()=>{const cards=[...grid.querySelectorAll('.card')];cards.sort((a,b)=>sort.value==='name'?a.dataset.name.localeCompare(b.dataset.name):Number(b.dataset.time)-Number(a.dataset.time));cards.forEach(c=>grid.appendChild(c));});
</script>
</body></html>

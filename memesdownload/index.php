<?php
declare(strict_types=1);
$videoDir = __DIR__ . '/videos';
$videos = [];
if (is_dir($videoDir)) {
    foreach (scandir($videoDir) ?: [] as $file) {
        if ($file === '.' || $file === '..') continue;
        $full = $videoDir . DIRECTORY_SEPARATOR . $file;
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (is_file($full) && in_array($ext, ['mp4','webm','mov','m4v'], true)) {
            $videos[] = ['name' => $file, 'size' => filesize($full) ?: 0, 'ext' => $ext];
        }
    }
}
usort($videos, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
function pretty_size(int $bytes): string {
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1) . ' MB';
    return number_format(max(1, $bytes) / 1024, 0) . ' KB';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#101827">
<title>Memes Download | BillKendra</title>
<meta name="description" content="Browse and download shareable meme videos from BillKendra.">
<style>
:root{color-scheme:dark;--bg:#0b1220;--panel:#121d30;--line:#26364f;--text:#edf3ff;--muted:#9eacc3;--accent:#a3e635}
*{box-sizing:border-box}body{margin:0;background:radial-gradient(ellipse at 15% 0,#1b3150 0,transparent 40%),var(--bg);color:var(--text);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
a{color:inherit;text-decoration:none}.wrap{width:min(1080px,calc(100% - 32px));margin:auto}
header{border-bottom:1px solid var(--line);background:#0b1220d9}.nav{height:68px;display:flex;align-items:center;justify-content:space-between;gap:16px}.brand{font-weight:850;font-size:19px;letter-spacing:-.5px}.brand span{color:var(--accent)}.back{font-size:13px;color:var(--muted)}
.hero{padding:48px 0 28px}.tag{display:inline-block;color:var(--accent);font-size:12px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}.hero h1{font-size:clamp(34px,6vw,56px);line-height:1.05;letter-spacing:-2px;margin:12px 0}.hero p{max-width:650px;color:var(--muted);line-height:1.65;margin:0}
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:22px 0 14px}.count{font-size:13px;color:var(--muted)}.search{width:min(320px,55vw);border:1px solid var(--line);background:var(--panel);color:var(--text);border-radius:10px;padding:11px 13px;font:inherit;outline:none}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,270px),1fr));gap:16px;padding-bottom:54px}
.card{min-width:0;background:linear-gradient(155deg,#17253b,#111b2c);border:1px solid var(--line);border-radius:16px;overflow:hidden}.preview{width:100%;aspect-ratio:16/9;background:#070d17;display:block;object-fit:contain}.meta{padding:14px}.name{font-size:14px;font-weight:750;overflow-wrap:anywhere;line-height:1.4}.sub{color:var(--muted);font-size:12px;margin-top:7px}.actions{display:flex;gap:9px;margin-top:14px}.btn{display:inline-flex;align-items:center;justify-content:center;flex:1;min-height:40px;padding:9px 12px;border-radius:9px;background:var(--accent);color:#17220b;font-weight:850;font-size:13px}.btn.secondary{background:#26364f;color:var(--text)}.empty{grid-column:1/-1;text-align:center;padding:42px 18px;border:1px dashed var(--line);border-radius:16px;color:var(--muted);line-height:1.7}.note{font-size:12px;color:var(--muted);padding:0 0 28px;line-height:1.6}
@media(max-width:560px){.nav{height:60px}.hero{padding-top:36px}.toolbar{align-items:stretch;flex-direction:column}.search{width:100%}.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<header><div class="wrap nav"><a class="brand" href="/">Bill<span>Kendra</span></a><a class="back" href="/">← Back to BillKendra</a></div></header>
<main class="wrap">
<section class="hero"><span class="tag">MEMES · SHORT VIDEOS</span><h1>Memes Download</h1><p>Funny clips and meme videos in one place. Preview a video and download it to share.</p></section>
<div class="toolbar"><div class="count"><?= count($videos) ?> video<?= count($videos) === 1 ? '' : 's' ?> available</div><input class="search" id="videoSearch" type="search" placeholder="Search videos…" aria-label="Search videos"></div>
<section class="grid" id="videoGrid">
<?php if (!$videos): ?>
<div class="empty">No videos uploaded yet.<br>Videos added to the <strong>memesdownload/videos</strong> folder will appear here automatically.</div>
<?php else: foreach ($videos as $video): $encoded = rawurlencode($video['name']); ?>
<article class="card" data-name="<?= h(strtolower($video['name'])) ?>">
<video class="preview" controls preload="metadata" playsinline>
<source src="videos/<?= h($encoded) ?>" type="<?= $video['ext'] === 'webm' ? 'video/webm' : ($video['ext'] === 'mov' ? 'video/quicktime' : 'video/mp4') ?>">
Your browser does not support video playback.
</video>
<div class="meta"><div class="name"><?= h(pathinfo($video['name'], PATHINFO_FILENAME)) ?></div><div class="sub"><?= strtoupper(h($video['ext'])) ?> · <?= h(pretty_size((int)$video['size'])) ?></div><div class="actions"><a class="btn" href="download.php?file=<?= $encoded ?>">Download</a></div></div>
</article>
<?php endforeach; endif; ?>
</section>
<p class="note">Only upload videos you created or have permission to share. Avoid private, misleading, or copyrighted material without permission.</p>
</main>
<script>
document.getElementById('videoSearch').addEventListener('input', function () {
 const q = this.value.trim().toLowerCase();
 document.querySelectorAll('#videoGrid .card').forEach(card => { card.hidden = !card.dataset.name.includes(q); });
});
</script>
</body>
</html>

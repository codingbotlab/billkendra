<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#f7f8fc">
<title>Word Counter | BillKendra Tools</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:980px;margin:auto;padding:26px 20px 55px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:42px;gap:15px}.brand{font-size:19px;font-weight:800}.brand span{color:#5368df}.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}
.eyebrow{font-size:12px;color:#5868d8;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,43px);letter-spacing:-1.5px;margin:8px 0}.sub{color:#667085;line-height:1.6;margin:0 0 25px}
.panel{background:#fff;border:1px solid #e6e9f1;border-radius:18px;padding:20px;box-shadow:0 8px 28px #17264a08}
textarea{display:block;width:100%;min-height:300px;resize:vertical;border:1px solid #e1e5ee;border-radius:12px;padding:16px;font:15px/1.7 inherit;color:#172033;outline:none}textarea:focus{border-color:#8794e8;box-shadow:0 0 0 3px #5368df18}
.actions{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:13px}.hint{font-size:12px;color:#8a93a4}.btns{display:flex;gap:8px}.btn{border:1px solid #e1e5ee;background:#fff;border-radius:9px;padding:9px 13px;font:600 13px inherit;color:#46536b;cursor:pointer}.btn.primary{background:#202b49;color:white;border-color:#202b49}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:16px}.stat{background:#fff;border:1px solid #e8eaf1;border-radius:13px;padding:16px}.num{font-size:26px;font-weight:800;letter-spacing:-.7px;color:#202b49}.label{font-size:12px;color:#7a8497;margin-top:4px}
.extra{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:12px}.extra .stat{padding:13px}.extra .num{font-size:20px}
.note{font-size:12px;color:#8992a3;margin-top:20px}
@media(max-width:650px){.wrap{padding:20px 14px 40px}.top{margin-bottom:30px}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.extra{grid-template-columns:1fr}.panel{padding:13px}textarea{min-height:260px}}
</style>
</head>
<body>
<div class="wrap">
<header class="top"><div class="brand">Bill<span>Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><a class="back" href="../">← Tools Center</a></header>
<main>
<div class="eyebrow">Text utility</div><h1>Word Counter</h1><p class="sub">Count words, characters, sentences and paragraphs instantly as you type.</p>
<section class="panel">
<textarea id="textInput" placeholder="Type or paste your text here..." aria-label="Text to count"></textarea>
<div class="actions"><span class="hint">Your text stays in this browser; nothing is uploaded.</span><div class="btns"><button class="btn" id="copyBtn" type="button">Copy text</button><button class="btn primary" id="clearBtn" type="button">Clear</button></div></div>
</section>
<section class="stats" aria-live="polite">
<div class="stat"><div class="num" id="words">0</div><div class="label">Words</div></div>
<div class="stat"><div class="num" id="characters">0</div><div class="label">Characters</div></div>
<div class="stat"><div class="num" id="noSpaces">0</div><div class="label">Characters (no spaces)</div></div>
<div class="stat"><div class="num" id="sentences">0</div><div class="label">Sentences</div></div>
</section>
<section class="extra">
<div class="stat"><div class="num" id="paragraphs">0</div><div class="label">Paragraphs</div></div>
<div class="stat"><div class="num" id="reading">0 min</div><div class="label">Estimated reading time</div></div>
<div class="stat"><div class="num" id="speaking">0 min</div><div class="label">Estimated speaking time</div></div>
</section>
<p class="note">Reading time is estimated at 200 words per minute; speaking time at 130 words per minute.</p>
</main>
</div>
<script>
(() => {
 const input=document.getElementById('textInput');
 const el=id=>document.getElementById(id);
 const count=()=>{
  const value=input.value;
  const trimmed=value.trim();
  const words=trimmed ? (trimmed.match(/\\S+/g)||[]).length : 0;
  const sentences=(value.match(/[^.!?]+[.!?]+|[^.!?]+$/g)||[]).filter(s=>s.trim()).length;
  const paragraphs=trimmed ? trimmed.split(/\\n\\s*\\n/).filter(p=>p.trim()).length : 0;
  el('words').textContent=words.toLocaleString();
  el('characters').textContent=value.length.toLocaleString();
  el('noSpaces').textContent=value.replace(/\\s/g,'').length.toLocaleString();
  el('sentences').textContent=sentences.toLocaleString();
  el('paragraphs').textContent=paragraphs.toLocaleString();
  el('reading').textContent=(words ? Math.max(1,Math.ceil(words/200)) : 0)+' min';
  el('speaking').textContent=(words ? Math.max(1,Math.ceil(words/130)) : 0)+' min';
 };
 input.addEventListener('input',count);
 el('clearBtn').addEventListener('click',()=>{input.value='';count();input.focus();});
 el('copyBtn').addEventListener('click',async()=>{
  if(!input.value){el('copyBtn').textContent='Nothing to copy';return;}
  try{await navigator.clipboard.writeText(input.value);el('copyBtn').textContent='Copied!';}
  catch(e){input.select();document.execCommand('copy');el('copyBtn').textContent='Copied!';}
  setTimeout(()=>el('copyBtn').textContent='Copy text',1500);
 });
 count();
})();
</script>
</body>
</html>

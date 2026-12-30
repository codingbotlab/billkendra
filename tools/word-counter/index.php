<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
?>
<!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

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

<!-- BillKendra Billing Solution toast -->
<style id="bk-billing-toast-style">
.bk-billing-toast{position:fixed;left:18px;bottom:18px;z-index:99999;display:flex;align-items:center;gap:10px;max-width:calc(100vw - 36px);padding:10px 12px;background:#17233d;color:#fff;border:1px solid rgba(255,255,255,.14);border-radius:14px;box-shadow:0 10px 30px rgba(15,23,42,.24);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
.bk-billing-toast a{display:flex;align-items:center;gap:10px;min-width:0;color:inherit;text-decoration:none}
.bk-billing-toast__mark{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:11px;background:#5368df;color:#fff;font-size:12px;font-weight:900;letter-spacing:-.4px}
.bk-billing-toast__copy{display:flex;flex-direction:column;gap:2px;min-width:0}
.bk-billing-toast__copy strong{font-size:13px;line-height:1.25;font-weight:800;white-space:nowrap}
.bk-billing-toast__copy small{font-size:11px;line-height:1.3;color:#c3cde0;white-space:nowrap}
.bk-billing-toast__close{display:grid;place-items:center;flex:0 0 26px;width:26px;height:26px;margin-left:2px;border:0;border-radius:8px;background:rgba(255,255,255,.1);color:#fff;font-size:18px;line-height:1;cursor:pointer}
.bk-billing-toast__close:hover{background:rgba(255,255,255,.2)}
@media(max-width:520px){.bk-billing-toast{left:10px;bottom:10px;max-width:calc(100vw - 20px);padding:9px 10px}.bk-billing-toast__mark{width:34px;height:34px;flex-basis:34px}.bk-billing-toast__copy strong{font-size:12px}.bk-billing-toast__copy small{font-size:10px}}
@media(prefers-reduced-motion:no-preference){.bk-billing-toast{animation:bk-toast-in .28s ease-out both}@keyframes bk-toast-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}}
</style>
<aside class="bk-billing-toast" id="bkBillingToast" aria-label="BillKendra Billing Solution">
  <a href="https://billkendra.com/" aria-label="Visit BillKendra Billing Solution">
    <span class="bk-billing-toast__mark" aria-hidden="true">BK</span>
    <span class="bk-billing-toast__copy"><strong>BillKendra</strong><small>Billing Solution · GST · Stock · Reports</small></span>
  </a>
  <button class="bk-billing-toast__close" type="button" aria-label="Close BillKendra message" title="Close">×</button>
</aside>
<script>
(function(){var toast=document.getElementById('bkBillingToast');if(!toast)return;var close=toast.querySelector('.bk-billing-toast__close');if(close)close.addEventListener('click',function(){toast.remove();});})();
</script>

</body>
</html>

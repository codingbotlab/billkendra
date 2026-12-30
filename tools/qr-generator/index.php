<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
// BillKendra Tools — standalone QR code generator.
?><!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#155eef">
<title>Free QR Code Generator | BillKendra Tools</title>
<meta name="description" content="Create and download QR codes for website links, text and contact information.">
<style>
:root{--blue:#155eef;--ink:#172033;--muted:#667085;--line:#e5eaf2;--bg:#f5f7fb}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif}
a{color:inherit;text-decoration:none}.top{background:#fff;border-bottom:1px solid var(--line)}.nav{max-width:1050px;margin:auto;padding:15px 22px;display:flex;justify-content:space-between;align-items:center;gap:12px}.brand{font-size:20px;font-weight:800}.brand span{color:var(--blue)}.back{font-size:13px;color:#475467;font-weight:650}
main{max-width:1050px;margin:34px auto;padding:0 22px}.intro{margin-bottom:22px}.eyebrow{font-size:12px;color:var(--blue);font-weight:800;letter-spacing:1px;text-transform:uppercase}.intro h1{font-size:clamp(28px,4vw,38px);letter-spacing:-1px;margin:6px 0}.intro p{color:var(--muted);margin:0}
.layout{display:grid;grid-template-columns:1.1fr .9fr;gap:20px;align-items:start}.panel{background:#fff;border:1px solid var(--line);border-radius:17px;padding:24px;box-shadow:0 5px 20px #1b2a4410}.panel h2{font-size:17px;margin:0 0 18px}
.field{margin-bottom:17px}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:7px}textarea,input,select{width:100%;padding:12px 13px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:var(--ink);font:inherit;outline:none}textarea{min-height:135px;resize:vertical}textarea:focus,input:focus,select:focus{border-color:var(--blue);box-shadow:0 0 0 3px #155eef18}.hint{font-size:12px;color:var(--muted);margin-top:6px}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:13px}.actions{display:flex;gap:10px;margin-top:20px}.btn{border:0;border-radius:10px;padding:12px 17px;font:700 14px inherit;cursor:pointer}.primary{background:var(--blue);color:#fff;flex:1}.secondary{background:#f2f4f7;color:#344054}.btn:disabled{opacity:.45;cursor:not-allowed}
.preview{text-align:center}.qrbox{min-height:280px;border:1px dashed #d0d5dd;border-radius:14px;background:#fafbff;display:grid;place-items:center;padding:20px}.qrbox canvas,.qrbox img{max-width:100%;height:auto!important}.placeholder{color:#98a2b3;font-size:13px}.preview .hint{margin-top:13px}.features{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:20px}.feature{background:#fff;border:1px solid var(--line);border-radius:13px;padding:15px}.feature b{display:block;font-size:13px}.feature span{font-size:12px;color:var(--muted)}footer{text-align:center;color:var(--muted);font-size:12px;padding:28px 15px}
@media(max-width:720px){main{margin:24px auto;padding:0 14px}.nav{padding:13px 15px}.layout{grid-template-columns:1fr}.panel{padding:19px}.features{grid-template-columns:1fr}.intro h1{font-size:29px}}
@media(max-width:390px){.grid2{grid-template-columns:1fr;gap:0}.actions{flex-wrap:wrap}.secondary{flex:1}}
</style>
</head>
<body>
<header class="top"><nav class="nav"><a class="brand" href="/tools/">BillKendra<span> Tools</span></a><a class="back" href="/tools/">← All tools</a></nav></header>
<main>
<section class="intro"><div class="eyebrow">Free online business tool</div><h1>QR Code Generator</h1><p>Turn a website link, text or contact details into a QR code you can save and share.</p></section>
<div class="layout">
<section class="panel">
<h2>QR code details</h2>
<div class="field"><label for="content">Website link or text</label><textarea id="content" maxlength="2000" placeholder="https://example.com or enter any text"></textarea><div class="hint">Up to 2,000 characters. Avoid entering private or sensitive information.</div></div>
<div class="grid2">
<div class="field"><label for="size">Image size</label><select id="size"><option value="180">180 × 180</option><option value="256" selected>256 × 256</option><option value="384">384 × 384</option><option value="512">512 × 512</option></select></div>
<div class="field"><label for="color">QR color</label><input id="color" type="color" value="#172033" style="height:45px;padding:5px"></div>
</div>
<div class="actions"><button class="btn primary" id="generate" type="button">Generate QR code</button><button class="btn secondary" id="clear" type="button">Clear</button></div>
</section>
<section class="panel preview">
<h2>Your QR code</h2>
<div class="qrbox" id="qrbox"><span class="placeholder">Your QR code will appear here.</span></div>
<div class="hint" id="status" aria-live="polite">Enter content and select Generate.</div>
<div class="actions"><button class="btn primary" id="download" type="button" disabled>Download PNG</button></div>
</section>
</div>
<div class="features"><div class="feature"><b>Multiple uses</b><span>Create QR codes for links, notes and contact details.</span></div><div class="feature"><b>Choose a size</b><span>Download a clear image for digital or print use.</span></div><div class="feature"><b>Private by design</b><span>Generation runs in your browser using the QR library.</span></div></div>
</main>
<footer>© <?php echo date('Y'); ?> BillKendra Tools · Check your QR code before printing.</footer>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function(){
 const $=id=>document.getElementById(id), box=$('qrbox');
 let currentUrl='';
 function generate(){
  const value=$('content').value.trim(), size=Number($('size').value), color=$('color').value;
  if(!value){$('status').textContent='Please enter a website link or text first.';$('content').focus();return;}
  if(typeof QRCode==='undefined'){$('status').textContent='QR library could not load. Check your internet connection and try again.';return;}
  box.innerHTML='';
  try{
   new QRCode(box,{text:value,width:size,height:size,colorDark:color,colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M});
   currentUrl='';
   $('download').disabled=false;
   $('status').textContent='QR code generated. Scan it with a phone camera to verify.';
   setTimeout(()=>{
    const canvas=box.querySelector('canvas'),img=box.querySelector('img');
    if(canvas)currentUrl=canvas.toDataURL('image/png');
    else if(img&&img.src.startsWith('data:'))currentUrl=img.src;
   },100);
  }catch(e){box.innerHTML='<span class="placeholder">Could not generate this QR code. Try shorter text.</span>';$('download').disabled=true;$('status').textContent='Unable to generate QR code for this content.';}
 }
 $('generate').addEventListener('click',generate);
 $('clear').addEventListener('click',()=>{$('content').value='';box.innerHTML='<span class="placeholder">Your QR code will appear here.</span>';$('status').textContent='Enter content and select Generate.';$('download').disabled=true;currentUrl='';});
 $('download').addEventListener('click',()=>{
  const canvas=box.querySelector('canvas');
  if(canvas){currentUrl=canvas.toDataURL('image/png');}
  else {const img=box.querySelector('img');if(img&&img.src.startsWith('data:'))currentUrl=img.src;}
  if(!currentUrl){$('status').textContent='QR image is not ready yet. Please try again.';return;}
  const a=document.createElement('a');a.href=currentUrl;a.download='billkendra-qr-code.png';document.body.appendChild(a);a.click();a.remove();
 });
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
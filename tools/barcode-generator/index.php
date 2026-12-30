<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
// BillKendra Tools — standalone barcode generator.
?><!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#155eef">
<title>Free Barcode Generator | BillKendra Tools</title>
<meta name="description" content="Create and download printable Code 128 barcodes for product labels and internal use.">
<style>
:root{--blue:#155eef;--ink:#172033;--muted:#667085;--line:#e5eaf2;--bg:#f5f7fb}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif}
a{color:inherit;text-decoration:none}.top{background:#fff;border-bottom:1px solid var(--line)}.nav{max-width:1050px;margin:auto;padding:15px 22px;display:flex;justify-content:space-between;align-items:center;gap:12px}.brand{font-size:20px;font-weight:800}.brand span{color:var(--blue)}.back{font-size:13px;color:#475467;font-weight:650}
main{max-width:1050px;margin:34px auto;padding:0 22px}.intro{margin-bottom:22px}.eyebrow{font-size:12px;color:var(--blue);font-weight:800;letter-spacing:1px;text-transform:uppercase}.intro h1{font-size:clamp(28px,4vw,38px);letter-spacing:-1px;margin:6px 0}.intro p{color:var(--muted);margin:0}
.layout{display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start}.panel{background:#fff;border:1px solid var(--line);border-radius:17px;padding:24px;box-shadow:0 5px 20px #1b2a4410}.panel h2{font-size:17px;margin:0 0 18px}
.field{margin-bottom:17px}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:7px}input,select{width:100%;padding:12px 13px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:var(--ink);font:inherit;outline:none}input:focus,select:focus{border-color:var(--blue);box-shadow:0 0 0 3px #155eef18}.hint{font-size:12px;color:var(--muted);margin-top:6px}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:13px}.actions{display:flex;gap:10px;margin-top:20px}.btn{border:0;border-radius:10px;padding:12px 17px;font:700 14px inherit;cursor:pointer}.primary{background:var(--blue);color:#fff;flex:1}.secondary{background:#f2f4f7;color:#344054}.btn:disabled{opacity:.45;cursor:not-allowed}
.preview{text-align:center}.barcodebox{min-height:245px;border:1px dashed #d0d5dd;border-radius:14px;background:#fff;display:grid;place-items:center;padding:20px;overflow:auto}.barcodebox svg{max-width:100%;height:auto}.placeholder{color:#98a2b3;font-size:13px}.features{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:20px}.feature{background:#fff;border:1px solid var(--line);border-radius:13px;padding:15px}.feature b{display:block;font-size:13px}.feature span{font-size:12px;color:var(--muted)}footer{text-align:center;color:var(--muted);font-size:12px;padding:28px 15px}
@media(max-width:720px){main{margin:24px auto;padding:0 14px}.nav{padding:13px 15px}.layout{grid-template-columns:1fr}.panel{padding:19px}.features{grid-template-columns:1fr}.intro h1{font-size:29px}}
@media(max-width:390px){.grid2{grid-template-columns:1fr;gap:0}.actions{flex-wrap:wrap}.secondary{flex:1}}
</style>
</head>
<body>
<header class="top"><nav class="nav"><a class="brand" href="/tools/">BillKendra<span> Tools</span></a><a class="back" href="/tools/">← All tools</a></nav></header>
<main>
<section class="intro"><div class="eyebrow">Free online business tool</div><h1>Barcode Generator</h1><p>Create Code 128 barcodes for product labels, stock identification and internal records.</p></section>
<div class="layout">
<section class="panel">
<h2>Barcode details</h2>
<div class="field"><label for="value">Barcode value</label><input id="value" type="text" maxlength="60" placeholder="Enter SKU or product code" autocomplete="off"><div class="hint">Code 128 supports letters, numbers and common symbols. Maximum 60 characters.</div></div>
<div class="grid2">
<div class="field"><label for="width">Bar width</label><select id="width"><option value="1">Narrow</option><option value="2" selected>Standard</option><option value="3">Wide</option></select></div>
<div class="field"><label for="height">Barcode height</label><select id="height"><option value="50">50 px</option><option value="80" selected>80 px</option><option value="120">120 px</option></select></div>
</div>
<div class="actions"><button class="btn primary" id="generate" type="button">Generate barcode</button><button class="btn secondary" id="clear" type="button">Clear</button></div>
</section>
<section class="panel preview">
<h2>Your barcode</h2>
<div class="barcodebox" id="barcodebox"><span class="placeholder">Your barcode will appear here.</span></div>
<div class="hint" id="status" aria-live="polite">Enter a value and select Generate.</div>
<div class="actions"><button class="btn primary" id="download" type="button" disabled>Download SVG</button><button class="btn secondary" id="print" type="button" disabled>Print</button></div>
</section>
</div>
<div class="features"><div class="feature"><b>Code 128 format</b><span>Flexible alphanumeric barcode format.</span></div><div class="feature"><b>Print ready</b><span>Choose bar width and height for your label.</span></div><div class="feature"><b>Browser based</b><span>Generate locally in your browser; no account required.</span></div></div>
</main>
<footer>© <?php echo date('Y'); ?> BillKendra Tools · Test-scan labels before bulk printing.</footer>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
(function(){
 const $=id=>document.getElementById(id), box=$('barcodebox');
 function generate(){
  const value=$('value').value.trim();
  if(!value){$('status').textContent='Please enter a product code first.';$('value').focus();return;}
  if(typeof JsBarcode==='undefined'){$('status').textContent='Barcode library could not load. Check your internet connection and try again.';return;}
  const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
  try{
   JsBarcode(svg,value,{format:'CODE128',lineColor:'#172033',background:'#ffffff',width:Number($('width').value),height:Number($('height').value),displayValue:true,font:'Arial',fontSize:16,margin:12});
   box.replaceChildren(svg);
   $('download').disabled=false;$('print').disabled=false;
   $('status').textContent='Barcode generated. Scan it to verify the encoded value.';
  }catch(e){
   box.innerHTML='<span class="placeholder">This value could not be encoded. Check the characters and try again.</span>';
   $('download').disabled=true;$('print').disabled=true;$('status').textContent='Unable to generate barcode for this value.';
  }
 }
 $('generate').addEventListener('click',generate);
 $('clear').addEventListener('click',()=>{$('value').value='';box.innerHTML='<span class="placeholder">Your barcode will appear here.</span>';$('status').textContent='Enter a value and select Generate.';$('download').disabled=true;$('print').disabled=true;});
 $('download').addEventListener('click',()=>{
  const svg=box.querySelector('svg');if(!svg)return;
  const copy=svg.cloneNode(true);copy.setAttribute('xmlns','http://www.w3.org/2000/svg');
  const blob=new Blob([new XMLSerializer().serializeToString(copy)],{type:'image/svg+xml;charset=utf-8'});
  const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='billkendra-barcode.svg';document.body.appendChild(a);a.click();a.remove();URL.revokeObjectURL(url);
 });
 $('print').addEventListener('click',()=>{
  const svg=box.querySelector('svg');if(!svg)return;
  const source=new XMLSerializer().serializeToString(svg.cloneNode(true));
  const win=window.open('','_blank');if(!win){$('status').textContent='Allow pop-ups to print the barcode.';return;}
  win.document.write('<!doctype html><html><head><title>Barcode</title><style>body{font-family:Arial;text-align:center;padding:30px}svg{max-width:100%;height:auto}@media print{body{padding:0}}</style></head><body>'+source+'</body></html>');
  win.document.close();win.focus();win.print();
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
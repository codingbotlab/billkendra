<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
/**
 * BillKendra PDF Tools — browser-side PDF processing.
 * Files are processed locally in the user's browser; nothing is uploaded.
 */
?>
<!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#f7f8fc">
<title>PDF Tools | BillKendra</title>
<style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182238;background:#f7f8fc}*{box-sizing:border-box}body{margin:0}.wrap{max-width:900px;margin:auto;padding:26px 18px 55px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:34px;gap:12px}.brand{font-weight:850;font-size:18px}.brand b{color:#5668db}.back{color:#58647a;text-decoration:none;font-size:13px;font-weight:650}.hero{margin-bottom:24px}.eyebrow{color:#5868d8;font-size:12px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,42px);letter-spacing:-1.4px;margin:8px 0}.sub{color:#68748a;line-height:1.6;margin:0}.tabs{display:flex;gap:8px;overflow:auto;margin:24px 0 14px}.tab{border:1px solid #e0e5ef;background:#fff;border-radius:10px;padding:11px 15px;font:700 13px inherit;color:#566176;cursor:pointer;white-space:nowrap}.tab.active{background:#202b49;color:#fff;border-color:#202b49}.panel{background:#fff;border:1px solid #e5e9f1;border-radius:17px;padding:22px;box-shadow:0 8px 26px #18264a08}.panel h2{font-size:19px;margin:0 0 7px}.hint{font-size:13px;color:#758096;line-height:1.55;margin:0 0 19px}.field{margin:15px 0}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:8px}.field input[type=file],.field input[type=text]{width:100%;padding:12px;border:1px solid #dfe4ed;border-radius:10px;background:#fbfcfe;font:inherit;font-size:13px}.field input[type=text]{outline-color:#6575df}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.btn{border:0;border-radius:10px;padding:12px 17px;background:#5365d8;color:#fff;font-weight:750;font-size:13px;cursor:pointer}.btn:disabled{opacity:.5;cursor:not-allowed}.secondary{background:#edf0ff;color:#4658c4}.notice{font-size:13px;line-height:1.5;margin-top:16px;padding:12px 14px;border-radius:10px;background:#f2f5ff;color:#53617d}.notice.warn{background:#fff7e9;color:#805c1e}.status{font-size:13px;color:#56647c;margin-top:14px;min-height:20px}.privacy{margin-top:20px;color:#7c8799;font-size:12px}.hidden{display:none!important}@media(max-width:520px){.wrap{padding:20px 14px 40px}.panel{padding:17px}.top{margin-bottom:27px}}
</style>
</head>
<body>
<div class="wrap">
<header class="top"><div class="brand">Bill<b>Kendra</b> <span style="color:#9aa2b2;font-weight:600">/ PDF Tools</span></div><a class="back" href="/tools/">← All tools</a></header>
<main>
<section class="hero"><div class="eyebrow">Files workspace</div><h1>PDF Tools</h1><p class="sub">Merge PDF files, extract selected pages, or optimize a PDF — directly in your browser.</p></section>
<nav class="tabs" aria-label="PDF tools">
<button class="tab active" type="button" data-panel="merge">Merge PDFs</button>
<button class="tab" type="button" data-panel="split">Extract Pages</button>
<button class="tab" type="button" data-panel="compress">Optimize PDF</button>
</nav>
<section class="panel" id="merge">
<h2>Merge PDF files</h2><p class="hint">Choose two or more PDF files. They will be combined in the order shown by your file selection.</p>
<div class="field"><label for="mergeFiles">Select PDF files</label><input id="mergeFiles" type="file" accept="application/pdf,.pdf" multiple></div>
<div class="actions"><button class="btn" id="mergeBtn" type="button">Merge & Download</button></div>
<div class="status" id="mergeStatus" aria-live="polite"></div>
</section>
<section class="panel hidden" id="split">
<h2>Extract pages</h2><p class="hint">Create a new PDF containing only the pages you specify. Page numbers start at 1.</p>
<div class="field"><label for="splitFile">Select a PDF</label><input id="splitFile" type="file" accept="application/pdf,.pdf"></div>
<div class="field"><label for="pageRange">Pages to extract</label><input id="pageRange" type="text" placeholder="Example: 1-3, 5, 8-10"></div>
<div class="actions"><button class="btn" id="splitBtn" type="button">Extract & Download</button></div>
<div class="status" id="splitStatus" aria-live="polite"></div>
</section>
<section class="panel hidden" id="compress">
<h2>Optimize PDF</h2><p class="hint">Re-saves the PDF with a compact object structure. This may reduce file size for some PDFs, but the result depends on how the original file was created.</p>
<div class="field"><label for="optFile">Select a PDF</label><input id="optFile" type="file" accept="application/pdf,.pdf"></div>
<div class="actions"><button class="btn" id="optBtn" type="button">Optimize & Download</button></div>
<div class="status" id="optStatus" aria-live="polite"></div>
<div class="notice warn">Note: This basic optimizer does not downsample embedded photos or guarantee a smaller file. Text and page content are retained.</div>
</section>
<div class="notice">Your PDF files are processed on this device in your browser. They are not uploaded to BillKendra.</div>
<p class="privacy">For very large or password-protected PDFs, processing may fail or require more device memory.</p>
</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script>
<script>
(() => {
 const tabs=[...document.querySelectorAll('.tab')];
 tabs.forEach(tab=>tab.addEventListener('click',()=>{
   tabs.forEach(t=>t.classList.toggle('active',t===tab));
   document.querySelectorAll('.panel').forEach(p=>p.classList.toggle('hidden',p.id!==tab.dataset.panel));
 }));
 const {PDFDocument}=PDFLib;
 const byId=id=>document.getElementById(id);
 const setStatus=(id,msg)=>byId(id).textContent=msg;
 const safeName=name=>(name.replace(/\.pdf$/i,'').replace(/[^a-z0-9_-]+/gi,'-').slice(0,60)||'document');
 function download(bytes,name){
   const blob=new Blob([bytes],{type:'application/pdf'}),url=URL.createObjectURL(blob),a=document.createElement('a');
   a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),1500);
 }
 async function run(button,work,statusId){
   button.disabled=true;setStatus(statusId,'Processing PDF…');
   try{await work();}catch(e){setStatus(statusId,e&&e.message?e.message:'Could not process this PDF. Please check the file and try again.');}
   finally{button.disabled=false;}
 }
 byId('mergeBtn').addEventListener('click',()=>run(byId('mergeBtn'),async()=>{
   const files=[...byId('mergeFiles').files];if(files.length<2)throw Error('Select at least two PDF files.');
   const merged=await PDFDocument.create();
   for(const file of files){const doc=await PDFDocument.load(await file.arrayBuffer());const pages=await merged.copyPages(doc,doc.getPageIndices());pages.forEach(p=>merged.addPage(p));}
   const bytes=await merged.save({useObjectStreams:true});download(bytes,'merged-document.pdf');
   setStatus('mergeStatus',files.length+' PDFs merged successfully.');
 },'mergeStatus'));
 byId('splitBtn').addEventListener('click',()=>run(byId('splitBtn'),async()=>{
   const file=byId('splitFile').files[0],raw=byId('pageRange').value.trim();if(!file)throw Error('Select a PDF first.');if(!raw)throw Error('Enter page numbers or ranges, for example 1-3, 5.');
   const src=await PDFDocument.load(await file.arrayBuffer()),total=src.getPageCount(),indices=[];
   for(const part of raw.split(',')){const s=part.trim().match(/^(\d+)(?:\s*-\s*(\d+))?$/);if(!s)throw Error('Invalid page range. Use a format like 1-3, 5, 8-10.');const start=Number(s[1]),end=Number(s[2]||s[1]);if(start<1||end<start||end>total)throw Error('Page range must be between 1 and '+total+'.');for(let n=start;n<=end;n++){if(!indices.includes(n-1))indices.push(n-1);}}
   const out=await PDFDocument.create(),pages=await out.copyPages(src,indices);pages.forEach(p=>out.addPage(p));download(await out.save({useObjectStreams:true}),safeName(file.name)+'-pages.pdf');
   setStatus('splitStatus','Extracted '+indices.length+' page(s) successfully.');
 },'splitStatus'));
 byId('optBtn').addEventListener('click',()=>run(byId('optBtn'),async()=>{
   const file=byId('optFile').files[0];if(!file)throw Error('Select a PDF first.');
   const doc=await PDFDocument.load(await file.arrayBuffer()),bytes=await doc.save({useObjectStreams:true,objectsPerTick:50});
   download(bytes,safeName(file.name)+'-optimized.pdf');
   const before=(file.size/1024).toFixed(1),after=(bytes.length/1024).toFixed(1),change=bytes.length<=file.size?'File size: '+before+' KB → '+after+' KB.':'Optimized copy created; this file is '+(bytes.length-file.size)/1024+' KB larger.';
   setStatus('optStatus',change);
 },'optStatus'));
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

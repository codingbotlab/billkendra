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
<title>JSON Formatter & Validator | BillKendra Tools</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:1120px;margin:auto;padding:26px 20px 55px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:42px;gap:15px}.brand{font-size:19px;font-weight:800}.brand span{color:#5368df}.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}
.eyebrow{font-size:12px;color:#5868d8;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,43px);letter-spacing:-1.5px;margin:8px 0}.sub{color:#667085;line-height:1.6;margin:0 0 25px}
.toolbar{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:13px}.btn{border:1px solid #e1e5ee;background:#fff;border-radius:9px;padding:10px 14px;font:600 13px inherit;color:#46536b;cursor:pointer}.btn.primary{background:#202b49;color:#fff;border-color:#202b49}.btn:disabled{opacity:.45;cursor:not-allowed}
.editors{display:grid;grid-template-columns:1fr 1fr;gap:14px}.panel{background:#fff;border:1px solid #e6e9f1;border-radius:16px;padding:15px;min-width:0}.panel-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:11px}.panel-head strong{font-size:14px}.panel-head span{font-size:11px;color:#8992a3}
textarea{display:block;width:100%;min-height:440px;resize:vertical;border:1px solid #e1e5ee;border-radius:10px;padding:14px;font:13px/1.65 ui-monospace,SFMono-Regular,Consolas,monospace;color:#172033;outline:none;tab-size:2}textarea:focus{border-color:#8794e8;box-shadow:0 0 0 3px #5368df18}
.status{display:flex;align-items:flex-start;gap:9px;padding:13px 15px;border-radius:11px;margin:0 0 14px;background:#f2f4f8;color:#667085;font-size:13px;line-height:1.5}.status.good{background:#eaf8f0;color:#087443}.status.bad{background:#fff0ef;color:#b42318}.dot{width:8px;height:8px;border-radius:50%;background:currentColor;margin-top:4px;flex:none}
.foot{font-size:12px;color:#8992a3;margin-top:18px;line-height:1.6}
@media(max-width:760px){.wrap{padding:20px 14px 40px}.top{margin-bottom:30px}.editors{grid-template-columns:1fr}.panel{padding:12px}textarea{min-height:300px}}
</style>
</head>
<body>
<div class="wrap">
<header class="top"><div class="brand">Bill<span>Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><a class="back" href="../">← Tools Center</a></header>
<main>
<div class="eyebrow">Developer utility</div><h1>JSON Formatter & Validator</h1><p class="sub">Format JSON with readable indentation, minify it, and check for syntax errors — right in your browser.</p>
<div class="status" id="status" role="status" aria-live="polite"><span class="dot"></span><span id="statusText">Paste JSON below, then choose Format or Validate.</span></div>
<div class="toolbar">
<button class="btn primary" id="formatBtn" type="button">Format JSON</button>
<button class="btn" id="minifyBtn" type="button">Minify</button>
<button class="btn" id="validateBtn" type="button">Validate</button>
<button class="btn" id="sampleBtn" type="button">Load sample</button>
<button class="btn" id="copyBtn" type="button">Copy output</button>
<button class="btn" id="clearBtn" type="button">Clear</button>
</div>
<section class="editors">
<div class="panel"><div class="panel-head"><strong>Input JSON</strong><span id="inputInfo">0 characters</span></div><textarea id="input" spellcheck="false" autocapitalize="off" autocomplete="off" placeholder='Paste JSON here, e.g. {"name":"BillKendra"}'></textarea></div>
<div class="panel"><div class="panel-head"><strong>Output</strong><span id="outputInfo">0 characters</span></div><textarea id="output" spellcheck="false" readonly placeholder="Formatted or minified JSON will appear here..."></textarea></div>
</section>
<p class="foot">Privacy: all processing happens locally in your browser. Your JSON is not uploaded or stored by this tool.</p>
</main>
</div>
<script>
(() => {
 const $=id=>document.getElementById(id);
 const input=$('input'),output=$('output'),status=$('status'),statusText=$('statusText');
 const updateCounts=()=>{$('inputInfo').textContent=input.value.length.toLocaleString()+' characters';$('outputInfo').textContent=output.value.length.toLocaleString()+' characters';};
 const message=(kind,text)=>{status.className='status'+(kind?' '+kind:'');statusText.textContent=text;};
 const parse=()=>{if(!input.value.trim())throw new Error('Enter JSON in the input box first.');return JSON.parse(input.value);};
 const show=(value)=>{output.value=value;updateCounts();};
 const format=()=>{try{const data=parse();show(JSON.stringify(data,null,2));message('good','Valid JSON. Formatted with 2-space indentation.');}catch(e){message('bad',e instanceof SyntaxError?'Invalid JSON: '+e.message:e.message);}};
 const minify=()=>{try{const data=parse();show(JSON.stringify(data));message('good','Valid JSON. Whitespace has been removed.');}catch(e){message('bad',e instanceof SyntaxError?'Invalid JSON: '+e.message:e.message);}};
 $('formatBtn').addEventListener('click',format);
 $('minifyBtn').addEventListener('click',minify);
 $('validateBtn').addEventListener('click',()=>{try{parse();message('good','Valid JSON. No syntax errors found.');}catch(e){message('bad',e instanceof SyntaxError?'Invalid JSON: '+e.message:e.message);}});
 $('sampleBtn').addEventListener('click',()=>{input.value=JSON.stringify({business:'BillKendra',currency:'INR',active:true,tools:['GST Calculator','QR Generator','Barcode Generator'],settings:{theme:'light',notifications:false}},null,2);show('');message('','Sample JSON loaded. Choose Format or Minify.');updateCounts();});
 $('clearBtn').addEventListener('click',()=>{input.value='';show('');message('','Paste JSON below, then choose Format or Validate.');input.focus();});
 $('copyBtn').addEventListener('click',async()=>{if(!output.value){message('bad','There is no output to copy. Format or minify valid JSON first.');return;}try{await navigator.clipboard.writeText(output.value);message('good','Output copied to clipboard.');}catch(e){output.readOnly=false;output.select();document.execCommand('copy');output.setSelectionRange(0,0);output.readOnly=true;message('good','Output copied to clipboard.');}});
 input.addEventListener('input',()=>{updateCounts();if(!input.value.trim())message('','Paste JSON below, then choose Format or Validate.');});
 updateCounts();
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
<a href="https://billkendra.com/" aria-label="Visit BillKendra Billing Solution"><span class="bk-billing-toast__mark" aria-hidden="true">BK</span><span class="bk-billing-toast__copy"><strong>BillKendra</strong><small>Billing Solution · GST · Stock · Reports</small></span></a>
<button class="bk-billing-toast__close" type="button" aria-label="Close BillKendra message" title="Close">×</button>
</aside>
<script>(function(){var toast=document.getElementById('bkBillingToast');if(!toast)return;var close=toast.querySelector('.bk-billing-toast__close');if(close)close.addEventListener('click',function(){toast.remove();});})();</script>

</body>
</html>

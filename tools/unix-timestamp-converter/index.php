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
<title>Unix Timestamp Converter | BillKendra Tools</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:1000px;margin:auto;padding:26px 20px 55px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:42px;gap:15px}.brand{font-size:19px;font-weight:800}.brand span{color:#5368df}.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}
.eyebrow{font-size:12px;color:#5868d8;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,43px);letter-spacing:-1.5px;margin:8px 0}.sub{color:#667085;line-height:1.6;margin:0 0 25px}
.panel{background:#fff;border:1px solid #e6e9f1;border-radius:18px;padding:21px;box-shadow:0 8px 28px #17264a08;margin-bottom:15px}
.field label,.field-label{display:block;font-size:12px;font-weight:700;color:#667085;margin-bottom:7px}
textarea,input,select{font:inherit;color:#172033}textarea{display:block;width:100%;min-height:180px;resize:vertical;border:1px solid #e1e5ee;border-radius:11px;padding:14px;line-height:1.6;outline:none}input,select{width:100%;border:1px solid #e1e5ee;border-radius:10px;padding:12px;min-height:44px;background:#fff;outline:none}textarea:focus,input:focus,select:focus{border-color:#8794e8;box-shadow:0 0 0 3px #5368df18}
.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:14px}.field{min-width:0}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:15px}
.btn{border:1px solid #e1e5ee;background:#fff;border-radius:9px;padding:10px 14px;font:600 13px inherit;color:#46536b;cursor:pointer}.btn.primary{background:#202b49;color:#fff;border-color:#202b49}
.status{display:none;margin-top:14px;padding:12px 14px;border-radius:10px;background:#f2f4f8;color:#667085;font-size:13px;line-height:1.5}.status.show{display:block}.status.good{background:#eaf8f0;color:#087443}.status.bad{background:#fff0ef;color:#b42318}
.result{margin-top:14px;padding:15px;border:1px solid #e6e9f1;border-radius:12px;background:#fafbfe;overflow-wrap:anywhere}.result strong{color:#202b49}.stats{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}.stat{background:#f2f4fb;border-radius:9px;padding:10px 13px;font-size:12px;color:#667085}.stat b{display:block;font-size:20px;color:#202b49}
.note{font-size:12px;color:#8992a3;margin-top:18px;line-height:1.6}
@media(max-width:650px){.wrap{padding:20px 14px 40px}.top{margin-bottom:30px}.panel{padding:15px}.fields{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
<header class="top"><div class="brand">Bill<span>Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><a class="back" href="../">← Tools Center</a></header>
<main>
<div class="eyebrow">Date & Time utility</div><h1>Unix Timestamp Converter</h1><p class="sub">Convert Unix timestamps to readable dates and convert a local date and time back to seconds or milliseconds.</p>

<section class="panel">
<h2 style="font-size:17px;margin:0 0 12px">Timestamp to date</h2>
<div class="field"><label for="timestamp">Unix timestamp (seconds or milliseconds)</label><input id="timestamp" type="text" inputmode="decimal" placeholder="e.g. 1798459200"></div>
<div class="actions"><button class="btn primary" id="toDate" type="button">Convert to date</button></div>
<div class="result" id="dateResult" hidden><div class="field"><label>UTC date</label><div id="utc"></div></div><div class="field" style="margin-top:10px"><label>Local date and time</label><div id="local"></div></div><div class="field" style="margin-top:10px"><label>ISO 8601</label><div id="iso"></div></div></div><div class="status" id="status" role="status" aria-live="polite"></div>
</section>
<section class="panel">
<h2 style="font-size:17px;margin:0 0 12px">Date to timestamp</h2>
<div class="field"><label for="dateTime">Local date and time</label><input id="dateTime" type="datetime-local"></div>
<div class="actions"><button class="btn primary" id="toTimestamp" type="button">Convert to timestamp</button></div>
<div class="result" id="timestampResult" hidden><div class="field"><label>Unix timestamp (seconds)</label><strong id="seconds"></strong></div><div class="field" style="margin-top:10px"><label>Unix timestamp (milliseconds)</label><strong id="milliseconds"></strong></div></div>
</section>
<p class="note">Privacy: all processing happens locally in your browser. Your text and data are not uploaded or stored by this tool.</p>
</main>
</div>
<script>
(() => {

const $=id=>document.getElementById(id);
$('toDate').addEventListener('click',()=>{const raw=$('timestamp').value.trim(),n=Number(raw);if(!raw||!Number.isFinite(n)){$('status').textContent='Enter a valid numeric timestamp.';$('status').className='status show bad';return;}const ms=Math.abs(n)<100000000000?n*1000:n,d=new Date(ms);if(!Number.isFinite(d.getTime())){$('status').textContent='Timestamp is outside the supported date range.';$('status').className='status show bad';return;} $('utc').textContent=d.toUTCString();$('local').textContent=d.toLocaleString();$('iso').textContent=d.toISOString();$('dateResult').hidden=false;$('status').textContent=Math.abs(n)<100000000000?'Interpreted as seconds.':'Interpreted as milliseconds.';$('status').className='status show good';});
$('toTimestamp').addEventListener('click',()=>{const v=$('dateTime').value;if(!v){$('status').textContent='Choose a date and time first.';$('status').className='status show bad';return;}const d=new Date(v);if(!Number.isFinite(d.getTime()))return;const ms=d.getTime();$('seconds').textContent=Math.floor(ms/1000).toString();$('milliseconds').textContent=ms.toString();$('timestampResult').hidden=false;});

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

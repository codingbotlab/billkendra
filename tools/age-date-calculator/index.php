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
<title>Age & Date Calculator | BillKendra Tools</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:1000px;margin:auto;padding:26px 20px 55px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:42px;gap:15px}.brand{font-size:19px;font-weight:800}.brand span{color:#5368df}.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}
.eyebrow{font-size:12px;color:#5868d8;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,43px);letter-spacing:-1.5px;margin:8px 0}.sub{color:#667085;line-height:1.6;margin:0 0 25px}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}.tab{border:1px solid #e1e5ee;background:#fff;color:#586174;border-radius:30px;padding:10px 15px;font:600 13px inherit;cursor:pointer}.tab.active{background:#202b49;color:#fff;border-color:#202b49}
.panel{background:#fff;border:1px solid #e6e9f1;border-radius:18px;padding:22px;box-shadow:0 8px 28px #17264a08}.panel h2{font-size:18px;margin:0 0 6px}.desc{font-size:13px;color:#778196;margin:0 0 20px}
.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.field label{display:block;font-size:12px;font-weight:700;color:#667085;margin-bottom:7px}.field input,.field select{width:100%;border:1px solid #e1e5ee;border-radius:10px;padding:12px;font:inherit;color:#172033;background:#fff;min-height:45px;outline:none}.field input:focus,.field select:focus{border-color:#8794e8;box-shadow:0 0 0 3px #5368df18}
.actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:18px}.btn{border:1px solid #e1e5ee;background:#fff;border-radius:9px;padding:11px 16px;font:600 13px inherit;color:#46536b;cursor:pointer}.btn.primary{background:#202b49;color:#fff;border-color:#202b49}
.result{display:none;margin-top:18px;background:#f3f5ff;border:1px solid #e1e6ff;border-radius:14px;padding:18px}.result.show{display:block}.result-title{font-size:12px;color:#6674c8;font-weight:800;text-transform:uppercase;letter-spacing:.8px}.result-main{font-size:clamp(23px,4vw,32px);font-weight:800;color:#202b49;margin:7px 0}.result-sub{font-size:13px;color:#65708a;line-height:1.6}.result-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px}.mini{background:#fff;border:1px solid #e6e9f5;border-radius:10px;padding:12px}.mini strong{display:block;font-size:20px;color:#202b49}.mini span{font-size:11px;color:#7a8497}
.error{display:none;color:#b42318;font-size:13px;margin-top:12px}.error.show{display:block}
@media(max-width:620px){.wrap{padding:20px 14px 40px}.top{margin-bottom:30px}.panel{padding:16px}.fields{grid-template-columns:1fr}.result-grid{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>
<div class="wrap">
<header class="top"><div class="brand">Bill<span>Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><a class="back" href="../">← Tools Center</a></header>
<main>
<div class="eyebrow">Date & time utility</div><h1>Age & Date Calculator</h1><p class="sub">Calculate age, find the days between two dates, or add and subtract days from a date.</p>
<nav class="tabs" aria-label="Calculator type">
<button class="tab active" type="button" data-tab="age">Age Calculator</button>
<button class="tab" type="button" data-tab="difference">Date Difference</button>
<button class="tab" type="button" data-tab="add">Add / Subtract Days</button>
</nav>
<section class="panel" id="agePanel">
<h2>Calculate your age</h2><p class="desc">Enter your date of birth and the date you want to calculate age on.</p>
<div class="fields">
<div class="field"><label for="dob">Date of birth</label><input type="date" id="dob"></div>
<div class="field"><label for="ageAt">Age on date</label><input type="date" id="ageAt"></div>
</div>
<div class="actions"><button class="btn primary" id="ageCalc" type="button">Calculate Age</button><button class="btn" id="ageReset" type="button">Reset</button></div>
<div class="error" id="ageError"></div>
<div class="result" id="ageResult" aria-live="polite"><div class="result-title">Calculated age</div><div class="result-main" id="ageMain"></div><div class="result-sub" id="ageDetail"></div><div class="result-grid"><div class="mini"><strong id="ageMonths"></strong><span>Total months</span></div><div class="mini"><strong id="ageWeeks"></strong><span>Total weeks</span></div><div class="mini"><strong id="ageDays"></strong><span>Total days</span></div></div></div>
</section>
<section class="panel" id="differencePanel" hidden>
<h2>Find the difference between dates</h2><p class="desc">See the calendar difference and total number of days between two dates.</p>
<div class="fields">
<div class="field"><label for="dateFrom">Start date</label><input type="date" id="dateFrom"></div>
<div class="field"><label for="dateTo">End date</label><input type="date" id="dateTo"></div>
</div>
<div class="actions"><button class="btn primary" id="diffCalc" type="button">Calculate Difference</button><button class="btn" id="diffReset" type="button">Reset</button></div>
<div class="error" id="diffError"></div>
<div class="result" id="diffResult" aria-live="polite"><div class="result-title">Date difference</div><div class="result-main" id="diffMain"></div><div class="result-sub" id="diffDetail"></div></div>
</section>
<section class="panel" id="addPanel" hidden>
<h2>Add or subtract days</h2><p class="desc">Choose a starting date and enter how many days to move forward or backward.</p>
<div class="fields">
<div class="field"><label for="baseDate">Starting date</label><input type="date" id="baseDate"></div>
<div class="field"><label for="dayCount">Number of days</label><input type="number" id="dayCount" min="0" step="1" placeholder="e.g. 30"></div>
<div class="field"><label for="operation">Operation</label><select id="operation"><option value="add">Add days</option><option value="subtract">Subtract days</option></select></div>
</div>
<div class="actions"><button class="btn primary" id="addCalc" type="button">Calculate Date</button><button class="btn" id="addReset" type="button">Reset</button></div>
<div class="error" id="addError"></div>
<div class="result" id="addResult" aria-live="polite"><div class="result-title">Calculated date</div><div class="result-main" id="addMain"></div><div class="result-sub" id="addDetail"></div></div>
</section>
</main>
</div>
<script>
(() => {
 const $=id=>document.getElementById(id);
 const today=()=>{const d=new Date();return new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,10)};
 const parse=s=>{if(!s)return null;const p=s.split('-').map(Number);if(p.length!==3)return null;const d=new Date(p[0],p[1]-1,p[2]);return d.getFullYear()===p[0]&&d.getMonth()===p[1]-1&&d.getDate()===p[2]?d:null};
 const utc=d=>Date.UTC(d.getFullYear(),d.getMonth(),d.getDate());
 const fmt=d=>d.toLocaleDateString(undefined,{day:'numeric',month:'long',year:'numeric'});
 const days=(a,b)=>Math.round((utc(b)-utc(a))/86400000);
 const showError=(id,msg)=>{$(id).textContent=msg;$(id).classList.toggle('show',!!msg)};
 const showResult=id=>$(id).classList.add('show');
 const hideResult=id=>$(id).classList.remove('show');
 $('ageAt').value=today();
 $('baseDate').value=today();
 document.querySelectorAll('.tab').forEach(btn=>btn.addEventListener('click',()=>{
  document.querySelectorAll('.tab').forEach(b=>b.classList.toggle('active',b===btn));
  ['age','difference','add'].forEach(k=>$(k+'Panel').hidden=k!==btn.dataset.tab);
 }));
 $('ageCalc').addEventListener('click',()=>{
  const birth=parse($('dob').value),at=parse($('ageAt').value);
  hideResult('ageResult');showError('ageError','');
  if(!birth||!at){showError('ageError','Please enter both valid dates.');return;}
  if(birth>at){showError('ageError','Date of birth cannot be after the calculation date.');return;}
  let y=at.getFullYear()-birth.getFullYear(),m=at.getMonth()-birth.getMonth(),d=at.getDate()-birth.getDate();
  if(d<0){m--;const prev=new Date(at.getFullYear(),at.getMonth(),0);d+=prev.getDate();}
  if(m<0){y--;m+=12;}
  const total=days(birth,at);
  $('ageMain').textContent=y+' years, '+m+' months, '+d+' days';
  $('ageDetail').textContent='From '+fmt(birth)+' to '+fmt(at)+'.';
  $('ageMonths').textContent=(y*12+m).toLocaleString();
  $('ageWeeks').textContent=Math.floor(total/7).toLocaleString();
  $('ageDays').textContent=total.toLocaleString();
  showResult('ageResult');
 });
 $('ageReset').addEventListener('click',()=>{$('dob').value='';$('ageAt').value=today();hideResult('ageResult');showError('ageError','');});
 $('diffCalc').addEventListener('click',()=>{
  const a=parse($('dateFrom').value),b=parse($('dateTo').value);
  hideResult('diffResult');showError('diffError','');
  if(!a||!b){showError('diffError','Please enter both valid dates.');return;}
  const n=Math.abs(days(a,b)),start=a<=b?a:b,end=a<=b?b:a;
  let y=end.getFullYear()-start.getFullYear(),m=end.getMonth()-start.getMonth(),d=end.getDate()-start.getDate();
  if(d<0){m--;d+=new Date(end.getFullYear(),end.getMonth(),0).getDate();}
  if(m<0){y--;m+=12;}
  $('diffMain').textContent=n.toLocaleString()+' days';
  $('diffDetail').textContent=y+' years, '+m+' months and '+d+' days between '+fmt(start)+' and '+fmt(end)+'.';
  showResult('diffResult');
 });
 $('diffReset').addEventListener('click',()=>{$('dateFrom').value='';$('dateTo').value='';hideResult('diffResult');showError('diffError','');});
 $('addCalc').addEventListener('click',()=>{
  const base=parse($('baseDate').value),raw=$('dayCount').value;
  hideResult('addResult');showError('addError','');
  if(!base||raw===''||!Number.isSafeInteger(Number(raw))||Number(raw)<0){showError('addError','Enter a valid date and a whole number of days (0 or more).');return;}
  const n=Number(raw)*( $('operation').value==='subtract'?-1:1);
  const result=new Date(base.getFullYear(),base.getMonth(),base.getDate()+n);
  if(!Number.isFinite(result.getTime())){showError('addError','That date is outside the supported range.');return;}
  $('addMain').textContent=fmt(result);
  $('addDetail').textContent=fmt(base)+' '+(n<0?'minus':'plus')+' '+Math.abs(n).toLocaleString()+' days.';
  showResult('addResult');
 });
 $('addReset').addEventListener('click',()=>{$('baseDate').value=today();$('dayCount').value='';$('operation').value='add';hideResult('addResult');showError('addError','');});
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

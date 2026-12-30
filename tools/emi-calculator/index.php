<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
/** Standalone EMI calculator. All calculations run in the browser. */
?>
<!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f7f8fc">
<title>EMI Calculator | BillKendra</title>
<style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182238;background:#f7f8fc}*{box-sizing:border-box}body{margin:0}.wrap{max-width:900px;margin:auto;padding:26px 18px 55px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:38px}.brand{font-weight:850;font-size:18px}.brand b{color:#5668db}.back{color:#58647a;text-decoration:none;font-size:13px;font-weight:650}.eyebrow{color:#5868d8;font-size:12px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,42px);letter-spacing:-1.4px;margin:8px 0}.sub{color:#68748a;line-height:1.6;margin:0}.layout{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:25px}.panel{background:#fff;border:1px solid #e5e9f1;border-radius:17px;padding:22px;box-shadow:0 8px 26px #18264a08}.panel h2{font-size:18px;margin:0 0 16px}.field{margin:14px 0}.field label{display:flex;justify-content:space-between;gap:8px;font-size:13px;font-weight:750;margin-bottom:8px}.field input{width:100%;border:1px solid #dfe4ed;border-radius:10px;padding:13px;background:#fbfcfe;font:inherit;font-size:14px;outline-color:#6575df}.field input[type=range]{padding:0;accent-color:#5668db}.range-row{display:flex;align-items:center;gap:12px}.range-row input[type=range]{flex:1}.range-row input[type=number]{width:118px}.result{background:#f0f2ff;border-radius:13px;padding:18px;margin-bottom:12px}.result small{display:block;color:#6874a2;font-size:12px;font-weight:750}.result strong{display:block;color:#3f51c3;font-size:clamp(28px,4vw,36px);letter-spacing:-.8px;margin-top:5px}.stats{display:grid;grid-template-columns:1fr 1fr;gap:10px}.stat{border:1px solid #e8ebf3;border-radius:11px;padding:12px}.stat span{display:block;color:#7b8598;font-size:11px;font-weight:700}.stat b{display:block;font-size:16px;margin-top:5px;overflow-wrap:anywhere}.bar{height:11px;border-radius:20px;overflow:hidden;background:#e8ebf3;display:flex;margin:16px 0 8px}.principal{background:#5668db}.interest{background:#f0ad54}.legend{display:flex;gap:14px;flex-wrap:wrap;font-size:11px;color:#748096}.dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px}.btn{border:0;border-radius:10px;padding:12px 16px;background:#5365d8;color:#fff;font-weight:750;font-size:13px;cursor:pointer}.secondary{background:#edf0ff;color:#4658c4}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:15px}.note{color:#7b8698;font-size:12px;line-height:1.5;margin-top:18px}@media(max-width:680px){.wrap{padding:20px 14px 40px}.top{margin-bottom:28px}.layout{grid-template-columns:1fr}.panel{padding:18px}}
</style></head>
<body><div class="wrap">
<header class="top"><div class="brand">Bill<b>Kendra</b> <span style="color:#9aa2b2;font-weight:600">/ EMI Calculator</span></div><a class="back" href="/tools/">← All tools</a></header>
<main><div class="eyebrow">Loan planning</div><h1>EMI Calculator</h1><p class="sub">Estimate your monthly loan instalment, total interest and overall repayment.</p>
<div class="layout">
<section class="panel"><h2>Loan details</h2>
<div class="field"><label for="principal">Loan amount (₹)</label><div class="range-row"><input id="principalRange" type="range" min="10000" max="10000000" step="10000" value="500000"><input id="principal" type="number" min="1" max="1000000000" step="1000" value="500000"></div></div>
<div class="field"><label for="rate">Annual interest rate (%)</label><div class="range-row"><input id="rateRange" type="range" min="0" max="30" step=".1" value="9"><input id="rate" type="number" min="0" max="100" step=".01" value="9"></div></div>
<div class="field"><label for="years">Loan tenure (years)</label><div class="range-row"><input id="yearsRange" type="range" min="1" max="30" step="1" value="5"><input id="years" type="number" min="1" max="50" step="1" value="5"></div></div>
<div class="actions"><button class="btn secondary" id="reset" type="button">Reset values</button></div>
</section>
<section class="panel"><h2>Estimated repayment</h2>
<div class="result"><small>Monthly EMI</small><strong id="emi">₹10,379</strong></div>
<div class="stats"><div class="stat"><span>Principal amount</span><b id="principalOut">₹5,00,000</b></div><div class="stat"><span>Total interest</span><b id="interestOut">₹1,22,740</b></div><div class="stat"><span>Total payment</span><b id="totalOut">₹6,22,740</b></div><div class="stat"><span>Loan duration</span><b id="durationOut">60 months</b></div></div>
<div class="bar"><div class="principal" id="principalBar" style="width:80%"></div><div class="interest" id="interestBar" style="width:20%"></div></div>
<div class="legend"><span><i class="dot" style="background:#5668db"></i>Principal</span><span><i class="dot" style="background:#f0ad54"></i>Interest</span></div>
<div class="actions"><button class="btn" id="copy" type="button">Copy calculation</button></div>
</section></div>
<p class="note">This is an estimate using a fixed annual interest rate and monthly reducing-balance EMI formula. Actual lender calculations may vary due to fees, rate changes, payment dates and rounding. This calculator is not a loan offer.</p>
</main></div>
<script>
(() => {
 const $=id=>document.getElementById(id);
 const fmt=n=>'₹'+Number(n).toLocaleString('en-IN',{maximumFractionDigits:2});
 const pairs=[['principal','principalRange'],['rate','rateRange'],['years','yearsRange']];
 let current={};
 function calculate(){
  const p=Number($('principal').value),annual=Number($('rate').value),years=Number($('years').value);
  if(!Number.isFinite(p)||!Number.isFinite(annual)||!Number.isFinite(years)||p<=0||annual<0||years<=0){$('emi').textContent='Enter valid values';return;}
  const n=Math.round(years*12),r=annual/1200;
  const emi=r===0?p/n:p*r*Math.pow(1+r,n)/(Math.pow(1+r,n)-1);
  const total=emi*n,interest=total-p;
  $('emi').textContent=fmt(emi);$('principalOut').textContent=fmt(p);$('interestOut').textContent=fmt(interest);$('totalOut').textContent=fmt(total);$('durationOut').textContent=n+' months';
  const pPct=total>0?p/total*100:100;
  $('principalBar').style.width=pPct+'%';$('interestBar').style.width=(100-pPct)+'%';
  current={p,annual,years,n,emi,interest,total};
 }
 pairs.forEach(([num,range])=>{
  $(num).addEventListener('input',()=>{const v=Number($(num).value);if(Number.isFinite(v))$(range).value=v;calculate();});
  $(range).addEventListener('input',()=>{$(num).value=$(range).value;calculate();});
 });
 $('reset').addEventListener('click',()=>{[['principal','500000'],['rate','9'],['years','5']].forEach(([id,v])=>$(id).value=v);pairs.forEach(([n,r])=>$(r).value=$(n).value);calculate();});
 $('copy').addEventListener('click',async()=>{
  const c=current;if(!c.p)return;
  const text='EMI Calculation\nLoan amount: '+fmt(c.p)+'\nAnnual interest: '+c.annual+'%\nTenure: '+c.years+' years ('+c.n+' months)\nMonthly EMI: '+fmt(c.emi)+'\nTotal interest: '+fmt(c.interest)+'\nTotal payment: '+fmt(c.total);
  try{await navigator.clipboard.writeText(text);$('copy').textContent='Copied!';setTimeout(()=>$('copy').textContent='Copy calculation',1300);}catch(e){$('copy').textContent='Copy unavailable';}
 });
 calculate();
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

</body></html>

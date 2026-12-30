<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
/** Standalone percentage calculator. All calculations run locally in the browser. */
?>
<!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f7f8fc">
<title>Percentage Calculator | BillKendra Tools</title>
<meta name="description" content="Free percentage calculator: find a percentage of a number, calculate what percent one number is of another, and work out percentage increase or decrease.">
<style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182238;background:#f7f8fc}*{box-sizing:border-box}body{margin:0}.wrap{max-width:920px;margin:auto;padding:26px 18px 55px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:38px}.brand{font-weight:850;font-size:18px}.brand b{color:#5668db}.back{color:#58647a;text-decoration:none;font-size:13px;font-weight:650}.eyebrow{color:#5868d8;font-size:12px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,42px);letter-spacing:-1.4px;margin:8px 0}.sub{color:#68748a;line-height:1.6;margin:0}.layout{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:25px}.panel{background:#fff;border:1px solid #e5e9f1;border-radius:17px;padding:22px;box-shadow:0 8px 26px #18264a08}.panel h2{font-size:18px;margin:0 0 17px}.field{margin:16px 0}.field label{display:block;font-size:13px;font-weight:750;margin-bottom:8px}.field input,.field select{width:100%;padding:13px;border:1px solid #dfe4ed;border-radius:10px;background:#fbfcfe;color:#182238;font:inherit;outline-color:#6575df}.field input:focus,.field select:focus{border-color:#6575df;box-shadow:0 0 0 3px #6575df18}.hint{font-size:12px;color:#8490a3;margin-top:6px}.result{background:#f0f2ff;border-radius:13px;padding:20px;margin-bottom:13px}.result small{display:block;color:#6874a2;font-size:12px;font-weight:750}.result strong{display:block;color:#3f51c3;font-size:clamp(28px,4vw,37px);letter-spacing:-.8px;margin-top:5px;overflow-wrap:anywhere}.detail{display:flex;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid #edf0f5;font-size:13px}.detail span{color:#758096}.detail b{text-align:right;font-variant-numeric:tabular-nums}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:18px}.btn{border:0;border-radius:10px;padding:12px 16px;background:#5365d8;color:#fff;font-weight:750;font-size:13px;cursor:pointer}.secondary{background:#edf0ff;color:#4658c4}.error{color:#b42318;font-size:12px;min-height:18px;margin-top:10px}.examples{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:18px}.example{background:#fff;border:1px solid #e5e9f1;border-radius:13px;padding:15px}.example b{display:block;font-size:13px}.example span{font-size:12px;color:#758096;line-height:1.5}.note{color:#7b8698;font-size:12px;line-height:1.5;margin-top:20px}footer{text-align:center;color:#8992a3;font-size:12px;padding:28px 15px}
@media(max-width:680px){.wrap{padding:20px 14px 40px}.top{margin-bottom:28px}.layout{grid-template-columns:1fr}.panel{padding:18px}.examples{grid-template-columns:1fr}}
</style>
</head>
<body><div class="wrap">
<header class="top"><div class="brand">Bill<b>Kendra</b> <span style="color:#9aa2b2;font-weight:600">/ Percentage Calculator</span></div><a class="back" href="/tools/">← All tools</a></header>
<main>
<div class="eyebrow">Free online calculator</div><h1>Percentage Calculator</h1><p class="sub">Quickly calculate percentages, percentage increase and percentage decrease.</p>
<div class="layout">
<section class="panel">
<h2>Choose a calculation</h2>
<div class="field"><label for="mode">Calculation type</label><select id="mode">
<option value="of">What is X% of Y?</option>
<option value="is">X is what percent of Y?</option>
<option value="increase">Increase a number by X%</option>
<option value="decrease">Decrease a number by X%</option>
<option value="change">Percentage change from X to Y</option>
</select></div>
<div class="field"><label id="labelA" for="a">Percentage (X)</label><input id="a" type="number" step="any" value="20" inputmode="decimal"><div class="hint" id="hintA">Enter the percentage.</div></div>
<div class="field"><label id="labelB" for="b">Number (Y)</label><input id="b" type="number" step="any" value="500" inputmode="decimal"><div class="hint" id="hintB">Enter the number.</div></div>
<div class="actions"><button class="btn" id="calculate" type="button">Calculate</button><button class="btn secondary" id="reset" type="button">Reset</button></div>
<div class="error" id="error" role="alert"></div>
</section>
<section class="panel" aria-live="polite">
<h2>Your result</h2><div class="result"><small id="resultLabel">20% of 500</small><strong id="result">100</strong></div>
<div class="detail"><span>Calculation</span><b id="formula">20 ÷ 100 × 500</b></div>
<div class="detail"><span>Input X</span><b id="valueA">20</b></div>
<div class="detail"><span>Input Y</span><b id="valueB">500</b></div>
<div class="actions"><button class="btn secondary" id="copy" type="button">Copy result</button></div>
</section>
</div>
<div class="examples">
<div class="example"><b>Percentage of a number</b><span>Find 15% of ₹2,000 or any other value.</span></div>
<div class="example"><b>Increase or decrease</b><span>Apply a percentage rise or reduction to a value.</span></div>
<div class="example"><b>Percentage change</b><span>Compare an original value with a new value.</span></div>
</div>
<p class="note">Results are calculated instantly in your browser. Values can be positive, negative or decimal; a zero denominator is not valid for percentage ratios.</p>
</main>
<footer>© <?php echo date('Y'); ?> BillKendra Tools Center</footer>
</div>
<script>
(() => {
 const $=id=>document.getElementById(id);
 const number=n=>Number(n).toLocaleString('en-IN',{maximumFractionDigits:6});
 const modes={
  of:{a:'Percentage (X)',b:'Number (Y)',ha:'Enter the percentage.',hb:'Enter the number.'},
  is:{a:'Part (X)',b:'Whole (Y)',ha:'Enter the part or amount.',hb:'Enter the whole or total. It cannot be zero.'},
  increase:{a:'Original number',b:'Increase (%)',ha:'Enter the starting value.',hb:'Enter the percentage to add.'},
  decrease:{a:'Original number',b:'Decrease (%)',ha:'Enter the starting value.',hb:'Enter the percentage to subtract.'},
  change:{a:'Original value (X)',b:'New value (Y)',ha:'Enter the starting value. It cannot be zero.',hb:'Enter the new value.'}
 };
 function syncLabels(){
  const m=modes[$('mode').value];
  $('labelA').textContent=m.a;$('labelB').textContent=m.b;$('hintA').textContent=m.ha;$('hintB').textContent=m.hb;
  calculate();
 }
 function calculate(){
  const mode=$('mode').value, a=Number($('a').value), b=Number($('b').value);
  $('error').textContent='';
  if($('a').value.trim()===''||$('b').value.trim()===''||!Number.isFinite(a)||!Number.isFinite(b)){
   $('result').textContent='—';$('formula').textContent='Enter both values';return;
  }
  let result,label,formula;
  if(mode==='of'){result=a/100*b;label=number(a)+'% of '+number(b);formula=number(a)+' ÷ 100 × '+number(b);}
  else if(mode==='is'){
   if(b===0)return invalid('The whole (Y) cannot be zero.');
   result=a/b*100;label=number(a)+' is what percent of '+number(b)+'?';formula=number(a)+' ÷ '+number(b)+' × 100';
  }else if(mode==='increase'){result=a*(1+b/100);label=number(a)+' increased by '+number(b)+'%';formula=number(a)+' + ('+number(a)+' × '+number(b)+' ÷ 100)';}
  else if(mode==='decrease'){result=a*(1-b/100);label=number(a)+' decreased by '+number(b)+'%';formula=number(a)+' − ('+number(a)+' × '+number(b)+' ÷ 100)';}
  else{
   if(a===0)return invalid('The original value (X) cannot be zero.');
   result=(b-a)/Math.abs(a)*100;label='Change from '+number(a)+' to '+number(b);formula='('+number(b)+' − '+number(a)+') ÷ |'+number(a)+'| × 100';
  }
  if(!Number.isFinite(result))return invalid('These values are too large to calculate.');
  $('resultLabel').textContent=label;$('result').textContent=number(result)+(mode==='is'||mode==='change'?'%':'');
  $('formula').textContent=formula;$('valueA').textContent=number(a);$('valueB').textContent=number(b);
 }
 function invalid(message){$('result').textContent='—';$('error').textContent=message;$('formula').textContent='Check the entered values';}
 $('mode').addEventListener('change',syncLabels);
 $('a').addEventListener('input',calculate);$('b').addEventListener('input',calculate);
 $('calculate').addEventListener('click',calculate);
 $('reset').addEventListener('click',()=>{$('mode').value='of';$('a').value='20';$('b').value='500';syncLabels();});
 $('copy').addEventListener('click',async()=>{
  const text='BillKendra Percentage Calculator\n'+$('resultLabel').textContent+'\nResult: '+$('result').textContent+'\nCalculation: '+$('formula').textContent;
  try{await navigator.clipboard.writeText(text);$('copy').textContent='Copied!';setTimeout(()=>$('copy').textContent='Copy result',1400);}
  catch(e){$('error').textContent='Clipboard access is unavailable in this browser.';}
 });
 syncLabels();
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
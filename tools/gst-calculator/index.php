<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
// BillKendra Tools — standalone GST calculator. No login, database, or app bootstrap required.
?><!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#155eef">
<title>Free GST Calculator India | BillKendra Tools</title>
<meta name="description" content="Free GST calculator for India. Calculate GST inclusive or exclusive amounts with CGST, SGST and IGST breakup.">
<style>
:root{--blue:#155eef;--blue2:#eff6ff;--ink:#172033;--muted:#667085;--line:#e5eaf2;--bg:#f5f7fb;--green:#07845a}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif}
a{color:inherit;text-decoration:none}.top{background:#fff;border-bottom:1px solid var(--line)}.nav{max-width:1080px;margin:auto;padding:15px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{font-weight:800;font-size:20px;letter-spacing:-.5px}.brand span{color:var(--blue)}.back{font-size:13px;color:#475467;font-weight:650}
main{max-width:1080px;margin:34px auto;padding:0 22px}.intro{margin-bottom:23px}.eyebrow{color:var(--blue);font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:1px}.intro h1{font-size:clamp(27px,4vw,38px);letter-spacing:-1.1px;margin:6px 0}.intro p{color:var(--muted);margin:0}
.layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(320px,.95fr);gap:20px;align-items:start}.panel{background:#fff;border:1px solid var(--line);border-radius:17px;padding:24px;box-shadow:0 5px 20px #1b2a4410}.panel h2{font-size:17px;margin:0 0 20px;letter-spacing:-.2px}
.field{margin-bottom:18px}.field label,.field-label{display:block;font-size:13px;font-weight:700;margin-bottom:8px}.amount-wrap{display:flex;border:1px solid #d0d5dd;border-radius:10px;overflow:hidden;background:#fff}.currency{padding:12px 14px;background:#f9fafb;border-right:1px solid var(--line);font-weight:700;color:#475467}.amount-wrap input{border:0!important;outline:0!important;box-shadow:none!important;min-width:0}
input,select{width:100%;padding:12px 13px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:var(--ink);font:inherit;outline:none}input:focus,select:focus,.amount-wrap:focus-within{border-color:var(--blue);box-shadow:0 0 0 3px #155eef18}
.segment{display:grid;grid-template-columns:1fr 1fr;gap:8px}.seg-option{border:1px solid #d0d5dd;border-radius:10px;padding:11px 12px;text-align:center;font-weight:700;font-size:13px;cursor:pointer;color:#475467}.seg-option input{display:none}.seg-option.active{border-color:var(--blue);background:var(--blue2);color:var(--blue)}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.hint{font-size:12px;color:var(--muted);margin-top:6px}
.actions{display:flex;gap:10px;margin-top:22px}.btn{border:0;border-radius:10px;padding:12px 17px;font:700 14px inherit;cursor:pointer}.primary{background:var(--blue);color:white;flex:1}.secondary{background:#f2f4f7;color:#344054}.btn:active{transform:translateY(1px)}
.result{background:linear-gradient(145deg,#124fc8,#246bfa);color:white;border:0}.result h2{color:#fff;margin-bottom:5px}.result-sub{font-size:13px;color:#dbe8ff;margin:0 0 20px}.total-label{font-size:13px;color:#dbe8ff}.total{font-size:clamp(30px,4vw,40px);font-weight:850;letter-spacing:-1px;margin:2px 0 18px;overflow-wrap:anywhere}.result-line{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-top:1px solid #ffffff30;font-size:14px}.result-line span:first-child{color:#e3edff}.result-line strong{font-variant-numeric:tabular-nums;text-align:right}.breakup{background:#fff;color:var(--ink);border-radius:12px;padding:14px 15px;margin-top:15px}.breakup .result-line{border-color:var(--line);padding:8px 0}.breakup .result-line span:first-child{color:var(--muted)}.breakup .result-line:last-child{border:0;padding-bottom:0}.note{font-size:12px;color:#dbe8ff;margin:14px 0 0}
.features{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:20px}.feature{background:#fff;border:1px solid var(--line);border-radius:13px;padding:15px}.feature b{display:block;font-size:13px;margin-bottom:3px}.feature span{font-size:12px;color:var(--muted)}
footer{text-align:center;color:var(--muted);font-size:12px;padding:28px 15px}
@media(max-width:760px){main{margin:24px auto;padding:0 14px}.nav{padding:13px 15px}.layout{grid-template-columns:1fr}.panel{padding:19px}.features{grid-template-columns:1fr}.intro h1{font-size:29px}}
@media(max-width:390px){.grid2{grid-template-columns:1fr;gap:0}.actions{flex-wrap:wrap}.secondary{flex:1}}
</style>
</head>
<body>
<header class="top"><nav class="nav"><a class="brand" href="/tools/">BillKendra<span> Tools</span></a><a class="back" href="/tools/">← All tools</a></nav></header>
<main>
<section class="intro"><div class="eyebrow">Free online business tool</div><h1>GST Calculator</h1><p>Calculate GST quickly with an instant CGST, SGST and IGST breakup.</p></section>
<div class="layout">
<section class="panel">
<h2>Enter amount and GST details</h2>
<div class="field"><label for="amount">Amount (₹)</label><div class="amount-wrap"><span class="currency">₹</span><input id="amount" type="number" min="0" step="0.01" value="1000" inputmode="decimal" placeholder="Enter amount"></div></div>
<div class="field"><span class="field-label">Calculation type</span><div class="segment" id="modeGroup">
<label class="seg-option active"><input type="radio" name="mode" value="exclusive" checked>GST Exclusive</label>
<label class="seg-option"><input type="radio" name="mode" value="inclusive">GST Inclusive</label></div><div class="hint">Exclusive: GST is added to the entered amount. Inclusive: GST is already included.</div></div>
<div class="grid2">
<div class="field"><label for="rate">GST rate</label><select id="rate"><option value="0">0%</option><option value="3">3%</option><option value="5">5%</option><option value="12">12%</option><option value="18" selected>18%</option><option value="28">28%</option></select></div>
<div class="field"><label for="taxType">Tax type</label><select id="taxType"><option value="intra">Within state (CGST + SGST)</option><option value="inter">Other state (IGST)</option></select></div>
</div>
<div class="actions"><button class="btn primary" id="calculate" type="button">Calculate GST</button><button class="btn secondary" id="reset" type="button">Reset</button></div>
</section>
<section class="panel result" aria-live="polite">
<h2>Calculation result</h2><p class="result-sub" id="resultCaption">GST exclusive · 18% GST</p>
<div class="total-label">Final amount</div><div class="total" id="grandTotal">₹1,180.00</div>
<div class="result-line"><span>Entered amount</span><strong id="entered">₹1,000.00</strong></div>
<div class="result-line"><span>Taxable amount</span><strong id="taxable">₹1,000.00</strong></div>
<div class="result-line"><span>Total GST</span><strong id="gst">₹180.00</strong></div>
<div class="breakup" id="breakup"><div class="result-line" id="cgstRow"><span>CGST (9%)</span><strong id="cgst">₹90.00</strong></div><div class="result-line" id="sgstRow"><span>SGST (9%)</span><strong id="sgst">₹90.00</strong></div><div class="result-line" id="igstRow" hidden><span>IGST (18%)</span><strong id="igst">₹180.00</strong></div></div>
<p class="note">Rounded to 2 decimal places. Confirm the applicable GST rate and place of supply for your transaction.</p>
<div class="actions"><button class="btn secondary" id="copy" type="button">Copy result</button></div>
</section>
</div>
<div class="features"><div class="feature"><b>Inclusive & exclusive</b><span>Extract GST or add GST to a base amount.</span></div><div class="feature"><b>Complete tax breakup</b><span>See CGST + SGST or IGST separately.</span></div><div class="feature"><b>Free and private</b><span>Calculations happen in your browser. No login.</span></div></div>
</main>
<footer>© <?php echo date('Y'); ?> BillKendra Tools · For calculation assistance only.</footer>
<script>
(function(){
 const $=id=>document.getElementById(id);
 const money=n=>'₹'+(Number.isFinite(n)?n:0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
 const selectedMode=()=>document.querySelector('input[name="mode"]:checked').value;
 function calculate(){
   const raw=Number($('amount').value), rate=Number($('rate').value), mode=selectedMode(), type=$('taxType').value;
   if(!Number.isFinite(raw)||raw<0){$('amount').setCustomValidity('Enter a valid amount of zero or more.');$('amount').reportValidity();return;}
   $('amount').setCustomValidity('');
   const taxable=mode==='inclusive'?(raw/(1+rate/100)):raw;
   const tax=mode==='inclusive'?(raw-taxable):(raw*rate/100);
   const total=mode==='inclusive'?raw:(raw+tax);
   const half=tax/2;
   $('resultCaption').textContent=(mode==='inclusive'?'GST inclusive':'GST exclusive')+' · '+rate+'% GST';
   $('grandTotal').textContent=money(total);$('entered').textContent=money(raw);$('taxable').textContent=money(taxable);$('gst').textContent=money(tax);
   if(type==='intra'){
     $('cgstRow').hidden=false;$('sgstRow').hidden=false;$('igstRow').hidden=true;
     $('cgstRow').querySelector('span').textContent='CGST ('+(rate/2)+'%)';
     $('sgstRow').querySelector('span').textContent='SGST ('+(rate/2)+'%)';
     $('cgst').textContent=money(half);$('sgst').textContent=money(half);
   }else{
     $('cgstRow').hidden=true;$('sgstRow').hidden=true;$('igstRow').hidden=false;
     $('igstRow').querySelector('span').textContent='IGST ('+rate+'%)';$('igst').textContent=money(tax);
   }
 }
 document.querySelectorAll('input[name="mode"]').forEach(input=>input.addEventListener('change',()=>{
   document.querySelectorAll('.seg-option').forEach(label=>label.classList.toggle('active',label.querySelector('input').checked));calculate();
 }));
 ['amount','rate','taxType'].forEach(id=>$(id).addEventListener('input',calculate));
 $('calculate').addEventListener('click',calculate);
 $('reset').addEventListener('click',()=>{$('amount').value='1000';$('rate').value='18';$('taxType').value='intra';document.querySelector('input[name="mode"][value="exclusive"]').checked=true;document.querySelectorAll('.seg-option').forEach(label=>label.classList.toggle('active',label.querySelector('input').checked));calculate();});
 $('copy').addEventListener('click',async()=>{
   const lines=['BillKendra GST Calculation','Calculation: '+$('resultCaption').textContent,'Entered amount: '+$('entered').textContent,'Taxable amount: '+$('taxable').textContent,'Total GST: '+$('gst').textContent];
   if(!$('cgstRow').hidden)lines.push('CGST: '+$('cgst').textContent,'SGST: '+$('sgst').textContent);else lines.push('IGST: '+$('igst').textContent);
   lines.push('Final amount: '+$('grandTotal').textContent);
   const btn=$('copy');
   try{await navigator.clipboard.writeText(lines.join('\n'));btn.textContent='Copied!';}
   catch(e){const area=document.createElement('textarea');area.value=lines.join('\n');document.body.appendChild(area);area.select();document.execCommand('copy');area.remove();btn.textContent='Copied!';}
   setTimeout(()=>btn.textContent='Copy result',1600);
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
  <a href="https://billkendra.com/" aria-label="Visit BillKendra Billing Solution">
    <span class="bk-billing-toast__mark" aria-hidden="true">BK</span>
    <span class="bk-billing-toast__copy"><strong>BillKendra</strong><small>Billing Solution · GST · Stock · Reports</small></span>
  </a>
  <button class="bk-billing-toast__close" type="button" aria-label="Close BillKendra message" title="Close">×</button>
</aside>
<script>
(function(){
  var toast=document.getElementById('bkBillingToast');
  if(!toast)return;
  var close=toast.querySelector('.bk-billing-toast__close');
  if(close)close.addEventListener('click',function(){toast.remove();});
})();
</script>

</body>
</html>
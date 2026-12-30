<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
// BillKendra Tools — standalone discount calculator. No login, database, or app bootstrap.
?><!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#155eef">
<title>Free Discount Calculator | BillKendra Tools</title>
<meta name="description" content="Calculate percentage or fixed discounts, final price and total savings with this free discount calculator.">
<style>
:root{--blue:#155eef;--ink:#172033;--muted:#667085;--line:#e5eaf2;--bg:#f5f7fb;--green:#087443}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif}
a{color:inherit;text-decoration:none}.top{background:#fff;border-bottom:1px solid var(--line)}.nav{max-width:1050px;margin:auto;padding:15px 22px;display:flex;justify-content:space-between;align-items:center;gap:12px}.brand{font-size:20px;font-weight:800}.brand span{color:var(--blue)}.back{font-size:13px;font-weight:650;color:#475467}
main{max-width:1050px;margin:34px auto;padding:0 22px}.intro{margin-bottom:23px}.eyebrow{font-size:12px;color:var(--blue);font-weight:800;letter-spacing:1px;text-transform:uppercase}.intro h1{font-size:clamp(28px,4vw,38px);letter-spacing:-1px;margin:6px 0}.intro p{color:var(--muted);margin:0}
.layout{display:grid;grid-template-columns:1fr .9fr;gap:20px;align-items:start}.panel{background:#fff;border:1px solid var(--line);border-radius:17px;padding:24px;box-shadow:0 5px 20px #1b2a4410}.panel h2{font-size:17px;margin:0 0 20px}
.field{margin-bottom:18px}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:8px}.input-wrap{display:flex;border:1px solid #d0d5dd;border-radius:10px;overflow:hidden;background:#fff}.prefix{padding:12px 14px;background:#f9fafb;border-right:1px solid var(--line);color:#475467;font-weight:700}.input-wrap input{border:0!important;box-shadow:none!important;min-width:0}
input,select{width:100%;padding:12px 13px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:var(--ink);font:inherit;outline:none}input:focus,select:focus,.input-wrap:focus-within{border-color:var(--blue);box-shadow:0 0 0 3px #155eef18}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.hint{font-size:12px;color:var(--muted);margin-top:6px}.actions{display:flex;gap:10px;margin-top:22px}.btn{border:0;border-radius:10px;padding:12px 17px;font:700 14px inherit;cursor:pointer}.primary{background:var(--blue);color:#fff;flex:1}.secondary{background:#f2f4f7;color:#344054}
.result{background:linear-gradient(145deg,#124fc8,#246bfa);color:#fff;border:0}.result h2{margin-bottom:5px}.sub{font-size:13px;color:#dbe8ff;margin:0 0 20px}.biglabel{font-size:13px;color:#dbe8ff}.big{font-size:clamp(31px,4vw,40px);font-weight:850;letter-spacing:-1px;margin:2px 0 18px;overflow-wrap:anywhere}.line{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-top:1px solid #ffffff30;font-size:14px}.line span{color:#e3edff}.line strong{text-align:right;font-variant-numeric:tabular-nums}.saved{background:#fff;color:var(--green);padding:13px 14px;border-radius:12px;margin-top:15px;display:flex;justify-content:space-between;gap:10px;font-weight:750}.saved span{color:#667085;font-size:13px;font-weight:600}.note{font-size:12px;color:#dbe8ff;margin:14px 0 0}
.features{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:20px}.feature{background:#fff;border:1px solid var(--line);border-radius:13px;padding:15px}.feature b{display:block;font-size:13px}.feature span{font-size:12px;color:var(--muted)}
footer{text-align:center;color:var(--muted);font-size:12px;padding:28px 15px}
@media(max-width:740px){main{margin:24px auto;padding:0 14px}.nav{padding:13px 15px}.layout{grid-template-columns:1fr}.panel{padding:19px}.features{grid-template-columns:1fr}.intro h1{font-size:29px}}
@media(max-width:390px){.grid2{grid-template-columns:1fr;gap:0}.actions{flex-wrap:wrap}.secondary{flex:1}}
</style>
</head>
<body>
<header class="top"><nav class="nav"><a class="brand" href="/tools/">BillKendra<span> Tools</span></a><a class="back" href="/tools/">← All tools</a></nav></header>
<main>
<section class="intro"><div class="eyebrow">Free online business tool</div><h1>Discount Calculator</h1><p>Find the discounted price, discount amount and total savings in seconds.</p></section>
<div class="layout">
<section class="panel">
<h2>Enter price and discount</h2>
<div class="field"><label for="price">Original price (₹)</label><div class="input-wrap"><span class="prefix">₹</span><input id="price" type="number" min="0" step="0.01" value="1000" inputmode="decimal"></div></div>
<div class="grid2">
<div class="field"><label for="discountType">Discount type</label><select id="discountType"><option value="percent">Percentage (%)</option><option value="fixed">Fixed amount (₹)</option></select></div>
<div class="field"><label for="discount">Discount value</label><input id="discount" type="number" min="0" step="0.01" value="20" inputmode="decimal"></div>
</div>
<div class="field"><label for="quantity">Quantity</label><input id="quantity" type="number" min="1" step="1" value="1" inputmode="numeric"><div class="hint">Calculates the total for all items.</div></div>
<div class="actions"><button class="btn primary" id="calculate" type="button">Calculate discount</button><button class="btn secondary" id="reset" type="button">Reset</button></div>
</section>
<section class="panel result" aria-live="polite">
<h2>Your result</h2><p class="sub" id="caption">20% discount · 1 item</p>
<div class="biglabel">Price after discount</div><div class="big" id="finalPrice">₹800.00</div>
<div class="line"><span>Original total</span><strong id="originalTotal">₹1,000.00</strong></div>
<div class="line"><span>Discount per item</span><strong id="perDiscount">₹200.00</strong></div>
<div class="line"><span>Discount total</span><strong id="discountTotal">₹200.00</strong></div>
<div class="saved"><span>Total savings</span><strong id="savings">₹200.00</strong></div>
<p class="note">Discount is capped at the original price. Taxes and other charges are not included.</p>
<div class="actions"><button class="btn secondary" id="copy" type="button">Copy result</button></div>
</section>
</div>
<div class="features"><div class="feature"><b>Percentage discount</b><span>Calculate offers such as 10%, 20% or 50% off.</span></div><div class="feature"><b>Fixed discount</b><span>Subtract a fixed rupee amount from each item.</span></div><div class="feature"><b>Multiple quantities</b><span>See total payable and savings for several items.</span></div></div>
</main>
<footer>© <?php echo date('Y'); ?> BillKendra Tools · For calculation assistance only.</footer>
<script>
(function(){
 const $=id=>document.getElementById(id);
 const money=n=>'₹'+n.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
 function calculate(){
  const price=Number($('price').value), value=Number($('discount').value), qty=Number($('quantity').value), type=$('discountType').value;
  for(const [id,val,min] of [['price',price,0],['discount',value,0],['quantity',qty,1]]){
   if(!Number.isFinite(val)||val<min||((id==='quantity')&&!Number.isInteger(val))){$(id).setCustomValidity(id==='quantity'?'Enter a whole quantity of at least 1.':'Enter a valid value of zero or more.');$(id).reportValidity();return;}
   $(id).setCustomValidity('');
  }
  const perDiscount=Math.min(price,type==='percent'?price*value/100:value);
  const perFinal=Math.max(0,price-perDiscount), totalDiscount=perDiscount*qty;
  const original=price*qty, final=perFinal*qty;
  $('caption').textContent=(type==='percent'?value+'%':'₹'+value.toLocaleString('en-IN'))+' discount · '+qty+' item'+(qty===1?'':'s');
  $('finalPrice').textContent=money(final);$('originalTotal').textContent=money(original);
  $('perDiscount').textContent=money(perDiscount);$('discountTotal').textContent=money(totalDiscount);$('savings').textContent=money(totalDiscount);
 }
 ['price','discount','quantity','discountType'].forEach(id=>$(id).addEventListener('input',calculate));
 $('calculate').addEventListener('click',calculate);
 $('reset').addEventListener('click',()=>{$('price').value='1000';$('discountType').value='percent';$('discount').value='20';$('quantity').value='1';calculate();});
 $('copy').addEventListener('click',async()=>{
  const text=['BillKendra Discount Calculation',$('caption').textContent,'Original total: '+$('originalTotal').textContent,'Discount total: '+$('discountTotal').textContent,'Price after discount: '+$('finalPrice').textContent].join('\n');
  const btn=$('copy');
  try{await navigator.clipboard.writeText(text);}catch(e){const area=document.createElement('textarea');area.value=text;document.body.appendChild(area);area.select();document.execCommand('copy');area.remove();}
  btn.textContent='Copied!';setTimeout(()=>btn.textContent='Copy result',1500);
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
<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
/** Standalone browser-only unit converter. */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f7f8fc">
<title>Unit Converter | BillKendra</title>
<style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182238;background:#f7f8fc}*{box-sizing:border-box}body{margin:0}.wrap{max-width:800px;margin:auto;padding:26px 18px 55px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:38px}.brand{font-weight:850;font-size:18px}.brand b{color:#5668db}.back{color:#58647a;text-decoration:none;font-size:13px;font-weight:650}.eyebrow{color:#5868d8;font-size:12px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,42px);letter-spacing:-1.4px;margin:8px 0}.sub{color:#68748a;line-height:1.6;margin:0}.panel{margin-top:25px;background:#fff;border:1px solid #e5e9f1;border-radius:17px;padding:23px;box-shadow:0 8px 26px #18264a08}.field{margin:15px 0}.field label{display:block;font-size:13px;font-weight:750;margin-bottom:8px}.field select,.field input{width:100%;border:1px solid #dfe4ed;border-radius:10px;padding:13px;background:#fbfcfe;font:inherit;font-size:14px;outline-color:#6575df}.row{display:grid;grid-template-columns:1fr 1fr;gap:14px}.result{margin-top:20px;padding:18px;border-radius:13px;background:#f0f2ff}.result small{display:block;color:#6874a2;font-size:12px;font-weight:700}.result strong{display:block;color:#3f51c3;font-size:clamp(25px,5vw,34px);letter-spacing:-.8px;margin-top:5px;overflow-wrap:anywhere}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:17px}.btn{border:0;border-radius:10px;padding:12px 16px;background:#5365d8;color:#fff;font-weight:750;font-size:13px;cursor:pointer}.secondary{background:#edf0ff;color:#4658c4}.note{color:#7b8698;font-size:12px;line-height:1.5;margin-top:18px}@media(max-width:520px){.wrap{padding:20px 14px 40px}.panel{padding:17px}.row{grid-template-columns:1fr;gap:0}.top{margin-bottom:28px}}
</style></head>
<body><div class="wrap">
<header class="top"><div class="brand">Bill<b>Kendra</b> <span style="color:#9aa2b2;font-weight:600">/ Unit Converter</span></div><a class="back" href="/tools/">← All tools</a></header>
<main><div class="eyebrow">Everyday calculator</div><h1>Unit Converter</h1><p class="sub">Convert length, weight, temperature, area, volume and speed instantly.</p>
<section class="panel">
<div class="field"><label for="kind">Conversion type</label><select id="kind">
<option value="length">Length</option><option value="weight">Weight / Mass</option><option value="temperature">Temperature</option><option value="area">Area</option><option value="volume">Volume</option><option value="speed">Speed</option>
</select></div>
<div class="field"><label for="amount">Value</label><input id="amount" type="number" value="1" step="any" inputmode="decimal"></div>
<div class="row"><div class="field"><label for="from">From</label><select id="from"></select></div><div class="field"><label for="to">To</label><select id="to"></select></div></div>
<div class="result" aria-live="polite"><small>Converted result</small><strong id="result">—</strong></div>
<div class="actions"><button class="btn" id="copy" type="button">Copy result</button><button class="btn secondary" id="swap" type="button">Swap units ⇄</button></div>
<p class="note">Conversions use standard unit factors. Temperature conversions use the exact Celsius, Fahrenheit and Kelvin formulas. Results are rounded for display; copy uses the displayed value.</p>
</section></main></div>
<script>
(() => {
 const units={
  length:{'Millimeter (mm)':.001,'Centimeter (cm)':.01,'Meter (m)':1,'Kilometer (km)':1000,'Inch (in)':.0254,'Foot (ft)':.3048,'Yard (yd)':.9144,'Mile (mi)':1609.344},
  weight:{'Milligram (mg)':.000001,'Gram (g)':.001,'Kilogram (kg)':1,'Metric tonne (t)':1000,'Ounce (oz)':.028349523125,'Pound (lb)':.45359237},
  area:{'Square centimeter (cm²)':.0001,'Square meter (m²)':1,'Square kilometer (km²)':1000000,'Hectare (ha)':10000,'Acre':4046.8564224,'Square foot (ft²)':.09290304},
  volume:{'Milliliter (mL)':.001,'Liter (L)':1,'Cubic meter (m³)':1000,'US gallon (gal)':3.785411784,'US cup':.2365882365,'Fluid ounce (fl oz)':.0295735295625},
  speed:{'Meters/second (m/s)':1,'Kilometers/hour (km/h)':1/3.6,'Miles/hour (mph)':.44704,'Knot (kn)':.5144444444}
 };
 const $=id=>document.getElementById(id),kind=$('kind'),from=$('from'),to=$('to'),amount=$('amount'),result=$('result');
 function options(){let names=kind.value==='temperature'?['Celsius (°C)','Fahrenheit (°F)','Kelvin (K)']:Object.keys(units[kind.value]);from.innerHTML='';to.innerHTML='';names.forEach((n,i)=>{from.add(new Option(n,n));to.add(new Option(n,n));});if(names.length>1)to.selectedIndex=1;convert();}
 function tempToC(v,u){if(u.startsWith('Fahrenheit'))return (v-32)*5/9;if(u.startsWith('Kelvin'))return v-273.15;return v;}
 function cToTemp(c,u){if(u.startsWith('Fahrenheit'))return c*9/5+32;if(u.startsWith('Kelvin'))return c+273.15;return c;}
 function convert(){const v=Number(amount.value);if(amount.value.trim()===''||!Number.isFinite(v)){result.textContent='Enter a valid number';return;}
 let out;if(kind.value==='temperature'){out=cToTemp(tempToC(v,from.value),to.value);if(to.value.startsWith('Kelvin')&&out<0){result.textContent='Below absolute zero';return;}}
 else out=v*units[kind.value][from.value]/units[kind.value][to.value];
 const rounded=Number(out.toPrecision(12));result.textContent=rounded.toLocaleString(undefined,{maximumFractionDigits:10});}
 kind.addEventListener('change',options);[from,to,amount].forEach(el=>el.addEventListener('input',convert));$('swap').addEventListener('click',()=>{const v=from.value;from.value=to.value;to.value=v;convert();});
 $('copy').addEventListener('click',async()=>{const text=result.textContent;if(!text||text==='—')return;try{await navigator.clipboard.writeText(text+' '+to.value);$('copy').textContent='Copied!';setTimeout(()=>$('copy').textContent='Copy result',1300);}catch(e){$('copy').textContent='Copy unavailable';}});
 options();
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

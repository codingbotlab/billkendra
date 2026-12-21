(function(){
'use strict';
var host=document.getElementById('landingPlans');
if(!host)return;
var period='monthly',discounts={monthly:0,half_yearly:10,yearly:20},plans=[];
var fallback=[{code:'free',monthly_price_paise:0},{code:'pro',monthly_price_paise:49900},{code:'business',monthly_price_paise:99900}];
function money(paise){return '₹'+Math.round((Number(paise)||0)/100).toLocaleString('en-IN');}
function months(){return period==='yearly'?12:period==='half_yearly'?6:1;}
function label(){return period==='yearly'?'/ year':period==='half_yearly'?'/ 6 months':'/ month';}
function price(p){return Math.round((Number(p.monthly_price_paise)||0)*months()*(1-(Number(discounts[period])||0)/100));}
function setPrice(node,p){
 var monthly=Number(p.monthly_price_paise)||0;if(monthly===0){node.textContent='₹0 / forever';return;}
 var original=monthly*months(),discounted=price(p),saved=Math.max(0,original-discounted),pct=Number(discounts[period])||0;
 node.replaceChildren();
 var current=document.createElement('span');current.className='plan-current-price';current.textContent=money(discounted)+' '+label();node.appendChild(current);
 if(period!=='monthly'&&saved>0){
  var regular=document.createElement('span');regular.className='plan-original-price';regular.textContent=money(original)+' '+label();node.appendChild(regular);
  var detail=document.createElement('span');detail.className='plan-saving';detail.textContent='You save '+money(saved)+' ('+pct+'%)';node.appendChild(detail);
 }
}
function updateStatic(){
 var cards=host.querySelectorAll('.plan');
 cards.forEach(function(card){
  var code=(card.id||'').replace('landing-plan-','');
  var p=fallback.find(function(x){return x.code===code;});if(!p)return;
  var priceNode=card.querySelector('.price');if(!priceNode)return;
  setPrice(priceNode,p);
  var link=card.querySelector('a.btn');
  if(link&&p.monthly_price_paise>0){link.href='/checkout.php?plan='+encodeURIComponent(code)+'&period='+encodeURIComponent(period);link.textContent=period==='monthly'?'Choose '+(code==='pro'?'Pro':'Business'):'Continue with '+(code==='pro'?'Pro':'Business');}
 });
}
function render(){
 if(!plans.length){updateStatic();return;}
 var frag=document.createDocumentFragment();
 plans.forEach(function(p){
  var code=String(p.code||'').toLowerCase(),card=host.querySelector('#landing-plan-'+code);
  if(!card)return;
  var node=card.cloneNode(true),priceNode=node.querySelector('.price');
  if(priceNode){
   setPrice(priceNode,p);
  }
  var link=node.querySelector('a.btn');
  if(link&&code!=='free'){link.href='/checkout.php?plan='+encodeURIComponent(code)+'&period='+encodeURIComponent(period);link.textContent=period==='monthly'?'Choose '+(p.name||'Plan'):'Continue with '+(p.name||'Plan');}
  frag.appendChild(node);
 });
 if(frag.childNodes.length)host.replaceChildren(frag);
}
document.addEventListener('click',function(e){
 var button=e.target.closest('.period-switch [data-period]');if(!button)return;
 period=button.dataset.period;
 document.querySelectorAll('.period-switch [data-period]').forEach(function(b){var active=b===button;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
 render();
});
fetch('/plan-catalog-public.php? v=20261221'.replace(' ','') ,{credentials:'same-origin',headers:{'Accept':'application/json'}})
.then(function(r){if(!r.ok)throw new Error('catalogue');return r.json();})
.then(function(data){
 if(!data||data.ok!==true||!Array.isArray(data.plans))return;
 plans=data.plans;
 if(data.discounts){discounts.half_yearly=Number(data.discounts.half_yearly)||0;discounts.yearly=Number(data.discounts.yearly)||0;}
 render();
}).catch(function(){render();});
})();
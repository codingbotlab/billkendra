(function(){
'use strict';
var host=document.getElementById('landingPlans');
if(!host||!window.fetch)return;
var period='monthly',discounts={monthly:0,half_yearly:0,yearly:0},plans=[];
function el(tag,cls,txt){var n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;}
function limitLabel(v){return Number(v)>0?Number(v).toLocaleString('en-IN'):'Unlimited';}
function money(paise){return '₹'+Math.round((Number(paise)||0)/100).toLocaleString('en-IN');}
function months(){return period==='yearly'?12:period==='half_yearly'?6:1;}
function periodLabel(){return period==='yearly'?'/ year':period==='half_yearly'?'/ 6 months':'/ month';}
function total(p){var base=(Number(p.monthly_price_paise)||0)*months();return Math.max(0,Math.round(base*(1-(Number(discounts[period])||0)/100)));}
function render(){
 var fragment=document.createDocumentFragment();
 plans.forEach(function(p){
  var code=String(p.code||'').toLowerCase(),free=code==='free',article=el('article','plan'+(code==='pro'?' featured':''));
  article.id='landing-plan-'+code;
  if(code==='pro')article.appendChild(el('span','popular','MOST POPULAR'));
  article.appendChild(el('small','',code==='free'?'GETTING STARTED':code==='pro'?'FOR GROWING SHOPS':'FOR EXPANDING TEAMS'));
  article.appendChild(el('h3','',p.name||'Plan'));
  article.appendChild(el('p','plan-description',p.description||'Business tools for your team.'));
  var price=el('div','price');
  price.appendChild(document.createTextNode(free?'₹0':money(total(p))+' '));
  price.appendChild(el('span','',free?'/ forever':periodLabel()));
  if(!free&&period!=='monthly'&&Number(discounts[period])>0){
   var saving=el('span','plan-saving','Save '+Number(discounts[period])+'% · '+money(total(p))+' total');
   price.appendChild(saving);
  }
  article.appendChild(price);
  var limits=el('div','plan-limits');
  [['Products',limitLabel(p.max_products)],['Staff logins',limitLabel(p.max_staff)],['Branches',limitLabel(p.max_branches)],['Devices (mobile / tablet / PC)',limitLabel(p.max_devices)],['Invoices / month',limitLabel(p.monthly_invoices)]].forEach(function(x){
   var item=el('div','plan-limit');item.appendChild(el('span','',x[0]));item.appendChild(el('strong','',x[1]));limits.appendChild(item);
  });
  article.appendChild(limits);article.appendChild(el('div','plan-includes','Included features'));
  var list=el('ul','plan-features');
  (Array.isArray(p.features)?p.features:[]).forEach(function(feature){list.appendChild(el('li','',String(feature)));});
  if(!list.children.length)list.appendChild(el('li','','Features depend on plan configuration.'));
  article.appendChild(list);
  var link=el('a','btn'+(code==='pro'?'':' light'),free?'Start Free':period==='monthly'?'Choose '+(p.name||'Plan'):'Continue with '+(p.name||'Plan'));
  link.href=free?'/register.php':'/checkout.php?plan='+encodeURIComponent(code)+'&period='+encodeURIComponent(period);
  article.appendChild(link);fragment.appendChild(article);
 });
 host.replaceChildren(fragment);
}
document.querySelectorAll('.period-switch [data-period]').forEach(function(button){
 button.addEventListener('click',function(){
  period=button.dataset.period;
  document.querySelectorAll('.period-switch [data-period]').forEach(function(b){var active=b===button;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
  render();
 });
});
fetch('/plan-catalog-public.php',{credentials:'same-origin',headers:{'Accept':'application/json'}})
 .then(function(response){if(!response.ok)throw new Error('Plan catalogue unavailable');return response.json();})
 .then(function(data){
  if(!data||data.ok!==true||!Array.isArray(data.plans)||!data.plans.length)return;
  plans=data.plans;
  if(data.discounts){discounts.half_yearly=Number(data.discounts.half_yearly)||0;discounts.yearly=Number(data.discounts.yearly)||0;}
  render();
  var note=document.getElementById('landingPlanNote');
  if(note)note.textContent='Choose a billing period to see the exact plan price. 6-month and yearly savings follow current BillKendra offers.';
 }).catch(function(){/* Keep the built-in plan summary visible if the service is temporarily unavailable. */});
})();
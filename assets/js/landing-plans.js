(function(){
'use strict';
var host=document.getElementById('landingPlans');
if(!host||!window.fetch)return;
function el(tag,cls,txt){var n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;}
function limitLabel(v,unit){return Number(v)>0?Number(v).toLocaleString('en-IN')+' '+unit:'Unlimited';}
function priceLabel(paise){var value=Number(paise)||0;return '₹'+Math.round(value/100).toLocaleString('en-IN');}
function makePlan(p){
 var code=String(p.code||'').toLowerCase();
 var article=el('article','plan'+(code==='pro'?' featured':''));
 article.id='landing-plan-'+code;
 if(code==='pro')article.appendChild(el('span','popular','MOST POPULAR'));
 article.appendChild(el('small','',code==='free'?'GETTING STARTED':code==='pro'?'FOR GROWING SHOPS':'FOR EXPANDING TEAMS'));
 article.appendChild(el('h3','',p.name||'Plan'));
 article.appendChild(el('p','plan-description',p.description||'Business tools for your team.'));
 var price=el('div','price');
 price.appendChild(document.createTextNode(priceLabel(p.monthly_price_paise)+' '));
 price.appendChild(el('span','',Number(p.monthly_price_paise)===0?'/ forever':'/ month'));
 article.appendChild(price);
 var limits=el('div','plan-limits');
 [['Products',limitLabel(p.max_products,'')],['Staff logins',limitLabel(p.max_staff,'')],['Branches',limitLabel(p.max_branches,'')],['Devices (mobile / tablet / PC)',Number(p.max_devices)>0?Number(p.max_devices).toLocaleString('en-IN'):'Unlimited'],['Invoices / month',Number(p.monthly_invoices)>0?Number(p.monthly_invoices).toLocaleString('en-IN'):'Unlimited']].forEach(function(x){
  var item=el('div','plan-limit');
  item.appendChild(el('span','',x[0]));
  item.appendChild(el('strong','',x[1]));
  limits.appendChild(item);
 });
 article.appendChild(limits);
 var heading=el('div','plan-includes','Included features');
 article.appendChild(heading);
 var list=el('ul','plan-features');
 (Array.isArray(p.features)?p.features:[]).forEach(function(feature){list.appendChild(el('li','',String(feature)));});
 if(!list.children.length)list.appendChild(el('li','','Features depend on plan configuration.'));
 article.appendChild(list);
 var link=el('a','btn'+(code==='pro'?'':' light'),code==='free'?'Start Free':'View billing options');
 link.href=code==='free'?'/register.php':'/pricing.php';
 article.appendChild(link);
 return article;
}
fetch('/plan-catalog-public.php',{credentials:'same-origin',headers:{'Accept':'application/json'}})
 .then(function(response){if(!response.ok)throw new Error('Plan catalogue unavailable');return response.json();})
 .then(function(data){
  if(!data||data.ok!==true||!Array.isArray(data.plans)||!data.plans.length)return;
  var fragment=document.createDocumentFragment();
  data.plans.forEach(function(plan){fragment.appendChild(makePlan(plan));});
  host.replaceChildren(fragment);
  var note=document.getElementById('landingPlanNote');
  if(note)note.textContent='Plan features and limits are shown from the current BillKendra plan catalogue. Compare monthly, 6-month and yearly options on the pricing page.';
 }).catch(function(){/* Keep the built-in plan summary visible if the service is temporarily unavailable. */});
})();
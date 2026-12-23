(function(){
'use strict';
var host=document.getElementById('landingPlans');
if(!host)return;
var period='monthly',discounts={monthly:0,half_yearly:0,yearly:0},plans=[];
function money(paise){return '₹'+Math.round((Number(paise)||0)/100).toLocaleString('en-IN');}
function months(){return period==='yearly'?12:period==='half_yearly'?6:1;}
function label(){return period==='yearly'?'/ year':period==='half_yearly'?'/ 6 months':'/ month';}
function price(p){return Math.round((Number(p.monthly_price_paise)||0)*months()*(1-(Number(discounts[period])||0)/100));}
function limitLabel(value){value=Number(value)||0;return value===0?'Unlimited':value.toLocaleString('en-IN');}
function addLimit(container,labelText,value){
 var item=document.createElement('div');item.className='plan-limit';
 var labelNode=document.createElement('span');labelNode.textContent=labelText;
 var valueNode=document.createElement('strong');valueNode.textContent=value;
 item.append(labelNode,valueNode);container.appendChild(item);
}
function setPrice(node,p){
 var monthly=Number(p.monthly_price_paise)||0;node.replaceChildren();
 var current=document.createElement('span');current.className='plan-current-price';
 current.textContent=monthly===0?'₹0 / forever':money(price(p))+' '+label();node.appendChild(current);
 if(monthly>0&&period!=='monthly'){
  var original=monthly*months(),discounted=price(p),saved=Math.max(0,original-discounted),pct=Number(discounts[period])||0;
  if(saved>0){
   var regular=document.createElement('span');regular.className='plan-original-price';regular.textContent=money(original)+' '+label();node.appendChild(regular);
   var saving=document.createElement('span');saving.className='plan-saving';saving.textContent='You save '+money(saved)+' ('+pct+'%)';node.appendChild(saving);
  }
 }
}
function render(){
 if(!plans.length)return;
 var frag=document.createDocumentFragment();
 plans.forEach(function(p){
  var code=String(p.code||'').toLowerCase();
  var template=host.querySelector('#landing-plan-'+code)||host.querySelector('.plan');
  if(!template)return;
  var node=template.cloneNode(true);node.id='landing-plan-'+code;
  node.classList.toggle('featured',code==='pro');
  var badge=node.querySelector('.popular');
  if(code==='pro'){
   if(!badge){badge=document.createElement('span');badge.className='popular';node.insertBefore(badge,node.firstChild);}
   badge.textContent='MOST POPULAR';
  }else if(badge){badge.remove();}
  var eyebrow=node.querySelector('small:not(.popular)');
  if(eyebrow)eyebrow.textContent=code==='free'?'GETTING STARTED':(code==='pro'?'FOR GROWING SHOPS':'BUSINESS PLAN');
  var title=node.querySelector('h3,h2');if(title)title.textContent=p.name||code;
  var description=node.querySelector('.plan-description');if(description)description.textContent=p.description||'';
  var priceNode=node.querySelector('.price');if(priceNode)setPrice(priceNode,p);
  var limits=node.querySelector('.plan-limits');
  if(!limits){limits=document.createElement('div');limits.className='plan-limits';}
  limits.replaceChildren();
  addLimit(limits,'Products',limitLabel(p.max_products));
  addLimit(limits,'Staff logins',limitLabel(p.max_staff));
  addLimit(limits,'Branches',limitLabel(p.max_branches));
  addLimit(limits,'Active devices',limitLabel(p.max_devices));
  addLimit(limits,'Invoices / month',limitLabel(p.monthly_invoices));
  if(priceNode)priceNode.insertAdjacentElement('afterend',limits);
  else node.appendChild(limits);
  var includes=node.querySelector('.plan-includes');
  if(includes)includes.textContent='Included features';
  var featureList=node.querySelector('.plan-features');
  if(!featureList){featureList=document.createElement('ul');featureList.className='plan-features';}
  featureList.replaceChildren();
  (Array.isArray(p.features)?p.features:[]).forEach(function(feature){
   var li=document.createElement('li');li.textContent=String(feature);featureList.appendChild(li);
  });
  if(featureList.children.length===0){var empty=document.createElement('li');empty.textContent='No additional features listed';featureList.appendChild(empty);}
  if(limits.parentNode===node)limits.insertAdjacentElement('afterend',includes||featureList);
  if(includes&&featureList.parentNode!==node)includes.insertAdjacentElement('afterend',featureList);
  else if(!featureList.parentNode)node.appendChild(featureList);
  var link=node.querySelector('a.btn');
  if(link){
   if(code==='free'){link.href='/register.php';link.textContent='Start Free';}
   else{link.href='/checkout.php?plan='+encodeURIComponent(code)+'&period='+encodeURIComponent(period);link.textContent='Choose '+(p.name||'Plan');}
  }
  frag.appendChild(node);
 });
 if(frag.childNodes.length)host.replaceChildren(frag);
 var faq=document.getElementById('planDeviceFaqText');
 if(faq){faq.textContent=plans.map(function(p){return (p.name||p.code)+': '+limitLabel(p.max_devices)+' active device'+(Number(p.max_devices)===1?'':'s');}).join(' · ')+'. You can review your current limit on the plan card.';}
}
document.addEventListener('click',function(e){
 var button=e.target.closest('.period-switch [data-period]');if(!button)return;
 period=button.dataset.period;
 document.querySelectorAll('.period-switch [data-period]').forEach(function(b){var active=b===button;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
 render();
});
fetch('/plan-catalog-public.php?v=plan-sync-20261221',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}})
.then(function(r){if(!r.ok)throw new Error('catalogue');return r.json();})
.then(function(data){
 if(!data||data.ok!==true||!Array.isArray(data.plans))return;
 plans=data.plans;
 if(data.discounts){discounts.half_yearly=Number(data.discounts.half_yearly)||0;discounts.yearly=Number(data.discounts.yearly)||0;}
 render();
}).catch(function(){
 var note=document.getElementById('landingPlanNote');if(note)note.textContent='Current plan settings could not be loaded. Please refresh this page to try again.';
});
})();
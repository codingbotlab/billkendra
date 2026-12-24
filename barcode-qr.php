<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_GET['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$valid=false;foreach($businesses as $b)if((int)$b['id']===$businessId)$valid=true;if(!$valid)$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_GET['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$valid=false;foreach($branches as $b)if((int)$b['id']===$branchId)$valid=true;if(!$valid)$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
$products=[];if($branchId){$sql="SELECT i.product_name,i.sku,i.barcode,i.color,i.size,MAX(i.mrp) AS mrp FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND TRIM(COALESCE(i.barcode,''))<>'' GROUP BY i.product_name,i.sku,i.barcode,i.color,i.size ORDER BY i.product_name,i.color,i.size";$q=$db->prepare($sql);$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$products[]=$x;$q->close();}
$businessName='';foreach($businesses as $b)if((int)$b['id']===$businessId)$businessName=$b['business_name'];$branchName='';foreach($branches as $b)if((int)$b['id']===$branchId)$branchName=$b['branch_name'];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Barcode &amp; QR Print | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto}.wrap{padding:18px}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:14px;margin:12px 0}.filters{display:flex;gap:10px;align-items:end;flex-wrap:wrap}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:5px}.field select,.field input{height:36px;border:1px solid #dce4dd;border-radius:5px;padding:6px 9px;min-width:180px}.btn{border:0;border-radius:5px;padding:9px 13px;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;gap:6px;align-items:center}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#405047}.list{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:10px}.item{border:1px solid #e1e8e2;border-radius:7px;padding:12px;display:flex;gap:10px;align-items:flex-start}.item input{margin-top:4px}.name{font-weight:750}.muted{color:#77847b;font-size:11px;margin-top:4px;overflow-wrap:anywhere}.empty{padding:28px;text-align:center;color:#77847b}.print-area{display:none}.print-area.is-visible{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start}.qr-label{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;width:170px;min-height:175px;padding:10px;border:1px solid #ddd;margin:5px;text-align:center;break-inside:avoid}.qr-label canvas,.qr-label img{width:112px!important;height:112px!important}.qr-text{font-size:11px;font-weight:700;margin-top:5px;overflow-wrap:anywhere}.qr-code{font-size:10px;margin-top:3px}.qr-price{font-size:12px;font-weight:800;margin-top:4px}.barcode-svg{width:145px!important;height:48px!important;max-width:100%;margin-top:5px}.barcode-caption{font-size:9px;letter-spacing:.4px;margin-top:1px}@media(max-width:760px){.wrap{padding:10px}.filters>*{width:100%}.field select,.field input{width:100%}}@media print{@page{margin:8mm}body{background:#fff!important}body *{visibility:hidden!important}#printArea,#printArea *{visibility:visible!important}#printArea{display:flex!important;position:absolute!important;left:0!important;top:0!important;width:100%!important;flex-wrap:wrap!important;gap:5px!important}.qr-label{display:inline-flex!important;border:1px dashed #bbb!important;margin:3px!important;break-inside:avoid!important;page-break-inside:avoid!important}}
</style></head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><?=bk_e($businessName)?> · <?=bk_e($branchName)?></span></header><?php require __DIR__.'/includes/main-nav.php';?>
<main class="wrap"><div class="head"><div><h1>Barcode &amp; QR Print</h1><div class="muted">QR में Product का वही असली Barcode Number encode होगा। नया नंबर नहीं बनेगा।</div></div><a class="btn secondary" href="/products.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-arrow-left"></i> Product Master</a></div>
<section class="panel no-print"><form class="filters" method="get"><div class="field"><label>Business</label><select name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch</label><select name="branch_id" onchange="this.form.submit()"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Search</label><input id="search" type="search" placeholder="Product, SKU, barcode, color, size"></div><button type="button" class="btn secondary" id="all">Select All</button><button type="button" class="btn secondary" id="none">Clear</button><button type="button" class="btn primary" id="generate">Generate QR &amp; Print</button></form></section>
<section class="panel no-print"><div class="list" id="productList"><?php if(!$products):?><div class="empty">इस Branch में Barcode वाले Products नहीं मिले।</div><?php else:foreach($products as $x):?><label class="item" data-search="<?=bk_e(strtolower(implode(' ',[$x['product_name'],$x['sku'],$x['barcode'],$x['color'],$x['size']])))?>"><input type="checkbox" class="pick" value="<?=bk_e($x['barcode'])?>" data-name="<?=bk_e($x['product_name'])?>" data-variant="<?=bk_e(trim($x['color'].' '.$x['size']))?>" data-mrp="<?=bk_e(number_format((float)$x['mrp'],2,'.',''))?>"><span><span class="name"><?=bk_e($x['product_name'])?></span><span class="muted">Barcode: <?=bk_e($x['barcode'])?> · SKU: <?=bk_e($x['sku'])?></span><span class="muted"><?=bk_e(trim($x['color'].' '.$x['size']))?></span></span></label><?php endforeach;endif;?></div></section><section class="panel no-print" id="previewControls" style="display:none"><div class="head"><div><strong>QR Print Preview</strong><div class="muted" id="previewCount">0 labels ready</div></div><button type="button" class="btn primary" id="printNow"><i class="bi bi-printer"></i> Print Labels</button></div></section><section class="panel print-area" id="printArea"></section></main>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script><script>
(function(){
 const list=document.getElementById('productList'),search=document.getElementById('search'),area=document.getElementById('printArea');
 const previewControls=document.getElementById('previewControls'),previewCount=document.getElementById('previewCount');
 if(!list)return;
 const checks=()=>Array.from(list.querySelectorAll('.pick'));
 document.getElementById('all').addEventListener('click',()=>checks().forEach(c=>{if(!c.closest('.item').hidden)c.checked=true}));
 document.getElementById('none').addEventListener('click',()=>checks().forEach(c=>c.checked=false));
 search.addEventListener('input',()=>{const t=search.value.toLowerCase().trim();list.querySelectorAll('.item').forEach(x=>x.hidden=!x.dataset.search.includes(t))});
 document.getElementById('generate').addEventListener('click',async()=>{
   const selected=checks().filter(c=>c.checked);
   if(!selected.length){alert('पहले कम से कम एक Product चुनें।');return}
   if(typeof QRCode==='undefined'||typeof JsBarcode==='undefined'){alert('QR/Barcode library load नहीं हुई। Internet connection जाँचें।');return}
   area.innerHTML='';
   selected.forEach(c=>{
     const label=document.createElement('div');label.className='qr-label';
     const qr=document.createElement('div');label.appendChild(qr);
     const barcode=document.createElementNS('http://www.w3.org/2000/svg','svg');barcode.classList.add('barcode-svg');label.appendChild(barcode);
     JsBarcode(barcode,c.value,{format:'CODE128',width:1.5,height:38,displayValue:false,margin:0});
     const name=document.createElement('div');name.className='qr-text';name.textContent=c.dataset.name;label.appendChild(name);
     const code=document.createElement('div');code.className='barcode-caption';code.textContent=c.value;label.appendChild(code);
     const price=document.createElement('div');price.className='qr-price';price.textContent='₹'+Number(c.dataset.mrp||0).toFixed(2);label.appendChild(price);
     area.appendChild(label);
     new QRCode(qr,{text:c.value,width:112,height:112,correctLevel:QRCode.CorrectLevel.M});
   });
   await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
   area.classList.add('is-visible');
   previewControls.style.display='block';
   previewCount.textContent=selected.length+' labels ready — नीचे preview देखकर Print Labels दबाएँ।';
   previewControls.scrollIntoView({behavior:'smooth',block:'start'});
 });
 document.getElementById('printNow').addEventListener('click',()=>{
   if(!area.classList.contains('is-visible')||!area.children.length){alert('पहले QR Preview तैयार करें।');return}
   window.print();
 });
})();
</script><script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script></body></html>
<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
$businesses=[];$q=$db->prepare('SELECT id,business_name,business_type FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_POST['business_id']??$_GET['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$validBusiness=false;foreach($businesses as $x)if((int)$x['id']===$businessId)$validBusiness=true;if(!$validBusiness)$businessId=(int)$businesses[0]['id'];
$businessType='';foreach($businesses as $bx)if((int)$bx['id']===$businessId)$businessType=(string)($bx['business_type']??'');
$extraFields=[];$bt=strtolower($businessType);
// Product profile schema is created on purchase submission, not on every page view.

if(str_contains($bt,'food')||str_contains($bt,'restaurant')||str_contains($bt,'grocery')||str_contains($bt,'medical')||str_contains($bt,'pharmacy'))$extraFields=[['batch_no','Batch No.'],['mfg_date','Mfg. Date'],['expiry_date','Expiry Date']];
elseif(str_contains($bt,'electrical')||str_contains($bt,'electronics')||str_contains($bt,'mobile')||str_contains($bt,'computer'))$extraFields=[['model_no','Model No.'],['serial_no','Serial No.'],['warranty_months','Warranty (Months)']];
elseif(str_contains($bt,'hardware')||str_contains($bt,'manufacturing'))$extraFields=[['model_no','Model / Part No.'],['batch_no','Batch No.'],['warranty_months','Warranty (Months)']];
else $extraFields=[['batch_no','Batch / Lot No.']];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_POST['branch_id']??$_GET['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$validBranch=false;foreach($branches as $x)if((int)$x['id']===$branchId)$validBranch=true;if(!$validBranch)$branchId=(int)($branches[0]['id']??0);
$suppliers=[];if($branchId){$q=$db->prepare('SELECT id,supplier_name FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY supplier_name');$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$suppliers[]=$x;$q->close();}
$error='';$notice='';$show=isset($_GET['add'])||$_SERVER['REQUEST_METHOD']==='POST';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 try {
  $db->query("CREATE TABLE IF NOT EXISTS bk_product_profiles (
   id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
   user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
   product_key CHAR(64) NOT NULL,description TEXT DEFAULT NULL,image_url VARCHAR(1000) DEFAULT NULL,tags VARCHAR(500) DEFAULT NULL,
   minimum_stock DECIMAL(14,3) NOT NULL DEFAULT 0,reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,opening_stock DECIMAL(14,3) NOT NULL DEFAULT 0,rack_location VARCHAR(120) DEFAULT NULL,
   fabric VARCHAR(120) DEFAULT NULL,pattern VARCHAR(120) DEFAULT NULL,fit_type VARCHAR(100) DEFAULT NULL,gender VARCHAR(50) DEFAULT NULL,season VARCHAR(80) DEFAULT NULL,design_no VARCHAR(100) DEFAULT NULL,
   wholesale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
   created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
   UNIQUE KEY uq_product_profile_scope(user_id,business_id,branch_id,product_key),
   INDEX idx_product_profile_branch(user_id,business_id,branch_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 } catch (Throwable $schemaError) {
  $error='Product profile setup failed. Please contact BillKendra support.';
 }
 $supplierId=(int)($_POST['supplier_id']??0);$invoiceNo=trim((string)($_POST['supplier_invoice_no']??''));$invoiceDate=(string)($_POST['supplier_invoice_date']??date('Y-m-d'));$ourInvoiceDate=date('Y-m-d');$notes=trim((string)($_POST['notes']??''));
 $supplierValid=false;foreach($suppliers as $s)if((int)$s['id']===$supplierId)$supplierValid=true;
 $taxType=in_array((string)($_POST['tax_type']??'intra'),['intra','inter'],true)?(string)$_POST['tax_type']:'intra';$items=$_POST['items']??[];$clean=[];$subtotal=0.0;$taxTotal=0.0;
 if(!$branchId)$error='Selected Business has no Branch.';
 elseif(!$supplierValid)$error='Select a Supplier for this Business and Branch.';
 elseif($invoiceNo==='')$error='Invoice number is required.';
 elseif(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$invoiceDate))$error='Select a valid invoice date.';
 elseif(!is_array($items))$error='Invalid purchase items.';
 else{
  foreach($items as $it){
   if(!is_array($it))continue;
   $name=trim((string)($it['product_name']??''));if($name==='')continue;
   $qty=max(0,(float)($it['qty']??0));$rate=max(0,(float)($it['purchase_rate']??0));$gst=max(0,min(100,(float)($it['gst_percent']??0)));
   if($qty<=0){$error='Quantity must be greater than zero for '.$name.'.';break;}
   $discountAmount=max(0,(float)($it['discount_amount']??0));$grossBase=$qty*$rate;$discountAmount=min($grossBase,$discountAmount);$mrp=max(0,(float)($it['mrp']??0));$saleRate=max(0,(float)($it['sale_rate']??0));$cgstPercent=max(0,min(100,(float)($it['cgst_percent']??0)));$sgstPercent=$cgstPercent;$igstPercent=max(0,min(100,(float)($it['igst_percent']??0)));$cgstAmount=$saleRate*$cgstPercent/100;$sgstAmount=$saleRate*$sgstPercent/100;$igstAmount=$saleRate*$igstPercent/100;$tax=($cgstAmount+$sgstAmount+$igstAmount)*$qty;$base=($saleRate*$qty)-$tax;$line=$base+$tax;$subtotal+=$base;$taxTotal+=$tax;
   $extra=['tax_type'=>$taxType,'discount_amount'=>$discountAmount,'taxable_amount'=>$base,'cgst_percent'=>$cgstPercent,'cgst_amount'=>$cgstAmount,'sgst_percent'=>$sgstPercent,'sgst_amount'=>$sgstAmount,'igst_percent'=>$igstPercent,'igst_amount'=>$igstAmount];foreach(['batch_no','mfg_date','expiry_date','model_no','serial_no','warranty_months'] as $ek){$ev=trim((string)($it[$ek]??''));if($ev!=='')$extra[$ek]=$ev;}$styleNo=trim((string)($it['style_no']??''));if($styleNo!=='')$extra['style_no']=$styleNo;
   $clean[]=['extra_details'=>json_encode($extra,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'product_name'=>$name,'sku'=>trim((string)($it['sku']??'')),'barcode'=>trim((string)($it['barcode']??'')),'hsn'=>trim((string)($it['hsn']??'')),'category'=>trim((string)($it['category']??'')),'brand'=>trim((string)($it['brand']??'')),'color'=>trim((string)($it['color']??'')),'size'=>trim((string)($it['size']??'')),'unit'=>trim((string)($it['unit']??'Pcs')),'qty'=>$qty,'purchase_rate'=>$rate,'sale_rate'=>$saleRate,'mrp'=>$mrp,'gst_percent'=>$gst,'line_total'=>$line,'discount_amount'=>$discountAmount,'taxable_amount'=>$base,'style_no'=>$styleNo,'tax_type'=>$taxType,'cgst_percent'=>$cgstPercent,'cgst_amount'=>$cgstAmount,'sgst_percent'=>$sgstPercent,'sgst_amount'=>$sgstAmount,'igst_percent'=>$igstPercent,'igst_amount'=>$igstAmount,'description'=>trim((string)($it['description']??'')),'image_url'=>trim((string)($it['image_url']??'')),'tags'=>trim((string)($it['tags']??'')),'minimum_stock'=>max(0,(float)($it['minimum_stock']??0)),'reorder_level'=>max(0,(float)($it['reorder_level']??0)),'opening_stock'=>max(0,(float)($it['opening_stock']??0)),'rack_location'=>trim((string)($it['rack_location']??'')),'fabric'=>trim((string)($it['fabric']??'')),'pattern'=>trim((string)($it['pattern']??'')),'fit_type'=>trim((string)($it['fit_type']??'')),'gender'=>trim((string)($it['gender']??'')),'season'=>trim((string)($it['season']??'')),'design_no'=>trim((string)($it['design_no']??'')),'wholesale_rate'=>max(0,(float)($it['wholesale_rate']??0)),'discount_percent'=>max(0,min(100,(float)($it['discount_percent']??0)))];
  }
  if(!$error&&!$clean)$error='Add at least one product row.';
  if(!$error&&$clean){
   $productLimit=bk_subscription_limit_status($db,$uid,'products');
   if($productLimit['limit']>0){
    $newKeys=[];$findProfile=$db->prepare("SELECT id FROM bk_product_profiles WHERE user_id=? AND business_id=? AND branch_id=? AND product_key=? LIMIT 1");
    if($findProfile){
     foreach($clean as $productRow){
      $identity=$productRow['sku']!==''?'sku:'.strtolower($productRow['sku']):($productRow['barcode']!==''?'barcode:'.strtolower($productRow['barcode']):'name:'.strtolower($productRow['product_name']));
      $productKey=hash('sha256',$identity.'|color:'.strtolower($productRow['color']).'|size:'.strtolower($productRow['size']));
      $findProfile->bind_param('iiis',$uid,$businessId,$branchId,$productKey);$findProfile->execute();$foundProfile=$findProfile->get_result()->fetch_assoc();
      if(!$foundProfile)$newKeys[$productKey]=true;
     }
     $findProfile->close();
     if($productLimit['used']+count($newKeys)>$productLimit['limit']) $error='Your '.$productLimit['plan'].' plan allows '.$productLimit['limit'].' product variants. This purchase would exceed the limit. Upgrade your plan to add more unique products.';
    }else $error='Could not verify the product limit. Please retry.';
   }
  }
 }
 if(!$error){
  $db->begin_transaction();
  try{
   $grand=$subtotal+$taxTotal;
   $q=$db->prepare('INSERT INTO bk_purchases (user_id,business_id,branch_id,supplier_id,invoice_no,invoice_date,subtotal,tax_total,grand_total,notes) VALUES (?,?,?,?,?,?,?,?,?,?)');
   $q->bind_param('iiiissddds',$uid,$businessId,$branchId,$supplierId,$invoiceNo,$invoiceDate,$subtotal,$taxTotal,$grand,$notes);
   // invoice_date is a string; use explicit types for the values below.
   if(!$q->execute())throw new RuntimeException('Purchase header could not be saved: '.$q->error);
   $purchaseId=(int)$q->insert_id;$q->close();
   $ourInvoiceNo='BK-PUR-'.date('Y').'-'.str_pad((string)$purchaseId,6,'0',STR_PAD_LEFT);
   $uq=$db->prepare('UPDATE bk_purchases SET our_invoice_no=?,our_invoice_date=? WHERE id=? AND user_id=?');
   $uq->bind_param('ssii',$ourInvoiceNo,$ourInvoiceDate,$purchaseId,$uid);
   if(!$uq->execute())throw new RuntimeException('BillKendra invoice number could not be saved: '.$uq->error);
   $uq->close();
   $iq=$db->prepare('INSERT INTO bk_purchase_items (purchase_id,product_name,sku,barcode,hsn,category,brand,color,size,unit,qty,purchase_rate,sale_rate,mrp,gst_percent,extra_details,line_total) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   foreach($clean as $it){$iq->bind_param('isssssssssdddddsd',$purchaseId,$it['product_name'],$it['sku'],$it['barcode'],$it['hsn'],$it['category'],$it['brand'],$it['color'],$it['size'],$it['unit'],$it['qty'],$it['purchase_rate'],$it['sale_rate'],$it['mrp'],$it['gst_percent'],$it['extra_details'],$it['line_total']);if(!$iq->execute())throw new RuntimeException('Product row could not be saved: '.$iq->error);}
   $iq->close();
   $pq=$db->prepare('INSERT INTO bk_product_profiles (user_id,business_id,branch_id,product_key,description,image_url,tags,minimum_stock,reorder_level,opening_stock,rack_location,fabric,pattern,fit_type,gender,season,design_no,wholesale_rate,discount_percent,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE description=IF(VALUES(description)<>"",VALUES(description),description),image_url=IF(VALUES(image_url)<>"",VALUES(image_url),image_url),tags=IF(VALUES(tags)<>"",VALUES(tags),tags),minimum_stock=IF(VALUES(minimum_stock)>0,VALUES(minimum_stock),minimum_stock),reorder_level=IF(VALUES(reorder_level)>0,VALUES(reorder_level),reorder_level),opening_stock=IF(VALUES(opening_stock)>0,VALUES(opening_stock),opening_stock),rack_location=IF(VALUES(rack_location)<>"",VALUES(rack_location),rack_location),fabric=IF(VALUES(fabric)<>"",VALUES(fabric),fabric),pattern=IF(VALUES(pattern)<>"",VALUES(pattern),pattern),fit_type=IF(VALUES(fit_type)<>"",VALUES(fit_type),fit_type),gender=IF(VALUES(gender)<>"",VALUES(gender),gender),season=IF(VALUES(season)<>"",VALUES(season),season),design_no=IF(VALUES(design_no)<>"",VALUES(design_no),design_no),wholesale_rate=IF(VALUES(wholesale_rate)>0,VALUES(wholesale_rate),wholesale_rate),discount_percent=IF(VALUES(discount_percent)>0,VALUES(discount_percent),discount_percent),updated_at=NOW()');
   foreach($clean as $it){
    $identity=$it['sku']!==''?'sku:'.strtolower($it['sku']):($it['barcode']!==''?'barcode:'.strtolower($it['barcode']):'name:'.strtolower($it['product_name']));
    $productKey=hash('sha256',$identity.'|color:'.strtolower($it['color']).'|size:'.strtolower($it['size']));
    $pq->bind_param('iiissssdddsssssssdd',$uid,$businessId,$branchId,$productKey,$it['description'],$it['image_url'],$it['tags'],$it['minimum_stock'],$it['reorder_level'],$it['opening_stock'],$it['rack_location'],$it['fabric'],$it['pattern'],$it['fit_type'],$it['gender'],$it['season'],$it['design_no'],$it['wholesale_rate'],$it['discount_percent']);
    if(!$pq->execute())throw new RuntimeException('Product details could not be saved: '.$pq->error);
   }
   $pq->close();$db->commit();$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;bk_redirect('/purchase.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');
  }catch(Throwable $e){$db->rollback();$error=$e->getMessage();}
 }
}
if(isset($_GET['saved']))$notice='Purchase saved successfully.';
$businessName='';foreach($businesses as $x)if((int)$x['id']===$businessId)$businessName=$x['business_name'];$branchName='';foreach($branches as $x)if((int)$x['id']===$branchId)$branchName=$x['branch_name'];
$rows=[];$q=$db->prepare('SELECT p.id,p.invoice_no,p.invoice_date,p.our_invoice_no,p.our_invoice_date,p.grand_total,s.supplier_name FROM bk_purchases p JOIN bk_suppliers s ON s.id=p.supplier_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? ORDER BY p.invoice_date DESC,p.id DESC');$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$rows[]=$x;$q->close();
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>
<style id="bk-purchase-buttons-sky-blue-live">
/* Purchase Invoice buttons — loaded in the normal page head */
body main.wrap .btn,body main.wrap button.btn,body main.wrap a.btn,body main.wrap input.btn{
 background:#cfe7f4!important;background-image:none!important;border:1px solid #8fb9d1!important;color:#173447!important;
 border-radius:5px!important;font-weight:600!important;box-shadow:0 1px 2px #244b5b18!important;
}
body main.wrap .btn:hover,body main.wrap button.btn:hover,body main.wrap a.btn:hover{
 background:#b9dced!important;background-image:none!important;border-color:#76a9c4!important;color:#102d3d!important;
}
body main.wrap .btn:focus-visible,body main.wrap button.btn:focus-visible,body main.wrap a.btn:focus-visible{outline:3px solid #267da8!important;outline-offset:2px!important}
</style>
Purchase | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto;color:#fff;text-decoration:none}.nav{min-height:43px;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;flex-wrap:wrap;padding:0 20px;gap:3px}.nav a{display:flex;align-items:center;min-height:43px;padding:0 13px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{width:100%;padding:22px}/* Purchase content stays in normal document flow: one page scrollbar, no nested fixed scroll area. */
.purchase-full{position:relative;z-index:auto;left:auto;right:auto;top:auto;bottom:auto;min-height:calc(100vh - 145px);height:auto;overflow:visible;padding:12px 16px 18px;background:#f3f6f3}.purchase-full .head{margin-bottom:8px}.purchase-form-panel{min-height:calc(100vh - 165px);width:100%;margin:0;padding:12px}.purchase-form-panel #purchaseForm{width:100%}.purchase-form-panel .tablewrap{width:100%}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}.head h1{font-size:21px;margin:0 0 5px}.muted{font-size:11px;color:#7d8981}.btn{display:inline-block;border:0;border-radius:5px;padding:10px 14px;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}.primary{background:#176b4b;color:white}.secondary{background:#edf2ed;color:#526057}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:16px;margin-bottom:14px}.alert{padding:10px 12px;background:#edf7ed;color:#286443;border-radius:5px;margin-bottom:12px}.err{background:#fff1ef;color:#a33e35}.filters{display:grid;grid-template-columns:repeat(3,minmax(200px,320px));gap:12px}.field label{display:block;font-size:11px;font-weight:700;margin:0 0 6px;color:#526057}.field input,.field select,.field textarea{width:100%;border:1px solid #dce4dd;border-radius:5px;padding:10px;font:12px Arial;background:white}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:1000px}th,td{padding:9px 8px;border-bottom:1px solid #edf1ed;text-align:left;font-size:11px}th{background:#f7faf7;color:#718078;white-space:nowrap}.empty{text-align:center;padding:30px;color:#87938a}.formhead{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px}.grid{display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:7px}.items{width:100%;min-width:0;table-layout:fixed;border-collapse:separate;border-spacing:0}.items thead{display:none}.items tbody{display:block;width:100%}.items tbody tr{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,155px),1fr));gap:9px;padding:12px;margin:0 0 12px;border:1px solid #dfe8e0;border-radius:9px;background:#fff;box-shadow:0 2px 7px #152b1b0a}.items tbody td{display:flex;flex-direction:column;justify-content:flex-start;gap:5px;min-width:0;padding:0;border:0!important;font-size:11px}.items tbody td:before{content:attr(data-label);display:block;color:#68776d;font-size:10px;font-weight:700;line-height:1.25;overflow-wrap:anywhere}.items input,.items select{display:block;width:100%;min-width:0!important;max-width:100%;height:34px!important;padding:6px 8px!important;border:1px solid #d5e0d7;border-radius:5px;font-size:12px!important;background:#fff}.items .name{min-width:0!important}.items td.gstAmount,.items td.amount,.items td.profit{justify-content:center;min-height:54px;padding:7px 9px!important;background:#f5f8f5;border:1px solid #e6eee7!important;border-radius:6px;font-size:12px;font-weight:700;white-space:normal}.items td.gstAmount:before,.items td.amount:before,.items td.profit:before{margin-bottom:3px}.items td:last-child{justify-content:flex-end;align-items:flex-start}.items td:last-child:before{content:"Action"}.items td:last-child .remove{min-width:38px;height:34px;padding:5px 12px}.tablewrap.purchase-items-scroll{width:100%;max-width:100%;overflow:visible!important}.purchase-items-hint{font-size:11px;color:#637268;margin:0 0 9px;padding:8px 10px;background:#f3f8f3;border-radius:6px}@media(max-width:760px){.items tbody tr{grid-template-columns:repeat(auto-fit,minmax(min(100%,135px),1fr));gap:8px;padding:9px}.items tbody td{gap:4px}.items input,.items select{height:36px!important;font-size:12px!important}.tablewrap.purchase-items-scroll{overflow:visible!important}}.panel{padding:11px;margin-bottom:9px}.wrap{padding:14px}.formhead{margin-bottom:8px}.sum{gap:12px;padding:8px 2px;font-size:11px}.field input,.field select,.field textarea{padding:7px;font-size:11px}.grid .field label{margin-bottom:3px;font-size:10px}.sum{display:flex;justify-content:flex-end;gap:24px;padding:14px 4px;font-weight:700}.purchase-sticky-summary{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:7px 10px;margin:0 0 9px;background:#f3f8f3;border:1px solid #dce8dd;border-radius:7px;box-shadow:0 2px 7px #152b1b12}.purchase-sticky-summary .sum{justify-content:flex-start;flex-wrap:wrap;gap:10px 20px;padding:4px 0;margin:0}.purchase-sticky-summary .sum{gap:8px 14px}.purchase-sticky-summary .sum span:first-child{color:#176b4b}.purchase-sticky-summary .sum span{white-space:nowrap}.purchase-sticky-summary button{white-space:nowrap}@media(max-width:760px){.purchase-sticky-summary{top:0;gap:7px;padding:8px;align-items:stretch}.purchase-sticky-summary .sum{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:4px;font-size:10px}.purchase-sticky-summary .sum span{white-space:normal}.purchase-sticky-summary .sum b{display:block;font-size:12px}.purchase-sticky-summary button{width:100%;min-height:42px}}.actions{display:flex;gap:8px;align-items:center}.settings-backdrop{position:fixed;inset:0;background:rgba(15,28,21,.42);z-index:1000;opacity:0;visibility:hidden;transition:.22s}.settings-backdrop.open{opacity:1;visibility:visible}.settings-drawer{position:fixed;z-index:1001;right:0;top:0;height:100vh;width:min(390px,92vw);background:#fff;box-shadow:-8px 0 28px rgba(0,0,0,.16);transform:translateX(105%);transition:transform .25s ease;display:flex;flex-direction:column}.settings-drawer.open{transform:translateX(0)}.settings-head{padding:18px;border-bottom:1px solid #e5ebe6;display:flex;align-items:center;justify-content:space-between}.settings-body{padding:16px;overflow:auto;flex:1}.settings-list{display:grid;grid-template-columns:1fr 1fr;gap:13px 10px}.settings-list label{display:flex;align-items:flex-start;gap:8px;font-size:12px;color:#405047;cursor:pointer}.settings-list input{accent-color:#176b4b;margin:1px 0 0}.settings-foot{padding:14px 16px;border-top:1px solid #e5ebe6;display:flex;gap:8px;justify-content:flex-end}@media(max-width:700px){.purchase-full{top:auto;bottom:auto;height:auto;min-height:calc(100vh - 100px);overflow:visible;padding:8px}.purchase-form-panel{min-height:calc(100vh - 145px)}.wrap{padding:13px}.grid{grid-template-columns:1fr 1fr}.filters{grid-template-columns:1fr}.head{align-items:flex-start;flex-direction:column}.nav{padding:0 6px}.nav a{padding:0 9px}}

.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{display:flex;align-items:center;gap:7px}.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:175px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}.nav .submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;white-space:nowrap;border-radius:4px}.nav .submenu a:hover{background:#eef5ef;color:#176b4b}

/* Shared BillKendra navigation: match dashboard menu on every module page */
.nav{min-height:43px;height:auto;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible;white-space:normal}
.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:43px;flex:0 0 auto;padding:0 15px;color:#536158;text-decoration:none;font-weight:600;border-bottom:2px solid transparent;white-space:nowrap}
.nav>a:hover,.nav>.menu-group>.menu-parent:hover{color:#176b4b;background:#f8fbf8}
.nav .menu-group{position:relative;display:flex;align-items:stretch}
.nav .menu-parent{cursor:pointer}
.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}
.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}
.nav .submenu a{display:flex;align-items:center;gap:9px;min-height:0;padding:10px 12px;color:#536158;font-size:12px;font-weight:600;border:0;border-radius:4px;white-space:nowrap;text-decoration:none}
.nav .submenu a:hover{background:#eef5ef;color:#176b4b}
.nav .submenu a.active{color:#176b4b;background:#f2f7f2;border:0}
 /* Purchase list filters and mobile card filtering */
.purchase-list-filters{display:grid;grid-template-columns:repeat(3,minmax(200px,320px));gap:12px;width:100%}
#purchaseInvoiceTable tbody tr[hidden]{display:none!important}
@media(max-width:760px){.purchase-list-filters{display:grid!important;grid-template-columns:minmax(0,1fr)!important;width:100%!important;gap:10px!important}.purchase-list-filters .field{display:block!important;width:100%!important;min-width:0!important}.purchase-list-filters select{display:block!important;width:100%!important;min-height:43px!important}}
 .invoice-search-wrap{display:flex;align-items:end;gap:10px;flex-wrap:wrap;margin-bottom:14px}.invoice-search-wrap .field input{height:38px} .invoice-search-wrap .btn{min-height:38px}@media(max-width:600px){.invoice-search-wrap{align-items:stretch}.invoice-search-wrap .field{width:100%!important}.invoice-search-wrap .btn{width:100%}}\n
.export-menu [hidden]{display:none!important}
.purchase-export-option{display:flex;align-items:center;gap:9px;width:100%;padding:10px 12px;border:0;border-radius:5px;background:#fff;color:#34463a;text-align:left;font:600 12px Arial;cursor:pointer}
.purchase-export-option:hover{background:#eef5ef;color:#176b4b}
@media(max-width:600px){.invoice-search-wrap .export-menu{width:100%}.invoice-search-wrap .export-menu>button{width:100%;min-height:43px}.invoice-search-wrap #purchaseExportOptions{width:100%}}

.row-export-options[hidden]{display:none!important}
.row-export-options .purchase-export-option{display:flex;align-items:center;gap:8px;width:100%;padding:9px 11px;border:0;border-radius:5px;background:#fff;color:#34463a;text-align:left;font:600 12px Arial;cursor:pointer}
.row-export-options .purchase-export-option:hover{background:#eef5ef;color:#176b4b}
@media(max-width:760px){#purchaseInvoiceTable td:last-child .row-export{width:100%}#purchaseInvoiceTable td:last-child .row-export-toggle{width:100%;min-height:40px}}

/* Purchase list action buttons */
#purchaseInvoiceTable td .btn{display:flex;align-items:center;justify-content:center;gap:6px;background:#198754!important;color:#fff!important;border:1px solid #198754!important;text-decoration:none!important}
#purchaseInvoiceTable td .btn:hover,#purchaseInvoiceTable td .btn:focus{background:#146c43!important;color:#fff!important;border-color:#146c43!important}
@media(max-width:760px){
 #purchaseInvoiceTable td:nth-last-child(2) .btn,
 #purchaseInvoiceTable td:last-child .row-export,
 #purchaseInvoiceTable td:last-child .row-export-toggle{display:flex!important;width:100%!important;min-height:44px!important;align-items:center!important;justify-content:center!important}
 #purchaseInvoiceTable td:last-child .row-export{display:block!important}
 #purchaseInvoiceTable td:last-child .row-export-toggle{width:100%!important}
}


/* Mobile purchase action cards: put the label above its full-width button */
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  display:grid!important;grid-template-columns:minmax(0,1fr)!important;align-items:stretch!important;gap:7px!important;
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)::before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child::before{
  display:block!important;width:100%!important;white-space:normal!important;
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.btn,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.row-export,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child .row-export-toggle{
  width:100%!important;max-width:none!important;min-width:0!important;
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.row-export{display:block!important}
}

/* Full-width purchase actions on every screen size */
#purchaseInvoiceTable td:nth-last-child(2)>.btn,
#purchaseInvoiceTable td:last-child>.row-export,
#purchaseInvoiceTable td:last-child .row-export-toggle{
 width:100%!important;max-width:none!important;min-height:44px!important;
 display:flex!important;align-items:center!important;justify-content:center!important;
 box-sizing:border-box!important
}
#purchaseInvoiceTable td:nth-last-child(2)>.row-export{display:block!important}
#purchaseInvoiceTable td:nth-last-child(2) .row-export-options{width:100%;min-width:0}
#purchaseInvoiceTable td:nth-last-child(2) .purchase-export-option{width:100%}
</style><style>
/* Separate Excel and CSV export buttons */
#purchaseInvoiceTable td .purchase-export-button{width:100%;min-height:44px;white-space:normal}
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  display:flex!important;flex:0 0 50%!important;width:50%!important;max-width:50%!important;
  min-width:0!important;justify-content:center!important;padding:7px 4px!important;border:0!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child:before{display:none!important;content:none!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4)>.btn,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3)>.purchase-export-button,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.purchase-export-button,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.print-purchase-invoice{
  width:100%!important;max-width:100%!important;min-width:0!important;min-height:44px!important;
  padding:6px 3px!important;font-size:10px!important;white-space:normal!important;overflow-wrap:anywhere!important
 }
}
</style><style>
/* Three compact purchase actions on mobile */
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  display:flex!important;flex:0 0 33.333%!important;width:33.333%!important;max-width:33.333%!important;
  min-width:0!important;justify-content:center!important;padding:8px 3px!important;border:0!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child:before{display:none!important;content:none!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3)>.btn,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2) .row-export-toggle,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.print-purchase-invoice{
  display:flex!important;width:100%!important;min-width:0!important;max-width:100%!important;min-height:44px!important;
  align-items:center!important;justify-content:center!important;padding:6px 3px!important;font-size:10px!important;
  white-space:normal!important;overflow-wrap:anywhere!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.row-export{display:block!important;width:100%!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2) .row-export-options{right:0!important;left:auto!important;width:100%!important}
}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=4">
<style>
/* Purchase list: stable mobile invoice cards and two equal action buttons */
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards{display:block!important;width:100%!important;min-width:0!important;border-collapse:separate!important}
 #purchaseInvoiceTable.bk-mobile-cards thead{display:none!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody{display:block!important;width:100%!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card{
  display:flex!important;flex-flow:row wrap!important;align-items:stretch!important;
  width:100%!important;box-sizing:border-box!important;margin:0 0 12px!important;
  padding:10px!important;border:1px solid #dce6dd!important;border-radius:9px!important;
  background:#fff!important;overflow:visible!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td{
  display:flex!important;flex:0 0 100%!important;align-items:center!important;
  justify-content:space-between!important;gap:10px!important;min-width:0!important;
  width:100%!important;box-sizing:border-box!important;padding:8px 2px!important;
  border:0!important;border-bottom:1px solid #edf1ed!important;
  white-space:normal!important;text-align:left!important;font-size:12px!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:before{
  display:block!important;flex:0 0 38%!important;min-width:0!important;
  color:#596b5e!important;font-size:11px!important;font-weight:700!important;
  line-height:1.25!important;white-space:normal!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  display:flex!important;flex:0 0 50%!important;width:50%!important;
  min-width:0!important;max-width:50%!important;justify-content:center!important;
  padding:9px 4px 2px!important;border:0!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child:before{display:none!important;content:none!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.btn,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.row-export,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child .row-export-toggle{
  display:flex!important;align-items:center!important;justify-content:center!important;
  width:100%!important;max-width:100%!important;min-width:0!important;min-height:44px!important;
  height:auto!important;box-sizing:border-box!important;margin:0!important;padding:7px 4px!important;
  border-radius:6px!important;font-size:11px!important;font-weight:700!important;
  line-height:1.2!important;text-align:center!important;white-space:normal!important;
  overflow-wrap:anywhere!important;background:#198754!important;color:#fff!important;
  border:1px solid #198754!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.row-export{display:block!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2) .row-export-options{
  right:0!important;left:auto!important;min-width:100%!important;width:100%!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2) .purchase-export-option{
  display:flex!important;width:100%!important;min-height:40px!important;
  color:#34463a!important;background:#fff!important;border:0!important
 }
}

/* Keep the open download menu above and outside the mobile table clipping area */
@media(max-width:760px){
 main.wrap:not(.purchase-full){overflow:visible!important}
 main.wrap:not(.purchase-full) .panel,
 main.wrap:not(.purchase-full) .tablewrap{overflow:visible!important}
 #purchaseInvoiceTable.bk-mobile-cards{overflow:visible!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card{overflow:visible!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card:has(.row-export-options:not([hidden])){
  position:relative!important;z-index:100!important
 }
 #purchaseInvoiceTable .row-export{position:relative!important;z-index:101!important}
 #purchaseInvoiceTable .row-export-options{
  position:absolute!important;top:calc(100% + 5px)!important;right:0!important;
  left:auto!important;z-index:9999!important;max-height:none!important;
  overflow:visible!important;min-width:145px!important;width:max(100%,145px)!important;
  background:#fff!important;border:1px solid #dce4dd!important;border-radius:7px!important;
  box-shadow:0 8px 22px #172b2520!important
 }
}
</style>
<style>
/* Purchase action buttons: Excel, CSV and Print stay separate */
#purchaseInvoiceTable td .purchase-export-button{display:flex!important;width:100%!important;min-height:44px!important;align-items:center!important;justify-content:center!important;white-space:normal!important}
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  display:flex!important;flex:0 0 50%!important;width:50%!important;max-width:50%!important;min-width:0!important;
  justify-content:center!important;padding:7px 4px!important;border:0!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2):before,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child:before{display:none!important;content:none!important}
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4)>.btn,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3)>.purchase-export-button,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.purchase-export-button,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.print-purchase-invoice{
  display:flex!important;width:100%!important;max-width:100%!important;min-width:0!important;min-height:44px!important;
  align-items:center!important;justify-content:center!important;padding:6px 3px!important;font-size:10px!important;
  white-space:normal!important;overflow-wrap:anywhere!important
 }
}
</style><style>
/* Compact purchase action buttons */
#purchaseInvoiceTable td .btn,
#purchaseInvoiceTable td .purchase-export-button{
 min-height:32px!important;padding:5px 7px!important;gap:4px!important;
 font-size:10px!important;line-height:1.15!important;border-radius:5px!important;
 white-space:normal!important
}
#purchaseInvoiceTable td .btn i,
#purchaseInvoiceTable td .purchase-export-button i{font-size:11px!important}
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  padding:5px 3px!important
 }
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4)>.btn,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3)>.purchase-export-button,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2)>.purchase-export-button,
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child>.print-purchase-invoice{
  min-height:30px!important;padding:4px 3px!important;font-size:9px!important;
  line-height:1.1!important;border-radius:4px!important
 }
}

/* Responsive product cards are defined in the main stylesheet above; remove legacy horizontal-scroll overrides. */
</style><style id="bk-purchase-gst-split-cells">
.purchase-form-panel .items td.tax-cell{display:flex!important;flex-direction:column!important;justify-content:center!important;min-height:64px!important;padding:9px!important;background:#dceef8!important;border:1px solid #a9cddd!important;border-radius:4px!important;color:#172b20!important;font:700 14px "Segoe UI",Tahoma,Arial,sans-serif!important;white-space:normal!important}
.purchase-form-panel .items td.tax-cell:before{margin-bottom:4px!important;color:#263f4d!important;font-size:12px!important;font-weight:700!important}

.purchase-form-panel .items td.tax-input{background:#f5fbff!important;border:1px solid #a9cddd!important;border-radius:4px!important;padding:7px!important}
.purchase-form-panel .items td.tax-input input{width:100%!important;min-width:0!important;min-height:44px!important;padding:7px!important;border:1px solid #8fb6ca!important;border-radius:4px!important;background:#fff!important;color:#111!important;font:14px "Segoe UI",Tahoma,Arial,sans-serif!important}
</style>
<style id="bk-purchase-invoice-overall-look">
/* Purchase Invoice — compact classic billing screen */
html body{background:#dceef7!important;color:#111!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap{max-width:none!important;padding:16px 20px!important;background:#dceef7!important}
html body main.wrap>.head{display:flex;align-items:center;justify-content:space-between;margin:0 0 12px!important;padding:11px 14px!important;background:linear-gradient(#fafdff,#d8ebf6)!important;border:1px solid #9fc5da!important;border-radius:5px!important;box-shadow:inset 0 1px #fff,0 1px 3px #365d7020!important}
html body main.wrap>.head h1{margin:0!important;color:#102b3b!important;font:700 20px Tahoma,"Segoe UI",Arial,sans-serif!important;letter-spacing:.1px}
html body main.wrap .panel{background:#f7fbfe!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:13px!important;box-shadow:0 2px 5px #31576c18!important}
html body main.wrap .field label{color:#17384a!important;font-size:12px!important;font-weight:700!important}
html body main.wrap input:not([type=checkbox]):not([type=radio]):not([type=hidden]),html body main.wrap select,html body main.wrap textarea{background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:3px!important;min-height:36px!important;font:13px Tahoma,"Segoe UI",Arial,sans-serif!important;box-shadow:inset 0 1px 2px #18394b0c!important}
html body main.wrap input:focus,html body main.wrap select:focus,html body main.wrap textarea:focus{outline:2px solid #78b9df!important;outline-offset:1px!important;border-color:#438eb8!important}
html body main.wrap .btn,html body main.wrap button.btn,html body main.wrap a.btn{min-height:34px!important;padding:7px 12px!important;background:linear-gradient(#fafdff,#cfe7f4)!important;border:1px solid #82afc8!important;border-radius:4px!important;color:#102b3b!important;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c!important}
html body main.wrap .btn:hover,html body main.wrap button.btn:hover,html body main.wrap a.btn:hover{background:linear-gradient(#fff,#b9dced)!important;border-color:#5796b8!important;color:#071d2a!important}
html body main.wrap .btn.primary,html body main.wrap button.primary{background:linear-gradient(#dff1fb,#acd6eb)!important;border-color:#6d9fba!important;color:#102b3b!important}
html body main.wrap .btn.secondary{background:linear-gradient(#fff,#e5f0f6)!important}
html body main.wrap .actions{gap:7px!important;flex-wrap:wrap}
html body main.wrap .filters{grid-template-columns:repeat(auto-fit,minmax(190px,1fr))!important;align-items:end!important;gap:10px!important}
html body main.wrap .tablewrap{border:1px solid #a9c8d9!important;border-radius:4px!important;background:#fff!important}
html body main.wrap table:not(.items){width:100%!important;min-width:900px!important;border-collapse:collapse!important;background:#fff!important}
html body main.wrap table:not(.items) thead th{background:linear-gradient(#e7f3fa,#cfe5f1)!important;color:#102b3b!important;border:1px solid #a9c8d9!important;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important;padding:9px 8px!important;white-space:nowrap!important}
html body main.wrap table:not(.items) tbody td{background:#fff!important;color:#111!important;border-bottom:1px solid #d5e4ec!important;padding:8px!important;font:12px Tahoma,"Segoe UI",Arial,sans-serif!important;vertical-align:middle!important}
html body main.wrap table:not(.items) tbody tr:nth-child(even) td{background:#f1f8fc!important}
html body main.wrap table:not(.items) tbody tr:hover td{background:#e2f1f9!important}
html body main.wrap .empty{padding:32px 12px!important;color:#435c69!important;font-size:13px!important}
html body main.wrap .alert{border:1px solid #a9c8d9!important;border-radius:4px!important;background:#e7f4fb!important;color:#17384a!important}
html body main.wrap .alert.err{background:#fff0ef!important;border-color:#dfa7a2!important;color:#842d27!important}
html body main.wrap i.bi,html body main.wrap .bi,html body main.wrap [class^="bi-"],html body main.wrap [class*=" bi-"],html body main.wrap svg{color:#000!important;fill:#000!important;stroke:#000!important;-webkit-text-fill-color:#000!important}
html body main.wrap .items tbody tr{background:#fafdff!important;border:1px solid #a9c8d9!important;border-radius:5px!important;box-shadow:0 1px 3px #24495c12!important}
html body main.wrap .items tbody td:before{color:#17384a!important;font-size:11px!important}
html body main.wrap .items input,html body main.wrap .items select{min-height:36px!important}
@media(max-width:760px){html body main.wrap{padding:9px!important}html body main.wrap>.head{padding:10px!important}html body main.wrap .panel{padding:9px!important}html body main.wrap .grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}html body main.wrap .filters{grid-template-columns:1fr!important}}
@media(max-width:440px){html body main.wrap .grid{grid-template-columns:1fr!important}}
</style>
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><a class="right" href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap <?=$show?'purchase-full':''?>"><div class="head"><div><h1><?=$show?'Add Purchase Invoice':'Purchase Invoice'?></h1></div><div class="actions"></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<?php if($show):?><section class="panel">
<form method="post" id="purchaseForm"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>">
<div class="grid"><div class="field"><label>GST Type *</label><select name="tax_type"><option value="intra" selected>Intra-state · CGST + SGST</option><option value="inter">Inter-state · IGST</option></select></div><div class="field"><label>Supplier *</label><select name="supplier_id" required><option value="">Select Supplier</option><?php foreach($suppliers as $s):?><option value="<?=(int)$s['id']?>" <?=((int)($_POST['supplier_id']??0)===(int)$s['id']?'selected':'')?>><?=bk_e($s['supplier_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Supplier Invoice Date *</label><input type="date" name="supplier_invoice_date" required value="<?=bk_e($_POST['supplier_invoice_date']??date('Y-m-d'))?>"></div><div class="field"><label>Supplier Invoice Number *</label><input name="supplier_invoice_no" required maxlength="100" value="<?=bk_e($_POST['supplier_invoice_no']??'')?>"></div><div class="field"><label>Our Invoice Date</label><input type="date" value="<?=bk_e(date('Y-m-d'))?>" readonly></div><div class="field"><label>Our Invoice Number</label><input value="Auto-generated after saving" readonly></div><div class="field"><label>Notes</label><input name="notes" value="<?=bk_e($_POST['notes']??'')?>"></div></div>
<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:18px 0 8px"><strong>Purchase Products</strong><div class="actions"><button type="button" class="btn secondary" id="bulkToggle">Bulk Add from Excel</button><button type="button" class="btn secondary" id="addRow">+ Add Single Product</button></div></div><div id="bulkBox" style="display:none;background:#f7faf7;border:1px solid #dce4dd;border-radius:6px;padding:12px;margin-bottom:12px"><div style="font-weight:700;margin-bottom:6px">Paste multiple product rows from Excel</div><div class="muted" style="margin-bottom:8px">Paste Excel rows or choose a CSV file. Import columns follow the columns currently saved in Settings, from left to right. Hidden columns are skipped. Keep Product Name visible.</div><textarea id="bulkData" rows="5" style="width:100%;padding:10px;border:1px solid #dce4dd;border-radius:5px;font:12px monospace" placeholder="Paste Excel rows here in saved visible-column order."></textarea><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px"><label class="btn secondary" for="csvFile"><i class="bi bi-file-earmark-excel"></i> Choose Excel / CSV</label><input type="file" id="csvFile" accept=".xlsx,.xls,.csv,.txt,.tsv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv,text/tab-separated-values" style="max-width:280px"><span class="muted">Supports .xlsx, .xls and .csv files</span></div><div style="display:flex;gap:8px;margin-top:8px"><button type="button" class="btn primary" id="importBulk">Add All Rows</button><button type="button" class="btn secondary" id="cancelBulk">Cancel</button></div></div><div class="tablewrap purchase-items-scroll"><table class="items"><thead><tr><th>Product Name *</th><th>SKU</th><th>Barcode</th><th>HSN</th><th>Category</th><th>Brand</th><th>Color</th><th>Size</th><th>Unit</th><th>Qty</th><th>Purchase Rate (before GST)</th><th>Sale Rate</th><th>GST %</th><th>MRP</th><?php foreach($extraFields as $ef):?><th><?=bk_e($ef[1])?></th><?php endforeach;?><th>Description</th><th>Image URL</th><th>Tags</th><th>Minimum Stock</th><th>Reorder Level</th><th>Opening Stock</th><th>Rack / Shelf</th><th>Fabric</th><th>Pattern</th><th>Fit</th><th>Gender</th><th>Season</th><th>Design No.</th><th>Wholesale Rate</th><th>Discount %</th><th>Style No.</th><th>Less: Discount (₹)</th><th>CGST %</th><th>CGST Amount (₹)</th><th>SGST %</th><th>SGST Amount (₹)</th><th>IGST %</th><th>IGST Amount (₹)</th><th>Net Amount (Auto)</th><th>Est. Profit (Auto)</th><th></th></tr></thead><tbody id="itemRows"></tbody></table></div><div class="sum"><span>Subtotal: ₹<b id="subTotal">0.00</b></span><span>GST: ₹<b id="taxTotal">0.00</b></span><span>Total: ₹<b id="grandTotal">0.00</b></span></div><button type="submit" class="btn primary">Save Purchase</button></form></section><?php endif;?>
<?php if(!$show):?><section class="panel"><form method="get" class="filters purchase-list-filters"><div class="field"><label>Business</label><select name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $x):?><option value="<?=(int)$x['id']?>" <?=((int)$x['id']===$businessId?'selected':'')?>><?=bk_e($x['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch</label><select name="branch_id" onchange="this.form.submit()"><?php foreach($branches as $x):?><option value="<?=(int)$x['id']?>" <?=((int)$x['id']===$branchId?'selected':'')?>><?=bk_e($x['branch_name'])?></option><?php endforeach;?></select></div> <div class="field" >
  <label for="purchaseSupplierFilter">Supplier Name</label>
  <select id="purchaseSupplierFilter"><option value="">All Suppliers</option><?php $supplierNames=array_values(array_unique(array_map(fn($r)=>(string)$r['supplier_name'],$rows)));sort($supplierNames,SORT_NATURAL|SORT_FLAG_CASE);foreach($supplierNames as $sn):?><option value="<?=bk_e(mb_strtolower($sn,'UTF-8'))?>"><?=bk_e($sn)?></option><?php endforeach;?></select>
 </div>
</form></section>
<section class="panel">
<div class="invoice-search-wrap">
 <div class="field" style="width:min(100%,360px)">
  <label for="purchaseInvoiceSearch">Search Invoice</label>
  <input type="search" id="purchaseInvoiceSearch" list="purchaseInvoiceOptions" placeholder="Type invoice number..." autocomplete="off">
  <datalist id="purchaseInvoiceOptions"><?php foreach($rows as $r):?><option value="<?=bk_e((string)($r['our_invoice_no']??''))?>"><?php endforeach;?><?php foreach($rows as $r):?><option value="<?=bk_e((string)$r['invoice_no'])?>"><?php endforeach;?></datalist>
 </div>
 <button type="button" class="btn secondary" id="clearPurchaseInvoiceSearch">Clear Search</button>
</div>
<?php if(!$rows):?><div class="empty">No purchase entries found for this Branch.</div><?php else:?><div class="tablewrap"><table id="purchaseInvoiceTable"><thead><tr><th>Our Invoice Date</th><th>Our Invoice No.</th><th>Supplier Invoice Date</th><th>Supplier Invoice No.</th><th>Supplier</th><th>Purchase Amount</th><th>Products</th><th>Export Excel</th><th>Export CSV</th><th>Print Invoice</th></tr></thead><tbody><?php foreach($rows as $r):?><tr data-purchase-id="<?=(int)$r['id']?>" data-invoice-search="<?=bk_e(strtolower(implode(' ',[(string)($r['our_invoice_no']??''),(string)$r['invoice_no'],(string)$r['supplier_name']])))?>"><td><?=bk_e(date('d-m-Y',strtotime($r['our_invoice_date']?:$r['invoice_date'])))?></td><td><strong><?=bk_e($r['our_invoice_no']??'')?></strong></td><td><?=bk_e(date('d-m-Y',strtotime($r['invoice_date'])))?></td><td><?=bk_e($r['invoice_no'])?></td><td><?=bk_e($r['supplier_name'])?></td><td>₹<?=number_format((float)$r['grand_total'],2)?></td><td><a class="btn secondary" href="/products.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;invoice_id=<?=(int)$r['id']?>"><i class="bi bi-eye"></i> View Products</a></td><td><button type="button" class="btn secondary purchase-export-button" data-format="excel"><i class="bi bi-file-earmark-excel"></i> Export Excel</button></td><td><button type="button" class="btn secondary purchase-export-button" data-format="csv"><i class="bi bi-filetype-csv"></i> Export CSV</button></td><td><a class="btn secondary print-purchase-invoice" target="_blank" href="/purchase_invoice.php?purchase_id=<?=(int)$r['id']?>&amp;format=print&amp;autoprint=1"><i class="bi bi-printer"></i> Print Invoice</a></td></tr><?php endforeach;?></tbody></table><div class="empty" id="purchaseInvoiceNoMatch" style="display:none">No matching invoice found.</div></div><?php endif;?>
</section>
<script>
(function(){
 const input=document.getElementById('purchaseInvoiceSearch');
 const supplier=document.getElementById('purchaseSupplierFilter');
 const clear=document.getElementById('clearPurchaseInvoiceSearch');
 const table=document.getElementById('purchaseInvoiceTable');
 if(!input||!table)return;
 const rows=Array.from(table.querySelectorAll('tbody tr[data-invoice-search]'));
 const noMatch=document.getElementById('purchaseInvoiceNoMatch');
 const normalize=value=>String(value||'').toLocaleLowerCase().trim().replace(/\\s+/g,' ');
 function filterInvoices(){
  const term=normalize(input.value);
  const supplierName=normalize(supplier&&supplier.value);
  let visible=0;
  rows.forEach(row=>{
   const cells=row.cells;
   const invoiceText=normalize([cells[1]&&cells[1].textContent,cells[3]&&cells[3].textContent].join(' '));
   const supplierText=normalize(cells[4]&&cells[4].textContent);
   const match=(!term||invoiceText.includes(term))&&(!supplierName||supplierText===supplierName);
   if(match){row.hidden=false;row.style.removeProperty('display');}
   else{row.hidden=true;row.style.setProperty('display','none','important');}
   if(match)visible++;
  });
  if(noMatch)noMatch.style.display=visible?'none':'block';
 }
 ['input','change','keyup','search'].forEach(eventName=>input.addEventListener(eventName,filterInvoices));
 if(supplier)supplier.addEventListener('change',filterInvoices);
 if(clear)clear.addEventListener('click',()=>{input.value='';if(supplier)supplier.value='';filterInvoices();input.focus();});
 filterInvoices();
})();
</script>
<script>
(function(){
 const table=document.getElementById('purchaseInvoiceTable');if(!table)return;
 table.querySelectorAll('tbody tr[data-invoice-search]').forEach(row=>{
  row.querySelectorAll('.purchase-export-button').forEach(button=>{
   button.addEventListener('click',()=>{
    const id=Number(row.dataset.purchaseId||0);
    const format=button.dataset.format;
    if(!id||!['excel','csv'].includes(format)){alert('Invoice record not found.');return;}
    window.location.href='/purchase_invoice.php?purchase_id='+encodeURIComponent(id)+'&format='+encodeURIComponent(format);
   });
  });
 });
})();</script>
<?php endif;?></main>
<?php
$bkPurchaseDefaults=['Product Name *','SKU','Barcode','HSN','Category','Brand','Color','Size','Unit','Qty','Purchase Rate (before GST)','Sale Rate','GST %','MRP',...array_map(fn($f)=>$f[1],$extraFields),'Description','Image URL','Tags','Minimum Stock','Reorder Level','Opening Stock','Rack / Shelf','Fabric','Pattern','Fit','Gender','Season','Design No.','Wholesale Rate','Discount %','Style No.','Less: Discount (₹)','CGST %','CGST Amount (₹)','SGST %','SGST Amount (₹)','IGST %','IGST Amount (₹)','Net Amount (Auto)','Est. Profit (Auto)','Remove'];
$bkPurchaseGlobal=['visible'=>null,'labels'=>null,'order'=>null];
$bkps=$db->query("SELECT setting_value FROM bk_subscription_settings WHERE setting_key='purchase_columns_global' LIMIT 1");
if($bkps&&($bkpr=$bkps->fetch_assoc())){$bkdecoded=json_decode((string)$bkpr['setting_value'],true);if(is_array($bkdecoded))$bkPurchaseGlobal=array_merge($bkPurchaseGlobal,$bkdecoded);}
$bkFixedDefaults=['Product Name *','SKU','Barcode','HSN','Category','Brand','Color','Size','Unit','Qty','Purchase Rate (before GST)','Sale Rate','GST %','MRP','Extra Field 1','Extra Field 2','Extra Field 3','Description','Image URL','Tags','Minimum Stock','Reorder Level','Opening Stock','Rack / Shelf','Fabric','Pattern','Fit','Gender','Season','Design No.','Wholesale Rate','Discount %','GST Amount (Auto)','Net Amount (Auto)','Est. Profit (Auto)','Remove'];
$bkMapIndex=function($i)use($extraFields,$bkPurchaseGlobal){$n=count($extraFields);if($i<0)return null;if((int)($bkPurchaseGlobal['version']??1)>=3){if($i<14)return $i;if($i<17)return ($i-14<$n)?14+$i-14:null;return $i-3+$n;}if((int)($bkPurchaseGlobal['version']??1)>=2){if($i<14)return $i;if($i<17)return ($i-14<$n)?14+$i-14:null;if($i===32)return 29+$n;if($i===33)return 30+$n;if($i>=34)return $i+$n-3;return $i-3+$n;}if($i<14)return $i;if($i<17)return ($i-14<$n)?14+$i-14:null;if($i>=36)return ($i===36?29+$n:30+$n);if($i>=32)return $i+$n-1;return $i-3+$n;};
$bkVisible=[];$bkLabels=$bkPurchaseDefaults;$bkOrder=[];
if(is_array($bkPurchaseGlobal['visible']))foreach($bkPurchaseGlobal['visible'] as $ix){$mapped=$bkMapIndex((int)$ix);if($mapped!==null&&$mapped<count($bkPurchaseDefaults))$bkVisible[]=$mapped;}
if(is_array($bkPurchaseGlobal['labels']))foreach($bkPurchaseGlobal['labels'] as $ix=>$label){$mapped=$bkMapIndex((int)$ix);if($mapped!==null&&$mapped<count($bkPurchaseDefaults)&&is_string($label)&&trim($label)!=='')$bkLabels[$mapped]=mb_substr(trim($label),0,80);}
if(is_array($bkPurchaseGlobal['order']))foreach($bkPurchaseGlobal['order'] as $ix){$mapped=$bkMapIndex((int)$ix);if($mapped!==null&&$mapped<count($bkPurchaseDefaults)&&!in_array($mapped,$bkOrder,true))$bkOrder[]=$mapped;}
if($bkPurchaseGlobal['visible']===null)$bkVisible=array_keys($bkPurchaseDefaults);
if(!$bkOrder)$bkOrder=array_keys($bkPurchaseDefaults);
if($bkPurchaseGlobal['visible']!==null){$bkMissing=array_diff(array_keys($bkPurchaseDefaults),$bkOrder);foreach($bkMissing as $ix)$bkOrder[]=$ix;}
?>
<script>
(function(){
 const defaults=<?=json_encode($bkPurchaseDefaults,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
 const visible=<?=json_encode($bkVisible)?>, labels=<?=json_encode($bkLabels,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>, order=<?=json_encode($bkOrder)?>;
 window.bkPurchaseSavedColumns=visible.slice();window.bkPurchaseColumnLabels=labels.slice();
 function apply(){const table=document.querySelector('.items');if(!table)return;
  const headerRow=table.querySelector('thead tr');
  if(headerRow){const heads=Array.from(headerRow.children);heads.forEach((cell,i)=>{if(cell.dataset.originalCol===undefined)cell.dataset.originalCol=String(i);});const headMap=new Map(heads.map(cell=>[Number(cell.dataset.originalCol),cell]));order.forEach(i=>{const cell=headMap.get(i);if(cell)headerRow.appendChild(cell);});heads.forEach(cell=>{const i=Number(cell.dataset.originalCol);cell.style.display=visible.includes(i)?'':'none';if(labels[i]!==undefined)cell.textContent=labels[i];});}
  table.querySelectorAll('tbody tr').forEach(tr=>{const cells=Array.from(tr.children);cells.forEach((cell,i)=>{if(cell.dataset.originalCol===undefined)cell.dataset.originalCol=String(i);});const map=new Map(cells.map(cell=>[Number(cell.dataset.originalCol),cell]));order.forEach(i=>{const cell=map.get(i);if(cell)tr.appendChild(cell);});cells.forEach(cell=>{const i=Number(cell.dataset.originalCol);cell.style.display=visible.includes(i)?'':'none';});});
 }
 window.bkPurchaseApplyRowSettings=function(tr){Array.from(tr.children).forEach((cell,i)=>cell.dataset.originalCol=String(i));apply();};apply();
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
(function(){
 const body=document.getElementById('itemRows');if(!body)return;let idx=0;
 const extraFields=<?=json_encode(array_map(fn($f)=>$f[0],$extraFields))?>;
 const fields=[['product_name','text',''],['sku','text',''],['barcode','text',''],['hsn','text',''],['category','text',''],['brand','text',''],['color','text',''],['size','text',''],['unit','selectUnit','Pcs'],['qty','number','1'],['purchase_rate','number','0'],['sale_rate','number','0'],['gst_percent','select','0'],['mrp','number','0'],...extraFields.map(k=>[k,'text','']),['description','text',''],['image_url','url',''],['tags','text',''],['minimum_stock','number','0'],['reorder_level','number','0'],['opening_stock','number','0'],['rack_location','text',''],['fabric','text',''],['pattern','text',''],['fit_type','text',''],['gender','text',''],['season','text',''],['design_no','text',''],['wholesale_rate','number','0'],['discount_percent','number','0'],['style_no','text',''],['discount_amount','number','0']];
 const gstRates=['0','0.25','3','5','12','18','28','40'];
 const unitOptions=['Pcs','Kg','Gram','Litre','ML','Meter','CM','Box','Packet','Bottle','Pair','Set','Dozen','Roll','Bag','Ton','Sq.Ft.','Hour','Day','Service'];
 function addRow(values=[]){
  const n=idx++;const tr=document.createElement('tr');let html='';
  fields.forEach((f,i)=>{const val=values[i]!==undefined&&values[i]!==''?String(values[i]):f[2];const savedLabels=window.bkPurchaseColumnLabels||[];const label=(savedLabels[i]&&String(savedLabels[i]).trim())||defaults[i]||f[0];if(f[1]==='selectUnit'){let opts=unitOptions.map(u=>'<option value="'+u+'" '+(u===val?'selected':'')+'>'+u+'</option>').join('');html+='<td data-label="'+escapeAttr(label)+'"><select name="items['+n+']['+f[0]+']" style="min-width:90px;padding:7px;border:1px solid #dce4dd;border-radius:4px">'+opts+'</select></td>';}else if(f[1]==='select'){let opts=gstRates.map(rate=>'<option value="'+rate+'" '+(rate===val?'selected':'')+'>'+rate+'%</option>').join('');if(!gstRates.includes(val))opts+='<option value="'+escapeAttr(val)+'" selected>'+escapeAttr(val)+'%</option>';html+='<td data-label="'+escapeAttr(label)+'"><select class="gst-select" name="items['+n+']['+f[0]+']" style="display:block;width:105px;min-width:105px;height:32px;padding:5px 7px;border:1px solid #bfcfc2;border-radius:4px;background:#fff;color:#243129;font:12px Arial;appearance:auto">'+opts+'</select></td>';}else{const step=f[0]==='qty'?'1':(['purchase_rate','sale_rate','mrp'].includes(f[0])?'0.01':null);html+='<td data-label="'+escapeAttr(label)+'"><input '+(f[0]==='product_name'?'class="name"':'')+' type="'+f[1]+'" name="items['+n+']['+f[0]+']" value="'+escapeAttr(val)+'" '+(step?'step="'+step+'"':'')+' '+(f[1]==='number'?'min="0"':'')+' '+(f[0]==='product_name'?'required':'')+' '+(f[0]==='sale_rate'?'':'')+'></td>';}});
  html+='<td class="tax-cell tax-input" data-label="CGST %"><input type="number" min="0" max="100" step="0.01" name="items['+n+'][cgst_percent]" value="0" aria-label="CGST %"></td><td class="tax-cell cgstAmount" data-label="CGST Amount (₹)">₹0.00</td><td class="tax-cell tax-input" data-label="SGST %"><input type="number" min="0" max="100" step="0.01" name="items['+n+'][sgst_percent]" value="0" aria-label="SGST %" readonly title="Auto-filled from CGST %"></td><td class="tax-cell sgstAmount" data-label="SGST Amount (₹)">₹0.00</td><td class="tax-cell tax-input" data-label="IGST %"><input type="number" min="0" max="100" step="0.01" name="items['+n+'][igst_percent]" value="0" aria-label="IGST %"></td><td class="tax-cell igstAmount" data-label="IGST Amount (₹)">₹0.00</td><td class="amount" data-label="Net Amount (Auto)">0.00</td><td class="profit" data-label="Est. Profit (Auto)">0.00</td><td data-label="Action"><button type="button" class="btn secondary remove">×</button></td>';tr.innerHTML=html;body.appendChild(tr);if(window.bkPurchaseApplyRowSettings)window.bkPurchaseApplyRowSettings(tr);
  tr.querySelectorAll('input,select').forEach(x=>x.addEventListener('input',calc));tr.querySelectorAll('select').forEach(x=>x.addEventListener('change',calc));tr.querySelector('.remove').addEventListener('click',()=>{tr.remove();calc();});calc();
 }
 function escapeAttr(v){return v.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
 function calc(){let sub=0,tax=0,qtyTotal=0;body.querySelectorAll('tr').forEach(tr=>{const q=Number(tr.querySelector('[name$="[qty]"]').value)||0,r=Number(tr.querySelector('[name$="[purchase_rate]"]').value)||0,mrp=Number(tr.querySelector('[name$="[mrp]"]').value)||0,sale=Number(tr.querySelector('[name$="[sale_rate]"]').value)||0;qtyTotal+=q;const b=(sale*q);const cp=Number(tr.querySelector('[name$="[cgst_percent]"]').value)||0,sgstInput=tr.querySelector('[name$="[sgst_percent]"]'),sp=cp;if(sgstInput)sgstInput.value=String(cp);const ip=Number(tr.querySelector('[name$="[igst_percent]"]').value)||0;const ca=sale*cp/100,sa=sale*sp/100,ia=sale*ip/100,t=(ca+sa+ia)*q;sub+=b-t;tax+=t;tr.querySelector('.cgstAmount').textContent='₹'+ca.toFixed(2);tr.querySelector('.sgstAmount').textContent='₹'+sa.toFixed(2);tr.querySelector('.igstAmount').textContent='₹'+ia.toFixed(2);tr.querySelector('.amount').textContent=sale.toFixed(2);tr.querySelector('.profit').textContent=((sale-r)*q).toFixed(2);});const qtyNode=document.getElementById('qtyTotal');if(qtyNode)qtyNode.textContent=qtyTotal.toLocaleString('en-IN',{maximumFractionDigits:2});const subNode=document.getElementById('subTotal'),taxNode=document.getElementById('taxTotal'),grandNode=document.getElementById('grandTotal');if(subNode)subNode.textContent=sub.toFixed(2);if(taxNode)taxNode.textContent=tax.toFixed(2);if(grandNode)grandNode.textContent=(sub+tax).toFixed(2);}
 const taxTypeSelect=document.querySelector('[name="tax_type"]');if(taxTypeSelect)taxTypeSelect.addEventListener('change',calc);document.getElementById('addRow').addEventListener('click',()=>addRow());
 const bulkBox=document.getElementById('bulkBox'),bulkData=document.getElementById('bulkData');
 document.getElementById('bulkToggle').addEventListener('click',()=>{const picker=document.getElementById('csvFile');if(picker)picker.click();});
 document.getElementById('cancelBulk').addEventListener('click',()=>{bulkBox.style.display='none';bulkData.value='';});
 function parseDelimited(source){
  const first=(source.split(/\r?\n/,1)[0]||'');const delimiter=first.includes('\t')?'\t':(first.includes(';')&&!first.includes(',')?';':',');
  const rows=[];let row=[],cell='',quoted=false;
  for(let i=0;i<source.length;i++){const ch=source[i];if(ch==='"'){if(quoted&&source[i+1]==='"'){cell+='"';i++;}else quoted=!quoted;}else if(ch===delimiter&&!quoted){row.push(cell.trim());cell='';}else if((ch==='\n'||ch==='\r')&&!quoted){if(ch==='\r'&&source[i+1]==='\n')i++;row.push(cell.trim());if(row.some(v=>v!==''))rows.push(row);row=[];cell='';}else cell+=ch;}
  row.push(cell.trim());if(row.some(v=>v!==''))rows.push(row);return rows;
 }
 function importRows(source){
  const rows=parseDelimited(source);if(!rows.length){alert('Excel rows ya CSV file select karein.');return;}
  const saved=window.bkPurchaseSavedColumns;const labels=window.bkPurchaseColumnLabels||[];const visible=(Array.isArray(saved)?saved:labels.map((_,i)=>i)).filter(i=>i<fields.length).sort((a,b)=>a-b);
  const norm=s=>String(s??'').toLowerCase().replace(/[.*()₹%]/g,' ').replace(/[^a-z0-9]+/g,' ').trim().replace(/\\s+/g,' ');
  const aliases={
   product_name:['product name','product name type','product type','product','item name','item','description of goods','particulars','name'],
   sku:['sku','product sku','item code','product code','code'],barcode:['barcode','bar code','ean','upc'],
   hsn:['hsn','hsn code','hsn sac','hsn sac code'],category:['category','product category'],brand:['brand','manufacturer'],
   color:['color','colour'],size:['size','product size'],unit:['unit','uom','unit of measure'],
   qty:['qty','quantity','pieces','pcs'],purchase_rate:['purchase rate before gst','purchase rate','purchase price','cost price','rate','basic rate'],
   sale_rate:['sale rate','selling rate','selling price'],gst_percent:['gst','gst percent','gst percentage','gst rate','tax percent','tax rate'],
   mrp:['mrp','maximum retail price'],batch_no:['batch no','batch number','lot no','lot number'],
   mfg_date:['mfg date','manufacturing date'],expiry_date:['expiry date','exp date'],model_no:['model no','model number','model part no'],
   serial_no:['serial no','serial number'],warranty_months:['warranty months','warranty'],description:['description','product description','item description','details'],
   image_url:['image url','photo url'],tags:['tags','keywords'],minimum_stock:['minimum stock','min stock'],
   reorder_level:['reorder level','reorder qty'],opening_stock:['opening stock'],rack_location:['rack shelf','rack location','shelf'],
   fabric:['fabric','material'],pattern:['pattern','print'],fit_type:['fit','fit type'],gender:['gender'],season:['season'],
   design_no:['design no','design number'],wholesale_rate:['wholesale rate','wholesale price'],
   discount_percent:['discount','discount percent','discount percentage']
  };
  const headerAliases={};Object.keys(aliases).forEach(key=>aliases[key].forEach(a=>headerAliases[norm(a)]=key));
  let headerIndex=-1,headerMap={};
  for(let ri=0;ri<Math.min(rows.length,100);ri++){
   const candidate={};rows[ri].forEach((cell,ci)=>{const key=headerAliases[norm(cell)];if(key)candidate[key]=ci;});
   if(candidate.product_name!==undefined||candidate.sku!==undefined){
    if(candidate.barcode!==undefined||candidate.hsn!==undefined||candidate.category!==undefined){headerIndex=ri;headerMap=candidate;break;}
   }
  }
  if(headerIndex<0&&!visible.includes(0)){alert('Settings me Product Name column visible karke Save Settings karein.');return;}
  // Remove the untouched starter row before adding imported products; it is only a blank form placeholder.
  body.querySelectorAll('tr').forEach(tr=>{const name=tr.querySelector('[name$="[product_name]"]');if(name&&!name.value.trim()){const hasEnteredData=Array.from(tr.querySelectorAll('input')).some(el=>el!==name&&String(el.value)!==String(el.defaultValue||''));if(!hasEnteredData)tr.remove();}});
  let added=0,skipped=0;
  rows.forEach((cols,rowIndex)=>{
   if(rowIndex<=headerIndex)return;
   const vals=fields.map(f=>f[2]);
   if(headerIndex>=0){fields.forEach((f,fi)=>{const ci=headerMap[f[0]];if(ci!==undefined&&cols[ci]!==undefined)vals[fi]=String(cols[ci]).trim();});}
   else{visible.forEach((fieldIndex,position)=>{if(cols[position]!==undefined)vals[fieldIndex]=String(cols[position]).trim();});}
   if(!String(vals[0]||'').trim()){skipped++;return;}
   // Excel currency and percentage cells may contain symbols, grouping commas and % signs.
   // HTML number inputs reject those strings, so normalize numeric fields before creating rows.
   const numericFields=new Set(['qty','purchase_rate','sale_rate','gst_percent','mrp','discount_amount','minimum_stock','reorder_level','opening_stock','wholesale_rate','discount_percent']);
   fields.forEach((f,fi)=>{if(!numericFields.has(f[0]))return;const raw=String(vals[fi]??'').trim();if(raw==='')return;const cleaned=raw.replace(/[₹$€£,\\s]/g,'').replace(/%/g,'');const number=Number(cleaned);if(Number.isFinite(number))vals[fi]=String(number);});
   addRow(vals);added++;
  });
  if(added){bulkData.value='';const file=document.getElementById('csvFile');if(file)file.value='';bulkBox.style.display='none';alert(added+' product rows imported'+(skipped?' ('+skipped+' blank rows skipped)':'')+'.');}
  else alert('Valid product rows nahi mili. File me Product Name ya Product SKU ka header aur product data rows honi chahiye.');
 }
 document.getElementById('importBulk').addEventListener('click',()=>importRows(bulkData.value));
 const csvFile=document.getElementById('csvFile');
 if(csvFile)csvFile.addEventListener('change',()=>{const file=csvFile.files&&csvFile.files[0];if(!file)return;const ext=(file.name.split('.').pop()||'').toLowerCase();const reader=new FileReader();if(ext==='xls'||ext==='xlsx'){reader.onload=()=>{try{if(!window.XLSX){alert('Excel reader load nahi hua. Internet connection check karke page reload karein.');return;}const bytes=new Uint8Array(reader.result);const workbook=window.XLSX.read(bytes,{type:'array'});const firstSheet=workbook.SheetNames[0];if(!firstSheet){alert('Excel file me worksheet nahi mili.');return;}const csv=window.XLSX.utils.sheet_to_csv(workbook.Sheets[firstSheet]);importRows(csv);}catch(e){alert('Excel file read nahi ho saki. Valid .xls ya .xlsx file select karein.');}};reader.onerror=()=>alert('Excel file read nahi ho saki.');reader.readAsArrayBuffer(file);}else{reader.onload=()=>importRows(String(reader.result||''));reader.onerror=()=>alert('CSV file read nahi ho saki.');reader.readAsText(file);}});
 addRow();
})();
</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=2" defer></script>
<style>
/* Make all four purchase action buttons identical */
#purchaseInvoiceTable td:nth-last-child(4)>.btn,
#purchaseInvoiceTable td:nth-last-child(3)>.purchase-export-button,
#purchaseInvoiceTable td:nth-last-child(2)>.purchase-export-button,
#purchaseInvoiceTable td:last-child>.print-purchase-invoice{
 display:flex!important;align-items:center!important;justify-content:center!important;
 width:100%!important;min-width:0!important;max-width:100%!important;
 height:32px!important;min-height:32px!important;max-height:32px!important;
 box-sizing:border-box!important;padding:4px 5px!important;margin:0!important;
 font-size:10px!important;line-height:1!important;font-weight:600!important;
 gap:4px!important;border-radius:4px!important;white-space:nowrap!important
}
#purchaseInvoiceTable td:nth-last-child(4)>.btn i,
#purchaseInvoiceTable td:nth-last-child(3)>.purchase-export-button i,
#purchaseInvoiceTable td:nth-last-child(2)>.purchase-export-button i,
#purchaseInvoiceTable td:last-child>.print-purchase-invoice i{font-size:11px!important}
@media(max-width:760px){
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(4),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(3),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:nth-last-child(2),
 #purchaseInvoiceTable.bk-mobile-cards tbody tr.bk-mobile-card td:last-child{
  display:flex!important;flex:0 0 50%!important;width:50%!important;max-width:50%!important;
  min-width:0!important;padding:4px!important;box-sizing:border-box!important
 }
 #purchaseInvoiceTable td:nth-last-child(4)>.btn,
 #purchaseInvoiceTable td:nth-last-child(3)>.purchase-export-button,
 #purchaseInvoiceTable td:nth-last-child(2)>.purchase-export-button,
 #purchaseInvoiceTable td:last-child>.print-purchase-invoice{
  height:30px!important;min-height:30px!important;max-height:30px!important;
  font-size:9px!important;padding:3px 2px!important
 }
}
</style>
<style id="bk-purchase-accessibility">
/* Accessible purchase form: larger type, strong contrast, clear field boundaries */
body{font-size:16px!important;line-height:1.55!important;color:#17251c!important;background:#f4f7f4!important}
.purchase-full{padding:18px 20px 28px!important;background:#f4f7f4!important}
.purchase-form-panel{padding:22px!important;border:2px solid #cbd8cd!important;border-radius:14px!important;box-shadow:0 4px 18px rgba(20,48,29,.07)!important}
.purchase-full .head h1,.purchase-form-panel h2{font-size:clamp(22px,2.5vw,29px)!important;line-height:1.25!important;color:#14291d!important;font-weight:800!important}
.purchase-form-panel .formhead{padding-bottom:15px!important;margin-bottom:18px!important;border-bottom:2px solid #e1e9e2!important}
.purchase-form-panel .muted,.purchase-full .muted{font-size:14px!important;line-height:1.5!important;color:#46584b!important}
.purchase-form-panel .grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr))!important;gap:16px!important;margin:14px 0 24px!important}
.purchase-form-panel .field label,.purchase-form-panel label{font-size:15px!important;line-height:1.4!important;font-weight:750!important;color:#1d3525!important;margin-bottom:8px!important}
.purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .field textarea,
.purchase-form-panel .items input,.purchase-form-panel .items select{
 min-height:46px!important;height:auto!important;padding:10px 12px!important;border:2px solid #aebfb1!important;border-radius:8px!important;
 background:#fff!important;color:#17251c!important;font-size:16px!important;line-height:1.35!important;box-shadow:none!important
}
.purchase-form-panel .items tbody tr{gap:12px!important;padding:16px!important;margin-bottom:16px!important;border:2px solid #cbd9cd!important;border-radius:12px!important;box-shadow:0 2px 8px rgba(20,48,29,.06)!important}
.purchase-form-panel .items tbody td{gap:7px!important}
.purchase-form-panel .items tbody td:before{font-size:13px!important;line-height:1.4!important;color:#263f2d!important;font-weight:800!important}
.purchase-form-panel .items td.gstAmount,.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit{font-size:15px!important;line-height:1.45!important;color:#14291d!important;background:#edf4ee!important;border:1px solid #b9cbbb!important}
.purchase-form-panel .items td.gstAmount:before,.purchase-form-panel .items td.amount:before,.purchase-form-panel .items td.profit:before{font-size:13px!important}
.purchase-form-panel .btn{min-height:44px!important;padding:10px 16px!important;font-size:15px!important;line-height:1.25!important;border-radius:8px!important}
.purchase-form-panel .primary{background:#125b3c!important;color:#fff!important}
.purchase-form-panel .secondary{background:#e8efe9!important;color:#193c28!important;border:1px solid #a9bbaa!important}
.purchase-form-panel .purchase-items-hint{font-size:14px!important;line-height:1.5!important;color:#263f2d!important;padding:11px 13px!important;border:1px solid #c8d8ca!important}
.purchase-form-panel .purchase-sticky-summary{background:#eaf3eb!important;border:2px solid #b9cdbb!important;border-radius:10px!important;padding:12px 14px!important}
.purchase-form-panel .purchase-sticky-summary .sum{font-size:14px!important;color:#193c28!important}
.purchase-form-panel .purchase-sticky-summary .sum b{font-size:17px!important}
.purchase-form-panel input:focus-visible,.purchase-form-panel select:focus-visible,.purchase-form-panel textarea:focus-visible,
.purchase-form-panel button:focus-visible,.purchase-form-panel a:focus-visible{
 outline:3px solid #1769aa!important;outline-offset:3px!important;border-color:#1769aa!important
}
.purchase-form-panel input::placeholder,.purchase-form-panel textarea::placeholder{color:#65756a!important;opacity:1!important}
.purchase-form-panel .items .remove{min-width:46px!important;min-height:44px!important;font-size:21px!important}
#openPurchaseSettings{font-size:15px!important;min-height:44px!important}
@media(max-width:760px){
 .purchase-full{padding:10px!important}
 .purchase-form-panel{padding:14px!important}
 .purchase-form-panel .grid{grid-template-columns:1fr!important;gap:13px!important}
 .purchase-form-panel .items tbody tr{grid-template-columns:repeat(2,minmax(0,1fr))!important;padding:12px!important;gap:10px!important}
 .purchase-form-panel .items tbody td{min-width:0!important}
 .purchase-form-panel .items tbody td:before{font-size:12px!important}
 .purchase-form-panel .items input,.purchase-form-panel .items select{font-size:16px!important;min-height:46px!important}
 .purchase-form-panel .formhead{align-items:flex-start!important}
}
@media(prefers-contrast:more){
 .purchase-form-panel{border-color:#526957!important}
 .purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .items input,.purchase-form-panel .items select{border-color:#526957!important}
}
</style>

<style id="bk-purchase-sky-green-background">
/* Consistent soft sky-green surfaces throughout the purchase invoice page */
body,.wrap,.purchase-full{background:#dff3e9!important}
.purchase-form-panel,.panel,.settings-drawer,.settings-body{background:#eaf8f1!important}
.purchase-form-panel .items tbody tr,
.purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .field textarea,
.purchase-form-panel .items input,.purchase-form-panel .items select{background:#f7fcf9!important}
.purchase-form-panel .purchase-sticky-summary,
.purchase-form-panel .purchase-items-hint,
.purchase-form-panel .items td.gstAmount,.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit{background:#d5eee1!important}
.purchase-form-panel .secondary,.settings-drawer .secondary{background:#d3ecdf!important}
.purchase-form-panel .primary{background:#176b4b!important}
.alert{background:#d8f0e1!important}
.alert.err{background:#ffe9e5!important}
.settings-head,.settings-foot{background:#e2f3e9!important}
</style>

<style id="bk-purchase-sky-green-complete">
body{background:#dff3e8!important;color:#172b20!important}
.purchase-full{background:#dff3e8!important}
.purchase-full>.panel,.purchase-form-panel,.purchase-full section.panel{background:#effaf3!important;border-color:#b5d9c0!important}
.purchase-form-panel .items tbody tr{background:#f8fff9!important;border-color:#b5d9c0!important}
.purchase-form-panel .purchase-items-hint,.purchase-form-panel .purchase-sticky-summary{background:#d9f1e2!important;border-color:#a8d1b4!important}
.purchase-form-panel .items td.gstAmount,.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit{background:#e4f6e9!important;border-color:#b5d9c0!important}
.purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .field textarea,.purchase-form-panel .items input,.purchase-form-panel .items select{background:#fff!important}
.purchase-form-panel .secondary{background:#d8eee0!important;border-color:#a8cdb2!important;color:#193c28!important}
.purchase-form-panel .primary{background:#125b3c!important;color:#fff!important}
.purchase-form-panel .field label,.purchase-form-panel .items tbody td:before{color:#1d3827!important}
.purchase-form-panel .formhead{border-bottom-color:#c5e1cd!important}
</style>

<style id="bk-add-purchase-csharp-window">
/* Add Purchase Invoice: classic C# desktop form window on a dark-green page canvas. */
html,body{min-height:100%!important}
body{background:#244b3a!important;color:#172b20!important}
body>main.wrap.purchase-full{
 width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;
 margin:0!important;padding:16px 18px 28px!important;background:linear-gradient(145deg,#315b49 0%,#244b3a 58%,#193d2e 100%)!important;
}
body>main.wrap.purchase-full>.head{padding:10px 13px!important;margin:0 0 12px!important;background:linear-gradient(180deg,#47765d,#28513e)!important;border:1px solid #173d2c!important;border-radius:5px!important;box-shadow:inset 0 1px rgba(255,255,255,.18),0 2px 5px rgba(0,0,0,.18)!important}
body>main.wrap.purchase-full>.head h1{color:#fff!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;font-size:22px!important;font-weight:700!important}
body>main.wrap.purchase-full>.head .muted{color:#e1f1e5!important}
body>main.wrap.purchase-full>.head .btn{border:1px solid #a8c8b2!important;border-radius:3px!important;box-shadow:inset 0 1px rgba(255,255,255,.5)!important}
body>main.wrap.purchase-full>.head .secondary{background:linear-gradient(#f8fff9,#dcebe0)!important;color:#234431!important}
.purchase-form-panel{
 min-height:0!important;height:auto!important;width:100%!important;margin:0!important;padding:0!important;
 overflow:visible!important;background:linear-gradient(180deg,#e5f3e9,#cfe6d6)!important;
 border:2px solid #163e2d!important;border-radius:5px!important;
 box-shadow:0 5px 18px rgba(0,0,0,.28),inset 0 1px rgba(255,255,255,.65)!important;
}
.purchase-form-panel>.formhead{
 min-height:58px!important;padding:11px 15px!important;margin:0 0 14px!important;
 background:linear-gradient(180deg,#47775d,#28513e)!important;border-bottom:2px solid #173d2c!important;
}
.purchase-form-panel>.formhead h2{color:#fff!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;font-size:20px!important}
.purchase-form-panel>.formhead .muted{color:#e3f2e7!important}
.purchase-form-panel>.formhead .btn{border:1px solid #a8c8b2!important;border-radius:3px!important;background:linear-gradient(#f8fff9,#dcebe0)!important;color:#234431!important}
.purchase-form-panel>#purchaseForm{padding:0 15px 16px!important}
.purchase-form-panel .grid{padding:12px!important;margin:0 0 14px!important;background:#edf8f0!important;border:1px solid #b4d1bc!important;border-radius:4px!important}
.purchase-form-panel .items tbody tr{background:#f8fff9!important;border:1px solid #9fbea8!important;border-radius:4px!important;box-shadow:inset 0 1px #fff,0 1px 3px rgba(20,48,29,.1)!important}
.purchase-form-panel .items tbody td:before{color:#244b35!important}
.purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .field textarea,
.purchase-form-panel .items input,.purchase-form-panel .items select{background:#fff!important;color:#17251c!important;border:1px solid #8eaa96!important;border-radius:3px!important}
.purchase-form-panel .btn{border-radius:3px!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
.purchase-form-panel .primary{background:linear-gradient(#39845d,#17613f)!important;border:1px solid #145436!important;color:#fff!important}
.purchase-form-panel .secondary{background:linear-gradient(#f8fff9,#dcebe0)!important;border:1px solid #9bb9a2!important;color:#234431!important}
.purchase-form-panel .purchase-sticky-summary{background:#d5ebdc!important;border:1px solid #9fbea8!important;border-radius:4px!important}
.purchase-form-panel .purchase-items-hint{background:#eaf6ed!important;border:1px solid #b4d1bc!important;border-radius:4px!important}
.purchase-form-panel .items td.gstAmount,.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit{background:#e2f1e6!important;border:1px solid #b0cbb7!important;border-radius:3px!important}
.purchase-full>.alert{border:1px solid #b9d8c1!important}
@media(max-width:760px){
 body>main.wrap.purchase-full{padding:10px!important;min-height:calc(100vh - 58px)!important}
 .purchase-form-panel>.formhead{padding:10px!important;gap:8px!important}
 .purchase-form-panel>#purchaseForm{padding:0 9px 12px!important}
 .purchase-form-panel .grid{padding:10px!important}
}
</style>


<style id="bk-add-purchase-csharp-soft-final">
/* C# Soft desktop form: one page title and one Close action only. */
body>main.wrap.purchase-full>.head{background:linear-gradient(180deg,#dce9e1,#c8dbce)!important;border:1px solid #8fae99!important;border-radius:4px!important;box-shadow:inset 0 1px #fff,0 1px 3px rgba(20,48,29,.12)!important;padding:10px 14px!important}
body>main.wrap.purchase-full>.head h1{color:#244b35!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;font-size:21px!important;font-weight:700!important}
body>main.wrap.purchase-full>.head .muted{color:#425d4b!important}
body>main.wrap.purchase-full>.head .btn{min-height:34px!important;padding:7px 13px!important;font-size:13px!important}
.purchase-form-panel{background:#e8f2eb!important;border:1px solid #91b39b!important;border-radius:4px!important;padding:14px!important;box-shadow:inset 0 1px #fff,0 2px 6px rgba(20,48,29,.12)!important}
.purchase-form-panel>.formhead{display:none!important}
.purchase-form-panel>#purchaseForm{padding:0!important}
.purchase-form-panel .grid{background:#f1f7f2!important;border:1px solid #c0d5c5!important;border-radius:4px!important;padding:12px!important}
.purchase-form-panel .field label,.purchase-form-panel label{color:#294735!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
.purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .field textarea,
.purchase-form-panel .items input,.purchase-form-panel .items select{background:#fff!important;border:1px solid #9eb7a4!important;border-radius:3px!important;color:#1d3024!important}
.purchase-form-panel .items tbody tr{background:#f8fcf9!important;border:1px solid #b2cbb8!important;border-radius:4px!important;box-shadow:inset 0 1px #fff!important}
.purchase-form-panel .primary{background:linear-gradient(#4b9a6c,#28734a)!important;border:1px solid #1e603b!important;color:#fff!important}
.purchase-form-panel .secondary{background:linear-gradient(#fff,#e0ebe3)!important;border:1px solid #9bb6a1!important;color:#294735!important}
.purchase-form-panel .purchase-sticky-summary{background:#dcebe0!important;border:1px solid #a9c6b0!important;border-radius:4px!important}
.purchase-form-panel .purchase-items-hint{background:#f1f7f2!important;border:1px solid #bfd4c4!important;border-radius:4px!important}
@media(max-width:760px){.purchase-form-panel{padding:9px!important}}

/* Purchase Invoice list - C# Soft desktop theme */
html,body{min-height:100%!important;background:#075037!important}
body{background:linear-gradient(145deg,#063d2c 0%,#0b563d 48%,#073b2c 100%)!important;color:#183b2b!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
main.wrap:not(.purchase-full){width:100%!important;max-width:none!important;margin:0!important;padding:14px 16px 24px!important;background:transparent!important}
main.wrap:not(.purchase-full)>.head{padding:10px 12px!important;margin:0 0 10px!important;background:linear-gradient(#e9f6ec,#cfe8d5)!important;border:1px solid #8bb99a!important;border-radius:5px!important;box-shadow:inset 0 1px #fff,0 2px 5px #001d1433!important}
main.wrap:not(.purchase-full)>.head h1{color:#174d34!important;font:700 20px "Segoe UI",Tahoma,sans-serif!important}
main.wrap:not(.purchase-full)>.head .muted{color:#42634d!important}
main.wrap:not(.purchase-full)>.head .btn{border:1px solid #77a889!important;border-radius:4px!important;background:linear-gradient(#f9fffa,#dcefe1)!important;color:#174d34!important;box-shadow:inset 0 1px #fff!important}
main.wrap:not(.purchase-full)>.panel{background:linear-gradient(180deg,#effaf1,#dcefe1)!important;border:1px solid #83b493!important;border-radius:6px!important;padding:14px!important;box-shadow:inset 0 1px #fff,0 3px 10px #001d1433!important}
main.wrap:not(.purchase-full)>.panel .field label{color:#214832!important}
main.wrap:not(.purchase-full)>.panel input,main.wrap:not(.purchase-full)>.panel select,main.wrap:not(.purchase-full)>.panel textarea{background:#fff!important;color:#183b2b!important;border:1px solid #8eae97!important;border-radius:3px!important}
main.wrap:not(.purchase-full)>.panel table{background:#fff!important;border:1px solid #a9c7af!important}
main.wrap:not(.purchase-full)>.panel table th{background:linear-gradient(#e4f4e7,#c6e4ce)!important;color:#174d34!important;border:1px solid #a1c9aa!important}
main.wrap:not(.purchase-full)>.panel table td{background:#fff!important;color:#294735!important;border-bottom:1px solid #dce8dd!important}
main.wrap:not(.purchase-full)>.panel .btn{border-radius:4px!important}
main.wrap:not(.purchase-full)>.panel .btn.primary{background:linear-gradient(#2f8a55,#176b3d)!important;color:#fff!important;border:1px solid #10562f!important}
main.wrap:not(.purchase-full)>.panel .btn.secondary{background:linear-gradient(#fff,#e5f1e7)!important;color:#174d34!important;border:1px solid #9bbda3!important}
@media(max-width:760px){main.wrap:not(.purchase-full){padding:9px!important}main.wrap:not(.purchase-full)>.head{align-items:flex-start!important}}

</style>


<style id="bk-purchase-invoice-csharp-soft">
/* Purchase Invoice list: classic C# Soft desktop application appearance */
body:has(main.wrap:not(.purchase-full)){background:linear-gradient(180deg,#315b49 0%,#214a38 100%)!important;color:#203b2a!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
main.wrap:not(.purchase-full){min-height:calc(100vh - 101px)!important;padding:14px 18px 24px!important}
main.wrap:not(.purchase-full)>.head{min-height:54px!important;display:flex!important;align-items:center!important;padding:9px 13px!important;background:linear-gradient(180deg,#eaf4ec,#cbded0)!important;border:1px solid #91ad98!important;border-radius:4px!important;box-shadow:inset 0 1px #fff,0 2px 4px #102c1d55!important}
main.wrap:not(.purchase-full)>.head h1{font:700 20px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#244b35!important}
main.wrap:not(.purchase-full)>.head .muted{color:#405b48!important;font-size:12px!important}
main.wrap:not(.purchase-full)>.panel{background:linear-gradient(180deg,#e8f1e9,#d7e6da)!important;border:1px solid #8eaa95!important;border-radius:4px!important;padding:12px!important;box-shadow:inset 0 1px #fff,0 2px 5px #102c1d44!important}
main.wrap:not(.purchase-full)>.panel .field label{font:600 12px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#294735!important}
main.wrap:not(.purchase-full)>.panel input,main.wrap:not(.purchase-full)>.panel select{min-height:34px!important;padding:6px 9px!important;background:#fff!important;border:1px solid #8ea995!important;border-radius:3px!important;color:#203b2a!important;font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px 2px #0000000c!important}
main.wrap:not(.purchase-full)>.panel input:focus,main.wrap:not(.purchase-full)>.panel select:focus{outline:2px solid #4c91c5!important;outline-offset:1px!important}
main.wrap:not(.purchase-full) .invoice-search-wrap{display:flex!important;align-items:flex-end!important;gap:9px!important;flex-wrap:wrap!important;padding:9px!important;margin:0 0 10px!important;background:#d2e3d6!important;border:1px solid #a5bdaa!important;border-radius:3px!important}
main.wrap:not(.purchase-full)>.panel table{border:1px solid #879f8c!important;border-collapse:collapse!important;background:#fff!important}
main.wrap:not(.purchase-full)>.panel table th{padding:9px 8px!important;background:linear-gradient(180deg,#e7eee8,#cbd9ce)!important;color:#244b35!important;border:1px solid #a2b5a6!important;font:700 11px "Segoe UI",Tahoma,Arial,sans-serif!important}
main.wrap:not(.purchase-full)>.panel table td{padding:8px!important;background:#fbfdfb!important;color:#263d2d!important;border:1px solid #d4dfd6!important;font:12px "Segoe UI",Tahoma,Arial,sans-serif!important}
main.wrap:not(.purchase-full)>.panel table tbody tr:nth-child(even) td{background:#eff5f0!important}
main.wrap:not(.purchase-full)>.panel table tbody tr:hover td{background:#e1f0e5!important}
main.wrap:not(.purchase-full)>.panel .btn{min-height:30px!important;padding:6px 9px!important;border-radius:3px!important;font:600 11px "Segoe UI",Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #ffffffa8!important}
main.wrap:not(.purchase-full)>.panel .btn.secondary{background:linear-gradient(#fff,#e0eae2)!important;color:#294735!important;border:1px solid #9aafa0!important}
main.wrap:not(.purchase-full)>.panel .btn.primary{background:linear-gradient(#4a9568,#287449)!important;color:#fff!important;border:1px solid #1d603a!important}
main.wrap:not(.purchase-full) .empty{color:#496451!important;padding:22px!important}
@media(max-width:760px){main.wrap:not(.purchase-full){padding:9px!important}main.wrap:not(.purchase-full)>.head{gap:8px!important;align-items:flex-start!important}main.wrap:not(.purchase-full)>.panel{padding:9px!important}main.wrap:not(.purchase-full) .invoice-search-wrap{align-items:stretch!important}main.wrap:not(.purchase-full) .invoice-search-wrap .btn{min-height:38px!important}}
</style>

<style id="bk-add-purchase-invoice-sky-blue">
/* Add Purchase Invoice form: match the Sky Blue Master pages */
body:has(main.purchase-full){background:#dceef7!important;color:#172b20!important}
body>main.wrap.purchase-full{
 background:#dceef7!important;
 background-image:none!important;
 min-height:calc(100vh - 101px)!important;
 padding:14px 16px 22px!important;
}
body>main.wrap.purchase-full>.head{
 background:#c5e2f1!important;border:1px solid #9fc5da!important;
 border-radius:6px!important;box-shadow:none!important;
}
body>main.wrap.purchase-full>.head h1{color:#172b20!important;font-size:24px!important}
body>main.wrap.purchase-full>.head .muted{color:#263f4d!important}
.purchase-form-panel{
 background:#eaf5fb!important;border:1px solid #9fc5da!important;
 border-radius:7px!important;box-shadow:none!important;
}
.purchase-form-panel>.formhead{background:#c5e2f1!important;border-bottom:1px solid #9fc5da!important}
.purchase-form-panel>.formhead h2{color:#172b20!important}
.purchase-form-panel>.formhead .muted{color:#263f4d!important}
.purchase-form-panel .grid{background:#dceef8!important;border:1px solid #b4d2e2!important}
.purchase-form-panel .items tbody tr{background:#f5fbff!important;border:1px solid #b4d2e2!important;box-shadow:none!important}
.purchase-form-panel .field label,.purchase-form-panel label,
.purchase-form-panel .items tbody td:before{color:#172b20!important}
.purchase-form-panel .field input,.purchase-form-panel .field select,
.purchase-form-panel .field textarea,.purchase-form-panel .items input,
.purchase-form-panel .items select{
 background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;
}
.purchase-form-panel .purchase-sticky-summary,
.purchase-form-panel .purchase-items-hint,
.purchase-form-panel .items td.gstAmount,
.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit{
 background:#dceef8!important;border-color:#a9cddd!important;color:#172b20!important;
}
.purchase-form-panel .primary{background:#267da8!important;border:1px solid #1c668d!important;color:#fff!important}
.purchase-form-panel .secondary{background:#e4f1f8!important;border:1px solid #9fc5da!important;color:#172b20!important}
.purchase-full>.alert{background:#e4f4e9!important;color:#174d2d!important;border:1px solid #a9d0b5!important}
.purchase-full>.alert.err{background:#fff0ed!important;color:#8e261c!important;border-color:#e4b7af!important}
@media(max-width:760px){
 body>main.wrap.purchase-full{padding:9px!important}
 .purchase-form-panel{padding:10px!important}
}
</style>


<style id="bk-add-purchase-inner-form-sky-blue">
/* Make the actual form canvas Sky Blue too, not just its outer panel */
.purchase-form-panel #purchaseForm{
 display:block!important;
 background:#eaf5fb!important;
 color:#172b20!important;
 border:1px solid #b4d2e2!important;
 border-radius:6px!important;
 padding:14px!important;
}
.purchase-form-panel #purchaseForm>.grid{
 background:#dceef8!important;
}
.purchase-form-panel #purchaseForm #bulkBox{
 background:#dceef8!important;
 border-color:#a9cddd!important;
 color:#172b20!important;
}
.purchase-form-panel #purchaseForm #bulkBox .muted,
.purchase-form-panel #purchaseForm #bulkBox div{color:#172b20!important}
@media(max-width:760px){
 .purchase-form-panel #purchaseForm{padding:9px!important}
}
</style>


<style id="bk-purchase-invoice-final-polish">
/* Unified Add Purchase Invoice screen — Sky Blue billing application */
html,body{min-height:100%;background:#dceef7!important;color:#172b20!important}
body:has(main.purchase-full){background:#dceef7!important;color:#172b20!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
body>main.wrap.purchase-full{width:100%!important;max-width:none!important;min-height:calc(100vh - 100px)!important;margin:0!important;padding:16px 18px 28px!important;background:#dceef7!important}
body>main.wrap.purchase-full>.head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:14px!important;padding:12px 16px!important;margin:0 0 14px!important;background:#c5e2f1!important;border:1px solid #9fc5da!important;border-radius:6px!important;box-shadow:0 1px 3px #244b5b12!important}
body>main.wrap.purchase-full>.head h1{margin:0!important;color:#172b20!important;font:700 24px "Segoe UI",Tahoma,Arial,sans-serif!important}
body>main.wrap.purchase-full>.head .muted{margin-top:4px!important;color:#344e5b!important;font-size:13px!important}
body>main.wrap.purchase-full>.head .actions{display:flex!important;align-items:center!important;gap:8px!important;flex-wrap:wrap!important}
.purchase-form-panel{width:100%!important;min-height:0!important;margin:0!important;padding:14px!important;overflow:visible!important;background:#eaf5fb!important;border:1px solid #9fc5da!important;border-radius:7px!important;box-shadow:0 2px 8px #244b5b12!important}
.purchase-form-panel #purchaseForm{display:block!important;width:100%!important;padding:14px!important;background:#eaf5fb!important;border:1px solid #b4d2e2!important;border-radius:6px!important}
.purchase-form-panel #purchaseForm>.grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:14px!important;margin:0 0 18px!important;padding:16px!important;background:#dceef8!important;border:1px solid #b4d2e2!important;border-radius:6px!important}
.purchase-form-panel .field{display:flex!important;flex-direction:column!important;gap:6px!important;min-width:0!important}
.purchase-form-panel .field label,.purchase-form-panel label{display:block!important;color:#172b20!important;font:600 14px "Segoe UI",Tahoma,Arial,sans-serif!important}
.purchase-form-panel .field input,.purchase-form-panel .field select,.purchase-form-panel .field textarea{width:100%!important;min-width:0!important;min-height:44px!important;padding:9px 11px!important;background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:4px!important;font:14px "Segoe UI",Tahoma,Arial,sans-serif!important}
.purchase-form-panel .field input[readonly]{background:#edf5f9!important;color:#425762!important}
.purchase-form-panel #purchaseForm>div[style*="justify-content:space-between"]{margin:18px 0 10px!important;padding:10px 12px!important;background:#c5e2f1!important;border:1px solid #9fc5da!important;border-radius:5px!important}
.purchase-form-panel #purchaseForm>div[style*="justify-content:space-between"] strong{color:#172b20!important;font-size:17px!important}
.purchase-form-panel .purchase-items-hint{margin:0 0 10px!important;padding:10px 12px!important;background:#e2f1f8!important;border:1px solid #b4d2e2!important;border-radius:5px!important;color:#294653!important;font-size:13px!important}
.purchase-form-panel #bulkBox{background:#e2f1f8!important;border:1px solid #a9cddd!important;border-radius:6px!important}
.purchase-form-panel #bulkBox textarea{min-height:110px!important;background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;font-size:14px!important}
.purchase-form-panel .tablewrap,.purchase-form-panel .purchase-items-scroll{width:100%!important;max-width:100%!important;overflow:visible!important}
.purchase-form-panel .items{width:100%!important;min-width:0!important;table-layout:fixed!important;border-collapse:separate!important;border-spacing:0!important}
.purchase-form-panel .items thead{display:none!important}
.purchase-form-panel .items tbody{display:block!important;width:100%!important}
.purchase-form-panel .items tbody tr{display:grid!important;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr))!important;gap:11px!important;margin:0 0 13px!important;padding:14px!important;background:#f5fbff!important;border:1px solid #a9cddd!important;border-radius:6px!important;box-shadow:none!important}
.purchase-form-panel .items tbody td{display:flex!important;flex-direction:column!important;justify-content:flex-start!important;gap:6px!important;min-width:0!important;padding:0!important;border:0!important;color:#172b20!important;font-size:13px!important}
.purchase-form-panel .items tbody td:before{display:block!important;color:#263f4d!important;font-size:12px!important;font-weight:700!important;line-height:1.3!important}
.purchase-form-panel .items input,.purchase-form-panel .items select{display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;min-height:44px!important;height:auto!important;padding:8px 9px!important;background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:4px!important;font:14px "Segoe UI",Tahoma,Arial,sans-serif!important}
.purchase-form-panel .items td.gstAmount,.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit{justify-content:center!important;min-height:64px!important;padding:9px!important;background:#dceef8!important;border:1px solid #a9cddd!important;border-radius:4px!important;color:#172b20!important;font-weight:700!important}
.purchase-form-panel .items .remove{min-width:48px!important;min-height:44px!important;padding:7px 14px!important;background:#fde2e0!important;border:1px solid #e4aaa5!important;color:#8b241e!important;font-size:20px!important}
.purchase-form-panel .sum{display:flex!important;justify-content:flex-end!important;gap:12px 22px!important;flex-wrap:wrap!important;margin:14px 0!important;padding:14px!important;background:#dceef8!important;border:1px solid #a9cddd!important;border-radius:6px!important;color:#172b20!important;font-size:15px!important}
.purchase-form-panel .sum b{font-size:18px!important}
.purchase-form-panel .btn{min-height:42px!important;padding:9px 15px!important;border-radius:4px!important;font:600 14px "Segoe UI",Tahoma,Arial,sans-serif!important;cursor:pointer!important}
.purchase-form-panel .primary{background:#cfe7f4!important;border:1px solid #8fb9d1!important;color:#172b20!important}
.purchase-form-panel .primary:hover{background:#b9dced!important}
.purchase-form-panel .secondary,.purchase-full>.head .secondary{background:#e4f1f8!important;border:1px solid #9fc5da!important;color:#172b20!important}
.purchase-form-panel .secondary:hover,.purchase-full>.head .secondary:hover{background:#cfe7f4!important}
.purchase-form-panel input:focus-visible,.purchase-form-panel select:focus-visible,.purchase-form-panel textarea:focus-visible,.purchase-form-panel button:focus-visible,.purchase-form-panel a:focus-visible{outline:3px solid #267da8!important;outline-offset:2px!important}
.purchase-full>.alert{margin:0 0 12px!important;padding:11px 14px!important;background:#e4f4e9!important;border:1px solid #a9d0b5!important;border-radius:5px!important;color:#174d2d!important;font-size:14px!important}
.purchase-full>.alert.err{background:#fff0ed!important;border-color:#e4b7af!important;color:#8e261c!important}
@media(max-width:900px){.purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:620px){
 body>main.wrap.purchase-full{padding:9px!important}
 body>main.wrap.purchase-full>.head{align-items:flex-start!important;padding:10px!important}
 body>main.wrap.purchase-full>.head h1{font-size:20px!important}
 body>main.wrap.purchase-full>.head .actions{width:100%!important}
 .purchase-form-panel{padding:8px!important}
 .purchase-form-panel #purchaseForm{padding:9px!important}
 .purchase-form-panel #purchaseForm>.grid{grid-template-columns:1fr!important;gap:12px!important;padding:10px!important}
 .purchase-form-panel .items tbody tr{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:10px!important;padding:10px!important}
 .purchase-form-panel .items tbody td{min-width:0!important}
 .purchase-form-panel .items tbody td:before{overflow-wrap:anywhere!important}
 .purchase-form-panel .sum{justify-content:space-between!important;font-size:13px!important}
}
@media(max-width:380px){.purchase-form-panel .items tbody tr{grid-template-columns:1fr!important}}

/* Purchase form panel: match the BillKendra Sky Blue surface theme */
.purchase-form-panel{background:#eaf5fb!important;border-color:#9fc5da!important;color:#17251c!important}
.purchase-form-panel .formhead{background:transparent!important}

/* Purchase Invoice main panel — BillKendra Sky Blue theme */
body>main.wrap.purchase-full>.panel{background:#eaf5fb!important;border:1px solid #9fc5da!important;border-radius:7px!important;color:#172b20!important;box-shadow:0 2px 8px #244b5b12!important}
</style>





<style id="bk-purchase-button-override-last">
/* Highest-priority final override: Purchase Invoice */
body>main.wrap.purchase-full .btn,
body>main.wrap.purchase-full .btn.primary,
body>main.wrap.purchase-full .btn.secondary,
body>main.wrap.purchase-full button.btn,
body>main.wrap.purchase-full a.btn,
body>main.wrap.purchase-full input.btn,
body>main.wrap:not(.purchase-full) .btn,
body>main.wrap:not(.purchase-full) .btn.primary,
body>main.wrap:not(.purchase-full) .btn.secondary,
body>main.wrap:not(.purchase-full) button.btn,
body>main.wrap:not(.purchase-full) a.btn,
body>main.wrap:not(.purchase-full) input.btn,
body>main.wrap #purchaseInvoiceTable .purchase-export-button,
body>main.wrap #purchaseInvoiceTable .print-purchase-invoice{
 background:#cfe7f4!important;background-color:#cfe7f4!important;background-image:none!important;
 border:1px solid #8fb9d1!important;color:#173447!important;
 border-radius:5px!important;font-weight:600!important;box-shadow:0 1px 2px #244b5b18!important;
}
body>main.wrap.purchase-full .btn:hover,
body>main.wrap.purchase-full .btn.primary:hover,
body>main.wrap.purchase-full .btn.secondary:hover,
body>main.wrap.purchase-full button.btn:hover,
body>main.wrap.purchase-full a.btn:hover,
body>main.wrap:not(.purchase-full) .btn:hover,
body>main.wrap:not(.purchase-full) .btn.primary:hover,
body>main.wrap:not(.purchase-full) .btn.secondary:hover,
body>main.wrap:not(.purchase-full) button.btn:hover,
body>main.wrap:not(.purchase-full) a.btn:hover,
body>main.wrap #purchaseInvoiceTable .purchase-export-button:hover,
body>main.wrap #purchaseInvoiceTable .print-purchase-invoice:hover{
 background:#b9dced!important;background-color:#b9dced!important;background-image:none!important;
 border-color:#76a9c4!important;color:#102d3d!important;
}
body>main.wrap .btn:focus-visible,body>main.wrap button.btn:focus-visible,
body>main.wrap a.btn:focus-visible,body>main.wrap input.btn:focus-visible{
 outline:3px solid #267da8!important;outline-offset:2px!important;
}
</style>
</body></html>
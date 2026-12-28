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
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase | BillKendra</title>
<style>
*{box-sizing:border-box}
html,body{min-height:100%;margin:0;background:#dceef7;color:#172b20;font:13px Tahoma,"Segoe UI",Arial,sans-serif}
.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto;color:#fff;text-decoration:none}
.nav{min-height:43px;background:#fff;border-bottom:1px solid #c9dce7;display:flex;align-items:stretch;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible}.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:43px;padding:0 13px;color:#344e5b;text-decoration:none;font-weight:700;border-bottom:2px solid transparent;white-space:nowrap}.nav>a:hover,.nav>.menu-group>.menu-parent:hover{background:#eff8fc;color:#176b91}.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{cursor:pointer}.nav .menu-parent .bi-chevron-down{font-size:10px}.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;background:#fff;border:1px solid #c9dce7;box-shadow:0 8px 20px #14251b20;padding:5px}.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}.nav .submenu a{display:flex;gap:9px;padding:10px 12px;color:#344e5b;text-decoration:none;font-size:12px}.nav .submenu a:hover,.nav .submenu a.active{background:#eff8fc;color:#176b91}
.wrap{width:100%;padding:14px}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px}.head h1{font-size:20px;margin:0 0 4px}.muted{font-size:11px;color:#526b78}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:32px;padding:6px 10px;border:1px solid #8fb9d1;border-radius:4px;background:#cfe7f4;color:#173447;font:700 11px Tahoma,Arial,sans-serif;text-decoration:none;cursor:pointer}.btn:hover{background:#b9dced}.primary{background:#cfe7f4;color:#173447}.secondary{background:#e4f1f8;color:#172b20}.panel{background:#eaf5fb;border:1px solid #9fc5da;border-radius:5px;padding:11px;margin-bottom:10px}.alert{padding:9px 11px;background:#e4f4e9;color:#174d2d;border:1px solid #a9d0b5;border-radius:4px;margin-bottom:10px}.alert.err{background:#fff0ed;border-color:#e4b7af;color:#8e261c}
.field{min-width:0}.field label{display:block;margin:0 0 4px;color:#172b20;font-size:11px;font-weight:700}.field input,.field select,.field textarea{width:100%;min-width:0;min-height:34px;padding:5px 7px;border:1px solid #8fb6ca;border-radius:3px;background:#fff;color:#111;font:12px Tahoma,Arial,sans-serif}.field textarea{min-height:70px}.field input:focus,.field select:focus,.field textarea:focus{outline:2px solid #267da8;outline-offset:1px}
.filters,.purchase-list-filters{display:grid;grid-template-columns:repeat(3,minmax(180px,320px));gap:10px}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px}
.tablewrap{width:100%;max-width:100%;overflow:auto}table{border-collapse:collapse;width:100%;min-width:900px}th,td{padding:8px;border-bottom:1px solid #dce8ee;text-align:left;font-size:11px}th{background:#dceef8;color:#344e5b;white-space:nowrap}.empty{text-align:center;padding:30px;color:#637987}
.formhead{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:0 0 9px;padding:7px 9px;background:#c5e2f1;border:1px solid #9fc5da;border-radius:4px}.formhead h2{margin:0;font-size:15px}
.purchase-full{position:relative;width:calc(100% - 24px);max-width:none;min-height:calc(100vh - 145px);height:auto;margin:0 12px;box-sizing:border-box;overflow:visible;padding:12px 16px 22px;background:#dceef7}.purchase-full>.head{padding:9px 12px;margin:0 0 10px;background:#c5e2f1;border:1px solid #9fc5da;border-radius:5px}.purchase-full>.head h1{margin:0;font-size:20px}
.purchase-form-panel{width:100%;min-height:0;margin:0;padding:10px;background:#eaf5fb;border:1px solid #9fc5da;border-radius:5px;overflow:visible}.purchase-form-panel #purchaseForm{width:100%;padding:9px;background:#eaf5fb;border:1px solid #b4d2e2;border-radius:4px}.purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:9px;margin:0 0 12px;padding:10px;background:#dceef8;border:1px solid #b4d2e2;border-radius:4px}
.purchase-items-hint{margin:0 0 8px;padding:7px 9px;background:#e2f1f8;border:1px solid #b4d2e2;border-radius:4px;color:#294653;font-size:11px}
.purchase-form-panel .tablewrap,.purchase-form-panel .purchase-items-scroll{width:100%;max-width:100%;overflow:visible}.purchase-form-panel .items{width:100%;min-width:0;table-layout:fixed;border-collapse:separate;border-spacing:0}.purchase-form-panel .items thead{display:none}.purchase-form-panel .items tbody{display:block;width:100%}.purchase-form-panel .items tbody tr{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,155px),1fr));gap:8px;margin:0 0 9px;padding:9px;background:#f5fbff;border:1px solid #a9cddd;border-radius:5px}.purchase-form-panel .items tbody td{display:flex;flex-direction:column;justify-content:flex-start;gap:4px;min-width:0;padding:0;border:0;color:#172b20;font-size:11px}.purchase-form-panel .items tbody td:before{content:attr(data-label)!important;display:block!important;color:#263f4d!important;font-size:10px!important;font-weight:700!important;line-height:1.25!important;min-height:13px!important}.purchase-form-panel .items input,.purchase-form-panel .items select{display:block;width:100%;min-width:0;max-width:100%;height:34px;padding:5px 6px;background:#fff;color:#111;border:1px solid #8fb6ca;border-radius:3px;font:12px Tahoma,Arial,sans-serif}.purchase-form-panel .items td.gstAmount,.purchase-form-panel .items td.amount,.purchase-form-panel .items td.profit,.purchase-form-panel .items td.tax-cell{justify-content:center;min-height:48px;padding:6px;background:#dceef8;border:1px solid #a9cddd;border-radius:4px;color:#172b20;font-weight:700}.purchase-form-panel .items td.tax-input{padding:7px;background:#f5fbff;border:1px solid #a9cddd;border-radius:4px}.purchase-form-panel .items td.tax-input input{min-height:38px}.purchase-form-panel .items .remove{min-width:34px;height:32px;padding:4px 10px;background:#fde2e0;border:1px solid #e4aaa5;color:#8b241e;font-size:16px}
.purchase-form-panel .sum,.purchase-form-panel .purchase-sticky-summary{display:flex;justify-content:flex-end;align-items:center;gap:8px 16px;flex-wrap:wrap;margin:10px 0;padding:9px;background:#dceef8;border:1px solid #a9cddd;border-radius:5px;color:#172b20;font-size:12px}.purchase-form-panel .sum b{font-size:14px}
.purchase-form-panel #bulkBox{background:#e2f1f8;border:1px solid #a9cddd;border-radius:5px}.purchase-form-panel #bulkBox textarea{min-height:85px;background:#fff;border:1px solid #8fb6ca}
.purchase-full i,.purchase-full .bi,.purchase-full svg{color:#000;fill:currentColor}
#purchaseInvoiceTable td .btn{display:inline-flex;background:#cfe7f4;color:#173447;border-color:#8fb9d1}#purchaseInvoiceTable td .btn:hover{background:#b9dced}
.invoice-search-wrap{display:flex;align-items:end;gap:10px;flex-wrap:wrap;margin-bottom:12px}.invoice-search-wrap .field input{height:36px}.purchase-sticky-summary{position:sticky;top:0;z-index:15}

/* Purchase Invoice cards: force a real grid layout across all screen sizes */
.purchase-invoice-grid{display:block!important;width:100%!important;max-width:100%!important;overflow:visible!important}
#purchaseInvoiceTable.purchase-invoice-cards{display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;border:0!important;border-collapse:separate!important;border-spacing:0!important}
#purchaseInvoiceTable.purchase-invoice-cards thead{display:none!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody{display:grid!important;grid-template-columns:repeat(auto-fit,minmax(min(100%,480px),1fr))!important;align-items:stretch!important;gap:12px!important;width:100%!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody tr{display:flex!important;flex-direction:column!important;align-self:stretch!important;width:100%!important;min-width:0!important;margin:0!important;padding:12px!important;background:#fff!important;border:1px solid #9fc5da!important;border-radius:8px!important;box-shadow:0 2px 7px #31576c20!important;overflow:hidden!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;width:100%!important;min-width:0!important;padding:8px 2px!important;border:0!important;border-bottom:1px solid #e1edf4!important;white-space:normal!important;overflow-wrap:anywhere!important;font-size:12px!important;text-align:left!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:before{content:attr(data-label)!important;display:block!important;flex:0 0 38%!important;color:#526b78!important;font-size:10px!important;font-weight:700!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td strong{color:#174b68!important;font-size:14px!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td.purchase-card-amount{font-size:15px!important;font-weight:800!important;color:#174b68!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:last-child{border-bottom:0!important}
#purchaseInvoiceTable.purchase-invoice-cards .btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;min-height:36px!important;max-width:100%!important;white-space:normal!important;text-align:center!important}
@media(max-width:760px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody{grid-template-columns:minmax(0,1fr)!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{padding:10px!important}
}
@media(max-width:420px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody td{align-items:flex-start!important;flex-direction:column!important;gap:5px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:before{flex:auto!important}
}
@media(max-width:900px){.purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.wrap{padding:10px}.filters,.purchase-list-filters{grid-template-columns:1fr}.nav{padding:0 6px}.nav>a,.nav>.menu-group>.menu-parent{padding:0 9px}.head{align-items:flex-start;flex-direction:column}.purchase-full{padding:8px}.purchase-form-panel{padding:7px}.purchase-form-panel #purchaseForm{padding:7px}.purchase-form-panel #purchaseForm>.grid{grid-template-columns:1fr;gap:8px;padding:8px}.purchase-form-panel .items tbody tr{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;padding:8px}.purchase-form-panel .sum{justify-content:space-between}.invoice-search-wrap{align-items:stretch}.invoice-search-wrap .field,.invoice-search-wrap .btn{width:100%}#purchaseInvoiceTable{min-width:0}#purchaseInvoiceTable.bk-mobile-cards{display:block;width:100%;border-collapse:separate}#purchaseInvoiceTable.bk-mobile-cards thead{display:none}#purchaseInvoiceTable.bk-mobile-cards tbody{display:block;width:100%}#purchaseInvoiceTable.bk-mobile-cards tbody tr{display:flex;flex-flow:row wrap;width:100%;margin:0 0 10px;padding:9px;border:1px solid #c9dce7;border-radius:7px;background:#fff}#purchaseInvoiceTable.bk-mobile-cards tbody td{display:flex;flex:0 0 100%;justify-content:space-between;gap:8px;width:100%;padding:7px 2px;border:0;border-bottom:1px solid #edf1ed;white-space:normal}#purchaseInvoiceTable.bk-mobile-cards tbody td:before{content:attr(data-label);flex:0 0 38%;font-size:10px;font-weight:700;color:#526b78}#purchaseInvoiceTable.bk-mobile-cards tbody td:nth-last-child(2),#purchaseInvoiceTable.bk-mobile-cards tbody td:last-child{flex:0 0 50%;max-width:50%;justify-content:center;border:0}#purchaseInvoiceTable.bk-mobile-cards tbody td:nth-last-child(2):before,#purchaseInvoiceTable.bk-mobile-cards tbody td:last-child:before{display:none}#purchaseInvoiceTable.bk-mobile-cards .btn{width:100%;min-height:34px}.row-export-options[hidden]{display:none!important}}
@media(max-width:620px){.purchase-form-panel .items tbody tr{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:380px){.purchase-form-panel .items tbody tr{grid-template-columns:1fr}}



/* Refined C# Soft Purchase Invoice layout */
body.purchase-entry-window .purchase-full>.head{background:linear-gradient(180deg,#f8fcff 0%,#c8e1f1 100%)!important}
body.purchase-entry-window .purchase-form-panel{padding:10px!important;background:#dcebf5!important}
body.purchase-entry-window .purchase-form-panel #purchaseForm{padding:12px!important;background:#eef6fc!important}
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(4,minmax(180px,1fr))!important;gap:10px!important;margin-bottom:14px!important;padding:12px!important}
body.purchase-entry-window .purchase-form-panel .field label{font-size:11px!important;font-weight:700!important;color:#25465d!important;margin-bottom:5px!important}
body.purchase-entry-window .purchase-form-panel .field input,body.purchase-entry-window .purchase-form-panel .field select{height:36px!important;min-height:36px!important;padding:6px 9px!important}
body.purchase-entry-window #purchaseForm>.grid+.purchase-products-toolbar{margin:0 0 9px!important}
body.purchase-entry-window .purchase-products-toolbar{display:flex!important;justify-content:space-between!important;align-items:center!important;gap:10px!important;flex-wrap:wrap!important;padding:9px 11px!important;background:linear-gradient(#f8fcff,#d5e9f5)!important;border:1px solid #9bb8cc!important;border-radius:2px!important}
body.purchase-entry-window .purchase-products-toolbar strong{font-size:14px!important;color:#183b53!important}
body.purchase-entry-window .purchase-products-toolbar .actions{display:flex;gap:7px;flex-wrap:wrap}
body.purchase-entry-window .purchase-form-panel .items tbody tr{grid-template-columns:repeat(auto-fit,minmax(145px,1fr))!important;gap:9px!important;margin:0 0 10px!important;padding:11px!important;background:#fff!important;border:1px solid #9bb8cc!important;border-radius:2px!important;box-shadow:0 1px 2px #29465a12!important}
body.purchase-entry-window .purchase-form-panel .items tbody td{gap:5px!important}
body.purchase-entry-window .purchase-form-panel .items tbody td:before{font-size:10px!important;color:#35566d!important;min-height:14px!important}
body.purchase-entry-window .purchase-form-panel .items input,body.purchase-entry-window .purchase-form-panel .items select{height:35px!important;min-height:35px!important;padding:6px 8px!important}
body.purchase-entry-window .purchase-form-panel .items td.gstAmount,body.purchase-entry-window .purchase-form-panel .items td.amount,body.purchase-entry-window .purchase-form-panel .items td.profit,body.purchase-entry-window .purchase-form-panel .items td.tax-cell{min-height:54px!important;padding:7px!important}
body.purchase-entry-window .purchase-form-actions{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:12px;padding:10px 12px;background:linear-gradient(#edf6fc,#cfe3f0);border:1px solid #8faec2;border-radius:2px;box-shadow:inset 0 1px #fff}
body.purchase-entry-window .purchase-form-actions .sum{flex:1;justify-content:flex-start;gap:10px 22px;margin:0;padding:0;background:transparent;border:0}
body.purchase-entry-window .purchase-form-actions .sum span{font-size:12px;color:#29465a;white-space:nowrap}
body.purchase-entry-window .purchase-form-actions .sum b{font-size:14px;color:#183b53}
body.purchase-entry-window .purchase-form-actions .sum .purchase-grand-total{padding:6px 10px;background:#fff;border:1px solid #8faec2;font-weight:700}
body.purchase-entry-window .purchase-form-actions>button{min-width:175px;min-height:38px!important;font-size:12px!important;background:linear-gradient(#e8f6ff,#a9d2e8)!important;border-color:#668fa9!important}
body.purchase-entry-window #bulkBox{margin:0 0 12px!important;padding:12px!important;background:#f8fcff!important;border:1px solid #9bb8cc!important;border-radius:2px!important}
body.purchase-entry-window #bulkBox textarea{font:12px Consolas,monospace!important}
body.purchase-entry-window .purchase-form-panel i,body.purchase-entry-window .purchase-form-panel .bi{color:#000!important}
@media(max-width:1000px){body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:620px){body.purchase-entry-window .purchase-full{padding:6px!important}body.purchase-entry-window .purchase-form-panel #purchaseForm{padding:7px!important}body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:1fr!important;padding:8px!important}body.purchase-entry-window .purchase-products-toolbar{align-items:flex-start!important;flex-direction:column!important}body.purchase-entry-window .purchase-form-actions{align-items:stretch;flex-direction:column}body.purchase-entry-window .purchase-form-actions .sum{justify-content:space-between}body.purchase-entry-window .purchase-form-actions>button{width:100%}}

/* Standalone C# Soft Purchase Entry Window */
body.purchase-entry-window{width:100%;min-width:320px;min-height:100vh;margin:0;padding:0;overflow-x:hidden;background:#d7e9f5!important;color:#172b3a!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
body.purchase-entry-window .purchase-full{display:block;width:100%!important;max-width:none!important;min-height:100vh!important;height:auto!important;margin:0!important;padding:10px 12px 18px!important;background:#d7e9f5!important;box-sizing:border-box!important}
body.purchase-entry-window .purchase-full>.head{position:sticky;top:0;z-index:30;min-height:46px;margin:0 0 9px!important;padding:7px 10px!important;background:linear-gradient(#f8fcff,#c9e2f2)!important;border:1px solid #789bb3!important;border-radius:2px!important;box-shadow:inset 0 1px #fff!important}
body.purchase-entry-window .purchase-full>.head h1{font:700 16px Tahoma,Arial,sans-serif!important;color:#18364b!important}
body.purchase-entry-window .purchase-form-panel{width:100%!important;min-height:calc(100vh - 76px)!important;margin:0!important;padding:8px!important;background:#e8f3fa!important;border:1px solid #789bb3!important;border-radius:2px!important;box-shadow:inset 0 1px #fff!important}
body.purchase-entry-window .purchase-form-panel #purchaseForm{width:100%!important;min-height:calc(100vh - 96px)!important;padding:9px!important;background:#edf6fc!important;border:1px solid #9bb8cc!important;border-radius:2px!important}
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{background:#dcebf5!important;border:1px solid #a6bfd0!important;border-radius:2px!important;padding:9px!important}
body.purchase-entry-window .purchase-form-panel .items tbody tr{background:#f8fcff!important;border:1px solid #9bb8cc!important;border-radius:2px!important;box-shadow:inset 0 1px #fff!important}
body.purchase-entry-window .field input,body.purchase-entry-window .field select,body.purchase-entry-window .field textarea,body.purchase-entry-window .purchase-form-panel .items input,body.purchase-entry-window .purchase-form-panel .items select{border:1px solid #829fb3!important;border-radius:2px!important;background:#fff!important;color:#172b3a!important;font:12px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px 2px #0000000d!important}
body.purchase-entry-window .btn{min-height:30px!important;padding:5px 10px!important;border:1px solid #789bb3!important;border-radius:2px!important;background:linear-gradient(#fff,#d7e9f5)!important;color:#18364b!important;font:700 11px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #fff!important}
body.purchase-entry-window .btn.primary{background:linear-gradient(#e6f5ff,#b9dced)!important;color:#123b55!important}
body.purchase-entry-window .btn:hover{filter:brightness(.97)}
body.purchase-entry-window .purchase-form-panel .items td.gstAmount,body.purchase-entry-window .purchase-form-panel .items td.amount,body.purchase-entry-window .purchase-form-panel .items td.profit,body.purchase-entry-window .purchase-form-panel .items td.tax-cell{border:1px solid #9bb8cc!important;border-radius:2px!important;background:#e1eef7!important}
body.purchase-entry-window .alert{border-radius:2px!important}
@media(max-width:760px){body.purchase-entry-window .purchase-full{padding:6px!important}body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:420px){body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:1fr!important}}

/* Compact supplier and invoice detail inputs */
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{
  grid-template-columns:repeat(7,minmax(105px,1fr))!important;
  gap:6px 8px!important;
  padding:7px!important;
  margin-bottom:9px!important;
}
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid .field label{
  margin-bottom:3px!important;
  font-size:10px!important;
  line-height:1.2!important;
}
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid .field input,
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid .field select{
  width:100%!important;
  height:28px!important;
  min-height:28px!important;
  padding:3px 6px!important;
  font-size:11px!important;
}
@media(max-width:1100px){
 body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(4,minmax(0,1fr))!important}
}
@media(max-width:760px){
 body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
}
@media(max-width:420px){
 body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{grid-template-columns:1fr!important}
}


/* Compact purchase product-row fields and totals */
body.purchase-entry-window .purchase-form-panel .items tbody tr{
  grid-template-columns:repeat(auto-fit,minmax(min(100%,125px),1fr))!important;
  gap:6px!important;
  margin-bottom:7px!important;
  padding:7px!important;
}
body.purchase-entry-window .purchase-form-panel .items tbody td{
  gap:3px!important;
}
body.purchase-entry-window .purchase-form-panel .items tbody td:before{
  font-size:9px!important;
  line-height:1.15!important;
  min-height:11px!important;
}
body.purchase-entry-window .purchase-form-panel .items input,
body.purchase-entry-window .purchase-form-panel .items select{
  height:27px!important;
  min-height:27px!important;
  padding:3px 5px!important;
  font-size:10px!important;
}
body.purchase-entry-window .purchase-form-panel .items td.gstAmount,
body.purchase-entry-window .purchase-form-panel .items td.amount,
body.purchase-entry-window .purchase-form-panel .items td.profit,
body.purchase-entry-window .purchase-form-panel .items td.tax-cell{
  min-height:39px!important;
  padding:5px!important;
  font-size:10px!important;
}
body.purchase-entry-window .purchase-form-panel .items .remove{
  min-width:28px!important;
  height:27px!important;
  min-height:27px!important;
  padding:2px 7px!important;
}


/* Extra-compact purchase product entry rows */
body.purchase-entry-window .purchase-form-panel .items tbody tr{
  grid-template-columns:repeat(auto-fit,minmax(min(100%,105px),1fr))!important;
  gap:4px!important;
  margin-bottom:5px!important;
  padding:5px!important;
}
body.purchase-entry-window .purchase-form-panel .items tbody td{gap:2px!important}
body.purchase-entry-window .purchase-form-panel .items tbody td:before{
  font-size:8px!important;line-height:1.05!important;min-height:9px!important;
}
body.purchase-entry-window .purchase-form-panel .items input,
body.purchase-entry-window .purchase-form-panel .items select{
  height:23px!important;min-height:23px!important;padding:2px 4px!important;font-size:9px!important;
}
body.purchase-entry-window .purchase-form-panel .items td.gstAmount,
body.purchase-entry-window .purchase-form-panel .items td.amount,
body.purchase-entry-window .purchase-form-panel .items td.profit,
body.purchase-entry-window .purchase-form-panel .items td.tax-cell{
  min-height:30px!important;padding:3px!important;font-size:9px!important;
}
body.purchase-entry-window .purchase-form-panel .items .remove{
  min-width:23px!important;width:23px!important;height:23px!important;min-height:23px!important;padding:0!important;font-size:13px!important;
}


/* Classic C# desktop register table */
body.purchase-entry-window #purchaseInvoiceTable{
  width:100%!important;min-width:1120px!important;border-collapse:collapse!important;
  table-layout:auto!important;background:#fff!important;border:1px solid #789bb3!important;
  font:11px Tahoma,"Segoe UI",Arial,sans-serif!important;
}
body.purchase-entry-window #purchaseInvoiceTable thead{display:table-header-group!important}
body.purchase-entry-window #purchaseInvoiceTable tbody{display:table-row-group!important}
body.purchase-entry-window #purchaseInvoiceTable tr{display:table-row!important;background:#fff!important}
body.purchase-entry-window #purchaseInvoiceTable th{
  padding:6px 7px!important;background:linear-gradient(#f7fbff,#c8deed)!important;
  color:#18364b!important;border:1px solid #9bb8cc!important;
  font:700 10px Tahoma,Arial,sans-serif!important;white-space:nowrap!important;
}
body.purchase-entry-window #purchaseInvoiceTable td{
  display:table-cell!important;padding:5px 7px!important;
  border:1px solid #d0dce5!important;background:#fff!important;
  color:#172b3a!important;font:10px Tahoma,Arial,sans-serif!important;
  vertical-align:middle!important;white-space:nowrap!important;
}
body.purchase-entry-window #purchaseInvoiceTable tbody tr:nth-child(even) td{background:#f1f7fb!important}
body.purchase-entry-window #purchaseInvoiceTable tbody tr:hover td{background:#e3f1fa!important}
body.purchase-entry-window #purchaseInvoiceTable td strong{font-size:10px!important;color:#163b55!important}
body.purchase-entry-window #purchaseInvoiceTable td .btn{
  min-height:25px!important;padding:3px 6px!important;font-size:9px!important;
  white-space:nowrap!important;border-radius:2px!important;
}
body.purchase-entry-window .purchase-list-filters{
  gap:7px!important;padding:7px!important;background:#e8f3fa!important;
  border:1px solid #9bb8cc!important;
}
body.purchase-entry-window .purchase-list-filters .field label{font-size:10px!important}
body.purchase-entry-window .purchase-list-filters .field input,
body.purchase-entry-window .purchase-list-filters .field select{
  height:27px!important;min-height:27px!important;padding:3px 6px!important;font-size:10px!important;
}
@media(max-width:760px){
 body.purchase-entry-window #purchaseInvoiceTable{min-width:1120px!important}
 body.purchase-entry-window #purchaseInvoiceTable thead{display:table-header-group!important}
 body.purchase-entry-window #purchaseInvoiceTable tbody{display:table-row-group!important}
 body.purchase-entry-window #purchaseInvoiceTable tr{display:table-row!important}
 body.purchase-entry-window #purchaseInvoiceTable td{display:table-cell!important}
}


/* Purchase register: Excel-like grid, readable text, compact action buttons */
#purchaseInvoiceTable{
  display:table!important;width:100%!important;min-width:1180px!important;
  table-layout:auto!important;border-collapse:collapse!important;
  border:1px solid #789bb3!important;background:#fff!important;
  font:12px Tahoma,"Segoe UI",Arial,sans-serif!important;
}
#purchaseInvoiceTable thead{display:table-header-group!important}
#purchaseInvoiceTable tbody{display:table-row-group!important}
#purchaseInvoiceTable tr{display:table-row!important}
#purchaseInvoiceTable th{
  display:table-cell!important;padding:8px 9px!important;
  background:linear-gradient(#f5faff,#c8deed)!important;
  color:#18364b!important;border:1px solid #8faec2!important;
  font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important;
  text-align:left!important;white-space:nowrap!important;
}
#purchaseInvoiceTable td{
  display:table-cell!important;padding:8px 9px!important;
  background:#fff!important;color:#172b3a!important;
  border:1px solid #c3d2dd!important;
  font:12px Tahoma,"Segoe UI",Arial,sans-serif!important;
  vertical-align:middle!important;white-space:nowrap!important;
}
#purchaseInvoiceTable tbody tr:nth-child(even) td{background:#f1f6fa!important}
#purchaseInvoiceTable tbody tr:hover td{background:#e4f1fa!important}
#purchaseInvoiceTable td strong{font-size:12px!important;color:#163b55!important}
#purchaseInvoiceTable td .btn{
  display:inline-flex!important;min-height:23px!important;height:23px!important;
  padding:2px 6px!important;margin:0!important;
  font:700 9px Tahoma,Arial,sans-serif!important;
  line-height:1!important;border-radius:2px!important;
  white-space:nowrap!important;box-shadow:none!important;
}
#purchaseInvoiceTable td .btn i{font-size:10px!important}
@media(max-width:760px){
 #purchaseInvoiceTable{min-width:1180px!important}
 #purchaseInvoiceTable thead{display:table-header-group!important}
 #purchaseInvoiceTable tbody{display:table-row-group!important}
 #purchaseInvoiceTable tr{display:table-row!important}
 #purchaseInvoiceTable th,#purchaseInvoiceTable td{display:table-cell!important}
}


/* Full-page Purchase Invoice register */
body.purchase-register-window{min-height:100vh;background:#d7e9f5!important;color:#172b3a!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
body.purchase-register-window .purchase-register-full{
 width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;
 margin:0!important;padding:12px 14px 24px!important;box-sizing:border-box!important;
 background:#d7e9f5!important;
}
body.purchase-register-window .purchase-register-full>.head{
 min-height:48px;margin:0 0 10px!important;padding:8px 12px!important;
 background:linear-gradient(#f8fcff,#c9e2f2)!important;border:1px solid #789bb3!important;
 border-radius:2px!important;box-shadow:inset 0 1px #fff!important;
}
body.purchase-register-window .purchase-register-full>.head h1{
 margin:0!important;font:700 18px Tahoma,Arial,sans-serif!important;color:#18364b!important;
}
body.purchase-register-window .purchase-register-full>.head .btn{
 min-height:28px!important;padding:4px 10px!important;font-size:10px!important;
}
body.purchase-register-window .purchase-register-full>.panel{
 width:100%!important;margin:0 0 10px!important;padding:10px!important;
 background:#e8f3fa!important;border:1px solid #789bb3!important;border-radius:2px!important;
 box-shadow:inset 0 1px #fff!important;
}
body.purchase-register-window .purchase-list-filters{
 display:grid!important;grid-template-columns:repeat(3,minmax(180px,1fr))!important;
 gap:10px!important;padding:2px!important;
}
body.purchase-register-window .purchase-list-filters .field label,
body.purchase-register-window .invoice-search-wrap .field label{
 margin-bottom:4px!important;font:700 11px Tahoma,Arial,sans-serif!important;color:#25465d!important;
}
body.purchase-register-window .purchase-list-filters .field select,
body.purchase-register-window .invoice-search-wrap .field input{
 width:100%!important;height:32px!important;min-height:32px!important;
 padding:5px 8px!important;border:1px solid #829fb3!important;border-radius:2px!important;
 background:#fff!important;color:#172b3a!important;font:12px Tahoma,Arial,sans-serif!important;
}
body.purchase-register-window .invoice-search-wrap{
 display:flex!important;align-items:end!important;gap:8px!important;margin:0 0 10px!important;
}
body.purchase-register-window .invoice-search-wrap .field{width:min(100%,460px)!important}
body.purchase-register-window .invoice-search-wrap .btn{
 min-height:27px!important;height:27px!important;padding:3px 9px!important;font-size:10px!important;
}
body.purchase-register-window .purchase-register-full .tablewrap{
 width:100%!important;max-width:100%!important;overflow:auto!important;
 border:1px solid #789bb3!important;background:#fff!important;
}
body.purchase-register-window #purchaseInvoiceTable{
 width:100%!important;min-width:1180px!important;table-layout:auto!important;
 border-collapse:collapse!important;border:0!important;background:#fff!important;
 font:12px Tahoma,"Segoe UI",Arial,sans-serif!important;
}
body.purchase-register-window #purchaseInvoiceTable th{
 padding:9px 10px!important;background:linear-gradient(#f5faff,#c8deed)!important;
 color:#18364b!important;border:1px solid #8faec2!important;
 font:700 12px Tahoma,Arial,sans-serif!important;white-space:nowrap!important;
}
body.purchase-register-window #purchaseInvoiceTable td{
 padding:9px 10px!important;background:#fff!important;color:#172b3a!important;
 border:1px solid #c3d2dd!important;font:12px Tahoma,Arial,sans-serif!important;
 vertical-align:middle!important;white-space:nowrap!important;
}
body.purchase-register-window #purchaseInvoiceTable tbody tr:nth-child(even) td{background:#f1f6fa!important}
body.purchase-register-window #purchaseInvoiceTable tbody tr:hover td{background:#e4f1fa!important}
body.purchase-register-window #purchaseInvoiceTable td strong{font-size:12px!important;color:#163b55!important}
body.purchase-register-window #purchaseInvoiceTable td .btn{
 min-height:24px!important;height:24px!important;padding:2px 7px!important;
 font:700 9px Tahoma,Arial,sans-serif!important;line-height:1!important;
 border-radius:2px!important;white-space:nowrap!important;
}
body.purchase-register-window .purchase-register-full .empty{
 min-height:180px;display:flex;align-items:center;justify-content:center;
 background:#fff;border:1px solid #c3d2dd;color:#526b78;font-size:13px;
}
@media(max-width:760px){
 body.purchase-register-window .purchase-register-full{padding:8px!important}
 body.purchase-register-window .purchase-list-filters{grid-template-columns:1fr!important}
 body.purchase-register-window .invoice-search-wrap{align-items:stretch!important;flex-direction:column!important}
 body.purchase-register-window .invoice-search-wrap .field{width:100%!important}
 body.purchase-register-window .invoice-search-wrap .btn{width:max-content!important}
 body.purchase-register-window #purchaseInvoiceTable{min-width:1180px!important}
}


/* Add Purchase Invoice — larger, clearer typography and controls */
body.purchase-entry-window .purchase-full>.head{min-height:54px!important;padding:10px 14px!important}
body.purchase-entry-window .purchase-full>.head h1{font-size:22px!important;line-height:1.3!important}
body.purchase-entry-window .purchase-full>.head .btn,
body.purchase-entry-window .purchase-full>.head a{font-size:14px!important;min-height:38px!important;padding:8px 13px!important}
body.purchase-entry-window .purchase-form-panel{padding:12px!important}
body.purchase-entry-window .purchase-form-panel #purchaseForm{padding:13px!important}
body.purchase-entry-window .purchase-form-panel #purchaseForm>.grid{gap:13px!important;padding:14px!important;margin-bottom:15px!important}
body.purchase-entry-window .purchase-form-panel .field label{font-size:14px!important;line-height:1.35!important;margin-bottom:7px!important}
body.purchase-entry-window .purchase-form-panel .field input,
body.purchase-entry-window .purchase-form-panel .field select,
body.purchase-entry-window .purchase-form-panel .field textarea{height:44px!important;min-height:44px!important;padding:8px 11px!important;font:15px Tahoma,Arial,sans-serif!important}
body.purchase-entry-window .purchase-products-toolbar{min-height:54px!important;padding:11px 14px!important}
body.purchase-entry-window .purchase-products-toolbar strong{font-size:18px!important}
body.purchase-entry-window .purchase-products-toolbar .btn{min-height:39px!important;padding:8px 13px!important;font-size:14px!important}
body.purchase-entry-window .purchase-form-panel .items tbody tr{grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr))!important;gap:11px!important;padding:13px!important;margin-bottom:12px!important}
body.purchase-entry-window .purchase-form-panel .items tbody td{gap:6px!important;font-size:14px!important}
body.purchase-entry-window .purchase-form-panel .items tbody td:before{font-size:13px!important;line-height:1.35!important;min-height:18px!important}
body.purchase-entry-window .purchase-form-panel .items input,
body.purchase-entry-window .purchase-form-panel .items select{height:44px!important;min-height:44px!important;padding:8px 10px!important;font:15px Tahoma,Arial,sans-serif!important}
body.purchase-entry-window .purchase-form-panel .items td.gstAmount,
body.purchase-entry-window .purchase-form-panel .items td.amount,
body.purchase-entry-window .purchase-form-panel .items td.profit,
body.purchase-entry-window .purchase-form-panel .items td.tax-cell{min-height:54px!important;padding:9px!important;font-size:15px!important}
body.purchase-entry-window .purchase-form-panel .items .remove{min-width:40px!important;height:40px!important;font-size:20px!important}
body.purchase-entry-window #bulkBox{padding:14px!important}
body.purchase-entry-window #bulkBox>div{font-size:14px!important}
body.purchase-entry-window #bulkBox textarea{font:14px Consolas,monospace!important}
body.purchase-entry-window .purchase-form-actions{min-height:66px!important;padding:13px 15px!important}
body.purchase-entry-window .purchase-form-actions .sum{gap:12px 25px!important}
body.purchase-entry-window .purchase-form-actions .sum span{font-size:15px!important}
body.purchase-entry-window .purchase-form-actions .sum b{font-size:18px!important}
body.purchase-entry-window .purchase-form-actions .sum .purchase-grand-total{padding:8px 12px!important}
body.purchase-entry-window .purchase-form-actions>button{min-width:200px!important;min-height:48px!important;font-size:16px!important}
@media(max-width:620px){
 body.purchase-entry-window .purchase-form-panel .items tbody tr{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 body.purchase-entry-window .purchase-form-panel .items tbody td:before{font-size:12px!important}
 body.purchase-entry-window .purchase-form-panel .items input,
 body.purchase-entry-window .purchase-form-panel .items select{font-size:14px!important}
}

/* Purchase register cards: clear hierarchy and grouped actions */
#purchaseInvoiceTable.purchase-invoice-cards{
 display:block!important;width:100%!important;min-width:0!important;
 border:0!important;border-collapse:separate!important;background:transparent!important;
}
#purchaseInvoiceTable.purchase-invoice-cards thead{display:none!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody{
 display:grid!important;grid-template-columns:repeat(auto-fit,minmax(min(100%,440px),1fr))!important;
 gap:14px!important;width:100%!important;align-items:stretch!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody tr{
 display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;
 grid-template-areas:
  "invoice invoice invoice amount"
  "supplier supplier supplier supplier"
  "date suppdate suppno suppno"
  "products excel csv print"!important;
 gap:0 12px!important;width:100%!important;min-width:0!important;
 margin:0!important;padding:15px!important;background:#fff!important;
 border:1px solid #b7d1df!important;border-radius:12px!important;
 box-shadow:0 4px 14px rgba(31,70,91,.09)!important;overflow:hidden!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td{
 display:flex!important;flex-direction:column!important;align-items:flex-start!important;
 justify-content:center!important;gap:5px!important;min-width:0!important;width:auto!important;
 padding:10px 3px!important;margin:0!important;background:transparent!important;
 border:0!important;border-bottom:1px solid #e7eff4!important;
 color:#243d4b!important;font:12px/1.4 Tahoma,"Segoe UI",Arial,sans-serif!important;
 white-space:normal!important;overflow-wrap:anywhere!important;text-align:left!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:before{
 content:attr(data-label)!important;display:block!important;flex:none!important;
 color:#718795!important;font-size:10px!important;font-weight:700!important;
 line-height:1.2!important;text-transform:uppercase!important;letter-spacing:.35px!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(1){grid-area:date}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2){grid-area:invoice;padding-top:2px!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{
 color:#174f70!important;font-size:17px!important;font-weight:800!important;line-height:1.25!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(3){grid-area:suppdate}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(4){grid-area:suppno}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(5){
 grid-area:supplier;background:#f0f7fb!important;border:1px solid #e0edf4!important;
 border-radius:7px!important;padding:10px!important;margin:5px 0!important;
 color:#173e55!important;font-size:14px!important;font-weight:700!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(5):before{color:#637e8d!important}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(6){
 grid-area:amount;align-items:flex-end!important;text-align:right!important;
 border-bottom:0!important;padding-top:2px!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td.purchase-card-amount{
 color:#12633f!important;font-size:18px!important;font-weight:800!important;
}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(7){grid-area:products}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(8){grid-area:excel}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(9){grid-area:csv}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(10){grid-area:print}
#purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7){
 border:0!important;padding:10px 2px 0!important;align-items:stretch!important;
}
#purchaseInvoiceTable.purchase-invoice-cards .btn{
 display:flex!important;width:100%!important;min-width:0!important;max-width:100%!important;
 min-height:38px!important;height:auto!important;padding:8px 5px!important;
 border:1px solid #b4cedd!important;border-radius:7px!important;
 background:#edf6fb!important;color:#21465b!important;
 font:700 11px/1.2 Tahoma,"Segoe UI",Arial,sans-serif!important;
 white-space:normal!important;text-align:center!important;box-shadow:none!important;
}
#purchaseInvoiceTable.purchase-invoice-cards td:nth-child(7) .btn,
#purchaseInvoiceTable.purchase-invoice-cards td:nth-child(10) .btn{
 background:#dceef8!important;border-color:#9fc5da!important;color:#174b68!important;
}
#purchaseInvoiceTable.purchase-invoice-cards .btn:hover{background:#d6eaf5!important}
@media(max-width:760px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody{grid-template-columns:minmax(0,1fr)!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{
  grid-template-columns:repeat(2,minmax(0,1fr))!important;
  grid-template-areas:
   "invoice amount"
   "supplier supplier"
   "date suppdate"
   "suppno suppno"
   "products excel"
   "csv print"!important;
  gap:0 10px!important;padding:12px!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(6){align-items:flex-end!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7){padding-top:8px!important}
}
@media(max-width:380px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{padding:9px!important;gap:0 7px!important}
 #purchaseInvoiceTable.purchase-invoice-cards .btn{font-size:10px!important;padding:7px 3px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{font-size:14px!important}
}


/* Final mobile layout for Purchase Invoice register */
.purchase-invoice-grid{width:100%!important;max-width:100%!important;overflow-x:hidden!important}
#purchaseInvoiceTable.purchase-invoice-cards{table-layout:fixed!important}
@media(max-width:760px){
 .purchase-invoice-grid{padding:0!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:10px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{
  display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;
  grid-template-areas:"invoice amount" "supplier supplier" "date suppdate" "suppno suppno" "products excel" "csv print"!important;
  width:100%!important;max-width:100%!important;min-width:0!important;box-sizing:border-box!important;
  padding:11px!important;gap:0 9px!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td{min-width:0!important;max-width:100%!important;overflow-wrap:anywhere!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{overflow-wrap:anywhere!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7){min-width:0!important;padding:8px 0 0!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7) .btn{
  width:100%!important;min-height:42px!important;padding:7px 4px!important;
  font-size:10px!important;line-height:1.2!important;overflow-wrap:anywhere!important;
 }
 .invoice-search-wrap{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:8px!important}
 .invoice-search-wrap .field,.invoice-search-wrap .btn{width:100%!important;max-width:none!important}
}
@media(max-width:380px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{padding:9px!important;gap:0 6px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td{font-size:11px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:before{font-size:9px!important;letter-spacing:0!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{font-size:13px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7) .btn{font-size:9px!important;min-height:40px!important}
}


/* Polished responsive Purchase Invoice cards */
#purchaseInvoiceTable.purchase-invoice-cards tbody tr{position:relative!important}
@media(max-width:760px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{
  position:relative!important;isolation:isolate!important;
  background:linear-gradient(180deg,#ffffff 0%,#fbfdff 100%)!important;
  border:1px solid #c9dce8!important;border-radius:13px!important;
  box-shadow:0 3px 12px rgba(35,76,99,.08)!important;
  padding:13px!important;row-gap:0!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr:before{
  content:"";position:absolute;z-index:-1;left:0;top:0;bottom:0;width:4px;
  background:linear-gradient(180deg,#3c8db5,#9cc9df)!important;border-radius:13px 0 0 13px;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td{
  display:flex!important;flex-direction:column!important;align-items:flex-start!important;
  justify-content:center!important;gap:4px!important;padding:9px 7px!important;
  border-bottom:1px solid #edf2f6!important;background:transparent!important;
  font-size:12px!important;line-height:1.35!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:before{
  font-size:9px!important;line-height:1.2!important;letter-spacing:.45px!important;
  color:#758b99!important;font-weight:800!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2){padding-left:7px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{
  font-size:16px!important;color:#174f70!important;letter-spacing:.15px!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(6){
  justify-content:center!important;align-items:flex-end!important;text-align:right!important;
  background:#edf7f1!important;border:1px solid #d6eadf!important;
  border-radius:9px!important;margin:4px 0!important;padding:8px!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(6):before{align-self:flex-end!important;color:#557b66!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td.purchase-card-amount{
  color:#17633f!important;font-size:16px!important;font-weight:800!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(5){
  margin:5px 0!important;padding:10px 11px!important;
  background:#f0f7fb!important;border:1px solid #e0edf4!important;
  border-radius:9px!important;font-size:13px!important;font-weight:700!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(5):before{font-size:9px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(1),
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(3),
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(4){min-height:56px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(4){border-bottom:0!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7){
  border:0!important;padding:8px 3px 0!important;align-items:stretch!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7) .btn{
  min-height:43px!important;border-radius:8px!important;
  font-size:10px!important;font-weight:800!important;letter-spacing:.05px!important;
  box-shadow:0 1px 2px rgba(24,62,83,.06)!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(7) .btn,
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(10) .btn{
  background:#e3f1f8!important;border-color:#b2d0e0!important;
 }
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(8) .btn,
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(9) .btn{
  background:#f5f9fc!important;
 }
}
@media(max-width:380px){
 #purchaseInvoiceTable.purchase-invoice-cards tbody tr{padding:10px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td{padding:8px 5px!important;font-size:11px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{font-size:14px!important}
 #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7) .btn{font-size:9px!important;padding:6px 2px!important}
}


/* Final responsive layout for Purchase Invoice register */
body.purchase-register-window{overflow-x:hidden!important}
body.purchase-register-window .purchase-register-full{width:100%!important;max-width:100%!important;min-width:0!important;margin:0!important;padding:12px!important;box-sizing:border-box!important}
body.purchase-register-window .purchase-register-full>.head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;flex-wrap:wrap!important}
body.purchase-register-window .purchase-register-full>.head>div{min-width:0!important}
body.purchase-register-window .purchase-register-full>.head h1{font-size:clamp(17px,2.2vw,22px)!important}
body.purchase-register-window .purchase-register-full>.head .actions{display:flex!important;flex-wrap:wrap!important}
body.purchase-register-window .purchase-register-full>.panel{width:100%!important;max-width:100%!important;min-width:0!important;padding:12px!important;overflow:visible!important}
body.purchase-register-window .purchase-list-filters{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:12px!important;width:100%!important}
body.purchase-register-window .purchase-list-filters .field{width:100%!important;min-width:0!important}
body.purchase-register-window .invoice-search-wrap{display:flex!important;align-items:flex-end!important;gap:10px!important;flex-wrap:wrap!important}
body.purchase-register-window .invoice-search-wrap .field{flex:1 1 240px!important;width:auto!important;min-width:0!important}
body.purchase-register-window .invoice-search-wrap input{width:100%!important;min-width:0!important}
body.purchase-register-window .purchase-invoice-grid{display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;overflow:visible!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards{display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;table-layout:fixed!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards thead{display:none!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important;width:100%!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody tr{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:0 12px!important;width:100%!important;min-width:0!important;margin:0!important;padding:13px!important;border:1px solid #c5dbe8!important;border-radius:12px!important;background:#fff!important;box-shadow:0 3px 12px rgba(25,65,87,.08)!important;overflow:hidden!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td{display:flex!important;flex-direction:column!important;align-items:flex-start!important;justify-content:center!important;gap:4px!important;width:auto!important;min-width:0!important;max-width:100%!important;padding:9px 7px!important;border:0!important;border-bottom:1px solid #edf2f6!important;white-space:normal!important;overflow-wrap:anywhere!important;text-align:left!important;font-size:12px!important;line-height:1.35!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:before{content:attr(data-label)!important;display:block!important;flex:none!important;color:#718695!important;font-size:9px!important;font-weight:800!important;letter-spacing:.35px!important;line-height:1.25!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2){grid-column:1/-1!important;order:-3!important;background:#f1f8fc!important;border-radius:8px!important;padding:11px!important;margin-bottom:5px!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(2) strong{font-size:16px!important;color:#174f70!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(5){grid-column:1/-1!important;background:#f5f9fc!important;border-radius:8px!important;margin:5px 0!important;padding:10px!important;font-weight:700!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(6){grid-column:1/-1!important;align-items:flex-end!important;background:#edf7f1!important;border:1px solid #d6eadf!important;border-radius:8px!important;margin:4px 0 7px!important;padding:10px!important;color:#17633f!important;font-size:16px!important;font-weight:800!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(6):before{align-self:flex-end!important;color:#557b66!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7){display:flex!important;grid-column:auto!important;align-items:stretch!important;padding:7px 2px 0!important;border:0!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7) .btn{display:flex!important;width:100%!important;max-width:100%!important;min-width:0!important;min-height:42px!important;padding:7px 5px!important;white-space:normal!important;overflow-wrap:anywhere!important;text-align:center!important;justify-content:center!important;border-radius:8px!important;font-size:10px!important;line-height:1.25!important}
body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7):before{display:none!important}
@media(max-width:900px){
 body.purchase-register-window .purchase-list-filters{grid-template-columns:repeat(2,minmax(0,1fr))!important}
}
@media(max-width:620px){
 body.purchase-register-window .purchase-register-full{padding:8px!important}
 body.purchase-register-window .purchase-register-full>.head{align-items:stretch!important;flex-direction:column!important}
 body.purchase-register-window .purchase-register-full>.head .actions,
 body.purchase-register-window .purchase-register-full>.head .actions .btn{width:100%!important}
 body.purchase-register-window .purchase-register-full>.panel{padding:9px!important}
 body.purchase-register-window .purchase-list-filters{grid-template-columns:minmax(0,1fr)!important;gap:9px!important}
 body.purchase-register-window .invoice-search-wrap{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:8px!important}
 body.purchase-register-window .invoice-search-wrap .field,
 body.purchase-register-window .invoice-search-wrap .btn{width:100%!important;max-width:none!important}
 body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody{grid-template-columns:minmax(0,1fr)!important;gap:10px!important}
 body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody tr{grid-template-columns:repeat(2,minmax(0,1fr))!important;padding:11px!important;gap:0 9px!important}
}
@media(max-width:360px){
 body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody tr{padding:8px!important;gap:0 6px!important}
 body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td{padding:8px 5px!important;font-size:11px!important}
 body.purchase-register-window #purchaseInvoiceTable.purchase-invoice-cards tbody td:nth-child(n+7) .btn{font-size:9px!important;min-height:44px!important}
}

</style><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">    <link rel="stylesheet" href="/assets/css/responsive.css?v=4">



</head><body class="<?=$show?'purchase-entry-window':'purchase-register-window'?>"><?php if(!$show):?><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><a class="right" href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header><?php require __DIR__.'/includes/main-nav.php'; ?><?php endif;?>
<main class="wrap <?=$show?'purchase-full':'purchase-register-full'?>"><div class="head"><div><h1><?=$show?'Add Purchase Invoice':'Purchase Invoice'?></h1></div><div class="actions"><?php if(!$show):?><a class="btn primary" href="/purchase.php?add=1&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-plus-lg"></i> Add Purchase</a><?php else:?><a class="btn secondary" href="/purchase.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-arrow-left"></i> Back to Purchase Invoice</a><?php endif;?></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<?php if($show):?><section class="panel purchase-form-panel">
<form method="post" id="purchaseForm"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>">
<div class="grid"><div class="field"><label>GST Type *</label><select name="tax_type"><option value="intra" selected>Intra-state · CGST + SGST</option><option value="inter">Inter-state · IGST</option></select></div><div class="field"><label>Supplier *</label><select name="supplier_id" required><option value="">Select Supplier</option><?php foreach($suppliers as $s):?><option value="<?=(int)$s['id']?>" <?=((int)($_POST['supplier_id']??0)===(int)$s['id']?'selected':'')?>><?=bk_e($s['supplier_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Supplier Invoice Date *</label><input type="date" name="supplier_invoice_date" required value="<?=bk_e($_POST['supplier_invoice_date']??date('Y-m-d'))?>"></div><div class="field"><label>Supplier Invoice Number *</label><input name="supplier_invoice_no" required maxlength="100" value="<?=bk_e($_POST['supplier_invoice_no']??'')?>"></div><div class="field"><label>Our Invoice Date</label><input type="date" value="<?=bk_e(date('Y-m-d'))?>" readonly></div><div class="field"><label>Our Invoice Number</label><input value="Auto-generated after saving" readonly></div><div class="field"><label>Notes</label><input name="notes" value="<?=bk_e($_POST['notes']??'')?>"></div></div>
<div class="purchase-products-toolbar"><strong><i class="bi bi-box-seam"></i> Purchase Products</strong><div class="actions"><button type="button" class="btn secondary" id="bulkToggle">Bulk Add from Excel</button><button type="button" class="btn secondary" id="downloadPurchaseDemo"><i class="bi bi-download"></i> Download Demo Excel</button><button type="button" class="btn secondary" id="addRow">+ Add Single Product</button></div></div><div id="bulkBox" style="display:none;background:#f7faf7;border:1px solid #dce4dd;border-radius:6px;padding:12px;margin-bottom:12px"><div style="font-weight:700;margin-bottom:6px">Paste multiple product rows from Excel</div><div class="muted" style="margin-bottom:8px">Paste Excel rows or choose a CSV file. Import columns follow the columns currently saved in Settings, from left to right. Hidden columns are skipped. Keep Product Name visible.</div><textarea id="bulkData" rows="5" style="width:100%;padding:10px;border:1px solid #dce4dd;border-radius:5px;font:12px monospace" placeholder="Paste Excel rows here in saved visible-column order."></textarea><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px"><button type="button" class="btn secondary" id="downloadPurchaseDemo"><i class="bi bi-download"></i> Download Demo Excel</button><label class="btn secondary" for="csvFile"><i class="bi bi-file-earmark-excel"></i> Choose Excel / CSV</label><input type="file" id="csvFile" accept=".xlsx,.xls,.csv,.txt,.tsv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv,text/tab-separated-values" style="max-width:280px"><span class="muted">Supports .xlsx, .xls and .csv files</span></div><div style="display:flex;gap:8px;margin-top:8px"><button type="button" class="btn primary" id="importBulk">Add All Rows</button><button type="button" class="btn secondary" id="cancelBulk">Cancel</button></div></div><div class="tablewrap purchase-items-scroll"><table class="items"><thead><tr><th>Product Name *</th><th>SKU</th><th>Barcode</th><th>HSN</th><th>Category</th><th>Brand</th><th>Color</th><th>Size</th><th>Unit</th><th>Qty</th><th>Purchase Rate (before GST)</th><th>Sale Rate</th><th>GST %</th><th>MRP</th><?php foreach($extraFields as $ef):?><th><?=bk_e($ef[1])?></th><?php endforeach;?><th>Description</th><th>Image URL</th><th>Tags</th><th>Minimum Stock</th><th>Reorder Level</th><th>Opening Stock</th><th>Rack / Shelf</th><th>Fabric</th><th>Pattern</th><th>Fit</th><th>Gender</th><th>Season</th><th>Design No.</th><th>Wholesale Rate</th><th>Discount %</th><th>Style No.</th><th>Less: Discount (₹)</th><th>CGST %</th><th>CGST Amount (₹)</th><th>SGST %</th><th>SGST Amount (₹)</th><th>IGST %</th><th>IGST Amount (₹)</th><th>Net Amount (Auto)</th><th>Est. Profit (Auto)</th><th></th></tr></thead><tbody id="itemRows"></tbody></table></div><div class="purchase-form-actions"><div class="sum"><span>Subtotal: ₹<b id="subTotal">0.00</b></span><span>GST: ₹<b id="taxTotal">0.00</b></span><span class="purchase-grand-total">Total: ₹<b id="grandTotal">0.00</b></span></div><button type="submit" class="btn primary"><i class="bi bi-check2-square"></i> Save Purchase</button></div></form></section><?php endif;?>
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
<?php if(!$rows):?><div class="empty">No purchase entries found for this Branch.</div><?php else:?><div class="purchase-invoice-grid"><table id="purchaseInvoiceTable" class="purchase-invoice-cards"><thead><tr><th>Our Invoice Date</th><th>Our Invoice No.</th><th>Supplier Invoice Date</th><th>Supplier Invoice No.</th><th>Supplier</th><th>Purchase Amount</th><th>Products</th><th>Export Excel</th><th>Export CSV</th><th>Print Invoice</th></tr></thead><tbody><?php foreach($rows as $r):?><tr data-purchase-id="<?=(int)$r['id']?>" data-invoice-search="<?=bk_e(strtolower(implode(' ',[(string)($r['our_invoice_no']??''),(string)$r['invoice_no'],(string)$r['supplier_name']])))?>"><td data-label="Our Invoice Date"><?=bk_e(date('d-m-Y',strtotime($r['our_invoice_date']?:$r['invoice_date'])))?></td><td data-label="Our Invoice No."><strong><?=bk_e($r['our_invoice_no']??'')?></strong></td><td data-label="Supplier Invoice Date"><?=bk_e(date('d-m-Y',strtotime($r['invoice_date'])))?></td><td data-label="Supplier Invoice No."><?=bk_e($r['invoice_no'])?></td><td data-label="Supplier"><?=bk_e($r['supplier_name'])?></td><td data-label="Purchase Amount" class="purchase-card-amount">₹<?=number_format((float)$r['grand_total'],2)?></td><td data-label="Products"><a class="btn secondary" href="/products.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;invoice_id=<?=(int)$r['id']?>"><i class="bi bi-eye"></i> View Products</a></td><td data-label="Export Excel"><button type="button" class="btn secondary purchase-export-button" data-format="excel"><i class="bi bi-file-earmark-excel"></i> Export Excel</button></td><td data-label="Export CSV"><button type="button" class="btn secondary purchase-export-button" data-format="csv"><i class="bi bi-filetype-csv"></i> Export CSV</button></td><td data-label="Print Invoice"><a class="btn secondary print-purchase-invoice" target="_blank" href="/purchase_invoice.php?purchase_id=<?=(int)$r['id']?>&amp;format=print&amp;autoprint=1"><i class="bi bi-printer"></i> Print Invoice</a></td></tr><?php endforeach;?></tbody></table><div class="empty" id="purchaseInvoiceNoMatch" style="display:none">No matching invoice found.</div></div><?php endif;?>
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
  document.getElementById('downloadPurchaseDemo').addEventListener('click',()=>{
   if(!window.XLSX){alert('Excel generator load nahi hua. Internet connection check karke page reload karein.');return;}
   const headers=fields.map((f,i)=>{const saved=(window.bkPurchaseColumnLabels||[])[i];return (saved&&String(saved).trim())||defaults[i]||f[0].replace(/_/g,' ');});
   const sample=fields.map(f=>{const examples={product_name:'Demo Cotton Shirt',sku:'DEMO-001',barcode:'8901234567890',hsn:'6105',category:'Shirts',brand:'Demo Brand',color:'Blue',size:'M',unit:'Pcs',qty:10,purchase_rate:300,sale_rate:400,gst_percent:5,mrp:499,batch_no:'BATCH-01',description:'Demo product - replace with actual data',rack_location:'A-01',fabric:'Cotton',pattern:'Plain',fit_type:'Regular',gender:'Unisex',season:'All Season',design_no:'DES-001',wholesale_rate:350,discount_percent:0};return examples[f[0]]!==undefined?examples[f[0]]:'';});
   const ws=XLSX.utils.aoa_to_sheet([headers,sample]);ws['!cols']=headers.map(h=>({wch:Math.max(14,Math.min(28,String(h).length+4))}));
   const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,'Purchase Products');XLSX.writeFile(wb,'BillKendra_Purchase_Demo.xlsx');
  });
 document.getElementById('importBulk').addEventListener('click',()=>importRows(bulkData.value));
 const csvFile=document.getElementById('csvFile');
 if(csvFile)csvFile.addEventListener('change',()=>{const file=csvFile.files&&csvFile.files[0];if(!file)return;const ext=(file.name.split('.').pop()||'').toLowerCase();const reader=new FileReader();if(ext==='xls'||ext==='xlsx'){reader.onload=()=>{try{if(!window.XLSX){alert('Excel reader load nahi hua. Internet connection check karke page reload karein.');return;}const bytes=new Uint8Array(reader.result);const workbook=window.XLSX.read(bytes,{type:'array'});const firstSheet=workbook.SheetNames[0];if(!firstSheet){alert('Excel file me worksheet nahi mili.');return;}const csv=window.XLSX.utils.sheet_to_csv(workbook.Sheets[firstSheet]);importRows(csv);}catch(e){alert('Excel file read nahi ho saki. Valid .xls ya .xlsx file select karein.');}};reader.onerror=()=>alert('Excel file read nahi ho saki.');reader.readAsArrayBuffer(file);}else{reader.onload=()=>importRows(String(reader.result||''));reader.onerror=()=>alert('CSV file read nahi ho saki.');reader.readAsText(file);}});
 addRow();
})();
</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=2" defer></script>




























</body></html>
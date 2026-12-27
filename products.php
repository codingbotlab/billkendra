<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
require_once __DIR__.'/includes/sale-exchange.php';bk_sale_exchange_ensure_schema($db);
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$valid=false;foreach($businesses as $b)if((int)$b['id']===$businessId)$valid=true;if(!$valid)$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$valid=false;foreach($branches as $b)if((int)$b['id']===$branchId)$valid=true;if(!$valid)$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
$suppliers=[];if($branchId){$q=$db->prepare('SELECT id,supplier_name FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY supplier_name');$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$suppliers[]=$x;$q->close();}
$supplierId=(int)($_GET['supplier_id']??0);$supplierValid=$supplierId===0;foreach($suppliers as $s)if((int)$s['id']===$supplierId)$supplierValid=true;if(!$supplierValid)$supplierId=0;
$invoiceOptions=[];if($branchId){$isql='SELECT id,invoice_no,our_invoice_no,invoice_date,supplier_id FROM bk_purchases WHERE user_id=? AND business_id=? AND branch_id=?';if($supplierId)$isql.=' AND supplier_id=?';$isql.=' ORDER BY invoice_date DESC,id DESC';$iq=$db->prepare($isql);if($supplierId)$iq->bind_param('iiii',$uid,$businessId,$branchId,$supplierId);else $iq->bind_param('iii',$uid,$businessId,$branchId);$iq->execute();$ir=$iq->get_result();while($ix=$ir->fetch_assoc())$invoiceOptions[]=$ix;$iq->close();}
$invoiceId=(int)($_GET['invoice_id']??0);$invoiceValid=$invoiceId===0;foreach($invoiceOptions as $ix)if((int)$ix['id']===$invoiceId)$invoiceValid=true;if(!$invoiceValid)$invoiceId=0;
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
try{$db->query('ALTER TABLE bk_product_profiles ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');}catch(Throwable $e){}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_product_profile'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
 $key=trim((string)($_POST['product_key']??''));
 if(!preg_match('/^[a-f0-9]{64}$/',$key)){http_response_code(400);exit('Invalid product reference.');}
 $find=$db->prepare('SELECT i.id FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND SHA2(CONCAT(CASE WHEN TRIM(COALESCE(i.sku,""))<>"" THEN CONCAT("sku:",LOWER(TRIM(i.sku))) WHEN TRIM(COALESCE(i.barcode,""))<>"" THEN CONCAT("barcode:",LOWER(TRIM(i.barcode))) ELSE CONCAT("name:",LOWER(TRIM(i.product_name))) END,"|color:",LOWER(TRIM(COALESCE(i.color,""))),"|size:",LOWER(TRIM(COALESCE(i.size,"")))),256)=? LIMIT 1');
 $find->bind_param('iiis',$uid,$businessId,$branchId,$key);$find->execute();$found=$find->get_result()->fetch_assoc();$find->close();
 if(!$found){http_response_code(404);exit('Product not found in this business/branch.');}
 $description=trim((string)($_POST['description']??''));$image=trim((string)($_POST['image_url']??''));$tags=trim((string)($_POST['tags']??''));$rack=trim((string)($_POST['rack_location']??''));$fabric=trim((string)($_POST['fabric']??''));$pattern=trim((string)($_POST['pattern']??''));$fit=trim((string)($_POST['fit_type']??''));$gender=trim((string)($_POST['gender']??''));$season=trim((string)($_POST['season']??''));$design=trim((string)($_POST['design_no']??''));
 if($image!==''&&!filter_var($image,FILTER_VALIDATE_URL)){$error='Enter a valid image URL.';}
 else{
  $minimum=max(0,(float)($_POST['minimum_stock']??0));$reorder=max(0,(float)($_POST['reorder_level']??0));$opening=max(0,(float)($_POST['opening_stock']??0));$wholesale=max(0,(float)($_POST['wholesale_rate']??0));$discount=max(0,min(100,(float)($_POST['discount_percent']??0)));
  $archived=isset($_POST['archive_product'])?1:0;
  $save=$db->prepare('INSERT INTO bk_product_profiles(user_id,business_id,branch_id,product_key,description,image_url,tags,minimum_stock,reorder_level,opening_stock,rack_location,fabric,pattern,fit_type,gender,season,design_no,wholesale_rate,discount_percent,is_archived,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE description=VALUES(description),image_url=VALUES(image_url),tags=VALUES(tags),minimum_stock=VALUES(minimum_stock),reorder_level=VALUES(reorder_level),opening_stock=VALUES(opening_stock),rack_location=VALUES(rack_location),fabric=VALUES(fabric),pattern=VALUES(pattern),fit_type=VALUES(fit_type),gender=VALUES(gender),season=VALUES(season),design_no=VALUES(design_no),wholesale_rate=VALUES(wholesale_rate),discount_percent=VALUES(discount_percent),is_archived=VALUES(is_archived),updated_at=NOW()');
  $save->bind_param('iiissssddddsssssssddi',$uid,$businessId,$branchId,$key,$description,$image,$tags,$minimum,$reorder,$opening,$rack,$fabric,$pattern,$fit,$gender,$season,$design,$wholesale,$discount,$archived);
  $save->execute();$save->close();bk_redirect('/products.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');
 }
}
$products=[];$totalStock=0.0;
if($branchId){
 $sql='SELECT i.*,p.invoice_date,COALESCE((SELECT SUM(ri.qty) FROM bk_purchase_return_items ri JOIN bk_purchase_returns pr ON pr.id=ri.return_id WHERE ri.purchase_item_id=i.id AND pr.user_id=p.user_id AND pr.business_id=p.business_id AND pr.branch_id=p.branch_id),0) returned_qty,COALESCE((SELECT SUM(si.qty) FROM bk_sale_items si JOIN bk_sales ss ON ss.id=si.sale_id WHERE si.purchase_item_id=i.id AND ss.user_id=p.user_id AND ss.business_id=p.business_id AND ss.branch_id=p.branch_id),0) sold_qty,COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id JOIN bk_sales ssr ON ssr.id=srit.sale_id WHERE sri.purchase_item_id=i.id AND ssr.user_id=p.user_id AND ssr.business_id=p.business_id AND ssr.branch_id=p.branch_id),0) sale_return_qty,COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=i.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0) sale_exchange_return_qty,COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=i.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0) sale_exchange_new_qty FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=?';if($supplierId)$sql.=' AND p.supplier_id=?';if($invoiceId)$sql.=' AND p.id=?';$sql.=' ORDER BY p.id DESC,i.id DESC';$q=$db->prepare($sql);if($supplierId&&$invoiceId)$q->bind_param('iiiii',$uid,$businessId,$branchId,$supplierId,$invoiceId);elseif($supplierId)$q->bind_param('iiii',$uid,$businessId,$branchId,$supplierId);elseif($invoiceId)$q->bind_param('iiii',$uid,$businessId,$branchId,$invoiceId);else $q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rr=$q->get_result();
 while($x=$rr->fetch_assoc()){
  $sku=strtolower(trim((string)$x['sku']));$barcode=strtolower(trim((string)$x['barcode']));
  $identity=$sku!==''?'sku:'.$sku:($barcode!==''?'barcode:'.$barcode:'name:'.strtolower(trim($x['product_name'])));
  // Color and size are variant dimensions: keep each variant's stock separate.
  $key=hash('sha256',$identity.'|color:'.strtolower(trim((string)$x['color'])).'|size:'.strtolower(trim((string)$x['size'])));
  if(!isset($products[$key]))$products[$key]=['product_key'=>$key,'product_name'=>$x['product_name'],'sku'=>$x['sku'],'barcode'=>$x['barcode'],'hsn'=>$x['hsn'],'category'=>$x['category'],'brand'=>$x['brand'],'color'=>$x['color'],'size'=>$x['size'],'unit'=>$x['unit'],'stock'=>0.0,'stock_in'=>0.0,'stock_out'=>0.0,'purchase_rate'=>$x['purchase_rate'],'sale_rate'=>$x['sale_rate'],'mrp'=>$x['mrp'],'gst_percent'=>$x['gst_percent'],'last_date'=>$x['invoice_date']];
  $products[$key]['stock_in']+=(float)$x['qty']+(float)($x['sale_return_qty']??0)+(float)($x['sale_exchange_return_qty']??0);
  $products[$key]['stock_out']+=(float)$x['returned_qty']+(float)$x['sold_qty']+(float)($x['sale_exchange_new_qty']??0);
  $products[$key]['stock']+=max(0,(float)$x['qty']-(float)$x['returned_qty']-(float)$x['sold_qty']+(float)($x['sale_return_qty']??0)+(float)($x['sale_exchange_return_qty']??0)-(float)($x['sale_exchange_new_qty']??0));
 }
 $q->close();
}
$profiles=[];
if($branchId){$q=$db->prepare('SELECT * FROM bk_product_profiles WHERE user_id=? AND business_id=? AND branch_id=?');$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$profiles[$x['product_key']]=$x;$q->close();}
$products=array_values(array_filter($products,fn($p)=>!((int)($profiles[$p['product_key']]['is_archived']??0))));
$error='';$notice='';
if(isset($_GET['removed']))$notice='Product removed from Product Master. Purchase and sales history remains unchanged.';if(isset($_GET['saved']))$notice='Product master details saved.';

$products=array_values($products);$count=count($products);$totalUnits=0;foreach($products as $p)$totalUnits+=$p['stock']+(float)($profiles[$p['product_key']]['opening_stock']??0);
$businessName='';foreach($businesses as $b)if((int)$b['id']===$businessId)$businessName=$b['business_name'];$branchName='';foreach($branches as $b)if((int)$b['id']===$branchId)$branchName=$b['branch_name'];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase Product | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto;color:#fff;text-decoration:none}.nav{min-height:43px;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;flex-wrap:wrap;padding:0 20px;gap:3px}.nav a{display:flex;align-items:center;min-height:43px;padding:0 13px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{width:100%;padding:18px}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:13px}.head h1{font-size:21px;margin:0 0 5px}.muted{font-size:11px;color:#7d8981}.btn{display:inline-block;border:0;border-radius:5px;padding:9px 13px;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#526057}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:13px;margin-bottom:11px}.filters{display:flex;gap:9px;flex-wrap:wrap;align-items:end}.field label{display:block;font-size:10px;font-weight:700;margin:0 0 5px;color:#526057}.field input,.field select,.field textarea{height:33px;border:1px solid #dce4dd;border-radius:4px;padding:6px 8px;font-size:11px;min-width:145px;background:#fff}.field textarea{height:58px;min-width:220px}.stats{display:flex;gap:22px;flex-wrap:wrap;color:#5e6d63;font-size:11px}.stats strong{font-size:16px;color:#243129;margin-left:5px}.tablewrap{overflow:auto;max-height:calc(100vh - 280px);border:1px solid #e5ebe6;border-radius:5px}.bk-search-hidden{display:none!important}table{width:100%;border-collapse:collapse;white-space:nowrap}th,td{border-bottom:1px solid #edf1ed;padding:7px 6px;text-align:left;font-size:10px}th{background:#f6f9f6;color:#59675e;position:sticky;top:0;z-index:1}th input{display:block;width:100%;min-width:55px;margin-top:5px;padding:4px;border:1px solid #dce4dd;border-radius:3px;font-size:9px}td.num{text-align:right;font-variant-numeric:tabular-nums}.empty{text-align:center;padding:35px;color:#7d8981}.low{color:#b45309;font-weight:700}.detail-row{display:none;background:#f8fbf8}.detail-row.open{display:block;position:fixed;left:50%;top:8vh;transform:translateX(-50%);z-index:2000;width:min(1080px,94vw);height:min(680px,84vh);min-width:540px;min-height:360px;overflow:hidden;background:#dceef7;padding:0;border:1px solid #477fa5;box-shadow:2px 5px 22px #142d3d55;resize:both}
.detail-row.open td{display:block;width:100%;height:100%;min-height:0;padding:0!important;overflow:auto;background:#c4dcfa!important;border:0!important;border-radius:0!important;box-shadow:none!important}
.product-window-head{height:40px;position:sticky;top:0;z-index:4;display:flex;align-items:center;justify-content:space-between;padding:0 9px 0 12px;background:linear-gradient(180deg,#7db9ec,#1768b1);color:#fff;cursor:move;user-select:none}
.product-window-controls{display:flex;gap:4px}.product-window-controls button{width:27px;height:25px;border:1px solid #ffffff88;border-radius:2px;background:linear-gradient(#f8fbff,#d8e9f8);color:#173e61;cursor:pointer}
.detail-row.open .detail-form{padding:18px;grid-template-columns:repeat(4,minmax(130px,1fr));max-width:none}
.detail-row.open .detail-form label{font:700 11px Tahoma,Arial;color:#17384a}
.detail-row.open .detail-form input{min-height:34px;border:1px solid #83a6c9;border-radius:2px;padding:7px;font:13px Tahoma,Arial}
.detail-row.open .detail-form .detail-actions{position:sticky;bottom:0;background:#c4dcfa;padding:10px 0;align-items:center}
.detail-row.open.is-maximized{left:0;top:0;transform:none;width:100vw;height:100vh;min-width:0;min-height:0;resize:none}
.detail-row.open.is-minimized{height:40px;min-height:40px;overflow:hidden}
@media(max-width:760px){.detail-row.open{left:0;top:0;transform:none;width:100vw;height:100dvh;min-width:0;min-height:0;resize:none;border:0}.detail-row.open .detail-form{grid-template-columns:1fr!important;padding:12px}.detail-row.open .detail-form .detail-actions{flex-wrap:wrap}.product-window-head{height:48px}}.detail-row.open td{display:block;width:100%;min-height:calc(100vh - 36px);padding:22px;background:#fff;border:1px solid #dce4dd;border-radius:8px;box-shadow:0 8px 30px rgba(0,0,0,.12)}.detail-form{display:grid;grid-template-columns:repeat(5,minmax(150px,1fr));gap:14px;max-width:1600px;margin:0 auto}.detail-form input[type=number]{font-variant-numeric:tabular-nums}.detail-row.open td:before{content:'Edit Product Details';display:block;font-size:21px;font-weight:800;margin:0 0 18px;color:#243129}.detail-form .wide{grid-column:span 2}.detail-form .wide{grid-column:span 2}.detail-form input,.detail-form textarea,.detail-form select{width:100%;min-width:0;height:32px;border:1px solid #dce4dd;border-radius:4px;padding:6px;font-size:11px}.detail-form textarea{height:54px}.detail-form label{display:block;font-size:10px;font-weight:700;color:#59675e;margin-bottom:4px}.detail-actions{grid-column:1/-1;display:flex;justify-content:flex-end;gap:8px}.settings-backdrop{position:fixed;inset:0;background:rgba(15,28,21,.42);z-index:1000;opacity:0;visibility:hidden;transition:.22s}.settings-backdrop.open{opacity:1;visibility:visible}.settings-drawer{position:fixed;z-index:1001;right:0;top:0;height:100vh;width:min(390px,92vw);background:#fff;box-shadow:-8px 0 28px rgba(0,0,0,.16);transform:translateX(105%);transition:transform .25s ease;display:flex;flex-direction:column}.settings-drawer.open{transform:translateX(0)}.settings-head{padding:18px;border-bottom:1px solid #e5ebe6;display:flex;align-items:center;justify-content:space-between}.settings-body{padding:16px;overflow:auto;flex:1}.settings-list{display:grid;grid-template-columns:1fr 1fr;gap:13px 10px}.settings-list label{display:flex;align-items:flex-start;gap:8px;font-size:12px;color:#405047;cursor:pointer}.settings-list input{accent-color:#176b4b;margin:1px 0 0}.settings-foot{padding:14px 16px;border-top:1px solid #e5ebe6;display:flex;gap:8px;justify-content:flex-end}.thumb{width:32px;height:32px;object-fit:cover;border:1px solid #e5ebe6;border-radius:4px;vertical-align:middle}.product-actions{display:flex;gap:6px;align-items:center;flex-wrap:wrap}.product-actions form{margin:0}.danger{background:#fff0ee;color:#a33e35}@media(max-width:760px){.product-actions{display:flex;flex-wrap:wrap}.product-actions .btn{min-height:38px}.detail-row.open{padding:8px}.detail-form{grid-template-columns:minmax(0,1fr)!important}.detail-form .wide{grid-column:1/-1}.detail-actions{position:sticky;bottom:0;background:#fff;padding:10px 0}.tablewrap{max-height:none!important}.stats{gap:12px}}@media(max-width:800px){.detail-row.open{padding:8px}.detail-row.open td{padding:14px;min-height:calc(100vh - 16px)}.detail-form{grid-template-columns:repeat(2,minmax(0,1fr))}.wrap{padding:11px}.top{padding:0 13px}.nav{padding:0 7px}.nav a{padding:0 9px}}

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
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style id="bk-purchase-product-overall-look">
/* Purchase Product — classic compact billing software theme */
html body{background:#dceef7!important;color:#111!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap{max-width:none!important;width:100%!important;padding:16px 20px!important;background:#dceef7!important}
html body main.wrap>.head{padding:11px 14px!important;margin:0 0 12px!important;background:linear-gradient(#fafdff,#d8ebf6)!important;border:1px solid #9fc5da!important;border-radius:5px!important;box-shadow:inset 0 1px #fff,0 1px 3px #365d7020!important}
html body main.wrap>.head h1{font:700 20px Tahoma,"Segoe UI",Arial,sans-serif!important;color:#102b3b!important;margin:0!important}
html body main.wrap>.head .muted{display:none!important}
html body main.wrap .panel{background:#f7fbfe!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:12px!important;margin-bottom:10px!important;box-shadow:0 2px 5px #31576c18!important}
html body main.wrap .filters{display:flex!important;align-items:end!important;gap:9px!important;flex-wrap:wrap!important}
html body main.wrap .field{min-width:150px!important}
html body main.wrap .field label{color:#17384a!important;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap .field input,html body main.wrap .field select,html body main.wrap .field textarea,html body .detail-form input,html body .detail-form textarea,html body .detail-form select{background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:3px!important;min-height:35px!important;font:13px Tahoma,"Segoe UI",Arial,sans-serif!important;box-shadow:inset 0 1px 2px #18394b0c!important}
html body main.wrap input:focus,html body main.wrap select:focus,html body .detail-form input:focus,html body .detail-form select:focus,html body .detail-form textarea:focus{outline:2px solid #78b9df!important;outline-offset:1px!important;border-color:#438eb8!important}
html body main.wrap .btn,html body main.wrap button.btn,html body main.wrap a.btn{min-height:34px!important;padding:7px 12px!important;background:linear-gradient(#fafdff,#cfe7f4)!important;border:1px solid #82afc8!important;border-radius:4px!important;color:#102b3b!important;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c!important}
html body main.wrap .btn:hover,html body main.wrap button.btn:hover,html body main.wrap a.btn:hover{background:linear-gradient(#fff,#b9dced)!important;border-color:#5796b8!important;color:#071d2a!important}
html body main.wrap .stats{gap:16px!important;align-items:center!important;padding:3px 8px!important;color:#29495b!important}
html body main.wrap .stats strong{font:700 17px Tahoma,Arial,sans-serif!important;color:#102b3b!important}
html body main.wrap .tablewrap{max-height:calc(100vh - 260px)!important;overflow:auto!important;border:1px solid #a9c8d9!important;border-radius:4px!important;background:#fff!important}
html body main.wrap #productTable{width:100%!important;min-width:1250px!important;border-collapse:collapse!important;background:#fff!important;white-space:nowrap!important}
html body main.wrap #productTable thead th{position:sticky!important;top:0!important;z-index:3!important;background:linear-gradient(#e7f3fa,#cfe5f1)!important;color:#102b3b!important;border:1px solid #a9c8d9!important;padding:9px 8px!important;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap #productTable tbody td{background:#fff!important;color:#111!important;border-bottom:1px solid #d5e4ec!important;padding:8px!important;font:12px Tahoma,"Segoe UI",Arial,sans-serif!important;vertical-align:middle!important}
html body main.wrap #productTable tbody tr:nth-child(even) td{background:#f1f8fc!important}
html body main.wrap #productTable tbody tr:hover td{background:#e2f1f9!important}
html body main.wrap .thumb{width:34px!important;height:34px!important;border:1px solid #a9c8d9!important;border-radius:3px!important}
html body main.wrap .empty{padding:34px 12px!important;color:#435c69!important;font-size:13px!important}
html body main.wrap .low{color:#9a4d00!important;font-weight:700!important}
html body .settings-drawer{background:#f7fbfe!important;border-left:1px solid #9fc5da!important}
html body .settings-head,html body .settings-foot{border-color:#b8d2e0!important;background:#eaf5fb!important}
html body .settings-list label{color:#17384a!important;font:12px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body .detail-row.open{background:#dceef7!important;padding:12px!important}
html body .detail-row.open td{background:#f7fbfe!important;border:1px solid #9fc5da!important;border-radius:5px!important}
html body .detail-row.open td:before{color:#102b3b!important;font:700 20px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body .detail-form{gap:10px!important}
html body .detail-form label{color:#17384a!important;font:700 11px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body .detail-actions{padding-top:10px!important}
html body main.wrap i.bi,html body main.wrap .bi,html body main.wrap [class^="bi-"],html body main.wrap [class*=" bi-"],html body main.wrap svg,html body .settings-drawer i.bi,html body .settings-drawer .bi{color:#000!important;fill:#000!important;stroke:#000!important;-webkit-text-fill-color:#000!important}
@media(max-width:760px){html body main.wrap{padding:9px!important}html body main.wrap>.head{padding:10px!important}html body main.wrap .panel{padding:9px!important}html body main.wrap .filters{align-items:stretch!important}html body main.wrap .field{width:100%!important}html body main.wrap .field input,html body main.wrap .field select{width:100%!important}html body main.wrap .tablewrap{max-height:none!important}html body .detail-row.open{padding:8px!important}}
</style>
</head><body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><?=bk_e($businessName)?> · <?=bk_e($branchName)?></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Purchase Product</h1><div class="muted">Product variants, stock controls, clothing attributes and pricing details</div></div><div style="display:flex;gap:8px"><button type="button" class="btn secondary" id="openProductSettings"><i class="bi bi-gear"></i> Settings</button></div></div>
<?php if($notice):?><div class="panel" style="color:#176b4b"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="panel" style="color:#a33e35"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><form class="filters" method="get"><div class="field"><label>Business</label><select name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch</label><select name="branch_id" onchange="this.form.submit()"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Supplier</label><select name="supplier_id" onchange="this.form.submit()"><option value="0">All Suppliers</option><?php foreach($suppliers as $s):?><option value="<?=(int)$s['id']?>" <?=((int)$s['id']===$supplierId?'selected':'')?>><?=bk_e($s['supplier_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Invoice</label><select name="invoice_id" onchange="this.form.submit()"><option value="0">All Invoices</option><?php foreach($invoiceOptions as $ix):?><option value="<?=(int)$ix['id']?>" <?=((int)$ix['id']===$invoiceId?'selected':'')?>><?=bk_e(($ix['invoice_no']?:$ix['our_invoice_no']).' · '.$ix['invoice_date'])?></option><?php endforeach;?></select></div><div class="field"><label>Search</label><input id="globalSearch" type="search" placeholder="Name, SKU, barcode, brand..."></div><div class="stats"><span>Variants<strong><?=$count?></strong></span><span>Stock Units<strong><?=number_format($totalUnits,2)?></strong></span></div></form></section>
<section class="panel"><div class="tablewrap"><?php if(!$products):?><div class="empty">No products found. Add a purchase to create products automatically.</div><?php else:?><table id="productTable"><thead><tr><?php $headers=['Product','SKU','Barcode','HSN','Category','Brand','Color','Size','Unit','Stock In','Stock Out','Min Stock','Reorder','Fabric','Pattern','Fit','Gender','Season','Design No.','Wholesale','Sale Rate','MRP','Discount %','GST %','Rack','Last Purchase','Actions'];foreach($headers as $h):?><th><?=bk_e($h)?></th><?php endforeach;?><th>Actions</th></tr></thead><tbody><?php foreach($products as $p):$k=$p['product_key'];$pr=$profiles[$k]??[];$stock=$p['stock']+(float)($pr['opening_stock']??0);$min=(float)($pr['minimum_stock']??0);$reorder=(float)($pr['reorder_level']??0);?><tr><?php $img=(string)($pr['image_url']??'');?><td><?php if($img!==''):?><img class="thumb" src="<?=bk_e($img)?>" alt=""><?php endif;?> <?=bk_e($p['product_name'])?></td><?php foreach(['sku','barcode','hsn','category','brand','color','size','unit'] as $f):?><td><?=bk_e($p[$f])?></td><?php endforeach;?><td class="num"><?=number_format((float)$p['stock_in'],2)?></td><td class="num"><?=number_format((float)$p['stock_out'],2)?></td><td class="num"><?=number_format($min,2)?></td><td class="num"><?=number_format($reorder,2)?></td><?php foreach(['fabric','pattern','fit_type','gender','season','design_no'] as $f):?><td><?=bk_e($pr[$f]??'')?></td><?php endforeach;?><td class="num"><?=number_format((float)($pr['wholesale_rate']??0),2)?></td><td class="num"><?=number_format((float)$p['sale_rate'],2)?></td><td class="num"><?=number_format((float)$p['mrp'],2)?></td><td class="num"><?=number_format((float)($pr['discount_percent']??0),2)?></td><td class="num"><?=number_format((float)$p['gst_percent'],2)?></td><td><?=bk_e($pr['rack_location']??'')?></td><td><?=bk_e($p['last_date'])?></td><td><button type="button" class="btn secondary bk-edit-product" data-product="<?=bk_e($key)?>"><i class="bi bi-pencil-square"></i> Edit</button></td></tr>
<?php $profile=$profiles[$key]??[];?><tr class="detail-row" id="product-detail-<?=bk_e($key)?>"><td colspan="27"><div class="product-window-head"><strong>Item Master — <?=bk_e($p['product_name'])?></strong><div class="product-window-controls"><button type="button" class="bk-product-min" title="Minimize"><i class="bi bi-dash-lg"></i></button><button type="button" class="bk-product-max" title="Maximize / Restore"><i class="bi bi-square"></i></button><button type="button" class="bk-product-close" title="Close"><i class="bi bi-x-lg"></i></button></div></div><form method="post" class="detail-form"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="product_key" value="<?=bk_e($key)?>"><input type="hidden" name="save_product_profile" value="1">
<?php $fields=[['description','Description',$profile['description']??'','text'],['image_url','Image URL',$profile['image_url']??'','url'],['tags','Tags',$profile['tags']??'','text'],['minimum_stock','Minimum Stock',$profile['minimum_stock']??0,'number'],['reorder_level','Reorder Level',$profile['reorder_level']??0,'number'],['opening_stock','Opening Stock',$profile['opening_stock']??0,'number'],['rack_location','Rack Location',$profile['rack_location']??'','text'],['fabric','Fabric',$profile['fabric']??'','text'],['pattern','Pattern',$profile['pattern']??'','text'],['fit_type','Fit',$profile['fit_type']??'','text'],['gender','Gender',$profile['gender']??'','text'],['season','Season',$profile['season']??'','text'],['design_no','Design No.',$profile['design_no']??'','text'],['wholesale_rate','Wholesale Rate',$profile['wholesale_rate']??0,'number'],['discount_percent','Discount %',$profile['discount_percent']??0,'number']];foreach($fields as [$name,$label,$value,$type]):?><label><?=bk_e($label)?><input name="<?=bk_e($name)?>" type="<?=bk_e($type)?>" <?=in_array($type,['number'],true)?'min="0" step="0.01"':''?> value="<?=bk_e((string)$value)?>"></label><?php endforeach;?><div class="detail-actions"><label class="archive-option"><input type="checkbox" name="archive_product" value="1"> Remove from Item Master list</label><button type="submit" class="btn primary">Save Details</button><button type="button" class="btn secondary bk-product-close">Close</button></div></form></td></tr>
<?php endforeach;?></tbody></table><?php endif;?></div></section></main>
<div class="settings-backdrop" id="productSettingsBackdrop"></div><aside class="settings-drawer" id="productSettingsDrawer" aria-hidden="true"><div class="settings-head"><div><strong>Product Settings</strong><div class="muted">Choose which columns appear in Product Master</div></div><button type="button" class="btn secondary" id="closeProductSettings">×</button></div><div class="settings-body"><div class="settings-list" id="productColumnChooser"></div></div><div class="settings-foot"><button type="button" class="btn secondary" id="resetProductSettings">Show All</button><button type="button" class="btn secondary" id="cancelProductSettings">Cancel</button><button type="button" class="btn primary" id="saveProductSettings">Save Settings</button></div></aside>
<script>
(function(){
 const table=document.getElementById('productTable'),drawer=document.getElementById('productSettingsDrawer'),backdrop=document.getElementById('productSettingsBackdrop'),chooser=document.getElementById('productColumnChooser');
 if(!drawer||!chooser)return;
 const labels=["Product","SKU","Barcode","HSN","Category","Brand","Color","Size","Unit","Stock In","Stock Out","Min Stock","Reorder","Fabric","Pattern","Fit","Gender","Season","Design No.","Wholesale","Sale Rate","MRP","Discount %","GST %","Rack","Last Purchase"];
 const key='bkProductColumns_user<?=$uid?>_business<?=$businessId?>_branch<?=$branchId?>';
 let saved=(()=>{try{return JSON.parse(localStorage.getItem(key)||'null')}catch(e){return null}})();
 const all=labels.map((_,i)=>i);
 function visible(){return Array.isArray(saved)?saved:all}
 labels.forEach((label,i)=>{const wrap=document.createElement('label'),cb=document.createElement('input');cb.type='checkbox';cb.dataset.col=String(i);cb.checked=visible().includes(i);wrap.appendChild(cb);wrap.appendChild(document.createTextNode(label));chooser.appendChild(wrap)});
 function apply(){if(!table)return;const shown=visible();all.forEach(i=>{const hide=!shown.includes(i);table.querySelectorAll('tr').forEach(row=>{const cell=row.children[i];if(cell)cell.style.display=hide?'none':''})})}
 function open(){chooser.querySelectorAll('input').forEach(cb=>cb.checked=visible().includes(Number(cb.dataset.col)));drawer.classList.add('open');backdrop.classList.add('open');drawer.setAttribute('aria-hidden','false')}
 function close(){drawer.classList.remove('open');backdrop.classList.remove('open');drawer.setAttribute('aria-hidden','true')}
 document.getElementById('openProductSettings').addEventListener('click',open);
 document.getElementById('closeProductSettings').addEventListener('click',close);
 document.getElementById('cancelProductSettings').addEventListener('click',close);
 backdrop.addEventListener('click',close);
 document.getElementById('resetProductSettings').addEventListener('click',()=>chooser.querySelectorAll('input').forEach(cb=>cb.checked=true));
 document.getElementById('saveProductSettings').addEventListener('click',()=>{const selected=Array.from(chooser.querySelectorAll('input:checked')).map(cb=>Number(cb.dataset.col));if(!selected.length){alert('At least one column must remain visible.');return}saved=selected;try{localStorage.setItem(key,JSON.stringify(saved))}catch(e){alert('Settings could not be saved in this browser.');return}apply();close()});
 apply();
})();
</script>
<script>(function(){const table=document.getElementById('productTable');if(!table)return;let active=null,prior=null,drag=null;function close(row){row?.classList.remove('open','is-maximized','is-minimized');active=null}table.addEventListener('click',e=>{const btn=e.target.closest('.bk-edit-product');if(btn){const row=document.getElementById('product-detail-'+btn.dataset.product);if(active&&active!==row)close(active);active=row;row.classList.add('open');return}const row=e.target.closest('.detail-row');if(!row)return;if(e.target.closest('.bk-product-close')){close(row);return}if(e.target.closest('.bk-product-min')){row.classList.toggle('is-minimized');return}if(e.target.closest('.bk-product-max')){if(row.classList.contains('is-maximized')){row.classList.remove('is-maximized');if(prior){row.style.left=prior.left;row.style.top=prior.top;row.style.width=prior.width;row.style.height=prior.height;row.style.transform=prior.transform;}}else{prior={left:row.style.left,top:row.style.top,width:row.style.width,height:row.style.height,transform:row.style.transform};row.classList.add('is-maximized');}}});table.addEventListener('pointerdown',e=>{const head=e.target.closest('.product-window-head'),row=e.target.closest('.detail-row');if(!head||!row||e.button!==0||e.target.closest('button')||innerWidth<=760||row.classList.contains('is-maximized'))return;const r=row.getBoundingClientRect();drag={row,x:e.clientX-r.left,y:e.clientY-r.top};head.setPointerCapture(e.pointerId)});table.addEventListener('pointermove',e=>{if(!drag)return;drag.row.style.left=Math.max(0,Math.min(innerWidth-drag.row.offsetWidth,e.clientX-drag.x))+'px';drag.row.style.top=Math.max(0,Math.min(innerHeight-45,e.clientY-drag.y))+'px';drag.row.style.transform='none'});table.addEventListener('pointerup',()=>drag=null);table.addEventListener('pointercancel',()=>drag=null);})();</script>
<script>
(function(){
 const table=document.getElementById('productTable');
 const search=document.getElementById('globalSearch');
 if(!table || !search || !table.tBodies.length) return;
 const rows=Array.from(table.tBodies[0].rows).filter(row=>!row.classList.contains('detail-row'));
 const normalize=value=>String(value||'').toLowerCase().replace(/\s+/g,' ').trim();
 function applySearch(){
  const term=normalize(search.value);
  rows.forEach(row=>{
   const text=normalize(Array.from(row.cells).map(cell=>cell.textContent).join(' '));
   const show=!term || text.includes(term);
   row.hidden=!show;
   row.classList.toggle('bk-search-hidden',!show);
   row.classList.toggle('bk-card-hidden',!show);
   const detail=row.nextElementSibling;
   if(detail && detail.classList.contains('detail-row')) detail.style.setProperty('display','none','important');
  });
 }
 search.addEventListener('input',applySearch);
 search.addEventListener('search',applySearch);
 search.addEventListener('keyup',applySearch);
 applySearch();
})();
</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>



<style id="bk-purchase-product-buttons-sky-blue-final">
/* Purchase Product — final Sky Blue button override after all page styles */
body>main.wrap .btn,
body>main.wrap .btn.primary,
body>main.wrap .btn.secondary,
body>main.wrap button.btn,
body>main.wrap a.btn,
body>main.wrap input.btn,
body>main.wrap .primary,
body>main.wrap .secondary,
body>main.wrap button,
body>main.wrap input[type="submit"],
body>main.wrap input[type="button"]{
 background:#cfe7f4!important;
 background-color:#cfe7f4!important;
 background-image:none!important;
 border:1px solid #8fb9d1!important;
 color:#173447!important;
 border-radius:5px!important;
 font-weight:600!important;
 box-shadow:0 1px 2px #244b5b18!important;
}
body>main.wrap .btn:hover,
body>main.wrap .btn.primary:hover,
body>main.wrap .btn.secondary:hover,
body>main.wrap button.btn:hover,
body>main.wrap a.btn:hover,
body>main.wrap input.btn:hover,
body>main.wrap .primary:hover,
body>main.wrap .secondary:hover,
body>main.wrap button:hover,
body>main.wrap input[type="submit"]:hover,
body>main.wrap input[type="button"]:hover{
 background:#b9dced!important;
 background-color:#b9dced!important;
 background-image:none!important;
 border-color:#76a9c4!important;
 color:#102d3d!important;
}
body>main.wrap .btn:focus-visible,
body>main.wrap button:focus-visible,
body>main.wrap a.btn:focus-visible,
body>main.wrap input:focus-visible{
 outline:3px solid #267da8!important;
 outline-offset:2px!important;
}
</style>


</body></html>
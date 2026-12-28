<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_GET['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$valid=false;foreach($businesses as $b)if((int)$b['id']===$businessId)$valid=true;if(!$valid)$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_GET['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$valid=false;foreach($branches as $b)if((int)$b['id']===$branchId)$valid=true;if(!$valid)$branchId=(int)($branches[0]['id']??0);$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
$search=trim((string)($_GET['q']??''));
$returnId=(int)($_GET['return_id']??0);$selectedReturn=null;
if($returnId>0){$rq=$db->prepare('SELECT r.id,r.return_no,r.return_date,r.reason,r.notes,r.subtotal,r.tax_total,r.grand_total,r.supplier_id,p.invoice_no,s.supplier_name FROM bk_purchase_returns r JOIN bk_purchases p ON p.id=r.purchase_id JOIN bk_suppliers s ON s.id=r.supplier_id WHERE r.id=? AND r.user_id=? AND r.business_id=? AND r.branch_id=?');$rq->bind_param('iiii',$returnId,$uid,$businessId,$branchId);$rq->execute();$selectedReturn=$rq->get_result()->fetch_assoc();$rq->close();if(!$selectedReturn)$returnId=0;}
$supplierId=(int)($_GET['supplier_id']??($selectedReturn?(int)$selectedReturn['supplier_id']:0));$suppliers=[];$sq=$db->prepare('SELECT id,supplier_name FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY supplier_name');$sq->bind_param('iii',$uid,$businessId,$branchId);$sq->execute();$sr=$sq->get_result();while($sx=$sr->fetch_assoc())$suppliers[]=$sx;$sq->close();
$sql="SELECT r.return_no,r.return_date,r.reason,r.notes,ri.product_name,ri.sku,ri.qty,ri.purchase_rate,ri.gst_percent,ri.line_total,pi.barcode,pi.hsn,pi.color,pi.size,pi.unit,p.invoice_no,s.supplier_name FROM bk_purchase_return_items ri JOIN bk_purchase_returns r ON r.id=ri.return_id JOIN bk_purchases p ON p.id=r.purchase_id JOIN bk_suppliers s ON s.id=r.supplier_id LEFT JOIN bk_purchase_items pi ON pi.id=ri.purchase_item_id WHERE r.user_id=? AND r.business_id=? AND r.branch_id=?";
$types='iii';$args=[$uid,$businessId,$branchId];
if($returnId>0){$sql.=' AND ri.return_id=?';$types.='i';$args[]=$returnId;}
if($supplierId>0){$sql.=' AND r.supplier_id=?';$types.='i';$args[]=$supplierId;}
if($search!==''){$sql.=' AND (ri.product_name LIKE ? OR ri.sku LIKE ? OR pi.barcode LIKE ? OR s.supplier_name LIKE ? OR p.invoice_no LIKE ? OR r.return_no LIKE ?)';$types.='ssssss';$like='%'.$search.'%';array_push($args,$like,$like,$like,$like,$like,$like);}
$sql.=' ORDER BY r.return_date DESC,r.id DESC,ri.id DESC';
$q=$db->prepare($sql);$bindArgs=[$types];foreach($args as $k=>&$value){$bindArgs[]=&$value;}unset($value);call_user_func_array([$q,'bind_param'],$bindArgs);$q->execute();$rs=$q->get_result();$items=[];$totalQty=0.0;$totalAmount=0.0;while($x=$rs->fetch_assoc()){$items[]=$x;$totalQty+=(float)$x['qty'];$totalAmount+=(float)$x['line_total'];}$q->close();
$businessName='';foreach($businesses as $b)if((int)$b['id']===$businessId)$businessName=$b['business_name'];$branchName='';foreach($branches as $b)if((int)$b['id']===$branchId)$branchName=$b['branch_name'];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase Return Products | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto;color:#fff;text-decoration:none}.nav{min-height:43px;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;flex-wrap:wrap;padding:0 20px;gap:3px}.nav a{display:flex;align-items:center;min-height:43px;padding:0 12px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{width:100%;padding:18px}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}.head h1{font-size:21px;margin:0 0 5px}.muted{font-size:11px;color:#7d8981}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:7px;padding:13px;margin-bottom:12px}.filters{display:flex;gap:10px;align-items:end;flex-wrap:wrap}.field label{display:block;font-size:10px;font-weight:700;margin-bottom:5px;color:#526057}.field input,.field select{height:34px;border:1px solid #dce4dd;border-radius:4px;padding:6px 8px;font-size:11px;min-width:145px}.btn{display:inline-block;border:0;border-radius:5px;padding:9px 13px;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#526057}.stats{display:flex;gap:25px;flex-wrap:wrap;margin-bottom:12px;color:#68766d;font-size:11px}.stats strong{display:block;color:#243129;font-size:17px;margin-top:4px}.tablewrap{overflow:auto;max-height:calc(100vh - 300px);border:1px solid #e5ebe6;border-radius:5px}table{width:100%;border-collapse:collapse;white-space:nowrap}th,td{padding:8px;border-bottom:1px solid #edf1ed;text-align:left;font-size:11px}th{background:#f6f9f6;position:sticky;top:0;z-index:1}.num{text-align:right;font-variant-numeric:tabular-nums}.empty{text-align:center;padding:35px;color:#87938a}@media(max-width:760px){.wrap{padding:10px}.head{align-items:flex-start;flex-direction:column}.nav{padding:0 6px}.nav a{padding:0 8px}}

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
<style>
/* Purchase Return Products: responsive search layout */
.panel form.filters{display:grid;grid-template-columns:minmax(150px,1fr) minmax(150px,1fr) minmax(180px,1fr) minmax(260px,2fr) auto auto;align-items:end;gap:10px}
.panel form.filters .field{min-width:0}
.panel form.filters .field input,.panel form.filters .field select{width:100%;min-width:0;max-width:100%;height:40px;font-size:13px}
.panel form.filters .search-field{min-width:0}
.panel form.filters .search-submit,.panel form.filters>a{height:40px;display:flex;align-items:center;justify-content:center;white-space:nowrap}
#returnedProductsTable tbody tr[hidden]{display:none!important}
@media(min-width:761px) and (max-width:1100px){
 .panel form.filters{grid-template-columns:repeat(3,minmax(0,1fr))}
 .panel form.filters .search-field{grid-column:span 2}
}
@media(max-width:760px){
 .panel form.filters{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:9px!important}
 .panel form.filters .field,.panel form.filters .search-field{width:100%;min-width:0}
 .panel form.filters .field input,.panel form.filters .field select{width:100%!important;min-height:43px!important}
 .panel form.filters .search-submit,.panel form.filters>a{width:100%;min-height:43px;height:auto}
}
</style><style id="bk-purchase-return-product-overall-look">
/* Purchase Return Product — classic compact billing software theme */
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
html body main.wrap #returnedProductsTable{width:100%!important;min-width:1250px!important;border-collapse:collapse!important;background:#fff!important;white-space:nowrap!important}
html body main.wrap #returnedProductsTable thead th{position:sticky!important;top:0!important;z-index:3!important;background:linear-gradient(#e7f3fa,#cfe5f1)!important;color:#102b3b!important;border:1px solid #a9c8d9!important;padding:9px 8px!important;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap #returnedProductsTable tbody td{background:#fff!important;color:#111!important;border-bottom:1px solid #d5e4ec!important;padding:8px!important;font:12px Tahoma,"Segoe UI",Arial,sans-serif!important;vertical-align:middle!important}
html body main.wrap #returnedProductsTable tbody tr:nth-child(even) td{background:#f1f8fc!important}
html body main.wrap #returnedProductsTable tbody tr:hover td{background:#e2f1f9!important}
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
</style><style id="bk-purchase-return-product-buttons-sky-blue">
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

<style id="bk-returned-product-cards">
/* Returned product lines: convert every table row into a readable detail card */
html body main.wrap .tablewrap{max-height:none!important;overflow:visible!important;border:0!important;background:transparent!important}
html body main.wrap #returnedProductsTable{display:block!important;width:100%!important;min-width:0!important;white-space:normal!important;background:transparent!important}
html body main.wrap #returnedProductsTable thead{display:none!important}
html body main.wrap #returnedProductsTable tbody{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important;align-items:stretch!important}
html body main.wrap #returnedProductsTable tbody tr{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;align-content:start!important;gap:0 12px!important;min-width:0!important;padding:12px!important;background:#fff!important;border:1px solid #a9c8d9!important;border-radius:7px!important;box-shadow:0 2px 5px #31576c18!important}
html body main.wrap #returnedProductsTable tbody tr:hover{border-color:#6da8c7!important;box-shadow:0 3px 9px #31576c24!important}
html body main.wrap #returnedProductsTable tbody td{display:flex!important;flex-direction:column!important;justify-content:center!important;gap:4px!important;min-width:0!important;padding:7px 5px!important;border:0!important;border-bottom:1px solid #e2edf3!important;background:transparent!important;white-space:normal!important;overflow-wrap:anywhere!important;text-align:left!important;font:12px Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap #returnedProductsTable tbody td:before{content:attr(data-label);display:block!important;color:#547184!important;font:700 10px Tahoma,"Segoe UI",Arial,sans-serif!important;text-transform:uppercase!important;letter-spacing:.25px!important}
html body main.wrap #returnedProductsTable tbody td:nth-child(3){grid-column:1/-1!important;background:#edf6fb!important;border-radius:4px!important;padding:10px 9px!important;margin-bottom:4px!important;color:#102b3b!important;font-size:14px!important}
html body main.wrap #returnedProductsTable tbody td:nth-child(3):before{content:"PRODUCT"!important;color:#426b80!important}
html body main.wrap #returnedProductsTable tbody td:nth-child(2){font-weight:700!important;color:#176b4b!important}
html body main.wrap #returnedProductsTable tbody td:nth-child(15){font-weight:800!important;color:#145b40!important;font-size:14px!important}
html body main.wrap #returnedProductsTable tbody td:nth-child(12),html body main.wrap #returnedProductsTable tbody td:nth-child(13),html body main.wrap #returnedProductsTable tbody td:nth-child(14),html body main.wrap #returnedProductsTable tbody td:nth-child(15){font-variant-numeric:tabular-nums!important}
html body main.wrap #returnedProductsTable tbody tr td.empty{grid-column:1/-1!important;display:block!important;text-align:center!important;padding:28px!important;color:#435c69!important}
html body main.wrap #returnedProductsTable tbody tr td.empty:before{content:none!important}
@media(max-width:760px){
 html body main.wrap #returnedProductsTable tbody{grid-template-columns:minmax(0,1fr)!important;gap:10px!important}
 html body main.wrap #returnedProductsTable tbody tr{grid-template-columns:repeat(2,minmax(0,1fr))!important;padding:10px!important;gap:0 9px!important}
 html body main.wrap #returnedProductsTable tbody td{font-size:12px!important}
}
@media(max-width:390px){
 html body main.wrap #returnedProductsTable tbody tr{grid-template-columns:minmax(0,1fr)!important}
 html body main.wrap #returnedProductsTable tbody td:nth-child(3){grid-column:1!important}
}
</style>
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><?=bk_e($user['name']??'Account')?> · <a href="/logout.php" style="color:#fff">Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1><?= $selectedReturn ? "Returned Products — ".bk_e($selectedReturn['return_no']) : "Purchase Return Product" ?></h1></div><div style="display:flex;gap:7px;flex-wrap:wrap"><?php if($returnId>0):?><a class="btn secondary" href="/purchase_return_products.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">All Returned Products</a><?php endif;?></div></div>
<section class="panel"><form class="filters" method="get"><?php if($returnId>0):?><input type="hidden" name="return_id" value="<?=$returnId?>"><?php endif;?><div class="field"><label>Business</label><select name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch</label><select name="branch_id" onchange="this.form.submit()"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Supplier</label><select name="supplier_id" onchange="this.form.submit()"><option value="0">All Suppliers</option><?php foreach($suppliers as $s):?><option value="<?=(int)$s['id']?>" <?=((int)$s['id']===$supplierId?'selected':'')?>><?=bk_e($s['supplier_name'])?></option><?php endforeach;?></select></div><?php if($selectedReturn):?><div class="field"><label>Return No.</label><input type="text" value="<?=bk_e($selectedReturn['return_no'])?>" readonly></div><?php endif;?><div class="field search-field"><label for="returnProductSearch">Search Returned Products</label><input id="returnProductSearch" type="search" name="q" value="<?=bk_e($search)?>" placeholder="Product, SKU, barcode, supplier, Return No."></div><button class="btn primary search-submit" type="submit"><i class="bi bi-search"></i> Search</button><a class="btn secondary" href="/purchase_return_products.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Reset</a></form></section>
<?php if($selectedReturn):?><section class="panel"><div class="stats"><span>Return No.<strong><?=bk_e($selectedReturn['return_no'])?></strong></span><span>Return Date<strong><?=bk_e($selectedReturn['return_date'])?></strong></span><span>Supplier<strong><?=bk_e($selectedReturn['supplier_name'])?></strong></span><span>Purchase Invoice<strong><?=bk_e($selectedReturn['invoice_no'])?></strong></span><span>Return Total<strong>₹<?=number_format((float)$selectedReturn['grand_total'],2)?></strong></span></div><?php if($selectedReturn['reason']||$selectedReturn['notes']):?><div class="muted">Reason: <?=bk_e($selectedReturn['reason']??'—')?> · Notes: <?=bk_e($selectedReturn['notes']??'—')?></div><?php endif;?></section><?php endif;?>
<section class="panel"><div class="stats"><span>Returned Product Lines<strong><?=count($items)?></strong></span><span>Total Returned Qty<strong><?=number_format($totalQty,3)?></strong></span><span>Total Return Value<strong>₹<?=number_format($totalAmount,2)?></strong></span></div><div class="tablewrap"><table id="returnedProductsTable"><thead><tr><th>Return Date</th><th>Return No.</th><th>Product</th><th>SKU</th><th>Barcode</th><th>HSN</th><th>Color</th><th>Size</th><th>Unit</th><th>Supplier</th><th>Purchase Invoice</th><th>Return Qty</th><th>Purchase Rate</th><th>GST %</th><th>Return Amount</th><th>Reason</th></tr></thead><tbody><?php if(!$items):?><tr><td colspan="16" class="empty">No returned products found for this business and branch.</td></tr><?php else:foreach($items as $it):?><tr><td><?=bk_e($it['return_date'])?></td><td><?=bk_e($it['return_no'])?></td><td><strong><?=bk_e($it['product_name'])?></strong></td><td><?=bk_e($it['sku'])?></td><td><?=bk_e($it['barcode']??'')?></td><td><?=bk_e($it['hsn']??'')?></td><td><?=bk_e($it['color']??'')?></td><td><?=bk_e($it['size']??'')?></td><td><?=bk_e($it['unit']??'')?></td><td><?=bk_e($it['supplier_name'])?></td><td><?=bk_e($it['invoice_no'])?></td><td class="num"><?=number_format((float)$it['qty'],3)?></td><td class="num">₹<?=number_format((float)$it['purchase_rate'],2)?></td><td class="num"><?=number_format((float)$it['gst_percent'],2)?></td><td class="num">₹<?=number_format((float)$it['line_total'],2)?></td><td><?=bk_e($it['reason']??'')?></td></tr><?php endforeach;endif;?></tbody></table></div></section></main><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-cards.js?v=1" defer></script>

<script>
(function(){
 const input=document.getElementById('returnProductSearch');
 const table=document.getElementById('returnedProductsTable');
 if(!input||!table||!table.tBodies.length)return;
 const rows=Array.from(table.tBodies[0].rows).filter(row=>!row.querySelector('.empty'));
 let emptyRow=null;
 function applySearch(){
   const term=String(input.value||'').toLocaleLowerCase().trim().replace(/\\s+/g,' ');
   let visible=0;
   rows.forEach(row=>{
     const text=String(row.textContent||'').toLocaleLowerCase().replace(/\\s+/g,' ');
     const show=!term||text.includes(term);
     row.hidden=!show;
     row.classList.toggle('bk-return-search-hidden',!show);
     const card=document.querySelector('.bk-return-product-card[data-row-index="'+rows.indexOf(row)+'"]');
     if(card)card.hidden=!show;
     if(show)visible++;
   });
   if(!emptyRow){
     emptyRow=document.createElement('tr');
     emptyRow.innerHTML='<td colspan="16" class="empty">No matching returned products found.</td>';
     table.tBodies[0].appendChild(emptyRow);
   }
   emptyRow.hidden=visible!==0;
 }
 input.addEventListener('input',applySearch);
 input.addEventListener('search',applySearch);
 input.addEventListener('change',applySearch);
 applySearch();
})();
</script>

<style id="bk-return-product-real-cards">
#returnedProductsTable{display:none!important}
.bk-return-product-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;width:100%}
.bk-return-product-card{min-width:0;background:#fff;border:1px solid #9fc5da;border-radius:8px;padding:13px;box-shadow:0 2px 6px #31576c18}
.bk-return-product-card[hidden]{display:none!important}
.bk-return-product-card .bk-card-title{padding:10px;background:#edf6fb;border-radius:5px;color:#102b3b;font-size:15px;font-weight:800;margin-bottom:9px;overflow-wrap:anywhere}
.bk-return-product-card .bk-card-meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:8px;color:#176b4b;font-size:11px;font-weight:700}
.bk-return-product-card .bk-card-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 12px}
.bk-return-product-card .bk-card-field{min-width:0;padding:7px 2px;border-bottom:1px solid #e5eef3;overflow-wrap:anywhere}
.bk-return-product-card .bk-card-label{display:block;margin-bottom:3px;color:#547184;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.2px}
.bk-return-product-card .bk-card-value{display:block;color:#172f3c;font-size:12px;font-weight:600}
.bk-return-product-card .bk-card-field.amount .bk-card-value{color:#145b40;font-size:14px;font-weight:800}
.bk-return-product-cards .bk-card-empty{grid-column:1/-1;text-align:center;padding:25px;color:#435c69;background:#fff;border:1px solid #a9c8d9;border-radius:7px}
@media(max-width:760px){.bk-return-product-cards{grid-template-columns:minmax(0,1fr)}}
@media(max-width:390px){.bk-return-product-card .bk-card-fields{grid-template-columns:minmax(0,1fr)}}
</style>
<script id="bk-returned-product-card-converter">
(function(){
 const table=document.getElementById('returnedProductsTable');
 if(!table||!table.tHead||!table.tBodies.length)return;
 const wrap=table.closest('.tablewrap');
 if(!wrap)return;
 const labels=Array.from(table.tHead.rows[0].cells).map(cell=>(cell.textContent||'').trim());
 const cards=document.createElement('div');
 cards.className='bk-return-product-cards';
 cards.id='bkReturnProductCards';
 wrap.insertBefore(cards,table);
 const rows=Array.from(table.tBodies[0].rows).filter(row=>!row.querySelector('.empty'));
 rows.forEach((row,index)=>{
  const values=Array.from(row.cells).map(cell=>(cell.textContent||'').trim());
  const card=document.createElement('article');
  card.className='bk-return-product-card';
  card.dataset.rowIndex=String(index);
  const title=document.createElement('div');
  title.className='bk-card-title';
  title.textContent=values[2]||'Returned Product';
  card.appendChild(title);
  const meta=document.createElement('div');
  meta.className='bk-card-meta';
  const returnNo=document.createElement('span');returnNo.textContent=values[1]||'—';
  const date=document.createElement('span');date.textContent=values[0]||'—';
  meta.append(returnNo,date);card.appendChild(meta);
  const fields=document.createElement('div');fields.className='bk-card-fields';
  values.forEach((value,i)=>{
   if(i===2)return;
   const field=document.createElement('div');field.className='bk-card-field'+(i===14?' amount':'');
   const label=document.createElement('span');label.className='bk-card-label';label.textContent=labels[i]||'Detail';
   const val=document.createElement('span');val.className='bk-card-value';val.textContent=value||'—';
   field.append(label,val);fields.appendChild(field);
  });
  card.appendChild(fields);cards.appendChild(card);
 });
 const empty=table.tBodies[0].querySelector('.empty');
 if(empty){const message=document.createElement('div');message.className='bk-card-empty';message.textContent=empty.textContent.trim();cards.appendChild(message);}
})();
</script>
</body></html>
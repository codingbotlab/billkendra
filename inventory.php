<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
require_once __DIR__.'/includes/sale-exchange.php';bk_sale_exchange_ensure_schema($db);

/* Ensure full compatible sales schema exists even on a first visit to Inventory. */
$db->query("CREATE TABLE IF NOT EXISTS bk_sales (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(100) NOT NULL,invoice_date DATE NOT NULL,customer_name VARCHAR(180) DEFAULT NULL,customer_phone VARCHAR(30) DEFAULT NULL,
 customer_gstin VARCHAR(15) DEFAULT NULL,customer_state VARCHAR(100) DEFAULT NULL,customer_address VARCHAR(255) DEFAULT NULL,payment_mode VARCHAR(20) NOT NULL DEFAULT 'Cash',
 subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_sales_scope(user_id,business_id,branch_id,invoice_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,sale_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,
 product_name VARCHAR(180) NOT NULL,sku VARCHAR(100) DEFAULT NULL,barcode VARCHAR(100) DEFAULT NULL,qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
 line_total DECIMAL(14,2) NOT NULL DEFAULT 0,INDEX idx_sale_item_sale(sale_id),INDEX idx_sale_item_source(purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_returns (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 sale_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
 tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_sale_return_scope(user_id,business_id,branch_id,return_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_return_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,return_id BIGINT UNSIGNED NOT NULL,sale_item_id BIGINT UNSIGNED NOT NULL,
 purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 INDEX idx_sale_return_item(return_id),INDEX idx_sale_return_source(sale_item_id),INDEX idx_sale_return_purchase_item(purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_product_profiles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 product_key CHAR(64) NOT NULL,description TEXT DEFAULT NULL,image_url VARCHAR(1000) DEFAULT NULL,tags VARCHAR(500) DEFAULT NULL,
 minimum_stock DECIMAL(14,3) NOT NULL DEFAULT 0,reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,opening_stock DECIMAL(14,3) NOT NULL DEFAULT 0,rack_location VARCHAR(120) DEFAULT NULL,
 fabric VARCHAR(120) DEFAULT NULL,pattern VARCHAR(120) DEFAULT NULL,fit_type VARCHAR(100) DEFAULT NULL,gender VARCHAR(50) DEFAULT NULL,season VARCHAR(80) DEFAULT NULL,design_no VARCHAR(100) DEFAULT NULL,
 wholesale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
 UNIQUE KEY uq_product_profile_scope(user_id,business_id,branch_id,product_key),INDEX idx_product_profile_branch(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$businessMap=[];foreach($businesses as $b)$businessMap[(int)$b['id']]=$b['business_name'];if(!isset($businessMap[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$branchMap=[];foreach($branches as $b)$branchMap[(int)$b['id']]=$b['branch_name'];if(!isset($branchMap[$branchId]))$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
$view=(string)($_GET['view']??'summary');if(!in_array($view,['summary','low','ledger'],true))$view='summary';
$search=trim((string)($_GET['q']??''));$from=(string)($_GET['from']??date('Y-m-01'));$to=(string)($_GET['to']??date('Y-m-d'));
if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$from))$from=date('Y-m-01');if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$to))$to=date('Y-m-d');if($from>$to){$tmp=$from;$from=$to;$to=$tmp;}
$items=[];$profiles=[];
if($branchId){
 $q=$db->prepare('SELECT product_key,minimum_stock,reorder_level,opening_stock,rack_location FROM bk_product_profiles WHERE user_id=? AND business_id=? AND branch_id=?');$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$profiles[$x['product_key']]=$x;$q->close();
 $sql="SELECT i.*,p.invoice_no,p.invoice_date,
   i.qty-COALESCE(pr.qty,0)-COALESCE(si.qty,0)+COALESCE(sr.qty,0)+COALESCE(er.qty,0)-COALESCE(en.qty,0) current_stock
   FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id
   LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_purchase_return_items GROUP BY purchase_item_id) pr ON pr.purchase_item_id=i.id
   LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_sale_items GROUP BY purchase_item_id) si ON si.purchase_item_id=i.id
   LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_sale_return_items GROUP BY purchase_item_id) sr ON sr.purchase_item_id=i.id
   LEFT JOIN (SELECT eri.purchase_item_id,SUM(eri.qty) qty FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE ex.user_id=? AND ex.business_id=? AND ex.branch_id=? GROUP BY eri.purchase_item_id) er ON er.purchase_item_id=i.id
   LEFT JOIN (SELECT eni.purchase_item_id,SUM(eni.qty) qty FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE exn.user_id=? AND exn.business_id=? AND exn.branch_id=? GROUP BY eni.purchase_item_id) en ON en.purchase_item_id=i.id
   WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? ORDER BY i.product_name,i.color,i.size,p.invoice_date";
 $q=$db->prepare($sql);$q->bind_param('iiiiiiiii',$uid,$businessId,$branchId,$uid,$businessId,$branchId,$uid,$businessId,$branchId);$q->execute();$rs=$q->get_result();$grouped=[];
 while($x=$rs->fetch_assoc()){
  $sku=(string)($x['sku']??'');$barcode=(string)($x['barcode']??'');
  $identity=$sku!==''?'sku:'.strtolower($sku):($barcode!==''?'barcode:'.strtolower($barcode):'name:'.strtolower((string)$x['product_name']));
  $key=hash('sha256',$identity.'|color:'.strtolower((string)$x['color']).'|size:'.strtolower((string)$x['size']));
  if(!isset($grouped[$key])){
   $profile=$profiles[$key]??[];
   $grouped[$key]=['product_key'=>$key,'product_name'=>$x['product_name'],'sku'=>$x['sku'],'barcode'=>$x['barcode'],'hsn'=>$x['hsn'],'category'=>$x['category'],'brand'=>$x['brand'],'color'=>$x['color'],'size'=>$x['size'],'unit'=>$x['unit'],'stock'=>0.0,'stock_value'=>0.0,'purchase_rate'=>0.0,'sale_rate'=>(float)$x['sale_rate'],'batch_count'=>0,'minimum_stock'=>(float)($profile['minimum_stock']??0),'reorder_level'=>(float)($profile['reorder_level']??0),'rack_location'=>(string)($profile['rack_location']??'')];
  }
  $qty=(float)$x['current_stock'];$grouped[$key]['stock']+=$qty;$grouped[$key]['stock_value']+=$qty*(float)$x['purchase_rate'];$grouped[$key]['purchase_rate']+=(float)$x['purchase_rate'];$grouped[$key]['batch_count']++;
 }
 $q->close();
 foreach($grouped as $row){$row['purchase_rate']=$row['batch_count']>0?$row['purchase_rate']/$row['batch_count']:0;$row['threshold']=$row['reorder_level']>0?$row['reorder_level']:$row['minimum_stock'];$row['is_low']=$row['threshold']>0&&$row['stock']<=$row['threshold'];$items[]=$row;}
}
$filtered=array_values(array_filter($items,static function($r)use($view,$search){if($view==='low'&&!$r['is_low'])return false;if($search!==''){ $hay=implode(' ',[$r['product_name'],$r['sku'],$r['barcode'],$r['brand'],$r['category'],$r['color'],$r['size'],$r['rack_location']]);if(stripos($hay,$search)===false)return false;}return true;}));
$totalStock=0.0;$totalValue=0.0;$lowCount=0;foreach($items as $r){$totalStock+=$r['stock'];$totalValue+=$r['stock_value'];if($r['is_low'])$lowCount++;}
$ledger=[];
if($view==='ledger'&&$branchId){
 $queries=[
  ["SELECT p.invoice_date entry_date,'Purchase' movement,p.invoice_no reference_no,i.product_name,i.sku,i.color,i.size,i.qty in_qty,0 out_qty,i.purchase_rate rate FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND p.invoice_date BETWEEN ? AND ?",'purchase'],
  ["SELECT r.return_date entry_date,'Purchase Return' movement,r.return_no reference_no,i.product_name,i.sku,'' color,'' size,0 in_qty,i.qty out_qty,i.purchase_rate rate FROM bk_purchase_return_items i JOIN bk_purchase_returns r ON r.id=i.return_id WHERE r.user_id=? AND r.business_id=? AND r.branch_id=? AND r.return_date BETWEEN ? AND ?",'purchase-return'],
  ["SELECT s.invoice_date entry_date,'Sale' movement,s.invoice_no reference_no,i.product_name,i.sku,'' color,'' size,0 in_qty,i.qty out_qty,i.sale_rate rate FROM bk_sale_items i JOIN bk_sales s ON s.id=i.sale_id WHERE s.user_id=? AND s.business_id=? AND s.branch_id=? AND s.invoice_date BETWEEN ? AND ?",'sale'],
  ["SELECT r.return_date entry_date,'Sale Return' movement,r.return_no reference_no,i.product_name,'' sku,'' color,'' size,i.qty in_qty,0 out_qty,i.sale_rate rate FROM bk_sale_return_items i JOIN bk_sale_returns r ON r.id=i.return_id WHERE r.user_id=? AND r.business_id=? AND r.branch_id=? AND r.return_date BETWEEN ? AND ?",'sale-return'],
  ["SELECT ex.exchange_date entry_date,'Exchange Return' movement,ex.exchange_no reference_no,i.product_name,i.sku,'' color,'' size,i.qty in_qty,0 out_qty,i.sale_rate rate FROM bk_sale_exchange_return_items i JOIN bk_sale_exchanges ex ON ex.id=i.exchange_id WHERE ex.user_id=? AND ex.business_id=? AND ex.branch_id=? AND ex.exchange_date BETWEEN ? AND ?",'exchange-return'],
  ["SELECT ex.exchange_date entry_date,'Exchange Given' movement,ex.exchange_no reference_no,i.product_name,i.sku,'' color,'' size,0 in_qty,i.qty out_qty,i.sale_rate rate FROM bk_sale_exchange_new_items i JOIN bk_sale_exchanges ex ON ex.id=i.exchange_id WHERE ex.user_id=? AND ex.business_id=? AND ex.branch_id=? AND ex.exchange_date BETWEEN ? AND ?",'exchange-given']
 ];
 foreach($queries as [$sql,$label]){$q=$db->prepare($sql);$q->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc()){$x['movement']==='Purchase'||$x['movement']==='Sale Return'?$ledger[]=$x:$ledger[]=$x;}$q->close();}
 usort($ledger,static fn($a,$b)=>strcmp((string)$b['entry_date'],(string)$a['entry_date'])?:strcmp((string)$b['reference_no'],(string)$a['reference_no']));
 if($search!=='')$ledger=array_values(array_filter($ledger,static fn($r)=>stripos(implode(' ',[$r['product_name'],$r['sku'],$r['reference_no'],$r['movement'],$r['color'],$r['size']]),$search)!==false));
}
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inventory | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px system-ui,Arial}.top{background:#172b25;color:#fff;padding:15px 22px;display:flex;justify-content:space-between}.top a{color:#fff;text-decoration:none;font-weight:700}.wrap{padding:20px;max-width:1700px;margin:auto}.head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}.head h1{font-size:22px;margin:0 0 4px}.muted{color:#79857e;font-size:11px}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:15px;margin-bottom:14px}.filters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;align-items:end}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:6px}.field input,.field select{width:100%;padding:10px;border:1px solid #dce4dd;border-radius:5px;background:#fff}.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 13px;border:0;border-radius:5px;background:#176b4b;color:#fff;text-decoration:none;font-weight:700;font-size:11px;cursor:pointer}.btn.light{background:#edf2ed;color:#526057}.btn.warn{background:#fff4df;color:#8a5c16}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:14px}.metric{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:14px}.metric span{font-size:11px;color:#7a867e}.metric strong{display:block;font-size:20px;margin-top:5px}.tabs{display:flex;gap:6px;flex-wrap:wrap}.tabs a{padding:9px 12px;background:#eaf0eb;color:#536057;text-decoration:none;border-radius:5px;font-size:11px;font-weight:700}.tabs a.active{background:#176b4b;color:#fff}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:980px}th,td{padding:10px;border-bottom:1px solid #edf1ed;text-align:left;font-size:11px}th{background:#f8faf8;color:#758178;white-space:nowrap}td.num{text-align:right;font-variant-numeric:tabular-nums}.pill{display:inline-block;padding:4px 7px;border-radius:10px;background:#eef5ef;color:#286443;font-weight:700}.pill.low{background:#fff0ed;color:#a33e35}.empty{text-align:center;padding:35px;color:#89948d}@media(max-width:850px){.wrap{padding:12px}.filters{grid-template-columns:1fr 1fr}.cards{grid-template-columns:1fr 1fr}.top{padding:13px}}@media(max-width:480px){.filters{grid-template-columns:1fr}.cards{grid-template-columns:1fr 1fr}}
</style><link rel="stylesheet" href="/assets/css/responsive.css?v=3"></head><body>
<header class="top"><a href="/dashboard.php">BillKendra · Inventory</a><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header><?php require __DIR__.'/includes/main-nav.php';?>
<main class="wrap"><div class="head"><div><h1><?= $view==='ledger'?'Stock Movement Ledger':($view==='low'?'Low Stock':'Stock Summary')?></h1><div class="muted"><?=bk_e($businessMap[$businessId]??'Business')?> / <?=bk_e($branchMap[$branchId]??'No Branch')?> · Stock from purchases, returns and sales</div></div><div class="tabs"><a class="<?=$view==='summary'?'active':''?>" href="/inventory.php?view=summary&business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Stock Summary</a><a class="<?=$view==='low'?'active':''?>" href="/inventory.php?view=low&business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Low Stock (<?=number_format($lowCount)?>)</a><a class="<?=$view==='ledger'?'active':''?>" href="/inventory.php?view=ledger&business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Stock Ledger</a></div></div>
<div class="cards"><div class="metric"><span>Product Variants</span><strong><?=number_format(count($items))?></strong></div><div class="metric"><span>Available Quantity</span><strong><?=number_format($totalStock,2)?></strong></div><div class="metric"><span>Low Stock Variants</span><strong><?=number_format($lowCount)?></strong></div><div class="metric"><span>Purchase Value of Stock</span><strong>₹<?=number_format($totalValue,2)?></strong></div></div>
<section class="panel"><form method="get" class="filters"><input type="hidden" name="view" value="<?=bk_e($view)?>"><div class="field"><label>Business</label><select name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=$b['id']?>" <?=$businessId===(int)$b['id']?'selected':''?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch</label><select name="branch_id"><?php foreach($branches as $b):?><option value="<?=$b['id']?>" <?=$branchId===(int)$b['id']?'selected':''?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Search product / SKU / Barcode</label><input name="q" value="<?=bk_e($search)?>" placeholder="Name, SKU, barcode, color, size"></div><?php if($view==='ledger'):?><div class="field"><label>From Date</label><input type="date" name="from" value="<?=bk_e($from)?>"></div><div class="field"><label>To Date</label><input type="date" name="to" value="<?=bk_e($to)?>"></div><?php endif;?><div><button class="btn" type="submit">Apply Filters</button> <a class="btn light" href="/inventory.php?view=<?=bk_e($view)?>&business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Reset</a></div></form></section>
<section class="panel"><?php if($view==='ledger'):?><?php if(!$ledger):?><div class="empty">No stock movements found for this date range.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Date</th><th>Movement</th><th>Reference</th><th>Product</th><th>SKU</th><th>Variant</th><th>In Qty</th><th>Out Qty</th><th>Rate</th></tr></thead><tbody><?php foreach($ledger as $r):?><tr><td><?=bk_e(date('d-m-Y',strtotime($r['entry_date'])))?></td><td><?=bk_e($r['movement'])?></td><td><?=bk_e($r['reference_no'])?></td><td><strong><?=bk_e($r['product_name'])?></strong></td><td><?=bk_e($r['sku']?:'—')?></td><td><?=bk_e(trim(($r['color']??'').' '.($r['size']??''))?:'—')?></td><td class="num"><?=number_format((float)$r['in_qty'],2)?></td><td class="num"><?=number_format((float)$r['out_qty'],2)?></td><td class="num">₹<?=number_format((float)$r['rate'],2)?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?><?php else:?><?php if(!$filtered):?><div class="empty">No stock products found. Add products through Purchase Invoice.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Product</th><th>SKU / Barcode</th><th>Category / Brand</th><th>Color</th><th>Size</th><th>Rack</th><th>Current Stock</th><th>Reorder At</th><th>Purchase Rate</th><th>Stock Value</th><th>Status</th></tr></thead><tbody><?php foreach($filtered as $r):?><tr><td><strong><?=bk_e($r['product_name'])?></strong></td><td><?=bk_e($r['sku']?:'—')?> / <?=bk_e($r['barcode']?:'—')?></td><td><?=bk_e(trim(($r['category']??'').' / '.($r['brand']??''),' /')?:'—')?></td><td><?=bk_e($r['color']?:'—')?></td><td><?=bk_e($r['size']?:'—')?></td><td><?=bk_e($r['rack_location']?:'—')?></td><td class="num"><?=number_format((float)$r['stock'],2)?> <?=bk_e($r['unit'])?></td><td class="num"><?=$r['threshold']>0?number_format((float)$r['threshold'],2):'—'?></td><td class="num">₹<?=number_format((float)$r['purchase_rate'],2)?></td><td class="num">₹<?=number_format((float)$r['stock_value'],2)?></td><td><?=$r['is_low']?'<span class="pill low">Low Stock</span>':'<span class="pill">In Stock</span>'?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?><?php endif;?></section>
</main><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script></body></html>

<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/sale-exchange.php';

$user=bk_require_login();
$uid=(int)$user['id'];
$db=bk_db();
bk_sale_exchange_ensure_schema($db);

/* Keep legacy Sale Return rows readable; they continue to count as returned stock. */
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_return_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 return_id BIGINT UNSIGNED NOT NULL,
 sale_item_id BIGINT UNSIGNED NOT NULL,
 purchase_item_id BIGINT UNSIGNED NOT NULL,
 product_name VARCHAR(180) NOT NULL,
 qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,
 gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
 line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 INDEX idx_sale_return_item(return_id),
 INDEX idx_sale_return_source(sale_item_id),
 INDEX idx_sale_return_purchase_item(purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$businesses=[];
$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
$owned=array_column($businesses,'business_name','id');if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');
$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));
$valid=array_column($branches,'branch_name','id');if(!isset($valid[$branchId]))$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
require_once __DIR__.'/includes/pos-settings.php';
$posSettings=bk_pos_settings_load($db,$uid,$businessId);
$priceBasis=(string)($posSettings['price_basis']??'sale_rate');
$allowedPaymentModes=[];if(!empty($posSettings['payment_cash']))$allowedPaymentModes[]='Cash';if(!empty($posSettings['payment_upi']))$allowedPaymentModes[]='UPI';if(!empty($posSettings['payment_card']))$allowedPaymentModes[]='Card';if(!$allowedPaymentModes)$allowedPaymentModes=['Cash'];

$error='';$saleId=(int)($_REQUEST['sale_id']??0);
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
    $saleId=(int)($_POST['sale_id']??0);
    $exchangeDate=(string)($_POST['exchange_date']??date('Y-m-d'));
    $reason=trim((string)($_POST['reason']??''));
    $returnInput=$_POST['return_qty']??[];$newInput=$_POST['new_qty']??[];
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$exchangeDate))$error='Select a valid exchange date.';
    elseif(!is_array($returnInput)||!is_array($newInput))$error='Invalid exchange items.';
    elseif(!$branchId)$error='Select a valid branch.';

    $db->begin_transaction();
    try{
        $sale=null;
        if(!$error){
            $q=$db->prepare('SELECT * FROM bk_sales WHERE id=? AND user_id=? AND business_id=? AND branch_id=? FOR UPDATE');
            $q->bind_param('iiii',$saleId,$uid,$businessId,$branchId);$q->execute();$sale=$q->get_result()->fetch_assoc();$q->close();
            if(!$sale)$error='Select a valid original sale invoice.';
        }

        $soldMap=[];
        if(!$error){
            $q=$db->prepare("SELECT si.*,
              si.qty
              - COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri WHERE sri.sale_item_id=si.id),0)
              - COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.sale_item_id=si.id AND ex.user_id=? AND ex.business_id=? AND ex.branch_id=?),0) AS remaining
              FROM bk_sale_items si WHERE si.sale_id=? ORDER BY si.id FOR UPDATE");
            $q->bind_param('iiii',$uid,$businessId,$branchId,$saleId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$soldMap[(int)$x['id']]=$x;$q->close();
        }

        $returnLines=[];$returnedByPid=[];$returnSubtotal=0.0;$returnTax=0.0;$returnTotal=0.0;
        if(!$error){
            foreach($returnInput as $sourceId=>$rawQty){
                $sourceId=(int)$sourceId;$qty=(float)$rawQty;
                if($qty<=0)continue;
                $it=$soldMap[$sourceId]??null;
                if(!$it||$qty>(float)$it['remaining']+0.0001){$error='Returned quantity exceeds the remaining quantity for an original invoice item.';break;}
                $soldQty=max(0.0001,(float)$it['qty']);
                $lineTotal=round(((float)$it['line_total']/$soldQty)*$qty,2);
                $gst=max(0,(float)$it['gst_percent']);
                $tax=$gst>0?$lineTotal*$gst/(100+$gst):0;
                $base=$lineTotal-$tax;
                $returnSubtotal+=$base;$returnTax+=$tax;$returnTotal+=$lineTotal;
                $pid=(int)$it['purchase_item_id'];$returnedByPid[$pid]=($returnedByPid[$pid]??0)+$qty;
                $returnLines[]=['row'=>$it,'qty'=>$qty,'line_total'=>$lineTotal];
            }
            if(!$error&&!$returnLines)$error='Select quantity of at least one product to return.';
        }

        $newLines=[];$newSubtotal=0.0;$newTax=0.0;$newTotal=0.0;
        if(!$error){
            $requestedByPid=[];
            foreach($newInput as $rawPid=>$rawQty){$pid=(int)$rawPid;$qty=(float)$rawQty;if($pid>0&&$qty>0)$requestedByPid[$pid]=($requestedByPid[$pid]??0)+$qty;}
            if(!$requestedByPid)$error='Select at least one replacement product.';
            else{
                ksort($requestedByPid);
                foreach($requestedByPid as $pid=>$qty){
                    $lock=$db->prepare('SELECT pi.id FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id WHERE pi.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=? FOR UPDATE');
                    $lock->bind_param('iiii',$pid,$uid,$businessId,$branchId);$lock->execute();$locked=$lock->get_result()->fetch_assoc();$lock->close();
                    if(!$locked){$error='A selected replacement product does not belong to this branch.';break;}

                    $sql="SELECT pi.id,pi.product_name,pi.sku,pi.barcode,pi.gst_percent,
                      pi.sale_rate,pi.mrp,
                      (pi.qty
                       - COALESCE((SELECT SUM(pri.qty) FROM bk_purchase_return_items pri JOIN bk_purchase_returns pr ON pr.id=pri.return_id WHERE pri.purchase_item_id=pi.id AND pr.user_id=p.user_id AND pr.business_id=p.business_id AND pr.branch_id=p.branch_id),0)
                       - COALESCE((SELECT SUM(si.qty) FROM bk_sale_items si JOIN bk_sales ss ON ss.id=si.sale_id WHERE si.purchase_item_id=pi.id AND ss.user_id=p.user_id AND ss.business_id=p.business_id AND ss.branch_id=p.branch_id),0)
                       + COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id JOIN bk_sales ssr ON ssr.id=srit.sale_id WHERE srit.purchase_item_id=pi.id AND ssr.user_id=p.user_id AND ssr.business_id=p.business_id AND ssr.branch_id=p.branch_id),0)
                       + COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=pi.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)
                       - COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=pi.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)
                      ) AS stock
                      FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id
                      WHERE pi.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=?";
                    $st=$db->prepare($sql);$st->bind_param('iiii',$pid,$uid,$businessId,$branchId);$st->execute();$prod=$st->get_result()->fetch_assoc();$st->close();
                    $available=(float)($prod['stock']??0)+($returnedByPid[$pid]??0);
                    if(!$prod||$qty>$available+0.0001){$error='Insufficient stock for '.($prod['product_name']??'selected product').'. Available: '.number_format(max(0,$available),3);break;}
                    $rate=$priceBasis==='mrp'?(float)$prod['mrp']:(float)$prod['sale_rate'];if($rate<=0)$rate=(float)($prod['sale_rate']?:$prod['mrp']);if($rate<=0){$error='Sale Rate / MRP is not set for '.$prod['product_name'].'.';break;}
                    $gst=max(0,(float)$prod['gst_percent']);$lineTotal=round($qty*$rate,2);$tax=$gst>0?$lineTotal*$gst/(100+$gst):0;$base=$lineTotal-$tax;
                    $newSubtotal+=$base;$newTax+=$tax;$newTotal+=$lineTotal;
                    $newLines[]=['row'=>$prod,'qty'=>$qty,'line_total'=>$lineTotal,'rate'=>$rate];
                }
            }
        }

        if(!$error&&(!$newLines||!$returnLines))$error='An exchange must include returned products and replacement products.';
        $difference=round($newTotal-$returnTotal,2);
        $settlementType='even';$settlementMode='';$refundAmount=0.0;$creditAmount=0.0;
        if(!$error&&$difference>0.009){
            $settlementType='collect';
            $settlementMode=(string)($_POST['payment_mode']??'Cash');
            if(!in_array($settlementMode,$allowedPaymentModes,true))$error='Select a valid payment mode for the additional amount.';
        }elseif(!$error&&$difference< -0.009){
            $settlementMode=(string)($_POST['refund_method']??'cash_refund');
            if($settlementMode==='cash_refund'){$settlementType='cash_refund';$refundAmount=abs($difference);}
            elseif($settlementMode==='customer_credit'){if(trim((string)($sale['customer_name']??''))==='')$error='Customer Credit requires a customer name on the original invoice.';else{$settlementType='customer_credit';$creditAmount=abs($difference);}}
            else $error='Select Cash Refund or Customer Credit for the balance amount.';
        }

        if(!$error){
            $exchangeNo='BK-EX-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(3)));
            $exchangeDateValue=$exchangeDate;$originalInvoice=(string)$sale['invoice_no'];$customerName=(string)($sale['customer_name']??'');$customerPhone=(string)($sale['customer_phone']??'');
            $returnSubtotal=round($returnSubtotal,2);$returnTax=round($returnTax,2);$returnTotal=round($returnTotal,2);
            $newSubtotal=round($newSubtotal,2);$newTax=round($newTax,2);$newTotal=round($newTotal,2);
            $difference=round($difference,2);$reasonValue=$reason;
            $q=$db->prepare("INSERT INTO bk_sale_exchanges
              (user_id,business_id,branch_id,sale_id,exchange_no,exchange_date,original_invoice_no,customer_name,customer_phone,
               return_subtotal,return_tax_total,return_total,replacement_subtotal,replacement_tax_total,replacement_total,
               difference_amount,settlement_type,settlement_mode,refund_amount,credit_amount,reason)
              VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $q->bind_param('iiiisssssdddddddssdds',$uid,$businessId,$branchId,$saleId,$exchangeNo,$exchangeDateValue,$originalInvoice,$customerName,$customerPhone,
                $returnSubtotal,$returnTax,$returnTotal,$newSubtotal,$newTax,$newTotal,$difference,$settlementType,$settlementMode,$refundAmount,$creditAmount,$reasonValue);
            if(!$q->execute())throw new RuntimeException($q->error);$exchangeId=(int)$q->insert_id;$q->close();

            $iq=$db->prepare('INSERT INTO bk_sale_exchange_return_items(exchange_id,sale_item_id,purchase_item_id,product_name,sku,barcode,qty,sale_rate,gst_percent,line_total) VALUES(?,?,?,?,?,?,?,?,?,?)');
            foreach($returnLines as $line){$it=$line['row'];$saleItemId=(int)$it['id'];$purchaseItemId=(int)$it['purchase_item_id'];$productName=(string)$it['product_name'];$sku=(string)($it['sku']??'');$barcode=(string)($it['barcode']??'');$qty=$line['qty'];$rate=(float)$it['sale_rate'];$gst=(float)$it['gst_percent'];$amount=$line['line_total'];$iq->bind_param('iiisssdddd',$exchangeId,$saleItemId,$purchaseItemId,$productName,$sku,$barcode,$qty,$rate,$gst,$amount);if(!$iq->execute())throw new RuntimeException($iq->error);}
            $iq->close();

            $nq=$db->prepare('INSERT INTO bk_sale_exchange_new_items(exchange_id,purchase_item_id,product_name,sku,barcode,qty,sale_rate,gst_percent,line_total) VALUES(?,?,?,?,?,?,?,?,?)');
            foreach($newLines as $line){$it=$line['row'];$purchaseItemId=(int)$it['id'];$productName=(string)$it['product_name'];$sku=(string)($it['sku']??'');$barcode=(string)($it['barcode']??'');$qty=$line['qty'];$rate=$line['rate'];$gst=(float)$it['gst_percent'];$amount=$line['line_total'];$nq->bind_param('iisssdddd',$exchangeId,$purchaseItemId,$productName,$sku,$barcode,$qty,$rate,$gst,$amount);if(!$nq->execute())throw new RuntimeException($nq->error);}
            $nq->close();
            $db->commit();
            bk_redirect('/sale_exchange_invoice.php?id='.$exchangeId.'&business_id='.$businessId.'&branch_id='.$branchId);
        }
        $db->rollback();
    }catch(Throwable $e){
        $db->rollback();
        $error='Sale Exchange save nahi ho paya. '.$e->getMessage();
    }
}

$chosen=null;$sold=[];
if($saleId){
    $q=$db->prepare('SELECT * FROM bk_sales WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');
    $q->bind_param('iiii',$saleId,$uid,$businessId,$branchId);$q->execute();$chosen=$q->get_result()->fetch_assoc();$q->close();
    if($chosen){
        $q=$db->prepare("SELECT si.*,
          si.qty-COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri WHERE sri.sale_item_id=si.id),0)
          -COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.sale_item_id=si.id AND ex.user_id=? AND ex.business_id=? AND ex.branch_id=?),0) AS remaining
          FROM bk_sale_items si WHERE si.sale_id=? ORDER BY si.id");
        $q->bind_param('iiii',$uid,$businessId,$branchId,$saleId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$sold[]=$x;$q->close();
    }else{$saleId=0;}
}
$sales=[];$q=$db->prepare('SELECT id,invoice_no,invoice_date,customer_name,customer_phone,grand_total FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY id DESC LIMIT 300');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$sales[]=$x;$q->close();

$availableProducts=[];
$productSql="SELECT pi.id,pi.product_name,pi.sku,pi.barcode,pi.color,pi.size,pi.gst_percent,pi.sale_rate,pi.mrp,
 (pi.qty
  - COALESCE((SELECT SUM(pri.qty) FROM bk_purchase_return_items pri JOIN bk_purchase_returns pr ON pr.id=pri.return_id WHERE pri.purchase_item_id=pi.id AND pr.user_id=p.user_id AND pr.business_id=p.business_id AND pr.branch_id=p.branch_id),0)
  - COALESCE((SELECT SUM(si.qty) FROM bk_sale_items si JOIN bk_sales ss ON ss.id=si.sale_id WHERE si.purchase_item_id=pi.id AND ss.user_id=p.user_id AND ss.business_id=p.business_id AND ss.branch_id=p.branch_id),0)
  + COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id JOIN bk_sales ssr ON ssr.id=srit.sale_id WHERE srit.purchase_item_id=pi.id AND ssr.user_id=p.user_id AND ssr.business_id=p.business_id AND ssr.branch_id=p.branch_id),0)
  + COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=pi.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)
  - COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=pi.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)
 ) AS stock
 FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id
 WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? HAVING stock>0 ORDER BY pi.product_name,pi.color,pi.size LIMIT 800";
$q=$db->prepare($productSql);$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc()){$x['exchange_rate']=$priceBasis==='mrp'?(float)$x['mrp']:(float)$x['sale_rate'];if($x['exchange_rate']<=0)$x['exchange_rate']=(float)($x['sale_rate']?:$x['mrp']);$availableProducts[]=$x;}$q->close();
$businessName=(string)($owned[$businessId]??'');$branchName=(string)($valid[$branchId]??'');
?>
<!doctype html><html lang="en"><head>
<?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sale Exchange | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial}.top{height:54px;background:#172b25;color:#fff;padding:0 20px;display:flex;align-items:center}.logo{font-size:19px;color:#fff;font-weight:bold;text-decoration:none}.logo b{color:#b7e47d}.wrap{padding:18px;max-width:1500px;margin:auto}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}.head h1{margin:0;font-size:21px}.muted{font-size:11px;color:#78847d}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:7px;padding:15px;margin-bottom:14px}.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:8px 12px;background:#176b4b;color:#fff!important;text-decoration:none;border:0;border-radius:4px;cursor:pointer;font-weight:bold;font-size:12px}.btn.alt{background:#65746a;color:#fff!important}.field label{display:block;font-size:11px;font-weight:bold;margin-bottom:5px}.field input,.field select{width:100%;min-width:0;padding:9px;border:1px solid #d6dfd7;border-radius:4px;background:#fff;color:#243129}.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.tablewrap{overflow:auto;width:100%}table{border-collapse:collapse;width:100%;min-width:650px}th,td{text-align:left;padding:9px;border-bottom:1px solid #e8eee9;font-size:11px;vertical-align:middle}th{background:#f4f8f4;white-space:nowrap}.qty-input{width:82px;padding:7px;border:1px solid #ccd8cf;border-radius:4px}.msg{padding:10px 12px;border-radius:5px;background:#fff0ee;color:#a33;margin-bottom:12px}.info{padding:10px 12px;background:#edf7ed;border-radius:5px;margin-bottom:12px}.section-title{font-size:14px;margin:0 0 10px}.total-strip{display:flex;flex-wrap:wrap;gap:18px;padding:12px;background:#f5f8f5;border:1px solid #e2eae3;border-radius:5px;margin:12px 0}.total-strip span{display:block;color:#6f7e73;font-size:11px}.total-strip strong{display:block;font-size:16px;margin-top:3px}.settlement{padding:12px;border:1px solid #dce6de;border-radius:5px;background:#fbfdfb}.hide{display:none!important}.search{max-width:360px}@media(max-width:720px){.wrap{padding:10px}.grid{grid-template-columns:1fr}.panel{padding:11px}.total-strip{gap:12px}.head h1{font-size:18px}.qty-input{width:72px}}
</style></head><body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap">
<div class="head"><div><h1>Sale Exchange</h1><div class="muted"><?=bk_e($businessName)?> · <?=bk_e($branchName)?> — Return old products and issue replacement products on a separate exchange bill.</div></div><div><a class="btn alt" href="/sale_exchanges.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-journal-text"></i> Exchange Register</a><a class="btn alt" href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Sale Invoices</a></div></div>
<?php if($error):?><div class="msg"><?=bk_e($error)?></div><?php endif;?>
<?php if(!$chosen):?>
<section class="panel"><h3 class="section-title">Select Original Sale Invoice</h3><div class="field search"><label>Search Invoice / Customer / Mobile</label><input type="search" id="invoiceSearch" placeholder="Type invoice number or customer name"></div><div class="tablewrap" style="margin-top:10px"><table id="invoiceList"><thead><tr><th>Invoice No.</th><th>Date</th><th>Customer</th><th>Mobile</th><th>Bill Amount</th><th>Select</th></tr></thead><tbody>
<?php foreach($sales as $s):?><tr data-search="<?=bk_e(strtolower($s['invoice_no'].' '.$s['customer_name'].' '.$s['customer_phone']))?>"><td><b><?=bk_e($s['invoice_no'])?></b></td><td><?=bk_e($s['invoice_date'])?></td><td><?=bk_e($s['customer_name']?:'Cash Customer')?></td><td><?=bk_e($s['customer_phone']??'')?></td><td>₹<?=number_format((float)$s['grand_total'],2)?></td><td><a class="btn" href="/sale_return.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&sale_id=<?=(int)$s['id']?>">Select Invoice</a></td></tr><?php endforeach;?>
<?php if(!$sales):?><tr><td colspan="6">No sale invoices found in this branch.</td></tr><?php endif;?></tbody></table></div></section>
<?php else:?>
<section class="panel">
<div class="info"><b>Original Invoice:</b> <?=bk_e($chosen['invoice_no'])?> &nbsp;·&nbsp; <b>Date:</b> <?=bk_e($chosen['invoice_date'])?> &nbsp;·&nbsp; <b>Customer:</b> <?=bk_e($chosen['customer_name']?:'Cash Customer')?> &nbsp;·&nbsp; <b>Mobile:</b> <?=bk_e($chosen['customer_phone']??'')?></div>
<form method="post" id="exchangeForm">
<input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
<input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><input type="hidden" name="sale_id" value="<?=$saleId?>">
<div class="grid">
 <div class="field"><label>Exchange Date *</label><input type="date" name="exchange_date" value="<?=bk_e(date('Y-m-d'))?>" required></div>
 <div class="field" style="grid-column:span 2"><label>Reason / Notes</label><input name="reason" maxlength="255" placeholder="Reason for exchange (optional)"></div>
</div>
<h3 class="section-title" style="margin-top:16px">1. Products Returned by Customer</h3>
<div class="field search" style="margin-bottom:8px"><label>Search Original Items</label><input type="search" id="returnSearch" placeholder="Product name / SKU / barcode"></div>
<div class="tablewrap"><table id="returnTable"><thead><tr><th>Product</th><th>SKU</th><th>Sold Qty</th><th>Previously Returned</th><th>Available Qty</th><th>Original Rate</th><th>Return Qty</th><th>Return Value</th></tr></thead><tbody>
<?php foreach($sold as $it):$already=max(0,(float)$it['qty']-(float)$it['remaining']);$unit=(float)$it['qty']>0?(float)$it['line_total']/(float)$it['qty']:0;?>
<tr data-search="<?=bk_e(strtolower($it['product_name'].' '.($it['sku']??'').' '.($it['barcode']??'')))?>" data-unit-total="<?=number_format($unit,6,'.','')?>">
<td><b><?=bk_e($it['product_name'])?></b><div class="muted"><?=bk_e($it['barcode']??'')?></div></td><td><?=bk_e($it['sku']??'')?></td><td><?=number_format((float)$it['qty'],0)?></td><td><?=number_format($already,0)?></td><td><?=number_format((float)$it['remaining'],0)?></td><td>₹<?=number_format((float)$it['sale_rate'],2)?></td>
<td><input class="qty-input return-qty" type="number" name="return_qty[<?=(int)$it['id']?>]" min="0" max="<?=max(0,(float)$it['remaining'])?>" step="1" value="0" <?=((float)$it['remaining']<=0?'disabled':'')?>></td><td class="return-line">₹0.00</td></tr>
<?php endforeach;?><?php if(!$sold):?><tr><td colspan="8">No items found in this invoice.</td></tr><?php endif;?></tbody></table></div>

<h3 class="section-title" style="margin-top:18px">2. Replacement Products Given to Customer</h3>
<div class="field search" style="margin-bottom:8px"><label>Search Available Products</label><input type="search" id="newSearch" placeholder="Product name / SKU / barcode / size"></div>
<div class="tablewrap"><table id="newTable"><thead><tr><th>Replacement Product</th><th>SKU / Barcode</th><th>Available Stock</th><th>Sale Rate</th><th>GST</th><th>Give Qty</th><th>Replacement Value</th></tr></thead><tbody>
<?php foreach($availableProducts as $p):?><tr data-search="<?=bk_e(strtolower($p['product_name'].' '.($p['sku']??'').' '.($p['barcode']??'').' '.($p['color']??'').' '.($p['size']??'')))?>" data-rate="<?=number_format((float)$p['exchange_rate'],6,'.','')?>">
<td><b><?=bk_e($p['product_name'])?></b><div class="muted"><?=bk_e(trim(($p['color']??'').' '.($p['size']??'')))?></div></td><td><?=bk_e($p['sku']??'')?> <div class="muted"><?=bk_e($p['barcode']??'')?></div></td><td><?=number_format((float)$p['stock'],0)?></td><td>₹<?=number_format((float)$p['exchange_rate'],2)?></td><td><?=number_format((float)$p['gst_percent'],2)?>%</td>
<td><input class="qty-input new-qty" type="number" name="new_qty[<?=(int)$p['id']?>]" min="0" max="<?=max(0,(float)$p['stock'])?>" step="1" value="0" <?=((float)$p['stock']<=0?'disabled':'')?>></td><td class="new-line">₹0.00</td></tr>
<?php endforeach;?><?php if(!$availableProducts):?><tr><td colspan="7">No replacement stock available in this branch.</td></tr><?php endif;?></tbody></table></div>

<div class="total-strip">
 <div><span>Returned Product Value</span><strong id="returnTotal">₹0.00</strong></div>
 <div><span>Replacement Product Value</span><strong id="newTotal">₹0.00</strong></div>
 <div><span>Difference</span><strong id="differenceTotal">₹0.00</strong></div>
</div>
<div class="settlement" id="collectBox">
 <b>Additional Amount to Collect</b>
 <div class="grid" style="margin-top:8px"><div class="field"><label>Payment Mode</label><select name="payment_mode"><option>Cash</option><option>UPI</option><option>Card</option><option>Bank</option></select></div><div class="field"><label>Amount to Collect</label><input id="collectAmount" readonly value="₹0.00"></div></div>
</div>
<div class="settlement hide" id="refundBox">
 <b>Amount to Settle with Customer</b>
 <div class="grid" style="margin-top:8px"><div class="field"><label>Refund / Credit Method</label><select name="refund_method"><option value="cash_refund">Cash Refund</option><?php if(trim((string)($chosen['customer_name']??''))!==''):?><option value="customer_credit">Customer Credit Note</option><?php endif;?></select></div><div class="field"><label>Amount</label><input id="refundAmount" readonly value="₹0.00"></div></div>
</div>
<div class="info hide" id="evenBox">Returned and replacement product values are equal. No additional payment or refund is required.</div>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px"><button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Save Exchange &amp; Generate Bill</button><a class="btn alt" href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Cancel</a></div>
</form>
</section>
<?php endif;?>
</main>
<script>
(()=> {
 const money=n=>'₹'+(Number(n)||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
 const returnSearch=document.getElementById('returnSearch'),newSearch=document.getElementById('newSearch');
 function filter(input,table){if(!input||!table)return;input.addEventListener('input',()=>{const term=input.value.trim().toLowerCase();table.querySelectorAll('tbody tr[data-search]').forEach(row=>row.hidden=!row.dataset.search.includes(term));});}
 filter(document.getElementById('invoiceSearch'),document.getElementById('invoiceList'));
 filter(returnSearch,document.getElementById('returnTable'));filter(newSearch,document.getElementById('newTable'));
 const form=document.getElementById('exchangeForm');if(!form)return;
 const collectBox=document.getElementById('collectBox'),refundBox=document.getElementById('refundBox'),evenBox=document.getElementById('evenBox');
 function calculate(){
  let returned=0,replacement=0,returnCount=0,newCount=0;
  document.querySelectorAll('#returnTable .return-qty').forEach(input=>{const tr=input.closest('tr'),qty=Math.max(0,Number(input.value)||0),max=Number(input.max)||0; if(qty>max)input.value=max;const amount=Math.max(0,Number(input.value)||0)*(Number(tr.dataset.unitTotal)||0);tr.querySelector('.return-line').textContent=money(amount);returned+=amount;if(Number(input.value)>0)returnCount++;});
  document.querySelectorAll('#newTable .new-qty').forEach(input=>{const tr=input.closest('tr'),qty=Math.max(0,Number(input.value)||0),max=Number(input.max)||0;if(qty>max)input.value=max;const amount=Math.max(0,Number(input.value)||0)*(Number(tr.dataset.rate)||0);tr.querySelector('.new-line').textContent=money(amount);replacement+=amount;if(Number(input.value)>0)newCount++;});
  const diff=Math.round((replacement-returned)*100)/100;
  document.getElementById('returnTotal').textContent=money(returned);document.getElementById('newTotal').textContent=money(replacement);
  document.getElementById('differenceTotal').textContent=(diff>0?'+':diff<0?'-':'')+money(Math.abs(diff));
  collectBox.classList.toggle('hide',diff<=0.009);refundBox.classList.toggle('hide',diff>=-0.009);evenBox.classList.toggle('hide',Math.abs(diff)>0.009);
  document.getElementById('collectAmount').value=money(Math.max(0,diff));document.getElementById('refundAmount').value=money(Math.max(0,-diff));
  return {returned,replacement,returnCount,newCount};
 }
 form.querySelectorAll('.return-qty,.new-qty').forEach(input=>input.addEventListener('input',calculate));
 form.addEventListener('submit',e=>{const x=calculate();if(!x.returnCount){e.preventDefault();alert('Select at least one returned product.');return;}if(!x.newCount){e.preventDefault();alert('Select at least one replacement product.');return;}});
 calculate();
})();
</script>
<script src="/assets/js/mobile-cards.js?v=2" defer></script>
</body></html>

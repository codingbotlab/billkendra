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
*{box-sizing:border-box}
#newTable tbody tr[hidden],#returnTable tbody tr[hidden],#invoiceList tbody tr[hidden]{display:none!important}
.replacement-pos-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,.9fr);gap:12px;align-items:start}
.replacement-search-pane,.selected-replacement-pane{min-width:0;border:1px solid #e1e9e2;border-radius:7px;padding:10px;background:#fff}
.selected-replacement-pane{position:sticky;top:10px;min-height:150px}
#newTable tbody tr{cursor:pointer}
#newTable tbody tr.bk-selected{background:#edf8ef}
.selected-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;padding:9px 4px;border-bottom:1px solid #e7ede8;font-size:11px}
.selected-item:last-child{border-bottom:0}
.selected-item .selected-qty{display:flex;align-items:center;gap:5px;margin-top:6px}
.selected-item .selected-qty input{width:58px;height:28px;border:1px solid #cbd8ce;border-radius:4px;text-align:center}
.selected-item .remove-selected{background:#dc3545;color:#fff;border:0;border-radius:4px;padding:4px 7px;cursor:pointer}
@media(max-width:760px){.replacement-pos-grid{grid-template-columns:1fr}.selected-replacement-pane{position:static}}

#newTable tr[hidden],#returnTable tr[hidden],#invoiceList tr[hidden]{display:none!important}
#newTable tbody tr[data-search]{cursor:pointer}#newTable tbody tr.bk-selected{background:#eaf6ed;outline:1px solid #198754}
.selected-item{display:flex;justify-content:space-between;gap:12px;padding:7px 9px;border-bottom:1px solid #e7ede8;font-size:11px}.selected-item:last-child{border-bottom:0}.selected-item b{color:#244333}
body{margin:0;background:#f2f5f2;color:#23342b;font:13px Inter,Arial,sans-serif}
.top{height:54px;background:#172b25;color:#fff;padding:0 20px;display:flex;align-items:center}
.logo{font-size:19px;color:#fff;font-weight:800;text-decoration:none}.logo b{color:#b7e47d}
.wrap{width:100%;max-width:1600px;margin:0 auto;padding:14px 18px 24px}
.head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.head h1{margin:0;font-size:21px;font-weight:800;letter-spacing:-.3px}
.muted{font-size:11px;color:#78847d}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:32px;padding:6px 11px;background:#198754;color:#fff!important;text-decoration:none;border:0;border-radius:5px;cursor:pointer;font-weight:700;font-size:11px;white-space:nowrap}
.btn:hover{background:#146c43;color:#fff!important}.btn.alt{background:#64756b;color:#fff!important}.btn.alt:hover{background:#4d5e54}
.head>div:last-child{display:flex;gap:7px;flex-wrap:wrap}
.panel{background:#fff;border:1px solid #dfe7e1;border-radius:8px;padding:13px;margin-bottom:12px;box-shadow:0 2px 8px rgba(25,50,34,.035)}
.info{padding:10px 12px;background:#edf7ef;border:1px solid #d6eadb;border-radius:6px;margin-bottom:11px;line-height:1.6;font-size:11px}
.msg{padding:10px 12px;border-radius:6px;background:#fff0ee;color:#a33;margin-bottom:12px}
.field label{display:block;font-size:11px;font-weight:750;margin-bottom:5px;color:#526057}
.field input,.field select{width:100%;min-width:0;height:35px;padding:7px 9px;border:1px solid #d5dfd7;border-radius:5px;background:#fff;color:#243129;font:12px inherit}
.field input:focus,.field select:focus{outline:0;border-color:#4a9569;box-shadow:0 0 0 3px #19875418}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
.section-title{font-size:13px;font-weight:800;margin:0 0 9px;color:#244333}
.exchange-columns{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;margin-top:13px}
.exchange-column{min-width:0;border:1px solid #e0e8e2;border-radius:7px;padding:11px;background:#fcfdfc}
.exchange-column .section-title{display:flex;align-items:center;gap:7px;min-height:24px}
.exchange-column .section-title:before{content:"";width:4px;height:17px;border-radius:4px;background:#198754}
.exchange-column .search{margin-bottom:8px}
.search{max-width:none}
.search input{height:37px;padding-left:34px;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%2379877e' viewBox='0 0 16 16'%3E%3Cpath d='M11 6.5a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0m-.82 4.39a5.5 5.5 0 1 1 .71-.71l3.47 3.47-.71.71z'/%3E%3C/svg%3E") no-repeat 11px center}
.tablewrap{overflow:auto;width:100%;border:1px solid #e7ede8;border-radius:6px;background:#fff}
table{border-collapse:collapse;width:100%;min-width:620px}
th,td{text-align:left;padding:7px 8px;border-bottom:1px solid #e9efea;font-size:10.5px;vertical-align:middle}
th{background:#f1f6f2;color:#526257;font-size:10px;font-weight:800;white-space:nowrap;position:sticky;top:0;z-index:1}
tbody tr:hover{background:#f8fbf8}
.qty-input{width:66px;max-width:100%;height:30px;padding:5px 6px;border:1px solid #cbd8ce;border-radius:4px;text-align:center;font-weight:700;color:#203a2c}
.qty-input:focus{outline:0;border-color:#198754;box-shadow:0 0 0 2px #1987541a}
.total-strip{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;padding:10px;background:#f3f7f4;border:1px solid #e0e9e2;border-radius:6px;margin:12px 0}
.total-strip>div{padding:5px 9px;border-right:1px solid #dfe8e1}.total-strip>div:last-child{border:0}
.total-strip span{display:block;color:#6f7e73;font-size:10px}.total-strip strong{display:block;font-size:17px;margin-top:3px;color:#203a2c}
.settlement{padding:11px;border:1px solid #dce6de;border-radius:6px;background:#fbfdfb}
.settlement b{font-size:12px;color:#244333}
.hide{display:none!important}
#exchangeForm>.grid{padding:10px;background:#f7faf7;border:1px solid #e6ede7;border-radius:6px}
#exchangeForm>div[style*="display:flex"]{padding-top:2px}
#invoiceList{min-width:700px}
#invoiceList .btn{min-height:28px;padding:5px 9px}
@media(max-width:900px){.exchange-columns{grid-template-columns:1fr}.exchange-column{padding:9px}}
@media(max-width:650px){
 .wrap{padding:10px 8px 18px}.head h1{font-size:19px}.head>div:last-child{width:100%}.head>div:last-child .btn{flex:1}
 .panel{padding:9px;border-radius:7px}.grid{grid-template-columns:1fr}
 .exchange-columns{grid-template-columns:minmax(0,1fr);gap:9px}
 .exchange-column{padding:8px}.tablewrap{overflow-x:auto}
 .total-strip{grid-template-columns:1fr;gap:0}.total-strip>div{border-right:0;border-bottom:1px solid #dfe8e1;padding:8px}.total-strip>div:last-child{border-bottom:0}
 .total-strip strong{font-size:16px}
 #exchangeForm>div[style*="display:flex"] .btn{flex:1}
}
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
<section class="panel exchange-column"><h3 class="section-title">Products Returned by Customer</h3>
<div class="field search" style="margin-bottom:8px"><label>Search Original Items</label><input type="search" id="returnSearch" placeholder="Product name / SKU / barcode"></div>
<div class="tablewrap"><table id="returnTable"><thead><tr><th>Product</th><th>SKU</th><th>Sold Qty</th><th>Previously Returned</th><th>Available Qty</th><th>Original Rate</th><th>Return Qty</th><th>Return Value</th></tr></thead><tbody>
<?php foreach($sold as $it):$already=max(0,(float)$it['qty']-(float)$it['remaining']);$unit=(float)$it['qty']>0?(float)$it['line_total']/(float)$it['qty']:0;?>
<tr data-search="<?=bk_e(strtolower($it['product_name'].' '.($it['sku']??'').' '.($it['barcode']??'')))?>" data-unit-total="<?=number_format($unit,6,'.','')?>">
<td><b><?=bk_e($it['product_name'])?></b><div class="muted"><?=bk_e($it['barcode']??'')?></div></td><td><?=bk_e($it['sku']??'')?></td><td><?=number_format((float)$it['qty'],0)?></td><td><?=number_format($already,0)?></td><td><?=number_format((float)$it['remaining'],0)?></td><td>₹<?=number_format((float)$it['sale_rate'],2)?></td>
<td><input class="qty-input return-qty" type="number" name="return_qty[<?=(int)$it['id']?>]" min="0" max="<?=max(0,(float)$it['remaining'])?>" step="1" value="0" <?=((float)$it['remaining']<=0?'disabled':'')?>></td><td class="return-line">₹0.00</td></tr>
<?php endforeach;?><?php if(!$sold):?><tr><td colspan="8">No items found in this invoice.</td></tr><?php endif;?></tbody></table></div></section><section class="panel replacement-pos"><h3 class="section-title">Replacement Products Given to Customer</h3><div class="replacement-pos-grid"><div class="replacement-search-pane">
<div class="field search" style="margin-bottom:8px"><label>Search Available Products</label><input type="search" id="newSearch" placeholder="Product name / SKU / barcode / size"></div>
<div class="tablewrap"><table id="newTable"><thead><tr><th>Replacement Product</th><th>SKU / Barcode</th><th>Available Stock</th><th>Sale Rate</th><th>GST</th><th>Select</th></tr></thead><tbody>
<?php foreach($availableProducts as $p):?><tr data-search="<?=bk_e(strtolower($p['product_name'].' '.($p['sku']??'').' '.($p['barcode']??'').' '.($p['color']??'').' '.($p['size']??'')))?>" data-rate="<?=number_format((float)$p['exchange_rate'],6,'.','')?>">
<td><b><?=bk_e($p['product_name'])?></b><div class="muted"><?=bk_e(trim(($p['color']??'').' '.($p['size']??'')))?></div></td><td><?=bk_e($p['sku']??'')?> <div class="muted"><?=bk_e($p['barcode']??'')?></div></td><td><?=number_format((float)$p['stock'],0)?></td><td>₹<?=number_format((float)$p['exchange_rate'],2)?></td><td><?=number_format((float)$p['gst_percent'],2)?>%</td>
<td><button type="button" class="btn add-replacement" <?=((float)$p['stock']<=0?'disabled':'')?>>Add</button><input class="new-qty" type="hidden" name="new_qty[<?=(int)$p['id']?>]" value="0" data-max="<?=max(0,(float)$p['stock'])?>"></td></tr>
<?php endforeach;?><?php if(!$availableProducts):?><tr><td colspan="7">No replacement stock available in this branch.</td></tr><?php endif;?></tbody></table></div></div><aside class="selected-replacement-pane" id="selectedReplacementPanel"><h3 class="section-title">Selected Products</h3><div id="selectedReplacementList" class="muted">No products selected.</div></aside></div></section>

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
 function filter(input,table,hideUntilSearch=false){if(!input||!table)return;const apply=()=>{const term=input.value.trim().toLowerCase();table.querySelectorAll('tbody tr[data-search]').forEach(row=>row.hidden=(hideUntilSearch&&!term)||!row.dataset.search.includes(term));};input.addEventListener('input',apply);apply();}
 filter(document.getElementById('invoiceSearch'),document.getElementById('invoiceList'));
 filter(returnSearch,document.getElementById('returnTable'));filter(newSearch,document.getElementById('newTable'),true);
 const form=document.getElementById('exchangeForm');if(!form)return;
 const collectBox=document.getElementById('collectBox'),refundBox=document.getElementById('refundBox'),evenBox=document.getElementById('evenBox');

 function renderSelectedProducts(){
  const host=document.getElementById('selectedReplacementList');if(!host)return;
  const chosen=Array.from(document.querySelectorAll('#newTable tbody tr[data-search]')).filter(row=>Number(row.querySelector('.new-qty')?.value||0)>0);
  document.querySelectorAll('#newTable tbody tr[data-search]').forEach(row=>{
   const q=row.querySelector('.new-qty'),selected=Number(q?.value||0)>0;
   row.classList.toggle('bk-selected',selected);
   const btn=row.querySelector('.add-replacement');if(btn)btn.textContent=selected?'Added':'Add';
  });
  if(!chosen.length){host.className='muted';host.textContent='No products selected.';return;}
  host.className='';host.innerHTML='';
  chosen.forEach(row=>{
   const qty=row.querySelector('.new-qty'),name=row.cells[0]?.innerText.trim()||'Product',rate=Number(row.dataset.rate)||0;
   const card=document.createElement('div');card.className='selected-item';
   const info=document.createElement('div'),title=document.createElement('b');title.textContent=name;info.appendChild(title);
   const qtyWrap=document.createElement('div');qtyWrap.className='selected-qty';qtyWrap.append('Qty');
   const input=document.createElement('input');input.type='number';input.min='0';input.max=qty.dataset.max;input.step='1';input.value=qty.value;
   input.addEventListener('input',()=>{qty.value=Math.max(0,Math.min(Number(input.max)||0,Number(input.value)||0));calculate();});
   qtyWrap.appendChild(input);info.appendChild(qtyWrap);
   const actions=document.createElement('div'),amount=document.createElement('strong');amount.textContent=money((Number(qty.value)||0)*rate);
   const remove=document.createElement('button');remove.type='button';remove.className='remove-selected';remove.textContent='Remove';remove.addEventListener('click',()=>{qty.value=0;calculate();});
   actions.append(amount,document.createElement('br'),remove);card.append(info,actions);host.appendChild(card);
  });
 }
 function calculate(){
  let returned=0,replacement=0,returnCount=0,newCount=0;
  document.querySelectorAll('#returnTable .return-qty').forEach(input=>{const tr=input.closest('tr'),qty=Math.max(0,Number(input.value)||0),max=Number(input.max)||0; if(qty>max)input.value=max;const amount=Math.max(0,Number(input.value)||0)*(Number(tr.dataset.unitTotal)||0);tr.querySelector('.return-line').textContent=money(amount);returned+=amount;if(Number(input.value)>0)returnCount++;});
  document.querySelectorAll('#newTable .new-qty').forEach(input=>{const tr=input.closest('tr'),max=Number(input.dataset.max)||0;if(Number(input.value)>max)input.value=max;const amount=Math.max(0,Number(input.value)||0)*(Number(tr.dataset.rate)||0);replacement+=amount;if(Number(input.value)>0)newCount++;});
  const diff=Math.round((replacement-returned)*100)/100;
  document.getElementById('returnTotal').textContent=money(returned);document.getElementById('newTotal').textContent=money(replacement);
  document.getElementById('differenceTotal').textContent=(diff>0?'+':diff<0?'-':'')+money(Math.abs(diff));
  collectBox.classList.toggle('hide',diff<=0.009);refundBox.classList.toggle('hide',diff>=-0.009);evenBox.classList.toggle('hide',Math.abs(diff)>0.009);
  document.getElementById('collectAmount').value=money(Math.max(0,diff));document.getElementById('refundAmount').value=money(Math.max(0,-diff));
  renderSelectedProducts();
  return {returned,replacement,returnCount,newCount};
 }
 form.querySelectorAll('.return-qty').forEach(input=>input.addEventListener('input',calculate));
 document.querySelectorAll('#newTable tbody tr[data-search]').forEach(row=>{
  const add=()=>{const q=row.querySelector('.new-qty');if(!q)return;const n=Number(q.value)||0,max=Number(q.dataset.max)||0;if(n<max){q.value=n+1;calculate();}};
  row.addEventListener('click',e=>{if(e.target.closest('button'))return;add();});
  const btn=row.querySelector('.add-replacement');if(btn)btn.addEventListener('click',e=>{e.stopPropagation();add();});
 });
 // Clicking a replacement product row selects one unit; clicking its quantity field keeps normal editing.
 document.querySelectorAll('#newTable tbody tr[data-search]').forEach(row=>{
  row.addEventListener('click',e=>{
   if(e.target.closest('input,button,a,select,label'))return;
   const qty=row.querySelector('.new-qty');
   if(!qty||qty.disabled)return;
   const current=Math.max(0,Number(qty.value)||0),max=Number(qty.max)||0;
   if(current<max){qty.value=current+1;qty.dispatchEvent(new Event('input',{bubbles:true}));}
  });
  row.style.cursor='pointer';
 });
 form.addEventListener('submit',e=>{const x=calculate();if(!x.returnCount){e.preventDefault();alert('Select at least one returned product.');return;}if(!x.newCount){e.preventDefault();alert('Select at least one replacement product.');return;}});
 calculate();
})();
</script>
<script src="/assets/js/mobile-cards.js?v=2" defer></script>
</body></html>

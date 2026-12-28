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
$savedPosSettings=bk_pos_settings_load($db,$uid,$businessId);
// Use the independent Exchange POS profile; keep the same internal field names below.
$posSettings=$savedPosSettings;
foreach (bk_pos_settings_defaults() as $settingKey=>$settingDefault) {
    if (strpos($settingKey,'exchange_')===0) {
        $baseKey=substr($settingKey,9);
        $posSettings[$baseKey]=$savedPosSettings[$settingKey]??($savedPosSettings[$baseKey]??$settingDefault);
    }
}
$priceBasis=(string)($posSettings['price_basis']??'mrp');
$requireCustomerName=!empty($posSettings['require_customer_name']);
$requireCustomerPhone=!empty($posSettings['require_customer_phone']);
$requireBilledByStaff=!empty($posSettings['require_billed_by_staff']);
$requireSoldByStaff=!empty($posSettings['require_sold_by_staff']);
$showCustomerName=!empty($posSettings['show_customer_name'])||$requireCustomerName;
$showCustomerPhone=!empty($posSettings['show_customer_phone'])||$requireCustomerPhone;
$showBilledByStaff=!empty($posSettings['show_billed_by_staff'])||$requireBilledByStaff;
$showSoldByStaff=!empty($posSettings['show_sold_by_staff'])||$requireSoldByStaff;
$showPaymentMode=!empty($posSettings['show_payment_mode']);
$showInvoiceDate=!empty($posSettings['show_invoice_date']);
$showActiveLocation=!empty($posSettings['show_active_location']);
$showLocationSelector=!empty($posSettings['show_location_selector']);
$showNotes=!empty($posSettings['show_notes']);
$showClearBill=!empty($posSettings['show_clear_bill']);
$showProductMeta=!empty($posSettings['show_product_meta']);
$showStockInSearch=!empty($posSettings['show_stock_in_search']);
$allowItemDiscount=(int)($posSettings['enable_item_discount']??0)===1&&(int)($posSettings['show_item_discount']??0)===1;
$allowBillDiscount=(int)($posSettings['enable_bill_discount']??0)===1&&(int)($posSettings['show_bill_discount']??0)===1;
$allowedPaymentModes=[];if(!empty($posSettings['payment_cash']))$allowedPaymentModes[]='Cash';if(!empty($posSettings['payment_upi']))$allowedPaymentModes[]='UPI';if(!empty($posSettings['payment_card']))$allowedPaymentModes[]='Card';if(!$allowedPaymentModes)$allowedPaymentModes=['Cash'];
$defaultPaymentMode=in_array((string)($posSettings['default_payment_mode']??'Cash'),$allowedPaymentModes,true)?(string)$posSettings['default_payment_mode']:$allowedPaymentModes[0];
$db->query("CREATE TABLE IF NOT EXISTS bk_staff (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 staff_name VARCHAR(180) NOT NULL,phone VARCHAR(25) DEFAULT NULL,email VARCHAR(190) DEFAULT NULL,designation VARCHAR(100) DEFAULT NULL,
 salary DECIMAL(14,2) NOT NULL DEFAULT 0,joining_date DATE DEFAULT NULL,status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
 INDEX idx_staff_scope(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$activeStaff=[];$activeStaffMap=[];$sq=$db->prepare("SELECT id,staff_name FROM bk_staff WHERE user_id=? AND business_id=? AND branch_id=? AND status='Active' ORDER BY staff_name");if($sq){$sq->bind_param('iii',$uid,$businessId,$branchId);$sq->execute();$sr=$sq->get_result();while($staff=$sr->fetch_assoc()){$activeStaff[]=$staff;$activeStaffMap[(int)$staff['id']]=$staff['staff_name'];}$sq->close();}

$error='';$saleId=(int)($_REQUEST['sale_id']??0);$scanItemId=(int)($_REQUEST['scan_item_id']??0);
$scanBarcode=trim((string)($_GET['scan_barcode']??''));
if($_SERVER['REQUEST_METHOD']==='GET'&&$scanBarcode!==''){
    $scanLookup=$db->prepare("SELECT si.id AS sale_item_id,si.sale_id,
      si.qty
      - COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri WHERE sri.sale_item_id=si.id),0)
      - COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.sale_item_id=si.id AND ex.user_id=? AND ex.business_id=? AND ex.branch_id=?),0) AS remaining
      FROM bk_sale_items si JOIN bk_sales sh ON sh.id=si.sale_id
      WHERE sh.user_id=? AND sh.business_id=? AND sh.branch_id=?
        AND (TRIM(COALESCE(si.barcode,''))=? OR TRIM(COALESCE(si.sku,''))=?)
      HAVING remaining>0 ORDER BY sh.id DESC,si.id DESC LIMIT 1");
    $scanLookup->bind_param('iiiiiiss',$uid,$businessId,$branchId,$uid,$businessId,$branchId,$scanBarcode,$scanBarcode);
    $scanLookup->execute();$scanMatch=$scanLookup->get_result()->fetch_assoc();$scanLookup->close();
    if($scanMatch){bk_redirect('/sale_return.php?business_id='.$businessId.'&branch_id='.$branchId.'&sale_id='.(int)$scanMatch['sale_id'].'&scan_item_id='.(int)$scanMatch['sale_item_id']);}
    else{$error='Is barcode / SKU ki koi pending sold entry is branch mein nahi mili.';}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
    $saleId=(int)($_POST['sale_id']??0);
    $exchangeDate=$showInvoiceDate?(string)($_POST['exchange_date']??date('Y-m-d')):date('Y-m-d');
    $reason=$showNotes?trim((string)($_POST['reason']??'')):'';
    $customerNameInput=trim((string)($_POST['customer_name']??''));
    $customerPhoneInput=trim((string)($_POST['customer_phone']??''));
    $billedByStaffId=$showBilledByStaff?(int)($_POST['billed_by_staff_id']??0):0;
    $newSoldByInput=$_POST['new_sold_by_staff_id']??[];
    $returnInput=$_POST['return_qty']??[];$newInput=$_POST['new_qty']??[];$newDiscountInput=$_POST['new_discount']??[];$replacementBillDiscount=$allowBillDiscount?max(0,(float)($_POST['replacement_bill_discount']??0)):0;
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$exchangeDate))$error='Select a valid exchange date.';
    elseif(!is_array($returnInput)||!is_array($newInput)||!is_array($newSoldByInput))$error='Invalid exchange items.';
    elseif(!$branchId)$error='Select a valid branch.';

    $db->begin_transaction();
    try{
        $sale=null;
        if(!$error){
            $q=$db->prepare('SELECT * FROM bk_sales WHERE id=? AND user_id=? AND business_id=? AND branch_id=? FOR UPDATE');
            $q->bind_param('iiii',$saleId,$uid,$businessId,$branchId);$q->execute();$sale=$q->get_result()->fetch_assoc();$q->close();
            if(!$sale)$error='Select a valid original sale invoice.';
            else{
                $exchangeCustomerName=$showCustomerName?$customerNameInput:trim((string)($sale['customer_name']??''));
                $exchangeCustomerPhone=$showCustomerPhone?$customerPhoneInput:trim((string)($sale['customer_phone']??''));
                if($requireCustomerName&&$exchangeCustomerName==='')$error='Customer Name is required for this exchange.';
                elseif($requireCustomerPhone&&$exchangeCustomerPhone==='')$error='Mobile Number is required for this exchange.';
                elseif($requireBilledByStaff&&$billedByStaffId<1)$error='Please select the staff member who processed this exchange.';
                elseif($billedByStaffId>0&&!isset($activeStaffMap[$billedByStaffId]))$error='Selected Billed By staff is not active in this branch.';
            }
        }

        $soldMap=[];
        if(!$error){
            $q=$db->prepare("SELECT si.*,pi.brand AS brand,
              si.qty
              - COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri WHERE sri.sale_item_id=si.id),0)
              - COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.sale_item_id=si.id AND ex.user_id=? AND ex.business_id=? AND ex.branch_id=?),0) AS remaining
              FROM bk_sale_items si LEFT JOIN bk_purchase_items pi ON pi.id=si.purchase_item_id WHERE si.sale_id=? ORDER BY si.id FOR UPDATE");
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
                $returnDiscountPercent=max(0,(float)($it['discount_percent']??0));$returnDiscountAmount=max(0,round($qty*(float)$it['sale_rate']-$lineTotal,2));
                $gst=max(0,(float)$it['gst_percent']);
                $tax=$gst>0?$lineTotal*$gst/(100+$gst):0;
                $base=$lineTotal-$tax;
                $returnSubtotal+=$base;$returnTax+=$tax;$returnTotal+=$lineTotal;
                $pid=(int)$it['purchase_item_id'];$returnedByPid[$pid]=($returnedByPid[$pid]??0)+$qty;
                $returnLines[]=['row'=>$it,'qty'=>$qty,'line_total'=>$lineTotal,'discount_percent'=>$returnDiscountPercent,'discount_amount'=>$returnDiscountAmount];
            }
            if(!$error&&!$returnLines)$error='Select quantity of at least one product to return.';
        }

        $newLines=[];$newSubtotal=0.0;$newTax=0.0;$newTotal=0.0;$newGrossSubtotal=0.0;$newItemDiscountTotal=0.0;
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

                    $sql="SELECT pi.id,pi.product_name,pi.sku,pi.barcode,pi.brand,pi.gst_percent,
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
                    $soldByStaffId=$showSoldByStaff?(int)($newSoldByInput[$pid]??0):0;
                    if($requireSoldByStaff&&$soldByStaffId<1){$error='Please select Sold By staff for every replacement product.';break;}
                    if($soldByStaffId>0&&!isset($activeStaffMap[$soldByStaffId])){$error='Selected Sold By staff is not active in this branch.';break;}
                    $gst=max(0,(float)$prod['gst_percent']);$discountPercent=$allowItemDiscount?max(0,min(100,(float)($newDiscountInput[$pid]??0))):0;$gross=round($qty*$rate,2);$itemDiscount=round($gross*$discountPercent/100,2);$afterItemDiscount=max(0,$gross-$itemDiscount);
                    $newGrossSubtotal+=$gross;$newItemDiscountTotal+=$itemDiscount;
                    $newLines[]=['row'=>$prod,'qty'=>$qty,'gross'=>$gross,'item_discount'=>$itemDiscount,'discount_percent'=>$discountPercent,'after_item_discount'=>$afterItemDiscount,'rate'=>$rate,'gst'=>$gst,'sold_by_staff_id'=>$soldByStaffId];
                }
            }
        }

        if(!$error&&(!$newLines||!$returnLines))$error='An exchange must include returned products and replacement products.';
        $replacementBillDiscount=min($replacementBillDiscount,max(0,$newGrossSubtotal-$newItemDiscountTotal));
        $discountable=max(0,$newGrossSubtotal-$newItemDiscountTotal);$newTotal=0.0;$newSubtotal=0.0;$newTax=0.0;
        foreach($newLines as &$line){$share=$discountable>0?$replacementBillDiscount*($line['after_item_discount']/$discountable):0;$lineTotal=max(0,$line['after_item_discount']-$share);$gst=$line['gst'];$taxable=$lineTotal/(1+$gst/100);$tax=$lineTotal-$taxable;$line['line_total']=round($lineTotal,2);$line['bill_discount_share']=$share;$newTotal+=$lineTotal;$newSubtotal+=$taxable;$newTax+=$tax;}unset($line);
        $difference=round($newTotal-$returnTotal,2);
        $settlementType='even';$settlementMode='';$refundAmount=0.0;$creditAmount=0.0;
        if(!$error&&$difference>0.009){
            $settlementType='collect';
            $settlementMode=$showPaymentMode?(string)($_POST['payment_mode']??$defaultPaymentMode):$defaultPaymentMode;
            if(!in_array($settlementMode,$allowedPaymentModes,true))$error='Select a valid payment mode for the additional amount.';
        }elseif(!$error&&$difference< -0.009){
            $settlementMode=(string)($_POST['refund_method']??'cash_refund');
            if($settlementMode==='cash_refund'){$settlementType='cash_refund';$refundAmount=abs($difference);}
            elseif($settlementMode==='customer_credit'){if(trim((string)$exchangeCustomerName)==='')$error='Customer Credit requires a customer name.';else{$settlementType='customer_credit';$creditAmount=abs($difference);}}
            else $error='Select Cash Refund or Customer Credit for the balance amount.';
        }

        if(!$error){
            $exchangeNo='BK-EX-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(3)));
            $exchangeDateValue=$exchangeDate;$originalInvoice=(string)$sale['invoice_no'];$customerName=(string)$exchangeCustomerName;$customerPhone=(string)$exchangeCustomerPhone;
            $returnSubtotal=round($returnSubtotal,2);$returnTax=round($returnTax,2);$returnTotal=round($returnTotal,2);
            $newSubtotal=round($newSubtotal,2);$newTax=round($newTax,2);$newTotal=round($newTotal,2);$replacementDiscountTotal=round($newItemDiscountTotal+$replacementBillDiscount,2);
            $difference=round($difference,2);$reasonValue=$reason;
            $q=$db->prepare("INSERT INTO bk_sale_exchanges
              (user_id,business_id,branch_id,billed_by_staff_id,sale_id,exchange_no,exchange_date,original_invoice_no,customer_name,customer_phone,
               return_subtotal,return_tax_total,return_total,replacement_subtotal,replacement_tax_total,replacement_total,
               difference_amount,settlement_type,settlement_mode,refund_amount,credit_amount,reason,replacement_discount_total,replacement_bill_discount)
              VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $q->bind_param('iiiiisssssdddddddssddsdd',$uid,$businessId,$branchId,$billedByStaffId,$saleId,$exchangeNo,$exchangeDateValue,$originalInvoice,$customerName,$customerPhone,
                $returnSubtotal,$returnTax,$returnTotal,$newSubtotal,$newTax,$newTotal,$difference,$settlementType,$settlementMode,$refundAmount,$creditAmount,$reasonValue,$replacementDiscountTotal,$replacementBillDiscount);
            if(!$q->execute())throw new RuntimeException($q->error);$exchangeId=(int)$q->insert_id;$q->close();

            $iq=$db->prepare('INSERT INTO bk_sale_exchange_return_items(exchange_id,sale_item_id,purchase_item_id,product_name,sku,barcode,brand,qty,sale_rate,gst_percent,line_total,discount_percent,discount_amount) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach($returnLines as $line){$it=$line['row'];$saleItemId=(int)$it['id'];$purchaseItemId=(int)$it['purchase_item_id'];$productName=(string)$it['product_name'];$sku=(string)($it['sku']??'');$barcode=(string)($it['barcode']??'');$brand=(string)($it['brand']??'');$qty=$line['qty'];$rate=(float)$it['sale_rate'];$gst=(float)$it['gst_percent'];$amount=$line['line_total'];$discountPercent=$line['discount_percent'];$discountAmount=$line['discount_amount'];$iq->bind_param('iiissssdddddd',$exchangeId,$saleItemId,$purchaseItemId,$productName,$sku,$barcode,$brand,$qty,$rate,$gst,$amount,$discountPercent,$discountAmount);if(!$iq->execute())throw new RuntimeException($iq->error);}
            $iq->close();

            $nq=$db->prepare('INSERT INTO bk_sale_exchange_new_items(exchange_id,purchase_item_id,sold_by_staff_id,product_name,sku,barcode,brand,qty,sale_rate,gst_percent,line_total,discount_percent,item_discount_amount,bill_discount_share) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach($newLines as $line){$it=$line['row'];$purchaseItemId=(int)$it['id'];$soldByStaffId=(int)$line['sold_by_staff_id'];$productName=(string)$it['product_name'];$sku=(string)($it['sku']??'');$barcode=(string)($it['barcode']??'');$brand=(string)($it['brand']??'');$qty=$line['qty'];$rate=$line['rate'];$gst=(float)$it['gst_percent'];$amount=$line['line_total'];$discountPercent=$line['discount_percent'];$itemDiscountAmount=$line['item_discount'];$billDiscountShare=$line['bill_discount_share'];$nq->bind_param('iiissssddddddd',$exchangeId,$purchaseItemId,$soldByStaffId,$productName,$sku,$barcode,$brand,$qty,$rate,$gst,$amount,$discountPercent,$itemDiscountAmount,$billDiscountShare);if(!$nq->execute())throw new RuntimeException($nq->error);}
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
        $q=$db->prepare("SELECT si.*,pi.brand AS brand,
          COALESCE(bst.staff_name,'Owner / Admin') AS billed_by_staff_name,
          COALESCE(sst.staff_name,'Owner / Admin') AS sold_by_staff_name,
          si.qty-COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri WHERE sri.sale_item_id=si.id),0)
          -COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.sale_item_id=si.id AND ex.user_id=? AND ex.business_id=? AND ex.branch_id=?),0) AS remaining
          FROM bk_sale_items si
          LEFT JOIN bk_purchase_items pi ON pi.id=si.purchase_item_id
          LEFT JOIN bk_sales sh ON sh.id=si.sale_id AND sh.user_id=? AND sh.business_id=? AND sh.branch_id=?
          LEFT JOIN bk_staff bst ON bst.id=sh.billed_by_staff_id AND bst.user_id=sh.user_id AND bst.business_id=sh.business_id AND bst.branch_id=sh.branch_id
          LEFT JOIN bk_staff sst ON sst.id=si.sold_by_staff_id AND sst.user_id=? AND sst.business_id=? AND sst.branch_id=?
          WHERE si.sale_id=? ORDER BY si.id");
        $q->bind_param('iiiiiiiiii',$uid,$businessId,$branchId,$uid,$businessId,$branchId,$uid,$businessId,$branchId,$saleId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$sold[]=$x;$q->close();
        // Keep every sold item from the original invoice visible; the first scanned item is preselected below.
    }else{$saleId=0;}
}
$sales=[];$q=$db->prepare('SELECT id,invoice_no,invoice_date,customer_name,customer_phone,grand_total FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY id DESC LIMIT 300');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$sales[]=$x;$q->close();

$availableProducts=[];
$productSql="SELECT pi.id,pi.product_name,pi.sku,pi.barcode,pi.brand,pi.color,pi.size,pi.gst_percent,pi.sale_rate,pi.mrp,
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
/* Exchange replacement POS follows the same search-and-cart layout as Sales POS */
.replacement-pos{display:flex;flex-direction:column;gap:8px;min-width:0}
.replacement-pos .pos-title{font-size:13px;font-weight:800;padding:3px 0 9px;border-bottom:1px solid #e7ece8;color:#263a2f}
.compact-scan{position:relative;z-index:30;max-width:520px;margin:0!important;overflow:visible!important}
.compact-scan input{width:100%;height:37px;padding:7px 10px;border:1px solid #d8e2da;border-radius:6px;background:#fcfefc;font-size:12px}
.product-search-results{display:none;position:absolute;top:100%;left:0;right:0;max-height:280px;overflow:auto;background:#fff;border:1px solid #cfd9d0;border-radius:5px;box-shadow:0 8px 22px rgba(0,0,0,.14);z-index:9999}
.product-search-result{display:flex;width:100%;flex-direction:column;gap:3px;text-align:left;padding:9px 11px;background:#fff;border:0;border-bottom:1px solid #edf1ed;cursor:pointer;color:#243129}
.product-search-result:hover,.product-search-result:focus{background:#eef7f0;outline:0}
.product-search-result span{font-size:11px;color:#68766d}.product-search-result b{font-size:11px;color:#176b4b}
.product-search-empty{padding:12px;color:#7b887f}
.replacement-pos .bill-items{max-height:330px;overflow:auto;border:1px solid #dce7df;border-radius:7px}
.replacement-pos .bill-table{width:100%;min-width:650px;border-collapse:collapse;table-layout:fixed}
.replacement-pos .bill-table th{position:sticky;top:0;background:#eff6f1;color:#405c49;font-size:10px;text-transform:uppercase}
.replacement-pos .bill-table th,.replacement-pos .bill-table td{padding:7px 9px;border-bottom:1px solid #edf2ee;font-size:11px;text-align:left}
.replacement-pos .bill-table td input{height:30px;width:65px;padding:5px;border:1px solid #dce6de;border-radius:5px}
.replacement-pos .bill-table .remove{background:#dc3545;color:#fff;border:0;border-radius:4px;padding:4px 9px;cursor:pointer}
#emptyReplacement{text-align:center;color:#8b9a8f;padding:24px 10px;font-size:11px}
@media(max-width:650px){.compact-scan{max-width:none}.replacement-pos .bill-items{max-height:340px}.replacement-pos .bill-table{min-width:620px}}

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

/* Sales POS visual system: shared compact controls, panel borders and button treatment */
body{background:#f3f6f3!important;color:#243129!important;font:13px Arial,sans-serif!important}
.wrap{width:100%!important;max-width:none!important;padding:8px 12px 18px!important}
.head{margin:0 0 8px!important;align-items:center!important}
.head h1{font-size:18px!important;letter-spacing:0!important}
.panel{background:#fff!important;border:1px solid #e3e9e4!important;border-radius:7px!important;box-shadow:none!important;padding:10px!important;margin-bottom:8px!important}
.btn{background:#176b4b!important;border:1px solid #176b4b!important;border-radius:4px!important;min-height:32px!important;padding:7px 11px!important;font-size:11px!important;font-weight:700!important}
.btn:hover{background:#145a40!important}
.btn.alt{background:#fff!important;color:#34443a!important;border:1px solid #dce4dd!important}
.btn.alt:hover{background:#eef4ef!important}
.field label{font-size:10px!important;color:#66736a!important}
.field input,.field select{height:32px!important;border:1px solid #cfd9d0!important;border-radius:4px!important;font:12px Arial,sans-serif!important}
.field input:focus,.field select:focus{outline:0!important;border-color:#176b4b!important;box-shadow:0 0 0 2px #176b4b18!important}
.section-title,.replacement-pos .pos-title{font-size:12px!important;color:#263a2f!important;font-weight:700!important}
.exchange-column{background:#fff!important;border:1px solid #dce5dd!important;border-radius:6px!important;padding:9px!important}
.exchange-column .section-title:before{background:#176b4b!important}
.tablewrap{border-color:#e3e9e4!important;border-radius:5px!important}
th{background:#eef4ef!important;color:#536158!important;font-size:10px!important}
th,td{border-color:#e3e9e4!important;padding:6px 7px!important}
tbody tr:hover{background:#f5faf6!important}
.qty-input{border-color:#cfd9d0!important;border-radius:4px!important}
.qty-input:focus{border-color:#176b4b!important;box-shadow:0 0 0 2px #176b4b18!important}
.replacement-pos{background:#e9efeb!important;border:1px solid #d8e1da!important;border-radius:7px!important;padding:8px!important;gap:7px!important}
.replacement-pos .pos-title{background:#fff!important;border:1px solid #dce5dd!important;border-radius:5px!important;padding:7px 9px!important;margin:0!important}
.compact-scan{max-width:none!important}
.compact-scan input{height:34px!important;border-color:#cfd9d0!important;border-radius:4px!important;font:12px Arial,sans-serif!important}
.product-search-results{border-color:#dce5dd!important;border-radius:5px!important}
.product-search-result:hover,.product-search-result:focus{background:#f2f7f2!important}
.replacement-pos .bill-items{border-color:#e3e9e4!important;border-radius:5px!important;background:#fff!important}
.replacement-pos .bill-table th{background:#eef4ef!important;color:#536158!important}
.replacement-pos .bill-table th,.replacement-pos .bill-table td{font-size:10px!important;border-color:#e3e9e4!important}
.replacement-pos .bill-table td input{border-color:#cfd9d0!important;border-radius:3px!important}
.bill-summary,.total-strip,.settlement{border:1px solid #dce5dd!important;border-radius:6px!important;background:#fff!important;padding:10px!important}
.bill-summary{line-height:1.8!important}
.bill-summary .grand{color:#176b4b!important;border-color:#dce5dd!important}
.total-strip{margin:8px 0!important;background:#eef4ef!important}
.total-strip strong{font-size:15px!important;color:#176b4b!important}
.info{background:#eef7ed!important;border-color:#cfe4ce!important;color:#34443a!important}
#exchangeForm>div[style*="display:flex"] .btn{min-height:38px!important}
@media(max-width:650px){
 .wrap{padding:10px 8px 20px!important}
 .head{align-items:flex-start!important}
 .head>div:last-child{width:100%}
 .head>div:last-child .btn{flex:1}
 .panel{padding:9px!important}
 .exchange-column{padding:8px!important}
 .replacement-pos .bill-items{max-height:300px!important}
}


/* Exchange POS visual alignment with Sales POS */
*{box-sizing:border-box}
body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial,sans-serif}
.top{height:54px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 20px;gap:18px}
.nav{min-height:43px;background:#fff;border-bottom:1px solid #e3e9e4}
.wrap{padding:8px 12px;max-width:100%;margin:0 auto}
.head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:0 0 8px}
.head h1{margin:0;font-size:18px;color:#243129}
.panel{background:#fff;border:1px solid #e3e9e4;border-radius:7px;padding:10px;margin-bottom:8px;box-shadow:none}
.field label{display:block;font-size:10px;font-weight:bold;color:#66736a;margin-bottom:4px}
.field input,.field select,.field textarea{width:100%;height:34px;border:1px solid #cfd9d0;border-radius:4px;padding:6px 8px;font:12px Arial;background:#fff}
.btn{border:0;border-radius:4px;padding:8px 13px;background:#176b4b;color:#fff!important;font-weight:bold;cursor:pointer;text-decoration:none;font-size:12px}
.btn.alt{background:#fff;color:#34443a!important;border:1px solid #dce4dd}
.grid{gap:8px}
.info{background:#fff;border:1px solid #dce5dd;border-radius:6px;padding:8px 10px;color:#35463b;font-size:12px;margin-bottom:8px}
.section-title{font-size:12px;color:#263a2f;margin:0 0 8px;padding:0 0 7px;border-bottom:1px solid #e7ece8}
.tablewrap{overflow:auto;width:100%;border:1px solid #e3e9e4;border-radius:4px}
table{width:100%;border-collapse:collapse;min-width:900px}
th{background:#eef4ef;color:#536158;text-align:left;font-size:10px;white-space:nowrap}
th,td{border:1px solid #e3e9e4;padding:6px 7px;font-size:10px}
td input,td select{border:1px solid #cfd9d0;border-radius:4px;padding:5px}
.exchange-column{padding:9px;margin-bottom:8px}
.exchange-column .tablewrap{max-height:210px;overflow:auto}
.exchange-column table{min-width:1180px}
.replacement-pos{background:#e9efeb;border:1px solid #d8e1da;border-radius:8px;padding:8px;margin:0 0 8px}
.replacement-pos .pos-title{font-weight:bold;font-size:12px;color:#263a2f;padding:2px 0 7px;border-bottom:1px solid #dce5dd;margin-bottom:7px}
.replacement-pos .compact-scan{margin:0 0 8px}
.replacement-pos .compact-scan input{height:34px}
.replacement-pos .product-search-results{background:#fff;border:1px solid #dce5dd;border-radius:4px;max-height:220px;overflow:auto}
.replacement-pos .bill-items{background:#fff;border:1px solid #dce5dd;border-radius:5px;max-height:270px;overflow:auto;margin:0}
.replacement-pos .bill-table{min-width:900px;width:100%;font-size:10px}
.replacement-pos .bill-table th,.replacement-pos .bill-table td{padding:5px 6px}
.replacement-pos .bill-table th{background:#eef4ef}
.replacement-pos .bill-table input,.replacement-pos .bill-table select{height:29px;border:1px solid #cfd9d0;border-radius:4px;padding:4px 6px;font-size:11px}
#emptyReplacement{text-align:center;color:#87948a;padding:20px 8px;font-size:11px;background:#fff}
.exchange-bill-summary,.total-strip,.settlement{background:#fff;border:1px solid #dce5dd;border-radius:6px;padding:9px 12px;margin:0 0 8px;line-height:1.8}
.exchange-bill-summary>div,.total-strip>div{display:flex;justify-content:space-between;gap:10px}
.exchange-bill-summary .grand{border-top:1px solid #dce5dd;margin-top:5px;padding-top:6px;font-size:16px;color:#176b4b}
.total-strip{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.settlement .grid{grid-template-columns:repeat(2,minmax(0,1fr))}
#exchangeForm>div:last-child{margin-top:8px!important}
@media(max-width:760px){
 .wrap{padding:10px}.head{align-items:flex-start;flex-direction:column}
 .head>div:last-child{width:100%}.head>div:last-child .btn{flex:1}
 .grid{grid-template-columns:1fr!important}
 .exchange-column .tablewrap{max-height:260px}
 .replacement-pos .bill-items{max-height:360px}
 .total-strip{grid-template-columns:1fr}
 .settlement .grid{grid-template-columns:1fr}
 .exchange-bill-summary,.total-strip,.settlement{padding:10px}
 .replacement-pos .bill-table{min-width:850px}
}


/* Sale Exchange POS: match the Sales POS classic desktop layout */
body{background:#e9eff4!important;color:#24384d!important;font-family:Tahoma,Arial,sans-serif!important}
.top{background:#244b68!important}
.wrap{max-width:none!important;padding:8px 12px!important}
.head{background:#dce6ee!important;border:1px solid #9aafbf!important;padding:8px 10px!important;margin-bottom:8px!important}
.head h1{font-size:20px!important;color:#244b68!important}
.head .muted{color:#536b7d!important}
.panel{background:#edf1f4!important;border:1px solid #9aabba!important;border-radius:0!important;box-shadow:inset 1px 1px #fff!important;padding:7px!important;margin-bottom:8px!important}
.section-title{font: bold 14px Tahoma,Arial,sans-serif!important;color:#244b68!important;border-bottom:1px solid #a9bac8!important;padding-bottom:6px!important}
.info{background:#e3ebf1!important;border:1px solid #aebdca!important;border-radius:0!important;color:#29465e!important;font-size:13px!important;padding:7px 9px!important}
.field label{font:600 13px Tahoma,Arial,sans-serif!important;color:#344f65!important}
.field input,.field select,.field textarea{height:38px!important;min-height:38px!important;border:1px solid #9aaab7!important;border-radius:0!important;font:14px Tahoma,Arial,sans-serif!important;padding:7px 9px!important}
.btn{border:1px solid #1f5d89!important;border-radius:0!important;background:linear-gradient(#4d8dbb,#28618d)!important;color:#fff!important;font:bold 13px Tahoma,Arial,sans-serif!important;padding:8px 12px!important;min-height:38px!important}
.btn.alt{border:1px solid #91a5b5!important;background:linear-gradient(#fff,#dce4eb)!important;color:#294d67!important}
.tablewrap{border:1px solid #8fa1af!important;border-radius:0!important;background:#fff!important}
#returnTable,#invoiceList{font:13px Tahoma,Arial,sans-serif!important}
#returnTable th,#invoiceList th{background:linear-gradient(#f6f8fa,#d5dfe7)!important;color:#2d4b63!important;font:bold 12px Tahoma,Arial,sans-serif!important;border:1px solid #a5b4c0!important;padding:8px 7px!important}
#returnTable td,#invoiceList td{background:#fff!important;color:#263b4b!important;border:1px solid #d0d8df!important;font-size:13px!important;padding:7px!important}
#returnTable tbody tr:nth-child(even) td,#invoiceList tbody tr:nth-child(even) td{background:#f1f4f6!important}
.qty-input{height:38px!important;width:82px!important;border:1px solid #9aaab7!important;border-radius:0!important;font:14px Tahoma,Arial,sans-serif!important}
.exchange-pos-grid{display:grid;grid-template-columns:minmax(0,1fr) 280px;gap:8px;align-items:stretch;margin:0 0 8px}
.replacement-pos{min-width:0;margin:0!important;padding:7px!important;background:#cbd5de!important;border:1px solid #8499aa!important;border-radius:0!important;box-shadow:inset 1px 1px #fff!important;display:flex;flex-direction:column;gap:6px!important}
.replacement-pos .pos-title{background:linear-gradient(#e8eef3,#cbd8e2)!important;border:1px solid #a2b1be!important;border-radius:0!important;color:#244b68!important;font:bold 15px Tahoma,Arial,sans-serif!important;padding:7px 9px!important;margin:0!important}
.replacement-pos .pos-title span{font-size:15px!important}
.compact-scan{margin:0!important;padding:6px!important;background:#e2e8ed!important;border:1px solid #b0bdc8!important}
.compact-scan label{font-size:13px!important}
.compact-scan input{height:42px!important;min-height:42px!important;font-size:15px!important;border:1px solid #9aaab7!important;border-radius:0!important}
.product-search-results{border:1px solid #9aaab7!important;border-radius:0!important}
.replacement-pos .bill-items{max-height:440px!important;overflow:auto!important;border:1px solid #8fa1af!important;border-radius:0!important;background:#fff!important}
.replacement-pos .bill-table{min-width:850px!important;border-collapse:collapse!important;font:13px Tahoma,Arial,sans-serif!important}
.replacement-pos .bill-table th{background:linear-gradient(#f6f8fa,#d5dfe7)!important;color:#2d4b63!important;font:bold 13px Tahoma,Arial,sans-serif!important;border:1px solid #a5b4c0!important;padding:8px 6px!important}
.replacement-pos .bill-table td{background:#fff!important;color:#263b4b!important;border:1px solid #d0d8df!important;font-size:14px!important;padding:6px!important}
.replacement-pos .bill-table td input,.replacement-pos .bill-table td select{height:38px!important;min-height:38px!important;border:1px solid #9aaab7!important;border-radius:0!important;font:14px Tahoma,Arial,sans-serif!important}
#emptyReplacement{font-size:14px!important;padding:22px!important;color:#536b7d!important}
.exchange-bill-summary{min-width:0;margin:0!important;padding:7px!important;border:1px solid #8c9eac!important;border-radius:0!important;background:#edf1f4!important;box-shadow:inset 1px 1px #fff!important;display:flex;flex-direction:column;gap:5px!important;line-height:1.5!important}
.exchange-bill-summary>div:not(.billing-location-note):not(.customer-entry):not(.payment-mode-field){display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:34px;padding:6px 8px;border:1px solid #b5c1ca;background:#e3e9ee;color:#29445a;font:14px Tahoma,Arial,sans-serif}
.exchange-bill-summary .billing-location-note{display:grid!important;grid-template-columns:1fr!important;margin:0!important;padding:0!important;border:1px solid #aebdca!important;border-radius:0!important;background:#edf3f8!important}
.exchange-bill-summary .billing-location-note>div{display:flex;justify-content:space-between;gap:8px;padding:7px!important}
.exchange-bill-summary .billing-location-note>div+div{border-top:1px solid #c6d2dc}
.exchange-bill-summary .billing-location-note strong{font-size:12px!important;color:#45627a!important}
.exchange-bill-summary .billing-location-note span{font-size:13px!important;color:#1e3d57!important;text-align:right;overflow-wrap:anywhere}
.exchange-bill-summary .field{margin:0!important;padding:6px!important;border:1px solid #b7c5d1!important;background:#f7f9fb!important}
.exchange-bill-summary .field label{font-size:12px!important}
.exchange-bill-summary .field input{height:38px!important;min-height:38px!important;font-size:14px!important}
.exchange-bill-summary .customer-entry{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:5px!important;margin:0!important;padding:6px!important;border:1px solid #b5c1ca!important;background:#e3e9ee!important}
.exchange-bill-summary .customer-entry .field{border:0!important;padding:0!important;background:transparent!important}
.exchange-bill-summary .payment-mode-field{padding:6px!important;border:1px solid #9eafbd!important;border-radius:0!important;background:linear-gradient(#f7f9fb,#e3eaf0)!important}
.exchange-bill-summary .payment-mode-field>label{display:block;margin-bottom:5px;color:#294b65;font:bold 12px Tahoma,Arial,sans-serif}
.exchange-bill-summary .payment-methods{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:4px!important}
.exchange-bill-summary .payment-option span{display:flex!important;align-items:center;justify-content:center;min-height:38px!important;height:38px!important;border:1px solid #8fa5b7!important;border-radius:0!important;background:linear-gradient(#fff,#dce5ec)!important;color:#294b65!important;font:bold 12px Tahoma,Arial,sans-serif!important}
.exchange-bill-summary .payment-option input:checked+span{border-color:#286b98!important;background:linear-gradient(#d8ebf7,#b9d7e9)!important;color:#064c7b!important}
.exchange-bill-summary .grand{min-height:48px!important;border:1px solid #829db2!important;background:linear-gradient(#e8f1f7,#cbdce9)!important;color:#17466a!important;font-size:18px!important;font-weight:bold!important}
.exchange-bill-summary .grand b{font-size:18px!important}
.total-strip{background:#e3ebf1!important;border:1px solid #aebdca!important;border-radius:0!important;margin:0 0 8px!important;padding:8px!important}
.total-strip strong{font-size:18px!important;color:#17466a!important}
.settlement{background:#edf1f4!important;border:1px solid #9aabba!important;border-radius:0!important;padding:10px!important;margin-bottom:8px!important}
.settlement b{font-size:14px!important;color:#244b68!important}
.settlement .field input,.settlement .field select{height:38px!important;font-size:14px!important}
.exchange-reason{margin:0 0 8px!important;max-width:520px}
#exchangeForm>div[style*="display:flex"]{margin-top:8px!important}
@media(max-width:900px){.exchange-pos-grid{grid-template-columns:minmax(0,1fr)}.exchange-bill-summary{order:2}.replacement-pos .bill-items{max-height:360px!important}}
@media(max-width:650px){.wrap{padding:5px!important}.head{padding:7px!important;flex-wrap:wrap}.head>div:last-child{width:100%}.head>div:last-child .btn{flex:1}.exchange-pos-grid{grid-template-columns:minmax(0,1fr)}.replacement-pos .bill-table{min-width:760px!important}.total-strip{grid-template-columns:1fr!important}.exchange-bill-summary .grand,.exchange-bill-summary .grand b{font-size:20px!important}}
/* Sold-item barcode scan screen */
.exchange-sold-scan-panel{max-width:760px;margin:28px auto!important;padding:18px!important}
.exchange-sold-scan-panel .section-title{font-size:17px!important;margin-bottom:14px!important}
.exchange-sold-scan-form{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;align-items:end}
.exchange-sold-scan-form label{grid-column:1/-1;font-size:13px!important}
.exchange-sold-scan-form input{height:48px!important;font-size:18px!important;letter-spacing:.3px}
.exchange-sold-scan-form .btn{height:48px!important;min-width:165px}
@media(max-width:600px){.exchange-sold-scan-form{grid-template-columns:1fr}.exchange-sold-scan-form .btn{width:100%}}
.exchange-original-info{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px 12px;padding:8px 10px;margin:0 0 9px;background:#eef7fc;border:1px solid #c9e2f1;border-radius:5px}.exchange-original-info>div{display:flex;flex-direction:column;gap:2px;min-width:0}.exchange-original-info b{font-size:10px;color:#536b7b;font-weight:600}.exchange-original-info strong{font-size:12px;color:#172b3a;overflow-wrap:anywhere}@media(max-width:520px){.exchange-original-info{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style><style id="bk-exchange-scan-status">.exchange-scan-modes{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:5px 0 8px}.exchange-scan-mode{min-width:105px}.exchange-scan-mode.active{background:#176b4b!important;color:#fff!important;border-color:#176b4b!important}#exchangeScanStatus{padding:6px 10px;border-radius:20px;background:#e9f5ee;color:#176b4b;font-weight:700}#exchangeUnifiedScanner{width:100%;min-height:46px;font-size:16px}</style></head><body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap">
<div class="head"><div><h1>Sale Exchange</h1></div><div style="display:flex;gap:7px;flex-wrap:wrap"><a class="btn alt" href="/pos-settings.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;profile=exchange"><i class="bi bi-gear"></i> Exchange POS Settings</a><a class="btn alt" href="/sale_exchanges.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-journal-text"></i> Exchange Register</a><a class="btn alt" href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Sale Invoices</a></div></div>

<?php if($error):?><div class="msg"><?=bk_e($error)?></div><?php endif;?>
<?php if(!$chosen):?>
<section class="panel exchange-sold-scan-panel">
 <h3 class="section-title"><i class="bi bi-upc-scan"></i> Start Exchange — Scan First Sold Product</h3>
 <form method="get" class="field exchange-sold-scan-form" autocomplete="off">
  <input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>">
  <label for="soldBarcodeScan">Barcode / SKU</label>
  <input id="soldBarcodeScan" name="scan_barcode" type="text" autofocus required autocomplete="off" placeholder="Scan the barcode of the product already sold">
  <button class="btn" type="submit"><i class="bi bi-search"></i> Find Sold Product</button>
 </form>
 <div class="muted" style="margin-top:8px">Pehla barcode original Sale Invoice identify karega. Invoice khulne ke baad isi screen ke Barcode box mein baaki returned products ke barcode ek-ek karke scan karein. Sabhi products ek hi Return List mein judenge aur ek hi baar Exchange Save hoga.</div>
</section>
<?php else:?>
<section class="panel">

<div class="field" style="margin-bottom:8px"><label for="exchangeUnifiedScanner">Exchange Scanner</label><div class="exchange-scan-modes" role="group" aria-label="Scan status"><button type="button" class="btn exchange-scan-mode active" data-scan-mode="return">Return</button><button type="button" class="btn alt exchange-scan-mode" data-scan-mode="sell">Sell</button><span id="exchangeScanStatus">Status: Return</span></div><input type="text" id="exchangeUnifiedScanner" autocomplete="off" aria-label="Scan exchange product barcode" placeholder="Scan original sold product to Return"><small id="exchangeScanHelp" class="muted">Return mode: scan a product from the original invoice.</small></div>
<form method="post" id="exchangeForm">
<input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
<input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><input type="hidden" name="sale_id" value="<?=$saleId?>"><input type="hidden" name="scan_item_id" value="<?=$scanItemId?>">

<?php if($showBilledByStaff):?><div class="field" style="max-width:360px;margin:8px 0 12px"><label>Billed By (Staff)<?=$requireBilledByStaff?' *':''?></label><select name="billed_by_staff_id" <?=$requireBilledByStaff?'required':''?> style="width:100%;height:34px;border:1px solid #cfd9d0;border-radius:4px;padding:5px"><?php if($requireBilledByStaff):?><option value="">Select staff</option><?php else:?><option value="0" <?=((int)($_POST['billed_by_staff_id']??0)===0?'selected':'')?>>Owner / Admin</option><?php endif;?><?php foreach($activeStaff as $staff):?><option value="<?=(int)$staff['id']?>" <?=((int)($_POST['billed_by_staff_id']??0)===(int)$staff['id']?'selected':'')?>><?=bk_e($staff['staff_name'])?></option><?php endforeach;?></select></div><?php else:?><input type="hidden" name="billed_by_staff_id" value="0"><?php endif;?>
<section class="panel exchange-column">
<div class="tablewrap"><table id="returnTable"><thead><tr><th>Product</th><th>Brand</th><th>SKU</th><th>Billed By</th><th>Sold By</th><th>Sold Qty</th><th>Previously Returned</th><th>Available Qty</th><th>Original Rate</th><th>Item Disc %</th><th>Total Disc ₹</th><th>Return Qty</th><th>Return Value</th></tr></thead><tbody>
<?php foreach($sold as $it):$already=max(0,(float)$it['qty']-(float)$it['remaining']);$unit=(float)$it['qty']>0?(float)$it['line_total']/(float)$it['qty']:0;?>
<tr <?=($scanItemId!==(int)$it['id'] && (float)($_POST['return_qty'][$it['id']]??0)<=0?'hidden':'')?> data-search="<?=bk_e(strtolower($it['product_name'].' '.($it['brand']??'').' '.($it['sku']??'').' '.($it['barcode']??'')))?>" data-barcode="<?=bk_e(trim((string)($it['barcode']??'')))?>" data-sku="<?=bk_e(trim((string)($it['sku']??'')))?>" data-unit-total="<?=number_format($unit,6,'.','')?>">
<td><b><?=bk_e($it['product_name'])?></b><div class="muted"><?=bk_e($it['barcode']??'')?></div></td><td><?=bk_e($it['brand']??'')?:'—'?></td><td><?=bk_e($it['sku']??'')?></td><td><?=bk_e($it['billed_by_staff_name']??'Owner / Admin')?></td><td><?=bk_e($it['sold_by_staff_name']??'Owner / Admin')?></td><td><?=number_format((float)$it['qty'],0)?></td><td><?=number_format($already,0)?></td><td><?=number_format((float)$it['remaining'],0)?></td><td>₹<?=number_format((float)$it['sale_rate'],2)?></td><td><?=number_format((float)($it['discount_percent']??0),2)?>%</td><td>₹<?=number_format(max(0,((float)$it['qty']*(float)$it['sale_rate'])-(float)$it['line_total']),2)?></td>
<td><input class="qty-input return-qty" type="number" name="return_qty[<?=(int)$it['id']?>]" min="0" max="<?=max(0,(float)$it['remaining'])?>" step="1" value="<?=($scanItemId===(int)$it['id']?1:0)?>" <?=((float)$it['remaining']<=0?'disabled':'')?>></td><td class="return-line">₹0.00</td></tr>
<?php endforeach;?><?php if(!$sold):?><tr><td colspan="13">No items found in this invoice.</td></tr><?php endif;?></tbody></table></div></section><div class="exchange-pos-grid">
<section class="panel replacement-pos pos-shell">
 <div class="pos-title" style="display:flex;align-items:center;justify-content:space-between;gap:8px"><span><i class="bi bi-bag-plus"></i> Replacement Products POS</span><?php if($showClearBill):?><button type="button" class="btn alt" id="clearExchange" style="padding:5px 8px;font-size:10px">Clear Bill</button><?php endif;?></div>
 <div id="productSearchResults" class="product-search-results" role="listbox"></div>
 <div class="bill-items">
  <table class="bill-table" id="newTable">
   <thead><tr><th style="width:42px">Sr. No.</th><th>Product</th><th>Qty</th><th><?=$priceBasis==='mrp'?'MRP':'Sale Rate'?></th><th style="<?=$allowItemDiscount?'':'display:none'?>">Disc %</th><th>Total</th><?php if($showSoldByStaff):?><th>Sold By</th><?php endif;?><th>Action</th></tr></thead>
   <tbody id="replacementRows"></tbody>
  </table>
  <div id="emptyReplacement">Select products to add them to this exchange bill.</div>
 </div>
</section>

<div class="bill-summary exchange-bill-summary">
 <div class="billing-location-note"><div><strong>Sales Business</strong><span><?=bk_e($businessName??'')?></span></div><div><strong>Sales Branch</strong><span><?=bk_e($branchName??'')?></span></div></div>
 <?php if($showInvoiceDate):?><div class="field"><label>Invoice Date (Today)</label><input type="date" name="exchange_date" value="<?=bk_e(date('Y-m-d'))?>" readonly aria-readonly="true" tabindex="-1" required></div><?php endif;?>
  <div class="exchange-original-info"><div><b>Original Invoice</b><strong><?=bk_e($chosen['invoice_no'])?></strong></div><div><b>Sale Date</b><strong><?=bk_e($chosen['invoice_date'])?></strong></div><?php if(!$showCustomerName&&!empty($chosen['customer_name'])):?><div><b>Customer</b><strong><?=bk_e($chosen['customer_name'])?></strong></div><?php endif;?><?php if(!$showCustomerPhone&&!empty($chosen['customer_phone'])):?><div><b>Mobile</b><strong><?=bk_e($chosen['customer_phone'])?></strong></div><?php endif;?></div>
 <?php if($showCustomerName||$showCustomerPhone):?><div class="customer-entry" style="grid-template-columns:repeat(<?=($showCustomerName?1:0)+($showCustomerPhone?1:0)?>,minmax(0,1fr))"><?php if($showCustomerName):?><div class="field"><label>Customer Name</label><input name="customer_name" value="<?=bk_e((string)($_POST['customer_name']??($chosen['customer_name']??'')))?>" placeholder="Walk-in Customer" <?=$requireCustomerName?'required':''?>><small style="font-size:9px;color:#a33e35"><?=$requireCustomerName?'Required':'Optional'?></small></div><?php endif;?><?php if($showCustomerPhone):?><div class="field"><label>Mobile Number</label><input name="customer_phone" inputmode="numeric" value="<?=bk_e((string)($_POST['customer_phone']??($chosen['customer_phone']??'')))?>" placeholder="Customer mobile" <?=$requireCustomerPhone?'required':''?>></div><?php endif;?></div><?php endif;?>
 <?php if($showPaymentMode):?><div class="payment-mode-field"><label>Payment Mode</label><div class="payment-methods"><?php foreach($allowedPaymentModes as $mode):?><label class="payment-option"><input type="radio" name="payment_mode" value="<?=bk_e($mode)?>" <?=$mode===$defaultPaymentMode?'checked':''?>><span><?=bk_e($mode)?></span></label><?php endforeach;?></div></div><?php else:?><input type="hidden" name="payment_mode" value="<?=bk_e($defaultPaymentMode)?>"><?php endif;?>
 <div><span>Subtotal</span><strong id="replacementSubtotal">₹0.00</strong></div>
 <div style="<?=$allowItemDiscount||$allowBillDiscount?'':'display:none'?>"><span>Discount</span><strong id="replacementDiscountTotal">-₹0.00</strong></div>
 <?php if($allowBillDiscount):?><div><span>Bill Discount (₹)</span><input id="replacementBillDiscount" name="replacement_bill_discount" type="number" min="0" step="0.01" value="0" style="width:105px;height:25px;border:1px solid #cfd9d0;border-radius:4px;padding:3px;text-align:right;text-align:right"></div><?php else:?><input type="hidden" id="replacementBillDiscount" name="replacement_bill_discount" value="0"><?php endif;?>
 <div><span>GST (auto)</span><strong id="replacementTax">₹0.00</strong></div><div class="grand"><b>Grand Total</b><b id="replacementGrand">₹0.00</b></div>
</div>
</div>
<div class="total-strip">
 <div><span>Returned Product Value</span><strong id="returnTotal">₹0.00</strong></div>
 <div><span>Replacement Product Value</span><strong id="newTotal">₹0.00</strong></div>
 <div><span>Difference</span><strong id="differenceTotal">₹0.00</strong></div>
</div>
<div class="settlement" id="collectBox">
 <b>Additional Amount to Collect</b>
 <div class="grid" style="margin-top:8px"><div class="field"><label>Amount to Collect</label><input id="collectAmount" readonly value="₹0.00"></div></div>
</div>
<div class="settlement hide" id="refundBox">
 <b>Amount to Settle with Customer</b>
 <div class="grid" style="margin-top:8px"><div class="field"><label>Refund / Credit Method</label><select name="refund_method"><option value="cash_refund">Cash Refund</option><?php if(trim((string)($_POST['customer_name']??($chosen['customer_name']??'')))!==''):?><option value="customer_credit">Customer Credit Note</option><?php endif;?></select></div><div class="field"><label>Amount</label><input id="refundAmount" readonly value="₹0.00"></div></div>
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
 function filter(input,table,hideUntilSearch=false){if(!input||!table)return;const apply=()=>{const term=input.value.trim().toLowerCase();table.querySelectorAll('tbody tr[data-search]').forEach(row=>row.hidden=(hideUntilSearch&&!term)||!row.dataset.search.includes(term));};input.addEventListener('input',apply);apply();}
 const soldScanner=document.getElementById('soldBarcodeScan');if(soldScanner){soldScanner.focus();soldScanner.select();}
 const unifiedScanner=document.getElementById('exchangeUnifiedScanner');
 let scanMode='return';
 const modeButtons=[...document.querySelectorAll('[data-scan-mode]')];
 const statusBadge=document.getElementById('exchangeScanStatus'),scanHelp=document.getElementById('exchangeScanHelp');
 function setScanMode(mode){scanMode=mode==='sell'?'sell':'return';modeButtons.forEach(b=>{const active=b.dataset.scanMode===scanMode;b.classList.toggle('active',active);b.classList.toggle('alt',!active);});statusBadge.textContent='Status: '+(scanMode==='return'?'Return':'Sell');scanHelp.textContent=scanMode==='return'?'Return mode: scan a product from the original invoice.':'Sell mode: scan/search a replacement product from this branch stock.';unifiedScanner.placeholder=scanMode==='return'?'Scan original sold product to Return':'Scan replacement product to Sell';unifiedScanner.focus();unifiedScanner.select();}
 modeButtons.forEach(b=>b.addEventListener('click',()=>setScanMode(b.dataset.scanMode)));
 if(unifiedScanner){unifiedScanner.focus();unifiedScanner.addEventListener('keydown',event=>{if(event.key!=='Enter')return;event.preventDefault();const code=unifiedScanner.value.trim();if(!code)return;
 if(scanMode==='return'){const normalized=code.toLowerCase();const rows=[...document.querySelectorAll('#returnTable tbody tr[data-barcode],#returnTable tbody tr[data-sku]')].filter(row=>(row.dataset.barcode||'').trim().toLowerCase()===normalized||(row.dataset.sku||'').trim().toLowerCase()===normalized);if(!rows.length){alert('Scanned barcode/SKU is not in the original invoice.');unifiedScanner.select();return;}const target=rows.find(row=>{const input=row.querySelector('.return-qty');return input&&!input.disabled&&(Number(input.value)||0)<(Number(input.max)||0);});const qty=target&&target.querySelector('.return-qty');if(!qty){alert('No return quantity is available for this item.');unifiedScanner.select();return;}target.hidden=false;qty.value=String((Number(qty.value)||0)+1);qty.dispatchEvent(new Event('input',{bubbles:true}));qty.dispatchEvent(new Event('change',{bubbles:true}));unifiedScanner.value='';unifiedScanner.focus();return;}
 scanner.value=code;const list=matches();const exact=list.find(p=>fields.some(k=>String(p[k]??'').toLowerCase()===code.toLowerCase()));if(exact||list.length===1){addProduct(exact||list[0]);scanner.value='';resultsBox.style.display='none';resultsBox.innerHTML='';}else showMatches();unifiedScanner.value='';unifiedScanner.focus();});}
 const form=document.getElementById('exchangeForm');if(!form)return;
 const collectBox=document.getElementById('collectBox'),refundBox=document.getElementById('refundBox'),evenBox=document.getElementById('evenBox');

 function calculate(){
  let returned=0,replacement=0,returnCount=0,newCount=0,sub=0,itemDiscount=0,tax=0,netTaxable=0;
  const rows=[...document.querySelectorAll('#replacementRows tr')];
  document.querySelectorAll('#returnTable .return-qty').forEach(input=>{const tr=input.closest('tr'),qty=Math.max(0,Number(input.value)||0),max=Number(input.max)||0; if(qty>max)input.value=max;const amount=Math.max(0,Number(input.value)||0)*(Number(tr.dataset.unitTotal)||0);tr.querySelector('.return-line').textContent=money(amount);returned+=amount;if(Number(input.value)>0)returnCount++;});
  rows.forEach(tr=>{const input=tr.querySelector('.new-qty'),qty=Math.max(0,Number(input.value)||0),max=Number(input.max)||0;if(qty>max)input.value=max;const q=Math.max(0,Number(input.value)||0),rate=Number(tr.dataset.rate)||0,disc=Math.max(0,Math.min(100,Number(tr.querySelector('.new-discount')?.value)||0)),base=q*rate,off=Math.round((base*disc/100)*100)/100,after=base-off;sub+=base;itemDiscount+=off;tr.dataset.after=String(after);const discAmount=tr.querySelector('.new-discount-amount');if(discAmount)discAmount.textContent=money(off);const line=tr.querySelector('.new-line');if(line)line.textContent=money(after);if(q>0)newCount++;});
  const billInput=document.getElementById('replacementBillDiscount'),billOff=Math.min(Math.max(0,Number(billInput?.value)||0),Math.max(0,sub-itemDiscount)),discountable=Math.max(0,sub-itemDiscount);
  rows.forEach(tr=>{const input=tr.querySelector('.new-qty'),q=Math.max(0,Number(input.value)||0),rate=Number(tr.dataset.rate)||0,disc=Math.max(0,Math.min(100,Number(tr.querySelector('.new-discount')?.value)||0)),after=q*rate*(1-disc/100),share=discountable>0?billOff*(after/discountable):0,gross=Math.max(0,after-share),gst=Number(tr.dataset.gst)||0,taxable=gross/(1+gst/100),taxLine=gross-taxable;tr.querySelector('.new-line').textContent=money(gross);replacement+=gross;netTaxable+=taxable;tax+=taxLine;});
  const diff=Math.round((replacement-returned)*100)/100;
  document.getElementById('replacementSubtotal').textContent=money(sub);document.getElementById('replacementDiscountTotal').textContent='-'+money(itemDiscount+billOff);document.getElementById('replacementTax').textContent=money(tax);document.getElementById('replacementGrand').textContent=money(replacement);
  document.getElementById('returnTotal').textContent=money(returned);document.getElementById('newTotal').textContent=money(replacement);
  document.getElementById('differenceTotal').textContent=(diff>0?'+':diff<0?'-':'')+money(Math.abs(diff));
  collectBox.classList.toggle('hide',diff<=0.009);refundBox.classList.toggle('hide',diff>=-0.009);evenBox.classList.toggle('hide',Math.abs(diff)>0.009);
  document.getElementById('collectAmount').value=money(Math.max(0,diff));document.getElementById('refundAmount').value=money(Math.max(0,-diff));
  return {returned,replacement,returnCount,newCount};
 }
 form.querySelectorAll('.return-qty').forEach(input=>input.addEventListener('input',calculate));
 const availableProducts=<?=json_encode($availableProducts,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
 const scanner=unifiedScanner,resultsBox=document.getElementById('productSearchResults');
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const exchangeStaff=<?=json_encode($activeStaff,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
 const SHOW_SOLD_BY_STAFF=<?=$showSoldByStaff?'true':'false'?>,REQUIRE_SOLD_BY_STAFF=<?=$requireSoldByStaff?'true':'false'?>,REQUIRE_BILLED_BY_STAFF=<?=$requireBilledByStaff?'true':'false'?>,DEFAULT_PAYMENT_MODE=<?=json_encode($defaultPaymentMode)?>;
 const SHOW_PRODUCT_META=<?=$showProductMeta?'true':'false'?>,SHOW_STOCK_IN_SEARCH=<?=$showStockInSearch?'true':'false'?>;
 const fields=['product_name','sku','barcode','hsn','category','brand','color','size','unit','description','tags','rack_location','fabric','pattern','fit_type','gender','season','design_no'];
 function matches(){const terms=scanner.value.trim().toLowerCase().split(/\\s+/).filter(Boolean);if(!terms.length)return [];return availableProducts.filter(p=>{const hay=fields.map(k=>String(p[k]??'')).join(' ').toLowerCase();return terms.every(t=>hay.includes(t));}).slice(0,30);}
 function addProduct(p){
  let row=Array.from(document.querySelectorAll('#replacementRows tr')).find(x=>x.dataset.pid===String(p.id));
  if(row){const q=row.querySelector('.new-qty'),n=(Number(q.value)||0)+1;if(n>Math.floor(Number(p.stock)||0)){alert('Available stock is only '+Number(p.stock)+' for this product.');return;}q.value=n;}
  else{
   const tr=document.createElement('tr');tr.dataset.pid=p.id;tr.dataset.rate=p.exchange_rate;tr.dataset.gst=p.gst_percent;
   const pid=Number(p.id);
   const soldOptions=(REQUIRE_SOLD_BY_STAFF?'<option value="">Select staff</option>':'<option value="0">Owner / Admin</option>')+exchangeStaff.map(s=>'<option value="'+Number(s.id)+'">'+esc(s.staff_name)+'</option>').join('');
   const soldByCell=SHOW_SOLD_BY_STAFF?'<td><select class="new-sold-by" name="new_sold_by_staff_id['+pid+']" '+(REQUIRE_SOLD_BY_STAFF?'required':'')+' style="width:100%;min-width:82px;padding:5px;border:1px solid #d6dfd7;border-radius:4px;font-size:10px">'+soldOptions+'</select></td>':'';
   const soldByHidden=SHOW_SOLD_BY_STAFF?'':'<input type="hidden" name="new_sold_by_staff_id['+pid+']" value="0">';
   const metaHtml=SHOW_PRODUCT_META?'<small style="display:block;color:#7c897f">'+esc([p.color,p.size,p.sku].filter(Boolean).join(' · '))+'</small>':'';
   tr.innerHTML='<td class="row-number"></td><td>'+soldByHidden+'<input type="hidden" name="new_qty['+pid+']" value="1" class="new-qty" max="'+Math.floor(Number(p.stock))+'"><b>'+esc(p.product_name)+'</b>'+metaHtml+'</td><td><input type="number" class="qty-visible" min="1" max="'+Math.floor(Number(p.stock))+'" step="1" value="1"></td><td>₹'+Number(p.exchange_rate).toFixed(2)+'</td><td style="<?php if(!$allowItemDiscount):?>display:none<?php endif;?>"><?php if($allowItemDiscount):?><input type="number" class="new-discount" name="new_discount['+pid+']" min="0" max="100" step="0.01" value="0" style="width:55px"><?php else:?>0<?php endif;?></td><td class="new-line">₹'+Number(p.exchange_rate).toFixed(2)+'</td>'+soldByCell+'<td><button type="button" class="remove">×</button></td>';
   const hidden=tr.querySelector('.new-qty'),qty=tr.querySelector('.qty-visible');
   qty.addEventListener('input',()=>{hidden.value=Math.max(1,Math.min(Number(qty.max)||1,Math.round(Number(qty.value)||1)));qty.value=hidden.value;calculate();});
   tr.querySelector('.new-discount')?.addEventListener('input',calculate);
   tr.querySelector('.remove').addEventListener('click',()=>{tr.remove();[...document.querySelectorAll('#replacementRows tr')].forEach((r,i)=>{const n=r.querySelector('.row-number');if(n)n.textContent=i+1;});updateEmpty();calculate();});
   document.getElementById('replacementRows').appendChild(tr);
   [...document.querySelectorAll('#replacementRows tr')].forEach((r,i)=>{const n=r.querySelector('.row-number');if(n)n.textContent=i+1;});
  }
  updateEmpty();calculate();
 }
 function updateEmpty(){const empty=document.getElementById('emptyReplacement');if(empty)empty.style.display=document.querySelectorAll('#replacementRows tr').length?'none':'block';}
 function showMatches(){const list=matches();if(!scanner.value.trim()){resultsBox.innerHTML='';resultsBox.style.display='none';return;}
  resultsBox.innerHTML=list.map(p=>'<button type="button" class="product-search-result" data-product-id="'+Number(p.id)+'"><strong>'+esc(p.product_name)+'</strong><span>'+esc([p.color,p.size,p.sku,p.barcode,p.brand,p.hsn].filter(Boolean).join(' · '))+'</span><b>'+(SHOW_STOCK_IN_SEARCH?'Stock '+Number(p.stock)+' · ':'')+'₹'+Number(p.exchange_rate).toFixed(2)+'</b></button>').join('')||'<div class="product-search-empty">No matching product found.</div>';
  resultsBox.style.display='block';
 }
 scanner.addEventListener('input',showMatches);
 document.getElementById('replacementBillDiscount')?.addEventListener('input',calculate);
 document.getElementById('clearExchange')?.addEventListener('click',()=>{
  document.querySelectorAll('#returnTable .return-qty').forEach(input=>{if(!input.disabled)input.value=0;});
  document.getElementById('replacementRows').innerHTML='';
  const billDiscount=document.getElementById('replacementBillDiscount');if(billDiscount)billDiscount.value='0';
  const scannerField=document.getElementById('exchangeUnifiedScanner');if(scannerField)scannerField.value='';
  const billed=document.querySelector('[name="billed_by_staff_id"]');if(billed)billed.value=REQUIRE_BILLED_BY_STAFF?'':'0';
  ['customer_name','customer_phone','reason'].forEach(name=>{const field=form.elements.namedItem(name);if(field)field.value='';});
  const payment=form.elements.namedItem('payment_mode');if(payment)payment.value=DEFAULT_PAYMENT_MODE;
  updateEmpty();calculate();
 });
 resultsBox.addEventListener('click',e=>{const btn=e.target.closest('[data-product-id]');if(!btn)return;const p=availableProducts.find(x=>Number(x.id)===Number(btn.dataset.productId));if(p)addProduct(p);scanner.value='';resultsBox.style.display='none';resultsBox.innerHTML='';scanner.focus();});
 scanner.addEventListener('keydown',e=>{if(e.key!=='Enter'||scanMode!=='sell')return;e.preventDefault();const list=matches();if(!list.length){alert('No matching replacement product found.');return;}const exact=list.find(p=>fields.some(k=>String(p[k]??'').toLowerCase()===scanner.value.trim().toLowerCase()));if(exact||list.length===1){addProduct(exact||list[0]);scanner.value='';resultsBox.style.display='none';resultsBox.innerHTML='';}else showMatches();});
 document.addEventListener('click',e=>{if(!e.target.closest('.compact-scan'))resultsBox.style.display='none';});
 form.addEventListener('submit',e=>{const x=calculate();if(!x.returnCount){e.preventDefault();alert('Select at least one returned product.');return;}if(!x.newCount){e.preventDefault();alert('Select at least one replacement product.');return;}});
 calculate();
})();
</script>
<script src="/assets/js/mobile-cards.js?v=2" defer></script>
</body></html>

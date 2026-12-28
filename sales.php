<?php
declare(strict_types=1);

// Temporary, page-local fatal handler so Sales POS failures are visible even
// when Hostinger does not expose PHP error logs.
register_shutdown_function(static function (): void {
    $last = error_get_last();
    if (!$last || !in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
    if (!headers_sent()) http_response_code(500);
    echo '<div style="margin:24px;padding:16px;border:1px solid #e4b8b8;background:#fff5f5;color:#7f1d1d;font:14px Arial,sans-serif">';
    echo '<strong>Sales POS error:</strong> ' . htmlspecialchars((string)$last['message'], ENT_QUOTES, 'UTF-8');
    echo ' <small>(' . htmlspecialchars(basename((string)$last['file']), ENT_QUOTES, 'UTF-8') . ':' . (int)$last['line'] . ')</small></div>';
});

try {
    require_once __DIR__ . '/includes/bootstrap.php';
    $user = bk_require_login();
    $uid = (int)$user['id'];
    $db = bk_db();
    require_once __DIR__ . '/includes/sale-exchange.php';
    require_once __DIR__ . '/includes/billing-calculations.php';
    bk_sale_exchange_ensure_schema($db);
} catch (Throwable $startupError) {
    error_log('BillKendra Sales POS startup failure: ' . $startupError->getMessage() . ' in ' . $startupError->getFile() . ':' . $startupError->getLine());
    if (!headers_sent()) http_response_code(500);
    echo 'Sales POS startup error: ' . htmlspecialchars($startupError->getMessage(), ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars(basename($startupError->getFile()), ENT_QUOTES, 'UTF-8') . ':' . (int)$startupError->getLine() . ')';
    exit;
}
$businesses=[];$branches=[];$activeStaff=[];$activeStaffMap=[];$customers=[];$products=[];$sales=[];$requireCustomerName=false;$error='';$notice='';$businessId=(int)($_GET['business_id']??$_SESSION['bk_business_id']??0);$branchId=(int)($_GET['branch_id']??$_SESSION['bk_branch_id']??0);
try {
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
$db->query("CREATE TABLE IF NOT EXISTS bk_sales (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(100) NOT NULL,invoice_date DATE NOT NULL,customer_name VARCHAR(180) DEFAULT NULL,customer_phone VARCHAR(30) DEFAULT NULL,
 subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,round_off DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_sales_scope(user_id,business_id,branch_id,invoice_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_customers(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,customer_name VARCHAR(180) NOT NULL,phone VARCHAR(25) DEFAULT NULL,email VARCHAR(190) DEFAULT NULL,gstin VARCHAR(15) DEFAULT NULL,state VARCHAR(100) DEFAULT NULL,address VARCHAR(255) DEFAULT NULL,opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX idx_customer_scope(user_id,business_id,branch_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
foreach(["customer_gstin"=>"VARCHAR(15) NULL","customer_state"=>"VARCHAR(100) NULL","customer_address"=>"VARCHAR(255) NULL"] as $cn=>$ct){$ck=$db->query("SHOW COLUMNS FROM bk_sales LIKE '$cn'");if($ck&&$ck->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN $cn $ct");}
$roundOffCol=$db->query("SHOW COLUMNS FROM bk_sales LIKE 'round_off'");if($roundOffCol&&$roundOffCol->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN round_off DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER discount_total");$paymentCol=$db->query("SHOW COLUMNS FROM bk_sales LIKE 'payment_mode'");if($paymentCol&&$paymentCol->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN payment_mode VARCHAR(80) NOT NULL DEFAULT 'Cash' AFTER customer_address");elseif($paymentCol&&($pc=$paymentCol->fetch_assoc())&&stripos((string)$pc['Type'],'varchar(80)')===false)$db->query("ALTER TABLE bk_sales MODIFY payment_mode VARCHAR(80) NOT NULL DEFAULT 'Cash'");$billedStaffCol=$db->query("SHOW COLUMNS FROM bk_sales LIKE 'billed_by_staff_id'");if($billedStaffCol&&$billedStaffCol->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN billed_by_staff_id BIGINT UNSIGNED NULL AFTER branch_id");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,sale_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,sku VARCHAR(100) DEFAULT NULL,barcode VARCHAR(100) DEFAULT NULL,qty DECIMAL(14,3) NOT NULL DEFAULT 0,sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 INDEX idx_sale_item_sale(sale_id),INDEX idx_sale_item_source(purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_returns(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,sale_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) DEFAULT 0,tax_total DECIMAL(14,2) DEFAULT 0,grand_total DECIMAL(14,2) DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX idx_sale_return_scope(user_id,business_id,branch_id,return_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_return_items(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,return_id BIGINT UNSIGNED NOT NULL,sale_item_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,qty DECIMAL(14,3) DEFAULT 0,sale_rate DECIMAL(14,2) DEFAULT 0,gst_percent DECIMAL(5,2) DEFAULT 0,line_total DECIMAL(14,2) DEFAULT 0,INDEX idx_sale_return_item(return_id),INDEX idx_sale_return_source(sale_item_id),INDEX idx_sale_return_purchase_item(purchase_item_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$col=$db->query("SHOW COLUMNS FROM bk_sale_items LIKE 'discount_percent'");if($col&&$col->num_rows===0)$db->query("ALTER TABLE bk_sale_items ADD COLUMN discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER gst_percent");$soldStaffCol=$db->query("SHOW COLUMNS FROM bk_sale_items LIKE 'sold_by_staff_id'");if($soldStaffCol&&$soldStaffCol->num_rows===0)$db->query("ALTER TABLE bk_sale_items ADD COLUMN sold_by_staff_id BIGINT UNSIGNED NULL AFTER purchase_item_id");
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_POST['business_id']??$_GET['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$valid=false;foreach($businesses as $b)if((int)$b['id']===$businessId)$valid=true;if(!$valid)$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_POST['branch_id']??$_GET['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$valid=false;foreach($branches as $b)if((int)$b['id']===$branchId)$valid=true;if(!$valid)$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
$db->query("CREATE TABLE IF NOT EXISTS bk_staff (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 staff_name VARCHAR(180) NOT NULL,phone VARCHAR(25) DEFAULT NULL,email VARCHAR(190) DEFAULT NULL,designation VARCHAR(100) DEFAULT NULL,
 salary DECIMAL(14,2) NOT NULL DEFAULT 0,joining_date DATE DEFAULT NULL,status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
 INDEX idx_staff_scope(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$activeStaff=[];$activeStaffMap=[];$staffQuery=$db->prepare("SELECT id,staff_name FROM bk_staff WHERE user_id=? AND business_id=? AND branch_id=? AND status='Active' ORDER BY staff_name");if($staffQuery){$staffQuery->bind_param('iii',$uid,$businessId,$branchId);$staffQuery->execute();$staffResult=$staffQuery->get_result();while($staffRow=$staffResult->fetch_assoc()){$activeStaff[]=$staffRow;$activeStaffMap[(int)$staffRow['id']]=$staffRow['staff_name'];}$staffQuery->close();}
$customers=[];$cq=$db->prepare('SELECT id,customer_name,phone,gstin,state,address FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY customer_name');$cq->bind_param('iii',$uid,$businessId,$branchId);$cq->execute();$cr=$cq->get_result();while($cx=$cr->fetch_assoc())$customers[]=$cx;$cq->close();
$oldCustomers=$db->prepare("SELECT customer_name,customer_phone FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND TRIM(COALESCE(customer_name,''))<>'' GROUP BY TRIM(customer_name),TRIM(COALESCE(customer_phone,''))");
if($oldCustomers){$oldCustomers->bind_param('iii',$uid,$businessId,$branchId);$oldCustomers->execute();$or=$oldCustomers->get_result();while($ox=$or->fetch_assoc()){$exists=false;foreach($customers as $cx){if(strcasecmp(trim((string)$cx['customer_name']),trim((string)$ox['customer_name']))===0&&preg_replace('/\\D+/','',(string)$cx['phone'])===preg_replace('/\\D+/','',(string)$ox['customer_phone'])){$exists=true;break;}}if(!$exists)$customers[]=['id'=>0,'customer_name'=>trim((string)$ox['customer_name']),'phone'=>trim((string)$ox['customer_phone']),'gstin'=>'','state'=>'','address'=>''];}$oldCustomers->close();}
require_once __DIR__ . '/includes/pos-settings.php';
$posSettings=bk_pos_settings_load($db,$uid,$businessId);
$posGlobal=bk_pos_global_settings_load($db);
$posSettings=array_merge($posSettings,$posGlobal);
$requireCustomerName=(int)$posSettings['require_customer_name']===1;
$requireCustomerPhone=(int)$posSettings['require_customer_phone']===1;
$requireBilledByStaff=false;
$requireSoldByStaff=(int)$posSettings['require_sold_by_staff']===1;
$allowItemDiscount=(int)$posSettings['enable_item_discount']===1&&(int)$posSettings['show_item_discount']===1;
$allowBillDiscount=(int)$posSettings['enable_bill_discount']===1&&(int)$posSettings['show_bill_discount']===1;
$allowedPaymentModes=[];
if(!empty($posSettings['payment_cash']))$allowedPaymentModes[]='Cash';
if(!empty($posSettings['payment_upi']))$allowedPaymentModes[]='UPI';
if(!empty($posSettings['payment_card']))$allowedPaymentModes[]='Card';
$catalogueTable=$db->query("SHOW TABLES LIKE 'bk_master_catalogues'");
if($catalogueTable&&$catalogueTable->num_rows>0){$pm=$db->prepare("SELECT name FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='payment' AND is_active=1 ORDER BY name");$pm->bind_param('ii',$uid,$businessId);$pm->execute();$pr=$pm->get_result();while($px=$pr->fetch_assoc()){$customMode=trim((string)$px['name']);if($customMode!==''&&!in_array($customMode,$allowedPaymentModes,true))$allowedPaymentModes[]=$customMode;}$pm->close();}
if(!$allowedPaymentModes)$allowedPaymentModes=['Cash'];
$defaultPaymentMode=in_array($posSettings['default_payment_mode'],$allowedPaymentModes,true)?$posSettings['default_payment_mode']:$allowedPaymentModes[0];
$showCustomerName=(int)$posSettings['show_customer_name']===1||$requireCustomerName;
$showCustomerPhone=(int)$posSettings['show_customer_phone']===1||$requireCustomerPhone;
$showBilledByStaff=false;
$showSoldByStaff=(int)$posSettings['show_sold_by_staff']===1||$requireSoldByStaff;
$showItemDiscount=$allowItemDiscount;
$showBillDiscount=$allowBillDiscount;
$error='';$notice='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $date=date('Y-m-d');$billedByStaffId=(int)($_POST['billed_by_staff_id']??0);if($requireBilledByStaff&&$billedByStaffId<1)$error='Please select the staff member who billed this invoice.';if($billedByStaffId>0&&!isset($activeStaffMap[$billedByStaffId]))$error='Selected Billed By staff is not active in this branch.';$paymentMode=(string)($_POST['payment_mode']??$defaultPaymentMode);if(!in_array($paymentMode,$allowedPaymentModes,true))$paymentMode=$defaultPaymentMode;$customer=trim((string)($_POST['customer_name']??''));$phone=trim((string)($_POST['customer_phone']??''));if($requireCustomerName&&$customer==='')$error='Customer name is required. Please enter the customer name before saving this bill.';if($requireCustomerPhone&&$phone==='')$error='Customer mobile number is required. Please enter the mobile number before saving this bill.';$customerGstin=trim((string)($_POST['customer_gstin']??''));$customerState=trim((string)($_POST['customer_state']??''));$customerAddress=trim((string)($_POST['customer_address']??''));$notes=trim((string)($_POST['notes']??''));$billDiscount=$allowBillDiscount?max(0,(float)($_POST['bill_discount']??0)):0;$items=$_POST['items']??[];$clean=[];$subtotal=0;$tax=0;$discountTotal=0;
 $requestedByPid=[];foreach($items as $requestItem){$requestPid=(int)($requestItem['purchase_item_id']??0);$requestQty=max(0.0,(float)($requestItem['qty']??0));if($requestPid>0&&$requestQty>0)$requestedByPid[$requestPid]=($requestedByPid[$requestPid]??0)+$requestQty;}
 $invoiceLimit=bk_subscription_limit_status($db,$uid,'invoices');
 if(!$invoiceLimit['allowed']) $error='Your '.$invoiceLimit['plan'].' plan monthly invoice limit ('.$invoiceLimit['limit'].') has been reached. Upgrade your plan to continue billing.';
 $db->begin_transaction();
 foreach($items as $it){if($error)break;$pid=(int)($it['purchase_item_id']??0);$soldByStaffId=(int)($it['sold_by_staff_id']??0);if($requireSoldByStaff&&$soldByStaffId<1){$error='Please select Sold By staff for every product.';break;}if($soldByStaffId>0&&!isset($activeStaffMap[$soldByStaffId])){$error='Selected Sold By staff is not active in this branch.';break;}$qty=max(0.0,(float)($it['qty']??0));$rate=0.0;$discountPercent=$allowItemDiscount?max(0,min(100,(float)($it['discount_percent']??0))):0;if(!$pid||$qty<=0)continue;
  $lock=$db->prepare("SELECT pi.id FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id WHERE pi.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=? FOR UPDATE");
  $lock->bind_param('iiii',$pid,$uid,$businessId,$branchId);$lock->execute();$locked=$lock->get_result()->fetch_assoc();$lock->close();
  $st=$db->prepare("SELECT pi.id,pi.product_name,pi.sku,pi.barcode,pi.gst_percent,pi.sale_rate,pi.mrp,pi.qty-COALESCE(pr.qty,0)-COALESCE(si.qty,0)+COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id WHERE srit.purchase_item_id=pi.id),0)+COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=pi.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=pi.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0) AS stock FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_purchase_return_items GROUP BY purchase_item_id) pr ON pr.purchase_item_id=pi.id LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_sale_items GROUP BY purchase_item_id) si ON si.purchase_item_id=pi.id WHERE pi.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=?");
  $st->bind_param('iiii',$pid,$uid,$businessId,$branchId);$st->execute();$prod=$st->get_result()->fetch_assoc();$st->close();
  if(!$locked||!$prod){$error='Selected product is not available in this branch.';break;}if(($requestedByPid[$pid]??0)>(float)$prod['stock']){$error='Insufficient stock for '. $prod['product_name'].'. Available: '.$prod['stock'];break;}
  $gst=(float)$prod['gst_percent'];$rate=$posSettings['price_basis']==='sale_rate'?(float)$prod['sale_rate']:(float)$prod['mrp'];if($rate<=0)$rate=(float)($prod['sale_rate']?:$prod['mrp']);$base=$qty*$rate;$discount=$base*$discountPercent/100;$grossAfterDiscount=$base-$discount;$subtotal+=$base;$discountTotal+=$discount;$clean[]=['id'=>$pid,'name'=>$prod['product_name'],'sku'=>$prod['sku'],'barcode'=>$prod['barcode'],'qty'=>$qty,'rate'=>$rate,'gst'=>$gst,'discount_percent'=>$discountPercent,'sold_by_staff_id'=>$soldByStaffId?:null,'gross'=>$grossAfterDiscount,'taxable'=>0,'total'=>0];
 }
 if(!$error&&!$branchId)$error='Selected Business has no Branch.';
 if(!$error&&!$clean)$error='At least one product with quantity is required.';
 if($error){$db->rollback();}
 if(!$error){
  $calculation=bk_calculate_sales_document($clean,['bill_discount_amount'=>$billDiscount,'tax_mode'=>(string)($posSettings['tax_mode']??'inclusive'),'round_off_method'=>(string)($posSettings['round_off_method']??'normal'),'round_off_nearest'=>(float)($posSettings['round_off_nearest']??0)]);
  foreach($calculation['lines'] as $calculatedLine){$sourceIndex=(int)$calculatedLine['source_index'];if(isset($clean[$sourceIndex])){$clean[$sourceIndex]['taxable']=$calculatedLine['taxable_amount'];$clean[$sourceIndex]['total']=$calculatedLine['line_total'];}}
  $subtotal=$calculation['subtotal'];$tax=$calculation['tax_total'];$discountTotal=$calculation['discount_total'];$roundOff=$calculation['round_off'];$grand=$calculation['grand_total'];
  $invoiceNo='BK-SAL-'.date('Y').'-'.str_pad((string)(time()%1000000),6,'0',STR_PAD_LEFT);
  try{if($customer!==''||$phone!==''){$exists=false;$find=$db->prepare("SELECT customer_name,phone FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?))");if($find){$find->bind_param('iiis',$uid,$businessId,$branchId,$customer);$find->execute();$fr=$find->get_result();$normalPhone=preg_replace('/\\D+/','',$phone);while($cx=$fr->fetch_assoc()){if(preg_replace('/\\D+/','',(string)$cx['phone'])===$normalPhone){$exists=true;break;}}$find->close();}if(!$exists&&$customer!==''){$add=$db->prepare("INSERT INTO bk_customers(user_id,business_id,branch_id,customer_name,phone) VALUES(?,?,?,?,?)");$add->bind_param('iiiss',$uid,$businessId,$branchId,$customer,$phone);$add->execute();$add->close();}}
   $st=$db->prepare('INSERT INTO bk_sales(user_id,business_id,branch_id,billed_by_staff_id,invoice_no,invoice_date,customer_name,customer_phone,customer_gstin,customer_state,customer_address,payment_mode,subtotal,tax_total,discount_total,round_off,grand_total,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$types='iiii'.str_repeat('s',8).str_repeat('d',5).'s';$billedByValue=$billedByStaffId?:null;$st->bind_param($types,$uid,$businessId,$branchId,$billedByValue,$invoiceNo,$date,$customer,$phone,$customerGstin,$customerState,$customerAddress,$paymentMode,$subtotal,$tax,$discountTotal,$roundOff,$grand,$notes);if(!$st->execute())throw new Exception('Could not save invoice.');$saleId=$db->insert_id;$st->close();
   $st=$db->prepare('INSERT INTO bk_sale_items(sale_id,purchase_item_id,sold_by_staff_id,product_name,sku,barcode,qty,sale_rate,gst_percent,discount_percent,line_total) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
   foreach($clean as $it){$soldByValue=$it['sold_by_staff_id']??null;$st->bind_param('iiisssddddd',$saleId,$it['id'],$soldByValue,$it['name'],$it['sku'],$it['barcode'],$it['qty'],$it['rate'],$it['gst'],$it['discount_percent'],$it['total']);if(!$st->execute())throw new Exception('Could not save invoice items.');}$st->close();$db->commit();header('Location: /sale_invoices.php?business_id='.$businessId.'&branch_id='.$branchId.'&view='.$saleId.'&autoprint=1');exit;
  }catch(Throwable $e){$db->rollback();$error=$e->getMessage();}
 }
}
$products=[];$st=$db->prepare("SELECT pi.*,(pi.qty-COALESCE(pr.qty,0)-COALESCE(si.qty,0)+COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id WHERE srit.purchase_item_id=pi.id),0)+COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=pi.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=pi.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)) stock FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_purchase_return_items GROUP BY purchase_item_id) pr ON pr.purchase_item_id=pi.id LEFT JOIN (SELECT purchase_item_id,SUM(qty) qty FROM bk_sale_items GROUP BY purchase_item_id) si ON si.purchase_item_id=pi.id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND pi.qty-COALESCE(pr.qty,0)-COALESCE(si.qty,0)+COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id WHERE srit.purchase_item_id=pi.id),0)+COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=pi.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=pi.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)>0 ORDER BY pi.product_name,pi.id DESC");$st->bind_param('iii',$uid,$businessId,$branchId);$st->execute();$r=$st->get_result();while($x=$r->fetch_assoc())$products[]=$x;$st->close();
$activeBusinessName='';foreach($businesses as $businessRow){if((int)$businessRow['id']===$businessId){$activeBusinessName=(string)$businessRow['business_name'];break;}}$activeBranchName='No branch';foreach($branches as $branchRow){if((int)$branchRow['id']===$branchId){$activeBranchName=(string)$branchRow['branch_name'];break;}}
$sales=[];$st=$db->prepare('SELECT s.*,b.business_name,br.branch_name FROM bk_sales s JOIN bk_businesses b ON b.id=s.business_id JOIN bk_branches br ON br.id=s.branch_id WHERE s.user_id=? ORDER BY s.id DESC LIMIT 200');if(!$st)throw new RuntimeException('Sales list query could not be prepared: '.$db->error);$st->bind_param('i',$uid);if(!$st->execute())throw new RuntimeException('Sales list query failed: '.$st->error);$r=$st->get_result();while($x=$r->fetch_assoc())$sales[]=$x;$st->close();
} catch(Throwable $posInitError) { error_log('BillKendra Sales POS initialization failed: '.$posInitError->getMessage().' in '.$posInitError->getFile().':'.$posInitError->getLine());$error='Sales POS could not load because of a server/database issue. The technical details have been recorded in the hosting error log.';$products=[];$sales=[];$customers=[];$activeStaff=[];$activeStaffMap=[]; }
if(!function_exists('bk_pos_settings_defaults'))require_once __DIR__.'/includes/pos-settings.php';
if(!isset($posSettings)||!is_array($posSettings))$posSettings=bk_pos_settings_defaults();
$requireCustomerName=(int)($posSettings['require_customer_name']??0)===1;
$requireCustomerPhone=(int)($posSettings['require_customer_phone']??0)===1;
$requireBilledByStaff=false;
$requireSoldByStaff=(int)($posSettings['require_sold_by_staff']??0)===1;
$allowItemDiscount=(int)($posSettings['enable_item_discount']??0)===1&&(int)($posSettings['show_item_discount']??0)===1;
$allowBillDiscount=(int)($posSettings['enable_bill_discount']??0)===1&&(int)($posSettings['show_bill_discount']??0)===1;
$allowedPaymentModes=[];
if(!empty($posSettings['payment_cash']))$allowedPaymentModes[]='Cash';
if(!empty($posSettings['payment_upi']))$allowedPaymentModes[]='UPI';
if(!empty($posSettings['payment_card']))$allowedPaymentModes[]='Card';
if(!$allowedPaymentModes)$allowedPaymentModes=['Cash'];
$defaultPaymentMode=in_array($posSettings['default_payment_mode']??'Cash',$allowedPaymentModes,true)?$posSettings['default_payment_mode']:$allowedPaymentModes[0];
$showCustomerName=!empty($posSettings['show_customer_name'])||$requireCustomerName;
$showCustomerPhone=!empty($posSettings['show_customer_phone'])||$requireCustomerPhone;
$showBilledByStaff=false;
$showSoldByStaff=!empty($posSettings['show_sold_by_staff'])||$requireSoldByStaff;
$showItemDiscount=$allowItemDiscount;
$showBillDiscount=$allowBillDiscount;
?>
<!doctype html><html lang="en"><head><?php try { require_once __DIR__.'/includes/theme-runtime.php'; } catch (Throwable $themeRuntimeError) { error_log('BillKendra Sales POS theme runtime failed: '.$themeRuntimeError->getMessage().' in '.$themeRuntimeError->getFile().':'.$themeRuntimeError->getLine()); } ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sales Invoice | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial,sans-serif}.top{height:54px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 20px;gap:18px}.logo{font-size:19px;font-weight:bold;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.top span{color:#d5e1d9}.nav{min-height:43px;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;padding:0 20px;gap:3px;position:relative}.nav>a,.navparent{display:flex;align-items:center;min-height:43px;padding:0 15px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.navgroup{position:relative;display:flex;align-items:stretch}.navgroup:hover .submenu,.navgroup:focus-within .submenu{display:block}.navparent.active,.submenu a.active{color:#176b4b;background:#f2f7f2}.submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;background:#fff;border:1px solid #e3e9e4;box-shadow:0 8px 20px #14251b20;padding:5px}.submenu a{display:block;padding:10px 12px;color:#536158;text-decoration:none;font-size:12px;font-weight:600;white-space:nowrap}.submenu a:hover{background:#eef5ef;color:#176b4b}.page{padding:22px;max-width:100%}.head{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}.head h1{margin:0;font-size:22px}.btn{border:0;border-radius:4px;padding:9px 14px;background:#176b4b;color:#fff;font-weight:bold;cursor:pointer;text-decoration:none}.btn.light{background:#fff;color:#34443a;border:1px solid #dce4dd}#clearCart{color:#fff!important;background:#176b4b!important;border-color:#176b4b!important}.panel{background:#fff;border:1px solid #e3e9e4;border-radius:7px;padding:16px;margin-bottom:14px}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.field label{display:block;font-size:11px;font-weight:bold;color:#66736a;margin-bottom:5px}.field input,.field select,.field textarea{width:100%;height:34px;border:1px solid #cfd9d0;border-radius:4px;padding:6px 8px;font:12px Arial}.field textarea{height:60px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:900px}th{background:#eef4ef;color:#536158;text-align:left;font-size:11px}th,td{border:1px solid #e3e9e4;padding:7px}td input,td select{width:100%;min-width:70px;border:1px solid #d6dfd7;border-radius:3px;padding:6px}.totals{margin-left:auto;width:300px;max-width:100%;line-height:2}.totals div{display:flex;justify-content:space-between}.msg{padding:10px;background:#eef7ed;border:1px solid #cfe4ce;margin-bottom:12px}.err{background:#fff0ee;border-color:#efc7c1}.hidden{display:none}
.pos-shell{background:#e9efeb;border:1px solid #d8e1da;border-radius:8px;padding:10px;margin-bottom:14px}
.pos-topline{display:flex;justify-content:space-between;align-items:center;background:#fff;border:1px solid #dce5dd;padding:8px 12px;border-radius:6px;margin-bottom:10px;gap:15px}
.pos-topline>div:first-child{display:flex;flex-direction:column;gap:4px}.pos-topline strong{font-size:10px;color:#718076;letter-spacing:.6px}.pos-topline span{font-size:14px;font-weight:bold;color:#176b4b}
.pos-topline .field{width:180px}.pos-topline .field input{height:30px}
.pos-grid{display:grid;grid-template-columns:190px minmax(300px,1fr) minmax(340px,39%);gap:10px;min-height:570px}
.pos-categories,.pos-products,.pos-bill{background:#fff;border:1px solid #dce5dd;border-radius:6px;padding:11px;min-width:0}
.pos-title{font-weight:bold;font-size:13px;padding:3px 0 10px;border-bottom:1px solid #e7ece8;margin-bottom:10px;color:#263a2f}
.category{width:100%;display:flex;justify-content:space-between;text-align:left;padding:10px;border:0;border-radius:4px;background:#f3f6f3;margin:4px 0;cursor:pointer;color:#46564b;font-weight:600}.category.active{background:#176b4b;color:white}
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:8px;margin-top:10px;max-height:440px;overflow:auto;align-content:start}
.product-card{border:1px solid #dce5dd;background:#fff;border-radius:5px;padding:10px;text-align:left;cursor:pointer;min-height:92px}.product-card:hover{border-color:#176b4b;background:#f5faf6}.product-card strong{display:block;font-size:12px;line-height:1.35;margin-bottom:7px}.product-card span{display:block;color:#6d7a70;font-size:10px;margin-top:3px}.product-card b{display:block;color:#176b4b;font-size:13px;margin-top:7px}
.bill-items{margin-top:12px;max-height:310px;overflow:auto;border:1px solid #e3e9e4}.bill-table{min-width:0;width:100%;font-size:11px}.bill-table th,.bill-table td{padding:5px 4px}.bill-table td:first-child{min-width:95px}.bill-table td input{min-width:42px;width:55px;padding:5px;font-size:11px}.bill-table .rate-input{width:70px}
#emptyBill{text-align:center;color:#87948a;padding:25px 8px;font-size:11px}.bill-summary{margin-top:12px;line-height:2}.bill-summary>div{display:flex;justify-content:space-between}.bill-summary .grand{border-top:1px solid #dce5dd;margin-top:5px;padding-top:7px;font-size:17px;color:#176b4b}.save-bill{width:100%;margin-top:12px;padding:13px;font-size:14px}
/* Compact single-screen billing workspace */
html,body{height:100%;overflow:hidden}
.page{padding:8px 12px;height:calc(100vh - 97px);overflow:hidden;display:flex;flex-direction:column;gap:6px}
.page>.panel:first-child{flex:0 0 auto;margin:0!important;padding:7px 10px!important}
.page>.panel:first-child .grid{gap:8px}
.head{flex:0 0 auto;margin:0 0 2px}
.head h1{font-size:18px}.head>div>div{font-size:11px!important;margin-top:2px!important}
.pos-shell{flex:1 1 auto;min-height:0;margin:0;padding:7px;display:flex;flex-direction:column}
.pos-shell>form{height:100%;min-height:0;display:flex;flex-direction:column}
.pos-topline{flex:0 0 auto;padding:5px 9px;margin-bottom:6px}
.pos-topline .field{width:155px}
.pos-grid{flex:1 1 auto;min-height:0;height:100%;grid-template-columns:165px minmax(280px,1fr) minmax(330px,37%);gap:7px}
.pos-categories,.pos-products,.pos-bill{padding:8px;min-height:0;overflow:hidden}
.pos-title{padding:1px 0 6px;margin-bottom:6px;font-size:12px}
.pos-products>.field{margin-top:4px!important}.pos-products .field input,.pos-bill .field input{height:29px;padding:4px 7px}
.pos-products .field label,.pos-bill .field label{margin-bottom:3px;font-size:10px}
.product-grid{max-height:none;height:calc(100% - 105px);overflow:auto;grid-template-columns:repeat(auto-fill,minmax(125px,1fr));gap:6px;margin-top:6px}
.product-card{min-height:70px;padding:7px}.product-card strong{font-size:11px;margin-bottom:3px}.product-card span{font-size:9px;margin-top:2px}.product-card b{font-size:12px;margin-top:3px}
.category{padding:7px 8px;margin:2px 0;font-size:11px}
.pos-bill{display:flex;flex-direction:column}
.bill-items{flex:1 1 auto;min-height:90px;max-height:none;overflow:auto;margin-top:7px}
.bill-table th,.bill-table td{padding:3px;font-size:10px}.bill-table td input{padding:3px;font-size:10px}
#emptyBill{padding:14px 5px}
.bill-summary{flex:0 0 auto;margin-top:5px;line-height:1.65;font-size:11px}
.bill-summary .grand{font-size:15px;padding-top:4px}
.pos-bill .field[style*="margin-top:8px"]{margin-top:5px!important}
.save-bill{flex:0 0 auto;margin-top:6px;padding:9px;font-size:12px}
.page>section.panel:last-child{display:none}
@media(max-width:1050px){.pos-grid{grid-template-columns:155px minmax(250px,1fr)}.pos-bill{grid-column:1/-1}.bill-items{max-height:240px}}
@media(max-width:650px){.pos-grid{grid-template-columns:1fr}.pos-categories{display:flex;flex-wrap:wrap;gap:5px}.pos-categories .pos-title{width:100%}.category{width:auto;margin:0}.pos-bill{grid-column:auto}.pos-topline{align-items:flex-start;flex-direction:column}.pos-topline .field{width:100%}.product-grid{max-height:300px}}
@media(max-width:760px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.page{padding:12px}.top{padding:0 12px}}

/* Final viewport fit: keep all three POS panes inside the available desktop height */
html,body{width:100%;height:100%;min-height:0;overflow:hidden!important}
body{display:flex;flex-direction:column}
.top{flex:0 0 54px;height:54px}
.nav{flex:0 0 43px;height:43px;min-height:43px}
.page{flex:1 1 auto;width:100%;height:auto!important;min-height:0!important;max-height:none;overflow:hidden!important;padding:6px 9px!important;display:flex;flex-direction:column;gap:5px}
.page>.panel:first-child{flex:0 0 auto;padding:5px 9px!important;margin:0!important}
.page>.panel:first-child .grid{grid-template-columns:minmax(150px,1fr) minmax(150px,1fr) auto!important;gap:7px}
.page>.panel:first-child .field label{font-size:9px;margin-bottom:2px}
.page>.panel:first-child .field select{height:27px;padding:3px 6px}
.head{flex:0 0 auto;margin:0!important;min-height:34px}
.head h1{font-size:16px!important}
.head>div>div{font-size:10px!important;margin-top:1px!important}
.pos-shell{flex:1 1 0!important;height:0;min-height:0!important;overflow:hidden;padding:5px!important;margin:0!important;display:flex}
.pos-shell>form{flex:1 1 auto;height:100%;min-height:0;overflow:hidden}
.pos-topline{height:38px;min-height:38px;flex:0 0 38px;margin:0 0 5px;padding:3px 8px}
.pos-topline .field{width:135px}
.pos-topline .field label{font-size:9px;margin:0 0 1px}
.pos-topline .field input{height:23px;padding:2px 5px}
.pos-grid{height:auto!important;min-height:0!important;max-height:none;flex:1 1 0;grid-template-columns:minmax(125px,15%) minmax(0,1fr) minmax(300px,36%)!important;gap:5px}
.pos-categories,.pos-products,.pos-bill{height:100%;min-height:0;max-height:100%;overflow:hidden;padding:6px}
.pos-title{font-size:11px;padding:0 0 5px;margin:0 0 5px}
.category{padding:6px;margin:2px 0;font-size:10px}
.pos-products .field{margin:3px 0 0!important}
.pos-products .field label,.pos-bill .field label{font-size:9px;margin:0 0 2px}
.pos-products .field input,.pos-bill .field input{height:25px;font-size:11px;padding:3px 6px}
.product-grid{height:calc(100% - 86px)!important;max-height:none!important;min-height:0;overflow-y:auto;grid-template-columns:repeat(auto-fill,minmax(112px,1fr));gap:5px;margin-top:5px}
.product-card{min-height:62px;padding:6px}
.product-card strong{font-size:10px;margin-bottom:2px}
.product-card span{font-size:8px;margin-top:1px}
.product-card b{font-size:11px;margin-top:2px}
.pos-bill{display:flex;flex-direction:column}
.pos-bill>.field{flex:0 0 auto}
.bill-items{flex:1 1 0;min-height:55px;max-height:none;overflow:auto;margin-top:5px}
.bill-table{min-width:0;width:100%;table-layout:fixed}
.bill-table th,.bill-table td{padding:2px;font-size:9px;overflow-wrap:anywhere}
.bill-table th:nth-child(1){width:34%}.bill-table th:nth-child(2){width:14%}.bill-table th:nth-child(3){width:25%}.bill-table th:nth-child(4){width:20%}.bill-table th:nth-child(5){width:7%}
.bill-table td input{width:100%;min-width:0;height:23px;padding:2px;font-size:9px}
.bill-table td .rate-input{width:100%}
#emptyBill{padding:9px 4px;font-size:10px}
.bill-summary{flex:0 0 auto;margin-top:4px;line-height:1.45;font-size:10px}
.bill-summary .grand{font-size:14px;padding-top:3px;margin-top:3px}
.pos-bill .field[style*="margin-top:8px"]{margin-top:4px!important}
.save-bill{flex:0 0 auto;margin-top:5px;padding:8px;font-size:11px}
.page>section.panel:last-child{display:none!important}
@media(max-width:900px) and (min-width:651px){
 .pos-grid{grid-template-columns:115px minmax(0,1fr) minmax(270px,38%)!important}
 .product-grid{grid-template-columns:repeat(auto-fill,minmax(95px,1fr))}
 .product-card{min-height:56px}
}
@media(max-width:650px){
 html,body{height:auto;min-height:100%;overflow:auto!important}
 body{display:block}
 .top{height:54px}.nav{height:auto;min-height:43px;overflow-x:auto}
 .page{height:auto!important;overflow:visible!important;display:block}
 .pos-shell{height:auto;min-height:0;display:block;overflow:visible}
 .pos-shell>form{height:auto;overflow:visible}
 .pos-grid{height:auto!important;display:grid;grid-template-columns:1fr!important}
 .pos-categories,.pos-products,.pos-bill{height:auto;max-height:none;overflow:visible}
 .product-grid{height:240px!important}
 .bill-items{max-height:240px}
 .page>section.panel:last-child{display:none!important}
}

/* Dedicated mobile POS layout */
@media(max-width:650px){
 html,body{height:auto!important;min-height:100%!important;overflow-x:hidden!important;overflow-y:auto!important}
 body{display:block!important;min-height:100dvh}
 .top{height:auto!important;min-height:54px;display:flex;flex-wrap:wrap;padding:10px 12px!important;gap:8px}
 .top span{font-size:12px}
 .bk-mobile-toggle{width:100%;min-height:44px;text-align:left;padding:10px 14px;background:#fff;color:#244333;border:0;border-bottom:1px solid #dfe7e0;font-weight:700}
 .nav{display:none!important;position:relative!important;height:auto!important;min-height:0!important;max-height:65vh;overflow:auto!important;flex-direction:column!important;align-items:stretch!important;padding:7px 10px!important;background:#fff!important}
 .nav.bk-open{display:flex!important}
 .nav>a,.nav .navparent{display:flex!important;width:100%;min-height:44px;padding:11px 12px!important;align-items:center}
 .navgroup{display:flex!important;flex-direction:column!important;align-items:stretch!important}
 .navgroup .submenu{display:none;position:static;box-shadow:none;border:0;border-left:2px solid #dbe8dc;margin:0 0 5px 12px;padding:3px 8px;min-width:0}
 .navgroup:focus-within .submenu,.navgroup:has(.navparent:focus) .submenu{display:block}
 .page{display:block!important;width:100%!important;height:auto!important;max-height:none!important;min-height:0!important;overflow:visible!important;padding:12px 10px 26px!important}
 .page>.panel:first-child{padding:12px!important;margin:0 0 12px!important}
 .page>.panel:first-child form.grid{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:10px!important}
 .page>.panel:first-child .field select{height:43px!important;font-size:14px}
 .page>.panel:first-child form>div:last-child{padding:0!important;font-size:11px!important}
 .head{display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:space-between!important;gap:8px!important;margin:0 0 12px!important;min-height:0!important}
 .head h1{font-size:19px!important}
 .head>div>div{font-size:11px!important;line-height:1.4}
 .head>.btn{white-space:nowrap;padding:10px 11px;font-size:11px;min-height:42px}
 .msg{margin:0 0 10px}
 .pos-shell{display:block!important;height:auto!important;min-height:0!important;overflow:visible!important;padding:8px!important;margin:0 0 14px!important}
 .pos-shell>form{display:flex!important;flex-direction:column!important;height:auto!important;min-height:0!important;overflow:visible!important;gap:9px}
 .pos-topline{height:auto!important;min-height:0!important;flex:0 0 auto!important;display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:9px!important;padding:10px!important;margin:0!important}
 .pos-topline>div:first-child{gap:4px}
 .pos-topline span{font-size:13px;line-height:1.35}
 .pos-topline .field{width:100%!important}
 .pos-topline .field input{height:42px!important;font-size:14px}
 .pos-grid{display:flex!important;flex-direction:column!important;height:auto!important;min-height:0!important;max-height:none!important;gap:10px!important}
 .pos-categories,.pos-products,.pos-bill{display:block!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;overflow:visible!important;padding:11px!important;border-radius:8px}
 .pos-categories{display:flex!important;flex-wrap:nowrap!important;overflow-x:auto!important;overflow-y:hidden!important;gap:6px!important;scrollbar-width:thin}
 .pos-categories .pos-title{flex:0 0 100%!important;width:100%!important}
 .category{flex:0 0 auto!important;width:auto!important;min-height:40px!important;margin:0!important;padding:9px 12px!important;font-size:12px!important;white-space:nowrap}
 .pos-products .field{margin:8px 0 0!important}
 .pos-products .field label,.pos-bill .field label{font-size:11px!important;margin:0 0 5px!important}
 .pos-products .field input,.pos-bill .field input{height:43px!important;min-height:43px!important;font-size:14px!important;padding:9px 10px!important}
 .product-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important;height:auto!important;max-height:360px!important;min-height:0!important;overflow-y:auto!important;margin-top:10px!important}
 .product-card{min-width:0!important;min-height:100px!important;padding:10px!important;border-radius:7px;text-align:left}
 .product-card strong{font-size:12px!important;line-height:1.35;margin-bottom:5px!important;overflow-wrap:anywhere}
 .product-card span{font-size:10px!important;line-height:1.35;overflow-wrap:anywhere}
 .product-card b{font-size:14px!important;margin-top:6px!important}
 .pos-bill{display:flex!important;flex-direction:column!important;gap:8px!important}
 .pos-bill>.field{width:100%;margin:0!important}
 .pos-bill .pos-title{display:flex!important;align-items:center;justify-content:space-between;min-height:38px}
 .pos-bill .pos-title .btn{min-height:36px;padding:7px 11px!important}
 .bill-items{flex:0 0 auto!important;width:100%!important;min-height:0!important;max-height:340px!important;overflow:auto!important;margin:3px 0!important;border:0!important}
 .bill-table{display:block!important;width:100%!important;min-width:0!important;table-layout:auto!important;border-collapse:separate!important;border-spacing:0 8px!important}
 .bill-table thead{display:none!important}
 .bill-table tbody{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:8px!important}
 .bill-table tbody tr{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(65px,.55fr)!important;gap:7px 9px!important;padding:10px!important;border:1px solid #e0e8e1!important;border-radius:7px!important;background:#fbfdfb!important}
 .bill-table tbody td{display:flex!important;flex-direction:column!important;justify-content:center;min-width:0!important;padding:0!important;border:0!important;font-size:11px!important;overflow-wrap:anywhere}
 .bill-table tbody td:before{content:attr(data-label);font-size:9px!important;font-weight:700;color:#78867c;margin-bottom:4px}
 .bill-table tbody td:first-child{grid-column:1/-1!important;font-size:12px!important}
 .bill-table tbody td:nth-child(5){font-weight:800;color:#176b4b}
 .bill-table tbody td:last-child{align-items:flex-end;justify-content:center}
 .bill-table td input,.bill-table td .rate-input{width:100%!important;min-width:0!important;height:40px!important;min-height:40px!important;padding:7px!important;font-size:14px!important;border-radius:5px}
 .bill-table td .remove{min-width:40px;min-height:40px;font-size:17px!important}
 #emptyBill{padding:18px 8px!important;border:1px dashed #dce5dd;border-radius:7px}
 .bill-summary{width:100%;margin:4px 0!important;padding:10px!important;background:#f7faf7;border-radius:7px;line-height:1.8!important;font-size:12px!important}
 .bill-summary>div{align-items:center;gap:8px}
 .bill-summary .grand{font-size:18px!important;padding-top:9px!important;margin-top:6px!important}
 .bill-summary #billDiscount{height:40px!important;min-height:40px!important;width:125px!important;font-size:14px!important}
 .pos-bill .field[style*="margin-top:8px"]{margin:0!important}
 .save-bill{position:sticky;bottom:8px;z-index:5;min-height:48px!important;margin:5px 0 0!important;padding:13px!important;font-size:14px!important;box-shadow:0 4px 14px #163b2926}
 .page>section.panel:last-child{display:none!important}
}
@media(max-width:380px){
 .head{align-items:flex-start!important;flex-direction:column!important}
 .head>.btn{width:100%;text-align:center}
 .product-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .product-card{padding:8px!important;min-height:94px!important}
 .bill-table tbody tr{grid-template-columns:minmax(0,1fr) minmax(58px,.55fr)!important}
}

/* Mobile POS collision fix: force a single, normal document flow */
@media screen and (max-width:650px){
 html,body{height:auto!important;min-height:100%!important;overflow-x:hidden!important;overflow-y:auto!important}
 body{display:block!important}
 .top,.nav,.page,.page>*{position:relative!important;float:none!important;transform:none!important}
 .page{display:block!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;overflow:visible!important;padding:12px 10px 28px!important}
 .page>.panel:first-child,.page>.head,.page>.msg,.page>#invoiceForm{display:block!important;position:relative!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;overflow:visible!important;margin:0 0 12px!important;clear:both!important}
 .page>.panel:first-child{padding:12px!important}
 .page>.panel:first-child form.grid{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:10px!important;width:100%!important}
 .page>.panel:first-child form.grid>*{width:100%!important;min-width:0!important}
 .head{display:flex!important;flex-wrap:wrap!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;padding:0!important}
 .head>div{flex:1 1 170px!important;min-width:0!important}.head>.btn{flex:0 0 auto!important;max-width:100%;white-space:normal!important}
 #invoiceForm{padding:8px!important;background:#e9efeb!important}
 #invoiceForm>form{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:12px!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;overflow:visible!important}
 #invoiceForm>form>*{position:relative!important;inset:auto!important;float:none!important;transform:none!important;flex:0 0 auto!important;width:100%!important;min-width:0!important;max-width:100%!important}
 .pos-topline{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:10px!important;padding:12px!important;margin:0!important;height:auto!important;min-height:0!important}
 .pos-topline>div:first-child{display:flex!important;flex-direction:column!important;gap:5px!important;min-width:0!important;overflow-wrap:anywhere}
 .pos-topline .field{width:100%!important;margin:0!important}
 .pos-topline .field input{width:100%!important;height:44px!important}
 .pos-grid{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:12px!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;margin:0!important}
 .pos-grid>.pos-categories,.pos-grid>.pos-products,.pos-grid>.pos-bill{display:block!important;position:relative!important;inset:auto!important;float:none!important;flex:none!important;grid-column:auto!important;width:100%!important;min-width:0!important;max-width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;overflow:visible!important;margin:0!important;padding:12px!important;box-sizing:border-box!important}
 .pos-categories .pos-title{display:block!important;width:100%!important;margin:0 0 9px!important}
 #categoryList{display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;gap:6px!important;width:100%!important;min-width:0!important}
 .pos-categories>.category,.pos-categories #categoryList .category{display:inline-flex!important;flex:0 1 auto!important;width:auto!important;max-width:100%!important;min-height:40px!important;margin:0!important;white-space:normal!important}
 .pos-products .pos-title,.pos-bill .pos-title{display:flex!important;position:relative!important;align-items:center!important;justify-content:space-between!important;flex-wrap:wrap!important;width:100%!important;min-height:0!important;margin:0 0 10px!important}
 .pos-products .field,.pos-bill .field{display:block!important;position:relative!important;width:100%!important;min-width:0!important;margin:10px 0 0!important}
 .pos-products .field label,.pos-bill .field label{display:block!important;position:static!important;margin:0 0 6px!important}
 .pos-products .field input,.pos-bill .field input{display:block!important;width:100%!important;max-width:100%!important;height:44px!important;min-height:44px!important;box-sizing:border-box!important}
 .product-grid{display:grid!important;position:relative!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;align-items:stretch!important;gap:8px!important;width:100%!important;height:auto!important;min-height:0!important;max-height:420px!important;overflow-y:auto!important;overflow-x:hidden!important;margin:10px 0 0!important}
 .product-card{display:flex!important;position:relative!important;flex-direction:column!important;align-items:flex-start!important;justify-content:flex-start!important;width:100%!important;min-width:0!important;max-width:100%!important;min-height:100px!important;height:auto!important;white-space:normal!important;overflow-wrap:anywhere!important}
 .pos-bill{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:9px!important}
 .pos-bill>.pos-title,.pos-bill>.field,.pos-bill>.bill-items,.pos-bill>.bill-summary,.pos-bill>.save-bill{flex:0 0 auto!important;position:relative!important;inset:auto!important;width:100%!important;min-width:0!important;max-width:100%!important;margin:0!important}
 .bill-items{display:block!important;height:auto!important;min-height:0!important;max-height:360px!important;overflow:auto!important;border:0!important}
 .bill-table{display:table!important;position:relative!important;width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important;border-collapse:collapse!important;border-spacing:0!important}
 .bill-table thead{display:none!important}
 .bill-table tbody{display:block!important;width:100%!important}
 .bill-table tbody tr{display:grid!important;position:relative!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;gap:10px!important;width:100%!important;margin:0 0 9px!important;padding:11px!important;box-sizing:border-box!important;border:1px solid #dfe8e0!important;border-radius:7px!important;background:#fff!important}
 .bill-table tbody td{display:flex!important;position:relative!important;flex-direction:column!important;align-items:stretch!important;justify-content:center!important;width:auto!important;min-width:0!important;padding:0!important;border:0!important;overflow-wrap:anywhere!important}
 .bill-table tbody td:before{display:block!important;position:static!important;content:attr(data-label);font-size:10px!important;font-weight:700!important;color:#77847a!important;margin:0 0 5px!important}
 .bill-table tbody td:first-child{grid-column:1/-1!important}
 .bill-table tbody td:last-child{align-items:flex-end!important}
 .bill-table tbody td input{display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;height:42px!important;min-height:42px!important;box-sizing:border-box!important}
 .bill-table tbody td .remove{width:42px!important;min-width:42px!important;height:42px!important}
 .bill-summary{display:block!important;position:relative!important;width:100%!important;min-width:0!important;padding:12px!important;margin:0!important;box-sizing:border-box!important;line-height:1.9!important}
 .bill-summary>div{display:flex!important;position:relative!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;width:100%!important;min-width:0!important}
 .bill-summary .grand{font-size:18px!important}
 .bill-summary #billDiscount{width:125px!important;max-width:48%!important}
 .pos-bill>.field input{width:100%!important}
 .save-bill{display:block!important;position:relative!important;bottom:auto!important;left:auto!important;right:auto!important;z-index:1!important;width:100%!important;min-height:50px!important;margin:0!important}
 .page>section.panel:last-child{display:none!important}
}
@media screen and (max-width:380px){
 .head{align-items:stretch!important;flex-direction:column!important}
 .head>.btn{width:100%!important}
 .product-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .bill-table tbody tr{grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important}
}

/* Sales POS: white remove/action icon */
#invoiceForm .bill-table td button.remove,
#invoiceForm .bill-table td button.remove:hover,
#invoiceForm .bill-table td button.remove:focus {
  color:#fff!important;
  -webkit-text-fill-color:#fff!important;
  background:#176b4b!important;
  border-color:#176b4b!important;
}
#invoiceForm .bill-table td button.remove svg,
#invoiceForm .bill-table td button.remove i {
  color:#fff!important;
  fill:#fff!important;
  stroke:#fff!important;
}

/* Mobile POS: make the billing workspace use the available screen height */
@media screen and (max-width:650px){
  html,body{min-height:100dvh!important;height:auto!important;overflow-x:hidden!important;overflow-y:auto!important}
  .page{min-height:calc(100dvh - 105px)!important}
  #invoiceForm{min-height:calc(100dvh - 185px)!important}
  #invoiceForm>form{min-height:calc(100dvh - 205px)!important}
  #invoiceForm .pos-shell{
    display:block!important;width:100%!important;min-height:calc(100dvh - 205px)!important;
    height:auto!important;box-sizing:border-box!important;overflow:visible!important;
  }
  #invoiceForm .pos-grid{min-height:calc(100dvh - 270px)!important}
  #invoiceForm .pos-bill{min-height:55dvh!important}
  #invoiceForm .bill-items{min-height:100px!important}
}



/* Keep Clear Bill and Save Sales Invoice side by side at every screen size */
#invoiceForm .pos-bill>.pos-footer-row{
 display:flex!important;
 flex-direction:row!important;
 align-items:stretch!important;
 flex-wrap:nowrap!important;
 gap:8px!important;
}
#invoiceForm .pos-bill>.pos-footer-row #clearCart,
#invoiceForm .pos-bill>.pos-footer-row .save-bill{
 display:inline-flex!important;
 flex:1 1 50%!important;
 width:50%!important;
 min-width:0!important;
 height:auto!important;
 min-height:44px!important;
 margin:0!important;
 align-items:center!important;
 justify-content:center!important;
 white-space:normal!important;
}
#invoiceForm .pos-bill>.pos-footer-row .pos-notes{display:none!important}


/* Sales POS: use a consistent sky-blue color for every interface icon */
.page i,
.page .bi,
.page button i,
.page a i,
.page svg {
  color:#38bdf8!important;
}
.page svg {
  fill:#38bdf8!important;
  stroke:#38bdf8!important;
}

</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
.payment-mode-field{margin:7px 0 5px}.payment-mode-field>label{display:block;font-size:10px;font-weight:700;color:#66736a;margin-bottom:5px}.payment-methods{display:flex;gap:6px;flex-wrap:wrap}.payment-option{position:relative;display:block;cursor:pointer}.payment-option input{position:absolute;opacity:0;pointer-events:none}.payment-option span{display:flex;align-items:center;justify-content:center;gap:6px;min-height:34px;min-width:78px;padding:7px 12px;border:1px solid #d4dfd6;border-radius:5px;background:#fff;color:#48564c;font-size:11px;font-weight:700}.payment-option input:checked+span{background:#eaf4ed;border-color:#176b4b;color:#176b4b;box-shadow:inset 0 0 0 1px #176b4b}.payment-option input:focus-visible+span{outline:2px solid #2f9b72;outline-offset:2px}.customer-entry{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px;margin-top:6px}.customer-autocomplete{position:relative;min-width:0}.customer-results{display:none;position:absolute;left:0;right:0;top:100%;z-index:10000;max-height:190px;overflow:auto;background:#fff;border:1px solid #cfd9d0;border-radius:4px;box-shadow:0 6px 18px #0002}.customer-option{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid #edf1ed;background:#fff;padding:8px;cursor:pointer}.customer-option:hover,.customer-option:focus{background:#eef7f0}.customer-option strong,.customer-option small{display:block}.customer-option small{color:#68766d;margin-top:2px}@media(max-width:650px){.customer-entry{grid-template-columns:1fr}}
</style>
<style>
#bkClearBillModal{display:none;position:fixed;inset:0;z-index:200000;background:rgba(12,27,20,.58);backdrop-filter:blur(3px);align-items:center;justify-content:center;padding:18px}
#bkClearBillModal.show{display:flex}
#bkClearBillModal .bk-alert-card{width:min(410px,100%);background:#fff;border-radius:16px;padding:28px 24px 22px;text-align:center;box-shadow:0 22px 70px rgba(0,0,0,.25);animation:bkAlertIn .18s ease-out}
#bkClearBillModal .bk-alert-icon{width:66px;height:66px;border-radius:50%;margin:0 auto 15px;display:grid;place-items:center;background:#fff5e8;color:#df8a22;font-size:30px}
#bkClearBillModal h3{margin:0 0 8px;color:#20352a;font-size:20px}
#bkClearBillModal p{margin:0 auto 22px;color:#6c786f;font-size:13px;line-height:1.55;max-width:300px}
#bkClearBillModal .bk-alert-actions{display:flex;gap:10px;justify-content:center}
#bkClearBillModal button{min-width:118px;border:0;border-radius:7px;padding:11px 16px;font-weight:700;font-size:13px;cursor:pointer}
#bkKeepBill{background:#edf2ee;color:#405148}
#bkConfirmClearBill{background:#176b4b;color:#fff}
#bkConfirmClearBill:hover{background:#10583c}
@keyframes bkAlertIn{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}
@media(max-width:420px){#bkClearBillModal .bk-alert-card{padding:24px 18px 20px}#bkClearBillModal .bk-alert-actions button{flex:1;min-width:0}}
</style>
<style>
/* Single-panel POS layout after removing category and product selection panels. */
.pos-grid{display:grid!important;grid-template-columns:minmax(0,1fr)!important;min-height:0!important;height:100%!important}
.pos-bill{grid-column:1/-1!important;width:100%;min-width:0}
.compact-scan{max-width:420px;margin:6px 0 10px!important}
.compact-scan input{width:100%;height:32px;padding:5px 9px;border:1px solid #cfd9d0;border-radius:4px}
@media(max-width:650px){.pos-grid{grid-template-columns:1fr!important}.compact-scan{max-width:none}}
</style>

<style>
.compact-scan{position:relative;z-index:30;overflow:visible!important}
.product-search-results{display:none;position:absolute;top:100%;left:0;right:0;max-height:280px;overflow:auto;background:#fff;border:1px solid #cfd9d0;border-radius:5px;box-shadow:0 8px 22px rgba(0,0,0,.14);z-index:9999}
.product-search-result{display:flex;width:100%;flex-direction:column;gap:3px;text-align:left;padding:9px 11px;background:#fff;border:0;border-bottom:1px solid #edf1ed;cursor:pointer;color:#243129}
.product-search-result:hover,.product-search-result:focus{background:#eef7f0;outline:0}
.product-search-result span{font-size:11px;color:#68766d;overflow-wrap:anywhere}
.product-search-result b{font-size:11px;color:#176b4b}
.product-search-empty{padding:12px;color:#7b887f}

/* Mobile bill rows: keep all six fields inside each product card without overlap. */
@media screen and (max-width:650px){
 .bill-items{width:100%!important;max-width:100%!important;overflow-x:hidden!important;overflow-y:visible!important}
 .bill-table{display:table!important;width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
 .bill-table tbody tr{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px 10px!important;width:100%!important;min-width:0!important;max-width:100%!important;padding:12px!important;margin:0 0 10px!important}
 .bill-table tbody td{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:center!important;width:100%!important;min-width:0!important;max-width:100%!important;overflow-wrap:anywhere!important}
 .bill-table tbody td:first-child{grid-column:1/-1!important}
 .bill-table tbody td:nth-child(2),.bill-table tbody td:nth-child(3),.bill-table tbody td:nth-child(4),.bill-table tbody td:nth-child(5),.bill-table tbody td:nth-child(6){grid-column:auto!important;text-align:left!important}
 .bill-table tbody td input[name$="[qty]"],.bill-table tbody td input[name$="[discount_percent]"],.bill-table tbody td input.rate-input{width:100%!important;max-width:100%!important;min-width:0!important}
 .bill-table tbody td:last-child{align-items:flex-start!important}
}

</style>

<style>
.bill-table{table-layout:fixed!important;width:100%!important}.bill-table th:nth-child(2),.bill-table td:nth-child(2){width:62px!important}.bill-table th:nth-child(3),.bill-table td:nth-child(3){width:84px!important}.bill-table th:nth-child(4),.bill-table td:nth-child(4){width:66px!important}.bill-table th:nth-child(5),.bill-table td:nth-child(5){width:88px!important;text-align:right!important;white-space:nowrap!important}.bill-table th:nth-child(6),.bill-table td:nth-child(6){width:38px!important;text-align:center!important}.bill-table td input[name$="[qty]"]{width:48px!important;min-width:0!important}.bill-table td input[name$="[discount_percent]"]{width:52px!important;min-width:0!important}.bill-table td input.rate-input{width:76px!important;min-width:0!important}.bill-table .line-total{font-size:11px!important;font-weight:700!important}@media(max-width:650px){.bill-table{table-layout:auto!important}.bill-table tbody tr{grid-template-columns:minmax(0,1fr) 58px 76px 58px 80px 38px!important}.bill-table tbody td:nth-child(5){text-align:right!important}.bill-table tbody td:nth-child(6){align-items:center!important}.bill-table tbody td input[name$="[qty]"],.bill-table tbody td input[name$="[discount_percent]"],.bill-table tbody td input.rate-input{width:100%!important}}


/* Desktop Sale POS: classic billing-table layout with a compact right action rail */
@media screen and (min-width:651px){
 html,body{height:100%!important;min-height:0!important;overflow:hidden!important}
 body{display:flex!important;flex-direction:column!important}
 .page{height:calc(100vh - 97px)!important;min-height:0!important;max-height:none!important;overflow:hidden!important;display:flex!important;flex-direction:column!important;gap:6px!important;padding:7px 10px!important}
 .page>.panel:first-child{flex:0 0 auto!important;margin:0!important;padding:6px 10px!important}
 .head{flex:0 0 auto!important;min-height:32px!important;margin:0!important}
 .head h1{font-size:17px!important}
 .pos-shell{flex:1 1 auto!important;min-height:0!important;height:auto!important;overflow:hidden!important;display:flex!important;padding:6px!important;margin:0!important;border:1px solid #a9c7df!important;border-radius:4px!important;background:#dcecf8!important}
 .pos-shell>form{display:flex!important;flex:1 1 auto!important;flex-direction:column!important;min-height:0!important;height:100%!important;overflow:hidden!important}
 .pos-topline{flex:0 0 auto!important;min-height:38px!important;height:38px!important;padding:4px 9px!important;margin:0 0 5px!important;border-radius:3px!important;background:#f8fcff!important;border-color:#a9c4dc!important}
 .pos-topline>div:first-child{gap:2px!important}
 .pos-topline strong{font-size:9px!important}
 .pos-topline span{font-size:12px!important}
 .pos-topline .field{width:145px!important}
 .pos-grid{display:grid!important;grid-template-columns:minmax(0,1fr) 82px!important;gap:6px!important;flex:1 1 0!important;width:100%!important;height:auto!important;min-height:0!important;max-height:none!important}
 .pos-bill{display:flex!important;flex-direction:column!important;min-width:0!important;width:100%!important;height:100%!important;min-height:0!important;max-height:none!important;overflow:hidden!important;padding:7px!important;border:1px solid #a9c4dc!important;border-radius:3px!important;background:#fff!important}
 .pos-title{min-height:25px!important;padding:0 0 5px!important;margin:0 0 6px!important;font-size:12px!important;color:#1c4265!important}
 .pos-entry-row{display:grid!important;grid-template-columns:minmax(210px,1.2fr) minmax(230px,1.35fr) minmax(170px,.85fr)!important;align-items:end!important;gap:8px!important;flex:0 0 auto!important;margin-bottom:6px!important}
 .compact-scan{position:relative!important;z-index:30!important;max-width:none!important;margin:0!important}
 .compact-scan input{height:31px!important;min-height:31px!important;padding:5px 8px!important}
 .customer-entry{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:6px!important;margin:0!important}
 .customer-entry .field input{height:31px!important;min-height:31px!important}
 .payment-mode-field{margin:0!important;min-width:0!important}
 .payment-mode-field>label{font-size:9px!important;margin-bottom:3px!important}
 .payment-methods{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:4px!important}
 .payment-option span{min-width:0!important;min-height:31px!important;padding:4px 5px!important;font-size:10px!important;white-space:nowrap!important}
 .bill-items{flex:1 1 0!important;min-height:100px!important;max-height:none!important;margin:0!important;overflow:auto!important;border:1px solid #b7c9d8!important;border-radius:2px!important}
 .bill-table{width:100%!important;min-width:680px!important;table-layout:fixed!important;border-collapse:collapse!important}
 .bill-table th{position:sticky;top:0;z-index:2;background:#dcecf8!important;color:#244969!important;font-size:10px!important;font-weight:700!important}
 .bill-table th,.bill-table td{padding:5px 6px!important;border:1px solid #d4e0e9!important;font-size:10px!important}
 .bill-table tbody tr:nth-child(even){background:#f7fbfe!important}
 .bill-table tbody tr:hover{background:#edf6fc!important}
 .bill-table td:first-child{min-width:0!important}
 .bill-table td input{height:27px!important;min-height:27px!important;padding:3px 5px!important;font-size:10px!important}
 .bill-table td .rate-input{width:100%!important}
 .bill-summary{display:grid!important;grid-template-columns:repeat(4,minmax(90px,1fr)) minmax(175px,1.2fr)!important;gap:6px!important;align-items:stretch!important;margin:6px 0 0!important;padding:0!important;line-height:1.3!important;font-size:10px!important}
 .bill-summary>div{display:flex!important;justify-content:space-between!important;align-items:center!important;gap:5px!important;padding:5px 7px!important;border:1px solid #d5e0e8!important;border-radius:3px!important;background:#f8fbfd!important;min-width:0!important}
 .bill-summary .grand{margin:0!important;padding:5px 8px!important;background:#e4f1fb!important;border:1px solid #8fb4d1!important;color:#174a70!important;font-size:14px!important;white-space:nowrap!important}
 .bill-summary #billDiscount{width:75px!important;height:25px!important}
 .pos-bill>.field[style*="margin-top:8px"]{max-width:48%!important;margin:5px 0 0!important}
 .pos-bill>.field[style*="margin-top:8px"] input{height:28px!important;min-height:28px!important}
 .pos-bill>.save-bill{display:none!important}
 .page>section.panel:last-child{display:none!important}
}
@media screen and (max-width:1050px) and (min-width:651px){
 .pos-entry-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important}
 .pos-entry-row .payment-mode-field{grid-column:1/-1!important}
 .payment-methods{display:flex!important}
 .payment-option span{min-width:75px!important}
 .bill-summary{grid-template-columns:repeat(2,minmax(0,1fr))!important}
}
@media screen and (max-width:650px){.pos-entry-row{display:block!important}}

/* Sales POS clean full-width billing workspace */
@media screen and (min-width:651px){
 .page{padding:10px 14px!important;gap:8px!important}
 .page>.panel:first-child{background:#fff!important;border:1px solid #dce6df!important;border-radius:8px!important;padding:8px 12px!important;box-shadow:0 2px 8px rgba(25,55,39,.04)!important}
 .page>.panel:first-child form.grid{align-items:end!important}
 .page>.panel:first-child .field label{font-size:10px!important;color:#66766c!important}
 .page>.panel:first-child .field select{height:34px!important;border:1px solid #d4dfd7!important;border-radius:6px!important;background:#fbfdfb!important}
 .head{padding:2px 2px 4px!important}
 .head h1{font-size:20px!important;letter-spacing:-.3px!important;color:#203a2c!important}
 .pos-shell{background:#edf4ef!important;border:1px solid #d9e6dc!important;border-radius:10px!important;padding:9px!important;box-shadow:0 3px 12px rgba(23,57,38,.06)!important}
 .pos-topline{height:auto!important;min-height:48px!important;padding:7px 12px!important;border:1px solid #dce8df!important;border-radius:7px!important;background:linear-gradient(90deg,#f8fcf9,#fff)!important}
 .pos-topline strong{font-size:9px!important;letter-spacing:.8px!important;color:#728278!important}
 .pos-topline span{font-size:13px!important;color:#176b4b!important}
 .pos-topline .field{width:165px!important}
 .pos-topline .field input{height:31px!important;border-radius:6px!important}
 .pos-grid{display:grid!important;grid-template-columns:minmax(0,1fr)!important;grid-template-rows:minmax(0,1fr)!important;gap:0!important;min-width:0!important;min-height:0!important;width:100%!important;height:100%!important}
 .pos-bill{grid-column:1!important;grid-row:1!important;width:100%!important;min-width:0!important;max-width:none!important;height:100%!important;padding:12px!important;border:1px solid #dce7df!important;border-radius:8px!important;background:#fff!important;box-shadow:0 1px 4px rgba(23,57,38,.035)!important}
 .pos-title{min-height:30px!important;padding:0 0 8px!important;margin:0 0 9px!important;border-bottom:1px solid #e9efea!important;color:#253d30!important;font-size:13px!important}
 .pos-title .btn{min-height:29px!important;padding:5px 10px!important;border-radius:6px!important;font-size:10px!important}
 .pos-entry-row{grid-template-columns:minmax(240px,1.3fr) minmax(300px,1.5fr) minmax(220px,.9fr)!important;gap:12px!important;margin-bottom:10px!important;align-items:end!important}
 .compact-scan input,.customer-entry .field input{height:37px!important;min-height:37px!important;padding:7px 10px!important;border:1px solid #d8e2da!important;border-radius:6px!important;background:#fcfefc!important;font-size:12px!important}
 .compact-scan input:focus,.customer-entry .field input:focus{border-color:#5a9b74!important;box-shadow:0 0 0 3px rgba(47,155,114,.12)!important;outline:0!important}
 .pos-entry-row .field label,.payment-mode-field>label{font-size:10px!important;font-weight:700!important;color:#607166!important;margin-bottom:5px!important}
 .customer-entry{gap:8px!important}
 .payment-mode-field{padding:0!important}
 .payment-methods{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:5px!important}
 .payment-option span{height:37px!important;min-height:37px!important;min-width:0!important;padding:6px 7px!important;border:1px solid #d8e2da!important;border-radius:6px!important;background:#fff!important;color:#53645a!important;font-size:11px!important}
 .payment-option input:checked+span{background:#eaf5ed!important;border-color:#198754!important;color:#176b4b!important;box-shadow:inset 0 0 0 1px #198754!important}
 .bill-items{flex:1 1 0!important;min-height:100px!important;margin:0!important;border:1px solid #dce7df!important;border-radius:7px!important;overflow:auto!important}
 .bill-table{min-width:720px!important;border-collapse:separate!important;border-spacing:0!important}
 .bill-table th{padding:9px 10px!important;background:#eff6f1!important;color:#405c49!important;border:0!important;border-bottom:1px solid #dce8df!important;font-size:10px!important;text-transform:uppercase!important;letter-spacing:.35px!important}
 .bill-table td{padding:7px 9px!important;border:0!important;border-bottom:1px solid #edf2ee!important;font-size:11px!important;color:#34483b!important}
 .bill-table tbody tr:nth-child(even){background:#fbfdfb!important}
 .bill-table tbody tr:hover{background:#f2f8f3!important}
 .bill-table td input{height:31px!important;min-height:31px!important;padding:5px 7px!important;border:1px solid #dce6de!important;border-radius:5px!important;background:#fff!important;font-size:11px!important}
 #emptyBill{padding:27px 10px!important;color:#8b9a8f!important;font-size:11px!important}
 .bill-summary{grid-template-columns:repeat(4,minmax(110px,1fr)) minmax(200px,1.25fr)!important;gap:8px!important;margin:9px 0 0!important;font-size:11px!important}
 .bill-summary>div{padding:8px 10px!important;border:1px solid #e1eae3!important;border-radius:7px!important;background:#f9fcfa!important}
 .bill-summary>div span{color:#637268!important}
 .bill-summary .grand{padding:8px 12px!important;background:#edf7ef!important;border:1px solid #c9e1ce!important;color:#176b4b!important;font-size:16px!important}
 .bill-summary #billDiscount{height:29px!important;border:1px solid #d6e2d8!important;border-radius:5px!important}
 .pos-footer-row{display:flex!important;align-items:end!important;gap:12px!important;margin-top:9px!important}
 .pos-notes{flex:1 1 auto!important;max-width:none!important;margin:0!important}
 .pos-notes input{height:34px!important;min-height:34px!important;border:1px solid #d8e2da!important;border-radius:6px!important;padding:7px 10px!important}
 .pos-notes label{font-size:10px!important;color:#65766b!important}
 .pos-bill>.save-bill{display:inline-flex!important;flex:0 0 210px!important;width:210px!important;height:40px!important;min-height:40px!important;align-items:center!important;justify-content:center!important;gap:7px!important;margin:0!important;border:0!important;border-radius:7px!important;background:linear-gradient(135deg,#198754,#176b4b)!important;color:#fff!important;font-size:12px!important;font-weight:700!important;box-shadow:0 3px 8px rgba(25,135,84,.18)!important}
 .pos-bill>.save-bill:hover{filter:brightness(.96)!important}
 .page>section.panel:last-child{display:none!important}
}
@media screen and (min-width:651px) and (max-width:1050px){
 .pos-entry-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important}
 .pos-entry-row .payment-mode-field{grid-column:1/-1!important}
 .payment-methods{display:flex!important}
 .payment-option span{min-width:80px!important}
 .bill-summary{grid-template-columns:repeat(2,minmax(0,1fr))!important}
}
@media screen and (max-width:650px){
 /* Final override: later desktop table rules must not force a 720px table on phones. */
 #invoiceForm .pos-bill .bill-items{display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;overflow-x:hidden!important;overflow-y:visible!important}
 #invoiceForm .pos-bill .bill-items .bill-table{display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
 #invoiceForm .pos-bill .bill-items .bill-table thead{display:none!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody{display:block!important;width:100%!important;min-width:0!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody tr{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px 10px!important;width:100%!important;min-width:0!important;max-width:100%!important;margin:0 0 10px!important;padding:12px!important;border:1px solid #dfe8e0!important;border-radius:7px!important;background:#fff!important;box-sizing:border-box!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody td{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:center!important;grid-column:auto!important;width:100%!important;min-width:0!important;max-width:100%!important;padding:0!important;border:0!important;white-space:normal!important;overflow-wrap:anywhere!important;box-sizing:border-box!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody td:first-child{grid-column:1/-1!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody td:before{display:block!important;position:static!important;margin:0 0 5px!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody td input{display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody td:last-child{align-items:flex-start!important}
 #invoiceForm .pos-bill .bill-items .bill-table tbody td .remove{width:42px!important;min-width:42px!important;max-width:42px!important}
}
@media screen and (max-width:650px){
 .pos-entry-row{display:block!important}
 .pos-footer-row{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:8px!important}
 .pos-notes{max-width:none!important;width:100%!important;margin:0!important}
 .pos-bill>.save-bill{display:flex!important;width:100%!important;min-height:46px!important;align-items:center!important;justify-content:center!important;border-radius:7px!important}
}


/* POS finishing pass: consistent controls, tighter spacing and clear hierarchy */
.pos-bill>.pos-title{
  display:flex!important;align-items:center!important;justify-content:space-between!important;
  flex-wrap:wrap!important;gap:8px!important;min-height:36px!important;
}
.pos-bill>.pos-title>span{
  display:inline-flex!important;align-items:center!important;gap:7px!important;
  flex:1 1 auto!important;min-width:130px!important;
}
.pos-bill>.pos-title>.btn,
.pos-bill>.pos-title>#clearCart{
  display:inline-flex!important;align-items:center!important;justify-content:center!important;
  gap:6px!important;min-height:32px!important;padding:6px 11px!important;
  border:1px solid #176b4b!important;border-radius:6px!important;
  background:#176b4b!important;color:#fff!important;text-decoration:none!important;
  font:700 10px/1 Arial,sans-serif!important;white-space:nowrap!important;
  box-shadow:0 2px 5px rgba(23,107,75,.14)!important;
  transition:background .15s ease,box-shadow .15s ease,transform .15s ease!important;
}
.pos-bill>.pos-title>.btn:hover,
.pos-bill>.pos-title>#clearCart:hover{
  background:#10583c!important;border-color:#10583c!important;
  color:#fff!important;box-shadow:0 3px 8px rgba(23,107,75,.2)!important;
}
.pos-bill>.pos-title>.btn:focus-visible,
.pos-bill>.pos-title>#clearCart:focus-visible{
  outline:3px solid rgba(47,155,114,.25)!important;outline-offset:2px!important;
}
.pos-bill>.pos-title>.btn i{font-size:11px!important;line-height:1!important}
.pos-entry-row{align-items:end!important}
.pos-entry-row .field input,
.pos-entry-row .field select{transition:border-color .15s ease,box-shadow .15s ease}
.pos-entry-row .field input:focus,
.pos-entry-row .field select:focus{
  outline:0!important;border-color:#4c9a6e!important;
  box-shadow:0 0 0 3px rgba(47,155,114,.12)!important;
}
@media screen and (max-width:650px){
  .pos-bill>.pos-title{gap:7px!important;padding-bottom:8px!important}
  .pos-bill>.pos-title>span{flex:1 0 100%!important;min-width:0!important}
  .pos-bill>.pos-title>.btn,
  .pos-bill>.pos-title>#clearCart{flex:1 1 calc(50% - 4px)!important;min-height:39px!important;padding:8px 10px!important;font-size:11px!important}
}


/* Sold By is its own column immediately before the row Action column */
@media screen and (min-width:651px){
  #invoiceForm .bill-table th.sold-by-column,
  #invoiceForm .bill-table td[data-label="Sold By"]{
    width:150px!important;min-width:120px!important;text-align:left!important;
  }
  #invoiceForm .bill-table th.action-column,
  #invoiceForm .bill-table td[data-label="Action"]{
    width:44px!important;min-width:44px!important;text-align:center!important;
  }
  #invoiceForm .bill-table td[data-label="Sold By"] select{
    display:block;width:100%!important;min-width:0!important;max-width:180px!important;
    height:30px!important;padding:4px 6px!important;border:1px solid #d8e2da!important;
    border-radius:5px!important;background:#fff!important;color:#34483b!important;font-size:10px!important;
  }
}
@media screen and (max-width:650px){
  #invoiceForm .bill-table tbody td[data-label="Sold By"]{
    grid-column:1/-1!important;width:100%!important;align-items:stretch!important;
  }
  #invoiceForm .bill-table tbody td[data-label="Sold By"] select{
    display:block;width:100%!important;max-width:none!important;min-width:0!important;
    height:40px!important;min-height:40px!important;padding:7px 9px!important;
    border:1px solid #d8e2da!important;border-radius:6px!important;background:#fff!important;
    color:#34483b!important;font-size:13px!important;
  }
  #invoiceForm .bill-table tbody td[data-label="Action"]{
    grid-column:1/-1!important;align-items:flex-end!important;
  }
}

/* Classic C# / Windows desktop billing workspace */
:root{--pos-blue:#2f75b5;--pos-blue-dark:#1f5f99;--pos-line:#aebfd0;--pos-surface:#f1f5f9;--pos-ink:#24384d}
html,body{background:#e7edf4!important;color:var(--pos-ink)!important;font-family:Tahoma,Arial,sans-serif!important}
.top{background:linear-gradient(#397fb9,#245f91)!important;border-bottom:1px solid #174c78!important;height:46px!important;flex-basis:46px!important;padding:0 14px!important}
.logo{font-size:17px!important}.logo b{color:#d8edff!important}.top span{color:#edf6ff!important;font-size:12px!important}
.nav{background:#edf2f7!important;border-bottom:1px solid #9eafc1!important;min-height:36px!important;height:36px!important;flex-basis:36px!important;padding:0 10px!important;gap:1px!important}
.nav>a,.navparent{min-height:35px!important;padding:0 12px!important;color:#304c67!important;font-size:11px!important}
.navparent.active,.submenu a.active{background:#d9eafa!important;color:#174f7e!important}
.submenu{border:1px solid #9fb4c9!important;box-shadow:0 5px 12px #1e3d5b25!important}
.page{background:#e7edf4!important;padding:8px 10px!important;gap:6px!important}
.head{background:linear-gradient(#f8fbfe,#e5edf5)!important;border:1px solid #aebfd0!important;border-radius:2px!important;padding:6px 10px!important;min-height:38px!important}
.head h1{font-family:Tahoma,Arial,sans-serif!important;font-size:16px!important;font-weight:700!important;color:#244d70!important}
.head>div>div{color:#536d84!important;font-size:10px!important}
.pos-shell{background:#dce6f0!important;border:1px solid #91a9bf!important;border-radius:2px!important;padding:6px!important;box-shadow:inset 0 1px #fff!important}
.pos-topline{background:#f6f9fc!important;border:1px solid #aebfd0!important;border-radius:2px!important;padding:5px 8px!important}
.pos-topline strong{color:#607b94!important;font-size:9px!important}
.pos-topline span{color:#205f94!important;font-size:12px!important}
.pos-bill{background:#f8fafc!important;border:1px solid #9fb2c5!important;border-radius:2px!important;padding:8px!important;box-shadow:inset 0 1px #fff!important}
.pos-title{font-family:Tahoma,Arial,sans-serif!important;color:#244d70!important;border-bottom:1px solid #b8c8d7!important;font-size:12px!important}
.pos-bill>.pos-title{background:linear-gradient(#edf4fa,#dce8f3)!important;margin:-8px -8px 7px!important;padding:7px 8px!important;border-bottom:1px solid #9fb4c8!important}
.pos-bill>.pos-title>.btn,.pos-bill>.pos-title>#clearCart{border:1px solid #8ea9c2!important;border-radius:2px!important;background:linear-gradient(#fff,#dce8f4)!important;color:#244d70!important;box-shadow:inset 0 1px #fff!important;font-size:10px!important;min-height:27px!important}
.pos-bill>.pos-title>.btn:hover,.pos-bill>.pos-title>#clearCart:hover{background:linear-gradient(#eaf4fd,#c8dff2)!important;color:#174f7e!important}
.pos-entry-row{gap:8px!important}
.pos-entry-row .field label,.payment-mode-field>label{color:#365b7b!important;font-size:10px!important}
.pos-entry-row .field input,.pos-entry-row .field select,.payment-option span,.pos-notes input,.bill-summary #billDiscount{border:1px solid #9fb3c7!important;border-radius:2px!important;background:#fff!important;color:#24384d!important}
.pos-entry-row .field input:focus,.pos-entry-row .field select:focus{border-color:#397fb9!important;box-shadow:0 0 0 2px #397fb926!important}
.payment-option span{border-radius:2px!important}
.payment-option input:checked+span{background:#dcecf9!important;border-color:#397fb9!important;color:#174f7e!important;box-shadow:inset 0 0 0 1px #397fb9!important}
.bill-items{border:1px solid #9fb2c5!important;border-radius:2px!important;background:#fff!important}
.bill-table{border-collapse:collapse!important}
.bill-table th{background:linear-gradient(#e7f0f8,#cfdeeb)!important;color:#294d6b!important;border:1px solid #aebfd0!important;font-family:Tahoma,Arial,sans-serif!important;font-size:10px!important;text-transform:none!important;letter-spacing:0!important}
.bill-table td{border:1px solid #d0dbe5!important;color:#263e55!important;background:#fff!important}
.bill-table tbody tr:nth-child(even){background:#f2f6fa!important}
.bill-table tbody tr:nth-child(even) td{background:#f2f6fa!important}
.bill-table tbody tr:hover td{background:#e8f3fc!important}
.bill-table td input,.bill-table td select{border:1px solid #aebfd0!important;border-radius:2px!important;background:#fff!important;color:#24384d!important}
.bill-table td .remove{border:1px solid #b7c4d0!important;border-radius:2px!important;background:linear-gradient(#fff,#e6edf3)!important;color:#365b7b!important}
.bill-summary>div{border:1px solid #c0ceda!important;border-radius:2px!important;background:#f2f6fa!important;color:#29445d!important}
.bill-summary>div span{color:#536d84!important}
.bill-summary .grand{background:linear-gradient(#e4f1fb,#cfe3f4)!important;border:1px solid #8eacc5!important;border-radius:2px!important;color:#174f7e!important;font-size:16px!important}
.pos-bill>.save-bill{background:linear-gradient(#4a91c9,#286b9f)!important;border:1px solid #1e5c8e!important;border-radius:2px!important;color:#fff!important;box-shadow:inset 0 1px #ffffff55!important;font-family:Tahoma,Arial,sans-serif!important;font-size:12px!important}
.pos-bill>.save-bill:hover{background:linear-gradient(#3d83bb,#205f94)!important}
.msg{border-radius:2px!important}
.product-search-results,.customer-results{border:1px solid #8ea9c2!important;border-radius:2px!important;box-shadow:0 5px 12px #25415c22!important}
.product-search-result:hover,.customer-option:hover{background:#e6f2fc!important}
@media screen and (min-width:1100px){
 #invoiceForm .pos-bill{display:grid!important;grid-template-columns:minmax(0,1fr) 248px!important;grid-template-rows:auto auto minmax(110px,1fr) auto!important;column-gap:9px!important;row-gap:7px!important;align-content:stretch!important}
 #invoiceForm .pos-bill>.pos-title{grid-column:1/-1!important;grid-row:1!important}
 #invoiceForm .pos-bill>.pos-entry-row{grid-column:1/-1!important;grid-row:2!important}
 #invoiceForm .pos-bill>.bill-items{grid-column:1!important;grid-row:3/5!important;min-height:0!important;margin:0!important}
 #invoiceForm .pos-bill>.bill-summary{grid-column:2!important;grid-row:3!important;display:flex!important;flex-direction:column!important;align-self:start!important;gap:6px!important;margin:0!important}
 #invoiceForm .pos-bill>.pos-footer-row{grid-column:2!important;grid-row:4!important;display:flex!important;flex-direction:column!important;align-self:end!important;align-items:stretch!important;gap:7px!important;margin:0!important}
 #invoiceForm .pos-bill>.pos-footer-row .pos-notes{width:100%!important;max-width:none!important}
 #invoiceForm .pos-bill>.pos-footer-row .save-bill{width:100%!important;flex:0 0 40px!important;height:40px!important}
}
@media screen and (max-width:1099px){
 #invoiceForm .pos-bill{display:flex!important;flex-direction:column!important}
 #invoiceForm .pos-bill>.bill-items{order:3!important}
 #invoiceForm .pos-bill>.bill-summary{order:4!important}
 #invoiceForm .pos-bill>.pos-footer-row{order:5!important}
}
@media screen and (max-width:650px){
 .top{height:46px!important;flex-basis:46px!important}
 .nav{height:auto!important;min-height:36px!important;flex-basis:auto!important}
 .page{overflow:auto!important;height:auto!important;min-height:0!important;padding:7px!important}
 .pos-shell{overflow:visible!important}
 #invoiceForm .pos-bill{display:flex!important;overflow:visible!important}
 #invoiceForm .pos-bill>.bill-items{order:3!important}
 #invoiceForm .pos-bill>.bill-summary{order:4!important}
 #invoiceForm .pos-bill>.pos-footer-row{order:5!important}
 .bill-summary>div{min-height:34px!important;padding:6px 8px!important}
}


/* Extra-compact legacy desktop POS (classic Windows billing software) */
html,body{font-family:Tahoma,Arial,sans-serif!important;font-size:11px!important}
.top{height:34px!important;min-height:34px!important;flex:0 0 34px!important;padding:0 9px!important;background:linear-gradient(180deg,#4c82ad 0%,#28577e 100%)!important}
.logo{font-size:14px!important}.top span{font-size:10px!important}
.nav{height:27px!important;min-height:27px!important;flex:0 0 27px!important;padding:0 6px!important;background:#d7e0e8!important;border-bottom:1px solid #899eaf!important}
.nav>a,.navparent{height:26px!important;min-height:26px!important;padding:0 9px!important;font-size:10px!important}
.page{padding:4px 6px!important;gap:3px!important;background:#dfe6ed!important}
.head{min-height:27px!important;padding:3px 7px!important;margin:0!important;border:1px solid #9bafc1!important;border-radius:0!important;background:linear-gradient(#f8fafc,#dce5ed)!important}
.head h1{font-size:13px!important;line-height:17px!important}
.head>div>div{font-size:9px!important;margin-top:0!important}
.pos-shell{padding:4px!important;border-radius:0!important;border:1px solid #8299ad!important;background:#cbd7e2!important;box-shadow:inset 1px 1px #f8fbfd!important}
.pos-topline{padding:3px 6px!important;margin:0 0 4px!important;border-radius:0!important;gap:6px!important}
.pos-topline strong{font-size:8px!important}.pos-topline span{font-size:10px!important}
.pos-topline .field{width:135px!important}.pos-topline .field input{height:22px!important}
#invoiceForm .pos-bill{padding:5px!important;border-radius:0!important;border:1px solid #91a5b7!important;background:#eef2f6!important;box-shadow:inset 1px 1px #fff!important;column-gap:5px!important;row-gap:4px!important}
#invoiceForm .pos-bill>.pos-title{margin:-5px -5px 4px!important;padding:4px 6px!important;min-height:25px!important;border-radius:0!important;border-bottom:1px solid #8da4b8!important;background:linear-gradient(#eaf1f7,#cbd9e5)!important;font-size:10px!important}
#invoiceForm .pos-bill>.pos-title>span{font-size:11px!important}
#invoiceForm .pos-bill>.pos-title>.btn,#invoiceForm .pos-bill>.pos-title>#clearCart{min-height:21px!important;height:21px!important;padding:2px 6px!important;font-size:9px!important;border-radius:0!important}
.pos-entry-row{gap:5px!important}
.pos-entry-row .field label,.payment-mode-field>label{font-size:9px!important;margin-bottom:2px!important;color:#3c566e!important}
.pos-entry-row .field input,.pos-entry-row .field select{height:23px!important;min-height:23px!important;padding:2px 5px!important;font-size:10px!important;border-radius:0!important}
.customer-entry{gap:5px!important}
.customer-entry small{font-size:8px!important}
.payment-mode-field{margin-top:3px!important}
.payment-methods{gap:3px!important}
.payment-option span{min-height:22px!important;padding:3px 7px!important;font-size:9px!important;border-radius:0!important}
.bill-items{margin-top:4px!important;border-radius:0!important}
.bill-table{font-size:9px!important}
.bill-table th{height:22px!important;padding:3px 4px!important;font-size:9px!important;border:1px solid #a5b7c7!important;background:#d5e0e9!important}
.bill-table td{padding:2px 3px!important;font-size:9px!important}
.bill-table td strong{font-size:9px!important}
.bill-table td input,.bill-table td select{height:21px!important;min-height:21px!important;padding:1px 3px!important;font-size:9px!important;border-radius:0!important}
.bill-table td .remove{height:20px!important;min-height:20px!important;padding:0 5px!important;font-size:11px!important}
#emptyBill{padding:8px 4px!important;font-size:9px!important}
#invoiceForm .pos-bill>.bill-summary{gap:3px!important;margin:0!important;line-height:1.2!important}
.bill-summary>div{min-height:23px!important;padding:3px 6px!important;border-radius:0!important;font-size:10px!important}
.bill-summary>div strong{font-size:10px!important}
.bill-summary .grand{min-height:30px!important;padding:5px 6px!important;font-size:13px!important}
.bill-summary .grand b{font-size:13px!important}
.bill-summary #billDiscount{height:19px!important;padding:1px 3px!important;font-size:9px!important}
#invoiceForm .pos-bill>.pos-footer-row{gap:4px!important;margin:0!important}
#invoiceForm .pos-bill>.pos-footer-row .pos-notes label{font-size:9px!important;margin-bottom:2px!important}
#invoiceForm .pos-bill>.pos-footer-row .pos-notes input{height:22px!important;padding:2px 5px!important;font-size:9px!important;border-radius:0!important}
#invoiceForm .pos-bill>.pos-footer-row .save-bill{height:30px!important;min-height:30px!important;flex:0 0 30px!important;margin:0!important;padding:4px 7px!important;font-size:10px!important;border-radius:0!important}
.product-search-result,.customer-option{padding:5px 7px!important;font-size:10px!important}
.msg{padding:5px 7px!important;margin:0!important;font-size:10px!important;border-radius:0!important}
@media screen and (min-width:1100px){
 .page{padding:3px 5px!important}
 #invoiceForm .pos-bill{grid-template-columns:minmax(0,1fr) 205px!important;grid-template-rows:auto auto minmax(90px,1fr) auto!important}
 #invoiceForm .pos-bill>.bill-items{grid-row:3/5!important}
}
@media screen and (max-width:1099px){
 .page{overflow:auto!important}
 #invoiceForm .pos-bill{display:flex!important;gap:5px!important}
 #invoiceForm .pos-bill>.bill-items{min-height:120px!important}
 #invoiceForm .pos-bill>.bill-summary{display:flex!important;flex-direction:column!important}
}
@media screen and (max-width:650px){
 .top{height:34px!important;flex-basis:34px!important}
 .nav{height:auto!important;min-height:27px!important;flex-basis:auto!important;flex-wrap:wrap!important}
 .page{padding:4px!important}
 #invoiceForm .pos-bill>.pos-title{display:flex!important;flex-wrap:wrap!important;gap:4px!important}
 #invoiceForm .pos-bill>.pos-title>span{flex:1 0 100%!important}
 #invoiceForm .pos-bill>.pos-title>.btn,#invoiceForm .pos-bill>.pos-title>#clearCart{flex:1 1 calc(33.33% - 4px)!important}
}


/* C# / Windows Forms inspired complete Sales POS workspace */
:root{--win-blue:#0b5a91;--win-blue-dark:#073b63;--win-border:#8da9bf;--win-face:#e7edf3;--win-light:#fff;--win-text:#172b3b}
html,body{font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;font-size:12px!important;color:var(--win-text)!important;background:#b9c9d8!important}
body{background:linear-gradient(135deg,#d9e3ec 0%,#b9c9d8 100%)!important}
.top{height:34px!important;min-height:34px!important;flex:0 0 34px!important;padding:0 10px!important;background:linear-gradient(180deg,#287db4 0%,#075184 55%,#06416d 100%)!important;border-bottom:1px solid #033354!important;box-shadow:inset 0 1px #77b5df!important;color:#fff!important}
.logo{font-size:14px!important;font-weight:700!important;letter-spacing:.1px!important;color:#fff!important}
.top span,.top a{color:#eaf6ff!important}
.nav{height:29px!important;min-height:29px!important;flex:0 0 29px!important;padding:0 7px!important;gap:2px!important;background:linear-gradient(#f7fafc,#dce6ef)!important;border-bottom:1px solid #91a9bc!important;box-shadow:0 1px 2px #fff inset!important}
.nav>a,.navparent{height:27px!important;min-height:27px!important;padding:0 10px!important;border:1px solid transparent!important;border-radius:2px!important;color:#193b56!important;font-size:11px!important}
.nav>a:hover,.navparent:hover{background:linear-gradient(#fff,#dcebf7)!important;border-color:#9abbd3!important;color:#073e68!important}
.page{gap:5px!important;padding:6px 8px!important;background:transparent!important}
.head{min-height:34px!important;padding:5px 9px!important;margin:0!important;border:1px solid #8ea9bf!important;border-radius:2px!important;background:linear-gradient(#fff,#e3edf5)!important;box-shadow:inset 0 1px #fff,0 1px 2px #8099ad!important}
.head h1{font-size:15px!important;line-height:20px!important;font-weight:600!important;color:#17496f!important}
.head>div>div{font-size:10px!important;color:#5b7183!important}
#invoiceForm .pos-shell{padding:6px!important;border:1px solid #7899b3!important;border-radius:3px!important;background:linear-gradient(#edf3f8,#d9e4ed)!important;box-shadow:inset 0 1px #fff,0 2px 5px #6c879d55!important}
#invoiceForm .pos-topline{padding:5px 7px!important;margin:0 0 6px!important;border:1px solid #9db4c7!important;border-radius:2px!important;background:linear-gradient(#fff,#e4edf4)!important;box-shadow:inset 0 1px #fff!important}
#invoiceForm .pos-topline strong{font-size:10px!important;color:#285675!important}
#invoiceForm .pos-topline span{font-size:11px!important;color:#183f5d!important}
#invoiceForm .pos-bill{padding:7px!important;gap:6px!important;border:1px solid #7899b3!important;border-radius:2px!important;background:#f5f8fb!important;box-shadow:inset 0 1px #fff!important}
#invoiceForm .pos-bill>.pos-title{min-height:29px!important;margin:-7px -7px 5px!important;padding:5px 8px!important;border:0!important;border-bottom:1px solid #8caac0!important;border-radius:2px 2px 0 0!important;background:linear-gradient(#dcebf6,#b9d1e3)!important;color:#17496f!important;font-size:12px!important;font-weight:700!important}
#invoiceForm .pos-bill>.pos-title>span{font-size:12px!important;color:#17496f!important}
#invoiceForm .pos-bill>.pos-title .btn,#invoiceForm .pos-bill>.pos-title #clearCart{height:24px!important;min-height:24px!important;padding:2px 9px!important;border:1px solid #8aa9c0!important;border-radius:2px!important;background:linear-gradient(#fff,#dce8f1)!important;color:#17496f!important;font-size:10px!important;box-shadow:inset 0 1px #fff!important}
#invoiceForm .pos-entry-row{gap:7px!important;padding:6px!important;border:1px solid #b0c2d1!important;border-radius:2px!important;background:#eaf1f6!important}
#invoiceForm .pos-entry-row .field label,#invoiceForm .payment-mode-field>label{margin:0 0 3px!important;color:#31546e!important;font-size:10px!important;font-weight:600!important}
#invoiceForm .pos-entry-row input,#invoiceForm .pos-entry-row select,#invoiceForm .pos-notes input,#invoiceForm .bill-summary input{height:27px!important;min-height:27px!important;padding:3px 7px!important;border:1px solid #8fa9bd!important;border-radius:2px!important;background:#fff!important;color:#172b3b!important;font:11px "Segoe UI",Tahoma,sans-serif!important;box-shadow:inset 0 1px 2px #00000012!important}
#invoiceForm input:focus,#invoiceForm select:focus{outline:1px solid #3187bd!important;border-color:#3187bd!important;box-shadow:0 0 0 2px #4c9bd322!important}
#invoiceForm .customer-entry{gap:6px!important}
#invoiceForm .payment-mode-field{margin:4px 0!important;padding:5px 6px!important;border:1px solid #b0c2d1!important;background:#edf3f7!important}
#invoiceForm .payment-methods{gap:5px!important}
#invoiceForm .payment-option span{min-height:25px!important;min-width:76px!important;padding:3px 9px!important;border:1px solid #9ab2c5!important;border-radius:2px!important;background:linear-gradient(#fff,#e3edf4)!important;color:#254c68!important;font-size:10px!important}
#invoiceForm .payment-option input:checked+span{border-color:#347da9!important;background:linear-gradient(#d9edf9,#b9d9ed)!important;color:#064c7b!important;box-shadow:inset 0 0 0 1px #6da6ca!important}
#invoiceForm .bill-items{margin:4px 0!important;border:1px solid #8fa9bd!important;border-radius:2px!important;background:#fff!important}
#invoiceForm .bill-table{border-collapse:collapse!important;background:#fff!important;font-size:10px!important}
#invoiceForm .bill-table thead{display:table-header-group!important}
#invoiceForm .bill-table th{height:25px!important;padding:4px 6px!important;border:1px solid #9bb1c3!important;background:linear-gradient(#f8fbfd,#d9e5ee)!important;color:#244b67!important;font-size:10px!important;font-weight:700!important;white-space:nowrap!important}
#invoiceForm .bill-table td{padding:3px 5px!important;border:1px solid #d0dce5!important;background:#fff!important;color:#213c50!important;font-size:10px!important}
#invoiceForm .bill-table tbody tr:nth-child(even) td{background:#f3f7fa!important}
#invoiceForm .bill-table tbody tr:hover td{background:#eaf5fc!important}
#invoiceForm .bill-table td:before{display:none!important;content:none!important}
#invoiceForm .bill-table td input,#invoiceForm .bill-table td select{height:24px!important;min-height:24px!important;padding:2px 5px!important;border:1px solid #a3b7c7!important;border-radius:2px!important;font-size:10px!important}
#invoiceForm .bill-table td .remove{height:22px!important;min-height:22px!important;padding:0 7px!important;border:1px solid #a3b7c7!important;border-radius:2px!important;background:linear-gradient(#fff,#dce8f1)!important;color:#17496f!important}
#invoiceForm .bill-summary{display:grid!important;grid-template-columns:1fr!important;gap:3px!important;padding:6px!important;border:1px solid #9bb2c5!important;border-radius:2px!important;background:#eaf1f6!important;line-height:1.25!important}
#invoiceForm .bill-summary>div{min-height:25px!important;padding:4px 7px!important;border:1px solid #c1cfda!important;border-radius:2px!important;background:linear-gradient(#fff,#f0f5f8)!important;color:#294b63!important;font-size:11px!important}
#invoiceForm .bill-summary>div strong{font-size:11px!important;color:#173e5c!important}
#invoiceForm .bill-summary .grand{min-height:34px!important;border-color:#6f9dbb!important;background:linear-gradient(#e3f2fb,#c4dfef)!important;color:#064c7b!important;font-size:14px!important}
#invoiceForm .bill-summary .grand b{font-size:14px!important;color:#064c7b!important}
#invoiceForm .bill-summary #billDiscount{height:23px!important;min-height:23px!important}
#invoiceForm .pos-footer-row{gap:7px!important;margin-top:5px!important;padding:6px!important;border:1px solid #b0c2d1!important;border-radius:2px!important;background:#eaf1f6!important}
#invoiceForm .pos-footer-row .pos-notes label{font-size:10px!important;color:#31546e!important}
#invoiceForm .pos-footer-row .save-bill{height:34px!important;min-height:34px!important;padding:5px 14px!important;border:1px solid #075184!important;border-radius:2px!important;background:linear-gradient(#3695ca,#08639b 55%,#064c7b)!important;color:#fff!important;font-size:11px!important;font-weight:700!important;box-shadow:inset 0 1px #8bc9ec,0 1px 2px #7893a8!important}
#invoiceForm .pos-footer-row .save-bill:hover{background:linear-gradient(#4aa6d8,#0874ae 55%,#075887)!important}
#invoiceForm .btn,#invoiceForm button{font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
.product-search-results,.customer-results{border:1px solid #86a7bf!important;border-radius:2px!important;box-shadow:0 5px 14px #27445b35!important}
.product-search-result,.customer-option{padding:7px 9px!important;border-bottom:1px solid #e0e9ef!important;font-size:11px!important}
.product-search-result:hover,.customer-option:hover{background:#e6f3fb!important}
.msg{border-radius:2px!important}
@media screen and (min-width:1100px){
 #invoiceForm .pos-bill{grid-template-columns:minmax(0,1fr) 225px!important;grid-template-rows:auto auto minmax(110px,1fr) auto!important;align-items:start!important}
 #invoiceForm .pos-bill>.bill-items{grid-row:3/5!important;align-self:stretch!important}
 #invoiceForm .pos-bill>.bill-summary{grid-column:2!important;grid-row:3!important;align-self:start!important}
 #invoiceForm .pos-bill>.pos-footer-row{grid-column:1/-1!important;grid-row:4!important}
}
@media screen and (max-width:1099px){
 #invoiceForm .pos-bill{display:flex!important;flex-direction:column!important}
 #invoiceForm .pos-bill>.bill-items{order:3!important;min-height:120px!important}
 #invoiceForm .pos-bill>.bill-summary{order:4!important;display:grid!important}
 #invoiceForm .pos-bill>.pos-footer-row{order:5!important}
}
@media screen and (max-width:650px){
 .top{height:36px!important;min-height:36px!important;flex-basis:36px!important}
 .nav{height:auto!important;min-height:29px!important;flex-basis:auto!important;flex-wrap:wrap!important}
 .page{padding:5px!important}
 #invoiceForm .pos-bill>.pos-title{display:flex!important;flex-wrap:wrap!important;gap:5px!important}
 #invoiceForm .pos-bill>.pos-title>span{flex:1 0 100%!important}
 #invoiceForm .bill-table thead{display:none!important}
 #invoiceForm .bill-table tbody{display:block!important}
 #invoiceForm .bill-table tbody tr{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important;margin:0!important;padding:9px!important;border-bottom:2px solid #b9cbd9!important}
 #invoiceForm .bill-table tbody td{display:flex!important;flex-direction:column!important;min-width:0!important;border:0!important;padding:2px!important}
 #invoiceForm .bill-table tbody td:before{display:block!important;content:attr(data-label)!important;margin-bottom:3px!important;color:#526f84!important;font-size:9px!important;font-weight:700!important}
 #invoiceForm .bill-table tbody td:first-child{grid-column:1/-1!important}
 #invoiceForm .bill-table tbody td:last-child{align-items:flex-start!important}
}

/* Final override: traditional old desktop billing software look */
html,body{font-family:Tahoma,Arial,sans-serif!important;font-size:11px!important;color:#222!important;background:#d6dce3!important}
.top{height:32px!important;min-height:32px!important;flex:0 0 32px!important;padding:0 9px!important;background:linear-gradient(#477da5,#244f73)!important;border-bottom:1px solid #183b58!important;box-shadow:none!important}
.logo{font-size:14px!important;color:#fff!important}.top span,.top a{font-size:10px!important;color:#edf5fb!important}
.nav{height:26px!important;min-height:26px!important;flex:0 0 26px!important;background:#e5e9ed!important;border-bottom:1px solid #9ba8b3!important;padding:0 5px!important;gap:1px!important}
.nav>a,.navparent{height:25px!important;min-height:25px!important;padding:0 9px!important;border:0!important;border-radius:0!important;color:#263d50!important;font:10px Tahoma,Arial,sans-serif!important}
.nav>a:hover,.navparent:hover,.navparent.active{background:#d0dfeb!important;color:#123d5e!important}
.page{background:#d6dce3!important;padding:4px 6px!important;gap:4px!important}
.head{min-height:27px!important;padding:3px 7px!important;border:1px solid #899eaf!important;border-radius:0!important;background:linear-gradient(#fff,#dce4eb)!important;box-shadow:inset 0 1px #fff!important}
.head h1{font: bold 13px/19px Tahoma,Arial,sans-serif!important;color:#244b68!important}
#invoiceForm .pos-shell{padding:4px!important;border:1px solid #8499aa!important;border-radius:0!important;background:#cbd5de!important;box-shadow:inset 1px 1px #fff!important}
#invoiceForm .pos-topline{padding:3px 6px!important;margin:0 0 4px!important;border:1px solid #a2b1be!important;border-radius:0!important;background:#eef2f5!important;box-shadow:none!important}
#invoiceForm .pos-topline strong{font-size:9px!important;color:#526b80!important}
#invoiceForm .pos-topline span{font-size:10px!important;color:#204e70!important}
#invoiceForm .pos-bill{padding:5px!important;gap:4px!important;border:1px solid #8c9eac!important;border-radius:0!important;background:#edf1f4!important;box-shadow:inset 1px 1px #fff!important}
#invoiceForm .pos-bill>.pos-title{min-height:25px!important;margin:-5px -5px 4px!important;padding:4px 6px!important;border:0!important;border-bottom:1px solid #8da2b3!important;border-radius:0!important;background:linear-gradient(#e8eef3,#cbd8e2)!important;color:#244b68!important;font:bold 11px Tahoma,Arial,sans-serif!important}
#invoiceForm .pos-bill>.pos-title>span{font-size:11px!important;color:#244b68!important}
#invoiceForm .pos-bill>.pos-title .btn,#invoiceForm .pos-bill>.pos-title #clearCart{height:22px!important;min-height:22px!important;padding:2px 7px!important;border:1px solid #91a5b5!important;border-radius:0!important;background:linear-gradient(#fff,#dce4eb)!important;color:#294d67!important;font:10px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #fff!important}
#invoiceForm .pos-entry-row{gap:5px!important;padding:5px!important;border:1px solid #b0bdc8!important;border-radius:0!important;background:#e2e8ed!important}
#invoiceForm .pos-entry-row .field label,#invoiceForm .payment-mode-field>label{margin:0 0 2px!important;color:#344f65!important;font:9px Tahoma,Arial,sans-serif!important}
#invoiceForm .pos-entry-row input,#invoiceForm .pos-entry-row select,#invoiceForm .pos-notes input,#invoiceForm .bill-summary input{height:23px!important;min-height:23px!important;padding:2px 5px!important;border:1px solid #9aaab7!important;border-radius:0!important;background:#fff!important;color:#222!important;font:10px Tahoma,Arial,sans-serif!important;box-shadow:inset 1px 1px 2px #00000012!important}
#invoiceForm .payment-mode-field{padding:3px 5px!important;border:1px solid #b0bdc8!important;border-radius:0!important;background:#e2e8ed!important}
#invoiceForm .payment-option span{min-height:21px!important;min-width:62px!important;padding:2px 6px!important;border:1px solid #9aaab7!important;border-radius:0!important;background:linear-gradient(#fff,#e1e7ec)!important;color:#29475f!important;font:9px Tahoma,Arial,sans-serif!important}
#invoiceForm .payment-option input:checked+span{background:linear-gradient(#d9e9f5,#b9d0e2)!important;border-color:#668ba7!important;color:#173f5c!important;box-shadow:inset 0 0 0 1px #9bb5c8!important}
#invoiceForm .bill-items{margin:3px 0!important;border:1px solid #8fa1af!important;border-radius:0!important;background:#fff!important}
#invoiceForm .bill-table{border-collapse:collapse!important;font:9px Tahoma,Arial,sans-serif!important}
#invoiceForm .bill-table th{height:22px!important;padding:3px 4px!important;border:1px solid #a5b4c0!important;background:linear-gradient(#f6f8fa,#d5dfe7)!important;color:#2d4b63!important;font: bold 9px Tahoma,Arial,sans-serif!important;text-transform:none!important;letter-spacing:0!important}
#invoiceForm .bill-table td{padding:2px 3px!important;border:1px solid #d0d8df!important;background:#fff!important;color:#263b4b!important;font-size:9px!important}
#invoiceForm .bill-table tbody tr:nth-child(even) td{background:#f1f4f6!important}
#invoiceForm .bill-table tbody tr:hover td{background:#e7f0f7!important}
#invoiceForm .bill-table td input,#invoiceForm .bill-table td select{height:20px!important;min-height:20px!important;padding:1px 3px!important;border:1px solid #aab7c1!important;border-radius:0!important;background:#fff!important;color:#222!important;font:9px Tahoma,Arial,sans-serif!important}
#invoiceForm .bill-table td .remove{height:19px!important;min-height:19px!important;padding:0 5px!important;border:1px solid #aab7c1!important;border-radius:0!important;background:linear-gradient(#fff,#e1e6ea)!important;color:#40596d!important}
#invoiceForm .bill-summary{gap:3px!important;margin:0!important}
#invoiceForm .bill-summary>div{min-height:24px!important;padding:3px 5px!important;border:1px solid #b5c1ca!important;border-radius:0!important;background:#e3e9ee!important;color:#29445a!important;font:10px Tahoma,Arial,sans-serif!important}
#invoiceForm .bill-summary>div span{color:#53697a!important}
#invoiceForm .bill-summary .grand{min-height:31px!important;padding:5px 6px!important;border:1px solid #829db2!important;border-radius:0!important;background:linear-gradient(#e8f1f7,#cbdce9)!important;color:#17466a!important;font-size:13px!important}
#invoiceForm .bill-summary .grand b{font-size:13px!important}
#invoiceForm .pos-footer-row{gap:4px!important;margin:0!important}
#invoiceForm .pos-footer-row .pos-notes label{font:9px Tahoma,Arial,sans-serif!important;color:#40586c!important}
#invoiceForm .pos-footer-row .pos-notes input{height:22px!important;min-height:22px!important;border-radius:0!important}
#invoiceForm .pos-footer-row .save-bill{height:31px!important;min-height:31px!important;flex:0 0 31px!important;padding:4px 7px!important;border:1px solid #1f5d89!important;border-radius:0!important;background:linear-gradient(#4d8dbb,#28618d)!important;color:#fff!important;font:bold 10px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #ffffff66!important}
#invoiceForm .pos-footer-row .save-bill:hover{background:linear-gradient(#3d7da9,#1e527c)!important}
@media(min-width:1100px){#invoiceForm .pos-bill{grid-template-columns:minmax(0,1fr) 205px!important;grid-template-rows:auto auto minmax(90px,1fr) auto!important;column-gap:5px!important;row-gap:4px!important}#invoiceForm .pos-bill>.bill-items{grid-row:3/5!important}#invoiceForm .pos-bill>.bill-summary{display:flex!important;flex-direction:column!important}#invoiceForm .pos-bill>.pos-footer-row{display:flex!important;flex-direction:column!important;align-items:stretch!important}#invoiceForm .pos-bill>.pos-footer-row .save-bill{width:100%!important}}
@media(max-width:1099px){#invoiceForm .pos-bill{display:flex!important;flex-direction:column!important}#invoiceForm .pos-bill>.bill-summary{display:flex!important;flex-direction:column!important}}
@media(max-width:650px){.top{height:32px!important;min-height:32px!important;flex-basis:32px!important}.nav{height:auto!important;min-height:26px!important;flex-basis:auto!important;flex-wrap:wrap!important}.page{padding:4px!important}#invoiceForm .pos-bill{overflow:visible!important}#invoiceForm .pos-bill>.pos-title{display:flex!important;flex-wrap:wrap!important;gap:4px!important}#invoiceForm .pos-bill>.pos-title>span{flex:1 0 100%!important}#invoiceForm .pos-bill>.pos-title .btn,#invoiceForm .pos-bill>.pos-title #clearCart{flex:1 1 calc(50% - 4px)!important}#invoiceForm .pos-bill>.bill-items{overflow-x:hidden!important}#invoiceForm .bill-table{min-width:0!important}}


/* Classic POS payment selector inside the right-side totals panel */
#invoiceForm .bill-summary>.payment-mode-field{
 display:block!important; width:100%!important; min-width:0!important;
 box-sizing:border-box!important; margin:0 0 4px!important; padding:5px!important;
 border:1px solid #9eafbd!important; border-radius:0!important;
 background:linear-gradient(#f7f9fb,#e3eaf0)!important;
}
#invoiceForm .bill-summary>.payment-mode-field>label{
 display:block!important; margin:0 0 5px!important; padding:0!important;
 color:#294b65!important; font:bold 10px Tahoma,Arial,sans-serif!important;
}
#invoiceForm .bill-summary>.payment-mode-field .payment-methods{
 display:grid!important; grid-template-columns:repeat(3,minmax(0,1fr))!important;
 gap:4px!important; width:100%!important;
}
#invoiceForm .bill-summary>.payment-mode-field .payment-option{
 display:block!important; min-width:0!important; width:100%!important; margin:0!important;
}
#invoiceForm .bill-summary>.payment-mode-field .payment-option span{
 display:flex!important; align-items:center!important; justify-content:center!important;
 gap:4px!important; box-sizing:border-box!important; width:100%!important;
 min-width:0!important; min-height:29px!important; height:29px!important;
 padding:3px 2px!important; white-space:nowrap!important; overflow:hidden!important;
 border:1px solid #8fa5b7!important; border-radius:0!important;
 background:linear-gradient(#fff,#dce5ec)!important; color:#294b65!important;
 font: bold 10px Tahoma,Arial,sans-serif!important;
 box-shadow:inset 0 1px #fff!important;
}
#invoiceForm .bill-summary>.payment-mode-field .payment-option input:checked+span{
 border-color:#286b98!important; background:linear-gradient(#d8ebf7,#b9d7e9)!important;
 color:#064c7b!important; box-shadow:inset 0 0 0 1px #6b9fbe!important;
}
#invoiceForm .bill-summary>.payment-mode-field .payment-option span i{font-size:11px!important}
@media(max-width:1099px){
 #invoiceForm .bill-summary>.payment-mode-field{width:100%!important}
 #invoiceForm .bill-summary>.payment-mode-field .payment-methods{grid-template-columns:repeat(3,minmax(0,1fr))!important}
}

/* Customer details in the right-side billing summary */
#invoiceForm .bill-summary>.customer-entry{
 display:grid!important;grid-template-columns:minmax(0,1fr)!important;
 gap:4px!important;width:100%!important;margin:0 0 4px!important;
 padding:5px!important;box-sizing:border-box!important;
 border:1px solid #b5c1ca!important;background:#e3e9ee!important;
}
#invoiceForm .bill-summary>.customer-entry .field{min-width:0!important;margin:0!important}
#invoiceForm .bill-summary>.customer-entry .field label{
 display:block!important;margin:0 0 2px!important;color:#344f65!important;
 font:9px Tahoma,Arial,sans-serif!important;
}
#invoiceForm .bill-summary>.customer-entry input{
 width:100%!important;height:24px!important;min-height:24px!important;
 box-sizing:border-box!important;padding:2px 5px!important;
 border:1px solid #9aaab7!important;border-radius:0!important;
 background:#fff!important;color:#222!important;font:10px Tahoma,Arial,sans-serif!important;
}
#invoiceForm .bill-summary>.customer-entry small{font-size:8px!important}


/* Product search field inside every product row */
#invoiceForm .bill-table th.product-search-heading{min-width:0!important}
#invoiceForm .row-product-search-wrap{position:relative!important;display:block!important;width:100%!important;max-width:230px!important;margin-top:4px!important;z-index:40!important}
#invoiceForm .row-product-search{width:100%!important;height:23px!important;min-height:23px!important;box-sizing:border-box!important;padding:2px 5px!important;border:1px solid #9aaab7!important;border-radius:0!important;background:#fff!important;font:9px Tahoma,Arial,sans-serif!important}
#invoiceForm .row-product-results{display:none;position:absolute!important;top:100%!important;left:0!important;width:min(340px,75vw)!important;max-height:220px!important;overflow-y:auto!important;background:#fff!important;border:1px solid #9aaab7!important;z-index:9999!important;box-shadow:0 3px 8px #0002!important}

/* Compact classic billing-location panel above invoice date */
#invoiceForm .bill-summary>.billing-location-note{
 display:grid!important;grid-template-columns:1fr!important;gap:0!important;
 width:100%!important;box-sizing:border-box!important;
 margin:0 0 5px!important;padding:0!important;
 border:1px solid #aebdca!important;border-radius:2px!important;
 background:#edf3f8!important;overflow:hidden!important;
}
#invoiceForm .bill-summary>.billing-location-note>div{
 display:flex!important;align-items:center!important;justify-content:space-between!important;
 gap:8px!important;min-width:0!important;padding:4px 6px!important;
}
#invoiceForm .bill-summary>.billing-location-note>div+div{
 border-top:1px solid #c6d2dc!important;
}
#invoiceForm .bill-summary>.billing-location-note strong{
 flex:0 0 auto!important;color:#45627a!important;
 font:600 9px Tahoma,Arial,sans-serif!important;
}
#invoiceForm .bill-summary>.billing-location-note span{
 min-width:0!important;text-align:right!important;overflow-wrap:anywhere!important;
 color:#1e3d57!important;font:600 10px Tahoma,Arial,sans-serif!important;
}
#invoiceForm .bill-summary> .field:has(input[name="invoice_date"]){
 margin:0 0 5px!important;padding:4px 6px!important;
 border:1px solid #b7c5d1!important;background:#f7f9fb!important;
}
#invoiceForm .bill-summary> .field:has(input[name="invoice_date"]) label{
 display:block!important;margin:0 0 3px!important;
 color:#45627a!important;font:600 9px Tahoma,Arial,sans-serif!important;
}
#invoiceForm .bill-summary> .field input[name="invoice_date"]{
 width:100%!important;height:24px!important;min-height:24px!important;
 box-sizing:border-box!important;padding:2px 5px!important;
 border:1px solid #9aaab7!important;border-radius:0!important;
 background:#fff!important;color:#24384d!important;font:10px Tahoma,Arial,sans-serif!important;
}

/* Keep Clear Bill directly beside Save Sale */
#invoiceForm .pos-footer-row{display:flex!important;flex-direction:row!important;align-items:center!important;gap:6px!important;flex-wrap:nowrap!important}
#invoiceForm .pos-footer-row #clearCart,#invoiceForm .pos-footer-row .save-bill{width:auto!important;min-width:0!important;flex:1 1 50%!important;height:31px!important;min-height:31px!important;margin:0!important;padding:4px 8px!important;white-space:nowrap!important}
#invoiceForm .pos-footer-row #clearCart{border:1px solid #7898ad!important;border-radius:0!important;background:linear-gradient(#f8fbfd,#dce8f0)!important;color:#17466a!important;font:bold 10px Tahoma,Arial,sans-serif!important}
#invoiceForm .pos-footer-row .pos-notes{display:none!important}
@media(max-width:650px){#invoiceForm .pos-footer-row{display:flex!important;flex-direction:row!important;gap:6px!important}#invoiceForm .pos-footer-row #clearCart,#invoiceForm .pos-footer-row .save-bill{width:50%!important;flex:1 1 50%!important;height:40px!important;min-height:40px!important}}


/* Sales POS readability: enlarge all billing text and controls consistently */
#invoiceForm .pos-topline,
#invoiceForm .pos-categories,
#invoiceForm .pos-products,
#invoiceForm .pos-bill {font-size:16px!important}
#invoiceForm .pos-title {font-size:19px!important;line-height:1.35!important}
#invoiceForm .pos-title span,
#invoiceForm .pos-title a {font-size:16px!important}
#invoiceForm .pos-products .field label,
#invoiceForm .pos-bill .field label,
#invoiceForm .pos-topline .field label,
#invoiceForm .payment-mode-field>label {font-size:15px!important;line-height:1.4!important}
#invoiceForm .pos-products .field input,
#invoiceForm .pos-bill .field input,
#invoiceForm .pos-topline .field input,
#invoiceForm .customer-entry input,
#invoiceForm .bill-summary input {font-size:16px!important;min-height:42px!important;height:42px!important;padding:8px 10px!important}
#invoiceForm .category {font-size:15px!important;line-height:1.35!important;padding:10px 12px!important}
#invoiceForm .product-card {min-height:92px!important;padding:11px!important}
#invoiceForm .product-card strong {font-size:15px!important;line-height:1.4!important}
#invoiceForm .product-card span {font-size:13px!important;line-height:1.35!important}
#invoiceForm .product-card b {font-size:17px!important}
#invoiceForm .bill-table th {font-size:14px!important;line-height:1.4!important;padding:8px 6px!important}
#invoiceForm .bill-table td {font-size:15px!important;line-height:1.4!important;padding:6px!important}
#invoiceForm .bill-table td strong {font-size:15px!important}
#invoiceForm .bill-table td input,
#invoiceForm .bill-table td select {font-size:15px!important;min-height:40px!important;height:40px!important;padding:7px!important}
#invoiceForm .row-product-search {font-size:15px!important;min-height:42px!important;height:42px!important}
#invoiceForm .product-search-result {font-size:14px!important;padding:10px!important}
#invoiceForm .billing-location-note {font-size:15px!important;line-height:1.5!important}
#invoiceForm .billing-location-note strong,
#invoiceForm .billing-location-note span {font-size:15px!important}
#invoiceForm .bill-summary {font-size:16px!important;line-height:1.8!important}
#invoiceForm .bill-summary>div>span,
#invoiceForm .bill-summary>div>strong {font-size:16px!important}
#invoiceForm .bill-summary .grand,
#invoiceForm .bill-summary .grand b {font-size:22px!important;line-height:1.4!important}
#invoiceForm .payment-option,
#invoiceForm .payment-option span {font-size:15px!important;min-height:42px!important}
#invoiceForm .pos-footer-row .btn,
#invoiceForm .save-bill,
#invoiceForm #clearCart {font-size:16px!important;min-height:48px!important;padding:11px 15px!important}
#invoiceForm #emptyBill {font-size:15px!important;padding:18px 10px!important}
@media(max-width:650px){
 #invoiceForm .pos-title {font-size:20px!important}
 #invoiceForm .bill-table td:before {font-size:12px!important}
 #invoiceForm .product-card strong {font-size:15px!important}
 #invoiceForm .bill-summary .grand,
 #invoiceForm .bill-summary .grand b {font-size:23px!important}
 #invoiceForm .pos-footer-row .btn,
 #invoiceForm .save-bill,
 #invoiceForm #clearCart {width:100%!important;font-size:16px!important}
}

/* Sales POS: widen the right-side bill summary column */
@media screen and (min-width:1100px){
 #invoiceForm .pos-bill{grid-template-columns:minmax(0,1fr) 270px!important}
}

/* Final POS action-row override: both action buttons share one row */
#invoiceForm .pos-bill .pos-footer-row{
 display:grid!important;
 grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;
 grid-auto-flow:column!important;
 align-items:stretch!important;
 justify-content:stretch!important;
 gap:8px!important;
 width:100%!important;
}
#invoiceForm .pos-bill .pos-footer-row #clearCart,
#invoiceForm .pos-bill .pos-footer-row button.save-bill{
 display:flex!important;
 position:static!important;
 float:none!important;
 flex:none!important;
 grid-row:1!important;
 width:100%!important;
 min-width:0!important;
 max-width:none!important;
 height:auto!important;
 min-height:44px!important;
 margin:0!important;
 padding:8px 5px!important;
 align-items:center!important;
 justify-content:center!important;
 white-space:normal!important;
}
#invoiceForm .pos-bill .pos-footer-row .pos-notes{display:none!important}

</style>
</head><body>
<div id="bkClearBillModal" aria-hidden="true" role="presentation"><div class="bk-alert-card" role="alertdialog" aria-modal="true" aria-labelledby="bkClearBillTitle" aria-describedby="bkClearBillText"><div class="bk-alert-icon"><i class="bi bi-exclamation-circle"></i></div><h3 id="bkClearBillTitle">Clear this bill?</h3><p id="bkClearBillText">All products and entered bill details will be removed. This action cannot be undone.</p><div class="bk-alert-actions"><button type="button" id="bkKeepBill">Keep Bill</button><button type="button" id="bkConfirmClearBill">Yes, Clear Bill</button></div></div></div>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span>Sales Invoice</span><span style="margin-left:auto"><?=bk_e($user['name']??'Account')?></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="page"><?php if(!empty($posSettings['show_location_selector'])):?><?php endif;?><div class="head"><div><h1>Sales POS</h1></div></div>
<?php if($error):?><div class="msg err"><?=bk_e($error)?></div><?php endif;?><?php if($notice):?><div class="msg"><?=bk_e($notice)?></div><?php endif;?>
<section id="saleForm" class="pos-shell">
<form method="post" id="invoiceForm">
<input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
<input type="hidden" name="business_id" value="<?=$businessId?>">
<input type="hidden" name="branch_id" value="<?=$branchId?>">

<div class="qb-document-header"><div class="qb-doc-row"><div class="qb-customer-field"><label>Customer</label><?php if($showCustomerName||$showCustomerPhone):?><div class="customer-entry" style="grid-template-columns:repeat(<?=($showCustomerName?1:0)+($showCustomerPhone?1:0)?>,minmax(0,1fr))"><?php if($showCustomerName):?><div class="field customer-autocomplete"><label>Customer Name</label><input name="customer_name" id="customerName" placeholder="Walk-in Customer" autocomplete="off" <?=$requireCustomerName?'required':''?>><small style="font-size:9px;color:#a33e35"><?= $requireCustomerName?'Required':'Optional'?></small><div id="customerNameResults" class="customer-results"></div></div><?php endif;?><?php if($showCustomerPhone):?><div class="field customer-autocomplete"><label>Mobile Number</label><input name="customer_phone" id="customerPhone" inputmode="numeric" placeholder="Customer mobile" autocomplete="off" <?=$requireCustomerPhone?'required':''?>><div id="customerPhoneResults" class="customer-results"></div></div><?php endif;?></div><?php endif;?>
</div><div class="qb-docno-field"><label>Doc No. &amp; Date</label><span class="qb-docno-value">Auto on save</span><?php if(!empty($posSettings['show_invoice_date'])):?><div class="field"><label>Invoice Date (Today)</label><input type="date" name="invoice_date" value="<?=date('Y-m-d')?>" readonly aria-readonly="true" tabindex="-1" required></div><?php endif;?></div></div><div class="qb-doc-row qb-ref-row"><div class="qb-place-field"><label>Place Of Supply</label><span>—</span></div><div class="qb-ref-field"><label>Ref. No. &amp; Date</label><input type="text" name="reference_number" placeholder="Reference number"><input type="date" name="reference_date" value="<?=date('Y-m-d')?>"></div></div></div><div class="pos-grid"><aside class="pos-bill"><div class="bill-items"><table class="bill-table"><thead><tr><th style="width:42px">Sr. No.</th><th>Product</th><th>Qty</th><th><?= $posSettings['price_basis']==='sale_rate'?'Sale Rate':'MRP'?></th><th style="<?=$showItemDiscount?'':'display:none'?>">Disc %</th><th>Total</th><?php if($showSoldByStaff):?><th class="sold-by-column">Sold By</th><?php endif;?><th class="action-column">Action</th></tr></thead><tbody id="saleRows"></tbody></table><div id="emptyBill">Select products to add them to this bill.</div></div>
<div class="bill-summary"><div class="billing-location-note"><div><strong>Sales Business</strong><span><?=bk_e($activeBusinessName)?></span></div><div><strong>Sales Branch</strong><span><?=bk_e($activeBranchName)?></span></div></div><div><span>Subtotal</span><strong id="sub">0.00</strong></div><div style="<?=$allowItemDiscount||$allowBillDiscount?'':'display:none'?>"><span>Discount</span><strong id="discountTotal">₹0.00</strong></div><?php if($showBillDiscount):?><div><span>Bill Discount (₹)</span><input id="billDiscount" name="bill_discount" type="number" min="0" step="0.01" value="0" style="width:105px;height:25px;border:1px solid #cfd9d0;border-radius:4px;padding:3px;text-align:right"></div><?php else:?><input id="billDiscount" name="bill_discount" type="hidden" value="0"><?php endif;?><div><span>GST (auto)</span><strong id="tax">0.00</strong></div><div id="roundOffRow" style="<?=((float)($posSettings['round_off_nearest']??0)>0?'':'display:none')?>"><span>Round Off</span><strong id="roundOff">₹0.00</strong></div><div class="grand"><b>Grand Total</b><b id="grand">₹0.00</b></div></div>
<div class="qb-payment-footer"><?php if(!empty($posSettings['show_payment_mode'])):?><div class="payment-mode-field"><label>Payment Mode</label><div class="payment-methods"><?php foreach($allowedPaymentModes as $mode):?><label class="payment-option"><input type="radio" name="payment_mode" value="<?=bk_e($mode)?>" <?=$mode===$defaultPaymentMode?'checked':''?>><span><?php if($mode==='Cash'):?><i class="bi bi-cash-coin"></i><?php elseif($mode==='Card'):?><i class="bi bi-credit-card"></i><?php else:?><i class="bi bi-qr-code"></i><?php endif;?> <?=bk_e($mode)?></span></label><?php endforeach;?></div></div><?php else:?><input type="hidden" name="payment_mode" value="<?=bk_e($defaultPaymentMode)?>"><?php endif;?><button type="submit" class="qb-cash-submit"><i class="bi bi-cash-coin"></i> Cash Sales (F10)</button></div><div class="pos-footer-row"><?php if(!empty($posSettings['show_notes'])):?><div class="field pos-notes"><label>Notes</label><input name="notes" placeholder="Optional notes"></div><?php endif;?>
<?php if(!empty($posSettings['show_clear_bill'])):?><button type="button" class="btn light" id="clearCart"><i class="bi bi-trash"></i> Clear Bill</button><?php endif;?> <button class="btn save-bill" type="submit"><i class="bi bi-check2-circle"></i> Save Sales Invoice</button></div>
</aside>
<aside class="quickbill-action-rail" aria-label="Sales actions">
  <div class="qb-rail-heading"><input type="text" value="<?=bk_e($activeBusinessName)?>" readonly aria-label="Current business"><button type="button" title="Business selector" disabled><i class="bi bi-chevron-down"></i></button></div>
  <div class="quickbill-action-columns">
    <div class="quickbill-action-column">
      <a href="/sale_return.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-arrow-return-left"></i><span>Return Items</span></a>
      <button type="button" data-pos-action="new"><i class="bi bi-file-earmark-plus"></i><span>New</span></button>
      <a href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-pencil-square"></i><span>Edit</span></a>
      <button type="button" data-pos-action="cancel"><i class="bi bi-x-circle"></i><span>Cancel</span></button>
      <button type="button" data-pos-action="print"><i class="bi bi-printer"></i><span>Print</span></button>
      <button type="button" data-pos-action="hold"><i class="bi bi-pause-circle"></i><span>Hold</span></button>
      <button type="button" data-pos-action="recall"><i class="bi bi-arrow-counterclockwise"></i><span>Recall</span></button>
      <button type="button" disabled title="Prefill action is not implemented yet"><i class="bi bi-clipboard2-plus"></i><span>Prefill</span></button>
      <button type="button" disabled title="Attach action is not implemented yet"><i class="bi bi-paperclip"></i><span>Attach</span></button>
    </div>
    <div class="quickbill-action-column">
      <button type="button" disabled><i class="bi bi-gear"></i><span>Settings</span></button>
      <button type="button" disabled><i class="bi bi-receipt"></i><span>Vch. Type</span></button>
      <button type="button" disabled><i class="bi bi-printer"></i><span>Print Config</span></button>
      <button type="button" disabled><i class="bi bi-printer-fill"></i><span>Change Printer</span></button>
      <a href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-chevron-left"></i><span>Previous</span></a>
      <a href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-chevron-right"></i><span>Next</span></a>
      <button type="button" disabled><i class="bi bi-upload"></i><span>Import</span></button>
      <button type="button" disabled><i class="bi bi-credit-card"></i><span>Edit Paymode</span></button>
    </div>
  </div>
</aside>
</div></form></section>
</main>
<script>
const activeStaff=<?=json_encode($activeStaff,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;const customerMaster=<?=json_encode($customers,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;const products=<?=json_encode($products,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;const POS_SETTINGS=<?=json_encode(['show_product_meta'=>(int)$posSettings['show_product_meta'],'show_stock_in_search'=>(int)$posSettings['show_stock_in_search'],'show_sold_by_staff'=>$showSoldByStaff?1:0,'require_sold_by_staff'=>$requireSoldByStaff?1:0,'allow_item_discount'=>$allowItemDiscount?1:0,'allow_bill_discount'=>$allowBillDiscount?1:0,'price_basis'=>$posSettings['price_basis'],'tax_mode'=>(string)($posSettings['tax_mode']??'inclusive'),'round_off_method'=>(string)($posSettings['round_off_method']??'normal'),'round_off_nearest'=>(float)($posSettings['round_off_nearest']??0),'require_customer_name'=>$requireCustomerName?1:0,'require_customer_phone'=>$requireCustomerPhone?1:0,'require_billed_by_staff'=>$requireBilledByStaff?1:0,'default_payment_mode'=>$defaultPaymentMode,'allowed_payment_modes'=>$allowedPaymentModes],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;let rowNo=0,restoringCart=false;const cartKey='bkSalesCart_u<?=$uid?>_b<?=$businessId?>_br<?=$branchId?>';
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
document.getElementById('billDiscount')?.addEventListener('input',calc);
function posPrice(p){const chosen=POS_SETTINGS.price_basis==='sale_rate'?Number(p.sale_rate||0):Number(p.mrp||0);return chosen>0?chosen:Number(p.sale_rate||p.mrp||0);}
function ensureProductSearchRow(){if(document.querySelector('#saleRows tr[data-search-row]'))return;const tr=document.createElement('tr');tr.dataset.searchRow='1';tr.innerHTML='<td colspan="<?= $showSoldByStaff?8:7 ?>" style="padding:5px!important"><div class="row-product-search-wrap" style="max-width:100%!important;margin:0!important"><input class="row-product-search" type="search" autocomplete="off" placeholder="Search product name / SKU / barcode…" aria-label="Search product to add to bill" style="width:100%;height:30px"><div class="row-product-results" role="listbox"></div></div></td>';document.getElementById('saleRows').appendChild(tr);}
function addProductToBill(p){
 let row=Array.from(document.querySelectorAll('#saleRows tr')).find(tr=>tr.dataset.pid===String(p.id));
 if(row){const q=row.querySelector('[name$="[qty]"]');const next=(Number(q.value)||0)+1;if(next>Number(p.stock||0)+0.000001){alert('Available stock is only '+Number(p.stock)+' for this product.');return;}q.value=next;}
 else{
  const n=rowNo++,tr=document.createElement('tr');tr.dataset.pid=p.id;const price=posPrice(p);
  const metaHtml=POS_SETTINGS.show_product_meta?'<small style="display:block;color:#7c897f">'+esc(p.color||'')+' '+esc(p.size||'')+'</small>':'';
  const soldByHidden=POS_SETTINGS.show_sold_by_staff?'':'<input type="hidden" name="items['+n+'][sold_by_staff_id]" value="0">';
  const soldByCell=POS_SETTINGS.show_sold_by_staff?'<td data-label="Sold By"><select name="items['+n+'][sold_by_staff_id]" '+(POS_SETTINGS.require_sold_by_staff?'required':'')+' style="width:100%;min-width:0;max-width:180px;padding:5px 7px;border:1px solid #d6dfd7;border-radius:4px;font-size:11px">'+(POS_SETTINGS.require_sold_by_staff?'<option value="">Select staff</option>':'<option value="0">Owner / Admin</option>')+activeStaff.map(s=>'<option value="'+Number(s.id)+'">'+esc(s.staff_name)+'</option>').join('')+'</select></td>':'';
  const discountHtml=POS_SETTINGS.allow_item_discount?'<td data-label="Discount %"><input name="items['+n+'][discount_percent]" type="number" min="0" max="100" step="0.01" value="0" title="Item discount percent"></td>':'<td data-label="Discount %" style="display:none"><input type="hidden" name="items['+n+'][discount_percent]" value="0"></td>';
  tr.innerHTML='<td class="sr-number" data-label="Sr. No."></td><td data-label="Product"><input type="hidden" name="items['+n+'][purchase_item_id]" value="'+p.id+'"><strong>'+esc(p.product_name)+'</strong>'+metaHtml+soldByHidden+'</td><td data-label="Qty"><input name="items['+n+'][qty]" type="number" min="0.001" max="'+Number(p.stock)+'" step="0.001" value="1" required></td><td data-label="Rate"><input class="rate-input" type="text" value="'+price.toFixed(2)+'" readonly tabindex="-1" aria-label="Selling rate (read only)"></td>'+discountHtml+'<td data-label="Total"><strong class="line-total">₹'+price.toFixed(2)+'</strong></td>'+soldByCell+'<td data-label="Action"><button type="button" class="btn light remove" title="Close" aria-label="Close item" style="padding:4px 7px">×</button></td>';
  const searchRow=document.querySelector('#saleRows tr[data-search-row]');document.getElementById('saleRows').insertBefore(tr,searchRow||null);
  tr.querySelectorAll('input[type=number]').forEach(x=>x.addEventListener('input',calc));
  tr.querySelector('[name$="[qty]"]').addEventListener('change',e=>{e.target.value=Math.max(0.001,Number(e.target.value)||0.001);calc();});
  tr.querySelector('.remove').addEventListener('click',()=>{tr.remove();calc();});
 }
 ensureProductSearchRow();calc();
}


function saveCart(){if(restoringCart)return;const form=document.getElementById('invoiceForm');const val=name=>{const field=form.elements.namedItem(name);return field?field.value:'';};const rows=[...document.querySelectorAll('#saleRows tr[data-pid]')].map(tr=>({id:Number(tr.dataset.pid),qty:tr.querySelector('[name$="[qty]"]')?.value||'1',discount:tr.querySelector('[name$="[discount_percent]"]')?.value||'0',soldBy:tr.querySelector('[name$="[sold_by_staff_id]"]')?.value||'0'}));const data={rows,billedBy:val('billed_by_staff_id'),customer:val('customer_name'),phone:val('customer_phone'),paymentMode:val('payment_mode')||POS_SETTINGS.default_payment_mode,date:val('invoice_date'),notes:val('notes'),billDiscount:document.getElementById('billDiscount')?.value||'0'};try{localStorage.setItem(cartKey,JSON.stringify(data));}catch(e){}}
function clearCart(){const modal=document.getElementById('bkClearBillModal');modal.classList.add('show');modal.setAttribute('aria-hidden','false');document.getElementById('bkKeepBill').focus();}
function closeClearBill(){const modal=document.getElementById('bkClearBillModal');modal.classList.remove('show');modal.setAttribute('aria-hidden','true');}
function confirmClearBill(){restoringCart=true;document.getElementById('saleRows').innerHTML='';ensureProductSearchRow();const form=document.getElementById('invoiceForm');['customer_name','customer_phone','notes'].forEach(name=>{const field=form.elements.namedItem(name);if(field)field.value='';});const payment=form.querySelector('input[name="payment_mode"][value="'+POS_SETTINGS.default_payment_mode+'"]');if(payment&&payment.type==='radio')payment.checked=true;else if(payment)payment.value=POS_SETTINGS.default_payment_mode;const bd=document.getElementById('billDiscount');if(bd)bd.value='0';try{localStorage.removeItem(cartKey);}catch(e){}restoringCart=false;calc();closeClearBill();}
document.getElementById('clearCart')?.addEventListener('click',clearCart);
document.getElementById('bkKeepBill').addEventListener('click',closeClearBill);
document.getElementById('bkConfirmClearBill').addEventListener('click',confirmClearBill);
document.getElementById('bkClearBillModal').addEventListener('click',e=>{if(e.target.id==='bkClearBillModal')closeClearBill();});
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeClearBill();});
function calc(){
 let subtotalRaw=0,itemDiscountRaw=0;
 const rows=[...document.querySelectorAll('#saleRows tr[data-pid]')];
 rows.forEach((tr,index)=>{const serial=tr.querySelector('.sr-number');if(serial)serial.textContent=String(index+1);});
 const lines=rows.map(tr=>{
  const p=products.find(x=>String(x.id)===tr.dataset.pid)||{};
  const qty=Math.max(0,Number(tr.querySelector('[name$="[qty]"]').value)||0);
  const rate=posPrice(p);
  const discountPercent=POS_SETTINGS.allow_item_discount?Math.max(0,Math.min(100,Number(tr.querySelector('[name$="[discount_percent]"]')?.value)||0)):0;
  const base=qty*rate, itemDiscount=base*discountPercent/100, net=Math.max(0,base-itemDiscount);
  subtotalRaw+=base;itemDiscountRaw+=itemDiscount;
  return {tr,p,base,itemDiscount,net,gst:Math.max(0,Math.min(100,Number(p.gst_percent)||0))};
 });
 const billDiscount=POS_SETTINGS.allow_bill_discount?Math.min(Math.max(0,Number(document.getElementById('billDiscount')?.value)||0),Math.max(0,subtotalRaw-itemDiscountRaw)):0;
 const remainingRaw=Math.max(0,subtotalRaw-itemDiscountRaw);
 const remainingPaise=Math.max(0,Math.round((remainingRaw-billDiscount)*100));
 const money=value=>Math.round((Number(value)||0)*100+Number.EPSILON)/100;
let allocatedPaise=0,tax=0,netTaxable=0,lineTotalSum=0;
const taxMode=POS_SETTINGS.tax_mode==='exclusive'?'exclusive':'inclusive';
lines.forEach((line,index)=>{
 let netPaise;
 if(index===lines.length-1){netPaise=Math.max(0,remainingPaise-allocatedPaise);}
 else{
  const share=remainingRaw>0?billDiscount*(line.net/remainingRaw):0;
  netPaise=Math.max(0,Math.round((line.net-share)*100));
  allocatedPaise+=netPaise;
 }
 const discountedLine=netPaise/100;
 let gstAmount=0,taxable=0,total=0;
 if(taxMode==='exclusive'){
  taxable=money(discountedLine);
  gstAmount=line.gst>0?money(taxable*line.gst/100):0;
  total=money(taxable+gstAmount);
 }else{
  total=money(discountedLine);
  gstAmount=line.gst>0?money(total*line.gst/(100+line.gst)):0;
  taxable=money(total-gstAmount);
 }
 const lineEl=line.tr.querySelector('.line-total');
 if(lineEl)lineEl.textContent='₹'+total.toFixed(2);
 tax+=gstAmount;netTaxable+=taxable;lineTotalSum+=total;
});
const preRound=money(lineTotalSum),nearest=Math.max(0,Number(POS_SETTINGS.round_off_nearest)||0);
const method=['none','normal','up','down'].includes(POS_SETTINGS.round_off_method)?POS_SETTINGS.round_off_method:'normal';
let grand=preRound;
if(nearest>0&&method!=='none'){
 const units=preRound/nearest;
 if(method==='up')grand=money(Math.ceil(units-1e-10)*nearest);
 else if(method==='down')grand=money(Math.floor(units+1e-10)*nearest);
 else grand=money(Math.round(units)*nearest);
}
const roundOff=money(grand-preRound),roundRow=document.getElementById('roundOffRow');
if(roundRow)roundRow.style.display=nearest>0&&method!=='none'?'flex':'none';
const roundNode=document.getElementById('roundOff');
if(roundNode)roundNode.textContent=(roundOff<0?'-':'')+'₹'+Math.abs(roundOff).toFixed(2);
document.getElementById('emptyBill').style.display=rows.length?'none':'none';
document.getElementById('sub').textContent='₹'+money(subtotalRaw).toFixed(2);
document.getElementById('discountTotal').textContent='-₹'+money(itemDiscountRaw+billDiscount).toFixed(2);
document.getElementById('tax').textContent='₹'+money(tax).toFixed(2);
document.getElementById('grand').textContent='₹'+grand.toFixed(2);
saveCart();
}
 
const customerNameInput=document.getElementById('customerName'),customerPhoneInput=document.getElementById('customerPhone');
function customerMatches(field,value){const q=String(value||'').trim().toLowerCase();if(!q)return [];return customerMaster.filter(x=>field==='name'?String(x.customer_name||'').toLowerCase().includes(q):String(x.phone||'').replace(/\\D/g,'').includes(q.replace(/\\D/g,''))).slice(0,12);}
function renderCustomerMatches(field){const input=field==='name'?customerNameInput:customerPhoneInput,box=document.getElementById(field==='name'?'customerNameResults':'customerPhoneResults');if(!input||!box)return;const matches=customerMatches(field,input.value);if(!input.value.trim()||!matches.length){box.style.display='none';box.innerHTML='';return;}box.innerHTML=matches.map(x=>'<button type="button" class="customer-option" data-customer-id="'+Number(x.id)+'"><strong>'+esc(x.customer_name)+'</strong><small>'+esc(x.phone||'No mobile')+'</small></button>').join('');box.style.display='block';}
function chooseCustomer(id){const x=customerMaster.find(v=>Number(v.id)===Number(id));if(!x)return;if(customerNameInput)customerNameInput.value=x.customer_name||'';if(customerPhoneInput)customerPhoneInput.value=x.phone||'';document.querySelectorAll('.customer-results').forEach(b=>{b.style.display='none';b.innerHTML='';});saveCart();}
if(customerNameInput)customerNameInput.addEventListener('input',()=>renderCustomerMatches('name'));
if(customerPhoneInput)customerPhoneInput.addEventListener('input',()=>renderCustomerMatches('phone'));
document.querySelectorAll('.customer-results').forEach(box=>box.addEventListener('click',e=>{const b=e.target.closest('[data-customer-id]');if(b)chooseCustomer(b.dataset.customerId);}));
document.addEventListener('click',e=>{if(!e.target.closest('.customer-autocomplete'))document.querySelectorAll('.customer-results').forEach(b=>b.style.display='none');});
const productSearchFields=['product_name','sku','barcode','hsn','category','brand','color','size','unit','description','tags','rack_location','fabric','pattern','fit_type','gender','season','design_no'];
function productSearchText(p){return productSearchFields.map(k=>String(p[k]??'').trim()).filter(Boolean);}
function productMatches(query){const terms=String(query||'').trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);if(!terms.length)return [];return products.filter(p=>{const hay=productSearchText(p).join(' ').toLocaleLowerCase();return terms.every(term=>hay.includes(term));}).slice(0,30);}
function renderRowProductResults(input){const box=input.parentElement.querySelector('.row-product-results'),matches=productMatches(input.value);if(!input.value.trim()){box.innerHTML='';box.style.display='none';return;}box.innerHTML=matches.map(p=>'<button type="button" class="product-search-result" data-product-id="'+Number(p.id)+'"><strong>'+esc(p.product_name)+'</strong><span>'+[p.color,p.size,p.sku,p.barcode,p.brand,p.hsn].filter(Boolean).map(esc).join(' · ')+'</span>'+(POS_SETTINGS.show_stock_in_search?'<b>Stock '+Number(p.stock)+'</b>':'')+'<b>₹'+posPrice(p).toFixed(2)+'</b></button>').join('')||'<div class="product-search-empty">No matching product found.</div>';box.style.display='block';}
document.getElementById('saleRows').addEventListener('input',e=>{if(e.target.matches('.row-product-search'))renderRowProductResults(e.target);});
document.getElementById('saleRows').addEventListener('click',e=>{const btn=e.target.closest('.row-product-results [data-product-id]');if(!btn)return;const p=products.find(x=>Number(x.id)===Number(btn.dataset.productId));if(!p)return;const sourceRow=btn.closest('tr');const qty=Number(sourceRow.querySelector('[name$="[qty]"]')?.value)||1;const target=Array.from(document.querySelectorAll('#saleRows tr[data-pid]')).find(tr=>tr.dataset.pid===String(p.id));if(target){const q=target.querySelector('[name$="[qty]"]');const max=Number(p.stock)||0;q.value=Math.min(max,(Number(q.value)||0)+qty);if(!sourceRow.dataset.searchRow)sourceRow.remove();}else{if(!sourceRow.dataset.searchRow)sourceRow.remove();addProductToBill(p);const added=Array.from(document.querySelectorAll('#saleRows tr[data-pid]')).find(tr=>tr.dataset.pid===String(p.id));if(added&&added.querySelector('[name$="[qty]"]'))added.querySelector('[name$="[qty]"]').value=qty;}ensureProductSearchRow();calc();});
document.getElementById('saleRows').addEventListener('keydown',e=>{if(!e.target.matches('.row-product-search')||e.key!=='Enter')return;e.preventDefault();const matches=productMatches(e.target.value);if(matches.length===1){const box=e.target.parentElement.querySelector('.row-product-results');box.innerHTML='<button type="button" data-product-id="'+Number(matches[0].id)+'"></button>';box.querySelector('button').click();}else renderRowProductResults(e.target);});
document.addEventListener('click',e=>{if(!e.target.closest('.row-product-search-wrap'))document.querySelectorAll('.row-product-results').forEach(b=>b.style.display='none');});
document.getElementById("invoiceForm").addEventListener("input",e=>{if(e.target.matches('input[name="customer_name"],input[name="customer_phone"],input[name="notes"],input[name="invoice_date"]'))saveCart();});
document.getElementById("invoiceForm").addEventListener("submit",e=>{const rows=[...document.querySelectorAll("#saleRows tr[data-pid]")];if(!rows.length){e.preventDefault();alert("Select at least one product.");return;}const form=document.getElementById("invoiceForm");if(POS_SETTINGS.require_customer_name&&!form.elements.namedItem("customer_name")?.value.trim()){e.preventDefault();alert("Customer Name is required.");return;}if(POS_SETTINGS.require_customer_phone&&!form.elements.namedItem("customer_phone")?.value.trim()){e.preventDefault();alert("Mobile Number is required.");return;}if(POS_SETTINGS.require_billed_by_staff&&Number(form.elements.namedItem("billed_by_staff_id")?.value||0)<1){e.preventDefault();alert("Select Billed By staff.");return;}if(POS_SETTINGS.require_sold_by_staff&&rows.some(tr=>Number(tr.querySelector('[name$="[sold_by_staff_id]"]')?.value||0)<1)){e.preventDefault();alert("Select Sold By staff for every item.");return;}const requested={};for(const tr of rows){const id=String(tr.dataset.pid),qty=Math.max(0,Number(tr.querySelector('[name$="[qty]"]').value)||0);requested[id]=(requested[id]||0)+qty;}for(const [id,qty] of Object.entries(requested)){const p=products.find(x=>String(x.id)===id);if(!p||qty>Number(p.stock||0)+0.000001){e.preventDefault();alert('Insufficient stock for '+(p?.product_name||'selected product')+'. Available: '+Number(p?.stock||0));return;}}});
function restoreCart(){<?php if($notice):?>try{localStorage.removeItem(cartKey);}catch(e){}return;<?php endif;?>let data;try{data=JSON.parse(localStorage.getItem(cartKey)||"null");}catch(e){data=null;}if(!data)return;restoringCart=true;const form=document.getElementById("invoiceForm");const set=(name,value)=>{const field=form.elements.namedItem(name);if(field)field.value=value;};set('billed_by_staff_id',data.billedBy||'0');set('customer_name',data.customer||'');set('customer_phone',data.phone||'');set('notes',data.notes||'');const chosen=(POS_SETTINGS.allowed_payment_modes||[]).includes(data.paymentMode)?data.paymentMode:POS_SETTINGS.default_payment_mode;const pay=form.querySelector('input[name="payment_mode"][value="'+chosen+'"]');if(pay){if(pay.type==='radio')pay.checked=true;else pay.value=chosen;}const date=form.elements.namedItem('invoice_date');if(date)date.value='<?=date('Y-m-d')?>';const bd=document.getElementById('billDiscount');if(bd)bd.value=POS_SETTINGS.allow_bill_discount?(data.billDiscount||'0'):'0';(data.rows||[]).forEach(item=>{const p=products.find(x=>Number(x.id)===Number(item.id));if(!p)return;addProductToBill(p);const tr=[...document.querySelectorAll("#saleRows tr")].find(x=>Number(x.dataset.pid)===Number(item.id));if(tr){const qty=tr.querySelector('[name$="[qty]"]');if(qty)qty.value=Math.max(0.001,Number(item.qty)||0.001);const disc=tr.querySelector('[name$="[discount_percent]"]');if(disc)disc.value=POS_SETTINGS.allow_item_discount?(item.discount||'0'):'0';const sold=tr.querySelector('[name$="[sold_by_staff_id]"]');if(sold)sold.value=item.soldBy||'0';}});restoringCart=false;calc();}
ensureProductSearchRow();formSaveListeners();
function formSaveListeners(){document.getElementById("invoiceForm").addEventListener("change",saveCart);}
restoreCart();
</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
<style>
/* QuickBill-inspired desktop Sales workspace */
@media(min-width:1100px){
 #invoiceForm .pos-grid{display:grid!important;grid-template-columns:minmax(0,1fr) 184px!important;gap:7px!important;align-items:stretch!important}
 #invoiceForm .pos-bill{min-width:0!important}
 #invoiceForm .quickbill-action-rail{display:grid;grid-template-columns:1fr 1fr;gap:5px;align-content:start;padding:6px;border:1px solid #8fa5b8;background:linear-gradient(#edf3f8,#dbe5ed);box-shadow:inset 0 1px #fff}
 #invoiceForm .quickbill-action-column{display:flex;flex-direction:column;gap:5px}
 #invoiceForm .quickbill-action-rail button,#invoiceForm .quickbill-action-rail a{min-height:58px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;padding:5px 3px;border:1px solid #91a9bc;border-radius:2px;background:linear-gradient(#fff,#dce7ef);color:#214c6b;text-decoration:none;font:600 10px Tahoma,Arial,sans-serif;box-shadow:inset 0 1px #fff;cursor:pointer}
 #invoiceForm .quickbill-action-rail button:hover,#invoiceForm .quickbill-action-rail a:hover{background:linear-gradient(#e4f3fc,#c5deef);border-color:#5785a5}
 #invoiceForm .quickbill-action-rail i{font-size:18px}
}
/* QuickBill Sales workspace: full-width invoice grid with a fixed two-column action dock. */
@media(min-width:1100px){
 #invoiceForm .pos-grid{grid-template-columns:minmax(0,1fr) 184px!important;grid-template-rows:minmax(0,1fr)!important;gap:6px!important}
 #invoiceForm .pos-bill{display:flex!important;flex-direction:column!important;min-height:0!important;padding:5px!important;border:0!important;border-radius:0!important;background:#fff!important}
 #invoiceForm .bill-items{flex:1 1 auto!important;min-height:0!important;max-height:none!important;margin:0!important;overflow:auto!important;border:1px solid #aebdca!important}
 #invoiceForm .bill-table{width:100%!important;min-width:100%!important;border-collapse:collapse!important;font-size:12px!important}
 #invoiceForm .bill-table th{height:28px!important;background:#e7edf2!important;color:#253e50!important;border:1px solid #c5d0d9!important;white-space:nowrap}
 #invoiceForm .bill-table td{height:27px!important;border:1px solid #d5dde4!important}
 #invoiceForm .bill-summary{flex:0 0 auto!important;display:grid!important;grid-template-columns:minmax(0,1fr) 220px!important;gap:3px 12px!important;align-items:center!important;margin:5px 0 0!important;padding:5px 8px!important;background:#f4f6f8!important;border:1px solid #c5d0d9!important;line-height:1.5!important}
 #invoiceForm .bill-summary .billing-location-note{grid-column:1/-1!important}
 #invoiceForm .bill-summary .grand{font-size:17px!important;color:#183e59!important;border-top:1px solid #b8c5cf!important}
 #invoiceForm .pos-footer-row{flex:0 0 auto!important;margin-top:4px!important}
 #invoiceForm .quickbill-action-rail{grid-template-columns:1fr 1fr!important;grid-auto-rows:minmax(55px,1fr)!important;align-content:stretch!important;min-height:0!important;height:100%!important;padding:5px!important;gap:4px!important}
 #invoiceForm .quickbill-action-column{gap:4px!important}
 #invoiceForm .quickbill-action-rail button,#invoiceForm .quickbill-action-rail a{min-height:54px!important;font-size:10px!important}
}
@media(max-width:1099px){
 #invoiceForm .pos-grid{grid-template-columns:minmax(0,1fr)!important}
 #invoiceForm .bill-items{max-height:45vh!important}
}
@media(max-width:1099px){
 #invoiceForm .pos-grid{display:flex!important;flex-direction:column!important}
 #invoiceForm .quickbill-action-rail{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;padding:6px;border:1px solid #9bb2c5;background:#eaf1f6}
 #invoiceForm .quickbill-action-rail button,#invoiceForm .quickbill-action-rail a{min-height:46px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;border:1px solid #9ab2c5;border-radius:2px;background:linear-gradient(#fff,#e3edf4);color:#254c68;text-decoration:none;font:600 10px Tahoma,Arial,sans-serif}
 #invoiceForm .quickbill-action-rail i{font-size:16px}
}
</style>
<script>
(function(){
 const form=document.getElementById('invoiceForm'); if(!form)return;
 const heldKey=cartKey+'_held';
 function clearForNew(){
   if(!confirm('Start a new sale? The current unsaved bill will be cleared.'))return;
   const clear=document.getElementById('clearCart');
   if(clear){clear.click();return;}
   if(typeof confirmClearBill==='function')confirmClearBill();
 }
 document.querySelectorAll('[data-pos-action]').forEach(btn=>btn.addEventListener('click',()=>{
   const action=btn.dataset.posAction;
   if(action==='new'||action==='cancel'){clearForNew();return;}
   if(action==='print'){form.requestSubmit();return;}
   if(action==='hold'){
     try{saveCart();const current=localStorage.getItem(cartKey);if(!current){alert('Add products before holding this bill.');return;}localStorage.setItem(heldKey,current);alert('Bill held on this device.');}
     catch(e){alert('Could not hold this bill in this browser.');}
     return;
   }
   if(action==='recall'){
     try{const held=localStorage.getItem(heldKey);if(!held){alert('No held bill found on this device.');return;}if(document.querySelectorAll('#saleRows tr[data-pid]').length&&!confirm('Replace the current bill with the held bill?'))return;localStorage.setItem(cartKey,held);location.reload();}
     catch(e){alert('Could not recall the held bill.');}
   }
 }));
})();
</script>
</body></html>

<style>
/* Clear bill confirmation: keep is Sky Blue, destructive action is Red */
#bkClearBillModal #bkKeepBill{background:#38bdf8!important;border:1px solid #0ea5e9!important;color:#082f49!important;}
#bkClearBillModal #bkKeepBill:hover{background:#0ea5e9!important;color:#fff!important;}
#bkClearBillModal #bkConfirmClearBill{background:#dc3545!important;border:1px solid #b02a37!important;color:#fff!important;}
#bkClearBillModal #bkConfirmClearBill:hover{background:#bb2d3b!important;}

/* QuickBill Sales layout alignment */
#invoiceForm .qb-document-header{flex:0 0 auto;background:#fff;border:1px solid #d7ddd8;margin:0 0 6px;padding:0 8px;color:#303a33;font-size:12px}
#invoiceForm .qb-doc-row{display:grid;grid-template-columns:minmax(0,1fr) 365px;min-height:31px;align-items:center;border-bottom:1px solid #e3e7e4}
#invoiceForm .qb-doc-row:last-child{border-bottom:0}
#invoiceForm .qb-doc-row label{font-weight:600;color:#404a43;margin-right:8px;white-space:nowrap}
#invoiceForm .qb-customer-field{display:flex;align-items:center;gap:10px;min-width:0}
#invoiceForm .qb-customer-field .customer-entry{display:flex;flex:1;min-width:0;margin:0;gap:6px}
#invoiceForm .qb-customer-field .customer-entry>.field{flex:1;min-width:0}
#invoiceForm .qb-customer-field .customer-entry label,#invoiceForm .qb-customer-field .customer-entry small{display:none}
#invoiceForm .qb-customer-field .customer-entry input{height:24px!important;min-height:24px;padding:2px 6px}
#invoiceForm .qb-docno-field,#invoiceForm .qb-ref-field{display:flex;align-items:center;gap:7px;min-width:0}
#invoiceForm .qb-docno-value{flex:1;border:1px solid #e0e5e1;padding:4px 6px;color:#657168;min-height:24px}
#invoiceForm .qb-docno-field .field{margin:0;width:100px}
#invoiceForm .qb-docno-field .field label{display:none}
#invoiceForm .qb-docno-field input,#invoiceForm .qb-ref-field input{height:24px!important;min-height:24px;padding:2px 5px;min-width:0;width:100px}
#invoiceForm .qb-place-field{display:flex;align-items:center;gap:10px}
#invoiceForm .qb-place-field span{padding:4px 8px;color:#59655d}
#invoiceForm .qb-ref-field input:first-of-type{flex:1;width:150px}
#invoiceForm .qb-payment-footer{display:flex;align-items:center;justify-content:flex-end;gap:5px;min-height:44px;padding:4px 0;border-top:1px solid #dce4de}
#invoiceForm .qb-payment-footer .payment-mode-field{margin:0}
#invoiceForm .qb-payment-footer .payment-mode-field>label{display:none}
#invoiceForm .qb-payment-footer .payment-methods{flex-wrap:nowrap;gap:4px}
#invoiceForm .qb-payment-footer .payment-option span{min-width:62px;min-height:34px;padding:5px 8px;border-radius:2px;font-size:11px}
#invoiceForm .qb-cash-submit{border:1px solid #176b4b;background:#176b4b;color:#fff;font-weight:700;padding:8px 13px;min-height:35px;white-space:nowrap}
#invoiceForm .pos-bill{display:flex;flex-direction:column;min-height:0}
#invoiceForm .bill-items{flex:1 1 auto;min-height:160px;max-height:none;margin:0;overflow:auto}
#invoiceForm .bill-summary{flex:0 0 auto;margin:0;padding:7px 10px;display:grid;grid-template-columns:minmax(0,1fr) 270px;gap:3px 14px;align-items:center;border-top:1px solid #dce4de}
#invoiceForm .bill-summary .billing-location-note{grid-column:1;grid-row:1/5}
#invoiceForm .bill-summary>div:not(.billing-location-note){grid-column:2}
#invoiceForm .pos-footer-row{display:flex;gap:6px;align-items:center;justify-content:flex-end;margin-top:4px}
#invoiceForm .pos-footer-row .pos-notes{display:none}
#invoiceForm .quickbill-action-rail{display:grid;grid-template-columns:1fr 1fr;gap:5px;align-content:start}
#invoiceForm .quickbill-action-column{display:flex;flex-direction:column;gap:5px}
#invoiceForm .quickbill-action-column button,#invoiceForm .quickbill-action-column a{min-height:45px;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:3px;padding:4px 2px;font-size:10px}
@media(max-width:900px){#invoiceForm .qb-doc-row{grid-template-columns:minmax(0,1fr);gap:5px;padding:5px 0}#invoiceForm .qb-payment-footer{justify-content:flex-start;flex-wrap:wrap}#invoiceForm .qb-payment-footer .payment-methods{flex-wrap:wrap}#invoiceForm .bill-summary{grid-template-columns:1fr}#invoiceForm .bill-summary .billing-location-note,#invoiceForm .bill-summary>div:not(.billing-location-note){grid-column:1;grid-row:auto}}

/* QuickBill reference: fixed two-column action panel with the same command order. */
#invoiceForm .quickbill-action-rail{display:flex!important;flex-direction:column!important;gap:5px!important;min-width:184px!important;width:184px!important;padding:4px!important;border:1px solid #b9c3cb!important;border-radius:2px!important;background:#eef2f5!important;box-sizing:border-box!important}
#invoiceForm .qb-rail-heading{height:28px;display:flex;gap:3px;flex:0 0 28px}
#invoiceForm .qb-rail-heading input{min-width:0;flex:1;height:25px;padding:2px 5px;border:1px solid #9aaab7;border-radius:0;background:#fff;font:10px Tahoma,Arial,sans-serif}
#invoiceForm .qb-rail-heading button{width:27px;border:1px solid #9aaab7;border-radius:0;background:#e2e8ee}
#invoiceForm .quickbill-action-columns{display:grid;grid-template-columns:1fr 1fr;gap:4px;flex:1;min-height:0}
#invoiceForm .quickbill-action-column{display:grid;grid-template-rows:repeat(9,minmax(0,1fr));gap:3px;min-height:0}
#invoiceForm .quickbill-action-column button,#invoiceForm .quickbill-action-column a{display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:center!important;gap:3px!important;min-width:0!important;min-height:0!important;padding:3px 2px!important;border:1px solid #9eabb7!important;border-radius:2px!important;background:linear-gradient(#fff,#e8edf1)!important;color:#253746!important;text-decoration:none!important;font:10px Tahoma,Arial,sans-serif!important;white-space:normal!important;line-height:1.1!important;box-shadow:inset 0 1px #fff!important}
#invoiceForm .quickbill-action-column button:disabled{opacity:.62!important;cursor:not-allowed!important}
#invoiceForm .quickbill-action-column i{font-size:16px!important;color:#38566d!important}
#invoiceForm .quickbill-action-column span{text-align:center!important}
#invoiceForm .pos-grid{grid-template-columns:minmax(0,1fr) 184px!important;gap:6px!important}
#invoiceForm .pos-bill{grid-column:1!important;min-width:0!important}
#invoiceForm .quickbill-action-rail{grid-column:2!important;grid-row:1!important}
@media(max-width:900px){#invoiceForm .pos-grid{grid-template-columns:minmax(0,1fr)!important}#invoiceForm .quickbill-action-rail{grid-column:1!important;grid-row:auto!important;width:100%!important}#invoiceForm .quickbill-action-columns{grid-template-columns:repeat(2,minmax(0,1fr))}#invoiceForm .quickbill-action-column{grid-template-rows:repeat(5,54px)}}
</style>

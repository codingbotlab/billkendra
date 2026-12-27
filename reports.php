<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/sale-exchange.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();

/* Report pages can be opened before POS/expense pages have been visited. */
$db->query("CREATE TABLE IF NOT EXISTS bk_sales (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(100) NOT NULL,invoice_date DATE NOT NULL,customer_name VARCHAR(180) DEFAULT NULL,customer_phone VARCHAR(30) DEFAULT NULL,
 customer_gstin VARCHAR(15) DEFAULT NULL,customer_state VARCHAR(100) DEFAULT NULL,customer_address VARCHAR(255) DEFAULT NULL,
 payment_mode VARCHAR(20) NOT NULL DEFAULT 'Cash',subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,notes TEXT DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_sales_scope(user_id,business_id,branch_id,invoice_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_returns(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,sale_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) DEFAULT 0,tax_total DECIMAL(14,2) DEFAULT 0,grand_total DECIMAL(14,2) DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX idx_sale_return_scope(user_id,business_id,branch_id,return_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_expense_categories(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,category_name VARCHAR(120) NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_category(user_id,business_id,category_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_expenses(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,category_id BIGINT UNSIGNED NULL,expense_date DATE NOT NULL,expense_title VARCHAR(180) NOT NULL,amount DECIMAL(14,2) NOT NULL,payment_mode VARCHAR(30) NOT NULL DEFAULT 'Cash',reference_no VARCHAR(100) NULL,notes TEXT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NULL,INDEX idx_exp_scope(user_id,business_id,branch_id,expense_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_returns (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_return_scope(user_id,business_id,branch_id,return_date),INDEX idx_return_purchase(purchase_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$businessMap=[];foreach($businesses as $b)$businessMap[(int)$b['id']]=$b['business_name'];if(!isset($businessMap[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$branchMap=[];foreach($branches as $b)$branchMap[(int)$b['id']]=$b['branch_name'];if(!isset($branchMap[$branchId]))$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;

$types=['sales'=>'Sales Report','purchase'=>'Purchase Report','exchanges'=>'Exchange Report','purchase-returns'=>'Purchase Return Report','expenses'=>'Expense Register','gst'=>'GST Summary','gstr1'=>'GSTR-1 · Outward Supplies','gstr2b'=>'GSTR-2B · Purchase Reconciliation','gstr3b'=>'GSTR-3B · Tax Summary','parties'=>'Party Ledger Summary','customer-ledger'=>'Customer Ledger Summary','supplier-ledger'=>'Supplier Ledger Summary','daybook'=>'Transaction Day Book'];
$type=(string)($_GET['type']??'sales');if($type==='returns'||$type==='sale-returns')$type='exchanges';if(!isset($types[$type]))$type='sales';
if($type==='exchanges')bk_sale_exchange_ensure_schema($db);
$from=(string)($_GET['from']??date('Y-m-01'));$to=(string)($_GET['to']??date('Y-m-d'));
if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$from))$from=date('Y-m-01');
if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$to))$to=date('Y-m-d');
if($from>$to){$swap=$from;$from=$to;$to=$swap;}
$rows=[];$columns=[];$total=0.0;$secondaryTotal=0.0;$footerTotal=0.0;$purchaseCgstTotal=0.0;$purchaseSgstTotal=0.0;$purchaseIgstTotal=0.0;$purchasePendingTotal=0.0;$count=0;$error='';
/* Product profile data is shared by Product Master and the purchase form. */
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
$salesProductColumns=[
 'product_name'=>'Product Name','sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN','category'=>'Category','brand'=>'Brand',
 'color'=>'Color','size'=>'Size','unit'=>'Unit','qty'=>'Qty','purchase_rate'=>'Purchase Rate','sale_rate'=>'Sale Rate','mrp'=>'MRP',
 'discount_percent'=>'Sale Discount %','gst_percent'=>'GST %','batch_no'=>'Batch No.','mfg_date'=>'Mfg. Date','expiry_date'=>'Expiry Date',
 'model_no'=>'Model No.','serial_no'=>'Serial No.','warranty_months'=>'Warranty (Months)',
 'purchase_supplier'=>'Purchase Supplier','purchase_invoice_no'=>'Purchase Invoice','purchase_date'=>'Purchase Date',
 'description'=>'Product Description','image_url'=>'Image URL','tags'=>'Tags','minimum_stock'=>'Minimum Stock','reorder_level'=>'Reorder Level',
 'opening_stock'=>'Opening Stock','rack_location'=>'Rack / Shelf','fabric'=>'Fabric','pattern'=>'Pattern','fit_type'=>'Fit Type',
 'gender'=>'Gender','season'=>'Season','design_no'=>'Design No.','wholesale_rate'=>'Wholesale Rate','profile_discount_percent'=>'Product Discount %',
 'purchase_value'=>'Purchase Value','product_taxable'=>'Product Taxable','product_gst'=>'Product GST','line_total'=>'Line Total'
];
$salesProductMoneyFields=['purchase_rate','sale_rate','mrp','wholesale_rate','purchase_value','product_taxable','product_gst','line_total'];
$salesProductPercentFields=['discount_percent','gst_percent','profile_discount_percent'];
$salesProductQtyFields=['qty','minimum_stock','reorder_level','opening_stock'];
if($branchId){
 if($type==='sales'){
  $q=$db->prepare("SELECT id,invoice_no,invoice_date,COALESCE(NULLIF(customer_name,''),'Cash Customer') party,customer_phone,customer_gstin,customer_state,customer_address,payment_mode,notes,subtotal,tax_total,discount_total,grand_total FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date BETWEEN ? AND ? ORDER BY invoice_date DESC,id DESC");
  $q->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;$q->close();
  $saleItemsById=[];
  if($rows){
   $saleIds=array_values(array_filter(array_map(static fn($x)=>(int)$x['id'],$rows)));
   if($saleIds){
    $saleIdList=implode(',', $saleIds);
    $itemSql="SELECT si.sale_id,si.product_name,si.sku,si.barcode,si.qty,si.sale_rate,si.gst_percent,si.discount_percent,si.line_total,
      pi.hsn,pi.category,pi.brand,pi.color,pi.size,pi.unit,pi.mrp,pi.purchase_rate,pi.extra_details,
      p.invoice_no purchase_invoice_no,p.invoice_date purchase_date,COALESCE(sp.supplier_name,'') purchase_supplier
      FROM bk_sale_items si
      JOIN bk_sales s ON s.id=si.sale_id AND s.user_id=? AND s.business_id=? AND s.branch_id=?
      LEFT JOIN bk_purchase_items pi ON pi.id=si.purchase_item_id
      LEFT JOIN bk_purchases p ON p.id=pi.purchase_id AND p.user_id=s.user_id AND p.business_id=s.business_id AND p.branch_id=s.branch_id
      LEFT JOIN bk_suppliers sp ON sp.id=p.supplier_id AND sp.user_id=p.user_id AND sp.business_id=p.business_id AND sp.branch_id=p.branch_id
      WHERE si.sale_id IN ($saleIdList) ORDER BY si.sale_id,si.id";
    $iq=$db->prepare($itemSql);$iq->bind_param('iii',$uid,$businessId,$branchId);$iq->execute();$ir=$iq->get_result();
    while($it=$ir->fetch_assoc())$saleItemsById[(int)$it['sale_id']][]=$it;
    $iq->close();
    $profileMap=[];
    $pq=$db->prepare('SELECT product_key,description,image_url,tags,minimum_stock,reorder_level,opening_stock,rack_location,fabric,pattern,fit_type,gender,season,design_no,wholesale_rate,discount_percent FROM bk_product_profiles WHERE user_id=? AND business_id=? AND branch_id=?');
    $pq->bind_param('iii',$uid,$businessId,$branchId);$pq->execute();$pr=$pq->get_result();
    while($profile=$pr->fetch_assoc())$profileMap[(string)$profile['product_key']]=$profile;
    $pq->close();
    foreach($saleItemsById as &$saleGroup){
      foreach($saleGroup as &$saleItem){
        $skuKey=strtolower(trim((string)($saleItem['sku']??'')));
        $barcodeKey=strtolower(trim((string)($saleItem['barcode']??'')));
        $nameKey=strtolower(trim((string)($saleItem['product_name']??'')));
        $identity=$skuKey!==''?'sku:'.$skuKey:($barcodeKey!==''?'barcode:'.$barcodeKey:'name:'.$nameKey);
        $productKey=hash('sha256',$identity.'|color:'.strtolower(trim((string)($saleItem['color']??''))).'|size:'.strtolower(trim((string)($saleItem['size']??''))));
        $saleItem['profile']=$profileMap[$productKey]??[];
        $extra=json_decode((string)($saleItem['extra_details']??'{}'),true);
        $saleItem['extra']=is_array($extra)?$extra:[];
      }
      unset($saleItem);
    }
    unset($saleGroup);
   }
  }
  $columns=['invoice_no'=>'Invoice No.','invoice_date'=>'Date','party'=>'Customer','customer_phone'=>'Mobile','customer_gstin'=>'Customer GSTIN','customer_state'=>'Customer State','customer_address'=>'Customer Address','payment_mode'=>'Payment','notes'=>'Invoice Notes'];
  foreach($rows as $x){$total+=(float)$x['grand_total'];$secondaryTotal+=(float)$x['tax_total'];}
 }elseif($type==='purchase'){
  $q=$db->prepare("SELECT p.id,p.our_invoice_no,p.invoice_no,p.invoice_date,s.supplier_name party,s.gstin supplier_gstin,s.state supplier_state,br.gstin branch_gstin,br.state branch_state,b.gstin business_gstin,p.subtotal,p.tax_total,p.grand_total FROM bk_purchases p LEFT JOIN bk_suppliers s ON s.id=p.supplier_id AND s.user_id=p.user_id AND s.business_id=p.business_id AND s.branch_id=p.branch_id LEFT JOIN bk_branches br ON br.id=p.branch_id AND br.user_id=p.user_id AND br.business_id=p.business_id LEFT JOIN bk_businesses b ON b.id=p.business_id AND b.user_id=p.user_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND p.invoice_date BETWEEN ? AND ? ORDER BY p.invoice_date DESC,p.id DESC");
  $q->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;$q->close();
  $purchaseTaxById=[];
  if($rows){
   $pq=$db->prepare("SELECT pi.purchase_id,pi.qty,pi.purchase_rate,pi.gst_percent,pi.extra_details FROM bk_purchase_items pi JOIN bk_purchases p ON p.id=pi.purchase_id AND p.user_id=? AND p.business_id=? AND p.branch_id=? WHERE p.invoice_date BETWEEN ? AND ?");
   $pq->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$pq->execute();$pr=$pq->get_result();
   while($it=$pr->fetch_assoc()){
    $pid=(int)$it['purchase_id'];if(!isset($purchaseTaxById[$pid]))$purchaseTaxById[$pid]=['item_gst'=>0.0];
    $details=json_decode((string)($it['extra_details']??'{}'),true);$details=is_array($details)?$details:[];$discount=max(0.0,(float)($details['discount_amount']??0));$base=max(0.0,(float)$it['qty']*(float)$it['purchase_rate']-$discount);$purchaseTaxById[$pid]['item_gst']+=$base*(float)$it['gst_percent']/100;
   }
   $pq->close();
  }
  $columns=['our_invoice_no'=>'BillKendra No.','invoice_no'=>'Supplier Invoice','invoice_date'=>'Date','party'=>'Supplier','subtotal'=>'Taxable','cgst'=>'CGST','sgst'=>'SGST','igst'=>'IGST','pending_gst'=>'GST Pending','tax_total'=>'GST Total','grand_total'=>'Total'];
  foreach($rows as &$x){
   $recipientGstin=(string)(($x['branch_gstin']??'')?:($x['business_gstin']??''));
   $supplierGstin=(string)($x['supplier_gstin']??'');
   $recipientCode=preg_match('/^([0-9]{2})/',$recipientGstin,$m)?$m[1]:'';
   $supplierCode=preg_match('/^([0-9]{2})/',$supplierGstin,$m)?$m[1]:'';
   $recipientState=strtolower(trim((string)($x['branch_state']??'')));
   $supplierState=strtolower(trim((string)($x['supplier_state']??'')));
   $knownTaxPlace=($recipientCode!==''&&$supplierCode!=='')||($recipientState!==''&&$supplierState!=='');
   $isIntraState=$knownTaxPlace?($recipientCode!==''&&$supplierCode!==''?$recipientCode===$supplierCode:$recipientState===$supplierState):false;
   $gst=(float)($purchaseTaxById[(int)$x['id']]['item_gst']??0.0);
   $x['cgst']=$knownTaxPlace&&$isIntraState?$gst/2:0.0;
   $x['sgst']=$knownTaxPlace&&$isIntraState?$gst/2:0.0;
   $x['igst']=$knownTaxPlace&&!$isIntraState?$gst:0.0;
   $x['pending_gst']=!$knownTaxPlace?$gst:0.0;
   $purchaseCgstTotal+=$x['cgst'];$purchaseSgstTotal+=$x['sgst'];$purchaseIgstTotal+=$x['igst'];$purchasePendingTotal+=$x['pending_gst'];
   $total+=(float)$x['grand_total'];$secondaryTotal+=(float)$x['tax_total'];
   unset($x['supplier_gstin'],$x['supplier_state'],$x['branch_gstin'],$x['branch_state'],$x['business_gstin']);
  }
  unset($x);
 }elseif($type==='expenses'){
  $q=$db->prepare("SELECT e.expense_date,e.expense_title,COALESCE(c.category_name,'Uncategorised') category,e.payment_mode,e.reference_no,e.amount FROM bk_expenses e LEFT JOIN bk_expense_categories c ON c.id=e.category_id AND c.user_id=e.user_id AND c.business_id=e.business_id WHERE e.user_id=? AND e.business_id=? AND e.branch_id=? AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC");
  $q->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;$q->close();
  $columns=['expense_date'=>'Date','expense_title'=>'Expense','category'=>'Category','payment_mode'=>'Payment','reference_no'=>'Reference','amount'=>'Amount'];
  foreach($rows as $x)$total+=(float)$x['amount'];
 }elseif($type==='exchanges'){
  $sql="SELECT 'Exchange' return_type,ex.exchange_no return_no,ex.exchange_date return_date,COALESCE(NULLIF(ex.customer_name,''),'Cash Customer') party,ex.original_invoice_no original_invoice,ex.return_subtotal subtotal,ex.return_tax_total tax_total,ex.return_total grand_total,ex.reason FROM bk_sale_exchanges ex WHERE ex.user_id=? AND ex.business_id=? AND ex.branch_id=? AND ex.exchange_date BETWEEN ? AND ? ORDER BY ex.exchange_date DESC,ex.id DESC";
  $q=$db->prepare($sql);
  if(!$q){error_log('BillKendra exchange report prepare failed: '.$db->error);$error='Exchange Report is temporarily unavailable. Please contact support if this continues.';}
  else{if(!$q->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to)||!$q->execute()){error_log('BillKendra exchange report query failed: '.$q->error);$error='Exchange Report is temporarily unavailable. Please contact support if this continues.';}else{$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;}$q->close();}
  $columns=['return_type'=>'Type','return_no'=>'Exchange No.','return_date'=>'Date','party'=>'Customer','original_invoice'=>'Original Sale Invoice','subtotal'=>'Returned Taxable','tax_total'=>'Returned GST','grand_total'=>'Returned Amount','reason'=>'Reason'];foreach($rows as $x){$total+=(float)$x['grand_total'];$secondaryTotal+=(float)$x['tax_total'];}
 }elseif($type==='purchase-returns'){
  $sql="SELECT pr.return_no,pr.return_date,COALESCE(sp.supplier_name,'—') party,p.invoice_no original_invoice,pr.subtotal,pr.tax_total,pr.grand_total,pr.reason FROM bk_purchase_returns pr JOIN bk_purchases p ON p.id=pr.purchase_id AND p.user_id=pr.user_id AND p.business_id=pr.business_id AND p.branch_id=pr.branch_id LEFT JOIN bk_suppliers sp ON sp.id=pr.supplier_id AND sp.user_id=pr.user_id AND sp.business_id=pr.business_id AND sp.branch_id=pr.branch_id WHERE pr.user_id=? AND pr.business_id=? AND pr.branch_id=? AND pr.return_date BETWEEN ? AND ? ORDER BY pr.return_date DESC,pr.id DESC";
  $q=$db->prepare($sql);
  if(!$q){error_log('BillKendra purchase return report prepare failed: '.$db->error);$error='Purchase Return Report is temporarily unavailable. Please contact support if this continues.';}
  else{if(!$q->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to)||!$q->execute()){error_log('BillKendra purchase return report query failed: '.$q->error);$error='Purchase Return Report is temporarily unavailable. Please contact support if this continues.';}else{$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;}$q->close();}
  $columns=['return_no'=>'Return No.','return_date'=>'Date','party'=>'Supplier','original_invoice'=>'Purchase Invoice','subtotal'=>'Taxable','tax_total'=>'GST','grand_total'=>'Return Amount','reason'=>'Reason'];foreach($rows as $x){$total+=(float)$x['grand_total'];$secondaryTotal+=(float)$x['tax_total'];}
 }elseif(in_array($type,['gstr1','gstr2b','gstr3b'],true)){
  try {
   // Current GST return working reports. These are book-based summaries, not portal-filed returns.
   $reportNotice='';
   $stateMatchGstr=static function(string $aGstin,string $aState,string $bGstin,string $bState): ?bool {
    $aCode=preg_match('/^([0-9]{2})/',$aGstin,$m)?$m[1]:'';
    $bCode=preg_match('/^([0-9]{2})/',$bGstin,$m)?$m[1]:'';
    if($aCode!==''&&$bCode!=='')return $aCode===$bCode;
    $aState=strtolower(trim($aState));$bState=strtolower(trim($bState));
    if($aState!==''&&$bState!=='')return $aState===$bState;
    return null;
   };
   $outward=[];$inward=[];
   $sq=$db->prepare("SELECT s.id,s.invoice_no,s.invoice_date,COALESCE(NULLIF(s.customer_name,''),'Cash Customer') party,s.customer_gstin,s.customer_state,s.grand_total,COALESCE(br.gstin,b.gstin,'') recipient_gstin,COALESCE(br.state,'') recipient_state FROM bk_sales s LEFT JOIN bk_branches br ON br.id=s.branch_id AND br.user_id=s.user_id AND br.business_id=s.business_id LEFT JOIN bk_businesses b ON b.id=s.business_id AND b.user_id=s.user_id WHERE s.user_id=? AND s.business_id=? AND s.branch_id=? AND s.invoice_date BETWEEN ? AND ? ORDER BY s.invoice_date DESC,s.id DESC");
   if(!$sq)throw new RuntimeException('GSTR sales query could not be prepared.');
   $sq->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$sq->execute();$sr=$sq->get_result();$saleMeta=[];
   while($x=$sr->fetch_assoc()){$id=(int)$x['id'];$saleMeta[$id]=$x;$outward[$id]=['doc_type'=>trim((string)$x['customer_gstin'])!==''?'B2B':(($stateMatchGstr((string)$x['recipient_gstin'],(string)$x['recipient_state'],'',(string)$x['customer_state'])===false&&(float)$x['grand_total']>100000)?'B2C Large':'B2C Others'),'invoice_no'=>$x['invoice_no'],'invoice_date'=>$x['invoice_date'],'party'=>$x['party'],'gstin'=>$x['customer_gstin'],'place_of_supply'=>$x['customer_state'],'taxable'=>0.0,'igst'=>0.0,'cgst'=>0.0,'sgst'=>0.0,'total_tax'=>0.0,'total'=>(float)$x['grand_total']];}
   $sq->close();
   if($saleMeta){
    $ids=implode(',',array_map('intval',array_keys($saleMeta)));
    $iq=$db->prepare("SELECT sale_id,line_total,gst_percent FROM bk_sale_items WHERE sale_id IN ($ids)");
    if(!$iq)throw new RuntimeException('GSTR sales item query could not be prepared.');
    $iq->execute();$ir=$iq->get_result();
    while($it=$ir->fetch_assoc()){
     $id=(int)$it['sale_id'];if(!isset($outward[$id]))continue;
     $line=(float)$it['line_total'];$rate=(float)$it['gst_percent'];$tax=$rate>0?$line*$rate/(100+$rate):0.0;$base=$line-$tax;
     $meta=$saleMeta[$id];$intra=$stateMatchGstr((string)$meta['recipient_gstin'],(string)$meta['recipient_state'],(string)$meta['customer_gstin'],(string)$meta['customer_state']);
     $outward[$id]['taxable']+=$base;$outward[$id]['total_tax']+=$tax;
     if($intra===true){$outward[$id]['cgst']+=$tax/2;$outward[$id]['sgst']+=$tax/2;}elseif($intra===false){$outward[$id]['igst']+=$tax;}
    }
    $iq->close();
   }
   $pq=$db->prepare("SELECT p.id,p.invoice_no,p.invoice_date,p.grand_total,COALESCE(sp.supplier_name,'Supplier') party,COALESCE(sp.gstin,'') gstin,COALESCE(sp.state,'') party_state,COALESCE(br.gstin,b.gstin,'') recipient_gstin,COALESCE(br.state,'') recipient_state FROM bk_purchases p LEFT JOIN bk_suppliers sp ON sp.id=p.supplier_id AND sp.user_id=p.user_id AND sp.business_id=p.business_id AND sp.branch_id=p.branch_id LEFT JOIN bk_branches br ON br.id=p.branch_id AND br.user_id=p.user_id AND br.business_id=p.business_id LEFT JOIN bk_businesses b ON b.id=p.business_id AND b.user_id=p.user_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND p.invoice_date BETWEEN ? AND ? ORDER BY p.invoice_date DESC,p.id DESC");
   if(!$pq)throw new RuntimeException('GSTR purchase query could not be prepared.');
   $pq->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$pq->execute();$pr=$pq->get_result();$purchaseMeta=[];
   while($x=$pr->fetch_assoc()){$id=(int)$x['id'];$purchaseMeta[$id]=$x;$inward[$id]=['invoice_no'=>$x['invoice_no'],'invoice_date'=>$x['invoice_date'],'party'=>$x['party'],'gstin'=>$x['gstin'],'taxable'=>0.0,'igst'=>0.0,'cgst'=>0.0,'sgst'=>0.0,'total_tax'=>0.0,'total'=>(float)$x['grand_total'],'portal_status'=>'Portal 2B not imported'];}
   $pq->close();
   if($purchaseMeta){
    $ids=implode(',',array_map('intval',array_keys($purchaseMeta)));
    $iq=$db->prepare("SELECT purchase_id,qty,purchase_rate,gst_percent FROM bk_purchase_items WHERE purchase_id IN ($ids)");
    if(!$iq)throw new RuntimeException('GSTR purchase item query could not be prepared.');
    $iq->execute();$ir=$iq->get_result();
    while($it=$ir->fetch_assoc()){
     $id=(int)$it['purchase_id'];if(!isset($inward[$id]))continue;
     $base=(float)$it['qty']*(float)$it['purchase_rate'];$tax=$base*(float)$it['gst_percent']/100;$meta=$purchaseMeta[$id];$intra=$stateMatchGstr((string)$meta['recipient_gstin'],(string)$meta['recipient_state'],(string)$meta['gstin'],(string)$meta['party_state']);
     $inward[$id]['taxable']+=$base;$inward[$id]['total_tax']+=$tax;
     if($intra===true){$inward[$id]['cgst']+=$tax/2;$inward[$id]['sgst']+=$tax/2;}elseif($intra===false){$inward[$id]['igst']+=$tax;}
    }
    $iq->close();
   }
   if($type==='gstr1'){
    $rows=array_values($outward);
    $columns=['doc_type'=>'Supply Type','invoice_no'=>'Invoice No.','invoice_date'=>'Date','party'=>'Recipient','gstin'=>'Recipient GSTIN','place_of_supply'=>'Place of Supply','taxable'=>'Taxable Value','igst'=>'IGST','cgst'=>'CGST','sgst'=>'SGST','total_tax'=>'Tax Amount','total'=>'Invoice Value'];
    $reportNotice='Book-based outward supply working report. Credit/debit notes, amendments, advances, exports and HSN summary are not included; verify against GST portal before filing.';
   }elseif($type==='gstr2b'){
    $rows=array_values($inward);
    $columns=['invoice_no'=>'Supplier Invoice No.','invoice_date'=>'Date','party'=>'Supplier','gstin'=>'Supplier GSTIN','taxable'=>'Taxable Value','igst'=>'IGST','cgst'=>'CGST','sgst'=>'SGST','total_tax'=>'GST Amount','total'=>'Invoice Value','portal_status'=>'2B Match Status'];
    $reportNotice='This is your purchase-register working list, not the official auto-drafted GSTR-2B. Download GSTR-2B from GST portal and verify supplier-reported invoices and ITC eligibility; portal matching is not available yet.';
   }else{
    $sumOut=['taxable'=>0.0,'igst'=>0.0,'cgst'=>0.0,'sgst'=>0.0,'total_tax'=>0.0];$sumIn=$sumOut;
    foreach($outward as $x)foreach($sumOut as $k=>$v)$sumOut[$k]+=(float)$x[$k];
    foreach($inward as $x)foreach($sumIn as $k=>$v)$sumIn[$k]+=(float)$x[$k];
    $rows=[
     ['particulars'=>'3.1(a) Taxable outward supplies','taxable'=>$sumOut['taxable'],'igst'=>$sumOut['igst'],'cgst'=>$sumOut['cgst'],'sgst'=>$sumOut['sgst'],'total_tax'=>$sumOut['total_tax']],
     ['particulars'=>'4(A) Purchase GST per books (provisional ITC)','taxable'=>$sumIn['taxable'],'igst'=>$sumIn['igst'],'cgst'=>$sumIn['cgst'],'sgst'=>$sumIn['sgst'],'total_tax'=>$sumIn['total_tax']],
     ['particulars'=>'Estimated balance before reversals / RCM / other adjustments','taxable'=>0.0,'igst'=>$sumOut['igst']-$sumIn['igst'],'cgst'=>$sumOut['cgst']-$sumIn['cgst'],'sgst'=>$sumOut['sgst']-$sumIn['sgst'],'total_tax'=>$sumOut['total_tax']-$sumIn['total_tax']]
    ];
    $columns=['particulars'=>'GSTR-3B Section / Particulars','taxable'=>'Taxable Value','igst'=>'IGST','cgst'=>'CGST','sgst'=>'SGST','total_tax'=>'Tax Amount'];
    $reportNotice='Indicative working summary only. Purchase GST is not automatically eligible ITC. Verify GSTR-2B, reversals, blocked credits, reverse charge, exempt/nil supplies and other adjustments before filing.';
   }
   foreach($rows as $x){$total+=(float)($x['total_tax']??0);$secondaryTotal+=(float)($x['taxable']??0);$footerTotal+=(float)($x['total']??0);}
   $count=count($rows);
  } catch (Throwable $gstrError) {
   error_log('BillKendra GSTR report error: '.$gstrError->getMessage().' in '.$gstrError->getFile().':'.$gstrError->getLine());
   $error='GST return report could not be loaded. Please verify the selected date range and try again. If the issue continues, contact support.';
   $rows=[];$columns=[];$total=0.0;$secondaryTotal=0.0;$footerTotal=0.0;$count=0;
  }
  }elseif($type==='gst'){
  // Initialise every GST metric before queries so the error fallback can render safely.
  $salesDocs=0;$salesTaxable=0.0;$salesGst=0.0;$salesTotal=0.0;$salesCgst=0.0;$salesSgst=0.0;$salesIgst=0.0;$salesPending=0.0;
  $purchaseDocs=0;$purchaseTaxable=0.0;$purchaseGst=0.0;$purchaseTotal=0.0;
  $gstBuckets=[];
  try {
  $stateMatch=static function(string $partyGstin,string $partyState,string $recipientGstin,string $recipientState): ?bool {
   $partyCode=preg_match('/^([0-9]{2})/',$partyGstin,$m)?$m[1]:'';
   $recipientCode=preg_match('/^([0-9]{2})/',$recipientGstin,$m)?$m[1]:'';
   if($partyCode!==''&&$recipientCode!=='')return $partyCode===$recipientCode;
   $partyState=strtolower(trim($partyState));$recipientState=strtolower(trim($recipientState));
   if($partyState!==''&&$recipientState!=='')return $partyState===$recipientState;
   return null;
  };
  $sq=$db->prepare("SELECT s.id,s.subtotal,s.grand_total,s.customer_state,s.customer_gstin,COALESCE(br.gstin,b.gstin,'') recipient_gstin,COALESCE(br.state,'') recipient_state FROM bk_sales s LEFT JOIN bk_branches br ON br.id=s.branch_id AND br.user_id=s.user_id AND br.business_id=s.business_id LEFT JOIN bk_businesses b ON b.id=s.business_id AND b.user_id=s.user_id WHERE s.user_id=? AND s.business_id=? AND s.branch_id=? AND s.invoice_date BETWEEN ? AND ?");
  $sq->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$sq->execute();$sr=$sq->get_result();
  $saleIds=[];$saleMeta=[];
  while($x=$sr->fetch_assoc()){$saleIds[]=(int)$x['id'];$saleMeta[(int)$x['id']]=$x;}
  $sq->close();
  if($saleIds){
   $idList=implode(',',array_map('intval',$saleIds));
   $iq=$db->prepare("SELECT sale_id,qty,sale_rate,gst_percent,discount_percent,line_total FROM bk_sale_items WHERE sale_id IN ($idList)");
   if($iq){$iq->execute();$ir=$iq->get_result();while($it=$ir->fetch_assoc()){
    $sid=(int)$it['sale_id'];$meta=$saleMeta[$sid]??[];$rate=(float)$it['gst_percent'];$line=(float)$it['line_total'];
    $gst=$rate>0?$line*$rate/(100+$rate):0.0;$taxable=$line-$gst;
    $salesTaxable+=$taxable;$salesGst+=$gst;
    $intra=$stateMatch((string)($meta['recipient_gstin']??''),(string)($meta['recipient_state']??''),(string)($meta['customer_gstin']??''),(string)($meta['customer_state']??''));
    if($intra===true){$salesCgst+=$gst/2;$salesSgst+=$gst/2;}elseif($intra===false){$salesIgst+=$gst;}else{$salesPending+=$gst;}
   }$iq->close();}
  }
  $salesDocs=count($saleIds);
  $sq=$db->prepare("SELECT COALESCE(SUM(grand_total),0) total FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date BETWEEN ? AND ?");
  $sq->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$sq->execute();$salesTotal=(float)($sq->get_result()->fetch_assoc()['total']??0);$sq->close();
  $pq=$db->prepare("SELECT p.id,p.subtotal,p.grand_total,s.gstin party_gstin,s.state party_state,COALESCE(br.gstin,b.gstin,'') recipient_gstin,COALESCE(br.state,'') recipient_state FROM bk_purchases p LEFT JOIN bk_suppliers s ON s.id=p.supplier_id AND s.user_id=p.user_id AND s.business_id=p.business_id AND s.branch_id=p.branch_id LEFT JOIN bk_branches br ON br.id=p.branch_id AND br.user_id=p.user_id AND br.business_id=p.business_id LEFT JOIN bk_businesses b ON b.id=p.business_id AND b.user_id=p.user_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND p.invoice_date BETWEEN ? AND ?");
  $pq->bind_param('iiiss',$uid,$businessId,$branchId,$from,$to);$pq->execute();$pr=$pq->get_result();$purchaseMeta=[];while($x=$pr->fetch_assoc()){$purchaseMeta[(int)$x['id']]=$x;$purchaseDocs++;$purchaseTaxable+=(float)$x['subtotal'];$purchaseTotal+=(float)$x['grand_total'];}$pq->close();
  if($purchaseMeta){
   $pids=implode(',',array_map('intval',array_keys($purchaseMeta)));
   $iq=$db->prepare("SELECT purchase_id,qty,purchase_rate,gst_percent FROM bk_purchase_items WHERE purchase_id IN ($pids)");
   if($iq){$iq->execute();$ir=$iq->get_result();while($it=$ir->fetch_assoc()){
    $pid=(int)$it['purchase_id'];$meta=$purchaseMeta[$pid]??[];$base=(float)$it['qty']*(float)$it['purchase_rate'];$gst=$base*(float)$it['gst_percent']/100;$purchaseGst+=$gst;
    $intra=$stateMatch((string)($meta['recipient_gstin']??''),(string)($meta['recipient_state']??''),(string)($meta['party_gstin']??''),(string)($meta['party_state']??''));
    if($intra===true){$purchaseCgstTotal+=$gst/2;$purchaseSgstTotal+=$gst/2;}elseif($intra===false){$purchaseIgstTotal+=$gst;}else{$purchasePendingTotal+=$gst;}
   }$iq->close();}
  }
  $rows=[
   ['source'=>'Sales','documents'=>$salesDocs,'taxable'=>$salesTaxable,'cgst'=>$salesCgst,'sgst'=>$salesSgst,'igst'=>$salesIgst,'pending_gst'=>$salesPending,'gst'=>$salesGst,'total'=>$salesTotal],
   ['source'=>'Purchase','documents'=>$purchaseDocs,'taxable'=>$purchaseTaxable,'cgst'=>$purchaseCgstTotal,'sgst'=>$purchaseSgstTotal,'igst'=>$purchaseIgstTotal,'pending_gst'=>$purchasePendingTotal,'gst'=>$purchaseGst,'total'=>$purchaseTotal]
  ];
  $columns=['source'=>'Type','documents'=>'Documents','taxable'=>'Taxable Value','cgst'=>'CGST','sgst'=>'SGST','igst'=>'IGST','pending_gst'=>'GST Pending','gst'=>'GST Amount','total'=>'Invoice Total'];
  $total=$salesGst+$purchaseGst;$secondaryTotal=$salesTaxable+$purchaseTaxable;$footerTotal=$salesTotal+$purchaseTotal;$count=$salesDocs+$purchaseDocs;
  } catch (Throwable $gstError) {
   error_log('BillKendra GST Summary error: '.$gstError->getMessage().' in '.$gstError->getFile().':'.$gstError->getLine());
   $error='GST Summary could not be loaded. Please check the selected date range and try again. If the issue continues, contact support.';
   $rows=[];$columns=[];$total=0.0;$secondaryTotal=0.0;$footerTotal=0.0;$count=0;
   $salesCgst=$salesSgst=$salesIgst=$salesPending=0.0;
   $purchaseCgstTotal=$purchaseSgstTotal=$purchaseIgstTotal=$purchasePendingTotal=0.0;
  }
 }elseif(in_array($type,['parties','customer-ledger','supplier-ledger'],true)){
  $sql="SELECT 'Customer' party_type,x.party_name,x.party_mobile,COUNT(*) documents,SUM(x.billed) billed,SUM(x.returned) returned,SUM(x.billed)-SUM(x.returned) net FROM (
    SELECT s.id,COALESCE(NULLIF(TRIM(s.customer_name),''),'Cash Customer') party_name,COALESCE(NULLIF(TRIM(s.customer_phone),''),'') party_mobile,s.grand_total billed,COALESCE((SELECT SUM(sr.grand_total) FROM bk_sale_returns sr WHERE sr.sale_id=s.id AND sr.return_date BETWEEN ? AND ?),0) returned
    FROM bk_sales s WHERE s.user_id=? AND s.business_id=? AND s.branch_id=? AND s.invoice_date BETWEEN ? AND ?
  ) x GROUP BY x.party_name,x.party_mobile
  UNION ALL
  SELECT 'Supplier',y.party_name,y.party_mobile,COUNT(*),SUM(y.billed),SUM(y.returned),SUM(y.billed)-SUM(y.returned) FROM (
    SELECT p.id,sp.id supplier_id,sp.supplier_name party_name,COALESCE(NULLIF(TRIM(sp.phone),''),'') party_mobile,p.grand_total billed,COALESCE((SELECT SUM(pr.grand_total) FROM bk_purchase_returns pr WHERE pr.purchase_id=p.id AND pr.return_date BETWEEN ? AND ?),0) returned
    FROM bk_purchases p JOIN bk_suppliers sp ON sp.id=p.supplier_id AND sp.user_id=p.user_id AND sp.business_id=p.business_id AND sp.branch_id=p.branch_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND p.invoice_date BETWEEN ? AND ?
  ) y GROUP BY y.supplier_id,y.party_name,y.party_mobile ORDER BY party_type,party_name";
  $q=$db->prepare($sql);$q->bind_param('ssiiissssiiiss',$from,$to,$uid,$businessId,$branchId,$from,$to,$from,$to,$uid,$businessId,$branchId,$from,$to);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;$q->close();
  if($type==='customer-ledger')$rows=array_values(array_filter($rows,static fn($x)=>$x['party_type']==='Customer'));
  elseif($type==='supplier-ledger')$rows=array_values(array_filter($rows,static fn($x)=>$x['party_type']==='Supplier'));
  $columns=['party_type'=>'Party Type','party_name'=>'Party Name','party_mobile'=>'Mobile Number','documents'=>'Bills','billed'=>'Billed','returned'=>'Returns','net'=>'Net'];foreach($rows as $x)$total+=(float)$x['net'];
 }elseif($type==='daybook'){
  $sql="SELECT * FROM (
   SELECT 'Sale' entry_type,s.invoice_no reference_no,s.invoice_date entry_date,COALESCE(NULLIF(s.customer_name,''),'Cash Customer') party,s.grand_total amount FROM bk_sales s WHERE s.user_id=? AND s.business_id=? AND s.branch_id=? AND s.invoice_date BETWEEN ? AND ?
   UNION ALL
   SELECT 'Purchase',p.invoice_no,p.invoice_date,sp.supplier_name,p.grand_total FROM bk_purchases p LEFT JOIN bk_suppliers sp ON sp.id=p.supplier_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? AND p.invoice_date BETWEEN ? AND ?
   UNION ALL
   SELECT 'Sale Return',sr.return_no,sr.return_date,COALESCE(NULLIF(s.customer_name,''),'Cash Customer'),-sr.grand_total FROM bk_sale_returns sr JOIN bk_sales s ON s.id=sr.sale_id WHERE sr.user_id=? AND sr.business_id=? AND sr.branch_id=? AND sr.return_date BETWEEN ? AND ?
   UNION ALL
   SELECT 'Purchase Return',pr.return_no,pr.return_date,sp.supplier_name,-pr.grand_total FROM bk_purchase_returns pr JOIN bk_suppliers sp ON sp.id=pr.supplier_id WHERE pr.user_id=? AND pr.business_id=? AND pr.branch_id=? AND pr.return_date BETWEEN ? AND ?
   UNION ALL
   SELECT 'Expense',COALESCE(e.reference_no,''),e.expense_date,e.expense_title,-e.amount FROM bk_expenses e WHERE e.user_id=? AND e.business_id=? AND e.branch_id=? AND e.expense_date BETWEEN ? AND ?
  ) book ORDER BY entry_date DESC,reference_no DESC";
  $q=$db->prepare($sql);$q->bind_param('iiissiiissiiissiiissiiiss',$uid,$businessId,$branchId,$from,$to,$uid,$businessId,$branchId,$from,$to,$uid,$businessId,$branchId,$from,$to,$uid,$businessId,$branchId,$from,$to,$uid,$businessId,$branchId,$from,$to);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;$q->close();
  $columns=['entry_date'=>'Date','entry_type'=>'Type','reference_no'=>'Reference','party'=>'Party / Details','amount'=>'Amount'];foreach($rows as $x)$total+=(float)$x['amount'];
 }
 $count=count($rows);if(!in_array($type,['gst','gstr1','gstr2b','gstr3b'],true))$footerTotal=$total;
}else{$error='Please add a branch before opening reports.';}
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Business Reports | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
/* Spreadsheet-style Sales Register */
<?php if(($type??'')==='sales'):?>
.tablewrap{width:100%;overflow:auto!important;border:1px solid #cfd8d1;border-radius:5px;background:#fff}
.tablewrap table{width:max-content!important;min-width:100%!important;table-layout:auto!important;border-collapse:separate!important;border-spacing:0!important}
.tablewrap th,.tablewrap td{white-space:nowrap!important;overflow:visible!important;overflow-wrap:normal!important;padding:8px 10px!important;border-right:1px solid #e0e6e1!important;border-bottom:1px solid #e0e6e1!important;font-size:11px!important}
.tablewrap thead th{position:sticky;top:0;z-index:2;background:#eaf1ec!important;color:#33483a!important;font-weight:750!important;border-top:1px solid #d5ded7!important}
.tablewrap tbody tr:nth-child(even){background:#fafcfb}
.tablewrap tbody tr:hover td{background:#f1f7f2!important}
.tablewrap tfoot th{background:#e5eee7!important;font-weight:800!important;position:sticky;bottom:0}
.tablewrap td.num,.tablewrap th.num{text-align:right!important;font-variant-numeric:tabular-nums}
@media(max-width:760px){.tablewrap{overflow-x:auto!important;overflow-y:visible!important}.tablewrap table{min-width:max-content!important}.tablewrap th,.tablewrap td{padding:8px!important}}
@media print{.tablewrap{overflow:visible!important;border:0!important}.tablewrap table{width:100%!important;min-width:0!important;table-layout:auto!important}.tablewrap th,.tablewrap td{font-size:7px!important;padding:4px!important;white-space:normal!important}.tablewrap thead th{position:static!important}}
<?php endif;?>
<?php if(($type??'')==='gst'):?>
.head{background:#fff;border:1px solid #dce6de;border-left:4px solid #176b4b;border-radius:8px;padding:16px 18px;margin-bottom:14px}
.head h1{font-size:23px;font-weight:800;letter-spacing:-.4px;color:#20372a}
.panel{border-color:#dce6de;box-shadow:0 3px 12px #19332609}
.filters{grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}
.cards{grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:10px 0}
.metric{border:1px solid #dce6de;border-radius:6px;box-shadow:0 1px 4px #19332608;min-height:64px;padding:9px 11px;gap:3px}
.metric span{font-size:11px;font-weight:700;color:#718078;line-height:1.2}
.metric strong{font-size:16px;font-weight:800;color:#20372a;font-variant-numeric:tabular-nums;line-height:1.25}
.metric.tax-cgst{border-top:3px solid #3985c6}.metric.tax-sgst{border-top:3px solid #2f9869}.metric.tax-igst{border-top:3px solid #d49a42}.metric.tax-pending{border-top:3px solid #b45c45}
#reportPrintArea .tablewrap{border:1px solid #d5e0d7;border-radius:7px;overflow:auto!important}
#reportPrintArea table{min-width:900px;border-collapse:separate;border-spacing:0}
#reportPrintArea thead th{background:#eaf2ec;color:#344a3b;font-weight:800;border-bottom:1px solid #d4dfd6}
#reportPrintArea tbody td{font-variant-numeric:tabular-nums}
#reportPrintArea tbody tr:nth-child(even){background:#f8fbf8}
#reportPrintArea tbody tr:hover td{background:#eff6f0}
#reportPrintArea tfoot th{background:#e5eee7;color:#263d2e;font-weight:800}
@media(max-width:900px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.cards,.filters{grid-template-columns:1fr}.head h1{font-size:19px}}
<?php endif;?>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px system-ui,Arial}.top{background:#172b25;color:#fff;padding:15px 22px;display:flex;align-items:center;justify-content:space-between}.top a{color:#fff;text-decoration:none;font-weight:700}.wrap{padding:20px;max-width:1600px;margin:auto}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}.head h1{font-size:22px;margin:0 0 4px}.muted{color:#7a867e;font-size:11px}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:16px;margin-bottom:14px}.filters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;align-items:end}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:6px}.field select,.field input{width:100%;border:1px solid #dce4dd;border-radius:5px;padding:10px;background:#fff;color:#243129}.btn{border:0;border-radius:5px;padding:10px 14px;background:#176b4b;color:#fff;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;cursor:pointer}.tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 14px}.tabs a{background:#eaf0eb;color:#526057;padding:9px 12px;text-decoration:none;border-radius:5px;font-size:11px;font-weight:700}.tabs a.active{background:#176b4b;color:#fff}.cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:14px}.metric{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:14px}.metric span{font-size:11px;color:#7a867e}.metric strong{display:block;font-size:20px;margin-top:5px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{padding:10px 11px;border-bottom:1px solid #edf1ed;text-align:left;font-size:11px}th{background:#f8faf8;color:#758178;white-space:nowrap}td.num{text-align:right;font-variant-numeric:tabular-nums}.empty{text-align:center;color:#89948d;padding:32px}.error{background:#fff1ef;color:#a33e35;padding:10px;border-radius:5px;margin-bottom:12px} .sale-detail-row>td{padding:9px 12px 13px!important;background:#f6faf7!important;border-bottom:2px solid #dce9df!important}.sale-detail-heading{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 8px;color:#245b3d;font-size:11px}.sale-detail-heading span{font-size:10px;color:#718176}.sale-products-wrap{overflow-x:auto!important;max-width:100%!important;margin:0;border:1px solid #dce8df;border-radius:6px}.sale-products-table{min-width:1450px!important;width:100%!important;table-layout:auto!important}.sale-products-table th,.sale-products-table td{white-space:nowrap!important;padding:7px 8px!important}.sale-products-table th{background:#eaf3ed!important}.sale-products-table td{background:#fff!important}@media print{.sale-detail-row{break-inside:avoid}.sale-products-wrap{overflow:visible!important}.sale-products-table{min-width:0!important;font-size:8px!important}.sale-products-table th,.sale-products-table td{padding:4px!important}}.sale-products{min-width:180px}.sale-products summary{cursor:pointer;color:#176b4b;font-weight:750;white-space:nowrap}.sale-products-wrap{overflow:auto;max-width:min(1100px,75vw);margin-top:8px;border:1px solid #e1e8e2;border-radius:6px}.sale-products-table{min-width:1150px!important;font-size:10px}.sale-products-table th,.sale-products-table td{white-space:nowrap!important;padding:7px 8px!important}.sale-products-table th{background:#edf4ef}.sale-products-table td{background:#fff}@media(max-width:760px){.wrap{padding:12px}.filters{grid-template-columns:1fr 1fr}.cards{grid-template-columns:1fr}.top{padding:13px}}@media(max-width:480px){.filters{grid-template-columns:1fr}.tabs{display:grid;grid-template-columns:1fr 1fr}.tabs a{text-align:center}}
/* Keep all Customer Ledger columns visible without horizontal clipping */
.tablewrap{width:100%;overflow-x:visible!important}
.tablewrap table{width:100%!important;min-width:0!important;table-layout:fixed}
.tablewrap th,.tablewrap td{white-space:normal!important;overflow-wrap:anywhere}
@media(min-width:761px){
 .tablewrap th,.tablewrap td{padding:10px 8px;font-size:11px}
}
@media(max-width:760px){
 .tablewrap{overflow:visible!important}
 .tablewrap table.bk-mobile-cards{min-width:0!important}
 .tablewrap table.bk-mobile-cards tfoot{display:block!important;width:100%!important;margin-top:10px!important}
 .tablewrap table.bk-mobile-cards tfoot tr{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;width:100%!important;padding:12px!important;background:#edf5ef!important;border:1px solid #d7e5d9!important;border-radius:8px!important}
 .tablewrap table.bk-mobile-cards tfoot th{display:block!important;width:auto!important;padding:0!important;border:0!important;background:transparent!important;font-weight:800!important;white-space:normal!important}
 .tablewrap table.bk-mobile-cards tfoot th:last-child{text-align:right!important;white-space:nowrap!important}
}

.report-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.col-settings-backdrop{position:fixed;inset:0;background:rgba(12,25,18,.48);z-index:9998;display:flex;justify-content:flex-end;visibility:hidden;opacity:0;pointer-events:none;transition:opacity .22s ease,visibility .22s ease}
.col-settings-backdrop.open{visibility:visible;opacity:1;pointer-events:auto}
.col-settings{width:min(440px,92vw);height:100%;max-height:100%;overflow:auto;background:#fff;padding:18px;box-shadow:-14px 0 45px rgba(0,0,0,.22);transform:translateX(105%);transition:transform .28s ease;display:flex;flex-direction:column}
.col-settings-backdrop.open .col-settings{transform:translateX(0)}
.col-settings-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px;position:sticky;top:-18px;background:#fff;padding:4px 0 12px;z-index:2;border-bottom:1px solid #e7ece8}
.col-settings-head h2{font-size:17px;margin:0}
.col-settings-tools{display:flex;gap:7px;flex-wrap:wrap;margin:10px 0}
.col-settings-tools button{border:1px solid #dce5de;background:#f5f8f5;border-radius:5px;padding:7px 10px;font-size:11px;font-weight:700;cursor:pointer}
.col-settings-summary{font-size:11px;color:#718176;margin:2px 0 8px}
.col-settings-list{display:flex;flex-direction:column;gap:6px;margin:8px 0 16px;overflow:auto;flex:1}
.col-setting-item{display:flex;align-items:center;gap:8px;border:1px solid #e3e9e4;border-radius:6px;padding:8px;background:#fff}
.col-setting-item label{flex:1;font-size:12px;font-weight:650;cursor:pointer}
.col-setting-item input[type="checkbox"]{width:16px;height:16px;accent-color:#176b4b;flex:0 0 auto}
.col-setting-item .col-setting-name{flex:1;min-width:80px;width:100%;border:1px solid #dce5de;border-radius:5px;padding:7px 8px;font-size:12px;color:#243129;background:#fff}
.col-setting-item button{min-width:30px;border:1px solid #dce5de;background:#f7faf7;border-radius:4px;padding:5px 7px;cursor:pointer}
.col-setting-item button:disabled{opacity:.35;cursor:not-allowed}
.col-settings-foot{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;position:sticky;bottom:-18px;background:#fff;padding:12px 0 4px;border-top:1px solid #e7ece8}
.col-settings-foot button{border:0;border-radius:5px;padding:10px 13px;font-weight:700;cursor:pointer}
.col-settings-foot .save{background:#176b4b;color:#fff}.col-settings-foot .reset{background:#edf2ee;color:#34463a}
@media(max-width:480px){.col-settings{width:100vw;padding:14px}}
.report-output-heading{display:none}
@media print{
 @page{size:landscape;margin:8mm}
 .report-output-heading{display:block!important;margin:0 0 10px!important;color:#000!important}
 .report-output-heading h2{font-size:16px!important;margin:0 0 3px!important}
 .report-output-heading div{font-size:10px!important;color:#333!important}
 html,body{background:#fff!important;color:#000!important;margin:0!important;padding:0!important}
 body *{visibility:hidden!important}
 #reportPrintArea,#reportPrintArea *{visibility:visible!important}
 .print-report-heading{display:none!important}
 #reportPrintArea{position:absolute!important;left:0!important;top:0!important;width:100%!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#fff!important}
 #reportPrintArea .tablewrap{overflow:visible!important;width:100%!important;border:0!important}
 #reportPrintArea table{width:100%!important;min-width:0!important;table-layout:auto!important;border-collapse:collapse!important}
 #reportPrintArea thead{display:table-header-group!important}
 #reportPrintArea tfoot{display:table-row-group!important}
 #reportPrintArea th,#reportPrintArea td{font-size:6pt!important;padding:3px 4px!important;white-space:normal!important;overflow-wrap:anywhere!important;color:#000!important;border:1px solid #999!important}
 #reportPrintArea th{background:#eee!important}
 #reportPrintArea tr{break-inside:avoid!important;page-break-inside:avoid!important}
 .col-settings-backdrop,.report-actions{display:none!important}
}

/* Sales Report — isolated Classic Sky Blue layout */

body.report-sales{background:#dceefa!important}
body.report-sales .top{background:#d9efff!important;color:#17394d!important;border-bottom:1px solid #9fc6dc!important}
body.report-sales .top a{color:#17394d!important}
body.report-sales .wrap{background:transparent!important}
body.report-sales .panel,body.report-sales .metric{background:#fff!important}
body.report-sales .tabs a{background:#c7e7fa!important;color:#17415a!important;border:1px solid #a9d3e9!important;border-radius:3px!important}
body.report-sales .tabs a.active{background:#8ed0f3!important;color:#12384e!important}
body.report-sales .report-output-heading{background:#eaf6ff!important}

body.report-sales{background:#eaf3f9!important;color:#202a33!important;font-family:Tahoma,Arial,sans-serif!important;font-size:13px!important}
body.report-sales .wrap{width:100%!important;max-width:none!important;padding:12px 16px!important}
body.report-sales .head{margin:0 0 10px!important;align-items:center!important}
body.report-sales .head h1{font-size:21px!important;font-weight:700!important;color:#172b3a!important}
body.report-sales .panel,body.report-sales .metric{background:#fff!important;border:1px solid #b9cbd8!important;border-radius:3px!important;box-shadow:none!important}
body.report-sales .panel{padding:12px!important;margin-bottom:10px!important}
body.report-sales .filters{grid-template-columns:1.2fr 1fr 1fr 1fr auto!important;gap:9px!important;align-items:end!important}
body.report-sales .field label{font-size:12px!important;color:#263746!important;margin-bottom:4px!important}
body.report-sales .field select,body.report-sales .field input{height:34px!important;padding:5px 8px!important;border:1px solid #aebfcb!important;border-radius:2px!important;font:13px Tahoma,Arial,sans-serif!important}
body.report-sales .btn{min-height:30px!important;padding:6px 11px!important;border:1px solid #168ac0!important;border-radius:3px!important;background:#d9f0ff!important;color:#12384e!important;font-size:11px!important;font-weight:700!important;box-shadow:none!important}
body.report-sales .btn:hover{background:#bfe6fb!important}
body.report-sales .btn i{color:#111!important}
body.report-sales .report-actions{gap:6px!important}
body.report-sales .cards{grid-template-columns:repeat(auto-fit,minmax(145px,1fr))!important;gap:8px!important;margin:0 0 10px!important}
body.report-sales .metric{padding:10px 12px!important}
body.report-sales .metric span{font-size:11px!important;color:#536575!important}
body.report-sales .metric strong{font-size:17px!important;margin-top:4px!important;color:#172b3a!important}
body.report-sales #reportPrintArea{padding:10px!important}
body.report-sales #reportPrintArea .tablewrap{width:100%!important;max-width:100%!important;overflow:auto!important;border:1px solid #9fb4c2!important;border-radius:2px!important;background:#fff!important}
body.report-sales #reportPrintArea table{width:max-content!important;min-width:100%!important;table-layout:auto!important;border-collapse:collapse!important}
body.report-sales #reportPrintArea th,body.report-sales #reportPrintArea td{min-width:90px!important;padding:8px 10px!important;border:1px solid #d4dfe6!important;font-size:12px!important;white-space:nowrap!important;overflow-wrap:normal!important;color:#202a33!important}
body.report-sales #reportPrintArea thead th{position:sticky!important;top:0!important;z-index:3!important;background:#dff1fc!important;color:#17394d!important;font-weight:700!important}
body.report-sales #reportPrintArea tbody tr:nth-child(even) td{background:#f5faff!important}
body.report-sales #reportPrintArea tbody tr:hover td{background:#eaf6ff!important}
body.report-sales #reportPrintArea td.num,body.report-sales #reportPrintArea th.num{text-align:right!important;font-variant-numeric:tabular-nums!important}
body.report-sales #reportPrintArea tfoot th{background:#dceefa!important;font-weight:800!important}
body.report-sales .muted{font-size:11px!important;color:#526879!important}
@media(max-width:760px){
 body.report-sales .wrap{padding:9px!important}
 body.report-sales .filters{grid-template-columns:1fr 1fr!important}
 body.report-sales .filters>div:last-child{grid-column:1/-1}
 body.report-sales .filters .btn{width:100%!important}
 body.report-sales .cards{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 body.report-sales #reportPrintArea .tablewrap{overflow-x:auto!important}
}
@media(max-width:420px){body.report-sales .filters{grid-template-columns:1fr!important}body.report-sales .cards{grid-template-columns:1fr 1fr!important}}
@media print{
 body.report-sales{background:#fff!important}
 body.report-sales #reportPrintArea .tablewrap{overflow:visible!important}
 body.report-sales #reportPrintArea table{width:100%!important;min-width:0!important}
 body.report-sales #reportPrintArea th,body.report-sales #reportPrintArea td{font-size:8px!important;padding:4px!important;white-space:normal!important}
 body.report-sales #reportPrintArea thead th{position:static!important}
}

/* GST Summary — classic C# desktop software layout */
body.report-gst,body.report-gstr1,body.report-gstr2b,body.report-gstr3b{background:#eaf3f9!important;color:#202a33!important;font-family:Tahoma,Arial,sans-serif!important;font-size:13px!important}
body.report-gst .top{background:#d9efff!important;color:#17394d!important;border-bottom:1px solid #9fc6dc!important}
body.report-gst .top a{color:#17394d!important}
body.report-gst .wrap{width:100%!important;max-width:none!important;padding:12px 16px!important}
body.report-gst .head{margin:0 0 10px!important;padding:10px 12px!important;background:#dceefa!important;border:1px solid #a9c8dc!important;border-left:3px solid #168ac0!important;border-radius:3px!important}
body.report-gst .head h1{font-size:21px!important;font-weight:700!important;color:#172b3a!important;letter-spacing:0!important}
body.report-gst .panel{background:#fff!important;border:1px solid #b9cbd8!important;border-radius:3px!important;box-shadow:none!important;padding:12px!important;margin-bottom:10px!important}
body.report-gst .filters{grid-template-columns:1.2fr 1fr 1fr 1fr auto!important;gap:9px!important;align-items:end!important}
body.report-gst .field label{font-size:12px!important;color:#263746!important;margin-bottom:4px!important}
body.report-gst .field select,body.report-gst .field input{height:34px!important;padding:5px 8px!important;border:1px solid #aebfcb!important;border-radius:2px!important;font:13px Tahoma,Arial,sans-serif!important}
body.report-gst .btn{min-height:30px!important;padding:6px 11px!important;border:1px solid #168ac0!important;border-radius:3px!important;background:#d9f0ff!important;color:#12384e!important;font-size:11px!important;font-weight:700!important;box-shadow:none!important}
body.report-gst .btn:hover{background:#bfe6fb!important}
body.report-gst .btn i{color:#111!important}
body.report-gst #reportPrintArea{padding:10px!important}
body.report-gst #reportPrintArea .report-output-heading{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;margin:0 0 9px!important;color:#263746!important}
body.report-gst #reportPrintArea .report-output-heading h2{font-size:15px!important;margin:0!important;color:#172b3a!important}
body.report-gst #reportPrintArea .report-output-heading div{font-size:11px!important;color:#526879!important}
body.report-gst #reportPrintArea .tablewrap{width:100%!important;max-width:100%!important;overflow:auto!important;border:1px solid #9fb4c2!important;border-radius:2px!important;background:#fff!important}
body.report-gst #reportPrintArea table{width:max-content!important;min-width:100%!important;table-layout:auto!important;border-collapse:collapse!important}
body.report-gst #reportPrintArea th,body.report-gst #reportPrintArea td{padding:8px 10px!important;border:1px solid #d4dfe6!important;font-size:12px!important;white-space:nowrap!important;color:#202a33!important}
body.report-gst #reportPrintArea thead th{position:sticky!important;top:0!important;z-index:3!important;background:#dff1fc!important;color:#17394d!important;font-weight:700!important}
body.report-gst #reportPrintArea tbody tr:nth-child(even) td{background:#f5faff!important}
body.report-gst #reportPrintArea tbody tr:hover td{background:#eaf6ff!important}
body.report-gst #reportPrintArea td.num,body.report-gst #reportPrintArea th.num{text-align:right!important;font-variant-numeric:tabular-nums!important}
body.report-gst #reportPrintArea tfoot th{background:#dceefa!important;font-weight:800!important}
body.report-gst .empty{padding:28px!important;color:#526879!important}
@media(max-width:760px){body.report-gst .wrap{padding:9px!important}body.report-gst .filters{grid-template-columns:1fr 1fr!important}body.report-gst .filters>div:last-child{grid-column:1/-1}body.report-gst .filters .btn{width:100%!important}body.report-gst #reportPrintArea .tablewrap{overflow-x:auto!important}}
@media(max-width:420px){body.report-gst .filters{grid-template-columns:1fr!important}}
@media print{body.report-gst{background:#fff!important}body.report-gst #reportPrintArea .tablewrap{overflow:visible!important}body.report-gst #reportPrintArea table{width:100%!important;min-width:0!important}body.report-gst #reportPrintArea th,body.report-gst #reportPrintArea td{font-size:8px!important;padding:4px!important;white-space:normal!important}body.report-gst #reportPrintArea thead th{position:static!important}}

</style>
<style id="bk-purchase-return-report-same-as-purchase">
/* Purchase Report — isolated Classic Sky Blue layout */

body.report-purchase{background:#dceefa!important}
body.report-purchase .top{background:#d9efff!important;color:#17394d!important;border-bottom:1px solid #9fc6dc!important}
body.report-purchase .top a{color:#17394d!important}
body.report-purchase .wrap{background:transparent!important}
body.report-purchase .panel,body.report-purchase .metric{background:#fff!important}
body.report-purchase .tabs a{background:#c7e7fa!important;color:#17415a!important;border:1px solid #a9d3e9!important;border-radius:3px!important}
body.report-purchase .tabs a.active{background:#8ed0f3!important;color:#12384e!important}
body.report-purchase .report-output-heading{background:#eaf6ff!important}

body.report-purchase{background:#eaf3f9!important;color:#202a33!important;font-family:Tahoma,Arial,sans-serif!important;font-size:13px!important}
body.report-purchase .wrap{width:100%!important;max-width:none!important;padding:12px 16px!important}
body.report-purchase .head{margin:0 0 10px!important;align-items:center!important}
body.report-purchase .head h1{font-size:21px!important;font-weight:700!important;color:#172b3a!important}
body.report-purchase .panel,body.report-purchase .metric{background:#fff!important;border:1px solid #b9cbd8!important;border-radius:3px!important;box-shadow:none!important}
body.report-purchase .panel{padding:12px!important;margin-bottom:10px!important}
body.report-purchase .filters{grid-template-columns:1.2fr 1fr 1fr 1fr auto!important;gap:9px!important;align-items:end!important}
body.report-purchase .field label{font-size:12px!important;color:#263746!important;margin-bottom:4px!important}
body.report-purchase .field select,body.report-purchase .field input{height:34px!important;padding:5px 8px!important;border:1px solid #aebfcb!important;border-radius:2px!important;font:13px Tahoma,Arial,sans-serif!important}
body.report-purchase .btn{min-height:30px!important;padding:6px 11px!important;border:1px solid #168ac0!important;border-radius:3px!important;background:#d9f0ff!important;color:#12384e!important;font-size:11px!important;font-weight:700!important;box-shadow:none!important}
body.report-purchase .btn:hover{background:#bfe6fb!important}
body.report-purchase .btn i{color:#111!important}
body.report-purchase .report-actions{gap:6px!important}
body.report-purchase .cards{grid-template-columns:repeat(auto-fit,minmax(145px,1fr))!important;gap:8px!important;margin:0 0 10px!important}
body.report-purchase .metric{padding:10px 12px!important}
body.report-purchase .metric span{font-size:11px!important;color:#536575!important}
body.report-purchase .metric strong{font-size:17px!important;margin-top:4px!important;color:#172b3a!important}
body.report-purchase #reportPrintArea{padding:10px!important}
body.report-purchase #reportPrintArea .tablewrap{width:100%!important;max-width:100%!important;overflow:auto!important;border:1px solid #9fb4c2!important;border-radius:2px!important;background:#fff!important}
body.report-purchase #reportPrintArea table{width:max-content!important;min-width:100%!important;table-layout:auto!important;border-collapse:collapse!important}
body.report-purchase #reportPrintArea th,body.report-purchase #reportPrintArea td{min-width:90px!important;padding:8px 10px!important;border:1px solid #d4dfe6!important;font-size:12px!important;white-space:nowrap!important;overflow-wrap:normal!important;color:#202a33!important}
body.report-purchase #reportPrintArea thead th{position:sticky!important;top:0!important;z-index:3!important;background:#dff1fc!important;color:#17394d!important;font-weight:700!important}
body.report-purchase #reportPrintArea tbody tr:nth-child(even) td{background:#f5faff!important}
body.report-purchase #reportPrintArea tbody tr:hover td{background:#eaf6ff!important}
body.report-purchase #reportPrintArea td.num,body.report-purchase #reportPrintArea th.num{text-align:right!important;font-variant-numeric:tabular-nums!important}
body.report-purchase #reportPrintArea tfoot th{background:#dceefa!important;font-weight:800!important}
body.report-purchase .muted{font-size:11px!important;color:#526879!important}
@media(max-width:760px){
 body.report-purchase .wrap{padding:9px!important}
 body.report-purchase .filters{grid-template-columns:1fr 1fr!important}
 body.report-purchase .filters>div:last-child{grid-column:1/-1}
 body.report-purchase .filters .btn{width:100%!important}
 body.report-purchase .cards{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 body.report-purchase #reportPrintArea .tablewrap{overflow-x:auto!important}
}
@media(max-width:420px){body.report-purchase .filters{grid-template-columns:1fr!important}body.report-purchase .cards{grid-template-columns:1fr 1fr!important}}
@media print{
 body.report-purchase{background:#fff!important}
 body.report-purchase #reportPrintArea .tablewrap{overflow:visible!important}
 body.report-purchase #reportPrintArea table{width:100%!important;min-width:0!important}
 body.report-purchase #reportPrintArea th,body.report-purchase #reportPrintArea td{font-size:8px!important;padding:4px!important;white-space:normal!important}
 body.report-purchase #reportPrintArea thead th{position:static!important}
}
</style>
<style id="bk-purchase-return-report-same-as-purchase">/* Purchase Return Report — isolated Classic Sky Blue layout */

body.report-purchase-returns{background:#dceefa!important}
body.report-purchase-returns .top{background:#d9efff!important;color:#17394d!important;border-bottom:1px solid #9fc6dc!important}
body.report-purchase-returns .top a{color:#17394d!important}
body.report-purchase-returns .wrap{background:transparent!important}
body.report-purchase-returns .panel,body.report-purchase-returns .metric{background:#fff!important}
body.report-purchase-returns .tabs a{background:#c7e7fa!important;color:#17415a!important;border:1px solid #a9d3e9!important;border-radius:3px!important}
body.report-purchase-returns .tabs a.active{background:#8ed0f3!important;color:#12384e!important}
body.report-purchase-returns .report-output-heading{background:#eaf6ff!important}

body.report-purchase-returns{background:#eaf3f9!important;color:#202a33!important;font-family:Tahoma,Arial,sans-serif!important;font-size:13px!important}
body.report-purchase-returns .wrap{width:100%!important;max-width:none!important;padding:12px 16px!important}
body.report-purchase-returns .head{margin:0 0 10px!important;align-items:center!important}
body.report-purchase-returns .head h1{font-size:21px!important;font-weight:700!important;color:#172b3a!important}
body.report-purchase-returns .panel,body.report-purchase-returns .metric{background:#fff!important;border:1px solid #b9cbd8!important;border-radius:3px!important;box-shadow:none!important}
body.report-purchase-returns .panel{padding:12px!important;margin-bottom:10px!important}
body.report-purchase-returns .filters{grid-template-columns:1.2fr 1fr 1fr 1fr auto!important;gap:9px!important;align-items:end!important}
body.report-purchase-returns .field label{font-size:12px!important;color:#263746!important;margin-bottom:4px!important}
body.report-purchase-returns .field select,body.report-purchase-returns .field input{height:34px!important;padding:5px 8px!important;border:1px solid #aebfcb!important;border-radius:2px!important;font:13px Tahoma,Arial,sans-serif!important}
body.report-purchase-returns .btn{min-height:30px!important;padding:6px 11px!important;border:1px solid #168ac0!important;border-radius:3px!important;background:#d9f0ff!important;color:#12384e!important;font-size:11px!important;font-weight:700!important;box-shadow:none!important}
body.report-purchase-returns .btn:hover{background:#bfe6fb!important}
body.report-purchase-returns .btn i{color:#111!important}
body.report-purchase-returns .report-actions{gap:6px!important}
body.report-purchase-returns .cards{grid-template-columns:repeat(auto-fit,minmax(145px,1fr))!important;gap:8px!important;margin:0 0 10px!important}
body.report-purchase-returns .metric{padding:10px 12px!important}
body.report-purchase-returns .metric span{font-size:11px!important;color:#536575!important}
body.report-purchase-returns .metric strong{font-size:17px!important;margin-top:4px!important;color:#172b3a!important}
body.report-purchase-returns #reportPrintArea{padding:10px!important}
body.report-purchase-returns #reportPrintArea .tablewrap{width:100%!important;max-width:100%!important;overflow:auto!important;border:1px solid #9fb4c2!important;border-radius:2px!important;background:#fff!important}
body.report-purchase-returns #reportPrintArea table{width:max-content!important;min-width:100%!important;table-layout:auto!important;border-collapse:collapse!important}
body.report-purchase-returns #reportPrintArea th,body.report-purchase-returns #reportPrintArea td{min-width:90px!important;padding:8px 10px!important;border:1px solid #d4dfe6!important;font-size:12px!important;white-space:nowrap!important;overflow-wrap:normal!important;color:#202a33!important}
body.report-purchase-returns #reportPrintArea thead th{position:sticky!important;top:0!important;z-index:3!important;background:#dff1fc!important;color:#17394d!important;font-weight:700!important}
body.report-purchase-returns #reportPrintArea tbody tr:nth-child(even) td{background:#f5faff!important}
body.report-purchase-returns #reportPrintArea tbody tr:hover td{background:#eaf6ff!important}
body.report-purchase-returns #reportPrintArea td.num,body.report-purchase-returns #reportPrintArea th.num{text-align:right!important;font-variant-numeric:tabular-nums!important}
body.report-purchase-returns #reportPrintArea tfoot th{background:#dceefa!important;font-weight:800!important}
body.report-purchase-returns .muted{font-size:11px!important;color:#526879!important}
@media(max-width:760px){
 body.report-purchase-returns .wrap{padding:9px!important}
 body.report-purchase-returns .filters{grid-template-columns:1fr 1fr!important}
 body.report-purchase-returns .filters>div:last-child{grid-column:1/-1}
 body.report-purchase-returns .filters .btn{width:100%!important}
 body.report-purchase-returns .cards{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 body.report-purchase-returns #reportPrintArea .tablewrap{overflow-x:auto!important}
}
@media(max-width:420px){body.report-purchase-returns .filters{grid-template-columns:1fr!important}body.report-purchase-returns .cards{grid-template-columns:1fr 1fr!important}}
@media print{
 body.report-purchase-returns{background:#fff!important}
 body.report-purchase-returns #reportPrintArea .tablewrap{overflow:visible!important}
 body.report-purchase-returns #reportPrintArea table{width:100%!important;min-width:0!important}
 body.report-purchase-returns #reportPrintArea th,body.report-purchase-returns #reportPrintArea td{font-size:8px!important;padding:4px!important;white-space:normal!important}
 body.report-purchase-returns #reportPrintArea thead th{position:static!important}
}

</style>
<link rel="stylesheet" href="/assets/css/responsive.css?v=3"></head><body class="report-page report-<?=bk_e($type)?>">
<header class="top"><a href="/dashboard.php">BillKendra · Reports</a><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header>
<?php require __DIR__.'/includes/main-nav.php';?>
<main class="wrap"><div class="head print-report-heading"><div><h1><?=bk_e($types[$type])?></h1></div><div class="report-actions"><button class="btn" type="button" id="columnSettingsBtn"><i class="bi bi-sliders"></i>&nbsp; Settings</button><button class="btn" type="button" id="exportCsvBtn"><i class="bi bi-filetype-csv"></i>&nbsp; Export CSV</button><button class="btn" type="button" id="exportExcelBtn"><i class="bi bi-file-earmark-excel"></i>&nbsp; Export Excel</button><a class="btn" href="#" onclick="window.print();return false"><i class="bi bi-printer"></i>&nbsp; Print Report</a></div></div>

<section class="panel"><form method="get" class="filters"><input type="hidden" name="type" value="<?=bk_e($type)?>"><div class="field"><label>Business</label><select name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=$b['id']?>" <?=$businessId===(int)$b['id']?'selected':''?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch</label><select name="branch_id"><?php foreach($branches as $b):?><option value="<?=$b['id']?>" <?=$branchId===(int)$b['id']?'selected':''?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div><div class="field"><label>From Date</label><input type="date" name="from" value="<?=bk_e($from)?>"></div><div class="field"><label>To Date</label><input type="date" name="to" value="<?=bk_e($to)?>"></div><div><button class="btn" type="submit">Apply Filters</button></div></form></section>
<?php if($error):?><div class="error"><?=bk_e($error)?></div><?php endif;?>
 <?php if(!empty($reportNotice)):?><div class="error" style="background:#fff8e6;color:#72520a;border:1px solid #ead49a"><?=bk_e($reportNotice)?></div><?php endif;?>
<?php if(in_array($type,['gst','gstr1','gstr2b','gstr3b'],true)):?><?php elseif($type==='purchase'):?><div class="cards"><div class="metric"><span>Total Amount</span><strong>₹<?=number_format($total,2)?></strong></div><div class="metric"><span>Records</span><strong><?=number_format($count)?></strong></div><div class="metric"><span>CGST</span><strong>₹<?=number_format($purchaseCgstTotal,2)?></strong></div><div class="metric"><span>SGST</span><strong>₹<?=number_format($purchaseSgstTotal,2)?></strong></div><div class="metric"><span>IGST</span><strong>₹<?=number_format($purchaseIgstTotal,2)?></strong></div><div class="metric"><span>GST Pending</span><strong>₹<?=number_format($purchasePendingTotal,2)?></strong></div><div class="metric"><span>GST Total (Invoice)</span><strong>₹<?=number_format($secondaryTotal,2)?></strong></div></div><?php else:?><div class="cards"><div class="metric"><span><?=$type==='gst'?'GST Amount':(in_array($type,['parties','customer-ledger','supplier-ledger','daybook'],true)?'Net / Report Value':'Total Amount')?></span><strong>₹<?=number_format($total,2)?></strong></div><div class="metric"><span>Records</span><strong><?=number_format($count)?></strong></div><div class="metric"><span><?=$type==='gst'?'Taxable Value':($type==='sales'?'GST Amount':'Date Range')?></span><strong><?=$type==='gst'?'₹'.number_format($secondaryTotal,2):($type==='sales'?'₹'.number_format($secondaryTotal,2):bk_e(date('d M Y',strtotime($from)).' – '.date('d M Y',strtotime($to))))?></strong></div></div><?php endif;?>
<section class="panel" id="reportPrintArea">
<div class="report-output-heading">
  <h2><?=bk_e($types[$type])?></h2>
  <div><?=bk_e($businessMap[$businessId]??'Business')?> / <?=bk_e($branchMap[$branchId]??'No Branch')?> · <?=number_format($count)?> records</div>
</div>
<?php
$reportMoneyKeys=['subtotal','tax_total','discount_total','grand_total','amount','taxable','gst','cgst','sgst','igst','pending_gst','total_tax','total','billed','returned','net'];
?>
<?php if(!$rows){ ?>
  <div class="empty">No records found for the selected date range.</div>
<?php } else { ?>
  <div class="tablewrap">
    <table>
      <thead><tr>
        <?php foreach($columns as $key=>$label){ ?>
          <th><?=bk_e($label)?></th>
        <?php } ?>
        <?php if($type==='sales'){ foreach($salesProductColumns as $label){ ?>
          <th><?=bk_e($label)?></th>
        <?php }} ?>
      </tr></thead>
      <tbody>
      <?php foreach($rows as $row){ ?>
        <?php if($type==='sales'){
          $itemsForSale=$saleItemsById[(int)$row['id']]??[];
          if(!$itemsForSale)$itemsForSale=[null];
          foreach($itemsForSale as $it){
        ?>
          <tr>
            <?php foreach($columns as $key=>$label){ ?>
              <td class="<?=in_array($key,$reportMoneyKeys,true)?'num':''?>">
                <?php $v=$row[$key]??''; ?>
                <?php if(in_array($key,$reportMoneyKeys,true)){ ?>
                  ₹<?=number_format((float)$v,2)?>
                <?php } elseif(str_ends_with($key,'date')) { ?>
                  <?=bk_e($v?date('d-m-Y',strtotime((string)$v)):'—')?>
                <?php } else { ?>
                  <?=bk_e($v===''?'—':$v)?>
                <?php } ?>
              </td>
            <?php } ?>
            <?php if($it){
              $line=(float)$it['line_total'];
              $gstRate=(float)$it['gst_percent'];
              $gstAmount=$gstRate>0?$line*$gstRate/(100+$gstRate):0;
              $taxableAmount=$line-$gstAmount;
              $qty=(float)$it['qty'];
              $purchaseRate=(float)($it['purchase_rate']??0);
              $profile=$it['profile']??[];
              $extra=$it['extra']??[];
              $productValues=[
                'product_name'=>$it['product_name']??'',
                'sku'=>$it['sku']??'',
                'barcode'=>$it['barcode']??'',
                'hsn'=>$it['hsn']??'',
                'category'=>$it['category']??'',
                'brand'=>$it['brand']??'',
                'color'=>$it['color']??'',
                'size'=>$it['size']??'',
                'unit'=>$it['unit']??'',
                'qty'=>$qty,
                'purchase_rate'=>$purchaseRate,
                'sale_rate'=>$it['sale_rate']??0,
                'mrp'=>$it['mrp']??0,
                'discount_percent'=>$it['discount_percent']??0,
                'gst_percent'=>$gstRate,
                'batch_no'=>$extra['batch_no']??'',
                'mfg_date'=>$extra['mfg_date']??'',
                'expiry_date'=>$extra['expiry_date']??'',
                'model_no'=>$extra['model_no']??'',
                'serial_no'=>$extra['serial_no']??'',
                'warranty_months'=>$extra['warranty_months']??'',
                'purchase_supplier'=>$it['purchase_supplier']??'',
                'purchase_invoice_no'=>$it['purchase_invoice_no']??'',
                'purchase_date'=>$it['purchase_date']??'',
                'description'=>$profile['description']??'',
                'image_url'=>$profile['image_url']??'',
                'tags'=>$profile['tags']??'',
                'minimum_stock'=>$profile['minimum_stock']??0,
                'reorder_level'=>$profile['reorder_level']??0,
                'opening_stock'=>$profile['opening_stock']??0,
                'rack_location'=>$profile['rack_location']??'',
                'fabric'=>$profile['fabric']??'',
                'pattern'=>$profile['pattern']??'',
                'fit_type'=>$profile['fit_type']??'',
                'gender'=>$profile['gender']??'',
                'season'=>$profile['season']??'',
                'design_no'=>$profile['design_no']??'',
                'wholesale_rate'=>$profile['wholesale_rate']??0,
                'profile_discount_percent'=>$profile['discount_percent']??0,
                'purchase_value'=>$purchaseRate*$qty,
                'product_taxable'=>$taxableAmount,
                'product_gst'=>$gstAmount,
                'line_total'=>$line
              ];
            ?>
              <?php foreach($salesProductColumns as $field=>$label){
                $v=$productValues[$field]??'';
              ?>
                <td class="<?=in_array($field,$salesProductMoneyFields,true)||in_array($field,$salesProductQtyFields,true)?'num':''?>">
                  <?php if(in_array($field,$salesProductMoneyFields,true)){ ?>
                    ₹<?=number_format((float)$v,2)?>
                  <?php } elseif(in_array($field,$salesProductPercentFields,true)){ ?>
                    <?=number_format((float)$v,2)?>%
                  <?php } elseif(in_array($field,$salesProductQtyFields,true)){ ?>
                    <?=number_format((float)$v,3)?>
                  <?php } elseif(in_array($field,['purchase_date','mfg_date','expiry_date'],true)){ ?>
                    <?=bk_e($v?date('d-m-Y',strtotime((string)$v)):'—')?>
                  <?php } else { ?>
                    <?=bk_e(trim((string)$v)!==''?(string)$v:'—')?>
                  <?php } ?>
                </td>
              <?php } ?>
            <?php } else { ?>
              <td colspan="<?=count($salesProductColumns)?>" class="muted">No product rows saved for this invoice.</td>
            <?php } ?>
          </tr>
        <?php } } else { ?>
          <tr>
            <?php foreach($columns as $key=>$label){ ?>
              <td class="<?=in_array($key,$reportMoneyKeys,true)?'num':''?>">
                <?php $v=$row[$key]??''; ?>
                <?php if(in_array($key,$reportMoneyKeys,true)){ ?>
                  ₹<?=number_format((float)$v,2)?>
                <?php } elseif(str_ends_with($key,'date')) { ?>
                  <?=bk_e($v?date('d-m-Y',strtotime((string)$v)):'—')?>
                <?php } else { ?>
                  <?=bk_e($v===''?'—':$v)?>
                <?php } ?>
              </td>
            <?php } ?>
          </tr>
        <?php } ?>
      <?php } ?>
      </tbody>
      <tfoot>
        <?php if($type==='gstr3b'){ ?>
          <tr><th colspan="<?=count($columns)?>">Line items are not additive; use the estimated balance row.</th></tr>
        <?php } elseif(in_array($type,['gst','gstr1','gstr2b'],true)){ ?>
          <tr><th>Report Total</th>
            <?php foreach($columns as $key=>$label){
              if(in_array($key,['documents','taxable','cgst','sgst','igst','pending_gst','gst','total_tax','total'],true)){
                $sum=0.0;
                foreach($rows as $totalRow)$sum+=(float)($totalRow[$key]??0);
            ?>
              <th class="num">
                <?php if($key==='documents'){ ?><?=number_format($sum)?><?php } else { ?>₹<?=number_format($sum,2)?><?php } ?>
              </th>
            <?php } else { ?>
              <th><?=in_array($key,['source','doc_type','particulars'],true)?'Report Total':''?></th>
            <?php } } ?>
          </tr>
        <?php } else { ?>
          <tr><th colspan="<?=max(1,count($columns)+($type==='sales'?count($salesProductColumns):0)-1)?>">Report Total</th><th class="num">₹<?=number_format($footerTotal,2)?></th></tr>
        <?php } ?>
      </tfoot>
    </table>
  </div>
<?php } ?>
</section>
</main>
<div class="col-settings-backdrop" id="columnSettingsModal" aria-hidden="true"><section class="col-settings" role="dialog" aria-modal="true" aria-labelledby="columnSettingsTitle"><div class="col-settings-head"><h2 id="columnSettingsTitle">Column Settings</h2><button type="button" id="closeColumnSettings" class="btn">Close</button></div><p class="muted">Har column ko show/hide karein aur ↑ ↓ se uska order badlein.</p><div class="col-settings-tools"><button type="button" id="showAllColumns">Show All</button><button type="button" id="hideAllColumns">Hide All</button></div><div class="col-settings-summary" id="columnSettingsSummary"></div><div class="col-settings-list" id="columnSettingsList"></div><div class="col-settings-foot"><button type="button" class="reset" id="resetColumnSettings">Reset</button><button type="button" class="save" id="saveColumnSettings">Apply Settings</button></div></section></div>
<script>
(function(){
 const table=document.querySelector('.tablewrap table');
 const openBtn=document.getElementById('columnSettingsBtn');
 const modal=document.getElementById('columnSettingsModal');
 const list=document.getElementById('columnSettingsList');
 function exportRows(){
   if(!table)return [];
   const rows=[['<?=addslashes($types[$type])?>'],['<?=addslashes($businessMap[$businessId]??'Business')?> / <?=addslashes($branchMap[$branchId]??'No Branch')?> · <?=number_format($count)?> records']];
   const visibleCells=row=>Array.from(row.children).filter(cell=>getComputedStyle(cell).display!=='none');
   const head=table.querySelector('thead tr:first-child');
   if(head)rows.push(visibleCells(head).map(c=>(c.innerText||c.textContent||'').trim()));
   table.querySelectorAll('tbody tr').forEach(row=>{
     const cells=visibleCells(row);
     if(cells.length)rows.push(cells.map(c=>(c.innerText||c.textContent||'').trim()));
   });
   table.querySelectorAll('tfoot tr').forEach(row=>{
     const cells=visibleCells(row);
     if(cells.length)rows.push(cells.map(c=>(c.innerText||c.textContent||'').trim()));
   });
   return rows;
 }
 function downloadFile(content,mime,filename){
   const blob=new Blob([content],{type:mime});
   const url=URL.createObjectURL(blob);
   const a=document.createElement('a');a.href=url;a.download=filename;document.body.appendChild(a);a.click();a.remove();
   setTimeout(()=>URL.revokeObjectURL(url),1000);
 }
 const baseName='<?=preg_replace('/[^A-Za-z0-9_-]+/','-',(string)$type)?>-report-<?=bk_e($from)?>-<?=bk_e($to)?>';
 document.getElementById('exportCsvBtn')?.addEventListener('click',()=>{
   const rows=exportRows();
   if(!rows.length)return;
   const csv='\\uFEFF'+rows.map(row=>row.map(value=>'"'+String(value).replace(/"/g,'""')+'"').join(',')).join('\\r\\n');
   downloadFile(csv,'text/csv;charset=utf-8',baseName+'.csv');
 });
 document.getElementById('exportExcelBtn')?.addEventListener('click',()=>{
   const rows=exportRows();
   if(!rows.length)return;
   const esc=value=>String(value).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
   const html='<html><head><meta charset="UTF-8"></head><body><table>'+rows.map((row,i)=>'<tr>'+row.map(value=>'<'+(i===0?'th':'td')+'>'+esc(value)+'</'+(i===0?'th':'td')+'>').join('')+'</tr>').join('')+'</table></body></html>';
   downloadFile('\\uFEFF'+html,'application/vnd.ms-excel;charset=utf-8',baseName+'.xls');
 });
 if(!table||!openBtn||!modal||!list)return;
 const headers=Array.from(table.querySelectorAll('thead tr:first-child th'));
 const defaults=headers.map((th,i)=>({index:i,label:(th.textContent||'').trim()||('Column '+(i+1)),visible:true}));
 const key='bk-report-columns-<?=(string)$type?>';
 let config=defaults.map(x=>({...x}));
 try{const saved=JSON.parse(localStorage.getItem(key)||'null');if(saved&&Array.isArray(saved)){const byIndex=new Map(saved.map(x=>[Number(x.index),x]));config=defaults.map(x=>{const old=byIndex.get(x.index)||{};return {...x,label:typeof old.label==='string'?old.label:x.label,visible:old.visible!==false};});config.sort((a,b)=>{const ai=saved.findIndex(x=>Number(x.index)===a.index),bi=saved.findIndex(x=>Number(x.index)===b.index);return (ai<0?999:ai)-(bi<0?999:bi)});}}catch(e){}
 function apply(){
   const headRow=table.querySelector('thead tr:first-child');
   const bodyRows=Array.from(table.querySelectorAll('tbody tr'));
   [headRow,...bodyRows].forEach(row=>{
     if(row!==headRow&&row.children.length!==headers.length)return;
     Array.from(row.children).forEach((cell,pos)=>{if(!cell.hasAttribute('data-bk-col-index'))cell.setAttribute('data-bk-col-index',String(pos));});
   });
   config.forEach(item=>{if(headers[item.index])headers[item.index].textContent=item.label;});
   const ordered=config.map(x=>x.index);
   [headRow,...bodyRows].forEach(row=>{
     const cells=Array.from(row.children);
     if(cells.length!==headers.length)return;
     const byIndex=new Map(cells.map(cell=>[Number(cell.getAttribute('data-bk-col-index')),cell]));
     ordered.forEach(index=>{const cell=byIndex.get(index);if(cell)row.appendChild(cell);});
   });
   const visibleIndexes=new Set(config.filter(x=>x.visible).map(x=>x.index));
   [headRow,...bodyRows].forEach(row=>{
     const cells=Array.from(row.children);
     if(row!==headRow&&cells.length===1&&cells[0].hasAttribute('colspan')){
       cells[0].colSpan=Math.max(1,visibleIndexes.size);
       cells[0].style.display=visibleIndexes.size?'':'none';
       return;
     }
     cells.forEach(cell=>{
       const originalIndex=Number(cell.getAttribute('data-bk-col-index'));
       cell.style.display=visibleIndexes.has(originalIndex)?'':'none';
     });
   });
   const footer=table.querySelector('tfoot tr');
   if(footer){const span=footer.querySelector('th[colspan]');if(span)span.colSpan=Math.max(1,visibleIndexes.size-1);}
 }
 const summary=document.getElementById('columnSettingsSummary');
 function render(){
   list.innerHTML='';
   config.forEach((item,pos)=>{
     const row=document.createElement('div');row.className='col-setting-item';
     const check=document.createElement('input');check.type='checkbox';check.checked=item.visible;check.id='bk-col-'+item.index;
     check.addEventListener('change',()=>{item.visible=check.checked;render();});
     const name=document.createElement('input');name.type='text';name.className='col-setting-name';name.value=item.label;name.maxLength=80;name.setAttribute('aria-label','Rename '+item.label);name.placeholder='Column name';
     name.addEventListener('input',()=>{item.label=name.value.trim()||('Column '+(item.index+1));});
     const up=document.createElement('button');up.type='button';up.textContent='↑';up.disabled=pos===0;up.title='Move up';
     up.addEventListener('click',()=>{if(pos>0){[config[pos-1],config[pos]]=[config[pos],config[pos-1]];render();}});
     const down=document.createElement('button');down.type='button';down.textContent='↓';down.disabled=pos===config.length-1;down.title='Move down';
     down.addEventListener('click',()=>{if(pos<config.length-1){[config[pos+1],config[pos]]=[config[pos],config[pos+1]];render();}});
     row.append(check,name,up,down);list.appendChild(row);
   });
   if(summary)summary.textContent=config.filter(x=>x.visible).length+' of '+config.length+' columns visible';
 }
 document.getElementById('showAllColumns').addEventListener('click',()=>{config.forEach(x=>x.visible=true);render();});
 document.getElementById('hideAllColumns').addEventListener('click',()=>{config.forEach(x=>x.visible=false);render();});
 function show(){render();modal.classList.add('open');modal.setAttribute('aria-hidden','false');}
 function hide(){modal.classList.remove('open');modal.setAttribute('aria-hidden','true');}
 openBtn.addEventListener('click',show);
 document.getElementById('closeColumnSettings').addEventListener('click',hide);
 modal.addEventListener('click',e=>{if(e.target===modal)hide();});
 document.getElementById('resetColumnSettings').addEventListener('click',()=>{config=defaults.map(x=>({...x}));render();});
 document.getElementById('saveColumnSettings').addEventListener('click',()=>{localStorage.setItem(key,JSON.stringify(config));apply();hide();});
 apply();
})();
</script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script></body></html>

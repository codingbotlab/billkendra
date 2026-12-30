<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
$user=bk_require_login();
require_once dirname(__DIR__).'/includes/subscriptions.php';
require_once dirname(__DIR__).'/includes/support.php';
require_once dirname(__DIR__).'/includes/pos-settings.php';
require_once dirname(__DIR__).'/tools/includes/pass.php';
$db=bk_db();bk_subscription_schema($db);bk_support_schema($db);bk_tools_pass_schema($db);
if(!bk_is_super_admin()){http_response_code(403);echo '<!doctype html><meta charset="utf-8"><title>Access denied</title><style>body{font:15px system-ui;background:#f4f7f4;padding:40px;color:#24372b}</style><h2>Super Admin access required</h2><p>Sign in using the authorised administrator email.</p><a href="/dashboard.php">Back to BillKendra</a>';exit;}
$tab=(string)($_GET['tab']??'overview');
$allowedTabs=['overview','tiles','menu','purchase_columns','pos_settings','users','logins','plans','orders','coupons','seasonal','ads','gateway','support','activity'];
if($tab==='submenus')$tab='menu';if(!in_array($tab,$allowedTabs,true))$tab='overview';
$notice='';$error='';

$posGlobalSettings=bk_pos_global_settings_load($db);
$posGlobalGroups=[
 'show'=>['title'=>'Show / Hide POS Fields','description'=>'Choose which fields appear on every user’s Sales POS screen.','items'=>[
  'show_location_selector'=>['Business / Branch selector','Allow switching business and branch from POS.'],'show_active_location'=>['Active business / branch name','Show selected billing location above the bill.'],'show_invoice_date'=>['Invoice date','Show today’s invoice date.'],'show_customer_name'=>['Customer Name','Show the customer name field.'],'show_customer_phone'=>['Mobile Number','Show the customer mobile number field.'],'show_billed_by_staff'=>['Billed By (Staff)','Show the staff member creating the invoice.'],'show_sold_by_staff'=>['Sold By (Staff)','Show staff selector for each bill item.'],'show_payment_mode'=>['Payment Mode','Show payment method selector.'],'show_item_discount'=>['Item Discount','Show item discount percentage.'],'show_bill_discount'=>['Bill Discount','Show overall bill discount.'],'show_notes'=>['Invoice Notes','Show optional invoice notes.'],'show_clear_bill'=>['Clear Bill button','Show the clear current bill button.'],'show_product_meta'=>['Product Color / Size','Show color and size under product names.'],'show_stock_in_search'=>['Stock in Product Search','Show available stock with search results.']
 ]],
 'manage'=>['title'=>'Billing & Staff Management','description'=>'Set required fields and billing functions.','items'=>[
  'require_customer_name'=>['Customer Name Required','Require customer name before saving.'],'require_customer_phone'=>['Mobile Number Required','Require mobile number before saving.'],'require_billed_by_staff'=>['Billed By Staff Required','Require a billing staff member.'],'require_sold_by_staff'=>['Sold By Staff Required','Require Sold By staff for every product.'],'enable_item_discount'=>['Enable Item Discount','Allow discount on individual products.'],'enable_bill_discount'=>['Enable Bill Discount','Allow overall rupee discount.']
 ]],
 'payment'=>['title'=>'Payment Methods','description'=>'Enable the payment methods available on Sales POS.','items'=>[
  'payment_cash'=>['Cash','Allow Cash payment.'],'payment_upi'=>['UPI','Allow UPI payment.'],'payment_card'=>['Card','Allow Card payment.']
 ]]
];


// Global dashboard tile visibility is managed only by Super Admin.
$db->query("CREATE TABLE IF NOT EXISTS bk_app_tile_settings (tile_key VARCHAR(60) NOT NULL PRIMARY KEY,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$tileCatalog=[
 'dashboard'=>['Dashboard','Open the main dashboard','grid-1x2','/dashboard.php'],
 'masters'=>['Masters','Show the Masters menu group','database','/businesses.php'],
 'sale_pos'=>['Sale POS','Create customer bill','calculator','/sales.php'],
 'exchange_pos'=>['Exchange POS','Process sale exchange','arrow-left-right','/sale_return.php'],
 'new_purchase'=>['New Purchase','Add supplier invoice','cart-plus','/purchase.php?add=1'],
 'sale_register'=>['Sale Register','View sales invoices','receipt','/sale_invoices.php'],
 'products'=>['Products & Stock','Product master and stock','boxes','/products.php'],
 'purchase_register'=>['Purchase Register','View purchase invoices','journal-text','/purchase.php'],
 'purchase_return_invoice'=>['Purchase Return Invoice','Create supplier return','reply','/purchase_return.php?add=1'],
 'purchase_return_products'=>['Purchase Return Products','Return individual products','box-arrow-up','/purchase_return_products.php'],
 'purchase_return_register'=>['Purchase Return Register','View purchase returns','journal-minus','/purchase_return.php'],
 'purchase_report'=>['Purchase Report','Purchase summary and GST','bar-chart','/reports.php?type=purchase'],
 'sales_report'=>['Sales Report','Sales summary and GST','graph-up','/reports.php?type=sales'],
 'purchase_return_report'=>['Purchase Return Report','Purchase return summary','clipboard2-data','/reports.php?type=purchase-returns'],
 'sale_return'=>['Sale Return','Record customer return','arrow-return-left','/sale_return.php'],
 'sale_exchanges'=>['Sale Exchanges','View exchange records','arrow-left-right','/sale_exchanges.php'],
 'exchange_report'=>['Exchange Report','Exchange summary','clipboard-data','/reports.php?type=exchanges'],
 'expenses_add'=>['Add Expense','Record a new expense','cash-coin','/expenses.php?add=1'],
 'expenses'=>['Expense Register','View expenses','wallet2','/expenses.php'],
 'expense_categories'=>['Expense Categories','Manage expense heads','tags','/expense-categories.php'],
 'expense_report'=>['Expense Report','Expense summary','pie-chart','/reports.php?type=expenses'],
 'inventory'=>['Inventory Summary','Current stock overview','boxes','/inventory.php?view=summary'],
 'stock_audit'=>['Stock Verification','Verify physical stock','clipboard-check','/stock-audit.php'],
 'barcode_qr'=>['Barcode & QR','Print product codes','upc-scan','/barcode-qr.php'],
 'barcode_settings'=>['Barcode Settings','Configure barcode labels','sliders','/barcode-settings.php'],
 'customer_ledger'=>['Customer Ledger','Customer account statements','person-lines-fill','/reports.php?type=customer-ledger'],
 'supplier_ledger'=>['Supplier Ledger','Supplier account statements','truck-flatbed','/reports.php?type=supplier-ledger'],
 'party_report'=>['Party Report','Customer and supplier summary','people','/reports.php?type=parties'],
 'staff'=>['Staff Master','Manage staff members','person-badge','/staff.php'],
 'staff_attendance'=>['Staff Attendance','Attendance register','calendar-check','/staff_management.php?tab=attendance'],
 'staff_leave'=>['Staff Leave','Manage staff leave','calendar2-week','/staff_management.php?tab=leave'],
 'staff_advance'=>['Staff Advance','Staff advance records','cash-stack','/staff_management.php?tab=advance'],
 'staff_salary'=>['Staff Salary','Salary records','currency-rupee','/staff_management.php?tab=salary'],
 'staff_access'=>['Staff Access','Staff permissions','shield-lock','/staff_management.php?tab=access'],
 'gst_report'=>['GST Report','GST summary and details','file-earmark-spreadsheet','/reports.php?type=gst'],
 'themes'=>['Appearance & Themes','Change app appearance','palette','/themes.php'],
 'print_settings'=>['Print Settings','Configure invoice printing','printer','/print-settings.php'],
 'subscription'=>['Subscription','Plan and billing details','credit-card','/subscription.php'],
 'devices'=>['My Devices','Manage signed-in devices','laptop','/devices.php'],
 'help_assistant'=>['Help Assistant','Get help using BillKendra','question-circle','/help-assistant.php'],
 'new_ticket'=>['New Support Ticket','Contact BillKendra support','chat-square-text','/new-ticket.php'],
 'my_requests'=>['My Requests','Track support requests','inbox','/my-requests.php'],
 'feedback'=>['Feedback','Share app feedback','chat-left-dots','/feedback.php'],
 'user_manual'=>['User Manual','Read app instructions','book','/user-manual.php'],
 'about'=>['About BillKendra','App information','info-circle','/about.php']
];
foreach($tileCatalog as $k=>$label){$q=$db->prepare("INSERT IGNORE INTO bk_app_tile_settings (tile_key,is_enabled) VALUES (?,1)");if($q){$q->bind_param('s',$k);$q->execute();$q->close();}}

/* WordPress-style global menu editor: order, labels and visibility. */
$submenuCatalog=[
 'masters'=>['business_master'=>'Business Master','branch_master'=>'Branch Master','supplier_master'=>'Supplier Master','customer_master'=>'Customer Master'],
 'purchase'=>['purchase_add'=>'Add Purchase','purchase_invoice'=>'Purchase Invoice','purchase_products'=>'Purchase Product List','purchase_report'=>'Purchase Report'],
 'purchase_returns'=>['return_add'=>'Add Purchase Return','return_invoice'=>'Purchase Return Invoice','return_products'=>'Purchase Return Product List','return_report'=>'Purchase Return Report'],
 'sales'=>['sale_pos'=>'Sale POS','sale_register'=>'Sale Register','sales_report'=>'Sales Report'],
 'exchanges'=>['exchange_pos'=>'Exchange POS','exchange_register'=>'Exchange Register','exchange_report'=>'Exchange Report','exchange_settings'=>'Exchange POS Settings'],
 'expenses'=>['expense_add'=>'Add Expense','expense_register'=>'Expense Register','expense_categories'=>'Expense Categories','expense_report'=>'Expense Report'],
 'inventory'=>['stock_summary'=>'Stock Summary','stock_verification'=>'Stock Verification','barcode_print'=>'Barcode Print','barcode_settings'=>'Barcode Settings'],
 'ledgers'=>['customer_ledger'=>'Customer Ledger Summary','supplier_ledger'=>'Supplier Ledger Summary','party_ledger'=>'Party Ledger Summary'],
 'staff'=>['staff_master'=>'Staff Master','attendance'=>'Attendance','leave_management'=>'Leave Management','staff_advance'=>'Staff Advance','payroll'=>'Payroll','roles_permissions'=>'Roles & Permissions'],
 'reports'=>['gst_summary'=>'GST Summary'],
 'settings'=>['themes'=>'Themes & Appearance','print_settings'=>'Print Settings','billing'=>'Plan & Billing','devices'=>'Manage Devices'],
 'help'=>['help_assistant'=>'Help Assistant','new_ticket'=>'New Ticket','my_requests'=>'My Requests','feedback'=>'Feedback','user_manual'=>'User Manual','about'=>'About BillKendra'],
 'app'=>['install_app'=>'Install App'],
];
$db->query("CREATE TABLE IF NOT EXISTS bk_app_submenu_settings (item_key VARCHAR(60) NOT NULL PRIMARY KEY,parent_key VARCHAR(40) NOT NULL,item_label VARCHAR(80) NOT NULL,sort_order INT NOT NULL DEFAULT 0,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$submenuRows=[];$subPos=0;
foreach($submenuCatalog as $parentKey=>$items){foreach($items as $subKey=>$subLabel){$ins=$db->prepare("INSERT IGNORE INTO bk_app_submenu_settings (item_key,parent_key,item_label,sort_order,is_enabled) VALUES (?,?,?,?,1)");if($ins){$ins->bind_param('sssi',$subKey,$parentKey,$subLabel,$subPos);$ins->execute();$ins->close();}$subPos++;}}
$sr=$db->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");if($sr){while($row=$sr->fetch_assoc()){$submenuRows[$row['parent_key']][$row['item_key']]=$row;$submenuRows['_by_key'][$row['item_key']]=$row;}}

$menuCatalog=[
 'dashboard'=>'Dashboard','masters'=>'Masters','purchase'=>'Purchase','purchase_returns'=>'Purchase Return',
 'sales'=>'Sales','exchanges'=>'Exchange','expenses'=>'Expenses','inventory'=>'Inventory',
 'ledgers'=>'Ledgers','staff'=>'Staff','reports'=>'Reports','settings'=>'Settings','help'=>'Help',
 'app'=>'App','super_admin'=>'Super Admin'
];
$db->query("CREATE TABLE IF NOT EXISTS bk_app_menu_settings (item_key VARCHAR(40) NOT NULL PRIMARY KEY,item_label VARCHAR(60) NOT NULL,sort_order INT NOT NULL DEFAULT 0,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$menuDefaults=array_values($menuCatalog);
foreach($menuCatalog as $mk=>$ml){$mi=array_search($ml,$menuDefaults,true);$ins=$db->prepare("INSERT IGNORE INTO bk_app_menu_settings (item_key,item_label,sort_order,is_enabled) VALUES (?,?,?,1)");if($ins){$ins->bind_param('ssi',$mk,$ml,$mi);$ins->execute();$ins->close();}}
$menuRows=[];$mr=$db->query("SELECT item_key,item_label,sort_order,is_enabled FROM bk_app_menu_settings ORDER BY sort_order,item_key");if($mr){while($row=$mr->fetch_assoc())$menuRows[$row['item_key']]=$row;}

$logAction=static function(string $action,string $details='',?int $target=null)use($db,$user):void{$st=$db->prepare("INSERT INTO bk_subscription_audit (admin_user_id,target_user_id,action,details) VALUES (?,?,?,?)");if($st){$aid=(int)$user['id'];$st->bind_param('iiss',$aid,$target,$action,$details);$st->execute();$st->close();}};
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf())$error='Session expired. Refresh and try again.';
 else{

  $action=(string)($_POST['action']??'');
  if($action==='save_ad_units'){
   $units=['popunder_1','nativebanner_1','socialbar_1','smartlink_1','468x60_1','300x250_1','160x300_1','160x600_1','320x50_1','728x90_1'];
   foreach($units as $unit){
    $active=isset($_POST['units'][$unit]['active'])?'1':'0';
    $pc=isset($_POST['units'][$unit]['pc'])?'1':'0';
    $mobile=isset($_POST['units'][$unit]['mobile'])?'1':'0';
    $code=trim((string)($_POST['units'][$unit]['code']??''));
    if(strlen($code)>20000){$error='Ad code for '.$unit.' is too long (maximum 20,000 characters).';break;}
    foreach(['active'=>$active,'pc'=>$pc,'mobile'=>$mobile,'code'=>$code] as $part=>$value){
     $key='adunit_'.$unit.'_'.$part;
     $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
     if($st){$st->bind_param('ss',$key,$value);$st->execute();$st->close();}
    }
   }
   $notice=$error===''?'All Adsterra ad unit settings and code fields saved.':'';
   $logAction('ad_units_updated','Updated active status and PC/mobile targeting for 10 ad units.');
   }elseif($action==='reconcile_tool_payment'){
   $paymentId=trim((string)($_POST['tool_payment_id']??''));
   if(!preg_match('/^pay_[A-Za-z0-9]+$/',$paymentId))$error='Enter a valid Razorpay Payment ID (pay_...).';
   else{
    $verified=bk_razorpay_request('GET','/payments/'.rawurlencode($paymentId));
    if(!$verified['ok']||!is_array($verified['data']??null))$error='Razorpay could not verify this Payment ID. Check that it belongs to this BillKendra Razorpay account.';
    else{
     $paymentData=$verified['data'];$gatewayOrder=(string)($paymentData['order_id']??'');
     if(($paymentData['status']??'')!=='captured')$error='This Razorpay payment is not Captured yet.';
     else{
      $st=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE gateway_order_id=? AND gateway='razorpay' AND tool_slug<>'' LIMIT 1");
      if(!$st)$error='Could not search Tools orders.';
      else{
       $st->bind_param('s',$gatewayOrder);$st->execute();$toolOrder=$st->get_result()->fetch_assoc();$st->close();
       if(!$toolOrder)$error='No matching Tools order was found for this Razorpay payment.';
       elseif((int)($paymentData['amount']??0)!==(int)$toolOrder['amount_paise']||($paymentData['currency']??'')!=='INR')$error='Payment amount or currency does not match the saved Tools order.';
       else{
        try{
         $db->begin_transaction();$orderId=(int)$toolOrder['id'];
         $lock=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE id=? FOR UPDATE");$lock->bind_param('i',$orderId);$lock->execute();$fresh=$lock->get_result()->fetch_assoc();$lock->close();
         if(!$fresh)throw new RuntimeException('Tools order not found.');
         if(!empty($fresh['gateway_payment_id'])&&!hash_equals((string)$fresh['gateway_payment_id'],$paymentId))throw new RuntimeException('A different payment is already attached to this order.');
         $paidAt=(string)($fresh['paid_at']??'');
         if((string)$fresh['status']!=='paid'){
          $up=$db->prepare("UPDATE bk_tools_pass_orders SET status='paid',gateway_payment_id=?,paid_at=NOW() WHERE id=?");$up->bind_param('si',$paymentId,$orderId);
          if(!$up->execute())throw new RuntimeException('Could not mark the Tools order paid.');$up->close();$paidAt=date('Y-m-d H:i:s');
         }
         if($paidAt==='')$paidAt=date('Y-m-d H:i:s');
         $months=max(1,min(12,(int)$fresh['duration_months']));$start=new DateTimeImmutable($paidAt,new DateTimeZone('Asia/Kolkata'));$expires=$start->modify('+'.$months.' months')->format('Y-m-d H:i:s');
         $uid=(int)$fresh['user_id'];$slug=(string)$fresh['tool_slug'];$term=(string)$fresh['plan_term'];
         $access=$db->prepare("INSERT INTO bk_tool_access (user_id,tool_slug,plan_term,status,starts_at,expires_at,source) VALUES (?,?,?,'active',?,?, 'razorpay') ON DUPLICATE KEY UPDATE plan_term=VALUES(plan_term),status='active',starts_at=VALUES(starts_at),expires_at=VALUES(expires_at),source='razorpay'");
         if(!$access)throw new RuntimeException('Could not prepare tool access activation.');
         $access->bind_param('issss',$uid,$slug,$term,$paidAt,$expires);if(!$access->execute())throw new RuntimeException('Could not activate tool access.');$access->close();
         $db->commit();$notice='Captured Razorpay payment verified. Tools order #'.$orderId.' is now paid and access has been activated.';$logAction('tool_payment_reconciled','Order #'.$orderId.'; payment '.$paymentId,$uid);
        }catch(Throwable $ex){$db->rollback();error_log('BillKendra admin Tools payment reconciliation failed: '.$ex->getMessage());$error='Payment reconciliation failed and was rolled back. Check the server error log.';}
       }
      }
     }
    }
   }
  }elseif($action==='save_global_sales_pos'){
   $allowedPosKeys=array_keys(bk_pos_settings_defaults());$payload=[];
   foreach($allowedPosKeys as $key){if(strpos($key,'exchange_')===0||in_array($key,['price_basis','default_payment_mode'],true))continue;$payload[$key]=isset($_POST['pos_global'][$key])?1:0;}
   $payload['price_basis']=(string)($_POST['price_basis']??'mrp');if(!in_array($payload['price_basis'],['mrp','sale_rate'],true))$payload['price_basis']='mrp';
   $payload['default_payment_mode']=(string)($_POST['default_payment_mode']??'Cash');if(!in_array($payload['default_payment_mode'],['Cash','UPI','Card'],true))$payload['default_payment_mode']='Cash';
   if(!$payload['payment_cash']&&!$payload['payment_card']&&!$payload['payment_upi'])$payload['payment_cash']=1;
   $modes=[];if($payload['payment_cash'])$modes[]='Cash';if($payload['payment_upi'])$modes[]='UPI';if($payload['payment_card'])$modes[]='Card';if(!in_array($payload['default_payment_mode'],$modes,true))$payload['default_payment_mode']=$modes[0]??'Cash';
   foreach(['customer_name','customer_phone','billed_by_staff','sold_by_staff'] as $field)if(!empty($payload['require_'.$field]))$payload['show_'.$field]=1;
   $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('sales_pos_global',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
   if(!$st)$error='Could not prepare global Sales POS settings.';
   else{$st->bind_param('s',$json);if($st->execute()){$notice='Global Sales POS settings saved. These settings now apply to all users and businesses.';$logAction('sales_pos_global_updated','Updated global Sales POS fields, requirements, price and payment methods.');}else$error='Could not save global Sales POS settings.';$st->close();}
  }elseif($action==='save_app_menu'){
   try{
    $db->begin_transaction();
    $submitted=array_values(array_unique(array_filter(array_map('strval',$_POST['menu_order']??[]),static fn($k)=>isset($menuCatalog[$k]))));
    foreach(array_keys($menuCatalog) as $mk){if(!in_array($mk,$submitted,true))$submitted[]=$mk;}
    $st=$db->prepare("INSERT INTO bk_app_menu_settings (item_key,item_label,sort_order,is_enabled,updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE item_label=VALUES(item_label),sort_order=VALUES(sort_order),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");
    if(!$st)throw new RuntimeException('Could not prepare menu settings.');
    foreach($submitted as $position=>$mk){$label=trim((string)($_POST['menu_labels'][$mk]??$menuCatalog[$mk]));$label=function_exists('mb_substr')?mb_substr($label,0,60):substr($label,0,60);if($label==='')$label=$menuCatalog[$mk];$enabled=isset($_POST['menu_enabled'][$mk])?1:0;$aid=(int)$user['id'];$st->bind_param('ssiii',$mk,$label,$position,$enabled,$aid);if(!$st->execute())throw new RuntimeException('Could not save menu item '.$mk);}
    $st->close();
    $subSt=$db->prepare("INSERT INTO bk_app_submenu_settings (item_key,parent_key,item_label,sort_order,is_enabled,updated_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE item_label=VALUES(item_label),sort_order=VALUES(sort_order),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");
    if(!$subSt)throw new RuntimeException('Could not prepare submenu settings.');
    $allSubItems=[];foreach($submenuCatalog as $defaultParent=>$items){foreach($items as $key=>$defaultLabel)$allSubItems[$key]=['label'=>$defaultLabel,'parent'=>$defaultParent];}
    // Save every submenu from its explicit Parent selector. The visual drag/drop order
    // is optional; it must never override the selected destination parent.
    $postedParents=is_array($_POST['submenu_parent']??null)?$_POST['submenu_parent']:[];
    $parentOrders=[];
    foreach(array_keys($menuCatalog) as $parentKey){$parentOrders[$parentKey]=[];}
    foreach(($_POST['submenu_order']??[]) as $postedParent=>$keys){
     if(!isset($parentOrders[$postedParent])||!is_array($keys))continue;
     foreach($keys as $key){
      $key=(string)$key;
      if(!isset($allSubItems[$key]))continue;
      $chosen=(string)($postedParents[$key]??$postedParent);
      if(!isset($menuCatalog[$chosen])||$chosen!==$postedParent)continue;
      if(!in_array($key,$parentOrders[$chosen],true))$parentOrders[$chosen][]=$key;
     }
    }
    // Include all remaining items under the selected parent, even if a browser
    // did not submit a renamed drag-order field after a move.
    foreach($allSubItems as $key=>$item){
     $chosen=(string)($postedParents[$key]??$item['parent']);
     if(!isset($menuCatalog[$chosen]))$chosen=$item['parent'];
     if(!in_array($key,$parentOrders[$chosen],true))$parentOrders[$chosen][]=$key;
    }
    foreach($parentOrders as $parentKey=>$keys){
     foreach($keys as $position=>$key){
      $item=$allSubItems[$key];
      $label=trim((string)($_POST['submenu_labels'][$key]??$item['label']));
      $label=function_exists('mb_substr')?mb_substr($label,0,80):substr($label,0,80);
      if($label==='')$label=$item['label'];
      $enabled=isset($_POST['submenu_enabled'][$key])?1:0;
      $aid=(int)$user['id'];
      $subSt->bind_param('sssiii',$key,$parentKey,$label,$position,$enabled,$aid);
      if(!$subSt->execute())throw new RuntimeException('Could not save submenu '.$key);
     }
    }
    $subSt->close();$db->commit();$notice='Main menu and all submenus saved together. Changes apply across the app.';$logAction('app_menu_updated','Updated global app menu order, labels and visibility.');
    $submenuRows=[];$sr=$db->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");if($sr){while($row=$sr->fetch_assoc()){$submenuRows[$row['parent_key']][$row['item_key']]=$row;$submenuRows['_by_key'][$row['item_key']]=$row;}}
    $menuRows=[];$mr=$db->query("SELECT item_key,item_label,sort_order,is_enabled FROM bk_app_menu_settings ORDER BY sort_order,item_key");if($mr){while($row=$mr->fetch_assoc())$menuRows[$row['item_key']]=$row;}
   }catch(Throwable $menuError){$db->rollback();error_log('BillKendra menu settings save failed: '.$menuError->getMessage());$error='Menu settings could not be saved: '.$menuError->getMessage();}
  }elseif($action==='save_app_submenus'){
   try{
    $st=$db->prepare("INSERT INTO bk_app_submenu_settings (item_key,parent_key,item_label,sort_order,is_enabled,updated_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE item_label=VALUES(item_label),sort_order=VALUES(sort_order),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");
    if(!$st)throw new RuntimeException('Could not prepare submenu settings.');
    foreach($submenuCatalog as $parentKey=>$items){$order=array_values(array_unique(array_filter(array_map('strval',$_POST['submenu_order'][$parentKey]??[]),static fn($k)=>isset($items[$k]))));foreach(array_keys($items) as $k){if(!in_array($k,$order,true))$order[]=$k;}foreach($order as $position=>$key){$label=trim((string)($_POST['submenu_labels'][$key]??$items[$key]));$label=function_exists('mb_substr')?mb_substr($label,0,80):substr($label,0,80);if($label==='')$label=$items[$key];$enabled=isset($_POST['submenu_enabled'][$key])?1:0;$aid=(int)$user['id'];$st->bind_param('sssiii',$key,$parentKey,$label,$position,$enabled,$aid);if(!$st->execute())throw new RuntimeException('Could not save submenu '.$key);}}
    $st->close();$notice='Submenu order, labels and visibility saved across the app.';$logAction('app_submenus_updated','Updated global submenu order, labels and visibility.');
    $submenuRows=[];$sr=$db->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");if($sr){while($row=$sr->fetch_assoc())$submenuRows[$row['parent_key']][$row['item_key']]=$row;}
   }catch(Throwable $submenuError){error_log('BillKendra submenu settings save failed: '.$submenuError->getMessage());$error='Submenu settings could not be saved. Refresh and try again.';}
  }elseif($action==='save_purchase_columns'){
   $base=["Product Name *","SKU","Barcode","HSN","Category","Brand","Color","Size","Unit","Qty","Purchase Rate (before GST)","Sale Rate","GST %","MRP","Extra Field 1","Extra Field 2","Extra Field 3","Description","Image URL","Tags","Minimum Stock","Reorder Level","Opening Stock","Rack / Shelf","Fabric","Pattern","Fit","Gender","Season","Design No.","Wholesale Rate","Discount %","Style No.","Less: Discount (₹)","CGST %","CGST Amount (₹)","SGST %","SGST Amount (₹)","IGST %","IGST Amount (₹)","Net Amount (Auto)","Est. Profit (Auto)","Remove"];
   $visible=[];$labels=[];$order=[];
   foreach($base as $i=>$default){$labels[$i]=trim((string)($_POST['column_labels'][$i]??$default));if($labels[$i]==='')$labels[$i]=$default;$labels[$i]=function_exists('mb_substr')?mb_substr($labels[$i],0,80):substr($labels[$i],0,80);if(isset($_POST['column_visible'][$i]))$visible[]=$i;$order[$i]=max(0,min(999,(int)($_POST['column_order'][$i]??($i+1))));}
   if(!$visible)$error='At least one purchase column must remain visible.';
   else{
    asort($order,SORT_NUMERIC);
    $payload=json_encode(['version'=>3,'visible'=>$visible,'labels'=>$labels,'order'=>array_keys($order)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if(!is_string($payload))$error='Purchase column settings could not be encoded.';
    else{
     $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('purchase_columns_global',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
     if(!$st)$error='Could not prepare global purchase settings: '.$db->error;
     else{
      $st->bind_param('s',$payload);
      if($st->execute()){
       $notice='Global Purchase Invoice columns saved for all users.';
       $logAction('purchase_columns_updated','Updated global Purchase Invoice column visibility, labels and order.');
      }else $error='Could not save global purchase columns: '.$st->error;
      $st->close();
     }
    }
   }
  }elseif($action==='save_app_tiles'){try{$db->begin_transaction();$aid=(int)$user['id'];$st=$db->prepare("INSERT INTO bk_app_tile_settings (tile_key,is_enabled,updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");if(!$st)throw new RuntimeException('Could not prepare tile settings update.');foreach($tileCatalog as $k=>$tile){$enabled=isset($_POST['tiles'][$k])?1:0;$st->bind_param('sii',$k,$enabled,$aid);if(!$st->execute())throw new RuntimeException('Could not save tile setting: '.$k);}$st->close();$db->commit();$notice='Dashboard tiles saved successfully. Hidden tiles will no longer appear in the desktop shortcut panel or their matching top-menu entries.';$logAction('app_tiles_updated','Updated global dashboard tile visibility.');}catch(Throwable $tileError){$db->rollback();error_log('BillKendra tile settings save failed: '.$tileError->getMessage());$error='Tile settings could not be saved. Please refresh and try again.';}
  }elseif($action==='update_plan'){
   $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$description=trim((string)($_POST['description']??''));$price=max(0,(int)round((float)($_POST['monthly_price']??0)*100));
   $codeQuery=$db->prepare("SELECT code FROM bk_plan_catalog WHERE id=? LIMIT 1");$codeQuery->bind_param('i',$id);$codeQuery->execute();$planCodeRow=$codeQuery->get_result()->fetch_assoc();$codeQuery->close();if(($planCodeRow['code']??'')==='free')$price=0;$products=max(0,(int)($_POST['max_products']??0));$staff=max(0,(int)($_POST['max_staff']??0));$branches=max(0,(int)($_POST['max_branches']??0));$devices=max(1,min(100,(int)($_POST['max_devices']??1)));$invoices=max(0,(int)($_POST['monthly_invoices']??0));$active=isset($_POST['is_active'])?1:0;$features=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',(string)($_POST['features']??''))?:[]),static fn($x)=>$x!==''));$json=json_encode($features,JSON_UNESCAPED_UNICODE);
   $st=$db->prepare("UPDATE bk_plan_catalog SET name=?,description=?,monthly_price_paise=?,max_products=?,max_staff=?,max_branches=?,max_devices=?,monthly_invoices=?,features_json=?,is_active=?,updated_at=NOW() WHERE id=?");
   if($st){$st->bind_param('ssiiiiiisii',$name,$description,$price,$products,$staff,$branches,$devices,$invoices,$json,$active,$id);if($st->execute()&&$st->affected_rows>=0){$notice='Plan updated.';$logAction('plan_updated','Updated '.$name);}else$error='Could not update this plan.';$st->close();}
  }elseif($action==='update_discounts'){
   $half=max(0,min(90,(float)($_POST['half_year_discount']??10)));$year=max(0,min(90,(float)($_POST['yearly_discount']??20)));
   $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('half_year_discount',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
   if($st){$v=(string)$half;$st->bind_param('s',$v);$st->execute();$st->close();}
   $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('yearly_discount',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
   if($st){$v=(string)$year;$st->bind_param('s',$v);$st->execute();$st->close();}
   $notice='Term discounts updated.';$logAction('discount_rates_updated','6 month '.$half.'%; yearly '.$year.'%');
  }elseif($action==='save_seasonal_schedule'){
   $events=['newyear'=>['01-01','01-05',8],'republic'=>['01-23','01-26',7],'valentine'=>['02-10','02-14',5],'holi'=>['03-01','03-10',8],'summer'=>['04-01','05-15',5],'monsoon'=>['06-15','07-15',5],'independence'=>['08-10','08-15',7],'rakhi'=>['08-20','08-30',6],'ganesh'=>['09-01','09-15',6],'navratri'=>['10-01','10-25',8],'diwali'=>['10-26','11-10',10],'winter'=>['12-01','12-15',5],'christmas'=>['12-20','12-26',8],'newyear2'=>['12-27','01-05',8]];
   foreach($events as $key=>$defaults){$start=trim((string)($_POST[$key.'_start']??$defaults[0]));$end=trim((string)($_POST[$key.'_end']??$defaults[1]));$discount=max(0,min(10,(float)($_POST[$key.'_discount']??$defaults[2])));if(!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/',$start)||!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/',$end)){$error='Use valid MM-DD dates for every offer.';break;}foreach([$key.'_start'=>$start,$key.'_end'=>$end,$key.'_discount'=>(string)$discount] as $setting=>$value){$up=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");if($up){$up->bind_param('ss',$setting,$value);$up->execute();$up->close();}}}
   if($error===''){$notice='Full-year festival and season schedules saved. Discounts are capped at 10%.';$logAction('seasonal_schedule_updated','Updated all annual festival and season offers.');}
  }elseif($action==='create_coupon'){
   $code=strtoupper(trim((string)($_POST['code']??'')));$type=(string)($_POST['discount_type']??'percent');$value=(float)($_POST['discount_value']??0);$maxUses=max(0,(int)($_POST['max_uses']??0));$expiry=trim((string)($_POST['expires_at']??''));$expires=$expiry!==''?date('Y-m-d H:i:s',strtotime($expiry.' 23:59:59')):null;
   if(!preg_match('/^[A-Z0-9_-]{3,40}$/',$code)||!in_array($type,['percent','fixed'],true)||$value<=0||($type==='percent'&&$value>100))$error='Enter a valid coupon code and discount.';
   else{$st=$db->prepare("INSERT INTO bk_subscription_coupons (code,discount_type,discount_value,max_uses,expires_at) VALUES (?,?,?,?,?)");if($st){$st->bind_param('ssdis',$code,$type,$value,$maxUses,$expires);if($st->execute()){$notice='Coupon created.';$logAction('coupon_created','Coupon '.$code.' ('.$type.' '.$value.')');}else$error='Coupon code already exists or could not be saved.';$st->close();}}
  }elseif($action==='toggle_coupon'){
   $id=(int)($_POST['id']??0);$st=$db->prepare("UPDATE bk_subscription_coupons SET is_active=IF(is_active=1,0,1) WHERE id=?");$st->bind_param('i',$id);$st->execute();$st->close();$notice='Coupon status updated.';$logAction('coupon_toggled','Coupon ID '.$id);
  }elseif($action==='user_status'){
   $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'blocked');if(!in_array($status,['active','blocked'],true))$status='blocked';
   if($id===(int)$user['id'])$error='You cannot block your own Super Admin account.';
   else{$st=$db->prepare("UPDATE bk_users SET status=? WHERE id=?");$st->bind_param('si',$status,$id);$st->execute();$st->close();$notice='User account status updated.';$logAction('user_status_changed','Set '.$status,$id);}
  }elseif($action==='sync_paid_plan'){
   $id=(int)($_POST['id']??0);
   $st=$db->prepare("SELECT * FROM bk_subscription_orders WHERE user_id=? AND status='paid' AND ((gateway='razorpay' AND gateway_mode='live') OR gateway='coupon') ORDER BY id DESC LIMIT 1");
   $st->bind_param('i',$id);$st->execute();$paidOrder=$st->get_result()->fetch_assoc();$st->close();
   if($id<1 || !$paidOrder || (string)$paidOrder['plan_code']==='free') $error='No verified paid subscription order is available for this account.';
   else {
    $sync=bk_subscription_activate($db,$id,(int)$paidOrder['plan_id'],(string)$paidOrder['plan_code'],(string)$paidOrder['plan_name'],(string)$paidOrder['billing_period'],(int)$paidOrder['duration_months'],(int)$paidOrder['id']);
    if(!$sync) $error='Plan sync failed. Check the server error log and try again.';
    else {$notice='Subscription synced from paid Order #'.(int)$paidOrder['id'].' ('.(string)$paidOrder['plan_name'].').';$logAction('subscription_reconciled','Synced from paid Order #'.(int)$paidOrder['id'].'; '.(string)$paidOrder['plan_name'],$id);}
   }
  }elseif($action==='clear_test_payment_history'){
   $confirmation=trim((string)($_POST['confirm_text']??''));
   if($confirmation!=='CLEAR TEST PAYMENTS')$error='Type CLEAR TEST PAYMENTS exactly to confirm this cleanup.';
   else{
    try{
     $db->begin_transaction();
     if(!$db->query("DELETE a FROM bk_subscription_audit a INNER JOIN bk_subscription_orders o ON a.action='payment_captured' AND a.details LIKE CONCAT('Order #',o.id,';%') WHERE o.gateway_mode<>'live'"))throw new RuntimeException('Could not clear old payment audit entries.');
     if(!$db->query("UPDATE bk_user_subscriptions s INNER JOIN bk_subscription_orders o ON o.id=s.last_order_id INNER JOIN bk_plan_catalog p ON p.code='free' SET s.plan_id=p.id,s.plan_code='free',s.plan_name='Free',s.billing_period='monthly',s.status='active',s.starts_at=NOW(),s.ends_at=NULL,s.last_order_id=NULL,s.updated_at=NOW() WHERE o.gateway_mode<>'live'"))throw new RuntimeException('Could not restore test-activated plans to Free.');
     $restoredPlans=(int)$db->affected_rows;
     if(!$db->query("DELETE FROM bk_subscription_payments WHERE gateway_mode<>'live'"))throw new RuntimeException('Could not delete non-live payment records.');
     $deletedPayments=(int)$db->affected_rows;
     if(!$db->query("DELETE FROM bk_subscription_orders WHERE gateway_mode<>'live'"))throw new RuntimeException('Could not delete non-live order history.');
     $deletedOrders=(int)$db->affected_rows;
     $details='Removed '.$deletedPayments.' non-live payment record(s), '.$deletedOrders.' non-live order(s); restored '.$restoredPlans.' test-linked subscription(s) to Free.';
     $logAction('test_payment_history_cleared',$details);
     $db->commit();
     $notice=$details.' Live payment and order records were preserved.';
    }catch(Throwable $ex){
     $db->rollback();
     error_log('BillKendra test payment cleanup failed: '.$ex->getMessage());
     $error='Cleanup failed and was rolled back. Check the server error log, then retry.';
    }
   }
  }elseif($action==='support_reply'){
   $ticketId=(int)($_POST['ticket_id']??0);$reply=trim((string)($_POST['reply']??''));$status=(string)($_POST['status']??'in_progress');
   $uploadCheck=bk_support_validate_uploads($_FILES['attachments']??[]);
   if(!in_array($status,['open','in_progress','waiting_user','resolved','closed'],true))$status='in_progress';
   if($ticketId<1||$reply===''||mb_strlen($reply)>5000)$error='Choose a ticket and enter a reply (maximum 5,000 characters).';
   elseif($uploadCheck['error'])$error=(string)$uploadCheck['error'];
   else{
    $check=$db->prepare("SELECT user_id FROM bk_support_tickets WHERE id=? LIMIT 1");
    if(!$check)$error='Could not open this support ticket.';
    else{
     $check->bind_param('i',$ticketId);$check->execute();$ticketOwner=$check->get_result()->fetch_assoc();$check->close();
     if(!$ticketOwner)$error='Support ticket not found.';
     else{
      $senderName='BillKendra Support';$adminId=(int)$user['id'];
      $msg=$db->prepare("INSERT INTO bk_support_messages (ticket_id,sender_type,sender_user_id,sender_name,message) VALUES (?,'admin',?,?,?)");
      if(!$msg)$error='Could not save the support reply.';
      else{
       $msg->bind_param('iiss',$ticketId,$adminId,$senderName,$reply);
       if(!$msg->execute())$error='Could not save the support reply.';
       else{$adminMessageId=(int)$msg->insert_id;$attachmentWarning=bk_support_save_attachments($db,$ticketId,$adminMessageId,$adminId,$uploadCheck['items']);if($attachmentWarning)$_SESSION['bk_support_attachment_notice']=$attachmentWarning;}
       $msg->close();
       if($error===''){
        $up=$db->prepare("UPDATE bk_support_tickets SET status=?,updated_at=NOW() WHERE id=?");
        if($up){$up->bind_param('si',$status,$ticketId);$up->execute();$up->close();}
        $notice='Reply sent for support ticket #'.$ticketId.'.';
        $logAction('support_reply_sent','Ticket #'.$ticketId.'; status '.$status,(int)$ticketOwner['user_id']);
       }
      }
     }
    }
   }
  }elseif($action==='grant_plan'){
   $id=(int)($_POST['id']??0);$planId=(int)($_POST['plan_id']??0);$months=max(1,min(36,(int)($_POST['months']??1)));
   $st=$db->prepare("SELECT code,name FROM bk_plan_catalog WHERE id=? AND is_active=1 LIMIT 1");
   if(!$st)$error='Plan lookup failed. Please retry.';
   else{
    $st->bind_param('i',$planId);$st->execute();$pl=$st->get_result()->fetch_assoc();$st->close();
    $check=$db->prepare("SELECT id FROM bk_users WHERE id=? LIMIT 1");
    if(!$check)$error='User lookup failed. Please retry.';
    else{
     $check->bind_param('i',$id);$check->execute();$target=$check->get_result()->fetch_assoc();$check->close();
     if($id<1||!$target||!$pl)$error='Choose a valid user and active plan.';
     else{
      $db->begin_transaction();
      try{
       if((string)$pl['code']==='free'){
        $stmt=$db->prepare("INSERT INTO bk_user_subscriptions (user_id,plan_id,plan_code,plan_name,billing_period,status,starts_at,ends_at,last_order_id,updated_at) VALUES (?,?,?,?,'monthly','active',NOW(),NULL,NULL,NOW()) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),plan_code='free',plan_name='Free',billing_period='monthly',status='active',starts_at=NOW(),ends_at=NULL,last_order_id=NULL,updated_at=NOW()");
        if(!$stmt)throw new RuntimeException('Free plan query could not be prepared.');
        $stmt->bind_param('iiss',$id,$planId,$pl['code'],$pl['name']);
        if(!$stmt->execute())throw new RuntimeException('Free plan could not be saved.');
        $stmt->close();
       }else{
        if(!bk_subscription_activate($db,$id,$planId,(string)$pl['code'],(string)$pl['name'],'admin_grant',$months,null))throw new RuntimeException('Subscription record could not be saved.');
       }
       $db->commit();
       $notice='Plan access updated for user #'.$id.' to '.$pl['name'].'.';
       $logAction('manual_plan_grant','Granted '.$pl['name'].' for '.$months.' month(s)',$id);
      }catch(Throwable $ex){$db->rollback();error_log('BillKendra manual plan grant failed: '.$ex->getMessage());$error='Plan change failed while saving. Please check the server error log and retry.';}
     }
    }
   }
  }
 }
 if($error==='')bk_redirect('/admin/?tab='.rawurlencode($tab).'&saved=1');
}
if(!empty($_SESSION['bk_support_attachment_notice'])){$notice=trim($notice.' '.(string)$_SESSION['bk_support_attachment_notice']);unset($_SESSION['bk_support_attachment_notice']);}
if(isset($_GET['saved']))$notice=trim($notice.' Changes saved successfully.');
$scalar=static function(string $sql)use($db):float{$r=$db->query($sql);$row=$r?$r->fetch_row():null;return (float)($row[0]??0);};
$totalUsers=(int)$scalar("SELECT COUNT(*) FROM bk_users");
$activeUsers=(int)$scalar("SELECT COUNT(*) FROM bk_users WHERE status='active'");
$paidTotal=$scalar("SELECT COALESCE(SUM(amount_paise),0) FROM bk_subscription_orders WHERE status='paid' AND gateway='razorpay' AND gateway_mode='live'");
$activeSubs=(int)$scalar("SELECT COUNT(*) FROM bk_user_subscriptions WHERE status='active' AND (ends_at IS NULL OR ends_at>=NOW())");
$plans=[];$r=$db->query("SELECT * FROM bk_plan_catalog ORDER BY sort_order,id");if($r)while($x=$r->fetch_assoc())$plans[]=$x;
$users=[];$search=trim((string)($_GET['q']??''));$like='%'.$search.'%';$st=$db->prepare("SELECT u.id,u.name,u.email,u.phone,u.status,u.created_at,COALESCE(pc.name,s.plan_name) AS plan_name,s.plan_code,s.status sub_status,s.ends_at,po.id latest_paid_order_id,po.plan_name latest_paid_plan,po.plan_code latest_paid_code,po.paid_at latest_paid_at,po.duration_months latest_paid_months FROM bk_users u LEFT JOIN bk_user_subscriptions s ON s.user_id=u.id LEFT JOIN bk_plan_catalog pc ON pc.id=s.plan_id LEFT JOIN (SELECT o.* FROM bk_subscription_orders o INNER JOIN (SELECT user_id,MAX(id) max_id FROM bk_subscription_orders WHERE status='paid' AND ((gateway='razorpay' AND gateway_mode='live') OR gateway='coupon') GROUP BY user_id) latest ON latest.max_id=o.id) po ON po.user_id=u.id WHERE (?='' OR u.name LIKE ? OR u.email LIKE ?) ORDER BY u.id DESC LIMIT 250");$st->bind_param('sss',$search,$like,$like);$st->execute();$rr=$st->get_result();while($x=$rr->fetch_assoc())$users[]=$x;$st->close();$loginSearch=trim((string)($_GET['login_q']??''));$loginLike='%'.$loginSearch.'%';$loginRows=[];
$loginStmt=$db->prepare("SELECT d.id,d.device_label,d.ip_address,d.user_agent,d.created_at,d.last_seen_at,d.revoked_at,u.id user_id,u.name,u.email,u.phone,u.status account_status,COALESCE(pc.name,s.plan_name) AS plan_name FROM bk_user_devices d INNER JOIN bk_users u ON u.id=d.user_id LEFT JOIN bk_user_subscriptions s ON s.user_id=u.id LEFT JOIN bk_plan_catalog pc ON pc.id=s.plan_id WHERE (?='' OR u.name LIKE ? OR u.email LIKE ? OR d.ip_address LIKE ? OR d.device_label LIKE ?) ORDER BY d.last_seen_at DESC,d.id DESC LIMIT 500");
if($loginStmt){$loginStmt->bind_param('sssss',$loginSearch,$loginLike,$loginLike,$loginLike,$loginLike);$loginStmt->execute();$loginResult=$loginStmt->get_result();while($loginRow=$loginResult->fetch_assoc())$loginRows[]=$loginRow;$loginStmt->close();}
$activeDeviceCount=(int)$scalar("SELECT COUNT(*) FROM bk_user_devices WHERE revoked_at IS NULL");
$activeLoginUsers=(int)$scalar("SELECT COUNT(DISTINCT user_id) FROM bk_user_devices WHERE revoked_at IS NULL");
$recentLoginCount=(int)$scalar("SELECT COUNT(*) FROM bk_user_devices WHERE last_seen_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)");
$orders=[];$r=$db->query("SELECT o.*,u.name,u.email FROM bk_subscription_orders o LEFT JOIN bk_users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 250");if($r)while($x=$r->fetch_assoc())$orders[]=$x;
$coupons=[];$r=$db->query("SELECT * FROM bk_subscription_coupons ORDER BY id DESC LIMIT 150");if($r)while($x=$r->fetch_assoc())$coupons[]=$x;
$payments=[];$r=$db->query("SELECT p.*,u.email FROM bk_subscription_payments p LEFT JOIN bk_users u ON u.id=p.user_id WHERE p.status='captured' AND p.gateway_mode='live' ORDER BY p.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$payments[]=$x;
$testPayments=[];$r=$db->query("SELECT p.*,u.email FROM bk_subscription_payments p LEFT JOIN bk_users u ON u.id=p.user_id WHERE p.status='captured' AND p.gateway_mode='test' ORDER BY p.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$testPayments[]=$x;
$legacyPayments=[];$r=$db->query("SELECT p.*,u.email FROM bk_subscription_payments p LEFT JOIN bk_users u ON u.id=p.user_id WHERE p.status='captured' AND p.gateway_mode='unknown' ORDER BY p.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$legacyPayments[]=$x;
$toolOrders=[];$r=$db->query("SELECT o.*,u.name,u.email FROM bk_tools_pass_orders o LEFT JOIN bk_users u ON u.id=o.user_id WHERE o.tool_slug<>'' ORDER BY o.id DESC LIMIT 150");if($r)while($x=$r->fetch_assoc())$toolOrders[]=$x;
$supportTickets=[];$supportStmt=$db->query("SELECT t.*,u.name,u.email,u.phone,COALESCE(p.name,s.plan_name,t.plan_code) AS current_plan FROM bk_support_tickets t LEFT JOIN bk_users u ON u.id=t.user_id LEFT JOIN bk_user_subscriptions s ON s.user_id=u.id LEFT JOIN bk_plan_catalog p ON p.id=s.plan_id ORDER BY FIELD(t.priority,'high','priority','standard'),FIELD(t.status,'open','in_progress','waiting_user','resolved','closed'),t.updated_at DESC LIMIT 200");if($supportStmt)while($x=$supportStmt->fetch_assoc())$supportTickets[]=$x;
$supportOpen=(int)$scalar("SELECT COUNT(*) FROM bk_support_tickets WHERE status IN ('open','in_progress')");
$supportFeedback=(int)$scalar("SELECT COUNT(*) FROM bk_support_tickets WHERE request_type='feedback' AND status NOT IN ('resolved','closed')");
$supportPriority=(int)$scalar("SELECT COUNT(*) FROM bk_support_tickets WHERE priority IN ('priority','high') AND status NOT IN ('resolved','closed')");
$audit=[];$r=$db->query("SELECT a.*,u.email admin_email,t.email target_email FROM bk_subscription_audit a LEFT JOIN bk_users u ON u.id=a.admin_user_id LEFT JOIN bk_users t ON t.id=a.target_user_id ORDER BY a.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$audit[]=$x;
$money=static fn($p)=>'₹'.number_format(((int)$p)/100,2);
$e=static fn($v)=>bk_e($v);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Super Admin | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f2;color:#203128;font:13px system-ui,Arial}.top{height:60px;background:#172c22;color:#fff;display:flex;align-items:center;padding:0 24px;gap:20px}.brand{font-size:20px;font-weight:850;text-decoration:none;color:#fff}.brand b{color:#bde58d}.top small{color:#c6d4c9}.top .right{margin-left:auto;display:flex;gap:12px;align-items:center}.top a{color:#fff;text-decoration:none}.layout{display:grid;grid-template-columns:215px minmax(0,1fr);min-height:calc(100vh - 60px)}aside{background:#fff;border-right:1px solid #e1e8e1;padding:18px 12px}.side-label{font-size:9px;font-weight:850;color:#99a49c;letter-spacing:1.4px;padding:8px 10px}.side a{display:flex;align-items:center;gap:10px;padding:11px 10px;margin:2px 0;color:#526157;text-decoration:none;border-radius:6px;font-weight:650}.side a.active,.side a:hover{background:#eaf4ec;color:#236b45}.main{padding:25px;min-width:0}.heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px}.heading h1{font-size:23px;margin:0 0 5px}.muted{color:#7d8980}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:15px}.card{background:#fff;border:1px solid #e1e8e1;border-radius:9px;padding:16px;margin-bottom:14px;min-width:0}.metric small{color:#7e8b81}.metric strong{display:block;font-size:23px;margin-top:7px}.metric i{float:right;color:#35875a;font-size:19px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.card h2{font-size:14px;margin:0 0 13px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:700px}th,td{text-align:left;padding:10px 9px;border-bottom:1px solid #edf1ed;white-space:nowrap;font-size:11px}th{color:#7c887f;background:#fafcfa;font-weight:800}.field{display:grid;gap:5px;margin-bottom:10px}.field label{font-size:11px;font-weight:750;color:#59665d}.field input,.field select,.field textarea{width:100%;padding:9px 10px;border:1px solid #dce5dd;border-radius:6px;font:inherit;background:#fff;color:#25372c}.field textarea{min-height:90px;resize:vertical}.row2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.btn{border:0;border-radius:6px;background:#176b4b;color:#fff;padding:9px 13px;font-size:11px;font-weight:800;cursor:pointer}.btn.secondary{background:#eef4ef;color:#2d6846;border:1px solid #d8e6da}.btn.danger{background:#a9443b}.notice,.error{padding:10px 13px;border-radius:6px;margin-bottom:13px}.notice{background:#e9f5eb;color:#236640}.error{background:#fff0ef;color:#9d3732}.pill{display:inline-block;border-radius:20px;padding:4px 8px;background:#eef3ef;color:#526157;font-size:10px;font-weight:800}.pill.ok{background:#e7f4e9;color:#287447}.pill.bad{background:#fff0ef;color:#a5453d}.actions{display:flex;align-items:center;gap:7px}.note{font-size:11px;line-height:1.6;color:#7b887f}.tab-title{font-size:18px;font-weight:850;margin:0 0 14px}
@media(max-width:900px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.layout{grid-template-columns:175px minmax(0,1fr)}.main{padding:18px}}
@media(max-width:650px){.top{padding:0 13px}.top small{display:none}.layout{display:block}aside{padding:7px 9px;border-right:0;border-bottom:1px solid #e1e8e1;overflow:auto}.side{display:flex;gap:4px;min-width:max-content}.side-label{display:none}.side a{padding:9px 11px;font-size:11px}.main{padding:14px 10px}.cards{gap:8px}.card{padding:12px}.metric strong{font-size:19px}.grid,.row2{grid-template-columns:1fr}.heading h1{font-size:20px}}

/* BillKendra shared Sky Blue admin theme */
:root{--bk-page:#dceef7;--bk-panel:#eaf5fb;--bk-head:#c5e2f1;--bk-menu:#cfe7f4;--bk-input:#f5fbff;--bk-border:#9fc5da;--bk-text:#172b20;--bk-green:#176b4b}
html,body{background:var(--bk-page)!important;color:var(--bk-text)!important;font-size:15px!important;line-height:1.55}
.top,.topbar,.header{background:var(--bk-head)!important;color:var(--bk-text)!important;border-bottom:1px solid var(--bk-border)!important}
.top a,.top small,.top .brand,.topbar a,.header a{color:var(--bk-text)!important}
.brand b{color:var(--bk-green)!important}
.layout{background:var(--bk-page)!important}
aside,.sidebar{background:var(--bk-menu)!important;border-color:var(--bk-border)!important}
.side-label{color:#385b4c!important;font-size:12px!important}
.side a{color:var(--bk-text)!important;font-size:14px!important;padding:12px!important}
.side a.active,.side a:hover{background:#b9dceb!important;color:#124c35!important}
.main,.wrap{background:var(--bk-page)!important;color:var(--bk-text)!important}
.card,.panel,.metric-card,.box{background:var(--bk-panel)!important;border:1px solid var(--bk-border)!important;color:var(--bk-text)!important;box-shadow:0 2px 7px #31566a0c!important}
.card h2,.panel h2,.heading h1,.tab-title{color:var(--bk-text)!important}
.muted,.note,.metric small{color:#405c50!important}
th{background:var(--bk-head)!important;color:#172b20!important}td{color:#172b20!important;border-color:#c6dce8!important}tr:nth-child(even) td{background:#e2f0f8!important}
.field label{color:#203d30!important;font-size:14px!important}
.field input,.field select,.field textarea,input,select,textarea{background:var(--bk-input)!important;color:#172b20!important;border:1px solid var(--bk-border)!important;font-size:15px!important;min-height:42px}
.field textarea,textarea{min-height:90px}
.btn,.button{background:var(--bk-green)!important;color:#fff!important;font-size:14px!important;min-height:40px}
.btn.secondary{background:#d4eaf5!important;color:#173c2b!important;border:1px solid var(--bk-border)!important}
.notice{background:#d9f0e3!important;color:#174c31!important;border:1px solid #9bcdb0!important}.error{background:#fff0ed!important;color:#8e2f27!important}
.pill{background:#d5eaf4!important;color:#173d2c!important}.pill.ok{background:#d5efdf!important;color:#175333!important}.pill.bad{background:#ffe5e1!important;color:#8e3028!important}
@media(max-width:650px){.side a{font-size:13px!important}.main,.wrap{padding:14px 10px!important}}

/* Permanent split layout: shortcuts stay visible while admin content scrolls */
.layout{display:grid!important;grid-template-columns:230px minmax(0,1fr)!important;align-items:start!important;min-height:calc(100vh - 60px)!important}
.layout>aside{position:sticky!important;top:0!important;height:calc(100vh - 60px)!important;min-height:calc(100vh - 60px)!important;overflow-y:auto!important;overflow-x:hidden!important;align-self:start!important}
.layout>.main{min-width:0!important;min-height:calc(100vh - 60px)!important}
@media(max-width:900px){.layout{grid-template-columns:205px minmax(0,1fr)!important}}
@media(max-width:650px){.layout{display:block!important}.layout>aside{position:sticky!important;top:0!important;height:auto!important;min-height:0!important;z-index:50!important;overflow-x:auto!important;overflow-y:hidden!important}.layout>.main{min-height:0!important}}
</style></head><body><header class="top"><a class="brand" href="/admin/"><b>B</b>illKendra <span style="font-size:12px;color:#c5d5c9">/ SUPER ADMIN</span></a><div class="right"><small>Signed in: <?= $e($user['email']) ?></small><a href="/dashboard.php">Open App</a><a href="/logout.php">Logout</a></div></header><div class="layout"><aside><div class="side-label">CONTROL CENTER</div><nav class="side"><a href="/admin/tools-pricing.php" style="display:flex;align-items:center;gap:10px;padding:11px 10px;margin:2px 0;color:#526157;text-decoration:none;border-radius:6px;font-weight:650"><i class="bi bi-grid-3x3-gap"></i>Tools Pricing &amp; Access</a><a href="/admin/analytics.php" style="display:flex;align-items:center;gap:10px;padding:11px 10px;margin:2px 0;color:#526157;text-decoration:none;border-radius:6px;font-weight:650"><i class="bi bi-activity"></i>Website Analytics · Live</a><?php foreach(['overview'=>'Overview','tiles'=>'App Tiles','menu'=>'Menu Editor','purchase_columns'=>'Purchase Columns','pos_settings'=>'Sales POS Settings','users'=>'Users & Accounts','logins'=>'Login & Devices','plans'=>'Plans & Pricing','orders'=>'Orders & Payments','coupons'=>'Discount Coupons','seasonal'=>'Seasonal Offers','ads'=>'Ad Network Settings','gateway'=>'Payment Gateway','support'=>'Support Inbox','activity'=>'Audit Activity'] as $key=>$label):?><a class="<?=$tab===$key?'active':''?>" href="/admin/?tab=<?=$key?>"><i class="bi bi-<?=['overview'=>'speedometer2','tiles'=>'grid-3x3-gap','menu'=>'list-nested','purchase_columns'=>'columns-gap','pos_settings'=>'sliders','users'=>'people','logins'=>'pc-display','plans'=>'layers','orders'=>'receipt','coupons'=>'ticket-perforated','seasonal'=>'calendar-event','ads'=>'megaphone','gateway'=>'shield-lock','support'=>'chat-dots','activity'=>'clock-history'][$key]?>"></i><?=$e($label)?></a><?php endforeach;?></nav></aside><main class="main"><div class="heading"><div><h1><?= $e(ucwords(str_replace('_',' ',$tab))) ?></h1><div class="muted">BillKendra subscription and platform administration.</div></div><span class="pill ok">Super Admin verified</span></div>
<?php if($notice):?><div class="notice"><?=$e($notice)?></div><?php endif;?><?php if($error):?><div class="error"><?=$e($error)?></div><?php endif;?>
<?php if($tab==='overview'):?><section class="cards"><?php foreach([['Total users',$totalUsers,'people'],['Active accounts',$activeUsers,'person-check'],['Active subscriptions',$activeSubs,'gem'],['Live collected payments',$money($paidTotal),'currency-rupee']] as $m):?><div class="card metric"><i class="bi bi-<?=$e($m[2])?>"></i><small><?=$e($m[0])?></small><strong><?=$e($m[1])?></strong></div><?php endforeach;?></section><div class="grid"><section class="card"><h2>Plan distribution</h2><?php $dist=$db->query("SELECT COALESCE(p.name,s.plan_name) AS plan_name,COUNT(*) total FROM bk_user_subscriptions s LEFT JOIN bk_plan_catalog p ON p.id=s.plan_id GROUP BY COALESCE(p.name,s.plan_name) ORDER BY total DESC");if($dist&&$dist->num_rows):while($d=$dist->fetch_assoc()):?><div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid #edf1ed"><span><?=$e($d['plan_name'])?></span><strong><?=$e($d['total'])?></strong></div><?php endwhile;else:?><p class="muted">No subscription data yet.</p><?php endif;?></section><section class="card"><h2>Gateway readiness</h2><p><span class="pill <?=defined('BK_RAZORPAY_KEY_ID')&&defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_ID!==''&&BK_RAZORPAY_KEY_SECRET!==''?'ok':'bad'?>"><?=defined('BK_RAZORPAY_KEY_ID')&&defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_ID!==''&&BK_RAZORPAY_KEY_SECRET!==''?'Razorpay configured':'Gateway not configured'?></span></p><p class="note">API secrets are read only from the private Hostinger config.php. Never paste them into this panel or commit them to GitHub.</p><a class="btn secondary" href="/admin/?tab=gateway">Gateway settings</a></section></div>
<?php elseif($tab==='tiles'):$tileRows=[];$tr=$db->query("SELECT tile_key,is_enabled FROM bk_app_tile_settings");if($tr){while($x=$tr->fetch_assoc())$tileRows[$x['tile_key']]=(int)$x['is_enabled'];}?>
<section class="card">
 <h2>App Dashboard Tiles</h2>
 <p class="note">Choose which shortcuts and top-menu groups appear for every user. Dashboard and Masters can also be hidden here. Changes can be previewed instantly; only Super Admin can save them.</p>
 <form method="post" id="appTileForm"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_app_tiles">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:14px 0"><strong>Available app pages (<?=count($tileCatalog)?>)</strong><span class="muted" id="tileSelectedCount"></span></div>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:9px">
   <?php foreach($tileCatalog as $key=>$tile):?><label class="card tile-option" data-tile-key="<?=$e($key)?>" style="display:flex;align-items:center;gap:11px;padding:12px;margin:0;cursor:pointer"><input class="tile-toggle" type="checkbox" name="tiles[<?=$e($key)?>]" value="1" <?=($tileRows[$key]??1)?'checked':''?> style="width:19px;height:19px;flex:0 0 auto"><span style="width:36px;height:36px;border-radius:8px;background:#e7f3ed;color:#176b4b;display:grid;place-items:center;font-size:17px"><i class="bi bi-<?=$e($tile[2])?>"></i></span><span style="min-width:0"><strong style="display:block"><?=$e($tile[0])?></strong><small class="muted"><?=$e($tile[1])?></small></span><span class="muted" style="margin-left:auto;font-size:11px">Show</span></label><?php endforeach;?>
  </div>
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:22px 0 10px"><div><h2 style="margin:0">Live Shortcut Panel Preview</h2><p class="note" style="margin:4px 0 0">This preview updates as you select or clear tiles.</p></div><span id="previewCount" class="muted"></span></div>
  <div class="bk-live-tile-preview"><div class="bk-live-brand">BILLKENDRA</div><div id="tilePreview" class="bk-live-tile-grid"></div></div>
  <button class="btn" style="margin-top:16px">Save Tile Settings</button>
 </form>
</section>
<style>
.bk-live-tile-preview{box-sizing:border-box;width:264px;max-width:100%;height:calc(100vh - 300px);min-height:420px;max-height:650px;overflow-y:auto;overflow-x:hidden;padding:5px 4px 12px;background:#dceef7;border:1px solid #8fb5c9;border-radius:4px;box-shadow:2px 0 9px #27495b20}
.bk-live-brand{height:85px;box-sizing:border-box;display:flex;align-items:center;justify-content:center;margin-bottom:8px;background:#c5e2f1;border:1px solid #9fc5da;border-radius:4px;color:#174f70;font:800 17px Tahoma,"Segoe UI",Arial;letter-spacing:.7px}
.bk-live-tile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:82px;gap:5px}
.bk-live-tile{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:7px;min-width:0;padding:6px 3px;border:1px solid #a9c9da;border-radius:4px;background:linear-gradient(180deg,#fafdff,#e4f1f8);color:#173e54;text-align:center;font:700 11px Tahoma,"Segoe UI",Arial;box-shadow:inset 0 1px #fff,0 1px 2px #294e6020}
.bk-live-tile i{font-size:25px;line-height:1;color:#167b70}
</style>
<script>
(()=>{const form=document.getElementById('appTileForm');if(!form)return;const preview=document.getElementById('tilePreview'),count=document.getElementById('tileSelectedCount'),pc=document.getElementById('previewCount');const update=()=>{const selected=[...form.querySelectorAll('.tile-toggle:checked')];count.textContent=selected.length+' selected';pc.textContent=selected.length+' tiles will appear';preview.replaceChildren();if(!selected.length){const empty=document.createElement('div');empty.style.cssText='grid-column:1/-1;text-align:center;padding:20px;color:#64748b';empty.textContent='No tiles selected';preview.appendChild(empty);return;}const addTile=(title,icon)=>{const card=document.createElement('div');card.className='bk-live-tile';const ic=document.createElement('i');ic.className='bi '+icon;const label=document.createElement('span');label.textContent=title;card.append(ic,label);preview.appendChild(card);};selected.forEach(input=>{const option=input.closest('.tile-option');const icon=option.querySelector('.bi').className;const title=option.querySelector('strong').textContent;addTile(title,icon);});};form.addEventListener('change',e=>{if(e.target.classList.contains('tile-toggle'))update();});update();})();
</script>

<?php elseif($tab==='pos_settings'):?>
<section class="card">
 <h2>Global Sales POS Settings</h2>
 <p class="note">Managed only by Super Admin. These settings apply to Sales POS for every user and business, overriding business-level POS preferences.</p>
 <form method="post" id="bkGlobalSalesPosForm">
  <input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_global_sales_pos">
  <?php foreach($posGlobalGroups as $group):?>
   <div style="padding:13px 0;border-bottom:1px solid #edf1ed"><h2 style="margin:0 0 4px;font-size:15px"><?=$e($group['title'])?></h2><p class="note"><?=$e($group['description'])?></p>
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:8px">
     <?php foreach($group['items'] as $key=>$item):?><label style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px;border:1px solid #e3ebe5;border-radius:6px;background:#fbfdfb"><span><strong><?=$e($item[0])?></strong><small class="muted" style="display:block;margin-top:3px"><?=$e($item[1])?></small></span><input type="checkbox" name="pos_global[<?=$e($key)?>]" value="1" <?=!empty($posGlobalSettings[$key])?'checked':''?> style="width:19px;height:19px;flex:0 0 auto"></label><?php endforeach;?>
    </div>
   </div>
  <?php endforeach;?>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;padding:16px 0">
   <label class="field">Selling Price<select name="price_basis" style="padding:10px;border:1px solid #dce5dd;border-radius:6px"><option value="mrp" <?=$posGlobalSettings['price_basis']==='mrp'?'selected':''?>>MRP</option><option value="sale_rate" <?=$posGlobalSettings['price_basis']==='sale_rate'?'selected':''?>>Sale Rate</option></select></label>
   <label class="field">Default Payment Mode<select name="default_payment_mode" style="padding:10px;border:1px solid #dce5dd;border-radius:6px"><?php foreach(['Cash','UPI','Card'] as $mode):?><option value="<?=$mode?>" <?=$posGlobalSettings['default_payment_mode']===$mode?'selected':''?>><?=$mode?></option><?php endforeach;?></select></label>
  </div>
  <button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Save Sales POS Settings</button>
 </form>
</section>
<?php elseif($tab==='purchase_columns'):
$purchaseColumnDefaults=["Product Name *","SKU","Barcode","HSN","Category","Brand","Color","Size","Unit","Qty","Purchase Rate (before GST)","Sale Rate","GST %","MRP","Extra Field 1","Extra Field 2","Extra Field 3","Description","Image URL","Tags","Minimum Stock","Reorder Level","Opening Stock","Rack / Shelf","Fabric","Pattern","Fit","Gender","Season","Design No.","Wholesale Rate","Discount %","Style No.","Less: Discount (₹)","CGST %","CGST Amount (₹)","SGST %","SGST Amount (₹)","IGST %","IGST Amount (₹)","Net Amount (Auto)","Est. Profit (Auto)","Remove"];
$purchaseSaved=['visible'=>array_keys($purchaseColumnDefaults),'labels'=>$purchaseColumnDefaults,'order'=>array_keys($purchaseColumnDefaults)];
$pcs=$db->query("SELECT setting_value FROM bk_subscription_settings WHERE setting_key='purchase_columns_global' LIMIT 1");if($pcs&&($pcrow=$pcs->fetch_assoc())){$pcval=json_decode((string)$pcrow['setting_value'],true);if(is_array($pcval)){$purchaseSaved=array_merge($purchaseSaved,$pcval);if((int)($pcval['version']??1)<2){$legacyToCurrent=[32=>34,33=>35,34=>36,35=>37,36=>32,37=>33];foreach(['visible','order'] as $listKey){if(is_array($purchaseSaved[$listKey]??null))$purchaseSaved[$listKey]=array_map(static fn($x)=>(int)($legacyToCurrent[(int)$x]??$x),$purchaseSaved[$listKey]);}if(is_array($purchaseSaved['labels']??null)){$mappedLabels=[];foreach($purchaseSaved['labels'] as $ix=>$label){$mappedLabels[$legacyToCurrent[(int)$ix]??(int)$ix]=$label;}$purchaseSaved['labels']=$mappedLabels;}}if((int)($pcval['version']??1)<3){$expandTax=static function($ix){$ix=(int)$ix;if($ix===34)return [34,35,36,37,38,39];if($ix===35)return [40];if($ix===36)return [41];if($ix===37)return [42];return [$ix];};foreach(['visible','order'] as $listKey){$expanded=[];if(is_array($purchaseSaved[$listKey]??null))foreach($purchaseSaved[$listKey] as $ix)foreach($expandTax($ix) as $mapped)$expanded[]=$mapped;$purchaseSaved[$listKey]=array_values(array_unique($expanded));}if(is_array($purchaseSaved['labels']??null)){$mappedLabels=[];foreach($purchaseSaved['labels'] as $ix=>$label){foreach($expandTax($ix) as $mapped){if($mapped<34||$mapped>39)$mappedLabels[$mapped]=$label;}}$purchaseSaved['labels']=$mappedLabels;}}}}
$purchaseVisible=array_flip(array_map('intval',is_array($purchaseSaved['visible'])?$purchaseSaved['visible']:[]));$purchaseOrder=array_flip(array_map('intval',is_array($purchaseSaved['order'])?$purchaseSaved['order']:[]));
?>
<section class="card">
 <h2>Global Purchase Invoice Columns</h2>
 <p class="note">Drag rows using the grip icon to set the column order. You can also show/hide columns and rename labels. These settings apply to every user's Add Purchase Invoice page. Extra Field 1–3 correspond to the business-type-specific fields shown by the app.</p>
 <form method="post" id="bkPurchaseColumnsForm"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_purchase_columns">
 <div class="tablewrap"><table id="bkPurchaseColumnsTable"><thead><tr><th style="width:42px">Move</th><th>Show</th><th>Default Column</th><th>Display Label</th><th style="width:85px">Order</th></tr></thead><tbody id="bkPurchaseColumnsBody">
 <?php foreach($purchaseColumnDefaults as $i=>$col):?><tr data-column-row="<?=$i?>"><td><span class="bk-purchase-grip" title="Drag to reorder" aria-label="Drag to reorder">⠿</span></td><td><input type="checkbox" name="column_visible[<?=$i?>]" value="1" <?=isset($purchaseVisible[$i])?'checked':''?>></td><td><?=$e($col)?></td><td><input style="width:100%;min-width:150px;padding:9px;border:1px solid #dce4dd;border-radius:6px" name="column_labels[<?=$i?>]" maxlength="80" value="<?=$e($purchaseSaved['labels'][$i]??$col)?>"></td><td><input class="bk-purchase-order" type="number" min="1" max="999" name="column_order[<?=$i?>]" value="<?=isset($purchaseOrder[$i])?$purchaseOrder[$i]+1:$i+1?>" style="width:75px;padding:8px;border:1px solid #dce4dd;border-radius:6px"></td></tr><?php endforeach;?>
 </tbody></table></div><button class="btn" style="margin-top:14px">Save Global Purchase Settings</button></form>
 <style>#bkPurchaseColumnsBody tr{cursor:default}#bkPurchaseColumnsBody tr.bk-purchase-dragging{opacity:.4;background:#eaf4ec}#bkPurchaseColumnsBody tr.bk-purchase-over{outline:2px dashed #176b4b;outline-offset:-2px}#bkPurchaseColumnsBody .bk-purchase-grip{display:inline-block;font-size:24px;line-height:1;color:#47718a;cursor:grab;user-select:none;touch-action:none}#bkPurchaseColumnsBody .bk-purchase-grip:active{cursor:grabbing}</style>
 <script>(()=>{const body=document.getElementById('bkPurchaseColumnsBody');const form=document.getElementById('bkPurchaseColumnsForm');if(!body||!form)return;let dragged=null;let pointerId=null;let startY=0;const rows=()=>[...body.querySelectorAll('tr[data-column-row]')];const renumber=()=>rows().forEach((row,index)=>{const input=row.querySelector('.bk-purchase-order');if(input)input.value=index+1;});const finish=()=>{if(!dragged)return;rows().forEach(row=>row.classList.remove('bk-purchase-dragging','bk-purchase-over'));dragged=null;pointerId=null;renumber();};rows().sort((a,b)=>Number(a.querySelector('.bk-purchase-order')?.value||999)-Number(b.querySelector('.bk-purchase-order')?.value||999)).forEach(row=>body.appendChild(row));renumber();body.querySelectorAll('.bk-purchase-grip').forEach(grip=>{grip.addEventListener('pointerdown',e=>{if(e.pointerType==='mouse'&&e.button!==0)return;e.preventDefault();dragged=grip.closest('tr[data-column-row]');if(!dragged)return;pointerId=e.pointerId;startY=e.clientY;dragged.classList.add('bk-purchase-dragging');});});document.addEventListener('pointermove',e=>{if(!dragged||pointerId!==e.pointerId)return;e.preventDefault();const target=document.elementFromPoint(e.clientX,e.clientY)?.closest('#bkPurchaseColumnsBody tr[data-column-row]');if(!target||target===dragged)return;const rect=target.getBoundingClientRect();const before=e.clientY<rect.top+rect.height/2;body.insertBefore(dragged,before?target:target.nextSibling);rows().forEach(row=>row.classList.remove('bk-purchase-over'));target.classList.add('bk-purchase-over');},{passive:false});document.addEventListener('pointerup',e=>{if(dragged&&pointerId===e.pointerId)finish();});document.addEventListener('pointercancel',e=>{if(dragged&&pointerId===e.pointerId)finish();});form.addEventListener('submit',renumber);})();</script>
</section>
<?php elseif($tab==='menu'):?>
<?php $menuOrder=array_keys($menuRows);usort($menuOrder,static fn($x,$y)=>(int)($menuRows[$x]['sort_order']??0)<=>(int)($menuRows[$y]['sort_order']??0));?>
<section class="card">
 <h2>Menu Structure</h2>
 <p class="note">WordPress-style menu structure: every submenu appears directly underneath its parent menu. Drag parent groups to reorder menus and drag submenu items within their parent. Rename or hide any item. Page permissions remain unchanged.</p>
 <form method="post" id="bkMenuEditor"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_app_menu">
 <div id="bkMenuTree" class="bk-menu-tree">
 <?php foreach($menuOrder as $mk):$mi=$menuRows[$mk]??[];?>
 <div class="bk-menu-group" draggable="true" data-key="<?=$e($mk)?>">
  <div class="bk-menu-edit-row">
   <span class="bk-menu-drag" title="Drag menu" aria-label="Drag menu"><i class="bi bi-grip-vertical"></i></span>
   <strong><?=$e($menuCatalog[$mk])?></strong>
   <input type="text" name="menu_labels[<?=$e($mk)?>]" maxlength="60" value="<?=$e($mi['item_label']??$menuCatalog[$mk])?>" aria-label="Menu label">
   <label class="bk-menu-show"><input type="checkbox" name="menu_enabled[<?=$e($mk)?>]" value="1" <?=((int)($mi['is_enabled']??1)===1)?'checked':''?>> Show</label>
   <input type="hidden" name="menu_order[]" value="<?=$e($mk)?>">
  </div>
  <?php if(true):$items=[];foreach($submenuCatalog as $defaultParent=>$defaultItems){foreach($defaultItems as $subKey=>$defaultLabel){$actualParent=(string)($submenuRows['_by_key'][$subKey]['parent_key']??$defaultParent);if($actualParent===$mk)$items[$subKey]=$defaultLabel;}}foreach(($submenuRows[$mk]??[]) as $savedKey=>$savedRow){if(!isset($items[$savedKey]))$items[$savedKey]=(string)$savedRow['item_label'];}$subKeys=array_keys($items);usort($subKeys,static fn($x,$y)=>(int)($submenuRows[$mk][$x]['sort_order']??0)<=>(int)($submenuRows[$mk][$y]['sort_order']??0));?>
  <div class="bk-submenu-tree" data-parent="<?=$e($mk)?>">
   <?php foreach($subKeys as $sk):$sub=$submenuRows['_by_key'][$sk]??[];?>
   <div class="bk-submenu-edit-row" draggable="true">
    <span class="bk-submenu-grip" title="Drag submenu"><i class="bi bi-grip-vertical"></i></span>
    <strong><?=$e($items[$sk])?></strong>
    <input type="text" maxlength="80" name="submenu_labels[<?=$e($sk)?>]" value="<?=$e($sub['item_label']??$items[$sk])?>" aria-label="Submenu label">
    <label class="bk-menu-show"><input type="checkbox" name="submenu_enabled[<?=$e($sk)?>]" value="1" <?=((int)($sub['is_enabled']??1)===1)?'checked':''?>> Show</label>
    <label class="bk-submenu-parent">Parent <select class="bk-submenu-parent-select" name="submenu_parent[<?=$e($sk)?>]" aria-label="Move submenu to menu"><?php foreach($menuCatalog as $parentId=>$parentName):?><option value="<?=$e($parentId)?>" <?=($parentId===$mk?'selected':'')?>><?=$e($parentName)?></option><?php endforeach;?></select></label>
    <input type="hidden" name="submenu_order[<?=$e($mk)?>][]" value="<?=$e($sk)?>">
   </div>
   <?php endforeach;?>
  </div>
  <?php endif;?>
 </div>
 <?php endforeach;?>
 </div>
 <div class="bk-menu-savebar"><span class="muted">Drag a parent menu with its grip. Drag submenu items inside their parent menu.</span><button class="btn" type="submit">Save Menu &amp; Submenus Together</button></div>
 </form>
</section>
<style>
.bk-menu-tree{display:grid;gap:13px}
.bk-menu-group{border:1px solid #9fc5da;border-radius:8px;background:#eaf5fb;padding:9px;cursor:grab}
.bk-menu-group.dragging,.bk-submenu-edit-row.dragging{opacity:.45;border:2px dashed #176b4b}
.bk-menu-edit-row,.bk-submenu-edit-row{display:grid;grid-template-columns:34px minmax(130px,190px) minmax(150px,1fr) auto;align-items:center;gap:11px;padding:7px}
.bk-menu-drag,.bk-submenu-grip{font-size:21px;color:#47718a;text-align:center;cursor:grab}
.bk-menu-edit-row input[type=text],.bk-submenu-edit-row input[type=text]{width:100%;min-width:0;padding:10px;border:1px solid #9fc5da;border-radius:5px;background:#f5fbff;color:#172b20;font-size:15px}
.bk-menu-show{display:flex;align-items:center;gap:6px;white-space:nowrap}
.bk-submenu-tree{margin:8px 0 2px 44px;padding:8px 8px 3px 15px;border-left:3px solid #8eb9a4;display:grid;gap:6px;background:#f4faff;border-radius:0 6px 6px 0}
.bk-submenu-edit-row{grid-template-columns:28px minmax(120px,180px) minmax(140px,1fr) auto;border:1px solid #c4dce9;border-radius:6px;background:#fff}
.bk-menu-savebar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:18px;padding-top:14px;border-top:1px solid #9fc5da}
@media(max-width:650px){.bk-menu-edit-row,.bk-submenu-edit-row{grid-template-columns:28px 1fr auto}.bk-menu-edit-row strong,.bk-submenu-edit-row strong{grid-column:2}.bk-menu-edit-row input[type=text],.bk-submenu-edit-row input[type=text]{grid-column:2/4}.bk-submenu-tree{margin-left:20px;padding-left:8px}.bk-menu-savebar{align-items:stretch}.bk-menu-savebar button{width:100%}}
</style>
<script>
(()=>{const tree=document.getElementById('bkMenuTree');if(!tree)return;const syncRow=row=>{const select=row.querySelector('.bk-submenu-parent-select');const key=row.querySelector('input[type=hidden]');if(!select||!key)return;const target=tree.querySelector('.bk-submenu-tree[data-parent="'+select.value+'"]');if(target&&row.parentElement!==target){target.appendChild(row);}key.name='submenu_order['+select.value+'][]';};tree.querySelectorAll('.bk-submenu-parent-select').forEach(select=>select.addEventListener('change',()=>syncRow(select.closest('.bk-submenu-edit-row'))));let parentDrag=null;tree.querySelectorAll(':scope > .bk-menu-group').forEach(group=>{group.addEventListener('dragstart',e=>{if(e.target.closest('.bk-submenu-edit-row'))return;parentDrag=group;group.classList.add('dragging');e.dataTransfer.effectAllowed='move';});group.addEventListener('dragend',()=>{group.classList.remove('dragging');parentDrag=null;});group.addEventListener('dragover',e=>{if(!parentDrag||parentDrag===group)return;e.preventDefault();const r=group.getBoundingClientRect();tree.insertBefore(parentDrag,e.clientY<r.top+r.height/2?group:group.nextSibling);});});tree.querySelectorAll('.bk-submenu-tree').forEach(list=>{list.addEventListener('dragover',e=>{const row=tree.querySelector('.bk-submenu-edit-row.dragging');if(!row)return;e.preventDefault();e.stopPropagation();const target=e.target.closest('.bk-submenu-edit-row');if(target&&target!==row){const r=target.getBoundingClientRect();list.insertBefore(row,e.clientY<r.top+r.height/2?target:target.nextSibling);}else if(!target)list.appendChild(row);const select=row.querySelector('.bk-submenu-parent-select');if(select)select.value=list.dataset.parent;syncRow(row);});list.querySelectorAll('.bk-submenu-edit-row').forEach(row=>{row.addEventListener('dragstart',e=>{e.stopPropagation();row.classList.add('dragging');e.dataTransfer.effectAllowed='move';});row.addEventListener('dragend',()=>row.classList.remove('dragging'));});});document.getElementById('bkMenuEditor').addEventListener('submit',()=>tree.querySelectorAll('.bk-submenu-edit-row').forEach(syncRow));})();
</script>
<?php elseif($tab==='plans'):$discounts=bk_subscription_discounts($db);?><section class="card"><h2>Billing term discounts</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="update_discounts"><div class="row2"><div class="field"><label>6-month discount (%)</label><input type="number" min="0" max="90" step="0.5" name="half_year_discount" value="<?=$e($discounts['half_yearly'])?>"></div><div class="field"><label>Yearly discount (%)</label><input type="number" min="0" max="90" step="0.5" name="yearly_discount" value="<?=$e($discounts['yearly'])?>"></div></div><button class="btn">Save term discounts</button></form></section><p class="note">Edit plan name, monthly price, feature limits, and feature list. These discounts apply at checkout; coupon discounts can also be added.</p><?php foreach($plans as $p):?><form class="card" method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="update_plan"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><div class="heading"><h2><?= $e($p['name']) ?> · <?=$e(strtoupper($p['code']))?></h2><label><input type="checkbox" name="is_active" <?=$p['is_active']?'checked':''?>> Active / available</label></div><div class="row2"><div class="field"><label>Plan name</label><input name="name" required value="<?=$e($p['name'])?>"></div><div class="field"><label>Monthly price (₹)</label><input type="number" min="0" step="1" name="monthly_price" required value="<?=number_format((int)$p['monthly_price_paise']/100,0,'.','')?>"></div></div><div class="field"><label>Description</label><input name="description" value="<?=$e($p['description'])?>"></div><div class="row2"><div class="field"><label>Max products (0 = unlimited)</label><input type="number" min="0" name="max_products" value="<?=(int)$p['max_products']?>"></div><div class="field"><label>Max staff (0 = unlimited)</label><input type="number" min="0" name="max_staff" value="<?=(int)$p['max_staff']?>"></div><div class="field"><label>Max branches (0 = unlimited)</label><input type="number" min="0" name="max_branches" value="<?=(int)$p['max_branches']?>"></div><div class="field"><label>Active devices (mobile / tablet / PC)</label><input type="number" min="1" max="100" name="max_devices" value="<?=(int)($p['max_devices']??1)?>"><small class="muted">Maximum simultaneously signed-in browsers for this account.</small></div><div class="field"><label>Monthly invoices (0 = unlimited)</label><input type="number" min="0" name="monthly_invoices" value="<?=(int)$p['monthly_invoices']?>"></div></div><div class="field"><label>Features (one per line)</label><textarea name="features"><?=$e(implode("\n",json_decode((string)$p['features_json'],true)?:[]))?></textarea></div><button class="btn">Save <?=$e($p['name'])?> Plan</button></form><?php endforeach;?>
<?php elseif($tab==='logins'):?>
<section class="cards">
<div class="card metric"><i class="bi bi-person-check"></i><small>Users currently signed in</small><strong><?=$activeLoginUsers?></strong></div>
<div class="card metric"><i class="bi bi-pc-display"></i><small>Active devices</small><strong><?=$activeDeviceCount?></strong></div>
<div class="card metric"><i class="bi bi-clock-history"></i><small>Devices active in last 24 hours</small><strong><?=$recentLoginCount?></strong></div>
<div class="card metric"><i class="bi bi-shield-check"></i><small>Login records shown</small><strong><?=count($loginRows)?></strong></div>
</section>
<section class="card">
<h2>Login users & device details</h2>
<p class="note">Separate login and device monitoring for all accounts. Active and revoked sessions are listed with captured IP address, browser/device type, account, plan and last activity. IP may represent a network or hosting proxy rather than a precise physical location.</p>
<form method="get" style="display:flex;gap:8px;max-width:650px;margin-bottom:14px"><input type="hidden" name="tab" value="logins"><input style="flex:1;min-width:0;border:1px solid #dce5dd;border-radius:6px;padding:9px" name="login_q" placeholder="Search user, email, IP or device" value="<?=$e($loginSearch)?>"><button class="btn">Search</button><?php if($loginSearch!==''):?><a class="btn secondary" href="/admin/?tab=logins">Clear</a><?php endif;?></form>
<div class="tablewrap"><table style="min-width:1050px"><thead><tr><th>User / Account</th><th>Plan</th><th>Device</th><th>IP Address</th><th>Last Active</th><th>First Registered</th><th>Session Status</th><th>Browser Details</th></tr></thead><tbody>
<?php foreach($loginRows as $lr):$isActive=empty($lr['revoked_at']);?>
<tr><td><strong><?=$e($lr['name'])?></strong><br><?=$e($lr['email'])?><br><small class="muted"><?=$e($lr['phone']??'')?> · #<?=(int)$lr['user_id']?></small><br><span class="pill <?=$lr['account_status']==='active'?'ok':'bad'?>"><?=$e($lr['account_status'])?></span></td>
<td><?=$e($lr['plan_name']??'Free')?></td><td><strong><?=$e($lr['device_label']??'Browser')?></strong></td><td><code><?=$e($lr['ip_address']?:'Not recorded')?></code></td>
<td><?=$e(date('d M Y, h:i A',strtotime($lr['last_seen_at'])))?></td><td><?=$e(date('d M Y, h:i A',strtotime($lr['created_at'])))?></td>
<td><span class="pill <?=$isActive?'ok':'bad'?>"><?=$isActive?'Active / Signed in':'Revoked / Signed out'?></span></td>
<td style="white-space:normal;max-width:270px"><details><summary style="cursor:pointer;color:#286846">View browser info</summary><small class="muted" style="overflow-wrap:anywhere"><?=$e($lr['user_agent']?:'Not recorded')?></small></details></td></tr>
<?php endforeach;?><?php if(!$loginRows):?><tr><td colspan="8" class="muted" style="text-align:center;padding:25px">No login/device records found.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php elseif($tab==='users'):?><section class="card"><form method="get" style="display:flex;gap:8px;max-width:500px;margin-bottom:14px"><input type="hidden" name="tab" value="users"><input style="flex:1;min-width:0;border:1px solid #dce5dd;border-radius:6px;padding:9px" name="q" placeholder="Search name or email" value="<?=$e($search)?>"><button class="btn">Search</button></form><div class="tablewrap"><table><thead><tr><th>ID / User</th><th>Account</th><th>Plan</th><th>Expiry / Reminder</th><th>Created</th><th>Account control</th><th>Manual plan</th></tr></thead><tbody><?php foreach($users as $u):?><tr><td>#<?=(int)$u['id']?> · <?=$e($u['name'])?></td><td><?=$e($u['email'])?><br><span class="pill <?=$u['status']==='active'?'ok':'bad'?>"><?=$e($u['status'])?></span></td><td><?=$e($u['plan_name']??'Free')?><br><small><?=$e($u['sub_status']??'not set')?></small><?php if(!empty($u['latest_paid_order_id'])):?><br><small style="color:#28734b">Latest paid: <?=$e($u['latest_paid_plan'])?> · Order #<?=(int)$u['latest_paid_order_id']?></small><?php endif;?></td><td><?php if(!empty($u['ends_at'])):$daysLeft=(int)ceil((strtotime($u['ends_at'])-time())/86400);?><strong><?=$e(date('d M Y',strtotime($u['ends_at'])))?></strong><br><small class="<?=$daysLeft<=15?'pill bad':'muted'?>"><?=$daysLeft<0?'Expired':($daysLeft===0?'Expires today':$daysLeft.' days left')?><?=$daysLeft>=0&&$daysLeft<=15?' · Reminder window':''?></small><?php else:?><span class="muted">No expiry</span><?php endif;?></td><td><?=$e(date('d M Y',strtotime($u['created_at'])))?></td><td><?php if((int)$u['id']!==(int)$user['id']):?><form method="post" action="/admin/view-as.php" style="margin-bottom:6px"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="start"><input type="hidden" name="user_id" value="<?=(int)$u['id']?>"><button class="btn secondary" type="submit"><i class="bi bi-eye"></i> View as user</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="user_status"><input type="hidden" name="id" value="<?=(int)$u['id']?>"><input type="hidden" name="status" value="<?=$u['status']==='active'?'blocked':'active'?>"><button class="btn <?=$u['status']==='active'?'danger':'secondary'?>"><?=$u['status']==='active'?'Block':'Activate'?></button></form><?php else:?><span class="pill">Current Admin</span><?php endif;?></td><td><form method="post" class="actions"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="grant_plan"><input type="hidden" name="id" value="<?=(int)$u['id']?>"><select name="plan_id" style="max-width:100px;padding:7px;border:1px solid #dce5dd;border-radius:5px"><?php foreach($plans as $pl):?><option value="<?=(int)$pl['id']?>" <?=((string)($u['plan_code']??'free')===(string)$pl['code'])?'selected':''?>><?=$e($pl['name'])?></option><?php endforeach;?></select><input name="months" type="number" min="1" max="36" value="1" style="width:48px;padding:7px;border:1px solid #dce5dd;border-radius:5px"><button class="btn secondary">Grant</button></form><?php if(!empty($u['latest_paid_order_id']) && (string)$u['latest_paid_code']!=='free'):?><form method="post" style="margin-top:6px"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="sync_paid_plan"><input type="hidden" name="id" value="<?=(int)$u['id']?>"><button class="btn" title="Restore this user's plan from their latest paid order">Sync paid plan</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($tab==='support'):?>
<section class="cards">
<div class="card metric"><i class="bi bi-inbox"></i><small>Open / in progress</small><strong><?=$supportOpen?></strong></div>
<div class="card metric"><i class="bi bi-chat-heart"></i><small>Pending feedback</small><strong><?=$supportFeedback?></strong></div>
<div class="card metric"><i class="bi bi-lightning-charge"></i><small>Priority queue</small><strong><?=$supportPriority?></strong></div>
<div class="card metric"><i class="bi bi-list-check"></i><small>Tickets loaded</small><strong><?=count($supportTickets)?></strong></div>
</section>
<section class="card"><h2>Customer Support & Feedback Inbox</h2>
<p class="note">Support commitment: the first reply will be sent within 24–48 hours for every plan. Free requests enter the standard queue, Pro requests receive priority ordering and Business requests receive highest priority. Replies are visible in the customer's Help &amp; Support page.</p>
<div class="tablewrap"><table style="min-width:1100px"><thead><tr><th>Ticket</th><th>Customer / Plan</th><th>Type / Category</th><th>Priority</th><th>Status</th><th>Created / Updated</th><th>Conversation &amp; Reply</th></tr></thead><tbody>
<?php foreach($supportTickets as $sticket):?>
<tr>
<td><strong>#<?=(int)$sticket['id']?></strong><br><span class="muted"><?= $e($sticket['subject']) ?></span></td>
<td><strong><?=$e($sticket['name']??'Unknown user')?></strong><br><?=$e($sticket['email']??'')?><br><span class="pill"><?=$e($sticket['current_plan']??'Free')?></span></td>
<td><?=$sticket['request_type']==='feedback'?'Feedback':'Support' ?><br><small><?=$e(ucwords(str_replace('_',' ',$sticket['category'])))?></small><?php if(!empty($sticket['rating'])):?><br><small>Rating: <?=(int)$sticket['rating']?> / 5</small><?php endif;?></td>
<td><span class="pill <?=$sticket['priority']==='high'?'bad':($sticket['priority']==='priority'?'priority':'')?>"><?=bk_support_priority_label($sticket['priority'])?></span></td>
<td><span class="pill <?=$sticket['status']==='resolved'||$sticket['status']==='closed'?'ok':''?>"><?=$e(ucwords(str_replace('_',' ',$sticket['status'])))?></span></td>
<td><?=$e(date('d M Y H:i',strtotime($sticket['created_at'])))?><br><small>Updated: <?=$e(date('d M Y H:i',strtotime($sticket['updated_at'])))?></small></td>
<td style="white-space:normal;min-width:330px">
<details><summary style="cursor:pointer;color:#236b45;font-weight:800">Open conversation / reply</summary>
<div style="display:grid;gap:7px;margin:10px 0">
<?php $messageStmt=$db->prepare("SELECT id,sender_type,sender_name,message,created_at FROM bk_support_messages WHERE ticket_id=? ORDER BY id ASC");if($messageStmt):$messageTicketId=(int)$sticket['id'];$messageStmt->bind_param('i',$messageTicketId);$messageStmt->execute();$messageRows=$messageStmt->get_result();while($messageRow=$messageRows->fetch_assoc()):?>
<div style="padding:9px;border:1px solid #e6ece6;border-radius:6px;background:<?=$messageRow['sender_type']==='admin'?'#eef6ef':'#fafcfa'?>"><strong style="font-size:10px"><?=$e($messageRow['sender_type']==='admin'?'BillKendra Support':$messageRow['sender_name'])?></strong><small class="muted"> · <?=$e(date('d M Y H:i',strtotime($messageRow['created_at'])))?></small><div style="margin-top:5px;white-space:pre-wrap;overflow-wrap:anywhere"><?=$e($messageRow['message'])?></div><?php $attachmentQuery=$db->prepare("SELECT id,original_name,size_bytes FROM bk_support_attachments WHERE message_id=? ORDER BY id ASC");if($attachmentQuery){$attachmentMessageId=(int)$messageRow['id'];$attachmentQuery->bind_param('i',$attachmentMessageId);$attachmentQuery->execute();$attachmentRows=$attachmentQuery->get_result();while($attachment=$attachmentRows->fetch_assoc()):?><div style="margin-top:6px;font-size:11px"><i class="bi bi-paperclip"></i> <a href="/support-attachment.php?id=<?=(int)$attachment['id']?>"><?=$e($attachment['original_name'])?></a> <small class="muted">(<?=number_format(((int)$attachment['size_bytes'])/1024,0)?> KB)</small></div><?php endwhile;$attachmentQuery->close();}?></div>
<?php endwhile;$messageStmt->close();endif;?>
</div>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="support_reply"><input type="hidden" name="ticket_id" value="<?=(int)$sticket['id']?>">
<div class="field"><label>Reply to customer</label><textarea name="reply" required maxlength="5000" style="width:100%;min-height:75px;padding:9px;border:1px solid #dce5dd;border-radius:5px" placeholder="Write a clear support response…"></textarea></div>
<div class="field"><label>Attach files (optional)</label><input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.csv"><small class="muted">Up to 3 files · 5 MB each.</small></div>
<div class="actions" style="flex-wrap:wrap"><select name="status" style="padding:8px;border:1px solid #dce5dd;border-radius:5px"><option value="in_progress">In progress</option><option value="waiting_user">Waiting for customer</option><option value="resolved">Resolved</option><option value="closed">Close ticket</option><option value="open">Keep open</option></select><button class="btn">Send Reply</button></div>
</form></details></td></tr>
<?php endforeach;?><?php if(!$supportTickets):?><tr><td colspan="7" class="muted" style="text-align:center;padding:25px">No support requests or feedback yet.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php elseif($tab==='orders'):?><section class="card" style="border-color:#efcfad;background:#fffaf3"><h2>Clear historical test transactions</h2><p class="note">This removes every non-Live order and payment record (Test, Unknown and Coupon / zero-payment history), deletes their payment-captured audit entries, and restores any subscription activated from those records to the Free plan. Clearly marked Live records and manual plan grants are preserved. This cannot be undone.</p><form method="post" class="actions" style="flex-wrap:wrap" onsubmit="return confirm('Permanently delete all non-Live payment and order history and restore test-linked plans to Free?');"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="clear_test_payment_history"><input name="confirm_text" required autocomplete="off" placeholder="Type CLEAR TEST PAYMENTS" style="min-width:230px;max-width:300px;padding:9px;border:1px solid #d8c6b4;border-radius:6px"><button class="btn danger" type="submit">Delete old test transactions</button></form></section><section class="card"><h2>Subscription Orders</h2><div class="tablewrap"><table><thead><tr><th>Receipt / Order</th><th>Customer</th><th>Plan / Term</th><th>Original</th><th>Discount</th><th>Paid</th><th>Mode</th><th>Status</th><th>Created</th></tr></thead><tbody><?php foreach($orders as $o):$mode=(string)($o['gateway_mode']??'unknown');$modeLabel=$o['gateway']==='coupon'?'Coupon / No payment':($mode==='live'?'Live':($mode==='test'?'Test':'Legacy / Unknown'));?><tr><td><?=$e($o['receipt'])?><br><small>#<?=(int)$o['id']?> · <?=$e($o['gateway_order_id']??'')?></small></td><td><?=$e($o['name']??'')?><br><?=$e($o['email']??'')?></td><td><?=$e($o['plan_name'])?><br><?=$e($o['billing_period'])?></td><td><?=$e($money($o['original_amount_paise']))?></td><td><?=$e($money($o['discount_amount_paise']))?></td><td><?=$e($money($o['amount_paise']))?></td><td><span class="pill <?=$mode==='live'?'ok':($mode==='test'?'bad':'')?>"><?=$e($modeLabel)?></span></td><td><span class="pill <?=$o['status']==='paid'?'ok':'bad'?>"><?=$e($o['status'])?></span></td><td><?=$e(date('d M Y H:i',strtotime($o['created_at'])))?></td></tr><?php endforeach;?></tbody></table></div><h2 style="margin-top:20px">Live Captured Payments</h2><p class="note">Only verified live-mode Razorpay collections appear here. Test transactions are separated and are not counted as collected revenue.</p><div class="tablewrap"><table><thead><tr><th>Payment ID</th><th>Customer</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($payments as $p):?><tr><td><?=$e($p['gateway_payment_id']??'')?></td><td><?=$e($p['email']??'')?></td><td><?=$e($money($p['amount_paise']))?></td><td><?=$e($p['gateway'])?></td><td><?=$e($p['status'])?></td><td><?=$e($p['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><h2 style="margin-top:20px">Tools Orders &amp; Captured Payments</h2><p class="note">Individual paid-tool purchases are listed separately from Billing subscriptions. If Razorpay shows Captured but the order is still pending, paste its Payment ID here to verify and sync it.</p><form method="post" class="actions" style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="reconcile_tool_payment"><input name="tool_payment_id" required placeholder="Razorpay Payment ID · pay_..." style="min-width:260px;padding:9px;border:1px solid #d8e2d8;border-radius:6px"><button class="btn" type="submit">Verify &amp; Sync Captured Tool Payment</button></form><div class="tablewrap"><table><thead><tr><th>Receipt / Order</th><th>Customer</th><th>Tool</th><th>Term</th><th>Amount</th><th>Mode</th><th>Status</th><th>Paid / Created</th></tr></thead><tbody><?php if(!$toolOrders):?><tr><td colspan="8">No Tools orders yet.</td></tr><?php else:foreach($toolOrders as $to):$tm=(string)($to['gateway_mode']??'unknown');?><tr><td><?=$e($to['receipt'])?><br><small>#<?=(int)$to['id']?> · <?=$e($to['gateway_order_id']??'')?></small><?php if(!empty($to['gateway_payment_id'])):?><br><small><?=$e($to['gateway_payment_id'])?></small><?php endif;?></td><td><?=$e($to['name']??'')?> <br><?=$e($to['email']??'')?></td><td><?=$e($to['tool_slug'])?></td><td><?=$e($to['plan_term'])?></td><td><?=$e($money($to['amount_paise']))?></td><td><?=$e($tm==='live'?'Live':($tm==='test'?'Test':'Unknown'))?></td><td><span class="pill <?=$to['status']==='paid'?'ok':'bad'?>"><?=$e($to['status'])?></span></td><td><?=$e($to['paid_at']?:$to['created_at'])?></td></tr><?php endforeach;endif;?></tbody></table></div><?php if($testPayments):?><h2 style="margin-top:20px">Test Mode Payments</h2><p class="note">Sandbox/test transactions only. These are not real money collected.</p><div class="tablewrap"><table><thead><tr><th>Payment ID</th><th>Customer</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($testPayments as $p):?><tr><td><?=$e($p['gateway_payment_id']??'')?></td><td><?=$e($p['email']??'')?></td><td><?=$e($money($p['amount_paise']))?></td><td><?=$e($p['gateway'])?></td><td><?=$e($p['status'])?></td><td><?=$e($p['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?><?php if($legacyPayments):?><h2 style="margin-top:20px">Unclassified Historical Payments</h2><p class="note">These older records were saved before Test/Live mode tracking. Their environment cannot be confirmed, so they are excluded from live revenue.</p><div class="tablewrap"><table><thead><tr><th>Payment ID</th><th>Customer</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($legacyPayments as $p):?><tr><td><?=$e($p['gateway_payment_id']??'')?></td><td><?=$e($p['email']??'')?></td><td><?=$e($money($p['amount_paise']))?></td><td><?=$e($p['gateway'])?></td><td><?=$e($p['status'])?></td><td><?=$e($p['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php elseif($tab==='coupons'):?><div class="grid"><form class="card" method="post"><h2>Create discount coupon</h2><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="create_coupon"><div class="field"><label>Coupon code</label><input name="code" required maxlength="40" placeholder="WELCOME10"></div><div class="row2"><div class="field"><label>Discount type</label><select name="discount_type"><option value="percent">Percentage (%)</option><option value="fixed">Fixed amount (₹)</option></select></div><div class="field"><label>Discount value</label><input type="number" min="0.01" step="0.01" name="discount_value" required></div></div><div class="field"><label>Maximum redemptions (0 = unlimited)</label><input type="number" min="0" name="max_uses" value="0"></div><div class="field"><label>Expiry date (optional)</label><input type="date" name="expires_at"></div><button class="btn">Create Coupon</button></form><section class="card"><h2>Coupon rules</h2><p class="note">The coupon is applied at checkout in addition to the term discount. Percentage coupons are capped at the order value. Set an expiry date or maximum uses to control a campaign.</p></section></div><section class="card"><h2>Existing coupons</h2><div class="tablewrap"><table><thead><tr><th>Code</th><th>Discount</th><th>Uses</th><th>Expiry</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($coupons as $c):?><tr><td><strong><?=$e($c['code'])?></strong></td><td><?=$e($c['discount_type']==='percent'?$c['discount_value'].'%':'₹'.$c['discount_value'])?></td><td><?=(int)$c['used_count']?> / <?=$c['max_uses']?(int)$c['max_uses']:'∞'?></td><td><?=$e($c['expires_at']?:'No expiry')?></td><td><?=$c['is_active']?'Active':'Inactive'?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="toggle_coupon"><input type="hidden" name="id" value="<?=(int)$c['id']?>"><button class="btn secondary"><?=$c['is_active']?'Disable':'Enable'?></button></form></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($tab==='seasonal'):$seasonalDefaults=['newyear'=>['01-01','01-05',8],'republic'=>['01-23','01-26',7],'valentine'=>['02-10','02-14',5],'holi'=>['03-01','03-10',8],'summer'=>['04-01','05-15',5],'monsoon'=>['06-15','07-15',5],'independence'=>['08-10','08-15',7],'rakhi'=>['08-20','08-30',6],'ganesh'=>['09-01','09-15',6],'navratri'=>['10-01','10-25',8],'diwali'=>['10-26','11-10',10],'winter'=>['12-01','12-15',5],'christmas'=>['12-20','12-26',8],'newyear2'=>['12-27','01-05',8]];$seasonalValues=[];foreach($seasonalDefaults as $sk=>$sv){foreach(['start','end','discount'] as $ix=>$part){$seasonalValues[$sk.'_'.$part]=$sv[$ix];}}$sr=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key REGEXP '^(newyear|republic|valentine|holi|summer|monsoon|independence|rakhi|ganesh|navratri|diwali|winter|christmas|newyear2)_(start|end|discount)$'");if($sr)while($sv=$sr->fetch_assoc())$seasonalValues[$sv['setting_key']]=$sv['setting_value'];?>
<section class="card"><h2>Full-year festival & season offers</h2><p class="note">Recurring MM-DD schedules. Discounts are limited to 10%. Festival dates based on lunar calendars (Holi, Raksha Bandhan, Ganesh Utsav, Navratri and Diwali) can move each year, so update their dates here annually before the festival.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_seasonal_schedule"><div class="grid"><section class="card"><h2>New Year</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="newyear_start" value="<?=$e($seasonalValues['newyear_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="newyear_end" value="<?=$e($seasonalValues['newyear_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="newyear_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['newyear_discount'])?>" required></div></section><section class="card"><h2>Republic Day</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="republic_start" value="<?=$e($seasonalValues['republic_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="republic_end" value="<?=$e($seasonalValues['republic_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="republic_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['republic_discount'])?>" required></div></section><section class="card"><h2>Valentine / Customer Love</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="valentine_start" value="<?=$e($seasonalValues['valentine_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="valentine_end" value="<?=$e($seasonalValues['valentine_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="valentine_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['valentine_discount'])?>" required></div></section><section class="card"><h2>Holi</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="holi_start" value="<?=$e($seasonalValues['holi_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="holi_end" value="<?=$e($seasonalValues['holi_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="holi_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['holi_discount'])?>" required></div></section><section class="card"><h2>Summer Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="summer_start" value="<?=$e($seasonalValues['summer_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="summer_end" value="<?=$e($seasonalValues['summer_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="summer_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['summer_discount'])?>" required></div></section><section class="card"><h2>Monsoon Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="monsoon_start" value="<?=$e($seasonalValues['monsoon_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="monsoon_end" value="<?=$e($seasonalValues['monsoon_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="monsoon_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['monsoon_discount'])?>" required></div></section><section class="card"><h2>Independence Day</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="independence_start" value="<?=$e($seasonalValues['independence_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="independence_end" value="<?=$e($seasonalValues['independence_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="independence_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['independence_discount'])?>" required></div></section><section class="card"><h2>Raksha Bandhan</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="rakhi_start" value="<?=$e($seasonalValues['rakhi_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="rakhi_end" value="<?=$e($seasonalValues['rakhi_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="rakhi_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['rakhi_discount'])?>" required></div></section><section class="card"><h2>Ganesh Utsav</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="ganesh_start" value="<?=$e($seasonalValues['ganesh_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="ganesh_end" value="<?=$e($seasonalValues['ganesh_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="ganesh_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['ganesh_discount'])?>" required></div></section><section class="card"><h2>Navratri & Dussehra</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="navratri_start" value="<?=$e($seasonalValues['navratri_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="navratri_end" value="<?=$e($seasonalValues['navratri_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="navratri_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['navratri_discount'])?>" required></div></section><section class="card"><h2>Diwali Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="diwali_start" value="<?=$e($seasonalValues['diwali_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="diwali_end" value="<?=$e($seasonalValues['diwali_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="diwali_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['diwali_discount'])?>" required></div></section><section class="card"><h2>Winter Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="winter_start" value="<?=$e($seasonalValues['winter_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="winter_end" value="<?=$e($seasonalValues['winter_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="winter_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['winter_discount'])?>" required></div></section><section class="card"><h2>Christmas</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="christmas_start" value="<?=$e($seasonalValues['christmas_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="christmas_end" value="<?=$e($seasonalValues['christmas_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="christmas_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['christmas_discount'])?>" required></div></section><section class="card"><h2>Year End & New Year</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="newyear2_start" value="<?=$e($seasonalValues['newyear2_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="newyear2_end" value="<?=$e($seasonalValues['newyear2_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="newyear2_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['newyear2_discount'])?>" required></div></section></div><button class="btn">Save full-year schedules</button></form></section>
<?php elseif($tab==='ads'):
$adEnabled='0';$adSnippet='';
$ar=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN ('ad_network_enabled','ad_network_desktop_code')");
if($ar)while($av=$ar->fetch_assoc()){if($av['setting_key']==='ad_network_enabled')$adEnabled=(string)$av['setting_value'];if($av['setting_key']==='ad_network_desktop_code')$adSnippet=(string)$av['setting_value'];}
?>
<section class="card">
 <h2>Ad Units · Device & Status Controls</h2>
 <p class="note">हर unit के नीचे उसका पूरा Adsterra code paste करें। Code और PC/Mobile/Active settings एक साथ सेव होंगी। सुरक्षा के लिए code अभी केवल store होगा, website पर execute नहीं होगा।</p>
<?php
 $adUnits=[
  'popunder_1'=>['Popunder','33193071','Popunder'],
  'nativebanner_1'=>['Native Banner','33193072','Image / native placement'],
  'socialbar_1'=>['Social Bar','33193073','Social Bar'],
  'smartlink_1'=>['Smartlink','33193074','Smartlink'],
  '468x60_1'=>['Banner 468×60','33193075','468×60'],
  '300x250_1'=>['Banner 300×250','33193076','300×250'],
  '160x300_1'=>['Banner 160×300','33193077','160×300'],
  '160x600_1'=>['Banner 160×600','33193078','160×600'],
  '320x50_1'=>['Banner 320×50','33193079','320×50'],
  '728x90_1'=>['Banner 728×90','33193080','728×90']
 ];
 $adUnitValues=[];
 $ar=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key LIKE 'adunit\\_%' ESCAPE '\\\\'");
 if($ar)while($av=$ar->fetch_assoc())$adUnitValues[$av['setting_key']]=$av['setting_value'];
 ?>
 <form method="post">
  <input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>">
  <input type="hidden" name="action" value="save_ad_units">
  <div class="tablewrap"><table><thead><tr><th>Ad Unit</th><th>Zone ID</th><th>Status</th><th>PC / Desktop</th><th>Mobile</th></tr></thead><tbody>
  <?php foreach($adUnits as $unitKey=>$unitInfo):
   $isActive=($adUnitValues['adunit_'.$unitKey.'_active']??'0')==='1';
   $isPc=($adUnitValues['adunit_'.$unitKey.'_pc']??'0')==='1';
   $isMobile=($adUnitValues['adunit_'.$unitKey.'_mobile']??'0')==='1';
    $unitCode=(string)($adUnitValues['adunit_'.$unitKey.'_code']??'');
  ?>
  <tr>
   <td><strong><?=$e($unitInfo[0])?></strong></td><td><?=$e($unitInfo[1])?></td>
   <td><label><input type="checkbox" name="units[<?=$e($unitKey)?>][active]" value="1" <?=$isActive?'checked':''?>> Active</label></td>
   <td><label><input type="checkbox" name="units[<?=$e($unitKey)?>][pc]" value="1" <?=$isPc?'checked':''?>> Enable</label></td>
   <td><label><input type="checkbox" name="units[<?=$e($unitKey)?>][mobile]" value="1" <?=$isMobile?'checked':''?>> Enable</label></td>
  </tr>
   <tr><td colspan="5"><label for="adcode_<?=$e($unitKey)?>"><strong><?=$e($unitInfo[0])?> · Ad Code</strong></label><textarea id="adcode_<?=$e($unitKey)?>" name="units[<?=$e($unitKey)?>][code]" rows="5" maxlength="20000" spellcheck="false" placeholder="Paste complete Adsterra code for Zone <?=$e($unitInfo[1])?>" style="width:100%;box-sizing:border-box;font-family:monospace;font-size:12px"><?= $e($unitCode) ?></textarea></td></tr>
  <?php endforeach;?>
  </tbody></table></div>
  <button class="btn" style="margin-top:14px">Save All Ad Unit Settings</button>
 </form>
</section>
<section class="card" style="margin-top:14px"><h3>Security check</h3><p class="note">आपके दिए code में external script domain <strong>bauval.org</strong> है। यह Adsterra का आधिकारिक domain नहीं है। Dashboard से नया code verify किए बिना इसे live site पर execute न करें।</p></section>
</section>
<?php elseif($tab==='gateway'):?><section class="card"><h2>Razorpay connection status</h2><p><span class="pill <?=defined('BK_RAZORPAY_KEY_ID')&&BK_RAZORPAY_KEY_ID!==''?'ok':'bad'?>">Key ID: <?=defined('BK_RAZORPAY_KEY_ID')&&BK_RAZORPAY_KEY_ID!==''?'Configured':'Missing'?></span> <span class="pill <?=defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_SECRET!==''?'ok':'bad'?>">Key secret: <?=defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_SECRET!==''?'Configured':'Missing'?></span> <span class="pill <?=defined('BK_RAZORPAY_WEBHOOK_SECRET')&&BK_RAZORPAY_WEBHOOK_SECRET!==''?'ok':'bad'?>">Webhook secret: <?=defined('BK_RAZORPAY_WEBHOOK_SECRET')&&BK_RAZORPAY_WEBHOOK_SECRET!==''?'Configured':'Missing'?></span></p><p class="note">For security, API credentials cannot be entered or viewed in this web panel. Add them to the private /public_html/config.php file in Hostinger. Keep the live secret and webhook secret out of GitHub and chat.</p><pre style="white-space:pre-wrap;background:#f6f8f6;padding:12px;border-radius:6px;font-size:11px">define('BK_SUPER_ADMIN_EMAIL', 'admin@billkendra.com');
define('BK_RAZORPAY_KEY_ID', 'YOUR_RAZORPAY_KEY_ID');
define('BK_RAZORPAY_KEY_SECRET', 'YOUR_RAZORPAY_KEY_SECRET');
define('BK_RAZORPAY_WEBHOOK_SECRET', 'YOUR_WEBHOOK_SECRET');</pre><p class="note">Razorpay webhook URL: https://billkendra.com/razorpay-webhook.php<br>Required event: payment.captured</p></section>
<?php elseif($tab==='activity'):?><section class="card"><h2>Recent audit activity</h2><div class="tablewrap"><table><thead><tr><th>When</th><th>Admin</th><th>Target user</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach($audit as $a):?><tr><td><?=$e($a['created_at'])?></td><td><?=$e($a['admin_email']??'System')?></td><td><?=$e($a['target_email']??'—')?></td><td><?=$e($a['action'])?></td><td><?=$e($a['details'])?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
</main></div></body></htmlre(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
$user=bk_require_login();
require_once dirname(__DIR__).'/includes/subscriptions.php';
require_once dirname(__DIR__).'/includes/support.php';
require_once dirname(__DIR__).'/includes/pos-settings.php';
require_once dirname(__DIR__).'/tools/includes/pass.php';
$db=bk_db();bk_subscription_schema($db);bk_support_schema($db);bk_tools_pass_schema($db);
if(!bk_is_super_admin()){http_response_code(403);echo '<!doctype html><meta charset="utf-8"><title>Access denied</title><style>body{font:15px system-ui;background:#f4f7f4;padding:40px;color:#24372b}</style><h2>Super Admin access required</h2><p>Sign in using the authorised administrator email.</p><a href="/dashboard.php">Back to BillKendra</a>';exit;}
$tab=(string)($_GET['tab']??'overview');
$allowedTabs=['overview','tiles','menu','purchase_columns','pos_settings','users','logins','plans','orders','coupons','seasonal','ads','gateway','support','activity'];
if($tab==='submenus')$tab='menu';if(!in_array($tab,$allowedTabs,true))$tab='overview';
$notice='';$error='';

$posGlobalSettings=bk_pos_global_settings_load($db);
$posGlobalGroups=[
 'show'=>['title'=>'Show / Hide POS Fields','description'=>'Choose which fields appear on every user’s Sales POS screen.','items'=>[
  'show_location_selector'=>['Business / Branch selector','Allow switching business and branch from POS.'],'show_active_location'=>['Active business / branch name','Show selected billing location above the bill.'],'show_invoice_date'=>['Invoice date','Show today’s invoice date.'],'show_customer_name'=>['Customer Name','Show the customer name field.'],'show_customer_phone'=>['Mobile Number','Show the customer mobile number field.'],'show_billed_by_staff'=>['Billed By (Staff)','Show the staff member creating the invoice.'],'show_sold_by_staff'=>['Sold By (Staff)','Show staff selector for each bill item.'],'show_payment_mode'=>['Payment Mode','Show payment method selector.'],'show_item_discount'=>['Item Discount','Show item discount percentage.'],'show_bill_discount'=>['Bill Discount','Show overall bill discount.'],'show_notes'=>['Invoice Notes','Show optional invoice notes.'],'show_clear_bill'=>['Clear Bill button','Show the clear current bill button.'],'show_product_meta'=>['Product Color / Size','Show color and size under product names.'],'show_stock_in_search'=>['Stock in Product Search','Show available stock with search results.']
 ]],
 'manage'=>['title'=>'Billing & Staff Management','description'=>'Set required fields and billing functions.','items'=>[
  'require_customer_name'=>['Customer Name Required','Require customer name before saving.'],'require_customer_phone'=>['Mobile Number Required','Require mobile number before saving.'],'require_billed_by_staff'=>['Billed By Staff Required','Require a billing staff member.'],'require_sold_by_staff'=>['Sold By Staff Required','Require Sold By staff for every product.'],'enable_item_discount'=>['Enable Item Discount','Allow discount on individual products.'],'enable_bill_discount'=>['Enable Bill Discount','Allow overall rupee discount.']
 ]],
 'payment'=>['title'=>'Payment Methods','description'=>'Enable the payment methods available on Sales POS.','items'=>[
  'payment_cash'=>['Cash','Allow Cash payment.'],'payment_upi'=>['UPI','Allow UPI payment.'],'payment_card'=>['Card','Allow Card payment.']
 ]]
];


// Global dashboard tile visibility is managed only by Super Admin.
$db->query("CREATE TABLE IF NOT EXISTS bk_app_tile_settings (tile_key VARCHAR(60) NOT NULL PRIMARY KEY,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$tileCatalog=[
 'dashboard'=>['Dashboard','Open the main dashboard','grid-1x2','/dashboard.php'],
 'masters'=>['Masters','Show the Masters menu group','database','/businesses.php'],
 'sale_pos'=>['Sale POS','Create customer bill','calculator','/sales.php'],
 'exchange_pos'=>['Exchange POS','Process sale exchange','arrow-left-right','/sale_return.php'],
 'new_purchase'=>['New Purchase','Add supplier invoice','cart-plus','/purchase.php?add=1'],
 'sale_register'=>['Sale Register','View sales invoices','receipt','/sale_invoices.php'],
 'products'=>['Products & Stock','Product master and stock','boxes','/products.php'],
 'purchase_register'=>['Purchase Register','View purchase invoices','journal-text','/purchase.php'],
 'purchase_return_invoice'=>['Purchase Return Invoice','Create supplier return','reply','/purchase_return.php?add=1'],
 'purchase_return_products'=>['Purchase Return Products','Return individual products','box-arrow-up','/purchase_return_products.php'],
 'purchase_return_register'=>['Purchase Return Register','View purchase returns','journal-minus','/purchase_return.php'],
 'purchase_report'=>['Purchase Report','Purchase summary and GST','bar-chart','/reports.php?type=purchase'],
 'sales_report'=>['Sales Report','Sales summary and GST','graph-up','/reports.php?type=sales'],
 'purchase_return_report'=>['Purchase Return Report','Purchase return summary','clipboard2-data','/reports.php?type=purchase-returns'],
 'sale_return'=>['Sale Return','Record customer return','arrow-return-left','/sale_return.php'],
 'sale_exchanges'=>['Sale Exchanges','View exchange records','arrow-left-right','/sale_exchanges.php'],
 'exchange_report'=>['Exchange Report','Exchange summary','clipboard-data','/reports.php?type=exchanges'],
 'expenses_add'=>['Add Expense','Record a new expense','cash-coin','/expenses.php?add=1'],
 'expenses'=>['Expense Register','View expenses','wallet2','/expenses.php'],
 'expense_categories'=>['Expense Categories','Manage expense heads','tags','/expense-categories.php'],
 'expense_report'=>['Expense Report','Expense summary','pie-chart','/reports.php?type=expenses'],
 'inventory'=>['Inventory Summary','Current stock overview','boxes','/inventory.php?view=summary'],
 'stock_audit'=>['Stock Verification','Verify physical stock','clipboard-check','/stock-audit.php'],
 'barcode_qr'=>['Barcode & QR','Print product codes','upc-scan','/barcode-qr.php'],
 'barcode_settings'=>['Barcode Settings','Configure barcode labels','sliders','/barcode-settings.php'],
 'customer_ledger'=>['Customer Ledger','Customer account statements','person-lines-fill','/reports.php?type=customer-ledger'],
 'supplier_ledger'=>['Supplier Ledger','Supplier account statements','truck-flatbed','/reports.php?type=supplier-ledger'],
 'party_report'=>['Party Report','Customer and supplier summary','people','/reports.php?type=parties'],
 'staff'=>['Staff Master','Manage staff members','person-badge','/staff.php'],
 'staff_attendance'=>['Staff Attendance','Attendance register','calendar-check','/staff_management.php?tab=attendance'],
 'staff_leave'=>['Staff Leave','Manage staff leave','calendar2-week','/staff_management.php?tab=leave'],
 'staff_advance'=>['Staff Advance','Staff advance records','cash-stack','/staff_management.php?tab=advance'],
 'staff_salary'=>['Staff Salary','Salary records','currency-rupee','/staff_management.php?tab=salary'],
 'staff_access'=>['Staff Access','Staff permissions','shield-lock','/staff_management.php?tab=access'],
 'gst_report'=>['GST Report','GST summary and details','file-earmark-spreadsheet','/reports.php?type=gst'],
 'themes'=>['Appearance & Themes','Change app appearance','palette','/themes.php'],
 'print_settings'=>['Print Settings','Configure invoice printing','printer','/print-settings.php'],
 'subscription'=>['Subscription','Plan and billing details','credit-card','/subscription.php'],
 'devices'=>['My Devices','Manage signed-in devices','laptop','/devices.php'],
 'help_assistant'=>['Help Assistant','Get help using BillKendra','question-circle','/help-assistant.php'],
 'new_ticket'=>['New Support Ticket','Contact BillKendra support','chat-square-text','/new-ticket.php'],
 'my_requests'=>['My Requests','Track support requests','inbox','/my-requests.php'],
 'feedback'=>['Feedback','Share app feedback','chat-left-dots','/feedback.php'],
 'user_manual'=>['User Manual','Read app instructions','book','/user-manual.php'],
 'about'=>['About BillKendra','App information','info-circle','/about.php']
];
foreach($tileCatalog as $k=>$label){$q=$db->prepare("INSERT IGNORE INTO bk_app_tile_settings (tile_key,is_enabled) VALUES (?,1)");if($q){$q->bind_param('s',$k);$q->execute();$q->close();}}

/* WordPress-style global menu editor: order, labels and visibility. */
$submenuCatalog=[
 'masters'=>['business_master'=>'Business Master','branch_master'=>'Branch Master','supplier_master'=>'Supplier Master','customer_master'=>'Customer Master'],
 'purchase'=>['purchase_add'=>'Add Purchase','purchase_invoice'=>'Purchase Invoice','purchase_products'=>'Purchase Product List','purchase_report'=>'Purchase Report'],
 'purchase_returns'=>['return_add'=>'Add Purchase Return','return_invoice'=>'Purchase Return Invoice','return_products'=>'Purchase Return Product List','return_report'=>'Purchase Return Report'],
 'sales'=>['sale_pos'=>'Sale POS','sale_register'=>'Sale Register','sales_report'=>'Sales Report'],
 'exchanges'=>['exchange_pos'=>'Exchange POS','exchange_register'=>'Exchange Register','exchange_report'=>'Exchange Report','exchange_settings'=>'Exchange POS Settings'],
 'expenses'=>['expense_add'=>'Add Expense','expense_register'=>'Expense Register','expense_categories'=>'Expense Categories','expense_report'=>'Expense Report'],
 'inventory'=>['stock_summary'=>'Stock Summary','stock_verification'=>'Stock Verification','barcode_print'=>'Barcode Print','barcode_settings'=>'Barcode Settings'],
 'ledgers'=>['customer_ledger'=>'Customer Ledger Summary','supplier_ledger'=>'Supplier Ledger Summary','party_ledger'=>'Party Ledger Summary'],
 'staff'=>['staff_master'=>'Staff Master','attendance'=>'Attendance','leave_management'=>'Leave Management','staff_advance'=>'Staff Advance','payroll'=>'Payroll','roles_permissions'=>'Roles & Permissions'],
 'reports'=>['gst_summary'=>'GST Summary'],
 'settings'=>['themes'=>'Themes & Appearance','print_settings'=>'Print Settings','billing'=>'Plan & Billing','devices'=>'Manage Devices'],
 'help'=>['help_assistant'=>'Help Assistant','new_ticket'=>'New Ticket','my_requests'=>'My Requests','feedback'=>'Feedback','user_manual'=>'User Manual','about'=>'About BillKendra'],
 'app'=>['install_app'=>'Install App'],
];
$db->query("CREATE TABLE IF NOT EXISTS bk_app_submenu_settings (item_key VARCHAR(60) NOT NULL PRIMARY KEY,parent_key VARCHAR(40) NOT NULL,item_label VARCHAR(80) NOT NULL,sort_order INT NOT NULL DEFAULT 0,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$submenuRows=[];$subPos=0;
foreach($submenuCatalog as $parentKey=>$items){foreach($items as $subKey=>$subLabel){$ins=$db->prepare("INSERT IGNORE INTO bk_app_submenu_settings (item_key,parent_key,item_label,sort_order,is_enabled) VALUES (?,?,?,?,1)");if($ins){$ins->bind_param('sssi',$subKey,$parentKey,$subLabel,$subPos);$ins->execute();$ins->close();}$subPos++;}}
$sr=$db->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");if($sr){while($row=$sr->fetch_assoc()){$submenuRows[$row['parent_key']][$row['item_key']]=$row;$submenuRows['_by_key'][$row['item_key']]=$row;}}

$menuCatalog=[
 'dashboard'=>'Dashboard','masters'=>'Masters','purchase'=>'Purchase','purchase_returns'=>'Purchase Return',
 'sales'=>'Sales','exchanges'=>'Exchange','expenses'=>'Expenses','inventory'=>'Inventory',
 'ledgers'=>'Ledgers','staff'=>'Staff','reports'=>'Reports','settings'=>'Settings','help'=>'Help',
 'app'=>'App','super_admin'=>'Super Admin'
];
$db->query("CREATE TABLE IF NOT EXISTS bk_app_menu_settings (item_key VARCHAR(40) NOT NULL PRIMARY KEY,item_label VARCHAR(60) NOT NULL,sort_order INT NOT NULL DEFAULT 0,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$menuDefaults=array_values($menuCatalog);
foreach($menuCatalog as $mk=>$ml){$mi=array_search($ml,$menuDefaults,true);$ins=$db->prepare("INSERT IGNORE INTO bk_app_menu_settings (item_key,item_label,sort_order,is_enabled) VALUES (?,?,?,1)");if($ins){$ins->bind_param('ssi',$mk,$ml,$mi);$ins->execute();$ins->close();}}
$menuRows=[];$mr=$db->query("SELECT item_key,item_label,sort_order,is_enabled FROM bk_app_menu_settings ORDER BY sort_order,item_key");if($mr){while($row=$mr->fetch_assoc())$menuRows[$row['item_key']]=$row;}

$logAction=static function(string $action,string $details='',?int $target=null)use($db,$user):void{$st=$db->prepare("INSERT INTO bk_subscription_audit (admin_user_id,target_user_id,action,details) VALUES (?,?,?,?)");if($st){$aid=(int)$user['id'];$st->bind_param('iiss',$aid,$target,$action,$details);$st->execute();$st->close();}};
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf())$error='Session expired. Refresh and try again.';
 else{

  $action=(string)($_POST['action']??'');
  if($action==='save_ad_units'){
   $units=['popunder_1','nativebanner_1','socialbar_1','smartlink_1','468x60_1','300x250_1','160x300_1','160x600_1','320x50_1','728x90_1'];
   foreach($units as $unit){
    $active=isset($_POST['units'][$unit]['active'])?'1':'0';
    $pc=isset($_POST['units'][$unit]['pc'])?'1':'0';
    $mobile=isset($_POST['units'][$unit]['mobile'])?'1':'0';
    $code=trim((string)($_POST['units'][$unit]['code']??''));
    if(strlen($code)>20000){$error='Ad code for '.$unit.' is too long (maximum 20,000 characters).';break;}
    foreach(['active'=>$active,'pc'=>$pc,'mobile'=>$mobile,'code'=>$code] as $part=>$value){
     $key='adunit_'.$unit.'_'.$part;
     $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
     if($st){$st->bind_param('ss',$key,$value);$st->execute();$st->close();}
    }
   }
   $notice=$error===''?'All Adsterra ad unit settings and code fields saved.':'';
   $logAction('ad_units_updated','Updated active status and PC/mobile targeting for 10 ad units.');
   }elseif($action==='reconcile_tool_payment'){
   $paymentId=trim((string)($_POST['tool_payment_id']??''));
   if(!preg_match('/^pay_[A-Za-z0-9]+$/',$paymentId))$error='Enter a valid Razorpay Payment ID (pay_...).';
   else{
    $verified=bk_razorpay_request('GET','/payments/'.rawurlencode($paymentId));
    if(!$verified['ok']||!is_array($verified['data']??null))$error='Razorpay could not verify this Payment ID. Check that it belongs to this BillKendra Razorpay account.';
    else{
     $paymentData=$verified['data'];$gatewayOrder=(string)($paymentData['order_id']??'');
     if(($paymentData['status']??'')!=='captured')$error='This Razorpay payment is not Captured yet.';
     else{
      $st=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE gateway_order_id=? AND gateway='razorpay' AND tool_slug<>'' LIMIT 1");
      if(!$st)$error='Could not search Tools orders.';
      else{
       $st->bind_param('s',$gatewayOrder);$st->execute();$toolOrder=$st->get_result()->fetch_assoc();$st->close();
       if(!$toolOrder)$error='No matching Tools order was found for this Razorpay payment.';
       elseif((int)($paymentData['amount']??0)!==(int)$toolOrder['amount_paise']||($paymentData['currency']??'')!=='INR')$error='Payment amount or currency does not match the saved Tools order.';
       else{
        try{
         $db->begin_transaction();$orderId=(int)$toolOrder['id'];
         $lock=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE id=? FOR UPDATE");$lock->bind_param('i',$orderId);$lock->execute();$fresh=$lock->get_result()->fetch_assoc();$lock->close();
         if(!$fresh)throw new RuntimeException('Tools order not found.');
         if(!empty($fresh['gateway_payment_id'])&&!hash_equals((string)$fresh['gateway_payment_id'],$paymentId))throw new RuntimeException('A different payment is already attached to this order.');
         $paidAt=(string)($fresh['paid_at']??'');
         if((string)$fresh['status']!=='paid'){
          $up=$db->prepare("UPDATE bk_tools_pass_orders SET status='paid',gateway_payment_id=?,paid_at=NOW() WHERE id=?");$up->bind_param('si',$paymentId,$orderId);
          if(!$up->execute())throw new RuntimeException('Could not mark the Tools order paid.');$up->close();$paidAt=date('Y-m-d H:i:s');
         }
         if($paidAt==='')$paidAt=date('Y-m-d H:i:s');
         $months=max(1,min(12,(int)$fresh['duration_months']));$start=new DateTimeImmutable($paidAt,new DateTimeZone('Asia/Kolkata'));$expires=$start->modify('+'.$months.' months')->format('Y-m-d H:i:s');
         $uid=(int)$fresh['user_id'];$slug=(string)$fresh['tool_slug'];$term=(string)$fresh['plan_term'];
         $access=$db->prepare("INSERT INTO bk_tool_access (user_id,tool_slug,plan_term,status,starts_at,expires_at,source) VALUES (?,?,?,'active',?,?, 'razorpay') ON DUPLICATE KEY UPDATE plan_term=VALUES(plan_term),status='active',starts_at=VALUES(starts_at),expires_at=VALUES(expires_at),source='razorpay'");
         if(!$access)throw new RuntimeException('Could not prepare tool access activation.');
         $access->bind_param('issss',$uid,$slug,$term,$paidAt,$expires);if(!$access->execute())throw new RuntimeException('Could not activate tool access.');$access->close();
         $db->commit();$notice='Captured Razorpay payment verified. Tools order #'.$orderId.' is now paid and access has been activated.';$logAction('tool_payment_reconciled','Order #'.$orderId.'; payment '.$paymentId,$uid);
        }catch(Throwable $ex){$db->rollback();error_log('BillKendra admin Tools payment reconciliation failed: '.$ex->getMessage());$error='Payment reconciliation failed and was rolled back. Check the server error log.';}
       }
      }
     }
    }
   }
  }elseif($action==='save_global_sales_pos'){
   $allowedPosKeys=array_keys(bk_pos_settings_defaults());$payload=[];
   foreach($allowedPosKeys as $key){if(strpos($key,'exchange_')===0||in_array($key,['price_basis','default_payment_mode'],true))continue;$payload[$key]=isset($_POST['pos_global'][$key])?1:0;}
   $payload['price_basis']=(string)($_POST['price_basis']??'mrp');if(!in_array($payload['price_basis'],['mrp','sale_rate'],true))$payload['price_basis']='mrp';
   $payload['default_payment_mode']=(string)($_POST['default_payment_mode']??'Cash');if(!in_array($payload['default_payment_mode'],['Cash','UPI','Card'],true))$payload['default_payment_mode']='Cash';
   if(!$payload['payment_cash']&&!$payload['payment_card']&&!$payload['payment_upi'])$payload['payment_cash']=1;
   $modes=[];if($payload['payment_cash'])$modes[]='Cash';if($payload['payment_upi'])$modes[]='UPI';if($payload['payment_card'])$modes[]='Card';if(!in_array($payload['default_payment_mode'],$modes,true))$payload['default_payment_mode']=$modes[0]??'Cash';
   foreach(['customer_name','customer_phone','billed_by_staff','sold_by_staff'] as $field)if(!empty($payload['require_'.$field]))$payload['show_'.$field]=1;
   $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('sales_pos_global',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
   if(!$st)$error='Could not prepare global Sales POS settings.';
   else{$st->bind_param('s',$json);if($st->execute()){$notice='Global Sales POS settings saved. These settings now apply to all users and businesses.';$logAction('sales_pos_global_updated','Updated global Sales POS fields, requirements, price and payment methods.');}else$error='Could not save global Sales POS settings.';$st->close();}
  }elseif($action==='save_app_menu'){
   try{
    $db->begin_transaction();
    $submitted=array_values(array_unique(array_filter(array_map('strval',$_POST['menu_order']??[]),static fn($k)=>isset($menuCatalog[$k]))));
    foreach(array_keys($menuCatalog) as $mk){if(!in_array($mk,$submitted,true))$submitted[]=$mk;}
    $st=$db->prepare("INSERT INTO bk_app_menu_settings (item_key,item_label,sort_order,is_enabled,updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE item_label=VALUES(item_label),sort_order=VALUES(sort_order),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");
    if(!$st)throw new RuntimeException('Could not prepare menu settings.');
    foreach($submitted as $position=>$mk){$label=trim((string)($_POST['menu_labels'][$mk]??$menuCatalog[$mk]));$label=function_exists('mb_substr')?mb_substr($label,0,60):substr($label,0,60);if($label==='')$label=$menuCatalog[$mk];$enabled=isset($_POST['menu_enabled'][$mk])?1:0;$aid=(int)$user['id'];$st->bind_param('ssiii',$mk,$label,$position,$enabled,$aid);if(!$st->execute())throw new RuntimeException('Could not save menu item '.$mk);}
    $st->close();
    $subSt=$db->prepare("INSERT INTO bk_app_submenu_settings (item_key,parent_key,item_label,sort_order,is_enabled,updated_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE item_label=VALUES(item_label),sort_order=VALUES(sort_order),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");
    if(!$subSt)throw new RuntimeException('Could not prepare submenu settings.');
    $allSubItems=[];foreach($submenuCatalog as $defaultParent=>$items){foreach($items as $key=>$defaultLabel)$allSubItems[$key]=['label'=>$defaultLabel,'parent'=>$defaultParent];}
    // Save every submenu from its explicit Parent selector. The visual drag/drop order
    // is optional; it must never override the selected destination parent.
    $postedParents=is_array($_POST['submenu_parent']??null)?$_POST['submenu_parent']:[];
    $parentOrders=[];
    foreach(array_keys($menuCatalog) as $parentKey){$parentOrders[$parentKey]=[];}
    foreach(($_POST['submenu_order']??[]) as $postedParent=>$keys){
     if(!isset($parentOrders[$postedParent])||!is_array($keys))continue;
     foreach($keys as $key){
      $key=(string)$key;
      if(!isset($allSubItems[$key]))continue;
      $chosen=(string)($postedParents[$key]??$postedParent);
      if(!isset($menuCatalog[$chosen])||$chosen!==$postedParent)continue;
      if(!in_array($key,$parentOrders[$chosen],true))$parentOrders[$chosen][]=$key;
     }
    }
    // Include all remaining items under the selected parent, even if a browser
    // did not submit a renamed drag-order field after a move.
    foreach($allSubItems as $key=>$item){
     $chosen=(string)($postedParents[$key]??$item['parent']);
     if(!isset($menuCatalog[$chosen]))$chosen=$item['parent'];
     if(!in_array($key,$parentOrders[$chosen],true))$parentOrders[$chosen][]=$key;
    }
    foreach($parentOrders as $parentKey=>$keys){
     foreach($keys as $position=>$key){
      $item=$allSubItems[$key];
      $label=trim((string)($_POST['submenu_labels'][$key]??$item['label']));
      $label=function_exists('mb_substr')?mb_substr($label,0,80):substr($label,0,80);
      if($label==='')$label=$item['label'];
      $enabled=isset($_POST['submenu_enabled'][$key])?1:0;
      $aid=(int)$user['id'];
      $subSt->bind_param('sssiii',$key,$parentKey,$label,$position,$enabled,$aid);
      if(!$subSt->execute())throw new RuntimeException('Could not save submenu '.$key);
     }
    }
    $subSt->close();$db->commit();$notice='Main menu and all submenus saved together. Changes apply across the app.';$logAction('app_menu_updated','Updated global app menu order, labels and visibility.');
    $submenuRows=[];$sr=$db->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");if($sr){while($row=$sr->fetch_assoc()){$submenuRows[$row['parent_key']][$row['item_key']]=$row;$submenuRows['_by_key'][$row['item_key']]=$row;}}
    $menuRows=[];$mr=$db->query("SELECT item_key,item_label,sort_order,is_enabled FROM bk_app_menu_settings ORDER BY sort_order,item_key");if($mr){while($row=$mr->fetch_assoc())$menuRows[$row['item_key']]=$row;}
   }catch(Throwable $menuError){$db->rollback();error_log('BillKendra menu settings save failed: '.$menuError->getMessage());$error='Menu settings could not be saved: '.$menuError->getMessage();}
  }elseif($action==='save_app_submenus'){
   try{
    $st=$db->prepare("INSERT INTO bk_app_submenu_settings (item_key,parent_key,item_label,sort_order,is_enabled,updated_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE item_label=VALUES(item_label),sort_order=VALUES(sort_order),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");
    if(!$st)throw new RuntimeException('Could not prepare submenu settings.');
    foreach($submenuCatalog as $parentKey=>$items){$order=array_values(array_unique(array_filter(array_map('strval',$_POST['submenu_order'][$parentKey]??[]),static fn($k)=>isset($items[$k]))));foreach(array_keys($items) as $k){if(!in_array($k,$order,true))$order[]=$k;}foreach($order as $position=>$key){$label=trim((string)($_POST['submenu_labels'][$key]??$items[$key]));$label=function_exists('mb_substr')?mb_substr($label,0,80):substr($label,0,80);if($label==='')$label=$items[$key];$enabled=isset($_POST['submenu_enabled'][$key])?1:0;$aid=(int)$user['id'];$st->bind_param('sssiii',$key,$parentKey,$label,$position,$enabled,$aid);if(!$st->execute())throw new RuntimeException('Could not save submenu '.$key);}}
    $st->close();$notice='Submenu order, labels and visibility saved across the app.';$logAction('app_submenus_updated','Updated global submenu order, labels and visibility.');
    $submenuRows=[];$sr=$db->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");if($sr){while($row=$sr->fetch_assoc())$submenuRows[$row['parent_key']][$row['item_key']]=$row;}
   }catch(Throwable $submenuError){error_log('BillKendra submenu settings save failed: '.$submenuError->getMessage());$error='Submenu settings could not be saved. Refresh and try again.';}
  }elseif($action==='save_purchase_columns'){
   $base=["Product Name *","SKU","Barcode","HSN","Category","Brand","Color","Size","Unit","Qty","Purchase Rate (before GST)","Sale Rate","GST %","MRP","Extra Field 1","Extra Field 2","Extra Field 3","Description","Image URL","Tags","Minimum Stock","Reorder Level","Opening Stock","Rack / Shelf","Fabric","Pattern","Fit","Gender","Season","Design No.","Wholesale Rate","Discount %","Style No.","Less: Discount (₹)","CGST %","CGST Amount (₹)","SGST %","SGST Amount (₹)","IGST %","IGST Amount (₹)","Net Amount (Auto)","Est. Profit (Auto)","Remove"];
   $visible=[];$labels=[];$order=[];
   foreach($base as $i=>$default){$labels[$i]=trim((string)($_POST['column_labels'][$i]??$default));if($labels[$i]==='')$labels[$i]=$default;$labels[$i]=function_exists('mb_substr')?mb_substr($labels[$i],0,80):substr($labels[$i],0,80);if(isset($_POST['column_visible'][$i]))$visible[]=$i;$order[$i]=max(0,min(999,(int)($_POST['column_order'][$i]??($i+1))));}
   if(!$visible)$error='At least one purchase column must remain visible.';
   else{
    asort($order,SORT_NUMERIC);
    $payload=json_encode(['version'=>3,'visible'=>$visible,'labels'=>$labels,'order'=>array_keys($order)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if(!is_string($payload))$error='Purchase column settings could not be encoded.';
    else{
     $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('purchase_columns_global',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
     if(!$st)$error='Could not prepare global purchase settings: '.$db->error;
     else{
      $st->bind_param('s',$payload);
      if($st->execute()){
       $notice='Global Purchase Invoice columns saved for all users.';
       $logAction('purchase_columns_updated','Updated global Purchase Invoice column visibility, labels and order.');
      }else $error='Could not save global purchase columns: '.$st->error;
      $st->close();
     }
    }
   }
  }elseif($action==='save_app_tiles'){try{$db->begin_transaction();$aid=(int)$user['id'];$st=$db->prepare("INSERT INTO bk_app_tile_settings (tile_key,is_enabled,updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()");if(!$st)throw new RuntimeException('Could not prepare tile settings update.');foreach($tileCatalog as $k=>$tile){$enabled=isset($_POST['tiles'][$k])?1:0;$st->bind_param('sii',$k,$enabled,$aid);if(!$st->execute())throw new RuntimeException('Could not save tile setting: '.$k);}$st->close();$db->commit();$notice='Dashboard tiles saved successfully. Hidden tiles will no longer appear in the desktop shortcut panel or their matching top-menu entries.';$logAction('app_tiles_updated','Updated global dashboard tile visibility.');}catch(Throwable $tileError){$db->rollback();error_log('BillKendra tile settings save failed: '.$tileError->getMessage());$error='Tile settings could not be saved. Please refresh and try again.';}
  }elseif($action==='update_plan'){
   $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$description=trim((string)($_POST['description']??''));$price=max(0,(int)round((float)($_POST['monthly_price']??0)*100));
   $codeQuery=$db->prepare("SELECT code FROM bk_plan_catalog WHERE id=? LIMIT 1");$codeQuery->bind_param('i',$id);$codeQuery->execute();$planCodeRow=$codeQuery->get_result()->fetch_assoc();$codeQuery->close();if(($planCodeRow['code']??'')==='free')$price=0;$products=max(0,(int)($_POST['max_products']??0));$staff=max(0,(int)($_POST['max_staff']??0));$branches=max(0,(int)($_POST['max_branches']??0));$devices=max(1,min(100,(int)($_POST['max_devices']??1)));$invoices=max(0,(int)($_POST['monthly_invoices']??0));$active=isset($_POST['is_active'])?1:0;$features=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',(string)($_POST['features']??''))?:[]),static fn($x)=>$x!==''));$json=json_encode($features,JSON_UNESCAPED_UNICODE);
   $st=$db->prepare("UPDATE bk_plan_catalog SET name=?,description=?,monthly_price_paise=?,max_products=?,max_staff=?,max_branches=?,max_devices=?,monthly_invoices=?,features_json=?,is_active=?,updated_at=NOW() WHERE id=?");
   if($st){$st->bind_param('ssiiiiiisii',$name,$description,$price,$products,$staff,$branches,$devices,$invoices,$json,$active,$id);if($st->execute()&&$st->affected_rows>=0){$notice='Plan updated.';$logAction('plan_updated','Updated '.$name);}else$error='Could not update this plan.';$st->close();}
  }elseif($action==='update_discounts'){
   $half=max(0,min(90,(float)($_POST['half_year_discount']??10)));$year=max(0,min(90,(float)($_POST['yearly_discount']??20)));
   $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('half_year_discount',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
   if($st){$v=(string)$half;$st->bind_param('s',$v);$st->execute();$st->close();}
   $st=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES ('yearly_discount',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
   if($st){$v=(string)$year;$st->bind_param('s',$v);$st->execute();$st->close();}
   $notice='Term discounts updated.';$logAction('discount_rates_updated','6 month '.$half.'%; yearly '.$year.'%');
  }elseif($action==='save_seasonal_schedule'){
   $events=['newyear'=>['01-01','01-05',8],'republic'=>['01-23','01-26',7],'valentine'=>['02-10','02-14',5],'holi'=>['03-01','03-10',8],'summer'=>['04-01','05-15',5],'monsoon'=>['06-15','07-15',5],'independence'=>['08-10','08-15',7],'rakhi'=>['08-20','08-30',6],'ganesh'=>['09-01','09-15',6],'navratri'=>['10-01','10-25',8],'diwali'=>['10-26','11-10',10],'winter'=>['12-01','12-15',5],'christmas'=>['12-20','12-26',8],'newyear2'=>['12-27','01-05',8]];
   foreach($events as $key=>$defaults){$start=trim((string)($_POST[$key.'_start']??$defaults[0]));$end=trim((string)($_POST[$key.'_end']??$defaults[1]));$discount=max(0,min(10,(float)($_POST[$key.'_discount']??$defaults[2])));if(!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/',$start)||!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/',$end)){$error='Use valid MM-DD dates for every offer.';break;}foreach([$key.'_start'=>$start,$key.'_end'=>$end,$key.'_discount'=>(string)$discount] as $setting=>$value){$up=$db->prepare("INSERT INTO bk_subscription_settings (setting_key,setting_value,updated_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");if($up){$up->bind_param('ss',$setting,$value);$up->execute();$up->close();}}}
   if($error===''){$notice='Full-year festival and season schedules saved. Discounts are capped at 10%.';$logAction('seasonal_schedule_updated','Updated all annual festival and season offers.');}
  }elseif($action==='create_coupon'){
   $code=strtoupper(trim((string)($_POST['code']??'')));$type=(string)($_POST['discount_type']??'percent');$value=(float)($_POST['discount_value']??0);$maxUses=max(0,(int)($_POST['max_uses']??0));$expiry=trim((string)($_POST['expires_at']??''));$expires=$expiry!==''?date('Y-m-d H:i:s',strtotime($expiry.' 23:59:59')):null;
   if(!preg_match('/^[A-Z0-9_-]{3,40}$/',$code)||!in_array($type,['percent','fixed'],true)||$value<=0||($type==='percent'&&$value>100))$error='Enter a valid coupon code and discount.';
   else{$st=$db->prepare("INSERT INTO bk_subscription_coupons (code,discount_type,discount_value,max_uses,expires_at) VALUES (?,?,?,?,?)");if($st){$st->bind_param('ssdis',$code,$type,$value,$maxUses,$expires);if($st->execute()){$notice='Coupon created.';$logAction('coupon_created','Coupon '.$code.' ('.$type.' '.$value.')');}else$error='Coupon code already exists or could not be saved.';$st->close();}}
  }elseif($action==='toggle_coupon'){
   $id=(int)($_POST['id']??0);$st=$db->prepare("UPDATE bk_subscription_coupons SET is_active=IF(is_active=1,0,1) WHERE id=?");$st->bind_param('i',$id);$st->execute();$st->close();$notice='Coupon status updated.';$logAction('coupon_toggled','Coupon ID '.$id);
  }elseif($action==='user_status'){
   $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'blocked');if(!in_array($status,['active','blocked'],true))$status='blocked';
   if($id===(int)$user['id'])$error='You cannot block your own Super Admin account.';
   else{$st=$db->prepare("UPDATE bk_users SET status=? WHERE id=?");$st->bind_param('si',$status,$id);$st->execute();$st->close();$notice='User account status updated.';$logAction('user_status_changed','Set '.$status,$id);}
  }elseif($action==='sync_paid_plan'){
   $id=(int)($_POST['id']??0);
   $st=$db->prepare("SELECT * FROM bk_subscription_orders WHERE user_id=? AND status='paid' AND ((gateway='razorpay' AND gateway_mode='live') OR gateway='coupon') ORDER BY id DESC LIMIT 1");
   $st->bind_param('i',$id);$st->execute();$paidOrder=$st->get_result()->fetch_assoc();$st->close();
   if($id<1 || !$paidOrder || (string)$paidOrder['plan_code']==='free') $error='No verified paid subscription order is available for this account.';
   else {
    $sync=bk_subscription_activate($db,$id,(int)$paidOrder['plan_id'],(string)$paidOrder['plan_code'],(string)$paidOrder['plan_name'],(string)$paidOrder['billing_period'],(int)$paidOrder['duration_months'],(int)$paidOrder['id']);
    if(!$sync) $error='Plan sync failed. Check the server error log and try again.';
    else {$notice='Subscription synced from paid Order #'.(int)$paidOrder['id'].' ('.(string)$paidOrder['plan_name'].').';$logAction('subscription_reconciled','Synced from paid Order #'.(int)$paidOrder['id'].'; '.(string)$paidOrder['plan_name'],$id);}
   }
  }elseif($action==='clear_test_payment_history'){
   $confirmation=trim((string)($_POST['confirm_text']??''));
   if($confirmation!=='CLEAR TEST PAYMENTS')$error='Type CLEAR TEST PAYMENTS exactly to confirm this cleanup.';
   else{
    try{
     $db->begin_transaction();
     if(!$db->query("DELETE a FROM bk_subscription_audit a INNER JOIN bk_subscription_orders o ON a.action='payment_captured' AND a.details LIKE CONCAT('Order #',o.id,';%') WHERE o.gateway_mode<>'live'"))throw new RuntimeException('Could not clear old payment audit entries.');
     if(!$db->query("UPDATE bk_user_subscriptions s INNER JOIN bk_subscription_orders o ON o.id=s.last_order_id INNER JOIN bk_plan_catalog p ON p.code='free' SET s.plan_id=p.id,s.plan_code='free',s.plan_name='Free',s.billing_period='monthly',s.status='active',s.starts_at=NOW(),s.ends_at=NULL,s.last_order_id=NULL,s.updated_at=NOW() WHERE o.gateway_mode<>'live'"))throw new RuntimeException('Could not restore test-activated plans to Free.');
     $restoredPlans=(int)$db->affected_rows;
     if(!$db->query("DELETE FROM bk_subscription_payments WHERE gateway_mode<>'live'"))throw new RuntimeException('Could not delete non-live payment records.');
     $deletedPayments=(int)$db->affected_rows;
     if(!$db->query("DELETE FROM bk_subscription_orders WHERE gateway_mode<>'live'"))throw new RuntimeException('Could not delete non-live order history.');
     $deletedOrders=(int)$db->affected_rows;
     $details='Removed '.$deletedPayments.' non-live payment record(s), '.$deletedOrders.' non-live order(s); restored '.$restoredPlans.' test-linked subscription(s) to Free.';
     $logAction('test_payment_history_cleared',$details);
     $db->commit();
     $notice=$details.' Live payment and order records were preserved.';
    }catch(Throwable $ex){
     $db->rollback();
     error_log('BillKendra test payment cleanup failed: '.$ex->getMessage());
     $error='Cleanup failed and was rolled back. Check the server error log, then retry.';
    }
   }
  }elseif($action==='support_reply'){
   $ticketId=(int)($_POST['ticket_id']??0);$reply=trim((string)($_POST['reply']??''));$status=(string)($_POST['status']??'in_progress');
   $uploadCheck=bk_support_validate_uploads($_FILES['attachments']??[]);
   if(!in_array($status,['open','in_progress','waiting_user','resolved','closed'],true))$status='in_progress';
   if($ticketId<1||$reply===''||mb_strlen($reply)>5000)$error='Choose a ticket and enter a reply (maximum 5,000 characters).';
   elseif($uploadCheck['error'])$error=(string)$uploadCheck['error'];
   else{
    $check=$db->prepare("SELECT user_id FROM bk_support_tickets WHERE id=? LIMIT 1");
    if(!$check)$error='Could not open this support ticket.';
    else{
     $check->bind_param('i',$ticketId);$check->execute();$ticketOwner=$check->get_result()->fetch_assoc();$check->close();
     if(!$ticketOwner)$error='Support ticket not found.';
     else{
      $senderName='BillKendra Support';$adminId=(int)$user['id'];
      $msg=$db->prepare("INSERT INTO bk_support_messages (ticket_id,sender_type,sender_user_id,sender_name,message) VALUES (?,'admin',?,?,?)");
      if(!$msg)$error='Could not save the support reply.';
      else{
       $msg->bind_param('iiss',$ticketId,$adminId,$senderName,$reply);
       if(!$msg->execute())$error='Could not save the support reply.';
       else{$adminMessageId=(int)$msg->insert_id;$attachmentWarning=bk_support_save_attachments($db,$ticketId,$adminMessageId,$adminId,$uploadCheck['items']);if($attachmentWarning)$_SESSION['bk_support_attachment_notice']=$attachmentWarning;}
       $msg->close();
       if($error===''){
        $up=$db->prepare("UPDATE bk_support_tickets SET status=?,updated_at=NOW() WHERE id=?");
        if($up){$up->bind_param('si',$status,$ticketId);$up->execute();$up->close();}
        $notice='Reply sent for support ticket #'.$ticketId.'.';
        $logAction('support_reply_sent','Ticket #'.$ticketId.'; status '.$status,(int)$ticketOwner['user_id']);
       }
      }
     }
    }
   }
  }elseif($action==='grant_plan'){
   $id=(int)($_POST['id']??0);$planId=(int)($_POST['plan_id']??0);$months=max(1,min(36,(int)($_POST['months']??1)));
   $st=$db->prepare("SELECT code,name FROM bk_plan_catalog WHERE id=? AND is_active=1 LIMIT 1");
   if(!$st)$error='Plan lookup failed. Please retry.';
   else{
    $st->bind_param('i',$planId);$st->execute();$pl=$st->get_result()->fetch_assoc();$st->close();
    $check=$db->prepare("SELECT id FROM bk_users WHERE id=? LIMIT 1");
    if(!$check)$error='User lookup failed. Please retry.';
    else{
     $check->bind_param('i',$id);$check->execute();$target=$check->get_result()->fetch_assoc();$check->close();
     if($id<1||!$target||!$pl)$error='Choose a valid user and active plan.';
     else{
      $db->begin_transaction();
      try{
       if((string)$pl['code']==='free'){
        $stmt=$db->prepare("INSERT INTO bk_user_subscriptions (user_id,plan_id,plan_code,plan_name,billing_period,status,starts_at,ends_at,last_order_id,updated_at) VALUES (?,?,?,?,'monthly','active',NOW(),NULL,NULL,NOW()) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),plan_code='free',plan_name='Free',billing_period='monthly',status='active',starts_at=NOW(),ends_at=NULL,last_order_id=NULL,updated_at=NOW()");
        if(!$stmt)throw new RuntimeException('Free plan query could not be prepared.');
        $stmt->bind_param('iiss',$id,$planId,$pl['code'],$pl['name']);
        if(!$stmt->execute())throw new RuntimeException('Free plan could not be saved.');
        $stmt->close();
       }else{
        if(!bk_subscription_activate($db,$id,$planId,(string)$pl['code'],(string)$pl['name'],'admin_grant',$months,null))throw new RuntimeException('Subscription record could not be saved.');
       }
       $db->commit();
       $notice='Plan access updated for user #'.$id.' to '.$pl['name'].'.';
       $logAction('manual_plan_grant','Granted '.$pl['name'].' for '.$months.' month(s)',$id);
      }catch(Throwable $ex){$db->rollback();error_log('BillKendra manual plan grant failed: '.$ex->getMessage());$error='Plan change failed while saving. Please check the server error log and retry.';}
     }
    }
   }
  }
 }
 if($error==='')bk_redirect('/admin/?tab='.rawurlencode($tab).'&saved=1');
}
if(!empty($_SESSION['bk_support_attachment_notice'])){$notice=trim($notice.' '.(string)$_SESSION['bk_support_attachment_notice']);unset($_SESSION['bk_support_attachment_notice']);}
if(isset($_GET['saved']))$notice=trim($notice.' Changes saved successfully.');
$scalar=static function(string $sql)use($db):float{$r=$db->query($sql);$row=$r?$r->fetch_row():null;return (float)($row[0]??0);};
$totalUsers=(int)$scalar("SELECT COUNT(*) FROM bk_users");
$activeUsers=(int)$scalar("SELECT COUNT(*) FROM bk_users WHERE status='active'");
$paidTotal=$scalar("SELECT COALESCE(SUM(amount_paise),0) FROM bk_subscription_orders WHERE status='paid' AND gateway='razorpay' AND gateway_mode='live'");
$activeSubs=(int)$scalar("SELECT COUNT(*) FROM bk_user_subscriptions WHERE status='active' AND (ends_at IS NULL OR ends_at>=NOW())");
$plans=[];$r=$db->query("SELECT * FROM bk_plan_catalog ORDER BY sort_order,id");if($r)while($x=$r->fetch_assoc())$plans[]=$x;
$users=[];$search=trim((string)($_GET['q']??''));$like='%'.$search.'%';$st=$db->prepare("SELECT u.id,u.name,u.email,u.phone,u.status,u.created_at,COALESCE(pc.name,s.plan_name) AS plan_name,s.plan_code,s.status sub_status,s.ends_at,po.id latest_paid_order_id,po.plan_name latest_paid_plan,po.plan_code latest_paid_code,po.paid_at latest_paid_at,po.duration_months latest_paid_months FROM bk_users u LEFT JOIN bk_user_subscriptions s ON s.user_id=u.id LEFT JOIN bk_plan_catalog pc ON pc.id=s.plan_id LEFT JOIN (SELECT o.* FROM bk_subscription_orders o INNER JOIN (SELECT user_id,MAX(id) max_id FROM bk_subscription_orders WHERE status='paid' AND ((gateway='razorpay' AND gateway_mode='live') OR gateway='coupon') GROUP BY user_id) latest ON latest.max_id=o.id) po ON po.user_id=u.id WHERE (?='' OR u.name LIKE ? OR u.email LIKE ?) ORDER BY u.id DESC LIMIT 250");$st->bind_param('sss',$search,$like,$like);$st->execute();$rr=$st->get_result();while($x=$rr->fetch_assoc())$users[]=$x;$st->close();$loginSearch=trim((string)($_GET['login_q']??''));$loginLike='%'.$loginSearch.'%';$loginRows=[];
$loginStmt=$db->prepare("SELECT d.id,d.device_label,d.ip_address,d.user_agent,d.created_at,d.last_seen_at,d.revoked_at,u.id user_id,u.name,u.email,u.phone,u.status account_status,COALESCE(pc.name,s.plan_name) AS plan_name FROM bk_user_devices d INNER JOIN bk_users u ON u.id=d.user_id LEFT JOIN bk_user_subscriptions s ON s.user_id=u.id LEFT JOIN bk_plan_catalog pc ON pc.id=s.plan_id WHERE (?='' OR u.name LIKE ? OR u.email LIKE ? OR d.ip_address LIKE ? OR d.device_label LIKE ?) ORDER BY d.last_seen_at DESC,d.id DESC LIMIT 500");
if($loginStmt){$loginStmt->bind_param('sssss',$loginSearch,$loginLike,$loginLike,$loginLike,$loginLike);$loginStmt->execute();$loginResult=$loginStmt->get_result();while($loginRow=$loginResult->fetch_assoc())$loginRows[]=$loginRow;$loginStmt->close();}
$activeDeviceCount=(int)$scalar("SELECT COUNT(*) FROM bk_user_devices WHERE revoked_at IS NULL");
$activeLoginUsers=(int)$scalar("SELECT COUNT(DISTINCT user_id) FROM bk_user_devices WHERE revoked_at IS NULL");
$recentLoginCount=(int)$scalar("SELECT COUNT(*) FROM bk_user_devices WHERE last_seen_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)");
$orders=[];$r=$db->query("SELECT o.*,u.name,u.email FROM bk_subscription_orders o LEFT JOIN bk_users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 250");if($r)while($x=$r->fetch_assoc())$orders[]=$x;
$coupons=[];$r=$db->query("SELECT * FROM bk_subscription_coupons ORDER BY id DESC LIMIT 150");if($r)while($x=$r->fetch_assoc())$coupons[]=$x;
$payments=[];$r=$db->query("SELECT p.*,u.email FROM bk_subscription_payments p LEFT JOIN bk_users u ON u.id=p.user_id WHERE p.status='captured' AND p.gateway_mode='live' ORDER BY p.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$payments[]=$x;
$testPayments=[];$r=$db->query("SELECT p.*,u.email FROM bk_subscription_payments p LEFT JOIN bk_users u ON u.id=p.user_id WHERE p.status='captured' AND p.gateway_mode='test' ORDER BY p.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$testPayments[]=$x;
$legacyPayments=[];$r=$db->query("SELECT p.*,u.email FROM bk_subscription_payments p LEFT JOIN bk_users u ON u.id=p.user_id WHERE p.status='captured' AND p.gateway_mode='unknown' ORDER BY p.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$legacyPayments[]=$x;
$toolOrders=[];$r=$db->query("SELECT o.*,u.name,u.email FROM bk_tools_pass_orders o LEFT JOIN bk_users u ON u.id=o.user_id WHERE o.tool_slug<>'' ORDER BY o.id DESC LIMIT 150");if($r)while($x=$r->fetch_assoc())$toolOrders[]=$x;
$supportTickets=[];$supportStmt=$db->query("SELECT t.*,u.name,u.email,u.phone,COALESCE(p.name,s.plan_name,t.plan_code) AS current_plan FROM bk_support_tickets t LEFT JOIN bk_users u ON u.id=t.user_id LEFT JOIN bk_user_subscriptions s ON s.user_id=u.id LEFT JOIN bk_plan_catalog p ON p.id=s.plan_id ORDER BY FIELD(t.priority,'high','priority','standard'),FIELD(t.status,'open','in_progress','waiting_user','resolved','closed'),t.updated_at DESC LIMIT 200");if($supportStmt)while($x=$supportStmt->fetch_assoc())$supportTickets[]=$x;
$supportOpen=(int)$scalar("SELECT COUNT(*) FROM bk_support_tickets WHERE status IN ('open','in_progress')");
$supportFeedback=(int)$scalar("SELECT COUNT(*) FROM bk_support_tickets WHERE request_type='feedback' AND status NOT IN ('resolved','closed')");
$supportPriority=(int)$scalar("SELECT COUNT(*) FROM bk_support_tickets WHERE priority IN ('priority','high') AND status NOT IN ('resolved','closed')");
$audit=[];$r=$db->query("SELECT a.*,u.email admin_email,t.email target_email FROM bk_subscription_audit a LEFT JOIN bk_users u ON u.id=a.admin_user_id LEFT JOIN bk_users t ON t.id=a.target_user_id ORDER BY a.id DESC LIMIT 100");if($r)while($x=$r->fetch_assoc())$audit[]=$x;
$money=static fn($p)=>'₹'.number_format(((int)$p)/100,2);
$e=static fn($v)=>bk_e($v);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Super Admin | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f2;color:#203128;font:13px system-ui,Arial}.top{height:60px;background:#172c22;color:#fff;display:flex;align-items:center;padding:0 24px;gap:20px}.brand{font-size:20px;font-weight:850;text-decoration:none;color:#fff}.brand b{color:#bde58d}.top small{color:#c6d4c9}.top .right{margin-left:auto;display:flex;gap:12px;align-items:center}.top a{color:#fff;text-decoration:none}.layout{display:grid;grid-template-columns:215px minmax(0,1fr);min-height:calc(100vh - 60px)}aside{background:#fff;border-right:1px solid #e1e8e1;padding:18px 12px}.side-label{font-size:9px;font-weight:850;color:#99a49c;letter-spacing:1.4px;padding:8px 10px}.side a{display:flex;align-items:center;gap:10px;padding:11px 10px;margin:2px 0;color:#526157;text-decoration:none;border-radius:6px;font-weight:650}.side a.active,.side a:hover{background:#eaf4ec;color:#236b45}.main{padding:25px;min-width:0}.heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px}.heading h1{font-size:23px;margin:0 0 5px}.muted{color:#7d8980}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:15px}.card{background:#fff;border:1px solid #e1e8e1;border-radius:9px;padding:16px;margin-bottom:14px;min-width:0}.metric small{color:#7e8b81}.metric strong{display:block;font-size:23px;margin-top:7px}.metric i{float:right;color:#35875a;font-size:19px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.card h2{font-size:14px;margin:0 0 13px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:700px}th,td{text-align:left;padding:10px 9px;border-bottom:1px solid #edf1ed;white-space:nowrap;font-size:11px}th{color:#7c887f;background:#fafcfa;font-weight:800}.field{display:grid;gap:5px;margin-bottom:10px}.field label{font-size:11px;font-weight:750;color:#59665d}.field input,.field select,.field textarea{width:100%;padding:9px 10px;border:1px solid #dce5dd;border-radius:6px;font:inherit;background:#fff;color:#25372c}.field textarea{min-height:90px;resize:vertical}.row2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.btn{border:0;border-radius:6px;background:#176b4b;color:#fff;padding:9px 13px;font-size:11px;font-weight:800;cursor:pointer}.btn.secondary{background:#eef4ef;color:#2d6846;border:1px solid #d8e6da}.btn.danger{background:#a9443b}.notice,.error{padding:10px 13px;border-radius:6px;margin-bottom:13px}.notice{background:#e9f5eb;color:#236640}.error{background:#fff0ef;color:#9d3732}.pill{display:inline-block;border-radius:20px;padding:4px 8px;background:#eef3ef;color:#526157;font-size:10px;font-weight:800}.pill.ok{background:#e7f4e9;color:#287447}.pill.bad{background:#fff0ef;color:#a5453d}.actions{display:flex;align-items:center;gap:7px}.note{font-size:11px;line-height:1.6;color:#7b887f}.tab-title{font-size:18px;font-weight:850;margin:0 0 14px}
@media(max-width:900px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.layout{grid-template-columns:175px minmax(0,1fr)}.main{padding:18px}}
@media(max-width:650px){.top{padding:0 13px}.top small{display:none}.layout{display:block}aside{padding:7px 9px;border-right:0;border-bottom:1px solid #e1e8e1;overflow:auto}.side{display:flex;gap:4px;min-width:max-content}.side-label{display:none}.side a{padding:9px 11px;font-size:11px}.main{padding:14px 10px}.cards{gap:8px}.card{padding:12px}.metric strong{font-size:19px}.grid,.row2{grid-template-columns:1fr}.heading h1{font-size:20px}}

/* BillKendra shared Sky Blue admin theme */
:root{--bk-page:#dceef7;--bk-panel:#eaf5fb;--bk-head:#c5e2f1;--bk-menu:#cfe7f4;--bk-input:#f5fbff;--bk-border:#9fc5da;--bk-text:#172b20;--bk-green:#176b4b}
html,body{background:var(--bk-page)!important;color:var(--bk-text)!important;font-size:15px!important;line-height:1.55}
.top,.topbar,.header{background:var(--bk-head)!important;color:var(--bk-text)!important;border-bottom:1px solid var(--bk-border)!important}
.top a,.top small,.top .brand,.topbar a,.header a{color:var(--bk-text)!important}
.brand b{color:var(--bk-green)!important}
.layout{background:var(--bk-page)!important}
aside,.sidebar{background:var(--bk-menu)!important;border-color:var(--bk-border)!important}
.side-label{color:#385b4c!important;font-size:12px!important}
.side a{color:var(--bk-text)!important;font-size:14px!important;padding:12px!important}
.side a.active,.side a:hover{background:#b9dceb!important;color:#124c35!important}
.main,.wrap{background:var(--bk-page)!important;color:var(--bk-text)!important}
.card,.panel,.metric-card,.box{background:var(--bk-panel)!important;border:1px solid var(--bk-border)!important;color:var(--bk-text)!important;box-shadow:0 2px 7px #31566a0c!important}
.card h2,.panel h2,.heading h1,.tab-title{color:var(--bk-text)!important}
.muted,.note,.metric small{color:#405c50!important}
th{background:var(--bk-head)!important;color:#172b20!important}td{color:#172b20!important;border-color:#c6dce8!important}tr:nth-child(even) td{background:#e2f0f8!important}
.field label{color:#203d30!important;font-size:14px!important}
.field input,.field select,.field textarea,input,select,textarea{background:var(--bk-input)!important;color:#172b20!important;border:1px solid var(--bk-border)!important;font-size:15px!important;min-height:42px}
.field textarea,textarea{min-height:90px}
.btn,.button{background:var(--bk-green)!important;color:#fff!important;font-size:14px!important;min-height:40px}
.btn.secondary{background:#d4eaf5!important;color:#173c2b!important;border:1px solid var(--bk-border)!important}
.notice{background:#d9f0e3!important;color:#174c31!important;border:1px solid #9bcdb0!important}.error{background:#fff0ed!important;color:#8e2f27!important}
.pill{background:#d5eaf4!important;color:#173d2c!important}.pill.ok{background:#d5efdf!important;color:#175333!important}.pill.bad{background:#ffe5e1!important;color:#8e3028!important}
@media(max-width:650px){.side a{font-size:13px!important}.main,.wrap{padding:14px 10px!important}}

/* Permanent split layout: shortcuts stay visible while admin content scrolls */
.layout{display:grid!important;grid-template-columns:230px minmax(0,1fr)!important;align-items:start!important;min-height:calc(100vh - 60px)!important}
.layout>aside{position:sticky!important;top:0!important;height:calc(100vh - 60px)!important;min-height:calc(100vh - 60px)!important;overflow-y:auto!important;overflow-x:hidden!important;align-self:start!important}
.layout>.main{min-width:0!important;min-height:calc(100vh - 60px)!important}
@media(max-width:900px){.layout{grid-template-columns:205px minmax(0,1fr)!important}}
@media(max-width:650px){.layout{display:block!important}.layout>aside{position:sticky!important;top:0!important;height:auto!important;min-height:0!important;z-index:50!important;overflow-x:auto!important;overflow-y:hidden!important}.layout>.main{min-height:0!important}}
</style></head><body><header class="top"><a class="brand" href="/admin/"><b>B</b>illKendra <span style="font-size:12px;color:#c5d5c9">/ SUPER ADMIN</span></a><div class="right"><small>Signed in: <?= $e($user['email']) ?></small><a href="/dashboard.php">Open App</a><a href="/logout.php">Logout</a></div></header><div class="layout"><aside><div class="side-label">CONTROL CENTER</div><nav class="side"><a href="/admin/tools-pricing.php" style="display:flex;align-items:center;gap:10px;padding:11px 10px;margin:2px 0;color:#526157;text-decoration:none;border-radius:6px;font-weight:650"><i class="bi bi-grid-3x3-gap"></i>Tools Pricing &amp; Access</a><a href="/admin/analytics.php" style="display:flex;align-items:center;gap:10px;padding:11px 10px;margin:2px 0;color:#526157;text-decoration:none;border-radius:6px;font-weight:650"><i class="bi bi-activity"></i>Website Analytics · Live</a><?php foreach(['overview'=>'Overview','tiles'=>'App Tiles','menu'=>'Menu Editor','purchase_columns'=>'Purchase Columns','pos_settings'=>'Sales POS Settings','users'=>'Users & Accounts','logins'=>'Login & Devices','plans'=>'Plans & Pricing','orders'=>'Orders & Payments','coupons'=>'Discount Coupons','seasonal'=>'Seasonal Offers','ads'=>'Ad Network Settings','gateway'=>'Payment Gateway','support'=>'Support Inbox','activity'=>'Audit Activity'] as $key=>$label):?><a class="<?=$tab===$key?'active':''?>" href="/admin/?tab=<?=$key?>"><i class="bi bi-<?=['overview'=>'speedometer2','tiles'=>'grid-3x3-gap','menu'=>'list-nested','purchase_columns'=>'columns-gap','pos_settings'=>'sliders','users'=>'people','logins'=>'pc-display','plans'=>'layers','orders'=>'receipt','coupons'=>'ticket-perforated','seasonal'=>'calendar-event','ads'=>'megaphone','gateway'=>'shield-lock','support'=>'chat-dots','activity'=>'clock-history'][$key]?>"></i><?=$e($label)?></a><?php endforeach;?></nav></aside><main class="main"><div class="heading"><div><h1><?= $e(ucwords(str_replace('_',' ',$tab))) ?></h1><div class="muted">BillKendra subscription and platform administration.</div></div><span class="pill ok">Super Admin verified</span></div>
<?php if($notice):?><div class="notice"><?=$e($notice)?></div><?php endif;?><?php if($error):?><div class="error"><?=$e($error)?></div><?php endif;?>
<?php if($tab==='overview'):?><section class="cards"><?php foreach([['Total users',$totalUsers,'people'],['Active accounts',$activeUsers,'person-check'],['Active subscriptions',$activeSubs,'gem'],['Live collected payments',$money($paidTotal),'currency-rupee']] as $m):?><div class="card metric"><i class="bi bi-<?=$e($m[2])?>"></i><small><?=$e($m[0])?></small><strong><?=$e($m[1])?></strong></div><?php endforeach;?></section><div class="grid"><section class="card"><h2>Plan distribution</h2><?php $dist=$db->query("SELECT COALESCE(p.name,s.plan_name) AS plan_name,COUNT(*) total FROM bk_user_subscriptions s LEFT JOIN bk_plan_catalog p ON p.id=s.plan_id GROUP BY COALESCE(p.name,s.plan_name) ORDER BY total DESC");if($dist&&$dist->num_rows):while($d=$dist->fetch_assoc()):?><div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid #edf1ed"><span><?=$e($d['plan_name'])?></span><strong><?=$e($d['total'])?></strong></div><?php endwhile;else:?><p class="muted">No subscription data yet.</p><?php endif;?></section><section class="card"><h2>Gateway readiness</h2><p><span class="pill <?=defined('BK_RAZORPAY_KEY_ID')&&defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_ID!==''&&BK_RAZORPAY_KEY_SECRET!==''?'ok':'bad'?>"><?=defined('BK_RAZORPAY_KEY_ID')&&defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_ID!==''&&BK_RAZORPAY_KEY_SECRET!==''?'Razorpay configured':'Gateway not configured'?></span></p><p class="note">API secrets are read only from the private Hostinger config.php. Never paste them into this panel or commit them to GitHub.</p><a class="btn secondary" href="/admin/?tab=gateway">Gateway settings</a></section></div>
<?php elseif($tab==='tiles'):$tileRows=[];$tr=$db->query("SELECT tile_key,is_enabled FROM bk_app_tile_settings");if($tr){while($x=$tr->fetch_assoc())$tileRows[$x['tile_key']]=(int)$x['is_enabled'];}?>
<section class="card">
 <h2>App Dashboard Tiles</h2>
 <p class="note">Choose which shortcuts and top-menu groups appear for every user. Dashboard and Masters can also be hidden here. Changes can be previewed instantly; only Super Admin can save them.</p>
 <form method="post" id="appTileForm"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_app_tiles">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:14px 0"><strong>Available app pages (<?=count($tileCatalog)?>)</strong><span class="muted" id="tileSelectedCount"></span></div>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:9px">
   <?php foreach($tileCatalog as $key=>$tile):?><label class="card tile-option" data-tile-key="<?=$e($key)?>" style="display:flex;align-items:center;gap:11px;padding:12px;margin:0;cursor:pointer"><input class="tile-toggle" type="checkbox" name="tiles[<?=$e($key)?>]" value="1" <?=($tileRows[$key]??1)?'checked':''?> style="width:19px;height:19px;flex:0 0 auto"><span style="width:36px;height:36px;border-radius:8px;background:#e7f3ed;color:#176b4b;display:grid;place-items:center;font-size:17px"><i class="bi bi-<?=$e($tile[2])?>"></i></span><span style="min-width:0"><strong style="display:block"><?=$e($tile[0])?></strong><small class="muted"><?=$e($tile[1])?></small></span><span class="muted" style="margin-left:auto;font-size:11px">Show</span></label><?php endforeach;?>
  </div>
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:22px 0 10px"><div><h2 style="margin:0">Live Shortcut Panel Preview</h2><p class="note" style="margin:4px 0 0">This preview updates as you select or clear tiles.</p></div><span id="previewCount" class="muted"></span></div>
  <div class="bk-live-tile-preview"><div class="bk-live-brand">BILLKENDRA</div><div id="tilePreview" class="bk-live-tile-grid"></div></div>
  <button class="btn" style="margin-top:16px">Save Tile Settings</button>
 </form>
</section>
<style>
.bk-live-tile-preview{box-sizing:border-box;width:264px;max-width:100%;height:calc(100vh - 300px);min-height:420px;max-height:650px;overflow-y:auto;overflow-x:hidden;padding:5px 4px 12px;background:#dceef7;border:1px solid #8fb5c9;border-radius:4px;box-shadow:2px 0 9px #27495b20}
.bk-live-brand{height:85px;box-sizing:border-box;display:flex;align-items:center;justify-content:center;margin-bottom:8px;background:#c5e2f1;border:1px solid #9fc5da;border-radius:4px;color:#174f70;font:800 17px Tahoma,"Segoe UI",Arial;letter-spacing:.7px}
.bk-live-tile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:82px;gap:5px}
.bk-live-tile{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:7px;min-width:0;padding:6px 3px;border:1px solid #a9c9da;border-radius:4px;background:linear-gradient(180deg,#fafdff,#e4f1f8);color:#173e54;text-align:center;font:700 11px Tahoma,"Segoe UI",Arial;box-shadow:inset 0 1px #fff,0 1px 2px #294e6020}
.bk-live-tile i{font-size:25px;line-height:1;color:#167b70}
</style>
<script>
(()=>{const form=document.getElementById('appTileForm');if(!form)return;const preview=document.getElementById('tilePreview'),count=document.getElementById('tileSelectedCount'),pc=document.getElementById('previewCount');const update=()=>{const selected=[...form.querySelectorAll('.tile-toggle:checked')];count.textContent=selected.length+' selected';pc.textContent=selected.length+' tiles will appear';preview.replaceChildren();if(!selected.length){const empty=document.createElement('div');empty.style.cssText='grid-column:1/-1;text-align:center;padding:20px;color:#64748b';empty.textContent='No tiles selected';preview.appendChild(empty);return;}const addTile=(title,icon)=>{const card=document.createElement('div');card.className='bk-live-tile';const ic=document.createElement('i');ic.className='bi '+icon;const label=document.createElement('span');label.textContent=title;card.append(ic,label);preview.appendChild(card);};selected.forEach(input=>{const option=input.closest('.tile-option');const icon=option.querySelector('.bi').className;const title=option.querySelector('strong').textContent;addTile(title,icon);});};form.addEventListener('change',e=>{if(e.target.classList.contains('tile-toggle'))update();});update();})();
</script>

<?php elseif($tab==='pos_settings'):?>
<section class="card">
 <h2>Global Sales POS Settings</h2>
 <p class="note">Managed only by Super Admin. These settings apply to Sales POS for every user and business, overriding business-level POS preferences.</p>
 <form method="post" id="bkGlobalSalesPosForm">
  <input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_global_sales_pos">
  <?php foreach($posGlobalGroups as $group):?>
   <div style="padding:13px 0;border-bottom:1px solid #edf1ed"><h2 style="margin:0 0 4px;font-size:15px"><?=$e($group['title'])?></h2><p class="note"><?=$e($group['description'])?></p>
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:8px">
     <?php foreach($group['items'] as $key=>$item):?><label style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px;border:1px solid #e3ebe5;border-radius:6px;background:#fbfdfb"><span><strong><?=$e($item[0])?></strong><small class="muted" style="display:block;margin-top:3px"><?=$e($item[1])?></small></span><input type="checkbox" name="pos_global[<?=$e($key)?>]" value="1" <?=!empty($posGlobalSettings[$key])?'checked':''?> style="width:19px;height:19px;flex:0 0 auto"></label><?php endforeach;?>
    </div>
   </div>
  <?php endforeach;?>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;padding:16px 0">
   <label class="field">Selling Price<select name="price_basis" style="padding:10px;border:1px solid #dce5dd;border-radius:6px"><option value="mrp" <?=$posGlobalSettings['price_basis']==='mrp'?'selected':''?>>MRP</option><option value="sale_rate" <?=$posGlobalSettings['price_basis']==='sale_rate'?'selected':''?>>Sale Rate</option></select></label>
   <label class="field">Default Payment Mode<select name="default_payment_mode" style="padding:10px;border:1px solid #dce5dd;border-radius:6px"><?php foreach(['Cash','UPI','Card'] as $mode):?><option value="<?=$mode?>" <?=$posGlobalSettings['default_payment_mode']===$mode?'selected':''?>><?=$mode?></option><?php endforeach;?></select></label>
  </div>
  <button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Save Sales POS Settings</button>
 </form>
</section>
<?php elseif($tab==='purchase_columns'):
$purchaseColumnDefaults=["Product Name *","SKU","Barcode","HSN","Category","Brand","Color","Size","Unit","Qty","Purchase Rate (before GST)","Sale Rate","GST %","MRP","Extra Field 1","Extra Field 2","Extra Field 3","Description","Image URL","Tags","Minimum Stock","Reorder Level","Opening Stock","Rack / Shelf","Fabric","Pattern","Fit","Gender","Season","Design No.","Wholesale Rate","Discount %","Style No.","Less: Discount (₹)","CGST %","CGST Amount (₹)","SGST %","SGST Amount (₹)","IGST %","IGST Amount (₹)","Net Amount (Auto)","Est. Profit (Auto)","Remove"];
$purchaseSaved=['visible'=>array_keys($purchaseColumnDefaults),'labels'=>$purchaseColumnDefaults,'order'=>array_keys($purchaseColumnDefaults)];
$pcs=$db->query("SELECT setting_value FROM bk_subscription_settings WHERE setting_key='purchase_columns_global' LIMIT 1");if($pcs&&($pcrow=$pcs->fetch_assoc())){$pcval=json_decode((string)$pcrow['setting_value'],true);if(is_array($pcval)){$purchaseSaved=array_merge($purchaseSaved,$pcval);if((int)($pcval['version']??1)<2){$legacyToCurrent=[32=>34,33=>35,34=>36,35=>37,36=>32,37=>33];foreach(['visible','order'] as $listKey){if(is_array($purchaseSaved[$listKey]??null))$purchaseSaved[$listKey]=array_map(static fn($x)=>(int)($legacyToCurrent[(int)$x]??$x),$purchaseSaved[$listKey]);}if(is_array($purchaseSaved['labels']??null)){$mappedLabels=[];foreach($purchaseSaved['labels'] as $ix=>$label){$mappedLabels[$legacyToCurrent[(int)$ix]??(int)$ix]=$label;}$purchaseSaved['labels']=$mappedLabels;}}if((int)($pcval['version']??1)<3){$expandTax=static function($ix){$ix=(int)$ix;if($ix===34)return [34,35,36,37,38,39];if($ix===35)return [40];if($ix===36)return [41];if($ix===37)return [42];return [$ix];};foreach(['visible','order'] as $listKey){$expanded=[];if(is_array($purchaseSaved[$listKey]??null))foreach($purchaseSaved[$listKey] as $ix)foreach($expandTax($ix) as $mapped)$expanded[]=$mapped;$purchaseSaved[$listKey]=array_values(array_unique($expanded));}if(is_array($purchaseSaved['labels']??null)){$mappedLabels=[];foreach($purchaseSaved['labels'] as $ix=>$label){foreach($expandTax($ix) as $mapped){if($mapped<34||$mapped>39)$mappedLabels[$mapped]=$label;}}$purchaseSaved['labels']=$mappedLabels;}}}}
$purchaseVisible=array_flip(array_map('intval',is_array($purchaseSaved['visible'])?$purchaseSaved['visible']:[]));$purchaseOrder=array_flip(array_map('intval',is_array($purchaseSaved['order'])?$purchaseSaved['order']:[]));
?>
<section class="card">
 <h2>Global Purchase Invoice Columns</h2>
 <p class="note">Drag rows using the grip icon to set the column order. You can also show/hide columns and rename labels. These settings apply to every user's Add Purchase Invoice page. Extra Field 1–3 correspond to the business-type-specific fields shown by the app.</p>
 <form method="post" id="bkPurchaseColumnsForm"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_purchase_columns">
 <div class="tablewrap"><table id="bkPurchaseColumnsTable"><thead><tr><th style="width:42px">Move</th><th>Show</th><th>Default Column</th><th>Display Label</th><th style="width:85px">Order</th></tr></thead><tbody id="bkPurchaseColumnsBody">
 <?php foreach($purchaseColumnDefaults as $i=>$col):?><tr data-column-row="<?=$i?>"><td><span class="bk-purchase-grip" title="Drag to reorder" aria-label="Drag to reorder">⠿</span></td><td><input type="checkbox" name="column_visible[<?=$i?>]" value="1" <?=isset($purchaseVisible[$i])?'checked':''?>></td><td><?=$e($col)?></td><td><input style="width:100%;min-width:150px;padding:9px;border:1px solid #dce4dd;border-radius:6px" name="column_labels[<?=$i?>]" maxlength="80" value="<?=$e($purchaseSaved['labels'][$i]??$col)?>"></td><td><input class="bk-purchase-order" type="number" min="1" max="999" name="column_order[<?=$i?>]" value="<?=isset($purchaseOrder[$i])?$purchaseOrder[$i]+1:$i+1?>" style="width:75px;padding:8px;border:1px solid #dce4dd;border-radius:6px"></td></tr><?php endforeach;?>
 </tbody></table></div><button class="btn" style="margin-top:14px">Save Global Purchase Settings</button></form>
 <style>#bkPurchaseColumnsBody tr{cursor:default}#bkPurchaseColumnsBody tr.bk-purchase-dragging{opacity:.4;background:#eaf4ec}#bkPurchaseColumnsBody tr.bk-purchase-over{outline:2px dashed #176b4b;outline-offset:-2px}#bkPurchaseColumnsBody .bk-purchase-grip{display:inline-block;font-size:24px;line-height:1;color:#47718a;cursor:grab;user-select:none;touch-action:none}#bkPurchaseColumnsBody .bk-purchase-grip:active{cursor:grabbing}</style>
 <script>(()=>{const body=document.getElementById('bkPurchaseColumnsBody');const form=document.getElementById('bkPurchaseColumnsForm');if(!body||!form)return;let dragged=null;let pointerId=null;let startY=0;const rows=()=>[...body.querySelectorAll('tr[data-column-row]')];const renumber=()=>rows().forEach((row,index)=>{const input=row.querySelector('.bk-purchase-order');if(input)input.value=index+1;});const finish=()=>{if(!dragged)return;rows().forEach(row=>row.classList.remove('bk-purchase-dragging','bk-purchase-over'));dragged=null;pointerId=null;renumber();};rows().sort((a,b)=>Number(a.querySelector('.bk-purchase-order')?.value||999)-Number(b.querySelector('.bk-purchase-order')?.value||999)).forEach(row=>body.appendChild(row));renumber();body.querySelectorAll('.bk-purchase-grip').forEach(grip=>{grip.addEventListener('pointerdown',e=>{if(e.pointerType==='mouse'&&e.button!==0)return;e.preventDefault();dragged=grip.closest('tr[data-column-row]');if(!dragged)return;pointerId=e.pointerId;startY=e.clientY;dragged.classList.add('bk-purchase-dragging');});});document.addEventListener('pointermove',e=>{if(!dragged||pointerId!==e.pointerId)return;e.preventDefault();const target=document.elementFromPoint(e.clientX,e.clientY)?.closest('#bkPurchaseColumnsBody tr[data-column-row]');if(!target||target===dragged)return;const rect=target.getBoundingClientRect();const before=e.clientY<rect.top+rect.height/2;body.insertBefore(dragged,before?target:target.nextSibling);rows().forEach(row=>row.classList.remove('bk-purchase-over'));target.classList.add('bk-purchase-over');},{passive:false});document.addEventListener('pointerup',e=>{if(dragged&&pointerId===e.pointerId)finish();});document.addEventListener('pointercancel',e=>{if(dragged&&pointerId===e.pointerId)finish();});form.addEventListener('submit',renumber);})();</script>
</section>
<?php elseif($tab==='menu'):?>
<?php $menuOrder=array_keys($menuRows);usort($menuOrder,static fn($x,$y)=>(int)($menuRows[$x]['sort_order']??0)<=>(int)($menuRows[$y]['sort_order']??0));?>
<section class="card">
 <h2>Menu Structure</h2>
 <p class="note">WordPress-style menu structure: every submenu appears directly underneath its parent menu. Drag parent groups to reorder menus and drag submenu items within their parent. Rename or hide any item. Page permissions remain unchanged.</p>
 <form method="post" id="bkMenuEditor"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_app_menu">
 <div id="bkMenuTree" class="bk-menu-tree">
 <?php foreach($menuOrder as $mk):$mi=$menuRows[$mk]??[];?>
 <div class="bk-menu-group" draggable="true" data-key="<?=$e($mk)?>">
  <div class="bk-menu-edit-row">
   <span class="bk-menu-drag" title="Drag menu" aria-label="Drag menu"><i class="bi bi-grip-vertical"></i></span>
   <strong><?=$e($menuCatalog[$mk])?></strong>
   <input type="text" name="menu_labels[<?=$e($mk)?>]" maxlength="60" value="<?=$e($mi['item_label']??$menuCatalog[$mk])?>" aria-label="Menu label">
   <label class="bk-menu-show"><input type="checkbox" name="menu_enabled[<?=$e($mk)?>]" value="1" <?=((int)($mi['is_enabled']??1)===1)?'checked':''?>> Show</label>
   <input type="hidden" name="menu_order[]" value="<?=$e($mk)?>">
  </div>
  <?php if(true):$items=[];foreach($submenuCatalog as $defaultParent=>$defaultItems){foreach($defaultItems as $subKey=>$defaultLabel){$actualParent=(string)($submenuRows['_by_key'][$subKey]['parent_key']??$defaultParent);if($actualParent===$mk)$items[$subKey]=$defaultLabel;}}foreach(($submenuRows[$mk]??[]) as $savedKey=>$savedRow){if(!isset($items[$savedKey]))$items[$savedKey]=(string)$savedRow['item_label'];}$subKeys=array_keys($items);usort($subKeys,static fn($x,$y)=>(int)($submenuRows[$mk][$x]['sort_order']??0)<=>(int)($submenuRows[$mk][$y]['sort_order']??0));?>
  <div class="bk-submenu-tree" data-parent="<?=$e($mk)?>">
   <?php foreach($subKeys as $sk):$sub=$submenuRows['_by_key'][$sk]??[];?>
   <div class="bk-submenu-edit-row" draggable="true">
    <span class="bk-submenu-grip" title="Drag submenu"><i class="bi bi-grip-vertical"></i></span>
    <strong><?=$e($items[$sk])?></strong>
    <input type="text" maxlength="80" name="submenu_labels[<?=$e($sk)?>]" value="<?=$e($sub['item_label']??$items[$sk])?>" aria-label="Submenu label">
    <label class="bk-menu-show"><input type="checkbox" name="submenu_enabled[<?=$e($sk)?>]" value="1" <?=((int)($sub['is_enabled']??1)===1)?'checked':''?>> Show</label>
    <label class="bk-submenu-parent">Parent <select class="bk-submenu-parent-select" name="submenu_parent[<?=$e($sk)?>]" aria-label="Move submenu to menu"><?php foreach($menuCatalog as $parentId=>$parentName):?><option value="<?=$e($parentId)?>" <?=($parentId===$mk?'selected':'')?>><?=$e($parentName)?></option><?php endforeach;?></select></label>
    <input type="hidden" name="submenu_order[<?=$e($mk)?>][]" value="<?=$e($sk)?>">
   </div>
   <?php endforeach;?>
  </div>
  <?php endif;?>
 </div>
 <?php endforeach;?>
 </div>
 <div class="bk-menu-savebar"><span class="muted">Drag a parent menu with its grip. Drag submenu items inside their parent menu.</span><button class="btn" type="submit">Save Menu &amp; Submenus Together</button></div>
 </form>
</section>
<style>
.bk-menu-tree{display:grid;gap:13px}
.bk-menu-group{border:1px solid #9fc5da;border-radius:8px;background:#eaf5fb;padding:9px;cursor:grab}
.bk-menu-group.dragging,.bk-submenu-edit-row.dragging{opacity:.45;border:2px dashed #176b4b}
.bk-menu-edit-row,.bk-submenu-edit-row{display:grid;grid-template-columns:34px minmax(130px,190px) minmax(150px,1fr) auto;align-items:center;gap:11px;padding:7px}
.bk-menu-drag,.bk-submenu-grip{font-size:21px;color:#47718a;text-align:center;cursor:grab}
.bk-menu-edit-row input[type=text],.bk-submenu-edit-row input[type=text]{width:100%;min-width:0;padding:10px;border:1px solid #9fc5da;border-radius:5px;background:#f5fbff;color:#172b20;font-size:15px}
.bk-menu-show{display:flex;align-items:center;gap:6px;white-space:nowrap}
.bk-submenu-tree{margin:8px 0 2px 44px;padding:8px 8px 3px 15px;border-left:3px solid #8eb9a4;display:grid;gap:6px;background:#f4faff;border-radius:0 6px 6px 0}
.bk-submenu-edit-row{grid-template-columns:28px minmax(120px,180px) minmax(140px,1fr) auto;border:1px solid #c4dce9;border-radius:6px;background:#fff}
.bk-menu-savebar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:18px;padding-top:14px;border-top:1px solid #9fc5da}
@media(max-width:650px){.bk-menu-edit-row,.bk-submenu-edit-row{grid-template-columns:28px 1fr auto}.bk-menu-edit-row strong,.bk-submenu-edit-row strong{grid-column:2}.bk-menu-edit-row input[type=text],.bk-submenu-edit-row input[type=text]{grid-column:2/4}.bk-submenu-tree{margin-left:20px;padding-left:8px}.bk-menu-savebar{align-items:stretch}.bk-menu-savebar button{width:100%}}
</style>
<script>
(()=>{const tree=document.getElementById('bkMenuTree');if(!tree)return;const syncRow=row=>{const select=row.querySelector('.bk-submenu-parent-select');const key=row.querySelector('input[type=hidden]');if(!select||!key)return;const target=tree.querySelector('.bk-submenu-tree[data-parent="'+select.value+'"]');if(target&&row.parentElement!==target){target.appendChild(row);}key.name='submenu_order['+select.value+'][]';};tree.querySelectorAll('.bk-submenu-parent-select').forEach(select=>select.addEventListener('change',()=>syncRow(select.closest('.bk-submenu-edit-row'))));let parentDrag=null;tree.querySelectorAll(':scope > .bk-menu-group').forEach(group=>{group.addEventListener('dragstart',e=>{if(e.target.closest('.bk-submenu-edit-row'))return;parentDrag=group;group.classList.add('dragging');e.dataTransfer.effectAllowed='move';});group.addEventListener('dragend',()=>{group.classList.remove('dragging');parentDrag=null;});group.addEventListener('dragover',e=>{if(!parentDrag||parentDrag===group)return;e.preventDefault();const r=group.getBoundingClientRect();tree.insertBefore(parentDrag,e.clientY<r.top+r.height/2?group:group.nextSibling);});});tree.querySelectorAll('.bk-submenu-tree').forEach(list=>{list.addEventListener('dragover',e=>{const row=tree.querySelector('.bk-submenu-edit-row.dragging');if(!row)return;e.preventDefault();e.stopPropagation();const target=e.target.closest('.bk-submenu-edit-row');if(target&&target!==row){const r=target.getBoundingClientRect();list.insertBefore(row,e.clientY<r.top+r.height/2?target:target.nextSibling);}else if(!target)list.appendChild(row);const select=row.querySelector('.bk-submenu-parent-select');if(select)select.value=list.dataset.parent;syncRow(row);});list.querySelectorAll('.bk-submenu-edit-row').forEach(row=>{row.addEventListener('dragstart',e=>{e.stopPropagation();row.classList.add('dragging');e.dataTransfer.effectAllowed='move';});row.addEventListener('dragend',()=>row.classList.remove('dragging'));});});document.getElementById('bkMenuEditor').addEventListener('submit',()=>tree.querySelectorAll('.bk-submenu-edit-row').forEach(syncRow));})();
</script>
<?php elseif($tab==='plans'):$discounts=bk_subscription_discounts($db);?><section class="card"><h2>Billing term discounts</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="update_discounts"><div class="row2"><div class="field"><label>6-month discount (%)</label><input type="number" min="0" max="90" step="0.5" name="half_year_discount" value="<?=$e($discounts['half_yearly'])?>"></div><div class="field"><label>Yearly discount (%)</label><input type="number" min="0" max="90" step="0.5" name="yearly_discount" value="<?=$e($discounts['yearly'])?>"></div></div><button class="btn">Save term discounts</button></form></section><p class="note">Edit plan name, monthly price, feature limits, and feature list. These discounts apply at checkout; coupon discounts can also be added.</p><?php foreach($plans as $p):?><form class="card" method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="update_plan"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><div class="heading"><h2><?= $e($p['name']) ?> · <?=$e(strtoupper($p['code']))?></h2><label><input type="checkbox" name="is_active" <?=$p['is_active']?'checked':''?>> Active / available</label></div><div class="row2"><div class="field"><label>Plan name</label><input name="name" required value="<?=$e($p['name'])?>"></div><div class="field"><label>Monthly price (₹)</label><input type="number" min="0" step="1" name="monthly_price" required value="<?=number_format((int)$p['monthly_price_paise']/100,0,'.','')?>"></div></div><div class="field"><label>Description</label><input name="description" value="<?=$e($p['description'])?>"></div><div class="row2"><div class="field"><label>Max products (0 = unlimited)</label><input type="number" min="0" name="max_products" value="<?=(int)$p['max_products']?>"></div><div class="field"><label>Max staff (0 = unlimited)</label><input type="number" min="0" name="max_staff" value="<?=(int)$p['max_staff']?>"></div><div class="field"><label>Max branches (0 = unlimited)</label><input type="number" min="0" name="max_branches" value="<?=(int)$p['max_branches']?>"></div><div class="field"><label>Active devices (mobile / tablet / PC)</label><input type="number" min="1" max="100" name="max_devices" value="<?=(int)($p['max_devices']??1)?>"><small class="muted">Maximum simultaneously signed-in browsers for this account.</small></div><div class="field"><label>Monthly invoices (0 = unlimited)</label><input type="number" min="0" name="monthly_invoices" value="<?=(int)$p['monthly_invoices']?>"></div></div><div class="field"><label>Features (one per line)</label><textarea name="features"><?=$e(implode("\n",json_decode((string)$p['features_json'],true)?:[]))?></textarea></div><button class="btn">Save <?=$e($p['name'])?> Plan</button></form><?php endforeach;?>
<?php elseif($tab==='logins'):?>
<section class="cards">
<div class="card metric"><i class="bi bi-person-check"></i><small>Users currently signed in</small><strong><?=$activeLoginUsers?></strong></div>
<div class="card metric"><i class="bi bi-pc-display"></i><small>Active devices</small><strong><?=$activeDeviceCount?></strong></div>
<div class="card metric"><i class="bi bi-clock-history"></i><small>Devices active in last 24 hours</small><strong><?=$recentLoginCount?></strong></div>
<div class="card metric"><i class="bi bi-shield-check"></i><small>Login records shown</small><strong><?=count($loginRows)?></strong></div>
</section>
<section class="card">
<h2>Login users & device details</h2>
<p class="note">Separate login and device monitoring for all accounts. Active and revoked sessions are listed with captured IP address, browser/device type, account, plan and last activity. IP may represent a network or hosting proxy rather than a precise physical location.</p>
<form method="get" style="display:flex;gap:8px;max-width:650px;margin-bottom:14px"><input type="hidden" name="tab" value="logins"><input style="flex:1;min-width:0;border:1px solid #dce5dd;border-radius:6px;padding:9px" name="login_q" placeholder="Search user, email, IP or device" value="<?=$e($loginSearch)?>"><button class="btn">Search</button><?php if($loginSearch!==''):?><a class="btn secondary" href="/admin/?tab=logins">Clear</a><?php endif;?></form>
<div class="tablewrap"><table style="min-width:1050px"><thead><tr><th>User / Account</th><th>Plan</th><th>Device</th><th>IP Address</th><th>Last Active</th><th>First Registered</th><th>Session Status</th><th>Browser Details</th></tr></thead><tbody>
<?php foreach($loginRows as $lr):$isActive=empty($lr['revoked_at']);?>
<tr><td><strong><?=$e($lr['name'])?></strong><br><?=$e($lr['email'])?><br><small class="muted"><?=$e($lr['phone']??'')?> · #<?=(int)$lr['user_id']?></small><br><span class="pill <?=$lr['account_status']==='active'?'ok':'bad'?>"><?=$e($lr['account_status'])?></span></td>
<td><?=$e($lr['plan_name']??'Free')?></td><td><strong><?=$e($lr['device_label']??'Browser')?></strong></td><td><code><?=$e($lr['ip_address']?:'Not recorded')?></code></td>
<td><?=$e(date('d M Y, h:i A',strtotime($lr['last_seen_at'])))?></td><td><?=$e(date('d M Y, h:i A',strtotime($lr['created_at'])))?></td>
<td><span class="pill <?=$isActive?'ok':'bad'?>"><?=$isActive?'Active / Signed in':'Revoked / Signed out'?></span></td>
<td style="white-space:normal;max-width:270px"><details><summary style="cursor:pointer;color:#286846">View browser info</summary><small class="muted" style="overflow-wrap:anywhere"><?=$e($lr['user_agent']?:'Not recorded')?></small></details></td></tr>
<?php endforeach;?><?php if(!$loginRows):?><tr><td colspan="8" class="muted" style="text-align:center;padding:25px">No login/device records found.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php elseif($tab==='users'):?><section class="card"><form method="get" style="display:flex;gap:8px;max-width:500px;margin-bottom:14px"><input type="hidden" name="tab" value="users"><input style="flex:1;min-width:0;border:1px solid #dce5dd;border-radius:6px;padding:9px" name="q" placeholder="Search name or email" value="<?=$e($search)?>"><button class="btn">Search</button></form><div class="tablewrap"><table><thead><tr><th>ID / User</th><th>Account</th><th>Plan</th><th>Expiry / Reminder</th><th>Created</th><th>Account control</th><th>Manual plan</th></tr></thead><tbody><?php foreach($users as $u):?><tr><td>#<?=(int)$u['id']?> · <?=$e($u['name'])?></td><td><?=$e($u['email'])?><br><span class="pill <?=$u['status']==='active'?'ok':'bad'?>"><?=$e($u['status'])?></span></td><td><?=$e($u['plan_name']??'Free')?><br><small><?=$e($u['sub_status']??'not set')?></small><?php if(!empty($u['latest_paid_order_id'])):?><br><small style="color:#28734b">Latest paid: <?=$e($u['latest_paid_plan'])?> · Order #<?=(int)$u['latest_paid_order_id']?></small><?php endif;?></td><td><?php if(!empty($u['ends_at'])):$daysLeft=(int)ceil((strtotime($u['ends_at'])-time())/86400);?><strong><?=$e(date('d M Y',strtotime($u['ends_at'])))?></strong><br><small class="<?=$daysLeft<=15?'pill bad':'muted'?>"><?=$daysLeft<0?'Expired':($daysLeft===0?'Expires today':$daysLeft.' days left')?><?=$daysLeft>=0&&$daysLeft<=15?' · Reminder window':''?></small><?php else:?><span class="muted">No expiry</span><?php endif;?></td><td><?=$e(date('d M Y',strtotime($u['created_at'])))?></td><td><?php if((int)$u['id']!==(int)$user['id']):?><form method="post" action="/admin/view-as.php" style="margin-bottom:6px"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="start"><input type="hidden" name="user_id" value="<?=(int)$u['id']?>"><button class="btn secondary" type="submit"><i class="bi bi-eye"></i> View as user</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="user_status"><input type="hidden" name="id" value="<?=(int)$u['id']?>"><input type="hidden" name="status" value="<?=$u['status']==='active'?'blocked':'active'?>"><button class="btn <?=$u['status']==='active'?'danger':'secondary'?>"><?=$u['status']==='active'?'Block':'Activate'?></button></form><?php else:?><span class="pill">Current Admin</span><?php endif;?></td><td><form method="post" class="actions"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="grant_plan"><input type="hidden" name="id" value="<?=(int)$u['id']?>"><select name="plan_id" style="max-width:100px;padding:7px;border:1px solid #dce5dd;border-radius:5px"><?php foreach($plans as $pl):?><option value="<?=(int)$pl['id']?>" <?=((string)($u['plan_code']??'free')===(string)$pl['code'])?'selected':''?>><?=$e($pl['name'])?></option><?php endforeach;?></select><input name="months" type="number" min="1" max="36" value="1" style="width:48px;padding:7px;border:1px solid #dce5dd;border-radius:5px"><button class="btn secondary">Grant</button></form><?php if(!empty($u['latest_paid_order_id']) && (string)$u['latest_paid_code']!=='free'):?><form method="post" style="margin-top:6px"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="sync_paid_plan"><input type="hidden" name="id" value="<?=(int)$u['id']?>"><button class="btn" title="Restore this user's plan from their latest paid order">Sync paid plan</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($tab==='support'):?>
<section class="cards">
<div class="card metric"><i class="bi bi-inbox"></i><small>Open / in progress</small><strong><?=$supportOpen?></strong></div>
<div class="card metric"><i class="bi bi-chat-heart"></i><small>Pending feedback</small><strong><?=$supportFeedback?></strong></div>
<div class="card metric"><i class="bi bi-lightning-charge"></i><small>Priority queue</small><strong><?=$supportPriority?></strong></div>
<div class="card metric"><i class="bi bi-list-check"></i><small>Tickets loaded</small><strong><?=count($supportTickets)?></strong></div>
</section>
<section class="card"><h2>Customer Support & Feedback Inbox</h2>
<p class="note">Support commitment: the first reply will be sent within 24–48 hours for every plan. Free requests enter the standard queue, Pro requests receive priority ordering and Business requests receive highest priority. Replies are visible in the customer's Help &amp; Support page.</p>
<div class="tablewrap"><table style="min-width:1100px"><thead><tr><th>Ticket</th><th>Customer / Plan</th><th>Type / Category</th><th>Priority</th><th>Status</th><th>Created / Updated</th><th>Conversation &amp; Reply</th></tr></thead><tbody>
<?php foreach($supportTickets as $sticket):?>
<tr>
<td><strong>#<?=(int)$sticket['id']?></strong><br><span class="muted"><?= $e($sticket['subject']) ?></span></td>
<td><strong><?=$e($sticket['name']??'Unknown user')?></strong><br><?=$e($sticket['email']??'')?><br><span class="pill"><?=$e($sticket['current_plan']??'Free')?></span></td>
<td><?=$sticket['request_type']==='feedback'?'Feedback':'Support' ?><br><small><?=$e(ucwords(str_replace('_',' ',$sticket['category'])))?></small><?php if(!empty($sticket['rating'])):?><br><small>Rating: <?=(int)$sticket['rating']?> / 5</small><?php endif;?></td>
<td><span class="pill <?=$sticket['priority']==='high'?'bad':($sticket['priority']==='priority'?'priority':'')?>"><?=bk_support_priority_label($sticket['priority'])?></span></td>
<td><span class="pill <?=$sticket['status']==='resolved'||$sticket['status']==='closed'?'ok':''?>"><?=$e(ucwords(str_replace('_',' ',$sticket['status'])))?></span></td>
<td><?=$e(date('d M Y H:i',strtotime($sticket['created_at'])))?><br><small>Updated: <?=$e(date('d M Y H:i',strtotime($sticket['updated_at'])))?></small></td>
<td style="white-space:normal;min-width:330px">
<details><summary style="cursor:pointer;color:#236b45;font-weight:800">Open conversation / reply</summary>
<div style="display:grid;gap:7px;margin:10px 0">
<?php $messageStmt=$db->prepare("SELECT id,sender_type,sender_name,message,created_at FROM bk_support_messages WHERE ticket_id=? ORDER BY id ASC");if($messageStmt):$messageTicketId=(int)$sticket['id'];$messageStmt->bind_param('i',$messageTicketId);$messageStmt->execute();$messageRows=$messageStmt->get_result();while($messageRow=$messageRows->fetch_assoc()):?>
<div style="padding:9px;border:1px solid #e6ece6;border-radius:6px;background:<?=$messageRow['sender_type']==='admin'?'#eef6ef':'#fafcfa'?>"><strong style="font-size:10px"><?=$e($messageRow['sender_type']==='admin'?'BillKendra Support':$messageRow['sender_name'])?></strong><small class="muted"> · <?=$e(date('d M Y H:i',strtotime($messageRow['created_at'])))?></small><div style="margin-top:5px;white-space:pre-wrap;overflow-wrap:anywhere"><?=$e($messageRow['message'])?></div><?php $attachmentQuery=$db->prepare("SELECT id,original_name,size_bytes FROM bk_support_attachments WHERE message_id=? ORDER BY id ASC");if($attachmentQuery){$attachmentMessageId=(int)$messageRow['id'];$attachmentQuery->bind_param('i',$attachmentMessageId);$attachmentQuery->execute();$attachmentRows=$attachmentQuery->get_result();while($attachment=$attachmentRows->fetch_assoc()):?><div style="margin-top:6px;font-size:11px"><i class="bi bi-paperclip"></i> <a href="/support-attachment.php?id=<?=(int)$attachment['id']?>"><?=$e($attachment['original_name'])?></a> <small class="muted">(<?=number_format(((int)$attachment['size_bytes'])/1024,0)?> KB)</small></div><?php endwhile;$attachmentQuery->close();}?></div>
<?php endwhile;$messageStmt->close();endif;?>
</div>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="support_reply"><input type="hidden" name="ticket_id" value="<?=(int)$sticket['id']?>">
<div class="field"><label>Reply to customer</label><textarea name="reply" required maxlength="5000" style="width:100%;min-height:75px;padding:9px;border:1px solid #dce5dd;border-radius:5px" placeholder="Write a clear support response…"></textarea></div>
<div class="field"><label>Attach files (optional)</label><input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.csv"><small class="muted">Up to 3 files · 5 MB each.</small></div>
<div class="actions" style="flex-wrap:wrap"><select name="status" style="padding:8px;border:1px solid #dce5dd;border-radius:5px"><option value="in_progress">In progress</option><option value="waiting_user">Waiting for customer</option><option value="resolved">Resolved</option><option value="closed">Close ticket</option><option value="open">Keep open</option></select><button class="btn">Send Reply</button></div>
</form></details></td></tr>
<?php endforeach;?><?php if(!$supportTickets):?><tr><td colspan="7" class="muted" style="text-align:center;padding:25px">No support requests or feedback yet.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php elseif($tab==='orders'):?><section class="card" style="border-color:#efcfad;background:#fffaf3"><h2>Clear historical test transactions</h2><p class="note">This removes every non-Live order and payment record (Test, Unknown and Coupon / zero-payment history), deletes their payment-captured audit entries, and restores any subscription activated from those records to the Free plan. Clearly marked Live records and manual plan grants are preserved. This cannot be undone.</p><form method="post" class="actions" style="flex-wrap:wrap" onsubmit="return confirm('Permanently delete all non-Live payment and order history and restore test-linked plans to Free?');"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="clear_test_payment_history"><input name="confirm_text" required autocomplete="off" placeholder="Type CLEAR TEST PAYMENTS" style="min-width:230px;max-width:300px;padding:9px;border:1px solid #d8c6b4;border-radius:6px"><button class="btn danger" type="submit">Delete old test transactions</button></form></section><section class="card"><h2>Subscription Orders</h2><div class="tablewrap"><table><thead><tr><th>Receipt / Order</th><th>Customer</th><th>Plan / Term</th><th>Original</th><th>Discount</th><th>Paid</th><th>Mode</th><th>Status</th><th>Created</th></tr></thead><tbody><?php foreach($orders as $o):$mode=(string)($o['gateway_mode']??'unknown');$modeLabel=$o['gateway']==='coupon'?'Coupon / No payment':($mode==='live'?'Live':($mode==='test'?'Test':'Legacy / Unknown'));?><tr><td><?=$e($o['receipt'])?><br><small>#<?=(int)$o['id']?> · <?=$e($o['gateway_order_id']??'')?></small></td><td><?=$e($o['name']??'')?><br><?=$e($o['email']??'')?></td><td><?=$e($o['plan_name'])?><br><?=$e($o['billing_period'])?></td><td><?=$e($money($o['original_amount_paise']))?></td><td><?=$e($money($o['discount_amount_paise']))?></td><td><?=$e($money($o['amount_paise']))?></td><td><span class="pill <?=$mode==='live'?'ok':($mode==='test'?'bad':'')?>"><?=$e($modeLabel)?></span></td><td><span class="pill <?=$o['status']==='paid'?'ok':'bad'?>"><?=$e($o['status'])?></span></td><td><?=$e(date('d M Y H:i',strtotime($o['created_at'])))?></td></tr><?php endforeach;?></tbody></table></div><h2 style="margin-top:20px">Live Captured Payments</h2><p class="note">Only verified live-mode Razorpay collections appear here. Test transactions are separated and are not counted as collected revenue.</p><div class="tablewrap"><table><thead><tr><th>Payment ID</th><th>Customer</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($payments as $p):?><tr><td><?=$e($p['gateway_payment_id']??'')?></td><td><?=$e($p['email']??'')?></td><td><?=$e($money($p['amount_paise']))?></td><td><?=$e($p['gateway'])?></td><td><?=$e($p['status'])?></td><td><?=$e($p['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><h2 style="margin-top:20px">Tools Orders &amp; Captured Payments</h2><p class="note">Individual paid-tool purchases are listed separately from Billing subscriptions. If Razorpay shows Captured but the order is still pending, paste its Payment ID here to verify and sync it.</p><form method="post" class="actions" style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="reconcile_tool_payment"><input name="tool_payment_id" required placeholder="Razorpay Payment ID · pay_..." style="min-width:260px;padding:9px;border:1px solid #d8e2d8;border-radius:6px"><button class="btn" type="submit">Verify &amp; Sync Captured Tool Payment</button></form><div class="tablewrap"><table><thead><tr><th>Receipt / Order</th><th>Customer</th><th>Tool</th><th>Term</th><th>Amount</th><th>Mode</th><th>Status</th><th>Paid / Created</th></tr></thead><tbody><?php if(!$toolOrders):?><tr><td colspan="8">No Tools orders yet.</td></tr><?php else:foreach($toolOrders as $to):$tm=(string)($to['gateway_mode']??'unknown');?><tr><td><?=$e($to['receipt'])?><br><small>#<?=(int)$to['id']?> · <?=$e($to['gateway_order_id']??'')?></small><?php if(!empty($to['gateway_payment_id'])):?><br><small><?=$e($to['gateway_payment_id'])?></small><?php endif;?></td><td><?=$e($to['name']??'')?> <br><?=$e($to['email']??'')?></td><td><?=$e($to['tool_slug'])?></td><td><?=$e($to['plan_term'])?></td><td><?=$e($money($to['amount_paise']))?></td><td><?=$e($tm==='live'?'Live':($tm==='test'?'Test':'Unknown'))?></td><td><span class="pill <?=$to['status']==='paid'?'ok':'bad'?>"><?=$e($to['status'])?></span></td><td><?=$e($to['paid_at']?:$to['created_at'])?></td></tr><?php endforeach;endif;?></tbody></table></div><?php if($testPayments):?><h2 style="margin-top:20px">Test Mode Payments</h2><p class="note">Sandbox/test transactions only. These are not real money collected.</p><div class="tablewrap"><table><thead><tr><th>Payment ID</th><th>Customer</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($testPayments as $p):?><tr><td><?=$e($p['gateway_payment_id']??'')?></td><td><?=$e($p['email']??'')?></td><td><?=$e($money($p['amount_paise']))?></td><td><?=$e($p['gateway'])?></td><td><?=$e($p['status'])?></td><td><?=$e($p['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?><?php if($legacyPayments):?><h2 style="margin-top:20px">Unclassified Historical Payments</h2><p class="note">These older records were saved before Test/Live mode tracking. Their environment cannot be confirmed, so they are excluded from live revenue.</p><div class="tablewrap"><table><thead><tr><th>Payment ID</th><th>Customer</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($legacyPayments as $p):?><tr><td><?=$e($p['gateway_payment_id']??'')?></td><td><?=$e($p['email']??'')?></td><td><?=$e($money($p['amount_paise']))?></td><td><?=$e($p['gateway'])?></td><td><?=$e($p['status'])?></td><td><?=$e($p['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php elseif($tab==='coupons'):?><div class="grid"><form class="card" method="post"><h2>Create discount coupon</h2><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="create_coupon"><div class="field"><label>Coupon code</label><input name="code" required maxlength="40" placeholder="WELCOME10"></div><div class="row2"><div class="field"><label>Discount type</label><select name="discount_type"><option value="percent">Percentage (%)</option><option value="fixed">Fixed amount (₹)</option></select></div><div class="field"><label>Discount value</label><input type="number" min="0.01" step="0.01" name="discount_value" required></div></div><div class="field"><label>Maximum redemptions (0 = unlimited)</label><input type="number" min="0" name="max_uses" value="0"></div><div class="field"><label>Expiry date (optional)</label><input type="date" name="expires_at"></div><button class="btn">Create Coupon</button></form><section class="card"><h2>Coupon rules</h2><p class="note">The coupon is applied at checkout in addition to the term discount. Percentage coupons are capped at the order value. Set an expiry date or maximum uses to control a campaign.</p></section></div><section class="card"><h2>Existing coupons</h2><div class="tablewrap"><table><thead><tr><th>Code</th><th>Discount</th><th>Uses</th><th>Expiry</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($coupons as $c):?><tr><td><strong><?=$e($c['code'])?></strong></td><td><?=$e($c['discount_type']==='percent'?$c['discount_value'].'%':'₹'.$c['discount_value'])?></td><td><?=(int)$c['used_count']?> / <?=$c['max_uses']?(int)$c['max_uses']:'∞'?></td><td><?=$e($c['expires_at']?:'No expiry')?></td><td><?=$c['is_active']?'Active':'Inactive'?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="toggle_coupon"><input type="hidden" name="id" value="<?=(int)$c['id']?>"><button class="btn secondary"><?=$c['is_active']?'Disable':'Enable'?></button></form></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($tab==='seasonal'):$seasonalDefaults=['newyear'=>['01-01','01-05',8],'republic'=>['01-23','01-26',7],'valentine'=>['02-10','02-14',5],'holi'=>['03-01','03-10',8],'summer'=>['04-01','05-15',5],'monsoon'=>['06-15','07-15',5],'independence'=>['08-10','08-15',7],'rakhi'=>['08-20','08-30',6],'ganesh'=>['09-01','09-15',6],'navratri'=>['10-01','10-25',8],'diwali'=>['10-26','11-10',10],'winter'=>['12-01','12-15',5],'christmas'=>['12-20','12-26',8],'newyear2'=>['12-27','01-05',8]];$seasonalValues=[];foreach($seasonalDefaults as $sk=>$sv){foreach(['start','end','discount'] as $ix=>$part){$seasonalValues[$sk.'_'.$part]=$sv[$ix];}}$sr=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key REGEXP '^(newyear|republic|valentine|holi|summer|monsoon|independence|rakhi|ganesh|navratri|diwali|winter|christmas|newyear2)_(start|end|discount)$'");if($sr)while($sv=$sr->fetch_assoc())$seasonalValues[$sv['setting_key']]=$sv['setting_value'];?>
<section class="card"><h2>Full-year festival & season offers</h2><p class="note">Recurring MM-DD schedules. Discounts are limited to 10%. Festival dates based on lunar calendars (Holi, Raksha Bandhan, Ganesh Utsav, Navratri and Diwali) can move each year, so update their dates here annually before the festival.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="action" value="save_seasonal_schedule"><div class="grid"><section class="card"><h2>New Year</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="newyear_start" value="<?=$e($seasonalValues['newyear_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="newyear_end" value="<?=$e($seasonalValues['newyear_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="newyear_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['newyear_discount'])?>" required></div></section><section class="card"><h2>Republic Day</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="republic_start" value="<?=$e($seasonalValues['republic_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="republic_end" value="<?=$e($seasonalValues['republic_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="republic_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['republic_discount'])?>" required></div></section><section class="card"><h2>Valentine / Customer Love</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="valentine_start" value="<?=$e($seasonalValues['valentine_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="valentine_end" value="<?=$e($seasonalValues['valentine_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="valentine_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['valentine_discount'])?>" required></div></section><section class="card"><h2>Holi</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="holi_start" value="<?=$e($seasonalValues['holi_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="holi_end" value="<?=$e($seasonalValues['holi_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="holi_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['holi_discount'])?>" required></div></section><section class="card"><h2>Summer Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="summer_start" value="<?=$e($seasonalValues['summer_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="summer_end" value="<?=$e($seasonalValues['summer_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="summer_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['summer_discount'])?>" required></div></section><section class="card"><h2>Monsoon Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="monsoon_start" value="<?=$e($seasonalValues['monsoon_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="monsoon_end" value="<?=$e($seasonalValues['monsoon_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="monsoon_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['monsoon_discount'])?>" required></div></section><section class="card"><h2>Independence Day</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="independence_start" value="<?=$e($seasonalValues['independence_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="independence_end" value="<?=$e($seasonalValues['independence_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="independence_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['independence_discount'])?>" required></div></section><section class="card"><h2>Raksha Bandhan</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="rakhi_start" value="<?=$e($seasonalValues['rakhi_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="rakhi_end" value="<?=$e($seasonalValues['rakhi_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="rakhi_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['rakhi_discount'])?>" required></div></section><section class="card"><h2>Ganesh Utsav</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="ganesh_start" value="<?=$e($seasonalValues['ganesh_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="ganesh_end" value="<?=$e($seasonalValues['ganesh_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="ganesh_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['ganesh_discount'])?>" required></div></section><section class="card"><h2>Navratri & Dussehra</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="navratri_start" value="<?=$e($seasonalValues['navratri_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="navratri_end" value="<?=$e($seasonalValues['navratri_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="navratri_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['navratri_discount'])?>" required></div></section><section class="card"><h2>Diwali Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="diwali_start" value="<?=$e($seasonalValues['diwali_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="diwali_end" value="<?=$e($seasonalValues['diwali_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="diwali_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['diwali_discount'])?>" required></div></section><section class="card"><h2>Winter Season</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="winter_start" value="<?=$e($seasonalValues['winter_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="winter_end" value="<?=$e($seasonalValues['winter_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="winter_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['winter_discount'])?>" required></div></section><section class="card"><h2>Christmas</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="christmas_start" value="<?=$e($seasonalValues['christmas_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="christmas_end" value="<?=$e($seasonalValues['christmas_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="christmas_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['christmas_discount'])?>" required></div></section><section class="card"><h2>Year End & New Year</h2><div class="row2"><div class="field"><label>Start (MM-DD)</label><input name="newyear2_start" value="<?=$e($seasonalValues['newyear2_start'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div><div class="field"><label>End (MM-DD)</label><input name="newyear2_end" value="<?=$e($seasonalValues['newyear2_end'])?>" pattern="[0-9]{2}-[0-9]{2}" required></div></div><div class="field"><label>Discount (%) · max 10</label><input type="number" name="newyear2_discount" min="0" max="10" step="0.5" value="<?=$e($seasonalValues['newyear2_discount'])?>" required></div></section></div><button class="btn">Save full-year schedules</button></form></section>
<?php elseif($tab==='ads'):
$adEnabled='0';$adSnippet='';
$ar=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN ('ad_network_enabled','ad_network_desktop_code')");
if($ar)while($av=$ar->fetch_assoc()){if($av['setting_key']==='ad_network_enabled')$adEnabled=(string)$av['setting_value'];if($av['setting_key']==='ad_network_desktop_code')$adSnippet=(string)$av['setting_value'];}
?>
<section class="card">
 <h2>Ad Network · Desktop Banner</h2>
 <p class="note">यहाँ desktop banner ad का code और on/off setting रख सकते हैं। अभी website पर code execute नहीं होगा; पहले ad provider और script domain verify करना जरूरी है।</p>
 <div class="pill <?=$adEnabled==='1'?'ok':'bad'?>">Setting: <?=$adEnabled==='1'?'Enabled':'Disabled'?></div>
 <form method="post" style="margin-top:16px">
  <input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>">
  <input type="hidden" name="action" value="save_ad_network_settings">
  <label style="display:flex;align-items:center;gap:10px;margin:12px 0"><input type="checkbox" name="ad_enabled" value="1" <?=$adEnabled==='1'?'checked':''?>><strong>Enable desktop banner setting</strong></label>
  <div class="field"><label>Desktop Ad Code (728 × 90)</label><textarea name="ad_snippet" rows="9" maxlength="12000" spellcheck="false" style="width:100%;font-family:monospace;font-size:12px"><?= $e($adSnippet) ?></textarea></div>
  <p class="note">Mobile users के लिए यह slot नहीं है। Razorpay checkout, payment pages और Super Admin पर ads नहीं दिखाए जाएंगे।</p>
  <button class="btn">Save Ad Settings</button>
 </form>
 <section class="card" style="margin-top:14px">
 <h3>Adsterra Ad Units · Device & Status Controls</h3>
 <p class="note">हर unit के नीचे उसका पूरा Adsterra code paste करें। Code और PC/Mobile/Active settings एक साथ सेव होंगी। सुरक्षा के लिए code अभी केवल store होगा, website पर execute नहीं होगा।</p>
 <?php
 $adUnits=[
  'popunder_1'=>['Popunder','33193071','Popunder'],
  'nativebanner_1'=>['Native Banner','33193072','Image / native placement'],
  'socialbar_1'=>['Social Bar','33193073','Social Bar'],
  'smartlink_1'=>['Smartlink','33193074','Smartlink'],
  '468x60_1'=>['Banner 468×60','33193075','468×60'],
  '300x250_1'=>['Banner 300×250','33193076','300×250'],
  '160x300_1'=>['Banner 160×300','33193077','160×300'],
  '160x600_1'=>['Banner 160×600','33193078','160×600'],
  '320x50_1'=>['Banner 320×50','33193079','320×50'],
  '728x90_1'=>['Banner 728×90','33193080','728×90']
 ];
 $adUnitValues=[];
 $ar=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key LIKE 'adunit\\_%' ESCAPE '\\\\'");
 if($ar)while($av=$ar->fetch_assoc())$adUnitValues[$av['setting_key']]=$av['setting_value'];
 ?>
 <form method="post">
  <input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>">
  <input type="hidden" name="action" value="save_ad_units">
  <div class="tablewrap"><table><thead><tr><th>Ad Unit</th><th>Zone ID</th><th>Status</th><th>PC / Desktop</th><th>Mobile</th></tr></thead><tbody>
  <?php foreach($adUnits as $unitKey=>$unitInfo):
   $isActive=($adUnitValues['adunit_'.$unitKey.'_active']??'0')==='1';
   $isPc=($adUnitValues['adunit_'.$unitKey.'_pc']??'0')==='1';
   $isMobile=($adUnitValues['adunit_'.$unitKey.'_mobile']??'0')==='1';
    $unitCode=(string)($adUnitValues['adunit_'.$unitKey.'_code']??'');
  ?>
  <tr>
   <td><strong><?=$e($unitInfo[0])?></strong></td><td><?=$e($unitInfo[1])?></td>
   <td><label><input type="checkbox" name="units[<?=$e($unitKey)?>][active]" value="1" <?=$isActive?'checked':''?>> Active</label></td>
   <td><label><input type="checkbox" name="units[<?=$e($unitKey)?>][pc]" value="1" <?=$isPc?'checked':''?>> Enable</label></td>
   <td><label><input type="checkbox" name="units[<?=$e($unitKey)?>][mobile]" value="1" <?=$isMobile?'checked':''?>> Enable</label></td>
  </tr>
   <tr><td colspan="5"><label for="adcode_<?=$e($unitKey)?>"><strong><?=$e($unitInfo[0])?> · Ad Code</strong></label><textarea id="adcode_<?=$e($unitKey)?>" name="units[<?=$e($unitKey)?>][code]" rows="5" maxlength="20000" spellcheck="false" placeholder="Paste complete Adsterra code for Zone <?=$e($unitInfo[1])?>" style="width:100%;box-sizing:border-box;font-family:monospace;font-size:12px"><?= $e($unitCode) ?></textarea></td></tr>
  <?php endforeach;?>
  </tbody></table></div>
  <button class="btn" style="margin-top:14px">Save All Ad Unit Settings</button>
 </form>
</section>
<section class="card" style="margin-top:14px"><h3>Security check</h3><p class="note">आपके दिए code में external script domain <strong>bauval.org</strong> है। यह Adsterra का आधिकारिक domain नहीं है। Dashboard से नया code verify किए बिना इसे live site पर execute न करें।</p></section>
</section>
<?php elseif($tab==='gateway'):?><section class="card"><h2>Razorpay connection status</h2><p><span class="pill <?=defined('BK_RAZORPAY_KEY_ID')&&BK_RAZORPAY_KEY_ID!==''?'ok':'bad'?>">Key ID: <?=defined('BK_RAZORPAY_KEY_ID')&&BK_RAZORPAY_KEY_ID!==''?'Configured':'Missing'?></span> <span class="pill <?=defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_SECRET!==''?'ok':'bad'?>">Key secret: <?=defined('BK_RAZORPAY_KEY_SECRET')&&BK_RAZORPAY_KEY_SECRET!==''?'Configured':'Missing'?></span> <span class="pill <?=defined('BK_RAZORPAY_WEBHOOK_SECRET')&&BK_RAZORPAY_WEBHOOK_SECRET!==''?'ok':'bad'?>">Webhook secret: <?=defined('BK_RAZORPAY_WEBHOOK_SECRET')&&BK_RAZORPAY_WEBHOOK_SECRET!==''?'Configured':'Missing'?></span></p><p class="note">For security, API credentials cannot be entered or viewed in this web panel. Add them to the private /public_html/config.php file in Hostinger. Keep the live secret and webhook secret out of GitHub and chat.</p><pre style="white-space:pre-wrap;background:#f6f8f6;padding:12px;border-radius:6px;font-size:11px">define('BK_SUPER_ADMIN_EMAIL', 'admin@billkendra.com');
define('BK_RAZORPAY_KEY_ID', 'YOUR_RAZORPAY_KEY_ID');
define('BK_RAZORPAY_KEY_SECRET', 'YOUR_RAZORPAY_KEY_SECRET');
define('BK_RAZORPAY_WEBHOOK_SECRET', 'YOUR_WEBHOOK_SECRET');</pre><p class="note">Razorpay webhook URL: https://billkendra.com/razorpay-webhook.php<br>Required event: payment.captured</p></section>
<?php elseif($tab==='activity'):?><section class="card"><h2>Recent audit activity</h2><div class="tablewrap"><table><thead><tr><th>When</th><th>Admin</th><th>Target user</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach($audit as $a):?><tr><td><?=$e($a['created_at'])?></td><td><?=$e($a['admin_email']??'System')?></td><td><?=$e($a['target_email']??'—')?></td><td><?=$e($a['action'])?></td><td><?=$e($a['details'])?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
</main></div></body></html>
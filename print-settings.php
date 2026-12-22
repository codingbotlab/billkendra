<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
$db=bk_db();
$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_returns (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_return_scope(user_id,business_id,branch_id,return_date),INDEX idx_return_purchase(purchase_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_return_print_settings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 business_id BIGINT UNSIGNED NOT NULL,
 settings_json LONGTEXT NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_return_print_user_business(user_id,business_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_user_print_settings (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 settings_json TEXT NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_bk_print_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$presets=[
 'a4-tax'=>['name'=>'A4 GST Detailed','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'10','font_size'=>'10','columns'=>['product','sku','barcode','hsn','qty','rate','discount','gst','amount']],
 'a4-simple'=>['name'=>'A4 Simple Invoice','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'12','font_size'=>'11','columns'=>['product','qty','rate','amount']],
 'a4-landscape'=>['name'=>'A4 Landscape Wide','paper_size'=>'A4','orientation'=>'landscape','custom_width_mm'=>'297','custom_height_mm'=>'210','margin_mm'=>'10','font_size'=>'10','columns'=>['product','sku','barcode','hsn','qty','rate','discount','gst','amount']],
 'a5-gst'=>['name'=>'A5 GST Invoice','paper_size'=>'A5','orientation'=>'portrait','custom_width_mm'=>'148','custom_height_mm'=>'210','margin_mm'=>'7','font_size'=>'9','columns'=>['product','sku','hsn','qty','rate','discount','gst','amount']],
 'a5-compact'=>['name'=>'A5 Compact Bill','paper_size'=>'A5','orientation'=>'portrait','custom_width_mm'=>'148','custom_height_mm'=>'210','margin_mm'=>'6','font_size'=>'10','columns'=>['product','qty','rate','amount']],
 'a4-half'=>['name'=>'A4 Half Paper (A5)','paper_size'=>'A5','orientation'=>'portrait','custom_width_mm'=>'148','custom_height_mm'=>'210','margin_mm'=>'5','font_size'=>'9','columns'=>['product','qty','rate','discount','gst','amount']],
 'letter'=>['name'=>'Letter Standard','paper_size'=>'Letter','orientation'=>'portrait','custom_width_mm'=>'216','custom_height_mm'=>'279','margin_mm'=>'10','font_size'=>'10','columns'=>['product','sku','qty','rate','discount','gst','amount']],
 'legal'=>['name'=>'Legal Detailed','paper_size'=>'Legal','orientation'=>'portrait','custom_width_mm'=>'216','custom_height_mm'=>'356','margin_mm'=>'12','font_size'=>'10','columns'=>['product','sku','barcode','hsn','qty','rate','discount','gst','amount']],
 'thermal-80'=>['name'=>'Thermal 80mm Full','paper_size'=>'80mm','orientation'=>'portrait','custom_width_mm'=>'80','custom_height_mm'=>'297','margin_mm'=>'2','font_size'=>'9','columns'=>['product','sku','qty','rate','amount']],
 'thermal-80-basic'=>['name'=>'Thermal 80mm Basic','paper_size'=>'80mm','orientation'=>'portrait','custom_width_mm'=>'80','custom_height_mm'=>'297','margin_mm'=>'2','font_size'=>'10','columns'=>['product','qty','amount']],
 'thermal-58'=>['name'=>'Thermal 58mm Mini','paper_size'=>'58mm','orientation'=>'portrait','custom_width_mm'=>'58','custom_height_mm'=>'297','margin_mm'=>'1','font_size'=>'8','columns'=>['product','qty','amount']],
 'a4-retail'=>['name'=>'A4 Retail Compact','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'10','font_size'=>'10','columns'=>['product','qty','rate','discount','amount']],
 'a4-wholesale'=>['name'=>'A4 Wholesale GST','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'10','font_size'=>'10','columns'=>['product','sku','hsn','qty','rate','gst','amount']],
 'a4-no-gst'=>['name'=>'A4 Non-GST Bill','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'12','font_size'=>'11','columns'=>['product','sku','qty','rate','amount']],
 'a4-gst-landscape'=>['name'=>'A4 GST Landscape','paper_size'=>'A4','orientation'=>'landscape','custom_width_mm'=>'297','custom_height_mm'=>'210','margin_mm'=>'8','font_size'=>'9','columns'=>['product','sku','barcode','hsn','qty','rate','discount','gst','amount']],
 'a5-retail'=>['name'=>'A5 Retail Invoice','paper_size'=>'A5','orientation'=>'portrait','custom_width_mm'=>'148','custom_height_mm'=>'210','margin_mm'=>'6','font_size'=>'10','columns'=>['product','qty','rate','discount','amount']],
 'a5-landscape'=>['name'=>'A5 Landscape Bill','paper_size'=>'A5','orientation'=>'landscape','custom_width_mm'=>'210','custom_height_mm'=>'148','margin_mm'=>'6','font_size'=>'9','columns'=>['product','sku','qty','rate','gst','amount']],
 'thermal-80-gst'=>['name'=>'Thermal 80mm GST','paper_size'=>'80mm','orientation'=>'portrait','custom_width_mm'=>'80','custom_height_mm'=>'297','margin_mm'=>'2','font_size'=>'8','columns'=>['product','qty','rate','gst','amount']],
 'thermal-80-discount'=>['name'=>'Thermal 80mm Discount','paper_size'=>'80mm','orientation'=>'portrait','custom_width_mm'=>'80','custom_height_mm'=>'297','margin_mm'=>'2','font_size'=>'8','columns'=>['product','qty','rate','discount','amount']],
 'thermal-58-basic'=>['name'=>'Thermal 58mm Basic','paper_size'=>'58mm','orientation'=>'portrait','custom_width_mm'=>'58','custom_height_mm'=>'297','margin_mm'=>'1','font_size'=>'8','columns'=>['product','qty','rate','amount']],
 'custom-100x150'=>['name'=>'Custom 100 × 150mm','paper_size'=>'Custom','orientation'=>'portrait','custom_width_mm'=>'100','custom_height_mm'=>'150','margin_mm'=>'3','font_size'=>'9','columns'=>['product','qty','rate','amount']]
];
$defaults=['preset'=>'a4-tax','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'10','font_size'=>'10','columns'=>['product','sku','qty','rate','discount','gst','amount'],'terms_conditions'=>''];
$settings=$defaults;
$q=$db->prepare('SELECT settings_json FROM bk_user_print_settings WHERE user_id=? LIMIT 1');
$uid=(int)$user['id'];
$latestPurchaseId=0;$latestPurchase=$db->prepare('SELECT id FROM bk_purchases WHERE user_id=? ORDER BY id DESC LIMIT 1');if($latestPurchase){$latestPurchase->bind_param('i',$uid);$latestPurchase->execute();$latestRow=$latestPurchase->get_result()->fetch_assoc();$latestPurchaseId=(int)($latestRow['id']??0);$latestPurchase->close();}
$returnPrintDefaults=['preset'=>'return-a4','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'12','font_size'=>'10','color'=>'#176b4b','columns'=>['product','sku','barcode','hsn','color','size','qty','rate','gst','amount'],'show_subtotal'=>1,'show_gst'=>1,'show_grand_total'=>1,'show_amount_words'=>1,'show_reason'=>1,'show_notes'=>1,'show_signature'=>1,'show_generated'=>1];
$returnPresets=[
 'return-a4'=>['name'=>'A4 Return Detailed','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'12','font_size'=>'10'],
 'return-a4-compact'=>['name'=>'A4 Return Compact','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'7','font_size'=>'9'],
 'return-a4-landscape'=>['name'=>'A4 Return Landscape','paper_size'=>'A4','orientation'=>'landscape','custom_width_mm'=>'297','custom_height_mm'=>'210','margin_mm'=>'8','font_size'=>'9'],
 'return-a5'=>['name'=>'A5 Return Bill','paper_size'=>'A5','orientation'=>'portrait','custom_width_mm'=>'148','custom_height_mm'=>'210','margin_mm'=>'7','font_size'=>'9'],
 'return-80mm'=>['name'=>'Thermal 80mm Return','paper_size'=>'80mm','orientation'=>'portrait','custom_width_mm'=>'80','custom_height_mm'=>'297','margin_mm'=>'2','font_size'=>'8'],
 'return-58mm'=>['name'=>'Thermal 58mm Return','paper_size'=>'58mm','orientation'=>'portrait','custom_width_mm'=>'58','custom_height_mm'=>'297','margin_mm'=>'1','font_size'=>'8'],
 'return-custom'=>['name'=>'Custom 100 × 150mm','paper_size'=>'Custom','orientation'=>'portrait','custom_width_mm'=>'100','custom_height_mm'=>'150','margin_mm'=>'3','font_size'=>'9']
];
$returnPrintSettings=$returnPrintDefaults;
$returnSettingsBusinessId=(int)($_SESSION['bk_business_id']??0);
$latestReturn=$db->prepare('SELECT id,business_id FROM bk_purchase_returns WHERE user_id=? ORDER BY id DESC LIMIT 1');
if($latestReturn){$latestReturn->bind_param('i',$uid);$latestReturn->execute();$latestReturnRow=$latestReturn->get_result()->fetch_assoc();$latestReturnId=(int)($latestReturnRow['id']??0);if($latestReturnId>0)$returnSettingsBusinessId=(int)$latestReturnRow['business_id'];$latestReturn->close();}else{$latestReturnId=0;}
if($returnSettingsBusinessId<=0){$firstBusiness=$db->prepare('SELECT id FROM bk_businesses WHERE user_id=? ORDER BY id LIMIT 1');if($firstBusiness){$firstBusiness->bind_param('i',$uid);$firstBusiness->execute();$firstBusinessRow=$firstBusiness->get_result()->fetch_assoc();$returnSettingsBusinessId=(int)($firstBusinessRow['id']??0);$firstBusiness->close();}}

$returnPrintSettings['business_id']=$returnSettingsBusinessId;
if($returnSettingsBusinessId>0){$rps=$db->prepare('SELECT settings_json FROM bk_purchase_return_print_settings WHERE user_id=? AND business_id=? LIMIT 1');$rps->bind_param('ii',$uid,$returnSettingsBusinessId);$rps->execute();$rpsRow=$rps->get_result()->fetch_assoc();$rps->close();if($rpsRow){$rpsDecoded=json_decode((string)$rpsRow['settings_json'],true);if(is_array($rpsDecoded))$returnPrintSettings=array_merge($returnPrintDefaults,$rpsDecoded);}}
$returnLabels=['product'=>'Product','sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN','color'=>'Color','size'=>'Size','qty'=>'Return Qty','rate'=>'Purchase Rate','gst'=>'GST %','amount'=>'Return Amount'];
$returnPrintSettings['columns']=array_values(array_intersect(array_keys($returnLabels),is_array($returnPrintSettings['columns']??null)?$returnPrintSettings['columns']:[]));foreach(['product','amount'] as $requiredReturnColumn)if(!in_array($requiredReturnColumn,$returnPrintSettings['columns'],true))$returnPrintSettings['columns'][]=$requiredReturnColumn;
$returnNotice='';$returnError='';
$q->bind_param('i',$uid);$q->execute();$savedRow=$q->get_result()->fetch_assoc();$q->close();
if($savedRow){$decoded=json_decode((string)$savedRow['settings_json'],true);if(is_array($decoded))$settings=array_merge($defaults,$decoded);}
$error='';$notice='';
$allowedColumns=['product','sku','barcode','hsn','qty','rate','discount','gst','amount'];
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_return_print_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $saveBusinessId=(int)($_POST['business_id']??0);$verifyBusiness=$db->prepare('SELECT id FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');$verifyBusiness->bind_param('ii',$saveBusinessId,$uid);$verifyBusiness->execute();$validBusiness=$verifyBusiness->get_result()->fetch_assoc();$verifyBusiness->close();
 if(!$validBusiness){$returnError='Select a valid business before saving Purchase Return print settings.';}
 else{
  $postedPreset=(string)($_POST['return_preset']??'custom');$returnPrintSettings=$returnPrintDefaults;
  $returnPrintSettings['preset']=isset($returnPresets[$postedPreset])?$postedPreset:'custom';
  $returnPrintSettings['paper_size']=in_array($_POST['return_paper_size']??'A4',['A4','A5','Letter','Legal','80mm','58mm','Custom'],true)?(string)$_POST['return_paper_size']:'A4';
  $returnPrintSettings['orientation']=in_array($_POST['return_orientation']??'portrait',['portrait','landscape'],true)?(string)$_POST['return_orientation']:'portrait';
  $returnPrintSettings['custom_width_mm']=(string)max(50,min(500,(int)($_POST['return_custom_width_mm']??210)));
  $returnPrintSettings['custom_height_mm']=(string)max(80,min(600,(int)($_POST['return_custom_height_mm']??297)));
  $returnPrintSettings['margin_mm']=(string)max(0,min(25,(int)($_POST['return_margin_mm']??12)));
  $returnPrintSettings['font_size']=(string)max(7,min(16,(int)($_POST['return_font_size']??10)));
  $returnColor=strtolower((string)($_POST['return_color']??'#176b4b'));$returnPrintSettings['color']=preg_match('/^#[0-9a-f]{6}$/',$returnColor)?$returnColor:'#176b4b';
  $allowedReturnColumns=array_keys($returnLabels);$postedCols=$_POST['return_columns']??[];$returnPrintSettings['columns']=array_values(array_intersect($allowedReturnColumns,is_array($postedCols)?$postedCols:[]));foreach(['product','amount'] as $requiredReturnColumn)if(!in_array($requiredReturnColumn,$returnPrintSettings['columns'],true))$returnPrintSettings['columns'][]=$requiredReturnColumn;
  foreach(['show_subtotal','show_gst','show_grand_total','show_amount_words','show_reason','show_notes','show_signature','show_generated'] as $flag)$returnPrintSettings[$flag]=isset($_POST[$flag])?1:0;
  $returnJson=json_encode($returnPrintSettings,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  $save=$db->prepare('INSERT INTO bk_purchase_return_print_settings(user_id,business_id,settings_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json)');
  $save->bind_param('iis',$uid,$saveBusinessId,$returnJson);
  if($save->execute()){$returnNotice='Purchase Return print settings saved separately.';$returnSettingsBusinessId=$saveBusinessId;}else{$returnError='Purchase Return print settings could not be saved.';}
  $save->close();
 }
}
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_POST['save_return_print_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $settings['preset']=(string)($_POST['preset']??'custom');
 if(!isset($presets[$settings['preset']])&&$settings['preset']!=='custom')$settings['preset']='custom';
 $settings['paper_size']=in_array($_POST['paper_size']??'A4',['A4','A5','Letter','Legal','80mm','58mm','Custom'],true)?$_POST['paper_size']:'A4';
 $settings['orientation']=in_array($_POST['orientation']??'portrait',['portrait','landscape'],true)?$_POST['orientation']:'portrait';
 $settings['custom_width_mm']=(string)max(50,min(500,(int)($_POST['custom_width_mm']??210)));
 $settings['custom_height_mm']=(string)max(80,min(600,(int)($_POST['custom_height_mm']??297)));
 $settings['margin_mm']=(string)max(0,min(25,(int)($_POST['margin_mm']??10)));
 $settings['font_size']=(string)max(7,min(16,(int)($_POST['font_size']??10)));
 $settings['terms_conditions']=mb_substr(trim((string)($_POST['terms_conditions']??'')),0,3000);
 $cols=$_POST['columns']??[];
 $settings['columns']=array_values(array_intersect($allowedColumns,is_array($cols)?$cols:[]));
 if(!in_array('product',$settings['columns'],true))array_unshift($settings['columns'],'product');
 if(!in_array('amount',$settings['columns'],true))$settings['columns'][]='amount';
 $json=json_encode($settings,JSON_UNESCAPED_SLASHES);
 $save=$db->prepare('INSERT INTO bk_user_print_settings(user_id,settings_json) VALUES(?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json),updated_at=CURRENT_TIMESTAMP');
 if($save){$save->bind_param('is',$uid,$json);if($save->execute()){$notice='Print settings saved for your account.';}else{$error='Print settings could not be saved.';}$save->close();}else{$error='Print settings could not be prepared.';}
}
$csrf=bk_csrf_token();
$labels=['product'=>'Product Name','sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN','qty'=>'Qty','rate'=>'Rate','discount'=>'Discount','gst'=>'GST','amount'=>'Amount'];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Print Settings | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link rel="stylesheet" href="/assets/css/responsive.css?v=3"><style>
*{box-sizing:border-box}body{margin:0;background:var(--bk-page,#f3f6f3);color:var(--bk-text,#243129);font:13px system-ui,Arial}.top{height:56px;background:var(--bk-sidebar,#172b25);color:white;display:flex;align-items:center;padding:0 20px;gap:12px}.top a{color:white;text-decoration:none;font-weight:800}.top span{margin-left:auto}.wrap{max-width:1450px;margin:auto;padding:18px}.heading{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.grid{display:grid;grid-template-columns:minmax(300px,440px) minmax(0,1fr);gap:16px;margin-top:14px;align-items:start}.panel{background:var(--bk-surface,#fff);border:1px solid #dfe7e1;border-radius:9px;padding:16px}.panel h2{font-size:15px;margin:0 0 13px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:11px}.field{display:flex;flex-direction:column;gap:5px;min-width:0}.field label{font-size:12px;font-weight:700}.field input,.field select,.field textarea{width:100%;min-height:38px;padding:7px 9px;border:1px solid #ccd8cf;border-radius:5px;background:#fff;color:#243129}.field textarea{min-height:100px;resize:vertical;padding:9px;border:1px solid #ccd8cf;border-radius:5px;font:inherit}.checks{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}.check{display:flex;align-items:center;gap:7px;padding:8px;border:1px solid #e1e8e2;border-radius:6px;background:#fbfdfb}.check input{width:16px;height:16px}.presets{display:grid;grid-template-columns:1fr 1fr;gap:7px}.preset{border:1px solid #d7e1d9;border-radius:6px;background:#fff;padding:9px;text-align:left;cursor:pointer;font-size:11px}.preset.active{border-color:var(--bk-primary,#176b4b);background:color-mix(in srgb,var(--bk-primary,#176b4b) 8%,white);font-weight:700}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.btn{border:0;border-radius:6px;background:var(--bk-primary,#176b4b);color:#fff;padding:10px 15px;cursor:pointer;font-weight:700}.btn.alt{background:#e9efeb;color:#26372c}.msg{padding:10px;margin:10px 0;border-radius:6px;background:#eef7ed;color:#21643f}.msg.err{background:#fff0ee;color:#a33}.muted{font-size:11px;color:#748178}.preview-shell{background:#e9efeb;padding:18px;border-radius:8px;overflow:auto}.paper{margin:0 auto;background:#fff;color:#1f2b23;box-shadow:0 4px 20px #0002;padding:18px;max-width:100%;min-height:420px}.paper-head{display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid #cfd8d0;padding-bottom:10px}.paper-head strong{font-size:16px}.paper-title{text-align:center;font-weight:800;margin:12px 0}.paper-meta{display:flex;justify-content:space-between;font-size:10px;margin:10px 0}.demo-table{width:100%;border-collapse:collapse;table-layout:fixed}.demo-table th,.demo-table td{border-bottom:1px solid #e1e7e2;padding:6px 3px;text-align:left;font-size:10px;overflow-wrap:anywhere}.demo-table th{background:#f3f6f3}.demo-total{text-align:right;margin-top:12px;font-size:11px;line-height:1.9}.paper-foot{border-top:1px dashed #bbc8bd;margin-top:14px;padding-top:9px;font-size:9px;text-align:center}.msg-state{font-size:11px;color:#708078}.print-tabs{display:flex;gap:6px;margin:14px 0 0;border-bottom:1px solid #dce5dd}.print-tab{border:1px solid #dce5dd;border-bottom:0;background:#edf2ee;color:#425349;padding:11px 18px;border-radius:6px 6px 0 0;font-weight:750;cursor:pointer}.print-tab.active{background:#176b4b;color:#fff;border-color:#176b4b}.purchase-tab-panel{display:none;margin-top:14px}.purchase-tab-panel.active{display:block}.invoice-tab-panel{display:block}.invoice-tab-panel.hidden{display:none}.purchase-tab-panel .panel{max-width:none;padding:18px;border:1px solid #dce7df;border-radius:12px;box-shadow:0 4px 18px #183b2810}
#purchasePrintPanel>section>h2{display:flex;align-items:center;gap:9px;font-size:17px;color:#173d2c;margin:0 0 7px}
#purchasePrintPanel>section>p.muted{margin:0 0 12px}
#purchasePrintFrame{display:block;width:100%;height:1500px;border:1px solid #dce7df;border-radius:10px;background:#f5f8f6}
@media(max-width:600px){#purchasePrintPanel>section{padding:10px}#purchasePrintFrame{border-radius:7px}}@media(max-width:560px){.print-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr))}.print-tab{padding:10px 5px;font-size:11px;line-height:1.25}}@media(max-width:900px){.grid{grid-template-columns:1fr}}@media(max-width:560px){.wrap{padding:12px}.fields,.checks,.presets{grid-template-columns:1fr}.preview-shell{padding:8px}.paper{padding:10px}}
</style></head><body><header class="top"><a href="/dashboard.php">BillKendra</a><span>Settings / Print Settings</span><span><?=bk_e($user['name']??'Account')?></span></header><?php require __DIR__.'/includes/main-nav.php'; ?><main class="wrap">
<div class="heading"><div><h1 style="font-size:21px;margin:0">Print Settings</h1><p class="muted">Choose a ready-made invoice layout or customize paper size and visible columns.</p></div><span class="msg-state" id="previewState">Live preview</span></div>
<div class="print-tabs" role="tablist" aria-label="Print setting categories"><button type="button" class="print-tab active" id="invoicePrintTab" role="tab" aria-selected="true">Invoice Print</button><button type="button" class="print-tab" id="purchasePrintTab" role="tab" aria-selected="false">Purchase Print Setting</button><button type="button" class="print-tab" id="purchaseReturnPrintTab" role="tab" aria-selected="false">Purchase Return Print Setting</button></div>
<?php if($notice):?><div class="msg"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="msg err"><?=bk_e($error)?></div><?php endif;?>
<div class="invoice-tab-panel" id="invoicePrintPanel">
<form method="post" id="printSettingsForm"><input type="hidden" name="csrf_token" value="<?=bk_e($csrf)?>">
<div class="grid"><section class="panel"><h2>21 Ready-made Presets</h2><div class="presets" id="presetList"><?php foreach($presets as $id=>$preset):?><button class="preset" type="button" data-preset="<?=$id?>"><?=bk_e($preset['name'])?></button><?php endforeach;?></div>
<h2 style="margin-top:18px">Page & Layout</h2><div class="fields">
<div class="field"><label>Selected Preset</label><select name="preset" id="preset"><option value="custom">Custom layout</option><?php foreach($presets as $id=>$preset):?><option value="<?=$id?>"><?=bk_e($preset['name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>Paper Size</label><select name="paper_size" id="paper_size"><?php foreach(['A4','A5','Letter','Legal','80mm','58mm','Custom'] as $v):?><option value="<?=$v?>"><?=$v?></option><?php endforeach;?></select></div>
<div class="field"><label>Orientation</label><select name="orientation" id="orientation"><option value="portrait">Portrait</option><option value="landscape">Landscape</option></select></div>
<div class="field"><label>Font Size</label><select name="font_size" id="font_size"><?php foreach(range(7,16) as $v):?><option value="<?=$v?>"><?=$v?> px</option><?php endforeach;?></select></div>
<div class="field"><label>Print Margin</label><select name="margin_mm" id="margin_mm"><?php foreach([0,1,2,3,5,7,10,12,15,20,25] as $v):?><option value="<?=$v?>"><?=$v?> mm</option><?php endforeach;?></select></div>
<div class="field"><label>Custom Width (mm)</label><input type="number" min="50" max="500" name="custom_width_mm" id="custom_width_mm"></div>
<div class="field"><label>Custom Height (mm)</label><input type="number" min="80" max="600" name="custom_height_mm" id="custom_height_mm"></div>
</div>
<h2 style="margin-top:18px">Invoice Columns</h2><div class="checks"><?php foreach($labels as $key=>$label):?><label class="check"><input type="checkbox" name="columns[]" value="<?=$key?>" data-column="<?=$key?>"> <span><?=bk_e($label)?></span></label><?php endforeach;?></div>
<div class="muted" style="margin-top:7px">Product Name and Amount are always kept visible so the printed bill remains understandable.</div>
<h2 style="margin-top:18px">Terms &amp; Conditions</h2><div class="field"><label for="terms_conditions">Bill पर दिखाने के लिए T&amp;C</label><textarea id="terms_conditions" name="terms_conditions" maxlength="3000" placeholder="1. Goods once sold will not be taken back.&#10;2. Please check items before leaving."><?=bk_e($settings['terms_conditions']??'')?></textarea><span class="muted">यह टेक्स्ट हर नए बिल पर print होगा। खाली छोड़ने पर T&amp;C नहीं दिखेंगे।</span></div>
<div class="actions"><button class="btn" type="submit"><i class="bi bi-save"></i> Save Print Settings</button><button class="btn alt" type="button" id="resetPreset">Reset Default</button></div></section>
<section class="panel"><h2>Live Print Preview</h2><div class="preview-shell"><div class="paper" id="paperPreview"><div class="paper-head"><strong>NAV Enterprises</strong><span>GST TAX INVOICE</span></div><div class="paper-title">SALE INVOICE</div><div class="paper-meta"><span>Invoice: BK-SAL-1001<br>Date: 19-12-2026</span><span>Customer: Sample Customer<br>Payment: UPI</span></div><table class="demo-table"><thead><tr id="previewHead"></tr></thead><tbody><tr id="previewRow"></tr><tr id="previewRow2"></tr></tbody></table><div class="demo-total"><div>Subtotal: ₹1,500.00</div><div>Discount: ₹100.00</div><div>GST: ₹66.67</div><strong>Grand Total: ₹1,400.00</strong></div><div class="paper-terms" id="previewTerms" style="white-space:pre-line;margin-top:12px;font-size:9px"></div><div class="paper-foot">Thank you for your business</div></div></div><p class="muted">Sample invoice only. Your live sales bills and inventory are not changed by this preview.</p></section></div></form></div><div class="purchase-tab-panel" id="purchasePrintPanel"><section class="panel"><h2><i class="bi bi-printer"></i> Purchase Print Setting</h2><p class="muted">Purchase invoice ke liye alag print layout, paper size, columns, supplier details aur totals customize karein. Settings selected business ke liye save hoti hain.</p><?php if($latestPurchaseId>0): ?><iframe id="purchasePrintFrame" title="Purchase Invoice Print Settings" src="/purchase_invoice.php?purchase_id=<?=$latestPurchaseId?>&amp;format=print&amp;settings=1&amp;embed=1" loading="eager"></iframe><div class="actions"><a class="btn alt" href="/purchase.php"><i class="bi bi-receipt"></i> Purchase Register</a></div><?php else: ?><p class="muted">Abhi koi purchase invoice nahi hai. Pehle Purchase Register me purchase add karein.</p><div class="actions"><a class="btn" href="/purchase.php">Open Purchase Register</a></div><?php endif; ?>
</section></div>
<div class="purchase-tab-panel" id="purchaseReturnPrintPanel">
 <section class="panel">
  <h2><i class="bi bi-arrow-return-left"></i> Purchase Return Print Setting</h2>
  <p class="muted">Purchase Return invoice ke paper size, layout, columns aur footer settings alag save hongi. Ye Purchase Invoice Print Settings ko change nahi karega.</p>
  <?php if($returnNotice):?><div class="msg"><?=bk_e($returnNotice)?></div><?php endif;?><?php if($returnError):?><div class="msg err"><?=bk_e($returnError)?></div><?php endif;?>
  <?php if($returnSettingsBusinessId>0):?>
  <form method="post" id="returnPrintSettingsForm"><input type="hidden" name="csrf_token" value="<?=bk_e($csrf)?>"><input type="hidden" name="save_return_print_settings" value="1"><input type="hidden" name="business_id" value="<?=$returnSettingsBusinessId?>">
   <div class="grid">
    <section class="panel">
     <h2>Ready-made Return Presets</h2>
     <div class="presets" id="returnPresetList"><?php foreach($returnPresets as $rid=>$rp):?><button class="preset" type="button" data-return-preset="<?=$rid?>"><?=bk_e($rp['name'])?></button><?php endforeach;?></div>
     <h2 style="margin-top:18px">Paper & Layout</h2>
     <div class="fields">
      <div class="field"><label>Selected Preset</label><select name="return_preset" id="return_preset"><option value="custom">Custom</option><?php foreach($returnPresets as $rid=>$rp):?><option value="<?=$rid?>" <?=($returnPrintSettings['preset']===$rid?'selected':'')?>><?=bk_e($rp['name'])?></option><?php endforeach;?></select></div>
      <div class="field"><label>Paper Size</label><select name="return_paper_size" id="return_paper_size"><?php foreach(['A4','A5','Letter','Legal','80mm','58mm','Custom'] as $v):?><option value="<?=$v?>" <?=($returnPrintSettings['paper_size']===$v?'selected':'')?>><?=$v?></option><?php endforeach;?></select></div>
      <div class="field"><label>Orientation</label><select name="return_orientation" id="return_orientation"><option value="portrait" <?=($returnPrintSettings['orientation']==='portrait'?'selected':'')?>>Portrait</option><option value="landscape" <?=($returnPrintSettings['orientation']==='landscape'?'selected':'')?>>Landscape</option></select></div>
      <div class="field"><label>Font Size</label><input type="number" min="7" max="16" name="return_font_size" id="return_font_size" value="<?=bk_e($returnPrintSettings['font_size'])?>"></div>
      <div class="field"><label>Print Margin (mm)</label><input type="number" min="0" max="25" name="return_margin_mm" id="return_margin_mm" value="<?=bk_e($returnPrintSettings['margin_mm'])?>"></div>
      <div class="field"><label>Custom Width (mm)</label><input type="number" min="50" max="500" name="return_custom_width_mm" id="return_custom_width_mm" value="<?=bk_e($returnPrintSettings['custom_width_mm'])?>"></div>
      <div class="field"><label>Custom Height (mm)</label><input type="number" min="80" max="600" name="return_custom_height_mm" id="return_custom_height_mm" value="<?=bk_e($returnPrintSettings['custom_height_mm'])?>"></div>
      <div class="field"><label>Theme Color</label><input type="color" name="return_color" id="return_color" value="<?=bk_e($returnPrintSettings['color'])?>"></div>
     </div>
     <h2 style="margin-top:18px">Return Invoice Columns</h2>
     <div class="checks"><?php foreach($returnLabels as $key=>$label):?><label class="check"><input type="checkbox" name="return_columns[]" value="<?=$key?>" <?=in_array($key,$returnPrintSettings['columns'],true)?'checked':''?>> <span><?=bk_e($label)?></span></label><?php endforeach;?></div>
     <h2 style="margin-top:18px">Totals & Footer</h2>
     <div class="checks"><?php foreach(['show_subtotal'=>'Taxable Subtotal','show_gst'=>'GST Total','show_grand_total'=>'Grand Total','show_amount_words'=>'Amount in Words','show_reason'=>'Return Reason','show_notes'=>'Notes','show_signature'=>'Authorized Signature','show_generated'=>'Generated By'] as $key=>$label):?><label class="check"><input type="checkbox" name="<?=$key?>" value="1" <?=!empty($returnPrintSettings[$key])?'checked':''?>> <span><?=bk_e($label)?></span></label><?php endforeach;?></div>
     <div class="actions"><button class="btn" type="submit"><i class="bi bi-save"></i> Save Purchase Return Settings</button><button class="btn alt" type="button" id="resetReturnPreset">Reset Default</button></div>
    </section>
    <section class="panel"><h2>Live Return Preview</h2><div class="preview-shell"><div class="paper" id="returnPaperPreview">
      <div class="paper-head"><strong>YOUR BUSINESS</strong><span>PURCHASE RETURN</span></div><div class="paper-title">RETURN NOTE</div>
      <div class="paper-meta"><span>Return No.: BK-PR-2026-000001<br>Date: 22-12-2026</span><span>Supplier: Sample Supplier<br>Purchase: BK-PUR-00001</span></div>
      <table class="demo-table"><thead><tr id="returnPreviewHead"></tr></thead><tbody><tr id="returnPreviewRow"></tr><tr id="returnPreviewRow2"></tr></tbody></table>
      <div class="demo-total" id="returnPreviewTotals"><div>Taxable Subtotal: ₹1,000.00</div><div>GST: ₹50.00</div><strong>Grand Total: ₹1,050.00</strong></div><div id="returnPreviewFooter" class="paper-foot">Authorized Signature · Generated by BillKendra</div>
    </div></div><p class="muted" id="returnPreviewState">Changes update in the preview. Save to apply to Purchase Return print invoices.</p></section>
   </div>
  </form>
  <?php else:?><div class="msg">Pehle Purchase Return module open karke kam se kam ek Return record banayein. Uske baad us business ke liye yahan print settings save kar sakte hain.</div><?php endif;?>
 </section>
</div>
</main>
<script>(function(){var f=document.getElementById('purchasePrintFrame');if(!f)return;window.addEventListener('message',function(e){if(e.origin!==window.location.origin||!e.data||e.data.type!=='bk-purchase-print-settings-height')return;var h=Number(e.data.height);if(Number.isFinite(h))f.style.height=Math.max(900,Math.min(9000,h+8))+'px';});})();</script>
<script>
const presetData=<?=json_encode($presets,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
const current=<?=json_encode($settings,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
const labels=<?=json_encode($labels,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
const form=document.getElementById('printSettingsForm');
const ids=['preset','paper_size','orientation','font_size','margin_mm','custom_width_mm','custom_height_mm'];
function readState(){const s={};ids.forEach(id=>s[id]=document.getElementById(id).value);s.columns=[...document.querySelectorAll('[name="columns[]"]:checked')].map(x=>x.value);return s}
function fill(s){ids.forEach(id=>{if(s[id]!==undefined)document.getElementById(id).value=s[id]});document.querySelectorAll('[name="columns[]"]').forEach(x=>x.checked=(s.columns||[]).includes(x.value));render()}
function setCustom(){document.getElementById('preset').value='custom';document.querySelectorAll('.preset').forEach(x=>x.classList.remove('active'))}
function render(){
 const s=readState();
 const terms=document.getElementById('terms_conditions');document.getElementById('previewTerms').textContent=terms?terms.value:'';const cols=s.columns.length?s.columns:['product','amount'];
 const head=document.getElementById('previewHead'),row=document.getElementById('previewRow'),row2=document.getElementById('previewRow2');
 const examples={product:['Cotton Kurti','Ladies Dupatta','Kids T-Shirt'],sku:['CK-101','DP-210','KT-011'],barcode:['89010000101','89010000210','89010000011'],hsn:['6204','6214','6109'],qty:['2','1','1'],rate:['₹499','₹250','₹399'],discount:['10%','0%','5%'],gst:['5%','5%','5%'],amount:['₹898.20','₹250','₹378.10']};
 head.innerHTML=cols.map(k=>'<th>'+labels[k]+'</th>').join('');
 row.innerHTML=cols.map(k=>'<td>'+examples[k][0]+'</td>').join('');
 row2.innerHTML=cols.map(k=>'<td>'+examples[k][1]+'</td>').join('');
 const paper=document.getElementById('paperPreview');paper.style.fontSize=s.font_size+'px';
 const pageWidths={A4:{portrait:210,landscape:297},A5:{portrait:148,landscape:210},Letter:{portrait:216,landscape:279},Legal:{portrait:216,landscape:356},'80mm':{portrait:80,landscape:80},'58mm':{portrait:58,landscape:58},Custom:{portrait:Number(s.custom_width_mm)||210,landscape:Number(s.custom_width_mm)||210}};
 const pageHeights={A4:{portrait:297,landscape:210},A5:{portrait:210,landscape:148},Letter:{portrait:279,landscape:216},Legal:{portrait:356,landscape:216},'80mm':{portrait:297,landscape:297},'58mm':{portrait:297,landscape:297},Custom:{portrait:Number(s.custom_height_mm)||297,landscape:Number(s.custom_height_mm)||297}};
 let width=(pageWidths[s.paper_size]||pageWidths.A4)[s.orientation],height=(pageHeights[s.paper_size]||pageHeights.A4)[s.orientation];
 if(s.paper_size==='Custom'&&((s.orientation==='landscape'&&height>width)||(s.orientation==='portrait'&&width>height)))[width,height]=[height,width];
 paper.style.width=width+'mm';paper.style.maxWidth='100%';paper.style.minHeight=Math.max(300,Math.min(620,height*2.25))+'px';paper.style.aspectRatio=width+'/'+height;
 paper.style.padding=(Number(s.margin_mm)>8?'18px':'10px');
 document.getElementById('previewState').textContent=s.paper_size+' · '+s.orientation+' · '+cols.length+' columns';
 document.querySelectorAll('.preset').forEach(x=>x.classList.toggle('active',x.dataset.preset===s.preset));
}
document.getElementById('presetList').addEventListener('click',e=>{const b=e.target.closest('[data-preset]');if(!b)return;const p=presetData[b.dataset.preset];fill({...p,preset:b.dataset.preset});});
ids.forEach(id=>document.getElementById(id).addEventListener('change',()=>{if(id==='preset'){const selected=presetData[document.getElementById('preset').value];if(selected){fill({...selected,preset:document.getElementById('preset').value});return;}render();return;}setCustom();render()}));
document.querySelectorAll('[name="columns[]"]').forEach(x=>x.addEventListener('change',()=>{if(x.value==='product'||x.value==='amount'){x.checked=true;}setCustom();render()}));
document.getElementById('resetPreset').addEventListener('click',()=>fill({...presetData['a4-tax'],preset:'a4-tax'}));
document.getElementById('terms_conditions').addEventListener('input',render);
fill({...current,preset:current.preset||'a4-tax'});

const returnPresetData=<?=json_encode($returnPresets,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
const returnForm=document.getElementById('returnPrintSettingsForm');
if(returnForm){
 const rids=['return_preset','return_paper_size','return_orientation','return_font_size','return_margin_mm','return_custom_width_mm','return_custom_height_mm','return_color'];
 const rlabels=<?=json_encode($returnLabels,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;
 function rfield(id){return returnForm.querySelector('[name="'+id+'"]');}
 function rrender(){
  const s={};rids.forEach(id=>s[id]=rfield(id)?.value||'');
  ['product','amount'].forEach(k=>{const required=returnForm.querySelector('[name="return_columns[]"][value="'+k+'"]');if(required)required.checked=true;});
  const cols=[...returnForm.querySelectorAll('[name="return_columns[]"]:checked')].map(x=>x.value);
  const data={product:['Cotton Kurti','Ladies Dupatta'],sku:['CK-101','DP-210'],barcode:['89010000101','89010000210'],hsn:['6204','6214'],color:['Blue','Pink'],size:['M','Free'],qty:['2','1'],rate:['₹499','₹250'],gst:['5%','5%'],amount:['₹1,047.90','₹262.50']};
  document.getElementById('returnPreviewHead').innerHTML=cols.map(k=>'<th>'+rlabels[k]+'</th>').join('');
  document.getElementById('returnPreviewRow').innerHTML=cols.map(k=>'<td>'+data[k][0]+'</td>').join('');
  document.getElementById('returnPreviewRow2').innerHTML=cols.map(k=>'<td>'+data[k][1]+'</td>').join('');
  const paper=document.getElementById('returnPaperPreview'),sizes={A4:[210,297],A5:[148,210],Letter:[216,279],Legal:[216,356],'80mm':[80,297],'58mm':[58,297],Custom:[Number(s.return_custom_width_mm)||100,Number(s.return_custom_height_mm)||150]};
  let dims=(sizes[s.return_paper_size]||sizes.A4).slice();if(s.return_orientation==='landscape'&&!['80mm','58mm'].includes(s.return_paper_size))dims.reverse();
  paper.style.width=dims[0]+'mm';paper.style.maxWidth='100%';paper.style.minHeight=Math.max(280,Math.min(650,dims[1]*2.2))+'px';paper.style.aspectRatio=dims[0]+'/'+dims[1];paper.style.fontSize=(s.return_font_size||10)+'px';paper.style.padding=(s.return_margin_mm||12)+'mm';paper.style.setProperty('--return-accent',s.return_color||'#176b4b');
  paper.querySelector('.paper-head').style.borderColor=s.return_color||'#176b4b';
  const totals=document.getElementById('returnPreviewTotals');totals.style.display=['show_subtotal','show_gst','show_grand_total'].some(k=>rfield(k)?.checked)?'block':'none';
  document.getElementById('returnPreviewFooter').textContent=[rfield('show_signature')?.checked?'Authorized Signature':'',rfield('show_generated')?.checked?'Generated by BillKendra':''].filter(Boolean).join(' · ');
  document.getElementById('returnPreviewState').textContent=s.return_paper_size+' · '+s.return_orientation+' · '+cols.length+' columns · Preview only until saved';
  returnForm.querySelectorAll('[data-return-preset]').forEach(b=>b.classList.toggle('active',b.dataset.returnPreset===s.return_preset));
 }
 function rapply(id){const p=returnPresetData[id];if(!p)return;Object.keys(p).forEach(k=>{const el=rfield('return_'+k);if(el)el.value=p[k];});rfield('return_preset').value=id;rrender();}
 returnForm.querySelectorAll('[data-return-preset]').forEach(b=>b.addEventListener('click',()=>rapply(b.dataset.returnPreset)));
 rids.forEach(id=>rfield(id)?.addEventListener('input',()=>{if(id!=='return_preset')rfield('return_preset').value='custom';rrender();}));
 returnForm.querySelectorAll('input[type="checkbox"]').forEach(x=>x.addEventListener('change',rrender));
 rfield('return_preset')?.addEventListener('change',e=>rapply(e.target.value));
 document.getElementById('resetReturnPreset')?.addEventListener('click',()=>rapply('return-a4'));
 rrender();
}
const invoiceTab=document.getElementById('invoicePrintTab'),purchaseTab=document.getElementById('purchasePrintTab'),returnTab=document.getElementById('purchaseReturnPrintTab'),invoicePanel=document.getElementById('invoicePrintPanel'),purchasePanel=document.getElementById('purchasePrintPanel'),returnPanel=document.getElementById('purchaseReturnPrintPanel');
function activatePrintTab(which,updateUrl=true){const purchase=which==='purchase',ret=which==='purchase-return';invoiceTab.classList.toggle('active',!purchase&&!ret);purchaseTab.classList.toggle('active',purchase);returnTab.classList.toggle('active',ret);invoiceTab.setAttribute('aria-selected',String(!purchase&&!ret));purchaseTab.setAttribute('aria-selected',String(purchase));returnTab.setAttribute('aria-selected',String(ret));invoicePanel.classList.toggle('hidden',purchase||ret);purchasePanel.classList.toggle('active',purchase);returnPanel.classList.toggle('active',ret);invoicePanel.setAttribute('aria-hidden',String(purchase||ret));purchasePanel.setAttribute('aria-hidden',String(!purchase));returnPanel.setAttribute('aria-hidden',String(!ret));if(updateUrl){const url=new URL(window.location.href);url.hash=ret?'purchase-return-print':(purchase?'purchase-print':'invoice-print');window.history.replaceState(null,'',url.toString());}}
invoiceTab.addEventListener('click',()=>activatePrintTab('invoice'));purchaseTab.addEventListener('click',()=>activatePrintTab('purchase'));returnTab.addEventListener('click',()=>activatePrintTab('purchase-return'));window.addEventListener('hashchange',()=>activatePrintTab(window.location.hash==='#purchase-print'?'purchase':(window.location.hash==='#purchase-return-print'?'purchase-return':'invoice'),false));activatePrintTab(window.location.hash==='#purchase-print'?'purchase':(window.location.hash==='#purchase-return-print'?'purchase-return':(<?=json_encode(isset($_POST['save_return_print_settings'])?'purchase-return':'invoice')?>)),false);
</script></body></html>
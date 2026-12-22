<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
$purchaseId=(int)($_GET['purchase_id']??0); $format=strtolower((string)($_GET['format']??'print'));
if($purchaseId<1){http_response_code(400);exit('Invalid purchase invoice.');}
$sql="SELECT p.*, s.supplier_name,s.contact_person,s.phone AS supplier_phone,s.email AS supplier_email,s.gstin AS supplier_gstin,s.address AS supplier_address,s.state AS supplier_state,b.business_name,b.business_type,b.phone AS business_phone,b.email AS business_email,b.gstin AS business_gstin,b.address AS business_address,br.branch_name,br.phone AS branch_phone,br.email AS branch_email,br.gstin AS branch_gstin,br.address AS branch_address,br.state AS branch_state FROM bk_purchases p JOIN bk_suppliers s ON s.id=p.supplier_id AND s.user_id=p.user_id AND s.business_id=p.business_id AND s.branch_id=p.branch_id JOIN bk_businesses b ON b.id=p.business_id AND b.user_id=p.user_id JOIN bk_branches br ON br.id=p.branch_id AND br.user_id=p.user_id AND br.business_id=p.business_id WHERE p.id=? AND p.user_id=? LIMIT 1";
$q=$db->prepare($sql);$q->bind_param('ii',$purchaseId,$uid);$q->execute();$invoice=$q->get_result()->fetch_assoc();$q->close();
if(!$invoice){http_response_code(404);exit('Purchase invoice not found.');}
$q=$db->prepare('SELECT product_name,sku,barcode,hsn,category,brand,color,size,unit,qty,purchase_rate,gst_percent,line_total FROM bk_purchase_items WHERE purchase_id=? ORDER BY id');$q->bind_param('i',$purchaseId);$q->execute();$rs=$q->get_result();$items=[];while($r=$rs->fetch_assoc())$items[]=$r;$q->close();
if(!$items){http_response_code(404);exit('No products found in this purchase invoice.');}

$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_print_settings (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,settings_json LONGTEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_purchase_print_user_business(user_id,business_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$printDefaults=['template'=>'1','paper'=>'A4','orientation'=>'portrait','font_size'=>'10','font_family'=>'Arial','margin'=>'12','color'=>'#176b4b','company_name'=>1,'company_address'=>1,'company_phone'=>1,'company_email'=>1,'company_gstin'=>1,'supplier_address'=>1,'supplier_contact'=>1,'supplier_gstin'=>1,'supplier_state'=>1,'invoice_meta'=>1,'sku'=>1,'barcode'=>1,'hsn'=>1,'category_brand'=>1,'color_size'=>1,'qty_unit'=>1,'rate'=>1,'gst'=>1,'gst_amount'=>1,'line_amount'=>1,'total_qty'=>1,'taxable'=>1,'gst_total'=>1,'grand_total'=>1,'amount_words'=>1,'notes'=>1,'signature'=>1,'generated'=>1];
$settingsQuery=$db->prepare('SELECT settings_json FROM bk_purchase_print_settings WHERE user_id=? AND business_id=? LIMIT 1');$settingsQuery->bind_param('ii',$uid,$invoice['business_id']);$settingsQuery->execute();$savedSettings=$settingsQuery->get_result()->fetch_assoc();$settingsQuery->close();
$printSettings=$printDefaults;if($savedSettings){$decoded=json_decode((string)$savedSettings['settings_json'],true);if(is_array($decoded))$printSettings=array_merge($printDefaults,$decoded);}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_print_settings'])){if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
$printSettings['template']=in_array((string)($_POST['template']??'1'),array_map('strval',range(1,20)),true)?(string)$_POST['template']:'1';
$printSettings['paper']=in_array((string)($_POST['paper']??'A4'),['A4','A5','Letter','80mm','58mm'],true)?(string)$_POST['paper']:'A4';
$printSettings['orientation']=in_array((string)($_POST['orientation']??'portrait'),['portrait','landscape'],true)?(string)$_POST['orientation']:'portrait';
$printSettings['font_size']=(string)max(7,min(16,(int)($_POST['font_size']??10)));$printSettings['margin']=(string)max(3,min(25,(int)($_POST['margin']??12)));
$printSettings['font_family']=in_array((string)($_POST['font_family']??'Arial'),['Arial','Verdana','Tahoma','Georgia','Times New Roman','Courier New'],true)?(string)$_POST['font_family']:'Arial';
$color=strtolower((string)($_POST['color']??'#176b4b'));$printSettings['color']=preg_match('/^#[0-9a-f]{6}$/',$color)?$color:'#176b4b';
foreach($printDefaults as $key=>$default){if(is_int($default))$printSettings[$key]=isset($_POST[$key])?1:0;}
$settingsJson=json_encode($printSettings,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$save=$db->prepare('INSERT INTO bk_purchase_print_settings(user_id,business_id,settings_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json)');$save->bind_param('iis',$uid,$invoice['business_id'],$settingsJson);$save->execute();$save->close();
header('Location: /purchase_invoice.php?purchase_id='.$purchaseId.'&format=print&settings=1&embed=1&saved=1');exit;}
$printTemplateNames=[1=>'Classic GST',2=>'Modern Green',3=>'Compact Ledger',4=>'Corporate Blue',5=>'Minimal Black',6=>'Elegant Serif',7=>'Retail Grid',8=>'Clean White',9=>'Bold Header',10=>'Professional Gray',11=>'Borderless Modern',12=>'Traditional Voucher',13=>'Landscape Wide',14=>'Color Band',15=>'Simple Mono',16=>'Premium Gold',17=>'Soft Green',18=>'Blue Ledger',19=>'Compact Tax',20=>'Executive'];
$layoutClass='layout-'.(int)$printSettings['template'];$paperValue=$printSettings['paper'];$orientationValue=$printSettings['orientation'];$fontSizeValue=(int)$printSettings['font_size'];$marginValue=(int)$printSettings['margin'];$accentValue=$printSettings['color'];
$e=static fn($v):string=>htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn($v):string=>'₹'.number_format((float)$v,2);
$sub=(float)$invoice['subtotal'];$tax=(float)$invoice['tax_total'];$grand=(float)$invoice['grand_total'];
$totalQty=0.0;$itemsAmount=0.0;
foreach($items as $it){$totalQty+=(float)$it['qty'];$itemsAmount+=(float)$it['line_total'];}
$qtyDisplay=rtrim(rtrim(number_format($totalQty,3,'.',''), '0'),'.');
$ones=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
$tens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
$underThousand=static function(int $n) use (&$underThousand,$ones,$tens):string {
 if($n<20)return $ones[$n];
 if($n<100)return $tens[intdiv($n,10)].($n%10?' '.$ones[$n%10]:'');
 $r=$ones[intdiv($n,100)].' Hundred';$rem=$n%100;
 return $r.($rem?' '.$underThousand($rem):'');
};
$toIndianWords=static function(int $n) use ($underThousand):string {
 if($n===0)return 'Zero';
 $parts=[];
 foreach([[10000000,'Crore'],[100000,'Lakh'],[1000,'Thousand'],[1,'']] as [$unit,$label]){
  if($n>=$unit){$v=intdiv($n,$unit);$n%=$unit;$parts[]=$underThousand($v).($label?' '.$label:'');}
 }
 return implode(' ',$parts);
};
$rupees=(int)floor($grand+0.000001);$paise=(int)round(($grand-$rupees)*100);
if($paise===100){$rupees++;$paise=0;}
$amountWords='Rupees '.$toIndianWords($rupees).($paise?' and Paise '.$toIndianWords($paise):'').' Only';
$invoiceNo=(string)($invoice['our_invoice_no']?:('BK-PUR-'.$purchaseId));
$filename=preg_replace('/[^A-Za-z0-9_-]+/','-', $invoiceNo)?:('purchase-'.$purchaseId);
if($format==='csv'){
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'.csv"');
 $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
 fputcsv($out,['BillKendra Purchase Invoice',$invoiceNo]);fputcsv($out,['Business',$invoice['business_name'],'Branch',$invoice['branch_name']]);fputcsv($out,['Supplier',$invoice['supplier_name'],'Supplier Invoice No.',$invoice['invoice_no']]);fputcsv($out,['Invoice Date',$invoice['our_invoice_date'],'Supplier Invoice Date',$invoice['invoice_date']]);fputcsv($out,[]);fputcsv($out,['S.No.','Product','SKU','Barcode','HSN','Category','Brand','Color','Size','Unit','Qty','Purchase Rate','GST %','GST Amount','Line Total']);
 foreach($items as $i=>$it){$base=(float)$it['qty']*(float)$it['purchase_rate'];$gst=$base*(float)$it['gst_percent']/100;fputcsv($out,[$i+1,$it['product_name'],$it['sku'],$it['barcode'],$it['hsn'],$it['category'],$it['brand'],$it['color'],$it['size'],$it['unit'],$it['qty'],$it['purchase_rate'],$it['gst_percent'],number_format($gst,2,'.',''),number_format((float)$it['line_total'],2,'.','')]);}
 fputcsv($out,[]);fputcsv($out,['Subtotal',$sub]);fputcsv($out,['GST Total',$tax]);fputcsv($out,['Grand Total',$grand]);fclose($out);exit;
}
if($format==='excel'){
 header('Content-Type: application/vnd.ms-excel; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'.xls"');
 echo "\xEF\xBB\xBF"; ?><!doctype html><html><head><meta charset="utf-8"></head><body><h2><?= $e($invoice['business_name']) ?> - Purchase Invoice</h2><p>Invoice: <?= $e($invoiceNo) ?> | Date: <?= $e($invoice['our_invoice_date']) ?></p><p>Supplier: <?= $e($invoice['supplier_name']) ?> | Supplier Invoice: <?= $e($invoice['invoice_no']) ?></p><table border="1"><tr><?php foreach(['S.No.','Product','SKU','Barcode','HSN','Category','Brand','Color','Size','Unit','Qty','Purchase Rate','GST %','GST Amount','Line Total'] as $h):?><th><?= $e($h) ?></th><?php endforeach;?></tr><?php foreach($items as $i=>$it):$base=(float)$it['qty']*(float)$it['purchase_rate'];$gst=$base*(float)$it['gst_percent']/100;?><tr><?php foreach([$i+1,$it['product_name'],$it['sku'],$it['barcode'],$it['hsn'],$it['category'],$it['brand'],$it['color'],$it['size'],$it['unit'],$it['qty'],$it['purchase_rate'],$it['gst_percent'],number_format($gst,2,'.',''),number_format((float)$it['line_total'],2,'.','')] as $v):?><td><?= $e($v) ?></td><?php endforeach;?></tr><?php endforeach;?></table><p>Subtotal: <?= $e($sub) ?> | GST: <?= $e($tax) ?> | Grand Total: <?= $e($grand) ?></p></body></html><?php exit;
}
$embedMode=isset($_GET['embed']) && $_GET['embed']==='1';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase Invoice <?= $e($invoiceNo) ?></title><style>
*{box-sizing:border-box}
body{margin:0;background:#eef1ee;color:#202a23;font:var(--print-font,10px) var(--print-family,Arial),sans-serif}
.toolbar{max-width:980px;margin:18px auto 10px;display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
.toolbar button,.toolbar a{border:0;border-radius:5px;padding:10px 15px;background:#176b4b;color:#fff;font-weight:700;text-decoration:none;cursor:pointer}
.settings-panel{max-width:980px;margin:10px auto;background:#fff;border:1px solid #dce3dc;border-radius:7px;padding:12px}
.settings-panel summary{font-weight:800;cursor:pointer;color:#176b4b}
.settings-form{padding-top:12px}
.settings-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.settings-grid label{display:grid;gap:5px;font-size:11px;font-weight:700}
.settings-grid input,.settings-grid select{width:100%;min-width:0;padding:8px;border:1px solid #ccd7ce;border-radius:4px;background:#fff}
.settings-checks{display:flex;flex-wrap:wrap;gap:9px 15px;padding:12px 0;border-top:1px solid #e5ebe6;margin-top:10px}
.settings-checks b{width:100%;font-size:12px}
.settings-checks label{font-size:11px}
.settings-save{background:#176b4b;color:#fff;border:0;border-radius:5px;padding:10px 18px;font-weight:800;cursor:pointer}
.settings-saved{max-width:980px;margin:8px auto;padding:9px;background:#e9f6ec;color:#176b4b;border-radius:5px}
.sheet{width:min(980px,calc(100% - 28px));margin:0 auto 24px;background:#fff;padding:34px;border:1px solid #dce3dc}
.brand{display:flex;justify-content:space-between;gap:20px;border-bottom:2px solid var(--accent,#243d30);padding-bottom:18px}
.brand h1{font-size:25px;margin:0 0 6px;color:var(--accent,#176b4b)}
.brand h2{font-size:21px;margin:0;text-align:right}
.muted{color:#68756d;line-height:1.55}
.meta{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin:22px 0}
.meta section{border:1px solid #dfe6df;padding:13px;border-radius:4px}
.meta h3{font-size:12px;text-transform:uppercase;letter-spacing:.5px;margin:0 0 9px;color:var(--accent,#176b4b)}
.meta p{margin:4px 0;line-height:1.45}
.items{width:100%;border-collapse:collapse}
.items th,.items td{border:1px solid #cfd8d0;padding:8px 7px;text-align:left;font-size:11px}
.items th{background:#edf3ed}
.num{text-align:right!important;white-space:nowrap}
.totals{width:min(360px,100%);margin:16px 0 0 auto;border-collapse:collapse}
.totals td{padding:7px 9px;border-bottom:1px solid #e0e6e0}
.totals td:last-child{text-align:right;white-space:nowrap}
.totals tr.grand{font-weight:800;font-size:15px;border-top:2px solid #263b2d}
.totals tr.words td{white-space:normal!important;text-align:left!important;line-height:1.5;font-size:11px;background:#f7faf7}
.items-total td{background:#f3f7f3;font-weight:700}
.foot{display:flex;justify-content:space-between;gap:20px;margin-top:45px}
.sign{min-width:190px;text-align:center;border-top:1px solid #6b756e;padding-top:8px}
.note{margin-top:24px;padding-top:12px;border-top:1px solid #dfe5df;color:#647168}
.actions-bottom{display:flex;justify-content:space-between;margin-top:15px;font-size:11px;color:#657168}
.layout-1 .brand{border-bottom:2px solid var(--accent)}
.layout-2 .brand{border-bottom:4px solid var(--accent)}.layout-2 .meta section{background:#f2faf5;border-color:var(--accent)}
.layout-3 .sheet{padding:20px}.layout-3 .items th,.layout-3 .items td{padding:4px;font-size:9px}.layout-3 .meta{gap:8px;margin:12px 0}
.layout-4 .brand h1,.layout-4 .meta h3{color:#245b91}.layout-4 .brand{border-color:#245b91}.layout-4 .items th{background:#eaf2fb}
.layout-5 .brand{border:0}.layout-5 .meta section{border:0;border-top:1px solid #222;border-radius:0}.layout-5 .items th{background:#fff;border-top:2px solid #222;border-bottom:2px solid #222}
.layout-6{font-family:Georgia,serif}.layout-6 .brand h1,.layout-6 .brand h2,.layout-6 .items th{font-family:Georgia,serif}
.layout-7 .items th{background:#e6f1e8}.layout-7 .items td{border-color:#9eb7a4}.layout-7 .items tr:nth-child(even){background:#f8fbf8}
.layout-8 .meta section{border:0;background:#f7f9f7}.layout-8 .items th{background:#f7f9f7;border-color:#e4e9e4}
.layout-9 .brand{background:var(--accent);color:#fff;padding:16px}.layout-9 .brand h1,.layout-9 .brand h2,.layout-9 .brand .muted{color:#fff}
.layout-10 .meta section{background:#f0f1f2;border-color:#c5cbd0}.layout-10 .items th{background:#e5e8eb}
.layout-11 .meta section{border:0;border-left:3px solid var(--accent);border-radius:0}.layout-11 .items th,.layout-11 .items td{border-left:0;border-right:0}
.layout-12 .sheet{border:3px double #66766b}.layout-12 .brand{border-bottom:3px double var(--accent)}.layout-12 .items th{background:#e9eee9}
.layout-13 .sheet{width:100%;padding:18px}.layout-13 .items th,.layout-13 .items td{font-size:9px;padding:5px}
.layout-14 .brand{border-bottom:5px solid var(--accent)}.layout-14 .items th{background:var(--accent);color:#fff}.layout-14 .totals tr.grand{color:var(--accent)}
.layout-15 .brand{border-bottom:1px dashed #222}.layout-15 .items th{background:#fff;border-bottom:2px solid #222}.layout-15 .items td{border-top:0;border-bottom:1px dashed #aaa}
.layout-16 .brand h1,.layout-16 .meta h3{color:#98742d}.layout-16 .brand{border-color:#98742d}.layout-16 .items th{background:#f7f0df}
.layout-17 .meta section{background:#f2f8f1;border-color:#cbdcc8}.layout-17 .items th{background:#e9f3e7}
.layout-18 .brand h1,.layout-18 .meta h3{color:#315d85}.layout-18 .brand{border-color:#315d85}.layout-18 .items th{background:#eaf1f7}
.layout-19 .sheet{padding:14px}.layout-19 .items th,.layout-19 .items td{font-size:8px;padding:3px}.layout-19 .meta{margin:10px 0;gap:6px}
.layout-20 .brand{padding-bottom:24px;border-bottom:1px solid var(--accent)}.layout-20 .meta section{border:1px solid var(--accent);border-radius:0}.layout-20 .items th{background:#f3f0e9}
@media(max-width:650px){.sheet{padding:16px 10px;overflow-x:auto}.brand h1{font-size:19px}.brand h2{font-size:16px}.meta{grid-template-columns:1fr}.items{min-width:720px}.settings-grid{grid-template-columns:1fr 1fr}.settings-checks{gap:8px}.toolbar{padding:0 12px}.toolbar button,.toolbar a{flex:1;text-align:center}}
@media print{@page{size:<?= $paperValue ?> <?= $orientationValue ?>;margin:<?= $marginValue ?>mm}body{background:#fff}.settings-panel,.settings-saved,.toolbar{display:none!important}.sheet{width:100%;margin:0;padding:0;border:0}.items{min-width:0}.items th,.items td{font-size:9px;padding:6px 4px}.meta section,.foot{break-inside:avoid}}
<?php if($embedMode): ?>
*{box-sizing:border-box}
body{display:grid!important;grid-template-columns:minmax(300px,440px) minmax(0,1fr)!important;grid-template-rows:auto auto!important;align-items:start!important;gap:14px!important;max-width:1450px!important;margin:0 auto!important;padding:0!important;background:transparent!important;color:#243129!important}
.toolbar{display:none!important}
.settings-saved{grid-column:1;grid-row:1;margin:0!important;padding:10px 12px!important;border:1px solid #d7e9db;border-radius:6px;background:#eef7ed;color:#21643f}
.settings-panel{grid-column:1;grid-row:1 / span 2;position:relative!important;max-width:none!important;width:100%!important;margin:0!important;padding:16px!important;background:#fff!important;border:1px solid #dfe7e1!important;border-radius:9px!important;box-shadow:0 4px 18px #183b2810!important}
.settings-panel summary{display:flex;align-items:center;gap:8px;list-style:none;color:#243129!important;font-size:15px!important;font-weight:800;padding-bottom:12px;border-bottom:1px solid #e4ebe5}
.settings-panel summary::-webkit-details-marker{display:none}
.settings-panel summary span{margin-left:auto!important;font-size:11px!important;color:#176b4b!important}
.settings-form{padding-top:14px!important}
.settings-grid{display:grid!important;grid-template-columns:1fr 1fr!important;gap:11px!important}
.settings-grid label{display:flex!important;flex-direction:column!important;gap:5px!important;min-width:0!important;font-size:12px!important;font-weight:700!important;color:#35463b!important}
.settings-grid input,.settings-grid select{width:100%!important;min-height:38px!important;padding:7px 9px!important;border:1px solid #ccd8cf!important;border-radius:5px!important;background:#fff!important;color:#243129!important;font:inherit!important}
.settings-checks{display:grid!important;grid-template-columns:1fr 1fr!important;gap:8px!important;margin-top:8px!important;padding:12px 0!important;border-top:1px solid #e5ebe6!important}
.settings-checks b{grid-column:1/-1!important;width:auto!important;margin:0 0 2px!important;font-size:12px!important;color:#243b2d!important}
.settings-checks label{display:flex!important;align-items:center!important;gap:7px!important;min-width:0!important;padding:8px!important;border:1px solid #e1e8e2!important;border-radius:6px!important;background:#fbfdfb!important;font-size:11px!important;color:#35463b!important}
.settings-checks label input{width:16px!important;height:16px!important;margin:0!important;accent-color:#176b4b}
.settings-save{min-height:38px!important;padding:10px 15px!important;border:0!important;border-radius:6px!important;background:#176b4b!important;color:#fff!important;font-weight:700!important}
#purchaseLiveStatus{display:inline-block!important;margin:8px 0 0!important;padding:8px!important;border-radius:6px!important;background:#eef7ed!important;color:#21643f!important}
.sheet{grid-column:2;grid-row:1 / span 2;position:sticky!important;top:10px!important;width:100%!important;max-width:100%!important;min-width:0!important;margin:0!important;padding:18px!important;border:1px solid #dfe7e1!important;border-radius:9px!important;box-shadow:0 4px 20px #0002!important;overflow-x:auto!important}
.items{min-width:620px!important}
@media(max-width:950px){body{grid-template-columns:minmax(0,1fr)!important}.settings-panel,.settings-saved,.sheet{grid-column:1!important;grid-row:auto!important;position:relative!important}.sheet{top:auto!important}}
@media(max-width:560px){body{gap:10px!important}.settings-panel{padding:12px!important}.settings-grid{grid-template-columns:1fr 1fr!important;gap:8px!important}.settings-checks{grid-template-columns:1fr 1fr!important;gap:6px!important}.settings-checks label{padding:7px!important;font-size:10px!important}.sheet{padding:12px!important}.brand{gap:8px!important}.brand h1{font-size:18px!important}.brand h2{font-size:15px!important}.meta{gap:7px!important;margin:12px 0!important}.meta section{padding:8px!important}}
<?php endif; ?></style></head><body>

<div class="toolbar"><a href="/purchase.php?business_id=<?= (int)$invoice['business_id'] ?>&branch_id=<?= (int)$invoice['branch_id'] ?>">Back to Purchase</a><a href="/purchase_invoice.php?purchase_id=<?=$purchaseId?>&format=print&settings=1">Print Settings</a><button onclick="window.print()">Download / Print PDF</button></div>
<?php if(isset($_GET['saved'])): ?><div class="settings-saved">Print settings saved for this business.</div><?php endif; ?>
<details class="settings-panel" open><summary>Purchase Invoice Print Settings · 20 Ready Layouts <span style="float:right;font-size:11px;color:#647168">Live Preview</span>
<form method="post" class="settings-form" id="purchasePrintSettingsForm"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="save_print_settings" value="1">
<div class="settings-grid">
<label>Print Layout<select name="template"><?php foreach($printTemplateNames as $n=>$name):?><option value="<?=$n?>" <?=((string)$n===$printSettings['template']?'selected':'')?>><?=$n?>. <?=$e($name)?></option><?php endforeach;?></select></label>
<label>Paper Size<select name="paper"><?php foreach(['A4','A5','Letter','80mm','58mm'] as $v):?><option <?=($printSettings['paper']===$v?'selected':'')?>><?=$v?></option><?php endforeach;?></select></label>
<label>Orientation<select name="orientation"><option value="portrait" <?=($printSettings['orientation']==='portrait'?'selected':'')?>>Portrait</option><option value="landscape" <?=($printSettings['orientation']==='landscape'?'selected':'')?>>Landscape</option></select></label>
<label>Font Family<select name="font_family"><?php foreach(['Arial','Verdana','Tahoma','Georgia','Times New Roman','Courier New'] as $v):?><option <?=($printSettings['font_family']===$v?'selected':'')?>><?=$e($v)?></option><?php endforeach;?></select></label>
<label>Font Size<input type="number" name="font_size" min="7" max="16" value="<?=$fontSizeValue?>"></label><label>Margin (mm)<input type="number" name="margin" min="3" max="25" value="<?=$marginValue?>"></label><label>Theme Color<input type="color" name="color" value="<?=$e($accentValue)?>"></label>
</div>
<div class="settings-checks"><b>Business & Supplier Details</b><?php foreach(['company_name'=>'Business Name','company_address'=>'Address','company_phone'=>'Phone','company_email'=>'Email','company_gstin'=>'Business GSTIN','supplier_address'=>'Supplier Address','supplier_contact'=>'Supplier Phone / Email','supplier_gstin'=>'Supplier GSTIN','supplier_state'=>'Supplier State','invoice_meta'=>'Invoice Details'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=($printSettings[$key]?'checked':'')?>> <?=$e($label)?></label><?php endforeach;?></div>
<div class="settings-checks"><b>Product Information</b><?php foreach(['sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN','category_brand'=>'Category / Brand','color_size'=>'Color / Size','qty_unit'=>'Qty / Unit','rate'=>'Purchase Rate','gst'=>'GST %','gst_amount'=>'GST Amount','line_amount'=>'Line Amount'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=($printSettings[$key]?'checked':'')?>> <?=$e($label)?></label><?php endforeach;?></div>
<div class="settings-checks"><b>Totals & Footer</b><?php foreach(['total_qty'=>'Total Quantity','taxable'=>'Taxable Subtotal','gst_total'=>'GST Total','grand_total'=>'Grand Total','amount_words'=>'Amount in Words','notes'=>'Notes','signature'=>'Authorized Signature','generated'=>'Generated By'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=($printSettings[$key]?'checked':'')?>> <?=$e($label)?></label><?php endforeach;?></div>
<button class="settings-save" type="submit">Save Print Settings</button> <span id="purchaseLiveStatus" style="font-size:11px;color:#176b4b">Changes update instantly in the invoice below.</span></form></details>
<article class="sheet <?=$e($layoutClass)?>" id="purchaseInvoiceSheet" style="--accent:<?=$e($accentValue)?>;--print-font:<?=$fontSizeValue?>px;--print-family:<?=$e($printSettings['font_family'])?>">
<header class="brand"><div><?php if($printSettings['company_name']):?><h1 data-print-setting="company_name"><?= $e($invoice['business_name']) ?></h1><?php endif;?><div class="muted"><?php if($printSettings['company_address']):?><span data-print-setting="company_address"><?= nl2br($e($invoice['branch_address']?:$invoice['business_address'])) ?></span><br><?php endif;?><?php if($printSettings['company_phone']):?><span data-print-setting="company_phone"><?= $e($invoice['branch_phone']?:$invoice['business_phone']) ?></span><?php endif;?> <?php if($printSettings['company_email']):?><span data-print-setting="company_email"><?= $e($invoice['branch_email']?:$invoice['business_email']) ?></span><?php endif;?><?php if($printSettings['company_gstin']):?><br><span data-print-setting="company_gstin">GSTIN: <?= $e($invoice['branch_gstin']?:$invoice['business_gstin']?:'—') ?></span><?php endif;?></div></div><div><h2>PURCHASE INVOICE</h2><div class="muted" style="text-align:right">BillKendra Original Record</div></div></header>
<div class="meta"><?php if($printSettings['supplier_address']||$printSettings['supplier_contact']||$printSettings['supplier_gstin']||$printSettings['supplier_state']):?><section data-print-section="supplier"><h3>Supplier Details</h3><p><b><?= $e($invoice['supplier_name']) ?></b></p><?php if($printSettings['supplier_address']):?><p data-print-setting="supplier_address"><?= nl2br($e($invoice['supplier_address'])) ?></p><?php endif;?><?php if($printSettings['supplier_contact']):?><p data-print-setting="supplier_contact"><?= $e($invoice['supplier_phone']) ?> <?= $e($invoice['supplier_email']) ?></p><?php endif;?><?php if($printSettings['supplier_gstin']):?><p data-print-setting="supplier_gstin">GSTIN: <?= $e($invoice['supplier_gstin']?:'—') ?></p><?php endif;?><?php if($printSettings['supplier_state']):?><p data-print-setting="supplier_state">State: <?= $e($invoice['supplier_state']?:'—') ?></p><?php endif;?></section><?php endif;?><?php if($printSettings['invoice_meta']):?><section data-print-setting="invoice_meta"><h3>Invoice Details</h3><p><b>BillKendra Invoice No.:</b> <?= $e($invoiceNo) ?></p><p><b>Invoice Date:</b> <?= $e($invoice['our_invoice_date']?:$invoice['invoice_date']) ?></p><p><b>Supplier Invoice No.:</b> <?= $e($invoice['invoice_no']) ?></p><p><b>Supplier Invoice Date:</b> <?= $e($invoice['invoice_date']) ?></p><p><b>Branch:</b> <?= $e($invoice['branch_name']) ?></p></section><?php endif;?></div>
<table class="items"><thead><tr><th>S.No.</th><th>Product Description</th><?php if($printSettings['sku']):?><th data-print-setting="sku">SKU</th><?php endif;?><?php if($printSettings['barcode']):?><th data-print-setting="barcode">Barcode</th><?php endif;?><?php if($printSettings['hsn']):?><th data-print-setting="hsn">HSN</th><?php endif;?><?php if($printSettings['category_brand']):?><th data-print-setting="category_brand">Brand / Category</th><?php endif;?><?php if($printSettings['color_size']):?><th data-print-setting="color_size">Color / Size</th><?php endif;?><?php if($printSettings['qty_unit']):?><th data-print-setting="qty_unit">Qty</th><?php endif;?><?php if($printSettings['rate']):?><th data-print-setting="rate" class="num">Rate</th><?php endif;?><?php if($printSettings['gst']):?><th data-print-setting="gst" class="num">GST %</th><?php endif;?><?php if($printSettings['gst_amount']):?><th data-print-setting="gst_amount" class="num">GST Amt.</th><?php endif;?><?php if($printSettings['line_amount']):?><th data-print-setting="line_amount" class="num">Amount</th><?php endif;?></tr></thead><tbody>
<?php foreach($items as $i=>$it):$base=(float)$it['qty']*(float)$it['purchase_rate'];$gst=$base*(float)$it['gst_percent']/100;?><tr><td><?=$i+1?></td><td><b><?=$e($it['product_name'])?></b></td><?php if($printSettings['sku']):?><td data-print-setting="sku"><?=$e($it['sku'])?></td><?php endif;?><?php if($printSettings['barcode']):?><td data-print-setting="barcode"><?=$e($it['barcode'])?></td><?php endif;?><?php if($printSettings['hsn']):?><td data-print-setting="hsn"><?=$e($it['hsn'])?></td><?php endif;?><?php if($printSettings['category_brand']):?><td data-print-setting="category_brand"><?=$e(trim((string)$it['brand'].' '.(string)$it['category']))?></td><?php endif;?><?php if($printSettings['color_size']):?><td data-print-setting="color_size"><?=$e(trim((string)$it['color'].' / '.(string)$it['size'],' /'))?></td><?php endif;?><?php if($printSettings['qty_unit']):?><td data-print-setting="qty_unit"><?=$e($it['qty'])?> <?=$e($it['unit'])?></td><?php endif;?><?php if($printSettings['rate']):?><td data-print-setting="rate" class="num"><?=$money($it['purchase_rate'])?></td><?php endif;?><?php if($printSettings['gst']):?><td data-print-setting="gst" class="num"><?=number_format((float)$it['gst_percent'],2)?>%</td><?php endif;?><?php if($printSettings['gst_amount']):?><td data-print-setting="gst_amount" class="num"><?=$money($gst)?></td><?php endif;?><?php if($printSettings['line_amount']):?><td data-print-setting="line_amount" class="num"><?=$money($it['line_total'])?></td><?php endif;?></tr><?php endforeach;?>
<tr class="items-total" data-print-setting="total_qty"><td colspan="<?=2+(int)$printSettings['sku']+(int)$printSettings['barcode']+(int)$printSettings['hsn']+(int)$printSettings['category_brand']+(int)$printSettings['color_size']?>"><b>Total</b></td><?php if($printSettings['qty_unit'] && $printSettings['total_qty']):?><td><b><?=$e($qtyDisplay)?></b></td><?php endif;?><?php if($printSettings['rate']):?><td></td><?php endif;?><?php if($printSettings['gst']):?><td></td><?php endif;?><?php if($printSettings['gst_amount']):?><td></td><?php endif;?><?php if($printSettings['line_amount']):?><td class="num"><b><?=$money($itemsAmount)?></b></td><?php endif;?></tr></tbody></table>
<table class="totals" data-print-section="totals"><?php if($printSettings['taxable']):?><tr data-print-setting="taxable"><td>Taxable Subtotal</td><td><?=$money($sub)?></td></tr><?php endif;?><?php if($printSettings['gst_total']):?><tr data-print-setting="gst_total"><td>GST Total</td><td><?=$money($tax)?></td></tr><?php endif;?><?php if($printSettings['grand_total']):?><tr class="grand" data-print-setting="grand_total"><td>Grand Total</td><td><?=$money($grand)?></td></tr><?php endif;?><?php if($printSettings['amount_words']):?><tr class="words" data-print-setting="amount_words"><td colspan="2"><b>Amount in Words:</b><br><?=$e($amountWords)?></td></tr><?php endif;?></table>
<?php if($printSettings['notes'] && trim((string)$invoice['notes'])!==''):?><div class="note" data-print-setting="notes"><b>Notes:</b> <?= nl2br($e($invoice['notes'])) ?></div><?php endif;?>
<?php if($printSettings['signature']||$printSettings['generated']):?><div class="foot" data-print-section="foot"><?php if($printSettings['generated']):?><div class="muted" data-print-setting="generated">This invoice is generated from the purchase records saved in BillKendra.</div><?php endif;?><?php if($printSettings['signature']):?><div class="sign" data-print-setting="signature">Authorized Signature</div><?php endif;?></div><?php endif;?><div class="actions-bottom"><span>Invoice ID: <?= (int)$purchaseId ?></span><?php if($printSettings['generated']):?><span data-print-setting="generated">Generated by BillKendra</span><?php endif;?></div></article><script>(function(){var form=document.getElementById("purchasePrintSettingsForm"),sheet=document.getElementById("purchaseInvoiceSheet");if(!form||!sheet)return;function field(n){return form.querySelector("[name=\""+n+"\"]")}function checked(n){var x=field(n);return !!(x&&x.checked)}function update(){var get=function(n){var x=field(n);return x?x.value:""};sheet.className="sheet layout-"+(get("template")||"1");sheet.style.setProperty("--accent",get("color")||"#176b4b");sheet.style.setProperty("--print-font",(get("font_size")||10)+"px");sheet.style.setProperty("--print-family",get("font_family")||"Arial");sheet.style.fontFamily=get("font_family")||"Arial";sheet.style.fontSize=(get("font_size")||10)+"px";sheet.style.padding=(get("margin")||12)+"mm";var paper=get("paper")||"A4",orient=get("orientation")||"portrait",sizes={A4:[210,297],A5:[148,210],Letter:[216,279],"80mm":[80,297],"58mm":[58,297]},wh=sizes[paper]||sizes.A4;var w=wh[0],h=wh[1];if(orient==="landscape"&&paper!=="80mm"&&paper!=="58mm"){w=wh[1];h=wh[0]}sheet.style.width=w+"mm";sheet.style.maxWidth="calc(100% - 28px)";var ps=document.getElementById("purchaseLivePageStyle");if(!ps){ps=document.createElement("style");ps.id="purchaseLivePageStyle";document.head.appendChild(ps)}ps.textContent="@page{size:"+paper+" "+orient+";margin:"+get("margin")+"mm}";sheet.querySelectorAll("[data-print-setting]").forEach(function(el){el.hidden=!checked(el.getAttribute("data-print-setting"))});var supplier=sheet.querySelector("[data-print-section=supplier]");if(supplier)supplier.hidden=!["supplier_address","supplier_contact","supplier_gstin","supplier_state"].some(checked);var totals=sheet.querySelector("[data-print-section=totals]");if(totals)totals.hidden=!["taxable","gst_total","grand_total","amount_words"].some(checked);var foot=sheet.querySelector("[data-print-section=foot]");if(foot)foot.hidden=!["signature","generated"].some(checked);var st=document.getElementById("purchaseLiveStatus");if(st)st.textContent="Live preview updated";}form.querySelectorAll("input,select").forEach(function(el){el.addEventListener("input",update);el.addEventListener("change",update)});update();})();</script><?php if($embedMode): ?><script>(function(){function sendHeight(){var h=Math.max(document.body.scrollHeight,document.documentElement.scrollHeight);if(window.parent!==window)window.parent.postMessage({type:'bk-purchase-print-settings-height',height:h},window.location.origin);}window.addEventListener('load',sendHeight);window.addEventListener('resize',sendHeight);if(window.ResizeObserver)new ResizeObserver(sendHeight).observe(document.body);document.querySelectorAll('#purchasePrintSettingsForm input,#purchasePrintSettingsForm select').forEach(function(el){el.addEventListener('change',function(){setTimeout(sendHeight,80);});});sendHeight();})();</script><?php endif; ?><?php if(isset($_GET['autoprint']) && $_GET['autoprint']==='1'): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},350);});</script><?php endif; ?></body></html>

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
$purchaseId=(int)($_GET['purchase_id']??0); $format=strtolower((string)($_GET['format']??'print'));
if($purchaseId<1){http_response_code(400);exit('Invalid purchase invoice.');}
$sql="SELECT p.*, s.supplier_name,s.contact_person,s.phone AS supplier_phone,s.email AS supplier_email,s.gstin AS supplier_gstin,s.address AS supplier_address,s.state AS supplier_state,b.business_name,b.business_type,b.phone AS business_phone,b.email AS business_email,b.gstin AS business_gstin,b.address AS business_address,br.branch_name,br.phone AS branch_phone,br.email AS branch_email,br.gstin AS branch_gstin,br.address AS branch_address,br.state AS branch_state FROM bk_purchases p JOIN bk_suppliers s ON s.id=p.supplier_id AND s.user_id=p.user_id AND s.business_id=p.business_id AND s.branch_id=p.branch_id JOIN bk_businesses b ON b.id=p.business_id AND b.user_id=p.user_id JOIN bk_branches br ON br.id=p.branch_id AND br.user_id=p.user_id AND br.business_id=p.business_id WHERE p.id=? AND p.user_id=? LIMIT 1";
$q=$db->prepare($sql);$q->bind_param('ii',$purchaseId,$uid);$q->execute();$invoice=$q->get_result()->fetch_assoc();$q->close();
if(!$invoice){http_response_code(404);exit('Purchase invoice not found.');}
$q=$db->prepare('SELECT product_name,sku,barcode,hsn,category,brand,color,size,unit,qty,purchase_rate,gst_percent,line_total,extra_details FROM bk_purchase_items WHERE purchase_id=? ORDER BY id');$q->bind_param('i',$purchaseId);$q->execute();$rs=$q->get_result();$items=[];while($r=$rs->fetch_assoc()){$r['_details']=json_decode((string)($r['extra_details']??''),true)?:[];$items[]=$r;}$q->close();
if(!$items){http_response_code(404);exit('No products found in this purchase invoice.');}

$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_print_settings (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,settings_json LONGTEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_purchase_print_user_business(user_id,business_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$printDefaults=['template'=>'1','paper'=>'A4','orientation'=>'portrait','font_size'=>'10','font_family'=>'Arial','margin'=>'12','color'=>'#176b4b','company_name'=>1,'company_address'=>1,'company_phone'=>1,'company_email'=>1,'company_gstin'=>1,'supplier_address'=>1,'supplier_contact'=>1,'supplier_gstin'=>1,'supplier_state'=>1,'invoice_meta'=>1,'sku'=>1,'barcode'=>1,'hsn'=>1,'category_brand'=>1,'color_size'=>1,'qty_unit'=>1,'rate'=>1,'gst'=>1,'gst_amount'=>1,'line_amount'=>1,'total_qty'=>1,'taxable'=>1,'gst_total'=>1,'grand_total'=>1,'amount_words'=>1,'notes'=>1,'signature'=>1,'generated'=>1];
$settingsQuery=$db->prepare('SELECT settings_json FROM bk_purchase_print_settings WHERE user_id=? AND business_id=? LIMIT 1');$settingsQuery->bind_param('ii',$uid,$invoice['business_id']);$settingsQuery->execute();$savedSettings=$settingsQuery->get_result()->fetch_assoc();$settingsQuery->close();
$printSettings=$printDefaults;if($savedSettings){$decoded=json_decode((string)$savedSettings['settings_json'],true);if(is_array($decoded))$printSettings=array_merge($printDefaults,$decoded);}
$purchaseReadyPresets=json_decode('{"a4-gst-detailed":{"name":"A4 GST Detailed","template":"1","paper":"A4","orientation":"portrait","font_size":"10","margin":"12"},"a4-simple":{"name":"A4 Simple Invoice","template":"8","paper":"A4","orientation":"portrait","font_size":"10","margin":"12"},"a4-landscape-wide":{"name":"A4 Landscape Wide","template":"13","paper":"A4","orientation":"landscape","font_size":"9","margin":"8"},"a5-gst":{"name":"A5 GST Invoice","template":"4","paper":"A5","orientation":"portrait","font_size":"9","margin":"8"},"a5-compact":{"name":"A5 Compact Bill","template":"3","paper":"A5","orientation":"portrait","font_size":"9","margin":"6"},"a4-half":{"name":"A4 Half Paper (A5)","template":"3","paper":"A5","orientation":"portrait","font_size":"9","margin":"6"},"letter-standard":{"name":"Letter Standard","template":"8","paper":"Letter","orientation":"portrait","font_size":"10","margin":"12"},"legal-detailed":{"name":"Legal Detailed","template":"1","paper":"Legal","orientation":"portrait","font_size":"10","margin":"12"},"thermal-80-full":{"name":"Thermal 80mm Full","template":"14","paper":"80mm","orientation":"portrait","font_size":"9","margin":"3"},"thermal-80-basic":{"name":"Thermal 80mm Basic","template":"15","paper":"80mm","orientation":"portrait","font_size":"8","margin":"3"},"thermal-58-mini":{"name":"Thermal 58mm Mini","template":"19","paper":"58mm","orientation":"portrait","font_size":"8","margin":"3"},"a4-retail-compact":{"name":"A4 Retail Compact","template":"7","paper":"A4","orientation":"portrait","font_size":"9","margin":"8"},"a4-wholesale-gst":{"name":"A4 Wholesale GST","template":"4","paper":"A4","orientation":"portrait","font_size":"10","margin":"10"},"a4-non-gst":{"name":"A4 Non-GST Bill","template":"5","paper":"A4","orientation":"portrait","font_size":"10","margin":"12"},"a4-gst-landscape":{"name":"A4 GST Landscape","template":"13","paper":"A4","orientation":"landscape","font_size":"9","margin":"8"},"a5-retail":{"name":"A5 Retail Invoice","template":"7","paper":"A5","orientation":"portrait","font_size":"9","margin":"6"},"a5-landscape":{"name":"A5 Landscape Bill","template":"13","paper":"A5","orientation":"landscape","font_size":"8","margin":"5"},"thermal-80-gst":{"name":"Thermal 80mm GST","template":"18","paper":"80mm","orientation":"portrait","font_size":"8","margin":"3"},"thermal-80-discount":{"name":"Thermal 80mm Discount","template":"9","paper":"80mm","orientation":"portrait","font_size":"8","margin":"3"},"thermal-58-basic":{"name":"Thermal 58mm Basic","template":"15","paper":"58mm","orientation":"portrait","font_size":"8","margin":"3"},"custom-100x150":{"name":"Custom 100 × 150mm","template":"3","paper":"Custom","orientation":"portrait","font_size":"9","margin":"3"}}',true,512,JSON_THROW_ON_ERROR);
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_print_settings'])){if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
$printSettings['preset']=isset($purchaseReadyPresets[(string)($_POST['preset']??'')])?(string)$_POST['preset']:'custom';
$printSettings['template']=in_array((string)($_POST['template']??'1'),array_map('strval',range(1,20)),true)?(string)$_POST['template']:'1';
$printSettings['paper']=in_array((string)($_POST['paper']??'A4'),['A4','A5','Letter','Legal','80mm','58mm','Custom'],true)?(string)$_POST['paper']:'A4';
$printSettings['orientation']=in_array((string)($_POST['orientation']??'portrait'),['portrait','landscape'],true)?(string)$_POST['orientation']:'portrait';
$printSettings['font_size']=(string)max(7,min(16,(int)($_POST['font_size']??10)));$printSettings['margin']=(string)max(3,min(25,(int)($_POST['margin']??12)));
$printSettings['font_family']=in_array((string)($_POST['font_family']??'Arial'),['Arial','Verdana','Tahoma','Georgia','Times New Roman','Courier New'],true)?(string)$_POST['font_family']:'Arial';
$color=strtolower((string)($_POST['color']??'#176b4b'));$printSettings['color']=preg_match('/^#[0-9a-f]{6}$/',$color)?$color:'#176b4b';
foreach($printDefaults as $key=>$default){if(is_int($default))$printSettings[$key]=isset($_POST[$key])?1:0;}
$settingsJson=json_encode($printSettings,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$save=$db->prepare('INSERT INTO bk_purchase_print_settings(user_id,business_id,settings_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json)');$save->bind_param('iis',$uid,$invoice['business_id'],$settingsJson);$save->execute();$save->close();
header('Location: /purchase_invoice.php?purchase_id='.$purchaseId.'&format=print&settings=1&embed=1&saved=1');exit;}
$printTemplateNames=[1=>'Classic GST',2=>'Modern Green',3=>'Compact Ledger',4=>'Corporate Blue',5=>'Minimal Black',6=>'Elegant Serif',7=>'Retail Grid',8=>'Clean White',9=>'Bold Header',10=>'Professional Gray',11=>'Borderless Modern',12=>'Traditional Voucher',13=>'Landscape Wide',14=>'Color Band',15=>'Simple Mono',16=>'Premium Gold',17=>'Soft Green',18=>'Blue Ledger',19=>'Compact Tax',20=>'Executive'];
$layoutClass='layout-'.(int)$printSettings['template'];$paperValue=$printSettings['paper'];$orientationValue=$printSettings['orientation'];$fontSizeValue=(int)$printSettings['font_size'];$marginValue=(int)$printSettings['margin'];$accentValue=$printSettings['color'];
$paperSizesMm=['A4'=>[210,297],'A5'=>[148,210],'Letter'=>[216,279],'Legal'=>[216,356],'80mm'=>[80,297],'58mm'=>[58,297],'Custom'=>[100,150]];$pageDimensionsMm=$paperSizesMm[$paperValue]??$paperSizesMm['A4'];if($orientationValue==='landscape'&&!in_array($paperValue,['80mm','58mm'],true))$pageDimensionsMm=array_reverse($pageDimensionsMm);[$pageWidthMm,$pageHeightMm]=$pageDimensionsMm;
$e=static fn($v):string=>htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn($v):string=>'₹'.number_format((float)$v,2);
$sub=(float)$invoice['subtotal'];$tax=(float)$invoice['tax_total'];$grand=(float)$invoice['grand_total'];
$recipientGstin=(string)($invoice['branch_gstin']?:$invoice['business_gstin']?:'');
$supplierGstin=(string)($invoice['supplier_gstin']??'');
$recipientStateCode=preg_match('/^([0-9]{2})/',$recipientGstin,$m)?$m[1]:'';
$supplierStateCode=preg_match('/^([0-9]{2})/',$supplierGstin,$m)?$m[1]:'';
$recipientState=strtolower(trim((string)($invoice['branch_state']?:'')));
$supplierState=strtolower(trim((string)($invoice['supplier_state']?:'')));
$knownTaxPlace=($recipientStateCode!==''&&$supplierStateCode!=='')||($recipientState!==''&&$supplierState!=='');
$isIntraState=$knownTaxPlace?($recipientStateCode!==''&&$supplierStateCode!==''?$recipientStateCode===$supplierStateCode:$recipientState===$supplierState):false;
$cgstTotal=0.0;$sgstTotal=0.0;$igstTotal=0.0;$unclassifiedTax=0.0;
foreach($items as $taxItem){$details=$taxItem['_details']??[];$discount=(float)($details['discount_amount']??0);$taxBase=max(0,(float)$taxItem['qty']*(float)$taxItem['purchase_rate']-$discount);$itemTax=$taxBase*(float)$taxItem['gst_percent']/100;if(isset($details['cgst_amount'])||isset($details['igst_amount'])){$cgstTotal+=(float)($details['cgst_amount']??0);$sgstTotal+=(float)($details['sgst_amount']??0);$igstTotal+=(float)($details['igst_amount']??0);}elseif(!$knownTaxPlace){$unclassifiedTax+=$itemTax;}elseif($isIntraState){$cgstTotal+=$itemTax/2;$sgstTotal+=$itemTax/2;}else{$igstTotal+=$itemTax;}}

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
 foreach($items as $i=>$it){$details=$it['_details']??[];$discount=max(0.0,(float)($details['discount_amount']??0));$base=max(0.0,(float)$it['qty']*(float)$it['purchase_rate']-$discount);$gst=$base*(float)$it['gst_percent']/100;fputcsv($out,[$i+1,$it['product_name'],$it['sku'],$it['barcode'],$it['hsn'],$it['category'],$it['brand'],$it['color'],$it['size'],$it['unit'],$it['qty'],$it['purchase_rate'],$it['gst_percent'],number_format($gst,2,'.',''),number_format((float)$it['line_total'],2,'.','')]);}
 fputcsv($out,[]);fputcsv($out,['Taxable Subtotal',$sub]);fputcsv($out,['CGST',$cgstTotal]);fputcsv($out,['SGST',$sgstTotal]);fputcsv($out,['IGST',$igstTotal]);if(!$knownTaxPlace)fputcsv($out,['GST (Tax type pending: supplier/recipient state or GSTIN missing)',$unclassifiedTax]);fputcsv($out,['GST Total',$tax]);fputcsv($out,['Grand Total',$grand]);fclose($out);exit;
}
if($format==='excel'){
 header('Content-Type: application/vnd.ms-excel; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'.xls"');
 echo "\xEF\xBB\xBF"; ?><!doctype html><html lang="en"><head><meta charset="utf-8"><title>Purchase Invoice | BillKendra</title></head><body><h2><?= $e($invoice['business_name']) ?> - Purchase Invoice</h2><p>Invoice: <?= $e($invoiceNo) ?> | Date: <?= $e($invoice['our_invoice_date']) ?></p><p>Supplier: <?= $e($invoice['supplier_name']) ?> | Supplier Invoice: <?= $e($invoice['invoice_no']) ?></p><table border="1"><tr><?php foreach(['S.No.','Product','SKU','Barcode','HSN','Category','Brand','Color','Size','Unit','Qty','Purchase Rate','GST %','GST Amount','Line Total'] as $h):?><th><?= $e($h) ?></th><?php endforeach;?></tr><?php foreach($items as $i=>$it):$details=$it['_details']??[];$discount=(float)($details['discount_amount']??0);$base=max(0,(float)$it['qty']*(float)$it['purchase_rate']-$discount);$gst=$base*(float)$it['gst_percent']/100;$cgst=(float)($details['cgst_amount']??($knownTaxPlace&&$isIntraState?$gst/2:0));$sgst=(float)($details['sgst_amount']??($knownTaxPlace&&$isIntraState?$gst/2:0));$igst=(float)($details['igst_amount']??($knownTaxPlace&&!$isIntraState?$gst:0));?><tr><?php foreach([$i+1,$it['product_name'],$it['sku'],$it['barcode'],$it['hsn'],$it['category'],$it['brand'],$it['color'],$it['size'],$it['unit'],$it['qty'],$it['purchase_rate'],$it['gst_percent'],number_format($gst,2,'.',''),number_format((float)$it['line_total'],2,'.','')] as $v):?><td><?= $e($v) ?></td><?php endforeach;?></tr><?php endforeach;?></table><p>Taxable Subtotal: <?= $e($sub) ?> | CGST: <?= $e(number_format($cgstTotal,2,'.','')) ?> | SGST: <?= $e(number_format($sgstTotal,2,'.','')) ?> | IGST: <?= $e(number_format($igstTotal,2,'.','')) ?><?php if(!$knownTaxPlace):?> | GST (Tax type pending): <?= $e(number_format($unclassifiedTax,2,'.','')) ?><?php endif;?> | GST Total: <?= $e($tax) ?> | Grand Total: <?= $e($grand) ?></p><script>(function(){var presets={"a4-gst-detailed":{"name":"A4 GST Detailed","template":"1","paper":"A4","orientation":"portrait","font_size":"10","margin":"12"},"a4-simple":{"name":"A4 Simple Invoice","template":"8","paper":"A4","orientation":"portrait","font_size":"10","margin":"12"},"a4-landscape-wide":{"name":"A4 Landscape Wide","template":"13","paper":"A4","orientation":"landscape","font_size":"9","margin":"8"},"a5-gst":{"name":"A5 GST Invoice","template":"4","paper":"A5","orientation":"portrait","font_size":"9","margin":"8"},"a5-compact":{"name":"A5 Compact Bill","template":"3","paper":"A5","orientation":"portrait","font_size":"9","margin":"6"},"a4-half":{"name":"A4 Half Paper (A5)","template":"3","paper":"A5","orientation":"portrait","font_size":"9","margin":"6"},"letter-standard":{"name":"Letter Standard","template":"8","paper":"Letter","orientation":"portrait","font_size":"10","margin":"12"},"legal-detailed":{"name":"Legal Detailed","template":"1","paper":"Legal","orientation":"portrait","font_size":"10","margin":"12"},"thermal-80-full":{"name":"Thermal 80mm Full","template":"14","paper":"80mm","orientation":"portrait","font_size":"9","margin":"3"},"thermal-80-basic":{"name":"Thermal 80mm Basic","template":"15","paper":"80mm","orientation":"portrait","font_size":"8","margin":"3"},"thermal-58-mini":{"name":"Thermal 58mm Mini","template":"19","paper":"58mm","orientation":"portrait","font_size":"8","margin":"3"},"a4-retail-compact":{"name":"A4 Retail Compact","template":"7","paper":"A4","orientation":"portrait","font_size":"9","margin":"8"},"a4-wholesale-gst":{"name":"A4 Wholesale GST","template":"4","paper":"A4","orientation":"portrait","font_size":"10","margin":"10"},"a4-non-gst":{"name":"A4 Non-GST Bill","template":"5","paper":"A4","orientation":"portrait","font_size":"10","margin":"12"},"a4-gst-landscape":{"name":"A4 GST Landscape","template":"13","paper":"A4","orientation":"landscape","font_size":"9","margin":"8"},"a5-retail":{"name":"A5 Retail Invoice","template":"7","paper":"A5","orientation":"portrait","font_size":"9","margin":"6"},"a5-landscape":{"name":"A5 Landscape Bill","template":"13","paper":"A5","orientation":"landscape","font_size":"8","margin":"5"},"thermal-80-gst":{"name":"Thermal 80mm GST","template":"18","paper":"80mm","orientation":"portrait","font_size":"8","margin":"3"},"thermal-80-discount":{"name":"Thermal 80mm Discount","template":"9","paper":"80mm","orientation":"portrait","font_size":"8","margin":"3"},"thermal-58-basic":{"name":"Thermal 58mm Basic","template":"15","paper":"58mm","orientation":"portrait","font_size":"8","margin":"3"},"custom-100x150":{"name":"Custom 100 × 150mm","template":"3","paper":"Custom","orientation":"portrait","font_size":"9","margin":"3"}};var sel=document.getElementById('purchasePreset');function choose(id){var p=presets[id];if(!p||!sel)return;sel.value=id;['template','paper','orientation','font_size','margin'].forEach(function(k){var el=document.querySelector('#purchasePrintSettingsForm [name="'+k+'"]');if(el)el.value=p[k]});document.querySelectorAll('.purchase-preset').forEach(function(b){b.classList.toggle('active',b.dataset.preset===id)});var form=document.getElementById('purchasePrintSettingsForm');if(form)form.querySelectorAll('input,select').forEach(function(el){el.dispatchEvent(new Event('change',{bubbles:true}))});}document.querySelectorAll('.purchase-preset').forEach(function(b){b.addEventListener('click',function(){choose(b.dataset.preset)})});if(sel)sel.addEventListener('change',function(){if(presets[this.value])choose(this.value);else document.querySelectorAll('.purchase-preset').forEach(function(b){b.classList.remove('active')})});if(sel&&presets[sel.value])document.querySelectorAll('.purchase-preset').forEach(function(b){b.classList.toggle('active',b.dataset.preset===sel.value)});})();</script>
<style id="bk-purchase-invoice-accessibility">
body{background:#dff3e8!important;color:#172b20!important;font-size:14px!important;line-height:1.55!important}
.settings-panel{background:#effaf3!important;border:2px solid #b5d9c0!important;border-radius:12px!important;padding:18px!important}
.settings-heading{font-size:18px!important;color:#183b28!important}
.settings-grid label,.settings-checks label,.purchase-presets>b{font-size:14px!important;line-height:1.45!important;color:#1c3826!important}
.settings-grid input,.settings-grid select{min-height:44px!important;padding:10px!important;font-size:15px!important;border:2px solid #a9c6b0!important;border-radius:7px!important}
.settings-checks label{padding:10px!important;background:#f8fff9!important;border-color:#bcd9c3!important}
.settings-checks label input{width:19px!important;height:19px!important}
.purchase-preset{min-height:44px!important;padding:10px!important;font-size:13px!important;border:1px solid #a9c6b0!important}
.purchase-preset.active{background:#d9f1e2!important;border:2px solid #176b4b!important}
.settings-save{min-height:46px!important;padding:11px 18px!important;font-size:15px!important}
.settings-saved,#purchaseLiveStatus{background:#d9f1e2!important;color:#174d30!important;font-size:14px!important}
.sheet{background:#fff!important;color:#17251c!important;border:1px solid #b9d7c0!important;border-radius:10px!important}
.items th{background:#e2f3e7!important;color:#173b27!important}
.meta section{border-color:#b9d7c0!important}
.totals td{font-size:13px!important;padding:9px 10px!important}
.totals tr.grand{font-size:17px!important}
.settings-panel input:focus-visible,.settings-panel select:focus-visible,.settings-panel button:focus-visible,.toolbar a:focus-visible,.toolbar button:focus-visible{outline:3px solid #1769aa!important;outline-offset:3px!important}
@media(max-width:650px){.settings-panel{padding:14px!important}.settings-heading{font-size:16px!important}.settings-grid{grid-template-columns:1fr!important}.settings-grid label,.settings-checks label{font-size:13px!important}.sheet{padding:14px!important}}
@media print{body{background:#fff!important}}
</style>
</body></html><?php exit;
}
$embedMode=isset($_GET['embed']) && $_GET['embed']==='1';
$settingsMode=isset($_GET['settings']) && $_GET['settings']==='1';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase Invoice | BillKendra</title><style>
*{box-sizing:border-box}
body{margin:0;background:#eef1ee;color:#202a23;font:var(--print-font,10px) var(--print-family,Arial),sans-serif}
.toolbar{max-width:980px;margin:18px auto 10px;display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
.toolbar button,.toolbar a{border:0;border-radius:5px;padding:10px 15px;background:#176b4b;color:#fff;font-weight:700;text-decoration:none;cursor:pointer}
.settings-panel{max-width:980px;margin:10px auto;background:#fff;border:1px solid #dce3dc;border-radius:7px;padding:12px}
.settings-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:15px;font-weight:800;color:#243129;padding-bottom:12px;border-bottom:1px solid #e4ebe5}.settings-heading span{font-size:11px;color:#176b4b;white-space:nowrap}
.settings-form{padding-top:12px}
.purchase-presets{margin:0 0 14px}.purchase-presets>b{display:block;font-size:12px;margin:0 0 8px}.purchase-preset-buttons{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}.purchase-preset{min-width:0;border:1px solid #d7e1d9;border-radius:6px;background:#fff;padding:9px 7px;text-align:left;cursor:pointer;font-size:11px;color:#26372c}.purchase-preset.active{border-color:#176b4b;background:#edf6ef;font-weight:800}.settings-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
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
@media print{@page{size:<?= (int)$pageWidthMm ?>mm <?= (int)$pageHeightMm ?>mm;margin:<?= $marginValue ?>mm}body{background:#fff}.settings-panel,.settings-saved,.toolbar{display:none!important}.sheet{width:<?= (int)$pageWidthMm ?>mm;min-height:<?= (int)$pageHeightMm ?>mm;margin:0;padding:0;border:0}.items{min-width:0}.items th,.items td{font-size:9px;padding:6px 4px}.meta section,.foot{break-inside:avoid}}
<?php if($embedMode): ?>
*{box-sizing:border-box}
body{display:grid!important;grid-template-columns:minmax(340px,42%) minmax(0,1fr)!important;grid-template-rows:auto auto!important;align-items:start!important;gap:14px!important;max-width:1450px!important;margin:0 auto!important;padding:0!important;background:transparent!important;color:#243129!important}
.toolbar{display:none!important}
.settings-saved{grid-column:1;grid-row:1;margin:0!important;padding:10px 12px!important;border:1px solid #d7e9db;border-radius:6px;background:#eef7ed;color:#21643f}
.settings-panel{grid-column:1;grid-row:1 / span 2;position:relative!important;max-width:none!important;width:100%!important;margin:0!important;padding:16px!important;background:#fff!important;border:1px solid #dfe7e1!important;border-radius:9px!important;box-shadow:0 4px 18px #183b2810!important}
.settings-panel,.settings-panel *{pointer-events:auto!important}.settings-panel{z-index:20!important}.settings-panel select,.settings-panel input,.settings-panel button{position:relative!important;z-index:21!important;cursor:pointer!important}.sheet{z-index:1!important;pointer-events:auto!important}
.settings-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;color:#243129!important;font-size:15px!important;font-weight:800;padding-bottom:12px;border-bottom:1px solid #e4ebe5}.settings-heading span{font-size:11px;color:#176b4b;white-space:nowrap}
.settings-panel summary span{margin-left:auto!important;font-size:11px!important;color:#176b4b!important}
.settings-form{padding-top:14px!important}
.purchase-preset-buttons{grid-template-columns:1fr 1fr!important}.settings-grid{display:grid!important;grid-template-columns:1fr 1fr!important;gap:11px!important}
.settings-grid label{display:flex!important;flex-direction:column!important;gap:5px!important;min-width:0!important;font-size:12px!important;font-weight:700!important;color:#35463b!important}
.settings-grid input,.settings-grid select{width:100%!important;min-height:38px!important;padding:7px 9px!important;border:1px solid #ccd8cf!important;border-radius:5px!important;background:#fff!important;color:#243129!important;font:inherit!important}
.settings-checks{display:grid!important;grid-template-columns:1fr 1fr!important;gap:8px!important;margin-top:8px!important;padding:12px 0!important;border-top:1px solid #e5ebe6!important}
.settings-checks b{grid-column:1/-1!important;width:auto!important;margin:0 0 2px!important;font-size:12px!important;color:#243b2d!important}
.settings-checks label{display:flex!important;align-items:center!important;gap:7px!important;min-width:0!important;padding:8px!important;border:1px solid #e1e8e2!important;border-radius:6px!important;background:#fbfdfb!important;font-size:11px!important;color:#35463b!important}
.settings-checks label input{width:16px!important;height:16px!important;margin:0!important;accent-color:#176b4b}
.settings-save{min-height:38px!important;padding:10px 15px!important;border:0!important;border-radius:6px!important;background:#176b4b!important;color:#fff!important;font-weight:700!important}
#purchaseLiveStatus{display:inline-block!important;margin:8px 0 0!important;padding:8px!important;border-radius:6px!important;background:#eef7ed!important;color:#21643f!important}
.sheet{grid-column:2;grid-row:1 / span 2;position:sticky!important;top:10px!important;min-width:0!important;margin:0!important;padding:18px!important;border:1px solid #dfe7e1!important;border-radius:9px!important;box-shadow:0 4px 20px #0002!important;overflow-x:auto!important}
.items{min-width:620px!important}
@media(max-width:950px){body{grid-template-columns:minmax(0,1fr)!important}.settings-panel,.settings-saved,.sheet{grid-column:1!important;grid-row:auto!important;position:relative!important}.sheet{top:auto!important}}
@media(max-width:560px){body{gap:10px!important}.settings-panel{padding:12px!important}.settings-grid{grid-template-columns:1fr 1fr!important;gap:8px!important}.settings-checks{grid-template-columns:1fr 1fr!important;gap:6px!important}.settings-checks label{padding:7px!important;font-size:10px!important}.sheet{padding:12px!important}.brand{gap:8px!important}.brand h1{font-size:18px!important}.brand h2{font-size:15px!important}.meta{gap:7px!important;margin:12px 0!important}.meta section{padding:8px!important}}
<?php endif; ?>
/* Classic C# desktop-style Purchase Invoice */
body{background:#dceef7!important;color:#203746!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important;font-size:12px!important;min-height:100vh}
.toolbar{max-width:1180px!important;margin:10px auto 8px!important;padding:6px!important;background:#c5e2f1!important;border:1px solid #8fb9d1!important;border-radius:3px!important;box-shadow:inset 0 1px #fff!important}
.toolbar button,.toolbar a{min-height:30px!important;padding:5px 13px!important;background:linear-gradient(#fafdff,#d7eaf5)!important;color:#17384b!important;border:1px solid #7faec8!important;border-radius:2px!important;font:12px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #fff!important}
.settings-panel{max-width:1180px!important;margin:8px auto!important;padding:10px!important;background:#eaf5fb!important;border:1px solid #8fb9d1!important;border-radius:3px!important;box-shadow:inset 0 1px #fff!important}
.settings-heading{margin:0 0 8px!important;padding:7px 9px!important;background:#c5e2f1!important;border:1px solid #9fc5da!important;border-radius:2px!important;color:#17384b!important;font-size:13px!important}
.settings-heading span{color:#245b78!important;font-size:11px!important}
.settings-form{padding-top:6px!important}
.purchase-presets{margin:0 0 9px!important}.purchase-presets>b{font-size:11px!important;margin:0 0 5px!important;color:#203f50!important}
.purchase-preset-buttons{grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:4px!important}
.purchase-preset{min-height:29px!important;padding:5px 7px!important;background:linear-gradient(#fff,#e6f2f8)!important;border:1px solid #9bbfd2!important;border-radius:2px!important;color:#203f50!important;font:11px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #fff!important}
.purchase-preset.active{background:#c4e4f4!important;border:1px solid #3984aa!important;color:#102f41!important;font-weight:700!important}
.settings-grid{grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:7px!important}
.settings-grid label{gap:3px!important;color:#203f50!important;font-size:11px!important}
.settings-grid input,.settings-grid select{height:30px!important;min-height:30px!important;padding:4px 6px!important;background:#fff!important;border:1px solid #8eafc1!important;border-radius:2px!important;color:#172f3d!important;font:12px Tahoma,Arial,sans-serif!important}
.settings-checks{gap:5px 10px!important;margin-top:7px!important;padding:7px 0!important;border-top:1px solid #b8d3e1!important}
.settings-checks b{font-size:11px!important;color:#203f50!important}
.settings-checks label{display:flex!important;align-items:center!important;gap:5px!important;padding:3px 5px!important;background:#f7fbfe!important;border:1px solid #c0d8e5!important;border-radius:2px!important;color:#203f50!important;font-size:10px!important}
.settings-checks label input{margin:0!important;accent-color:#2584b4}
.settings-save{min-height:30px!important;padding:5px 14px!important;background:linear-gradient(#dff2fb,#b9dff0)!important;border:1px solid #6da6c4!important;border-radius:2px!important;color:#153b50!important;font:700 12px Tahoma,Arial,sans-serif!important}
#purchaseLiveStatus{display:inline-block!important;margin:5px 0 0!important;padding:5px 7px!important;background:#e2f1f8!important;border:1px solid #b4d2e2!important;border-radius:2px!important;color:#24536b!important}
.settings-saved{max-width:1180px!important;margin:6px auto!important;padding:6px 9px!important;background:#e2f1f8!important;border:1px solid #9fc5da!important;border-radius:2px!important;color:#17445c!important}
.sheet{background:#fff!important;color:#202a23!important;border:1px solid #9bb4c2!important;border-radius:2px!important;box-shadow:0 2px 7px #17384b22!important}
.sheet .items th{color:#172f3d!important}
.sheet .items th,.sheet .items td{border-color:#b9cbd5}
.sheet .meta section{border-radius:2px!important}
.sheet .totals tr.grand{border-top:2px solid #35566a!important}
.purchase-full i,.purchase-full .bi,.toolbar i,.toolbar .bi{color:#000!important}
@media(max-width:950px){.settings-panel,.sheet{width:calc(100% - 16px)!important}.purchase-preset-buttons{grid-template-columns:repeat(3,minmax(0,1fr))!important}}
@media(max-width:650px){.settings-panel{padding:8px!important}.settings-grid{grid-template-columns:1fr 1fr!important}.purchase-preset-buttons{grid-template-columns:repeat(2,minmax(0,1fr))!important}.settings-checks{gap:5px!important}.toolbar{padding:5px!important}.toolbar button,.toolbar a{flex:1;text-align:center}.sheet{padding:12px!important}}
@media print{body{background:#fff!important}.sheet{box-shadow:none!important;border:0!important}}
</style></head><body>


<?php if($settingsMode): ?>
<?php if(isset($_GET['saved'])): ?><div class="settings-saved">Print settings saved for this business.</div><?php endif; ?>
<section class="settings-panel" id="purchaseSettingsPanel"><div class="settings-heading"><strong>Purchase Invoice Print Settings · 21 Ready-made Presets</strong><span>Live Preview</span></div>
<form method="post" class="settings-form" id="purchasePrintSettingsForm"><input type="hidden" name="csrf_token" value="<?=$e(bk_csrf_token())?>"><input type="hidden" name="save_print_settings" value="1">
<div class="purchase-presets"><b>21 Ready-made Presets</b><div class="purchase-preset-buttons"><?php foreach($purchaseReadyPresets as $presetId=>$preset):?><button type="button" class="purchase-preset" data-preset="<?=$e($presetId)?>"><?=$e($preset['name'])?></button><?php endforeach;?></div></div>
<div class="settings-grid"><label>Selected Preset<select name="preset" id="purchasePreset"><option value="custom">Custom</option><?php foreach($purchaseReadyPresets as $presetId=>$preset):?><option value="<?=$e($presetId)?>" <?=((($printSettings['preset']??'a4-gst-detailed')===$presetId)?'selected':'')?>><?=$e($preset['name'])?></option><?php endforeach;?></select></label>
<label>Print Layout<select name="template"><?php foreach($printTemplateNames as $n=>$name):?><option value="<?=$n?>" <?=((string)$n===$printSettings['template']?'selected':'')?>><?=$n?>. <?=$e($name)?></option><?php endforeach;?></select></label>
<label>Paper Size<select name="paper"><?php foreach(['A4','A5','Letter','Legal','80mm','58mm','Custom'] as $v):?><option <?=($printSettings['paper']===$v?'selected':'')?>><?=$v?></option><?php endforeach;?></select></label>
<label>Orientation<select name="orientation"><option value="portrait" <?=($printSettings['orientation']==='portrait'?'selected':'')?>>Portrait</option><option value="landscape" <?=($printSettings['orientation']==='landscape'?'selected':'')?>>Landscape</option></select></label>
<label>Font Family<select name="font_family"><?php foreach(['Arial','Verdana','Tahoma','Georgia','Times New Roman','Courier New'] as $v):?><option <?=($printSettings['font_family']===$v?'selected':'')?>><?=$e($v)?></option><?php endforeach;?></select></label>
<label>Font Size<input type="number" name="font_size" min="7" max="16" value="<?=$fontSizeValue?>"></label><label>Margin (mm)<input type="number" name="margin" min="3" max="25" value="<?=$marginValue?>"></label><label>Theme Color<input type="color" name="color" value="<?=$e($accentValue)?>"></label>
</div>
<div class="settings-checks"><b>Business & Supplier Details</b><?php foreach(['company_name'=>'Business Name','company_address'=>'Address','company_phone'=>'Phone','company_email'=>'Email','company_gstin'=>'Business GSTIN','supplier_address'=>'Supplier Address','supplier_contact'=>'Supplier Phone / Email','supplier_gstin'=>'Supplier GSTIN','supplier_state'=>'Supplier State','invoice_meta'=>'Invoice Details'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=($printSettings[$key]?'checked':'')?>> <?=$e($label)?></label><?php endforeach;?></div>
<div class="settings-checks"><b>Product Information</b><?php foreach(['sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN','category_brand'=>'Category / Brand','color_size'=>'Color / Size','qty_unit'=>'Qty / Unit','rate'=>'Purchase Rate','gst'=>'GST %','gst_amount'=>'GST Amount','line_amount'=>'Line Amount'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=($printSettings[$key]?'checked':'')?>> <?=$e($label)?></label><?php endforeach;?></div>
<div class="settings-checks"><b>Totals & Footer</b><?php foreach(['total_qty'=>'Total Quantity','taxable'=>'Taxable Subtotal','gst_total'=>'GST Total','grand_total'=>'Grand Total','amount_words'=>'Amount in Words','notes'=>'Notes','signature'=>'Authorized Signature','generated'=>'Generated By'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=($printSettings[$key]?'checked':'')?>> <?=$e($label)?></label><?php endforeach;?></div>
<button class="settings-save" type="submit">Save Print Settings</button> <span id="purchaseLiveStatus" style="font-size:11px;color:#176b4b">Changes update instantly in the invoice below.</span></form></section>
<?php endif; ?>
<article class="sheet <?=$e($layoutClass)?>" id="purchaseInvoiceSheet" style="--accent:<?=$e($accentValue)?>;--print-font:<?=$fontSizeValue?>px;--print-family:<?=$e($printSettings['font_family'])?>">
<header class="brand"><div><?php if($printSettings['company_name']):?><h1 data-print-setting="company_name"><?= $e($invoice['business_name']) ?></h1><?php endif;?><div class="muted"><?php if($printSettings['company_address']):?><span data-print-setting="company_address"><?= nl2br($e($invoice['branch_address']?:$invoice['business_address'])) ?></span><br><?php endif;?><?php if($printSettings['company_phone']):?><span data-print-setting="company_phone"><?= $e($invoice['branch_phone']?:$invoice['business_phone']) ?></span><?php endif;?> <?php if($printSettings['company_email']):?><span data-print-setting="company_email"><?= $e($invoice['branch_email']?:$invoice['business_email']) ?></span><?php endif;?><?php if($printSettings['company_gstin']):?><br><span data-print-setting="company_gstin">GSTIN: <?= $e($invoice['branch_gstin']?:$invoice['business_gstin']?:'—') ?></span><?php endif;?></div></div><div><h2>PURCHASE INVOICE</h2><div class="muted" style="text-align:right">BillKendra Original Record</div></div></header>
<div class="meta"><?php if($printSettings['supplier_address']||$printSettings['supplier_contact']||$printSettings['supplier_gstin']||$printSettings['supplier_state']):?><section data-print-section="supplier"><h3>Supplier Details</h3><p><b><?= $e($invoice['supplier_name']) ?></b></p><?php if($printSettings['supplier_address']):?><p data-print-setting="supplier_address"><?= nl2br($e($invoice['supplier_address'])) ?></p><?php endif;?><?php if($printSettings['supplier_contact']):?><p data-print-setting="supplier_contact"><?= $e($invoice['supplier_phone']) ?> <?= $e($invoice['supplier_email']) ?></p><?php endif;?><?php if($printSettings['supplier_gstin']):?><p data-print-setting="supplier_gstin">GSTIN: <?= $e($invoice['supplier_gstin']?:'—') ?></p><?php endif;?><?php if($printSettings['supplier_state']):?><p data-print-setting="supplier_state">State: <?= $e($invoice['supplier_state']?:'—') ?></p><?php endif;?></section><?php endif;?><?php if($printSettings['invoice_meta']):?><section data-print-setting="invoice_meta"><h3>Invoice Details</h3><p><b>BillKendra Invoice No.:</b> <?= $e($invoiceNo) ?></p><p><b>Invoice Date:</b> <?= $e($invoice['our_invoice_date']?:$invoice['invoice_date']) ?></p><p><b>Supplier Invoice No.:</b> <?= $e($invoice['invoice_no']) ?></p><p><b>Supplier Invoice Date:</b> <?= $e($invoice['invoice_date']) ?></p><p><b>Branch:</b> <?= $e($invoice['branch_name']) ?></p></section><?php endif;?></div>
<table class="items"><thead><tr><th>S.No.</th><th>Product Description</th><th>Style No.</th><th>Less: Disc.</th><?php if($printSettings['sku']):?><th data-print-setting="sku">SKU</th><?php endif;?><?php if($printSettings['barcode']):?><th data-print-setting="barcode">Barcode</th><?php endif;?><?php if($printSettings['hsn']):?><th data-print-setting="hsn">HSN</th><?php endif;?><?php if($printSettings['category_brand']):?><th data-print-setting="category_brand">Brand / Category</th><?php endif;?><?php if($printSettings['color_size']):?><th data-print-setting="color_size">Color / Size</th><?php endif;?><?php if($printSettings['qty_unit']):?><th data-print-setting="qty_unit">Qty</th><?php endif;?><?php if($printSettings['rate']):?><th data-print-setting="rate" class="num">Rate</th><?php endif;?><?php if($printSettings['gst']):?><th data-print-setting="gst" class="num">GST %</th><?php endif;?><?php if($printSettings['gst_amount']):?><th data-print-setting="gst_amount" class="num">GST Amt.</th><?php endif;?><?php if($printSettings['line_amount']):?><th data-print-setting="line_amount" class="num">Amount</th><?php endif;?><th>CGST % / Amt.</th><th>SGST % / Amt.</th><th>IGST % / Amt.</th></tr></thead><tbody>
<?php foreach($items as $i=>$it):$base=(float)$it['qty']*(float)$it['purchase_rate'];$gst=$base*(float)$it['gst_percent']/100;?><tr><td><?=$i+1?></td><td><b><?=$e($it['product_name'])?></b></td><td><?=$e($details['style_no']??'')?></td><td class="num"><?=$money($discount)?></td><?php if($printSettings['sku']):?><td data-print-setting="sku"><?=$e($it['sku'])?></td><?php endif;?><?php if($printSettings['barcode']):?><td data-print-setting="barcode"><?=$e($it['barcode'])?></td><?php endif;?><?php if($printSettings['hsn']):?><td data-print-setting="hsn"><?=$e($it['hsn'])?></td><?php endif;?><?php if($printSettings['category_brand']):?><td data-print-setting="category_brand"><?=$e(trim((string)$it['brand'].' '.(string)$it['category']))?></td><?php endif;?><?php if($printSettings['color_size']):?><td data-print-setting="color_size"><?=$e(trim((string)$it['color'].' / '.(string)$it['size'],' /'))?></td><?php endif;?><?php if($printSettings['qty_unit']):?><td data-print-setting="qty_unit"><?=$e($it['qty'])?> <?=$e($it['unit'])?></td><?php endif;?><?php if($printSettings['rate']):?><td data-print-setting="rate" class="num"><?=$money($it['purchase_rate'])?></td><?php endif;?><?php if($printSettings['gst']):?><td data-print-setting="gst" class="num"><?=number_format((float)$it['gst_percent'],2)?>%</td><?php endif;?><?php if($printSettings['gst_amount']):?><td data-print-setting="gst_amount" class="num"><?=$money($gst)?></td><?php endif;?><?php if($printSettings['line_amount']):?><td data-print-setting="line_amount" class="num"><?=$money($it['line_total'])?></td><?php endif;?><td class="num"><?=number_format((float)($details['cgst_percent']??($knownTaxPlace&&$isIntraState?(float)$it['gst_percent']/2:0)),2)?>% · <?=$money($cgst)?></td><td class="num"><?=number_format((float)($details['sgst_percent']??($knownTaxPlace&&$isIntraState?(float)$it['gst_percent']/2:0)),2)?>% · <?=$money($sgst)?></td><td class="num"><?=number_format((float)($details['igst_percent']??($knownTaxPlace&&!$isIntraState?(float)$it['gst_percent']:0)),2)?>% · <?=$money($igst)?></td></tr><?php endforeach;?>
<tr class="items-total" data-print-setting="total_qty"><td colspan="<?=4+(int)$printSettings['sku']+(int)$printSettings['barcode']+(int)$printSettings['hsn']+(int)$printSettings['category_brand']+(int)$printSettings['color_size']?>"><b>Total</b></td><?php if($printSettings['qty_unit'] && $printSettings['total_qty']):?><td><b><?=$e($qtyDisplay)?></b></td><?php endif;?><?php if($printSettings['rate']):?><td></td><?php endif;?><?php if($printSettings['gst']):?><td></td><?php endif;?><?php if($printSettings['gst_amount']):?><td></td><?php endif;?><?php if($printSettings['line_amount']):?><td class="num"><b><?=$money($itemsAmount)?></b></td><?php endif;?><td></td><td></td><td></td></tr></tbody></table>
<table class="totals" data-print-section="totals"><?php if($printSettings['taxable']):?><tr data-print-setting="taxable"><td>Taxable Subtotal</td><td><?=$money($sub)?></td></tr><?php endif;?><?php if($printSettings['gst_total']):?><tr data-print-setting="gst_total"><td>CGST</td><td><?=$money($cgstTotal)?></td></tr><tr data-print-setting="gst_total"><td>SGST</td><td><?=$money($sgstTotal)?></td></tr><tr data-print-setting="gst_total"><td>IGST</td><td><?=$money($igstTotal)?></td></tr><?php if(!$knownTaxPlace):?><tr data-print-setting="gst_total"><td>GST (Tax type pending: supplier/recipient state or GSTIN missing)</td><td><?=$money($unclassifiedTax)?></td></tr><?php endif;?><tr data-print-setting="gst_total"><td>GST Total</td><td><?=$money($tax)?></td></tr><?php endif;?><?php if($printSettings['grand_total']):?><tr class="grand" data-print-setting="grand_total"><td>Grand Total</td><td><?=$money($grand)?></td></tr><?php endif;?><?php if($printSettings['amount_words']):?><tr class="words" data-print-setting="amount_words"><td colspan="2"><b>Amount in Words:</b><br><?=$e($amountWords)?></td></tr><?php endif;?></table>
<?php if($printSettings['notes'] && trim((string)$invoice['notes'])!==''):?><div class="note" data-print-setting="notes"><b>Notes:</b> <?= nl2br($e($invoice['notes'])) ?></div><?php endif;?>
<?php if($printSettings['signature']||$printSettings['generated']):?><div class="foot" data-print-section="foot"><?php if($printSettings['generated']):?><div class="muted" data-print-setting="generated">This invoice is generated from the purchase records saved in BillKendra.</div><?php endif;?><?php if($printSettings['signature']):?><div class="sign" data-print-setting="signature">Authorized Signature</div><?php endif;?></div><?php endif;?><div class="actions-bottom"><span>Invoice ID: <?= (int)$purchaseId ?></span><?php if($printSettings['generated']):?><span data-print-setting="generated">Generated by BillKendra</span><?php endif;?></div></article><script>(function(){
var form=document.getElementById('purchasePrintSettingsForm'),sheet=document.getElementById('purchaseInvoiceSheet');
if(!form||!sheet)return;
function field(n){return form.querySelector('[name="'+n+'"]');}
function value(n,fallback){var x=field(n);return x&&x.value!==''?x.value:fallback;}
function checked(n){var x=field(n);return !!(x&&x.checked);}
function updatePreview(){
var template=value('template','1'),paper=value('paper','A4'),orientation=value('orientation','portrait'),margin=value('margin','12'),font=value('font_size','10'),family=value('font_family','Arial'),color=value('color','#176b4b');
sheet.className='sheet layout-'+template;
sheet.style.setProperty('--accent',color);sheet.style.setProperty('--print-font',font+'px');sheet.style.setProperty('--print-family',family);
sheet.style.fontFamily=family;sheet.style.fontSize=font+'px';sheet.style.padding=margin+'mm';
var sizes={A4:[210,297],A5:[148,210],Letter:[216,279],Legal:[216,356],'80mm':[80,297],'58mm':[58,297],Custom:[100,150]};
var dims=(sizes[paper]||sizes.A4).slice();if(orientation==='landscape'&&paper!=='80mm'&&paper!=='58mm')dims.reverse();
var pageWidth=dims[0],pageHeight=dims[1];
sheet.style.width=pageWidth+'mm';sheet.style.minHeight=pageHeight+'mm';sheet.style.maxWidth='none';sheet.style.aspectRatio=pageWidth+'/'+pageHeight;
var pageStyle=document.getElementById('purchaseLivePageStyle');
if(!pageStyle){pageStyle=document.createElement('style');pageStyle.id='purchaseLivePageStyle';document.head.appendChild(pageStyle);}
pageStyle.textContent='@page{size:'+pageWidth+'mm '+pageHeight+'mm;margin:'+margin+'mm}.sheet{width:'+pageWidth+'mm!important;min-height:'+pageHeight+'mm!important;max-width:none!important;box-sizing:border-box!important;}';
sheet.querySelectorAll('[data-print-setting]').forEach(function(el){el.hidden=!checked(el.getAttribute('data-print-setting'));});
var supplier=sheet.querySelector('[data-print-section="supplier"]');if(supplier)supplier.hidden=!['supplier_address','supplier_contact','supplier_gstin','supplier_state'].some(checked);
var totals=sheet.querySelector('[data-print-section="totals"]');if(totals)totals.hidden=!['taxable','gst_total','grand_total','amount_words'].some(checked);
var foot=sheet.querySelector('[data-print-section="foot"]');if(foot)foot.hidden=!['signature','generated'].some(checked);
var status=document.getElementById('purchaseLiveStatus');if(status)status.textContent='Live preview updated · '+paper+' · '+orientation+' · Layout '+template;
}
var presetData=<?=json_encode($purchaseReadyPresets,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
function applyPreset(id){
var p=presetData[id];if(!p)return;
['template','paper','orientation','font_size','margin'].forEach(function(k){var el=field(k);if(el)el.value=p[k];});
var selected=field('preset');if(selected)selected.value=id;
form.querySelectorAll('.purchase-preset').forEach(function(b){b.classList.toggle('active',b.getAttribute('data-preset')===id);});
updatePreview();
var status=document.getElementById('purchaseLiveStatus');if(status)status.textContent=p.name+' applied · Live preview updated · Save to keep settings.';
}
form.querySelectorAll('input,select').forEach(function(el){el.addEventListener('input',updatePreview);el.addEventListener('change',updatePreview);});
form.addEventListener('click',function(e){var button=e.target.closest('.purchase-preset[data-preset]');if(!button)return;e.preventDefault();applyPreset(button.getAttribute('data-preset'));});
var presetSelect=field('preset');if(presetSelect)presetSelect.addEventListener('change',function(){if(presetData[this.value])applyPreset(this.value);else{form.querySelectorAll('.purchase-preset').forEach(function(b){b.classList.remove('active');});updatePreview();}});
updatePreview();if(presetSelect&&presetData[presetSelect.value])applyPreset(presetSelect.value);
})();</script><?php if($embedMode): ?><script>(function(){function sendHeight(){var h=Math.max(document.body.scrollHeight,document.documentElement.scrollHeight);if(window.parent!==window)window.parent.postMessage({type:'bk-purchase-print-settings-height',height:h},window.location.origin);}window.addEventListener('load',sendHeight);window.addEventListener('resize',sendHeight);if(window.ResizeObserver)new ResizeObserver(sendHeight).observe(document.body);document.querySelectorAll('#purchasePrintSettingsForm input,#purchasePrintSettingsForm select').forEach(function(el){el.addEventListener('change',function(){setTimeout(sendHeight,80);});});sendHeight();})();</script><?php endif; ?><?php if(isset($_GET['autoprint']) && $_GET['autoprint']==='1'): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},350);});</script><?php endif; ?></body></html>

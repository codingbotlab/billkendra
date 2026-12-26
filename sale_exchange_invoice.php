<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/sale-exchange.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();bk_sale_exchange_ensure_schema($db);
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??0);$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??0);$id=(int)($_GET['id']??0);
$q=$db->prepare('SELECT ex.*,b.business_name,br.branch_name,st.staff_name AS billed_by_staff_name FROM bk_sale_exchanges ex JOIN bk_businesses b ON b.id=ex.business_id JOIN bk_branches br ON br.id=ex.branch_id LEFT JOIN bk_staff st ON st.id=ex.billed_by_staff_id AND st.user_id=ex.user_id AND st.business_id=ex.business_id AND st.branch_id=ex.branch_id WHERE ex.id=? AND ex.user_id=? AND ex.business_id=? AND ex.branch_id=?');
$q->bind_param('iiii',$id,$uid,$businessId,$branchId);$q->execute();$exchange=$q->get_result()->fetch_assoc();$q->close();
if(!$exchange){http_response_code(404);exit('Sale Exchange invoice not found.');}
$returnItems=[];$q=$db->prepare("SELECT eri.*,COALESCE(NULLIF(eri.brand,''),pi.brand,'') AS display_brand,CASE WHEN eri.discount_percent>0 THEN eri.discount_percent ELSE COALESCE(si.discount_percent,0) END AS display_discount_percent,GREATEST(0,(eri.qty*eri.sale_rate)-eri.line_total) AS display_discount_amount FROM bk_sale_exchange_return_items eri LEFT JOIN bk_purchase_items pi ON pi.id=eri.purchase_item_id LEFT JOIN bk_sale_items si ON si.id=eri.sale_item_id WHERE eri.exchange_id=? ORDER BY eri.id");$q->bind_param('i',$id);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$returnItems[]=$x;$q->close();
$newItems=[];$replacementGrossSubtotal=0.0;$replacementItemDiscountSubtotal=0.0;$replacementBillDiscountSubtotal=(float)($exchange['replacement_bill_discount']??0);$q=$db->prepare("SELECT eni.*,COALESCE(NULLIF(eni.brand,''),pi.brand,'') AS display_brand,st.staff_name AS sold_by_staff_name FROM bk_sale_exchange_new_items eni LEFT JOIN bk_purchase_items pi ON pi.id=eni.purchase_item_id LEFT JOIN bk_sale_exchanges ex ON ex.id=eni.exchange_id LEFT JOIN bk_staff st ON st.id=eni.sold_by_staff_id AND st.user_id=ex.user_id AND st.business_id=ex.business_id AND st.branch_id=ex.branch_id WHERE eni.exchange_id=? ORDER BY eni.id");$q->bind_param('i',$id);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc()){$gross=(float)$x['qty']*(float)$x['sale_rate'];$itemDiscount=(float)($x['item_discount_amount']??0);if($itemDiscount<=0&&(float)($x['discount_percent']??0)>0)$itemDiscount=round($gross*(float)$x['discount_percent']/100,2);$x['display_item_discount']=$itemDiscount;$replacementItemDiscountSubtotal+=$itemDiscount;$replacementGrossSubtotal+=$gross;$newItems[]=$x;}$q->close();
$afterItemDiscountTotal=max(0,$replacementGrossSubtotal-$replacementItemDiscountSubtotal);$storedBillShares=0.0;foreach($newItems as $it)$storedBillShares+=(float)($it['bill_discount_share']??0);$needsLegacyShares=$replacementBillDiscountSubtotal>0&&$storedBillShares<=0;foreach($newItems as &$it){$after=max(0,(float)$it['qty']*(float)$it['sale_rate']-(float)$it['display_item_discount']);$share=$needsLegacyShares&&$afterItemDiscountTotal>0?$replacementBillDiscountSubtotal*$after/$afterItemDiscountTotal:(float)($it['bill_discount_share']??0);$it['display_bill_discount']=$share;}unset($it);
$settlement=(string)$exchange['settlement_type'];$difference=(float)$exchange['difference_amount'];
if($settlement==='collect'){$settlementLabel='Additional amount collected';$settlementDetail='₹'.number_format($difference,2).' · '.(string)$exchange['settlement_mode'];}
elseif($settlement==='cash_refund'){$settlementLabel='Cash refund to customer';$settlementDetail='₹'.number_format((float)$exchange['refund_amount'],2);}
elseif($settlement==='customer_credit'){$settlementLabel='Customer credit issued';$settlementDetail='₹'.number_format((float)$exchange['credit_amount'],2);}
else{$settlementLabel='Settlement';$settlementDetail='No difference';}
?>
<!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=bk_e($exchange['exchange_no'])?> | Sale Exchange</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link rel="stylesheet" href="/assets/css/responsive.css?v=3"><style>*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial}.top{height:54px;background:#172b25;color:#fff;padding:0 20px;display:flex;align-items:center}.logo{font-size:19px;color:#fff;font-weight:bold;text-decoration:none}.logo b{color:#b7e47d}.wrap{padding:18px;max-width:1100px;margin:auto}.head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}.head h1{font-size:21px;margin:0}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:7px;padding:18px}.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:8px 12px;background:#176b4b;color:#fff!important;text-decoration:none;border:0;border-radius:4px;cursor:pointer;font-weight:bold;font-size:12px}.btn.alt{background:#65746a}.muted{font-size:11px;color:#78847d}.meta{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:12px 0;border-top:1px solid #e7ece8;border-bottom:1px solid #e7ece8;margin:12px 0}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:560px}th,td{text-align:left;padding:9px;border-bottom:1px solid #e8eee9;font-size:11px}th{background:#f4f8f4}.right{text-align:right}.totals{width:min(100%,380px);margin:16px 0 0 auto}.totals div{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #edf0ed}.grand{font-size:16px;font-weight:bold}.note{background:#f5f8f5;padding:11px;border:1px solid #e2eae3;border-radius:5px;margin-top:14px}@media(max-width:650px){.wrap{padding:9px}.panel{padding:11px}.meta{grid-template-columns:1fr}.head h1{font-size:18px}}@media print{.top,.bk-main-nav,.bk-nav-toggle,.no-print{display:none!important}body{background:#fff}.wrap{max-width:none;padding:0}.panel{border:0;padding:0}}
/* Sale Exchange invoice print layout */
@page{size:A4 landscape;margin:8mm}
@media print{
 html,body{width:100%!important;margin:0!important;padding:0!important;background:#fff!important;color:#111!important;font-family:Arial,sans-serif!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
 .top,.bk-main-nav,#bk-main-nav,.bk-nav-toggle,.bk-split-launcher,.bk-split-grid,.no-print,nav[aria-label="Main menu"],aside[aria-label="BillKendra shortcuts"]{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important}
 .wrap{width:100%!important;max-width:none!important;margin:0!important;padding:0!important}
 .head{display:none!important}
 .panel{width:100%!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#fff!important}
 .panel>div:first-child{margin-bottom:8px!important}
 .panel h2{font-size:16pt!important;margin:0 0 2mm!important}
 .panel h3{font-size:9pt!important;margin:4mm 0 2mm!important;page-break-after:avoid;break-after:avoid}
 .meta{grid-template-columns:1fr 1fr!important;gap:4mm!important;padding:3mm 0!important;margin:3mm 0!important;font-size:8pt!important;page-break-inside:avoid;break-inside:avoid}
 .tablewrap{width:100%!important;overflow:visible!important}
 .tablewrap table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important;border-collapse:collapse!important}
 .tablewrap thead{display:table-header-group!important}
 .tablewrap th,.tablewrap td{font-size:7.2pt!important;line-height:1.15!important;padding:1.6mm 1mm!important;white-space:normal!important;overflow-wrap:break-word!important;word-break:normal!important;vertical-align:middle!important;border:0.25mm solid #aeb9b1!important;color:#111!important}
 .tablewrap th{background:#e9efea!important;font-weight:700!important}
 .tablewrap td:nth-child(n+4),.tablewrap th:nth-child(n+4){text-align:center!important}
 .tablewrap td:last-child,.tablewrap th:last-child{text-align:right!important;white-space:nowrap!important}
 .tablewrap tr{page-break-inside:avoid!important;break-inside:avoid!important}
 .tablewrap{overflow:visible!important;page-break-inside:auto!important;break-inside:auto!important}
 .tablewrap table{page-break-inside:auto!important;break-inside:auto!important}
 .totals{page-break-inside:avoid!important;break-inside:avoid!important}
 .note{page-break-inside:avoid!important;break-inside:avoid!important}
 .totals{width:88mm!important;max-width:88mm!important;margin:4mm 0 0 auto!important;font-size:8pt!important;page-break-inside:avoid;break-inside:avoid}
 .totals div{padding:1.5mm 0!important;border-bottom:0.2mm solid #ddd!important;gap:5mm!important}
 .totals .grand{font-size:10pt!important;border-top:0.4mm solid #333!important;padding-top:2mm!important}
 .note{margin-top:3mm!important;padding:2.5mm!important;font-size:8pt!important;background:#f5f7f5!important;border:0.2mm solid #ccd4ce!important;page-break-inside:avoid;break-inside:avoid}
 .muted{font-size:7pt!important;color:#444!important}
}

</style>
<style id="bk-sale-exchange-invoice-csharp-soft">
/* Sale Exchange Invoice — Classic C# Soft Sky Blue */
@media screen{
html body{background:#dceef7!important;color:#111!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap{width:100%!important;max-width:1180px!important;padding:14px 18px!important}
html body main.wrap>.head{padding:11px 14px!important;margin:0 0 11px!important;background:linear-gradient(#fafdff,#d8ebf6)!important;border:1px solid #9fc5da!important;border-radius:5px!important;box-shadow:inset 0 1px #fff,0 1px 3px #365d7020!important}
html body main.wrap>.head h1{font:700 20px Tahoma,"Segoe UI",Arial,sans-serif!important;color:#102b3b!important}
html body main.wrap>.head .muted{color:#526879!important;font-size:11px!important;margin-top:4px!important}
html body main.wrap>.head .btn{min-height:34px!important;padding:7px 12px!important;background:linear-gradient(#fafdff,#cfe7f4)!important;border:1px solid #82afc8!important;border-radius:4px!important;color:#102b3b!important;font:700 12px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c!important;text-decoration:none!important}
html body main.wrap>.head .btn.alt{background:linear-gradient(#fff,#e4f0f6)!important}
html body main.wrap .panel{background:#f7fbfe!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:18px!important;box-shadow:0 2px 5px #31576c18!important}
html body main.wrap .panel>div:first-child h2{font:700 21px Tahoma,Arial,sans-serif!important;color:#102b3b!important}
html body main.wrap .panel>div:first-child>b{display:inline-block!important;margin-top:3px!important;padding:4px 12px!important;background:#e1f0f8!important;border:1px solid #a9c8d9!important;border-radius:3px!important;color:#17384a!important;font-size:12px!important;letter-spacing:.5px!important}
html body main.wrap .meta{background:#fff!important;border:1px solid #b8d1df!important;border-radius:4px!important;padding:11px 13px!important;margin:13px 0!important;gap:12px!important;color:#111!important;line-height:1.8!important;font-size:12px!important}
html body main.wrap .meta>div+div{border-left:1px solid #d5e4ec!important;padding-left:14px!important}
html body main.wrap h3{color:#102b3b!important;font:700 14px Tahoma,Arial,sans-serif!important;margin:16px 0 8px!important;padding:7px 10px!important;background:linear-gradient(#eaf5fb,#d7eaf5)!important;border:1px solid #b0ccdc!important;border-radius:3px!important}
html body main.wrap .tablewrap{width:100%!important;overflow:auto!important;border:1px solid #a9c8d9!important;border-radius:4px!important;background:#fff!important}
html body main.wrap table{width:100%!important;min-width:850px!important;border-collapse:collapse!important;background:#fff!important;white-space:nowrap!important}
html body main.wrap table thead th{background:linear-gradient(#e7f3fa,#cfe5f1)!important;color:#102b3b!important;border:1px solid #a9c8d9!important;padding:9px 7px!important;font:700 11px Tahoma,Arial,sans-serif!important}
html body main.wrap table tbody td{background:#fff!important;color:#111!important;border-bottom:1px solid #d5e4ec!important;padding:8px 7px!important;font:11px Tahoma,Arial,sans-serif!important;vertical-align:middle!important}
html body main.wrap table tbody tr:nth-child(even) td{background:#f1f8fc!important}
html body main.wrap table tbody tr:hover td{background:#e2f1f9!important}
html body main.wrap .totals{width:min(100%,430px)!important;margin:14px 0 0 auto!important;padding:10px 13px!important;background:#fff!important;border:1px solid #a9c8d9!important;border-radius:4px!important}
html body main.wrap .totals div{padding:7px 0!important;border-bottom:1px solid #dce9f0!important;color:#182c38!important;font:12px Tahoma,Arial,sans-serif!important;gap:12px!important}
html body main.wrap .totals .grand{margin-top:4px!important;padding-top:10px!important;border-top:2px solid #82afc8!important;font-size:15px!important;color:#102b3b!important}
html body main.wrap .note{background:#eaf5fb!important;border:1px solid #a9c8d9!important;border-radius:4px!important;padding:11px 13px!important;margin-top:13px!important;color:#17384a!important;font-size:12px!important;line-height:1.6!important}
html body main.wrap>section>p.muted{color:#526879!important;font-size:11px!important;margin:16px 0 0!important}
html body main.wrap i.bi,html body main.wrap .bi,html body main.wrap [class^="bi-"],html body main.wrap [class*=" bi-"],html body main.wrap svg{color:#000!important;fill:#000!important;stroke:#000!important}
}
@media screen and (max-width:760px){
html body main.wrap{padding:8px!important}
html body main.wrap>.head{align-items:flex-start!important;gap:8px!important;padding:10px!important}
html body main.wrap>.head>div:last-child{display:flex!important;flex-wrap:wrap!important;gap:6px!important}
html body main.wrap .panel{padding:9px!important}
html body main.wrap .meta{grid-template-columns:1fr!important;gap:6px!important}
html body main.wrap .meta>div+div{border-left:0!important;border-top:1px solid #d5e4ec!important;padding:7px 0 0!important}
html body main.wrap .totals{width:100%!important}
}
</style></head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header><?php require __DIR__.'/includes/main-nav.php';?><main class="wrap">
<div class="head"><div><h1>Sale Exchange Invoice</h1><div class="muted">Separate exchange document · <?=bk_e($exchange['business_name'])?> · <?=bk_e($exchange['branch_name'])?></div></div><div class="no-print"><button class="btn" onclick="window.print()"><i class="bi bi-printer"></i> Print Invoice</button> <a class="btn alt" href="/sale_exchanges.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Back to Register</a></div></div>
<section class="panel">
<div style="text-align:center"><h2 style="margin:0 0 4px"><?=bk_e($exchange['business_name'])?></h2><b>SALE EXCHANGE BILL</b></div>
<div class="meta"><div><b>Exchange No.:</b> <?=bk_e($exchange['exchange_no'])?><br><b>Exchange Date:</b> <?=bk_e($exchange['exchange_date'])?><br><b>Original Sale Invoice:</b> <?=bk_e($exchange['original_invoice_no'])?></div><div><b>Customer:</b> <?=bk_e($exchange['customer_name']?:'Cash Customer')?><br><b>Mobile:</b> <?=bk_e($exchange['customer_phone']??'')?><br><b>Branch:</b> <?=bk_e($exchange['branch_name'])?><br><b>Billed By:</b> <?=bk_e($exchange['billed_by_staff_name']??'Owner / Admin')?></div></div>

<h3 style="font-size:14px;margin:16px 0 8px">Products Returned</h3><div class="tablewrap"><table><thead><tr><th>Product</th><th>Brand</th><th>SKU / Barcode</th><th>Qty</th><th>Rate</th><th>Item Disc %</th><th>Total Disc ₹</th><th>GST</th><th class="right">Return Value</th></tr></thead><tbody>
<?php foreach($returnItems as $it):?><tr><td><?=bk_e($it['product_name'])?></td><td><?=bk_e($it['display_brand']??'')?:'—'?></td><td><?=bk_e($it['sku']??'')?> <?=bk_e($it['barcode']??'')?></td><td><?=number_format((float)$it['qty'],3)?></td><td>₹<?=number_format((float)$it['sale_rate'],2)?></td><td><?=number_format((float)$it['display_discount_percent'],2)?>%</td><td>₹<?=number_format((float)$it['display_discount_amount'],2)?></td><td><?=number_format((float)$it['gst_percent'],2)?>%</td><td class="right">₹<?=number_format((float)$it['line_total'],2)?></td></tr><?php endforeach;?></tbody></table></div>
<h3 style="font-size:14px;margin:18px 0 8px">Replacement Products</h3><div class="tablewrap"><table><thead><tr><th>Product</th><th>Brand</th><th>SKU / Barcode</th><th>Qty</th><th>Rate</th><th>Item Disc %</th><th>Item Disc ₹</th><th>Bill Disc ₹</th><th>GST</th><th>Sold By</th><th class="right">Net Amount</th></tr></thead><tbody>
<?php foreach($newItems as $it):?><tr><td><?=bk_e($it['product_name'])?></td><td><?=bk_e($it['display_brand']??'')?:'—'?></td><td><?=bk_e($it['sku']??'')?> <?=bk_e($it['barcode']??'')?></td><td><?=number_format((float)$it['qty'],3)?></td><td>₹<?=number_format((float)$it['sale_rate'],2)?></td><td><?=number_format((float)($it['discount_percent']??0),2)?>%</td><td>₹<?=number_format((float)$it['display_item_discount'],2)?></td><td>₹<?=number_format((float)$it['display_bill_discount'],2)?></td><td><?=number_format((float)$it['gst_percent'],2)?>%</td><td><?=bk_e($it['sold_by_staff_name']??'Owner / Admin')?></td><td class="right">₹<?=number_format((float)$it['line_total'],2)?></td></tr><?php endforeach;?></tbody></table></div>
<div class="totals"><div><span>Returned Product Value</span><b>₹<?=number_format((float)$exchange['return_total'],2)?></b></div><div><span>Replacement Subtotal</span><b>₹<?=number_format($replacementGrossSubtotal,2)?></b></div><div><span>Item Discount</span><b>-₹<?=number_format($replacementItemDiscountSubtotal,2)?></b></div><div><span>Bill Discount</span><b>-₹<?=number_format($replacementBillDiscountSubtotal,2)?></b></div><div><span>Total Replacement Discount</span><b>-₹<?=number_format($replacementItemDiscountSubtotal+$replacementBillDiscountSubtotal,2)?></b></div><div><span>Replacement Product Value</span><b>₹<?=number_format((float)$exchange['replacement_total'],2)?></b></div><div class="grand"><span>Difference</span><b><?=($difference > 0 ? '+' : ($difference < 0 ? '-' : ''))?>₹<?=number_format(abs($difference),2)?></b></div></div>
<div class="note"><b><?=bk_e($settlementLabel)?>:</b> <?=bk_e($settlementDetail)?><?php if(!empty($exchange['reason'])):?><br><b>Reason:</b> <?=bk_e($exchange['reason'])?><?php endif;?></div>
<p class="muted" style="text-align:center;margin:22px 0 0">This is a separate Sale Exchange document and is not a regular Sale Invoice.</p>
</section></main><script src="/assets/js/mobile-cards.js?v=2" defer></script></body></html>
<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
require_once __DIR__.'/includes/sale-exchange.php';bk_sale_exchange_ensure_schema($db);
$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_returns (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_return_scope(user_id,business_id,branch_id,return_date),INDEX idx_return_purchase(purchase_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_return_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,return_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,sku VARCHAR(100) DEFAULT NULL,qty DECIMAL(14,3) NOT NULL DEFAULT 0,purchase_rate DECIMAL(14,2) NOT NULL DEFAULT 0,gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,line_total DECIMAL(14,2) NOT NULL DEFAULT 0,INDEX idx_return_item(return_id),INDEX idx_return_source(purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_purchase_return_print_settings (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,settings_json LONGTEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_return_print_user_business(user_id,business_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$ok=false;foreach($businesses as $b)if((int)$b['id']===$businessId)$ok=true;if(!$ok)$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$ok=false;foreach($branches as $b)if((int)$b['id']===$branchId)$ok=true;if(!$ok)$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
$returnPrintDefaults=['preset'=>'return-a4','paper_size'=>'A4','orientation'=>'portrait','custom_width_mm'=>'210','custom_height_mm'=>'297','margin_mm'=>'12','font_size'=>'10','color'=>'#176b4b','columns'=>['product','sku','barcode','hsn','color','size','qty','rate','gst','amount'],'show_subtotal'=>1,'show_gst'=>1,'show_grand_total'=>1,'show_amount_words'=>1,'show_reason'=>1,'show_notes'=>1,'show_signature'=>1,'show_generated'=>1];
$returnPrintSettings=$returnPrintDefaults;
$rpq=$db->prepare('SELECT settings_json FROM bk_purchase_return_print_settings WHERE user_id=? AND business_id=? LIMIT 1');
if($rpq){$rpq->bind_param('ii',$uid,$businessId);$rpq->execute();$rprow=$rpq->get_result()->fetch_assoc();$rpq->close();if($rprow){$rpdecoded=json_decode((string)$rprow['settings_json'],true);if(is_array($rpdecoded))$returnPrintSettings=array_merge($returnPrintDefaults,$rpdecoded);}}
$returnAllowedColumns=['product','sku','barcode','hsn','color','size','qty','rate','gst','amount'];
$returnPrintSettings['columns']=array_values(array_intersect($returnAllowedColumns,is_array($returnPrintSettings['columns']??null)?$returnPrintSettings['columns']:[]));
foreach(['product','amount'] as $requiredColumn)if(!in_array($requiredColumn,$returnPrintSettings['columns'],true))$returnPrintSettings['columns'][]=$requiredColumn;
$returnPaperSizes=['A4'=>[210,297],'A5'=>[148,210],'Letter'=>[216,279],'Legal'=>[216,356],'80mm'=>[80,297],'58mm'=>[58,297],'Custom'=>[(int)$returnPrintSettings['custom_width_mm'],(int)$returnPrintSettings['custom_height_mm']]];
$returnPageDimensions=$returnPaperSizes[$returnPrintSettings['paper_size']]??$returnPaperSizes['A4'];
if($returnPrintSettings['orientation']==='landscape'&&!in_array($returnPrintSettings['paper_size'],['80mm','58mm'],true))$returnPageDimensions=array_reverse($returnPageDimensions);
[$returnPageWidth,$returnPageHeight]=$returnPageDimensions;

if(isset($_GET['scan_barcode'])){
 $barcode=trim((string)$_GET['scan_barcode']);$scanPurchaseId=(int)($_GET['purchase_id']??0);header('Content-Type: application/json; charset=utf-8');
 if($barcode===''||$scanPurchaseId<=0){echo json_encode(['ok'=>false,'items'=>[]]);exit;}
 $sql='SELECT i.id item_id,i.product_name,i.sku,i.barcode,i.color,i.size,i.unit,i.qty,i.purchase_rate,i.gst_percent,p.id purchase_id,p.invoice_no,p.invoice_date,s.supplier_name,(i.qty-COALESCE((SELECT SUM(ri.qty) FROM bk_purchase_return_items ri JOIN bk_purchase_returns pr ON pr.id=ri.return_id WHERE ri.purchase_item_id=i.id AND pr.user_id=p.user_id AND pr.business_id=p.business_id AND pr.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(si.qty) FROM bk_sale_items si JOIN bk_sales ss ON ss.id=si.sale_id WHERE si.purchase_item_id=i.id AND ss.user_id=p.user_id AND ss.business_id=p.business_id AND ss.branch_id=p.branch_id),0)+COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id JOIN bk_sales ssr ON ssr.id=srit.sale_id WHERE srit.purchase_item_id=i.id AND ssr.user_id=p.user_id AND ssr.business_id=p.business_id AND ssr.branch_id=p.branch_id),0)+COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=i.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=i.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)) remaining FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id JOIN bk_suppliers s ON s.id=p.supplier_id WHERE p.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=? AND i.barcode=? HAVING remaining>0 ORDER BY i.id LIMIT 10';
 $q=$db->prepare($sql);$q->bind_param('iiiis',$scanPurchaseId,$uid,$businessId,$branchId,$barcode);$q->execute();$rr=$q->get_result();$found=[];while($z=$rr->fetch_assoc())$found[]=$z;$q->close();echo json_encode(['ok'=>count($found)>0,'items'=>$found],JSON_UNESCAPED_UNICODE);exit;
}
$notice='';$error='';$show=isset($_GET['add'])||$_SERVER['REQUEST_METHOD']==='POST';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $purchaseId=(int)($_POST['purchase_id']??0);$returnDate=(string)($_POST['return_date']??date('Y-m-d'));$reason=trim((string)($_POST['reason']??''));$notes=trim((string)($_POST['notes']??''));$requested=$_POST['items']??[];$clean=[];$subtotal=0;$taxTotal=0;
 $pq=$db->prepare('SELECT id,supplier_id FROM bk_purchases WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$pq->bind_param('iiii',$purchaseId,$uid,$businessId,$branchId);$pq->execute();$purchase=$pq->get_result()->fetch_assoc();$pq->close();
 if(!$purchase)$error='Select a valid original purchase invoice.';
 elseif(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$returnDate))$error='Select a valid return date.';
 elseif(!is_array($requested))$error='Invalid return items.';
 else{
  foreach($requested as $sourceId=>$raw){$qty=max(0,(float)($raw['qty']??0));if($qty<=0)continue;
   $sourceId=(int)$sourceId;$q=$db->prepare('SELECT i.id,i.product_name,i.sku,i.barcode,i.color,i.size,i.unit,i.qty,i.purchase_rate,i.gst_percent,(COALESCE((SELECT SUM(ri.qty) FROM bk_purchase_return_items ri JOIN bk_purchase_returns pr ON pr.id=ri.return_id WHERE ri.purchase_item_id=i.id AND pr.user_id=p.user_id AND pr.business_id=p.business_id AND pr.branch_id=p.branch_id),0)+COALESCE((SELECT SUM(si.qty) FROM bk_sale_items si JOIN bk_sales ss ON ss.id=si.sale_id WHERE si.purchase_item_id=i.id AND ss.user_id=p.user_id AND ss.business_id=p.business_id AND ss.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id JOIN bk_sales ssr ON ssr.id=srit.sale_id WHERE srit.purchase_item_id=i.id AND ssr.user_id=p.user_id AND ssr.business_id=p.business_id AND ssr.branch_id=p.branch_id),0)+COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=i.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=i.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)) returned FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE i.id=? AND p.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=?');$q->bind_param('iiiii',$sourceId,$purchaseId,$uid,$businessId,$branchId);$q->execute();$it=$q->get_result()->fetch_assoc();$q->close();
   if(!$it){$error='An item does not belong to the selected purchase.';break;}
   $remaining=(float)$it['qty']-(float)$it['returned'];if($qty>$remaining+0.0001){$error='Return quantity exceeds remaining quantity for '.$it['product_name'].'.';break;}
   $rate=(float)$it['purchase_rate'];$gst=(float)$it['gst_percent'];$base=$qty*$rate;$tax=$base*$gst/100;$subtotal+=$base;$taxTotal+=$tax;$clean[]=['id'=>$sourceId,'name'=>$it['product_name'],'sku'=>($it['sku']??''),'qty'=>$qty,'rate'=>$rate,'gst'=>$gst,'total'=>$base+$tax];
  }
  if(!$error&&!$clean)$error='Enter return quantity for at least one item.';
 }
 if(!$error){$db->begin_transaction();try{
  $grand=$subtotal+$taxTotal;$supplierId=(int)$purchase['supplier_id'];$returnNo='BK-PR-'.date('Y').'-'.str_pad((string)(time()%1000000),6,'0',STR_PAD_LEFT);
  $q=$db->prepare('INSERT INTO bk_purchase_returns(user_id,business_id,branch_id,supplier_id,purchase_id,return_no,return_date,subtotal,tax_total,grand_total,reason,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');$q->bind_param('iiiiissdddss',$uid,$businessId,$branchId,$supplierId,$purchaseId,$returnNo,$returnDate,$subtotal,$taxTotal,$grand,$reason,$notes);if(!$q->execute())throw new RuntimeException($q->error);$returnId=(int)$q->insert_id;$q->close();
  $iq=$db->prepare('INSERT INTO bk_purchase_return_items(return_id,purchase_item_id,product_name,sku,qty,purchase_rate,gst_percent,line_total) VALUES(?,?,?,?,?,?,?,?)');
  foreach($clean as $it){$sku=(string)($it['sku']??'');$iq->bind_param('iissdddd',$returnId,$it['id'],$it['name'],$sku,$it['qty'],$it['rate'],$it['gst'],$it['total']);if(!$iq->execute())throw new RuntimeException($iq->error);}$iq->close();$db->commit();bk_redirect('/purchase_return.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');
 }catch(Throwable $e){$db->rollback();$error='Return could not be saved: '.$e->getMessage();}}
}
if(isset($_GET['saved']))$notice='Purchase return saved. Returned quantity has been deducted from stock.';
$purchaseOptions=[];$q=$db->prepare('SELECT p.id,p.invoice_no,p.invoice_date,p.grand_total,s.supplier_name FROM bk_purchases p JOIN bk_suppliers s ON s.id=p.supplier_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? ORDER BY p.id DESC');$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$purchaseOptions[]=$x;$q->close();
$selectedPurchase=(int)($_GET['purchase_id']??$_POST['purchase_id']??0);$purchaseItems=[];if($selectedPurchase){$q=$db->prepare('SELECT i.id,i.product_name,i.sku,i.barcode,i.color,i.size,i.unit,i.qty,i.purchase_rate,i.gst_percent,(COALESCE((SELECT SUM(ri.qty) FROM bk_purchase_return_items ri JOIN bk_purchase_returns pr ON pr.id=ri.return_id WHERE ri.purchase_item_id=i.id AND pr.user_id=p.user_id AND pr.business_id=p.business_id AND pr.branch_id=p.branch_id),0)+COALESCE((SELECT SUM(si.qty) FROM bk_sale_items si JOIN bk_sales ss ON ss.id=si.sale_id WHERE si.purchase_item_id=i.id AND ss.user_id=p.user_id AND ss.business_id=p.business_id AND ss.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(sri.qty) FROM bk_sale_return_items sri JOIN bk_sale_items srit ON srit.id=sri.sale_item_id JOIN bk_sales ssr ON ssr.id=srit.sale_id WHERE srit.purchase_item_id=i.id AND ssr.user_id=p.user_id AND ssr.business_id=p.business_id AND ssr.branch_id=p.branch_id),0)+COALESCE((SELECT SUM(eni.qty) FROM bk_sale_exchange_new_items eni JOIN bk_sale_exchanges exn ON exn.id=eni.exchange_id WHERE eni.purchase_item_id=i.id AND exn.user_id=p.user_id AND exn.business_id=p.business_id AND exn.branch_id=p.branch_id),0)-COALESCE((SELECT SUM(eri.qty) FROM bk_sale_exchange_return_items eri JOIN bk_sale_exchanges ex ON ex.id=eri.exchange_id WHERE eri.purchase_item_id=i.id AND ex.user_id=p.user_id AND ex.business_id=p.business_id AND ex.branch_id=p.branch_id),0)) returned FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE p.id=? AND p.user_id=? AND p.business_id=? AND p.branch_id=? ORDER BY i.id');$q->bind_param('iiii',$selectedPurchase,$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$purchaseItems[]=$x;$q->close();}
$returns=[];$q=$db->prepare('SELECT r.id,r.return_no,r.return_date,r.grand_total,p.invoice_no,s.supplier_name FROM bk_purchase_returns r JOIN bk_purchases p ON p.id=r.purchase_id JOIN bk_suppliers s ON s.id=r.supplier_id WHERE r.user_id=? AND r.business_id=? AND r.branch_id=? ORDER BY r.id DESC');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$returns[]=$x;$q->close();
$viewReturnId=(int)($_GET['view_return']??0);$viewReturn=null;$viewReturnItems=[];
if($viewReturnId>0){
 $q=$db->prepare('SELECT r.id,r.return_no,r.return_date,r.reason,r.notes,r.subtotal,r.tax_total,r.grand_total,p.invoice_no,s.supplier_name FROM bk_purchase_returns r JOIN bk_purchases p ON p.id=r.purchase_id JOIN bk_suppliers s ON s.id=r.supplier_id WHERE r.id=? AND r.user_id=? AND r.business_id=? AND r.branch_id=?');
 $q->bind_param('iiii',$viewReturnId,$uid,$businessId,$branchId);$q->execute();$viewReturn=$q->get_result()->fetch_assoc();$q->close();
 if($viewReturn){$q=$db->prepare('SELECT ri.product_name,ri.sku,pi.barcode,pi.hsn,pi.color,pi.size,pi.unit,ri.qty,ri.purchase_rate,ri.gst_percent,ri.line_total FROM bk_purchase_return_items ri LEFT JOIN bk_purchase_items pi ON pi.id=ri.purchase_item_id WHERE ri.return_id=? ORDER BY ri.id');$q->bind_param('i',$viewReturnId);$q->execute();$rr=$q->get_result();while($x=$rr->fetch_assoc())$viewReturnItems[]=$x;$q->close();}
}
$returnTotalQty=0.0;$returnItemsAmount=0.0;foreach($viewReturnItems as $vi){$returnTotalQty+=(float)$vi['qty'];$returnItemsAmount+=(float)$vi['line_total'];}
$returnQtyDisplay=rtrim(rtrim(number_format($returnTotalQty,3,'.',''),'0'),'.');
$wordOnes=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];$wordTens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
$underThousand=static function(int $n) use (&$underThousand,$wordOnes,$wordTens):string{if($n<20)return $wordOnes[$n];if($n<100)return $wordTens[intdiv($n,10)].($n%10?' '.$wordOnes[$n%10]:'');$v=$wordOnes[intdiv($n,100)].' Hundred';$rem=$n%100;return $v.($rem?' '.$underThousand($rem):'');};
$toIndianWords=static function(int $n) use ($underThousand):string{if($n===0)return 'Zero';$parts=[];foreach([[10000000,'Crore'],[100000,'Lakh'],[1000,'Thousand'],[1,'']] as [$unit,$label]){if($n>=$unit){$v=intdiv($n,$unit);$n%=$unit;$parts[]=$underThousand($v).($label?' '.$label:'');}}return implode(' ',$parts);};
$returnGrand=(float)($viewReturn['grand_total']??0);$returnRupees=(int)floor($returnGrand+0.000001);$returnPaise=(int)round(($returnGrand-$returnRupees)*100);if($returnPaise===100){$returnRupees++;$returnPaise=0;}
$returnAmountWords='Rupees '.$toIndianWords($returnRupees).($returnPaise?' and Paise '.$toIndianWords($returnPaise):'').' Only';
$businessName='';foreach($businesses as $b)if((int)$b['id']===$businessId)$businessName=$b['business_name'];$branchName='';foreach($branches as $b)if((int)$b['id']===$branchId)$branchName=$b['branch_name'];

$exportType=strtolower((string)($_GET['export']??''));$exportReturnId=(int)($_GET['return_id']??0);
if($exportReturnId>0&&in_array($exportType,['excel','csv'],true)){
 $eq=$db->prepare('SELECT r.id,r.return_no,r.return_date,r.reason,r.notes,r.subtotal,r.tax_total,r.grand_total,p.invoice_no,p.invoice_date,s.supplier_name,b.business_name,br.branch_name FROM bk_purchase_returns r JOIN bk_purchases p ON p.id=r.purchase_id JOIN bk_suppliers s ON s.id=r.supplier_id JOIN bk_businesses b ON b.id=r.business_id AND b.user_id=r.user_id JOIN bk_branches br ON br.id=r.branch_id AND br.business_id=r.business_id AND br.user_id=r.user_id WHERE r.id=? AND r.user_id=? AND r.business_id=? AND r.branch_id=? LIMIT 1');
 $eq->bind_param('iiii',$exportReturnId,$uid,$businessId,$branchId);$eq->execute();$exportHeader=$eq->get_result()->fetch_assoc();$eq->close();
 if(!$exportHeader){http_response_code(404);exit('Purchase return not found.');}
 $eq=$db->prepare('SELECT ri.product_name,ri.sku,pi.barcode,pi.hsn,pi.color,pi.size,pi.unit,ri.qty,ri.purchase_rate,ri.gst_percent,ri.line_total FROM bk_purchase_return_items ri LEFT JOIN bk_purchase_items pi ON pi.id=ri.purchase_item_id WHERE ri.return_id=? ORDER BY ri.id');
 $eq->bind_param('i',$exportReturnId);$eq->execute();$exportItems=[];$ers=$eq->get_result();while($ex=$ers->fetch_assoc())$exportItems[]=$ex;$eq->close();
 $exportName=preg_replace('/[^A-Za-z0-9_-]+/','-',(string)$exportHeader['return_no'])?:('purchase-return-'.$exportReturnId);
 if($exportType==='csv'){
  header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$exportName.'.csv"');
  $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
  $safeCsv=static function($v):string{$s=(string)($v??'');return preg_match('/^\s*[=+\-@]/u',$s)?"'".$s:$s;};
  fputcsv($out,['BillKendra Purchase Return',$safeCsv($exportHeader['return_no'])]);
  fputcsv($out,['Business',$safeCsv($exportHeader['business_name']),'Branch',$safeCsv($exportHeader['branch_name'])]);
  fputcsv($out,['Supplier',$safeCsv($exportHeader['supplier_name']),'Original Purchase Invoice',$safeCsv($exportHeader['invoice_no'])]);
  fputcsv($out,['Return Date',$exportHeader['return_date'],'Reason',$safeCsv($exportHeader['reason'])]);
  fputcsv($out,[]);
  fputcsv($out,['S.No.','Product','SKU','Barcode','HSN','Color','Size','Unit','Return Qty','Purchase Rate','GST %','Return Amount']);
  foreach($exportItems as $i=>$it)fputcsv($out,[$i+1,$safeCsv($it['product_name']),$safeCsv(($it['sku']??'')),$safeCsv(($it['barcode']??'')),$safeCsv(($it['hsn']??'')),$safeCsv(($it['color']??'')),$safeCsv(($it['size']??'')),$safeCsv(($it['unit']??'')),$it['qty'],$it['purchase_rate'],$it['gst_percent'],number_format((float)$it['line_total'],2,'.','')]);
  fputcsv($out,[]);fputcsv($out,['Taxable Subtotal',$exportHeader['subtotal']]);fputcsv($out,['GST Total',$exportHeader['tax_total']]);fputcsv($out,['Grand Total',$exportHeader['grand_total']]);fclose($out);exit;
 }
 header('Content-Type: application/vnd.ms-excel; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$exportName.'.xls"');
 echo "\xEF\xBB\xBF"; ?><!doctype html><html><head><meta charset="utf-8">
</head><body>
 <h2><?=bk_e($exportHeader['business_name'])?> — PURCHASE RETURN</h2>
 <p>Return No.: <?=bk_e($exportHeader['return_no'])?> | Return Date: <?=bk_e($exportHeader['return_date'])?></p>
 <p>Supplier: <?=bk_e($exportHeader['supplier_name'])?> | Original Purchase Invoice: <?=bk_e($exportHeader['invoice_no'])?></p>
 <p>Branch: <?=bk_e($exportHeader['branch_name'])?> | Reason: <?=bk_e($exportHeader['reason'])?></p>
 <table border="1"><tr><?php foreach(['S.No.','Product','SKU','Barcode','HSN','Color','Size','Unit','Return Qty','Purchase Rate','GST %','Return Amount'] as $h):?><th><?=bk_e($h)?></th><?php endforeach;?></tr>
 <?php foreach($exportItems as $i=>$it):?><tr><?php foreach([$i+1,$it['product_name'],($it['sku']??''),($it['barcode']??''),($it['hsn']??''),($it['color']??''),($it['size']??''),($it['unit']??''),$it['qty'],$it['purchase_rate'],$it['gst_percent'],number_format((float)$it['line_total'],2,'.','')] as $v):?><td><?=bk_e($v)?></td><?php endforeach;?></tr><?php endforeach;?></table>
 <p>Taxable Subtotal: <?=bk_e($exportHeader['subtotal'])?> | GST Total: <?=bk_e($exportHeader['tax_total'])?> | Grand Total: <?=bk_e($exportHeader['grand_total'])?></p>
 


</body></html><?php exit;
}

?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase Return | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto;color:#fff;text-decoration:none}.nav{min-height:43px;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;flex-wrap:wrap;padding:0 20px;gap:3px}.nav a{display:flex;align-items:center;min-height:43px;padding:0 13px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{padding:18px;width:100%}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}.head h1{font-size:21px;margin:0 0 5px}.muted{font-size:11px;color:#7d8981}.btn{display:inline-block;border:0;border-radius:5px;padding:9px 13px;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#526057}.return-history-panel .btn.secondary{background:#198754!important;color:#fff!important;padding:5px 8px;font-size:10px;line-height:1.25;border-radius:4px;white-space:nowrap}.return-history-panel .btn.secondary:hover,.return-history-panel .btn.secondary:focus{background:#146c43!important;color:#fff!important}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:7px;padding:13px;margin-bottom:12px}.grid{display:grid;grid-template-columns:repeat(4,minmax(150px,1fr));gap:10px}.field label{display:block;font-size:10px;font-weight:700;margin-bottom:5px;color:#526057}.field input,.field select{width:100%;height:34px;border:1px solid #dce4dd;border-radius:4px;padding:6px;font-size:11px}.tablewrap{overflow:auto;max-height:calc(100vh - 330px)}table{width:100%;border-collapse:collapse}th,td{padding:8px;border-bottom:1px solid #edf1ed;text-align:left;font-size:11px}th{background:#f6f9f6;position:sticky;top:0}.qty{width:100px;padding:6px;border:1px solid #dce4dd;border-radius:4px}.scanbox{border:1px solid #d8e7da;background:#f8fbf8;padding:12px;border-radius:6px;margin:14px 0}.scanbox>label{display:block;font-weight:700;margin-bottom:7px}.scanrow{display:flex;gap:7px}.scanrow input{height:36px;flex:1;min-width:0;border:1px solid #cfdacf;border-radius:4px;padding:8px;font-size:13px}.scanbox small{display:block;color:#718078;margin-top:6px}.scanresults{display:grid;gap:6px;margin-top:8px}.scanhit{background:#fff;border:1px solid #dce5dc;padding:9px;border-radius:4px;display:flex;align-items:center;justify-content:space-between;gap:10px}.scanhit strong{display:block}.scanhit small{margin:3px 0 0}.alert{padding:10px;background:#edf7ed;color:#286443;border-radius:5px;margin-bottom:12px}.err{background:#fff1ef;color:#a33e35}.sum{display:flex;justify-content:flex-end;gap:22px;padding:12px;font-weight:700}.empty{text-align:center;padding:30px;color:#87938a}@media(max-width:760px){.grid{grid-template-columns:1fr 1fr}.wrap{padding:10px}.head{align-items:flex-start;flex-direction:column}.nav{padding:0 6px}.nav a{padding:0 9px}}
.return-print-sheet{padding:24px;color:#243129}.return-print-head{border-bottom:2px solid var(--return-accent,#243d30);padding-bottom:14px}.return-print-actions{display:flex;gap:7px;flex-wrap:wrap}.return-print-table{overflow-x:auto}.return-print-table table{min-width:760px}.return-print-table th,.return-print-table td{border:1px solid #cfd8d0;padding:8px 7px}.return-print-table th{background:#edf3ed;position:static}.return-num{text-align:right;white-space:nowrap}.return-items-total td{background:#f3f7f3;font-weight:700}.return-totals{width:min(370px,100%);margin:16px 0 0 auto;border-collapse:collapse}.return-totals td{padding:8px 10px;border-bottom:1px solid #e0e6e0}.return-totals td:last-child{text-align:right;white-space:nowrap}.return-totals .return-grand{font-weight:800;font-size:15px;border-top:2px solid var(--return-accent,#263b2d)}.return-totals .return-words td{white-space:normal;text-align:left;line-height:1.5;font-size:11px;background:#f7faf7}.return-notes{margin-top:20px;padding-top:12px;border-top:1px solid #dfe5df;line-height:1.6}.return-sign{width:190px;margin:45px 0 0 auto;text-align:center;border-top:1px solid #6b756e;padding-top:8px}.return-generated{text-align:right;color:#68756d;font-size:10px;margin-top:12px}
@media print{@page{size:<?= (int)$returnPageWidth ?>mm <?= (int)$returnPageHeight ?>mm;margin:<?= (int)$returnPrintSettings['margin_mm'] ?>mm}body{background:#fff!important}body *{visibility:hidden!important}.return-print-sheet,.return-print-sheet *{visibility:visible!important}.return-print-sheet{position:absolute!important;left:0!important;top:0!important;width:<?= (int)$returnPageWidth ?>mm!important;min-height:<?= (int)$returnPageHeight ?>mm!important;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important;font-size:<?= (int)$returnPrintSettings['font_size'] ?>px!important}.return-print-actions{display:none!important}.return-print-table{overflow:visible!important}.return-print-table table{min-width:0!important;width:100%!important}.return-print-table th,.return-print-table td{font-size:<?= (int)$returnPrintSettings['font_size'] ?>px!important;padding:6px 4px!important}.return-print-table tr,.return-totals,.return-notes,.return-sign{break-inside:avoid}}


.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{display:flex;align-items:center;gap:7px}.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:175px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}.nav .submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;white-space:nowrap;border-radius:4px}.nav .submenu a:hover{background:#eef5ef;color:#176b4b}

/* Shared BillKendra navigation: match dashboard menu on every module page */
.nav{min-height:43px;height:auto;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible;white-space:normal}
.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:43px;flex:0 0 auto;padding:0 15px;color:#536158;text-decoration:none;font-weight:600;border-bottom:2px solid transparent;white-space:nowrap}
.nav>a:hover,.nav>.menu-group>.menu-parent:hover{color:#176b4b;background:#f8fbf8}
.nav .menu-group{position:relative;display:flex;align-items:stretch}
.nav .menu-parent{cursor:pointer}
.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}
.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}
.nav .submenu a{display:flex;align-items:center;gap:9px;min-height:0;padding:10px 12px;color:#536158;font-size:12px;font-weight:600;border:0;border-radius:4px;white-space:nowrap;text-decoration:none}
.nav .submenu a:hover{background:#eef5ef;color:#176b4b}
.nav .submenu a.active{color:#176b4b;background:#f2f7f2;border:0}

/* Purchase Return History actions: match compact green Purchase Invoice buttons */
.return-history-panel .return-action-cell .btn{display:flex;align-items:center;justify-content:center;gap:4px;min-height:30px;padding:5px 7px;font-size:10px;line-height:1.15;border-radius:5px;white-space:normal;background:#198754!important;color:#fff!important;border:1px solid #198754!important;box-sizing:border-box}
.return-history-panel .return-action-cell .btn i{font-size:11px}
.return-history-panel .return-action-cell .btn:hover,.return-history-panel .return-action-cell .btn:focus{background:#146c43!important;color:#fff!important;border-color:#146c43!important}
@media(max-width:760px){
 .return-history-panel .tablewrap{overflow:visible}
 .return-history-panel #purchaseReturnTable{display:block;width:100%;border:0}
 .return-history-panel #purchaseReturnTable thead{display:none}
 .return-history-panel #purchaseReturnTable tbody{display:block;width:100%}
 .return-history-panel #purchaseReturnTable tbody tr{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px 8px;width:100%;padding:8px 0;border-bottom:1px solid #e5e9e6;box-sizing:border-box}
 .return-history-panel #purchaseReturnTable tbody tr td{display:block!important;min-width:0!important;width:auto!important;max-width:none!important;grid-column:span 2;padding:2px 0!important;box-sizing:border-box}
 .return-history-panel #purchaseReturnTable tbody tr td:nth-child(n+6){grid-column:span 1;padding:0!important}
 .return-history-panel #purchaseReturnTable tbody tr td:nth-child(-n+5):before{display:inline!important;font-weight:600}
 .return-history-panel #purchaseReturnTable tbody tr td:nth-child(n+6):before{display:none!important;content:none!important}
 .return-history-panel .return-action-cell .btn{display:flex!important;align-items:center;justify-content:center;gap:4px;width:100%!important;min-width:0!important;min-height:30px!important;max-height:30px!important;padding:4px 3px!important;font-size:9px!important;line-height:1.1!important;white-space:nowrap!important;overflow:hidden;background:#198754!important;color:#fff!important;border:1px solid #198754!important;border-radius:5px!important;box-sizing:border-box}
 .return-history-panel .return-action-cell .btn i{font-size:10px!important}
}
.return-history-panel[hidden]{display:none!important}

.return-scope-grid .field select{height:36px!important;background:#fff;border:1px solid #d4dfd7;border-radius:5px;padding:6px 9px;font-size:11px}
@media(max-width:760px){.return-scope-grid{grid-template-columns:minmax(0,1fr)!important;gap:10px!important}.return-scope-grid .field select{height:42px!important;font-size:13px!important}}

.return-history-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.return-history-tools{display:flex;align-items:center;justify-content:flex-end;gap:10px;flex:1 1 360px;min-width:0}
.return-history-search{display:flex;align-items:center;gap:8px;width:min(100%,390px);height:36px;padding:0 9px;border:1px solid #d6e1d8;border-radius:6px;background:#fff;color:#718076}
.return-history-search:focus-within{border-color:#198754;box-shadow:0 0 0 3px rgba(25,135,84,.10)}
.return-history-search>i{font-size:13px;flex:0 0 auto}
.return-history-search input{width:100%;min-width:0;height:32px;border:0!important;outline:0!important;box-shadow:none!important;padding:4px 0!important;background:transparent!important;color:#26372d!important;font:12px Arial,sans-serif}
.return-history-search button{display:flex;align-items:center;justify-content:center;width:25px;height:25px;flex:0 0 25px;border:0;border-radius:4px;background:#edf3ee;color:#526057;cursor:pointer}
.return-history-search button:hover{background:#dfeae1;color:#176b4b}
.return-history-count{color:#78867c;font-size:10px;white-space:nowrap}
@media(max-width:650px){.return-history-head{align-items:stretch}.return-history-tools{flex:1 1 100%;display:flex;flex-direction:column;align-items:stretch;gap:5px}.return-history-search{width:100%;height:42px}.return-history-search input{height:38px;font-size:13px}.return-history-count{text-align:right}}
</style><style id="bk-purchase-return-buttons-sky-blue-live">
/* Purchase Return buttons — loaded in the normal page head */
body main.wrap .btn,body main.wrap button.btn,body main.wrap a.btn,body main.wrap input.btn{
 background:#cfe7f4!important;background-image:none!important;border:1px solid #8fb9d1!important;color:#173447!important;
 border-radius:5px!important;font-weight:600!important;box-shadow:0 1px 2px #244b5b18!important;
}
body main.wrap .btn:hover,body main.wrap button.btn:hover,body main.wrap a.btn:hover{
 background:#b9dced!important;background-image:none!important;border-color:#76a9c4!important;color:#102d3d!important;
}
body main.wrap .btn:focus-visible,body main.wrap button.btn:focus-visible,body main.wrap a.btn:focus-visible{outline:3px solid #267da8!important;outline-offset:2px!important}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=5">
<style id="bk-purchase-return-csharp-soft">
/* Match Add Purchase Invoice C# Soft full-screen layout */
body.purchase-return-entry-window{margin:0!important;background:#dceef7!important}
body.purchase-return-entry-window>.top,body.purchase-return-entry-window>nav,body.purchase-return-entry-window .nav{display:none!important}
body.purchase-return-entry-window .purchase-return-entry-full{position:relative!important;display:block!important;width:calc(100% - 24px)!important;max-width:none!important;min-height:calc(100vh - 24px)!important;height:auto!important;margin:12px!important;padding:12px 16px 22px!important;box-sizing:border-box!important;background:#dceef7!important;border:1px solid #9fc5da!important;border-radius:5px!important;overflow:visible!important}
body.purchase-return-entry-window .purchase-return-entry-full>.head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;min-height:54px!important;padding:10px 14px!important;margin:0 0 10px!important;background:linear-gradient(180deg,#f8fcff 0%,#c8e1f1 100%)!important;border:1px solid #9fc5da!important;border-radius:5px!important}
body.purchase-return-entry-window .purchase-return-entry-full>.head h1{margin:0!important;font-size:22px!important;line-height:1.3!important;color:#203d50!important}
body.purchase-return-entry-window .purchase-return-entry-full>.head .btn{font-size:14px!important;min-height:38px!important;padding:8px 13px!important}
body.purchase-return-entry-window .purchase-return-form-panel{width:100%!important;min-height:calc(100vh - 112px)!important;margin:0!important;padding:12px!important;box-sizing:border-box!important;background:#dcebf5!important;border:1px solid #9fc5da!important;border-radius:5px!important}
body.purchase-return-entry-window #returnScopeForm{display:grid!important;grid-template-columns:repeat(3,minmax(180px,1fr))!important;gap:13px!important;margin:0 0 12px!important;padding:14px!important;background:#eef6fc!important;border:1px solid #b4d2e2!important;border-radius:4px!important}
body.purchase-return-entry-window #returnForm{width:100%!important;margin:0!important;padding:13px!important;background:#eef6fc!important;border:1px solid #b4d2e2!important;border-radius:4px!important}
body.purchase-return-entry-window .purchase-return-form-panel .field label{font-size:14px!important;line-height:1.35!important;font-weight:700!important;color:#25465d!important;margin-bottom:7px!important}
body.purchase-return-entry-window .purchase-return-form-panel .field input,body.purchase-return-entry-window .purchase-return-form-panel .field select{min-height:36px!important;height:36px!important;padding:6px 9px!important;font-size:13px!important}
body.purchase-return-entry-window #returnForm>.grid{display:grid!important;grid-template-columns:repeat(3,minmax(180px,1fr))!important;gap:13px!important;margin:0 0 14px!important;padding:14px!important;background:#dceef8!important;border:1px solid #b4d2e2!important;border-radius:4px!important}
body.purchase-return-entry-window .purchase-return-form-panel .scanbox{margin:10px 0!important;padding:12px!important;background:#e2f1f8!important;border:1px solid #b4d2e2!important;border-radius:4px!important}
body.purchase-return-entry-window .purchase-return-form-panel .tablewrap{width:100%!important;max-width:100%!important;overflow:auto!important;background:#fff!important;border:1px solid #b4d2e2!important;border-radius:4px!important}
body.purchase-return-entry-window .purchase-return-form-panel table{width:100%!important;min-width:1000px!important;border-collapse:collapse!important;background:#fff!important}
body.purchase-return-entry-window .purchase-return-form-panel th{background:#c5e2f1!important;color:#25465d!important;font-size:12px!important}
body.purchase-return-entry-window .purchase-return-form-panel td{font-size:12px!important}
body.purchase-return-entry-window .purchase-return-form-panel .btn{border-radius:4px!important}
@media(max-width:760px){
 body.purchase-return-entry-window .purchase-return-entry-full{width:100%!important;margin:0!important;padding:8px!important}
 body.purchase-return-entry-window #returnScopeForm,body.purchase-return-entry-window #returnForm>.grid{grid-template-columns:1fr!important}
 body.purchase-return-entry-window .purchase-return-entry-full>.head{align-items:flex-start!important;flex-direction:column!important}
}
</style></head><body class="<?=$show?'purchase-return-entry-window':'purchase-return-register-window'?>"><?php if(!$show):?><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><?=bk_e($user['name']??'Account')?> · <a href="/logout.php" style="color:#fff">Logout</a></span></header><?php require __DIR__.'/includes/main-nav.php'; ?><?php endif;?>
<main class="wrap <?=$show?'purchase-return-entry-full':'purchase-return-register-full'?>"><div class="head"><div><h1><?=$show?'Add Purchase Return':'Purchase Return'?></h1></div><div class="actions"><?php if(!$show&&!$viewReturnId):?><a class="btn primary" href="/purchase_return.php?add=1&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-plus-circle"></i> Add Purchase Return</a><?php elseif($show):?><a class="btn secondary" href="/purchase_return.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-arrow-left"></i> Back to Purchase Return</a><?php endif;?></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<?php if($show):?><section class="panel purchase-return-form-panel"><form method="get" id="returnScopeForm" class="grid return-scope-grid" style="margin-bottom:14px;grid-template-columns:repeat(3,minmax(180px,1fr))"><input type="hidden" name="add" value="1"><div class="field"><label>Business *</label><select name="business_id" required onchange="document.getElementById('returnScopeForm').elements.branch_id.value='0';document.getElementById('returnScopeForm').elements.purchase_id.value='';this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch *</label><select name="branch_id" required onchange="document.getElementById('returnScopeForm').elements.purchase_id.value='';this.form.submit()"><?php foreach($branches as $br):?><option value="<?=(int)$br['id']?>" <?=((int)$br['id']===$branchId?'selected':'')?>><?=bk_e($br['branch_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Original Purchase Invoice *</label><select name="purchase_id" required onchange="this.form.submit()"><option value="">Select Purchase</option><?php foreach($purchaseOptions as $p):?><option value="<?=(int)$p['id']?>" <?=((int)$p['id']===$selectedPurchase?'selected':'')?>><?=bk_e($p['invoice_no'].' · '.$p['supplier_name'].' · '.$p['invoice_date'])?></option><?php endforeach;?></select></div></form>
<?php if($selectedPurchase):?><form method="post" id="returnForm"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><input type="hidden" name="purchase_id" value="<?=$selectedPurchase?>"><div class="grid"><div class="field"><label>Return Date *</label><input type="date" name="return_date" required value="<?=bk_e(date('Y-m-d'))?>"></div><div class="field"><label>Return Reason</label><select name="reason"><option value="">Select Reason</option><?php foreach(['Damaged goods','Wrong item supplied','Excess quantity','Quality issue','Expired goods','Other'] as $v):?><option><?=bk_e($v)?></option><?php endforeach;?></select></div><div class="field"><label>Notes</label><input name="notes" placeholder="Optional remarks"></div></div><div class="scanbox"><label for="returnBarcode"><i class="bi bi-upc-scan"></i> Scan / Enter Product Barcode</label><div class="scanrow"><input id="returnBarcode" autocomplete="off" placeholder="Scan barcode here and press Enter"><button type="button" class="btn primary" id="findBarcode">Find Product</button></div><div id="barcodeResults" class="scanresults"></div><small>Barcode scan finds the original purchase batch and available return quantity.</small></div><h3 style="font-size:13px;margin:16px 0 8px">Purchased Items — enter return quantity</h3><div class="tablewrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Barcode</th><th>Color / Size</th><th>Purchased Qty</th><th>Already Returned</th><th>Remaining</th><th>Purchase Rate</th><th>GST %</th><th>Return Qty</th><th>Return Amount</th></tr></thead><tbody><?php foreach($purchaseItems as $it):$remaining=max(0,(float)$it['qty']-(float)$it['returned']);?><tr class="return-item-row" data-item-id="<?=(int)$it['id']?>" style="display:none"><td><?=bk_e($it['product_name'])?></td><td><?=bk_e(($it['sku']??''))?></td><td><?=bk_e(($it['barcode']??''))?></td><td><?=bk_e(trim(($it['color']??'').' / '.($it['size']??''),' /'))?></td><td><?=number_format((float)$it['qty'],3)?></td><td><?=number_format((float)$it['returned'],3)?></td><td><?=number_format($remaining,3)?></td><td><?=number_format((float)$it['purchase_rate'],2)?></td><td><?=number_format((float)$it['gst_percent'],2)?></td><td><input class="qty return-qty" type="number" name="items[<?=(int)$it['id']?>][qty]" min="0" max="<?=bk_e((string)$remaining)?>" step="0.001" value="0" data-rate="<?=bk_e((string)$it['purchase_rate'])?>" data-gst="<?=bk_e((string)$it['gst_percent'])?>" <?=$remaining<=0?'disabled':''?>></td><td class="line-total">0.00</td></tr><?php endforeach;?></tbody></table></div><div class="sum"><span>Qty Total <b id="qtyTotal">0.000</b></span><span>Subtotal ₹<b id="sub">0.00</b></span><span>GST ₹<b id="tax">0.00</b></span><span>Total ₹<b id="total">0.00</b></span></div><button class="btn primary" type="submit">Save Purchase Return</button></form><?php else:?><div class="empty">Select an original purchase invoice to load its items.</div><?php endif;?></section><?php endif;?>
<?php if($viewReturn):?><section class="panel return-print-sheet" style="--return-accent:<?=bk_e($returnPrintSettings['color'])?>;font-size:<?= (int)$returnPrintSettings['font_size'] ?>px;padding:<?= (int)$returnPrintSettings['margin_mm'] ?>mm;width:<?= (int)$returnPageWidth ?>mm;min-height:<?= (int)$returnPageHeight ?>mm"><div class="head return-print-head"><div><h3 style="font-size:18px;margin:0 0 5px"><?=bk_e($businessName)?> — PURCHASE RETURN</h3><div class="muted">Return No.: <b><?=bk_e($viewReturn['return_no'])?></b> · Return Date: <?=bk_e($viewReturn['return_date'])?></div><div class="muted">Original Purchase: <?=bk_e($viewReturn['invoice_no'])?> · Supplier: <?=bk_e($viewReturn['supplier_name'])?> · Branch: <?=bk_e($branchName)?></div></div><div class="return-print-actions"><a class="btn secondary" href="/purchase.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-arrow-left"></i> Back to Purchase</a><a class="btn secondary" href="/print-settings.php#purchase-return-print" target="_blank" rel="noopener"><i class="bi bi-gear"></i> Print Settings</a><a class="btn primary" href="/purchase_return.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;view_return=<?=(int)$viewReturnId?>&amp;download=1" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf"></i> Download / Print PDF</a><a class="btn secondary" href="/purchase_return.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-x-circle"></i> Close View</a></div></div><div class="return-print-table"><table><thead><tr><th>S.No.</th><th>Product Description</th><?php foreach(['sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN','color'=>'Color','size'=>'Size','qty'=>'Return Qty','rate'=>'Purchase Rate','gst'=>'GST %','amount'=>'Return Amount'] as $col=>$label):if(in_array($col,$returnPrintSettings['columns'],true)):?><th<?=$col==='amount'?' class="return-num"':''?>><?=$label?></th><?php endif;endforeach;?></tr></thead><tbody><?php foreach($viewReturnItems as $vi=>$item):?><tr><td><?=$vi+1?></td><td><b><?=bk_e($item['product_name'])?></b></td><?php foreach(['sku'=>'sku','barcode'=>'barcode','hsn'=>'hsn','color'=>'color','size'=>'size'] as $col=>$field):if(in_array($col,$returnPrintSettings['columns'],true)):?><td><?=bk_e(($item[$field]??''))?></td><?php endif;endforeach;?><?php if(in_array('qty',$returnPrintSettings['columns'],true)):?><td><?=number_format((float)$item['qty'],3)?> <?=bk_e($item['unit']?:'Pcs')?></td><?php endif;?><?php if(in_array('rate',$returnPrintSettings['columns'],true)):?><td>₹<?=number_format((float)$item['purchase_rate'],2)?></td><?php endif;?><?php if(in_array('gst',$returnPrintSettings['columns'],true)):?><td><?=number_format((float)$item['gst_percent'],2)?>%</td><?php endif;?><?php if(in_array('amount',$returnPrintSettings['columns'],true)):?><td class="return-num">₹<?=number_format((float)$item['line_total'],2)?></td><?php endif;?></tr><?php endforeach;?><tr class="return-items-total"><td colspan="<?=2+count(array_intersect(['sku','barcode','hsn','color','size'],$returnPrintSettings['columns']))?>"><b>Total</b></td><?php if(in_array('qty',$returnPrintSettings['columns'],true)):?><td><b><?=bk_e($returnQtyDisplay)?></b></td><?php endif;?><?php if(in_array('rate',$returnPrintSettings['columns'],true)):?><td></td><?php endif;?><?php if(in_array('gst',$returnPrintSettings['columns'],true)):?><td></td><?php endif;?><?php if(in_array('amount',$returnPrintSettings['columns'],true)):?><td class="return-num"><b>₹<?=number_format($returnItemsAmount,2)?></b></td><?php endif;?></tr></tbody></table></div><table class="return-totals"><?php if(!empty($returnPrintSettings['show_subtotal'])):?><tr><td>Taxable Subtotal</td><td>₹<?=number_format((float)$viewReturn['subtotal'],2)?></td></tr><?php endif;?><?php if(!empty($returnPrintSettings['show_gst'])):?><tr><td>GST Total</td><td>₹<?=number_format((float)$viewReturn['tax_total'],2)?></td></tr><?php endif;?><?php if(!empty($returnPrintSettings['show_grand_total'])):?><tr class="return-grand"><td>Grand Total</td><td>₹<?=number_format($returnGrand,2)?></td></tr><?php endif;?><?php if(!empty($returnPrintSettings['show_amount_words'])):?><tr class="return-words"><td colspan="2"><b>Amount in Words:</b><br><?=bk_e($returnAmountWords)?></td></tr><?php endif;?></table><?php if((!empty($returnPrintSettings['show_reason'])&&$viewReturn['reason'])||(!empty($returnPrintSettings['show_notes'])&&$viewReturn['notes'])):?><div class="return-notes"><?php if(!empty($returnPrintSettings['show_reason'])&&$viewReturn['reason']):?><b>Reason:</b> <?=bk_e($viewReturn['reason'])?><?php endif;?><?php if(!empty($returnPrintSettings['show_notes'])&&$viewReturn['notes']):?><br><b>Notes:</b> <?=bk_e($viewReturn['notes'])?><?php endif;?></div><?php endif;?><?php if(!empty($returnPrintSettings['show_signature'])):?><div class="return-sign">Authorized Signature</div><?php endif;?><?php if(!empty($returnPrintSettings['show_generated'])):?><div class="return-generated">Generated by BillKendra</div><?php endif;?></section><?php elseif($viewReturnId>0):?><div class="alert err">Purchase return not found.</div><?php endif;?>
<section class="panel return-history-panel" <?=($show || $viewReturnId>0)?'hidden aria-hidden="true"':''?>><div class="return-history-head"><h3 style="font-size:13px;margin:0">Return History</h3><div class="return-history-tools"><div class="return-history-search"><i class="bi bi-search" aria-hidden="true"></i><input type="search" id="returnHistorySearch" placeholder="Search Return No., invoice, supplier, date..." autocomplete="off" aria-label="Search purchase returns"><button type="button" id="clearReturnHistorySearch" title="Clear search" aria-label="Clear search"><i class="bi bi-x-lg"></i></button></div><span id="returnHistoryCount" class="return-history-count"></span></div></div><div class="tablewrap"><table id="purchaseReturnTable" class="purchase-return-history"><thead><tr><th>Return No.</th><th>Date</th><th>Original Purchase</th><th>Supplier</th><th>Return Amount</th><th>Products</th><th>Export Excel</th><th>Export CSV</th><th>Print Invoice</th></tr></thead><tbody><?php if(!$returns):?><tr class="return-history-empty-row"><td colspan="9" class="empty">No purchase returns recorded.</td></tr><?php else:foreach($returns as $r):?><tr><td><strong><?=bk_e($r['return_no'])?></strong></td><td><?=bk_e($r['return_date'])?></td><td><?=bk_e($r['invoice_no'])?></td><td><?=bk_e($r['supplier_name'])?></td><td>₹<?=number_format((float)$r['grand_total'],2)?></td><td class="return-action-cell"><a class="btn secondary" href="/purchase_return_products.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;return_id=<?=(int)$r['id']?>"><i class="bi bi-eye"></i> View Products</a></td><td class="return-action-cell"><a class="btn secondary" href="/purchase_return.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;return_id=<?=(int)$r['id']?>&amp;export=excel"><i class="bi bi-file-earmark-excel"></i> Export Excel</a></td><td class="return-action-cell"><a class="btn secondary" href="/purchase_return.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;return_id=<?=(int)$r['id']?>&amp;export=csv"><i class="bi bi-filetype-csv"></i> Export CSV</a></td><td class="return-action-cell"><a class="btn secondary" target="_blank" rel="noopener" onclick="window.open(this.href,'_blank','noopener');return false;" href="/purchase_return.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;view_return=<?=(int)$r['id']?>&amp;download=1"><i class="bi bi-printer"></i> Print Invoice</a></td></tr><?php endforeach;endif;?></tbody></table></div></section></main>
<script>(function(){
document.querySelectorAll('.return-item-row').forEach(row=>{row.style.setProperty('display','none','important');row.classList.add('bk-card-hidden');});
const historySearch=document.getElementById('returnHistorySearch');
const historyClear=document.getElementById('clearReturnHistorySearch');
const historyCount=document.getElementById('returnHistoryCount');
const historyBody=document.querySelector('#purchaseReturnTable tbody');
if(historySearch&&historyBody){
 const historyRows=Array.from(historyBody.querySelectorAll('tr')).filter(row=>row.cells.length>1);
 const noMatch=document.createElement('tr');noMatch.className='return-history-no-match';noMatch.hidden=true;noMatch.innerHTML='<td colspan="9" class="empty">No matching purchase returns found.</td>';historyBody.appendChild(noMatch);
 function filterReturnHistory(){
  const term=historySearch.value.trim().toLocaleLowerCase();
  let visible=0;
  historyRows.forEach(row=>{
   const searchable=Array.from(row.cells).slice(0,5).map(cell=>cell.textContent||'').join(' ').toLocaleLowerCase();
   const match=!term||searchable.includes(term);
   if(match){row.hidden=false;row.style.removeProperty('display');row.classList.remove('bk-search-hidden');visible++;}
   else{row.hidden=true;row.style.setProperty('display','none','important');row.classList.add('bk-search-hidden');}
  });
  noMatch.hidden=historyRows.length===0||visible>0;
  historyCount.textContent=historyRows.length?('Showing '+visible+' of '+historyRows.length+' returns'):'0 returns';
 }
 historySearch.addEventListener('input',filterReturnHistory);
 historyClear?.addEventListener('click',()=>{historySearch.value='';filterReturnHistory();historySearch.focus();});
 filterReturnHistory();
}
const inputs=document.querySelectorAll('.return-qty');
function calc(){let qtyTotal=0,sub=0,tax=0;inputs.forEach(i=>{let q=Math.max(0,Number(i.value)||0),r=Number(i.dataset.rate)||0,g=Number(i.dataset.gst)||0,b=q*r,t=b*g/100;qtyTotal+=q;sub+=b;tax+=t;i.closest('tr').querySelector('.line-total').textContent=(b+t).toFixed(2);});document.getElementById('qtyTotal').textContent=qtyTotal.toFixed(3);document.getElementById('sub').textContent=sub.toFixed(2);document.getElementById('tax').textContent=tax.toFixed(2);document.getElementById('total').textContent=(sub+tax).toFixed(2);}
inputs.forEach(i=>i.addEventListener('input',calc));calc();
const scan=document.getElementById('returnBarcode'),find=document.getElementById('findBarcode'),results=document.getElementById('barcodeResults');
async function runScan(){
 const code=scan?.value.trim(),purchaseId=document.querySelector('#returnForm [name="purchase_id"]')?.value;
 if(!code||!results)return;
 if(!purchaseId){results.textContent='Pehle original purchase invoice select karein.';return;}
 results.textContent='Searching in selected invoice…';
 try{
  const u=new URL(location.href);u.searchParams.set('scan_barcode',code);u.searchParams.set('purchase_id',purchaseId);
  const res=await fetch(u,{headers:{'Accept':'application/json'}}),data=await res.json();results.innerHTML='';
  if(!data.items?.length){results.textContent='Product not found in this purchase invoice.';scan.select();return;}
  data.items.forEach(it=>{
   const row=document.querySelector('.return-item-row[data-item-id="'+CSS.escape(String(it.item_id))+'"]');
   const field=row?.querySelector('.return-qty');
   if(!row||!field){results.textContent='Product not found in this purchase invoice.';return;}
   row.style.removeProperty('display');row.classList.remove('bk-card-hidden');
   const next=(Number(field.value)||0)+1;
   if(next<=Number(field.max)){field.value=String(next);field.dispatchEvent(new Event('input',{bubbles:true}));}
   else{results.textContent='Is product ki remaining return quantity khatam ho chuki hai.';return;}
   const msg=document.createElement('div');msg.className='alert';msg.textContent=it.product_name+' added · '+(it.color||'')+' '+(it.size||'')+' · Qty '+field.value;results.appendChild(msg);
  });
  scan.value='';scan.focus();
 }catch(e){results.textContent='Barcode search failed. Please try again.';}
}
find?.addEventListener('click',runScan);scan?.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();runScan();}});
})();</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=2" defer></script>
<?php if($viewReturn && isset($_GET['download'])): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},350);});</script><?php endif; ?>
<style id="bk-purchase-return-button-override-last">
/* Highest-priority final override: Purchase Return */
body>main.wrap .btn,
body>main.wrap .btn.primary,
body>main.wrap .btn.secondary,
body>main.wrap button.btn,
body>main.wrap a.btn,
body>main.wrap input.btn,
body>main.wrap .return-history-panel .btn.secondary,
body>main.wrap .return-print-actions .btn{
 background:#cfe7f4!important;background-color:#cfe7f4!important;background-image:none!important;
 border:1px solid #8fb9d1!important;color:#173447!important;
 border-radius:5px!important;font-weight:600!important;box-shadow:0 1px 2px #244b5b18!important;
}
body>main.wrap .btn:hover,body>main.wrap .btn.primary:hover,
body>main.wrap .btn.secondary:hover,body>main.wrap button.btn:hover,
body>main.wrap a.btn:hover,body>main.wrap .return-history-panel .btn.secondary:hover,
body>main.wrap .return-print-actions .btn:hover{
 background:#b9dced!important;background-color:#b9dced!important;background-image:none!important;
 border-color:#76a9c4!important;color:#102d3d!important;
}
body>main.wrap .btn:focus-visible,body>main.wrap button.btn:focus-visible,
body>main.wrap a.btn:focus-visible,body>main.wrap input.btn:focus-visible{
 outline:3px solid #267da8!important;outline-offset:2px!important;
}

/* Purchase Return register and full-screen entry */
body.purchase-return-entry-window{min-height:100vh;background:#dceefa!important}
body.purchase-return-entry-window>.top,body.purchase-return-entry-window>.nav,body.purchase-return-entry-window>nav,body.purchase-return-entry-window .nav{display:none!important}
body.purchase-return-entry-window .purchase-return-entry-full{width:100%!important;max-width:none!important;min-height:100vh!important;margin:0!important;padding:16px 20px!important;background:#dceefa!important}
body.purchase-return-entry-window .purchase-return-entry-full>.head{background:#d9efff!important;border:1px solid #9fc6dc!important;padding:11px 14px!important;margin:0 0 12px!important}
body.purchase-return-entry-window .purchase-return-entry-full>.head h1{color:#17394d!important}
body.purchase-return-entry-window .purchase-return-entry-full>.panel{width:100%!important;max-width:none!important;border:1px solid #a9c5d6!important;border-radius:3px!important;background:#fff!important}
body.purchase-return-register-window{background:#dceefa!important}
body.purchase-return-register-window .purchase-return-register-full{width:100%!important;max-width:none!important;padding:14px 18px!important}
body.purchase-return-register-window .purchase-return-register-full>.head{background:#d9efff!important;border:1px solid #9fc6dc!important;padding:10px 14px!important}
body.purchase-return-register-window .purchase-return-register-full>.head h1{color:#17394d!important}
@media(max-width:700px){body.purchase-return-entry-window .purchase-return-entry-full,body.purchase-return-register-window .purchase-return-register-full{padding:9px!important}}

/* Full-window Purchase Return entry form */
html:has(body.purchase-return-entry-window),body.purchase-return-entry-window{width:100%!important;min-width:100%!important;min-height:100%!important;margin:0!important;padding:0!important;overflow-x:hidden!important}
body.purchase-return-entry-window{display:block!important;background:#dceefa!important}
body.purchase-return-entry-window header.top,
body.purchase-return-entry-window nav,
body.purchase-return-entry-window .nav{display:none!important}
body.purchase-return-entry-window main.purchase-return-entry-full{display:block!important;position:relative!important;inset:auto!important;float:none!important;width:100vw!important;max-width:none!important;min-width:100%!important;min-height:100vh!important;margin:0!important;padding:14px 18px!important;box-sizing:border-box!important}
body.purchase-return-entry-window main.purchase-return-entry-full>.head,
body.purchase-return-entry-window main.purchase-return-entry-full>section.panel{width:100%!important;max-width:none!important;box-sizing:border-box!important}
body.purchase-return-entry-window main.purchase-return-entry-full>section.panel{min-height:calc(100vh - 86px)!important;margin:0!important;padding:16px!important}
body.purchase-return-entry-window #returnForm{width:100%!important;max-width:none!important}
body.purchase-return-entry-window #returnForm>.grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}
@media(max-width:760px){body.purchase-return-entry-window main.purchase-return-entry-full{width:100%!important;padding:8px!important}body.purchase-return-entry-window #returnForm>.grid{grid-template-columns:1fr!important}}
</style>

<style id="bk-purchase-return-history-cards">
/* Purchase Return History: card layout on desktop, tablet and mobile */
body>main.wrap .return-history-panel .tablewrap{overflow:visible!important;border:0!important;background:transparent!important}
body>main.wrap #purchaseReturnTable{width:100%!important;border:0!important;border-collapse:separate!important;border-spacing:0 12px!important;table-layout:fixed!important}
body>main.wrap #purchaseReturnTable thead{display:none!important}
body>main.wrap #purchaseReturnTable tbody{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:14px!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:0 12px!important;align-content:start;background:#fff!important;border:1px solid #d7e2e9!important;border-radius:10px!important;padding:14px!important;box-shadow:0 2px 8px #1734470c!important;min-width:0!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:8px!important;min-width:0!important;padding:9px 2px!important;border:0!important;border-bottom:1px solid #edf1f4!important;white-space:normal!important;overflow-wrap:anywhere!important;text-align:right!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td:before{content:attr(data-label);font-size:11px!important;font-weight:700!important;color:#657786!important;text-align:left!important;flex:0 0 auto!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td:first-child{grid-column:1/-1!important;font-size:15px!important;justify-content:flex-start!important;color:#17394d!important;border-bottom:1px solid #dce7ed!important;padding:2px 0 11px!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td:first-child:before{content:"Return No.";margin-right:8px}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td:nth-child(5){font-weight:800!important;color:#176b4b!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td.return-action-cell{grid-column:span 1!important;display:block!important;border:0!important;padding:7px 0 0!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td.return-action-cell:before{display:none!important}
body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td.return-action-cell .btn{display:flex!important;align-items:center!important;justify-content:center!important;width:100%!important;min-height:38px!important;padding:7px 8px!important;font-size:11px!important;white-space:normal!important;text-align:center!important}
body>main.wrap #purchaseReturnTable tbody>tr.return-history-empty-row,
body>main.wrap #purchaseReturnTable tbody>tr.return-history-no-match{display:block!important;grid-column:1/-1!important;background:transparent!important}
body>main.wrap #purchaseReturnTable tbody>tr.return-history-empty-row td,
body>main.wrap #purchaseReturnTable tbody>tr.return-history-no-match td{display:block!important;text-align:center!important}
@media(max-width:760px){
 body>main.wrap #purchaseReturnTable tbody{grid-template-columns:minmax(0,1fr)!important;gap:10px!important}
 body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card{grid-template-columns:repeat(2,minmax(0,1fr))!important;padding:12px!important}
 body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td.return-action-cell{grid-column:span 1!important}
}
@media(max-width:420px){
 body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card{grid-template-columns:minmax(0,1fr)!important}
 body>main.wrap #purchaseReturnTable tbody>tr.purchase-return-card>td.return-action-cell{grid-column:1/-1!important}
}
</style>

<script id="bk-purchase-return-card-converter">
(function(){
 const table=document.getElementById('purchaseReturnTable');
 if(!table)return;
 const labels=Array.from(table.querySelectorAll('thead th')).map(th=>(th.textContent||'').trim());
 function convert(){
  table.querySelectorAll('tbody tr').forEach(row=>{
   if(row.cells.length!==labels.length)return;
   row.classList.add('purchase-return-card');
   Array.from(row.cells).forEach((cell,index)=>cell.setAttribute('data-label',labels[index]||''));
  });
 }
 convert();
 new MutationObserver(convert).observe(table.querySelector('tbody'),{childList:true,subtree:true});
})();
</script>

</body></html>
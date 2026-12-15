<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!$database_available||!$mysqli){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);exit;}
require_login();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
if(!hash_equals(csrf_token(),(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$userId=(int)$_SESSION['user_id'];
$mysqli->begin_transaction();
try{
 $q=$mysqli->prepare("SELECT id FROM companies WHERE user_id=? AND company_name='BillKendra Demo Store' ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->bind_param('i',$userId);$q->execute();$existing=$q->get_result()->fetch_assoc();
 if($existing){$mysqli->rollback();echo json_encode(['ok'=>true,'company_id'=>(int)$existing['id'],'existing'=>true,'message'=>'Demo Store pehle se maujood hai. Company dropdown se select karein.']);exit;}
 $companyName='BillKendra Demo Store';$contact='Demo Manager';$mobile='9000000000';$email='demo@example.invalid';$gstin='';$address='Demo Market';$city='Moradabad';$state='Uttar Pradesh';
 $s=$mysqli->prepare('INSERT INTO companies(user_id,company_name,contact_person,mobile,email,gstin,address,city,state) VALUES(?,?,?,?,?,?,?,?,?)');$s->bind_param('issssssss',$userId,$companyName,$contact,$mobile,$email,$gstin,$address,$city,$state);$s->execute();$companyId=(int)$mysqli->insert_id;
 $supplierName='Demo Wholesale Traders';$sc='Demo Supplier';$sp='9000000001';$sem='';$sg='';$sa='Demo Market';$scity='Moradabad';$ss='Uttar Pradesh';
 $s=$mysqli->prepare('INSERT INTO suppliers(user_id,company_id,supplier_name,contact_person,mobile,email,gstin,address,city,state) VALUES(?,?,?,?,?,?,?,?,?,?)');$s->bind_param('iissssssss',$userId,$companyId,$supplierName,$sc,$sp,$sem,$sg,$sa,$scity,$ss);$s->execute();$supplierId=(int)$mysqli->insert_id;
 $productData=[
  ['Everyday Notebook','DEMO-001','482010','Stationery','PCS',25,40,50,12,40,5],
  ['Ball Pen Blue','DEMO-002','960810','Stationery','PCS',5,10,12,12,100,10],
  ['A4 Paper Ream','DEMO-003','480256','Paper','REAM',180,240,260,12,20,3],
  ['Desk File Folder','DEMO-004','482030','Office','PCS',18,30,35,18,30,5]
 ];
 $productIds=[];
 $ps=$mysqli->prepare('INSERT INTO products(user_id,company_id,name,sku,barcode,hsn,category,brand,color,size,unit,purchase_rate,sale_rate,mrp,gst,stock,min_stock,description) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
 foreach($productData as $d){[$name,$sku,$hsn,$cat,$unit,$buy,$sell,$mrp,$gst,$stock,$min]=$d;$barcode='';$brand='Demo Brand';$color='';$size='';$desc='Sample record for demonstration';$ps->bind_param('iisssssssssdddddds',$userId,$companyId,$name,$sku,$barcode,$hsn,$cat,$brand,$color,$size,$unit,$buy,$sell,$mrp,$gst,$stock,$min,$desc);$ps->execute();$productIds[]=(int)$mysqli->insert_id;}
 $customerName='Amit Kumar';$phone='9000000002';$ce='';$cg='';$ca='Demo Colony';$cc='Moradabad';$cs='Uttar Pradesh';
 $csq=$mysqli->prepare('INSERT INTO customers(user_id,company_id,customer_name,mobile,email,gstin,address,city,state) VALUES(?,?,?,?,?,?,?,?,?)');$csq->bind_param('iisssssss',$userId,$companyId,$customerName,$phone,$ce,$cg,$ca,$cc,$cs);$csq->execute();$customerId=(int)$mysqli->insert_id;
 $date=date('Y-m-d');$invoiceNo='DEMO-PUR-001';$purchaseTotal=25*20+5*50+180*5+18*10;$notes='DEMO DATA — sample purchase';
 $s=$mysqli->prepare('INSERT INTO purchases(user_id,company_id,supplier_id,supplier_name,invoice_no,purchase_date,total_amount,notes) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iiisssds',$userId,$companyId,$supplierId,$supplierName,$invoiceNo,$date,$purchaseTotal,$notes);$purchaseId=(int)($s->execute()?$mysqli->insert_id:0);
 $pi=$mysqli->prepare('INSERT INTO purchase_items(purchase_id,user_id,company_id,product_name,sku,barcode,hsn,category,brand,color,size,unit,qty,purchase_rate,sale_rate,mrp,gst,amount) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
 $purchaseLines=[[0,20],[1,50],[2,5],[3,10]];
 foreach($purchaseLines as [$idx,$qty]){$d=$productData[$idx];[$name,$sku,$hsn,$cat,$unit,$buy,$sell,$mrp,$gst]=$d;$barcode='';$brand='Demo Brand';$color='';$size='';$line=$qty*$buy;$pi->bind_param('iiisssssssssdddddd',$purchaseId,$userId,$companyId,$name,$sku,$barcode,$hsn,$cat,$brand,$color,$size,$unit,$qty,$buy,$sell,$mrp,$gst,$line);$pi->execute();$up=$mysqli->prepare('UPDATE products SET stock=stock+? WHERE id=? AND user_id=? AND company_id=?');$up->bind_param('diii',$qty,$productIds[$idx],$userId,$companyId);$up->execute();}
 $invoiceNo='DEMO-SALE-001';$invoiceDate=$date;$customerPhone=$phone;$discount=0.0;$subtotal=25*3+5*5;$tax=($subtotal*12)/100;$total=$subtotal+$tax;$status='paid';$method='cash';$paid=$total;$due=0.0;$cash=$total;$upi=0.0;$card=0.0;$invNotes='DEMO DATA — sample invoice';
 $s=$mysqli->prepare('INSERT INTO invoices(user_id,company_id,customer_id,invoice_no,invoice_date,customer_name,customer_phone,subtotal,discount,tax_total,total,status,payment_method,paid_amount,due_amount,cash_amount,upi_amount,card_amount,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
 $s->bind_param('iiissssddddssddddds',$userId,$companyId,$customerId,$invoiceNo,$invoiceDate,$customerName,$customerPhone,$subtotal,$discount,$tax,$total,$status,$method,$paid,$due,$cash,$upi,$card,$invNotes);$s->execute();$invoiceId=(int)$mysqli->insert_id;
 $ii=$mysqli->prepare('INSERT INTO invoice_items(invoice_id,user_id,company_id,product_id,product_name,hsn,qty,rate,gst,amount,cost_rate) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
 foreach([[0,3],[1,5]] as [$idx,$qty]){$d=$productData[$idx];[$name,$sku,$hsn,$cat,$unit,$buy,$sell,$mrp,$gst]=$d;$amount=$qty*$sell*(1+$gst/100);$ii->bind_param('iiiissddddd',$invoiceId,$userId,$companyId,$productIds[$idx],$name,$hsn,$qty,$sell,$gst,$amount,$buy);$ii->execute();$up=$mysqli->prepare('UPDATE products SET stock=stock-? WHERE id=? AND user_id=? AND company_id=? AND stock>=?');$up->bind_param('diiid',$qty,$productIds[$idx],$userId,$companyId,$qty);$up->execute();}
 $mysqli->commit();echo json_encode(['ok'=>true,'company_id'=>$companyId,'existing'=>false,'message'=>'Demo Store aur sample records create ho gaye.']);
}catch(Throwable $e){$mysqli->rollback();error_log('BillKendra demo seed failed: '.$e->getMessage());http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Demo data create nahi ho paya. Database setup complete karke dobara try karein.']);}

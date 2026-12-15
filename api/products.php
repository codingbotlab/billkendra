<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$database_available || !$mysqli) { http_response_code(503); echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']); exit; }
require_login();
$userId=(int)$_SESSION['user_id'];
$mysqli->query("CREATE TABLE IF NOT EXISTS products (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL, company_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(220) NOT NULL, sku VARCHAR(100) NOT NULL DEFAULT '', barcode VARCHAR(100) NOT NULL DEFAULT '', hsn VARCHAR(30) NOT NULL DEFAULT '',
 category VARCHAR(120) NOT NULL DEFAULT '', brand VARCHAR(120) NOT NULL DEFAULT '', color VARCHAR(80) NOT NULL DEFAULT '', size VARCHAR(80) NOT NULL DEFAULT '',
 unit VARCHAR(30) NOT NULL DEFAULT 'PCS', purchase_rate DECIMAL(12,2) NOT NULL DEFAULT 0, sale_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
 mrp DECIMAL(12,2) NOT NULL DEFAULT 0, gst DECIMAL(5,2) NOT NULL DEFAULT 0, stock DECIMAL(12,3) NOT NULL DEFAULT 0,
 description TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id), KEY idx_products_user_company(user_id,company_id), KEY idx_products_sku(user_id,company_id,sku), KEY idx_products_barcode(user_id,company_id,barcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if ($_SERVER['REQUEST_METHOD']==='GET') {
 $companyId=(int)($_GET['company_id']??0);
 $stmt=$mysqli->prepare("SELECT id,company_id,name,sku,barcode,hsn,category,brand,color,size,unit,purchase_rate AS purchaseRate,sale_rate AS price,mrp,gst,stock,description FROM products WHERE user_id=? AND company_id=? ORDER BY name,id");
 $stmt->bind_param('ii',$userId,$companyId);$stmt->execute();$rows=[];$rs=$stmt->get_result();while($r=$rs->fetch_assoc()){$r['id']=(string)$r['id'];foreach(['purchaseRate','price','mrp','gst','stock'] as $k)$r[$k]=(float)$r[$k];$rows[]=$r;}
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'products'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
if(!hash_equals(csrf_token(),(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$check=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$check->bind_param('ii',$companyId,$userId);$check->execute();if(!$check->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$action=(string)($p['action']??'save');
if($action==='delete'){$id=(int)($p['id']??0);$st=$mysqli->prepare('DELETE FROM products WHERE id=? AND user_id=? AND company_id=?');$st->bind_param('iii',$id,$userId,$companyId);$st->execute();echo json_encode(['ok'=>true]);exit;}
if($action==='import'){$items=$p['products']??[];if(!is_array($items)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invalid product list']);exit;}$added=0;$updated=0;$mysqli->begin_transaction();try{foreach($items as $x){if(!is_array($x))continue;$name=trim((string)($x['name']??''));if($name==='')continue;$sku=trim((string)($x['sku']??''));$barcode=trim((string)($x['barcode']??''));$fields=productFields($x);$old=findProduct($mysqli,$userId,$companyId,$sku,$barcode,$name,(string)$fields['color'],(string)$fields['size']);if($old){updateProduct($mysqli,$fields,(int)$old);$updated++;}else{insertProduct($mysqli,$userId,$companyId,$fields);$added++;}}$mysqli->commit();echo json_encode(['ok'=>true,'added'=>$added,'updated'=>$updated]);}catch(Throwable $e){$mysqli->rollback();http_response_code(500);echo json_encode(['ok'=>false,'message'=>'Product import failed.']);}exit;}
$id=(int)($p['id']??0);$name=trim((string)($p['name']??''));if($name===''){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Product name is required.']);exit;}
$f=productFields($p);if($id){$st=$mysqli->prepare('SELECT id FROM products WHERE id=? AND user_id=? AND company_id=?');$st->bind_param('iii',$id,$userId,$companyId);$st->execute();if(!$st->get_result()->fetch_assoc()){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Product not found.']);exit;}updateProduct($mysqli,$f,$id);}else{insertProduct($mysqli,$userId,$companyId,$f);$id=(int)$mysqli->insert_id;}
echo json_encode(['ok'=>true,'id'=>$id]);
function productFields(array $x):array{return ['name'=>trim((string)($x['name']??'')),'sku'=>trim((string)($x['sku']??'')),'barcode'=>trim((string)($x['barcode']??'')),'hsn'=>trim((string)($x['hsn']??'')),'category'=>trim((string)($x['category']??'')),'brand'=>trim((string)($x['brand']??'')),'color'=>trim((string)($x['color']??'')),'size'=>trim((string)($x['size']??'')),'unit'=>trim((string)($x['unit']??'PCS'))?:'PCS','purchaseRate'=>(float)($x['purchaseRate']??$x['rate']??0),'price'=>(float)($x['price']??0),'mrp'=>(float)($x['mrp']??0),'gst'=>(float)($x['gst']??0),'stock'=>(float)($x['stock']??$x['qty']??0),'description'=>trim((string)($x['description']??''))];}
function findProduct(mysqli $db,int $u,int $c,string $sku,string $barcode,string $name,string $color,string $size):int{$sql="SELECT id FROM products WHERE user_id=? AND company_id=? AND ((?<>'' AND sku=?) OR (?<>'' AND barcode=?) OR (name=? AND color=? AND size=?)) LIMIT 1";$s=$db->prepare($sql);$s->bind_param('iisssssss',$u,$c,$sku,$sku,$barcode,$barcode,$name,$color,$size);$s->execute();$r=$s->get_result()->fetch_assoc();return (int)($r['id']??0);}
function insertProduct(mysqli $db,int $u,int $c,array $f):void{$s=$db->prepare('INSERT INTO products(user_id,company_id,name,sku,barcode,hsn,category,brand,color,size,unit,purchase_rate,sale_rate,mrp,gst,stock,description) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$s->bind_param('iisssssssssddddds',$u,$c,$f['name'],$f['sku'],$f['barcode'],$f['hsn'],$f['category'],$f['brand'],$f['color'],$f['size'],$f['unit'],$f['purchaseRate'],$f['price'],$f['mrp'],$f['gst'],$f['stock'],$f['description']);$s->execute();}
function updateProduct(mysqli $db,array $f,int $id):void{$s=$db->prepare('UPDATE products SET name=?,sku=?,barcode=?,hsn=?,category=?,brand=?,color=?,size=?,unit=?,purchase_rate=?,sale_rate=?,mrp=?,gst=?,stock=?,description=? WHERE id=?');$s->bind_param('sssssssssdddd dsi',$f['name'],$f['sku'],$f['barcode'],$f['hsn'],$f['category'],$f['brand'],$f['color'],$f['size'],$f['unit'],$f['purchaseRate'],$f['price'],$f['mrp'],$f['gst'],$f['stock'],$f['description'],$id);$s->execute();}

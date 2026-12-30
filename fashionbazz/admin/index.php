<?php
require_once dirname(__DIR__).'/includes/bootstrap.php';
$db=fb_db();$error='';$notice='';
$brandCol=$db->query("SHOW COLUMNS FROM fb_products LIKE 'brand'");
if($brandCol && $brandCol->num_rows===0){if(!$db->query("ALTER TABLE fb_products ADD COLUMN brand VARCHAR(120) DEFAULT NULL AFTER category")){$error='Could not update product fields. Please run install.php once.';}}

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['login'])){
 if(!fb_check_csrf())$error='Security token expired.';
 else{$email=strtolower(trim((string)($_POST['email']??'')));$pass=(string)($_POST['password']??'');$s=$db->prepare('SELECT id,name,email,password_hash FROM fb_admins WHERE email=? LIMIT 1');$s->bind_param('s',$email);$s->execute();$s->bind_result($aid,$aname,$aemail,$ahash);$a=$s->fetch()?['id'=>$aid,'name'=>$aname,'email'=>$aemail,'password_hash'=>$ahash]:null;if($a&&password_verify($pass,$a['password_hash'])){session_regenerate_id(true);$_SESSION['fb_admin']=['id'=>(int)$a['id'],'name'=>$a['name'],'email'=>$a['email']];header('Location: '.fb_base('admin/'));exit;}else$error='Invalid email or password.';}
}
if(isset($_GET['logout'])){unset($_SESSION['fb_admin']);header('Location: '.fb_base('admin/'));exit;}
$admin=fb_admin();
$activeSection='overview';
if(isset($_POST['add_product']))$activeSection='add-product';
elseif(isset($_POST['update_order'])||isset($_POST['create_shipment']))$activeSection='orders';
if(isset($_GET['section'])&&in_array($_GET['section'],['overview','add-product','orders','stock'],true))$activeSection=$_GET['section'];
if($admin&&$_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['update_order'])){
 if(!fb_check_csrf())$error='Security token expired. Refresh and try again.';
 else{$oid=(int)($_POST['order_id']??0);$status=(string)($_POST['order_status']??'new');$allowed=['new','confirmed','packing','shipped','delivered','cancelled','returned'];if(!in_array($status,$allowed,true))$error='Invalid order status.';else{$s=$db->prepare('UPDATE fb_orders SET order_status=? WHERE id=?');$s->bind_param('si',$status,$oid);if($s->execute())$notice='Order status updated.';else$error='Could not update order status.';}}
}

if($admin&&$_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['create_shipment'])){
 if(!fb_check_csrf())$error='Security token expired. Refresh and try again.';
 else{
  require_once dirname(__DIR__).'/includes/shiprocket.php';
  $oid=(int)($_POST['order_id']??0);$length=(float)($_POST['length']??20);$breadth=(float)($_POST['breadth']??15);$height=(float)($_POST['height']??5);$weight=(float)($_POST['weight']??0.5);$pickup=trim((string)($_POST['pickup_location']??'Primary'));
  try{$shipment=fb_sr_dispatch($oid,$length,$breadth,$height,$weight,$pickup);$notice='Shipment booked. AWB: '.$shipment['awb'].'. Pickup requested.';}
  catch(Throwable $e){error_log('[Fashion Bazz Shiprocket] '.$e->getMessage());$error=$e->getMessage();}
 }
}
if($admin&&$_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['add_product'])){
 if(!fb_check_csrf())$error='Security token expired.';
 else{$name=trim((string)($_POST['name']??''));$sku=trim((string)($_POST['sku']??''));$cat=trim((string)($_POST['category']??''));$brand=trim((string)($_POST['brand']??''));$price=(float)($_POST['price']??0);$mrp=(float)($_POST['mrp']??0);$cost=(float)($_POST['cost_price']??0);$stock=max(0,(int)($_POST['stock']??0));$sizes=trim((string)($_POST['sizes']??''));$colors=trim((string)($_POST['colors']??''));$img='';$desc=trim((string)($_POST['description']??''));if(isset($_FILES['product_image'])&&($_FILES['product_image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$file=$_FILES['product_image'];if($file['error']!==UPLOAD_ERR_OK)$error='Image upload failed. Please choose the image again.';elseif($file['size']>5*1024*1024)$error='Image must be 5 MB or smaller.';else{$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file($file['tmp_name']);$exts=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];if(!isset($exts[$mime])||@getimagesize($file['tmp_name'])===false)$error='Choose a valid JPG, PNG or WEBP image.';else{$uploadDir=dirname(__DIR__).'/uploads/products';if(!is_dir($uploadDir)&&!mkdir($uploadDir,0755,true)&&!is_dir($uploadDir))$error='Could not create product image folder.';else{$fileName=bin2hex(random_bytes(16)).'.'.$exts[$mime];if(!move_uploaded_file($file['tmp_name'],$uploadDir.'/'.$fileName))$error='Could not save product image.';else$img='uploads/products/'.$fileName;}}}}if($img==='')$error=$error?:'Please choose a product image.';if($name===''||$price<=0)$error='Product name and a valid selling price are required.';if(!$error){$s=$db->prepare('INSERT INTO fb_products(name,sku,category,brand,description,price,mrp,cost_price,stock,sizes,colors,image_url) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');$s->bind_param('sssssdddisss',$name,$sku,$cat,$brand,$desc,$price,$mrp,$cost,$stock,$sizes,$colors,$img);if($s->execute())$notice='Product added to the store.';else$error='Could not save product: '. $s->error;}}
}
$products=[];$orders=[];$totalOrders=0;$pendingOrders=0;$lowStock=0;$paidRevenue=0.0;$grossProfit=0.0;
if($admin){$r=$db->query('SELECT COUNT(*) c FROM fb_orders');if($r)$totalOrders=(int)$r->fetch_assoc()['c'];$r=$db->query("SELECT COUNT(*) c FROM fb_orders WHERE payment_status='paid'");if($r)$paidCount=(int)$r->fetch_assoc()['c'];$r=$db->query("SELECT COUNT(*) c FROM fb_orders WHERE order_status IN ('new','confirmed','packing')");if($r)$pendingOrders=(int)$r->fetch_assoc()['c'];$r=$db->query('SELECT COUNT(*) c FROM fb_products WHERE stock<=5 AND status=\'active\'');if($r)$lowStock=(int)$r->fetch_assoc()['c'];$r=$db->query("SELECT COALESCE(SUM(total),0) revenue FROM fb_orders WHERE payment_status='paid'");if($r)$paidRevenue=(float)$r->fetch_assoc()['revenue'];$r=$db->query("SELECT COALESCE(SUM((oi.unit_price-oi.cost_price)*oi.qty),0) profit FROM fb_order_items oi INNER JOIN fb_orders o ON o.id=oi.order_id WHERE o.payment_status='paid'");if($r)$grossProfit=(float)$r->fetch_assoc()['profit'];$r=$db->query('SELECT id,name,brand,sku,price,stock,status FROM fb_products ORDER BY id DESC LIMIT 100');if($r){while($row=$r->fetch_assoc()){$products[]=$row;}}if(fb_table_exists('fb_orders')){$r=$db->query('SELECT id,order_no,customer_name,phone,total,payment_method,payment_status,order_status,courier,awb,tracking_url,shipping_label,shiprocket_shipment_id,created_at FROM fb_orders ORDER BY id DESC LIMIT 10');if($r){while($row=$r->fetch_assoc()){$orders[]=$row;}}}}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fashion Bazz Admin</title>
<style>
*{box-sizing:border-box}body{font:15px system-ui;background:#f4f5f7;margin:0;color:#20242b}.bar{background:#20242b;color:#fff;padding:15px 4%;display:flex;justify-content:space-between;align-items:center;gap:12px}.bar a{color:#fff}.wrap{max-width:1440px;margin:24px auto;padding:0 16px}.admin-layout{display:grid;grid-template-columns:230px minmax(0,1fr);gap:20px;align-items:start;transition:grid-template-columns .2s ease}.admin-layout.sidebar-hidden{grid-template-columns:0 minmax(0,1fr);gap:0}.admin-layout.sidebar-hidden .sidebar{display:none}.sidebar-toggle{display:inline-flex;align-items:center;gap:8px;width:auto;padding:9px 13px;margin:0 0 12px;background:#20242b;color:#fff;border-radius:9px}.sidebar-toggle:hover{background:#374151}.sidebar{background:#20242b;color:#fff;border-radius:16px;padding:16px;position:sticky;top:18px;min-height:calc(100vh - 100px)}.side-brand{font-size:17px;font-weight:800;padding:8px 10px 18px;border-bottom:1px solid #ffffff24;margin-bottom:12px}.side-label{font-size:11px;letter-spacing:1px;color:#aeb7c5;padding:10px}.side-link{display:flex;align-items:center;gap:10px;color:#e9edf4;text-decoration:none;padding:11px 12px;border-radius:9px;margin:3px 0}.side-link:hover,.side-link.active{background:#ffffff18;color:#fff}.side-foot{border-top:1px solid #ffffff24;margin-top:20px;padding-top:12px}.admin-content{min-width:0}.admin-section{display:none}.admin-section.is-active{display:block}.bar{display:none}.card{background:#fff;padding:20px;border-radius:14px;margin-bottom:18px;box-shadow:0 4px 18px #1720330a}.hero{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px;margin:16px 0}.stat{background:#fff;border:1px solid #e9ebef;border-radius:12px;padding:16px}.stat small{color:#697386}.stat strong{display:block;font-size:25px;margin-top:5px}.form{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}.product-form label{display:grid;gap:7px;font-size:13px;font-weight:650;color:#404756}.product-form input,.product-form textarea{width:100%;background:#fff}.form-block{padding:17px 0;border-bottom:1px solid #edf0f3}.form-block h3{font-size:14px;margin:0 0 13px;color:#344054}.upload-box{border:2px dashed #c8ced8;border-radius:13px;padding:22px;max-width:440px;display:flex!important;align-items:center;gap:8px;cursor:pointer;background:#fafbfc}.upload-box input{margin-top:8px}.upload-icon{font-size:26px}.upload-box small{font-weight:400;color:#707987}#imagePreview{display:block;max-width:180px;max-height:180px;object-fit:contain;margin-top:12px;border-radius:10px}.form-actions{display:flex;align-items:center;gap:15px;margin-top:16px}.form-actions button{max-width:220px;padding:13px;font-weight:700}input,textarea,select,button{width:100%;padding:10px;border:1px solid #dce0e6;border-radius:8px;font:inherit}textarea{min-height:42px}button{background:#20242b;color:#fff;cursor:pointer;border:0}.table{overflow:auto}table{width:100%;border-collapse:collapse;min-width:680px}td,th{text-align:left;padding:11px;border-bottom:1px solid #edf0f3;vertical-align:top}th{font-size:13px;color:#667085;background:#fafbfc}.msg{padding:11px 14px;background:#fff2d9;border-radius:9px}.muted{color:#707987;font-size:13px}.pill{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef1f5;font-size:12px}.actions{min-width:210px}.actions form{display:grid;gap:7px}.actions .dims{display:grid;grid-template-columns:1fr 1fr;gap:6px}.inline{display:flex;gap:8px;align-items:center}.inline>*{width:auto}.section-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}a{color:#273b65}@media(max-width:760px){.admin-layout{grid-template-columns:1fr;gap:12px}.sidebar{position:static;min-height:0;display:flex;gap:6px;overflow-x:auto;white-space:nowrap;padding:9px;border-radius:12px}.side-brand,.side-label,.side-foot{display:none}.side-link{flex:0 0 auto;margin:0;padding:10px 12px;font-size:13px}.wrap{margin:12px auto}}@media(max-width:600px){.card{padding:15px}.bar{padding:13px 16px}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.stat strong{font-size:21px}}
</style></head><body>
<header class="bar"><b>FASHION BAZZ · ADMIN</b><?php if($admin):?><span><?=fb_e($admin['name'])?> · <a href="?logout=1">Logout</a></span><?php endif;?></header>
<main class="wrap">
<?php if($error):?><p class="msg"><?=fb_e($error)?></p><?php endif;?><?php if($notice):?><p class="msg"><?=fb_e($notice)?></p><?php endif;?>
<?php if(!$admin):?><section class="card" style="max-width:430px;margin:8vh auto"><h1>Admin Login</h1><form method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><input type="hidden" name="login" value="1"><p><input type="email" name="email" placeholder="Admin email" required></p><p><input type="password" name="password" placeholder="Password" required></p><button>Sign In</button></form><p><a href="<?=fb_base('install.php')?>">Initial setup</a></p></section>
<?php else:?>
<div class="admin-layout"><aside class="sidebar" id="fbSidebar" aria-label="Fashion Bazz admin navigation"><div class="side-brand">FASHION BAZZ<br><span class="muted" style="color:#aeb7c5">Store control panel</span></div><div class="side-label">WORKSPACE</div><a class="side-link" data-section="overview" href="?section=overview">▦ Dashboard</a><a class="side-link" data-section="add-product" href="?section=add-product">＋ Add product</a><a class="side-link" data-section="orders" href="?section=orders">▤ Orders</a><a class="side-link" data-section="stock" href="?section=stock">▣ Product stock</a><div class="side-foot"><a class="side-link" href="<?=fb_base()?>" target="_blank">↗ Storefront</a><a class="side-link" href="https://billkendra.com/">⌂ BillKendra</a><a class="side-link" href="?logout=1">⇥ Logout</a></div></aside><div class="admin-content">
<section class="card admin-section" id="overview" data-panel="overview"><div class="hero"><div><h1 style="margin:0">Store Dashboard</h1><p class="muted">Surplus fashion store · Orders, stock, payments and profit overview</p></div><a href="<?=fb_base()?>" target="_blank">Open Storefront ↗</a></div>
<div class="stats">
<div class="stat"><small>Products listed</small><strong><?=count($products)?></strong></div>
<div class="stat"><small>Orders received</small><strong><?=number_format($totalOrders)?></strong></div>
<div class="stat"><small>Paid revenue</small><strong>₹<?=number_format($paidRevenue,2)?></strong></div>
<div class="stat"><small>Estimated product profit</small><strong>₹<?=number_format($grossProfit,2)?></strong></div>
<div class="stat"><small>Pending orders</small><strong><?=number_format($pendingOrders)?></strong></div>
<div class="stat"><small>Low stock (5 or less)</small><strong><?=number_format($lowStock)?></strong></div>
</div><p class="muted">Profit is an estimate from paid order item selling price minus recorded product cost. Courier, payment gateway fees, returns and taxes are not deducted.</p>
</section>

<section class="card admin-section" id="add-product" data-panel="add-product"><div class="section-head"><h2>Add Surplus Product</h2><span class="pill">Branded + unbranded</span></div><p class="muted">Brand sirf tab bharein jab genuine aur verifiable ho. Cost price profit estimate ke liye use hota hai.</p>
<form method="post" enctype="multipart/form-data" class="product-form"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>">
<div class="form-block"><h3>Basic details</h3><div class="form"><label>Product name *<input name="name" placeholder="e.g. Men's cotton shirt" required></label><label>SKU / Code<input name="sku" placeholder="Optional product code"></label><label>Category<input name="category" placeholder="Shirts, jeans, footwear..."></label><label>Brand (optional)<input name="brand" placeholder="Only genuine, verifiable brand"></label></div></div>
<div class="form-block"><h3>Pricing & stock</h3><div class="form"><label>Selling price (₹) *<input name="price" type="number" min="0.01" step="0.01" placeholder="0.00" required></label><label>MRP (₹)<input name="mrp" type="number" min="0" step="0.01" placeholder="0.00"></label><label>Your cost price (₹)<input name="cost_price" type="number" min="0" step="0.01" placeholder="Purchase cost"></label><label>Stock quantity<input name="stock" type="number" min="0" step="1" placeholder="Available pieces"></label></div></div>
<div class="form-block"><h3>Variants</h3><div class="form"><label>Sizes<input name="sizes" placeholder="S, M, L, XL"></label><label>Colours<input name="colors" placeholder="Black, Blue, White"></label></div></div>
<div class="form-block"><h3>Product photo</h3><label class="upload-box" for="productImage"><span class="upload-icon">＋</span><b>Choose product image</b><small>JPG, PNG or WEBP · Maximum 5 MB</small><input id="productImage" name="product_image" type="file" accept="image/jpeg,image/png,image/webp" required></label><img id="imagePreview" alt="Selected product preview" hidden></div>
<div class="form-block"><h3>Description</h3><textarea name="description" placeholder="Fabric, fit, condition and other product details..."></textarea></div>
<div class="form-actions"><button name="add_product" value="1">＋ Save Product</button><span class="muted">Fields marked * are required.</span></div></form></section>

<section class="card admin-section" id="orders" data-panel="orders"><div class="section-head"><h2>Recent Orders</h2><span class="pill"><?=count($orders)?> latest</span></div><p class="muted">Order status yahin update karein. Online unpaid orders Shiprocket se dispatch nahi honge.</p>
<?php if(!$orders):?><p>No customer orders yet. Customer orders storefront se yahan show honge.</p><?php else:?><div class="table"><table><tr><th>Order / Customer</th><th>Amount / Payment</th><th>Order status</th><th>Courier / Tracking</th><th>Shiprocket booking</th></tr>
<?php foreach($orders as $o):?><tr>
<td><b><?=fb_e($o['order_no'])?></b><br><?=fb_e($o['customer_name'])?><br><span class="muted"><?=fb_e($o['phone'])?> · <?=fb_e($o['created_at'])?></span></td>
<td><b>₹<?=number_format((float)$o['total'],2)?></b><br><span class="pill"><?=fb_e($o['payment_status'])?></span><br><span class="muted"><?=strtoupper(fb_e($o['payment_method']))?></span></td>
<td><form method="post" style="min-width:145px"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><input type="hidden" name="order_id" value="<?=(int)$o['id']?>"><select name="order_status"><?php foreach(['new','confirmed','packing','shipped','delivered','cancelled','returned'] as $st):?><option value="<?=$st?>" <?=$o['order_status']===$st?'selected':''?>><?=ucfirst($st)?></option><?php endforeach;?></select><button name="update_order" value="1" style="margin-top:6px">Update status</button></form></td>
<td><?=fb_e($o['courier']?:'Not booked')?><br><?=fb_e($o['awb']?:'AWB pending')?><?php if(!empty($o['tracking_url'])):?><br><a href="<?=fb_e($o['tracking_url'])?>" target="_blank" rel="noopener">Track parcel ↗</a><?php endif;?><?php if(!empty($o['shipping_label'])):?><br><a href="<?=fb_e($o['shipping_label'])?>" target="_blank" rel="noopener">Label PDF ↗</a><?php endif;?></td>
<td class="actions"><?php if(empty($o['shiprocket_shipment_id'])):?><form method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><input type="hidden" name="order_id" value="<?=(int)$o['id']?>"><input name="pickup_location" value="Primary" placeholder="Pickup location" required><div class="dims"><input type="number" name="length" step="0.1" min="1" value="20" title="Length cm"><input type="number" name="breadth" step="0.1" min="1" value="15" title="Breadth cm"><input type="number" name="height" step="0.1" min="1" value="5" title="Height cm"><input type="number" name="weight" step="0.01" min="0.01" value="0.5" title="Weight kg"></div><button name="create_shipment" value="1" onclick="return confirm('Shiprocket shipment create hoga; wallet charges lag sakte hain. Parcel details verify ki hain?')">Book courier + AWB</button></form><?php else:?><span class="muted">Shipment ID: <?=fb_e($o['shiprocket_shipment_id'])?><br>Already booked — duplicate booking blocked.</span><?php endif;?></td>
</tr><?php endforeach;?></table></div><?php endif;?></section>

<section class="card admin-section" id="stock" data-panel="stock"><div class="section-head"><h2>Product Stock</h2><span class="pill"><?=count($products)?> latest products</span></div><div class="table"><table><tr><th>Product</th><th>Brand</th><th>SKU</th><th>Selling price</th><th>Stock</th><th>Status</th></tr><?php foreach($products as $p):?><tr><td><?=fb_e($p['name'])?></td><td><?=fb_e($p['brand']??'Unbranded')?></td><td><?=fb_e($p['sku'])?></td><td>₹<?=number_format((float)$p['price'],2)?></td><td><?= (int)$p['stock']?></td><td><span class="pill"><?=fb_e($p['status'])?></span></td></tr><?php endforeach;?></table></div></section>
<?php endif;?><?php if($admin):?></div></div><?php endif;?></main><?php if($admin):?><script>
(function(){
 const panels=[...document.querySelectorAll('.admin-section')];
 const links=[...document.querySelectorAll('.side-link[data-section]')];
 const initial=<?=json_encode($activeSection)?>;
 function showSection(name,updateUrl){
  if(!panels.some(p=>p.dataset.panel===name))name='overview';
  panels.forEach(p=>p.classList.toggle('is-active',p.dataset.panel===name));
  links.forEach(a=>a.classList.toggle('active',a.dataset.section===name));
  if(updateUrl){
   const url=new URL(window.location.href);
   url.searchParams.set('section',name);
   history.replaceState({},'',url);
  }
 }
 links.forEach(a=>a.addEventListener('click',function(e){
  e.preventDefault();
  const name=this.dataset.section;
  showSection(name,true);
 }));
 showSection(initial,false);
 const picker=document.getElementById('productImage'),preview=document.getElementById('imagePreview');
 if(picker&&preview)picker.addEventListener('change',function(){
  const file=this.files&&this.files[0];
  if(!file){preview.hidden=true;preview.removeAttribute('src');return;}
  preview.src=URL.createObjectURL(file);preview.hidden=false;
 });
})();
</script><?php endif;?></body></html>
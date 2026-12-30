<?php
require_once dirname(__DIR__).'/includes/bootstrap.php';
fb_require_admin();
require_once dirname(__DIR__).'/includes/printify.php';
$db=fb_db();$error='';$notice='';$shops=[];$connected=false;$remoteProducts=[];$page=max(1,min(100,(int)($_REQUEST['page']??1)));
// Keep this page self-migrating so it works even if the one-time installer was removed.
$podColumns=[
 'provider_shop_id'=>"ALTER TABLE fb_pod_products ADD COLUMN provider_shop_id VARCHAR(40) DEFAULT NULL AFTER provider",
 'provider_price'=>"ALTER TABLE fb_pod_products ADD COLUMN provider_price INT DEFAULT NULL AFTER base_cost",
 'variants_json'=>"ALTER TABLE fb_pod_products ADD COLUMN variants_json LONGTEXT DEFAULT NULL AFTER provider_variant_id",
 'provider_data'=>"ALTER TABLE fb_pod_products ADD COLUMN provider_data LONGTEXT DEFAULT NULL AFTER variants_json"
];
foreach($podColumns as $column=>$sql){$check=$db->query("SHOW COLUMNS FROM fb_pod_products LIKE '".$db->real_escape_string($column)."'");if($check&&$check->num_rows===0&&!$db->query($sql)){$error='POD database update failed: '.$db->error;break;}}
$shopId=fb_pod_saved_shop();
function fb_pod_image(array $p): string {
 $images=$p['images']??[];
 if(!is_array($images)) return '';
 foreach($images as $img){
  $src=is_array($img)?(string)($img['src']??$img['url']??''):(string)$img;
  if($src!=='' && filter_var($src,FILTER_VALIDATE_URL)) return $src;
 }
 return '';
}
function fb_pod_import(mysqli $db,string $shopId,array $p): bool {
 $pid=(string)($p['id']??''); if($pid==='') return false;
 $title=trim((string)($p['title']??'Untitled Printify product'));
 $description=(string)($p['description']??'');
 $image=fb_pod_image($p);
 $variants=is_array($p['variants']??null)?$p['variants']:[];
 $enabled=array_values(array_filter($variants,fn($v)=>!empty($v['is_enabled'])));
 $first=$enabled[0]??($variants[0]??[]);
 $variantId=isset($first['id'])?(string)$first['id']:null;
 $providerPrice=isset($first['price'])?(int)$first['price']:null;
 $raw=json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 $variantsJson=json_encode($variants,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 $find=$db->prepare("SELECT id FROM fb_pod_products WHERE provider='printify' AND provider_product_id=? LIMIT 1");
 $find->bind_param('s',$pid);$find->execute();$find->bind_result($existingId);$found=$find->fetch();$find->close();
 if($found){
  $s=$db->prepare("UPDATE fb_pod_products SET provider_shop_id=?,provider_variant_id=?,title=?,description=?,image_url=?,provider_price=?,variants_json=?,provider_data=? WHERE id=?");
  $s->bind_param('sssssissi',$shopId,$variantId,$title,$description,$image,$providerPrice,$variantsJson,$raw,$existingId);
 }else{
  $s=$db->prepare("INSERT INTO fb_pod_products(provider,provider_product_id,provider_shop_id,provider_variant_id,title,description,image_url,provider_price,variants_json,provider_data,retail_price,currency,status) VALUES('printify',?,?,?,?,?,?,?,?,?,0,'USD','draft')");
  $s->bind_param('ssssssiss',$pid,$shopId,$variantId,$title,$description,$image,$providerPrice,$variantsJson,$raw);
 }
 $ok=$s->execute();$s->close();return $ok;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!fb_check_csrf()) $error='Security token expired. Refresh and try again.';
 elseif(isset($_POST['save_shop'])){
  $shop=trim((string)($_POST['shop_id']??''));
  if(!preg_match('/^[0-9]+$/',$shop)) $error='Choose a valid Printify shop.';
  else{$s=$db->prepare("INSERT INTO fb_pod_settings(setting_key,setting_value) VALUES('printify_shop_id',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");$s->bind_param('s',$shop);if($s->execute()){$notice='Printify shop saved.';$shopId=$shop;}else$error='Could not save Printify shop.';}
 }
 elseif(isset($_POST['import_products'])){
  if($shopId==='') $error='First save your Printify shop.';
  else{
   try{
    $result=fb_printify_request('shops/'.rawurlencode($shopId).'/products.json?page='.$page.'&limit=50');
    $remoteProducts=is_array($result['data']??null)?$result['data']:(array_is_list($result)?$result:[]);
    $imported=0;foreach($remoteProducts as $product){if(is_array($product)&&fb_pod_import($db,$shopId,$product))$imported++;}
    $notice=$imported.' Printify products imported/updated as Draft. Set your selling price before activating them.';
   }catch(Throwable $e){$error=$e->getMessage();}
  }
 }
 elseif(isset($_POST['save_product'])){
  $id=(int)($_POST['product_id']??0);$price=(float)($_POST['retail_price']??0);$status=(string)($_POST['product_status']??'draft');if(!in_array($status,['draft','active'],true))$status='draft';
  if($id<1||$price<=0)$error='Enter a selling price greater than zero.';
  else{$s=$db->prepare("UPDATE fb_pod_products SET retail_price=?,status=? WHERE id=? AND provider='printify'");$s->bind_param('dsi',$price,$status,$id);if($s->execute())$notice='Selling price and listing status saved.';else$error='Could not save product settings.';$s->close();}
 }
}
try{$shops=fb_printify_request('shops.json');$connected=true;}catch(Throwable $e){$error=$error?:$e->getMessage();}
$savedShop=fb_pod_saved_shop();$shopId=$savedShop;
$podProducts=[];$r=$db->query("SELECT id,provider_product_id,title,description,image_url,provider_price,variants_json,retail_price,currency,status FROM fb_pod_products WHERE provider='printify' ORDER BY id DESC");
if($r)while($row=$r->fetch_assoc())$podProducts[]=$row;
$podCount=count($podProducts);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fashion Baaz POD Admin</title><style>*{box-sizing:border-box}body{margin:0;background:#f4f5f7;color:#20242b;font:14px system-ui}.wrap{max-width:1120px;margin:24px auto;padding:16px}.card{background:#fff;padding:20px;border-radius:14px;margin:12px 0}.row{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.muted{color:#667085}input,select,button{font:inherit;padding:10px;border:1px solid #d0d5dd;border-radius:8px}button{background:#20242b;color:#fff;cursor:pointer;border:0}.msg{padding:12px;background:#fff1d6;border-radius:8px}.good{background:#e9f8ef}.pill{background:#eef2f6;border-radius:20px;padding:5px 9px}a{color:inherit}.products{display:grid;grid-template-columns:repeat(auto-fill,minmax(245px,1fr));gap:14px}.product{border:1px solid #e5e7eb;border-radius:12px;overflow:hidden}.product img{width:100%;height:180px;object-fit:cover;background:#f2f2f2}.pbody{padding:13px}.pbody input,.pbody select{width:100%;margin:5px 0 10px}.pbody button{width:100%}.tiny{font-size:12px;color:#667085}.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}</style></head><body><main class="wrap"><p><a href="<?=fb_base('admin/')?>">← Store Admin</a> · <a href="<?=fb_base('pod/')?>">Open POD Store ↗</a> · <a href="<?=fb_base('admin/pod-orders.php')?>">POD Orders</a></p><div class="row"><div><h1>Print-on-Demand</h1><p class="muted">Separate from Surplus and Mangal Bazaar inventory. Existing products and orders are untouched.</p></div><span class="pill"><?=$podCount?> imported POD products</span></div>
<?php if($error):?><p class="msg"><?=fb_e($error)?></p><?php endif;?><?php if($notice):?><p class="msg good"><?=fb_e($notice)?></p><?php endif;?>
<section class="card"><div class="row"><h2>Printify connection</h2><span class="pill"><?=$connected?'API connected':'Not connected'?></span></div><p class="muted">Token is read securely from server configuration and never displayed here. Product import needs <b>shops.read</b> and <b>products.read</b> permissions.</p>
<?php if($connected):?><form method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><label for="shop_id">Select Printify shop</label><div class="bar"><select id="shop_id" name="shop_id" required style="min-width:260px"><option value="">Choose shop</option><?php foreach($shops as $shop):?><option value="<?=fb_e($shop['id']??'')?>" <?=((string)($shop['id']??'')===$savedShop)?'selected':''?>><?=fb_e(($shop['title']??'Printify shop').' · ID '.($shop['id']??''))?></option><?php endforeach;?></select><button name="save_shop" value="1">Save shop</button></div></form><?php endif;?></section>
<section class="card"><div class="row"><div><h2>Import from Printify · My products</h2><p class="muted">Imports products already created in your Printify shop. New imports stay Draft until you set a selling price.</p></div><form method="post" class="bar"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><label class="tiny">Page <input type="number" name="page" min="1" max="100" value="<?=$page?>" style="width:76px"></label><button name="import_products" value="1" <?=$shopId===''?'disabled':''?>>Import / Refresh products</button></form></div><p class="tiny">Page <?=$page?> · Importing updates existing matching Printify product IDs instead of creating duplicate entries. Add products in Printify first if this list is empty.</p></section>
<section class="card"><div class="row"><h2>Imported POD products</h2><span class="pill"><?=$podCount?> total</span></div><?php if(!$podProducts):?><p class="muted">No products imported yet. Click “Import / Refresh products” after creating products in Printify.</p><?php else:?><div class="products"><?php foreach($podProducts as $p):$variants=json_decode((string)$p['variants_json'],true);$enabled=is_array($variants)?count(array_filter($variants,fn($v)=>!empty($v['is_enabled']))):0;?><article class="product"><?php if($p['image_url']):?><img src="<?=fb_e($p['image_url'])?>" alt="<?=fb_e($p['title'])?>"><?php endif;?><div class="pbody"><b><?=fb_e($p['title'])?></b><p class="tiny">Printify ID: <?=fb_e($p['provider_product_id'])?> · <?=count(is_array($variants)?$variants:[])?> variants · <?=$enabled?> enabled</p><p class="tiny">Printify listed price (first enabled variant): <?=is_null($p['provider_price'])?'—':number_format(((int)$p['provider_price'])/100,2).' '.$p['currency']?></p><form method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><label>Selling price (<?=$p['currency']?>)<input type="number" name="retail_price" min="0.01" step="0.01" value="<?=fb_e($p['retail_price'])?>" required></label><label>Store listing<select name="product_status"><option value="draft" <?=($p['status']==='draft')?'selected':''?>>Draft · hidden</option><option value="active" <?=($p['status']==='active')?'selected':''?>>Active · visible in POD store</option></select></label><p class="tiny">Activate only after checking price and product details. Checkout currently collects an order request; it does not charge the customer.</p><button name="save_product" value="1">Save product</button></form></div></article><?php endforeach;?></div><?php endif;?></section>
<section class="card"><h2>Next: checkout and fulfilment</h2><p class="muted">POD checkout is not enabled yet. We will keep it separate from existing surplus orders, calculate delivery and payment safely, then send an order to Printify only after admin approval and a successful payment.</p></section></main></body></html>
<?php
require_once dirname(__DIR__).'/includes/bootstrap.php';
fb_require_admin();
require_once dirname(__DIR__).'/includes/printify.php';
$db=fb_db();$error='';$notice='';$shops=[];$connected=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!fb_check_csrf()) $error='Security token expired. Refresh and try again.';
 elseif(isset($_POST['save_shop'])){
  $shop=trim((string)($_POST['shop_id']??''));
  if(!preg_match('/^[0-9]+$/',$shop)) $error='Choose a valid Printify shop.';
  else{$s=$db->prepare("INSERT INTO fb_pod_settings(setting_key,setting_value) VALUES('printify_shop_id',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");$s->bind_param('s',$shop);if($s->execute())$notice='Printify shop saved. Product import and order fulfilment are the next setup stage.';else$error='Could not save Printify shop.';}
 }
}
try{$shops=fb_printify_request('shops.json');$connected=true;}catch(Throwable $e){$error=$error?:$e->getMessage();}
$savedShop=fb_pod_saved_shop();
$podCount=0;$r=$db->query("SELECT COUNT(*) c FROM fb_pod_products");if($r)$podCount=(int)$r->fetch_assoc()['c'];
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fashion Baaz POD Admin</title><style>*{box-sizing:border-box}body{margin:0;background:#f4f5f7;color:#20242b;font:14px system-ui}.wrap{max-width:1050px;margin:24px auto;padding:16px}.card{background:#fff;padding:20px;border-radius:14px;margin:12px 0}.row{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.muted{color:#667085}input,select,button{font:inherit;padding:11px;border:1px solid #d0d5dd;border-radius:8px}button{background:#20242b;color:#fff;cursor:pointer;border:0}.msg{padding:12px;background:#fff1d6;border-radius:8px}.good{background:#e9f8ef}.pill{background:#eef2f6;border-radius:20px;padding:5px 9px}a{color:inherit}</style></head><body><main class="wrap"><p><a href="<?=fb_base('admin/')?>">← Store Admin</a> · <a href="<?=fb_base('pod/')?>">Open POD Store ↗</a></p><div class="row"><div><h1>Print-on-Demand</h1><p class="muted">Separate from Surplus and Mangal Bazaar inventory. Existing products and orders are untouched.</p></div><span class="pill"><?=$podCount?> POD products</span></div>
<?php if($error):?><p class="msg"><?=fb_e($error)?></p><?php endif;?><?php if($notice):?><p class="msg good"><?=fb_e($notice)?></p><?php endif;?>
<section class="card"><div class="row"><h2>Printify connection</h2><span class="pill"><?=$connected?'API connected':'Not connected'?></span></div>
<p class="muted">For security, the API token is read from the server configuration; it is never shown or saved in this page. Create a Printify Personal Access Token with shops.read scope to test the connection.</p>
<?php if($connected):?><form method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><label for="shop_id">Select Printify shop</label><div class="row"><select id="shop_id" name="shop_id" required style="min-width:260px;flex:1"><option value="">Choose shop</option><?php foreach($shops as $shop):?><option value="<?=fb_e($shop['id']??'')?>" <?=((string)($shop['id']??'')===$savedShop)?'selected':''?>><?=fb_e(($shop['title']??'Printify shop').' · ID '.($shop['id']??''))?></option><?php endforeach;?></select><button name="save_shop" value="1">Save shop</button></div></form><?php else:?><p class="muted">After adding the token to server config, reload this page to test the connection and select a shop.</p><?php endif;?></section>
<section class="card"><h2>Next setup steps</h2><ol><li>Connect Printify and save the correct shop.</li><li>Import products with print provider, variant and print files.</li><li>Set retail prices after checking product, printing, shipping and payment costs.</li><li>Test an order and address validation before enabling checkout.</li></ol><p class="muted">Automatic production is intentionally not enabled. Printify can auto-approve orders after a time window unless the shop is set to Manual approval. Keep approval manual while testing.</p></section>
<section class="card"><h2>POD storefront</h2><p>Public POD catalogue: <a href="<?=fb_base('pod/')?>"><?=fb_base('pod/')?></a></p><p class="muted">The separate POD catalogue will not reduce or mix with physical surplus stock.</p></section></main></body></html>
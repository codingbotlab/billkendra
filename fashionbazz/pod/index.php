<?php
require_once dirname(__DIR__).'/includes/bootstrap.php';
$error='';$notice='';
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['add_pod'])){
    if(!fb_check_csrf()) $error='Session expired. Please refresh and try again.';
    else {
        $pid=(int)($_POST['product_id']??0);$vid=(string)($_POST['variant_id']??'');$q=max(1,min(5,(int)($_POST['qty']??1)));
        $st=fb_db()->prepare("SELECT variants_json FROM fb_pod_products WHERE id=? AND status='active'");
        $st->bind_param('i',$pid);$st->execute();$rr=$st->get_result()->fetch_assoc();$st->close();
        $vv=json_decode($rr['variants_json']??'',true);$ok=false;
        foreach(is_array($vv)?$vv:[] as $v){if((string)($v['id']??'')===$vid&&!empty($v['is_enabled'])){$ok=true;break;}}
        if($ok){if(!isset($_SESSION['fb_pod_cart']))$_SESSION['fb_pod_cart']=[];$k=$pid.':'.$vid;$_SESSION['fb_pod_cart'][$k]=min(5,(int)($_SESSION['fb_pod_cart'][$k]??0)+$q);$notice='Added to your custom-print cart.';}
        else $error='Please choose an available size and colour.';
    }
}
$products=[];$r=fb_db()->query("SELECT id,title,description,category,image_url,retail_price,currency,variants_json FROM fb_pod_products WHERE status='active' ORDER BY id DESC');
if($r)while($row=$r->fetch_assoc())$products[]=$row;
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Custom Print Collection · Fashion Baaz</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f3ef;color:#24211e;font:15px/1.55 system-ui,-apple-system,Segoe UI,sans-serif}a{color:inherit}
.top{background:#211d1b;color:#fff;padding:16px max(20px,calc((100% - 1200px)/2));display:flex;align-items:center;justify-content:space-between;gap:16px}.brand{font-weight:850;letter-spacing:.08em;font-size:14px}.top a{color:#fff;text-decoration:none;border:1px solid #ffffff55;border-radius:30px;padding:8px 14px;font-size:13px}
.wrap{max-width:1200px;margin:auto;padding:34px 20px 60px}.intro{display:flex;justify-content:space-between;align-items:end;gap:18px;margin-bottom:26px}.eyebrow{font-size:11px;font-weight:800;letter-spacing:.16em;color:#92724f;text-transform:uppercase}.intro h1{font-size:clamp(27px,4vw,39px);line-height:1.12;margin:7px 0}.intro p{color:#716b64;margin:8px 0 0}.cart-link{white-space:nowrap;text-decoration:none;background:#29231f;color:#fff;padding:11px 16px;border-radius:8px;font-weight:700;font-size:13px}
.notice{padding:12px 15px;border-radius:9px;margin:0 0 18px;background:#e8f4eb;color:#205b32}.notice.error{background:#fff0ed;color:#9b3025}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,265px),1fr));gap:22px}.item{background:#fff;border:1px solid #e9e4dc;border-radius:15px;overflow:hidden;display:flex;flex-direction:column;min-width:0;box-shadow:0 4px 16px #251b1008}.photo{background:#eee9e1;aspect-ratio:1/1;overflow:hidden}.photo img{display:block;width:100%;height:100%;object-fit:cover;transition:transform .35s}.item:hover .photo img{transform:scale(1.025)}.info{padding:17px;display:flex;flex:1;flex-direction:column}.category{align-self:flex-start;background:#f2eee8;color:#796348;border-radius:30px;padding:4px 9px;font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}.item h2{font-size:18px;line-height:1.3;margin:10px 0 7px}.desc{font-size:13px;color:#746e67;line-height:1.55;margin:0 0 12px;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}.price-row{display:flex;align-items:baseline;gap:6px;margin:4px 0 14px}.price{font-size:22px;font-weight:850;letter-spacing:-.03em}.buy-form{margin-top:auto;border-top:1px solid #eee9e2;padding-top:14px}.buy-form label{display:block;font-size:12px;font-weight:750;margin-bottom:7px}.buy-form select,.buy-form input{font:inherit;border:1px solid #d9d2c8;border-radius:8px;background:#fff;padding:11px;width:100%;min-width:0;color:#28231f}.buy-form select{margin-bottom:10px}.buy-actions{display:grid;grid-template-columns:76px 1fr;gap:9px}.buy-actions input{height:43px}.buy-actions button{border:0;border-radius:8px;background:#29231f;color:#fff;font-weight:750;padding:10px 12px;cursor:pointer}.buy-actions button:hover{background:#574331}.buy-actions button:disabled{opacity:.45;cursor:not-allowed}.details{margin:0 0 14px;font-size:12px;color:#6f685f}.details summary{cursor:pointer;font-weight:700;color:#5b5044}.details p{white-space:pre-line;line-height:1.55}.empty{background:#fff;border:1px solid #e9e4dc;padding:28px;border-radius:13px;color:#665f57}
@media(max-width:600px){.top{padding:13px 16px}.brand{font-size:12px}.wrap{padding:25px 14px 42px}.intro{display:block}.cart-link{display:inline-block;margin-top:15px}.grid{gap:15px;grid-template-columns:repeat(2,minmax(0,1fr))}.info{padding:12px}.item h2{font-size:15px}.desc{font-size:12px;-webkit-line-clamp:2}.price{font-size:19px}.buy-actions{grid-template-columns:62px 1fr;gap:6px}.buy-actions button{font-size:12px;padding:9px 6px}.buy-form select,.buy-form input{font-size:12px;padding:9px 7px}.photo{aspect-ratio:1/1}}
@media(max-width:370px){.grid{grid-template-columns:1fr}}
</style></head><body>
<header class="top"><div class="brand">FASHION BAAZ <span style="color:#d5b68b">· CUSTOM PRINT</span></div><a href="<?=fb_base()?>">← All Store</a></header>
<main class="wrap"><section class="intro"><div><div class="eyebrow">Made for your everyday</div><h1>Print-on-Demand Collection</h1><p>Made to order designs, printed after your order is confirmed.</p></div><a class="cart-link" href="<?=fb_base('pod/cart.php')?>">View POD Cart →</a></section>
<?php if($error||$notice):?><div class="notice <?=$error?'error':''?>"><?=fb_e($error?:$notice)?></div><?php endif;?>
<?php if(!$products):?><div class="empty">Our custom-print collection is being prepared. Existing Surplus and Mangal Bazaar products remain available in the <a href="<?=fb_base()?>">main store</a>.</div>
<?php else:?><section class="grid" aria-label="Custom print products">
<?php foreach($products as $p):$vv=json_decode((string)$p['variants_json'],true);$enabled=array_values(array_filter(is_array($vv)?$vv:[],fn($v)=>!empty($v['is_enabled'])&&!empty($v['id'])));$desc=trim((string)$p['description']);?>
<article class="item"><?php if($p['image_url']):?><div class="photo"><img loading="lazy" src="<?=fb_e($p['image_url'])?>" alt="<?=fb_e($p['title'])?>"></div><?php endif;?>
<div class="info"><?php if($p['category']):?><span class="category"><?=fb_e($p['category'])?></span><?php endif;?>
<h2><?=fb_e($p['title'])?></h2><?php if($desc):?><p class="desc"><?=fb_e($desc)?></p><details class="details"><summary>Product details & care</summary><p><?=fb_e($desc)?></p></details><?php endif;?>
<div class="price-row"><span class="price"><?=fb_e($p['currency'])?> <?=number_format((float)$p['retail_price'],2)?></span></div>
<form class="buy-form" method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>">
<label for="variant-<?=(int)$p['id']?>">Select size / colour</label><select id="variant-<?=(int)$p['id']?>" name="variant_id" required><option value="" selected disabled>Choose an available option</option>
<?php foreach($enabled as $v):?><option value="<?=fb_e($v['id'])?>"><?=fb_e((string)($v['title']??'Variant'))?></option><?php endforeach;?></select>
<div class="buy-actions"><input type="number" name="qty" min="1" max="5" value="1" aria-label="Quantity"><button name="add_pod" value="1" <?=!$enabled?'disabled':''?>>Add to cart</button></div><?php if(!$enabled):?><small style="display:block;color:#a33;margin-top:8px">No options currently available.</small><?php endif;?></form></div></article><?php endforeach;?></section><?php endif;?></main></body></html>
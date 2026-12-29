<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
$user=bk_require_login();
require_once __DIR__.'/includes/pass.php';
$db=bk_db();bk_tools_pass_schema($db);
$uid=(int)$user['id'];
$items=[];
$st=$db->prepare("SELECT a.tool_slug,a.plan_term,a.status,a.starts_at,a.expires_at,a.source,
 c.tool_name,c.tool_url,c.category,
 (SELECT o.gateway_payment_id FROM bk_tools_pass_orders o WHERE o.user_id=a.user_id AND o.tool_slug=a.tool_slug AND o.status='paid' ORDER BY o.id DESC LIMIT 1) AS payment_id
 FROM bk_tool_access a
 LEFT JOIN bk_tools_catalog c ON c.tool_slug=a.tool_slug
 WHERE a.user_id=? ORDER BY a.created_at DESC");
if($st){$st->bind_param('i',$uid);$st->execute();$rs=$st->get_result();while($row=$rs->fetch_assoc())$items[]=$row;$st->close();}
$orders=[];
$os=$db->prepare("SELECT tool_slug,plan_term,amount_paise,status,gateway_mode,gateway_order_id,gateway_payment_id,receipt,created_at,paid_at FROM bk_tools_pass_orders WHERE user_id=? AND tool_slug<>'' ORDER BY id DESC LIMIT 100");
if($os){$os->bind_param('i',$uid);$os->execute();$rs=$os->get_result();while($row=$rs->fetch_assoc())$orders[]=$row;$os->close();}
$activeCount=0;foreach($items as $item){if($item['status']==='active' && (!$item['expires_at'] || strtotime($item['expires_at'])>time()))$activeCount++;}
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$money=static fn($v)=>'₹'.number_format(((int)$v)/100,2);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My Paid Tools | BillKendra</title><style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f6f8fc}*{box-sizing:border-box}body{margin:0}.wrap{max-width:1050px;margin:auto;padding:28px 18px 55px}.top{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}.brand{font-size:20px;font-weight:850}.brand span{color:#5368df}.links{display:flex;gap:10px;flex-wrap:wrap}.links a,.open{color:#4d5ed0;text-decoration:none;font-weight:700;font-size:13px}.hero{margin:32px 0 22px;background:linear-gradient(120deg,#202b49,#465bd0);color:#fff;border-radius:20px;padding:25px}.hero small{opacity:.8;font-weight:800;letter-spacing:1px;text-transform:uppercase}.hero h1{font-size:32px;margin:8px 0}.hero p{margin:0;opacity:.85}.stats{display:flex;gap:10px;margin-top:18px}.stat{background:#ffffff20;border:1px solid #ffffff2c;padding:10px 14px;border-radius:12px;font-weight:750}.section{margin-top:28px}.section h2{font-size:19px;margin:0 0 13px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.card{background:#fff;border:1px solid #e6eaf2;border-radius:15px;padding:18px}.card h3{margin:0 0 7px;font-size:16px}.muted{color:#778196;font-size:13px}.meta{display:flex;gap:7px;flex-wrap:wrap;margin:12px 0}.pill{font-size:11px;padding:5px 9px;border-radius:20px;background:#edf0ff;color:#4d5ed0;font-weight:800}.pill.ok{background:#e7f8ef;color:#087443}.pill.expired{background:#fff0e8;color:#9a4b22}.open{display:inline-block;margin-top:5px;padding:9px 12px;border-radius:9px;background:#eef0ff}.tablewrap{overflow:auto;background:#fff;border:1px solid #e6eaf2;border-radius:14px}table{width:100%;border-collapse:collapse;min-width:700px}th,td{text-align:left;padding:12px 14px;border-bottom:1px solid #edf0f4;font-size:13px}th{color:#687287;background:#fafbfe}.empty{background:#fff;border:1px dashed #d8deea;border-radius:15px;padding:26px;color:#778196;text-align:center}.empty a{color:#5368df;font-weight:800;text-decoration:none}@media(max-width:650px){.grid{grid-template-columns:1fr}.hero h1{font-size:26px}.wrap{padding:20px 14px}}
</style></head><body><main class="wrap">
<header class="top"><div class="brand">Bill<span>Kendra</span> / My Tools</div><nav class="links"><a href="/tools/">Tools Center</a><a href="/dashboard.php">Billing Dashboard</a></nav></header>
<section class="hero"><small>Your account</small><h1>My Paid Tools</h1><p>All tools purchased with this BillKendra account, their validity and payment history.</p>
<div style="margin-top:17px;padding:13px 15px;border:1px solid #ffffff35;background:#ffffff14;border-radius:12px">
<div style="font-size:11px;opacity:.8;font-weight:800;letter-spacing:.7px;text-transform:uppercase">Logged-in BillKendra Account</div>
<div style="font-size:16px;font-weight:800;margin-top:5px"><?= $e($user['name']??'') ?></div>
<div style="font-size:14px;opacity:.95;margin-top:2px"><?= $e($user['email']??'') ?></div>
<div style="font-size:12px;opacity:.8;margin-top:6px">This same account is used for BillKendra Tools and Billing.</div>
</div><div class="stats"><div class="stat"><?=count($items)?> purchased tools</div><div class="stat"><?=$activeCount?> active</div></div></section>
<section class="section"><h2>My Tool Access</h2>
<?php if(!$items):?><div class="empty">You have not purchased any paid tools yet.<br><br><a href="/tools/">Explore Tools Center →</a></div><?php else:?><div class="grid"><?php foreach($items as $item):$isActive=$item['status']==='active'&&(!$item['expires_at']||strtotime($item['expires_at'])>time());$toolName=(string)($item['tool_name']?:ucwords(str_replace('-',' ',$item['tool_slug'])));$toolUrl=(string)($item['tool_url']?:('/tools/'.$item['tool_slug'].'/'));?><article class="card"><h3><?=$e($toolName)?></h3><div class="muted"><?=$e($item['category']??'BillKendra Tool')?> · <?=$e(ucwords(str_replace('_',' ',$item['plan_term'])))?></div><div class="meta"><span class="pill <?=$isActive?'ok':'expired'?>"><?=$isActive?'ACTIVE':'EXPIRED / INACTIVE'?></span><span class="pill"><?=$e(strtoupper((string)$item['source']))?></span></div><div class="muted">Valid from: <?=$e($item['starts_at'])?></div><div class="muted">Expires: <?=$e($item['expires_at']?:'No expiry')?></div><?php if($isActive):?><a class="open" href="<?=$e($toolUrl)?>">Open Tool →</a><?php else:?><a class="open" href="/tools/">Renew / View Plans →</a><?php endif;?></article><?php endforeach;?></div><?php endif;?></section>
<section class="section"><h2>Payment &amp; Order History</h2><?php if(!$orders):?><div class="empty">No paid-tool orders found.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Receipt</th><th>Tool</th><th>Plan</th><th>Amount</th><th>Mode</th><th>Status</th><th>Payment ID</th><th>Date</th></tr></thead><tbody><?php foreach($orders as $o):?><tr><td><?=$e($o['receipt'])?></td><td><?=$e($o['tool_slug'])?></td><td><?=$e($o['plan_term'])?></td><td><?=$e($money($o['amount_paise']))?></td><td><?=$e(strtoupper((string)($o['gateway_mode']??'unknown')))?></td><td><?=$e(strtoupper($o['status']))?></td><td><?=$e($o['gateway_payment_id']?:'—')?></td><td><?=$e($o['paid_at']?:$o['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
</main></body></html>
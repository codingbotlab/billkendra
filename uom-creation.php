<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$businesses[]=$r;$q->close();if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$valid=false;foreach($businesses as $b)if((int)$b['id']===$businessId)$valid=true;if(!$valid)$businessId=(int)$businesses[0]['id'];$_SESSION['bk_business_id']=$businessId;
$db->query("CREATE TABLE IF NOT EXISTS bk_uom_master(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,uom_type VARCHAR(30) NOT NULL DEFAULT 'Simple',formal_name VARCHAR(180) NOT NULL,short_name VARCHAR(60) NOT NULL,unit_quantity_code VARCHAR(30) NOT NULL DEFAULT '',decimal_places TINYINT UNSIGNED NOT NULL DEFAULT 0,transaction_quantity DECIMAL(14,4) NOT NULL DEFAULT 1,is_default TINYINT(1) NOT NULL DEFAULT 0,is_active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,UNIQUE KEY uq_uom_formal(user_id,business_id,formal_name),KEY idx_uom_short(user_id,business_id,short_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$error='';$notice='';$id=(int)($_REQUEST['edit']??$_POST['id']??0);$editing=null;
if($id){$st=$db->prepare('SELECT * FROM bk_uom_master WHERE id=? AND user_id=? AND business_id=?');$st->bind_param('iii',$id,$uid,$businessId);$st->execute();$editing=$st->get_result()->fetch_assoc();$st->close();}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_uom'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
 $type=trim((string)($_POST['uom_type']??'Simple'));$formal=trim((string)($_POST['formal_name']??''));$short=trim((string)($_POST['short_name']??''));$code=trim((string)($_POST['unit_quantity_code']??''));$decimal=max(0,min(6,(int)($_POST['decimal_places']??0)));$qty=(float)($_POST['transaction_quantity']??0);$default=isset($_POST['is_default'])?1:0;$id=(int)($_POST['id']??0);
 if(!in_array($type,['Simple','Compound'],true))$error='Select a valid UOM Type.';
 elseif($formal==='')$error='Formal Name is required.';
 elseif($short==='')$error='Short Name is required.';
 elseif($qty<=0)$error='Transaction Quantity must be greater than zero.';
 else{try{$db->begin_transaction();if($default){$z=$db->prepare('UPDATE bk_uom_master SET is_default=0 WHERE user_id=? AND business_id=?');$z->bind_param('ii',$uid,$businessId);$z->execute();$z->close();}
 if($id){$st=$db->prepare('UPDATE bk_uom_master SET uom_type=?,formal_name=?,short_name=?,unit_quantity_code=?,decimal_places=?,transaction_quantity=?,is_default=?,updated_at=NOW() WHERE id=? AND user_id=? AND business_id=?');$st->bind_param('ssssidiiii',$type,$formal,$short,$code,$decimal,$qty,$default,$id,$uid,$businessId);}
 else{$st=$db->prepare('INSERT INTO bk_uom_master(user_id,business_id,uom_type,formal_name,short_name,unit_quantity_code,decimal_places,transaction_quantity,is_default) VALUES(?,?,?,?,?,?,?,?,?)');$st->bind_param('iissssidi',$uid,$businessId,$type,$formal,$short,$code,$decimal,$qty,$default);}
 if(!$st->execute())throw new RuntimeException('Save failed');$st->close();$db->commit();if(isset($_POST['save_close']))bk_redirect('/master-catalogue.php?type=uom&business_id='.$businessId);bk_redirect('/uom-creation.php?business_id='.$businessId.'&saved=1');
 }catch(Throwable $e){$db->rollback();$error='UOM save nahi hua. Formal Name duplicate ho sakta hai.';}}
}
if(isset($_GET['saved']))$notice='UOM saved successfully.';
if(isset($_POST['delete_uom'])){$did=(int)$_POST['id'];$st=$db->prepare('DELETE FROM bk_uom_master WHERE id=? AND user_id=? AND business_id=?');$st->bind_param('iii',$did,$uid,$businessId);$st->execute();$st->close();bk_redirect('/uom-creation.php?business_id='.$businessId);}
$rows=[];$st=$db->prepare('SELECT * FROM bk_uom_master WHERE user_id=? AND business_id=? ORDER BY formal_name');$st->bind_param('ii',$uid,$businessId);$st->execute();$rs=$st->get_result();while($r=$rs->fetch_assoc())$rows[]=$r;$st->close();
$v=fn($k,$d='')=>bk_e((string)($_POST[$k]??$editing[$k]??$d));$csrf=bk_e(bk_csrf_token());
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>UOM Creation | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}
body{margin:0;background:#808080;font:12px Tahoma,Arial,sans-serif;color:#111}
.uom-window{position:fixed;left:92px;top:125px;width:446px;height:383px;min-width:390px;min-height:340px;background:#c1daf9;border:1px solid #397db7;box-shadow:1px 2px 5px #3338;z-index:1000;display:flex;flex-direction:column}
.uom-title{height:42px;flex:none;background:linear-gradient(#8ac9f7,#1769b4);color:#fff;font:20px Tahoma,Arial,sans-serif;padding:8px 6px;display:flex;justify-content:space-between;align-items:center;cursor:move;user-select:none}
.uom-winbtns{display:flex;gap:3px}
.uom-winbtns button{width:22px;height:21px;padding:0;background:#e7f2fc;border:1px solid #fff;color:#174c75;cursor:pointer}
.uom-form{display:flex;flex:1;min-height:0;flex-direction:column}
.uom-content{display:flex;flex:1;min-height:0;padding:5px 5px 3px}
.uom-fields{width:78%;min-width:0;padding:5px 4px;display:flex;flex-direction:column}
.uom-side{width:22%;flex:none;border-left:1px solid #91b6dc;padding:0 3px}
.uom-field{display:grid;grid-template-columns:120px minmax(0,1fr);align-items:center;min-height:31px;gap:4px}
.uom-field label{white-space:nowrap;font:12px Tahoma,Arial,sans-serif}
.uom-field input,.uom-field select{height:21px;width:100%;min-width:0;border:1px solid #8eb7e0;border-radius:0;background:#fff;padding:1px 3px;font:12px Tahoma,Arial,sans-serif;color:#111}
.uom-field input.num{text-align:right}
.uom-check{display:flex;align-items:center;gap:3px;margin-top:auto;padding:2px 0 1px;white-space:nowrap;font:11px Tahoma,Arial,sans-serif}
.uom-check input{margin:0}
.uom-edit{width:100%;height:54px;background:linear-gradient(#fff,#c7e0f5);border:1px solid #8eb4d8;border-radius:0;color:#164c7a;cursor:pointer;font:12px Tahoma,Arial,sans-serif}
.uom-edit i{display:block;font-size:25px;color:#36a94a}
.uom-footer{height:60px;flex:none;border-top:1px solid #91b7dc;display:flex;justify-content:center;align-items:center;gap:6px}
.uom-action{height:53px;min-width:77px;padding:2px 5px;background:linear-gradient(#fff,#c7e0f5);border:1px solid #8eb4d8;border-radius:0;color:#123f68;font:11px Tahoma,Arial,sans-serif;cursor:pointer}
.uom-action i{display:block;font-size:24px}
.uom-status{height:23px;flex:none;background:linear-gradient(#83bce8,#2673b7);color:#fff;padding:4px 6px;font:11px Tahoma,Arial,sans-serif}
.uom-status span{float:right}
.uom-list{display:none;position:absolute;left:455px;top:0;width:360px;max-height:340px;overflow:auto;background:#fff;border:1px solid #477fa5;padding:8px;box-shadow:0 2px 8px #3335}
.uom-list.show{display:block}
.uom-list table{width:100%;border-collapse:collapse}
.uom-list td,.uom-list th{border:1px solid #b8cfe5;padding:5px;text-align:left}
.uom-list th{background:#d7e9f8}
.uom-resize{position:absolute;touch-action:none;z-index:4}
.uom-resize.n,.uom-resize.s{left:7px;right:7px;height:7px;cursor:ns-resize}
.uom-resize.n{top:-3px}.uom-resize.s{bottom:-3px}
.uom-resize.e,.uom-resize.w{top:7px;bottom:7px;width:7px;cursor:ew-resize}
.uom-resize.e{right:-3px}.uom-resize.w{left:-3px}
.uom-resize.nw,.uom-resize.ne,.uom-resize.sw,.uom-resize.se{width:12px;height:12px}
.uom-resize.nw{left:-3px;top:-3px;cursor:nwse-resize}
.uom-resize.ne{right:-3px;top:-3px;cursor:nesw-resize}
.uom-resize.sw{left:-3px;bottom:-3px;cursor:nesw-resize}
.uom-resize.se{right:-3px;bottom:-3px;cursor:nwse-resize}
.uom-window.uom-max{left:0!important;top:0!important;width:100vw!important;height:100vh!important;min-width:0;min-height:0}
.uom-window.uom-min{height:42px!important;min-height:42px!important}
.uom-window.uom-min .uom-form,.uom-window.uom-min .uom-status,.uom-window.uom-min .uom-resize{display:none}
@media(max-width:600px){.uom-window{left:0;top:0;width:100vw;height:100dvh;min-width:0;min-height:0}.uom-resize{display:none}.uom-list{left:4px;top:48px;width:calc(100% - 8px)}}
</style></head><body><?php require __DIR__.'/includes/main-nav.php';?><section class="uom-window" id="uomWindow"><header class="uom-title" id="uomTitle"><span>UOM Creation</span><div class="uom-winbtns"><button type="button" id="min">−</button><button type="button" id="max">□</button><button type="button" id="close">×</button></div></header><form method="post" id="uomForm" class="uom-form"><input type="hidden" name="csrf_token" value="<?=$csrf?>"><input type="hidden" name="save_uom" value="1"><input type="hidden" name="id" value="<?=$v('id','0')?>"><div class="uom-content"><div class="uom-fields"><div class="uom-field"><label>UOM Type</label><select name="uom_type"><option <?=$v('uom_type','Simple')==='Simple'?'selected':''?>>Simple</option><option <?=$v('uom_type')==='Compound'?'selected':''?>>Compound</option></select></div><div class="uom-field"><label>Formal Name</label><input name="formal_name" value="<?=$v('formal_name')?>"></div><div class="uom-field"><label>Short Name</label><input name="short_name" value="<?=$v('short_name')?>"></div><div class="uom-field"><label>Unit Quantity Code</label><select name="unit_quantity_code"><option value=""></option><?php foreach(['BAG','BAL','BDL','BOX','BTL','CAN','CMS','CTN','DOZ','DRM','GMS','KGS','LTR','MTR','NOS','PAC','PCS','PRS','QTL','ROL','SET','SQF','SQM','TON','UNT'] as $c):?><option value="<?=$c?>" <?=$v('unit_quantity_code')===$c?'selected':''?>><?=$c?></option><?php endforeach;?></select></div><div class="uom-field"><label>Decimal Places</label><input class="num" type="number" min="0" max="6" name="decimal_places" value="<?=$v('decimal_places','0')?>"></div><div class="uom-field"><label>Transaction Quantity</label><input type="number" min="0.0001" step="0.0001" name="transaction_quantity" value="<?=$v('transaction_quantity','1')?>"></div><label class="uom-check"><input type="checkbox" name="is_default" value="1" <?=$v('is_default')==='1'?'checked':''?>> Set as Default UOM</label></div><aside class="uom-side"><button class="uom-edit" type="button" id="edit"><i class="bi bi-pencil-fill"></i>Edit</button></aside><div class="uom-list" id="list"><strong>Select UOM to Edit</strong><table><thead><tr><th>Formal Name</th><th>Short Name</th><th></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=bk_e($r['formal_name'])?></td><td><?=bk_e($r['short_name'])?></td><td><a href="/uom-creation.php?business_id=<?=$businessId?>&edit=<?=(int)$r['id']?>">Edit</a></td></tr><?php endforeach;?></tbody></table></div></div><footer class="uom-footer"><button class="uom-action" type="submit"><i class="bi bi-floppy"></i>Save [F10]</button><button class="uom-action" type="submit" form="uomForm" name="save_close" value="1"><i class="bi bi-floppy-fill"></i>Save and Close</button><button class="uom-action" type="button" id="exit"><i class="bi bi-door-open-fill"></i>Exit</button></footer></form><div class="uom-status">Status <span><?=count($rows)?> UOM</span></div><?php foreach(['n','s','e','w','nw','ne','sw','se'] as $edge):?><div class="uom-resize <?=$edge?>" data-edge="<?=$edge?>"></div><?php endforeach;?></section><script>
const w=document.getElementById('uomWindow'),t=document.getElementById('uomTitle');let drag=null,rs=null;const desktop=()=>innerWidth>600;t.addEventListener('pointerdown',e=>{if(!desktop()||e.target.closest('button')||w.classList.contains('uom-max'))return;let r=w.getBoundingClientRect();drag={x:e.clientX-r.left,y:e.clientY-r.top};t.setPointerCapture(e.pointerId)});t.addEventListener('pointermove',e=>{if(!drag)return;w.style.left=Math.max(0,Math.min(innerWidth-120,e.clientX-drag.x))+'px';w.style.top=Math.max(0,Math.min(innerHeight-80,e.clientY-drag.y))+'px'});t.addEventListener('pointerup',()=>drag=null);document.querySelectorAll('.uom-resize').forEach(h=>{h.addEventListener('pointerdown',e=>{if(!desktop()||w.classList.contains('uom-max'))return;let r=w.getBoundingClientRect();rs={edge:h.dataset.edge,x:e.clientX,y:e.clientY,l:r.left,top:r.top,width:r.width,height:r.height};h.setPointerCapture(e.pointerId)});h.addEventListener('pointermove',e=>{if(!rs)return;let dx=e.clientX-rs.x,dy=e.clientY-rs.y,l=rs.l,top=rs.top,width=rs.width,height=rs.height,edge=rs.edge;if(edge.includes('e'))width+=dx;if(edge.includes('s'))height+=dy;if(edge.includes('w')){l+=dx;width-=dx}if(edge.includes('n')){top+=dy;height-=dy}if(width>=390&&height>=340){w.style.left=l+'px';w.style.top=top+'px';w.style.width=width+'px';w.style.height=height+'px'}});h.addEventListener('pointerup',()=>rs=null);h.addEventListener('pointercancel',()=>rs=null)});document.getElementById('max').onclick=()=>{w.classList.toggle('uom-max')};document.getElementById('min').onclick=()=>w.classList.toggle('uom-min');const goBack=()=>location.href='/master-catalogue.php?type=uom&business_id=<?=$businessId?>';document.getElementById('close').onclick=goBack;document.getElementById('exit').onclick=goBack;document.getElementById('edit').onclick=()=>document.getElementById('list').classList.toggle('show');document.addEventListener('keydown',e=>{if(e.key==='F10'){e.preventDefault();document.getElementById('uomForm').requestSubmit()}});
</script></body></html>
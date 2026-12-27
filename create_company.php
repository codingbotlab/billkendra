<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);

$columns = [
 'print_name'=>"VARCHAR(180) DEFAULT NULL",
 'trade_name'=>"VARCHAR(180) DEFAULT NULL",
 'service_tax_no'=>"VARCHAR(60) DEFAULT NULL",
 'cin_no'=>"VARCHAR(60) DEFAULT NULL",
 'tin_no'=>"VARCHAR(60) DEFAULT NULL",
 'bank_name'=>"VARCHAR(150) DEFAULT NULL",
 'bank_branch_name'=>"VARCHAR(150) DEFAULT NULL",
 'ifs_code'=>"VARCHAR(30) DEFAULT NULL",
 'account_name'=>"VARCHAR(150) DEFAULT NULL",
 'account_no'=>"VARCHAR(80) DEFAULT NULL",
 'account_type'=>"VARCHAR(50) DEFAULT NULL",
 'sync_id'=>"VARCHAR(80) DEFAULT NULL",
 'area'=>"VARCHAR(120) DEFAULT NULL",
 'pin_code'=>"VARCHAR(12) DEFAULT NULL",
 'country'=>"VARCHAR(80) DEFAULT 'India'",
 'state'=>"VARCHAR(100) DEFAULT NULL",
 'city'=>"VARCHAR(100) DEFAULT NULL",
 'mobile'=>"VARCHAR(25) DEFAULT NULL",
 'website'=>"VARCHAR(190) DEFAULT NULL",
 'pan'=>"VARCHAR(20) DEFAULT NULL",
 'dealer_type'=>"VARCHAR(80) DEFAULT NULL",
 'effective_date'=>"DATE DEFAULT NULL",
 'financial_year_from'=>"DATE DEFAULT NULL",
 'books_beginning_from'=>"DATE DEFAULT NULL",
 'segments'=>"TEXT DEFAULT NULL"
];
foreach($columns as $name=>$definition){
 $check=$db->query("SHOW COLUMNS FROM bk_businesses LIKE '".$db->real_escape_string($name)."'");
 if($check && $check->num_rows===0) $db->query("ALTER TABLE bk_businesses ADD COLUMN `".$name."` ".$definition);
}
$indianStates=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$mode=(string)($_GET['mode']??'create'); if(!in_array($mode,['create','alter','delete'],true))$mode='create';
$id=(int)($_GET['id']??0); $record=null;
if($mode!=='create'){if($id<1){header('Location: /businesses.php?mode='.($mode==='delete'?'delete':'alter'),true,303);exit;}$q=$db->prepare('SELECT * FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');$q->bind_param('ii',$id,$uid);$q->execute();$record=$q->get_result()->fetch_assoc();$q->close();if(!$record){header('Location: /businesses.php?mode='.($mode==='delete'?'delete':'alter'),true,303);exit;}}
$error=''; $old=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:($record??[]);
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $v=[];
 foreach(array_keys($columns) as $key) $v[$key]=trim((string)($_POST[$key]??''));
 foreach(['effective_date','financial_year_from','books_beginning_from'] as $dateKey){if($v[$dateKey]==='')$v[$dateKey]=null;}
 $name=trim((string)($_POST['business_name']??''));
 $phone=trim((string)($_POST['phone']??'')); $email=trim((string)($_POST['email']??''));
 $gstin=strtoupper(trim((string)($_POST['gstin']??'')));
 $address=trim((string)($_POST['address']??''));
 if($name==='') $error='Company Name is required.';
 elseif($v['state']==='') $error='State is required.';
 elseif($v['dealer_type']==='') $error='Dealer Type is required.';
 elseif(!in_array($v['state'],$indianStates,true)) $error='Select a valid Indian state or union territory.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif($v['ifs_code']!==''&&!preg_match('/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/',$v['ifs_code'])) $error='Enter a valid IFSC code.';
 elseif($mode==='create' && !bk_subscription_limit_status($db,$uid,'branches')['allowed']) $error='Your current plan has reached its business/branch limit.';
 else{

  $type=$v['dealer_type']!==''?$v['dealer_type']:'Other';
  if($mode==='alter' && $record){
   $fields=['business_name','business_type','phone','email','gstin','address',...array_keys($columns)];
   $values=[$name,$type,$phone,$email,$gstin,$address,...array_values($v)];
   $sets=implode(',',array_map(fn($x)=>$x.'=?',$fields));
   $stmt=$db->prepare('UPDATE bk_businesses SET '.$sets.' WHERE id=? AND user_id=?');
   if(!$stmt){$error='Company could not be updated.';}
   else{$types=str_repeat('s',count($values)).'ii';$values[]=$id;$values[]=$uid;$bind=[$types];foreach($values as &$value)$bind[]=&$value;unset($value);call_user_func_array([$stmt,'bind_param'],$bind);if($stmt->execute()){$stmt->close();header('Location: /workspace.php?saved=1',true,303);exit;}$stmt->close();$error='Company could not be updated. Check the details.';}
  }else{
   $fields=['user_id','business_name','business_type','phone','email','gstin','address',...array_keys($columns)];
   $values=[$uid,$name,$type,$phone,$email,$gstin,$address,...array_values($v)];
   $types='issssss'.str_repeat('s',count($columns));
   $sql='INSERT INTO bk_businesses ('.implode(',',array_map(fn($x)=>$x,$fields)).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')';
   $stmt=$db->prepare($sql);
   if(!$stmt){$error='Company could not be created. Please try again.';}
   else{$bind=[$types];foreach($values as &$value)$bind[]=&$value;unset($value);call_user_func_array([$stmt,'bind_param'],$bind);if($stmt->execute()){$newId=(int)$db->insert_id;$stmt->close();$branchName=$name.' - Main Branch';$br=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address,state) VALUES (?,?,?,?,?,?,?,?)');if($br){$br->bind_param('iissssss',$uid,$newId,$branchName,$phone,$email,$gstin,$address,$v['state']);$br->execute();$br->close();}header('Location: /workspace.php?saved=1',true,303);exit;}$stmt->close();$error='Company could not be saved. Check the details and try again.';}
  }
 }
}
function field(string $label,string $name,string $type='text',string $extra=''): void {
 global $old;
 $value=(string)($old[$name]??($name==='country'?'India':''));
 echo '<label class="field"><span>'.bk_e($label).'</span>';
 if($type==='textarea') echo '<textarea name="'.bk_e($name).'" '.$extra.'>'.bk_e($value).'</textarea>';
 else echo '<input type="'.bk_e($type).'" name="'.bk_e($name).'" value="'.bk_e($value).'" '.$extra.'>';
 echo '</label>';
}
$indianStates=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$segments=['Readymade Garments','Footwear','Electricals and Electronics','Mobile Phones','Opticals','Home and Furniture','Mattress','Books and Stationery','Grocery','General Store','Hardware','Jewellery','Cosmetics','Other'];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $mode==='alter'?'Alter Company':($mode==='delete'?'Delete Company':'Create Company') ?> | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}html,body{margin:0;min-height:100%;background:#888;color:#152c3a;font:13px Tahoma,"Segoe UI",Arial,sans-serif}
.page{padding:22px;min-height:calc(100vh - 100px)}.window{position:fixed;z-index:800;left:50%;top:88px;transform:translateX(-50%);width:min(1120px,calc(100vw - 32px));height:min(720px,calc(100dvh - 112px));min-width:min(520px,calc(100vw - 16px));min-height:420px;max-width:calc(100vw - 16px);max-height:calc(100dvh - 100px);margin:0;background:#d9eafa;border:1px solid #6d9fca;border-radius:5px;box-shadow:0 8px 28px #193b5535;overflow:auto;resize:both}.caption{cursor:move;user-select:none;touch-action:none}
.caption{height:43px;padding:10px 14px;color:#fff;font-size:19px;background:linear-gradient(#83c9f5,#1767b6);border-bottom:1px solid #14599d;display:flex;align-items:center;justify-content:space-between}
.body{display:grid;grid-template-columns:minmax(0,1fr) 1px minmax(0,.88fr);gap:12px;padding:12px;background:#c6def8}.body.advance-hidden{grid-template-columns:minmax(0,1fr)}.body.advance-hidden .separator,.body.advance-hidden .right{display:none}.advance-toolbar{display:flex;justify-content:flex-end;padding:7px 12px;background:#d7e9fa;border-bottom:1px solid #9bbbd8}.advance-toggle{border:1px solid #7fa6c5;border-radius:3px;background:linear-gradient(#fff,#c5ddf2);padding:7px 13px;color:#173b5b;font-weight:700;cursor:pointer}.advance-toggle:hover{background:#e8f4ff}
.left,.right{min-width:0}.separator{background:#8caeca}.section{border:1px solid #9bbbd8;background:#c6def8;padding:10px;margin-bottom:9px}
.fields{display:grid;grid-template-columns:1fr 1fr;gap:7px 10px}.field{display:grid;grid-template-columns:116px minmax(0,1fr);align-items:center;gap:6px;color:#213c51}.field span{font-size:12px}.field input,.field select,.field textarea{width:100%;height:27px;min-width:0;padding:3px 6px;background:#fff;border:1px solid #9ab8d0;border-radius:2px;color:#111;font:12px Tahoma,Arial}.field textarea{height:55px;resize:vertical}.wide{grid-column:1/-1}.wide .field{grid-template-columns:116px minmax(0,1fr)}.section-title{font-weight:700;margin:0 0 8px;color:#183c5d}.segments{height:178px;overflow:auto;border:1px solid #9bbbd8;background:#fff;padding:5px;display:grid;grid-template-columns:1fr 1fr;gap:5px}.segments label{display:flex;gap:6px;align-items:center;font-size:12px}.segments input{margin:0}.actions{display:flex;justify-content:flex-end;gap:10px;padding:10px 14px;background:#d7e9fa;border-top:1px solid #9bbbd8}.btn{min-width:105px;height:42px;border:1px solid #7fa6c5;border-radius:3px;background:linear-gradient(#fff,#c5ddf2);color:#173b5b;font-weight:700;cursor:pointer}.btn:hover{background:#e8f4ff}.error{margin:10px;padding:10px;background:#fff0ed;border:1px solid #e0aaa2;color:#8b2d24}
@media(max-width:760px){.page{padding:8px}.window{left:0;top:56px;width:100vw;height:calc(100dvh - 56px);min-width:0;min-height:0;max-width:100vw;max-height:none;transform:none;border-radius:0;resize:none}.caption{cursor:default}.body{grid-template-columns:1fr;gap:8px}.separator{display:none}.fields{grid-template-columns:1fr}.field,.wide .field{grid-template-columns:105px minmax(0,1fr)}.segments{grid-template-columns:1fr 1fr}.actions{position:sticky;bottom:0}.btn{flex:1}}
</style></head><body><?php require __DIR__.'/includes/main-nav.php'; ?><main class="page"><form class="window" method="post" action="<?= $mode==='delete'?'/businesses.php':'' ?>"><div class="caption"><span><?= $mode==='alter'?'Alter Company':($mode==='delete'?'Delete Company':'Create Company') ?></span><a href="/workspace.php" style="color:white;text-decoration:none" aria-label="Close">×</a></div><?php if($error):?><div class="error"><?=bk_e($error)?></div><?php endif;?><?php $showAdvance=$_SERVER['REQUEST_METHOD']==='POST';?><div class="advance-toolbar"><button class="advance-toggle" type="button" id="advanceToggle" aria-expanded="<?=$showAdvance?'true':'false'?>"><i class="bi bi-sliders"></i> <span><?=$showAdvance?'Hide Advance':'Show Advance'?></span></button></div><div class="body <?=$showAdvance?'':'advance-hidden'?>" id="companyFormBody"><section class="left">
<div class="section"><div class="fields">
<?php field('Company Name *','business_name','text','required maxlength="180"');?>
<div class="wide"><?php field('Address','address','textarea','maxlength="255"');?></div>
<?php field('Area','area');?><?php field('Pin','pin_code','text','maxlength="12"');?>
<?php field('Country','country');?>
<div class="field"><span>State *</span><select name="state" required <?=$mode==='delete'?'disabled':'' ?>><option value="">Select State</option><?php foreach($indianStates as $stateName):?><option value="<?=bk_e($stateName)?>" <?=((string)($old['state']??'')===$stateName?'selected':'')?>><?=bk_e($stateName)?></option><?php endforeach;?></select></div>
<?php field('City','city');?>
<?php field('Phone','phone','tel','maxlength="25"');?><?php field('Mobile','mobile','tel','maxlength="25"');?>
<?php field('E-mail','email','email','maxlength="190"');?><?php field('Website','website','url','maxlength="190"');?>
</div></div>
<div class="section"><div class="fields">
<?php field('PAN','pan','text','maxlength="20"');?><?php field('GSTIN','gstin','text','maxlength="15"');?>
<div class="field"><span>Dealer Type *</span><select name="dealer_type" required <?=$mode==='delete'?'disabled':'' ?>><option value="">Select Dealer Type</option><?php foreach(['Retailer','Wholesaler','Distributor','Manufacturer','Service Provider','Other'] as $d):?><option value="<?=bk_e($d)?>" <?=((string)($old['dealer_type']??'')===$d?'selected':'')?>><?=bk_e($d)?></option><?php endforeach;?></select></div>
<?php field('Effective Date','effective_date','date');?><?php field('Financial Year from','financial_year_from','date');?><?php field('Books beginning from','books_beginning_from','date');?>
</div></div>
</section><div class="separator"></div><section class="right">
<div class="section"><div class="fields">
<?php field('Print Name','print_name');?><?php field('Trade Name','trade_name');?><?php field('Service Tax No.','service_tax_no');?><?php field('CIN No.','cin_no');?><?php field('TIN No.','tin_no');?><?php field('Bank Name','bank_name');?><?php field('Branch Name','bank_branch_name');?><?php field('IFS Code','ifs_code');?><?php field('Account Name','account_name');?><?php field('Account No.','account_no');?><?php field('Account Type','account_type');?><?php field('Sync Id','sync_id');?>
</div></div>
<div class="section"><div class="section-title">Segments</div><div class="segments"><?php $selected=array_filter(array_map('trim',explode(',',(string)($old['segments']??''))));foreach($segments as $seg):?><label><input type="checkbox" name="segment_list[]" value="<?=bk_e($seg)?>" <?=in_array($seg,$selected,true)?'checked':''?>> <?=bk_e($seg)?></label><?php endforeach;?></div><input type="hidden" name="segments" id="segmentsValue"></div>
</section></div><div class="actions"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><?php if($mode==='delete'): ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$id?>"><button class="btn" type="submit" onclick="return confirm('Delete this company? Linked records may prevent deletion.');"><i class="bi bi-trash3"></i> Delete Company</button><?php else: ?><input type="hidden" name="id" value="<?=$id?>"><button class="btn" type="submit"><i class="bi bi-save"></i> <?= $mode==='alter'?'Save Changes [F10]':'Save [F10]' ?></button><?php endif; ?><a class="btn" href="/workspace.php">Close</a></div></form></main>
<script><?php if($mode!=='delete'): ?>document.querySelector('form').addEventListener('submit',function(){document.getElementById('segmentsValue').value=[...document.querySelectorAll('input[name="segment_list[]"]:checked')].map(x=>x.value).join(', ')});<?php endif; ?><?php if($mode==='delete'): ?>document.querySelectorAll('form.window input,form.window select,form.window textarea').forEach(function(el){if(!['csrf_token','action','id'].includes(el.name))el.disabled=true;});<?php endif; ?>const bkWin=document.querySelector('.window');const bkBar=document.querySelector('.caption');let bkDrag=null;bkBar.addEventListener('pointerdown',function(e){if(e.target.closest('a,button'))return;if(window.matchMedia('(max-width:760px)').matches)return;const r=bkWin.getBoundingClientRect();bkDrag={x:e.clientX-r.left,y:e.clientY-r.top};bkBar.setPointerCapture(e.pointerId)});bkBar.addEventListener('pointermove',function(e){if(!bkDrag)return;bkWin.style.left=Math.max(0,Math.min(innerWidth-bkWin.offsetWidth,e.clientX-bkDrag.x))+'px';bkWin.style.top=Math.max(50,Math.min(innerHeight-90,e.clientY-bkDrag.y))+'px';bkWin.style.transform='none'});bkBar.addEventListener('pointerup',()=>bkDrag=null);bkBar.addEventListener('pointercancel',()=>bkDrag=null);const advanceToggle=document.getElementById('advanceToggle');const formBody=document.getElementById('companyFormBody');advanceToggle.addEventListener('click',function(){const hidden=formBody.classList.toggle('advance-hidden');advanceToggle.setAttribute('aria-expanded',hidden?'false':'true');advanceToggle.querySelector('span').textContent=hidden?'Show Advance':'Hide Advance';});document.addEventListener('keydown',function(e){if(e.key==='F10'){e.preventDefault();document.querySelector('form').requestSubmit()}});</script><script src="/assets/js/mobile-nav.js?v=1" defer></script></body></html>
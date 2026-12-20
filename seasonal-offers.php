<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/subscriptions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
$db=bk_db();bk_subscription_schema($db);
$out=['christmas'=>['start'=>'12-20','end'=>'12-26','discount'=>20],'newyear'=>['start'=>'12-27','end'=>'01-05','discount'=>20]];
$r=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN ('christmas_start','christmas_end','christmas_discount','newyear_start','newyear_end','newyear_discount')");
if($r)while($row=$r->fetch_assoc()){$parts=explode('_',$row['setting_key']);$event=array_shift($parts);$field=implode('_',$parts);if(isset($out[$event])&&isset($out[$event][$field]))$out[$event][$field]=$field==='discount'?(float)$row['setting_value']:(string)$row['setting_value'];}
echo json_encode($out,JSON_UNESCAPED_SLASHES);

<?php
declare(strict_types=1);

/*
 * Shiprocket credentials must be defined in the server-only root config.php
 * as FB_SHIPROCKET_EMAIL and FB_SHIPROCKET_PASSWORD, or supplied as environment variables.
 * Never commit credentials to Git.
 */
function fb_sr_credentials(): array {
    $email = defined('FB_SHIPROCKET_EMAIL') ? (string)FB_SHIPROCKET_EMAIL : (string)(getenv('FB_SHIPROCKET_EMAIL') ?: '');
    $password = defined('FB_SHIPROCKET_PASSWORD') ? (string)FB_SHIPROCKET_PASSWORD : (string)(getenv('FB_SHIPROCKET_PASSWORD') ?: '');
    return [$email, $password];
}
function fb_sr_setting(string $key): string {
    $s=fb_db()->prepare('SELECT setting_value FROM fb_settings WHERE setting_key=? LIMIT 1');
    if(!$s)return '';
    $s->bind_param('s',$key);$s->execute();$s->bind_result($value);$out=$s->fetch()?(string)$value:'';$s->close();return $out;
}
function fb_sr_save_setting(string $key,string $value): void {
    $s=fb_db()->prepare('INSERT INTO fb_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    if(!$s)throw new RuntimeException('Could not save Shiprocket token cache.');
    $s->bind_param('ss',$key,$value);if(!$s->execute())throw new RuntimeException($s->error);$s->close();
}
function fb_sr_request(string $method,string $path,?array $body=null,bool $auth=true): array {
    $base='https://apiv2.shiprocket.in/v1/external';
    $headers=['Accept: application/json','Content-Type: application/json'];
    if($auth){$token=fb_sr_token();$headers[]='Authorization: Bearer '.$token;}
    $ch=curl_init($base.$path);
    $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>35];
    if($body!==null)$opts[CURLOPT_POSTFIELDS]=json_encode($body,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
    $data=json_decode((string)$raw,true);
    if($raw===false||$http<200||$http>=300||!is_array($data)){
        $detail=is_array($data)?($data['message']??$data['errors']??'API request failed'):(string)$raw;
        throw new RuntimeException('Shiprocket HTTP '.$http.': '.(is_string($detail)?$detail:json_encode($detail)).($err?' '.$err:''));
    }
    return $data;
}
function fb_sr_token(): string {
    $token=fb_sr_setting('shiprocket_token');$expiry=(int)fb_sr_setting('shiprocket_token_expiry');
    if($token!==''&&$expiry>time()+300)return $token;
    [$email,$password]=fb_sr_credentials();
    if($email===''||$password==='')throw new RuntimeException('Shiprocket API credentials are not configured in server config.php.');
    $data=fb_sr_request('POST','/auth/login',['email'=>$email,'password'=>$password],false);
    $token=(string)($data['token']??'');
    if($token==='')throw new RuntimeException('Shiprocket did not return an authentication token.');
    fb_sr_save_setting('shiprocket_token',$token);
    fb_sr_save_setting('shiprocket_token_expiry',(string)(time()+9*24*60*60));
    return $token;
}
function fb_sr_dispatch(int $orderId,float $length,float $breadth,float $height,float $weight,string $pickup='Primary'): array {
    $db=fb_db();
    $s=$db->prepare('SELECT order_no,customer_name,phone,email,address,city,state,pincode,subtotal,total,payment_method,payment_status,shiprocket_order_id,shiprocket_shipment_id,awb FROM fb_orders WHERE id=? LIMIT 1');
    if(!$s)throw new RuntimeException('Could not read order.');
    $s->bind_param('i',$orderId);$s->execute();$s->bind_result($orderNo,$customer,$phone,$email,$address,$city,$state,$pin,$subtotal,$total,$method,$payStatus,$srOrderId,$shipmentId,$awb);
    if(!$s->fetch())throw new RuntimeException('Order not found.');$s->close();
    if($method==='online'&&$payStatus!=='paid')throw new RuntimeException('Online order must be paid before shipping.');
    if($shipmentId)throw new RuntimeException('A Shiprocket shipment already exists for this order. Do not create it again.');
    if($length<=0||$breadth<=0||$height<=0||$weight<=0)throw new RuntimeException('Enter valid parcel dimensions and weight.');
    $items=[];$q=$db->prepare('SELECT product_name,sku,qty,unit_price FROM fb_order_items WHERE order_id=?');
    $q->bind_param('i',$orderId);$q->execute();$q->bind_result($pname,$sku,$qty,$price);
    while($q->fetch())$items[]=['name'=>$pname,'sku'=>$sku?:('FB-'.$orderId),'units'=>(int)$qty,'selling_price'=>(float)$price];
    $q->close();if(!$items)throw new RuntimeException('Order has no items.');
    $parts=preg_split('/\s+/',trim((string)$customer),2);$first=$parts[0]??'Customer';$last=$parts[1]??'Customer';
    $payload=['order_id'=>(string)$orderNo,'order_date'=>date('Y-m-d H:i'),'pickup_location'=>$pickup?:'Primary','billing_customer_name'=>$first,'billing_last_name'=>$last,'billing_address'=>(string)$address,'billing_city'=>(string)$city,'billing_pincode'=>(string)$pin,'billing_state'=>(string)$state,'billing_country'=>'India','billing_email'=>(string)$email,'billing_phone'=>(string)$phone,'shipping_is_billing'=>true,'order_items'=>$items,'payment_method'=>$method==='cod'?'COD':'Prepaid','sub_total'=>(float)$subtotal,'length'=>$length,'breadth'=>$breadth,'height'=>$height,'weight'=>$weight];
    if($method==='cod')$payload['cod']= (float)$total;
    $created=fb_sr_request('POST','/orders/create/adhoc',$payload);
    $srOrder=(string)($created['order_id']??'');$shipment=(string)($created['shipment_id']??'');$awbCode=(string)($created['awb_code']??'');$courier=(string)($created['courier_name']??'');
    if($shipment==='')throw new RuntimeException('Shiprocket order created but shipment_id was not returned. Check Shiprocket panel before retrying.');
    $u=$db->prepare('UPDATE fb_orders SET shiprocket_order_id=?,shiprocket_shipment_id=?,awb=?,courier=? WHERE id=?');
    $u->bind_param('ssssi',$srOrder,$shipment,$awbCode,$courier,$orderId);$u->execute();$u->close();
    if($awbCode===''){
        $assigned=fb_sr_request('POST','/courier/assign/awb',['shipment_id'=>(int)$shipment]);
        $resp=$assigned['response']??$assigned;
        $awbCode=(string)($resp['data']['awb_code']??$resp['awb_code']??'');
        $courier=(string)($resp['data']['courier_name']??$resp['courier_name']??$courier);
        if($awbCode==='')throw new RuntimeException('Shipment created but AWB is not assigned. Check Shiprocket panel; do not create another shipment.');
        $u=$db->prepare('UPDATE fb_orders SET awb=?,courier=? WHERE id=?');$u->bind_param('ssi',$awbCode,$courier,$orderId);$u->execute();$u->close();
    }
    $pickupResult=fb_sr_request('POST','/courier/generate/pickup',['shipment_id'=>[(int)$shipment]]);
    $labelResult=fb_sr_request('POST','/courier/generate/label',['shipment_id'=>[(int)$shipment]]);
    $label=(string)($labelResult['label_url']??$labelResult['response']['label_url']??'');
    $tracking='https://shiprocket.co/tracking/'.$awbCode;
    $status='shipped';
    $u=$db->prepare('UPDATE fb_orders SET order_status=?,tracking_url=?,shipping_label=? WHERE id=?');
    $u->bind_param('sssi',$status,$tracking,$label,$orderId);$u->execute();$u->close();
    return ['awb'=>$awbCode,'courier'=>$courier,'label'=>$label,'tracking'=>$tracking,'pickup'=>$pickupResult];
}

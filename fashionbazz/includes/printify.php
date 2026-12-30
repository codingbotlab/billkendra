<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

function fb_printify_token(): string {
    if (defined('FB_PRINTIFY_API_TOKEN')) return trim((string)FB_PRINTIFY_API_TOKEN);
    $v=getenv('FB_PRINTIFY_API_TOKEN');
    return is_string($v)?trim($v):'';
}
function fb_printify_request(string $path): array {
    $token=fb_printify_token();
    if($token==='') throw new RuntimeException('Printify API token is not configured. Add FB_PRINTIFY_API_TOKEN to the server config/environment.');
    if(!function_exists('curl_init')) throw new RuntimeException('PHP cURL extension is required for Printify API.');
    $url='https://api.printify.com/v1/'.ltrim($path,'/');
    $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'User-Agent: FashionBaaz-PHP','Accept: application/json'],
        CURLOPT_TIMEOUT=>25
    ]);
    $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
    if($raw===false) throw new RuntimeException('Printify connection failed: '.$err);
    $data=json_decode((string)$raw,true);
    if($status<200||$status>=300) {
        $message=is_array($data)?(string)($data['message']??$data['error']??'API request rejected'):'API request rejected';
        throw new RuntimeException('Printify API returned HTTP '.$status.': '.$message);
    }
    if(!is_array($data)) throw new RuntimeException('Printify returned an invalid response.');
    return $data;
}
function fb_pod_saved_shop(): string {
    $r=fb_db()->query("SELECT setting_value FROM fb_pod_settings WHERE setting_key='printify_shop_id' LIMIT 1");
    return $r&&($x=$r->fetch_assoc())?(string)$x['setting_value']:'';
}

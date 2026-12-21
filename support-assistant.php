<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
require_once __DIR__.'/includes/subscriptions.php';
require_once __DIR__.'/includes/support.php';
require_once __DIR__.'/includes/manual-content.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$fail=static function(string $message,int $status=400): never {
    http_response_code($status);
    echo json_encode(['ok'=>false,'error'=>$message],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')$fail('POST required.',405);
$payload=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($payload))$fail('Question could not be read.');
$csrf=(string)($payload['csrf']??($_SERVER['HTTP_X_CSRF_TOKEN']??''));
if($csrf===''||empty($_SESSION['csrf_token'])||!hash_equals((string)$_SESSION['csrf_token'],$csrf))$fail('Session expired. Refresh the page and try again.',403);
$question=trim((string)($payload['question']??''));
if(mb_strlen($question)<3||mb_strlen($question)>600)$fail('Please enter a question between 3 and 600 characters.');

$now=time();
$calls=array_values(array_filter((array)($_SESSION['bk_support_bot_calls']??[]),static fn($t)=>is_int($t)&&$t>$now-60));
if(count($calls)>=12)$fail('You have reached the short-term help limit. Please wait a little and try again.',429);
$calls[]=$now;$_SESSION['bk_support_bot_calls']=$calls;

$aliases=[
 'purchase'=>['purchase','purchases','buy','bought','kharid','खरीद','खरीदारी','supplier','maal','stock inward'],
 'inventory'=>['stock','inventory','quantity','qty','low stock','स्टॉक','माल','quantity kam'],
 'sales'=>['sale','sales','bill','billing','pos','invoice','बिल','बिलिंग','बेचना'],
 'barcode-search'=>['barcode','scan','scanner','sku','बारकोड','scan nahi','scan नहीं'],
 'bulk-import'=>['excel','csv','import','bulk','upload','spreadsheet','एक्सेल','सीएसवी','अपलोड'],
 'returns'=>['return','refund','purchase return','sale return','वापसी','वापस'],
 'masters'=>['customer','supplier','business','branch','ग्राहक','सप्लायर','शाखा'],
 'staff'=>['staff','employee','attendance','payroll','कर्मचारी','हाजिरी','salary'],
 'printing'=>['print','printer','paper','thermal','thermal printer','प्रिंट','printer'],
 'reports'=>['report','gst','ledger','daybook','profit','रिपोर्ट','जीएसटी','लेजर'],
 'appearance'=>['theme','color','dark mode','font','थीम','रंग'],
 'getting-started'=>['setup','onboarding','register','login','शुरू','शुरुआत','खाता']
];
$questionLower=mb_strtolower($question);
$tokens=preg_split('/[^\p{L}\p{N}]+/u',$questionLower,-1,PREG_SPLIT_NO_EMPTY)?:[];
$stop=['the','and','for','with','how','what','where','when','why','can','could','should','please','tell','me','my','is','are','to','in','on','of','a','an','ka','ki','ke','hai','hain','kya','kaise','karu','kare','karo','mujhe','mera','meri','mere','se','ko','par','nahi','nahin'];
$terms=[];
foreach($tokens as $token){if(mb_strlen($token)>=2&&!in_array($token,$stop,true))$terms[$token]=true;}
foreach($aliases as $key=>$words){foreach($words as $word){if(mb_strpos($questionLower,mb_strtolower($word))!==false)$terms[$key]=true;}}
$scored=[];
foreach($sections as $section){
    $title=mb_strtolower((string)$section['title']);
    $intro=mb_strtolower((string)$section['intro']);
    $body=mb_strtolower(implode(' ',(array)$section['steps']));
    $score=0;
    foreach(array_keys($terms) as $term){
        if(mb_strpos($title,$term)!==false)$score+=5;
        if(mb_strpos($intro,$term)!==false)$score+=3;
        if(mb_strpos($body,$term)!==false)$score+=1;
    }
    foreach($aliases as $key=>$words){
        if(isset($terms[$key]) && (str_contains($section['id'],$key)||str_contains($body,mb_strtolower($words[0]))))$score+=4;
    }
    if($score>0)$scored[]=['score'=>$score,'section'=>$section];
}
usort($scored,static fn($a,$b)=>$b['score']<=>$a['score']);
$matches=array_slice($scored,0,3);
$sourceSections=[];
$context=[];
foreach($matches as $match){
    $s=$match['section'];
    $sourceSections[]=['id'=>(string)$s['id'],'title'=>(string)$s['title']];
    $context[]="TOPIC: ".$s['title']."\n".$s['intro']."\nSTEPS:\n- ".implode("\n- ",(array)$s['steps']);
}
if(!$context){
    foreach($sections as $s){if(($s['id']??'')==='troubleshooting'){$context[]="TOPIC: ".$s['title']."\n".$s['intro']."\n- ".implode("\n- ",(array)$s['steps']);$sourceSections[]=['id'=>$s['id'],'title'=>$s['title']];break;}}
}

$apiKey='';
if(function_exists('bk_razorpay_credential')){} // Keep provider credentials independent from payment credentials.
if(getenv('OPENAI_API_KEY'))$apiKey=trim((string)getenv('OPENAI_API_KEY'));
if($apiKey===''&&isset($_SERVER['OPENAI_API_KEY']))$apiKey=trim((string)$_SERVER['OPENAI_API_KEY']);
if($apiKey===''&&isset($_ENV['OPENAI_API_KEY']))$apiKey=trim((string)$_ENV['OPENAI_API_KEY']);
if($apiKey===''&&defined('BK_OPENAI_API_KEY'))$apiKey=trim((string)BK_OPENAI_API_KEY);
$model=defined('BK_OPENAI_MODEL')?trim((string)BK_OPENAI_MODEL):'gpt-6-luna';
if($model==='')$model='gpt-6-luna';

$answer='';
$mode='manual';
if($apiKey!==''&&function_exists('curl_init')){
    $instructions="You are BillKendra's product support assistant. Answer in the same language and style as the user's question (Hindi/Hinglish/English). Use ONLY the supplied BillKendra user-manual context. Give clear, short step-by-step help. Never invent a button, feature, policy, data value or completed action. If the supplied manual does not explain the issue, say so and guide the user to create a support ticket at /support.php. Never ask for passwords, OTPs, API keys, card/UPI details or other secrets. Do not request or expose private business records. Distinguish instructions from actions: you cannot operate the user's account.";
    $input="USER QUESTION:\n".$question."\n\nRELEVANT BILLKENDRA USER MANUAL:\n".implode("\n\n",$context);
    $body=json_encode(['model'=>$model,'instructions'=>$instructions,'input'=>$input,'max_output_tokens'=>500],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    if($body!==false){
        $ch=curl_init('https://api.openai.com/v1/responses');
        if($ch!==false){
            curl_setopt_array($ch,[
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_POST=>true,
                CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$apiKey],
                CURLOPT_POSTFIELDS=>$body,
                CURLOPT_CONNECTTIMEOUT=>8,
                CURLOPT_TIMEOUT=>24
            ]);
            $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$curlError=curl_error($ch);curl_close($ch);
            if(is_string($raw)&&$http>=200&&$http<300){
                $decoded=json_decode($raw,true);
                if(is_array($decoded)){
                    foreach((array)($decoded['output']??[]) as $out){
                        if(($out['type']??'')!=='message')continue;
                        foreach((array)($out['content']??[]) as $part){
                            if(($part['type']??'')==='output_text'&&is_string($part['text']??null))$answer.=$part['text'];
                        }
                    }
                    if($answer!=='')$mode='ai';
                }
            }else{
                error_log('BillKendra support AI request failed: HTTP '.$http.' '.$curlError);
            }
        }
    }
}

if($answer===''){
    if($matches){
        $answer="आपके सवाल से संबंधित User Manual का हिस्सा मिला है:\n";
        foreach($matches as $index=>$match){
            $s=$match['section'];
            $answer.="\n".$s['title']."\n";
            foreach((array)$s['steps'] as $step)$answer.="• ".$step."\n";
        }
        $answer.="\nइन steps से समस्या हल न हो तो नीचे Support Ticket भेजें।";
    }else{
        $answer="इस सवाल का सटीक जवाब अभी User Manual में नहीं मिला। अनुमान लगाकर गलत निर्देश देने के बजाय कृपया Support Ticket बनाएं; Support Team आपके सवाल को देख सकेगी।";
    }
}
echo json_encode(['ok'=>true,'answer'=>$answer,'mode'=>$mode,'ai_configured'=>($apiKey!==''),'sources'=>$sourceSections],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);

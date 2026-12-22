<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
const PIMS_SETUP_TOKEN_SHA256='66165d6f6f9b6ddfc956d43fa5b41d89064cf40c3116397d7a66808bf72e2fea';
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
if(pims_is_configured()){http_response_code(404);exit('PIMS setup has already been completed.');}
$error='';
function pims_size_bytes(string $v):int{$v=trim($v);$n=(int)$v;return match(strtolower(substr($v,-1))){'g'=>$n*1073741824,'m'=>$n*1048576,'k'=>$n*1024,default=>$n};}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    $token=(string)($_POST['setup_key']??'');$pw=(string)($_POST['new_password']??'');$confirm=(string)($_POST['confirm_password']??'');$file=$_FILES['pims_database']??null;
    if($token===''||!hash_equals(PIMS_SETUP_TOKEN_SHA256,hash('sha256',$token)))$error='One-time setup key सही नहीं है।';
    elseif(strlen($pw)<12||strlen($pw)>200)$error='नया password कम-से-कम 12 characters का रखें।';
    elseif(!hash_equals($pw,$confirm))$error='दोनों password एक जैसे नहीं हैं।';
    elseif(!is_array($file)||(int)($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)$error='SQLite database upload नहीं हुई। Hostinger upload limit जाँचें।';
    elseif((int)($file['size']??0)<1048576||(int)$file['size']>70*1048576)$error='Database file का size 1 MB से 70 MB के बीच होना चाहिए।';
    elseif(!in_array('sqlite',PDO::getAvailableDrivers(),true))$error='Hostinger PHP में PDO_SQLite enable नहीं है।';
    else{
        $dir=__DIR__.'/private-data';$target=$dir.'/PIMS_Irrigation_Records.sqlite';$tmp=$dir.'/.pims-upload-'.bin2hex(random_bytes(8)).'.sqlite';
        if(!is_dir($dir)||!is_writable($dir))$error='private-data folder PHP के लिए writable नहीं है।';
        elseif(file_exists($target))$error='Database पहले से मौजूद है। उसे overwrite नहीं किया गया।';
        elseif(!move_uploaded_file((string)$file['tmp_name'],$tmp))$error='Uploaded database को private folder में save नहीं कर सके।';
        else{
            try{
                $db=new PDO('sqlite:'.$tmp,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
                $check=(string)$db->query('PRAGMA integrity_check')->fetchColumn();
                $tables=$db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
                foreach(['pims_khasra_records','pims_gis_features','pims_gata_register','pims_crop_records','pims_gis_layers'] as $t)if(!in_array($t,$tables,true))throw new RuntimeException('यह PIMS database नहीं है; आवश्यक table missing है।');
                if($check!=='ok')throw new RuntimeException('SQLite integrity check पास नहीं हुआ।');
                $db=null;
                if(!rename($tmp,$target))throw new RuntimeException('Database को private folder में move नहीं कर सके।');
                $config="<?php\nreturn ".var_export(['password_hash'=>password_hash($pw,PASSWORD_DEFAULT),'created_at'=>date('c')],true).";\n";
                if(file_put_contents(pims_config_path(),$config,LOCK_EX)===false){@unlink($target);throw new RuntimeException('PIMS password config save नहीं हुई।');}
                @chmod($target,0600);@chmod(pims_config_path(),0600);
                header('Location: ./login.php?setup=complete',true,303);exit;
            }catch(Throwable $e){@unlink($tmp);$error=$e->getMessage();}
        }
    }
}
function pims_setup_h(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
?>
<!doctype html><html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#155c70"><link rel="manifest" href="./manifest.webmanifest"><link rel="icon" href="./pims-icon.svg"><title>PIMS First-time setup</title>
<style>*{box-sizing:border-box}body{margin:0;padding:22px;background:#eff4f6;color:#172b3a;font:14px "Noto Sans Devanagari",Mangal,Arial,sans-serif}.card{max-width:620px;margin:4vh auto;background:#fff;border:1px solid #d9e3e9;border-radius:15px;padding:26px;box-shadow:0 14px 40px #12394b12}.brand{display:flex;align-items:center;gap:12px}.brand img{width:48px;height:48px}.brand b{font-size:21px}.eyebrow{margin-top:20px;font-size:11px;color:#287a78;font-weight:700;letter-spacing:.08em}h1{margin:6px 0;font-size:23px}p{color:#647789;line-height:1.7;font-size:13px}label{display:block;margin:15px 0 6px;font-size:12px;font-weight:700}input{width:100%;padding:11px;border:1px solid #cbd9e0;border-radius:8px;font:inherit;background:#fff}button{border:0;border-radius:8px;background:#155c70;color:#fff;padding:13px 18px;margin-top:19px;font-weight:700;cursor:pointer;width:100%}.notice{padding:12px;background:#f1f7f8;border:1px solid #d7e7e9;border-radius:8px;font-size:12px;line-height:1.6}.error{padding:11px;background:#fff3f1;border:1px solid #efcdc7;color:#a43b31;border-radius:8px;margin:12px 0;font-size:12px}.meta{font-size:11px;color:#718391;margin-top:6px}.foot{font-size:11px;color:#84939e;margin-top:18px}</style></head><body><main class="card"><div class="brand"><img src="./pims-icon.svg" alt=""><b>PIMS Setup</b></div><div class="eyebrow">ONE-TIME PRIVATE INSTALL</div><h1>PIMS को सुरक्षित तरीके से तैयार करें</h1><p>अपना one-time key डालें, PIMS password बनाएँ और अपने कंप्यूटर से SQLite database चुनें। Database private-data folder में रखा जाएगा और direct web access बंद रहेगा।</p><div class="notice">BillKendra का login, database और service worker इससे साझा नहीं है। PIMS install link अलग रहेगा: /pims/.</div>
<?php if($error!==''):?><div class="error"><?=pims_setup_h($error)?></div><?php endif;?>
<form method="post" enctype="multipart/form-data"><label for="setup_key">One-time setup key</label><input id="setup_key" name="setup_key" type="password" autocomplete="off" required><label for="new_password">नया PIMS password (कम-से-कम 12 characters)</label><input id="new_password" name="new_password" type="password" minlength="12" autocomplete="new-password" required><label for="confirm_password">Password दोबारा लिखें</label><input id="confirm_password" name="confirm_password" type="password" minlength="12" autocomplete="new-password" required><label for="pims_database">अपने कंप्यूटर से PIMS database चुनें</label><input id="pims_database" name="pims_database" type="file" accept=".sqlite,.db,application/octet-stream" required><div class="meta">Local file: D:\PIMS\database\PIMS_Irrigation_Records.sqlite · PHP upload limit: <?=pims_setup_h((string)ini_get('upload_max_filesize'))?> / POST limit: <?=pims_setup_h((string)ini_get('post_max_size'))?>.</div><button type="submit">Database upload करें और PIMS setup पूरा करें</button></form><button type="button" id="pims-install-app" hidden>Install PIMS App</button><div class="foot">Setup पूरा होने के बाद यह पेज अपने-आप बंद हो जाएगा। One-time key किसी और को न दें।</div></main><script>(function(){if("serviceWorker" in navigator){window.addEventListener("load",function(){navigator.serviceWorker.register("./pims-sw.js",{scope:"./"}).catch(function(e){console.error("PIMS service worker:",e);});});}let promptEvent=null;window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();promptEvent=e;const b=document.getElementById("pims-install-app");if(b){b.hidden=false;b.addEventListener("click",async function(){if(!promptEvent)return;promptEvent.prompt();await promptEvent.userChoice;promptEvent=null;b.hidden=true;},{once:true});}});})();</script></body></html>

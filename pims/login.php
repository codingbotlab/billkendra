<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
pims_session_start();
if(!pims_is_configured()){header('Location: ./setup.php',true,302);exit;}
if(pims_is_authenticated()){header('Location: ./',true,302);exit;}
$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    if(!pims_csrf_valid($_POST['csrf']??null))$error='Session expired. Refresh this page and try again.';
    else{
        $cfg=pims_config();
        if(isset($cfg['password_hash'])&&password_verify((string)($_POST['password']??''),(string)$cfg['password_hash'])){
            session_regenerate_id(true);
            $_SESSION['pims_authenticated']=true;
            $_SESSION['pims_csrf']=bin2hex(random_bytes(32));
            header('Location: ./',true,303);exit;
        }
        usleep(250000);$error='Password सही नहीं है। दोबारा जाँचें।';
    }
}
$csrf=htmlspecialchars(pims_csrf_token(),ENT_QUOTES,'UTF-8');
?>
<!doctype html><html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#155c70"><link rel="manifest" href="./manifest.webmanifest"><link rel="icon" href="./pims-icon.svg"><title>PIMS Login</title>
<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:#eff4f6;color:#172b3a;font:15px "Noto Sans Devanagari",Mangal,Arial,sans-serif}.card{width:min(420px,100%);background:#fff;border:1px solid #d9e3e9;border-radius:15px;padding:28px;box-shadow:0 14px 40px #12394b12}.brand{display:flex;align-items:center;gap:13px;margin-bottom:24px}.mark{width:52px;height:52px}.brand b{font-size:21px}.brand small{display:block;color:#718391;font-size:12px;margin-top:3px}.eyebrow{color:#287a78;font-size:11px;font-weight:700;letter-spacing:.07em}h1{font-size:23px;margin:7px 0 6px}p{color:#647789;font-size:13px;line-height:1.6;margin:0 0 18px}label{display:block;font-size:12px;font-weight:700;margin:14px 0 6px}input{width:100%;padding:13px;border:1px solid #c9d7df;border-radius:8px;font:inherit}button{width:100%;margin-top:18px;border:0;border-radius:8px;background:#155c70;color:#fff;padding:13px;font:inherit;font-weight:700;cursor:pointer}.error{padding:10px 12px;background:#fff3f1;color:#a43b31;border:1px solid #f0d0ca;border-radius:8px;font-size:12px;margin:12px 0}.foot{margin-top:18px;text-align:center;font-size:11px;color:#8796a2}</style></head><body><main class="card"><div class="brand"><img class="mark" src="./pims-icon.svg" alt=""><div><b>PIMS</b><small>सिंचपाल अभिलेख प्रणाली</small></div></div><div class="eyebrow">SECURE ACCESS</div><h1>PIMS में लॉगिन करें</h1><p>यह PIMS का अलग सुरक्षित ऐप है। BillKendra का लॉगिन इससे साझा नहीं होता।</p>
<?php if($error!==''):?><div class="error"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></div><?php endif;?>
<form method="post" autocomplete="on"><input type="hidden" name="csrf" value="<?=$csrf?>"><label for="password">PIMS Password</label><input id="password" name="password" type="password" autocomplete="current-password" required autofocus><button type="submit">PIMS खोलें</button></form><button type="button" id="pims-install-app" hidden>Install PIMS App</button><div class="foot">PIMS · Private workspace</div></main><script>(function(){if("serviceWorker" in navigator){window.addEventListener("load",function(){navigator.serviceWorker.register("./pims-sw.js",{scope:"./"}).catch(function(e){console.error("PIMS service worker:",e);});});}let promptEvent=null;window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();promptEvent=e;const b=document.getElementById("pims-install-app");if(b){b.hidden=false;b.addEventListener("click",async function(){if(!promptEvent)return;promptEvent.prompt();await promptEvent.userChoice;promptEvent=null;b.hidden=true;},{once:true});}});})();</script></body></html>

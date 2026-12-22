<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
pims_require_page();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$html=file_get_contents(__DIR__.'/index.html');
if($html===false){http_response_code(500);exit('PIMS UI could not be loaded.');}
$head='<meta name="theme-color" content="#155c70"><link rel="manifest" href="./manifest.webmanifest"><link rel="icon" href="./pims-icon.svg" type="image/svg+xml">';
$html=preg_replace('~(<meta charset="utf-8">)~','$1'.$head,$html,1);
$apiBase = (isset($_SERVER['HTTP_HOST']) && strtolower((string)$_SERVER['HTTP_HOST']) === 'pims.billkendra.com') ? '' : '/pims';
$html=str_replace('const API = "";','const API = "'.$apiBase.'";',$html);
$csrf=htmlspecialchars(pims_csrf_token(),ENT_QUOTES,'UTF-8');
$extra='<style>.pims-session-tools{display:flex;gap:7px;align-items:center}.pims-session-tools button{border:1px solid #cbd9e0;background:#fff;color:#285064;border-radius:7px;padding:6px 9px;font:600 11px "Segoe UI",Arial,sans-serif;cursor:pointer}.pims-session-tools button:hover{background:#eef5f6}</style><span class="pims-session-tools"><button type="button" id="pims-install-app" hidden>Install PIMS</button><form method="post" action="./logout.php" style="margin:0"><input type="hidden" name="csrf" value="'.$csrf.'"><button type="submit">Logout</button></form></span>';
$html=str_replace('<span class="date" id="today"></span></div></div>','<span class="date" id="today"></span>'.$extra.'</div></div>',$html);
$script='<script>(function(){if("serviceWorker" in navigator){window.addEventListener("load",function(){navigator.serviceWorker.register("./pims-sw.js",{scope:"./"}).catch(function(e){console.error("PIMS service worker:",e);});});}let promptEvent=null;window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();promptEvent=e;const b=document.getElementById("pims-install-app");if(b){b.hidden=false;b.addEventListener("click",async function(){if(!promptEvent)return;promptEvent.prompt();await promptEvent.userChoice;promptEvent=null;b.hidden=true;},{once:true});}});})();</script>';
$html=str_replace('</body>',$script.'</body>',$html);
echo $html;

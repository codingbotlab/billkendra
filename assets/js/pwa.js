(function(){
'use strict';
if(!document.querySelector('link[rel=manifest]')){var ml=document.createElement('link');ml.rel='manifest';ml.href='/manifest.webmanifest';document.head.appendChild(ml);}
document.querySelectorAll('link[rel~="icon"],link[rel="apple-touch-icon"]').forEach(function(iconLink){iconLink.href='/assets/icons/billkendra-512.png';iconLink.type='image/png';});
if(!document.querySelector('link[rel~="icon"]')){var fi=document.createElement('link');fi.rel='icon';fi.type='image/png';fi.href='/assets/icons/billkendra-512.png';document.head.appendChild(fi);}
if(!document.querySelector('meta[name=theme-color]')){var tc=document.createElement('meta');tc.name='theme-color';tc.content='#102b25';document.head.appendChild(tc);}
if(!document.querySelector('link[data-bk-responsive]')){var rs=document.createElement('link');rs.rel='stylesheet';rs.href='/assets/css/responsive.css?v=3';rs.setAttribute('data-bk-responsive','1');document.head.appendChild(rs);}
if('serviceWorker' in navigator && window.isSecureContext){window.addEventListener('load',function(){navigator.serviceWorker.register('/sw.js',{scope:'/'}).catch(function(){});});}

var promptEvent=null;
var button=null;
function isInstalled(){
  var standalone=false;
  try{standalone=!!(window.matchMedia&&window.matchMedia('(display-mode: standalone)').matches);}catch(e){}
  return standalone || navigator.standalone===true || String(document.referrer||'').indexOf('android-app://')===0;
}
function getButton(){button=document.getElementById('bk-install-app');return button;}
function getInstallGroup(){return document.querySelector('.bk-mobile-install-group');}
function hideInstallMenu(){var group=getInstallGroup();if(group){group.hidden=true;group.style.display='none';group.setAttribute('aria-hidden','true');}}
function showInstallMenu(){var group=getInstallGroup();if(group&&!isInstalled()){group.hidden=false;group.style.display='';group.removeAttribute('aria-hidden');}}
function hideButton(){button=getButton();if(button){button.hidden=true;button.style.display='none';button.setAttribute('aria-hidden','true');}}
function showButton(){button=getButton();if(button&&!isInstalled()){button.hidden=false;button.style.display='';button.removeAttribute('aria-hidden');}}
function bindButton(){
  button=getButton();
  if(!button)return;
  if(isInstalled()){hideInstallMenu();return;}
  if(button.dataset.pwaBound)return;
  button.dataset.pwaBound='1';
  button.addEventListener('click',async function(){
    if(isInstalled()){hideButton();return;}
    if(promptEvent){
      var activePrompt=promptEvent;promptEvent=null;
      try{await activePrompt.prompt();await activePrompt.userChoice;}catch(e){}
      if(isInstalled())hideButton();
    }else{
      alert('Browser menu खोलें और “Install app” या “Add to Home screen” चुनें।');
    }
  });
}
window.addEventListener('beforeinstallprompt',function(e){
  if(isInstalled()){e.preventDefault();hideButton();return;}
  e.preventDefault();promptEvent=e;showButton();
});
window.addEventListener('appinstalled',function(){promptEvent=null;hideInstallMenu();hideButton();});
function syncInstallVisibility(){bindButton();if(isInstalled()){hideInstallMenu();hideButton();}else{showInstallMenu();showButton();}}
if(window.matchMedia){
  try{
    var displayMode=window.matchMedia('(display-mode: standalone)');
    if(displayMode.addEventListener)displayMode.addEventListener('change',syncInstallVisibility);
    else if(displayMode.addListener)displayMode.addListener(syncInstallVisibility);
  }catch(e){}
}
window.addEventListener('pageshow',syncInstallVisibility);
document.addEventListener('visibilitychange',function(){if(!document.hidden)syncInstallVisibility();});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',syncInstallVisibility,{once:true});
else syncInstallVisibility();
})();
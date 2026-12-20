(function(){
'use strict';
if(!document.querySelector('link[rel=manifest]')){var ml=document.createElement('link');ml.rel='manifest';ml.href='/manifest.webmanifest';document.head.appendChild(ml);}
if(!document.querySelector('link[rel=icon]')){var fi=document.createElement('link');fi.rel='icon';fi.type='image/svg+xml';fi.href='/assets/icons/billkendra.svg';document.head.appendChild(fi);}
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
function hideButton(){
  button=button||document.getElementById('bk-install-app');
  if(button){button.hidden=true;button.style.display='none';button.setAttribute('aria-hidden','true');}
}
function addButton(){
  if(isInstalled()){hideButton();return;}
  if(document.getElementById('bk-install-app'))return;
  var host=document.querySelector('.navcta')||document.querySelector('.links')||document.querySelector('.top')||document.querySelector('header');
  if(!host)return;
  button=document.createElement('button');
  button.id='bk-install-app';button.type='button';button.textContent='Install App';
  button.setAttribute('aria-label','Install BillKendra app');
  button.style.cssText='border:1px solid #176b4b;background:#176b4b;color:#fff;border-radius:8px;padding:10px 13px;font-weight:750;cursor:pointer;font:inherit;';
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
  host.appendChild(button);
  if(isInstalled())hideButton();
}
window.addEventListener('beforeinstallprompt',function(e){
  if(isInstalled()){e.preventDefault();hideButton();return;}
  e.preventDefault();promptEvent=e;addButton();
});
window.addEventListener('appinstalled',function(){promptEvent=null;hideButton();});
function syncInstallVisibility(){if(isInstalled())hideButton();else if(!button||!button.isConnected)addButton();}
if(window.matchMedia){
  try{
    var displayMode=window.matchMedia('(display-mode: standalone)');
    if(displayMode.addEventListener)displayMode.addEventListener('change',syncInstallVisibility);
    else if(displayMode.addListener)displayMode.addListener(syncInstallVisibility);
  }catch(e){}
}
window.addEventListener('pageshow',syncInstallVisibility);
document.addEventListener('visibilitychange',function(){if(!document.hidden)syncInstallVisibility();});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',addButton,{once:true});
else addButton();
})();
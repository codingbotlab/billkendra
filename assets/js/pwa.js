(function(){
'use strict';
if(!document.querySelector('link[rel=manifest]')){var ml=document.createElement('link');ml.rel='manifest';ml.href='/manifest.webmanifest';document.head.appendChild(ml);}
if(!document.querySelector('link[rel=icon]')){var fi=document.createElement('link');fi.rel='icon';fi.type='image/svg+xml';fi.href='/assets/icons/billkendra.svg';document.head.appendChild(fi);}
if(!document.querySelector('meta[name=theme-color]')){var tc=document.createElement('meta');tc.name='theme-color';tc.content='#102b25';document.head.appendChild(tc);}
if(!document.querySelector('link[data-bk-responsive]')){var rs=document.createElement('link');rs.rel='stylesheet';rs.href='/assets/css/responsive.css?v=3';rs.setAttribute('data-bk-responsive','1');document.head.appendChild(rs);}
if('serviceWorker' in navigator && window.isSecureContext){window.addEventListener('load',function(){navigator.serviceWorker.register('/sw.js',{scope:'/'}).catch(function(){});});}
var promptEvent=null;
function addButton(){if(document.getElementById('bk-install-app'))return;var host=document.querySelector('.navcta')||document.querySelector('.links')||document.querySelector('.top')||document.querySelector('header');if(!host)return;var b=document.createElement('button');b.id='bk-install-app';b.type='button';b.textContent='Install App';b.setAttribute('aria-label','Install BillKendra app');b.style.cssText='border:1px solid #176b4b;background:#176b4b;color:#fff;border-radius:8px;padding:10px 13px;font-weight:750;cursor:pointer;font:inherit;';b.addEventListener('click',async function(){if(promptEvent){promptEvent.prompt();try{await promptEvent.userChoice;}catch(e){}promptEvent=null;b.hidden=true;}else{alert('Browser menu खोलें और “Install app” या “Add to Home screen” चुनें।');}});host.appendChild(b);}
window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();promptEvent=e;addButton();});
window.addEventListener('appinstalled',function(){var b=document.getElementById('bk-install-app');if(b)b.hidden=true;});
document.addEventListener('DOMContentLoaded',addButton);
})();
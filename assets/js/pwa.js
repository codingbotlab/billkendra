(function(){
'use strict';
if('serviceWorker' in navigator && window.isSecureContext){window.addEventListener('load',function(){navigator.serviceWorker.register('/sw.js',{scope:'/'}).catch(function(){});});}
var promptEvent=null;
function addButton(){if(document.getElementById('bk-install-app'))return;var host=document.querySelector('.navcta')||document.querySelector('.links')||document.querySelector('.top')||document.querySelector('header');if(!host)return;var b=document.createElement('button');b.id='bk-install-app';b.type='button';b.textContent='Install App';b.setAttribute('aria-label','Install BillKendra app');b.style.cssText='border:1px solid #176b4b;background:#176b4b;color:#fff;border-radius:8px;padding:10px 13px;font-weight:750;cursor:pointer;font:inherit;';b.addEventListener('click',async function(){if(promptEvent){promptEvent.prompt();try{await promptEvent.userChoice;}catch(e){}promptEvent=null;b.hidden=true;}else{alert('Browser menu खोलें और “Install app” या “Add to Home screen” चुनें।');}});host.appendChild(b);}
window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();promptEvent=e;addButton();});
window.addEventListener('appinstalled',function(){var b=document.getElementById('bk-install-app');if(b)b.hidden=true;});
document.addEventListener('DOMContentLoaded',addButton);
})();
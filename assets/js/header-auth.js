(function(){
'use strict';
function updateAuthLink(link,data){
  if(!link)return;
  link.href=data.url;
  link.textContent=data.label;
  link.setAttribute('aria-label',data.label);
  link.setAttribute('title',data.label);
  link.dataset.authReady='1';
}
document.addEventListener('DOMContentLoaded',function(){
  var desktop=document.getElementById('headerAuthLink');
  var mobile=document.querySelector('#mainNav .mobile-login');
  fetch('/header-auth-status.php',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}})
    .then(function(response){if(!response.ok)throw new Error('Authentication status unavailable');return response.json();})
    .then(function(data){
      if(!data||data.ok!==true)return;
      updateAuthLink(desktop,data);
      updateAuthLink(mobile,data);
    })
    .catch(function(){/* Fail safely to the signed-out Log in link. */});
});
})();
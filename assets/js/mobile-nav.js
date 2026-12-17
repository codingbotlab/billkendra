(function(){
 function setup(){
  document.querySelectorAll('nav.nav,nav.menubar').forEach(function(nav){
   if(nav.dataset.bkMobileReady)return;nav.dataset.bkMobileReady='1';
   var toggle=document.createElement('button');toggle.type='button';toggle.className='bk-mobile-toggle';toggle.setAttribute('aria-expanded','false');toggle.textContent='Menu';toggle.setAttribute('aria-label','Toggle main menu');
   nav.parentNode.insertBefore(toggle,nav);
   toggle.addEventListener('click',function(){var open=nav.classList.toggle('bk-open');toggle.setAttribute('aria-expanded',open?'true':'false');});
   nav.querySelectorAll('.menu-group>.menu-parent').forEach(function(parent){
    parent.addEventListener('click',function(e){
     if(window.matchMedia('(max-width: 760px)').matches){e.preventDefault();var group=parent.closest('.menu-group');group.classList.toggle('bk-sub-open');}
    });
   });
  });
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',setup);else setup();
})();
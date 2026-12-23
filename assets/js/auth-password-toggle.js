(function(){
  function addPasswordToggles(){
    document.querySelectorAll('input[type="password"]').forEach(function(input){
      if(input.dataset.eyeToggle==='1') return;
      input.dataset.eyeToggle='1';
      var wrapper=document.createElement('div');
      wrapper.className='password-input-wrap';
      input.parentNode.insertBefore(wrapper,input);
      wrapper.appendChild(input);
      input.style.paddingRight='48px';
      var button=document.createElement('button');
      button.type='button';
      button.className='password-eye-toggle';
      button.style.cssText='position:absolute;right:6px;top:50%;transform:translateY(-50%);width:38px;height:38px;min-width:38px;min-height:38px;display:grid;place-items:center;border:0;border-radius:7px;background:transparent;color:#66756b;cursor:pointer;padding:8px;z-index:5;line-height:1;';
      button.setAttribute('aria-label','Show password');
      button.setAttribute('aria-pressed','false');
      button.title='Show password';
      function icon(showing){
        button.innerHTML=showing
          ? '<svg style="display:block;width:21px;height:21px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0112 5c6.4 0 10 7 10 7a17 17 0 01-3.1 3.7M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1 0 1.9-.2 2.8-.5"/></svg>'
          : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
      }
      icon(false);
      button.addEventListener('click',function(){
        var showing=input.type==='password';
        input.type=showing?'text':'password';
        button.setAttribute('aria-label',showing?'Hide password':'Show password');
        button.setAttribute('aria-pressed',showing?'true':'false');
        button.title=showing?'Hide password':'Show password';
        icon(showing);
        input.focus();
      });
      wrapper.appendChild(button);
    });
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',addPasswordToggles);
  else addPasswordToggles();
})();
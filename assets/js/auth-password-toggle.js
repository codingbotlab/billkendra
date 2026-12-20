(function(){
  function addPasswordToggles(){
    document.querySelectorAll('input[type="password"]').forEach(function(input){
      if(input.dataset.eyeToggle==='1') return;
      input.dataset.eyeToggle='1';
      var field=input.closest('.field')||input.parentElement;
      if(!field) return;
      field.classList.add('password-field');
      input.style.paddingRight='48px';
      var button=document.createElement('button');
      button.type='button';
      button.className='password-eye-toggle';
      button.setAttribute('aria-label','Show password');
      button.setAttribute('aria-pressed','false');
      button.title='Show password';
      button.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
      button.addEventListener('click',function(){
        var showing=input.type==='password';
        input.type=showing?'text':'password';
        button.setAttribute('aria-label',showing?'Hide password':'Show password');
        button.setAttribute('aria-pressed',showing?'true':'false');
        button.title=showing?'Hide password':'Show password';
        button.classList.toggle('is-visible',showing);
        input.focus();
      });
      field.appendChild(button);
    });
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',addPasswordToggles);
  else addPasswordToggles();
})();
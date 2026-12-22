
/* Recalculate OpenLayers after viewport changes (phone rotation / split-screen). */
(function(){
  let raf=0;
  window.addEventListener('resize',function(){
    if(raf)cancelAnimationFrame(raf);
    raf=requestAnimationFrame(function(){
      if(window.bhuMap&&typeof window.bhuMap.updateSize==='function')window.bhuMap.updateSize();
      if(typeof bhuMap!=='undefined'&&bhuMap&&typeof bhuMap.updateSize==='function')bhuMap.updateSize();
      if(window.pimsMap&&typeof window.pimsMap.invalidateSize==='function')window.pimsMap.invalidateSize({pan:false});
    });
  },{passive:true});
})();

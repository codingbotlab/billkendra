(function(){
  function enhanceMobileTables(){
    if(!window.matchMedia('(max-width:760px)').matches)return;
    document.querySelectorAll('.tablewrap table, .table-wrap table, .table-responsive table, .table-container table, .data-table-wrap table').forEach(function(table){
      if(table.dataset.mobileCards==='1')return;
      const head=table.tHead;
      if(!head||!head.rows.length)return;
      const labels=Array.from(head.rows[head.rows.length-1].cells).map(function(cell){
        const clone=cell.cloneNode(true);
        clone.querySelectorAll('input,select,button').forEach(function(el){el.remove()});
        return clone.textContent.trim().replace(/\s+/g,' ')||'Detail';
      });
      Array.from(table.tBodies).forEach(function(body){
        Array.from(body.rows).forEach(function(row){
          if(row.classList.contains('detail-row'))return;
          const cells=Array.from(row.cells);
          if(cells.length===1&&cells[0].colSpan>1){row.classList.add('bk-card-message');return;}
          cells.forEach(function(cell,index){
            if(cell.colSpan>1)return;
            cell.setAttribute('data-label',labels[index]||('Field '+(index+1)));
          });
          row.classList.add('bk-mobile-card');
        });
      });
      table.classList.add('bk-mobile-cards');
      table.dataset.mobileCards='1';
    });
  }
  enhanceMobileTables();
  window.addEventListener('resize',enhanceMobileTables,{passive:true});
  document.addEventListener('DOMContentLoaded',enhanceMobileTables);
})();
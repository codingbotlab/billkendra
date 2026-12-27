(function(){
  if (window.BKMobileCardsReady) return;
  window.BKMobileCardsReady = true;

  function isMobile(){return window.matchMedia('(max-width:820px)').matches;}

  function enhanceMobileTables(){
    if(!isMobile())return;
    document.querySelectorAll('.tablewrap table, .table-wrap table, .table-responsive table, .table-container table, .data-table-wrap table').forEach(function(table){
      if(table.closest('.no-mobile-cards') || table.dataset.noMobileCards==='1')return;
      const head=table.tHead;
      if(!head||!head.rows.length)return;
      const labels=Array.from(head.rows[head.rows.length-1].cells).map(function(cell){
        const clone=cell.cloneNode(true);
        clone.querySelectorAll('input,select,button').forEach(function(el){el.remove()});
        return clone.textContent.trim().replace(/\\s+/g,' ')||'Detail';
      });
      Array.from(table.tBodies).forEach(function(body){
        Array.from(body.rows).forEach(function(row){
          if(row.classList.contains('detail-row'))return;
          if(row.hidden || row.style.display==='none'){
            row.classList.add('bk-card-hidden');
            return;
          }
          row.classList.remove('bk-card-hidden');
          const cells=Array.from(row.cells);
          if(cells.length===1&&cells[0].colSpan>1){row.classList.add('bk-card-message');return;}
          cells.forEach(function(cell,index){
            if(cell.hidden || cell.style.display==='none'){
              cell.classList.add('bk-card-cell-hidden');
              return;
            }
            cell.classList.remove('bk-card-cell-hidden');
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

  function enhanceMobileFilters(){
    if(!isMobile())return;
    document.querySelectorAll('#productTable').forEach(function(table){
      if(table.dataset.mobileFilters==='1')return;
      const header=table.tHead&&table.tHead.rows[0];
      if(!header)return;
      const inputs=Array.from(header.querySelectorAll('input[type="search"]'));
      if(!inputs.length)return;
      const details=document.createElement('details');
      details.className='bk-mobile-filter';
      const summary=document.createElement('summary');
      summary.textContent='Column Filters ('+inputs.length+')';
      const grid=document.createElement('div');
      grid.className='bk-mobile-filter-grid';
      inputs.forEach(function(input,index){
        const label=document.createElement('label');
        label.className='bk-mobile-filter-field';
        const title=document.createElement('span');
        title.textContent=(input.getAttribute('aria-label')||('Column '+(index+1))).replace(/^Filter\\s*/i,'');
        label.appendChild(title);
        label.appendChild(input);
        grid.appendChild(label);
      });
      details.appendChild(summary);
      details.appendChild(grid);
      const wrap=table.closest('.tablewrap,.table-wrap,.table-responsive,.table-container,.data-table-wrap');
      const panel=wrap&&wrap.closest('.panel');
      if(panel)panel.insertBefore(details,wrap);else table.parentNode.insertBefore(details,table);
      table.dataset.mobileFilters='1';
    });
  }

  function runMobileEnhancements(){enhanceMobileTables();enhanceMobileFilters();}
  runMobileEnhancements();
  if(window.MutationObserver){
    const observer=new MutationObserver(function(){runMobileEnhancements();});
    observer.observe(document.documentElement,{childList:true,subtree:true,attributes:true,attributeFilter:['style','hidden','class']});
  }
  window.BKEnhanceMobileTables=runMobileEnhancements;
  window.addEventListener('resize',runMobileEnhancements,{passive:true});
  document.addEventListener('DOMContentLoaded',runMobileEnhancements);
})();
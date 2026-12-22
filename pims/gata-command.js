/* PIMS Gata -> Kulava command mapping */
/* Put the plot-assignment register in the full-width map content, not the narrow GIS tool rail. */
(function(){
  const panel=document.getElementById('pims-gata-command-panel');
  const mapWrap=document.querySelector('.bhu-wrap');
  if(panel&&mapWrap) mapWrap.insertAdjacentElement('afterend',panel);
})();
var pimsGataData={plots:[],villages:[],kulavas:[],parcel_index:[],stats:{},total_count:0,page:1,page_size:50,total_pages:1};
var pimsGataLoading=false;
var pimsGataPage=1;
var pimsGataRequestToken=0;
var pimsGataSearchTimer=null;

async function pimsGataLoad(resetPage=false){
  if(resetPage)pimsGataPage=1;
  const token=++pimsGataRequestToken;
  const ch=pimsGataCurrentChuki();
  const village=document.getElementById('pims-gata-village-filter')?.value||'';
  const q=(document.getElementById('pims-gata-search')?.value||'').trim();
  const pageSize=window.innerWidth<=560?50:100;
  const qs=new URLSearchParams({page:String(pimsGataPage),page_size:String(pageSize)});
  if(ch)qs.set('chuki',ch);
  if(village)qs.set('village',village);
  if(q)qs.set('q',q);
  const stats=document.getElementById('pims-gata-stats');
  if(stats)stats.textContent='डेटाबेस से गाटा पेज लोड हो रहा है…';
  pimsGataLoading=true;
  try{
    const data=await api('/api/gis/gata-command?'+qs.toString());
    if(token!==pimsGataRequestToken)return;
    pimsGataData=data||pimsGataData;
    pimsGataPage=Number(pimsGataData.page)||1;
    pimsGataRender();
  }catch(e){
    if(token===pimsGataRequestToken&&stats)stats.textContent='गाटा सूची लोड नहीं हुई: '+e.message;
  }finally{
    if(token===pimsGataRequestToken)pimsGataLoading=false;
  }
}
function pimsGataSearchDebounced(){
  if(pimsGataSearchTimer)clearTimeout(pimsGataSearchTimer);
  pimsGataSearchTimer=setTimeout(()=>pimsGataLoad(true),300);
}

function pimsGataCurrentChuki(){
  return document.getElementById('bhu-chuki')?.value||'';
}

function pimsGataRender(){
  const data=pimsGataData||{},plots=data.plots||[],villages=data.villages||[],kulavas=data.kulavas||[];
  const ch=pimsGataCurrentChuki();
  const villageSel=document.getElementById('pims-gata-village-filter');
  const importSel=document.getElementById('pims-gata-import-village');
  const available=villages.filter(v=>!ch||v.chuki===ch);
  if(villageSel){
    const old=villageSel.value;
    villageSel.innerHTML='<option value="">इस चौकी के सभी गाँव</option>'+
      available.map(v=>'<option value="'+bhuEsc(v.name)+'">'+bhuEsc(v.name)+' · '+Number(v.listed_plot_count||0)+' गाटा</option>').join('');
    if(available.some(v=>v.name===old))villageSel.value=old;
    else if(old)villageSel.value='';
  }
  if(importSel){
    const old=importSel.value;
    importSel.innerHTML=available.map(v=>'<option value="'+bhuEsc(v.village_id)+'">'+bhuEsc(v.name)+' · '+(v.chuki==='Mundakheri'?'मुंडाखेड़ी':'उमरी')+'</option>').join('');
    if(available.some(v=>v.village_id===old))importSel.value=old;
  }
  const total=Number(data.total_count||0),page=Number(data.page||1),pageSize=Number(data.page_size||50);
  const pageCount=Math.max(1,Number(data.total_pages||1));
  const from=total?(page-1)*pageSize+1:0,to=Math.min(total,page*pageSize);
  const stats=document.getElementById('pims-gata-stats'),st=data.stats||{};
  if(stats)stats.textContent='कुल गाटा: '+Number(st.plot_numbers_listed??total).toLocaleString('en-IN')+
    ' · चुने कुलावे: '+Number(st.assigned||0).toLocaleString('en-IN')+
    ' · आपकी पुष्टि: '+Number(st.confirmed||0).toLocaleString('en-IN')+
    ' · मैप में प्लॉट: '+Number(st.plot_geometries||0).toLocaleString('en-IN')+
    ' · इस पेज पर: '+plots.length+' रिकॉर्ड';
  const table=document.getElementById('pims-gata-table');
  if(table){
    const rows=plots.map(p=>{
      const selectedKulava=kulavas.find(k=>k.id===p.assigned_kulava_id);
      const initialOption=selectedKulava?
        '<option value="'+bhuEsc(selectedKulava.id)+'" selected>'+bhuEsc(selectedKulava.canal+' · कुलावा '+selectedKulava.kulava_no)+'</option>':
        '<option value="">— कुलावा चुनें —</option>';
      const status=Number(p.is_confirmed)===1?
        '<span class="pims-gata-confirmed">पुष्टि ✓</span>':
        (p.assigned_kulava_id?'<span class="pims-gata-pending">पुष्टि बाकी</span>':'<span>कुलावा बाकी</span>');
      const action=p.assigned_kulava_id?
        '<button class="btn '+(Number(p.is_confirmed)===1?'':'primary')+'" data-pims-confirm="'+bhuEsc(p.id)+'" data-confirm="'+(Number(p.is_confirmed)===1?'false':'true')+'">'+
        (Number(p.is_confirmed)===1?'पुष्टि हटाएँ':'पुष्टि / साइन')+'</button>':
        '<button class="btn" disabled>पहले कुलावा चुनें</button>';
      return '<tr><td>'+bhuEsc(p.village)+'</td><td><b>'+bhuEsc(p.gata_no)+'</b></td>'+
        '<td>'+bhuEsc(p.khata_numbers||'—')+'</td><td>'+bhuEsc(p.area_hectare??'—')+'</td>'+
        '<td><select data-pims-assign="'+bhuEsc(p.id)+'" data-pims-chuki="'+bhuEsc(p.chuki)+'" data-selected-kulava="'+bhuEsc(p.assigned_kulava_id||'')+'">'+initialOption+'</select></td>'+
        '<td>'+status+'<div>'+action+'</div></td>'+
        '<td>'+(Number(p.geometry_count)>0?'<span class="pims-gata-pending">टाइल सीमा · सत्यापन बाकी ('+Number(p.geometry_count)+')</span>':'<span class="pims-gata-pending">सीमा बाकी</span>')+'</td></tr>';
    }).join('');
    table.innerHTML=plots.length?
      '<table><thead><tr><th>गाँव</th><th>गाटा</th><th>खाता</th><th>क्षेत्रफल</th><th>कुलावा आवंटन</th><th>पुष्टि</th><th>नक्शा</th></tr></thead><tbody>'+rows+'</tbody></table>':
      '<p>इस खोज में गाटा नंबर नहीं मिला। गाँव या गाटा नंबर बदलकर खोजें।</p>';
    table.querySelectorAll('[data-pims-assign]').forEach(el=>{
      el.addEventListener('focus',()=>{
        if(el.dataset.optionsLoaded==='1')return;
        const selected=el.dataset.selectedKulava||'';
        const choices=kulavas.filter(k=>k.chuki===el.dataset.pimsChuki).map(k=>
          '<option value="'+bhuEsc(k.id)+'">'+bhuEsc(k.canal+' · कुलावा '+k.kulava_no+' · '+(k.bank||''))+'</option>').join('');
        el.innerHTML='<option value="">— कुलावा चुनें —</option>'+choices;
        el.value=selected;el.dataset.optionsLoaded='1';
      },{once:true});
      el.addEventListener('change',()=>pimsGataAssign(el.dataset.pimsAssign,el.value));
    });
    table.querySelectorAll('[data-pims-confirm]').forEach(el=>el.addEventListener('click',()=>pimsGataConfirm(el.dataset.pimsConfirm,el.dataset.confirm==='true')));
  }
  const pager=document.getElementById('pims-gata-pagination');
  if(pager){
    pager.innerHTML=total?
      '<span>रिकॉर्ड '+from.toLocaleString('en-IN')+'–'+to.toLocaleString('en-IN')+' / '+total.toLocaleString('en-IN')+' · पेज '+page+'/'+pageCount+'</span>'+
      '<button class="btn" '+(page<=1?'disabled':'')+' onclick="pimsGataPageBy(-1)">पिछला</button>'+
      '<button class="btn" '+(page>=pageCount?'disabled':'')+' onclick="pimsGataPageBy(1)">अगला</button>':
      '<span>कोई रिकॉर्ड नहीं</span>';
  }
  const draw=document.getElementById('pims-gata-draw-select');
  if(draw){
    const old=draw.value;
    draw.innerHTML='<option value="">सीमा बनाने के लिए गाटा चुनें</option>'+
      plots.map(p=>'<option value="'+bhuEsc(p.id)+'">'+bhuEsc(p.village+' · गाटा '+p.gata_no)+'</option>').join('');
    if(plots.some(p=>p.id===old))draw.value=old;
  }
  const index=document.getElementById('pims-gata-index-summary');
  if(index){
    const indexed=data.parcel_index||[];
    const pending=available.filter(v=>Number(v.listed_plot_count||0)===0);
    index.innerHTML=(indexed.length?'<p>दूसरे स्रोतों के गाँव-वार कुल गाटा आँकड़े (ये प्लॉट नंबर नहीं हैं):</p>'+
      '<ul>'+indexed.map(x=>'<li>'+bhuEsc(x.subject_name)+' — '+bhuEsc(x.title)+' <span class="pims-gata-pending">· केवल इंडेक्स कुल</span></li>').join('')+'</ul>':
      '<p>गाँव-वार गाटा इंडेक्स सारांश उपलब्ध नहीं।</p>')+
      (pending.length?'<p class="pims-gata-pending">गाटा नंबर / कोड मिलान लंबित: '+pending.map(v=>bhuEsc(v.name)).join(', ')+'</p>':'');
  }
}

function pimsGataPageBy(delta){
  const target=Number(pimsGataData.page||1)+delta;
  if(target<1||target>Number(pimsGataData.total_pages||1))return;
  pimsGataPage=target;return pimsGataLoad();
}

async function pimsGataAssign(plotId,kulavaId){
  try{
    await api('/api/gis/gata-command',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({plot_id:plotId,kulava_id:kulavaId||null,confirm:false})});
    await pimsGataLoad();
    bhuMsg('कुलावा चयन डेटाबेस में सेव हुआ। सही होने पर पुष्टि / साइन दबाएँ।');
  }catch(e){bhuMsg('गाटा-कुलावा चयन सेव नहीं हुआ: '+e.message);}
}

async function pimsGataConfirm(plotId,confirm){
  const p=(pimsGataData.plots||[]).find(x=>x.id===plotId);
  if(!p)return;
  try{
    await api('/api/gis/gata-command',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({plot_id:plotId,kulava_id:p.assigned_kulava_id,confirm:confirm,
        confirmation_note:confirm?'User-confirmed plot to kulava command assignment':'Confirmation withdrawn'})});
    await pimsGataLoad();
    if(document.getElementById('section-map')?.classList.contains('active') && typeof bhuMap!=='undefined' && bhuMap) await bhuLoad();
    bhuMsg(confirm?'गाटा-कुलावा मैपिंग पुष्ट हुई। उपलब्ध वास्तविक प्लॉट सीमा कमांड एरिया में आई।':'पुष्टि हटाई गई।');
  }catch(e){bhuMsg('पुष्टि सेव नहीं हुई: '+e.message);}
}

async function pimsGataImport(){
  const villageId=document.getElementById('pims-gata-import-village')?.value;
  const raw=document.getElementById('pims-gata-import-numbers')?.value||'';
  const nums=raw.split(/[\n,;]+/).map(x=>x.trim()).filter(Boolean);
  if(!villageId||!nums.length)return bhuMsg('गाँव चुनें और वास्तविक गाटा नंबर डालें।');
  try{
    const r=await api('/api/gis/gata-register/import',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({village_id:villageId,gata_numbers:nums,
        source_ref:'User supplied village gata list; official record verification pending'})});
    document.getElementById('pims-gata-import-numbers').value='';
    await pimsGataLoad(true);
    bhuMsg(r.village+': '+r.added+' नए गाटा नंबर जोड़े; '+r.already_present+' पहले से मौजूद थे।');
  }catch(e){bhuMsg('गाटा सूची आयात नहीं हुई: '+e.message);}
}

async function pimsGataRebuild(){
  try{
    const r=await api('/api/gis/command-areas/rebuild',{method:'POST',headers:{'Content-Type':'application/json'},body:'{}'});
    await bhuLoad();
    bhuMsg(r.command_area_features+' कमांड एरिया फीचर बने। केवल पुष्टि + वास्तविक पॉलीगॉन वाले गाटे शामिल हैं।');
  }catch(e){bhuMsg('कमांड एरिया रिफ्रेश नहीं हुआ: '+e.message);}
}

async function pimsGataDrawBoundary(){
  const pid=document.getElementById('pims-gata-draw-select')?.value;
  const p=(pimsGataData.plots||[]).find(x=>x.id===pid);
  const layer=bhuObjects['LAYER-DEFAULT-GATA'];
  if(!p)return bhuMsg('पहले गाटा चुनें।');
  if(!layer||!bhuMap)return bhuMsg('गाटा GIS लेयर/नक्शा उपलब्ध नहीं।');
  layer.meta.visible=1;layer.layer.setVisible(true);
  try{await api('/api/gis/layers/update',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:layer.meta.id,visible:true})});}
  catch(e){return bhuMsg('गाटा लेयर चालू नहीं हुई: '+e.message);}
  bhuDrawStop();
  if(bhuModify){bhuMap.removeInteraction(bhuModify);bhuModify=null;}
  bhuActive=layer.meta.id;bhuRender();
  bhuDraw=new ol.interaction.Draw({source:layer.source,type:'Polygon'});
  bhuMap.addInteraction(bhuDraw);
  bhuDraw.on('drawend',async e=>{
    const ring=e.feature.getGeometry().getCoordinates()[0];
    const coords=ring.map(pt=>{const ll=ol.proj.toLonLat(pt);return [ll[1],ll[0]];});
    layer.source.removeFeature(e.feature);
    try{
      await api('/api/gis/features',{method:'POST',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({layer_id:layer.meta.id,feature_name:p.village+' · गाटा '+p.gata_no,
          chuki:p.chuki,village_name:p.village,gata_record_id:p.id,gata_no:p.gata_no,
          khata_no:p.khata_numbers,area_hectare:p.area_hectare,
          verification_status:'manual_trace_pending_official_verification',
          source_ref:'PIMS-GATA-MANUAL:'+p.id,coordinates:coords,
          properties:{geometry_kind:'Polygon',geometry_source:'manual_digitization',
            boundary_status:'manual_trace_not_officially_verified',plot_register_id:p.id}})});
      bhuDrawStop();await bhuLoad();
      bhuMsg('गाटा '+p.gata_no+' की सीमा सेव हुई। यह मैनुअल ट्रेस है, सरकारी प्रमाणित सीमा नहीं।');
    }catch(err){bhuDrawStop();bhuMsg('गाटा सीमा सेव नहीं हुई: '+err.message);}
  });
  bhuMsg('गाटा '+p.village+' / '+p.gata_no+' की सीमा क्लिक करके बनाएं; डबल-क्लिक से पूरा करें। प्रमाणित नक्शे को आधार बनाएं।');
}

function pimsGataExport(){
  const cols=['Chuki','Village','Gata No','Khata No','Area Hectare','Assigned Kulava ID','Confirmed','Source Status'];
  const data=[cols,...(pimsGataData.plots||[]).map(p=>[p.chuki,p.village,p.gata_no,p.khata_numbers,p.area_hectare,p.assigned_kulava_id,p.is_confirmed,p.source_status])];
  const csv='\ufeff'+data.map(r=>r.map(v=>'"'+String(v??'').replace(/"/g,'""')+'"').join(',')).join('\r\n');
  const a=document.createElement('a'),u=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'}));
  a.href=u;a.download='PIMS-Gata-Kulava-Register.csv';a.click();URL.revokeObjectURL(u);
}

/* Color actual Gata / command polygons by assigned Kulava. */
if(typeof window.bhuFeatureStyle==='function'){
  const __pimsBaseFeatureStyle=window.bhuFeatureStyle;
  window.bhuFeatureStyle=function(f,l){
    const st=__pimsBaseFeatureStyle(f,l);
    if((l.layer_key==='GATA_FIELD'||l.layer_key==='KULAVA_COMMAND_AREA')&&f.get('kulava_id')){
      const colors=['#0f766e','#7c3aed','#c2410c','#0369a1','#be123c','#4d7c0f','#a16207','#4338ca','#0e7490','#9d174d'];
      const k=String(f.get('kulava_id'));let h=0;for(let i=0;i<k.length;i++)h=(h*31+k.charCodeAt(i))>>>0;
      const col=colors[h%colors.length];
      return new ol.style.Style({stroke:new ol.style.Stroke({color:col,width:2}),
        fill:new ol.style.Fill({color:col+'30'}),
        image:new ol.style.Circle({radius:5,fill:new ol.style.Fill({color:col})}),
        text:new ol.style.Text({text:String(f.get('featureName')||''),font:'11px sans-serif',
          fill:new ol.style.Fill({color:'#172033'}),stroke:new ol.style.Stroke({color:'#fff',width:3})})});
    }
    return st;
  };
}

/* Keep the Gata panel updated after map refresh and Chuki changes. */
if(typeof window.bhuLoad==='function'){
  const __pimsBhuLoad=window.bhuLoad;
  window.bhuLoad=async function(){await __pimsBhuLoad.apply(this,arguments);await pimsGataLoad();};
}
if(typeof window.bhuChukiChanged==='function'){
  const __pimsChukiChanged=window.bhuChukiChanged;
  window.bhuChukiChanged=function(){__pimsChukiChanged.apply(this,arguments);const vs=document.getElementById('pims-gata-village-filter');if(vs)vs.value='';pimsGataLoad(true);};
}
pimsGataLoad();

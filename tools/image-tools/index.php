<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
?>
<!doctype html>
<html lang="en">
<head>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#f7f8fc">
<title>Image Resizer & Compressor | BillKendra Tools</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:1120px;margin:auto;padding:26px 20px 55px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:42px;gap:15px}.brand{font-size:19px;font-weight:800}.brand span{color:#5368df}.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}
.eyebrow{font-size:12px;color:#5868d8;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,43px);letter-spacing:-1.5px;margin:8px 0}.sub{color:#667085;line-height:1.6;margin:0 0 25px}
.drop{background:#fff;border:2px dashed #cfd5e5;border-radius:16px;padding:30px 18px;text-align:center;cursor:pointer;transition:.15s}.drop:hover,.drop.drag{border-color:#6576df;background:#f8f9ff}.drop strong{display:block;font-size:16px;margin:8px 0}.drop p{margin:0;color:#7c879b;font-size:13px}.upload-icon{font-size:30px;color:#6576df}.drop input{display:none}
.workspace{display:grid;grid-template-columns:340px minmax(0,1fr);gap:15px;margin-top:16px;align-items:start}.panel{background:#fff;border:1px solid #e6e9f1;border-radius:16px;padding:17px;min-width:0}.panel h2{font-size:15px;margin:0 0 15px}.group{padding:0 0 15px;margin-bottom:15px;border-bottom:1px solid #edf0f5}.group:last-child{border:0;padding:0;margin:0}.group-title{font-size:11px;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:#7b8497;margin-bottom:11px}
.fields{display:grid;grid-template-columns:1fr 1fr;gap:10px}.field label{display:block;font-size:11px;font-weight:700;color:#667085;margin-bottom:6px}.field input,.field select{width:100%;border:1px solid #e1e5ee;border-radius:9px;padding:10px;font:13px inherit;color:#172033;background:#fff;min-height:40px;outline:none}.field input:focus,.field select:focus{border-color:#8794e8;box-shadow:0 0 0 3px #5368df18}
.check{display:flex;align-items:center;gap:8px;font-size:12px;color:#586174;margin-top:10px}.check input{accent-color:#5368df}
.range-row{display:flex;align-items:center;gap:10px}.range-row input{flex:1;accent-color:#5368df}.range-row output{font-size:12px;font-weight:700;min-width:40px;text-align:right}
.btn{border:1px solid #e1e5ee;background:#fff;border-radius:9px;padding:10px 13px;font:600 13px inherit;color:#46536b;cursor:pointer}.btn.primary{background:#202b49;color:#fff;border-color:#202b49}.btn:disabled{opacity:.45;cursor:not-allowed}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
.preview-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px}.preview-head strong{font-size:14px}.preview-head span{font-size:11px;color:#8992a3}
.preview{min-height:300px;border-radius:12px;border:1px solid #e9ecf3;background-color:#f8f9fc;background-image:linear-gradient(45deg,#e9ecf3 25%,transparent 25%),linear-gradient(-45deg,#e9ecf3 25%,transparent 25%),linear-gradient(45deg,transparent 75%,#e9ecf3 75%),linear-gradient(-45deg,transparent 75%,#e9ecf3 75%);background-size:20px 20px;background-position:0 0,0 10px,10px -10px,-10px 0;display:grid;place-items:center;padding:12px;overflow:hidden}
.preview img{display:none;max-width:100%;max-height:440px;object-fit:contain}.placeholder{font-size:13px;color:#929bad;text-align:center}
.info{font-size:12px;color:#778196;line-height:1.6;margin-top:12px}.status{display:none;margin-top:12px;padding:11px 13px;border-radius:10px;font-size:12px;line-height:1.5}.status.good{display:block;background:#eaf8f0;color:#087443}.status.bad{display:block;background:#fff0ef;color:#b42318}
@media(max-width:820px){.workspace{grid-template-columns:1fr}.wrap{padding:20px 14px 40px}.top{margin-bottom:30px}.preview{min-height:220px}}
</style>
</head>
<body>
<div class="wrap">
<header class="top"><div class="brand">Bill<span>Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><a class="back" href="../">← Tools Center</a></header>
<main>
<div class="eyebrow">Image utility</div><h1>Image Resizer & Compressor</h1><p class="sub">Resize, crop and compress images. Preview the result and download it directly to your device.</p>
<label class="drop" id="drop">
<input type="file" id="file" accept="image/*">
<span class="upload-icon">▧</span><strong>Choose an image or drag it here</strong><p>JPG, PNG, WebP and other browser-supported images</p>
</label>
<div class="workspace">
<section class="panel">
<h2>Image settings</h2>
<div class="group">
<div class="group-title">Resize</div>
<div class="fields">
<div class="field"><label for="width">Width (px)</label><input id="width" type="number" min="1" max="12000" placeholder="Width"></div>
<div class="field"><label for="height">Height (px)</label><input id="height" type="number" min="1" max="12000" placeholder="Height"></div>
</div>
<label class="check"><input type="checkbox" id="lock" checked> Maintain aspect ratio</label>
</div>
<div class="group">
<div class="group-title">Crop (from center)</div>
<div class="fields">
<div class="field"><label for="cropWidth">Crop width (px)</label><input id="cropWidth" type="number" min="1" placeholder="Original width"></div>
<div class="field"><label for="cropHeight">Crop height (px)</label><input id="cropHeight" type="number" min="1" placeholder="Original height"></div>
</div>
<p class="info">Leave both fields blank to keep the full image. Crop area is taken from the center.</p>
</div>
<div class="group">
<div class="group-title">Output format</div>
<div class="field"><label for="format">Format</label><select id="format"><option value="image/jpeg">JPG</option><option value="image/webp">WebP</option><option value="image/png">PNG</option></select></div>
<div style="margin-top:12px" class="field"><label for="quality">Quality (JPG / WebP)</label><div class="range-row"><input id="quality" type="range" min="10" max="100" value="85"><output id="qualityValue">85%</output></div></div>
</div>
<div class="actions"><button class="btn primary" id="process" type="button" disabled>Apply changes</button><button class="btn" id="reset" type="button" disabled>Reset settings</button></div>
<div class="status" id="status" role="status" aria-live="polite"></div>
</section>
<section class="panel">
<div class="preview-head"><strong>Preview</strong><span id="dimensions">No image selected</span></div>
<div class="preview"><span class="placeholder" id="placeholder">Your image preview will appear here</span><img id="preview" alt="Processed image preview"></div>
<div class="info" id="fileInfo">Select an image to view its dimensions and file size.</div>
<div class="actions"><button class="btn primary" id="download" type="button" disabled>Download image</button></div>
</section>
</div>
<p class="info">Privacy: image processing happens locally in your browser. Your images are not uploaded. Animated images are exported as a still image of the first frame.</p>
</main>
</div>
<script>
(() => {
 const $=id=>document.getElementById(id);
 const fileInput=$('file'),drop=$('drop'),preview=$('preview'),placeholder=$('placeholder');
 let source=null,sourceUrl=null,outputUrl=null,originalName='image',originalType='',naturalW=0,naturalH=0;
 const setStatus=(kind,msg)=>{const el=$('status');el.className='status '+kind;el.textContent=msg;};
 const clearStatus=()=>{$('status').className='status';$('status').textContent='';};
 const revoke=url=>{if(url)URL.revokeObjectURL(url);};
 const updateQuality=()=>$('qualityValue').textContent=$('quality').value+'%';
 const updatePreview=(blob,w,h)=>{
  revoke(outputUrl);outputUrl=URL.createObjectURL(blob);preview.src=outputUrl;preview.style.display='block';placeholder.style.display='none';
  $('dimensions').textContent=w+' × '+h+' px';
  $('fileInfo').textContent='Output: '+(blob.size/1024).toFixed(1)+' KB';
  $('download').disabled=false;
 };
 const loadFile=file=>{
  clearStatus();
  if(!file||!file.type.startsWith('image/')){setStatus('bad','Please select a supported image file.');return;}
  const url=URL.createObjectURL(file),img=new Image();
  img.onload=()=>{
   revoke(sourceUrl);sourceUrl=url;source=img;originalName=(file.name||'image').replace(/\.[^.]+$/,'');originalType=file.type;naturalW=img.naturalWidth;naturalH=img.naturalHeight;
   $('width').value=naturalW;$('height').value=naturalH;$('cropWidth').value='';$('cropHeight').value='';
   $('fileInfo').textContent='Original: '+naturalW+' × '+naturalH+' px · '+(file.size/1024).toFixed(1)+' KB';
   $('dimensions').textContent=naturalW+' × '+naturalH+' px';
   $('process').disabled=false;$('reset').disabled=false;
   process();
  };
  img.onerror=()=>{revoke(url);setStatus('bad','This image format could not be opened by your browser. Try JPG, PNG or WebP.');};
  img.src=url;
 };
 const process=()=>{
  if(!source)return;
  clearStatus();
  let sw=naturalW,sh=naturalH,cw=Number($('cropWidth').value)||sw,ch=Number($('cropHeight').value)||sh;
  if((!$('cropWidth').value)!==(!$('cropHeight').value)){setStatus('bad','Enter both crop width and crop height, or leave both blank.');return;}
  if(!Number.isFinite(cw)||!Number.isFinite(ch)||cw<1||ch<1||cw>sw||ch>sh){setStatus('bad','Crop dimensions must be within the original image size ('+sw+' × '+sh+').');return;}
  const sx=Math.floor((sw-cw)/2),sy=Math.floor((sh-ch)/2);
  let w=Number($('width').value),h=Number($('height').value);
  if(!Number.isInteger(w)||!Number.isInteger(h)||w<1||h<1||w>12000||h>12000){setStatus('bad','Enter valid output width and height between 1 and 12,000 pixels.');return;}
  if($('lock').checked){
   const ratio=cw/ch;
   if(document.activeElement===$('height'))w=Math.max(1,Math.round(h*ratio));
   else h=Math.max(1,Math.round(w/ratio));
   $('width').value=w;$('height').value=h;
  }
  const canvas=document.createElement('canvas');canvas.width=w;canvas.height=h;
  const ctx=canvas.getContext('2d');
  if($('format').value==='image/jpeg'){ctx.fillStyle='#ffffff';ctx.fillRect(0,0,w,h);}
  ctx.drawImage(source,sx,sy,cw,ch,0,0,w,h);
  const mime=$('format').value,quality=Number($('quality').value)/100;
  canvas.toBlob(blob=>{
   if(!blob){setStatus('bad','Could not create this image. Try another format or smaller dimensions.');return;}
   updatePreview(blob,w,h);$('download').dataset.type=mime;
   setStatus('good','Image processed successfully. Preview is ready to download.');
  },mime,mime==='image/png'?undefined:quality);
 };
 fileInput.addEventListener('change',()=>loadFile(fileInput.files[0]));
 drop.addEventListener('dragover',e=>{e.preventDefault();drop.classList.add('drag');});
 drop.addEventListener('dragleave',()=>drop.classList.remove('drag'));
 drop.addEventListener('drop',e=>{e.preventDefault();drop.classList.remove('drag');if(e.dataTransfer.files[0])loadFile(e.dataTransfer.files[0]);});
 $('width').addEventListener('input',()=>{if(source&&$('lock').checked&&document.activeElement===$('width'))$('height').value=Math.max(1,Math.round(Number($('width').value)*Number($('cropHeight').value||naturalH)/Number($('cropWidth').value||naturalW)));});
 $('height').addEventListener('input',()=>{if(source&&$('lock').checked&&document.activeElement===$('height'))$('width').value=Math.max(1,Math.round(Number($('height').value)*Number($('cropWidth').value||naturalW)/Number($('cropHeight').value||naturalH)));});
 $('quality').addEventListener('input',updateQuality);
 $('process').addEventListener('click',process);
 $('format').addEventListener('change',process);
 $('cropWidth').addEventListener('change',process);$('cropHeight').addEventListener('change',process);
 $('reset').addEventListener('click',()=>{if(!source)return;$('width').value=naturalW;$('height').value=naturalH;$('cropWidth').value='';$('cropHeight').value='';$('lock').checked=true;$('format').value='image/jpeg';$('quality').value=85;updateQuality();process();});
 $('download').addEventListener('click',()=>{if(!outputUrl)return;const ext=$('format').value==='image/jpeg'?'jpg':$('format').value==='image/png'?'png':'webp';const a=document.createElement('a');a.href=outputUrl;a.download=originalName+'-edited.'+ext;document.body.appendChild(a);a.click();a.remove();});
 window.addEventListener('beforeunload',()=>{revoke(sourceUrl);revoke(outputUrl);});
 updateQuality();
})();
</script>

<!-- BillKendra Billing Solution toast -->
<style id="bk-billing-toast-style">
.bk-billing-toast{position:fixed;left:18px;bottom:18px;z-index:99999;display:flex;align-items:center;gap:10px;max-width:calc(100vw - 36px);padding:10px 12px;background:#17233d;color:#fff;border:1px solid rgba(255,255,255,.14);border-radius:14px;box-shadow:0 10px 30px rgba(15,23,42,.24);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
.bk-billing-toast a{display:flex;align-items:center;gap:10px;min-width:0;color:inherit;text-decoration:none}
.bk-billing-toast__mark{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:11px;background:#5368df;color:#fff;font-size:12px;font-weight:900;letter-spacing:-.4px}
.bk-billing-toast__copy{display:flex;flex-direction:column;gap:2px;min-width:0}
.bk-billing-toast__copy strong{font-size:13px;line-height:1.25;font-weight:800;white-space:nowrap}
.bk-billing-toast__copy small{font-size:11px;line-height:1.3;color:#c3cde0;white-space:nowrap}
.bk-billing-toast__close{display:grid;place-items:center;flex:0 0 26px;width:26px;height:26px;margin-left:2px;border:0;border-radius:8px;background:rgba(255,255,255,.1);color:#fff;font-size:18px;line-height:1;cursor:pointer}
.bk-billing-toast__close:hover{background:rgba(255,255,255,.2)}
@media(max-width:520px){.bk-billing-toast{left:10px;bottom:10px;max-width:calc(100vw - 20px);padding:9px 10px}.bk-billing-toast__mark{width:34px;height:34px;flex-basis:34px}.bk-billing-toast__copy strong{font-size:12px}.bk-billing-toast__copy small{font-size:10px}}
@media(prefers-reduced-motion:no-preference){.bk-billing-toast{animation:bk-toast-in .28s ease-out both}@keyframes bk-toast-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}}
</style>
<aside class="bk-billing-toast" id="bkBillingToast" aria-label="BillKendra Billing Solution">
  <a href="https://billkendra.com/" aria-label="Visit BillKendra Billing Solution">
    <span class="bk-billing-toast__mark" aria-hidden="true">BK</span>
    <span class="bk-billing-toast__copy"><strong>BillKendra</strong><small>Billing Solution · GST · Stock · Reports</small></span>
  </a>
  <button class="bk-billing-toast__close" type="button" aria-label="Close BillKendra message" title="Close">×</button>
</aside>
<script>
(function(){var toast=document.getElementById('bkBillingToast');if(!toast)return;var close=toast.querySelector('.bk-billing-toast__close');if(close)close.addEventListener('click',function(){toast.remove();});})();
</script>

</body>
</html>

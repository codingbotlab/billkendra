<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/pass.php';
bk_tools_pass_require_access();
/** Shared standalone browser-side utility page for additional BillKendra tools. */
$catalog = json_decode(<<<'CATALOG'
{"sales-tax-calculator":{"name":"Sales Tax Calculator","category":"Calculators","description":"Calculate tax amount and final price from a base amount and tax rate."},"simple-interest-calculator":{"name":"Simple Interest Calculator","category":"Calculators","description":"Calculate simple interest and total amount from principal, rate and time."},"compound-interest-calculator":{"name":"Compound Interest Calculator","category":"Calculators","description":"Estimate compound interest with selectable compounding frequency."},"break-even-calculator":{"name":"Break-even Calculator","category":"Calculators","description":"Find the units and sales value needed to cover fixed and variable costs."},"average-calculator":{"name":"Average Calculator","category":"Calculators","description":"Calculate the average, sum, minimum and maximum of a list of numbers."},"gstin-format-checker":{"name":"GSTIN Format Checker","category":"Business","description":"Check the basic GSTIN character pattern locally; not government verification."},"invoice-number-generator":{"name":"Invoice Number Generator","category":"Business","description":"Generate sequential invoice references with a prefix and date."},"stock-reorder-calculator":{"name":"Stock Reorder Calculator","category":"Business","description":"Estimate reorder quantity from current stock, daily usage and lead time."},"markup-calculator":{"name":"Markup Calculator","category":"Business","description":"Calculate selling price and markup from cost and markup percentage."},"cash-denomination-counter":{"name":"Cash Denomination Counter","category":"Business","description":"Count cash totals by entering quantities for common Indian currency notes and coins."},"salary-calculator":{"name":"Salary Calculator","category":"Business","description":"Estimate monthly and annual gross pay from basic pay and allowances."},"business-day-sales-target":{"name":"Business Day Sales Target","category":"Business","description":"Calculate the daily sales target needed to reach a monthly target."},"csv-viewer":{"name":"CSV Viewer","category":"Files","description":"Open and preview CSV text pasted into the tool; no upload required."},"csv-to-json-converter":{"name":"CSV to JSON Converter","category":"Files","description":"Convert CSV rows into JSON objects using the first row as column names."},"json-to-csv-converter":{"name":"JSON to CSV Converter","category":"Files","description":"Convert an array of JSON objects into CSV text."},"image-to-base64":{"name":"Image to Base64","category":"Files","description":"Convert a selected image into a Base64 data URL in your browser."},"text-to-pdf":{"name":"Text to PDF","category":"Files","description":"Create a simple downloadable PDF from text entered in the browser."},"file-size-converter":{"name":"File Size Converter","category":"Files","description":"Convert file sizes between bytes, KB, MB and GB."},"image-dimension-checker":{"name":"Image Dimension Checker","category":"Files","description":"Read an image's width, height and aspect ratio locally."},"text-reverser":{"name":"Text Reverser","category":"Text","description":"Reverse text by characters or by words."},"find-replace":{"name":"Find & Replace","category":"Text","description":"Find text and replace matches with another phrase."},"line-sorter":{"name":"Line Sorter","category":"Text","description":"Sort lines alphabetically or numerically and remove blank lines if desired."},"whitespace-cleaner":{"name":"Whitespace Cleaner","category":"Text","description":"Trim lines and normalize repeated spaces and blank lines."},"character-frequency-counter":{"name":"Character Frequency Counter","category":"Text","description":"Count how often each character appears in entered text."},"add-subtract-dates":{"name":"Add or Subtract Dates","category":"Date & Time","description":"Add or subtract days, weeks or months from a chosen date."},"leap-year-checker":{"name":"Leap Year Checker","category":"Date & Time","description":"Check whether a year is a leap year and see the calendar rule."},"week-number-calculator":{"name":"Week Number Calculator","category":"Date & Time","description":"Find the ISO week number and weekday for a date."},"days-until-birthday":{"name":"Days Until Birthday","category":"Date & Time","description":"Calculate the days remaining until the next occurrence of a date."},"time-calculator":{"name":"Time Calculator","category":"Date & Time","description":"Add or subtract hours and minutes from a starting time."},"regex-tester":{"name":"Regex Tester","category":"Developer","description":"Test a regular expression against sample text in your browser."},"color-converter":{"name":"Color Converter","category":"Developer","description":"Convert HEX colors to RGB and RGB values to HEX."},"css-minifier":{"name":"CSS Minifier","category":"Developer","description":"Remove comments and compress whitespace from CSS text."},"html-formatter":{"name":"HTML Formatter","category":"Developer","description":"Indent and format basic HTML markup for readability."},"sql-formatter":{"name":"SQL Formatter","category":"Developer","description":"Format common SQL clauses onto readable lines."},"image-format-converter":{"name":"Image Format Converter","category":"Files","description":"Convert images to PNG, JPEG or WebP in your browser."},"loan-emi-calculator":{"name":"Loan EMI Calculator","category":"Calculators","description":"Calculate monthly loan EMI, total interest and total repayment from loan amount, annual rate and tenure."},"inventory-valuation-calculator":{"name":"Inventory Valuation Calculator","category":"Business","description":"Estimate current inventory cost value, potential sales value and gross profit from stock quantity and unit prices."},"inventory-turnover-calculator":{"name":"Inventory Turnover Calculator","category":"Business","description":"Calculate how often inventory is sold and replaced, plus estimated days inventory is held."},"cash-flow-forecast-calculator":{"name":"Cash Flow Forecast Calculator","category":"Business","description":"Estimate closing cash balance from opening cash, expected money coming in and money going out."}}
CATALOG
, true, 512, JSON_THROW_ON_ERROR);
$key = isset($_GET['tool']) ? (string)$_GET['tool'] : '';
if (!isset($catalog[$key])) { http_response_code(404); $key = ''; }
$item = $catalog[$key] ?? ['name'=>'Tool not found','category'=>'Tools','description'=>'This tool link is not valid.'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f7f8fc">
<title><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?> | BillKendra Tools</title>
<meta name="description" content="<?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?>">
<style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182238;background:#f7f8fc}*{box-sizing:border-box}body{margin:0}.wrap{max-width:900px;margin:auto;padding:25px 17px 50px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:38px}.brand{font-weight:850;font-size:18px}.brand b{color:#5668db}.back{color:#58647a;text-decoration:none;font-size:13px;font-weight:700}.tag{color:#5868d8;font-size:12px;font-weight:800;letter-spacing:1.3px;text-transform:uppercase}h1{font-size:clamp(29px,5vw,42px);letter-spacing:-1.2px;margin:8px 0}.desc{color:#68748a;line-height:1.6;margin:0}.panel{margin-top:24px;background:#fff;border:1px solid #e5e9f1;border-radius:17px;padding:22px;box-shadow:0 8px 26px #18264a08}.field{margin:13px 0}.field label{display:block;font-size:13px;font-weight:750;margin-bottom:7px}.field input,.field textarea,.field select{width:100%;padding:12px;border:1px solid #dfe4ed;border-radius:10px;background:#fbfcfe;color:#182238;font:inherit;outline-color:#6575df}.field textarea{min-height:190px;resize:vertical}.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:16px}.btn{border:0;border-radius:10px;padding:12px 16px;background:#5365d8;color:#fff;font-weight:750;cursor:pointer}.secondary{background:#edf0ff;color:#4658c4}.result{margin-top:18px;background:#f0f2ff;border-radius:12px;padding:16px}.result strong{display:block;color:#3f51c3;font-size:14px;margin-bottom:8px}.result pre{white-space:pre-wrap;overflow-wrap:anywhere;margin:0;color:#293552;font:13px/1.55 ui-monospace,monospace}.error{color:#b42318;font-size:12px;margin-top:10px;min-height:18px}.hint{font-size:12px;color:#7d8799;line-height:1.5;margin-top:8px}footer{text-align:center;color:#8992a3;font-size:12px;padding:28px 12px}@media(max-width:620px){.wrap{padding:20px 14px 40px}.top{margin-bottom:28px}.panel{padding:17px}.grid{grid-template-columns:1fr}}
</style></head><body><div class="wrap">
<header class="top"><div class="brand">Bill<b>Kendra</b> <span style="color:#9aa2b2;font-weight:600">/ <?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?></span></div><a class="back" href="/tools/">← All tools</a></header>
<main><div class="tag"><?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?> · Free browser tool</div><h1><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></h1><p class="desc"><?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?></p>
<section class="panel" id="app"><div id="fields"></div><div class="actions"><button class="btn" id="run" type="button">Run tool</button><button class="btn secondary" id="reset" type="button">Reset</button></div><div class="error" id="error" role="alert"></div><div class="result" aria-live="polite"><strong>Result</strong><pre id="output">Enter your details and select Run tool.</pre><div class="actions"><button class="btn secondary" id="copy" type="button">Copy result</button></div></div><p class="hint" id="hint">Processing happens in your browser. Files and entered text are not uploaded by this tool.</p></section>
</main><footer>© <?= date('Y') ?> BillKendra Tools Center</footer></div>
<script>
(()=> {
const key=<?= json_encode($key) ?>, fields=document.getElementById('fields'), out=document.getElementById('output'), err=document.getElementById('error');
const defs={
'sales-tax-calculator':[['Amount','amount','number','1000'],['Tax rate (%)','rate','number','18']],
'simple-interest-calculator':[['Principal','p','number','10000'],['Annual rate (%)','r','number','8'],['Time (years)','t','number','2']],
'compound-interest-calculator':[['Principal','p','number','10000'],['Annual rate (%)','r','number','8'],['Time (years)','t','number','2'],['Compounds per year','n','number','4']],
'break-even-calculator':[['Fixed costs','fixed','number','10000'],['Selling price per unit','price','number','100'],['Variable cost per unit','variable','number','60']],
'average-calculator':[['Numbers (comma or line separated)','list','textarea','12, 15, 18, 20']],
'gstin-format-checker':[['GSTIN','gstin','text','09ABCDE1234F1Z5']],
'invoice-number-generator':[['Prefix','prefix','text','BK-SAL'],['Invoice date','date','date',''],['Starting number','start','number','1'],['How many numbers?','count','number','5']],
'stock-reorder-calculator':[['Current stock','stock','number','40'],['Average daily usage','usage','number','5'],['Supplier lead time (days)','lead','number','7'],['Safety stock (units)','safety','number','10']],
'markup-calculator':[['Cost price','cost','number','500'],['Markup (%)','markup','number','30']],
'cash-denomination-counter':[['₹500 notes quantity','n500','number','0'],['₹200 notes quantity','n200','number','0'],['₹100 notes quantity','n100','number','0'],['₹50 notes quantity','n50','number','0'],['₹20 notes quantity','n20','number','0'],['₹10 notes quantity','n10','number','0'],['₹5 coins quantity','n5','number','0'],['₹2 coins quantity','n2','number','0'],['₹1 coins quantity','n1','number','0']],
'salary-calculator':[['Basic monthly pay','basic','number','20000'],['HRA','hra','number','5000'],['Other allowances','other','number','2000'],['Monthly deductions','deduct','number','1500']],
'business-day-sales-target':[['Monthly sales target','target','number','300000'],['Working days remaining','days','number','26'],['Sales achieved so far','achieved','number','0']],
'csv-viewer':[['CSV text','text','textarea','name,city\nAsha,Delhi\nRavi,Moradabad']],
'csv-to-json-converter':[['CSV text','text','textarea','name,city\nAsha,Delhi\nRavi,Moradabad']],
'json-to-csv-converter':[['JSON array','text','textarea','[{"name":"Asha","city":"Delhi"},{"name":"Ravi","city":"Moradabad"}]']],
'image-to-base64':[['Choose image','file','file','']],
'text-to-pdf':[['Text for PDF','text','textarea','BillKendra Tools Center\nYour text goes here.']],
'file-size-converter':[['Size','size','number','1024'],['From unit','from','select','bytes'],['To unit','to','select','MB']],
'image-dimension-checker':[['Choose image','file','file','']],
'image-format-converter':[['Choose image','file','file',''],['Output format','format','select','image/png']],
'text-reverser':[['Text','text','textarea','BillKendra Tools'],['Reverse by','mode','select','characters']],
'find-replace':[['Text','text','textarea','BillKendra makes billing simple.'],['Find','find','text','billing'],['Replace with','replace','text','business']],
'line-sorter':[['Lines','text','textarea','Orange\nApple\nBanana'],['Order','order','select','asc']],
'whitespace-cleaner':[['Text','text','textarea','  Hello   world.\n\n\nBillKendra  ']],
'character-frequency-counter':[['Text','text','textarea','BillKendra Tools']],
'add-subtract-dates':[['Start date','date','date','2026-12-28'],['Operation','op','select','add'],['Number','amount','number','30'],['Unit','unit','select','days']],
'leap-year-checker':[['Year','year','number','2028']],
'week-number-calculator':[['Date','date','date','2026-12-28']],
'days-until-birthday':[['Target date','date','date','2027-01-01']],
'time-calculator':[['Start time (HH:MM)','time','time','09:30'],['Operation','op','select','add'],['Hours','hours','number','2'],['Minutes','minutes','number','45']],
'regex-tester':[['Regular expression','pattern','text','\\bBillKendra\\b'],['Flags','flags','text','gi'],['Test text','text','textarea','BillKendra is a tool center.']],
'color-converter':[['Color (HEX or RGB)','color','text','#5365d8']],
'css-minifier':[['CSS','text','textarea','/* sample */\n.card { color: #333; padding: 12px; }']],
'html-formatter':[['HTML','text','textarea','<div><h1>Hello</h1><p>BillKendra</p></div>']],
'sql-formatter':[['SQL','text','textarea','select id,name from customers where active=1 order by name;']],
'loan-emi-calculator':[['Loan amount (₹)','principal','number','500000'],['Annual interest rate (%)','rate','number','9'],['Loan tenure (years)','years','number','5']],
'inventory-valuation-calculator':[['Stock quantity (units)','quantity','number','100'],['Purchase cost per unit (₹)','cost','number','60'],['Selling price per unit (₹)','selling','number','85']],
'inventory-turnover-calculator':[['Cost of goods sold (₹)','cogs','number','600000'],['Opening inventory value (₹)','opening','number','80000'],['Closing inventory value (₹)','closing','number','100000'],['Period length (days)','period','number','365']],
'cash-flow-forecast-calculator':[['Opening cash balance (₹)','openingCash','number','50000'],['Expected cash inflows (₹)','inflows','number','120000'],['Expected cash outflows (₹)','outflows','number','90000'],['Forecast period (days)','period','number','30']]
};
const list=defs[key]||[];
function addField(d){const [label,id,type,val]=d,wrap=document.createElement('div');wrap.className='field';const l=document.createElement('label');l.textContent=label;l.htmlFor=id;let el;
if(type==='textarea'){el=document.createElement('textarea');el.value=val;}
else if(type==='select'){el=document.createElement('select');(id==='from'||id==='to'?['bytes','KB','MB','GB']:id==='order'?['asc','desc','numeric']:id==='op'?['add','subtract']:id==='unit'?['days','weeks','months']:id==='format'?['image/png','image/jpeg','image/webp']:id==='mode'?['characters','words']:[]).forEach(v=>{const o=document.createElement('option');o.value=v;o.textContent=v;el.append(o)});el.value=val;}
else{el=document.createElement('input');el.type=type;if(type!=='file')el.value=val;}
if(type==='file')el.accept='image/*';el.id=id;wrap.append(l,el);fields.append(wrap)}
list.forEach(addField);
if(key==='invoice-number-generator'){const el=document.getElementById('date'),now=new Date();el.value=now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0')+'-'+String(now.getDate()).padStart(2,'0');}
const v=id=>document.getElementById(id)?.value??'', n=id=>{const raw=v(id).trim();if(raw==='')throw Error('Enter a value for '+id+'.');const x=Number(raw);if(!Number.isFinite(x))throw Error('Enter a valid number for '+id+'.');return x;};
const fmt=x=>Number(x).toLocaleString('en-IN',{maximumFractionDigits:4});
function parseCsv(text){
 if(!text.trim())throw Error('Paste CSV content first.');
 const rows=[];let row=[],cell='',quoted=false;
 for(let i=0;i<text.length;i++){
  const ch=text[i];
  if(quoted){
   if(ch==='"'){if(text[i+1]==='"'){cell+='"';i++;}else quoted=false;}
   else cell+=ch;
  }else if(ch==='"'&&cell===''){quoted=true;}
  else if(ch===','){row.push(cell);cell='';}
  else if(ch==='\n'||ch==='\r'){
   if(ch==='\r'&&text[i+1]==='\n')i++;
   row.push(cell);rows.push(row);row=[];cell='';
  }else cell+=ch;
 }
 if(quoted)throw Error('CSV has an unmatched quotation mark.');
 row.push(cell);if(row.some(x=>x!=='')||rows.length===0)rows.push(row);
 return rows;
}
function createTextPdf(text){
 const clean=String(text).replace(/\r\n?/g,'\n').replace(/[^\x20-\x7E\n\t]/g,'?');
 const wrapped=[];
 clean.split('\n').forEach(line=>{
  let current='';
  for(const word of line.split(/\s+/)){
   if(!word){if(!current)wrapped.push('');continue;}
   if((current?current.length+1:0)+word.length>88&&current){wrapped.push(current);current=word;}
   else current+=(current?' ':'')+word;
  }
  wrapped.push(current);
 });
 const pages=[];for(let i=0;i<wrapped.length;i+=50)pages.push(wrapped.slice(i,i+50));
 if(!pages.length)pages.push(['']);
 const objects=[null,'<< /Type /Catalog /Pages 2 0 R >>','', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
 const kids=[];
 pages.forEach((lines,i)=>{
  const pageId=4+i*2,contentId=pageId+1;kids.push(pageId+' 0 R');
  const commands='BT /F1 10 Tf 50 790 Td 14 TL '+lines.map((line,j)=>(j?'T* ':'')+'('+line.replace(/[\\()]/g,'\\$&')+') Tj').join(' ')+' ET';
  objects[pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '+contentId+' 0 R >>';
  objects[contentId]='<< /Length '+commands.length+' >>\nstream\n'+commands+'\nendstream';
 });
 objects[2]='<< /Type /Pages /Kids ['+kids.join(' ')+'] /Count '+pages.length+' >>';
 let pdf='%PDF-1.4\n',offsets=[0];
 for(let id=1;id<objects.length;id++){offsets[id]=pdf.length;pdf+=id+' 0 obj\n'+objects[id]+'\nendobj\n';}
 const xref=pdf.length;pdf+='xref\n0 '+objects.length+'\n0000000000 65535 f \n';
 for(let id=1;id<objects.length;id++)pdf+=String(offsets[id]).padStart(10,'0')+' 00000 n \n';
 pdf+='trailer\n<< /Size '+objects.length+' /Root 1 0 R >>\nstartxref\n'+xref+'\n%%EOF';
 return new Blob([pdf],{type:'application/pdf'});
}
function run(){
err.textContent='';let result='';
try{
switch(key){
case 'sales-tax-calculator':{if(n('amount')<0||n('rate')<0)throw Error('Amount and tax rate cannot be negative.');let tax=n('amount')*n('rate')/100;result='Tax: ₹'+fmt(tax)+'\nTotal: ₹'+fmt(n('amount')+tax);break}
case 'simple-interest-calculator':{if(n('p')<0||n('r')<0||n('t')<0)throw Error('Principal, rate and time must be zero or more.');let i=n('p')*n('r')*n('t')/100;result='Simple interest: '+fmt(i)+'\nTotal amount: '+fmt(n('p')+i);break}
case 'compound-interest-calculator':{if(n('p')<0||n('r')<0||n('t')<0||n('n')<=0||!Number.isInteger(n('n')))throw Error('Enter non-negative principal, rate and time, plus a positive whole-number compounding frequency.');let a=n('p')*Math.pow(1+n('r')/(100*n('n')),n('n')*n('t'));result='Maturity amount: '+fmt(a)+'\nCompound interest: '+fmt(a-n('p'));break}
case 'break-even-calculator':{if(n('fixed')<0||n('variable')<0||n('price')<0)throw Error('Costs and selling price cannot be negative.');let c=n('price')-n('variable');if(c<=0)throw Error('Selling price must be greater than variable cost.');let units=n('fixed')/c;result='Break-even units: '+Math.ceil(units)+'\nBreak-even sales: ₹'+fmt(Math.ceil(units)*n('price'));break}
case 'average-calculator':{let a=v('list').split(/[\s,;]+/).filter(Boolean).map(Number);if(!a.length||a.some(x=>!Number.isFinite(x)))throw Error('Enter valid numbers separated by commas or lines.');result='Count: '+a.length+'\nSum: '+fmt(a.reduce((x,y)=>x+y,0))+'\nAverage: '+fmt(a.reduce((x,y)=>x+y,0)/a.length)+'\nMinimum: '+fmt(Math.min(...a))+'\nMaximum: '+fmt(Math.max(...a));break}
case 'gstin-format-checker':{let s=v('gstin').trim().toUpperCase();let ok=/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(s);result=ok?'GSTIN structure looks valid. This does not confirm registration status.':'GSTIN format is invalid. Expected 15 characters in the standard GSTIN pattern.';break}
case 'invoice-number-generator':{let count=n('count'),start=n('start'),date=v('date');if(!/^\d{4}-\d{2}-\d{2}$/.test(date)||!Number.isInteger(count)||count<1||count>100||!Number.isInteger(start)||start<0)throw Error('Choose a valid date, whole starting number and count from 1 to 100.');let stamp=date.replaceAll('-','');result=Array.from({length:count},(_,i)=>v('prefix')+'-'+stamp+'-'+String(start+i).padStart(6,'0')).join('\n');break}
case 'stock-reorder-calculator':{if(n('stock')<0||n('usage')<0||n('lead')<0||n('safety')<0)throw Error('Stock, usage, lead time and safety stock cannot be negative.');let need=n('usage')*n('lead')+n('safety');result='Reorder point: '+fmt(need)+' units\nSuggested order quantity to reach reorder point: '+fmt(Math.max(0,need-n('stock')))+' units';break}
case 'markup-calculator':{if(n('cost')<0||n('markup')<0)throw Error('Cost and markup cannot be negative.');let price=n('cost')*(1+n('markup')/100);result='Markup amount: '+fmt(price-n('cost'))+'\nSelling price: '+fmt(price);break}
case 'cash-denomination-counter':{let total=0,lines=[];[500,200,100,50,20,10,5,2,1].forEach(x=>{let q=n('n'+x);if(q<0||!Number.isInteger(q))throw Error('Each denomination quantity must be a non-negative whole number.');total+=x*q;lines.push('₹'+x+' × '+q+' = ₹'+fmt(x*q))});result=lines.join('\n')+'\nTotal cash: ₹'+fmt(total);break}
case 'salary-calculator':{if(['basic','hra','other','deduct'].some(id=>n(id)<0))throw Error('Pay and deductions cannot be negative.');let gross=n('basic')+n('hra')+n('other'),net=gross-n('deduct');result='Monthly gross: ₹'+fmt(gross)+'\nMonthly after entered deductions: ₹'+fmt(net)+'\nAnnual gross: ₹'+fmt(gross*12)+'\nAnnual after entered deductions: ₹'+fmt(net*12);break}
case 'business-day-sales-target':{let target=n('target'),achieved=n('achieved'),days=n('days');if(target<0||achieved<0||days<=0||!Number.isInteger(days))throw Error('Enter non-negative sales values and a positive whole number of working days.');let remain=Math.max(0,target-achieved);result='Remaining target: ₹'+fmt(remain)+'\nRequired average per working day: ₹'+fmt(remain/days);break}
case 'csv-viewer':case 'csv-to-json-converter':{let rows=parseCsv(v('text'));if(rows.length<2)throw Error('CSV must include a header row and at least one data row.');let headers=rows[0].map(x=>x.trim());if(headers.some(x=>!x))throw Error('Every CSV column needs a header.');if(new Set(headers).size!==headers.length)throw Error('CSV column headers must be unique.');let data=rows.slice(1).filter(r=>r.some(x=>x!=='')).map(r=>Object.fromEntries(headers.map((h,i)=>[h,r[i]??''])));if(key==='csv-viewer'){result='Rows: '+data.length+'\\nColumns: '+headers.join(', ')+'\\n\\n'+JSON.stringify(data.slice(0,100),null,2)+(data.length>100?'\\nShowing first 100 rows.':'')}else result=JSON.stringify(data,null,2);break}
case 'json-to-csv-converter':{let a=JSON.parse(v('text'));if(!Array.isArray(a)||!a.length)throw Error('Enter a non-empty JSON array of objects.');let h=[...new Set(a.flatMap(o=>Object.keys(o)))];result=[h.join(','),...a.map(o=>h.map(k=>'"'+String(o[k]??'').replaceAll('"','""')+'"').join(','))].join('\n');break}
case 'image-to-base64':case 'image-dimension-checker':case 'image-format-converter':{let f=document.getElementById('file').files[0];if(!f)throw Error('Choose an image first.');let url=URL.createObjectURL(f),img=new Image();img.onload=()=>{if(key==='image-dimension-checker'){out.textContent='File: '+f.name+'\nWidth: '+img.width+' px\nHeight: '+img.height+' px\nAspect ratio: '+(img.width/img.height).toFixed(4);URL.revokeObjectURL(url)}else if(key==='image-format-converter'){let canvas=document.createElement('canvas');canvas.width=img.width;canvas.height=img.height;canvas.getContext('2d').drawImage(img,0,0);canvas.toBlob(blob=>{URL.revokeObjectURL(url);if(!blob){err.textContent='Could not convert this image.';return}let a=document.createElement('a'),objectUrl=URL.createObjectURL(blob);a.href=objectUrl;a.download='converted-image.'+(v('format')==='image/jpeg'?'jpg':v('format')==='image/webp'?'webp':'png');a.click();setTimeout(()=>URL.revokeObjectURL(objectUrl),1000);out.textContent='Image converted. Download started.'},v('format'),0.92)}else{let reader=new FileReader();reader.onload=()=>{out.textContent=String(reader.result);URL.revokeObjectURL(url)};reader.onerror=()=>{err.textContent='Could not read this image.';URL.revokeObjectURL(url)};reader.readAsDataURL(f)}};img.onerror=()=>{URL.revokeObjectURL(url);err.textContent='Could not read this image.'};img.src=url;return}
case 'text-to-pdf':{let t=v('text');if(!t.trim())throw Error('Enter text first.');let blob=createTextPdf(t),url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='billkendra-text.pdf';a.click();setTimeout(()=>URL.revokeObjectURL(url),1500);result='PDF created and download started. Standard PDF fonts do not support every script; unsupported characters are shown as question marks.';break}
case 'file-size-converter':{if(n('size')<0)throw Error('File size cannot be negative.');let mult={bytes:1,KB:1024,MB:1048576,GB:1073741824};result=fmt(n('size')*mult[v('from')]/mult[v('to')])+' '+v('to');break}
case 'text-reverser':result=v('mode')==='words'?v('text').trim().split(/\\s+/).reverse().join(' '):[...v('text')].reverse().join('');break;
case 'find-replace':{let t=v('text'),f=v('find');if(!f)throw Error('Enter the text to find.');result=t.split(f).join(v('replace'));break}
case 'line-sorter':{let a=v('text').split(/\r?\n/).filter(x=>x.trim());a.sort(v('order')==='numeric'?(x,y)=>Number(x)-Number(y):(x,y)=>x.localeCompare(y,undefined,{numeric:true,sensitivity:'base'}));if(v('order')==='desc' )a.reverse();result=a.join('\n');break}
case 'whitespace-cleaner':result=v('text').split(/\r?\n/).map(x=>x.trim().replace(/\s+/g,' ')).filter((x,i,a)=>x!==''||a[i-1]!=='').join('\n').trim();break;
case 'character-frequency-counter':{let m=new Map();for(let c of v('text'))m.set(c,(m.get(c)||0)+1);result=[...m].map(([c,n])=>(c===' '?'[space]':c==='\n'?'[newline]':c)+' : '+n).join('\n')||'No characters entered.';break}
case 'add-subtract-dates':{let raw=v('date'),parts=raw.split('-').map(Number);if(parts.length!==3)throw Error('Choose a valid date.');let [y,m,day]=parts,d=new Date(y,m-1,day);if(d.getFullYear()!==y||d.getMonth()!==m-1||d.getDate()!==day)throw Error('Choose a valid date.');let a=n('amount')*(v('op')==='subtract'?-1:1);if(!Number.isInteger(a))throw Error('Enter a whole number of days, weeks or months.');if(v('unit')==='days')d.setDate(d.getDate()+a);else if(v('unit')==='weeks')d.setDate(d.getDate()+a*7);else{let originalDay=d.getDate();d.setDate(1);d.setMonth(d.getMonth()+a);let last=new Date(d.getFullYear(),d.getMonth()+1,0).getDate();d.setDate(Math.min(originalDay,last));}result=d.toLocaleDateString('en-IN',{dateStyle:'full'});break}
case 'leap-year-checker':{let y=n('year');if(!Number.isInteger(y)||y<1||y>9999)throw Error('Enter a whole year from 1 to 9999.');let yes=y%4===0&&(y%100!==0||y%400===0);result=y+' is '+(yes?'a leap year.':'not a leap year.');break}
case 'week-number-calculator':{let raw=v('date'),parts=raw.split('-').map(Number);if(parts.length!==3)throw Error('Choose a valid date.');let [y,m,day]=parts,d=new Date(y,m-1,day);if(d.getFullYear()!==y||d.getMonth()!==m-1||d.getDate()!==day)throw Error('Choose a valid date.');let t=new Date(Date.UTC(y,m-1,day));t.setUTCDate(t.getUTCDate()+4-(t.getUTCDay()||7));let yearStart=new Date(Date.UTC(t.getUTCFullYear(),0,1));let week=Math.ceil((((t-yearStart)/86400000)+1)/7);result='ISO week: '+week+'\\nWeek year: '+t.getUTCFullYear()+'\\nWeekday: '+d.toLocaleDateString('en-IN',{weekday:'long'});break}
case 'days-until-birthday':{let raw=v('date'),parts=raw.split('-').map(Number);if(parts.length!==3)throw Error('Choose a valid target date.');let [y,m,day]=parts,d=new Date(y,m-1,day);if(d.getFullYear()!==y||d.getMonth()!==m-1||d.getDate()!==day)throw Error('Choose a valid target date.');let now=new Date(),today=new Date(now.getFullYear(),now.getMonth(),now.getDate()),month=m-1,next=new Date(now.getFullYear(),month,day);if(next.getMonth()!==month)next=new Date(now.getFullYear(),month+1,0);if(next<today){let ny=now.getFullYear()+1;next=new Date(ny,month,day);if(next.getMonth()!==month)next=new Date(ny,month+1,0);}result='Next date: '+next.toLocaleDateString('en-IN',{dateStyle:'long'})+'\\nDays remaining: '+Math.ceil((next-today)/86400000);break}
case 'time-calculator':{let [h,m]=v('time').split(':').map(Number);if(!Number.isInteger(h)||!Number.isInteger(m)||h<0||h>23||m<0||m>59||n('hours')<0||n('minutes')<0||!Number.isInteger(n('hours'))||!Number.isInteger(n('minutes')))throw Error('Enter a valid time and whole non-negative hours and minutes.');let delta=(n('hours')*60+n('minutes'))*(v('op')==='subtract'?-1:1),raw=h*60+m+delta,total=((raw%1440)+1440)%1440,days=Math.floor(raw/1440);result=String(Math.floor(total/60)).padStart(2,'0')+':'+String(total%60).padStart(2,'0')+(days?' ('+(days>0?'+':'')+days+' day'+(Math.abs(days)===1?'':'s')+')':'');break}
case 'regex-tester':{let flags=v('flags');if(/[^gimsuy]/.test(flags)||new Set(flags).size!==flags.length)throw Error('Use valid, non-repeated regex flags (g, i, m, s, u or y).');if(!flags.includes('g'))flags+='g';let re=new RegExp(v('pattern'),flags),matches=[],m;while((m=re.exec(v('text')))!==null){matches.push(m[0]+' (index '+m.index+')');if(m[0]==='')re.lastIndex++}result='Matches: '+matches.length+'\n'+(matches.join('\n')||'No matches');break}
case 'color-converter':{let c=v('color').trim(),m;if((m=c.match(/^#?([0-9a-f]{6})$/i))){let s=m[1];result='HEX: #'+s.toUpperCase()+'\nRGB: '+parseInt(s.slice(0,2),16)+', '+parseInt(s.slice(2,4),16)+', '+parseInt(s.slice(4,6),16)}else if((m=c.match(/^rgb\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/i))){let a=m.slice(1).map(Number);if(a.some(x=>x>255))throw Error('RGB values must be between 0 and 255.');result='HEX: #'+a.map(x=>x.toString(16).padStart(2,'0')).join('').toUpperCase()+'\nRGB: '+a.join(', ')}else throw Error('Enter HEX like #5365d8 or RGB like rgb(83,101,216).');break}
case 'css-minifier':result=v('text').replace(/\/\*[\s\S]*?\*\//g,'').replace(/\s+/g,' ').replace(/\s*([{}:;,>])\s*/g,'$1').trim();break;
case 'html-formatter':{let s=v('text').replace(/>\s*</g,'>\n<').split('\n'),level=0;result=s.map(line=>{line=line.trim();if(/^<\//.test(line))level=Math.max(0,level-1);let out='  '.repeat(level)+line;if(/^<(?![!?/])[^>]+[^/]?>$/.test(line)&&!/<\/(?:div|p|h[1-6]|ul|ol|li|section|article|table|tr|td|th|form|main|header|footer)>/i.test(line))level++;return out}).join('\n');break}
case 'cash-flow-forecast-calculator':{let opening=n('openingCash'),inflows=n('inflows'),outflows=n('outflows'),period=n('period');if(opening<0||inflows<0||outflows<0||period<=0)throw Error('Enter non-negative cash amounts and a positive forecast period.');let net=inflows-outflows,closing=opening+net;result='Forecast period: '+fmt(period)+' days\nOpening cash balance: ₹'+fmt(opening)+'\nExpected cash inflows: ₹'+fmt(inflows)+'\nExpected cash outflows: ₹'+fmt(outflows)+'\nNet cash flow: '+(net<0?'-':'')+'₹'+fmt(Math.abs(net))+'\nProjected closing cash: ₹'+fmt(closing)+'\n\nEstimate only; actual timing and receipts/payments may differ.';break}
case 'inventory-turnover-calculator':{let cogs=n('cogs'),opening=n('opening'),closing=n('closing'),period=n('period');if(cogs<0||opening<0||closing<0||period<=0)throw Error('Enter non-negative values and a positive period length.');let average=(opening+closing)/2;if(average<=0)throw Error('Average inventory must be greater than zero.');let turnover=cogs/average;result='Average inventory value: ₹'+fmt(average)+'\nInventory turnover: '+fmt(turnover)+' times\nEstimated days inventory held: '+fmt(period/turnover)+' days\n\nBased on the entered period and average opening/closing inventory.';break}
case 'inventory-valuation-calculator':{let quantity=n('quantity'),cost=n('cost'),selling=n('selling');if(!Number.isInteger(quantity)||quantity<0||cost<0||selling<0)throw Error('Enter a non-negative whole stock quantity and non-negative unit prices.');let stockValue=quantity*cost,salesValue=quantity*selling,profit=salesValue-stockValue;result='Stock quantity: '+fmt(quantity)+' units\nInventory cost value: ₹'+fmt(stockValue)+'\nPotential sales value: ₹'+fmt(salesValue)+'\nEstimated gross profit: ₹'+fmt(profit)+'\nGross margin: '+(salesValue>0?fmt(profit/salesValue*100)+'%':'—')+'\n\nEstimate only; excludes tax, discounts, expenses and stock write-offs.';break}
case 'loan-emi-calculator':{let principal=n('principal'),rate=n('rate'),years=n('years');if(principal<=0||rate<0||years<=0||years>100)throw Error('Enter a positive loan amount and tenure, and a non-negative annual rate.');let months=Math.round(years*12),monthlyRate=rate/1200,emi=monthlyRate===0?principal/months:principal*monthlyRate*Math.pow(1+monthlyRate,months)/(Math.pow(1+monthlyRate,months)-1),total=emi*months;result='Monthly EMI: ₹'+fmt(emi)+'\nTotal interest: ₹'+fmt(total-principal)+'\nTotal repayment: ₹'+fmt(total)+'\nNumber of monthly instalments: '+months;break}\ncase 'sql-formatter':result=v('text').replace(/\s+/g,' ').replace(/\b(SELECT|FROM|WHERE|LEFT JOIN|RIGHT JOIN|INNER JOIN|JOIN|ON|GROUP BY|ORDER BY|HAVING|LIMIT|INSERT INTO|VALUES|UPDATE|SET|DELETE FROM)\b/gi,'\n$1').trim();break;
default:throw Error('This tool is not configured yet.');
}
out.textContent=result;
}catch(e){err.textContent=e.message||'Please check your input.';out.textContent='—'}
}
document.getElementById('run').addEventListener('click',run);
document.getElementById('reset').addEventListener('click',()=>{fields.querySelectorAll('input,textarea,select').forEach(el=>{if(el.type==='file')el.value='';else{let d=list.find(x=>x[1]===el.id);if(d)el.value=d[3]}});err.textContent='';out.textContent='Enter your details and select Run tool.'});
document.getElementById('copy').addEventListener('click',async()=>{try{await navigator.clipboard.writeText(out.textContent);document.getElementById('copy').textContent='Copied!';setTimeout(()=>document.getElementById('copy').textContent='Copy result',1200)}catch(e){err.textContent='Clipboard is unavailable in this browser.'}});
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
(function(){
  var toast=document.getElementById('bkBillingToast');
  if(!toast)return;
  var close=toast.querySelector('.bk-billing-toast__close');
  if(close)close.addEventListener('click',function(){toast.remove();});
})();
</script>

</body></html>
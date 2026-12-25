<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();
$businessId=(int)($_SESSION['bk_business_id']??0);
$branchId=(int)($_SESSION['bk_branch_id']??0);
require_once __DIR__.'/includes/manual-content.php';
?><!doctype html>
<html lang="en">
<head>
<?php require_once __DIR__ . '/includes/theme-runtime.php'; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>User Manual | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}
body{margin:0;background:var(--bk-page,#f3f6f3);color:var(--bk-text,#243129);font:14px/1.55 system-ui,Arial,sans-serif}
.top{background:var(--bk-sidebar,#172b25);color:#fff;padding:13px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px}
.top a{color:#fff;text-decoration:none;font-weight:750}
.wrap{width:min(1500px,100%);margin:auto;padding:22px}
.hero{position:relative;overflow:hidden;background:linear-gradient(125deg,#173d30,#176b4b 62%,#23865d);color:#fff;border-radius:14px;padding:27px;margin-bottom:17px;box-shadow:0 8px 24px #163c2b18}
.hero:after{content:"";position:absolute;width:230px;height:230px;border:35px solid #ffffff12;border-radius:50%;right:-55px;top:-105px}
.hero h1{font-size:27px;line-height:1.2;margin:0 0 8px;position:relative;z-index:1}
.hero p{margin:0;color:#e2f2e8;max-width:760px;position:relative;z-index:1}
.hero-meta{display:flex;gap:9px;flex-wrap:wrap;margin-top:17px;position:relative;z-index:1}
.hero-meta span{font-size:12px;border:1px solid #ffffff45;background:#ffffff12;padding:5px 10px;border-radius:30px}
.quick-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:11px;margin-bottom:17px}
.quick{display:flex;align-items:center;gap:11px;background:var(--bk-surface,#fff);border:1px solid #e0e8e1;border-radius:10px;padding:13px;color:inherit;text-decoration:none;min-width:0;transition:.15s}
.quick:hover{border-color:#8bb99b;transform:translateY(-1px)}
.quick i{font-size:20px;color:#176b4b;background:#eaf4ed;width:38px;height:38px;display:grid;place-items:center;border-radius:9px;flex:none}
.quick b{display:block;font-size:12px}.quick small{display:block;color:#7a887e;font-size:11px}
.layout{display:grid;grid-template-columns:270px minmax(0,1fr);gap:16px;align-items:start}
.side,.article,.helpbox{background:var(--bk-surface,#fff);border:1px solid #e0e8e1;border-radius:10px}
.side{padding:14px;position:sticky;top:12px;max-height:calc(100vh - 24px);overflow:auto}
.side-head{font-weight:800;font-size:13px;margin:0 0 10px;display:flex;justify-content:space-between;align-items:center}
.side label{display:block;font-weight:700;font-size:11px;color:#758278;margin:0 0 6px}
.search-wrap{position:relative;margin-bottom:12px}
.search-wrap i{position:absolute;left:11px;top:10px;color:#839087}
.side input{width:100%;padding:9px 10px 9px 32px;border:1px solid #dce5dd;border-radius:7px;background:var(--bk-surface,#fff);color:inherit;outline:none}
.side input:focus{border-color:#4b9a6c;box-shadow:0 0 0 3px #4b9a6c18}
.side nav{display:grid;gap:3px}.nav-group{margin:10px 0 5px}.nav-group-title{font-size:10px;font-weight:850;letter-spacing:.06em;text-transform:uppercase;color:#87958a;padding:7px 8px 4px;border-top:1px solid #edf1ed}.nav-group:first-child .nav-group-title{border-top:0}.nav-group-links{display:grid;gap:2px}
.side nav a{display:flex;gap:8px;align-items:flex-start;color:inherit;text-decoration:none;padding:7px 8px;border-radius:6px;font-size:12px;line-height:1.35}
.side nav a:hover,.side nav a.active{background:#edf5ef;color:#176b4b;font-weight:750}
.nav-num{color:#98a49a;font-size:10px;min-width:17px;padding-top:1px}
.result-count{font-size:11px;color:#879288;margin:8px 2px 0}
.content-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 10px}
.content-head h2{font-size:16px;margin:0}
.content-head span{font-size:11px;color:#7d897f}
.article{padding:20px;margin-bottom:12px;scroll-margin-top:14px}.manual-section[hidden]{display:none!important}.manual-section{margin-bottom:0}
.article-head{display:flex;gap:12px;align-items:flex-start;margin-bottom:11px}
.article-icon{width:36px;height:36px;display:grid;place-items:center;background:#edf5ef;color:#176b4b;border-radius:9px;flex:none;font-size:17px}
.article h3{font-size:16px;line-height:1.3;margin:1px 0 3px}
.article p{margin:0;color:#78857b;font-size:12px}
.article ol{margin:15px 0 0;padding-left:22px}
.article li{padding:0 0 10px 5px;line-height:1.6}
.article li:last-child{padding-bottom:0}
.article li::marker{color:#438260;font-weight:750}
.tip{background:#f0f7f1;border:1px solid #dcecdf;border-left:3px solid #438260;padding:11px 13px;border-radius:7px;margin-top:15px;color:#3e5947;font-size:12px}
.backtop{display:inline-flex;margin-top:15px;text-decoration:none;color:#176b4b;font-weight:750;font-size:11px}
.no-result{display:none;padding:35px 15px;text-align:center;color:#7b887e;background:var(--bk-surface,#fff);border:1px dashed #cbd8cd;border-radius:10px}
.helpbox{padding:16px;margin-top:15px;display:flex;align-items:center;justify-content:space-between;gap:14px}
.helpbox strong{display:block;font-size:13px}.helpbox p{margin:3px 0 0;color:#7b887e;font-size:12px}
.help-actions{display:flex;gap:8px;flex-wrap:wrap}
.help-actions a{display:inline-flex;align-items:center;gap:6px;padding:8px 11px;border-radius:7px;text-decoration:none;font-size:12px;font-weight:750;background:#176b4b;color:#fff}
.help-actions a.secondary{background:#eef5ef;color:#176b4b}
@media(max-width:1000px){.quick-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.layout{grid-template-columns:230px minmax(0,1fr)}}
@media(max-width:760px){.wrap{padding:12px}.layout{grid-template-columns:1fr}.side{position:static;max-height:none}.side nav{grid-template-columns:repeat(2,minmax(0,1fr));gap:3px}.hero{padding:21px}.hero h1{font-size:23px}.article{padding:15px}.helpbox{align-items:flex-start;flex-direction:column}}
@media(max-width:420px){.quick-grid{gap:7px}.quick{padding:10px;gap:8px}.quick i{width:32px;height:32px;font-size:17px}.quick b{font-size:11px}.quick small{font-size:10px}.side nav{grid-template-columns:1fr 1fr}.hero-meta span{font-size:10px}}
@media print{.top,body>header,.side,.quick-grid,.helpbox,.backtop{display:none!important}.wrap{width:100%;padding:0}.hero{background:#fff;color:#111;box-shadow:none;border:1px solid #ccc;padding:12px}.hero p{color:#333}.layout{display:block}.article{break-inside:avoid;border:1px solid #ccc;margin-bottom:8px}.article p{color:#333}}
</style>
</head>
<body>
<header class="top"><a href="/dashboard.php"><i class="bi bi-receipt-cutoff"></i> BillKendra · Help Centre</a><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap" id="top">
<section class="hero">
<h1><i class="bi bi-journal-richtext"></i> BillKendra User Manual</h1>
<p>Your practical guide to setting up your business, managing purchases and stock, creating customer bills, handling accounts, and understanding reports.</p>
<div class="hero-meta"><span><i class="bi bi-book"></i> <?=count($sections)?> help topics</span><span><i class="bi bi-search"></i> Search by keyword</span><span><i class="bi bi-phone"></i> Mobile-friendly guide</span></div>
</section>
<section class="quick-grid" aria-label="Popular manual topics">
<a class="quick" href="#getting-started"><i class="bi bi-rocket-takeoff"></i><span><b>Getting started</b><small>Set up your workspace</small></span></a>
<a class="quick" href="#sales"><i class="bi bi-receipt"></i><span><b>POS billing</b><small>Create customer bills</small></span></a>
<a class="quick" href="#inventory"><i class="bi bi-box-seam"></i><span><b>Inventory</b><small>Check stock and movement</small></span></a>
<a class="quick" href="#reports"><i class="bi bi-graph-up"></i><span><b>Reports</b><small>Review business records</small></span></a>
</section>
<div class="layout">
<aside class="side">
<div class="side-head"><span><i class="bi bi-list-ul"></i> Manual contents</span><span class="muted"><?=count($sections)?></span></div>
<label for="manualSearch">FIND A TOPIC</label>
<div class="search-wrap"><i class="bi bi-search"></i><input id="manualSearch" type="search" placeholder="Search topics or keywords…" autocomplete="off"></div>
<?php
$manualGroups=[];
foreach($sections as $index=>$section){
 $group=$section['category']??'More Help';
 $manualGroups[$group][]= ['index'=>$index+1,'section'=>$section];
}
?>
<nav id="manualNav">
<?php foreach($manualGroups as $groupTitle=>$groupSections): ?>
<div class="nav-group">
<div class="nav-group-title"><?=bk_e($groupTitle)?></div>
<div class="nav-group-links">
<?php foreach($groupSections as $item): $section=$item['section']; ?>
<a href="#<?=bk_e($section['id'])?>" data-target="<?=bk_e($section['id'])?>"><span class="nav-num"><?=str_pad((string)$item['index'],2,'0',STR_PAD_LEFT)?></span><span><?=bk_e($section['title'])?></span></a>
<?php endforeach; ?>
</div></div>
<?php endforeach; ?>
</nav>
<div class="result-count" id="manualCount"><?=count($sections)?> topics · <?=count($manualGroups)?> categories</div>
</aside>
<div id="manualContent">
<div class="content-head"><h2>Browse the guide</h2><span>Choose a topic to get step-by-step instructions</span></div>
<?php foreach($sections as $section): ?>
<section class="article manual-section" <?= $section['id']!==$sections[0]['id'] ? 'hidden' : '' ?> id="<?=bk_e($section['id'])?>" data-search="<?=bk_e(strtolower($section['title'].' '.$section['intro'].' '.implode(' ',$section['steps'])))?>">
<div class="article-head"><div class="article-icon"><i class="bi bi-journal-text"></i></div><div><h3><?=bk_e($section['title'])?></h3><p><?=bk_e($section['intro'])?></p></div></div>
<ol><?php foreach($section['steps'] as $step): ?><li><?=bk_e($step)?></li><?php endforeach; ?></ol>
<?php if($section['id']==='getting-started'): ?><div class="tip"><strong><i class="bi bi-lightbulb"></i> Recommended setup order</strong><br>Business Setup → Branch → Supplier and Customer Masters → Purchase → Inventory → POS Billing → Reports.</div>
<?php elseif($section['id']==='printing'): ?><div class="tip"><strong><i class="bi bi-printer"></i> Printing tip</strong><br>A4 Half Paper is an A5 portrait preset. For thermal printers, select the matching 80mm or 58mm preset and also verify the printer driver settings.</div><?php endif; ?>
<a class="backtop" href="#top"><i class="bi bi-arrow-up"></i> Back to top</a>
</section>
<?php endforeach; ?>
<div class="no-result" id="manualNoResult"><i class="bi bi-search" style="font-size:24px"></i><br><strong>No matching topics found</strong><br>Try another keyword, such as “barcode”, “purchase”, “GST” or “staff”.</div>
<div class="helpbox"><div><strong><i class="bi bi-chat-square-text"></i> Need more help?</strong><p>If you cannot find an answer, contact BillKendra support or submit a support request.</p></div><div class="help-actions"><a href="/support.php"><i class="bi bi-headset"></i> Get support</a><a class="secondary" href="/feedback.php"><i class="bi bi-chat-left-dots"></i> Feedback</a></div></div>
</div>
</div>
</main>
<script>
(function(){
 const search=document.getElementById('manualSearch');
 const sections=[...document.querySelectorAll('.manual-section')];
 const links=[...document.querySelectorAll('#manualNav a')];
 const quickLinks=[...document.querySelectorAll('.quick-grid a')];
 const empty=document.getElementById('manualNoResult');
 const count=document.getElementById('manualCount');
 const heading=document.querySelector('.content-head h2');
 if(!search)return;
 function openTopic(id,scroll){
  const target=sections.find(s=>s.id===id);
  if(!target)return;
  sections.forEach(s=>s.hidden=s!==target);
  links.forEach(a=>a.classList.toggle('active',a.dataset.target===id));
  if(heading)heading.textContent=target.querySelector('h3').textContent;
  if(scroll)document.getElementById('manualContent').scrollIntoView({behavior:'smooth',block:'start'});
 }
 function filter(){
  const q=search.value.trim().toLowerCase();const matches=sections.filter(s=>!q||s.dataset.search.includes(q));
  links.forEach(a=>a.hidden=!matches.some(s=>s.id===a.dataset.target));
  count.textContent=matches.length+' of '+sections.length+' topics found';
  if(q){
   sections.forEach(s=>s.hidden=true);
   if(matches.length){matches[0].hidden=false;links.forEach(a=>a.classList.toggle('active',a.dataset.target===matches[0].id));if(heading)heading.textContent='Search result · '+matches.length+' matching topic(s)';}
   empty.style.display=matches.length?'none':'block';
  }else{empty.style.display='none';const active=links.find(a=>a.classList.contains('active'));openTopic(active?active.dataset.target:sections[0].id,false);}
 }
 links.forEach(a=>a.addEventListener('click',e=>{e.preventDefault();search.value='';links.forEach(x=>x.hidden=false);empty.style.display='none';openTopic(a.dataset.target,true);}));
 quickLinks.forEach(a=>a.addEventListener('click',e=>{e.preventDefault();search.value='';links.forEach(x=>x.hidden=false);empty.style.display='none';openTopic(a.getAttribute('href').slice(1),true);}));
 search.addEventListener('input',filter);
 openTopic(sections[0].id,false);
})();
</script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script>
<script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>
<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = bk_require_login();
require_once dirname(__DIR__) . '/includes/subscriptions.php';
require_once dirname(__DIR__) . '/includes/analytics.php';

if (!bk_analytics_admin_allowed()) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><title>Access denied</title><h2>Super Admin access required</h2><a href="/login.php">Sign in</a>';
    exit;
}

$db = bk_analytics_db();
if (!$db) {
    http_response_code(503);
    exit('Database connection is not configured.');
}
bk_analytics_setup($db);

?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Live Website Analytics | BillKendra Admin</title>
<style>
*{box-sizing:border-box}
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#1d3550;background:#eaf2fc}
body{margin:0;background:#eaf2fc;color:#20324b;font-size:14px}
.wrap{max-width:1440px;margin:auto;padding:24px 22px 45px}
.top{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:20px}
.brand{font-weight:900;font-size:22px;letter-spacing:-.5px}.brand b{color:#2457a7}
.sub{font-size:12px;color:#58708b;margin-top:3px}
.top-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.back{display:inline-flex;align-items:center;gap:7px;padding:10px 13px;border:1px solid #a9c4e5;border-radius:9px;background:#fff;color:#234b7b;text-decoration:none;font-weight:750}
.live-status{display:inline-flex;align-items:center;gap:8px;padding:9px 12px;background:#e0f5e9;border:1px solid #a6d8b9;border-radius:20px;color:#17643e;font-weight:800;font-size:12px}
.dot{width:8px;height:8px;border-radius:50%;background:#16a05b;box-shadow:0 0 0 4px #16a05b22}
.filters{display:flex;gap:6px;flex-wrap:wrap;margin:16px 0}
.filters button{border:1px solid #b7cdea;border-radius:8px;background:#fff;color:#31567f;padding:9px 15px;font-weight:750;cursor:pointer}
.filters button.active{background:#2457a7;color:#fff;border-color:#2457a7}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:15px}
.card,.panel{background:#fff;border:1px solid #c5d9ef;border-radius:13px;box-shadow:0 4px 15px #234a7410}
.card{padding:17px 18px;min-width:0}
.card small{display:block;color:#6c8098;font-size:12px;font-weight:700}
.value{font-size:30px;font-weight:900;letter-spacing:-1px;margin-top:8px;color:#1d3550}
.card.live .value{color:#16804a}
.note{font-size:11px;color:#71869e;margin-top:4px}
.layout{display:grid;grid-template-columns:1.35fr .85fr;gap:14px;align-items:start}
.panel{padding:18px;margin-bottom:14px;min-width:0}
.panel h2{font-size:15px;margin:0 0 5px;color:#1d3550}
.panel .hint{font-size:11px;color:#71869e;margin:0 0 14px}
.scroll{overflow:auto}
table{width:100%;border-collapse:collapse;min-width:520px}
th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf2f8;font-size:12px;vertical-align:top}
th{font-size:11px;color:#68809b;background:#f2f7fd;font-weight:800}
td{color:#304b69}
.empty{padding:17px 4px;color:#8093a8;font-size:12px}
.bars{display:flex;flex-direction:column;gap:11px}
.bar-row{display:grid;grid-template-columns:minmax(80px,1fr) minmax(70px,2fr) 42px;gap:8px;align-items:center;font-size:12px}
.bar-label{overflow-wrap:anywhere;color:#48627f}
.bar{height:8px;background:#edf3fa;border-radius:20px;overflow:hidden}
.bar i{display:block;height:100%;background:#4387ce;border-radius:20px}
.status-line{font-size:11px;color:#71869e;margin-left:auto}
.two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.live-heading{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
.live-heading strong{font-size:19px;color:#16804a}
footer{text-align:right;color:#71869e;font-size:11px;padding:2px 3px}
@media(max-width:900px){.layout{grid-template-columns:1fr}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.wrap{padding:16px 11px 30px}.stats{gap:8px}.card{padding:14px}.value{font-size:25px}.panel{padding:14px}.two{grid-template-columns:1fr}.brand{font-size:20px}}
</style>
</head>
<body>
<div class="wrap">
  <header class="top">
    <div><div class="brand"><b>Bill</b>Kendra / Website Analytics</div><div class="sub">Page-by-page traffic and live visitor activity</div></div>
    <div class="top-actions"><span class="live-status"><i class="dot"></i> LIVE · AUTO REFRESH</span><a class="back" href="/admin/">← Super Admin</a></div>
  </header>

  <nav class="filters" aria-label="Date range">
    <button type="button" data-range="1">Today</button>
    <button type="button" data-range="7" class="active">7 days</button>
    <button type="button" data-range="30">30 days</button>
    <button type="button" data-range="90">90 days</button>
  </nav>

  <section class="stats">
    <article class="card"><small>Page views</small><div class="value" id="totalViews">—</div><div class="note">Selected date range</div></article>
    <article class="card"><small>Unique visitors</small><div class="value" id="uniqueVisitors">—</div><div class="note">Random first-party visitor ID</div></article>
    <article class="card"><small>Average time on page</small><div class="value" id="averageTime">—</div><div class="note">Recorded when a page is left</div></article>
    <article class="card live"><small>Visitors online now</small><div class="value" id="activeVisitors">0</div><div class="note">Active in the last 65 seconds</div></article>
  </section>

  <section class="two">
    <article class="panel">
      <div class="live-heading"><h2>Realtime overview</h2><strong id="liveCount">0</strong><span class="sub">active visitors</span></div>
      <p class="hint">Live heartbeat arrives about every 20 seconds; this dashboard refreshes every 5 seconds.</p>
      <div class="two">
        <div class="card"><small>Page views · last 30 minutes</small><div class="value" id="last30Views">0</div></div>
        <div class="card"><small>Active browser sessions</small><div class="value" id="activeSessions">0</div></div>
      </div>
    </article>
    <article class="panel">
      <h2>Visitors on pages right now</h2><p class="hint">Current pages with a recent heartbeat.</p>
      <div class="scroll"><table><thead><tr><th>Page</th><th>Visitors</th><th>Device</th><th>Last seen</th></tr></thead><tbody id="livePageRows"><tr><td colspan="4" class="empty">Loading live activity…</td></tr></tbody></table></div>
    </article>
  </section>

  <section class="layout">
    <div>
      <article class="panel">
        <h2>All pages · performance</h2><p class="hint">Views, unique visitors and average time for each page.</p>
        <div class="scroll"><table><thead><tr><th>Page / Title</th><th>Views</th><th>Visitors</th><th>Avg. time</th></tr></thead><tbody id="pageRows"><tr><td colspan="4" class="empty">Loading page report…</td></tr></tbody></table></div>
      </article>
      <article class="panel">
        <h2>Recent page activity</h2><p class="hint">Latest recorded page views in the selected date range.</p>
        <div class="scroll"><table><thead><tr><th>Page</th><th>Device</th><th>Referrer</th><th>Time</th></tr></thead><tbody id="recentRows"><tr><td colspan="4" class="empty">Loading recent activity…</td></tr></tbody></table></div>
      </article>
    </div>
    <div>
      <article class="panel"><h2>Devices</h2><p class="hint">Page views grouped by visitor device type.</p><div class="bars" id="deviceBars"><div class="empty">Loading…</div></div></article>
      <article class="panel"><h2>Traffic sources</h2><p class="hint">UTM source when available, otherwise referring website host.</p><div class="bars" id="sourceBars"><div class="empty">Loading…</div></div></article>
      <article class="panel"><h2>Live visitors</h2><p class="hint">Most recent active browser sessions.</p><div class="scroll"><table><thead><tr><th>Current page</th><th>Device</th><th>Last seen</th></tr></thead><tbody id="liveRecentRows"><tr><td colspan="3" class="empty">Loading…</td></tr></tbody></table></div></article>
    </div>
  </section>
  <footer><span id="updatedAt">Connecting to analytics…</span> · Auto refresh every 5 seconds</footer>
</div>
<script>
(function(){
  'use strict';
  var range='7',busy=false;
  var buttons=Array.prototype.slice.call(document.querySelectorAll('[data-range]'));
  var $=function(id){return document.getElementById(id)};
  var esc=function(value){return String(value==null?'':value).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})};
  var number=function(value){return Number(value||0).toLocaleString('en-IN')};
  var duration=function(value){var n=Math.max(0,Number(value||0));return Math.floor(n/60)+':'+String(Math.floor(n%60)).padStart(2,'0')};
  var empty=function(cols,label){return '<tr><td colspan="'+cols+'" class="empty">'+esc(label)+'</td></tr>'};
  function rows(target,items,cols,render,emptyLabel){
    $(target).innerHTML=items&&items.length?items.map(render).join(''):empty(cols,emptyLabel);
  }
  function renderBars(target,items,labelKey){
    if(!items||!items.length){$(target).innerHTML='<div class="empty">No data for this period.</div>';return}
    var max=Math.max.apply(null,items.map(function(x){return Number(x.total||0)}).concat([1]));
    $(target).innerHTML=items.map(function(x){
      var label=x[labelKey]||'Other',total=Number(x.total||0),width=Math.round(total/max*100);
      return '<div class="bar-row"><span class="bar-label">'+esc(label)+'</span><div class="bar"><i style="width:'+width+'%"></i></div><b>'+number(total)+'</b></div>';
    }).join('');
  }
  function render(data){
    var totals=data.totals||{};
    $('totalViews').textContent=number(totals.views);
    $('uniqueVisitors').textContent=number(totals.visitors);
    $('averageTime').textContent=totals.avg_seconds?duration(totals.avg_seconds):'—';
    $('activeVisitors').textContent=number(data.active_visitors);
    $('liveCount').textContent=number(data.active_visitors);
    $('activeSessions').textContent=number(data.active_sessions);
    $('last30Views').textContent=number(data.last_30_minutes);

    rows('livePageRows',data.live_pages,4,function(x){
      return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><br><span class="sub">'+esc(x.page_path)+'</span></td><td><b>'+number(x.visitors)+'</b></td><td>'+esc(x.devices||'—')+'</td><td>'+esc(x.last_seen||'')+'</td></tr>';
    },'No active visitors at this moment.');
    rows('pageRows',data.pages,4,function(x){
      return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><br><span class="sub">'+esc(x.page_path)+'</span></td><td>'+number(x.views)+'</td><td>'+number(x.visitors)+'</td><td>'+duration(x.avg_seconds)+'</td></tr>';
    },'No page views recorded for this range.');
    rows('recentRows',data.recent,4,function(x){
      return '<tr><td>'+esc(x.page_title||x.page_path)+'<br><span class="sub">'+esc(x.page_path)+'</span></td><td>'+esc(x.device)+'</td><td>'+esc(x.referrer_host||'Direct')+'</td><td>'+esc(x.viewed_at)+'</td></tr>';
    },'No recent page views.');
    rows('liveRecentRows',data.live_recent,3,function(x){
      return '<tr><td>'+esc(x.page_title||x.page_path)+'<br><span class="sub">'+esc(x.page_path)+'</span></td><td>'+esc(x.device)+'</td><td>'+esc(x.last_seen)+'</td></tr>';
    },'No live visitor rows.');
    renderBars('deviceBars',data.devices,'device');
    renderBars('sourceBars',data.sources,'source_name');
    $('updatedAt').textContent='Last updated: '+(data.generated_at||'');
  }
  async function refresh(){
    if(busy)return;busy=true;
    try{
      var response=await fetch('/admin/analytics-data.php?range='+encodeURIComponent(range)+'&_='+Date.now(),{cache:'no-store',credentials:'same-origin'});
      if(!response.ok)throw new Error(response.status===403?'Super Admin login required.':'Analytics service unavailable ('+response.status+').');
      var data=await response.json();
      if(!data.ok)throw new Error('Analytics data could not be loaded.');
      render(data);
    }catch(error){$('updatedAt').textContent=error.message}
    finally{busy=false}
  }
  buttons.forEach(function(button){button.addEventListener('click',function(){
    range=button.getAttribute('data-range');
    buttons.forEach(function(x){x.classList.toggle('active',x===button)});
    refresh();
  })});
  refresh();
  window.setInterval(refresh,5000);
})();
</script>
</body>
</html>

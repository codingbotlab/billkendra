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
<title>Website Analytics | BillKendra Admin</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
*{box-sizing:border-box}
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#202124;background:#f7f8fa}
body{margin:0;background:#f7f8fa;color:#202124;font-size:13px}
button,a{font:inherit}
.shell{min-height:100vh;display:grid;grid-template-columns:232px minmax(0,1fr)}
.sidebar{background:#fff;border-right:1px solid #e4e7eb;padding:18px 12px;position:sticky;top:0;height:100vh;overflow:auto}
.logo{display:flex;align-items:center;gap:10px;padding:4px 10px 20px;border-bottom:1px solid #edf0f2;margin-bottom:16px}
.logo-mark{width:34px;height:34px;display:grid;place-items:center;border-radius:10px;background:#e8f0fe;color:#1a73e8;font-weight:900;font-size:14px}
.logo-name{font-size:16px;font-weight:800;letter-spacing:-.3px}.logo-name span{color:#1a73e8}
.side-label{padding:14px 12px 7px;color:#7b8188;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase}
.nav-btn{display:flex;align-items:center;gap:12px;width:100%;padding:10px 12px;border:0;border-radius:7px;background:transparent;color:#4e555d;text-align:left;font-size:12px;font-weight:650;cursor:pointer;margin:2px 0}
.nav-btn .ico{width:19px;text-align:center;font-size:15px;color:#707780}
.nav-btn:hover{background:#f2f5fa}.nav-btn.active{background:#e8f0fe;color:#174ea6}.nav-btn.active .ico{color:#1a73e8}
.side-note{margin:24px 8px 0;padding:12px;border-radius:8px;background:#f7f9fc;color:#727982;font-size:10px;line-height:1.5}
.main{min-width:0}
.topbar{height:66px;background:#fff;border-bottom:1px solid #e4e7eb;display:flex;align-items:center;justify-content:space-between;padding:0 25px;gap:12px;position:sticky;top:0;z-index:5}
.breadcrumb{font-size:12px;color:#7b8188}.breadcrumb b{color:#343a40}
.top-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.live-chip{display:inline-flex;align-items:center;gap:7px;color:#188038;background:#e6f4ea;border:1px solid #cce8d3;border-radius:20px;padding:7px 10px;font-size:10px;font-weight:800}
.live-dot{width:7px;height:7px;border-radius:50%;background:#34a853;box-shadow:0 0 0 3px #34a85320}
.back{padding:8px 11px;border:1px solid #d8dde3;background:#fff;border-radius:7px;color:#4c535a;text-decoration:none;font-weight:650}
.content{max-width:1550px;margin:auto;padding:24px 25px 60px}
.heading{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;flex-wrap:wrap;margin-bottom:18px}
h1{font-size:21px;letter-spacing:-.4px;margin:0 0 5px;font-weight:750}
.subtitle{color:#7a8088;font-size:11px}
.filters{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.filters button,.refresh{border:1px solid #dadce0;border-radius:6px;background:#fff;color:#555d66;padding:8px 12px;font-size:11px;font-weight:650;cursor:pointer}
.filters button.active{background:#e8f0fe;border-color:#aecbfa;color:#174ea6}
.refresh{background:#1a73e8;border-color:#1a73e8;color:#fff}
.report{display:none}.report.active{display:block}
.grid{display:grid;gap:13px}
.kpis{grid-template-columns:repeat(6,minmax(0,1fr));margin-bottom:14px}
.card,.panel{background:#fff;border:1px solid #e2e5e9;border-radius:9px;min-width:0}
.kpi{padding:15px 16px}
.kpi small{display:block;color:#757b83;font-size:10px;font-weight:650}
.kpi strong{display:block;font-size:25px;font-weight:750;letter-spacing:-.8px;margin:8px 0 3px;color:#30343a}
.kpi .trend{font-size:10px;color:#828890}
.kpi.good strong{color:#188038}
.two-col{grid-template-columns:minmax(0,1.45fr) minmax(300px,.85fr);align-items:stretch}
.equal-col{grid-template-columns:repeat(2,minmax(0,1fr))}
.panel{padding:16px;margin-bottom:13px}
.panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.panel h2{font-size:13px;font-weight:750;margin:0;color:#30343a}
.panel p{margin:4px 0 0;color:#858b92;font-size:10px;line-height:1.5}
.pill{padding:5px 8px;border-radius:15px;background:#f1f3f4;color:#737982;font-size:9px;font-weight:700;white-space:nowrap}
.map-frame{width:100%;height:420px;background:#eaf0f5;border:1px solid #dce3ea;border-radius:7px;overflow:hidden;position:relative;z-index:0}
.leaflet-container{width:100%;height:100%;font:12px Inter,system-ui,-apple-system,"Segoe UI",sans-serif;background:#eaf0f5;z-index:0}
.leaflet-control-attribution{font-size:9px!important}
.leaflet-control-zoom a{color:#263238!important}
.bk-map-tools{display:flex;gap:5px;background:#fff;padding:5px;border:1px solid #ccd5de;border-radius:6px;box-shadow:0 1px 5px #0002}
.bk-map-tools button{border:0;border-radius:4px;background:#fff;color:#344454;padding:7px 9px;font-size:10px;font-weight:700;cursor:pointer;white-space:nowrap}
.bk-map-tools button:hover{background:#edf4fb;color:#1558a6}
.bk-map-tools button:focus-visible{outline:2px solid #1a73e8;outline-offset:1px}
.bk-map-marker{background:#2878d0;border:2px solid #fff;border-radius:50%;box-shadow:0 1px 7px #0005}
.bk-map-marker.live{background:#188038;box-shadow:0 1px 8px #18803888}
.bk-map-marker.selected{outline:5px solid #2878d044}
.leaflet-popup-content{min-width:130px;line-height:1.55}
.leaflet-popup-content b{color:#202a35}
.map-empty{padding:9px 11px;background:#fff;border-top:1px solid #edf1f4;color:#7b838d;font-size:10px}
.table-wrap{width:100%;overflow:auto}
table{width:100%;border-collapse:collapse;min-width:410px}
th,td{text-align:left;padding:10px 9px;border-bottom:1px solid #eff1f3;font-size:10px;vertical-align:middle}
th{font-size:9px;text-transform:uppercase;letter-spacing:.45px;color:#858b92;font-weight:750;background:#fbfcfd}
td{color:#4e555d}
tr:last-child td{border-bottom:0}
td b{color:#30343a;font-weight:700}
.path{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:9px;color:#8a9097;display:block;margin-top:3px;overflow-wrap:anywhere}
.empty{padding:20px;text-align:center;color:#8a9098;font-size:11px}
.bars{display:flex;flex-direction:column;gap:12px}
.bar-row{display:grid;grid-template-columns:minmax(90px,1fr) minmax(70px,1.6fr) 42px;gap:9px;align-items:center}
.bar-label{font-size:10px;color:#565d65;overflow-wrap:anywhere}
.bar{height:7px;background:#edf1f5;border-radius:20px;overflow:hidden}
.bar i{display:block;height:100%;background:#4285f4;border-radius:20px}
.bar-value{text-align:right;font-size:10px;font-weight:700;color:#4e555d}
.chart{width:100%;height:235px;display:block;overflow:visible}
.chart-label{fill:#8a9098;font-size:9px}
.chart-grid{stroke:#edf0f3;stroke-width:1}
.chart-line{fill:none;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
.chart-dot{stroke:#fff;stroke-width:1.5}
.legend{display:flex;gap:15px;flex-wrap:wrap;color:#7b8188;font-size:10px;margin-top:8px}
.legend i{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px}
.live-head{display:flex;align-items:baseline;gap:10px}
.live-head strong{font-size:26px;color:#188038}
.stat-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:13px}
.stat-mini{background:#f8fafc;border-radius:7px;padding:12px}
.stat-mini small{display:block;color:#7c838b;font-size:9px}
.stat-mini strong{display:block;font-size:20px;margin-top:5px}
.callout{padding:10px 12px;border-radius:7px;background:#f4f8ff;color:#5f7188;font-size:10px;line-height:1.5;margin-top:11px}
.geo-note{color:#7b838d;font-size:9px;line-height:1.5;margin-top:8px}
.inline-head{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.coverage{color:#737b85;font-size:10px}
@media(max-width:1200px){.kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:900px){.shell{grid-template-columns:68px minmax(0,1fr)}.sidebar{padding:12px 7px}.logo{justify-content:center;padding:4px 0 16px}.logo-name,.side-label,.nav-btn .nav-text,.side-note{display:none}.nav-btn{justify-content:center;padding:12px 6px}.nav-btn .ico{width:auto}.content{padding:18px 14px 45px}.topbar{padding:0 14px}.two-col,.equal-col{grid-template-columns:1fr}}
@media(max-width:560px){.map-frame{height:340px}.shell{grid-template-columns:52px minmax(0,1fr)}.sidebar{padding:10px 4px}.nav-btn{padding:10px 2px}.content{padding:14px 9px 35px}.topbar{height:56px;padding:0 10px}.back{font-size:10px;padding:7px 8px}.live-chip{font-size:9px;padding:6px 8px}.kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.kpi{padding:12px}.kpi strong{font-size:22px}.panel{padding:12px}.chart{height:190px}.heading{margin-bottom:12px}h1{font-size:18px}}
</style>
</head>
<body>
<div class="shell">
  <aside class="sidebar">
    <div class="logo"><div class="logo-mark">BK</div><div class="logo-name">Bill<span>Kendra</span></div></div>
    <div class="side-label">Analytics</div>
    <button class="nav-btn active" data-report="overview"><span class="ico">▦</span><span class="nav-text">Reports snapshot</span></button>
    <button class="nav-btn" data-report="realtime"><span class="ico">◉</span><span class="nav-text">Realtime</span></button>
    <div class="side-label">Lifecycle</div>
    <button class="nav-btn" data-report="acquisition"><span class="ico">↗</span><span class="nav-text">Acquisition</span></button>
    <button class="nav-btn" data-report="engagement"><span class="ico">▤</span><span class="nav-text">Engagement</span></button>
    <button class="nav-btn" data-report="events"><span class="ico">⚡</span><span class="nav-text">Events</span></button>
    <div class="side-label">User</div>
    <button class="nav-btn" data-report="geography"><span class="ico">◎</span><span class="nav-text">Demographics · Geo</span></button>
    <button class="nav-btn" data-report="technology"><span class="ico">▣</span><span class="nav-text">Tech details</span></button>
    <div class="side-note">Private first-party analytics. Locations are approximate and may be unavailable for some visitors.</div>
  </aside>

  <main class="main">
    <header class="topbar">
      <div class="breadcrumb">BillKendra <span style="color:#c3c7cc">/</span> <b id="crumb">Reports snapshot</b></div>
      <div class="top-actions"><span class="live-chip"><i class="live-dot"></i> LIVE · AUTO REFRESH</span><a class="back" href="/admin/">← Super Admin</a></div>
    </header>

    <div class="content">
      <div class="heading">
        <div><h1 id="title">Reports snapshot</h1><div class="subtitle">Understand traffic, engagement and visitor geography across BillKendra.</div></div>
        <div class="filters">
          <button data-range="1">Today</button><button data-range="7" class="active">7 days</button><button data-range="30">30 days</button><button data-range="90">90 days</button><button class="refresh" id="refreshNow">↻ Refresh</button>
        </div>
      </div>

      <section class="report active" id="report-overview">
        <div class="grid kpis">
          <article class="card kpi"><small>Active users · selected range</small><strong id="kUsers">—</strong><div class="trend" id="kNew">New — · Returning —</div></article>
          <article class="card kpi"><small>Sessions</small><strong id="kSessions">—</strong><div class="trend" id="kViewsSession">Views / session —</div></article>
          <article class="card kpi"><small>Views</small><strong id="kViews">—</strong><div class="trend">Page views recorded</div></article>
          <article class="card kpi"><small>Engagement rate</small><strong id="kEngagement">—</strong><div class="trend" id="kEngaged">Engaged sessions —</div></article>
          <article class="card kpi"><small>Bounce rate</small><strong id="kBounce">—</strong><div class="trend">Single-page / non-engaged sessions</div></article>
          <article class="card kpi"><small>Average engagement</small><strong id="kAverage">—</strong><div class="trend">Recorded page duration</div></article>
        </div>

        <article class="panel">
          <div class="panel-head"><div><h2>Traffic over time</h2><p>Daily views, visitors and sessions in the selected period.</p></div><span class="pill" id="trendRange">Last 7 days</span></div>
          <div id="dailyChart"><div class="empty">Loading traffic trend…</div></div>
          <div class="legend"><span><i style="background:#1a73e8"></i>Views</span><span><i style="background:#188038"></i>Visitors</span><span><i style="background:#f9ab00"></i>Sessions</span></div>
        </article>

        <div class="grid two-col">
          <article class="panel">
            <div class="panel-head"><div><h2>Active visitors by location</h2><p>Approximate visitor locations detected during the selected range.</p></div><span class="pill">World map</span></div>
            <div id="overviewMap" class="map-frame"></div>
            <div class="geo-note" id="geoCoverage">Location points start after this geo-enabled tracker is deployed. Older page views have no saved location and cannot be backfilled because raw IPs were not stored.</div>
          </article>
          <article class="panel">
            <div class="panel-head"><div><h2>Top countries</h2><p>Visitors and page views by country.</p></div><button class="pill" data-jump="geography">View geo report ↗</button></div>
            <div class="table-wrap"><table><thead><tr><th>Country</th><th>Visitors</th><th>Views</th></tr></thead><tbody id="overviewCountries"></tbody></table></div>
          </article>
        </div>
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Traffic channels</h2><p>How visitors arrive at BillKendra.</p></div><button class="pill" data-jump="acquisition">Full report ↗</button></div><div class="bars" id="overviewChannels"></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Most viewed pages</h2><p>Pages receiving the most views.</p></div><button class="pill" data-jump="engagement">Full report ↗</button></div><div class="table-wrap"><table><thead><tr><th>Page</th><th>Views</th><th>Visitors</th></tr></thead><tbody id="overviewPages"></tbody></table></div></article>
        </div>
      </section>

      <section class="report" id="report-realtime">
        <div class="grid kpis">
          <article class="card kpi good"><small>Active visitors now</small><strong id="rtUsers">—</strong><div class="trend">Heartbeat in last 65 seconds</div></article>
          <article class="card kpi"><small>Active browser sessions</small><strong id="rtSessions">—</strong><div class="trend">Currently active page tabs</div></article>
          <article class="card kpi"><small>Views · last 30 minutes</small><strong id="rtViews">—</strong><div class="trend">Page views received recently</div></article>
          <article class="card kpi"><small>Locations detected now</small><strong id="rtLocations">—</strong><div class="trend">Active visitor locations with map coordinates</div></article>
          <article class="card kpi"><small>Refresh interval</small><strong>5 sec</strong><div class="trend">Live report polling</div></article>
          <article class="card kpi"><small>Heartbeat interval</small><strong>20 sec</strong><div class="trend">Visible browser tabs</div></article>
        </div>
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Realtime · active users by location</h2><p>Approximate locations of currently active visitors.</p></div><span class="pill">Last 65 seconds</span></div><div id="liveMap" class="map-frame"></div><div class="geo-note">A map point represents an approximate city or network location, not a street address.</div></article>
          <article class="panel"><div class="panel-head"><div><h2>Active users per minute</h2><p>Page activity received during the last 30 minutes.</p></div></div><div id="minuteChart"><div class="empty">Loading minute-by-minute activity…</div></div></article>
        </div>
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Pages being viewed right now</h2><p>Live pages with visitor counts.</p></div></div><div class="table-wrap"><table><thead><tr><th>Page</th><th>Visitors</th><th>Device</th><th>Last seen</th></tr></thead><tbody id="livePages"></tbody></table></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Active visitors</h2><p>Current page, estimated location and device.</p></div></div><div class="table-wrap"><table><thead><tr><th>Page / Location</th><th>Device</th><th>Browser</th></tr></thead><tbody id="liveVisitors"></tbody></table></div></article>
        </div>
      </section>

      <section class="report" id="report-acquisition">
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Session default channel group</h2><p>Direct, organic search, social, referral and campaign traffic.</p></div></div><div class="bars" id="channelsFull"></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Referring websites</h2><p>Referrer host or Direct when no referrer is available.</p></div></div><div class="bars" id="referralsFull"></div></article>
        </div>
        <article class="panel"><div class="panel-head"><div><h2>Traffic source / medium / campaign</h2><p>Campaign tags take priority; otherwise the referring website is shown.</p></div></div><div class="table-wrap"><table><thead><tr><th>Source</th><th>Medium</th><th>Campaign</th><th>Sessions</th><th>Visitors</th><th>Views</th></tr></thead><tbody id="sourceRows"></tbody></table></div></article>
      </section>

      <section class="report" id="report-engagement">
        <div class="grid kpis">
          <article class="card kpi"><small>Views</small><strong id="enViews">—</strong><div class="trend">Total page views</div></article>
          <article class="card kpi"><small>Sessions</small><strong id="enSessions">—</strong><div class="trend">Distinct analytics sessions</div></article>
          <article class="card kpi"><small>Engaged sessions</small><strong id="enEngaged">—</strong><div class="trend">2+ views or 10+ sec recorded</div></article>
          <article class="card kpi"><small>Average duration</small><strong id="enDuration">—</strong><div class="trend">Approximate time on page</div></article>
        </div>
        <article class="panel"><div class="panel-head"><div><h2>Pages and screens</h2><p>Page title, path, views, visitors, sessions and average duration.</p></div></div><div class="table-wrap"><table><thead><tr><th>Page / Title</th><th>Views</th><th>Visitors</th><th>Sessions</th><th>Avg. time</th></tr></thead><tbody id="pageRows"></tbody></table></div></article>
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Landing pages</h2><p>First page recorded in each selected-range session.</p></div></div><div class="table-wrap"><table><thead><tr><th>Landing page</th><th>Sessions</th></tr></thead><tbody id="landingRows"></tbody></table></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Exit pages</h2><p>Last page recorded in each selected-range session.</p></div></div><div class="table-wrap"><table><thead><tr><th>Exit page</th><th>Exits</th></tr></thead><tbody id="exitRows"></tbody></table></div></article>
        </div>
      </section>

      <section class="report" id="report-events">
        <div class="grid kpis">
          <article class="card kpi"><small>Tracked event types</small><strong id="evTypes">—</strong><div class="trend">Event names received</div></article>
          <article class="card kpi"><small>Total tracked events</small><strong id="evTotal">—</strong><div class="trend">Not including page views</div></article>
        </div>
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Event count by event name</h2><p>Automatically collected and interaction events.</p></div></div><div class="bars" id="eventBars"></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Recent events</h2><p>Latest event type, page and approximate location.</p></div></div><div class="table-wrap"><table><thead><tr><th>Event</th><th>Page</th><th>Location</th><th>Time</th></tr></thead><tbody id="eventRecent"></tbody></table></div></article>
        </div>
        <div class="callout">Available events: page_view, session_start, outbound_click, file_download, form_submit, scroll_90 and user_engagement. Form field values are never collected.</div>
      </section>

      <section class="report" id="report-geography">
        <div class="grid kpis">
          <article class="card kpi"><small>Countries detected</small><strong id="geoCountries">—</strong><div class="trend">With approximate location data</div></article>
          <article class="card kpi"><small>Cities detected</small><strong id="geoCities">—</strong><div class="trend">City-level IP estimates</div></article>
          <article class="card kpi"><small>Visitors with location</small><strong id="geoVisitors">—</strong><div class="trend" id="geoCoverageText">Location coverage</div></article>
          <article class="card kpi"><small>Location precision</small><strong>Approx.</strong><div class="trend">Not a person's exact position</div></article>
        </div>
        <article class="panel"><div class="panel-head"><div><h2>Visitors by country · world map</h2><p>Country and city estimates based on IP network location.</p></div><span class="pill">Geography</span></div><div id="geoMap" class="map-frame"></div><div class="geo-note">IP-based geolocation can be inaccurate, especially for VPNs, mobile networks and corporate gateways. Map coordinates are approximate network/population locations, not GPS. Older visits collected before geo tracking have no location to backfill.</div></article>
        <div class="grid two-col">
          <article class="panel"><div class="panel-head"><div><h2>Countries</h2><p>Country, visitors, sessions and page views.</p></div></div><div class="table-wrap"><table><thead><tr><th>Country</th><th>Visitors</th><th>Sessions</th><th>Views</th></tr></thead><tbody id="countryRows"></tbody></table></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Cities and regions</h2><p>Approximate city-level traffic.</p></div></div><div class="table-wrap"><table><thead><tr><th>City / Region</th><th>Country</th><th>Visitors</th><th>Views</th></tr></thead><tbody id="cityRows"></tbody></table></div></article>
        </div>
        <article class="panel"><div class="panel-head"><div><h2>Visitors by continent</h2><p>Broad geographic distribution.</p></div></div><div class="bars" id="continentBars"></div></article>
      </section>

      <section class="report" id="report-technology">
        <div class="grid equal-col">
          <article class="panel"><div class="panel-head"><div><h2>Devices</h2><p>Desktop, mobile and tablet.</p></div></div><div class="bars" id="deviceBars"></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Browsers</h2><p>Detected from the browser user-agent.</p></div></div><div class="bars" id="browserBars"></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Operating systems</h2><p>Detected from the browser user-agent.</p></div></div><div class="bars" id="systemBars"></div></article>
          <article class="panel"><div class="panel-head"><div><h2>Screen resolutions</h2><p>Browser-reported CSS screen size.</p></div></div><div class="bars" id="resolutionBars"></div></article>
        </div>
        <article class="panel"><div class="panel-head"><div><h2>Browser languages</h2><p>Primary language reported by each browser.</p></div></div><div class="bars" id="languageBars"></div></article>
      </section>

      <footer style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;color:#8b929a;font-size:10px;padding:10px 2px"><span id="updatedAt">Connecting to analytics…</span><span>Auto refresh · 5 seconds</span></footer>
    </div>
  </main>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
  'use strict';
  var range='7',busy=false,lastData=null;
  var $=function(id){return document.getElementById(id)};
  var esc=function(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})};
  var num=function(v){return Number(v||0).toLocaleString('en-IN')};
  var pct=function(v){return Number(v||0).toFixed(1)+'%'};
  var time=function(v){var n=Math.max(0,Number(v||0));return Math.floor(n/60)+':'+String(Math.floor(n%60)).padStart(2,'0')};
  var blank=function(cols,label){return '<tr><td colspan="'+cols+'" class="empty">'+esc(label)+'</td></tr>'};

  var mapInstances={},mapLayers={},mapStates={},mapAutoFitted={};
  function validMapPoints(points){
    return (points||[]).filter(function(p){
      if(p.latitude===null||p.latitude===undefined||p.longitude===null||p.longitude===undefined)return false;
      var lat=Number(p.latitude),lon=Number(p.longitude);
      return Number.isFinite(lat)&&Number.isFinite(lon)&&lat>=-90&&lat<=90&&lon>=-180&&lon<=180;
    });
  }
  function fitVisitors(target){
    var map=mapInstances[target],state=mapStates[target];
    if(!map||!state)return;
    var points=validMapPoints(state.points).map(function(p){
      return {lat:Math.max(-85,Math.min(85,Number(p.latitude))),lon:Math.max(-180,Math.min(180,Number(p.longitude)))};
    }).filter(function(p){return Number.isFinite(p.lat)&&Number.isFinite(p.lon)});
    map.stop();
    if(!points.length){map.setView([20,0],2,{animate:false});return}
    var south=90,north=-90,west=180,east=-180;
    points.forEach(function(p){south=Math.min(south,p.lat);north=Math.max(north,p.lat);west=Math.min(west,p.lon);east=Math.max(east,p.lon)});
    var centerLat=(south+north)/2,centerLon=(west+east)/2;
    var latSpan=north-south,lonSpan=east-west;
    // Identical or nearly identical IP centroids produce zero-size bounds.
    // Fly to their center instead of asking Leaflet to fit a degenerate box.
    if(points.length===1||(latSpan<0.0005&&lonSpan<0.0005)){
      map.setView([centerLat,centerLon],points.length===1?11:8,{animate:false});
      return;
    }
    var bounds=L.latLngBounds([south,west],[north,east]);
    if(!bounds.isValid()){map.setView([20,0],2,{animate:false});return}
    map.fitBounds(bounds,{padding:[28,28],maxZoom:10,animate:false});
  }
  function focusVisitor(target,point){
    var map=mapInstances[target];if(!map||!point)return;
    var lat=Number(point.latitude),lon=Number(point.longitude);
    if(!Number.isFinite(lat)||!Number.isFinite(lon)||lat < -90||lat > 90||lon < -180||lon > 180)return;
    map.stop();
    map.setView([Math.max(-85,Math.min(85,lat)),lon],Math.max(map.getZoom(),12),{animate:false});
  }
  function addMapTools(target,map){
    var control=L.control({position:'topright'});
    control.onAdd=function(){
      var box=L.DomUtil.create('div','bk-map-tools');
      var fit=L.DomUtil.create('button','',box);fit.type='button';fit.textContent='Fit visitors';fit.title='Zoom to all detected visitor locations';
      var world=L.DomUtil.create('button','',box);world.type='button';world.textContent='World';world.title='Return to world view';
      L.DomEvent.disableClickPropagation(box);
      L.DomEvent.on(fit,'click',function(){fitVisitors(target)});
      L.DomEvent.on(world,'click',function(){map.flyTo([20,0],2,{duration:.7})});
      return box;
    };
    control.addTo(map);
  }
  function initializeMap(target,el){
    var map=L.map(el,{
      zoomControl:true,
      scrollWheelZoom:true,
      doubleClickZoom:true,
      touchZoom:true,
      dragging:true,
      boxZoom:true,
      keyboard:true,
      zoomSnap:.5,
      zoomDelta:1,
      wheelPxPerZoomLevel:65,
      minZoom:2,
      maxZoom:19
    }).setView([20,0],2);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{
      minZoom:2,maxZoom:19,
      attribution:'&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
    }).addTo(map);
    mapInstances[target]=map;
    mapLayers[target]=L.layerGroup().addTo(map);
    addMapTools(target,map);
    map.on('click',function(){var current=el.querySelector('.bk-map-marker.selected');if(current)current.classList.remove('selected')});
    return map;
  }
  function updateMapMarkers(target){
    var map=mapInstances[target],state=mapStates[target],layer=mapLayers[target];
    if(!map||!state||!layer)return;
    layer.clearLayers();
    var points=validMapPoints(state.points);
    points.forEach(function(p){
      var lat=Number(p.latitude),lon=Number(p.longitude);
      var visitors=Number(p.visitors||p.views||1),views=Number(p.views||0);
      var label=String(p.label||p.city||p.country||'Approximate location');
      var country=String(p.country||'');
      var radius=Math.max(7,Math.min(15,6+Math.sqrt(Math.max(1,visitors))));
      var marker=L.circleMarker([lat,lon],{
        radius:radius,
        color:'#fff',
        weight:2,
        fillColor:state.live?'#188038':'#2878d0',
        fillOpacity:.95,
        bubblingMouseEvents:false
      }).addTo(layer);
      marker.bindPopup('<b>'+esc(label)+'</b>'+(country?'<br>'+esc(country):'')+'<br>'+num(visitors)+' visitors<br>'+num(views)+' page views<br><small>Approximate IP location</small>');
      marker.on('click',function(){
        var mapEl=map.getContainer();
        mapEl.querySelectorAll('.bk-map-marker.selected').forEach(function(x){x.classList.remove('selected')});
        if(marker.getElement())marker.getElement().classList.add('selected');
        focusVisitor(target,p);
      });
      if(marker.getElement())marker.getElement().classList.add('bk-map-marker'+(state.live?' live':''));
    });
    var empty=map.getContainer().parentElement.querySelector('.map-empty');
    if(!points.length){
      if(!empty){empty=document.createElement('div');empty.className='map-empty';map.getContainer().parentElement.appendChild(empty)}
      empty.textContent='No approximate visitor coordinates are available for this period.';
    }else if(empty){empty.remove()}
    if(points.length&&!mapAutoFitted[target]){
      fitVisitors(target);
      mapAutoFitted[target]=true;
    }
  }
  function mapBase(target,points,live){
    var el=$(target);if(!el)return;
    mapStates[target]={points:points||[],live:!!live};
    if(!window.L){el.innerHTML='<div class="empty">Interactive map library could not be loaded. Check the internet connection and refresh this page.</div>';return}
    if(!mapInstances[target])initializeMap(target,el);
    updateMapMarkers(target);
    window.setTimeout(function(){if(mapInstances[target])mapInstances[target].invalidateSize({pan:false})},80);
  }

  function barRender(id,items,labelKey,totalKey){
    var el=$(id);if(!el)return;
    if(!items||!items.length){el.innerHTML='<div class="empty">No data for this period.</div>';return}
    var max=Math.max.apply(null,items.map(function(x){return Number(x[totalKey]||0)}).concat([1]));
    el.innerHTML=items.map(function(x){
      var v=Number(x[totalKey]||0),w=Math.round(v/max*100);
      return '<div class="bar-row"><span class="bar-label">'+esc(x[labelKey]||'Unknown')+'</span><div class="bar"><i style="width:'+w+'%"></i></div><span class="bar-value">'+num(v)+'</span></div>';
    }).join('');
  }
  function tableRender(id,items,cols,render,emptyText){
    var el=$(id);if(!el)return;
    el.innerHTML=items&&items.length?items.map(render).join(''):blank(cols,emptyText||'No data for this period.');
  }

  function lineChart(target,items,series){
    var el=$(target);if(!el)return;
    if(!items||!items.length){el.innerHTML='<div class="empty">No time-series data yet.</div>';return}
    var W=900,H=235,L=42,R=15,T=15,B=35,plotW=W-L-R,plotH=H-T-B;
    var values=[];items.forEach(function(row){series.forEach(function(s){values.push(Number(row[s.key]||0))})});
    var max=Math.max.apply(null,values.concat([1]));
    var lines='',labels='';
    for(var i=0;i<4;i++){var y=T+(plotH/3)*i;lines+='<line class="chart-grid" x1="'+L+'" y1="'+y+'" x2="'+(W-R)+'" y2="'+y+'"></line><text class="chart-label" x="4" y="'+(y+3)+'">'+num(Math.round(max*(1-i/3)))+'</text>'}
    var step=Math.max(1,Math.ceil(items.length/5));
    items.forEach(function(row,i){if(i%step===0||i===items.length-1){var label=String(row.period||'').slice(5);var x=L+(items.length===1?plotW/2:(i/(items.length-1))*plotW);labels+='<text class="chart-label" text-anchor="middle" x="'+x+'" y="'+(H-8)+'">'+esc(label)+'</text>'}});
    series.forEach(function(s,si){
      var pts=items.map(function(row,i){
        var x=L+(items.length===1?plotW/2:(i/(items.length-1))*plotW);
        var y=T+plotH-(Number(row[s.key]||0)/max)*plotH;
        return [x,y,Number(row[s.key]||0)];
      });
      var d=pts.map(function(p,i){return (i?'L':'M')+p[0].toFixed(1)+' '+p[1].toFixed(1)}).join(' ');
      lines+='<path class="chart-line" stroke="'+s.color+'" d="'+d+'"></path>';
      pts.forEach(function(p,i){if(i===0||i===pts.length-1||i%Math.max(1,Math.ceil(pts.length/8))===0)lines+='<circle class="chart-dot" fill="'+s.color+'" cx="'+p[0]+'" cy="'+p[1]+'" r="3"><title>'+esc(rowLabel(items[i]))+': '+num(p[2])+'</title></circle>'});
    });
    el.innerHTML='<svg class="chart" viewBox="0 0 '+W+' '+H+'" preserveAspectRatio="none">'+lines+labels+'</svg>';
  }
  function rowLabel(row){return row.period||row.label||''}
  function render(data){
    lastData=data;
    var t=data.totals||{};
    $('kUsers').textContent=num(t.visitors);$('kSessions').textContent=num(t.sessions);$('kViews').textContent=num(t.views);
    $('kEngagement').textContent=pct(t.engagement_rate);$('kBounce').textContent=pct(t.bounce_rate);$('kAverage').textContent=time(t.avg_seconds);
    $('kNew').textContent='New '+num(t.new_visitors)+' · Returning '+num(t.returning_visitors);
    $('kViewsSession').textContent='Views / session '+Number(t.views_per_session||0).toFixed(2);
    $('kEngaged').textContent='Engaged sessions '+num(t.engaged_sessions);
    $('trendRange').textContent=range==='1'?'Today':'Last '+range+' days';
    lineChart('dailyChart',data.daily,[{key:'views',color:'#1a73e8'},{key:'visitors',color:'#188038'},{key:'sessions',color:'#f9ab00'}]);

    mapBase('overviewMap',data.map_points,false);
    mapBase('geoMap',data.map_points,false);
    mapBase('liveMap',data.live_map,true);
    $('geoCoverage').textContent='Visitors with approximate location in the last 30 days: '+num(data.location_coverage||0)+'. Map points are IP-based estimates.';
    tableRender('overviewCountries',(data.countries||[]).slice(0,8),3,function(x){return '<tr><td><b>'+esc(x.country)+'</b> '+(x.country_code?'<span class="path">'+esc(x.country_code)+'</span>':'')+'</td><td>'+num(x.visitors)+'</td><td>'+num(x.views)+'</td></tr>'});
    barRender('overviewChannels',(data.channels||[]).slice(0,7),'label','visitors');
    tableRender('overviewPages',(data.pages||[]).slice(0,8),3,function(x){return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><span class="path">'+esc(x.page_path)+'</span></td><td>'+num(x.views)+'</td><td>'+num(x.visitors)+'</td></tr>'});

    $('rtUsers').textContent=num(data.active_visitors);$('rtSessions').textContent=num(data.active_sessions);
    $('rtViews').textContent=num(data.last_30_minutes);
    $('rtLocations').textContent=num((data.live_map||[]).length);
    lineChart('minuteChart',data.minute_series,[{key:'visitors',color:'#188038'},{key:'views',color:'#1a73e8'}]);
    tableRender('livePages',data.live_pages,4,function(x){return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><span class="path">'+esc(x.page_path)+'</span></td><td>'+num(x.visitors)+'</td><td>'+esc(x.devices||'—')+'</td><td>'+esc(x.last_seen||'')+'</td></tr>'},'No active visitors right now.');
    tableRender('liveVisitors',data.live_recent,3,function(x){var loc=[x.city,x.country].filter(Boolean).join(', ')||'Unknown';return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><span class="path">'+esc(loc)+'</span></td><td>'+esc(x.device)+'</td><td>'+esc(x.browser||'—')+'</td></tr>'},'No active visitor sessions.');

    barRender('channelsFull',data.channels,'label','visitors');
    barRender('referralsFull',data.referrals,'label','views');
    tableRender('sourceRows',data.sources,6,function(x){return '<tr><td>'+esc(x.source_name)+'</td><td>'+esc(x.medium_name)+'</td><td>'+esc(x.campaign_name)+'</td><td>'+num(x.sessions)+'</td><td>'+num(x.visitors)+'</td><td>'+num(x.views)+'</td></tr>'});

    $('enViews').textContent=num(t.views);$('enSessions').textContent=num(t.sessions);
    $('enEngaged').textContent=num(t.engaged_sessions);$('enDuration').textContent=time(t.avg_seconds);
    tableRender('pageRows',data.pages,5,function(x){return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><span class="path">'+esc(x.page_path)+'</span></td><td>'+num(x.views)+'</td><td>'+num(x.visitors)+'</td><td>'+num(x.sessions)+'</td><td>'+time(x.avg_seconds)+'</td></tr>'});
    tableRender('landingRows',data.landing_pages,2,function(x){return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><span class="path">'+esc(x.page_path)+'</span></td><td>'+num(x.sessions)+'</td></tr>'});
    tableRender('exitRows',data.exit_pages,2,function(x){return '<tr><td><b>'+esc(x.page_title||x.page_path)+'</b><span class="path">'+esc(x.page_path)+'</span></td><td>'+num(x.exits)+'</td></tr>'});

    $('evTypes').textContent=num((data.events||[]).length);
    $('evTotal').textContent=num((data.events||[]).reduce(function(n,x){return n+Number(x.total||0)},0));
    barRender('eventBars',data.events,'label','total');
    tableRender('eventRecent',data.event_recent,4,function(x){return '<tr><td><b>'+esc(x.event_name)+'</b></td><td>'+esc(x.page_path)+'</td><td>'+esc(x.city)+', '+esc(x.country)+'</td><td>'+esc(x.viewed_at)+'</td></tr>'});

    $('geoCountries').textContent=num((data.countries||[]).filter(function(x){return x.country!=='Unknown'}).length);
    $('geoCities').textContent=num((data.cities||[]).filter(function(x){return x.city!=='Unknown'}).length);
    $('geoVisitors').textContent=num(data.location_coverage);
    $('geoCoverageText').textContent='Last 30 days · location coverage';
    tableRender('countryRows',data.countries,4,function(x){return '<tr><td><b>'+esc(x.country)+'</b><span class="path">'+esc(x.country_code||'')+'</span></td><td>'+num(x.visitors)+'</td><td>'+num(x.sessions)+'</td><td>'+num(x.views)+'</td></tr>'});
    tableRender('cityRows',data.cities,4,function(x){return '<tr><td><b>'+esc(x.city)+'</b><span class="path">'+esc(x.region)+'</span></td><td>'+esc(x.country)+'</td><td>'+num(x.visitors)+'</td><td>'+num(x.views)+'</td></tr>'});
    barRender('continentBars',data.continents,'label','visitors');

    barRender('deviceBars',data.devices.map(function(x){return {label:x.device,total:x.total}}),'label','total');
    barRender('browserBars',data.browsers,'label','total');
    barRender('systemBars',data.systems,'label','total');
    barRender('resolutionBars',data.resolutions,'label','total');
    barRender('languageBars',data.languages,'label','total');
    $('updatedAt').textContent='Last updated: '+(data.generated_at||'');
  }

  var nav=Array.prototype.slice.call(document.querySelectorAll('[data-report]'));
  function activate(name){
    nav.forEach(function(b){b.classList.toggle('active',b.getAttribute('data-report')===name)});
    document.querySelectorAll('.report').forEach(function(el){el.classList.toggle('active',el.id==='report-'+name)});
    var active=nav.find(function(b){return b.getAttribute('data-report')===name});
    var label=active?active.querySelector('.nav-text').textContent:'Reports snapshot';
    $('crumb').textContent=label;$('title').textContent=label;
    try{history.replaceState(null,'','#'+name)}catch(ignore){}
    window.setTimeout(function(){Object.keys(mapInstances).forEach(function(key){if(mapInstances[key])mapInstances[key].invalidateSize({pan:false})})},90);
  }
  nav.forEach(function(b){b.addEventListener('click',function(){activate(b.getAttribute('data-report'))})});
  document.querySelectorAll('[data-jump]').forEach(function(b){b.addEventListener('click',function(){activate(b.getAttribute('data-jump'))})});
  var initial=(location.hash||'').replace('#','');
  if(nav.some(function(b){return b.getAttribute('data-report')===initial}))activate(initial);

  document.querySelectorAll('[data-range]').forEach(function(b){b.addEventListener('click',function(){
    range=b.getAttribute('data-range');
    document.querySelectorAll('[data-range]').forEach(function(x){x.classList.toggle('active',x===b)});
    refresh();
  })});
  $('refreshNow').addEventListener('click',refresh);
  async function refresh(){
    if(busy)return;busy=true;
    try{
      var response=await fetch('/admin/analytics-data.php?range='+encodeURIComponent(range)+'&_='+Date.now(),{cache:'no-store',credentials:'same-origin'});
      if(!response.ok)throw new Error(response.status===403?'Super Admin session required.':'Analytics service unavailable ('+response.status+').');
      var data=await response.json();if(!data.ok)throw new Error('Analytics data could not be loaded.');
      render(data);
    }catch(error){$('updatedAt').textContent=error.message}
    finally{busy=false}
  }
  refresh();
  window.setInterval(refresh,5000);
})();
</script>
</body>
</html>

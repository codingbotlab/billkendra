# BillKendra Website Analytics

BillKendra has first-party page analytics and a Super Admin live dashboard.

## Automatic page tracking

The shared PHP output pipeline adds /includes/analytics.js to BillKendra HTML pages that use includes/bootstrap.php. Standalone pages in the Tools Center use the equivalent output hook in tools/includes/pass.php. The public landing page (index.html) and legal pages include the tracker directly.

This covers the main BillKendra app, login/register pages, dashboard and billing modules, the Tools Center and its standalone tools. The separate PIMS area and private Super Admin pages are excluded from customer traffic reporting. The Super Admin analytics dashboard itself is not counted.

## Events and live visitors

- A page view is stored when a page opens.
- A browser heartbeat is sent about every 20 seconds while the page is visible.
- A visitor is considered active when their latest heartbeat is within 65 seconds.
- The dashboard refreshes its data every 5 seconds.
- Page duration is updated when the visitor leaves the page.

## Data and privacy

The first-party analytics tables store a random visitor identifier, a hashed PHP session identifier, page path, page title, referring host, optional UTM source/medium/campaign, broad device type, page-view time and approximate duration.

Raw IP addresses, query-string values and form contents are not stored in the analytics tables. The bk_vid first-party cookie contains a random identifier, is HttpOnly and SameSite=Lax, and expires after up to one year. See the Privacy Policy and Cookie Policy pages.

## Admin access

Open /admin/analytics.php or use Admin → Website Analytics · Live. Access is restricted to the configured Super Admin account and is not available to ordinary business or staff accounts.

## Dashboard

The live report shows visitors online now, active pages, active browser sessions, page views over the last 30 minutes, selected-range page views and unique visitors, average recorded duration, page-wise performance, device mix, traffic sources and recent page views.

The dashboard uses the BillKendra MySQL database and creates bk_page_views and bk_analytics_live automatically when tracking first runs.

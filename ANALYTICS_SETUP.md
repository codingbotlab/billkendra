# BillKendra Website Analytics

A first-party analytics dashboard is available at /admin/analytics.php and from Super Admin → Website Analytics · Live.

## Automatic coverage

The main application uses the shared PHP output pipeline in includes/bootstrap.php to attach /includes/analytics.js to HTML pages. Standalone Tools Center pages use tools/includes/pass.php. Public standalone content templates also include the tracker directly: /blog/ (including individual guides), /bill-guides/ (including individual guides), /devotional/ (listing and articles), /movies/ (listing and articles), and /worldtrends/ (the dashboard). The support-center page, landing page, legal pages and branded 404/500 pages include the tracker directly. PIMS and private Super Admin pages remain excluded from customer website reporting. API/JSON endpoints and ad fragments are not page views.

The separate PIMS application and private Super Admin pages are excluded from customer website reporting.

## Reports

The dashboard includes a reports snapshot, realtime visitors, daily traffic trend, page performance, landing and exit pages, traffic channels, source/medium/campaign, events, device/browser/OS/screen resolution/language and geographic reports with world map, country and city tables.

## Live tracking

A visible page sends a heartbeat every 20 seconds. The dashboard refreshes every 5 seconds. A visitor is active when a heartbeat was received in the last 65 seconds. Analytics sessions expire after 30 minutes of inactivity. Page duration is updated when a page is left.

Events include page_view, session_start, outbound_click, file_download, form_submit, scroll_90 and user_engagement. Form field values are not collected.

## Geolocation and map

If Cloudflare's visitor-location headers are available, they are used first. Enable Cloudflare's "Add visitor location headers" Managed Transform to provide city, region, country, continent and coordinates. See Cloudflare's Managed Transforms reference.

When those headers are unavailable or incomplete, BillKendra may send the visitor's public IP address to the IPWhois lookup service (ipwho.is) to obtain an approximate country/city location. The raw IP address is not saved in BillKendra's analytics tables. Approximate IP locations can be inaccurate, especially for VPNs, mobile networks and corporate gateways.

The IPWhois free endpoint currently documents 1,000 lookups per day and commercial use; geolocation is cached by random visitor ID for 30 days after success and briefly after a failed lookup. The service has no uptime guarantee on its free tier, so some visits may have no location. Review the provider's current terms before production scaling. Existing page views collected before this geo-enabled version have no location data and cannot be reconstructed because raw IPs were not retained.

## Data and privacy

Analytics tables store a random visitor identifier, hashed random analytics session identifier, page path and title, referring host, optional UTM values, broad device, browser/OS, screen resolution, browser language, approximate location, event names, view time and approximate duration.

Raw IP addresses, full URL query strings and form contents are not stored in BillKendra's analytics tables; only selected UTM source, medium and campaign tags are retained. The bk_vid visitor cookie lasts up to one year; bk_sid expires after 30 minutes of inactivity. Session counts and engagement-session metrics are reliable from this version forward; older records used a long-lived app session key and may combine multiple visits. The Privacy Policy and Cookie Policy describe the analytics and approximate geolocation processing.

## Database

The existing BillKendra MySQL database is used. The analytics schema creates or upgrades bk_page_views, bk_analytics_live, bk_analytics_events and bk_analytics_geo_cache automatically when the first page view or admin analytics page is opened.

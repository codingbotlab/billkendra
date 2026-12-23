# BillKendra Analytics

First-party analytics for BillKendra. It stores page path, page title, referring host, UTM source/medium/campaign, coarse device type, random visitor ID, visit time, and approximate page duration. It does not store raw IP addresses or form contents. Add a short privacy notice to the site's privacy policy before public launch.

## Database connection
The tracker reuses the existing BillKendra MySQL connection. It looks for a mysqli connection in one of these globals: $conn, $mysqli, or $db. It loads config.php (or includes/db.php) if present. The analytics table is created automatically on the first successful event.

## Track every page
Add this immediately before </body> on each HTML/PHP page:
<script src="/includes/analytics.js" defer></script>

The landing page already includes the script. For PHP pages, include the same script in the shared footer/layout so future modules are tracked automatically.

## Admin access
Open /admin/analytics.php. Access is denied unless the authenticated session contains one of:
- $_SESSION['is_admin'] = true
- $_SESSION['role'] = 'admin'
- $_SESSION['user']['role'] = 'admin'
- $_SESSION['user']['is_admin'] = true

Connect this check to the final BillKendra admin/user authentication implementation. Do not expose this page to ordinary business accounts.

## Reports
Page-wise views, unique visitors, average page duration, device mix, traffic sources, and recent activity are available for today, 7, 30, and 90 days.

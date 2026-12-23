# PIMS on BillKendra - separate private PWA

App: https://billkendra.com/pims/
First setup: https://billkendra.com/pims/setup.php
Login: https://billkendra.com/pims/login.php

PIMS has its own manifest and service worker scoped only to /pims/. Its installed app starts at /pims/ and does not open BillKendra. Existing BillKendra root manifest, service worker, pages, login and database are untouched.

The SQLite database is intentionally excluded from this public Git repository. During first-time setup upload the local file:
D:\PIMS\database\PIMS_Irrigation_Records.sqlite

The database is stored at pims/private-data/PIMS_Irrigation_Records.sqlite. Direct access to private-data is blocked by its own .htaccess. The PIMS API is protected by a separate PIMS password. It does not use BillKendra authentication.

Requirements: PHP with PDO_SQLite; Apache mod_rewrite; writable pims/private-data; PHP upload/post limits high enough for a roughly 34 MB database. API and database responses are not cached by the PIMS service worker.

After deployment, open setup.php once, enter the provided one-time setup key, create a PIMS password, select the SQLite file, then sign in. Install from Chrome menu > Install app / Add to Home screen.

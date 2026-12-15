# BillKendra — Hostinger setup

The account module requires a Hostinger web-hosting plan that supports PHP and MySQL. A static-only deployment will not execute PHP files.

## 1. Create the database
1. Open Hostinger hPanel → Databases → Management.
2. Create a MySQL database and a database user.
3. Open phpMyAdmin for that database.
4. Import `database.sql`.

## 2. Add private database configuration
1. Open hPanel → Files → File Manager → the website's document root (usually `public_html`).
2. Copy `config.example.php` to a new file named `config.php`.
3. Edit `config.php` and enter the database host, database name, database username and password shown in hPanel.
4. Keep `config.php` private. It is excluded from Git by `.gitignore`; do not paste database credentials into GitHub or ChatGPT.

## 3. Deploy
Deploy the repository contents to the domain document root, preserving the `includes` folder. Confirm that PHP files are handled by the hosting PHP runtime and that HTTPS is enabled.

## 4. Test
- Open `https://YOUR-DOMAIN/register.php` and create a test account.
- Confirm it redirects to `dashboard.php`.
- Log out and sign in again at `login.php`.
- Confirm that a different email creates a separate account.

## Important status
- Signup, password hashing, login sessions and a basic private dashboard are implemented in PHP.
- Database connection becomes active only after the database is created and private `config.php` is installed on Hostinger.
- Email verification, password reset, login throttling, billing, GST invoice generation, payment gateway and subscription enforcement are not implemented yet.
- Do not accept real customer data or payments until the remaining production security and business modules have been tested.

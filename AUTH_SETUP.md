# BillKendra signup and login setup

## 1. Database config (required)
The application deliberately does not contain database credentials. In Hostinger File Manager, copy `config.example.php` to `config.php` in `public_html`, then enter the database name, database username and password from Hostinger hPanel. Keep `config.php` private; it is excluded by `.gitignore`.

## 2. Tables
On the first request to a PHP page, the app creates `bk_users` and `bk_businesses` if they do not exist. Existing database tables are not dropped or altered.

## 3. Signup and login
- `/register.php`: creates a standard user with a password hash.
- `/login.php`: checks password hashes and active status.
- First signup redirects to `/onboarding.php` to create a business.
- Successful login redirects to `/dashboard.php`; if no business exists, dashboard sends the user to onboarding.
- `/logout.php`: ends the session.

## 4. Admin
New registrations are always standard users. To grant the site owner admin access after their account is created, run this SQL in phpMyAdmin, replacing the email with the owner's exact login email:
`UPDATE bk_users SET role='admin' WHERE email='owner@example.com';`
The same role is used by the private analytics dashboard.

## 5. Security notes
Passwords use PHP password_hash/password_verify, SQL uses prepared statements, forms use CSRF tokens, sessions are regenerated on authentication, and public signup cannot choose an admin role. Configure HTTPS in Hostinger. Password reset/email verification are not enabled until a trusted email delivery method is configured.

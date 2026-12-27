MEDIAKENDRA SETUP (separate from BillKendra)

1. In Hostinger hPanel > Databases > Management, create a NEW MySQL database and a NEW database user for MediaKendra. Do not reuse BillKendra's database.
2. Open phpMyAdmin for the new database and import mediakendra/schema.sql.
3. Edit mediakendra/config.php and enter the new database name, database user and database password.
4. Create/activate the mailbox admin@billkendra.com in Hostinger Email. In config.php set MK_SMTP_PASS to that mailbox password. SMTP host smtp.hostinger.com, port 587, STARTTLS.
5. Deploy the main branch to public_html. Open https://billkendra.com/mediakendra/

Features:
- Registration with email OTP
- Login with email OTP
- Forgot-password OTP and password reset
- OTP expires after 10 minutes; maximum 5 OTP requests per hour and 5 verification attempts
- User records and OTP records use mk_ prefixed tables in a separate database.

IMPORTANT:
- The app cannot send OTP until the database and SMTP credentials are configured.
- Keep config.php private; do not paste mailbox or database passwords into chat or commit them to GitHub.
- If Hostinger does not allow SMTP STARTTLS on port 587, check the mailbox's current SMTP settings in hPanel.

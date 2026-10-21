# Security update v6

## Included
- Blocks Super Admin accounts from being modified by the user action endpoint.
- Adds 5-failure/15-minute login limits by email and IP, plus OTP attempt invalidation and resend throttling. Rate limits use a locked local JSON store in `storage/`; for multi-server deployments, replace this with a shared database/cache limiter.
- Stores OTP and password-reset tokens as SHA-256 hashes. Existing OTP/reset tokens must be invalidated by the included migration.
- Adds authenticated delivery for contribution/expense/loan/repayment proofs. Direct access to sensitive upload folders is denied by Apache `.htaccess`. Gallery files are served through the authenticated endpoint.
- Adds Apache deny rules for `config/`, `database/`, `includes/`, and `storage/`; turns off directory listings and public debug output by default.
- Uses environment-based database settings and HTTPS-aware secure session cookies. Production mode refuses root/empty database credentials.
- Adds PHPMailer SMTP configuration. SMTP cannot be tested without your provider credentials. Local development defaults to private file logging for verification/reset links.

## Apply safely
1. Back up your project folder and database.
2. Extract this ZIP separately and copy the code into your project, preserving your database and existing `uploads/` files.
3. In phpMyAdmin, select `smart_community` and run `database/migrate_security_v6.sql` **once**. This intentionally invalidates existing OTP/reset links.
4. For local XAMPP, leave `APP_ENV=development` and `MAIL_MODE=log`; development links are written to `storage/mail_dev.log`, which Apache is denied access to. No debug errors are displayed by default.
5. For SMTP, run `composer install`, set the SMTP environment variables shown in `.env.example`, and set `APP_ENV=production`, `APP_DEBUG=0`, `MAIL_MODE=smtp`. Use a non-root DB account with a strong password and HTTPS.
6. Ensure Apache allows `.htaccess` overrides (`AllowOverride All`) for the protections to apply. Test direct URLs to `database/schema.sql`, `config/constants.php`, and a proof image; all must be denied.
7. Re-test all financial race scenarios and the existing regression suite.

## Limits
- Real SMTP delivery requires valid provider settings and has not been tested in this environment.
- Apache `.htaccess` behavior must be verified on your XAMPP configuration.
- The file-backed limiter is suitable for a single local server, not clustered deployments.
- Existing user uploads are not part of a code-only patch; keep your current uploads when applying it.

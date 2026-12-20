# Smart Community Savings & Micro-Loan Management System

**Final Year Project — 2026**

A web-based platform for community fund management and micro-lending.\

## Demo Video
https://github.com/user-attachments/assets/cd8d61d2-d266-4e12-b49e-7caffd484da9

## Features

- User registration with email OTP verification
- Role-based access (Super Admin, Category Admin, Member)
- Project-based fund contributions with proof upload
- Central fund allocation to projects
- Expense tracking with verified receipts
- Micro-loan system with guarantor workflow
- Loan credibility scoring for borrowers and guarantors
- Community voting (polls)
- Announcements and media gallery
- Audit log for critical actions
- Notification system
- Administrative notifications for registrations, complaints, loan applications, and pending contributions
- Dashboards and financial reports
- Member complaints and admin replies

## Tech Stack

- **Backend:** PHP 8.1+
- **Database:** MySQL / MariaDB 10.4+
- **Frontend:** HTML5, CSS3, Vanilla JavaScript
- **Charts:** Chart.js
- **Server:** Apache (XAMPP)


## Contribution verification rules

- The assigned Category Admin can verify pending contributions for their assigned projects, but cannot verify their own contribution.
- The Super Admin can verify general-fund contributions, contributions to projects without an active Category Admin, and the assigned Category Admin's own contribution.
- The Super Admin may also override-verify any ordinary member's project contribution; override actions are recorded in `audit_log` with `admin_override = 1`.
- Self-verification is blocked whenever another eligible admin exists (or proof is missing). As a sole active Super Admin with a valid uploaded proof file on disk, self-verification is permitted and recorded in `audit_log` with `self_verified = 1`.
- Registration, complaint, loan application, and a Category Admin's own project contribution create in-app notifications for Super Admin accounts.

## Loan approval override rule

- Loans normally progress from `guarantor_pending` to `under_review` once guarantors respond.
- Super Admin may explicitly override and approve a loan while still in `guarantor_pending`; this is recorded in `audit_log` with `guarantor_override = 1` and `previous_status = 'guarantor_pending'`.
- After approval, disbursement moves the loan to `repaying` and records `disbursed_at`; later repayments keep it in `repaying` until it becomes `completed`. Duplicate disbursement is rejected. Defaulted loans remain part of historical disbursement totals.

## Role demotion and response headers

- Super Admin can unassign a Category Admin from one project. This clears only that project's `category_admin_id`, leaves the global role and other assignments unchanged, and records an audit event and notification. Project and financial records remain intact.
- Global demotion changes the account role to Member and clears all of that user's project assignments in one transaction. Projects become unassigned for Super Admin review; project details, balances, contributions, allocations, expenses, and settlement history remain intact. The user is notified.
- Public project details show verified and pending itemized expenses. Pending expenses are labeled and do not affect verified expense totals or available balances; rejected expenses and proof files are not publicly shown.
- Loan lifecycle: `pending` / `guarantor_pending` → `approved` → `repaying` → `completed`. Successful disbursement records `disbursed_at` and moves directly from `approved` to `repaying`; duplicate disbursement is rejected.
- Shared response headers use a CSP that permits existing inline page scripts/styles, Chart.js from jsDelivr, and Google Fonts. The inline allowances reflect the current PHP-rendered pages and should be tightened if those assets are moved to separate files.

## Fresh installation

1. Install XAMPP and start **Apache** and **MySQL**.
2. Open phpMyAdmin and create a database named `smart_community` using `utf8mb4_unicode_ci`.
3. Import `database/schema.sql` into that empty database. The schema no longer drops tables or existing data.
4. Copy the project folder to `C:\xampp\htdocs\smart-community\`.
5. Check `config/db.php` and `config/constants.php` if your database credentials or folder name differ from the defaults.
   Set `APP_ENV=development` explicitly for a local XAMPP installation. Deployments must set `APP_ENV=production`; a missing or invalid value stops the application with a configuration error.
6. Create the first Super Admin from PowerShell. Set the three environment variables for this terminal session (use your own values):

   ```powershell
   $env:SC_ADMIN_NAME = "Your Name"
   $env:SC_ADMIN_EMAIL = "admin@example.com"
   $env:SC_ADMIN_PASSWORD = "Use-A-Unique-Password-12+"
   php database/seed.php
   ```

   Run the command from the project directory. The script is CLI-only and refuses to overwrite an existing email. Do not commit real credentials.

7. Open `http://localhost/smart-community/public/login.php` and sign in with the Super Admin email and password you supplied.

## Updating an existing database

1. Back up `smart_community` in phpMyAdmin first.
2. Select the existing database and import `database/migrate_v1_1.sql`.
3. The migration adds the missing password-reset and loan-document columns and creates the missing notifications, complaints, and project-media tables. It does not drop existing data.
4. If the migration reports an error, stop and review the error rather than deleting tables or importing the fresh-install schema over live data.

The migration targets MariaDB 10.4+ (as bundled with many XAMPP versions). Confirm the database version before running it.

## Important development notes

1. This is an academic project and has not been security-reviewed for production deployment.
2. Debug output is off by default. It is enabled only in the development environment when APP_DEBUG=1 is set. Configure real email delivery before using password reset or OTP with real users.
3. In the development environment only, config or db.php falls back to the local XAMPP user root with an empty password. Outside development, real database credentials must be set, and these local credentials must never be used on a public server.
4. Back up the database before schema changes. Never use destructive reset scripts on a database containing financial records.

## Authors

- M. Faraz Khan
- Umair Makhan

## License

Academic FYP — not for commercial use.

## Security update (v7)

See `SECURITY_V7_NOTES.md` for the latest security notes, and `SECURITY_V6_NOTES.md` for the v6 change list and safe upgrade steps. Back up the project and database, then run `database/migrate_security_v6.sql` once before using the updated authentication code. Never commit `.env`, SMTP credentials, uploaded proofs, or `storage/` logs.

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
- The Super Admin can verify general-fund contributions and the assigned Category Admin's own contribution to that project. Ordinary members' project contributions remain the assigned Category Admin's responsibility.
- Nobody can verify their own contribution.
- Registration, complaint, loan application, and a Category Admin's own project contribution create in-app notifications for Super Admin accounts.

## Fresh installation

1. Install XAMPP and start **Apache** and **MySQL**.
2. Open phpMyAdmin and create a database named `smart_community` using `utf8mb4_unicode_ci`.
3. Import `database/schema.sql` into that empty database. The schema no longer drops tables or existing data.
4. Copy the project folder to `C:\xampp\htdocs\smart-community\`.
5. Check `config/db.php` and `config/constants.php` if your database credentials or folder name differ from the defaults.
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

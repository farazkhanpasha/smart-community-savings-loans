# Smart Community Savings & Micro-Loan Management System

**Final Year Project — 2026**

A PHP and MySQL/MariaDB web application for managing community savings, project funds, expenses, and member micro-loans. The system provides role-based administration, financial record verification, loan workflows, audit trails, and financial monitoring.

## Demo

[Demo video](https://github.com/user-attachments/assets/cd8d61d2-d266-4e12-b49e-7caffd484da9)

## Features

### Accounts and administration
- Member registration with email OTP verification and administrative approval.
- Three roles: **Super Admin**, **Category Admin**, and **Member**.
- Project-specific Category Admin assignment, unassignment, and role demotion.
- Notifications for registrations, complaints, loan applications, and pending contribution reviews.
- Audit logging for important administrative and financial actions.

### Community funds and projects
- General/central fund and project-based contributions.
- Contribution proof uploads and pending, verified, or rejected review outcomes.
- Central-fund allocations to projects.
- Project expense submissions with receipt proof and verification.
- Project settlement and surplus transfer handling.
- Financial balances use verified records; pending or rejected records are not treated as verified income or expenses.

### Micro-loans
- Loan applications with one to three guarantors.
- Guarantor response and administrative review workflow.
- Loan approval, disbursement, repayment, and completion tracking.
- Rule-based borrower and guarantor credibility scoring.
- Loan and repayment history, with duplicate disbursement protection.

### Community features
- Announcements and notifications.
- Community polls and voting.
- Member complaints and administrative replies.
- Media gallery.
- Dashboards and financial reports.

### Financial Insights & Monitoring
- Super Admin financial overview for central fund health, contributions, expenses, loan activity, and pending work.
- Project-level monitoring of available balances, verified expenses, and pending expenses.
- Warning indicators for projects where combined pending expenses exceed the available project balance.
- Uses existing financial records and deterministic rules; **this module is not an AI/ML prediction system**.

## Technology stack

- **Backend:** PHP 8.1+
- **Database:** MySQL / MariaDB 10.4+
- **Frontend:** HTML5, CSS3, vanilla JavaScript
- **Charts:** Chart.js
- **Email:** PHPMailer
- **Web server:** Apache

The application uses server-rendered PHP pages and PDO for database access.

## Roles

| Role | Main responsibilities |
|---|---|
| Super Admin | Overall administration, user approvals, fund oversight, contribution and expense review, loan decisions, project management, and Financial Insights. |
| Category Admin | Manage assigned projects and review eligible contributions and expenses within the assigned scope. |
| Member | Use community features, contribute to funds, submit expenses or loan applications where permitted, respond as a guarantor, and view permitted records. |

Access is enforced on the server; hiding a navigation link is not the security boundary.

## Important financial and workflow rules

### Contribution verification
- An assigned Category Admin can verify eligible pending contributions for assigned projects, but cannot verify their own contribution.
- The Super Admin can verify general-fund contributions, contributions to projects without an active Category Admin, and an assigned Category Admin's own contribution.
- The Super Admin can override-verify an ordinary member's project contribution. The override is recorded in the audit log with the admin_override flag.
- Self-verification is blocked when another eligible administrator exists or proof is missing. A sole active Super Admin may self-verify with a valid proof file; the action is recorded with the self_verified flag.
- Only verified contributions are included in verified contribution totals and available-balance calculations.

### Expenses and project settlement
- Pending expenses are shown separately and do not reduce verified available balances until verified.
- Rejected expenses and their proof files are not exposed in public project details.
- A project cannot be settled while it has pending contributions.
- New contributions to a settled project are blocked.
- Expense verification checks the available project funds before approval.

### Central fund and project balances
- Project available balance is calculated from verified contributions and allocations, less verified expenses and surplus transferred.
- Central-fund position accounts for fund inflows, project allocations, loan outflows, verified loan repayments, and transferred project surplus.
- Financial operations use database transactions and locking where required to protect shared fund calculations.

### Loan lifecycle
- A submitted application may be in pending or guarantor_pending.
- guarantor_pending means the application is waiting for guarantor responses.
- Once the required guarantors respond, the application moves to under_review for the Super Admin's decision.
- The Super Admin can explicitly override-approve an application while it is still guarantor_pending; the override is recorded in the audit log.
- After approval, successful disbursement moves the loan to repaying and records disbursed_at.
- Verified repayments are recorded; the loan remains in repaying until it is completed.
- Duplicate disbursement is rejected. Completed and defaulted loans remain included in historical total-disbursed reporting.

## Security controls

Implemented controls include:
- Password hashing using PHP's password-hashing functions.
- Hashed OTP and password-reset tokens.
- CSRF protection for state-changing requests, with narrowly scoped pre-login exceptions where required.
- Role and permission checks on protected server-side pages and actions.
- Login and authentication rate limiting.
- Security response headers and Content Security Policy.
- Protected upload access and validation against unsafe file paths.
- Database transactions and row-level locking for sensitive financial operations.
- Audit records for important administrative overrides and actions.

These controls are implementation measures, not a claim of independent security certification. This academic project has not undergone a professional penetration test or production security review.

## Requirements

- PHP 8.1 or newer with PDO MySQL support.
- MySQL or MariaDB 10.4 or newer.
- Apache with PHP support and URL rewriting enabled as required by the project configuration.
- A configured mail transport for real OTP and password-reset email delivery.
- Python 3 and the requests package to run the HTTP test suite.

## Fresh installation

1. Install and start Apache, PHP, and MySQL/MariaDB. XAMPP is one supported local setup.
2. Create an empty database named smart_community using utf8mb4_unicode_ci.
3. Import database/schema.sql into that empty database. The fresh-install schema does not drop existing tables or data.
4. Place the project in your web server's document root. For XAMPP, a typical path is C:\xampp\htdocs\smart-community\. On a Linux Apache setup, use the configured document root (for example, /var/www/html/smart-community).
5. Review config/db.php and config/constants.php and configure the database credentials and application base URL for your environment.
6. Set APP_ENV=development explicitly for a local development setup. Deployments must set APP_ENV=production; a missing or invalid value stops the application with a configuration error.
7. Create the first Super Admin from the project directory using PowerShell:

   ~~~powershell
   $env:SC_ADMIN_NAME = "Your Name"
   $env:SC_ADMIN_EMAIL = "admin@example.com"
   $env:SC_ADMIN_PASSWORD = "Use-A-Unique-Password-12+"
   php database/seed.php
   ~~~

   The seed script is CLI-only and refuses to overwrite an existing email. Use your own credentials; do not commit real credentials.

8. Configure the application's database and email settings, then open http://localhost/smart-community/public/login.php (adjust the URL to match your local web-server configuration).

## Updating an existing database

1. Back up the existing smart_community database.
2. Review the migration instructions and version requirements for the migration you intend to apply.
3. Apply the appropriate SQL migration from the database/ directory to the existing database.
4. Do not import the fresh-install schema over a database containing existing records. If a migration reports an error, stop and inspect it rather than dropping tables or deleting data.

The repository includes versioned migrations. In particular, the documented database/migrate_v1_1.sql migration targets MariaDB 10.4+; review its contents and the current security update notes before applying it. The security notes also describe the required database/migrate_security_v6.sql upgrade. Back up first and do not assume that one migration replaces all others.

## Automated tests

The repository includes two automated suites:

- Financial repository tests: tests/run_financial.php
- HTTP end-to-end tests: tests/run_http.py

The latest recorded local run for the current implementation completed with **148/148 tests passing**:
- Financial suite: **61 passed**
- HTTP suite: **87 passed**

The suites must use a dedicated local test database named smart_community_test. **Never point either test runner at your development or production database.**

Read tests/README.txt before running the suites. In particular:
- The financial runner requires the explicit TEST_DB=smart_community_test setting and --yes when it is allowed to truncate test tables.
- The HTTP runner with --yes drops and recreates only the dedicated test database.
- Both runners reject remote database hosts and database names other than the dedicated test database.
- Test runs generate tests/financial_results.json and tests/http_results.json; these are generated output files.

The 148 passing tests cover the existing financial and HTTP test suites. They do not, by themselves, establish that every page has been manually checked in every browser or that the new Financial Insights page has dedicated automated role-access coverage. Complete the manual checks in the testing checklist before treating those checks as verified.

## Project documentation

- FINANCIAL_LOGIC_FIXES.md — financial calculation and workflow fixes.
- SECURITY_V6_NOTES.md — security changes and upgrade notes.
- SECURITY_V7_NOTES.md — later security hardening notes.
- TESTING_CHECKLIST.md — manual testing and verification checklist.
- tests/README.txt — test database setup and test runner safety details.

Some notes are historical development records. Check their dates and stated commit references before treating an older result as the current state.

## Known limitations and future work

The current implementation does not include:
- Integrated JazzCash or Easypaisa payment processing.
- Automated SMS delivery.
- Full Urdu/English bilingual support.
- AI/ML-based financial forecasting or automated credit decisions.
- Production-grade identity verification, two-factor authentication, or a complete regulatory KYC process.

The credibility score is rule-based. It should not be described as a trained machine-learning model.

## Important development and deployment notes

1. This is an academic project and has not been independently security-reviewed for production deployment.
2. Debug output is off by default. It is enabled only in the development environment when APP_DEBUG=1 is set.
3. Configure real email delivery before using OTP or password reset with real users.
4. In development only, the database configuration may fall back to the local XAMPP root user with an empty password. Never use these local credentials on a public server.
5. Back up the database before schema changes. Never use destructive reset scripts on a database containing financial records.
6. Never commit .env files, SMTP credentials, uploaded proofs, or private contents of storage/ logs.

## Authors

- M. Faraz Khan
- Umair Makhan

## License

Academic FYP — not for commercial use.

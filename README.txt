========================================
Smart Community Savings & Micro-Loan System
Setup Instructions
========================================

REQUIREMENTS
------------
- XAMPP (with PHP 8.1+ and MySQL/MariaDB)
- A web browser

SETUP STEPS
-----------
1. Install XAMPP. Start Apache and MySQL.

2. Copy the "smart-community" folder into:
   C:\xampp\htdocs\
   
   So the path becomes:
   C:\xampp\htdocs\smart-community\

3. Open http://localhost/phpmyadmin

4. Create a new database called: smart_community
   - Collation: utf8mb4_unicode_ci

5. With smart_community selected, click the "Import" tab.

6. Import the file: smart_community_database.sql
   (included in this zip, at the top level)

7. Open in browser:
   http://localhost/smart-community/public/login.php

LOGIN CREDENTIALS
-----------------
Super Admin:
  Email:    admin@community.local
  Password: Admin@123

Demo users (all password = Demo@123):
  Emails look like: firstname.lastname.123@demo.local
  (see the Users page after logging in)

TROUBLESHOOTING
---------------
- If Apache or MySQL won't start, check port 80/3306 aren't in use.
- If pages 404, confirm the folder name is exactly "smart-community".
- If "Database connection failed", verify the DB name is "smart_community".
- Windows may hide .htaccess files; use "show hidden files" to see them.

FOLDERS WITH EMPTY DIRS
-----------------------
uploads/
  contributions/
  expenses/
  gallery/
  loans/
  repayments/
These may be empty. They will be created on first upload — but if the
host is restrictive, create them manually with read/write access.

========================================
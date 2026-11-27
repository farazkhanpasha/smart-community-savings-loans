Smart Community - automated test scripts (see Appendix A of the report)

Requirements: PHP 8.1+ (pdo_mysql), MariaDB/MySQL, Python 3 with 'requests', the 'mariadb' (or 'mysql') command-line client.
1. Create database 'smart_community' and a DB user with all privileges on it.
2. export DB_USER=<user> DB_PASS=<password> SC_ROOT=<path to smart-community folder>
3. Import database/schema.sql  (run_http.py recreates the database itself; it uses the 'mariadb' CLI with your default credentials.)
4. php run_financial.php      -> 46 checks, writes financial_results.json
5. python3 run_http.py        -> 66 checks, writes http_results.json
Edit the script's 'mariadb' CLI calls to 'mysql' if you use MySQL.

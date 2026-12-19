Smart Community - automated test scripts

Requirements: PHP 8.1+ (pdo_mysql), MariaDB/MySQL, Python 3 with 'requests', the 'mariadb' (or 'mysql') command-line client.

IMPORTANT SAFETY NOTICE
Both runners require the explicit `TEST_DB=smart_community_test` setting and a local database host
(`127.0.0.1`, `localhost`, or `::1`). Neither infers its target from `DB_NAME`; both refuse other
database names and remote hosts. The HTTP suite drops and recreates this database. The financial
suite truncates its tables only when `--yes` is supplied.

1. Create a dedicated test database (NEVER use `smart_community`):
   CREATE DATABASE smart_community_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   GRANT ALL PRIVILEGES ON smart_community_test.* TO '<test_user>'@'127.0.0.1';
   FLUSH PRIVILEGES;

   Import the schema into the test database (needed before run_financial.php):
   mariadb smart_community_test < database/schema.sql

2. Export connection variables for the test database:
   export TEST_DB=smart_community_test
   # For run_http.py, DB_HOST must be local (default: 127.0.0.1).
   export DB_USER=<test_user>
   export DB_PASS=<test_password>
   export SC_ROOT=<path to smart-community folder>
   (Optional, if your test user cannot DROP/CREATE databases:
    export TEST_ADMIN_DB_USER=<admin_user>
    export TEST_ADMIN_DB_PASS=<admin_password>)

3. Run the financial repository suite (refuses non-empty DB unless --yes is passed):
   php tests/run_financial.php --yes      -> writes tests/financial_results.json

4. Run the HTTP end-to-end suite (drops and recreates ONLY TEST_DB when --yes is passed):
   python3 tests/run_http.py --yes        -> writes tests/http_results.json

Note: Both runners preserve any existing storage/mail_dev.log and storage/auth_rate_limits.json
files and clean up temporary uploaded test proof files in teardown.
Edit the script's 'mariadb' CLI calls to 'mysql' if you use MySQL.

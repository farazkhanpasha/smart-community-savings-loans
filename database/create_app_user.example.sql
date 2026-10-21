-- Example only: change the password before running. Run as a database administrator.
CREATE USER 'smart_community_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON smart_community.* TO 'smart_community_app'@'localhost';
FLUSH PRIVILEGES;
-- Configure DB_USER=smart_community_app and DB_PASS with the same password.

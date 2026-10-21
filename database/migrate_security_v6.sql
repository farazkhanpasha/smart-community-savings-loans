-- Security update v6. Run once in phpMyAdmin against smart_community.
-- Existing OTP codes/reset tokens will be invalidated because their storage format changes.
UPDATE users SET otp_code = NULL, otp_expires_at = NULL, password_reset_token = NULL, password_reset_expires_at = NULL;
ALTER TABLE users MODIFY otp_code VARCHAR(64) DEFAULT NULL;

# Security update v7

## Changes
- Denies all direct HTTP access to `uploads/`; authorized documents continue to be delivered through `public/file.php`.
- Makes login-attempt reservation atomic under the shared file lock, preventing concurrent requests from bypassing the limit.
- Keeps a five-attempt/15-minute limit per email and raises the shared-IP threshold to 40 attempts/15 minutes to reduce lockouts on shared networks. A successful login clears that IP's counter.
- Blocks root-level Markdown documents and all `.env` variants through Apache `.htaccess`.

## Validation
- PHP syntax checks and ZIP integrity checks are required before use.
- Live concurrency tests and direct-URL denial tests must be repeated on the target XAMPP/Apache setup with `AllowOverride All`.
- If Apache ignores `.htaccess`, uploaded files must be moved outside the document root or access must be denied in the virtual-host configuration.
- The file-backed rate limiter is intended for a single server, not clustered deployments.


## Additional final-package hardening
- Forgot-password limits and OTP resend/verification limits now reserve attempts atomically, avoiding check-then-increment races under concurrent requests.
- The distributable ZIP must not include `.git/`, real uploaded receipts/media, or development logs. Keep only upload-folder `.htaccess` and `.gitkeep` placeholders; real user uploads and logs are local runtime data.

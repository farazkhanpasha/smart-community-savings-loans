# Fixed v4 — follow-up financial safeguards

This update is based on Fixed v3 and does not change the database schema.

## Changes

1. **Expense verification is transactional.** Verification locks the related project row, rechecks the expense's pending status, checks that the project is still open/ongoing, recalculates the current available project balance, and updates the expense in the same transaction. This serializes expense verification against other expense verifications, surplus transfers, and project settlement that use the same project-row lock.
2. **Refused loan disbursements are not audited as successful.** The `loan.disburse` audit event is written only after the disbursement function reports success.
3. **Missing loan IDs are handled safely.** The quick-disbursement action checks that the loan exists before reading its fields.
4. **Repayment submissions are checked under a loan-row lock.** Verified and pending repayments are summed again inside a transaction before a new pending repayment is inserted. Concurrent submissions for the same loan are serialized.

## Validation performed

- PHP syntax check passed for all 79 PHP files using `php -l`.
- Live MariaDB/concurrency tests were not run in this environment. Repeat the expense-verification, surplus-transfer, settlement, and concurrent repayment tests against your XAMPP database before relying on the update.

## Apply safely

Back up your current project folder first. Copy the files from this ZIP over the project files, preserving your existing `config/db.php`, uploads, and database. No schema migration is included or required by these changes. Do not drop or recreate your database.

# Financial logic fixes (v3)

This update keeps the existing PHP/MySQL/XAMPP structure and changes the financial repository functions and related POST handlers.

## Changes

- Project surplus is now limited by both the target-based surplus and the actual project balance after verified expenses, allocations, and earlier surplus transfers.
- Surplus transfers re-read and validate the project status and available surplus inside a transaction while locking the project row.
- Project settlement locks the project row, recalculates its balance inside the transaction, rejects repeated settlement and negative balances, returns no more than the actual balance, and records the completion in the same transaction.
- Central-fund allocations are validated inside a transaction. A MySQL/MariaDB named lock serializes central-fund allocations against loan disbursements, and allocations are restricted to open/ongoing projects.
- Loan approval/rejection/disbursement now enforces allowed state transitions. Disbursement checks the current central balance while holding the central-fund lock and commits the status change atomically.
- Repayment verification locks the relevant rows, rechecks the verified total, refuses repayment amounts that would exceed `total_payable`, and marks the loan completed in the same transaction when fully paid.
- POST handlers show validation/transaction errors instead of exposing an uncaught exception for allocation and surplus transfer.

## Important accounting convention

The existing schema uses a negative `allocations.amount` row to record unused allocation funds returned to the central fund during settlement. This patch preserves that ledger convention to avoid an unrelated schema redesign. Reports should label this clearly; a future migration could replace it with a dedicated allocation-return ledger event.

## Manual XAMPP test plan

Use a test database and small amounts. Back up the database first. For each test, verify both the UI result and the corresponding rows in `contributions`, `allocations`, `expenses`, `project_surplus`, `loans`, and `loan_repayments`.

1. **Surplus cap:** Create a project with target 50,000, verified project contributions 100,000, verified expenses 60,000. Available balance should be 40,000 and transferable surplus must not exceed 40,000.
2. **Allocations:** With central available funds 1,000, allocate 700 successfully; a further allocation of 400 must fail. Allocation to a completed/cancelled project must fail.
3. **Settlement:** Settle a project with 40,000 available; the returned total must be exactly 40,000 and project status becomes completed. A second settlement attempt must fail. A project with a negative calculated balance must not be settled.
4. **Loan state:** A loan in `under_review` can be approved; a loan not in `approved` cannot be disbursed; disbursement persists `disbursed`, first repayment moves it to `repaying`, and a fully repaid loan becomes `completed`. A loan already disbursed/completed cannot be approved or disbursed again.
5. **Central-fund check:** If central funds are 1,000, a 900 loan can be disbursed; another 200 loan must not be disbursed unless additional central funds arrive. Test allocations and disbursements in two browser sessions if possible.
6. **Repayment cap:** For a loan with 1,000 remaining, a verified repayment of 700 followed by a pending repayment of 400 must reject the second verification. A valid final repayment should mark the loan completed.
7. **History:** Confirm rejected operations do not create a financial ledger row or change a loan/repayment status.

## Validation status

All PHP files passed `php -l` syntax checks in the available environment. This environment does not have the project's MySQL database running, so database transactions, concurrent requests, and browser workflows still require testing in the user's XAMPP installation. Do not treat syntax checks as proof of runtime correctness.

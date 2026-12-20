# Manual Test Checklist — Verification & Notifications

Use a development database only. Sign in as the appropriate test accounts and check the in-app notification bell/list.

## Contribution verification permissions

1. Sign in as an ordinary member and submit a contribution to a project assigned to Category Admin A.
   - Expected: Category Admin A receives an in-app notification.
   - Expected: Super Admin does not receive a project-contribution notification for this ordinary member contribution.
2. Sign in as Category Admin A and open Verify Contributions.
   - Expected: the ordinary member's contribution is listed and can be verified/rejected.
3. Sign in as Category Admin A and submit a contribution to their own assigned project.
   - Expected: the Category Admin cannot verify their own contribution and it is not listed as actionable for them.
   - Expected: Super Admin receives a notification and sees the pending contribution.
4. Sign in as Super Admin and verify an ordinary member's project contribution (administrative override).
   - Expected: verification succeeds and `audit_log.meta` records `admin_override = 1`.
5. Submit a General/Central Fund contribution.
   - Expected: Super Admin receives a notification and can verify it. If another active Super Admin exists (or proof is missing), the contributor cannot self-verify; a sole active Super Admin with valid uploaded proof can self-verify with `self_verified = 1` logged in `audit_log.meta`.
6. Submit a contribution as Super Admin to a project assigned to Category Admin A.
   - Expected: Category Admin A can verify it; the Super Admin cannot verify their own contribution while Category Admin A is active.

## Administrative notifications

1. Register a new user.
   - Expected: Super Admin receives “New user registration”; the registering user receives their welcome notification.
2. Submit a complaint as a logged-in member.
   - Expected: Super Admin receives “New complaint submitted”.
3. Apply for a loan as an eligible member/category admin.
   - Expected: Super Admin receives “New loan application”; selected guarantors receive their guarantor requests.
4. For each event, open the notification from the bell/list.
   - Expected: it appears in the unread count and its link opens the relevant management page.

## Project assignments, expense transparency, and loans

1. As Super Admin, unassign a Category Admin from one of two assigned projects.
   - Expected: only the selected project's admin assignment becomes NULL; the user's role remains Category Admin and the other assignment stays intact. An audit event and project-specific notification are recorded.
2. Globally demote a Category Admin with assigned projects.
   - Expected: role becomes Member and all their project assignments become NULL in one transaction. Project and financial records remain unchanged; a failed operation leaves role and assignments unchanged.
3. Open a project detail page as a visitor or ordinary member.
   - Expected: verified and pending itemized expenses appear with category, amount, date, and status. Pending expenses do not reduce the verified expense total or available balance. Rejected expenses and proof files are not exposed. Expense controls remain unavailable.
4. Disburse an approved loan as Super Admin.
   - Expected: status moves directly to `repaying`, `disbursed_at` is recorded, and a second disbursement or invalid state is rejected. Repayments continue to `completed` when fully paid.

## Before testing

- Confirm the `notifications`, `complaints`, and `project_media` tables exist.
- Confirm at least one Super Admin account exists and can sign in.
- If the notification list is empty, inspect PHP/Apache logs and confirm the correct database is selected in `config/db.php`.

## Test results

- Date: 27 Nov 2026
- Tested commit: 093ff89
- Environment: Local PHP/MariaDB test setup, development database, demo accounts
- Tester: M. Faraz Khan

| Check | Result |
|---|---|
| Member project contribution notifies assigned Category Admin only | Pass |
| Category Admin can verify/reject ordinary member contribution | Pass |
| Category Admin cannot verify own contribution; Super Admin is notified | Pass |
| Super Admin override verification of ordinary member project contribution is allowed and audited (`admin_override = 1`) | Pass — re-run on `smart_community_test` on 20 Dec 2026; see `tests/http_results.json` (`VER-02`) |
| General/Central Fund contribution can be verified by Super Admin | Pass |
| Super Admin contribution is verified by Category Admin, not self | Pass |
| New registration notifies Super Admin and welcomes user | Pass |
| Complaint notifies Super Admin | Pass |
| Loan application notifies Super Admin and guarantors | Pass |
| Notification unread count and links open correct pages | Pass |

Project assignment, expense history, and loan lifecycle checks should be run with the automated suite as well as the manual cases above; public expense proof paths are intentionally omitted.

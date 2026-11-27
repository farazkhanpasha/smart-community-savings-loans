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
4. Sign in as Super Admin and attempt to verify an ordinary member's project contribution by submitting a crafted POST (or testing the page after temporarily making it visible in a test environment).
   - Expected: the server rejects it; only the assigned Category Admin may verify that project contribution.
5. Submit a General/Central Fund contribution.
   - Expected: Super Admin receives a notification and can verify it, unless the logged-in Super Admin is the contributor.
6. Submit a contribution as Super Admin to a project assigned to Category Admin A.
   - Expected: Category Admin A can verify it; the Super Admin cannot verify their own contribution.

## Administrative notifications

1. Register a new user.
   - Expected: Super Admin receives “New user registration”; the registering user receives their welcome notification.
2. Submit a complaint as a logged-in member.
   - Expected: Super Admin receives “New complaint submitted”.
3. Apply for a loan as an eligible member/category admin.
   - Expected: Super Admin receives “New loan application”; selected guarantors receive their guarantor requests.
4. For each event, open the notification from the bell/list.
   - Expected: it appears in the unread count and its link opens the relevant management page.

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
| Super Admin crafted verification attempt is rejected by server | Pass |
| General/Central Fund contribution can be verified by Super Admin | Pass |
| Super Admin contribution is verified by Category Admin, not self | Pass |
| New registration notifies Super Admin and welcomes user | Pass |
| Complaint notifies Super Admin | Pass |
| Loan application notifies Super Admin and guarantors | Pass |
| Notification unread count and links open correct pages | Pass |

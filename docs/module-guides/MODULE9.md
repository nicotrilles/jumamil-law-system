# Module 9 — Accounts and audit history

> Roles are described in [`../ROLES.md`](../ROLES.md). This guide covers the Managing Attorney account, deployment-owner setup, and end-to-end checks.

## 1. Install the update

1. Back up the `jumamil_law_restart` database and `storage/private`.
2. From the project root, run `composer install --no-dev`. This retains the existing PDF import package and installs the audit PDF exporter.
3. In phpMyAdmin, select `jumamil_law_restart` and import `database/module9.sql` once. The migration adds the authentication-event and setup-token tables, seeds the permission catalog, and grants the current Module 1–8 defaults. It does not replace account or case data.
4. Run `tests/run.php` after MySQL is running. The integration checks expect the development sample data and the Module 9 migration. Run the tests only against development data: browser smoke checks append sign-in events that remain in audit history.

## 2. First-time Attorney setup or recovery

Only the deployment owner with command-line access can issue an Attorney setup token. Open PowerShell in `C:\xampp\htdocs\jumamil-law-system`:

```powershell
php bin\issue-attorney-token.php initial
```

Copy the token from the console output and enter it at `http://localhost/jumamil-law-system/auth/attorney_setup.php`. The initial Attorney chooses their own full name, username, and password. Initial setup is blocked if an active Managing Attorney already exists.

For a locked-out sole active Attorney, issue a recovery token instead:

```powershell
php bin\issue-attorney-token.php recovery
```

Recovery requires exactly one active Managing Attorney and replaces that account's password and profile. Tokens expire after 30 minutes, can be used once, and only their SHA-256 hashes are stored. Do not send the token through chat or put it in a URL.

## 3. Account behavior

- The Attorney can create fixed-role Office Staff accounts. A random temporary password is displayed only in the creation response; the database stores only its password hash. The account must change it before using the rest of the system.
- The Attorney can edit account names and usernames, deactivate or reactivate staff, and issue a one-time temporary password reset. A reset requires a password change at next sign-in. Reactivation preserves the current password.
- Accounts are never routinely deleted. Create, deactivate, and reactivate actions append rows to `user_status_history`.
- An active Attorney account cannot be deactivated from the account detail page. Use **Managing Attorney handover** to create the successor and deactivate the current Attorney atomically. The successor receives a one-time temporary password and must change it at first sign-in.
- Ordinary pages and data actions are protected server-side. The role-permission editor can enable or disable editable grants only within their established role; it cannot move processing powers to the Attorney or Attorney-only decisions to staff. Document review, signing confirmation, archive verification, template management, account management, audit viewing, and permission management remain protected Attorney-only permissions.

## 4. Audit history

Open **Audit history** from the Attorney navigation. The newest-first timeline merges existing `activity_logs` with sign-in and Attorney setup/recovery events. Filter by actor/related user, event type, local date range, and related record type plus ID. Results are paginated. **Export filtered PDF** exports all matching rows with actor, timestamp, action, description, and related record.

The login audit records the attempted username and outcome (`success`, `failure`, `inactive`, or `throttled`). It never stores passwords, password hashes, setup tokens, session IDs, or IP addresses. The report contains no credentials or hashes. Audit rows can only be appended by application functions; there is no edit, delete, or purge interface. Audit history is retained indefinitely.

## 5. End-to-end checklist

Use the development accounts (`attorney.dev`, `staff1.dev`, and `former.dev`) after confirming MySQL and the Module 9 migration are ready.

### Accounts (Managing Attorney)

- [x] Open `accounts/`. The page lists office accounts and provides a create form and status filter.
- [x] Create a staff account with a new username. The response displays the generated temporary password once. Reloading the form response must not create another account or redisplay the password.
- [x] Sign out and sign in as the new staff account. The system requires a password change before opening the dashboard.
- [x] Edit the account's name and username. Verify the new username can sign in.
- [x] Reset its password. The new temporary password appears once; the old password no longer works and the account must change the new one.
- [x] Deactivate the account. It cannot sign in, and `user_status_history` contains the status change. Reactivate it; the current password is preserved.
- [x] Open an account's detail page and verify its status history is read-only and shows the actor and time.
- [ ] Open the active Attorney's details: deactivation is not offered. Visit **Managing Attorney handover**, create a successor, and verify the success page shows the temporary password once. The old Attorney becomes inactive and exactly one Attorney remains active. Run this only in a disposable development database.

### Audit and role permissions (Managing Attorney)

- [x] Open `audit/`. New account actions and the recent sign-in are visible, newest first.
- [x] Filter by user, event type, date range, and related record; clear filters and move between pages.
- [x] Export the filtered PDF. Verify actor, time, action, description, and related record are included and no password/token/hash appears.
- [x] Open `accounts/permissions.php`. Toggle an editable Office Staff grant and verify the corresponding server-side action changes. Capabilities cannot be reassigned across the role boundary; protected Attorney-only permissions are fixed.

### Denied access and one-time setup (Office Staff / deployment owner)

- [x] Sign in as Office Staff and directly open `accounts/`, `accounts/permissions.php`, `audit/`, and `audit/export.php`. Each returns **Access denied** (HTTP 403); the links are not in the staff navigation.
- [ ] With an active Attorney account present, attempt to issue another `initial` token; the CLI refuses. In a disposable database without an active Attorney, issue an `initial` token, complete setup, and verify reusing the token is refused.
- [x] Submit a wrong password, use an inactive account, and submit during the 30-second login lock. Verify the audit records only the attempted username and outcome. No password or IP address is present.

## 6. Out of scope

No client accounts, third application role, custom roles, per-user permissions, routine account deletion, audit-log editing/deletion/purging, email-based password reset, Attorney-facing recovery CLI, or additional Attorney role is introduced.

> **Note:** this guide was written before the folder restructure. Page addresses have changed (see the table in ../../README.md). The checklist steps are otherwise still valid.

# Jumamil Law System — Module 1 (Login, menus, dashboard)

## 1. Install (about 3 minutes)
1. Extract the ZIP so the folder is **`C:\xampp\htdocs\jumamil-law-system`** (the folder that contains `index.php`, `config`, `includes`...).
2. In XAMPP Control Panel, make sure **Apache** and **MySQL** are started.
3. Your database `jumamil_law_restart` must already be imported with files 01, 02 and 03 (you did this).
4. Open <http://localhost/jumamil-law-system/> in your browser. You should see the sign-in page.

**Only if you see "Cannot connect to the database":** open `config/config.php` and check the `DB_USER` / `DB_PASS` lines. XAMPP's default is user `root` with an empty password. Never send that file to anyone.

## 2. Sample accounts (development only)
Password for all of them: `DevPass#2026`

| Username | Role | Expected behaviour |
|---|---|---|
| `attorney.dev` | Managing Attorney | Sees every menu item, "Documents to review", and "Recent activity" |
| `staff1.dev`, `staff2.dev` | Office Staff | No Templates / Audit history / Accounts; sees "Documents needing work" |
| `former.dev` | Office Staff (inactive) | Sign-in refused with an "inactive" message |

## 3. Run the automated tests
Open <http://localhost/jumamil-law-system/tests/run.php>. You should see **28 of 28 passed** (15 unit tests, 13 integration tests).
They only read your database. They expect the untouched sample data. If you have changed or added records, a few numbers will no longer match; that is expected.

## 4. Click-through checklist (end-to-end test, do it once in the browser)
Mark each item as you test it.

**Sign-in**
- [ ] Opening `/dashboard.php` while signed out sends you to the sign-in page.
- [ ] Wrong password shows "Invalid username or password."
- [ ] `former.dev` shows the "inactive" message.
- [ ] Five wrong passwords in a row makes the sixth attempt wait 30 seconds, even with the right password.
- [ ] `staff1.dev` signs in and lands on the Dashboard.

**Dashboard as Office Staff**
- [ ] The numbers are: Open requests **2** (1 completed), Documents in progress **3** (1 draft), Awaiting attorney review **1** (1 sent back for revision), Clients **5**.
- [ ] "Recent requests" shows 4 rows with real client names.
- [ ] "Documents needing work" lists the Affidavit draft and the Affidavit of Loss (revision required).
- [ ] The menu has **no** Templates, Audit history or Accounts.
- [ ] Clients, Requests, Documents and Scans & archive open a page that says **"Placeholder: this screen is not built yet"**.

**Dashboard as Managing Attorney** (sign out, then `attorney.dev`)
- [ ] The panel is "Documents to review" and shows "SPA - Juan to Ana".
- [ ] "Recent activity" is visible with 5 entries.
- [ ] Templates, Audit history and Accounts appear in the menu.

**Password change**
- [ ] "Change password" (top right) rejects a wrong current password and a password shorter than 8 characters.
- [ ] A valid change succeeds. Then in phpMyAdmin the `activity_logs` table has a new `user.password_changed` row, and the `password_hash` of that user changed. **Change it back or remember the new password.**

**Security**
- [ ] Opening `http://localhost/jumamil-law-system/config/config.php` directly shows **403 Forbidden** (not a blank page and not the source).
- [ ] Opening `http://localhost/jumamil-law-system/storage/private/templates/spa/v1.html` shows **403 Forbidden**.
- [ ] The "Sign out" button (arrow icon, bottom left) returns to sign-in; Back button then cannot show the dashboard.

## 5. What is real and what is a placeholder
- **Real:** sign-in, sign-out, session, role-based menu and page access, first-login/forced password change, password change, activity log entry, every number and list on the dashboard.
- **Placeholder (labelled "Soon"):** Clients, Requests, Documents, Scans & archive, Templates, Audit history, Accounts. The dashboard rows are display-only until their modules exist.

## 6. Provisional choices (the owner has not decided these yet)
- Password rule: at least 8 characters, at most 72, not equal to the username.
- No automatic sign-out after inactivity yet.
- Failed sign-ins are not written to the activity log (the docs leave this open).
- Five wrong attempts pause sign-in for 30 seconds for that browser session. This is a simple safeguard, not a full lockout policy.

## 7. Next: Module 2 — Clients
Add, edit, search and list clients, saved to the real `clients` table.

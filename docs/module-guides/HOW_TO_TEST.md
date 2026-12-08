# How to test the system (read this once)

## 1. The three kinds of checking
| What | Where | What it tells you |
|---|---|---|
| **Automated tests** | `jumamil-law-system/tests/run.php` | The computer runs hundreds of small checks (unit tests of single rules, plus integration tests against the database) and shows ✅ or ❌. You just open the page. |
| **Click-through test** (the checklists in `docs/module-guides/`) | The pages of the system itself | *You* use the system like a real user, step by step, and tick each box. This catches things that look wrong or confusing. |
| **Database check** | phpMyAdmin | Confirms the information was really saved, in the right table. |

The checklists in the guides are click-through tests: each step says **which page to open** (its address), **who to sign in as**, **what to do**, and **what you should see**.
Full address = `http://localhost/` + the path shown. Example: `jumamil-law-system/documents/view.php?id=134` means `http://localhost/jumamil-law-system/documents/view.php?id=134`.

## 2. Write down your own numbers
Pages are identified by a number in the address bar after `id=`. Your numbers are not the same as mine, so each guide uses these names:

| Name in the guide | Meaning | How to find it |
|---|---|---|
| **REQ** | the number of your test request | Open `jumamil-law-system/requests/`, click your request, look at the address bar: `...requests/view.php?id=`**`7`**. REQ = 7. |
| **DOC** | the number of your test document | Open `jumamil-law-system/documents/`, click your document (or open it from its request): `...documents/view.php?id=`**`134`**. DOC = 134. |

When a step says `jumamil-law-system/documents/view.php?id=DOC`, replace **DOC** with your number.
The sample records have fixed numbers: for example **document 4** is a fully signed and registered sample, and **request 3** is a completed sample.

## 3. Who to sign in as
Password for all: `DevPass#2026`.
| Username | Role |
|---|---|
| `staff1.dev` / `staff2.dev` | Office Staff |
| `attorney.dev` | Managing Attorney |

**Tip:** to be signed in as two people at once, use a normal browser window for one and a **private/incognito window** for the other.

## 4. Page map (where things are)
| Page | Address | Who |
|---|---|---|
| Sign in | `jumamil-law-system/auth/login.php` | everyone |
| Dashboard | `jumamil-law-system/dashboard/` | everyone |
| Clients: list, add, view | `jumamil-law-system/clients/` · `clients/form.php` · `clients/view.php?id=N` | everyone |
| Requests: list, new, view | `jumamil-law-system/requests/` · `requests/form.php` · `requests/view.php?id=REQ` | everyone |
| Documents: list | `jumamil-law-system/documents/` (add `?status=all` to include cancelled) | everyone |
| Add a document to a request | `jumamil-law-system/documents/form.php?request_id=REQ` | everyone |
| A document | `jumamil-law-system/documents/view.php?id=DOC` | everyone |
| Edit the draft | `jumamil-law-system/documents/edit.php?id=DOC` | everyone |
| **Review (approve / revise)** | `jumamil-law-system/documents/review.php?id=DOC` | **Attorney only** (staff see "Access denied") |
| Exact copy of a version | `jumamil-law-system/documents/version.php?id=N` (N = version number in the system, found by clicking "View exact copy") | everyone |
| Print | `jumamil-law-system/documents/print.php?id=DOC` | everyone |
| Signatories and signing | `jumamil-law-system/documents/signing.php?id=DOC` | everyone (confirming: Attorney only) |
| Notarial registration | `jumamil-law-system/documents/registration.php?id=DOC` | everyone |
| Automated tests | `jumamil-law-system/tests/run.php` | everyone (development only) |

## 5. Checking the database in phpMyAdmin
1. Open `http://localhost/phpmyadmin`.
2. In the left list click **`jumamil_law_restart`**, then click the table named in the step (for example `document_prints`).
3. Click the **Browse** tab at the top. The newest rows are at the end. To see the newest first, click the first column's name (for example `print_id`) **twice**.
4. Read the columns named in the step.

Tables the modules write to:
| Module | Tables |
|---|---|
| Clients | `clients` |
| Requests | `requests`, `request_clients`, `request_status_history` |
| Documents | `request_documents`, `document_status_history` |
| Submit and review | `document_versions`, `version_files`, `document_reviews` |
| Print, sign, register | `document_prints`, `document_signatories`, `document_executions`, `document_registrations`, `registration_changes` |
| Everything | `activity_logs` (important actions) |

## 6. If a step does not match
Do not worry about it; that is what testing is for. Tell me: **the guide and step** (for example "Module 6, D3"), **who you were signed in as**, **what you saw instead** (a screenshot is best), and the number in the address bar. Never send passwords.

## 7. Starting over (only if you want the original sample data back)
This **deletes everything** in the database, including your test records. In phpMyAdmin: click `jumamil_law_restart` → **Operations** tab → **Drop the database**. Then import `01`, `02` and `03` again (and `04` if you want the extra clients). Also delete the files in `storage\private\versions\` whose names look like `v2-1a2b3c4d.html` (keep the three `v1.html` files).

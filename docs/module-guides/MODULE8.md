# Module 8 — Templates (Managing Attorney)

> New to this guide format? Read `docs/HOW_TO_TEST.md` first. Roles are in `docs/ROLES.md`.
> Full address = `http://localhost/` + the path written in each step.

## 1. Install the update
Extract `jumamil-law-system-module8.zip` over `C:\xampp\htdocs\jumamil-law-system` and choose "Replace files". If you edited `config/config.php`, do not replace that one file. Then run `composer install --no-dev` from `C:\xampp\htdocs\jumamil-law-system` to install the PDF import dependency. No database import is needed.

## 2. Automated tests
Go to `jumamil-law-system/tests/run.php`
- [ ] You see **220 of 220 passed**. The last three rows ("Smoke (pages render)") open **every page** of the system as Office Staff and as the Attorney through your web server and fail if a page shows a PHP error. (Opening the page can take a few seconds longer now.)

## 3. What this module does
- A **template** is the starting text of a document. It belongs to one **document type** (Affidavit, Deed of Sale…).
- A template has numbered **versions**. A version is **never changed**: a change means a **new version** (saved as its own read-only file with a checksum).
- **Documents remember the exact version** they started from. A new version only affects **new** documents.
- **Retire** a template to stop offering it for new documents (existing documents are not affected). You can reactivate it.
- The Attorney also manages **document types**, including whether a signed document of that type **needs its notarial registration** before its request can be completed.
- **Only the Managing Attorney** manages templates. Office Staff only **use** them when adding a document.

## 4. Checklist
Numbers to write down: TPL = ____ (your new template) VER = ____ (a version id, from the address bar of a version page) REQ = ____ (an open request for step E)
Sample files for the HTML/TXT import steps are in `C:\xampp\htdocs\jumamil-law-system\docs\sample-files\`: `sample-template-import.html`, `sample-template-import.txt`.

### Part A — Look around (Managing Attorney · attorney.dev)
Go to `jumamil-law-system/templates/`
- [ ] A1. The menu item **Templates** (left, under Administration) is a real link (not "Soon"). The page lists the three sample templates with their document type, newest version (v1) and how many documents were created from each.
- [ ] A2. Search `deed`: only the Deed of Sale template remains. **Reset** clears it. Set Status to **Retired**: "No templates match".
- [ ] A3. Click the tab **Document types** (`jumamil-law-system/templates/?tab=types`): Affidavit, Deed of Absolute Sale, Special Power of Attorney, each with "Not decided" for registration, and counts of templates and documents.

### Part B — Create a template (attorney.dev)
Go to `jumamil-law-system/templates/form.php`
- [ ] B1. Press **Create template** with nothing filled in: a red message. Type a name, choose a document type, leave the editor **empty** and press it again: refused ("has no text").
- [ ] B2. Type the name `Lease Agreement (my test)`, choose **Deed of Absolute Sale**, category `Property`. Click in the big white page, type a first line (for example `LEASE AGREEMENT`), select it and press **Heading**, press Enter, then type a sentence and make one word **bold** with the **B** button. A red note says you have unsaved changes.
- [ ] B3. Press **Create template**. You land on `jumamil-law-system/templates/view.php?id=TPL` (write TPL above): a green message "created as version 1", the name tidied, a grey/blue notice that new documents start from version 1, and a **Versions** table with `v1` marked **newest**.
- [ ] B4. Try creating **another** template with the same name for the same document type: refused ("already exists"). The same name for a **different** type is allowed.

Check in phpMyAdmin
- [ ] B5. Table `templates`: your row, `template_status` = `active`, `created_by` = the Attorney's id. Table `template_versions`: `version_number` 1, `file_format` html, `checksum` (64 characters), `storage_location` like `templates/t<TPL>/v1-<random>.html`.
- [ ] B6. The file exists in `C:\xampp\htdocs\jumamil-law-system\storage\private\templates\t<TPL>\`.

### Part C — Import a file (attorney.dev)
Go to `jumamil-law-system/templates/form.php`
- [ ] C1. Name `Imported HTML test`, type **Affidavit**, leave the editor empty, under "Or import a file" choose `sample-template-import.html`, press **Create template**. Open the new template's **View exact copy**: the heading, bold/italic/underline and the bullet list are there. The **script and the click handler were removed** (no pop-up appeared, and the text "This script is removed" is not shown as a script).
- [ ] C2. Do the same with `sample-template-import.txt` (name `Imported text test`): the text becomes paragraphs, and `<b>Tags</b>` shows as **plain text**, not bold.
- [ ] C3. Import a `.docx` file containing a heading and bold text: those basic formats and its paragraphs appear in the editor. Import a selectable-text `.pdf`: its text appears as paragraphs. Images and exact page layout are not kept. A scanned/image-only PDF is refused with a message that OCR is needed. Legacy `.doc` files are not supported.

### Part D — New versions (attorney.dev)
Go to `jumamil-law-system/templates/new_version.php?id=TPL`
- [ ] D1. The page says it will be **version 2** and starts with version 1's text. A blue box says earlier versions are never changed.
- [ ] D2. Press **Save as version 2** without changing anything: refused ("same as version 1").
- [ ] D3. Add a sentence, type `Added a witness clause` in "What changed?", press **Save**. You return to `templates/view.php?id=TPL`: two versions, `v2` is **newest**, and the note is shown.
- [ ] D4. In phpMyAdmin `template_versions` there are two rows for TPL; the first row (version 1) is **unchanged** (same checksum as before). In the `templates\t<TPL>\` folder there are two files.
- [ ] D5. Click **View exact copy** for v1 (`jumamil-law-system/templates/version.php?id=VER`, write VER above): a green "Exact copy… checksum verified" notice and the **old** text (no witness sentence). Press **New version based on this one**: the editor starts from v1's text, not v2's. (Cancel.)
- [ ] D6. *(Optional tamper test)* Back up the v1 file, add a letter to the original with Notepad, reload the version page: a red **Integrity warning**, no text. Put the backup back.

### Part E — Documents use the right version (Office Staff · staff1.dev, then attorney)
Pick an open request: **REQ** = ____ (for example from `jumamil-law-system/requests/`).
Go to `jumamil-law-system/documents/form.php?request_id=REQ`
- [ ] E1. The Template list shows `Lease Agreement (my test) — Deed of Absolute Sale (version 2)`. Choose it, type a title, choose Yes/No for "Required", press **Create draft**: the editor opens with the **version 2 text** (including the witness sentence).
- [ ] E2. On the document's page, the panel **Details** says `Template used: Lease Agreement (my test) (version 2)`.
- [ ] E3. Sign in as the Attorney. Add **version 3** with different wording (D1–D3, note `v3`).
- [ ] E4. As staff, open the document from E1 again: it **still says version 2** and its text is unchanged. Add **another** document from the same template: it starts from **version 3**.
- [ ] E5. As the Attorney open `jumamil-law-system/templates/view.php?id=TPL`: the **Documents** column says 1 for v2 and 1 for v3.

### Part F — Retire and reactivate (attorney.dev)
Go to `jumamil-law-system/templates/view.php?id=TPL`
- [ ] F1. Press **Retire**: a window explains that existing documents are not affected. Confirm. The page shows a grey **retired** notice, the status badge is **Retired**, and there is no "New version" button. In `templates/?status=retired` it is listed.
- [ ] F2. As staff go to `jumamil-law-system/documents/form.php?request_id=REQ`: the template is **no longer in the list**. The documents you created earlier are still there and unchanged.
- [ ] F3. As the Attorney press **Reactivate**: it is offered again (starting from version 3).

### Part G — Rename (attorney.dev)
Go to `jumamil-law-system/templates/edit.php?id=TPL`
- [ ] G1. The document type is shown but **cannot be changed** (there is no choice). Change the name to `Lease Agreement (renamed)` and the category, press **Save**. The page shows the new name. The text and versions did not change.

### Part H — Document types (attorney.dev)
Go to `jumamil-law-system/templates/?tab=types`
- [ ] H1. Press **New document type**: type `Quitclaim`, choose **Required**, **Save**. It appears in the list with "Required". Adding `quitclaim` again is refused ("already exists").
- [ ] H2. It is offered in the type list on `jumamil-law-system/templates/form.php`.
- [ ] H3. *(Effect on requests)* Edit **Affidavit** and set registration to **Required**. In any open request that has a **signed** Affidavit without a registration, press **Complete**: the window now says the registration must be recorded first. Set it back to "Not decided" afterwards.
- [ ] H4. Edit `Quitclaim`: untick **Active**, Save. It is marked **Switched off**, and it is no longer in the list of `templates/form.php`. Templates that already use a switched-off type are not offered for new documents.

### Part I — Roles
**Office Staff (staff1.dev)**
- [ ] I1. There is **no Templates** item in the menu. Typing `jumamil-law-system/templates/` shows **Access denied**; `templates/form.php` and `templates/view.php?id=1` too.
- [ ] I2. Staff can still add a document from a template (Part E).

## 5. Real vs placeholder
- **Real:** template list and filters; create a template in the editor or by importing .html/.txt; unchangeable numbered versions with checksums; exact-copy viewer with integrity check; retire/reactivate; rename; document types management; documents remember their template version.
- **Placeholder:** none in this module.
- **Not provided on purpose:** no deleting of templates or versions; a template's text is never edited in place; a template's document type cannot be changed.

## 6. Provisional rules (not decided by the owner or Attorney yet)
Tell me if any should work differently.
1. "Latest published template" means: the **newest version of an active template**. There is no separate publish step (question A18).
2. Imports support HTML, plain text, `.docx`, and selectable-text PDF. Word formatting is reduced to basic editor formatting; PDF is imported as text. Scanned PDFs, legacy `.doc`, images, exact page layout, and the original source file are not supported.
3. A template name must be **unique within its document type**.
4. The **document type cannot be changed** after a template is created.
5. A new version must **differ** from the previous one; a retired template cannot get a new version until reactivated.
6. **Only the Managing Attorney** manages templates and document types. Office Staff cannot even open the Templates pages.
7. Document types only control their name and whether they are active for new templates and documents.
8. Request types are not editable yet (Module 9).

## 7. Next: Module 9 — Accounts and audit history (Managing Attorney)
Create and deactivate Office Staff accounts, reset passwords, and read the audit history (the log of important actions).
